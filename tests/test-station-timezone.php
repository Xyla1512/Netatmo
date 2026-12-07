<?php
/**
 * Tests fuer die Zeitzone der Station.
 *
 * Netatmo stempelt Tageswerte (getmeasure scale=1day) auf Mitternacht in der
 * Zeitzone der STATION. Das Plugin ordnete Tage bisher nach der Zeitzone von
 * WordPress zu. Auf einer Website mit WordPress-Zeitzone UTC und einer Station
 * in Berlin landete so jeder Tageswert einen Tag zu frueh (Pruefer-Hinweis zum
 * Entwurf 2026-12-07). getstationsdata liefert die Zeitzone in place.timezone.
 *
 *   php tests/test-station-timezone.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );

function get_option( $k, $d = false ) { return $GLOBALS['naws_test_options'][ $k ] ?? $d; }
function naws_timezone(): DateTimeZone { return new DateTimeZone( 'UTC' ); }

require_once __DIR__ . '/../includes/class-naws-importer-v2.php';

$passed = 0;
$failed = 0;

function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

echo "\nZeitzone der Station\n" . str_repeat( '-', 74 ) . "\n";

$GLOBALS['naws_test_options']['naws_station_timezones'] = [ '70:ee' => 'Europe/Berlin', 'bad' => 'Mars/Olympus' ];
check( 'bekannt',        NAWS_Importer::station_timezone( '70:ee' )->getName(), 'Europe/Berlin' );
check( 'ungueltig -> WP', NAWS_Importer::station_timezone( 'bad' )->getName(), 'UTC' );
check( 'unbekannt -> WP', NAWS_Importer::station_timezone( 'x' )->getName(), 'UTC' );

$devices = [
    [ '_id' => '70:ee', 'place' => [ 'timezone' => 'Europe/Berlin' ] ],
    [ '_id' => '70:ff', 'place' => [] ],
    [ '_id' => '70:aa', 'place' => [ 'timezone' => 'America/New_York' ] ],
    [ 'place' => [ 'timezone' => 'Asia/Tokyo' ] ],
];
check( 'aus getstationsdata gesammelt', NAWS_Importer::station_timezones_from( $devices ),
    [ '70:ee' => 'Europe/Berlin', '70:aa' => 'America/New_York' ] );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
