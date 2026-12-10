# Regenradar: Bright Sky als erste Quelle für Deutschland

Stand 10.12.2026 · Zweig `brightsky-radar` (von `import-drosselung` 9e4ee3d) · Entscheidungen Frank 10.12. eingearbeitet, Freigabe des Dokuments: offen

## Warum

Am 10.12.2026 lieferte der DWD-Kartenserver (maps.dwd.de, WMS) auf dev von 02:40 bis 15:19 UTC kein einziges Bild:
40 Zeitüberschreitungen bzw. TLS-Abbrüche (cURL 56) in Folge, schon am Abend davor 42. Wenn er liefert, braucht er
10–45 s pro Bild, das Plugin holt bis zu 13 Bilder einzeln (Zeitlimit 30 s je Bild). An dem Tag kamen nur 7 von 13 an.

Bright Sky (`api.brightsky.dev/radar`, Open Source, kostenlos, ohne Schlüssel) liefert dieselben DWD-Radardaten
(RV-Komposit von opendata.dwd.de, 1-km-Raster, 5-min-Takt, 2 h Vorschau) als Zahlengitter. Test vom dev-Server am
selben Nachmittag: 5 von 5 Abrufen in 0,2–0,55 s, ein Abruf (347 KB) enthält alle Bilder. Demo mit Vergleich:
https://claude.ai/artifact/6H2cNNu5K5jTMLpeM924eL (Bauskript: Scratchpad `radar/build.mjs`, Kopie der Kernlogik unten).
Ergebnis der Demo: Lage pixelgenau (beste Verschiebung 0/0), Deckung der Regenflächen 89–95 %; Bright Sky zeigt am
Rand etwas mehr leichten Regen (RV-Produkt statt der WMS-Aufbereitung).

Frank (10.12.): „Bright ist viel besser. Sollte man wirklich so nutzen.“

## Ziele

- In Deutschland holt `[naws_radar]` seine Bilder zuerst bei Bright Sky: ein Abruf je Erneuerung, Bilder vom Server selbst gemalt.
- Liefert Bright Sky nicht, holt **dieselbe Erneuerung** die Bilder wie bisher vom DWD-Kartenserver (Rückfall, Frank: Variante A).
- Besucher merken keinen Unterschied außer der Quellenangabe: gleiche Karte, gleicher Player, gleiche Farbstufen, gleiche Legende.
- Quellenwahl in den Einstellungen (Radar-Block), das Shortcode-Attribut `source` übersteuert je Radar.

## Nicht-Ziele

- Kein 5-Minuten-Takt (bleibt 15 min, 13 Bilder: 4 zurück, jetzt, 8 voraus) – spätere Option.
- Kein Malen im Browser (Weg 2 verworfen, s. u.).
- Außerhalb Deutschlands ändert sich nichts (RainViewer).
- Kein neuer Farbverlauf; keine Änderung an Player-JS, Karte, Zoom, Löschregeln.

## Anti-Ziele (wäre ein Fehlschlag, auch wenn es läuft)

- Besucher-Browser sprechen Bright Sky oder den DWD direkt an (Datenschutz: nur der Server fragt, wie heute).
- Neue Abhängigkeit, die es auf normalen Hostern nicht gibt (GD, Imagick, exec). Nur zlib (`gzcompress`) – wie in der Demo.
- Speicherhunger: Die Messung mit einer Tabelle für alle 1 048 576 Pixel brauchte 62 MB (PHP-Array). Das darf nicht in den Plugin-Code.
- Bright Sky streikt und das Radar steht stundenlang still, obwohl der Kartenserver liefern könnte.
- Mehr Abrufe als heute: Bright Sky ersetzt 13 WMS-Abrufe durch einen; der Rückfall darf nie zusätzlich zu einem erfolgreichen Bright-Sky-Abruf laufen.

## Wege (Frank hat Weg 1 gewählt, 10.12.)

1. **Server malt PNGs (gewählt).** Bright Sky → Zahlengitter → Server rechnet für jedes Kartenpixel die Gitterzelle
   (Projektion) und malt Palette-PNGs in DWD-Farben. Manifest und Player bleiben wie bei der DWD-Quelle (ein Bild je
   Zeitpunkt, `frames/…png`). Messung lokal (PHP 8.4): Zuordnung 0,36 s, 13 Bilder 0,64 s, ~16 KB je PNG.
