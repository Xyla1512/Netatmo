<?php
/**
 * Tests fuer die Sprache der oeffentlichen AJAX-Antworten.
 *
 * admin-ajax.php kennt die Seite nicht, die es ruft: WordPress antwortet dort
 * in der Sprache der Website (Besucher) oder des Profils (angemeldet). Auf
 * einer englischen Seite einer deutschen Website stand der Luftdrucktrend
 * deshalb erst als "stable" da und nach dem ersten Abruf als "stabil"
 * (gefunden am 28.12.2026 auf /en/live-demo/). Die AJAX-Adresse traegt jetzt
 * die Sprache der Seite, und die oeffentlichen Handler schalten darauf um.
 *
 *   php tests/test-ajax-locale.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );

class NAWS_Test_Sent extends Exception {}

$GLOBALS['locale']    = 'de_DE';                    // Sprache der laufenden Anfrage
$GLOBALS['installed'] = [ 'en_US', 'de_DE' ];
$GLOBALS['log']       = [];

function determine_locale() { return $GLOBALS['locale']; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function add_action( ...$a ) {}
function wp_unslash( $s ) { return $s; }
function sanitize_text_field( $s ) { return is_string( $s ) ? trim( strip_tags( $s ) ) : ''; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function check_ajax_referer( ...$a ) { $GLOBALS['log'][] = 'nonce'; return true; }
function nocache_headers() {}
// Wie im Kern: gleiche oder nicht installierte Sprache ergibt false.
function switch_to_locale( $l ) {
    if ( $l === $GLOBALS['locale'] || ! in_array( $l, $GLOBALS['installed'], true ) ) { return false; }
    $GLOBALS['locale'] = $l;
    $GLOBALS['log'][]  = 'switch ' . $l;
    return true;
}
final class NAWS_Plugin {
    public static function instance() { return new self(); }
    public function load_textdomain() { $GLOBALS['log'][] = 'textdomain ' . determine_locale(); }
}
// Hier endet jeder Handler: der erste Datenbankzugriff kommt nach dem Umschalten.
class NAWS_Database {
    public static function __callStatic( $n, $a ) { throw new NAWS_Test_Sent( $n ); }
}
class NAWS_Month_Review {
    const YEARS_DEFAULT = 5;
    const YEARS_MAX     = 10;
    public static function valid_month( $m ) { throw new NAWS_Test_Sent( 'valid_month' ); }
}
class NAWS_Test_Wpdb {
    public $prefix = 'wp_';
    public function __call( $n, $a ) { throw new NAWS_Test_Sent( $n ); }
}
$GLOBALS['wpdb'] = new NAWS_Test_Wpdb();
define( 'NAWS_TABLE_DAILY', 'naws_daily_summary' );

require_once dirname( __DIR__ ) . '/includes/class-naws-helpers.php';
require_once dirname( __DIR__ ) . '/includes/class-naws-ajax.php';

$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

/** Ruft einen Handler wie admin-ajax.php und gibt zurueck, was geschah. */
function rufe( string $handler, array $get ): array {
    $GLOBALS['locale'] = 'de_DE';
    $GLOBALS['log']    = [];
    $_GET              = $get;
    $_POST             = [];
    try {
        NAWS_Ajax::instance()->$handler();
    } catch ( NAWS_Test_Sent $e ) {
        unset( $e );
    }
    return $GLOBALS['log'];
}

echo "Die AJAX-Adresse traegt die Sprache der Seite\n";
$has = method_exists( 'NAWS_Helpers', 'public_ajax_url' );
$GLOBALS['locale'] = 'en_US';
check( 'englische Seite', $has ? NAWS_Helpers::public_ajax_url() : null, 'https://example.test/wp-admin/admin-ajax.php?naws_lang=en_US' );
$GLOBALS['locale'] = 'de_DE';
check( 'deutsche Seite', $has ? NAWS_Helpers::public_ajax_url() : null, 'https://example.test/wp-admin/admin-ajax.php?naws_lang=de_DE' );

echo "Jeder oeffentliche Handler mit Text schaltet um, nach der Nonce-Pruefung\n";
foreach ( [ 'get_latest', 'get_chart_data', 'get_history_data', 'get_heatmap_data', 'get_month_review' ] as $handler ) {
    check( $handler, rufe( $handler, [ 'naws_lang' => 'en_US' ] ), [ 'nonce', 'switch en_US', 'textdomain en_US' ] );
}

echo "Alles andere laesst die Sprache in Ruhe\n";
check( 'ohne Angabe (alte Seite im Cache)', rufe( 'get_latest', [] ), [ 'nonce' ] );
check( 'gleiche Sprache', rufe( 'get_latest', [ 'naws_lang' => 'de_DE' ] ), [ 'nonce' ] );
check( 'nicht installierte Sprache', rufe( 'get_latest', [ 'naws_lang' => 'fr_FR' ] ), [ 'nonce' ] );
check( 'Pfad statt Sprache', rufe( 'get_latest', [ 'naws_lang' => '../../en_US' ] ), [ 'nonce' ] );
check( 'Array statt Text', rufe( 'get_latest', [ 'naws_lang' => [ 'en_US' ] ] ), [ 'nonce' ] );

echo "Keine oeffentliche Ausgabe schreibt die nackte Adresse\n";
$root = dirname( __DIR__ );
foreach ( array_merge( glob( $root . '/templates/*.php' ), [ $root . '/includes/class-naws-shortcodes.php' ] ) as $file ) {
    check( basename( $file ), (bool) preg_match( '/admin_url\(\s*[\'"]admin-ajax\.php/', file_get_contents( $file ) ), false );
}

printf( "\n%d ok, %d fehlgeschlagen\n", $passed, $failed );
exit( $failed ? 1 : 0 );
