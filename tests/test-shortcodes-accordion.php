<?php
/**
 * Tests fuer die zuklappbare Shortcode-Referenz (seit 12.12.2026): jede
 * Karte ein <details>, Kopierblock ausserhalb des Kopfes, zwei grosse
 * Abschnitte zuklappbar, Modul-Liste offen, CSS gegen Theme-Reset.
 *
 *   php tests/test-shortcodes-accordion.php
 *
 * @package NAWS
 */

$PLUGIN = dirname( __DIR__ ) . '/';
$view   = file_get_contents( $PLUGIN . 'admin/views/shortcodes.php' );
$css    = file_get_contents( $PLUGIN . 'assets/css/admin.css' );

$passed = 0;
$failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

echo "\nMarkup\n" . str_repeat( '-', 74 ) . "\n";
check( '18 Karten-Huellen',                 substr_count( $view, 'naws-sc-item' ), 18 );
check( '18 zuklappbare Karten',             substr_count( $view, '<details class="naws-sc-fold"' ), 18 );
check( '2 zuklappbare Abschnitte',          substr_count( $view, 'naws-sc-fold-section' ), 2 );
check( '20 <details>',                      substr_count( $view, '<details' ), 20 );
check( '20 </details>',                     substr_count( $view, '</details>' ), 20 );
check( 'alles startet zugeklappt',          preg_match_all( '/<details[^>]*\sopen[\s>=]/', $view ), 0 );
check( 'kein Kopierknopf im Kopf',          preg_match_all( '/<summary[^>]*>(?:(?!<\/summary>).)*naws-copy-btn/s', $view ), 0 );
check( 'Compare-Baukasten einmal',          substr_count( $view, 'naws-cmp-builder' ), 1 );
check( 'Compare-Katalog einmal',            substr_count( $view, 'id="naws-cmp-catalogue"' ), 1 );
check( 'Compare-Klasse an einer Huelle',    (bool) preg_match( '/class="naws-sc-card naws-sc-item naws-cmp-builder"/', $view ), true );
$mods = strpos( $view, 'Available Modules' );
check( 'Modul-Liste ohne <details>',        false !== $mods && false === strpos( substr( $view, $mods ), '<details' ), true );
check( 'Seiten-Wrapper naws-sc-page',       substr_count( $view, 'naws-sc-page' ), 1 );
$naws_html = preg_replace( '/<\?php.*?\?>/s', '', $view );
check( '<div> und </div> gleich oft',     substr_count( $naws_html, '<div' ), substr_count( $naws_html, '</div>' ) );
$naws_depth = 0; $naws_min = 0;
preg_match_all( '#<div\b|</div>#', $naws_html, $naws_m );
foreach ( $naws_m[0] as $naws_tag ) { $naws_depth += ( '</div>' === $naws_tag ) ? -1 : 1; $naws_min = min( $naws_min, $naws_depth ); }
check( 'nie mehr </div> als offen',       $naws_min, 0 );
$naws_mods = strpos( $view, 'Available Modules' );
$naws_before = preg_replace( '/<\?php.*?\?>/s', '', substr( $view, 0, (int) $naws_mods ) );
check( 'Modul-Liste liegt in .wrap (wrap, Panel, Kopf offen)', substr_count( $naws_before, '<div' ) - substr_count( $naws_before, '</div>' ), 3 );
check( 'keine alten offenen Karten',        substr_count( $view, '<div class="naws-sc-card">' ), 0 );

echo "\nCSS\n" . str_repeat( '-', 74 ) . "\n";
check( 'Standardmarker aus (list-style)',   (bool) preg_match( '/\.naws-sc-fold-head\s*\{[^}]*list-style\s*:\s*none/', $css ), true );
check( 'Webkit-Marker aus',                 (bool) preg_match( '/::-webkit-details-marker\s*\{[^}]*display\s*:\s*none/', $css ), true );
check( 'Pfeil dreht beim Oeffnen',          (bool) preg_match( '/\.naws-sc-fold\[open\][^{]*::after\s*\{[^}]*transform/', $css ), true );
check( 'Zwei-Zeilen-Kuerzung nur zu',       (bool) preg_match( '/\.naws-sc-fold:not\(\[open\]\)\s+\.naws-sc-fold-desc\s*\{[^}]*-webkit-line-clamp\s*:\s*2/', $css ), true );
check( 'Kuerzung nicht bedingungslos',      (bool) preg_match( '/(^|\})\s*\.naws-sc-fold-desc\s*\{[^}]*line-clamp/m', $css ), false );
check( 'Hover-Regel, zwei Klassen',         (bool) preg_match( '/\.naws-sc-fold\s+\.naws-sc-fold-head:hover/', $css ), true );
check( 'Fokus-Regel, zwei Klassen',         (bool) preg_match( '/\.naws-sc-fold\s+\.naws-sc-fold-head:focus-visible/', $css ), true );
check( 'Koerper nie per display:none',      (bool) preg_match( '/\.naws-sc-fold-body[^{]*\{[^}]*display\s*:\s*none/', $css ), false );

echo "\nAlle oeffnen / schliessen\n" . str_repeat( '-', 74 ) . "\n";
check( 'ein Knopf naws-sc-toggle-all',      substr_count( $view, 'naws-sc-toggle-all' ), 1 );
check( 'Knopf mit data-open und data-close', (bool) preg_match( "/naws-sc-toggle-all\" data-open=\"<\?php esc_attr_e\( 'Expand all'.*?data-close=\"<\?php esc_attr_e\( 'Collapse all'/", $view ), true );
check( 'Knopf ohne JS versteckt',           (bool) preg_match( '/\.naws-sc-page:not\(\.naws-sc-js\)\s+\.naws-sc-toggle-all\s*\{[^}]*display\s*:\s*none/', $css ), true );
check( 'Knopf: Hover-Regel, zwei Klassen',  (bool) preg_match( '/\.naws-sc-page\s+\.naws-sc-toggle-all:hover/', $css ), true );
check( 'Knopf: Fokus-Regel, zwei Klassen',  (bool) preg_match( '/\.naws-sc-page\s+\.naws-sc-toggle-all:focus/', $css ), true );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
