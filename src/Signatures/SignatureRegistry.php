<?php
/**
 * Signature registry.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Signatures;

use Beziworld\CookieConsent\Support\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Matches URLs, inline scripts, script handles and cookie names against the
 * local signature sources: the built-in services first, then the Open Cookie
 * Database. Nothing is downloaded at run time.
 */
class SignatureRegistry {

	/**
	 * Sources by id.
	 *
	 * @var array<string, SignatureSourceInterface>|null
	 */
	protected $sources = null;

	/**
	 * Merged services.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	protected $services = null;

	/**
	 * Signature sources, asked in order.
	 *
	 * @return array<string, SignatureSourceInterface>
	 */
	public function sources(): array {
		if ( null === $this->sources ) {
			$sources = array(
				'builtin' => new BuiltinSource(),
				'ocd'     => new OpenCookieDatabaseSource(),
			);

			/**
			 * Filters the signature sources, asked in order.
			 *
			 * @param array<string, SignatureSourceInterface> $sources Sources by id.
			 */
			$sources       = (array) apply_filters( 'bwcc/signatures/sources', $sources );
			$this->sources = array_filter(
				$sources,
				static function ( $source ) {
					return $source instanceof SignatureSourceInterface;
				}
			);
		}
		return $this->sources;
	}

	/**
	 * Every known service signature.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function services(): array {
		if ( null === $this->services ) {
			$services = array();
			foreach ( $this->sources() as $source ) {
				foreach ( $source->services() as $id => $service ) {
					if ( ! isset( $services[ $id ] ) ) {
						$services[ $id ] = $service;
					}
				}
			}

			/**
			 * Filters the service signatures.
			 *
			 * @param array<string, array<string, mixed>> $services Service id => definition (see data/services.php).
			 */
			$services       = (array) apply_filters( 'bwcc/signatures', $services );
			$this->services = array();
			foreach ( $services as $id => $service ) {
				$this->services[ (string) $id ] = BuiltinSource::normalize( (string) $id, (array) $service );
			}
		}
		return $this->services;
	}

	/**
	 * One service signature.
	 *
	 * @param string $id Service id.
	 * @return array<string, mixed>|null
	 */
	public function service( string $id ): ?array {
		$services = $this->services();
		return $services[ $id ] ?? null;
	}

	/**
	 * Service of a URL, by the longest matching pattern.
	 *
	 * @param string $url URL.
	 * @return string Service id or an empty string.
	 */
	public function match_url( string $url ): string {
		$best   = '';
		$length = 0;
		foreach ( $this->services() as $id => $service ) {
			foreach ( (array) $service['hosts'] as $pattern ) {
				$pattern = (string) $pattern;
				if ( strlen( $pattern ) > $length && Url::matches( $url, $pattern ) ) {
					$best   = $id;
					$length = strlen( $pattern );
				}
			}
		}
		return $best;
	}

	/**
	 * Service of an inline script.
	 *
	 * @param string $code Script body.
	 * @return string Service id or an empty string.
	 */
	public function match_inline( string $code ): string {
		foreach ( $this->services() as $id => $service ) {
			foreach ( (array) $service['inline'] as $pattern ) {
				if ( self::inline_matches( $code, (string) $pattern ) ) {
					return $id;
				}
			}
		}
		return '';
	}

	/**
	 * Whether an inline script contains a fragment or matches a ~regular expression.
	 *
	 * @param string $code    Script body.
	 * @param string $pattern Fragment or ~expression.
	 */
	public static function inline_matches( string $code, string $pattern ): bool {
		if ( '' === $pattern ) {
			return false;
		}
		if ( '~' === $pattern[0] ) {
			return 1 === @preg_match( '~' . str_replace( '~', '\~', substr( $pattern, 1 ) ) . '~', $code ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Patterns can come from filters; an invalid one must not break the page.
		}
		return false !== strpos( $code, $pattern );
	}

	/**
	 * Service of a WordPress script handle.
	 *
	 * @param string $handle Handle.
	 * @return string Service id or an empty string.
	 */
	public function match_handle( string $handle ): string {
		foreach ( $this->services() as $id => $service ) {
			if ( in_array( $handle, (array) $service['handles'], true ) ) {
				return $id;
			}
		}
		return '';
	}

	/**
	 * Information about a cookie or storage key from the first source that knows it.
	 *
	 * @param string $name Cookie or key name.
	 * @return array<string, string>|null
	 */
	public function match_cookie( string $name ): ?array {
		foreach ( $this->sources() as $source ) {
			$found = $source->cookie( $name );
			if ( null !== $found ) {
				return $found;
			}
		}
		return null;
	}
}
