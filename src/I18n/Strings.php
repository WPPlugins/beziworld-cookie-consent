<?php
/**
 * WPML and Polylang string translation.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\I18n;

use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the custom banner texts for translation in WPML String
 * Translation and Polylang, and returns the translation for the current
 * language. Default texts are translated through the plugin's language files.
 */
class Strings {

	public const CONTEXT = 'Beziworld - Cookie Consent';
	public const KEYS    = array( 'text_title', 'text_message', 'text_optout_message', 'text_notice_message', 'text_accept', 'text_reject', 'text_settings', 'text_save' );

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
		add_action( 'admin_init', array( $this, 'register_strings' ) );
		add_action( 'bwcc/settings/updated', array( $this, 'register_strings' ) );
	}

	/**
	 * Registers every non-empty custom text.
	 */
	public function register_strings(): void {
		foreach ( self::KEYS as $key ) {
			$value = trim( (string) $this->plugin->settings()->get( $key, '' ) );
			if ( '' === $value ) {
				continue;
			}
			if ( function_exists( 'pll_register_string' ) ) {
				pll_register_string( $key, $value, self::CONTEXT, false !== strpos( $value, "\n" ) || strlen( $value ) > 80 );
			}
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public action.
			do_action( 'wpml_register_single_string', self::CONTEXT, $key, $value );
		}
	}

	/**
	 * Translation of a custom text for the current language.
	 *
	 * @param string $key   Setting key.
	 * @param string $value Original text.
	 */
	public static function translate( string $key, string $value ): string {
		if ( function_exists( 'pll__' ) ) {
			return (string) pll__( $value );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public filter.
		return (string) apply_filters( 'wpml_translate_single_string', $value, self::CONTEXT, $key );
	}
}
