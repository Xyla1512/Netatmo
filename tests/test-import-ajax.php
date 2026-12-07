<?php
/**
 * Tests fuer die AJAX-Endpunkte des Hintergrund-Imports.
 *
 * Die Import-Seite startet, beobachtet, bricht ab und setzt fort -- jeder
 * Endpunkt prueft Nonce und manage_options, Datumsangaben werden streng
 * gelesen, und ein zweiter Start bei laufendem Auftrag wird abgelehnt (zwei
 * Tabs, Neuladen der Seite).
 *
 *   php tests/test-import-ajax.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );

class NAWS_Test_Sent extends Exception {}

$GLOBALS['opts']   = [];
$GLOBALS['can']    = true;
$GLOBALS['sent']   = null;
$GLOBALS['events'] = [];
function add_action( ...$a ) {}
function check_ajax_referer( ...$a ) { return true; }
function current_user_can( $c ) { return $GLOBALS['can']; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_unslash( $s ) { return $s; }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function wp_clear_scheduled_hook( $h ) { $GLOBALS['events'] = []; }
function wp_schedule_single_event( $t, $h ) { $GLOBALS['events'][] = [ $t, $h ]; return true; }
function wp_next_scheduled( $h ) { return $GLOBALS['events'][0][0] ?? false; }
function wp_doing_cron() { return false; }
function naws_timezone(): DateTimeZone { return new DateTimeZone( 'UTC' ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error {
    private $code; private $msg; private $data;
    public function __construct( $code = '', $msg = '', $data = null ) { $this->code = $code; $this->msg = $msg; $this->data = $data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->msg; }
    public function get_error_data() { return $this->data; }
}
require_once __DIR__ . '/i18n-stubs.php';
function wp_send_json_success( $data = null ) { $GLOBALS['sent'] = [ 'ok' => true, 'data' => $data ]; throw new NAWS_Test_Sent(); }
function wp_send_json_error( $data = null, $code = null ) { $GLOBALS['sent'] = [ 'ok' => false, 'data' => $data, 'code' => $code ]; throw new NAWS_Test_Sent(); }

class NAWS_Logger { public static function warning( ...$a ) {} public static function error( ...$a ) {} public static function info( ...$a ) {} }
class NAWS_Helpers { public static function display_name( $m ) { return $m['module_name']; } }
class NAWS_Database {
    public static function get_modules( $only_active = false ) {
        return [ [ 'module_id' => 'b', 'module_type' => 'NAMain', 'station_id' => 'b', 'module_name' => 'Basis' ] ];
    }
    public static function flush_caches() {}
}

require_once __DIR__ . '/../includes/class-naws-call-counter.php';
require_once __DIR__ . '/../includes/class-naws-api.php';
require_once __DIR__ . '/../includes/class-naws-importer-v2.php';
require_once __DIR__ . '/../includes/class-naws-import-job.php';
require_once __DIR__ . '/../includes/class-naws-ajax.php';

$passed = 0;
$failed = 0;

function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

/** Ruft einen Endpunkt mit $_POST auf und gibt die gesendete Antwort zurueck. */
function call( string $method, array $post = [] ): array {
    $_POST = $post + [ 'nonce' => 'x' ];
    $GLOBALS['sent'] = null;
    $ajax = ( new ReflectionClass( 'NAWS_Ajax' ) )->newInstanceWithoutConstructor();
    try { $ajax->$method(); } catch ( NAWS_Test_Sent $e ) {}
    return $GLOBALS['sent'] ?? [ 'ok' => null ];
}

echo "\nAJAX-Endpunkte des Hintergrund-Imports\n" . str_repeat( '-', 74 ) . "\n";

$GLOBALS['can'] = false;
$r = call( 'import_start', [ 'from' => '2025-01-01', 'to' => '2025-01-31' ] );
check( 'ohne Recht abgelehnt', [ $r['ok'], $r['code'] ?? null ], [ false, 403 ] );
$r = call( 'import_status' );
check( 'Status ohne Recht abgelehnt', $r['ok'], false );
$GLOBALS['can'] = true;

$r = call( 'import_start', [ 'from' => '2026-12-10', 'to' => '2026-12-01' ] );
check( 'Von nach Bis abgelehnt', [ $r['ok'], $r['data']['code'] ?? null ], [ false, 'import_range' ] );
$r = call( 'import_start', [ 'from' => '2025-02-30', 'to' => '2025-03-31' ] );
check( 'ungueltiges Datum abgelehnt', $r['data']['code'] ?? null, 'import_range' );
$r = call( 'import_start', [ 'from' => '2025-01-01', 'to' => gmdate( 'Y-m-d' ) ] );
check( 'heute als Ende abgelehnt', $r['data']['code'] ?? null, 'import_range' );

$r = call( 'import_start', [ 'from' => '2025-01-01', 'to' => '2025-01-31' ] );
check( 'Start ok', $r['ok'], true );
check( 'Start liefert Stand', $r['data']['status'] ?? null, 'running' );
check( 'Start plant Ereignis', count( $GLOBALS['events'] ), 1 );

$r = call( 'import_start', [ 'from' => '2025-01-01', 'to' => '2025-01-31' ] );
check( 'zweiter Start abgelehnt', $r['data']['code'] ?? null, 'import_running' );

$r = call( 'import_estimate', [ 'from' => '2025-01-01', 'to' => '2025-01-31' ] );
check( 'Schaetzung', [ $r['data']['calls'] ?? null, $r['data']['seconds'] ?? null ], [ 1, 0 ] );

$r = call( 'import_cancel' );
check( 'Abbrechen', $r['data']['status'] ?? null, 'cancelled' );
check( 'Abbrechen leert Ereignis', count( $GLOBALS['events'] ), 0 );

$GLOBALS['opts']['naws_import_job'] = [ 'status' => 'halted', 'next_due' => 0 ] + $GLOBALS['opts']['naws_import_job'];
// Ein alter Tab darf einen angehaltenen Import nicht durch einen neuen ersetzen.
$r = call( 'import_start', [ 'from' => '2025-01-01', 'to' => '2025-01-31' ] );
check( 'Start bei angehaltenem Import abgelehnt', $r['data']['code'] ?? null, 'import_halted' );

$r = call( 'import_resume' );
check( 'Fortsetzen', $r['data']['status'] ?? null, 'running' );

// Toter Endpunkt ist weg.
check( 'kein naws_import_get_jobs mehr', strpos( file_get_contents( __DIR__ . '/../includes/class-naws-ajax.php' ), 'naws_import_get_jobs' ), false );
// Deinstallation raeumt die Stations-Zeitzonen mit ab.
check( 'Deinstallation loescht Zeitzonen', strpos( file_get_contents( __DIR__ . '/../uninstall.php' ), "delete_option( 'naws_station_timezones' )" ) !== false, true );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
