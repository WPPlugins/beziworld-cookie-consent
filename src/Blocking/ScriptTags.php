<?php
/**
 * Blocking of registered WordPress scripts.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Blocking;

use Beziworld\CookieConsent\Front\Frontend;
use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Marks scripts enqueued through WordPress (and their inline "before" and
 * "after" parts) with the category of their service, by handle or URL.
 *
 * This works also when the output buffer is switched off or bypassed by
 * another plugin; with the buffer on, the rewriter leaves the marked tags
 * as they are, because both produce the same markup.
 */
class ScriptTags {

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
		add_filter( 'script_loader_tag', array( $this, 'filter_tag' ), 20, 3 );
	}

	/**
	 * Holds back the script of a blocked handle.
	 *
	 * @param string $tag    Script tags of the handle.
	 * @param string $handle Handle.
	 * @param string $src    Script URL.
	 * @return string
	 */
	public function filter_tag( $tag, $handle, $src = '' ) {
		if ( ! is_string( $tag ) || ! is_string( $handle ) || 'bwcc' === $handle || ! Frontend::active() || ! $this->plugin->settings()->get( 'blocking' ) ) {
			return $tag;
		}
		$rules = $this->plugin->get( 'rules' );
		$rule  = $rules->for_handle( $handle );
		if ( null === $rule && is_string( $src ) && '' !== $src ) {
			$rule = $rules->for_url( $src );
		}

		/**
		 * Filters the blocking decision for a registered script handle.
		 *
		 * @param array<string, mixed>|null $rule   Rule, or null when the script is not blocked.
		 * @param string                    $handle Handle.
		 * @param string                    $src    Script URL.
		 */
		$rule = apply_filters( 'bwcc/blocking/handle', $rule, $handle, $src );
		if ( ! is_array( $rule ) || empty( $rule['c'] ) || 'necessary' === $rule['c'] ) {
			return $tag;
		}
		$marker = ' data-bwcc-category="' . esc_attr( (string) $rule['c'] ) . '" data-bwcc-service="' . esc_attr( (string) $rule['id'] ) . '"';
		$quoted = preg_quote( $handle, '/' );
		$tag    = (string) preg_replace( '/<script(?=[^>]*\bid=["\']' . $quoted . '-js(?:-before|-after)?["\'])(?![^>]*data-bwcc-category)/i', '<script' . $marker, $tag );
		return $this->plugin->get( 'rewriter' )->rewrite( $tag );
	}
}
