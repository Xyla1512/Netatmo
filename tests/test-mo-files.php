<?php
/**
 * Prueft die mitgelieferten .mo so, wie WordPress sie liest.
 *
 * 1.9.9 hat zwei .mo ausgeliefert, die WordPress **nie gelesen hat**.
 * MO::import_from_reader() rechnet den Kopf nach und gibt bei der kleinsten
 * Unstimmigkeit `false` zurueck — ohne Meldung, ohne Log, ohne sichtbaren
 * Unterschied ausser dem, dass alles englisch bleibt. Der Fehler war die
 * Adresse der Hashtabelle: dort stand die Dateigroesse statt der Stelle
 * direkt hinter der zweiten Indextabelle.
 *
 * Aufgefallen ist es nur, weil auf der Testinstallation ein Sprachpaket von
 * wordpress.org lag, das die Luecke verdeckte. Ohne Paket — und fuer
 * Norwegisch gibt es keins — bekommt der Leser englischen Text.
 *
 * Deshalb pruefen die Faelle unten den Kopf **mit derselben Rechnung wie
 * WordPress**, nicht mit einem eigenen, nachsichtigeren Leser.
 *
 *   php tests/test-mo-files.php
 *
 * @package NAWS
 */

define( 'ABSPATH', __DIR__ );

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

/**
 * Der Kopf einer .mo, gelesen und geprueft wie in wp-includes/pomo/mo.php.
 *
 * @return array{ok:bool,grund:string,total:int}
 */
function mo_kopf( string $pfad ): array {
    $bin = (string) file_get_contents( $pfad );
    if ( strlen( $bin ) < 28 ) {
        return [ 'ok' => false, 'grund' => 'kuerzer als ein Kopf', 'total' => 0 ];
    }

    $magie = unpack( 'V', substr( $bin, 0, 4 ) )[1];
    if ( 0x950412de !== $magie && 0xde120495 !== $magie ) {
        return [ 'ok' => false, 'grund' => 'Magie stimmt nicht', 'total' => 0 ];
    }
    $f = 0x950412de === $magie ? 'V' : 'N';

    $h = unpack( "{$f}rev/{$f}total/{$f}orig/{$f}trans/{$f}hlen/{$f}haddr", substr( $bin, 4, 24 ) );
    if ( 0 !== $h['rev'] ) {
        return [ 'ok' => false, 'grund' => 'Revision ist nicht 0', 'total' => $h['total'] ];
    }
    // Genau diese beiden Rechnungen macht WordPress, und genau die zweite
    // ist 1.9.9 durchgefallen.
    if ( $h['trans'] - $h['orig'] !== $h['total'] * 8 ) {
        return [ 'ok' => false, 'grund' => 'Indextabelle der Originale hat die falsche Laenge', 'total' => $h['total'] ];
    }
    if ( $h['haddr'] - $h['trans'] !== $h['total'] * 8 ) {
        return [ 'ok' => false, 'grund' => 'hash_addr zeigt nicht hinter die zweite Indextabelle', 'total' => $h['total'] ];
    }
    if ( $h['haddr'] + $h['hlen'] * 4 > strlen( $bin ) ) {
        return [ 'ok' => false, 'grund' => 'Zeichenketten beginnen hinter dem Dateiende', 'total' => $h['total'] ];
    }

    return [ 'ok' => true, 'grund' => '', 'total' => $h['total'] ];
}

/** Liest eine .mo zu [ "ctx\4msgid" => msgstr ]. */
function mo_lesen( string $pfad ): array {
    $bin = (string) file_get_contents( $pfad );
    $f   = 0x950412de === unpack( 'V', substr( $bin, 0, 4 ) )[1] ? 'V' : 'N';
    $n   = unpack( $f, substr( $bin,  8, 4 ) )[1];
    $oi  = unpack( $f, substr( $bin, 12, 4 ) )[1];
    $si  = unpack( $f, substr( $bin, 16, 4 ) )[1];

    $out = [];
    for ( $i = 0; $i < $n; $i++ ) {
        $lo = unpack( $f, substr( $bin, $oi + $i * 8, 4 ) )[1];
        $po = unpack( $f, substr( $bin, $oi + $i * 8 + 4, 4 ) )[1];
        $ls = unpack( $f, substr( $bin, $si + $i * 8, 4 ) )[1];
        $ps = unpack( $f, substr( $bin, $si + $i * 8 + 4, 4 ) )[1];
        $out[ substr( $bin, $po, $lo ) ] = substr( $bin, $ps, $ls );
    }

    return $out;
}

