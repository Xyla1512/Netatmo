# Regenradar mit Bright Sky – Bauplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `[naws_radar]` holt in Deutschland seine Bilder mit einem Abruf bei Bright Sky und malt sie selbst; fällt Bright Sky aus, holt derselbe Lauf die Bilder wie bisher vom DWD-Kartenserver.

**Architecture:** Neue Klasse `NAWS_Radar_Paint` (Projektion RADOLAN → Karte, Farbtabelle, Palette-PNG ohne GD). `NAWS_Radar_Source` kennt die neue Quelle `brightsky` (URL, Auswahl). `NAWS_Radar::refresh()` holt für Sets mit Quelle `brightsky` erst Bright Sky, sonst/danach `fetch_dwd()`; das Manifest merkt sich `delivered_by`. Player-JS bleibt unverändert.

**Tech Stack:** PHP 7.4+ (Plugin-Minimum), zlib (`gzcompress`/`gzuncompress`), WordPress HTTP API, eigene Test-Skripte `php tests/test-*.php` mit `tests/radar-stubs.php`.

**Spec:** `docs/superpowers/specs/2026-12-10-brightsky-radar-design.md` (freigegeben 10.12.2026)

## Global Constraints

- Keine neue Abhängigkeit: kein GD, kein Imagick, kein exec – nur zlib.
- Besucher-Browser sprechen nie Bright Sky oder den DWD an; alle Abrufe macht der Server, Bilder werden aus `uploads/naws-radar/` ausgeliefert.
- Ein Bright-Sky-Abruf je Erneuerung, nie ein zweiter; der Rückfall auf den Kartenserver läuft nur, wenn Bright Sky nicht geliefert hat.
- Speicher beim Malen: keine PHP-Arrays mit einem Eintrag je Kartenpixel (1 048 576); Ziel < 32 MB über Grundlast.
- Takt 15 min, 13 Bilder (`NAWS_Radar_Source::PAST` 4, `AHEAD` 8, `STEP` 900), Bildgröße `NAWS_Radar_Geo::SIZE` 1024.
- Farben = DWD-Legende (Tabelle in der Spec), Werte von Bright Sky in 0,01 mm / 5 min.
- Projektion: `+proj=stere +lat_0=90 +lat_ts=60 +lon_0=10 +a=6378137 +b=6356752.3142451802 +x_0=543196.83521776402 +y_0=3622588.8619310018`, Zelle 1000 m, Zeile = floor((500 − y)/1000), Spalte = floor((x + 500)/1000).
- Quellwerte: `auto` (Vorgabe) | `brightsky` (= auto) | `dwd` (nur Kartenserver) | `rainviewer`; außerhalb Deutschlands immer RainViewer.
- Englische Quelltexte über gettext (Textdomain `xtx-integration-for-netatmo`); neue Knöpfe/Umschalter mit eigenen `:hover`/`:focus`-Regeln (Franks Regel 10.09.).
- Zweig `brightsky-radar`; nichts pushen, nichts mergen ohne Franks Ansage; gebaut wird nach dem 2.3.0-Schnitt.

## Review Focus

1. **Bright Sky antwortet 200, aber ohne brauchbare Daten** (leeres `radar`, base64/zlib kaputt, Gittergröße ≠ bbox): Rückfall auf den Kartenserver wie bei einem Fehler – Test in Task 4.
2. **Station am Rand des Gitters** (z. B. Sylt, Garmisch, 600 km Kasten): Kartenpixel außerhalb des Gitters sind durchsichtig, kein Absturz, keine negativen Indizes – Test in Task 2.
3. **Bright Sky ist älter als die jüngste Viertelstunde** (Verzögerung): Basis rückt zurück, Dateinamen bleiben auf dem Raster, kein zweiter Abruf – Test in Task 4.
4. **Bestehendes Set mit Quelle `dwd` nach dem Update** (alte Seiten, Shortcode ohne `source`): neues `brightsky`-Set, altes verfällt nach 7 Tagen, keine PHP-Warnung – Test in Task 4.
5. **Admin wählt „DWD-Kartenserver“, ein Shortcode sagt `source="auto"`**: Attribut gewinnt, zwei getrennte Sets – Test in Task 5.

