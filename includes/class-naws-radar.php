<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * [naws_radar]: the rain radar around the station.
 *
 * The visitor's browser only ever talks to this site. The server fetches
 * map tiles once and radar images every fifteen minutes - but only after a
 * page showed the radar, in a single background run - and keeps them in
 * uploads/naws-radar/. Nothing goes out unless "Allow rain radar" is on.
 *
 * @package NAWS
 * @since   2.1.3
 */
class NAWS_Radar {

    const HOOK_REFRESH = 'naws_radar_refresh';
    const MAX_AGE      = 900;     // renew a set older than this
    const STALE        = 10800;   // older than this: "temporarily unavailable"
    const AS_OF        = 1800;    // older than this: "As of HH:MM" under the radar
    const MAX_REQUESTS = 100;     // external requests per background run
    const PAUSE        = 900;     // pause after a run without images or storage
    const TIMEOUT      = 15;      // seconds per request
    const DWD_TIMEOUT  = 30;      // maps.dwd.de often needs more than 15 s for one image
    const RUN_SECONDS  = 90;      // no request starts later than this into a run
    const MIN_SECONDS  = 5;       // a request needs at least this much of the run left

    /** Requests this run may still make. */
    private static $left = 0;

    /** microtime() after which this run starts no request. */
    private static $deadline = 0.0;

    /** For tests: returns the current time in seconds; null = microtime( true ). */
    public static $clock = null;

    /** True once this run hit the request budget or its time. */
    private static $capped = false;

    /** True while the last request waited less than its source allows (end of the run). */
    private static $cut_short = false;

    /** Sources that delivered an image this run: their failure streak ends. */
    private static $delivered = [];

    /** True once this run could not write to the uploads folder. */
    private static $put_failed = false;

    public static function enabled(): bool {
        $o = get_option( 'naws_settings', [] );
        return ! empty( $o['radar_enabled'] );
    }

    public static function user_agent(): string {
        return 'XTX-Integration-for-Netatmo/' . NAWS_VERSION . ' (+' . home_url( '/' ) . ')';
    }

    private static function seconds(): float {
        return null === self::$clock ? microtime( true ) : (float) call_user_func( self::$clock );
    }

    /**
     * One request out of the run's budget; null when the budget or the
     * run's time is spent. The wait never reaches past the run's end.
     */
    private static function get( string $url, int $timeout = self::TIMEOUT ) {
        $rest = self::$deadline - self::seconds();
        if ( self::$left <= 0 || $rest < self::MIN_SECONDS ) {
            self::$capped = true;
            return null;
        }
        --self::$left;
        $wait            = (int) min( $timeout, ceil( $rest ) );
        self::$cut_short = $wait < $timeout;
        return wp_remote_get(
            $url,
            [
                'timeout'    => $wait,
                'user-agent' => self::user_agent(),
            ]
        );
    }

    /** Remember that $source delivered; its failure streak ends with this run. */
    private static function delivered( string $source ): void {
        self::$delivered[ $source ] = true;
    }

    /** Store a file; a failure means the uploads folder is not writable. */
    private static function put( string $key, string $file, string $png ): bool {
        if ( NAWS_Radar_Store::put( $key, $file, $png ) ) {
            return true;
        }
        self::$put_failed = true;
        return false;
    }

    /**
     * 'png' with the bytes, 'skip' (no image for this one, try the next),
     * 'fail' (the service is in trouble or refuses us: pause it and stop)
     * or 'cap' (the run's request budget is spent: stop, no pause).
     *
     * @return array{0:string, 1:string}
     */
    private static function classify( $response ): array {
        if ( null === $response ) {
            return [ 'cap', '' ];
        }
        if ( is_wp_error( $response ) ) {
            // A request shortened to the end of the run that runs out of
            // time hit the run's limit, not the service's: stop, no pause.
            // Any other error (DNS, refused, TLS) still counts as a failure.
            if ( self::$cut_short && NAWS_Radar_Store::timed_out( $response ) ) {
                self::$capped = true;
                return [ 'cap', '' ];
            }
            return [ 'fail', '' ];
        }
        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( in_array( $code, [ 401, 403, 418, 429 ], true ) || $code >= 500 ) {
            return [ 'fail', '' ];
        }
        $body = (string) wp_remote_retrieve_body( $response );
        if ( 200 !== $code || 0 !== strncmp( $body, "\x89PNG", 4 ) ) {
            return [ 'skip', '' ];
        }
        return [ 'png', $body ];
    }

