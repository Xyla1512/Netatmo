<?php
/**
 * Tests fuer NAWS_Radar::refresh(): was der Hintergrundlauf holt, was er
 * wiederverwendet, was er bei Fehlern tut — alles ohne echte Abrufe.
 *
 *   php tests/test-radar-refresh.php
 *
 * @package NAWS
 */
require_once __DIR__ . '/radar-stubs.php';
$P = dirname( __DIR__ ) . '/includes/';
require_once $P . 'class-naws-radar-geo.php';
require_once $P . 'class-naws-radar-source.php';
require_once $P . 'class-naws-radar-store.php';
require_once $P . 'class-naws-radar-paint.php';
require_once $P . 'class-naws-radar.php';

function reset_http(): void { $GLOBALS['calls'] = []; }
$GLOBALS['http_routes'] = [
    'https://tile.openstreetmap.org/' => png( 'osm' ),
    'https://maps.dwd.de/'            => png( 'dwd' ),
];
$key = NAWS_Radar_Store::key( 51.35, 12.37, 150, 'dwd' );
$now = gmmktime( 15, 26, 0, 10, 13, 2026 );
NAWS_Radar_Store::remember( $key, [ 'lat' => 51.35, 'lon' => 12.37, 'km' => 150, 'source' => 'dwd' ], $now );

echo "\nDWD: erster Lauf\n" . str_repeat( '-', 74 ) . "\n";
check( 'Lauf klappt',                       NAWS_Radar::refresh( $key, $now ), true );
$m = NAWS_Radar_Store::manifest( $key );
check( '13 Bilder',                         count( $m['frames'] ), 13 );
check( '8 davon Vorschau',                  count( array_filter( $m['frames'], fn( $f ) => $f['forecast'] ) ), 8 );
check( '16 Kartenkacheln (Zoom 9)',         count( $m['map']['tiles'] ), 16 );
check( '13 DWD-Abrufe',                     calls_to( 'https://maps.dwd.de/' ), 13 );
check( 'feine Ebene: 49 Kacheln (Zoom 10)', [ count( $m['map']['fine'] ?? [] ), substr( $m['map']['fine'][0]['file'] ?? '', 0, 7 ) ], [ 49, 'map/10-' ] );
check( 'feine Ebene vollstaendig',          $m['map']['fine_ok'] ?? null, true );
check( '65 OSM-Abrufe (16 + 49)',           calls_to( 'https://tile.openstreetmap.org/' ), 65 );
check( 'alles in einem Lauf (<= 100)',      count( $GLOBALS['calls'] ) <= 100, true );
$pl = NAWS_Radar::payload( $key, $m, 'dwd', $now );
check( 'Player bekommt die feine Ebene',    count( $pl['fine'] ?? [] ), 49 );
check( '... als [url, links, oben, groesse]', count( $pl['fine'][0] ?? [] ), 4 );
$pl = NAWS_Radar::payload( $key, [ 'map' => [ 'fine_ok' => false ] + $m['map'] ] + $m, 'dwd', $now );
check( 'unvollstaendig: keine feine Ebene', $pl['fine'], [] );
check( 'Stand',                             $m['updated'], $now );
check( 'gemessenes Bild heisst frames/<t>.png', $m['frames'][4]['file'], 'frames/' . gmmktime( 15, 15, 0, 10, 13, 2026 ) . '.png' );
check( 'Sperre wieder frei',                NAWS_Radar_Store::lock( $key ), true );
NAWS_Radar_Store::unlock( $key );

echo "\nDWD: 15 Minuten spaeter\n" . str_repeat( '-', 74 ) . "\n";
reset_http();
check( 'Lauf klappt',                       NAWS_Radar::refresh( $key, $now + 900 ), true );
check( 'nur 1 gemessenes + 8 Vorschau',     calls_to( 'https://maps.dwd.de/' ), 9 );
check( 'Karte nicht neu geholt',            calls_to( 'https://tile.openstreetmap.org/' ), 0 );
$m2 = NAWS_Radar_Store::manifest( $key );
check( 'alte Vorschau ausgemustert (8) + aeltestes gemessenes (1)', count( $m2['retired'] ), 9 );
reset_http();
NAWS_Radar::refresh( $key, $now + 2700 );
$m3 = NAWS_Radar_Store::manifest( $key );
$first_forecast = $m['frames'][5]['file'];
check( 'nach 30 min: erste Vorschau-Dateien geloescht', NAWS_Radar_Store::has( $key, $first_forecast ), false );
check( 'keine verwaiste Datei', count( array_diff(
    array_keys( array_filter( fs()->files, fn( $c, $p ) => str_contains( $p, "/$key/frames/" ), ARRAY_FILTER_USE_BOTH ) ),
    array_map( fn( $f ) => NAWS_Radar_Store::dir( $key ) . '/' . $f, array_merge( NAWS_Radar_Store::files_of( $m3 ), array_keys( $m3['retired'] ) ) )
) ), 0 );

echo "\nKarte einer alten Zoomstufe\n" . str_repeat( '-', 74 ) . "\n";
// Ein Ausschnitt aus 2.1.3-Vorabstaenden hat Zoom-10-Kacheln: der naechste
// Lauf loescht, was die neue Karte nicht mehr nutzt.
$m3['map']['tiles'][] = [ 'file' => 'map/11-1-1.png', 'left' => 0, 'top' => 0, 'size' => 166.86 ];
NAWS_Radar_Store::save_manifest( $key, $m3 );
NAWS_Radar_Store::put( $key, 'map/11-1-1.png', 'x' );
reset_http();
NAWS_Radar::refresh( $key, $now + 2760 );
$m4 = NAWS_Radar_Store::manifest( $key );
check( 'alte Kachel geloescht',             NAWS_Radar_Store::has( $key, 'map/11-1-1.png' ), false );
check( 'neue Kacheln bleiben',              NAWS_Radar_Store::has( $key, $m4['map']['tiles'][0]['file'] ), true );
check( 'Karte bleibt 16 Kacheln',           count( $m4['map']['tiles'] ), 16 );

echo "\nFehler\n" . str_repeat( '-', 74 ) . "\n";
// Eine Vorschau noch nicht gerechnet: 200 mit XML statt PNG.
$GLOBALS['http_routes'] = [
    'https://maps.dwd.de/' => function ( $url ) { return str_contains( $url, 'Radar_wn' ) && str_contains( $url, 'T17%3A' ) ? resp( 200, '<ServiceExceptionReport/>' ) : png( 'dwd' ); },
] + $GLOBALS['http_routes'];
reset_http();
check( 'Lauf klappt trotzdem',              NAWS_Radar::refresh( $key, $now + 3600 ), true );
check( 'fehlende Bilder uebersprungen, keine Sperrfrist', [ count( NAWS_Radar_Store::manifest( $key )['frames'] ) < 13, NAWS_Radar_Store::in_backoff( 'dwd' ) ], [ true, false ] );

