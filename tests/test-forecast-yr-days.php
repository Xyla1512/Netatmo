<?php
/**
 * Yr.no: symbols, days in the site's time zone, mean wind direction, and a
 * description for every weather code the plugin can produce.
 *
 *   php tests/test-forecast-yr-days.php
 *
 * @package NAWS
 */
define( 'ABSPATH', __DIR__ );
define( 'NAWS_VERSION', 'test' );
$GLOBALS['tz'] = 'UTC';
function get_option( $k, $d = false ) { return $d; }
function wp_timezone() { return new DateTimeZone( $GLOBALS['tz'] ); }
require_once __DIR__ . '/i18n-stubs.php';
require_once dirname( __DIR__ ) . '/includes/class-naws-forecast.php';
require_once dirname( __DIR__ ) . '/includes/class-naws-weather-state.php';

$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
function call( string $method, ...$args ) {
    $m = new ReflectionMethod( 'NAWS_Forecast', $method );
    $m->setAccessible( true );
    return $m->invoke( null, ...$args );
}

// ── Symbols ─────────────────────────────────────────────────────────────
foreach ( [ 'lightssleetshowersandthunder', 'lightsleetshowersandthunder', 'sleetshowersandthunder',
    'heavysleetshowersandthunder', 'lightssnowshowersandthunder', 'lightsnowshowersandthunder',
    'snowshowersandthunder', 'heavysnowshowersandthunder', 'lightssleetandthunder', 'lightssnowandthunder' ] as $sym ) {
    check( "forecast $sym", call( 'yr_symbol_to_wmo', $sym . '_day' ), 95 );
    check( "current $sym", call( 'yr_symbol_to_wmo_strict', $sym . '_night' ), 95 );
}
check( 'unknown stays unknown for the icon', call( 'yr_symbol_to_wmo_strict', 'volcano' ), null );

// ── Every code has a description ────────────────────────────────────────
$src = file_get_contents( dirname( __DIR__ ) . '/includes/class-naws-forecast.php' );
preg_match( '/function yr_symbol_to_wmo\(.*?\$map\s*=\s*\[(.*?)\];/s', $src, $m );
preg_match_all( "/=>\s*(\d+)/", $m[1], $yr );
check( 'the Yr map was found', count( $yr[1] ) > 30, true );
$codes = array_merge(
    array_map( 'intval', $yr[1] ),
    NAWS_Weather_State::WMO_SNOW, NAWS_Weather_State::WMO_RAIN, NAWS_Weather_State::WMO_RAIN_HEAVY,
    NAWS_Weather_State::WMO_SLEET, NAWS_Weather_State::WMO_FOG, [ 0, 1, 2, 3, 95, 96, 99 ]
);
foreach ( array_unique( $codes ) as $code ) {
    check( "description for $code", NAWS_Forecast::wmo_description( $code )['label'] !== 'Unknown', true );
}
check( 'sleet uses the icon wording', NAWS_Forecast::wmo_description( 68 )['label'], naws_label( 'wx_state_sleet' ) );

// ── Days in the site's zone ─────────────────────────────────────────────
function entry( int $ts, float $mm, string $symbol, int $hours = 1, float $dir = 200.0 ): array {
    return [ 'time' => gmdate( 'Y-m-d\TH:i:s\Z', $ts ), 'data' => [
        'instant' => [ 'details' => [ 'air_temperature' => 5.0, 'wind_speed' => 3.0, 'wind_from_direction' => $dir ] ],
        "next_{$hours}_hours" => [ 'summary' => [ 'symbol_code' => $symbol ], 'details' => [ 'precipitation_amount' => $mm ] ],
    ] ];
}
function days( array $series ): array {
    $out = call( 'normalise_yr', [ 'properties' => [ 'timeseries' => $series ] ], [ 'lat' => 0, 'lon' => 0 ] );
    return array_column( $out['days'], null, 'date' );
}
foreach ( [ 'UTC', 'Pacific/Auckland', 'America/Los_Angeles', 'Europe/Berlin', 'Asia/Kolkata' ] as $tz ) {
    $GLOBALS['tz'] = $tz;
    $zone = new DateTimeZone( $tz );
    // Around both DST switches of 2026: 72 hourly entries, then six-hourly.
    foreach ( [ '2026-03-28', '2026-04-04', '2026-10-24', '2026-10-31' ] as $from ) {
        $start  = ( new DateTime( "$from 00:00", $zone ) )->getTimestamp();
        $start -= $start % 3600;
        $series = [];
        $want   = [];
        for ( $i = 0; $i < 72; $i++ ) {
            $ts    = $start + $i * 3600;
            $local = ( new DateTime( '@' . $ts ) )->setTimezone( $zone );
            $date  = $local->format( 'Y-m-d' );
            $want[ $date ] = ( $want[ $date ] ?? 0 ) + 0.5;
            $series[] = entry( $ts, 0.5, in_array( $local->format( 'G' ), [ '11', '12' ], true ) ? 'snow' : 'rain' );
        }
        for ( $i = 0; $i < 6; $i++ ) {
            $ts   = $start + 72 * 3600 + $i * 6 * 3600;
            $date = ( new DateTime( '@' . $ts ) )->setTimezone( $zone )->format( 'Y-m-d' );
            $want[ $date ] = ( $want[ $date ] ?? 0 ) + 2.0;
            $series[] = entry( $ts, 2.0, 'rain', 6 );
        }
        $got = days( $series );
        foreach ( array_slice( $want, 0, 7, true ) as $date => $mm ) {
            check( "$tz $date rain", $got[ $date ]['precip_sum'] ?? null, round( $mm, 1 ) );
        }
        check( "$tz $from: nothing lost or doubled", round( array_sum( array_column( $got, 'precip_sum' ) ), 1 ), 48.0 );
        check( "$tz $from: symbol of local noon", $got[ $from ]['weathercode'], 73 );
    }
}
// Six-hourly only: no entry on local noon, the nearest one decides.
$GLOBALS['tz'] = 'Pacific/Auckland'; // UTC+12 in July
$series = [];
// 00, 06, 12, 18 UTC are 12, 18, 00, 06 local; shift by one hour to miss noon.
foreach ( [ '2026-07-09 18:00' => 'fog', '2026-07-09 23:00' => 'snow', '2026-07-10 05:00' => 'rain' ] as $utc => $sym ) {
    $series[] = entry( strtotime( "$utc UTC" ), 0.0, $sym, 6 );
}
check( 'nearest to noon (11:00 beats 06:00 and 17:00)', days( $series )['2026-07-10']['weathercode'], 73 );

// ── Wind direction ──────────────────────────────────────────────────────
$GLOBALS['tz'] = 'UTC';
$t = strtotime( '2026-07-10 00:00 UTC' );
foreach ( [ [ [ 350, 10 ], 0 ], [ [ 340, 0 ], 350 ], [ [ 90, 180 ], 135 ], [ [ 359.8, 359.8 ], 0 ] ] as [ $dirs, $want ] ) {
    $got = days( [ entry( $t, 0, 'rain', 1, $dirs[0] ), entry( $t + 3600, 0, 'rain', 1, $dirs[1] ) ] );
    check( 'mean of ' . implode( ' and ', $dirs ), $got['2026-07-10']['wind_dir'], $want );
}

printf( "%d bestanden, %d fehlgeschlagen\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
