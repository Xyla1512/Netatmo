# Shortcode-Seite als Akkordeon – Bauplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Die 20 Shortcode-Karten und die zwei großen Blöcke der Shortcode-Referenz werden zuklappbar (`<details>`); zugeklappt bleiben Name, Beschreibung und Beispiel mit Kopierknopf sichtbar.

**Architecture:** Reines Markup-Umbauen in `admin/views/shortcodes.php` auf `<details class="naws-sc-card naws-sc-fold">` mit `<summary>`; CSS für Pfeil, Zwei-Zeilen-Kürzung und Hover/Fokus; ein kleiner JS-Block für „Alle öffnen / Alle schließen“.

**Tech Stack:** PHP-Views, CSS, jQuery-freies JS in `assets/js/admin.js`, Test-Skripte `php tests/test-*.php`.

**Spec:** `docs/superpowers/specs/2026-12-12-shortcodes-accordion-design.md`

## Global Constraints

- Natives `<details>`/`<summary>`, alles startet zugeklappt (kein `open`-Attribut im Markup).
- Zugeklappt sichtbar: Name (`<code>[naws_…]</code>`), Beschreibung (zwei Zeilen, `line-clamp`), Beispiel mit Kopierknopf.
- Kopierknopf liegt NICHT im `<summary>`; er steht direkt unter dem Kopf und ist immer sichtbar.
- `[naws_value]` und „Computed values“: Abschnittsüberschrift und Einleitung bleiben sichtbar; alles danach (Attributkarte, große Tabelle, SPI-Hinweis) liegt in einem `<details>` mit Kopf „Attributes and values“.
- `[naws_compare]`-Baukasten funktioniert aufgeklappt unverändert (Klassen `naws-cmp-*`, `#naws-cmp-catalogue` bleiben).
- „Available Modules“ bleibt offen (kein `<details>`). Gruppenüberschriften bleiben.
- Oben ein Knopf „Expand all“ / „Collapse all“ (`.naws-sc-toggle-all`), ohne JS versteckt.
- Eigene `:hover`/`:focus`-Regeln mit zwei Klassen; Farben nicht aus `--naws-primary`.
- Neue Texte gettext, de/nb übersetzt (`docs/i18n/catalog`-Werkzeuge).
- Offen-Zustand wird nicht gespeichert.

## Review Focus

1. **Kopierknopf außerhalb des Kopfes**: Klick kopiert, klappt nicht auf/zu – im Test: kein `naws-copy-btn` innerhalb eines `<summary>…</summary>`.
2. **Compare-Baukasten** startet zugeklappt: seine Auswahlfelder werden erst beim Öffnen sichtbar; `admin.js` findet `.naws-cmp-builder` weiterhin (Klasse an der Hülle) – im Test.
3. **Seite ohne JS**: alles aufklappbar, nur „Alle öffnen“ fehlt – CSS-Test (`.naws-sc-toggle-all` nur mit JS-Klasse sichtbar).
4. **Theme-Reset**: `summary`-Marker/Hover durch Theme – eigene Regeln mit zwei Klassen, Standardmarker aus (`list-style:none`, `::-webkit-details-marker{display:none}`) – CSS-Test.
5. **Druck/Suche im Browser (Strg+F)**: Chrome öffnet `<details>` bei Treffern selbst; nichts zu bauen, nur nicht mit `hidden`/`display:none` auf dem Inhalt arbeiten – im Test: kein `display:none` auf `.naws-sc-fold-body`.

---

### Task 1: Karten zuklappbar (Markup + CSS)

**Files:**
- Modify: `admin/views/shortcodes.php` (alle 20 `naws-sc-card`, Blöcke `[naws_value]` Z. ~54–131 und „Computed values“ Z. ~133–195)
- Modify: `assets/css/admin.css` (bei `.naws-sc-card` Z. ~970)
- Test: `tests/test-shortcodes-accordion.php` (neu)

