<?php
/**
 * Blocks.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Front;

use Beziworld\CookieConsent\Docs\Declaration;
use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Server-rendered blocks: cookie declaration, settings link and consent gate.
 */
class Blocks {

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
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Registers the blocks from block.json files.
	 */
	public function register_blocks(): void {
		wp_register_script(
			'bwcc-blocks-editor',
			BWCC_URL . 'assets/js/blocks-editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-block-editor', 'wp-components', 'wp-server-side-render' ),
			BWCC_VERSION,
			true
		);
		wp_set_script_translations( 'bwcc-blocks-editor', 'beziworld-cookie-consent', BWCC_DIR . 'languages' );
		$labels = array();
		foreach ( $this->plugin->get( 'categories' )->optional() as $id ) {
			$labels[] = array(
				'value' => $id,
				'label' => (string) $this->plugin->get( 'categories' )->get( $id )['label'],
			);
		}
		wp_add_inline_script( 'bwcc-blocks-editor', 'window.bwccBlockCategories=' . wp_json_encode( $labels ) . ';', 'before' );

		register_block_type(
			BWCC_DIR . 'blocks/declaration',
			array(
				'render_callback' => static function ( $attributes ) {
					return Declaration::render( array( 'show_button' => ! empty( $attributes['showButton'] ) ? 'yes' : 'no' ) );
				},
			)
		);
		register_block_type(
			BWCC_DIR . 'blocks/settings-link',
			array(
				'render_callback' => static function ( $attributes ) {
					$text = isset( $attributes['text'] ) && '' !== trim( (string) $attributes['text'] ) ? (string) $attributes['text'] : __( 'Cookie settings', 'beziworld-cookie-consent' );
					return '<p class="wp-block-beziworld-cookie-consent-settings-link"><a href="#bwcc-settings" class="bwcc-open-settings" data-bwcc-open>' . esc_html( $text ) . '</a></p>';
				},
			)
		);
		register_block_type(
			BWCC_DIR . 'blocks/consent-gate',
			array(
				'render_callback' => static function ( $attributes, $content ) {
					$category = isset( $attributes['category'] ) ? sanitize_key( (string) $attributes['category'] ) : 'marketing';
					return Shortcodes::render_gate(
						$category,
						(string) $content,
						sanitize_text_field( (string) ( $attributes['message'] ?? '' ) ),
						esc_url_raw( (string) ( $attributes['embedUrl'] ?? '' ) ),
						sanitize_text_field( (string) ( $attributes['embedTitle'] ?? '' ) )
					);
				},
			)
		);
	}
}
