<?php
/**
 * NAWS Crypto – AES-256-GCM encryption for sensitive data at rest.
 *
 * Uses AUTH_KEY from wp-config.php as key derivation input.
 * Encrypted values carry a 'naws_enc:' prefix so plaintext
 * (pre-migration) values are detected and silently upgraded.
 *
 * @since 0.9.97
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class NAWS_Crypto {

    /** Prefix that marks a value as encrypted */
    const PREFIX = 'naws_enc:';

    /** Cipher algorithm */
    const CIPHER = 'aes-256-gcm';

    /** GCM tag length in bytes */
    const TAG_LEN = 16;

    /**
     * The placeholder wp-config-sample.php ships with.
     *
     * At 27 characters it is already shorter than MIN_KEY_LENGTH, so the
     * length rule alone catches the English original. It is named here for
     * the localized sample files, whose translated phrase is long enough to
     * pass for a real key.
     */
    const SAMPLE_PHRASE = 'put your unique phrase here';

    /** Shortest key source we are willing to treat as real. */
    const MIN_KEY_LENGTH = 32;

    /** Option holding the fingerprint of the key our ciphertexts were made with. */
    const OPT_KEYFP = 'naws_crypto_keyfp';

    /* ================================================================
     * Core encrypt / decrypt
     * ================================================================*/

    /**
     * The cipher, read through a method so a test double can break it.
     *
     * Production behaviour is unchanged: it returns the constant.
     */
    protected static function cipher(): string {
        return self::CIPHER;
    }

    /**
     * Encrypt a plaintext string.
     *
     * @param  string $plaintext
     * @return string|null  Prefixed base64, '' for empty input, or null when
     *                      the secret could not be encrypted.
     */
    public static function encrypt( string $plaintext ): ?string {
        if ( $plaintext === '' ) return '';

        // Without the extension this would be a call to an undefined
        // function, which is a fatal error rather than a return value.
        if ( ! function_exists( 'openssl_encrypt' ) ) {
            error_log( 'NAWS Crypto: ext-openssl is missing, refusing to store a secret' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return null;
        }

        // static::, not self:: — derive_key() is overridable, and self::
        // would bypass the override even though it forwards late static
        // binding. This is the seam the rotation test depends on.
        $key = static::derive_key();
        $iv  = random_bytes( 12 ); // 96-bit IV for GCM
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            static::cipher(),
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',           // AAD
            self::TAG_LEN
        );

        if ( $ciphertext === false ) {
            error_log( 'NAWS Crypto: encryption failed - ' . openssl_error_string() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            // Never the plaintext. An unencrypted secret in the database is
            // the single outcome this class exists to prevent, and the caller
            // cannot tell a plaintext return from a successful one.
            return null;
        }

        // Pack: IV (12) + tag (16) + ciphertext
        // Binary AES-GCM output has to survive a text option column, so it is
        // base64 for transport, not to obscure anything.
        return self::PREFIX . base64_encode( $iv . $tag . $ciphertext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encoding binary ciphertext for storage, not obfuscation
    }

    /**
     * Decrypt an encrypted string.
     *
     * Returns plaintext if the value is not encrypted (migration path).
     *
     * @param  string $value
     * @return string
     */
    public static function decrypt( $value ): string {
        if ( ! is_string( $value ) || $value === '' ) return is_string( $value ) ? $value : '';

        // Not encrypted? Return as-is (plaintext migration path)
        if ( ! self::is_encrypted( $value ) ) {
            return $value;
        }

        // Counterpart to the guard in encrypt(): without the extension
        // openssl_decrypt() is an undefined function, and a stored
        // ciphertext would turn every read of a token into a fatal error -
        // in the frontend too, through the cron watchdog. '' is what this
        // method documents for a failed decryption, so returning it keeps
        // the contract the callers already handle.
        if ( ! function_exists( 'openssl_decrypt' ) ) {
            error_log( 'NAWS Crypto: ext-openssl is missing, cannot read the stored secret' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return '';
        }

        // Counterpart to the base64_encode() in encrypt(); strict mode on.
        $raw = base64_decode( substr( $value, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding our own ciphertext envelope, not obfuscation
        if ( $raw === false || strlen( $raw ) < 12 + self::TAG_LEN + 1 ) {
            error_log( 'NAWS Crypto: invalid encrypted payload (decode failed)' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return '';
        }

        $iv         = substr( $raw, 0, 12 );
        $tag        = substr( $raw, 12, self::TAG_LEN );
        $ciphertext = substr( $raw, 12 + self::TAG_LEN );
        $key        = static::derive_key();

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ( $plaintext === false ) {
            error_log( 'NAWS Crypto: decryption failed – tag mismatch or corrupt data' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return '';
        }

        return $plaintext;
    }

    /**
     * Check if a value is already encrypted (carries our prefix).
     */
    public static function is_encrypted( $value ): bool {
        if ( ! is_string( $value ) || $value === '' ) return false;
        return strpos( $value, self::PREFIX ) === 0;
    }

    /* ================================================================
     * wp_options convenience helpers
     * ================================================================*/

    /**
     * Store a secret in wp_options (encrypted).
     *
     * @param string $option_name  The option key.
     * @param string $plaintext    The value to store.
     * @param bool   $autoload     WordPress autoload flag.
     * @return bool  False when the value could not be encrypted or not be
     *               written; whatever is stored stays in both cases.
     */
    public static function save_option( string $option_name, string $plaintext, bool $autoload = true ): bool {
        $encrypted = self::encrypt( $plaintext );
        if ( $encrypted === null ) {
            return false;
        }
        // update_option() also returns false for an unchanged value. That can
        // only be the empty one: every ciphertext has its own random IV.
        if ( ! update_option( $option_name, $encrypted, $autoload )
            && ( $encrypted !== '' || \get_option( $option_name, null ) !== '' ) ) {
            return false;
        }

        // The fingerprint belongs to what is stored, not to what was merely
        // computed: it is written here, after the value reached the database.
        // An empty value is stored verbatim and is no ciphertext, so it says
        // nothing about the key the stored ciphertexts were made with.
        if ( $encrypted !== '' ) {
            self::remember_key();
        }

        return true;
    }

    /**
     * Read a secret from wp_options (transparently decrypted).
     *
     * If the stored value is plaintext (pre-migration), it is decrypted
     * as-is and then silently re-saved as encrypted (auto-upgrade).
     *
     * @param  string $option_name
     * @param  string $default
     * @return string  Plaintext value.
     */
    public static function get_option( string $option_name, string $default = '' ): string {
        $raw = \get_option( $option_name, $default );
        if ( $raw === '' || $raw === $default ) return $default;

        // Already encrypted → decrypt
        if ( self::is_encrypted( $raw ) ) {
            return self::decrypt( $raw );
        }

        // Plaintext (legacy) → auto-upgrade: re-save encrypted
        self::save_option( $option_name, $raw );
        return $raw;
    }

    /**
     * Delete a secret option.
     */
    public static function delete_option( string $option_name ): void {
        \delete_option( $option_name );
    }

    /* ================================================================
     * Array field helpers (for settings arrays like naws_settings)
     * ================================================================*/

    /**
     * Encrypt specific fields within an associative array.
     *
     * @param  array    $data   The settings array.
     * @param  string[] $fields Keys to encrypt.
     * @return array            Modified array with encrypted fields.
     */
    public static function encrypt_fields( array $data, array $fields ): array {
        foreach ( $fields as $field ) {
            if ( isset( $data[ $field ] ) && $data[ $field ] !== '' ) {
                $encrypted = self::encrypt( $data[ $field ] );
                if ( $encrypted !== null ) {
                    $data[ $field ] = $encrypted;
                }
                // On failure the field keeps its plaintext value and carries
                // no naws_enc: prefix, which is how the caller tells.
            }
        }
        return $data;
    }

    /**
     * Decrypt specific fields within an associative array.
     * Handles plaintext values transparently (migration).
     *
     * @param  array    $data   The settings array.
     * @param  string[] $fields Keys to decrypt.
     * @return array            Modified array with decrypted fields.
     */
    public static function decrypt_fields( array $data, array $fields ): array {
        foreach ( $fields as $field ) {
            if ( isset( $data[ $field ] ) && $data[ $field ] !== '' ) {
                $data[ $field ] = self::decrypt( $data[ $field ] );
            }
        }
        return $data;
    }

    /* ================================================================
     * One-time migration: encrypt all existing plaintext secrets
     * ================================================================*/

    /**
     * Migrate all plaintext secrets to encrypted storage.
     *
     * Safe to call repeatedly - it skips values that already carry the
     * prefix. The flag is only set when every field really ended up
     * encrypted; on a host where that cannot happen it stays unset and the
     * caller tries again on the next admin page. That costs a handful of
     * get_option calls and writes nothing, and it heals itself the moment
     * openssl comes back.
     *
     * @return bool  True when everything intended is encrypted.
     */
    public static function migrate(): bool {
        $all_done = true;

        // 1. Individual token options
        $secret_options = [ 'naws_access_token', 'naws_refresh_token' ];
        foreach ( $secret_options as $opt ) {
            $val = \get_option( $opt, '' );
            if ( is_string( $val ) && $val !== '' && ! self::is_encrypted( $val ) ) {
                if ( ! self::save_option( $opt, $val ) ) {
                    $all_done = false;
                }
            }
        }

        // 2. Settings array: encrypt client_id/secret if still plaintext
        $settings = \get_option( 'naws_settings', [] );
        if ( is_array( $settings ) ) {
            $needs_save = false;
            foreach ( [ 'client_id', 'client_secret' ] as $field ) {
                $val = $settings[ $field ] ?? '';
                if ( is_string( $val ) && $val !== '' && ! self::is_encrypted( $val ) ) {
                    $encrypted = self::encrypt( $val );
                    if ( $encrypted === null ) {
                        $all_done = false;
                        continue;
                    }
                    $settings[ $field ] = $encrypted;
                    $needs_save         = true;
                }
            }
            if ( $needs_save ) {
                \update_option( 'naws_settings', $settings );
            }
        }

        // 3. REST API key
        $rest_cfg = \get_option( 'naws_rest_api', [] );
        if ( is_array( $rest_cfg ) ) {
            $key = $rest_cfg['api_key'] ?? '';
            if ( is_string( $key ) && $key !== '' && ! self::is_encrypted( $key ) ) {
                $encrypted = self::encrypt( $key );
                if ( $encrypted === null ) {
                    $all_done = false;
                } else {
                    $rest_cfg['api_key'] = $encrypted;
                    \update_option( 'naws_rest_api', $rest_cfg );
                }
            }
        }

        // 4. Up to 2.3.1 the OAuth debug record held the whole token response,
        // so a failed write left both tokens there in plaintext. Newer records
        // have no 'body' and stay.
        $debug = \get_option( 'naws_oauth_debug', null );
        if ( is_array( $debug ) && array_key_exists( 'body', $debug ) ) {
            \delete_option( 'naws_oauth_debug' );
        }

        // Existing installations carry ciphertext but no fingerprint yet.
        // This is where they get one, so a later rotation is recognisable.
        if ( \get_option( self::OPT_KEYFP, '' ) === '' && $all_done ) {
            self::remember_key();
        }

        if ( $all_done ) {
            \update_option( 'naws_crypto_migrated', NAWS_VERSION, false );
        }

        return $all_done;
    }

    /* ================================================================
     * Pure predicates - no options, no constants, no clock
     * ================================================================*/

    /**
     * Is this key source too weak to derive an encryption key from?
     *
     * Everything it judges arrives as an argument, including the phrases to
     * compare against, so the function never calls __() itself and stays
     * testable without WordPress.
     *
     * @param string   $source       The value of AUTH_KEY, or '' when undefined.
     * @param string[] $siblings     All defined KEY/SALT constants, $source included.
     * @param string[] $placeholders Sample-file phrases, original and translated.
     */
    public static function weak_key_source( string $source, array $siblings, array $placeholders ): bool {
        if ( $source === '' || strlen( $source ) < self::MIN_KEY_LENGTH ) {
            return true;
        }

        foreach ( $placeholders as $phrase ) {
            if ( is_string( $phrase ) && $phrase !== '' && $source === $phrase ) {
                return true;
            }
        }

        // The same phrase in two constants means one was pasted over the
        // other, which halves the entropy of both.
        $seen = 0;
        foreach ( $siblings as $value ) {
            if ( is_string( $value ) && $value === $source ) {
                $seen++;
            }
        }

        return $seen > 1;
    }

    /**
     * A short, non-reversible marker for a derived key.
     *
     * The key is the HMAC key rather than the message, so the fingerprint
     * says nothing about it beyond "the same one" or "a different one".
     */
    public static function key_fingerprint( string $key ): string {
        return substr( hash_hmac( 'sha256', 'naws-keyfp-v1', $key ), 0, 16 );
    }

    /**
     * Record which key the ciphertexts in the database were made with.
     *
     * Called after a secret was written through save_option(), so
     * reconnecting after a salt rotation clears the warning by itself: both
     * tokens are stored again under the new key and the fingerprint moves
     * with them. It is deliberately not called from encrypt(): saving the
     * credentials encrypts client_id without touching the tokens, and a
     * fingerprint moved by that write would retract the one explanation the
     * plugin has while both tokens still decrypt to nothing.
     */
    private static function remember_key(): void {
        $fp = self::key_fingerprint( static::derive_key() );
        if ( \get_option( self::OPT_KEYFP, '' ) !== $fp ) {
            \update_option( self::OPT_KEYFP, $fp, false );
        }
    }

    /**
     * What is wrong with the environment, if anything.
     *
     * Returns codes rather than sentences: NAWS_Crypto runs at plugin load
     * through migrate(), which is before translations are available. Calling
     * __() at that point is too early and WordPress says so, so the codes
     * travel and the views do the wording through naws_label().
     *
     * @return array{status:string,issues:string[]}
     */
    public static function health(): array {
        static $cache = [];
        $who = static::class;
        if ( isset( $cache[ $who ] ) ) {
            return $cache[ $who ];
        }

        $issues = [];

        if ( ! function_exists( 'openssl_encrypt' ) ) {
            $issues[] = 'no_openssl';
        } elseif ( ! in_array( self::CIPHER, openssl_get_cipher_methods(), true ) ) {
            $issues[] = 'no_gcm';
        }

        $source   = ( defined( 'AUTH_KEY' ) && is_string( AUTH_KEY ) ) ? AUTH_KEY : '';
        $siblings = [];
        foreach ( [ 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ] as $name ) {
            if ( defined( $name ) && is_string( constant( $name ) ) ) {
                $siblings[] = constant( $name );
            }
        }

        // The translated phrase is looked up in core's own text domain,
        // because it is core's string in core's sample file. On a German
        // installation AUTH_KEY may well hold the German rendering of that
        // placeholder, and only core's catalogue knows it.
        //
        // Plugin Check flags the foreign domain (TextDomainMismatch). It is
        // right that this is unusual and wrong that it is a defect: our own
        // catalogue does not carry core's sample string, so looking it up
        // there would hand back the English original and the check would miss
        // every translated wp-config.php. Silenced deliberately - not because
        // the warning is noise, but because the answer is written down here.
        $placeholders = [
            self::SAMPLE_PHRASE,
            // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- core's own string, see above.
            __( 'put your unique phrase here', 'default' ),
        ];

        if ( self::weak_key_source( $source, $siblings, $placeholders ) ) {
            $issues[] = 'weak_key';
        }

        // A fingerprint that is missing is not a fingerprint that matches:
        // whoever updated after a rotation has nothing to compare against,
        // and nothing may be claimed then.
        $stored = \get_option( self::OPT_KEYFP, '' );
        if ( is_string( $stored ) && $stored !== ''
            && $stored !== self::key_fingerprint( static::derive_key() ) ) {
            $issues[] = 'key_changed';
        }

        $cache[ $who ] = [
            'status' => $issues === [] ? 'ok' : 'warning',
            'issues' => $issues,
        ];
        return $cache[ $who ];
    }

    /* ================================================================
     * Key derivation
     * ================================================================*/

    /**
     * Derive a 256-bit encryption key from WordPress AUTH_KEY.
     *
     * Uses HKDF (HMAC-based Key Derivation) with a fixed salt
     * to produce a stable, high-entropy key. AUTH_KEY lives in
     * wp-config.php (filesystem), not in the database.
     *
     * @return string  32-byte binary key.
     */
    protected static function derive_key(): string {
        // Primary source: AUTH_KEY from wp-config.php
        $source = defined( 'AUTH_KEY' ) ? AUTH_KEY : 'naws-fallback-key-' . DB_NAME;

        // HKDF: extract-then-expand (RFC 5869)
        // hash_hkdf is available since PHP 7.1.2
        if ( function_exists( 'hash_hkdf' ) ) {
            return hash_hkdf( 'sha256', $source, 32, 'naws-encryption-v1', 'naws-salt-2025' );
        }

        // Fallback for edge cases: manual HKDF
        $prk = hash_hmac( 'sha256', $source, 'naws-salt-2025', true );
        return substr( hash_hmac( 'sha256', $prk . chr(1), 'naws-encryption-v1', true ), 0, 32 );
    }
}
