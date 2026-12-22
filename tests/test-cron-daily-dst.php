<?php
/**
 * Tests: der naechtliche Tagesabschluss bleibt ueber die Zeitumstellung
 * hinweg auf 00:01 Ortszeit.
 *
 * Gefunden am 2026-12-08 auf dev: Das Ereignis naws_daily_summary lief um
 * 22:01 UTC = 23:01 Berlin. Eingeplant im Sommer auf 00:01 MESZ, wiederholt
 * sich ein WP-Cron-Ereignis stur alle 86400 Sekunden und haengt seit dem
 * 25.10. eine Stunde vor. Um 23:01 ist der Tag noch nicht vorbei: der Lauf
 * holte den schon fertigen Vortag erneut (6 Aufrufe umsonst), der eigentliche
 * Tag kam erst ueber den Nachholer im Abruf nach Mitternacht.
 *
 * NAWS_Cron::realign_daily() rueckt ein verschobenes Ereignis wieder auf
 * 00:01 Ortszeit; der Waechter ruft es bei jedem Seitenaufruf.
 *
 *   php tests/test-cron-daily-dst.php
 *
 * @package NAWS
 */
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['naws_test_events']  = [];
$GLOBALS['naws_test_options'] = [];

function add_filter( ...$a ) {}
function add_action( ...$a ) {}
function get_option( $k, $d = false ) { return $GLOBALS['naws_test_options'][ $k ] ?? $d; }
function wp_next_scheduled( $hook ) { return $GLOBALS['naws_test_events'][ $hook ]['ts'] ?? false; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['naws_test_events'][ $hook ] ); }
function wp_schedule_event( $ts, $rec, $hook ) { $GLOBALS['naws_test_events'][ $hook ] = [ 'ts' => $ts, 'rec' => $rec ]; return true; }
function naws_timezone() { return new DateTimeZone( 'Europe/Berlin' ); }

require_once __DIR__ . '/../includes/class-naws-cron.php';

$passed = 0;
$failed = 0;

function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) {
        $passed++;
        return;
    }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

function utc( string $s ): int { return ( new DateTimeImmutable( $s, new DateTimeZone( 'UTC' ) ) )->getTimestamp(); }
function berlin( string $s ): int { return ( new DateTimeImmutable( $s, new DateTimeZone( 'Europe/Berlin' ) ) )->getTimestamp(); }

$tz = new DateTimeZone( 'Europe/Berlin' );

// ── next_daily_run(): naechstes 00:01 Ortszeit ───────────────────────────
check( 'Winter, nachmittags: morgen 00:01 MEZ = 23:01 UTC',
    NAWS_Cron::next_daily_run( utc( '2026-12-08 15:27:00' ), $tz ), utc( '2026-12-08 23:01:00' ) );
check( 'Kurz vor 00:01: heute 00:01',
    NAWS_Cron::next_daily_run( berlin( '2026-12-09 00:00:30' ), $tz ), berlin( '2026-12-09 00:01:00' ) );
check( 'Genau 00:01: der naechste Tag',
    NAWS_Cron::next_daily_run( berlin( '2026-12-09 00:01:00' ), $tz ), berlin( '2026-12-10 00:01:00' ) );
check( 'Sommer: morgen 00:01 MESZ = 22:01 UTC',
    NAWS_Cron::next_daily_run( berlin( '2026-07-01 12:00:00' ), $tz ), utc( '2026-07-01 22:01:00' ) );
check( 'Tag der Umstellung auf Winterzeit: 00:01 MEZ = 23:01 UTC',
    NAWS_Cron::next_daily_run( berlin( '2026-10-25 12:00:00' ), $tz ), utc( '2026-10-25 23:01:00' ) );
check( 'Tag der Umstellung auf Sommerzeit: 00:01 MESZ = 22:01 UTC',
    NAWS_Cron::next_daily_run( berlin( '2027-03-28 12:00:00' ), $tz ), utc( '2027-03-28 22:01:00' ) );

// ── realign_daily(): verschobenes Ereignis zurueck auf 00:01 ─────────────
$now = utc( '2026-12-08 15:27:00' );

