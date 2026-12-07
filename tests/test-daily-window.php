<?php
/**
 * Tests fuer das Zeitfenster des Nachtlaufs.
 *
 * Seit 2026-12 holt der Nachtlauf Tageswerte (getmeasure scale=1day). Ob
 * Netatmos Tageswert um 00:01 schon vollstaendig ist, ist nicht belegt: die
 * Module laden mit Verzoegerung hoch. Der Nachtlauf holt deshalb Vortag UND
 * Vorvortag in einem Aufruf je Modul -- ein unvollstaendiger Tag wird in der
 * Folgenacht ohne Mehrkosten richtiggestellt.
 *
 *   php tests/test-daily-window.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

require_once __DIR__ . '/../includes/class-naws-cron.php';

$passed = 0;
$failed = 0;

function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

echo "\nZeitfenster des Nachtlaufs\n" . str_repeat( '-', 74 ) . "\n";

$tz  = new DateTimeZone( 'Europe/Berlin' );
$fmt = fn( $ts ) => ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz )->format( 'Y-m-d H:i:s' );

$w = NAWS_Cron::daily_window( '2026-12-06', $tz );
check( 'Start Vorvortag', $fmt( $w[0] ), '2026-12-05 00:00:00' );
check( 'Ende Vortag',     $fmt( $w[1] ), '2026-12-06 23:59:59' );

// Ueber die Zeitumstellung (25.10.2026 hat 25 Stunden).
$w = NAWS_Cron::daily_window( '2026-10-26', $tz );
check( 'Zeitumstellung: Start', $fmt( $w[0] ), '2026-10-25 00:00:00' );
check( 'Zeitumstellung: Ende',  $fmt( $w[1] ), '2026-10-26 23:59:59' );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
