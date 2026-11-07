<?php
/**
 * Geolocation provider contract.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Geo;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the region of a request without calling external services.
 */
interface GeoProviderInterface {

	/**
	 * Provider id.
	 */
	public function id(): string;

	/**
	 * Human readable name.
	 */
	public function label(): string;

	/**
	 * Whether the provider can answer at all (for example a database file exists).
	 */
	public function available(): bool;

	/**
	 * Region code of a request: XX or XX-YYY, or an empty string when unknown.
	 *
	 * @param array<string, string> $server Sanitised server variables limited to GeoLocator::server_keys(), never the raw $_SERVER array.
	 */
	public function locate( array $server ): string;
}
