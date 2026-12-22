<?php
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
if ( ! defined( 'ABSPATH' ) ) exit;

class NAWS_Admin {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu',               [ $this, 'add_menu' ] );
        add_action( 'admin_init',               [ $this, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts',    [ $this, 'enqueue_assets' ] );
        add_action( 'admin_init',               [ $this, 'handle_oauth_callback' ] );
        add_action( 'admin_notices',            [ $this, 'admin_notices' ] );
        add_action( 'admin_post_naws_save_settings', [ $this, 'handle_save_settings' ] );
        add_action( 'admin_post_naws_manual_sync',   [ $this, 'handle_manual_sync' ] );
        add_action( 'admin_post_naws_import_historical', [ $this, 'handle_import_historical' ] );
        add_action( 'admin_post_naws_disconnect',    [ $this, 'handle_disconnect' ] );
        add_action( 'admin_post_naws_import_notice_seen', [ $this, 'handle_import_notice_seen' ] );
        add_action( 'admin_post_naws_radar_notice_seen', [ $this, 'handle_radar_notice_seen' ] );
        add_action( 'admin_post_naws_clear_error_log', [ $this, 'handle_clear_error_log' ] );
        add_action( 'admin_post_naws_export_weather', [ $this, 'handle_export_weather' ] );
        add_action( 'admin_post_naws_export_full',    [ $this, 'handle_export_full' ] );
        add_action( 'admin_post_naws_import_file',    [ $this, 'handle_import_upload' ] );
        add_action( 'admin_post_naws_save_appearance', [ $this, 'handle_save_appearance' ] );
        add_action( 'admin_post_naws_reset_appearance', [ $this, 'handle_reset_appearance' ] );
        add_action( 'admin_post_naws_save_notifications', [ $this, 'handle_save_notifications' ] );
        add_action( 'admin_post_naws_test_notification', [ $this, 'handle_test_notification' ] );
    }

    public function add_menu() {
        // add_menu_page() takes its icon as a data URI; base64 is the encoding
        // that format requires, applied to a string literal right here.
        $icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="white"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 14.5v-9l6 4.5-6 4.5z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon data URI, literal SVG visible above

        add_menu_page(
            __( 'XTX Netatmo', 'xtx-integration-for-netatmo' ),
            __( 'XTX Netatmo', 'xtx-integration-for-netatmo' ),
            'manage_options',
            'naws-dashboard',
            [ $this, 'page_dashboard' ],
            $icon,
            30
        );

        add_submenu_page( 'naws-dashboard', __( 'Dashboard', 'xtx-integration-for-netatmo' ), __( 'Dashboard', 'xtx-integration-for-netatmo' ), 'manage_options', 'naws-dashboard',      [ $this, 'page_dashboard' ] );
        add_submenu_page( 'naws-dashboard', __( 'Settings', 'xtx-integration-for-netatmo' ),  __( 'Settings', 'xtx-integration-for-netatmo' ),  'manage_options', 'naws-settings',       [ $this, 'page_settings' ] );
        add_submenu_page( 'naws-dashboard', __( 'History Import', 'xtx-integration-for-netatmo' ),    __( 'History Import', 'xtx-integration-for-netatmo' ),    'manage_options', 'naws-import',         [ $this, 'page_import' ] );
        add_submenu_page( 'naws-dashboard', __( 'Export / Import', 'xtx-integration-for-netatmo' ),    __( 'Export / Import', 'xtx-integration-for-netatmo' ),    'manage_options', 'naws-export',         [ $this, 'page_export' ] );
        add_submenu_page( 'naws-dashboard', __( 'Modules', 'xtx-integration-for-netatmo' ),   __( 'Modules', 'xtx-integration-for-netatmo' ),   'manage_options', 'naws-modules',        [ $this, 'page_modules' ] );
        add_submenu_page( 'naws-dashboard', __( 'Notifications', 'xtx-integration-for-netatmo' ), __( 'Notifications', 'xtx-integration-for-netatmo' ), 'manage_options', 'naws-notifications', [ $this, 'page_notifications' ] );
        add_submenu_page( 'naws-dashboard', __( 'Cron Log', 'xtx-integration-for-netatmo' ),  __( 'Cron Log', 'xtx-integration-for-netatmo' ),  'manage_options', 'naws-cron-log',       [ $this, 'page_cron_log' ] );
        add_submenu_page( 'naws-dashboard', __( '🖥️ Live-Dashboard', 'xtx-integration-for-netatmo' ),      __( '🖥️ Live-Dashboard', 'xtx-integration-for-netatmo' ),      'manage_options', 'naws-live-settings',  [ $this, 'page_live_settings' ] );
        add_submenu_page( 'naws-dashboard', __( 'Appearance', 'xtx-integration-for-netatmo' ),  __( 'Appearance', 'xtx-integration-for-netatmo' ), 'manage_options', 'naws-appearance',     [ $this, 'page_appearance' ] );
        add_submenu_page( 'naws-dashboard', 'Shortcodes',               'Shortcodes',               'manage_options', 'naws-shortcodes',     [ $this, 'page_shortcodes' ] );
        add_submenu_page( 'naws-dashboard', 'REST API',                  'REST API',                 'manage_options', 'naws-rest-api',       [ $this, 'page_rest_api' ] );
    }

    public function register_settings() {
        register_setting( 'naws_settings_group', 'naws_settings', [
            'sanitize_callback' => [ $this, 'sanitize_settings' ],
        ] );
        // Announced once the new values are stored, so listeners read them.
        // It used to fire inside sanitize_settings(): before the option was
        // written, and two or three times per save, because update_option()
        // sanitizes again.
        add_action( 'update_option_naws_settings', [ $this, 'announce_settings_saved' ], 20 );
        add_action( 'add_option_naws_settings', [ $this, 'announce_settings_saved' ], 20 );
    }

    /** Fires the public action for listeners outside the plugin. */
    public function announce_settings_saved() {
        do_action( 'naws_settings_saved' );
    }

    /**
     * Sanitize the settings array.
     *
     * The settings screen is split across several forms, and each one posts
     * only the fields it owns. This callback therefore MERGES over the
     * stored options instead of rebuilding them: a key absent from $input
     * means "this form does not manage that setting", not "reset it".
     *
     * Before 1.7.0 the array was rebuilt from scratch, so saving the
     * credentials form silently reset language, units, cron interval and
     * every forecast setting to their defaults. Some forms worked around it
     * with hidden mirror fields; those are now redundant but harmless,
     * since they submit exactly the value the merge would have kept.
     *
     * Checkboxes need care under merge semantics: an unchecked box is not
     * submitted at all and would otherwise be indistinguishable from "not
     * managed here". Every checkbox is therefore preceded in the markup by
     * a hidden input of the same name with value 0, so the key is always
     * present and the checkbox only overrides it when ticked.
     *
     * @param  array $input  Raw $_POST['naws_settings'] slice.
     * @return array         Full, sanitized settings array.
     */
    public function sanitize_settings( $input ) {
        $input    = is_array( $input ) ? $input : [];
        $old_opts = get_option( 'naws_settings', [] );
        $clean    = is_array( $old_opts ) ? $old_opts : [];

        // True only when the submitted form actually carried this field.
        $sent = static function ( string $key ) use ( $input ): bool {
            return array_key_exists( $key, $input );
        };

        if ( $sent( 'client_id' ) ) {
            $raw = sanitize_text_field( $input['client_id'] );
            // Encrypt if plaintext; skip if already encrypted (safety guard).
            // On a failed encrypt the key is left out of $clean entirely, so
            // the stored value survives untouched and no plaintext is written.
            if ( $raw !== '' && ! NAWS_Crypto::is_encrypted( $raw ) ) {
                $encrypted = NAWS_Crypto::encrypt( $raw );
                if ( $encrypted === null ) {
                    add_settings_error( 'naws', 'naws_crypto_failed', __( 'The credentials were NOT saved: they could not be stored encrypted. The previously stored value is unchanged.', 'xtx-integration-for-netatmo' ) );
                } else {
                    $clean['client_id'] = $encrypted;
                }
            } else {
                $clean['client_id'] = $raw;
            }
        }
        if ( $sent( 'client_secret' ) ) {
            $raw = sanitize_text_field( $input['client_secret'] );
            if ( $raw !== '' && ! NAWS_Crypto::is_encrypted( $raw ) ) {
                $encrypted = NAWS_Crypto::encrypt( $raw );
                if ( $encrypted === null ) {
                    add_settings_error( 'naws', 'naws_crypto_failed_secret', __( 'The credentials were NOT saved: they could not be stored encrypted. The previously stored value is unchanged.', 'xtx-integration-for-netatmo' ) );
                } else {
                    $clean['client_secret'] = $encrypted;
                }
            } else {
                $clean['client_secret'] = $raw;
            }
        }

        // Snap to a real WP-Cron schedule: an unlisted value such as 45 would
        // make wp_schedule_event() fail silently and stop polling altogether.
        if ( $sent( 'cron_interval' ) )  $clean['cron_interval']  = NAWS_Cron::normalise_interval( $input['cron_interval'] );
        // Retention of raw readings (2.1.0): the switch is a hidden-zero
        // checkbox; the days never go below 30, and a cleared field means
        // the default, not max( 30, 0 ).
        if ( $sent( 'retention_enabled' ) ) $clean['retention_enabled'] = empty( $input['retention_enabled'] ) ? 0 : 1;
        if ( $sent( 'data_retention' ) ) {
            $retention_days          = intval( $input['data_retention'] );
            $clean['data_retention'] = $retention_days > 0 ? max( 30, $retention_days ) : 365;
        }

        if ( $sent( 'temperature_unit' ) ) $clean['temperature_unit'] = in_array( $input['temperature_unit'], ['C','F'], true ) ? $input['temperature_unit'] : 'C';
        if ( $sent( 'wind_unit' ) )        $clean['wind_unit']        = in_array( $input['wind_unit'], ['kmh','ms','mph','kn'], true ) ? $input['wind_unit'] : 'kmh';
        if ( $sent( 'pressure_unit' ) )    $clean['pressure_unit']    = in_array( $input['pressure_unit'], ['mbar','inHg','mmHg'], true ) ? $input['pressure_unit'] : 'mbar';
        if ( $sent( 'rain_unit' ) )        $clean['rain_unit']        = in_array( $input['rain_unit'], ['mm','in'], true ) ? $input['rain_unit'] : 'mm';
        if ( $sent( 'station_name' ) )     $clean['station_name']     = sanitize_text_field( $input['station_name'] );
        if ( $sent( 'night_mode' ) )       $clean['night_mode']       = ! empty( $input['night_mode'] ) ? 1 : 0;

        if ( $sent( 'heating_limit' ) ) $clean['heating_limit'] = self::clamp_float( $input['heating_limit'], 15.0, -10.0, 30.0 );
        if ( $sent( 'room_temp' ) )     $clean['room_temp']     = self::clamp_float( $input['room_temp'],     20.0,  10.0, 30.0 );
        if ( $sent( 'cooling_limit' ) ) $clean['cooling_limit'] = self::clamp_float( $input['cooling_limit'], 18.0,   0.0, 40.0 );

        // ── Forecast settings ─────────────────────────────────────────
        if ( $sent( 'forecast_provider' ) ) $clean['forecast_provider'] = in_array( $input['forecast_provider'], ['open_meteo','yr_no'], true ) ? $input['forecast_provider'] : 'open_meteo';
        if ( $sent( 'forecast_location' ) ) $clean['forecast_location'] = in_array( $input['forecast_location'], ['auto','manual'], true ) ? $input['forecast_location'] : 'auto';
        if ( $sent( 'forecast_days' ) )     $clean['forecast_days']     = max( 1, min( 7, intval( $input['forecast_days'] ) ) );
        if ( $sent( 'forecast_city' ) )     $clean['forecast_city']     = sanitize_text_field( $input['forecast_city'] );
        if ( $sent( 'forecast_country' ) )  $clean['forecast_country']  = sanitize_text_field( $input['forecast_country'] );

        // ── Weather icon thresholds (since 1.7.0) ─────────────────────
        // These belong in the settings and not hard-coded: a station on the
        // North German plain needs different values from one in the Alps.
        // Each is clamped to a physically sensible band so a typo cannot
        // disable a rule outright.
        if ( $sent( 'wx_show_on_dashboard' ) ) $clean['wx_show_on_dashboard'] = ! empty( $input['wx_show_on_dashboard'] ) ? '1' : '0';
        if ( $sent( 'wx_rain_heavy' ) ) $clean['wx_rain_heavy'] = self::clamp_float( $input['wx_rain_heavy'], 4.0,   0.1,  50.0 );
        if ( $sent( 'wx_snow_tw' ) )    $clean['wx_snow_tw']    = self::clamp_float( $input['wx_snow_tw'],    1.0, -20.0,   5.0 );
        if ( $sent( 'wx_fog_rh' ) )     $clean['wx_fog_rh']     = self::clamp_float( $input['wx_fog_rh'],    97.0,  80.0, 100.0 );
        if ( $sent( 'wx_fog_spread' ) ) $clean['wx_fog_spread'] = self::clamp_float( $input['wx_fog_spread'], 0.5,   0.1,   5.0 );
        if ( $sent( 'wx_storm_wind' ) ) $clean['wx_storm_wind'] = self::clamp_float( $input['wx_storm_wind'],75.0,  20.0, 200.0 );

        // Sidebar widget: only two lengths are offered, so anything else
        // is pulled to the nearer one rather than rejected.
        if ( $sent( 'wgt_days' ) ) {
            $clean['wgt_days'] = intval( $input['wgt_days'] ) < 4 ? 3 : 5;
        }

        // Same idea for the width: clamped into 250–500 by the one function
        // the shortcode and the template also use, so the stored value can
        // never disagree with what gets rendered.
        if ( $sent( 'wgt_width' ) ) {
            $clean['wgt_width'] = NAWS_Widget_Data::normalise_width( $input['wgt_width'] );
        }

        // And for the colour scheme (since 1.9.11): three names, anything
        // else is light.
        if ( $sent( 'wgt_scheme' ) ) {
            $clean['wgt_scheme'] = NAWS_Widget_Data::normalise_scheme( $input['wgt_scheme'] );
        }

        // Sparklines in the widget (since 2.1.0): a hidden-zero checkbox.
        if ( $sent( 'wgt_sparklines' ) ) {
            $clean['wgt_sparklines'] = empty( $input['wgt_sparklines'] ) ? 0 : 1;
        }

        // Rain radar (since 2.1.3): a hidden-zero checkbox. Off means no
        // request to DWD, RainViewer or OpenStreetMap at all.
        if ( $sent( 'radar_enabled' ) ) {
            $clean['radar_enabled'] = empty( $input['radar_enabled'] ) ? 0 : 1;
        }
        // Radar source (since Bright Sky): anything unknown is automatic.
        if ( $sent( 'radar_source' ) ) {
            $clean['radar_source'] = is_string( $input['radar_source'] ) && in_array( $input['radar_source'], [ 'auto', 'brightsky', 'dwd', 'rainviewer' ], true ) ? $input['radar_source'] : 'auto';
        }

        // Auto-resolved location name is written by NAWS_Forecast, never by
        // a form, so it is carried over untouched.
        $clean['forecast_auto_name'] = $old_opts['forecast_auto_name'] ?? '';

        // If location or provider changed, flush forecast cache.
        // Both sides are read defensively: under merge semantics a key can
        // be absent from both the old options and this submission.
        if ( ( ( $clean['forecast_provider'] ?? 'open_meteo' ) !== ( $old_opts['forecast_provider'] ?? 'open_meteo' ) )
          || ( ( $clean['forecast_location'] ?? 'auto' )       !== ( $old_opts['forecast_location'] ?? 'auto' ) )
          || ( ( $clean['forecast_city']     ?? '' )           !== ( $old_opts['forecast_city'] ?? '' ) )
          || ( ( $clean['forecast_country']  ?? '' )           !== ( $old_opts['forecast_country'] ?? '' ) )
        ) {
            $clean['forecast_auto_name'] = ''; // reset auto name
            NAWS_Forecast::flush_cache();
        }

        return $clean;
    }

    /**
     * Float from user input, clamped to a band, falling back to a default.
     *
     * An empty field means "use the default", not "use zero" — so empty and
     * non-numeric input both fall back instead of clamping to the minimum.
     */
    private static function clamp_float( $value, float $default, float $min, float $max ): float {
        if ( $value === null || $value === '' || ! is_numeric( $value ) ) {
            return $default;
        }
        return max( $min, min( $max, (float) $value ) );
    }

    /**
     * Cache-busting version for an asset: its modification time, falling
     * back to the plugin version.
     *
     * NAWS_VERSION alone is not enough between releases. A stylesheet that
     * changes while the version number stays put keeps its URL, so the
     * browser serves the copy it already has — the change is on the server
     * and nowhere to be seen. Every release ships new files with new
     * timestamps, so this is at least as fresh as the version was.
     *
     * @param string $rel Path relative to the plugin directory.
     * @return string
     */
    private static function asset_version( string $rel ): string {
        return NAWS_Helpers::asset_version( $rel );
    }

    public function enqueue_assets( $hook ) {
        if ( strpos( $hook, 'naws-' ) === false ) return;

        wp_enqueue_style( 'naws-admin', NAWS_PLUGIN_URL . 'assets/css/admin.css', [], self::asset_version( 'assets/css/admin.css' ) );

        $js_deps = [ 'jquery' ];
        // Load WP Color Picker on appearance page
        if ( strpos( $hook, 'naws-appearance' ) !== false ) {
            wp_enqueue_style( 'wp-color-picker' );
            $js_deps[] = 'wp-color-picker';
        }

        // The shortcodes page previews the live weather icon and the
        // appearance page previews the sidebar widget; both need the
        // frontend stylesheet for keyframes and layout. The
        // 'naws-frontend' handle is registered on wp_enqueue_scripts and
        // does not exist in the admin, so the file gets its own handle.
        if ( strpos( $hook, 'naws-shortcodes' ) !== false || strpos( $hook, 'naws-appearance' ) !== false ) {
            wp_enqueue_style( 'naws-weather-icon', NAWS_PLUGIN_URL . 'assets/css/frontend.css', [], self::asset_version( 'assets/css/frontend.css' ) );
        }

        // The sparklines on the Appearance page — the Sparkline tab and the
        // widget preview — read their colours from the variables that the
        // frontend gets inline. The same method writes them here.
        if ( strpos( $hook, 'naws-appearance' ) !== false ) {
            wp_add_inline_style( 'naws-weather-icon', NAWS_Colors::sparkline_css() );
        }

        // The [naws_compare] builder on the Shortcodes page draws its preview
        // with the same script as the front end. The front-end handles are
        // registered on wp_enqueue_scripts and do not exist here.
        if ( strpos( $hook, 'naws-shortcodes' ) !== false ) {
            wp_register_script( 'naws-chartjs', NAWS_PLUGIN_URL . 'assets/vendor/chart.umd.min.js', [], '4.5.1', true );
            wp_register_script( 'naws-chartjs-adapter', NAWS_PLUGIN_URL . 'assets/vendor/chartjs-adapter-date-fns.bundle.min.js', [ 'naws-chartjs' ], '3.0.0', true );
            wp_enqueue_script( 'naws-compare-boot', NAWS_PLUGIN_URL . 'assets/js/compare-boot.js', [ 'naws-chartjs', 'naws-chartjs-adapter' ], self::asset_version( 'assets/js/compare-boot.js' ), true );
        }
        wp_enqueue_script( 'naws-admin', NAWS_PLUGIN_URL . 'assets/js/admin.js', $js_deps, self::asset_version( 'assets/js/admin.js' ), true );

        wp_localize_script( 'naws-admin', 'nawsAdmin', [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'naws_admin_nonce' ),
            'strings'  => [
                'radar_clear_confirm' => __( 'Delete all stored rain radar images and map tiles? They are fetched again the next time a page shows the radar.', 'xtx-integration-for-netatmo' ),
                'radar_cleared'       => __( 'Rain radar storage cleared.', 'xtx-integration-for-netatmo' ),
                'syncing'          => __( 'Syncing…', 'xtx-integration-for-netatmo' ),
                'sync_done'        => __( 'Sync complete!', 'xtx-integration-for-netatmo' ),
                'importing'        => __( 'Importing…', 'xtx-integration-for-netatmo' ),
                'import_done'      => __( 'Import chunk complete!', 'xtx-integration-for-netatmo' ),
                'error'            => __( 'Error occurred.', 'xtx-integration-for-netatmo' ),
                'inactive'         => __( 'Inactive', 'xtx-integration-for-netatmo' ),
                'toggle_error'     => __( 'Error toggling module. Please try again.', 'xtx-integration-for-netatmo' ),
                'name_saved'       => __( 'Saved', 'xtx-integration-for-netatmo' ),
                'name_error'       => __( 'Could not save the display name.', 'xtx-integration-for-netatmo' ),
                'request_failed'   => __( 'Request failed.', 'xtx-integration-for-netatmo' ),
                'cmp_sparse'       => __( 'patchy', 'xtx-integration-for-netatmo' ),
                'cmp_empty'        => __( 'no data', 'xtx-integration-for-netatmo' ),
                // The purge button and the secret toggle in admin.js (since 1.9.11;
                // the sentences used to be German literals in the script).
                'show'             => __( 'Show', 'xtx-integration-for-netatmo' ),
                'hide'             => __( 'Hide', 'xtx-integration-for-netatmo' ),
                'purge_min_days'   => __( 'Please enter at least 30 days.', 'xtx-integration-for-netatmo' ),
                /* translators: %d: number of days */
                'purge_confirm'    => __( 'Delete every reading older than %d days? This is permanent and cannot be undone. Afterwards [naws_table], [naws_chart], the wind rose and the REST readings endpoint can only reach back that far. History, heatmap, records and climate indices are not affected.', 'xtx-integration-for-netatmo' ),
                'retention_confirm' => __( 'Switch on automatic deletion? Once you save, raw readings older than the configured number of days will be deleted every night, permanently and beyond recovery. Afterwards [naws_table], [naws_chart], the wind rose and the REST readings endpoint can only reach back that far. History, heatmap, records and climate indices are not affected.', 'xtx-integration-for-netatmo' ),
                /* translators: %d: number of deleted readings */
                'purge_done'       => __( '%d readings deleted.', 'xtx-integration-for-netatmo' ),
                'sc_copy'          => _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ),
                'sc_copied'        => __( '✓ Copied', 'xtx-integration-for-netatmo' ),
                'daily_summary'    => __( 'Daily Summary', 'xtx-integration-for-netatmo' ),
                'ls_mod_deactivate'=> __( 'Deactivate module', 'xtx-integration-for-netatmo' ),
                'ls_mod_activate'  => __( 'Activate module', 'xtx-integration-for-netatmo' ),
                'ls_count_active'  => __( 'active', 'xtx-integration-for-netatmo' ),
                'ls_chart_disable' => __( 'Disable 24h chart', 'xtx-integration-for-netatmo' ),
                'ls_chart_enable'  => __( 'Enable 24h chart', 'xtx-integration-for-netatmo' ),
                'ls_saving'        => __( 'Saving…', 'xtx-integration-for-netatmo' ),
                'ls_saved'         => __( '✅ Saved!', 'xtx-integration-for-netatmo' ),
                'ls_error'         => __( '❌ Error.', 'xtx-integration-for-netatmo' ),
            ],
        ] );
    }

    // ----------------------------------------------------------------
    // OAuth Callback handler
    // ----------------------------------------------------------------
    public function handle_oauth_callback() {
        if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'naws-settings' ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth state used instead
        if ( ! isset( $_GET['code'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- origin proven by the OAuth state below, permission by current_user_can() beneath this line

        // Who may connect an account is a question the OAuth state cannot
        // answer. The state proves the request belongs to a flow started on
        // this site; it says nothing about who is following the redirect.
        // Netatmo returns the code to one fixed URL, so until now anyone
        // logged in who reached that URL stored credentials and triggered a
        // sync.
        //
        // This stands before the state is read, not after: a request without
        // the capability must not consume the pending authorization either,
        // or a subscriber could make every connection attempt fail.
        if ( ! current_user_can( 'manage_options' ) ) return;

        // Validate state token against stored option
        $state          = sanitize_text_field( wp_unslash( $_GET['state'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $expected_state = get_option( 'naws_oauth_state', '' );
        $state_time     = (int) get_option( 'naws_oauth_state_time', 0 );

        // Every part is required and none of it optional: a state came back,
        // one was stored, the two are the same, and the flow is younger than
        // ten minutes. A second way in used to sit below this - the value was
        // also accepted as wp_verify_nonce( $state, 'naws_oauth' ). Nothing in
        // the plugin ever created that nonce, so it was an acceptance path
        // without a producer, and it turned one plain condition into a
        // compound one whose failing branch still let the request through.
        $state_valid = ! empty( $state )
                    && ! empty( $expected_state )
                    && hash_equals( $expected_state, $state )
                    && ( time() - $state_time ) < 600;

        if ( ! $state_valid ) {
            add_settings_error( 'naws', 'naws_oauth_invalid',
                'Invalid OAuth state. Please try connecting again.' );
            return;
        }

        delete_option( 'naws_oauth_state' );
        delete_option( 'naws_oauth_state_time' );

        $api      = new NAWS_API();
        $redirect = admin_url( 'admin.php?page=naws-settings' );
        $result   = $api->exchange_code( sanitize_text_field( wp_unslash( $_GET['code']  ) ), $redirect ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the OAuth state was verified above and consumed; a nonce cannot ride along on Netatmo's redirect

        if ( is_wp_error( $result ) ) {
            add_settings_error( 'naws', 'naws_oauth_error', $result->get_error_message() );
        } else {
            // Clear re-auth flag - we now have fresh tokens
            delete_option( 'naws_auth_required' );
            delete_option( 'naws_oauth_debug' );
            $synced = $api->sync_current_data();
            if ( class_exists( 'NAWS_Cron' ) ) {
                // The errors counted so far belong to the old connection.
                NAWS_Cron::reset_polling_state();
                NAWS_Cron::note_direct_sync( ! is_wp_error( $synced ) );
            }
            add_settings_error( 'naws', 'naws_oauth_ok',
                'Successfully connected to Netatmo!', 'success' );
        }
    }

    public function handle_save_settings() {
        check_admin_referer( 'naws_save_settings' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        $input = isset( $_POST['naws_settings'] ) ? wp_unslash( $_POST['naws_settings'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in sanitize_settings()
        $announced = did_action( 'naws_settings_saved' );
        update_option( 'naws_settings', $this->sanitize_settings( $input ) );
        if ( did_action( 'naws_settings_saved' ) === $announced ) {
            // Nothing changed, so WordPress stored nothing. The action has
            // always fired on every save.
            $this->announce_settings_saved();
        }

        // sanitize_settings() reports a failed encrypt through
        // add_settings_error(), and that alone reaches nobody here: this form
        // posts to admin-post.php, not to options.php, so nothing writes the
        // transient the settings screen reads back, and admin_notices never
        // fires on this request. The redirect below would drop the message and
        // the target page would answer a discarded secret with "settings
        // saved". The state therefore travels as a query argument.
        $crypto_failed = false;
        foreach ( get_settings_errors( 'naws' ) as $naws_error ) {
            if ( in_array( $naws_error['code'], [ 'naws_crypto_failed', 'naws_crypto_failed_secret' ], true ) ) {
                $crypto_failed = true;
                break;
            }
        }

        // Did this request actually hand a credential to encrypt()? Only then
        // does "no error" mean an encrypt succeeded. The same action also
        // serves the appearance page's widget form, which carries no
        // credentials and may not clear a warning it knows nothing about.
        $encrypted_something = false;
        foreach ( [ 'client_id', 'client_secret' ] as $naws_field ) {
            if ( isset( $input[ $naws_field ] ) && is_string( $input[ $naws_field ] ) && $input[ $naws_field ] !== '' ) {
                $encrypted_something = true;
            }
        }

        // A failed token write leaves a red notice behind that is cleared on
        // the next successful write. Encrypting the credentials is such a
        // write, so the notice does not outlive the condition it describes.
        if ( $encrypted_something && ! $crypto_failed ) {
            delete_option( 'naws_crypto_write_failed' );
        }

        // naws_save_settings is now posted from two different admin pages
        // (the settings page and the appearance page's widget form), so a
        // fixed redirect target sends the appearance-page save to the wrong
        // screen. wp_nonce_field() already emits the standard referer hidden
        // field, so wp_get_referer() recovers the page the form actually
        // lives on; it falls back to the settings page if the referer is
        // missing or fails WordPress's validation. Both pages' success
        // notices key off `updated`, so it is re-added explicitly instead of
        // assuming the referer URL still carries it.
        $redirect_to = wp_get_referer() ?: admin_url( 'admin.php?page=naws-settings' );
        // Back to the settings tab that was open. Only the
        // settings page posts the field; the appearance page's widget form
        // does not, and its redirect stays as it was.
        $naws_tab_post = [];
        if ( isset( $_POST['naws_settings_tab'] ) ) {
            $naws_tab_post['naws_settings_tab'] = is_string( $_POST['naws_settings_tab'] ) ? sanitize_key( wp_unslash( $_POST['naws_settings_tab'] ) ) : '';
        }
        $redirect_to = self::settings_redirect_url( $redirect_to, $naws_tab_post );

        if ( $crypto_failed ) {
            // The referer is the page a previous save already redirected to,
            // so it can still carry `updated` from then. Dropping it keeps the
            // green notice from standing next to the red one.
            $redirect_to = remove_query_arg( 'updated', $redirect_to );
            wp_safe_redirect( add_query_arg( 'naws_crypto_failed', '1', $redirect_to ) );
            exit;
        }

        wp_safe_redirect( add_query_arg( 'updated', '1', $redirect_to ) );
        exit;
    }

    public function handle_manual_sync() {
        check_admin_referer( 'naws_manual_sync' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        $api    = new NAWS_API();
        $result = $api->sync_current_data();

        // Always reschedule cron after manual sync so it doesn't stay stuck
        NAWS_Cron::note_direct_sync( ! is_wp_error( $result ) );

        // Log to cron log so manual syncs are visible too, as the AJAX
        // button in NAWS_Ajax::sync_now() does.
        $log = get_option( 'naws_cron_log', [] );
        if ( is_wp_error( $result ) ) {
            $entry = [ 'time' => time(), 'status' => 'error', 'message' => 'Manual sync: ' . $result->get_error_message() ];
        } else {
            $expiry = (int) get_option( 'naws_token_expiry', 0 );
            $entry  = [ 'time' => time(), 'status' => 'ok', 'message' => sprintf(
                'Manual sync OK – %d readings saved. Token valid until %s.',
                intval( $result ),
                $expiry ? wp_date( 'H:i', $expiry ) : '?'
            ) ];
        }
        array_unshift( $log, $entry );
        update_option( 'naws_cron_log', array_slice( $log, 0, 150 ) );

        $msg = is_wp_error( $result ) ? '&error=' . rawurlencode( $result->get_error_message() ) : '&synced=1';
        wp_safe_redirect( wp_nonce_url( admin_url( 'admin.php?page=naws-dashboard' . $msg ), 'naws_notice' ) );
        exit;
    }

    public function handle_import_historical() {
        check_admin_referer( 'naws_import_historical' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        wp_safe_redirect( admin_url( 'admin.php?page=naws-import&started=1' ) );
        exit;
    }

    public function handle_disconnect() {
        check_admin_referer( 'naws_disconnect' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        delete_option( 'naws_access_token' );
        delete_option( 'naws_refresh_token' );
        delete_option( 'naws_token_expiry' );
        delete_option( 'naws_oauth_debug' );

        wp_safe_redirect( admin_url( 'admin.php?page=naws-settings&disconnected=1' ) );
        exit;
    }

    public function admin_notices() {
        settings_errors( 'naws' );

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $notice = class_exists( 'NAWS_Import_Job' ) ? self::import_notice( NAWS_Import_Job::get() ) : null;
        if ( $notice ) {
            $link = $notice['dismissible']
                ? wp_nonce_url( admin_url( 'admin-post.php?action=naws_import_notice_seen' ), 'naws_import_notice_seen' )
                : admin_url( 'admin.php?page=naws-import' );
            $label = $notice['dismissible']
                ? __( 'Hide this notice', 'xtx-integration-for-netatmo' )
                : __( 'Open the import page', 'xtx-integration-for-netatmo' );
            printf(
                '<div class="notice notice-%1$s naws-import-notice"><p>%2$s <a href="%3$s">%4$s</a></p></div>',
                esc_attr( $notice['type'] ),
                esc_html( $notice['text'] ),
                esc_url( $link ),
                esc_html( $label )
            );
        }
        $radar = class_exists( 'NAWS_Radar' )
            ? self::radar_notice( NAWS_Radar::enabled(), (bool) get_user_meta( get_current_user_id(), 'naws_radar_brightsky_seen', true ), self::uses_brightsky() )
            : null;
        if ( $radar ) {
            printf(
                '<div class="notice notice-%1$s naws-radar-notice"><p>%2$s <a href="%3$s">%4$s</a> &middot; <a href="%5$s">%6$s</a></p></div>',
                esc_attr( $radar['type'] ),
                esc_html( $radar['text'] ),
                esc_url( admin_url( 'admin.php?page=naws-settings#naws-radar-settings' ) ),
                esc_html__( 'Radar settings', 'xtx-integration-for-netatmo' ),
                esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=naws_radar_notice_seen' ), 'naws_radar_notice_seen' ) ),
                esc_html__( 'Hide this notice', 'xtx-integration-for-netatmo' )
            );
        }
    }

    /** True if any stored radar set takes its data from Bright Sky. */
    private static function uses_brightsky(): bool {
        foreach ( NAWS_Radar_Store::sets() as $set ) {
            if ( is_array( $set ) && 'brightsky' === ( $set['source'] ?? '' ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Tabs of the settings page below the API connection, in display order.
     * The labels are the panel headings, so they need no new translation.
     *
     * @return array<string,string> tab id => label
     */
    public static function settings_tabs(): array {
        return [
            'station'   => __( 'Language & station', 'xtx-integration-for-netatmo' ),
            'operation' => __( 'Operation', 'xtx-integration-for-netatmo' ),
            'retention' => __( 'Data Retention', 'xtx-integration-for-netatmo' ),
            'units'     => __( 'Units', 'xtx-integration-for-netatmo' ),
            'forecast'  => __( 'Weather Forecast', 'xtx-integration-for-netatmo' ),
            'icon'      => __( 'Weather icon', 'xtx-integration-for-netatmo' ),
            'radar'     => __( 'Rain radar', 'xtx-integration-for-netatmo' ),
        ];
    }

    /**
     * A settings tab id, or the first tab for anything that is not one.
     *
     * @param mixed $id Requested tab, unchecked.
     */
    public static function settings_tab( $id ): string {
        return is_string( $id ) && array_key_exists( $id, self::settings_tabs() ) ? $id : 'station';
    }

    /**
     * Redirect target after saving: adds the open tab when the settings
     * page sent one, and leaves every other form's target unchanged.
     *
     * @param string $base Target URL without the tab.
     * @param array  $post Posted fields (only naws_settings_tab is read).
     */
    public static function settings_redirect_url( string $base, array $post ): string {
        if ( ! array_key_exists( 'naws_settings_tab', $post ) ) {
            return $base;
        }
        $base = (string) preg_replace( '/([?&])tab=[^&#]*(&|$)/', '$1', $base );
        $base = rtrim( $base, '?&' );
        return $base . ( false === strpos( $base, '?' ) ? '?' : '&' ) . 'tab=' . self::settings_tab( $post['naws_settings_tab'] );
    }

    /**
     * One-time notice that the rain radar now fetches through Bright Sky.
     * Pure: shown while the radar is on, Bright Sky is in use and the user
     * has not hidden it.
     *
     * @return array|null [ type => info, text, dismissible ]
     */
    public static function radar_notice( bool $radar_on, bool $seen, bool $uses_brightsky ): ?array {
        if ( ! $radar_on || $seen || ! $uses_brightsky ) {
            return null;
        }
        return [
            'type'        => 'info',
            'text'        => __( 'The rain radar now fetches its data through Bright Sky (api.brightsky.dev), a free service that passes on data of the Deutscher Wetterdienst. Please check your privacy policy.', 'xtx-integration-for-netatmo' ),
            'dismissible' => true,
        ];
    }

    /** "Hide this notice" link of the Bright Sky notice: remembered per user. */
    public function handle_radar_notice_seen() {
        check_admin_referer( 'naws_radar_notice_seen' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
        update_user_meta( get_current_user_id(), 'naws_radar_brightsky_seen', 1 );
        wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=naws-settings' ) );
        exit;
    }

    /**
     * The import notice shown on every admin screen, or null. Pure.
     *
     * A halted import stays visible until it is resumed or cancelled; a
     * finished one is announced once and can be hidden.
     *
     * @return array|null [ type => warning|success, text, dismissible ]
     */
    public static function import_notice( ?array $job ): ?array {
        $status = $job['status'] ?? '';
        if ( 'halted' === $status ) {
            return [
                'type'        => 'warning',
                /* translators: %s: what stopped, with module name and date. */
                'text'        => sprintf( __( 'Netatmo history import stopped: %s', 'xtx-integration-for-netatmo' ), (string) ( $job['message'] ?? '' ) ),
                'dismissible' => false,
            ];
        }
        if ( 'done' === $status && empty( $job['notice_seen'] ) ) {
            return [
                'type'        => 'success',
                /* translators: %d: number of days saved. */
                'text'        => sprintf( __( 'Netatmo history import finished: %d days saved.', 'xtx-integration-for-netatmo' ), (int) ( $job['inserted'] ?? 0 ) ),
                'dismissible' => true,
            ];
        }
        return null;
    }

    /** "Hide this notice" link of the finished-import notice. */
    public function handle_import_notice_seen() {
        check_admin_referer( 'naws_import_notice_seen' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
        NAWS_Import_Job::mark_notice_seen();
        wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=naws-import' ) );
        exit;
    }

    /**
     * Server cron commands for this site. Pure.
     *
     * @return array [ curl, wget, url ]
     */
    public static function cron_commands( string $site_url ): array {
        $url = trailingslashit( $site_url ) . 'wp-cron.php?doing_wp_cron';
        return [
            // Quoted: an unquoted ? is a glob character in some shells.
            'curl' => 'curl -s "' . $url . '" >/dev/null 2>&1',
            'wget' => 'wget -q -O /dev/null "' . $url . '"',
            'url'  => $url,
        ];
    }

    // ----------------------------------------------------------------
    // Admin Pages
    // ----------------------------------------------------------------

    public function page_dashboard() {
        $modules       = NAWS_Database::get_modules();
        $latest        = NAWS_Database::get_latest_readings();
        $total         = NAWS_Database::count_readings();
        $last_sync     = get_option( 'naws_last_sync', 0 );
        $last_error    = get_option( 'naws_last_sync_error', '' );
        $next_run      = NAWS_Cron::get_next_run();
        $options       = get_option( 'naws_settings', [] );

        // Organize latest readings by module
        $readings_by_module = [];
        foreach ( $latest as $r ) {
            $readings_by_module[ $r['module_id'] ][ $r['parameter'] ] = $r['value'];
        }

        include NAWS_PLUGIN_DIR . 'admin/views/dashboard.php';
    }

    public function page_settings() {
        $options      = get_option( 'naws_settings', [] );
        // Transparent decrypt if values were encrypted by an older version
        foreach ( [ 'client_id', 'client_secret' ] as $k ) {
            if ( isset( $options[ $k ] ) && NAWS_Crypto::is_encrypted( $options[ $k ] ) ) {
                $options[ $k ] = NAWS_Crypto::decrypt( $options[ $k ] );
            }
        }
        $is_connected = NAWS_Crypto::get_option( 'naws_access_token' ) !== ''
                     && NAWS_Crypto::get_option( 'naws_refresh_token' ) !== '';
        $redirect_uri = admin_url( 'admin.php?page=naws-settings' );
        $api          = new NAWS_API();
        // Don't regenerate auth URL during OAuth callback (would overwrite state)
        $auth_url     = isset( $_GET['code'] ) ? '' : $api->get_auth_url( $redirect_uri ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        include NAWS_PLUGIN_DIR . 'admin/views/settings.php';
    }

    public function page_import() {
        $modules     = NAWS_Database::get_modules( true ); // active only for import
        $range       = NAWS_Database::get_data_range();
        $daily_range = NAWS_Database::get_daily_data_range();
        include NAWS_PLUGIN_DIR . 'admin/views/import.php';
    }

    public function page_modules() {
        $modules = NAWS_Database::get_modules();
        include NAWS_PLUGIN_DIR . 'admin/views/modules.php';
    }

    public function page_notifications() {
        $settings    = NAWS_Notifications::get_settings();
        $catalog     = NAWS_Notify_Rules::catalog();
        $units       = NAWS_Notifications::units();
        $log         = NAWS_Notifications::get_log();
        $admin_email = (string) get_option( 'admin_email', '' );
        include NAWS_PLUGIN_DIR . 'admin/views/notifications.php';
    }

    public function handle_save_notifications() {
        check_admin_referer( 'naws_save_notifications' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        // The recipients are a textarea: sanitize_text_field() would strip
        // the line breaks and merge the addresses into one. The rules are
        // scalar fields and go through map_deep(). Both sanitized right
        // here, where the scanner looks for it.
        $recipients = isset( $_POST['naws_notifications']['recipients'] )
            ? sanitize_textarea_field( wp_unslash( $_POST['naws_notifications']['recipients'] ) )
            : '';
        $rules = isset( $_POST['naws_notifications']['rules'] ) && is_array( $_POST['naws_notifications']['rules'] )
            ? map_deep( wp_unslash( $_POST['naws_notifications']['rules'] ), 'sanitize_text_field' )
            : [];
        $enabled = isset( $_POST['naws_notifications']['enabled'] )
            && '1' === sanitize_text_field( wp_unslash( $_POST['naws_notifications']['enabled'] ) );

        $clean   = NAWS_Notifications::from_form( $recipients, $rules, NAWS_Notifications::units(), $enabled );
        $dropped = count( NAWS_Notifications::split_recipients( $recipients ) ) - count( $clean['recipients'] );
        update_option( NAWS_Notifications::OPTION_KEY, $clean );

        // add_query_arg(), not wp_nonce_url(): the latter escapes for HTML
        // and would put &amp; into a Location header.
        $url = add_query_arg( [
            'page'     => 'naws-notifications',
            'updated'  => 1,
            'dropped'  => $dropped > 0 ? (int) $dropped : false,
            '_wpnonce' => wp_create_nonce( 'naws_notifications_notice' ),
        ], admin_url( 'admin.php' ) );
        wp_safe_redirect( $url );
        exit;
    }

    public function handle_test_notification() {
        check_admin_referer( 'naws_test_notification' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        // A third-party wp_mail() (SMTP plugins) may throw on a bad configuration;
        // the button exists to reveal exactly that, not to white-screen wp-admin.
        try {
            $sent = NAWS_Notifications::send_test();
        } catch ( \Throwable $e ) {
            NAWS_Logger::error( 'notify', 'Test mail failed: ' . $e->getMessage() );
            $sent = false;
        }
        $url  = add_query_arg( [
            'page'     => 'naws-notifications',
            'test'     => $sent ? 1 : 0,
            '_wpnonce' => wp_create_nonce( 'naws_notifications_notice' ),
        ], admin_url( 'admin.php' ) );
        wp_safe_redirect( $url );
        exit;
    }

    public function page_cron_log() {
        $log            = get_option( 'naws_cron_log', [] );
        $next_run       = NAWS_Cron::get_next_run();
        // Errors and warnings only: info lines (up to 2.2.1 one per sync,
        // "All NAWS caches flushed.") would bury the errors on the page and
        // in the report.
        $error_log      = array_values( array_filter(
            NAWS_Logger::get_log( null, NAWS_Logger::MAX_ENTRIES ),
            function ( $entry ) { return in_array( $entry['level'] ?? '', [ NAWS_Logger::LEVEL_ERROR, NAWS_Logger::LEVEL_WARNING ], true ); }
        ) );
        $support_report = $this->support_report( $error_log, is_array( $log ) ? $log : [] );
        include NAWS_PLUGIN_DIR . 'admin/views/cron-log.php';
    }

    /**
     * Plain-text report for support requests: environment, tables, cron
     * state, then the newest error-log and cron-log entries. Users paste it
     * into a support request; it carries no credentials (the logger strips
     * them before storing, and no option holding one is read here).
     *
     * @param  array $error_log  NAWS_Logger entries, newest first.
     * @param  array $cron_log   naws_cron_log entries, newest first.
     * @return string
     */
    private function support_report( array $error_log, array $cron_log ) {
        global $wpdb;

        $tables = [];
        foreach ( [ NAWS_TABLE_MODULES, NAWS_TABLE_READINGS, NAWS_TABLE_DAILY ] as $name ) {
            $table  = $wpdb->prefix . $name;
            $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check, no caching applicable
            $tables[] = $table . ': ' . ( $exists ? 'ok' : 'MISSING' );
        }

        $fmt   = function ( $ts ) { return $ts ? wp_date( 'Y-m-d H:i:s', (int) $ts ) : '-'; };
        $state = NAWS_Cron::get_polling_state();
        $lines = [
            '== XTX Netatmo support report ' . $fmt( time() ) . ' ==',
            'Plugin: ' . NAWS_VERSION . ' | DB schema: ' . get_option( 'naws_db_version', '-' ) . ' (expected ' . NAWS_DB_VERSION . ')',
            'WordPress: ' . get_bloginfo( 'version' ) . ' | PHP: ' . PHP_VERSION . ' | Database: ' . $wpdb->db_server_info(),
            'Timezone: ' . wp_timezone_string(),
            'Tables: ' . implode( ', ', $tables ),
            'Cron: next fetch ' . $fmt( NAWS_Cron::get_next_run() )
                . ' | last sync ' . $fmt( get_option( 'naws_last_sync', 0 ) )
                . ' | interval ' . intval( NAWS_Cron::base_interval() / MINUTE_IN_SECONDS ) . ' min'
                . ' | consecutive errors ' . (int) $state['consecutive_errors'],
            'WP-Cron: DISABLE_WP_CRON ' . ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'yes' : 'no' )
                . ' | ALTERNATE_WP_CRON ' . ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ? 'yes' : 'no' )
                . ' | object cache ' . ( wp_using_ext_object_cache() ? 'external' : 'none' ),
            'Last sync error: ' . ( get_option( 'naws_last_sync_error', '' ) ?: '-' ),
            '',
            '== Error log (newest first) ==',
        ];

        foreach ( array_slice( $error_log, 0, 50 ) as $e ) {
            $lines[] = $fmt( $e['time'] ?? 0 ) . ' ' . strtoupper( $e['level'] ?? '' ) . ' [' . ( $e['context'] ?? '' ) . '] ' . ( $e['message'] ?? '' )
                . ( ! empty( $e['data'] ) ? ' ' . wp_json_encode( $e['data'] ) : '' );
        }
        if ( empty( $error_log ) ) $lines[] = '-';

        $lines[] = '';
        $lines[] = '== Cron log (newest first) ==';
        foreach ( array_slice( $cron_log, 0, 30 ) as $c ) {
            $lines[] = $fmt( $c['time'] ?? 0 ) . ' ' . ( $c['status'] ?? '' ) . ' ' . ( $c['message'] ?? '' );
        }
        if ( empty( $cron_log ) ) $lines[] = '-';

        return implode( "\n", $lines );
    }

    public function handle_clear_error_log() {
        check_admin_referer( 'naws_clear_error_log' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        NAWS_Logger::clear();

        wp_safe_redirect( admin_url( 'admin.php?page=naws-cron-log#naws-error-log' ) );
        exit;
    }

    public function page_live_settings() {
        include NAWS_PLUGIN_DIR . 'admin/views/live-settings.php';
    }

    public function page_shortcodes() {
        $modules = NAWS_Database::get_modules();
        include NAWS_PLUGIN_DIR . 'admin/views/shortcodes.php';
    }

    public function page_rest_api() {
        include NAWS_PLUGIN_DIR . 'admin/views/rest-api-docs.php';
    }

    public function page_appearance() {
        $colors   = NAWS_Colors::get_all();
        $defaults = NAWS_Colors::get_defaults();
        $groups   = NAWS_Colors::get_groups();
        include NAWS_PLUGIN_DIR . 'admin/views/appearance.php';
    }

    public function handle_save_appearance() {
        check_admin_referer( 'naws_save_appearance' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        // Sanitize the superglobal directly rather than through an intermediate
        // $raw variable. Neither PHPCS nor the plugin review scanner tracks
        // sanitization across an assignment, so the indirect form gets flagged
        // as unsanitized input even though it is not.
        $input = isset( $_POST['naws_appearance'] ) && is_array( $_POST['naws_appearance'] )
            ? map_deep( wp_unslash( $_POST['naws_appearance'] ), 'sanitize_text_field' )
            : [];
        update_option( NAWS_Colors::OPTION_KEY, NAWS_Colors::sanitize( $input ) );
        NAWS_Colors::flush_cache();

        // Back to the tab that was open (since 2.1.0). The tab switcher keeps
        // the field current; anything that is not a tab id becomes the first.
        $tab = NAWS_Colors::appearance_tab( isset( $_POST['naws_tab'] ) ? sanitize_key( wp_unslash( $_POST['naws_tab'] ) ) : '' );

        wp_safe_redirect( admin_url( 'admin.php?page=naws-appearance&updated=1&tab=' . $tab ) );
        exit;
    }

    public function handle_reset_appearance() {
        check_admin_referer( 'naws_reset_appearance' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        delete_option( NAWS_Colors::OPTION_KEY );
        NAWS_Colors::flush_cache();

        wp_safe_redirect( admin_url( 'admin.php?page=naws-appearance&reset=1' ) );
        exit;
    }

    public function page_export() {
        $daily_count = NAWS_Database::count_daily_summaries();
        $daily_range = NAWS_Database::get_daily_data_range();
        $modules     = NAWS_Database::get_modules();
        include NAWS_PLUGIN_DIR . 'admin/views/export.php';
    }

    // ----------------------------------------------------------------
    // Export / Import Handlers
    // ----------------------------------------------------------------

    public function handle_export_weather() {
        check_admin_referer( 'naws_export_weather' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        NAWS_Export::export_weather_data();
        // export_weather_data() calls exit, so nothing runs after this
    }

    public function handle_export_full() {
        check_admin_referer( 'naws_export_full' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        NAWS_Export::export_full_backup();
        // export_full_backup() calls exit, so nothing runs after this
    }

    public function handle_import_upload() {
        check_admin_referer( 'naws_import_file' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );

        $redirect_url = admin_url( 'admin.php?page=naws-export' );
        $nonce_url    = function( $url ) { return wp_nonce_url( $url, 'naws_notice' ); };

        // Validate file upload
        if ( empty( $_FILES['naws_import_file'] ) || ( $_FILES['naws_import_file']['error'] ?? -1 ) !== UPLOAD_ERR_OK ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- error code is integer, not user-controlled string
            wp_safe_redirect( $nonce_url( $redirect_url . '&import_error=' . rawurlencode( __( 'Invalid file. Please select a valid NAWS export file (.json).', 'xtx-integration-for-netatmo' ) ) ) );
            exit;
        }

        // The entry is handed to wp_handle_upload() below - the WordPress API
        // for this - which performs the real validation (upload error, MIME
        // type, move_uploaded_file). It needs the array intact, so the array
        // itself cannot be passed through a sanitizer. Every field read
        // directly in this method is sanitized at its point of use.
        $file      = $_FILES['naws_import_file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see comment above; $_FILES is not slashed
        $safe_name = sanitize_file_name( $file['name'] ?? '' );

        // Check extension
        $ext = strtolower( pathinfo( $safe_name, PATHINFO_EXTENSION ) );
        if ( 'json' !== $ext ) {
            wp_safe_redirect( $nonce_url( $redirect_url . '&import_error=' . rawurlencode( __( 'Invalid file. Please select a valid NAWS export file (.json).', 'xtx-integration-for-netatmo' ) ) ) );
            exit;
        }

        // Check file size (max 100 MB)
        if ( intval( $file['size'] ?? 0 ) > 100 * MB_IN_BYTES ) {
            wp_safe_redirect( $nonce_url( $redirect_url . '&import_error=' . rawurlencode( __( 'File too large. Maximum size: 100 MB.', 'xtx-integration-for-netatmo' ) ) ) );
            exit;
        }

        // Move to safe location in uploads dir via wp_handle_upload()
        $overrides = [
            'test_form' => false,
            'test_type' => false,
            'mimes'     => [ 'json' => 'application/json' ],
            'unique_filename_callback' => [ 'NAWS_Export', 'upload_filename' ],
        ];
        $uploaded = wp_handle_upload( $file, $overrides );
        if ( isset( $uploaded['error'] ) ) {
            wp_safe_redirect( $nonce_url( $redirect_url . '&import_error=' . rawurlencode( 'Could not save uploaded file.' ) ) );
            exit;
        }
        $temp_path = $uploaded['file'];
        NAWS_Export::plan_cleanup( $temp_path );

        // Validate JSON structure
        $validation = NAWS_Export::validate_import_file( $temp_path );
        if ( ! $validation['valid'] ) {
            NAWS_Export::delete_upload( $temp_path );
            wp_safe_redirect( $nonce_url( $redirect_url . '&import_error=' . rawurlencode( $validation['error'] ) ) );
            exit;
        }

        // Store temp path and meta for chunked AJAX processing
        $meta = $validation['meta'];
        $overwrite = ! empty( $_POST['naws_overwrite_settings'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $meta['overwrite_settings'] = $overwrite;

        NAWS_Export::store_upload( $temp_path, $meta );

        NAWS_Logger::info( 'export', 'Import file uploaded', [
            'type'      => $meta['export_type'],
            'row_count' => $meta['row_count'] ?? 0,
            'size'      => intval( $file['size'] ?? 0 ),
        ] );

        wp_safe_redirect( $redirect_url . '&import_ready=1' );
        exit;
    }

}
