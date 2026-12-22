<?php
/**
 * The default text colours reach WCAG AA (4.5:1) on white and on the light
 * surface #f8fafc; saved colours are passed through untouched.
 *
 *   php tests/test-contrast.php
 *
 * @package NAWS
 */
define( 'ABSPATH', __DIR__ );
$GLOBALS['naws_test_options']         = [];
$GLOBALS['naws_test_global_settings'] = [];
function get_option( $key, $default = false ) { return $GLOBALS['naws_test_options'][ $key ] ?? $default; }
function get_post_meta( $post_id, $key = '', $single = false ) { return ''; }
function post_type_exists( $type ) { return false; }
function wp_get_global_settings() { return $GLOBALS['naws_test_global_settings']; }
require_once __DIR__ . '/i18n-stubs.php';
$PLUGIN = dirname( __DIR__ ) . '/';
require_once $PLUGIN . 'includes/class-naws-fonts.php';
require_once $PLUGIN . 'includes/class-naws-colors.php';

$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
function saved( array $o ): void { $GLOBALS['naws_test_options']['naws_appearance'] = $o; NAWS_Colors::flush_cache(); NAWS_Fonts::flush_cache(); }
function lum( string $hex ): float {
    $l = [];
    foreach ( [ 1, 3, 5 ] as $i ) {
        $v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
        $l[] = $v <= 0.04045 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
    }
    return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
}
function ratio( string $a, string $b ): float {
    $x = lum( $a ); $y = lum( $b );
    return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
}
function aa( string $name, string $hex ): void {
    foreach ( [ '#ffffff', '#f8fafc' ] as $bg ) {
        $r = ratio( $hex, $bg );
        check( sprintf( '%s %s on %s = %.2f', $name, $hex, $bg, $r ), $r >= 4.5, true );
    }
}
function css_var( string $css, string $var ): string {
    return preg_match( '/' . preg_quote( $var, '/' ) . ':\s*(#[0-9a-fA-F]{6})\b/', $css, $m ) ? $m[1] : '';
}

$d = NAWS_Colors::get_defaults();
echo "\nDefaults\n" . str_repeat( '-', 74 ) . "\n";
foreach ( [ 'theme_text_muted', 'theme_text_light', 'chart_tick', 'chart_axis_title' ] as $k ) { aa( $k, $d[ $k ] ); }
check( 'muted stays darker than light', lum( $d['theme_text_muted'] ) < lum( $d['theme_text_light'] ), true );
check( 'text stays darker than muted',  lum( $d['theme_text'] ) < lum( $d['theme_text_muted'] ), true );
check( 'accent fill is unchanged',      $d['accent_primary'], '#00d4ff' );

saved( [] );
$inline = NAWS_Colors::get_inline_css();
aa( 'inline --naws-primary-text', css_var( $inline, '--naws-primary-text' ) );

echo "\nSaved colours\n" . str_repeat( '-', 74 ) . "\n";
saved( [ 'theme_text_muted' => '#7aa0a0', 'theme_text_light' => '#a0b8b8', 'chart_tick' => '#7aa0a0', 'accent_primary' => '#00d4ff' ] );
$inline = NAWS_Colors::get_inline_css();
check( 'saved muted stays',        css_var( $inline, '--naws-text-muted' ), '#7aa0a0' );
check( 'saved light stays',        css_var( $inline, '--naws-text-light' ), '#a0b8b8' );
check( 'saved tick stays',         css_var( $inline, '--naws-chart-tick' ), '#7aa0a0' );
check( 'saved accent is the text', css_var( $inline, '--naws-primary-text' ), '#00d4ff' );

check( 'card units follow the saved light colour', css_var( $inline, '--naws-text-subtle' ), '#a0b8b8' );
saved( [ 'theme_bg' => '#ffffff', 'theme_surface_alt' => '#f8fafc' ] ); // saved form, backgrounds untouched
check( 'default backgrounds saved: dark accent text', css_var( NAWS_Colors::get_inline_css(), '--naws-primary-text' ), NAWS_Colors::PRIMARY_TEXT );
foreach ( [ 'theme_bg', 'theme_surface', 'theme_surface_alt' ] as $k ) {
    saved( [ $k => '#101820' ] );
    check( "own $k: accent text stays as before", css_var( NAWS_Colors::get_inline_css(), '--naws-primary-text' ), '#00d4ff' );
}

