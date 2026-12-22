<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * E-mail notifications: the WordPress side.
 *
 * Reads and cleans the option, builds the snapshot from the database, runs
 * NAWS_Notify_Rules::evaluate() after every fetch, sends the mail, keeps a
 * short log. The rules themselves live in NAWS_Notify_Rules and know
 * nothing about WordPress.
 *
 * @package NAWS
 * @since 2.0.0
 */
final class NAWS_Notifications {

    const OPTION_KEY     = 'naws_notifications';
    const STATE_KEY      = 'naws_notify_state';
    const LOG_KEY        = 'naws_notify_log';
    const LOCK_KEY       = 'naws_notify_lock';
    const LOG_MAX        = 50;
    const MAX_RECIPIENTS = 20;
    const LOCK_TTL       = 120;
    /** Key in the state option for changes whose mail failed; no rule id starts with "_". */
    const RETRY_KEY      = '_retry';
    const MAX_RETRIES    = 3;

    /** The display units from the plugin settings, always all three keys. */
    public static function units(): array {
        $o = get_option( 'naws_settings', [] );
        $o = is_array( $o ) ? $o : [];
        $wind = $o['wind_unit'] ?? 'kmh';
        return [
            'temperature_unit' => ( $o['temperature_unit'] ?? 'C' ) === 'F' ? 'F' : 'C',
            'wind_unit'        => in_array( $wind, [ 'kmh', 'ms', 'mph', 'kn' ], true ) ? $wind : 'kmh',
            'rain_unit'        => ( $o['rain_unit'] ?? 'mm' ) === 'in' ? 'in' : 'mm',
        ];
    }

    /** The stored settings, cleaned and filled with defaults; a broken option yields the defaults. */
    public static function get_settings(): array {
        $raw = get_option( self::OPTION_KEY, [] );
        return self::sanitize( is_array( $raw ) ? $raw : [] );
    }

    /** The non-empty tokens of the recipients field: newline, comma or semicolon separated. */
    public static function split_recipients( string $text ): array {
        $parts = preg_split( '/[\r\n,;]+/', $text ) ?: [];
        return array_values( array_filter( array_map( 'trim', $parts ), static fn( $s ) => $s !== '' ) );
    }

    /**
     * Whitelist over the catalogue. Thresholds are taken as base units
     * (°C, km/h, mm); a form posts display units and goes through
     * from_form() first.
     */
    public static function sanitize( array $input ): array {
        $out     = NAWS_Notify_Rules::defaults();
        $catalog = NAWS_Notify_Rules::catalog();

        if ( array_key_exists( 'enabled', $input ) ) {
            $out['enabled'] = empty( $input['enabled'] ) ? 0 : 1;
        }

        $raw = $input['recipients'] ?? [];
        if ( is_string( $raw ) ) {
            $raw = self::split_recipients( $raw );
        }
        $list = [];
        foreach ( (array) $raw as $addr ) {
            $addr = sanitize_email( trim( (string) $addr ) );
            if ( $addr !== '' && is_email( $addr ) && ! in_array( $addr, $list, true ) ) {
                $list[] = $addr;
            }
            if ( count( $list ) >= self::MAX_RECIPIENTS ) {
                break;
            }
        }
        $out['recipients'] = $list;

        $rules = is_array( $input['rules'] ?? null ) ? $input['rules'] : [];
        foreach ( $catalog as $id => $def ) {
            $r = is_array( $rules[ $id ] ?? null ) ? $rules[ $id ] : [];
            $out['rules'][ $id ]['enabled'] = empty( $r['enabled'] ) ? 0 : 1;
            switch ( $def['param'] ) {
                case 'threshold':
                    if ( isset( $r['threshold'] ) && is_numeric( $r['threshold'] ) ) {
                        if ( in_array( $def['kind'], [ 'percent', 'ppm' ], true ) ) {
                            $out['rules'][ $id ]['threshold'] = (int) max( $def['min'], min( $def['max'], absint( $r['threshold'] ) ) );
                        } else {
                            $out['rules'][ $id ]['threshold'] = round( max( (float) $def['min'], min( (float) $def['max'], (float) $r['threshold'] ) ), 1 );
                        }
                    }
                    break;
                case 'level':
                    if ( isset( $r['level'] ) && is_string( $r['level'] ) && isset( $def['levels'][ $r['level'] ] ) ) {
                        $out['rules'][ $id ]['level'] = $r['level'];
                    }
                    break;
                case 'minutes':
                    if ( isset( $r['minutes'] ) && is_numeric( $r['minutes'] ) ) {
                        $out['rules'][ $id ]['minutes'] = (int) max( $def['min'], min( $def['max'], absint( $r['minutes'] ) ) );
                    }
                    break;
            }
        }
        return $out;
    }

