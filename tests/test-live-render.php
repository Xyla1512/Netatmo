<?php
/**
 * Rendert templates/live.php gegen eine gemockte WordPress-Umgebung.
 *
 * Das Dashboard war die groesste Quelle offengelegter MAC-Adressen: die
 * Modul-IDs standen im JSON-Block als MODULE4_INFO.id, an jeder
 * Chart-Konfiguration und in der Zuordnungstabelle data-module4 — und von
 * dort schickte sie live-boot.js mit jedem Chart-Aufruf zurueck an
 * admin-ajax.php. Der Browser bekommt jetzt ueberall die oeffentliche
 * Referenz.
 *
 * Geprueft wird am erzeugten Markup, nicht an den Variablen davor: was
 * gemeint ist, ist genau das, was ein Besucher im Quelltext sieht.
 *
 * Die zweite Haelfte der Pruefungen ist die Gegenprobe — die Kacheln,
 * Charts und Ausblendschalter muessen unveraendert dieselben sein.
 *
 *   php tests/test-live-render.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'NAWS_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'NAWS_TABLE_READINGS', 'naws_readings' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['opts'] = [];
$GLOBALS['forecast_calls'] = 0;
$GLOBALS['mods'] = [
    [ 'module_id' => '70:ee:50:a9:5a:08', 'module_type' => 'NAMain',    'module_name' => 'Basis' ],
    [ 'module_id' => '02:00:00:a9:5a:08', 'module_type' => 'NAModule1', 'module_name' => 'Aussen' ],
    [ 'module_id' => '05:00:00:04:1c:2e', 'module_type' => 'NAModule2', 'module_name' => 'Wind' ],
    [ 'module_id' => '05:00:00:03:9d:88', 'module_type' => 'NAModule3', 'module_name' => 'Regen' ],
    [ 'module_id' => '03:00:00:0d:aa:ca', 'module_type' => 'NAModule4', 'module_name' => 'Gast' ],
    [ 'module_id' => '03:00:00:0e:21:72', 'module_type' => 'NAModule4', 'module_name' => 'Sleeping' ],
];

// ── Minimale WordPress-Oberflaeche ───────────────────────────────────────
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_js( $s ) { return $s; }
// Die Uebersetzungsfunktionen kommen aus dem gemeinsamen Stub: seit 1.9.9
// uebersetzt das Plugin ueber gettext und nicht mehr ueber NAWS_Lang.
require_once __DIR__ . '/i18n-stubs.php';
function wp_unique_id() { static $n = 0; return ++$n; }
function wp_create_nonce( $a ) { return 'nonce'; }
function admin_url( $p ) { return '/wp-admin/' . $p; }
function wp_json_encode( $d ) { return json_encode( $d ); }
function wp_kses( $s, $a ) { return $s; }
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
function get_bloginfo( $k ) { return 'Testseite'; }
function wp_timezone_string() { return 'Europe/Berlin'; }

class NAWS_Database {
    public static function get_modules( $active_only = false ) { return $GLOBALS['mods']; }
    public static function get_latest_readings( $module_id = null ) { return []; }
}
class NAWS_Colors {
    public static function get( $k ) { return '#000000'; }
}
class NAWS_Icons {
    public static function get_current_set() { return 'line'; }
    public static function get_set() { return [ 'temp' => '<svg></svg>' ]; }
}
class NAWS_Weather_State {
    public static function get_current() { return [ 'state' => '' ]; }
    public static function wmo_to_state( $c, $day = true ) { return ''; }
}
class NAWS_Weather_Icons {
    public static function render( $s, $px = 96 ) { return ''; }
    public static function render_inline( $s, $px = 28 ) { return ''; }
}
class NAWS_Forecast {
    // Eine Vorhersage liegt bereit — das Dashboard darf sie trotzdem nicht
    // anfragen, dafuer gibt es [naws_forecast]. Der Zaehler faellt auf,
    // sobald der Aufruf zurueckkommt.
    public static function get_forecast( $days ) {
        $GLOBALS['forecast_calls']++;
        return [ 'days' => [ [ 'date' => '2026-09-14', 'weathercode' => 1, 'temp_max' => 21.0, 'temp_min' => 12.0,
            'wind_max' => 18.0, 'wind_dir' => 270, 'precip_sum' => 0.0, 'precip_prob' => 5 ] ],
            'location_name' => 'Leipzig', 'fetched_at' => 1789300000, 'provider' => 'open_meteo' ];
    }
    public static function wmo_description( $c ) { return [ 'label' => 'klar' ]; }
    public static function is_today( $d ) { return false; }
    public static function weekday_short( $d ) { return 'Mo'; }
    public static function date_short( $d ) { return '14.09.'; }
}

// Der Drucktrend fragt zwei Werte ab; ohne Antwort meldet er "stabil".
class NAWS_Test_Wpdb {
    public $prefix = 'wp_';
    public function prepare( $q, ...$a ) { return $q; }
    public function get_var( $q ) { return null; }
    public function get_row( $q, $mode = null ) { return null; }
}
$GLOBALS['wpdb'] = new NAWS_Test_Wpdb();

require_once NAWS_PLUGIN_DIR . 'includes/class-naws-helpers.php';

$fail = 0;
function check( $name, $got, $want ) {
    global $fail;
    if ( $got === $want ) { printf( "  ok    %s\n", $name ); return; }
    $fail++;
    printf( "  FAIL  %s\n          erwartet %s\n          ist      %s\n",
        $name, var_export( $want, true ), var_export( $got, true ) );
}

function render( array $options ): string {
    $GLOBALS['opts'] = $options;
    $atts = [ 'title' => 'Wetter', 'refresh' => '60' ];
    ob_start();
    include NAWS_PLUGIN_DIR . 'templates/live.php';
    return ob_get_clean();
}

/** Findet jede MAC-Adresse im Markup. */
function macs( string $html ): array {
    preg_match_all( '/(?:[0-9a-f]{2}:){5}[0-9a-f]{2}/i', $html, $m );
    return array_values( array_unique( $m[0] ) );
}

