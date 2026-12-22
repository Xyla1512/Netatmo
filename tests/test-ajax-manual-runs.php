<?php
/**
 * Tests: the two manual runs from the admin, sync_now() and
 * run_daily_summary(), leave the same bookkeeping behind as the cron.
 *
 *   php tests/test-ajax-manual-runs.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

class NAWS_Test_Sent extends Exception {}
$GLOBALS['opts'] = [];
function add_action( ...$a ) {}
function check_ajax_referer( ...$a ) { return true; }
function current_user_can( $c ) { return true; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function wp_unslash( $s ) { return $s; }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
// Far ahead of UTC, so "yesterday" differs from PHP's for most of the day.
function naws_timezone() { return new DateTimeZone( 'Pacific/Kiritimati' ); }
function wp_date( $f, $ts = null ) { return ( new DateTime( '@' . ( $ts ?? time() ) ) )->setTimezone( naws_timezone() )->format( $f ); }
function wp_send_json_success( $d = null ) { $GLOBALS['sent'] = $d; throw new NAWS_Test_Sent(); }
function wp_send_json_error( $d = null, $c = null ) { $GLOBALS['sent'] = $d; throw new NAWS_Test_Sent(); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error { public function get_error_message() { return 'down'; } }
require_once __DIR__ . '/i18n-stubs.php';

class NAWS_API {
    public static $result = 5;
    public function sync_current_data() { return self::$result; }
}
class NAWS_Cron {
    public static $noted = [];
    public static function note_direct_sync( bool $ok ): void { self::$noted[] = $ok; }
    // Not the real date: shows that the zone-safe helper is the one asked.
    public static function local_yesterday( int $now, DateTimeZone $tz ): string { return '2026-03-04'; }
}
class NAWS_Importer {
    public static $answers = [];
    public static function bucket_zone( $d, $t ) { return naws_timezone(); }
    public static function day_bounds( $a, $b, $tz ) { return [ 0, 1 ]; }
    public static function build_job_list( $s, $e ) {
        return array_map( fn( $i ) => [ 'device_id' => 'd', 'module_id' => $i, 'module_type' => 'NAMain', 'module_name' => 'M' ], array_keys( self::$answers ) );
    }
    public static function fetch_chunk( $d, $m, $t, $s, $e ) { return self::$answers[ $m ]; }
}
require_once __DIR__ . '/../includes/class-naws-ajax.php';

$failed = 0;
function check( string $name, $got, $want ): void {
    global $failed;
    if ( $got === $want ) { echo "  ok    $name\n"; return; }
    $failed++;
    printf( "  FAIL  %s\n          expected %s, got %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
$ajax = ( new ReflectionClass( 'NAWS_Ajax' ) )->newInstanceWithoutConstructor();
$call = function ( string $method, array $post = [] ) use ( $ajax ) {
    $_POST = $post;
    try { $ajax->$method(); } catch ( NAWS_Test_Sent $e ) {}
};

$call( 'sync_now' );
NAWS_API::$result = new WP_Error();
$call( 'sync_now' );
check( 'sync button: success and failure are recorded', NAWS_Cron::$noted, [ true, false ] );

$run = function ( array $answers, string $date = '' ) use ( $call ): string {
    $GLOBALS['opts'] = [ 'naws_last_daily_summary' => 'before' ];
    NAWS_Importer::$answers = $answers;
    $call( 'run_daily_summary', [ 'date' => $date ] );
    return $GLOBALS['opts']['naws_last_daily_summary'];
};
check( 'summary: yesterday stored, day done', $run( [ [ 'inserted' => 1 ], new WP_Error() ] ), '2026-03-04' );
check( 'summary: default date is the site\'s yesterday', $GLOBALS['sent']['date'], '2026-03-04' );
check( 'summary: all modules failed, day stays open', $run( [ new WP_Error() ] ), 'before' );
check( 'summary: nothing stored, day stays open', $run( [ [ 'inserted' => 0 ] ] ), 'before' );
check( 'summary: an older date does not touch the mark', $run( [ [ 'inserted' => 1 ] ], '2026-01-01' ), 'before' );

echo $failed ? "\n$failed failed\n" : "\nall passed\n";
exit( $failed ? 1 : 0 );
