<?php
/**
 * What a visitor's browser gets from the server besides readings.
 *
 * The config of frontend.js carried the whole naws_settings option into every
 * page with a chart shortcode — client_id and client_secret (encrypted, but
 * there), the station's coordinates and whatever else was saved. Nothing read
 * it. Also covered: the public action that hands out a fresh nonce to pages
 * that outlived theirs.
 *
 *   php tests/test-public-payload.php
 *
 * @package NAWS
 */
define( 'ABSPATH', __DIR__ );
define( 'NAWS_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'NAWS_PLUGIN_URL', 'https://example.test/wp-content/plugins/naws/' );

$GLOBALS['actions'] = [];
$GLOBALS['inline']  = '';
$GLOBALS['sent']    = null;
$GLOBALS['nocache'] = 0;

function add_action( $h, $cb ) { $GLOBALS['actions'][] = $h; }
function add_shortcode( ...$a ) {}
function get_option( $k, $d = false ) {
    return $k === 'naws_settings'
        ? [ 'client_id' => 'SECRET-ID', 'client_secret' => 'SECRET-SECRET', 'latitude' => '51.3397', 'notify_email' => 'owner@example.test' ]
        : $d;
}
function wp_enqueue_style( ...$a ) {}
function wp_enqueue_script( ...$a ) {}
function wp_add_inline_style( ...$a ) {}
function wp_add_inline_script( $h, $code, $pos = 'after' ) { $GLOBALS['inline'] .= $code; }
function admin_url( $p ) { return '/wp-admin/' . $p; }
function wp_create_nonce( $a ) { return 'fresh-' . $a; }
function wp_json_encode( $d ) { return json_encode( $d ); }
function nocache_headers() { $GLOBALS['nocache']++; }
function wp_send_json_success( $d = null ) { $GLOBALS['sent'] = $d; }
require_once __DIR__ . '/i18n-stubs.php';
class NAWS_Colors { public static function get_inline_css() { return ''; } }

require_once NAWS_PLUGIN_DIR . 'includes/class-naws-shortcodes.php';
require_once NAWS_PLUGIN_DIR . 'includes/class-naws-ajax.php';

$fail = 0;
function check( $name, $got, $want ) {
    global $fail;
    if ( $got === $want ) { printf( "  ok    %s\n", $name ); return; }
    $fail++;
    printf( "  FAIL  %s\n          erwartet %s\n          ist      %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

$m = new ReflectionMethod( 'NAWS_Shortcodes', 'enqueue_frontend' );
$m->setAccessible( true );
$m->invoke( NAWS_Shortcodes::instance() );
$out = $GLOBALS['inline'];

check( 'the config is printed', str_contains( $out, 'var nawsFrontend = ' ), true );
check( 'no client credentials in the page', str_contains( $out, 'SECRET' ), false );
check( 'no coordinates or e-mail address either', preg_match( '/51\.3397|owner@example/', $out ), 0 );
check( 'no options key at all', str_contains( $out, '"options"' ), false );
check( 'ajax_url, nonce and i18n are still there', preg_match_all( '/"(ajax_url|nonce|i18n)":/', $out ), 3 );

$js = (string) file_get_contents( NAWS_PLUGIN_DIR . 'assets/js/frontend.js' );
check( 'frontend.js has no options fallback left', preg_match( '/\boptions\s*:\s*\{\s*\}/', $js ), 0 );

$ajax = NAWS_Ajax::instance();
check( 'refresh action for visitors', in_array( 'wp_ajax_nopriv_naws_refresh_nonce', $GLOBALS['actions'], true ), true );
check( 'refresh action for logged-in users', in_array( 'wp_ajax_naws_refresh_nonce', $GLOBALS['actions'], true ), true );
if ( method_exists( $ajax, 'refresh_nonce' ) ) {
    $ajax->refresh_nonce();
}
check( 'it answers with a public nonce and nothing else', $GLOBALS['sent'], [ 'nonce' => 'fresh-naws_public_nonce' ] );
check( 'and is never cached', $GLOBALS['nocache'], 1 );

echo $fail ? "$fail failed\n" : "all passed\n";
exit( $fail ? 1 : 0 );
