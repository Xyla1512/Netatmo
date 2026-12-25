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
 * Stand: 2026-12-25 — 147 Eintraege, alle uebersetzt.
 */
return [

// ── Short description ─────────────────────────────────────────────────────
1 => 'Kostenloses Netatmo-WordPress-Plugin: zeigt deine Wetterstation als Live-Dashboard mit Diagrammen und 5-Tage-Vorhersage, in deiner eigenen Datenbank.',

// ── Plugin name ───────────────────────────────────────────────────────────
2 => 'XTX Integration for Netatmo',

// ── Found in description paragraph ────────────────────────────────────────
3 => 'XTX Integration for Netatmo ist ein unabhängiges Projekt. Es stammt nicht von Netatmo, ist nicht mit Netatmo verbunden und wird nicht von Netatmo unterstützt.',
4 => 'So läuft es an einer echten Station: <a href="https://netatmo.frank-neumann.de/en/live-demo/">Live-Demo</a>. Einrichtung, Funktionsübersicht und häufige Fragen: <a href="https://netatmo.frank-neumann.de/en/">netatmo.frank-neumann.de</a>.',
5 => '<strong>XTX Integration for Netatmo</strong> ist ein kostenloses Open-Source-Plugin, das Netatmo in WordPress einbindet. Es bringt die Daten deiner eigenen Netatmo-Wetterstation auf deine Website: Live-Dashboard, Verlaufsdiagramme, Rekorde und eine 5-Tage-Vorhersage. Die Messwerte liegen in deiner eigenen Datenbank, und im Browser deiner Besucher lädt das Plugin nichts von fremden Servern.',
27 => 'Nur dein Server spricht mit den folgenden Diensten, ohne Daten der Besucher:',
28 => '<strong>Dieses Plugin fügt deiner Datenschutzerklärung auf Besucherseite nichts hinzu.</strong> Alles, was deine Besucher sehen – Diagramme, Symbole, Regenradarbilder, Kartenkacheln, Schriften und Skripte –, kommt von deiner eigenen Website. Das Plugin lädt nichts von fremden Servern in den Browser der Besucher: Kein Wetterdienst, Kartenserver, Schriftenanbieter oder CDN erfährt, wer deine Wetterseiten ansieht. Die Symbole sind eigene Zeichnungen des Plugins statt Emojis, also muss WordPress auch dafür keine Emoji-Bilder nachladen.',
81 => 'Weiterer Fremdcode ist nicht enthalten. Keine Bibliothek wird von einem CDN geladen; alles kommt von deiner eigenen Installation. Bibliotheken, die WordPress selbst mitbringt, werden von WordPress bezogen und nicht mitgeliefert.',
82 => 'Diesem Plugin liegen zwei JavaScript-Bibliotheken bei, beide unter der MIT-Lizenz, die GPL-kompatibel ist. Sie werden als minifizierte Distributions-Builds ausgeliefert; der unminifizierte Quellcode und die Build-Werkzeuge sind jeweils über die Links unten erreichbar.',
83 => 'Dieses Plugin erhebt und übermittelt keine personenbezogenen Daten (Namen, E-Mail-Adressen, IP-Adressen). Alle Sensordaten liegen ausschließlich in deiner lokalen WordPress-Datenbank.',

// ── Found in faq paragraph ────────────────────────────────────────────────
6 => 'Ja. Mit der Export/Import-Funktion lädst du Wetterdaten, Modul-Konfigurationen und Einstellungen als JSON herunter. Ideal für den Umzug auf eine neue WordPress-Installation. Client ID und Client Secret von Netatmo sind nicht in der Datei enthalten; gib sie auf der neuen Website neu ein.',
21 => 'Er ist für jede Website mit diesem Plugin empfohlen, nicht nur für den Import. WordPress hat keine eigene Uhr: Geplante Aufgaben (Messwerte abrufen, Tagesabschluss, Historien-Import) laufen nur, wenn jemand die Website aufruft, deshalb bekommt eine wenig besuchte Website Lücken. Ein Cronjob beim Hoster ruft WordPress alle paar Minuten auf. Netatmo → Einstellungen, das Cron-Log und die Seite Historien Import haben je einen Hilfekasten „Cronjob beim Hoster einrichten“ mit dem genauen Befehl und der Adresse deiner Website zum Kopieren und einer Statuszeile, die zeigt, ob ein echter Cronjob läuft.',
22 => 'Mit Absicht. Ab März 2027 erlaubt Netatmo 100 Abfragen pro Stunde und Nutzer, gemeinsam für alle Apps und Websites, die dasselbe Netatmo-Konto nutzen, und der Import zählt mit. Er holt deshalb etwa alle 3 Minuten ein Stück (ein Stück umfasst bis zu 1024 Tage, beim Windmesser 40 Tage), wartet, solange diese Website in der letzten Stunde schon viele Abfragen gemacht hat, und pausiert eine Stunde, wenn Netatmo zu viele Abfragen meldet. Scheitert ein Stück immer wieder, hält der Import nach drei neuen Versuchen (3, 10 und 30 Minuten später) an, nennt Modul und Datum und zeigt einen Hinweis im Adminbereich; bereits gespeicherte Tage bleiben erhalten, und „Import fortsetzen“ macht dort weiter. Wartet der Import lange ohne Fortschritt, läuft WP-Cron nicht – siehe die nächste Frage.',
23 => 'Ja. Wähle unter Netatmo → Historien Import einen Zeitraum und starte den Import. Er läuft im Hintergrund über die Netatmo-getmeasure-API und speichert einen Wert pro Tag; die Seite zeigt den Fortschritt und vor dem Start eine Schätzung der Dauer. Du kannst die Seite schließen, während er läuft.',
46 => 'Öffne XTX Netatmo → Benachrichtigungen und drücke „Testmail senden". Meldet die Seite, dass die Mail nicht gesendet werden konnte, verschickt dein Server gar keine Mails: ein SMTP-Plugin oder dein Hoster behebt das, nicht das Plugin. Kommt die Testmail an, aber keine Benachrichtigung, prüfe, ob Generalschalter und Regel eingeschaltet sind, und sieh ins Protokoll auf derselben Seite. Benachrichtigungen gehen nur bei einem Zustandswechsel raus; eine Batterie, die schon vor dem Einschalten der Regel schwach war, wird beim nächsten Abruf gemeldet, danach nicht mehr.',
56 => 'Ja. Jeder Endpunkt ist nur lesend, ratenbegrenzt und verlangt einen API-Schlüssel, den du im Backend erzeugst. Der Schlüssel wird ausschließlich im Header X-NAWS-Key angenommen — nie als Query-Parameter, damit er nicht in Zugriffsprotokollen, im Referer-Header, im Browserverlauf oder in einem Proxy dazwischen landet.',
60 => 'Open-Meteo (weltweit, Standard) und Yr.no / MET Norway (auf Nordeuropa optimiert). Beide sind kostenlos und brauchen keinen API-Schlüssel.',
61 => 'Ja. Die Darstellungsseite bietet über 130 einstellbare Farben mit Live-Vorschau, 4 Symbolsätze, Farben je Sensor, Diagramm-Themes und Paletten für den Jahresvergleich.',
62 => 'Alle sensiblen Daten (OAuth-Token, Client-ID, Client-Secret, API-Schlüssel) werden vor dem Speichern in der Datenbank mit AES-256-GCM verschlüsselt.',
63 => 'Netatmo-Sensoren senden alle 5 Minuten. Das Abrufintervall des Plugins ist einstellbar (5–1440 Minuten). Der Nachtmodus reduziert die Abfragen zwischen 23:00 und 06:00 Uhr.',
64 => 'Öffne <a href="https://dev.netatmo.com">dev.netatmo.com</a>, melde dich mit deinem Netatmo-Konto an, erstelle eine neue Anwendung und kopiere Client-ID und Client-Secret.',

// ── Found in description list item ────────────────────────────────────────
7 => '<strong>Übermittelte Daten:</strong> Die Kachelnummern des Kartenausschnitts um deine Station, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website. Einmal je Kartenausschnitt abgerufen und auf deinem Server aufbewahrt.',
8 => '<strong>Übermittelte Daten:</strong> Die Kachelnummern des Kartenausschnitts um deine Station und die Uhrzeit jedes Bildes, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website. Keine Besucherdaten: Die Bilder holt dein Server, ausgeliefert werden sie von deiner Website.',
9 => '<strong>Übermittelte Daten:</strong> Der Kartenausschnitt um deine Station (als Begrenzungsrechteck) und die Uhrzeit jedes Bildes, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website. Keine Besucherdaten: Die Bilder holt dein Server, ausgeliefert werden sie von deiner Website.',
10 => '<strong>Zweck:</strong> Radarbilder (gemessen und zwei Stunden Vorschau) für das Regenradar <code>[naws_radar]</code>, wenn die Station in Deutschland steht: der Rückfall, wenn Bright Sky nicht liefert, oder die Quelle, wenn „nur DWD-Kartenserver“ gewählt ist',
11 => '<strong>Bedingungen und Datenschutz:</strong> Bright Sky veröffentlicht keine eigenen Nutzungsbedingungen und keine Datenschutzerklärung; laut Bright Sky gelten für alle über die API abgerufenen Daten die Nutzungsbedingungen des DWD: <a href="https://www.dwd.de/EN/service/legal_notice/legal_notice.html">https://www.dwd.de/EN/service/legal_notice/legal_notice.html</a>, <a href="https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html">https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html</a>. Über den Dienst: <a href="https://brightsky.dev/">https://brightsky.dev/</a>, Quellcode <a href="https://github.com/jdemaeyer/brightsky/">https://github.com/jdemaeyer/brightsky/</a>',
12 => '<strong>Wann:</strong> Nur wenn „Regenradar erlauben“ eingeschaltet und die Radarquelle Automatisch oder Bright Sky ist, nachdem eine Seite das Radar gezeigt hat, höchstens alle 15 Minuten',
13 => '<strong>Übermittelte Daten:</strong> Die Mitte des Kartenausschnitts um deine Station (Breiten- und Längengrad auf 0,01 Grad gerundet), der Radius in Metern und das Zeitfenster der Bilder, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website. Keine Besucherdaten: Die Daten holt dein Server, er malt daraus die Bilder, ausgeliefert werden sie von deiner Website.',
14 => '<strong>Zweck:</strong> Radardaten des Deutschen Wetterdienstes (gemessen und zwei Stunden Vorschau) für das Regenradar <code>[naws_radar]</code>, wenn die Station in Deutschland steht. Bright Sky ist ein kostenloser Open-Source-Dienst, der die offenen Daten des DWD weitergibt.',
15 => '<strong>Hinweis:</strong> Kostenlose API, kein API-Schlüssel nötig. Die Nutzungsbedingungen von MET Norway verlangen, dass sich jeder Client zu erkennen gibt; Anfragen an diesen Dienst tragen deshalb einen User-Agent mit dem Namen des Plugins, seiner Version und deiner Seitenadresse — über diese Adresse würde MET Norway dich erreichen, bevor ein auffälliger Client eingeschränkt wird. Denselben Header schickt das Plugin an die anderen hier genannten Wetter-, Radar- und Kartendienste; bei jedem steht er unter „Übermittelte Daten“.',
16 => '<strong>Übermittelte Daten:</strong> Breiten- und Längengrad deiner Wetterstation, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website (von den Nutzungsbedingungen von MET Norway verlangt)',
17 => '<strong>Übermittelte Daten:</strong> Im Standortmodus „manuell“ der Ortsname oder die Postleitzahl, die in den Plugin-Einstellungen eingetragen sind. Im Modus „automatisch“ Breiten- und Längengrad deiner Wetterstation, auf zwei Nachkommastellen gerundet, um den Namen des nächstgelegenen Ortes nachzuschlagen. In beiden Modi außerdem ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website.',
18 => '<strong>Übermittelte Daten:</strong> Breiten- und Längengrad deiner Wetterstation, dazu ein User-Agent-Header mit Name und Version des Plugins und der Adresse deiner Website',
19 => '<code>[naws_radar]</code> – Animiertes Regenradar um die Station: in Deutschland Daten des Deutschen Wetterdienstes, geholt über Bright Sky (die letzte Stunde und zwei Stunden Vorschau; der DWD-Kartenserver als Rückfall), anderswo von RainViewer, auf einer grauen OpenStreetMap-Karte. Die Bilder holt dein Server, ausgeliefert werden sie von deiner Website (<code>width</code>, <code>height</code>, <code>km</code>, <code>source</code>; die voreingestellte Quelle kommt aus der Radar-Einstellung). Muss unter Einstellungen → Regenradar eingeschaltet werden.',
26 => '<code>[naws_heatmap]</code> – Ein Jahr Außen-Tagesdurchschnittstemperatur oder mit <code>type="rain"</code> der tägliche Niederschlag als Kalenderraster, eine Kachel pro Tag, mit Jahreswahl (<code>type</code>, <code>year</code>, <code>title</code>, <code>legend</code>)',
29 => '<code>[naws_compare]</code> – Zwei Tagesreihen beliebiger Module in einem Diagramm über Monate und Jahre, etwa Luftfeuchte innen gegen außen; eine zweite Einheit bekommt ihre eigene Achse. Ein Baukasten auf der Shortcode-Seite schreibt den Kurzbefehl (<code>a</code>, <code>b</code>, <code>from</code>, <code>to</code>, <code>months</code>, <code>title</code>, <code>height</code>)',
30 => '<code>[naws_month_review]</code> – Ein Monatsrückblick: Temperatur, Regen und Böen neben demselben Monat der Vorjahre, mit einem Kopfsatz für das, was auffällt; Besucher blättern ohne Neuladen durch die Monate (<code>month</code>, <code>years</code>, <code>title</code>)',
31 => '<strong>Nichts von fremden Servern im Browser der Besucher</strong> – Diagramme, Symbole, Radarbilder, Kartenkacheln und Schriften kommen alle von deiner eigenen Website',
32 => '<strong>Astronomie</strong> – Sonnenauf- und -untergang, Mondphase mit Beleuchtungsgrad, nächster Vollmond und Supermond (berechnet nach Meeus), nächste Mondfinsternis',
33 => '<strong>Vollständige Netatmo-Integration</strong> – OAuth2-Anmeldung, automatischer Abgleich, alle Modultypen unterstützt (Basis, Außen, Wind, Regen, Innen), mit eigenem Anzeigenamen für jedes Modul',
34 => '<strong>Bedingungen und Datenschutz:</strong> <a href="https://operations.osmfoundation.org/policies/tiles/">https://operations.osmfoundation.org/policies/tiles/</a>, <a href="https://osmfoundation.org/wiki/Privacy_Policy">https://osmfoundation.org/wiki/Privacy_Policy</a>',
35 => '<strong>Wann:</strong> Nur wenn „Regenradar erlauben“ eingeschaltet ist, beim ersten Mal, wenn eine Seite ein Radar mit diesem Kartenausschnitt zeigt',
36 => '<strong>Zweck:</strong> Die Hintergrundkarte des Regenradars <code>[naws_radar]</code>',
37 => '<strong>Bedingungen und Datenschutz:</strong> <a href="https://www.rainviewer.com/terms.html">https://www.rainviewer.com/terms.html</a>, <a href="https://www.rainviewer.com/privacy.html">https://www.rainviewer.com/privacy.html</a>',
38 => '<strong>Zweck:</strong> Radarbilder für das Regenradar <code>[naws_radar]</code> außerhalb Deutschlands',
39 => '<strong>Bedingungen und Datenschutz:</strong> <a href="https://www.dwd.de/EN/service/copyright/copyright_node.html">https://www.dwd.de/EN/service/copyright/copyright_node.html</a>, <a href="https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html">https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html</a>',
40 => '<strong>Wann:</strong> Nur wenn „Regenradar erlauben“ eingeschaltet ist, nachdem eine Seite das Radar gezeigt hat, höchstens alle 15 Minuten',
44 => '<code>[naws_sparkline_tiles]</code> – Die Sparkline-Karten nebeneinander in einem Raster, das von selbst umbricht: ab Werk Temperatur, Luftfeuchte, Luftdruck, Wind, Regen und CO2 (<code>params</code>, <code>hours</code>)',
45 => '<code>[naws_sparkline]</code> – Eine Kurve so groß wie ein Wort: die Rohmessungen der letzten Stunden oder eine Spalte der Tagesübersicht, Regen als Balken, das Band zwischen Tagestief und Tageshoch, Uhrzeit und Wert beim Überfahren; auch als Karte oder Monatsblock (<code>param</code>, <code>hours</code>, <code>days</code>, <code>module</code>, <code>width</code>, <code>height</code>, <code>show</code>, <code>type</code>, <code>band</code>, <code>layout</code>, <code>title</code>)',
48 => '<strong>E-Mail-Benachrichtigungen</strong> – Batterie, Funk und WLAN, Station offline, gescheiterte Abrufe, Frost, Hitze, Böen, Regen, Regenbeginn, CO₂; Schwellen je Regel, eine Mail je Zustandswechsel und eine Entwarnung, wenn der Zustand endet, dazu ein Generalschalter',
49 => '<code>[naws_windrose]</code> – Woher der Wind kommt und wie kräftig, als Rose mit 16 oder 8 Richtungen, nach Beaufort-Klassen gestapelt, mit Zeitraum-Umschaltung (<code>period</code>, <code>from</code>, <code>to</code>, <code>measure</code>, <code>sectors</code>, <code>show</code>, <code>switcher</code>, <code>size</code>, <code>title</code>)',
50 => '<code>[naws_weather_widget]</code> – Kompaktes Vorhersage-Widget für eine Seitenleiste (<code>days</code> 3 oder 5, <code>width</code> 250–500, <code>scheme</code> light, dark oder transparent, <code>sparklines</code> 0 oder 1)',
51 => '<code>[naws_sunpath]</code> – Die Sonne auf ihrem Bogen über der Station, mit Aufgang, Kulmination, Untergang und Tageslänge (<code>title</code>)',
52 => '<code>[naws_on_this_day]</code> – Dieser Kalendertag in jedem früheren Jahr, die Tagesrekorde markiert (<code>date</code>, <code>title</code>)',
53 => '<code>[naws_records]</code> – Fünfzehn Rekorde aus der Tagesübersicht mit ihren Daten, als Kacheln oder Tabelle (<code>year</code>, <code>records</code>, <code>layout</code>, <code>title</code>)',
54 => '<strong>20 Shortcodes</strong> – Dashboard, aktuelle Werte, Infoleiste, Einzelwert, berechneter Wert, Sparkline, Sparkline-Kacheln, Verlaufsdiagramme, Heatmap, Rekorde, dieser Tag in früheren Jahren, Monatsrückblick, Modulvergleich, Sonnenbahn, Windrose, Vorhersage, Regenradar, Tabelle, Widget, Wettersymbol',
55 => '<code>[naws_table]</code> – Messwerte als Tabelle über einen Zeitraum, gruppiert nach Stunde, Tag, Woche, Monat oder Jahr (<code>module_id</code>, <code>parameters</code>, <code>period</code>, <code>limit</code>, <code>group_by</code>, <code>title</code>)',
57 => '<code>[naws_weather_icon]</code> – Nur das animierte Symbol für den aktuellen Wetterzustand (<code>size</code>); gibt nichts aus, wenn der Zustand unbekannt ist',
58 => '<code>[naws_calc]</code> – Einzelner berechneter Wert (Taupunkt, gefühlte Temperatur, Sonnenaufgang, Mondphase, …); vollständige Liste auf der Shortcode-Seite im Backend',
59 => '<code>[naws_current]</code> – Aktuelle Messwerte eines oder aller Module als Kacheln oder Liste (<code>module_id</code>, <code>parameters</code>, <code>layout</code>, <code>title</code>)',
84 => '<strong>Verwendet für:</strong> Formatierung der Zeitachse in den Diagrammen. Dies ist der gebündelte Build, der date-fns enthält (ebenfalls MIT).',
85 => '<strong>Quellcode und Build-Werkzeuge:</strong> <a href="https://github.com/chartjs/chartjs-adapter-date-fns">https://github.com/chartjs/chartjs-adapter-date-fns</a> — mitgeliefert ist genau die Fassung <a href="https://github.com/chartjs/chartjs-adapter-date-fns/releases/tag/v3.0.0">v3.0.0</a>',
86 => '<strong>Datei:</strong> <code>assets/vendor/chartjs-adapter-date-fns.bundle.min.js</code>',
87 => '<strong>Verwendet für:</strong> Alle Diagramme — die 24-Stunden-Verläufe auf dem Live-Dashboard und die Jahresvergleiche im Verlauf',
88 => '<strong>Quellcode und Build-Werkzeuge:</strong> <a href="https://github.com/chartjs/Chart.js">https://github.com/chartjs/Chart.js</a> — mitgeliefert ist genau die Fassung <a href="https://github.com/chartjs/Chart.js/releases/tag/v4.5.1">v4.5.1</a>',
89 => '<strong>Website:</strong> <a href="https://www.chartjs.org">https://www.chartjs.org</a>',
90 => '<strong>Lizenz:</strong> MIT',
91 => '<strong>Datei:</strong> <code>assets/vendor/chart.umd.min.js</code>',
92 => '<strong>Nutzungsbedingungen:</strong> <a href="https://developer.yr.no/doc/TermsOfService/">https://developer.yr.no/doc/TermsOfService/</a>',
93 => '<strong>Datenschutzerklärung:</strong> <a href="https://www.met.no/en/About-us/privacy">https://www.met.no/en/About-us/privacy</a>',
94 => '<strong>Wann:</strong> Wenn der Vorhersage-Shortcode angezeigt wird und Yr.no als Anbieter ausgewählt ist (3 Stunden zwischengespeichert)',
95 => '<strong>Zweck:</strong> Wettervorhersagedaten abrufen (optionaler Anbieter, in den Einstellungen wählbar)',
96 => '<strong>Dokumentation:</strong> <a href="https://open-meteo.com/en/docs/geocoding-api">https://open-meteo.com/en/docs/geocoding-api</a>',
97 => '<strong>Wann:</strong> Im manuellen Modus immer dann, wenn kein zwischengespeichertes Ergebnis vorliegt (7 Tage zwischengespeichert). Im automatischen Modus genau einmal — der ermittelte Name wird in den Plugin-Einstellungen gespeichert und nie wieder nachgeschlagen.',
98 => '<strong>Zweck:</strong> Einen Ort in Koordinaten übersetzen und Koordinaten in einen Ortsnamen für die Überschrift der Vorhersage',
99 => '<strong>Hinweis:</strong> Open-Meteo ist eine kostenlose, quelloffene Wetter-API. Weder API-Schlüssel noch Registrierung sind nötig.',
100 => '<strong>Bedingungen und Datenschutz:</strong> <a href="https://open-meteo.com/en/terms">https://open-meteo.com/en/terms</a>',
101 => '<strong>Wann:</strong> Wenn der Vorhersage-Shortcode angezeigt wird (3 Stunden zwischengespeichert)',
102 => '<strong>Zweck:</strong> Wettervorhersagedaten anhand der Stationskoordinaten abrufen (Standardanbieter)',
103 => '<strong>Datenschutzerklärung:</strong> <a href="https://legals.netatmo.com/?goto=privacy">https://legals.netatmo.com/?goto=privacy</a>',
104 => '<strong>Nutzungsbedingungen:</strong> <a href="https://dev.netatmo.com/legal">https://dev.netatmo.com/legal</a>',
105 => '<strong>Wann:</strong> Bei der ersten Anmeldung, bei jedem automatischen Abgleich, bei jeder Token-Erneuerung und während ein historischer Import läuft',
106 => '<strong>Übermittelte Daten:</strong> Client-ID und Client-Secret der von dir erstellten Netatmo-Anwendung, im Austausch gegen ein Access-Token; danach mit jeder Anfrage das Access- oder Refresh-Token sowie die Stations- und Modul-IDs, deren Messwerte angefragt werden',
107 => '<strong>Zweck:</strong> Authentifizierung über OAuth2, Abruf von Sensormesswerten und Stationsdaten',
108 => '<code>[naws_forecast]</code> – Mehrtägige Wettervorhersage',
109 => '<code>[naws_history]</code> – Jahresvergleichsdiagramme (unterstützt den Parameter <code>year</code>)',
110 => '<code>[naws_value]</code> – Einzelner Sensorwert im Fließtext',
111 => '<code>[naws_infobar]</code> – Astronomieleiste mit Sonnenaufgang, Mondphase und gefühlter Temperatur',
112 => '<code>[naws_live]</code> – Live-Sensorkacheln mit 24-Stunden-Verläufen und Windrose',
113 => '<strong>NAModule4</strong> – Zusätzliches Innenmodul (Temperatur, Luftfeuchte, CO2)',
114 => '<strong>NAModule3</strong> – Regenmesser (stündlich, täglich, rollende 24 Stunden)',
115 => '<strong>NAModule2</strong> – Wind (Geschwindigkeit, Richtung, Böen)',
116 => '<strong>NAModule1</strong> – Außenmodul (Temperatur, Luftfeuchte)',
117 => '<strong>NAMain</strong> – Basisstation (Temperatur, Luftfeuchte, CO2, Lärm, Luftdruck)',
118 => '<strong>4 Symbolsätze</strong> – Emoji, Outline, Filled und Minimal, mit Farbsteuerung je Sensor',
119 => '<strong>Über 130 einstellbare Farben</strong> – Vollständige Anpassung der Darstellung mit Live-Vorschau',
120 => '<strong>Mobile First und responsiv</strong> – Alle Ansichten für Smartphone, Tablet und Desktop optimiert',
121 => '<strong>Export / Import</strong> – Vollständige Sicherung und Wiederherstellung von Wetterdaten, Modulen und Einstellungen',
122 => '<strong>Mehrsprachig</strong> – Vollständige Oberfläche auf Deutsch, Englisch und Norwegisch',
123 => '<strong>Einstellbare Einheiten</strong> – C/F, mm/Zoll, mbar/inHg/mmHg, km/h/m/s/mph/kn',
124 => '<strong>Verschlüsselte Speicherung</strong> – Alle Zugangsdaten (OAuth-Token, Client-Secret, API-Schlüssel) liegen AES-256-GCM-verschlüsselt in der Datenbank',
125 => '<strong>REST-API</strong> – Nur lesende JSON-API mit Schlüssel-Authentifizierung und Ratenbegrenzung für externe Werkzeuge (Google Charts, Grafana usw.)',
126 => '<strong>Wettervorhersage</strong> – 5-Tage-Vorhersage anhand der Stationskoordinaten über Open-Meteo oder Yr.no',
127 => '<strong>Verlaufsdiagramme</strong> – Jahresvergleich für Temperatur, Luftdruck und Niederschlag mit interaktiver Legende',
128 => '<strong>Abgeleitete Wetterdaten</strong> – Gefühlte Temperatur, Hitzeindex, Taupunkt, Windchill',
129 => '<strong>Live-Dashboard</strong> – Sensorkacheln in Echtzeit mit animierten Zählern, 24-Stunden-Verläufen, Luftdrucktendenz, Windkompass und CO2-Luftqualitätsstufen',

// ── Found in description header ───────────────────────────────────────────
20 => 'Bright Sky (api.brightsky.dev)',
41 => 'OpenStreetMap-Kacheln (tile.openstreetmap.org)',
42 => 'RainViewer (api.rainviewer.com, tilecache.rainviewer.com)',
43 => 'Deutscher Wetterdienst (maps.dwd.de)',
130 => 'chartjs-adapter-date-fns 3.0.0',
131 => 'Chart.js 4.5.1',
132 => 'Bibliotheken von Drittanbietern',
133 => 'Yr.no / MET Norway API (api.met.no)',
134 => 'Open-Meteo Geocoding API (geocoding-api.open-meteo.com)',
135 => 'Open-Meteo API (api.open-meteo.com)',
136 => 'Netatmo API (api.netatmo.com)',
137 => 'Datenschutz &amp; externe Dienste',
138 => 'Shortcodes',
139 => 'Unterstützte Module',
140 => 'Wichtigste Funktionen',

// ── Found in faq header ───────────────────────────────────────────────────
24 => 'Brauche ich einen Cronjob beim Hoster?',
25 => 'Der Historien-Import ist langsam oder hält an – warum?',
47 => 'Ich bekomme keine Benachrichtigungs-Mails',
65 => 'Welche Vorhersage-Anbieter werden unterstützt?',
66 => 'Kann ich meine Wetterdaten sichern?',
67 => 'Kann ich das Aussehen anpassen?',
68 => 'Sind meine Netatmo-Zugangsdaten sicher?',
69 => 'Ist die REST-API sicher?',
70 => 'Kann ich historische Daten importieren?',
71 => 'Wie oft werden die Daten aktualisiert?',
72 => 'Wie bekomme ich Netatmo-API-Zugangsdaten?',

// ── Found in installation list item ───────────────────────────────────────
73 => 'Die Daten werden ab jetzt automatisch abgeglichen – füge Shortcodes in eine beliebige Seite ein',
74 => 'Klicke auf „Mit Netatmo verbinden“ und erteile die Berechtigung',
75 => 'Trage in deiner Netatmo-Anwendung als Redirect-URI ein: <code>https://yoursite.com/wp-admin/admin.php?page=naws-settings</code>',
76 => 'Trage Client-ID und Client-Secret ein',
77 => 'Erstelle unter <a href="https://dev.netatmo.com">dev.netatmo.com</a> eine Netatmo-Entwickleranwendung',
78 => 'Gehe zu <strong>XTX Netatmo &gt; Einstellungen</strong>',
79 => 'Aktiviere das Plugin im WordPress-Adminbereich unter &gt; Plugins',
80 => 'Lade den Ordner <code>xtx-integration-for-netatmo</code> nach <code>/wp-content/plugins/</code> hoch',

// ── Screenshot description ────────────────────────────────────────────────
141 => 'Export-/Import-Seite für Sicherungen',
142 => 'Darstellungsseite mit Live-Vorschau der Farben',
143 => 'Wettervorhersage-Widget',
144 => 'REST-API-Dokumentation im Adminbereich',
145 => 'Admin-Einstellungsseite mit Status der Netatmo-Verbindung',
146 => 'Jahresvergleichsdiagramme für Temperatur und Niederschlag',
147 => 'Live-Dashboard mit Sensorkacheln und 24-Stunden-Verläufen',

];
