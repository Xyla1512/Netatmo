# Verlauf-Import im Hintergrund, gedrosselt — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Der Verlauf-Import läuft im Hintergrund per WP-Cron mit höchstens einem Netatmo-Aufruf alle 3 Minuten, holt Tageswerte (`scale=1day`, Windmesser weiter `1hour`), zählt alle eigenen Netatmo-Aufrufe, pausiert bei Limit-Fehlern, hält bei Dauerfehlern sichtbar an und erklärt Anwendern, warum und wie sie einen echten Cronjob einrichten.

**Architecture:** Ein neuer Auftrag (`NAWS_Import_Job`, Option `naws_import_job`) zerlegt den Zeitraum in Abschnitte und führt pro Schritt genau einen Abschnitt über das vorhandene `NAWS_Importer::fetch_chunk()` aus; Schritte kommen von einem WP-Cron-Einzelereignis oder von der Status-Abfrage der offenen Import-Seite. Entscheidungen (planen, fällig?, Ergebnis verarbeiten) sind reine statische Funktionen ohne WordPress und werden in `tests/` geprüft; der WordPress-Kleber drumherum bleibt dünn. `fetch_chunk()` stellt für alle Aufrufer (Import, Nachtlauf, Nachholen, Admin-Knopf) auf Tageswerte um.

**Tech Stack:** PHP 8.0+ (Plugin), WordPress 6.2+, jQuery im Admin, Tests als eigenständige PHP-Skripte (`php tests/test-*.php`, lokal PHP 8.4 im PATH), JS-Tests über Node aus PHP heraus (Muster `tests/test-import-js.php`).

**Spec:** `docs/superpowers/specs/2026-12-07-import-drosselung-design.md`

## Global Constraints

- Zweig `import-drosselung` (von `import-fehler` 77ddcd7). Nichts pushen, kein Versions-Bump, kein Schnitt (Franks Ansage).
- Tempo: **ein Abschnitt frühestens alle 180 s** (≤ 20 Import-Aufrufe/h).
- Aufrufzähler: gleitendes **60-Minuten-Fenster**; Import-Schritt wird ausgelassen bei **≥ 50** eigenen Aufrufen.
- Limit-Fehler = HTTP 429 **oder** HTTP 403 mit Netatmo-Code 26 **oder** Netatmo-Code 26 → Pause **3600 s**, kein Versuch verbraucht.
- Andere Fehler: Wiederholung nach **180 s, 600 s, 1800 s**; schlägt auch der 4. Versuch fehl → Status `halted`.
- Abschnittslängen: `1day` → **1024 Tage**, `1hour` (nur NAModule2) → **40 Tage**.
- 1day-Abfragen: `real_time=true`, `optimize=true`; Tag = Datum in der **Stations-Zeitzone** (Rückfall `naws_timezone()`).
- Hinweis „WP-Cron hängt“ ab **900 s** Überfälligkeit.
- Alle neuen Oberflächentexte englisch im Quelltext, gettext-Domain `xtx-integration-for-netatmo`; angefasste deutsche Festtexte der Import-Seite werden übersetzbar.
- Jeder neue Knopf: eigene `:hover`/`:focus`-Regeln mit zwei Klassen im Selektor, Farben aus der Palette des Bausteins (Theme-Reset-Regel, Frank 10.09.2026).
- WP-Review-Regeln: Nonce + `manage_options` in jedem AJAX-Endpunkt, Eingaben sanitizen, Ausgaben escapen, Optionen des Auftrags/Zählers `autoload = false`.
- CRLF-Falle: Dateien im Repo haben gemischte Zeilenenden; Ersetzungen auf die vorhandenen Enden der Datei abstimmen.
- Netatmo-Aufrufe auf dev sparsam: dev teilt das Limit mit Franks weiteren Websites.

## Review Focus

1. **Zeitraum vor Inbetriebnahme eines Moduls** (leere Antwort für 1024 Tage) → genau ein Aufruf, weiter zum Abschnittsende; Test in Task 3.
2. **Zwei Schritte gleichzeitig** (Cron-Ereignis und Status-Abfrage im selben Moment) → nur einer ruft Netatmo; Test der Sperr-Entscheidung in Task 4.
3. **Seite wird während eines laufenden Auftrags neu geladen oder in zwei Tabs geöffnet** → zeigt denselben Auftrag, kein zweiter Start möglich; Test in Task 5 (`start` bei laufendem Auftrag → Fehler).
4. **Website-Zeitzone UTC, Station Europe/Berlin** → 1day-Werte landen auf dem richtigen Kalendertag; Test in Task 3.
5. **Plugin wird während des Imports deaktiviert und wieder aktiviert** → Auftrag bleibt, geht nach Reaktivieren beim nächsten Abruf der Seite oder Cron weiter; Test in Task 4 (`decide` mit fälligem Auftrag ohne geplantes Ereignis → `run`).

---

### Task 1: Aufrufzähler und Fehlerdaten der Netatmo-Abfragen

**Files:**
- Create: `includes/class-naws-call-counter.php`
- Modify: `includes/class-naws-api.php` (`get_stations_data()` ab Zeile 307, `get_measure()` ab Zeile 384: jede Anfrage an die Daten-API zählen; `WP_Error` mit Daten)
- Modify: `includes/class-naws-ajax.php:189` (Debug-Abfrage zählen)
- Modify: `xtx-integration-for-netatmo.php` (require vor `class-naws-api.php`)
- Modify: `uninstall.php` (Option `naws_api_calls` löschen)
- Test: `tests/test-call-counter.php`, `tests/test-api-retry.php` (erweitern)

