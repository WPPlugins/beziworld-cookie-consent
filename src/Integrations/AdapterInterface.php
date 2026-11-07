<?php
/**
 * Integration adapter contract.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * An integration that passes consent decisions to a tag or platform.
 *
 * The browser side of built-in adapters lives in head.js and consent.js and
 * is switched on through browser_flag(). Add-ons can add their own browser
 * code by listening to the bwcc:consent event.
 */
interface AdapterInterface {

	/**
	 * Adapter id.
	 */
	public function id(): string;

	/**
	 * Human readable name.
	 */
	public function label(): string;

	/**
	 * What the adapter does.
	 */
	public function description(): string;

	/**
	 * Whether the adapter is switched on.
	 */
	public function enabled(): bool;

	/**
	 * Key of the flag passed to the browser scripts, or an empty string.
	 */
	public function browser_flag(): string;

	/**
	 * Service ids (signatures) the adapter handles, used to show whether it is needed.
	 *
	 * @return string[]
	 */
	public function services(): array;

	/**
	 * Registers WordPress hooks of the adapter.
	 */
	public function hooks(): void;
}
