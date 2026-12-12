<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Paints a Bright Sky radar grid (DWD RADOLAN, 1 km cells) onto the
 * SIZE x SIZE pixel space of the rain radar as an indexed PNG, without
 * GD or Imagick. Nearest neighbour, no smoothing.
 *
 * Memory: no array ever holds one entry per pixel or per grid cell. Each
 * output row is built as a string, grid values are read straight out of
 * the packed string.
 *
 * @package NAWS
 * @since   2.4.0
 */
class NAWS_Radar_Paint {

    // RADOLAN polar stereographic grid: +proj=stere +lat_0=90 +lat_ts=60 +lon_0=10 on the WGS84-like ellipsoid.
    const A        = 6378137.0;
    const B        = 6356752.3142451802;
    const LAT_TS   = 60.0;
    const LON_0    = 10.0;
    const X_0      = 543196.83521776402;
    const Y_0      = 3622588.8619310018;

    /**
     * Colour of each level, DWD legend. Index 0 is transparent (no rain,
     * outside the grid); the rest is opaque.
     */
    const PALETTE = [
        [ 0, 0, 0 ],
        [ 0x33, 0xFF, 0xFF ],
        [ 0x1A, 0xCC, 0x9A ],
        [ 0x01, 0x99, 0x34 ],
        [ 0x4D, 0xB3, 0x1B ],
        [ 0x99, 0xCC, 0x01 ],
        [ 0xCC, 0xE6, 0x01 ],
        [ 0xFF, 0xFF, 0x01 ],
        [ 0xFF, 0xC4, 0x01 ],
        [ 0xFF, 0x89, 0x01 ],
        [ 0xFF, 0x45, 0x01 ],
        [ 0xFE, 0x00, 0x00 ],
        [ 0xE5, 0x00, 0x4C ],
        [ 0xCC, 0x00, 0x98 ],
        [ 0x66, 0x00, 0xCB ],
        [ 0x00, 0x00, 0xFE ],
    ];

    /**
     * Lower bounds of levels 1 to 15 in 0.01 mm / 5 min, the unit of the
     * grid values (DWD legend "ab mm/5 min" x 100: 0.008, 0.017, 0.033 ...).
     */
    const STEPS = [ 0.8, 1.7, 3.3, 8.3, 16.7, 25.0, 41.7, 62.5, 83.3, 125.0, 250.0, 375.0, 625.0, 833.3, 1250.0 ];

    /**
     * Position in grid metres (x east, y north) of a point.
     *
     * @return float[] [ x, y ]
     */
    public static function xy( float $lat, float $lon ): array {
        $rho = self::rho( deg2rad( $lat ) );
        $dl  = deg2rad( $lon - self::LON_0 );
        return [ self::X_0 + $rho * sin( $dl ), self::Y_0 - $rho * cos( $dl ) ];
    }

    /**
     * Grid cell of a point.
     *
     * @return int[] [ row, col ] counted from the top left of the full 1200 x 1100 grid.
     */
    public static function cell( float $lat, float $lon ): array {
        [ $x, $y ] = self::xy( $lat, $lon );
        return [ (int) floor( ( 500 - $y ) / 1000 ), (int) floor( ( $x + 500 ) / 1000 ) ];
    }

    /** Palette index (0 to 15) of a grid value in 0.01 mm / 5 min. */
    public static function level( int $v ): int {
        $n = 0;
        foreach ( self::STEPS as $step ) {
            if ( $v < $step ) {
                break;
            }
            ++$n;
        }
        return $n;
    }

