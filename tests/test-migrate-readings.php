<?php
/**
 * "Migrate readings -> daily summary" may only fill what is still empty.
 *
 * The readings are a rolling window, so the oldest day in them is a fragment,
 * and an imported Netatmo daily value is the better one anyway. The button
 * used to write its own figures over both. Days are the site's days, not the
 * database server's: here Europe/Berlin across the spring DST change.
 *
 *   php tests/test-migrate-readings.php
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

class NAWS_Test_Sent extends Exception {}
function wp_timezone() { return new DateTimeZone( 'Europe/Berlin' ); }
function wp_date( $f, $t = null ) { return ( new DateTimeImmutable( '@' . ( $t ?? time() ) ) )->setTimezone( wp_timezone() )->format( $f ); }
function add_action( ...$a ) {}
function check_ajax_referer( ...$a ) { return true; }
function current_user_can( $c ) { return true; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_unslash( $s ) { return $s; }
function get_option( $k, $d = false ) { return $d; }
function get_transient( $k ) { return false; }
function set_transient( ...$a ) { return true; }
function wp_send_json_success( $data = null ) { $GLOBALS['sent'] = [ 'ok' => true, 'data' => $data ]; throw new NAWS_Test_Sent(); }
function wp_send_json_error( $data = null, $code = null ) { $GLOBALS['sent'] = [ 'ok' => false, 'data' => $data ]; throw new NAWS_Test_Sent(); }
require_once __DIR__ . '/i18n-stubs.php';
class NAWS_Logger { public static function error( ...$a ) {} public static function warning( ...$a ) {} public static function info( ...$a ) {} }

/** Readings in an array, daily rows in an array, the upsert semantics taken from the SQL. */
class NAWS_Test_WPDB {
    public $prefix = 'wp_'; public $last_error = '';
    public $readings = []; // [ module_id, recorded_at, parameter, value ]
    public $daily = [];    // "module|date" => [ column => value ]
    public function prepare( $q, ...$a ) { if ( count( $a ) === 1 && is_array( $a[0] ) ) { $a = $a[0]; } return [ $q, $a ]; }
    private function between( $from, $to ) { return array_values( array_filter( $this->readings, fn( $r ) => $r[1] >= $from && $r[1] <= $to ) ); }
    public function get_var( $p ) {
        if ( is_array( $p ) && str_contains( $p[0], 'MIN(recorded_at)' ) ) {
            $ts = array_column( $this->between( $p[1][0], $p[1][1] ), 1 );
            return $ts ? (string) min( $ts ) : null;
        }
        return null;
    }
    // The database server of a shared host runs in UTC.
    public function get_col( $p ) {
        $from = strtotime( $p[1][0] . ' UTC' ); $to = strtotime( $p[1][1] . ' UTC' );
        $days = array_unique( array_map( fn( $r ) => gmdate( 'Y-m-d', $r[1] ), $this->between( $from, $to ) ) );
        sort( $days );
        return array_slice( $days, 0, $p[1][2] );
    }
    public function get_results( $p, $out = null ) {
        if ( is_string( $p ) ) {
            return [ [ 'module_id' => 'base', 'station_id' => 'base', 'module_type' => 'NAMain' ],
                     [ 'module_id' => 'out', 'station_id' => 'base', 'module_type' => 'NAModule1' ] ];
        }
        [ $mid, $from, $to ] = $p[1];
        return array_map( fn( $r ) => [ 'parameter' => $r[2], 'value' => $r[3] ],
            array_values( array_filter( $this->between( $from, $to ), fn( $r ) => $r[0] === $mid ) ) );
    }
    public function get_row( $q, $out = null ) { $ts = array_column( $this->readings, 1 ); return [ 'date_begin' => min( $ts ), 'date_end' => max( $ts ) ]; }
    public function query( $p ) {
        [ $sql, $args ] = $p;
        $n = substr_count( substr( $sql, 0, strpos( $sql, 'VALUES' ) ), '%i' );
        $cols = array_slice( $args, 0, $n );
        [ $mid, , $date ] = array_slice( $args, $n, 3 );
        $new = array_combine( $cols, array_slice( $args, $n + 4, $n ) );
        $keep = str_contains( $sql, 'COALESCE(%i, VALUES(%i))' );
        $key = "$mid|$date";
        if ( ! isset( $this->daily[ $key ] ) ) { $this->daily[ $key ] = $new; return 1; }
        $changed = false;
        foreach ( $new as $c => $v ) {
            if ( ! $keep || ! isset( $this->daily[ $key ][ $c ] ) ) { $this->daily[ $key ][ $c ] = $v; $changed = true; }
        }
        return $changed || str_contains( $sql, 'NOW()' ) ? 2 : 0;
    }
}
$wpdb = new NAWS_Test_WPDB();
require_once dirname( __DIR__ ) . '/includes/class-naws-helpers.php';
require_once dirname( __DIR__ ) . '/includes/class-naws-database.php';
require_once dirname( __DIR__ ) . '/includes/class-naws-ajax.php';

