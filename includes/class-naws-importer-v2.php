<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Historical data importer
 *
 * Used by the background history import, the nightly summary, its catch-up
 * and the admin "run daily summary" button: every daily row is built here.
 *
 * Strategy:
 *  - One row per day per station in naws_daily_summary
 *  - Each module contributes its columns to that one row via UPSERT
 *  - Daily values straight from getmeasure scale=1day (one value per day,
 *    up to 1024 days per call) for the base station, outdoor, indoor and rain
 *    modules. Netatmo stamps them at midnight in the STATION's time zone.
 *    Temperature min/max come from min_temp/max_temp (Netatmo's fine data);
 *    humidity, CO2, noise arrive as whole numbers.
 *  - Wind stays at scale=1hour (40 days per call): Netatmo's daily WindAngle
 *    is no circular mean (compared on dev 2026-12-07: median 14 degrees off,
 *    up to 180), so avg WindStrength, max GustStrength and the circular-mean
 *    WindAngle are still built here from hourly values.
 *  - Pressure: filtered to 850-1100 hPa
 */
class NAWS_Importer {

    const FETCH_TYPES = [
        'NAMain'    => [ 'Temperature', 'Pressure', 'Humidity' ],
        'NAModule1' => [ 'Temperature', 'min_temp', 'max_temp', 'Humidity' ],
        'NAModule2' => [ 'WindStrength', 'WindAngle', 'GustStrength', 'GustAngle' ],
        'NAModule3' => [ 'sum_rain' ],
        'NAModule4' => [ 'Temperature', 'Humidity', 'CO2', 'Noise' ],
    ];

    /** getmeasure returns at most 1024 values per call. */
    const MAX_VALUES = 1024;

    /** Scale a module class is fetched at. */
    public static function scale_for( string $class ): string {
        return 'NAModule2' === $class ? '1hour' : '1day';
    }

    /** Days one call covers at that scale: 1024 daily or 40 x 24 hourly values. */
    public static function days_per_chunk( string $scale ): int {
        return '1hour' === $scale ? 40 : self::MAX_VALUES;
    }

    /**
     * Last second of the section that starts at $begin: the end of the
     * N-th calendar day in $tz (the zone the values are dated in), not
     * N x 86400 seconds. Across a DST change fixed seconds would end a
     * section at 23:00 or 01:00, split a day over two sections, and the
     * second would overwrite it from a single hour; a daily section could
     * also hold 1025 midnights against a limit of 1024.
     */
    public static function chunk_end( int $begin, int $end, string $scale, DateTimeZone $tz ): int {
        $next = ( new DateTimeImmutable( '@' . $begin ) )->setTimezone( $tz )->setTime( 0, 0 )
            ->modify( '+' . self::days_per_chunk( $scale ) . ' days' );
        return min( $end, $next->getTimestamp() - 1 );
    }

    /**
     * Start of the first day with wind data in [$begin, $end], from one
     * scale=1day call over up to 1024 days. Nothing found: the second after
     * the searched range (null if that is past $end). On an error the caller
     * just goes on with $begin.
     */
    private static function first_wind_day( $api, string $device_id, string $module_id, int $begin, int $end, DateTimeZone $tz ): ?int {
        $probe_end = self::chunk_end( $begin, $end, '1day', $tz );
        $body      = $api->get_measure( $device_id, $module_id, [ 'WindStrength' ], $begin, $probe_end, '1day', false, self::MAX_VALUES, true );
        if ( is_wp_error( $body ) ) {
            return $begin;
        }
        $days = $body ? array_keys( self::parse_response( $body, [ 'WindStrength' ], self::station_timezone( $device_id ) ) ) : [];
        sort( $days );
        foreach ( $days as $day ) {
            $ts = ( new DateTimeImmutable( $day . ' 00:00:00', $tz ) )->getTimestamp();
            if ( $ts >= $begin ) {
                return $ts;
            }
        }
        return $probe_end < $end ? $probe_end + 1 : null;
    }

    /** Zone the values of a module are dated in: station zone for daily values, site zone for the hourly wind. */
    public static function bucket_zone( string $device_id, string $module_type ): DateTimeZone {
        $class = self::classify_module( $module_type );
        return ( $class && '1day' === self::scale_for( $class ) ) ? self::station_timezone( $device_id ) : naws_timezone();
    }

    /** Unix bounds of Y-m-d $from 00:00:00 to $to 23:59:59 in $tz. */
    public static function day_bounds( string $from, string $to, DateTimeZone $tz ): array {
        return [
            ( new DateTimeImmutable( $from . ' 00:00:00', $tz ) )->getTimestamp(),
            ( new DateTimeImmutable( $to . ' 23:59:59', $tz ) )->getTimestamp(),
        ];
    }

    // ──────────────────────────────────────────────────────────────────
    // Public
    // ──────────────────────────────────────────────────────────────────

    public static function get_import_types( $module_type ) {
        $class = self::classify_module( $module_type );
        if ( ! $class ) return [];
        return self::FETCH_TYPES[ $class ] ?? [];
    }

    /** Option: station_id => IANA time zone, from getstationsdata place.timezone. */
    const OPT_STATION_TZ = 'naws_station_timezones';

    /**
     * Time zone a station's daily values belong to.
     *
     * Netatmo stamps scale=1day values at midnight in the station's own zone,
     * not in WordPress's. Falls back to the site zone when unknown or invalid.
     */
    public static function station_timezone( string $station_id ): DateTimeZone {
        $zones = get_option( self::OPT_STATION_TZ, [] );
        $name  = is_array( $zones ) ? ( $zones[ $station_id ] ?? '' ) : '';
        if ( is_string( $name ) && '' !== $name ) {
            try {
                return new DateTimeZone( $name );
            } catch ( \Exception $e ) {
                return naws_timezone(); // Unknown zone name: use the site zone.
            }
        }
        return naws_timezone();
    }

    /**
     * station_id => time zone name, from a getstationsdata device list. Pure.
     */
    public static function station_timezones_from( array $devices ): array {
        $zones = [];
        foreach ( $devices as $device ) {
            $id = $device['_id'] ?? '';
            $tz = $device['place']['timezone'] ?? '';
            if ( is_string( $id ) && '' !== $id && is_string( $tz ) && '' !== $tz ) {
                $zones[ $id ] = $tz;
            }
        }
        return $zones;
    }

    public static function classify_module( $module_type ) {
        $map = [
            'NAMain'    => 'NAMain',
            'NAModule1' => 'NAModule1',
            'NAModule2' => 'NAModule2',
            'NAModule3' => 'NAModule3',
            'NAModule4' => 'NAModule4',
            'NHC'       => 'NAMain',
        ];
        return $map[ $module_type ] ?? null;
    }

    /**
     * Fetch one chunk for one module and upsert into naws_daily_summary.
     * Uses station_id (not module_id) as the row key so all modules
     * contribute to the same row per day.
     */
    public static function fetch_chunk( $device_id, $module_id, $module_type, $date_begin, $date_end ) {
        $class = self::classify_module( $module_type );
        $types = $class ? ( self::FETCH_TYPES[ $class ] ?? [] ) : [];

        if ( empty( $types ) ) {
            return new WP_Error( 'skip', "Module type {$module_type} is not imported." );
        }

        // Daily modules: scale=1day, real_time=true (days aligned to the
        // station's midnight). Wind: hourly, aggregated below, as before.
        // Callers pass bounds at midnight of bucket_zone() (day_bounds()).
        $scale     = self::scale_for( $class );
        $daily_scale = ( '1day' === $scale );
        // optimize=false: every value carries its own timestamp. The compact
        // form gives one start time plus a fixed step, which drifts by an hour
        // across a DST change and would put a value on the wrong day.
        $optimize  = false;
        $real_time = $daily_scale;
        $tz        = self::bucket_zone( (string) $device_id, (string) $module_type );

        $chunk_end = self::chunk_end( (int) $date_begin, (int) $date_end, $scale, $tz );
        $next_section = $chunk_end < $date_end ? $chunk_end + 1 : null;

        $api  = new NAWS_API();
        $body = $api->get_measure(
            $device_id, $module_id, $types,
            $date_begin, $chunk_end,
            $scale, $optimize, self::MAX_VALUES, $real_time
        );

        if ( is_wp_error( $body ) ) return $body;

        if ( empty( $body ) ) {
            // No data in the whole section (module not yet installed, sensor
            // offline, dry spell for rain). Move on to the next section: one
            // day at a time would cost up to 1024 calls for nothing. For the
            // hourly wind an empty 40 days usually means a From date before
            // the gauge existed: one daily call finds its first day instead of
            // dozens of empty 40-day calls.
            if ( ! $daily_scale && null !== $next_section ) {
                $next_section = self::first_wind_day( $api, (string) $device_id, (string) $module_id, $next_section, (int) $date_end, $tz );
            }
            return [
                'inserted'     => 0,
                'rows_fetched' => 0,
                'next_begin'   => $next_section,
                'debug'        => [ 'note' => 'No data in this section – moving to the next one' ],
            ];
        }

        // Parse API response into daily buckets
        $daily = self::parse_response( $body, $types, $tz );

        if ( empty( $daily ) ) {
            return [
                'inserted'     => 0,
                'rows_fetched' => 0,
                'next_begin'   => $next_section,
                'debug'        => [ 'note' => 'Response received but parsed 0 days' ],
            ];
        }

        $station_id = self::get_station_id( $module_id ) ?: $device_id;
        // NAModule4: each indoor module gets its own row (module_id as key).
        // All other modules share one row per station (station_id as key).
        $row_key    = ( $class === 'NAModule4' ) ? $module_id : $station_id;
        $inserted   = 0;

        // Compute allowed day range from the ORIGINAL function parameters (not modified vars).
        // The API sometimes returns ±1 extra day; we only save days within [date_begin..date_end].
        $tz_filter   = $tz;
        $allowed_min   = ( new DateTimeImmutable( '@' . $date_begin ) )
                            ->setTimezone( $tz_filter )
                            ->format( 'Y-m-d' );
        $allowed_max   = ( new DateTimeImmutable( '@' . $date_end ) )
                            ->setTimezone( $tz_filter )
                            ->format( 'Y-m-d' );

        $skipped_days = [];

        foreach ( $daily as $day_date => $vals ) {
            // Skip days outside the requested range
            if ( $day_date < $allowed_min || $day_date > $allowed_max ) {
                $skipped_days[] = $day_date;
                continue;
            }

            // Build only the columns this module contributes
            $cols = self::map_to_columns( $class, $vals );
            if ( empty( $cols ) ) continue;

            // Not a skipped day but a lost one: the caller must try the section
            // again instead of moving on. Days already stored are simply
            // written once more then.
            if ( ! self::upsert_by_station( $row_key, $station_id, $day_date, $cols, $allowed_min, $allowed_max ) ) {
                return new WP_Error( 'db_write_failed', "The daily values of {$day_date} could not be stored in the database. See the plugin log." );
            }
            $inserted++;
        }

        $last_day = max( array_keys( $daily ) );

        // A section never holds more than MAX_VALUES values (1024 days, or
        // 40 x 24 hours), so Netatmo cannot have cut the answer short: the
        // next section starts right after this one, even if its last days
        // were empty.
        return [
            'inserted'     => $inserted,
            'rows_fetched' => count( $daily ),
            'next_begin'   => $next_section,
            'debug'        => [
                'class' => $class,
                'types' => $types,
                'first' => array_key_first( $daily ),
                'last'  => $last_day,
            ],
        ];
    }

    public static function build_job_list( $date_begin, $date_end ) {
        $modules = NAWS_Database::get_modules( true );
        $jobs    = [];
        foreach ( $modules as $m ) {
            $types = self::get_import_types( $m['module_type'] );
            if ( empty( $types ) ) continue;
            $jobs[] = [
                'module_id'   => $m['module_id'],
                'module_name' => NAWS_Helpers::display_name( $m ),
                'module_type' => $m['module_type'],
                'device_id'   => $m['station_id'],
                'types'       => $types,
                'date_begin'  => $date_begin,
                'date_end'    => $date_end,
                'total_days'  => (int) ceil( ( $date_end - $date_begin ) / DAY_IN_SECONDS ),
            ];
        }
        return $jobs;
    }

    // ──────────────────────────────────────────────────────────────────
    // Private helpers
    // ──────────────────────────────────────────────────────────────────

    /**
     * Calendar date of a Unix timestamp in the given zone.
     * e.g. 1713479400 = 2024-04-18 22:30 UTC = 2024-04-19 00:30 Berlin → "2024-04-19"
     */
    private static function ts_to_local_date( int $ts, DateTimeZone $tz ): string {
        // '@timestamp' creates UTC object; setTimezone() then converts to local date correctly
        return ( new DateTimeImmutable( '@' . $ts ) )
                    ->setTimezone( $tz )
                    ->format( 'Y-m-d' );
    }

    /**
     * Parse a getmeasure answer into daily buckets.
     *
     *   scale=1hour → many timestamps per day, aggregated later
     *   scale=1day  → one timestamp per day (midnight in the station's zone)
     *
     * Returns: [ 'Y-m-d' => [ 'TypeName' => [v, ...], ... ], ... ]
     *
     * @param DateTimeZone $tz Zone whose calendar days the values belong to.
     */
    public static function parse_response( array $body, array $types, DateTimeZone $tz ): array {
        $daily = [];

        // Detect format: optimize=true returns a sequential array of entry objects
        // [ { "beg_time": ts, "step_time": s, "value": [[v],[v],...] } ]
        // optimize=false returns an associative array keyed by Unix timestamp
        // { "1713479400": [v], "1713483000": [v], ... }
        //
        // Key distinction: optimize=true → first key is integer 0, value is an array with beg_time
        //                  optimize=false → first key is a large Unix timestamp string
        $first_key = array_key_first( $body );
        $is_optimized = (
            $first_key === 0
            && is_array( $body[0] )
            && isset( $body[0]['beg_time'] )
        );

        if ( $is_optimized ) {
            // Format B: optimize=true → [ { beg_time, step_time, value: [[v1,v2], ...] } ]
            foreach ( $body as $entry ) {
                if ( ! isset( $entry['beg_time'], $entry['value'] ) ) continue;
                $ts   = intval( $entry['beg_time'] );
                $step = intval( $entry['step_time'] ?? 86400 );
                foreach ( $entry['value'] as $i => $val_arr ) {
                    if ( ! is_array( $val_arr ) ) $val_arr = [ $val_arr ];
                    $entry_ts = $ts + ( $i * $step );
                    // Daily steps: date of the middle of the bucket. beg_time
                    // plus n x 86400 drifts an hour across a DST change, and
                    // midnight minus an hour is the day before.
                    if ( $step >= DAY_IN_SECONDS ) {
                        $entry_ts += intdiv( $step, 2 );
                    }
                    $day_key  = self::ts_to_local_date( $entry_ts, $tz );
                    foreach ( $types as $j => $type ) {
                        $v = $val_arr[ $j ] ?? null;
                        if ( $v !== null && $v !== false ) {
                            $daily[ $day_key ][ $type ][] = floatval( $v );
                        }
                    }
                }
            }
            return $daily;
        }

        // Format A: optimize=false → { "1713479400": [v1, v2], ... }
        foreach ( $body as $ts_str => $val_arr ) {
            if ( ! is_numeric( $ts_str ) ) continue;
            $ts      = intval( $ts_str );
            $day_key = self::ts_to_local_date( $ts, $tz );
            if ( ! is_array( $val_arr ) ) $val_arr = [ $val_arr ];
            foreach ( $types as $j => $type ) {
                $v = $val_arr[ $j ] ?? null;
                if ( $v !== null && $v !== false ) {
                    $daily[ $day_key ][ $type ][] = floatval( $v );
                }
            }
        }
        return $daily;
    }

    /**
     * Map parsed hourly values for one module class to DB column values.
     * Returns only the columns this module contributes.
     */
    public static function map_to_columns( string $class, array $vals ): array {
        $cols = [];

        if ( $class === 'NAModule1' ) {
            // Outdoor temperature + humidity module
            // Daily values bring Netatmo's own min/max (from its fine data);
            // hourly values fall back to the extremes of the hourly means.
            $temps = $vals['Temperature'] ?? [];
            $mins  = $vals['min_temp'] ?? $temps;
            $maxs  = $vals['max_temp'] ?? $temps;
            if ( ! empty( $mins ) ) {
                $cols['temp_min'] = round( min( $mins ), 1 );
            }
            if ( ! empty( $maxs ) ) {
                $cols['temp_max'] = round( max( $maxs ), 1 );
            }
            if ( ! empty( $temps ) ) {
                $cols['temp_avg'] = round( array_sum( $temps ) / count( $temps ), 1 );
            }
            $hum = $vals['Humidity'] ?? [];
            if ( ! empty( $hum ) ) {
                $cols['humidity_avg'] = round( array_sum( $hum ) / count( $hum ), 1 );
            }

        } elseif ( $class === 'NAMain' ) {
            // Main station: indoor temperature, pressure, indoor humidity
            $temp = $vals['Temperature'] ?? [];
            if ( ! empty( $temp ) ) {
                $cols['indoor_temp_avg'] = round( array_sum( $temp ) / count( $temp ), 1 );
            }
            $press = $vals['Pressure'] ?? $vals['AbsolutePressure'] ?? [];
            // Filter invalid values (only sea-level pressure range)
            $press = array_values( array_filter( $press, fn($v) => $v > 850 && $v < 1100 ) );
            if ( ! empty( $press ) ) {
                $cols['pressure_avg'] = round( array_sum( $press ) / count( $press ), 1 );
            }
            $hum = $vals['Humidity'] ?? [];
            if ( ! empty( $hum ) ) {
                $cols['indoor_humidity_avg'] = round( array_sum( $hum ) / count( $hum ), 1 );
            }

        } elseif ( $class === 'NAModule2' ) {
            // Wind module
            $wind = $vals['WindStrength'] ?? [];
            if ( ! empty( $wind ) ) {
                $cols['wind_avg'] = round( array_sum( $wind ) / count( $wind ), 1 );
            }
            $gust = $vals['GustStrength'] ?? [];
            if ( ! empty( $gust ) ) {
                $cols['gust_max'] = round( max( $gust ), 1 );
            }
            // Circular mean for wind angle
            $angles = $vals['WindAngle'] ?? [];
            if ( ! empty( $angles ) ) {
                $sin_sum = array_sum( array_map( fn($a) => sin( deg2rad( $a ) ), $angles ) );
                $cos_sum = array_sum( array_map( fn($a) => cos( deg2rad( $a ) ), $angles ) );
                $cols['wind_angle'] = round( fmod( rad2deg( atan2( $sin_sum, $cos_sum ) ) + 360, 360 ), 0 );
            }

        } elseif ( $class === 'NAModule4' ) {
            // Additional indoor module: temp, humidity, CO2, noise
            $temp = $vals['Temperature'] ?? [];
            if ( ! empty( $temp ) ) {
                $cols['indoor_temp_avg'] = round( array_sum( $temp ) / count( $temp ), 1 );
            }
            $hum = $vals['Humidity'] ?? [];
            if ( ! empty( $hum ) ) {
                $cols['indoor_humidity_avg'] = round( array_sum( $hum ) / count( $hum ), 1 );
            }
            $co2 = $vals['CO2'] ?? [];
            if ( ! empty( $co2 ) ) {
                $cols['co2_avg'] = round( array_sum( $co2 ) / count( $co2 ), 1 );
            }
            $noise = $vals['Noise'] ?? [];
            if ( ! empty( $noise ) ) {
                $cols['noise_avg'] = round( array_sum( $noise ) / count( $noise ), 1 );
            }

        } elseif ( $class === 'NAModule3' ) {
            // scale=1day + type=sum_rain + real_time=true (optimize=false)
            // → one value per day = correct daily total in mm
            $rain = array_values( array_filter(
                $vals['sum_rain'] ?? $vals['Rain'] ?? [],
                fn($v) => $v >= 0
            ) );
            if ( ! empty( $rain ) ) {
                // 1day scale returns exactly one value; sum as safety net
                $cols['rain_sum'] = round( array_sum( $rain ), 1 );
            }
            // Dry days: API omits the day entirely → rain_sum stays NULL
        }

        return $cols;
    }

    /**
     * Upsert a daily row keyed by station_id + day_date.
     * All modules write to the SAME row – so Temp, Pressure and Rain
     * end up in one row per day instead of three separate rows.
     */
    private static function upsert_by_station( $module_id, $station_id, $day_date, $cols, $min_date = null, $max_date = null ): bool {
        // Hard date-range guard: reject days outside the requested window
        // This is the final safety net regardless of any upstream filter issues
        if ( $min_date !== null && $day_date < $min_date ) return true;
        if ( $max_date !== null && $day_date > $max_date ) return true;

        global $wpdb;
        $table = $wpdb->prefix . NAWS_TABLE_DAILY;

        $allowed = [
            'temp_min', 'temp_max', 'temp_avg',
            'pressure_avg',
            'rain_sum',
            'humidity_avg',
            'indoor_temp_avg', 'indoor_humidity_avg',
            'co2_avg', 'noise_avg',
            'wind_avg', 'gust_max', 'wind_angle',
        ];
        $cols    = array_intersect_key( $cols, array_flip( $allowed ) );
        if ( empty( $cols ) ) return true;

        $col_keys  = array_keys( $cols );
        // %i for column identifiers (WP 6.2+); %f for values
        $col_ph    = implode( ', ', array_fill( 0, count( $cols ), '%i' ) );
        $val_ph    = implode( ', ', array_fill( 0, count( $cols ), '%f' ) );
        // ON DUPLICATE KEY UPDATE: 3 %i per column (LHS, VALUES arg, COALESCE fallback)
        $on_dup_ph = implode( ', ', array_fill( 0, count( $cols ), '%i = COALESCE(VALUES(%i), %i)' ) );

        $on_dup_params = [];
        foreach ( $col_keys as $k ) {
            $on_dup_params[] = $k; // LHS column
            $on_dup_params[] = $k; // VALUES( col )
            $on_dup_params[] = $k; // COALESCE fallback
        }

        $params = array_merge(
            $col_keys,                                                          // %i: INSERT column list
            [ $module_id, $station_id, $day_date, $day_date . ' 00:00:00' ],  // %s: fixed columns
            array_values( $cols ),                                              // %f: sensor values
            $on_dup_params                                                       // %i x3: ON DUPLICATE
        );

        $result = $wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- {$table} is prefix+constant; column names passed as %i identifiers; placeholder count is dynamic
            "INSERT INTO {$table} (module_id, station_id, day_date, created_at, {$col_ph})
             VALUES (%s, %s, %s, %s, {$val_ph})
             ON DUPLICATE KEY UPDATE {$on_dup_ph}",
            $params
        ) );

        if ( $result === false ) {
            NAWS_Logger::error( 'importer', 'upsert_by_station failed: ' . $wpdb->last_error, [
                'station_id' => $station_id,
                'day_date'   => $day_date,
            ] );
            return false;
        }
        return true;
    }

    private static function get_station_id( $module_id ) {
        global $wpdb;
        $sid = $wpdb->get_var( $wpdb->prepare(
            "SELECT station_id FROM {$wpdb->prefix}naws_modules WHERE module_id = %s",
            $module_id
        ) );

        if ( ! $sid ) {
            NAWS_Logger::warning( 'importer', 'get_station_id: no station found for module, using fallback', [
                'module_id' => $module_id,
            ] );
        }

        return $sid ?: $module_id;
    }
}
