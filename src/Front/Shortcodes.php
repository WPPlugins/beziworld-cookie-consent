<?php
/**
 * Shortcodes.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Front;

use Beziworld\CookieConsent\Docs\Declaration;
use Beziworld\CookieConsent\Plugin;
use Beziworld\CookieConsent\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * [bwcc_cookie_declaration], [bwcc_settings_link], [bwcc_privacy_choices] and [bwcc_block].
 */
class Shortcodes {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Creates the module.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_shortcode( 'bwcc_cookie_declaration', array( $this, 'declaration' ) );
		add_shortcode( 'bwcc_settings_link', array( $this, 'settings_link' ) );
		add_shortcode( 'bwcc_privacy_choices', array( $this, 'privacy_choices' ) );
		add_shortcode( 'bwcc_block', array( $this, 'gate' ) );
	}

	/**
	 * Cookie declaration.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function declaration( $atts ): string {
		$atts = shortcode_atts( array( 'show_button' => 'yes' ), (array) $atts, 'bwcc_cookie_declaration' );
		return Declaration::render( $atts );
	}

	/**
	 * Link or button that opens the cookie settings.
	 *
	 * @param array<string, string>|string $atts Attributes: text, class, type (link or button).
	 */
	public function settings_link( $atts ): string {
		$atts  = shortcode_atts(
			array(
				'text'  => __( 'Cookie settings', 'beziworld-cookie-consent' ),
				'class' => '',
				'type'  => 'link',
			),
			(array) $atts,
			'bwcc_settings_link'
		);
		$class = trim( 'bwcc-open-settings ' . implode( ' ', array_map( 'sanitize_html_class', explode( ' ', (string) $atts['class'] ) ) ) );
		if ( 'button' === $atts['type'] ) {
			return '<button type="button" class="' . esc_attr( $class . ' bwcc-btn bwcc-btn--secondary' ) . '" data-bwcc-open>' . esc_html( (string) $atts['text'] ) . '</button>';
		}
		return '<a href="#bwcc-settings" class="' . esc_attr( $class ) . '" data-bwcc-open>' . esc_html( (string) $atts['text'] ) . '</a>';
	}

	/**
	 * "Your Privacy Choices" link, visible only in US opt-out regions.
	 *
	 * @param array<string, string>|string $atts Attributes: text.
	 */
	public function privacy_choices( $atts ): string {
		$atts = shortcode_atts( array( 'text' => __( 'Your Privacy Choices', 'beziworld-cookie-consent' ) ), (array) $atts, 'bwcc_privacy_choices' );
		return Templates::capture(
			'privacy-choices.php',
			array(
				'label' => (string) $atts['text'],
				'class' => 'bwcc-choices--inline',
			)
		);
	}

	/**
	 * Content held back until a category is accepted.
	 *
	 * The enclosed content is limited to the HTML allowed in posts
	 * (wp_kses_post(), so no scripts, iframes or event handlers). Videos and
	 * maps are given as a plain URL in the embed attribute; the plugin builds
	 * the iframe itself (see Embeds).
	 *
	 * @param array<string, string>|string $atts    Attributes: category, message, embed, title.
	 * @param string|null                  $content Enclosed content.
	 */
	public function gate( $atts, $content = null ): string {
		$atts = shortcode_atts(
			array(
				'category' => 'marketing',
				'message'  => '',
				'embed'    => '',
				'title'    => '',
			),
			(array) $atts,
			'bwcc_block'
		);
		return self::render_gate(
			sanitize_key( (string) $atts['category'] ),
			do_shortcode( (string) $content ),
			sanitize_text_field( (string) $atts['message'] ),
			esc_url_raw( (string) $atts['embed'] ),
			sanitize_text_field( (string) $atts['title'] )
		);
	}

	/**
	 * Gate markup shared by the shortcode and the block.
	 *
	 * Every path returns filtered output: the content passes wp_kses_post()
	 * and the embed is rebuilt from its URL. An unknown category falls back to
	 * marketing, so a mistyped category never shows the content before
	 * consent; content of the necessary category is shown at once.
	 *
	 * @param string $category    Category id.
	 * @param string $content     Content markup.
	 * @param string $message     Custom message.
	 * @param string $embed_url   URL of a YouTube or Vimeo video or a Google Maps embed.
	 * @param string $embed_title Accessible title of the embed.
	 */
	public static function render_gate( string $category, string $content, string $message = '', string $embed_url = '', string $embed_title = '' ): string {
		$categories = bwcc()->get( 'categories' );
		$content    = self::safe_content( $content );
		$embed      = '' !== $embed_url ? Embeds::parse( $embed_url ) : null;

		if ( 'necessary' === $category ) {
			$markup = null !== $embed ? Embeds::iframe( $embed, $embed_title ) : '';
			return '<div class="bwcc-gate bwcc-gate--open">' . wp_kses( $markup, Embeds::allowed_html() ) . $content . '</div>';
		}
		if ( ! $categories->has( $category ) ) {
			$optional = $categories->optional();
			$category = in_array( 'marketing', $optional, true ) ? 'marketing' : (string) ( end( $optional ) ? end( $optional ) : '' );
			if ( '' === $category ) {
				return '<div class="bwcc-gate bwcc-gate--open">' . $content . '</div>';
			}
		}
		$label = (string) $categories->get( $category )['label'];
		if ( '' === trim( $message ) ) {
			/* translators: %s: consent category. */
			$message = sprintf( __( 'This content is shown after you accept the "%s" cookies.', 'beziworld-cookie-consent' ), $label );
		}
		return Templates::capture(
			'gate.php',
			array(
				'category'       => $category,
				'category_label' => $label,
				'content'        => $content,
				'embed'          => $embed,
				'embed_title'    => $embed_title,
				'message'        => $message,
			)
		);
	}

	/**
	 * Gated content limited to the HTML allowed in posts.
	 *
	 * Script and style elements are removed together with their text, then
	 * wp_kses_post() strips every other element or attribute that could run
	 * code (iframes, objects, forms, event handlers, javascript: URLs).
	 *
	 * @param string $content Content markup.
	 */
	public static function safe_content( string $content ): string {
		$content = (string) preg_replace( '#<(script|style|noscript|template)\b[^>]*>.*?</\1\s*>#is', '', $content );
		return wp_kses_post( $content );
	}
}
