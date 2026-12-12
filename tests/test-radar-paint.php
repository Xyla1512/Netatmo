<?php
/**
 * Tests fuer NAWS_Radar_Paint: RADOLAN-Projektion, Farbstufen und PNG des
 * Regenradars. Reine Rechnung, keine Abrufe.
 *
 *   php tests/test-radar-paint.php
 *
 * @package NAWS
 */
define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/includes/class-naws-radar-geo.php';
require_once dirname( __DIR__ ) . '/includes/class-naws-radar-paint.php';

$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

/** Palettenindex des Pixels ($x, $y) eines PNG aus NAWS_Radar_Paint (Farbtyp 3, 8 bit, Filter 0). */
function png_index_at( string $png, int $x, int $y ): int {
    $w   = unpack( 'N', $png, 16 )[1];
    $pos = 8;
    $idat = '';
    while ( $pos < strlen( $png ) ) {
        $len  = unpack( 'N', $png, $pos )[1];
        $type = substr( $png, $pos + 4, 4 );
        if ( 'IDAT' === $type ) {
            $idat .= substr( $png, $pos + 8, $len );
        }
        $pos += 12 + $len;
    }
    $raw = gzuncompress( $idat );
    return ord( $raw[ $y * ( $w + 1 ) + 1 + $x ] );
}

/** Gitter aus $rows x $cols Zellen mit dem Wert $v (uint16 LE). */
function grid_of( int $rows, int $cols, int $v ): string {
    return str_repeat( pack( 'v', $v ), $rows * $cols );
}

echo "\nxy() und cell()\n" . str_repeat( '-', 74 ) . "\n";
// Gitterecken aus der Bright-Sky-Doku, Ecken liegen auf Zellgrenzen: Meter vergleichen, Toleranz 1 m
[ $x, $y ] = NAWS_Radar_Paint::xy( 55.86208711, 1.463301510 );
check( 'NW-Ecke', abs( $x + 500 ) < 1 && abs( $y - 500 ) < 1, true );
[ $x, $y ] = NAWS_Radar_Paint::xy( 45.68460578, 16.58086935 );
check( 'SE-Ecke', abs( $x - 1099500 ) < 1 && abs( $y + 1199500 ) < 1, true );
check( 'Leipzig (aus der Demo)', NAWS_Radar_Paint::cell( 51.35, 12.37 ), [ 556, 716 ] );

echo "\nlevel()\n" . str_repeat( '-', 74 ) . "\n";
check( '0 = durchsichtig',            NAWS_Radar_Paint::level( 0 ), 0 );
check( '1 = 0,01 mm: #33FFFF',        NAWS_Radar_Paint::level( 1 ), 1 );
check( '2 = 0,02 mm: #1ACC9A',        NAWS_Radar_Paint::level( 2 ), 2 );
check( '1250 = 12,5 mm: #0000FE',     NAWS_Radar_Paint::level( 1250 ), 15 );
check( '65535 bleibt in der Palette', NAWS_Radar_Paint::level( 65535 ), 15 );
check( '16 Palettenfarben',           count( NAWS_Radar_Paint::PALETTE ), 16 );
check( '15 Schwellen',                count( NAWS_Radar_Paint::STEPS ), 15 );

echo "\npng()\n" . str_repeat( '-', 74 ) . "\n";
$png = NAWS_Radar_Paint::png( 2, 1, "\0\x00\x05" );
check( 'Signatur',        substr( $png, 0, 8 ), "\x89PNG\r\n\x1a\n" );
check( 'IHDR Farbtyp 3',  ord( $png[25] ), 3 );
check( 'tRNS vorhanden',  str_contains( $png, 'tRNS' ), true );
check( 'Pixel lesbar',    [ png_index_at( $png, 0, 0 ), png_index_at( $png, 1, 0 ) ], [ 0, 5 ] );

echo "\nSpeicher (zuerst, damit die Spitze nicht von frueheren Faellen stammt)\n" . str_repeat( '-', 74 ) . "\n";
$mem_cases = [
    '221 x 221 Zellen'              => [ 51.35, 12.37, 600, [ 446, 606, 666, 826 ] ],
    '933 x 810 Zellen, 600-km-Box'  => [ 51.35, 12.37, 600, [ 90, 290, 1022, 1139 ] ],
];
foreach ( $mem_cases as $name => [ $la, $lo, $km, $bb ] ) {
    $bb[3] = min( $bb[3], 1099 );
    $g     = grid_of( $bb[2] - $bb[0] + 1, $bb[3] - $bb[1] + 1, 30 );
    $bx    = NAWS_Radar_Geo::box( $la, $lo, $km );
    if ( function_exists( 'memory_reset_peak_usage' ) ) {
        memory_reset_peak_usage();
    }
    $base = memory_get_peak_usage();
    $t0   = microtime( true );
    $out  = NAWS_Radar_Paint::frame( $bx, $bb, $g );
    $dt   = microtime( true ) - $t0;
    $up   = ( memory_get_peak_usage() - $base ) / 1048576;
    printf( "        %s: %.1f MB Spitze, %.2f s\n", $name, $up, $dt );
    check( "$name: unter 32 MB", $up < 32, true );
    unset( $g, $out );
}