echo "\nfrontend.css fallbacks\n" . str_repeat( '-', 74 ) . "\n";
$css = preg_replace( '~/\*.*?\*/~s', '', (string) file_get_contents( $PLUGIN . 'assets/css/frontend.css' ) );
$map = [
    '--naws-text-muted'       => $d['theme_text_muted'],
    '--muted'                 => $d['theme_text_muted'],
    '--naws-text-light'       => $d['theme_text_light'],
    '--naws-text-subtle'      => $d['theme_text_light'],
    '--light'                 => $d['theme_text_light'],
    '--naws-chart-tick'       => $d['chart_tick'],
    '--naws-chart-axis-title' => $d['chart_axis_title'],
    '--naws-primary-text'     => NAWS_Colors::PRIMARY_TEXT,
];
foreach ( $map as $var => $want ) {
    preg_match_all( '/(?<![\w-])' . preg_quote( $var, '/' ) . '(?::|,)\s*(#[0-9a-fA-F]{6})\b/', $css, $m );
    check( "$var is always $want", array_values( array_unique( $m[1] ) ), [ $want ] );
}
foreach ( [ '.naws-header-title', '.naws-module-badge', '.naws-accordion-badge', '.naws-tab-btn:hover', '.naws-tab-btn.active' ] as $sel ) {
    preg_match( '/\n' . preg_quote( $sel, '/' ) . ' \{[^}]*\}/', $css, $m );
    check( "$sel writes with --naws-primary-text", str_contains( $m[0] ?? '', 'var(--naws-primary-text' ), true );
}

// ── Every text colour of the stylesheet, as it paints by default ──────────
// Each rule with a colour is measured on white and on #f8fafc (or on its own
// tint), with the rule's opacity. What does not stand on a light ground, or is
// no text, is named below with the reason; a new rule is measured by default.
echo "\nfrontend.css, every text colour\n" . str_repeat( '-', 74 ) . "\n";
function rgb( string $v ): ?array {
    if ( preg_match( '/^#([0-9a-f]{3})$/i', $v, $m ) ) { $v = '#' . preg_replace( '/./', '$0$0', $m[1] ); }
    if ( preg_match( '/^#[0-9a-f]{6}$/i', $v ) ) { return [ hexdec( substr( $v, 1, 2 ) ), hexdec( substr( $v, 3, 2 ) ), hexdec( substr( $v, 5, 2 ) ), 1.0 ]; }
    if ( preg_match( '/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+))?\)$/', $v, $m ) ) { return [ (int) $m[1], (int) $m[2], (int) $m[3], (float) ( $m[4] ?? 1 ) ]; }
    return null;
}
function over( array $fg, string $bg, float $opacity = 1.0 ): string {
    $b = rgb( $bg ); $a = $fg[3] * $opacity; $out = '#';
    foreach ( [ 0, 1, 2 ] as $i ) { $out .= sprintf( '%02x', (int) round( $fg[ $i ] * $a + $b[ $i ] * ( 1 - $a ) ) ); }
    return $out;
}
preg_match_all( '/(--[\w-]+)\s*:\s*(#[0-9a-fA-F]{3,6}|rgba?\([^)]*\))/', $css, $vm, PREG_SET_ORDER );
$vars = [];
foreach ( $vm as $v ) { $vars[ $v[1] ] ??= $v[2]; } // the first is the light scheme
/** A literal for a CSS colour value, or null when it is the theme's own. */
function resolve( string $v, array $vars ): ?string {
    if ( preg_match( '/^var\(\s*(--[\w-]+)\s*(?:,\s*(.+))?\)$/s', $v, $m ) ) {
        if ( isset( $m[2] ) ) { return resolve( trim( $m[2] ), $vars ); }
        return $vars[ $m[1] ] ?? null;
    }
    return rgb( $v ) ? $v : null;
}
$skip = [
    // Light text on a dark or accent ground, measured as pairs below.
    '/naws-hdr-name|naws-hdr-meta|naws-fc-hdr-title|naws-fc-hdr-meta|naws-hist-title|naws-hist-range$/',
    '/range-btn(:hover|\.active)|-expand:(hover|focus)$|-close:(hover|focus-visible)|naws-(hm|wr|sl)-tip|naws-wr-btn(\.is-active|\[aria-pressed)|naws-radar-(time|btn)/',
    // Icons and marks, not text: 3:1 where they are controls, checked below.
    '/naws-accordion-arrow|-close(:focus)?$|-expand$|naws-ico |naws-sun-disc|naws-ib-icon|naws-radar-(map|layer)/',
    // States: inactive, disabled, hidden or waiting.
    '/naws-leg-pill\.hidden|:disabled|::before|::after|is-pending|naws-wr-hover|naws-sun-arc|naws-sl-(area|band|base)|naws-wxi/',
    // The dark and see-through widget take the ground they stand on.
    '/naws-wgt--(dark|transparent)/',
];
preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER );
$measured = 0;
foreach ( $rules as $rule ) {
    foreach ( explode( ',', trim( preg_replace( '/\s+/', ' ', $rule[1] ) ) ) as $sel ) {
        $sel = trim( $sel ); $body = $rule[2];
        if ( preg_match( '/^(from|to|[\d.]+%)$/', $sel ) ) { continue; }
        foreach ( $skip as $re ) { if ( preg_match( $re, $sel ) ) { continue 2; } }
        $is_text_fill = (bool) preg_match( '/label|lbl|letter|naws-wr-dir|naws-wr-share|naws-wr-hubval/', $sel );
        $value = null;
        if ( preg_match( '/(?<![\w-])color\s*:\s*([^;}]+)/', $body, $m ) ) { $value = trim( $m[1] ); }
        elseif ( $is_text_fill && preg_match( '/(?<![\w-])fill\s*:\s*([^;}]+)/', $body, $m ) ) { $value = trim( $m[1] ); }
        $opacity = preg_match( '/(?<![\w-])opacity\s*:\s*([\d.]+)/', $body, $m ) ? (float) $m[1] : 1.0;
        if ( $opacity < 1 && null === $value ) {
            check( "$sel: opacity $opacity on inherited text", false, true );
            continue;
        }
        if ( null === $value || null === ( $hex = resolve( $value, $vars ) ) ) {
            if ( $opacity < 1 ) { check( "$sel: opacity $opacity on inherited text", false, true ); }
            continue;
        }
        $grounds = [ '#ffffff', '#f8fafc' ];
        if ( preg_match( '/background\s*:\s*(rgba\([^)]*\))/', $body, $m ) ) { $grounds = [ over( rgb( $m[1] ), '#ffffff' ) ]; }
        foreach ( $grounds as $bg ) {
            $r = ratio( over( rgb( $hex ), $bg, $opacity ), $bg );
            $measured++;
            if ( $r < 4.5 ) { check( sprintf( '%s %s (opacity %s) on %s = %.2f', $sel, $hex, $opacity, $bg, $r ), false, true ); }
        }
    }
}
check( "measured $measured combinations", $measured > 200, true );

