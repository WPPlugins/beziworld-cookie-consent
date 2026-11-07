<?php
/**
 * Geolocation from a local MaxMind DB file.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Geo;

use Beziworld\CookieConsent\Regions\RegionResolver;
use Beziworld\CookieConsent\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Looks up the visitor IP address in a GeoLite2, GeoIP2 or IP2Location MMDB
 * file uploaded by the administrator. Nothing is downloaded by the plugin.
 */
class MmdbGeoProvider implements GeoProviderInterface {

	/**
	 * Absolute path of the database.
	 *
	 * @var string
	 */
	protected $file;

	/**
	 * Opened reader.
	 *
	 * @var MmdbReader|null
	 */
	protected $reader = null;

	/**
	 * Creates the provider.
	 *
	 * @param string $file Absolute path of the database, or an empty string.
	 */
	public function __construct( string $file ) {
		$this->file = $file;
	}

	/**
	 * Absolute path of the database configured in the settings.
	 *
	 * @param string $relative Path relative to the uploads directory.
	 */
	public static function path( string $relative ): string {
		if ( '' === $relative ) {
			return '';
		}
		$uploads = wp_upload_dir( null, false );
		$path    = trailingslashit( (string) $uploads['basedir'] ) . ltrim( str_replace( '..', '', $relative ), '/' );
		return is_readable( $path ) ? $path : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'mmdb';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Local MMDB database', 'beziworld-cookie-consent' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function available(): bool {
		return '' !== $this->file && is_readable( $this->file );
	}

	/**
	 * Opened reader, or null when the file is invalid.
	 */
	public function reader(): ?MmdbReader {
		if ( null === $this->reader && $this->available() ) {
			try {
				$this->reader = new MmdbReader( $this->file );
			} catch ( \RuntimeException $e ) {
				$this->reader = null;
			}
		}
		return $this->reader;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, string> $server Sanitised server variables limited to GeoLocator::server_keys().
	 */
	public function locate( array $server ): string {
		$ip = Request::client_ip( $server );
		return '' === $ip ? '' : $this->lookup( $ip );
	}

	/**
	 * Region code of an IP address.
	 *
	 * @param string $ip IP address.
	 */
	public function lookup( string $ip ): string {
		$reader = $this->reader();
		if ( ! $reader ) {
			return '';
		}
		try {
			$record = $reader->get( $ip );
		} catch ( \RuntimeException $e ) {
			return '';
		}
		if ( ! is_array( $record ) ) {
			return '';
		}
		$country = (string) ( $record['country']['iso_code'] ?? ( $record['country_code'] ?? '' ) );
		$region  = (string) ( $record['subdivisions'][0]['iso_code'] ?? ( $record['region_code'] ?? '' ) );
		if ( '' === $country ) {
			return '';
		}
		return RegionResolver::normalize( '' !== $region ? $country . '-' . $region : $country );
	}
}