    /**
     * Background run for one set. True when a new manifest was written.
     *
     * Radar frames first, then the map with what is left of the budget;
     * missing map tiles follow in later runs.
     *
     * @param string $key    the set
     * @param int    $now    for tests; 0 = time()
     * @param int    $budget for tests; external requests this run may make
     */
    public static function refresh( string $key, int $now = 0, int $budget = self::MAX_REQUESTS ): bool {
        $now = $now ? $now : time();
        $set = NAWS_Radar_Store::sets()[ $key ] ?? null;
        if ( ! self::enabled() || ! is_array( $set ) ) {
            return false;
        }
        $source = in_array( $set['source'] ?? '', [ 'brightsky', 'dwd' ], true ) ? $set['source'] : 'rainviewer';
        // Bright Sky falls back to the DWD map server: only both paused stops the run.
        $paused = 'brightsky' === $source
            ? NAWS_Radar_Store::in_backoff( 'brightsky' ) && NAWS_Radar_Store::in_backoff( 'dwd' )
            : NAWS_Radar_Store::in_backoff( $source );
        if ( $paused || ! NAWS_Radar_Store::lock( $key ) ) {
            return false;
        }
        NAWS_Radar_Store::touch_try( $key, $now );
        if ( function_exists( 'set_time_limit' ) ) {
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- may be disabled on the host; then the default limit applies
            @set_time_limit( 120 );
        }
        self::$left       = max( 0, $budget );
        self::$deadline   = self::seconds() + self::RUN_SECONDS;
        self::$capped     = false;
        self::$cut_short  = false;
        self::$put_failed = false;
        self::$delivered  = [];
        $by               = $source; // who delivers this run
        try {
            $old = NAWS_Radar_Store::manifest( $key );
            $box = NAWS_Radar_Geo::box( (float) $set['lat'], (float) $set['lon'], (int) $set['km'] );
            if ( 'brightsky' === $source ) {
                $frames = NAWS_Radar_Store::in_backoff( 'brightsky' ) ? [] : self::fetch_brightsky( $key, $set, $box, $now );
                // Bright Sky did not deliver: the map server, in the same run.
                // Never on top of a Bright Sky run, never when the run is out
                // of requests or time, never when the uploads are not writable.
                if ( ! $frames && ! self::$capped && ! self::$put_failed && ! NAWS_Radar_Store::in_backoff( 'dwd' ) ) {
                    $by     = 'dwd';
                    $frames = self::fetch_dwd( $key, $box, $now, true );
                }
            } else {
                $frames = 'dwd' === $source ? self::fetch_dwd( $key, $box, $now ) : self::fetch_rainviewer( $key, $box, $now );
            }
            if ( ! $frames ) {
                if ( ! self::$put_failed && ! self::$capped && ! NAWS_Radar_Store::in_backoff( $by ) ) {
                    NAWS_Radar_Store::pause( $by, self::PAUSE, 'returned no radar image' );
                }
                return false;
            }
            $new            = [
                'v'            => 1,
                'source'       => $source,
                'delivered_by' => $by,
                'updated'      => $now,
                'map'          => self::fetch_maps( $key, $box ),
                'frames'       => $frames,
            ];
            $new['retired'] = NAWS_Radar_Store::prune( $key, $old, $new, $now );
            if ( ! NAWS_Radar_Store::save_manifest( $key, $new ) ) {
                self::$put_failed = true;
                return false;
            }
            // Map tiles of another zoom (an earlier rule) are not used any more.
            NAWS_Radar_Store::delete_files( $key, array_diff(
                array_column( array_merge( (array) ( $old['map']['tiles'] ?? [] ), (array) ( $old['map']['fine'] ?? [] ) ), 'file' ),
                array_column( array_merge( $new['map']['tiles'], $new['map']['fine'] ), 'file' )
            ) );
            return true;
        } finally {
            foreach ( array_keys( self::$delivered ) as $ok ) {
                NAWS_Radar_Store::end_streak( $ok );
            }
            if ( self::$put_failed ) {
                NAWS_Logger::error( 'radar', 'The uploads folder is not writable, so the rain radar cannot store images.' );
                NAWS_Radar_Store::pause( $by, self::PAUSE, 'could not store images' );
            }
            NAWS_Radar_Store::unlock( $key );
        }
    }