// 429 nach drei Bildern.
$n = 0;
$GLOBALS['http_routes'] = [ 'https://maps.dwd.de/' => function () use ( &$n ) { return ++$n > 3 ? resp( 429, '', [ 'retry-after' => '600' ] ) : png( 'dwd' ); } ] + $GLOBALS['http_routes'];
$before = NAWS_Radar_Store::manifest( $key );
reset_http();
NAWS_Radar::refresh( $key, $now + 4500 );
check( '429: Sperrfrist gesetzt',           NAWS_Radar_Store::in_backoff( 'dwd' ), true );
check( '429: nach dem Fehler keine weiteren Abrufe', calls_to( 'https://maps.dwd.de/' ), 4 );
$after = NAWS_Radar_Store::manifest( $key );
check( '429: Manifest bleibt nutzbar',      count( $after['frames'] ) >= 1, true );
reset_http();
check( 'waehrend der Sperrfrist kein Lauf', [ NAWS_Radar::refresh( $key, $now + 4600 ), count( $GLOBALS['calls'] ) ], [ false, 0 ] );

echo "\nSchalter, unbekannter Satz, Sperre\n" . str_repeat( '-', 74 ) . "\n";
$GLOBALS['transients'] = [];
$GLOBALS['opts']['naws_settings']['radar_enabled'] = 0;
reset_http();
check( 'Schalter aus: kein Lauf, kein Abruf', [ NAWS_Radar::refresh( $key, $now + 5400 ), count( $GLOBALS['calls'] ) ], [ false, 0 ] );
$GLOBALS['opts']['naws_settings']['radar_enabled'] = 1;
check( 'unbekannter Satz: kein Lauf',       NAWS_Radar::refresh( 'ffffffffffff', $now ), false );
NAWS_Radar_Store::lock( $key );
check( 'gesperrt: kein Lauf',               NAWS_Radar::refresh( $key, $now + 5400 ), false );
NAWS_Radar_Store::unlock( $key );

echo "\nRainViewer\n" . str_repeat( '-', 74 ) . "\n";
$rk  = NAWS_Radar_Store::key( 59.91, 10.75, 150, 'rainviewer' );
$rnow = 1791904826;
NAWS_Radar_Store::remember( $rk, [ 'lat' => 59.91, 'lon' => 10.75, 'km' => 150, 'source' => 'rainviewer' ], $rnow );
$past = [];
for ( $i = 12; $i >= 0; $i-- ) { $past[] = [ 'time' => $rnow - $i * 600, 'path' => '/v2/radar/p' . $i ]; }
$GLOBALS['http_routes'] = [
    'https://api.rainviewer.com/'      => resp( 200, json_encode( [ 'host' => 'https://tilecache.rainviewer.com', 'radar' => [ 'past' => $past ] ] ) ),
    'https://tilecache.rainviewer.com/' => png( 'rv' ),
    'https://tile.openstreetmap.org/'  => png( 'osm' ),
];
reset_http();
check( 'Lauf klappt',                       NAWS_Radar::refresh( $rk, $rnow ), true );
$rm = NAWS_Radar_Store::manifest( $rk );
check( '13 Bilder, keine Vorschau',         [ count( $rm['frames'] ), count( array_filter( $rm['frames'], fn( $f ) => $f['forecast'] ) ) ], [ 13, 0 ] );
check( 'jedes Bild aus Kacheln',            isset( $rm['frames'][0]['tiles'][0]['file'] ), true );
$per = count( $rm['frames'][0]['tiles'] );
check( 'Kacheln = Bilder x Kacheln je Bild', calls_to( 'https://tilecache.rainviewer.com/' ), 13 * $per );
reset_http();
NAWS_Radar::refresh( $rk, $rnow + 900 );
check( 'zweiter Lauf: nur der Index, keine alten Kacheln', calls_to( 'https://tilecache.rainviewer.com/' ), 0 );
check( 'User-Agent nennt Plugin und Site',  NAWS_Radar::user_agent(), 'XTX-Integration-for-Netatmo/test (+https://example.org/)' );

echo "\nNachbesserung\n" . str_repeat( '-', 74 ) . "\n";
// 1) Erster Lauf bricht beim ersten Bild ab: ohne Radarbild keine Karte
//    (Bilder kommen zuerst), der naechste Lauf holt beides.
$GLOBALS['transients'] = [];
$k3 = NAWS_Radar_Store::key( 48.14, 11.58, 150, 'dwd' );
NAWS_Radar_Store::remember( $k3, [ 'lat' => 48.14, 'lon' => 11.58, 'km' => 150, 'source' => 'dwd' ], $now );
$GLOBALS['http_routes'] = [
    'https://tile.openstreetmap.org/' => png( 'osm' ),
    'https://maps.dwd.de/'            => resp( 429, '', [ 'retry-after' => '600' ] ),
];
reset_http();
check( 'erster Lauf bricht ab: kein Manifest', [ NAWS_Radar::refresh( $k3, $now ), NAWS_Radar_Store::manifest( $k3 ) ], [ false, null ] );
check( 'ohne Radarbild keine Kartenabrufe', calls_to( 'https://tile.openstreetmap.org/' ), 0 );
check( '429: Retry-After bleibt (keine 900 s darueber)', $GLOBALS['transients']['naws_radar_backoff_dwd'][1], 600 );
$GLOBALS['transients'] = [];
$GLOBALS['http_routes']['https://maps.dwd.de/'] = png( 'dwd' );
reset_http();
check( 'zweiter Lauf klappt', NAWS_Radar::refresh( $k3, $now + 60 ), true );
check( 'Karte einmal geholt (12 + 42 fein)', calls_to( 'https://tile.openstreetmap.org/' ), 54 );
$b3 = NAWS_Radar_Geo::box( 48.14, 11.58, 150 );
check( 'Manifest mit allen Kartenkacheln (Muenchen: 12)', [ count( NAWS_Radar_Store::manifest( $k3 )['map']['tiles'] ), count( NAWS_Radar_Geo::tiles( $b3, NAWS_Radar_Geo::map_zoom( $b3 ) ) ) ], [ 12, 12 ] );

