# Einstellungsseite mit Reitern – Bauplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Auf der Einstellungsseite bleibt die API-Verbindung oben; die sieben Kacheln darunter werden Reiter (je Kachel einer), ein Formular, ein Speichern-Knopf.

**Architecture:** Server rendert Reiterleiste + Fenster (`data-pane`), aktiver Reiter aus `?tab=` (geprüft); `handle_save_settings()` leitet mit `&tab=` zurück. `admin.js` schaltet um, setzt das versteckte Feld und wertet den Hash aus. Ohne JS: alle Kacheln untereinander (Klasse `naws-settings-tabs-on` setzt erst das JS).

**Tech Stack:** PHP 8.0+, jQuery (admin.js), WordPress `nav-tab`, eigene Test-Skripte `php tests/test-*.php`.

**Spec:** `docs/superpowers/specs/2026-12-12-settings-tabs-design.md`

## Global Constraints

- API-Verbindung (beide Formulare oben, Z. ~134–186 in `admin/views/settings.php`) bleibt außerhalb der Reiter, unverändert.
- Reiter in dieser Reihenfolge, Titel = bestehende Kachelüberschriften: Language & station · Operation · Data Retention · Units · Weather Forecast · Weather icon · Rain radar.
- Ein `<form>` (`action=naws_save_settings`), ein `submit_button()` unter allen Reitern; keine Änderung an Feldnamen, Sanitizern, Speicherlogik.
- Ohne JavaScript sind alle Kacheln sichtbar, die Reiterleiste ist ausgeblendet.
- `#naws-radar-settings` (Anker am Regenradar-Fenster, bleibt) öffnet den Reiter Regenradar.
- Reiterknöpfe mit eigenen `:hover`/`:focus`-Regeln, zwei Klassen im Selektor (Franks Regel 10.09.).
- Neue Texte über gettext (`xtx-integration-for-netatmo`), de/nb übersetzt, `.pot/.po/.mo` mit den Werkzeugen aus `docs/i18n/catalog`.
- Muster wie die Darstellungsseite (`admin/views/appearance.php` ~137/182–189, `includes/class-naws-admin.php` ~877, `assets/js/admin.js` ~1095, `assets/css/admin.css` ~1101–1105).

## Review Focus

1. **Speichern im Widget-Formular der Darstellungsseite** (dieselbe Action `naws_save_settings`): ohne `naws_settings_tab` im POST kein `&tab=` anhängen, Redirect wie heute – Test in Task 1.
2. **Unbekannter `?tab=`-Wert** (`?tab=foo`, `?tab[]=x`): erster Reiter, keine Warnung – Test in Task 1.
3. **Hash zeigt auf einen Reiter, `?tab=` auf einen anderen**: Hash gewinnt (Link aus dem Hinweis) – Test in Task 2.
4. **Pflichtfeld/Validierung in verstecktem Reiter** (z. B. `type="number"` mit `min`): Browser blockt das Absenden, Fehler unsichtbar → beim `invalid`-Ereignis den Reiter des Feldes öffnen – Test in Task 2.
5. **Ohne JS**: kein Fenster versteckt (Server setzt nie `display:none`-Klassen ohne `naws-settings-tabs-on`) – Test in Task 1.

---

### Task 1: Reiter im PHP (Liste, Markup, Redirect)

**Files:**
- Modify: `includes/class-naws-admin.php` (neue statische Methoden; `handle_save_settings()` Redirect ~Z. 440–460)
- Modify: `admin/views/settings.php` (Z. ~193–603: Leiste, Fenster-Wrapper je Kachel, verstecktes Feld)
- Test: `tests/test-settings-tabs.php` (neu)

**Interfaces:**
- Produces:
  - `NAWS_Admin::settings_tabs(): array` → `[ 'station' => __( 'Language & station', … ), 'operation' => __( 'Operation', … ), 'retention' => __( 'Data Retention', … ), 'units' => __( 'Units', … ), 'forecast' => __( 'Weather Forecast', … ), 'icon' => __( 'Weather icon', … ), 'radar' => __( 'Rain radar', … ) ]` (gleiche Quelltexte wie die Kachelüberschriften → keine neuen Übersetzungen).
  - `NAWS_Admin::settings_tab( $id ): string` → `$id` wenn String und Schlüssel von `settings_tabs()`, sonst `'station'`.
  - Markup: `<nav class="nav-tab-wrapper naws-settings-tabs" aria-label="…Settings sections…">` mit `<button type="button" class="nav-tab naws-settings-tab[ nav-tab-active active]" data-tab="<id>" aria-pressed="true|false">`; je Kachel `<div class="naws-admin-panel naws-settings-pane[ active]" data-pane="<id>" id="naws-tab-<id>">`, Ausnahme Regenradar behält `id="naws-radar-settings"`; `<input type="hidden" name="naws_settings_tab" id="naws-settings-tab-field" value="<id>">`; Wrapper `<div class="naws-settings-tabbed">` um Leiste + Fenster.
  - Redirect nach Speichern: bestehende Ziel-URL + `&tab=<settings_tab(POST naws_settings_tab)>` nur wenn `naws_settings_tab` gepostet wurde.

