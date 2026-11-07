<?php
/**
 * WP Consent API integration.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin as the consent management platform of the WP Consent
 * API and keeps its categories in sync.
 *
 * The browser part calls wp_set_consent() for every category after each
 * decision (consent.js). WooCommerce order attribution reads the category
 * chosen in the settings (statistics by default).
 */
class WpConsentApi extends Adapter {

	/**
	 * Whether the WP Consent API plugin is active.
	 */
	public static function available(): bool {
		return function_exists( 'wp_has_consent' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function hooks(): void {
		if ( ! $this->enabled() ) {
			return;
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook defined by the WP Consent API.
		add_filter( 'wp_consent_api_registered_' . BWCC_BASENAME, '__return_true' );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook defined by the WP Consent API.
		add_filter( 'wp_get_consent_type', array( $this, 'consent_type' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'attribution_category' ), 100 );
	}

	/**
	 * Default consent type for server-side checks.
	 *
	 * The real type depends on the region and is set in the browser
	 * (window.wp_consent_type); on the server the strict default applies.
	 *
	 * @param mixed $type Current type.
	 * @return string
	 */
	public function consent_type( $type ) {
		unset( $type );
		return 'optin';
	}

	/**
	 * Lets WooCommerce order attribution follow the configured category.
	 */
	public function attribution_category(): void {
		if ( ! wp_script_is( 'wp-consent-api-integration', 'enqueued' ) ) {
			return;
		}
		$map      = array(
			'statistics' => 'statistics',
			'marketing'  => 'marketing',
		);
		$category = $map[ (string) $this->settings->get( 'wc_attribution_category', 'statistics' ) ] ?? 'statistics';
		wp_add_inline_script( 'wp-consent-api-integration', 'if(window.wc_order_attribution&&window.wc_order_attribution.params){window.wc_order_attribution.params.consentCategory=' . wp_json_encode( $category ) . ';}', 'after' );
	}
}