// 2) RainViewer: 2. Kachel eines Bildes liefert 429 -> keine Datei dieses Bildes bleibt.
$GLOBALS['transients'] = [];
$rk2 = NAWS_Radar_Store::key( 59.91, 10.75, 300, 'rainviewer' );
NAWS_Radar_Store::remember( $rk2, [ 'lat' => 59.91, 'lon' => 10.75, 'km' => 300, 'source' => 'rainviewer' ], $rnow );
$m_tiles = 0;
$GLOBALS['http_routes'] = [
    'https://api.rainviewer.com/'       => resp( 200, json_encode( [ 'host' => 'https://tilecache.rainviewer.com', 'radar' => [ 'past' => $past ] ] ) ),
    'https://tilecache.rainviewer.com/' => function () use ( &$m_tiles ) { return 2 === ++$m_tiles ? resp( 429, '', [ 'retry-after' => '600' ] ) : png( 'rv' ); },
    'https://tile.openstreetmap.org/'   => png( 'osm' ),
];
reset_http();
NAWS_Radar::refresh( $rk2, $rnow );
$left = array_filter( array_keys( fs()->files ), fn( $p ) => str_contains( $p, "/$rk2/frames/" ) );
check( 'RainViewer: abgebrochenes Bild hinterlaesst keine Kacheln', count( $left ), 0 );

// 3) Kaputter Index startet die Sperrfrist.
$GLOBALS['transients'] = [];
$GLOBALS['http_routes'] = [ 'https://api.rainviewer.com/' => resp( 200, 'kein json' ) ] + $GLOBALS['http_routes'];
reset_http();
NAWS_Radar::refresh( $rk2, $rnow + 900 );
check( 'kaputter Index: Sperrfrist gesetzt', NAWS_Radar_Store::in_backoff( 'rainviewer' ), true );

echo "\nPausen statt Wiederholung im Seitentakt\n" . str_repeat( '-', 74 ) . "\n";
/** Neuer DWD-Satz ohne Dateien, Sperrfristen und Zeitplan leer. */
function fresh_dwd( float $lat ): string {
    $GLOBALS['transients'] = [];
    $GLOBALS['scheduled']  = [];
    $k = NAWS_Radar_Store::key( $lat, 12.37, 150, 'dwd' );
    NAWS_Radar_Store::remember( $k, [ 'lat' => $lat, 'lon' => 12.37, 'km' => 150, 'source' => 'dwd' ], $GLOBALS['now'] );
    reset_http();
    return $k;
}
$osm_ok = png( 'osm' );

$k = fresh_dwd( 50.10 );
$GLOBALS['http_routes'] = [ 'https://maps.dwd.de/' => resp( 500, 'oops' ), 'https://tile.openstreetmap.org/' => $osm_ok ];
NAWS_Radar::refresh( $k, $now );
check( 'DWD 500: Pause',                    [ NAWS_Radar_Store::in_backoff( 'dwd' ), calls_to( 'https://maps.dwd.de/' ) ], [ true, 1 ] );

$k = fresh_dwd( 50.11 );
$GLOBALS['http_routes'] = [ 'https://tile.openstreetmap.org/' => $osm_ok ]; // DWD: keine Route -> WP_Error
NAWS_Radar::refresh( $k, $now );
check( 'kein Netz (WP_Error): Pause',       [ NAWS_Radar_Store::in_backoff( 'dwd' ), calls_to( 'https://maps.dwd.de/' ) ], [ true, 1 ] );

foreach ( [ 401, 403, 418 ] as $i => $code ) {
    $k = fresh_dwd( 50.12 + $i / 100 );
    $GLOBALS['http_routes'] = [ 'https://maps.dwd.de/' => resp( $code, 'nein' ), 'https://tile.openstreetmap.org/' => $osm_ok ];
    NAWS_Radar::refresh( $k, $now );
    check( "DWD $code: Pause nach dem ersten Abruf", [ NAWS_Radar_Store::in_backoff( 'dwd' ), calls_to( 'https://maps.dwd.de/' ) ], [ true, 1 ] );
}

$k = fresh_dwd( 50.20 );
$GLOBALS['http_routes'] = [ 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => resp( 403, 'blocked' ) ];
check( 'OSM 403: Lauf klappt trotzdem',     NAWS_Radar::refresh( $k, $now ), true );
check( 'OSM 403: OSM pausiert nach einem Abruf', [ NAWS_Radar_Store::in_backoff( 'osm' ), calls_to( 'https://tile.openstreetmap.org/' ) ], [ true, 1 ] );
check( 'OSM 403: DWD-Bilder gespeichert, DWD frei', [ count( NAWS_Radar_Store::manifest( $k )['frames'] ), NAWS_Radar_Store::in_backoff( 'dwd' ) ], [ 13, false ] );

$k = fresh_dwd( 50.21 );
$GLOBALS['http_routes'] = [ 'https://maps.dwd.de/' => resp( 200, '<ServiceExceptionReport/>' ), 'https://tile.openstreetmap.org/' => $osm_ok ];
check( 'nur XML statt PNG: kein Manifest',  [ NAWS_Radar::refresh( $k, $now ), NAWS_Radar_Store::manifest( $k ) ], [ false, null ] );
check( 'ohne Bild: DWD 15 min pausiert',    [ NAWS_Radar_Store::in_backoff( 'dwd' ), $GLOBALS['transients']['naws_radar_backoff_dwd'][1] ?? 0 ], [ true, 900 ] );
check( 'ohne Bild: keine Kartenabrufe',     calls_to( 'https://tile.openstreetmap.org/' ), 0 );

// maybe_schedule(): nach einem Versuch nicht vor Ablauf von 15 Minuten wieder.
$GLOBALS['transients'] = [];
NAWS_Radar::maybe_schedule( $k, null, $now + 60 );
check( 'letzter Versuch vor 1 min: nicht geplant', $GLOBALS['scheduled'], [] );
NAWS_Radar::maybe_schedule( $k, null, $now + 899 );
check( 'vor 899 s: nicht geplant',          $GLOBALS['scheduled'], [] );
NAWS_Radar::maybe_schedule( $k, null, $now + 900 );
check( 'nach 15 min: geplant',              wp_next_scheduled( NAWS_Radar::HOOK_REFRESH, [ $k ] ), $now + 900 );
check( 'last_try steht im Satz',            NAWS_Radar_Store::sets()[ $k ]['last_try'] ?? null, $now );
NAWS_Radar_Store::remember( $k, [ 'lat' => 50.21, 'lon' => 12.37, 'km' => 150, 'source' => 'dwd' ], $now + 7200 );
check( 'remember() behaelt last_try',       NAWS_Radar_Store::sets()[ $k ]['last_try'] ?? null, $now );

