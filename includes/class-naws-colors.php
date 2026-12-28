<?php
/**
 * Centralized color & appearance management for NAWS.
 *
 * Stores all configurable colors in a single option `naws_appearance`.
 * Provides CSS variable overrides via inline styles and getter methods
 * for chart colors used in PHP templates.
 *
 * @package NAWS
 * @since   1.4.0
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class NAWS_Colors {

    private static $instance = null;

    /** @var array Cached merged colors (defaults + user overrides). */
    private $colors = null;

    /** WordPress option key. */
    const OPTION_KEY = 'naws_appearance';

    /**
     * The default accent (#00d4ff) as a text colour: 1.8:1 on white is not
     * readable, this has 5.3:1. An accent an owner saved is used for text too.
     */
    const PRIMARY_TEXT = '#00758d';

    /**
     * All color defaults, grouped logically.
     * Keys map 1:1 to form field names and CSS variable suffixes.
     */
    const DEFAULTS = [
        // ── Gruppe 1: Basis-Theme ──────────────────────────────────────
        'theme_bg'            => '#ffffff',
        'theme_surface'       => '#ffffff',
        'theme_surface_alt'   => '#f8fafc',
        'theme_text'          => '#427272',
        'theme_text_dark'     => '#2d5252',
        'theme_text_darkest'  => '#1a3535',
        // Small text: both at least 4.5:1 on white and on theme_surface_alt.
        'theme_text_muted'    => '#527575',
        'theme_text_light'    => '#5b7878',
        'theme_border'        => '#e0eeee',
        'theme_shadow'        => '#28484814', // rgba(40,72,72,0.08) as 8-digit hex
        // The pointer of the live dashboard's compass. Since 2.0.2 it sits
        // on the tab "Live dashboard: wind" (see LIVE_WIND_KEYS) but keeps
        // its key, so a saved colour survives the move. The default is the
        // red live-boot.js used to hard-code — not the #ef4444 the preview
        // promised, because the frontend is what people actually saw.
        'theme_compass_needle'=> '#c0392b',

        // The dark bar above the live widget, both forecast variants and
        // the history block. It used to be three separate things: one bar
        // read --ink2 (fed from theme_text_dark), the other two carried
        // the value as a literal. The defaults are what those three
        // painted, so nothing moves until somebody changes them.
        'header_bg'           => '#2d5252',
        'header_text'         => '#ffffff',

        // Not colors, but they live on the same screen and in the same
        // option. font_family holds a NAWS_Fonts slug; font_custom is the
        // escape hatch for a family no source knows about.
        'font_family'         => 'inherit',
        'font_custom'         => '',

        // ── Gruppe 2: Akzent-Farben ────────────────────────────────────
        'accent_primary'      => '#00d4ff',
        'accent_secondary'    => '#7c3aed',
        'accent_success'      => '#10b981',
        'accent_warning'      => '#f59e0b',
        'accent_danger'       => '#ef4444',

        // ── Gruppe 3: Sensor-Kachel-Farben ─────────────────────────────
        // Temperature
        'temp_gradient_start'   => '#f59e0b',
        'temp_gradient_end'     => '#ef4444',
        'temp_bg'               => '',
        'temp_text'             => '',
        // Humidity
        'humidity_gradient_start' => '#3b82f6',
        'humidity_gradient_end'   => '#7c3aed',
        'humidity_bg'             => '',
        'humidity_text'           => '',
        // Pressure
        'pressure_gradient_start' => '#06b6d4',
        'pressure_gradient_end'   => '#3b82f6',
        'pressure_bg'             => '',
        'pressure_text'           => '',
        // CO2
        'co2_gradient_start'    => '#10b981',
        'co2_gradient_end'      => '#06b6d4',
        'co2_bg'                => '',
        'co2_text'              => '',
        // Noise
        'noise_gradient_start'  => '#8b5cf6',
        'noise_gradient_end'    => '#ec4899',
        'noise_bg'              => '',
        'noise_text'            => '',
        // Wind
        'wind_gradient_start'   => '#14b8a6',
        'wind_gradient_end'     => '#22d3ee',
        'wind_bg'               => '',
        'wind_text'             => '',
        // Rain
        'rain_gradient_start'   => '#0ea5e9',
        'rain_gradient_end'     => '#6366f1',
        'rain_bg'               => '',
        'rain_text'             => '',
        // Health
        'health_gradient_start' => '#10b981',
        'health_gradient_end'   => '#84cc16',
        'health_bg'             => '',
        'health_text'           => '',

        // ── Gruppe 4: 24h-Chart-Farben ─────────────────────────────────
        'chart_temp_outdoor'      => '#50a882',
        'chart_humidity_outdoor'  => '#3d82bf',
        'chart_temp_indoor'       => '#6491d2',
        'chart_pressure'          => '#785fc8',
        'chart_co2'               => '#4a9848',
        'chart_noise'             => '#b88030',
        'chart_wind'              => '#427272',
        'chart_gusts'             => '#649b9b',
        'chart_rain'              => '#3585b0',
        'chart_module4_temp'      => '#b464c8',
        'chart_module4_humidity'  => '#8264c8',
        'chart_module4_co2'       => '#64aa64',

        // ── Gruppe 5: Chart-Theming ────────────────────────────────────
        'chart_grid'              => '#daf0f066', // rgba(218,240,240,0.4)
        'chart_tick'              => '#527575',
        'chart_tooltip_bg'        => '#2d5252eb', // rgba(45,82,82,0.92)
        'chart_tooltip_title'     => '#a0c8c8',
        'chart_tooltip_text'      => '#ffffff',
        'chart_axis_title'        => '#5b7878',
        // The expand button on the cards of [naws_live] and [naws_history]
        // (since 2.1.3): arrow (its frame is the arrow, lightly mixed), and
        // background and arrow on hover. One set for both blocks; the live
        // card used to hover in theme_text, the history card in #2d5252.
        'chart_expand'            => '#7aa0a0',
        'chart_expand_hover_bg'   => '#2d5252',
        'chart_expand_hover_icon' => '#ffffff',

        // ── Gruppe 6: Jahresvergleich-Palette ──────────────────────────
        'history_year_1'  => '#3d9e74',
        'history_year_2'  => '#3585b0',
        'history_year_3'  => '#7055c0',
        'history_year_4'  => '#c0392b',
        'history_year_5'  => '#e67e22',
        'history_year_6'  => '#16a085',
        'history_year_7'  => '#8e44ad',
        'history_year_8'  => '#2980b9',
        'history_year_9'  => '#27ae60',
        'history_year_10' => '#d35400',
        'history_year_11' => '#1abc9c',
        'history_year_12' => '#e74c3c',
        'history_year_13' => '#f39c12',
        'history_year_14' => '#6c5ce7',
        'history_year_15' => '#00b894',

        // ── Gruppe 7: Icon-Set ─────────────────────────────────────────
        'icon_set' => 'emoji',

        // ── Gruppe 8: Icon-Farben (per Sensor) ──────────────────────────
        'icon_color_temp'     => '#50a882',
        'icon_color_humid'    => '#3d82bf',
        'icon_color_press'    => '#785fc8',
        'icon_color_wind'     => '#427272',
        'icon_color_rain'     => '#3585b0',
        'icon_color_co2'      => '#4a9848',
        'icon_color_noise'    => '#b88030',

        // ── Live-Dashboard: Windkacheln (since 2.0.2) ──────────────────
        // The compass and the wind/gust gauge of [naws_live] were drawn in
        // live-boot.js with literal colours and read no setting at all.
        // These are those literals, so nothing moves until somebody changes
        // them. The pointer is theme_compass_needle, up in the theme block.
        'live_compass_bg'     => '#f4fafa',
        'live_compass_rose'   => '#427272',
        'live_gauge_wind'     => '#427272',
        'live_gauge_gust'     => '#7aa0a0',
        'live_gauge_peak'     => '#c0392b',

        // ── Gruppe 7: Heatmap ──────────────────────────────────────────
        //
        // Zehn Stuetzpunkte einer Temperaturskala in Celsius, dazwischen
        // wird linear interpoliert. Sie haengen ausdruecklich an Celsius
        // und nicht an der angezeigten Einheit: auf einer Installation mit
        // temperature_unit = F waeren 35 Grad der Wert 95 und laegen weit
        // jenseits des oberen Endes.
        'heatmap_t_m10'   => '#6b21a8',
        'heatmap_t_m5'    => '#3b5bdb',
        'heatmap_t_0'     => '#2f9e97',
        'heatmap_t_5'     => '#3fa34d',
        'heatmap_t_10'    => '#a3c644',
        'heatmap_t_15'    => '#f2c744',
        'heatmap_t_20'    => '#f59f3c',
        'heatmap_t_25'    => '#ec6a2c',
        'heatmap_t_30'    => '#d92b2b',
        'heatmap_t_35'    => '#7f1d1d',
        'heatmap_no_data' => '#eef2f2',

        // [naws_heatmap type="rain"] (seit 2.2.1): ein trockener Tag und
        // sieben Stuetzpunkte in Millimetern. Unten eng, oben weit, weil
        // die meisten Regentage unter zwei Millimetern liegen — eine
        // gleichmaessige Skala bis 30 mm waere fast ueberall blass. Trocken
        // ist ein Sandton und nicht das Grau von heatmap_no_data: 0 mm ist
        // ein Messwert, kein fehlender. Wie die Temperaturskala haengen
        // die Stuetzpunkte an der gespeicherten Einheit (mm), nicht an der
        // angezeigten.
        'heatmap_r_dry'   => '#f4ecd8',
        'heatmap_r_0_1'   => '#d4ebf7',
        'heatmap_r_1'     => '#9dcfee',
        'heatmap_r_2'     => '#5eafe2',
        'heatmap_r_5'     => '#2b83c8',
        'heatmap_r_10'    => '#1c58a6',
        'heatmap_r_20'    => '#2a3a8c',
        'heatmap_r_30'    => '#4b1f78',

        // [naws_windrose]: five Beaufort classes of one hue from light to
        // dark (validated for step contrast), the rings behind the rays,
        // the hub that carries the calm share, and the active button of
        // the period switcher (white text on it; the hover state of the
        // other buttons borrows the same colour for text and border).
        // Starts as Beaufort 4: the lightest step that carries white text.
        'windrose_b1'   => '#86b6ef',
        'windrose_b2'   => '#5598e7',
        'windrose_b3'   => '#2a78d6',
        'windrose_b4'   => '#1c5cab',
        'windrose_b5'   => '#0d366b',
        'windrose_grid' => '#dbe3ea',
        'windrose_calm' => '#e9eff5',
        'windrose_switch' => '#1c5cab',

        // [naws_sparkline] and the widget's curves (since 2.1.0): the same
        // line colour for all quantities and a second for the widget's dark
        // scheme, the rain bars likewise, the band between daily low and
        // high, the low/high dots, and the hover bubble. The area under a
        // line is the line colour, lightly filled, and has no key. The band
        // is an opaque colour too — the WordPress colour picker (Iris) has
        // no alpha channel — filled at fixed opacity in the stylesheet.
        'sparkline_line'      => '#427272',
        'sparkline_line_dark' => '#7cc7c7',
        'sparkline_rain'      => '#3585b0',
        'sparkline_rain_dark' => '#78ace8',
        'sparkline_band'      => '#427272',
        'sparkline_dots'      => '#638a8a',
        'sparkline_tip_bg'    => '#2d5252',
        'sparkline_tip_text'  => '#ffffff',

        // [naws_forecast] (since 2.1.0): the thin bar above every card and
        // the card of today — its bar, its frame and its weekday. The
        // defaults are the colours frontend.css used to hard-code; texts,
        // frames and the card background follow the base theme.
        'forecast_bar'          => '#427272',
        'forecast_today_bar'    => '#3d9e74',
        'forecast_today_border' => '#427272',
        'forecast_today_day'    => '#2f7d5b',
        // [naws_radar] (since 2.1.3)
        'radar_station'     => '#c0392b',
        'radar_time_bg'     => '#2d5252',
        'radar_time_text'   => '#ffffff',
        'radar_forecast'    => '#dd9933',
        'radar_bar_bg'      => '#f4fafa',
        'radar_button'      => '#427272',
        'radar_button_text' => '#ffffff',
        // [naws_records] and [naws_on_this_day] (since 2.1.3). Empty means
        // the base theme: block = theme_surface, tile = theme_surface_alt,
        // value = theme_text_darkest, labels = theme_text_muted.
        'records_bg'      => '',
        'records_tile_bg' => '',
        'records_value'   => '',
        'records_label'   => '',
    ];

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {}

    /**
     * Get a single color value. Returns user-set value or default.
     */
    public static function get( $key ) {
        $all = self::get_all();
        return $all[ $key ] ?? ( self::DEFAULTS[ $key ] ?? '' );
    }

    /**
     * Get all colors, merged: user overrides + defaults for missing keys.
     */
    public static function get_all() {
        $inst = self::instance();
        if ( $inst->colors !== null ) {
            return $inst->colors;
        }
        $saved = get_option( self::OPTION_KEY, [] );
        if ( ! is_array( $saved ) ) {
            $saved = [];
        }
        $inst->colors = array_merge( self::DEFAULTS, $saved );

        // Before the header got a key of its own, the only way to recolor
        // the live widget's bar was theme_text_dark, because that is what
        // fed --ink2. Anyone who did that would see the bar snap back to
        // the default on update, so their choice is carried over once.
        if ( ! isset( $saved['header_bg'] )
            && isset( $saved['theme_text_dark'] )
            && $saved['theme_text_dark'] !== self::DEFAULTS['theme_text_dark'] ) {
            $inst->colors['header_bg'] = $saved['theme_text_dark'];
        }

        return $inst->colors;
    }

    /**
     * Get only the default values.
     */
    public static function get_defaults() {
        return self::DEFAULTS;
    }

    /**
     * Sanitize appearance input from the admin form.
     */
    public static function sanitize( $input ) {
        if ( ! is_array( $input ) ) {
            return [];
        }
        $clean = [];
        foreach ( self::DEFAULTS as $key => $default ) {
            if ( $key === 'icon_set' ) {
                $valid = [ 'emoji', 'outline', 'filled', 'minimal' ];
                $icon_set          = $input['icon_set'] ?? 'emoji';
                $clean['icon_set'] = in_array( $icon_set, $valid, true ) ? $icon_set : 'emoji';
                continue;
            }
            // The font is not a color and no hex pattern can vet it. A
            // slug has to be one NAWS_Fonts still offers, or the stylesheet
            // would name a family the browser cannot resolve.
            if ( $key === 'font_family' ) {
                $slug = (string) ( $input['font_family'] ?? 'inherit' );
                $clean['font_family'] = ( 'custom' === $slug || isset( NAWS_Fonts::available()[ $slug ] ) )
                    ? $slug : 'inherit';
                continue;
            }
            if ( $key === 'font_custom' ) {
                $clean['font_custom'] = NAWS_Fonts::sanitize_family( (string) ( $input['font_custom'] ?? '' ) );
                continue;
            }
            if ( ! isset( $input[ $key ] ) ) {
                continue; // not submitted = keep default
            }
            $val = sanitize_text_field( $input[ $key ] );
            // Allow empty string (= inherit from theme)
            if ( $val === '' ) {
                $clean[ $key ] = '';
                continue;
            }
            // Validate hex color (3, 4, 6, or 8 digit)
            if ( preg_match( '/^#([0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $val ) ) {
                $clean[ $key ] = $val;
            }
            // else: invalid value, skip (will use default)
        }
        return $clean;
    }

    /**
     * Clear the internal cache (call after saving).
     */
    public static function flush_cache() {
        $inst = self::instance();
        $inst->colors = null;
    }

    // ================================================================
    // CSS Output
    // ================================================================

    /**
     * Generate inline CSS with all CSS custom properties.
     * Applied via wp_add_inline_style().
     */
    public static function get_inline_css() {
        $c = self::get_all();
        $sensors = [ 'temp', 'humidity', 'pressure', 'co2', 'noise', 'wind', 'rain', 'health' ];

        $css = ".naws-wrap, .naws-wx, .naws-hm, .naws-sl-card {\n";

        // Basis-Theme
        $css .= "  --naws-bg: {$c['theme_bg']};\n";
        $css .= "  --naws-surface: {$c['theme_surface']};\n";
        $css .= "  --naws-surface-2: {$c['theme_surface_alt']};\n";
        $css .= "  --naws-text: {$c['theme_text']};\n";
        $css .= "  --naws-text-dark: {$c['theme_text_dark']};\n";
        $css .= "  --naws-text-darkest: {$c['theme_text_darkest']};\n";
        $css .= "  --naws-text-muted: {$c['theme_text_muted']};\n";
        $css .= "  --naws-text-light: {$c['theme_text_light']};\n";
        // The unit on the [naws_current] cards; it has no field of its own.
        $css .= "  --naws-text-subtle: {$c['theme_text_light']};\n";
        $css .= "  --naws-border: {$c['theme_border']};\n";
        $css .= "  --naws-shadow-color: {$c['theme_shadow']};\n";
        $css .= "  --naws-compass-needle: {$c['theme_compass_needle']};\n";

        // Akzent-Farben
        $css .= "  --naws-primary: {$c['accent_primary']};\n";
        $saved = get_option( self::OPTION_KEY, [] );
        // Own accent, or own (possibly dark) backgrounds: text stays as it was.
        $keep = is_array( $saved ) && ! empty( $saved['accent_primary'] );
        foreach ( [ 'theme_bg', 'theme_surface', 'theme_surface_alt' ] as $key ) {
            $keep = $keep || strtolower( $c[ $key ] ) !== self::DEFAULTS[ $key ];
        }
        $text  = $keep ? $c['accent_primary'] : self::PRIMARY_TEXT;
        $css .= "  --naws-primary-text: {$text};\n";
        $css .= "  --naws-accent: {$c['accent_secondary']};\n";
        $css .= "  --naws-success: {$c['accent_success']};\n";
        $css .= "  --naws-warning: {$c['accent_warning']};\n";
        $css .= "  --naws-danger: {$c['accent_danger']};\n";

        // Sensor-Gradient-Farben
        foreach ( $sensors as $s ) {
            $css .= "  --naws-{$s}-g1: {$c[$s . '_gradient_start']};\n";
            $css .= "  --naws-{$s}-g2: {$c[$s . '_gradient_end']};\n";
            if ( ! empty( $c[ $s . '_bg' ] ) ) {
                $css .= "  --naws-{$s}-bg: {$c[$s . '_bg']};\n";
            }
            if ( ! empty( $c[ $s . '_text' ] ) ) {
                $css .= "  --naws-{$s}-text: {$c[$s . '_text']};\n";
            }
        }

        // Chart-Theming
        $css .= "  --naws-chart-grid: {$c['chart_grid']};\n";
        $css .= "  --naws-chart-tick: {$c['chart_tick']};\n";
        $css .= "  --naws-chart-tooltip-bg: {$c['chart_tooltip_bg']};\n";
        $css .= "  --naws-chart-tooltip-title: {$c['chart_tooltip_title']};\n";
        $css .= "  --naws-chart-tooltip-text: {$c['chart_tooltip_text']};\n";
        $css .= "  --naws-chart-axis-title: {$c['chart_axis_title']};\n";

        // [naws_windrose]: windrose_b1 -> --naws-wr-b1, and so on.
        foreach ( self::WINDROSE_KEYS as $key ) {
            $css .= '  --naws-wr-' . substr( $key, 9 ) . ": {$c[ $key ]};\n";
        }

        $css .= "}\n";

        // Live-Dashboard mapping: old vars → new unified vars
        $css .= ".naws-wx {\n";
        $css .= "  --ink: {$c['theme_text']};\n";
        $css .= "  --ink2: {$c['theme_text_dark']};\n";
        $css .= "  --ink3: {$c['theme_text_darkest']};\n";
        $css .= "  --muted: {$c['theme_text_muted']};\n";
        $css .= "  --light: {$c['theme_text_light']};\n";
        $css .= "  --line: {$c['theme_border']};\n";
        $css .= "  --bg: {$c['theme_bg']};\n";
        $css .= "  --card: {$c['theme_surface']};\n";
        $css .= "  --sh: {$c['theme_shadow']};\n";

        // Live-Dashboard sensor accent colors
        $css .= "  --c-temp: {$c['chart_temp_outdoor']};\n";
        $css .= "  --c-humid: {$c['chart_humidity_outdoor']};\n";
        $css .= "  --c-press: {$c['chart_pressure']};\n";
        $css .= "  --c-co2: {$c['chart_co2']};\n";
        $css .= "  --c-noise: {$c['chart_noise']};\n";
        $css .= "  --c-wind: {$c['chart_wind']};\n";
        $css .= "  --c-rain: {$c['chart_rain']};\n";

        // Icon colors (per sensor)
        $icon_sensors = [ 'temp', 'humid', 'press', 'wind', 'rain', 'co2', 'noise' ];
        foreach ( $icon_sensors as $s ) {
            $css .= "  --naws-ico-{$s}: {$c['icon_color_' . $s]};\n";
        }

        // [naws_live] wind cards (since 2.0.2): live-boot.js draws the
        // compass and the gauge without a single colour; frontend.css paints
        // their classes from these. live_gauge_wind -> --naws-live-gauge-wind
        // and so on; the pointer reads --naws-compass-needle, set further up.
        foreach ( self::LIVE_WIND_KEYS as $key ) {
            if ( str_starts_with( $key, 'live_' ) ) {
                $css .= '  --naws-live-' . str_replace( '_', '-', substr( $key, 5 ) ) . ": {$c[ $key ]};\n";
            }
        }
        $css .= "}\n";

        // The header bar and the font reach further than the two wrappers
        // above: the history block and the standalone forecast bring their
        // own variables and never saw an override, which is exactly why
        // their bars ignored every setting. Kept as its own rule so the
        // established cascade above stays untouched.
        $css .= ".naws-wrap, .naws-wx, .naws-hm, .naws-hist, .naws-hist-modal, .naws-fc-wrap, .naws-sl-card {\n";
        $css .= "  --naws-header-bg: {$c['header_bg']};\n";
        $css .= "  --naws-header-text: {$c['header_text']};\n";
        $css .= '  --naws-font: ' . NAWS_Fonts::stack( (string) $c['font_family'], (string) $c['font_custom'] ) . ";\n";
        $css .= "}\n";

        // [naws_forecast] stands on its own, outside .naws-wrap: the base
        // theme it now follows and its four colours (since 2.1.0).
        // forecast_today_bar -> --naws-fc-today-bar and so on.
        $css .= ".naws-fc-wrap {\n";
        foreach ( [ 'surface' => 'theme_surface', 'border' => 'theme_border', 'text-dark' => 'theme_text_dark', 'text-muted' => 'theme_text_muted', 'text-light' => 'theme_text_light' ] as $var => $key ) {
            $css .= "  --naws-{$var}: {$c[ $key ]};\n";
        }
        foreach ( self::FORECAST_KEYS as $key ) {
            $css .= '  --naws-fc-' . str_replace( '_', '-', substr( $key, 9 ) ) . ": {$c[ $key ]};\n";
        }
        $css .= "}\n";

        // [naws_radar] (since 2.1.3): radar_time_bg -> --naws-radar-time-bg.
        $css .= ".naws-radar {\n";
        foreach ( self::RADAR_KEYS as $key ) {
            $css .= '  --naws-radar-' . str_replace( '_', '-', substr( $key, 6 ) ) . ": {$c[ $key ]};\n";
        }
        $css .= "}\n";

        // [naws_records], [naws_on_this_day] and [naws_sunpath] stand on
        // their own like the forecast and never saw the base theme: their
        // background stayed the fallback #fff whatever was set (2.1.3).
        // [naws_month_review] had the same gap (2.2.2).
        $css .= ".naws-rec, .naws-otd, .naws-sun, .naws-mr {\n";
        foreach ( [ 'surface' => 'theme_surface', 'surface-2' => 'theme_surface_alt', 'border' => 'theme_border', 'text' => 'theme_text', 'text-dark' => 'theme_text_dark', 'text-darkest' => 'theme_text_darkest', 'text-muted' => 'theme_text_muted', 'text-light' => 'theme_text_light' ] as $var => $key ) {
            $css .= "  --naws-{$var}: {$c[ $key ]};\n";
        }
        $css .= "}\n";

        // Their own colours, only where set — empty falls back to the base
        // theme in frontend.css. records_tile_bg -> --naws-rec-tile-bg.
        $rec = '';
        foreach ( self::RECORDS_KEYS as $key ) {
            if ( '' !== (string) $c[ $key ] ) {
                $rec .= '  --naws-rec-' . str_replace( '_', '-', substr( $key, 8 ) ) . ": {$c[ $key ]};\n";
            }
        }
        // The month review tiles follow the records tab too (2.2.2).
        if ( '' !== $rec ) {
            $css .= ".naws-rec, .naws-otd, .naws-mr {\n{$rec}}\n";
        }

        // The expand button of the live and the history cards (2.1.3):
        // chart_expand_hover_bg -> --naws-expand-hover-bg.
        $css .= ".naws-wx, .naws-hist {\n";
        foreach ( self::EXPAND_KEYS as $key ) {
            $css .= '  --naws-' . str_replace( '_', '-', substr( $key, 6 ) ) . ": {$c[ $key ]};\n";
        }
        $css .= "}\n";

        // [naws_sparkline]: its own rule, see sparkline_css().
        $css .= self::sparkline_css();

        return $css;
    }

    /**
     * The sparkline colours as variables on .naws-sl and .naws-sl-tip
     * themselves. A sparkline usually sits in theme text outside every
     * plugin wrapper, and the bubble hangs on <body>, so the variables
     * cannot come from .naws-wrap like the others. An empty value writes
     * no variable; the stylesheet's fallback, the default, applies then.
     * The Appearance page adds the same rule to its own stylesheet.
     */
    public static function sparkline_css(): string {
        $c   = self::get_all();
        $css = ".naws-sl, .naws-sl-tip {\n";
        foreach ( self::SPARKLINE_KEYS as $key ) {
            if ( (string) $c[ $key ] === '' ) {
                continue;
            }
            $css .= '  --naws-sl-' . str_replace( '_', '-', substr( $key, 10 ) ) . ": {$c[ $key ]};\n";
        }
        return $css . "}\n";
    }

    // ================================================================
    // Getter helpers for PHP templates
    // ================================================================

    /**
     * Get sensor chart colors for live.php 24h charts.
     * Returns associative array: key => hex color.
     */
    public static function get_sensor_colors() {
        $c = self::get_all();
        return [
            'Temperature'           => $c['chart_temp_outdoor'],
            'Humidity'              => $c['chart_humidity_outdoor'],
            'Temperature_indoor'    => $c['chart_temp_indoor'],
            'Pressure'              => $c['chart_pressure'],
            'CO2'                   => $c['chart_co2'],
            'Noise'                 => $c['chart_noise'],
            'WindStrength'          => $c['chart_wind'],
            'GustStrength'          => $c['chart_gusts'],
            'Rain'                  => $c['chart_rain'],
            'Temperature_module4'   => $c['chart_module4_temp'],
            'Humidity_module4'      => $c['chart_module4_humidity'],
            'CO2_module4'           => $c['chart_module4_co2'],
        ];
    }

    /**
     * Get a single sensor chart color by parameter key.
     */
    public static function get_sensor_color( $key ) {
        $colors = self::get_sensor_colors();
        return $colors[ $key ] ?? $colors['Temperature'] ?? '#427272';
    }

    /**
     * Get the 15-color year comparison palette for history.php.
     * Returns a numeric array of hex colors.
     */
    public static function get_history_palette() {
        $c = self::get_all();
        $palette = [];
        for ( $i = 1; $i <= 15; $i++ ) {
            $palette[] = $c[ "history_year_{$i}" ];
        }
        return $palette;
    }

    /**
     * The calendar years each of the 15 palette colors stands for.
     *
     * Same sum as yearColor() in history-boot.js and the dots of the heatmap:
     * the oldest year with data takes color 1, every later year the next one.
     * Past 15 years the colors repeat, so a slot then names every year with
     * data that uses it.
     *
     * @param array|null $range Row of NAWS_Database::get_daily_data_range().
     * @return array<int, string> Keys 1 to 15, e.g. "2027" or "2010 / 2025".
     */
    public static function history_year_labels( ?array $range ): array {
        $first = ! empty( $range['date_begin'] ) ? (int) substr( $range['date_begin'], 0, 4 ) : (int) gmdate( 'Y' );
        $last  = ! empty( $range['date_end'] ) ? (int) substr( $range['date_end'], 0, 4 ) : (int) gmdate( 'Y' );
        if ( $first < 2000 || $first > $last ) {
            $first = $last; // same guard as templates/history.php
        }
        $labels = [];
        for ( $i = 1; $i <= 15; $i++ ) {
            $years = [ $first + $i - 1 ];
            for ( $y = $first + $i + 14; $y <= $last; $y += 15 ) {
                $years[] = $y;
            }
            $labels[ $i ] = implode( ' / ', $years );
        }
        return $labels;
    }

    /**
     * Get chart theming colors (grid, tick, tooltip etc.).
     * Returns associative array.
     */
    public static function get_chart_theme() {
        $c = self::get_all();
        return [
            'grid'          => $c['chart_grid'],
            'tick'          => $c['chart_tick'],
            'tooltip_bg'    => $c['chart_tooltip_bg'],
            'tooltip_title' => $c['chart_tooltip_title'],
            'tooltip_text'  => $c['chart_tooltip_text'],
            'axis_title'    => $c['chart_axis_title'],
        ];
    }

    /**
     * Get the selected icon set.
     */
    public static function get_icon_set() {
        return self::get( 'icon_set' );
    }

    // ================================================================
    // Heatmap
    // ================================================================

    /** Die Stuetzpunkte der Skala in Grad Celsius, aufsteigend. */
    const HEATMAP_STOPS = [ -10, -5, 0, 5, 10, 15, 20, 25, 30, 35 ];

    /** Die Einstellungsschluessel zu HEATMAP_STOPS, in derselben Reihenfolge. */
    const HEATMAP_KEYS = [
        'heatmap_t_m10', 'heatmap_t_m5', 'heatmap_t_0', 'heatmap_t_5', 'heatmap_t_10',
        'heatmap_t_15', 'heatmap_t_20', 'heatmap_t_25', 'heatmap_t_30', 'heatmap_t_35',
    ];

    /** Die Stuetzpunkte der Regenskala in Millimetern, aufsteigend (seit 2.2.1). */
    const RAIN_HEATMAP_STOPS = [ 0.1, 1, 2, 5, 10, 20, 30 ];

    /** Die Einstellungsschluessel zu RAIN_HEATMAP_STOPS; trocken steht extra. */
    const RAIN_HEATMAP_KEYS = [
        'heatmap_r_0_1', 'heatmap_r_1', 'heatmap_r_2', 'heatmap_r_5',
        'heatmap_r_10', 'heatmap_r_20', 'heatmap_r_30',
    ];

    /** The [naws_windrose] keys, in the order the Appearance page shows them. */
    const WINDROSE_KEYS = [
        'windrose_b1', 'windrose_b2', 'windrose_b3', 'windrose_b4', 'windrose_b5',
        'windrose_grid', 'windrose_calm', 'windrose_switch',
    ];

    /**
     * The keys of the tab "Live dashboard: wind", in the order the page
     * shows them: compass first (background, rose, pointer), then the
     * gauge (wind, gusts, the day's peak gust). The pointer keeps its old
     * key from the theme group; the others are new in 2.0.2.
     */
    const LIVE_WIND_KEYS = [
        'live_compass_bg', 'live_compass_rose', 'theme_compass_needle',
        'live_gauge_wind', 'live_gauge_gust', 'live_gauge_peak',
    ];

    /** The [naws_sparkline] keys, in the order the Appearance page shows them. */
    const SPARKLINE_KEYS = [
        'sparkline_line', 'sparkline_line_dark', 'sparkline_rain', 'sparkline_rain_dark',
        'sparkline_band', 'sparkline_dots', 'sparkline_tip_bg', 'sparkline_tip_text',
    ];

    /** The [naws_forecast] keys, in the order the Appearance page shows them. */
    const FORECAST_KEYS = [
        'forecast_bar', 'forecast_today_bar', 'forecast_today_border', 'forecast_today_day',
    ];

    /** [naws_radar]: station dot, time label, forecast tag, control bar (since 2.1.3). */
    const RADAR_KEYS = [ 'radar_station', 'radar_time_bg', 'radar_time_text', 'radar_forecast', 'radar_bar_bg', 'radar_button', 'radar_button_text' ];

    /** [naws_records] and [naws_on_this_day]: block, tile, value, labels; empty = base theme (since 2.1.3). */
    const RECORDS_KEYS = [ 'records_bg', 'records_tile_bg', 'records_value', 'records_label' ];

    /** The expand button of the live and the history cards (since 2.1.3). */
    const EXPAND_KEYS = [ 'chart_expand', 'chart_expand_hover_bg', 'chart_expand_hover_icon' ];

    /**
     * Die Skala als Paare aus Temperatur und Farbe.
     *
     * Die Legende zeichnet ihren Verlauf daraus, damit sie das Bild der
     * tatsaechlich eingestellten Skala ist und nicht eine zweite, die
     * davon abweichen kann.
     *
     * @return array<int,array{0:int,1:string}>
     */
    public static function heatmap_scale() {
        $c   = self::get_all();
        $out = [];
        foreach ( self::HEATMAP_STOPS as $i => $deg ) {
            $out[] = [ $deg, $c[ self::HEATMAP_KEYS[ $i ] ] ];
        }
        return $out;
    }

    /**
     * Die Farbe einer Kachel zu einer Temperatur in Grad Celsius.
     *
     * Zwischen zwei Stuetzpunkten wird linear im RGB-Raum interpoliert,
     * damit zwoelf und dreizehn Grad sich unterscheiden statt in dieselbe
     * Stufe zu fallen. Unterhalb des ersten und oberhalb des letzten
     * Stuetzpunktes wird gekappt.
     *
     * @param float|int|string|null $celsius
     * @return string  #rrggbb
     */
    public static function heatmap_color( $celsius ) {
        $c = self::get_all();

        if ( $celsius === null || $celsius === '' || ! is_numeric( $celsius ) ) {
            return $c['heatmap_no_data'];
        }

        $v    = (float) $celsius;
        $last = count( self::HEATMAP_STOPS ) - 1;

        if ( $v <= self::HEATMAP_STOPS[0] ) {
            return $c[ self::HEATMAP_KEYS[0] ];
        }
        if ( $v >= self::HEATMAP_STOPS[ $last ] ) {
            return $c[ self::HEATMAP_KEYS[ $last ] ];
        }

        for ( $i = 0; $i < $last; $i++ ) {
            if ( $v <= self::HEATMAP_STOPS[ $i + 1 ] ) {
                $span = self::HEATMAP_STOPS[ $i + 1 ] - self::HEATMAP_STOPS[ $i ];
                $t    = ( $v - self::HEATMAP_STOPS[ $i ] ) / $span;
                return self::mix_hex( $c[ self::HEATMAP_KEYS[ $i ] ], $c[ self::HEATMAP_KEYS[ $i + 1 ] ], $t );
            }
        }

        return $c[ self::HEATMAP_KEYS[ $last ] ];
    }

    /**
     * Die Regenskala als Paare aus Millimetern und Farbe, fuer die Legende.
     * Der trockene Tag gehoert nicht dazu; er hat sein eigenes Feld.
     *
     * @return array<int,array{0:int|float,1:string}>
     */
    public static function rain_heatmap_scale() {
        $c   = self::get_all();
        $out = [];
        foreach ( self::RAIN_HEATMAP_STOPS as $i => $mm ) {
            $out[] = [ $mm, $c[ self::RAIN_HEATMAP_KEYS[ $i ] ] ];
        }
        return $out;
    }

    /**
     * Die Farbe einer Kachel zu einer Tagessumme in Millimetern.
     *
     * Kein Wert ist grau, 0 mm ist trocken, alles darueber liegt auf der
     * Skala: unter dem ersten Stuetzpunkt (0,1 mm) gekappt, damit auch ein
     * einzelner Kipp sichtbar nass ist, ueber dem letzten ebenso.
     *
     * @param float|int|string|null $mm
     * @return string  #rrggbb
     */
    public static function rain_heatmap_color( $mm ) {
        $c = self::get_all();

        if ( $mm === null || $mm === '' || ! is_numeric( $mm ) ) {
            return $c['heatmap_no_data'];
        }

        $v = (float) $mm;
        if ( $v <= 0 ) {
            return $c['heatmap_r_dry'];
        }

        $stops = self::RAIN_HEATMAP_STOPS;
        $keys  = self::RAIN_HEATMAP_KEYS;
        $last  = count( $stops ) - 1;

        if ( $v <= $stops[0] ) {
            return $c[ $keys[0] ];
        }
        if ( $v >= $stops[ $last ] ) {
            return $c[ $keys[ $last ] ];
        }
        for ( $i = 0; $i < $last; $i++ ) {
            if ( $v <= $stops[ $i + 1 ] ) {
                $t = ( $v - $stops[ $i ] ) / ( $stops[ $i + 1 ] - $stops[ $i ] );
                return self::mix_hex( $c[ $keys[ $i ] ], $c[ $keys[ $i + 1 ] ], $t );
            }
        }
        return $c[ $keys[ $last ] ];
    }

    /** Mischt zwei Hexfarben, $t von 0 (ganz $a) bis 1 (ganz $b). */
    private static function mix_hex( $a, $b, $t ) {
        $ca = self::hex_to_rgb( $a );
        $cb = self::hex_to_rgb( $b );
        return sprintf(
            '#%02x%02x%02x',
            (int) round( $ca[0] + ( $cb[0] - $ca[0] ) * $t ),
            (int) round( $ca[1] + ( $cb[1] - $ca[1] ) * $t ),
            (int) round( $ca[2] + ( $cb[2] - $ca[2] ) * $t )
        );
    }

    /**
     * #rgb, #rrggbb und #rrggbbaa zu drei Kanaelen.
     *
     * Die achtstellige Form kommt vor — theme_shadow ist eine —, und ein
     * Alphakanal gehoert nicht in die Mischung. Er faellt hier weg.
     */
    private static function hex_to_rgb( $hex ) {
        $hex = ltrim( (string) $hex, '#' );
        if ( strlen( $hex ) === 3 || strlen( $hex ) === 4 ) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if ( strlen( $hex ) < 6 || ! ctype_xdigit( substr( $hex, 0, 6 ) ) ) {
            return [ 0, 0, 0 ];
        }
        return [
            hexdec( substr( $hex, 0, 2 ) ),
            hexdec( substr( $hex, 2, 2 ) ),
            hexdec( substr( $hex, 4, 2 ) ),
        ];
    }

    // ================================================================
    // Group definitions for admin UI
    // ================================================================

    /**
     * The tabs of the Appearance page, id => label, in display order. One
     * list for the view that draws them and for the handler that returns
     * to the one that was open, so the two cannot disagree.
     */
    public static function appearance_tabs(): array {
        return [
            'theme'      => __( 'Base Theme', 'xtx-integration-for-netatmo' ),
            'icons'      => __( 'Icons', 'xtx-integration-for-netatmo' ),
            'live_wind'  => __( 'Live dashboard: wind', 'xtx-integration-for-netatmo' ),
            'chart24h'   => __( '24h Chart Colors', 'xtx-integration-for-netatmo' ),
            'charttheme' => __( 'Chart Theming', 'xtx-integration-for-netatmo' ),
            'history'    => __( 'Year Comparison Palette', 'xtx-integration-for-netatmo' ),
            'heatmap'    => __( 'Heatmap Scale', 'xtx-integration-for-netatmo' ),
            'heatmap_rain' => __( 'Heatmap Scale: precipitation', 'xtx-integration-for-netatmo' ),
            'windrose'   => __( 'Wind Rose', 'xtx-integration-for-netatmo' ),
            'sparkline'  => __( 'Sparkline', 'xtx-integration-for-netatmo' ),
            'forecast'   => __( 'Forecast', 'xtx-integration-for-netatmo' ),
            'radar'      => __( 'Rain radar', 'xtx-integration-for-netatmo' ),
            'records'    => __( 'Records', 'xtx-integration-for-netatmo' ),
        ];
    }

    /** A tab id that exists, or 'theme'. */
    public static function appearance_tab( string $id ): string {
        return array_key_exists( $id, self::appearance_tabs() ) ? $id : 'theme';
    }

    /**
     * Get color groups with their keys, for rendering the admin form.
     */
    public static function get_groups() {
        return [
            'theme' => [
                'label' => 'appearance_group_theme',
                'keys'  => [
                    'theme_bg', 'theme_surface', 'theme_surface_alt',
                    'theme_text', 'theme_text_dark', 'theme_text_darkest',
                    'theme_text_muted', 'theme_text_light',
                    'theme_border', 'theme_shadow',
                    'header_bg', 'header_text',
                ],
            ],
            'accent' => [
                'label' => 'appearance_group_accent',
                'keys'  => [
                    'accent_primary', 'accent_secondary',
                    'accent_success', 'accent_warning', 'accent_danger',
                ],
            ],
            'sensors' => [
                'label'    => 'appearance_group_sensors',
                'keys'     => [], // built dynamically
                'sensors'  => [ 'temp', 'humidity', 'pressure', 'co2', 'noise', 'wind', 'rain', 'health' ],
                'per_sensor' => [ 'gradient_start', 'gradient_end', 'bg', 'text' ],
            ],
            'chart_24h' => [
                'label' => 'appearance_group_chart_24h',
                'keys'  => [
                    'chart_temp_outdoor', 'chart_humidity_outdoor',
                    'chart_temp_indoor', 'chart_pressure',
                    'chart_co2', 'chart_noise',
                    'chart_wind', 'chart_gusts', 'chart_rain',
                    'chart_module4_temp', 'chart_module4_humidity', 'chart_module4_co2',
                ],
            ],
            'chart_theme' => [
                'label' => 'appearance_group_chart_theme',
                'keys'  => [
                    'chart_grid', 'chart_tick',
                    'chart_tooltip_bg', 'chart_tooltip_title', 'chart_tooltip_text',
                    'chart_axis_title',
                    ...self::EXPAND_KEYS,
                ],
            ],
            'history_palette' => [
                'label' => 'appearance_group_history',
                'keys'  => array_map( function( $i ) { return "history_year_{$i}"; }, range( 1, 15 ) ),
            ],
            'heatmap' => [
                'label' => 'appearance_group_heatmap',
                'keys'  => array_merge( self::HEATMAP_KEYS, [ 'heatmap_no_data' ] ),
            ],
            'heatmap_rain' => [
                'label' => 'appearance_group_heatmap_rain',
                'keys'  => array_merge( [ 'heatmap_r_dry' ], self::RAIN_HEATMAP_KEYS ),
            ],
            'windrose' => [
                'label' => 'appearance_group_windrose',
                'keys'  => self::WINDROSE_KEYS,
            ],
            'live_wind' => [
                'label' => 'appearance_group_live_wind',
                'keys'  => self::LIVE_WIND_KEYS,
            ],
            'sparkline' => [
                'label' => 'appearance_group_sparkline',
                'keys'  => self::SPARKLINE_KEYS,
            ],
            'forecast' => [
                'label' => 'appearance_group_forecast',
                'keys'  => self::FORECAST_KEYS,
            ],
            'radar'      => [
                'label' => 'appearance_group_radar',
                'keys'  => self::RADAR_KEYS,
            ],
            'records'    => [
                'label' => 'appearance_group_records',
                'keys'  => self::RECORDS_KEYS,
            ],
        ];
    }
}