2. Browser malt (Canvas aus dem gepackten Gitter). Weniger Server-Last, aber Umbau von Player, Zoom, Vorschau; zäh auf schwachen Handys. Verworfen.
3. (Nur geprüft:) DWD-GeoServer-Ebene `dwd:RV-Produkt` – gibt es nicht mehr („layer does not exist“, 10.12.).

## Entscheidungen

### Quellen und Auswahl (Frank)

| Wert (`source` / Einstellung) | In Deutschland | Außerhalb |
|---|---|---|
| `auto` (Vorgabe, „Automatisch (empfohlen)“) | Bright Sky, Rückfall DWD-Kartenserver | RainViewer |
| `brightsky` („Bright Sky“) | wie `auto` | RainViewer |
| `dwd` („DWD-Kartenserver“) | nur DWD-Kartenserver (wie bis 2.2.x) | RainViewer |
| `rainviewer` („RainViewer“) | RainViewer | RainViewer |

- Neue Einstellung `naws_settings['radar_source']` (Vorgabe `auto`) im Block „Rain radar“ der Einstellungsseite, Auswahlliste.
  Das Shortcode-Attribut `source` übersteuert sie nur, wenn es ausdrücklich gesetzt ist.
- „In Deutschland“ = bestehendes `NAWS_Radar_Source::in_germany()`.
- Setzt jemand `brightsky` außerhalb Deutschlands: RainViewer, wie `dwd` heute.

**Frank 10.12. bestätigt:** `brightsky` verhält sich wie `auto`; es gibt keinen „nur Bright Sky ohne Rückfall“.
Grund: ein Rückfall schadet nie, und eine Option weniger erklärt sich leichter.

### Set-Schlüssel und Manifest

- Ein Set (Station, km, Quelle) heißt heute je Quelle anders (`NAWS_Radar_Store::key()` enthält die Quelle). Für die
  DWD-Familie (`auto`/`brightsky` in DE) bleibt die gespeicherte Set-Quelle **`dwd`**: Bright Sky und Kartenserver liefern
  dieselben Daten auf dieselbe Karte, beide schreiben `frames/<t>.png`-Bilder. So bleiben bestehende Sets und ihre Karten
  gültig, nichts wird doppelt geladen. Das Set merkt sich zusätzlich, ob es den Rückfall erlaubt (`dwd` = nein).
  **Meine Entscheidung (Prüfer-Frage 3):** Ob der Rückfall erlaubt ist, gehört in den Set-Schlüssel – `auto`/`brightsky` speichern die Set-Quelle `brightsky`, `dwd` bleibt `dwd`. Sonst würden zwei Radare mit gleichem Ausschnitt, eines mit `source="dwd"`, sich ein Set teilen und die Einstellung bei jedem Aufruf umschalten. Preis: in diesem seltenen Mischfall werden Bilder doppelt geholt. Bestehende Sets mit Quelle `dwd` werden nach dem Update nicht mehr gezeigt, verfallen nach 7 Tagen von selbst; das neue `brightsky`-Set lädt die Karte einmal neu (Kacheln liegen im Set-Ordner).
- Das Manifest bekommt `delivered_by`: `brightsky` oder `dwd` – wer **diese** Erneuerung geliefert hat. Daraus entstehen
  Quellenangabe und Legendenklasse. Ein Lauf mischt nie: entweder alle Bilder von Bright Sky oder (Rückfall) der bisherige Weg.
- Dateinamen: gemessene Bilder `frames/<t>.png` wie heute, Vorschau `frames/f<t>-<basis>.png` wie heute. Bilder von
  Bright Sky und vom Kartenserver sind austauschbar; ein gemessenes Bild, das schon auf der Platte liegt, wird nicht neu
  gemalt (spart Rechenzeit) – egal, wer es gemalt hat. **Frank 10.12. bestätigt:** Vorschaubilder immer neu, gemessene wiederverwenden (wie heute).

### Ablauf einer Erneuerung (DWD-Familie)

