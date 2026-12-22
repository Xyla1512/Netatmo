<?php
/**
 * Behaviour of the public scripts, run in Node with a stand-in browser:
 * polling that survives network errors and hidden tabs, the nonce refresh of
 * cached pages, the outdated dot and the site's time zone in timestamps.
 *
 *   php tests/test-live-boot.php
 *
 * @package NAWS
 */
$root    = dirname( __DIR__ );
$harness = <<<'JS'
const fs = require('fs'), root = process.argv[2];
const src = n => fs.readFileSync(root + '/assets/js/' + n, 'utf8');
const out = [];
const check = (name, got, want) => out.push({ name, got, want });
const tick = () => new Promise(r => setImmediate(r));
const settle = async () => { for (let i = 0; i < 20; i++) await tick(); };

/* A browser just big enough for live-boot.js and frontend.js. */
function world(opts) {
  opts = opts || {};
  const w = { now: Date.UTC(2026, 11, 22, 11, 14, 0), timers: [], sent: [], els: {}, listeners: {}, hidden: !!opts.hidden, respond: null, built: 0 };
  const el = id => w.els[id] || (w.els[id] = {
    id, style: {}, title: '', textContent: '', _html: '', dataset: {}, attr: {},
    set innerHTML(v) { this._html = v; if (id === 'w-live') w.built++; }, get innerHTML() { return this._html; },
    querySelector: () => null, querySelectorAll: () => [], addEventListener() {}, setAttribute(k, v) { this.attr[k] = v; },
    getContext: () => ({}), classList: { add() {}, remove() {} }, contains: () => false,
  });
  Object.assign(el('w').dataset, { nonce: 'old', refresh: '60', hidden: '', module4: '{}' });
  const payload = Object.assign({ WID: 'w', TIME_FMT: '%s Uhr', AJAX: '/ajax', MODULE4_INFO: {}, CHART_CONFIGS: [], ICO: {}, CARD_ORDER: [], PRESS_TREND_HTML: '',
    I18N: { stale_data: 'Data outdated (%d min.)', no_live_data: 'none', sync_inactive: '' } }, opts.payload || {});
  w.document = {
    get hidden() { return w.hidden; }, documentElement: { lang: opts.lang || 'de-DE' }, body: { style: {} }, activeElement: null,
    querySelectorAll: s => s.indexOf('data-naws="live"') >= 0 ? [{ textContent: JSON.stringify(payload) }] : [],
    querySelector: s => s.indexOf('.naws-ts') >= 0 ? el('ts') : null,
    getElementById: id => id === 'w-charts' || id === 'w-modal' ? null : el(id),
    addEventListener: (t, f) => { (w.listeners[t] = w.listeners[t] || []).push(f); },
    createElement: () => el('tmp'),
  };
  class XHR {
    open(m, u) { this.url = u; } setRequestHeader() {}
    send(body) {
      const req = { body, xhr: this, p: new URLSearchParams(body) }; w.sent.push(req);
      setImmediate(() => {
        const r = w.respond(req);
        if (!r) return;
        if (r === 'error') { this.status = 0; this.onerror && this.onerror(); return; }
        if (r === 'timeout') { this.status = 0; this.ontimeout && this.ontimeout(); return; }
        this.status = r.status || 200; this.responseText = typeof r.body === 'string' ? r.body : JSON.stringify(r.body);
        this.onload && this.onload();
      });
    }
  }
  class FakeDate extends Date { constructor(...a) { if (a.length) super(...a); else super(w.now); } static now() { return w.now; } }
  w.window = { innerWidth: 1000, addEventListener() {}, NAWS_revealCards() {}, NAWS_whenInView() {}, NAWS_chartWave: () => ({}), NAWS_releaseChartSpace() {} };
  w.env = { window: w.window, document: w.document, XMLHttpRequest: XHR, Date: FakeDate, Intl, Promise, getComputedStyle: () => ({ fontFamily: 'x' }),
    setTimeout: (fn, ms) => { const t = { fn, ms, at: w.now + ms }; w.timers.push(t); return t; },
    clearTimeout: t => { w.timers = w.timers.filter(x => x !== t); }, Chart: undefined };
  w.run = code => new Function(...Object.keys(w.env), code)(...Object.values(w.env));
  /* Lets ms pass and fires what falls due. */
  w.advance = async ms => { w.now += ms; const due = w.timers.filter(t => t.at <= w.now); w.timers = w.timers.filter(t => t.at > w.now); due.forEach(t => t.fn()); await settle(); };
  w.visibility = async hidden => { w.hidden = hidden; (w.listeners.visibilitychange || []).forEach(f => f()); await settle(); };
  w.latest = () => w.sent.filter(r => r.p.get('action') === 'naws_get_latest').length;
  w.polls = () => w.timers.filter(t => t.ms > 1000 && t.ms !== 20000).length;
  return w;
}
const reading = (age, extra) => ({ parameter: 'Temperature', value: 3.5, unit: '°C', module_type: 'NAModule1', module_ref: 'outdoor', recorded_at: String(Math.floor((Date.UTC(2026, 11, 22, 11, 14, 0)) / 1000) - age) });
const ok = (rows, extra) => ({ body: { success: true, data: Object.assign({ readings: rows, weather_state: null }, extra || {}) } });
const boot = async (w, respond) => { w.respond = respond; w.run(src('live-boot.js')); await settle(); };

