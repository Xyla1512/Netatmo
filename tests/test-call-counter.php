<?php
/**
 * Tests fuer den Zaehler der eigenen Netatmo-Aufrufe.
 *
 * Netatmo erlaubt ab 01.03.2027 nur noch 100 Aufrufe pro Nutzer und Stunde,
 * ueber alle Apps des Kontos zusammen (Antwort auf Ticket 3523508). Das Plugin
 * zaehlt jede eigene Anfrage an die Daten-API in einem gleitenden
 * 60-Minuten-Fenster; der Verlauf-Import richtet sich danach.
 *
 *   php tests/test-call-counter.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );

function get_option( $k, $d = false )       { return $GLOBALS['naws_test_options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['naws_test_options'][ $k ] = $v; $GLOBALS['naws_test_autoload'][ $k ] = $a; return true; }

require_once __DIR__ . '/../includes/class-naws-call-counter.php';

$passed = 0;
$failed = 0;

function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

echo "\nNetatmo-Aufrufzaehler\n" . str_repeat( '-', 74 ) . "\n";

check( 'prune wirft alte weg', NAWS_Call_Counter::prune( [ 1000, 5000, 9000 ], 9000 ), [ 9000 ] );
check( 'prune Grenze exakt 3600 faellt raus', NAWS_Call_Counter::prune( [ 5400, 5401 ], 9000 ), [ 5401 ] );
check( 'prune sortiert', NAWS_Call_Counter::prune( [ 8000, 7000 ], 9000 ), [ 7000, 8000 ] );
check( 'prune ignoriert Unsinn', NAWS_Call_Counter::prune( [ 'x', null, 8000 ], 9000 ), [ 8000 ] );

NAWS_Call_Counter::record( 100 );
NAWS_Call_Counter::record( 500 );
NAWS_Call_Counter::record( 4000 );
check( 'count im Fenster', NAWS_Call_Counter::count( 4000 ), 2 );
check( 'autoload aus', $GLOBALS['naws_test_autoload']['naws_api_calls'], false );
check( 'gespeichert wird nur das Fenster', $GLOBALS['naws_test_options']['naws_api_calls'], [ 500, 4000 ] );

$GLOBALS['naws_test_options']['naws_api_calls'] = 'kaputt';
check( 'kaputte Option zaehlt 0', NAWS_Call_Counter::count( 4000 ), 0 );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
