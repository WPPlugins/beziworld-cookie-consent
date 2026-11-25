<?php
/**
 * Plugin Name:       Beziworld - Cookie Consent
 * Plugin URI:        https://beziworld.eu/projekty/cookie-consent
 * Description:       Fully local cookie consent: built-in scanner, script blocking before consent, Google Consent Mode v2, GTM, WP Consent API, regional legal presets (GDPR, UK, CCPA and more), GPC and a consent log. No external services.
 * Version:           1.0.6
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Beziworld
 * Author URI:        https://beziworld.eu/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       beziworld-cookie-consent
 * Domain Path:       /languages
 *
 * @package Beziworld\CookieConsent
 */

defined( 'ABSPATH' ) || exit;

define( 'BWCC_VERSION', '1.0.6' );
define( 'BWCC_FILE', __FILE__ );
define( 'BWCC_DIR', plugin_dir_path( __FILE__ ) );
define( 'BWCC_URL', plugin_dir_url( __FILE__ ) );
define( 'BWCC_BASENAME', plugin_basename( __FILE__ ) );

require_once BWCC_DIR . 'src/Support/Autoloader.php';
\Beziworld\CookieConsent\Support\Autoloader::register( 'Beziworld\\CookieConsent\\', BWCC_DIR . 'src/' );
require_once BWCC_DIR . 'src/functions.php';

register_activation_hook( __FILE__, array( \Beziworld\CookieConsent\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Beziworld\CookieConsent\Install\Installer::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Beziworld\CookieConsent\Plugin::class, 'boot' ), 5 );
