<?php
// phpcs:disable PluginCheck.CodeAnalysis.VariableAnalysis.NonPrefixedVariableFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
if ( ! defined( 'ABSPATH' ) ) exit;

// ── Handle form actions ─────────────────────────────────────────────────────
$cfg     = NAWS_Rest_API::get_config();
$message = '';
$msg_type = 'updated';

if ( isset( $_POST['naws_rest_action'] ) && current_user_can( 'manage_options' ) && check_admin_referer( 'naws_rest_api_settings' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by check_admin_referer
    $action = sanitize_key( wp_unslash( $_POST['naws_rest_action']  ) );

    if ( $action === 'save_settings' ) {
        $cfg['enabled']    = ! empty( $_POST['rest_enabled'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- boolean check
        $cfg['rate_limit'] = max( 1, min( 600, intval( $_POST['rate_limit'] ?? 60 ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- cast to int
        if ( NAWS_Rest_API::save_config( $cfg ) ) {
            $message = __( 'Settings saved.', 'xtx-integration-for-netatmo' );
        } else {
            $message  = __( 'The credentials were NOT saved: they could not be stored encrypted. The previously stored value is unchanged.', 'xtx-integration-for-netatmo' );
            $msg_type = 'notice-error';
        }
    }

    if ( $action === 'generate_key' ) {
        $cfg['api_key'] = NAWS_Rest_API::generate_api_key();
        if ( NAWS_Rest_API::save_config( $cfg ) ) {
            $message = __( 'New API key generated.', 'xtx-integration-for-netatmo' );
        } else {
            $message  = __( 'The credentials were NOT saved: they could not be stored encrypted. The previously stored value is unchanged.', 'xtx-integration-for-netatmo' );
            $msg_type = 'notice-error';
        }
    }

    if ( $action === 'revoke_key' ) {
        $cfg['api_key'] = '';
        NAWS_Rest_API::save_config( $cfg );
        $message  = __( 'API key revoked. The API is no longer accessible.', 'xtx-integration-for-netatmo' );
        $msg_type = 'notice-warning';
    }
}

$api_key    = NAWS_Rest_API::get_api_key();
$is_enabled = ! empty( $cfg['enabled'] );
$rate_limit = (int) ( $cfg['rate_limit'] ?? 60 );
$base_url   = rest_url( 'naws/v1' );
?>
<?php // Styles moved to assets/css/admin.css ?>

<div class="wrap naws-admin-wrap naws-api-wrap">
<h1 class="naws-admin-page-title"><span class="naws-title-icon">🔌</span> <?php esc_html_e( 'REST API', 'xtx-integration-for-netatmo' ); ?></h1>

<?php if ( $message ): ?>
<div class="notice <?php echo esc_attr( $msg_type ); ?> is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
<?php endif; ?>

<!-- ━━ Configuration ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ -->
<div class="naws-api-panel">
<h2>⚙️ <?php esc_html_e( 'Configuration', 'xtx-integration-for-netatmo' ); ?></h2>

<form method="post">
<?php wp_nonce_field( 'naws_rest_api_settings' ); ?>
<input type="hidden" name="naws_rest_action" value="save_settings">

<table class="form-table">
<tr>
    <th scope="row"><?php esc_html_e( 'Status', 'xtx-integration-for-netatmo' ); ?></th>
    <td>
        <label>
            <input type="checkbox" name="rest_enabled" value="1" <?php checked( $is_enabled ); ?>>
            <?php esc_html_e( 'Enable REST API', 'xtx-integration-for-netatmo' ); ?>
        </label>
        <span class="naws-status <?php echo $is_enabled ? 'naws-status-on' : 'naws-status-off'; ?>" style="margin-left:12px">
            <span class="naws-dot <?php echo $is_enabled ? 'naws-dot-on' : 'naws-dot-off'; ?>"></span>
            <?php echo esc_html( $is_enabled ? __( 'Active', 'xtx-integration-for-netatmo' ) : __( 'Inactive', 'xtx-integration-for-netatmo' ) ); ?>
        </span>
    </td>
</tr>
<tr>
    <th scope="row"><?php esc_html_e( 'Rate Limit', 'xtx-integration-for-netatmo' ); ?></th>
    <td>
        <input type="number" name="rate_limit" value="<?php echo esc_attr( $rate_limit ); ?>" min="1" max="600" style="width:80px">
        <span class="description"><?php esc_html_e( 'Requests per minute per API key', 'xtx-integration-for-netatmo' ); ?></span>
    </td>
</tr>
</table>

<?php submit_button( __( 'Save Settings', 'xtx-integration-for-netatmo' ), 'primary', 'submit', false ); ?>
</form>

<hr style="margin:20px 0;border-color:#e2e8f0">

<h3>🔑 <?php esc_html_e( 'API key', 'xtx-integration-for-netatmo' ); ?></h3>

<?php if ( $api_key ): ?>
<div class="naws-key-box">
    <input type="text" value="<?php echo esc_attr( $api_key ); ?>" readonly id="naws-api-key-display">
    <button type="button" class="button" onclick="nawsCopyKey()"><?php echo esc_html( _x( 'Copy', 'rest_copy', 'xtx-integration-for-netatmo' ) ); ?></button>
</div>
<p class="naws-hint">⚠️ <?php esc_html_e( 'Keep this key secret! Anyone with the key can read your weather data.', 'xtx-integration-for-netatmo' ); ?></p>

<div style="display:flex;gap:8px;margin-top:12px">
    <form method="post" style="margin:0">
        <?php wp_nonce_field( 'naws_rest_api_settings' ); ?>
        <input type="hidden" name="naws_rest_action" value="generate_key">
        <button type="submit" class="button" onclick="return confirm('<?php echo esc_js( __( 'Generate a new key? The old key will stop working immediately.', 'xtx-integration-for-netatmo' ) ); ?>')">
            🔄 <?php esc_html_e( 'Regenerate Key', 'xtx-integration-for-netatmo' ); ?>
        </button>
    </form>
    <form method="post" style="margin:0">
        <?php wp_nonce_field( 'naws_rest_api_settings' ); ?>
        <input type="hidden" name="naws_rest_action" value="revoke_key">
        <button type="submit" class="button button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'Revoke the key? All external integrations will lose access.', 'xtx-integration-for-netatmo' ) ); ?>')">
            🗑️ <?php esc_html_e( 'Revoke Key', 'xtx-integration-for-netatmo' ); ?>
        </button>
    </form>
</div>

<?php else: ?>
<p class="naws-hint"><?php esc_html_e( 'No API key has been generated yet. Create one to enable access.', 'xtx-integration-for-netatmo' ); ?></p>
<form method="post" style="margin:8px 0 0">
    <?php wp_nonce_field( 'naws_rest_api_settings' ); ?>
    <input type="hidden" name="naws_rest_action" value="generate_key">
    <button type="submit" class="button button-primary">🔑 <?php esc_html_e( 'Generate API Key', 'xtx-integration-for-netatmo' ); ?></button>
</form>
<?php endif; ?>

</div><!-- /config panel -->


<!-- ━━ Base URL ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ -->
<div class="naws-api-panel">
<h2>🌐 <?php esc_html_e( 'Base URL', 'xtx-integration-for-netatmo' ); ?></h2>
<div class="naws-code-block" id="naws-base-url"><?php echo esc_html( $base_url ); ?></div>
<p class="naws-hint"><?php esc_html_e( 'All endpoints are relative to this base URL. Send your API key in the X-NAWS-Key header (see Authentication below).', 'xtx-integration-for-netatmo' ); ?></p>
</div>


<!-- ━━ Authentication ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ -->
<div class="naws-api-panel">
<h2>🔐 <?php esc_html_e( 'Authentication', 'xtx-integration-for-netatmo' ); ?></h2>
<p style="color:#475569;font-size:13px;margin:0 0 12px"><?php esc_html_e( 'Every request must carry a valid API key — in the HTTP header, and nowhere else:', 'xtx-integration-for-netatmo' ); ?></p>

<h3><?php esc_html_e( 'HTTP header', 'xtx-integration-for-netatmo' ); ?></h3>
<div class="naws-code-block">X-NAWS-Key: <?php echo esc_html( $api_key ?: 'naws_xxxxxxxxxxxx' ); ?></div>

<p class="naws-hint">💡 <?php esc_html_e( 'The key belongs in the header so it never shows up in server logs or browser history.', 'xtx-integration-for-netatmo' ); ?></p>
<p class="naws-hint">⚠️ <?php esc_html_e( 'A key in the query string is no longer accepted: it would be written down by access logs, the Referer header, browser history and every proxy in between. Older calls of the form ?api_key=… now answer with 401.', 'xtx-integration-for-netatmo' ); ?></p>
</div>


<!-- ━━ Endpoint Reference ━━━━━━━━━━━━━━━━━━━━━━━━━━━━ -->
<div class="naws-api-panel">
<h2>📖 <?php esc_html_e( 'Endpoint Reference', 'xtx-integration-for-netatmo' ); ?></h2>

<div class="nav-tab-wrapper naws-tab-bar">
    <button type="button" class="nav-tab naws-tab nav-tab-active active" data-tab="ep-overview"><?php esc_html_e( 'Overview', 'xtx-integration-for-netatmo' ); ?></button>
    <button type="button" class="nav-tab naws-tab" data-tab="ep-station"><?php echo esc_html( _x( 'Station', 'rest_tab', 'xtx-integration-for-netatmo' ) ); ?></button>
    <button type="button" class="nav-tab naws-tab" data-tab="ep-modules"><?php echo esc_html( _x( 'Modules', 'rest_tab', 'xtx-integration-for-netatmo' ) ); ?></button>
    <button type="button" class="nav-tab naws-tab" data-tab="ep-current"><?php echo esc_html( _x( 'Current', 'rest_tab', 'xtx-integration-for-netatmo' ) ); ?></button>
    <button type="button" class="nav-tab naws-tab" data-tab="ep-readings"><?php echo esc_html( _x( 'Readings', 'rest_tab', 'xtx-integration-for-netatmo' ) ); ?></button>
    <button type="button" class="nav-tab naws-tab" data-tab="ep-daily"><?php echo esc_html( _x( 'Daily data', 'rest_tab', 'xtx-integration-for-netatmo' ) ); ?></button>
</div>

<!-- Tab: Overview -->
<div class="naws-tab-content active" id="ep-overview">
<table class="naws-ep-table">
<thead><tr><th style="width:80px"><?php esc_html_e( 'Method', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Endpoint', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th></tr></thead>
<tbody>
<tr><td><span class="naws-method">GET</span></td><td><code>/station</code></td><td><?php esc_html_e( 'Station metadata, location and unit settings', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-method">GET</span></td><td><code>/modules</code></td><td><?php esc_html_e( 'List of active modules with type and capabilities', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-method">GET</span></td><td><code>/current</code></td><td><?php esc_html_e( 'Latest sensor reading per module/parameter', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-method">GET</span></td><td><code>/readings</code></td><td><?php esc_html_e( 'Raw sensor readings with time range, grouping and filtering', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-method">GET</span></td><td><code>/daily</code></td><td><?php esc_html_e( 'Daily summary data (temperature, rain, pressure etc.)', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-method">GET</span></td><td><code>/radar/{key}</code></td><td><?php esc_html_e( 'Rain radar frames of a [naws_radar] on this site (public, no key; used by the radar player).', 'xtx-integration-for-netatmo' ); ?></td></tr>
</tbody>
</table>
<p class="naws-hint"><?php esc_html_e( 'All endpoints are read-only (GET). No data can be modified via the API.', 'xtx-integration-for-netatmo' ); ?></p>
</div>

<!-- Tab: Station -->
<div class="naws-tab-content" id="ep-station">
<h3><span class="naws-method">GET</span> <code>/station</code></h3>
<p style="color:#475569;font-size:13px"><?php esc_html_e( 'Returns station location, timezone, active module count and the unit configuration.', 'xtx-integration-for-netatmo' ); ?></p>
<p style="color:#64748b;font-size:12.5px"><strong><?php esc_html_e( 'Parameters:', 'xtx-integration-for-netatmo' ); ?></strong> —</p>
<h3><?php esc_html_e( 'Example response', 'xtx-integration-for-netatmo' ); ?></h3>
<div class="naws-code-block">{
  "<span class="s">station_id</span>":   "<span class="n">70:ee:50:xx:xx:xx</span>",
  "<span class="s">latitude</span>":     <span class="n">51.34</span>,
  "<span class="s">longitude</span>":    <span class="n">12.37</span>,
  "<span class="s">altitude</span>":     <span class="n">120</span>,
  "<span class="s">timezone</span>":     "<span class="n">Europe/Berlin</span>",
  "<span class="s">modules</span>":      <span class="n">4</span>,
  "<span class="s">units</span>": {
    "<span class="s">temperature</span>": "<span class="n">°C</span>",
    "<span class="s">rain</span>":        "<span class="n">mm</span>",
    "<span class="s">wind</span>":        "<span class="n">km/h</span>",
    "<span class="s">pressure</span>":    "<span class="n">hPa</span>"
  },
  "<span class="s">last_sync</span>":    <span class="n">1741420800</span>
}</div>
</div>

<!-- Tab: Modules -->
<div class="naws-tab-content" id="ep-modules">
<h3><span class="naws-method">GET</span> <code>/modules</code></h3>
<p style="color:#475569;font-size:13px"><?php esc_html_e( 'Returns all active modules with their Netatmo type, supported data types, firmware version and battery status.', 'xtx-integration-for-netatmo' ); ?></p>
<h3><?php esc_html_e( 'Example response', 'xtx-integration-for-netatmo' ); ?></h3>
<div class="naws-code-block">{
  "<span class="s">modules</span>": [
    {
      "<span class="s">module_id</span>":   "<span class="n">02:00:00:xx:xx:xx</span>",
      "<span class="s">module_name</span>": "<span class="n">Outdoor</span>",
      "<span class="s">display_name</span>": "<span class="n">Garden</span>",
      "<span class="s">module_type</span>": "<span class="n">NAModule1</span>",
      "<span class="s">data_types</span>":  ["<span class="n">Temperature</span>", "<span class="n">Humidity</span>"],
      "<span class="s">last_seen</span>":   <span class="n">1741420500</span>,
      "<span class="s">firmware</span>":    <span class="n">50</span>,
      "<span class="s">battery_vp</span>":  <span class="n">5432</span>
    }
  ]
}</div>
<h3><?php esc_html_e( 'Module types', 'xtx-integration-for-netatmo' ); ?></h3>
<table class="naws-ep-table">
<thead><tr><th><?php esc_html_e( 'Type', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Readings', 'xtx-integration-for-netatmo' ); ?></th></tr></thead>
<tbody>
<tr><td><code>NAMain</code></td><td><?php esc_html_e( 'Base station (indoor)', 'xtx-integration-for-netatmo' ); ?></td><td>Temperature, Humidity, CO2, Noise, Pressure</td></tr>
<tr><td><code>NAModule1</code></td><td><?php esc_html_e( 'Outdoor module', 'xtx-integration-for-netatmo' ); ?></td><td>Temperature, Humidity</td></tr>
<tr><td><code>NAModule2</code></td><td><?php esc_html_e( 'Wind gauge', 'xtx-integration-for-netatmo' ); ?></td><td>WindStrength, WindAngle, GustStrength, GustAngle</td></tr>
<tr><td><code>NAModule3</code></td><td><?php esc_html_e( 'Rain gauge', 'xtx-integration-for-netatmo' ); ?></td><td>Rain, sum_rain_1, sum_rain_24</td></tr>
<tr><td><code>NAModule4</code></td><td><?php esc_html_e( 'Additional indoor module', 'xtx-integration-for-netatmo' ); ?></td><td>Temperature, Humidity, CO2</td></tr>
</tbody>
</table>
</div>

<!-- Tab: Current -->
<div class="naws-tab-content" id="ep-current">
<h3><span class="naws-method">GET</span> <code>/current</code></h3>
<p style="color:#475569;font-size:13px"><?php esc_html_e( 'Returns the most recent reading for every parameter of every active module. Optionally filter by module_id.', 'xtx-integration-for-netatmo' ); ?></p>

<table class="naws-ep-table">
<thead><tr><th><?php esc_html_e( 'Parameter', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Type', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th></tr></thead>
<tbody>
<tr><td><span class="naws-param-tag naws-opt-tag">module_id</span></td><td>string</td><td><?php esc_html_e( 'Filter by specific module ID (optional)', 'xtx-integration-for-netatmo' ); ?></td></tr>
</tbody>
</table>

<h3><?php esc_html_e( 'Example', 'xtx-integration-for-netatmo' ); ?></h3>
<div class="naws-code-block"><span class="k">GET</span> <?php echo esc_html( $base_url ); ?>/current</div>
<div class="naws-code-block">{
  "<span class="s">count</span>": <span class="n">12</span>,
  "<span class="s">readings</span>": [
    {
      "<span class="s">module_id</span>":       "<span class="n">02:00:00:xx:xx:xx</span>",
      "<span class="s">module_name</span>":     "<span class="n">Outdoor</span>",
      "<span class="s">display_name</span>":    "<span class="n">Garden</span>",
      "<span class="s">module_type</span>":     "<span class="n">NAModule1</span>",
      "<span class="s">parameter</span>":       "<span class="n">Temperature</span>",
      "<span class="s">value</span>":           <span class="n">18.5</span>,
      "<span class="s">raw_value</span>":       <span class="n">18.5</span>,
      "<span class="s">unit</span>":            "<span class="n">°C</span>",
      "<span class="s">recorded_at</span>":     <span class="n">1741420500</span>,
      "<span class="s">recorded_at_iso</span>": "<span class="n">2025-03-08T10:15:00+00:00</span>"
    }
  ]
}</div>
</div>

<!-- Tab: Readings -->
<div class="naws-tab-content" id="ep-readings">
<h3><span class="naws-method">GET</span> <code>/readings</code></h3>
<p style="color:#475569;font-size:13px"><?php esc_html_e( 'Returns raw sensor readings from the rolling storage (typically last 90 days). Supports filtering by module, parameter and time range. Results can be grouped by hour, day, week or month.', 'xtx-integration-for-netatmo' ); ?></p>

<table class="naws-ep-table">
<thead><tr><th><?php esc_html_e( 'Parameter', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Type', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th></tr></thead>
<tbody>
<tr><td><span class="naws-param-tag naws-opt-tag">module_id</span></td><td>string</td><td>—</td><td><?php esc_html_e( 'Filter by specific module ID (optional)', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-param-tag naws-opt-tag">parameter</span></td><td>string</td><td>—</td><td><?php esc_html_e( 'Filter by parameter(s), comma-separated: Temperature, Humidity, CO2, Pressure, Rain, etc.', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-param-tag naws-opt-tag">from</span></td><td>string</td><td>-24h</td><td><?php esc_html_e( 'Start time – ISO 8601 (2025-03-01T00:00:00Z) or Unix timestamp', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-param-tag naws-opt-tag">to</span></td><td>string</td><td><?php esc_html_e( 'now', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'End time – ISO 8601 or Unix timestamp', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-param-tag naws-opt-tag">group_by</span></td><td>string</td><td>raw</td><td><?php esc_html_e( 'Grouping: raw (no grouping), hour, day, week, month', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-param-tag naws-opt-tag">limit</span></td><td>integer</td><td>1000</td><td><?php esc_html_e( 'Max results (1–5000)', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-param-tag naws-opt-tag">convert</span></td><td>boolean</td><td>true</td><td><?php esc_html_e( 'true = convert to user units (°F, inHg etc.), false = raw metric values', 'xtx-integration-for-netatmo' ); ?></td></tr>
</tbody>
</table>

<h3><?php esc_html_e( 'Examples', 'xtx-integration-for-netatmo' ); ?></h3>
<div class="naws-code-block"><span class="c">// Outdoor temperature since 1 March, grouped by hour</span>
<span class="k">GET</span> /readings?parameter=Temperature&amp;from=2025-03-01T00:00:00Z&amp;group_by=hour

<span class="c">// All readings of one module (last 24 h)</span>
<span class="k">GET</span> /readings?module_id=02:00:00:xx:xx:xx

<span class="c">// Raw values in metric units (no conversion)</span>
<span class="k">GET</span> /readings?parameter=Temperature&amp;convert=false</div>

<p class="naws-hint"><?php esc_html_e( 'If more readings match than limit allows, truncated is true. Without from you get the newest ones; with from you get the oldest ones, so you can continue with a later from. Both are sorted oldest first.', 'xtx-integration-for-netatmo' ); ?></p>

<h3><?php esc_html_e( 'Grouped response', 'xtx-integration-for-netatmo' ); ?></h3>
<p class="naws-hint"><?php esc_html_e( 'When grouping is active, each entry additionally contains min_value, max_value and data_points.', 'xtx-integration-for-netatmo' ); ?></p>
<div class="naws-code-block">{
  "<span class="s">count</span>": <span class="n">168</span>,
  "<span class="s">from</span>": "<span class="n">2025-03-01T00:00:00+00:00</span>",
  "<span class="s">to</span>":   "<span class="n">2025-03-08T00:00:00+00:00</span>",
  "<span class="s">group_by</span>": "<span class="n">hour</span>",
  "<span class="s">truncated</span>": <span class="n">false</span>,
  "<span class="s">readings</span>": [
    {
      "<span class="s">module_id</span>":       "<span class="n">02:00:00:xx:xx:xx</span>",
      "<span class="s">parameter</span>":       "<span class="n">Temperature</span>",
      "<span class="s">value</span>":           <span class="n">12.3</span>,
      "<span class="s">unit</span>":            "<span class="n">°C</span>",
      "<span class="s">recorded_at</span>":     <span class="n">1740787200</span>,
      "<span class="s">recorded_at_iso</span>": "<span class="n">2025-03-01T00:00:00+00:00</span>",
      "<span class="s">min_value</span>":       <span class="n">11.8</span>,
      "<span class="s">max_value</span>":       <span class="n">12.9</span>,
      "<span class="s">data_points</span>":     <span class="n">12</span>
    }
  ]
}</div>
</div>

<!-- Tab: Daily -->
<div class="naws-tab-content" id="ep-daily">
<h3><span class="naws-method">GET</span> <code>/daily</code></h3>
<p style="color:#475569;font-size:13px"><?php esc_html_e( 'Returns aggregated daily summary data from permanent storage. Supports grouping by day, week, month or year. Ideal for long-term charts and analysis.', 'xtx-integration-for-netatmo' ); ?></p>

<table class="naws-ep-table">
<thead><tr><th><?php esc_html_e( 'Parameter', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Type', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th></tr></thead>
<tbody>
<tr><td><span class="naws-param-tag naws-opt-tag">from</span></td><td>string</td><td><?php esc_html_e( '-30 days', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'Start date (YYYY-MM-DD)', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-param-tag naws-opt-tag">to</span></td><td>string</td><td><?php esc_html_e( 'today', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'End date (YYYY-MM-DD)', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-param-tag naws-opt-tag">fields</span></td><td>string</td><td>temp_min, temp_max, temp_avg, pressure_avg, rain_sum</td><td><?php esc_html_e( 'Comma-separated list of fields to return', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><span class="naws-param-tag naws-opt-tag">group_by</span></td><td>string</td><td>day</td><td>day, week, month, year</td></tr>
<tr><td><span class="naws-param-tag naws-opt-tag">convert</span></td><td>boolean</td><td>true</td><td><?php esc_html_e( 'true = convert to user units (°F, inHg etc.), false = raw metric values', 'xtx-integration-for-netatmo' ); ?></td></tr>
</tbody>
</table>

<h3><?php esc_html_e( 'Available fields', 'xtx-integration-for-netatmo' ); ?></h3>
<p>
<span class="naws-param-tag naws-field-tag">temp_min</span>
<span class="naws-param-tag naws-field-tag">temp_max</span>
<span class="naws-param-tag naws-field-tag">temp_avg</span>
<span class="naws-param-tag naws-field-tag">pressure_avg</span>
<span class="naws-param-tag naws-field-tag">rain_sum</span>
<span class="naws-param-tag naws-field-tag">humidity_avg</span>
<span class="naws-param-tag naws-field-tag">co2_avg</span>
<span class="naws-param-tag naws-field-tag">noise_avg</span>
<span class="naws-param-tag naws-field-tag">wind_avg</span>
<span class="naws-param-tag naws-field-tag">gust_max</span>
</p>

<p class="naws-hint"><?php esc_html_e( 'Each row names its module in module_ref, module_name, display_name and module_type. The base station row also holds the outdoor, rain and wind values; every additional indoor module has rows of its own.', 'xtx-integration-for-netatmo' ); ?></p>

<h3><?php esc_html_e( 'Example: monthly data for 2025', 'xtx-integration-for-netatmo' ); ?></h3>
<div class="naws-code-block"><span class="k">GET</span> /daily?from=2025-01-01&amp;to=2025-12-31&amp;fields=temp_avg,rain_sum&amp;group_by=month</div>
<div class="naws-code-block">{
  "<span class="s">count</span>": <span class="n">3</span>,
  "<span class="s">from</span>": "<span class="n">2025-01-01</span>",
  "<span class="s">to</span>": "<span class="n">2025-12-31</span>",
  "<span class="s">group_by</span>": "<span class="n">month</span>",
  "<span class="s">units</span>": { "<span class="s">temp_avg</span>": "<span class="n">°C</span>", "<span class="s">rain_sum</span>": "<span class="n">mm</span>" },
  "<span class="s">data</span>": [
    { "<span class="s">date</span>": "<span class="n">2025-01-01</span>", "<span class="s">module_ref</span>": "<span class="n">indoor</span>", "<span class="s">module_name</span>": "<span class="n">Indoor</span>", "<span class="s">display_name</span>": "<span class="n">Living room</span>", "<span class="s">module_type</span>": "<span class="n">NAMain</span>", "<span class="s">temp_avg</span>": <span class="n">1.8</span>, "<span class="s">rain_sum</span>": <span class="n">48.2</span> },
    { "<span class="s">date</span>": "<span class="n">2025-02-01</span>", "<span class="s">module_ref</span>": "<span class="n">indoor</span>", "<span class="s">module_name</span>": "<span class="n">Indoor</span>", "<span class="s">display_name</span>": "<span class="n">Living room</span>", "<span class="s">module_type</span>": "<span class="n">NAMain</span>", "<span class="s">temp_avg</span>": <span class="n">3.5</span>, "<span class="s">rain_sum</span>": <span class="n">35.1</span> },
    { "<span class="s">date</span>": "<span class="n">2025-03-01</span>", "<span class="s">module_ref</span>": "<span class="n">indoor</span>", "<span class="s">module_name</span>": "<span class="n">Indoor</span>", "<span class="s">display_name</span>": "<span class="n">Living room</span>", "<span class="s">module_type</span>": "<span class="n">NAMain</span>", "<span class="s">temp_avg</span>": <span class="n">8.2</span>, "<span class="s">rain_sum</span>": <span class="n">22.6</span> }
  ]
}</div>
</div>

</div><!-- /endpoints panel -->


<!-- ━━ Examples ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ -->
<div class="naws-api-panel">
<h2>🧪 <?php esc_html_e( 'Usage Examples', 'xtx-integration-for-netatmo' ); ?></h2>
<p class="naws-hint">⚠️ <?php esc_html_e( 'Call the API from a server (PHP, Python, cURL), not from a visitor\'s browser. A key in JavaScript on a public page sits in the page source, where every visitor can read it.', 'xtx-integration-for-netatmo' ); ?></p>

<div class="nav-tab-wrapper naws-tab-bar">
    <button type="button" class="nav-tab naws-tab nav-tab-active active" data-tab="ex-curl">cURL</button>
    <button type="button" class="nav-tab naws-tab" data-tab="ex-js">JavaScript</button>
    <button type="button" class="nav-tab naws-tab" data-tab="ex-php">PHP / Snippet</button>
    <button type="button" class="nav-tab naws-tab" data-tab="ex-google">Chart.js</button>
    <button type="button" class="nav-tab naws-tab" data-tab="ex-python">Python</button>
</div>

<!-- cURL -->
<div class="naws-tab-content active" id="ex-curl">
<div class="naws-code-block"><span class="c"># Fetch the current readings</span>
curl -H "<span class="s">X-NAWS-Key: <?php echo esc_html( $api_key ?: 'YOUR_API_KEY' ); ?></span>" \
     "<span class="s"><?php echo esc_html( $base_url ); ?>/current</span>"

<span class="c"># Daily data for March 2025</span>
curl -H "<span class="s">X-NAWS-Key: <?php echo esc_html( $api_key ?: 'YOUR_API_KEY' ); ?></span>" \
     "<span class="s"><?php echo esc_html( $base_url ); ?>/daily?from=2025-03-01&amp;to=2025-03-31</span>"</div>
</div>

<!-- JavaScript -->
<div class="naws-tab-content" id="ex-js">
<p class="naws-hint">⚠️ <?php esc_html_e( 'Only for pages that are not public, such as an intranet or a local dashboard: the key is visible in the page source. For a public page use the PHP example.', 'xtx-integration-for-netatmo' ); ?></p>
<div class="naws-code-block"><span class="k">const</span> API_BASE = '<span class="s"><?php echo esc_js( $base_url ); ?></span>';
<span class="k">const</span> API_KEY  = '<span class="s"><?php echo esc_js( $api_key ?: 'YOUR_API_KEY' ); ?></span>';

<span class="k">async function</span> <span class="n">fetchWeather</span>(endpoint, params = {}) {
  <span class="k">const</span> url = <span class="k">new</span> URL(API_BASE + endpoint);
  Object.entries(params).forEach(([k, v]) => url.searchParams.set(k, v));

  <span class="k">const</span> res = <span class="k">await</span> fetch(url, {
    headers: { '<span class="s">X-NAWS-Key</span>': API_KEY }
  });

  <span class="k">if</span> (!res.ok) <span class="k">throw new</span> Error(<span class="s">`HTTP ${res.status}`</span>);
  <span class="k">return</span> res.json();
}

<span class="c">// Current readings</span>
<span class="k">const</span> current = <span class="k">await</span> <span class="n">fetchWeather</span>('<span class="s">/current</span>');
console.log(current.readings);

<span class="c">// Temperature since 1 March, by hour</span>
<span class="k">const</span> temps = <span class="k">await</span> <span class="n">fetchWeather</span>('<span class="s">/readings</span>', {
  parameter: '<span class="s">Temperature</span>',
  from: '<span class="s">2025-03-01</span>',
  group_by: '<span class="s">hour</span>'
});</div>
</div>

<!-- PHP -->
<div class="naws-tab-content" id="ex-php">
<p class="naws-hint"><?php esc_html_e( 'Shows the current readings on another WordPress site. Paste the code into a snippet plugin (for example Code Snippets or WPCode) without the opening <?php line and let it run everywhere, or put it into the functions.php of a child theme. Then place [weather_now] on a page – in Elementor with the Shortcode widget, not the HTML widget. [weather_now module="Outdoor"] shows one module only.', 'xtx-integration-for-netatmo' ); ?></p>
<p style="margin:8px 0"><button type="button" class="button" id="naws-copy-snippet"><?php echo esc_html( _x( 'Copy code', 'rest_copy', 'xtx-integration-for-netatmo' ) ); ?></button></p>
<div class="naws-code-block" id="naws-snippet-code"><span class="c">// NAWS REST API – shortcode [weather_now]</span>
add_shortcode( '<span class="s">weather_now</span>', <span class="k">function</span> ( <span class="k">$atts</span> ) {
    <span class="k">$atts</span> = shortcode_atts( [ '<span class="s">module</span>' =&gt; '' ], <span class="k">$atts</span> );

    <span class="k">$base</span> = '<span class="s"><?php echo esc_html( $base_url ); ?></span>';
    <span class="k">$key</span>  = '<span class="s"><?php echo esc_html( $api_key ?: 'YOUR_API_KEY' ); ?></span>';

    <span class="c">// Cache for 5 minutes: spares the rate limit and keeps the page fast</span>
    <span class="k">$cache</span> = '<span class="s">weather_now_</span>' . md5( <span class="k">$atts</span>['<span class="s">module</span>'] );
    <span class="k">$data</span>  = get_transient( <span class="k">$cache</span> );

    <span class="k">if</span> ( <span class="k">false</span> === <span class="k">$data</span> ) {
        <span class="k">$res</span> = wp_remote_get( <span class="k">$base</span> . '<span class="s">/current</span>', [
            '<span class="s">headers</span>' =&gt; [ '<span class="s">X-NAWS-Key</span>' =&gt; <span class="k">$key</span> ],
            '<span class="s">timeout</span>' =&gt; <span class="n">10</span>,
        ] );
        <span class="k">if</span> ( is_wp_error( <span class="k">$res</span> ) || <span class="n">200</span> !== wp_remote_retrieve_response_code( <span class="k">$res</span> ) ) {
            <span class="k">return</span> '<span class="s">&lt;p&gt;Weather data is not available right now.&lt;/p&gt;</span>';
        }
        <span class="k">$data</span> = json_decode( wp_remote_retrieve_body( <span class="k">$res</span> ), <span class="k">true</span> );
        set_transient( <span class="k">$cache</span>, <span class="k">$data</span>, <span class="n">5</span> * MINUTE_IN_SECONDS );
    }

    <span class="k">$out</span> = '<span class="s">&lt;ul class="weather-now"&gt;</span>';
    <span class="k">foreach</span> ( <span class="k">$data</span>['<span class="s">readings</span>'] ?? [] <span class="k">as $r</span> ) {
        <span class="k">if</span> ( <span class="k">$atts</span>['<span class="s">module</span>'] &amp;&amp; <span class="k">$r</span>['<span class="s">module_name</span>'] !== <span class="k">$atts</span>['<span class="s">module</span>'] ) {
            <span class="k">continue</span>;
        }
        <span class="k">$out</span> .= sprintf(
            '<span class="s">&lt;li&gt;&lt;strong&gt;%s – %s:&lt;/strong&gt; %s %s&lt;/li&gt;</span>',
            esc_html( <span class="k">$r</span>['<span class="s">module_name</span>'] ),
            esc_html( <span class="k">$r</span>['<span class="s">parameter</span>'] ),
            esc_html( number_format_i18n( (float) <span class="k">$r</span>['<span class="s">value</span>'], <span class="n">1</span> ) ),
            esc_html( <span class="k">$r</span>['<span class="s">unit</span>'] )
        );
    }
    <span class="k">return</span> <span class="k">$out</span> . '<span class="s">&lt;/ul&gt;</span>';
} );</div>
</div>

<!-- Chart.js (vanilla) -->
<div class="naws-tab-content" id="ex-google">
<p class="naws-hint">⚠️ <?php esc_html_e( 'Only for pages that are not public, such as an intranet or a local dashboard: the key is visible in the page source. For a public page use the PHP example.', 'xtx-integration-for-netatmo' ); ?></p>
<div class="naws-code-block"><span class="c">&lt;!-- Chart.js: temperature curve (no external CDN) --&gt;</span>
&lt;canvas id="<span class="s">myChart</span>" width="<span class="s">800</span>" height="<span class="s">300</span>"&gt;&lt;/canvas&gt;

&lt;script&gt;
<span class="k">const</span> API = '<span class="s"><?php echo esc_js( $base_url ); ?></span>';
<span class="k">const</span> KEY = '<span class="s"><?php echo esc_js( $api_key ?: 'YOUR_API_KEY' ); ?></span>';

fetch(API + '<span class="s">/daily?fields=temp_min,temp_max&amp;from=2025-02-01&amp;to=2025-03-01</span>',
  { headers: { '<span class="s">X-NAWS-Key</span>': KEY } }
)
.<span class="k">then</span>(r => r.json())
.<span class="k">then</span>(json => {
  <span class="k">const</span> labels = json.data.<span class="k">map</span>(r => r.date);
  <span class="k">const</span> minT   = json.data.<span class="k">map</span>(r => r.temp_min);
  <span class="k">const</span> maxT   = json.data.<span class="k">map</span>(r => r.temp_max);

  <span class="k">new</span> Chart(document.getElementById('<span class="s">myChart</span>'), {
    type: '<span class="s">line</span>',
    data: {
      labels,
      datasets: [
        { label: '<span class="s">Min °C</span>', data: minT, borderColor: '<span class="s">#3b82f6</span>', fill: <span class="k">false</span> },
        { label: '<span class="s">Max °C</span>', data: maxT, borderColor: '<span class="s">#ef4444</span>', fill: <span class="k">false</span> },
      ],
    },
  });
});
&lt;/script&gt;</div>
</div>

<!-- Python -->
<div class="naws-tab-content" id="ex-python">
<div class="naws-code-block"><span class="k">import</span> requests

API_BASE = '<span class="s"><?php echo esc_html( $base_url ); ?></span>'
API_KEY  = '<span class="s"><?php echo esc_html( $api_key ?: 'YOUR_API_KEY' ); ?></span>'
HEADERS  = { '<span class="s">X-NAWS-Key</span>': API_KEY }

<span class="c"># Current readings</span>
r = requests.get(f'<span class="s">{API_BASE}/current</span>', headers=HEADERS)
<span class="k">for</span> reading <span class="k">in</span> r.json()['readings']:
    <span class="k">print</span>(f"<span class="s">{reading['parameter']}: {reading['value']} {reading['unit']}</span>")

<span class="c"># Daily data as a DataFrame (pandas)</span>
<span class="k">import</span> pandas <span class="k">as</span> pd

r = requests.get(f'<span class="s">{API_BASE}/daily</span>', headers=HEADERS, params={
    '<span class="s">from</span>': '<span class="s">2024-01-01</span>',
    '<span class="s">to</span>':   '<span class="s">2025-03-08</span>',
    '<span class="s">fields</span>': '<span class="s">temp_avg,rain_sum</span>',
})
df = pd.DataFrame(r.json()['data'])
df['date'] = pd.to_datetime(df['date'])
<span class="k">print</span>(df.describe())</div>
</div>

</div><!-- /examples panel -->


<!-- ━━ Error Codes ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ -->
<div class="naws-api-panel">
<h2>⚠️ <?php esc_html_e( 'Error Codes', 'xtx-integration-for-netatmo' ); ?></h2>
<table class="naws-ep-table">
<thead><tr><th style="width:80px"><?php esc_html_e( 'Code', 'xtx-integration-for-netatmo' ); ?></th><th style="width:200px"><?php esc_html_e( 'Error', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th></tr></thead>
<tbody>
<tr><td><code>401</code></td><td><code>naws_unauthorized</code></td><td><?php esc_html_e( 'Invalid or missing API key.', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><code>400</code></td><td><code>naws_invalid_date</code></td><td><?php esc_html_e( 'Invalid date format or parameters.', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><code>429</code></td><td><code>naws_rate_limited</code></td><td><?php esc_html_e( 'Rate limit exceeded. Wait 60 seconds.', 'xtx-integration-for-netatmo' ); ?></td></tr>
<tr><td><code>503</code></td><td><code>naws_api_not_configured</code></td><td><?php esc_html_e( 'API not configured – no key has been generated.', 'xtx-integration-for-netatmo' ); ?></td></tr>
</tbody>
</table>
</div>

</div><!-- /.wrap -->

<?php
wp_add_inline_script( 'naws-admin', '(function(){
    /* Tab switching */
    document.querySelectorAll(\'.naws-tab\').forEach(function(tab){
        tab.addEventListener(\'click\', function(){
            var panel = this.closest(\'.naws-api-panel\');
            panel.querySelectorAll(\'.naws-tab\').forEach(function(t){ t.classList.remove(\'active\', \'nav-tab-active\'); });
            panel.querySelectorAll(\'.naws-tab-content\').forEach(function(c){ c.classList.remove(\'active\'); });
            this.classList.add(\'active\', \'nav-tab-active\');
            var target = document.getElementById(this.dataset.tab);
            if(target) target.classList.add(\'active\');
        });
    });
})();
/* Copy the snippet as plain text, line by line */
(function(){
    var btn = document.getElementById(\'naws-copy-snippet\');
    var code = document.getElementById(\'naws-snippet-code\');
    if(!btn || !code) return;
    btn.addEventListener(\'click\', function(){
        navigator.clipboard.writeText(code.textContent).then(function(){
            btn.textContent = \'✓ \' + btn.textContent.replace(/^✓ /, \'\');
        });
    });
})();
/* Copy API key */
function nawsCopyKey(){
    var inp = document.getElementById(\'naws-api-key-display\');
    if(!inp) return;
    inp.select();
    navigator.clipboard.writeText(inp.value).then(function(){
        inp.style.borderColor=\'#10b981\';
        setTimeout(function(){ inp.style.borderColor=\'\'; }, 1500);
    });
}' );
?>
