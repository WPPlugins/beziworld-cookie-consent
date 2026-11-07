<?php
/**
 * Suggested privacy policy text.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Docs;

use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a cookie section to the privacy policy guide of WordPress.
 */
class PrivacyPolicy {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Creates the module.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add' ) );
	}

	/**
	 * Suggested text.
	 */
	public static function text(): string {
		$paragraphs = array(
			'<h2>' . esc_html__( 'Cookies and similar technologies', 'beziworld-cookie-consent' ) . '</h2>',
			'<p>' . esc_html__( 'We use cookies and similar technologies (local storage, pixels, embedded content). Necessary cookies keep the site working and are set without consent. Preference, statistics and marketing cookies are used only with your consent, which you give, refuse or change in the cookie banner and at any time with the "Cookie settings" button. Withdrawing consent deletes the cookies of the withdrawn categories.', 'beziworld-cookie-consent' ) . '</p>',
			'<p>' . esc_html__( 'We store a record of each decision as proof of consent: a random consent ID, the date, the versions of this policy and of the banner, the chosen categories, the detected region and how the decision was made. Instead of your IP address and browser we store keyed hashes that cannot be reversed. Records are deleted after the retention period set by the site owner.', 'beziworld-cookie-consent' ) . '</p>',
			'<p>' . esc_html__( 'If your browser sends a Global Privacy Control signal, we honour it as an opt-out of the sale and sharing of personal information and of targeted advertising where the law requires it, and we switch marketing off by default.', 'beziworld-cookie-consent' ) . '</p>',
			'<p>' . esc_html__( 'The full list of cookies and services, with their providers, purposes, lifetimes and countries, is in our cookie declaration.', 'beziworld-cookie-consent' ) . '</p>',
		);
		return implode( "\n", $paragraphs );
	}

	/**
	 * Registers the suggested text.
	 */
	public function add(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'Beziworld - Cookie Consent', wp_kses_post( self::text() ) );
		}
	}
}