// Der Fall von dev: im Sommer eingeplant, jetzt 22:01 UTC = 23:01 MEZ.
$GLOBALS['naws_test_events'] = [ NAWS_Cron::HOOK_DAILY => [ 'ts' => utc( '2026-12-08 22:01:00' ), 'rec' => 'naws_daily' ] ];
check( 'Verschoben: wird umgestellt', NAWS_Cron::realign_daily( $now ), true );
check( 'Verschoben: jetzt 00:01 MEZ', wp_next_scheduled( NAWS_Cron::HOOK_DAILY ), utc( '2026-12-08 23:01:00' ) );
check( 'Verschoben: bleibt taeglich', $GLOBALS['naws_test_events'][ NAWS_Cron::HOOK_DAILY ]['rec'], 'naws_daily' );

// Richtig eingeplant: nichts anfassen.
check( 'Richtig: bleibt', NAWS_Cron::realign_daily( $now ), false );
check( 'Richtig: Zeit unveraendert', wp_next_scheduled( NAWS_Cron::HOOK_DAILY ), utc( '2026-12-08 23:01:00' ) );

// Eine halbe Minute Abweichung ist kein Grund.
$GLOBALS['naws_test_events'] = [ NAWS_Cron::HOOK_DAILY => [ 'ts' => utc( '2026-12-08 23:01:30' ), 'rec' => 'naws_daily' ] ];
check( 'Innerhalb einer Minute: bleibt', NAWS_Cron::realign_daily( $now ), false );

// Faellig, aber noch nicht gelaufen: WP-Cron soll es erst ausfuehren.
$GLOBALS['naws_test_events'] = [ NAWS_Cron::HOOK_DAILY => [ 'ts' => utc( '2026-12-07 22:01:00' ), 'rec' => 'naws_daily' ] ];
check( 'Ueberfaellig: bleibt', NAWS_Cron::realign_daily( $now ), false );
check( 'Ueberfaellig: Zeit unveraendert', wp_next_scheduled( NAWS_Cron::HOOK_DAILY ), utc( '2026-12-07 22:01:00' ) );

// Kein Ereignis: das plant schedule() ein, nicht realign_daily().
$GLOBALS['naws_test_events'] = [];
check( 'Fehlt: nichts eingeplant', NAWS_Cron::realign_daily( $now ), false );
check( 'Fehlt: weiterhin leer', wp_next_scheduled( NAWS_Cron::HOOK_DAILY ), false );

// Zurueck in den Sommer: im Winter eingeplant, nach dem 28.03. eine Stunde zu spaet.
$GLOBALS['naws_test_events'] = [ NAWS_Cron::HOOK_DAILY => [ 'ts' => utc( '2027-04-02 23:01:00' ), 'rec' => 'naws_daily' ] ];
check( 'Sommerzeit: wird umgestellt', NAWS_Cron::realign_daily( utc( '2027-04-02 10:00:00' ) ), true );
check( 'Sommerzeit: jetzt 00:01 MESZ', wp_next_scheduled( NAWS_Cron::HOOK_DAILY ), utc( '2027-04-02 22:01:00' ) );

// schedule() plant ein fehlendes Ereignis auf dasselbe 00:01.
$GLOBALS['naws_test_events'] = [ NAWS_Cron::HOOK_FETCH => [ 'ts' => time(), 'rec' => 'naws_10_minutes' ] ];
NAWS_Cron::schedule();
check( 'schedule(): naechstes 00:01', wp_next_scheduled( NAWS_Cron::HOOK_DAILY ), NAWS_Cron::next_daily_run( time(), $tz ) );

// ── local_yesterday(): "gestern" in Ortszeit, nicht in UTC ──────────────
// Gefunden am 2026-12-09 auf dev: der Lauf um 00:01 MEZ (= 23:01 UTC am
// 08.12.) meldete "Daily summary for 2026-12-07" — strtotime('yesterday')
// rechnet in UTC, wo noch der 08. ist. Der 08. kam erst per Nachholer.
check( 'Winter 00:01 MEZ: gestern = 08.12.',
    NAWS_Cron::local_yesterday( utc( '2026-12-08 23:01:13' ), $tz ), '2026-12-08' );
check( 'Sommer 00:01 MESZ: gestern = 01.07.',
    NAWS_Cron::local_yesterday( utc( '2027-07-01 22:01:00' ), $tz ), '2027-07-01' );
check( 'Nachmittags: gestern = Vortag',
    NAWS_Cron::local_yesterday( utc( '2026-12-09 15:00:00' ), $tz ), '2026-12-08' );
