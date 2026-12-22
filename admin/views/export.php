<?php
if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="wrap naws-admin-wrap">
<h1 class="naws-admin-page-title">
    <span class="naws-title-icon">📦</span>
    <?php esc_html_e( 'Export & Import', 'xtx-integration-for-netatmo' ); ?>
</h1>

<?php
// phpcs:disable PluginCheck.CodeAnalysis.VariableAnalysis.NonPrefixedVariableFound

// Show import result message if redirected back (nonce validates origin)
if ( isset( $_GET['import_error'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'naws_notice' ) ) :
    $naws_error_msg = sanitize_text_field( wp_unslash( $_GET['import_error'] ) );
    ?>
    <div class="notice notice-error is-dismissible"><p><?php echo esc_html( $naws_error_msg ); ?></p></div>
<?php endif; ?>

<?php if ( isset( $_GET['import_done'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'naws_notice' ) ) : ?>
    <div class="notice notice-success is-dismissible"><p><?php echo esc_html( __( 'Import chunk complete!', 'xtx-integration-for-netatmo' ) ); ?></p></div>
<?php endif; ?>

<div class="naws-admin-two-col">

<!-- ── LEFT: EXPORT ──────────────────────────────────────────── -->
<div>

  <!-- Weather Data Export -->
  <div class="naws-admin-panel" style="margin-bottom:1.5rem;">
    <div class="naws-panel-header">
        <h2>📊 <?php esc_html_e( 'Export Weather Data', 'xtx-integration-for-netatmo' ); ?></h2>
    </div>
    <div class="naws-panel-body">
        <p style="font-size:0.85rem; color:#94a3b8; margin:0 0 0.75rem;">
            <?php esc_html_e( 'Export all daily summary data as a JSON file. Includes temperature, pressure, precipitation and other aggregated values.', 'xtx-integration-for-netatmo' ); ?>
        </p>

        <?php if ( $daily_count > 0 ) : ?>
            <table class="naws-info-table" style="margin-bottom:1rem;">
                <tr>
                    <td><?php esc_html_e( 'Daily summaries', 'xtx-integration-for-netatmo' ); ?>:</td>
                    <td><strong><?php echo esc_html( number_format( $daily_count ) ); ?></strong> <?php echo esc_html( sprintf( /* translators: %s: number of rows, already formatted. */ __( '%s rows', 'xtx-integration-for-netatmo' ), number_format( $daily_count ) ) ); ?></td>
                </tr>
                <?php if ( $daily_range && $daily_range['date_begin'] ) : ?>
                <tr>
                    <td><?php esc_html_e( 'Date Range', 'xtx-integration-for-netatmo' ); ?>:</td>
                    <td><?php echo esc_html( $daily_range['date_begin'] . ' — ' . $daily_range['date_end'] ); ?></td>
                </tr>
                <?php endif; ?>
            </table>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'naws_export_weather' ); ?>
                <input type="hidden" name="action" value="naws_export_weather">
                <button type="submit" class="button button-primary">
                    📥 <?php esc_html_e( 'Download Weather Data', 'xtx-integration-for-netatmo' ); ?>
                </button>
            </form>
        <?php else : ?>
            <p style="color:#64748b;"><?php esc_html_e( 'No data to export. Import historical data first.', 'xtx-integration-for-netatmo' ); ?></p>
        <?php endif; ?>
    </div>
  </div>

  <!-- Full Backup Export -->
  <div class="naws-admin-panel">
    <div class="naws-panel-header">
        <h2>💾 <?php esc_html_e( 'Full Backup', 'xtx-integration-for-netatmo' ); ?></h2>
    </div>
    <div class="naws-panel-body">
        <p style="font-size:0.85rem; color:#94a3b8; margin:0 0 0.75rem;">
            <?php esc_html_e( 'Export weather data, module configuration and all plugin settings. Useful for migrating to a new WordPress installation.', 'xtx-integration-for-netatmo' ); ?>
        </p>

        <div class="naws-info-box naws-info-box-info" style="margin:0 0 1rem;">
            <strong>🔒</strong> <?php esc_html_e( 'API tokens and keys are never included in exports for security reasons.', 'xtx-integration-for-netatmo' ); ?>
        </div>

        <table class="naws-info-table" style="margin-bottom:1rem;">
            <tr>
                <td><?php esc_html_e( 'Modules', 'xtx-integration-for-netatmo' ); ?>:</td>
                <td><strong><?php echo esc_html( count( $modules ) ); ?></strong> <?php echo esc_html( sprintf( /* translators: %d: number of modules. */ __( '%d modules', 'xtx-integration-for-netatmo' ), count( $modules ) ) ); ?></td>
            </tr>
            <tr>
                <td><?php esc_html_e( 'Daily summaries', 'xtx-integration-for-netatmo' ); ?>:</td>
                <td><strong><?php echo esc_html( number_format( $daily_count ) ); ?></strong> <?php esc_html_e( 'rows', 'xtx-integration-for-netatmo' ); ?></td>
            </tr>
        </table>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'naws_export_full' ); ?>
            <input type="hidden" name="action" value="naws_export_full">
            <button type="submit" class="button button-primary">
                💾 <?php esc_html_e( 'Download Full Backup', 'xtx-integration-for-netatmo' ); ?>
            </button>
        </form>
    </div>
  </div>

