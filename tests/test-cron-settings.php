<?php
/**
 * Tests: saving settings, reconnecting and a manual sync versus the schedule.
 *
 *  - A new fetch interval takes effect at once. The cron used to be planned
 *    from inside sanitize_settings(), before the option was stored, and so
 *    with the old interval.
 *  - Other saves leave timing and backoff alone; they used to trigger a fetch.
 *  - Changed credentials and a new connection still end a backoff.
 *  - The public action naws_settings_saved still fires on every save, once,
 *    and its listeners read the new values.
 *  - After a successful manual sync the dashboard knows about it.
 *
 *   php tests/test-cron-settings.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts'] = $GLOBALS['events'] = $GLOBALS['hooks'] = $GLOBALS['fired'] = [];

// ── Hooks and options in the order WordPress works in ────────────────────
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['hooks'][ $h ][ $p ][] = [ $cb, $n ]; }
function add_filter( ...$a ) {}
function do_action( $h, ...$args ) {
    $GLOBALS['fired'][ $h ] = ( $GLOBALS['fired'][ $h ] ?? 0 ) + 1;
    $args = $args ?: [ '' ];
    $list = $GLOBALS['hooks'][ $h ] ?? [];
    ksort( $list );
    foreach ( $list as $cbs ) foreach ( $cbs as [ $cb, $n ] ) $cb( ...array_slice( $args, 0, $n ) );
}
function did_action( $h ) { return $GLOBALS['fired'][ $h ] ?? 0; }
function register_setting( $g, $name, $args ) { $GLOBALS['sanitize'][ $name ] = $args['sanitize_callback']; }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function add_option( $k, $v ) {
    if ( isset( $GLOBALS['sanitize'][ $k ] ) ) $v = $GLOBALS['sanitize'][ $k ]( $v );
    $GLOBALS['opts'][ $k ] = $v;
    do_action( "add_option_$k", $k, $v );
    return true;
}
function update_option( $k, $v, $a = null ) {
    if ( isset( $GLOBALS['sanitize'][ $k ] ) ) $v = $GLOBALS['sanitize'][ $k ]( $v );
    if ( ! isset( $GLOBALS['opts'][ $k ] ) ) return add_option( $k, $v );
    $old = $GLOBALS['opts'][ $k ];
    if ( $old === $v ) return false;
    $GLOBALS['opts'][ $k ] = $v;
    do_action( "update_option_$k", $old, $v, $k );
    return true;
}
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function wp_parse_args( $a, $d = [] ) { return array_merge( $d, (array) $a ); }
function wp_next_scheduled( $h ) { return $GLOBALS['events'][ $h ][0] ?? false; }
function wp_clear_scheduled_hook( $h ) { unset( $GLOBALS['events'][ $h ] ); }
function wp_schedule_event( $ts, $rec, $h ) { $GLOBALS['events'][ $h ] = [ $ts, $rec ]; return true; }

function naws_timezone() { return new DateTimeZone( 'Europe/Berlin' ); }
function current_user_can( $c ) { return true; }
function check_admin_referer( $a ) { return 1; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_unslash( $v ) { return $v; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function wp_get_referer() { return admin_url( 'admin.php?page=naws-settings' ); }
function add_query_arg( $k, $v, $u ) { return "$u&$k=$v"; }
function wp_nonce_url( $u, $a ) { return $u; }
function wp_date( $f, $ts = null ) { return gmdate( $f, $ts ?? time() ); }
function add_settings_error( ...$a ) {}
function get_settings_errors( $s ) { return []; }
function wp_safe_redirect( $u ) { throw new RuntimeException( $u ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
require_once __DIR__ . '/i18n-stubs.php';

class WP_Error {
    public function __construct( public $code = '', public $message = '' ) {}
    public function get_error_message() { return $this->message; }
}
class NAWS_Logger { public static function __callStatic( $n, $a ) {} }
class NAWS_Forecast { public static function flush_cache() {} }
/** Like the real one: the same text never encrypts to the same string twice. */
class NAWS_Crypto {
    private static $iv = 0;
    public static function is_encrypted( $s ) { return is_string( $s ) && str_starts_with( $s, 'ENC:' ); }
    public static function encrypt( $s ) { return 'ENC:' . ( ++self::$iv ) . ':' . $s; }
    public static function decrypt( $s ) { return self::is_encrypted( $s ) ? explode( ':', $s, 3 )[2] : (string) $s; }
}
class NAWS_API {
    public static $result = 5;
    public function sync_current_data() { return self::$result; }
    public function exchange_code( $c, $r ) { return true; }
}

