<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * History import as a background job.
 *
 * From 2027-03-01 Netatmo allows 100 calls per user per hour, shared by every
 * app of the account, and the history import counts in full; Netatmo advises
 * 20-30 import calls an hour in the background (ticket 3523508). So the import
 * no longer runs in the open admin page: starting it stores a job, and each
 * step fetches exactly one section (one getmeasure) through
 * NAWS_Importer::fetch_chunk(), at most one step every STEP_GAP seconds.
 *
 * Steps come from a single WP-Cron event and from the status poll of the open
 * import page (so the import also moves on sites without visitors or with a
 * blocked WP-Cron loopback, as long as the page is open).
 *
 * The decisions (plan, due?, what a result means) are pure static functions,
 * tested in tests/test-import-job.php; the WordPress glue is kept thin.
 */
class NAWS_Import_Job {

    const OPTION      = 'naws_import_job';
    const HOOK        = 'naws_import_step';
    const LOCK        = 'naws_import_lock';
    const LOCK_TTL    = 300; // longer than the slowest getmeasure: 3 x 60 s timeout + 2 x 15 s pause
    const STEP_GAP    = 180;
    const CALL_LIMIT  = 50;
    const RATE_PAUSE  = 3600;
    const RETRY_WAITS = [ 180, 600, 1800 ];
    const STALL_AFTER = 900;
    const LOG_MAX     = 200;

    /** Statuses in which the job still has work to do. */
    const ACTIVE = [ 'running', 'waiting_limit', 'paused_rate' ];

    /** WP_Error codes from the token handling that need a new login. */
    const AUTH_CODES = [ 'auth_required', 'no_refresh_token', 'token_expired', 'netatmo_auth_error' ];

    private static $instance = null;