$k = fresh_dwd( 50.22 );
$GLOBALS['http_routes'] = [ 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => $osm_ok ];
$GLOBALS['logged'] = [];
fs()->fail_put = true;
check( 'Uploads nicht beschreibbar: kein Manifest', NAWS_Radar::refresh( $k, $now ), false );
fs()->fail_put = false;
check( 'Uploads: genau eine Fehlermeldung', count( array_filter( $GLOBALS['logged'], fn( $l ) => str_contains( $l, 'not writable' ) ) ), 1 );
check( 'Uploads: DWD 15 min pausiert',      [ NAWS_Radar_Store::in_backoff( 'dwd' ), $GLOBALS['transients']['naws_radar_backoff_dwd'][1] ?? 0 ], [ true, 900 ] );
check( 'Uploads: nach dem ersten Fehlschlag keine Abrufe mehr', count( $GLOBALS['calls'] ), 1 );

echo "\nAbrufgrenze: hoechstens 100 je Lauf\n" . str_repeat( '-', 74 ) . "\n";
$GLOBALS['transients'] = [];
$ok = NAWS_Radar_Store::key( 59.91, 10.75, 1000, 'rainviewer' );
NAWS_Radar_Store::remember( $ok, [ 'lat' => 59.91, 'lon' => 10.75, 'km' => 1000, 'source' => 'rainviewer' ], $rnow );
$GLOBALS['http_routes'] = [
    'https://api.rainviewer.com/'       => resp( 200, json_encode( [ 'host' => 'https://tilecache.rainviewer.com', 'radar' => [ 'past' => $past ] ] ) ),
    'https://tilecache.rainviewer.com/' => png( 'rv' ),
    'https://tile.openstreetmap.org/'   => png( 'osm' ),
];
reset_http();
check( 'Oslo 1000 km: Lauf klappt',         NAWS_Radar::refresh( $ok, $rnow ), true );
check( 'Oslo 1000 km: hoechstens 100 Abrufe', count( $GLOBALS['calls'] ) <= 100, true );
$om = NAWS_Radar_Store::manifest( $ok );
check( 'Oslo 1000 km: hoechstens 9 Kacheln je Bild', max( array_map( fn( $f ) => count( $f['tiles'] ), $om['frames'] ) ) <= 9, true );
check( 'Oslo 1000 km: neuestes Bild dabei', end( $om['frames'] )['t'], end( $past )['time'] );
$ts = array_column( $om['frames'], 't' );
$sorted = $ts;
sort( $sorted );
check( 'Oslo 1000 km: aufsteigend sortiert', $ts, $sorted );
check( 'Oslo 1000 km: keine Pause',         NAWS_Radar_Store::in_backoff( 'rainviewer' ), false );

// DWD: Bilder zuerst, die Karte nimmt den Rest; fehlende Kacheln im naechsten Lauf.
$GLOBALS['transients'] = [];
$kc = NAWS_Radar_Store::key( 51.35, 12.37, 90, 'dwd' );
NAWS_Radar_Store::remember( $kc, [ 'lat' => 51.35, 'lon' => 12.37, 'km' => 90, 'source' => 'dwd' ], $now );
$bc   = NAWS_Radar_Geo::box( 51.35, 12.37, 90 );
$need = count( NAWS_Radar_Geo::tiles( $bc, NAWS_Radar_Geo::map_zoom( $bc ) ) );
$GLOBALS['http_routes'] = [ 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => png( 'osm' ) ];
reset_http();
check( 'gedeckelt (30): Lauf klappt',       NAWS_Radar::refresh( $kc, $now, 30 ), true );
$cm = NAWS_Radar_Store::manifest( $kc );
check( 'gedeckelt: 30 Abrufe, 13 Bilder, 17 Kartenkacheln', [ count( $GLOBALS['calls'] ), count( $cm['frames'] ), count( $cm['map']['tiles'] ) ], [ 30, 13, 17 ] );
check( 'gedeckelt: feine Ebene erst nach der groben', [ count( $cm['map']['fine'] ), $cm['map']['fine_ok'] ], [ 0, false ] );
check( 'gedeckelt: keine Pause',            [ NAWS_Radar_Store::in_backoff( 'dwd' ), NAWS_Radar_Store::in_backoff( 'osm' ) ], [ false, false ] );
reset_http();
check( 'naechster Lauf klappt',             NAWS_Radar::refresh( $kc, $now + 60 ), true );
$mc = NAWS_Radar_Store::manifest( $kc );
$fn = count( NAWS_Radar_Geo::tiles( $bc, NAWS_Radar_Geo::map_zoom( $bc ) + 1 ) );
check( 'Karte vollstaendig, nur der Rest + feine Ebene', [ count( $mc['map']['tiles'] ), count( $mc['map']['fine'] ), calls_to( 'https://tile.openstreetmap.org/' ) ], [ $need, $fn, $need - 17 + $fn ] );
check( 'Bilder plus Karte gingen nicht in einen Lauf mit 30', 13 + $need > 30, true );
check( 'Sperrdauer 10 min',                 NAWS_Radar_Store::LOCK_TTL, 600 );

echo "\nWartezeit je Abruf und Zeitgrenze des Laufs\n" . str_repeat( '-', 74 ) . "\n";
$GLOBALS['transients'] = [];
$GLOBALS['call_args']  = [];
$kt = fresh_dwd( 50.30 );
$GLOBALS['http_routes'] = [ 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => png( 'osm' ) ];
check( 'Lauf klappt',                       NAWS_Radar::refresh( $kt, $now ), true );
$waits = array_count_values( array_map( fn( $a ) => $a['timeout'] ?? 0, $GLOBALS['call_args'] ) );
check( 'DWD 30 s, OSM 15 s',                [ $waits[30] ?? 0, $waits[15] ?? 0 ], [ 13, count( $GLOBALS['calls'] ) - 13 ] );

// Jeder DWD-Abruf dauert 20 s: nach 90 s startet kein Abruf mehr, der letzte wartet nur den Rest.
$GLOBALS['fake_t']    = 1000.0;
NAWS_Radar::$clock    = fn() => $GLOBALS['fake_t'];
$GLOBALS['call_args'] = [];
$kt = fresh_dwd( 50.31 );
$GLOBALS['http_routes'] = [
    'https://maps.dwd.de/'            => function () { $GLOBALS['fake_t'] += 20; return png( 'dwd' ); },
    'https://tile.openstreetmap.org/' => png( 'osm' ),
];
check( 'langsamer DWD: Lauf klappt',        NAWS_Radar::refresh( $kt, $now ), true );
check( 'langsamer DWD: 5 Abrufe, der letzte mit 10 s', array_map( fn( $a ) => $a['timeout'], $GLOBALS['call_args'] ), [ 30, 30, 30, 30, 10 ] );
check( 'langsamer DWD: 5 Bilder, keine Pause', [ count( NAWS_Radar_Store::manifest( $kt )['frames'] ), NAWS_Radar_Store::in_backoff( 'dwd' ) ], [ 5, false ] );
reset_http();
$GLOBALS['call_args'] = [];
NAWS_Radar::refresh( $kt, $now + 900 );
check( 'naechster Lauf holt weiter',        count( NAWS_Radar_Store::manifest( $kt )['frames'] ) > 5, true );

