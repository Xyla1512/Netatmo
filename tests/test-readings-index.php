<?php
/**
 * Index (module_id, parameter, recorded_at) der Messwerte-Tabelle und die
 * Schreibfehler des Verlauf-Imports.
 *
 * Die Abfrage der neuesten Messwerte gruppiert nach Modul und Messgroesse.
 * Ohne passenden Index liest sie dafuer die ganze Tabelle. Bestehende Seiten
 * bekommen den Index ueber WP-Cron, damit kein Seitenaufruf auf ein langes
 * ALTER TABLE wartet.
 *
 *   php tests/test-readings-index.php
 *
 * @package NAWS
 */
$naws_abs = rtrim( sys_get_temp_dir(), '/\\' ) . '/naws-test-idx-' . getmypid() . '/';
@mkdir( $naws_abs . 'wp-admin/includes', 0777, true );
file_put_contents( $naws_abs . 'wp-admin/includes/upgrade.php', "<?php\n" );
define( 'ABSPATH', $naws_abs );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'NAWS_TABLE_MODULES',  'naws_modules' );
define( 'NAWS_TABLE_READINGS', 'naws_readings' );
define( 'NAWS_TABLE_DAILY',    'naws_daily_summary' );
define( 'NAWS_DB_VERSION',     '1.6' );

$events = [];
$opts   = [];
function get_option( $k, $d = false )       { global $opts; return $opts[ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { global $opts; $opts[ $k ] = $v; return true; }
function esc_sql( $s )                      { return $s; }
function dbDelta( $sql )                    { $GLOBALS['ddl'][] = $sql; return []; }
function wp_next_scheduled( $h )            { global $events; return $events[ $h ] ?? false; }
function wp_schedule_single_event( $t, $h ) { global $events; $events[ $h ] = $t; return true; }
function naws_timezone()                    { return new DateTimeZone( 'UTC' ); }
class WP_Error {
    public function __construct( private $c = '', private $m = '', private $d = null ) {}
    public function get_error_code() { return $this->c; }
    public function get_error_message() { return $this->m; }
    public function get_error_data() { return $this->d; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class NAWS_Logger {
    public static $errors = [];
    public static function error( $c, $m, $x = [] ) { self::$errors[] = $m; }
    public static function warning( ...$a ) {}
    public static function info( ...$a ) {}
}
class NAWS_Cron { const HOOK_INDEX = 'naws_add_index'; public static function schedule() {} }
class NAWS_API {
    public static $reply = [];
    public function get_measure( ...$a ) { return self::$reply; }
}
class IDX_WPDB {
    public $prefix = 'wp_'; public $last_error = ''; public $raw = []; public $has_index = false; public $ok = true;
    public function prepare( $q, ...$a ) { return $q; }
    public function get_charset_collate() { return ''; }
    public function get_results( $q, $o = null ) {
        if ( str_contains( $q, 'SHOW INDEX' ) ) { return $this->has_index ? [ 1 ] : []; }
        return [ 1 ];
    }
    public function get_var( $q ) { return 'x'; }
    public function get_col( $q ) { return [ 'humidity_avg', 'indoor_temp_avg', 'indoor_humidity_avg', 'co2_avg', 'noise_avg', 'wind_avg', 'gust_max', 'wind_angle', 'battery_percent', 'wifi_status', 'reachable', 'last_status_store', 'last_message' ]; }
    public function query( $q ) {
        $this->raw[] = $q;
        if ( ! $this->ok ) { $this->last_error = 'disk full'; return false; }
        if ( str_contains( $q, 'ADD KEY idx_module_param_time' ) ) { $this->has_index = true; }
        return 1;
    }
}
$wpdb = new IDX_WPDB();
require_once dirname( __DIR__ ) . '/includes/class-naws-database.php';
require_once dirname( __DIR__ ) . '/includes/class-naws-importer-v2.php';

$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
$adds = fn() => count( array_filter( $wpdb->raw, fn( $q ) => str_contains( $q, 'ADD KEY idx_module_param_time' ) ) );

echo "\nIndex\n";
NAWS_Database::install();
$readings = implode( '', array_filter( $GLOBALS['ddl'], fn( $s ) => str_contains( $s, 'wp_naws_readings' ) ) );
check( 'neue Tabelle bringt ihn mit', (bool) preg_match( '/KEY idx_module_param_time\s+\(module_id, parameter, recorded_at\)/', $readings ), true );
check( 'bestehende Tabelle: geplant, nicht im Seitenaufruf', [ isset( $events['naws_add_index'] ), $adds() ], [ true, 0 ] );
$first = $events['naws_add_index'];
NAWS_Database::install();
check( 'zweiter Aufruf plant nicht doppelt', $events['naws_add_index'], $first );
NAWS_Database::add_readings_index();
check( 'Cron legt ihn an', [ $adds(), $wpdb->has_index ], [ 1, true ] );
NAWS_Database::add_readings_index();
check( 'nur einmal', $adds(), 1 );
$events = [];
NAWS_Database::install();
check( 'vorhanden: nichts mehr geplant', $events, [] );
$wpdb->has_index = false; $wpdb->ok = false;
NAWS_Database::add_readings_index();
check( 'Fehlschlag steht im Protokoll', count( NAWS_Logger::$errors ), 1 );
$cron = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-naws-cron.php' );
check( 'Cron-Hook ist angeschlossen', str_contains( $cron, "add_action( self::HOOK_INDEX," ), true );
check( 'Plugin erwartet Schema 1.6', str_contains( (string) file_get_contents( dirname( __DIR__ ) . '/xtx-integration-for-netatmo.php' ), "'NAWS_DB_VERSION',     '1.6'" ), true );
check( 'Deinstallation raeumt den Termin ab', str_contains( (string) file_get_contents( dirname( __DIR__ ) . '/uninstall.php' ), "wp_unschedule_hook( 'naws_add_index' )" ), true );

echo "\nImport: Schreibfehler\n";
NAWS_API::$reply = [ '0' => [ 5.0, 1.0, 9.0, 60 ], '86400' => [ 6.0, 2.0, 9.5, 61 ] ];
$wpdb->ok = true; $wpdb->last_error = '';
$r = NAWS_Importer::fetch_chunk( 'st', 'mod', 'NAModule1', 0, 2 * 86400 - 1 );
check( 'gespeichert: zaehlt beide Tage', is_wp_error( $r ) ? $r->get_error_message() : $r['inserted'], 2 );
$wpdb->ok = false;
$r = NAWS_Importer::fetch_chunk( 'st', 'mod', 'NAModule1', 0, 2 * 86400 - 1 );
check( 'nicht gespeichert: Fehler statt Erfolg', is_wp_error( $r ) ? $r->get_error_code() : $r, 'db_write_failed' );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