$wurzel   = dirname( __DIR__ );
$sprachen = [ 'de_DE', 'nb_NO' ];

echo "\nWordPress kann die mitgelieferten Kataloge lesen\n" . str_repeat( '-', 74 ) . "\n";

foreach ( $sprachen as $locale ) {
    $pfad = $wurzel . '/languages/xtx-integration-for-netatmo-' . $locale . '.mo';
    check( "$locale ist vorhanden", is_file( $pfad ), true );
    $kopf = mo_kopf( $pfad );
    check( "$locale hat einen Kopf, den WordPress annimmt" . ( $kopf['ok'] ? '' : " ({$kopf['grund']})" ), $kopf['ok'], true );
    // Ein Katalog mit einer Handvoll Eintraege waere ein Baufehler, kein Katalog.
    check( "$locale traegt mehr als 500 Eintraege", $kopf['total'] > 500, true );
}

echo "\nUnd es steht auch etwas drin\n" . str_repeat( '-', 74 ) . "\n";

$de = mo_lesen( $wurzel . '/languages/xtx-integration-for-netatmo-de_DE.mo' );
check( 'de_DE: der Kopfeintrag ist dabei', isset( $de[''] ), true );
check( 'de_DE: Pressure ist uebersetzt', $de['Pressure'] ?? '', 'Luftdruck' );
check( 'de_DE: keine leere Uebersetzung', count( array_filter( $de, fn( $t, $k ) => '' === $t && '' !== $k, ARRAY_FILTER_USE_BOTH ) ), 0 );

// Deutsch und Norwegisch sind zweimal durcheinandergeraten: einmal beim
// Import nach translate.wordpress.org, wo 199 norwegische Saetze im
// deutschen Projekt landeten. Der Ring auf dem a und der Strich durch das o
// kommen im Deutschen nicht vor — ausser im Ø, das hier als Mittelwert-
// Zeichen in zwei Spaltenkoepfen steht.
$nordisch = [];
foreach ( $de as $k => $t ) {
    if ( '' === $t ) {
        continue;
    }
    if ( preg_match( '/[\x{00E5}\x{00F8}\x{00C5}]/u', $t ) ) {
        $nordisch[] = $k;
    }
}
check( 'de_DE: keine norwegischen Sonderzeichen', $nordisch, [] );

// Ein Platzhalter, der beim Uebersetzen verlorengeht, wird zur Luecke im
// Satz — aus "(HTTP %s)" wird "(HTTP)" und die Zahl fehlt ersatzlos. Die
// Reihenfolge darf sich aendern, dafuer gibt es %1$s und %2$s; die Menge
// nicht. Geprueft wird beides, was ausgeliefert wird.
/** Die Platzhalter einer Zeichenkette, als Menge. */
function platzhalter( string $s ): array {
    preg_match_all( '/%(?:\d+\$)?[sd]/', $s, $m );
    $p = array_map( fn( $x ) => preg_replace( '/\d+\$/', '', $x ), $m[0] );
    sort( $p );
    return $p;
}

foreach ( [ 'de_DE', 'nb_NO' ] as $locale ) {
    $katalog = mo_lesen( $wurzel . '/languages/xtx-integration-for-netatmo-' . $locale . '.mo' );
    $verloren = [];
    foreach ( $katalog as $k => $t ) {
        if ( '' === $k || '' === $t ) {
            continue;
        }
        // Der Schluessel kann einen Kontext tragen; der zaehlt nicht mit.
        $msgid = str_contains( $k, "\x04" ) ? substr( $k, strpos( $k, "\x04" ) + 1 ) : $k;
        if ( platzhalter( $msgid ) !== platzhalter( $t ) ) {
            $verloren[] = $msgid;
        }
    }
    check( "$locale: jede Uebersetzung behaelt ihre Platzhalter", $verloren, [] );
}