    /** What the admin form posts: recipients as text, thresholds in display units. */
    public static function from_form( string $recipients, array $rules, array $units, bool $enabled = true ): array {
        $catalog = NAWS_Notify_Rules::catalog();
        foreach ( $rules as $id => $r ) {
            $def = $catalog[ $id ] ?? null;
            if ( $def && $def['param'] === 'threshold' && in_array( $def['kind'], [ 'temp', 'wind', 'rain' ], true )
                && is_array( $r ) && isset( $r['threshold'] ) && is_numeric( $r['threshold'] ) ) {
                $rules[ $id ]['threshold'] = NAWS_Notify_Rules::to_base( $def['kind'], (float) $r['threshold'], $units );
            }
        }
        return self::sanitize( [ 'enabled' => $enabled ? 1 : 0, 'recipients' => $recipients, 'rules' => $rules ] );
    }

    /** Where the mail goes: the stored list, or the site's admin address when it is empty. */
    public static function recipients(): array {
        $list = self::get_settings()['recipients'];
        if ( $list ) {
            return $list;
        }
        $admin = sanitize_email( (string) get_option( 'admin_email', '' ) );
        return ( $admin !== '' && is_email( $admin ) ) ? [ $admin ] : [];
    }

    // ── Hooks ───────────────────────────────────────────────────────

    public static function init(): void {
        add_action( 'naws_data_synced', [ __CLASS__, 'on_synced' ] );
        add_action( 'naws_sync_failed', [ __CLASS__, 'on_failed' ], 10, 2 );
    }

    /** After a successful fetch: fresh snapshot, every rule. */
    public static function on_synced( $saved = 0 ): void {
        self::run( [ 'sync' => 'ok', 'consecutive_errors' => 0, 'auth_required' => (bool) get_option( 'naws_auth_required' ), 'error' => '' ] );
    }

    /** After a failed fetch: no snapshot, only the two site rules move. */
    public static function on_failed( $message = '', $errors = 0 ): void {
        self::run( [
            'sync'               => 'failed',
            'consecutive_errors' => (int) $errors,
            'auth_required'      => (bool) get_option( 'naws_auth_required' ) || (string) $message === 'auth_required',
            'error'              => (string) $message,
        ] );
    }

    /** One evaluation run. Never throws: the cron callback must survive it. */
    private static function run( array $ctx ): void {
        $locked = false;
        try {
            $settings = self::get_settings();
            $state    = get_option( self::STATE_KEY, [] );
            $state    = is_array( $state ) ? $state : [];
            if ( empty( $settings['enabled'] ) ) {
                // Master switch off: no evaluation, no mail, state kept. Unsent
                // mail goes, it would be old news when switched on again.
                if ( isset( $state[ self::RETRY_KEY ] ) ) {
                    unset( $state[ self::RETRY_KEY ] );
                    update_option( self::STATE_KEY, $state, false );
                }
                return;
            }
            if ( ! self::any_enabled( $settings ) && ! $state ) {
                return;
            }
            $locked = self::lock();
            if ( ! $locked ) {
                return;
            }
            $ctx['interval'] = self::interval();
            $snapshot        = ( $ctx['sync'] ?? 'ok' ) === 'ok' ? self::snapshot() : [ 'modules' => [] ];
            $result          = NAWS_Notify_Rules::evaluate( $snapshot, $settings, $state, time(), $ctx );
            // Saved before sending: a run that dies in wp_mail() must not mail twice.
            update_option( self::STATE_KEY, $result['state'], false );
            $events = array_merge( self::unsent( $state, $settings, $result['events'] ), $result['events'] );
            if ( $events ) {
                $mail    = self::compose( $events );
                $to      = self::recipients();
                $refused = false;
                try {
                    $sent = self::send( $to, $mail['subject'], $mail['body'], $refused );
                } catch ( \Throwable $e ) {
                    // Some mail plugins throw instead of returning false. Their
                    // message may name an address, the error log must not.
                    NAWS_Logger::error( 'notify', 'Sending failed: ' . preg_replace( '/[^\s<>(),;:]+@[^\s<>(),;:]+/', '[address]', $e->getMessage() ) );
                    $sent = false;
                }
                if ( ! $sent && ! $refused ) {
                    self::keep_unsent( $result['state'], $events );
                }
                self::log( [
                    'time'    => time(),
                    'subject' => $mail['subject'],
                    'to'      => $to,
                    'sent'    => $sent,
                    'events'  => array_map( static fn( $e ) => [ 'rule' => $e['rule'], 'kind' => $e['kind'], 'module_name' => $e['module_name'], 'value' => $e['value'] ], $events ),
                ] );
            }
        } catch ( \Throwable $e ) {
            NAWS_Logger::error( 'notify', 'Notification run failed: ' . $e->getMessage() );
        } finally {
            if ( $locked ) {
                self::unlock();
            }
        }
    }

