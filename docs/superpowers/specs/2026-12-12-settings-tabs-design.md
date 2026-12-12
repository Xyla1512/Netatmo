# Einstellungsseite mit Reitern (kurzer Entwurf)

Stand 12.12.2026 · Zweig `brightsky-radar` (eigene Commits) · von Frank freigegeben 12.12.

## Warum
Die Einstellungsseite (`admin/views/settings.php`) ist lang: unter der API-Verbindung stehen sieben Kacheln untereinander, man muss viel scrollen (Frank, 12.12.).

## Ziele
- API-Verbindung bleibt oben, immer sichtbar.
- Darunter Reiterleiste, **jede Kachel ein Reiter** (Frank): Sprache & Station · Betrieb · Datenaufbewahrung · Einheiten · Wettervorhersage · Wettersymbol · Regenradar.
- Ein Formular, ein Knopf „Einstellungen speichern“ unter den Reitern, speichert alle Reiter wie heute.
- Zuletzt offener Reiter bleibt nach Speichern/Neuladen offen.
- `admin.php?page=naws-settings#naws-radar-settings` öffnet den Reiter Regenradar (Link im Bright-Sky-Hinweis).

## Nicht-Ziele / Anti-Ziele
- Keine getrennten Unterseiten mit eigenem Speichern (Änderungen gingen beim Reiterwechsel verloren).
- Kein Feld darf ohne JavaScript unerreichbar sein: ohne JS alle Kacheln untereinander wie heute.
- Keine Änderung an Feldern, Namen, Sanitizern, Speicherlogik.

## Vorgehen (gewählt)
Reiter-Muster der Darstellungsseite übernehmen (`admin/views/appearance.php` Z. ~182–189: `nav-tab-wrapper`, Buttons mit `data-tab`, verstecktes Feld `naws_tab`; JS `assets/js/admin.js` ~1095; CSS `assets/css/admin.css` ~960/1101). Verworfen: Unterseiten je Reiter (s. o.).

## Festgelegt
- Reiterknöpfe mit eigenen `:hover`/`:focus`-Regeln, zwei Klassen im Selektor, Farben aus der Palette (Franks Regel 10.09.).
- Neue Texte (Reiterleisten-Beschriftung, ggf. aria-label) über gettext, de/nb übersetzt.
- Reitertitel = bestehende Kachelüberschriften (schon übersetzt).

## Dem Builder überlassen
Wie der offene Reiter gemerkt wird (Hash, verstecktes Feld nach dem Speichern-Redirect, localStorage – wie die Darstellungsseite es macht), Klassennamen, ob die Kachelüberschrift im Reiter stehen bleibt.
