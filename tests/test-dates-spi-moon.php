<?php
/**
 * SPI only for a current month, the moonrise threshold, and calendar dates
 * that must not move in zones east of UTC+12.
 *
 *   php tests/test-dates-spi-moon.php
 *
 * @package NAWS
 */
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
date_default_timezone_set( 'UTC' );
$GLOBALS['tz']    = 'Europe/Berlin';
$GLOBALS['today'] = '2026-08-19';
$GLOBALS['rows']  = [];

function get_option( $k, $d = false ) { return $k === 'date_format' ? 'd.m.Y' : $d; }
function wp_timezone() { return new DateTimeZone( $GLOBALS['tz'] ); }
function wp_date( $f, $ts = null, $zone = null ) {
    $d = new DateTime( $ts === null ? $GLOBALS['today'] . ' 12:00' : '@' . $ts, $zone ?? wp_timezone() );
    $d->setTimezone( $zone ?? wp_timezone() );
    return $d->format( $f );
}
function sanitize_text_field( $s ) { return trim( (string) $s ); }
require_once __DIR__ . '/i18n-stubs.php';

class NAWS_Database {
    public static function get_modules( $a = false ) { return [ [ 'module_id' => 'base', 'station_id' => 'base', 'module_type' => 'NAMain' ] ]; }
    public static function get_daily_summaries( $args ) { return $GLOBALS['rows']; }
}
foreach ( [ 'astro', 'climate', 'calc' ] as $c ) {
    require_once dirname( __DIR__ ) . "/includes/class-naws-{$c}.php";
}

$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

// ── SPI ─────────────────────────────────────────────────────────────────
for ( $d = new DateTime( '2023-01-01' ); $d->format( 'Y-m-d' ) <= '2026-05-31'; $d->modify( '+1 day' ) ) {
    $GLOBALS['rows'][] = [ 'day_date' => $d->format( 'Y-m-d' ), 'rain_sum' => 1.0 + ( (int) $d->format( 'n' ) * 7 % 5 ) + (int) $d->format( 'Y' ) % 3 ];
}
foreach ( [
    '2026-06-01' => true,   // May is the previous month
    '2026-06-30' => true,
    '2026-07-01' => true,   // one day of grace: June's last day may not be in yet
    '2026-07-02' => false,  // June is missing
    '2026-08-19' => false,
] as $today => $current ) {
    $GLOBALS['today'] = $today;
    check( "SPI on $today, newest month May", NAWS_Calc::raw( 'spi', [] ) !== null, $current );
}

// ── Grassland start date ────────────────────────────────────────────────
$GLOBALS['rows'] = [];
for ( $i = 1; $i <= 31; $i++ ) {
    $GLOBALS['rows'][] = [ 'day_date' => sprintf( '2026-03-%02d', $i ), 'temp_min' => 8.0, 'temp_max' => 14.0, 'temp_avg' => 11.0 ];
}
$GLOBALS['today'] = '2026-04-10';
foreach ( [ 'Pacific/Auckland', 'Pacific/Kiritimati', 'Pacific/Pago_Pago', 'America/Los_Angeles', 'Europe/Berlin' ] as $tz ) {
    $GLOBALS['tz'] = $tz;
    check( "grassland start in $tz", NAWS_Calc::raw( 'glts_start', [] ), '19.03.2026' );
}
$dir = dirname( __DIR__ ) . '/templates/';
foreach ( [ 'records.php' => '/\$naws_rec_day = .*;$/m', 'month-review.php' => '/\$naws_mr_day\s+= .*;$/m' ] as $file => $re ) {
    preg_match( $re, file_get_contents( $dir . $file ), $m );
    $date_fmt = 'd.m.Y';
    if ( ! function_exists( 'naws_label' ) || $file === 'month-review.php' ) {
        $date_fmt = 'd.m.Y';
    }
    eval( $m[0] );
    $fn = $file === 'records.php' ? $naws_rec_day : $naws_mr_day;
    foreach ( [ 'Pacific/Auckland', 'Pacific/Kiritimati', 'America/Los_Angeles', 'Europe/Berlin' ] as $tz ) {
        $GLOBALS['tz'] = $tz;
        check( "$file in $tz shows the day itself", str_contains( $fn( '2026-01-15' ), '15' ), true );
    }
}

