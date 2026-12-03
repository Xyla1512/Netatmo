<?php
/**
 * Tests fuer die Import-Schleife in admin/views/import.php, in Node mit
 * gestellten Serverantworten.
 *
 * Der Fehler, der diese Datei rechtfertigt: scheiterte ein Abschnitt (Fehler-
 * antwort oder HTTP-Fehler), sprang der Import sofort zum naechsten Modul.
 * Der restliche Verlauf des Moduls fehlte dann stillschweigend, und am Ende
 * stand trotzdem "Fertig".
 *
 * Erwartet wird jetzt: derselbe Abschnitt wird mit wachsender Pause erneut
 * versucht; scheitert er weiter, haelt der Import an und sagt, ab welchem
 * Modul und Datum der Verlauf fehlt.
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

// Harness: minimales jQuery/DOM, setTimeout zeichnet Pausen auf, $.post
// antwortet nach einem Drehbuch je Szenario.
$harness = <<<'JS'
const fs = require('fs');
const script = fs.readFileSync(process.argv[2], 'utf8');
const scenario = process.argv[3];

function run(responder) {
  const calls = [], delays = [], logs = [], handlers = {}, texts = {};
  let summary = '';
  const el = (sel) => {
    const o = {
      on(ev, fn) { handlers[sel] = fn; return o; },
      val() { return { '#naws-import-from': '2024-01-01', '#naws-import-to': '2024-03-31' }[sel]; },
      text(t) { if (t !== undefined) { texts[sel] = t; if (sel === '#naws-import-summary') summary = t; } return o; },
      show() { return o; }, hide() { return o; }, css() { return o; }, empty() { return o; },
      append() { return o; }, find() { return o; }, remove() { return o; }, prop() { return o; },
      closest() { return o; },
    };
    return o;
  };
  const $ = (sel) => el(sel);
  $.post = (url, data) => {
    calls.push(data);
    const r = responder(data, calls.length);
    const p = { _d: null, _f: null,
      done(cb) { p._d = cb; return p; }, fail(cb) { p._f = cb; return p; } };
    setImmediate(() => { if (r.http) { p._f && p._f({ status: r.http, responseText: 'x' }); } else { p._d && p._d(r); } });
    return p;
  };
  const logEl = { innerHTML: '', scrollTop: 0, scrollHeight: 0,
    insertAdjacentHTML(_, h) { logs.push(h.replace(/<[^>]+>/g, '')); } };
  const g = {
    jQuery: $, nawsAdmin: { nonce: 'n', ajax_url: '/a' },
    MODULES: [
      { module_id: 'm1', module_name: 'Aussen', module_type: 'NAModule1', device_id: 'd', types: ['Temperature'] },
      { module_id: 'm2', module_name: 'Regen',  module_type: 'NAModule3', device_id: 'd', types: ['sum_rain'] },
    ],
    NAWS_DATE_RANGE: { from: '', to: '' },
    document: { getElementById: (id) => id === 'naws-import-log' ? logEl : null, createElement: () => ({}) },
    setTimeout: (fn, ms) => { delays.push(ms); setImmediate(fn); return 0; },
    alert: () => {}, confirm: () => false, location: { reload() {} },
  };
  new Function(...Object.keys(g), script)(...Object.values(g));
  handlers['#naws-start-import']();
  return new Promise((res) => {
    const tick = () => setImmediate(() => {
      if (texts['#naws-progress-label'] === 'Fertig' || texts['#naws-progress-label'] === 'Angehalten' || calls.length > 50) {
        res({ calls: calls.map((c) => c.module_id + '@' + c.date_begin), delays, logs, summary });
      } else { tick(); }
    });
    tick();
  });
}

const T0 = Math.floor(new Date('2024-01-01T00:00:00').getTime() / 1000);
const step = 40 * 86400;
const ok = (data) => ({ success: true, data: { inserted: 40, rows_fetched: 40,
  next_begin: data.module_id === 'm1' && +data.date_begin < T0 + step ? +data.date_begin + step : null } });

const scenarios = {
  // m1: Abschnitt 1 ok, Abschnitt 2 scheitert zweimal (Fehlerantwort, dann HTTP 502), dann ok.
  retry: (data, n) => {
    if (data.module_id === 'm1' && +data.date_begin === T0 + step && n <= 3) {
      return n === 2 ? { success: false, data: { message: 'Netatmo: 429' } } : { http: 502 };
    }
    return ok(data);
  },
  // m1: Abschnitt 2 scheitert immer.
  stop: (data) => (data.module_id === 'm1' && +data.date_begin === T0 + step)
    ? { success: false, data: { message: 'Netatmo: 429' } } : ok(data),
};
run(scenarios[scenario]).then((r) => console.log(JSON.stringify({ T0, step, ...r })));
JS;

function run_scenario( string $harness, string $tmp, string $name ): array {
    $proc = proc_open( [ 'node', '-', $tmp, $name ], [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
    fwrite( $pipes[0], $harness );
    fclose( $pipes[0] );
    $out = stream_get_contents( $pipes[1] );
    $err = stream_get_contents( $pipes[2] );
    proc_close( $proc );
    $r = json_decode( (string) $out, true );
    if ( ! is_array( $r ) ) { echo "Node-Fehler ($name): $err\n"; exit( 1 ); }
    return $r;
}

echo "\nImport: Abschnitt scheitert kurz\n" . str_repeat( '-', 74 ) . "\n";
$r  = run_scenario( $harness, $tmp, 'retry' );
$t0 = $r['T0']; $s = $r['step'];
check( 'derselbe Abschnitt wird wiederholt, dann geht es weiter',
    $r['calls'], [ "m1@$t0", 'm1@' . ( $t0 + $s ), 'm1@' . ( $t0 + $s ), 'm1@' . ( $t0 + $s ), "m2@$t0" ] );
check( 'Pausen vor den Wiederholungen wachsen', array_values( array_filter( $r['delays'], fn( $d ) => $d >= 5000 ) ), [ 5000, 15000 ] );
check( 'am Ende "Fertig"', str_contains( $r['summary'], 'Fertig' ), true );

echo "\nImport: Abschnitt scheitert dauerhaft\n" . str_repeat( '-', 74 ) . "\n";
$r = run_scenario( $harness, $tmp, 'stop' );
check( 'kein Sprung zum naechsten Modul', count( array_filter( $r['calls'], fn( $c ) => str_starts_with( $c, 'm2@' ) ) ), 0 );
check( 'vier Versuche fuer den Abschnitt', count( array_filter( $r['calls'], fn( $c ) => $c === 'm1@' . ( $t0 + $s ) ) ), 4 );
check( 'kein "Fertig" am Ende',  str_contains( $r['summary'], 'Fertig' ), false );
check( 'sagt, dass angehalten wurde', str_contains( $r['summary'], 'angehalten' ), true );
$datum = gmdate( 'd.m.Y', $t0 + $s + 43200 );
check( 'nennt Modul und Datum, ab dem es fehlt',
    (bool) preg_match( '/Aussen.*' . preg_quote( ltrim( substr( $datum, 0, 2 ), '0' ), '/' ) . '\.' . ltrim( substr( $datum, 3, 2 ), '0' ) . '\.2024/', $r['summary'] ), true );

@unlink( $tmp );
echo "\n" . str_repeat( '-', 74 ) . "\n";
printf( "%d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