// Jeder Plural-Eintrag in diesem Katalog wird einzeln entkoppelt geprueft.
// Ein nicht-leerer Platzhalter-Test allein wuerde auch dann bestehen, wenn
// Einzahl und Mehrzahl vertauscht, verdoppelt oder das \0 im Original ganz
// fehlen wuerde (so wie vor der make_mo.php-Reparatur) -- deshalb hier
// gezielt jeden Eintrag entkoppeln und Reihenfolge sowie Anzahl der Formen
// pruefen, statt nur "steht irgendwas Passendes drin". Seit der Windrose
// (Task 11) gibt es zwei unabhaengige Plural-Originale in diesem Katalog:
// das aeltere "%d day"/"%d days" und "last %d day"/"last %d days" aus dem
// Zeitraum-Umschalter. Seit den E-Mail-Benachrichtigungen (Task 8) kommen
// drei weitere hinzu: "%d warning"/"%d all-clear" aus der Zusammenfassung
// einer Mail und "%d invalid address was dropped." aus der Empfaenger-Liste.
// Seit der Sparkline (Plan 2026-09-26, Task 11) kommt "%d hour"/"%d hours"
// aus dem Zeitraum-Text der Sparkline hinzu. Seit der Sparkline-Kachel und
// dem Monatsblock (Plan 2026-09-26-sparkline-tiles, Task 3) kommen drei
// weitere hinzu: "%1$s in %2$d hour"/"%1$s in %2$d hours" und
// "%1$s in %2$d day"/"%1$s in %2$d days" aus dem Achsentext der Kachel,
// "Rain in %d day"/"Rain in %d days" aus dem Regen-Label des Monatsblocks.
echo "\nPlural-Eintraege sind richtig kompiliert\n" . str_repeat( '-', 74 ) . "\n";

$plural_formen = [
    "%d day\0%d days"           => [
        'de_DE' => [ '%d Tag', '%d Tage' ],
        'nb_NO' => [ '%d dag', '%d dager' ],
    ],
    "last %d day\0last %d days" => [
        'de_DE' => [ 'letzter %d Tag', 'letzte %d Tage' ],
        'nb_NO' => [ 'siste %d dag', 'siste %d dager' ],
    ],
    "%d warning\0%d warnings"   => [
        'de_DE' => [ '%d Warnung', '%d Warnungen' ],
        'nb_NO' => [ '%d varsel', '%d varsler' ],
    ],
    "%d all-clear\0%d all-clears" => [
        'de_DE' => [ '%d Entwarnung', '%d Entwarnungen' ],
        'nb_NO' => [ '%d friskmelding', '%d friskmeldinger' ],
    ],
    "%d invalid address was dropped.\0%d invalid addresses were dropped." => [
        'de_DE' => [ '%d ungültige Adresse wurde verworfen.', '%d ungültige Adressen wurden verworfen.' ],
        'nb_NO' => [ '%d ugyldig adresse ble forkastet.', '%d ugyldige adresser ble forkastet.' ],
    ],
    "%d hour\0%d hours"         => [
        'de_DE' => [ '%d Stunde', '%d Stunden' ],
        'nb_NO' => [ '%d time', '%d timer' ],
    ],
    "%1\$s in %2\$d hour\0%1\$s in %2\$d hours" => [
        'de_DE' => [ '%1$s in %2$d Stunde', '%1$s in %2$d Stunden' ],
        'nb_NO' => [ '%1$s på %2$d time', '%1$s på %2$d timer' ],
    ],
    "%1\$s in %2\$d day\0%1\$s in %2\$d days" => [
        'de_DE' => [ '%1$s in %2$d Tag', '%1$s in %2$d Tagen' ],
        'nb_NO' => [ '%1$s på %2$d døgn', '%1$s på %2$d døgn' ],
    ],
    "Rain in %d day\0Rain in %d days" => [
        'de_DE' => [ 'Regen in %d Tag', 'Regen in %d Tagen' ],
        'nb_NO' => [ 'Nedbør på %d døgn', 'Nedbør på %d døgn' ],
    ],
    // Monatsrueckblick: Kennzahlen unter den Kacheln.
    "%d rain day\0%d rain days" => [
        'de_DE' => [ '%d Regentag', '%d Regentage' ],
        'nb_NO' => [ '%d regndag', '%d regndager' ],
    ],
    "%d frost day\0%d frost days" => [
        'de_DE' => [ '%d Frosttag', '%d Frosttage' ],
        'nb_NO' => [ '%d frostdag', '%d frostdager' ],
    ],
    "%d summer day\0%d summer days" => [
        'de_DE' => [ '%d Sommertag', '%d Sommertage' ],
        'nb_NO' => [ '%d sommerdag', '%d sommerdager' ],
    ],
    // Import-Seite und Dashboard: frueher fest auf Deutsch (2026-12-08).
    "%s entry\0%s entries" => [
        'de_DE' => [ '%s Eintrag', '%s Einträge' ],
        'nb_NO' => [ '%s oppføring', '%s oppføringer' ],
    ],
    "%d module processed.\0%d modules processed." => [
        'de_DE' => [ '%d Modul verarbeitet.', '%d Module verarbeitet.' ],
        'nb_NO' => [ '%d modul behandlet.', '%d moduler behandlet.' ],
    ],
    "%1\$d module processed — errors: %2\$s\0%1\$d modules processed — errors: %2\$s" => [
        'de_DE' => [ '%1$d Modul verarbeitet — Fehler: %2$s', '%1$d Module verarbeitet — Fehler: %2$s' ],
        'nb_NO' => [ '%1$d modul behandlet — feil: %2$s', '%1$d moduler behandlet — feil: %2$s' ],
    ],
    "%s reading\0%s readings" => [
        'de_DE' => [ '%s Messung', '%s Messungen' ],
        'nb_NO' => [ '%s måling', '%s målinger' ],
    ],
    "Wind rose, %1\$s: %2\$s reading, main direction %3\$s (%4\$s).\0Wind rose, %1\$s: %2\$s readings, main direction %3\$s (%4\$s)." => [
        'de_DE' => [ 'Windrose, %1$s: %2$s Messung, Hauptrichtung %3$s (%4$s).', 'Windrose, %1$s: %2$s Messungen, Hauptrichtung %3$s (%4$s).' ],
        'nb_NO' => [ 'Vindrose, %1$s: %2$s måling, hovedretning %3$s (%4$s).', 'Vindrose, %1$s: %2$s målinger, hovedretning %3$s (%4$s).' ],
    ],
    "Calm the whole time: %1\$s reading, below %2\$s.\0Calm the whole time: %1\$s readings, all below %2\$s." => [
        'de_DE' => [ 'Die ganze Zeit Windstille: %1$s Messung, unter %2$s.', 'Die ganze Zeit Windstille: %1$s Messungen, alle unter %2$s.' ],
        'nb_NO' => [ 'Vindstille hele tiden: %1$s måling, under %2$s.', 'Vindstille hele tiden: %1$s målinger, alle under %2$s.' ],
    ],
];

