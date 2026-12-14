<?php
/**
 * Tests fuer NAWS_Radar_Store: Schluessel, Ablage, Manifest, Sperre,
 * Sperrfrist und das Loeschen alter Bilder (Frank, 13.10.2026: "alte Bilder
 * sollten auch wieder vom Server geloescht werden").
 *
 *   php tests/test-radar-store.php
 *
 * @package NAWS
 */
require_once __DIR__ . '/radar-stubs.php';
require_once dirname( __DIR__ ) . '/includes/class-naws-radar-store.php';

echo "\nSchluessel, Pfade, Saetze\n" . str_repeat( '-', 74 ) . "\n";
$k1 = NAWS_Radar_Store::key( 51.35, 12.37, 150, 'dwd' );
$k2 = NAWS_Radar_Store::key( 51.35, 12.37, 100, 'dwd' );
check( 'Schluessel: 12 Hex-Zeichen',       (bool) preg_match( '/^[a-f0-9]{12}$/', $k1 ), true );
check( 'anderes km, anderer Satz',          $k1 !== $k2, true );
check( 'gleiche Eingabe, gleicher Schluessel', NAWS_Radar_Store::key( 51.35, 12.37, 150, 'dwd' ), $k1 );
check( 'Ordner',                            NAWS_Radar_Store::dir( $k1 ), '/up/naws-radar/' . $k1 );
check( 'URL',                               NAWS_Radar_Store::url( $k1, 'frames/1.png' ), 'https://example.org/wp-content/uploads/naws-radar/' . $k1 . '/frames/1.png' );

$now = 1791900000;
NAWS_Radar_Store::remember( $k1, [ 'lat' => 51.35, 'lon' => 12.37, 'km' => 150, 'source' => 'dwd' ], $now );
check( 'Satz gemerkt',                      NAWS_Radar_Store::sets()[ $k1 ]['last_seen'] ?? null, $now );
NAWS_Radar_Store::remember( $k1, [ 'lat' => 51.35, 'lon' => 12.37, 'km' => 150, 'source' => 'dwd' ], $now + 600 );
check( 'innerhalb einer Stunde nicht neu geschrieben', NAWS_Radar_Store::sets()[ $k1 ]['last_seen'], $now );
NAWS_Radar_Store::remember( $k1, [ 'lat' => 51.35, 'lon' => 12.37, 'km' => 150, 'source' => 'dwd' ], $now + 3700 );
check( 'nach einer Stunde aufgefrischt',    NAWS_Radar_Store::sets()[ $k1 ]['last_seen'], $now + 3700 );

echo "\nAblage und Manifest\n" . str_repeat( '-', 74 ) . "\n";
check( 'noch kein Manifest',                NAWS_Radar_Store::manifest( $k1 ), null );
check( 'Bild ablegen',                      NAWS_Radar_Store::put( $k1, 'frames/1.png', 'PNG' ), true );
check( 'Bild ist da',                       NAWS_Radar_Store::has( $k1, 'frames/1.png' ), true );
$m = [ 'v' => 1, 'source' => 'dwd', 'updated' => $now, 'map' => [ 'tiles' => [ [ 'file' => 'map/10-1-2.png', 'left' => 0, 'top' => 0, 'size' => 10 ] ] ],
       'frames' => [ [ 't' => 1, 'forecast' => false, 'file' => 'frames/1.png' ], [ 't' => 2, 'forecast' => false, 'tiles' => [ [ 'file' => 'frames/2-7-1-1.png', 'left' => 0, 'top' => 0, 'size' => 1 ] ] ] ],
       'retired' => [] ];
check( 'Manifest schreiben',                NAWS_Radar_Store::save_manifest( $k1, $m ), true );
check( 'Manifest lesen',                    NAWS_Radar_Store::manifest( $k1 ), $m );
check( 'files_of: Bilder ohne Karte',       NAWS_Radar_Store::files_of( $m ), [ 'frames/1.png', 'frames/2-7-1-1.png' ] );
fs()->put_contents( NAWS_Radar_Store::dir( $k1 ) . '/manifest.json', '{kaputt' );
check( 'kaputtes Manifest gilt als keins',  NAWS_Radar_Store::manifest( $k1 ), null );