    /**
     * The map: the tiles at map_zoom() and, once those are complete, the
     * finer layer one zoom further in that the player shows when zoomed in.
     */
    private static function fetch_maps( string $key, array $box ): array {
        $z     = NAWS_Radar_Geo::map_zoom( $box );
        $tiles = self::fetch_map( $key, $box, $z );
        $fine  = [];
        $need  = $z < NAWS_Radar_Geo::MAX_ZOOM ? count( NAWS_Radar_Geo::tiles( $box, $z + 1 ) ) : 0;
        if ( $need && count( $tiles ) === count( NAWS_Radar_Geo::tiles( $box, $z ) ) ) {
            $fine = self::fetch_map( $key, $box, $z + 1 );
        }
        return [
            'tiles'   => $tiles,
            'fine'    => $fine,
            'fine_ok' => $need > 0 && count( $fine ) === $need,
        ];
    }

    /** Map tiles of zoom $z: fetched once, kept on disk. Missing ones are tried again next run. */
    private static function fetch_map( string $key, array $box, int $z ): array {
        $out = [];
        $ok  = ! NAWS_Radar_Store::in_backoff( 'osm' );
        foreach ( NAWS_Radar_Geo::tiles( $box, $z ) as $t ) {
            $file  = sprintf( 'map/%d-%d-%d.png', $t['z'], $t['x'], $t['y'] );
            $entry = [
                'file' => $file,
                'left' => $t['left'],
                'top'  => $t['top'],
                'size' => $t['size'],
            ];
            if ( NAWS_Radar_Store::has( $key, $file ) ) {
                $out[] = $entry;
                continue;
            }
            if ( ! $ok ) {
                continue;
            }
            $r              = self::get( NAWS_Radar_Source::osm_tile_url( $t['z'], $t['x'], $t['y'] ) );
            [ $kind, $png ] = self::classify( $r );
            if ( 'fail' === $kind ) {
                NAWS_Radar_Store::start_backoff( 'osm', $r );
            }
            if ( 'fail' === $kind || 'cap' === $kind ) {
                $ok = false; // tiles already on disk still count
                continue;
            }
            if ( 'png' === $kind ) {
                self::delivered( 'osm' );
                if ( ! self::put( $key, $file, $png ) ) {
                    $ok = false;
                    continue;
                }
                $out[] = $entry;
            }
        }
        return $out;
    }

