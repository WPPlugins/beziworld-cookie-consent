<?php
/**
 * Banner texts.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Front;

use Beziworld\CookieConsent\I18n\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * Texts of the banner and the preference centre.
 *
 * Empty settings use the translated defaults written for each legal model;
 * custom texts are passed through WPML or Polylang string translation.
 */
class Texts {

	/**
	 * Default texts by key.
	 *
	 * @return array<string, string>
	 */
	public static function defaults(): array {
		return array(
			'title'          => __( 'We value your privacy', 'beziworld-cookie-consent' ),
			'message'        => __( 'We use cookies and similar technologies. Necessary ones keep the site working. With your consent we also use them to remember preferences, to measure traffic and for marketing, also by our partners. You can accept all, reject all or choose in the settings, and change your decision at any time with the "Cookie settings" button.', 'beziworld-cookie-consent' ),
			'optout_message' => __( 'We and our partners use cookies, also for targeted advertising, which may count as "selling" or "sharing" personal information under US state laws. You can opt out at any time.', 'beziworld-cookie-consent' ),
			'notice_message' => __( 'This site uses cookies to work properly and to understand how it is used. You can find the details and change your settings at any time.', 'beziworld-cookie-consent' ),
			'accept'         => __( 'Accept all', 'beziworld-cookie-consent' ),
			'reject'         => __( 'Reject all', 'beziworld-cookie-consent' ),
			'settings'       => __( 'Settings', 'beziworld-cookie-consent' ),
			'save'           => __( 'Save choices', 'beziworld-cookie-consent' ),
			'optout'         => __( 'Do Not Sell or Share My Personal Information', 'beziworld-cookie-consent' ),
			'ok'             => __( 'OK', 'beziworld-cookie-consent' ),
		);
	}

	/**
	 * Effective texts.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		$settings = bwcc()->settings();
		$texts    = self::defaults();
		$map      = array(
			'title'          => 'text_title',
			'message'        => 'text_message',
			'optout_message' => 'text_optout_message',
			'notice_message' => 'text_notice_message',
			'accept'         => 'text_accept',
			'reject'         => 'text_reject',
			'settings'       => 'text_settings',
			'save'           => 'text_save',
		);
		foreach ( $map as $key => $setting ) {
			$custom = trim( (string) $settings->get( $setting, '' ) );
			if ( '' !== $custom ) {
				$texts[ $key ] = Strings::translate( $setting, $custom );
			}
		}

		/**
		 * Filters the texts of the banner and the preference centre.
		 *
		 * @param array<string, string> $texts Texts by key.
		 */
		return (array) apply_filters( 'bwcc/texts', $texts );
	}
}
