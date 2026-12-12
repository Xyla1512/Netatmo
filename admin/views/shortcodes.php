<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// Gather real module data for examples
$module_map = [];
foreach ( $modules as $m ) {
    $module_map[ $m['module_type'] ] = $m;
}
$outdoor_id = $module_map['NAModule1']['module_id'] ?? 'YOUR_MODULE_ID';
$indoor_id  = $module_map['NAMain']['module_id']    ?? 'YOUR_MODULE_ID';
$wind_id    = $module_map['NAModule2']['module_id'] ?? null;
$rain_id    = $module_map['NAModule3']['module_id'] ?? null;

// Fetch live values for the preview column
$latest   = NAWS_Database::get_latest_readings();
$_mod_map = [];
foreach ( $modules as $m ) { $_mod_map[ $m['module_id'] ] = $m['module_type']; }
$live_map = [];
foreach ( $latest as $r ) {
    $mtype = $_mod_map[ $r['module_id'] ] ?? '';
    if ( $mtype ) $live_map[ $mtype . '_' . $r['parameter'] ] = $r;
}
function naws_live_val( $map, $type, $param ) {
    $key = $type . '_' . $param;
    if ( ! isset( $map[ $key ] ) ) return '--';
    $val  = NAWS_Helpers::display_value( $param, floatval( $map[ $key ]['value'] ) );
    $unit = NAWS_Helpers::get_unit( $param );
    return esc_html( $val . ( $unit ? ' ' . $unit : '' ) );
}

// [ param, module_alias, module_type, lang_key ]
$value_params = [
    [ 'Temperature',      'outdoor', 'NAModule1', 'sc_param_temp_out'    ],
    [ 'Humidity',         'outdoor', 'NAModule1', 'sc_param_hum_out'     ],
    [ 'Temperature',      'indoor',  'NAMain',    'sc_param_temp_in'     ],
    [ 'Humidity',         'indoor',  'NAMain',    'sc_param_hum_in'      ],
    [ 'Pressure',         'indoor',  'NAMain',    'sc_param_pressure'    ],
    [ 'CO2',              'indoor',  'NAMain',    'sc_param_co2'         ],
    [ 'Noise',            'indoor',  'NAMain',    'sc_param_noise'       ],
    [ 'WindStrength',     'wind',    'NAModule2', 'sc_param_wind'        ],
    [ 'GustStrength',     'wind',    'NAModule2', 'sc_param_gust'        ],
    [ 'WindAngle',        'wind',    'NAModule2', 'sc_param_windangle'   ],
    [ 'Rain',             'rain',    'NAModule3', 'sc_param_rain1h'      ],
    [ 'sum_rain_24',      'rain',    'NAModule3', 'sc_param_rain24_nt'   ],
    [ 'rain_rolling_24h', 'rain',    'NAModule3', 'sc_param_rain24_roll' ],
];
?>
<?php // Styles moved to assets/css/admin.css ?>

<div class="wrap naws-admin-wrap naws-sc-page">
<h1 class="naws-admin-page-title"><span class="naws-title-icon">&#x1F4DD;</span> <?php esc_html_e( 'Shortcode Reference', 'xtx-integration-for-netatmo' ); ?></h1>
<p class="naws-sc-toolbar"><button type="button" class="button naws-sc-toggle-all" data-open="<?php esc_attr_e( 'Expand all', 'xtx-integration-for-netatmo' ); ?>" data-close="<?php esc_attr_e( 'Collapse all', 'xtx-integration-for-netatmo' ); ?>"><?php esc_html_e( 'Expand all', 'xtx-integration-for-netatmo' ); ?></button></p>