// Controls that are only an icon need 3:1.
foreach ( [ '.naws-wx .naws-modal-close', '.naws-hist-modal .naws-hist-modal-close', '.naws-cmp .naws-cmp-expand', '.naws-cmp-dialog .naws-cmp-close' ] as $sel ) {
    preg_match( '/(?:^|\n)' . preg_quote( $sel, '/' ) . '\s*\{[^}]*?(?<![\w-])color:\s*([^;}]+)/', $css, $m );
    $hex = resolve( trim( $m[1] ?? '' ), $vars ) ?? '#ffffff';
    check( "$sel icon $hex >= 3:1", ratio( $hex, '#ffffff' ) >= 3, true );
}
// Year range in the history header: header text at partial strength.
preg_match( '/\.naws-hist-range \{[^}]*header-text,#fff\) (\d+)%/', $css, $m );
check( 'history header range >= 4.5:1', ratio( over( [ 255, 255, 255, (int) ( $m[1] ?? 0 ) / 100 ], $d['header_bg'] ), $d['header_bg'] ) >= 4.5, true );

// ── Text defaults of the settings, each on the ground it is written on ────
echo "\nDefault pairs\n" . str_repeat( '-', 74 ) . "\n";
foreach ( [ 'theme_text', 'theme_text_dark', 'theme_text_darkest', 'forecast_today_day' ] as $k ) { aa( $k, $d[ $k ] ); }
foreach ( [
    'header_text' => 'header_bg', 'chart_tooltip_title' => 'chart_tooltip_bg', 'chart_tooltip_text' => 'chart_tooltip_bg',
    'radar_time_text' => 'radar_time_bg', 'radar_button_text' => 'radar_button', 'sparkline_tip_text' => 'sparkline_tip_bg',
    'chart_expand_hover_icon' => 'chart_expand_hover_bg',
] as $fg => $bg ) {
    $ground = substr( $d[ $bg ], 0, 7 ); // the tooltip ground is nearly opaque
    check( sprintf( '%s on %s = %.2f', $fg, $bg, ratio( $d[ $fg ], $ground ) ), ratio( $d[ $fg ], $ground ) >= 4.5, true );
}

echo "\n" . str_repeat( '-', 74 ) . "\n";
printf( "%d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