---

### Task 1: Messung auf dev (kein Plugin-Code)

**Files:**
- Create: `docs/superpowers/plans/2026-12-10-brightsky-radar-messung.md` (Ergebnis)

**Interfaces:**
- Produces: `NAWS_Radar_Geo::KM_LIMITS['brightsky']` = [50, X] mit gemessenem X (≤ 600) für Task 3.

- [ ] **Step 1: Messskript per `novamira/execute-php` auf dev** (Frank gibt frei): Abruf `https://api.brightsky.dev/radar?lat=51.35&lon=12.37&distance=D&date=<jetzt−75 min>&last_date=<jetzt+135 min>` für Kasten 150, 300, 600 km (D = halbe Kastendiagonale am Boden + 10 %). Je Größe messen: Antwortzeit, Antwortgröße, Anzahl Datensätze, `memory_get_peak_usage()` nach `json_decode` und nach dem Entpacken **eines** Datensatzes.
- [ ] **Step 2: Ergebnis in die Messdatei schreiben** und X festlegen: größte km, bei der Antwort < 10 s und Spitze (Decode + ein Gitter) < 32 MB über Grundlast. Reicht 600: X = 600.
- [ ] **Step 3: Commit** `git commit -m "Plan: Bright Sky measurements on dev"`

### Task 2: `NAWS_Radar_Paint` – Projektion, Farben, PNG

**Files:**
- Create: `includes/class-naws-radar-paint.php`
- Modify: `xtx-integration-for-netatmo.php:64` (naws_require nach radar-store)
- Test: `tests/test-radar-paint.php`

**Interfaces:**
- Produces:
  - `NAWS_Radar_Paint::xy( float $lat, float $lon ): array` → `[float $x, float $y]` in Gitter-Metern (Projektion der Spec).
  - `NAWS_Radar_Paint::cell( float $lat, float $lon ): array` → `[int $row, int $col]` im 1200×1100-Gitter (aus `xy()`).
  - `NAWS_Radar_Paint::level( int $v ): int` → Palettenindex 0–15 (0 = durchsichtig), `$v` in 0,01 mm / 5 min.
  - `NAWS_Radar_Paint::frame( array $box, array $bbox, string $grid ): string` → PNG-Bytes 1024×1024; `$box` aus `NAWS_Radar_Geo::box()`, `$bbox` = Bright-Sky `[top, left, bottom, right]`, `$grid` = entpackte uint16-LE-Bytes (Länge = Zeilen × Spalten × 2).
  - `NAWS_Radar_Paint::png( int $w, int $h, string $rows ): string` → Palette-PNG aus Zeilen mit vorangestelltem Filterbyte 0.
  - `const PALETTE` (16 RGB-Werte, Index 0 schwarz/durchsichtig) und `const STEPS` (15 Schwellen in 0,01 mm / 5 min).

- [ ] **Step 1: Failing tests schreiben**

```php
// Gitterecken aus der Bright-Sky-Doku
// Ecken liegen genau auf Zellgrenzen: Meter vergleichen, Toleranz 1 m
[ $x, $y ] = NAWS_Radar_Paint::xy( 55.86208711, 1.463301510 );
check( 'NW-Ecke', abs( $x + 500 ) < 1 && abs( $y - 500 ) < 1, true );
[ $x, $y ] = NAWS_Radar_Paint::xy( 45.68460578, 16.58086935 );
check( 'SE-Ecke', abs( $x - 1099500 ) < 1 && abs( $y + 1199500 ) < 1, true );
check( 'Leipzig (aus der Demo)', NAWS_Radar_Paint::cell( 51.35, 12.37 ), [ 556, 716 ] );
// Farbstufen: Schwelle 0,008 mm = Wert 1 (0,01) erste Stufe; 0 durchsichtig
check( '0 = durchsichtig', NAWS_Radar_Paint::level( 0 ), 0 );
check( '1 = 0,01 mm → #33FFFF', NAWS_Radar_Paint::level( 1 ), 1 );
check( '2 = 0,02 mm → #1ACC9A', NAWS_Radar_Paint::level( 2 ), 2 );
check( '1250 = 12,5 mm → #0000FE', NAWS_Radar_Paint::level( 1250 ), 15 );
check( '65535 bleibt in der Palette', NAWS_Radar_Paint::level( 65535 ), 15 );
// PNG
$png = NAWS_Radar_Paint::png( 2, 1, "\0\x00\x05" );
check( 'Signatur', substr( $png, 0, 8 ), "\x89PNG\r\n\x1a\n" );
check( 'IHDR Farbtyp 3', ord( $png[25] ), 3 );
check( 'tRNS vorhanden', str_contains( $png, 'tRNS' ), true );
// Synthetisches Gitter: 3×3 Zellen um Leipzig, Mitte 100 (1 mm/5 min), Rest 0
// frame(): Pixel in der Bildmitte hat Index level(100), Bildecke Index 0.
// Rand: Kasten 600 km an der Gittergrenze (lat 55.0, lon 8.4) → frame() ohne Warnung, Pixel außerhalb Index 0.
// Speicher: memory_get_peak_usage() steigt bei frame() mit 221×221-Gitter um < 32 MB.
```