1. Zeiten auf dem 15-min-Raster wie heute. **Meine Entscheidung (Prüfer-Frage 4):** Der Abruf fragt von (Raster-Basis aus `dwd_times()` − 4 × 15 min) bis Basis + 2 h + 15 min. Aus der Antwort: Basis = jüngste Viertelstunde ≤ Bright Skys letzter Messung (`RADARCOMP::RV::<Zeit>` des neuesten Datensatzes ohne Vorschau). Gemessen = Raster-Zeiten ≤ Basis (bis zu 5), Vorschau = Raster-Zeiten > Basis bis Basis + 2 h (bis zu 8). Fehlt ein Zeitpunkt in der Antwort: weglassen, nie ein zweiter Abruf. Dateinamen `frames/<t>.png` und `frames/f<t>-<basis>.png` bleiben damit auf dem gleichen Raster wie beim Kartenserver.
2. **Ein** Abruf: `https://api.brightsky.dev/radar?lat=…&lon=…&distance=…&date=<erste Zeit>&last_date=<letzte Zeit>`
   (Format `compressed` = zlib + base64, uint16 little-endian, Werte in 0,01 mm / 5 min). `distance` so, dass der
   Mercator-Kasten samt Drehung des Gitters drin liegt (Demo: 110 km bei 150 km Kasten; Formel: halbe Kastendiagonale am
   Boden + 10 %). Die Antwort nennt das Pixel-`bbox` [top, left, bottom, right]. Zeitlimit 15 s (`TIMEOUT`).
   *Hinweis aus dem Test: `format=plain`/`bytes` verlangen gzip-Accept, `compressed` nicht.*
3. Aus den 5-min-Datensätzen nur die 13 Zeitpunkte des 15-min-Rasters nehmen. Fehlt ein Zeitpunkt: überspringen (wie `skip` heute).
4. Bilder malen (s. „Malen“) und speichern (`NAWS_Radar_Store::put`).
5. Scheitert der Abruf (WP_Error, 401/403/418/429/≥500, kaputtes JSON, kein Datensatz, Gitter passt nicht zur Größe):
   `start_backoff( 'brightsky', … )` und **im selben Lauf** weiter mit dem bisherigen `fetch_dwd()`. Ist der Rückfall
   abgeschaltet (`dwd` gewählt) oder Bright Sky ohnehin in der Pause: direkt `fetch_dwd()` bzw. nur Bright Sky.
   Fällt die Wahl auf `brightsky`-Pause **und** DWD-Pause: wie heute leer, keine Erneuerung.
6. `delivered( 'brightsky' )` beendet dessen Fehlerserie wie bei den anderen Quellen (`end_streak`).

Protokoll: wie die übrigen Quellen über `start_backoff()` (Fehlerserie, Meldung erst ab dem dritten Fehlschlag in
Folge). Zusätzlich **eine** Info-Zeile je Wechsel auf den Rückfall ist nicht nötig – *Builder entscheidet*, solange
das Protokoll nicht bei jedem Lauf eine Zeile bekommt (Frank fand das Protokoll am 10.12. „spinnt“ – 40 Warnungen am Tag).

### Malen

- Projektion RADOLAN-Gitter (aus der Bright-Sky-Doku, in der Demo verifiziert – Ecken auf 1 m genau):
  `+proj=stere +lat_0=90 +lat_ts=60 +lon_0=10 +a=6378137 +b=6356752.3142451802 +x_0=543196.83521776402 +y_0=3622588.8619310018`,
  Zellen 1000 m, x von −500 (links) bis 1 099 500, y von 500 (oben) bis −1 199 500.
  Zeile = floor((500 − y) / 1000), Spalte = floor((x + 500) / 1000). Formeln (Ellipsoid, polar, Snyder) wie in der Demo:
  ```
  t(φ)  = tan(π/4 − φ/2) / ((1 − e·sin φ)/(1 + e·sin φ))^(e/2)
  m_ts  = cos(lat_ts) / sqrt(1 − e²·sin² lat_ts)
  ρ     = a · m_ts · t(φ) / t(lat_ts)
  x = x_0 + ρ·sin(λ − λ0),   y = y_0 − ρ·cos(λ − λ0)
  ```
  Kartenpixel → lat/lon über Web-Mercator (Kugel, R = 6378137) mit `NAWS_Radar_Geo::box()`, Pixelmitte (+0,5).
