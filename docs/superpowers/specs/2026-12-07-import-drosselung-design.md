# Verlauf-Import im Hintergrund, gedrosselt

**Datum:** 2026-12-07
**Betrifft:** `includes/class-naws-importer-v2.php`, `includes/class-naws-api.php`, `includes/class-naws-ajax.php`, `includes/class-naws-cron.php`, `admin/views/import.php`, `admin/views/settings.php`, `admin/views/cron-log.php`, neu eine Klasse für den Import-Auftrag (Name dem Bauenden überlassen), Tests, `readme.txt` (FAQ), `CHANGELOG.md`, Kataloge (`.pot`, de/nb `.po`/`.mo`)
**Zweig:** `import-drosselung`, abgezweigt von `import-fehler` (77ddcd7, nicht gepusht)
**Auslöser:** Netatmo senkt ab **01.03.2027** das Limit auf **100 Aufrufe pro Nutzer und Stunde** (bisher 500). Antwort von Netatmo auf Ticket 3523508 (07.12.2026): Das Limit gilt **pro Nutzer über alle Apps zusammen** (alle Websites und fremde Apps wie Home Assistant am selben Netatmo-Konto teilen sich die 100); das Kurzzeitlimit bleibt 50 Aufrufe pro 10 s; der Verlauf-Import zählt voll mit, es gibt keinen Massenexport; empfohlen sind **20–30 Import-Aufrufe pro Stunde im Hintergrund**.
**Ziel:** fertig und veröffentlicht vor Februar 2027. Schnitt auf Franks Ansage.

---

## 1. Ziel und Festlegungen

Ein Anwender importiert den Verlauf seiner Station, ohne dass das Plugin sein Netatmo-Limit sprengt, ohne dass die Admin-Seite stundenlang offen bleiben muss und ohne dass stillschweigend Tage fehlen. Er versteht dabei jederzeit, was passiert und was er tun kann, wenn es hängt.

| Frage | Entscheidung (Frank, 07.12.2026) |
|---|---|
| Bauweise | Import läuft **im Hintergrund per WP-Cron**, die Admin-Seite zeigt nur den Stand |
| Tempo | **alle 3 Minuten ein Abschnitt** = höchstens 20 Import-Aufrufe pro Stunde |
| Auflösung | **Tageswerte (`scale=1day`)** für Basis, Außenmodul, Innenmodule, Regenmesser; **Windmesser bleibt bei `1hour`** (Netatmos 1day-`WindAngle` ist kein Kreismittel, im Test Median 14°, bis 180° daneben) |
| Ganze Zahlen | Feuchte, Wind-Mittel, CO₂ kommen bei 1day als ganze Zahlen — **in Ordnung** |
| Aufrufzähler | Plugin zählt alle eigenen Netatmo-Aufrufe der letzten 60 Minuten; liegt die Website **bei 50 oder mehr**, lässt der Import diesen Durchgang aus |
| 429 | Import pausiert **60 Minuten** und setzt an derselben Stelle fort |
| andere Fehler | **3 Versuche**, dann hält der Import an und nennt Modul + Datum; nie stillschweigend überspringen |
| Abbrechen | gespeicherte Tage bleiben |
| Erklärung | muss für Anwender **sehr gut erklärt** sein, besonders das Thema Cronjob (Frank: „gerade wenn die dafür noch einen Cronjob anlegen müssen … der Hinweis, dass bei nicht so viel besuchten Seiten beim Hoster sowieso ein Cronjob für wp-cron angelegt werden sollte“) |
| Nachtlauf | **stellt mit auf Tageswerte um (Variante B)**: alle Wege über `NAWS_Importer::fetch_chunk()` (Import, `NAWS_Cron::run_daily_summary`, Vortags-Nachholen in `run_fetch`, Admin-Knopf Tageszusammenfassung in `class-naws-ajax.php`) nutzen dieselbe Logik; so entstehen alle Tage auf dieselbe Weise |
| Neuimport alter Tage | **freiwillig**; Changelog + Import-Seite erwähnen ihn als Möglichkeit; Tabelle muss dafür nicht geleert werden (Upsert überschreibt) |
| Abruf-Takt | Voreinstellung bleibt **10 Minuten** (Auswahl 5–120 gibt es schon); Polling bleibt Pflicht, Regen nur per getmeasure (Entscheidung 18.11.) — **nicht Teil dieser Arbeit** |

