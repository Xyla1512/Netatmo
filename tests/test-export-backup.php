<?php
/**
 * Tests for restoring a backup and for the uploaded import file.
 *
 *  1. NULL in a backup means "not measured". It used to arrive as 0 and to
 *     overwrite the value already stored for that day.
 *  2. Client ID and Secret are encrypted with the AUTH_KEY of the site they
 *     come from. They no longer go into a backup, and an old backup that
 *     carries them never replaces the local ones.
 *  3. The REST settings live in naws_rest_api, not in the two options the
 *     export used to read. The key itself is never exported.
 *  4. The upload gets a name nobody can guess and is deleted when the last
 *     chunk is done, when another upload replaces it, or by WP-Cron.
 *
 * Runs without a WordPress bootstrap and without a database: the $wpdb double
 * carries out the upsert statements it is given.
 *
 *   php tests/test-export-backup.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'MB_IN_BYTES', 1048576 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'NAWS_VERSION', 'test' );
define( 'NAWS_TABLE_DAILY', 'naws_daily_summary' );
define( 'NAWS_TABLE_MODULES', 'naws_modules' );
define( 'NAWS_TABLE_READINGS', 'naws_readings' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'AUTH_KEY', 'a-test-key-that-is-long-enough-to-count-as-real' );
ini_set( 'error_log', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null' );

$GLOBALS['opts']       = [];
$GLOBALS['transients'] = [];
$GLOBALS['events']     = [];

function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function wp_schedule_single_event( $ts, $hook, $args = [] ) { $GLOBALS['events'][] = [ $hook, $args, $ts ]; return true; }
function wp_clear_scheduled_hook( $hook, $args = [] ) {
    $GLOBALS['events'] = array_values( array_filter( $GLOBALS['events'], fn( $e ) => $e[0] !== $hook || $e[1] !== $args ) );
}
function wp_unschedule_hook( $hook ) {
    $GLOBALS['events'] = array_values( array_filter( $GLOBALS['events'], fn( $e ) => $e[0] !== $hook ) );
}
function _get_cron_array() {
    $crons = [];
    foreach ( $GLOBALS['events'] as [ $hook, $args, $ts ] ) $crons[ $ts ][ $hook ][ md5( serialize( $args ) ) ] = [ 'schedule' => false, 'args' => $args ];
    return $crons;
}
function get_site_url() { return 'https://example.test'; }
function nocache_headers() {}
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
function wp_delete_file( $f ) { @unlink( $f ); }
function wp_basename( $p ) { return basename( str_replace( '\\', '/', $p ) ); }
function sanitize_text_field( $s ) { return is_string( $s ) ? trim( strip_tags( $s ) ) : ''; }
function sanitize_file_name( $s ) { return preg_replace( '/[^A-Za-z0-9._-]/', '-', $s ); }
function current_user_can( $c ) { return true; }
function check_admin_referer( $a ) { return 1; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function wp_nonce_url( $u, $a ) { return $u . '&_wpnonce=x'; }
function wp_safe_redirect( $u ) { throw new RuntimeException( $u ); }
function wp_unslash( $v ) { return $v; }
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function do_action( ...$a ) {}
require_once __DIR__ . '/i18n-stubs.php';

$tmp = sys_get_temp_dir() . '/naws-export-test-' . getmypid();
mkdir( $tmp );
register_shutdown_function( function () use ( $tmp ) {
    array_map( 'unlink', glob( $tmp . '/*' ) );
    rmdir( $tmp );
} );

/** What the real one does with the name: ask the callback, else keep it. */
function wp_handle_upload( $file, $overrides ) {
    global $tmp;
    $name = isset( $overrides['unique_filename_callback'] )
        ? call_user_func( $overrides['unique_filename_callback'], $tmp, $file['name'], '.json' )
        : $file['name'];
    copy( $file['tmp_name'], $tmp . '/' . $name );
    return [ 'file' => $tmp . '/' . $name ];
}