<?php /* ── naws_value ── */ ?>
<div class="naws-admin-panel naws-ref-section">
    <div class="naws-panel-header"><h2><?php esc_html_e( '⚡ [naws_value] — Single Inline Value', 'xtx-integration-for-netatmo' ); ?></h2></div>
    <div class="naws-panel-body">
    <p class="naws-section-intro"><?php esc_html_e( 'Returns a single sensor value — ideal for embedding readings directly in text, headings or custom HTML layouts.', 'xtx-integration-for-netatmo' ); ?></p>

    <details class="naws-sc-fold naws-sc-fold-section">
        <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><?php esc_html_e( 'Attributes and values', 'xtx-integration-for-netatmo' ); ?></span></summary>
        <div class="naws-sc-fold-body">

    <div class="naws-sc-card naws-sc-attrs">
        <h3><code>[naws_value]</code> &ndash; <?php esc_html_e( '[naws_value] – Attributes', 'xtx-integration-for-netatmo' ); ?></h3>
        <table class="naws-attr-table">
            <tr>
                <th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Possible values', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th>
            </tr>
            <tr><td><code>param</code></td><td><?php esc_html_e( 'Which measurement', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'See table below', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">Temperature</span></td></tr>
            <tr><td><code>module</code></td><td><?php esc_html_e( 'Which module', 'xtx-integration-for-netatmo' ); ?></td><td><code>outdoor</code> &middot; <code>indoor</code> &middot; <code>wind</code> &middot; <code>rain</code> &middot; MAC</td><td><span class="naws-tag-default">outdoor</span></td></tr>
            <tr><td><code>unit</code></td><td><?php esc_html_e( 'Append unit', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( '1 = yes · 0 = number only', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">1</span></td></tr>
            <tr><td><code>decimals</code></td><td><?php esc_html_e( 'Decimal places', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( '0 · 1 · 2 · -1 = default', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">-1</span></td></tr>
            <tr><td><code>fallback</code></td><td><?php esc_html_e( 'Text when no value available', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'Any text', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">--</span></td></tr>
            <tr><td><code>tag</code></td><td><?php esc_html_e( 'HTML wrapper tag', 'xtx-integration-for-netatmo' ); ?></td><td><code>span</code> &middot; <code>div</code> &middot; <code>p</code> &middot; <code>strong</code> &middot; <code>none</code></td><td><span class="naws-tag-default">span</span></td></tr>
            <tr><td><code>class</code></td><td><?php esc_html_e( 'CSS class on wrapper', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'Any CSS class(es)', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">&ndash;</span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_value param="Temperature" module="outdoor"]</code> &rarr; <strong><?php echo esc_html( naws_live_val( $live_map, 'NAModule1', 'Temperature' ) ); ?></strong></div>
            <div class="naws-inline-ex"><code>[naws_value param="Humidity" module="outdoor" unit="0"]</code> <?php esc_html_e( '→ number only without unit', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_value param="Pressure" decimals="0"]</code> <?php esc_html_e( '→ integer', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_value param="Temperature" tag="strong" class="my-temp"]</code> <?php esc_html_e( '→ with HTML wrapper', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_value param="rain_rolling_24h" fallback="&ndash;"]</code> <?php esc_html_e( '→ rolling 24h sum', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
    </div>

    <h3 style="font-size:14px;margin:20px 0 10px;color:#1e293b;"><?php esc_html_e( 'All available parameters for [naws_value]', 'xtx-integration-for-netatmo' ); ?></h3>
    <table class="naws-ref-table">
        <thead>
            <tr>
                <th>param=</th>
                <th>module=</th>
                <th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Unit', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Live value now', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Example shortcode', 'xtx-integration-for-netatmo' ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( $value_params as [ $param, $alias, $type, $lang_key ] ) :
            $unit = NAWS_Helpers::get_unit( in_array( $param, ['Rain','sum_rain_24','rain_rolling_24h'], true ) ? 'Rain' : $param );
            $live = esc_html( naws_live_val( $live_map, $type, $param ) );
            if ( $param === 'rain_rolling_24h' ) {
                foreach ( $modules as $mm ) {
                    if ( $mm['module_type'] === 'NAModule3' ) {
                        $rv   = NAWS_Database::get_rain_rolling_24h( $mm['module_id'] );
                        $live = $rv !== null ? esc_html( NAWS_Helpers::display_value( 'Rain', $rv ) . ' ' . $unit ) : '--';
                        break;
                    }
                }
            }
            if ( $alias === 'wind' && ! $wind_id ) continue;
            if ( $alias === 'rain' && ! $rain_id ) continue;
            $sc = '[naws_value param="' . $param . '" module="' . $alias . '"]';
        ?>
        <tr>
            <td><code><?php echo esc_html( $param ); ?></code></td>
            <td><code><?php echo esc_html( $alias ); ?></code></td>
            <td><?php echo esc_html( naws_label( $lang_key ) ); ?></td>
            <td><?php echo esc_html( $unit ?: '&ndash;' ); ?></td>
            <td><span class="naws-live-badge"><?php echo esc_html( $live ); ?></span></td>
            <td>
                <div class="naws-copy-wrap">
                    <pre><?php echo esc_html( $sc ); ?></pre>
                    <button class="naws-copy-btn" data-copy="<?php echo esc_attr( $sc ); ?>"><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
        </div>
    </details>
    </div><!-- /.naws-panel-body -->
</div>

<?php /* ── naws_calc ── */ ?>
<div class="naws-admin-panel naws-ref-section">
    <div class="naws-panel-header"><h2><?php esc_html_e( 'Computed values', 'xtx-integration-for-netatmo' ); ?></h2></div>
    <div class="naws-panel-body">
    <p class="naws-section-intro"><?php echo wp_kses_post( __( 'One shortcode for every computed value. The value goes in the <code>value</code> attribute — which of the other attributes apply depends on its kind (instant value, day class, sum or index); see the table below.', 'xtx-integration-for-netatmo' ) ); ?></p>

    <details class="naws-sc-fold naws-sc-fold-section">
        <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><?php esc_html_e( 'Attributes and values', 'xtx-integration-for-netatmo' ); ?></span></summary>
        <div class="naws-sc-fold-body">

    <div class="naws-sc-card naws-sc-attrs">
        <h3><?php esc_html_e( 'Additional attributes', 'xtx-integration-for-netatmo' ); ?></h3>
        <table class="naws-attr-table">
            <tr>
                <th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Possible values', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Applies to', 'xtx-integration-for-netatmo' ); ?></th>
            </tr>
            <tr><td><code>module</code></td><td><?php esc_html_e( 'Which module', 'xtx-integration-for-netatmo' ); ?></td><td><code>outdoor</code> &middot; <code>indoor</code> &middot; <code>wind</code> &middot; <code>rain</code> &middot; MAC</td><td><?php esc_html_e( 'instant values', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>station</code></td><td><?php esc_html_e( 'Which station to read, by module or station ID.', 'xtx-integration-for-netatmo' ); ?></td><td><code>module_id</code> / <code>station_id</code></td><td><?php esc_html_e( 'day classes, sums, index', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>period</code></td><td><?php esc_html_e( 'The date range to count or sum over.', 'xtx-integration-for-netatmo' ); ?></td><td><code>year</code> &middot; <code>month</code> &middot; <code>Nd</code> &middot; <code>all</code></td><td><?php esc_html_e( 'day classes, sums, index', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>year</code></td><td><?php esc_html_e( 'A single calendar year; overrides period when set.', 'xtx-integration-for-netatmo' ); ?></td><td><code>2024</code></td><td><?php esc_html_e( 'day classes, sums, index', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>note</code></td><td><?php esc_html_e( 'Appends a note stating how many days of the period actually carry data.', 'xtx-integration-for-netatmo' ); ?></td><td><code>1</code></td><td><?php esc_html_e( 'day classes, sums, index', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>mode</code></td><td><?php esc_html_e( 'How day classes are counted.', 'xtx-integration-for-netatmo' ); ?></td><td><code>count</code> &middot; <code>streak</code> &middot; <code>max_streak</code></td><td><?php esc_html_e( 'day classes only', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>base</code></td><td><?php esc_html_e( 'The threshold temperature the sum is measured against.', 'xtx-integration-for-netatmo' ); ?></td><td>°C</td><td><?php esc_html_e( 'sums (hdd, cdd, gdd)', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>cap</code></td><td><?php esc_html_e( 'The upper temperature the sum is capped at.', 'xtx-integration-for-netatmo' ); ?></td><td>°C</td><td><?php esc_html_e( 'sums (gdd)', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>months</code></td><td><?php esc_html_e( 'The window length of the index, in months.', 'xtx-integration-for-netatmo' ); ?></td><td><code>1</code> &middot; <code>3</code> &middot; <code>6</code> &middot; <code>12</code></td><td><?php esc_html_e( 'index only', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>unit</code></td><td><?php esc_html_e( 'Append unit', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( '1 = yes · 0 = number only', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'everything', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>decimals</code></td><td><?php esc_html_e( 'Decimal places', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( '0 · 1 · 2 · -1 = default', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'everything', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>fallback</code></td><td><?php esc_html_e( 'Text when no value available', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'Any text', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'everything', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>tag</code></td><td><?php esc_html_e( 'HTML wrapper tag', 'xtx-integration-for-netatmo' ); ?></td><td><code>span</code> &middot; <code>div</code> &middot; <code>p</code> &middot; <code>strong</code> &middot; <code>none</code></td><td><?php esc_html_e( 'everything', 'xtx-integration-for-netatmo' ); ?></td></tr>
            <tr><td><code>class</code></td><td><?php esc_html_e( 'CSS class on wrapper', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'Any CSS class(es)', 'xtx-integration-for-netatmo' ); ?></td><td><?php esc_html_e( 'everything', 'xtx-integration-for-netatmo' ); ?></td></tr>
        </table>
    </div>

    <table class="wp-list-table widefat striped naws-list-table">
        <thead>
            <tr>
                <th><?php echo esc_html( _x( 'Shortcode', 'sc_calc_col_key', 'xtx-integration-for-netatmo' ) ); ?></th>
                <th><?php esc_html_e( 'Meaning', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Right now', 'xtx-integration-for-netatmo' ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( NAWS_Calc::catalogue() as $calc_key => $calc_entry ) : ?>
            <tr>
                <td><code>[naws_calc value="<?php echo esc_attr( $calc_key ); ?>"]</code></td>
                <td><?php echo esc_html( naws_label( $calc_entry['label'] ) ); ?></td>
                <td><?php echo do_shortcode( '[naws_calc value="' . esc_attr( $calc_key ) . '" tag="none"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sc_calc() escapes its own output ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php /* Spec 8.3: the index is the one value whose worth depends on how
             long the record is, so the page says how long this record is. */ ?>
    <?php $naws_spi_basis = NAWS_Calc::spi_basis(); ?>
    <p class="naws-section-intro"><?php
        echo esc_html( sprintf(
            /* translators: 1: number of complete months of rain data, 2: the same span in full years. */ __( 'SPI data basis: %1$d complete months of gap-free rain measurement (%2$d full years). It computes from 24 months on; the customary reference is about 30 years — below that the index is a tendency rather than a measurement.', 'xtx-integration-for-netatmo' ),
            $naws_spi_basis['months'],
            $naws_spi_basis['years']
        ) );
    ?></p>
        </div>
    </details>
    </div><!-- /.naws-panel-body -->
</div>

<?php /* ── Layout Shortcodes ── */ ?>
<div class="naws-admin-panel naws-ref-section">
    <div class="naws-panel-header"><h2><?php esc_html_e( '🧩 Layout Shortcodes', 'xtx-integration-for-netatmo' ); ?></h2></div>
    <div class="naws-panel-body">
    <p class="naws-section-intro"><?php esc_html_e( 'Ready-made, complete widgets with Chart.js visualizations and automatic data refresh.', 'xtx-integration-for-netatmo' ); ?></p>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_live]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Full live dashboard with tiles, daily charts and wind rose. Automatic AJAX refresh.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Station title', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'Station name from Netatmo', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>refresh</code></td><td><?php esc_html_e( 'Auto-refresh in seconds (0 = disabled)', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">60</span></td></tr>
        </table>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_live refresh="60"]</pre><button class="naws-copy-btn" data-copy='[naws_live refresh="60"]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_history]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Interactive annual comparison charts for temperature, pressure and precipitation.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>years</code></td><td><?php esc_html_e( 'Number of comparison years', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">3</span></td></tr>
            <tr><td><code>year</code></td><td><?php esc_html_e( 'Specific year(s), e.g. "2025" or "2023,2025". Empty = all available years.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">&ndash;</span></td></tr>
            <tr><td><code>fields</code></td><td><?php esc_html_e( 'Comma-separated fields: temp_min, temp_max, temp_avg, pressure_avg, rain_sum', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">temp_min,temp_max,temp_avg</span></td></tr>
            <tr><td><code>group_by</code></td><td><?php esc_html_e( 'Grouping: day, week, month, year', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">day</span></td></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Title above the chart', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'Historical Weather Data', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>height</code></td><td><?php esc_html_e( 'Chart height in px', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">420</span></td></tr>
            <tr><td><code>show_range_picker</code></td><td><?php esc_html_e( 'Show range picker (true/false)', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">true</span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_history year="2025"]</code> &rarr; <?php echo esc_html( sprintf( /* translators: %s: year. */ __( 'only %s', 'xtx-integration-for-netatmo' ), '2025' ) ); ?></div>
            <div class="naws-inline-ex"><code>[naws_history year="2023,2025"]</code> &rarr; 2023 &amp; 2025</div>
            <div class="naws-inline-ex"><code>[naws_history fields="rain_sum" group_by="month"]</code> &rarr; <?php esc_html_e( 'precipitation per month', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_history years="3"]</pre><button class="naws-copy-btn" data-copy='[naws_history years="3"]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_heatmap]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'One year of outdoor daily average temperature as a calendar grid: months down, days across, one coloured tile per day.', 'xtx-integration-for-netatmo' ); ?> <?php esc_html_e( 'With type="rain" the same grid shows the daily precipitation, with its own colour scale and a colour of its own for dry days.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>type</code></td><td><?php esc_html_e( 'What the tiles show: temp (daily average temperature) or rain (daily precipitation)', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">temp</span></td></tr>
            <tr><td><code>year</code></td><td><?php esc_html_e( 'Year to open with. A year with no readings falls back to the current one.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'current year', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Title above the grid', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'Daily Average Temperature', 'xtx-integration-for-netatmo' ); ?> / <?php esc_html_e( 'Daily Precipitation', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>legend</code></td><td><?php esc_html_e( 'Show the colour scale below the grid (yes/no)', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">yes</span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_heatmap type="rain"]</code> &rarr; <?php esc_html_e( 'precipitation per day', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_heatmap year="2025"]</code> &rarr; <?php echo esc_html( sprintf( /* translators: %s: year. */ __( 'opens with %s', 'xtx-integration-for-netatmo' ), '2025' ) ); ?></div>
            <div class="naws-inline-ex"><code>[naws_heatmap legend="no"]</code> &rarr; <?php esc_html_e( 'without the colour scale', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_heatmap]</pre><button class="naws-copy-btn" data-copy='[naws_heatmap]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_records]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Fifteen records from the daily summary — hottest day, coldest night, wettest month, longest dry spell, strongest gust and more — each with its date, as tiles or as a table.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>year</code></td><td><?php esc_html_e( 'Records of one year only. Empty means since the first day with readings.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">&ndash;</span></td></tr>
            <tr><td><code>records</code></td><td><?php esc_html_e( 'Comma-separated keys to show, in that order: hottest_day, coldest_night, warmest_night, coldest_day, widest_range, warmest_month, coldest_month, wettest_day, wettest_month, longest_dry_spell, longest_wet_spell, strongest_gust, longest_frost, longest_heat_wave, longest_summer_run. Unknown keys are ignored.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'all', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>layout</code></td><td><?php esc_html_e( 'cards or table', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">cards</span></td></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Heading; an empty title="" leaves it out', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php echo esc_html( naws_label( 'rec_title' ) ); ?></span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_records year="2025"]</code> &rarr; <?php esc_html_e( 'the records of 2025', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_records records="hottest_day,coldest_night,wettest_day" layout="table"]</code> &rarr; <?php esc_html_e( 'three records as a table', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_records]</pre><button class="naws-copy-btn" data-copy='[naws_records]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_on_this_day]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'This calendar day in every earlier year: low, high, mean and rain, with the day’s record marked in each column. The running year is left out.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>date</code></td><td><?php esc_html_e( 'MM-DD or YYYY-MM-DD; the year only decides which years count as earlier. Anything else is today.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'today', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Heading; an empty title="" leaves it out', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php echo esc_html( naws_label( 'otd_title' ) ); ?></span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_on_this_day date="12-24"]</code> &rarr; <?php esc_html_e( 'Christmas Eve in earlier years', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_on_this_day]</pre><button class="naws-copy-btn" data-copy='[naws_on_this_day]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_month_review]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'A month in review: mean, highest and lowest temperature, rain and the strongest gust, each set against the same month in earlier years, with a headline for what stands out. Visitors page through the months with the arrows, without reloading; the address then carries ?naws_month=YYYY-MM.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>month</code></td><td><?php esc_html_e( 'A fixed month as YYYY-MM. A fixed month shows no paging bar.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'last completed month', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>years</code></td><td><?php esc_html_e( 'How many earlier years each tile compares with, 0 to 10. 0 leaves the comparison out.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">5</span></td></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Optional heading above the review', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'none', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_month_review month="2026-10"]</code> &rarr; <?php esc_html_e( 'October 2026, fixed', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_month_review years="0"]</code> &rarr; <?php esc_html_e( 'the last completed month without the comparison', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_month_review]</pre><button class="naws-copy-btn" data-copy='[naws_month_review]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item naws-cmp-builder">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_compare]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Two daily series from any modules in one chart over months and years — indoor against outdoor humidity, one room against another, temperature against rain. Values come from the daily summary, one point per day; a gap stays a gap. Two units get an axis each. Pick the series below, copy the shortcode, and check the preview.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <script type="application/json" id="naws-cmp-catalogue"><?php echo wp_json_encode( NAWS_Compare::catalogue_for_admin(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < > & hex-escaped, read by admin.js ?></script>
        <div class="naws-cmp-form">
            <?php foreach ( [ 'a' => __( 'Series A', 'xtx-integration-for-netatmo' ), 'b' => __( 'Series B', 'xtx-integration-for-netatmo' ) ] as $naws_cmp_key => $naws_cmp_label ) : ?>
            <div class="naws-cmp-row" data-series="<?php echo esc_attr( $naws_cmp_key ); ?>">
                <span class="naws-cmp-row-label"><?php echo esc_html( $naws_cmp_label ); ?></span>
                <label><span class="screen-reader-text"><?php esc_html_e( 'Module', 'xtx-integration-for-netatmo' ); ?></span><select class="naws-cmp-module"></select></label>
                <label><span class="screen-reader-text"><?php esc_html_e( 'Quantity', 'xtx-integration-for-netatmo' ); ?></span><select class="naws-cmp-qty"></select></label>
                <?php if ( $naws_cmp_key === 'b' ) : ?>
                <label class="naws-cmp-none"><input type="checkbox" class="naws-cmp-b-off"> <?php esc_html_e( 'no second series', 'xtx-integration-for-netatmo' ); ?></label>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <div class="naws-cmp-row">
                <span class="naws-cmp-row-label"><?php esc_html_e( 'Period', 'xtx-integration-for-netatmo' ); ?></span>
                <label><input type="radio" name="naws-cmp-period" value="all" checked> <?php esc_html_e( 'everything recorded', 'xtx-integration-for-netatmo' ); ?></label>
                <label><input type="radio" name="naws-cmp-period" value="from"> <?php esc_html_e( 'from', 'xtx-integration-for-netatmo' ); ?> <input type="month" class="naws-cmp-from"></label>
                <label><input type="radio" name="naws-cmp-period" value="months"> <?php esc_html_e( 'the last', 'xtx-integration-for-netatmo' ); ?> <input type="number" class="naws-cmp-months small-text" min="1" max="120" value="24"> <?php esc_html_e( 'months', 'xtx-integration-for-netatmo' ); ?></label>
            </div>
            <div class="naws-cmp-row">
                <label><span class="naws-cmp-row-label"><?php esc_html_e( 'Title', 'xtx-integration-for-netatmo' ); ?></span><input type="text" class="naws-cmp-title-in regular-text"></label>
                <label><span class="naws-cmp-row-label"><?php esc_html_e( 'Height', 'xtx-integration-for-netatmo' ); ?></span><input type="number" class="naws-cmp-height small-text" min="200" max="900" value="360"> px</label>
            </div>
        </div>
        <div class="naws-copy-wrap"><pre class="naws-cmp-code">[naws_compare]</pre><button class="naws-copy-btn naws-cmp-copy" data-copy='[naws_compare]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
        <div class="naws-cmp-preview" aria-live="polite"></div>
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>a</code>, <code>b</code></td><td><?php esc_html_e( 'The two series as module:quantity. b="" draws one series only.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">indoor:humidity, outdoor:humidity</span></td></tr>
            <tr><td><code>from</code>, <code>to</code></td><td><?php esc_html_e( 'Period as YYYY-MM or YYYY-MM-DD', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'everything recorded', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>months</code></td><td><?php esc_html_e( 'Instead of from: the last 1 to 120 months', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">—</span></td></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Optional heading above the chart', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'none', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>height</code></td><td><?php esc_html_e( 'Chart height in pixels, 200 to 900', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">360</span></td></tr>
        </table>
            </div>
        </details>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_sunpath]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'The sun on its arc over the station: sunrise, solar noon and sunset, the part of the day already travelled, and the sun where it stands. Below it the day length, the change since yesterday, and the year’s longest and shortest day. Computed from the station’s coordinates. No script: the sun stands where it stood when the page was built, so a page cache shows it until the cache is refreshed.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Heading; an empty title="" leaves it out', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php echo esc_html( naws_label( 'sun_title' ) ); ?></span></td></tr>
        </table>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_sunpath]</pre><button class="naws-copy-btn" data-copy='[naws_sunpath]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_windrose]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Where the wind comes from, how often, and how hard: one ray per compass direction, its length the share of readings from there, stacked by Beaufort class from light (centre) to strong (edge). Calm sits in the hub. Below it the main directions, mean, peak and calm share, the legend, and a table for screen readers. Built from the raw ten-minute readings; the switcher offers 7, 30 and 90 days, this year and everything recorded, all rendered on the server.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>period</code></td><td><?php esc_html_e( '7d, 30d, 90d or any number of days with a d; year for the running calendar year; all for everything recorded. Ignored when from or to is set.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">90d</span></td></tr>
            <tr><td><code>from</code>, <code>to</code></td><td><?php esc_html_e( 'A fixed range as YYYY-MM-DD, both days included. Only from runs to today, only to starts at the first reading. Turns the switcher off.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'empty', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>measure</code></td><td><?php esc_html_e( 'wind for the ten-minute mean, gust for the gusts, both for a Wind / Gusts switch.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">wind</span></td></tr>
            <tr><td><code>sectors</code></td><td><?php esc_html_e( '16 directions (N, NNE, NE …) or 8 (N, NE, E …).', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">16</span></td></tr>
            <tr><td><code>show</code></td><td><?php esc_html_e( 'Comma-separated: legend, summary, table. The table is always in the page for screen readers; naming it makes it visible.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">legend,summary</span></td></tr>
            <tr><td><code>switcher</code></td><td><?php esc_html_e( 'yes or no: the buttons for 7, 30 and 90 days, this year and everything recorded. Every period is rendered on the server; the script only swaps.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">yes</span></td></tr>
            <tr><td><code>size</code></td><td><?php esc_html_e( 'Maximum width in pixels, 200–1200; empty fills the column up to 640 px.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'empty', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Heading; an empty title="" leaves it out', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php echo esc_html( naws_label( 'wr_title' ) ); ?></span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_windrose period="year" measure="both"]</code> &rarr; <?php esc_html_e( 'this year, with a Wind / Gusts switch', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_windrose from="2026-05-01" to="2026-08-31" sectors="8" title="Summer wind"]</code> &rarr; <?php esc_html_e( 'one fixed summer, eight directions', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_windrose switcher="no" show="legend,summary,table" size="420"]</code> &rarr; <?php esc_html_e( 'one period, the table visible, 420 px wide', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_windrose]</pre><button class="naws-copy-btn" data-copy='[naws_windrose]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_sparkline]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'A curve the size of a word: how a reading got to where it is, drawn next to the number in running text. The raw readings of the last hours, or a column of the daily summary with the band between daily low and high; rain as bars. Rendered on the server as SVG; hovering shows time and value. Colours on the Appearance page, tab Sparkline.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>param</code></td><td><?php esc_html_e( 'Raw readings: Temperature, Humidity, Pressure, WindStrength, GustStrength, Rain, CO2, Noise. Daily summary: temp_avg, temp_min, temp_max, humidity_avg, pressure_avg, rain_sum, wind_avg, gust_max, co2_avg, noise_avg.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">Temperature</span></td></tr>
            <tr><td><code>hours</code></td><td><?php esc_html_e( 'Window of raw readings in hours, 1–168.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">24</span></td></tr>
            <tr><td><code>days</code></td><td><?php esc_html_e( 'Window in days from the daily summary, 2–366. For the daily columns; 30 if left out. Not allowed with a raw reading.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'empty', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>module</code></td><td><?php esc_html_e( 'outdoor, indoor, wind, rain, in-<name> or a MAC address. Left out, the module that measures the reading. Ignored with days.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'from param', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>width</code>, <code>height</code></td><td><?php esc_html_e( 'Size in pixels, width 20–600 and height 10–200. Left out, the curve is 4.6 × 1.05 em and grows with the text.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">4.6 × 1.05 em</span></td></tr>
            <tr><td><code>show</code></td><td><?php esc_html_e( 'none, value (the latest value, or the rain total, after the curve) or minmax (dots on the lowest and the highest point).', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">none</span></td></tr>
            <tr><td><code>type</code></td><td><?php esc_html_e( 'line or bars. Bars are for rain only; left out, rain gets bars and everything else a line.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'automatic', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>band</code></td><td><?php esc_html_e( 'minmax: with days and temp_avg, the band between daily low and high under the line of daily means.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'empty', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
            <tr><td><code>layout</code></td><td><?php esc_html_e( 'inline (the curve in running text), tile (a card: name, current value, low and high, a large curve) or month (daily means with the band from low to high and rain per day, with a date axis; needs no param, days 7–366).', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">inline</span></td></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Only with layout="tile": the name at the top of the card instead of the name of the quantity.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'empty', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_sparkline param="Temperature"]</code> &rarr; <?php esc_html_e( 'temperature of the last 24 hours, the size of a word', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_sparkline param="Pressure" hours="48" show="value"]</code> &rarr; <?php esc_html_e( 'pressure over two days, the latest value after it', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_sparkline param="Rain" width="120" height="24"]</code> &rarr; <?php esc_html_e( 'rain of the last day as bars, 120 × 24 pixels', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_sparkline param="temp_avg" days="30" band="minmax"]</code> &rarr; <?php esc_html_e( 'the last 30 days: daily means with the band from low to high', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_sparkline param="Temperature" layout="tile" title="Outdoor temperature"]</code> &rarr; <?php esc_html_e( 'a card: name, current value, low and high, a large curve', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_sparkline layout="month" days="32"]</code> &rarr; <?php esc_html_e( 'the last 32 days in one block: daily means with the band, rain per day, dates', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_sparkline param="Temperature"]</pre><button class="naws-copy-btn" data-copy='[naws_sparkline param="Temperature"]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_sparkline_tiles]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'The sparkline tiles side by side: one card per quantity with its name, the current value, low and high of the last hours and a large curve. Without attributes, the six tiles temperature, humidity, pressure, wind, rain and CO2. The grid wraps by itself, one below the other on a phone. A quantity whose module is missing or silent is left out.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>params</code></td><td><?php esc_html_e( 'Comma-separated, in the order of the tiles: Temperature, Humidity, Pressure, WindStrength, GustStrength, Rain, CO2, Noise.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">Temperature,Humidity,Pressure,WindStrength,Rain,CO2</span></td></tr>
            <tr><td><code>hours</code></td><td><?php esc_html_e( 'Window of raw readings in hours, 1–168.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">24</span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_sparkline_tiles]</code> &rarr; <?php esc_html_e( 'the six tiles of the last 24 hours', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_sparkline_tiles params="Temperature,Rain,WindStrength" hours="48"]</code> &rarr; <?php esc_html_e( 'three tiles over two days', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_sparkline_tiles]</pre><button class="naws-copy-btn" data-copy='[naws_sparkline_tiles]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_current]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Shows animated metric cards with the latest sensor values from all or specific modules.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>module_id</code></td><td><?php esc_html_e( 'Module MAC (empty = all modules)', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">&ndash;</span></td></tr>
            <tr><td><code>parameters</code></td><td><?php esc_html_e( 'Comma-separated parameters to filter', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">&ndash;</span></td></tr>
            <tr><td><code>layout</code></td><td><?php esc_html_e( 'Layout: grid or list', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">grid</span></td></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Optional title', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">&ndash;</span></td></tr>
            <tr><td><code>animate</code></td><td><?php esc_html_e( 'Enable animation (true/false)', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">true</span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_current layout="list"]</code> &rarr; <?php esc_html_e( 'list view', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_current parameters="Temperature,Humidity"]</code> &rarr; <?php esc_html_e( 'only temperature and humidity', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_current]</pre><button class="naws-copy-btn" data-copy='[naws_current]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_table]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Tabular view of historical readings with configurable time period and grouping.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>module_id</code></td><td><?php esc_html_e( 'Module MAC (empty = all modules)', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">&ndash;</span></td></tr>
            <tr><td><code>parameters</code></td><td><?php esc_html_e( 'Comma-separated parameters to filter', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">&ndash;</span></td></tr>
            <tr><td><code>period</code></td><td><?php esc_html_e( 'Time period, e.g. 24h, 7d, 30d', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">24h</span></td></tr>
            <tr><td><code>limit</code></td><td><?php esc_html_e( 'Max. number of records', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">100</span></td></tr>
            <tr><td><code>group_by</code></td><td><?php esc_html_e( 'Grouping: hour, day, week, month, year. Any other value lists single readings.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">hour</span></td></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Optional table title', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">&ndash;</span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_table period="7d" group_by="day"]</code> &rarr; <?php esc_html_e( '7 days, one row per day', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_table parameters="Temperature,Pressure" period="30d"]</code> &rarr; <?php esc_html_e( '30 days, two readings only', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_table period="24h"]</pre><button class="naws-copy-btn" data-copy='[naws_table period="24h"]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_infobar]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Compact info bar with calculated values (feels like, dew point) and astronomical data (rise/set, moon phase, supermoon, lunar eclipse).', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_infobar]</pre><button class="naws-copy-btn" data-copy='[naws_infobar]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_forecast]</code> &ndash; <?php esc_html_e( 'Shows a weather forecast based on station location.', 'xtx-integration-for-netatmo' ); ?></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Displays a multi-day weather forecast with temperature, precipitation, wind and weather condition. The number of days and location are configurable in the plugin settings.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr>
                <th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th>
            </tr>
            <tr><td><code>days</code></td><td><?php esc_html_e( 'Number of forecast days (1–7). Defaults to value from settings.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php echo esc_html( get_option('naws_settings', [])['forecast_days'] ?? 5 ); ?></span></td></tr>
            <tr><td><code>title</code></td><td><?php esc_html_e( 'Custom title for the forecast header.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php echo esc_html( sprintf( /* translators: %d: number of forecast days. */ __( '%d-Day Forecast', 'xtx-integration-for-netatmo' ), intval( get_option('naws_settings', [])['forecast_days'] ?? 5 ) ) ); ?></span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_forecast]</code> <?php esc_html_e( '→ Uses days and location from settings', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_forecast days="3" title="Weekend"]</code> <?php esc_html_e( '→ 3 days with custom title', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_forecast]</pre><button class="naws-copy-btn" data-copy='[naws_forecast]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_radar]</code></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Animated rain radar around the station: in Germany the Deutscher Wetterdienst (through Bright Sky, or from its map server) with the last hour and a two-hour nowcast, elsewhere RainViewer with the last two hours. Your server fetches the images and your site serves them — visitors never contact a weather service. Switch it on under Settings → Rain radar.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr><th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th><th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th></tr>
            <tr><td><code>width</code></td><td><?php esc_html_e( 'Width on the page, in px or %', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">100%</span></td></tr>
            <tr><td><code>height</code></td><td><?php esc_html_e( 'Height in px (200–1200)', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">420</span></td></tr>
            <tr><td><code>km</code></td><td><?php esc_html_e( 'Width of the map section in km (Bright Sky / DWD 50–600, RainViewer 150–1500). Applies to the longer side of the frame.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">150</span></td></tr>
            <tr><td><code>source</code></td><td><?php esc_html_e( 'auto (Bright Sky in Germany, RainViewer elsewhere), brightsky, dwd (DWD map server only) or rainviewer', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php esc_html_e( 'from the radar setting', 'xtx-integration-for-netatmo' ); ?></span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_radar height="320" km="80"]</code> &rarr; <?php esc_html_e( 'a lower frame, closer around the station', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_radar]</pre><button class="naws-copy-btn" data-copy='[naws_radar]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_weather_icon]</code> &ndash; <?php esc_html_e( 'Current weather as an animated icon', 'xtx-integration-for-netatmo' ); ?></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Shows the current weather state as an animated icon. Deliberately without a visible caption — the state is carried by the aria-label for screen readers. If the icon sits on the same page as the live dashboard it refreshes along with that page\'s polling cycle. When no state can be determined, nothing is output.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr>
                <th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th>
            </tr>
            <tr><td><code>size</code></td><td><?php esc_html_e( 'Edge length in pixels. Values below 64 are raised to 64; below that the states are no longer distinguishable.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default">96</span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_weather_icon]</code> <?php esc_html_e( '96 px, centred', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_weather_icon size="140"]</code> <?php esc_html_e( 'larger, e.g. as a header graphic', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
        <?php
        // Live preview: show what the icon looks like right now, so the page
        // also answers "is it working at all" without leaving the backend.
        if ( class_exists( 'NAWS_Weather_State' ) ) :
            $naws_sc_wx = NAWS_Weather_State::get_current();
            ?>
            <div style="margin-top:14px;display:flex;align-items:center;gap:14px;flex-wrap:wrap">
                <?php if ( $naws_sc_wx['state'] !== '' ) : ?>
                    <?php
                    // The stylesheet is enqueued by NAWS_Admin::enqueue_assets()
                    // for this page; 'naws-frontend' itself is only registered
                    // on wp_enqueue_scripts and does not exist in the admin.
                    // Literal template markup, never a kses-filtered string.
                    echo NAWS_Weather_Icons::render( $naws_sc_wx['state'], 72 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- compile-time constant SVG, see templates/weather-icon.php
                    ?>
                    <div>
                        <strong><?php echo esc_html( NAWS_Weather_Icons::label( $naws_sc_wx['state'] ) ); ?></strong><br>
                        <small style="color:#64748b">
                            <?php esc_html_e( 'Source', 'xtx-integration-for-netatmo' ); ?>:
                            <code><?php echo esc_html( $naws_sc_wx['source'] ); ?></code>
                            <?php if ( $naws_sc_wx['wmo'] !== null ) : ?>
                                &middot; WMO <?php echo intval( $naws_sc_wx['wmo'] ); ?>
                            <?php endif; ?>
                            <?php if ( $naws_sc_wx['stale'] ) : ?>
                                &middot; <?php esc_html_e( 'forecast stale, last known value', 'xtx-integration-for-netatmo' ); ?>
                            <?php endif; ?>
                        </small>
                    </div>
                <?php else : ?>
                    <small style="color:#64748b"><?php esc_html_e( 'No state determinable right now — neither station readings nor forecast are available. Nothing would be output.', 'xtx-integration-for-netatmo' ); ?></small>
                <?php endif; ?>
            </div>
        <?php endif; ?>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_weather_icon]</pre><button class="naws-copy-btn" data-copy='[naws_weather_icon]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>

    <div class="naws-sc-card naws-sc-item">
        <details class="naws-sc-fold">
            <summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_weather_widget]</code> &ndash; <?php esc_html_e( 'Compact weather widget for sidebars', 'xtx-integration-for-netatmo' ); ?></span><span class="naws-sc-fold-desc"><?php esc_html_e( 'Icon and outdoor temperature, rain and wind below that, then the forecast. Width adjustable between 250 and 500 pixels, with the contents scaling to match. A missing add-on module drops its value entirely. Rendered on page load and does not refresh by itself — the time in the footer shows its age.', 'xtx-integration-for-netatmo' ); ?></span></summary>
            <div class="naws-sc-fold-body">
        <table class="naws-attr-table" style="margin-top:10px">
            <tr>
                <th><?php esc_html_e( 'Attribute', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Description', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Default', 'xtx-integration-for-netatmo' ); ?></th>
            </tr>
            <tr><td><code>days</code></td><td><?php esc_html_e( 'Forecast length. Only 3 or 5; other values are pulled to the nearer one.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php echo intval( get_option('naws_settings', [])['wgt_days'] ?? 5 ); ?></span></td></tr>
            <tr><td><code>width</code></td><td><?php esc_html_e( 'Width in pixels, 250 to 500. Values outside that range are pulled to the nearer bound.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php echo absint( NAWS_Widget_Data::normalise_width( get_option('naws_settings', [])['wgt_width'] ?? null ) ); ?></span></td></tr>
            <tr><td><code>scheme</code></td><td><?php esc_html_e( 'Colour scheme: light, dark or transparent. Dark is the card in dark colours; transparent draws no card and takes the colours of whatever it is placed on. Anything else counts as light.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php echo esc_html( NAWS_Widget_Data::normalise_scheme( get_option('naws_settings', [])['wgt_scheme'] ?? null ) ); ?></span></td></tr>
            <tr><td><code>sparklines</code></td><td><?php esc_html_e( 'The last 24 hours as small curves: the temperature in the head, and tiles for humidity, pressure, wind, rain and CO2 with low and high. 1 shows them, 0 hides them.', 'xtx-integration-for-netatmo' ); ?></td><td><span class="naws-tag-default"><?php echo absint( ! empty( get_option( 'naws_settings', [] )['wgt_sparklines'] ) ); ?></span></td></tr>
        </table>
        <div class="naws-inline-examples">
            <div class="naws-inline-ex"><code>[naws_weather_widget]</code> <?php esc_html_e( 'uses the backend setting', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_weather_widget days="3"]</code> <?php esc_html_e( 'shorter, for very narrow columns', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_weather_widget width="400"]</code> <?php esc_html_e( 'wider, with a larger icon and larger figures', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_weather_widget scheme="dark"]</code> <?php esc_html_e( 'for a dark sidebar', 'xtx-integration-for-netatmo' ); ?></div>
            <div class="naws-inline-ex"><code>[naws_weather_widget sparklines="1"]</code> <?php esc_html_e( 'with small curves of the last 24 hours', 'xtx-integration-for-netatmo' ); ?></div>
        </div>
            </div>
        </details>
        <div class="naws-copy-wrap"><pre>[naws_weather_widget]</pre><button class="naws-copy-btn" data-copy='[naws_weather_widget]'><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button></div>
    </div>
    </div><!-- /.naws-panel-body -->
</div>

<?php /* ── Module IDs ── */ ?>
<div class="naws-admin-panel naws-ref-section">
    <div class="naws-panel-header"><h2><?php esc_html_e( '📡 Available Modules (current installation)', 'xtx-integration-for-netatmo' ); ?></h2></div>
    <div class="naws-panel-body">
    <p class="naws-section-intro"><?php esc_html_e( 'These module IDs can be used directly in shortcodes as module_id= or module="MAC-address".', 'xtx-integration-for-netatmo' ); ?></p>
    <table class="naws-ref-table">
        <thead>
            <tr>
                <th><?php esc_html_e( 'Modules', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Type', 'xtx-integration-for-netatmo' ); ?></th>
                <th><?php esc_html_e( 'Alias', 'xtx-integration-for-netatmo' ); ?></th>
                <th>module_id (MAC)</th>
                <th><?php esc_html_e( 'Active', 'xtx-integration-for-netatmo' ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php
// phpcs:disable PluginCheck.CodeAnalysis.VariableAnalysis.NonPrefixedVariableFound
        $alias_map = [ 'NAModule1'=>'outdoor', 'NAMain'=>'indoor', 'NAModule2'=>'wind', 'NAModule3'=>'rain', 'NAModule4'=>'(MAC)' ];
        foreach ( $modules as $m ) :
            $alias = $alias_map[ $m['module_type'] ] ?? '(MAC)';
        ?>
        <tr>
            <td><?php echo esc_html( NAWS_Helpers::display_name( $m ) ); ?></td>
            <td><code><?php echo esc_html( $m['module_type'] ); ?></code></td>
            <td><code><?php echo esc_html( $alias ); ?></code></td>
            <td>
                <div class="naws-copy-wrap">
                    <pre style="font-size:11px"><?php echo esc_html( $m['module_id'] ); ?></pre>
                    <button class="naws-copy-btn" data-copy="<?php echo esc_attr( $m['module_id'] ); ?>"><?php echo esc_html( _x( 'Copy', 'sc_copy', 'xtx-integration-for-netatmo' ) ); ?></button>
                </div>
            </td>
            <td><?php echo $m['is_active'] ? '&#x2705;' : '&#x274C;'; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div><!-- /.naws-panel-body -->
</div>

</div>

<?php
wp_add_inline_script( 'naws-admin', <<<'EOJS'
(function(){
    var copyLabel   = nawsAdmin.strings.sc_copy;
    var copiedLabel = nawsAdmin.strings.sc_copied;
    document.querySelectorAll('.naws-copy-btn').forEach(function(btn){
        btn.addEventListener('click',function(){
            navigator.clipboard.writeText(this.dataset.copy).then(function(){
                btn.textContent=copiedLabel; btn.classList.add('copied');
                setTimeout(function(){ btn.textContent=copyLabel; btn.classList.remove('copied'); },2000);
            });
        });
    });
}());
EOJS
);
?>
