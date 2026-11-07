<?php
/**
 * Detection of other consent plugins.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Finds active plugins that also show a cookie banner or block scripts.
 * Two consent tools on one site show two banners and can block each other.
 */
class Conflicts {

	/**
	 * Known consent plugins: plugin file => name.
	 *
	 * @return array<string, string>
	 */
	public static function known(): array {
		$known = array(
			'cookiebot/cookiebot.php'                                  => 'Cookiebot',
			'complianz-gdpr/complianz-gpdr.php'                        => 'Complianz',
			'complianz-gdpr-premium/complianz-gpdr-premium.php'        => 'Complianz Premium',
			'cookie-law-info/cookie-law-info.php'                      => 'CookieYes',
			'cookie-notice/cookie-notice.php'                          => 'Cookie Notice & Compliance (Hu-manity)',
			'gdpr-cookie-compliance/moove-gdpr.php'                    => 'GDPR Cookie Compliance (Moove)',
			'real-cookie-banner/index.php'                             => 'Real Cookie Banner',
			'real-cookie-banner-pro/index.php'                         => 'Real Cookie Banner Pro',
			'borlabs-cookie/borlabs-cookie.php'                        => 'Borlabs Cookie',
			'iubenda-cookie-law-solution/iubenda_cookie_solution.php'  => 'iubenda',
			'uk-cookie-consent/uk-cookie-consent.php'                  => 'Termly',
			'usercentrics-cmp/usercentrics.php'                        => 'Usercentrics',
			'cookie-script-com/cookie-script.php'                      => 'Cookie-Script',
			'osano-cookie-consent/osano.php'                           => 'Osano',
			'pressidium-cookie-consent/pressidium-cookie-consent.php'  => 'Pressidium Cookie Consent',
			'cookieadmin/cookieadmin.php'                              => 'CookieAdmin',
			'beautiful-and-responsive-cookie-consent/nsc_bar-cookie-consent.php' => 'Beautiful Cookie Consent Banner',
			'gdpr-framework/gdpr-framework.php'                        => 'The GDPR Framework',
			'consent-magic-pro/consent-magic-pro.php'                  => 'ConsentMagic',
			'wp-gdpr-compliance/wp-gdpr-compliance.php'                => 'Cookie Information',
		);

		/**
		 * Filters the list of consent plugins treated as conflicting.
		 *
		 * @param array<string, string> $known Plugin file => name.
		 */
		return (array) apply_filters( 'bwcc/conflicts/known', $known );
	}

	/**
	 * Active conflicting plugins.
	 *
	 * @return array<string, string> Plugin file => name.
	 */
	public static function active(): array {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$found = array();
		foreach ( self::known() as $file => $name ) {
			if ( in_array( $file, $active, true ) ) {
				$found[ $file ] = $name;
			}
		}
		return $found;
	}
}