    /**
     * Changes of earlier runs that still wait for their mail: those of rules
     * still switched on, and not repeated by this run.
     */
    private static function unsent( array $state, array $settings, array $new ): array {
        $key  = static fn( $e ) => $e['rule'] . '|' . $e['module_id'] . '|' . $e['kind'];
        $seen = array_map( $key, $new );
        $out  = [];
        foreach ( (array) ( $state[ self::RETRY_KEY ] ?? [] ) as $e ) {
            if ( is_array( $e ) && isset( $e['rule'], $e['module_id'], $e['kind'] )
                && ! empty( $settings['rules'][ $e['rule'] ]['enabled'] ) && ! in_array( $key( $e ), $seen, true ) ) {
                $out[] = $e;
            }
        }
        return $out;
    }

    /** Remember a failed mail's changes for the next run, MAX_RETRIES times at most. */
    private static function keep_unsent( array $state, array $events ): void {
        $keep = [];
        foreach ( $events as $e ) {
            $e['tries'] = (int) ( $e['tries'] ?? 0 ) + 1;
            if ( $e['tries'] <= self::MAX_RETRIES ) {
                $keep[] = $e;
            }
        }
        if ( $keep ) {
            $state[ self::RETRY_KEY ] = $keep;
            update_option( self::STATE_KEY, $state, false );
        }
    }

