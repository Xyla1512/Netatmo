<?php
/**
 * Tests fuer die Reihenfolge der Tagesverlaeufe (24-h-Diagramme) im
 * Live-Dashboard (seit 12.12.2026): Definitionsliste, Sortierung nach der
 * Option naws_live_chart_order, Speicherweg, Export/Import, Sichtbarkeit in
 * der Sortierliste.
 *
 *   php tests/test-live-chart-order.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );

$GLOBALS['naws_test_modules'] = [];
$GLOBALS['naws_test_options'] = [];

function get_option( $key, $default = false ) {
    return array_key_exists( $key, $GLOBALS['naws_test_options'] )
        ? $GLOBALS['naws_test_options'][ $key ]
        : $default;
}
function esc_html( $s ) { return $s; }
function esc_attr( $s ) { return $s; }
require_once __DIR__ . '/i18n-stubs.php';

class NAWS_Database {
    public static function get_modules( $active_only = false ): array {
        return $GLOBALS['naws_test_modules'];
    }
}

require_once __DIR__ . '/../includes/class-naws-helpers.php';

$PLUGIN = dirname( __DIR__ ) . '/';
$passed = 0;
$failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
function modules( array $spec ): void {
    $GLOBALS['naws_test_modules'] = array_map( static function ( $m ) {
        return [ 'module_id' => $m[0], 'module_type' => $m[1], 'module_name' => $m[2] ];
    }, $spec );
}
function option( string $key, $value ): void {
    $GLOBALS['naws_test_options'][ $key ] = $value;
}

echo "\nSortierung nach der Option\n" . str_repeat( '-', 74 ) . "\n";
$keys = [ 'Temperature', 'Humidity', 'Pressure' ];
check( 'ohne Option unveraendert', NAWS_Helpers::live_chart_order( $keys ), $keys );
option( 'naws_live_chart_order', [ 'Pressure', 'Temperature' ] );
check( 'Option sortiert, Rest hinten', NAWS_Helpers::live_chart_order( $keys ), [ 'Pressure', 'Temperature', 'Humidity' ] );
option( 'naws_live_chart_order', [ 'Gone_x', 'Humidity' ] );
check( 'fremde Id ignoriert', NAWS_Helpers::live_chart_order( $keys ), [ 'Humidity', 'Temperature', 'Pressure' ] );
option( 'naws_live_chart_order', 'kaputt' );
check( 'kaputte Option -> Standard', NAWS_Helpers::live_chart_order( $keys ), $keys );
unset( $GLOBALS['naws_test_options']['naws_live_chart_order'] );

echo "\nDefinitionsliste\n" . str_repeat( '-', 74 ) . "\n";
modules( [
    [ '70:ee:50:00:00:01', 'NAMain',    'Wohnzimmer' ],
    [ '02:00:00:00:00:01', 'NAModule1', 'Aussen' ],
    [ '05:00:00:00:00:01', 'NAModule3', 'Regen' ],
    [ '06:00:00:00:00:01', 'NAModule2', 'Wind' ],
    [ '03:00:00:00:00:01', 'NAModule4', 'Gast' ],
] );
$defs = NAWS_Helpers::live_chart_defs();
check( 'Ids in Standardfolge wie templates/live.php', array_column( $defs, 'id' ), [
    'Temperature', 'Humidity', 'Temperature_indoor', 'Pressure', 'CO2', 'Noise',
    'WindStrength', 'GustStrength', 'Rain', 'Temperature_gast', 'Humidity_gast', 'CO2_gast',
] );
check( 'Modulschalter-Werte', array_values( array_unique( array_column( $defs, 'module' ) ) ),
    [ 'NAModule1', 'NAMain', 'NAModule2', 'NAModule3', 'NAModule4_gast' ] );
check( 'jede Zeile hat ein Label', count( array_filter( array_column( $defs, 'label' ) ) ), 12 );
check( 'Labels ohne HTML-Entities', 0 === count( array_filter( array_column( $defs, 'label' ), static fn( $l ) => false !== strpos( $l, '&amp;' ) ) ), true );
modules( [ [ '70:ee:50:00:00:01', 'NAMain', 'Wohnzimmer' ] ] );
check( 'nur Basis: nur Basis-Verlaeufe', array_column( NAWS_Helpers::live_chart_defs(), 'id' ), [ 'Temperature_indoor', 'Pressure', 'CO2', 'Noise' ] );
option( 'naws_live_chart_order', [ 'Noise', 'Pressure' ] );
check( 'Definitionsliste folgt der Option', array_column( NAWS_Helpers::live_chart_defs(), 'id' ), [ 'Noise', 'Pressure', 'Temperature_indoor', 'CO2' ] );
unset( $GLOBALS['naws_test_options']['naws_live_chart_order'] );

echo "\nVerdrahtung\n" . str_repeat( '-', 74 ) . "\n";
$live = file_get_contents( $PLUGIN . 'templates/live.php' );
$p_filter = strpos( $live, 'chart explicitly hidden' );
$p_order  = strpos( $live, 'NAWS_Helpers::live_chart_order(' );
check( 'live.php sortiert nach dem Filter', false !== $p_filter && false !== $p_order && $p_order > $p_filter, true );
check( 'AJAX speichert live_chart_order', false !== strpos( file_get_contents( $PLUGIN . 'includes/class-naws-ajax.php' ), "'live_chart_order'    => 'naws_live_chart_order'" ) || (bool) preg_match( "/'live_chart_order'\s*=>\s*'naws_live_chart_order'/", file_get_contents( $PLUGIN . 'includes/class-naws-ajax.php' ) ), true );
$naws_exp = file_get_contents( $PLUGIN . 'includes/class-naws-export.php' );
check( 'Import-Liste kennt die Option', (bool) preg_match( "/^\s*'naws_live_chart_order',\s*$/m", $naws_exp ), true );
check( 'Export liefert die Option', (bool) preg_match( "/'naws_live_chart_order'\s*=>\s*get_option\( 'naws_live_chart_order', \[\] \)/", $naws_exp ), true );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
