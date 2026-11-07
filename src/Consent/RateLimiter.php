<?php
/**
 * Rate limiter for public endpoints.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * Counts hits per key in fixed windows, stored as transients (or in the
 * object cache when one is installed).
 */
class RateLimiter {

	/**
	 * Registers a hit and tells whether it is within the limit.
	 *
	 * @param string $key    Key, for example a keyed IP hash.
	 * @param int    $limit  Hits allowed in the window.
	 * @param int    $window Window in seconds.
	 */
	public function hit( string $key, int $limit, int $window = 600 ): bool {
		$slot  = (int) floor( time() / max( 1, $window ) );
		$name  = 'bwcc_rl_' . substr( md5( $key . '|' . $slot ), 0, 20 );
		$count = (int) get_transient( $name );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $name, $count + 1, $window );
		return true;
	}
}
