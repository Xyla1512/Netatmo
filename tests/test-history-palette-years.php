<?php
/**
 * Tests for the calendar years next to the year colors under Appearance.
 *
 * The preview counted backwards from a literal 2024, while the charts count
 * forwards from the oldest year with data. So the color shown for 2021 was
 * the one the charts gave to 2027. These tests hold both to the same sum:
 * PALETTE[(year - oldest year) % 15].
 *
 *   php tests/test-history-palette-years.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );

function get_option( $key, $default = false ) { return $default; }
require_once __DIR__ . '/i18n-stubs.php';
require_once __DIR__ . '/../includes/class-naws-fonts.php';
require_once __DIR__ . '/../includes/class-naws-colors.php';

$passed = 0;
$failed = 0;

function check( string $name, $got, $want ): void {
    global $passed, $failed;
    if ( $got === $want ) {
        $passed++;
        return;
    }
    $failed++;
    printf( "  FAIL  %s\n          erwartet %s, ist %s\n", $name, var_export( $want, true ), var_export( $got, true ) );
}

function range_of( ?string $from, ?string $to ): array {
    return [ 'date_begin' => $from, 'date_end' => $to ];
}

$now = (int) gmdate( 'Y' );

// ── Vom aeltesten Jahr mit Daten vorwaerts ───────────────────────────────
$l = NAWS_Colors::history_year_labels( range_of( '2024-03-01', '2026-12-26' ) );
check( 'fuenfzehn Eintraege, Schluessel 1 bis 15', array_keys( $l ), range( 1, 15 ) );
check( 'Farbe 1 ist das aelteste Jahr', $l[1], '2024' );
check( 'Farbe 4 ist 2027', $l[4], '2027' );
check( 'Farbe 15 ist 2038', $l[15], '2038' );

// ── Ohne Daten und mit unbrauchbarem Datum wie in den Diagrammen ─────────
check( 'leere Tabelle: aktuelles Jahr', NAWS_Colors::history_year_labels( range_of( null, null ) )[1], (string) $now );
check( 'keine Zeile: aktuelles Jahr', NAWS_Colors::history_year_labels( null )[1], (string) $now );
check( 'kaputtes Datum: letztes Jahr', NAWS_Colors::history_year_labels( range_of( '0000-00-00', '2026-01-01' ) )[1], '2026' );

// ── Mehr als fuenfzehn Jahre: die Farben wiederholen sich ────────────────
$l = NAWS_Colors::history_year_labels( range_of( '2010-01-01', '2026-12-26' ) );
check( 'Farbe 1 traegt beide Jahre', $l[1], '2010 / 2025' );
check( 'Farbe 2 auch', $l[2], '2011 / 2026' );
check( 'Farbe 3 nur eines', $l[3], '2012' );

// ── Dieselbe Rechnung wie die Diagramme, fuer jedes Jahr mit Daten ───────
$wrong = [];
for ( $y = 2010; $y <= 2026; $y++ ) {
    $slot = ( ( $y - 2010 ) % 15 ) + 1;
    if ( ! in_array( (string) $y, explode( ' / ', $l[ $slot ] ), true ) ) {
        $wrong[] = $y;
    }
}
check( 'jedes Jahr steht an der Farbe seines Diagramms', $wrong, [] );

// ── Die Seite benutzt sie, fuer Vorschau und Farbfelder ──────────────────
$view = (string) file_get_contents( __DIR__ . '/../admin/views/appearance.php' );
check( 'kein festes Jahr mehr in der Vorschau', strpos( $view, '2024 - $i' ), false );
check( 'Vorschau und Farbfelder nehmen die Jahre', substr_count( $view, 'esc_html( $naws_year_labels[ $i ] )' ), 2 );

printf( "\n%d ok, %d fehlgeschlagen\n", $passed, $failed );
exit( $failed ? 1 : 0 );