/** Executes INSERT ... ON DUPLICATE KEY UPDATE on arrays keyed by table. */
class Test_WPDB {
    public $prefix     = 'wp_';
    public $options    = 'wp_options';
    public $last_error = '';
    public $rows       = [];
    public function prepare( $sql, ...$args ) {
        if ( count( $args ) === 1 && is_array( $args[0] ) ) $args = $args[0];
        $i   = 0;
        $out = preg_replace_callback( '/%[sdf]/', function ( $m ) use ( $args, &$i ) {
            $v = $args[ $i++ ];
            if ( $m[0] === '%s' ) return "'" . $v . "'";
            return $m[0] === '%d' ? (string) (int) $v : sprintf( '%F', $v );
        }, $sql );
        if ( $i !== count( $args ) ) throw new LogicException( "prepare: $i placeholders, " . count( $args ) . ' values' );
        return $out;
    }
    /** The exports end in exit; the daily query is as far as a test needs them. */
    public function get_var( $sql ) { return 2; }
    public function get_results( $sql, $mode = null ) {
        if ( str_contains( $sql, 'OFFSET' ) ) throw new RuntimeException( $sql );
        return [];
    }
    public function query( $sql ) {
        if ( ! preg_match( '/INSERT INTO (\S+)\s*\((.*?)\)\s*VALUES \((.*?)\)\s*ON DUPLICATE KEY UPDATE(.*)$/s', $sql, $m ) ) return 0;
        $cols = array_map( 'trim', explode( ',', $m[2] ) );
        $vals = array_map( fn( $v ) => trim( $v ) === 'NULL' ? null : trim( trim( $v ), "'" ), explode( ',', $m[3] ) );
        if ( count( $cols ) !== count( $vals ) ) throw new LogicException( 'columns and values differ' );
        $new = array_combine( $cols, $vals );
        $key = $new['module_id'] . '|' . ( $new['day_date'] ?? '' );
        $old = $this->rows[ $m[1] ][ $key ] ?? null;
        if ( $old ) {
            foreach ( $cols as $c ) {
                if ( preg_match( "/\b$c = COALESCE\(VALUES\($c\), $c\)/", $m[4] ) ) $old[ $c ] = $new[ $c ] ?? $old[ $c ] ?? null;
                elseif ( preg_match( "/\b$c = VALUES\($c\)/", $m[4] ) ) $old[ $c ] = $new[ $c ];
            }
            $new = $old;
        }
        $this->rows[ $m[1] ][ $key ] = $new;
        return 1;
    }
}
$wpdb = new Test_WPDB();

class NAWS_Logger { public static function __callStatic( $n, $a ) {} }
class NAWS_Colors { const OPTION_KEY = 'naws_appearance'; }
class NAWS_Rest_API { const OPT = 'naws_rest_api'; const DEFAULT_RATE_LIMIT = 60; }
class NAWS_Forecast { public static function flush_cache() {} }

$inc = __DIR__ . '/../includes/';
require_once $inc . 'class-naws-crypto.php';
require_once $inc . 'class-naws-database.php';
require_once $inc . 'class-naws-cron.php';
require_once $inc . 'class-naws-export.php';
require_once $inc . 'class-naws-admin.php';