### Vergleichstest 1day gegen heutige Tageszeilen (dev, 07.12.2026)

984 Tage (2024-03-28 bis 2026-12-06), 7 Aufrufe. Abfrage mit `scale=1day`, `real_time=true`, `optimize=false`; Zeitstempel fallen auf 00:00 Europe/Berlin, Tagesgrenzen passen (um ±1 Tag verschoben wären die Abweichungen groß).

| Spalte | Netatmo-Typ bei 1day | Ergebnis |
|---|---|---|
| `temp_avg` | `Temperature` | gleich (Median 0, p95 0,1) |
| `temp_min` / `temp_max` | `min_temp` / `max_temp` | leicht anders (p95 0,3 / 0,7 °C); heute aus Stundenmitteln gebildet, Netatmo vermutlich genauer |
| `humidity_avg` | `Humidity` | ganze Zahl, Rundung ≤ 0,5 |
| `pressure_avg` | `Pressure` (Basis) | gleich |
| `indoor_humidity_avg` | `Humidity` | ganze Zahl |
| `indoor_temp_avg` | `Temperature` (NAModule4) | gleich |
| `co2_avg` | `CO2` | ganze Zahl |
| `noise_avg` | `Noise` | auf dev keine Vergleichswerte vorhanden |
| `wind_avg` | `WindStrength` | ganze Zahl |
| `gust_max` | `GustStrength` | bei 1day = Tageshöchstböe (981/984 gleich) |
| `wind_angle` | `WindAngle` | **unbrauchbar** → Windmesser bleibt `1hour` |
| — | `max_gust` | gibt es nicht (leere Antwort) |

Sechs Tage weichen in allen Spalten stark ab (2024-04-26, 2024-05-08, 2025-04-22, 2025-05-04, 2026-04-18, 2026-04-30); dort sind schon die vorhandenen Zeilen unstimmig (z. B. Höchst- = Mitteltemperatur). Nicht Teil dieser Arbeit.

## 2. Ziele, Nicht-Ziele, Anti-Ziele

**Ziele**
- Ein Import über mehrere Jahre bleibt sicher unter dem Limit und ist trotzdem in wenigen Stunden fertig (985 Tage ≈ 30 Abschnitte ≈ 1½ h).
- Der Import läuft weiter, wenn die Admin-Seite geschlossen wird, und auch, wenn WP-Cron hängt, solange die Seite offen ist.
- Jeder Fehler ist sichtbar, mit Modul und Datum; nach einem Halt kann man an derselben Stelle fortsetzen.
- Ein Anwender ohne Technikwissen versteht, warum ein Cronjob hilft, und kann ihn mit der Anleitung anlegen.

**Nicht-Ziele**
- Abruf-Takt, Nachtmodus, Webhooks ändern (der Nachtlauf stellt nur seine Abfrage auf Tageswerte um, siehe 4.7)
- Aufrufe anderer Apps am selben Konto erkennen (geht nicht, die API verrät es nicht) — nur erklären
- Import automatisch nach dem Verbinden starten
- die sechs unstimmigen Tage reparieren
- Action Scheduler oder andere Bibliotheken

**Anti-Ziele (wäre ein Fehlschlag, auch wenn es technisch läuft)**
- Der Import verbraucht in einer Stunde mehr als ~20 Aufrufe oder treibt die Website über 100.
- Ein leerer Abschnitt kostet Hunderte Aufrufe (siehe 4.3).
- Der Import bleibt stehen, und der Anwender sieht nur einen eingefrorenen Balken.
- Tage fehlen ohne Hinweis.

## 3. Ansätze

| Ansatz | Bewertung |
|---|---|
| **A: Hintergrund per WP-Cron, Stand in einer Option, Seite fragt nur ab** | **gewählt.** Läuft ohne offene Seite, Tempo serverseitig erzwungen, passt zum vorhandenen Cron-Aufbau |
| B: heutige Browser-Schleife, nur langsamer | verworfen: Seite müsste stundenlang offen bleiben |
| C: Action Scheduler | verworfen: neue Abhängigkeit für einen einzigen Auftrag |

