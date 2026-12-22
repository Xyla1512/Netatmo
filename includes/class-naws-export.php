<?php
/**
 * Export / Import handler for NAWS.
 *
 * Supports two export modes:
 *  1. Weather data only  – naws_daily_summary rows
 *  2. Full backup        – daily_summary + modules + settings + display prefs
 *
 * Sensitive data (API tokens, keys, the Netatmo Client ID and Secret) is
 * NEVER included in exports.
 *
 * @package NAWS
 * @since   1.3.0
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class NAWS_Export {

    /** Format version for forward compatibility. */
    const EXPORT_VERSION = '1.0';

    /** Max rows per DB query batch during export. */
    const BATCH_SIZE = 5000;

    /** Max rows per import chunk (AJAX). */
    const IMPORT_BATCH = 500;

    /** Options that must NEVER be exported. */
    const SENSITIVE_OPTIONS = [
        'naws_access_token',
        'naws_refresh_token',
        'naws_token_expiry',
        'naws_rest_api_key',
        'naws_oauth_state',
        'naws_oauth_state_time',
        'naws_oauth_debug',
    ];

    /** Columns to include from naws_daily_summary (excluding auto-generated). */
    const DAILY_COLUMNS = [
        'module_id', 'station_id', 'day_date',
        'temp_min', 'temp_max', 'temp_avg',
        'pressure_avg', 'rain_sum', 'humidity_avg',
        'indoor_temp_avg', 'indoor_humidity_avg',
        'co2_avg', 'noise_avg',
        'wind_avg', 'gust_max', 'wind_angle',
    ];

    /** The measured values among DAILY_COLUMNS; NULL means "not measured". */
    const VALUE_COLUMNS = [
        'temp_min', 'temp_max', 'temp_avg', 'pressure_avg', 'rain_sum',
        'humidity_avg', 'indoor_temp_avg', 'indoor_humidity_avg',
        'co2_avg', 'noise_avg', 'wind_avg', 'gust_max', 'wind_angle',
    ];

    /** Netatmo app credentials inside naws_settings: they stay on this site. */
    const CREDENTIAL_KEYS = [ 'client_id', 'client_secret' ];

    /** Seconds an uploaded import file stays usable. */
    const UPLOAD_TTL = HOUR_IN_SECONDS;

    /** Columns to include from naws_modules (excluding auto-generated). */
    const MODULE_COLUMNS = [
        'module_id', 'station_id', 'module_name', 'module_type',
        'data_types', 'last_seen', 'firmware', 'battery_vp',
        'rf_status', 'is_active', 'latitude', 'longitude',
    ];

    // ================================================================
    // Export: Weather Data Only
    // ================================================================

    /**
     * Stream weather data export as JSON download.
     * Uses php://output for memory efficiency on large datasets.
     */
    public static function export_weather_data() {
        global $wpdb;

        $table = $wpdb->prefix . NAWS_TABLE_DAILY;
        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $filename = 'naws-weather-data-' . gmdate( 'Y-m-d' ) . '.json';
        self::send_download_headers( $filename );

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

        // Write opening JSON + meta
        $meta = self::build_meta( 'weather_data', $total );
        fwrite( $out, '{"meta":' . wp_json_encode( $meta ) . ',"daily_summary":[' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

        // Stream rows in batches
        $offset    = 0;
        $first_row = true;
        while ( $offset < $total ) {
            $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is $wpdb->prefix + constant; columns are hardcoded literals
                    "SELECT module_id, station_id, day_date, temp_min, temp_max, temp_avg, pressure_avg, rain_sum, humidity_avg, indoor_temp_avg, indoor_humidity_avg, co2_avg, noise_avg, wind_avg, gust_max, wind_angle FROM {$table} ORDER BY day_date ASC, id ASC LIMIT %d OFFSET %d",
                    self::BATCH_SIZE,
                    $offset
                ),
                ARRAY_A
            );

            if ( empty( $rows ) ) break;

            foreach ( $rows as $row ) {
                $row = self::cast_daily_row( $row );
                fwrite( $out, ( $first_row ? '' : ',' ) . wp_json_encode( $row ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
                $first_row = false;
            }

            $offset += self::BATCH_SIZE;
        }

        fwrite( $out, ']}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    // ================================================================
    // Export: Full Backup
    // ================================================================

    /**
     * Stream full backup export as JSON download.
     * Includes modules, settings, display prefs and daily_summary.
     */
    public static function export_full_backup() {
        global $wpdb;

        $table_daily   = $wpdb->prefix . NAWS_TABLE_DAILY;
        $table_modules = $wpdb->prefix . NAWS_TABLE_MODULES;

        $total_daily = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_daily}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $filename = 'naws-full-backup-' . gmdate( 'Y-m-d' ) . '.json';
        self::send_download_headers( $filename );

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

        // Meta
        $meta = self::build_meta( 'full_backup', $total_daily );
        fwrite( $out, '{"meta":' . wp_json_encode( $meta ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

        // Modules (small dataset, safe to load all)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table_modules} is $wpdb->prefix + constant; columns are hardcoded literals
        $modules  = $wpdb->get_results( "SELECT module_id, station_id, module_name, module_type, data_types, last_seen, firmware, battery_vp, rf_status, is_active, latitude, longitude FROM {$table_modules} ORDER BY module_id", ARRAY_A );
        fwrite( $out, ',"modules":' . wp_json_encode( $modules ?: [] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

        // Names the owner gave the modules (kept apart from Netatmo's own)
        fwrite( $out, ',"module_display_names":' . wp_json_encode( (object) NAWS_Database::get_display_names() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

        // Settings (strip sensitive data)
        $settings = self::get_exportable_settings();
        fwrite( $out, ',"settings":' . wp_json_encode( $settings ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

        // Display settings
        $display = self::get_display_settings();
        fwrite( $out, ',"display_settings":' . wp_json_encode( $display ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

        // Daily summary (streamed)
        fwrite( $out, ',"daily_summary":[' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

        $offset    = 0;
        $first_row = true;
        while ( $offset < $total_daily ) {
            $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table_daily} is $wpdb->prefix + constant; columns are hardcoded literals
                    "SELECT module_id, station_id, day_date, temp_min, temp_max, temp_avg, pressure_avg, rain_sum, humidity_avg, indoor_temp_avg, indoor_humidity_avg, co2_avg, noise_avg, wind_avg, gust_max, wind_angle FROM {$table_daily} ORDER BY day_date ASC, id ASC LIMIT %d OFFSET %d",
                    self::BATCH_SIZE,
                    $offset
                ),
                ARRAY_A
            );

            if ( empty( $rows ) ) break;

            foreach ( $rows as $row ) {
                $row = self::cast_daily_row( $row );
                fwrite( $out, ( $first_row ? '' : ',' ) . wp_json_encode( $row ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
                $first_row = false;
            }

            $offset += self::BATCH_SIZE;
        }

        fwrite( $out, ']}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    // ================================================================
    // Validate Import File
    // ================================================================

    /**
     * Validate an uploaded JSON file before importing.
     *
     * @param  string $file_path Absolute path to the uploaded file.
     * @return array  { valid: bool, meta: array|null, error: string|null }
     */
    public static function validate_import_file( $file_path ) {
        if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
            return [ 'valid' => false, 'meta' => null, 'error' => 'File not found or not readable.' ];
        }

        $size = filesize( $file_path );
        if ( $size > 100 * MB_IN_BYTES ) {
            return [ 'valid' => false, 'meta' => null, 'error' => 'File exceeds 100 MB limit.' ];
        }

        // Read entire file (practical limit: daily data rarely exceeds 10 MB)
        $contents = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if ( false === $contents ) {
            return [ 'valid' => false, 'meta' => null, 'error' => 'Could not read file.' ];
        }

        $data = json_decode( $contents, true );
        if ( null === $data || ! is_array( $data ) ) {
            return [ 'valid' => false, 'meta' => null, 'error' => 'Invalid JSON format.' ];
        }

        // Check meta block
        if ( empty( $data['meta'] ) || ! is_array( $data['meta'] ) ) {
            return [ 'valid' => false, 'meta' => null, 'error' => 'Missing meta block. This does not appear to be a NAWS export file.' ];
        }

        $meta = $data['meta'];

        if ( empty( $meta['export_type'] ) || ! in_array( $meta['export_type'], [ 'weather_data', 'full_backup' ], true ) ) {
            return [ 'valid' => false, 'meta' => $meta, 'error' => 'Unknown export type.' ];
        }

        if ( empty( $meta['export_version'] ) ) {
            return [ 'valid' => false, 'meta' => $meta, 'error' => 'Missing export version.' ];
        }

        // Check that daily_summary exists
        if ( ! isset( $data['daily_summary'] ) || ! is_array( $data['daily_summary'] ) ) {
            return [ 'valid' => false, 'meta' => $meta, 'error' => 'Missing daily_summary data in file.' ];
        }

        return [ 'valid' => true, 'meta' => $meta, 'error' => null ];
    }

    // ================================================================
    // Import: Chunked Weather Data
    // ================================================================

    /**
     * Import daily_summary rows from a JSON file in chunks.
     *
     * @param  string $file_path  Path to validated JSON file.
     * @param  int    $offset     Row offset to start from.
     * @param  int    $batch_size Rows per chunk.
     * @return array  { imported: int, skipped: int, total: int, offset: int, done: bool }
     */
    public static function import_weather_data( $file_path, $offset = 0, $batch_size = 500 ) {
        global $wpdb;

        $contents = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $data     = json_decode( $contents, true );

        if ( ! $data || empty( $data['daily_summary'] ) ) {
            self::discard_upload( $file_path );
            return [ 'imported' => 0, 'skipped' => 0, 'total' => 0, 'offset' => 0, 'done' => true, 'error' => 'No data found.' ];
        }

        $all_rows  = $data['daily_summary'];
        $total     = count( $all_rows );
        $batch     = array_slice( $all_rows, $offset, $batch_size );
        $imported  = 0;
        $skipped   = 0;
        $table     = $wpdb->prefix . NAWS_TABLE_DAILY;

        foreach ( $batch as $row ) {
            $clean = self::sanitize_daily_row( $row );
            if ( null === $clean ) {
                $skipped++;
                continue;
            }

            // Upsert: INSERT ... ON DUPLICATE KEY UPDATE. A value missing from
            // the backup is written as NULL, never as 0, and never replaces
            // one that is already stored.
            $params  = [ $clean['module_id'], $clean['station_id'], $clean['day_date'] ];
            $values  = [];
            $updates = [];
            foreach ( self::VALUE_COLUMNS as $col ) {
                $values[]  = self::placeholder( $clean[ $col ], '%f', $params );
                $updates[] = "{$col} = COALESCE(VALUES({$col}), {$col})";
            }
            $columns = implode( ', ', self::VALUE_COLUMNS );
            $values  = implode( ', ', $values );
            $updates = implode( ', ', $updates );

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table and column names from constants; $values holds only placeholders and NULL
            $result = $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$table} (module_id, station_id, day_date, {$columns})
                 VALUES (%s, %s, %s, {$values})
                 ON DUPLICATE KEY UPDATE {$updates}",
                $params
            ) );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders,PluginCheck.Security.DirectDB.UnescapedDBParameter

            if ( false === $result ) {
                $skipped++;
                NAWS_Logger::error( 'import', 'Failed to import row', [ 'date' => $clean['day_date'], 'error' => $wpdb->last_error ] );
            } else {
                $imported++;
            }
        }

        $new_offset = $offset + $batch_size;
        $done       = $new_offset >= $total;

        // Flush caches after last batch
        if ( $done ) {
            self::flush_caches();
            // Here and not only in the browser's cleanup call: that one never
            // comes when the tab is closed.
            self::discard_upload( $file_path );
        }

        return [
            'imported' => $imported,
            'skipped'  => $skipped,
            'total'    => $total,
            'offset'   => $new_offset,
            'done'     => $done,
        ];
    }

    // ================================================================
    // Import: Full Backup (modules + settings, called once)
    // ================================================================

    /**
     * Import modules and settings from a full backup.
     * Daily summary data is handled separately via import_weather_data().
     *
     * @param  string $file_path         Path to validated JSON file.
     * @param  bool   $overwrite_settings Whether to overwrite existing settings.
     * @return array  { modules_imported: int, settings_imported: bool, error: string|null }
     */
    public static function import_full_backup_meta( $file_path, $overwrite_settings = false ) {
        global $wpdb;

        $contents = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $data     = json_decode( $contents, true );

        if ( ! $data ) {
            return [ 'modules_imported' => 0, 'settings_imported' => false, 'error' => 'Could not parse file.' ];
        }

        $modules_imported = 0;

        // ── Import modules ──────────────────────────────────────────
        if ( ! empty( $data['modules'] ) && is_array( $data['modules'] ) ) {
            $table = $wpdb->prefix . NAWS_TABLE_MODULES;

            foreach ( $data['modules'] as $mod ) {
                $clean = self::sanitize_module_row( $mod );
                if ( null === $clean ) continue;

                // Values Netatmo does not report for a module (battery of the
                // base station, position) are NULL; same rule as above.
                $params = [
                    $clean['module_id'],
                    $clean['station_id'],
                    $clean['module_name'],
                    $clean['module_type'],
                    $clean['data_types'],
                    $clean['is_active'],
                ];
                $values = [];
                foreach ( [ 'last_seen', 'firmware', 'battery_vp', 'rf_status' ] as $col ) {
                    $values[] = self::placeholder( $clean[ $col ], '%d', $params );
                }
                foreach ( [ 'latitude', 'longitude' ] as $col ) {
                    $values[] = self::placeholder( $clean[ $col ], '%f', $params );
                }
                $values = implode( ', ', $values );

                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from constant; $values holds only placeholders and NULL
                $result = $wpdb->query( $wpdb->prepare(
                    "INSERT INTO {$table}
                        (module_id, station_id, module_name, module_type, data_types, is_active,
                         last_seen, firmware, battery_vp, rf_status, latitude, longitude)
                     VALUES (%s, %s, %s, %s, %s, %d, {$values})
                     ON DUPLICATE KEY UPDATE
                        station_id = VALUES(station_id), module_name = VALUES(module_name),
                        module_type = VALUES(module_type), data_types = VALUES(data_types),
                        is_active = VALUES(is_active),
                        last_seen = COALESCE(VALUES(last_seen), last_seen),
                        firmware = COALESCE(VALUES(firmware), firmware),
                        battery_vp = COALESCE(VALUES(battery_vp), battery_vp),
                        rf_status = COALESCE(VALUES(rf_status), rf_status),
                        latitude = COALESCE(VALUES(latitude), latitude),
                        longitude = COALESCE(VALUES(longitude), longitude)",
                    $params
                ) );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders,PluginCheck.Security.DirectDB.UnescapedDBParameter

                if ( false !== $result ) {
                    $modules_imported++;
                }
            }
        }

        // ── Import the owner's module names ─────────────────────────
        // Missing ones are always filled in; existing ones are a setting and
        // give way only when settings are to be overwritten.
        if ( ! empty( $data['module_display_names'] ) && is_array( $data['module_display_names'] ) ) {
            $local_names = NAWS_Database::get_display_names();
            foreach ( $data['module_display_names'] as $module_id => $name ) {
                if ( is_string( $name ) && '' !== $name && ( $overwrite_settings || ! isset( $local_names[ $module_id ] ) ) ) {
                    NAWS_Database::set_display_name( (string) $module_id, $name );
                }
            }
        }

        // ── Import settings ─────────────────────────────────────────
        $settings_imported = false;

        if ( $overwrite_settings ) {
            // Plugin settings
            if ( ! empty( $data['settings']['naws_settings'] ) && is_array( $data['settings']['naws_settings'] ) ) {
                // The merge in sanitize_settings() keeps every stored key the
                // import does not carry, the local credentials among them.
                $imported = self::drop_foreign_credentials(
                    $data['settings']['naws_settings'],
                    (array) get_option( 'naws_settings', [] )
                );

                // Sanitize through the admin handler
                $sanitized = NAWS_Admin::instance()->sanitize_settings( $imported );
                update_option( 'naws_settings', $sanitized );
                $settings_imported = true;
            }

            // REST API settings: only the switch and the limit, merged into the
            // raw option so the local key stays exactly as it is stored. The
            // naws_rest_enabled / naws_rest_rate_limit of files from 2.3.1 and
            // earlier are ignored: nothing ever set them, so they always said
            // "off" and would switch a running API off.
            if ( isset( $data['settings']['naws_rest_api'] ) && is_array( $data['settings']['naws_rest_api'] ) ) {
                $rest_in = $data['settings']['naws_rest_api'];
                $rest    = get_option( NAWS_Rest_API::OPT, [] );
                $rest    = is_array( $rest ) ? $rest : [];
                if ( isset( $rest_in['enabled'] ) ) {
                    $rest['enabled'] = ! empty( $rest_in['enabled'] );
                }
                if ( isset( $rest_in['rate_limit'] ) && is_numeric( $rest_in['rate_limit'] ) ) {
                    $rest['rate_limit'] = max( 1, min( 600, (int) $rest_in['rate_limit'] ) );
                }
                update_option( NAWS_Rest_API::OPT, $rest );
            }

            // Display settings
            if ( ! empty( $data['display_settings'] ) && is_array( $data['display_settings'] ) ) {
                $display_keys = [
                    'naws_live_hidden_params',
                    'naws_live_hidden_modules',
                    'naws_live_hidden_charts',
                    'naws_history_hidden_charts',
                    'naws_history_chart_order',
                    'naws_live_card_order',
                    'naws_live_chart_order',
                ];
                foreach ( $display_keys as $key ) {
                    if ( isset( $data['display_settings'][ $key ] ) && is_array( $data['display_settings'][ $key ] ) ) {
                        $clean_vals = array_map( 'sanitize_text_field', $data['display_settings'][ $key ] );
                        update_option( $key, $clean_vals );
                    }
                }
                // Appearance colors
                $appearance_key = NAWS_Colors::OPTION_KEY;
                if ( isset( $data['display_settings'][ $appearance_key ] ) && is_array( $data['display_settings'][ $appearance_key ] ) ) {
                    update_option( $appearance_key, NAWS_Colors::sanitize( $data['display_settings'][ $appearance_key ] ) );
                    NAWS_Colors::flush_cache();
                }
            }
        }

        // Flush caches
        self::flush_caches();

        return [
            'modules_imported'  => $modules_imported,
            'settings_imported' => $settings_imported,
            'error'             => null,
        ];
    }

    // ================================================================
    // Helpers
    // ================================================================

    /**
     * Build meta block for export JSON.
     */
    private static function build_meta( $export_type, $row_count ) {
        return [
            'plugin_version' => NAWS_VERSION,
            'export_version' => self::EXPORT_VERSION,
            'export_date'    => wp_date( 'c' ),
            'export_type'    => $export_type,
            'site_url'       => get_site_url(),
            'row_count'      => $row_count,
        ];
    }

    /**
     * Send HTTP headers for a JSON file download.
     */
    private static function send_download_headers( $filename ) {
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
        header( 'X-Robots-Tag: noindex, nofollow' );
    }

    /**
     * Cast numeric values in a daily_summary row to proper types.
     */
    private static function cast_daily_row( $row ) {
        foreach ( self::VALUE_COLUMNS as $col ) {
            if ( isset( $row[ $col ] ) && '' !== $row[ $col ] ) {
                $row[ $col ] = round( (float) $row[ $col ], 4 );
            } else {
                $row[ $col ] = null;
            }
        }
        return $row;
    }

    /**
     * Sanitize and validate one daily_summary row from import data.
     *
     * @param  array $row Raw row from JSON.
     * @return array|null Cleaned row or null if invalid.
     */
    private static function sanitize_daily_row( $row ) {
        if ( ! is_array( $row ) ) return null;

        // Required fields
        if ( empty( $row['module_id'] ) || empty( $row['station_id'] ) || empty( $row['day_date'] ) ) {
            return null;
        }

        // Validate date format YYYY-MM-DD
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $row['day_date'] ) ) {
            return null;
        }

        $clean = [
            'module_id'  => sanitize_text_field( $row['module_id'] ),
            'station_id' => sanitize_text_field( $row['station_id'] ),
            'day_date'   => sanitize_text_field( $row['day_date'] ),
        ];

        // Missing or unusable stays null: 0 is a reading (0 mm, 0 degrees).
        foreach ( self::VALUE_COLUMNS as $col ) {
            $clean[ $col ] = isset( $row[ $col ] ) && is_numeric( $row[ $col ] )
                ? (float) $row[ $col ]
                : null;
        }

        return $clean;
    }

    /**
     * Sanitize and validate one module row from import data.
     *
     * @param  array $row Raw row from JSON.
     * @return array|null Cleaned row or null if invalid.
     */
    private static function sanitize_module_row( $row ) {
        if ( ! is_array( $row ) ) return null;

        if ( empty( $row['module_id'] ) || empty( $row['station_id'] ) ) {
            return null;
        }

        return [
            'module_id'   => sanitize_text_field( $row['module_id'] ),
            'station_id'  => sanitize_text_field( $row['station_id'] ),
            'module_name' => sanitize_text_field( $row['module_name'] ?? '' ),
            'module_type' => sanitize_text_field( $row['module_type'] ?? '' ),
            'data_types'  => sanitize_text_field( $row['data_types'] ?? '' ),
            'last_seen'   => isset( $row['last_seen'] ) ? intval( $row['last_seen'] ) : null,
            'firmware'    => isset( $row['firmware'] )   ? intval( $row['firmware'] )  : null,
            'battery_vp'  => isset( $row['battery_vp'] ) ? intval( $row['battery_vp'] ) : null,
            'rf_status'   => isset( $row['rf_status'] )  ? intval( $row['rf_status'] ) : null,
            'is_active'   => isset( $row['is_active'] )  ? intval( $row['is_active'] ) : 1,
            'latitude'    => isset( $row['latitude'] )   ? (float) $row['latitude']  : null,
            'longitude'   => isset( $row['longitude'] )  ? (float) $row['longitude'] : null,
        ];
    }

    /**
     * Get plugin settings for export (sensitive data stripped).
     */
    private static function get_exportable_settings() {
        $settings = get_option( 'naws_settings', [] );

        // Client ID and Secret are encrypted with this site's AUTH_KEY: worth
        // nothing elsewhere, and a secret has no business in a file.
        $strip_from_settings = array_merge( [ 'forecast_auto_name' ], self::CREDENTIAL_KEYS );
        foreach ( $strip_from_settings as $key ) {
            unset( $settings[ $key ] );
        }

        $rest = get_option( NAWS_Rest_API::OPT, [] );

        return [
            'naws_settings' => $settings,
            'naws_rest_api' => [
                'enabled'    => ! empty( $rest['enabled'] ),
                'rate_limit' => (int) ( $rest['rate_limit'] ?? NAWS_Rest_API::DEFAULT_RATE_LIMIT ),
            ],
        ];
    }

    /**
     * Take the Netatmo credentials out of imported settings.
     *
     * Files up to 2.3.1 carry Client ID and Secret, encrypted with the
     * AUTH_KEY of the site they came from. They never replace local ones. Only
     * where this site has none at all (reinstalled, same wp-config.php) and
     * both really decrypt here are they kept.
     */
    private static function drop_foreign_credentials( array $imported, array $local ): array {
        $usable = true;
        foreach ( self::CREDENTIAL_KEYS as $key ) {
            if ( ! empty( $local[ $key ] )
                || empty( $imported[ $key ] )
                || ! is_string( $imported[ $key ] )
                || '' === NAWS_Crypto::decrypt( $imported[ $key ] )
            ) {
                $usable = false;
                break;
            }
        }
        return $usable ? $imported : array_diff_key( $imported, array_flip( self::CREDENTIAL_KEYS ) );
    }

    /**
     * NULL for a missing value, else the placeholder with its value added to
     * $params: $wpdb->prepare() would turn a null into 0 or ''.
     */
    private static function placeholder( $value, string $type, array &$params ): string {
        if ( null === $value ) {
            return 'NULL';
        }
        $params[] = $value;
        return $type;
    }

    // ================================================================
    // Uploaded import file
    // ================================================================

    /**
     * File name for the upload (unique_filename_callback of
     * wp_handle_upload()). uploads/ is public, so the name must not be
     * guessable.
     */
    public static function upload_filename(): string {
        return 'naws-import-' . bin2hex( random_bytes( 16 ) ) . '.json';
    }

    /**
     * Have WP-Cron delete the upload if nothing else does. Called before the
     * file is read: a file too big for PHP's memory limit ends the request.
     */
    public static function plan_cleanup( string $path ): void {
        wp_schedule_single_event( time() + self::UPLOAD_TTL + 10 * MINUTE_IN_SECONDS, NAWS_Cron::HOOK_IMPORT_FILE, [ $path ] );
    }

    /** Delete an upload and its planned clean-up. */
    public static function delete_upload( string $path ): void {
        if ( file_exists( $path ) ) {
            wp_delete_file( $path );
        }
        wp_clear_scheduled_hook( NAWS_Cron::HOOK_IMPORT_FILE, [ $path ] );
    }

    /** Remember an uploaded file for the chunked import; replaces an earlier one. */
    public static function store_upload( string $path, array $meta ): void {
        self::discard_upload();
        set_transient( 'naws_import_temp_file', $path, self::UPLOAD_TTL );
        set_transient( 'naws_import_meta', $meta, self::UPLOAD_TTL );
    }

    /**
     * Delete the current upload with its transients and clean-up event.
     *
     * @param string|null $only Do so only if this is the current upload.
     */
    public static function discard_upload( ?string $only = null ): void {
        $path = get_transient( 'naws_import_temp_file' );
        if ( null !== $only && $only !== $path ) {
            return;
        }
        if ( is_string( $path ) && '' !== $path ) {
            self::delete_upload( $path );
        }
        delete_transient( 'naws_import_temp_file' );
        delete_transient( 'naws_import_meta' );
    }

    /** Delete every upload that still waits for its clean-up event. */
    public static function delete_all_leftovers(): void {
        foreach ( (array) _get_cron_array() as $hooks ) {
            foreach ( (array) ( $hooks[ NAWS_Cron::HOOK_IMPORT_FILE ] ?? [] ) as $event ) {
                self::delete_leftover( $event['args'][0] ?? null );
            }
        }
    }

    /** WP-Cron: delete an upload whose import was never finished. */
    public static function delete_leftover( $path ): void {
        if ( is_string( $path )
            && preg_match( '/^naws-import-[a-f0-9]{32}\.json$/', wp_basename( $path ) )
            && file_exists( $path )
        ) {
            wp_delete_file( $path );
        }
    }

    /**
     * Get display settings for export.
     */
    private static function get_display_settings() {
        return [
            'naws_live_hidden_params'    => get_option( 'naws_live_hidden_params', [] ),
            'naws_live_hidden_modules'   => get_option( 'naws_live_hidden_modules', [] ),
            'naws_live_hidden_charts'    => get_option( 'naws_live_hidden_charts', [] ),
            'naws_history_hidden_charts' => get_option( 'naws_history_hidden_charts', [] ),
            'naws_history_chart_order'   => get_option( 'naws_history_chart_order', [] ),
            'naws_live_card_order'       => get_option( 'naws_live_card_order', [] ),
            'naws_live_chart_order'      => get_option( 'naws_live_chart_order', [] ),
            NAWS_Colors::OPTION_KEY      => get_option( NAWS_Colors::OPTION_KEY, [] ),
        ];
    }

    /**
     * Flush all NAWS transient caches after import.
     */
    private static function flush_caches() {
        // Flush module caches if method exists
        if ( method_exists( 'NAWS_Database', 'flush_module_caches' ) ) {
            NAWS_Database::flush_module_caches();
        }

        // Delete all known NAWS transients
        global $wpdb;
        $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                '_transient_naws_cache_%',
                '_transient_timeout_naws_cache_%'
            )
        );
    }
}
