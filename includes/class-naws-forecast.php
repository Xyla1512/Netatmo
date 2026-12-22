<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
/**
 * NAWS_Forecast – 5-day weather forecast via Open-Meteo API.
 *
 * Supports two location modes:
 *   - 'auto'   → Uses Netatmo station coordinates from naws_modules table
 *   - 'manual' → Uses city/PLZ entered in plugin settings, geocoded via
 *                 Open-Meteo Geocoding API
 *
 * Results are cached as a WP transient (default 3 h) to minimise API calls.
 *
 * @since 0.9.94
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class NAWS_Forecast {

    const CACHE_KEY      = 'naws_forecast_data';
    const CACHE_KEY_GEO  = 'naws_forecast_geocode';
    const CACHE_KEY_NOW  = 'naws_forecast_current';
    const CACHE_TTL      = 3 * HOUR_IN_SECONDS;
    const GEO_CACHE_TTL  = 7 * DAY_IN_SECONDS;

    /**
     * Option holding the station's own city and country.
     *
     * Netatmo sends them with every sync; NAWS_Database::save_module() writes
     * them here. Autoload stays off: only the forecast widget reads it.
     */
    const OPT_PLACE      = 'naws_station_place';

    /**
     * Cache lifetime for current conditions.
     *
     * Deliberately much shorter than CACHE_TTL: that one covers daily
     * forecast rows, this one feeds the live weather icon.
     */
    const NOW_CACHE_TTL  = 30 * MINUTE_IN_SECONDS;

    /** How long an answer that could not be used is not asked for again. */
    const MISS_TTL       = 5 * MINUTE_IN_SECONDS;
    const GEO_MISS_TTL   = 15 * MINUTE_IN_SECONDS;

    /** Option holding the last successfully fetched observation. */
    const OPT_LAST_WMO   = 'naws_weather_last_wmo';

    /** Beyond this age the stored last-known code is discarded. */
    const LAST_WMO_MAX_AGE = 6 * HOUR_IN_SECONDS;

    /**
     * Option holding the last successful daily forecast, with its provider.
     *
     * Served while the provider fails, so a visitor sees a forecast from a
     * few hours ago instead of an error. Autoload off: read only on failure.
     */
    const OPT_LAST_FORECAST = 'naws_forecast_last';

    /** Beyond this age the stored forecast is no longer shown. */
    const LAST_FORECAST_MAX_AGE = DAY_IN_SECONDS;

    /**
     * Transient prefix for the pause after a failed request, per provider.
     *
     * Open-Meteo limits per IP address (600/min, 5,000/h, 10,000/day), and on
     * shared hosting many sites share one. Until 2.1.2 a failure was never
     * remembered: every page view asked again, forecast and current
     * conditions each on their own, and kept the address above the limit —
     * HTTP 429 fed itself. One key covers both requests of a provider, as
     * they go to the same host and count against the same budget.
     */
    const BACKOFF_KEY = 'naws_forecast_backoff';

    /**
     * Current-condition variables requested from Open-Meteo.
     *
     * The three cloud layers are what let the icon tell a low deck from
     * cirrus; weather_code lumps them together and calls a cirrus veil
     * "overcast". Costs nothing — same request, same rate-limit budget.
     */
    const CURRENT_VARS = [
        'weather_code',
        'cloud_cover',
        'cloud_cover_low',
        'cloud_cover_mid',
        'cloud_cover_high',
        'is_day',
        'snowfall',
        'precipitation',
    ];

    const API_URL     = 'https://api.open-meteo.com/v1/forecast';
    const GEOCODE_URL = 'https://geocoding-api.open-meteo.com/v1/search';

    const DAILY_VARS = [
        'weathercode',
        'temperature_2m_max',
        'temperature_2m_min',
        'apparent_temperature_max',
        'apparent_temperature_min',
        'precipitation_sum',
        'precipitation_probability_max',
        'windspeed_10m_max',
        'windgusts_10m_max',
        'winddirection_10m_dominant',
        'sunrise',
        'sunset',
    ];

    /**
     * Identifying User-Agent for every outgoing forecast request.
     *
     * MET Norway's terms of service require a User-Agent that names the
     * application and carries a way to reach whoever is running it, so they
     * can get in touch before blocking a misbehaving client. The site's own
     * address is that contact: to them each installation is a separate
     * client, and a plugin page would not reach any one of them.
     *
     * Until 1.9.4 two of the five requests advertised github.com/naws-plugin,
     * which has never existed, and the other three named no contact at all.
     *
     * @see https://developer.yr.no/doc/TermsOfService/
     */
    private static function user_agent(): string {
        return 'XTX-Integration-for-Netatmo/' . NAWS_VERSION . ' (+' . home_url( '/' ) . ')';
    }

    /* ==================================================================
     * Public API
     * ================================================================*/

    public static function get_forecast( int $days = 5 ): array {
        $days = max( 1, min( 7, $days ) );

        // Dispatch to provider
        $opts     = get_option( 'naws_settings', [] );
        $provider = $opts['forecast_provider'] ?? 'open_meteo';
        $cache_key = self::CACHE_KEY . '_' . $provider;

        $cached = get_transient( $cache_key );
        if ( $cached !== false && is_array( $cached ) && ! isset( $cached['error'] ) ) {
            // Cached before midnight, it still starts with yesterday.
            $left = self::from_today( $cached['days'] );
            if ( $left ) {
                $cached['days'] = array_slice( $left, 0, $days );
                return $cached;
            }
        }

        if ( self::in_backoff( $provider ) ) {
            return self::last_known_forecast( $provider, $days ) ?? self::unavailable();
        }

        $location = self::resolve_location();
        if ( isset( $location['error'] ) ) {
            return self::last_known_forecast( $provider, $days ) ?? $location;
        }

        switch ( $provider ) {
            case 'yr_no':
                $result = self::fetch_yr_no( $location );
                break;
            default:
                $result = self::fetch_open_meteo( $location );
        }

        if ( isset( $result['error'] ) ) {
            return self::last_known_forecast( $provider, $days ) ?? $result;
        }

        set_transient( $cache_key, $result, self::CACHE_TTL );
        update_option( self::OPT_LAST_FORECAST, [ 'provider' => $provider, 'data' => $result ], false );

        $result['days'] = array_slice( self::from_today( $result['days'] ), 0, $days );
        return $result;
    }

    /** The days from today on, by the site's calendar. */
    private static function from_today( array $days ): array {
        $today = wp_date( 'Y-m-d' );
        return array_values( array_filter(
            $days,
            static function ( $day ) use ( $today ) {
                return is_array( $day ) && (string) ( $day['date'] ?? '' ) >= $today;
            }
        ) );
    }

    /**
     * The last good forecast of this provider, past days dropped.
     *
     * @return array|null  Forecast with stale => true, or null if there is
     *                     none, it is too old, or no day is left.
     */
    private static function last_known_forecast( string $provider, int $days ): ?array {
        $last = get_option( self::OPT_LAST_FORECAST, [] );
        if ( ! is_array( $last ) || ( $last['provider'] ?? '' ) !== $provider || ! is_array( $last['data']['days'] ?? null ) ) {
            return null;
        }

        $data = $last['data'];
        if ( ( time() - (int) ( $data['fetched_at'] ?? 0 ) ) > self::LAST_FORECAST_MAX_AGE ) {
            return null;
        }

        $left = self::from_today( $data['days'] );
        if ( ! $left ) {
            return null;
        }

        $data['days']  = array_slice( $left, 0, $days );
        $data['stale'] = true;
        return $data;
    }

    /** What a visitor reads when there is no forecast to show. */
    private static function unavailable(): array {
        return [ 'error' => __( 'The forecast is temporarily unavailable. Please try again later.', 'xtx-integration-for-netatmo' ) ];
    }

    /* ==================================================================
     * Pause after failed requests
     * ================================================================*/

    /**
     * How long to leave a provider alone after a failed request.
     *
     * Pure: status code and Retry-After header in, seconds out.
     * 429 honours Retry-After (as seconds, kept between one minute and six
     * hours) and otherwise waits 15 minutes; anything else — 5xx, network
     * error (code 0), unreadable body — waits 5 minutes.
     */
    public static function backoff_seconds( int $code, string $retry_after ): int {
        if ( $code !== 429 ) {
            return 5 * MINUTE_IN_SECONDS;
        }
        $retry_after = trim( $retry_after );
        if ( $retry_after !== '' && ctype_digit( $retry_after ) ) {
            return max( MINUTE_IN_SECONDS, min( 6 * HOUR_IN_SECONDS, (int) $retry_after ) );
        }
        return 15 * MINUTE_IN_SECONDS;
    }

    private static function in_backoff( string $provider ): bool {
        return get_transient( self::BACKOFF_KEY . '_' . $provider ) !== false;
    }

    /**
     * Remember a failure and log it with its code.
     *
     * @param string         $provider 'open_meteo' or 'yr_no'.
     * @param string         $what     Which request failed, for the log.
     * @param array|WP_Error $response The failed response.
     */
    private static function start_backoff( string $provider, string $what, $response ): void {
        if ( is_wp_error( $response ) ) {
            $code   = 0;
            $detail = $response->get_error_message();
        } else {
            $code   = (int) wp_remote_retrieve_response_code( $response );
            $detail = 'HTTP ' . $code;
        }
        $retry   = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_header( $response, 'retry-after' );
        $seconds = self::backoff_seconds( $code, $retry );

        set_transient( self::BACKOFF_KEY . '_' . $provider, [ 'code' => $code, 'until' => time() + $seconds ], $seconds );

        NAWS_Logger::error( 'forecast', sprintf(
            '%s request failed (%s), next attempt in %d minute(s)',
            $what,
            $detail,
            (int) ceil( $seconds / MINUTE_IN_SECONDS )
        ) );
    }

    public static function flush_cache(): void {
        delete_transient( self::CACHE_KEY . '_open_meteo' );
        delete_transient( self::CACHE_KEY . '_yr_no' );
        delete_transient( self::CACHE_KEY_NOW . '_open_meteo' );
        delete_transient( self::CACHE_KEY_NOW . '_yr_no' );
        delete_transient( self::CACHE_KEY_GEO );
        // A new place or provider makes the stored forecast wrong. The pause
        // after a failure stays: the limit belongs to the IP address, and a
        // settings change does not lift it.
        delete_option( self::OPT_LAST_FORECAST );
    }

    /* ==================================================================
     * Current conditions (weather icon)
     * ================================================================*/

    /**
     * Current observed/modelled conditions for the weather icon.
     *
     * Deliberately separate from get_forecast(): that one returns DAILY
     * rows, where 'weathercode' is the most significant code of the whole
     * day. A thunderstorm at 18:00 sets the daily code to 95, which would
     * pin the thunderstorm icon from midnight to midnight. The icon needs
     * what is happening now, so it gets its own request and its own cache.
     *
     * On failure the last successful result is returned with stale => true,
     * so the station-side rules keep working during an API outage.
     *
     * @return array{
     *     wmo: ?int, is_day: ?bool, cloud_cover: ?float,
     *     cloud_low: ?float, cloud_mid: ?float, cloud_high: ?float,
     *     snowfall: ?float, precipitation: ?float,
     *     fetched_at: int, stale: bool
     * }
     */
    public static function get_current_conditions(): array {
        $opts      = get_option( 'naws_settings', [] );
        $provider  = $opts['forecast_provider'] ?? 'open_meteo';
        $cache_key = self::CACHE_KEY_NOW . '_' . $provider;

        $cached = get_transient( $cache_key );
        if ( is_array( $cached ) && isset( $cached['wmo'] ) ) {
            return $cached;
        }
        if ( is_array( $cached ) && ! empty( $cached['miss'] ) ) {
            return self::last_known_conditions();
        }

        if ( self::in_backoff( $provider ) ) {
            return self::last_known_conditions();
        }

        $location = self::resolve_location();
        if ( isset( $location['error'] ) ) {
            return self::last_known_conditions();
        }

        $result = ( $provider === 'yr_no' )
            ? self::fetch_current_yr( $location )
            : self::fetch_current_open_meteo( $location );

        if ( $result === null ) {
            // A failed request has started the backoff. An answer that arrived
            // but could not be used (unreadable, unknown symbol) is noted for
            // these conditions only, so that the daily forecast is not paused.
            if ( ! self::in_backoff( $provider ) ) {
                set_transient( $cache_key, [ 'miss' => true ], self::MISS_TTL );
            }
            return self::last_known_conditions();
        }

        set_transient( $cache_key, $result, self::NOW_CACHE_TTL );

        update_option( self::OPT_LAST_WMO, [
            'wmo'         => $result['wmo'],
            'is_day'      => $result['is_day'],
            'cloud_cover' => $result['cloud_cover'] ?? null,
            'cloud_low'   => $result['cloud_low']   ?? null,
            'cloud_mid'   => $result['cloud_mid']   ?? null,
            'cloud_high'  => $result['cloud_high']  ?? null,
            'ts'          => $result['fetched_at'],
        ], false );

        return $result;
    }

    /**
     * Last successfully fetched conditions, or an empty result.
     *
     * A transient cannot serve this purpose: it expires by definition, and
     * it expires precisely when the API is unreachable. Hence an option.
     */
    private static function last_known_conditions(): array {
        $empty = [
            'wmo'           => null,
            'is_day'        => null,
            'cloud_cover'   => null,
            'cloud_low'     => null,
            'cloud_mid'     => null,
            'cloud_high'    => null,
            'snowfall'      => null,
            'precipitation' => null,
            'fetched_at'    => 0,
            'stale'         => true,
        ];

        $last = get_option( self::OPT_LAST_WMO, [] );
        if ( ! is_array( $last ) || ! isset( $last['wmo'], $last['ts'] ) ) {
            return $empty;
        }

        // Older than LAST_WMO_MAX_AGE is worse than nothing: it would show
        // yesterday's weather as if it were current.
        if ( ( time() - (int) $last['ts'] ) > self::LAST_WMO_MAX_AGE ) {
            return $empty;
        }

        $empty['wmo']        = (int) $last['wmo'];
        $empty['is_day']     = isset( $last['is_day'] ) ? (bool) $last['is_day'] : null;
        $empty['fetched_at'] = (int) $last['ts'];

        // The cloud layers are stored alongside the code because the code on
        // its own is what mislabels a cirrus veil as "bedeckt". Dropping them
        // here would reinstate exactly that during an API outage.
        foreach ( [ 'cloud_cover', 'cloud_low', 'cloud_mid', 'cloud_high' ] as $k ) {
            $empty[ $k ] = self::sf( $last[ $k ] ?? null );
        }

        return $empty;
    }

    /**
     * Open-Meteo current block.
     *
     * @return array|null  Null on any failure (caller falls back).
     */
    private static function fetch_current_open_meteo( array $location ): ?array {
        $url = add_query_arg( [
            'latitude'       => $location['lat'],
            'longitude'      => $location['lon'],
            'current'        => implode( ',', self::CURRENT_VARS ),
            'timezone'       => wp_timezone_string() ?: 'Europe/Berlin',
            'windspeed_unit' => 'kmh',
        ], self::API_URL );

        $response = wp_remote_get( $url, [
            'timeout'    => 15,
            'user-agent' => self::user_agent(),
        ] );

        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            self::start_backoff( 'open_meteo', 'Open-Meteo current conditions', $response );
            return null;
        }

        $json = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $json ) || ! isset( $json['current']['weather_code'] ) ) {
            return null;
        }

        $c = $json['current'];

        return [
            'wmo'           => (int) $c['weather_code'],
            'is_day'        => isset( $c['is_day'] ) ? ( (int) $c['is_day'] === 1 ) : null,
            'cloud_cover'   => self::sf( $c['cloud_cover']      ?? null ),
            'cloud_low'     => self::sf( $c['cloud_cover_low']  ?? null ),
            'cloud_mid'     => self::sf( $c['cloud_cover_mid']  ?? null ),
            'cloud_high'    => self::sf( $c['cloud_cover_high'] ?? null ),
            'snowfall'      => self::sf( $c['snowfall']      ?? null ),
            'precipitation' => self::sf( $c['precipitation'] ?? null ),
            'fetched_at'    => time(),
            'stale'         => false,
        ];
    }

    /**
     * Yr.no current conditions from the first timeseries entry at or after
     * now. The data is already in the forecast response — get_forecast()
     * simply discards it in favour of the midday symbol.
     *
     * Yr.no carries no snowfall amount, so that stays null and the
     * symbol code alone has to carry the phase.
     *
     * @return array|null  Null on any failure (caller falls back).
     */
    private static function fetch_current_yr( array $location ): ?array {
        $url = sprintf(
            'https://api.met.no/weatherapi/locationforecast/2.0/complete?lat=%.4f&lon=%.4f',
            $location['lat'],
            $location['lon']
        );

        $response = wp_remote_get( $url, [
            'timeout'    => 15,
            'user-agent' => self::user_agent(),
            'headers'    => [ 'Accept' => 'application/json' ],
        ] );

        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            self::start_backoff( 'yr_no', 'Yr.no current conditions', $response );
            return null;
        }

        $json = json_decode( wp_remote_retrieve_body( $response ), true );
        $series = $json['properties']['timeseries'] ?? null;
        if ( ! is_array( $series ) ) {
            return null;
        }

        $now = time();
        foreach ( $series as $entry ) {
            $ts = isset( $entry['time'] ) ? strtotime( $entry['time'] ) : false;
            if ( $ts === false || $ts < $now - HOUR_IN_SECONDS ) {
                continue;
            }

            $symbol = $entry['data']['next_1_hours']['summary']['symbol_code']
                   ?? $entry['data']['next_6_hours']['summary']['symbol_code']
                   ?? '';

            $wmo = self::yr_symbol_to_wmo_strict( (string) $symbol );
            if ( $wmo === null ) {
                return null;
            }

            // Cloud layers come with the complete endpoint (since 2.2.0); a
            // missing one is null and NAWS_Weather_State falls back to the total.
            $det = $entry['data']['instant']['details'] ?? [];

            return [
                'wmo'           => $wmo,
                'is_day'        => str_ends_with( (string) $symbol, '_night' ) ? false : null,
                'cloud_cover'   => self::sf( $det['cloud_area_fraction']        ?? null ),
                'cloud_low'     => self::sf( $det['cloud_area_fraction_low']    ?? null ),
                'cloud_mid'     => self::sf( $det['cloud_area_fraction_medium'] ?? null ),
                'cloud_high'    => self::sf( $det['cloud_area_fraction_high']   ?? null ),
                'snowfall'      => null,
                'precipitation' => self::sf(
                    $entry['data']['next_1_hours']['details']['precipitation_amount'] ?? null
                ),
                'fetched_at'    => time(),
                'stale'         => false,
            ];
        }

        return null;
    }

    /**
     * Strict variant of yr_symbol_to_wmo() for the weather icon.
     *
     * yr_symbol_to_wmo() falls back to 3 ("cloudy") for unknown symbols.
     * That is acceptable for a forecast tile but not for an icon claiming
     * to show current weather — an unknown symbol would be rendered as a
     * cloudiness statement. Here an unknown symbol means "no statement".
     *
     * @return int|null  WMO code, or null if the symbol is unknown/empty.
     */
    private static function yr_symbol_to_wmo_strict( string $symbol ): ?int {
        if ( $symbol === '' ) {
            return null;
        }
        $mapped = self::yr_symbol_to_wmo( $symbol );
        $base   = preg_replace( '/_(?:day|night|polartwilight)$/', '', $symbol );

        // yr_symbol_to_wmo() returns 3 both for a genuine "cloudy" and for
        // anything it does not know. Only the genuine one counts here.
        if ( $mapped === 3 && $base !== 'cloudy' ) {
            return null;
        }
        return $mapped;
    }

    /* ==================================================================
     * Provider: Open-Meteo
     * ================================================================*/

    private static function fetch_open_meteo( array $location ): array {
        $url = add_query_arg( [
            'latitude'       => $location['lat'],
            'longitude'      => $location['lon'],
            'daily'          => implode( ',', self::DAILY_VARS ),
            'timezone'       => wp_timezone_string() ?: 'Europe/Berlin',
            'forecast_days'  => 7,
            'windspeed_unit' => 'kmh',
        ], self::API_URL );

        $response = wp_remote_get( $url, [
            'timeout'    => 15,
            'user-agent' => self::user_agent(),
        ] );

        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 || wp_remote_retrieve_body( $response ) === '' ) {
            self::start_backoff( 'open_meteo', 'Open-Meteo forecast', $response );
            return self::unavailable();
        }

        $json = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $json ) || isset( $json['error'] ) ) {
            self::start_backoff( 'open_meteo', 'Open-Meteo forecast (' . ( $json['reason'] ?? 'unreadable answer' ) . ')', $response );
            return self::unavailable();
        }

        return self::require_days( self::normalise( $json, $location ), 'open_meteo', 'Open-Meteo forecast (no days)', $response );
    }

    /* ==================================================================
     * Provider: Yr.no (MET Norway Locationforecast 2.0)
     * ================================================================*/

    private static function fetch_yr_no( array $location ): array {
        $url = sprintf(
            'https://api.met.no/weatherapi/locationforecast/2.0/complete?lat=%.4f&lon=%.4f',
            $location['lat'],
            $location['lon']
        );

        $response = wp_remote_get( $url, [
            'timeout'    => 15,
            'user-agent' => self::user_agent(),
            'headers'    => [ 'Accept' => 'application/json' ],
        ] );

        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 || wp_remote_retrieve_body( $response ) === '' ) {
            self::start_backoff( 'yr_no', 'Yr.no forecast', $response );
            return self::unavailable();
        }

        $json = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $json ) || ! isset( $json['properties']['timeseries'] ) ) {
            self::start_backoff( 'yr_no', 'Yr.no forecast (unexpected data format)', $response );
            return self::unavailable();
        }

        return self::require_days( self::normalise_yr( $json, $location ), 'yr_no', 'Yr.no forecast (no days)', $response );
    }

    /**
     * An answer without a single day from today on is a failed request: kept,
     * it would replace the last good forecast with an empty one.
     */
    private static function require_days( array $result, string $provider, string $what, $response ): array {
        if ( self::from_today( $result['days'] ) ) {
            return $result;
        }
        self::start_backoff( $provider, $what, $response );
        return self::unavailable();
    }

    /**
     * Normalise Yr.no timeseries to the same daily format as Open-Meteo.
     */
    private static function normalise_yr( array $json, array $location ): array {
        $timeseries = $json['properties']['timeseries'] ?? [];
        $by_date    = [];

        // Days and midday are those of the site's time zone; MET stamps in UTC.
        $zone = wp_timezone();

        // Group hourly entries by date
        foreach ( $timeseries as $entry ) {
            $ts = strtotime( (string) ( $entry['time'] ?? '' ) );
            if ( false === $ts ) continue;
            $local = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $zone );
            $date  = $local->format( 'Y-m-d' );

            $instant = $entry['data']['instant']['details'] ?? [];
            $next6   = $entry['data']['next_6_hours']  ?? [];
            $next12  = $entry['data']['next_12_hours'] ?? [];
            $next1   = $entry['data']['next_1_hours']  ?? [];

            if ( ! isset( $by_date[ $date ] ) ) {
                $by_date[ $date ] = [
                    'temps'     => [],
                    'wind'      => [],
                    'precip'    => 0,
                    'prob'      => null,
                    'symbol'    => '',
                    'noon_gap'  => PHP_INT_MAX,
                    'wind_dirs' => [],
                ];
            }

            $d = &$by_date[ $date ];
            if ( isset( $instant['air_temperature'] ) )     $d['temps'][]   = $instant['air_temperature'];
            if ( isset( $instant['wind_speed'] ) )          $d['wind'][]    = $instant['wind_speed'] * 3.6; // m/s → km/h
            if ( isset( $instant['wind_from_direction'] ) ) $d['wind_dirs'][] = $instant['wind_from_direction'];

            // Precipitation: the first ~2.5 days come hourly, each entry with
            // its own hour AND an overlapping 6-hour window - so the hour is
            // what adds up. Further out the entries are six-hourly and only
            // the 6-hour window exists; those windows do not overlap.
            // (Until 2.2.0 the 6-hour window won and the near days showed
            // about six times the rain.)
            $window = isset( $next1['details']['precipitation_amount'] ) ? $next1 : $next6;
            if ( isset( $window['details']['precipitation_amount'] ) ) {
                $d['precip'] += (float) $window['details']['precipitation_amount'];
            }
            // Probability on its own window: MET gives it only for the Nordic
            // area (checked for Leipzig, Nov 2026: none at all, 1 h or 6 h) -
            // elsewhere it stays null and the forecast shows no figure. The
            // 6-hour value first keeps near and far days comparable; the day
            // keeps its highest value.
            $prob = $next6['details']['probability_of_precipitation']
                ?? $next1['details']['probability_of_precipitation']
                ?? $next12['details']['probability_of_precipitation']
                ?? null;
            if ( $prob !== null ) {
                $d['prob'] = max( $d['prob'] ?? 0.0, (float) $prob );
            }

            // Symbol: that of the entry nearest to local noon
            $gap = abs( (int) $local->format( 'G' ) * 60 + (int) $local->format( 'i' ) - 720 );
            $sym  = $next6['summary']['symbol_code']  ?? $next12['summary']['symbol_code'] ?? $next1['summary']['symbol_code'] ?? '';
            if ( $sym && $gap < $d['noon_gap'] ) {
                $d['symbol']   = $sym;
                $d['noon_gap'] = $gap;
            }
        }

        // $d still references the last day; without this the loop below
        // writes every day into it and the last day shows the one before.
        unset( $d );

        $days = [];
        $i    = 0;
        foreach ( $by_date as $date => $d ) {
            if ( $i >= 7 ) break;
            $temps = $d['temps'];
            $winds = $d['wind'];
            $dirs  = $d['wind_dirs'];

            $days[] = [
                'date'         => $date,
                'weathercode'  => self::yr_symbol_to_wmo( $d['symbol'] ),
                'temp_max'     => ! empty( $temps ) ? round( max( $temps ), 1 ) : null,
                'temp_min'     => ! empty( $temps ) ? round( min( $temps ), 1 ) : null,
                'feels_max'    => null, // Yr.no doesn't provide feels-like
                'feels_min'    => null,
                'precip_sum'   => round( $d['precip'], 1 ),
                'precip_prob'  => $d['prob'] !== null ? (int) round( $d['prob'] ) : null,
                'wind_max'     => ! empty( $winds ) ? round( max( $winds ), 1 ) : null,
                'gust_max'     => null,
                'wind_dir'     => self::mean_direction( $dirs ),
                'sunrise'      => '',
                'sunset'       => '',
            ];
            $i++;
        }

        return [
            'days'          => $days,
            'location'      => [ 'lat' => $location['lat'], 'lon' => $location['lon'] ],
            'location_name' => $location['name'] ?? '',
            'fetched_at'    => time(),
            'provider'      => 'yr_no',
        ];
    }

    /**
     * Circular mean of wind directions in degrees: 350 and 10 average to 0,
     * not to 180. 0 when there is none.
     */
    private static function mean_direction( array $degrees ): int {
        if ( ! $degrees ) {
            return 0;
        }
        $sin = array_sum( array_map( static fn( $a ) => sin( deg2rad( $a ) ), $degrees ) );
        $cos = array_sum( array_map( static fn( $a ) => cos( deg2rad( $a ) ), $degrees ) );
        return (int) round( fmod( rad2deg( atan2( $sin, $cos ) ) + 360, 360 ) ) % 360;
    }

    /**
     * Map Yr.no symbol codes to WMO weather codes (used by wmo_description).
     */
    private static function yr_symbol_to_wmo( string $symbol ): int {
        // Strip _day/_night/_polartwilight suffix
        $base = preg_replace( '/_(?:day|night|polartwilight)$/', '', $symbol );
        // MET spells two of them "lightssleet..." and "lightssnow..."; accept both.
        $base = str_replace( 'lightss', 'lights', $base );
        $map  = [
            'clearsky'              => 0,
            'fair'                  => 1,
            'partlycloudy'          => 2,
            'cloudy'                => 3,
            'fog'                   => 45,
            'lightrainshowers'      => 61,
            'lightrain'             => 61,
            'rainshowers'           => 63,
            'rain'                  => 63,
            'heavyrainshowers'      => 65,
            'heavyrain'             => 65,
            'lightsleetshowers'     => 68,
            'lightsleet'            => 68,
            'sleetshowers'          => 68,
            'sleet'                 => 68,
            'heavysleetshowers'     => 68,
            'heavysleet'            => 68,
            'lightsnowshowers'      => 71,
            'lightsnow'             => 71,
            'snowshowers'           => 73,
            'snow'                  => 73,
            'heavysnowshowers'      => 75,
            'heavysnow'             => 75,
            'rainandthunder'        => 95,
            'lightrainandthunder'   => 95,
            'heavyrainandthunder'   => 95,
            'sleetandthunder'       => 95,
            'lightsleetandthunder'  => 95,
            'heavysleetandthunder'  => 95,
            'snowandthunder'        => 95,
            'lightsnowandthunder'   => 95,
            'heavysnowandthunder'   => 95,
            'lightrainshowersandthunder' => 95,
            'rainshowersandthunder' => 95,
            'heavyrainshowersandthunder' => 95,
            'lightsleetshowersandthunder' => 95,
            'sleetshowersandthunder' => 95,
            'heavysleetshowersandthunder' => 95,
            'lightsnowshowersandthunder' => 95,
            'snowshowersandthunder' => 95,
            'heavysnowshowersandthunder' => 95,
        ];
        return $map[ $base ] ?? 3; // Default: cloudy
    }

    /* ==================================================================
     * Location resolution
     * ================================================================*/

    public static function resolve_location(): array {
        $opts = get_option( 'naws_settings', [] );
        $mode = $opts['forecast_location'] ?? 'auto';

        if ( $mode === 'manual' ) {
            return self::resolve_manual_location( $opts );
        }
        return self::resolve_auto_location();
    }

    private static function resolve_auto_location(): array {
        $modules = NAWS_Database::get_modules( false );

        foreach ( $modules as $m ) {
            if ( ! empty( $m['latitude'] ) && ! empty( $m['longitude'] ) ) {
                return [
                    'lat'  => round( (float) $m['latitude'], 4 ),
                    'lon'  => round( (float) $m['longitude'], 4 ),
                    'name' => self::get_auto_location_name(),
                ];
            }
        }
        return [ 'error' => __( 'Station coordinates not available. Please sync your station first.', 'xtx-integration-for-netatmo' ) ];
    }

    private static function resolve_manual_location( array $opts ): array {
        $city    = trim( $opts['forecast_city'] ?? '' );
        $country = trim( $opts['forecast_country'] ?? '' );

        if ( $city === '' ) {
            return [ 'error' => __( 'No city specified. Please enter a city in the forecast settings.', 'xtx-integration-for-netatmo' ) ];
        }

        // Clean up city input: strip postcodes, slashes, commas
        // "Leipzig / 04105" → "Leipzig", "04105 Berlin" → "Berlin"
        $clean_city = preg_replace( '/[\d\/,]+/', ' ', $city );       // Remove digits, slashes, commas
        $clean_city = preg_replace( '/\s{2,}/', ' ', $clean_city );   // Collapse multiple spaces
        $clean_city = trim( $clean_city, ' -–' );                     // Trim dashes and spaces

        if ( $clean_city === '' ) {
            // Input was only numbers (PLZ only) – try original input
            $clean_city = $city;
        }

        // Check geocode cache
        $cache_input = md5( $clean_city . '|' . $country );
        $cached = get_transient( self::CACHE_KEY_GEO );
        if ( $cached !== false && is_array( $cached ) && ( $cached['_hash'] ?? '' ) === $cache_input ) {
            return empty( $cached['_missing'] ) ? $cached : self::location_not_found();
        }

        // Geocode via Open-Meteo (only city name, no PLZ – API doesn't support postcodes)
        $search = $clean_city;
        if ( $country !== '' ) {
            $search .= ' ' . $country;
        }

        $geo_url = add_query_arg( [
            'name'     => $search,
            'count'    => 5,
            'language' => strtolower( substr( determine_locale(), 0, 2 ) ),
            'format'   => 'json',
        ], self::GEOCODE_URL );

        // Same IP budget as the forecast itself, hence the same pause.
        if ( self::in_backoff( 'open_meteo' ) ) {
            return self::unavailable();
        }

        $response = wp_remote_get( $geo_url, [
            'timeout'    => 10,
            'user-agent' => self::user_agent(),
        ] );

        // Checked before reading the results: a 429 carries none, and used
        // to surface as "Location not found".
        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            self::start_backoff( 'open_meteo', 'Open-Meteo geocoding', $response );
            return self::unavailable();
        }

        $json    = json_decode( wp_remote_retrieve_body( $response ), true );
        $results = $json['results'] ?? [];

        if ( empty( $results ) ) {
            // Remembered under the input, so a corrected city is looked up at once.
            set_transient( self::CACHE_KEY_GEO, [ '_hash' => $cache_input, '_missing' => true ], self::GEO_MISS_TTL );
            return self::location_not_found();
        }

        // Prefer matching country code
        $best = $results[0];
        if ( $country !== '' ) {
            $cc = strtoupper( $country );
            foreach ( $results as $r ) {
                if ( strtoupper( $r['country_code'] ?? '' ) === $cc ) {
                    $best = $r;
                    break;
                }
            }
        }

        $location = [
            'lat'   => round( (float) $best['latitude'], 4 ),
            'lon'   => round( (float) $best['longitude'], 4 ),
            'name'  => self::build_location_name( $best ),
            '_hash' => $cache_input,
        ];

        set_transient( self::CACHE_KEY_GEO, $location, self::GEO_CACHE_TTL );
        return $location;
    }

    private static function location_not_found(): array {
        return [ 'error' => __( 'Location not found. Please check city name and country code.', 'xtx-integration-for-netatmo' ) ];
    }

    private static function build_location_name( array $geo ): string {
        $parts   = [];
        $parts[] = $geo['name'] ?? '';
        if ( ! empty( $geo['admin1'] ) && ( $geo['admin1'] ?? '' ) !== ( $geo['name'] ?? '' ) ) {
            $parts[] = $geo['admin1'];
        }
        $parts[] = $geo['country'] ?? '';
        return implode( ', ', array_filter( $parts ) );
    }

    /**
     * Build a location name out of what Netatmo sends with the station.
     *
     * Pure: the caller hands in the place array as it arrived.
     */
    public static function place_name( array $place ): string {
        $parts = [];
        foreach ( [ 'city', 'country' ] as $key ) {
            $value = isset( $place[ $key ] ) && is_string( $place[ $key ] ) ? trim( $place[ $key ] ) : '';
            if ( $value !== '' ) {
                $parts[] = $value;
            }
        }
        return implode( ', ', $parts );
    }

    /**
     * Get location name for auto mode.
     *
     * The name comes from Netatmo's own place data, which arrives with every
     * sync and is stored by NAWS_Database::save_module().
     *
     * It used to come from the geocoding API, which cannot work: that
     * endpoint searches BY NAME, and it was being handed coordinates.
     * Measured against the live service — `?name=51.35,12.37` answers HTTP
     * 200 with `{"generationtime_ms":0.18763542}` and no results key at all,
     * while `?name=Leipzig` returns Leipzig. Open-Meteo has no reverse
     * geocoding, so the call spent a five-second timeout to always fall
     * through to the placeholder. Netatmo already knows the city; asking a
     * second service was never necessary, and adding one that does reverse
     * lookups would mean another external service to declare.
     */
    private static function get_auto_location_name(): string {
        $opts = get_option( 'naws_settings', [] );
        $name = $opts['forecast_auto_name'] ?? '';
        if ( is_string( $name ) && $name !== '' ) {
            return $name;
        }

        $place = get_option( self::OPT_PLACE, [] );
        if ( is_array( $place ) ) {
            $from_place = self::place_name( $place );
            if ( $from_place !== '' ) {
                return $from_place;
            }
        }

        return __( 'Station Location', 'xtx-integration-for-netatmo' );
    }

    public static function get_location_name(): string {
        $location = self::resolve_location();
        return $location['name'] ?? __( 'Station Location', 'xtx-integration-for-netatmo' );
    }

    /* ==================================================================
     * Data normalisation
     * ================================================================*/

    private static function normalise( array $json, array $location ): array {
        $daily = $json['daily'] ?? [];
        $count = count( $daily['time'] ?? [] );
        $days  = [];

        for ( $i = 0; $i < $count; $i++ ) {
            $days[] = [
                'date'         => $daily['time'][ $i ]                            ?? '',
                'weathercode'  => (int) ( $daily['weathercode'][ $i ]             ?? 0 ),
                'temp_max'     => self::sf( $daily['temperature_2m_max'][ $i ]    ?? null ),
                'temp_min'     => self::sf( $daily['temperature_2m_min'][ $i ]    ?? null ),
                'feels_max'    => self::sf( $daily['apparent_temperature_max'][$i]?? null ),
                'feels_min'    => self::sf( $daily['apparent_temperature_min'][$i]?? null ),
                'precip_sum'   => self::sf( $daily['precipitation_sum'][ $i ]     ?? null ),
                'precip_prob'  => isset( $daily['precipitation_probability_max'][$i] ) ? (int) $daily['precipitation_probability_max'][$i] : null,
                'wind_max'     => self::sf( $daily['windspeed_10m_max'][ $i ]     ?? null ),
                'gust_max'     => self::sf( $daily['windgusts_10m_max'][ $i ]     ?? null ),
                'wind_dir'     => (int)($daily['winddirection_10m_dominant'][$i]  ?? 0 ),
                'sunrise'      => $daily['sunrise'][ $i ]                         ?? '',
                'sunset'       => $daily['sunset'][ $i ]                          ?? '',
            ];
        }

        return [
            'days'          => $days,
            'location'      => [ 'lat' => $location['lat'], 'lon' => $location['lon'] ],
            'location_name' => $location['name'] ?? '',
            'fetched_at'    => time(),
            'provider'      => 'open_meteo',
        ];
    }

    private static function sf( $v ): ?float {
        return ( $v !== null && is_numeric( $v ) ) ? round( (float) $v, 1 ) : null;
    }

    /* ==================================================================
     * WMO Weather Code mapping
     * ================================================================*/

    /**
     * WMO code → localised label and legacy icon id.
     *
     * The 'icon' half of the returned array was only ever consumed by
     * get_weather_svg(), which is deprecated and has no remaining callers;
     * icon selection today goes through NAWS_Weather_State::wmo_to_state().
     * 'icon' is therefore dead and can silently drift from wmo_to_state()'s
     * own mapping. Kept as-is because this method is public and the
     * 'label' half is still live. Do not treat 'icon' as authoritative.
     */
    public static function wmo_description( int $code, string $lang = '' ): array {
        // $lang is ignored since 2.0.0: these labels translate through the
        // WordPress locale like the rest of the plugin. The parameter stays so
        // that a theme snippet calling this with two arguments keeps working.
        unset( $lang );

        $map = [
            0    => [ __( 'Clear sky', 'xtx-integration-for-netatmo' ), 'clear' ],
            1    => [ __( 'Mainly clear', 'xtx-integration-for-netatmo' ), 'partly' ],
            2    => [ __( 'Partly cloudy', 'xtx-integration-for-netatmo' ), 'partly' ],
            3    => [ __( 'Overcast', 'xtx-integration-for-netatmo' ), 'cloudy' ],
            45   => [ __( 'Fog', 'xtx-integration-for-netatmo' ), 'fog' ],
            48   => [ __( 'Depositing rime fog', 'xtx-integration-for-netatmo' ), 'fog' ],
            51   => [ __( 'Light drizzle', 'xtx-integration-for-netatmo' ), 'drizzle' ],
            53   => [ __( 'Drizzle', 'xtx-integration-for-netatmo' ), 'drizzle' ],
            55   => [ __( 'Dense drizzle', 'xtx-integration-for-netatmo' ), 'drizzle' ],
            56   => [ __( 'Light freezing drizzle', 'xtx-integration-for-netatmo' ), 'freezing' ],
            57   => [ __( 'Dense freezing drizzle', 'xtx-integration-for-netatmo' ), 'freezing' ],
            61   => [ __( 'Light rain', 'xtx-integration-for-netatmo' ), 'rain-light' ],
            63   => [ __( 'Rain', 'xtx-integration-for-netatmo' ), 'rain' ],
            65   => [ __( 'Heavy rain', 'xtx-integration-for-netatmo' ), 'rain-heavy' ],
            66   => [ __( 'Light freezing rain', 'xtx-integration-for-netatmo' ), 'freezing' ],
            67   => [ __( 'Heavy freezing rain', 'xtx-integration-for-netatmo' ), 'freezing' ],
            68   => [ naws_label( 'wx_state_sleet' ), 'freezing' ],
            69   => [ naws_label( 'wx_state_sleet' ), 'freezing' ],
            71   => [ __( 'Light snow', 'xtx-integration-for-netatmo' ), 'snow-light' ],
            73   => [ __( 'Snow', 'xtx-integration-for-netatmo' ), 'snow' ],
            75   => [ __( 'Heavy snow', 'xtx-integration-for-netatmo' ), 'snow-heavy' ],
            77   => [ __( 'Snow grains', 'xtx-integration-for-netatmo' ), 'snow-light' ],
            80   => [ __( 'Light rain showers', 'xtx-integration-for-netatmo' ), 'shower' ],
            81   => [ __( 'Rain showers', 'xtx-integration-for-netatmo' ), 'shower' ],
            82   => [ __( 'Heavy rain showers', 'xtx-integration-for-netatmo' ), 'shower-heavy' ],
            85   => [ __( 'Snow showers', 'xtx-integration-for-netatmo' ), 'snow' ],
            86   => [ __( 'Heavy snow showers', 'xtx-integration-for-netatmo' ), 'snow-heavy' ],
            95   => [ __( 'Thunderstorm', 'xtx-integration-for-netatmo' ), 'thunder' ],
            96   => [ __( 'Thunderstorm with hail', 'xtx-integration-for-netatmo' ), 'thunder' ],
            99   => [ __( 'Heavy thunderstorm', 'xtx-integration-for-netatmo' ), 'thunder' ],
        ];

        $info = $map[ $code ] ?? [ __( 'Unknown', 'xtx-integration-for-netatmo' ), 'clear' ];
        return [ 'label' => $info[0], 'icon' => $info[1] ];
    }

    /**
     * Flat weather SVGs by icon id.
     *
     * @deprecated 1.8.0 Superseded by NAWS_Weather_Icons::render_inline(),
     *             which serves every weather display in the plugin from one
     *             set. Kept because it is public static and may sit in a
     *             user's own theme snippet; nothing in the plugin calls it.
     */
    public static function get_weather_svg( string $id ): string {
        $s = [
            'clear'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><circle cx="24" cy="24" r="10" fill="#f59e0b"/><g stroke="#f59e0b" stroke-width="2.5" stroke-linecap="round"><line x1="24" y1="2" x2="24" y2="8"/><line x1="24" y1="40" x2="24" y2="46"/><line x1="2" y1="24" x2="8" y2="24"/><line x1="40" y1="24" x2="46" y2="24"/><line x1="8.4" y1="8.4" x2="12.6" y2="12.6"/><line x1="35.4" y1="35.4" x2="39.6" y2="39.6"/><line x1="8.4" y1="39.6" x2="12.6" y2="35.4"/><line x1="35.4" y1="12.6" x2="39.6" y2="8.4"/></g></svg>',
            'partly'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><circle cx="18" cy="16" r="8" fill="#f59e0b"/><g stroke="#f59e0b" stroke-width="2" stroke-linecap="round"><line x1="18" y1="2" x2="18" y2="6"/><line x1="6" y1="16" x2="2" y2="16"/><line x1="8" y1="6" x2="10.5" y2="8.5"/><line x1="28" y1="6" x2="25.5" y2="8.5"/></g><path d="M14 30a8 8 0 0 1 8-8h8a7 7 0 0 1 7 7v1a5 5 0 0 1-5 5H18a6 6 0 0 1-4-10Z" fill="#94a3b8" opacity=".85"/></svg>',
            'cloudy'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><path d="M10 34a8 8 0 0 1 4-15 10 10 0 0 1 19-3 8 8 0 0 1 5 14Z" fill="#94a3b8"/></svg>',
            'fog'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><g stroke="#94a3b8" stroke-width="3" stroke-linecap="round"><line x1="8" y1="16" x2="40" y2="16"/><line x1="6" y1="24" x2="42" y2="24"/><line x1="10" y1="32" x2="38" y2="32"/></g></svg>',
            'drizzle'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><path d="M10 26a7 7 0 0 1 3-13 9 9 0 0 1 17-2 7 7 0 0 1 4 12Z" fill="#94a3b8"/><g stroke="#60a5fa" stroke-width="2" stroke-linecap="round"><line x1="15" y1="32" x2="14" y2="36"/><line x1="24" y1="32" x2="23" y2="36"/><line x1="33" y1="32" x2="32" y2="36"/></g></svg>',
            'rain-light'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><path d="M10 26a7 7 0 0 1 3-13 9 9 0 0 1 17-2 7 7 0 0 1 4 12Z" fill="#94a3b8"/><g stroke="#3b82f6" stroke-width="2" stroke-linecap="round"><line x1="15" y1="31" x2="13" y2="38"/><line x1="24" y1="31" x2="22" y2="38"/><line x1="33" y1="31" x2="31" y2="38"/></g></svg>',
            'rain'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><path d="M10 24a7 7 0 0 1 3-13 9 9 0 0 1 17-2 7 7 0 0 1 4 12Z" fill="#64748b"/><g stroke="#3b82f6" stroke-width="2.5" stroke-linecap="round"><line x1="14" y1="30" x2="11" y2="40"/><line x1="21" y1="30" x2="18" y2="40"/><line x1="28" y1="30" x2="25" y2="40"/><line x1="35" y1="30" x2="32" y2="40"/></g></svg>',
            'rain-heavy'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><path d="M10 22a7 7 0 0 1 3-13 9 9 0 0 1 17-2 7 7 0 0 1 4 12Z" fill="#475569"/><g stroke="#2563eb" stroke-width="3" stroke-linecap="round"><line x1="12" y1="28" x2="8" y2="42"/><line x1="20" y1="28" x2="16" y2="42"/><line x1="28" y1="28" x2="24" y2="42"/><line x1="36" y1="28" x2="32" y2="42"/></g></svg>',
            'freezing'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><path d="M10 24a7 7 0 0 1 3-13 9 9 0 0 1 17-2 7 7 0 0 1 4 12Z" fill="#94a3b8"/><g stroke="#38bdf8" stroke-width="2" stroke-linecap="round"><line x1="14" y1="30" x2="12" y2="38"/><line x1="24" y1="30" x2="22" y2="38"/><line x1="34" y1="30" x2="32" y2="38"/></g><g fill="#38bdf8"><circle cx="12" cy="40" r="2"/><circle cx="22" cy="40" r="2"/><circle cx="32" cy="40" r="2"/></g></svg>',
            'snow-light'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><path d="M10 24a7 7 0 0 1 3-13 9 9 0 0 1 17-2 7 7 0 0 1 4 12Z" fill="#94a3b8"/><g fill="#bfdbfe"><circle cx="16" cy="33" r="2"/><circle cx="24" cy="36" r="2"/><circle cx="32" cy="33" r="2"/></g></svg>',
            'snow'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><path d="M10 22a7 7 0 0 1 3-13 9 9 0 0 1 17-2 7 7 0 0 1 4 12Z" fill="#64748b"/><g fill="#93c5fd"><circle cx="14" cy="30" r="2.5"/><circle cx="24" cy="33" r="2.5"/><circle cx="34" cy="30" r="2.5"/><circle cx="19" cy="38" r="2.5"/><circle cx="29" cy="38" r="2.5"/></g></svg>',
            'snow-heavy'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><path d="M10 20a7 7 0 0 1 3-13 9 9 0 0 1 17-2 7 7 0 0 1 4 12Z" fill="#475569"/><g fill="#60a5fa"><circle cx="12" cy="28" r="3"/><circle cx="24" cy="28" r="3"/><circle cx="36" cy="28" r="3"/><circle cx="18" cy="36" r="3"/><circle cx="30" cy="36" r="3"/></g></svg>',
            'shower'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><circle cx="16" cy="12" r="6" fill="#f59e0b" opacity=".7"/><path d="M12 26a7 7 0 0 1 3-11 8 8 0 0 1 15-2 6 6 0 0 1 3 10Z" fill="#94a3b8"/><g stroke="#3b82f6" stroke-width="2" stroke-linecap="round"><line x1="18" y1="31" x2="16" y2="38"/><line x1="27" y1="31" x2="25" y2="38"/></g></svg>',
            'shower-heavy'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><path d="M10 24a7 7 0 0 1 3-13 9 9 0 0 1 17-2 7 7 0 0 1 4 12Z" fill="#64748b"/><g stroke="#2563eb" stroke-width="2.5" stroke-linecap="round"><line x1="14" y1="30" x2="11" y2="40"/><line x1="22" y1="30" x2="19" y2="40"/><line x1="30" y1="30" x2="27" y2="40"/><line x1="38" y1="30" x2="35" y2="40"/></g></svg>',
            'thunder'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><path d="M10 22a7 7 0 0 1 3-13 9 9 0 0 1 17-2 7 7 0 0 1 4 12Z" fill="#475569"/><polygon points="22,26 18,34 23,34 20,44 32,32 26,32 29,26" fill="#facc15"/><g stroke="#3b82f6" stroke-width="2" stroke-linecap="round"><line x1="12" y1="28" x2="10" y2="36"/><line x1="38" y1="28" x2="36" y2="36"/></g></svg>',
        ];
        return $s[$id] ?? $s['clear'];
    }

    /* ==================================================================
     * Date/Weekday helpers
     * ================================================================*/

    public static function weekday_short( string $date ): string {
        $dow = (int) gmdate( 'w', strtotime( $date ) );
        $days = [
            __( 'Sun', 'xtx-integration-for-netatmo' ), __( 'Mon', 'xtx-integration-for-netatmo' ), __( 'Tue', 'xtx-integration-for-netatmo' ), __( 'Wed', 'xtx-integration-for-netatmo' ), __( 'Thu', 'xtx-integration-for-netatmo' ), __( 'Fri', 'xtx-integration-for-netatmo' ), __( 'Sat', 'xtx-integration-for-netatmo' ),
        ];
        return $days[ $dow ];
    }

    public static function weekday_full( string $date ): string {
        $dow = (int) gmdate( 'w', strtotime( $date ) );
        $days = [
            __( 'Sunday', 'xtx-integration-for-netatmo' ), __( 'Monday', 'xtx-integration-for-netatmo' ), __( 'Tuesday', 'xtx-integration-for-netatmo' ), __( 'Wednesday', 'xtx-integration-for-netatmo' ), __( 'Thursday', 'xtx-integration-for-netatmo' ), __( 'Friday', 'xtx-integration-for-netatmo' ), __( 'Saturday', 'xtx-integration-for-netatmo' ),
        ];
        return $days[ $dow ];
    }

    public static function date_short( string $date ): string {
        $ts = strtotime( $date );
        $m  = [ '', __( 'Jan', 'xtx-integration-for-netatmo' ), __( 'Feb', 'xtx-integration-for-netatmo' ), __( 'Mar', 'xtx-integration-for-netatmo' ), __( 'Apr', 'xtx-integration-for-netatmo' ), __( 'May', 'xtx-integration-for-netatmo' ), __( 'Jun', 'xtx-integration-for-netatmo' ), __( 'Jul', 'xtx-integration-for-netatmo' ), __( 'Aug', 'xtx-integration-for-netatmo' ), __( 'Sep', 'xtx-integration-for-netatmo' ), __( 'Oct', 'xtx-integration-for-netatmo' ), __( 'Nov', 'xtx-integration-for-netatmo' ), __( 'Dec', 'xtx-integration-for-netatmo' ) ];

        return sprintf(
            /* translators: 1: day of the month, 2: abbreviated month name. */
            _x( '%2$s %1$s', 'short date', 'xtx-integration-for-netatmo' ),
            gmdate( 'd', $ts ),
            $m[ (int) gmdate( 'n', $ts ) ]
        );
    }

    public static function is_today( string $date ): bool {
        return $date === wp_date( 'Y-m-d' );
    }
}
