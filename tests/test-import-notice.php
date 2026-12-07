<?php
/**
 * Tests fuer den Admin-Hinweis zum Hintergrund-Import und die Cronjob-Befehle.
 *
 * Der Import laeuft im Hintergrund weiter, auch wenn niemand die Import-Seite
 * offen hat. Haelt er an, muss das auf jeder Admin-Seite auffallen (mit Modul
 * und Datum); ist er fertig, gibt es einmal eine wegklickbare Erfolgsmeldung.
 *
 *   php tests/test-import-notice.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/i18n-stubs.php';
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
require_once __DIR__ . '/../includes/class-naws-admin.php';

$passed = 0;
$failed = 0;
function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) { $passed++; printf( "  ok    %s\n", $name ); return; }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

echo "\nCronjob-Befehle\n" . str_repeat( '-', 74 ) . "\n";
$c = NAWS_Admin::cron_commands( 'https://example.com' );
// Adresse in Anfuehrungszeichen: das ? ist sonst in manchen Shells ein Platzhalter.
check( 'curl', $c['curl'], 'curl -s "https://example.com/wp-cron.php?doing_wp_cron" >/dev/null 2>&1' );
check( 'wget', $c['wget'], 'wget -q -O /dev/null "https://example.com/wp-cron.php?doing_wp_cron"' );
check( 'url',  $c['url'],  'https://example.com/wp-cron.php?doing_wp_cron' );
check( 'Unterordner mit Schraegstrich', NAWS_Admin::cron_commands( 'https://example.com/wp/' )['url'], 'https://example.com/wp/wp-cron.php?doing_wp_cron' );

echo "\nAdmin-Hinweis zum Import\n" . str_repeat( '-', 74 ) . "\n";
$base = [ 'inserted' => 812, 'message' => '', 'notice_seen' => false ];
$h = NAWS_Admin::import_notice( [ 'status' => 'halted', 'message' => 'Wind from 2025-03-14 not loaded' ] + $base );
check( 'halted Hinweis', $h['type'], 'warning' );
check( 'halted nicht wegklickbar', $h['dismissible'], false );
check( 'halted nennt Modul + Datum', strpos( $h['text'], 'Wind from 2025-03-14' ) !== false, true );
$d = NAWS_Admin::import_notice( [ 'status' => 'done', 'notice_seen' => false ] + $base );
check( 'done einmal',    $d['dismissible'], true );
check( 'done Erfolg',    $d['type'], 'success' );
check( 'done nennt Tage', strpos( $d['text'], '812' ) !== false, true );
check( 'done gesehen',   NAWS_Admin::import_notice( [ 'status' => 'done', 'notice_seen' => true ] + $base ), null );
check( 'laeuft: nichts', NAWS_Admin::import_notice( [ 'status' => 'running' ] + $base ), null );
check( 'abgebrochen: nichts', NAWS_Admin::import_notice( [ 'status' => 'cancelled' ] + $base ), null );
check( 'kein Auftrag: nichts', NAWS_Admin::import_notice( null ), null );

printf( "\n  %d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
