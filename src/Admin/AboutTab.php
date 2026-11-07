<?php
/**
 * "About the author" tab.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * A plain informational tab with the author's company details, links to the
 * plugin page and an optional, voluntary way to support development by bank
 * transfer. It makes no external requests and unlocks nothing.
 */
class AboutTab {

	private const EMAIL     = 'biuro@beziworld.eu';
	private const ACCOUNT   = '81 1020 1433 0000 1902 0168 0610';
	private const IBAN      = 'PL81 1020 1433 0000 1902 0168 0610';
	private const SWIFT     = 'BPKOPLPW';
	private const RECIPIENT = 'Beziworld Kamil Ćwiertnia';

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		/* translators: %s: plugin name. */
		$transfer_title = sprintf( __( 'Support for %s', 'beziworld-cookie-consent' ), AdminShell::PLUGIN_NAME );

		echo '<p class="bw-card__lead bwcc-about-lead">' . esc_html(
			sprintf(
				/* translators: %s: plugin name. */
				__( '%s is designed, built and maintained by Beziworld, a software studio from Poland.', 'beziworld-cookie-consent' ),
				AdminShell::PLUGIN_NAME
			)
		) . '</p>';

		echo '<div class="bwcc-about-grid">';

		echo '<section class="bw-card bwcc-about-card">';
		echo '<h2 class="bw-card__title">' . esc_html__( 'Author', 'beziworld-cookie-consent' ) . '</h2>';
		echo '<address>';
		echo '<strong>' . esc_html( self::RECIPIENT ) . '</strong><br>';
		echo esc_html( 'Mucharz 243, 34-106 Mucharz' ) . '<br>';
		echo esc_html( 'NIP: 9452194786 · Regon: 364457565' ) . '<br>';
		echo '<a href="' . esc_url( 'mailto:' . self::EMAIL ) . '">' . esc_html( self::EMAIL ) . '</a>';
		echo '</address>';
		echo '<p class="bwcc-about-links">';
		echo '<a class="bw-btn" href="' . esc_url( AdminShell::SITE_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Visit beziworld.eu', 'beziworld-cookie-consent' ) . '</a> ';
		echo '<a class="bw-btn" href="' . esc_url( AdminShell::PRODUCT_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Plugin page', 'beziworld-cookie-consent' ) . '</a>';
		echo '</p>';
		echo '</section>';

		echo '<section class="bw-card bwcc-about-card">';
		echo '<h2 class="bw-card__title">' . esc_html__( 'Support the development', 'beziworld-cookie-consent' ) . '</h2>';
		echo '<p>' . esc_html__( 'The plugin is free and stays free. If it saves you time, you can support its further development with a voluntary bank transfer. It is entirely optional and does not unlock any features.', 'beziworld-cookie-consent' ) . '</p>';
		echo '<dl class="bwcc-about-bank">';
		echo '<dt>' . esc_html__( 'Recipient', 'beziworld-cookie-consent' ) . '</dt><dd>' . esc_html( self::RECIPIENT ) . '</dd>';
		echo '<dt>' . esc_html__( 'Account number', 'beziworld-cookie-consent' ) . '</dt>';
		echo '<dd><code class="bwcc-about-account">' . esc_html( self::ACCOUNT ) . '</code> ';
		echo '<button type="button" class="bw-btn bw-btn--sm bwcc-about-copy" hidden data-copy="' . esc_attr( str_replace( ' ', '', self::ACCOUNT ) ) . '" data-done="' . esc_attr__( 'Copied', 'beziworld-cookie-consent' ) . '">' . esc_html__( 'Copy', 'beziworld-cookie-consent' ) . '</button></dd>';
		echo '<dt>' . esc_html__( 'IBAN / SWIFT (transfers from abroad)', 'beziworld-cookie-consent' ) . '</dt><dd><code>' . esc_html( self::IBAN ) . '</code> · <code>' . esc_html( self::SWIFT ) . '</code></dd>';
		echo '<dt>' . esc_html__( 'Transfer title', 'beziworld-cookie-consent' ) . '</dt><dd>' . esc_html( $transfer_title ) . '</dd>';
		echo '</dl>';
		echo '<p class="description">' . esc_html__( 'Thank you. Every contribution goes into maintenance, compatibility updates and new features.', 'beziworld-cookie-consent' ) . '</p>';
		echo '</section>';

		echo '</div>';
	}
}