check( 'Tag der Umstellung (25 h): gestern = 25.10.',
    NAWS_Cron::local_yesterday( berlin( '2026-10-26 00:01:00' ), $tz ), '2026-10-25' );
check( 'Tag der Umstellung (23 h): gestern = 28.03.',
    NAWS_Cron::local_yesterday( berlin( '2027-03-29 00:01:00' ), $tz ), '2027-03-28' );
check( 'Westlich von UTC (New York, 20:00): gestern = 07.12.',
    NAWS_Cron::local_yesterday( utc( '2026-12-09 01:00:00' ), new DateTimeZone( 'America/New_York' ) ), '2026-12-07' );

// ── daily_run_pending(): Nachholer wartet auf den faelligen Tageslauf ─────
// Gefunden am 2026-12-10 auf dev: Abruf (alle 10 min, auf xx:x1) und
// Tageslauf (00:01) landen jede Nacht im selben WP-Cron-Lauf. Der Abruf kam
// zuerst, sah den Vortag noch nicht abgeschlossen und holte ihn per
// Nachholer — eine Sekunde spaeter holte der Tageslauf ihn noch einmal
// (6 Aufrufe doppelt).
$night = utc( '2026-12-09 23:01:09' );
$GLOBALS['naws_test_events'] = [ NAWS_Cron::HOOK_DAILY => [ 'ts' => utc( '2026-12-09 23:01:00' ), 'rec' => 'naws_daily' ] ];
check( 'Tageslauf im selben Cron-Lauf faellig: Nachholer wartet', NAWS_Cron::daily_run_pending( $night ), true );

$GLOBALS['naws_test_events'] = [ NAWS_Cron::HOOK_DAILY => [ 'ts' => utc( '2026-12-10 23:01:00' ), 'rec' => 'naws_daily' ] ];
check( 'Tageslauf schon gelaufen (naechster morgen): Nachholer darf', NAWS_Cron::daily_run_pending( $night ), false );

$GLOBALS['naws_test_events'] = [ NAWS_Cron::HOOK_DAILY => [ 'ts' => utc( '2026-12-09 21:00:00' ), 'rec' => 'naws_daily' ] ];
check( 'Tageslauf seit ueber 1 h ueberfaellig: Nachholer springt ein', NAWS_Cron::daily_run_pending( $night ), false );

$GLOBALS['naws_test_events'] = [];
check( 'Kein Tageslauf eingeplant: Nachholer springt ein', NAWS_Cron::daily_run_pending( $night ), false );

// Ein Abruf in der Minute davor: der Tag ist schon um, der Tageslauf noch
// nicht faellig. Der Nachholer holte alles, um 00:01 der Tageslauf noch einmal.
$pending = function ( int $event, int $now ): bool {
    $GLOBALS['naws_test_events'] = [ NAWS_Cron::HOOK_DAILY => [ 'ts' => $event, 'rec' => 'naws_daily' ] ];
    return NAWS_Cron::daily_run_pending( $now );
};
foreach ( [ 'normale Nacht' => '2026-12-10', 'nach der Umstellung auf Winterzeit' => '2026-10-26', 'nach der Umstellung auf Sommerzeit' => '2027-03-29', 'Nacht der Umstellung' => '2026-10-25' ] as $which => $d ) {
    $at = berlin( "$d 00:00:01" );
    check( "00:00:01, $which: Nachholer wartet", $pending( NAWS_Cron::next_daily_run( $at, $tz ), $at ), true );
}
// Beirut stellt um Mitternacht um: 00:00 gibt es nicht, der Tag beginnt um 01:00.
$beirut = new DateTimeZone( 'Asia/Beirut' );
$at     = ( new DateTimeImmutable( '2026-03-29 01:00:01', $beirut ) )->getTimestamp();
check( 'Umstellung um Mitternacht: Nachholer wartet', $pending( NAWS_Cron::next_daily_run( $at, $beirut ), $at ), true );
// Nie auf Dauer blockiert, wo das Ereignis auch steht.
$noon = berlin( '2026-12-10 12:00:00' );
check( 'Verrutscht, in 3 min: Nachholer darf', $pending( $noon + 180, $noon ), false );
check( 'Verrutscht, in 1 min und nie gelaufen: nach 1 h darf er', [ $pending( $noon + 60, $noon ), $pending( $noon + 60, $noon + 60 + 3600 ) ], [ true, false ] );

printf( "\n%d bestanden, %d fehlgeschlagen\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
