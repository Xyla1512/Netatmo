# Shortcode-Seite als Akkordeon – Kurzentwurf

Stand 12.12.2026, mit Frank abgestimmt („B“, „ja passt“).

## Warum

Die Shortcode-Referenz (`admin/views/shortcodes.php`) zeigt 22 Karten voll
aufgeklappt untereinander; man scrollt lange, bis man den passenden Shortcode
findet. Reiter scheiden aus (zu viele). Ziel: überfliegen können, kopieren
ohne Aufklappen, Einzelheiten nur bei Bedarf.

## Vorgehen (Approaches)

- **Natives `<details>`/`<summary>` (gewählt):** Aufklappen ohne JavaScript,
  Tastatur und Screenreader eingebaut, kein Theme-Reset kann es brechen.
- Selbstgebautes JS-Akkordeon: eigene Tastatur-/ARIA-Behandlung, anfälliger.
- Slider: zeigt nur einen Shortcode auf einmal, Überfliegen unmöglich.

## Entwurf

- Jede Shortcode-Karte: zugeklappt sichtbar **Name + Beschreibung +
  Beispiel mit Kopierknopf**, rechts ein Pfeil, der sich beim Öffnen dreht.
  Aufgeklappt zusätzlich Attributtabelle und weitere Beispiele.
- Alles startet zugeklappt; oben ein Knopf „Alle öffnen / Alle schließen“.
- Die großen Blöcke folgen demselben Muster: `[naws_value]` (Messwert-Tabelle
  hinter dem Pfeil), „Berechnete Werte“, Baukasten `[naws_compare]` (aufgeklappt
  unverändert funktionsfähig).
- Die Modul-Liste („Available Modules“) unten bleibt offen.
- Gruppen-Überschriften (z. B. „Layout Shortcodes“) bleiben.
- Der Kopierknopf kopiert nur und klappt nicht auf.
- Pfeil und Knöpfe: eigene `:hover`/`:focus`-Regeln mit zwei Klassen
  (Franks Regel 10.09.), Farben nicht aus `--naws-primary`.
- Neue Texte über gettext, de/nb übersetzt.
- Offen-Zustand wird nicht gemerkt.
- Commits auf Zweig `brightsky-radar` (selber Release wie Bright Sky und die
  Einstellungs-Reiter; dort ändert sich schon die Radar-Karte dieser Seite).

## Meine Entscheidungen (für den Bau)

- Kopierknopf liegt **nicht** im aufklappbaren Kopf (`<summary>` mit Knopf
  darin wäre verschachtelte Bedienung), sondern direkt darunter, immer sichtbar.
- Lange Beschreibungen werden zugeklappt auf zwei Zeilen gekürzt
  (`line-clamp`), aufgeklappt voll gezeigt.
- Ohne JavaScript fehlt nur „Alle öffnen / Alle schließen“ (Knopf versteckt).
