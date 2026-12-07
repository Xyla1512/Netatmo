<?php
/**
 * Tests fuer den Verlauf-Import im Hintergrund (NAWS_Import_Job).
 *
 * Netatmo erlaubt ab 01.03.2027 nur noch 100 Aufrufe pro Nutzer und Stunde,
 * ueber alle Apps des Kontos zusammen, und rechnet den Import voll an
 * (Ticket 3523508). Empfohlen: 20-30 Import-Aufrufe pro Stunde im Hintergrund.
 *
 * Festgelegt (Frank, 2026-12-07): ein Abschnitt alle 3 Minuten; Import wartet,
 * solange die Website in der letzten Stunde schon 50 Aufrufe gemacht hat;
 * Limit-Fehler -> 60 Minuten Pause ohne verbrauchten Versuch; andere Fehler
 * -> neue Versuche nach 3, 10, 30 Minuten, danach angehalten mit Modul und
 * Datum; nie stillschweigend ueberspringen.
 *
 * Geprueft werden die reinen Entscheider; der WordPress-Kleber ist duenn.
 *
 *   php tests/test-import-job.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );

function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error {
    private $code; private $msg; private $data;
    public function __construct( $code = '', $msg = '', $data = null ) { $this->code = $code; $this->msg = $msg; $this->data = $data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->msg; }
    public function get_error_data() { return $this->data; }
}
function naws_timezone(): DateTimeZone { return new DateTimeZone( 'UTC' ); }

require_once __DIR__ . '/i18n-stubs.php';
require_once __DIR__ . '/../includes/class-naws-api.php';
require_once __DIR__ . '/../includes/class-naws-importer-v2.php';
require_once __DIR__ . '/../includes/class-naws-import-job.php';

$passed = 0;
$failed = 0;

function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

echo "\nVerlauf-Import im Hintergrund\n" . str_repeat( '-', 74 ) . "\n";

$ok   = fn( $next, $ins = 1 ) => [ 'ok' => true,  'next_begin' => $next, 'inserted' => $ins, 'kind' => null, 'message' => '' ];
$fail = fn( $kind )            => [ 'ok' => false, 'next_begin' => null,  'inserted' => 0,    'kind' => $kind, 'message' => 'boom' ];

// ── Abschnitte planen ────────────────────────────────────────────────────
$mods = [ [ 'b', 'NAMain', 'b', 'Basis' ], [ 'w', 'NAModule2', 'b', 'Wind' ], [ 'x', 'NAPlug', 'b', 'Relais' ] ];
// Website UTC, Station Europe/Berlin: Tageswerte-Abschnitte in Stationszeit,
// Wind in Websitezeit -- sonst fehlt der erste Tag und der letzte ragt in heute.
$zone_of = fn( $device, $type ) => new DateTimeZone( 'NAModule2' === $type ? 'UTC' : 'Europe/Berlin' );
$s = NAWS_Import_Job::plan_sections( $mods, '2024-01-01', '2026-09-11', $zone_of );
$bl = fn( $ts ) => ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( 'Europe/Berlin' ) )->format( 'Y-m-d H:i:s' );
check( 'Tageswerte ab Mitternacht Station', $bl( $s[0][4] ), '2024-01-01 00:00:00' );
check( 'Tageswerte bis Mitternacht Station', $bl( $s[0][5] ), '2026-09-11 23:59:59' );
check( 'Wind ab Mitternacht UTC', gmdate( 'Y-m-d H:i:s', $s[1][4] ), '2024-01-01 00:00:00' );
check( 'Wind bis Mitternacht UTC', gmdate( 'Y-m-d H:i:s', $s[1][5] ), '2026-09-11 23:59:59' );
check( 'Relais uebersprungen', count( $s ), 2 );
check( 'Basis 1day', $s[0][6], '1day' );
check( 'Wind 1hour', $s[1][6], '1hour' );
check( 'Abschnitt traegt Modulname', $s[1][3], 'Wind' );
check( 'Aufrufe 985 Tage', NAWS_Import_Job::count_calls( $s ), 1 + 25 );
check( 'Schaetzung', NAWS_Import_Job::estimate_seconds( 26 ), 25 * 180 );
check( 'Schaetzung ohne Aufrufe', NAWS_Import_Job::estimate_seconds( 0 ), 0 );

// Andere Anlagen: zwei Stationen in verschiedenen Zeitzonen, drei Innenmodule,
// kein Wind- und kein Regenmesser. Jedes Modul bekommt seinen Abschnitt in
// der Zone seiner eigenen Station; ohne Windmesser reicht ein Aufruf je Modul.
$mods2 = [
    [ 'A', 'NAMain', 'A', 'Haus' ], [ 'a1', 'NAModule1', 'A', 'Garten' ],
    [ 'i1', 'NAModule4', 'A', 'Keller' ], [ 'i2', 'NAModule4', 'A', 'Bad' ], [ 'i3', 'NAModule4', 'A', 'Buero' ],
    [ 'B', 'NAMain', 'B', 'Ferienhaus' ], [ 'b1', 'NAModule1', 'B', 'Terrasse' ],
];
$zone2 = fn( $device, $type ) => new DateTimeZone( 'A' === $device ? 'Europe/Berlin' : 'America/New_York' );
$s2 = NAWS_Import_Job::plan_sections( $mods2, '2024-01-01', '2026-09-11', $zone2 );
check( 'sieben Module, sieben Abschnitte', count( $s2 ), 7 );
check( 'ohne Wind: ein Aufruf je Modul', NAWS_Import_Job::count_calls( $s2 ), 7 );
check( 'Station B in ihrer Zone', ( new DateTimeImmutable( '@' . $s2[5][4] ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'Y-m-d H:i' ), '2024-01-01 00:00' );
check( 'Innenmodul in Zone seiner Station', ( new DateTimeImmutable( '@' . $s2[4][4] ) )->setTimezone( new DateTimeZone( 'Europe/Berlin' ) )->format( 'Y-m-d H:i' ), '2024-01-01 00:00' );
check( 'nur Basisstation: ein Aufruf', NAWS_Import_Job::count_calls( NAWS_Import_Job::plan_sections( [ [ 'A', 'NAMain', 'A', 'Haus' ] ], '2016-01-01', '2026-09-11', $zone2 ) ), 4 );

// ── Wann laeuft ein Schritt? ─────────────────────────────────────────────
$job = [ 'status' => 'running', 'next_due' => 1000, 'attempts' => 0, 'index' => 0, 'cursor' => 0,
         'sections' => $s, 'inserted' => 0, 'steps' => 0, 'log' => [], 'message' => '' ];
check( 'zu frueh',     NAWS_Import_Job::decide( $job, 999, 0, false ),  'wait' );
check( 'gesperrt',     NAWS_Import_Job::decide( $job, 1000, 0, true ),  'locked' );
check( 'Limit',        NAWS_Import_Job::decide( $job, 1000, 50, false ), 'limit' );
check( 'unter Limit',  NAWS_Import_Job::decide( $job, 1000, 49, false ), 'run' );
check( 'halted ruht',  NAWS_Import_Job::decide( [ 'status' => 'halted' ] + $job, 5000, 0, false ), 'idle' );
check( 'done ruht',    NAWS_Import_Job::decide( [ 'status' => 'done' ] + $job, 5000, 0, false ), 'idle' );
check( 'kein Auftrag', NAWS_Import_Job::decide( [], 5000, 0, false ), 'idle' );
// Reaktivierung: faelliger Auftrag ohne geplantes Ereignis wird ausgefuehrt.
check( 'nach Reaktivierung run', NAWS_Import_Job::decide( [ 'status' => 'waiting_limit', 'next_due' => 10 ] + $job, 99999, 0, false ), 'run' );
check( 'Limit-Pause laeuft weiter', NAWS_Import_Job::decide( [ 'status' => 'paused_rate', 'next_due' => 10 ] + $job, 99999, 0, false ), 'run' );

$skip = NAWS_Import_Job::apply_limit_skip( $job, 2000 );
check( 'Limit: Status',  $skip['status'], 'waiting_limit' );
check( 'Limit: 3 min',   $skip['next_due'], 2180 );
check( 'Limit: Cursor bleibt', $skip['cursor'], 0 );

// ── Ergebnisse verarbeiten ───────────────────────────────────────────────
$j = NAWS_Import_Job::apply_result( $job, $ok( 40 * 86400, 40 ), 2000 );
check( 'Erfolg: Cursor vor', $j['cursor'], 40 * 86400 );
check( 'Erfolg: Abschnitt bleibt', $j['index'], 0 );
check( 'Erfolg: 3 min spaeter', $j['next_due'], 2180 );
check( 'Erfolg: Tage gezaehlt', $j['inserted'], 40 );
check( 'Erfolg: Schritt gezaehlt', $j['steps'], 1 );

$j = NAWS_Import_Job::apply_result( $job, $ok( null ), 2000 );
check( 'Abschnitt fertig: naechster', $j['index'], 1 );
check( 'Abschnitt fertig: Cursor = Beginn', $j['cursor'], $s[1][4] );
check( 'Abschnitt fertig: laeuft', $j['status'], 'running' );

// next_begin hinter dem Abschnittsende zaehlt als fertig.
$j = NAWS_Import_Job::apply_result( $job, $ok( $s[0][5] + 1 ), 2000 );
check( 'next_begin hinter Ende: naechster', $j['index'], 1 );

$last = [ 'index' => 1 ] + $job;
$j = NAWS_Import_Job::apply_result( $last, $ok( null, 0 ), 2000 );
check( 'letzter Abschnitt: fertig', $j['status'], 'done' );
check( 'fertig: Zeit', $j['finished'], 2000 );

$j = NAWS_Import_Job::apply_result( $job, $fail( 'rate' ), 2000 );
check( 'Limit-Fehler: Pause', $j['status'], 'paused_rate' );
check( 'Limit-Fehler: 60 min', $j['next_due'], 5600 );
check( 'Limit-Fehler: kein Versuch verbraucht', $j['attempts'], 0 );
check( 'Limit-Fehler: Cursor bleibt', $j['cursor'], 0 );

$j = $job; $dues = [];
for ( $i = 0; $i < 4; $i++ ) {
    $j = NAWS_Import_Job::apply_result( $j, $fail( 'other' ), 2000 );
    $dues[] = $j['next_due'];
}
check( 'Pausen 3, 10, 30 min', array_slice( $dues, 0, 3 ), [ 2180, 2600, 3800 ] );
check( 'nach 4. Fehlschlag angehalten', $j['status'], 'halted' );
check( 'Halt: Cursor bleibt', $j['cursor'], 0 );
check( 'Halt: nennt Modul', strpos( $j['message'], 'Basis' ) !== false, true );
check( 'Halt: nennt Datum', strpos( $j['message'], '1970-01-01' ) !== false, true );

check( 'Anmeldung: sofort angehalten', NAWS_Import_Job::apply_result( $job, $fail( 'auth' ), 2000 )['status'], 'halted' );

$f = NAWS_Import_Job::apply_result( $job, $fail( 'other' ), 2000 );
check( 'Erfolg setzt Versuche zurueck', NAWS_Import_Job::apply_result( $f, $ok( 86400 ), 2200 )['attempts'], 0 );

$big = [ 'log' => array_fill( 0, 200, [ 1, 'info', 'x' ] ) ] + $job;
check( 'Protokoll hoechstens 200', count( NAWS_Import_Job::apply_result( $big, $ok( 86400 ), 2000 )['log'] ), 200 );

// Datum im Protokoll nach Zeitzone: Cursor 2026-01-09 23:00 UTC = 10.01. in Berlin.
$tzjob = [ 'cursor' => 1767999600 ] + $job;
$j = NAWS_Import_Job::apply_result( $tzjob, $fail( 'auth' ), 2000, 'Europe/Berlin' );
check( 'Halt-Datum in Ortszeit', strpos( $j['message'], '2026-01-10' ) !== false, true );

// Tage zaehlen je Modul, nicht Modul-Tage aufsummiert: 985 Tage bei sechs
// Modulen sind 985 Tage, nicht 5910.
$j = NAWS_Import_Job::apply_result( $job, $ok( null, 985 ), 2000 );
$j = NAWS_Import_Job::apply_result( $j, $ok( $s[1][4] + 40 * 86400, 40 ), 2200 );
check( 'Tage = groesstes Modul', $j['inserted'], 985 );
$j = NAWS_Import_Job::apply_result( $j, $ok( null, 945 ), 2400 );
check( 'Wind summiert sich', $j['inserted'], 985 );

// Abbrechen waehrend eines Schritts: das Ergebnis des Schritts darf den
// abgebrochenen (oder neu gestarteten) Auftrag nicht ueberschreiben.
$mine = [ 'status' => 'running', 'started' => 100 ];
check( 'Auftrag unveraendert',   NAWS_Import_Job::still_current( $mine, [ 'status' => 'running', 'started' => 100 ] ), true );
check( 'Limit-Wartezeit gilt',   NAWS_Import_Job::still_current( $mine, [ 'status' => 'waiting_limit', 'started' => 100 ] ), true );
check( 'abgebrochen',            NAWS_Import_Job::still_current( $mine, [ 'status' => 'cancelled', 'started' => 100 ] ), false );
check( 'neu gestartet',          NAWS_Import_Job::still_current( $mine, [ 'status' => 'running', 'started' => 200 ] ), false );
check( 'geloescht',              NAWS_Import_Job::still_current( $mine, null ), false );

// Sperre laenger als der laengste Netatmo-Aufruf (3 x 60 s + 2 x 15 s Pause).
check( 'Sperre >= 300 s', NAWS_Import_Job::LOCK_TTL >= 300, true );

// Den Cron-Eintrag nur neu schreiben, wenn sich der Zeitpunkt aendert: die
// Seite fragt alle 10 s, und jedes Schreiben der cron-Option kann andere
// geplante Aufgaben verlieren.
check( 'gleicher Zeitpunkt: nichts tun',  NAWS_Import_Job::needs_reschedule( 5000, 5000, true ), false );
check( 'anderer Zeitpunkt: neu planen',   NAWS_Import_Job::needs_reschedule( 5000, 5180, true ), true );
check( 'kein Ereignis: planen',           NAWS_Import_Job::needs_reschedule( null, 5000, true ), true );
check( 'inaktiv mit Ereignis: entfernen', NAWS_Import_Job::needs_reschedule( 5000, 0, false ), true );
check( 'inaktiv ohne Ereignis: nichts',   NAWS_Import_Job::needs_reschedule( null, 0, false ), false );

// ── Fehler einordnen ─────────────────────────────────────────────────────
check( 'classify 429',         NAWS_Import_Job::classify_error( 'api_error', 429, null ), 'rate' );
check( 'classify 403/26',      NAWS_Import_Job::classify_error( 'api_error', 403, 26 ), 'rate' );
check( 'classify 503',         NAWS_Import_Job::classify_error( 'api_error', 503, 27 ), 'other' );
check( 'classify 403 sonst',   NAWS_Import_Job::classify_error( 'api_error', 403, 13 ), 'auth' );
check( 'classify kein Token',  NAWS_Import_Job::classify_error( 'auth_required', 0, null ), 'auth' );
check( 'classify Token weg',   NAWS_Import_Job::classify_error( 'no_refresh_token', 0, null ), 'auth' );
check( 'classify Netz',        NAWS_Import_Job::classify_error( 'http_request_failed', 0, null ), 'other' );

$r = NAWS_Import_Job::result_from( new WP_Error( 'api_error', 'x', [ 'http' => 429, 'netatmo' => null ] ) );
check( 'WP_Error -> rate', $r['kind'], 'rate' );
check( 'WP_Error -> nicht ok', $r['ok'], false );
$r = NAWS_Import_Job::result_from( [ 'inserted' => 7, 'rows_fetched' => 7, 'next_begin' => 123 ] );
check( 'Array -> ok', $r['ok'], true );
check( 'Array -> next_begin', $r['next_begin'], 123 );
check( 'Array -> inserted', $r['inserted'], 7 );
$r = NAWS_Import_Job::result_from( new WP_Error( 'skip', 'Modultyp' ) );
check( 'skip -> ok, Abschnitt fertig', [ $r['ok'], $r['next_begin'] ], [ true, null ] );

// ── Stand fuer die Import-Seite ──────────────────────────────────────────
$run = [ 'status' => 'running', 'steps' => 16, 'total' => 26, 'next_due' => 10120, 'index' => 1,
         'cursor' => 1741910400, 'inserted' => 900, 'message' => '', 'log' => [ [ 1, 'ok', 'x' ] ],
         'from' => '2024-03-28', 'to' => '2026-12-06', 'started' => 1, 'finished' => 0 ] + $job;
$u = NAWS_Import_Job::ui_state( $run, 10000, 27, false, 'UTC', 'UTC' );
check( 'ui: Status',          $u['status'], 'running' );
check( 'ui: Prozent',         $u['percent'], 62 );
check( 'ui: Modul',           $u['module'], 'Wind' );
check( 'ui: ab Datum',        $u['from_date'], '2025-03-14' );
check( 'ui: naechster in',    $u['next_in'], 120 );
check( 'ui: Aufrufe',         $u['calls_last_hour'], 27 );
check( 'ui: haengt nicht',    $u['stalled_for'], 0 );
check( 'ui: fertig etwa',     $u['eta'], 10120 + 9 * 180 );
check( 'ui: Uhrzeit fertig',  $u['eta_time'], gmdate( 'H:i', 10120 + 9 * 180 ) );
check( 'ui: Uhrzeit naechster', $u['due_time'], gmdate( 'H:i', 10120 ) );
check( 'ui: knapp ueberfaellig haengt nicht', NAWS_Import_Job::ui_state( $run, 10120 + 100, 0, false, 'UTC', 'UTC' )['stalled_for'], 0 );
check( 'ui: 25 min ueberfaellig haengt', NAWS_Import_Job::ui_state( $run, 10120 + 1500, 0, false, 'UTC', 'UTC' )['stalled_for'], 1500 );
check( 'ui: angehalten haengt nicht', NAWS_Import_Job::ui_state( [ 'status' => 'halted' ] + $run, 99999, 0, false, 'UTC', 'UTC' )['stalled_for'], 0 );
check( 'ui: fertig 100 %', NAWS_Import_Job::ui_state( [ 'status' => 'done' ] + $run, 10000, 0, false, 'UTC', 'UTC' )['percent'], 100 );
$none = NAWS_Import_Job::ui_state( null, 10000, 3, true, 'UTC', 'UTC' );
check( 'ui: kein Auftrag', [ $none['status'], $none['calls_last_hour'], $none['tz_mismatch'] ], [ 'none', 3, true ] );

check( 'Zonen gleich',            NAWS_Import_Job::zones_differ( new DateTimeZone( 'Europe/Berlin' ), new DateTimeZone( 'Europe/Paris' ) ), false );
check( 'Zonen UTC vs Berlin',     NAWS_Import_Job::zones_differ( new DateTimeZone( 'UTC' ), new DateTimeZone( 'Europe/Berlin' ) ), true );
check( 'Offset +01:00 vs Berlin (Sommerzeit fehlt)', NAWS_Import_Job::zones_differ( new DateTimeZone( '+01:00' ), new DateTimeZone( 'Europe/Berlin' ) ), true );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
