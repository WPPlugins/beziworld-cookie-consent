<?php
/**
 * Geolocation from CDN and proxy headers.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Geo;

use Beziworld\CookieConsent\Regions\RegionResolver;
use Beziworld\CookieConsent\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the country, and the subdivision when available, from headers set by
 * Cloudflare, CloudFront, Vercel, Fastly, Akamai or any proxy listed in the
 * settings.
 *
 * Headers whose name contains "Region" carry a subdivision code (CA for
 * California); the Akamai X-Akamai-Edgescape header carries both.
 */
class HeaderGeoProvider implements GeoProviderInterface {

	/**
	 * Header names in order.
	 *
	 * @var string[]
	 */
	protected $headers;

	/**
	 * Creates the provider.
	 *
	 * @param string[] $headers Header names in order.
	 */
	public function __construct( array $headers ) {
		$this->headers = array_values( array_filter( array_map( 'trim', $headers ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'headers';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'CDN and proxy headers', 'beziworld-cookie-consent' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return array() !== $this->headers;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, string> $server Sanitised server variables limited to GeoLocator::server_keys().
	 */
	public function locate( array $server ): string {
		$country = '';
		$region  = '';
		foreach ( $this->headers as $name ) {
			$value = self::header( $server, $name );
			if ( '' === $value ) {
				continue;
			}
			if ( false !== stripos( $name, 'edgescape' ) ) {
				$parsed  = self::edgescape( $value );
				$country = '' === $country ? $parsed[0] : $country;
				$region  = '' === $region ? $parsed[1] : $region;
				continue;
			}
			$value = strtoupper( trim( $value ) );
			if ( false !== stripos( $name, 'region' ) ) {
				if ( '' === $region && preg_match( '/^[A-Z0-9]{1,3}$/', $value ) ) {
					$region = $value;
				}
				continue;
			}
			if ( '' === $country && preg_match( '/^[A-Z]{2}$/', $value ) && ! in_array( $value, array( 'XX', 'T1', 'A1', 'A2', 'O1', 'EU', 'AP' ), true ) ) {
				$country = $value;
			}
		}
		if ( '' === $country ) {
			return '';
		}
		return RegionResolver::normalize( '' !== $region ? $country . '-' . $region : $country );
	}

	/**
	 * Value of a request header from server variables.
	 *
	 * @param array<string, mixed> $server Server variables.
	 * @param string               $name   Header name.
	 */
	public static function header( array $server, string $name ): string {
		$key = Request::header_key( $name );
		return isset( $server[ $key ] ) && is_scalar( $server[ $key ] ) ? substr( sanitize_text_field( (string) $server[ $key ] ), 0, 300 ) : '';
	}

	/**
	 * Country and region from an Akamai Edgescape value.
	 *
	 * @param string $value Header value, for example georegion=246,country_code=US,region_code=CA.
	 * @return string[] Country and region codes.
	 */
	public static function edgescape( string $value ): array {
		$country = '';
		$region  = '';
		foreach ( explode( ',', $value ) as $pair ) {
			$parts = explode( '=', $pair, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$key = strtolower( trim( $parts[0] ) );
			$val = strtoupper( trim( $parts[1] ) );
			if ( 'country_code' === $key && preg_match( '/^[A-Z]{2}$/', $val ) ) {
				$country = $val;
			} elseif ( 'region_code' === $key && preg_match( '/^[A-Z0-9]{1,3}$/', $val ) ) {
				$region = $val;
			}
		}
		return array( $country, $region );
	}
}
