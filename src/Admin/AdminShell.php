<?php
/**
 * Shared screen frame of the plugin admin pages.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Beziworld Admin UI frame around every plugin tab.
 *
 * The frame is the kit root (.bw-ui with the .bw-ui--wp modifier for markup
 * produced by WordPress), the header with the logo, version and theme toggle,
 * the tabs and the footer. WordPress places admin notices after the
 * .wp-header-end marker, so they appear below the tabs.
 */
class AdminShell {

	public const PLUGIN_NAME = 'Beziworld - Cookie Consent';
	public const THEME_KEY   = 'bwcc-theme';
	public const HANDLE      = 'bwcc-admin-ui';
	public const PRODUCT_URL = 'https://beziworld.eu/projekty/cookie-consent';
	public const SUPPORT_URL = 'https://beziworld.eu/#kontakt';
	public const SITE_URL    = 'https://beziworld.eu/';

	/**
	 * Enqueues the kit stylesheet, the theme script and the plugin admin assets.
	 */
	public static function enqueue(): void {
		wp_enqueue_style( self::HANDLE, BWCC_URL . 'assets/admin/beziworld-admin-ui.css', array(), BWCC_VERSION );
		wp_enqueue_script( self::HANDLE, BWCC_URL . 'assets/admin/beziworld-admin-ui.js', array(), BWCC_VERSION, true );
		wp_enqueue_style( 'bwcc-admin', BWCC_URL . 'assets/admin/admin.css', array( self::HANDLE ), BWCC_VERSION );
		wp_enqueue_script( 'bwcc-admin', BWCC_URL . 'assets/admin/admin.js', array( 'wp-api-fetch' ), BWCC_VERSION, true );
	}