**Interfaces:**
- Produces:
  - `NAWS_Call_Counter::OPTION = 'naws_api_calls'`, `NAWS_Call_Counter::WINDOW = 3600`
  - `NAWS_Call_Counter::prune( array $stamps, int $now ): array` — rein, behält Zeitstempel `> $now - WINDOW`, sortiert aufsteigend
  - `NAWS_Call_Counter::record( ?int $now = null ): void` — hängt an, prunt, speichert (`autoload false`)
  - `NAWS_Call_Counter::count( ?int $now = null ): int`
  - `NAWS_API::is_rate_limited( int $http_code, ?int $error_code ): bool` — rein
  - Fehler aus `get_measure()`/`get_stations_data()` mit Code `api_error` tragen `get_error_data()` = `[ 'http' => int, 'netatmo' => ?int ]`

- [ ] **Step 1: Failing tests schreiben**

`tests/test-call-counter.php` (Stubs für `get_option`/`update_option` wie in `tests/test-rain-ticks.php`):
```php
check( 'prune wirft alte weg', NAWS_Call_Counter::prune( [ 1000, 5000, 9000 ], 9000 ), [ 9000 ] ); // 5000 = 9000-4000 > 3600 alt
check( 'prune Grenze exakt 3600 fällt raus', NAWS_Call_Counter::prune( [ 5400, 5401 ], 9000 ), [ 5401 ] );
NAWS_Call_Counter::record( 100 ); NAWS_Call_Counter::record( 200 ); NAWS_Call_Counter::record( 4000 );
check( 'count im Fenster', NAWS_Call_Counter::count( 4000 ), 2 );          // 100 ist raus (4000-3600=400)
check( 'autoload aus', $GLOBALS['naws_test_autoload']['naws_api_calls'], false );
```
`tests/test-api-retry.php` ergänzen:
```php
check( '429 ist Limit',            NAWS_API::is_rate_limited( 429, null ), true );
check( '403 + Code 26 ist Limit',  NAWS_API::is_rate_limited( 403, 26 ),  true );
check( 'Code 26 allein ist Limit', NAWS_API::is_rate_limited( 200, 26 ),  true );
check( '403 ohne 26 kein Limit',   NAWS_API::is_rate_limited( 403, 13 ),  false );
check( '503 kein Limit',           NAWS_API::is_rate_limited( 503, 27 ),  false );
```

- [ ] **Step 2: Tests laufen lassen, sie scheitern**

Run: `php tests/test-call-counter.php; php tests/test-api-retry.php`
Expected: Fatal „Class NAWS_Call_Counter not found“ bzw. „Call to undefined method NAWS_API::is_rate_limited“

- [ ] **Step 3: `NAWS_Call_Counter` anlegen, `is_rate_limited()` ergänzen, Zählung einbauen**

`NAWS_Call_Counter::record()` direkt vor jedem `wp_remote_get`/`wp_remote_post` an `STATIONS_URL`/`MEASURE_URL` (also jede Wiederholung) und vor der Debug-Abfrage in `class-naws-ajax.php:189`. Token-Erneuerung (`TOKEN_URL`) zählt nicht. Beide `api_error`-Rückgaben bekommen das Daten-Array als drittes `WP_Error`-Argument; Nachrichtentext unverändert. `retry_delay()` bleibt unverändert (429 wird nicht wiederholt).

- [ ] **Step 4: Tests laufen lassen, sie bestehen**

Run: `php tests/test-call-counter.php; php tests/test-api-retry.php; php tests/test-main-requires.php`
Expected: jeweils „… 0 fehlgeschlagen“

- [ ] **Step 5: Commit**

```bash
git add includes/class-naws-call-counter.php includes/class-naws-api.php includes/class-naws-ajax.php xtx-integration-for-netatmo.php uninstall.php tests/test-call-counter.php tests/test-api-retry.php
git commit -m "Count every Netatmo data request in a rolling hour; tag API errors with HTTP and Netatmo codes"
```

---

### Task 2: Stations-Zeitzone merken

**Files:**
- Modify: `includes/class-naws-api.php` (`sync_current_data()`, Schleife über `$devices` ab Zeile 520)
- Modify: `includes/class-naws-importer-v2.php` (neue Hilfsfunktion)
- Test: `tests/test-station-timezone.php`

**Interfaces:**
- Produces:
  - Option `naws_station_timezones` = `[ station_id => 'Europe/Berlin', … ]`, `autoload false`, geschrieben nur bei Änderung
  - `NAWS_Importer::station_timezone( string $station_id ): DateTimeZone` — Wert aus der Option, bei fehlendem/ungültigem Eintrag `naws_timezone()`

- [ ] **Step 1: Failing test**
```php
$GLOBALS['naws_test_options']['naws_station_timezones'] = [ '70:ee' => 'Europe/Berlin', 'bad' => 'Mars/Olympus' ];
check( 'bekannt',   NAWS_Importer::station_timezone( '70:ee' )->getName(), 'Europe/Berlin' );
check( 'ungültig → WP', NAWS_Importer::station_timezone( 'bad' )->getName(), 'UTC' );   // Stub wp_timezone() = UTC
check( 'unbekannt → WP', NAWS_Importer::station_timezone( 'x' )->getName(), 'UTC' );
```
- [ ] **Step 2:** Run `php tests/test-station-timezone.php` → Expected: undefined method
- [ ] **Step 3:** `station_timezone()` implementieren (`new DateTimeZone()` in try/catch); in `sync_current_data()` `$device['place']['timezone']` je `$device['_id']` sammeln und die Option nur schreiben, wenn sich das Array ändert.
- [ ] **Step 4:** Run `php tests/test-station-timezone.php` → Expected: 0 fehlgeschlagen
- [ ] **Step 5: Commit** `git commit -m "Remember each station's time zone from getstationsdata"`

---