    /**
     * Bright Sky: every frame of the run from one request, painted here.
     * Times on the DWD quarter-hour grid, so the files are the same as the
     * map server's: a measured frame already on disk is reused, whoever
     * painted it; nowcast frames are always painted anew. A time missing
     * from the answer is left out - never a second request.
     *
     * @return array Frames like fetch_dwd(); [] when Bright Sky did not
     *               deliver (then start_backoff() has run, unless the run
     *               was out of requests or time, or could not store).
     */
    private static function fetch_brightsky( string $key, array $set, array $box, int $now ): array {
        $step = NAWS_Radar_Source::STEP;
        $grid = NAWS_Radar_Source::dwd_times( $now )[ NAWS_Radar_Source::PAST ]['t'];
        $r    = self::get(
            NAWS_Radar_Source::bs_url(
                (float) $set['lat'],
                (float) $set['lon'],
                (int) $set['km'],
                // Two steps before the oldest frame of the grid: a measurement may lag up
                // to two steps behind (more counts as stale), so base - PAST steps is
                // always inside the window.
                $grid - ( NAWS_Radar_Source::PAST + 2 ) * $step,
                $grid + ( NAWS_Radar_Source::AHEAD + 1 ) * $step
            )
        );
        if ( null === $r ) {
            return []; // capped
        }
        if ( is_wp_error( $r ) && self::$cut_short && NAWS_Radar_Store::timed_out( $r ) ) {
            self::$capped = true; // the run's time ran out, not Bright Sky
            return [];
        }
        if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
            NAWS_Radar_Store::start_backoff( 'brightsky', $r );
            return [];
        }
        // An answer we cannot use counts like no answer: quiet until it repeats.
        $unusable = new WP_Error( 'naws_radar_brightsky', 'unusable answer' );
        $data     = json_decode( (string) wp_remote_retrieve_body( $r ), true );
        unset( $r );
        $bbox    = is_array( $data ) ? self::bs_bbox( $data['bbox'] ?? null ) : null;
        $records = is_array( $data['radar'] ?? null ) ? $data['radar'] : [];
        unset( $data );

        // Record number per time; the newest measurement is named in "source"
        // (nowcast records name the measurement they start from).
        $at     = [];
        $newest = 0;
        foreach ( $records as $n => $rec ) {
            if ( ! is_array( $rec ) ) {
                continue;
            }
            $t = self::bs_time( $rec['timestamp'] ?? null );
            $m = is_string( $rec['source'] ?? null ) && preg_match( '/^RADARCOMP::RV::(.+)\z/', $rec['source'], $mm ) ? self::bs_time( $mm[1] ) : 0;
            $newest = max( $newest, $m );
            if ( $t && ( ! isset( $at[ $t ] ) || $m === $t ) ) {
                $at[ $t ] = $n; // a measurement wins over a nowcast of the same time
            }
        }
        // Stale data (newest measurement more than two steps behind the grid
        // base) is no answer: the map server gets the run.
        if ( null === $bbox || ! $at || ! $newest || $newest < $grid - 2 * $step ) {
            NAWS_Radar_Store::start_backoff( 'brightsky', $unusable );
            return [];
        }

