<?php
/**
 * The pressure trend of [naws_live], the stale limit and the timestamp of the
 * rolling rain sum.
 *
 * The trend compared the newest pressure reading of any module with the newest
 * one older than three hours, however old both were: after a gap it compared
 * yesterday with today and called it "falling". It also printed "+1.1 hPa" on
 * a German inHg page. The rolling rain sum was stamped with time(), so a
 * station with a rain gauge never looked outdated.
 *
 *   php tests/test-pressure-trend.php
 *
 * @package NAWS
 */
define( 'ABSPATH', __DIR__ );
define( 'NAWS_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'NAWS_TABLE_READINGS', 'naws_readings' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['opts'] = [];
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( $n, $d, ',', '.' ); }
function add_action( ...$a ) {}
function check_ajax_referer( ...$a ) {}
function nocache_headers() {}
function sanitize_text_field( $s ) { return (string) $s; }
function wp_unslash( $s ) { return $s; }
function wp_send_json_success( $d = null ) { $GLOBALS['sent'] = $d; }
require_once __DIR__ . '/i18n-stubs.php';

/** Readings table: [ module_id, parameter, value (hPa), recorded_at ]. */
class NAWS_Test_Wpdb {
    public $prefix = 'wp_';
    public $rows = [];
    public function prepare( $q, ...$a ) { return [ $q, $a ]; }
    public function get_row( $p ) {
        [ $q, $a ] = $p;
        if ( strpos( $q, 'BETWEEN' ) !== false ) {
            [ $mod, $param, $from, $to, $target ] = $a;
            $hit = array_filter( $this->rows, fn( $r ) => $r[0] === $mod && $r[1] === $param && $r[3] >= $from && $r[3] <= $to );
            usort( $hit, fn( $x, $y ) => abs( $x[3] - $target ) <=> abs( $y[3] - $target ) );
        } else {
            [ $param, $since ] = $a;
            $hit = array_filter( $this->rows, fn( $r ) => $r[1] === $param && $r[3] >= $since );
            usort( $hit, fn( $x, $y ) => $y[3] <=> $x[3] );
        }
        $r = reset( $hit );
        return $r ? [ 'module_id' => $r[0], 'value' => (string) $r[2], 'recorded_at' => (string) $r[3] ] : null;
    }
}
$GLOBALS['wpdb'] = $wpdb = new NAWS_Test_Wpdb();

class NAWS_Database {
    public static $latest = [];
    public static function get_latest_readings( $m = null ) { return self::$latest; }
    public static function get_modules( $a = false ) {
        return [ [ 'module_id' => 'm4', 'module_type' => 'NAModule4', 'module_name' => 'Gast', 'is_active' => 1 ],
            [ 'module_id' => '05:00:00:03:9d:88', 'module_type' => 'NAModule3', 'module_name' => 'Regen', 'is_active' => 1 ] ];
    }
    public static function get_rain_rolling_24h( $m ) { return 4.2; }
}

require_once NAWS_PLUGIN_DIR . 'includes/class-naws-helpers.php';
require_once NAWS_PLUGIN_DIR . 'includes/class-naws-ajax.php';