## 4. Verhalten

### 4.1 Der Auftrag

- „Import starten“ legt einen **Auftrag** an (eine Option, nicht autoload): Zeitraum, Liste der Abschnitte (je Modul, je Zeitspanne, Skala), aktueller Abschnitt, Zähler gespeicherter Tage, Fehlerversuche, Status (`laeuft`, `pausiert_429`, `wartet_limit`, `angehalten`, `fertig`, `abgebrochen`), Zeit des nächsten fälligen Schritts, ein kurzes Protokoll (letzte ~200 Zeilen).
- Es gibt **höchstens einen** Auftrag. Läuft schon einer, zeigt die Seite ihn statt des Startknopfs.
- Abschnitte: 1day-Module bis zu 1024 Tage je Abschnitt, Windmesser 40 Tage (`1hour`, 960 Werte). Beispiel 985 Tage, 6 Module: 5 × 1 + 25 = 30 Abschnitte.
- Ein **Schritt** = genau ein Abschnitt = ein getmeasure (plus mögliche Wiederholungen in `get_measure()` bei 5xx). Danach wird der nächste Schritt frühestens 3 Minuten später fällig.
- Schritte dürfen nie gleichzeitig laufen (Sperre, z. B. Transient mit kurzer Laufzeit).

### 4.2 Wer einen Schritt auslöst

1. **WP-Cron:** ein Einzelereignis zum nächsten fälligen Zeitpunkt.
2. **Die offene Import-Seite:** Sie fragt den Stand etwa alle 10 s per admin-ajax ab. Ist ein Schritt fällig und nicht gesperrt, führt die Abfrage ihn selbst aus. So läuft der Import auch bei blockiertem WP-Cron-Loopback oder ohne Besucher, solange die Seite offen ist.

Beide Wege gehen durch dieselbe Funktion; Fälligkeit, Sperre und Aufrufzähler gelten für beide.

### 4.3 Abschnitts-Logik und die Leere-Antwort-Falle

Heute rückt `fetch_chunk()` bei leerer Antwort **einen Tag** vor. Bei 1024-Tage-Abschnitten (z. B. Zeitraum vor Inbetriebnahme eines Moduls) würde das bis zu 1024 Schritte kosten. **Neu:** leere Antwort → weiter zum Ende des Abschnitts. Ebenso bei „Antwort da, aber 0 Tage“.

1day-Typen und Spalten:
- Außenmodul (NAModule1): `Temperature, min_temp, max_temp, Humidity` → `temp_avg, temp_min, temp_max, humidity_avg`
- Basis (NAMain): `Pressure, Humidity` → `pressure_avg, indoor_humidity_avg`
- Innenmodul (NAModule4): `Temperature, Humidity, CO2, Noise` → `indoor_temp_avg, indoor_humidity_avg, co2_avg, noise_avg`
- Regen (NAModule3): wie heute `sum_rain`, 1day, `optimize=true`, `real_time=true` — nur der Abschnitt wird größer
- Wind (NAModule2): wie heute 1hour, Mittel/Max/Kreismittel selbst gebildet, 40 Tage

1day-Abfragen mit `real_time=true` (Tagesgrenzen wie im Test).

**Zeitzone (Entscheidung des Entwurfs, nach Prüfer-Hinweis):** Netatmo stempelt 1day-Werte auf Mitternacht in der **Zeitzone der Station**. Das Plugin ordnet Tage heute nach `wp_timezone()` zu. Auf dev ist beides Europe/Berlin, deshalb passte der Test. Auf einer Website mit WordPress-Zeitzone UTC oder westlich der Station landeten alle 1day-Werte einen Tag zu früh. Das gilt schon heute für Regen. Darum: `place.timezone` aus getstationsdata wird gespeichert, und 1day-Zeitstempel werden mit der **Stations-Zeitzone** einem Kalendertag zugeordnet (Rückfall `wp_timezone()`, falls unbekannt). Weichen WordPress- und Stations-Zeitzone voneinander ab, zeigt die Import-Seite einen kurzen Hinweis. Stundenwerte (Wind) bleiben wie heute. Die Werte eines 1day-Abschnitts werden direkt übernommen, nicht nochmals gemittelt (eine Zahl pro Tag). Speichern wie heute per Upsert mit `COALESCE` (vorhandene Werte werden nur durch echte Werte überschrieben).

