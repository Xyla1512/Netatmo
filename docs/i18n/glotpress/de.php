<?php
/**
 * Deutsche Uebersetzung der Plugin-Seite (Stable Readme), ohne Changelog.
 *
 * ERZEUGT von pull_de.php aus readme-de.po (GlotPress-Export). Nicht von
 * Hand nummerieren: Schluessel ist die laufende Nummer der Nicht-Changelog-
 * Eintraege im Export, so wie dump.php sie zaehlt und build.php sie liest.
 * Aendert sich die Reihenfolge im Export, aendern sich die Nummern hier.
 *
 * Locale de_DE (Standard) = Duzen. Die formelle Variante ist ein eigenes
 * Locale (de_DE_formal) und ein eigener Uebersetzungssatz.
 *
 * Die Beispieladresse bleibt "yoursite.com": GlotPress prueft, ob die Links
 * in Original und Uebersetzung uebereinstimmen, und warnt sonst.
 *
 * Stand: 2026-12-23 — 145 Eintraege, alle uebersetzt.
 */
return [

// ── Short description ─────────────────────────────────────────────────────
1 => 'Verbindet sich mit der Netatmo-API, speichert alle Sensordaten lokal und zeigt Live-Dashboards, animierte Diagramme, Verlauf und Vorhersagen.',

// ── Plugin name ───────────────────────────────────────────────────────────
2 => 'XTX Integration for Netatmo',

// ── Found in faq paragraph ────────────────────────────────────────────────
3 => 'Ja. Mit der Export/Import-Funktion lädst du Wetterdaten, Modul-Konfigurationen und Einstellungen als JSON herunter. Ideal für den Umzug auf eine neue WordPress-Installation. Client ID und Client Secret von Netatmo sind nicht in der Datei enthalten; gib sie auf der neuen Website neu ein.',
18 => 'Er ist für jede Website mit diesem Plugin empfohlen, nicht nur für den Import. WordPress hat keine eigene Uhr: Geplante Aufgaben (Messwerte abrufen, Tagesabschluss, Historien-Import) laufen nur, wenn jemand die Website aufruft, deshalb bekommt eine wenig besuchte Website Lücken. Ein Cronjob beim Hoster ruft WordPress alle paar Minuten auf. Netatmo → Einstellungen, das Cron-Log und die Seite Historien Import haben je einen Hilfekasten „Cronjob beim Hoster einrichten“ mit dem genauen Befehl und der Adresse deiner Website zum Kopieren und einer Statuszeile, die zeigt, ob ein echter Cronjob läuft.',
19 => 'Mit Absicht. Ab März 2027 erlaubt Netatmo 100 Abfragen pro Stunde und Nutzer, gemeinsam für alle Apps und Websites, die dasselbe Netatmo-Konto nutzen, und der Import zählt mit. Er holt deshalb etwa alle 3 Minuten ein Stück (ein Stück umfasst bis zu 1024 Tage, beim Windmesser 40 Tage), wartet, solange diese Website in der letzten Stunde schon viele Abfragen gemacht hat, und pausiert eine Stunde, wenn Netatmo zu viele Abfragen meldet. Scheitert ein Stück immer wieder, hält der Import nach drei neuen Versuchen (3, 10 und 30 Minuten später) an, nennt Modul und Datum und zeigt einen Hinweis im Adminbereich; bereits gespeicherte Tage bleiben erhalten, und „Import fortsetzen“ macht dort weiter. Wartet der Import lange ohne Fortschritt, läuft WP-Cron nicht – siehe die nächste Frage.',
20 => 'Ja. Wähle unter Netatmo → Historien Import einen Zeitraum und starte den Import. Er läuft im Hintergrund über die Netatmo-getmeasure-API und speichert einen Wert pro Tag; die Seite zeigt den Fortschritt und vor dem Start eine Schätzung der Dauer. Du kannst die Seite schließen, während er läuft.',
43 => 'Öffne XTX Netatmo → Benachrichtigungen und drücke „Testmail senden". Meldet die Seite, dass die Mail nicht gesendet werden konnte, verschickt dein Server gar keine Mails: ein SMTP-Plugin oder dein Hoster behebt das, nicht das Plugin. Kommt die Testmail an, aber keine Benachrichtigung, prüfe, ob Generalschalter und Regel eingeschaltet sind, und sieh ins Protokoll auf derselben Seite. Benachrichtigungen gehen nur bei einem Zustandswechsel raus; eine Batterie, die schon vor dem Einschalten der Regel schwach war, wird beim nächsten Abruf gemeldet, danach nicht mehr.',
53 => 'Ja. Jeder Endpunkt ist nur lesend, ratenbegrenzt und verlangt einen API-Schlüssel, den du im Backend erzeugst. Der Schlüssel wird ausschließlich im Header X-NAWS-Key angenommen — nie als Query-Parameter, damit er nicht in Zugriffsprotokollen, im Referer-Header, im Browserverlauf oder in einem Proxy dazwischen landet.',
57 => 'Open-Meteo (weltweit, Standard) und Yr.no / MET Norway (auf Nordeuropa optimiert). Beide sind kostenlos und brauchen keinen API-Schlüssel.',
58 => 'Ja. Die Darstellungsseite bietet über 130 einstellbare Farben mit Live-Vorschau, 4 Symbolsätze, Farben je Sensor, Diagramm-Themes und Paletten für den Jahresvergleich.',
59 => 'Alle sensiblen Daten (OAuth-Token, Client-ID, Client-Secret, API-Schlüssel) werden vor dem Speichern in der Datenbank mit AES-256-GCM verschlüsselt.',
60 => 'Netatmo-Sensoren senden alle 5 Minuten. Das Abrufintervall des Plugins ist einstellbar (5–1440 Minuten). Der Nachtmodus reduziert die Abfragen zwischen 23:00 und 06:00 Uhr.',
61 => 'Öffne <a href="https://dev.netatmo.com">dev.netatmo.com</a>, melde dich mit deinem Netatmo-Konto an, erstelle eine neue Anwendung und kopiere Client-ID und Client-Secret.',

// ── Found in description list item ────────────────────────────────────────
4 => '<strong>Übermittelte Daten:</strong> Die Kachelnummern des Kartenausschnitts um deine Station, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website. Einmal je Kartenausschnitt abgerufen und auf deinem Server aufbewahrt.',
5 => '<strong>Übermittelte Daten:</strong> Die Kachelnummern des Kartenausschnitts um deine Station und die Uhrzeit jedes Bildes, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website. Keine Besucherdaten: Die Bilder holt dein Server, ausgeliefert werden sie von deiner Website.',
6 => '<strong>Übermittelte Daten:</strong> Der Kartenausschnitt um deine Station (als Begrenzungsrechteck) und die Uhrzeit jedes Bildes, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website. Keine Besucherdaten: Die Bilder holt dein Server, ausgeliefert werden sie von deiner Website.',
7 => '<strong>Zweck:</strong> Radarbilder (gemessen und zwei Stunden Vorschau) für das Regenradar <code>[naws_radar]</code>, wenn die Station in Deutschland steht: der Rückfall, wenn Bright Sky nicht liefert, oder die Quelle, wenn „nur DWD-Kartenserver“ gewählt ist',
8 => '<strong>Bedingungen und Datenschutz:</strong> Bright Sky veröffentlicht keine eigenen Nutzungsbedingungen und keine Datenschutzerklärung; laut Bright Sky gelten für alle über die API abgerufenen Daten die Nutzungsbedingungen des DWD: <a href="https://www.dwd.de/EN/service/legal_notice/legal_notice.html">https://www.dwd.de/EN/service/legal_notice/legal_notice.html</a>, <a href="https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html">https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html</a>. Über den Dienst: <a href="https://brightsky.dev/">https://brightsky.dev/</a>, Quellcode <a href="https://github.com/jdemaeyer/brightsky/">https://github.com/jdemaeyer/brightsky/</a>',
9 => '<strong>Wann:</strong> Nur wenn „Regenradar erlauben“ eingeschaltet und die Radarquelle Automatisch oder Bright Sky ist, nachdem eine Seite das Radar gezeigt hat, höchstens alle 15 Minuten',
10 => '<strong>Übermittelte Daten:</strong> Die Mitte des Kartenausschnitts um deine Station (Breiten- und Längengrad auf 0,01 Grad gerundet), der Radius in Metern und das Zeitfenster der Bilder, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website. Keine Besucherdaten: Die Daten holt dein Server, er malt daraus die Bilder, ausgeliefert werden sie von deiner Website.',
11 => '<strong>Zweck:</strong> Radardaten des Deutschen Wetterdienstes (gemessen und zwei Stunden Vorschau) für das Regenradar <code>[naws_radar]</code>, wenn die Station in Deutschland steht. Bright Sky ist ein kostenloser Open-Source-Dienst, der die offenen Daten des DWD weitergibt.',
12 => '<strong>Hinweis:</strong> Kostenlose API, kein API-Schlüssel nötig. Die Nutzungsbedingungen von MET Norway verlangen, dass sich jeder Client zu erkennen gibt; Anfragen an diesen Dienst tragen deshalb einen User-Agent mit dem Namen des Plugins, seiner Version und deiner Seitenadresse — über diese Adresse würde MET Norway dich erreichen, bevor ein auffälliger Client eingeschränkt wird. Denselben Header schickt das Plugin an die anderen hier genannten Wetter-, Radar- und Kartendienste; bei jedem steht er unter „Übermittelte Daten“.',
13 => '<strong>Übermittelte Daten:</strong> Breiten- und Längengrad deiner Wetterstation, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website (von den Nutzungsbedingungen von MET Norway verlangt)',
14 => '<strong>Übermittelte Daten:</strong> Im Standortmodus „manuell“ der Ortsname oder die Postleitzahl, die in den Plugin-Einstellungen eingetragen sind. Im Modus „automatisch“ Breiten- und Längengrad deiner Wetterstation, auf zwei Nachkommastellen gerundet, um den Namen des nächstgelegenen Ortes nachzuschlagen. In beiden Modi außerdem ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website.',
15 => '<strong>Übermittelte Daten:</strong> Breiten- und Längengrad deiner Wetterstation, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website',
16 => '<code>[naws_radar]</code> – Animiertes Regenradar um die Station: in Deutschland Daten des Deutschen Wetterdienstes, geholt über Bright Sky (die letzte Stunde und zwei Stunden Vorschau; der DWD-Kartenserver als Rückfall), anderswo von RainViewer, auf einer grauen OpenStreetMap-Karte. Die Bilder holt dein Server, ausgeliefert werden sie von deiner Website (<code>width</code>, <code>height</code>, <code>km</code>, <code>source</code>; die voreingestellte Quelle kommt aus der Radar-Einstellung). Muss unter Einstellungen → Regenradar eingeschaltet werden.',
23 => '<code>[naws_heatmap]</code> – Ein Jahr Außen-Tagesdurchschnittstemperatur oder mit <code>type="rain"</code> der tägliche Niederschlag als Kalenderraster, eine Kachel pro Tag, mit Jahreswahl (<code>type</code>, <code>year</code>, <code>title</code>, <code>legend</code>)',
26 => '<code>[naws_compare]</code> – Zwei Tagesreihen beliebiger Module in einem Diagramm über Monate und Jahre, etwa Luftfeuchte innen gegen außen; eine zweite Einheit bekommt ihre eigene Achse. Ein Baukasten auf der Shortcode-Seite schreibt den Kurzbefehl (<code>a</code>, <code>b</code>, <code>from</code>, <code>to</code>, <code>months</code>, <code>title</code>, <code>height</code>)',
27 => '<code>[naws_month_review]</code> – Ein Monatsrückblick: Temperatur, Regen und Böen neben demselben Monat der Vorjahre, mit einem Kopfsatz für das, was auffällt; Besucher blättern ohne Neuladen durch die Monate (<code>month</code>, <code>years</code>, <code>title</code>)',
28 => '<strong>Nichts von fremden Servern im Browser der Besucher</strong> – Diagramme, Symbole, Radarbilder, Kartenkacheln und Schriften kommen alle von deiner eigenen Website',
29 => '<strong>Astronomie</strong> – Sonnenauf- und -untergang, Mondphase mit Beleuchtungsgrad, nächster Vollmond und Supermond (berechnet nach Meeus), nächste Mondfinsternis',
30 => '<strong>Vollständige Netatmo-Integration</strong> – OAuth2-Anmeldung, automatischer Abgleich, alle Modultypen unterstützt (Basis, Außen, Wind, Regen, Innen), mit eigenem Anzeigenamen für jedes Modul',
31 => '<strong>Bedingungen und Datenschutz:</strong> <a href="https://operations.osmfoundation.org/policies/tiles/">https://operations.osmfoundation.org/policies/tiles/</a>, <a href="https://osmfoundation.org/wiki/Privacy_Policy">https://osmfoundation.org/wiki/Privacy_Policy</a>',
32 => '<strong>Wann:</strong> Nur wenn „Regenradar erlauben“ eingeschaltet ist, beim ersten Mal, wenn eine Seite ein Radar mit diesem Kartenausschnitt zeigt',
33 => '<strong>Zweck:</strong> Die Hintergrundkarte des Regenradars <code>[naws_radar]</code>',
34 => '<strong>Bedingungen und Datenschutz:</strong> <a href="https://www.rainviewer.com/terms.html">https://www.rainviewer.com/terms.html</a>, <a href="https://www.rainviewer.com/privacy.html">https://www.rainviewer.com/privacy.html</a>',
35 => '<strong>Zweck:</strong> Radarbilder für das Regenradar <code>[naws_radar]</code> außerhalb Deutschlands',
36 => '<strong>Bedingungen und Datenschutz:</strong> <a href="https://www.dwd.de/EN/service/copyright/copyright_node.html">https://www.dwd.de/EN/service/copyright/copyright_node.html</a>, <a href="https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html">https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html</a>',
37 => '<strong>Wann:</strong> Nur wenn „Regenradar erlauben“ eingeschaltet ist, nachdem eine Seite das Radar gezeigt hat, höchstens alle 15 Minuten',
41 => '<code>[naws_sparkline_tiles]</code> – Die Sparkline-Karten nebeneinander in einem Raster, das von selbst umbricht: ab Werk Temperatur, Luftfeuchte, Luftdruck, Wind, Regen und CO2 (<code>params</code>, <code>hours</code>)',
42 => '<code>[naws_sparkline]</code> – Eine Kurve so groß wie ein Wort: die Rohmessungen der letzten Stunden oder eine Spalte der Tagesübersicht, Regen als Balken, das Band zwischen Tagestief und Tageshoch, Uhrzeit und Wert beim Überfahren; auch als Karte oder Monatsblock (<code>param</code>, <code>hours</code>, <code>days</code>, <code>module</code>, <code>width</code>, <code>height</code>, <code>show</code>, <code>type</code>, <code>band</code>, <code>layout</code>, <code>title</code>)',
45 => '<strong>E-Mail-Benachrichtigungen</strong> – Batterie, Funk und WLAN, Station offline, gescheiterte Abrufe, Frost, Hitze, Böen, Regen, Regenbeginn, CO₂; Schwellen je Regel, eine Mail je Zustandswechsel und eine Entwarnung, wenn der Zustand endet, dazu ein Generalschalter',
46 => '<code>[naws_windrose]</code> – Woher der Wind kommt und wie kräftig, als Rose mit 16 oder 8 Richtungen, nach Beaufort-Klassen gestapelt, mit Zeitraum-Umschaltung (<code>period</code>, <code>from</code>, <code>to</code>, <code>measure</code>, <code>sectors</code>, <code>show</code>, <code>switcher</code>, <code>size</code>, <code>title</code>)',
47 => '<code>[naws_weather_widget]</code> – Kompaktes Vorhersage-Widget für eine Seitenleiste (<code>days</code> 3 oder 5, <code>width</code> 250–500, <code>scheme</code> light, dark oder transparent, <code>sparklines</code> 0 oder 1)',
48 => '<code>[naws_sunpath]</code> – Die Sonne auf ihrem Bogen über der Station, mit Aufgang, Kulmination, Untergang und Tageslänge (<code>title</code>)',
49 => '<code>[naws_on_this_day]</code> – Dieser Kalendertag in jedem früheren Jahr, die Tagesrekorde markiert (<code>date</code>, <code>title</code>)',
50 => '<code>[naws_records]</code> – Fünfzehn Rekorde aus der Tagesübersicht mit ihren Daten, als Kacheln oder Tabelle (<code>year</code>, <code>records</code>, <code>layout</code>, <code>title</code>)',
51 => '<strong>20 Shortcodes</strong> – Dashboard, aktuelle Werte, Infoleiste, Einzelwert, berechneter Wert, Sparkline, Sparkline-Kacheln, Verlaufsdiagramme, Heatmap, Rekorde, dieser Tag in früheren Jahren, Monatsrückblick, Modulvergleich, Sonnenbahn, Windrose, Vorhersage, Regenradar, Tabelle, Widget, Wettersymbol',
52 => '<code>[naws_table]</code> – Messwerte als Tabelle über einen Zeitraum, gruppiert nach Stunde, Tag, Woche, Monat oder Jahr (<code>module_id</code>, <code>parameters</code>, <code>period</code>, <code>limit</code>, <code>group_by</code>, <code>title</code>)',
54 => '<code>[naws_weather_icon]</code> – Nur das animierte Symbol für den aktuellen Wetterzustand (<code>size</code>); gibt nichts aus, wenn der Zustand unbekannt ist',
55 => '<code>[naws_calc]</code> – Einzelner berechneter Wert (Taupunkt, gefühlte Temperatur, Sonnenaufgang, Mondphase, …); vollständige Liste auf der Shortcode-Seite im Backend',
56 => '<code>[naws_current]</code> – Aktuelle Messwerte eines oder aller Module als Kacheln oder Liste (<code>module_id</code>, <code>parameters</code>, <code>layout</code>, <code>title</code>)',
82 => '<strong>Verwendet für:</strong> Formatierung der Zeitachse in den Diagrammen. Dies ist der gebündelte Build, der date-fns enthält (ebenfalls MIT).',
83 => '<strong>Quellcode und Build-Werkzeuge:</strong> <a href="https://github.com/chartjs/chartjs-adapter-date-fns">https://github.com/chartjs/chartjs-adapter-date-fns</a> — mitgeliefert ist genau die Fassung <a href="https://github.com/chartjs/chartjs-adapter-date-fns/releases/tag/v3.0.0">v3.0.0</a>',
84 => '<strong>Datei:</strong> <code>assets/vendor/chartjs-adapter-date-fns.bundle.min.js</code>',
85 => '<strong>Verwendet für:</strong> Alle Diagramme — die 24-Stunden-Verläufe auf dem Live-Dashboard und die Jahresvergleiche im Verlauf',
86 => '<strong>Quellcode und Build-Werkzeuge:</strong> <a href="https://github.com/chartjs/Chart.js">https://github.com/chartjs/Chart.js</a> — mitgeliefert ist genau die Fassung <a href="https://github.com/chartjs/Chart.js/releases/tag/v4.5.1">v4.5.1</a>',
87 => '<strong>Website:</strong> <a href="https://www.chartjs.org">https://www.chartjs.org</a>',
88 => '<strong>Lizenz:</strong> MIT',
89 => '<strong>Datei:</strong> <code>assets/vendor/chart.umd.min.js</code>',
90 => '<strong>Nutzungsbedingungen:</strong> <a href="https://developer.yr.no/doc/TermsOfService/">https://developer.yr.no/doc/TermsOfService/</a>',
91 => '<strong>Datenschutzerklärung:</strong> <a href="https://www.met.no/en/About-us/privacy">https://www.met.no/en/About-us/privacy</a>',
92 => '<strong>Wann:</strong> Wenn der Vorhersage-Shortcode angezeigt wird und Yr.no als Anbieter ausgewählt ist (3 Stunden zwischengespeichert)',
93 => '<strong>Zweck:</strong> Wettervorhersagedaten abrufen (optionaler Anbieter, in den Einstellungen wählbar)',
94 => '<strong>Dokumentation:</strong> <a href="https://open-meteo.com/en/docs/geocoding-api">https://open-meteo.com/en/docs/geocoding-api</a>',
95 => '<strong>Wann:</strong> Im manuellen Modus immer dann, wenn kein zwischengespeichertes Ergebnis vorliegt (7 Tage zwischengespeichert). Im automatischen Modus genau einmal — der ermittelte Name wird in den Plugin-Einstellungen gespeichert und nie wieder nachgeschlagen.',
96 => '<strong>Zweck:</strong> Einen Ort in Koordinaten übersetzen und Koordinaten in einen Ortsnamen für die Überschrift der Vorhersage',
97 => '<strong>Hinweis:</strong> Open-Meteo ist eine kostenlose, quelloffene Wetter-API. Weder API-Schlüssel noch Registrierung sind nötig.',
98 => '<strong>Bedingungen und Datenschutz:</strong> <a href="https://open-meteo.com/en/terms">https://open-meteo.com/en/terms</a>',
99 => '<strong>Wann:</strong> Wenn der Vorhersage-Shortcode angezeigt wird (3 Stunden zwischengespeichert)',
100 => '<strong>Zweck:</strong> Wettervorhersagedaten anhand der Stationskoordinaten abrufen (Standardanbieter)',
101 => '<strong>Datenschutzerklärung:</strong> <a href="https://legals.netatmo.com/?goto=privacy">https://legals.netatmo.com/?goto=privacy</a>',
102 => '<strong>Nutzungsbedingungen:</strong> <a href="https://dev.netatmo.com/legal">https://dev.netatmo.com/legal</a>',
103 => '<strong>Wann:</strong> Bei der ersten Anmeldung, bei jedem automatischen Abgleich, bei jeder Token-Erneuerung und während ein historischer Import läuft',
104 => '<strong>Übermittelte Daten:</strong> Client-ID und Client-Secret der von dir erstellten Netatmo-Anwendung, im Austausch gegen ein Access-Token; danach mit jeder Anfrage das Access- oder Refresh-Token sowie die Stations- und Modul-IDs, deren Messwerte angefragt werden',
105 => '<strong>Zweck:</strong> Authentifizierung über OAuth2, Abruf von Sensormesswerten und Stationsdaten',
106 => '<code>[naws_forecast]</code> – Mehrtägige Wettervorhersage',
107 => '<code>[naws_history]</code> – Jahresvergleichsdiagramme (unterstützt den Parameter <code>year</code>)',
108 => '<code>[naws_value]</code> – Einzelner Sensorwert im Fließtext',
109 => '<code>[naws_infobar]</code> – Astronomieleiste mit Sonnenaufgang, Mondphase und gefühlter Temperatur',
110 => '<code>[naws_live]</code> – Live-Sensorkacheln mit 24-Stunden-Verläufen und Windrose',
111 => '<strong>NAModule4</strong> – Zusätzliches Innenmodul (Temperatur, Luftfeuchte, CO2)',
112 => '<strong>NAModule3</strong> – Regenmesser (stündlich, täglich, rollende 24 Stunden)',
113 => '<strong>NAModule2</strong> – Wind (Geschwindigkeit, Richtung, Böen)',
114 => '<strong>NAModule1</strong> – Außenmodul (Temperatur, Luftfeuchte)',
115 => '<strong>NAMain</strong> – Basisstation (Temperatur, Luftfeuchte, CO2, Lärm, Luftdruck)',
116 => '<strong>4 Symbolsätze</strong> – Emoji, Outline, Filled und Minimal, mit Farbsteuerung je Sensor',
117 => '<strong>Über 130 einstellbare Farben</strong> – Vollständige Anpassung der Darstellung mit Live-Vorschau',
118 => '<strong>Mobile First und responsiv</strong> – Alle Ansichten für Smartphone, Tablet und Desktop optimiert',
119 => '<strong>Export / Import</strong> – Vollständige Sicherung und Wiederherstellung von Wetterdaten, Modulen und Einstellungen',
120 => '<strong>Mehrsprachig</strong> – Vollständige Oberfläche auf Deutsch, Englisch und Norwegisch',
121 => '<strong>Einstellbare Einheiten</strong> – C/F, mm/Zoll, mbar/inHg/mmHg, km/h/m/s/mph/kn',
122 => '<strong>Verschlüsselte Speicherung</strong> – Alle Zugangsdaten (OAuth-Token, Client-Secret, API-Schlüssel) liegen AES-256-GCM-verschlüsselt in der Datenbank',
123 => '<strong>REST-API</strong> – Nur lesende JSON-API mit Schlüssel-Authentifizierung und Ratenbegrenzung für externe Werkzeuge (Google Charts, Grafana usw.)',
124 => '<strong>Wettervorhersage</strong> – 5-Tage-Vorhersage anhand der Stationskoordinaten über Open-Meteo oder Yr.no',
125 => '<strong>Verlaufsdiagramme</strong> – Jahresvergleich für Temperatur, Luftdruck und Niederschlag mit interaktiver Legende',
126 => '<strong>Abgeleitete Wetterdaten</strong> – Gefühlte Temperatur, Hitzeindex, Taupunkt, Windchill',
127 => '<strong>Live-Dashboard</strong> – Sensorkacheln in Echtzeit mit animierten Zählern, 24-Stunden-Verläufen, Luftdrucktendenz, Windkompass und CO2-Luftqualitätsstufen',

// ── Found in description header ───────────────────────────────────────────
17 => 'Bright Sky (api.brightsky.dev)',
38 => 'OpenStreetMap-Kacheln (tile.openstreetmap.org)',
39 => 'RainViewer (api.rainviewer.com, tilecache.rainviewer.com)',
40 => 'Deutscher Wetterdienst (maps.dwd.de)',
128 => 'chartjs-adapter-date-fns 3.0.0',
129 => 'Chart.js 4.5.1',
130 => 'Bibliotheken von Drittanbietern',
131 => 'Yr.no / MET Norway API (api.met.no)',
132 => 'Open-Meteo Geocoding API (geocoding-api.open-meteo.com)',
133 => 'Open-Meteo API (api.open-meteo.com)',
134 => 'Netatmo API (api.netatmo.com)',
135 => 'Datenschutz &amp; externe Dienste',
136 => 'Shortcodes',
137 => 'Unterstützte Module',
138 => 'Wichtigste Funktionen',

// ── Found in faq header ───────────────────────────────────────────────────
21 => 'Brauche ich einen Cronjob beim Hoster?',
22 => 'Der Historien-Import ist langsam oder hält an – warum?',
44 => 'Ich bekomme keine Benachrichtigungs-Mails',
62 => 'Welche Vorhersage-Anbieter werden unterstützt?',
63 => 'Kann ich meine Wetterdaten sichern?',
64 => 'Kann ich das Aussehen anpassen?',
65 => 'Sind meine Netatmo-Zugangsdaten sicher?',
66 => 'Ist die REST-API sicher?',
67 => 'Kann ich historische Daten importieren?',
68 => 'Wie oft werden die Daten aktualisiert?',
69 => 'Wie bekomme ich Netatmo-API-Zugangsdaten?',

// ── Found in description paragraph ────────────────────────────────────────
24 => 'Nur dein Server spricht mit den folgenden Diensten, ohne Daten der Besucher:',
25 => '<strong>Dieses Plugin fügt deiner Datenschutzerklärung auf Besucherseite nichts hinzu.</strong> Alles, was deine Besucher sehen – Diagramme, Symbole, Regenradarbilder, Kartenkacheln, Schriften und Skripte –, kommt von deiner eigenen Website. Das Plugin lädt nichts von fremden Servern in den Browser der Besucher: Kein Wetterdienst, Kartenserver, Schriftenanbieter oder CDN erfährt, wer deine Wetterseiten ansieht. Die Symbole sind eigene Zeichnungen des Plugins statt Emojis, also muss WordPress auch dafür keine Emoji-Bilder nachladen.',
78 => 'Weiterer Fremdcode ist nicht enthalten. Keine Bibliothek wird von einem CDN geladen; alles kommt von deiner eigenen Installation. Bibliotheken, die WordPress selbst mitbringt, werden von WordPress bezogen und nicht mitgeliefert.',
79 => 'Diesem Plugin liegen zwei JavaScript-Bibliotheken bei, beide unter der MIT-Lizenz, die GPL-kompatibel ist. Sie werden als minifizierte Distributions-Builds ausgeliefert; der unminifizierte Quellcode und die Build-Werkzeuge sind jeweils über die Links unten erreichbar.',
80 => 'Dieses Plugin erhebt und übermittelt keine personenbezogenen Daten (Namen, E-Mail-Adressen, IP-Adressen). Alle Sensordaten liegen ausschließlich in deiner lokalen WordPress-Datenbank.',
81 => '<strong>XTX Integration for Netatmo</strong> verbindet deine Netatmo-Hardware mit WordPress. Es liest alle Sensordaten über die offizielle Netatmo-API, speichert die Messwerte in deiner lokalen Datenbank und zeigt sie in ansehnlichen Live-Dashboards, animierten Diagrammen und Wettervorhersagen.',

// ── Found in installation list item ───────────────────────────────────────
70 => 'Die Daten werden ab jetzt automatisch abgeglichen – füge Shortcodes in eine beliebige Seite ein',
71 => 'Klicke auf „Mit Netatmo verbinden“ und erteile die Berechtigung',
72 => 'Trage in deiner Netatmo-Anwendung als Redirect-URI ein: <code>https://yoursite.com/wp-admin/admin.php?page=naws-settings</code>',
73 => 'Trage Client-ID und Client-Secret ein',
74 => 'Erstelle unter <a href="https://dev.netatmo.com">dev.netatmo.com</a> eine Netatmo-Entwickleranwendung',
75 => 'Gehe zu <strong>XTX Netatmo &gt; Einstellungen</strong>',
76 => 'Aktiviere das Plugin im WordPress-Adminbereich unter &gt; Plugins',
77 => 'Lade den Ordner <code>xtx-integration-for-netatmo</code> nach <code>/wp-content/plugins/</code> hoch',

// ── Screenshot description ────────────────────────────────────────────────
139 => 'Export-/Import-Seite für Sicherungen',
140 => 'Darstellungsseite mit Live-Vorschau der Farben',
141 => 'Wettervorhersage-Widget',
142 => 'REST-API-Dokumentation im Adminbereich',
143 => 'Admin-Einstellungsseite mit Status der Netatmo-Verbindung',
144 => 'Jahresvergleichsdiagramme für Temperatur und Niederschlag',
145 => 'Live-Dashboard mit Sensorkacheln und 24-Stunden-Verläufen',

];
