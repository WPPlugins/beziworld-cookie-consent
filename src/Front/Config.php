<?php
/**
 * Browser configuration.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Front;

use Beziworld\CookieConsent\Consent\Categories;
use Beziworld\CookieConsent\Consent\ConsentCookie;
use Beziworld\CookieConsent\Container;
use Beziworld\CookieConsent\Regions\PresetInterface;
use Beziworld\CookieConsent\Regions\PresetRegistry;
use Beziworld\CookieConsent\Support\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the configuration the browser scripts read.
 *
 * The head configuration holds every legal preset and the region map, so
 * the browser picks the preset itself and the HTML stays the same for every
 * visitor (page caches keep working). Only logged-in users get a REST nonce,
 * and they do not receive cached pages.
 */
class Config {

	/**
	 * Container.
	 *
	 * @var Container
	 */
	protected $c;

	/**
	 * Creates the builder.
	 *
	 * @param Container $c Container.
	 */
	public function __construct( Container $c ) {
		$this->c = $c;
	}

	/**
	 * Short code of a consent model.
	 *
	 * @param string $model Model.
	 */
	protected static function model_code( string $model ): string {
		if ( PresetInterface::MODEL_OPT_OUT === $model ) {
			return 'out';
		}
		return PresetInterface::MODEL_NOTICE === $model ? 'notice' : 'in';
	}

	/**
	 * Version of the banner: changes when texts, layout or categories change.
	 */
	public function banner_version(): string {
		$settings = $this->c->get( 'settings' );
		$keys     = array( 'layout', 'text_title', 'text_message', 'text_optout_message', 'text_notice_message', 'text_accept', 'text_reject', 'text_settings', 'text_save', 'close_button' );
		$data     = array( BWCC_VERSION, $this->c->get( 'categories' )->ids() );
		foreach ( $keys as $key ) {
			$data[] = $settings->get( $key );
		}
		return substr( md5( (string) wp_json_encode( $data ) ), 0, 8 );
	}

	/**
	 * Configuration printed in the head.
	 *
	 * @return array<string, mixed>
	 */
	public function head(): array {
		$settings   = $this->c->get( 'settings' );
		$categories = $this->c->get( 'categories' );
		/**
		 * Presets.
		 *
		 * @var PresetRegistry $presets
		 */
		$presets = $this->c->get( 'presets' );
		$regions = $this->c->get( 'regions' );

		$p = array();
		foreach ( $presets->all() as $id => $preset ) {
			$p[ $id ] = array(
				'm'  => self::model_code( $preset->model() ),
				'oo' => array_values( array_intersect( $preset->optout_categories(), $categories->optional() ) ),
				'r'  => $preset->reject_on_first_layer() ? 1 : 0,
				'x'  => $preset->expiry_months(),
				'g'  => $preset->gpc(),
				'pc' => $preset->privacy_choices_link() ? 1 : 0,
				'cr' => $preset->close_rejects() ? 1 : 0,
				's'  => $preset->strictness(),
			);
		}

		$geo_mode = (string) $settings->get( 'geo_mode', 'browser' );
		$geo      = array(
			'm' => $geo_mode,
			'u' => esc_url_raw( rest_url( 'bwcc/v1/geo' ) ),
			'd' => (string) $settings->get( 'default_preset', 'eu_gdpr' ),
		);
		if ( 'server' === $geo_mode ) {
			$geo['r'] = (string) $this->c->get( 'geo' )->locate()['code'];
		}

		$cm = array(
			'on'  => $settings->get( 'cm_enabled' ) ? 1 : 0,
			'adv' => 'advanced' === $settings->get( 'cm_mode' ) ? 1 : 0,
			'w'   => (int) $settings->get( 'cm_wait', 500 ),
			'red' => $settings->get( 'cm_ads_redaction' ) ? 1 : 0,
			'pt'  => $settings->get( 'cm_url_passthrough' ) ? 1 : 0,
			'rd'  => $settings->get( 'cm_region_defaults' ) ? 1 : 0,
			'map' => $categories->consent_mode_map(),
		);

		$domain = trim( (string) $settings->get( 'cookie_domain', '' ) );
		$config = array(
			'v'     => (int) $settings->get( 'policy_version', 1 ),
			'bv'    => $this->banner_version(),
			'ck'    => array(
				'n' => ConsentCookie::NAME,
				'd' => $domain,
				's' => is_ssl() ? 1 : 0,
			),
			'rc'    => ConsentCookie::REGION_COOKIE,
			'cats'  => $categories->ids(),
			'req'   => array( Categories::NECESSARY ),
			'p'     => $p,
			'map'   => $regions->map(),
			'fb'    => PresetRegistry::STRICT,
			'tzp'   => 'eu_gdpr',
			'tz'    => $settings->get( 'heuristics_tighten' ) ? 1 : 0,
			'gpcm'  => $settings->get( 'gpc_optin_marketing' ) ? 1 : 0,
			'geo'   => $geo,
			'rules' => $settings->get( 'blocking' ) ? $this->c->get( 'rules' )->for_browser() : array(),
			'st'    => 'strict' === $settings->get( 'blocking_mode' ) ? 1 : 0,
			'fp'    => Url::first_party_hosts(),
			'dyn'   => $settings->get( 'dynamic_blocking' ) && $settings->get( 'blocking' ) ? 1 : 0,
			'cm'    => $cm,
			'sh'    => (object) $this->c->get( 'services' )->category_hashes(),
			'sa'    => (object) $this->c->get( 'services' )->asked_since(),
			'rn'    => $settings->get( 'reconsent_new_services' ) ? 1 : 0,
			'ad'    => $this->c->get( 'integrations' )->browser_flags(),
		);

		/**
		 * Filters the configuration printed in the head.
		 *
		 * @param array<string, mixed> $config Configuration.
		 */
		return (array) apply_filters( 'bwcc/config/head', $config );
	}

