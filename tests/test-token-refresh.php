<?php
/**
 * Tests: nur ein Prozess erneuert das Netatmo-Token, und die Diagnose
 * enthaelt keine Token.
 *
 * Cron, Import, Knopf und Watchdog koennen gleichzeitig mit demselben
 * Refresh-Token anfragen. Tauscht Netatmo es dabei aus, bekommt der zweite
 * invalid_grant - und loeschte frueher die frischen Token des ersten.
 *
 * Der zweite Prozess wird hier nachgestellt, indem er waehrend einer
 * HTTP-Anfrage oder einer Wartesekunde direkt in die "Datenbank" schreibt. Der
 * Options-Cache des Prozesses bleibt dabei absichtlich alt.
 *
 *   php tests/test-token-refresh.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'NAWS_VERSION', '2.3.2' );
define( 'DB_NAME', 'naws_test' );
define( 'MINUTE_IN_SECONDS', 60 );

// ── WordPress-Stubs: Datenbank und Cache getrennt ────────────────────────
$GLOBALS['cache'] = [];

function get_option( $k, $d = false ) {
    if ( ! array_key_exists( $k, $GLOBALS['cache'] ) ) {
        $GLOBALS['cache'][ $k ] = $GLOBALS['wpdb']->rows[ $k ] ?? null;
    }
    return $GLOBALS['cache'][ $k ] ?? $d;
}
/** Wie im Kern: Der Cache entscheidet zwischen Anlegen und UPDATE, und ein
 *  UPDATE ohne getroffene oder geaenderte Zeile meldet false. */
