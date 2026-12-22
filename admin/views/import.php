<?php
if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$naws_import_state = NAWS_Import_Job::status_for_ui();
?>
<div class="wrap naws-admin-wrap">
<h1 class="naws-admin-page-title">
    <span class="naws-title-icon">📥</span>
    <?php esc_html_e( 'Import Historical Data', 'xtx-integration-for-netatmo' ); ?>
</h1>

<div class="naws-admin-two-col">

<!-- ── LEFT ───────────────────────────────────────────────────── -->
<div>
  <div class="naws-admin-panel">
    <div class="naws-panel-header">
        <h2><?php esc_html_e( 'Import Configuration', 'xtx-integration-for-netatmo' ); ?></h2>
    </div>

    <div class="naws-panel-body" style="padding-bottom:0"><div class="naws-info-box naws-info-box-info naws-import-how" style="margin:0;">
        <strong><?php esc_html_e( 'How the import works', 'xtx-integration-for-netatmo' ); ?></strong>
        <p><?php esc_html_e( 'The import runs in the background and fetches one piece about every 3 minutes, so that your Netatmo limit (100 calls per hour from March 2027) stays free for the regular readings. You can close this page; the import goes on.', 'xtx-integration-for-netatmo' ); ?></p>
        <p id="naws-import-estimate" class="naws-import-estimate"></p>
        <p><?php esc_html_e( 'The limit counts every app and website that uses your Netatmo account together. If other apps use the same account, keep that in mind.', 'xtx-integration-for-netatmo' ); ?></p>
        <p><?php esc_html_e( 'Already imported days do not need to be imported again. A new import of an old period is voluntary: it replaces the stored daily values of that period with the values Netatmo delivers today.', 'xtx-integration-for-netatmo' ); ?></p>
    </div></div>

    <div class="naws-panel-body" style="padding-bottom:0"><div class="naws-info-box naws-info-box-info" style="margin:0;">
        <strong><?php esc_html_e( 'What is imported', 'xtx-integration-for-netatmo' ); ?></strong>
        <ul class="naws-import-what">
            <li><strong><?php esc_html_e( 'Outdoor Module', 'xtx-integration-for-netatmo' ); ?> (NAModule1)</strong> → <?php esc_html_e( 'temperature (minimum, maximum, average), humidity', 'xtx-integration-for-netatmo' ); ?></li>
            <li><strong><?php esc_html_e( 'Base station (Indoor)', 'xtx-integration-for-netatmo' ); ?> (NAMain)</strong> → <?php esc_html_e( 'indoor temperature, air pressure, indoor humidity', 'xtx-integration-for-netatmo' ); ?></li>
            <li><strong><?php esc_html_e( 'Indoor modules', 'xtx-integration-for-netatmo' ); ?> (NAModule4)</strong> → <?php esc_html_e( 'temperature, humidity, CO₂, noise', 'xtx-integration-for-netatmo' ); ?></li>
            <li><strong><?php esc_html_e( 'Rain Gauge', 'xtx-integration-for-netatmo' ); ?> (NAModule3)</strong> → <?php esc_html_e( 'daily rain total', 'xtx-integration-for-netatmo' ); ?></li>
            <li><strong><?php esc_html_e( 'Wind Gauge', 'xtx-integration-for-netatmo' ); ?> (NAModule2)</strong> → <?php esc_html_e( 'wind speed, gusts, wind direction (from hourly values)', 'xtx-integration-for-netatmo' ); ?></li>
        </ul>
    </div></div>

    <div id="naws-import-tz" class="naws-panel-body" style="display:none; padding-bottom:0;"><div class="naws-info-box naws-import-warn-box" style="margin:0;">
        <?php esc_html_e( 'The time zone of your station differs from the time zone of this website (Settings → General). Daily values are dated in the station’s time zone. Set the website to the station’s time zone so that the days match.', 'xtx-integration-for-netatmo' ); ?>
    </div></div>

    <?php if ( empty($modules) ) : ?>
        <p class="naws-panel-body"><?php esc_html_e( 'No modules found.', 'xtx-integration-for-netatmo' ); ?></p>
    <?php else : ?>

    <!-- Module badges -->
    <div class="naws-panel-body" style="padding-bottom:0;">
        <div style="display:flex; flex-wrap:wrap; gap:0.4rem; margin-bottom:0.75rem;">
        <?php foreach($modules as $m):
            $types = NAWS_Importer::get_import_types($m['module_type']);
            $skip  = empty($types);
        ?>
            <span class="naws-module-badge<?php echo $skip ? ' naws-module-badge-skip' : ''; ?>">
                <?php echo $skip ? '⏭' : '✅'; ?>
                <?php echo esc_html(NAWS_Helpers::display_name($m)); ?>
                <small>(<?php echo esc_html($m['module_type']); ?>)</small>
            </span>
        <?php endforeach; ?>
        </div>
    </div>

    <!-- Date range -->
    <div class="naws-panel-body" style="padding-top:0.5rem; padding-bottom:0;">
    <table class="form-table naws-form-table">
        <tr>
            <th><label for="naws-import-from"><?php esc_html_e( 'From', 'xtx-integration-for-netatmo' ); ?></label></th>
            <td>
                <input type="date" id="naws-import-from" class="regular-text"
                    value="<?php echo esc_attr( $naws_import_state['from'] ? $naws_import_state['from'] : wp_date( 'Y-01-01', strtotime( '-2 years' ) ) ); ?>"
                    max="<?php echo esc_attr( wp_date( 'Y-m-d', strtotime( '-1 day' ) ) ); ?>">
            </td>
        </tr>
        <tr>
            <th><label for="naws-import-to"><?php esc_html_e( 'To', 'xtx-integration-for-netatmo' ); ?></label></th>
            <td>
                <input type="date" id="naws-import-to" class="regular-text"
                    value="<?php echo esc_attr( $naws_import_state['to'] ? $naws_import_state['to'] : wp_date( 'Y-m-d', strtotime( '-1 day' ) ) ); ?>"
                    max="<?php echo esc_attr( wp_date( 'Y-m-d', strtotime( '-1 day' ) ) ); ?>">
            </td>
        </tr>
    </table>
    </div>

    <!-- Progress -->
    <div id="naws-import-progress" class="naws-panel-body naws-import-progress" style="display:none;">
        <div class="naws-import-bar"><div id="naws-progress-fill" class="naws-import-bar-fill" style="width:0%;"></div></div>
        <p id="naws-progress-label" class="naws-import-pct"></p>
        <p id="naws-import-status-line" class="naws-import-line"></p>
        <p id="naws-import-calls" class="naws-import-line naws-import-muted"></p>
        <div id="naws-import-stall" class="naws-info-box naws-import-warn-box" style="display:none;">
            <strong id="naws-import-stall-text"></strong>
            <p><?php esc_html_e( 'Your site has few visitors right now – WordPress only works when someone opens a page. Keep this page open and the import goes on, or set up a cron job once (see the help below).', 'xtx-integration-for-netatmo' ); ?></p>
        </div>
    </div>

    <p id="naws-import-error" class="naws-panel-body naws-import-error" style="display:none;"></p>

    <!-- Buttons -->
    <div class="naws-panel-body" style="display:flex; gap:0.75rem; align-items:center; flex-wrap:wrap;">
        <button type="button" id="naws-start-import" class="button button-primary button-large">
            <?php esc_html_e( 'Start import', 'xtx-integration-for-netatmo' ); ?>
        </button>
        <button type="button" id="naws-resume-import" class="button button-primary button-large" style="display:none;">
            <?php esc_html_e( 'Resume import', 'xtx-integration-for-netatmo' ); ?>
        </button>
        <button type="button" id="naws-stop-import" class="button button-large" style="display:none;">
            <?php esc_html_e( 'Cancel import', 'xtx-integration-for-netatmo' ); ?>
        </button>
        <select id="naws-debug-module" style="font-size:0.8rem;padding:4px 8px;display:none;">
            <option value="0"><?php esc_html_e( 'Choose a module…', 'xtx-integration-for-netatmo' ); ?></option>
        </select>
        <button type="button" id="naws-debug-btn" class="button button-small" title="<?php esc_attr_e( 'Show the raw API response for the chosen module', 'xtx-integration-for-netatmo' ); ?>">
            🔍 Debug
        </button>
        <button type="button" id="naws-db-check-btn" class="button button-small" title="<?php esc_attr_e( 'Show the stored days for the import period', 'xtx-integration-for-netatmo' ); ?>">
            🗄️ <?php esc_html_e( 'Check database', 'xtx-integration-for-netatmo' ); ?>
        </button>
    </div>

    <div class="naws-panel-body" style="padding-top:0;">
        <?php $naws_cron_help_context = 'import'; include NAWS_PLUGIN_DIR . 'admin/views/partials/cron-help.php'; ?>
    </div>

    <?php endif; ?>
  </div><!-- .naws-admin-panel -->
