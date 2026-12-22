<?php
/**
 * Tests: a day is only marked as done when its values were fetched.
 *
 * The nightly run and the catch-up in the fetch both ticked the day off even
 * when every module had failed, so an outage at 00:01 cost the day. Retries
 * are bounded: a handful per day, waits between them, none while the hourly
 * quota is in use, and none at all once one module has answered.
 *
 *   php tests/test-daily-retry.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts'] = [];
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function wp_parse_args( $a, $d = [] ) { return array_merge( $d, (array) $a ); }
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function do_action( ...$a ) {}
function naws_timezone() { return new DateTimeZone( 'Europe/Berlin' ); }
function wp_date( $f, $ts = null ) { return ( new DateTime( '@' . ( $ts ?? time() ) ) )->setTimezone( naws_timezone() )->format( $f ); }
function wp_next_scheduled( $h ) { return time() + 9999; }
function wp_clear_scheduled_hook( $h ) {}
function wp_schedule_event( ...$a ) { return true; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error {
    public function __construct( private $code = '', private $message = '', private $data = null ) {}
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
class NAWS_Logger { public static function __callStatic( $n, $a ) {} }
class NAWS_Helpers { public static function retention_days() { return null; } }
class NAWS_Database {
    public static function flush_caches() {}
    public static function compute_daily_summary( $d ) {}
}
class NAWS_Crypto { public static function is_encrypted( $s ) { return false; } }
class NAWS_Call_Counter {
    public static $count = 0;
    public static function count( $now = null ) { return self::$count; }
}
class NAWS_Import_Job {
    const CALL_LIMIT = 50;
    const AUTH_CODES = [ 'auth_required', 'no_refresh_token', 'token_expired', 'netatmo_auth_error' ];
}
class NAWS_API {
    public static $sync = 5;
    public function sync_current_data() { return self::$sync; }
    public static function is_rate_limited( int $http, ?int $code ): bool { return 429 === $http || 26 === $code; }
}
class NAWS_Importer {
    public static $answers = [];
    public static $calls   = 0;
    public static function bucket_zone( $d, $t ) { return naws_timezone(); }
    public static function build_job_list( $s, $e ) {
        return array_map( fn( $i ) => [ 'device_id' => 'd', 'module_id' => "m$i", 'module_type' => 'NAMain', 'module_name' => "Module $i" ], array_keys( self::$answers ) );
    }
    public static function fetch_chunk( $d, $m, $t, $s, $e ) {
        self::$calls++;
        $a = self::$answers[ (int) substr( $m, 1 ) ];
        if ( $a instanceof Throwable ) throw $a;
        return $a;
    }
}

require_once __DIR__ . '/../includes/class-naws-cron.php';

$failed = 0;
function check( string $name, $got, $want ): void {
    global $failed;
    if ( $got === $want ) { echo "  ok    $name\n"; return; }
    $failed++;
    printf( "  FAIL  %s\n          expected %s, got %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

$cron      = NAWS_Cron::instance();
$yesterday = NAWS_Cron::local_yesterday( time(), naws_timezone() );
$fine      = [ 'inserted' => 1 ];
$down      = new WP_Error( 'api_error', 'down', [ 'http' => 503, 'netatmo' => 27 ] );
$limit     = new WP_Error( 'api_error', 'quota', [ 'http' => 403, 'netatmo' => 26 ] );
$auth      = new WP_Error( 'token_expired', 'reconnect' );

function site( array $answers ): void {
    $GLOBALS['opts'] = [ 'naws_settings' => [ 'client_id' => 'i', 'client_secret' => 's' ] ];
    NAWS_Importer::$answers    = $answers;
    NAWS_Importer::$calls      = 0;
    NAWS_Call_Counter::$count  = 0;
    NAWS_API::$sync            = 5;
}
/** Requests made by one run. */
function calls( callable $run ): int { $n = NAWS_Importer::$calls; $run(); return NAWS_Importer::$calls - $n; }
function day_done(): string { return (string) get_option( 'naws_last_daily_summary', '' ); }
/** Let the waiting time pass. */
function wait_over(): void {
    if ( isset( $GLOBALS['opts']['naws_daily_retry'] ) ) $GLOBALS['opts']['naws_daily_retry']['next'] = time();
}
$fetch   = fn() => $cron->run_fetch();
$nightly = fn() => $cron->run_daily_summary();

echo "\nNightly run\n";
site( [ $down, $down ] );
$nightly();
check( 'all modules failed: day stays open', day_done(), '' );
check( 'the next fetch does not try again at once', calls( $fetch ), 0 );
wait_over();
NAWS_Importer::$answers = [ $fine, $fine ];
check( 'after the wait it does', calls( $fetch ), 2 );
check( 'and closes the day', day_done(), $yesterday );
check( 'nothing is left behind', get_option( 'naws_daily_retry', 'none' ), 'none' );
check( 'no further request', calls( $fetch ), 0 );

site( [ $fine, $down ] );
$nightly();
check( 'one module failed: day is done', day_done(), $yesterday );
check( 'one module failed: no refetching', calls( $fetch ), 0 );

site( [] );
$nightly();
check( 'no modules: day is done', day_done(), $yesterday );

echo "\nCatch-up\n";
site( [ $down, $down ] );
$n = 0;
for ( $i = 0; $i < 50; $i++ ) { $n += calls( $fetch ); wait_over(); }
check( 'an outage all day: five runs, not fifty', $n, 10 );
check( 'and the day is never called done', day_done(), '' );

site( [ new RuntimeException( 'boom' ) ] );
$fetch();
check( 'an exception is bounded as well', [ day_done(), calls( $fetch ) ], [ '', 0 ] );

site( [ $limit, $fine, $fine ] );
check( 'quota used up: stops after the first refusal', calls( $fetch ), 1 );
site( [ $auth, $auth ] );
check( 'connection refused: likewise', calls( $fetch ), 1 );

site( [ $fine ] );
NAWS_Call_Counter::$count = 50;
check( 'busy hour: waits', calls( $fetch ), 0 );
NAWS_Call_Counter::$count = 10;
check( 'quiet again: fetches, no retry was used up', calls( $fetch ), 1 );

site( [ $fine ] );
NAWS_API::$sync = $down;
check( 'the sync itself failed: not now', calls( $fetch ), 0 );

echo "\nAnother day\n";
if ( method_exists( 'NAWS_Cron', 'daily_retry_due' ) ) {
    $spent = [ 'date' => '2026-01-01', 'attempts' => 5, 'next' => 0 ];
    check( 'same day: retries used up', NAWS_Cron::daily_retry_due( $spent, '2026-01-01', 1000 ), false );
    check( 'next day: starts afresh', NAWS_Cron::daily_retry_due( $spent, '2026-01-02', 1000 ), true );
} else {
    check( 'retries are counted per day', false, true );
}

echo $failed ? "\n$failed failed\n" : "\nall passed\n";
exit( $failed ? 1 : 0 );
