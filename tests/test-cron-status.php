<?php
/**
 * Tests fuer die Kontrollanzeige der Cronjob-Hilfe.
 *
 * WordPress hat keine Uhr: geplante Aufgaben laufen nur bei Seitenaufrufen.
 * Die Hilfe im Plugin erklaert, wie man beim Hoster einen echten Cronjob
 * anlegt, und zeigt danach, ob er laeuft. Grundlage: DISABLE_WP_CRON und der
 * Zeitpunkt, zu dem zuletzt eine Aufgabe des Plugins im Cron-Kontext lief.
 *
 *   php tests/test-cron-status.php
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

echo "\nCron-Kontrollanzeige\n" . str_repeat( '-', 74 ) . "\n";

check( 'echter Cronjob laeuft',  NAWS_Cron::cron_status( true, 9000, 10000 ), 'real_ok' );
check( 'Grenze 20 min',          NAWS_Cron::cron_status( true, 8800, 10000 ), 'real_ok' );
check( 'echter Cronjob haengt',  NAWS_Cron::cron_status( true, 1000, 10000 ), 'real_stalled' );
check( 'nie gelaufen',           NAWS_Cron::cron_status( true, 0, 10000 ), 'real_stalled' );
check( 'WP-Cron ueber Besucher', NAWS_Cron::cron_status( false, 9000, 10000 ), 'visitors' );

// Bei 60 Minuten Abruf-Intervall laeuft der Cron-Hook nur stuendlich: ein
// funktionierender Cronjob darf dann nicht als haengend gelten.
check( 'Frische 5 min',  NAWS_Cron::tick_freshness( 5 ),  1200 );
check( 'Frische 10 min', NAWS_Cron::tick_freshness( 10 ), 1500 );
check( 'Frische 60 min', NAWS_Cron::tick_freshness( 60 ), 7500 );
check( '60 min: 50 min alt ist ok', NAWS_Cron::cron_status( true, 10000 - 3000, 10000, NAWS_Cron::tick_freshness( 60 ) ), 'real_ok' );
check( '60 min: 3 h alt haengt',     NAWS_Cron::cron_status( true, 10000 - 10800, 10000, NAWS_Cron::tick_freshness( 60 ) ), 'real_stalled' );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