echo "\nprune(): voriger Satz bleibt 30 Minuten\n" . str_repeat( '-', 74 ) . "\n";
foreach ( [ 'frames/a.png', 'frames/b.png', 'frames/c.png' ] as $f ) { NAWS_Radar_Store::put( $k1, $f, 'x' ); }
$old = [ 'frames' => [ [ 't' => 1, 'file' => 'frames/a.png' ], [ 't' => 2, 'file' => 'frames/b.png' ] ], 'retired' => [] ];
$new = [ 'frames' => [ [ 't' => 2, 'file' => 'frames/b.png' ], [ 't' => 3, 'file' => 'frames/c.png' ] ] ];
$ret = NAWS_Radar_Store::prune( $k1, $old, $new, $now );
check( 'a ist ausgemustert, nicht geloescht', [ $ret, NAWS_Radar_Store::has( $k1, 'frames/a.png' ) ], [ [ 'frames/a.png' => $now ], true ] );
$ret = NAWS_Radar_Store::prune( $k1, $new + [ 'retired' => $ret ], $new, $now + 900 );
check( 'nach 15 min noch da',               NAWS_Radar_Store::has( $k1, 'frames/a.png' ), true );
$ret = NAWS_Radar_Store::prune( $k1, $new + [ 'retired' => $ret ], $new, $now + 1800 );
check( 'nach 30 min geloescht',             [ $ret, NAWS_Radar_Store::has( $k1, 'frames/a.png' ) ], [ [], false ] );
check( 'b und c bleiben',                   [ NAWS_Radar_Store::has( $k1, 'frames/b.png' ), NAWS_Radar_Store::has( $k1, 'frames/c.png' ) ], [ true, true ] );
$ret = NAWS_Radar_Store::prune( $k1, [ 'frames' => [ [ 'file' => 'frames/b.png' ] ], 'retired' => [ 'frames/c.png' => $now ] ], [ 'frames' => [ [ 'file' => 'frames/c.png' ] ] ], $now + 99999 );
check( 'wieder benutztes Bild wird nicht geloescht', [ NAWS_Radar_Store::has( $k1, 'frames/c.png' ), array_key_exists( 'frames/c.png', $ret ) ], [ true, false ] );

echo "\nPfadwaechter\n" . str_repeat( '-', 74 ) . "\n";
fs()->put_contents( '/up/wp-config.php', 'secret' );
fs()->put_contents( '/up/naws-radar/other.txt', 'o' );
check( 'put: ../x.png abgelehnt',           NAWS_Radar_Store::put( $k1, '../x.png', 'x' ), false );
check( 'put: /etc/x.png abgelehnt',         NAWS_Radar_Store::put( $k1, '/etc/x.png', 'x' ), false );
check( 'put: ungueltiger Schluessel',       NAWS_Radar_Store::put( '..', 'frames/a.png', 'x' ), false );
check( 'has: ../x.png',                     NAWS_Radar_Store::has( $k1, '../x.png' ), false );
check( 'has: /etc/x.png',                   NAWS_Radar_Store::has( $k1, '/etc/x.png' ), false );
NAWS_Radar_Store::delete_set( '' );
NAWS_Radar_Store::delete_set( '..' );
check( 'delete_set leer/..: nichts geloescht', [ fs()->exists( '/up/naws-radar/other.txt' ), fs()->exists( '/up/wp-config.php' ), NAWS_Radar_Store::has( $k1, 'frames/b.png' ) ], [ true, true, true ] );
$evil = [ 'frames' => [ [ 'file' => '../../wp-config.php' ] ], 'retired' => [ '../../wp-config.php' => 0, '../wp-config.php' => 0 ] ];
$ret  = NAWS_Radar_Store::prune( $k1, $evil, [ 'frames' => [] ], $now + 99999 );
check( 'feindliches Manifest loescht nichts', [ fs()->exists( '/up/wp-config.php' ), $ret ], [ true, [] ] );