### Task 3: Tageswerte in `fetch_chunk()` (Import, Nachtlauf, Nachholen, Admin-Knopf)

**Files:**
- Modify: `includes/class-naws-importer-v2.php`
- Test: `tests/test-importer-daily.php`

**Interfaces:**
- Consumes: `NAWS_Importer::station_timezone()` (Task 2)
- Produces:
  - `NAWS_Importer::FETCH_TYPES` neu: `NAMain => [Pressure, Humidity]`, `NAModule1 => [Temperature, min_temp, max_temp, Humidity]`, `NAModule2 => [WindStrength, WindAngle, GustStrength, GustAngle]`, `NAModule3 => [sum_rain]`, `NAModule4 => [Temperature, Humidity, CO2, Noise]`
  - `NAWS_Importer::scale_for( string $class ): string` — `'1hour'` für `NAModule2`, sonst `'1day'`
  - `NAWS_Importer::days_per_chunk( string $scale ): int` — 1024 bzw. 40
  - `NAWS_Importer::chunk_end( int $begin, int $end, string $scale ): int` — `min( $end, $begin + days*DAY_IN_SECONDS - 1 )`
  - `NAWS_Importer::parse_response( array $body, array $types, DateTimeZone $tz ): array` (bisher privat `parse_hourly_to_daily`, jetzt öffentlich, mit Zeitzone)
  - `NAWS_Importer::map_to_columns( string $class, array $vals ): array` (öffentlich)
  - `fetch_chunk()` Signatur und Rückgabe **unverändert** (`inserted`, `rows_fetched`, `next_begin`, `debug`); bei leerer Antwort oder 0 Tagen: `next_begin = chunk_end + 1` (oder `null`, wenn `chunk_end >= date_end`)

- [ ] **Step 1: Failing tests**
```php
check( 'Wind bleibt Stunde',   NAWS_Importer::scale_for( 'NAModule2' ), '1hour' );
check( 'Außen Tag',            NAWS_Importer::scale_for( 'NAModule1' ), '1day' );
check( 'Tagesabschnitt 1024',  NAWS_Importer::chunk_end( 0, 10**9, '1day' ),  1024 * 86400 - 1 );
check( 'Stundenabschnitt 40',  NAWS_Importer::chunk_end( 0, 10**9, '1hour' ), 40 * 86400 - 1 );
check( 'Ende begrenzt',        NAWS_Importer::chunk_end( 0, 500, '1day' ), 500 );
// Stations-Zeitzone: 2026-01-10 00:00 Europe/Berlin = 2026-01-09 23:00 UTC
$body = [ [ 'beg_time' => 1767999600, 'step_time' => 86400, 'value' => [ [ 3.4, -1.2, 7.9, 88 ] ] ] ];
$d = NAWS_Importer::parse_response( $body, [ 'Temperature', 'min_temp', 'max_temp', 'Humidity' ], new DateTimeZone( 'Europe/Berlin' ) );
check( 'Tag nach Stationszeit', array_keys( $d ), [ '2026-01-10' ] );
$c = NAWS_Importer::map_to_columns( 'NAModule1', $d['2026-01-10'] );
check( 'min aus min_temp', $c['temp_min'], -1.2 );
check( 'max aus max_temp', $c['temp_max'], 7.9 );
check( 'avg aus Temperature', $c['temp_avg'], 3.4 );
check( 'Feuchte', $c['humidity_avg'], 88.0 );
// Stundenwerte ohne min_temp/max_temp: Rückfall wie bisher
$c2 = NAWS_Importer::map_to_columns( 'NAModule1', [ 'Temperature' => [ 1.0, 5.0 ] ] );
check( 'Rückfall min', $c2['temp_min'], 1.0 ); check( 'Rückfall max', $c2['temp_max'], 5.0 );
```
Leere-Antwort-Fall: `fetch_chunk()` mit gestelltem `NAWS_API` (Stub-Klasse im Test, `get_measure()` liefert `[]`, zählt Aufrufe): `fetch_chunk(dev, mod, 'NAModule1', 0, 2000*86400)` → `next_begin === 1024*86400` und genau 1 Aufruf; der Stub prüft außerdem, dass `scale='1day'`, `real_time=true`, `optimize=true` übergeben wurden.

- [ ] **Step 2:** Run `php tests/test-importer-daily.php` → Expected: undefined methods
- [ ] **Step 3: Umbau**

`fetch_chunk()` nutzt `scale_for()`, `chunk_end()`, für `1day` `real_time=true`/`optimize=true`, für `1hour` wie bisher (`false`/`false`); Zeitzone für die Tageszuordnung = `station_timezone( $device_id )` bei `1day`, `naws_timezone()` bei `1hour`; auch der Bereichsfilter (`$allowed_min/max`) nutzt dieselbe Zeitzone. `map_to_columns()`: `temp_min`/`temp_max` aus `min_temp`/`max_temp`, wenn vorhanden, sonst aus `Temperature`. `next_begin` nach erfolgreichem Abschnitt: Mitternacht des Folgetags von `last_day` in derselben Zeitzone (wie heute), aber mindestens `chunk_end + 1`, wenn `last_day` vor dem Abschnittsende liegt (Lücken am Ende dürfen nicht zu Ein-Tages-Schritten führen). Klassenkommentar oben an die neue Strategie anpassen.

- [ ] **Step 4:** Run `php tests/test-importer-daily.php; php tests/test-gust-max.php; php tests/test-history-leap-day.php` → Expected: 0 fehlgeschlagen
- [ ] **Step 5: Commit** `git commit -m "Fetch daily values (scale=1day) for all modules but the wind gauge; empty answers skip the whole section"`

---

### Task 4: Der Import-Auftrag (`NAWS_Import_Job`)

