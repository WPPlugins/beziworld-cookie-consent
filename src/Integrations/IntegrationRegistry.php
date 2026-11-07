<?php
/**
 * Integration registry.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Integrations;

use Beziworld\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the integration adapters: Google Consent Mode, Google Tag Manager,
 * WP Consent API, Microsoft UET and Clarity, Meta Pixel, TikTok, Matomo
 * and Hotjar. Add-ons register more with the bwcc/integrations filter.
 */
class IntegrationRegistry {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Adapters by id.
	 *
	 * @var array<string, AdapterInterface>|null
	 */
	protected $adapters = null;

	/**
	 * Creates the registry.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Every adapter.
	 *
	 * @return array<string, AdapterInterface>
	 */
	public function all(): array {
		if ( null !== $this->adapters ) {
			return $this->adapters;
		}
		$s    = $this->settings;
		$list = array(
			new Adapter(
				array(
					'id'          => 'gcm',
					'label'       => 'Google Consent Mode v2',
					'description' => __( 'consent default as the first script of the head, consent update after each decision, regional defaults, ads_data_redaction and url_passthrough.', 'beziworld-cookie-consent' ),
					'setting'     => 'cm_enabled',
					'services'    => array( 'google-analytics', 'google-ads', 'google-tag-manager', 'google-adsense' ),
				),
				$s
			),
			new Adapter(
				array(
					'id'          => 'gtm',
					'label'       => 'Google Tag Manager',
					'description' => __( 'dataLayer events bwcc_consent_default and bwcc_consent_update for the Consent Initialization trigger; optional container.', 'beziworld-cookie-consent' ),
					'services'    => array( 'google-tag-manager' ),
				),
				$s
			),
			new WpConsentApi(
				array(
					'id'          => 'wp_consent_api',
					'label'       => 'WP Consent API',
					'description' => __( 'Shares the decision with WooCommerce, Site Kit and other plugins through wp_set_consent().', 'beziworld-cookie-consent' ),
					'setting'     => 'wp_consent_api',
					'services'    => array( 'woocommerce-attribution' ),
				),
				$s
			),
			new Adapter(
				array(
					'id'          => 'uet',
					'label'       => 'Microsoft UET',
					'description' => __( 'uetq consent default and update for ad_storage.', 'beziworld-cookie-consent' ),
					'setting'     => 'adapter_uet',
					'flag'        => 'uet',
					'services'    => array( 'microsoft-uet' ),
				),
				$s
			),
			new Adapter(
				array(
					'id'          => 'clarity',
					'label'       => 'Microsoft Clarity',
					'description' => __( 'clarity("consentv2") with ad_Storage and analytics_Storage.', 'beziworld-cookie-consent' ),
					'setting'     => 'adapter_clarity',
					'flag'        => 'clarity',
					'services'    => array( 'microsoft-clarity' ),
				),
				$s
			),
			new Adapter(
				array(
					'id'          => 'meta',
					'label'       => 'Meta Pixel',
					'description' => __( 'fbq("consent", "grant" or "revoke").', 'beziworld-cookie-consent' ),
					'setting'     => 'adapter_meta',
					'flag'        => 'meta',
					'services'    => array( 'meta-pixel' ),
				),
				$s
			),
			new Adapter(
				array(
					'id'          => 'tiktok',
					'label'       => 'TikTok Pixel',
					'description' => __( 'ttq.grantConsent() and ttq.revokeConsent().', 'beziworld-cookie-consent' ),
					'setting'     => 'adapter_tiktok',
					'flag'        => 'tiktok',
					'services'    => array( 'tiktok-pixel' ),
				),
				$s
			),
			new Adapter(
				array(
					'id'          => 'matomo',
					'label'       => 'Matomo',
					'description' => __( 'requireConsent before tracking, setConsentGiven and forgetConsentGiven.', 'beziworld-cookie-consent' ),
					'setting'     => 'adapter_matomo',
					'flag'        => 'matomo',
					'services'    => array( 'matomo' ),
				),
				$s
			),
			new Adapter(
				array(
					'id'          => 'hotjar',
					'label'       => 'Hotjar',
					'description' => __( 'Blocked until statistics consent; withdrawal deletes the _hj cookies.', 'beziworld-cookie-consent' ),
					'setting'     => 'adapter_hotjar',
					'flag'        => 'hotjar',
					'services'    => array( 'hotjar' ),
				),
				$s
			),
		);
		$adapters = array();
		foreach ( $list as $adapter ) {
			$adapters[ $adapter->id() ] = $adapter;
		}

		/**
		 * Filters the integration adapters.
		 *
		 * @param array<string, AdapterInterface> $adapters Adapters by id.
		 */
		$adapters       = (array) apply_filters( 'bwcc/integrations', $adapters );
		$this->adapters = array_filter(
			$adapters,
			static function ( $adapter ) {
				return $adapter instanceof AdapterInterface;
			}
		);
		return $this->adapters;
	}

	/**
	 * Registers the WordPress hooks of every adapter.
	 */
	public function register_hooks(): void {
		foreach ( $this->all() as $adapter ) {
			$adapter->hooks();
		}
	}

	/**
	 * Flags for the browser scripts.
	 *
	 * @return array<string, int>
	 */
	public function browser_flags(): array {
		$flags = array();
		foreach ( $this->all() as $adapter ) {
			if ( '' !== $adapter->browser_flag() && $adapter->enabled() ) {
				$flags[ $adapter->browser_flag() ] = 1;
			}
		}
		return $flags;
	}
}