	/**
	 * Prints the frame up to the start of the tab content.
	 *
	 * @param string                $current Current tab id.
	 * @param array<string, string> $tabs    Tab id => label.
	 * @param string                $title   Screen title, announced as the page heading.
	 */
	public static function open( string $current, array $tabs, string $title ): void {
		printf(
			'<div class="bw-ui bw-ui--wp bwcc-admin" data-bw-theme="dark" data-bw-theme-key="%s">',
			esc_attr( self::THEME_KEY )
		);

		// Applies the remembered theme before the first paint, so the screen does not flash.
		wp_print_inline_script_tag(
			sprintf(
				'(function(r){try{var t=window.localStorage.getItem(%s);if(t==="dark"||t==="light"||t==="auto"){r.setAttribute("data-bw-theme",t);}}catch(e){}}(document.currentScript.parentNode));',
				wp_json_encode( self::THEME_KEY )
			)
		);

		echo '<header class="bw-header">';
		echo '<div class="bw-header__brand">';
		self::print_logo();
		echo '<div>';
		echo '<p class="bw-header__title">' . esc_html__( 'Cookie Consent', 'beziworld-cookie-consent' ) . '</p>';
		echo '<div class="bw-header__meta"><span class="bw-badge bw-badge--info">v' . esc_html( BWCC_VERSION ) . '</span></div>';
		echo '</div>';
		echo '</div>';
		echo '<div class="bw-header__actions">';
		self::theme_toggle();
		echo '</div>';
		echo '</header>';

		echo '<nav class="bw-tabs" aria-label="' . esc_attr__( 'Cookie Consent sections', 'beziworld-cookie-consent' ) . '">';
		foreach ( $tabs as $id => $label ) {
			printf(
				'<a class="bw-tab" href="%s"%s>%s</a>',
				esc_url( AdminPage::url( $id ) ),
				$id === $current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		echo '<h1 class="bw-sr-only">' . esc_html( $title ) . '</h1>';
		echo '<hr class="wp-header-end">';
		echo '<div class="bw-body">';
	}

	/**
	 * Prints the end of the tab content, the footer and the end of the frame.
	 */
	public static function close(): void {
		echo '</div>';
		echo '<footer class="bw-footer">';
		echo '<span>' . esc_html( self::PLUGIN_NAME ) . '</span>';
		echo '<a href="' . esc_url( self::PRODUCT_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'beziworld-cookie-consent' ) . '</a>';
		echo '<a href="' . esc_url( self::SUPPORT_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'beziworld-cookie-consent' ) . '</a>';
		echo '<a href="' . esc_url( self::SITE_URL ) . '" target="_blank" rel="noopener noreferrer">beziworld.eu</a>';
		echo '</footer>';
		echo '</div>';
	}

	/**
	 * Prints the theme toggle.
	 */
	protected static function theme_toggle(): void {
		printf(
			'<button type="button" class="bw-btn bw-btn--sm bw-btn--tool bw-theme-toggle" data-label="%1$s" data-label-dark="%2$s" data-label-light="%3$s" data-label-auto="%4$s" aria-label="%5$s" title="%5$s">%6$s<span class="bw-btn__label">%5$s</span></button>',
			/* translators: %s: theme name (Dark, Light or Auto). */
			esc_attr__( 'Theme: %s', 'beziworld-cookie-consent' ),
			esc_attr__( 'Dark', 'beziworld-cookie-consent' ),
			esc_attr__( 'Light', 'beziworld-cookie-consent' ),
			esc_attr__( 'Auto', 'beziworld-cookie-consent' ),
			/* translators: %s: theme name (Dark, Light or Auto). */
			esc_attr( sprintf( __( 'Theme: %s', 'beziworld-cookie-consent' ), __( 'Dark', 'beziworld-cookie-consent' ) ) ),
			'<svg class="bw-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M12 3v18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
		);
	}

	/**
	 * Prints the Beziworld logo as static inline SVG; the word mark follows the text colour.
	 */
	protected static function print_logo(): void {
		echo '<svg class="bw-header__logo" viewBox="0 0 164 40" width="148" height="36" role="img" aria-label="Beziworld" focusable="false">'
			. '<defs>'
			. '<linearGradient id="bwccLogoA" gradientUnits="userSpaceOnUse" x1="15.49" y1="15.31" x2="25.69" y2="25.51"><stop offset="0" stop-color="#27CC7D"/><stop offset="1" stop-color="#14824D"/></linearGradient>'
			. '<linearGradient id="bwccLogoB" gradientUnits="userSpaceOnUse" x1="25.69" y1="24.49" x2="15.49" y2="34.69"><stop offset="0" stop-color="#14824D"/><stop offset="1" stop-color="#29D4CB"/></linearGradient>'
			. '<linearGradient id="bwccLogoC" gradientUnits="userSpaceOnUse" x1="16.51" y1="34.69" x2="6.31" y2="24.49"><stop offset="0" stop-color="#29D4CB"/><stop offset="0.34" stop-color="#32CAED"/><stop offset="0.7" stop-color="#0AACC6"/><stop offset="1" stop-color="#14CEA1"/></linearGradient>'
			. '<linearGradient id="bwccLogoD" gradientUnits="userSpaceOnUse" x1="6.31" y1="25.51" x2="16.51" y2="15.31"><stop offset="0" stop-color="#14CEA1"/><stop offset="0.5" stop-color="#29EEBA"/><stop offset="1" stop-color="#27CC7D"/></linearGradient>'
			. '</defs>'
			. '<path d="M15.49 15.31A9.7 9.7 0 0 1 25.69 25.51" fill="none" stroke="url(#bwccLogoA)" stroke-width="6.5"/>'
			. '<path d="M25.69 24.49A9.7 9.7 0 0 1 15.49 34.69" fill="none" stroke="url(#bwccLogoB)" stroke-width="6.5"/>'
			. '<path d="M16.51 34.69A9.7 9.7 0 0 1 6.31 24.49" fill="none" stroke="url(#bwccLogoC)" stroke-width="6.5"/>'
			. '<path d="M6.31 25.51A9.7 9.7 0 0 1 16.51 15.31" fill="none" stroke="url(#bwccLogoD)" stroke-width="6.5"/>'
			. '<circle cx="2.7" cy="22.5" r="1.4" fill="#0BAB80"/><circle cx="2.7" cy="19.2" r="1.1" fill="#14B98C"/>'
			. '<circle cx="3.8" cy="15.7" r="2.5" fill="#2AC396"/><circle cx="2.0" cy="11.4" r="0.75" fill="#1FA97A"/>'
			. '<circle cx="4.2" cy="7.8" r="2.15" fill="#1FA97A"/><circle cx="3.1" cy="4.6" r="1.8" fill="#55B997"/>'
			. '<circle cx="5.6" cy="2.4" r="0.7" fill="#69E4BB"/>'
			. '<text x="45" y="30" fill="currentColor" font-size="23" font-weight="700" textLength="112" lengthAdjust="spacingAndGlyphs" font-family="-apple-system, BlinkMacSystemFont, &quot;Segoe UI&quot;, Roboto, Arial, sans-serif">Beziworld</text>'
			. '</svg>';
	}
}
