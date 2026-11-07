<?php
/**
 * Scanner tab.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin\Tabs;

use Beziworld\CookieConsent\Admin\AdminPage;
use Beziworld\CookieConsent\Admin\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Starts scans, shows their progress and results, and the before-consent check.
 */
class ScannerTab extends Tab {

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		$scanner = $this->plugin->get( 'scanner' );
		$state   = $scanner->state();
		$summary = (array) ( $state['summary'] ?? array() );

		echo '<div class="bwcc-grid bwcc-grid--wide">';
		$this->card( __( 'Local scanner', 'beziworld-cookie-consent' ), __( 'Loads pages of the site through this server as a first-time visitor (home, posts, pages, shop, cart, checkout, archives, pages with forms, search) and recognises scripts, embeds, pixels, stylesheets and cookies with the built-in database. Scripts that set cookies in the browser are found by the browser scanner while you browse the site as an administrator.', 'beziworld-cookie-consent' ), __( 'Scanner', 'beziworld-cookie-consent' ) );
		echo '<div class="bwcc-scan" data-bwcc-scan data-next="' . esc_url( AdminPage::url( 'scanner' ) ) . '"' . ( $scanner->is_running() ? ' data-running="1"' : '' ) . '>';
		echo '<p><button type="button" class="bw-btn bw-btn--primary" data-bwcc-scan-start>' . esc_html__( 'Scan now', 'beziworld-cookie-consent' ) . '</button></p>';
		echo '<div class="bwcc-progress" hidden data-bwcc-scan-progress><span></span></div><p class="bwcc-muted" data-bwcc-scan-status aria-live="polite"></p>';
		echo '</div>';
		echo '<dl class="bwcc-dl">';
		echo '<dt>' . esc_html__( 'Last scan', 'beziworld-cookie-consent' ) . '</dt><dd>' . esc_html( $this->date( (int) ( $state['finished'] ?? 0 ) ) ) . '</dd>';
		echo '<dt>' . esc_html__( 'Pages loaded', 'beziworld-cookie-consent' ) . '</dt><dd>' . esc_html( (string) ( $summary['pages'] ?? 0 ) ) . '</dd>';
		echo '<dt>' . esc_html__( 'Services found', 'beziworld-cookie-consent' ) . '</dt><dd>' . esc_html( (string) ( $summary['services'] ?? 0 ) ) . '</dd>';
		echo '<dt>' . esc_html__( 'New', 'beziworld-cookie-consent' ) . '</dt><dd>' . esc_html( (string) count( (array) ( $summary['new'] ?? array() ) ) ) . '</dd>';
		echo '<dt>' . esc_html__( 'To classify', 'beziworld-cookie-consent' ) . '</dt><dd>' . esc_html( (string) ( $summary['unclassified'] ?? 0 ) ) . '</dd>';
		echo '</dl>';
		if ( ! empty( $summary['adsense'] ) ) {
			echo '<div class="bw-notice bw-notice--warn"><div class="bw-notice__body">' . esc_html__( 'Google AdSense was found. Google requires a certified IAB TCF v2.2 CMP for ads in the EEA, the UK and Switzerland; this plugin is not certified. See Tools > Diagnostics.', 'beziworld-cookie-consent' ) . '</div></div>';
		}
		$this->end();

		$this->card( __( 'Schedule and browser scanner', 'beziworld-cookie-consent' ), '', __( 'Settings', 'beziworld-cookie-consent' ) );
		Fields::open_form( 'scanner', Fields::section_keys( 'scanner' ) );
		Fields::table( Fields::section_keys( 'scanner' ) );
		Fields::close_form();
		$this->end();
		echo '</div>';

		$done = (array) ( $state['done'] ?? array() );
		if ( array() !== $done ) {
			$this->card( __( 'Scanned pages', 'beziworld-cookie-consent' ), '', '' );
			echo '<div class="bw-table-wrap"><table class="bw-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'HTTP status', 'beziworld-cookie-consent' ) . '</th></tr></thead><tbody>';
			foreach ( $done as $row ) {
				$code = (int) $row['status'];
				echo '<tr><td><a href="' . esc_url( (string) $row['item'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $this->short_url( (string) $row['item'] ) ) . '</a></td><td>';
				$this->render_badge( 0 === $code ? __( 'error', 'beziworld-cookie-consent' ) : (string) $code, $code >= 200 && $code < 400 ? 'ok' : 'danger' );
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
			foreach ( (array) ( $state['errors'] ?? array() ) as $error ) {
				echo '<p class="bwcc-muted">' . esc_html( $this->short_url( (string) $error['item'] ) . ': ' . (string) $error['error'] ) . '</p>';
			}
			$this->end();
		}

		$this->pre_consent();
	}

	/**
	 * Before-consent check results.
	 */
	public function pre_consent(): void {
		$diagnostics = $this->plugin->get( 'diagnostics' );
		$last        = $diagnostics->last();
		$this->card(
			__( 'Before-consent check', 'beziworld-cookie-consent' ),
			__( 'Loads pages as a first-time visitor from the EU, without any cookie, and lists every cookie set, every external script, frame and inline tracker that is not held back, and every request that sends the IP address to a third party. It also runs after every scan.', 'beziworld-cookie-consent' ),
			__( 'Compliance', 'beziworld-cookie-consent' ),
			'bwcc-precheck'
		);
		echo '<p class="bwcc-actions bwcc-actions--status"><button type="button" class="bw-btn" data-bwcc-diagnose data-next="' . esc_url( AdminPage::url( 'scanner' ) ) . '">' . esc_html__( 'Run the check now', 'beziworld-cookie-consent' ) . '</button> <span class="bwcc-muted" data-bwcc-diagnose-status aria-live="polite">';
		if ( ! empty( $last['time'] ) ) {
			/* translators: %s: date. */
			echo esc_html( sprintf( __( 'Last run: %s', 'beziworld-cookie-consent' ), $this->date( (int) $last['time'] ) ) );
		}
		echo '</span></p>';
		if ( ! empty( $last['checks'] ) ) {
			$this->checks( (array) $last['checks'] );
		} else {
			echo '<p class="bwcc-muted">' . esc_html__( 'No results yet.', 'beziworld-cookie-consent' ) . '</p>';
		}
		$this->end();
	}
}