/** Liest den JSON-Datenblock, aus dem live-boot.js bootet. */
function payload( string $html ): array {
    preg_match( '/data-naws="live"[^>]*>(.*?)<\/script>/s', $html, $m );
    return json_decode( $m[1] ?? '{}', true ) ?: [];
}

/** Liest ein data-Attribut vom Container. */
function attr( string $html, string $name ): ?string {
    return preg_match( '/ ' . $name . '="([^"]*)"/', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : null;
}

echo "\ntemplates/live.php\n" . str_repeat( '-', 70 ) . "\n";

$html = render( [] );
$data = payload( $html );

// ── Worum es geht ────────────────────────────────────────────────────────
check( 'keine MAC-Adresse im gerenderten Markup', macs( $html ), [] );

check( 'die Charts nennen ihr Modul als Referenz',
    array_values( array_unique( array_column( $data['CHART_CONFIGS'] ?? [], 'module_ref' ) ) ),
    [ 'outdoor', 'indoor', 'wind', 'rain', 'in-gast', 'in-sleeping' ] );

check( 'und tragen die module_id nicht mehr mit sich',
    array_column( $data['CHART_CONFIGS'] ?? [], 'module_id' ), [] );

check( 'die Zuordnung Modul -> Slug ist nach Referenz gefuehrt',
    json_decode( attr( $html, 'data-module4' ) ?? '{}', true ),
    [ 'in-gast' => 'gast', 'in-sleeping' => 'sleeping' ] );

check( 'MODULE4_INFO nennt nur noch den Anzeigenamen',
    array_keys( $data['MODULE4_INFO']['gast'] ?? [] ), [ 'name' ] );

check( 'data-indoor ist weg — es hat nie jemand gelesen',
    attr( $html, 'data-indoor' ), null );

// ── Die Vorhersage gehoert [naws_forecast] ───────────────────────────────
// Das Dashboard trug einen eigenen Abdruck der Vorhersage-Karten — dieselbe
// Sache noch einmal, mit eigenem Markup und eigenen CSS-Regeln. Wer sie
// unter dem Dashboard will, setzt den Shortcode darunter.
check( 'das Dashboard fragt keine Vorhersage mehr an',
    $GLOBALS['forecast_calls'], 0 );
check( 'und traegt keinen Vorhersage-Block im Markup',
    str_contains( $html, 'naws-fc-header' ), false );
$css = (string) file_get_contents( NAWS_PLUGIN_DIR . 'assets/css/frontend.css' );
check( 'frontend.css fuehrt die Regeln des alten Blocks nicht mehr',
    preg_match( '/naws-fcc|naws-live-forecast-grid|naws-fc-header|naws-fc-body-wrap/', $css ), 0 );

// ── Gegenprobe: es muss alles bleiben, wie es war ────────────────────────
check( 'dieselben Charts wie zuvor, in derselben Reihenfolge',
    array_column( $data['CHART_CONFIGS'] ?? [], 'key' ),
    [ 'Temperature', 'Humidity', 'Temperature_indoor', 'Humidity_indoor', 'Pressure', 'CO2', 'Noise',
      'WindStrength', 'GustStrength', 'Rain',
      'Temperature_gast', 'Humidity_gast', 'CO2_gast',
      'Temperature_sleeping', 'Humidity_sleeping', 'CO2_sleeping' ] );

check( 'jeder Chart weiss weiter, welchen Messwert er zieht',
    array_slice( array_column( $data['CHART_CONFIGS'] ?? [], 'param' ), 0, 7 ),
    [ 'Temperature', 'Humidity', 'Temperature', 'Humidity', 'Pressure', 'CO2', 'Noise' ] );

check( 'jeder Chart hat sein Canvas im Markup',
    substr_count( $html, 'class="naws-chart-card"' ), 16 );

$html = render( [ 'naws_live_hidden_charts' => [ 'Rain', 'CO2_gast' ] ] );
check( 'ausgeblendete Charts verschwinden weiterhin',
    array_column( payload( $html )['CHART_CONFIGS'] ?? [], 'key' ),
    [ 'Temperature', 'Humidity', 'Temperature_indoor', 'Humidity_indoor', 'Pressure', 'CO2', 'Noise',
      'WindStrength', 'GustStrength',
      'Temperature_gast', 'Humidity_gast',
      'Temperature_sleeping', 'Humidity_sleeping', 'CO2_sleeping' ] );

$html = render( [ 'naws_live_hidden_modules' => [ 'NAModule4_gast' ] ] );
check( 'ein abgeschaltetes Innenmodul nimmt seine Charts mit',
    array_values( array_filter( array_column( payload( $html )['CHART_CONFIGS'] ?? [], 'key' ),
        static function ( $k ) { return str_contains( $k, 'gast' ); } ) ),
    [] );

// Eine Station ohne Zusatzmodule ist der Normalfall: die meisten
// Installationen haben weder Wind- noch Regenmesser.
$GLOBALS['mods'] = [
    [ 'module_id' => '70:ee:50:a9:5a:08', 'module_type' => 'NAMain',    'module_name' => 'Basis' ],
    [ 'module_id' => '02:00:00:a9:5a:08', 'module_type' => 'NAModule1', 'module_name' => 'Aussen' ],
];
$html = render( [] );
check( 'auch die nackte Station zeigt keine MAC', macs( $html ), [] );
check( 'und zeichnet genau ihre sieben Charts',
    count( payload( $html )['CHART_CONFIGS'] ?? [] ), 7 );
check( 'ohne Innenmodul bleibt die Zuordnungstabelle leer',
    attr( $html, 'data-module4' ), '[]' );
check( 'ohne Anzeigenamen bleiben die festen Diagrammtitel',
    array_column( payload( $html )['CHART_CONFIGS'] ?? [], 'label' ),
    [ 'Temp. Outdoor', 'Humidity Outdoor', 'Temp. Base', 'Humidity Base', 'Pressure', 'CO₂ Base', 'Noise Base' ] );
check( 'und die festen Abzeichen',
    [ $data['I18N']['lbl_outdoor'] ?? null, $data['I18N']['lbl_base'] ?? null ], [ 'Outdoor', 'Base' ] );

// ── Anzeigenamen ersetzen "Outdoor" und "Base" — nur sie sind zu sehen ───
// Gesetzt auf der Modulseite; im Frontend darf neben ihnen weder der
// Netatmo-Name noch das feste Abzeichen stehen.
$GLOBALS['mods'][0]['custom_name'] = 'Wohnzimmer';
$GLOBALS['mods'][1]['custom_name'] = 'Garten';
$html  = render( [] );
$named = payload( $html );
check( 'die Diagrammtitel tragen den Anzeigenamen',
    array_column( $named['CHART_CONFIGS'] ?? [], 'label' ),
    [ 'Temp. Garten', 'Humidity Garten', 'Temp. Wohnzimmer', 'Humidity Wohnzimmer', 'Pressure', 'CO₂ Wohnzimmer', 'Noise Wohnzimmer' ] );
check( 'die Abzeichen der Karten ebenso',
    [ $named['I18N']['lbl_outdoor'] ?? null, $named['I18N']['lbl_base'] ?? null ], [ 'Garten', 'Wohnzimmer' ] );
check( 'weder Netatmo-Name noch festes Abzeichen im Markup',
    preg_match( '/\b(Aussen|Basis|Outdoor|Base)\b/', $html ), 0 );
unset( $GLOBALS['mods'][0]['custom_name'], $GLOBALS['mods'][1]['custom_name'] );

// ── Und das Skript, das diesen Block liest ───────────────────────────────
// Der Datenblock und live-boot.js sind zwei Haelften einer Absprache: was
// das Template nicht mehr schreibt, darf das Skript nicht mehr suchen, und
// was es an admin-ajax.php schickt, muss die Referenz sein. Ein Blick in
// die ausgelieferte Datei ist das Einzige, was das hier pruefen kann —
// aber er faellt auf, sobald jemand eine der beiden Haelften anfasst.
// Kommentarzeilen zaehlen nicht mit: dass dort steht, warum es die
// module_id nicht mehr gibt, ist der Sinn der Sache.
$js = (string) preg_replace( '/^\s*\/\/.*$/m', '',
    (string) file_get_contents( NAWS_PLUGIN_DIR . 'assets/js/live-boot.js' ) );
check( 'live-boot.js ordnet keinen Messwert mehr ueber eine module_id zu',
    str_contains( $js, 'r.module_id' ), false );
check( 'und schickt in keiner Anfrage eine',
    str_contains( $js, 'params.module_id' ), false );
check( 'es ordnet die Messwerte ueber die Referenz einem Innenmodul zu',
    str_contains( $js, 'MODULE4_SLUGS[r.module_ref]' ), true );
check( 'und fragt die Chartdaten mit der Referenz an',
    str_contains( $js, 'params.module_ref=' ), true );

// Eine Seite, die vor dem Update in einen Seitencache gelaufen ist, zeigt
// noch auf die alte Skript-Adresse — aber unter dieser Adresse liegt jetzt
// die neue Datei. Trifft ein leerer Browser-Cache darauf, liest das neue
// Skript ein altes Markup, in dem die Charts noch module_id heissen. Ohne
// diesen Rueckfall schickte es gar keinen Modulfilter, und der Server
// antwortete mit den Messwerten *aller* Module in einem Diagramm.
check( 'ein vor dem Update gecachtes Markup fuehrt nicht zu vermischten Charts',
    str_contains( $js, 'cfg.module_ref||cfg.module_id' ), true );

// Die Windkarte zeigt Netatmos Tagesmaximum der Boee als dritten Block;
// sein Text reist mit den anderen im I18N-Block (tests/test-gust-max.php
// prueft die Gegenrichtung: jeder Schluessel im Skript wird geliefert).
check( 'der Text fuer die Tagesboee reist im I18N-Block mit',
    isset( $data['I18N']['card_gust_max'] ), true );

echo str_repeat( '-', 70 ) . "\n";
echo $fail ? "$fail fehlgeschlagen\n\n" : "alles bestanden\n\n";
exit( $fail ? 1 : 0 );
