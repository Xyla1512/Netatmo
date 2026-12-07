<?php
/**
 * Help: "Set up a cron job at your host" (collapsible).
 *
 * Used on the import page, in the settings next to the fetch interval and in
 * the cron log. Set $naws_cron_help_context (import|settings|cron-log) before
 * including; it only changes the element id.
 *
 * @package NAWS
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$naws_cron_ctx   = isset( $naws_cron_help_context ) ? (string) $naws_cron_help_context : 'settings';
$naws_cron_cmds  = NAWS_Admin::cron_commands( site_url() );
$naws_cron_tick  = (int) get_option( NAWS_Cron::OPT_CRON_TICK, 0 );
$naws_cron_now   = time();
$naws_cron_state = NAWS_Cron::cron_status( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON, $naws_cron_tick, $naws_cron_now, NAWS_Cron::tick_freshness( NAWS_Cron::effective_interval() ) );

if ( 'real_ok' === $naws_cron_state ) {
    $naws_cron_icon = 'dashicons-yes-alt';
    /* translators: %s: time since the last cron run, e.g. "3 mins". */
    $naws_cron_text = sprintf( __( 'Real cron job detected – last run %s ago.', 'xtx-integration-for-netatmo' ), human_time_diff( $naws_cron_tick, $naws_cron_now ) );
} elseif ( 'real_stalled' === $naws_cron_state ) {
    $naws_cron_icon = 'dashicons-warning';
    $naws_cron_text = $naws_cron_tick > 0
        /* translators: %s: time since the last cron run, e.g. "40 mins". */
        ? sprintf( __( 'DISABLE_WP_CRON is set, but no cron call has arrived for %s – check the cron job at your host.', 'xtx-integration-for-netatmo' ), human_time_diff( $naws_cron_tick, $naws_cron_now ) )
        : __( 'DISABLE_WP_CRON is set, but no cron call has arrived yet – check the cron job at your host.', 'xtx-integration-for-netatmo' );
} else {
    $naws_cron_icon = 'dashicons-info';
    $naws_cron_text = __( 'No server cron job yet – WP-Cron runs when visitors open the site.', 'xtx-integration-for-netatmo' );
}

$naws_cron_rows = [
    [ __( 'As a command:', 'xtx-integration-for-netatmo' ), $naws_cron_cmds['curl'] ],
    [ __( 'Or, if curl is missing:', 'xtx-integration-for-netatmo' ), $naws_cron_cmds['wget'] ],
    [ __( 'If your host only asks for an address:', 'xtx-integration-for-netatmo' ), $naws_cron_cmds['url'] ],
];
?>
<details class="naws-cron-help" id="naws-cron-help-<?php echo esc_attr( $naws_cron_ctx ); ?>">
    <summary><?php esc_html_e( 'Set up a cron job at your host (recommended)', 'xtx-integration-for-netatmo' ); ?></summary>

    <p class="naws-cron-state naws-cron-state-<?php echo esc_attr( $naws_cron_state ); ?>">
        <span class="dashicons <?php echo esc_attr( $naws_cron_icon ); ?>" aria-hidden="true"></span>
        <?php echo esc_html( $naws_cron_text ); ?>
    </p>

    <h4><?php esc_html_e( 'Why?', 'xtx-integration-for-netatmo' ); ?></h4>
    <p><?php esc_html_e( 'WordPress has no clock. Scheduled tasks – fetching the readings, the daily summary, the history import – only run when someone opens the site. On a quiet site this leaves gaps. A cron job at your host calls WordPress at regular intervals. This is recommended for every site that uses this plugin, not only for the import.', 'xtx-integration-for-netatmo' ); ?></p>

    <h4><?php esc_html_e( 'Step 1: switch off the visitor trigger', 'xtx-integration-for-netatmo' ); ?></h4>
    <p><?php echo wp_kses_post( __( 'Add this line to <code>wp-config.php</code>, above the line “That’s all, stop editing!”:', 'xtx-integration-for-netatmo' ) ); ?></p>
    <p class="naws-cron-cmd"><code>define( 'DISABLE_WP_CRON', true );</code>
        <button type="button" class="button naws-cron-copy" data-copy="<?php echo esc_attr( "define( 'DISABLE_WP_CRON', true );" ); ?>"><?php esc_html_e( 'Copy', 'xtx-integration-for-netatmo' ); ?></button></p>
    <p class="naws-cron-warn"><strong><?php esc_html_e( 'Set up step 2 first.', 'xtx-integration-for-netatmo' ); ?></strong>
        <?php esc_html_e( 'Without the cron job at your host, no scheduled task runs at all once this line is in place.', 'xtx-integration-for-netatmo' ); ?></p>

    <h4><?php esc_html_e( 'Step 2: create a cron job every 5 minutes', 'xtx-integration-for-netatmo' ); ?></h4>
    <?php foreach ( $naws_cron_rows as $naws_cron_row ) : ?>
        <p class="naws-cron-label"><?php echo esc_html( $naws_cron_row[0] ); ?></p>
        <p class="naws-cron-cmd"><code><?php echo esc_html( $naws_cron_row[1] ); ?></code>
            <button type="button" class="button naws-cron-copy" data-copy="<?php echo esc_attr( $naws_cron_row[1] ); ?>"><?php esc_html_e( 'Copy', 'xtx-integration-for-netatmo' ); ?></button></p>
    <?php endforeach; ?>

    <h4><?php esc_html_e( 'Where do I find this?', 'xtx-integration-for-netatmo' ); ?></h4>
    <p><?php esc_html_e( 'In your host’s customer area, usually under “Cron Jobs”, “Scheduled Tasks” or “Timed Tasks”: in cPanel under “Cron Jobs”, in Plesk under “Scheduled Tasks”. If your host offers no cron jobs, an external cron service can call the address above every 5 minutes.', 'xtx-integration-for-netatmo' ); ?></p>
</details>
