<?php
/**
 * GET /readings and /daily, against the real database class.
 *
 *  - a cut /readings answer says so; it keeps the newest rows, or the oldest
 *    after an explicit `from` so that clients can page forward
 *  - /daily rows name their module without the MAC address
 *  - grouped /daily knows every field, not five of them
 *  - a window that ends "now" leaves no transient behind
 *
 *   php tests/test-rest-data.php
 *
 * @package NAWS
 */
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'NAWS_TABLE_MODULES',  'naws_modules' );
define( 'NAWS_TABLE_READINGS', 'naws_readings' );
define( 'NAWS_TABLE_DAILY',    'naws_daily_summary' );

$GLOBALS['tr'] = [];
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
function add_action( ...$a ) {}
function get_transient( $k ) { return $GLOBALS['tr'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['tr'][ $k ] = $v; return true; }
function get_option( $k, $d = false ) { return $d; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_parse_args( $a, $d ) { return array_merge( $d, (array) $a ); }
function rest_ensure_response( $d ) { return $d; }
require_once __DIR__ . '/i18n-stubs.php';
class WP_Error {}
class WP_REST_Request {
    private $p;
    public function __construct( array $p = [] ) { $this->p = $p; }
    public function get_param( $k ) { return $this->p[ $k ] ?? null; }
}
class NAWS_Logger { public static function error( ...$a ) {} public static function warning( ...$a ) {} }

class NAWS_Test_WPDB {
    public $prefix = 'wp_'; public $last_error = ''; public $readings = []; public $sql = []; private $args = [];
    public function prepare( $q, ...$a ) { if ( count( $a ) === 1 && is_array( $a[0] ) ) { $a = $a[0]; } $this->args = $a; return $q; }
    public function get_results( $q, $out = null ) {
        $this->sql[] = $q;
        if ( str_contains( $q, 'naws_modules' ) ) {
            $m = fn( $id, $type, $name ) => [ 'module_id' => $id, 'station_id' => '70:ee:50:00:00:01', 'module_type' => $type, 'module_name' => $name, 'data_types' => '[]', 'is_active' => '1' ];
            return [ $m( '70:ee:50:00:00:01', 'NAMain', 'Basis' ), $m( '03:00:00:00:00:02', 'NAModule4', 'Office' ) ];
        }
        if ( str_contains( $q, 'naws_daily_summary' ) ) {
            $row = fn( $id ) => [ 'module_id' => $id, 'station_id' => '70:ee:50:00:00:01', 'day_date' => '2026-05-01' ];
            $vals = [];
            if ( str_contains( $q, 'GROUP BY' ) ) {
                preg_match_all( '/(\w+)\(d\.(\w+)\)\s+AS \2\b/', $q, $m, PREG_SET_ORDER );
                foreach ( $m as $x ) { $vals[ $x[2] ] = $x[1] === 'MAX' ? '7' : ( $x[1] === 'AVG' ? '5' : '3' ); }
            } else {
                $vals = [ 'temp_avg' => '11.5' ];
            }
            return [ $row( '70:ee:50:00:00:01' ) + $vals, $row( '03:00:00:00:00:02' ) + $vals ];
        }
        $rows = $this->readings;
        if ( str_contains( $q, 'recorded_at DESC' ) ) { $rows = array_reverse( $rows ); }
        if ( preg_match( '/LIMIT (\d+)/', $q, $m ) ) { $rows = array_slice( $rows, 0, (int) $m[1] ); }
        return $rows;
    }
}
$wpdb = new NAWS_Test_WPDB();
require_once dirname( __DIR__ ) . '/includes/class-naws-helpers.php';
require_once dirname( __DIR__ ) . '/includes/class-naws-database.php';
require_once dirname( __DIR__ ) . '/includes/class-naws-rest-api.php';

$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
for ( $i = 1; $i <= 5; $i++ ) {
    $wpdb->readings[] = [ 'module_id' => '70:ee:50:00:00:01', 'parameter' => 'CO2', 'recorded_at' => (string) ( $i * 100 ), 'value' => (string) $i ];
}
$get = fn( array $p ) => NAWS_Rest_API::endpoint_readings( new WP_REST_Request( $p + [ 'convert' => false ] ) );

echo "\n/readings\n";
$o = $get( [ 'limit' => 3 ] );
check( 'cut: the newest three, ascending', array_column( $o['readings'], 'recorded_at' ), [ 300, 400, 500 ] );
check( 'cut: truncated', $o['truncated'] ?? null, true );
check( 'count matches', $o['count'], 3 );
$o = $get( [ 'limit' => 5 ] );
check( 'exactly the limit: nothing cut', [ $o['count'], $o['truncated'] ?? null ], [ 5, false ] );
$rows = NAWS_Database::get_readings( [ 'limit' => 2 ] );
check( 'other callers unchanged: oldest first', array_column( $rows, 'recorded_at' ), [ '100', '200' ] );

$o = $get( [ 'limit' => 3, 'from' => '100' ] );
check( 'explicit from: the oldest three, to page forward', array_column( $o['readings'], 'recorded_at' ), [ 100, 200, 300 ] );
check( 'explicit from: truncated', $o['truncated'] ?? null, true );
$o = $get( [ 'limit' => 3, 'to' => '500' ] );
check( 'only to: the newest three', array_column( $o['readings'], 'recorded_at' ), [ 300, 400, 500 ] );

echo "\nTransients\n";
$count = fn() => count( preg_grep( '/readings_/', array_keys( $GLOBALS['tr'] ) ) );
$GLOBALS['tr'] = [];
$now = intdiv( time(), 300 ) * 300 + 137;
NAWS_Database::get_readings( [ 'date_from' => $now - 86400, 'date_to' => $now ] );
check( 'window ending at an arbitrary second: nothing stored', $count(), 0 );
NAWS_Database::get_readings( [ 'date_from' => $now - 137 - 86400, 'date_to' => $now - 137 + 300 ] );
check( 'five-minute window: stored', $count(), 1 );
NAWS_Database::get_readings( [ 'date_from' => 1767222000, 'date_to' => 1798757999 ] );
check( 'calendar year ending 23:59:59 local: stored', $count(), 2 );

echo "\n/daily\n";
$o = NAWS_Rest_API::endpoint_daily( new WP_REST_Request( [ 'fields' => 'temp_avg', 'convert' => false ] ) );
check( 'module_ref per row', array_column( $o['data'], 'module_ref' ), [ 'indoor', 'in-office' ] );
check( 'type and name per row', [ $o['data'][1]['module_type'] ?? null, $o['data'][1]['module_name'] ?? null, $o['data'][1]['display_name'] ?? null ], [ 'NAModule4', 'Office', 'Office' ] );
check( 'no MAC anywhere', (bool) preg_match( '/[0-9a-f]{2}:[0-9a-f]{2}:[0-9a-f]{2}/i', json_encode( $o ) ), false );
foreach ( [ 'week', 'month', 'year' ] as $g ) {
    $o = NAWS_Rest_API::endpoint_daily( new WP_REST_Request( [ 'group_by' => $g, 'fields' => 'humidity_avg,co2_avg,noise_avg,wind_avg,gust_max', 'convert' => false ] ) );
    $d = $o['data'][0] ?? [];
    check( "$g: averages and the strongest gust", [ $d['humidity_avg'] ?? null, $d['co2_avg'] ?? null, $d['noise_avg'] ?? null, $d['wind_avg'] ?? null, $d['gust_max'] ?? null ], [ 5.0, 5.0, 5.0, 5.0, 7.0 ] );
}
$r = NAWS_Database::get_daily_summaries( [ 'group_by' => 'month', 'fields' => [ 'indoor_temp_avg', 'indoor_humidity_avg' ] ] );
check( 'indoor fields grouped too', [ $r[0]['indoor_temp_avg'] ?? null, $r[0]['indoor_humidity_avg'] ?? null ], [ '5', '5' ] );

printf( "\n%d ok, %d failed\n", $passed, $failed );
exit( $failed ? 1 : 0 );
