<?php
/**
 * Token of scanner requests.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Scanner;

use Beziworld\CookieConsent\Consent\ConsentCookie;

defined( 'ABSPATH' ) || exit;

/**
 * Lets the crawler see the original page: requests carrying a valid token
 * are not rewritten, so the scanner finds the real tags of every service.
 * The token is a keyed hash of the current hour and cannot be guessed.
 */
class ScanToken {

	public const HEADER = 'X-Bwcc-Scan';

	/**
	 * Token for an hour slot.
	 *
	 * @param int|null $slot Hour slot; null for the current one.
	 */
	public static function token( ?int $slot = null ): string {
		$slot = null === $slot ? (int) floor( time() / HOUR_IN_SECONDS ) : $slot;
		return hash_hmac( 'sha256', 'scan|' . $slot, ConsentCookie::secret() );
	}

	/**
	 * Whether the current request is a scanner request.
	 */
	public static function is_scan_request(): bool {
		$key   = 'HTTP_' . strtoupper( str_replace( '-', '_', self::HEADER ) );
		$value = isset( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';
		if ( '' === $value ) {
			return false;
		}
		$slot = (int) floor( time() / HOUR_IN_SECONDS );
		return hash_equals( self::token( $slot ), $value ) || hash_equals( self::token( $slot - 1 ), $value );
	}
}
