<?php
/**
 * Tests fuer Tageswerte (getmeasure scale=1day) im Abrufweg.
 *
 * Vergleich auf dev am 2026-12-07 (984 Tage, alle Module): 1day liefert fuer
 * Basis, Aussen-, Innenmodule und Regen dieselben Tageszeilen wie bisher die
 * selbst gemittelten Stundenwerte (Feuchte, Wind-Mittel, CO2 als ganze Zahl);
 * min_temp/max_temp kommen von Netatmo aus den feinen Werten. Nur die
 * Windrichtung ist bei 1day unbrauchbar (Median 14 Grad daneben) -- der
 * Windmesser bleibt bei 1hour.
 *
 * Dazu die Falle, die 1024-Tage-Abschnitte erst gefaehrlich machen: eine leere
 * Antwort rueckte bisher nur EINEN Tag vor. Ein Zeitraum vor der Inbetriebnahme
 * eines Moduls haette so bis zu 1024 Aufrufe gekostet.
 *
 *   php tests/test-importer-daily.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );

function get_option( $k, $d = false ) { return $GLOBALS['naws_test_options'][ $k ] ?? $d; }
function naws_timezone(): DateTimeZone { return new DateTimeZone( 'UTC' ); }
function is_wp_error( $x ) { return false; }

// Gestellte API: zeichnet jeden Aufruf auf und antwortet leer.
class NAWS_API {
    public static $calls = [];
    public static $replies = [];
    public function get_measure( $device_id, $module_id, $types, $date_begin, $date_end, $scale = '30min', $optimize = false, $limit = 1024, $real_time = false ) {
        self::$calls[] = compact( 'module_id', 'types', 'date_begin', 'date_end', 'scale', 'optimize', 'real_time' );
        return self::$replies ? array_shift( self::$replies ) : [];
    }
}

require_once __DIR__ . '/../includes/class-naws-importer-v2.php';

$passed = 0;
$failed = 0;

function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

echo "\nTageswerte im Abrufweg\n" . str_repeat( '-', 74 ) . "\n";

check( 'Wind bleibt Stunde',  NAWS_Importer::scale_for( 'NAModule2' ), '1hour' );
check( 'Aussen Tag',          NAWS_Importer::scale_for( 'NAModule1' ), '1day' );
check( 'Basis Tag',           NAWS_Importer::scale_for( 'NAMain' ),    '1day' );
check( 'Regen Tag',           NAWS_Importer::scale_for( 'NAModule3' ), '1day' );
check( 'Innen Tag',           NAWS_Importer::scale_for( 'NAModule4' ), '1day' );
check( 'Tage je Abschnitt 1day',  NAWS_Importer::days_per_chunk( '1day' ),  1024 );
check( 'Tage je Abschnitt 1hour', NAWS_Importer::days_per_chunk( '1hour' ), 40 );
$utc = new DateTimeZone( 'UTC' );
check( 'Tagesabschnitt 1024', NAWS_Importer::chunk_end( 0, 10**9, '1day', $utc ),  1024 * 86400 - 1 );
check( 'Stundenabschnitt 40', NAWS_Importer::chunk_end( 0, 10**9, '1hour', $utc ), 40 * 86400 - 1 );
check( 'Ende begrenzt',       NAWS_Importer::chunk_end( 0, 500, '1day', $utc ), 500 );
// Abschnitte in Kalendertagen der Zone, nicht in festen Sekunden: ueber eine
// Zeitumstellung hinweg endet ein Abschnitt trotzdem um Mitternacht (sonst
// teilt sich ein Tag auf zwei Abschnitte, und der zweite ueberschreibt ihn
// aus einer einzigen Stunde) und umfasst nie mehr als 1024 Mitternachten.
$ber  = new DateTimeZone( 'Europe/Berlin' );
$at   = fn( $s ) => ( new DateTimeImmutable( $s, $ber ) )->getTimestamp();
$loc  = fn( $ts ) => ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $ber )->format( 'Y-m-d H:i:s' );
check( 'Wind ueber Zeitumstellung endet um Mitternacht', $loc( NAWS_Importer::chunk_end( $at( '2026-10-01 00:00' ), 10**10, '1hour', $ber ) ), '2026-11-09 23:59:59' );
check( 'Tage Winter->Sommer: 1024 Mitternachten', $loc( NAWS_Importer::chunk_end( $at( '2024-01-01 00:00' ), 10**10, '1day', $ber ) ), '2026-10-20 23:59:59' );
$GLOBALS['naws_test_options']['naws_station_timezones'] = [ 'st' => 'Europe/Berlin' ];
check( 'Zone Tageswerte = Station', NAWS_Importer::bucket_zone( 'st', 'NAModule1' )->getName(), 'Europe/Berlin' );
check( 'Zone Wind = Website',       NAWS_Importer::bucket_zone( 'st', 'NAModule2' )->getName(), 'UTC' );
$b = NAWS_Importer::day_bounds( '2026-03-01', '2026-03-31', $ber );
check( 'Tagesgrenzen Beginn', $loc( $b[0] ), '2026-03-01 00:00:00' );
check( 'Tagesgrenzen Ende',   $loc( $b[1] ), '2026-03-31 23:59:59' );
check( 'Aussen holt min/max', NAWS_Importer::FETCH_TYPES['NAModule1'], [ 'Temperature', 'min_temp', 'max_temp', 'Humidity' ] );
// Basisstation: Innentemperatur kommt im selben Aufruf mit (fehlte seit 1.6.4,
// auf dev waren nur 99 von 984 Tagen aus dem Nachtlauf gefuellt).
check( 'Basis holt Temperatur', NAWS_Importer::FETCH_TYPES['NAMain'], [ 'Temperature', 'Pressure', 'Humidity' ] );
$cm = NAWS_Importer::map_to_columns( 'NAMain', [ 'Temperature' => [ 21.0, 22.0 ], 'Pressure' => [ 1012.0 ], 'Humidity' => [ 48.0 ] ] );
check( 'Basis: Innentemperatur', $cm['indoor_temp_avg'] ?? null, 21.5 );
check( 'Basis: Luftdruck bleibt', $cm['pressure_avg'], 1012.0 );
check( 'Basis: Innenfeuchte bleibt', $cm['indoor_humidity_avg'], 48.0 );

// Stations-Zeitzone: 2026-01-10 00:00 Europe/Berlin = 2026-01-09 23:00 UTC.
// Nach UTC zugeordnet waere es der 09.01. -- genau der Fehler, um den es geht.
$body = [ [ 'beg_time' => 1767999600, 'step_time' => 86400, 'value' => [ [ 3.4, -1.2, 7.9, 88 ] ] ] ];
$d = NAWS_Importer::parse_response( $body, [ 'Temperature', 'min_temp', 'max_temp', 'Humidity' ], new DateTimeZone( 'Europe/Berlin' ) );
check( 'Tag nach Stationszeit', array_keys( $d ), [ '2026-01-10' ] );
$c = NAWS_Importer::map_to_columns( 'NAModule1', $d['2026-01-10'] );
check( 'min aus min_temp',    $c['temp_min'], -1.2 );
check( 'max aus max_temp',    $c['temp_max'], 7.9 );
check( 'avg aus Temperature', $c['temp_avg'], 3.4 );
check( 'Feuchte',             $c['humidity_avg'], 88.0 );

// Stundenwerte ohne min_temp/max_temp: Rueckfall wie bisher.
$c2 = NAWS_Importer::map_to_columns( 'NAModule1', [ 'Temperature' => [ 1.0, 5.0 ] ] );
check( 'Rueckfall min', $c2['temp_min'], 1.0 );
check( 'Rueckfall max', $c2['temp_max'], 5.0 );

// Format ohne optimize (Zeitstempel als Schluessel) bleibt lesbar.
$d3 = NAWS_Importer::parse_response( [ '1767999600' => [ 1013.2, 51 ] ], [ 'Pressure', 'Humidity' ], new DateTimeZone( 'Europe/Berlin' ) );
check( 'Format A nach Stationszeit', array_keys( $d3 ), [ '2026-01-10' ] );

// Kompaktes Format ueber die Zeitumstellung (25.10.2026): drei Tageswerte ab
// Mitternacht 24.10. Berliner Sommerzeit muessen auf 24., 25., 26. landen.
$beg = ( new DateTimeImmutable( '2026-10-24 00:00:00', new DateTimeZone( 'Europe/Berlin' ) ) )->getTimestamp();
$d4  = NAWS_Importer::parse_response( [ [ 'beg_time' => $beg, 'step_time' => 86400, 'value' => [ [ 1 ], [ 2 ], [ 3 ] ] ] ], [ 'sum_rain' ], new DateTimeZone( 'Europe/Berlin' ) );
check( 'Zeitumstellung verschiebt keinen Tag', array_keys( $d4 ), [ '2026-10-24', '2026-10-25', '2026-10-26' ] );

// Leere Antwort: ein Aufruf, weiter zum Abschnittsende.
NAWS_API::$calls = [];
$r = NAWS_Importer::fetch_chunk( '70:ee', '02:00', 'NAModule1', 0, 2000 * 86400 );
check( 'leer: weiter zum Abschnittsende', $r['next_begin'], 1024 * 86400 );
check( 'leer: genau ein Aufruf', count( NAWS_API::$calls ), 1 );
check( 'Skala 1day',     NAWS_API::$calls[0]['scale'], '1day' );
check( 'real_time an',   NAWS_API::$calls[0]['real_time'], true );
check( 'optimize aus (jeder Wert mit eigenem Zeitstempel)', NAWS_API::$calls[0]['optimize'], false );
check( 'Abschnitt 1024', NAWS_API::$calls[0]['date_end'], 1024 * 86400 - 1 );

// Leerer letzter Abschnitt: fertig.
$r = NAWS_Importer::fetch_chunk( '70:ee', '02:00', 'NAModule1', 0, 10 * 86400 );
check( 'leer am Ende: fertig', $r['next_begin'], null );

// Wind: Stundenwerte, 40 Tage, ohne optimize/real_time wie bisher.
NAWS_API::$calls = [];
NAWS_Importer::fetch_chunk( '70:ee', '06:00', 'NAModule2', 0, 2000 * 86400 );
check( 'Wind 1hour',          NAWS_API::$calls[0]['scale'], '1hour' );
check( 'Wind 40 Tage',        NAWS_API::$calls[0]['date_end'], 40 * 86400 - 1 );
check( 'Wind ohne real_time', NAWS_API::$calls[0]['real_time'], false );

// Wind vor Inbetriebnahme: ein leerer 40-Tage-Abschnitt loest EINE Tagesabfrage
// aus, die den ersten Tag mit Wind findet -- statt Dutzender leerer Abschnitte.
NAWS_API::$calls   = [];
NAWS_API::$replies = [ [], [ (string) ( 500 * 86400 ) => [ 3.2 ], (string) ( 501 * 86400 ) => [ 2.0 ] ] ];
$r = NAWS_Importer::fetch_chunk( '70:ee', '06:00', 'NAModule2', 0, 2000 * 86400 );
check( 'Wind leer: Suche nach erstem Tag', count( NAWS_API::$calls ), 2 );
check( 'Suche per Tageswerte', [ NAWS_API::$calls[1]['scale'], NAWS_API::$calls[1]['types'] ], [ '1day', [ 'WindStrength' ] ] );
check( 'Suche ab Abschnittsende', NAWS_API::$calls[1]['date_begin'], 40 * 86400 );
check( 'Suche hoechstens 1024 Tage', NAWS_API::$calls[1]['date_end'], ( 40 + 1024 ) * 86400 - 1 );
check( 'springt zum ersten Windtag', $r['next_begin'], 500 * 86400 );

NAWS_API::$calls   = [];
NAWS_API::$replies = [ [], [] ];
$r = NAWS_Importer::fetch_chunk( '70:ee', '06:00', 'NAModule2', 0, 2000 * 86400 );
check( 'Suche leer: hinter den Suchbereich', $r['next_begin'], ( 40 + 1024 ) * 86400 );

NAWS_API::$calls   = [];
NAWS_API::$replies = [ [] ];
$r = NAWS_Importer::fetch_chunk( '70:ee', '06:00', 'NAModule2', 0, 30 * 86400 );
check( 'letzter Windabschnitt leer: keine Suche', [ count( NAWS_API::$calls ), $r['next_begin'] ], [ 1, null ] );

NAWS_API::$calls   = [];
NAWS_API::$replies = [ [] ];
NAWS_Importer::fetch_chunk( '70:ee', '02:00', 'NAModule1', 0, 2000 * 86400 );
check( 'Tageswerte leer: keine Suche', count( NAWS_API::$calls ), 1 );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