### 4.4 Aufrufzähler

- Zählt **jede** HTTP-Anfrage an die Netatmo-Daten-API (getstationsdata, getmeasure inkl. Wiederholungen, auch der Debug-Knopf in `class-naws-ajax.php`). Token-Erneuerung zählt nicht mit (Bauender darf mitzählen, wenn einfacher; dann im Text „Anfragen“ statt „Aufrufe“ vermeiden).
- Gleitendes 60-Minuten-Fenster, gespeichert klein (z. B. Zeitstempel-Liste oder Minuten-Eimer), nicht autoload.
- Vor jedem Import-Schritt: Zähler ≥ 50 → Schritt auslassen, Status `wartet_limit`, nächster Versuch in 3 Minuten.
- Anzeige auf der Import-Seite: „Netatmo-Aufrufe dieser Website in der letzten Stunde: 27“. Darunter ein Satz: Andere Websites oder Apps am selben Netatmo-Konto zählen bei Netatmo mit, das Plugin sieht sie nicht.

### 4.5 Fehler

- **Limit erreicht** (HTTP 429, oder HTTP 403 mit Netatmo-Fehlercode 26 „user usage reached“ — beides behandeln, welche Form Netatmo ab März schickt, ist nicht belegt): Status `pausiert_429`, nächster Schritt in 60 Minuten, gleicher Abschnitt. Kein Versuch verbraucht. `get_measure()` muss den HTTP-Code im `WP_Error` mitgeben, damit der Import 429 erkennt (heute geht diese Information verloren).
- **andere Fehler:** bis zu 3 Versuche desselben Abschnitts mit wachsender Pause (Vorschlag: 3, 10, 30 Minuten), danach Status `angehalten` mit Text „Wind­messer ab 14.03.2025 nicht geladen“ und Knopf **„Fortsetzen“** (gleicher Abschnitt, Versuche zurückgesetzt).
- Ungültiger Token / Verbindung getrennt: sofort `angehalten` mit Hinweis, die Verbindung in den Einstellungen zu prüfen.
- Jeder Halt und jede 429-Pause landet auch im vorhandenen Fehlerprotokoll (`NAWS_Logger`).
- **Hinweis im ganzen Admin (Entscheidung des Entwurfs, nach Prüfer-Hinweis):** Hält der Import an, erscheint auf allen Admin-Seiten für Administratoren ein Admin-Hinweis („Der Verlauf-Import ist angehalten: Windmesser ab 14.03.2025. Zum Import →“). Er bleibt, bis man fortsetzt oder abbricht. Ein Hinweis „Import fertig“ erscheint einmal und lässt sich wegklicken. Sonst würde man einen Halt erst bemerken, wenn man zufällig wieder auf die Import-Seite schaut.

### 4.6 Abbrechen, Fertig

- „Import abbrechen“ → Status `abgebrochen`, geplantes Ereignis entfernt, gespeicherte Tage bleiben. Danach kann ein neuer Import gestartet werden.
- Fertig → Zusammenfassung „985 Tage, 6 Module, 30 Abschnitte, fertig um 16:41“, Startknopf wieder sichtbar.
- Deaktivieren des Plugins entfernt das geplante Ereignis; der Auftrag bleibt und kann nach Reaktivieren fortgesetzt werden. Deinstallieren löscht Auftrag und Zähler.

### 4.7 Nachtlauf (Variante B, Frank 07.12.2026)

- Der Nachtlauf und das Vortags-Nachholen holen den Vortag ebenfalls mit `scale=1day` (Windmesser weiter `1hour`), über dieselbe Abrufmethode wie der Import. Kein zweiter Codepfad.
- **Warum:** Mit getrennten Wegen entstünden Tiefst-/Höchstwerte einmal aus Netatmos feinen Werten, einmal aus Stundenmitteln (glätten Spitzen); Rekorde, Monatsrückblick und Vorjahresvergleich würden leicht verzerrt.
- **Folge, bewusst akzeptiert:** Ab dem Update haben auch neue Tage ganze Zahlen bei Feuchte, Wind-Mittel, CO₂.
- **Zeitpunkt prüfen:** Netatmos Tageswert für gestern muss vollständig sein, wenn der Nachtlauf ihn holt (Module laden verzögert hoch). Auf dev prüfen, ob der heutige Zeitpunkt reicht; wenn nicht, den Vortag später holen oder in einem zweiten Lauf nachziehen. Ergebnis im Plan festhalten.
- Die Nacht-Aufrufe bleiben bei 1 je Modul, zählen im Aufrufzähler mit.

