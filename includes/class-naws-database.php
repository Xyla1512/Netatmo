<?php
/**
 * Dedicated database abstraction layer for NAWS.
 *
 * All queries use $wpdb->prepare() where user input is involved.
 * Table names are constructed from plugin constants (NAWS_TABLE_*) prefixed
 * with $wpdb->prefix — never from user input. Caching is handled via the
 * WordPress Transient API at the method level (see TTL_* constants).
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery   -- this IS the DB layer
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching     -- transient caching at method level
 * phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names use constants only
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange  -- install/migration methods
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Database layer
 *
 * Tables:
 *  naws_modules       – Module metadata + active/inactive flag
 *  naws_readings      – Raw sensor readings (rolling window, e.g. last 90 days)
 *  naws_daily_summary – Aggregated daily statistics kept forever
 */
class NAWS_Database {

    // ================================================================
    // Cache constants
    // ================================================================

    /** Transient prefix for all NAWS caches. */
    const CACHE_PREFIX = 'naws_cache_';

    /** Cache TTLs in seconds. */
    const TTL_MODULES  = HOUR_IN_SECONDS;         // Modules change rarely
    const TTL_LATEST   = 5 * MINUTE_IN_SECONDS;   // Refreshed on every sync
    const TTL_RAIN24   = 5 * MINUTE_IN_SECONDS;   // Rolling rain window
    const TTL_READINGS = 10 * MINUTE_IN_SECONDS;   // Grouped time-series
    const TTL_DAILY    = HOUR_IN_SECONDS;          // Historical daily data

    /**
     * Display names the site owner gave the modules, module_id => name.
     *
     * An option rather than a column: save_module() rewrites module_name on
     * every sync, and a name kept beside it would have to be guarded against
     * that upsert forever. Kept out of the module transient as well, so a
     * rename shows at once without flushing anything.
     */
    const OPT_DISPLAY_NAMES = 'naws_module_display_names';

    /** Longest display name, in characters. */
    const DISPLAY_NAME_MAX = 40;

    /** The error of the last failed query in this class, '' after a success. */
    private static $last_error = '';

    /**
     * Why the last get_readings() / get_daily_summaries() came back empty
     * when its query failed: the database's own words. NAWS_Records shows
     * them to editors; $wpdb->last_error is gone by then, overwritten by
     * the option and transient queries that follow.
     */
    public static function last_error(): string {
        return self::$last_error;
    }

    /**
     * module_id of every active module, for the WHERE of the two big
     * queries. The former EXISTS join compared module_id across two
     * tables and broke down as soon as they carried different collations
     * ("Illegal mix of collations", seen on a real installation); an id
     * list from PHP cannot.
     */
    private static function active_module_ids(): array {
        $ids = [];
        foreach ( self::get_modules( true ) as $module ) {
            if ( ! empty( $module['module_id'] ) ) {
                $ids[] = (string) $module['module_id'];
            }
        }
        return $ids;
    }

    // ================================================================
    // Install / Migrations
    // ================================================================