$failed = 0;
function check( string $name, $got, $want ): void {
    global $failed;
    if ( $got === $want ) { echo "  ok    $name\n"; return; }
    $failed++;
    printf( "  FAIL  %s\n          expected %s, got %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
function backup( array $data ): string {
    global $tmp;
    $f = $tmp . '/backup-' . uniqid() . '.json';
    file_put_contents( $f, json_encode( $data + [ 'meta' => [ 'export_type' => 'full_backup', 'export_version' => '1.0' ], 'daily_summary' => [] ] ) );
    return $f;
}
function import_settings( array $settings ): void {
    NAWS_Export::import_full_backup_meta( backup( [ 'settings' => $settings ] ), true );
}

// Child process: an upload too big to decode, which PHP kills half way.
if ( ( $argv[1] ?? '' ) === '--fatal' ) {
    file_put_contents( $tmp . '/big.json', '[' . str_repeat( '[1],', 1000000 ) . '1]' );
    $_FILES['naws_import_file'] = [ 'name' => 'big.json', 'tmp_name' => $tmp . '/big.json', 'size' => 10, 'error' => UPLOAD_ERR_OK ];
    register_shutdown_function( function () {
        echo "\nplanned:", count( $GLOBALS['events'] ), ' fatal:', (int) str_contains( error_get_last()['message'] ?? '', 'memory' ), "\n";
    } );
    ini_set( 'display_errors', '0' );
    ini_set( 'memory_limit', '32M' );
    ( new ReflectionClass( 'NAWS_Admin' ) )->newInstanceWithoutConstructor()->handle_import_upload();
    exit;
}

echo "\n1. NULL stays NULL\n";
$day = [ 'module_id' => 'st1', 'station_id' => 'st1', 'day_date' => '2026-01-02' ];
$t   = 'wp_naws_daily_summary';
$wpdb->rows[ $t ]['st1|2026-01-02'] = $day + [ 'temp_avg' => '7.5', 'rain_sum' => '3.2', 'co2_avg' => null ];
$file = backup( [ 'daily_summary' => [
    $day + [ 'temp_avg' => null, 'rain_sum' => 0, 'pressure_avg' => 1013.2 ],
    [ 'day_date' => '2026-01-03', 'temp_avg' => 'n/a', 'temp_min' => 0.0, 'rain_sum' => null ] + $day,
] ] );
$res = NAWS_Export::import_weather_data( $file, 0, 500 );
$old = $wpdb->rows[ $t ]['st1|2026-01-02'];
$new = $wpdb->rows[ $t ]['st1|2026-01-03'];
check( 'both rows imported', [ $res['imported'], $res['skipped'], $res['done'] ], [ 2, 0, true ] );
check( 'NULL does not overwrite a stored value', $old['temp_avg'], '7.5' );
check( 'a real 0 is imported', (float) $old['rain_sum'], 0.0 );
check( 'and stays a value, not NULL', $old['rain_sum'] === null, false );
check( 'a value replaces an empty field', (float) $old['pressure_avg'], 1013.2 );
check( 'an unmeasured field stays NULL', $old['co2_avg'], null );
check( 'new day: NULL stays NULL', $new['rain_sum'], null );
check( 'new day: text is not a reading', $new['temp_avg'], null );
check( 'new day: 0 degrees is one', (float) ( $new['temp_min'] ?? 99 ), 0.0 );

$m = 'wp_naws_modules';
$wpdb->rows[ $m ]['st1|'] = [ 'module_id' => 'st1', 'latitude' => '51.9', 'longitude' => '7.6', 'battery_vp' => '5000' ];
NAWS_Export::import_full_backup_meta( backup( [ 'modules' => [
    [ 'module_id' => 'st1', 'station_id' => 'st1', 'module_name' => 'Haus', 'latitude' => null, 'battery_vp' => null, 'firmware' => 12 ],
] ] ) );
$mod = $wpdb->rows[ $m ]['st1|'];
check( 'module: position is not replaced by 0', $mod['latitude'], '51.9' );
check( 'module: battery is not replaced', $mod['battery_vp'], '5000' );
check( 'module: name and firmware are imported', [ $mod['module_name'], $mod['firmware'] ], [ 'Haus', '12' ] );

echo "\n2. Credentials stay on the site\n";
$export = new ReflectionMethod( 'NAWS_Export', 'get_exportable_settings' );
if ( PHP_VERSION_ID < 80100 ) $export->setAccessible( true );
$id  = NAWS_Crypto::encrypt( 'my-id' );
$sec = NAWS_Crypto::encrypt( 'my-secret' );
// Same envelope, but not made with this site's key.
$foreign = NAWS_Crypto::PREFIX . base64_encode( str_repeat( 'x', 60 ) );

$GLOBALS['opts'] = [
    'naws_settings' => [ 'client_id' => $id, 'client_secret' => $sec, 'cron_interval' => 20 ],
    'naws_rest_api' => [ 'enabled' => true, 'api_key' => 'naws_enc:LOCALKEY', 'rate_limit' => 120 ],
];
$out = $export->invoke( null );
check( 'export: no credentials', array_intersect_key( $out['naws_settings'], [ 'client_id' => 1, 'client_secret' => 1 ] ), [] );
check( 'export: other settings are there', $out['naws_settings']['cron_interval'] ?? null, 20 );

import_settings( [ 'naws_settings' => [ 'client_id' => $foreign, 'client_secret' => $foreign, 'cron_interval' => 30 ] ] );
check( 'old backup: local credentials stay', [ get_option( 'naws_settings' )['client_id'], get_option( 'naws_settings' )['client_secret'] ], [ $id, $sec ] );
check( 'old backup: settings are imported', get_option( 'naws_settings' )['cron_interval'], 30 );

$GLOBALS['opts']['naws_settings'] = [];
import_settings( [ 'naws_settings' => [ 'client_id' => $foreign, 'client_secret' => $foreign, 'cron_interval' => 30 ] ] );
check( 'no local ones, unreadable import: dropped', array_key_exists( 'client_id', get_option( 'naws_settings' ) ), false );
import_settings( [ 'naws_settings' => [ 'client_id' => $id, 'client_secret' => $foreign, 'cron_interval' => 30 ] ] );
check( 'only one of the pair readable: dropped', array_key_exists( 'client_id', get_option( 'naws_settings' ) ), false );
import_settings( [ 'naws_settings' => [ 'client_id' => $id, 'client_secret' => $sec, 'cron_interval' => 30 ] ] );
check( 'no local ones, same key: kept', NAWS_Crypto::decrypt( get_option( 'naws_settings' )['client_secret'] ?? '' ), 'my-secret' );

echo "\n3. REST settings\n";
check( 'export: switch and limit from naws_rest_api', $out['naws_rest_api'] ?? null, [ 'enabled' => true, 'rate_limit' => 120 ] );
check( 'export: no key anywhere', strpos( json_encode( $out ), 'LOCALKEY' ), false );
import_settings( [ 'naws_rest_api' => [ 'enabled' => false, 'rate_limit' => 9999, 'api_key' => 'evil' ] ] );
check( 'import: switch and clamped limit, own key', get_option( 'naws_rest_api' ), [ 'enabled' => false, 'api_key' => 'naws_enc:LOCALKEY', 'rate_limit' => 600 ] );
$GLOBALS['opts']['naws_rest_api']['enabled'] = true;
import_settings( [ 'naws_rest_enabled' => 0, 'naws_rest_rate_limit' => 60 ] );
check( 'old backup: does not switch the API off', get_option( 'naws_rest_api' )['enabled'], true );
check( 'old backup: writes no dead option', get_option( 'naws_rest_enabled', 'none' ), 'none' );

echo "\n4. The uploaded file\n";
$admin  = ( new ReflectionClass( 'NAWS_Admin' ) )->newInstanceWithoutConstructor();
$upload = function () use ( $admin ): string {
    $src = backup( [ 'daily_summary' => [ [ 'module_id' => 'a', 'station_id' => 'a', 'day_date' => '2026-01-01' ], [ 'module_id' => 'a', 'station_id' => 'a', 'day_date' => '2026-01-02' ] ] ] );
    $_FILES['naws_import_file'] = [ 'name' => 'naws-full-backup-2026-01-02.json', 'tmp_name' => $src, 'size' => 10, 'error' => UPLOAD_ERR_OK ];
    try { $admin->handle_import_upload(); } catch ( RuntimeException $e ) { $GLOBALS['redirect'] = $e->getMessage(); }
    return (string) get_transient( 'naws_import_temp_file' );
};
$first = $upload();
check( 'upload accepted', str_contains( $GLOBALS['redirect'], 'import_ready=1' ) && file_exists( $first ), true );
check( 'name cannot be guessed', preg_match( '/^naws-import-[a-f0-9]{32}\.json$/', basename( $first ) ), 1 );
check( 'deletion of a leftover is planned', array_column( $GLOBALS['events'], 1 ), [ [ $first ] ] );
$second = $upload();
clearstatcache();
check( 'second upload deletes the first', [ file_exists( $first ), file_exists( $second ) ], [ false, true ] );
check( 'and leaves one planned deletion', array_column( $GLOBALS['events'], 1 ), [ [ $second ] ] );

NAWS_Export::import_weather_data( $second, 0, 1 );
clearstatcache();
check( 'more chunks to come: file stays', file_exists( $second ), true );
$r = NAWS_Export::import_weather_data( $second, 1, 1 );
clearstatcache();
check( 'last chunk: file is gone', [ $r['done'], file_exists( $second ) ], [ true, false ] );
check( 'last chunk: transients and event too', [ $GLOBALS['transients'], $GLOBALS['events'] ], [ [], [] ] );

if ( method_exists( 'NAWS_Export', 'delete_leftover' ) ) {
    $left  = $tmp . '/naws-import-' . str_repeat( 'a', 32 ) . '.json';
    $other = $tmp . '/photo.json';
    touch( $left );
    touch( $other );
    NAWS_Export::delete_leftover( $left );
    NAWS_Export::delete_leftover( $other );
    clearstatcache();
    check( 'WP-Cron deletes a leftover and nothing else', [ file_exists( $left ), file_exists( $other ) ], [ false, true ] );
} else {
    check( 'WP-Cron deletes leftovers', false, true );
}
$third = $upload();
NAWS_Cron::deactivate();
clearstatcache();
check( 'deactivation deletes a pending upload', file_exists( $third ), false );
$fourth = $upload();
$GLOBALS['transients'] = []; // expired after an hour, the event is still to come
NAWS_Cron::deactivate();
clearstatcache();
check( 'also when only the event knows it', [ file_exists( $fourth ), $GLOBALS['events'] ], [ false, [] ] );

$before = count( glob( $tmp . '/naws-import-*' ) );
file_put_contents( $tmp . '/bad.json', '{"meta":1}' );
$_FILES['naws_import_file'] = [ 'name' => 'bad.json', 'tmp_name' => $tmp . '/bad.json', 'size' => 10, 'error' => UPLOAD_ERR_OK ];
try { $admin->handle_import_upload(); } catch ( RuntimeException $e ) { $GLOBALS['redirect'] = $e->getMessage(); }
check( 'invalid file: neither file nor event stays', [ str_contains( $GLOBALS['redirect'], 'import_error' ), count( glob( $tmp . '/naws-import-*' ) ) - $before, $GLOBALS['events'] ], [ true, 0, [] ] );
$child = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --fatal 2>&1' );
check( 'too big for the memory limit: deletion is planned', (bool) preg_match( '/planned:1 fatal:1/', $child ), true );

echo "\n5. Module names and row order\n";
$run_export = function ( string $method ): array {
    $level = error_reporting( E_ALL & ~E_WARNING ); // header() after the test's own output
    ob_start();
    try { NAWS_Export::$method(); } catch ( RuntimeException $e ) { $sql = $e->getMessage(); }
    error_reporting( $level );
    return [ $sql ?? '', (string) ob_get_clean() ];
};
$GLOBALS['opts']['naws_module_display_names'] = [ 'st1' => 'Dachboden' ];
[ $full_sql, $full ] = $run_export( 'export_full_backup' );
[ $wx_sql, $wx ]     = $run_export( 'export_weather_data' );
check( 'batches have a fixed order', [ str_contains( $full_sql, 'ORDER BY day_date ASC, id ASC' ), str_contains( $wx_sql, 'ORDER BY day_date ASC, id ASC' ) ], [ true, true ] );
$full = json_decode( $full . ']}', true );
check( 'full backup carries the names', $full['module_display_names'] ?? null, [ 'st1' => 'Dachboden' ] );
check( 'weather export does not', str_contains( $wx, 'Dachboden' ), false );

$names = backup( [ 'module_display_names' => [ 'st1' => 'Neu', 'st2' => 'Garten <b>x</b>', 'st3' => [ 'x' ] ] ] );
NAWS_Export::import_full_backup_meta( $names, false );
check( 'without overwrite: only missing names are filled in', get_option( 'naws_module_display_names' ), [ 'st1' => 'Dachboden', 'st2' => 'Garten x' ] );
NAWS_Export::import_full_backup_meta( $names, true );
check( 'with overwrite: replaced', get_option( 'naws_module_display_names' ), [ 'st1' => 'Neu', 'st2' => 'Garten x' ] );
NAWS_Export::import_full_backup_meta( backup( [] ), true );
check( 'old backup without names: nothing lost', count( get_option( 'naws_module_display_names' ) ), 2 );

echo $failed ? "\n$failed failed\n" : "\nall passed\n";
exit( $failed ? 1 : 0 );
