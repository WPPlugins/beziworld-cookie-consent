<?php
/**
 * Banner tab.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin\Tabs;

use Beziworld\CookieConsent\Admin\Fields;
use Beziworld\CookieConsent\Front\Frontend;
use Beziworld\CookieConsent\Front\Texts;
use Beziworld\CookieConsent\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * General behaviour, layout with a live preview, texts and the privacy
 * options for requests that need no cookies.
 */
class BannerTab extends Tab {

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		$sections = array(
			'general' => __( 'Behaviour', 'beziworld-cookie-consent' ),
			'layout'  => __( 'Layout and colours', 'beziworld-cookie-consent' ),
			'texts'   => __( 'Texts and links', 'beziworld-cookie-consent' ),
			'privacy' => __( 'Fonts, emoji, avatars', 'beziworld-cookie-consent' ),
		);
		$current  = $this->section( $sections );
		$leads    = array(
			'general' => __( 'Blocking keeps scripts, frames and pixels of known services waiting until consent. The page HTML is the same for every visitor, so caches keep working.', 'beziworld-cookie-consent' ),
			'layout'  => __( '"Accept all" and "Reject all" always have the same size and colour. The preview updates while you change the options.', 'beziworld-cookie-consent' ),
			'texts'   => __( 'Leave a field empty to use the translated default text written for the legal model of the visitor region. Custom texts can be translated in WPML or Polylang.', 'beziworld-cookie-consent' ),
			'privacy' => __( 'Some resources send the visitor IP address to third parties without any cookie. These options remove or hold back the most common ones.', 'beziworld-cookie-consent' ),
		);

		echo '<div class="bw-split">';
		$this->split_nav( 'banner', $sections, $current );
		echo '<div class="bw-split__content">';
		$this->card( (string) $sections[ $current ], (string) $leads[ $current ], __( 'Banner', 'beziworld-cookie-consent' ) );
		$keys = Fields::section_keys( $current );
		Fields::open_form( 'banner', $keys, $current );
		Fields::table( $keys );
		Fields::close_form();
		$this->end();
		if ( in_array( $current, array( 'layout', 'texts' ), true ) ) {
			$this->preview();
		}
		echo '</div></div>';
	}

	/**
	 * Live preview of the banner with the front-end styles.
	 */
	protected function preview(): void {
		$settings = $this->plugin->settings();
		$layout   = (string) $settings->get( 'layout', 'bar' );
		$position = 'bar' === $layout ? (string) $settings->get( 'bar_position', 'bottom' ) : (string) $settings->get( 'corner_position', 'right' );
		$this->card( __( 'Preview', 'beziworld-cookie-consent' ), __( 'Saved texts are shown in the language of your profile; visitors see their language.', 'beziworld-cookie-consent' ), __( 'Live', 'beziworld-cookie-consent' ), 'bwcc-preview-card' );
		echo '<div class="bwcc-preview" data-bwcc-preview data-colors="' . esc_attr( (string) $settings->get( 'colors' ) ) . '" data-close="' . ( $settings->get( 'close_button' ) ? '1' : '0' ) . '" data-reopen="' . ( $settings->get( 'show_reopen' ) ? '1' : '0' ) . '" data-reopen-position="' . esc_attr( (string) $settings->get( 'reopen_position', 'left' ) ) . '">';
		echo '<div class="bwcc-preview__page" aria-hidden="true"><span></span><span></span><span></span><span></span></div>';
		$markup = Templates::capture(
			'banner.php',
			array(
				'texts'           => Texts::all(),
				'categories'      => array(),
				'classes'         => implode( ' ', array( 'bwcc', 'bwcc--' . $layout, 'bwcc--pos-' . $position, 'bwcc--theme-' . $settings->get( 'theme', 'auto' ), 'bwcc--preview' ) ),
				// Always render the control so the live preview can toggle it.
				'close_button'    => true,
				'privacy_url'     => Frontend::page_url( (int) $settings->get( 'privacy_page', 0 ), true ),
				'declaration_url' => Frontend::page_url( (int) $settings->get( 'declaration_page', 0 ), false ),
			)
		);
		// The preview is static: the dialog is shown open and the hidden wrapper is revealed.
		$markup = str_replace( array( ' data-bwcc-root hidden', 'id="bwcc-banner" class="bwcc-banner"' ), array( ' data-bwcc-root', 'id="bwcc-banner" class="bwcc-banner" open' ), $markup );
		$markup = (string) preg_replace( '#<dialog id="bwcc-prefs".*?</dialog>#s', '', $markup );
		$markup = (string) preg_replace( '#<template id="bwcc-placeholder-tpl">.*?</template>#s', '', $markup );
		echo wp_kses( $markup, self::allowed_html() );
		$reopen = str_replace( ' data-bwcc-open hidden ', ' data-bwcc-open ', Templates::capture( 'reopen.php', array( 'position' => (string) $settings->get( 'reopen_position', 'left' ) ) ) );
		echo wp_kses( $reopen, self::allowed_html() );
		echo '</div>';
		echo '<p class="bwcc-contrast" data-bwcc-contrast aria-live="polite"></p>';
		$this->end();
	}

	/**
	 * Markup allowed in the preview.
	 *
	 * @return array<string, array<string, bool>>
	 */
	protected static function allowed_html(): array {
		$common = array(
			'class'                => true,
			'id'                   => true,
			'hidden'               => true,
			'data-bwcc-root'       => true,
			'data-bwcc-model-text' => true,
			'data-bwcc-gpc'        => true,
			'data-bwcc-action'     => true,
			'data-bwcc-open'       => true,
			'aria-labelledby'      => true,
			'aria-describedby'     => true,
			'aria-label'           => true,
			'aria-hidden'          => true,
			'aria-haspopup'        => true,
			'type'                 => true,
			'href'                 => true,
			'title'                => true,
			'open'                 => true,
		);
		$tags   = array();
		foreach ( array( 'div', 'dialog', 'h2', 'p', 'a', 'button', 'span', 'svg', 'path' ) as $tag ) {
			$tags[ $tag ] = $common;
		}
		$tags['svg']['viewbox']   = true;
		$tags['svg']['width']     = true;
		$tags['svg']['height']    = true;
		$tags['svg']['focusable'] = true;
		$tags['path']['d']        = true;
		$tags['path']['fill']     = true;
		return $tags;
	}
}