    public static function install() {
        global $wpdb;

        // MUST load upgrade functions before calling dbDelta()
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $cc = $wpdb->get_charset_collate();

        /* ── modules ─────────────────────────────────────────────── */
        $t_mod = $wpdb->prefix . NAWS_TABLE_MODULES;
        dbDelta( "CREATE TABLE IF NOT EXISTS {$t_mod} (
            id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
            module_id     VARCHAR(32)  NOT NULL,
            station_id    VARCHAR(32)  NOT NULL,
            module_name   VARCHAR(100) NOT NULL DEFAULT '',
            module_type   VARCHAR(50)  NOT NULL DEFAULT '',
            data_types    TEXT         NOT NULL,
            last_seen     BIGINT       DEFAULT NULL,
            firmware      INT          DEFAULT NULL,
            battery_vp    INT          DEFAULT NULL,
            rf_status     INT          DEFAULT NULL,
            battery_percent   TINYINT UNSIGNED DEFAULT NULL,
            wifi_status       INT          DEFAULT NULL,
            reachable         TINYINT(1)   DEFAULT NULL,
            last_status_store BIGINT       DEFAULT NULL,
            last_message      BIGINT       DEFAULT NULL,
            is_active     TINYINT(1)   NOT NULL DEFAULT 1,
            created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_module_id (module_id),
            KEY idx_station  (station_id),
            KEY idx_active   (is_active)
        ) {$cc};" );

        // v1.4: Add lat/lng to modules
        if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$t_mod} LIKE 'latitude'" ) ) {
            $wpdb->query( "ALTER TABLE {$t_mod} ADD COLUMN latitude  DOUBLE DEFAULT NULL" );
            $wpdb->query( "ALTER TABLE {$t_mod} ADD COLUMN longitude DOUBLE DEFAULT NULL" );
        }

        /* ── raw readings ────────────────────────────────────────── */
        $t_raw = $wpdb->prefix . NAWS_TABLE_READINGS;
        dbDelta( "CREATE TABLE IF NOT EXISTS {$t_raw} (
            id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            module_id     VARCHAR(32)     NOT NULL,
            station_id    VARCHAR(32)     NOT NULL,
            recorded_at   BIGINT          NOT NULL,
            parameter     VARCHAR(50)     NOT NULL,
            value         DOUBLE          NOT NULL,
            created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_reading        (module_id, recorded_at, parameter),
            KEY idx_module_time          (module_id, recorded_at),
            KEY idx_module_param_time    (module_id, parameter, recorded_at),
            KEY idx_station_time         (station_id, recorded_at),
            KEY idx_parameter            (parameter),
            KEY idx_recorded_at          (recorded_at)
        ) {$cc};" );

        /* ── daily summary (permanent history) ───────────────────── */
        // All sensor columns from all supported module types (v1.4)
        $t_day = $wpdb->prefix . NAWS_TABLE_DAILY;
        dbDelta( "CREATE TABLE IF NOT EXISTS {$t_day} (
            id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            module_id           VARCHAR(32)     NOT NULL,
            station_id          VARCHAR(32)     NOT NULL,
            day_date            DATE            NOT NULL,
            temp_min            DOUBLE          DEFAULT NULL,
            temp_max            DOUBLE          DEFAULT NULL,
            temp_avg            DOUBLE          DEFAULT NULL,
            pressure_avg        DOUBLE          DEFAULT NULL,
            rain_sum            DOUBLE          DEFAULT NULL,
            humidity_avg        DOUBLE          DEFAULT NULL,
            indoor_temp_avg     DOUBLE          DEFAULT NULL,
            indoor_humidity_avg DOUBLE          DEFAULT NULL,
            co2_avg             DOUBLE          DEFAULT NULL,
            noise_avg           DOUBLE          DEFAULT NULL,
            wind_avg            DOUBLE          DEFAULT NULL,
            gust_max            DOUBLE          DEFAULT NULL,
            wind_angle          DOUBLE          DEFAULT NULL,
            created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_module_day (module_id, day_date),
            KEY idx_day_date         (day_date),
            KEY idx_module_id        (module_id),
            KEY idx_station_day      (station_id, day_date)
        ) {$cc};" );

        /* ── run migrations on existing installs ─────────────────── */
        self::maybe_migrate();

        update_option( 'naws_db_version', NAWS_DB_VERSION );
        NAWS_Cron::schedule();
    }

    /** Is the index for the latest reading per module and parameter there? */
    private static function has_readings_index(): bool {
        global $wpdb;
        $table = $wpdb->prefix . NAWS_TABLE_READINGS;
        return (bool) $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM `' . esc_sql( $table ) . '` WHERE Key_name = %s', 'idx_module_param_time' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- schema check; table name from constant+prefix
    }

    /**
     * Cron callback: add the index to a table from before schema 1.6.
     *
     * Everything works without it, only slower. A failure is therefore logged
     * and not repeated until the plugin is activated or migrated again.
     */
    public static function add_readings_index(): void {
        global $wpdb;
        if ( self::has_readings_index() ) {
            return;
        }
        $table = $wpdb->prefix . NAWS_TABLE_READINGS;
        if ( false === $wpdb->query( 'ALTER TABLE `' . esc_sql( $table ) . '` ADD KEY idx_module_param_time (module_id, parameter, recorded_at)' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL; table name from constant+prefix
            NAWS_Logger::error( 'database', 'Adding the readings index failed: ' . $wpdb->last_error );
        }
    }

    private static function maybe_migrate() {
        global $wpdb;

        // v1.6: on a table with years of readings the ALTER takes a while, and
        // this method runs inside somebody's page view. WP-Cron does it.
        if ( ! self::has_readings_index() && ! wp_next_scheduled( NAWS_Cron::HOOK_INDEX ) ) {
            wp_schedule_single_event( time(), NAWS_Cron::HOOK_INDEX );
        }

        $t_day = $wpdb->prefix . NAWS_TABLE_DAILY;
        if ( $wpdb->get_results( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_day ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check, no caching applicable

            // v1.3: Remove old incorrectly-named column wind_max (was replaced)
            // (humidity_avg, co2_avg, noise_avg were also dropped in v1.3 but are re-added in v1.4)
            if ( $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM `' . esc_sql( $t_day ) . '` LIKE %s', 'wind_max' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- table name from constant+prefix only; LIKE value via prepare()
                $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_day ) . '` DROP COLUMN wind_max' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL, table name from constant+prefix only
            }

            // v1.4: Add new sensor columns for all module types.
            // Every ALTER below is a complete SQL literal — no identifier is ever
            // interpolated from a variable, so no escaping question can arise.
            $cols = $wpdb->get_col( 'SHOW COLUMNS FROM `' . esc_sql( $t_day ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- schema check; table name from constant+prefix

            if ( ! in_array( 'humidity_avg', $cols, true ) ) {
                $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_day ) . '` ADD COLUMN humidity_avg DOUBLE DEFAULT NULL AFTER rain_sum' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL; table name from constant+prefix
            }
            if ( ! in_array( 'indoor_temp_avg', $cols, true ) ) {
                $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_day ) . '` ADD COLUMN indoor_temp_avg DOUBLE DEFAULT NULL AFTER humidity_avg' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL; table name from constant+prefix
            }
            if ( ! in_array( 'indoor_humidity_avg', $cols, true ) ) {
                $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_day ) . '` ADD COLUMN indoor_humidity_avg DOUBLE DEFAULT NULL AFTER indoor_temp_avg' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL; table name from constant+prefix
            }
            if ( ! in_array( 'co2_avg', $cols, true ) ) {
                $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_day ) . '` ADD COLUMN co2_avg DOUBLE DEFAULT NULL AFTER indoor_humidity_avg' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL; table name from constant+prefix
            }
            if ( ! in_array( 'noise_avg', $cols, true ) ) {
                $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_day ) . '` ADD COLUMN noise_avg DOUBLE DEFAULT NULL AFTER co2_avg' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL; table name from constant+prefix
            }
            if ( ! in_array( 'wind_avg', $cols, true ) ) {
                $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_day ) . '` ADD COLUMN wind_avg DOUBLE DEFAULT NULL AFTER noise_avg' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL; table name from constant+prefix
            }
            if ( ! in_array( 'gust_max', $cols, true ) ) {
                $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_day ) . '` ADD COLUMN gust_max DOUBLE DEFAULT NULL AFTER wind_avg' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL; table name from constant+prefix
            }
            if ( ! in_array( 'wind_angle', $cols, true ) ) {
                $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_day ) . '` ADD COLUMN wind_angle DOUBLE DEFAULT NULL AFTER gust_max' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL; table name from constant+prefix
            }
        }

        $t_mod = $wpdb->prefix . NAWS_TABLE_MODULES;

        // v1→v1.1: add is_active
        if ( ! $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM `' . esc_sql( $t_mod ) . '` LIKE %s', 'is_active' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- table name from constant+prefix; LIKE value via prepare()
            $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_mod ) . '` ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER rf_status' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL; table name from constant+prefix
            $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_mod ) . '` ADD KEY idx_active (is_active)' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL; table name from constant+prefix
        }

        // v1.5: the five status fields Netatmo sends with every module. Every
        // ALTER is a complete SQL literal; the table name comes from the
        // constant plus prefix. Read by the notifications, shown on Modules.
        $mcols = $wpdb->get_col( 'SHOW COLUMNS FROM `' . esc_sql( $t_mod ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- schema check; table name from constant+prefix
        $mcols = is_array( $mcols ) ? $mcols : [];
        $v15   = [
            'battery_percent'   => 'ADD COLUMN battery_percent TINYINT UNSIGNED DEFAULT NULL AFTER rf_status',
            'wifi_status'       => 'ADD COLUMN wifi_status INT DEFAULT NULL AFTER battery_percent',
            'reachable'         => 'ADD COLUMN reachable TINYINT(1) DEFAULT NULL AFTER wifi_status',
            'last_status_store' => 'ADD COLUMN last_status_store BIGINT DEFAULT NULL AFTER reachable',
            'last_message'      => 'ADD COLUMN last_message BIGINT DEFAULT NULL AFTER last_status_store',
        ];
        foreach ( $v15 as $col => $ddl ) {
            if ( ! in_array( $col, $mcols, true ) ) {
                $wpdb->query( 'ALTER TABLE `' . esc_sql( $t_mod ) . '` ' . $ddl ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL from the literal list above; table name from constant+prefix
            }
        }
    }

    // ================================================================
    // Modules
    // ================================================================

    /**
     * The five status fields Netatmo sends with a module, as columns.
     *
     * NULL where the answer has no such field: a base station has no
     * battery, a module no Wi-Fi. reachable arrives as a boolean and is
     * stored as 0/1; battery_percent is clamped to 0..100.
     *
     * @param  array $data One device or module from getstationsdata.
     * @return array{battery_percent:?int,wifi_status:?int,reachable:?int,last_status_store:?int,last_message:?int}
     */
    public static function status_fields( array $data ): array {
        $is_main = ( $data['type'] ?? 'NAMain' ) === 'NAMain';
        return [
            'battery_percent'   => ( ! $is_main && isset( $data['battery_percent'] ) ) ? max( 0, min( 100, intval( $data['battery_percent'] ) ) ) : null,
            'wifi_status'       => ( $is_main && isset( $data['wifi_status'] ) ) ? intval( $data['wifi_status'] ) : null,
            'reachable'         => isset( $data['reachable'] ) ? ( $data['reachable'] ? 1 : 0 ) : null,
            'last_status_store' => isset( $data['last_status_store'] ) ? intval( $data['last_status_store'] ) : null,
            'last_message'      => isset( $data['last_message'] ) ? intval( $data['last_message'] ) : null,
        ];
    }

    /**
     * Upsert module metadata.
     * IMPORTANT: uses INSERT ... ON DUPLICATE KEY UPDATE so that
     * is_active is NOT overwritten on subsequent syncs.
     *
     * @return true|WP_Error
     */
    public static function save_module( $data ) {
        global $wpdb;
        $table = $wpdb->prefix . NAWS_TABLE_MODULES;

        $module_id   = sanitize_text_field( $data['_id'] );
        // Netatmo place.location = [longitude, latitude]
        $location  = $data['place']['location'] ?? null;
        $latitude  = isset( $location[1] ) ? floatval( $location[1] ) : null;
        $longitude = isset( $location[0] ) ? floatval( $location[0] ) : null;

        // The same place object carries the city and country. Keeping them is
        // what lets the forecast widget name the location: the geocoding API
        // only searches by name and cannot turn coordinates back into a city,
        // and adding a service that can would be another external service to
        // declare. Netatmo already told us.
        if ( isset( $data['place'] ) && is_array( $data['place'] ) && class_exists( 'NAWS_Forecast' ) ) {
            $place = [
                'city'    => sanitize_text_field( (string) ( $data['place']['city'] ?? '' ) ),
                'country' => sanitize_text_field( (string) ( $data['place']['country'] ?? '' ) ),
            ];
            if ( $place['city'] !== '' || $place['country'] !== '' ) {
                update_option( NAWS_Forecast::OPT_PLACE, $place, false );
            }
        }
        $station_id  = sanitize_text_field( $data['station_id'] );
        $module_name = sanitize_text_field( $data['module_name'] ?? $data['station_name'] ?? 'Unknown' );
        $module_type = sanitize_text_field( $data['type'] ?? 'NAMain' );
        $data_types  = wp_json_encode( $data['data_type'] ?? [] );
        $last_seen   = isset( $data['last_seen'] )  ? intval( $data['last_seen'] )  : null;
        $firmware    = isset( $data['firmware'] )   ? intval( $data['firmware'] )   : null;
        $battery_vp  = isset( $data['battery_vp'] ) ? intval( $data['battery_vp'] ) : null;
        $rf_status   = isset( $data['rf_status'] )  ? intval( $data['rf_status'] )  : null;

        // INSERT … ON DUPLICATE KEY: never touches is_active on update
        $result = $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$table}
                (module_id, station_id, module_name, module_type, data_types, last_seen, firmware, battery_vp, rf_status, latitude, longitude, is_active)
             VALUES (%s, %s, %s, %s, %s, %d, %d, %d, %d, %f, %f, 1)
             ON DUPLICATE KEY UPDATE
                station_id  = VALUES(station_id),
                module_name = VALUES(module_name),
                module_type = VALUES(module_type),
                data_types  = VALUES(data_types),
                last_seen   = VALUES(last_seen),
                firmware    = VALUES(firmware),
                battery_vp  = VALUES(battery_vp),
                rf_status   = VALUES(rf_status),
                latitude    = COALESCE(VALUES(latitude), latitude),
                longitude   = COALESCE(VALUES(longitude), longitude)",
            $module_id, $station_id, $module_name, $module_type,
            $data_types, $last_seen, $firmware, $battery_vp, $rf_status, $latitude, $longitude
        ) );

        if ( $result === false ) {
            // Read it once: the logger's update_option() is a query of its
            // own and leaves $wpdb->last_error empty behind it.
            $db_error = (string) $wpdb->last_error;
            NAWS_Logger::error( 'database', 'save_module failed: ' . $db_error, [
                'module_id' => $module_id,
            ] );
            return new WP_Error( 'db_error', 'Failed to save module: ' . $db_error );
        }

        // Status fields as a second, small write: wpdb::update() writes a real
        // NULL where prepare()'s %d would write 0 — and 0 would mean
        // "unreachable" for reachable.
        $status        = self::status_fields( $data );
        $status_result = $wpdb->update( $table, $status, [ 'module_id' => $module_id ], [ '%d', '%d', '%d', '%d', '%d' ], [ '%s' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- module upsert, no caching applicable
        if ( $status_result === false ) {
            NAWS_Logger::error( 'database', 'save_module status update failed: ' . $wpdb->last_error, [
                'module_id' => $module_id,
            ] );
        }

        return true;
    }

    /**
     * @param bool $active_only  false = all (for admin UI), true = active only (for frontend)
     */
    public static function get_modules( $active_only = false ) {
        // Check transient cache first
        $cache_key = self::CACHE_PREFIX . 'modules_' . ( $active_only ? '1' : '0' );
        $cached    = get_transient( $cache_key );
        if ( $cached !== false && is_array( $cached ) ) {
            return self::with_display_names( $cached );
        }

        global $wpdb;
        $table = $wpdb->prefix . NAWS_TABLE_MODULES;
        $where = $active_only ? 'WHERE is_active = 1' : '';
        $rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from constant; $where is either empty or a literal safe string
            "SELECT * FROM {$table} {$where} ORDER BY is_active DESC, module_type, module_name",
            ARRAY_A
        );

        if ( $wpdb->last_error ) {
            NAWS_Logger::error( 'database', 'get_modules query failed: ' . $wpdb->last_error );
            return [];
        }

        if ( ! is_array( $rows ) ) {
            $rows = [];
        }

        foreach ( $rows as &$row ) {
            $row['data_types'] = json_decode( $row['data_types'], true ) ?: [];
        }

        set_transient( $cache_key, $rows, self::TTL_MODULES );

        return self::with_display_names( $rows );
    }

    /**
     * Adds `custom_name` and `display_name` to each module row.
     *
     * display_name is what every screen shows: the owner's name for the
     * module if there is one, Netatmo's otherwise. module_name stays
     * Netatmo's, because the slugs behind visibility switches and shortcode
     * parameters are derived from it and must not move with a rename.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private static function with_display_names( array $rows ): array {
        $names = self::get_display_names();
        foreach ( $rows as &$row ) {
            $name                = $names[ $row['module_id'] ?? '' ] ?? '';
            $row['custom_name']  = $name;
            $row['display_name'] = $name !== '' ? $name : (string) ( $row['module_name'] ?? '' );
        }
        unset( $row );
        return $rows;
    }

    /** @return array<string,string> module_id => display name, only the ones set. */
    public static function get_display_names(): array {
        $names = get_option( self::OPT_DISPLAY_NAMES, [] );
        if ( ! is_array( $names ) ) {
            return [];
        }
        return array_filter( $names, static fn( $n ) => is_string( $n ) && $n !== '' );
    }

    /**
     * Stores the display name of one module; an empty name removes it.
     *
     * @return bool false for a missing module_id, true otherwise.
     */
    public static function set_display_name( string $module_id, string $name ): bool {
        $module_id = sanitize_text_field( $module_id );
        if ( $module_id === '' ) {
            return false;
        }

        $name  = mb_substr( sanitize_text_field( $name ), 0, self::DISPLAY_NAME_MAX );
        $names = self::get_display_names();
        if ( $name === '' ) {
            unset( $names[ $module_id ] );
        } else {
            $names[ $module_id ] = $name;
        }

        if ( $names ) {
            update_option( self::OPT_DISPLAY_NAMES, $names, false );
        } else {
            delete_option( self::OPT_DISPLAY_NAMES );
        }
        return true;
    }

    public static function set_module_active( $module_id, $is_active ) {
        global $wpdb;
        $result = $wpdb->update(
            $wpdb->prefix . NAWS_TABLE_MODULES,
            [ 'is_active' => $is_active ? 1 : 0 ],
            [ 'module_id' => sanitize_text_field( $module_id ) ],
            [ '%d' ], [ '%s' ]
        );
        // get_modules() keeps both lists for an hour. The front end must see
        // the switch at once, as the admin does, so drop them here rather
        // than trusting every caller to remember.
        delete_transient( self::CACHE_PREFIX . 'modules_1' );
        delete_transient( self::CACHE_PREFIX . 'modules_0' );
        return $result;
    }

    public static function is_module_active( $module_id ) {
        global $wpdb;
        $result = $wpdb->get_var( $wpdb->prepare(
            "SELECT is_active FROM {$wpdb->prefix}naws_modules WHERE module_id = %s",
            $module_id
        ) );
        // If not yet in DB → active by default (first sync inserts it)
        return $result === null ? true : (bool) intval( $result );
    }

    // ================================================================
    // Raw Readings (naws_readings)
    // ================================================================

    /**
     * Bulk insert, duplicates silently ignored.
     */
    /**
     * Sum all incremental Rain readings from NAModule3 over the last 24 rolling hours.
     * Netatmo's sum_rain_24 resets at midnight, so this gives the true rolling 24h value.
     */
    public static function get_rain_rolling_24h( $module_id ) {
        $cache_key = self::CACHE_PREFIX . 'rain24h_' . md5( $module_id );
        $cached    = get_transient( $cache_key );
        if ( $cached !== false ) {
            return $cached === 'null' ? null : floatval( $cached );
        }

        global $wpdb;
        $table    = $wpdb->prefix . NAWS_TABLE_READINGS;
        $since    = time() - DAY_IN_SECONDS;
        $result   = $wpdb->get_var( $wpdb->prepare(
            "SELECT SUM(value) FROM {$table}
             WHERE module_id = %s AND parameter = 'Rain' AND recorded_at >= %d",
            $module_id,
            $since
        ) );

        $value = $result !== null ? round( floatval( $result ), 1 ) : null;
        set_transient( $cache_key, $value === null ? 'null' : $value, self::TTL_RAIN24 );

        return $value;
    }

    public static function bulk_insert_readings( $rows ) {
        global $wpdb;
        if ( empty( $rows ) ) return 0;

        $table        = $wpdb->prefix . NAWS_TABLE_READINGS;
        $placeholders = [];
        $values       = [];

        foreach ( $rows as $row ) {
            $placeholders[] = '(%s,%s,%d,%s,%f)';
            $values[]       = sanitize_text_field( $row['module_id'] );
            $values[]       = sanitize_text_field( $row['station_id'] );
            $values[]       = intval( $row['recorded_at'] );
            $values[]       = sanitize_text_field( $row['parameter'] );
            $values[]       = floatval( $row['value'] );
        }

        $sql = "INSERT IGNORE INTO {$table}
                    (module_id, station_id, recorded_at, parameter, value)
                VALUES " . implode( ',', $placeholders );

        $result = $wpdb->query( $wpdb->prepare( $sql, $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( $result === false ) {
            // 0 alone cannot tell a refused insert from all-duplicates;
            // sync_current_data() reads last_error() to tell them apart.
            self::$last_error = (string) $wpdb->last_error;
            NAWS_Logger::error( 'database', 'bulk_insert_readings failed: ' . $wpdb->last_error, [
                'row_count' => count( $rows ),
            ] );
            return 0;
        }

        self::$last_error = '';
        return $result;
    }

    /**
     * Flexible query – respects is_active automatically.
     *
     * group_by: 'raw' | 'hour' | 'day' | 'week' | 'month' | 'year'
     */
    public static function get_readings( $args = [] ) {
        global $wpdb;
        self::$last_error = '';
        $r = $wpdb->prefix . NAWS_TABLE_READINGS;

        $args = wp_parse_args( $args, [
            'module_id'  => null,
            'parameter'  => null,
            'date_from'  => strtotime( '-7 days' ),
            'date_to'    => time(),
            'limit'      => 5000,
            'group_by'   => 'raw',
            // Parameters whose readings are amounts rather than levels: a
            // group adds them up instead of averaging them. Rain carries the
            // rain of each five-minute report, so its mean over an hour said
            // a twelfth of what fell — in the live chart, [naws_table] and
            // the REST API alike.
            'sum_params' => [ 'Rain' ],
            // true: when 'limit' cuts, keep the newest rows. They are
            // still returned oldest first.
            'newest'     => false,
        ] );

        // ── Transient cache ──────────────────────────────────────────
        // Only windows that somebody will ask for again are worth a
        // transient: both ends on a five-minute mark, or ending one second
        // before one (23:59:59). A window that ends "now" to the second was
        // never read back, yet every page view wrote its rows to wp_options.
        $use_cache = (int) $args['date_from'] % 300 === 0
            && ( (int) $args['date_to'] % 300 === 0 || ( (int) $args['date_to'] + 1 ) % 300 === 0 );
        $cache_key = self::CACHE_PREFIX . 'readings_' . md5( wp_json_encode( $args ) );
        $cached    = $use_cache ? get_transient( $cache_key ) : false;
        if ( $cached !== false && is_array( $cached ) ) {
            return $cached;
        }

        // WHERE — active modules as an id list, not a join (see active_module_ids)
        $ids = self::active_module_ids();
        if ( ! empty( $args['module_id'] ) ) {
            $ids = array_values( array_intersect( (array) $args['module_id'], $ids ) );
        }
        if ( ! $ids ) {
            return [];
        }
        $ph     = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
        $where  = [
            "r.recorded_at BETWEEN %d AND %d",
            "r.module_id IN ({$ph})",
        ];
        $params = array_merge( [ intval( $args['date_from'] ), intval( $args['date_to'] ) ], $ids );
        if ( ! empty( $args['parameter'] ) ) {
            $ps = (array) $args['parameter'];
            $ph = implode( ',', array_fill( 0, count( $ps ), '%s' ) );
            $where[]  = "r.parameter IN ({$ph})";
            $params   = array_merge( $params, $ps );
        }

        $where_sql = 'WHERE ' . implode( ' AND ', $where );
        $limit_sql = $args['limit'] > 0 ? 'LIMIT ' . intval( $args['limit'] ) : '';

        // SELECT + GROUP
        // Days end at local midnight, not at UTC midnight, and every row gets
        // the offset in force at its own time (DST): see local_day_bucket_sql().
        // Without a lower bound the range starts ten years back.
        $tz_from = ! empty( $args['date_from'] ) ? (int) $args['date_from'] : time() - 10 * 366 * 86400;
        $tz_to   = ! empty( $args['date_to'] ) ? (int) $args['date_to'] : time();
        $buckets = [
            'hour'  => 'FLOOR(r.recorded_at/3600)*3600',
            'day'   => NAWS_Helpers::local_day_bucket_sql( 'r.recorded_at', NAWS_Helpers::tz_segments( $tz_from, $tz_to ) ),
            'week'  => 'FLOOR(r.recorded_at/604800)*604800',
            'month' => "UNIX_TIMESTAMP(DATE_FORMAT(FROM_UNIXTIME(r.recorded_at),'%%Y-%%m-01'))",
            'year'  => "UNIX_TIMESTAMP(DATE_FORMAT(FROM_UNIXTIME(r.recorded_at),'%%Y-01-01'))",
        ];

        $group_by = $args['group_by'];
        if ( isset( $buckets[ $group_by ] ) ) {
            $bkt    = $buckets[ $group_by ];
            $agg    = 'AVG(r.value)';
            if ( ! empty( $args['sum_params'] ) ) {
                $sp  = array_values( (array) $args['sum_params'] );
                $sph = implode( ',', array_fill( 0, count( $sp ), '%s' ) );
                $agg = "CASE WHEN r.parameter IN ({$sph}) THEN SUM(r.value) ELSE AVG(r.value) END";
                // These placeholders stand in the SELECT, ahead of the WHERE ones.
                $params = array_merge( $sp, $params );
            }
            $select = "r.module_id, r.parameter, {$bkt} AS recorded_at,
                        {$agg} AS value,
                        MIN(r.value) AS min_value,
                        MAX(r.value) AS max_value,
                        COUNT(*)     AS data_points";
            $group  = "GROUP BY r.module_id, r.parameter, {$bkt}";
            // Module and parameter as tie-breakers: rows of the same time
            // otherwise come in whatever order the database likes.
            $order  = "ORDER BY recorded_at ASC, r.module_id ASC, r.parameter ASC";
        } else {
            $select = "r.module_id, r.parameter, r.recorded_at, r.value";
            $group  = "";
            $order  = "ORDER BY r.recorded_at ASC, r.module_id ASC, r.parameter ASC";
        }

        // Cut from the other end; turned round again below.
        if ( $args['newest'] ) {
            $order = str_replace( ' ASC', ' DESC', $order );
        }

        $sql     = "SELECT {$select} FROM {$r} r {$where_sql} {$group} {$order} {$limit_sql}";
        $results = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( $wpdb->last_error ) {
            self::$last_error = $wpdb->last_error;
            NAWS_Logger::error( 'database', 'get_readings query failed: ' . $wpdb->last_error, [
                'group_by' => $args['group_by'],
            ] );
            return [];
        }

        $results = $results ?: [];
        if ( $args['newest'] ) {
            $results = array_reverse( $results );
        }
        if ( $use_cache ) {
            set_transient( $cache_key, $results, self::TTL_READINGS );
        }

        return $results;
    }

    /**
     * Latest value per module+parameter (current reading widget).
     * Only active modules.
     */
    public static function get_latest_readings( $module_id = null ) {
        $cache_key = self::CACHE_PREFIX . 'latest_' . ( $module_id ? md5( $module_id ) : 'all' );
        $cached    = get_transient( $cache_key );
        if ( $cached !== false && is_array( $cached ) ) {
            return $cached;
        }

        global $wpdb;
        self::$last_error = '';
        $r = $wpdb->prefix . NAWS_TABLE_READINGS;

        // Only active modules, by id list rather than a join (see active_module_ids)
        $active = self::active_module_ids();

        if ( $module_id ) {
            if ( ! in_array( (string) $module_id, $active, true ) ) {
                return [];
            }
            $sql = $wpdb->prepare(
                "SELECT r1.*
                 FROM {$r} r1
                 INNER JOIN (
                     SELECT parameter, MAX(recorded_at) AS max_ts
                     FROM {$r} WHERE module_id = %s GROUP BY parameter
                 ) r2 ON r1.parameter = r2.parameter AND r1.recorded_at = r2.max_ts
                 WHERE r1.module_id = %s",
                $module_id, $module_id
            );
        } else {
            if ( ! $active ) {
                return [];
            }
            $ph  = implode( ',', array_fill( 0, count( $active ), '%s' ) );
            $sql = "SELECT r1.*
                    FROM {$r} r1
                    INNER JOIN (
                        SELECT module_id, parameter, MAX(recorded_at) AS max_ts
                        FROM {$r} GROUP BY module_id, parameter
                    ) r2 ON  r1.module_id  = r2.module_id
                         AND r1.parameter  = r2.parameter
                         AND r1.recorded_at = r2.max_ts
                    WHERE r1.module_id IN ({$ph})";
            $sql = $wpdb->prepare( $sql, $active ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- placeholders only
        }

        $results = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- query built from constants

        if ( $wpdb->last_error ) {
            self::$last_error = $wpdb->last_error;
            NAWS_Logger::error( 'database', 'get_latest_readings query failed: ' . $wpdb->last_error );
            return [];
        }

        $results = $results ?: [];
        set_transient( $cache_key, $results, self::TTL_LATEST );

        return $results;
    }

    // ================================================================
    // Daily Summary (naws_daily_summary)
    // ================================================================

    /**
     * Compute and store the daily summary for a given date.
     * Reads from naws_readings (raw data), writes to naws_daily_summary.
     *
     * Architecture (identical to NAWS_Importer):
     *   – One row per STATION per day (station_id used as module_id key)
     *   – Temperature sourced exclusively from NAModule1 (outdoor sensor)
     *   – Pressure sourced from NAMain / NAModule4 / NHC
     *   – Rain sourced from NAModule3
     * This prevents indoor base-station temperature from polluting the summary
     * and avoids writing multiple per-module rows that the charts cannot merge.
     *
     * @param string $date      'Y-m-d'  – defaults to yesterday
     * @param bool   $fill_only Only write what is still empty, never replace a
     *                          stored value (migration of old readings).
     * @return int Rows written; with $fill_only, rows that gained something.
     */
    public static function compute_daily_summary( $date = null, bool $fill_only = false ) {
        global $wpdb;

        if ( ! $date ) {
            $date = wp_date( 'Y-m-d', strtotime( 'yesterday' ) );
        }

        // Use the site timezone so local day boundaries match wp_date() above
        $tz        = naws_timezone();
        $day_start = ( new DateTimeImmutable( $date . ' 00:00:00', $tz ) )->getTimestamp();
        $day_end   = ( new DateTimeImmutable( $date . ' 23:59:59', $tz ) )->getTimestamp();

        $r     = $wpdb->prefix . NAWS_TABLE_READINGS;
        $t_mod = $wpdb->prefix . NAWS_TABLE_MODULES;

        // Load all active modules and group them by station_id
        $all_modules = $wpdb->get_results(
            "SELECT module_id, station_id, module_type FROM {$t_mod} WHERE is_active = 1",
            ARRAY_A
        );

        if ( $wpdb->last_error ) {
            NAWS_Logger::error( 'database', 'compute_daily_summary: failed to load modules: ' . $wpdb->last_error );
            return 0;
        }

        $stations = [];
        foreach ( $all_modules as $m ) {
            $stations[ $m['station_id'] ][] = $m;
        }

        $saved = 0;

        foreach ( $stations as $station_id => $station_modules ) {

            $cols = [];

            foreach ( $station_modules as $module ) {
                $mid   = $module['module_id'];
                $mtype = $module['module_type'];

                // Fetch all readings for this module on this day
                $readings = $wpdb->get_results( $wpdb->prepare(
                    "SELECT parameter, value FROM {$r}
                     WHERE module_id   = %s
                       AND recorded_at BETWEEN %d AND %d",
                    $mid, $day_start, $day_end
                ), ARRAY_A );

                if ( $wpdb->last_error ) {
                    NAWS_Logger::warning( 'database', 'compute_daily_summary: query failed for module ' . $mid . ': ' . $wpdb->last_error );
                    continue;
                }

                if ( empty( $readings ) ) continue;

                // Group values by parameter name
                $p = [];
                foreach ( $readings as $row ) {
                    $p[ $row['parameter'] ][] = floatval( $row['value'] );
                }

                // ── NAModule1: Outdoor temperature + humidity ──────────
                if ( $mtype === 'NAModule1' ) {
                    $temps = array_merge( $p['Temperature'] ?? [], $p['temperature'] ?? [] );
                    if ( ! empty( $temps ) ) {
                        $cols['temp_min'] = round(
                            isset( $p['min_temp'] ) ? min( $p['min_temp'] ) : min( $temps ), 1
                        );
                        $cols['temp_max'] = round(
                            isset( $p['max_temp'] ) ? max( $p['max_temp'] ) : max( $temps ), 1
                        );
                        $cols['temp_avg'] = round( array_sum( $temps ) / count( $temps ), 1 );
                    }
                    $humid = $p['Humidity'] ?? $p['humidity'] ?? [];
                    if ( ! empty( $humid ) ) {
                        $cols['humidity_avg'] = round( array_sum( $humid ) / count( $humid ), 1 );
                    }
                }

                // ── NAMain: Base station – pressure, CO₂, noise, humidity, indoor temp ─
                elseif ( in_array( $mtype, [ 'NAMain', 'NHC' ], true ) ) {
                    $press_raw = array_merge(
                        $p['Pressure']         ?? [],
                        $p['AbsolutePressure'] ?? []
                    );
                    $press = array_values( array_filter(
                        $press_raw,
                        fn( $v ) => $v > 850 && $v < 1100
                    ) );
                    if ( ! empty( $press ) ) {
                        $cols['pressure_avg'] = round( array_sum( $press ) / count( $press ), 1 );
                    }
                    // Indoor temperature from main station
                    $itemps = array_merge( $p['Temperature'] ?? [], $p['temperature'] ?? [] );
                    if ( ! empty( $itemps ) ) {
                        $cols['indoor_temp_avg'] = round( array_sum( $itemps ) / count( $itemps ), 1 );
                    }
                    $ihumid = $p['Humidity'] ?? $p['humidity'] ?? [];
                    if ( ! empty( $ihumid ) ) {
                        $cols['indoor_humidity_avg'] = round( array_sum( $ihumid ) / count( $ihumid ), 1 );
                    }
                    $co2 = $p['CO2'] ?? $p['co2'] ?? [];
                    if ( ! empty( $co2 ) ) {
                        $cols['co2_avg'] = round( array_sum( $co2 ) / count( $co2 ), 0 );
                    }
                    $noise = $p['Noise'] ?? $p['noise'] ?? [];
                    if ( ! empty( $noise ) ) {
                        $cols['noise_avg'] = round( array_sum( $noise ) / count( $noise ), 1 );
                    }
                }

                // ── NAModule4: own row per module (module_id as key) ────
                elseif ( $mtype === 'NAModule4' ) {
                    $m4_cols = [];
                    $itemps  = array_merge( $p['Temperature'] ?? [], $p['temperature'] ?? [] );
                    if ( ! empty( $itemps ) ) {
                        $m4_cols['indoor_temp_avg'] = round( array_sum( $itemps ) / count( $itemps ), 1 );
                    }
                    $ihumid = $p['Humidity'] ?? $p['humidity'] ?? [];
                    if ( ! empty( $ihumid ) ) {
                        $m4_cols['indoor_humidity_avg'] = round( array_sum( $ihumid ) / count( $ihumid ), 1 );
                    }
                    $co2 = $p['CO2'] ?? $p['co2'] ?? [];
                    if ( ! empty( $co2 ) ) {
                        $m4_cols['co2_avg'] = round( array_sum( $co2 ) / count( $co2 ), 0 );
                    }
                    $noise = $p['Noise'] ?? $p['noise'] ?? [];
                    if ( ! empty( $noise ) ) {
                        $m4_cols['noise_avg'] = round( array_sum( $noise ) / count( $noise ), 1 );
                    }
                    if ( ! empty( $m4_cols ) && self::upsert_daily_summary( $mid, $station_id, $date, $m4_cols, $fill_only ) ) {
                        $saved++;
                    }
                    continue; // NAModule4 does not contribute to the station row
                }

                // ── NAModule3: Rain gauge ────────────────────────────────
                elseif ( $mtype === 'NAModule3' ) {
                    if ( isset( $p['sum_rain_24'] ) ) {
                        $cols['rain_sum'] = round( max( $p['sum_rain_24'] ), 2 );
                    } elseif ( isset( $p['sum_rain_1'] ) ) {
                        $cols['rain_sum'] = round( array_sum( $p['sum_rain_1'] ), 2 );
                    } elseif ( isset( $p['Rain'] ) ) {
                        $cols['rain_sum'] = round( array_sum( $p['Rain'] ), 2 );
                    }
                }

                // ── NAModule2: Wind gauge ────────────────────────────────
                elseif ( $mtype === 'NAModule2' ) {
                    $wind = $p['WindStrength'] ?? $p['windstrength'] ?? [];
                    if ( ! empty( $wind ) ) {
                        $cols['wind_avg'] = round( array_sum( $wind ) / count( $wind ), 1 );
                    }
                    $gust = $p['GustStrength'] ?? $p['guststrength'] ?? [];
                    if ( ! empty( $gust ) ) {
                        $cols['gust_max'] = round( max( $gust ), 1 );
                    }
                    // Use max_wind_str if available (more precise peak gust)
                    if ( isset( $p['max_wind_str'] ) ) {
                        $cols['gust_max'] = round( max( $p['max_wind_str'] ), 1 );
                    }
                    // Circular mean of wind angles
                    $angles = $p['WindAngle'] ?? $p['windangle'] ?? [];
                    if ( ! empty( $angles ) ) {
                        $sin_sum = array_sum( array_map( fn( $a ) => sin( deg2rad( $a ) ), $angles ) );
                        $cos_sum = array_sum( array_map( fn( $a ) => cos( deg2rad( $a ) ), $angles ) );
                        $cols['wind_angle'] = round( fmod( rad2deg( atan2( $sin_sum, $cos_sum ) ) + 360, 360 ), 0 );
                    }
                }
            }

            if ( empty( $cols ) ) continue;

            if ( self::upsert_daily_summary( $station_id, $station_id, $date, $cols, $fill_only ) ) {
                $saved++;
            }
        }

        return $saved;
    }

    /**
     * Upsert a daily summary row for a station.
     *
     * Only the columns present in $cols are written; missing columns are never
     * set to zero – they stay NULL or keep their existing value (COALESCE).
     * Uses %f for all numeric values so PHP nulls cannot slip through as zeros.
     *
     * @param string $station_id  Used as both module_id and station_id (importer convention)
     * @param string $day_date    'Y-m-d'
     * @param array  $cols        Associative array of column → value (only non-null values)
     * @param bool   $fill_only   A stored value wins over the new one.
     * @return bool With $fill_only, whether anything was written; else true.
     */
    private static function upsert_daily_summary( $module_id, $station_id, $day_date, $cols, bool $fill_only = false ) {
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
        if ( empty( $cols ) ) return false;

        $col_keys  = array_keys( $cols );
        // %i for column identifiers (WP 6.2+); %f for values
        $col_ph    = implode( ', ', array_fill( 0, count( $cols ), '%i' ) );
        $val_ph    = implode( ', ', array_fill( 0, count( $cols ), '%f' ) );
        // ON DUPLICATE KEY UPDATE: 3 %i per column (LHS, VALUES arg, COALESCE fallback)
        // The first argument of COALESCE wins: the new value on a normal run,
        // the stored one when only gaps are to be filled. updated_at is left
        // to the column's ON UPDATE then, so an untouched row reports 0.
        $on_dup_ph = implode( ', ', array_fill( 0, count( $cols ), $fill_only ? '%i = COALESCE(%i, VALUES(%i))' : '%i = COALESCE(VALUES(%i), %i)' ) );
        $touch     = $fill_only ? '' : ', updated_at = NOW()';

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

        $result = $wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- {$table} is prefix+constant; column names passed as %i identifiers; placeholder count is dynamic
            "INSERT INTO {$table}
                (module_id, station_id, day_date, created_at, {$col_ph})
             VALUES (%s, %s, %s, %s, {$val_ph})
             ON DUPLICATE KEY UPDATE {$on_dup_ph}{$touch}",
            $params
        ) );

        if ( $result === false ) {
            NAWS_Logger::error( 'database', 'upsert_daily_summary failed: ' . $wpdb->last_error, [
                'station_id' => $station_id,
                'day_date'   => $day_date,
            ] );
        }

        return $fill_only ? (bool) $result : true;
    }


    public static function get_daily_summaries( $args = [] ) {
        global $wpdb;
        self::$last_error = '';
        $t   = $wpdb->prefix . NAWS_TABLE_DAILY;

        $args = wp_parse_args( $args, [
            'module_id'  => null,
            'date_from'  => wp_date( 'Y-m-d', strtotime( '-365 days' ) ),
            'date_to'    => wp_date( 'Y-m-d' ),
            'fields'     => [ 'temp_min','temp_max','temp_avg','pressure_avg','rain_sum' ],
            'group_by'   => 'day',
            'limit'      => 0,
            'no_cache'   => false,
        ] );

        // ── Transient cache ──────────────────────────────────────────
        // no_cache: for callers whose dates come from a visitor, where
        // each new pair would leave one more transient behind.
        $use_cache = empty( $args['no_cache'] );
        $cache_key = self::CACHE_PREFIX . 'daily_' . md5( wp_json_encode( $args ) );
        $cached    = $use_cache ? get_transient( $cache_key ) : false;
        if ( $cached !== false && is_array( $cached ) ) {
            return $cached;
        }

        // Only select requested fields + join with active modules
        $allowed_fields = [ 'temp_min', 'temp_max', 'temp_avg', 'pressure_avg', 'rain_sum', 'gust_max', 'humidity_avg', 'wind_avg', 'co2_avg', 'noise_avg', 'indoor_temp_avg', 'indoor_humidity_avg' ];
        $fields = array_values( array_unique( array_intersect( (array)$args['fields'], $allowed_fields ) ) );
        if ( empty( $fields ) ) $fields = $allowed_fields;

        // %i placeholders for field identifiers (WP 6.2+); passed as first args to prepare()
        $field_ph = implode( ', ', array_fill( 0, count( $fields ), '%i' ) );

        // WHERE — active modules as an id list, not a join (see active_module_ids)
        $ids = self::active_module_ids();
        if ( ! empty( $args['module_id'] ) ) {
            $ids = array_values( array_intersect( (array) $args['module_id'], $ids ) );
        }
        if ( ! $ids ) {
            return [];
        }
        $ph     = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
        $where  = [
            "d.day_date BETWEEN %s AND %s",
            "d.module_id IN ({$ph})",
        ];
        $params = array_merge( [ $args['date_from'], $args['date_to'] ], $ids );

        $where_sql = 'WHERE ' . implode( ' AND ', $where );
        $limit_sql = $args['limit'] > 0 ? 'LIMIT ' . intval( $args['limit'] ) : '';

        // Further grouping (for multi-year comparison)
        $group_by = $args['group_by'];
        if ( $group_by === 'week' ) {
            $date_expr = "DATE_FORMAT(d.day_date, '%%Y-%%u')";
            $date_sel  = "MIN(d.day_date) AS day_date";
        } elseif ( $group_by === 'month' ) {
            $date_expr = "DATE_FORMAT(d.day_date, '%%Y-%%m')";
            $date_sel  = "DATE_FORMAT(MIN(d.day_date), '%%Y-%%m-01') AS day_date";
        } elseif ( $group_by === 'year' ) {
            $date_expr = "YEAR(d.day_date)";
            $date_sel  = "DATE_FORMAT(MIN(d.day_date), '%%Y-01-01') AS day_date";
        } else {
            // day (default – no grouping)
            // Field names passed as %i; WHERE params follow — field args must come first
            $sql     = "SELECT d.module_id, d.station_id, d.day_date, {$field_ph}
                        FROM {$t} d {$where_sql} ORDER BY d.day_date ASC {$limit_sql}";
            $results = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $fields, $params ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

            if ( $wpdb->last_error ) {
                self::$last_error = $wpdb->last_error;
                NAWS_Logger::error( 'database', 'get_daily_summaries query failed: ' . $wpdb->last_error );
                return [];
            }

            $results = $results ?: [];
            if ( $use_cache ) {
                set_transient( $cache_key, $results, self::TTL_DAILY );
            }
            return $results;
        }

        // Aggregated fields
        // Every allowed field has a hardcoded SQL fragment — no column name
        // interpolation. wind_angle is in neither list: directions cannot be
        // averaged as numbers (350° and 10° would give 180°).
        $agg_map = [
            'temp_min'     => 'MIN(d.temp_min)     AS temp_min',
            'temp_max'     => 'MAX(d.temp_max)     AS temp_max',
            'temp_avg'     => 'AVG(d.temp_avg)     AS temp_avg',
            'pressure_avg' => 'AVG(d.pressure_avg) AS pressure_avg',
            'rain_sum'     => 'SUM(d.rain_sum)     AS rain_sum',
            'gust_max'     => 'MAX(d.gust_max)     AS gust_max',
            'humidity_avg' => 'AVG(d.humidity_avg) AS humidity_avg',
            'wind_avg'     => 'AVG(d.wind_avg)     AS wind_avg',
            'co2_avg'      => 'AVG(d.co2_avg)      AS co2_avg',
            'noise_avg'    => 'AVG(d.noise_avg)    AS noise_avg',
            'indoor_temp_avg'     => 'AVG(d.indoor_temp_avg)     AS indoor_temp_avg',
            'indoor_humidity_avg' => 'AVG(d.indoor_humidity_avg) AS indoor_humidity_avg',
        ];
        $agg_parts = [];
        foreach ( $fields as $f ) {
            if ( isset( $agg_map[ $f ] ) ) {
                $agg_parts[] = $agg_map[ $f ];
            }
        }

        $agg_sql = implode( ', ', $agg_parts );

        // A field without an aggregate must not leave "SELECT …, FROM" behind.
        if ( $agg_sql === '' ) {
            return [];
        }

        $sql = "SELECT d.module_id, d.station_id, {$date_sel}, {$agg_sql}
                FROM {$t} d {$where_sql}
                GROUP BY d.module_id, {$date_expr}
                ORDER BY day_date ASC {$limit_sql}";

        $results = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( $wpdb->last_error ) {
            self::$last_error = $wpdb->last_error;
            NAWS_Logger::error( 'database', 'get_daily_summaries aggregated query failed: ' . $wpdb->last_error, [
                'group_by' => $group_by,
            ] );
            return [];
        }

        $results = $results ?: [];
        if ( $use_cache ) {
            set_transient( $cache_key, $results, self::TTL_DAILY );
        }

        return $results;
    }

    /**
     * Convenience: get daily summaries in Chart.js-ready format.
     * Returns [ 'datasets' => [...], 'count' => n ]
     */
    public static function get_daily_chart_data( $args = [] ) {
        $rows = self::get_daily_summaries( $args );
        if ( empty( $rows ) ) return [ 'datasets' => [], 'count' => 0 ];

        $modules = self::get_modules( false );
        $mod_map = array_column( $modules, 'module_name', 'module_id' );

        $field_labels = [
            'temp_min'     => __( 'Min Temperature (day)', 'xtx-integration-for-netatmo' ),
            'temp_max'     => __( 'Max Temperature (day)', 'xtx-integration-for-netatmo' ),
            'temp_avg'     => __( 'Temp Ø (°C)', 'xtx-integration-for-netatmo' ),
            'pressure_avg' => __( 'Pressure Ø (hPa)', 'xtx-integration-for-netatmo' ),
            'rain_sum'     => __( 'Total last 24h', 'xtx-integration-for-netatmo' ),
        ];

        $colors = [
            'temp_min'     => '#3b82f6',
            'temp_max'     => '#ef4444',
            'temp_avg'     => '#00d4ff',
            'pressure_avg' => '#8b5cf6',
            'rain_sum'     => '#06b6d4',
        ];

        // Distinct names: one dataset per field, and a repeated name would
        // only build the same series again.
        $fields  = array_values( array_unique( (array) ( $args['fields'] ?? [ 'temp_min','temp_max','temp_avg' ] ) ) );
        $by_key  = [];

        foreach ( $rows as $row ) {
            foreach ( $fields as $field ) {
                if ( ! isset( $row[$field] ) || $row[$field] === null ) continue;
                $key = $row['module_id'] . '||' . $field;
                $by_key[$key][] = [
                    'x' => $row['day_date'],          // ISO date string
                    'y' => round( floatval( $row[$field] ), 2 ),
                ];
            }
        }

        $datasets = [];
        $i = 0;
        foreach ( $by_key as $key => $points ) {
            [ $mid, $field ] = explode( '||', $key, 2 );
            // Not the module_id as a stand-in: naws_get_daily_data hands
            // this out to the browser and the label is drawn into a chart legend,
            // while the id is the module's MAC address.
            $mod_name = $mod_map[$mid] ?? '';
            $label    = count($by_key) > count($fields)
                ? $mod_name . ' – ' . ( $field_labels[$field] ?? $field )
                : ( $field_labels[$field] ?? $field );

            $color      = $colors[$field] ?? ( '#' . substr( md5($field), 0, 6 ) );
            $datasets[] = [
                'label'           => $label,
                'data'            => $points,
                'borderColor'     => $color,
                'backgroundColor' => $color . '33',
                'borderWidth'     => 2,
                'pointRadius'     => count($points) > 100 ? 0 : 3,
                'tension'         => 0.4,
                'fill'            => false,
            ];
            $i++;
        }

        return [ 'datasets' => $datasets, 'count' => count($rows) ];
    }

    // ================================================================
    // Utility
    // ================================================================

    public static function get_data_range( $module_id = null ) {
        global $wpdb;
        $r     = $wpdb->prefix . NAWS_TABLE_READINGS;
        $where = $module_id ? $wpdb->prepare( 'WHERE module_id = %s', $module_id ) : '';
        return $wpdb->get_row( "SELECT MIN(recorded_at) AS date_begin, MAX(recorded_at) AS date_end FROM {$r} {$where}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table from constant; $where is either empty or wpdb->prepare()'d
    }

    /**
     * How many days each column of the daily summary carries, per row
     * (module_id), plus '_days' for the row's total. One grouped query for
     * the [naws_compare] builder, admin only.
     *
     * @return array<string, array<string, int>>
     */
    public static function daily_coverage(): array {
        global $wpdb;
        $t    = $wpdb->prefix . NAWS_TABLE_DAILY;
        $cols = [ 'temp_avg', 'temp_min', 'temp_max', 'humidity_avg', 'indoor_temp_avg', 'indoor_humidity_avg', 'co2_avg', 'noise_avg', 'pressure_avg', 'rain_sum', 'wind_avg', 'gust_max' ];
        $sel  = implode( ', ', array_map( static fn( $c ) => "COUNT({$c}) AS {$c}", $cols ) );
        $rows = $wpdb->get_results( "SELECT module_id, COUNT(*) AS _days, {$sel} FROM {$t} GROUP BY module_id", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table from constant; column names from the fixed list above
        $out  = [];
        foreach ( (array) $rows as $r ) {
            $id = (string) $r['module_id'];
            unset( $r['module_id'] );
            $out[ $id ] = array_map( 'intval', $r );
        }
        return $out;
    }
    public static function get_daily_data_range( $module_id = null ) {
        global $wpdb;
        $t     = $wpdb->prefix . NAWS_TABLE_DAILY;
        $where = $module_id ? $wpdb->prepare( 'WHERE module_id = %s', $module_id ) : '';
        return $wpdb->get_row( "SELECT MIN(day_date) AS date_begin, MAX(day_date) AS date_end FROM {$t} {$where}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table from constant; $where is either empty or wpdb->prepare()'d
    }

    /**
     * Ein Jahr Tagesdurchschnitte als Raster fuer die Heatmap.
     *
     * Zwoelf Arrays, nullbasiert, jedes so lang wie sein Monat Tage hat —
     * der 31. April existiert nicht und bekommt deshalb keinen Eintrag,
     * waehrend ein Tag ohne Messwert einen Eintrag mit null bekommt. Die
     * Karte unterscheidet daran die leere Zelle von der grauen.
     *
     * Zwei Durchgaenge, und zwar in dieser Reihenfolge: erst die
     * gespeicherten Durchschnitte, dann der Rueckgriff auf (min + max) / 2
     * fuer die Tage, die danach noch offen sind. Die Tagestabelle fuehrt je
     * Modul eine Zeile, also koennen fuer einen Tag mehrere Zeilen kommen;
     * so gewinnt der gespeicherte Wert unabhaengig von ihrer Reihenfolge.
     *
     * Mit $today bleibt dieser Tag leer, und alles danach auch. Der Cron
     * schreibt nach jedem Abruf eine laufende Zeile fuer heute; ihr Mittel
     * kennt erst einen Teil des Tages und saehe auf der Karte trotzdem aus
     * wie ein fertiger Tag.
     *
     * @param array       $rows   Zeilen mit day_date, temp_avg, temp_min, temp_max.
     * @param int         $year
     * @param string|null $today  Y-m-d des laufenden Tages, oder null fuer keinen Stichtag.
     * @return array{values:array,sources:array}
     */
    public static function shape_heatmap_year( array $rows, $year, $today = null ) {
        $year    = (int) $year;
        $values  = [];
        $sources = [];

        for ( $m = 1; $m <= 12; $m++ ) {
            $days = (int) gmdate( 't', gmmktime( 0, 0, 0, $m, 1, $year ) );
            $values[ $m - 1 ]  = array_fill( 0, $days, null );
            $sources[ $m - 1 ] = array_fill( 0, $days, null );
        }

        $place = static function ( $row ) use ( $year, $today, &$values ) {
            $date = substr( (string) ( $row['day_date'] ?? '' ), 0, 10 );
            if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $p ) ) return null;
            if ( $today !== null && $date >= $today ) return null;
            if ( (int) $p[1] !== $year ) return null;
            $mi = (int) $p[2] - 1;
            $di = (int) $p[3] - 1;
            if ( ! isset( $values[ $mi ] ) || ! array_key_exists( $di, $values[ $mi ] ) ) return null;
            return [ $mi, $di ];
        };

        // 1. Durchgang: der gespeicherte Durchschnitt.
        foreach ( $rows as $row ) {
            $at = $place( $row );
            if ( $at === null ) continue;
            $avg = $row['temp_avg'] ?? null;
            if ( $avg === null || $avg === '' ) continue;
            $values[ $at[0] ][ $at[1] ]  = round( (float) $avg, 1 );
            $sources[ $at[0] ][ $at[1] ] = 'avg';
        }

        // 2. Durchgang: nur, wo der erste nichts gefunden hat.
        foreach ( $rows as $row ) {
            $at = $place( $row );
            if ( $at === null ) continue;
            if ( $values[ $at[0] ][ $at[1] ] !== null ) continue;
            $min = $row['temp_min'] ?? null;
            $max = $row['temp_max'] ?? null;
            if ( $min === null || $min === '' || $max === null || $max === '' ) continue;
            $values[ $at[0] ][ $at[1] ]  = round( ( (float) $min + (float) $max ) / 2, 1 );
            $sources[ $at[0] ][ $at[1] ] = 'minmax';
        }

        return [ 'values' => $values, 'sources' => $sources ];
    }

    /**
     * Holt ein Jahr aus der Tagestabelle und gibt es als Raster zurueck.
     *
     * Ohne Modulfilter — genau wie get_history_data(). Der Aussenwert steht
     * auf der Zeile der Basisstation (module_id = station_id) und nicht
     * unter der MAC des Aussenmoduls; wer nach dem Aussenmodul filtert,
     * bekommt nichts. shape_heatmap_year() sortiert die Zeilen der
     * Innenmodule von selbst aus, weil sie in temp_* nichts tragen.
     */
    public static function get_heatmap_year( $year ) {
        global $wpdb;
        $year = (int) $year;
        $t    = $wpdb->prefix . NAWS_TABLE_DAILY;

        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT day_date, temp_avg, temp_min, temp_max FROM {$t} WHERE YEAR(day_date) = %d ORDER BY day_date ASC", $year ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is prefix + constant

        // Der laufende Tag in der Zeitzone der Seite — dieselbe, in der der
        // Cron ihn schreibt (wp_date in NAWS_Cron).
        return self::shape_heatmap_year( is_array( $rows ) ? $rows : [], $year, wp_date( 'Y-m-d' ) );
    }

    /**
     * Ein Jahr Tagesniederschlag als Raster fuer [naws_heatmap type="rain"].
     *
     * Dieselbe Form wie shape_heatmap_year(): zwoelf Arrays, jedes so lang
     * wie sein Monat. Der Unterschied, auf den es ankommt: 0 ist ein
     * Messwert (trockener Tag) und bleibt 0, null heisst "nichts gemessen".
     * Die Innenmodule fuehren je Tag eine eigene Zeile ohne rain_sum; die
     * wird uebersprungen, damit sie die Summe der Stationszeile nicht
     * ueberschreibt, egal in welcher Reihenfolge die Zeilen kommen.
     *
     * Wie bei der Temperatur bleibt der laufende Tag leer: seine Summe
     * waechst noch und saehe trotzdem aus wie ein fertiger Tag.
     *
     * @param array       $rows   Zeilen mit day_date und rain_sum (mm).
     * @param int         $year
     * @param string|null $today  Y-m-d des laufenden Tages, oder null.
     * @return array{values:array,sources:array}
     */
    public static function shape_rain_year( array $rows, $year, $today = null ) {
        $year    = (int) $year;
        $values  = [];
        $sources = [];

        for ( $m = 1; $m <= 12; $m++ ) {
            $days = (int) gmdate( 't', gmmktime( 0, 0, 0, $m, 1, $year ) );
            $values[ $m - 1 ]  = array_fill( 0, $days, null );
            $sources[ $m - 1 ] = array_fill( 0, $days, null );
        }

        foreach ( $rows as $row ) {
            $date = substr( (string) ( $row['day_date'] ?? '' ), 0, 10 );
            if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $p ) ) continue;
            if ( $today !== null && $date >= $today ) continue;
            if ( (int) $p[1] !== $year ) continue;
            $mi = (int) $p[2] - 1;
            $di = (int) $p[3] - 1;
            if ( ! isset( $values[ $mi ] ) || ! array_key_exists( $di, $values[ $mi ] ) ) continue;

            $mm = $row['rain_sum'] ?? null;
            if ( $mm === null || $mm === '' || ! is_numeric( $mm ) || (float) $mm < 0 ) continue;

            // Kommen fuer einen Tag doch zwei Summen, gilt die groessere:
            // eine Zeile, die nur einen Teil des Tages kennt, ist kleiner.
            $mm = round( (float) $mm, 2 );
            if ( $values[ $mi ][ $di ] === null || $mm > $values[ $mi ][ $di ] ) {
                $values[ $mi ][ $di ]  = $mm;
                $sources[ $mi ][ $di ] = 'sum';
            }
        }

        return [ 'values' => $values, 'sources' => $sources ];
    }

    /**
     * Holt ein Jahr Tagesniederschlag aus der Tagestabelle.
     *
     * Ohne Modulfilter, aus demselben Grund wie get_heatmap_year(): die
     * Summe des Regenmessers steht auf der Zeile der Basisstation.
     */
    public static function get_rain_heatmap_year( $year ) {
        global $wpdb;
        $year = (int) $year;
        $t    = $wpdb->prefix . NAWS_TABLE_DAILY;

        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT day_date, rain_sum FROM {$t} WHERE YEAR(day_date) = %d AND rain_sum IS NOT NULL ORDER BY day_date ASC", $year ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is prefix + constant

        return self::shape_rain_year( is_array( $rows ) ? $rows : [], $year, wp_date( 'Y-m-d' ) );
    }

    public static function count_readings() {
        global $wpdb;
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}" . NAWS_TABLE_READINGS ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name is a constant
    }

    public static function count_daily_summaries() {
        global $wpdb;
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}" . NAWS_TABLE_DAILY ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name is a constant
    }

    public static function purge_old_readings( $days ) {
        global $wpdb;
        $table     = $wpdb->prefix . NAWS_TABLE_READINGS;
        $threshold = time() - ( intval($days) * DAY_IN_SECONDS );
        return $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE recorded_at < %d", $threshold ) );
    }

    public static function get_table_sizes_mb() {
        global $wpdb;
        $tables = [
            NAWS_TABLE_READINGS => $wpdb->prefix . NAWS_TABLE_READINGS,
            NAWS_TABLE_DAILY    => $wpdb->prefix . NAWS_TABLE_DAILY,
        ];
        $sizes = [];
        foreach ( $tables as $key => $full_name ) {
            $sizes[$key] = (float) $wpdb->get_var( $wpdb->prepare(
                "SELECT ROUND((data_length + index_length) / 1024 / 1024, 2)
                 FROM information_schema.TABLES
                 WHERE table_schema = %s AND table_name = %s",
                DB_NAME, $full_name
            ) );
        }
        return $sizes;
    }

    // ================================================================
    // Cache Management
    // ================================================================

    /**
     * Flush all NAWS transient caches.
     *
     * Called after successful data sync and module toggle to ensure
     * fresh data is served on the next request.
     */
    public static function flush_caches() {
        global $wpdb;

        // Delete all transients with our prefix (pattern-based)
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            '_transient_' . self::CACHE_PREFIX . '%',
            '_transient_timeout_' . self::CACHE_PREFIX . '%'
        ) );

        // Also clear the WordPress object cache group
        wp_cache_flush_group( 'naws' );

        // No log line: this runs after every sync, and one entry per sync
        // filled the 200 places of the error log within a day and a half,
        // pushing out the errors it is kept for.
    }

    /**
     * Flush only module-related caches.
     */
    public static function flush_module_caches() {
        delete_transient( self::CACHE_PREFIX . 'modules_0' );
        delete_transient( self::CACHE_PREFIX . 'modules_1' );
    }
}