// Der gekuerzte letzte Abruf laeuft ab: Schuld ist die Zeitgrenze, nicht der DWD.
$GLOBALS['fake_t']    = 1000.0;
$GLOBALS['call_args'] = [];
$GLOBALS['logged']    = [];
$kt = fresh_dwd( 50.33 );
$GLOBALS['http_routes'] = [
    'https://maps.dwd.de/'            => function () {
        $GLOBALS['fake_t'] += 20;
        return $GLOBALS['fake_t'] > 1080 ? new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 10001 milliseconds' ) : png( 'dwd' );
    },
    'https://tile.openstreetmap.org/' => png( 'osm' ),
];
check( 'gekuerzter Abruf laeuft ab: Lauf klappt', NAWS_Radar::refresh( $kt, $now ), true );
check( '... 4 Bilder, keine Pause, nicht gezaehlt', [ count( NAWS_Radar_Store::manifest( $kt )['frames'] ), NAWS_Radar_Store::in_backoff( 'dwd' ), get_transient( 'naws_radar_fails_dwd' ), $GLOBALS['logged'] ], [ 4, false, false, [] ] );
$GLOBALS['fake_t'] = 1000.0;
$GLOBALS['http_routes']['https://maps.dwd.de/'] = function () {
    $GLOBALS['fake_t'] += 20;
    return $GLOBALS['fake_t'] > 1080 ? new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host: maps.dwd.de' ) : png( 'dwd' );
};
$kt = fresh_dwd( 50.35 );
NAWS_Radar::refresh( $kt, $now );
check( 'gekuerzter Abruf, aber DNS-Fehler: Pause', NAWS_Radar_Store::in_backoff( 'dwd' ), true );
$GLOBALS['fake_t'] = 1000.0;
$GLOBALS['http_routes']['https://maps.dwd.de/'] = function () { $GLOBALS['fake_t'] += 30; return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 30001 milliseconds' ); };
$kt = fresh_dwd( 50.34 );
NAWS_Radar::refresh( $kt, $now );
check( 'voller Abruf (30 s) laeuft ab: Pause', [ NAWS_Radar_Store::in_backoff( 'dwd' ), $GLOBALS['transients']['naws_radar_backoff_dwd'][0]['reason'] ?? '' ], [ true, 'request timed out' ] );
NAWS_Radar::$clock = null;

echo "\nZeitueberschreitung beim DWD: still bis zum dritten Lauf in Folge\n" . str_repeat( '-', 74 ) . "\n";
$GLOBALS['transients'] = [];
$GLOBALS['logged']     = [];
$kt = fresh_dwd( 50.32 );
$timeout = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received' );
$GLOBALS['http_routes'] = [ 'https://maps.dwd.de/' => $timeout, 'https://tile.openstreetmap.org/' => png( 'osm' ) ];
foreach ( [ 0, 1 ] as $i ) {
    delete_transient( 'naws_radar_backoff_dwd' );
    delete_transient( NAWS_Radar_Store::LOCK . $kt );
    NAWS_Radar::refresh( $kt, $now + $i * 900 );
}
check( 'zwei Laeufe: Pause, aber nichts im Protokoll', [ NAWS_Radar_Store::in_backoff( 'dwd' ), $GLOBALS['logged'] ], [ true, [] ] );
delete_transient( 'naws_radar_backoff_dwd' );
$GLOBALS['http_routes']['https://maps.dwd.de/'] = png( 'dwd' );
check( 'dann ein guter Lauf',               NAWS_Radar::refresh( $kt, $now + 1800 ), true );
check( '... setzt den Zaehler zurueck',     get_transient( 'naws_radar_fails_dwd' ), false );
$GLOBALS['http_routes']['https://maps.dwd.de/'] = $timeout;
foreach ( [ 3, 4, 5 ] as $i ) {
    delete_transient( 'naws_radar_backoff_dwd' );
    fs()->files = array_filter( fs()->files, fn( $p ) => ! str_contains( $p, "/$kt/frames/" ), ARRAY_FILTER_USE_KEY );
    NAWS_Radar::refresh( $kt, $now + $i * 900 );
}
check( 'drei Laeufe in Folge: eine Meldung', $GLOBALS['logged'], [ 'dwd request timed out 3 times in a row, next attempt in 5 minute(s)' ] );

echo "\nBright Sky\n" . str_repeat( '-', 74 ) . "\n";
$BS    = 'https://api.brightsky.dev/';
$bbox  = [ 550, 710, 559, 719 ];                        // 10 x 10 Zellen
$grid  = str_repeat( "\x00\x00\x10\x00", 50 );          // 200 Bytes, jede zweite Zelle Regen
$q     = fn( int $h, int $m ) => gmmktime( $h, $m, 0, 10, 13, 2026 );
/** 5-min-Datensaetze von $from bis $to; gemessen bis $last, danach Vorschau aus $last. */
function bs_series( int $from, int $to, int $last, string $grid ): array {
    $out = [];
    for ( $t = $from; $t <= $to; $t += 300 ) { $out[] = bs_record( $t, min( $t, $last ), $grid ); }
    return $out;
}
/** Neuer Bright-Sky-Satz ohne Dateien, Sperrfristen, Protokoll und Zeitplan leer. */
function fresh_bs( float $lat ): string {
    $GLOBALS['transients'] = [];
    $GLOBALS['scheduled']  = [];
    $GLOBALS['logged']     = [];
    $GLOBALS['call_args']  = [];
    $k = NAWS_Radar_Store::key( $lat, 12.37, 150, 'brightsky' );
    NAWS_Radar_Store::remember( $k, [ 'lat' => $lat, 'lon' => 12.37, 'km' => 150, 'source' => 'brightsky' ], $GLOBALS['now'] );
    reset_http();
    return $k;
}
$frame_files = fn( string $k ) => array_values( array_filter( array_keys( fs()->files ), fn( $p ) => str_contains( $p, "/$k/frames/" ) ) );
// Raster-Basis aus dwd_times( 15:26 ) = 15:15, Fenster 14:00 bis 17:30; letzte Messung 15:20.
$bs_ok = bs_body( bs_series( $q( 14, 15 ), $q( 17, 30 ), $q( 15, 20 ), $grid ), $bbox );
$GLOBALS['http_routes'] = [ $BS => $bs_ok, 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => png( 'osm' ) ];

$bk = fresh_bs( 51.35 );
set_transient( 'naws_radar_fails_brightsky', 2, DAY_IN_SECONDS );
check( 'Lauf klappt',                       NAWS_Radar::refresh( $bk, $now ), true );
$bm = NAWS_Radar_Store::manifest( $bk );
check( 'genau 1 Bright-Sky-Abruf, kein DWD', [ calls_to( $BS ), calls_to( 'https://maps.dwd.de/' ) ], [ 1, 0 ] );
check( '13 Bilder, 8 davon Vorschau',       [ count( $bm['frames'] ?? [] ), count( array_filter( $bm['frames'] ?? [], fn( $f ) => $f['forecast'] ) ) ], [ 13, 8 ] );
check( 'delivered_by = brightsky',          $bm['delivered_by'] ?? null, 'brightsky' );
check( 'Set-Quelle bleibt brightsky',       $bm['source'] ?? null, 'brightsky' );
check( 'gemessenes Bild frames/<15:15>.png', $bm['frames'][4]['file'] ?? '', 'frames/' . $q( 15, 15 ) . '.png' );
check( '... ist ein PNG',                   substr( fs()->files[ NAWS_Radar_Store::dir( $bk ) . '/frames/' . $q( 15, 15 ) . '.png' ] ?? '', 0, 8 ), "\x89PNG\r\n\x1a\n" );
check( 'Vorschau frames/f<t>-<basis>.png',  $bm['frames'][5]['file'] ?? '', 'frames/f' . $q( 15, 30 ) . '-' . $q( 15, 15 ) . '.png' );
check( 'Zeiten 14:15 bis 17:15',            [ $bm['frames'][0]['t'] ?? 0, array_slice( $bm['frames'] ?? [ [] ], -1 )[0]['t'] ?? 0 ], [ $q( 14, 15 ), $q( 17, 15 ) ] );
$bu = $GLOBALS['calls'][0] ?? '';
check( 'Abruf: gerundete Lage, Fenster, distance', [
    str_contains( $bu, 'lat=51.35&lon=12.37&distance=' . NAWS_Radar_Source::bs_distance( 51.35, 150 ) ),
    str_contains( $bu, 'date=2026-10-13T13%3A45%3A00Z' ),
    str_contains( $bu, 'last_date=2026-10-13T17%3A30%3A00Z' ),
], [ true, true, true ] );
check( 'Abruf mit 15 s Zeitlimit',          $GLOBALS['call_args'][0]['timeout'] ?? 0, 15 );
check( 'Fehlerserie beendet, keine Pause',  [ get_transient( 'naws_radar_fails_brightsky' ), NAWS_Radar_Store::in_backoff( 'brightsky' ) ], [ false, false ] );
check( 'Karte geholt',                      count( $bm['map']['tiles'] ?? [] ), 16 );
check( 'nichts im Protokoll',               $GLOBALS['logged'], [] );

echo "\nBright Sky: 15 Minuten spaeter\n" . str_repeat( '-', 74 ) . "\n";
// Raster-Basis 15:30, letzte Messung 15:35. Gemessene Bilder 14:30 bis 15:15 liegen schon.
$GLOBALS['http_routes'][ $BS ] = bs_body( bs_series( $q( 14, 30 ), $q( 17, 45 ), $q( 15, 35 ), $grid ), $bbox );
$dir = NAWS_Radar_Store::dir( $bk );
foreach ( [ [ 14, 30 ], [ 14, 45 ], [ 15, 0 ], [ 15, 15 ] ] as [ $h, $mi ] ) { fs()->files[ "$dir/frames/" . $q( $h, $mi ) . '.png' ] = 'alt'; }
delete_transient( NAWS_Radar_Store::LOCK . $bk );
reset_http();
check( 'Lauf klappt',                       NAWS_Radar::refresh( $bk, $now + 900 ), true );
$bm2 = NAWS_Radar_Store::manifest( $bk );
check( 'wieder genau 1 Bright-Sky-Abruf',   [ calls_to( $BS ), calls_to( 'https://maps.dwd.de/' ) ], [ 1, 0 ] );
check( 'gemessene Bilder nicht neu gemalt', count( array_filter( $frame_files( $bk ), fn( $p ) => 'alt' === fs()->files[ $p ] ) ), 4 );
check( 'neues gemessenes Bild 15:30 gemalt', substr( fs()->files[ "$dir/frames/" . $q( 15, 30 ) . '.png' ] ?? '', 0, 4 ), "\x89PNG" );
check( '8 Vorschau neu (Basis 15:30)',      count( array_filter( $frame_files( $bk ), fn( $p ) => str_ends_with( $p, '-' . $q( 15, 30 ) . '.png' ) && "\x89PNG" === substr( fs()->files[ $p ], 0, 4 ) ) ), 8 );
check( '13 Bilder, delivered_by brightsky', [ count( $bm2['frames'] ?? [] ), $bm2['delivered_by'] ?? null ], [ 13, 'brightsky' ] );

echo "\nBright Sky scheitert: Rueckfall auf den Kartenserver im selben Lauf\n" . str_repeat( '-', 74 ) . "\n";
$bad = [
    '503'                 => resp( 503, 'down' ),
    'kein Netz'           => null, // keine Route -> WP_Error
    '200 ohne Datensatz'  => resp( 200, '{"radar":[]}' ),
    'kaputtes JSON'       => resp( 200, '<html>' ),
    'kaputtes base64'     => bs_body( array_map( fn( $r ) => [ 'precipitation_5' => '***kein base64***' ] + $r, bs_series( $q( 14, 15 ), $q( 17, 30 ), $q( 15, 20 ), $grid ) ), $bbox ),
    'falsche Gitterlaenge' => bs_body( bs_series( $q( 14, 15 ), $q( 17, 30 ), $q( 15, 20 ), substr( $grid, 2 ) ), $bbox ),
    'Gitter zu lang'      => bs_body( bs_series( $q( 14, 15 ), $q( 17, 30 ), $q( 15, 20 ), $grid . "\x01\x00" ), $bbox ),
    'bbox verkehrt'       => bs_body( bs_series( $q( 14, 15 ), $q( 17, 30 ), $q( 15, 20 ), $grid ), [ 559, 710, 550, 719 ] ),
    'bbox fehlt'          => resp( 200, json_encode( [ 'radar' => bs_series( $q( 14, 15 ), $q( 17, 30 ), $q( 15, 20 ), $grid ) ] ) ),
];
$i = 0;
foreach ( $bad as $label => $r ) {
    $kb = fresh_bs( 51.50 + ( $i++ ) / 100 );
    $GLOBALS['http_routes'] = [ 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => png( 'osm' ) ];
    if ( null !== $r ) { $GLOBALS['http_routes'] = [ $BS => $r ] + $GLOBALS['http_routes']; }
    $ok = NAWS_Radar::refresh( $kb, $now );
    $mb = NAWS_Radar_Store::manifest( $kb );
    check( "$label: Lauf klappt mit DWD",   [ $ok, calls_to( $BS ), calls_to( 'https://maps.dwd.de/' ), count( $mb['frames'] ?? [] ), $mb['delivered_by'] ?? null ], [ true, 1, 13, 13, 'dwd' ] );
    check( "$label: Bright Sky pausiert, DWD frei, still", [ isset( $GLOBALS['transients']['naws_radar_backoff_brightsky'] ), NAWS_Radar_Store::in_backoff( 'dwd' ), $GLOBALS['logged'] ], [ true, false, [] ] );
}
$kb = fresh_bs( 51.60 );
$GLOBALS['http_routes'] = [ $BS => resp( 503, 'down' ), 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => png( 'osm' ) ];
NAWS_Radar::refresh( $kb, $now );
check( 'erster 503: keine Zeile im Protokoll (Serie)', $GLOBALS['logged'], [] );

// Bright Sky und Kartenserver fallen die ganze Nacht aus (dev, 13./14.12.2026):
// je Quelle hoechstens eine Zeile, nicht eine je Lauf.
$kb = fresh_bs( 51.65 );
$GLOBALS['http_routes'] = [ $BS => resp( 500, 'down' ), 'https://maps.dwd.de/' => resp( 503, 'down' ), 'https://tile.openstreetmap.org/' => png( 'osm' ) ];
for ( $n = 0; $n < 8; $n++ ) {
    unset( $GLOBALS['transients']['naws_radar_backoff_brightsky'], $GLOBALS['transients']['naws_radar_backoff_dwd'] ); // Pausen abgelaufen
    NAWS_Radar::refresh( $kb, $now );
}
$by_src = fn( string $s ) => count( array_filter( $GLOBALS['logged'], fn( $l ) => str_contains( $l, "$s request" ) ) );
check( '8 Laeufe, beide tot: je eine Zeile',  [ $by_src( 'brightsky' ), $by_src( 'dwd' ), count( $GLOBALS['logged'] ) ], [ 1, 1, 2 ] );
check( '... DWD-Zeile nennt den Ersatz',      str_contains( implode( "\n", $GLOBALS['logged'] ), 'dwd request failed (503) 3 times in a row while standing in for Bright Sky' ), true );

echo "\nBright Sky: einzelner Datensatz kaputt\n" . str_repeat( '-', 74 ) . "\n";
$recs = bs_series( $q( 14, 15 ), $q( 17, 30 ), $q( 15, 20 ), $grid );
foreach ( $recs as $n => $r ) {
    if ( $r['timestamp'] === gmdate( 'c', $q( 16, 0 ) ) ) { $recs[ $n ]['precipitation_5'] = base64_encode( gzcompress( 'kurz' ) ); }
}
$kb = fresh_bs( 51.61 );
$GLOBALS['http_routes'] = [ $BS => bs_body( $recs, $bbox ), 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => png( 'osm' ) ];
check( 'Lauf klappt',                       NAWS_Radar::refresh( $kb, $now ), true );
$mb = NAWS_Radar_Store::manifest( $kb ) ?? [ "frames" => [], "delivered_by" => null ];
check( '16:00 weggelassen, Rest von Bright Sky, kein DWD', [ count( $mb['frames'] ), in_array( $q( 16, 0 ), array_column( $mb['frames'], 't' ), true ), $mb['delivered_by'], calls_to( 'https://maps.dwd.de/' ), NAWS_Radar_Store::in_backoff( 'brightsky' ) ], [ 12, false, 'brightsky', 0, false ] );

echo "\nBright Sky: Pausen, Abrufgrenze, Set-Quelle dwd\n" . str_repeat( '-', 74 ) . "\n";
$kb = fresh_bs( 51.62 );
$GLOBALS['http_routes'] = [ $BS => $bs_ok, 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => png( 'osm' ) ];
NAWS_Radar_Store::pause( 'brightsky', 300, 'test', false );
check( 'Bright Sky in Pause: Lauf mit DWD', NAWS_Radar::refresh( $kb, $now ), true );
check( '... 0 Bright-Sky-, 13 DWD-Abrufe, delivered_by dwd', [ calls_to( $BS ), calls_to( 'https://maps.dwd.de/' ), NAWS_Radar_Store::manifest( $kb )['delivered_by'] ?? null ], [ 0, 13, 'dwd' ] );

$kb = fresh_bs( 51.63 );
NAWS_Radar_Store::pause( 'brightsky', 300, 'test', false );
NAWS_Radar_Store::pause( 'dwd', 300, 'test', false );
check( 'beide in Pause: kein Lauf, kein Abruf', [ NAWS_Radar::refresh( $kb, $now ), count( $GLOBALS['calls'] ) ], [ false, 0 ] );

$kb = fresh_bs( 51.64 );
NAWS_Radar_Store::pause( 'dwd', 300, 'test', false );
check( 'nur DWD in Pause: Bright Sky liefert', [ NAWS_Radar::refresh( $kb, $now ), calls_to( $BS ), NAWS_Radar_Store::manifest( $kb )['delivered_by'] ?? null ], [ true, 1, 'brightsky' ] );

$kb = fresh_bs( 51.65 );
$GLOBALS['http_routes'][ $BS ] = resp( 503, 'down' );
NAWS_Radar_Store::pause( 'dwd', 300, 'test', false );
check( 'Bright Sky 503, DWD in Pause: kein Manifest, kein DWD-Abruf', [ NAWS_Radar::refresh( $kb, $now ), calls_to( $BS ), calls_to( 'https://maps.dwd.de/' ), NAWS_Radar_Store::manifest( $kb ) ], [ false, 1, 0, null ] );

$kb = fresh_bs( 51.66 );
$GLOBALS['http_routes'][ $BS ] = $bs_ok;
check( 'Abrufgrenze 0: kein Abruf, kein Rueckfall, keine Pause', [ NAWS_Radar::refresh( $kb, $now, 0 ), count( $GLOBALS['calls'] ), NAWS_Radar_Store::in_backoff( 'brightsky' ), NAWS_Radar_Store::in_backoff( 'dwd' ) ], [ false, 0, false, false ] );
$kb = fresh_bs( 51.67 );
check( 'Abrufgrenze 1: Bright Sky zaehlt als ein Abruf', [ NAWS_Radar::refresh( $kb, $now, 1 ), count( $GLOBALS['calls'] ), count( NAWS_Radar_Store::manifest( $kb )['frames'] ?? [] ) ], [ true, 1, 13 ] );

// Der gekuerzte Abruf laeuft am Ende des Laufs ab: Zeitgrenze, kein Rueckfall, keine Pause.
// Erste Uhrabfrage beim Start des Laufs, danach sind nur noch 8 s uebrig.
$GLOBALS['ticks']  = 0;
$GLOBALS['fake_t'] = 1000.0 + NAWS_Radar::RUN_SECONDS - 8;
NAWS_Radar::$clock = function () { return 0 === $GLOBALS['ticks']++ ? 1000.0 : $GLOBALS['fake_t']; };
$kb = fresh_bs( 51.68 );
$GLOBALS['http_routes'][ $BS ] = function () { $GLOBALS['fake_t'] += 8; return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 8001 milliseconds' ); };
check( 'gekuerzter Abruf laeuft ab: kein Rueckfall, keine Pause', [ NAWS_Radar::refresh( $kb, $now ), calls_to( $BS ), calls_to( 'https://maps.dwd.de/' ), NAWS_Radar_Store::in_backoff( 'brightsky' ) ], [ false, 1, 0, false ] );
NAWS_Radar::$clock = null;

$GLOBALS['transients'] = [];
$kd = NAWS_Radar_Store::key( 51.69, 12.37, 150, 'dwd' );
NAWS_Radar_Store::remember( $kd, [ 'lat' => 51.69, 'lon' => 12.37, 'km' => 150, 'source' => 'dwd' ], $now );
$GLOBALS['http_routes'] = [ $BS => $bs_ok, 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => png( 'osm' ) ];
reset_http();
check( 'Set-Quelle dwd: nur Kartenserver',  [ NAWS_Radar::refresh( $kd, $now ), calls_to( $BS ), calls_to( 'https://maps.dwd.de/' ), NAWS_Radar_Store::manifest( $kd )['delivered_by'] ?? null ], [ true, 0, 13, 'dwd' ] );
$GLOBALS['http_routes'] = [
    'https://api.rainviewer.com/'       => resp( 200, json_encode( [ 'host' => 'https://tilecache.rainviewer.com', 'radar' => [ 'past' => $past ] ] ) ),
    'https://tilecache.rainviewer.com/' => png( 'rv' ),
    'https://tile.openstreetmap.org/'   => png( 'osm' ),
    $BS                                 => $bs_ok,
];
reset_http();
check( 'RainViewer-Satz: Lauf klappt, kein Bright Sky', [ NAWS_Radar::refresh( $rk, $rnow + 1800 ), calls_to( $BS ), NAWS_Radar_Store::manifest( $rk )['delivered_by'] ?? null ], [ true, 0, 'rainviewer' ] );

echo "\nBright Sky: neueste Messung aelter als die Raster-Basis\n" . str_repeat( '-', 74 ) . "\n";
// Raster-Basis 15:15, Bright Sky hat erst bis 15:05 gemessen: Basis 15:00.
$kb = fresh_bs( 51.70 );
$GLOBALS['http_routes'] = [ $BS => bs_body( bs_series( $q( 14, 0 ), $q( 17, 30 ), $q( 15, 5 ), $grid ), $bbox ), 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => png( 'osm' ) ];
check( 'Lauf klappt',                       NAWS_Radar::refresh( $kb, $now ), true );
$mb = NAWS_Radar_Store::manifest( $kb ) ?? [ "frames" => [], "delivered_by" => null ];
check( '1 Abruf, kein DWD',                 [ calls_to( $BS ), calls_to( 'https://maps.dwd.de/' ) ], [ 1, 0 ] );
check( 'jüngstes gemessenes Bild 15:00',    max( [ 0, ...array_column( array_filter( $mb['frames'], fn( $f ) => ! $f['forecast'] ), 't' ) ] ), $q( 15, 0 ) );
check( '14:00 liegt im Fenster (Start eine Stufe frueher): 13 Bilder', count( $mb['frames'] ), 13 );
check( 'alle Zeiten auf dem Raster',        count( array_filter( $mb['frames'], fn( $f ) => 0 !== $f['t'] % 900 ) ), 0 );
check( 'Vorschau frames/f<t>-<15:00>.png',  array_values( array_filter( $mb['frames'], fn( $f ) => $f['forecast'] ) )[0]['file'] ?? '', 'frames/f' . $q( 15, 15 ) . '-' . $q( 15, 0 ) . '.png' );
check( 'letzte Vorschau 17:00',             array_slice( $mb['frames'] ?? [ [] ], -1 )[0]['t'] ?? 0, $q( 17, 0 ) );

echo "\nBright Sky: Daten veraltet (neueste Messung 2 h alt)\n" . str_repeat( '-', 74 ) . "\n";
// Raster-Basis 15:15, neueste Messung 13:20: mehr als 30 Minuten dahinter, die ganze Antwort taugt nicht.
$kb = fresh_bs( 51.71 );
$GLOBALS['http_routes'] = [ $BS => bs_body( bs_series( $q( 13, 0 ), $q( 17, 30 ), $q( 13, 20 ), $grid ), $bbox ), 'https://maps.dwd.de/' => png( 'dwd' ), 'https://tile.openstreetmap.org/' => png( 'osm' ) ];
check( 'Lauf klappt mit DWD',               NAWS_Radar::refresh( $kb, $now ), true );
$mb = NAWS_Radar_Store::manifest( $kb ) ?? [ 'frames' => [], 'delivered_by' => null ];
check( '1 Bright-Sky-Abruf, 13 DWD-Abrufe, delivered_by dwd', [ calls_to( $BS ), calls_to( 'https://maps.dwd.de/' ), $mb['delivered_by'] ?? null ], [ 1, 13, 'dwd' ] );
check( 'Bright Sky pausiert, DWD frei, still', [ isset( $GLOBALS['transients']['naws_radar_backoff_brightsky'] ), NAWS_Radar_Store::in_backoff( 'dwd' ), $GLOBALS['logged'] ], [ true, false, [] ] );

done();
