# Changelog

All notable changes to the XTX Netatmo plugin are documented here.

## [Unreleased]

## [2.3.4]

### Fixed
- **Heatmap on 1 January:** the map changed to the new year at once and was empty all day, because the running day is left out. The old year stays selected until the first day of the new one is over; the new year can still be chosen, and `year="2027"` works as before. The year now changes at midnight of the site's time zone instead of UTC.
- **Records:** the running day no longer counts for the coldest day, warmest night, widest range, warmest and coldest month, or the runs of days. Minutes after midnight its first reading could stand there as the coldest day on record. A new high, low, gust or rain sum still counts at once.
- **History charts:** a year with a single day so far is drawn as a point. Before, 1 January had its button but nothing in the line charts.
- **Wind rose:** "1 reading" instead of "1 readings".
- **German:** the default title of `[naws_history]` is translated ("Historische Wetterdaten").
- **Appearance, year comparison:** the preview showed the wrong years next to the colours. It counted backwards from 2024, whatever data there was. The preview and the colour fields now name the years as the charts use them: the oldest year with data takes the first colour, later years follow.
- **Pages in another language than the site:** what a block fetches after loading now comes in the language of the page. On an English page of a German site the pressure trend changed from "stable" to "stabil" with the first refresh; the weather icon's label, chart legends, heatmap tooltips and the paging of `[naws_month_review]` were affected in the same way, and so was anyone logged in whose profile language differs from the site's.

## [2.3.3]

### Changed
- Improved plugin description.

## [2.3.2]

**After updating, clear your page cache once.** Pages cached by 2.3.1 or earlier still contain the plugin settings described under Security.

### Security
- **The plugin settings no longer appear in the source of public pages.** Pages with the live dashboard or the charts printed the whole `naws_settings` option into the HTML, including the encrypted Client ID and Client Secret and the place set for the forecast. Nothing on the page used it.
- **The OAuth debug record no longer holds tokens.** After a failed connection the settings page could show Netatmo's whole answer, access and refresh token included. Only the status, the field names and the error are kept now; an old record is deleted with the update. Error messages no longer quote the raw answer either.
- **Backups no longer contain the Netatmo Client ID and Client Secret.** They were encrypted for the site they came from and useless elsewhere. After restoring on another site, enter them again.
- **Uploaded backup files get a random name** in the uploads folder and are deleted after the import, on deactivation, or after about 70 minutes at the latest. Before, an import that was not finished left the file there. Text from an uploaded file can no longer run as a script on the import page.

### Changed
- **REST API `/readings`**: without `from`, a request that exceeds `limit` returns the newest readings instead of the oldest. With `from` the order of paging is unchanged. The new field `truncated` tells whether anything was cut.
- **REST API `/daily`**: every row names its module (`module_ref`, `module_name`, `display_name`, `module_type`), and all fields except the wind direction are available for `group_by` week, month and year.
- **Darker default text colours** in the public views, the CO₂ levels included, for a contrast of at least 4.5:1. Colours you have saved under Appearance stay as they are.
- **Old readings are no longer shown as current.** After two hours, or three fetch intervals if that is longer, the weather icon and widget, `[naws_calc]` and the number next to a sparkline stop using a value. The curve stays.
- **Charts and cards build up once a third of them is in view** instead of when their top edge reaches the middle of the window. Until then a chart stood there empty. The heatmap keeps its own rule.
- **The latest readings are found through an index of their own** (`module_id, parameter, recorded_at`, schema 1.6). On an existing site WP-Cron adds it in the background after the update; on large tables this can take a few minutes, and everything works meanwhile.
- The pressure trend is left out when there is no reading from about three hours ago. It used to say "stable".

### Fixed
- **Restoring a backup turned missing values into 0** (0 °C, 0 ppm) and replaced existing values with them. A missing value stays missing and never replaces a stored one. The REST API switch and limit and your own module names are part of the backup now.
- **Changing the fetch interval had no effect** until the next manual sync. New credentials also take effect at once.
- **A failed nightly run marked the day as done.** The day stays open and is tried again up to four times, with growing pauses. A fetch in the minute after midnight no longer loads yesterday twice.
- **Two token renewals at the same time could disconnect the station.** Only one process renews now, the others wait and take over its tokens. A temporary refusal by Netatmo no longer halts the history import as a lost login, and tokens that could not be stored are reported.
- **Live dashboard:** after a network error the page stopped updating; an expired page (page cache, tab open for days) stopped as well. Minimum, maximum, rain sums, pressure trend and the 24h charts now update without a reload. The notice about outdated data was hidden for up to 24 hours on stations with a rain gauge. The page does not poll while its tab is hidden. Times follow the site's time zone and date format.
- **Pressure trend** in the configured unit and with the site's decimal mark, always from the same module and value as the card.
- **The heavy rain icon appeared at about 48 instead of 4 mm/h**, because a five-minute amount was compared with an hourly threshold.
- **Yr.no forecast:** sleet was "Unknown", thunder with sleet or snow was missing, the wind direction was averaged wrongly (350° and 10° gave south), and days were cut at midnight UTC. An unusable answer no longer replaces the last good forecast, and yesterday no longer stays in the list after midnight.
- **Sun and moon:** day, night, sun times and `[naws_sunpath]` are right in every time zone (in New Zealand the sun path showed night at noon). Moonrise and moonset now account for the Moon's parallax.
- **Dates east of UTC+12** were a day late in the records, the month review and `[naws_calc]`. The drought index (SPI) is no longer shown from a month long past.
- **"Migrate readings" overwrote imported daily values** and used the database server's days. It only fills gaps now, by the site's days.
- **Warning mails that could not be sent were lost.** They are sent again with the next runs, three times at most. If the mail server refuses only some addresses, the others do not get the mail twice.
- **Pages with two `[naws_history]`** opened both enlarged charts at once. The enlarged charts can be used with the keyboard, and the buttons keep their colours after a click under themes such as Hello Elementor.
- **`[naws_table]` showed the oldest rows** when the period held more than `limit`. It shows the newest ones now, still oldest first.
- **The history import counted days the database refused as stored.** It repeats the section now and stops with a message if that keeps failing.
- **Reduced motion** (system setting) only affects the plugin's own elements, not the whole page.
- Chart data of windows that end "now" is no longer written to the options table on every page view.

German and Norwegian Bokmål translations included.

## [2.3.1]

### Added
- **Settings in tabs.** The API connection stays at the top of the Settings page; below it each section has a tab of its own: Language & Station, Operation, Data retention, Units, Weather forecast, Weather icon, Rain radar. One "Save Settings" button still saves every tab, the tab last open stays open after saving, and `admin.php?page=naws-settings#naws-radar-settings` opens the rain radar tab directly (the Bright Sky notice links there). If a field is invalid, its tab opens. Without JavaScript all sections stand one below the other as before.
- **Shortcodes page as an accordion.** Each shortcode shows its name, description and example with the copy button; attributes and further examples open with the arrow. "Expand all" / "Collapse all" at the top; the list of available modules stays open.
- **Order of the 24h charts in `[naws_live]`.** A new list "Live Dashboard — Chart Order" next to "Card Order" sorts the charts below the cards, room by room for indoor modules. It lists only the charts that are drawn and follows the switches above at once. The chart switch of each reading is now labelled "Trend" and only appears for readings that have a 24h chart. The order is part of the display settings export.
- **24h humidity chart for the base station** in `[naws_live]`.
- **Notice about Bright Sky.** Administrators of a site with the rain radar switched on see a one-time, dismissible notice that the radar now fetches its data through Bright Sky (api.brightsky.dev) and that the privacy policy should be checked. Hiding it is remembered per user.
- **Setting "Radar source"** (Automatic, Bright Sky, DWD map server only, RainViewer) in the Rain radar block; `[naws_radar source="…"]` overrides it.

### Changed
- **The rain radar in Germany fetches its data through Bright Sky** (api.brightsky.dev), a free service that passes on Deutscher Wetterdienst data, instead of from the DWD map server. The DWD map server stays as an automatic fallback. The image credit reads "Radar: Deutscher Wetterdienst via Bright Sky". The privacy text, the settings description and the readme (External services) name the new service and what is sent to it: the centre of the section rounded to 0.01 degrees, the radius and the time window.

