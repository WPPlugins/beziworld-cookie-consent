<?php
/**
 * URL helpers.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Host and pattern helpers shared by the blocker and the scanner.
 */
class Url {

	/**
	 * Hosts that belong to the site itself.
	 *
	 * @var string[]|null
	 */
	protected static $first_party = null;

	/**
	 * Lower-case host of a URL, also for protocol-relative and relative URLs.
	 *
	 * @param string $url URL.
	 * @return string Host, or an empty string for relative URLs.
	 */
	public static function host( string $url ): string {
		$url = trim( html_entity_decode( $url, ENT_QUOTES ) );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) ? strtolower( $host ) : '';
	}

	/**
	 * Hosts of the site: home, site URL, content URL and filtered extras.
	 *
	 * @return string[]
	 */
	public static function first_party_hosts(): array {
		if ( null !== self::$first_party ) {
			return self::$first_party;
		}
		$hosts = array_filter(
			array(
				self::host( home_url( '/' ) ),
				self::host( site_url( '/' ) ),
				self::host( content_url( '/' ) ),
			)
		);

		/**
		 * Filters the hosts treated as the site itself (for example a CDN for static files).
		 *
		 * @param string[] $hosts Hosts.
		 */
		self::$first_party = array_values( array_unique( array_map( 'strtolower', (array) apply_filters( 'bwcc/first_party_hosts', $hosts ) ) ) );
		return self::$first_party;
	}

	/**
	 * Forgets cached hosts (tests and site switches).
	 */
	public static function reset(): void {
		self::$first_party = null;
	}

	/**
	 * Whether a URL points to the site itself (relative URLs included).
	 *
	 * @param string $url URL.
	 */
	public static function is_first_party( string $url ): bool {
		$host = self::host( $url );
		if ( '' === $host ) {
			// Relative URLs, data: and blob: URLs never leave the site.
			return true;
		}
		foreach ( self::first_party_hosts() as $own ) {
			if ( $host === $own || self::ends_with( $host, '.' . $own ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a URL matches a pattern.
	 *
	 * Patterns: "example.com" matches the host and its subdomains;
	 * "example.com/path" also requires the path to start with /path;
	 * "/path/fragment" matches URLs of any host whose path contains it;
	 * a pattern starting with "~" is a regular expression without delimiters.
	 *
	 * @param string $url     URL.
	 * @param string $pattern Pattern.
	 */
	public static function matches( string $url, string $pattern ): bool {
		$pattern = trim( $pattern );
		if ( '' === $pattern ) {
			return false;
		}
		$url = html_entity_decode( $url, ENT_QUOTES );
		if ( '~' === $pattern[0] ) {
			return 1 === @preg_match( '~' . str_replace( '~', '\~', substr( $pattern, 1 ) ) . '~i', $url ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- An invalid pattern from the settings must not break the page.
		}
		if ( '/' === $pattern[0] ) {
			$path = (string) wp_parse_url( 0 === strpos( $url, '//' ) ? 'https:' . $url : $url, PHP_URL_PATH );
			return '' !== $path && false !== stripos( $path, $pattern );
		}
		$host = self::host( $url );
		if ( '' === $host ) {
			return false;
		}
		$slash        = strpos( $pattern, '/' );
		$pattern_host = strtolower( false === $slash ? $pattern : substr( $pattern, 0, $slash ) );
		$pattern_path = false === $slash ? '' : substr( $pattern, $slash );
		if ( $host !== $pattern_host && ! self::ends_with( $host, '.' . $pattern_host ) ) {
			return false;
		}
		if ( '' === $pattern_path ) {
			return true;
		}
		$full = 0 === strpos( $url, '//' ) ? 'https:' . $url : $url;
		$path = (string) wp_parse_url( $full, PHP_URL_PATH );
		$qs   = (string) wp_parse_url( $full, PHP_URL_QUERY );
		$tail = $path . ( '' !== $qs ? '?' . $qs : '' );
		return 0 === stripos( $tail, $pattern_path );
	}

	/**
	 * Whether a string ends with a suffix.
	 *
	 * @param string $haystack String.
	 * @param string $needle   Suffix.
	 */
	public static function ends_with( string $haystack, string $needle ): bool {
		$length = strlen( $needle );
		return 0 === $length || ( strlen( $haystack ) >= $length && substr( $haystack, -$length ) === $needle );
	}
}