</div>

<!-- ── RIGHT: IMPORT ─────────────────────────────────────────── -->
<div>

  <div class="naws-admin-panel" style="margin-bottom:1.5rem;">
    <div class="naws-panel-header">
        <h2>📤 <?php esc_html_e( 'Import from File', 'xtx-integration-for-netatmo' ); ?></h2>
    </div>
    <div class="naws-panel-body">
        <p style="font-size:0.85rem; color:#94a3b8; margin:0 0 0.75rem;">
            <?php esc_html_e( 'Upload a previously exported JSON file to restore weather data or a full backup.', 'xtx-integration-for-netatmo' ); ?>
        </p>

        <div class="naws-info-box" style="margin:0 0 1rem; border-color:rgba(245,158,11,0.4); background:rgba(245,158,11,0.05);">
            <strong>⚠️</strong> <?php esc_html_e( 'Importing will overwrite existing daily data for matching dates.', 'xtx-integration-for-netatmo' ); ?>
        </div>

        <form id="naws-import-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
            <?php wp_nonce_field( 'naws_import_file' ); ?>
            <input type="hidden" name="action" value="naws_import_file">

            <div style="margin-bottom:1rem;">
                <label for="naws-import-file" style="display:block; font-size:0.85rem; font-weight:500; margin-bottom:0.4rem;">
                    <?php esc_html_e( 'Select JSON file', 'xtx-integration-for-netatmo' ); ?>
                </label>
                <input type="file" id="naws-import-file" name="naws_import_file" accept=".json"
                       style="font-size:0.85rem;">
            </div>

            <div style="margin-bottom:1rem;">
                <label style="font-size:0.85rem;">
                    <input type="checkbox" name="naws_overwrite_settings" value="1">
                    <?php esc_html_e( 'Overwrite existing settings (full backup only)', 'xtx-integration-for-netatmo' ); ?>
                </label>
            </div>

            <button type="submit" class="button button-primary" id="naws-import-btn">
                📤 <?php esc_html_e( 'Upload & Import', 'xtx-integration-for-netatmo' ); ?>
            </button>
        </form>
    </div>
  </div>

  <!-- Import Progress (hidden until import starts) -->
  <div id="naws-import-progress-panel" class="naws-admin-panel" style="display:none;">
    <div class="naws-panel-header">
        <h2>⏳ <?php esc_html_e( 'Processing import...', 'xtx-integration-for-netatmo' ); ?></h2>
    </div>
    <div class="naws-panel-body">
        <!-- Progress bar -->
        <div style="margin-bottom:0.75rem;">
            <div style="display:flex; justify-content:space-between; font-size:0.78rem; color:#94a3b8; margin-bottom:0.25rem;">
                <span id="naws-ei-progress-label">...</span>
                <span id="naws-ei-progress-pct">0 %</span>
            </div>
            <div style="background:#1e293b; border-radius:4px; height:8px; overflow:hidden;">
                <div id="naws-ei-progress-fill" style="width:0%; height:100%;
                     background:linear-gradient(90deg,#00d4ff,#10b981); transition:width .4s;"></div>
            </div>
        </div>

        <!-- Log area -->
        <div id="naws-ei-log"
             style="max-height:300px; overflow-y:auto; padding:0.6rem 1rem;
                    font-size:0.78rem; font-family:monospace; background:#0a0e1a;
                    border-radius:0.5rem; line-height:1.7;">
            <span style="color:#475569;">Import-Log erscheint hier...</span>
        </div>
    </div>
  </div>

</div>

</div><!-- .naws-admin-two-col -->
</div>

<?php
// Compute PHP values before building the inline script.
$_naws_import_file     = get_transient( 'naws_import_temp_file' );
$_naws_import_meta_raw = get_transient( 'naws_import_meta' );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- transient validated server-side on upload
$_naws_import_ready    = ( $_naws_import_file && $_naws_import_meta_raw && isset( $_GET['import_ready'] ) );
$_naws_import_ready_js = $_naws_import_ready ? 'true' : 'false';
// JSON_HEX_TAG: a "<!--<script" in the uploaded file must not derail the page.
$_naws_import_meta_js  = $_naws_import_ready ? wp_json_encode( $_naws_import_meta_raw, JSON_HEX_TAG | JSON_HEX_AMP ) : 'null';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, no data written
$_naws_overwrite_js    = wp_json_encode(
    isset( $_GET['overwrite_settings'] ) ? '1'
    : ( $_naws_import_meta_raw && ! empty( $_naws_import_meta_raw['overwrite_settings'] ) ? '1' : '0' )
);

$_naws_export_script  = "(function(\$){\n'use strict';\n\n";
$_naws_export_script .= 'const IMPORT_READY = ' . $_naws_import_ready_js . ";\n";
$_naws_export_script .= 'const IMPORT_META  = ' . $_naws_import_meta_js . ";\n";
$_naws_export_script .= 'const T = ' . wp_json_encode( [
    /* translators: 1: export type, 2: number of rows. */
    'started'   => __( 'Import started: %1$s (%2$s rows)', 'xtx-integration-for-netatmo' ),
    /* translators: 1: date of the export, 2: address of the site it came from. */
    'exported'  => __( 'Exported on %1$s from %2$s', 'xtx-integration-for-netatmo' ),
    'meta'      => __( 'Importing modules and settings…', 'xtx-integration-for-netatmo' ),
    /* translators: %s: number of modules. */
    'modules'   => __( 'Modules imported: %s', 'xtx-integration-for-netatmo' ),
    'settings'  => __( 'Settings imported', 'xtx-integration-for-netatmo' ),
    /* translators: %s: error message. */
    'error'     => __( 'Error: %s', 'xtx-integration-for-netatmo' ),
    'unknown'   => __( 'unknown', 'xtx-integration-for-netatmo' ),
    /* translators: %d: HTTP status code. */
    'http'      => __( 'HTTP error %d', 'xtx-integration-for-netatmo' ),
    /* translators: 1: current row, 2: rows in total. */
    'row'       => __( 'Importing row %1$s/%2$s…', 'xtx-integration-for-netatmo' ),
    /* translators: 1: rows imported, 2: rows skipped, 3: first row, 4: last row. */
    'batch'     => __( 'Batch: %1$d imported, %2$d skipped (rows %3$d–%4$d)', 'xtx-integration-for-netatmo' ),
    'done'      => __( 'Done!', 'xtx-integration-for-netatmo' ),
    /* translators: 1: rows imported, 2: rows skipped. */
    'finished'  => __( 'Import finished: %1$d imported, %2$d skipped.', 'xtx-integration-for-netatmo' ),
] ) . ";\n\n";
$_naws_export_script .= <<<'EOJS'
const logEl = document.getElementById('naws-ei-log');

function log(msg, type) {
    type = type || 'info';
    const colors = {ok:'#10b981', error:'#ef4444', info:'#94a3b8', warn:'#f59e0b'};
    const ts = new Date().toLocaleTimeString();
    // As text, never as HTML: messages quote the uploaded file.
    const row  = document.createElement('div');
    const time = document.createElement('span');
    row.style.color  = colors[type] || '#94a3b8';
    time.style.color = '#334155';
    time.textContent = ts;
    row.appendChild(time);
    row.appendChild(document.createTextNode('  ' + msg));
    logEl.appendChild(row);
    logEl.scrollTop = logEl.scrollHeight;
}

// printf-style: %s / %d in order, or %1$s / %2$d by position.
function fmt(str) {
    const args = Array.prototype.slice.call(arguments, 1);
    let i = 0;
    return String(str).replace(/%(?:(\d+)\$)?([sd])/g, function (_, pos, type) {
        const v = pos ? args[pos - 1] : args[i++];
        return type === 'd' ? String(parseInt(v, 10) || 0) : String(v === undefined ? '' : v);
    });
}

function progress(label, pct) {
    $('#naws-ei-progress-label').text(label);
    $('#naws-ei-progress-pct').text(Math.round(pct) + ' %');
    $('#naws-ei-progress-fill').css('width', Math.round(pct) + '%');
}

// ── Auto-start chunked import if file was uploaded ──────────
if (IMPORT_READY && IMPORT_META) {
    $('#naws-import-progress-panel').show();
    logEl.innerHTML = '';

    var totalImported = 0;
    var totalSkipped  = 0;
    var exportType    = IMPORT_META.export_type || 'weather_data';
    var metaDone      = false;

    log(fmt(T.started, exportType, IMPORT_META.row_count || '?'), 'info');
    log(fmt(T.exported, IMPORT_META.export_date || '?', IMPORT_META.site_url || '?'), 'info');

    // Step 1: If full_backup, import modules + settings first
    if (exportType === 'full_backup') {
        log(T.meta, 'info');
        $.post(nawsAdmin.ajax_url, {
            action: 'naws_import_meta',
            nonce:  nawsAdmin.nonce,
            overwrite_settings: NAWS_OVERWRITE_SETTINGS
        }).done(function(resp) {
            if (resp.success) {
                var d = resp.data;
                log(fmt(T.modules, d.modules_imported), 'ok');
                if (d.settings_imported) {
                    log(T.settings, 'ok');
                }
            } else {
                log(fmt(T.error, resp.data?.message || T.unknown), 'error');
            }
            // Now import daily_summary data
            runImportChunk(0);
        }).fail(function(xhr) {
            log(fmt(T.http, xhr.status), 'error');
            runImportChunk(0);
        });
    } else {
        runImportChunk(0);
    }

    function runImportChunk(offset) {
        var total = IMPORT_META.row_count || 0;
        var pct   = total > 0 ? Math.min(99, Math.round(offset / total * 100)) : 0;
        progress(fmt(T.row, offset, total), pct);

        $.post(nawsAdmin.ajax_url, {
            action: 'naws_import_process_chunk',
            nonce:  nawsAdmin.nonce,
            offset: offset
        }).done(function(resp) {
            if (!resp.success) {
                log(fmt(T.error, resp.data?.message || T.unknown), 'error');
                cleanupImport();
                return;
            }

            var d = resp.data;
            totalImported += d.imported;
            totalSkipped  += d.skipped;

            if (d.imported > 0 || d.skipped > 0) {
                log(fmt(T.batch, d.imported, d.skipped, offset, d.offset), d.skipped > 0 ? 'warn' : 'ok');
            }

            if (d.done) {
                progress(T.done, 100);
                log(fmt(T.finished, totalImported, totalSkipped), 'ok');
                cleanupImport();
            } else {
                setTimeout(function() { runImportChunk(d.offset); }, 200);
            }
        }).fail(function(xhr) {
            log(fmt(T.http, xhr.status), 'error');
            cleanupImport();
        });
    }

    function cleanupImport() {
        $.post(nawsAdmin.ajax_url, { action: 'naws_import_cleanup', nonce: nawsAdmin.nonce });
    }
}

EOJS;
$_naws_export_script .= "\n})(jQuery);";
wp_add_inline_script( 'naws-admin', 'const NAWS_OVERWRITE_SETTINGS = ' . $_naws_overwrite_js . ';', 'before' );
wp_add_inline_script( 'naws-admin', $_naws_export_script );
?>
