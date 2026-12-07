<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Counts this site's requests to the Netatmo data API in a rolling hour.
 *
 * From 2027-03-01 Netatmo allows 100 calls per user per hour, shared by every
 * app the account has authorised (Netatmo support, ticket 3523508). The plugin
 * cannot see the other apps, but it can see itself: every getstationsdata and
 * getmeasure request, retries included, is recorded here, and the background
 * history import stays out of the way while the site is already busy.
 *
 * Token refreshes are not counted: they go to the OAuth endpoint, not the data
 * API.
 */
class NAWS_Call_Counter {

    /** Option holding the timestamps of the last hour's requests. */
    const OPTION = 'naws_api_calls';

    /** Length of the rolling window in seconds. */
    const WINDOW = 3600;

    /**
     * Timestamps still inside the window ending at $now, ascending.
     *
     * Pure: no clock, no options.
     *
     * @param  array $stamps Unix timestamps.
     * @param  int   $now    End of the window.
     * @return int[]
     */
    public static function prune( array $stamps, int $now ): array {
        $keep = [];
        foreach ( $stamps as $ts ) {
            if ( is_int( $ts ) && $ts > $now - self::WINDOW ) {
                $keep[] = $ts;
            }
        }
        sort( $keep );
        return $keep;
    }

    /**
     * Record one request.
     *
     * @param int|null $now Defaults to time().
     */
    public static function record( ?int $now = null ): void {
        $now    = $now ?? time();
        $stamps = self::prune( self::stored(), $now );
        $stamps[] = $now;
        update_option( self::OPTION, $stamps, false );
    }

    /**
     * Requests in the hour ending at $now.
     *
     * @param  int|null $now Defaults to time().
     * @return int
     */
    public static function count( ?int $now = null ): int {
        return count( self::prune( self::stored(), $now ?? time() ) );
    }

    private static function stored(): array {
        $stamps = get_option( self::OPTION, [] );
        return is_array( $stamps ) ? $stamps : [];
    }
}
