=== XTX Integration for Netatmo ===
Contributors: xylaender
Tags: netatmo, weather, weather station, temperature, chart
Requires at least: 6.2
Tested up to: 7.2
Stable tag: 2.3.4
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free Netatmo WordPress plugin: show your weather station as a live dashboard with charts and a 5-day forecast, stored in your own database.

== Description ==

**XTX Integration for Netatmo** is a free, open-source Netatmo WordPress plugin. It brings the data of your own Netatmo weather station onto your website: a live dashboard, history charts, records and a 5-day forecast. Readings are stored in your own database, and the plugin loads nothing from other servers in your visitors' browsers.

See it running on a real station: [live demo](https://netatmo.frank-neumann.de/en/live-demo/). Setup guide, feature overview and FAQ: [netatmo.frank-neumann.de](https://netatmo.frank-neumann.de/en/).

= Key Features =

* **Full Netatmo Integration** – OAuth2 authentication, automatic sync, all module types supported (Base, Outdoor, Wind, Rain, Indoor), with your own display name for each module
* **Live Dashboard** – Real-time sensor cards with animated counters, 24h trend charts, pressure trend indicator, wind compass, CO2 air quality levels
* **Astronomy** – Sunrise/sunset, moon phase with illumination, next full moon and supermoon (computed after Meeus), next lunar eclipse
* **Derived Weather Data** – Feels-like temperature, heat index, dew point, wind chill
* **Historical Charts** – Year-over-year comparison for temperature, pressure and rainfall with interactive legend
* **Weather Forecast** – 5-day forecast based on station coordinates via Open-Meteo or Yr.no
* **REST API** – Read-only JSON API with key authentication and rate limiting for external tools (Google Charts, Grafana, etc.)
* **Encrypted Storage** – All credentials (OAuth tokens, client secret, API keys) are AES-256-GCM encrypted at rest
* **Configurable Units** – C/F, mm/inch, mbar/inHg/mmHg, km/h/m/s/mph/kn
* **Multilingual** – Full German, English and Norwegian interface
* **20 Shortcodes** – Dashboard, current readings, infobar, single value, computed value, sparkline, sparkline tiles, history charts, heatmap, records, this day in earlier years, month review, module comparison, sun path, wind rose, forecast, rain radar, table, widget, weather icon
* **Nothing from other servers in the visitor's browser** – charts, symbols, radar images, map tiles and fonts all come from your own site
* **Export / Import** – Full backup and restore of weather data, modules and settings
* **E-Mail Notifications** – battery, radio and Wi-Fi, station offline, failed syncs, frost, heat, gusts, rain, rain starting, CO₂; per-rule thresholds, one mail per state change and an all-clear when the state ends, and a master switch
* **Mobile-First Responsive** – All views optimized for smartphones, tablets and desktops
* **130+ Configurable Colors** – Full appearance customization with live preview
* **4 Icon Sets** – Emoji, Outline, Filled, Minimal with per-sensor color control

= Supported Modules =

* **NAMain** – Base Station (Temperature, Humidity, CO2, Noise, Pressure)
* **NAModule1** – Outdoor (Temperature, Humidity)
* **NAModule2** – Wind (Speed, Direction, Gusts)
* **NAModule3** – Rain Gauge (Hourly, Daily, Rolling 24h)
* **NAModule4** – Additional Indoor (Temperature, Humidity, CO2)

= Shortcodes =

* `[naws_live]` – Live sensor tiles with 24h trend charts and wind rose
* `[naws_current]` – Current readings of one or all modules as tiles or a list (`module_id`, `parameters`, `layout`, `title`)
* `[naws_infobar]` – Astronomy bar with sunrise, moon phase, felt temperature
* `[naws_value]` – Single inline sensor value
* `[naws_calc]` – Single computed value (dew point, felt temperature, sunrise, moon phase, …); full list on the Shortcodes page in the backend
* `[naws_history]` – Year-over-year comparison charts (supports `year` parameter)
* `[naws_heatmap]` – One year of outdoor daily average temperature, or with `type="rain"` daily precipitation, as a calendar grid, one tile per day, with a year selector (`type`, `year`, `title`, `legend`)
* `[naws_records]` – Fifteen records from the daily summary with their dates, as tiles or a table (`year`, `records`, `layout`, `title`)
* `[naws_on_this_day]` – This calendar day in every earlier year, with the day's records marked (`date`, `title`)
* `[naws_month_review]` – A month in review: temperature, rain and gust against the same month in earlier years, with a headline for what stands out; visitors page through the months without reloading (`month`, `years`, `title`)
* `[naws_compare]` – Two daily series from any modules in one chart over months and years, e.g. indoor against outdoor humidity; a second unit gets its own axis. A builder on the Shortcodes page writes the shortcode (`a`, `b`, `from`, `to`, `months`, `title`, `height`)
* `[naws_sunpath]` – The sun on its arc over the station, with sunrise, solar noon, sunset and the day length (`title`)
* `[naws_windrose]` – Where the wind comes from and how hard, as a rose of 16 or 8 directions stacked by Beaufort class, with a period switcher (`period`, `from`, `to`, `measure`, `sectors`, `show`, `switcher`, `size`, `title`)
* `[naws_sparkline]` – A curve the size of a word: the raw readings of the last hours or a column of the daily summary, rain as bars, the band between daily low and high, time and value on hover; as a card or a month block too (`param`, `hours`, `days`, `module`, `width`, `height`, `show`, `type`, `band`, `layout`, `title`)
* `[naws_sparkline_tiles]` – The sparkline cards side by side in a grid that wraps by itself: temperature, humidity, pressure, wind, rain and CO2 by default (`params`, `hours`)
* `[naws_forecast]` – Multi-day weather forecast
* `[naws_radar]` – Animated rain radar around the station: Deutscher Wetterdienst data in Germany, fetched through Bright Sky (last hour plus two-hour nowcast; the DWD map server as fallback), RainViewer elsewhere, on a grey OpenStreetMap map. Images are fetched by your server and served from your site (`width`, `height`, `km`, `source`; the default source comes from the radar setting). Must be switched on under Settings → Rain radar.
* `[naws_table]` – Readings as a table over a period, grouped by hour, day, week, month or year (`module_id`, `parameters`, `period`, `limit`, `group_by`, `title`)
* `[naws_weather_widget]` – Compact forecast widget for a sidebar (`days` 3 or 5, `width` 250–500, `scheme` light, dark or transparent, `sparklines` 0 or 1)
* `[naws_weather_icon]` – Just the animated icon for the current weather state (`size`); renders nothing when the state is unknown

XTX Integration for Netatmo is an independent project. It is not made by, affiliated with or endorsed by Netatmo.

== Installation ==

1. Upload the `xtx-integration-for-netatmo` folder to `/wp-content/plugins/`
2. Activate the plugin in WordPress Admin > Plugins
3. Go to **XTX Netatmo > Settings**
4. Create a Netatmo developer app at [dev.netatmo.com](https://dev.netatmo.com)
5. Enter your Client ID and Client Secret
6. Set the Redirect URI in your Netatmo app to: `https://yoursite.com/wp-admin/admin.php?page=naws-settings`
7. Click "Connect to Netatmo" and authorize
8. Data syncs automatically – add shortcodes to any page

== Frequently Asked Questions ==

= How do I get Netatmo API credentials? =

Visit [dev.netatmo.com](https://dev.netatmo.com), log in with your Netatmo account, create a new application and copy the Client ID and Client Secret.

= How often does data update? =

Netatmo sensors transmit every 5 minutes. The plugin sync interval is configurable (5–1440 minutes). Night mode reduces polling between 23:00–06:00.

= Can I import historical data? =

Yes. Under Netatmo → History Import, choose a period and start the import. It runs in the background on the Netatmo getmeasure API and stores one value per day; the page shows the progress and an estimate before you start. You can close the page while it runs.

= The history import is slow or stops – why? =

On purpose. From March 2027 Netatmo allows 100 calls per hour and user, shared by every app and website that uses the same Netatmo account, and the import counts towards it. The import therefore fetches one piece about every 3 minutes (one piece covers up to 1024 days, or 40 days for the wind gauge), waits while this site has already made many calls in the last hour, and pauses for an hour when Netatmo reports too many calls. If a piece keeps failing, the import stops after three new attempts (3, 10 and 30 minutes later), names the module and the date, and shows a notice in the admin area; days already stored are kept, and "Resume import" carries on from there. If the import waits for a long time without progress, WP-Cron is not running – see the next question.

= Do I need a server cron job? =

It is recommended for every site with this plugin, not only for the import. WordPress has no clock of its own: scheduled tasks (fetching the readings, the daily summary, the history import) only run when someone opens the site, so a quiet site gets gaps. A cron job at your host calls WordPress every few minutes. Netatmo → Settings, the Cron Log and the History Import page each have a help box "Set up a cron job at your host" with the exact command and address for your site, ready to copy, and a status line that shows whether a real cron job is running.

= Is the REST API secure? =

Yes. Every endpoint is read-only, rate-limited, and requires an API key generated in the admin panel. The key is accepted in the X-NAWS-Key header only — never as a query parameter, so it cannot end up in access logs, the Referer header, browser history or a proxy along the way.

= Are my Netatmo credentials safe? =

All sensitive data (OAuth tokens, client ID, client secret, API keys) is encrypted with AES-256-GCM before being stored in the database.

= Can I customize the appearance? =

Yes. The Appearance page offers 130+ configurable colors with live preview, 4 icon sets, per-sensor colors, chart theming and year comparison palettes.

= Can I back up my weather data? =

Yes. The Export/Import feature lets you download weather data, module configs and settings as JSON. Ideal for migrating to a new WordPress installation. The Netatmo Client ID and Client Secret are not part of the file; enter them again on the new site.

= Which forecast providers are supported? =

Open-Meteo (global, default) and Yr.no / MET Norway (optimized for Northern Europe). Both are free and require no API key.

= I don't receive notification e-mails =

Open XTX Netatmo → Notifications and press "Send test mail". If the page reports that the mail could not be sent, your server sends no mail at all: an SMTP plugin or your hosting provider fixes that, not the plugin. If the test mail arrives but no notifications do, check that the master switch and the rule are switched on and look at the log on the same page. Notifications go out only when a state changes; a battery that has been low since before you switched the rule on is reported at the next fetch, not again afterwards.

== Screenshots ==

1. Live dashboard with sensor cards and 24h trend charts
2. Year-over-year comparison charts for temperature and rainfall
3. Admin settings page with Netatmo connection status
4. REST API documentation in the admin panel
5. Weather forecast widget
6. Appearance page with live color preview
7. Export / Import page for backups

== Changelog ==

= 2.3.4 =
* Fix: on 1 January the heatmap was empty all day. The old year now stays selected until the first day of the new year is over, and the history charts show a single day as a point.
* Fix: the records no longer count the running day for the coldest day, warmest night, widest range, months and runs of days. Minutes after midnight its first reading could be the "coldest day" on record.
* Fix: on pages in another language than the site, content loaded later (pressure trend, chart legends, heatmap tooltips, month review) stays in the language of the page.
* Fix: the year comparison under Appearance names the right year next to each color.
* Fix: "1 reading" instead of "1 readings" in the wind rose, and a German default title for the history charts.

= 2.3.3 =
* Improved plugin description.

= 2.3.2 =
After updating, clear your page cache once: pages cached by older versions still contain the settings named in the first line.

* Security: pages with the live dashboard or the charts no longer print the plugin settings (including the encrypted Client ID and Client Secret) into their source code. The OAuth debug record no longer holds tokens, and backups no longer contain the Client ID and Client Secret.
* Security: uploaded backup files get a random name and are always deleted again; text from such a file can no longer run as a script on the import page.
* Fix: restoring a backup turned missing values into 0. "Migrate readings" and the history import no longer overwrite or lose daily values.
* Fix: a changed fetch interval takes effect at once, a failed nightly run is tried again, and two token renewals at the same time no longer disconnect the station.
* Fix: the live dashboard keeps updating after a network error and on cached pages; minimum, maximum, rain sums, pressure trend and the 24h charts update without a reload.
* Fix: the heavy rain icon appears from 4 mm/h, not from about 48. Yr.no forecast: sleet, thunder with sleet or snow, wind direction and day limits.
* Fix: sun, moon and dates are right in every time zone. Warning mails that could not be sent are tried again.
* Fix: `[naws_table]` shows the newest rows when there are more than `limit`; two `[naws_history]` on one page no longer open both enlarged charts.
* Changed: REST API – `/readings` without `from` returns the newest readings when `limit` is exceeded and reports it in `truncated`; `/daily` names the module in every row.
* Changed: darker default text colours for better contrast (saved colours stay), old readings are no longer shown as current, and charts build up once a third of them is in view.
* Changed: a new database index finds the latest readings much faster on large tables. WP-Cron adds it in the background after the update.

= 2.3.1 =
* Changed: in Germany the rain radar fetches the data of the Deutscher Wetterdienst through Bright Sky (api.brightsky.dev): one request instead of up to 13 slow images from the DWD map server, which stays as automatic fallback. New setting "Radar source" (Automatic, Bright Sky, DWD map server only, RainViewer). Please check your privacy policy; the readme names what is sent.
* Added: the Settings page has a tab for each section below the API connection.
* Added: the Shortcodes page opens and closes each shortcode like an accordion, with "Expand all".
* Added: own order for the 24h charts of `[naws_live]`, a labelled "Trend" switch, and a 24h humidity chart for the base station.
* Fix: a long outage of Bright Sky, or of the DWD map server standing in for it, is logged once a day instead of every 20 minutes.

= 2.3.0 =
* Changed: the history import runs in the background via WP-Cron, one section about every 3 minutes, so it leaves room for Netatmo's limit of 100 calls per hour from March 2027. It counts every Netatmo call of the site, waits while the last hour is busy and pauses for an hour when Netatmo reports too many calls. The page may be closed.
* Changed: the import fetches daily values (Netatmo `scale=1day`), so a whole history takes a handful of calls instead of hundreds; the wind gauge stays hourly. The nightly run fetches yesterday as daily values as well.
* Added: progress, pace and an estimate on the import page, and a help box "Set up a cron job at your host" with the command for your site on the import page, in the settings and in the Cron Log.
* Fix: a failed import section no longer skips the rest of a module silently. The import tries again three times, then stops with module and date and shows an admin notice until it is resumed.
* Fix: the import now fills in the base station's indoor temperature, which stayed empty for imported days since 1.6.4.
* Fix: the nightly run fired at 23:01 in winter, fetched the wrong day and fetched it twice. It runs at 00:01 local time again, takes yesterday in the site's time zone, and only once.
* Fix: parts of the admin (REST API page, import tools, restore log, some labels) were German whatever the language. They are English now and translated into German and Norwegian Bokmål.

Older versions: the complete changelog since 1.0.0 is kept in [CHANGELOG.md](https://github.com/Xyla1512/Netatmo/blob/main/CHANGELOG.md) on GitHub.

== Upgrade Notice ==

= 2.3.4 =
Fixes the heatmap on 1 January, records that counted the running day, and mixed languages on multilingual sites. Coming from 2.3.1 or earlier? Please clear your page cache once after updating.

= 2.3.3 =
Improved plugin description, no code changes. Coming from 2.3.1 or earlier? Please clear your page cache once after updating: cached pages may still contain plugin settings.

= 2.3.2 =
Security and bug fix release. Please clear your page cache once after updating: cached pages may still contain plugin settings. If you use the REST API: /readings without "from" now returns the newest readings when the limit is exceeded.

== Privacy & External Services ==

**This plugin adds nothing to your privacy notice on the visitor side.** Everything your visitors see — charts, symbols, rain radar images, map tiles, fonts and scripts — is served from your own site. The plugin loads nothing from other servers into the visitor's browser: no weather service, map server, font host or CDN learns who looks at your weather pages. The symbols are the plugin's own drawings rather than emoji, so WordPress has no emoji images to fetch for them either.

Only your server talks to the services below, without any visitor data:

= Netatmo API (api.netatmo.com) =

* **Purpose:** Authenticate via OAuth2, fetch sensor readings and station data
* **Data sent:** The Client ID and Client Secret of the Netatmo application you created, in exchange for an access token; afterwards the access or refresh token with every request, plus the station and module IDs whose measurements are being requested
* **When:** During initial authentication, on every automatic sync cycle, on every token refresh, and while a historical import is running
* **Terms of service:** [https://dev.netatmo.com/legal](https://dev.netatmo.com/legal)
* **Privacy policy:** [https://legals.netatmo.com/?goto=privacy](https://legals.netatmo.com/?goto=privacy)

= Open-Meteo API (api.open-meteo.com) =

* **Purpose:** Fetch weather forecast data based on station coordinates (default provider)
* **Data sent:** Latitude and longitude of your weather station, plus a User-Agent header with the plugin name and version and the address of your site
* **When:** When the forecast shortcode is displayed (cached for 3 hours)
* **Terms and privacy:** [https://open-meteo.com/en/terms](https://open-meteo.com/en/terms)
* **Note:** Open-Meteo is a free, open-source weather API. No API key or registration required.

= Open-Meteo Geocoding API (geocoding-api.open-meteo.com) =

* **Purpose:** Turn a place into coordinates, and coordinates into a place name for the forecast heading
* **Data sent:** In "manual" location mode, the city name or postal code entered in the plugin settings. In "automatic" mode, the latitude and longitude of your weather station, rounded to two decimal places, in order to look up the name of the nearest place. In both modes also a User-Agent header with the plugin name and version and the address of your site.
* **When:** In manual mode whenever no cached result exists (cached for 7 days). In automatic mode exactly once — the resolved name is stored in the plugin settings and never looked up again.
* **Terms and privacy:** [https://open-meteo.com/en/terms](https://open-meteo.com/en/terms)
* **Documentation:** [https://open-meteo.com/en/docs/geocoding-api](https://open-meteo.com/en/docs/geocoding-api)

= Yr.no / MET Norway API (api.met.no) =

* **Purpose:** Fetch weather forecast data (optional provider, selectable in settings)
* **Data sent:** Latitude and longitude of your weather station, plus a User-Agent header with the plugin name and version and the address of your site (MET Norway's terms require it)
* **When:** When the forecast shortcode is displayed and Yr.no is selected as provider (cached for 3 hours)
* **Privacy policy:** [https://www.met.no/en/About-us/privacy](https://www.met.no/en/About-us/privacy)
* **Terms:** [https://developer.yr.no/doc/TermsOfService/](https://developer.yr.no/doc/TermsOfService/)
* **Note:** Free API, no API key needed. MET Norway's terms require every client to identify itself, so requests to this service carry a User-Agent naming the plugin, its version and your site address — that address is how MET Norway would reach you before restricting a misbehaving client. The plugin sends the same header to the other weather, radar and map services listed here, and each of them lists it under "Data sent".

= Bright Sky (api.brightsky.dev) =

* **Purpose:** Radar data of the Deutscher Wetterdienst (measured and two-hour nowcast) for the rain radar `[naws_radar]` when the station is in Germany. Bright Sky is a free, open-source service that passes on DWD open data.
* **Data sent:** The centre of the map section around your station (latitude and longitude rounded to 0.01 degrees), the radius in metres and the time window of the images, plus a User-Agent header with the plugin name and version and the address of your site. No visitor data: your server fetches the data, draws the images and your site serves them.
* **When:** Only if "Allow rain radar" is on and the radar source is Automatic or Bright Sky, after a page showed the radar, at most every 15 minutes
* **Terms and privacy:** Bright Sky publishes no terms of use or privacy policy of its own; it states that the DWD's Terms of Use apply to all data retrieved through the API: [https://www.dwd.de/EN/service/legal_notice/legal_notice.html](https://www.dwd.de/EN/service/legal_notice/legal_notice.html), [https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html](https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html). About the service: [https://brightsky.dev/](https://brightsky.dev/), source code [https://github.com/jdemaeyer/brightsky/](https://github.com/jdemaeyer/brightsky/)

= Deutscher Wetterdienst (maps.dwd.de) =

* **Purpose:** Radar images (measured and two-hour nowcast) for the rain radar `[naws_radar]` when the station is in Germany: the fallback if Bright Sky does not deliver, or the source if "DWD map server only" is chosen
* **Data sent:** The map section around your station (as a bounding box) and the time of each image, plus a User-Agent header with the plugin name and version and the address of your site. No visitor data: your server fetches the images and your site serves them.
* **When:** Only if "Allow rain radar" is on, after a page showed the radar, at most every 15 minutes
* **Terms and privacy:** [https://www.dwd.de/EN/service/copyright/copyright_node.html](https://www.dwd.de/EN/service/copyright/copyright_node.html), [https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html](https://www.dwd.de/EN/service/dataprotection/dataprotection_node.html)

= RainViewer (api.rainviewer.com, tilecache.rainviewer.com) =

* **Purpose:** Radar images for the rain radar `[naws_radar]` outside Germany
* **Data sent:** The tile numbers of the map section around your station and the time of each image, plus a User-Agent header with the plugin name and version and the address of your site. No visitor data: your server fetches the images and your site serves them.
* **When:** Only if "Allow rain radar" is on, after a page showed the radar, at most every 15 minutes
* **Terms and privacy:** [https://www.rainviewer.com/terms.html](https://www.rainviewer.com/terms.html), [https://www.rainviewer.com/privacy.html](https://www.rainviewer.com/privacy.html)

= OpenStreetMap tiles (tile.openstreetmap.org) =

* **Purpose:** The background map of the rain radar `[naws_radar]`
* **Data sent:** The tile numbers of the map section around your station, plus a User-Agent header with the plugin name and version and the address of your site. Fetched once per map section and kept on your server.
* **When:** Only if "Allow rain radar" is on, the first time a page shows a radar with that map section
* **Terms and privacy:** [https://operations.osmfoundation.org/policies/tiles/](https://operations.osmfoundation.org/policies/tiles/), [https://osmfoundation.org/wiki/Privacy_Policy](https://osmfoundation.org/wiki/Privacy_Policy)

No personal user data (names, emails, IP addresses) is collected or transmitted by this plugin. All sensor data is stored exclusively in your local WordPress database.

== Third-Party Libraries ==

Two JavaScript libraries are bundled with this plugin, both under the MIT license, which is GPL-compatible. They ship in their minified distribution builds; the unminified source and the build tooling for each are available at the links below.

= Chart.js 4.5.1 =

* **File:** `assets/vendor/chart.umd.min.js`
* **License:** MIT
* **Homepage:** [https://www.chartjs.org](https://www.chartjs.org)
* **Source and build tools:** [https://github.com/chartjs/Chart.js](https://github.com/chartjs/Chart.js) — the exact release bundled here is [v4.5.1](https://github.com/chartjs/Chart.js/releases/tag/v4.5.1)
* **Used for:** All charts — 24h trend lines on the live dashboard and the year-over-year history charts

= chartjs-adapter-date-fns 3.0.0 =

* **File:** `assets/vendor/chartjs-adapter-date-fns.bundle.min.js`
* **License:** MIT
* **Source and build tools:** [https://github.com/chartjs/chartjs-adapter-date-fns](https://github.com/chartjs/chartjs-adapter-date-fns) — the exact release bundled here is [v3.0.0](https://github.com/chartjs/chartjs-adapter-date-fns/releases/tag/v3.0.0)
* **Used for:** Time axis formatting in the charts. This is the bundled build, which includes date-fns (also MIT).

No other third-party code is included. No library is loaded from a CDN; everything is served from your own installation. Libraries that ship with WordPress itself are used from WordPress and are not bundled.