$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
function at( string $local ): int { return ( new DateTimeImmutable( $local, wp_timezone() ) )->getTimestamp(); }
function migrate( array $post ): array {
    $_POST = $post + [ 'nonce' => 'x' ];
    try { ( new ReflectionClass( 'NAWS_Ajax' ) )->newInstanceWithoutConstructor()->migrate_readings(); } catch ( NAWS_Test_Sent $e ) {}
    return $GLOBALS['sent']['data'];
}

// 28 March: a fragment (the evening only). 29 March: DST starts, a reading just after local midnight.
$wpdb->readings = [
    [ 'out', at( '2026-03-28 23:30' ), 'Temperature', 3.0 ],
    [ 'out', at( '2026-03-29 00:30' ), 'Temperature', 1.0 ],
    [ 'out', at( '2026-03-29 23:30' ), 'Temperature', 9.0 ],
    [ 'base', at( '2026-03-29 12:00' ), 'Pressure', 1010.0 ],
];
$wpdb->daily = [ 'base|2026-03-28' => [ 'temp_min' => -4.0, 'temp_max' => 12.0, 'temp_avg' => 5.0 ] ];
$range = [ 'date_from' => '2026-03-28', 'date_to' => '2026-03-29' ];

$r = migrate( $range );
check( 'imported values stay', $wpdb->daily['base|2026-03-28'], [ 'temp_min' => -4.0, 'temp_max' => 12.0, 'temp_avg' => 5.0 ] );
check( 'the missing day is a site day, both readings in it', [ $wpdb->daily['base|2026-03-29']['temp_min'] ?? null, $wpdb->daily['base|2026-03-29']['temp_max'] ?? null ], [ 1.0, 9.0 ] );
check( 'two days processed, only the changed one counted', [ $r['processed'], $r['saved'], $r['first'], $r['last'], $r['next_from'] ], [ 2, 1, '2026-03-28', '2026-03-29', null ] );

unset( $wpdb->daily['base|2026-03-29']['pressure_avg'] );
$wpdb->daily['base|2026-03-29']['temp_min'] = -9.0;
migrate( $range );
check( 'an empty column is filled', $wpdb->daily['base|2026-03-29']['pressure_avg'] ?? null, 1010.0 );
check( 'a filled column next to it is not', $wpdb->daily['base|2026-03-29']['temp_min'], -9.0 );

// The progress loop ends although nothing can be filled.
$next = '2026-03-28'; $steps = 0; $seen = [];
while ( $next !== null && $steps < 10 ) {
    $r = migrate( [ 'date_from' => $next, 'date_to' => '2026-03-29', 'batch' => 1 ] );
    $seen[] = $r['first'] ?? null; $next = $r['next_from']; $steps++;
}
check( 'batch by batch: each day once, then stop', [ array_values( array_filter( $seen ) ), $next ], [ [ '2026-03-28', '2026-03-29' ], null ] );

// The normal path (cron) keeps overwriting with the newest figures.
NAWS_Database::compute_daily_summary( '2026-03-29' );
check( 'nightly path still updates', $wpdb->daily['base|2026-03-29']['temp_min'], 1.0 );

// Today is never migrated.
$wpdb->readings = [ [ 'out', at( wp_date( 'Y-m-d' ) . ' 00:00:01' ), 'Temperature', 3.0 ] ];
$wpdb->daily = [];
migrate( [] );
check( 'today is left to the cron', $wpdb->daily, [] );

printf( "\n%d ok, %d failed\n", $passed, $failed );
exit( $failed ? 1 : 0 );
