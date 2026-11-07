<?php
/**
 * Signature source contract.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Signatures;

defined( 'ABSPATH' ) || exit;

/**
 * A local source of service and cookie signatures.
 */
interface SignatureSourceInterface {

	/**
	 * Source id.
	 */
	public function id(): string;

	/**
	 * Services with URL, inline and cookie signatures, by service id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function services(): array;

	/**
	 * Information about a cookie or storage key, or null when unknown.
	 *
	 * Keys: service (id or empty), name, category, provider, purpose,
	 * duration, privacy, source.
	 *
	 * @param string $name Cookie or storage key name.
	 * @return array<string, string>|null
	 */
	public function cookie( string $name ): ?array;
}