**Files:**
- Create: `includes/class-naws-import-job.php`
- Modify: `xtx-integration-for-netatmo.php` (require nach `class-naws-importer-v2.php`; Instanz beim Laden), `includes/class-naws-cron.php` (`deactivate()` entfernt `naws_import_step`), `uninstall.php` (Optionen `naws_import_job`, Transient `naws_import_lock`)
- Test: `tests/test-import-job.php`

**Interfaces:**
- Consumes: `NAWS_Call_Counter::count()`, `NAWS_API::is_rate_limited()`, `WP_Error`-Daten `['http','netatmo']` (Task 1); `NAWS_Importer::fetch_chunk()`, `classify_module()`, `scale_for()`, `days_per_chunk()` (Task 3); `NAWS_Database::get_modules( true )`; `NAWS_Helpers::display_name()`
- Produces (Konstanten): `OPTION='naws_import_job'`, `HOOK='naws_import_step'`, `LOCK='naws_import_lock'` (Transient, 120 s), `STEP_GAP=180`, `CALL_LIMIT=50`, `RATE_PAUSE=3600`, `RETRY_WAITS=[180,600,1800]`, `STALL_AFTER=900`, `LOG_MAX=200`
- Produces (Auftrag, Array): `status` ∈ `running|waiting_limit|paused_rate|halted|done|cancelled`, `from`, `to` (Y-m-d), `sections` (Liste von `[module_id, module_type, device_id, module_name, begin, end, scale]`), `index` (aktueller Abschnitt), `cursor` (Unix-Zeit, Beginn des nächsten Abrufs im Abschnitt), `attempts`, `next_due`, `inserted`, `calls`, `started`, `finished`, `message`, `log` (Liste `[ts, level, text]`), `notice_seen` (bool)
- Produces (rein, ohne WordPress):
  - `plan_sections( array $modules, int $begin, int $end ): array` — `$modules` Einträge `[module_id, module_type, device_id, module_name]`; nicht importierbare Typen übersprungen; Reihenfolge der Module bleibt
  - `count_calls( array $sections ): int` — Summe `ceil( (end-begin+1) / (days*86400) )`
  - `estimate_seconds( int $calls ): int` — `max( 0, $calls - 1 ) * STEP_GAP`
  - `decide( array $job, int $now, int $calls_last_hour, bool $locked ): string` — `'idle'` (kein laufender Status), `'locked'`, `'wait'` (`$now < next_due`), `'limit'` (`$calls_last_hour >= CALL_LIMIT`), sonst `'run'`; `running`, `waiting_limit`, `paused_rate` gelten als laufend
  - `classify_error( string $wp_code, int $http, ?int $netatmo ): string` — `'rate'` über `is_rate_limited()`; `'auth'` bei den Fehlercodes, die `ensure_token()`/`refresh_access_token()` liefern (in `class-naws-api.php:78-135`, `219-235` nachsehen) oder HTTP 401/403 ohne Code 26; sonst `'other'`
  - `apply_result( array $job, array $r, int $now ): array` — `$r` = `['ok'=>bool, 'next_begin'=>?int, 'inserted'=>int, 'kind'=>'rate'|'auth'|'other'|null, 'message'=>string]`; Übergänge siehe Tests
  - `apply_limit_skip( array $job, int $now ): array` — `status=waiting_limit`, `next_due=$now+STEP_GAP`
- Produces (WordPress-Kleber): `start( string $from, string $to ): array|WP_Error`, `cancel(): array`, `resume(): array`, `step(): void` (Cron-Ziel), `maybe_step(): void` (für Status-Abfrage), `get(): ?array`, `status_for_ui( ?int $now = null ): array` (siehe Task 5), `mark_notice_seen(): void`