- Nächster Nachbar, keine Glättung (wie die Demo, die Frank gesehen hat).
- **Große Ausschnitte (Prüfer-Frage 1), meine Entscheidung:** Die Antwort enthält alle 5-min-Datensätze (~40). Jeder Datensatz wird einzeln dekodiert, nur die Raster-Zeitpunkte überhaupt entpackt, das Gitter nach dem Malen sofort freigegeben. Vor dem Bau auf dev messen: Antwortgröße, Dauer und Speicher bei 150, 300 und 600 km. Reißt 600 km die Speichergrenze oder das Zeitlimit, gilt Bright Sky nur bis zu einer gemessenen km-Grenze, darüber direkt Kartenserver (kein Fehlschlag, keine Fehlerserie).
- **Speicher:** Zuordnung zeilenweise rechnen bzw. zeilenweise als gepackter String halten; nie ein PHP-Array mit einer
  Million Einträgen. Ziel: Spitze < 32 MB zusätzlich. Ob die Zuordnung je Set zwischengespeichert wird (z. B. gzip-Datei
  neben dem Manifest, 109 KB) oder je Lauf neu gerechnet (0,36 s): *Builder, nach Messung auf dev*.
- **PNG:** Farbtyp 3 (Palette) mit `tRNS`, 8 bit, 1024 × 1024, Zeilenfilter 0, `gzcompress` – ohne GD.
  Palettenindex 0 = durchsichtig (kein Regen, außerhalb des Gitters).
- **Farben = DWD-Legende** (`GetLegendGraphic` JSON für `dwd:Niederschlagsradar`, Intervalle, Werte in mm / 5 min;
  Bright-Sky-Wert / 100):
  | ab mm/5 min | Farbe | (mm/h laut DWD) |
  |---|---|---|
  | < 0,008 | durchsichtig | |
  | 0,008 | #33FFFF | 0,1–0,2 |
  | 0,017 | #1ACC9A | 0,2–0,4 |
  | 0,033 | #019934 | 0,4–1 |
  | 0,083 | #4DB31B | 1–2 |
  | 0,167 | #99CC01 | 2–3 |
  | 0,25 | #CCE601 | 3–5 |
  | 0,417 | #FFFF01 | 5–7,5 |
  | 0,625 | #FFC401 | 7,5–10 |
  | 0,833 | #FF8901 | 10–15 |
  | 1,25 | #FF4501 | 15–30 |
  | 2,5 | #FE0000 | 30–45 |
  | 3,75 | #E5004C | 45–75 |
  | 6,25 | #CC0098 | 75–100 |
  | 8,333 | #6600CB | 100–150 |
  | 12,5 | #0000FE | ≥ 150 |
  Deckkraft wie die DWD-Bilder heute (die Bilder sind deckend, die Durchsicht macht das CSS des Players).
  Werte 0 und Gitterzellen ohne Daten (Bright Sky liefert dort 0) → durchsichtig. Fehlwert-Kennung prüfen (*Builder*:
  falls Bright Sky einen Sonderwert für „keine Daten“ hat, durchsichtig).

### Anzeige

- Quellenangabe unter dem Radar: geliefert von Bright Sky → „Radar: Deutscher Wetterdienst via Bright Sky“ (beide verlinkt:
  dwd.de, brightsky.dev); vom Kartenserver → wie heute (`rd_src_dwd`). Legende: Klasse `--dwd` in beiden Fällen.
- Payload `source` an den Player: bleibt `dwd` für die DWD-Familie (Player-JS unverändert); `delivered_by` nur für Template.

### Umstieg bestehender Installationen (Frank 10.12.: Variante a)