        $base    = (int) ( floor( $newest / $step ) * $step );
        $bytes   = ( $bbox[2] - $bbox[0] + 1 ) * ( $bbox[3] - $bbox[1] + 1 ) * 2;
        $out     = [];
        $tried   = false;
        $painted = 0;
        for ( $i = -NAWS_Radar_Source::PAST; $i <= NAWS_Radar_Source::AHEAD; $i++ ) {
            $t        = $base + $i * $step;
            $forecast = $i > 0;
            $file     = $forecast ? sprintf( 'frames/f%d-%d.png', $t, $base ) : sprintf( 'frames/%d.png', $t );
            if ( $forecast || ! NAWS_Radar_Store::has( $key, $file ) ) {
                if ( ! isset( $at[ $t ] ) ) {
                    continue;
                }
                $cells = self::bs_grid( $records[ $at[ $t ] ], $bytes );
                $first = ! $tried;
                $tried = true;
                if ( null === $cells ) {
                    if ( $first ) {
                        // The first grid does not fit the bbox: the whole answer is suspect.
                        NAWS_Radar_Store::start_backoff( 'brightsky', $unusable );
                        return [];
                    }
                    continue;
                }
                $png = NAWS_Radar_Paint::frame( $box, $bbox, $cells );
                unset( $cells );
                $stored = self::put( $key, $file, $png );
                unset( $png );
                if ( ! $stored ) {
                    break;
                }
                ++$painted;
            }
            $out[] = [
                't'        => $t,
                'forecast' => $forecast,
                'file'     => $file,
            ];
        }
        if ( ! $painted ) {
            if ( ! self::$put_failed ) {
                NAWS_Radar_Store::start_backoff( 'brightsky', $unusable );
            }
            return [];
        }
        self::delivered( 'brightsky' );
        return $out;
    }

    /**
     * Bright Sky's bbox [ top, left, bottom, right ]: grid rows and columns,
     * inclusive, inside the RADOLAN grid (1200 x 1100). Null if not that.
     *
     * @param mixed $b
     * @return int[]|null
     */
    private static function bs_bbox( $b ): ?array {
        if ( ! is_array( $b ) || 4 !== count( $b ) ) {
            return null;
        }
        $b = array_values( $b );
        foreach ( $b as $v ) {
            if ( ! is_int( $v ) || $v < 0 ) {
                return null;
            }
        }
        [ $top, $left, $bottom, $right ] = $b;
        return $bottom >= $top && $right >= $left && $bottom < 1200 && $right < 1100 ? $b : null;
    }

    /** Unix time of an ISO 8601 string from Bright Sky; 0 if none. */
    private static function bs_time( $s ): int {
        $t = is_string( $s ) ? strtotime( $s ) : false;
        return false === $t ? 0 : (int) $t;
    }

    /**
     * One record's grid (uint16 little-endian), exactly $bytes long; null
     * if broken. Never unpacks more than $bytes.
     *
     * @param mixed $rec
     */
    private static function bs_grid( $rec, int $bytes ): ?string {
        $packed = is_array( $rec ) && is_string( $rec['precipitation_5'] ?? null ) ? $rec['precipitation_5'] : '';
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Bright Sky's "compressed" format is zlib + base64
        $raw = '' === $packed ? false : base64_decode( $packed, true );
        if ( false === $raw || '' === $raw ) {
            return null;
        }
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- broken or oversized data only warns; the result is checked
        $grid = @gzuncompress( $raw, $bytes );
        return is_string( $grid ) && strlen( $grid ) === $bytes ? $grid : null;
    }

    /**
     * DWD: measured frames are reused, nowcast frames belong to their run.
     * $standby: the map server stands in for Bright Sky in this run.
     */
    private static function fetch_dwd( string $key, array $box, int $now, bool $standby = false ): array {
        $times = NAWS_Radar_Source::dwd_times( $now );
        $base  = $times[ NAWS_Radar_Source::PAST ]['t'];
        $out   = [];
        foreach ( $times as $f ) {
            $file = $f['forecast'] ? sprintf( 'frames/f%d-%d.png', $f['t'], $base ) : sprintf( 'frames/%d.png', $f['t'] );
            if ( ! NAWS_Radar_Store::has( $key, $file ) ) {
                $r              = self::get( NAWS_Radar_Source::dwd_url( $box, $f['t'], $f['forecast'] ), self::DWD_TIMEOUT );
                [ $kind, $png ] = self::classify( $r );
                if ( 'fail' === $kind ) {
                    NAWS_Radar_Store::start_backoff( 'dwd', $r, $standby );
                    break;
                }
                if ( 'cap' === $kind ) {
                    break;
                }
                if ( 'skip' === $kind ) {
                    continue;
                }
                self::delivered( 'dwd' );
                if ( ! self::put( $key, $file, $png ) ) {
                    break;
                }
            }
            $out[] = [
                't'        => $f['t'],
                'forecast' => $f['forecast'],
                'file'     => $file,
            ];
        }
        return $out;
    }

    /**
     * RainViewer: the index, then the tiles of each frame (kept once
     * fetched), newest frame first so a capped run still shows "now".
     */
    private static function fetch_rainviewer( string $key, array $box, int $now ): array {
        $r = self::get( NAWS_Radar_Source::RV_INDEX );
        if ( null === $r ) {
            return [];
        }
        if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
            NAWS_Radar_Store::start_backoff( 'rainviewer', $r );
            return [];
        }
        $index = json_decode( (string) wp_remote_retrieve_body( $r ), true );
        $host  = is_array( $index ) ? NAWS_Radar_Source::rv_host( $index ) : null;
        if ( null === $host ) {
            NAWS_Radar_Store::start_backoff( 'rainviewer', $r );
            return [];
        }
        $tiles = NAWS_Radar_Geo::tiles( $box, NAWS_Radar_Geo::rv_zoom( $box ) );
        $out   = [];
        foreach ( array_reverse( NAWS_Radar_Source::rv_frames( $index, $now ) ) as $f ) {
            $parts = [];
            $mine  = [];
            foreach ( $tiles as $t ) {
                $file = sprintf( 'frames/%d-%d-%d-%d.png', $f['t'], $t['z'], $t['x'], $t['y'] );
                if ( ! NAWS_Radar_Store::has( $key, $file ) ) {
                    $tr             = self::get( NAWS_Radar_Source::rv_tile_url( $host, $f['path'], $t['z'], $t['x'], $t['y'] ) );
                    [ $kind, $png ] = self::classify( $tr );
                    if ( 'cap' === $kind ) {
                        // Keep the tiles of this frame: the next run reuses them,
                        // the daily sweep removes them if it never does.
                        break 2;
                    }
                    if ( 'fail' === $kind ) {
                        NAWS_Radar_Store::start_backoff( 'rainviewer', $tr );
                        NAWS_Radar_Store::delete_files( $key, $mine );
                        break 2;
                    }
                    if ( 'png' === $kind ) {
                        self::delivered( 'rainviewer' );
                    }
                    if ( 'png' === $kind && ! self::put( $key, $file, $png ) ) {
                        NAWS_Radar_Store::delete_files( $key, $mine );
                        break 2;
                    }
                    if ( 'skip' === $kind ) {
                        NAWS_Radar_Store::delete_files( $key, $mine );
                        continue 2;
                    }
                    $mine[] = $file;
                }
                $parts[] = [
                    'file' => $file,
                    'left' => $t['left'],
                    'top'  => $t['top'],
                    'size' => $t['size'],
                ];
            }
            $out[] = [
                't'        => $f['t'],
                'forecast' => false,
                'tiles'    => $parts,
            ];
        }
        usort( $out, static fn( $a, $b ) => $a['t'] <=> $b['t'] );
        return $out;
    }

    /** Hooks: the background run, the REST route, clean-up when switched off, privacy text. */
    public static function init(): void {
        add_action( self::HOOK_REFRESH, [ __CLASS__, 'refresh' ] );
        add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
        add_action( 'admin_init', [ __CLASS__, 'privacy_text' ] );
        add_action(
            'update_option_naws_settings',
            static function ( $old, $new ) {
                if ( ! empty( $old['radar_enabled'] ) && empty( $new['radar_enabled'] ) ) {
                    NAWS_Radar_Store::clear_all();
                }
            },
            10,
            2
        );
    }

    /** @return array{width:string, height:int, km:mixed, source:string} */
    public static function normalise_atts( array $atts ): array {
        $w = trim( (string) ( $atts['width'] ?? '100%' ) );
        if ( ! preg_match( '/^\d{1,4}(px|%)?$/', $w ) ) {
            $w = '100%';
        } elseif ( ctype_digit( $w ) ) {
            $w .= 'px';
        }
        $h = is_numeric( $atts['height'] ?? null ) ? (int) $atts['height'] : 420;
        // The attribute wins when it names a source (so source="auto" can
        // override the setting); otherwise the setting decides.
        $valid = [ 'auto', 'brightsky', 'dwd', 'rainviewer' ];
        $s     = $atts['source'] ?? '';
        if ( ! is_string( $s ) || ! in_array( $s, $valid, true ) ) {
            $o = get_option( 'naws_settings', [] );
            $s = is_array( $o ) ? (string) ( $o['radar_source'] ?? '' ) : '';
            $s = in_array( $s, $valid, true ) ? $s : 'auto';
        }
        return [
            'width'  => $w,
            'height' => max( 200, min( 1200, $h ) ),
            'km'     => $atts['km'] ?? (string) NAWS_Radar_Geo::KM_DEFAULT,
            'source' => $s,
        ];
    }

    /**
     * One background run when the set is missing or older than MAX_AGE -
     * and the last attempt is too, so a failing run is not repeated at the
     * rate pages are viewed.
     */
    public static function maybe_schedule( string $key, ?array $m, int $now ): void {
        $set = NAWS_Radar_Store::sets()[ $key ] ?? [];
        if ( $now - (int) ( $m['updated'] ?? 0 ) < self::MAX_AGE || $now - (int) ( $set['last_try'] ?? 0 ) < self::MAX_AGE ) {
            return;
        }
        if ( wp_next_scheduled( self::HOOK_REFRESH, [ $key ] ) ) {
            return;
        }
        wp_schedule_single_event( $now, self::HOOK_REFRESH, [ $key ] );
    }

    /** What the player gets: own URLs and times only. */
    public static function payload( string $key, ?array $m, string $source, int $now ): array {
        $fmt     = (string) get_option( 'time_format', 'H:i' );
        $updated = (int) ( $m['updated'] ?? 0 );
        $stale   = ! $m || $now - $updated > self::STALE;
        $frames  = [];
        foreach ( $stale ? [] : (array) ( $m['frames'] ?? [] ) as $f ) {
            $e = [
                't'        => (int) $f['t'],
                'label'    => wp_date( $fmt, (int) $f['t'] ),
                'forecast' => ! empty( $f['forecast'] ),
            ];
            if ( isset( $f['file'] ) ) {
                $e['img'] = NAWS_Radar_Store::url( $key, $f['file'] );
            } else {
                $e['tiles'] = array_map(
                    static fn( $t ) => [ NAWS_Radar_Store::url( $key, $t['file'] ), $t['left'], $t['top'], $t['size'] ],
                    (array) ( $f['tiles'] ?? [] )
                );
            }
            $frames[] = $e;
        }
        return [
            'key'          => $key,
            // The player knows two palettes: both German sets use the DWD one.
            'source'       => in_array( $source, [ 'brightsky', 'dwd' ], true ) ? 'dwd' : 'rainviewer',
            // Who really delivered the frames (the credit line names it).
            'deliveredBy'  => (string) ( $m['delivered_by'] ?? '' ),
            'updated'      => $updated,
            'updatedLabel' => $updated ? wp_date( $fmt, $updated ) : '',
            'stale'        => $stale,
            'rest'         => rest_url( 'naws/v1/radar/' . $key ),
            'frames'       => $frames,
            'map'          => array_map(
                static fn( $t ) => [ NAWS_Radar_Store::url( $key, $t['file'] ), $t['left'], $t['top'], $t['size'] ],
                (array) ( $m['map']['tiles'] ?? [] )
            ),
            // Only a complete finer layer: a half one would leave holes when zoomed in.
            'fine'         => empty( $m['map']['fine_ok'] ) ? [] : array_map(
                static fn( $t ) => [ NAWS_Radar_Store::url( $key, $t['file'] ), $t['left'], $t['top'], $t['size'] ],
                (array) ( $m['map']['fine'] ?? [] )
            ),
        ];
    }

    private static function admin_hint( string $label ): string {
        return current_user_can( 'manage_options' )
            ? '<p class="naws-radar-hint">' . esc_html( naws_label( $label ) ) . '</p>'
            : '';
    }

    public static function render( array $atts, int $now = 0 ): string {
        $now = $now ? $now : time();
        if ( ! self::enabled() ) {
            return self::admin_hint( 'rd_admin_off' );
        }
        $loc = NAWS_Forecast::resolve_location();
        if ( ! isset( $loc['lat'], $loc['lon'] ) ) {
            return self::admin_hint( 'rd_admin_noloc' );
        }
        $a      = self::normalise_atts( $atts );
        // 0.01 degrees, about 1 km: the radar centre must not pinpoint the station.
        $lat    = round( (float) $loc['lat'], 2 );
        $lon    = round( (float) $loc['lon'], 2 );
        $source = NAWS_Radar_Source::pick( $a['source'], $lat, $lon );
        $km     = NAWS_Radar_Geo::clamp_km( $a['km'], $source );
        $key    = NAWS_Radar_Store::key( $lat, $lon, $km, $source );
        NAWS_Radar_Store::remember(
            $key,
            [
                'lat'    => $lat,
                'lon'    => $lon,
                'km'     => $km,
                'source' => $source,
            ],
            $now
        );
        $m = NAWS_Radar_Store::manifest( $key );
        self::maybe_schedule( $key, $m, $now );

        $naws_rd        = self::payload( $key, $m, $source, $now );
        $naws_rd_state  = ! $m ? 'preparing' : ( $naws_rd['stale'] ? 'unavailable' : 'ready' );
        $naws_rd_width  = $a['width'];
        $naws_rd_height = $a['height'];
        $naws_rd_place  = (string) ( $loc['name'] ?? '' );
        $naws_rd_asof   = $naws_rd['updated'] > 0 && $now - $naws_rd['updated'] > self::AS_OF;
        ob_start();
        include NAWS_PLUGIN_DIR . 'templates/radar.php';
        return (string) ob_get_clean();
    }

    public static function register_routes(): void {
        register_rest_route(
            'naws/v1',
            '/radar/(?P<key>[a-f0-9]{12})',
            [
                'methods'             => 'GET',
                'callback'            => [ __CLASS__, 'rest_manifest' ],
                // Public on purpose, unlike the key-protected routes of
                // NAWS_Rest_API: it answers only for sets this site has
                // shown on a page, and hands out times and URLs of images
                // on this site - what the page itself already contains.
                'permission_callback' => '__return_true',
            ]
        );
    }

    /**
     * @param WP_REST_Request|array $request
     * @param int                   $now     for tests; 0 = time()
     */
    public static function rest_manifest( $request, int $now = 0 ) {
        $key = (string) $request['key'];
        $set = NAWS_Radar_Store::sets()[ $key ] ?? null;
        if ( ! self::enabled() || ! is_array( $set ) ) {
            return new WP_Error( 'naws_radar_unknown', 'Unknown radar.', [ 'status' => 404 ] );
        }
        $now = $now ? $now : time();
        // A page served from a cache never runs render(): the player's
        // question is then the only sign that the set is still shown.
        NAWS_Radar_Store::remember(
            $key,
            [
                'lat'    => (float) ( $set['lat'] ?? 0 ),
                'lon'    => (float) ( $set['lon'] ?? 0 ),
                'km'     => (int) ( $set['km'] ?? 0 ),
                'source' => (string) ( $set['source'] ?? '' ),
            ],
            $now
        );
        $m   = NAWS_Radar_Store::manifest( $key );
        self::maybe_schedule( $key, $m, $now );
        $res = rest_ensure_response( self::payload( $key, $m, (string) $set['source'], $now ) );
        $res->header( 'Cache-Control', 'no-store' );
        return $res;
    }

    /** From the daily cron run. */
    public static function daily_cleanup( int $now = 0 ): int {
        if ( ! self::enabled() && ! NAWS_Radar_Store::sets() ) {
            return 0; // never used or already cleared: nothing to look at
        }
        return NAWS_Radar_Store::cleanup( $now ? $now : time() );
    }

    /** Suggested text for the site's privacy policy page. */
    public static function privacy_text(): void {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }
        wp_add_privacy_policy_content(
            'XTX Integration for Netatmo',
            '<p>' . esc_html__( 'If the rain radar is switched on, this website fetches radar data of the Deutscher Wetterdienst through Bright Sky (api.brightsky.dev), or from the DWD map server (maps.dwd.de) or RainViewer (rainviewer.com), and map tiles from OpenStreetMap (tile.openstreetmap.org) and stores them on its own server. Only the map section around the weather station (the centre rounded to 0.01 degrees, the radius) and the time are sent, together with a User-Agent header that names the plugin, its version and the address of this website. Visitors\' browsers load the images from this website only; no visitor data, IP address or cookie reaches these services.', 'xtx-integration-for-netatmo' ) . '</p>'
        );
    }
}