- [ ] **Step 1: Failing tests** (`tests/test-import-job.php`, Stubs: `WP_Error` mit `get_error_data()`, `DAY_IN_SECONDS`)
```php
$mods = [ [ 'b','NAMain','b','Basis' ], [ 'w','NAModule2','b','Wind' ], [ 'x','NAPlug','b','Relais' ] ];
$s = NAWS_Import_Job::plan_sections( $mods, 0, 985 * 86400 - 1 );
check( 'Relais übersprungen', count( $s ), 2 );
check( 'Basis 1day',  $s[0][6], '1day' );
check( 'Aufrufe 985 Tage', NAWS_Import_Job::count_calls( $s ), 1 + 25 );     // Basis 1, Wind ceil(985/40)=25
check( 'Schätzung', NAWS_Import_Job::estimate_seconds( 26 ), 25 * 180 );
$job = [ 'status' => 'running', 'next_due' => 1000, 'attempts' => 0, 'index' => 0, 'cursor' => 0, 'sections' => $s, 'inserted' => 0, 'log' => [] ];
check( 'zu früh',   NAWS_Import_Job::decide( $job, 999, 0, false ),  'wait' );
check( 'gesperrt',  NAWS_Import_Job::decide( $job, 1000, 0, true ),  'locked' );
check( 'Limit',     NAWS_Import_Job::decide( $job, 1000, 50, false ), 'limit' );
check( 'unter Limit', NAWS_Import_Job::decide( $job, 1000, 49, false ), 'run' );
check( 'halted ruht', NAWS_Import_Job::decide( [ 'status' => 'halted' ] + $job, 5000, 0, false ), 'idle' );
// Erfolg mitten im Abschnitt → cursor vor, gleicher index, +180 s
$j = NAWS_Import_Job::apply_result( $job, [ 'ok'=>true, 'next_begin'=>40*86400, 'inserted'=>40, 'kind'=>null, 'message'=>'' ], 2000 );
check( 'cursor', $j['cursor'], 40*86400 ); check( 'index bleibt', $j['index'], 0 ); check( 'due', $j['next_due'], 2180 );
// Erfolg, Abschnitt fertig → nächster Abschnitt, cursor = dessen begin
$j = NAWS_Import_Job::apply_result( $job, [ 'ok'=>true, 'next_begin'=>null, 'inserted'=>1, 'kind'=>null, 'message'=>'' ], 2000 );
check( 'nächster Abschnitt', $j['index'], 1 ); check( 'cursor = begin', $j['cursor'], $s[1][4] );
// letzter Abschnitt fertig → done
$last = [ 'index' => 1 ] + $job;
check( 'fertig', NAWS_Import_Job::apply_result( $last, [ 'ok'=>true, 'next_begin'=>null, 'inserted'=>0, 'kind'=>null, 'message'=>'' ], 2000 )['status'], 'done' );
// Limit-Fehler: Pause 3600, Versuch nicht verbraucht
$j = NAWS_Import_Job::apply_result( $job, [ 'ok'=>false, 'next_begin'=>null, 'inserted'=>0, 'kind'=>'rate', 'message'=>'x' ], 2000 );
check( 'rate status', $j['status'], 'paused_rate' ); check( 'rate due', $j['next_due'], 5600 ); check( 'rate attempts', $j['attempts'], 0 );
// andere Fehler: 180, 600, 1800, dann halted
$j = $job; $dues = [];
for ( $i = 0; $i < 4; $i++ ) { $j = NAWS_Import_Job::apply_result( $j, [ 'ok'=>false, 'next_begin'=>null, 'inserted'=>0, 'kind'=>'other', 'message'=>'boom' ], 2000 ); $dues[] = $j['next_due'] ?? null; }
check( 'Pausen', array_slice( $dues, 0, 3 ), [ 2180, 2600, 3800 ] );
check( 'nach 4. Fehlschlag angehalten', $j['status'], 'halted' );
check( 'cursor bleibt beim Halt', $j['cursor'], 0 );
// Auth: sofort halted
check( 'auth hält sofort', NAWS_Import_Job::apply_result( $job, [ 'ok'=>false, 'next_begin'=>null, 'inserted'=>0, 'kind'=>'auth', 'message'=>'x' ], 2000 )['status'], 'halted' );
// Erfolg nach Fehlern setzt attempts zurück
$f = NAWS_Import_Job::apply_result( $job, [ 'ok'=>false, 'next_begin'=>null, 'inserted'=>0, 'kind'=>'other', 'message'=>'x' ], 2000 );
check( 'attempts zurück', NAWS_Import_Job::apply_result( $f, [ 'ok'=>true, 'next_begin'=>86400, 'inserted'=>1, 'kind'=>null, 'message'=>'' ], 2200 )['attempts'], 0 );
// Log kappt bei 200
$big = [ 'log' => array_fill( 0, 200, [ 1, 'info', 'x' ] ) ] + $job;
check( 'Log max 200', count( NAWS_Import_Job::apply_result( $big, [ 'ok'=>true, 'next_begin'=>86400, 'inserted'=>1, 'kind'=>null, 'message'=>'' ], 2000 )['log'] ), 200 );
// Reaktivierung: fälliger Auftrag ohne Cron-Ereignis wird ausgeführt
check( 'nach Reaktivierung run', NAWS_Import_Job::decide( [ 'status' => 'waiting_limit', 'next_due' => 10 ] + $job, 99999, 0, false ), 'run' );
check( 'classify 429', NAWS_Import_Job::classify_error( 'api_error', 429, null ), 'rate' );
check( 'classify 503', NAWS_Import_Job::classify_error( 'api_error', 503, 27 ), 'other' );
```
- [ ] **Step 2:** Run `php tests/test-import-job.php` → Expected: Class not found
- [ ] **Step 3: Reine Funktionen implementieren**; jede Zustandsänderung schreibt eine Logzeile (Ebene `ok|warn|error|info`, englischer Text mit Modul + Datum im Format `Y-m-d` der Stationszeit). Halt- und Limit-Pausen zusätzlich `NAWS_Logger::warning( 'import', … )`.
- [ ] **Step 4: WordPress-Kleber**
  - `start()`: lehnt ab, wenn ein Auftrag mit laufendem Status existiert (`WP_Error 'import_running'`), wenn `from > to`, `to >= heute`, Datum ungültig (`WP_Error 'import_range'`), oder keine importierbaren Module; Zeitraum in Unix-Zeit über `naws_timezone()` wie heute die JS-Seite (`from 00:00:00`, `to 23:59:59`); legt Auftrag an (`autoload false`), `next_due = now`, plant `wp_schedule_single_event( now, HOOK )`.
  - `step()`/`maybe_step()`: Lock per `get_transient`/`set_transient( LOCK, 1, 120 )` (bewusst einfach; zweiter gleichzeitiger Aufrufer sieht die Sperre), `decide()`, bei `run` genau ein `fetch_chunk( device, module, type, cursor, section_end )`, `WP_Error` → `classify_error()` mit `get_error_data()`, `apply_result()`, speichern, Sperre lösen, nächstes Einzelereignis zu `next_due` planen (vorher `wp_clear_scheduled_hook( HOOK )`). `limit` → `apply_limit_skip()`. Am Ende `NAWS_Database::flush_caches()`, wenn `done`.
  - `step()` setzt zusätzlich `update_option( 'naws_last_cron_tick', time(), false )`, wenn `wp_doing_cron()` (siehe Task 6).
  - `cancel()`: Status `cancelled`, Hook leeren. `resume()`: nur aus `halted`: `attempts=0`, `status=running`, `next_due=now`, Ereignis planen.
  - Konstruktor: `add_action( HOOK, [ $this, 'step' ] )`.