foreach ( $plural_formen as $plural_original => $je_sprache ) {
    foreach ( $je_sprache as $locale => $formen ) {
        [ $einzahl, $mehrzahl ] = $formen;
        $katalog = mo_lesen( $wurzel . '/languages/xtx-integration-for-netatmo-' . $locale . '.mo' );

        // Existiert dieser Schluessel ueberhaupt, steht schon fest, dass das
        // Original als "singular\0plural" in genau dieser Reihenfolge kompiliert
        // wurde -- ein vertauschtes oder fehlendes \0 waere ein anderer Schluessel.
        check( "$locale: Original \"" . str_replace( "\0", '\\0', $plural_original ) . '" ist als Plural-Eintrag vorhanden', isset( $katalog[ $plural_original ] ), true );

        $uebersetzung = $katalog[ $plural_original ] ?? '';
        $teile        = explode( "\0", $uebersetzung );
        check( "$locale: Uebersetzung zerfaellt in genau zwei Formen ($plural_original)", count( $teile ), 2 );
        check( "$locale: msgstr[0] ist die Einzahl ($einzahl)", $teile[0] ?? null, $einzahl );
        check( "$locale: msgstr[1] ist die Mehrzahl ($mehrzahl)", $teile[1] ?? null, $mehrzahl );
    }
}

// Dieser Katalog kennt nur die oben aufgefuehrten Plural-Originale -- ein
// weiteres, unerwartetes eingebettetes \0 im Original waere ein Zeichen,
// dass make_mo.php wieder Formen verwechselt oder Eintraege zusammengeworfen
// hat.
$erlaubte_plurale = array_keys( $plural_formen );
foreach ( [ 'de_DE', 'nb_NO' ] as $locale ) {
    $katalog          = mo_lesen( $wurzel . '/languages/xtx-integration-for-netatmo-' . $locale . '.mo' );
    $unerwartet       = [];
    foreach ( $katalog as $original => $t ) {
        if ( ! in_array( $original, $erlaubte_plurale, true ) && str_contains( $original, "\0" ) ) {
            $unerwartet[] = $original;
        }
    }
    check( "$locale: keine unerwarteten weiteren Plural-Eintraege im Katalog", $unerwartet, [] );
}

echo "\n" . str_repeat( '-', 74 ) . "\n";
printf( "%d bestanden, %d fehlgeschlagen\n\n", $passed, $failed );
exit( $failed > 0 ? 1 : 0 );
