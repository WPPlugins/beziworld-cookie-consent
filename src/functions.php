<?php
/**
 * Public helper functions.
 *
 * @package Beziworld\CookieConsent
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'bwcc' ) ) {
	/**
	 * The plugin instance.
	 *
	 * @return \Beziworld\CookieConsent\Plugin
	 */
	function bwcc() {
		return \Beziworld\CookieConsent\Plugin::instance();
	}
}

if ( ! function_exists( 'bwcc_get_consent' ) ) {
	/**
	 * Consent stored in the signed consent cookie of the current request.
	 *
	 * Only cookies signed by this site are trusted. On sites with full page
	 * caching the server does not run for every visitor, so decisions made in
	 * PHP from this value are not reliable there; use the JavaScript API
	 * (window.bwcc.getConsent(), the bwcc:consent event) instead.
	 *
	 * @return array<string, mixed>|null Decoded consent or null when there is none or the signature is invalid.
	 */
	function bwcc_get_consent() {
		return bwcc()->get( 'consent_cookie' )->current();
	}
}

if ( ! function_exists( 'bwcc_has_consent' ) ) {
	/**
	 * Whether the visitor of the current request accepted a category.
	 *
	 * The "necessary" category is always accepted. See bwcc_get_consent() for
	 * the limits of server-side checks on cached pages.
	 *
	 * @param string $category Category id: necessary, preferences, statistics or marketing.
	 * @return bool
	 */
	function bwcc_has_consent( $category ) {
		$category = sanitize_key( (string) $category );
		if ( 'necessary' === $category ) {
			return true;
		}
		$consent = bwcc_get_consent();
		$allowed = is_array( $consent ) && in_array( $category, (array) ( $consent['cats'] ?? array() ), true );

		/**
		 * Filters the server-side consent check.
		 *
		 * @param bool                      $allowed  Whether the category is accepted.
		 * @param string                    $category Category id.
		 * @param array<string, mixed>|null $consent  Decoded consent cookie.
		 */
		return (bool) apply_filters( 'bwcc/has_consent', $allowed, $category, $consent );
	}
}

if ( ! function_exists( 'bwcc_is_pro' ) ) {
	/**
	 * Whether the Pro add-on is active.
	 *
	 * @return bool
	 */
	function bwcc_is_pro() {
		return \Beziworld\CookieConsent\Plugin::is_pro();
	}
}