Für die Mitte/Ecke-Prüfung `frame()` gegen einen PNG-Dekoder im Test prüfen (Hilfsfunktion `png_index_at( $png, $x, $y )`: IDAT entpacken, Zeile `y`, Byte `1 + x`).

- [ ] **Step 2: Laufen lassen** – `php tests/test-radar-paint.php` → FAIL (Klasse fehlt).
- [ ] **Step 3: Implementieren.** Projektion nach den Formeln der Spec (Ellipsoid, `e = sqrt(1 − b²/a²)`). `frame()` rechnet je Ausgabezeile einmal `φ` (Mercator-Inverse aus `$box`), je Pixel λ → Zelle; Zeile wird als String gebaut (`chr(level)`), Gitterwert per `unpack( 'v', $grid, 2 * $index )`; Ergebnis `png()`. `level()` über eine kleine Schleife oder Lookup über `STEPS`. Palette = Spec-Tabelle, `tRNS` = Index 0 → 0, Rest 255.
- [ ] **Step 4: Laufen lassen** → PASS; ganze Suite: `for t in tests/test-*.php; do php "$t" >/dev/null || echo FAIL $t; done` → keine Ausgabe.
- [ ] **Step 5: Commit** `git commit -m "Radar: paint Bright Sky grids as palette PNG without GD"`

### Task 3: Quelle `brightsky` in `NAWS_Radar_Source` und Geo/Store

**Files:**
- Modify: `includes/class-naws-radar-source.php:55-66` (`pick`), neue Konstante + Methoden
- Modify: `includes/class-naws-radar-geo.php:14-17` (`KM_LIMITS`)
- Modify: `includes/class-naws-radar-store.php:23` (`SOURCES` + `'brightsky'`)
- Test: `tests/test-radar-source.php`, `tests/test-radar-geo.php`

**Interfaces:**
- Consumes: X aus Task 1.
- Produces:
  - `NAWS_Radar_Source::BS_URL = 'https://api.brightsky.dev/radar'`
  - `NAWS_Radar_Source::pick( string $wanted, float $lat, float $lon ): string` → `'brightsky' | 'dwd' | 'rainviewer'`: `rainviewer` → rainviewer; außerhalb DE → rainviewer; `dwd` → dwd; sonst (`auto`, `brightsky`, Unbekanntes) → brightsky.
  - `NAWS_Radar_Source::bs_url( float $lat, float $lon, int $km, int $from, int $to ): string` → URL mit `lat`, `lon`, `distance` (Meter, ganze Zahl), `date`, `last_date` (ISO 8601 UTC, `Y-m-d\TH:i:s\Z`).
  - `NAWS_Radar_Source::bs_distance( float $lat, int $km ): int` → halbe Kastendiagonale am Boden + 10 %: `(int) ceil( $km * 1000 / 2 * sqrt( 2 ) * 1.1 )`.
  - `NAWS_Radar_Geo::KM_LIMITS['brightsky'] = [ 50, X ]`.