- Bestehende Installationen steigen mit dem Update auf `auto` um (keine Sonderbehandlung, Vorgabe gilt auch ohne gespeicherte Einstellung).
- Einmaliger, wegklickbarer Admin-Hinweis für Administratoren, **nur wenn das Radar eingeschaltet ist**: das Regenradar holt die Daten jetzt über Bright Sky (api.brightsky.dev), bitte Datenschutzerklärung prüfen; Link zur Radar-Einstellung. Weggeklickt = Benutzer-Meta, erscheint nie wieder. *Builder: Wortlaut, Stelle (alle Admin-Seiten wie andere NAWS-Hinweise oder nur Plugin-Seiten – bestehendes Muster der Import-Hinweise nutzen).*
- Changelog und Upgrade-Hinweis in readme.txt sagen es deutlich.

### Admin, Texte, Pflichten

- Auswahlliste „Radar source“ im Block „Rain radar“ mit kurzer Beschreibung je Option; Beschreibungstext des Schalters
  nennt Bright Sky.
- Shortcode-Seite: `source` = `auto, brightsky, dwd, rainviewer`, Vorgabe aus den Einstellungen.
- Datenschutztext (`privacy_text()`) und Einstellungstext um Bright Sky (api.brightsky.dev) ergänzen.
- readme.txt: neuer Abschnitt unter External services „Bright Sky (api.brightsky.dev)“ – was gesendet wird (Mittelpunkt
  auf 0,01° gerundet, Umkreis, Zeitraum), wann (nur bei eingeschaltetem Radar, nach Seitenaufruf, höchstens alle 15 min),
  Nutzungsbedingungen/Datenschutz-URLs von Bright Sky (*Builder: auf brightsky.dev nachsehen; DWD-Bedingungen gelten
  für die Daten*). Shortcode-Zeile in der Beschreibung anpassen. Richtlinie: [[reference_wporg_directory_guidelines]].
- Neue englische Strings über gettext; de/nb-Übersetzung + GlotPress beim Schnitt.
- User-Agent wie bei den anderen Quellen (`user_agent()`).
- CHANGELOG `[Unreleased]`, Added + Changed.

## Tests (Erwartung)

- Projektion: die vier Gitterecken aus der Doku (NW 55.86208711/1.463301510 → −500/500 usw.), dazu Leipzig.
- Farben: Grenzwerte jeder Stufe (Wert 0, 1, 2, 3 … in 0,01 mm) → richtiger Palettenindex.
- PNG: gültige Signatur, IHDR 1024×1024 Farbtyp 3, `tRNS` vorhanden, lässt sich mit zlib entpacken; Pixel an bekannter
  Stelle hat die erwartete Farbe (kleines synthetisches Gitter).
- Ablauf (mit den bestehenden Radar-Stubs): Bright Sky ok → 13 Bilder, ein Abruf, `delivered_by = brightsky`, kein WMS-Abruf;
  Bright Sky 503 → Backoff `brightsky` + WMS-Bilder im selben Lauf, `delivered_by = dwd`; `source=dwd` → nie Bright Sky;
  Bright Sky in Pause → direkt WMS; vorhandenes gemessenes Bild wird nicht neu gemalt.
- Speicherspitze beim Malen < 32 MB über Grundlast (Test misst `memory_get_peak_usage` ab Start des Malens).
- Bestehende Radar-Tests bleiben grün.

## Abnahme auf dev

- Hilfsseite mit Radar (150 km, Leipzig) – Bilder kommen von Bright Sky, Quellenangabe stimmt, Legende stimmt.
- Rückfall: Bright Sky künstlich in Pause setzen (Transient) → nächste Erneuerung holt WMS.
- Laufzeit und Speicher einer Erneuerung auf dev messen (PHP 8.5).
- Einstellung umschalten (DWD-Kartenserver / RainViewer) → Radar folgt.
- Mehrere Tage beobachten (Fehlerprotokoll), Frank hovert die neuen Bedienelemente (Regel Knöpfe/Theme-Reset).

## Zeitplan

Eigener Zweig nach 2.3.0 (Schnitt 2.3.0 nach der Nachtprüfung 11.12. bleibt unberührt). Version danach: 2.3.1 oder 2.4.0 – Frank beim Schnitt.

## Dem Builder überlassen

Feldnamen, Klassenaufteilung (neue Klasse für Gitter/Malen empfohlen, z. B. `NAWS_Radar_Paint`), Zwischenspeicher der
Zuordnung, Protokollzeilen im Rahmen oben, genaue Admin-Texte.