	/**
	 * Configuration of the user interface script, printed in the footer.
	 *
	 * @return array<string, mixed>
	 */
	public function ui(): array {
		$settings = $this->c->get( 'settings' );
		$services = $this->c->get( 'services' )->active();
		$cookies  = array();
		$storage  = array();
		foreach ( $services as $service ) {
			$category = (string) $service['category'];
			if ( Categories::NECESSARY === $category ) {
				continue;
			}
			foreach ( (array) $service['cookies'] as $cookie ) {
				$cookies[ $category ][] = (string) $cookie['name'];
			}
			foreach ( (array) $service['storage'] as $key ) {
				$storage[ $category ][] = (string) $key;
			}
		}
		foreach ( $cookies as $category => $list ) {
			$cookies[ $category ] = array_values( array_unique( $list ) );
		}

		$categories = $this->c->get( 'categories' );
		$wpca       = array();
		foreach ( $categories->all() as $id => $category ) {
			$wpca[ $id ] = array_values( (array) ( $category['wpca'] ?? array() ) );
		}

		$is_admin = is_user_logged_in() && current_user_can( \Beziworld\CookieConsent\Plugin::capability() );
		$beacon   = null;
		if ( ( $is_admin && $settings->get( 'beacon_admin' ) ) || (int) $settings->get( 'beacon_sample', 0 ) > 0 ) {
			$beacon = array(
				'u'  => esc_url_raw( BWCC_URL . 'assets/js/' . ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? 'beacon.js' : 'beacon.min.js' ) . '?ver=' . BWCC_VERSION ),
				'e'  => esc_url_raw( rest_url( 'bwcc/v1/beacon' ) ),
				'a'  => $is_admin ? 1 : 0,
				'pc' => $is_admin ? 100 : (int) $settings->get( 'beacon_sample', 0 ),
			);
		}

		$config = array(
			'rest'   => esc_url_raw( rest_url( 'bwcc/v1/consent' ) ),
			'nonce'  => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'layout' => (string) $settings->get( 'layout', 'bar' ),
			'bots'   => $settings->get( 'hide_for_bots' ) ? 1 : 0,
			'lock'   => $settings->get( 'scroll_lock' ) ? 1 : 0,
			'ck'     => (object) $cookies,
			'ls'     => (object) $storage,
			'wpca'   => function_exists( 'wp_set_consent' ) || ( $settings->get( 'wp_consent_api' ) && function_exists( 'wp_has_consent' ) ) ? 1 : 0,
			'wpcm'   => $wpca,
			'beacon' => $beacon,
		);

		/**
		 * Filters the configuration of the banner script.
		 *
		 * @param array<string, mixed> $config Configuration.
		 */
		return (array) apply_filters( 'bwcc/config/ui', $config );
	}
}
