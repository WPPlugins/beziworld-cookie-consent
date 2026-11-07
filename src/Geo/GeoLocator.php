<?php
/**
 * Geolocation chain.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Geo;

use Beziworld\CookieConsent\Settings\Settings;
use Beziworld\CookieConsent\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Asks the geolocation providers in order and returns the first answer.
 *
 * Built in: CDN headers, then a local MMDB file. When no provider answers the
 * region is unknown and the strictest preset applies.
 */
class GeoLocator {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Providers by id.
	 *
	 * @var array<string, GeoProviderInterface>|null
	 */
	protected $providers = null;

	/**
	 * Creates the locator.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Providers in order.
	 *
	 * @return array<string, GeoProviderInterface>
	 */
	public function providers(): array {
		if ( null !== $this->providers ) {
			return $this->providers;
		}
		$headers   = preg_split( '/\r\n|\r|\n|,/', (string) $this->settings->get( 'geo_headers', '' ) );
		$providers = array(
			'headers' => new HeaderGeoProvider( (array) $headers ),
			'mmdb'    => new MmdbGeoProvider( MmdbGeoProvider::path( (string) $this->settings->get( 'mmdb_file', '' ) ) ),
		);

		/**
		 * Filters the geolocation providers, asked in order.
		 *
		 * @param array<string, GeoProviderInterface> $providers Providers by id.
		 */
		$providers = (array) apply_filters( 'bwcc/geo/providers', $providers );

		$this->providers = array_filter(
			$providers,
			static function ( $provider ) {
				return $provider instanceof GeoProviderInterface;
			}
		);
		return $this->providers;
	}

	/**
	 * Server variable keys the providers may read.
	 *
	 * REMOTE_ADDR, the proxy headers offered to the bwcc/client_ip filter and
	 * the geolocation headers configured in the settings. Nothing else of the
	 * request reaches a provider or a filter.
	 *
	 * @return string[]
	 */
	public function server_keys(): array {
		$keys = array_merge( array( 'REMOTE_ADDR' ), Request::PROXY_KEYS );
		foreach ( (array) preg_split( '/\r\n|\r|\n|,/', (string) $this->settings->get( 'geo_headers', '' ) ) as $name ) {
			$name = trim( (string) $name );
			if ( '' !== $name ) {
				$keys[] = Request::header_key( $name );
			}
		}

		/**
		 * Filters the server variable keys passed, sanitised, to the geolocation providers.
		 *
		 * @param string[] $keys Server variable keys, for example HTTP_CF_IPCOUNTRY.
		 */
		$keys = (array) apply_filters( 'bwcc/geo/server_keys', $keys );
		return array_values( array_unique( array_filter( array_map( 'strval', $keys ) ) ) );
	}

	/**
	 * Region of a request.
	 *
	 * Providers and the bwcc/geo/region filter receive only the sanitised
	 * values of server_keys(), never the raw server variables.
	 *
	 * @param array<string, mixed>|null $server Server variables; null uses the current request.
	 * @return array{code: string, source: string}
	 */
	public function locate( ?array $server = null ): array {
		$values = Request::server_values( $this->server_keys(), $server );
		$result = array(
			'code'   => '',
			'source' => '',
		);
		foreach ( $this->providers() as $id => $provider ) {
			if ( ! $provider->available() ) {
				continue;
			}
			$code = $provider->locate( $values );
			if ( '' !== $code ) {
				$result = array(
					'code'   => $code,
					'source' => (string) $id,
				);
				break;
			}
		}

		/**
		 * Filters the detected region.
		 *
		 * @param array{code: string, source: string} $result Region code and the provider that found it.
		 * @param array<string, string>               $values Sanitised server variables (see GeoLocator::server_keys()).
		 */
		$result = (array) apply_filters( 'bwcc/geo/region', $result, $values );
		return array(
			'code'   => isset( $result['code'] ) && is_scalar( $result['code'] ) ? sanitize_text_field( (string) $result['code'] ) : '',
			'source' => isset( $result['source'] ) && is_scalar( $result['source'] ) ? sanitize_key( (string) $result['source'] ) : '',
		);
	}
}