    private static function any_enabled( array $settings ): bool {
        foreach ( $settings['rules'] as $r ) {
            if ( ! empty( $r['enabled'] ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * add_option() fails when the row exists; the existence check runs
     * through the options cache, so this is a best-effort guard against two
     * overlapping cron runs, not a hard lock — WP-Cron's own doing_cron
     * transient already serialises the fetch.
     * A lock older than LOCK_TTL is an orphan from a crashed run.
     */
    private static function lock(): bool {
        $stamp = (int) get_option( self::LOCK_KEY, 0 );
        if ( $stamp && time() - $stamp > self::LOCK_TTL ) {
            delete_option( self::LOCK_KEY );
        }
        return (bool) add_option( self::LOCK_KEY, time(), '', false );
    }

    private static function unlock(): void {
        delete_option( self::LOCK_KEY );
    }

    /** The effective fetch interval in seconds; night mode skips every other run. */
    private static function interval(): int {
        $base = (int) NAWS_Cron::base_interval();
        return NAWS_Cron::is_night_mode() ? 2 * $base : $base;
    }

    // ── Snapshot ────────────────────────────────────────────────────

    /** Active modules with their status columns and latest readings, keyed by module id. */
    public static function snapshot(): array {
        // flush_caches() deletes the transient rows by SQL; a copy already read in this
        // request or held by a persistent object cache survives that. The snapshot must
        // see this fetch's rows, so it drops its own caches through the API first.
        NAWS_Database::flush_module_caches();
        delete_transient( NAWS_Database::CACHE_PREFIX . 'latest_all' );

        $out = [];
        foreach ( NAWS_Database::get_modules( true ) as $m ) {
            $id = (string) ( $m['module_id'] ?? '' );
            if ( $id === '' ) {
                continue;
            }
            $out[ $id ] = [
                'module_id'         => $id,
                'station_id'        => (string) ( $m['station_id'] ?? '' ),
                'module_name'       => NAWS_Helpers::display_name( $m ),
                'module_type'       => (string) ( $m['module_type'] ?? '' ),
                'battery_percent'   => self::int_or_null( $m['battery_percent'] ?? null ),
                'rf_status'         => self::int_or_null( $m['rf_status'] ?? null ),
                'wifi_status'       => self::int_or_null( $m['wifi_status'] ?? null ),
                'reachable'         => self::int_or_null( $m['reachable'] ?? null ),
                'last_status_store' => self::int_or_null( $m['last_status_store'] ?? null ),
                'last_seen'         => self::int_or_null( $m['last_seen'] ?? null ),
                'last_message'      => self::int_or_null( $m['last_message'] ?? null ),
                'readings'          => [],
            ];
        }
        foreach ( NAWS_Database::get_latest_readings() as $r ) {
            $id = (string) ( $r['module_id'] ?? '' );
            if ( isset( $out[ $id ] ) && isset( $r['parameter'], $r['value'], $r['recorded_at'] ) ) {
                $out[ $id ]['readings'][ (string) $r['parameter'] ] = [ 'value' => (float) $r['value'], 'at' => (int) $r['recorded_at'] ];
            }
        }

        // Netatmo's sum_rain_24 resets at midnight; the rule promises the last
        // 24 hours, so the rain gauge gets the rolling sum from the raw readings.
        foreach ( $out as $id => $m ) {
            if ( $m['module_type'] !== 'NAModule3' ) {
                continue;
            }
            delete_transient( NAWS_Database::CACHE_PREFIX . 'rain24h_' . md5( $id ) );
            $rolling = NAWS_Database::get_rain_rolling_24h( $id );
            if ( $rolling !== null ) {
                $out[ $id ]['readings']['sum_rain_24'] = [ 'value' => (float) $rolling, 'at' => time() ];
            }
        }

        return [ 'modules' => $out ];
    }

    private static function int_or_null( $v ): ?int {
        return ( $v === null || $v === '' ) ? null : (int) $v;
    }

    /** The status rows for the admin page: a dry run, nothing saved, nothing sent. */
    public static function status_rows(): array {
        $state = get_option( self::STATE_KEY, [] );
        $poll  = NAWS_Cron::get_polling_state();
        $ctx   = [
            'interval'           => self::interval(),
            'sync'               => 'ok',
            'consecutive_errors' => (int) ( $poll['consecutive_errors'] ?? 0 ),
            'auth_required'      => (bool) get_option( 'naws_auth_required' ),
            'error'              => '',
        ];
        return NAWS_Notify_Rules::evaluate( self::snapshot(), self::get_settings(), is_array( $state ) ? $state : [], time(), $ctx )['rows'];
    }

    // ── Mail ────────────────────────────────────────────────────────

    /** Subject and plain-text body for a list of changes from one run. */
    public static function compose( array $events ): array {
        $site   = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
        $raises = count( array_filter( $events, static fn( $e ) => ( $e['kind'] ?? '' ) === 'raise' ) );
        $clears = count( $events ) - $raises;

        if ( count( $events ) === 1 ) {
            $e     = $events[0];
            $title = naws_label( 'ntf_rule_' . $e['rule'] );
            if ( $e['module_name'] !== '' ) {
                $title .= ' – ' . $e['module_name'];
            }
            $shown = self::format_measure( $e['rule'], $e['value'] );
            if ( $shown !== '' ) {
                $title .= ' (' . $shown . ')';
            }
            $what = $e['kind'] === 'clear' ? naws_label( 'ntf_all_clear' ) . ': ' . $title : $title;
        } else {
            $parts = [];
            if ( $raises ) {
                /* translators: %d: number of warnings in one mail */
                $parts[] = sprintf( _n( '%d warning', '%d warnings', $raises, 'xtx-integration-for-netatmo' ), $raises );
            }
            if ( $clears ) {
                /* translators: %d: number of all-clears in one mail */
                $parts[] = sprintf( _n( '%d all-clear', '%d all-clears', $clears, 'xtx-integration-for-netatmo' ), $clears );
            }
            $what = implode( ', ', $parts );
        }

        $subject = sanitize_text_field( sprintf( '[%s] Netatmo: %s', $site, $what ) );
        $blocks  = [];
        foreach ( $events as $e ) {
            $blocks[] = self::event_block( $e );
        }
        $body = implode( "\n\n", $blocks ) . "\n\n" . naws_label( 'ntf_manage' ) . ': ' . admin_url( 'admin.php?page=naws-notifications' ) . "\n";
        return [ 'subject' => $subject, 'body' => $body ];
    }

    /** One paragraph of the body: what, which module, value and threshold, since when. */
    private static function event_block( array $e ): string {
        $lines   = [];
        $lines[] = ( $e['kind'] === 'clear' ? naws_label( 'ntf_all_clear' ) : naws_label( 'ntf_warning' ) ) . ': ' . naws_label( 'ntf_rule_' . $e['rule'] );
        if ( $e['module_name'] !== '' ) {
            $lines[] = naws_label( 'ntf_module' ) . ': ' . $e['module_name'] . ' (' . NAWS_Helpers::module_type_label( $e['module_type'] ) . ')';
        }
        if ( $e['rule'] === 'sync_failed' ) {
            $lines[] = naws_label( 'ntf_measure_sync_failed' ) . ': ' . (int) $e['value'];
            if ( (string) $e['error'] !== '' ) {
                $lines[] = sprintf( naws_label( 'ntf_sync_error' ), $e['error'] );
            }
        } elseif ( $e['rule'] === 'auth_required' ) {
            $lines[] = naws_label( 'ntf_auth_hint' );
        } else {
            $shown = self::format_measure( $e['rule'], $e['value'] );
            $thr   = self::format_threshold( $e['rule'], $e['threshold'] );
            if ( $shown !== '' ) {
                $lines[] = naws_label( 'ntf_measure_' . $e['rule'] ) . ': ' . $shown . ( $thr !== '' ? ' (' . sprintf( naws_label( 'ntf_threshold' ), $thr ) . ')' : '' );
            }
        }
        $lines[] = $e['kind'] === 'clear'
            ? sprintf( naws_label( 'ntf_from_to' ), self::stamp( (int) $e['since'] ), self::stamp( (int) $e['now'] ) )
            : sprintf( naws_label( 'ntf_since' ), self::stamp( (int) $e['since'] ) );
        return implode( "\n", $lines );
    }

    /** A measured value the way the mail and the page show it; '' when there is none. */
    public static function format_measure( string $rule, $value ): string {
        if ( $value === null || $value === '' ) {
            return '';
        }
        $def = NAWS_Notify_Rules::catalog()[ $rule ] ?? null;
        if ( ! $def ) {
            return '';
        }
        switch ( $def['kind'] ) {
            case 'percent': return (int) $value . ' %';
            case 'level':   return (string) (int) $value;
            case 'minutes': return self::stamp( (int) $value );
            case 'temp':
            case 'wind':
            case 'rain':
            case 'ppm':
                $p = $def['reading'];
                return NAWS_Helpers::display_value( $p, (float) $value ) . ' ' . NAWS_Helpers::get_unit( $p );
        }
        return (string) $value;
    }

    /** A threshold with its unit or level name; '' for rules without one. */
    public static function format_threshold( string $rule, $threshold ): string {
        if ( $threshold === null || $threshold === '' ) {
            return '';
        }
        $def = NAWS_Notify_Rules::catalog()[ $rule ] ?? null;
        if ( ! $def || $def['param'] === '' ) {
            return '';
        }
        switch ( $def['kind'] ) {
            case 'percent': return (int) $threshold . ' %';
            case 'minutes': return (int) $threshold . ' min';
            case 'level':
                $on = $def['levels'][ $threshold ][0] ?? $def['levels'][ $def['default'] ][0];
                return naws_label( 'ntf_level_' . $threshold ) . ' (≥ ' . (int) $on . ')';
            case 'temp':
            case 'wind':
            case 'rain':
            case 'ppm':
                $p = $def['reading'];
                return NAWS_Helpers::display_value( $p, (float) $threshold ) . ' ' . NAWS_Helpers::get_unit( $p );
        }
        return (string) $threshold;
    }

    /** Date and time in the site's format and timezone. */
    public static function stamp( int $ts ): string {
        return wp_date( (string) get_option( 'date_format', 'd.m.Y' ) . ', ' . (string) get_option( 'time_format', 'H:i' ), $ts );
    }

    /**
     * @param bool $refused Set when the server refused addresses but took the
     *                      mail for the others: sending it again would reach
     *                      those a second time.
     */
    public static function send( array $to, string $subject, string $body, bool &$refused = false ): bool {
        $refused = false;
        if ( ! $to ) {
            NAWS_Logger::error( 'notify', 'No recipient for: ' . $subject );
            return false;
        }
        // PHPMailer's "recipients failed" is its only STOP_CONTINUE (1) error
        // after the delivery; connect, login and data errors are STOP_CRITICAL.
        // The code, not the message: that one is translated. The subject check
        // leaves out another mail sent from inside ours.
        // With a single recipient nobody else got the mail: that one may be repeated.
        $listen = static function ( $error ) use ( $to, $subject, &$refused ) {
            $data = (array) $error->get_error_data();
            if ( count( $to ) > 1 && 1 === ( $data['phpmailer_exception_code'] ?? null ) && str_contains( (string) ( $data['subject'] ?? '' ), $subject ) ) {
                $refused = true;
            }
        };
        add_action( 'wp_mail_failed', $listen );
        try {
            $ok = (bool) wp_mail( $to, $subject, $body );
        } finally {
            remove_action( 'wp_mail_failed', $listen );
        }
        if ( $refused ) {
            NAWS_Logger::error( 'notify', 'The mail server refused some addresses; not sent again. Check the recipients of: ' . $subject );
        } elseif ( ! $ok ) {
            NAWS_Logger::error( 'notify', 'wp_mail() returned false for: ' . $subject );
        }
        return $ok;
    }

    /** The test mail from the admin page, in the site's language, listing the rules switched on. */
    public static function send_test(): bool {
        $switched = ( determine_locale() !== get_locale() ) ? (bool) switch_to_locale( get_locale() ) : false;
        try {
            $settings = self::get_settings();
            $site     = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
            $lines    = [ sprintf( naws_label( 'ntf_test_intro' ), $site ), self::stamp( time() ), '', naws_label( 'ntf_test_rules' ) ];
            $any      = false;
            foreach ( NAWS_Notify_Rules::catalog() as $id => $def ) {
                $cfg = $settings['rules'][ $id ];
                if ( empty( $cfg['enabled'] ) ) {
                    continue;
                }
                $any     = true;
                $thr     = $def['param'] !== '' ? self::format_threshold( $id, $cfg[ $def['param'] ] ) : '';
                $lines[] = '- ' . naws_label( 'ntf_rule_' . $id ) . ( $thr !== '' ? ' (' . $thr . ')' : '' );
            }
            if ( ! $any ) {
                $lines[] = naws_label( 'ntf_test_none' );
            }
            $subject = sanitize_text_field( sprintf( '[%s] Netatmo: %s', $site, naws_label( 'ntf_test_subject' ) ) );
            $body    = implode( "\n", $lines ) . "\n\n" . naws_label( 'ntf_manage' ) . ': ' . admin_url( 'admin.php?page=naws-notifications' ) . "\n";
            $to      = self::recipients();
            $sent    = self::send( $to, $subject, $body );
            self::log( [ 'time' => time(), 'subject' => $subject, 'to' => $to, 'sent' => $sent, 'events' => [] ] );
            return $sent;
        } finally {
            if ( $switched ) {
                restore_previous_locale();
            }
        }
    }

    // ── Log ─────────────────────────────────────────────────────────

    public static function log( array $entry ): void {
        $log = get_option( self::LOG_KEY, [] );
        $log = is_array( $log ) ? $log : [];
        array_unshift( $log, $entry );
        update_option( self::LOG_KEY, array_slice( $log, 0, self::LOG_MAX ), false );
    }

    public static function get_log(): array {
        $log = get_option( self::LOG_KEY, [] );
        return is_array( $log ) ? $log : [];
    }
}