    /** Value of the lock row this request holds, '' without one. */
    private static $lock_mark = '';

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( self::HOOK, [ __CLASS__, 'step' ] );
        // Every regular fetch checks that an active job still has its event
        // (it is lost on deactivation, and WP-Cron can drop events).
        add_action( 'naws_fetch_data', [ __CLASS__, 'ensure_scheduled' ] );
    }

    // ────────────────────────────────────────────────────────────────
    // Pure decisions
    // ────────────────────────────────────────────────────────────────

    /**
     * Split the period into sections, module by module.
     *
     * Each module's bounds are midnight to midnight in the zone its values
     * are dated in (station zone for daily values, site zone for the wind):
     * bounds in another zone would miss the first day and reach into today.
     *
     * @param  array         $modules [ module_id, module_type, device_id, module_name ] each.
     * @param  string        $from    First day, Y-m-d.
     * @param  string        $to      Last day, Y-m-d.
     * @param  callable|null $zone_of ( device_id, module_type ) => DateTimeZone; default NAWS_Importer::bucket_zone().
     * @return array                   [ module_id, module_type, device_id, module_name, begin, end, scale ] each.
     */
    public static function plan_sections( array $modules, string $from, string $to, ?callable $zone_of = null ): array {
        $zone_of  = $zone_of ?? [ 'NAWS_Importer', 'bucket_zone' ];
        $sections = [];
        foreach ( $modules as $m ) {
            $class = NAWS_Importer::classify_module( $m[1] );
            if ( ! $class ) {
                continue;
            }
            [ $begin, $end ] = NAWS_Importer::day_bounds( $from, $to, $zone_of( (string) $m[2], (string) $m[1] ) );
            $sections[] = [ $m[0], $m[1], $m[2], $m[3], $begin, $end, NAWS_Importer::scale_for( $class ) ];
        }
        return $sections;
    }

    /** Number of getmeasure calls the sections take. */
    public static function count_calls( array $sections ): int {
        $calls = 0;
        foreach ( $sections as $s ) {
            // Calendar days; round() absorbs the hour a DST change adds or takes.
            $days   = (int) round( ( $s[5] - $s[4] + 1 ) / DAY_IN_SECONDS );
            $calls += (int) ceil( $days / NAWS_Importer::days_per_chunk( $s[6] ) );
        }
        return $calls;
    }

    /** Expected run time: the first call goes at once, then one every STEP_GAP. */
    public static function estimate_seconds( int $calls ): int {
        return max( 0, $calls - 1 ) * self::STEP_GAP;
    }

    /**
     * What a step should do now.
     *
     * @return string idle|locked|wait|limit|run
     */
    public static function decide( array $job, int $now, int $calls_last_hour, bool $locked ): string {
        if ( ! in_array( $job['status'] ?? '', self::ACTIVE, true ) ) {
            return 'idle';
        }
        if ( $locked ) {
            return 'locked';
        }
        if ( $now < (int) ( $job['next_due'] ?? 0 ) ) {
            return 'wait';
        }
        if ( $calls_last_hour >= self::CALL_LIMIT ) {
            return 'limit';
        }
        return 'run';
    }

    /** The site is busy: skip this round, try again in STEP_GAP. */
    public static function apply_limit_skip( array $job, int $now ): array {
        if ( 'waiting_limit' !== ( $job['status'] ?? '' ) ) {
            $job = self::log( $job, $now, 'warn', __( 'This site already made many Netatmo calls in the last hour – the import waits.', 'xtx-integration-for-netatmo' ) );
        }
        $job['status']   = 'waiting_limit';
        $job['next_due'] = $now + self::STEP_GAP;
        return $job;
    }

    /**
     * Move the job on after one step.
     *
     * @param array  $r       [ ok, next_begin, inserted, kind, message ] (see result_from()).
     * @param string $tz_name Zone for dates in messages.
     */
    public static function apply_result( array $job, array $r, int $now, string $tz_name = 'UTC' ): array {
        $section = $job['sections'][ $job['index'] ] ?? null;
        $where   = $section ? /* translators: 1: module name, 2: date. */
            sprintf( __( '%1$s from %2$s', 'xtx-integration-for-netatmo' ), $section[3], self::date_of( (int) $job['cursor'], $tz_name ) ) : '';

        if ( ! empty( $r['ok'] ) ) {
            // Days, not module-days: every module covers the same days, so the
            // count is that of the module with the most saved.
            $mod = $section ? (string) $section[0] : '';
            $job['inserted_by'][ $mod ] = (int) ( $job['inserted_by'][ $mod ] ?? 0 ) + (int) $r['inserted'];
            $job['inserted'] = (int) max( $job['inserted_by'] );
            $job['steps']    = (int) ( $job['steps'] ?? 0 ) + 1;
            $job['attempts'] = 0;
            $job['status']   = 'running';
            $job['message']  = '';
            $job = self::log( $job, $now, 'ok', /* translators: 1: module and date, 2: number of days saved. */
                sprintf( __( '%1$s: %2$d days saved.', 'xtx-integration-for-netatmo' ), $where, (int) $r['inserted'] ) );

            $next = $r['next_begin'];
            if ( null !== $next && $section && $next <= $section[5] ) {
                $job['cursor'] = (int) $next;
            } else {
                $job['index'] = (int) $job['index'] + 1;
                if ( $job['index'] >= count( $job['sections'] ) ) {
                    $job['status']   = 'done';
                    $job['finished'] = $now;
                    $job['next_due'] = 0;
                    return self::log( $job, $now, 'ok', /* translators: %d: number of days saved. */
                    sprintf( __( 'Import finished: %d days saved.', 'xtx-integration-for-netatmo' ), (int) $job['inserted'] ) );
                }
                $job['cursor'] = (int) $job['sections'][ $job['index'] ][4];
            }
            $job['next_due'] = $now + self::STEP_GAP;
            return $job;
        }

        $kind = $r['kind'] ?? 'other';

        if ( 'rate' === $kind ) {
            $job['status']   = 'paused_rate';
            $job['next_due'] = $now + self::RATE_PAUSE;
            $job['message']  = __( 'Netatmo reports too many calls. The import continues in one hour.', 'xtx-integration-for-netatmo' );
            return self::log( $job, $now, 'warn', /* translators: 1: module and date, 2: error message. */
                sprintf( __( '%1$s: Netatmo limit reached (%2$s) – pausing for one hour.', 'xtx-integration-for-netatmo' ), $where, $r['message'] ) );
        }

        if ( 'auth' === $kind ) {
            $job['status']   = 'halted';
            $job['next_due'] = 0;
            $job['message']  = /* translators: 1: module and date, 2: error message. */
                sprintf( __( '%1$s not loaded: the connection to Netatmo needs attention (%2$s). Check it under Settings, then resume.', 'xtx-integration-for-netatmo' ), $where, $r['message'] );
            return self::log( $job, $now, 'error', $job['message'] );
        }

        $job['attempts'] = (int) ( $job['attempts'] ?? 0 ) + 1;
        if ( $job['attempts'] > count( self::RETRY_WAITS ) ) {
            $job['status']   = 'halted';
            $job['next_due'] = 0;
            $job['message']  = /* translators: 1: module and date, 2: error message. */
                sprintf( __( '%1$s not loaded: %2$s. Days already saved stay. Resume to try again.', 'xtx-integration-for-netatmo' ), $where, $r['message'] );
            return self::log( $job, $now, 'error', $job['message'] );
        }

        $wait            = self::RETRY_WAITS[ $job['attempts'] - 1 ];
        $job['status']   = 'running';
        $job['next_due'] = $now + $wait;
        return self::log( $job, $now, 'warn', /* translators: 1: module and date, 2: error message, 3: minutes. */
                sprintf( __( '%1$s: %2$s – new attempt in %3$d minutes.', 'xtx-integration-for-netatmo' ), $where, $r['message'], intdiv( $wait, 60 ) ) );
    }

    /**
     * Whether the job a step started from is still the stored one. A cancel
     * (or a cancel and a new start) while the step waited for Netatmo must
     * not be overwritten by that step's result.
     */
    public static function still_current( array $before, ?array $now ): bool {
        return $now
            && in_array( $now['status'] ?? '', self::ACTIVE, true )
            && ( $now['started'] ?? null ) === ( $before['started'] ?? null );
    }

    /** rate | auth | other */
    public static function classify_error( string $wp_code, int $http, ?int $netatmo ): string {
        if ( NAWS_API::is_rate_limited( $http, $netatmo ) ) {
            return 'rate';
        }
        if ( in_array( $wp_code, self::AUTH_CODES, true ) || 401 === $http || 403 === $http ) {
            return 'auth';
        }
        return 'other';
    }

    /** Normalise what fetch_chunk() returned. */
    public static function result_from( $res ): array {
        if ( is_wp_error( $res ) ) {
            if ( 'skip' === $res->get_error_code() ) {
                return [ 'ok' => true, 'next_begin' => null, 'inserted' => 0, 'kind' => null, 'message' => '' ];
            }
            $data = $res->get_error_data();
            $http = is_array( $data ) ? (int) ( $data['http'] ?? 0 ) : 0;
            $code = is_array( $data ) && isset( $data['netatmo'] ) ? (int) $data['netatmo'] : null;
            return [
                'ok'         => false,
                'next_begin' => null,
                'inserted'   => 0,
                'kind'       => self::classify_error( (string) $res->get_error_code(), $http, $code ),
                'message'    => (string) $res->get_error_message(),
            ];
        }
        return [
            'ok'         => true,
            'next_begin' => isset( $res['next_begin'] ) ? (int) $res['next_begin'] : null,
            'inserted'   => (int) ( $res['inserted'] ?? 0 ),
            'kind'       => null,
            'message'    => '',
        ];
    }

    /**
     * What the import page shows. Pure.
     *
     * @param string $station_tz Zone of the station (dates of the import cursor).
     * @param string $site_tz    Zone of the site (clock times shown to the user).
     */
    public static function ui_state( ?array $job, int $now, int $calls_last_hour, bool $tz_mismatch, string $station_tz, string $site_tz ): array {
        $state = [
            'status'          => 'none',
            'percent'         => 0,
            'done_calls'      => 0,
            'total_calls'     => 0,
            'module'          => '',
            'from_date'       => '',
            'next_in'         => 0,
            'eta'             => 0,
            'eta_time'        => '',
            'due_time'        => '',
            'calls_last_hour' => $calls_last_hour,
            'stalled_for'     => 0,
            'inserted'        => 0,
            'message'         => '',
            'log'             => [],
            'tz_mismatch'     => $tz_mismatch,
            'from'            => '',
            'to'              => '',
        ];
        if ( ! $job ) {
            return $state;
        }

        $status = (string) ( $job['status'] ?? 'none' );
        $total  = (int) ( $job['total'] ?? 0 );
        $steps  = (int) ( $job['steps'] ?? 0 );
        $active = in_array( $status, self::ACTIVE, true );
        $due    = (int) ( $job['next_due'] ?? 0 );
        $sec    = $job['sections'][ $job['index'] ?? 0 ] ?? null;

        $state['status']      = $status;
        $state['done_calls']  = $steps;
        $state['total_calls'] = $total;
        $state['percent']     = 'done' === $status ? 100 : ( $total > 0 ? (int) round( $steps * 100 / $total ) : 0 );
        $state['module']      = $sec ? (string) $sec[3] : '';
        $state['from_date']   = $sec ? self::date_of( (int) $job['cursor'], $station_tz ) : '';
        $state['inserted']    = (int) ( $job['inserted'] ?? 0 );
        $state['message']     = (string) ( $job['message'] ?? '' );
        $state['log']         = $job['log'] ?? [];
        $state['from']        = (string) ( $job['from'] ?? '' );
        $state['to']          = (string) ( $job['to'] ?? '' );

        if ( $active ) {
            $state['next_in']     = max( 0, $due - $now );
            $state['eta']         = max( $now, $due ) + max( 0, $total - $steps - 1 ) * self::STEP_GAP;
            $state['eta_time']    = self::time_of( $state['eta'], $site_tz );
            $state['due_time']    = self::time_of( $due, $site_tz );
            $state['stalled_for'] = $now - $due > self::STALL_AFTER ? $now - $due : 0;
        }
        return $state;
    }

    /** Do two zones disagree on the clock in winter or summer? Pure. */
    public static function zones_differ( DateTimeZone $a, DateTimeZone $b ): bool {
        $year = (int) gmdate( 'Y' );
        foreach ( [ "$year-01-15 12:00:00", "$year-07-15 12:00:00" ] as $when ) {
            $t = new DateTimeImmutable( $when, new DateTimeZone( 'UTC' ) );
            if ( $a->getOffset( $t ) !== $b->getOffset( $t ) ) {
                return true;
            }
        }
        return false;
    }

    private static function time_of( int $ts, string $tz_name ): string {
        try {
            $tz = new DateTimeZone( $tz_name );
        } catch ( \Exception $e ) {
            $tz = new DateTimeZone( 'UTC' );
        }
        return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz )->format( 'H:i' );
    }

    private static function log( array $job, int $now, string $level, string $text ): array {
        $log   = $job['log'] ?? [];
        $log[] = [ $now, $level, $text ];
        $job['log'] = array_slice( $log, -self::LOG_MAX );
        return $job;
    }

    private static function date_of( int $ts, string $tz_name ): string {
        try {
            $tz = new DateTimeZone( $tz_name );
        } catch ( \Exception $e ) {
            $tz = new DateTimeZone( 'UTC' );
        }
        return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz )->format( 'Y-m-d' );
    }

    // ────────────────────────────────────────────────────────────────
    // WordPress glue
    // ────────────────────────────────────────────────────────────────

    public static function get(): ?array {
        $job = get_option( self::OPTION, null );
        return is_array( $job ) ? $job : null;
    }

    private static function save( array $job ): void {
        update_option( self::OPTION, $job, false );
    }

    /** Importable modules as plan_sections() wants them. */
    private static function modules(): array {
        $out = [];
        foreach ( NAWS_Database::get_modules( true ) as $m ) {
            $out[] = [ $m['module_id'], $m['module_type'], $m['station_id'], NAWS_Helpers::display_name( $m ) ];
        }
        return $out;
    }

    /** Checks a Y-m-d range (site zone); returns its bounds or WP_Error. */
    public static function period( string $from, string $to ) {
        $tz = naws_timezone();
        $f  = DateTimeImmutable::createFromFormat( '!Y-m-d', $from, $tz );
        $t  = DateTimeImmutable::createFromFormat( '!Y-m-d', $to, $tz );
        if ( ! $f || ! $t || $f->format( 'Y-m-d' ) !== $from || $t->format( 'Y-m-d' ) !== $to ) {
            return new WP_Error( 'import_range', __( 'Please choose a valid period.', 'xtx-integration-for-netatmo' ) );
        }
        $today = ( new DateTimeImmutable( 'now', $tz ) )->format( 'Y-m-d' );
        if ( $from > $to || $to >= $today ) {
            return new WP_Error( 'import_range', __( 'The period must end yesterday at the latest, and "From" must not be after "To".', 'xtx-integration-for-netatmo' ) );
        }
        return [ $f->getTimestamp(), $t->setTime( 23, 59, 59 )->getTimestamp() ];
    }

    /** Calls and seconds a period would take, for the estimate before the start. */
    public static function estimate( string $from, string $to ) {
        $p = self::period( $from, $to );
        if ( is_wp_error( $p ) ) {
            return $p;
        }
        $calls = self::count_calls( self::plan_sections( self::modules(), $from, $to ) );
        return [ 'calls' => $calls, 'seconds' => self::estimate_seconds( $calls ) ];
    }

    /** @return array|WP_Error The new job. */
    public static function start( string $from, string $to ) {
        $current = self::get();
        if ( $current && in_array( $current['status'] ?? '', self::ACTIVE, true ) ) {
            return new WP_Error( 'import_running', __( 'An import is already running.', 'xtx-integration-for-netatmo' ) );
        }
        if ( $current && 'halted' === ( $current['status'] ?? '' ) ) {
            return new WP_Error( 'import_halted', __( 'A stopped import is waiting. Resume it or cancel it first.', 'xtx-integration-for-netatmo' ) );
        }
        $p = self::period( $from, $to );
        if ( is_wp_error( $p ) ) {
            return $p;
        }
        $sections = self::plan_sections( self::modules(), $from, $to );
        if ( ! $sections ) {
            return new WP_Error( 'import_modules', __( 'No modules to import.', 'xtx-integration-for-netatmo' ) );
        }
        $now = time();
        $job = [
            'status'      => 'running',
            'from'        => $from,
            'to'          => $to,
            'sections'    => $sections,
            'index'       => 0,
            'cursor'      => $sections[0][4],
            'attempts'    => 0,
            'next_due'    => $now,
            'inserted'    => 0,
            'steps'       => 0,
            'total'       => self::count_calls( $sections ),
            'started'     => $now,
            'finished'    => 0,
            'message'     => '',
            'log'         => [],
            'notice_seen' => false,
        ];
        $job = self::log( $job, $now, 'info', /* translators: 1: first day, 2: last day, 3: number of modules, 4: number of Netatmo calls. */
            sprintf( __( 'Import %1$s to %2$s started: %3$d modules, %4$d calls.', 'xtx-integration-for-netatmo' ), $from, $to, count( $sections ), $job['total'] ) );
        self::save( $job );
        self::schedule( $job );
        return $job;
    }

    public static function cancel(): ?array {
        $job = self::get();
        if ( $job && in_array( $job['status'] ?? '', self::ACTIVE, true ) ) {
            $job['status']   = 'cancelled';
            $job['next_due'] = 0;
            $job = self::log( $job, time(), 'warn', /* translators: %d: number of days saved. */
                sprintf( __( 'Import cancelled. %d days already saved stay.', 'xtx-integration-for-netatmo' ), (int) $job['inserted'] ) );
            self::save( $job );
        }
        wp_clear_scheduled_hook( self::HOOK );
        return $job;
    }

    public static function resume(): ?array {
        $job = self::get();
        if ( $job && 'halted' === ( $job['status'] ?? '' ) ) {
            $job['status']   = 'running';
            $job['attempts'] = 0;
            $job['next_due'] = time();
            $job['message']  = '';
            $job = self::log( $job, time(), 'info', __( 'Import resumed.', 'xtx-integration-for-netatmo' ) );
            self::save( $job );
            self::schedule( $job );
        }
        return $job;
    }

    /** ui_state() for the current job, with this site's zones and counter. */
    public static function status_for_ui(): array {
        $job        = self::get();
        $station_id = $job['sections'][0][2] ?? '';
        if ( '' === $station_id ) {
            $zones      = get_option( NAWS_Importer::OPT_STATION_TZ, [] );
            $station_id = is_array( $zones ) && $zones ? (string) array_key_first( $zones ) : '';
        }
        $station = NAWS_Importer::station_timezone( (string) $station_id );
        $site    = naws_timezone();
        return self::ui_state(
            $job,
            time(),
            NAWS_Call_Counter::count(),
            self::zones_differ( $station, $site ),
            $station->getName(),
            $site->getName()
        );
    }

    public static function mark_notice_seen(): void {
        $job = self::get();
        if ( $job ) {
            $job['notice_seen'] = true;
            self::save( $job );
        }
    }

    /** Cron target and status-poll hook: run one section if one is due. */
    public static function step(): void {
        NAWS_Cron::record_tick();

        $job = self::get();
        if ( ! $job || 'idle' === self::decide( $job, time(), 0, false ) ) {
            return;
        }
        if ( ! self::acquire_lock() ) {
            return;
        }

        try {
            // Re-read under the lock: another request may just have stepped.
            $job      = self::fresh();
            $now      = time();
            $decision = $job ? self::decide( $job, $now, NAWS_Call_Counter::count( $now ), false ) : 'idle';

            if ( 'limit' === $decision ) {
                $job = self::apply_limit_skip( $job, $now );
                self::save( $job );
            } elseif ( 'run' === $decision ) {
                $s   = $job['sections'][ $job['index'] ];
                $res = NAWS_Importer::fetch_chunk( $s[2], $s[0], $s[1], (int) $job['cursor'], (int) $s[5] );
                $r   = self::result_from( $res );

                // The request can take a while: if the job was cancelled (or
                // cancelled and started anew) meanwhile, keep that state.
                $latest = self::fresh();
                if ( ! self::still_current( $job, $latest ) ) {
                    $job = $latest;
                    return;
                }

                $tz  = NAWS_Importer::bucket_zone( (string) $s[2], (string) $s[1] )->getName();
                $job = self::apply_result( $job, $r, time(), $tz );
                self::save( $job );

                if ( 'halted' === $job['status'] ) {
                    NAWS_Logger::warning( 'import', 'History import halted: ' . $job['message'] );
                } elseif ( 'paused_rate' === $job['status'] ) {
                    NAWS_Logger::warning( 'import', 'History import paused for one hour: Netatmo limit reached.' );
                } elseif ( 'done' === $job['status'] ) {
                    NAWS_Database::flush_caches();
                }
            }
        } finally {
            self::release_lock();
            if ( $job ) {
                self::schedule( $job );
            }
        }
    }

    /** The stored job, bypassing the request's options cache. */
    private static function fresh(): ?array {
        wp_cache_delete( self::OPTION, 'options' );
        return self::get();
    }

    /** Same as step(); the name says who calls it. */
    public static function maybe_step(): void {
        self::step();
    }

    /** Re-create the event of an active job that has none. */
    public static function ensure_scheduled(): void {
        $job = self::get();
        if ( $job && in_array( $job['status'] ?? '', self::ACTIVE, true ) && ! wp_next_scheduled( self::HOOK ) ) {
            self::schedule( $job );
        }
    }

    /**
     * Whether the cron event must change. The page polls every 10 s; every
     * write of WordPress's cron option risks losing another plugin's event
     * written at the same moment, so it is only touched when needed. Pure.
     */
    public static function needs_reschedule( ?int $have, int $want, bool $active ): bool {
        return $active ? $have !== $want : null !== $have;
    }

    private static function schedule( array $job ): void {
        $active = in_array( $job['status'] ?? '', self::ACTIVE, true );
        $want   = $active ? max( time(), (int) $job['next_due'] ) : 0;
        $have   = wp_next_scheduled( self::HOOK );
        $have   = false === $have ? null : (int) $have;
        // A due event in the past counts as the right one: WP-Cron runs it.
        if ( $active && null !== $have && $have <= time() && $want <= time() ) {
            return;
        }
        if ( ! self::needs_reschedule( $have, $want, $active ) ) {
            return;
        }
        wp_clear_scheduled_hook( self::HOOK );
        if ( $active ) {
            wp_schedule_single_event( $want, self::HOOK );
        }
    }

    /**
     * Of a cron run and a status poll arriving together, only one may call
     * Netatmo. INSERT IGNORE on the unique option_name is atomic; add_option()
     * is not (it writes with ON DUPLICATE KEY UPDATE, so both would "win").
     * The lock row is only ever touched here, never through get_option(), so
     * the options cache does not get in the way. A lock older than LOCK_TTL
     * is stale (a step that died) and is taken over.
     */
    private static function acquire_lock(): bool {
        global $wpdb;
        $now = time();
        self::$lock_mark = '';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic lock row, must bypass the options cache
        $insert = "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')";
        if ( 1 === (int) $wpdb->query( $wpdb->prepare( $insert, self::LOCK, (string) $now ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $insert is a fixed string with placeholders
            self::$lock_mark = (string) $now;
            return true;
        }
        $held = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
        if ( $held && $now - $held > self::LOCK_TTL ) {
            // Delete only the stale row we saw, so two takers cannot both succeed.
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, (string) $held ) );
            if ( 1 === (int) $wpdb->query( $wpdb->prepare( $insert, self::LOCK, (string) $now ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- see above
                self::$lock_mark = (string) $now;
                return true;
            }
        }
        // phpcs:enable
        return false;
    }

    /** Only while the row still carries our mark: after the TTL another request may hold it. */
    private static function release_lock(): void {
        global $wpdb;
        if ( '' !== self::$lock_mark ) {
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, self::$lock_mark ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lock row, see acquire_lock()
            self::$lock_mark = '';
        }
    }

    public static function deactivate(): void {
        global $wpdb;
        wp_clear_scheduled_hook( self::HOOK );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lock row, see acquire_lock()
    }
}
