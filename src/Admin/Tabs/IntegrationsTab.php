<?php
/**
 * Integrations tab.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin\Tabs;

use Beziworld\CookieConsent\Admin\Fields;
use Beziworld\CookieConsent\Integrations\WpConsentApi;

defined( 'ABSPATH' ) || exit;

/**
 * Google Consent Mode v2, Google Tag Manager, WP Consent API and the
 * consent adapters of advertising and analytics platforms.
 */
class IntegrationsTab extends Tab {

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		$sections = array(
			'google'       => __( 'Google Consent Mode and GTM', 'beziworld-cookie-consent' ),
			'integrations' => __( 'Other platforms', 'beziworld-cookie-consent' ),
		);
		$current  = $this->section( $sections );

		echo '<div class="bw-split">';
		$this->split_nav( 'integrations', $sections, $current );
		echo '<div class="bw-split__content">';
		if ( 'google' === $current ) {
			$this->card( $sections['google'], __( 'The consent default is the first script of the head, before GTM and gtag, with the stored choice of returning visitors, so nothing is lost and nothing flickers. In the basic mode Google tags wait for consent; in the advanced mode they load with consent denied and send cookieless pings.', 'beziworld-cookie-consent' ), __( 'Google', 'beziworld-cookie-consent' ) );
		} else {
			$this->card( $sections['integrations'], __( 'Adapters pass every decision to the platform API. The scripts of these platforms are blocked until consent anyway; the adapters handle withdrawal and platforms loaded in other ways.', 'beziworld-cookie-consent' ), __( 'Adapters', 'beziworld-cookie-consent' ) );
		}
		$keys = Fields::section_keys( $current );
		Fields::open_form( 'integrations', $keys, $current );
		Fields::table( $keys );
		Fields::close_form();
		$this->end();

		if ( 'google' === $current ) {
			$this->card( __( 'Tag Manager setup', 'beziworld-cookie-consent' ), __( 'Use these dataLayer events as triggers. Google tags read the consent state themselves; for other tags add a consent check or a trigger on bwcc_consent_update.', 'beziworld-cookie-consent' ), __( 'GTM', 'beziworld-cookie-consent' ) );
			echo '<ul class="bwcc-list">';
			echo '<li><code>bwcc_consent_default</code>: ' . esc_html__( 'pushed before GTM loads, with bwcc_categories, bwcc_region, bwcc_preset and bwcc_decided. Fires together with the Consent Initialization trigger.', 'beziworld-cookie-consent' ) . '</li>';
			echo '<li><code>bwcc_consent_update</code>: ' . esc_html__( 'pushed after every decision, with bwcc_categories and bwcc_method.', 'beziworld-cookie-consent' ) . '</li>';
			echo '</ul>';
			echo '<pre class="bwcc-code"><code>' . esc_html( "gtag('consent', 'default', {\n  ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied',\n  analytics_storage: 'denied', functionality_storage: 'denied',\n  personalization_storage: 'denied', security_storage: 'granted',\n  wait_for_update: 500\n});" ) . '</code></pre>';
			$this->end();
		} else {
			$this->card( __( 'Status', 'beziworld-cookie-consent' ), '', __( 'Detected', 'beziworld-cookie-consent' ) );
			$services = $this->plugin->get( 'services' )->all();
			echo '<div class="bw-table-wrap"><table class="bw-table"><thead><tr><th scope="col">' . esc_html__( 'Integration', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'What it does', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'On this site', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Status', 'beziworld-cookie-consent' ) . '</th></tr></thead><tbody>';
			foreach ( $this->plugin->get( 'integrations' )->all() as $adapter ) {
				$found = array_intersect( $adapter->services(), array_keys( $services ) );
				echo '<tr><td><strong>' . esc_html( $adapter->label() ) . '</strong></td><td>' . esc_html( $adapter->description() ) . '</td><td>';
				if ( array() !== $found ) {
					$this->render_badge( __( 'Found', 'beziworld-cookie-consent' ), 'info' );
				} else {
					echo '<span class="bwcc-muted">' . esc_html__( 'not found', 'beziworld-cookie-consent' ) . '</span>';
				}
				echo '</td><td>';
				if ( $adapter->enabled() ) {
					$this->render_badge( __( 'On', 'beziworld-cookie-consent' ), 'ok' );
				} else {
					$this->render_badge( __( 'Off', 'beziworld-cookie-consent' ), 'warn' );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
			echo '<p class="bwcc-muted">' . esc_html( WpConsentApi::available() ? __( 'The WP Consent API plugin is active.', 'beziworld-cookie-consent' ) : __( 'The WP Consent API plugin is not installed; the integration starts as soon as it is.', 'beziworld-cookie-consent' ) ) . '</p>';
			$this->end();

			$this->card( __( 'IAB TCF and Google-certified CMP', 'beziworld-cookie-consent' ), '', __( 'Limitation', 'beziworld-cookie-consent' ) );
			echo '<p>' . esc_html__( 'Publishers that show Google ads (AdSense, Ad Manager, AdMob) to visitors in the EEA, the UK and Switzerland must use a consent platform certified by Google that implements IAB TCF and is registered with IAB Europe under its own CMP ID. This free, local plugin does not hold such a registration, so it does not provide TCF and is not on the Google list. Ads stay blocked until marketing consent. Advertisers using Google Ads conversion tracking and GA4 only need Consent Mode v2, which is fully supported.', 'beziworld-cookie-consent' ) . '</p>';
			echo '<p class="bwcc-muted">' . esc_html__( 'The plugin is prepared for a TCF add-on: it exposes a consent framework interface and hooks for the __tcfapi stub and the TC string.', 'beziworld-cookie-consent' ) . '</p>';
			$this->end();
		}
		echo '</div></div>';
	}
}