- [ ] **Step 1: Failing tests** – `pick( 'auto', 51.35, 12.37 )` → `'brightsky'`; `pick( 'brightsky', … )` → `'brightsky'`; `pick( 'dwd', … )` → `'dwd'`; `pick( 'auto', 48.85, 2.35 )` (Paris) → `'rainviewer'`; `pick( 'brightsky', 48.85, 2.35 )` → `'rainviewer'`; `bs_distance( 51.35, 150 )` → 116673; `bs_url(...)` enthält `distance=116673` und `date=2026-12-10T14%3A00%3A00Z` (oder unkodiert – genau festhalten, was `http_build_query` RFC3986 liefert); `clamp_km( 900, 'brightsky' )` → X; `clamp_km( 900, 'dwd' )` bleibt 600. Bestehende `pick`-Tests, die `'dwd'` für Deutschland mit `auto` erwarten, auf `'brightsky'` umstellen (Absicht, nicht Rückschritt).
- [ ] **Step 2: Laufen lassen** → FAIL.
- [ ] **Step 3: Implementieren** wie Interfaces.
- [ ] **Step 4: Laufen lassen** → PASS, ganze Suite grün.
- [ ] **Step 5: Commit** `git commit -m "Radar: Bright Sky source, picked first in Germany"`

### Task 4: `refresh()` – Bright Sky holen, Rückfall, Manifest

**Files:**
- Modify: `includes/class-naws-radar.php` (`refresh()` Zeile ~146–175, neue private `fetch_brightsky()`)
- Modify: `tests/radar-stubs.php` (Route für `https://api.brightsky.dev/` und Helfer `bs_body( array $records, array $bbox ): array`)
- Test: `tests/test-radar-refresh.php`

**Interfaces:**
- Consumes: `NAWS_Radar_Paint::frame()`, `NAWS_Radar_Source::bs_url()/bs_distance()/dwd_times()`, `NAWS_Radar_Store::start_backoff()/in_backoff()/end_streak()`.
- Produces:
  - Manifest-Feld `delivered_by`: `'brightsky' | 'dwd' | 'rainviewer'`.
  - `private static function fetch_brightsky( string $key, array $set, array $box, int $now ): array` → Frames im selben Format wie `fetch_dwd()` (`t`, `forecast`, `file`) oder `[]` bei Fehlschlag (dann ist `start_backoff('brightsky', …)` schon gerufen, außer bei `cap`).

Ablauf (Spec „Ablauf einer Erneuerung“): Fenster `[ base − 4·900, base + 8·900 + 900 ]` mit `base` aus `dwd_times()`; ein `get()` (Zeitlimit `TIMEOUT`); JSON prüfen (`radar` nicht leer, je Datensatz `bbox` und `precipitation_5`); Basis neu = jüngste Viertelstunde ≤ Zeit aus `source` (`RADARCOMP::RV::<ISO>`) des neuesten Datensatzes; gemessen = Raster ≤ Basis (nur die letzten 5), Vorschau = Raster > Basis bis Basis + 7200; je Zeitpunkt: gemessene Datei vorhanden → wiederverwenden, sonst Datensatz suchen, `base64_decode` + `gzuncompress`, Länge prüfen, `frame()`, `put()`; fehlender Datensatz → weglassen. Jeder Datensatz einzeln dekodieren, Gitterstring nach `put()` freigeben.

In `refresh()`: Set-Quelle `brightsky` → wenn nicht `in_backoff('brightsky')`: `fetch_brightsky()`; liefert sie `[]` und es war kein `cap` → `fetch_dwd()` (wenn nicht `in_backoff('dwd')`). Abbruch vorab nur, wenn beide in Pause. `delivered_by` = wer geliefert hat. Lock, Karte, prune, save wie heute.

