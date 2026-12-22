<?php
/**
 * Forecast caches on the page render path.
 *
 *   - What fails is remembered briefly: an unknown city, an unreadable
 *     current-conditions answer and an unknown symbol used to cost a remote
 *     request on every page view.
 *   - A forecast still in the cache after midnight drops yesterday.
 *
 *   php tests/test-forecast-negative-cache.php
 *
 * @package NAWS
 */
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'NAWS_VERSION', 'test' );

// ── WordPress-Stubs ─────────────────────────────────────────────────────
$GLOBALS['opts']       = [];
$GLOBALS['transients'] = [];   // key => [ value, ttl ]
$GLOBALS['http']       = [];   // Warteschlange der Antworten
$GLOBALS['calls']      = [];   // URLs, die hinausgingen
$GLOBALS['logged']     = [];

function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_transient( $k ) { return isset( $GLOBALS['transients'][ $k ] ) ? $GLOBALS['transients'][ $k ][0] : false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['transients'][ $k ] = [ $v, $ttl ]; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function home_url( $p = '' ) { return 'https://example.org' . $p; }
function wp_timezone_string() { return 'UTC'; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_date( $fmt, $ts = null ) { return gmdate( $fmt, $ts ?? time() ); }
function determine_locale() { return 'de_DE'; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_Error {
    private $m;
    public function __construct( $c = '', $m = '' ) { $this->m = $m; }
    public function get_error_message() { return $this->m; }
}
function wp_remote_get( $url, $args = [] ) {
    $GLOBALS['calls'][] = $url;
    return array_shift( $GLOBALS['http'] ) ?? new WP_Error( 'none', 'no response queued' );
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? $r['code'] : ''; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? $r['body'] : ''; }
function wp_remote_retrieve_header( $r, $h ) { return is_array( $r ) ? ( $r['headers'][ strtolower( $h ) ] ?? '' ) : ''; }
require_once __DIR__ . '/i18n-stubs.php';

class NAWS_Logger {
    public static function error( $ctx, $msg, $data = [] ) { $GLOBALS['logged'][] = $msg; }
    public static function warning( $ctx, $msg, $data = [] ) { $GLOBALS['logged'][] = $msg; }
}
class NAWS_Database {
    public static function get_modules( $x = true ) { return [ [ 'latitude' => 51.34, 'longitude' => 12.37 ] ]; }
}

require_once dirname( __DIR__ ) . '/includes/class-naws-forecast.php';

$passed = 0; $failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
function resp( int $code, string $body ): array { return [ 'code' => $code, 'body' => $body ]; }
function world( array $settings ): void {
    $GLOBALS['opts']       = [ 'naws_settings' => $settings ];
    $GLOBALS['transients'] = [];
    $GLOBALS['http']       = [];
    $GLOBALS['calls']      = [];
}

// ── Unknown city ────────────────────────────────────────────────────────
world( [ 'forecast_location' => 'manual', 'forecast_city' => 'Xyzzy' ] );
$GLOBALS['http'][] = resp( 200, '{"generationtime_ms":0.1}' );
$first = NAWS_Forecast::resolve_location();
$again = NAWS_Forecast::resolve_location();
check( 'unknown city: one request', count( $GLOBALS['calls'] ), 1 );
check( 'unknown city: same message twice', $again, $first );
check( 'unknown city: remembered briefly', $GLOBALS['transients'][ NAWS_Forecast::CACHE_KEY_GEO ][1] ?? null, 15 * 60 );
$GLOBALS['opts']['naws_settings']['forecast_city'] = 'Leipzig';
$GLOBALS['http'][] = resp( 200, '{"results":[{"latitude":51.3,"longitude":12.4,"name":"Leipzig"}]}' );
check( 'corrected city is looked up at once', NAWS_Forecast::resolve_location()['lat'] ?? null, 51.3 );

// ── Current conditions that cannot be read ──────────────────────────────
$om_current = '{"current":{"weather_code":3}}';
foreach ( [
    'open_meteo, no weather_code' => [ 'open_meteo', '{"current":{}}' ],
    'open_meteo, not JSON'        => [ 'open_meteo', '<html>' ],
    'yr_no, unknown symbol'       => [ 'yr_no', json_encode( [ 'properties' => [ 'timeseries' => [ [
        'time' => gmdate( 'Y-m-d\TH:i:s\Z', time() ),
        'data' => [ 'next_1_hours' => [ 'summary' => [ 'symbol_code' => 'volcano' ] ] ],
    ] ] ] ] ) ],
] as $name => [ $provider, $body ] ) {
    world( [ 'forecast_provider' => $provider ] );
    $GLOBALS['http'][] = resp( 200, $body );
    NAWS_Forecast::get_current_conditions();
    $c = NAWS_Forecast::get_current_conditions();
    check( "$name: one request", count( $GLOBALS['calls'] ), 1 );
    check( "$name: no code", $c['wmo'], null );
    check( "$name: forecast is not paused by it", get_transient( NAWS_Forecast::BACKOFF_KEY . '_' . $provider ), false );
    NAWS_Forecast::flush_cache();
    NAWS_Forecast::get_current_conditions();
    check( "$name: a settings change asks again", count( $GLOBALS['calls'] ), 2 );
}

// ── Cache from before midnight ──────────────────────────────────────────
function day( int $offset ): array { return [ 'date' => gmdate( 'Y-m-d', time() + $offset * DAY_IN_SECONDS ), 'weathercode' => 3 ]; }
world( [] );
set_transient( NAWS_Forecast::CACHE_KEY . '_open_meteo', [ 'days' => [ day( -1 ), day( 0 ), day( 1 ), day( 2 ) ], 'fetched_at' => time() ], 100 );
$f = NAWS_Forecast::get_forecast( 3 );
check( 'yesterday is gone', array_column( $f['days'], 'date' ), [ day( 0 )['date'], day( 1 )['date'], day( 2 )['date'] ] );
check( 'no request needed', count( $GLOBALS['calls'] ), 0 );
check( 'not marked stale', isset( $f['stale'] ), false );
world( [] );
set_transient( NAWS_Forecast::CACHE_KEY . '_open_meteo', [ 'days' => [ day( -1 ) ], 'fetched_at' => time() ], 100 );
$f = NAWS_Forecast::get_forecast( 3 );
check( 'only past days left: ask again', count( $GLOBALS['calls'] ), 1 );
check( 'and never an empty forecast', isset( $f['error'] ) || ! empty( $f['days'] ), true );

// ── A 200 answer without a single usable day ────────────────────────────
function resp_days( int $n ): string {
    $time = [];
    for ( $i = 0; $i < $n; $i++ ) $time[] = gmdate( 'Y-m-d', time() + $i * DAY_IN_SECONDS );
    return json_encode( [ 'daily' => [ 'time' => $time ] ] );
}
foreach ( [
    'open_meteo {}'              => [ 'open_meteo', '{}' ],
    'open_meteo empty days'      => [ 'open_meteo', resp_days( 0 ) ],
    'yr_no empty timeseries'     => [ 'yr_no', '{"properties":{"timeseries":[]}}' ],
] as $name => [ $provider, $body ] ) {
    $key  = NAWS_Forecast::CACHE_KEY . '_' . $provider;
    $good = [ 'provider' => $provider, 'data' => [ 'days' => [ day( 0 ) ], 'fetched_at' => time() ] ];
    world( [ 'forecast_provider' => $provider ] );
    $GLOBALS['opts'][ NAWS_Forecast::OPT_LAST_FORECAST ] = $good;
    $GLOBALS['http'][] = resp( 200, $body );
    $f = NAWS_Forecast::get_forecast( 3 );
    NAWS_Forecast::get_forecast( 3 );
    check( "$name: last good forecast served", [ array_column( $f['days'] ?? [], 'date' ), $f['stale'] ?? null ], [ [ day( 0 )['date'] ], true ] );
    check( "$name: it is not replaced", $GLOBALS['opts'][ NAWS_Forecast::OPT_LAST_FORECAST ], $good );
    check( "$name: nothing cached", get_transient( $key ), false );
    check( "$name: one request", count( $GLOBALS['calls'] ), 1 );
    world( [ 'forecast_provider' => $provider ] );
    $GLOBALS['http'][] = resp( 200, $body );
    check( "$name: without one, the usual error", isset( NAWS_Forecast::get_forecast( 3 )['error'] ), true );

    world( [ 'forecast_provider' => $provider ] );
    $GLOBALS['http'][] = resp( 200, $body );
    NAWS_Forecast::get_current_conditions();
    NAWS_Forecast::get_current_conditions();
    check( "$name, current: one request", count( $GLOBALS['calls'] ), 1 );
    check( "$name, current: nothing stored", $GLOBALS['opts'][ NAWS_Forecast::OPT_LAST_WMO ] ?? null, null );
}

printf( "%d bestanden, %d fehlgeschlagen\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