(async () => {
  // ── Network errors ─────────────────────────────────────────────
  for (const kind of ['error', 'timeout']) {
    const w = world(); let mode = 'ok';
    await boot(w, () => mode === 'ok' ? ok([reading(60)]) : kind);
    mode = 'fail';
    await w.advance(60000);
    check(kind + ': the next poll is still scheduled', w.polls(), 1);
    await w.advance(60000);
    check(kind + ': polling goes on', w.latest(), 3);
    check(kind + ': the dot turns amber after repeated failures', w.els['w-pulse'] && w.els['w-pulse'].style.background, '#e0a000');
    mode = 'ok';
    await w.advance(60000);
    check(kind + ': and green again after a good answer', w.els['w-pulse'].style.background, '');
  }
  {
    const w = world();
    await boot(w, () => ok([reading(60)]));
    Object.defineProperty(w.els['w-wx'] || (w.document.getElementById('w-wx')), 'innerHTML', { set() { throw new Error('boom'); }, get: () => '' });
    let threw = 0; const on = () => { threw++; }; process.on('uncaughtException', on);
    await w.advance(60000);
    check('an exception in the callback: it ran once', threw, 1);
    check('an exception in the callback: polling goes on', w.polls(), 1);
    process.removeListener('uncaughtException', on);
  }
  // ── First load without readings: the 2.3.1 timing ──────────────
  {
    const w = world();
    await boot(w, () => ok([]));
    const state = () => [w.latest(), /none/.test(w.els['w-live'] ? w.els['w-live'].innerHTML : ''), (w.els['w-pulse'] || { style: {} }).style.background || ''];
    const seen = [state()];
    for (let i = 0; i < 3; i++) { await w.advance(5000); seen.push(state()); }
    check('no data: message only after the three quick retries', seen,
      [[1, false, ''], [2, false, ''], [3, false, ''], [4, true, '#e57373']]);
    await w.advance(5000);
    check('no data: then back to the normal interval', w.latest(), 4);
  }
  // ── Expired nonce ──────────────────────────────────────────────
  {
    const w = world(); let refreshes = 0;
    w.window.NAWS_refreshNonce = () => { refreshes++; return Promise.resolve('new'); };
    await boot(w, req => req.p.get('nonce') === 'old' ? { status: 403, body: '-1' } : ok([reading(60)]));
    check('403: refreshed once', refreshes, 1);
    check('403: retried with the new nonce', w.sent.map(r => r.p.get('nonce')), ['old', 'new']);
    check('403: the cards were built', w.built, 1);
  }
  {
    const w = world(); let refreshes = 0;
    w.window.NAWS_refreshNonce = () => { refreshes++; return Promise.resolve('still-bad'); };
    await boot(w, () => ({ status: 403, body: '-1' }));
    check('403 for good: one retry, no loop', [w.latest(), refreshes], [2, 1]);
  }
  // ── Hidden tabs ────────────────────────────────────────────────
  {
    const w = world();
    await boot(w, () => ok([reading(60)]));
    await w.visibility(true);
    await w.advance(60000); await w.advance(60000);
    check('hidden: no requests', w.latest(), 1);
    await w.visibility(false);
    check('visible again and due: fetched at once', w.latest(), 2);
    await w.visibility(true); await w.visibility(false);
    check('visible again but not due: nothing extra', w.latest(), 2);
    check('and only one timer', w.polls(), 1);
  }
  // ── Outdated data ──────────────────────────────────────────────
  {
    const roll = { parameter: 'rain_rolling_24h', value: 1, unit: 'mm', module_type: 'NAModule3', recorded_at: Math.floor(Date.UTC(2026, 11, 22, 11, 14, 0) / 1000) };
    let w = world();
    await boot(w, () => ok([reading(45 * 60), roll]));
    check('the rolling sum does not hide old data', w.els['w-pulse'].style.background, '#e0a000');
    check('its age is that of the readings', w.els['w-pulse'].title, 'Data outdated (45 min.)');
    w = world();
    await boot(w, () => ok([reading(45 * 60)], { stale_after: 180 }));
    check('hourly polling: 45 minutes are fine', w.els['w-pulse'].style.background, '');
  }
  // ── Timestamps ─────────────────────────────────────────────────
  const stamp = async (payload, lang) => { const w = world({ payload, lang }); await boot(w, () => ok([reading(0)])); return w.els.ts.textContent; };
  check('German site: unchanged look', await stamp({ TZ: 'Europe/Berlin', DATE_FMT: 'd.m.Y' }), '22.12.2026 · 12:14 Uhr');
  check('written-out date format: numeric in the page language', await stamp({ TZ: 'Europe/Berlin', DATE_FMT: 'j. F Y' }), '22.12.2026 · 12:14 Uhr');
  check('the site\'s numeric format', await stamp({ TZ: 'America/New_York', DATE_FMT: 'Y-m-d' }), '2026-12-22 · 06:14 Uhr');
  check('offset zone', await stamp({ TZ: '+05:30', DATE_FMT: 'd/m/Y' }), '22/12/2026 · 16:44 Uhr');
  const p = n => String(n).padStart(2, '0'), l = new Date(Date.UTC(2026, 11, 22, 11, 14, 0));
  check('old cached payload: as before', await stamp({}), p(l.getDate()) + '.' + p(l.getMonth() + 1) + '.' + l.getFullYear() + ' · ' + p(l.getHours()) + ':' + p(l.getMinutes()) + ' Uhr');

  // ── frontend.js: NAWS_refreshNonce ─────────────────────────────
  {
    const w = world(); w.window.nawsFrontend = { ajax_url: '/ajax', nonce: 'old' };
    w.respond = () => ({ body: { success: true, data: { nonce: 'n2' } } });
    const code = src('frontend.js');
    const part = code.slice(0, code.indexOf('(function($)'));
    w.run(part);
    const f = w.window.NAWS_refreshNonce;
    check('NAWS_refreshNonce exists', typeof f, 'function');
    if (f) {
      const [a, b] = [f('/ajax'), f('/ajax')];
      check('simultaneous callers share one request', [a === b, w.sent.length], [true, 1]);
      check('it resolves to the nonce', await a, 'n2');
      check('and updates the shared config', w.window.nawsFrontend.nonce, 'n2');
      check('it asks the public action', w.sent[0].p.get('action'), 'naws_refresh_nonce');
      w.respond = () => 'error';
      check('a failure resolves to null', await f('/ajax'), null);
      check('after which a new request is possible', w.sent.length, 2);
    }
  }
  // ── heatmap-boot.js: one retry ─────────────────────────────────
  {
    const attrs = { 'data-nonce': 'old', 'data-ajax': '/ajax', 'data-year': '2026', 'data-type': 'temp' };
    let click, painted = 0; const bodies = [];
    const btn = { getAttribute: () => '2025', classList: { toggle() {} }, addEventListener: (t, f) => { click = f.bind(btn); } };
    const rootEl = { getAttribute: k => attrs[k] || null, setAttribute: (k, v) => { attrs[k] = v; if (k === 'data-year') painted++; },
      classList: { add() {}, remove() {}, contains: () => false }, appendChild() {}, addEventListener() {},
      querySelectorAll: s => s === '.naws-hm-year' ? [btn] : [], querySelector: () => null };
    const window = { addEventListener() {}, removeEventListener() {}, requestAnimationFrame() {}, NAWS_refreshNonce: () => Promise.resolve('new') };
    const document = { readyState: 'complete', querySelectorAll: () => [rootEl], createElement: () => ({ style: {} }), addEventListener() {} };
    const fetch = (u, o) => { const n = new URLSearchParams(o.body).get('nonce'); bodies.push(n);
      const status = n === 'old' ? 403 : 200, text = n === 'old' ? '-1' : JSON.stringify({ success: true, data: { year: 2025 } });
      return Promise.resolve({ ok: status === 200, status, text: () => Promise.resolve(text), json: () => Promise.resolve(JSON.parse(text)) }); };
    new Function('window', 'document', 'fetch', 'URLSearchParams', src('heatmap-boot.js'))(window, document, fetch, URLSearchParams);
    click(); await settle();
    check('heatmap: 403 refreshes and retries once', bodies, ['old', 'new']);
    check('heatmap: the year is painted', painted, 1);
  }
  console.log(JSON.stringify(out));
})();
JS;

$tmp = tempnam( sys_get_temp_dir(), 'nawslive' );
file_put_contents( $tmp, $harness );
$raw = (string) shell_exec( 'node ' . escapeshellarg( $tmp ) . ' ' . escapeshellarg( $root ) . ' 2>&1' );
unlink( $tmp );
$lines = explode( "\n", trim( $raw ) );
$rows  = json_decode( (string) end( $lines ), true );
if ( ! is_array( $rows ) ) {
    echo "FAIL  harness did not finish:\n$raw\n";
    exit( 1 );
}
$fail = 0;
foreach ( $rows as $r ) {
    $got = $r['got'] ?? null;
    if ( $got === $r['want'] ) { printf( "  ok    %s\n", $r['name'] ); continue; }
    $fail++;
    printf( "  FAIL  %s\n          expected %s, got %s\n", $r['name'], json_encode( $r['want'] ), json_encode( $got ) );
}
echo $fail ? "$fail failed\n" : "all passed\n";
exit( $fail ? 1 : 0 );