- [ ] **Step 1: Failing tests**
  - Bright Sky ok (13 passende Datensätze à 5 min im Stub): Lauf true, `calls_to('https://api.brightsky.dev/')` = 1, `calls_to('https://maps.dwd.de/')` = 0, 13 Frames, `delivered_by` = `brightsky`, Datei `frames/<t>.png` beginnt mit PNG-Signatur.
  - 15 min später: wieder 1 Bright-Sky-Abruf, gemessene Bilder nicht neu gemalt (`put`-Zähler oder Dateizeit im Stub-FS), 8 Vorschau neu.
  - Bright Sky 503: Backoff-Transient `naws_radar_backoff_brightsky` gesetzt, 13 DWD-Abrufe im selben Lauf, `delivered_by` = `dwd`.
  - Bright Sky 200 mit `{"radar":[]}` / kaputtem base64 / falscher Gitterlänge: wie 503 (Review Focus 1).
  - Bright Sky in Pause: 0 Bright-Sky-Abrufe, 13 DWD-Abrufe.
  - Set mit Quelle `dwd`: 0 Bright-Sky-Abrufe.
  - Neuester Datensatz 10 min älter als die Raster-Basis (Review Focus 3): 1 Abruf, Basis eine Viertelstunde zurück, Dateinamen auf dem Raster, Vorschau `frames/f<t>-<basis>.png`.
  - Altes `dwd`-Set eines Shortcodes ohne `source` (Review Focus 4): `render()` legt ein `brightsky`-Set an; `cleanup( now + 8 Tage )` löscht das alte.
  - Bestehende DWD- und RainViewer-Tests bleiben grün (Set-Quelle `dwd` in vorhandenen Tests ist jetzt „nur Kartenserver“ – genau das prüfen sie).
- [ ] **Step 2: Laufen lassen** → FAIL.
- [ ] **Step 3: Implementieren** wie oben.
- [ ] **Step 4: Laufen lassen** → PASS, ganze Suite grün.
- [ ] **Step 5: Commit** `git commit -m "Radar: fetch from Bright Sky first, fall back to the DWD map server in the same run"`

### Task 5: Anzeige, Einstellung, Shortcode

**Files:**
- Modify: `templates/radar.php:96-106` (Legende, Quellenangabe)
- Modify: `includes/class-naws-radar.php` (`normalise_atts()`, `render()`, `payload()`)
- Modify: `includes/class-naws-labels.php` (neues Label `rd_src_dwd_via` nach `rd_src_dwd`)
- Modify: `includes/class-naws-admin.php:200-204` (Sanitizer `radar_source`)
- Modify: `admin/views/settings.php:539-580` (Auswahlliste), `admin/views/shortcodes.php:481` (Attribut `source`)
- Modify: `assets/css/admin.css` falls die Auswahl eigene Regeln braucht (hover/focus)
- Test: `tests/test-radar-render.php`, `tests/test-radar-admin.php`

**Interfaces:**
- Consumes: `pick()` aus Task 3, `delivered_by` aus Task 4.
- Produces:
  - `naws_settings['radar_source']` ∈ {`auto`,`brightsky`,`dwd`,`rainviewer`}, Vorgabe `auto`, Sanitizer verwirft anderes → `auto`.
  - `normalise_atts()` nimmt `source` aus dem Attribut, wenn gesetzt und gültig, sonst aus der Einstellung; erlaubt `brightsky`.
  - `payload()['source']`: `'dwd'` für Sets `brightsky` und `dwd` (Player-JS unverändert), `'rainviewer'` sonst; neues Feld `payload()['deliveredBy']`.
  - Label `rd_src_dwd_via`: `/* translators: 1: "Deutscher Wetterdienst" linked, 2: "Bright Sky" linked */ __( 'Radar: %1$s via %2$s', … )`.

- [ ] **Step 1: Failing tests** – Render mit Manifest `delivered_by=brightsky`: Ausgabe enthält Link `https://www.dwd.de` und `https://brightsky.dev`, Legende `naws-radar-legend--dwd`; `delivered_by=dwd`: wie heute, kein brightsky-Link; Sanitizer: `radar_source=foo` → `auto`, `dwd` bleibt; Einstellung `dwd` + Shortcode ohne `source` → Set-Quelle `dwd`; Einstellung `dwd` + `source="auto"` → Set-Quelle `brightsky` (Review Focus 5); Settings-Seite rendert `<select name="naws_settings[radar_source]">` mit 4 Optionen, gewählte markiert.
- [ ] **Step 2: Laufen lassen** → FAIL.
- [ ] **Step 3: Implementieren.** Die Credit-Funktion im Template kann nur ein `%s`; für zwei Links eine zweite kleine Variante (`%1$s`/`%2$s`) daneben. Optionstexte: „Automatic (recommended): Bright Sky in Germany, DWD map server as fallback, RainViewer elsewhere“ / „Bright Sky“ / „DWD map server only“ / „RainViewer“.
- [ ] **Step 4: Laufen lassen** → PASS, ganze Suite grün.
- [ ] **Step 5: Commit** `git commit -m "Radar: source setting, Bright Sky credit"`

