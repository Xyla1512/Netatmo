<?php
/**
 * The history window is a labelled dialog, the plugin's buttons survive a
 * theme's button styles, and reduced motion is switched for the plugin's
 * blocks only, not for the whole theme.
 *
 *   php tests/test-history-a11y.php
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
$PLUGIN = dirname( __DIR__ ) . '/';
$tpl = (string) file_get_contents( $PLUGIN . 'templates/history.php' );
$css = preg_replace( '~/\*.*?\*/~s', '', (string) file_get_contents( $PLUGIN . 'assets/css/frontend.css' ) );

echo "\ntemplates/history.php\n" . str_repeat( '-', 74 ) . "\n";
check( 'dialog, modal, focusable', (bool) preg_match( '/class="naws-hist-modal-box" role="dialog" aria-modal="true" tabindex="-1"\s+aria-labelledby="[^"]*-modal-title"/', $tpl ), true );
check( 'the title carries the id', (bool) preg_match( '/class="naws-hist-modal-title" id="[^\n]*-modal-title"/', $tpl ), true );
check( 'close button has a name',  (bool) preg_match( '/class="naws-hist-modal-close" aria-label="[^\n]*__\( \'Close\', \'xtx-integration-for-netatmo\' \)/', $tpl ), true );

echo "\nButtons\n" . str_repeat( '-', 74 ) . "\n";
foreach ( [ '.naws-hist .naws-leg-pill', '.naws-hist-modal .naws-leg-pill', '.naws-hist-modal .naws-hist-modal-close' ] as $sel ) {
    foreach ( [ ':hover', ':focus', ':focus-visible' ] as $state ) {
        check( "$sel$state", (bool) preg_match( '/' . preg_quote( $sel . $state, '/' ) . '\s*[,{]/', $css ), true );
    }
}
preg_match( '/\.naws-hist \.naws-leg-pill, \.naws-hist-modal \.naws-leg-pill \{[^}]*\}/', $css, $m );
foreach ( [ 'font-family:inherit', 'color:inherit', 'text-transform:none', 'letter-spacing:normal', 'min-height:0', 'box-shadow:none', 'border:1.5px solid transparent', 'padding:3px 8px 3px 5px' ] as $decl ) {
    check( "pill resets theme: $decl", str_contains( $m[0] ?? '', $decl ), true );
}
preg_match_all( '/[^{}]*naws-(?:leg-pill|hist-modal-close)[^{}]*:(?:hover|focus)[^{}]*\{[^}]*\}/', $css, $all );
check( 'no --naws-primary in them', str_contains( implode( preg_grep( '/naws-hist/', $all[0] ) ), '--naws-primary' ), false );

// An Elementor kit styles `.elementor-kit-5 button:focus` (0,2,1).
echo "\nFocus against a theme kit\n" . str_repeat( '-', 74 ) . "\n";
/** [classes+attributes+pseudo-classes, elements+pseudo-elements] */
function spec( string $sel ): array {
    $b = preg_match_all( '/\.[\w-]+|\[[^\]]*\]|(?<!:):(?!:)[\w-]+/', $sel );
    $c = preg_match_all( '/(?:^|[\s>+~])[a-z][\w-]*|::[\w-]+/', $sel );
    return [ 0, $b, $c ];
}
preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER );
foreach ( [ 'naws-leg-pill', 'naws-hist-modal-close', 'naws-hc-expand', 'naws-wx .naws-modal-close', 'naws-chart-expand', 'naws-cmp-expand', 'naws-cmp-close' ] as $btn ) {
    $found = [];
    foreach ( $rules as $rule ) {
        foreach ( explode( ',', $rule[1] ) as $sel ) {
            $sel = trim( $sel );
            if ( str_contains( $sel, $btn ) && preg_match( '/:focus(?![-\w])/', $sel ) && ! str_contains( $sel, '.naws-wr ' ) && ! str_contains( $sel, '.naws-hm ' ) ) { $found[] = $sel; }
        }
    }
    check( "$btn has :focus", [] !== $found, true );
    foreach ( $found as $sel ) { check( "$sel beats 0,2,1", spec( $sel ) > [ 0, 2, 1 ], true ); }
}
foreach ( [ '.naws-hist-modal .naws-hist-modal-close', '.naws-wx .naws-modal-close', '.naws-cmp .naws-cmp-expand', '.naws-cmp-dialog .naws-cmp-close' ] as $sel ) {
    check( "$sel resting look has two classes", (bool) preg_match( '/(^|\n)' . preg_quote( $sel, '/' ) . '\s*\{[^}]*color:/', $css ), true );
}

echo "\nReduced motion\n" . str_repeat( '-', 74 ) . "\n";
preg_match( '/@media \(prefers-reduced-motion: reduce\) \{\s*:is\((.*?)\n\}/s', $css, $rm );
$rm = $rm[0] ?? '';
check( 'no bare * selector anywhere', (bool) preg_match( '/(^|[{},])\s*\*(::(before|after))?\s*[,{]/', $css ), false );
preg_match_all( '/:is\(([^)]*)\)( \*)?(::before|::after)?/', $rm, $sels, PREG_SET_ORDER );
$forms = [];
foreach ( $sels as $s ) { $forms[] = ( $s[2] ?? '' ) . ( $s[3] ?? '' ); }
sort( $forms );
check( 'element, descendants and pseudo-elements', $forms, [ '', ' *', ' *::after', ' *::before', '::after', '::before' ] );
check( 'one list for all six', count( array_unique( array_column( $sels, 1 ) ) ), 1 );
$list = array_map( 'trim', explode( ',', $sels[0][1] ?? '' ) );
// The outermost block of every template, and what scripts hang on <body>.
foreach ( glob( $PLUGIN . 'templates/*.php' ) as $f ) {
    $src = (string) file_get_contents( $f );
    if ( ! preg_match( '/class="(naws-[a-z-]+)/', $src, $c ) ) { continue; }
    if ( 'weather-widget.php' === basename( $f ) ) { continue; } // its outer class is a variable; .naws-wgt is listed below
    check( basename( $f ) . ": .{$c[1]} covered", in_array( '.' . $c[1], $list, true ), true );
}
foreach ( [ '.naws-hist-modal', '.naws-cmp-dialog', '.naws-sl-tip', '.naws-hm-tip', '.naws-sl', '.naws-sl-tiles', '.naws-wxi', '.naws-wgt', '.naws-weather-icon', '.naws-notice' ] as $w ) {
    check( "$w covered", in_array( $w, $list, true ), true );
}

echo "\n" . str_repeat( '-', 74 ) . "\n";
printf( "%d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
