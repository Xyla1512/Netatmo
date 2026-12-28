<?php
/**
 * Runs assets/js/history-boot.js in Node against a small fake DOM: two
 * [naws_history] on one page open only their own window, the year toggles are
 * real buttons, the window behaves as a dialog for the keyboard, and an
 * expired nonce is renewed once instead of leaving empty charts behind.
 *
 *   php tests/test-history-boot.php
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
$file = dirname( __DIR__ ) . '/assets/js/history-boot.js';
$js   = <<<'JS'
const src = require('fs').readFileSync(process.argv[2], 'utf8'); // argv[1] is "-"

function makePage(opt) {
  const byId = {}, docL = {}, log = { xhr: [], charts: 0, refresh: 0 };
  let doc;
  class El {
    constructor(tag, cls, id) {
      this.tagName = tag.toUpperCase(); this.className = cls || ''; this.children = []; this.parentNode = null;
      this.dataset = {}; this.style = {}; this.attrs = {}; this.L = {}; this._text = ''; this._html = '';
      if (id) { this.id = id; }
    }
    set id(v) { this._id = v; byId[v] = this; } get id() { return this._id || ''; }
    set textContent(v) { this._text = String(v); } get textContent() { return this._text; }
    set innerHTML(v) { this._html = v; if (v === '') { this.children.forEach(c => { c.parentNode = null; if (doc.activeElement && c.contains(doc.activeElement)) { doc.activeElement = doc.body; } }); this.children = []; } }
    get innerHTML() { return this._html; }
    appendChild(c) { c.parentNode = this; this.children.push(c); return c; }
    setAttribute(n, v) { this.attrs[n] = String(v); }
    getAttribute(n) { return n in this.attrs ? this.attrs[n] : null; }
    hasAttribute(n) { return n in this.attrs; }
    contains(o) { for (; o; o = o.parentNode) { if (o === this) { return true; } } return false; }
    matches(sel) {
      return sel.split(',').some(s => {
        const parts = s.trim().split(/\s+/);
        const one = (el, p) => {
          p = p.replace(/:not\([^)]*\)/g, '');
          if (p[0] === '#') { return el.id === p.slice(1); }
          if (p[0] === '.') { return el.className.split(' ').includes(p.slice(1)); }
          if (p[0] === '[') { const n = p.slice(1).split(/[=\]]/)[0]; const m = p.match(/="([^"]*)"/); const have = n.startsWith('data-') ? el.dataset[n.slice(5)] : el.attrs[n]; return m ? String(have) === m[1] : have !== undefined; }
          const m = p.match(/^([a-z]+)(.*)$/);
          return !!m && el.tagName === m[1].toUpperCase() && (!m[2] || one(el, m[2]));
        };
        if (!one(this, parts.pop())) { return false; }
        let a = this.parentNode;
        while (parts.length) { const p = parts.pop(); while (a && !one(a, p)) { a = a.parentNode; } if (!a) { return false; } a = a.parentNode; }
        return true;
      });
    }
    closest(sel) { for (let e = this; e && e !== doc; e = e.parentNode) { if (e.matches(sel)) { return e; } } return null; }
    all() { return this.children.reduce((a, c) => a.concat(c, c.all()), []); }
    querySelectorAll(sel) { return this.all().filter(e => e.matches(sel)); }
    querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
    addEventListener(t, f) { (this.L[t] = this.L[t] || []).push(f); }
    focus() { doc.activeElement = this; }
    get classList() { return { add: c => { this.className += ' ' + c; } }; }
  }
  const body = new El('body');
  doc = {
    body, activeElement: body,
    getElementById: id => byId[id] || null,
    createElement: t => new El(t),
    addEventListener: (t, f) => { (docL[t] = docL[t] || []).push(f); },
    querySelectorAll: s => body.querySelectorAll(s),
    querySelector: s => body.querySelector(s),
  };
  function fire(el, type, extra) {
    const e = Object.assign({ target: el, stopped: false, defaultPrevented: false, stopPropagation() { this.stopped = true; }, preventDefault() { this.defaultPrevented = true; } }, extra || {});
    for (let n = el; n && !e.stopped; n = n.parentNode) { (n.L[type] || []).forEach(f => f.call(n, e)); }
    if (!e.stopped) { (docL[type] || []).forEach(f => f(e)); }
    return e;
  }
  const el = (p, tag, cls, id) => p.appendChild(new El(tag, cls, id));
  (opt.ids || ['h1']).forEach(W => {
    const root = el(body, 'div', 'naws-hist', W);
    root.dataset = { nonce: 'old', years: '2024,2025' };
    el(root, 'div', 'naws-hist-loading');
    const charts = el(root, 'div', '', W + '-charts');
    const wrap = el(charts, 'div', 'naws-hc-wrap'); wrap.dataset.chart = opt.def ? opt.def.id : 'temp_avg';
    const btn = el(wrap, 'button', 'naws-hc-expand'); btn.dataset.target = 'temp_avg';
    el(wrap, 'canvas', '', W + '-' + wrap.dataset.chart);
    el(wrap, 'div', 'naws-hc-legend', W + '-leg-' + wrap.dataset.chart);
    const modal = el(body, 'div', 'naws-hist-modal', W + '-modal'); modal.style.display = 'none';
    el(modal, 'div', 'naws-hist-modal-bg');
    const box = el(modal, 'div', 'naws-hist-modal-box');
    el(box, 'span', 'naws-hist-modal-title');
    el(box, 'button', 'naws-hist-modal-close');
    el(box, 'canvas', '', W + '-modal-canvas');
    el(box, 'div', 'naws-hist-modal-leg');
    const data = el(body, 'script', '');
    data.attrs.type = 'application/json'; data.dataset.naws = 'history';
    data.textContent = JSON.stringify({ WID: W, AJAX: '/ajax', PALETTE: ['#111111', '#222222'], MONTHS: 'Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec'.split(' '), CHART_THEME: {}, LBL_MIN: 'Min', LBL_MAX: 'Max', DEFS: [Object.assign({ id: 'temp_avg', title: 'T', type: 'line', unit: 'C', fields: ['temp_avg'], moduleId: '' }, opt.def || {})] });
  });
  const window = {
    innerWidth: 1000, addEventListener() {},
    NAWS_chartWave: () => ({}), NAWS_holdChartSpace() {}, NAWS_releaseChartSpace() {},
    NAWS_whenInView: (e, f) => f(),
  };
  if (opt.refresh !== undefined) { window.NAWS_refreshNonce = () => { log.refresh++; return Promise.resolve(opt.refresh); }; }
  class XHR {
    open() {} setRequestHeader() {}
    send(b) {
      log.xhr.push(b);
      setImmediate(() => {
        const r = (opt.reply || (() => ok))(b);
        if (r === 'net') { this.status = 0; this.responseText = ''; this.onerror && this.onerror(); return; }
        this.status = r.status; this.responseText = r.text; this.onload();
      });
    }
  }
  function Chart(ctx, cfg) { log.charts++; (log.sets = log.sets || []).push(cfg.data.datasets); this.data = cfg.data; this.destroy = () => {}; this.update = () => {}; }
  new Function('window', 'document', 'XMLHttpRequest', 'Chart', 'getComputedStyle', 'nawsFrontend', 'setTimeout', 'console', src)(
    window, doc, XHR, Chart, () => ({ fontFamily: 'x' }), undefined, f => f(), { warn() {} });
  return { doc, byId, log, fire, body };
}
const ok = { status: 200, text: JSON.stringify({ success: true, data: { series: [{ year: 2024, field: 'temp_avg', data: [{ x: '01-01', y: 1 }] }, { year: 2025, field: 'temp_avg', data: [{ x: '01-01', y: 2 }] }] } }) };
const denied = { status: 403, text: '-1' };
const wait = async () => { for (let i = 0; i < 20; i++) { await new Promise(r => setImmediate(r)); } };
const errs = p => p.body.querySelectorAll('.naws-error-msg').map(e => e.textContent);

(async () => {
  const out = {};
  // two instances
  let p = makePage({ ids: ['h1', 'h2'] }); await wait();
  const modal = w => p.byId[w + '-modal'], root = w => p.byId[w];
  p.fire(root('h2').querySelector('.naws-hc-expand'), 'click');
  out.expandSecond = [modal('h1').style.display, modal('h2').style.display];
  p.fire(p.body, 'keydown', { key: 'Escape' });
  p.fire(root('h1').querySelector('.naws-hc-wrap'), 'click');
  out.cardFirst = [modal('h1').style.display, modal('h2').style.display];
  p.fire(modal('h1').querySelector('.naws-hist-modal-close'), 'click');

  // Escape only when open
  p.body.style.overflow = 'hidden'; // another script's lock
  p.fire(p.body, 'keydown', { key: 'Escape' });
  out.foreignLock = p.body.style.overflow;
  p.body.style.overflow = '';

  // pills
  let pills = p.byId['h1-leg-temp_avg'].children;
  out.pill = [pills[0].tagName, pills[0].type, pills[0].getAttribute('aria-pressed')];
  pills[0].focus(); p.fire(pills[0], 'click');
  pills = p.byId['h1-leg-temp_avg'].children;
  out.pillOff = [pills[0].getAttribute('aria-pressed'), p.doc.activeElement === pills[0], modal('h1').style.display];

  // dialog keyboard
  const btn = root('h1').querySelector('.naws-hc-expand'); btn.focus(); p.fire(btn, 'click');
  const box = modal('h1').querySelector('.naws-hist-modal-box');
  const close = box.querySelector('.naws-hist-modal-close');
  out.focusIn = box.contains(p.doc.activeElement);
  const legend = box.querySelector('.naws-hist-modal-leg').children;
  const last = legend[legend.length - 1];
  last.focus(); let e = p.fire(last, 'keydown', { key: 'Tab' });
  out.tabWraps = [p.doc.activeElement === close, e.defaultPrevented];
  close.focus(); p.fire(close, 'keydown', { key: 'Tab', shiftKey: true });
  out.shiftTabWraps = p.doc.activeElement === last;
  p.doc.activeElement = p.body; p.fire(p.body, 'keydown', { key: 'Tab' });
  out.tabReturns = box.contains(p.doc.activeElement);
  p.fire(p.body, 'keydown', { key: 'Escape' });
  out.restored = [modal('h1').style.display, p.doc.activeElement === btn];

  // nonce expired, renewable
  const fresh = b => b.includes('nonce=new') ? ok : denied;
  p = makePage({ refresh: 'new', reply: fresh }); await wait();
  out.renewed = [p.log.refresh, p.log.xhr.length, errs(p).length, p.log.charts];
  p = makePage({ refresh: 'new', reply: b => b.includes('nonce=new') ? ok : { status: 200, text: '-1' } }); await wait();
  out.renewedOn200 = [p.log.refresh, errs(p).length, p.log.charts];
  // still refused after the retry: once only
  p = makePage({ refresh: 'new', reply: () => denied }); await wait();
  out.stillDenied = [p.log.refresh, p.log.xhr.length, errs(p), p.log.charts];
  p = makePage({ refresh: null, reply: () => denied }); await wait();
  out.noNonce = [p.log.xhr.length, errs(p)];
  p = makePage({ reply: () => denied }); await wait(); // old cached frontend.js
  out.noHelper = errs(p);
  p = makePage({ refresh: 'new', reply: () => 'net' }); await wait();
  out.network = [p.log.refresh, errs(p), p.byId['h1-charts'].style.display, p.byId['h1-temp_avg'].style.display];
  p.fire(p.byId.h1.querySelector('.naws-hc-wrap'), 'click');
  out.failedNoModal = p.byId['h1-modal'].style.display;
  p = makePage({ reply: () => ({ status: 200, text: JSON.stringify({ success: true, data: { series: [] } }) }) }); await wait();
  out.emptyIsNoError = errs(p).length;
  // a year with one day so far: a line needs two points, so show the point
  const pts = n => Array.from({ length: n }, (_, i) => ({ x: '01-0' + (i + 1), y: i }));
  const reply = s => () => ({ status: 200, text: JSON.stringify({ success: true, data: { series: s } }) });
  const radii = q => (q.log.sets || [[]])[0].map(d => d.pointRadius > 0);
  p = makePage({ reply: reply([{ year: 2024, field: 'temp_avg', data: pts(3) }, { year: 2025, field: 'temp_avg', data: pts(1) }]) }); await wait();
  out.single = radii(p);
  p = makePage({ reply: reply([{ year: 2024, field: 'temp_avg', data: pts(3) }, { year: 2025, field: 'temp_avg', data: [{ x: '01-01', y: 1 }, { x: '01-02', y: null }] }]) }); await wait();
  out.singleGap = radii(p);
  p = makePage({ def: { id: 'temp_minmax', type: 'minmax', fields: ['temp_min', 'temp_max'] }, reply: reply([].concat(...['temp_min', 'temp_max'].map(f => [{ year: 2024, field: f, data: pts(3) }, { year: 2025, field: f, data: pts(1) }]))) }); await wait();
  out.singleMinMax = radii(p);
  console.log(JSON.stringify(out));
})();
JS;
$proc = proc_open( [ 'node', '-', $file ], [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
fwrite( $pipes[0], $js );
fclose( $pipes[0] );
$out = stream_get_contents( $pipes[1] );
$err = stream_get_contents( $pipes[2] );
proc_close( $proc );
$r = json_decode( (string) $out, true );
if ( ! is_array( $r ) ) { echo "Node-Fehler: $err\n"; exit( 1 ); }

$msg = static fn( int $s ): string => "Could not load data (HTTP $s)";
echo "\nhistory-boot.js\n" . str_repeat( '-', 74 ) . "\n";
check( 'second widget opens only its own window',  $r['expandSecond'], [ 'none', 'flex' ] );
check( 'card click opens only its own window',     $r['cardFirst'], [ 'flex', 'none' ] );
check( 'Escape without a window touches nothing',  $r['foreignLock'], 'hidden' );
check( 'year toggle is a pressed button',          $r['pill'], [ 'BUTTON', 'button', 'true' ] );
check( 'toggled off, focus stays, no window',      $r['pillOff'], [ 'false', true, 'none' ] );
check( 'focus moves into the window',              $r['focusIn'], true );
check( 'Tab on the last control wraps',            $r['tabWraps'], [ true, true ] );
check( 'Shift+Tab on the first control wraps',     $r['shiftTabWraps'], true );
check( 'Tab from outside comes back in',           $r['tabReturns'], true );
check( 'Escape closes and restores focus',         $r['restored'], [ 'none', true ] );
check( '403: nonce renewed once, one retry',       $r['renewed'], [ 1, 2, 0, 1 ] );
check( '-1 with status 200: the same',             $r['renewedOn200'], [ 1, 0, 1 ] );
check( 'refused again: message, no second retry',  $r['stillDenied'], [ 1, 2, [ $msg( 403 ) ], 0 ] );
check( 'no new nonce: message, no retry',          $r['noNonce'], [ 1, [ $msg( 403 ) ] ] );
check( 'helper missing: message',                  $r['noHelper'], [ $msg( 403 ) ] );
check( 'network error: message instead of canvas', $r['network'], [ 0, [ $msg( 0 ) ], '', 'none' ] );
check( 'failed chart opens no empty window',       $r['failedNoModal'], 'none' );
check( 'one day in the year: drawn as a point',    $r['single'], [ false, true ] );
check( 'days without a value do not count',        $r['singleGap'], [ false, true ] );
check( 'the same for minimum and maximum',         $r['singleMinMax'], [ false, false, true, true ] );
check( 'no data is not a load error',              $r['emptyIsNoError'], 0 );

echo "\n" . str_repeat( '-', 74 ) . "\n";
printf( "%d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