- [ ] **Step 1: Failing tests** (`tests/test-settings-tabs.php`, Muster wie `tests/test-radar-admin.php`)
  - `array_keys( NAWS_Admin::settings_tabs() )` === `['station','operation','retention','units','forecast','icon','radar']`
  - `settings_tab('radar')` → `'radar'`; `settings_tab('foo')` → `'station'`; `settings_tab(['x'])` → `'station'`, ohne Warnung.
  - View-Quelltext: genau 7× `naws-settings-pane`, genau 1× `name="naws_settings_tab"`, `id="naws-radar-settings"` am Fenster mit `data-pane="radar"`, die API-Formulare stehen vor `naws-settings-tabbed`, `submit_button` steht nach dem letzten Fenster.
  - CSS-Quelltext (`assets/css/admin.css`): `.naws-settings-pane` wird nur unter `.naws-settings-tabs-on` versteckt (Regex: keine Regel `^\.naws-settings-pane\s*\{[^}]*display:\s*none`).
  - Redirect: Hilfsfunktion `NAWS_Admin::settings_redirect_url( string $base, array $post ): string` (neu, rein) – `$post` ohne Schlüssel → `$base` unverändert; mit `naws_settings_tab=radar` → `$base . '&tab=radar'`; mit `naws_settings_tab=foo` → `'&tab=station'`.
- [ ] **Step 2: Laufen lassen** → FAIL.
- [ ] **Step 3: Implementieren** (Methoden, `settings_redirect_url()` in `handle_save_settings()` verwenden, View umbauen; `?tab=` lesen wie `appearance.php` Z. 137 mit phpcs-Kommentar).
- [ ] **Step 4: Laufen lassen** → PASS; ganze Suite: `for t in tests/test-*.php; do php "$t" >/dev/null || echo FAIL $t; done` → keine Ausgabe; phpcs 0.
- [ ] **Step 5: Commit** `git commit -m "Settings: tabs below the API connection (markup, redirect)"`

### Task 2: Umschalten, Hash, CSS, Übersetzung

**Files:**
- Modify: `assets/js/admin.js` (neuer Block nach dem Darstellungs-Reiter-Block ~Z. 1095–1105)
- Modify: `assets/css/admin.css` (neue Regeln neben ~1101–1105; Anker-Regel `#naws-radar-settings { scroll-margin-top }` bleibt)
- Modify: `docs/i18n/…` (.pot/.po de+nb/.mo)
- Test: `tests/test-admin-js.php` (Strukturprüfungen ergänzen)

**Interfaces:**
- Consumes: Markup/Klassen aus Task 1.
- Produces: JS setzt beim Laden `naws-settings-tabs-on` auf `.naws-settings-tabbed`; Klick auf `.naws-settings-tab` → Klassen `active nav-tab-active`/`aria-pressed`, Fenster `.active`, Feld `#naws-settings-tab-field`; beim Laden Hash `#naws-radar-settings` → `radar`, `#naws-tab-<id>` → `<id>` (gewinnt über Server-Reiter), danach zum Fenster scrollen; `invalid`-Ereignis (capture) in einem versteckten Fenster öffnet dessen Reiter.

- [ ] **Step 1: Failing tests** in `tests/test-admin-js.php`: admin.js enthält `naws-settings-tabs-on`, `.naws-settings-tab`, `naws-settings-tab-field`, `naws-radar-settings`, `'invalid'` mit `addEventListener(… , true)`; `node --check` bleibt grün (wie bestehend). admin.css enthält `.naws-settings-tabs .nav-tab:hover` und `:focus` (je zwei Klassen) und `.naws-settings-tabs-on .naws-settings-pane{display:none}` / `.active{display:block}`, Leiste ohne JS versteckt (`.naws-settings-tabbed:not(.naws-settings-tabs-on) .naws-settings-tabs{display:none}`).
- [ ] **Step 2: Laufen lassen** → FAIL.
- [ ] **Step 3: Implementieren**; Hover-/Fokusfarben wie `.naws-appearance-tabs .nav-tab:focus` (#2271b1), keine `--naws-primary`. `.pot` neu, merge de/nb, neuen String „Settings sections“ übersetzen (de „Bereiche der Einstellungen“, nb „Innstillingsdeler“), `.mo` bauen; `tests/test-mo-files.php` grün.
- [ ] **Step 4: Laufen lassen** → PASS; ganze Suite + phpcs 0.
- [ ] **Step 5: Commit** `git commit -m "Settings: tab switching, deep link to the radar tab"`
