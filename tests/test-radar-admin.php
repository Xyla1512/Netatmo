<?php
/**
 * Regenradar im Backend: Schalter, Leeren-Knopf, Tagesaufraeumen,
 * Deinstallation, Offenlegung. Prueft den Quelltext, der Ablauf selbst
 * steht in test-radar-store.php und test-radar-render.php.
 *
 *   php tests/test-radar-admin.php
 *
 * @package NAWS
 */
$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
$R     = dirname( __DIR__ ) . '/';
$admin = (string) file_get_contents( $R . 'includes/class-naws-admin.php' );
$ajax  = (string) file_get_contents( $R . 'includes/class-naws-ajax.php' );
$view  = (string) file_get_contents( $R . 'admin/views/settings.php' );
$js    = (string) file_get_contents( $R . 'assets/js/admin.js' );
$cron  = (string) file_get_contents( $R . 'includes/class-naws-cron.php' );
$un    = (string) @file_get_contents( $R . 'uninstall.php' );

echo "\nSchalter und Knopf\n" . str_repeat( '-', 74 ) . "\n";
check( 'Schalter wird sanitiert (versteckte 0)', str_contains( $admin, "\$clean['radar_enabled'] = empty( \$input['radar_enabled'] ) ? 0 : 1;" ), true );
check( 'Schalter im Formular mit versteckter 0',  str_contains( $view, '<input type="hidden" name="naws_settings[radar_enabled]" value="0">' ), true );
check( 'Schalter-Haken',                          str_contains( $view, 'name="naws_settings[radar_enabled]" value="1"' ), true );
check( 'Knopf im Block',                          str_contains( $view, 'id="naws-radar-clear"' ), true );
check( 'AJAX-Aktion registriert',                 str_contains( $ajax, "add_action( 'wp_ajax_naws_radar_clear'" ), true );
check( 'Handler prueft Nonce',                    (bool) preg_match( '/function radar_clear\(\).*?check_ajax_referer\( \'naws_admin_nonce\', \'nonce\' \)/s', $ajax ), true );
check( 'Handler prueft Recht',                    (bool) preg_match( '/function radar_clear\(\).*?current_user_can\( \'manage_options\' \)/s', $ajax ), true );
check( 'Handler leert',                           (bool) preg_match( '/function radar_clear\(\).*?NAWS_Radar_Store::clear_all\(\)/s', $ajax ), true );
check( 'JS ruft die Aktion',                      str_contains( $js, "action: 'naws_radar_clear'" ), true );
check( 'Hinweis bei schreibgeschuetztem Uploads-Ordner', (bool) preg_match( "/! wp_is_writable\( \\\$naws_rd_up\['basedir'\] \).*?esc_html_e\( 'The uploads folder is not writable, so the rain radar cannot store images\./s", $view ), true );
check( 'Hilfetext: Karte einmal je Ausschnitt', str_contains( $view, 'map tiles from OpenStreetMap once per map section' ), true );
$sc = (string) file_get_contents( $R . 'includes/class-naws-shortcodes.php' );
check( 'sc_radar: Stile auch fuer den Admin-Hinweis', (bool) preg_match( "/function sc_radar\(.*?if \( '' !== \\\$html \) \{\s*\\\$this->enqueue_frontend_styles\(\);.*?if \( false !== strpos\( \\\$html, 'data-naws-radar' \) \) \{\s*wp_enqueue_script\( 'naws-radar' \);/s", $sc ), true );
check( 'JS-Strings vorhanden',                  str_contains( $admin, "'radar_clear_confirm'" ) && str_contains( $admin, "'radar_cleared'" ), true );

