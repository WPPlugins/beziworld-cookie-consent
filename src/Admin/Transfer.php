<?php
/**
 * Configuration export and import.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin;

use Beziworld\CookieConsent\Services\ServiceStore;

defined( 'ABSPATH' ) || exit;

/**
 * Exports the settings and the services of the site as JSON and imports them
 * on another site. The consent log and the site secret are never exported.
 */
class Transfer {

	public const FORMAT = 'beziworld-cookie-consent';

	/**
	 * Configuration as an array.
	 *
	 * @return array<string, mixed>
	 */
	public static function export(): array {
		$settings = get_option( 'bwcc_settings', array() );
		$services = get_option( ServiceStore::OPTION, array() );
		return array(
			'format'   => self::FORMAT,
			'version'  => BWCC_VERSION,
			'exported' => gmdate( 'c' ),
			'site'     => home_url( '/' ),
			'settings' => is_array( $settings ) ? $settings : array(),
			'services' => is_array( $services ) ? $services : array(),
		);
	}

	/**
	 * Imports a configuration.
	 *
	 * @param string $json JSON text.
	 * @return array{ok: bool, message: string}
	 */
	public static function import( string $json ): array {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? '' ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'The file is not a Beziworld - Cookie Consent configuration.', 'beziworld-cookie-consent' ),
			);
		}
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			bwcc()->settings()->replace( $data['settings'] );
		}
		if ( isset( $data['services'] ) && is_array( $data['services'] ) ) {
			$clean = array(
				'services'     => array(),
				'unclassified' => array(),
			);
			foreach ( (array) ( $data['services']['services'] ?? array() ) as $id => $service ) {
				$id = sanitize_key( (string) $id );
				if ( '' === $id || ! is_array( $service ) ) {
					continue;
				}
				$clean['services'][ $id ] = self::clean( $service );
			}
			foreach ( (array) ( $data['services']['unclassified'] ?? array() ) as $key => $item ) {
				if ( is_array( $item ) ) {
					$clean['unclassified'][ sanitize_text_field( (string) $key ) ] = self::clean( $item );
				}
			}
			bwcc()->get( 'services' )->save( $clean );
		}
		bwcc()->get( 'rules' )->flush();
		return array(
			'ok'      => true,
			'message' => __( 'The configuration was imported.', 'beziworld-cookie-consent' ),
		);
	}

	/**
	 * Sanitises imported data recursively.
	 *
	 * @param array<mixed> $data Data.
	 * @return array<mixed>
	 */
	protected static function clean( array $data ): array {
		$out = array();
		foreach ( $data as $key => $value ) {
			$key = is_int( $key ) ? $key : sanitize_text_field( (string) $key );
			if ( is_array( $value ) ) {
				$out[ $key ] = self::clean( $value );
			} elseif ( is_bool( $value ) || is_int( $value ) ) {
				$out[ $key ] = $value;
			} else {
				$out[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $out;
	}
}