### Task 6: Hinweis, Pflichttexte, Übersetzung

**Files:**
- Modify: `includes/class-naws-admin.php:514-560` (zweiter Hinweis neben `import_notice`), neuer admin-post-Handler `naws_radar_notice_seen`
- Modify: `includes/class-naws-radar.php` (`privacy_text()`), `admin/views/settings.php:548` (Beschreibung)
- Modify: `readme.txt` (Beschreibung `[naws_radar]` Zeile 63, External services neuer Abschnitt nach „Deutscher Wetterdienst“, Upgrade Notice), `CHANGELOG.md` `[Unreleased]` Added + Changed
- Modify: `docs/i18n/*.pot/.po/.mo` (makepot/merge_po/make_mo wie im Repo üblich, de + nb)
- Test: `tests/test-radar-admin.php`, `tests/test-mo-files.php` (bestehend)

**Interfaces:**
- Produces: `NAWS_Admin::radar_notice( bool $radar_on, bool $seen ): ?array` (rein, gleiches Format wie `import_notice`); gesehen = User-Meta `naws_radar_brightsky_seen` = 1.

- [ ] **Step 1: Failing tests** – `radar_notice( true, false )` → Hinweis `type=info`, Text nennt `api.brightsky.dev` und Datenschutz, `dismissible=true`; `radar_notice( false, false )` → null; `radar_notice( true, true )` → null.
- [ ] **Step 2: Laufen lassen** → FAIL.
- [ ] **Step 3: Implementieren.** Hinweis-Text (englisch): „The rain radar now fetches its data through Bright Sky (api.brightsky.dev), a free service that passes on data of the Deutscher Wetterdienst. Please check your privacy policy.“ Link „Radar settings“ auf die Einstellungsseite + „Hide this notice“. readme External services: was gesendet wird (Mittelpunkt auf 0,01° gerundet, Umkreis in Metern, Zeitraum), wann (Radar an, nach Seitenaufruf, höchstens alle 15 min), Nutzungsbedingungen/Datenschutz-URL von Bright Sky auf brightsky.dev nachsehen und eintragen, Hinweis „DWD terms apply to the data“. Datenschutz- und Einstellungstext um Bright Sky ergänzen. Übersetzungen de/nb.
- [ ] **Step 4: Laufen lassen** → PASS; ganze Suite grün; `php tests/test-mo-files.php` grün.
- [ ] **Step 5: Commit** `git commit -m "Radar: Bright Sky notice, privacy text, readme, translations"`

### Task 7: Abnahme auf dev (mit Frank)

- [ ] **Step 1:** Geänderte Dateien per Upload-Weg auf dev (Sicherung vorher, `opcache_reset()`, Prüfsummen gegen lokal) – Weg aus [[reference_live_deploy_patch]].
- [ ] **Step 2:** Hilfsseite mit `[naws_radar]` (150 km) und `[naws_radar km="600"]`: Bilder kommen von Bright Sky (Manifest `delivered_by`), Laufzeit und Speicher der Erneuerung messen (PHP 8.5).
- [ ] **Step 3:** Rückfall: Transient `naws_radar_backoff_brightsky` setzen → nächste Erneuerung holt WMS, Quellenangabe wechselt.
- [ ] **Step 4:** Einstellung auf „DWD-Kartenserver“ und „RainViewer“ umschalten → Radar folgt; Frank hovert Auswahl und Hinweis-Links.
- [ ] **Step 5:** Ein paar Tage Fehlerprotokoll beobachten; Ergebnis in den Ledger, dann Schnitt auf Franks Ansage.