echo "\nframe(): Mitte und Ecke\n" . str_repeat( '-', 74 ) . "\n";
// 3x3 Zellen um Leipzig (Zelle 556/716), Mitte 100 = 1 mm/5 min, Rest 0
$bx   = NAWS_Radar_Geo::box( 51.35, 12.37, 150 );
$g    = pack( 'v*', 0, 0, 0, 0, 100, 0, 0, 0, 0 );
$png  = NAWS_Radar_Paint::frame( $bx, [ 555, 715, 557, 717 ], $g );
check( 'Signatur',                 substr( $png, 0, 8 ), "\x89PNG\r\n\x1a\n" );
check( 'Groesse 1024 x 1024',      [ unpack( 'N', $png, 16 )[1], unpack( 'N', $png, 20 )[1] ], [ 1024, 1024 ] );
check( 'Mitte = level(100)',       png_index_at( $png, 512, 512 ), NAWS_Radar_Paint::level( 100 ) );
check( 'Mitte ist nicht 0',        NAWS_Radar_Paint::level( 100 ) > 0, true );
check( 'Ecke oben links = 0',      png_index_at( $png, 0, 0 ), 0 );
check( 'Ecke unten rechts = 0',    png_index_at( $png, 1023, 1023 ), 0 );

echo "\nframe(): Rand des Gitters\n" . str_repeat( '-', 74 ) . "\n";
// Kasten 600 km an der Nordgrenze des Gitters (lat 55.0, lon 8.4); Bright Sky schneidet
// die Auswahl am Gitterrand ab: bbox [0, 0, 614, 897]
$warn = 0;
set_error_handler( function () use ( &$warn ) { $warn++; return true; } );
$bx   = NAWS_Radar_Geo::box( 55.0, 8.4, 600 );
$png  = NAWS_Radar_Paint::frame( $bx, [ 0, 0, 614, 897 ], grid_of( 615, 898, 50 ) );
restore_error_handler();
check( 'keine Warnung',                       $warn, 0 );
check( 'Mitte (im Gitter) hat Farbe',         png_index_at( $png, 512, 512 ), NAWS_Radar_Paint::level( 50 ) );
check( 'oben (nordlich des Gitters) = 0',     png_index_at( $png, 512, 5 ), 0 );
// Stichproben gegen eine unabhaengige Rechnung: Pixel -> lat/lon -> cell() -> Gitter
$R = NAWS_Radar_Geo::EARTH;
$agree = 0; $beyond = 0; $total = 0;
foreach ( [ 20, 200, 512, 800, 1000 ] as $sy ) {
    foreach ( [ 20, 300, 512, 700, 1000 ] as $sx ) {
        $mx = $bx[0] + ( $sx + 0.5 ) * ( $bx[2] - $bx[0] ) / 1024;
        $my = $bx[3] - ( $sy + 0.5 ) * ( $bx[3] - $bx[1] ) / 1024;
        [ $row, $col ] = NAWS_Radar_Paint::cell( rad2deg( atan( sinh( $my / $R ) ) ), rad2deg( $mx / $R ) );
        $in   = $row >= 0 && $row <= 614 && $col >= 0 && $col <= 897;
        $beyond += $in ? 0 : 1;
        $total++;
        $agree += ( png_index_at( $png, $sx, $sy ) === ( $in ? NAWS_Radar_Paint::level( 50 ) : 0 ) ) ? 1 : 0;
    }
}
check( 'Stichproben stimmen mit cell() ueberein', $agree, $total );
check( 'Stichproben enthalten Pixel innerhalb und ausserhalb', $beyond > 0 && $beyond < $total, true );
// kuerzere Zeichenkette als bbox verspricht: kein Fehler, fehlende Zellen durchsichtig
$warn = 0;
set_error_handler( function () use ( &$warn ) { $warn++; return true; } );
$png2 = NAWS_Radar_Paint::frame( $bx, [ 0, 0, 614, 897 ], '' );
restore_error_handler();
check( 'leeres Gitter: keine Warnung, alles 0', [ $warn, png_index_at( $png2, 512, 512 ) ], [ 0, 0 ] );

echo "\n" . str_repeat( '-', 74 ) . "\n";
printf( "%d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
