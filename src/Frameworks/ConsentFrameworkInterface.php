<?php
/**
 * Consent framework contract (IAB TCF, Google Additional Consent, GPP).
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Frameworks;

defined( 'ABSPATH' ) || exit;

/**
 * A consent signalling framework such as IAB TCF v2.2.
 *
 * The plugin ships no implementation. Serving AdSense, Ad Manager or AdMob
 * in the EEA, the UK and Switzerland requires a CMP certified by Google and
 * registered with IAB Europe under its own CMP ID; an add-on that holds such
 * a registration implements this interface and registers it with the
 * bwcc/frameworks filter.
 */
interface ConsentFrameworkInterface {

	/**
	 * Framework id, for example tcf.
	 */
	public function id(): string;

	/**
	 * Human readable name.
	 */
	public function label(): string;

	/**
	 * Whether the framework is active for the site.
	 */
	public function enabled(): bool;

	/**
	 * Registered CMP ID, or 0 when the implementation has none.
	 */
	public function cmp_id(): int;

	/**
	 * Inline JavaScript printed right after the head bootstrap, for example the __tcfapi stub.
	 */
	public function head_script(): string;

	/**
	 * Extra configuration passed to the browser (window.bwccConfig.fw[id]).
	 *
	 * @return array<string, mixed>
	 */
	public function browser_config(): array;

	/**
	 * Builds the framework consent string from a decision, on the server.
	 *
	 * @param array<string, mixed> $consent Validated consent.
	 * @return string Encoded consent string or an empty string.
	 */
	public function encode( array $consent ): string;
}
