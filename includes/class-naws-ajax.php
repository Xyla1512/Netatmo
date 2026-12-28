<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class NAWS_Ajax {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Admin-only AJAX
        add_action( 'wp_ajax_naws_sync_now',           [ $this, 'sync_now' ] );
        add_action( 'wp_ajax_naws_import_start',        [ $this, 'import_start' ] );
        add_action( 'wp_ajax_naws_import_status',       [ $this, 'import_status' ] );
        add_action( 'wp_ajax_naws_import_cancel',       [ $this, 'import_cancel' ] );
        add_action( 'wp_ajax_naws_import_resume',       [ $this, 'import_resume' ] );
        add_action( 'wp_ajax_naws_import_estimate',     [ $this, 'import_estimate' ] );
        add_action( 'wp_ajax_naws_import_debug',          [ $this, 'import_debug' ] );
        add_action( 'wp_ajax_naws_migrate_readings',      [ $this, 'migrate_readings' ] );
        add_action( 'wp_ajax_naws_clear_daily_summary',   [ $this, 'clear_daily_summary' ] );
        add_action( 'wp_ajax_naws_db_check',               [ $this, 'db_check' ] );
        add_action( 'wp_ajax_naws_save_live_settings',     [ $this, 'save_live_settings' ] );
        add_action( 'wp_ajax_naws_import_process_chunk',   [ $this, 'import_process_chunk' ] );
        add_action( 'wp_ajax_naws_import_meta',            [ $this, 'import_meta' ] );
        add_action( 'wp_ajax_naws_import_cleanup',         [ $this, 'import_cleanup' ] );
        add_action( 'wp_ajax_naws_get_modules',         [ $this, 'get_modules' ] );
        add_action( 'wp_ajax_naws_delete_readings',     [ $this, 'delete_readings' ] );
        add_action( 'wp_ajax_naws_radar_clear',         [ $this, 'radar_clear' ] );
        add_action( 'wp_ajax_naws_toggle_module',        [ $this, 'toggle_module' ] );
        add_action( 'wp_ajax_naws_save_display_name',    [ $this, 'save_display_name' ] );

        // Public AJAX (for frontend widgets)
        add_action( 'wp_ajax_naws_get_chart_data',         [ $this, 'get_chart_data' ] );
        add_action( 'wp_ajax_nopriv_naws_get_chart_data',  [ $this, 'get_chart_data' ] );

        // A fresh public nonce for pages that outlived theirs (page caches,
        // tabs left open for days).
        add_action( 'wp_ajax_naws_refresh_nonce',          [ $this, 'refresh_nonce' ] );
        add_action( 'wp_ajax_nopriv_naws_refresh_nonce',   [ $this, 'refresh_nonce' ] );

        add_action( 'wp_ajax_naws_get_latest',             [ $this, 'get_latest' ] );
        add_action( 'wp_ajax_nopriv_naws_get_latest',      [ $this, 'get_latest' ] );

        // Logged-in only: no frontend script asks for it, so a visitor
        // endpoint would be open surface and nothing else.
        add_action( 'wp_ajax_naws_get_daily_data',         [ $this, 'get_daily_data' ] );

        add_action( 'wp_ajax_naws_get_history_data',        [ $this, 'get_history_data' ] );
        add_action( 'wp_ajax_nopriv_naws_get_history_data', [ $this, 'get_history_data' ] );

        add_action( 'wp_ajax_naws_get_heatmap_data',        [ $this, 'get_heatmap_data' ] );
        add_action( 'wp_ajax_nopriv_naws_get_heatmap_data', [ $this, 'get_heatmap_data' ] );

        add_action( 'wp_ajax_naws_get_month_review',        [ $this, 'get_month_review' ] );
        add_action( 'wp_ajax_nopriv_naws_get_month_review', [ $this, 'get_month_review' ] );

        // [naws_compare] builder on the Shortcodes page: admins only.
        add_action( 'wp_ajax_naws_compare_preview',         [ $this, 'compare_preview' ] );

        // Admin: trigger daily summary manually
        add_action( 'wp_ajax_naws_run_daily_summary',      [ $this, 'run_daily_summary' ] );
    }

    // ----------------------------------------------------------------
    // Admin AJAX
    // ----------------------------------------------------------------

    public function sync_now() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        $api    = new NAWS_API();
        $result = $api->sync_current_data();
        NAWS_Cron::note_direct_sync( ! is_wp_error( $result ) );

        // Log to cron log so manual syncs are visible too
        $log = get_option( 'naws_cron_log', [] );
        if ( is_wp_error( $result ) ) {
            array_unshift( $log, [
                'time'    => time(),
                'status'  => 'error',
                'message' => 'Manual sync: ' . $result->get_error_message(),
            ] );
            update_option( 'naws_cron_log', array_slice( $log, 0, 150 ) );
            wp_send_json_error( [ 'message' => $result->get_error_message() ] );
        }

        $expiry = (int) get_option( 'naws_token_expiry', 0 );
        array_unshift( $log, [
            'time'    => time(),
            'status'  => 'ok',
            'message' => sprintf(
                'Manual sync OK – %d readings saved. Token valid until %s.',
                intval( $result ),
                $expiry ? wp_date( 'H:i', $expiry ) : '?'
            ),
        ] );
        update_option( 'naws_cron_log', array_slice( $log, 0, 150 ) );

        wp_send_json_success( [
            'message'   => sprintf( 'Synced successfully. %d new readings saved.', intval( $result ) ),
            'timestamp' => time(),
            'readings'  => intval( $result ),
        ] );
    }

    // ── Background history import (NAWS_Import_Job) ──────────────────────

    /** Nonce + manage_options for every import endpoint. */
    private function import_guard() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
        }
    }

    /** From/To of the request as Y-m-d strings (checked by NAWS_Import_Job::period()). */
    private function import_period_input() {
        return [
            sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in import_guard()
            sanitize_text_field( wp_unslash( $_POST['to'] ?? '' ) ),   // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in import_guard()
        ];
    }

    private function import_error( WP_Error $e ) {
        wp_send_json_error( [ 'message' => $e->get_error_message(), 'code' => $e->get_error_code() ] );
    }

    public function import_start() {
        $this->import_guard();
        [ $from, $to ] = $this->import_period_input();
        $job = NAWS_Import_Job::start( $from, $to );
        if ( is_wp_error( $job ) ) {
            $this->import_error( $job );
        }
        wp_send_json_success( NAWS_Import_Job::status_for_ui() );
    }

    /** Status poll of the open import page; also runs a due step (see NAWS_Import_Job). */
    public function import_status() {
        $this->import_guard();
        NAWS_Import_Job::maybe_step();
        wp_send_json_success( NAWS_Import_Job::status_for_ui() );
    }

    public function import_cancel() {
        $this->import_guard();
        NAWS_Import_Job::cancel();
        wp_send_json_success( NAWS_Import_Job::status_for_ui() );
    }

    public function import_resume() {
        $this->import_guard();
        NAWS_Import_Job::resume();
        wp_send_json_success( NAWS_Import_Job::status_for_ui() );
    }

    public function import_estimate() {
        $this->import_guard();
        [ $from, $to ] = $this->import_period_input();
        $est = NAWS_Import_Job::estimate( $from, $to );
        if ( is_wp_error( $est ) ) {
            $this->import_error( $est );
        }
        wp_send_json_success( $est );
    }

    public function import_debug() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        $device_id   = sanitize_text_field( wp_unslash( $_POST['device_id']   ?? ''  ) );
        $module_id   = sanitize_text_field( wp_unslash( $_POST['module_id']   ?? ''  ) );
        $module_type = sanitize_text_field( wp_unslash( $_POST['module_type'] ?? ''  ) );
        $date_begin  = intval( $_POST['date_begin'] ?? strtotime( '2025-01-01' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $date_end    = intval( $_POST['date_end']   ?? strtotime( '2025-01-03' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $types_raw   = sanitize_text_field( wp_unslash( $_POST['types'] ?? ''  ) );

        $types = $types_raw
            ? explode( ',', $types_raw )
            : NAWS_Importer::get_import_types( $module_type );
        $sends_module_id = ( ! empty( $module_id ) && $module_id !== $device_id );

        // Get the token directly to make a raw request
        $access_token = NAWS_Crypto::get_option( 'naws_access_token', '' );

        // Mirror importer: rain uses 1day+sum_rain+optimize=true+real_time=true
        $is_rain = ( $module_type === 'NAModule3' );

        if ( $is_rain ) {
            // Align to site-local midnight (same as importer)
            $tz = naws_timezone();
            $dt = new DateTime( '@' . $date_begin );
            $dt->setTimezone( $tz ); $dt->setTime( 0, 0, 0 );
            $date_begin = $dt->getTimestamp();

            $dt2 = new DateTime( '@' . $date_end );
            $dt2->setTimezone( $tz ); $dt2->modify( '+1 day' ); $dt2->setTime( 0, 0, 0 );
            $date_end = $dt2->getTimestamp();
        }

        // Build POST body exactly as get_measure does
        $post_body = [
            'device_id'  => $device_id,
            'type'       => $is_rain ? 'sum_rain' : implode( ',', $types ),
            'scale'      => $is_rain ? '1day'     : '1hour',
            'date_begin' => $date_begin,
            'date_end'   => $date_end,
            'optimize'   => $is_rain ? 'true'     : 'false',
            'real_time'  => $is_rain ? 'true'      : 'false',
            'limit'      => 1024,
        ];
        if ( $sends_module_id ) {
            $post_body['module_id'] = $module_id;
        }

        // Make raw HTTP request – capture everything
        NAWS_Call_Counter::record();
        $response = wp_remote_post( 'https://api.netatmo.com/api/getmeasure', [
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ],
            'body'    => $post_body,
            'timeout' => 30,
        ] );

        $http_code   = wp_remote_retrieve_response_code( $response );
        $raw_body    = wp_remote_retrieve_body( $response );
        $parsed      = json_decode( $raw_body, true );
        $wp_error    = is_wp_error( $response ) ? $response->get_error_message() : null;

        // Also check token expiry
        $token_expires = intval( get_option( 'naws_token_expiry', 0 ) );
        $token_expired = $token_expires > 0 && $token_expires < time();
        $token_age_min = $token_expires > 0 ? round( ( $token_expires - time() ) / 60 ) : null;

        // Sanitize: strip access token from post_body before returning
        $safe_post_body = $post_body;
        unset( $safe_post_body['access_token'] );

        // Limit raw_body to 2000 chars to avoid leaking excessive API data
        $safe_raw_body = mb_strlen( $raw_body ) > 2000
            ? mb_substr( $raw_body, 0, 2000 ) . '… (truncated)'
            : $raw_body;

        wp_send_json_success( [
            'http_code'         => $http_code,
            'wp_error'          => $wp_error,
            'raw_body'          => $safe_raw_body,
            'parsed'            => $parsed,
            'sends_module_id'   => $sends_module_id,
            'post_body_sent'    => $safe_post_body,
            'token_present'     => ! empty( $access_token ),
            'token_expired'     => $token_expired,
            'token_expires_in'  => $token_age_min !== null
                ? ( $token_expired ? "expired " . abs($token_age_min) . " min ago" : "valid for {$token_age_min} more min" ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                : 'unknown',
            'date_begin_human'  => wp_date(  'd.m.Y H:i', $date_begin ),
            'date_end_human'    => wp_date(  'd.m.Y H:i', $date_end ),
        ] );
    }

    public function save_live_settings() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        $errors = [];

        // Hidden individual params
        $hidden = isset( $_POST['hidden'] ) ? (array) $_POST['hidden'] : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $hidden = array_map( 'sanitize_text_field', $hidden );
        if ( ! update_option( 'naws_live_hidden_params', $hidden ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            // update_option returns false both for unchanged value and actual failure — check if value matches
            if ( get_option( 'naws_live_hidden_params' ) !== $hidden ) {
                $errors[] = 'hidden_params';
            }
        }

        // Hidden modules (master toggle)
        $hidden_modules = isset( $_POST['hidden_modules'] ) ? (array) $_POST['hidden_modules'] : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $hidden_modules = array_map( 'sanitize_text_field', $hidden_modules );
        if ( ! update_option( 'naws_live_hidden_modules', $hidden_modules ) ) {
            if ( get_option( 'naws_live_hidden_modules' ) !== $hidden_modules ) {
                $errors[] = 'hidden_modules';
            }
        }

        // Hidden charts (per-sensor 24h chart toggle)
        $hidden_charts = isset( $_POST['hidden_charts'] )
            ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['hidden_charts'] ) )
            : [];
        if ( ! update_option( 'naws_live_hidden_charts', $hidden_charts ) ) {
            if ( get_option( 'naws_live_hidden_charts' ) !== $hidden_charts ) {
                $errors[] = 'hidden_charts';
            }
        }

        // Hidden history (yearly comparison) charts
        $hidden_history_charts = isset( $_POST['hidden_history_charts'] )
            ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['hidden_history_charts'] ) )
            : [];
        if ( ! update_option( 'naws_history_hidden_charts', $hidden_history_charts ) ) {
            if ( get_option( 'naws_history_hidden_charts' ) !== $hidden_history_charts ) {
                $errors[] = 'hidden_history_charts';
            }
        }

        // Sort order of the yearly charts and of the live cards. Both arrive
        // as a plain list of ids in the order the rows now stand in. Nothing
        // here has to check that the ids still exist — NAWS_Helpers matches
        // the saved order against what is actually there every time it reads
        // it, which is what keeps a renamed module from emptying the page.
        foreach ( [
            'history_chart_order' => 'naws_history_chart_order',
            'live_card_order'     => 'naws_live_card_order',
            'live_chart_order'    => 'naws_live_chart_order',
        ] as $field => $option ) {
            if ( ! isset( $_POST[ $field ] ) ) {
                continue;
            }
            $order = NAWS_Helpers::sanitize_order( (array) wp_unslash( $_POST[ $field ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_order() filters every entry to [A-Za-z0-9_-]
            if ( ! update_option( $option, $order ) && get_option( $option ) !== $order ) {
                $errors[] = $field;
            }
        }

        if ( ! empty( $errors ) ) {
            NAWS_Logger::error( 'ajax', 'save_live_settings: failed to save options', [ 'keys' => $errors ] );
            wp_send_json_error( [ 'message' => 'Failed to save: ' . implode( ', ', $errors ) ] );
            return;
        }

        wp_send_json_success( [ 'saved_params' => count( $hidden ), 'saved_modules' => count( $hidden_modules ), 'saved_charts' => count( $hidden_charts ) ] );
    }

    public function db_check() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }
        global $wpdb;
        $table     = $wpdb->prefix . NAWS_TABLE_DAILY;
        $date_from = sanitize_text_field( wp_unslash( $_POST['date_from'] ?? ''  ) );
        $date_to   = sanitize_text_field( wp_unslash( $_POST['date_to']   ?? ''  ) );
        if ( ! $date_from ) $date_from = gmdate(  'Y-m-d', strtotime( '-7 days' ) );
        if ( ! $date_to   ) $date_to   = gmdate(  'Y-m-d' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from constant
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT day_date,
                    ROUND(temp_min,1)     AS temp_min,
                    ROUND(temp_max,1)     AS temp_max,
                    ROUND(pressure_avg,1) AS pressure_avg,
                    ROUND(rain_sum,2)     AS rain_sum
             FROM {$table}
             WHERE day_date BETWEEN %s AND %s
             ORDER BY day_date ASC",
            $date_from, $date_to
        ), ARRAY_A );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( $wpdb->last_error ) {
            NAWS_Logger::error( 'ajax', 'db_check query failed: ' . $wpdb->last_error );
            wp_send_json_error( [ 'message' => 'Database query failed: ' . $wpdb->last_error ] );
            return;
        }

        wp_send_json_success( [ 'rows' => $rows ?: [] ] );
    }

    public function clear_daily_summary() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }
        global $wpdb;
        $table   = $wpdb->prefix . NAWS_TABLE_DAILY;
        $deleted = $wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from constant, no user input

        if ( $deleted === false ) {
            NAWS_Logger::error( 'ajax', 'clear_daily_summary DELETE failed: ' . $wpdb->last_error );
            wp_send_json_error( [ 'message' => 'Failed to clear daily summary table: ' . $wpdb->last_error ] );
            return;
        }

        NAWS_Logger::info( 'ajax', 'Daily summary table cleared by admin' );
        wp_send_json_success( [ 'deleted' => 'alle' ] );
    }

    /**
     * Migrate existing naws_readings into naws_daily_summary.
     * Processes one batch of dates per AJAX call to avoid timeouts.
     */
    public function migrate_readings() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        global $wpdb;
        $r = $wpdb->prefix . NAWS_TABLE_READINGS;

        // Get the date range of existing readings
        $date_from = sanitize_text_field( wp_unslash( $_POST['date_from'] ?? ''  ) );
        $date_to   = sanitize_text_field( wp_unslash( $_POST['date_to']   ?? ''  ) );
        $batch     = max( 1, intval( $_POST['batch'] ?? 30 ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- intval sanitizes

        // Detect range from readings table, always exclude today (Cron handles today at 00:01).
        // Days are the site's days, the same compute_daily_summary() uses.
        $tz        = naws_timezone();
        $today     = wp_date( 'Y-m-d' );
        $yesterday = ( new DateTimeImmutable( $today . ' 00:00:00', $tz ) )->modify( '-1 day' )->format( 'Y-m-d' );
        $is_date   = '/^\d{4}-\d{2}-\d{2}$/';

        if ( ! preg_match( $is_date, $date_from ) || ! preg_match( $is_date, $date_to ) ) {
            $range = NAWS_Database::get_data_range();
            if ( empty( $range['date_begin'] ) ) {
                wp_send_json_error( [ 'message' => __( 'No data found in naws_readings.', 'xtx-integration-for-netatmo' ) ] );
                return;
            }
            $date_from = wp_date( 'Y-m-d', (int) $range['date_begin'] );
            // date_to = yesterday at most – today is handled by the nightly cron
            $date_to = $yesterday;
        }

        // Safety: never process today
        if ( $date_to >= $today ) {
            $date_to = $yesterday;
        }

        if ( $date_from > $date_to ) {
            wp_send_json_success( [
                'processed' => 0,
                'saved'     => 0,
                'next_from' => null,
                'message'   => __( 'All past days are already migrated. Today is processed automatically at 00:01.', 'xtx-integration-for-netatmo' ),
            ] );
            return;
        }

        // The next days that have readings: the first reading from the cursor
        // on, then on from the following midnight. PHP names the day, so
        // neither the database server's timezone nor DST can shift it.
        $cursor = ( new DateTimeImmutable( $date_from . ' 00:00:00', $tz ) )->getTimestamp();
        $end    = ( new DateTimeImmutable( $date_to . ' 23:59:59', $tz ) )->getTimestamp();
        $dates  = [];
        while ( count( $dates ) < $batch && $cursor <= $end ) {
            $first = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(recorded_at) FROM {$r} WHERE recorded_at BETWEEN %d AND %d", $cursor, $end ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name from constant
            if ( $first === null ) {
                break;
            }
            $day     = wp_date( 'Y-m-d', (int) $first );
            $dates[] = $day;
            $cursor  = ( new DateTimeImmutable( $day . ' 00:00:00', $tz ) )->modify( '+1 day' )->getTimestamp();
        }

        if ( empty( $dates ) ) {
            wp_send_json_success( [
                'processed' => 0,
                'saved'     => 0,
                'next_from' => null,
                'message'   => __( 'All days migrated.', 'xtx-integration-for-netatmo' ),
            ] );
            return;
        }

        $saved = 0;
        foreach ( $dates as $date ) {
            // Fill gaps only: imported daily values are better than what is
            // left of a day in the rolling readings.
            $result = NAWS_Database::compute_daily_summary( $date, true );
            $saved += $result;
        }

        // Next batch starts after the last processed date
        $last_date = end( $dates );
        $next_from = ( new DateTimeImmutable( $last_date . ' 00:00:00', $tz ) )->modify( '+1 day' )->format( 'Y-m-d' );
        $has_more  = ( $next_from <= $date_to && count( $dates ) === $batch );

        wp_send_json_success( [
            'processed' => count( $dates ),
            'saved'     => $saved,
            'first'     => $dates[0],
            'last'      => $last_date,
            'next_from' => $has_more ? $next_from : null,
            'date_to'   => $date_to,
        ] );
    }

    public function get_modules() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        wp_send_json_success( NAWS_Database::get_modules() );
    }

    public function delete_readings() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        $days = intval( $_POST['days'] ?? 365 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- intval sanitizes
        $deleted = NAWS_Database::purge_old_readings( $days );
        wp_send_json_success( [ 'deleted' => $deleted ] );
    }

    /** Settings → Rain radar → "Clear storage" (since 2.1.3). */
    public function radar_clear() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
        }
        NAWS_Radar_Store::clear_all();
        wp_send_json_success();
    }

    /**
     * Which module the request is about, resolved from what the page sent.
     *
     * The front end names a module by its public reference (see
     * NAWS_Helpers::module_ref_map()) — a module_id is a MAC address and
     * has no business travelling through the browser. Pages cached before
     * the update still send module_id, and so does the documented
     * NAWS_Chart JS interface, so both are accepted.
     *
     * An unresolvable reference must not fall through as "no module": an
     * empty filter means *every* module in all four queries below, so the
     * request would be answered with the whole station's readings instead
     * of being refused. It gets its own answer here, and the caller stops.
     *
     * @return string|null|false module_id, null for "no filter", or false
     *                           when the error response has been sent.
     */
    private function requested_module_id() {
        $ref = sanitize_text_field( wp_unslash( $_POST['module_ref'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers verify the nonce first
        if ( $ref === '' ) {
            $ref = sanitize_text_field( wp_unslash( $_POST['module_id'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers verify the nonce first
        }
        if ( $ref === '' ) {
            return null;
        }

        $module_id = NAWS_Helpers::resolve_module_ref( $ref );
        if ( $module_id === null ) {
            wp_send_json_error( [ 'message' => 'Unknown module reference.' ], 400 );
            return false;
        }

        return $module_id;
    }

    public function get_daily_data() {
        check_ajax_referer( 'naws_public_nonce', 'nonce' );
        nocache_headers();

        $module_id = $this->requested_module_id();
        if ( $module_id === false ) {
            return;
        }

        $date_from  = sanitize_text_field( wp_unslash( $_POST['date_from'] ?? gmdate(  'Y-m-d', strtotime('-365 days' ) ) ) );
        $date_to    = sanitize_text_field( wp_unslash( $_POST['date_to']   ?? gmdate(  'Y-m-d'  ) ) );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_from ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to ) ) {
            wp_send_json_error( [ 'message' => 'Use YYYY-MM-DD for date_from/date_to.' ], 400 );
            return;
        }
        $group_by   = in_array( $_POST['group_by'] ?? 'day', [ 'day','week','month','year' ], true ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                    ? sanitize_key( wp_unslash( $_POST['group_by'] ?? 'day' ) ) : 'day';

        // Each field becomes one dataset with one point per day, so the
        // list is cut to known, distinct names: a request repeating
        // fields[]=temp_min a thousand times would otherwise build a
        // thousand copies of the same series and run the worker out of
        // memory.
        $allowed    = [ 'temp_min', 'temp_max', 'temp_avg', 'pressure_avg', 'rain_sum', 'gust_max', 'humidity_avg', 'wind_avg', 'co2_avg', 'noise_avg' ];
        $raw_fields = isset( $_POST['fields'] )
            ? array_values( array_unique( array_intersect( array_map( 'sanitize_key', (array) wp_unslash( $_POST['fields'] ) ), $allowed ) ) )
            : [ 'temp_min','temp_max','temp_avg','pressure_avg','rain_sum' ];
        if ( empty( $raw_fields ) ) {
            wp_send_json_error( [ 'message' => 'No valid fields.' ], 400 );
            return;
        }

        // No transient: the dates come from the request, and every new
        // pair would leave its own copy of the rows in wp_options.
        $result = NAWS_Database::get_daily_chart_data( [
            'module_id' => $module_id,
            'date_from' => $date_from,
            'date_to'   => $date_to,
            'group_by'  => $group_by,
            'fields'    => $raw_fields,
            'no_cache'  => true,
        ] );

        wp_send_json_success( $result );
    }

    public function get_history_data() {
        check_ajax_referer( 'naws_public_nonce', 'nonce' );
        nocache_headers();
        $this->use_page_locale();
        global $wpdb;

        $table      = $wpdb->prefix . NAWS_TABLE_DAILY;
        // indoor_temp_avg belongs here for the same reason indoor_humidity_avg
        // does: an NAModule4 keeps its readings in the indoor_* columns, so a
        // chart for one of those modules can ask for nothing else.
        $allowed    = [ 'temp_min', 'temp_max', 'temp_avg', 'pressure_avg', 'rain_sum', 'humidity_avg', 'indoor_temp_avg', 'indoor_humidity_avg' ];
        // array_unique: array_intersect() keeps repeats, and every repeat
        // is one more SELECT column and one more full series per year.
        $raw_fields = isset( $_POST['fields'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                    ? array_values( array_unique( array_intersect( array_map( 'sanitize_key', (array) wp_unslash( $_POST['fields'] ) ), $allowed ) ) )
                    : $allowed;
        if ( empty( $raw_fields ) ) $raw_fields = $allowed;

        // Same 1900-2999 window as NAWS_Calc::period_range().
        $year_from = min( 2999, max( 1900, intval( $_POST['year_from'] ?? gmdate( 'Y') ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $year_to   = min( 2999, max( 1900, intval( $_POST['year_to']   ?? gmdate( 'Y') ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        // Optional: filter by specific module (NAModule4 rows keyed by module_id, not station_id)
        $filter_module_id = $this->requested_module_id();
        if ( $filter_module_id === false ) {
            return;
        }

        // ── Single query for all years (replaces N+1 per-year loop) ──────
        // %i placeholders for field identifiers (WP 6.2+); field args come before WHERE args
        $field_ph    = implode( ', ', array_fill( 0, count( $raw_fields ), '%i' ) );
        $where_sql   = 'd.day_date BETWEEN %s AND %s';
        $where_args  = [ "{$year_from}-01-01", "{$year_to}-12-31" ];
        if ( $filter_module_id !== null ) {
            $where_sql  .= ' AND d.module_id = %s';
            $where_args[] = $filter_module_id;
        }

        // The placeholders are real but built above in $field_ph and $where_sql,
        // so the sniffs cannot see them in the query string literal.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter -- {$table} is prefix+constant; field names passed as %i identifiers; placeholder count is dynamic
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT d.day_date, {$field_ph}
             FROM {$table} d
             WHERE {$where_sql}
             ORDER BY d.day_date ASC",
            array_merge( $raw_fields, $where_args )
        ), ARRAY_A );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( $wpdb->last_error ) {
            NAWS_Logger::error( 'ajax', 'get_history_data query failed: ' . $wpdb->last_error );
            wp_send_json_error( [ 'message' => 'Database query failed.' ] );
            return;
        }

        if ( empty( $rows ) ) {
            wp_send_json_success( [ 'series' => [] ] );
            return;
        }

        // Group rows by year in PHP
        $by_year = [];
        foreach ( $rows as $row ) {
            $year = intval( substr( $row['day_date'], 0, 4 ) );
            $by_year[ $year ][] = $row;
        }

        // Field → parameter mapping for unit conversion
        $field_param_map = [
            'temp_min'           => 'Temperature',
            'temp_max'           => 'Temperature',
            'temp_avg'           => 'Temperature',
            'pressure_avg'       => 'Pressure',
            'rain_sum'           => 'Rain',
            'humidity_avg'       => 'Humidity',
            'indoor_temp_avg'    => 'Temperature',
            'indoor_humidity_avg' => 'Humidity',
        ];

        $result = [];

        foreach ( $by_year as $year => $year_rows ) {
            foreach ( $raw_fields as $field ) {
                $data  = [];
                $param = $field_param_map[ $field ] ?? null;
                foreach ( $year_rows as $row ) {
                    $val = $row[ $field ] ?? null;
                    if ( $val === null ) continue;
                    $converted = $param
                        ? NAWS_Helpers::format_value( $param, floatval( $val ) )
                        : round( floatval( $val ), 2 );
                    $data[] = [
                        'x' => substr( $row['day_date'], 5 ), // "MM-DD"
                        'y' => $converted,
                    ];
                }
                if ( empty( $data ) ) continue;
                $result[] = [
                    'year'  => $year,
                    'field' => $field,
                    'data'  => $data,
                ];
            }
        }

        wp_send_json_success( [ 'series' => $result ] );
    }

    /**
     * Ein Jahr fuer die Heatmap.
     *
     * Farben und Beschriftungen werden hier gerechnet und nicht im
     * Browser: dieselbe Rechnung wie im Template, also sieht ein
     * nachgeladenes Jahr aus wie ein gerendertes. Die Beschriftung haengt
     * ausserdem an der Einheiteneinstellung, und die im JavaScript
     * nachzubauen hiesse, format_value() ein zweites Mal zu schreiben.
     */
    public function get_heatmap_data() {
        check_ajax_referer( 'naws_public_nonce', 'nonce' );
        nocache_headers();
        $this->use_page_locale();

        $year = isset( $_POST['year'] ) ? (int) $_POST['year'] : 0; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to int

        $range   = NAWS_Database::get_daily_data_range();
        $y_first = ! empty( $range['date_begin'] ) ? (int) substr( $range['date_begin'], 0, 4 ) : (int) gmdate( 'Y' );
        $y_last  = ! empty( $range['date_end'] )   ? (int) substr( $range['date_end'],   0, 4 ) : (int) gmdate( 'Y' );
        if ( $y_first < 2000 || $y_first > $y_last ) {
            $y_first = $y_last;
        }

        // Ein Jahr ausserhalb des Bereichs bekommt einen Fehler und keine
        // Antwort, die wie ein leeres Jahr aussieht — dieselbe Haltung wie
        // bei der unbekannten Modulreferenz in requested_module_id().
        if ( $year < $y_first || $year > $y_last ) {
            wp_send_json_error( [ 'message' => 'Year out of range.' ], 400 );
            return;
        }

        // Nur "rain" ist ein anderer Typ; alles andere ist die Temperatur,
        // wie bei einer Karte, die vor 2.2.1 gerendert wurde und keinen
        // Typ mitschickt.
        $is_rain = isset( $_POST['type'] ) && 'rain' === sanitize_key( wp_unslash( $_POST['type'] ) );

        $data   = $is_rain ? NAWS_Database::get_rain_heatmap_year( $year ) : NAWS_Database::get_heatmap_year( $year );
        $colors = [];
        $labels = [];

        foreach ( $data['values'] as $mi => $days ) {
            $colors[ $mi ] = [];
            $labels[ $mi ] = [];
            foreach ( $days as $di => $v ) {
                if ( $is_rain ) {
                    $colors[ $mi ][ $di ] = NAWS_Colors::rain_heatmap_color( $v );
                    $labels[ $mi ][ $di ] = NAWS_Helpers::rain_heatmap_label( $v );
                } else {
                    $colors[ $mi ][ $di ] = NAWS_Colors::heatmap_color( $v );
                    $labels[ $mi ][ $di ] = NAWS_Helpers::heatmap_label( $v, $data['sources'][ $mi ][ $di ] ?? null );
                }
            }
        }

        wp_send_json_success( [
            'year'    => $year,
            'months'  => $data['values'],
            'sources' => $data['sources'],
            'colors'  => $colors,
            'labels'  => $labels,
        ] );
    }

    /**
     * The live preview of the [naws_compare] builder: the same output the
     * shortcode gives, without the daily-summary cache so that trying out
     * combinations leaves no transients behind.
     */
    public function compare_preview() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 );
            return;
        }
        $atts = [];
        foreach ( [ 'a', 'b', 'from', 'to', 'months', 'title', 'height' ] as $key ) {
            $atts[ $key ] = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
        }
        if ( $atts['height'] === '' ) {
            $atts['height'] = '360';
        }
        wp_send_json_success( [ 'html' => NAWS_Compare::render( $atts, true ) ] );
    }
    /**
     * One finished month of [naws_month_review], for the paging arrows.
     *
     * The answer is the block as the first call renders it, so the script
     * only swaps it in. A month that is not in the list of finished months
     * (wrong format, the running month, a gap) gets an error and not a
     * quietly different month: the script then follows the link instead.
     */
    public function get_month_review() {
        check_ajax_referer( 'naws_public_nonce', 'nonce' );
        nocache_headers();
        $this->use_page_locale();

        $month = NAWS_Month_Review::valid_month( isset( $_POST['month'] ) ? sanitize_text_field( wp_unslash( $_POST['month'] ) ) : '' );
        $years = isset( $_POST['years'] ) ? (int) $_POST['years'] : NAWS_Month_Review::YEARS_DEFAULT; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to int
        $years = max( 0, min( NAWS_Month_Review::YEARS_MAX, $years ) );
        $title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
        $atts  = [ 'years' => $years, 'title' => $title ];

        if ( $month === null || ! in_array( $month, NAWS_Month_Review::months( NAWS_Month_Review::rows( $atts ), wp_date( 'Y-m-d' ) ), true ) ) {
            wp_send_json_error( [ 'message' => 'Month out of range.' ], 400 );
            return;
        }

        wp_send_json_success( [
            'html'  => NAWS_Month_Review::render( $atts, $month, true ),
            'month' => $month,
        ] );
    }

    public function run_daily_summary() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        $yesterday = NAWS_Cron::local_yesterday( time(), naws_timezone() );
        $date      = sanitize_text_field( wp_unslash( $_POST['date'] ?? ''  ) );
        if ( ! $date ) {
            $date = $yesterday;
        }

        // Fetch directly from Netatmo API – same as History Import, independent of naws_readings
        $tz        = naws_timezone();
        $day_start = ( new DateTimeImmutable( $date . ' 00:00:00', $tz ) )->getTimestamp();
        $day_end   = ( new DateTimeImmutable( $date . ' 23:59:59', $tz ) )->getTimestamp();

        $jobs   = NAWS_Importer::build_job_list( $day_start, $day_end );
        $ok     = 0;
        $stored = 0;
        $errors = [];

        foreach ( $jobs as $job ) {
            // The chosen day in the zone the module's values are dated in.
            [ $s, $e ] = NAWS_Importer::day_bounds( $date, $date, NAWS_Importer::bucket_zone( (string) $job['device_id'], (string) $job['module_type'] ) );
            $result = NAWS_Importer::fetch_chunk(
                $job['device_id'],
                $job['module_id'],
                $job['module_type'],
                $s,
                $e
            );
            if ( is_wp_error( $result ) ) {
                $errors[] = $job['module_name'] . ': ' . $result->get_error_message();
            } else {
                $ok++;
                $stored += (int) ( $result['inserted'] ?? 0 );
            }
        }

        // The mark means "yesterday is done". Another day, or a run that
        // brought nothing, must not stop or trigger the catch-up.
        if ( $stored > 0 && $date === $yesterday ) {
            update_option( 'naws_last_daily_summary', $date, false );
        }

        wp_send_json_success( [
            'message' => empty( $errors )
                /* translators: %d: number of modules. */
                ? sprintf( _n( '%d module processed.', '%d modules processed.', $ok, 'xtx-integration-for-netatmo' ), $ok )
                /* translators: 1: number of modules, 2: error messages. */
                : sprintf( _n( '%1$d module processed — errors: %2$s', '%1$d modules processed — errors: %2$s', $ok, 'xtx-integration-for-netatmo' ), $ok, implode( '; ', $errors ) ),
            'date' => $date,
            'ok'   => $ok,
        ] );
    }

    public function toggle_module() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        $module_id = sanitize_text_field( wp_unslash( $_POST['module_id'] ?? ''  ) );
        $is_active = intval( $_POST['is_active'] ?? 1 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- intval sanitizes

        if ( empty( $module_id ) ) {
            wp_send_json_error( [ 'message' => 'Missing module_id.' ] );
            return; // Early return – wp_send_json_error does die(), but be explicit
        }

        $result = NAWS_Database::set_module_active( $module_id, $is_active );

        if ( is_wp_error( $result ) ) {
            NAWS_Logger::error( 'ajax', 'toggle_module failed: ' . $result->get_error_message(), [ 'module_id' => $module_id ] );
            wp_send_json_error( [ 'message' => $result->get_error_message() ] );
            return;
        }

        // Flush module caches so the change is reflected immediately
        NAWS_Database::flush_module_caches();

        wp_send_json_success( [ 'module_id' => $module_id, 'is_active' => $is_active ] );
    }

    /**
     * Stores the display name of one module (modules screen).
     *
     * Only modules the plugin knows are accepted, so the option cannot be
     * filled with names for ids that will never be shown.
     */
    public function save_display_name() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        $module_id = sanitize_text_field( wp_unslash( $_POST['module_id'] ?? '' ) );
        $name      = sanitize_text_field( wp_unslash( $_POST['display_name'] ?? '' ) );

        $known = array_column( NAWS_Database::get_modules( false ), null, 'module_id' );
        if ( $module_id === '' || ! isset( $known[ $module_id ] ) ) {
            wp_send_json_error( [ 'message' => 'Unknown module_id.' ] );
            return;
        }

        NAWS_Database::set_display_name( $module_id, $name );

        $module = array_column( NAWS_Database::get_modules( false ), null, 'module_id' )[ $module_id ];
        wp_send_json_success( [
            'module_id'    => $module_id,
            'custom_name'  => $module['custom_name'],
            'display_name' => $module['display_name'],
        ] );
    }

    // ----------------------------------------------------------------
    // Public AJAX
    // ----------------------------------------------------------------

    /**
     * The nonce every visitor gets printed into the page anyway, fresh.
     *
     * No nonce check by design: it is asked for exactly when the old one has
     * expired. It reads no input and changes nothing, and another site cannot
     * read the answer (same-origin policy).
     */
    public function refresh_nonce() {
        nocache_headers();
        wp_send_json_success( [ 'nonce' => wp_create_nonce( 'naws_public_nonce' ) ] );
    }

    /**
     * Answer in the language of the page that asks, see
     * NAWS_Helpers::public_ajax_url().
     *
     * Pages cached before the update send no language and get what they
     * always got. switch_to_locale() refuses a language that is not
     * installed, so a made-up value changes nothing. It also drops the loaded
     * translations; ours are read again at once, because WordPress on its own
     * would open the language pack only and not the shipped copy behind it.
     */
    private function use_page_locale(): void {
        $locale = isset( $_GET['naws_lang'] ) ? sanitize_text_field( wp_unslash( $_GET['naws_lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- every caller has checked the nonce
        if ( preg_match( '/^[A-Za-z0-9_@-]{2,30}$/', $locale ) && switch_to_locale( $locale ) ) {
            NAWS_Plugin::instance()->load_textdomain();
        }
    }

    public function get_chart_data() {
        check_ajax_referer( 'naws_public_nonce', 'nonce' );
        nocache_headers();
        $this->use_page_locale();

        $module_id = $this->requested_module_id();
        if ( $module_id === false ) {
            return;
        }
        $parameter = isset( $_POST['parameter'] )
            ? array_values( array_unique( array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['parameter'] ) ) ) )
            : [];
        $date_from = intval( $_POST['date_from'] ?? strtotime( '-7 days' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $date_to   = intval( $_POST['date_to']   ?? time() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $group_by  = in_array( // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $_POST['group_by'] ?? 'raw',
            [ 'raw', 'hour', 'day', 'week', 'month', 'year' ], true
        ) ? sanitize_key( wp_unslash( $_POST['group_by'] ?? 'raw' ) ) : 'raw';

        $readings = NAWS_Database::get_readings( [
            'module_id' => $module_id,
            'parameter' => $parameter ?: null,
            'date_from' => $date_from,
            'date_to'   => $date_to,
            'group_by'  => $group_by,
            'limit'     => 3000,
            'newest'    => true,
        ] );

        // Build readable module map for dataset labels
        $modules    = NAWS_Database::get_modules( false ); // include inactive (still shown if explicitly queried)
        $module_map = [];
        foreach ( $modules as $m ) {
            $module_map[ $m['module_id'] ] = NAWS_Helpers::display_name( $m );
        }

        // Decimal places per parameter type
        $decimals_map = [
            'Temperature'      => 1,
            'Humidity'         => 1,
            'Pressure'         => 1,
            'AbsolutePressure' => 1,
            'WindStrength'     => 1,
            'GustStrength'     => 1,
            'WindAngle'        => 0,
            'GustAngle'        => 0,
            'Rain'             => 1,
            'sum_rain_1'       => 1,
            'sum_rain_24'      => 1,
            'CO2'              => 0,
            'Noise'            => 0,
        ];

        // Group by module+parameter key
        $data_by_key = [];
        foreach ( $readings as $row ) {
            $key = $row['module_id'] . '||' . $row['parameter'];
            $data_by_key[ $key ][] = [
                'x' => intval( $row['recorded_at'] ) * 1000, // ms for Chart.js
                'y' => NAWS_Helpers::format_value( $row['parameter'], floatval( $row['value'] ) ),
            ];
        }

        $colors = [
            '#00d4ff','#10b981','#f59e0b','#7c3aed',
            '#ef4444','#3b82f6','#ec4899','#8b5cf6',
        ];
        $datasets = [];
        $i        = 0;
        foreach ( $data_by_key as $key => $points ) {
            [ $mod_id, $param ] = explode( '||', $key, 2 );
            // Never the module_id as a stand-in: the label is drawn into the
            // chart legend, and the id is the module's MAC address.
            $mod_name = $module_map[ $mod_id ] ?? '';
            $label    = count( $data_by_key ) > 1
                ? $mod_name . ' – ' . NAWS_Helpers::get_label( $param )
                : NAWS_Helpers::get_label( $param );

            $color      = $colors[ $i % count( $colors ) ];
            $datasets[] = [
                'label'           => $label,
                'data'            => $points,
                'borderColor'     => $color,
                'backgroundColor' => $color . '33',
                'borderWidth'     => 2,
                'pointRadius'     => count( $points ) > 100 ? 0 : 3,
                'tension'         => 0.4,
                'fill'            => false,
            ];
            $i++;
        }

        wp_send_json_success( [
            'datasets' => $datasets,
            'count'    => count( $readings ),
            'debug'    => [
                'date_from'  => wp_date(  'Y-m-d H:i', $date_from ),
                'date_to'    => wp_date(  'Y-m-d H:i', $date_to ),
                'group_by'   => $group_by,
                // The reference, not the module_id it resolved to: this block
                // is echoed straight back into the browser.
                'module'     => $module_id === null ? '' : NAWS_Helpers::module_ref( $module_id ),
                'parameters' => $parameter,
                'rows_found' => count( $readings ),
            ],
        ] );
    }

    public function get_latest() {
        check_ajax_referer( 'naws_public_nonce', 'nonce' );
        nocache_headers();
        $this->use_page_locale();

        $module_id = $this->requested_module_id();
        if ( $module_id === false ) {
            return;
        }
        $readings  = NAWS_Database::get_latest_readings( $module_id );
        $modules   = NAWS_Database::get_modules();

        // Enrich with module names
        $module_map = [];
        foreach ( $modules as $m ) {
            $module_map[ $m['module_id'] ] = $m;
        }

        // Every reading says which module it came from, and live-boot.js
        // needs that to tell two indoor modules apart. It says it with the
        // public reference: the module_id is a MAC address, and this
        // response goes straight to the browser.
        $refs = array_flip( NAWS_Helpers::module_ref_map() ); // module_id => reference

        // Named field by field, not merged from the row. A reading in the
        // database also carries its primary key, the time it was inserted
        // and the station_id — and that last one is the base station's MAC
        // address, which used to travel to the browser on every single
        // measurement because the whole row was passed straight through.
        $formatted = [];
        foreach ( $readings as $row ) {
            $mid = $row['module_id'];
            $formatted[] = [
                'parameter'   => $row['parameter'],
                'value'       => NAWS_Helpers::format_value( $row['parameter'], floatval( $row['value'] ) ),
                'unit'        => NAWS_Helpers::get_unit( $row['parameter'] ),
                'icon'        => NAWS_Helpers::get_icon( $row['parameter'] ),
                'recorded_at' => $row['recorded_at'],
                'module_ref'  => $refs[ $mid ] ?? '',
                'module_name' => isset( $module_map[ $mid ] ) ? NAWS_Helpers::display_name( $module_map[ $mid ] ) : '',
                'module_type' => $module_map[ $mid ]['module_type'] ?? '',
            ];
        }

        // Compute rolling 24h rain sum from our own readings (Netatmo's sum_rain_24 resets at midnight)
        $rain_module = null;
        foreach ( $module_map as $mid => $mod ) {
            if ( ( $mod['module_type'] ?? '' ) === 'NAModule3' && ( $mod['is_active'] ?? 0 ) ) {
                $rain_module = $mid;
                break;
            }
        }
        if ( $rain_module ) {
            $rolling = NAWS_Database::get_rain_rolling_24h( $rain_module );
            if ( $rolling !== null ) {
                // The sum is as old as the newest reading in it. Stamped with
                // the current time, a silent station never looked outdated.
                $rain_time = 0;
                foreach ( NAWS_Database::get_latest_readings( $rain_module ) as $row ) {
                    if ( $row['parameter'] === 'Rain' ) {
                        $rain_time = $row['recorded_at'];
                    }
                }
                $formatted[] = [
                    'module_ref'  => $refs[ $rain_module ] ?? '',
                    'module_type' => 'NAModule3',
                    'parameter'   => 'rain_rolling_24h',
                    'value'       => NAWS_Helpers::format_value( 'Rain', $rolling ),
                    'unit'        => NAWS_Helpers::get_unit( 'Rain' ),
                    'recorded_at' => $rain_time,
                    'module_name' => isset( $module_map[ $rain_module ] ) ? NAWS_Helpers::display_name( $module_map[ $rain_module ] ) : '',
                    'icon'        => NAWS_Helpers::get_icon( 'Rain' ),
                ];
            }
        }

        // The weather icon rides along on this cycle instead of polling on
        // its own. The state is computed server-side and travels as a plain
        // name — the JS never sees the raw readings or the thresholds, so
        // the precedence logic exists in exactly one place.
        $weather = null;
        if ( class_exists( 'NAWS_Weather_State' ) ) {
            $wx = NAWS_Weather_State::get_current();
            if ( $wx['state'] !== '' ) {
                $weather = [
                    'state'  => $wx['state'],
                    'label'  => NAWS_Weather_Icons::label( $wx['state'] ),
                    'markup' => NAWS_Weather_Icons::render( $wx['state'] ),
                    'stale'  => (bool) $wx['stale'],
                ];
            }
        }

        // Response shape changed in 1.7.0 from a bare list to an object.
        // templates/live.php accepts both, so a cached older template still
        // works until the next page load.
        wp_send_json_success( [
            'readings'         => $formatted,
            'weather_state'    => $weather,
            'press_trend_html' => NAWS_Helpers::pressure_trend_html( $readings ),
            'stale_after'      => NAWS_Helpers::stale_after_minutes(),
        ] );
    }

    // ----------------------------------------------------------------
    // Export / Import AJAX
    // ----------------------------------------------------------------

    /**
     * Process one chunk of daily_summary rows from an uploaded import file.
     */
    public function import_process_chunk() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        $file_path = get_transient( 'naws_import_temp_file' );
        if ( ! $file_path || ! file_exists( $file_path ) ) {
            wp_send_json_error( [ 'message' => 'No import file found. Please upload again.' ] );
            return;
        }

        $offset = intval( $_POST['offset'] ?? 0 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- intval sanitizes
        $result = NAWS_Export::import_weather_data( $file_path, $offset, NAWS_Export::IMPORT_BATCH );

        if ( ! empty( $result['error'] ) ) {
            wp_send_json_error( [ 'message' => $result['error'] ] );
            return;
        }

        wp_send_json_success( $result );
    }

    /**
     * Import modules and settings from a full backup file (called once before chunked data import).
     */
    public function import_meta() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        $file_path = get_transient( 'naws_import_temp_file' );
        if ( ! $file_path || ! file_exists( $file_path ) ) {
            wp_send_json_error( [ 'message' => 'No import file found.' ] );
            return;
        }

        $meta              = get_transient( 'naws_import_meta' );
        $overwrite         = ! empty( $meta['overwrite_settings'] );
        $overwrite_from_post = intval( $_POST['overwrite_settings'] ?? 0 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- intval sanitizes
        if ( $overwrite_from_post ) {
            $overwrite = true;
        }

        $result = NAWS_Export::import_full_backup_meta( $file_path, $overwrite );

        if ( ! empty( $result['error'] ) ) {
            wp_send_json_error( [ 'message' => $result['error'] ] );
            return;
        }

        NAWS_Logger::info( 'export', 'Full backup meta imported', [
            'modules' => $result['modules_imported'],
            'settings' => $result['settings_imported'],
        ] );

        wp_send_json_success( $result );
    }

    /**
     * Clean up temporary import file and transients after import is done.
     */
    public function import_cleanup() {
        check_ajax_referer( 'naws_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( [ 'message' => 'Unauthorized.' ], 403 ); }

        $file_path = get_transient( 'naws_import_temp_file' );
        if ( $file_path && file_exists( $file_path ) ) {
            wp_delete_file( $file_path );
        }

        delete_transient( 'naws_import_temp_file' );
        delete_transient( 'naws_import_meta' );

        wp_send_json_success();
    }
}
