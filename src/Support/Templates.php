<?php
/**
 * Overridable front-end and e-mail templates.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Loads templates the same way WooCommerce does.
 *
 * A theme overrides a template by copying it from
 * wp-content/plugins/beziworld-cookie-consent/templates/ to
 * wp-content/themes/your-theme/beziworld-cookie-consent/ and
 * editing the copy. Child themes take precedence over parent themes.
 */
class Templates {

	/**
	 * Theme directory that may contain template overrides.
	 */
	public static function theme_dir(): string {
		/**
		 * Filters the directory inside the theme that holds template overrides.
		 *
		 * @param string $path Directory name inside the theme, with a trailing slash.
		 */
		return trailingslashit( (string) apply_filters( 'bwcc/template_path', 'beziworld-cookie-consent/' ) );
	}

	/**
	 * Absolute path of a template, theme copy first.
	 *
	 * @param string $name Template path relative to the templates directory.
	 */
	public static function locate( string $name ): string {
		$name  = ltrim( str_replace( array( '..', '\\' ), array( '', '/' ), $name ), '/' );
		$found = locate_template( array( self::theme_dir() . $name ) );
		if ( '' === $found ) {
			$found = BWCC_DIR . 'templates/' . $name;
		}

		/**
		 * Filters the template file used for rendering.
		 *
		 * @param string $found Absolute path of the template file.
		 * @param string $name  Template name relative to the templates directory.
		 */
		return (string) apply_filters( 'bwcc/locate_template', $found, $name );
	}

	/**
	 * Renders a template with variables.
	 *
	 * @param string               $name Template name.
	 * @param array<string, mixed> $args Variables available in the template as $args.
	 */
	public static function render( string $name, array $args = array() ): void {
		/**
		 * Filters the variables passed to a template.
		 *
		 * @param array<string, mixed> $args Template variables.
		 * @param string               $name Template name.
		 */
		$args = (array) apply_filters( 'bwcc/template_args', $args, $name );
		$file = self::locate( $name );
		if ( ! is_readable( $file ) ) {
			return;
		}

		/**
		 * Fires before a plugin template is rendered.
		 *
		 * @param string               $name Template name.
		 * @param array<string, mixed> $args Template variables.
		 */
		do_action( 'bwcc/before_template', $name, $args );
		( static function ( string $bwcc_template_file, array $args ): void {
			include $bwcc_template_file;
		} )( $file, $args );

		/**
		 * Fires after a plugin template is rendered.
		 *
		 * @param string               $name Template name.
		 * @param array<string, mixed> $args Template variables.
		 */
		do_action( 'bwcc/after_template', $name, $args );
	}

	/**
	 * Renders a template into a string.
	 *
	 * @param string               $name Template name.
	 * @param array<string, mixed> $args Template variables.
	 */
	public static function capture( string $name, array $args = array() ): string {
		ob_start();
		self::render( $name, $args );
		return (string) ob_get_clean();
	}
}