**Interfaces:**
- Produces: je Karte
  `<div class="naws-sc-card naws-sc-item[ naws-cmp-builder]"><details class="naws-sc-fold"><summary class="naws-sc-fold-head"><span class="naws-sc-fold-title"><code>[naws_x]</code>[ – Zusatz]</span><span class="naws-sc-fold-desc">Beschreibung</span></summary><div class="naws-sc-fold-body">Tabelle, weitere Beispiele</div></details><div class="naws-copy-wrap">Beispiel + Kopierknopf</div></div>`
  (Inhalt eines zugeklappten `<details>` ist unsichtbar, deshalb steht der Kopierblock hinter `</details>` in der Hülle: zugeklappt direkt unter dem Kopf, aufgeklappt unter dem Körper.)
  Compare: Baukasten-Felder und sein eigener Code-/Kopierteil in den Körper; Klasse `naws-cmp-builder` an der Hülle; der Kopierblock der Karte entfällt dort, falls sie keinen festen hat.
  Abschnitte `[naws_value]`/„Computed values“: Überschrift + `naws-section-intro` bleiben, danach `<details class="naws-sc-fold naws-sc-fold-section"><summary class="naws-sc-fold-head">Attributes and values</summary><div class="naws-sc-fold-body">…Rest des Abschnitts…</div></details>`.
  Seiten-Wrapper `<div class="wrap naws-admin-wrap naws-sc-page">`.

- [ ] **Step 1: Failing test** `tests/test-shortcodes-accordion.php` (liest View und CSS):
  - `naws-sc-item` genau 20×; `<details class="naws-sc-fold"` genau 20×; `naws-sc-fold-section` genau 2×; `<details` = `</details>` = 22
  - kein `<details` mit `open` (`/<details[^>]*\sopen[\s>=]/`)
  - kein `naws-copy-btn` innerhalb `<summary …>…</summary>` (`/<summary[^>]*>(?:(?!<\/summary>).)*naws-copy-btn/s`)
  - `naws-cmp-builder` und `id="naws-cmp-catalogue"` je genau 1×
  - Abschnitt „Available Modules“ (ab seiner Überschrift bis Dateiende) ohne `<details`
  - `naws-sc-page` genau 1×
  - CSS: `.naws-sc-fold-head` mit `list-style:none`; `::-webkit-details-marker` mit `display:none`; Pfeildrehung unter `.naws-sc-fold[open]`; `-webkit-line-clamp` nur unter `.naws-sc-fold:not([open])`; `.naws-sc-fold .naws-sc-fold-head:hover` und `:focus-visible`; keine Regel mit `.naws-sc-fold-body` und `display:none`.
- [ ] **Step 2: Laufen lassen** → FAIL.
- [ ] **Step 3: Implementieren** (Markup wie oben, alle 20 Karten + 2 Abschnitte; Pfeil als `::after` am Kopf, rechts; Kopf als Flex-Zeile; bestehende Kartenoptik `.naws-sc-card` bleibt).
- [ ] **Step 4: Laufen lassen** → PASS; Suite `for t in tests/test-*.php; do php "$t" >/dev/null || echo FAIL $t; done` leer; phpcs 0.
- [ ] **Step 5: Commit** `Shortcodes page: collapsible cards`

### Task 2: „Alle öffnen / Alle schließen“, Übersetzung

**Files:**
- Modify: `admin/views/shortcodes.php` (Knopf unter `<h1>`), `assets/js/admin.js`, `assets/css/admin.css`, `docs/i18n/catalog/*`, `languages/*`
- Test: `tests/test-admin-js.php`, `tests/test-shortcodes-accordion.php`

**Interfaces:**
- Consumes: `.naws-sc-fold`, Wrapper `.naws-sc-page` aus Task 1.
- Produces: `<button type="button" class="button naws-sc-toggle-all" data-open="Expand all" data-close="Collapse all">Expand all</button>`; JS setzt `naws-sc-js` auf `.naws-sc-page`, Klick öffnet alle (wenn mindestens eine zu) bzw. schließt alle und tauscht die Beschriftung; `toggle`-Ereignis der Details aktualisiert die Beschriftung.

- [ ] **Step 1: Failing tests**: admin.js enthält `naws-sc-toggle-all`, `naws-sc-js`, `'toggle'`; CSS `.naws-sc-page:not(.naws-sc-js) .naws-sc-toggle-all{display:none}` und Hover/Fokus `.naws-sc-page .naws-sc-toggle-all:hover|:focus`; View enthält genau 1× `naws-sc-toggle-all` mit `data-open`/`data-close` aus `esc_attr_e`/`esc_attr__`.
- [ ] **Step 2: Laufen lassen** → FAIL.
- [ ] **Step 3: Implementieren**; makepot, merge de/nb, neue Strings übersetzen: „Expand all“ → „Alle öffnen“ / „Utvid alle“, „Collapse all“ → „Alle schließen“ / „Skjul alle“, „Attributes and values“ → „Attribute und Werte“ / „Attributter og verdier“; make_mo; `tests/test-mo-files.php` grün.
- [ ] **Step 4: Laufen lassen** → PASS; Suite + phpcs 0.
- [ ] **Step 5: Commit** `Shortcodes page: expand/collapse all`
