<?php
/**
 * Cookie declaration.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Docs;

use Beziworld\CookieConsent\Front\Frontend;
use Beziworld\CookieConsent\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the cookie declaration from the services of the site.
 */
class Declaration {

	/**
	 * Declaration markup.
	 *
	 * @param array<string, mixed> $atts show_button (bool).
	 */
	public static function render( array $atts = array() ): string {
		$state    = bwcc()->get( 'scanner' )->state();
		$finished = (int) ( $state['finished'] ?? 0 );
		$args     = array(
			'categories'  => Frontend::grouped(),
			'updated'     => $finished > 0 ? wp_date( (string) get_option( 'date_format' ), $finished ) : '',
			'show_button' => ! isset( $atts['show_button'] ) || ! in_array( strtolower( (string) $atts['show_button'] ), array( '0', 'no', 'false' ), true ),
		);
		return Templates::capture( 'declaration.php', $args );
	}
}