- [ ] **Step 5:** Run `php tests/test-import-job.php; php tests/test-main-requires.php; php tests/test-cron-reschedule.php` → Expected: 0 fehlgeschlagen
- [ ] **Step 6: Commit** `git commit -m "Background import job: one section per step, 3-minute pace, rate-limit pause, retries, halt"`

---

### Task 5: AJAX-Endpunkte für den Auftrag

**Files:**
- Modify: `includes/class-naws-ajax.php` (Endpunkte `naws_import_start`, `naws_import_status`, `naws_import_cancel`, `naws_import_resume`; `naws_import_chunk` samt `import_chunk()` entfernen)
- Test: `tests/test-import-ajax.php`

**Interfaces:**
- Consumes: `NAWS_Import_Job::start/cancel/resume/maybe_step/status_for_ui` (Task 4)
- Produces: alle vier antworten mit `wp_send_json_success( NAWS_Import_Job::status_for_ui() )` bzw. `wp_send_json_error( [ 'message' => … ] )`. `status_for_ui()` liefert:
  `[ 'status' => string, 'percent' => int 0-100, 'done_calls' => int, 'total_calls' => int, 'module' => string, 'from_date' => 'Y-m-d', 'next_in' => int Sekunden, 'eta' => int Unix, 'calls_last_hour' => int, 'stalled_for' => int Sekunden (0 = nicht hängend; > 0 ab STALL_AFTER Überfälligkeit), 'inserted' => int, 'message' => string, 'log' => array, 'tz_mismatch' => bool ]`
  `naws_import_status` ruft vorher `maybe_step()`. Neuer Endpunkt `naws_import_estimate` (`from`, `to`) → `[ 'calls' => int, 'seconds' => int ]` für die Vorab-Schätzung.

- [ ] **Step 1: Failing test** — Stubs für `check_ajax_referer`, `current_user_can`, `wp_send_json_*` (werfen eine Ausnahme mit der Nutzlast); Fälle: ohne Recht → Fehler 403; `naws_import_start` mit `from=2026-12-10`, `to=2026-12-01` → Fehler mit Code `import_range`; zweiter Start bei laufendem Auftrag → Fehler `import_running`; `status_for_ui()` bei `next_due = now - 1000` und Status `running` → `stalled_for === 1000`; bei `next_due = now - 100` → `stalled_for === 0`.
- [ ] **Step 2:** Run `php tests/test-import-ajax.php` → Expected: FAIL
- [ ] **Step 3:** Endpunkte implementieren (Nonce `naws_admin_nonce`, `manage_options`, `sanitize_text_field( wp_unslash() )`, Datum per `DateTimeImmutable::createFromFormat( 'Y-m-d' )` prüfen). `tz_mismatch` = Stations-Zeitzone der ersten Station ≠ `naws_timezone()`.
- [ ] **Step 4:** Run `php tests/test-import-ajax.php; php tests/test-ajax-input-limits.php` → Expected: 0 fehlgeschlagen
- [ ] **Step 5: Commit** `git commit -m "AJAX endpoints to start, watch, cancel and resume the background import"`

---

### Task 6: Nachtlauf mit Zwei-Tage-Fenster und Cron-Herzschlag

**Files:**
- Modify: `includes/class-naws-cron.php` (`run_fetch()` Nachholen ab Zeile 438, `run_daily_summary()` ab Zeile 469)
- Modify: `includes/class-naws-ajax.php` (`run_daily_summary()` ab Zeile 792, gleiche Fenster-Logik)
- Test: `tests/test-daily-window.php`, `tests/test-cron-status.php`

**Interfaces:**
- Produces:
  - `NAWS_Cron::daily_window( string $yesterday, DateTimeZone $tz ): array` — `[ start of (yesterday - 1 day) 00:00:00, end of yesterday 23:59:59 ]`. Zwei Tage in **einem** Aufruf je Modul: holt den Vortag noch einmal nach, falls Netatmos Tageswert um 00:01 noch unvollständig war.
  - Option `naws_last_cron_tick` (Unix-Zeit), geschrieben in `run_fetch()`, `run_daily_summary()` und `NAWS_Import_Job::step()`, jeweils nur wenn `wp_doing_cron()`.
  - `NAWS_Cron::cron_status( bool $wp_cron_disabled, int $last_tick, int $now ): string` — `'real_ok'` (deaktiviert und Tick ≤ 1200 s alt), `'real_stalled'` (deaktiviert, Tick älter oder 0), `'visitors'` (nicht deaktiviert)

- [ ] **Step 1: Failing tests**
```php
$w = NAWS_Cron::daily_window( '2026-12-06', new DateTimeZone( 'Europe/Berlin' ) );
check( 'Start Vorvortag', wp_date_stub( $w[0] ), '2026-12-05 00:00:00' );
check( 'Ende Vortag',     wp_date_stub( $w[1] ), '2026-12-06 23:59:59' );
check( 'echt ok',      NAWS_Cron::cron_status( true, 9000, 10000 ), 'real_ok' );
check( 'echt hängt',   NAWS_Cron::cron_status( true, 1000, 10000 ), 'real_stalled' );
check( 'nie gelaufen', NAWS_Cron::cron_status( true, 0, 10000 ), 'real_stalled' );
check( 'Besucher',     NAWS_Cron::cron_status( false, 9000, 10000 ), 'visitors' );
```
- [ ] **Step 2:** Run → FAIL
- [ ] **Step 3:** Implementieren; die drei Aufrufer nutzen `daily_window()`; `naws_last_daily_summary` bleibt der Vortag.
- [ ] **Step 4:** Run `php tests/test-daily-window.php; php tests/test-cron-status.php; php tests/test-cron-polling.php; php tests/test-retention.php` → Expected: 0 fehlgeschlagen
- [ ] **Step 5: Commit** `git commit -m "Night run re-fetches the day before as well; record a cron heartbeat for the cron help"`