require_once __DIR__ . '/../includes/class-naws-cron.php';
require_once __DIR__ . '/../includes/class-naws-admin.php';

$cron  = NAWS_Cron::instance();
$admin = NAWS_Admin::instance();
$admin->register_settings();
add_action( 'naws_settings_saved', function () {
    $GLOBALS['seen'] = get_option( 'naws_settings', [] )['cron_interval'] ?? null;
} );

$failed = 0;
function check( string $name, $got, $want ): void {
    global $failed;
    if ( $got === $want ) { echo "  ok    $name\n"; return; }
    $failed++;
    printf( "  FAIL  %s\n          expected %s, got %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
/** Whole minutes until the next fetch, and the schedule it is on. */
function next_fetch(): array {
    [ $ts, $rec ] = $GLOBALS['events'][ NAWS_Cron::HOOK_FETCH ] ?? [ 0, 'none' ];
    return [ (int) round( ( $ts - time() ) / 60 ), $rec ];
}
/** Connected site, fetch every 10 minutes, last one 2 minutes ago. */
function site( array $settings = [], array $state = [] ): void {
    $GLOBALS['opts'] = [
        'naws_settings'      => $settings + [ 'client_id' => 'ENC:0:id', 'client_secret' => 'ENC:0:secret', 'cron_interval' => 10, 'forecast_auto_name' => '' ],
        'naws_polling_state' => $state + [ 'consecutive_errors' => 0, 'current_interval' => 0, 'last_success' => time() - 120, 'last_error' => 0, 'last_attempt' => time() - 120 ],
    ];
    $GLOBALS['events'] = [ NAWS_Cron::HOOK_FETCH => [ time() + 480, 'naws_10_minutes' ], NAWS_Cron::HOOK_DAILY => [ time() + 9999, 'naws_daily' ] ];
    $GLOBALS['fired']  = [];
    $GLOBALS['seen']   = null;
}
function backoff(): array {
    $GLOBALS['events'][ NAWS_Cron::HOOK_FETCH ] = [ time() + 1200, 'naws_20_minutes' ];
    return [ 'consecutive_errors' => 5, 'current_interval' => 1200 ];
}
function save( array $post ): void {
    global $admin;
    $_POST = [ 'naws_settings' => $post ];
    try { $admin->handle_save_settings(); } catch ( RuntimeException $e ) {}
}
function manual_sync( $result ): void {
    global $admin;
    NAWS_API::$result = $result;
    try { $admin->handle_manual_sync(); } catch ( RuntimeException $e ) {}
}

echo "\nInterval\n";
site();
save( [ 'cron_interval' => '30' ] );
check( 'new interval takes effect, counted from the last fetch', next_fetch(), [ 28, 'naws_30_minutes' ] );
check( 'action fired once', did_action( 'naws_settings_saved' ), 1 );
check( 'and its listener reads the new value', $GLOBALS['seen'], 30 );
check( 'last success is kept', NAWS_Cron::get_polling_state()['last_success'] > 0, true );
site( [], [ 'last_attempt' => time() - 1800 ] );
save( [ 'cron_interval' => '5' ] );
check( 'shorter interval, already overdue: now', next_fetch(), [ 0, 'naws_5_minutes' ] );
site();
update_option( 'naws_settings', [ 'cron_interval' => 60 ] );
check( 'a programmatic update works the same way', next_fetch(), [ 58, 'naws_60_minutes' ] );

echo "\nOther saves\n";
site();
save( [ 'wind_unit' => 'ms' ] );
check( 'no extra fetch', next_fetch(), [ 8, 'naws_10_minutes' ] );
check( 'action fires', did_action( 'naws_settings_saved' ), 1 );
save( [ 'wind_unit' => 'ms' ] );
check( 'action fires on an unchanged save too', did_action( 'naws_settings_saved' ), 2 );
site( [], [ 'consecutive_errors' => 5, 'current_interval' => 1200 ] );
backoff();
save( [ 'wind_unit' => 'kn' ] );
check( 'backoff goes on', [ next_fetch(), NAWS_Cron::get_polling_state()['consecutive_errors'] ], [ [ 20, 'naws_20_minutes' ], 5 ] );

echo "\nCredentials\n";
site();
save( [ 'client_id' => 'id', 'client_secret' => 'secret' ] );
check( 'same credentials saved again: nothing moves', next_fetch(), [ 8, 'naws_10_minutes' ] );
site( [], [ 'consecutive_errors' => 5, 'current_interval' => 1200 ] );
backoff();
save( [ 'client_id' => 'id', 'client_secret' => 'corrected' ] );
check( 'changed: backoff ends, fetch is due', [ next_fetch(), NAWS_Cron::get_polling_state()['consecutive_errors'] ], [ [ 0, 'naws_10_minutes' ], 0 ] );
site();
unset( $GLOBALS['opts']['naws_settings'], $GLOBALS['opts']['naws_polling_state'] );
save( [ 'client_id' => 'id', 'client_secret' => 'secret' ] );
check( 'very first save: fetch is due', next_fetch(), [ 0, 'naws_10_minutes' ] );
check( 'very first save: action fired once', did_action( 'naws_settings_saved' ), 1 );

echo "\nManual sync\n";
site( [], [ 'last_success' => 0, 'last_attempt' => 0 ] );
manual_sync( 7 );
check( 'success is recorded', NAWS_Cron::get_health_status()['status'], 'ok' );
check( 'last sync time moves on', abs( time() - (int) get_option( 'naws_last_sync_time', 0 ) ) < 5, true );
check( 'next fetch one interval away', next_fetch(), [ 10, 'naws_10_minutes' ] );
site( [], [ 'consecutive_errors' => 5, 'current_interval' => 1200 ] );
backoff();
manual_sync( 7 );
check( 'success ends the backoff', [ next_fetch(), NAWS_Cron::get_health_status()['status'] ], [ [ 10, 'naws_10_minutes' ], 'ok' ] );
site( [], [ 'consecutive_errors' => 5, 'current_interval' => 1200 ] );
backoff();
manual_sync( new WP_Error( 'api_error', 'down' ) );
check( 'failure keeps the backoff and the red status', [ next_fetch(), NAWS_Cron::get_health_status()['status'] ], [ [ 20, 'naws_20_minutes' ], 'error' ] );
check( 'and the last success', NAWS_Cron::get_polling_state()['last_success'] > 0, true );

echo "\nReconnecting\n";
foreach ( [ 'sync works' => 7, 'sync fails' => new WP_Error( 'api_error', 'down' ) ] as $case => $result ) {
    site( [], [ 'consecutive_errors' => 5, 'current_interval' => 1200 ] );
    backoff();
    $GLOBALS['opts'] += [ 'naws_oauth_state' => 's', 'naws_oauth_state_time' => time(), 'naws_auth_required' => true ];
    $_GET = [ 'page' => 'naws-settings', 'code' => 'c', 'state' => 's' ];
    NAWS_API::$result = $result;
    $admin->handle_oauth_callback();
    check( "$case: backoff is over", [ next_fetch(), NAWS_Cron::get_polling_state()['consecutive_errors'] ], [ [ 10, 'naws_10_minutes' ], 0 ] );
}

echo $failed ? "\n$failed failed\n" : "\nall passed\n";
exit( $failed ? 1 : 0 );