</div>

<!-- ── RIGHT ──────────────────────────────────────────────────── -->
<div>
    <!-- Stats -->
    <div class="naws-admin-panel" style="margin-bottom:1.5rem;">
        <div class="naws-panel-header"><h2>📆 <?php esc_html_e( 'Existing Data', 'xtx-integration-for-netatmo' ); ?></h2></div>
        <?php
// phpcs:disable PluginCheck.CodeAnalysis.VariableAnalysis.NonPrefixedVariableFound
            $dc = NAWS_Database::count_daily_summaries();
            $dr = NAWS_Database::get_daily_data_range();
        ?>
        <div class="naws-panel-body">
        <table class="naws-info-table">
            <tr><td><?php esc_html_e( 'Daily summaries', 'xtx-integration-for-netatmo' ); ?>:</td><td><strong><?php echo number_format($dc); ?></strong></td></tr>
            <?php if($dr && $dr['date_begin']): ?>
            <tr><td><?php esc_html_e( 'Date', 'xtx-integration-for-netatmo' ); ?>:</td><td><?php echo esc_html($dr['date_begin']); ?></td></tr>
            <tr><td><?php esc_html_e( 'Date', 'xtx-integration-for-netatmo' ); ?>:</td><td><?php echo esc_html($dr['date_end']); ?></td></tr>
            <?php else: ?>
            <tr><td colspan="2" style="color:#64748b;"><?php esc_html_e( 'No data yet', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <?php endif; ?>
        </table>
        </div>
    </div>

    <!-- Clear summary table panel – always visible -->
    <?php $summary_count = NAWS_Database::count_daily_summaries(); ?>
    <div class="naws-admin-panel" style="margin-bottom:1.5rem; border:1px solid rgba(239,68,68,0.3); background:rgba(239,68,68,0.04);">
        <div class="naws-panel-header" style="border-color:rgba(239,68,68,0.2);">
            <h2>🗑️ <?php esc_html_e( 'Reset table', 'xtx-integration-for-netatmo' ); ?></h2>
        </div>
        <div class="naws-panel-body">
            <p style="font-size:0.85rem;color:#94a3b8;margin:0 0 0.75rem;">
                <?php if ( $summary_count > 0 ) : ?>
                    <strong style="color:#ef4444;"><?php echo esc_html( sprintf( /* translators: %s: number of rows. */ _n( '%s entry', '%s entries', $summary_count, 'xtx-integration-for-netatmo' ), number_format_i18n( $summary_count ) ) ); ?></strong>
                    <?php echo wp_kses_post( __( 'in <code>naws_daily_summary</code>. A new import overwrites the days of its period – emptying the table is not needed for that and deletes all daily values.', 'xtx-integration-for-netatmo' ) ); ?>
                <?php else : ?>
                    <?php echo wp_kses_post( __( '<code>naws_daily_summary</code> is empty – ready for the import.', 'xtx-integration-for-netatmo' ) ); ?>
                <?php endif; ?>
            </p>
            <button id="naws-clear-summary-btn" class="button" style="color:#ef4444;border-color:#ef4444;"
                <?php echo $summary_count === 0 ? 'disabled' : ''; ?>>
                🗑️ <?php esc_html_e( 'Delete all entries', 'xtx-integration-for-netatmo' ); ?>
            </button>
            <span id="naws-clear-summary-msg" style="font-size:0.85rem;margin-left:0.75rem;"></span>
        </div>
    </div>

    <!-- Migration panel -->
    <?php
    $readings_range = NAWS_Database::get_data_range();
    $readings_count = NAWS_Database::count_readings();
    if ( $readings_count > 0 ) : ?>
    <div class="naws-admin-panel" style="margin-bottom:1.5rem; border:1px solid rgba(245,158,11,0.4); background:rgba(245,158,11,0.05);">
        <div class="naws-panel-header" style="border-color:rgba(245,158,11,0.2);">
            <h2>⚡ <?php esc_html_e( 'Migrate readings → daily summary', 'xtx-integration-for-netatmo' ); ?></h2>
        </div>
        <div class="naws-panel-body">
            <p style="font-size:0.85rem; color:#94a3b8; margin:0 0 0.75rem;">
                <?php echo wp_kses_post( sprintf(
                    /* translators: 1: number of raw readings, 2: first date, 3: last date. */
                    __( 'You have <strong>%1$s raw readings</strong> in <code>naws_readings</code> (%2$s – %3$s). All <strong>completed days up to yesterday</strong> are transferred to the daily data table. Today is processed automatically by the cron job at 00:01.', 'xtx-integration-for-netatmo' ),
                    esc_html( number_format_i18n( $readings_count ) ),
                    esc_html( wp_date( get_option( 'date_format' ), $readings_range['date_begin'] ) ),
                    esc_html( wp_date( get_option( 'date_format' ), $readings_range['date_end'] ) )
                ) ); ?>
            </p>
            <div id="naws-migrate-progress" style="display:none; margin-bottom:0.75rem;">
                <div style="background:#1e293b; border-radius:4px; height:6px; overflow:hidden;">
                    <div id="naws-migrate-fill" style="width:0%; height:100%; background:linear-gradient(90deg,#f59e0b,#10b981); transition:width .3s;"></div>
                </div>
                <p id="naws-migrate-status" style="font-size:0.78rem; color:#94a3b8; margin:0.3rem 0 0;"></p>
            </div>
            <button id="naws-migrate-btn" class="button button-primary">
                ⚡ <?php esc_html_e( 'Migrate now', 'xtx-integration-for-netatmo' ); ?>
            </button>
            <span id="naws-migrate-summary" style="font-size:0.85rem; color:#94a3b8; margin-left:0.75rem;"></span>
        </div>
    </div>
    <?php endif; ?>

    <!-- Import log (the job's own log, also after a reload) -->
    <div class="naws-admin-panel" style="margin-bottom:1.5rem;">
        <div class="naws-panel-header">
            <h2>📋 <?php esc_html_e( 'Import Log', 'xtx-integration-for-netatmo' ); ?></h2>
        </div>
        <div id="naws-import-log" class="naws-import-log"></div>
    </div>

    <!-- Debug / DB check output -->
    <div class="naws-admin-panel">
        <div class="naws-panel-header">
            <h2>🔍 Debug</h2>
            <button type="button" id="naws-clear-log" class="button button-small" style="margin-left:auto;"><?php echo esc_html( _x( 'Clear', 'import_debug_log', 'xtx-integration-for-netatmo' ) ); ?></button>
        </div>
        <div id="naws-debug-log" class="naws-import-log"></div>
    </div>
</div>

</div><!-- .naws-admin-two-col -->
</div>

<?php
// Modules for the debug dropdown.
$_naws_mod_json = [];
foreach ( $modules as $m ) {
    $t = NAWS_Importer::get_import_types( $m['module_type'] );
    if ( empty( $t ) ) continue;
    $_naws_mod_json[] = [
        'module_id'   => $m['module_id'],
        'module_name' => NAWS_Helpers::display_name( $m ),
        'module_type' => $m['module_type'],
        'device_id'   => $m['station_id'],
        'types'       => $t,
    ];
}
$_naws_rr = NAWS_Database::get_data_range();
// Site days, as migrate_readings() reads them.
$_naws_yesterday = ( new DateTimeImmutable( wp_date( 'Y-m-d' ), wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );
$_naws_import_i18n = [
    /* translators: 1: module name, 2: date, 3: sections done, 4: sections in total. */
    'running'        => __( '%1$s from %2$s · section %3$d of %4$d', 'xtx-integration-for-netatmo' ),
    /* translators: 1: minutes until the next section, 2: clock time when the import should be done. */
    'next'           => __( 'Next section in %1$d min · done around %2$s', 'xtx-integration-for-netatmo' ),
    /* translators: %d: Netatmo calls of this site in the last hour. */
    'waiting_limit'  => __( 'This site already made %d Netatmo calls in the last hour – the import waits a little.', 'xtx-integration-for-netatmo' ),
    /* translators: %s: clock time. */
    'paused_rate'    => __( 'Netatmo reports too many calls. The import continues at %s.', 'xtx-integration-for-netatmo' ),
    'halted'         => __( 'The import has stopped.', 'xtx-integration-for-netatmo' ),
    /* translators: %d: number of days saved. */
    'done'           => __( 'Import finished: %d days saved.', 'xtx-integration-for-netatmo' ),
    /* translators: %d: number of days saved. */
    'cancelled'      => __( 'Import cancelled. %d days already saved stay.', 'xtx-integration-for-netatmo' ),
    /* translators: %d: Netatmo calls of this site in the last hour. */
    'calls'          => __( 'Netatmo calls of this site, last hour: %d', 'xtx-integration-for-netatmo' ),
    /* translators: %d: minutes. */
    'stall'          => __( 'The import has been waiting for WP-Cron for %d minutes.', 'xtx-integration-for-netatmo' ),
    /* translators: 1: number of Netatmo calls, 2: duration such as "1.5 h". */
    'estimate'       => __( 'Expected duration for the chosen period: %2$s (%1$d Netatmo calls).', 'xtx-integration-for-netatmo' ),
    /* translators: %d: minutes. */
    'minutes'        => __( '%d min', 'xtx-integration-for-netatmo' ),
    /* translators: %s: hours with one decimal. */
    'hours'          => __( '%s h', 'xtx-integration-for-netatmo' ),
    /* translators: %s: reason. */
    'start_failed'   => __( 'That did not work: %s', 'xtx-integration-for-netatmo' ),
    'request_failed' => __( 'Request failed.', 'xtx-integration-for-netatmo' ),
    /* translators: %s: error message. */
    'error'          => __( 'Error: %s', 'xtx-integration-for-netatmo' ),
    'unknown'        => __( 'unknown', 'xtx-integration-for-netatmo' ),
    /* translators: %d: HTTP status code. */
    'http_error'     => __( 'HTTP error %d', 'xtx-integration-for-netatmo' ),
    'no_modules'     => __( 'No modules to debug.', 'xtx-integration-for-netatmo' ),
    /* translators: %s: number of entries, such as "1,234 entries". */
    'clear_confirm'  => __( 'Really delete all %s? This cannot be undone.', 'xtx-integration-for-netatmo' ),
    'deleting'       => __( 'Deleting…', 'xtx-integration-for-netatmo' ),
    /* translators: %d: number of deleted entries. */
    'deleted'        => __( '%d entries deleted. The page reloads…', 'xtx-integration-for-netatmo' ),
    'delete_all'     => __( 'Delete all entries', 'xtx-integration-for-netatmo' ),
    'working'        => __( 'Running…', 'xtx-integration-for-netatmo' ),
    /* translators: %s: date. */
    'migrate_from'   => __( 'Processing from %s…', 'xtx-integration-for-netatmo' ),
    /* translators: 1: days processed, 2: entries saved, 3: first date, 4: last date. */
    'migrate_step'   => __( '%1$d days processed, %2$d entries saved (%3$s → %4$s)', 'xtx-integration-for-netatmo' ),
    /* translators: 1: days processed, 2: entries saved. */
    'migrate_done'   => __( 'Done! %1$d days → %2$d entries in the daily summary', 'xtx-integration-for-netatmo' ),
    /* translators: %d: number of daily entries. */
    'migrate_total'  => __( '%d daily entries migrated', 'xtx-integration-for-netatmo' ),
    'migrate_now'    => __( 'Migrate now', 'xtx-integration-for-netatmo' ),
    'migrate_again'  => __( 'Migrate again', 'xtx-integration-for-netatmo' ),
];
wp_add_inline_script( 'naws-admin',
    'const MODULES = ' . wp_json_encode( $_naws_mod_json ) . ';'
    . 'const NAWS_IMPORT_I18N = ' . wp_json_encode( $_naws_import_i18n ) . ';'
    . 'const NAWS_IMPORT_STATE = ' . wp_json_encode( $naws_import_state ) . ';'
    . 'const NAWS_DATE_RANGE = ' . wp_json_encode( [
        'from' => $_naws_rr['date_begin'] ? wp_date( 'Y-m-d', (int) $_naws_rr['date_begin'] ) : '',
        'to'   => $_naws_yesterday,
    ] ) . ';',
    'before'
);

wp_add_inline_script( 'naws-admin', <<<'EOJS'
(function($){
'use strict';

const NONCE   = nawsAdmin.nonce;
const AJAXURL = nawsAdmin.ajax_url;
const I       = NAWS_IMPORT_I18N;
const ACTIVE  = ['running', 'waiting_limit', 'paused_rate'];
const POLL_ACTIVE = 10000;
const POLL_IDLE   = 60000;

/* ── Helpers ────────────────────────────────────────────────── */
// printf-style: %s / %d in order, or %1$s / %2$d by position.
function fmt(str) {
    const args = Array.prototype.slice.call(arguments, 1);
    let i = 0;
    return String(str).replace(/%(?:(\d+)\$)?([sd])/g, function (_, pos, type) {
        const v = pos ? args[pos - 1] : args[i++];
        return type === 'd' ? String(parseInt(v, 10) || 0) : String(v === undefined ? '' : v);
    });
}
function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}
function duration(seconds) {
    if (seconds < 3600) { return fmt(I.minutes, Math.max(1, Math.round(seconds / 60))); }
    return fmt(I.hours, (Math.round(seconds / 360) / 10).toLocaleString());
}

/* ── Status ─────────────────────────────────────────────────── */
let timer = null;
function schedule(s) {
    if (timer) { clearTimeout(timer); }
    timer = setTimeout(poll, ACTIVE.indexOf(s.status) !== -1 ? POLL_ACTIVE : POLL_IDLE);
}

function statusLine(s) {
    switch (s.status) {
        case 'running':
            // The section being fetched now: one more than those done.
            return fmt(I.running, s.module, s.from_date, Math.min(s.done_calls + 1, s.total_calls), s.total_calls)
                + ' · ' + fmt(I.next, Math.ceil(s.next_in / 60), s.eta_time);
        case 'waiting_limit': return fmt(I.waiting_limit, s.calls_last_hour);
        case 'paused_rate':   return fmt(I.paused_rate, s.due_time);
        case 'halted':        return I.halted + ' ' + s.message;
        case 'done':          return fmt(I.done, s.inserted);
        case 'cancelled':     return fmt(I.cancelled, s.inserted);
    }
    return '';
}

function renderLog(log) {
    const colors = { ok: 'naws-log-ok', error: 'naws-log-error', warn: 'naws-log-warn', info: 'naws-log-info' };
    let html = '';
    (log || []).slice().reverse().forEach(function (e) {
        const ts = new Date(e[0] * 1000).toLocaleString();
        html += '<div class="' + (colors[e[1]] || 'naws-log-info') + '"><span class="naws-log-ts">' + esc(ts) + '</span> ' + esc(e[2]) + '</div>';
    });
    $('#naws-import-log').html(html);
}

function renderStatus(s) {
    const active = ACTIVE.indexOf(s.status) !== -1;
    const halted = s.status === 'halted';

    $('#naws-import-progress').toggle(s.status !== 'none');
    $('#naws-progress-fill').css('width', s.percent + '%');
    $('#naws-progress-label').text(s.percent + ' %');
    $('#naws-import-status-line').text(statusLine(s));
    $('#naws-import-calls').text(fmt(I.calls, s.calls_last_hour));
    $('#naws-import-stall').toggle(active && s.stalled_for > 0);
    $('#naws-import-stall-text').text(fmt(I.stall, Math.round(s.stalled_for / 60)));
    $('#naws-import-tz').toggle(!!s.tz_mismatch);

    $('#naws-start-import').toggle(!active && !halted);
    $('#naws-stop-import').toggle(active || halted);
    $('#naws-resume-import').toggle(halted);
    $('#naws-import-from').prop('disabled', active || halted);
    $('#naws-import-to').prop('disabled', active || halted);

    renderLog(s.log);
    schedule(s);
}

function fail(resp) {
    const msg = (resp && resp.data && resp.data.message) ? resp.data.message : I.request_failed;
    $('#naws-import-error').text(fmt(I.start_failed, msg)).show();
}

function send(action, extra) {
    const data = $.extend ? $.extend({ action: action, nonce: NONCE }, extra || {}) : Object.assign({ action: action, nonce: NONCE }, extra || {});
    return $.post(AJAXURL, data);
}

// One status request; the server also runs a due step (keeps the import
// moving while this page is open, even when WP-Cron does not fire).
function poll() {
    timer = null;
    send('naws_import_status')
        .done(function (resp) { if (resp && resp.success) { renderStatus(resp.data); } else { schedule({ status: 'none' }); } })
        .fail(function () { schedule({ status: 'none' }); });
}

// Buttons stay locked while a request runs (no double start); after a
// failure the page asks for the current state (another tab may have started).
function lock(on) {
    ['#naws-start-import', '#naws-stop-import', '#naws-resume-import'].forEach(function (sel) { $(sel).prop('disabled', on); });
}
function act(action, extra) {
    $('#naws-import-error').hide();
    lock(true);
    send(action, extra)
        .done(function (resp) { if (resp && resp.success) { renderStatus(resp.data); } else { fail(resp); poll(); } })
        .fail(function () { fail(null); poll(); })
        .always(function () { lock(false); });
}

$('#naws-start-import').on('click', function () {
    act('naws_import_start', { from: $('#naws-import-from').val(), to: $('#naws-import-to').val() });
});
$('#naws-stop-import').on('click', function () { act('naws_import_cancel'); });
$('#naws-resume-import').on('click', function () { act('naws_import_resume'); });

// Estimate before the start (sections × 3 minutes).
function estimate() {
    const from = $('#naws-import-from').val(), to = $('#naws-import-to').val();
    if (!from || !to) { $('#naws-import-estimate').text(''); return; }
    send('naws_import_estimate', { from: from, to: to })
        .done(function (resp) {
            $('#naws-import-estimate').text(resp && resp.success
                ? fmt(I.estimate, resp.data.calls, duration(resp.data.seconds))
                : ((resp && resp.data && resp.data.message) || ''));
        });
}
$('#naws-import-from').on('change', estimate);
$('#naws-import-to').on('change', estimate);

// The stall hint points at the cron help: open it.
$('#naws-import-stall').on('click', function () {
    const d = document.getElementById('naws-cron-help-import');
    if (d) { d.open = true; }
});

renderStatus(NAWS_IMPORT_STATE);
estimate();

/* ── Debug / DB check / clear table / migration ─────────────── */
function log(msg, type) {
    const colors = { ok: 'naws-log-ok', error: 'naws-log-error', info: 'naws-log-info', warn: 'naws-log-warn', skip: 'naws-log-info' };
    $('#naws-debug-log').append('<div class="' + (colors[type] || 'naws-log-info') + '">' + esc(msg) + '</div>');
}
$('#naws-clear-log').on('click', function () { $('#naws-debug-log').html(''); });

(function () {
    const sel = $('#naws-debug-module');
    MODULES.forEach(function (m, i) {
        sel.append('<option value="' + i + '">' + esc(m.module_name + ' (' + m.module_type + ')') + '</option>');
    });
    if (MODULES.length) { sel.show(); }
})();

/* ── Debug: show raw API response for selected module ───────── */
$('#naws-debug-btn').on('click', function(){
    if(!MODULES.length){ log(I.no_modules,'warn'); return; }
    const idx  = parseInt($('#naws-debug-module').val()) || 0;
    const m    = MODULES[idx] || MODULES[0];
    const from = $('#naws-import-from').val();
    const to   = new Date(from);
    to.setDate(to.getDate() + 3);
    const toStr = to.toISOString().slice(0,10);

    const debugBegin = Math.floor(new Date(from + 'T00:00:00').getTime() / 1000);
    const debugEnd   = Math.floor(new Date(toStr + 'T23:59:59').getTime() / 1000);

    log(`\n🔍 Debug: ${m.module_name} | ${m.module_type} | ${from} → ${toStr}`, 'info');
    log(`   device_id: ${m.device_id} | module_id: ${m.module_id}`, 'info');
    log(`   types: ${m.types.join(', ')}`, 'info');
    log(`   date_begin Unix: ${debugBegin} | date_end Unix: ${debugEnd}`, 'info');

    $.post(AJAXURL, {
        action:      'naws_import_debug',
        nonce:       NONCE,
        device_id:   m.device_id,
        module_id:   m.module_id,
        module_type: m.module_type,
        date_begin:  debugBegin,
        date_end:    debugEnd,
        types:       m.types.join(','),
    })
    .done(function(resp){
        // This endpoint always returns success=true, raw details inside resp.data
        const d = resp.data;
        const ok = d.http_code === 200;
        log(`   HTTP ${d.http_code}  |  Token: ${d.token_present ? '✅' : '❌'}  |  ${d.token_expires_in}`, ok ? 'ok' : 'error');
        log(`   Period: ${d.date_begin_human} → ${d.date_end_human}  |  module_id sent: ${d.sends_module_id}`, 'info');
        log(`   POST body: ${JSON.stringify(d.post_body_sent)}`, 'info');

        if(!ok || d.wp_error){
            log('   ❌ ' + fmt(I.error, d.wp_error || ''), 'error');
            log(`   Raw Netatmo Response: ${d.raw_body}`, 'error');
            return;
        }

        const body = d.parsed?.body;
        if(!body || (Array.isArray(body) && body.length === 0)){
            log(`   ⚠️ No body in the response – raw: ${d.raw_body}`, 'warn');
            return;
        }

        // Always show the complete raw response for debugging
        log(`   📄 Raw body: ${JSON.stringify(d.parsed?.body).substring(0, 500)}`, 'info');

        const entries = Array.isArray(body) ? body : [body];
        log(`   ✅ ${entries.length} entries received`, 'ok');
        entries.slice(0,3).forEach((entry, i) => {
            const dt  = entry.beg_time ? new Date(entry.beg_time * 1000).toLocaleString() : 'no beg_time';
            const cnt = (entry.value||[]).length;
            const v0  = (entry.value||[[]])[0];
            log(`   [${i}] beg_time: ${dt}  step: ${entry.step_time}s  ${cnt} values  first: ${JSON.stringify(v0)}`, 'ok');
            log(`   [${i}] all keys: ${Object.keys(entry).join(', ')}`, 'info');
        });
    })
    .fail(function(xhr){
        log('   ❌ HTTP ' + xhr.status + ' — ' + xhr.responseText.substring(0,300), 'error');
    });
});

/* ── Clear daily_summary table ──────────────────────────────── */
$('#naws-clear-summary-btn').on('click', function(){
    if(!confirm(fmt(I.clear_confirm, $(this).closest('.naws-admin-panel').find('strong').text()))) return;
    const btn = $(this);
    btn.prop('disabled', true).text(I.deleting);
    $.post(AJAXURL, { action: 'naws_clear_daily_summary', nonce: NONCE })
    .done(function(resp){
        if(resp.success){
            $('#naws-clear-summary-msg').css('color','#10b981').text('✅ ' + fmt(I.deleted, resp.data.deleted));
            setTimeout(() => location.reload(), 1500);
        } else {
            $('#naws-clear-summary-msg').css('color','#ef4444').text(fmt(I.error, resp.data?.message || I.unknown));
            btn.prop('disabled', false).text('🗑️ ' + I.delete_all);
        }
    });
});

/* ── DB check: show what's actually stored for the date range ── */
$('#naws-db-check-btn').on('click', function(){
    const from = $('#naws-import-from').val();
    const to   = $('#naws-import-to').val();
    log(`\n🗄️ Database check: ${from} → ${to}`, 'info');
    $.post(AJAXURL, {
        action: 'naws_db_check',
        nonce:  NONCE,
        date_from: from,
        date_to:   to,
    }).done(function(resp){
        if(!resp.success){ log(fmt(I.error, resp.data?.message || '?'), 'error'); return; }
        const rows = resp.data.rows;
        if(!rows.length){ log('  No entries found.', 'warn'); return; }
        log(`  ${rows.length} entries:`, 'ok');
        rows.forEach(function(r){
            log(`  ${r.day_date} | temp: ${r.temp_min??'—'}/${r.temp_max??'—'}°C | pressure: ${r.pressure_avg??'—'} hPa | rain: ${r.rain_sum??'—'} mm`, 'info');
        });
    });
});

/* ── Migrate readings → daily_summary ───────────────────────── */
$('#naws-migrate-btn').on('click', function(){
    $(this).prop('disabled', true).text(I.working);
    $('#naws-migrate-progress').show();
    $('#naws-migrate-summary').text('');

    const dateRange = NAWS_DATE_RANGE;

    let totalSaved = 0;
    let totalDays  = 0;

    function runBatch(dateFrom) {
        $('#naws-migrate-status').text(fmt(I.migrate_from, dateFrom));

        $.post(AJAXURL, {
            action:    'naws_migrate_readings',
            nonce:     NONCE,
            date_from: dateFrom,
            date_to:   dateRange.to,
            batch:     30,
        })
        .done(function(resp) {
            if (!resp.success) {
                $('#naws-migrate-status').text(fmt(I.error, resp.data?.message || I.unknown));
                $('#naws-migrate-btn').prop('disabled', false).text('⚡ ' + I.migrate_now);
                return;
            }
            const d = resp.data;
            totalSaved += d.saved  || 0;
            totalDays  += d.processed || 0;

            if (d.processed > 0) {
                $('#naws-migrate-status').text(fmt(I.migrate_step, totalDays, totalSaved, d.first, d.last));
                // Rough progress based on date range
                const start  = new Date(dateRange.from).getTime();
                const end    = new Date(dateRange.to).getTime();
                const cur    = new Date(d.last).getTime();
                const pct    = Math.min(100, Math.round((cur - start) / (end - start) * 100));
                $('#naws-migrate-fill').css('width', pct + '%');
            }

            if (d.next_from) {
                setTimeout(() => runBatch(d.next_from), 300);
            } else {
                $('#naws-migrate-fill').css('width', '100%');
                $('#naws-migrate-status').text('✅ ' + fmt(I.migrate_done, totalDays, totalSaved));
                $('#naws-migrate-summary').text('✅ ' + fmt(I.migrate_total, totalSaved));
                $('#naws-migrate-btn').prop('disabled', false).text('⚡ ' + I.migrate_again);
                // Reload page to update stats
                setTimeout(() => location.reload(), 2000);
            }
        })
        .fail(function(xhr) {
            $('#naws-migrate-status').text(fmt(I.http_error, xhr.status));
            $('#naws-migrate-btn').prop('disabled', false).text('⚡ ' + I.migrate_now);
        });
    }

    runBatch(dateRange.from);
});

})(jQuery);
EOJS
);
?>
