<?php
/**
 * Render-Test der Cronjob-Hilfe (admin/views/partials/cron-help.php).
 *
 * Die Hilfe steht auf der Import-Seite, in den Einstellungen und im
 * Cron-Protokoll. Sie muss die echte Adresse der Website in die Befehle
 * setzen, jeden Befehl kopierbar machen und anzeigen, ob ein echter Cronjob
 * laeuft (DISABLE_WP_CRON + letzter Cron-Lauf des Plugins).
 *
 *   php tests/test-cron-help.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );
require_once __DIR__ . '/i18n-stubs.php';
$GLOBALS['tick'] = 0;
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
function site_url() { return 'https://wetter.example.org'; }
$GLOBALS['opts'] = [];
function get_option( $k, $d = false ) { return 'naws_last_cron_tick' === $k ? $GLOBALS['tick'] : ( $GLOBALS['opts'][ $k ] ?? $d ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function wp_kses_post( $s ) { return (string) $s; }
function wp_parse_args( $a, $d ) { return array_merge( $d, (array) $a ); }
function human_time_diff( $a, $b ) { return (int) round( abs( $b - $a ) / 60 ) . ' mins'; }
require_once __DIR__ . '/../includes/class-naws-cron.php';
require_once __DIR__ . '/../includes/class-naws-admin.php';

$passed = 0;
$failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}
function render( string $ctx ): string {
    $naws_cron_help_context = $ctx;
    ob_start();
    include __DIR__ . '/../admin/views/partials/cron-help.php';
    return ob_get_clean();
}
$has = fn( $h, $n ) => strpos( $h, $n ) !== false;

echo "\nCronjob-Hilfe\n" . str_repeat( '-', 74 ) . "\n";

$h = render( 'import' );
check( 'aufklappbar', $has( $h, '<details class="naws-cron-help"' ), true );
check( 'ID nach Ort', $has( $h, 'id="naws-cron-help-import"' ), true );
check( 'nennt DISABLE_WP_CRON', $has( $h, "define( 'DISABLE_WP_CRON', true );" ), true );
check( 'curl mit Site-Adresse', $has( $h, 'curl -s &quot;https://wetter.example.org/wp-cron.php?doing_wp_cron&quot; &gt;/dev/null 2&gt;&amp;1' ), true );
check( 'wget mit Site-Adresse', $has( $h, 'wget -q -O /dev/null &quot;https://wetter.example.org/wp-cron.php?doing_wp_cron&quot;' ), true );
check( 'Adresse allein', $has( $h, '>https://wetter.example.org/wp-cron.php?doing_wp_cron<' ), true );
check( 'vier Kopierknoepfe', substr_count( $h, 'naws-cron-copy' ), 4 );
// naws-copy-btn gehoert der Shortcode-Seite: dort absolut in die Ecke des
// Codeblocks gesetzt und mit eigenem Klick-Handler. Im Cron-Kasten lagen die
// Knoepfe so uebereinander in einer Ecke (dev 07.12.).
check( 'nicht die Klasse der Shortcode-Seite', substr_count( $h, 'naws-copy-btn' ), 0 );
$js = file_get_contents( __DIR__ . '/../assets/js/admin.js' );
check( 'Handler nur fuer Cron-Knoepfe', strpos( $js, "'.naws-copy-btn'" ) === false && strpos( $js, "'.naws-cron-copy'" ) !== false, true );
$css = file_get_contents( __DIR__ . '/../assets/css/admin.css' );
check( 'eigene Stilregeln', substr_count( $css, '.naws-cron-help .naws-cron-copy' ) >= 3, true );
check( 'Warnung erst Schritt 2', $has( $h, 'Set up step 2 first' ), true );
check( 'fuer jede Website empfohlen', $has( $h, 'recommended for every site' ), true );
check( 'cPanel + Plesk', $has( $h, 'cPanel' ) && $has( $h, 'Plesk' ), true );
check( 'keine Links zu Diensten', $has( $h, '<a ' ), false );
check( 'Status: ueber Besucher', $has( $h, 'naws-cron-state-visitors' ), true );

define( 'DISABLE_WP_CRON', true );
$GLOBALS['tick'] = time() - 180;
$h = render( 'settings' );
check( 'Status: echter Cronjob', $has( $h, 'naws-cron-state-real_ok' ), true );
check( 'Status: vor 3 Minuten', $has( $h, '3 mins' ), true );
check( 'ID Einstellungen', $has( $h, 'id="naws-cron-help-settings"' ), true );

$GLOBALS['tick'] = time() - 2400;
$h = render( 'cron-log' );
check( 'Status: haengt', $has( $h, 'naws-cron-state-real_stalled' ), true );
check( 'Status: 40 Minuten', $has( $h, '40 mins' ), true );

// Im Fehler-Backoff (60 min, gespeichert in Sekunden) ist ein 50 Minuten
// alter Lauf normal.
$GLOBALS['opts']['naws_polling_state'] = [ 'current_interval' => 3600 ];
$GLOBALS['tick'] = time() - 3000;
check( 'Backoff 60 min: kein Fehlalarm', $has( render( 'cron-log' ), 'naws-cron-state-real_ok' ), true );
// 600 = 10 Minuten (Sekunden!): ein 40 Minuten alter Lauf haengt.
$GLOBALS['opts']['naws_polling_state'] = [ 'current_interval' => 600 ];
$GLOBALS['tick'] = time() - 2400;
check( 'Intervall in Sekunden gelesen', $has( render( 'cron-log' ), 'naws-cron-state-real_stalled' ), true );
$GLOBALS['opts'] = [];

$GLOBALS['tick'] = 0;
check( 'Status: nie gelaufen', $has( render( 'cron-log' ), 'no cron call has arrived yet' ), true );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
