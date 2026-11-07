<?php
/**
 * Legal preset contract.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Regions;

defined( 'ABSPATH' ) || exit;

/**
 * A legal preset: how consent works in a group of regions.
 */
interface PresetInterface {

	public const MODEL_OPT_IN  = 'opt-in';
	public const MODEL_OPT_OUT = 'opt-out';
	public const MODEL_NOTICE  = 'notice';

	/**
	 * Preset id.
	 */
	public function id(): string;

	/**
	 * Human readable name.
	 */
	public function label(): string;

	/**
	 * Consent model: opt-in, opt-out or notice.
	 */
	public function model(): string;

	/**
	 * Country codes (ISO 3166-1 alpha-2) and subdivisions (ISO 3166-2) covered.
	 *
	 * @return string[]
	 */
	public function regions(): array;

	/**
	 * Optional categories that run before a decision.
	 *
	 * @return string[]
	 */
	public function optout_categories(): array;

	/**
	 * Months after which consent is asked for again.
	 */
	public function expiry_months(): int;

	/**
	 * How a Global Privacy Control signal is applied: optout, reject_marketing or ignore.
	 */
	public function gpc(): string;

	/**
	 * Whether "Reject all" is shown on the first layer.
	 */
	public function reject_on_first_layer(): bool;

	/**
	 * Whether the "Your Privacy Choices" link is shown.
	 */
	public function privacy_choices_link(): bool;

	/**
	 * Whether closing the banner counts as rejecting.
	 */
	public function close_rejects(): bool;

	/**
	 * Strictness used to never weaken the rules (higher is stricter).
	 */
	public function strictness(): int;

	/**
	 * Every property as an array.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array;
}
