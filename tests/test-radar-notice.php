<?php
/**
 * Tests fuer den einmaligen Admin-Hinweis "Regenradar nutzt jetzt Bright Sky".
 *
 *   php tests/test-radar-notice.php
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

echo "\nBright-Sky-Hinweis\n" . str_repeat( '-', 74 ) . "\n";
$n = NAWS_Admin::radar_notice( true, false, true );
check( 'Radar an, nicht gesehen: Hinweis', is_array( $n ), true );
check( 'Typ info',            $n['type'] ?? null, 'info' );
check( 'wegklickbar',         $n['dismissible'] ?? null, true );
check( 'nennt api.brightsky.dev', strpos( $n['text'] ?? '', 'api.brightsky.dev' ) !== false, true );
check( 'nennt Datenschutz',   stripos( $n['text'] ?? '', 'privacy policy' ) !== false, true );
check( 'Radar aus: nichts',   NAWS_Admin::radar_notice( false, false, true ), null );
check( 'gesehen: nichts',     NAWS_Admin::radar_notice( true, true, true ), null );
check( 'aus und gesehen: nichts', NAWS_Admin::radar_notice( false, true, true ), null );
check( 'Radar an, nicht gesehen, kein Bright-Sky-Satz: nichts', NAWS_Admin::radar_notice( true, false, false ), null );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