## 5. Oberfläche und Erklärung

Alle neuen Texte englisch im Quelltext und per gettext übersetzbar (de/nb kommen per GlotPress). Die bisher fest deutschen Texte der Import-Seite, die dieser Umbau anfasst, werden dabei ebenfalls übersetzbar.

### 5.1 Import-Seite

```
┌ Verlauf importieren ────────────────────────────────────┐
│ ℹ️ So funktioniert der Import                            │
│   Läuft im Hintergrund, etwa alle 3 Minuten ein Stück,   │
│   damit dein Netatmo-Limit (100 Aufrufe/Stunde ab März   │
│   2027) frei bleibt. Du kannst die Seite schließen.      │
│   Voraussichtliche Dauer für den gewählten Zeitraum: 1½ h │
│                                                          │
│ Von [28.03.2024]  Bis [06.12.2026]   [⬇️ Import starten] │
│                                                          │
│ ██████████████░░░░░░░░  62 %                             │
│ Windmesser: ab 14.03.2025 · 18 von 29 Abschnitten        │
│ Nächster Abschnitt in 2 Min. · fertig etwa 16:40         │
│ Netatmo-Aufrufe dieser Website, letzte Stunde: 27        │
│                                     [⏹ Import abbrechen] │
└──────────────────────────────────────────────────────────┘
```

- Die Dauer-Schätzung erscheint schon **vor** dem Start, sobald ein Zeitraum gewählt ist (Anzahl Abschnitte × 3 min).
- Statuszeilen je Zustand: läuft · wartet auf Limit („Die Website hat in der letzten Stunde schon 52 Netatmo-Aufrufe gemacht, der Import wartet kurz.“) · 429-Pause („Netatmo meldet zu viele Aufrufe. Der Import macht um 17:40 weiter.“) · angehalten (mit Fortsetzen) · fertig.
- Das Import-Protokoll rechts zeigt das Protokoll des Auftrags (auch nach Neuladen der Seite).
- Knöpfe „Debug“, „DB prüfen“, „Tabelle zurücksetzen“, Migration bleiben.
- Die Liste „Was importiert wird“ links wird an die tatsächlichen Werte angepasst (heute nennt sie nur einen Teil).

### 5.2 Hinweis, wenn WP-Cron hängt

Ist ein Schritt **mehr als 15 Minuten** überfällig, erscheint am Fortschritt ein gelber Kasten:

```
⚠️ Der Import wartet seit 25 Minuten auf WP-Cron.
   Deine Website hat gerade wenig Besucher – WordPress arbeitet nur,
   wenn jemand die Seite aufruft. Lass diese Seite offen, dann läuft
   der Import weiter, oder richte einmalig einen Cronjob ein (So geht's ▾).
```

### 5.3 Hilfe „Cronjob beim Hoster einrichten“ (aufklappbar)

Ein Baustein, der auf der Import-Seite, in den Einstellungen (beim Abruf-Intervall) und im Cron-Protokoll verwendet wird. Der heutige lange Absatz in `settings.php:237` und `cron-log.php:44` wird durch einen kurzen Satz plus diese Hilfe ersetzt.

Inhalt:
1. **Warum:** WordPress hat keine Uhr. Geplante Aufgaben (Abruf der Messwerte, Tageszusammenfassung, Import) laufen nur, wenn jemand die Website aufruft. Bei wenig besuchten Websites entstehen so Lücken. Ein Cronjob beim Hoster ruft WordPress regelmäßig auf — **empfohlen für jede Website mit diesem Plugin, nicht nur für den Import.**
2. **Schritt 1:** in `wp-config.php` über der Zeile „That's all, stop editing!“ einfügen: `define( 'DISABLE_WP_CRON', true );` (Kopierknopf). Hinweis: erst Schritt 2 einrichten, sonst laufen gar keine Aufgaben mehr.
3. **Schritt 2:** beim Hoster einen Cronjob alle 5 Minuten anlegen, mit der **echten Adresse dieser Website** (aus `site_url()`):
   - als Befehl: `curl -s https://example.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1` (Kopierknopf), alternativ mit `wget -q -O /dev/null …`
   - als Adresse für Hoster, die nur eine URL wollen: `https://example.com/wp-cron.php?doing_wp_cron` (Kopierknopf)