echo "\nQuellen-Einstellung (seit Bright Sky)\n" . str_repeat( '-', 74 ) . "\n";
define( 'ABSPATH', __DIR__ );
$GLOBALS['naws_stored'] = [];
function get_option( $key, $default = false ) { return 'naws_settings' === $key ? $GLOBALS['naws_stored'] : $default; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function do_action( ...$a ) {}
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
require_once __DIR__ . '/i18n-stubs.php';
class NAWS_Crypto { public static function is_encrypted( $s ) { return false; } public static function encrypt( $s ) { return $s; } public static function migrate() {} }
class NAWS_Forecast { public static function flush_cache() {} }
require_once $R . 'includes/class-naws-widget-data.php';
require_once $R . 'includes/class-naws-cron.php';
require_once $R . 'includes/class-naws-admin.php';
$adm = ( new ReflectionClass( 'NAWS_Admin' ) )->newInstanceWithoutConstructor();
foreach ( [ 'auto', 'brightsky', 'dwd', 'rainviewer' ] as $v ) {
    check( "Sanitizer: radar_source=$v bleibt", $adm->sanitize_settings( [ 'radar_source' => $v ] )['radar_source'] ?? null, $v );
}
foreach ( [ 'foo', '', 'DWD', [ 'dwd' ] ] as $v ) {
    check( 'Sanitizer: ' . json_encode( $v ) . ' wird auto', $adm->sanitize_settings( [ 'radar_source' => $v ] )['radar_source'] ?? null, 'auto' );
}
check( 'Sanitizer: nicht gesendet, nicht angefasst', array_key_exists( 'radar_source', $adm->sanitize_settings( [ 'forecast_days' => 3 ] ) ), false );
check( 'Auswahlliste im Formular',        str_contains( $view, '<select name="naws_settings[radar_source]"' ), true );
// Die Zeile der Ansicht, die die Quelle liest, mit einer Option OHNE den Schluessel:
// kein "Undefined array key", und "auto" ist gewaehlt.
preg_match( '/<\?php (\$naws_rd_src = .*?) \?>/s', $view, $mm );
$snippet = $mm[1] ?? '';
$warned  = [];
set_error_handler( function ( $no, $str ) use ( &$warned ) { $warned[] = $str; return true; } );
foreach ( [ [ [], 'auto' ], [ [ 'radar_source' => 'dwd' ], 'dwd' ], [ [ 'radar_source' => 'bogus' ], 'auto' ] ] as [ $options, $want ] ) {
    $naws_rd_src = null;
    eval( $snippet );
    check( 'Ansicht: ' . json_encode( $options ) . ' waehlt ' . $want, $naws_rd_src, $want );
}
restore_error_handler();
check( 'Ansicht: keine Warnung bei fehlendem Schluessel', $warned, [] );
check( 'vier Optionen',                   preg_match_all( '/<option value="(auto|brightsky|dwd|rainviewer)"/', $view ), 4 );
check( 'gewaehlte Option markiert (selected())', (bool) preg_match( '/<option value="dwd"[^>]*<\?php selected\( \$naws_rd_src, \'dwd\' \); \?>/', $view ), true );
check( 'Optionstext Automatic',           str_contains( $view, 'Automatic (recommended): Bright Sky in Germany, DWD map server as fallback, RainViewer elsewhere' ), true );
check( 'Optionstexte: DWD map server only, RainViewer', str_contains( $view, "'DWD map server only'" ) && str_contains( $view, "'RainViewer'" ), true );
$scv = (string) file_get_contents( $R . 'admin/views/shortcodes.php' );
check( 'Shortcode-Tabelle: brightsky',    str_contains( $scv, 'auto (Bright Sky in Germany, RainViewer elsewhere), brightsky, dwd (DWD map server only) or rainviewer' ), true );
check( 'sc_radar: source ohne Vorgabe (Einstellung greift)', (bool) preg_match( "/function sc_radar\(.*?'source' => '',/s", $sc ), true );

echo "\nCron und Deinstallation\n" . str_repeat( '-', 74 ) . "\n";
check( 'Tagesaufraeumen nach der Aufbewahrung',   (bool) preg_match( '/\$this->run_retention\(\);.*?NAWS_Radar::daily_cleanup\(\)/s', $cron ), true );
check( 'deactivate raeumt geplante Laeufe',      str_contains( $cron, "wp_unschedule_hook( 'naws_radar_refresh' )" ), true );
check( 'deactivate: kein clear_scheduled_hook',   str_contains( $cron, "wp_clear_scheduled_hook( 'naws_radar_refresh' )" ), false );
check( 'uninstall raeumt geplante Laeufe',        str_contains( $un, "wp_unschedule_hook( 'naws_radar_refresh' )" ), true );
check( 'uninstall: kein clear_scheduled_hook',    str_contains( $un, "wp_clear_scheduled_hook( 'naws_radar_refresh' )" ), false );
check( 'uninstall: Rueckfall WP_Filesystem_Direct', str_contains( $un, 'WP_Filesystem_Direct' ), true );
check( 'uninstall.php existiert',                 $un !== '', true );
check( 'uninstall prueft WP_UNINSTALL_PLUGIN',    str_contains( $un, "defined( 'WP_UNINSTALL_PLUGIN' )" ), true );
check( 'uninstall loescht nur den Radar-Ordner',  str_contains( $un, "'/naws-radar'" ), true );
check( 'uninstall loescht die Radar-Option',      str_contains( $un, "delete_option( 'naws_radar_sets' )" ), true );
check( 'uninstall laesst Messdaten in Ruhe',      preg_match( '/DROP TABLE|naws_readings|naws_settings/', $un ), 0 );

echo "\nHinweis-Link springt zum Radar-Block\n" . str_repeat( '-', 74 ) . "\n";
$naws_set_src = file_get_contents( dirname( __DIR__ ) . '/admin/views/settings.php' );
$naws_adm_src = file_get_contents( dirname( __DIR__ ) . '/includes/class-naws-admin.php' );
check( 'Radar-Block hat den Anker',  substr_count( $naws_set_src, 'id="naws-radar-settings"' ), 1 );
check( 'Hinweis verlinkt den Anker', substr_count( $naws_adm_src, 'page=naws-settings#naws-radar-settings' ), 1 );

echo "\n" . str_repeat( '-', 74 ) . "\n";
printf( "%d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
