# Reihenfolge der Tagesverläufe – Bauplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Die 24-h-Diagramme von `[naws_live]` lassen sich auf der Seite Live-Dashboard in einer eigenen Liste sortieren; die Liste zeigt nur eingeschaltete Verläufe.

**Architecture:** Eine Definitionsliste `NAWS_Helpers::live_chart_defs()` (Muster `live_card_defs()`), gespeichert in `naws_live_chart_order` über den vorhandenen AJAX-Speicherweg; `templates/live.php` sortiert seine `$chart_configs` mit `NAWS_Helpers::apply_order()`. Die Einstellungsseite bekommt eine dritte sortierbare Liste mit derselben Bedienung wie „Card Order“.

**Tech Stack:** PHP, Inline-JS der Live-Einstellungen, CSS, Tests `php tests/test-*.php`.

**Spec:** `docs/superpowers/specs/2026-12-12-live-chart-order-design.md`

## Global Constraints

- Ids der Verläufe = die `key`-Werte aus `templates/live.php` (`Temperature`, `Humidity`, `Temperature_indoor`, `Pressure`, `CO2`, `Noise`, `WindStrength`, `GustStrength`, `Rain`, je Innenmodul `Temperature_<slug>`, `Humidity_<slug>`, `CO2_<slug>`) – dieselben Werte wie `naws_live_hidden_charts`.
- Standardreihenfolge = heutige Reihenfolge in `templates/live.php` (ohne gespeicherte Reihenfolge ändert sich nichts).
- Option `naws_live_chart_order`, gespeichert mit `NAWS_Helpers::sanitize_order()` wie `live_card_order`; in Export und Import der Anzeige-Einstellungen.
- Liste zeigt nur, was das Dashboard zeichnet: Modul eingeschaltet, Kachel-Parameter sichtbar, Verlauf eingeschaltet; Ausgeblendete bleiben als `hidden`-Zeile im Formular (Platz bleibt). Umschalten oben aktualisiert die Liste ohne Neuladen.
- Neue Verläufe ans Ende (Verhalten von `apply_order()`).
- Kurven-Symbol bekommt sichtbare Beschriftung „Trend“ und gettext-Tooltip („Hide 24h trend“ / „Show 24h trend“); keine festen deutschen Texte mehr.
- Bedienung/Optik exakt wie die Liste „Card Order“ (Griff `naws_ls_grip()`, Tastatur-Pfeile, `naws-ls-sortrow`).
- Anordnung (Frank 12.12.): erste Zeile `.naws-ls-sortcols` mit „Card Order“ (links) und „Chart Order“ (rechts); darunter „Year Comparison — Charts“ in eigener Zeile über die volle Breite. Unter 1000 px alles untereinander (bestehende Media-Query).
- Neue Texte gettext, de/nb.

## Review Focus

1. **Gespeicherte Reihenfolge enthält Ids, die es nicht mehr gibt** (Modul entfernt/umbenannt): Diagramme erscheinen trotzdem alle – Test in Task 1 (`apply_order` mit fremden Ids).
2. **Verlauf ausgeschaltet, Kachel an** und **Kachel aus, Verlauf an**: in beiden Fällen keine Zeile sichtbar – Test in Task 2 (PHP-Regel), JS-Regel gleich formuliert.
3. **Modul ausgeschaltet**: alle seine Verläufe verschwinden aus der Liste – Test in Task 2.
4. **Speichern ohne die neue Liste im POST** (z. B. ältere geöffnete Seite): Option bleibt unverändert – Test in Task 1 (Feld fehlt → kein Update; strukturell über die Feldliste).
5. **Import einer alten Exportdatei ohne `naws_live_chart_order`**: kein Fehler, Option bleibt – Test in Task 1 (Schlüssel in der Import-Liste, `isset`-geschützt wie die anderen).

---

### Task 1: Definitionsliste, Sortierung im Dashboard, Speichern, Export

**Files:**
- Modify: `includes/class-naws-helpers.php` (neue `live_chart_defs()` neben `live_card_defs()` Z. ~326)
- Modify: `templates/live.php` (nach dem Filter Z. ~91–96: `$chart_configs` nach `naws_live_chart_order` sortieren)
- Modify: `includes/class-naws-ajax.php` (Feldliste Z. ~313–316 um `'live_chart_order' => 'naws_live_chart_order'`)
- Modify: `includes/class-naws-export.php` (Import-Liste Z. ~429–436, `get_display_settings()` Z. ~600–608)
- Test: `tests/test-live-chart-order.php` (neu)

**Interfaces:**
- Produces: `NAWS_Helpers::live_chart_defs(): array` → `[ [ 'id', 'label', 'module', 'group' ], … ]` in gespeicherter Reihenfolge, nur für vorhandene Module (Außen `NAModule1`, Basis `NAMain`, Wind `NAModule2`, Regen `NAModule3`, Innen `NAModule4_<slug>`; `module` = Wert der Modulschalter wie in `live_card_defs()`), Label ohne HTML-Entities.
  `NAWS_Helpers::live_chart_order( array $keys ): array` → `$keys` umsortiert nach `naws_live_chart_order` (dünne Hülle um `apply_order()`), von `templates/live.php` benutzt.

