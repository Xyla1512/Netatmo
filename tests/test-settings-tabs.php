<?php
/**
 * Tests fuer die Reiter der Einstellungsseite (seit 12.12.2026): Liste,
 * Pruefung des Reiters, Ruecksprung nach dem Speichern und das Markup der
 * Seite (API-Verbindung oben, sieben Fenster, ein Formular, ohne JS alles
 * sichtbar).
 *
 *   php tests/test-settings-tabs.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/i18n-stubs.php';
require_once __DIR__ . '/../includes/class-naws-admin.php';

$passed = 0;
$failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

$warned = [];
set_error_handler( static function ( int $no, string $msg ) use ( &$warned ): bool {
    $warned[] = $msg;
    return true;
} );

echo "\nReiterliste und Pruefung\n" . str_repeat( '-', 74 ) . "\n";
check( 'sieben Reiter in fester Reihenfolge', array_keys( NAWS_Admin::settings_tabs() ),
    [ 'station', 'operation', 'retention', 'units', 'forecast', 'icon', 'radar' ] );
check( 'Titel = Kachelueberschrift', NAWS_Admin::settings_tabs()['radar'], 'Rain radar' );
check( 'radar bleibt radar',          NAWS_Admin::settings_tab( 'radar' ), 'radar' );
check( 'unbekannt -> erster Reiter',  NAWS_Admin::settings_tab( 'foo' ), 'station' );
check( 'Array -> erster Reiter',      NAWS_Admin::settings_tab( [ 'x' ] ), 'station' );
check( 'null -> erster Reiter',       NAWS_Admin::settings_tab( null ), 'station' );

echo "\nRuecksprung nach dem Speichern\n" . str_repeat( '-', 74 ) . "\n";
$base = 'https://example.test/wp-admin/admin.php?page=naws-settings&updated=1';
check( 'ohne Reiterfeld (Widget-Formular): unveraendert', NAWS_Admin::settings_redirect_url( $base, [] ), $base );
check( 'mit Reiter radar',            NAWS_Admin::settings_redirect_url( $base, [ 'naws_settings_tab' => 'radar' ] ), $base . '&tab=radar' );
check( 'unbekannter Reiter -> station', NAWS_Admin::settings_redirect_url( $base, [ 'naws_settings_tab' => 'foo' ] ), $base . '&tab=station' );
check( 'Array im Reiterfeld -> station', NAWS_Admin::settings_redirect_url( $base, [ 'naws_settings_tab' => [ 'a' ] ] ), $base . '&tab=station' );

echo "\nMarkup der Seite\n" . str_repeat( '-', 74 ) . "\n";
$view = file_get_contents( __DIR__ . '/../admin/views/settings.php' );
check( 'sieben Fenster',              substr_count( $view, ' data-pane="' ), 7 );
check( 'Fenster tragen die Klasse',   substr_count( $view, "'naws-admin-panel naws-settings-pane'" ), 1 );
check( 'ein verstecktes Reiterfeld',  substr_count( $view, 'name="naws_settings_tab"' ), 1 );
check( 'Reiterleiste vorhanden',      substr_count( $view, 'naws-settings-tabs"' ) >= 1, true );
check( 'Regenradar-Fenster traegt den Anker',
    (bool) preg_match( '/data-pane="radar"[^>]*id="naws-radar-settings"|id="naws-radar-settings"[^>]*data-pane="radar"/', $view ), true );
$p_conn = strpos( $view, 'naws-settings-connection' );
$p_tabs = strpos( $view, 'naws-settings-tabbed' );
check( 'API-Verbindung steht vor den Reitern', false !== $p_conn && false !== $p_tabs && $p_conn < $p_tabs, true );
check( 'Speichern-Knopf nach dem letzten Fenster', strrpos( $view, ' data-pane="' ) < strpos( $view, 'submit_button(' ), true );
check( 'ein Speichern-Knopf',         substr_count( $view, 'submit_button(' ), 1 );

$css = file_get_contents( __DIR__ . '/../assets/css/admin.css' );
check( 'ohne JS wird kein Fenster versteckt',
    (bool) preg_match( '/(^|\})\s*\.naws-settings-pane(\.active)?\s*\{[^}]*display\s*:\s*none/m', $css ), false );

check( 'keine PHP-Warnungen', $warned, [] );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