// ── Moonrise and moonset ────────────────────────────────────────────────
// An independent, longer series (Meeus ch. 47) and the topocentric form of
// the definition: the upper limb on the horizon, 34' of refraction.
function limb( float $jd, float $lat, float $lng ): float {
    $T = ( $jd - 2451545.0 ) / 36525.0;
    $r = fn( $x ) => deg2rad( fmod( $x, 360 ) );
    $L = 218.3164477 + 481267.88123421 * $T;
    $D = $r( 297.8501921 + 445267.1114034 * $T );
    $M = $r( 357.5291092 + 35999.0502909 * $T );
    $m = $r( 134.9633964 + 477198.8675055 * $T );
    $F = $r( 93.2720950 + 483202.0175233 * $T );
    $lon = $r( fmod( $L, 360 ) + 6.288774 * sin( $m ) + 1.274027 * sin( 2 * $D - $m ) + 0.658314 * sin( 2 * $D )
        + 0.213618 * sin( 2 * $m ) - 0.185116 * sin( $M ) - 0.114332 * sin( 2 * $F ) + 0.058793 * sin( 2 * $D - 2 * $m )
        + 0.057066 * sin( 2 * $D - $M - $m ) + 0.053322 * sin( 2 * $D + $m ) + 0.045758 * sin( 2 * $D - $M ) - 0.040923 * sin( $M - $m ) );
    $bet = deg2rad( 5.128122 * sin( $F ) + 0.280602 * sin( $m + $F ) + 0.277693 * sin( $m - $F ) + 0.173237 * sin( 2 * $D - $F ) );
    $par = 0.950724 + 0.051818 * cos( $m ) + 0.009531 * cos( 2 * $D - $m ) + 0.007843 * cos( 2 * $D ) + 0.002824 * cos( 2 * $m );
    $e   = deg2rad( 23.4393 );
    $ra  = atan2( sin( $lon ) * cos( $e ) - tan( $bet ) * sin( $e ), cos( $lon ) );
    $dec = asin( sin( $bet ) * cos( $e ) + cos( $bet ) * sin( $e ) * sin( $lon ) );
    $H   = $r( 280.46061837 + 360.98564736629 * ( $jd - 2451545.0 ) + $lng ) - $ra;
    $h   = rad2deg( asin( sin( deg2rad( $lat ) ) * sin( $dec ) + cos( deg2rad( $lat ) ) * cos( $dec ) * cos( $H ) ) );
    $topo = $h - $par * cos( deg2rad( $h ) );
    return $topo + 0.5667 + 0.2725 * $par; // zero at rise and set
}
function independent( int $midnight, float $lat, float $lng, bool $rising ): ?float {
    for ( $i = 0; $i < 1440; $i++ ) {
        $a = limb( 2440587.5 + ( $midnight + $i * 60 ) / 86400, $lat, $lng );
        $b = limb( 2440587.5 + ( $midnight + ( $i + 1 ) * 60 ) / 86400, $lat, $lng );
        if ( $rising ? ( $a < 0 && $b >= 0 ) : ( $a >= 0 && $b < 0 ) ) {
            return $i + $a / ( $a - $b );
        }
    }
    return null;
}
$GLOBALS['tz'] = 'Europe/Berlin';
$diffs = [];
for ( $day = 1; $day <= 28; $day += 2 ) {
    $mid = ( new DateTime( sprintf( '2026-11-%02d 00:00', $day ), wp_timezone() ) )->getTimestamp();
    $got = NAWS_Astro::moon_rise_set( 51.34, 12.37, $mid + 43200 );
    foreach ( [ 'rise' => true, 'set' => false ] as $k => $rising ) {
        $want = independent( $mid, 51.34, 12.37, $rising );
        if ( $want !== null && preg_match( '/^(\d\d):(\d\d)$/', $got[ $k ], $m ) ) {
            $diffs[] = abs( $m[1] * 60 + $m[2] + 0.5 - $want );
        }
    }
}
check( 'enough moon events compared', count( $diffs ) > 20, true );
if ( getenv( 'NAWS_VERBOSE' ) ) printf( "moon: mean %.2f max %.2f n %d\n", array_sum( $diffs ) / count( $diffs ), max( $diffs ), count( $diffs ) );
check( 'mean distance under 1.2 minutes', array_sum( $diffs ) / count( $diffs ) < 1.2, true );

printf( "%d bestanden, %d fehlgeschlagen\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