    /**
     * One map image.
     *
     * @param array  $box  [ minx, miny, maxx, maxy ] in Web Mercator metres, from NAWS_Radar_Geo::box().
     * @param array  $bbox Bright Sky [ top, left, bottom, right ], grid rows and columns, inclusive.
     * @param string $grid Unpacked uint16 little-endian values, row by row from the top left of the bbox.
     * @return string PNG bytes, SIZE x SIZE.
     */
    public static function frame( array $box, array $bbox, string $grid ): string {
        $size = NAWS_Radar_Geo::SIZE;
        [ $top, $left, $bottom, $right ] = array_map( 'intval', $bbox );
        $rows  = $bottom - $top + 1;
        $cols  = $right - $left + 1;
        $len   = strlen( $grid );
        $r_e   = NAWS_Radar_Geo::EARTH;
        $step  = ( $box[2] - $box[0] ) / $size;
        $stepy = ( $box[3] - $box[1] ) / $size;

        // per column: longitude difference to the grid meridian, as sine and cosine
        $sin = [];
        $cos = [];
        for ( $px = 0; $px < $size; $px++ ) {
            $lon_deg    = rad2deg( ( $box[0] + ( $px + 0.5 ) * $step ) / $r_e );
            $dl         = deg2rad( $lon_deg - self::LON_0 );
            $sin[ $px ] = sin( $dl );
            $cos[ $px ] = cos( $dl );
        }

        $chr = [];
        for ( $i = 0; $i < 16; $i++ ) {
            $chr[ $i ] = chr( $i );
        }
        $out = '';
        for ( $py = 0; $py < $size; $py++ ) {
            $lat = atan( sinh( ( $box[3] - ( $py + 0.5 ) * $stepy ) / $r_e ) );
            $rho = self::rho( $lat );
            $row = "\0";
            for ( $px = 0; $px < $size; $px++ ) {
                $x   = self::X_0 + $rho * $sin[ $px ];
                $y   = self::Y_0 - $rho * $cos[ $px ];
                $r   = (int) floor( ( 500 - $y ) / 1000 ) - $top;
                $c   = (int) floor( ( $x + 500 ) / 1000 ) - $left;
                $lvl = 0;
                if ( $r >= 0 && $r < $rows && $c >= 0 && $c < $cols ) {
                    $o = ( $r * $cols + $c ) * 2;
                    if ( $o + 1 < $len ) {
                        $v = ord( $grid[ $o ] ) | ( ord( $grid[ $o + 1 ] ) << 8 );
                        if ( $v > 0 ) {
                            $lvl = self::level( $v );
                        }
                    }
                }
                $row .= $chr[ $lvl ];
            }
            $out .= $row;
        }
        return self::png( $size, $size, $out );
    }

    /**
     * Indexed PNG (colour type 3, 8 bit) with the palette and tRNS.
     *
     * @param string $rows Every row led by its filter byte (0).
     */
    public static function png( int $w, int $h, string $rows ): string {
        $plte = '';
        $trns = '';
        foreach ( self::PALETTE as $i => $rgb ) {
            $plte .= chr( $rgb[0] ) . chr( $rgb[1] ) . chr( $rgb[2] );
            $trns .= 0 === $i ? "\0" : "\xFF";
        }
        return "\x89PNG\r\n\x1a\n"
            . self::chunk( 'IHDR', pack( 'NNCCCCC', $w, $h, 8, 3, 0, 0, 0 ) )
            . self::chunk( 'PLTE', $plte )
            . self::chunk( 'tRNS', $trns )
            . self::chunk( 'IDAT', gzcompress( $rows, 6 ) )
            . self::chunk( 'IEND', '' );
    }

    private static function chunk( string $type, string $data ): string {
        return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
    }

    /** Distance from the pole of the projection, in metres, for a latitude in radians. */
    private static function rho( float $phi ): float {
        $e  = sqrt( 1 - ( self::B * self::B ) / ( self::A * self::A ) );
        $ts = deg2rad( self::LAT_TS );
        $m  = cos( $ts ) / sqrt( 1 - $e * $e * sin( $ts ) ** 2 );
        return self::A * $m * self::t( $phi, $e ) / self::t( $ts, $e );
    }

    private static function t( float $phi, float $e ): float {
        $s = $e * sin( $phi );
        return tan( M_PI / 4 - $phi / 2 ) / ( ( ( 1 - $s ) / ( 1 + $s ) ) ** ( $e / 2 ) );
    }
}
