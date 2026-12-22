<?php
/**
 * The dates the import page hands to "Migrate readings" are the site's days.
 * migrate_readings() reads them in the site zone; built with gmdate() they
 * lost the first day west of UTC and yesterday east of it.
 *
 *   php tests/test-import-date-range.php
 *
 * @package NAWS
 */
function wp_timezone() { return new DateTimeZone( $GLOBALS['zone'] ); }
function naws_timezone() { return wp_timezone(); }
function wp_date( $f, $t = null ) { return ( new DateTimeImmutable( '@' . ( $t ?? time() ) ) )->setTimezone( wp_timezone() )->format( $f ); }
function wp_json_encode( $v ) { return json_encode( $v ); }

$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

// The expression as the view builds it, cut out and run on its own.
$view = (string) file_get_contents( dirname( __DIR__ ) . '/admin/views/import.php' );
$ok   = preg_match( "/'const NAWS_DATE_RANGE = ' \. wp_json_encode\( (\[.*?\]) \) \. ';'/s", $view, $m );
check( 'expression found', $ok, 1 );
preg_match( '/^\$_naws_yesterday\s*=.*;$/m', $view, $y );

// 2026-03-01 20:00 UTC: already 2 March on Kiritimati, still 1 March in Pago Pago.
$_naws_rr = [ 'date_begin' => gmmktime( 20, 0, 0, 3, 1, 2026 ) ];
$first    = [ 'Pacific/Kiritimati' => '2026-03-02', 'Pacific/Pago_Pago' => '2026-03-01', 'Europe/Berlin' => '2026-03-01' ];
foreach ( $first as $zone => $day ) {
    $GLOBALS['zone'] = $zone;
    eval( $y[0] ?? '' ); // code from the repository, not from input
    $range = eval( 'return ' . $m[1] . ';' );
    $want  = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );
    check( "$zone: first day", $range['from'], $day );
    check( "$zone: yesterday", $range['to'], $want );
}

printf( "\n%d ok, %d failed\n", $passed, $failed );
exit( $failed ? 1 : 0 );
