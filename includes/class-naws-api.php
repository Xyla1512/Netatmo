<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class NAWS_API {

    const TOKEN_URL      = 'https://api.netatmo.com/oauth2/token';
    const STATIONS_URL   = 'https://api.netatmo.com/api/getstationsdata';
    const MEASURE_URL    = 'https://api.netatmo.com/api/getmeasure';
    const HOMESDATA_URL  = 'https://api.netatmo.com/api/homesdata';

    /** How many times one polling cycle asks again after a transient failure. */
    const MAX_FETCH_ATTEMPTS = 3;

    /** Wait used when the server names no Retry-After we can act on. */
    const RETRY_WAIT_DEFAULT = 5;

    /** Longest wait we are willing to sit out inside a single request. */
    const RETRY_WAIT_MAX = 15;

    /** Row in wp_options that lets only one process renew the token at a time. */
    const TOKEN_LOCK = 'naws_token_lock';

    /** Longer than the slowest renewal: 3 x 30 s timeout + 3 s + 6 s pause. */
    const TOKEN_LOCK_TTL = 180;

    /** Seconds to wait for another process that is renewing the token. */
    const TOKEN_LOCK_WAIT = 10;

    /** Renew this long before the token really expires. */
    const TOKEN_BUFFER = 900;

    /**
     * Option: per rain gauge, the newest timestamp up to which the stored
     * `Rain` series is complete. See fill_rain_ticks().
     */
    const OPT_RAIN_TICKS = 'naws_rain_ticks';

    private string $client_id;
    private string $client_secret;
    private string $access_token;
    private string $refresh_token;
    private int    $token_expiry;

    public function __construct() {
        $options = get_option( 'naws_settings', [] );
        // Transparent decrypt if values were encrypted by an older version
        $cid = $options['client_id']     ?? '';
        $cse = $options['client_secret'] ?? '';
        $this->client_id     = NAWS_Crypto::is_encrypted( $cid ) ? NAWS_Crypto::decrypt( $cid ) : $cid;
        $this->client_secret = NAWS_Crypto::is_encrypted( $cse ) ? NAWS_Crypto::decrypt( $cse ) : $cse;
        $this->access_token  = NAWS_Crypto::get_option( 'naws_access_token', '' );
        $this->refresh_token = NAWS_Crypto::get_option( 'naws_refresh_token', '' );
        $this->token_expiry  = (int) get_option( 'naws_token_expiry', 0 );
    }

    // ----------------------------------------------------------------
    // Authentication
    // ----------------------------------------------------------------

    /**
     * Check if we have a valid access token
     */
    public function is_authenticated() {
        return ! empty( $this->access_token ) && time() < $this->token_expiry - 60;
    }

    /**
     * Exchange an authorization code for tokens (OAuth2 flow)
     */
    public function exchange_code( $code, $redirect_uri ) {
        $response = wp_remote_post( self::TOKEN_URL, [
            'body' => [
                'grant_type'    => 'authorization_code',
                'client_id'     => $this->client_id,
                'client_secret' => $this->client_secret,
                'code'          => $code,
                'redirect_uri'  => $redirect_uri,
                'scope'         => 'read_station',
            ],
            'timeout' => 30,
        ] );

        // Let a renewal that is under way store its tokens first, so that this
        // login is the last word. If it hangs, store anyway: someone is
        // sitting in front of this, and the renewal checks before it writes.
        $lock = $this->wait_for_token_lock();
        try {
            return $this->handle_token_response( $response );
        } finally {
            self::release_token_lock( $lock );
        }
    }

    /**
     * Refresh access token using refresh_token.
     *
     * Cron, import, manual sync and watchdog can all get here at the same
     * moment. Netatmo may rotate the refresh token, so a second request with
     * the old one would be told invalid_grant. Only one process therefore
     * asks; the others wait for it and take over what it stored.
     */
    public function refresh_access_token() {
        if ( empty( $this->refresh_token ) ) {
            return self::no_refresh_token_error();
        }

        $lock = $this->wait_for_token_lock();
        if ( '' === $lock ) {
            return self::refresh_busy_error();
        }

        try {
            $stored = self::read_stored_tokens();
            if ( null !== $stored ) {
                if ( $this->adopt_if_renewed( $stored ) ) {
                    return true;
                }
                if ( '' === $stored['refresh'] ) {
                    self::forget_cached_options();
                    return self::no_refresh_token_error();
                }
                $this->refresh_token = $stored['refresh'];
            }
            return $this->request_refresh();
        } finally {
            self::release_token_lock( $lock );
        }
    }

    /**
     * Ask Netatmo for a new token. Only called while holding the token lock.
     * Retries up to 3 times on transient network errors (not on auth errors).
     */
    private function request_refresh() {
        $max_attempts = 3;
        $last_error   = null;

        for ( $attempt = 1; $attempt <= $max_attempts; $attempt++ ) {
            if ( $attempt > 1 ) {
                $this->pause( ( $attempt - 1 ) * 3 );
            }

            $response = wp_remote_post( self::TOKEN_URL, [
                'body' => [
                    'grant_type'    => 'refresh_token',
                    'client_id'     => $this->client_id,
                    'client_secret' => $this->client_secret,
                    'refresh_token' => $this->refresh_token,
                ],
                'timeout' => 30,
            ] );

            if ( is_wp_error( $response ) ) {
                $last_error = $response;
                continue;
            }

            $http_code = wp_remote_retrieve_response_code( $response );
            $body      = json_decode( wp_remote_retrieve_body( $response ), true );

            if ( $http_code >= 500 ) {
                $last_error = new WP_Error( 'server_error', "Netatmo server error (HTTP {$http_code})" );
                continue;
            }

            // A 429 from a proxy may come without a JSON body.
            if ( isset( $body['error'] ) || 429 === (int) $http_code ) {
                if ( in_array( $body['error'] ?? '', [ 'invalid_grant', 'invalid_token' ], true ) ) {
                    // Only the token that was refused may be thrown away. A
                    // newer one (a new login, or a process that took the lock
                    // over) is good, and an unreadable database proves nothing.
                    $stored = self::read_stored_tokens();
                    if ( null === $stored ) {
                        return self::refresh_busy_error();
                    }
                    if ( $stored['refresh'] !== $this->refresh_token ) {
                        return $this->yield_to_stored( $stored );
                    }
                    delete_option( 'naws_access_token' );
                    delete_option( 'naws_refresh_token' );
                    delete_option( 'naws_token_expiry' );
                    update_option( 'naws_auth_required', true );
                    return new WP_Error( 'token_expired',
                        'Refresh token expired or revoked. Please re-authenticate in Settings.'
                    );
                }
                return self::token_error( (int) $http_code, $body );
            }

            // Reconnected or disconnected while Netatmo was answering: that
            // decision stands and must not be overwritten. If the database
            // cannot be read, store: this token cannot be fetched again.
            $stored = self::read_stored_tokens();
            if ( null !== $stored && $stored['refresh'] !== $this->refresh_token ) {
                return $this->yield_to_stored( $stored );
            }

            return $this->handle_token_response( $response );
        }

        return $last_error ?? new WP_Error( 'refresh_failed', 'Token refresh failed after 3 attempts.' );
    }

    /** Wait between attempts; a method so that tests need not sit it out. */
    protected function pause( int $seconds ): void {
        sleep( $seconds );
    }

    /**
     * Get the token lock, waiting up to TOKEN_LOCK_WAIT seconds for it.
     *
     * @return string  The owner's mark for release_token_lock(), '' if the
     *                 lock stayed taken.
     */
    private function wait_for_token_lock(): string {
        for ( $waited = 0; ; $waited++ ) {
            $lock = self::acquire_token_lock();
            if ( '' !== $lock || $waited >= self::TOKEN_LOCK_WAIT ) {
                return $lock;
            }
            $this->pause( 1 );
        }
    }

    /**
     * Same pattern as NAWS_Import_Job::acquire_lock(): INSERT IGNORE on the
     * unique option_name is atomic, and the row is never read through
     * get_option(), so no object cache gets in the way. The value also names
     * the owner, so a process that overran the TTL cannot release the lock of
     * the one that took over.
     */
    private static function acquire_token_lock(): string {
        global $wpdb;
        $now  = time();
        $mine = $now . '|' . bin2hex( random_bytes( 8 ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic lock row, must bypass the options cache
        $insert = "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')";
        if ( 1 === (int) $wpdb->query( $wpdb->prepare( $insert, self::TOKEN_LOCK, $mine ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $insert is a fixed string with placeholders
            return $mine;
        }
        $held = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::TOKEN_LOCK ) );
        // abs(): a lock from the future (clock set back) must not block either.
        if ( '' !== $held && abs( $now - (int) $held ) > self::TOKEN_LOCK_TTL ) {
            // Delete only the stale row we saw, so two takers cannot both succeed.
            self::release_token_lock( $held );
            if ( 1 === (int) $wpdb->query( $wpdb->prepare( $insert, self::TOKEN_LOCK, $mine ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- see above
                return $mine;
            }
        }
        // phpcs:enable
        return '';
    }

    /** Remove the lock row, but only while it still carries this mark. */
    private static function release_token_lock( string $mark ): void {
        if ( '' === $mark ) {
            return;
        }
        global $wpdb;
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::TOKEN_LOCK, $mark ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lock row, see acquire_token_lock()
    }

    /**
     * The tokens as they are in the database right now. get_option() would
     * answer from this request's cache, which predates the other process.
     *
     * @return array{access:string,refresh:string,expiry:int}|null  Null when
     *         the database could not be read, which is not "no tokens".
     */
    private static function read_stored_tokens(): ?array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN (%s, %s, %s)", 'naws_access_token', 'naws_refresh_token', 'naws_token_expiry' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- must see what another process just wrote
        if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
            return null;
        }
        $values = [];
        foreach ( $rows as $row ) {
            $values[ $row->option_name ] = $row->option_value;
        }
        return [
            'access'  => NAWS_Crypto::decrypt( $values['naws_access_token'] ?? '' ),
            'refresh' => NAWS_Crypto::decrypt( $values['naws_refresh_token'] ?? '' ),
            'expiry'  => (int) ( $values['naws_token_expiry'] ?? 0 ),
        ];
    }

    /** Take over the stored tokens if another process renewed them. */
    private function adopt_if_renewed( array $stored ): bool {
        if ( '' === $stored['access'] || '' === $stored['refresh']
            || $stored['expiry'] <= time() + self::TOKEN_BUFFER
            || ( $stored['access'] === $this->access_token && $stored['expiry'] <= $this->token_expiry ) ) {
            return false;
        }
        $this->access_token  = $stored['access'];
        $this->refresh_token = $stored['refresh'];
        $this->token_expiry  = $stored['expiry'];
        self::forget_cached_options();
        return true;
    }

    /** Someone else changed the stored tokens meanwhile: theirs count. */
    private function yield_to_stored( array $stored ) {
        if ( $this->adopt_if_renewed( $stored ) ) {
            return true;
        }
        self::forget_cached_options();
        return '' === $stored['refresh'] ? self::no_refresh_token_error() : self::refresh_busy_error();
    }

    /** Later get_option() calls of this request shall see the new state too. */
    private static function forget_cached_options(): void {
        foreach ( [ 'alloptions', 'notoptions', 'naws_access_token', 'naws_refresh_token', 'naws_token_expiry', 'naws_auth_required' ] as $key ) {
            wp_cache_delete( $key, 'options' );
        }
    }

    private static function no_refresh_token_error(): WP_Error {
        return new WP_Error(
            'no_refresh_token',
            'No refresh token available. Please re-authenticate via Settings.'
        );
    }

    /** Temporary: not in NAWS_Import_Job::AUTH_CODES, so callers try again. */
    private static function refresh_busy_error(): WP_Error {
        return new WP_Error(
            'token_refresh_busy',
            'The Netatmo token is being renewed by another process. The next run will try again.'
        );
    }

    /**
     * What may be kept of a token response for support: the status, which
     * fields came, and the error. Never a value - a successful answer carries
     * both tokens. Pure.
     *
     * @param int|string $http_code HTTP status.
     * @param mixed      $body      Decoded response body.
     */
    public static function debug_record( $http_code, $body ): array {
        $body   = is_array( $body ) ? $body : [];
        $record = [
            'http_code' => (int) $http_code,
            'keys'      => array_keys( $body ),
        ];
        if ( isset( $body['error'] ) ) {
            $record['error'] = substr( self::error_text( $body['error'] ), 0, 200 );
        }
        if ( isset( $body['error_description'] ) && is_string( $body['error_description'] ) ) {
            $record['error_description'] = substr( $body['error_description'], 0, 200 );
        }
        return $record;
    }

    /** Netatmo's `error`: an OAuth string, or an object with code and message. */
    private static function error_text( $error ): string {
        if ( ! is_array( $error ) ) {
            return is_scalar( $error ) ? (string) $error : 'Unknown error';
        }
        $text = isset( $error['message'] ) && is_string( $error['message'] ) ? $error['message'] : 'Unknown error';
        return isset( $error['code'] ) && is_scalar( $error['code'] ) ? sprintf( '%s (Netatmo code %d)', $text, $error['code'] ) : $text;
    }

    /**
     * The error for a token request Netatmo refused.
     *
     * 'netatmo_auth_error' is in NAWS_Import_Job::AUTH_CODES and halts the
     * import until someone logs in again, so a used-up quota or an outage must
     * not carry it. Those get their own code and the data that
     * NAWS_Import_Job::classify_error() reads.
     */
    private static function token_error( int $http_code, $body ): WP_Error {
        $body    = is_array( $body ) ? $body : [];
        $error   = $body['error'] ?? '';
        $netatmo = is_array( $error ) && isset( $error['code'] ) && is_scalar( $error['code'] ) ? (int) $error['code'] : null;

        if ( isset( $body['error_description'] ) && is_string( $body['error_description'] ) ) {
            $msg = $body['error_description'];
        } elseif ( null !== $netatmo ) {
            $msg = substr( self::error_text( $error ), 0, -1 ) . sprintf( ', HTTP %d)', $http_code );
        } elseif ( '' !== $error ) {
            $msg = self::error_text( $error );
        } else {
            $msg = sprintf( 'Netatmo answered HTTP %d without details.', $http_code );
        }

        if ( 'too_many_requests' === $error || self::is_rate_limited( $http_code, $netatmo ) ) {
            return new WP_Error( 'token_request_failed', $msg, [ 'http' => 429, 'netatmo' => $netatmo ] );
        }
        if ( $http_code >= 500 || 27 === $netatmo || in_array( $error, [ 'temporarily_unavailable', 'server_error' ], true ) ) {
            // An outage reported with 401 or 403 is still one; those two
            // numbers would be read as a lost login.
            return new WP_Error( 'token_request_failed', $msg, [ 'http' => max( $http_code, 503 ), 'netatmo' => $netatmo ] );
        }
        return new WP_Error( 'netatmo_auth_error', $msg, [ 'http' => $http_code, 'netatmo' => $netatmo ] );
    }

    /**
     * Process token response and store tokens
     */
    private function handle_token_response( $response ) {
        if ( is_wp_error( $response ) ) {
            update_option( 'naws_oauth_debug', 'WP_Error: ' . $response->get_error_message() );
            return $response;
        }

        $http_code = wp_remote_retrieve_response_code( $response );
        $body      = json_decode( wp_remote_retrieve_body( $response ), true );

        // Store debug info (helpful for support, auto-cleared on success)
        update_option( 'naws_oauth_debug', self::debug_record( $http_code, $body ) + [ 'time' => time() ] );

        if ( isset( $body['error'] ) ) {
            return self::token_error( (int) $http_code, $body );
        }

        if ( empty( $body['access_token'] ) ) {
            // Not the raw answer: this message reaches the cron log and mails,
            // and a cut-off answer can still contain a token.
            return new WP_Error( 'invalid_response',
                sprintf(
                    'Invalid response from Netatmo (HTTP %d). Fields: %s',
                    $http_code,
                    is_array( $body ) && $body ? implode( ', ', array_keys( $body ) ) : 'none (no JSON)'
                )
            );
        }

        $this->access_token  = $body['access_token'];
        $this->token_expiry  = time() + intval( $body['expires_in'] ?? 10800 );

        // The cache of this request may predate the wait for the lock. If the
        // rows were deleted meanwhile, update_option() would still see the old
        // value, send an UPDATE that hits no row, and store nothing.
        self::forget_cached_options();

        // Netatmo ALWAYS returns a refresh_token on initial authorization.
        // On refresh_token grants it may or may not rotate it - keep old one if missing.
        $stored_ok = true;
        if ( ! empty( $body['refresh_token'] ) ) {
            $this->refresh_token = $body['refresh_token'];
            $stored_ok = NAWS_Crypto::save_option( 'naws_refresh_token', $this->refresh_token );
        }

        if ( ! NAWS_Crypto::save_option( 'naws_access_token', $this->access_token ) ) {
            $stored_ok = false;
        }

        // The expiry only once both tokens are stored: it would promise three
        // hours of validity for a token that is not there, and ensure_token()
        // would sit out those hours before trying again. false from
        // update_option() can also mean "unchanged", hence the second look.
        if ( $stored_ok && ! update_option( 'naws_token_expiry', $this->token_expiry )
            && (int) get_option( 'naws_token_expiry', 0 ) !== $this->token_expiry ) {
            $stored_ok = false;
        }

        // The refresh token cannot be fetched again, so a failure here is
        // worth remembering past this request - the settings page turns it
        // into a sentence. It is cleared as soon as a write succeeds.
        if ( ! $stored_ok ) {
            error_log( 'NAWS Crypto: could not store the Netatmo tokens encrypted' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            update_option( 'naws_crypto_write_failed', time(), false );

            // The debug record stays: a write that failed is when someone
            // needs to read it. Reporting this as an error is what keeps the OAuth return
            // from putting a green "connected" next to the red notice.
            return new WP_Error( 'crypto_write_failed',
                'Connected to Netatmo, but the tokens could not be stored encrypted. See the encryption notice on the settings page.'
            );
        }

        delete_option( 'naws_crypto_write_failed' );

        // Clear debug log on success
        delete_option( 'naws_oauth_debug' );

        return true;
    }

    /**
     * Ensure we have a valid token, refreshing proactively 15 min before expiry.
     * Also blocks execution if re-authentication is required.
     */
    private function ensure_token() {
        // If re-auth is required (e.g. refresh token was revoked) stop immediately
        if ( get_option( 'naws_auth_required' ) ) {
            return new WP_Error( 'auth_required',
                'Re-authentication required. Please visit Settings and reconnect.'
            );
        }

        // Proactive renewal: refresh 15 minutes BEFORE the token actually expires
        // This avoids race conditions where cron fires just as the token expires
        if ( ! empty( $this->access_token ) && time() < ( $this->token_expiry - self::TOKEN_BUFFER ) ) {
            return true;
        }

        $result = $this->refresh_access_token();

        // Another process is still renewing, but ours is good for a while yet.
        if ( is_wp_error( $result ) && 'token_refresh_busy' === $result->get_error_code() && $this->is_authenticated() ) {
            return true;
        }
        return $result;
    }

    // ----------------------------------------------------------------
    // API Requests
    // ----------------------------------------------------------------

    /**
     * Decide whether a failed Netatmo answer deserves another attempt.
     *
     * Pure function: no clock, no options, no HTTP. Same shape as
     * NAWS_Cron::backoff_interval(), and covered by tests/test-api-retry.php.
     *
     * @param  int      $http_code    HTTP status, or 0 when no response arrived.
     * @param  int|null $error_code   Netatmo's error.code, when the body had one.
     * @param  mixed    $retry_after  Raw Retry-After header value.
     * @param  int      $attempt      Which attempt just failed, 1-based.
     * @return int|null               Seconds to wait, or null to give up.
     */
    public static function retry_delay( $http_code, $error_code, $retry_after, $attempt ) {
        if ( $attempt >= self::MAX_FETCH_ATTEMPTS ) {
            return null;
        }

        $http_code  = (int) $http_code;
        $error_code = ( null === $error_code ) ? null : (int) $error_code;

        // 0 means the request never reached an answer at all (timeout, DNS).
        // Code 27 is Netatmo's "service temporarily unavailable"; it usually
        // rides along with a 503, but the body is the more reliable of the two.
        $transient = ( 0 === $http_code )
            || ( $http_code >= 500 )
            || ( 27 === $error_code );

        if ( ! $transient ) {
            return null;
        }

        // Only the plain-integer form of Retry-After is acted on. The HTTP-date
        // form is legal too, but reading it needs a clock, and this decision
        // stays pure. A server asking for longer than we may sit out in one
        // request is not shortened to fit -- the next polling cycle is the
        // answer to that, not a call it never asked for.
        if ( is_numeric( $retry_after ) ) {
            $wait = (int) $retry_after;
            if ( $wait > self::RETRY_WAIT_MAX ) {
                return null;
            }
            if ( $wait >= 1 ) {
                return $wait;
            }
        }

        return self::RETRY_WAIT_DEFAULT;
    }

    /**
     * Did Netatmo refuse because the user's hourly quota is used up?
     *
     * The answer's form from 2027-03-01 is not documented: Netatmo has
     * historically sent HTTP 403 with error code 26 ("user usage reached"),
     * HTTP 429 is the usual form elsewhere. Both count. Pure function.
     *
     * @param  int      $http_code  HTTP status.
     * @param  int|null $error_code Netatmo's error.code, if any.
     * @return bool
     */
    public static function is_rate_limited( int $http_code, ?int $error_code ): bool {
        return 429 === $http_code || 26 === $error_code;
    }

    /**
     * Get all station data with modules and dashboard_data.
     *
     * Netatmo answers this endpoint with HTTP 503, error code 27 and
     * "Retry-After: 5" when it is briefly out of breath. Measured in the cron
     * context of the reference installation on 2026-08-22, and visible in the
     * log well before that: bursts of one to three cycles, several times an
     * hour, heaviest overnight. Treating that as a final answer threw away a
     * whole ten-minute cycle over an outage the server itself expected to last
     * five seconds -- while refresh_access_token(), against the very same host,
     * has always knocked three times. That asymmetry was the bug. Netatmo's
     * hiccup is not something this plugin can fix.
     *
     * @param  bool $_refreshed  Internal: true once a token refresh has been
     *                           tried, so an expired token cannot recurse.
     * @return array|WP_Error    The devices, or the final error.
     */
    public function get_stations_data( $_refreshed = false ) {
        $refresh = $this->ensure_token();
        if ( is_wp_error( $refresh ) ) return $refresh;

        $url = add_query_arg( [ 'get_favorites' => 'false' ], self::STATIONS_URL );

        for ( $attempt = 1; $attempt <= self::MAX_FETCH_ATTEMPTS; $attempt++ ) {
            NAWS_Call_Counter::record();
            $response = wp_remote_get( $url, [
                'headers' => [ 'Authorization' => 'Bearer ' . $this->access_token ],
                'timeout' => 30,
            ] );

            $no_answer  = is_wp_error( $response );
            $http_code  = $no_answer ? 0 : (int) wp_remote_retrieve_response_code( $response );
            $data       = $no_answer ? null : json_decode( wp_remote_retrieve_body( $response ), true );
            $error_code = isset( $data['error']['code'] ) ? (int) $data['error']['code'] : null;

            // An expired token is not a server fault, so it must not eat a
            // retry. Refresh once and start over -- the guard mirrors the one
            // get_measure() has always carried against endless recursion.
            if ( 3 === $error_code && ! $_refreshed ) {
                $refresh = $this->refresh_access_token();
                if ( is_wp_error( $refresh ) ) return $refresh;
                return $this->get_stations_data( true );
            }

            $wait = self::retry_delay(
                $http_code,
                $error_code,
                $no_answer ? '' : wp_remote_retrieve_header( $response, 'retry-after' ),
                $attempt
            );

            if ( null !== $wait ) {
                sleep( $wait );
                continue;
            }

            if ( $no_answer ) {
                return $response;
            }

            // Gate on the error key, not on the code: Netatmo always sends one,
            // but an error without a code is still an error, and reading the
            // code alone would hand it back as an empty device list.
            if ( isset( $data['error'] ) ) {
                // The code and the status belong in the message. Without them
                // the cron log cannot tell a Netatmo outage from a bad token,
                // which is exactly the question one asks while reading it.
                return new WP_Error( 'api_error', sprintf(
                    '%s (Netatmo code %s, HTTP %d)',
                    $data['error']['message'] ?? 'Unknown API error',
                    null === $error_code ? '?' : $error_code,
                    $http_code
                ), [ 'http' => $http_code, 'netatmo' => $error_code ] );
            }

            // A refusal without a JSON error body (a bare 429 from a proxy, an
            // HTML error page) must not pass for an account without stations.
            if ( $http_code >= 400 ) {
                return new WP_Error( 'api_error', sprintf( 'Netatmo answered HTTP %d without details.', $http_code ), [ 'http' => $http_code, 'netatmo' => null ] );
            }

            return $data['body']['devices'] ?? [];
        }

        // Unreachable while retry_delay() gives up at MAX_FETCH_ATTEMPTS. Kept
        // so that changing either constant alone cannot silently return null.
        return new WP_Error( 'api_error', 'Netatmo request gave up without an answer.' );
    }

    /**
     * Get historical measure data
     *
     * @param string $device_id   MAC address of main station
     * @param string $module_id   MAC address of module (or same as device_id for main)
     * @param array  $types       e.g. ['Temperature','Humidity']
     * @param int    $date_begin  Unix timestamp
     * @param int    $date_end    Unix timestamp
     * @param string $scale       '30min','1hour','3hours','1day','1week','1month','max'
     * @param bool   $optimize    Optimize data (bool)
     * @param int    $limit       Max 1024 per call
     */
    public function get_measure( $device_id, $module_id, $types, $date_begin, $date_end, $scale = '30min', $optimize = false, $limit = 1024, $real_time = false, $_retry = false ) {
        $refresh = $this->ensure_token();
        if ( is_wp_error( $refresh ) ) return $refresh;

        // Build POST body
        // IMPORTANT: for the main station (NAMain), device_id == module_id.
        // Sending module_id identical to device_id causes HTTP 400.
        // Solution: omit module_id when they are the same.
        $body = [
            'device_id'  => $device_id,
            'type'       => implode( ',', (array) $types ),
            'scale'      => $scale,
            'date_begin' => $date_begin,
            'date_end'   => $date_end,
            'optimize'   => $optimize ? 'true' : 'false',
            'real_time'  => $real_time ? 'true' : 'false',
            'limit'      => min( $limit, 1024 ),
        ];

        // Only add module_id when it differs from device_id (i.e. external modules)
        if ( ! empty( $module_id ) && $module_id !== $device_id ) {
            $body['module_id'] = $module_id;
        }

        // Same transient answers as getstationsdata, same treatment. This path
        // feeds the daily summary and the historical import, where giving up
        // costs a day of a module rather than a single reading.
        for ( $attempt = 1; $attempt <= self::MAX_FETCH_ATTEMPTS; $attempt++ ) {
            NAWS_Call_Counter::record();
            $response = wp_remote_post( self::MEASURE_URL, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->access_token,
                    'Content-Type'  => 'application/x-www-form-urlencoded',
                ],
                'body'    => $body,
                'timeout' => 60,
            ] );

            $no_answer  = is_wp_error( $response );
            $http_code  = $no_answer ? 0 : (int) wp_remote_retrieve_response_code( $response );
            $raw        = $no_answer ? '' : wp_remote_retrieve_body( $response );
            $data       = $no_answer ? null : json_decode( $raw, true );
            $error_code = isset( $data['error']['code'] ) ? (int) $data['error']['code'] : null;

            // Error 3 = expired token. Refresh and start over once; not a
            // server fault, so it must not consume one of the retries.
            if ( 3 === $error_code && ! $_retry ) {
                // Without a new token the second try would only be told 403,
                // which the import takes for a lost login and halts on.
                $refresh = $this->refresh_access_token();
                if ( is_wp_error( $refresh ) ) return $refresh;
                return $this->get_measure( $device_id, $module_id, $types, $date_begin, $date_end, $scale, $optimize, $limit, $real_time, true );
            }

            $wait = self::retry_delay(
                $http_code,
                $error_code,
                $no_answer ? '' : wp_remote_retrieve_header( $response, 'retry-after' ),
                $attempt
            );

            if ( null !== $wait ) {
                sleep( $wait );
                continue;
            }

            if ( $no_answer ) {
                return $response;
            }

            // A 503 often answers with an HTML page rather than JSON. That is
            // caught above by the status; what reaches here is a body that is
            // broken for some other reason and will not mend itself.
            if ( ! is_array( $data ) ) {
                return new WP_Error( 'api_error', sprintf( 'Invalid JSON response (HTTP %d): %s', $http_code, substr( $raw, 0, 200 ) ), [ 'http' => $http_code, 'netatmo' => null ] );
            }

            // Gate on the error key, not on the code: an error without a code
            // is still an error and must not be mistaken for an empty result.
            if ( isset( $data['error'] ) ) {
                return new WP_Error( 'api_error', sprintf(
                    'Netatmo API error %s: %s (HTTP %d)',
                    null === $error_code ? '?' : $error_code,
                    $data['error']['message'] ?? 'Unknown error',
                    $http_code
                ), [ 'http' => $http_code, 'netatmo' => $error_code ] );
            }

            return $data['body'] ?? [];
        }

        // Unreachable while retry_delay() gives up at MAX_FETCH_ATTEMPTS. Kept
        // so that changing either constant alone cannot silently return null.
        return new WP_Error( 'api_error', 'Netatmo request gave up without an answer.' );
    }

    // ----------------------------------------------------------------
    // Data import helpers
    // ----------------------------------------------------------------

    /**
     * Fetch current readings and save to DB
     */
    public function sync_current_data() {
        $devices = $this->get_stations_data();

        if ( is_wp_error( $devices ) ) {
            update_option( 'naws_last_sync_error', $devices->get_error_message() );
            return $devices;
        }

        // Without a station there is nothing to store, and "Sync OK" would
        // leave the user waiting for modules that never come.
        if ( empty( $devices ) ) {
            $error = new WP_Error( 'no_devices', 'Netatmo returned no weather station for this account. Connect the Netatmo account that owns the station.' );
            update_option( 'naws_last_sync_error', $error->get_error_message() );
            return $error;
        }

        $total_saved = 0;
        $rows        = [];

        // Database errors of this run. Netatmo answering is only half of a
        // sync: when the tables refuse the data (reported 2026-10-19: missing
        // tables, "Sync OK – 0 readings saved" every ten minutes), the run
        // has failed and has to say so.
        $db_errors = [];

        // These fields in dashboard_data are Unix timestamps or metadata, NOT sensor values.
        // Storing them as readings would pollute the DB with nonsensical large integers.
        $skip_fields = [
            'time_utc',
            'date_min_temp',
            'date_max_temp',
            'date_min_pressure',
            'date_max_pressure',
            'date_max_wind_str',
            'date_max_gust',
        ];

        // Daily values from getmeasure are stamped in the station's time zone;
        // remember it so they land on the right calendar day.
        $zones = NAWS_Importer::station_timezones_from( $devices );
        if ( $zones && get_option( NAWS_Importer::OPT_STATION_TZ, [] ) !== $zones ) {
            update_option( NAWS_Importer::OPT_STATION_TZ, $zones, false );
        }

        foreach ( $devices as $device ) {
            $station_id = $device['_id'];

            // Save main module metadata
            $device['station_id'] = $station_id;
            $saved = NAWS_Database::save_module( $device );
            if ( is_wp_error( $saved ) ) $db_errors[] = $saved->get_error_message();

            // Save readings from dashboard_data (only if module is active)
            if ( ! empty( $device['dashboard_data'] ) ) {
                if ( NAWS_Database::is_module_active( $station_id ) ) {
                    $ts = $device['dashboard_data']['time_utc'] ?? time();
                    foreach ( $device['dashboard_data'] as $key => $val ) {
                        if ( in_array( $key, $skip_fields, true ) ) continue;
                        if ( ! is_numeric( $val ) ) continue;
                        $rows[] = [
                            'module_id'   => $station_id,
                            'station_id'  => $station_id,
                            'recorded_at' => $ts,
                            'parameter'   => $key,
                            'value'       => $val,
                        ];
                    }
                }
            }

            // Process additional modules
            foreach ( $device['modules'] ?? [] as $module ) {
                $module['station_id'] = $station_id;
                $saved = NAWS_Database::save_module( $module );
                if ( is_wp_error( $saved ) ) $db_errors[] = $saved->get_error_message();

                if ( ! empty( $module['dashboard_data'] ) ) {
                    if ( ! NAWS_Database::is_module_active( $module['_id'] ) ) continue;

                    $ts = $module['dashboard_data']['time_utc'] ?? time();
                    foreach ( $module['dashboard_data'] as $key => $val ) {
                        if ( in_array( $key, $skip_fields, true ) ) continue;
                        if ( ! is_numeric( $val ) ) continue;
                        $rows[] = [
                            'module_id'   => $module['_id'],
                            'station_id'  => $station_id,
                            'recorded_at' => $ts,
                            'parameter'   => $key,
                            'value'       => $val,
                        ];
                    }
                }
            }
        }

        if ( ! empty( $rows ) ) {
            $total_saved = NAWS_Database::bulk_insert_readings( $rows );
            if ( NAWS_Database::last_error() !== '' ) {
                $db_errors[] = 'Failed to save readings: ' . NAWS_Database::last_error();
            }
        }

        if ( ! empty( $db_errors ) ) {
            $db_errors = array_values( array_unique( $db_errors ) );
            $error     = new WP_Error( 'db_error', sprintf(
                'Netatmo data received, but the database did not store it: %s%s',
                $db_errors[0],
                count( $db_errors ) > 1 ? sprintf( ' (+%d more, see the error log)', count( $db_errors ) - 1 ) : ''
            ) );
            update_option( 'naws_last_sync_error', $error->get_error_message() );
            return $error;
        }

        // The rain gauge reports every five minutes and dashboard_data shows
        // only its newest report; the ones between two fetches are fetched
        // separately, see fill_rain_ticks().
        foreach ( $devices as $device ) {
            foreach ( $device['modules'] ?? [] as $module ) {
                if ( ( $module['type'] ?? '' ) !== 'NAModule3' ) continue;
                if ( ! NAWS_Database::is_module_active( $module['_id'] ) ) continue;
                $total_saved += $this->fill_rain_ticks( $device['_id'], $module['_id'], (array) ( $module['dashboard_data'] ?? [] ) );
            }
        }

        update_option( 'naws_last_sync', time() );
        update_option( 'naws_last_sync_error', '' );

        return $total_saved;
    }

    /**
     * Close the holes in a rain gauge's stored `Rain` series.
     *
     * The gauge reports every five minutes, and each report carries the rain
     * of those five minutes. dashboard_data shows only the newest report, so
     * a fetch every ten minutes stores one report in two — and the rolling
     * 24-hour sum over the stored readings came out at less than half of
     * what fell (measured 2026-09-16: 1.6 mm stored, 3.9 mm fallen). The
     * missing reports come from getmeasure at scale=max, which returns every
     * report with its real timestamp — the same time_utc the dashboard showed
     * — so the unique key of the readings table folds both sources into one
     * series. An option remembers, per gauge, up to when the series is
     * complete; the first run after an update (or after a long outage) closes
     * the last 24 hours in one call. A dry hour needs no call at all:
     * sum_rain_1 covers the last 60 minutes, and while it is zero the reports
     * the dashboard skipped were zeros too.
     *
     * @param  string $device_id  Base station.
     * @param  string $module_id  The rain gauge.
     * @param  array  $dashboard  Its dashboard_data from getstationsdata.
     * @return int                Readings stored.
     */
    public function fill_rain_ticks( $device_id, $module_id, array $dashboard ) {
        $tick = (int) ( $dashboard['time_utc'] ?? 0 );
        if ( $tick <= 0 ) return 0;

        $marks = get_option( self::OPT_RAIN_TICKS, [] );
        $marks = is_array( $marks ) ? $marks : [];
        $known = (int) ( $marks[ $module_id ] ?? 0 );
        $begin = max( $known, $tick - DAY_IN_SECONDS );
        if ( $begin >= $tick ) return 0;

        $dry = isset( $dashboard['sum_rain_1'] ) && (float) $dashboard['sum_rain_1'] <= 0;
        if ( $dry && $begin >= $tick - HOUR_IN_SECONDS ) {
            $marks[ $module_id ] = $tick;
            update_option( self::OPT_RAIN_TICKS, $marks, false );
            return 0;
        }

        $data = $this->get_measure( $device_id, $module_id, [ 'Rain' ], $begin, $tick, 'max', false, 1024 );
        if ( is_wp_error( $data ) ) {
            NAWS_Logger::warning( 'api', 'Rain gauge: the five-minute reports could not be fetched: ' . $data->get_error_message(), [
                'module_id' => $module_id,
                'from'      => $begin,
                'to'        => $tick,
            ] );
            return 0;
        }

        $rows = [];
        foreach ( (array) $data as $ts => $values ) {
            $value = is_array( $values ) ? ( $values[0] ?? null ) : $values;
            if ( ! is_numeric( $ts ) || ! is_numeric( $value ) ) continue;
            $rows[] = [
                'module_id'   => $module_id,
                'station_id'  => $device_id,
                'recorded_at' => (int) $ts,
                'parameter'   => 'Rain',
                'value'       => $value,
            ];
        }
        // Nothing usable: leave the mark where it is, the next run asks again.
        if ( empty( $rows ) ) return 0;

        $saved = NAWS_Database::bulk_insert_readings( $rows );
        $marks[ $module_id ] = $tick;
        update_option( self::OPT_RAIN_TICKS, $marks, false );
        delete_transient( NAWS_Database::CACHE_PREFIX . 'rain24h_' . md5( $module_id ) );

        return (int) $saved;
    }

    /**
     * Import historical data for a module/parameter range.
     * Returns [ 'inserted' => int, 'next_date_begin' => int|null ]
     * next_date_begin is null if all data fetched, or a timestamp for next batch.
     */
    public function import_historical_chunk( $device_id, $module_id, $types, $date_begin, $date_end, $scale = '30min' ) {
        $data = $this->get_measure( $device_id, $module_id, $types, $date_begin, $date_end, $scale );

        if ( is_wp_error( $data ) ) {
            return $data;
        }

        if ( empty( $data ) ) {
            return [ 'inserted' => 0, 'next_date_begin' => null ];
        }

        $rows         = [];
        $last_ts      = $date_begin;
        $type_keys    = array_values( (array) $types );

        foreach ( $data as $entry ) {
            $ts     = intval( $entry['beg_time'] );
            $step   = isset( $entry['step_time'] ) ? intval( $entry['step_time'] ) : 0;
            $values = $entry['value'] ?? [];

            foreach ( $values as $i => $val_array ) {
                $entry_ts = $ts + ( $i * $step );

                foreach ( $val_array as $j => $val ) {
                    if ( $val === null || ! isset( $type_keys[ $j ] ) ) continue;
                    $rows[] = [
                        'module_id'   => $module_id,
                        'station_id'  => $device_id,
                        'recorded_at' => $entry_ts,
                        'parameter'   => $type_keys[ $j ],
                        'value'       => floatval( $val ),
                    ];
                    $last_ts = max( $last_ts, $entry_ts );
                }
            }
        }

        $inserted = NAWS_Database::bulk_insert_readings( $rows );

        // Determine if there's more data to fetch
        $next = ( $last_ts < $date_end ) ? $last_ts + 1 : null;

        return [ 'inserted' => $inserted, 'next_date_begin' => $next, 'rows_processed' => count( $rows ) ];
    }

    /**
     * Get the OAuth2 authorization URL
     */
    public function get_auth_url( $redirect_uri ) {
        // Use a random state token stored as option (not transient – avoids cache issues)
        $state = bin2hex( random_bytes( 16 ) );
        update_option( 'naws_oauth_state', $state, false );
        update_option( 'naws_oauth_state_time', time(), false );

        return add_query_arg( [
            'client_id'     => $this->client_id,
            'redirect_uri'  => $redirect_uri,
            'scope'         => 'read_station',
            'response_type' => 'code',
            'state'         => $state,
        ], 'https://api.netatmo.com/oauth2/authorize' );
    }
}