$fail = 0;
function check( $name, $got, $want ) {
    global $fail;
    if ( $got === $want ) { printf( "  ok    %s\n", $name ); return; }
    $fail++;
    printf( "  FAIL  %s\n          erwartet %s\n          ist      %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
if ( ! method_exists( 'NAWS_Helpers', 'pressure_trend' ) || ! method_exists( 'NAWS_Helpers', 'stale_after_minutes' ) ) {
    echo "FAIL  NAWS_Helpers has no pressure_trend()/stale_after_minutes()\n";
    exit( 1 );
}

$now = 1800000000;
/** What get_latest_readings() would answer: the newest row per module and parameter, modules in table order. */
function latest_of( array $rows ): array {
    $out = [];
    foreach ( $rows as [ $mod, $param, $value, $ts ] ) {
        if ( ! isset( $out[ "$mod|$param" ] ) || $ts > (int) $out[ "$mod|$param" ]['recorded_at'] ) {
            $out[ "$mod|$param" ] = [ 'module_id' => $mod, 'parameter' => $param, 'value' => (string) $value, 'recorded_at' => (string) $ts ];
        }
    }
    return array_values( $out );
}
$t   = static function ( array $rows ) use ( $wpdb, $now ) { $wpdb->rows = $rows; NAWS_Database::$latest = latest_of( $rows ); return NAWS_Helpers::pressure_trend( $now ); };
$h   = 3600;

check( 'rising against the reading 3 h ago',
    $t( [ [ 'a', 'Pressure', 1015.0, $now - 300 ], [ 'a', 'Pressure', 1012.0, $now - 3 * $h - 300 ] ] ),
    [ 'trend' => 'up', 'diff' => 3.0 ] );
check( 'a gap: the only older value is from yesterday -> no trend',
    $t( [ [ 'a', 'Pressure', 1015.0, $now - 300 ], [ 'a', 'Pressure', 990.0, $now - 26 * $h ] ] ), null );
check( 'the newest value itself is stale -> no trend',
    $t( [ [ 'a', 'Pressure', 1015.0, $now - 5 * $h ], [ 'a', 'Pressure', 1012.0, $now - 8 * $h ] ] ), null );
check( 'another module is not compared',
    $t( [ [ 'a', 'Pressure', 1015.0, $now - 300 ], [ 'b', 'Pressure', 1000.0, $now - 3 * $h ] ] ), null );
check( 'another parameter is not compared',
    $t( [ [ 'a', 'Pressure', 1015.0, $now - 300 ], [ 'a', 'AbsolutePressure', 970.0, $now - 3 * $h ] ] ), null );
check( 'AbsolutePressure as fallback, with itself',
    $t( [ [ 'a', 'AbsolutePressure', 970.0, $now - 300 ], [ 'a', 'AbsolutePressure', 973.0, $now - 3 * $h ] ] ),
    [ 'trend' => 'down', 'diff' => -3.0 ] );
// Two base stations: the card shows the first Pressure row of the response,
// and the trend is that station's, although the other one reported later.
$two = [
    [ 'a', 'Pressure', 1015.0, $now - 600 ], [ 'a', 'Pressure', 1012.0, $now - 3 * $h - 600 ],
    [ 'b', 'Pressure', 990.0, $now - 60 ],   [ 'b', 'Pressure', 993.0, $now - 3 * $h - 60 ],
];
check( 'two stations: the card\'s station', $t( $two ), [ 'trend' => 'up', 'diff' => 3.0 ] );
check( 'two stations: no borrowing from the other one',
    $t( [ [ 'a', 'Pressure', 1015.0, $now - 600 ], $two[2], $two[3] ] ), null );
check( 'an extra indoor module\'s pressure is not the card\'s',
    $t( array_merge( [ [ 'm4', 'Pressure', 900.0, $now - 60 ], [ 'm4', 'Pressure', 910.0, $now - 3 * $h ] ], array_slice( $two, 0, 2 ) ) ),
    [ 'trend' => 'up', 'diff' => 3.0 ] );
$GLOBALS['opts'] = [ 'naws_settings' => [ 'cron_interval' => 120 ] ];
check( 'two-hour polling still finds a comparison value',
    $t( [ [ 'a', 'Pressure', 1015.0, $now - 300 ], [ 'a', 'Pressure', 1014.0, $now - 4 * $h - 300 ] ] ),
    [ 'trend' => 'stable', 'diff' => 1.0 ] );

// Stale limit follows the fetch interval.
foreach ( [ [ null, 30 ], [ 5, 30 ], [ 10, 30 ], [ 15, 45 ], [ 60, 180 ], [ 120, 360 ], [ 999, 360 ] ] as [ $int, $want ] ) {
    $GLOBALS['opts'] = [ 'naws_settings' => $int === null ? [] : [ 'cron_interval' => $int ] ];
    check( 'stale after, interval ' . var_export( $int, true ), NAWS_Helpers::stale_after_minutes(), $want );
}

// Number and unit like the pressure card. The wrapper reads the real clock.
$real = time();
$set  = static function ( array $o ) use ( $wpdb, $real ) {
    $GLOBALS['opts'] = [ 'naws_settings' => $o ];
    $wpdb->rows = [ [ 'a', 'Pressure', 1015.0, $real - 60 ], [ 'a', 'Pressure', 1013.0, $real - 3 * 3600 ] ];
    NAWS_Database::$latest = latest_of( $wpdb->rows );
    return NAWS_Helpers::pressure_trend_html();
};
check( 'comma and the configured unit', str_contains( $set( [] ), 'rising (+2,0 mbar)' ), true );
check( 'mmHg', str_contains( $set( [ 'pressure_unit' => 'mmHg' ] ), 'rising (+1,5 mmHg)' ), true );
check( 'inHg with two decimals', str_contains( $set( [ 'pressure_unit' => 'inHg' ] ), 'rising (+0,06 inHg)' ), true );
$wpdb->rows = [];
NAWS_Database::$latest = [];
check( 'no data: no trend line at all', NAWS_Helpers::pressure_trend_html(), '' );

// naws_get_latest.
$GLOBALS['opts'] = [ 'naws_settings' => [ 'cron_interval' => 60 ] ];
NAWS_Database::$latest = [ [ 'module_id' => '05:00:00:03:9d:88', 'parameter' => 'Rain', 'value' => '0.1', 'recorded_at' => '1799990000' ] ];
NAWS_Ajax::instance()->get_latest();
$roll = array_values( array_filter( $GLOBALS['sent']['readings'], fn( $r ) => $r['parameter'] === 'rain_rolling_24h' ) );
check( 'the rolling sum carries the newest rain reading\'s time', (string) ( $roll[0]['recorded_at'] ?? '' ), '1799990000' );
check( 'the response carries the trend line', $GLOBALS['sent']['press_trend_html'] ?? null, '' );
check( 'and the stale limit', $GLOBALS['sent']['stale_after'] ?? null, 180 );

echo $fail ? "$fail failed\n" : "all passed\n";
exit( $fail ? 1 : 0 );
