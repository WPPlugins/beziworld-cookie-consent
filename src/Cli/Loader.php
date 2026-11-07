<?php
/**
 * WP-CLI registration.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Cli;

use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the "wp bwcc" command when WP-CLI runs.
 */
class Loader {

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
	 * Registers the command.
	 */
	public function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'bwcc', new Command( $this->plugin ) );
		}
	}
}
