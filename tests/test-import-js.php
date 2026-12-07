<?php
/**
 * Tests fuer das Skript der Import-Seite (admin/views/import.php), in Node mit
 * gestellten Serverantworten.
 *
 * Seit 2026-12 laeuft der Verlauf-Import im Hintergrund (NAWS_Import_Job):
 * die Seite startet ihn nur, fragt alle 10 Sekunden den Stand ab
 * (naws_import_status) und zeigt ihn an -- Balken, Modul und Datum, Takt,
 * Aufrufe der letzten Stunde, Haenge-Hinweis, Fortsetzen nach einem Halt.
 * Ist nichts aktiv, fragt sie nur noch einmal pro Minute.
 *
 *   php tests/test-import-js.php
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

$src = (string) file_get_contents( dirname( __DIR__ ) . '/admin/views/import.php' );
if ( ! preg_match( "/<<<'EOJS'\r?\n(.*?)\r?\nEOJS/s", $src, $m ) ) { echo "Skriptblock nicht gefunden\n"; exit( 1 ); }
$tmp = tempnam( sys_get_temp_dir(), 'nawsimp' );
file_put_contents( $tmp, $m[1] );

// Harness: ein jQuery-Ersatz, der je Selektor Sichtbarkeit, Text, HTML, CSS
// und Wert festhaelt; setTimeout zeichnet nur auf (kein echtes Abfragen);
// $.post antwortet aus dem Szenario.
$harness = <<<'JS'
const fs = require('fs');
const script = fs.readFileSync(process.argv[2], 'utf8');
const sc = JSON.parse(process.argv[3]);

const dom = {}, handlers = {}, calls = [], delays = [];
const node = (sel) => dom[sel] || (dom[sel] = { shown: null, text: '', html: '', css: {}, prop: {}, val: '', attr: {} });
const vals = { '#naws-import-from': '2025-01-01', '#naws-import-to': '2025-01-31' };
const $ = (sel) => {
  const key = typeof sel === 'string' ? sel : 'document';
  const n = node(key);
  if (vals[key] !== undefined && n.val === '') n.val = vals[key];
  const o = {
    on(ev, a, b) { if (typeof a === 'string') { handlers[a + ':' + ev] = b; } else { handlers[key + ':' + ev] = a; } return o; },
    val(v) { if (v === undefined) return n.val; n.val = v; return o; },
    text(t) { if (t === undefined) return n.text; n.text = String(t); return o; },
    html(h) { if (h === undefined) return n.html; n.html = String(h); return o; },
    show() { n.shown = true; return o; }, hide() { n.shown = false; return o; },
    toggle(b) { n.shown = !!b; return o; },
    css(k, v) { n.css[k] = v; return o; }, prop(k, v) { if (v === undefined) return n.prop[k]; n.prop[k] = v; return o; },
    attr(k, v) { if (v === undefined) return n.attr[k]; n.attr[k] = v; return o; },
    append(h) { n.html += h; return o; }, empty() { n.html = ''; return o; },
    find() { return o; }, closest() { return o; }, remove() { return o; }, scrollTop() { return o; },
    get(i) { return { scrollHeight: 0, scrollTop: 0, open: false }; }, length: 1,
  };
  return o;
};
let disabledDuring = null;
$.post = (url, data) => {
  calls.push(data);
  if (data.action === 'naws_import_start') disabledDuring = node('#naws-start-import').prop.disabled === true;
  const r = (sc.respond && sc.respond[data.action]) || { success: true, data: {} };
  const p = { done(cb) { p._d = cb; return p; }, fail(cb) { p._f = cb; return p; }, always(cb) { p._a = cb; return p; } };
  setImmediate(() => { if (r.http) { p._f && p._f({ status: r.http }); } else { p._d && p._d(r); } p._a && p._a(); });
  return p;
};
const I18N = {
  running: '%1$s from %2$s · section %3$d of %4$d', next: 'Next section in %1$d min · done around %2$s',
  waiting_limit: 'This site made %d Netatmo calls in the last hour – waiting.', paused_rate: 'Netatmo reports too many calls. The import continues at %s.',
  halted: 'Import stopped.', done: 'Import finished: %d days saved.', cancelled: 'Import cancelled. %d days saved stay.',
  calls: 'Netatmo calls of this site, last hour: %d', stall: 'The import has been waiting for WP-Cron for %d minutes.',
  estimate: 'Expected duration for this period: %2$s (%1$d calls).', minutes: '%d min', hours: '%s h',
  start_failed: 'Could not start: %s', request_failed: 'Request failed.', estimate_none: '',
};
const g = {
  jQuery: $, nawsAdmin: { nonce: 'n', ajax_url: '/a' }, NAWS_IMPORT_I18N: I18N,
  NAWS_IMPORT_STATE: sc.state, MODULES: [], NAWS_DATE_RANGE: { from: '', to: '' },
  document: { getElementById: () => null, createElement: () => ({}) },
  setTimeout: (fn, ms) => { delays.push(ms); return delays.length; }, clearTimeout: () => {},
  alert: () => {}, confirm: () => true, location: { reload() {} },
};
new Function(...Object.keys(g), script)(...Object.values(g));
const before = delays.length;
if (sc.click) handlers[sc.click + ':click']();
if (sc.change) handlers[sc.change + ':change']();
setTimeout(() => {}, 0);
setImmediate(() => setImmediate(() => {
  console.log(JSON.stringify({ dom, calls, delays, before, disabled_during: disabledDuring }));
}));
JS;

function run_scenario( string $harness, string $tmp, array $sc ): array {
    $proc = proc_open( [ 'node', '-', $tmp, json_encode( $sc ) ], [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
    fwrite( $pipes[0], $harness );
    fclose( $pipes[0] );
    $out = stream_get_contents( $pipes[1] );
    $err = stream_get_contents( $pipes[2] );
    proc_close( $proc );
    $r = json_decode( (string) $out, true );
    if ( ! is_array( $r ) ) { echo "Node-Fehler: $err\n"; exit( 1 ); }
    return $r;
}

$base = [ 'status' => 'none', 'percent' => 0, 'done_calls' => 0, 'total_calls' => 0, 'module' => '', 'from_date' => '',
          'next_in' => 0, 'eta' => 0, 'eta_time' => '', 'due_time' => '', 'calls_last_hour' => 0, 'stalled_for' => 0,
          'inserted' => 0, 'message' => '', 'log' => [], 'tz_mismatch' => false, 'from' => '', 'to' => '' ];
$running = [ 'status' => 'running', 'percent' => 62, 'done_calls' => 16, 'total_calls' => 26, 'module' => 'Wind',
             'from_date' => '2025-03-14', 'next_in' => 120, 'eta_time' => '16:40', 'calls_last_hour' => 27 ] + $base;
$d    = fn( $r, $sel ) => $r['dom'][ $sel ] ?? [ 'shown' => null, 'text' => '', 'html' => '', 'css' => [], 'prop' => [] ];
$has  = fn( $hay, $needle ) => strpos( (string) $hay, (string) $needle ) !== false;
$last = fn( $r ) => end( $r['delays'] );

echo "\nImport laeuft\n" . str_repeat( '-', 74 ) . "\n";
$r = run_scenario( $harness, $tmp, [ 'state' => $running ] );
check( 'Balken 62 %', $d( $r, '#naws-progress-fill' )['css']['width'] ?? null, '62%' );
check( 'Beschriftung 62 %', $has( $d( $r, '#naws-progress-label' )['text'], '62' ), true );
check( 'Statuszeile nennt Modul', $has( $d( $r, '#naws-import-status-line' )['text'], 'Wind' ), true );
check( 'Statuszeile nennt Datum', $has( $d( $r, '#naws-import-status-line' )['text'], '2025-03-14' ), true );
check( 'Statuszeile: laufender Abschnitt 17 von 26', $has( $d( $r, '#naws-import-status-line' )['text'], 'section 17 of 26' ), true );
check( 'Statuszeile: naechster in 2 min', $has( $d( $r, '#naws-import-status-line' )['text'], 'in 2 min' ), true );
check( 'Statuszeile: fertig etwa', $has( $d( $r, '#naws-import-status-line' )['text'], '16:40' ), true );
check( 'Aufrufe angezeigt', $has( $d( $r, '#naws-import-calls' )['text'], '27' ), true );
check( 'Abbrechen sichtbar', $d( $r, '#naws-stop-import' )['shown'], true );
check( 'Start versteckt', $d( $r, '#naws-start-import' )['shown'], false );
check( 'Fortsetzen versteckt', $d( $r, '#naws-resume-import' )['shown'], false );
check( 'kein Haenge-Hinweis', $d( $r, '#naws-import-stall' )['shown'], false );
check( 'Datum gesperrt', $d( $r, '#naws-import-from' )['prop']['disabled'] ?? null, true );
check( 'Abfrage alle 10 s', $last( $r ), 10000 );

echo "\nImport haengt / wartet / Pause / Halt / fertig\n" . str_repeat( '-', 74 ) . "\n";
$r = run_scenario( $harness, $tmp, [ 'state' => [ 'stalled_for' => 1500 ] + $running ] );
check( 'Haenge-Hinweis sichtbar', $d( $r, '#naws-import-stall' )['shown'], true );
check( 'Haenge-Hinweis 25 Minuten', $has( $d( $r, '#naws-import-stall-text' )['text'], '25' ), true );

$r = run_scenario( $harness, $tmp, [ 'state' => [ 'status' => 'waiting_limit', 'calls_last_hour' => 52 ] + $running ] );
check( 'wartet auf Limit: nennt Aufrufe', $has( $d( $r, '#naws-import-status-line' )['text'], '52' ), true );

$r = run_scenario( $harness, $tmp, [ 'state' => [ 'status' => 'paused_rate', 'due_time' => '17:40' ] + $running ] );
check( 'Limit-Pause nennt Uhrzeit', $has( $d( $r, '#naws-import-status-line' )['text'], '17:40' ), true );
check( 'Limit-Pause: Abbrechen sichtbar', $d( $r, '#naws-stop-import' )['shown'], true );

$r = run_scenario( $harness, $tmp, [ 'state' => [ 'status' => 'halted', 'message' => 'Wind from 2025-03-14 not loaded: boom' ] + $running ] );
check( 'Halt: Fortsetzen sichtbar', $d( $r, '#naws-resume-import' )['shown'], true );
check( 'Halt: Meldung', $has( $d( $r, '#naws-import-status-line' )['text'], 'Wind from 2025-03-14 not loaded' ), true );
check( 'Halt: Start versteckt', $d( $r, '#naws-start-import' )['shown'], false );
check( 'Halt: Abfrage 60 s', $last( $r ), 60000 );

$r = run_scenario( $harness, $tmp, [ 'state' => [ 'status' => 'done', 'percent' => 100, 'inserted' => 985 ] + $running ] );
check( 'fertig: Start sichtbar', $d( $r, '#naws-start-import' )['shown'], true );
check( 'fertig: Abbrechen versteckt', $d( $r, '#naws-stop-import' )['shown'], false );
check( 'fertig: Tage genannt', $has( $d( $r, '#naws-import-status-line' )['text'], '985' ), true );
check( 'fertig: Abfrage 60 s', $last( $r ), 60000 );
check( 'fertig: Datum frei', $d( $r, '#naws-import-from' )['prop']['disabled'] ?? null, false );

$r = run_scenario( $harness, $tmp, [ 'state' => $base ] );
check( 'kein Auftrag: Fortschritt versteckt', $d( $r, '#naws-import-progress' )['shown'], false );
check( 'kein Auftrag: Start sichtbar', $d( $r, '#naws-start-import' )['shown'], true );

$r = run_scenario( $harness, $tmp, [ 'state' => [ 'tz_mismatch' => true ] + $base ] );
check( 'Zeitzonen-Hinweis', $d( $r, '#naws-import-tz' )['shown'], true );

$r = run_scenario( $harness, $tmp, [ 'state' => [ 'log' => [ [ 1767225600, 'error', 'Wind <b>x</b> failed' ] ] ] + $running ] );
check( 'Protokoll zeigt Eintrag', $has( $d( $r, '#naws-import-log' )['html'], 'Wind' ), true );
check( 'Protokoll maskiert HTML', $has( $d( $r, '#naws-import-log' )['html'], '<b>' ), false );

echo "\nStart, Abbrechen, Fortsetzen, Schaetzung\n" . str_repeat( '-', 74 ) . "\n";
$r = run_scenario( $harness, $tmp, [ 'state' => $base, 'click' => '#naws-start-import',
    'respond' => [ 'naws_import_start' => [ 'success' => false, 'data' => [ 'message' => 'Bitte gueltigen Zeitraum', 'code' => 'import_range' ] ] ] ] );
$start = array_values( array_filter( $r['calls'], fn( $c ) => ( $c['action'] ?? '' ) === 'naws_import_start' ) );
check( 'Start sendet Aktion', count( $start ), 1 );
check( 'Start sendet Zeitraum', [ $start[0]['from'] ?? null, $start[0]['to'] ?? null ], [ '2025-01-01', '2025-01-31' ] );
check( 'Start sendet Nonce', $start[0]['nonce'] ?? null, 'n' );
check( 'Fehler sichtbar', $d( $r, '#naws-import-error' )['shown'], true );
check( 'Fehler nennt Grund', $has( $d( $r, '#naws-import-error' )['text'], 'Bitte gueltigen Zeitraum' ), true );
check( 'kein Wechsel auf 10 s', in_array( 10000, array_slice( $r['delays'], $r['before'] ), true ), false );
check( 'Knopf waehrend der Anfrage gesperrt', $r['disabled_during'], true );
check( 'Knopf danach wieder frei', $d( $r, '#naws-start-import' )['prop']['disabled'] ?? null, false );
check( 'nach Fehler Stand neu abfragen', in_array( 'naws_import_status', array_column( $r['calls'], 'action' ), true ), true );

$r = run_scenario( $harness, $tmp, [ 'state' => $base, 'click' => '#naws-start-import',
    'respond' => [ 'naws_import_start' => [ 'success' => true, 'data' => $running ] ] ] );
check( 'Start ok: Abbrechen sichtbar', $d( $r, '#naws-stop-import' )['shown'], true );
check( 'Start ok: Abfrage 10 s', $last( $r ), 10000 );
check( 'Start ok: Fehler versteckt', $d( $r, '#naws-import-error' )['shown'], false );

$r = run_scenario( $harness, $tmp, [ 'state' => $running, 'click' => '#naws-stop-import',
    'respond' => [ 'naws_import_cancel' => [ 'success' => true, 'data' => [ 'status' => 'cancelled', 'inserted' => 40 ] + $running ] ] ] );
check( 'Abbrechen sendet Aktion', in_array( 'naws_import_cancel', array_column( $r['calls'], 'action' ), true ), true );
check( 'Abbrechen: Start wieder sichtbar', $d( $r, '#naws-start-import' )['shown'], true );

$r = run_scenario( $harness, $tmp, [ 'state' => [ 'status' => 'halted' ] + $running, 'click' => '#naws-resume-import',
    'respond' => [ 'naws_import_resume' => [ 'success' => true, 'data' => $running ] ] ] );
check( 'Fortsetzen sendet Aktion', in_array( 'naws_import_resume', array_column( $r['calls'], 'action' ), true ), true );
check( 'Fortsetzen: Abfrage 10 s', $last( $r ), 10000 );

$r = run_scenario( $harness, $tmp, [ 'state' => $base, 'change' => '#naws-import-from',
    'respond' => [ 'naws_import_estimate' => [ 'success' => true, 'data' => [ 'calls' => 26, 'seconds' => 4500 ] ] ] ] );
check( 'Schaetzung fragt an', in_array( 'naws_import_estimate', array_column( $r['calls'], 'action' ), true ), true );
check( 'Schaetzung zeigt Aufrufe', $has( $d( $r, '#naws-import-estimate' )['text'], '26' ), true );
check( 'Schaetzung zeigt Dauer', $has( $d( $r, '#naws-import-estimate' )['text'], '1.3 h' ) || $has( $d( $r, '#naws-import-estimate' )['text'], '1,3 h' ), true );

echo "
Seitentext
" . str_repeat( '-', 74 ) . "
";
// Ein Neuimport ueberschreibt Tageszeilen; die Tabelle vorher zu leeren
// loescht nur Daten. Die Seite darf das nicht empfehlen.
check( 'kein Rat, vor dem Neuimport zu leeren', strpos( $src, 'vor einem Neuimport empfehlen wir' ), false );

@unlink( $tmp );
echo "\n" . str_repeat( '-', 74 ) . "\n";
printf( "%d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
