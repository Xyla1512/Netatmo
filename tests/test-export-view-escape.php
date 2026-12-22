<?php
/**
 * Tests: nothing from a backup file reaches the import page as markup.
 *
 * The log inserted its messages with insertAdjacentHTML(), and they quote
 * site_url, export_date and export_type from the uploaded file. The view is
 * rendered here with a hostile file, and its script runs in Node with a small
 * DOM double that keeps text and HTML apart.
 *
 *   php tests/test-export-view-escape.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );

$evil = '<img src=x onerror=alert(1)>';
$GLOBALS['transients'] = [
    'naws_import_temp_file' => 'x.json',
    'naws_import_meta'      => [ 'export_type' => $evil, 'export_date' => $evil, 'site_url' => "<!--<script>$evil", 'row_count' => $evil, 'overwrite_settings' => false ],
];
$GLOBALS['inline'] = '';
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return $s; }
function admin_url( $p = '' ) { return $p; }
function wp_nonce_field( ...$a ) {}
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function wp_add_inline_script( $h, $js, $pos = 'after' ) { $GLOBALS['inline'] .= $js . "\n"; }
require_once __DIR__ . '/i18n-stubs.php';

$failed = 0;
function check( string $name, $got, $want ): void {
    global $failed;
    if ( $got === $want ) { echo "  ok    $name\n"; return; }
    $failed++;
    printf( "  FAIL  %s\n          expected %s, got %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

$_GET        = [ 'import_ready' => '1' ];
$daily_count = 0;
$daily_range = null;
$modules     = [];
ob_start();
include dirname( __DIR__ ) . '/admin/views/export.php';
$page = ob_get_clean();
check( 'page: nothing from the file', strpos( $page, 'onerror' ), false );
check( 'inline script: no markup from the file', (bool) preg_match( '/<!--|<script|<img/i', $GLOBALS['inline'] ), false );

$harness = <<<'JS'
const el = () => ({
  html: '', kids: [], style: {}, scrollTop: 0, scrollHeight: 0, own: '',
  insertAdjacentHTML(p, h) { this.html += h; },
  set innerHTML(h) { this.html = h; this.kids = []; }, get innerHTML() { return this.html; },
  set textContent(t) { this.own = String(t); this.kids = []; }, get textContent() { return this.own + this.kids.map(k => k.textContent).join(''); },
  appendChild(k) { this.kids.push(k); return k; },
  append(...ks) { ks.forEach(k => this.kids.push(typeof k === 'string' ? { textContent: k, html: '' } : k)); },
});
const log = el(), jqText = [];
const document = { getElementById: () => log, createElement: el, createTextNode: t => ({ textContent: String(t), html: '' }) };
const nawsAdmin = { ajax_url: '', nonce: '' };
const node = { show() { return node; }, css() { return node; }, text(t) { jqText.push(t); return node; }, html(h) { log.html += h; return node; } };
const jQuery = () => node;
const EVIL = '<img src=x onerror=alert(1)>';
jQuery.post = () => ({ done(cb) { cb({ success: false, data: { message: EVIL } }); return this; }, fail() { return this; } });
const setTimeout = () => {};
JS;
$tail = "\nconst htmls = n => (n.html || '') + (n.kids || []).map(htmls).join('');\nconsole.log(JSON.stringify({ html: htmls(log), text: log.textContent }));";
$tmp  = tempnam( sys_get_temp_dir(), 'nawsexp' );
file_put_contents( $tmp, "(function(){\n" . $harness . "\n" . $GLOBALS['inline'] . $tail . "\n})();" );
exec( 'node ' . escapeshellarg( $tmp ) . ' 2>&1', $out, $code );
unlink( $tmp );
$r = json_decode( implode( "\n", $out ), true );
check( 'script runs', [ $code, is_array( $r ) ], [ 0, true ] );
check( 'log: nothing goes in as HTML', strpos( $r['html'] ?? 'onerror', 'onerror' ), false );
check( 'log: file and server texts are shown as text', substr_count( $r['text'] ?? '', 'onerror' ), 5 );

echo $failed ? "\n$failed failed\n" : "\nall passed\n";
exit( $failed ? 1 : 0 );