---

### Task 7: Cronjob-Hilfe und Admin-Hinweise

**Files:**
- Create: `admin/views/partials/cron-help.php`
- Modify: `admin/views/settings.php:237`, `admin/views/cron-log.php:44` (langer Absatz → ein Satz + Hilfe)
- Modify: `includes/class-naws-admin.php` (`admin_notices()` ab Zeile 513; AJAX/Link zum Wegklicken des Fertig-Hinweises)
- Modify: `assets/css/admin.css`
- Test: `tests/test-cron-help.php`, `tests/test-import-notice.php`

**Interfaces:**
- Consumes: `NAWS_Cron::cron_status()` (Task 6), `NAWS_Import_Job::get()`, `mark_notice_seen()` (Task 4)
- Produces:
  - Partial mit Variable `$naws_cron_help_context` ∈ `import|settings|cron-log` (nur für Überschriftsebene/ID), gibt ein `<details class="naws-cron-help">` aus
  - `NAWS_Admin::cron_commands( string $site_url ): array` — rein: `[ 'curl' => "curl -s {url}wp-cron.php?doing_wp_cron >/dev/null 2>&1", 'wget' => "wget -q -O /dev/null {url}wp-cron.php?doing_wp_cron", 'url' => "{url}wp-cron.php?doing_wp_cron" ]` mit `trailingslashit( site_url() )`
  - `NAWS_Admin::import_notice( ?array $job ): ?array` — rein: `halted` → `[ 'type' => 'warning', 'text' => …Modul + Datum…, 'dismissible' => false ]`; `done` und `notice_seen` false → `[ 'type' => 'success', …, 'dismissible' => true ]`; sonst `null`

- [ ] **Step 1: Failing tests**
```php
$c = NAWS_Admin::cron_commands( 'https://example.com' );
check( 'curl', $c['curl'], 'curl -s https://example.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1' );
check( 'url',  $c['url'],  'https://example.com/wp-cron.php?doing_wp_cron' );
check( 'halted Hinweis', NAWS_Admin::import_notice( [ 'status' => 'halted', 'message' => 'Wind 2025-03-14' ] + $base )['type'], 'warning' );
check( 'done einmal',    NAWS_Admin::import_notice( [ 'status' => 'done', 'notice_seen' => false ] + $base )['dismissible'], true );
check( 'done gesehen',   NAWS_Admin::import_notice( [ 'status' => 'done', 'notice_seen' => true ] + $base ), null );
check( 'läuft: nichts',  NAWS_Admin::import_notice( [ 'status' => 'running' ] + $base ), null );
```
Zusätzlich Render-Test des Partials (Muster `tests/test-modules-screen.php`): enthält `DISABLE_WP_CRON`, die drei Befehle mit der gestubbten Site-Adresse, je einen Kopierknopf mit Klasse `naws-copy-btn`, und für jeden der drei `cron_status`-Werte den passenden Statustext.
- [ ] **Step 2:** Run → FAIL
- [ ] **Step 3: Implementieren.** Texte inhaltlich wie Spec 5.3 (Warum · Schritt 1 `wp-config.php` mit Warnung „erst Schritt 2“ · Schritt 2 Befehl/Adresse alle 5 Minuten · Wo finde ich das: cPanel „Cron Jobs“, Plesk „Scheduled Tasks“, sonst Kundenmenü; externer Cron-Dienst ohne Namen/Links · Kontrollanzeige). Hinweis „wird für jede Website mit diesem Plugin empfohlen, nicht nur für den Import“. Kopierknöpfe per `navigator.clipboard` im vorhandenen `naws-admin`-Skript. Admin-Hinweis nur für `manage_options`, mit Link `admin.php?page=naws-import`; Fertig-Hinweis wegklickbar (AJAX `naws_import_notice_seen` mit Nonce). CSS für `.naws-cron-help` und `.naws-copy-btn` inkl. Hover/Focus-Regeln mit zwei Klassen.
- [ ] **Step 4:** Run `php tests/test-cron-help.php; php tests/test-import-notice.php; php tests/test-no-emoji.php; php tests/test-settings-merge.php` → Expected: 0 fehlgeschlagen
- [ ] **Step 5: Commit** `git commit -m "Explain WP-Cron and how to set up a server cron job; admin notice when the import halts or finishes"`

---

### Task 8: Neue Import-Seite

**Files:**
- Modify: `admin/views/import.php` (Import-Panel und Skript neu; Debug, DB prüfen, Tabelle zurücksetzen, Migration bleiben)
- Modify: `assets/css/admin.css`
- Test: `tests/test-import-js.php` (ersetzen)

**Interfaces:**
- Consumes: AJAX `naws_import_start|status|cancel|resume|estimate` und `status_for_ui()`-Form (Task 5); Partial `admin/views/partials/cron-help.php` (Task 7)
- Produces: im Skript `renderStatus( s )` (setzt Balken, Statuszeilen, Knöpfe; Ein- und Ausgaben nur über die Selektoren unten), Abfrage `naws_import_status` alle **10 s**, solange der Status laufend ist, sonst alle 60 s; Selektoren: `#naws-import-from`, `#naws-import-to`, `#naws-import-estimate`, `#naws-start-import`, `#naws-stop-import`, `#naws-resume-import`, `#naws-import-progress`, `#naws-progress-fill`, `#naws-progress-label`, `#naws-import-status-line`, `#naws-import-calls`, `#naws-import-stall`, `#naws-import-log`

