<?php
/**
 * What counts as a current station reading, and what follows from it.
 *
 *   - Rain is the amount of one five-minute report; the heavy-rain threshold
 *     is a rate in mm/h.
 *   - A reading has an age limit: max( 2 h, 3 x fetch interval ). A dead rain
 *     gauge used to show rain forever, or block the API with its 0.0.
 *   - Day or night came from the UTC day and was wrong for Sydney mornings.
 *   - The widget footer names the date when the reading is not from today.
 *
 *   php tests/test-station-freshness.php
 *
 * @package NAWS
 */
define( 'ABSPATH', __DIR__ );
define( 'NAWS_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'NAWS_TABLE_MODULES', 'naws_modules' );
define( 'ARRAY_A', 'ARRAY_A' );
date_default_timezone_set( 'UTC' ); // as WordPress does

$GLOBALS['opts']       = [];
$GLOBALS['readings']   = [];
$GLOBALS['conditions'] = [];
$GLOBALS['coords']     = [ 'latitude' => 51.34, 'longitude' => 12.37 ];
$GLOBALS['tz']         = 'Europe/Berlin';

function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function wp_timezone() { return new DateTimeZone( $GLOBALS['tz'] ); }
function wp_date( $f, $ts = null ) { $d = new DateTime( 'now', wp_timezone() ); $d->setTimestamp( $ts ?? time() ); return $d->format( $f ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( $n, $d ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_sql( $s ) { return $s; }
function absint( $n ) { return abs( (int) $n ); }
function shortcode_atts( $defaults, $atts, $tag = '' ) { return array_merge( $defaults, array_intersect_key( (array) $atts, $defaults ) ); }
function wp_enqueue_style( $h ) {}
function wp_json_encode( $v ) { return json_encode( $v ); }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_key( $s ) { return (string) $s; }
function wp_add_inline_style( $h, $css ) {}
require_once __DIR__ . '/i18n-stubs.php';

$GLOBALS['wpdb'] = new class {
    public $prefix = 'wp_';
    public function prepare( $q, ...$a ) { return $q; }
    public function get_var( $q ) { return 'latitude'; }
    public function get_row( $q, $t = null ) { return $GLOBALS['coords']; }
};

class NAWS_Colors { public static function get_inline_css() { return ''; } }
class NAWS_Database {
    public static function get_modules( $active = false ) {
        $out = [];
        foreach ( [ 'NAMain' => 'base', 'NAModule1' => 'out', 'NAModule2' => 'wind', 'NAModule3' => 'rain' ] as $type => $id ) {
            $out[] = [ 'module_type' => $type, 'module_id' => $id, 'station_id' => 'base' ];
        }
        return $out;
    }
    public static function get_latest_readings( $id = null ) { return $GLOBALS['readings'][ $id ] ?? []; }
    /** A curve of three points whose last one is $GLOBALS['curve_age'] old. */
    public static function get_readings( $args = [] ) {
        $out = [];
        foreach ( [ 7200, 3600, 0 ] as $i => $back ) {
            $out[] = [ 'recorded_at' => time() - $GLOBALS['curve_age'] - $back, 'value' => 10 + $i ];
        }
        return $out;
    }
}
class NAWS_Forecast {
    public static function get_current_conditions() { return $GLOBALS['conditions']; }
    public static function get_forecast( $days = 5 ) { return [ 'error' => 'none' ]; }
}

require_once NAWS_PLUGIN_DIR . 'includes/class-naws-helpers.php';
foreach ( [ 'sparkline', 'astro', 'weather-state', 'climate', 'calc', 'widget-data', 'shortcodes' ] as $c ) {
    require_once NAWS_PLUGIN_DIR . "includes/class-naws-{$c}.php";
}

$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

/** Readings of one module, all taken $age seconds ago. */
function taken( int $age, array $values ): array {
    $out = [];
    foreach ( $values as $p => $v ) {
        $out[] = [ 'parameter' => $p, 'value' => (string) $v, 'recorded_at' => (string) ( time() - $age ) ];
    }
    return $out;
}
function world( int $age, float $rain = 0.0 ): void {
    $GLOBALS['readings'] = [
        'base' => taken( $age, [ 'CO2' => 500 ] ),
        'out'  => taken( $age, [ 'Temperature' => 12, 'Humidity' => 60 ] ),
        'wind' => taken( $age, [ 'WindStrength' => 10, 'GustStrength' => 20, 'WindAngle' => 0 ] ),
        'rain' => taken( $age, [ 'Rain' => $rain ] ),
    ];
}

// ── Heavy rain is a rate ────────────────────────────────────────────────
$GLOBALS['conditions'] = [ 'wmo' => 3, 'is_day' => true ];
foreach ( [ '0.101' => 'rain', '0.303' => 'rain', '0.404' => 'rain_heavy', '1.0' => 'rain_heavy' ] as $mm => $state ) {
    world( 60, (float) $mm );
    check( "$mm mm in five minutes", NAWS_Weather_State::get_current()['state'], $state );
}
$GLOBALS['opts']['naws_settings'] = [ 'wx_rain_heavy' => 12 ];
world( 60, 1.0 );
check( '12 mm/h reaches a threshold of 12', NAWS_Weather_State::get_current()['state'], 'rain_heavy' );
check( 'the gauge value itself stays the amount', NAWS_Weather_State::read_station()['rain'], 1.0 );
$GLOBALS['opts'] = [];

// ── Age limit ───────────────────────────────────────────────────────────
world( 90 * 60, 0.5 );
check( '90 min old still counts', NAWS_Weather_State::read_station()['temp'], 12.0 );

world( 3 * 3600, 0.5 );
$s = NAWS_Weather_State::read_station();
check( '3 h old: temperature gone', $s['temp'], null );
check( '3 h old: humidity gone', $s['humidity'], null );
check( '3 h old: rain gone', $s['rain'], null );
check( '3 h old: wind gone', [ $s['wind'], $s['wind_avg'] ], [ null, null ] );
check( '3 h old: no measurement time', $s['ts'], null );
$GLOBALS['conditions'] = [ 'wmo' => 63, 'is_day' => true ];
check( 'a dead gauge no longer hides the API rain', NAWS_Weather_State::get_current()['state'], 'rain' );

$GLOBALS['opts']['naws_settings'] = [ 'cron_interval' => 120 ];
check( 'at 120 min interval 3 h is fine', NAWS_Weather_State::read_station()['temp'], 12.0 );
world( 7 * 3600 );
check( 'at 120 min interval 7 h is too old', NAWS_Weather_State::read_station()['temp'], null );
$GLOBALS['opts'] = [];

// ── [naws_calc] ─────────────────────────────────────────────────────────
$keys = [ 'dewpoint', 'wet_bulb', 'feels_like', 'wind_compass', 'co2_level' ];
world( 60 );
foreach ( $keys as $k ) {
    check( "calc $k, fresh", NAWS_Calc::raw( $k, [] ) !== null, true );
}
world( 3 * 3600 );
foreach ( $keys as $k ) {
    check( "calc $k, 3 h old", NAWS_Calc::raw( $k, [] ), null );
}

// ── Day or night ────────────────────────────────────────────────────────
$is_day = new ReflectionMethod( 'NAWS_Weather_State', 'is_daytime' );
$is_day->setAccessible( true );
$places = [
    'Australia/Sydney'    => [ -33.87, 151.21 ],
    'Pacific/Auckland'    => [ -36.85, 174.76 ],
    'America/Los_Angeles' => [ 34.05, -118.24 ],
    'Europe/Berlin'       => [ 52.52, 13.41 ],
    'Pacific/Kiritimati'  => [ 1.87, -157.4 ],
];
foreach ( $places as $tz => [ $lat, $lng ] ) {
    $GLOBALS['tz']     = $tz;
    $GLOBALS['coords'] = [ 'latitude' => $lat, 'longitude' => $lng ];
    // Includes the DST switch days of 2026.
    foreach ( [ '2026-01-15', '2026-03-29', '2026-04-05', '2026-07-15', '2026-09-27', '2026-10-25', '2026-11-01' ] as $date ) {
        foreach ( [ '08:00' => true, '13:00' => true, '16:00' => true, '23:30' => false, '03:00' => false ] as $clock => $want ) {
            // Morning and afternoon are light everywhere listed here, except
            // 08:00 in the northern winter, which is close to sunrise.
            if ( $clock === '08:00' && in_array( $tz, [ 'Europe/Berlin' ], true ) && ! str_starts_with( $date, '2026-07' ) ) continue;
            if ( $clock === '16:00' && $tz === 'Europe/Berlin' && ! str_starts_with( $date, '2026-07' ) && ! str_starts_with( $date, '2026-03' ) ) continue;
            $ts = ( new DateTime( "$date $clock", new DateTimeZone( $tz ) ) )->getTimestamp();
            check( "$tz $date $clock", $is_day->invoke( null, $ts ), $want );
        }
    }
}
// Polar day and polar night in Longyearbyen.
$GLOBALS['coords'] = [ 'latitude' => 78.22, 'longitude' => 15.65 ];
check( 'polar day, midnight in June', $is_day->invoke( null, gmmktime( 0, 0, 0, 6, 21, 2026 ) ), true );
check( 'polar night, noon in December', $is_day->invoke( null, gmmktime( 11, 0, 0, 12, 21, 2026 ) ), false );

// ── Widget footer ───────────────────────────────────────────────────────
$GLOBALS['opts']       = [ 'time_format' => 'H:i', 'date_format' => 'd.m.Y', 'naws_settings' => [ 'cron_interval' => 120 ] ];
$GLOBALS['conditions'] = [];
$GLOBALS['coords']     = [ 'latitude' => 51.34, 'longitude' => 12.37 ];
$sc = ( new ReflectionClass( 'NAWS_Shortcodes' ) )->newInstanceWithoutConstructor();
// A zone in which it is just after midnight, so that 30 minutes ago is
// yesterday, and one in which it is around noon.
$hour = (int) gmdate( 'G' );
$min  = (int) gmdate( 'i' );
foreach ( [ 'yesterday' => -( $hour * 60 + $min ) + 10, 'today' => -( $hour * 60 + $min ) + 720 ] as $which => $offset ) {
    $offset       = ( ( $offset + 720 ) % 1440 + 1440 ) % 1440 - 720;
    $GLOBALS['tz'] = sprintf( '%s%02d:%02d', $offset < 0 ? '-' : '+', intdiv( abs( $offset ), 60 ), abs( $offset ) % 60 );
    world( 1800 );
    $html = $sc->sc_weather_widget( [] );
    $ts   = (int) $GLOBALS['readings']['out'][0]['recorded_at'];
    $want = $which === 'today' ? wp_date( 'H:i', $ts ) : wp_date( 'd.m.Y H:i', $ts );
    check( "footer, reading from $which", str_contains( $html, "<span>$want</span>" ), true );
}

// ── A stale last-known is_day ───────────────────────────────────────────
$GLOBALS['opts']     = [];
$GLOBALS['readings'] = [];
// Polar day or night at the pole nearest to the season: the answer is fixed.
$north = (int) gmdate( 'n' ) >= 4 && (int) gmdate( 'n' ) <= 9;
$GLOBALS['coords']     = [ 'latitude' => $north ? 89.0 : -89.0, 'longitude' => 0.0 ];
$GLOBALS['conditions'] = [ 'wmo' => 0, 'is_day' => false, 'stale' => true ];
check( 'stale night does not override the day', NAWS_Weather_State::get_current()['state'], 'clear_day' );
$GLOBALS['conditions']['stale'] = false;
check( 'a fresh is_day still wins', NAWS_Weather_State::get_current()['state'], 'clear_night' );

// ── Sparkline tiles ─────────────────────────────────────────────────────
function tile_values(): array {
    $set = NAWS_Sparkline::widget_set();
    $out = [];
    foreach ( $set['chips'] as $c ) $out[ $c['key'] ] = [ $c['value'], $c['unit'] !== '', count( $c['lines'] ) ];
    return $out;
}
$GLOBALS['curve_age'] = 600;
$t = tile_values();
check( 'fresh tile shows the last point', [ $t['humidity'][0], $t['humidity'][1] ], [ '12', true ] );
$GLOBALS['curve_age'] = 20 * 3600;
$t = tile_values();
check( '20 h old tile shows no current value', $t['humidity'], [ '–', false, 2 ] );
check( 'the other line tiles neither', [ $t['pressure'][0], $t['wind'][0], $t['co2'][0] ], [ '–', '–', '–' ] );
check( 'the rain total stays', $t['rain'][0] !== '–', true );
$html = NAWS_Sparkline::render( [ 'param' => 'Temperature', 'show' => 'value' ] );
check( 'inline value of an old curve', str_contains( $html, '<span class="naws-sl-val">–</span>' ), true );
check( 'the curve itself stays', str_contains( $html, '<svg' ), true );
check( 'screen reader hears no old value as latest', str_contains( $html, 'latest –' ), true );
$tile = NAWS_Sparkline::render( [ 'param' => 'Temperature', 'layout' => 'tile' ] );
check( 'shortcode tile', str_contains( $tile, '<div class="naws-sl-tile-val">–<small></small></div>' ), true );

// ── Preview footer ──────────────────────────────────────────────────────
$appearance = file_get_contents( NAWS_PLUGIN_DIR . 'admin/views/appearance.php' );
check( 'preview footer is built like the widget\'s', str_contains( $appearance, 'NAWS_Weather_State::footer_time( $naws_prev_station[\'ts\'] )' ), true );

// ── Sunrise, sunset and day length of the site's day ────────────────────
$GLOBALS['tz']     = 'Pacific/Auckland';
$GLOBALS['coords'] = [ 'latitude' => -36.85, 'longitude' => 174.76 ];
// The sun over Auckland culminates shortly after 00:00 UTC of the local date.
$events = static function ( string $date ) { return date_sun_info( strtotime( "$date 01:00 UTC" ), -36.85, 174.76 ); };
foreach ( [ '09:00', '13:00', '23:00' ] as $clock ) {
    $ts  = ( new DateTime( "2026-03-10 $clock", wp_timezone() ) )->getTimestamp();
    $got = NAWS_Astro::sun_times( -36.85, 174.76, $ts );
    check( "sun times at $clock", $got, [ 'rise' => wp_date( 'H:i', $events( '2026-03-10' )['sunrise'] ), 'set' => wp_date( 'H:i', $events( '2026-03-10' )['sunset'] ) ] );
}
$want = $events( wp_date( 'Y-m-d' ) );
check( 'calc sunrise', NAWS_Calc::raw( 'sunrise', [] ), wp_date( 'H:i', $want['sunrise'] ) );
check( 'calc daylength', NAWS_Calc::raw( 'daylength', [] ), gmdate( 'G:i', $want['sunset'] - $want['sunrise'] ) );
check( 'calc uses the site day', str_contains( file_get_contents( NAWS_PLUGIN_DIR . 'includes/class-naws-calc.php' ), 'NAWS_Astro::sun_info_today(' ), true );

printf( "%d bestanden, %d fehlgeschlagen\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