### Fixed
- **A long Bright Sky outage fills the error log once a day, not on every run.** While the DWD map server keeps the radar working, the warning "request failed N times in a row" for Bright Sky is written when the streak reaches three and then at most every 24 hours. The same holds for the DWD map server while it stands in for Bright Sky: if it fails too, its warning ("… while standing in for Bright Sky") also comes at most once in 24 hours instead of every 20 minutes. The other services, and the DWD map server chosen as the source, are unchanged.
- **The "Save Settings" button of the live dashboard settings was always English.** It is translated now.
- **The radar credit links lost their small type and underline under some themes** (Elementor's global link style with `!important`). They keep both now.

German and Norwegian Bokmål translations included.

## [2.3.0]

### Changed
- **History import runs in the background, at a pace that leaves room for Netatmo's new limit.** From 1 March 2027 Netatmo allows 100 calls per hour and user, shared by every app and website of the account, and the import counts in full (there is no bulk export). The import used to run in the open admin page, as fast as the answers came. Now "Start import" stores a job and WP-Cron fetches one section about every 3 minutes — the page can be closed. While the site has already made 50 Netatmo calls in the last hour the import waits; when Netatmo reports too many calls (HTTP 429, or error 26) it pauses for an hour without using up an attempt. Any other failure is tried again after 3, 10 and 30 minutes; after that the import stops, names the module and the date from which history is missing, keeps the days already stored, and shows a notice on every admin screen until it is resumed or cancelled. Nothing is skipped silently any more: before, a failed 40-day section made the import jump to the next module and still end with "Fertig". A finished import is announced once.
- **Daily values instead of hourly values for the import.** Outdoor, base station, indoor modules and rain gauge are fetched as daily values (Netatmo `scale=1day`, up to 1024 days per call, dated in the station's own time zone), so a full history takes a handful of calls instead of several hundred. The wind gauge stays hourly, because a daily wind direction from Netatmo is not a true average. Daily minimum and maximum temperature come from Netatmo's own `min_temp`/`max_temp`. Humidity, average wind speed and CO₂ of imported days are whole numbers, as Netatmo delivers them. Days imported before keep their values; importing an old period again is voluntary and replaces its daily values with what Netatmo delivers today.
- **The nightly run fetches yesterday as daily values and the day before again.** A daily value from Netatmo may still be incomplete just after midnight (modules upload late); the next night puts it right in the same call.

### Added
- **Import page with progress, pace and an estimate.** Progress bar, module and date, "next section in … · done around …", the Netatmo calls of this site in the last hour, the job's own log (also after a reload) and, before the start, the expected duration of the chosen period. A yellow hint appears when a step is more than 15 minutes overdue: WP-Cron is not firing.
- **Help "Set up a cron job at your host"** on the import page, in the settings and in the Cron Log: why WordPress needs it, the `wp-config.php` line, the cron command and address with this site's own URL (copy buttons), where hosts keep their cron jobs, and a status line that tells whether a real cron job is running.
- **Call counter.** Every Netatmo request of the plugin is counted over a rolling hour; the import uses it to stay below the limit.
- **Station time zone.** The plugin remembers the time zone Netatmo reports for each station and warns on the import page when the site's time zone differs.

### Fixed
- **The import left the base station's indoor temperature empty.** Since 1.6.4 it fetched only pressure and humidity of the base station, so its indoor temperature was filled only for the days the site had recorded live readings itself (on the test site 99 of 984 days) — which also showed in the module comparison. The temperature now comes along in the same call; importing a period again fills it in.
- **The nightly run started at 23:01 in winter.** WordPress repeats a scheduled event every 24 hours, so a run planned for 00:01 in summer time fires an hour early once the clocks go back (and an hour late after they go forward). At 23:01 the day is not over: the run fetched the finished day before again — six Netatmo calls for nothing — and the real day only came in through the catch-up after midnight. The plugin now moves the event back to 00:01 local time by itself whenever the clocks change.
- **The nightly run fetched the wrong day.** At 00:01 it worked out "yesterday" in UTC, where it is still the previous evening on sites east of Greenwich, so it fetched the day before yesterday again and the finished day only came in through the catch-up an hour later. It now takes yesterday in the site's timezone.
- **The nightly day was fetched twice.** The regular fetch and the nightly run fall into the same WordPress cron pass at 00:01; the fetch came first, found yesterday not closed yet and fetched it as a catch-up, and a second later the nightly run fetched it again — six Netatmo calls for nothing every night. The catch-up now leaves the day to the nightly run while that run is due, and only steps in if it is missing or more than an hour late.
- **Parts of the admin were German whatever the language.** The REST API page (tabs, headings, table heads, module types), the reset and migration panels and the debug tools on the import page, the restore log on the export page, a few labels in the live settings, some examples on the shortcode page and the message of "Run daily summary" on the dashboard were written in German. They are English now and translated like the rest of the plugin, German and Norwegian Bokmål included. The PHP example on the REST API page now registers `[weather_now]` with the attribute `module` (before `[wetter_aktuell]` and `modul`); copies already in use keep working as they are.

German and Norwegian Bokmål translations included.

## [2.2.2]

### Fixed
- **The colours of `[naws_month_review]` could not be changed.** Its tiles kept the fallback colours whatever was set on the Appearance page: the block got neither the base theme nor the colours of the "Records" tab (the same gap the records had until 2.1.3). The month review now takes the base theme, and its tiles follow the background, value and label colours of the "Records" tab.
- **The error log held nothing but "All NAWS caches flushed."** Every sync wrote that line, so the 200 places of the log were full after a day and a half and older errors and warnings were gone before anyone looked (the Cron Log page and the support report already hid info lines, but they still took the places). The line is no longer written, and the ones already stored are dropped the next time the plugin logs something.

## [2.2.1]

### Added
- **`[naws_heatmap type="rain"]` — daily precipitation as a heatmap.** The same calendar grid as the temperature heatmap (months down, days across, year pills, tooltip, the wave that builds the grid once it scrolls into view), with the day's rain total in each tile. A dry day (0 mm) has a colour of its own, distinct from the grey of a day without a reading; wet days run from light sky blue at 0.1 mm to deep violet at 30 mm and more, on stops that are close together at the bottom (0.1 · 1 · 2 · 5 · 10 · 20 · 30 mm), because most rainy days bring less than two millimetres. The scale is fixed, so years stay comparable, and stays in millimetres when the site shows inches; the tooltip follows the unit setting. The current day stays empty until it is complete. All eight colours are on a new Appearance tab, "Heatmap Scale: precipitation". Without `type`, or with `type="temp"`, the heatmap is unchanged. German and Norwegian Bokmål translations included.

### Fixed
- **Rain radar: "dwd request failed (no response)" every twenty minutes.** Since mid-November 2026 the Deutscher Wetterdienst often takes 10 to 14 seconds for one radar image, and the plugin gave up after 15. Requests to maps.dwd.de now wait up to 30 seconds; a background run starts no request after 90 seconds and the last one only waits for what is left of them, so a slow service cannot hold a run for minutes — the remaining images follow in the next run. The log names the actual problem ("request timed out", or the message of the connection) instead of "no response", and a slow or briefly unreachable service (no answer, 5xx) is only logged once it failed three runs in a row without delivering an image in between; a refusal (401, 403, 418, 429) is still logged at once. The radar pauses after every failure as before.

## [2.2.0]

### Changed
- **No more emoji on the site — the plugin's own pictograms instead.** WordPress replaces emoji with images from s.w.org in browsers that have no emoji font of their own, and that sends the visitor's IP address to WordPress.org. The "Emoji" icon set of `[naws_live]` and `[naws_current]` (the default) now draws its seven symbols itself, in the same colourful style and the same on every device, and `[naws_forecast]` shows its own symbols for location, precipitation, probability, wind, direction and gusts. CO₂ is a cloud marked CO₂ (was a gust of wind), gusts are strong wind lines (was a tornado), and the precipitation probability is a half-filled drop so it no longer looks like humidity. The other icon sets are unchanged. A new test fails for any emoji that finds its way back into front-end code. The readme now states that the plugin loads nothing from other servers into the visitor's browser.

### Added
- **`[naws_month_review]` — a month in review.** Mean, highest and lowest temperature, rain and the strongest gust of a month, each set against the same month in earlier years (▲/▼ against their average, ★ for a record), with a headline for what stands out, rain, frost and summer days, the wettest day and any station record set that month. Without `month` it shows the last completed month, and visitors page back and forward with ‹ › without a page reload; the address carries `?naws_month=YYYY-MM`. `month` fixes a month (no paging bar), `years` sets how many earlier years are compared (default 5, 0 to 10; 0 leaves the comparison out), `title` adds a heading. German and Norwegian Bokmål translations included.
- **`[naws_compare]` — two modules in one chart over months and years.** Any two daily series of the station side by side on one continuous time axis: indoor against outdoor humidity, one room against another, outdoor temperature against rain (as bars), CO₂ against outdoor temperature — fifteen series from the daily summary, one point per day. One unit shares an axis, two units get an axis each; a day without a value stays a gap in the line instead of a zero. `a` and `b` name the series as `module:quantity` (`indoor:humidity`, `outdoor:temp`, `in-<room>:co2` …; `b=""` draws one), `from`/`to` (YYYY-MM or YYYY-MM-DD) or `months` set the period, `title` and `height` the frame. Values show in the units of the settings, legends use the modules' display names, and more than ten years are drawn as weekly values. The data come with the page — no request, so cached pages work — and no module address reaches the browser. A builder on the Shortcodes page picks module and quantity from the station's own active modules (marking series with no or patchy data), writes the shortcode and shows a live preview. Asked for in the support forum ("Using Alias names for sensors"). German and Norwegian Bokmål translations included.

### Fixed
- **Forecast with Yr.no: precipitation probability always 0 %.** The plugin wrote a fixed 0 because the compact endpoint carries no probability. It now asks the complete endpoint and shows the day's highest value — but MET Norway gives a probability only for the Nordic countries (none for Leipzig, checked November 2026). Where a provider gives none, no figure is shown instead of a false 0 %; Open-Meteo has the probability everywhere.
- **Forecast with Yr.no: rain of the first two or three days about six times too high.** Those days come hourly, and every hour also carries an overlapping 6-hour window; the window was added up for every hour. Now the hour counts where there is one.
- **Forecast with Yr.no: the last day showed the values of the day before** (a PHP reference left over from the first loop).
- **Moon: wrong supermoon date and invented total lunar eclipses.** Full moons were placed by a mean lunar month from a reference one day off, and the eclipse type was guessed. Full moons are now computed after Meeus (ch. 49), the supermoon is judged at the true full moon with a finer distance formula (next: 24 December 2026, not the 22nd), and lunar eclipses come from a table after NASA's Five Millennium Canon (next: penumbral on 20 February 2027; next total: 31 December 2028).
- **`[naws_live]`: compass points of the wind card in the site's language.** The rose letters were English, the "225° · SW" line German, both fixed in the script.
- **`[naws_table]` grouped by day: seven days showed eight, and rows swapped places.** `period="7d"` meant now minus 7 × 24 hours; grouped by day it now means seven calendar days including today, split at local midnight — with each reading's own UTC offset, so days keep their date across the change to and from summer time. This also applies to the daily values of the chart AJAX endpoint and of REST `/readings?group_by=day`, which used UTC days before. Rows of the same time keep the order module, then parameter.
- **`[naws_current]` without JavaScript showed 0 instead of the value** of animated cards.
- **`[naws_windrose]`: "all" no longer duplicates "this year"** when both hold the same readings (the rose needs raw wind directions, which may only reach back a few months); one of the two buttons goes.
- **`[naws_records]`: "Since … · … days with readings" counts days with a temperature**, like the heatmap. Days with only rain or gust made it start weeks earlier.
- **CO₂ between 1,000 and 1,500 ppm** reads "Erhöht" in German (was "Befriedigend", which sounded like all is well).

## [2.1.8]

### Added
- **Display names for modules.** The modules screen has a field under each module's name. A name typed there replaces the Netatmo name everywhere: the cards of `[naws_live]` (including the fixed "Outdoor" and "Base" badges and the chart titles "Temp. Outdoor", "Temp. Base", "CO₂ Base" and "Noise Base"), `[naws_current]`, `[naws_table]`, chart labels, the dashboard, the live settings, the import screen, the shortcode reference and the e-mail notifications. On the site only that name shows: `[naws_current]` drops its type badge ("Base station (Indoor)") for a module that has one, since the badge read like a second name. An empty field keeps the Netatmo name, so nothing changes until a name is set. The names are kept in their own option rather than in the module table, which every sync rewrites, and the internal keys stay with the Netatmo name, so saved visibility switches and parameters such as `Temperature_gast` keep working after a rename. The REST API keeps `module_name` as Netatmo reports it and adds `display_name`. Asked for in the support forum ("Using Alias names for sensors"). `tests/test-module-display-names.php` is new.

### Fixed
- **`GET /naws/v1/modules` always failed with HTTP 500.** The endpoint split `data_types` with `explode()` as if it were still the comma-separated database column, but `get_modules()` has handed it over as a decoded list for a long time; under PHP 8 that is a TypeError on every call. It now passes the list on as it is. `tests/test-rest-modules.php` is new.
- **Switching a module off on the modules screen did not show until the page was reloaded.** The switch looked for its table row by an id it rebuilt from the MAC address with the colons turned into dashes, while the page writes the id with `sanitize_html_class()`, which drops them. The lookup never matched, so the row stayed bright and got no "Inactive" badge. The switch now takes the row it sits in. `tests/test-modules-screen.php` is new.

## [2.1.7]

### Changed
- **Charts and cards build up when the visitor gets to them.** The charts of `[naws_live]` and `[naws_history]` drew themselves in while the page loaded, so anything below the fold had finished long before anyone scrolled down; the cards of `[naws_current]` and `[naws_live]` faded in the same way. They now wait by the rule the heatmap has used since 2.0.1: the build-up starts once their top edge reaches the middle of the window, or the page is scrolled to its end. A chart keeps its full size while it waits, so the page does not jump when it is drawn. With reduced motion switched on in the system, everything is there at once.
- **The build-up is soft instead of abrupt.** Chart.js 4 draws a new line chart at its final height on the first frame, so axes, grid and curve simply appeared. The chart now fades in while its curve rises from the floor as a wave from left to right, the rain bars one after another; later updates still move from where they are. The cards take longer and ease out (0.8 s instead of 0.5 s, 80 ms apart instead of 50).

### Fixed
- **The rain radar's legend did not match the DWD map.** The bar under `[naws_radar]` ran from blue through yellow to red, the colours of RainViewer, while the German weather service paints light rain cyan, then green, yellow, orange and red. With DWD as the source the legend now shows the DWD colours; with RainViewer it stays as it was.

## [2.1.6]

### Security
- **A visitor could make the chart endpoints build hundreds of megabytes.** `naws_get_daily_data` and `naws_get_history_data` are open to every visitor (the nonce is in every page with a chart) and took `fields[]` without dropping repeats: each repeat built the same series once more. A thousand repeats of `temp_min` — the default `max_input_vars` — came to some 270 MB of arrays and a 24 MB answer on a station with two and a half years of data, enough to run a worker with a 512 MB memory limit out of memory on larger data sets. A visitor-triggered out-of-memory error is the starting point of CVE-2026-109618/109619 ("PHP2Shell"). Repeats are now dropped, unknown fields are refused, the years of the yearly comparison are kept within 1900–2999, and `naws_get_daily_data` accepts only YYYY-MM-DD dates and no longer stores a transient for each date pair it is sent. `naws_get_daily_data` also answers logged-in users only now: no script of the plugin calls it, so for visitors it was open surface and nothing else. The plugin cannot fix PHP itself: update PHP to 8.2.35, 8.3.36, 8.4.27, 8.5.12 or a vendor build with the backport.

### Fixed
- **The hourly rain chart showed the rain half an hour late.** Each bar of "Rain (hourly)" in `[naws_live]` was the average of Netatmo's "rain in the last 60 minutes", taken every ten minutes, so a shower was spread over the hour it fell in and the next one: on 21 October the chart read 0.1 mm at 10:00 and 0.1 mm at 12:00, where 0.2 mm and nothing had fallen. Each bar is now the sum of the rain gauge's five-minute reports in that hour, the same readings the 24-hour total is made from; the hourly bars of a day add up to it exactly.
- **Grouped rain in `[naws_table]` and the REST API was a twelfth of what fell.** With `group_by` set to an hour, day, week or month, the rain value was the average of the five-minute reports in the bucket. It is now their sum. The table heads that column "Value" instead of "Average" when it holds rain, and leaves min and max of the rain rows empty; the row reads "Precipitation" instead of "Total last hour". Temperature and every other value are still averaged.
- **The y-axis of the rain chart repeated its labels.** With little rain the axis ran in steps of 0.05 or 0.02 mm and printed them with one decimal: 0, 0.1, 0.1, 0.2, 0.2. The steps are now at least 0.1 mm (0.01 in).

## [2.1.5]

### Added
- **Cron Log → Error Log and Support Report.** The plugin has always kept a log of database, connection and weather-service errors, but no page showed it; the dashboard only counted "184 error(s) in the last hour". The Cron Log page now lists these entries with level, area and details, and a button clears them. Below, a support report collects plugin, WordPress, PHP and database versions, whether the plugin tables exist, the cron state and the newest log entries; "Copy report" puts it on the clipboard for a support request. It contains no passwords, tokens or API keys. The error count on the dashboard links to the log.

### Fixed
- **A sync whose data the database refused reported "Sync OK".** When the plugin tables were missing or broken, Netatmo answered, every write failed, and the cron log still read "Sync OK – 0 readings saved" every ten minutes while the dashboard stayed at 0 modules. A refused write now fails the sync with the database's own message, in the cron log, on the "Sync now" button and for the e-mail notification on failed syncs. Likewise an account without a weather station: "Netatmo returned no weather station for this account" instead of "Sync OK". Reported by users.
- **"Sync now" fetched twice and showed the next run on the second of the last.** After the manual sync the cron was rescheduled for "now", so the next page view ran another fetch straight away; the dashboard showed "Next run" and "Last sync" at the same time. The next fetch is now one interval after the manual one, and the manual sync appears in the cron log.
- **An overdue next run read "in 2 seconds".** The dashboard now says "overdue by 2 seconds".

## [2.1.4]

### Fixed
- **The PHP example on the REST API page failed in snippet plugins.** It kept the address and the key in variables and read them with `global` inside its function. Snippet plugins such as Code Snippets or WPCode run their code inside a function, where `global` finds nothing, so the request went to an empty address; its `echo` also printed at the top of every page. The tab, now "PHP / Snippet", shows a shortcode instead: `[wetter_aktuell]` fetches the current readings with the key in the header, keeps them for five minutes, and lists them where the shortcode stands; `[wetter_aktuell modul="…"]` shows one module. Address and key are filled in, a button copies the code, and a short note says where it goes. Reported by users.
- **The REST API page still offered the key as a query parameter.** The note under the base URL said "as header or query parameter", although a key in the query string has been refused with 401 since the key moved to the header. It now names the `X-NAWS-Key` header only.
- **The JavaScript and Chart.js examples put the key into the browser without a word.** On a public page every visitor can read it in the page source. A note above the examples and in both tabs now says so and points to the PHP example for public pages.

## [2.1.3]

### Added
- **`[naws_radar]`: animated rain radar around the station.** In Germany the images come from the Deutscher Wetterdienst (the last hour plus a two-hour nowcast), elsewhere from RainViewer (the last two hours), on a grey OpenStreetMap map. It starts on the current image; the Play button runs through the images once. The + / − buttons zoom in around the station (with a finer map once it is enlarged) and the zoomed map can be dragged; on narrow screens it starts zoomed in so that town names stay readable. Your server fetches the images and your site serves them, so visitors never contact a weather service; nothing is fetched until "Allow rain radar" is switched on under Settings → Rain radar, a button there clears the stored images, and images no longer used are deleted after seven days; images replaced by a renewal go at the latest with the daily clean-up.
- **Appearance → Records: colours for `[naws_records]` and `[naws_on_this_day]`.** Block background, tile background, value, and labels and dates, with a live preview. A field left empty follows the base theme.
- **Colours for the expand button of the charts.** Under Appearance → Chart Theming: arrow and frame, background on hover, arrow on hover. One set for the cards of `[naws_live]` and `[naws_history]`, with a preview.

### Fixed
- **Records, "on this day" and the sun path ignored the base theme.** The three blocks sit outside the plugin's main wrapper and never received the colours from Appearance → Base Theme; their background stayed white whatever was set. They now follow the base theme like the other blocks.
- **The expand button of the charts could turn red after a click.** It had no focus rule, so the button reset of themes such as Hello Elementor painted it while it kept the focus. Both expand buttons, live and history, now have their own hover and focus rules and share one hover colour (before, the live button hovered in the text colour, the history button in #2d5252).

## [2.1.2]

### Fixed
- **HTTP 429 from Open-Meteo no longer feeds itself.** Open-Meteo limits its free API per IP address (600 requests a minute, 5,000 an hour, 10,000 a day), and on shared hosting many sites share one address. The plugin never remembered a failed request: every page view asked again, forecast and current conditions each on their own, and kept the address above the limit, so visitors saw "Open-Meteo API HTTP 429" for as long as the site had traffic. A failed request now pauses that provider — after a 429 for as long as the `Retry-After` header says (one minute to six hours) or 15 minutes, after any other failure for 5 minutes — and no request goes out in that time, neither for the forecast nor for the current conditions nor for the geocoding of a manually entered place. Yr.no gets the same treatment with its own pause. Reported by users.
- **During an outage the forecast stays on the page.** The last good forecast is kept and shown for up to 24 hours, past days dropped; the "Updated" line adds the date when it is from the day before. Without one, visitors read "The forecast is temporarily unavailable. Please try again later." instead of an HTTP code; the code and the length of the pause go to the plugin's log. A new place or provider in the settings discards the stored forecast.
- **A 429 from the geocoding API read "Location not found".** In manual location mode the answer was searched for results before its status was checked, so a rate limit looked like a misspelt town.
- **The 29th of February drew lines across the history charts.** The daily charts of `[naws_history]` had an axis of 365 days without the 29th of February. In a leap year that day's value was placed after the 31st of December, and the line ran from the end of February to the right edge and back again — two almost flat lines across the year in "Temperature Min / Max". The axis now has 366 days; other years simply have no point on the 29th. Reported by users.

## [2.1.1]

### Added
- **Signal strength on the Modules page.** A new column, Signal, shows the last value from the sync: the Wi-Fi of the base station as a Wi-Fi fan, the radio link of every other module to the base station as four rising bars. Both come with a word — Excellent, Good, Fair, Weak — and Netatmo's raw value on hover (`wifi_status`, `rf_status`, lower is better). The weak and fair limits are those of the e-mail rules (Wi-Fi 86 and 71, radio 90 and 80); below 56 and 70 the signal counts as excellent. A device Netatmo reports as unreachable shows "Not reachable" in red instead of its last, stale level; a device that has not reported a value yet shows a dash. Nothing new is stored — the values were already kept for the notifications.

### Fixed
- **The forecast printed decimal points on a German page.** 2.1.0 gave every reading the site's decimal mark, but `[naws_forecast]` was left out: its cards showed "17.4 / 14.7 °C", "2.3 mm" and "23.5 km/h" next to a widget saying "23,4 °C". Temperatures, precipitation, wind and gusts of the forecast now use the site's decimal mark too.

## [2.1.0]

### Added
- **`[naws_sparkline]`: a curve the size of a word.** How a reading got to where it is, drawn next to the number in running text — no axes, no labels, a dot on the latest value. From the raw readings of the last `hours` (1–168, 24 by default) of any of eight quantities, or from a column of the daily summary over `days` (2–366); rain as bars, the daily means of the temperature optionally over the band between daily low and high (`band="minmax"`). `show="value"` puts the latest value or the rain total after the curve, `show="minmax"` marks the lowest and highest point. Without `width`/`height` the curve is 4.6 × 1.05 em and grows with the text around it. Rendered on the server as SVG and complete without JavaScript; a small script adds a bubble with time and value on hover or tap. A screen reader hears the range and the latest value. The module follows from the quantity (pressure from the base station, rain from the gauge), and a station that has nothing to show renders nothing. Eight colours on a new Appearance tab, Sparkline — the same line colour for all quantities, and a second one each for the line and the rain bars on a dark ground.
- **Sparklines in the sidebar widget.** A new switch under Appearance › Sidebar widget, and `sparklines="1"` on the shortcode, add 24-hour curves: the temperature under the figure in the head, and below it the tiles of the preview for humidity, pressure, wind, rain and CO2, two to a row, each with its figure, low and high and a curve (rain as bars). A quantity whose module is missing or silent is left out. Off by default, so an existing widget looks as before. The dark scheme draws them in the "on dark ground" colours, the transparent one in the sidebar's own text colour.
- **Sparkline cards and the month block.** `layout="tile"` draws a card as in the preview shown before the build: the name in small capitals (or your own `title`), the current value large, low and high underneath (for rain: the total and the wettest window), and the curve across the card with the hover bubble. One card per shortcode; the page builder lays them out. `layout="month"` draws the daily means of the last `days` (7–366, 30 by default) with the band from low to high, the rain per day below, and the first and last date — one block, one column on phones. Both take their card colours from the Base Theme and the curves from the Sparkline tab.
- **`[naws_sparkline_tiles]`: the cards as a grid.** The six tiles of the preview — temperature, humidity, pressure, wind, rain, CO2 — in one shortcode, side by side on a wide page and one below the other on a phone. `params` picks and orders the quantities, `hours` sets the window; a quantity whose module is missing or silent is left out without a gap.

### Changed
- **The forecast's colours can be set.** `[naws_forecast]` painted the thin bar above each day and the bar, frame and weekday of today in fixed colours that no setting reached. A new Appearance tab, Forecast, has those four colours with a live preview; the defaults are the colours it always had. Texts, frames and the background of the cards now follow the base theme — if you changed the base theme, the forecast takes those colours after the update.
- **The Appearance tabs look like tabs.** They were a row of words with a line under the active one, and with nine of them they ran off the edge of a narrow window. They are WordPress's own tabs now — grey file cards, the active one joined to the page — and wrap into a second row when there is no room. After "Save Settings" the tab that was open stays open; it used to jump back to Base Theme. The tabs on the REST API page look the same.
- The REST endpoint `/daily` now actually returns `humidity_avg`, `wind_avg`, `co2_avg` and `noise_avg` when asked for them — they used to fall back silently to the default fields. A weekly, monthly or yearly grouping asked only for these fields returns an empty list instead of a broken query.

### Fixed
- **Numbers follow the language of the page.** A German page showed "23.4 °C" and "1019.1 mbar" wherever a reading was printed straight from the conversion — the sidebar widget's head, `[naws_table]`, `[naws_value]`, `[naws_calc]`, `[naws_current]`, the infobar, the heatmap labels, the e-mail notifications, the live dashboard and the admin dashboard. They now use the site's decimal mark and thousands separator: "23,4 °C" and "1.019,1 mbar" in German, "23.4 °C" and "1,019.1 mbar" in English. The charts follow too — `[naws_chart]`, the year comparison, `[naws_history]` and the curves of `[naws_live]` label their axes and tooltips with a comma on a German page; Chart.js wrote en-US numbers unless told otherwise. JSON (AJAX, REST API) keeps plain numbers.
- **`[naws_current]` shows its icons again.** Since 1.6.4 the cards printed the SVG of their icon as text — "<svg viewBox=…" above every figure — because the template escaped it as plain text. The icon now goes through the SVG allowlist and has a size in the stylesheet.
- **The heatmap no longer colours today.** The cron writes a running daily row after every fetch, and its mean knows only the part of the day that has passed — in the morning just the cold night — yet `[naws_heatmap]` coloured it like a finished day. Today's cell now stays empty, like the days after it, and takes its colour the next day, when the whole day is in.
- "11 Minuten ago": `[naws_current]` and, in the backend, the Modules page added a fixed English "ago" to a duration WordPress had already translated, and the Dashboard a fixed "in". Both are translatable now — "vor 11 Minuten", "in 5 Minuten".

## [2.0.2]

### Added
- **Retention of raw readings, switchable.** The settings page promised "all data is stored permanently" while the dashboard sidebar showed a "Data Retention: 365" that nothing applied — the value had no field and no effect, and the purge button was the only way to delete anything. Retention is a real thing now, in a section of its own on the settings page and off by default: switch it on, give it a number of days (365 by default, never fewer than 30), and once a night, after the daily summary, the plugin deletes raw readings older than that and notes the run on the settings page and in the cron log. Only the raw readings go — the ten-minute values behind the live dashboard, `[naws_table]`, `[naws_chart]`, the wind rose and the REST readings endpoint. The daily table is never touched, so history, heatmap, records and climate indices keep their full range. With the retention on, the wind rose's "everything recorded" period calls itself "everything kept (last 365 days)". An update changes nothing: the switch is off until you turn it on. The purge button stays for the manual case and takes the configured days as its default.

### Fixed
- **The wind cards of the live dashboard ignored every colour setting.** `[naws_live]` draws its compass, the pointer and the half-circle gauge for wind and gusts in the script, and until now with literal colours: the pointer was always `#c0392b`, the compass face `#f4fafa`, the wind arc `#427272`, the gust arc `#7aa0a0`. The "Compass Needle (Wind Rose)" colour on the Base Theme tab went into the page as a variable that nothing read any more — the class that used it belonged to a compass no template has rendered for a long time — while that tab's preview painted the compass in the theme colours, promising what the frontend never did. For wind and gusts there was no field at all. The two cards now take their colours from a tab of their own, Appearance › Live dashboard: wind, with six fields: background (shared by the compass face and the empty part of the gauge), compass rose, compass pointer (the old "Compass Needle", same key, so a saved colour survives the move), gauge wind, gauge gusts, gauge peak gust of the day. Rings, letters and ticks follow the base theme. The defaults are exactly the colours the script used to hard-code, so an installation that never touched them looks as before — with three small exceptions: the pointer's default is now that red (`#c0392b`) rather than the `#ef4444` the old preview showed, the gauge's wind needle takes the wind colour like its arc instead of the dark text colour, and the empty part of the gauge takes the compass background instead of the border colour, so the two cards match. The tab's preview is the real compass and gauge in the chosen colours, and the four theme colours they borrow follow the Base Theme pickers live.
- **The wind rose said "no wind readings" for a period that had readings — all of them calm.** A period with nothing but calm (every reading below 1 km/h) has no direction to draw, and the panel showed "No wind readings in this period" right under a meta line counting the readings. It now says what happened: "Calm the whole time: 20 readings, all below 1 km/h." Readings without a valid direction still get the old sentence.
- **The translators comments never reached the catalogues.** Fifty-six `/* translators: … */` comments in the code explain what a `%s` or `%d` stands for, and not one of them was in the shipped `.pot` or the `.po` files: the extractor looked for them inside the call's parentheses, where WordPress convention never puts them. It looks before the call now — directly before it, in the enclosing `sprintf`, or on the line above — and stops at the start of the statement or list item, so no string inherits its neighbour's comment.

## [2.0.1]

### Fixed
- **The 24-hour rain in the dashboard's rain card was far too low.** The card sums the plugin's own `Rain` readings over the last 24 hours, because Netatmo's `sum_rain_24` resets at midnight and the card promises a rolling day. But the rain gauge reports every five minutes, each report carrying the rain of those five minutes, and `getstationsdata` shows only the newest report — so a fetch every ten minutes stored one report in two, and the card showed 1.6 mm of a day on which 3.9 mm fell (a fetch every 30 or 60 minutes lost even more). After every fetch the plugin now asks `getmeasure` for the five-minute reports since the last one it has, and stores them under their own timestamps; the first fetch after the update closes the last 24 hours in one call. A dry hour needs no extra call: the gauge's "rain in the last hour" is zero, so the skipped reports were zeros too. The daily, monthly and yearly sums were never affected — they come from Netatmo's own daily counter. The rain rule of the e-mail notifications, which uses the same rolling sum, is corrected along with the card.

### Changed
- **`[naws_live]` no longer carries a forecast strip.** The dashboard fetched the forecast itself and rendered its own copy of the day cards — the same thing `[naws_forecast]` shows, with a second set of markup and forty-six lines of CSS that nothing else used, and on a page carrying both shortcodes the forecast appeared twice. The copy is gone, along with its CSS rules; `templates/live.php` no longer touches `NAWS_Forecast` at all. Whoever wants the forecast under the dashboard places `[naws_forecast]` below it — same cards, same settings, one set of rules. The "forecast days" setting now describes itself as the default for `[naws_forecast]`, and a test keeps the strip from returning: it hands the dashboard a forecast and checks that the dashboard neither asks for one nor renders it.
- **The heatmap builds up when it comes into view, not when the page loads.** The wave of tiles ran at page load, and on any page where `[naws_heatmap]` sits below the fold it was over before anyone scrolled to it. The tiles now stay hidden until the top edge of the map reaches the middle of the screen — or until the page is scrolled to its end, for a map near the bottom of a short page that never gets that far; then the wave runs once, as before. Visitors who ask for reduced motion, and print, get the map at once; without JavaScript nothing is hidden in the first place. Switching the year before the map has appeared ends the wait.

## [2.0.0]

### Added
- **E-mail notifications.** After every fetch the plugin checks up to thirteen rules and mails every change of state — once when it begins and, for every rule but rain, once when it is over; all changes of one fetch go into one mail. Seven rules watch the station: battery of a module below a percentage, weak radio link of a module, poor Wi-Fi of the base station, base station not reporting to Netatmo, module not reporting to the base station, three failed fetches in a row, expired credentials. Six watch the weather and the indoor air: frost, heat, a gust above a threshold, rain of the last 24 hours above a threshold, rain starting (rain in the last hour, one mail per rain), CO₂ of the base station or an indoor module above a threshold. Every rule has a switch, most a threshold. Radio and Wi-Fi must stay poor for 30 minutes before they speak; the two silence rules speak at once and give the all-clear only after 30 quiet-free minutes; frost and gust wait an hour below the threshold before the all-clear; rain sends no all-clear, one mail per rain event. All rules ship switched off. A master switch pauses every mail without touching the rules. The new page XTX Netatmo → Notifications holds a master switch, the recipients, the rules, a test-mail button and the last fifty mails, six visible and the rest in a scroll box.
- The five status fields Netatmo sends with every module are stored now: battery percentage, Wi-Fi of the base station, whether a device is reachable, when the base station last reported to Netatmo and when a module last spoke to the base station (schema 1.5). The Modules page shows Netatmo's own battery percentage instead of an estimate from the voltage, which put a module at 44 % that Netatmo reports at 23 %.
- Two actions for other code: `naws_sync_failed( string $message, int $consecutive_errors )` fires wherever a fetch fails; `naws_data_synced( int $readings )` existed before and is documented now.

### Fixed
- **The wind rose's period buttons turned red under the mouse on Hello Elementor.** They are `<button>` elements, the theme's reset paints `button:hover` and `button:focus` in its own colour, and that rule outranked the plugin's single-class selector; the plugin had no hover rule of its own for these buttons. Every rule for them now carries two classes and sets rest, hover, focus and active state itself, so no theme has a say. All other buttons of the plugin already did this; a test walks every `<button>` in the templates and checks for a hover rule.
- **The active period button took the "primary" accent colour** (cyan by default) instead of anything from the rose. It now takes its own colour from the Wind Rose tab (see below); the other buttons borrow it for text and border while the mouse is over them.
- Appearance: saving without the icon set in the input no longer logs "Undefined array key".

### Changed
- Appearance › Wind Rose has an eighth colour, "Period switcher (active button)", starting as the Beaufort 4 blue — the lightest step of the default ramp that still carries white text. The live preview shows the three buttons under the sample rose.

## [1.9.13]

A bugfix release. Nothing to reconfigure.

### Fixed
- **Blocks that stayed empty because two tables disagreed on their collation.** `get_readings()`, `get_daily_summaries()` and `get_latest_readings()` compared `module_id` across `naws_modules` and the data table — `EXISTS` or `INNER JOIN`. MySQL refuses that comparison as soon as the collations differ ("Illegal mix of collations"), the query failed, and the plugin returned `[]` without a word. Seen on a real installation whose daily summary had been created with `utf8mb4_general_ci` next to `utf8mb4_unicode_520_ci` everywhere else: `[naws_records]` and `[naws_on_this_day]` were empty while everything reading the raw readings worked. The active ids now come from `get_modules( true )` and go into the `WHERE` as `IN (…)`; a requested but inactive module drops out of the list, and with no active module there is no query at all. The three error branches keep `$wpdb->last_error` in `NAWS_Database::last_error()`, because the option and transient queries that follow overwrite `$wpdb`'s copy before a template can ask.
- **A block that stays empty says why — to editors.** The records and this-day templates returned from four places in silence. `NAWS_Records::empty_reason()` and `notice()` now put one sentence into the block for anyone who may edit posts — no active base station, no daily rows, the database's own error message, unknown record names, nothing computable — and a line into the log for everyone. Visitors see exactly what they saw before. An unknown name in `records="…"` is skipped with a note instead of emptying the whole block; only when nothing valid is left does the block stay away. Seven labels, in German and Norwegian.
- **Switching a module reaches the front end at once.** `set_module_active()` only wrote to the table; `get_modules()` kept its two lists for an hour, so every block that resolves the station through the active modules showed the old set while the admin, reading fresh, showed the switch. The two transients go with the update now.
- **HTML entities in shortcode attributes.** Page builders write quotes as `&quot;`; WordPress passes that through, `sanitize_key()` turned `"dewpoint"` into `quotdewpointquot`, and the shortcode showed only its fallback. All fifteen shortcodes register through one wrapper that runs `wp_specialchars_decode()` over the string attributes first.
- **Black wind rose and sun path on Android.** Chrome's automatic dark theme lays itself over pages that declare no `color-scheme` and inverts the white areas of the server-side SVGs. The ten root classes declare `color-scheme: only light` now, which takes exactly these blocks out of that and leaves the page alone; plain `light` is ignored by Chrome, measured with CDP.

## [1.9.12]

### Added
- The "Wind & Gusts" card of `[naws_live]` shows a third value: the strongest gust of the day, as reported by the Netatmo wind gauge itself (`max_wind_str`). The plugin has stored that reading all along; it now follows the configured wind unit like the other two values and is refreshed with every live cycle.
- The wind gauge in that card has a third needle for the day's strongest gust: thin, red and dashed, next to the solid needle for the current wind and the dashed one for the current gust. The scale grows to fit it.
- `[naws_windrose]`: where the wind comes from, how often, and how hard. One ray per compass direction (16 or 8), its length the share of readings, stacked by Beaufort class from the centre outwards; calm in the hub; main directions, mean, peak and calm share below, a legend, and a table for screen readers. Built from the raw ten-minute readings with one grouped query per period, cached as a transient. `period` (`7d`…, `year`, `all`), `from`/`to` for a fixed range, `measure` (`wind`, `gust`, `both`), `sectors`, `show`, `switcher`, `size`, `title`. Every period of the switcher is rendered on the server; the script only swaps panels and dresses the tooltips. Seven colours on a new Appearance tab.

### Fixed
- The compass directions are translated: the forecast in `[naws_live]` and `[naws_forecast]` showed a German visitor "ESE" where "OSO" belongs. The sixteen codes go through gettext now, in German and Norwegian.
- The frontend stylesheet and scripts carry the file's modification time in their version, so a changed file is fetched even when the plugin version stays the same — the admin assets have done this since 1.9.7. A visitor with a cached stylesheet no longer sees a new shortcode unstyled.

### Changed
- readme.txt now carries only the five most recent versions of the changelog and their upgrade notices; the full history since 1.0.0 lives here in CHANGELOG.md. WordPress.org truncates long changelog sections mid-line, which had left an orphaned string in the readme translation project.

## [1.9.11]

Fifteen records from the daily summary, this day in earlier years, the sun on its arc — and a colour scheme that lets the sidebar widget sit on a dark background.

### Added

- **A colour scheme for the sidebar widget.** `[naws_weather_widget]` was a white card whatever the sidebar behind it looked like, because its colours were literals in the stylesheet — the theme settings under Appearance never reached it. It now has three schemes: `light` (the card as it was), `dark` (the same card in dark colours, for a dark sidebar) and `transparent`, which draws no card at all: the text takes the sidebar's own colour and the lines and chips are a faint shade of it, so one setting fits a navy sidebar and a cream one alike. Chosen under Appearance → Sidebar widget, where the preview shows it on a dark ground, or per placement with `scheme="dark"` on the shortcode. Anything that is not one of the three names is light. A site that never chooses gets 1.9.10's markup byte for byte.

- **`[naws_records]` — fifteen records from the daily summary.** Hottest day, coldest night, warmest night, coldest day, largest daily range, warmest and coldest month, wettest day and month, longest dry and wet spell, strongest gust, longest frost period, heat wave and run of summer days — each with its date, as tiles or a table, since the first day with readings or for one year (`year="2025"`). The arithmetic is a pure class over the same daily rows `[naws_calc]` reads, with the same station and period logic; a tie goes to the earlier date, a month needs twenty days to compete, and a gap in the data breaks a run rather than bridging it.

- **`[naws_on_this_day]` — this calendar day in every earlier year.** Low, high, mean and rain, newest year first, with the day's record marked in each column. The running year is left out: its row is written at the end of the day.

- **`[naws_sunpath]` — the sun on its arc over the station.** An inline SVG with sunrise, solar noon and sunset, the part of the day already travelled drawn solid, and the sun where it stands; at night it sits below the horizon. Under it the day length, the change since yesterday, and the year's longest and shortest day at the station's latitude. Computed from the station's coordinates with PHP's own sun arithmetic, no script.

### Changed

- `NAWS_Climate::max_streak()` now derives from `longest_run()`, which also returns the dates; the numbers are unchanged. `NAWS_Database::get_daily_summaries()` hands out `gust_max` on request. The calculator's station and period helpers are public, so records and computed values can never disagree on which rows they looked at.

### Fixed

- **The purge button in the settings did nothing, and every admin page of the plugin threw `$ is not a function`.** Since 1.6.4 two handlers in `admin.js` stood behind the line that closes the jQuery block, where `$` does not exist: the script died there on every page, and the button under "Manual Data Purge" never got its click handler. One of the two handlers was dead weight anyway — the daily-summary button has had its own in the dashboard for a long time — and is gone; the other is back inside the block. Its sentences ("Bitte mindestens 30 Tage eingeben" and friends) were German literals in the script and now come from the plugin's translation like everything else, in German and Norwegian.

## [1.9.10]

A year of daily mean temperatures as a calendar grid under a new shortcode; the MAC addresses 1.9.9 put on every public page; and the two language files it shipped that WordPress never read.

### Added

- **`[naws_heatmap]` — a year of daily means as a calendar.** Twelve rows of months, thirty-one columns of days, one coloured tile per day, and a row of buttons to page through the years. What a curve makes you read, a grid lets you see: the cold fortnight in February and the hot week in July are shapes on the page rather than wiggles on a line.

  It reads the same column of the same table as the annual-average chart — `temp_avg` in `naws_daily_summary`, queried without a module filter. That detail matters more than it looks: the outdoor daily mean does not live under the outdoor module's MAC but on the base station's row, where `module_id` equals `station_id`. The chart never noticed because it never filtered; anything that does filter comes back empty.

  The ten colour stops are settings, under Appearance → Heatmap Scale, and values between two stops are interpolated so twelve and thirteen degrees do not collapse into one shade. They are anchored in Celsius even when the display is set to Fahrenheit: the colour comes from the stored value, the tooltip from the unit you chose.

  Where a day has no stored average but does have a minimum and a maximum, the tile shows `(min + max) / 2` — the definition climate series have used since the nineteenth century. It is not the same number as the stored average, though: across the 861 days that carry both, the two differ by 0.44 K on average and by 3.20 K at worst. The tooltip and the screen reader text therefore say which of the two a tile is showing.

  The grid is a `<table>` rather than a drawing, so the month column stays put while the days scroll sideways, and a screen reader reads "March, 14th, 8.2 °C" instead of "image". Colours are rendered server-side, so the map is complete without JavaScript; the wipe it builds in with is an addition, and it stands still for anyone who asked their system for reduced motion.

### Changed

- **The Norwegian that ships with the plugin is complete again.** Forty strings — the weekday, month and weather-condition names that first became translatable in 1.9.9 — were translated on translate.wordpress.org after the release and existed only there. A language pack carries them to installations that have one, but not to the `.mo` the plugin ships, and that file is what an installation reads until its pack arrives. Both catalogues now stand at 652 of 652.

  `docs/i18n/catalog/pull_glotpress.php` is new and does that round trip. It fills empty translations only: where both sides have a text and they differ it reports the difference and changes nothing, because a silent merge is exactly how 199 Norwegian sentences ended up in the German catalogue on wordpress.org.

- **The modules' MAC addresses are gone from the public page.** A `module_id` in this plugin is the MAC address of a Netatmo module, and it used to be written into every page that carries `[naws_live]` or `[naws_history]`: in the JSON data block as `MODULE4_INFO.id`, on every chart configuration, in the `data-module4`, `data-indoor` and `data-outdoor` attributes — and it came back out with every `admin-ajax.php` call the dashboard made. The reply carried it too: `naws_get_latest` passed each reading's whole database row to the browser, which included the row's `station_id`, the base station's MAC, on all thirty-odd readings per cycle.

  What travels now is a public reference: `outdoor`, `indoor`, `wind`, `rain` and `in-<slug>` per indoor module, built by `NAWS_Helpers::module_ref_map()` and resolved back on the server. The four fixed names are the vocabulary `[naws_value module="outdoor"]` has always spoken — `NAWS_Calc::module_id()` reads that table from `NAWS_Helpers` now instead of keeping a second copy of it, which is a duplication this plugin has already had to repair twice.

  `naws_get_chart_data`, `naws_get_daily_data`, `naws_get_history_data` and `naws_get_latest` still accept a `module_id`, so a page cached from before the update and the documented `NAWS_Chart` JavaScript interface both keep working; an uppercase MAC resolves too, which it did not always do. A reference that matches no module is now refused with a 400 rather than passed on as an empty filter — an empty filter means *every* module, so the request would otherwise have been answered with the whole station's readings.

  A reading in the reply is assembled field by field now instead of being merged from its database row, so the primary key, the insert timestamp and the `station_id` stay on the server. `tests/test-module-refs.php`, `tests/test-live-render.php` and `tests/test-ajax-module-ref.php` are new; the render tests fail on any MAC address appearing in the markup at all, whatever puts it there.

### Fixed

- **The two language files 1.9.9 shipped were never read.** `NAWS_Lang` was replaced by gettext in 1.9.9 and German and Norwegian travelled along as `.mo` files, so that an installation with a German interface would not find an English one the day the update arrived. WordPress rejected both files: `MO::import_from_reader()` verifies that the hash-table address sits directly behind the second index table, and the writer had put the file size there instead. A rejected catalogue produces no warning, no log line and no visible difference except that everything stays English.

  It went unnoticed because the test installation had a language pack from wordpress.org, which takes precedence and covered the gap. Norwegian has no pack, so a Norwegian installation of 1.9.9 reads English throughout.

  `tests/test-mo-files.php` is new and checks the header with the same arithmetic WordPress uses, rather than with a more forgiving reader of its own — that is the whole point, because a lenient reader is what hid this. It fails on the files 1.9.9 shipped.

- **Three sentences in the chart script were German whatever language WordPress was set to.** `assets/js/frontend.js` carried them as literals — the chart that failed to render, the period with no readings, the request that came back with an error code. Moving the interface to gettext in 1.9.9 did not reach them, because they were never in the PHP: an installation running in English or Norwegian showed them in German, and no setting changed that.

  They travel with the `nawsFrontend` config the script already receives on exactly the pages that load it. The HTTP status is substituted into a placeholder rather than appended, because where the number belongs in the sentence is a question of language: German puts it in brackets at the end, another language may not.

  The script keeps English defaults for the case where the payload does not arrive — a cached inline script from before this change, or the DOM fallback that runs when `wp_add_inline_script` was bypassed. They are filled in per key, so a payload carrying two of the three does not lose the third.

  `tests/test-frontend-i18n.php` is new and checks the mechanism rather than these three sentences: any string literal in `frontend.js` carrying a German umlaut fails it, so a fourth one added later fails too. It reads the shipped `.mo` files as well, because a translation that quietly failed to travel looks exactly like a translation that was never written.

- **`[naws_table]` printed a MAC address when it did not know the module.** The module column fell back to the `module_id` for a reading whose module is no longer in the modules table. Readings outlive the module they came from — removing a module leaves its rows in the database — so this was reachable, not theoretical. The cell stays empty now, the way the chart legend does.

- **A chart request without `group_by` wrote a PHP notice into the log.** `naws_get_chart_data` and `naws_get_daily_data` checked `$_POST['group_by'] ?? 'raw'` against the list of allowed values and then read `$_POST['group_by']` again without the fallback — so a request that left the parameter out passed the check and tripped over the second read. The plugin's own scripts always send it; anything else calling the endpoint did not have to.

- **Fourteen German and thirteen Norwegian strings had lost their translation in 1.9.9.** The table columns from 1.9.8 — time, module, parameter, average — and the card-order screen came through the migration with an empty `msgstr`, and three more had their English text reworded in 1.9.8, which makes them new strings that no old translation matches. A German reader with no language pack yet saw English column headings in a German interface. The texts were taken from the 1.9.8 language files rather than written afresh, so nothing changed wording that a reader had already got used to. German is complete again; Norwegian is at 612 of 652, the rest being the weekday, month and weather-condition names that first became translatable in 1.9.9.

  The tooling that builds the catalogue lives in the repository now, in `docs/i18n/` — it was outside it, which is why the gap was invisible. `merge_po.php` is new and does what `msgmerge` would: it carries the `.pot` into a translation, and it names what is still open and what fell away.

## [1.9.9]

Breaking, and marked as such — the way 1.9.7 marked the REST API key.

### Changed
- **The interface translates through WordPress now, not through the plugin.** Since 1.5.6 it went through `NAWS_Lang` and one PHP file per language — 720 key-string pairs that WordPress could not see. translate.wordpress.org counted six strings for this plugin: four `__()` calls and two headers. Nobody outside this repository could translate the interface, and no language pack was ever built for it.

  Every call site says what it means now: `naws__( 'sc_copy' )` became `__( 'Copy', 'xtx-integration-for-netatmo' )`, 774 of them across 25 files. The English text is the one that was already shipping — it was taken from `en.php` rather than rewritten, so nothing changes for a reader of the English interface.

  German and Norwegian are not lost. They were converted to PO files and go to translate.wordpress.org, where anyone can now add a language without touching the code.

- **A hundred and eight strings could not move to their call site.** Their key is assembled at runtime — `'crypto_' . $issue`, the label of a `[naws_calc]` entry, a weather state — so the scanner that builds the `.pot` would never find them there. They live in `naws_label()` in `includes/class-naws-labels.php`, one literal `__()` per key, which keeps them extractable and the lookup a closed set. A key it does not know returns an empty string, and each caller decides what to fall back to.

- **Twenty-four strings needed a context.** Five keys read "Rain" in English but not in German: `unit_rain` is *Niederschlag*, the weather state is *Regen*. Gettext keys on the English text alone, so both would have collapsed into whichever translation came first. `_x()` with the old key as its context keeps a distinction the key names used to carry for free.

- **<strong>Breaking</strong> — the plugin no longer has its own language setting.** The WordPress locale decides.

  It is worth saying what that costs and what it buys, because it is not a straight loss. The old setting was a single site-wide value for the front end and the back end at once, and in `auto` mode it read `get_locale()` rather than the reader's own language — so it could never give an editor a back end in one language and visitors another. A Norwegian running a site for English-speaking guests had to pick one.

  Site Language plus the per-user Language in the profile do exactly that, and for the theme and every other plugin at the same time rather than for this one. If you had the plugin set to a language other than your site's, set the site language instead, or your own user language if you meant only your own screen. The stored value is ignored, not migrated; nothing else in the settings is touched.

- **Weekday, month and weather-condition names are translatable.** They were two hardcoded arrays, German and English, chosen by an `if` — a Norwegian reader got English with no way to change that. They are ordinary translatable strings now, and the short date is a format string rather than a branch, so a locale that writes its dates the other way round can say so.

### Added
- **German and Norwegian travel with this release**, as `languages/*.mo` next to the new `.pot`. They are a bridge, not the destination: translations belong on translate.wordpress.org now, and WordPress.org builds the packs from there. But the pack for these strings holds almost nothing the day the update goes out — they are new and nobody has translated them yet — and an installation that had a German interface yesterday should not find an English one today.

  Shipping the files is not enough on its own, which is worth writing down because it looks like it should be: `load_plugin_textdomain()` stops at the first pack it finds and never looks in the plugin's own directory. This plugin already has a de_DE pack — the two header strings are translated — so that pack would win and carry nothing else. Both are loaded now, pack first: `load_textdomain()` keeps what is already in memory, so every string the pack carries stays as the pack has it, and the shipped copy answers only where the pack is silent. As the packs fill up these files stop being consulted, and a later release can drop them.

### Removed
- `includes/class-naws-lang.php` and `languages/{de,en,no}.php`. `NAWS_Lang::js_strings()` went with them: it had no callers. The JavaScript needs no separate arrangement — its strings were always handed over by `wp_localize_script()` from PHP, so migrating the PHP moved them too.

## [1.9.8]

### Changed

- **`Plugin URI` points at the plugin's own page now.** It named `www.frank-neumann.de/netatmo-wetter-plugin/`, which is a weather page carrying a short section about the plugin — the readings for Leipzig, a six-day forecast, a button. The plugin's actual home is `netatmo.frank-neumann.de`: what it does, how to install it, the shortcodes, the roadmap and a live dashboard to look at before installing anything. That is what the header is for, and it is what the "Visit plugin site" link in the plugins list opens.

  The directory page is deliberately not what it points to. WordPress.org asks that `Plugin URI` name the plugin's own site rather than its listing, and a header that points back at the directory tells a reader nothing they did not already have.

### Fixed
- **`[naws_table]` never worked.** The shortcode has been registered since 1.0, it is documented in the backend reference with all six attributes, the readme lists it among the ten shortcodes, and `frontend.css` carries the `.naws-table-wrap` and `.naws-table` rules it was styled with. The one thing missing was the file it includes: `templates/table.php` was never committed — `git log --all` has no record of it. Anyone who used the shortcode got an empty string back and two `include(): Failed to open stream` warnings in the log.

  The template renders what `NAWS_Database::get_readings()` actually returns rather than what one might assume: time, module, parameter and value, plus min and max when `group_by` names a bucket and the query therefore aggregates. With `group_by="raw"` there is nothing to average, so those two columns stay away instead of showing the value three times. Buckets of a day or longer drop the time of day from the timestamp.

  Found by rendering every shortcode against a live installation. It had been shipping broken for the whole life of the plugin, which is a good argument for the test that now renders it.

- **The table listed values that were never meant to be read.** Netatmo stores bookkeeping fields next to the measurements. `max_wind_angle` and `max_wind_str` have neither a name nor a unit in the plugin, so the table showed the raw key beside a bare number — `max_wind_angle | 226.59` says nothing to anyone.

  Without an explicit `parameters` list the shortcode now asks only for what it can present. The boundary is drawn by `get_all_parameters()` rather than by a list of exclusions in the template, which means one place decides, and it is the same place that supplies the labels. Restricting the query rather than the output also keeps `limit` honest — it counts rows the reader actually gets. Asking for one of these by name still returns it: an explicit request beats a default.

  Three parameters sat in the same position for the opposite reason. The daily minimum and maximum temperature and the hourly rain total are perfectly meaningful and were merely unnamed, so they are labelled now rather than filtered out.

- **The periods the reference recommends returned nothing.** `sc_table()` built its range with `strtotime( '-' . $period )`, and PHP does not read `24h` as a duration. `strtotime( '-24h' )` does not land yesterday — it lands *tomorrow*; `strtotime( '-30d' )` lands tomorrow as well, and `strtotime( '-365d' )` returns false. The start of the range thus sat behind its end, `BETWEEN` matched nothing, and the shortcode reported an empty station.

  The irony is that only the broken parse produced output: `365d` failed, `false` became `0`, and the range opened to everything — so the one example that appeared to work was returning the *oldest* hundred rows, not the newest.

  `NAWS_Helpers::period_start()` now expands the documented shorthand before the parser sees it, still accepts anything `strtotime()` understands, and refuses a start in the future. A period it cannot read falls back to the documented default of 24 hours rather than to the epoch — a range beginning at 0 silently answers with the wrong end of the data.

  A bare `m` is not a unit: it reads as minutes or months depending on who is looking. Write `months`.

- **The reference described a grouping the code has outgrown.** `year` is a valid bucket and was not listed, and any value that is not a bucket lists single readings rather than failing — worth saying, because that is how you ask for ungrouped output. The readme named four of the six attributes.

- **A schema change would never have reached anyone who updates through WordPress.** `NAWS_Database::install()` — which carries `dbDelta()` and the column migrations in `maybe_migrate()` — hung on `register_activation_hook()` alone, and that hook does not fire on an update. WordPress reactivates the plugin silently and says so in as many words in core: *"If a plugin is silently activated (such as during an update), this hook does not fire."*

  Until 1.9.7 that was almost harmless, because the plugin was installed by hand from a downloaded archive and everyone who did that also activated it. From 1.9.7 on it is in the directory, and the update button is the ordinary way to get a new version — which is precisely the path that skipped the migration. The next time `NAWS_DB_VERSION` moves, existing installations would have run new code against an old schema: a query against a column that is not there yet, failing loudly in one place and quietly returning nothing in another.

  `init()` now compares the stored schema version against the constant and runs the install routine when they differ. The comparison costs nothing — `naws_db_version` is an autoloaded option, it is in memory anyway.

  It sits at the top of `init()` because every line below it queries those tables. And it is deliberately **not** inside the `is_admin()` branch that the crypto migration lives in: a site whose admin nobody opens still renders shortcodes, and a shortcode reading a column that does not exist is exactly the failure this prevents. `upgrader_process_complete` would have been the other candidate and covers less — it never fires for WP-CLI or for a file swap on the server.

  Two simultaneous requests can both enter the branch. That is accepted rather than locked: `dbDelta()` and `maybe_migrate()` are repeatable, and a lock that got stuck would block the migration for good, which is the worse failure.

  The cron half of this was never at risk. The watchdog in `init()` already reschedules a missing or stale event on its own, so `NAWS_Cron::schedule()` not running on an update changed nothing.

## [1.9.7] – 2026-08-29

The first release published through the WordPress.org plugin directory. Everything the two `1.9.7-beta` pre-releases carried is in here, plus one permission check written after `beta.2` was cut. Anyone testing a beta is offered this as an ordinary update — `version_compare()` orders `1.9.7-beta.2` below `1.9.7`, so nobody is left stranded on a pre-release.

If you use the REST API, read **Changed** before updating: the key is accepted in the `X-NAWS-Key` header only from here on, and the old query-string form answers 401.
### Added
- **The order of the charts and of the live cards is a setting now.** The yearly comparisons came out in the order the template happened to print them — temperature, pressure, rain, humidity, then whatever indoor modules exist — and there was no way to say that rain matters more here than pressure. Both lists on *Live-Dashboard* are sortable now: pick a row up anywhere and drop it where it belongs, and the front end follows. The two lists sit side by side, because stacked they run to some thirty rows and nobody wants to scroll that far to reach the second one. Without a mouse the six dots take focus and the arrow keys move the row — the same reordering, at no cost in screen space.

  A saved order decides position, never membership. Every read matches it against what actually exists, so an id left over from a renamed module is passed over, and a chart the order has never heard of — a new indoor module, a card an update brings along — takes its place at the end instead of disappearing. That is the failure this had to avoid: an invisible chart looks exactly like a lost one.

  The card list shows what the dashboard actually draws. A card whose reading is switched off has no place to be sorted to, so it is not listed — and switching a whole module off takes all of its cards with it, right there while you click, without reloading the page. The rows stay in the form while hidden, which is what keeps a card's position: switch it back on and it returns where you put it, instead of reappearing at the bottom.

  The daily minimum and maximum are not in the list either, for the same reason: they are sub-rows of the temperature card and move with it. `buildLive()` promotes them to cards of their own only when the temperature card itself is switched off, and that is exactly when they appear in the list — offering two positions for one box is worse than offering none.

  Fixing that turned up an old discrepancy. The module-to-reading map in `templates/live.php` left out `Humidity_indoor`, so switching the base station off hid all of its readings except that one, which stayed on the dashboard with nothing around it. The map now lives in `NAWS_Helpers::module_param_map()`, complete, and both the template and the settings screen read it — a second copy is what let the two drift apart in the first place.

  The live cards are ordered rather than rebuilt. `buildLive()` still prints them in the order it always has and the grid lays them out along the saved list, which leaves the refresh path and the soft update untouched. The card list holds only what is really a box of its own on the page: the absolute pressure stands in for the relative one, the gust lives inside the wind gauge, the rain sums are sub-rows — none of them can be dragged, because none of them has a place to be dragged to. Showing and hiding cards stays where it was, with the module toggles; the sort list shows that state but does not duplicate the switch.

- **Admin stylesheet and script carry their modification time in the URL.** Both hung on `NAWS_VERSION` alone, which only moves at a release. Change a stylesheet between two releases and the URL stays what it was, so the browser serves the copy it already has — the change sits on the server and is nowhere to be seen, which is a fine way to spend an afternoon debugging a layout that was correct all along. `NAWS_Admin::asset_version()` appends `filemtime()`. Every release ships new files with new timestamps, so nothing is cached less aggressively than before.

- **The encryption speaks up when it does not work.** `NAWS_Crypto::encrypt()` returned the plaintext on failure so the credentials would not be lost — the caller could not tell that from the return value and wrote an unencrypted secret into `wp_options`, which only `error_log()` ever heard about. That was precisely the one outcome the class exists to prevent: its key lives in `wp-config.php`, its ciphertext in the database, so a dump on its own is not enough.

  A failed encrypt now writes nothing at all. The value already stored stays as it is, the rest of the save runs through, and a notice says the entry was not accepted. Nothing is blocked — the capability check is a prediction and must not bar anyone for whom it would in truth have worked.

- **The admin shows the state of the encryption**, including when it is fine. A tile of its own next to the polling display, and on the settings page one notice per finding: a missing openssl extension, a missing aes-256-gcm, an `AUTH_KEY` that is still the sample value from `wp-config-sample.php`, and changed WordPress salts.

  The placeholder was the least conspicuous of the four: `defined( 'AUTH_KEY' )` is true for it as well, so it did not take the emergency route but the regular one — and derived the key from a phrase that sits in every WordPress archive. The *translated* phrase from a localized `wp-config-sample.php`, which is long enough to pass for a real key otherwise, is now recognized too.

- **A fingerprint of the key** beside the ciphertext, so a salt change is recognizable as one. When the salts are renewed, every decryption fails, and until now the plugin stopped working without an explanation. The comparison needs no ciphertext at all and therefore sits in the state display rather than in the decryption. It is recorded when a secret is stored, not when one is merely encrypted: saving the credentials would otherwise move the fingerprint along while both tokens still lie under the old key. Whoever updates only after a change has no fingerprint to compare against — then nothing is claimed and nothing is said, and that one constellation stays unexplained. It is the price of a state display that needs no ciphertext.

- **`migrate()` sets the done flag only when it is true.** It used to carry the version number even when not a single field could be encrypted.

- **`[naws_calc]` — one shortcode for every computed value.** Twenty-seven of them, in four kinds, and the kind decides which attributes apply. Fourteen *instant* values read the latest measurement or the location: dew point, apparent temperature, wet-bulb temperature, heat index, thermal sensation, CO₂ rating, wind compass, sunrise, sunset, day length, moon phase and illumination, next supermoon, next lunar eclipse. Seven *day classes* count and streak over the daily table — ice days, frost days, summer days, hot days, tropical nights, heating days, cooling days — with `mode="count|streak|max_streak"`. Five *sums* aggregate it: heating and cooling degree days, growing degree days, the grassland temperature sum and the date the growing season started. One *index*, the SPI.

  The single most important rule in it is that "nobody measured this" and "it happened on zero days" must never look alike. A row in the daily table exists as soon as any column carries a value, so a stretch of days with only a pressure reading would otherwise produce a confident "0 frost days". Every value that reads the daily table declares the columns it actually needs, and a period whose rows never carry them gives the fallback, not a zero.

  `note="1"` appends how much of the period really carries data — `31 (from 230 of 230 days)` — because a frost-day total means something different over a complete year than over a year with a three-week gap in it.

- **The Standardized Precipitation Index**, `[naws_calc value="spi" months="1|3|6|12"]`. It fits a gamma distribution to every window of that length in the record and reports where the newest one falls, as a standard normal deviate. Two departures from the textbook are documented at the function: the windows are pooled across the calendar rather than grouped by end month, because the classic form needs decades before any single month has a sample worth fitting; and it computes from two complete years rather than the customary thirty. The documentation page states the reference length with the installation's own numbers and says plainly that below about thirty years the index is a tendency rather than a measurement.

  Months are only counted when every one of their days carries a rain reading. A month missing three days is not a drier month, it is an unknown one, and feeding it to the fit would turn a gauge outage into a drought.

- **The header bar is a setting now.** The dark bar above the live widget, above both forecast variants and above the history block reached that color by three different routes: one read `--ink2`, which the inline CSS fed from the *dark text* color, and the other two carried `#2d5252` as a literal. So the only way to recolor a header was to change a text color — which repainted text elsewhere and still left two of the four bars standing. All four now read `--naws-header-bg` and `--naws-header-text` from *Appearance → Basis-Theme*, and the muted meta lines derive from the text color instead of being fixed white. Defaults are exactly what those bars painted before; anyone who had bent *dark text* to reach the bar keeps that shade, it is carried over to the new key once.

- **A font setting, listing only fonts the page already serves.** *Appearance → Basis-Theme* offers the families declared in the theme's `theme.json`, those installed through the WordPress font library, those Elementor actually enqueued, and the generic stacks — plus a free-text field for anything else. The plugin still loads no font file of its own: an external font request would be a disclosure matter at WordPress.org, and a family nobody enqueued would simply fall back in the browser and make the setting a lie.

  Elementor deliberately does not go through its own font catalogue. That lists more than 1600 families, nearly all Google Fonts it fetches only where a widget uses one; what it really put on the page is recorded in the active kit's compiled CSS. Uploaded Pro families are read too. Both paths are guarded — no Elementor, no reading.

  A stored slug the list no longer knows falls back to inheritance rather than writing a dangling family into the stylesheet, and the free-text field takes a font family and nothing else: anything carrying a semicolon, brace or parenthesis is discarded whole rather than trimmed into something that still runs.

- **Three settings for the degree-day limits** — heating limit, room temperature, cooling limit — because they depend on the country (Germany 15 °C per VDI 2067, Austria and Switzerland 12 °C) and would otherwise have to be repeated at every shortcode.

### Changed
- **Breaking: the REST API key is accepted in the `X-NAWS-Key` header only.** It used to be read from `?api_key=` as a fallback, and the documentation page advertised that form with a ready-made example URL containing the live key. A secret in a query string is written down by access logs, by the `Referer` header, by browser history and by every proxy and CDN in between; RFC 6750 §5.3 makes the same point about bearer tokens, and every route here is `GET`, so that parameter was always a query string. Calls of the older form now answer `401`. The admin documentation, the FAQ and all three translations were rewritten to match.

- **The cron settings and the cron log now explain what WP-Cron does not do.** WordPress cron runs on page views: without visitors there is no fetch, the night mode setting has nothing to suppress, and the readings show a gap that the daily summary later fills in. Both screens now say so and name the remedy — `DISABLE_WP_CRON` plus a real server cron on `wp-cron.php`.

### Fixed

- **`readme.txt` advertised five shortcodes and documented six; ten are registered.** The feature list said "5 Shortcodes", the shortcode section then listed six, and `add_shortcode()` runs ten times. `[naws_current]`, `[naws_table]`, `[naws_weather_widget]` and `[naws_weather_icon]` had no entry at all — four working features that nobody reading the plugin page would have known existed.

  The count and the list are now both taken from the code. Recount with:

  ```
  grep -rho "add_shortcode( *'[a-z_]*'" includes/ | sort -u | wc -l
  ```

  This lands in the next release. The 1.9.6 package currently under review at WordPress.org still carries the wrong figures.

- **A five-second hiccup at Netatmo cost a whole ten-minute polling cycle.** `getstationsdata` answers `HTTP 503` with error code 27 and a `Retry-After: 5` header when the service is briefly out of breath — caught in the cron context of the reference installation on 2026-08-22, and visible in its log for days before that: bursts of one to three cycles, several times an hour, heaviest overnight. Thirty-five failures in thirty-one hours, and every one of them a red row in the cron log with a data gap behind it.

  The server says exactly when it will be back, and the plugin threw that away. `refresh_access_token()`, against the very same host, has always knocked three times before giving up; the data path knocked once. That asymmetry was the bug — Netatmo's hiccup is not something this plugin can fix, but treating it as a final answer was. A transient answer is now repeated up to three times, waiting as long as `Retry-After` asks. Nothing is invented: a server asking for longer than fifteen seconds is not shortened to fit but left to the next cycle, and an expired token still takes the refresh path rather than eating a retry.

  The decision itself is a pure function, `NAWS_API::retry_delay()` — response state in, wait or give up out, no clock and no options — so the rules about what counts as transient are testable without a network. Only 5xx, a dead connection, and code 27 qualify. A bad token, a rate limit and a malformed request are final, because asking again would only cost time and blur the log.

  Measured on the reference installation the same morning: seventeen missed ten-minute slots between midnight and 08:00, none at all between 09:00 and 12:00 — with one 503 in that window, at 11:00:26, whose cycle finished five seconds later as `Sync OK` instead of a red row.

  `get_measure()` reads through the same decision. That path feeds the daily summary and the historical import, where giving up costs a day of a module rather than a single reading, and where a 503 answering with an HTML page used to surface as `Invalid JSON response`.

- **An error without an error code was handed back as an empty result.** Both API methods asked whether Netatmo had sent an error *code*; a body carrying `error` but no `code` therefore fell through to `return $data['body'] ?? []`, turning a failure into an empty device list or an empty measurement series — which the callers read as "nothing to save". Netatmo always sends the code, so this was never observed, but the check now gates on the error key itself and prints `?` where a code is missing.

- **The cron log could not tell an outage from a bad token.** `get_stations_data()` reported Netatmo's error *message* and discarded the error code and the HTTP status, so `Sync failed: Service temporarily unavailable` was all one had to go on — enough to see that something broke, not enough to say what. The message now carries both: `Service temporarily unavailable (Netatmo code 27, HTTP 503)`.

- **The sidebar widget never named its location.** In automatic mode the name came from the geocoding API, which cannot supply it: that endpoint searches *by name*, and it was being handed coordinates. Measured against the live service, `?name=51.35,12.37` answers HTTP 200 with `{"generationtime_ms":0.18763542}` and no results key at all, while `?name=Leipzig` returns Leipzig — Open-Meteo has no reverse geocoding, so the call spent a five-second timeout to always fall through to the placeholder word `Station Location`, which then travelled into the forecast cache and showed up in the footer as if it were a place.

  The name now comes from Netatmo, which sends the station's city and country with every sync. The plugin was reading that same object already and keeping only the coordinates. No second external service, and nothing new to declare.


- **The time in that footer looked like a clock and stood still.** It was the moment the forecast was last fetched, and the forecast is cached for three hours — so the same `HH:MM` sat next to the location for hours at a time. It now shows the newest measurement from the station, which moves with the ten-minute rhythm the values above it already follow.
- **A server without the openssl extension died on the first read of a token.** `openssl_decrypt()` is an undefined function there, so reading a stored secret ended the request with a fatal error instead of returning one — and since the cron watchdog runs in the frontend as well, that reached visitors, not only the administrator. The function now checks for the extension itself and answers with the same failure value a failed decryption gives, which is what lets the site stay up long enough for the warning in the admin to be read at all.

- **An unauthenticated request could turn a 401 into a fatal 500.** `?api_key[]=x` reached `hash_equals()` as an array — `empty()` waves a non-empty array through — and PHP answered with a `TypeError`. It was the query parameter's doing, not the header's: `WP_REST_Request::get_header()` joins its values and always returns a string or null. Dropping the parameter closes the path, and the comparison now refuses anything that is not a string.

- **The apparent temperature ignored wind chill.** `feels_like()` computed Steadman's formula at every temperature. It now runs three regimes: wind chill below 10 °C with wind above 5 km/h, the heat index from 27 °C with humidity above 40 %, Steadman in between. In cold wind the displayed value changes — sometimes colder, sometimes warmer, since the two formulas cross.

- **The heat index was computed outside its domain.** Rothfusz's regression is a fit for hot, humid conditions and returns nonsense below about 25 °C: at −5 °C and 80 % humidity it produced 103.9 °C. The infobar had always gated it; the new catalogue had not inherited that. It is now gated in one place both callers use.

- **The next supermoon, the next lunar eclipse and the next full moon were dated in German** regardless of the language setting — a fixed `d.m.Y – H:i` plus the word "Uhr", in a plugin that ships a complete Norwegian translation. All three now use the site's own date and time format through `wp_date()`, the same route the start of the growing season already took.

- **The plugin now uses the theme's font throughout, and the charts finally do too.** Most of it always inherited the surrounding font; two places did not. `[naws_current]` carried a hardcoded system stack in the `--naws-font` variable, and — more visibly — every chart asked `document.documentElement` for its font. That is `<html>`, which most themes never style, so the axis labels, tooltips and legends came out in the browser default while the page around them was the theme font. On a Twenty Twenty-Five site with Manrope, all eleven charts on a page rendered in Times New Roman. The `|| 'sans-serif'` fallback never caught it, because the browser default is a perfectly valid value.

  Charts now read the font from the widget's own element, so they match the card they sit in even inside a section with its own typography. The compass letters in the live dashboard lost their hardcoded `sans-serif` for the same reason. `--naws-font` stays a variable, so overriding it is still one line: `.naws-wrap { --naws-font: Georgia, serif; }`.

- **An uppercase MAC address in `[naws_value module="…"]` matched nothing.** The shortcode kept its own copy of the alias table (`outdoor`, `indoor`, `wind`, `rain`) and lower-cased the alias for the lookup while passing a MAC address on with its original case. There is now one table, in `NAWS_Calc`, and both shortcodes resolve modules through it.

- **An emptied degree-day limit field silently stored 0 °C.** `floatval('')` is `0.0`, which the inline clamp then treated as a deliberate setting rather than as "use the default".

### Security

- **The OAuth return route ran without a permission check.** `handle_oauth_callback()` hangs on `admin_init` and takes Netatmo's redirect — `?page=naws-settings&code=…&state=…`. It exchanged the code for an access and a refresh token, wrote both into `wp_options` and started a synchronization, and it did all of that for whoever happened to be logged in.

  The OAuth state was verified, and it does what a state is for: it proves the request belongs to a flow started on this site. It says nothing about *who* is following the redirect, and Netatmo returns the code to one fixed URL. `current_user_can( 'manage_options' )` now stands at the top of the method — before the state is read, not after, so a request without the capability cannot consume the pending authorization and make the administrator's own attempt fail.

  Raised by the WordPress plugin review team.

- **The state check had a second way in that nothing produced.** When the state did not match, the value was also accepted as `wp_verify_nonce( $state, 'naws_oauth' )`. No line in the plugin ever created that nonce — an acceptance path without a producer, left behind as backwards compatibility. Its cost was structural rather than exploitable: it turned one plain condition into a compound one whose failing branch let the request continue instead of ending it. The check is a single conjunction now, and a state that does not match ends the request.

  What replaces it for the scanner is a `phpcs:ignore` on the two `$_GET['code']` reads that names the OAuth state as the origin proof — a nonce cannot ride along on a redirect that a third party sends.

- **The REST API key page handled its form without asking who was sending it.** `admin/views/rest-api-docs.php` creates and revokes API keys and saves the rate limit on POST, and it verified the nonce for that — but a nonce says the form came from this site, not that whoever submitted it may act. Nobody without `manage_options` could reach the page: it is registered through `add_submenu_page()` under that capability, and the view is only ever `include`d from that locked callback. So this closed nothing that stood open. It is the pattern the review team's finding warns about all the same, and the check now stands in the condition ahead of `check_admin_referer()`, where a request without the capability neither acts nor spends the nonce.

- **`tests/test-oauth-callback.php`** covers both: a call without `manage_options` exchanges nothing, syncs nothing and leaves the stored state in place; an expired, a mismatched and a legacy-nonce state are each rejected; and the ordinary flow still connects.
## [1.9.6.2] – 2026-08-23

The upload of 1.9.6.1 was rejected by the automated scan at WordPress.org with a
single error: `Tested up to: 7.0` is behind the current WordPress release, and a
plugin that lags there is excluded from search results. This release is 1.9.6.1
with that one header corrected. No code changed.

### Fixed
- **`Tested up to` now reads 7.1**, in `readme.txt` and in the plugin header. The
  1.9.6 tag this maintenance line was cut from still said 7.0; the value had
  already been raised on `main` after 1.9.6 was submitted, so the correction
  existed but had never reached the package under review.
## [1.9.6.1] – 2026-08-23

A single security fix on top of 1.9.6, cut from the 1.9.6 tag so that the
package under review at WordPress.org changes by as little as possible.
Everything else in progress stays on `main` and ships with 1.9.7.

### Security

- **The OAuth return route ran without a permission check.** `NAWS_Admin::handle_oauth_callback()` hangs on `admin_init` and takes Netatmo's redirect — `?page=naws-settings&code=…&state=…`. It exchanged the code for an access and a refresh token, wrote both into `wp_options` and started a synchronization, and it did all of that for whoever happened to be logged in.

  The OAuth state was verified, and it does what a state is for: it proves the request belongs to a flow started on this site. It says nothing about *who* is following the redirect, and Netatmo returns the code to one fixed URL. `current_user_can( 'manage_options' )` now stands at the top of the method — before the state is read, not after, so a request without the capability cannot consume the pending authorization and make the administrator's own attempt fail.

  Reported by the WordPress plugin review team.

- **The state check had a second way in that nothing produced.** When the state did not match, the value was also accepted as `wp_verify_nonce( $state, 'naws_oauth' )`. No line in the plugin ever created that nonce — an acceptance path without a producer, left behind as backwards compatibility. Its cost was structural rather than exploitable: it turned one plain condition into a compound one whose failing branch let the request continue instead of ending it. The check is a single conjunction now.

  What replaces it for the scanner is a `phpcs:ignore` on the two `$_GET['code']` reads that names the OAuth state as the origin proof — a nonce cannot ride along on a redirect that a third party sends.

- **`tests/test-oauth-callback.php`** covers both: a call without `manage_options` exchanges nothing, syncs nothing and leaves the stored state in place; an expired, a mismatched and a legacy-nonce state are each rejected; and the ordinary flow still connects. Eleven checks, six of which passed before the fix.

## [1.9.6] – 2026-08-17

### Changed
- **The plugin no longer prints any inline `<script>` block.** The boot routines for `[naws_live]` and `[naws_history]` were the last two, and they existed for a reason: 1.9.3 moved them into `wp_footer` output because `wp_add_inline_script()` is silently dropped on some installations, which left every chart blank with no error to go on. The workaround fixed that symptom but reintroduced exactly the pattern the plugin guidelines ask about, and it would have been the first thing a reviewer noticed.

  Both routines now ship as ordinary registered files — `assets/js/live-boot.js` and `assets/js/history-boot.js` — enqueued through `wp_enqueue_script()` with `naws-frontend` as a dependency, so Chart.js is loaded before either runs. This is a better fix than the one it replaces: a registered file cannot be dropped the way an inline fragment can, so the original 1.9.3 bug is addressed at its root rather than routed around.

  The per-widget payload still travels in the non-executable `<script type="application/json">` element beside each widget. Those elements now carry a `data-naws="live"` or `data-naws="history"` attribute, and each boot file collects its own by that attribute and reads the widget id from the payload. That removes the last thing the old inline block was needed for — a PHP value interpolated into JavaScript — and it means any number of shortcodes on one page boot from a single copy of the file, where previously each occurrence printed its own script block.

  The JavaScript itself is byte-for-byte the code that ran before; only the surrounding function wrapper is new.

## [1.9.5] – 2026-08-17

Compliance pass against the eighteen WordPress.org plugin directory guidelines. Nothing here changes what the plugin does; it changes what it discloses, what it identifies itself as, and what it ships alongside the code.

### Fixed
- **The User-Agent sent to MET Norway named a repository that does not exist.** Two of the five outgoing forecast requests advertised `github.com/naws-plugin` — a 404. MET Norway's terms of service require a User-Agent that identifies the client and offers a way to reach whoever runs it, precisely so they can get in touch before restricting a misbehaving one; an address nobody can open satisfies neither half. The remaining three requests named no contact at all, and the geocoding lookup in automatic mode sent no User-Agent whatsoever.

  All five now go through one `NAWS_Forecast::user_agent()` and send `XTX-Integration-for-Netatmo/<version> (+<site address>)`. The site's own address is the useful contact here: to MET Norway every installation is a separate client, and a plugin homepage would not reach any particular one of them.

- **The Netatmo privacy policy link in the readme was dead** (`netatmo.com/en-us/legal/privacy-policy`, 404). It now points at `legals.netatmo.com`, and the entry gained the API terms of service link the other two services already had.

### Changed
- **The bundled JavaScript libraries now declare their source.** `assets/vendor/chart.umd.min.js` (Chart.js 4.5.1) and `assets/vendor/chartjs-adapter-date-fns.bundle.min.js` (3.0.0) ship as minified distribution builds. Guideline 4 requires that minified code be accompanied either by its source or by a readme link to the source and the build tooling, and neither was present. A new `== Third-Party Libraries ==` readme section names both libraries, their versions, their MIT licenses, the exact release tags and the repositories. Linking is the route the guideline explicitly allows, so no unminified megabyte was added to the package.

- **A dangling source map reference was removed** from the end of `chart.umd.min.js`. It pointed at `chart.umd.min.js.map`, which has never been part of the package, so every browser that opened developer tools on a page with a chart requested a file that was not there.

- **Two undisclosed uses of the Open-Meteo geocoding API are now documented.** `geocoding-api.open-meteo.com` is a different host from `api.open-meteo.com` and had no entry of its own. It is contacted in manual location mode with the city or postal code from the settings, and — this was the less obvious one — once in automatic mode with the station's coordinates, to resolve the place name shown above the forecast.

- **The Netatmo entry no longer understates what is sent.** It said "OAuth tokens, station/module IDs". The Client ID and Client Secret of the Netatmo application go to the token endpoint as well, and a historical import is a further occasion on which the service is contacted. Both are now stated.

- **The shipped `LICENSE` file is GPL v2, matching the declared license.** The plugin header, `readme.txt` and `README.md` all state "GPLv2 or later" while the file next to them carried the GPL v3 text. Distribution under v3 is something "or later" permits, so this was never a licensing conflict — but a package whose license file contradicts its own header invites exactly the question nobody wants to answer during review. The declaration is unchanged; only the file now agrees with it.

## [1.9.4] – 2026-08-17

### Changed
- **The v1.4 column migration no longer builds its SQL from variables.** `NAWS_Database::maybe_migrate()` looped over a hardcoded array of column names and definitions and concatenated both into the `ALTER TABLE` statement. The values never came from anywhere but that array, so nothing was ever injectable — but static analysis cannot see that. Plugin Check's `PluginCheck.Security.DirectDB` sniff traces each query parameter back to its assignment, arrives at the `foreach`, and reports `Unescaped parameter $col used in $wpdb->query()`. A comment saying the array is hardcoded convinces a reviewer, not a scanner, and the WordPress.org review queue runs the scanner.

  Each `ALTER TABLE … ADD COLUMN` is now written out in full as a literal. No identifier is interpolated from a variable, so there is no parameter left to trace. Verified against Plugin Check 2.1.0's own PHPCS ruleset: one warning before, none after.

- **The same migration ran nine schema queries where two suffice.** Each of the eight columns was probed with its own `SHOW COLUMNS … LIKE`. The column list is now read once with a single `SHOW COLUMNS` and checked in PHP. This runs on plugin activation and upgrade only, so it was never a performance problem — it is simply eight round trips that had no reason to exist.

## [1.9.3] – 2026-08-16

### Fixed
- **The history charts rendered nothing at all on some installations.** `templates/history.php` handed all three of its payloads — `NAWS_HIST`, `ALL_CHART_DEFS` and the entire chart script — to `wp_add_inline_script( 'naws-frontend', … )`. On setups where that call is silently dropped, none of the fragments reached the page: `naws-frontend-js` was present in the markup, the JSON blobs and the boot code were not, and every canvas stayed blank. There was no error and no warning — the shortcode simply produced an empty widget.

  `templates/live.php` already worked around this in 1.7.0 with a `<script type="application/json">` data element plus a `wp_footer` script block. The history template now uses exactly the same pattern: the chart definitions moved into the JSON container as `DEFS`, and the chart script is emitted on `wp_footer` at priority 20, after `wp_print_footer_scripts()` has printed Chart.js. A `_nawsHistBoot_<widget-id>` guard keeps several `[naws_history]` shortcodes on one page from booting each other twice.

- **Hiding a year from the enlarged chart left the small chart's button looking active.** `toggleYear()` rebuilt the legend it was clicked in and the modal legend — which, for a click inside the modal, meant rebuilding the same container twice and never the one in the card. The chart in the card did drop the year, so the card showed a button marked active for a year that was no longer plotted. Both legends are now rebuilt unconditionally, and the unused `legendId` parameter is gone.

### Changed
- **The year buttons sit below their chart instead of beside the title.** They shared the header row with the chart title and the expand button, so they were confined to whatever horizontal space those two left over — a narrow column in the middle of the card. For a station with a decade or more of records the buttons ran past the right-hand edge instead of using the width available to them.

  `.naws-hc-legend` moved out of `.naws-hc-bar` to below the `<canvas>` in all six chart blocks, and is now a full-width wrapping flex row (`width:100%`, `flex-wrap:wrap`, centred). Measured with 20 years of history at a 744 px viewport, every legend is exactly the card's inner width with no horizontal overflow, wrapping over two rows (four for the rain chart, whose buttons carry the annual total). The enlarged chart view follows the same layout, capped at `max-height:26vh` with its own scroll so a very long history cannot push the chart off screen.

  Both legend rules carry an explicit `box-sizing:border-box`; the plugin stylesheet sets none globally, and without it the modal legend overran its box by its own padding.

- The chart title now shrinks and wraps (`flex:1 1 auto; min-width:0`) rather than forcing the header row wider.

## [1.9.2] – 2026-08-15

### Fixed
- **Errors made the plugin poll the API harder instead of easing off.** After three consecutive failures the fetch interval is meant to double. It was computed as `min(interval × 2, 60 minutes)`, and that cap sits below two of the intervals the settings offer: at 120 minutes the backoff halved the interval, and at 60 minutes it did nothing at all. The cap is now 120 minutes — the longest schedule that exists — and the result can never fall below the configured interval. When there is nothing longer to back off to, that is now stated in the log instead of being silently ignored.

- **The backoff interval could land on a schedule that was never registered.** The doubled value was rounded *down* to a known schedule, so a 20-minute interval backed off to 30 rather than 40. Rounding now goes up, to 60 in that case, and the timestamp and the schedule key are derived from the same number instead of being computed separately.

- **A cron interval that is not on the list stopped polling entirely.** The field accepted any number from 5 to 1440, but only 5, 10, 15, 20, 30, 60 and 120 minutes exist as WP-Cron schedules. Saving 45 handed `wp_schedule_event()` an unknown key, which fails without a word — leaving the site with no fetch cron until the setting was changed again. The field is a dropdown now, and any stored value is snapped to the nearest schedule on the way in.

- **Night mode stopped reducing anything as soon as the API had trouble.** The decision to skip a run was measured from the last *successful* sync. During an outage that timestamp stops moving, so the skip never triggered and the plugin polled at full rate through the night — exactly when easing off matters. It is measured from the last attempt now, successful or not.

- **The dashboard reported a stale sync during normal night operation.** The staleness warning fires after three times the configured interval, but night mode deliberately runs at twice that. A single late cron run — normal for WP-Cron — was enough to raise a warning for a perfectly healthy site. The threshold now scales with night mode.

### Changed
- **Local day boundaries follow the timezone configured in WordPress.** Night mode, the daily summary, the history importer and the manual day fetch all had `Europe/Berlin` compiled in, while the dates they were compared against came from `wp_date()`, which uses the site timezone. On any site not set to Berlin the two disagreed: the night window fell on the wrong hours and daily summaries could be cut at the wrong midnight. All of them now go through one `naws_timezone()` helper.

- The night mode description no longer explains the error backoff. Backoff applies whether night mode is on or off, and describing it on the night mode checkbox suggested that switching the checkbox off would switch the backoff off too. It has its own note under the interval setting.

### Added
- `tests/test-cron-polling.php` — 48 cases covering interval normalisation, the backoff arithmetic and the night-mode skip, including a simulated night with a late-firing cron.

## [1.9.1] – 2026-08-14

### Changed
- **The settings screen has been reorganised.** It used a two-column grid where every row grew as tall as its tallest panel. The connection card is short and the general settings panel is long, so the first row left 561 px of empty space beside the connection card — and the forecast panel, being the third item, started below all of that in the left column with its whole right side empty. Roughly 2180 px of a 3088 px page was blank, and the forecast settings sat near the bottom.

  The connection card now spans the full width, and the settings below are split into five panels assigned by hand to two columns: *Language & station*, *Operation* and *Units* on the left, *Forecast* and *Weather icon* on the right. The forecast panel now begins at 737 px instead of 1389 px, and the page is 2491 px instead of 3088 px.

- **One save button instead of three.** All settings except the API credentials now live in a single form. The credentials keep their own form and their own button, which is also what keeps the client secret out of the rest of the page.

- The *General settings* panel no longer contains a subsection with the same name; the operational settings are grouped under *Operation*. The weather-icon thresholds have their own panel rather than being appended to the forecast settings. Inline styles on this screen moved into stylesheet classes.

### Fixed
- **Every save wrote every setting back, defeating the merge semantics added in 1.7.0.** Each of the three forms carried hidden mirror copies of the fields it did not own — the workaround from before 1.7.0, left in place after the fix that made it unnecessary. Because of it, saving the units also rewrote the forecast settings, the credentials and the icon thresholds from whatever values the page happened to be loaded with. Anyone editing settings in two browser tabs could silently lose the older tab's changes. The mirrors are gone; a save now touches only the fields actually shown in that form.
- **The decrypted Netatmo client secret was rendered into the page three times.** Once in its own password field, which is necessary to edit it, and twice more as hidden mirror fields in the other two forms, which was not. It now appears exactly once, and it is no longer submitted when saving unrelated settings.

## [1.9.0] – 2026-08-14

### Added
- **The sidebar widget has an adjustable width.** It was fixed to the 250 px column it was drawn against; it can now be set anywhere between 250 and 500 px, either once in *Appearance → Sidebar widget* or per placement through the new `width` attribute: `[naws_weather_widget width="400"]`. Values outside the range are pulled to the nearer bound rather than rejected, the same way `days` already pulls 4 to 5.

  The contents scale with it rather than the frame merely stretching: at 500 px the weather icon is 96 px instead of 64, the temperature 44 px instead of 32, and the forecast icons 40 px instead of 28, all continuously in between. The width is applied as a maximum, not a fixed size, so a widget set to 400 px placed in a 280 px column shrinks to fit instead of overflowing it. Browsers without container query support fall back to exactly the 1.8.x layout.

### Fixed
- **The widget's weather icon did not move.** The icon at the head of the sidebar widget is that widget's statement — the animated one, as designed. In the 1.8.0 implementation it was rendered through the same call as the small forecast icons, which are deliberately still, and inherited their frozen state: the sun did not turn, the rain did not fall. It now animates. The forecast icons in the widget, in `[naws_forecast]` and in the dashboard strip stay still, which is intentional — moving pictures beside numbers pull the eye off the numbers.

  The cause was that only two of the three sensible icon variants existed. `NAWS_Weather_Icons` now offers `render_head()` alongside `render()` and `render_inline()`, and all three share one private implementation, so wrapper and animation are separate switches instead of one.

## [1.8.3] – 2026-08-13

### Fixed
- **The Norwegian interface was only half translated.** Norwegian was added in 1.6.0 with 326 keys; the file has since grown to 612, and every string added after that point stayed in English. A Norwegian user saw Bokmål and English side by side — often within a single screen, since the newer areas (forecast, REST API documentation, shortcode reference, live dashboard settings) were entirely untranslated while the surrounding chrome was not. All 272 missing strings are now translated, following the terminology already established in the file: *nedbør*, *lufttrykk*, *luftfuktighet*, *vindkast*, *støynivå*, *diagram*, *24t*.

  36 values remain identical to English on purpose: the product name, API terms (`Client ID`, `Client Secret`), shortcode attribute names that must stay literal (`title`, `refresh`), month abbreviations that are the same in Norwegian, words Norwegian shares with English (*Status*, *Type*, *Live*, *Total*, *Storm*, *Min*, *Alias*), the CO₂ symbol, the icon-set style names that are English in every language, and `time_suffix`, which is empty because Norwegian has no equivalent of the German "Uhr".

  Verified mechanically as well as by eye: all three language files carry the same 612 keys with no duplicates, and every `printf` placeholder, HTML tag, entity and `[naws_*]` shortcode name survives translation intact.

## [1.8.2] – 2026-08-13

### Fixed
- **The shortcode reference in the backend described the wrong shortcodes.** All three language files carried a leftover block of four `sc_*_desc` keys that duplicated entries defined earlier in the same array. Because a later key wins in a PHP array literal, the short, older wording silently overrode the detailed descriptions — and `sc_history_desc` had drifted furthest, describing `[naws_table]` ("historical data in a styled table") on the documentation entry for `[naws_history]`, which is the annual comparison chart. The duplicates are gone and the detailed descriptions, the ones that match the attribute lists printed beside them, are now the ones displayed.

### Security
- `$_POST['naws_appearance']` is sanitized on the superglobal itself rather than through an intermediate variable. The behaviour is unchanged — `map_deep( …, 'sanitize_text_field' )` ran before and runs now — but neither PHP_CodeSniffer nor the plugin review scanner tracks sanitization across an assignment, so the previous form read as unsanitized input to both. This is the same class of finding the review team raised in earlier rounds.
- The `phpcs:ignore` on the `$_FILES` entry now also covers `InputNotSanitized` and states why the array is passed to `wp_handle_upload()` whole.
- A `phpcs:disable` block in `class-naws-ajax.php` re-enabled fewer sniffs than it disabled, leaving `PreparedSQLPlaceholders.ReplacementsWrongNumber` switched off for the remainder of the file. Both lists now match.

### Changed
- The six `urlencode()` calls that build redirect query strings are now `rawurlencode()`, which is the RFC 3986 encoding WordPress recommends.

### Development
- **PHP_CodeSniffer with the WordPress Coding Standards is now set up** (`composer.json`, `.phpcs.xml.dist`). The ruleset is a review gate rather than a style guide: security, database, WordPress API misuse, i18n, prefixing, PHP cross-version compatibility and genuine bug classes such as duplicate array keys. It reports zero findings. The full `WordPress` standard reports roughly 20,700, of which about 19,500 are indentation and array alignment; reformatting for those would touch nearly every line of the plugin without changing what a reviewer sees, so they are deliberately out of the gate and remain available ad hoc.

## [1.8.1] – 2026-08-09

### Fixed
- **Weather icon showed "overcast" under a cloudless sky.** Open-Meteo's `weather_code` collapses all cloud layers into one four-way bucket, so a veil of cirrus counted the same as a low deck — over Leipzig on 9 August the code read 3 ("bedeckt") while low and mid cover were flat 0 and the entire figure was high cloud, which from the ground is a blue sky. The cloudiness ranks now decide on the cover percentage instead of the code, weighting high cloud at 0.4 and taking the thresholds at the octa boundaries 12.5 / 37.5 / 75 %. `cloud_cover` was already being downloaded and discarded; `cloud_cover_low`, `_mid` and `_high` were added to the same request at no cost. Providers that give only a total (Yr.no compact) fall back to it, and without any cover figure the WMO code still decides as before. The layers are stored alongside the last known code so an API outage does not reinstate the old behaviour. Only codes 0–3 are affected; precipitation, fog, thunder and storm keep their existing precedence. `tests/test-weather-state.php` grew from 36 to 53 cases.

## [1.8.0] – 2026-08-08

### Added
- **Sidebar widget.** `[naws_weather_widget days="3|5"]` — weather icon and outdoor temperature, rain and wind below that, then a three- or five-day forecast. Designed against a 250 px column and fills any container. A missing rain or wind module drops its value entirely rather than showing a placeholder.
- **Forecast length setting** with a live preview at true width on the appearance page.

### Changed
- **One weather icon set across the whole plugin.** `[naws_forecast]` and the dashboard forecast strip now use the multi-colour set introduced in 1.7.0 instead of the older flat one. Forecast-day icons are rendered still: a row of animated icons pulls attention away from the numbers beside them.
- The mapping from WMO codes to icon states moved into `NAWS_Weather_State::wmo_to_state()`, shared by all three display places, so they cannot drift apart from each other or from the live icon.
- `NAWS_Forecast::get_weather_svg()` is deprecated. Nothing in the plugin calls it; it is kept because it is public and may sit in a user's theme snippet.

### Fixed
- **Appearance page form redirect reset to Settings.** Several forms on the admin settings screens all post to the same save action handler. Because the handler always redirected to the Settings tab, saving settings on the Appearance page threw the user onto Settings instead of keeping them where they were. The handler now detects which page the form was submitted from and redirects back there, preserving both the "settings saved" notice and the user's workflow.

## [1.7.0] – 2026-08-08

### Added
- **Animated weather icon.** Twelve states — clear day/night, fair, partly cloudy, overcast, fog, rain, heavy rain, snow, sleet/hail, thunderstorm, storm. Available as the shortcode `[naws_weather_icon size="96"]` and, switchable in the backend, above the live dashboard. Multi-colour SVGs drawn for this plugin; all motion is CSS, no JavaScript, and `prefers-reduced-motion` holds them still. No visible caption by design — the state is carried by the `aria-label`.
- **`NAWS_Weather_State`** — the precedence table as a pure `decide()` function plus a WordPress-facing `get_current()`. Station readings win over the forecast; the forecast only fills in where the station is structurally blind (cloud cover, thunder, and precipitation when no rain gauge is fitted).
- **`NAWS_Forecast::get_current_conditions()`** — current conditions on their own 30-minute cache, separate from the 3-hour daily forecast cache. Open-Meteo via `current=weather_code,cloud_cover,is_day,snowfall,precipitation`; Yr.no via the `next_1_hours` block that was previously discarded.
- **`NAWS_Astro::wet_bulb()`** — wet-bulb temperature (Stull approximation), the criterion that decides rain versus snow.
- **Six settings** on the forecast tab: icon above dashboard, heavy-rain rate, snow wet-bulb threshold, fog humidity and dew-point spread, storm wind speed. All clamped to physically sensible bands.
- **`tests/test-weather-state.php`** — 36 cases covering the whole precedence table. Runs without a framework: `php tests/test-weather-state.php`.

### Fixed
- **Saving one settings form reset the others.** The settings screen is split across three forms, each posting only the fields it owns, but `sanitize_settings()` rebuilt the options array from scratch — so saving the credentials form silently reset language, units, cron interval, data retention and every forecast setting to their defaults. The callback now merges over the stored options and only touches keys the submitted form actually carried. Checkboxes are preceded by a hidden input of the same name with value `0`, so an unchecked box can still be distinguished from a field the form does not manage. Covered by `tests/test-settings-merge.php`.
- **REST API authentication was not wired up.** All five routes carried `'permission_callback' => '__return_true'` while the implemented `authenticate()` (API key plus rate limit) was never invoked. With the REST API enabled, `/naws/v1/station` — which returns the station latitude and longitude — was readable without a key. Every route is key-protected again.

### Notes
- Snow is the one state split across two sources, and deliberately so: the unheated tipping-bucket gauge cannot register snow at all, so a reading of `0.0 mm` during snowfall is the *absence* of a measurement rather than a measurement of "no precipitation". Occurrence therefore comes from the forecast, while the phase decision stays with the station's own wet-bulb temperature.

## [1.6.5] – 2026-08-07

### Changed
- **Minimum PHP raised to 8.0** — `Requires PHP: 8.0` in plugin header and `readme.txt`. WordPress core blocks activation/update on older PHP, so no additional runtime guard is needed.
- **Tested up to WordPress 7.0** — header and `readme.txt` updated; `README.md` headers re-synchronised (they were still on 1.5.7 / WP 5.8).

### Fixed
- **PHP 8.1 deprecation in the history chart** (`templates/history.php`): `get_daily_data_range()` runs `SELECT MIN(day_date), MAX(day_date)` without `GROUP BY`, which always returns one row — with `NULL` columns when the table is empty. The old check `$range ? …` was therefore truthy and passed `null` into `substr()`. Now the *values* are checked (as everywhere else in the codebase), falling back to the current year. This also fixes a latent bug where a fresh install rendered a year range starting at `0`.

## [1.6.4] – 2026-04-20

### Fixed
- **WordPress.org compliance**: `$file['size']` in import handler wrapped in `intval()` for explicit sanitization (`class-naws-admin.php`)
- **WordPress.org compliance**: `SHOW COLUMNS` query in `class-naws-astro.php` converted to `$wpdb->prepare()` — consistent with the rest of the codebase
- **Fatal error on admin dashboard**: `naws_svg_kses_args()` is defined in `class-naws-helpers.php` which is loaded at plugin boot; resolves `Call to undefined function` error when server had a stale copy of the helper file

## [1.6.3] – 2026-04-14

### Fixed
- **WordPress.org compliance**: all file-scope `ob_start()` / `ob_get_clean()` patterns removed from admin views and frontend templates
- **WordPress.org compliance**: PHP values injected into inline scripts via `wp_add_inline_script()` with `wp_json_encode()` instead of echoing PHP inside JS blocks
- **WordPress.org compliance**: JS strings previously echoed from PHP now served via `nawsAdmin.strings` (localized with `wp_localize_script`)
- **WordPress.org compliance**: icon SVGs sanitized with `wp_kses()` before JSON-encoding; `NAWS_Icons::get_js_object()` replaced by `wp_json_encode( NAWS_Icons::get_set() )`
- **WordPress.org compliance**: `naws_kses_svg()` / `naws_svg_kses_args()` wrapper replaced with direct `wp_kses( $svg, naws_svg_kses_args() )` calls in all view and template files

## [1.6.2] – 2026-04-10

### Fixed
- **WordPress.org compliance**: file upload sanitized with `sanitize_file_name()` and `wp_handle_upload()`
- **WordPress.org compliance**: all remaining inline `<script>`/`<style>` blocks converted to `wp_add_inline_script()` / `wp_add_inline_style()`
- **WordPress.org compliance**: dynamic SQL column names validated against explicit whitelist before query execution
- **WordPress.org compliance**: `naws_appearance` input sanitization made explicit in code (not just phpcs comment)

## [1.6.0] – 2026-04-07

### Added
- **`naws_svg_kses_args()` helper**: Central SVG allowlist for `wp_kses()` — eliminates custom wrapper pattern flagged by WP review team

### Changed
- **Plugin renamed** to "XTX Integration for Netatmo" (trademark compliance)
- **Chart.js** updated from 4.4.0 to 4.5.1

### Fixed
- **WordPress.org compliance**: all inline `<script>` blocks converted to `wp_add_inline_script()`
- **WordPress.org compliance**: all inline `<style>` blocks moved to enqueued stylesheet
- **WordPress.org compliance**: removed direct `<script src>` for Chart.js in frontend templates
- **AJAX 403**: capability-check failures now return proper JSON 403 instead of plain `wp_die()`

## [1.5.7] – 2026-03-19

### Changed
- **GitHub Auto-Updater entfernt**: `NAWS_Updater` Klasse komplett entfernt — bei WordPress.org gehostete Plugins dürfen keinen eigenen Updater verwenden. Updates laufen künftig über WordPress.org.

### Fixed
- **PCP Error: `move_uploaded_file()` verboten**: Import-Upload nutzt jetzt `copy()` statt `move_uploaded_file()` (WordPress Coding Standards Compliance).
- **PCP Error: `rand()` verboten**: `rand()` in `appearance.php` durch `wp_rand()` ersetzt.
- **PCP Error: SVG Output Escaping**: `NAWS_Icons::get_js_object()` Ausgabe in `live.php` mit `phpcs:ignore` dokumentiert (vertrauenswürdige interne SVG-Icons).
- **PCP Warnings: 361× NonPrefixedVariableFound**: `phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound` zu allen Template- und Admin-View-Dateien hinzugefügt (Variablen laufen im Scope der `include`-Funktion, nicht global).

## [1.5.6] – 2026-03-19

### Security
- **Client ID & Client Secret now AES-256-GCM encrypted at rest**: Credentials are encrypted on save (`sanitize_settings()`) and transparently decrypted on read. The original v1.0.1 bug (encrypted value leaking into OAuth URL) is resolved by decrypting before use in API class and Cron. All 5 secrets (access token, refresh token, client ID, client secret, REST API key) are now fully encrypted.

### Changed
- **Migration updated**: `NAWS_Crypto::migrate()` now encrypts plaintext client credentials instead of forcing them to plaintext.
- **Removed legacy plaintext-enforcement** from `netatmo-weather-station.php` init (no longer needed).

## [1.5.5] – 2026-03-19

### Fixed
- **WordPress.org Compliance**: Escaping-Fixes für Admin-Views (`esc_attr()` in `modules.php` Zeile 51/78, `cron-log.php` Zeile 29)
- **readme.txt Stable tag**: Version synchronisiert mit Plugin-Header (war `1.5.0`, jetzt korrekt)
- **Option-Name Inkonsistenz**: `naws_token_expires` → `naws_token_expiry` in `class-naws-ajax.php` (einheitlich mit allen anderen Dateien)

## [1.5.4] – 2026-03-19

### Fixed
- **Historische Charts – Jahres-Buttons auf Mobile**: Buttons umbrechen jetzt mehrzeilig statt aus dem sichtbaren Bereich zu scrollen. Größe, Padding und Dot-Durchmesser reduziert für kompakte Darstellung auf kleinen Bildschirmen.
- **24h-Charts öffnen sich nicht im Popup**: Das Modal-Overlay war außerhalb des `.naws-wx`-Wrappers platziert, wodurch die CSS-Regeln (`position:fixed`) nicht griffen. Modal ist jetzt korrekt innerhalb des Wrappers.

## [1.5.3] – 2026-03-18

### Fixed
- **Auto-update toggle missing**: WordPress showed no "Automatische Aktualisierung aktivieren" link for the plugin. The updater now registers the plugin in `$transient->no_update` when the installed version is current, which enables the WordPress auto-update toggle.

## [1.5.2] – 2026-03-18

### Fixed
- **Plugin URI corrected**: "Plugin Website aufrufen" link now points to `https://www.frank-neumann.de/netatmo-wetter-plugin/`.

## [1.5.1] – 2026-03-18

### Fixed
- **Dashboard SVG icons rendered as source code**: The readings table in the admin dashboard escaped SVG icons with `esc_html()`, causing raw SVG markup to display instead of rendered icons. Icon output is now separated from the escaped label text.

## [1.5.0] – 2026-03-18

### Added
- **GitHub Auto-Updater**: New `NAWS_Updater` class enables automatic plugin updates via GitHub Releases. WordPress checks the `Xyla1512/Netatmo` repository for new release tags and offers one-click updates in the admin panel — no WordPress.org listing required.
  - Checks `https://api.github.com/repos/Xyla1512/Netatmo/releases/latest` every 12 hours
  - Supports attached `.zip` assets or GitHub's auto-generated source ZIP as fallback
  - "View details" popup shows release notes from GitHub
  - Post-install hook ensures the plugin folder name stays correct after extraction
  - Optional: private repo support via `github_token` in settings

## [1.4.3] – 2026-03-18

### Changed
- **Plugin renamed**: "Netatmo Weather Station" → "XTX Netatmo" across all display names, language files, file headers, and documentation.

### Added
- **4 Frontend Icon Sets**: Emoji (default), Outline, Filled, and Minimal icon sets selectable in the Appearance settings. Each set provides 7 sensor icons (temperature, humidity, pressure, wind, rain, CO₂, noise) with distinct visual styles.
- **New "Icons" tab in Appearance**: Visual radio-button selector showing all 4 icon sets with real icon previews. No more guessing — see exactly how each set looks before selecting.
- **Per-sensor icon colors**: 7 new configurable colors (one per sensor type) with live preview. These colors control both the icon tint and the card accent bar in the Live Dashboard.
- **Dynamic icon rendering**: `live.php` now loads icons dynamically from `NAWS_Icons` class instead of hardcoded SVGs. The `data-icon-set` attribute on `.naws-wx` enables CSS-based rendering variants (filled uses `fill`, minimal uses thinner strokes).

### Changed
- **Sensor accent colors unified**: Per-card accent colors (`.c-temp`, `.c-wind`, etc.) now reference the new `--naws-ico-*` CSS variables, ensuring consistent colors between icons and card accents.

## [1.4.2] – 2026-03-17

### Fixed
- **Forecast provider ignored**: Selecting Yr.no as forecast provider still fetched data from Open-Meteo. Root cause: single cache key was shared between providers, so cached Open-Meteo data was served even after switching. Fix: provider-aware cache keys (`naws_forecast_data_open_meteo` / `_yr_no`), `flush_cache()` now clears both, and `normalise()` for Open-Meteo now includes `'provider'` key.
- **Forecast source label hardcoded**: Templates (live.php, forecast.php) always showed "Open-Meteo.com" regardless of selected provider. Now dynamically displays the correct provider name.

### Added
- **History shortcode `year` parameter**: `[naws_history year="2025"]` shows data for a specific year only. Supports comma-separated values (`year="2023,2025"`). Without parameter, behavior is unchanged (all years).

### Improved
- **Appearance admin page streamlined**: Removed "Akzent-Farben" and "Sensor-Kachel-Farben" sections (unused). All panels now use consistent `naws-panel-header`/`naws-panel-body` wrappers for proper padding. Cleaned up unused PHP, JS, and CSS code.

## [1.4.1] – 2026-03-15

### Fixed
- **24h chart gradient fill broken**: Charts showed solid flat colors instead of gradient fill after color system migration. Root cause: `makeDataset()` used `rgb()`→`rgba()` string replacement which failed on hex color values from `NAWS_Colors`. Now uses proper `hexToRgba()` conversion with `createLinearGradient()` on the actual canvas context for smooth top-to-bottom gradient fill.

### Improved
- **Appearance admin page redesigned with live previews**: Each color group now shows a real-time preview panel next to the color pickers
  - **Theme colors**: Mini-card preview with labeled text variants (title, value, muted, meta)
  - **Accent colors**: Swatch grid with title-gradient preview
  - **Sensor tiles**: 8 interactive tile previews update gradient bars live when colors change
  - **24h chart colors**: SVG line+fill preview per sensor showing the actual line color and gradient fill
  - **Chart theming**: Annotated SVG mock chart showing grid lines, axis labels, tooltip, and axis title
  - **Year comparison**: Horizontal bar chart with 15 year-colored bars

## [1.4.0] – 2026-03-15

### Added
- **Appearance / Color Customization**: New admin page "Appearance" with comprehensive color picker for 130+ configurable colors
  - Base theme colors (background, surfaces, text variants, borders, shadows)
  - Accent colors (primary, secondary, success, warning, danger)
  - Sensor tile gradient colors for all 8 sensor types (temperature, humidity, pressure, CO2, noise, wind, rain, health)
  - 24-hour chart line colors per sensor type
  - Chart theming (grid lines, axis labels, tooltips, axis titles)
  - Year comparison palette with 15 distinct colors for multi-year history charts
  - Icon set selection (emoji, outline, filled, minimal)
  - Reset-to-defaults functionality
- New class `NAWS_Colors` with centralized color management, caching, and hex color sanitization
- New admin view `admin/views/appearance.php` with WordPress Color Picker integration
- Helper methods for templates: `get_sensor_colors()`, `get_history_palette()`, `get_chart_theme()`, `get_inline_css()`
- 60+ new translation strings in German and English for all color settings

### Improved
- **Frontend CSS architecture**: All colors use CSS custom properties, dynamically overridden via `NAWS_Colors::get_inline_css()`
- **Database version**: Bumped to 1.4

## [1.3.0] – 2026-03-15

### Added
- **Export / Import feature**: New admin page under "Export / Import" menu
  - **Weather Data Export**: Download all daily summary data (temperature, pressure, rain, etc.) as JSON file
  - **Full Backup Export**: Download weather data + module configuration + all plugin settings as JSON – ideal for migrating to a new WordPress installation
  - **File Import**: Upload previously exported JSON files to restore data, with chunked AJAX processing for large files and real-time progress feedback
  - Security: API tokens, refresh tokens and API keys are **never** included in exports
  - Idempotent imports: re-importing the same file safely updates existing records (ON DUPLICATE KEY UPDATE)
  - File validation: JSON structure, export version and data integrity are verified before import begins
- New class `NAWS_Export` with streaming export (memory-efficient for large datasets)
- New admin view `admin/views/export.php` with two-column layout matching existing plugin design
- Translation strings for German and English

## [1.2.1] – 2026-03-15

### Fixed
- **WordPress Plugin Check compliance**: Replaced all `json_encode()` calls with `wp_json_encode()` across templates and admin views
- **SQL injection hardening**: DELETE query in activation cleanup now uses `$wpdb->prepare()` with parameterised placeholders
- **TRUNCATE replaced with DELETE**: `clear_daily_summary()` now uses `DELETE FROM` instead of `TRUNCATE TABLE` for better WordPress compatibility
- **Deprecated `date_i18n()` replaced**: All occurrences replaced with `wp_date()` (deprecated since WordPress 5.3)
- **Debug endpoint sanitised**: `import_debug()` now truncates raw API responses to 2000 chars and strips access tokens from output

### Improved
- **phpcs compliance**: Removed file-level `phpcs:disable` from `class-naws-ajax.php`; replaced with targeted inline `phpcs:ignore` comments on each affected line
- **Database class documentation**: Added detailed justification comment block for file-level phpcs suppressions in `class-naws-database.php`

## [1.2.0] – 2026-03-14

### Added
- **Mobile-first responsive redesign**: Complete rewrite of all CSS from desktop-first (`max-width`) to mobile-first (`min-width`) media queries
- **Standardized breakpoints**: 480px (sm), 600px (md), 768px (lg), 1024px (xl)
- **Responsive grids**: All grid layouts start at 1 column on mobile and progressively enhance (1→2→auto-fill)
- **Touch-friendly targets**: All buttons and interactive elements now meet WCAG minimum of 44×44px
- **Responsive compass**: Wind rose uses `clamp(120px, 35vw, 160px)` instead of fixed 160px, SVGs use percentage-based sizing
- **Responsive chart fonts**: Dynamic font sizing based on viewport width (9px/10px/11px) with debounced resize handlers
- **CSS custom properties for grids**: Forecast grids use `--naws-fc-cols` and `--naws-fc-days` variables for dynamic column counts

### Improved
- **Inline styles extracted**: ~400 lines of `<style>` blocks removed from `live.php`, `forecast.php`, and `history.php` into centralized `frontend.css`
- **ID selectors replaced**: Template-scoped `#widget_id` selectors replaced with reusable class selectors (`.naws-wx`, `.naws-fc-wrap`, `.naws-hist`)
- **Forecast cards**: Inline `style=` attributes replaced with semantic CSS classes (`.naws-fcc-day`, `.naws-fcc-temps`, `.naws-fcc-meta`, etc.)
- **History modal**: Canvas height changed from fixed `420px` to `clamp(200px, 50vh, 420px)` for mobile usability
- **Admin tables**: Added `overflow-x: auto` for horizontal scrolling on small screens
- **Version bump to 1.2.0**

## [1.1.0] – 2026-03-14

### Added
- **Central error logging** (`NAWS_Logger`): Unified logging with severity levels (error, warning, info), stored in `naws_error_log` option with rolling window (max 200 entries) and automatic sensitive data redaction
- **Transient caching layer**: Database queries for modules (1h), latest readings (5min), rain 24h (5min), readings (10min) and daily summaries (1h) are now cached via WordPress Transient API
- **Cache invalidation**: All caches are automatically flushed after each successful data sync
- **Adaptive polling with error backoff**: After 3 consecutive sync failures the polling interval doubles (max 60 min), resets immediately on first success
- **Night mode**: Reduced polling between 23:00–06:00 (Europe/Berlin) – configurable in Settings
- **Health status indicator**: Admin dashboard shows sync health (green/yellow/red) with status message and recent error count
- **Frontend error UI**: AJAX requests show user-facing error messages in the DOM instead of silent console errors
- **AJAX retry logic**: Transient network errors (status 0 or 500+) are retried up to 2 times with exponential backoff
- **WordPress action hook**: `naws_data_synced` fires after each successful sync for extensibility

### Fixed
- **N+1 query in history data**: Replaced per-year database loop with single query + PHP-side grouping by year
- **Silent DB errors**: All `$wpdb->query()`, `$wpdb->get_results()` and `$wpdb->get_var()` calls now check `$wpdb->last_error` and log failures
- **AJAX `toggle_module()` missing return**: Added early return after `wp_send_json_error()` to prevent further execution
- **Chart.js blank page**: Wrapped `new Chart()` calls in try/catch to prevent white pages on JS errors
- **REST API empty modules**: `endpoint_station()` now returns proper WP_Error (404) when no modules are found

### Improved
- **Database error handling**: `upsert_by_station()`, `bulk_insert_readings()`, `compute_daily_summary()` all return/propagate errors instead of silently failing
- **AJAX error responses**: `save_live_settings()`, `clear_daily_summary()`, `db_check()` validate operation results and return specific error messages
- **Importer error handling**: `upsert_by_station()` logs DB failures, `get_station_id()` logs fallback usage
- **Tested up to**: WordPress 6.9.4 / PHP 8.4

## [1.0.2] – 2026-03-10

### Removed
- **Shortcode `[naws_chart]`** – Standalone chart widget removed (charts remain in `[naws_live]` and `[naws_history]`)
- **Shortcode `[naws_gauge]`** – Gauge widget removed
- **Shortcode `[naws_dashboard]`** – Dashboard widget removed (use `[naws_live]` instead)
- **Shortcode `[naws_card]`** – Single metric card removed (use `[naws_value]` instead)
- **gauge.min.js** vendor library – No longer needed
- Templates: `chart.php`, `dashboard.php`, `gauge.php`, `card.php`

### Fixed
- **Fatal error on activation**: `spawn_cron()` was called during `plugins_loaded` when `WP_CRON_LOCK_TIMEOUT` is not yet defined. Removed `spawn_cron()` call.

## [1.0.1] – 2026-03-10

### Added
- **Forecast provider selection**: Choose between Open-Meteo (global) and Yr.no / MET Norway (Northern Europe)
- **Norwegian (Bokmål) language**: 326 translated keys (`languages/no.php`)
- **File-based language system**: Each language is a separate PHP file in `/languages/`. Auto-discovered by settings dropdown. Adding a language = adding one file.
- **Configurable station name**: New field in Settings → General. Used as default title in live dashboard and shortcodes. Fallback: WordPress site title.
- **Manual sync logging**: "Sync Now" button now writes entries to the Cron Log
- **Yr.no privacy disclosure** in `readme.txt`

### Fixed
- **OAuth flow broken by encryption**: Removed AES encryption from Client ID/Secret (appeared as `naws_enc:...` in OAuth URL). Tokens remain encrypted. Auto-migration decrypts on update.
- **OAuth state validation**: Replaced unreliable transient with `wp_option`. Added `hash_equals()` + 10-min expiry. Prevents state overwrite during callback page render.
- **Disconnect button non-functional**: Missing `action="admin-post.php"` in form.
- **Forecast manual location fails**: Open-Meteo Geocoding API rejects postcodes. Input now auto-cleaned (`"Leipzig / 04105"` → `"Leipzig"`).
- **Cron stops after plugin update**: Added `register_activation_hook` for `NAWS_Cron::schedule()`. Watchdog schedules next run in future (not `time()`), calls `spawn_cron()`, and runs immediate sync.
- **Silent cron abort**: `do_fetch()` no longer returns silently when credentials missing – always logs reason.
- **SVG weather icons stripped**: `wp_kses_post()` removes SVG tags. Replaced with direct output + `phpcs:ignore` for trusted internal SVGs.
- **"Uhr" hardcoded in English**: Replaced with language key `time_suffix` (DE: "Uhr", EN/NO: empty).
- **REST API docs parse error**: `phpcs:ignore` comments had swallowed semicolons and closing parentheses.
- **Shortcodes page parse error**: Extra closing parenthesis in `esc_html()` wrapper.

### Improved
- **Plugin Check compliance**: 126 errors → 0. Added `esc_html()`/`esc_attr()`, replaced `date()` with `wp_date()`/`gmdate()`, added `phpcs:ignore` for legitimate patterns.
- **Vendor JS files bundled**: `chart.umd.min.js`, `chartjs-adapter-date-fns.bundle.min.js`, `gauge.min.js` now included in ZIP. No manual download after updates.
- **Language class refactored**: From 1035-line monolithic file to 195-line loader + separate language files. Scales to unlimited languages.

## [1.0.0] – 2026-03-09

### Added
- Initial public release
- Full Netatmo OAuth2 integration with all module types
- Live dashboard with animated sensor cards and 24h charts
- Astronomy: sunrise/sunset, moon phase, next full moon, supermoon, eclipses
- Derived weather: feels-like temperature (Steadman/BoM), heat index, dew point
- Year-over-year history charts (temperature, pressure, monthly rainfall)
- 5-day weather forecast via Open-Meteo
- REST API with API key authentication and rate limiting
- AES-256-GCM encryption for stored tokens
- Full German and English localization
- 7 shortcodes for flexible frontend display
- Configurable units (temperature, rain, wind, pressure)
- Cron watchdog with self-healing for stuck sync jobs
- Historical data importer with batch processing