- [ ] **Step 1: Failing test** — `tests/test-import-js.php` im selben Node-Harness-Muster neu: Szenarien mit gestellten `status_for_ui()`-Antworten:
  - `running`, `percent 62`, `module 'Wind'`, `from_date '2025-03-14'`, `next_in 120` → Balken 62 %, Statuszeile enthält „Wind“ und „2025-03-14“, Abbrechen sichtbar, Start versteckt
  - `stalled_for 1500` → `#naws-import-stall` sichtbar und Text enthält „25“ (Minuten)
  - `halted` → Fortsetzen sichtbar, Text aus `message`
  - `paused_rate` → Statuszeile enthält die Uhrzeit aus `eta`
  - `done` → Start sichtbar, Abfrage-Takt 60 s
  - Klick Start → `$.post` mit `action: 'naws_import_start'`, `from`, `to`; Antwort-Fehler → Meldung sichtbar, kein Polling-Wechsel
- [ ] **Step 2:** Run `php tests/test-import-js.php` → Expected: FAIL
- [ ] **Step 3: Seite umbauen.** Layout wie Spec 5.1 (Info-Kasten „So funktioniert der Import“ mit Vorab-Schätzung aus `naws_import_estimate` bei Datumsänderung; Satz zum freiwilligen Neuimport; Satz zu anderen Apps am selben Konto; Liste „Was importiert wird“ korrigiert auf alle Werte; Zeitzonen-Hinweis bei `tz_mismatch`; Hilfe-Partial unter dem Fortschritt, Hänge-Hinweis verlinkt darauf). Alle Texte dieser Bereiche per `esc_html_e()`/`wp_localize_script`-Strings übersetzbar (Strings für JS als JSON-Objekt `NAWS_IMPORT_I18N` per `wp_add_inline_script` vor dem Skript). Die alte Browser-Schleife (`runModules`, `runChunk`, `chunkFailed`, `halted`) entfällt.
- [ ] **Step 4:** Run `php tests/test-import-js.php; php tests/test-admin-js.php; php tests/test-no-emoji.php` → Expected: 0 fehlgeschlagen
- [ ] **Step 5: Commit** `git commit -m "Import page shows the background job: progress, pace, call count, stall hint, resume"`

---

### Task 9: readme, Changelog, Kataloge

**Files:**
- Modify: `readme.txt` (FAQ „The history import is slow or stops – why?“, „Do I need a server cron job?“; Changelog-Abschnitt `[Unreleased]` nicht in readme, nur in CHANGELOG)
- Modify: `CHANGELOG.md` (`[Unreleased]`: Hintergrund-Import, Tageswerte inkl. ganze Zahlen bei Feuchte/Wind-Mittel/CO₂, Nachtlauf holt Vortag nach, Aufrufzähler, Cron-Hilfe, freiwilliger Neuimport; den vorhandenen `import-fehler`-Eintrag darin aufgehen lassen)
- Modify: `languages/xtx-integration-for-netatmo.pot`, `docs/i18n/…` de/nb `.po`/`.mo` (Werkzeuge `makepot`/`merge_po`/`make_mo` wie in `docs/i18n/` beschrieben)
- Test: vorhandene `tests/test-readme-sections.php`, `tests/test-makepot-comments.php`, `tests/test-mo-files.php`

- [ ] **Step 1:** Texte schreiben; `.pot` neu erzeugen, `.po` mergen, deutsche Übersetzungen der neuen Strings eintragen (nb bleibt GlotPress), `.mo` bauen.
- [ ] **Step 2:** Run `php tests/test-readme-sections.php; php tests/test-makepot-comments.php; php tests/test-mo-files.php` → Expected: 0 fehlgeschlagen
- [ ] **Step 3:** Alle Tests: `for f in tests/test-*.php; do php "$f" >/dev/null || echo "FAIL $f"; done` → Expected: keine FAIL-Zeile; `vendor/bin/phpcs` auf die geänderten Dateien → keine neuen Fehler
- [ ] **Step 4: Commit** `git commit -m "Readme FAQ, changelog and catalogues for the background import"`

---

### Task 10: Auf dev einspielen und echt testen

**Files:** keine Code-Änderungen (Funde → Rücksprung in die betroffene Task)

- [ ] **Step 1:** Sicherung der geänderten Dateien auf dev (`wp-content/naws-backup-vor-import-drosselung-*`), dann Einspielen per Patch (Weg in `reference_live_deploy_patch.md`), PHP-Lint mit `/opt/alt/php85/usr/bin/php -l`.
- [ ] **Step 2:** Import 2024-03-28 bis gestern starten; Seite schließen; nach 30 min wieder öffnen → läuft, Zähler zeigt ≤ 20 Import-Aufrufe in der Stunde plus Abruf; Ende nach ≈ 1½ h mit `done` und Fertig-Hinweis.
- [ ] **Step 3:** Stichprobe: Tageszeilen nach dem Import gegen den Transient-Vergleich vom 07.12. (Spalten wie Spec-Tabelle).
- [ ] **Step 4:** Abbrechen mitten im Lauf → `cancelled`, Zeilen bleiben; künstlicher Fehler (Modul-ID per Filter/Option verfälscht) → drei Wiederholungen, `halted`, Admin-Hinweis auf allen Seiten → Fortsetzen nach Korrektur.
- [ ] **Step 5:** Hilfe auf Import, Einstellungen, Cron-Protokoll mit echter dev-Adresse; Kopierknöpfe; alle neuen Knöpfe hovern (Theme-Reset).
- [ ] **Step 6:** Drei Nächte: Nachtlauf-Zeilen der Tage mit dem bisherigen Weg vergleichen (für dieselben Tage einmalig Stundenwerte holen, ohne zu speichern); prüfen, ob der Vortag um 00:01 vollständig war oder erst durch das Zwei-Tage-Fenster in der Folgenacht stimmt. Ergebnis in `CHANGELOG.md`/Memory festhalten.