4. **Wo man das findet:** allgemein formuliert („im Kundenmenü des Hosters unter Cronjobs, Geplante Aufgaben oder Zeitgesteuerte Aufgaben; in cPanel unter ‚Cron Jobs‘, in Plesk unter ‚Geplante Aufgaben‘“). Hat der Hoster keine Cronjobs, kann ein externer Cron-Dienst die Adresse aufrufen. Keine Anbieter-Werbung, keine Links zu einzelnen Diensten.
5. **Kontrollanzeige:** „✅ Echter Cronjob erkannt – letzter Lauf vor 3 Minuten“ / „ℹ️ Noch kein Cronjob – WP-Cron läuft über Besucher“ / „⚠️ `DISABLE_WP_CRON` ist gesetzt, aber seit 40 Minuten kam kein Aufruf – prüfe den Cronjob beim Hoster“. Erkennung: `DISABLE_WP_CRON` gesetzt **und** Zeitpunkt des letzten WP-Cron-Laufs (vom Plugin bei jedem eigenen Cron-Hook festgehalten).

### 5.4 readme.txt

FAQ-Eintrag „The history import is slow / stops – why?“ und „Do I need a server cron job?“, kurz, mit Verweis auf die Hilfe im Plugin. Changelog-Eintrag inkl. Hinweis: Tageswerte kommen jetzt direkt von Netatmo (Feuchte, Wind-Mittel, CO₂ als ganze Zahlen); wer ältere Tage auf dieselbe Weise berechnet haben möchte, kann den Verlauf einmal neu importieren (freiwillig). Derselbe Satz steht auf der Import-Seite.

## 6. Tests

- Reine Funktionen ohne WordPress testbar machen und in `tests/` abdecken (Stil wie `tests/test-api-retry.php`): Abschnittsplanung (1024/40 Tage, Modulreihenfolge, Grenzen), Entscheidung „Schritt jetzt ausführen?“ (fällig, gesperrt, Zähler ≥ 50, 429-Pause), Fehler-Übergänge (3 Versuche → angehalten, 429 verbraucht keinen Versuch), leere Antwort → Abschnittsende, Zähler-Fenster (alte Einträge fallen raus), Dauer-Schätzung.
- `tests/test-import-js.php` vom Zweig `import-fehler` deckt die alte Browser-Wiederholung ab; anpassen oder ersetzen, je nachdem, was vom JS übrig bleibt.
- Auf dev: echter Import über den ganzen Zeitraum, dabei Aufrufzähler beobachten (nie > 20 Import-Aufrufe pro Stunde); Seite zu und wieder auf; Abbrechen; künstlicher Fehler (z. B. falsche Modul-ID) → angehalten → Fortsetzen; Hilfe mit echter dev-Adresse; Knöpfe hovern (Theme-Reset-Regel).
- **Nachtlauf: mindestens drei Nächte auf dev** vor dem Schnitt; die neuen Tageszeilen mit dem bisherigen Weg vergleichen (Stundenwerte derselben Tage einmalig nachholen) und den Zeitpunkt aus 4.7 bestätigen.
- **Netatmo-Aufrufe beim Testen auf dev sparsam:** dev teilt sich das Limit mit der Produktseite und Franks weiteren Websites.

## 7. Dem Bauenden überlassen

Name und Aufteilung der neuen Klasse; Format von Auftrag und Zähler; Einzelereignis vs. wiederkehrender Zeitplan (Ergebnis muss „frühestens alle 3 Minuten ein Schritt“ sein); genaue Pausen zwischen den Versuchen; Abfrage-Takt der Seite; wie das alte Browser-JS umgebaut wird; Texte im Detail (Sinn wie oben).