echo "\nSperre und Sperrfrist\n" . str_repeat( '-', 74 ) . "\n";
check( 'erste Sperre klappt',               NAWS_Radar_Store::lock( $k1 ), true );
check( 'zweite nicht',                      NAWS_Radar_Store::lock( $k1 ), false );
NAWS_Radar_Store::unlock( $k1 );
check( 'nach unlock wieder',                NAWS_Radar_Store::lock( $k1 ), true );
NAWS_Radar_Store::unlock( $k1 );
check( 'keine Sperrfrist',                  NAWS_Radar_Store::in_backoff( 'dwd' ), false );
NAWS_Radar_Store::start_backoff( 'dwd', resp( 429, '', [ 'retry-after' => '120' ] ) );
check( '429: Sperrfrist',                   NAWS_Radar_Store::in_backoff( 'dwd' ), true );
check( '429: Retry-After 120 s',            $GLOBALS['transients']['naws_radar_backoff_dwd'][1], 120 );
check( 'andere Quelle frei',                NAWS_Radar_Store::in_backoff( 'rainviewer' ), false );
NAWS_Radar_Store::start_backoff( 'osm', new WP_Error( 'x', 'timeout' ) );
check( 'kein Netz: 5 min',                  $GLOBALS['transients']['naws_radar_backoff_osm'][1], 300 );
check( 'ins Protokoll',                     str_contains( implode( "\n", $GLOBALS['logged'] ), 'dwd request failed (429)' ), true );

