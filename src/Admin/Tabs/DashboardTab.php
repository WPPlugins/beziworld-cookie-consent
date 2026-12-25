<?php
/**
 * Dashboard tab with the setup wizard.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin\Tabs;

use Beziworld\CookieConsent\Admin\Actions;
use Beziworld\CookieConsent\Admin\AdminPage;
use Beziworld\CookieConsent\Admin\Fields;
use Beziworld\CookieConsent\Consent\Statistics;
use Beziworld\CookieConsent\Diagnostics\Diagnostics;
use Beziworld\CookieConsent\Integrations\Conflicts;
use Beziworld\CookieConsent\Support\TrustedProxy;

defined( 'ABSPATH' ) || exit;

/**
 * Overview of the consent setup, and the first-run wizard: region, scan,
 * review, appearance, publication.
 */
class DashboardTab extends Tab {

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Wizard step selection only.
		$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
		if ( '' !== $step || ! $this->plugin->settings()->get( 'wizard_done' ) ) {
			$this->wizard( '' !== $step ? $step : 'region' );
			return;
		}
		$this->overview();
	}

	/**
	 * Overview cards.
	 */
	protected function overview(): void {
		$settings = $this->plugin->settings();
		$services = $this->plugin->get( 'services' );
		$state    = $this->plugin->get( 'scanner' )->state();
		$summary  = (array) ( $state['summary'] ?? array() );
		$labels   = $this->plugin->get( 'categories' )->labels( true );

		$this->warnings();

		echo '<div class="bwcc-grid">';

		$this->card( __( 'Status', 'beziworld-cookie-consent' ), '', __( 'Consent', 'beziworld-cookie-consent' ) );
		echo '<dl class="bwcc-dl">';
		echo '<dt>' . esc_html__( 'Banner', 'beziworld-cookie-consent' ) . '</dt><dd>';
		if ( $settings->get( 'enabled' ) ) {
			$this->render_badge( __( 'Live', 'beziworld-cookie-consent' ), 'ok' );
		} else {
			$this->render_badge( __( 'Off', 'beziworld-cookie-consent' ), 'danger' );
		}
		echo '</dd><dt>' . esc_html__( 'Blocking before consent', 'beziworld-cookie-consent' ) . '</dt><dd>';
		if ( $settings->get( 'blocking' ) ) {
			$this->render_badge( 'strict' === $settings->get( 'blocking_mode' ) ? __( 'On, strict', 'beziworld-cookie-consent' ) : __( 'On, safe', 'beziworld-cookie-consent' ), 'ok' );
		} else {
			$this->render_badge( __( 'Off', 'beziworld-cookie-consent' ), 'danger' );
		}
		echo '</dd><dt>' . esc_html__( 'Google Consent Mode v2', 'beziworld-cookie-consent' ) . '</dt><dd>';
		if ( $settings->get( 'cm_enabled' ) ) {
			$this->render_badge( 'advanced' === $settings->get( 'cm_mode' ) ? __( 'Advanced', 'beziworld-cookie-consent' ) : __( 'Basic', 'beziworld-cookie-consent' ), 'ok' );
		} else {
			$this->render_badge( __( 'Off', 'beziworld-cookie-consent' ), 'warn' );
		}
		echo '</dd>';
		$geo = array(
			'browser' => __( 'In the browser', 'beziworld-cookie-consent' ),
			'server'  => __( 'In the HTML', 'beziworld-cookie-consent' ),
			'off'     => __( 'One preset everywhere', 'beziworld-cookie-consent' ),
		);
		echo '<dt>' . esc_html__( 'Region detection', 'beziworld-cookie-consent' ) . '</dt><dd>' . esc_html( $geo[ (string) $settings->get( 'geo_mode' ) ] ?? '' ) . '</dd>';
		echo '<dt>' . esc_html__( 'Policy version', 'beziworld-cookie-consent' ) . '</dt><dd>' . esc_html( (string) $settings->get( 'policy_version' ) ) . '</dd>';
		echo '</dl>';
		echo '<p class="bwcc-actions"><a class="bw-btn bw-btn--sm" href="' . esc_url( AdminPage::url( 'banner' ) ) . '">' . esc_html__( 'Banner settings', 'beziworld-cookie-consent' ) . '</a> <a class="bw-btn bw-btn--sm bw-btn--ghost" href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View the site', 'beziworld-cookie-consent' ) . '</a></p>';
		$this->end();

		$counts = array();
		foreach ( $services->active() as $service ) {
			$counts[ (string) $service['category'] ] = ( $counts[ (string) $service['category'] ] ?? 0 ) + 1;
		}
		$this->card( __( 'Services and cookies', 'beziworld-cookie-consent' ), '', __( 'Inventory', 'beziworld-cookie-consent' ) );
		echo '<ul class="bwcc-cats">';
		foreach ( $labels as $id => $label ) {
			if ( 'unclassified' === $id ) {
				continue;
			}
			echo '<li><span class="bw-badge bw-badge--' . esc_attr( $this->category_kind( $id ) ) . '">' . esc_html( $label ) . '</span> <strong>' . esc_html( (string) ( $counts[ $id ] ?? 0 ) ) . '</strong></li>';
		}
		$attention = $services->attention_count();
		echo '<li><span class="bw-badge bw-badge--warn">' . esc_html__( 'To review', 'beziworld-cookie-consent' ) . '</span> <strong>' . esc_html( (string) $attention ) . '</strong></li>';
		echo '</ul>';
		echo '<p class="bwcc-actions"><a class="bw-btn bw-btn--sm" href="' . esc_url( AdminPage::url( 'services' ) ) . '">' . esc_html__( 'Review services', 'beziworld-cookie-consent' ) . '</a></p>';
		$this->end();

		$this->card( __( 'Last scan', 'beziworld-cookie-consent' ), '', __( 'Scanner', 'beziworld-cookie-consent' ) );
		echo '<dl class="bwcc-dl">';
		echo '<dt>' . esc_html__( 'Finished', 'beziworld-cookie-consent' ) . '</dt><dd>' . esc_html( $this->date( (int) ( $state['finished'] ?? 0 ) ) ) . '</dd>';
		echo '<dt>' . esc_html__( 'Pages', 'beziworld-cookie-consent' ) . '</dt><dd>' . esc_html( (string) ( $summary['pages'] ?? 0 ) ) . '</dd>';
		// The check can run on its own after a scan, so the stored result is the current one.
		$last_check = $this->plugin->get( 'diagnostics' )->last();
		if ( ! empty( $last_check['checks'] ) ) {
			$check_counts = Diagnostics::count_checks( (array) $last_check['checks'] );
			echo '<dt>' . esc_html__( 'Before-consent check', 'beziworld-cookie-consent' ) . '</dt><dd>';
			$this->render_badge( sprintf( /* translators: %d: count. */ __( '%d OK', 'beziworld-cookie-consent' ), $check_counts['ok'] ), 'ok' );
			echo ' ';
			$this->render_badge( sprintf( /* translators: %d: count. */ __( '%d to fix', 'beziworld-cookie-consent' ), $check_counts['fix'] ), $check_counts['fix'] > 0 ? 'danger' : 'ok' );
			echo '</dd>';
		}
		echo '</dl>';
		echo '<p class="bwcc-actions"><a class="bw-btn bw-btn--sm" href="' . esc_url( AdminPage::url( 'scanner' ) ) . '">' . esc_html__( 'Open the scanner', 'beziworld-cookie-consent' ) . '</a></p>';
		$this->end();

		$report = $this->plugin->get( 'statistics' )->report( 30 );
		$this->card( __( 'Decisions in the last 30 days', 'beziworld-cookie-consent' ), __( 'Daily totals from this server, without tracking anyone.', 'beziworld-cookie-consent' ), __( 'Statistics', 'beziworld-cookie-consent' ) );
		echo '<ul class="bwcc-bars">';
		foreach ( StatisticsTab::outcome_labels() as $outcome => $label ) {
			$value = (int) $report['outcomes'][ $outcome ];
			echo '<li><span>' . esc_html( $label ) . '</span><span class="bwcc-bar" aria-hidden="true"><span style="width:' . esc_attr( (string) round( Statistics::share( $value, $report['total'] ) ) ) . '%"></span></span><strong>' . esc_html( number_format_i18n( $value ) ) . '</strong></li>';
		}
		echo '</ul>';
		echo '<p class="bwcc-actions"><a class="bw-btn bw-btn--sm" href="' . esc_url( AdminPage::url( 'statistics' ) ) . '">' . esc_html__( 'Open the statistics', 'beziworld-cookie-consent' ) . '</a></p>';
		$this->end();

		echo '</div>';

		$ip = (array) ( $summary['ip_transfer'] ?? array() );
		if ( array() !== $ip ) {
			$this->card( __( 'Requests that send the visitor IP address to third parties', 'beziworld-cookie-consent' ), __( 'These resources load without cookies but still transfer the IP address (LG München I, 3 O 17493/20 on Google Fonts). Host fonts locally, switch off the emoji CDN and hold back Gravatar.', 'beziworld-cookie-consent' ), __( 'Beyond cookies', 'beziworld-cookie-consent' ) );
			echo '<ul class="bwcc-hosts">';
			foreach ( $ip as $host => $service ) {
				echo '<li><code>' . esc_html( (string) $host ) . '</code> ';
				if ( '' !== $service ) {
					$this->render_badge( (string) $service, 'info' );
				} else {
					$this->render_badge( __( 'unknown', 'beziworld-cookie-consent' ), 'warn' );
				}
				echo '</li>';
			}
			echo '</ul>';
			echo '<p class="bwcc-actions"><a class="bw-btn bw-btn--sm" href="' . esc_url( AdminPage::url( 'tools', array( 'section' => 'fonts' ) ) ) . '">' . esc_html__( 'Host Google Fonts locally', 'beziworld-cookie-consent' ) . '</a> <a class="bw-btn bw-btn--sm bw-btn--ghost" href="' . esc_url( AdminPage::url( 'banner', array( 'section' => 'privacy' ) ) ) . '">' . esc_html__( 'Emoji and Gravatar', 'beziworld-cookie-consent' ) . '</a></p>';
			$this->end();
		}
	}

	/**
	 * Warnings about conflicts and AdSense.
	 */
	protected function warnings(): void {
		$conflicts = Conflicts::active();
		if ( array() !== $conflicts ) {
			echo '<div class="bw-notice bw-notice--warn"><div class="bw-notice__body">' . esc_html(
				sprintf(
					/* translators: %s: plugin names. */
					__( 'Another consent plugin is active: %s. Deactivate it to avoid two banners.', 'beziworld-cookie-consent' ),
					implode( ', ', $conflicts )
				)
			) . '</div></div>';
		}
		if ( 'untrusted' === TrustedProxy::status( $this->plugin->settings() )['state'] ) {
			echo '<div class="bw-notice bw-notice--warn"><div class="bw-notice__body"><strong>' . esc_html__( 'The site seems to be behind a proxy or CDN.', 'beziworld-cookie-consent' ) . '</strong> ' . esc_html__( 'Visitors may share one limit of decisions, so some decisions are saved late.', 'beziworld-cookie-consent' ) . ' <a href="' . esc_url( AdminPage::url( 'consents' ) ) . '#bwcc-field-proxy_mode">' . esc_html__( 'Set up the trusted proxy', 'beziworld-cookie-consent' ) . '</a></div></div>';
		}
		$services = $this->plugin->get( 'services' )->all();
		if ( isset( $services['google-adsense'] ) && ! $this->plugin->get( 'frameworks' )->has_tcf() ) {
			echo '<div class="bw-notice bw-notice--warn"><div class="bw-notice__body"><strong>' . esc_html__( 'Google AdSense detected.', 'beziworld-cookie-consent' ) . '</strong> ' . esc_html__( 'Google requires publishers that show ads in the EEA, the UK and Switzerland to use a Google-certified CMP registered with IAB Europe (TCF). This plugin is not certified, so ads wait for marketing consent and Google may serve limited ads there. Google Ads and GA4 only need Consent Mode v2, which is included.', 'beziworld-cookie-consent' ) . '</div></div>';
		}
	}

	/**
	 * First-run wizard.
	 *
	 * @param string $step Step id.
	 */
	protected function wizard( string $step ): void {
		$steps = array(
			'region'  => __( 'Region', 'beziworld-cookie-consent' ),
			'scan'    => __( 'Scan', 'beziworld-cookie-consent' ),
			'review'  => __( 'Review', 'beziworld-cookie-consent' ),
			'look'    => __( 'Appearance', 'beziworld-cookie-consent' ),
			'publish' => __( 'Publish', 'beziworld-cookie-consent' ),
		);
		$step  = isset( $steps[ $step ] ) ? $step : 'region';
		echo '<ol class="bwcc-steps">';
		$passed = true;
		foreach ( $steps as $id => $label ) {
			if ( $id === $step ) {
				$passed = false;
			}
			echo '<li class="' . esc_attr( $id === $step ? 'is-current' : ( $passed ? 'is-done' : '' ) ) . '"' . ( $id === $step ? ' aria-current="step"' : '' ) . '>' . esc_html( $label ) . '</li>';
		}
		echo '</ol>';

		switch ( $step ) {
			case 'region':
				$this->card( __( 'Where are your visitors?', 'beziworld-cookie-consent' ), __( 'Choose whether the rules follow the visitor region (GDPR in Europe, CCPA in California and so on) or one preset applies everywhere. Without a CDN header or a local database every visitor gets the strictest opt-in rules, which is always lawful.', 'beziworld-cookie-consent' ), __( 'Step 1 of 5', 'beziworld-cookie-consent' ) );
				Actions::open( 'wizard' );
				echo '<input type="hidden" name="step" value="region">';
				Fields::table( array( 'geo_mode', 'default_preset' ) );
				echo '<div class="bw-savebar"><button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Continue', 'beziworld-cookie-consent' ) . '</button></div></form>';
				$this->end();
				break;
			case 'scan':
				$this->card( __( 'Scan the site', 'beziworld-cookie-consent' ), __( 'The scanner loads pages of your site on this server and recognises services and cookies with the built-in database. Nothing is sent to external services.', 'beziworld-cookie-consent' ), __( 'Step 2 of 5', 'beziworld-cookie-consent' ) );
				echo '<div class="bwcc-scan" data-bwcc-scan data-next="' . esc_url( AdminPage::url( 'dashboard', array( 'step' => 'review' ) ) ) . '">';
				echo '<p><button type="button" class="bw-btn bw-btn--primary" data-bwcc-scan-start>' . esc_html__( 'Start the scan', 'beziworld-cookie-consent' ) . '</button> <a class="bw-btn bw-btn--ghost" href="' . esc_url( AdminPage::url( 'dashboard', array( 'step' => 'review' ) ) ) . '">' . esc_html__( 'Skip', 'beziworld-cookie-consent' ) . '</a></p>';
				echo '<div class="bwcc-progress" hidden data-bwcc-scan-progress><span></span></div><p class="bwcc-muted" data-bwcc-scan-status aria-live="polite"></p>';
				echo '</div>';
				$this->end();
				break;
			case 'review':
				$this->card( __( 'Review what was found', 'beziworld-cookie-consent' ), __( 'Known services are already in their categories. Items without a category are listed in Services and cookies; you can assign them now or later.', 'beziworld-cookie-consent' ), __( 'Step 3 of 5', 'beziworld-cookie-consent' ) );
				( new ServicesTab( $this->plugin ) )->summary();
				Actions::open( 'wizard' );
				echo '<input type="hidden" name="step" value="review">';
				echo '<div class="bw-savebar"><a class="bw-btn" href="' . esc_url( AdminPage::url( 'services' ) ) . '">' . esc_html__( 'Edit services', 'beziworld-cookie-consent' ) . '</a> <button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Continue', 'beziworld-cookie-consent' ) . '</button></div></form>';
				$this->end();
				break;
			case 'look':
				$this->card( __( 'Appearance', 'beziworld-cookie-consent' ), __( '"Accept all" and "Reject all" always have the same visual weight. Colours follow the theme unless you pick your own.', 'beziworld-cookie-consent' ), __( 'Step 4 of 5', 'beziworld-cookie-consent' ) );
				Actions::open( 'wizard' );
				echo '<input type="hidden" name="step" value="look">';
				Fields::table( array( 'layout', 'theme', 'colors', 'color_accent', 'privacy_page' ) );
				echo '<div class="bw-savebar"><button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Continue', 'beziworld-cookie-consent' ) . '</button></div></form>';
				$this->end();
				break;
			default:
				$this->card( __( 'Publish', 'beziworld-cookie-consent' ), __( 'From now on visitors see the banner and nothing optional loads before their consent. Clear the page cache after publishing.', 'beziworld-cookie-consent' ), __( 'Step 5 of 5', 'beziworld-cookie-consent' ) );
				echo '<ul class="bwcc-list"><li>' . esc_html__( 'Add the Cookie declaration block or the [bwcc_cookie_declaration] shortcode to your cookie or privacy policy page.', 'beziworld-cookie-consent' ) . '</li><li>' . esc_html__( 'Add a "Cookie settings" link to the footer menu: a custom link with the URL #bwcc-settings.', 'beziworld-cookie-consent' ) . '</li></ul>';
				Actions::open( 'wizard' );
				echo '<input type="hidden" name="step" value="publish">';
				echo '<div class="bw-savebar"><button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Publish the banner', 'beziworld-cookie-consent' ) . '</button></div></form>';
				$this->end();
		}
		Actions::open( 'wizard', 'bwcc-skip' );
		echo '<input type="hidden" name="step" value="skip"><button type="submit" class="bw-btn bw-btn--sm bw-btn--ghost">' . esc_html__( 'Skip the wizard', 'beziworld-cookie-consent' ) . '</button></form>';
	}
}