- [ ] **Step 1: Failing tests** (`tests/test-live-chart-order.php`, mit WP-Stubs wie andere Helfer-Tests, z. B. `get_option` aus einem Array):
  - `live_chart_order( ['Temperature','Humidity','Pressure'] )` ohne Option → unverändert
  - mit Option `['Pressure','Temperature']` → `['Pressure','Temperature','Humidity']`
  - mit Option `['Gone_x','Humidity']` → `['Humidity','Temperature','Pressure']` (fremde Id ignoriert, Rest in Standardfolge)
  - Quelltext `templates/live.php` ruft `NAWS_Helpers::live_chart_order(` nach dem Filter auf
  - Quelltext `class-naws-ajax.php` enthält `'live_chart_order' => 'naws_live_chart_order'`
  - Quelltext `class-naws-export.php` enthält `naws_live_chart_order` genau 2× (Import-Liste und `get_display_settings`)
  - `live_chart_defs()`-Ids für die Stub-Station (Außen+Basis+Wind+Regen+1 Innenmodul `gast`) in Standardfolge: `Temperature, Humidity, Temperature_indoor, Pressure, CO2, Noise, WindStrength, GustStrength, Rain, Temperature_gast, Humidity_gast, CO2_gast` – exakt die Reihenfolge, in der `templates/live.php` sie heute baut (vor Step 3 dort nachlesen und den Test daran ausrichten).
- [ ] **Step 2: Laufen lassen** → FAIL.
- [ ] **Step 3: Implementieren.**
- [ ] **Step 4: Laufen lassen** → PASS; Suite `for t in tests/test-*.php; do php "$t" >/dev/null || echo FAIL $t; done` leer; phpcs 0 auf den geänderten Dateien.
- [ ] **Step 5: Commit** `Live dashboard: chart order option`

### Task 2: Liste auf der Seite Live-Dashboard, Beschriftung, Übersetzung

**Files:**
- Modify: `admin/views/live-settings.php` (Listen umordnen: „Card Order“ + neue Liste in `.naws-ls-sortcols`, „Year Comparison“ danach volle Breite; Kurven-Symbol Z. ~235–241; Skript: Sync-Funktion + `nawsCollectOrder('live_chart_order')` beim Speichern)
- Modify: `assets/css/admin.css` (Beschriftung am Symbol; Abstand der Jahresvergleichs-Zeile)
- Modify: `docs/i18n/catalog/*`, `languages/*`
- Test: `tests/test-live-chart-order.php`

**Interfaces:**
- Consumes: `live_chart_defs()` aus Task 1.
- Produces: `<div class="naws-ls-history-charts naws-ls-sortable" data-order-field="live_chart_order">` mit Zeilen `<div class="naws-ls-sortrow" data-key data-module draggable="true" [hidden]>`, leerer Hinweis `.naws-ls-charts-empty`; JS-Funktion `nawsSyncVerlaufListe()` (aufgerufen beim Laden und nach jedem Kachel-, Modul- und Verlaufschalter); statische Hilfe `NAWS_Helpers::live_chart_row_hidden( string $id, string $module, array $hidden_params, array $hidden_modules, array $hidden_charts ): bool`.

- [ ] **Step 1: Failing tests**:
  - `live_chart_row_hidden( 'Pressure', 'NAMain', [], [], [] )` → false; mit `hidden_charts=['Pressure']` → true; mit `hidden_params=['Pressure']` → true; mit `hidden_modules=['NAMain']` → true
  - View: genau 1× `data-order-field="live_chart_order"`; Zeilen über `live_chart_defs()`; benutzt `live_chart_row_hidden(`; Skript enthält `nawsCollectOrder('live_chart_order')` und `nawsSyncVerlaufListe`
  - View: kein `title="24h-Verlauf` mehr; Kurven-Symbol trägt sichtbares `naws-ls-chart-label` mit gettext „Trend“
  - View: Reihenfolge im Quelltext: `data-order-field="live_card_order"` vor `data-order-field="live_chart_order"` vor `data-order-field="history_chart_order"`; die ersten beiden in derselben `naws-ls-sortcols`, `history_chart_order` außerhalb davon
- [ ] **Step 2: Laufen lassen** → FAIL.
- [ ] **Step 3: Implementieren**; JS-Regel = PHP-Regel (Verlauf aus ODER Parameter aus ODER Modul aus → `hidden`); Überschrift „Live Dashboard — Chart Order“ und Hinweistext („Sets the order of the 24h charts in the <code>[naws_live]</code> widget. Only charts that are switched on appear here; switch them on and off above, with the modules.“); Übersetzungen: „Live Dashboard — Chart Order“ → „Live-Dashboard — Reihenfolge der Verläufe“ / „Live-dashbord — rekkefølge for grafer“, „Trend“ → „Verlauf“ / „Graf“, „Hide 24h trend“ → „24-h-Verlauf ausblenden“ / „Skjul 24-timers graf“, „Show 24h trend“ → „24-h-Verlauf einblenden“ / „Vis 24-timers graf“, Hinweistext und Leer-Hinweis („No chart is switched on.“ → „Kein Verlauf eingeschaltet.“ / „Ingen graf er slått på.“) sinngemäß; make_mo; `tests/test-mo-files.php` grün.
- [ ] **Step 4: Laufen lassen** → PASS; Suite + phpcs 0.
- [ ] **Step 5: Commit** `Live settings: sortable chart list, labelled trend switch`