echo "\nLangsamer Dienst: erst ab dem dritten Fehlschlag in Folge ins Protokoll\n" . str_repeat( '-', 74 ) . "\n";
$GLOBALS['transients'] = [];
$GLOBALS['logged']     = [];
$slow = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received' );
NAWS_Radar_Store::start_backoff( 'dwd', $slow );
check( '1. Zeitueberschreitung: Pause',     [ NAWS_Radar_Store::in_backoff( 'dwd' ), $GLOBALS['transients']['naws_radar_backoff_dwd'][1] ], [ true, 300 ] );
check( '1. Zeitueberschreitung: still',     $GLOBALS['logged'], [] );
NAWS_Radar_Store::start_backoff( 'dwd', $slow );
check( '2. Zeitueberschreitung: still',     $GLOBALS['logged'], [] );
NAWS_Radar_Store::start_backoff( 'dwd', $slow );
check( '3.: Meldung mit Zeitueberschreitung', $GLOBALS['logged'], [ 'dwd request timed out 3 times in a row, next attempt in 5 minute(s)' ] );
check( 'Zaehler bleibt einen Tag',          $GLOBALS['transients']['naws_radar_fails_dwd'], [ 3, DAY_IN_SECONDS ] );
NAWS_Radar_Store::end_streak( 'dwd' );
$GLOBALS['logged'] = [];
NAWS_Radar_Store::start_backoff( 'dwd', $slow );
check( 'nach einem Bild: wieder still',     $GLOBALS['logged'], [] );
NAWS_Radar_Store::start_backoff( 'osm', resp( 503, 'busy' ) );
NAWS_Radar_Store::start_backoff( 'osm', resp( 502, 'bad' ) );
check( '5xx zaehlt mit, je Quelle',         [ $GLOBALS['logged'], get_transient( 'naws_radar_fails_osm' ), get_transient( 'naws_radar_fails_dwd' ) ], [ [], 2, 1 ] );
NAWS_Radar_Store::start_backoff( 'osm', new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host: tile.openstreetmap.org' ) );
check( 'anderer Netzfehler: Text des Transports', $GLOBALS['logged'], [ 'osm request failed (cURL error 6: Could not resolve host: tile.openstreetmap.org) 3 times in a row, next attempt in 5 minute(s)' ] );
$GLOBALS['logged'] = [];
NAWS_Radar_Store::start_backoff( 'rainviewer', new WP_Error( 'x', '' ) );
NAWS_Radar_Store::start_backoff( 'rainviewer', new WP_Error( 'x', '' ) );
NAWS_Radar_Store::start_backoff( 'rainviewer', new WP_Error( 'x', '' ) );
check( 'ohne Text: no response',            $GLOBALS['logged'], [ 'rainviewer request failed (no response) 3 times in a row, next attempt in 5 minute(s)' ] );
$GLOBALS['logged'] = [];
NAWS_Radar_Store::start_backoff( 'rainviewer', resp( 403, 'nein' ) );
check( 'Abweisung (403) sofort, ohne Zaehler', [ $GLOBALS['logged'], get_transient( 'naws_radar_fails_rainviewer' ) ], [ [ 'rainviewer request failed (403), next attempt in 5 minute(s)' ], 3 ] );

// Bright Sky: die Meldung einer langen Stoerung hoechstens einmal je 24 Stunden.
$GLOBALS['logged'] = [];
$bs = new WP_Error( 'x', '' );
NAWS_Radar_Store::start_backoff( 'brightsky', $bs );
NAWS_Radar_Store::start_backoff( 'brightsky', $bs );
check( 'brightsky 1.+2. Fehler: still',      $GLOBALS['logged'], [] );
NAWS_Radar_Store::start_backoff( 'brightsky', $bs );
check( 'brightsky 3. Fehler: eine Zeile',    count( $GLOBALS['logged'] ), 1 );
foreach ( [ 4, 5, 6, 7 ] as $n ) { NAWS_Radar_Store::start_backoff( 'brightsky', $bs ); }
check( 'brightsky 4.-7. Fehler binnen 24 h: keine neue Zeile', count( $GLOBALS['logged'] ), 1 );
check( '... Pause und Zaehler laufen weiter', [ NAWS_Radar_Store::in_backoff( 'brightsky' ), get_transient( 'naws_radar_fails_brightsky' ) ], [ true, 7 ] );
delete_transient( 'naws_radar_logged_brightsky' ); // 24 Stunden sind um
NAWS_Radar_Store::start_backoff( 'brightsky', $bs );
check( 'brightsky nach 24 h: wieder eine Zeile', count( $GLOBALS['logged'] ), 2 );
NAWS_Radar_Store::end_streak( 'brightsky' );
$GLOBALS['logged'] = [];
foreach ( [ 1, 2, 3 ] as $n ) { NAWS_Radar_Store::start_backoff( 'brightsky', $bs ); }
check( 'nach einem Bild: 3. Fehler meldet wieder', count( $GLOBALS['logged'] ), 1 );
$GLOBALS['logged'] = [];
NAWS_Radar_Store::end_streak( 'dwd' );
foreach ( [ 1, 2, 3, 4, 5 ] as $n ) { NAWS_Radar_Store::start_backoff( 'dwd', $bs ); }
check( 'dwd unveraendert: ab dem 3. jeder Lauf',  count( $GLOBALS['logged'] ), 3 );

// DWD als Ersatz fuer Bright Sky: dieselbe 24-Stunden-Regel (Frank, 14.12.2026:
// 23 DWD-Warnungen in einer Nacht, als Bright Sky ausfiel).
$GLOBALS['logged'] = [];
NAWS_Radar_Store::end_streak( 'dwd' );
foreach ( [ 1, 2, 3, 4, 5, 6, 7 ] as $n ) { NAWS_Radar_Store::start_backoff( 'dwd', $bs, true ); }
check( 'dwd als Ersatz: eine Zeile in 24 h',      count( $GLOBALS['logged'] ), 1 );
check( '... mit Hinweis auf den Ersatz',          $GLOBALS['logged'][0] ?? '', 'dwd request failed (no response) 3 times in a row while standing in for Bright Sky, next attempt in 5 minute(s)' );
check( '... Pause und Zaehler laufen weiter',     [ NAWS_Radar_Store::in_backoff( 'dwd' ), get_transient( 'naws_radar_fails_dwd' ) ], [ true, 7 ] );
NAWS_Radar_Store::end_streak( 'dwd' );
$GLOBALS['logged'] = [];
foreach ( [ 1, 2, 3 ] as $n ) { NAWS_Radar_Store::start_backoff( 'dwd', $bs, true ); }
check( 'dwd als Ersatz nach einem Bild: 3. Fehler meldet wieder', count( $GLOBALS['logged'] ), 1 );
$GLOBALS['logged'] = [];
NAWS_Radar_Store::start_backoff( 'dwd', $bs );
check( 'dwd direkt gewaehlt: Ersatz-Sperre gilt nicht', count( $GLOBALS['logged'] ), 1 );
$GLOBALS['logged'] = [];
NAWS_Radar_Store::start_backoff( 'dwd', resp( 403, '' ), true );
check( 'dwd als Ersatz: Abweisung weiter sofort', $GLOBALS['logged'], [ 'dwd request failed (403), next attempt in 5 minute(s)' ] );

echo "\nNur ein direktes Dateisystem\n" . str_repeat( '-', 74 ) . "\n";
// Ein FTP-Dateisystem ohne Zugangsdaten ist nicht verbunden; es zu benutzen
// endet in einem TypeError (auch im taeglichen Cron-Lauf).
class Ftp_FS_Spy {
    public $method = 'ftpext';
    public $used   = [];
    public function __call( $name, $args ) { $this->used[] = $name; return false; }
}
$real = $GLOBALS['wp_filesystem'];
$spy  = new Ftp_FS_Spy();
$GLOBALS['wp_filesystem'] = $spy;
check( 'ftpext: put() verweigert',          NAWS_Radar_Store::put( $k1, 'frames/ftp.png', 'x' ), false );
check( 'ftpext: has() falsch, kein Fehler', NAWS_Radar_Store::has( $k1, 'frames/b.png' ), false );
check( 'ftpext: manifest() null',           NAWS_Radar_Store::manifest( $k1 ), null );
check( 'ftpext: cleanup() laeuft durch',    is_int( NAWS_Radar_Store::cleanup( $now ) ), true );
check( 'ftpext: nichts aufgerufen',         $spy->used, [] );
$GLOBALS['wp_filesystem'] = $real;
check( 'Fake_FS wieder in Gebrauch',        NAWS_Radar_Store::has( $k1, 'frames/b.png' ), true );

echo "\nAufraeumen\n" . str_repeat( '-', 74 ) . "\n";
NAWS_Radar_Store::remember( $k2, [ 'lat' => 51.35, 'lon' => 12.37, 'km' => 100, 'source' => 'dwd' ], $now );
NAWS_Radar_Store::put( $k2, 'frames/z.png', 'zz' );
$m2json = '{"frames":[{"t":1,"file":"frames/z.png"}],"retired":[]}';
fs()->put_contents( NAWS_Radar_Store::dir( $k2 ) . '/manifest.json', $m2json );
fs()->put_contents( '/up/naws-radar/verwaist/frames/q.png', 'q' );
check( 'Platzbedarf k2 (Bild + Manifest)',  NAWS_Radar_Store::usage( $k2 ), 2 + strlen( $m2json ) );
check( 'nach 6 Tagen nichts geloescht',     NAWS_Radar_Store::cleanup( $now + 6 * DAY_IN_SECONDS ), 1 ); // nur der verwaiste Ordner
check( 'verwaister Ordner weg',             fs()->exists( '/up/naws-radar/verwaist' ), false );
check( 'k2 noch da',                        NAWS_Radar_Store::has( $k2, 'frames/z.png' ), true );
check( 'nach 7 Tagen: k2 weg (k1 war spaeter gesehen)', NAWS_Radar_Store::cleanup( $now + 7 * DAY_IN_SECONDS ), 1 );
check( 'k2 aus der Option',                 isset( NAWS_Radar_Store::sets()[ $k2 ] ), false );
check( 'k2 Dateien weg',                    NAWS_Radar_Store::has( $k2, 'frames/z.png' ), false );
check( 'k1 bleibt',                         isset( NAWS_Radar_Store::sets()[ $k1 ] ), true );
NAWS_Radar_Store::put( $k1, 'frames/del.png', 'x' );
NAWS_Radar_Store::delete_files( $k1, [ '../x.png', 'frames/del.png' ] );
NAWS_Radar_Store::delete_files( '../bad', [ 'frames/del.png' ] );
check( 'delete_files: gueltige Datei geloescht', NAWS_Radar_Store::has( $k1, 'frames/del.png' ), false );
NAWS_Radar_Store::put( $k1, 'frames/del2.png', 'x' );
NAWS_Radar_Store::delete_files( 'ZZZ', [ 'frames/del2.png' ] );
check( 'delete_files: falscher Schluessel ignoriert', NAWS_Radar_Store::has( $k1, 'frames/del2.png' ), true );
NAWS_Radar_Store::delete_files( $k1, [ 'frames/del2.png' ] );

echo "\nTaeglich: verwaiste Radarbilder\n" . str_repeat( '-', 74 ) . "\n";
// Liegen gebliebene Dateien (z. B. ein abgebrochener Lauf), die kein
// Manifest kennt und die aelter als eine Stunde sind.
$sweep = $now + 7 * DAY_IN_SECONDS + 100;
$d1    = NAWS_Radar_Store::dir( $k1 );
NAWS_Radar_Store::save_manifest( $k1, [ 'frames' => [ [ 't' => 1, 'file' => 'frames/keep.png' ] ], 'retired' => [ 'frames/ret.png' => $sweep - 600 ] ] );
foreach ( [ 'frames/keep.png' => 7200, 'frames/ret.png' => 7200, 'frames/alt.png' => 7200, 'frames/neu.png' => 600, 'map/9-1-1.png' => 99999 ] as $f => $age ) {
    NAWS_Radar_Store::put( $k1, $f, 'x' );
    fs()->mtime[ $d1 . '/' . $f ] = $sweep - $age;
}
NAWS_Radar_Store::cleanup( $sweep );
check( 'verwaist und alt: geloescht',       NAWS_Radar_Store::has( $k1, 'frames/alt.png' ), false );
check( 'im Manifest: bleibt',               NAWS_Radar_Store::has( $k1, 'frames/keep.png' ), true );
check( 'ausgemustert: bleibt (Gnadenfrist)', NAWS_Radar_Store::has( $k1, 'frames/ret.png' ), true );
check( 'juenger als 1 h: bleibt (Lauf im Gang)', NAWS_Radar_Store::has( $k1, 'frames/neu.png' ), true );
check( 'Karte wird nicht gefegt',           NAWS_Radar_Store::has( $k1, 'map/9-1-1.png' ), true );
check( 'Manifest bleibt',                   is_array( NAWS_Radar_Store::manifest( $k1 ) ), true );

echo "\nTaeglich: ausgemusterte Bilder nach der Gnadenfrist\n" . str_repeat( '-', 74 ) . "\n";
// Ohne weiteren Seitenaufruf gibt es keine Erneuerung, die sie loescht.
NAWS_Radar_Store::save_manifest( $k1, [ 'frames' => [ [ 't' => 1, 'file' => 'frames/keep.png' ] ],
    'retired' => [ 'frames/ret.png' => $sweep - 1800, 'frames/jung.png' => $sweep - 600 ] ] );
NAWS_Radar_Store::put( $k1, 'frames/jung.png', 'x' );
NAWS_Radar_Store::lock( $k1 );
NAWS_Radar_Store::cleanup( $sweep );
check( 'Lauf im Gang: nichts angefasst',    NAWS_Radar_Store::has( $k1, 'frames/ret.png' ), true );
NAWS_Radar_Store::unlock( $k1 );
NAWS_Radar_Store::cleanup( $sweep );
$m1 = NAWS_Radar_Store::manifest( $k1 );
check( 'ausgemustert, Frist um: geloescht', NAWS_Radar_Store::has( $k1, 'frames/ret.png' ), false );
check( '... und aus dem Manifest',          array_keys( $m1['retired'] ?? [] ), [ 'frames/jung.png' ] );
check( 'ausgemustert, Frist laeuft: bleibt', NAWS_Radar_Store::has( $k1, 'frames/jung.png' ), true );
check( 'im Manifest: bleibt weiter',        NAWS_Radar_Store::has( $k1, 'frames/keep.png' ), true );
check( 'Sperre wieder frei',                NAWS_Radar_Store::lock( $k1 ), true );
NAWS_Radar_Store::unlock( $k1 );
set_transient( 'naws_radar_logged_dwd', 1, DAY_IN_SECONDS );
set_transient( 'naws_radar_logged_brightsky', 1, DAY_IN_SECONDS );
NAWS_Radar_Store::clear_all();
check( 'clear_all: Ordner leer',            fs()->exists( '/up/naws-radar' ), false );
check( 'clear_all: Option weg',             get_option( NAWS_Radar_Store::OPTION, 'weg' ), 'weg' );
check( 'clear_all: Sperrfristen weg',       NAWS_Radar_Store::in_backoff( 'dwd' ), false );
check( 'clear_all: Fehlerzaehler weg',      [ get_transient( 'naws_radar_fails_dwd' ), get_transient( 'naws_radar_fails_osm' ), get_transient( 'naws_radar_fails_rainviewer' ) ], [ false, false, false ] );
check( 'clear_all: 24-Stunden-Vermerke weg', [ get_transient( 'naws_radar_logged_dwd' ), get_transient( 'naws_radar_logged_brightsky' ) ], [ false, false ] );

done();
