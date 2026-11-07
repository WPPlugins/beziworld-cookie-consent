<?php
/**
 * Placeholders for blocked embeds.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Blocking;

use Beziworld\CookieConsent\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the placeholder shown instead of a blocked iframe.
 */
class Placeholders {

	/**
	 * Tags and attributes allowed in the held iframe of a placeholder.
	 *
	 * The held markup is the iframe of the page itself; it is still filtered
	 * on output so that only an iframe element with presentational, loading
	 * and data attributes can reach the inert template, never a script or an
	 * event handler.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		$attributes = array();
		foreach ( array( 'src', 'width', 'height', 'title', 'name', 'id', 'class', 'style', 'loading', 'allow', 'allowfullscreen', 'allowtransparency', 'frameborder', 'scrolling', 'referrerpolicy', 'sandbox', 'marginwidth', 'marginheight', 'aria-label', 'aria-hidden', 'tabindex', 'data-*' ) as $attribute ) {
			$attributes[ $attribute ] = true;
		}
		return array( 'iframe' => $attributes );
	}

	/**
	 * Placeholder markup for a blocked iframe.
	 *
	 * @param array<string, mixed>       $rule       Matching rule.
	 * @param array<string, string|null> $attributes Iframe attributes.
	 * @param string                     $src        Iframe URL.
	 * @param string                     $held       Original iframe markup, marked as held.
	 */
	public static function render( array $rule, array $attributes, string $src, string $held ): string {
		$width  = (int) ( $attributes['width'] ?? 0 );
		$height = (int) ( $attributes['height'] ?? 0 );
		$embed  = (string) ( $rule['e'] ?? '' );
		$embed  = '' !== $embed ? $embed : 'generic';
		$cats   = explode( ' ', (string) $rule['c'] );
		$labels = bwcc()->get( 'categories' )->labels();

		$args = array(
			'service'        => (string) $rule['id'],
			'service_name'   => (string) ( $rule['n'] ?? ( 'unknown' === $rule['id'] ? __( 'External content', 'beziworld-cookie-consent' ) : $rule['id'] ) ),
			'category'       => (string) $rule['c'],
			'category_label' => (string) ( $labels[ $cats[0] ] ?? $cats[0] ),
			'embed'          => sanitize_key( $embed ),
			'src'            => $src,
			'host'           => (string) wp_parse_url( 0 === strpos( $src, '//' ) ? 'https:' . $src : $src, PHP_URL_HOST ),
			'thumbnail'      => bwcc()->get( 'settings' )->get( 'download_thumbnails' ) ? bwcc()->get( 'thumbnails' )->url_for( $src ) : '',
			'width'          => $width,
			'height'         => $height,
			'title'          => (string) ( $attributes['title'] ?? '' ),
			'held'           => $held,
		);

		/**
		 * Filters the variables of an iframe placeholder.
		 *
		 * @param array<string, mixed> $args Template variables.
		 * @param array<string, mixed> $rule Matching rule.
		 */
		$args = (array) apply_filters( 'bwcc/placeholder/args', $args, $rule );
		return Templates::capture( 'placeholder.php', $args );
	}
}