function update_option( $k, $v, $a = null ) {
    $old  = get_option( $k );
    $rows = &$GLOBALS['wpdb']->rows;
    if ( $v === $old || in_array( $k, $GLOBALS['wpdb']->refuse, true ) ) {
        return false;
    }
    if ( false !== $old && ( ! isset( $rows[ $k ] ) || $rows[ $k ] === $v ) ) {
        return false;
    }
    $rows[ $k ]             = $v;
    $GLOBALS['cache'][ $k ] = $v;
    return true;
}
function delete_option( $k ) {
    unset( $GLOBALS['wpdb']->rows[ $k ] );
    $GLOBALS['cache'][ $k ] = null;
    return true;
}
function wp_cache_delete( $k, $g = '' ) {
    if ( 'alloptions' === $k ) {
        $GLOBALS['cache'] = [];
    }
    unset( $GLOBALS['cache'][ $k ] );
    return true;
}
function __( $t, $d = '' ) { return $t; }
function add_query_arg( $a, $u ) { return $u . '?' . http_build_query( $a ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_remote_post( $url, $args ) { return naws_http( $url, $args ); }
function wp_remote_get( $url, $args ) { return naws_http( $url, $args ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_remote_retrieve_header( $r, $h ) { return ''; }
class WP_Error {
    private $c; private $m; private $d;
    public function __construct( $c = '', $m = '', $d = null ) { $this->c = $c; $this->m = $m; $this->d = $d; }
    public function get_error_code() { return $this->c; }
    public function get_error_message() { return $this->m; }
    public function get_error_data() { return $this->d; }
}
class NAWS_Call_Counter { public static function record() {} }

/** Gerade so viel wpdb, wie Sperre und Token-Lesen brauchen. */
class Fake_WPDB {
    public $options    = 'wp_options';
    public $last_error = '';
    public $rows       = [];
    public $broken     = false;
    public $refuse     = []; // Optionen, deren Schreiben scheitert
    public function prepare( $sql, ...$args ) { return [ $sql, $args ]; }
    public function query( $q ) {
        [ $sql, $a ] = $q;
        if ( 0 === strpos( $sql, 'INSERT IGNORE' ) ) {
            if ( isset( $this->rows[ $a[0] ] ) ) return 0;
            $this->rows[ $a[0] ] = $a[1];
            return 1;
        }
        if ( 0 === strpos( $sql, 'DELETE' ) ) {
            if ( ! isset( $this->rows[ $a[0] ] ) || $this->rows[ $a[0] ] !== $a[1] ) return 0;
            unset( $this->rows[ $a[0] ] );
            return 1;
        }
        throw new Exception( 'unerwartet: ' . $sql );
    }
    public function get_var( $q ) { return $this->rows[ $q[1][0] ] ?? null; }
    public function get_results( $q ) {
        $this->last_error = $this->broken ? 'gone away' : '';
        $out = [];
        foreach ( $this->broken ? [] : $q[1] as $name ) {
            if ( isset( $this->rows[ $name ] ) ) {
                $out[] = (object) [ 'option_name' => $name, 'option_value' => (string) $this->rows[ $name ] ];
            }
        }
        return $out;
    }
}

require_once __DIR__ . '/../includes/class-naws-crypto.php';
require_once __DIR__ . '/../includes/class-naws-api.php';
require_once __DIR__ . '/../includes/class-naws-import-job.php';

class Test_API extends NAWS_API {
    public static $pauses = 0;
    public static $on_pause = null;
    protected function pause( int $seconds ): void {
        self::$pauses++;
        if ( self::$on_pause ) ( self::$on_pause )( self::$pauses );
    }
}

$GLOBALS['http'] = [];
$GLOBALS['sent'] = [];
function naws_http( $url, $args ) {
    $GLOBALS['sent'][] = [ $url, $args ];
    $next = array_shift( $GLOBALS['http'] );
    if ( null === $next ) throw new Exception( 'unerwartete Anfrage an ' . $url );
    return $next();
}
function answer( int $code, $body ) {
    return static function () use ( $code, $body ) {
        return [ 'code' => $code, 'body' => is_string( $body ) ? $body : json_encode( $body ) ];
    };
}

/** Ein anderer Prozess schreibt Token: nur Datenbank, nicht unser Cache. */
function other_process_saves( string $access, string $refresh, int $expiry ): void {
    $r = &$GLOBALS['wpdb']->rows;
    $r['naws_access_token']  = NAWS_Crypto::encrypt( $access );
    $r['naws_refresh_token'] = NAWS_Crypto::encrypt( $refresh );
    $r['naws_token_expiry']  = $expiry;
}
function db_token( string $name ): string {
    return NAWS_Crypto::decrypt( $GLOBALS['wpdb']->rows[ $name ] ?? '' );
}
function fresh_site( int $expiry = 1 ): Test_API {
    $GLOBALS['wpdb']  = new Fake_WPDB();
    $GLOBALS['cache'] = [];
    $GLOBALS['http']  = [];
    $GLOBALS['sent']  = [];
    Test_API::$pauses   = 0;
    Test_API::$on_pause = null;
    other_process_saves( 'A1', 'R1', $expiry );
    get_option( 'naws_auth_required' );
    return new Test_API();
}
function code_of( $r ) { return is_wp_error( $r ) ? $r->get_error_code() : $r; }

$passed = 0;
$failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

const LOCK = 'naws_token_lock';
$later = time() + 10800;
$new   = [ 'access_token' => 'A2', 'refresh_token' => 'R2', 'expires_in' => 10800 ];
$dead  = [ 'error' => 'invalid_grant' ];

echo "\nToken-Erneuerung\n" . str_repeat( '-', 74 ) . "\n";

// ── Normalfall ───────────────────────────────────────────────────────────
$api = fresh_site();
$GLOBALS['http'] = [ static function () use ( $new ) {
    check( 'waehrend der Anfrage ist die Sperre gesetzt', isset( $GLOBALS['wpdb']->rows[ LOCK ] ), true );
    return answer( 200, $new )();
} ];
check( 'Erneuern gelingt', code_of( $api->refresh_access_token() ), true );
check( 'neues Refresh-Token gespeichert', db_token( 'naws_refresh_token' ), 'R2' );
check( 'Sperre danach frei', isset( $GLOBALS['wpdb']->rows[ LOCK ] ), false );

// ── invalid_grant ────────────────────────────────────────────────────────
$api = fresh_site();
$GLOBALS['http'] = [ answer( 400, $dead ) ];
check( 'widerrufenes Token: token_expired', code_of( $api->refresh_access_token() ), 'token_expired' );
check( 'widerrufen: Token geloescht', db_token( 'naws_refresh_token' ), '' );
check( 'widerrufen: Neuanmeldung verlangt', get_option( 'naws_auth_required' ), true );
check( 'widerrufen: Sperre frei', isset( $GLOBALS['wpdb']->rows[ LOCK ] ), false );

$api = fresh_site();
$GLOBALS['http'] = [ static function () use ( $dead, $later ) {
    other_process_saves( 'A2', 'R2', $later );
    return answer( 400, $dead )();
} ];
check( 'invalid_grant nach fremder Erneuerung: neues Token gilt', code_of( $api->refresh_access_token() ), true );
check( 'fremde Token bleiben', db_token( 'naws_refresh_token' ), 'R2' );
check( 'keine Neuanmeldung verlangt', get_option( 'naws_auth_required' ), false );
check( 'Ablaufzeit nicht aus altem Cache', (int) get_option( 'naws_token_expiry' ), $later );

$api = fresh_site();
$GLOBALS['http'] = [ static function () use ( $dead ) {
    $GLOBALS['wpdb']->broken = true;
    return answer( 400, $dead )();
} ];
check( 'Datenbank nicht lesbar: voruebergehend', code_of( $api->refresh_access_token() ), 'token_refresh_busy' );
check( 'Datenbank nicht lesbar: nichts geloescht', db_token( 'naws_refresh_token' ), 'R1' );

// ── Ein anderer war schneller ────────────────────────────────────────────
$api = fresh_site();
other_process_saves( 'A2', 'R2', $later );
check( 'schon erneuert: ohne Anfrage uebernommen', code_of( $api->refresh_access_token() ), true );
check( 'schon erneuert: keine Anfrage', count( $GLOBALS['sent'] ), 0 );

$api = fresh_site();
$GLOBALS['wpdb']->rows[ LOCK ] = time() . '|fremd';
Test_API::$on_pause = static function ( $n ) use ( $later ) {
    if ( 2 === $n ) {
        other_process_saves( 'A2', 'R2', $later );
        unset( $GLOBALS['wpdb']->rows[ LOCK ] );
    }
};
check( 'gesperrt: wartet und uebernimmt', code_of( $api->refresh_access_token() ), true );
check( 'gesperrt: zwei Pausen, keine Anfrage', [ Test_API::$pauses, count( $GLOBALS['sent'] ) ], [ 2, 0 ] );

$api = fresh_site();
$GLOBALS['wpdb']->rows[ LOCK ] = time() . '|fremd';
$r = $api->get_stations_data();
check( 'dauerhaft gesperrt: voruebergehender Fehler', code_of( $r ), 'token_refresh_busy' );
check( 'Wartezeit begrenzt', Test_API::$pauses, NAWS_API::TOKEN_LOCK_WAIT );
check( 'fremde Sperre bleibt', substr( $GLOBALS['wpdb']->rows[ LOCK ], -5 ), 'fremd' );
check( 'dabei nichts geloescht', db_token( 'naws_refresh_token' ), 'R1' );
check( 'keine Neuanmeldung verlangt (gesperrt)', get_option( 'naws_auth_required' ), false );

$api = fresh_site( time() + 600 );
$GLOBALS['wpdb']->rows[ LOCK ] = time() . '|fremd';
$GLOBALS['http'] = [ answer( 200, [ 'body' => [ 'devices' => [ 'x' ] ] ] ) ];
check( 'gesperrt, altes Token noch gueltig: Abruf laeuft', $api->get_stations_data(), [ 'x' ] );

// ── Abgelaufene und fremde Sperre ────────────────────────────────────────
$api = fresh_site();
$GLOBALS['wpdb']->rows[ LOCK ] = ( time() - NAWS_API::TOKEN_LOCK_TTL - 1 ) . '|tot';
$GLOBALS['http'] = [ static function () use ( $new ) {
    // Unsere Sperre gilt inzwischen als verwaist, ein anderer hat sie.
    $GLOBALS['wpdb']->rows[ LOCK ] = time() . '|fremd';
    return answer( 200, $new )();
} ];
check( 'verwaiste Sperre wird uebernommen', code_of( $api->refresh_access_token() ), true );
check( 'nur der Besitzer gibt frei', isset( $GLOBALS['wpdb']->rows[ LOCK ] ), true );
check( 'Sperre ueberlebt drei Versuche mit Pausen', NAWS_API::TOKEN_LOCK_TTL > 3 * 30 + 3 + 6, true );

$api = fresh_site();
$GLOBALS['http'] = [ answer( 503, '' ), answer( 503, '' ), answer( 503, '' ) ];
check( 'drei Serverfehler: server_error', code_of( $api->refresh_access_token() ), 'server_error' );
check( 'auch nach Fehlern Sperre frei', isset( $GLOBALS['wpdb']->rows[ LOCK ] ), false );

// ── Anmeldung und Trennen waehrend der Erneuerung ────────────────────────
$api = fresh_site();
$GLOBALS['http'] = [ static function () use ( $new, $later ) {
    other_process_saves( 'A9', 'R9', $later );
    return answer( 200, $new )();
} ];
check( 'neue Anmeldung waehrenddessen: gilt', code_of( $api->refresh_access_token() ), true );
check( 'neue Anmeldung wird nicht ueberschrieben', db_token( 'naws_refresh_token' ), 'R9' );

$api = fresh_site();
$GLOBALS['http'] = [ static function () use ( $new ) {
    $GLOBALS['wpdb']->rows = array_intersect_key( $GLOBALS['wpdb']->rows, [ LOCK => 1 ] );
    return answer( 200, $new )();
} ];
check( 'waehrenddessen getrennt: Fehler', code_of( $api->refresh_access_token() ), 'no_refresh_token' );
check( 'getrennt bleibt getrennt', db_token( 'naws_refresh_token' ), '' );

$api = fresh_site();
$GLOBALS['wpdb']->rows[ LOCK ] = time() . '|fremd';
$GLOBALS['http'] = [ answer( 200, $new ) ];
check( 'Anmeldung klappt trotz haengender Sperre', code_of( $api->exchange_code( 'c', 'u' ) ), true );
check( 'Anmeldung hat gespeichert', db_token( 'naws_refresh_token' ), 'R2' );

// Waehrend die Anmeldung wartet, loescht die alte Erneuerung die Zeilen.
$api = fresh_site();
$GLOBALS['wpdb']->rows[ LOCK ] = time() . '|fremd';
Test_API::$on_pause = static function ( $n ) {
    if ( 2 === $n ) {
        $GLOBALS['wpdb']->rows = [ 'naws_auth_required' => true ];
    }
};
$GLOBALS['http'] = [ answer( 200, $new ) ];
check( 'Anmeldung nach geloeschten Zeilen: ok', code_of( $api->exchange_code( 'c', 'u' ) ), true );
check( 'und beide Token stehen in der Datenbank', [ db_token( 'naws_access_token' ), db_token( 'naws_refresh_token' ) ], [ 'A2', 'R2' ] );
check( 'samt Ablaufzeit', ( $GLOBALS['wpdb']->rows['naws_token_expiry'] ?? 0 ) > time(), true );

// ── Ein gescheitertes Schreiben ist ein Fehler ───────────────────────────
ini_set( 'error_log', 'Windows' === PHP_OS_FAMILY ? 'NUL' : '/dev/null' );
foreach ( [ 'naws_refresh_token', 'naws_access_token', 'naws_token_expiry' ] as $name ) {
    $api = fresh_site();
    $GLOBALS['wpdb']->refuse = [ $name ];
    $GLOBALS['http']         = [ answer( 200, $new ) ];
    check( "$name nicht geschrieben: Fehler", code_of( $api->exchange_code( 'c', 'u' ) ), 'crypto_write_failed' );
    check( "$name nicht geschrieben: Hinweis gesetzt", isset( $GLOBALS['wpdb']->rows['naws_crypto_write_failed'] ), true );
}
$api = fresh_site( time() + 10800 );
$GLOBALS['http'] = [ static function () use ( $new ) {
    $GLOBALS['wpdb']->rows['naws_token_expiry'] = time() + 10800; // dieselbe Sekunde
    return answer( 200, $new )();
} ];
check( 'unveraenderte Ablaufzeit ist kein Fehler', code_of( $api->exchange_code( 'c', 'u' ) ), true );
$GLOBALS['wpdb'] = new Fake_WPDB();
$GLOBALS['cache'] = [];
check( 'leeres Geheimnis speichern', NAWS_Crypto::save_option( 'naws_x', '' ), true );
check( 'leeres Geheimnis unveraendert', NAWS_Crypto::save_option( 'naws_x', '' ), true );

// ── Voruebergehende Absagen sind keine verlorene Anmeldung ───────────────
$limit = [ 'code' => 26, 'message' => 'User usage reached' ];
foreach ( [
    [ 429, [ 'error' => $limit ], 'rate' ],
    [ 403, [ 'error' => $limit ], 'rate' ],
    [ 429, [ 'error' => 'too_many_requests' ], 'rate' ],
    [ 400, [ 'error' => 'too_many_requests' ], 'rate' ],
    [ 429, 'busy', 'rate' ],
    [ 400, [ 'error' => 'temporarily_unavailable' ], 'other' ],
    [ 403, [ 'error' => 'temporarily_unavailable' ], 'other' ],
    [ 403, [ 'error' => [ 'code' => 27, 'message' => 'x' ] ], 'other' ],
    [ 400, [ 'error' => 'server_error' ], 'other' ],
    [ 400, [ 'error' => 'invalid_client' ], 'auth' ],
    [ 403, [ 'error' => [ 'code' => 13, 'message' => 'x' ] ], 'auth' ],
] as [ $status, $body, $kind ] ) {
    $label = $status . ' ' . json_encode( $body );
    $api   = fresh_site();
    $GLOBALS['http'] = [ answer( $status, $body ) ];
    $r = NAWS_Import_Job::result_from( $api->get_measure( 'd', 'm', [ 'Rain' ], 1, 2 ) );
    check( "$label: Import sieht", $r['kind'], $kind );
    check( "$label: Token bleibt", db_token( 'naws_refresh_token' ), 'R1' );
}
$api = fresh_site();
$GLOBALS['http'] = [ answer( 429, [ 'error' => $limit ] ), answer( 429, [ 'error' => $limit ] ) ];
$r = $api->refresh_access_token();
check( 'Meldung ist Text', $r->get_error_message(), 'User usage reached (Netatmo code 26, HTTP 429)' );
check( 'Daten fuer die Limit-Pause', $r->get_error_data(), [ 'http' => 429, 'netatmo' => 26 ] );
$r = $api->exchange_code( 'c', 'u' );
check( 'Meldung ist Text, auch bei der Anmeldung', $r->get_error_message(), 'User usage reached (Netatmo code 26, HTTP 429)' );
check( 'Diagnose nennt den Fehler aus dem Objekt', $GLOBALS['wpdb']->rows['naws_oauth_debug']['error'], 'User usage reached (Netatmo code 26)' );

// ── Fehlercode 3 im Import ───────────────────────────────────────────────
$api = fresh_site( $later );
$GLOBALS['wpdb']->rows[ LOCK ] = time() . '|fremd';
$GLOBALS['http'] = [ answer( 403, [ 'error' => [ 'code' => 3, 'message' => 'expired' ] ] ) ];
$r = $api->get_measure( 'd', 'm', [ 'Rain' ], 1, 2 );
check( 'getmeasure meldet den Grund statt 403', code_of( $r ), 'token_refresh_busy' );

// ── Diagnose ohne Geheimnisse ────────────────────────────────────────────
$rec = NAWS_API::debug_record( 200, [ 'access_token' => 'GEHEIM-A', 'refresh_token' => 'GEHEIM-R' ] );
check( 'Diagnose ohne Tokenwerte', false === strpos( json_encode( $rec ), 'GEHEIM' ), true );
check( 'Diagnose nennt Code und Felder', [ $rec['http_code'], $rec['keys'] ], [ 200, [ 'access_token', 'refresh_token' ] ] );
$rec = NAWS_API::debug_record( 400, [ 'error' => 'invalid_client', 'error_description' => 'nope' ] );
check( 'Diagnose nennt den Fehler', [ $rec['error'], $rec['error_description'] ], [ 'invalid_client', 'nope' ] );
check( 'Diagnose vertraegt kaputte Antwort', NAWS_API::debug_record( 502, null )['keys'], [] );

$api = fresh_site();
$GLOBALS['http'] = [ answer( 200, [ 'refresh_token' => 'GEHEIM-R' ] ) ];
$r = $api->exchange_code( 'c', 'u' );
check( 'Antwort ohne Access-Token: Fehler', code_of( $r ), 'invalid_response' );
check( 'Fehlermeldung ohne Tokenwerte', strpos( $r->get_error_message(), 'GEHEIM' ), false );
check( 'gespeicherte Diagnose ohne Tokenwerte', strpos( json_encode( $GLOBALS['wpdb']->rows['naws_oauth_debug'] ), 'GEHEIM' ), false );
$GLOBALS['http'] = [ answer( 200, '{"access_token":"GEHEIM-A","ref' ) ];
check( 'auch nicht bei abgeschnittener Antwort', strpos( $api->exchange_code( 'c', 'u' )->get_error_message(), 'GEHEIM' ), false );

// Alte Eintraege aus 2.3.1 enthalten den ganzen Antworttext.
update_option( 'naws_oauth_debug', [ 'http_code' => 200, 'body' => [ 'access_token' => 'GEHEIM-A' ], 'time' => 1 ] );
NAWS_Crypto::migrate();
check( 'das Update raeumt den alten Eintrag weg', get_option( 'naws_oauth_debug', null ), null );
update_option( 'naws_oauth_debug', NAWS_API::debug_record( 400, $dead ) );
NAWS_Crypto::migrate();
check( 'der neue Eintrag bleibt', get_option( 'naws_oauth_debug' )['error'], 'invalid_grant' );

// Die Einstellungsseite, mit einem alten Eintrag gefuettert.
$view = file_get_contents( __DIR__ . '/../admin/views/settings.php' );
preg_match( '/<\?php if \( \$oauth_debug && is_array.*?<\?php endif; \?>/s', $view, $m );
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_html_e( $s, $d = '' ) { echo esc_html( $s ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function shown( string $block, array $oauth_debug ): string {
    ob_start();
    eval( '?>' . $block );
    return html_entity_decode( ob_get_clean() );
}
$html = shown( $m[0], [ 'http_code' => 200, 'body' => [ 'access_token' => 'GEHEIM-A' ] ] );
check( 'Seite zeigt keine Tokenwerte', strpos( $html, 'GEHEIM' ), false );
check( 'Seite nennt Code und Feld', false !== strpos( $html, 'HTTP 200' ) && false !== strpos( $html, 'access_token' ), true );
check( 'Seite zeigt den Fehler', false !== strpos( shown( $m[0], NAWS_API::debug_record( 400, $dead ) ), 'invalid_grant' ), true );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
