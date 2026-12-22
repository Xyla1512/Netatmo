<?php
/**
 * Runs when the plugin is deleted in WordPress (not on deactivation).
 *
 * Removes only what the rain radar stored: its folder in uploads and its
 * options. Weather data and every other setting stay, as before 2.1.3 -
 * deleting them is a decision the plugin does not make for the user.
 *
 * @package NAWS
 * @since   2.1.3
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wp_filesystem;
require_once ABSPATH . 'wp-admin/includes/file.php';
$naws_uploads = wp_upload_dir( null, false );
$naws_dir     = untrailingslashit( $naws_uploads['basedir'] ) . '/naws-radar';
if ( WP_Filesystem() && $wp_filesystem ) {
    $wp_filesystem->delete( $naws_dir, true );
} else {
    // No usable filesystem method (e.g. FTP credentials required): the
    // folder is ours inside uploads, so the direct method is safe here.
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
    $naws_direct = new WP_Filesystem_Direct( null );
    $naws_direct->delete( $naws_dir, true );
}
delete_option( 'naws_radar_sets' );
delete_metadata( 'user', 0, 'naws_radar_brightsky_seen', '', true );
foreach ( [ 'brightsky', 'dwd', 'rainviewer', 'osm' ] as $naws_source ) {
    delete_transient( 'naws_radar_backoff_' . $naws_source );
    delete_transient( 'naws_radar_fails_' . $naws_source );
}
wp_unschedule_hook( 'naws_radar_refresh' );

// Bookkeeping of the Netatmo request counter and the token renewal lock:
// worthless without the plugin.
delete_option( 'naws_api_calls' );
delete_option( 'naws_token_lock' );

// Background history import: the job, its lock and the cron heartbeat.
delete_option( 'naws_import_job' );
delete_option( 'naws_station_timezones' );
delete_option( 'naws_import_lock' );
delete_option( 'naws_last_cron_tick' );
wp_unschedule_hook( 'naws_import_step' );

// Retry bookkeeping of the daily summary, and the clean-up of import uploads.
// Uploads are deleted on deactivation; this is for a silent one, which skips
// that hook. Only files with our own random name.
delete_option( 'naws_daily_retry' );
foreach ( (array) _get_cron_array() as $naws_hooks ) {
    foreach ( (array) ( $naws_hooks['naws_delete_import_file'] ?? [] ) as $naws_event ) {
        $naws_file = $naws_event['args'][0] ?? '';
        if ( is_string( $naws_file ) && preg_match( '/^naws-import-[a-f0-9]{32}\.json$/', wp_basename( $naws_file ) ) && file_exists( $naws_file ) ) {
            wp_delete_file( $naws_file );
        }
    }
}
wp_unschedule_hook( 'naws_delete_import_file' );
wp_unschedule_hook( 'naws_add_index' );
