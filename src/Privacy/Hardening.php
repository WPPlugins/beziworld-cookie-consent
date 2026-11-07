<?php
/**
 * Removal of third-party requests that need no cookies.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Privacy;

use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Stops requests that send the visitor IP address to third parties without
 * any cookie: WordPress emoji images from s.w.org, Gravatar images and
 * Google Fonts stylesheets.
 */
class Hardening {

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
		$settings = $this->plugin->settings();
		if ( $settings->get( 'disable_emoji' ) ) {
			add_action( 'init', array( $this, 'disable_emoji' ) );
		}
		if ( 'local' === $settings->get( 'gravatar' ) ) {
			add_filter( 'pre_get_avatar_data', array( $this, 'local_avatar' ), 10, 2 );
		}
		$fonts = $this->plugin->get( 'fonts' );
		add_action( LocalFonts::HOOK, array( $fonts, 'process_queue' ) );
		if ( $settings->get( 'local_fonts' ) ) {
			add_filter( 'style_loader_src', array( $fonts, 'filter_style_src' ), 20, 2 );
			add_action( 'bwcc/scan/finished', array( $fonts, 'queue_scanned' ) );
		}
	}

	/**
	 * Removes the emoji detection script and styles.
	 */
	public function disable_emoji(): void {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'emoji_svg_url', '__return_false' );
		add_filter(
			'wp_resource_hints',
			static function ( $urls, $relation ) {
				if ( 'dns-prefetch' !== $relation || ! is_array( $urls ) ) {
					return $urls;
				}
				return array_values(
					array_filter(
						$urls,
						static function ( $url ) {
							return ! is_string( $url ) || false === strpos( $url, 's.w.org' ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Removes the hint to this host.
						}
					)
				);
			},
			10,
			2
		);
	}

	/**
	 * Serves a local avatar instead of Gravatar.
	 *
	 * @param array<string, mixed> $args        Avatar arguments.
	 * @param mixed                $id_or_email User, comment or e-mail.
	 * @return array<string, mixed>
	 */
	public function local_avatar( $args, $id_or_email ) {
		unset( $id_or_email );
		$args                 = is_array( $args ) ? $args : array();
		$args['url']          = BWCC_URL . 'assets/img/avatar.svg';
		$args['found_avatar'] = true;
		return $args;
	}
}
