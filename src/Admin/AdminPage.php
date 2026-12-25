<?php
/**
 * Plugin admin screen and its tabs.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin;

use Beziworld\CookieConsent\Admin\Tabs\BannerTab;
use Beziworld\CookieConsent\Admin\Tabs\ConsentsTab;
use Beziworld\CookieConsent\Admin\Tabs\DashboardTab;
use Beziworld\CookieConsent\Admin\Tabs\IntegrationsTab;
use Beziworld\CookieConsent\Admin\Tabs\RegionsTab;
use Beziworld\CookieConsent\Admin\Tabs\ScannerTab;
use Beziworld\CookieConsent\Admin\Tabs\ServicesTab;
use Beziworld\CookieConsent\Admin\Tabs\StatisticsTab;
use Beziworld\CookieConsent\Admin\Tabs\ToolsTab;
use Beziworld\CookieConsent\Integrations\Conflicts;
use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * One "Cookie Consent" entry under Settings; every screen is a tab of it.
 *
 * Tabs come from the bwcc/admin/tabs filter, so an add-on adds a tab with a
 * label and a render callback.
 */
class AdminPage {

	public const SLUG = 'bwcc';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Hook suffix of the screen.
	 *
	 * @var string
	 */
	protected $hook = '';

	/**
	 * Creates the module.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks into wp-admin.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_' . Fields::ACTION, array( Fields::class, 'save' ) );
		add_action( 'admin_post_bwcc_action', array( new Actions( $this->plugin ), 'handle' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_filter( 'plugin_action_links_' . BWCC_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
	}

	/**
	 * URL of a tab.
	 *
	 * @param string               $tab  Tab id.
	 * @param array<string, mixed> $args Extra query arguments.
	 */
	public static function url( string $tab = 'dashboard', array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'options-general.php' )
		);
	}

	/**
	 * Registers the menu entry.
	 */
	public function menu(): void {
		$count = (int) get_option( 'bwcc_attention', 0 );
		$label = __( 'Cookie Consent', 'beziworld-cookie-consent' );
		if ( $count > 0 ) {
			$label .= ' <span class="awaiting-mod">' . (int) $count . '</span>';
		}
		$this->hook = (string) add_options_page(
			__( 'Cookie Consent', 'beziworld-cookie-consent' ),
			$label,
			Plugin::capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Tabs of the screen.
	 *
	 * @return array<string, array{label: string, callback: callable}>
	 */
	public function tabs(): array {
		$p    = $this->plugin;
		$tabs = array(
			'dashboard'    => array(
				'label'    => __( 'Dashboard', 'beziworld-cookie-consent' ),
				'callback' => array( new DashboardTab( $p ), 'render' ),
			),
			'scanner'      => array(
				'label'    => __( 'Scanner', 'beziworld-cookie-consent' ),
				'callback' => array( new ScannerTab( $p ), 'render' ),
			),
			'services'     => array(
				'label'    => __( 'Services and cookies', 'beziworld-cookie-consent' ),
				'callback' => array( new ServicesTab( $p ), 'render' ),
			),
			'banner'       => array(
				'label'    => __( 'Banner', 'beziworld-cookie-consent' ),
				'callback' => array( new BannerTab( $p ), 'render' ),
			),
			'regions'      => array(
				'label'    => __( 'Regions', 'beziworld-cookie-consent' ),
				'callback' => array( new RegionsTab( $p ), 'render' ),
			),
			'integrations' => array(
				'label'    => __( 'Integrations', 'beziworld-cookie-consent' ),
				'callback' => array( new IntegrationsTab( $p ), 'render' ),
			),
			'consents'     => array(
				'label'    => __( 'Consent log', 'beziworld-cookie-consent' ),
				'callback' => array( new ConsentsTab( $p ), 'render' ),
			),
			'statistics'   => array(
				'label'    => __( 'Statistics', 'beziworld-cookie-consent' ),
				'callback' => array( new StatisticsTab( $p ), 'render' ),
			),
			'tools'        => array(
				'label'    => __( 'Tools', 'beziworld-cookie-consent' ),
				'callback' => array( new ToolsTab( $p ), 'render' ),
			),
			'about'        => array(
				'label'    => __( 'About the author', 'beziworld-cookie-consent' ),
				'callback' => array( new AboutTab(), 'render' ),
			),
		);

		/**
		 * Filters the tabs of the plugin screen.
		 *
		 * @param array<string, array{label: string, callback: callable}> $tabs Tab id => label and render callback.
		 */
		$tabs = (array) apply_filters( 'bwcc/admin/tabs', $tabs );
		return array_filter(
			$tabs,
			static function ( $tab ) {
				return is_array( $tab ) && isset( $tab['label'], $tab['callback'] ) && is_callable( $tab['callback'] );
			}
		);
	}

	/**
	 * Current tab id.
	 *
	 * @param array<string, mixed> $tabs Tabs.
	 */
	public function current_tab( array $tabs ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab selection only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		return isset( $tabs[ $tab ] ) ? $tab : (string) array_key_first( $tabs );
	}

	/**
	 * Renders the screen.
	 */
	public function render(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'beziworld-cookie-consent' ) );
		}
		$tabs    = $this->tabs();
		$current = $this->current_tab( $tabs );
		$labels  = array_map(
			static function ( $tab ) {
				return (string) $tab['label'];
			},
			$tabs
		);

		AdminShell::open( $current, $labels, (string) $tabs[ $current ]['label'] );
		$this->flash();
		if ( $this->plugin->settings()->is_shared() ) {
			printf(
				'<div class="bw-notice bw-notice--info" role="status"><div class="bw-notice__body">%1$s <a href="%2$s">%3$s</a></div></div>',
				esc_html__( 'This site uses the Cookie Consent settings of the main network site.', 'beziworld-cookie-consent' ),
				esc_url( get_admin_url( get_main_site_id(), 'options-general.php?page=' . self::SLUG ) ),
				esc_html__( 'Open the main site settings', 'beziworld-cookie-consent' )
			);
		}
		call_user_func( $tabs[ $current ]['callback'] );
		AdminShell::close();
	}

	/**
	 * Loads the assets on the plugin screen.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function enqueue( $hook ): void {
		if ( '' === $this->hook || $hook !== $this->hook ) {
			return;
		}
		AdminShell::enqueue();
		wp_enqueue_style( 'bwcc-front-preview', BWCC_URL . 'assets/css/consent.css', array(), BWCC_VERSION );
		wp_add_inline_script(
			'bwcc-admin',
			'window.bwccAdmin=' . wp_json_encode(
				array(
					'root'  => esc_url_raw( rest_url( 'bwcc/v1/' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
					'i18n'  => array(
						/* translators: 1: pages done, 2: pages in total. */
						'scanning'  => __( 'Scanning: %1$d of %2$d pages', 'beziworld-cookie-consent' ),
						'done'      => __( 'Scan complete. Reloading the results...', 'beziworld-cookie-consent' ),
						'failed'    => __( 'The request failed. Check the connection and try again.', 'beziworld-cookie-consent' ),
						'saved'     => __( 'Saved', 'beziworld-cookie-consent' ),
						'running'   => __( 'Running the check...', 'beziworld-cookie-consent' ),
						'copied'    => __( 'Copied', 'beziworld-cookie-consent' ),
						'on'        => __( 'On', 'beziworld-cookie-consent' ),
						'off'       => __( 'Off', 'beziworld-cookie-consent' ),
						/* translators: %s: contrast ratio, for example 4.52. */
						'contrast'  => __( 'Contrast of the button text: %s:1', 'beziworld-cookie-consent' ),
						'lowContrast' => __( 'Too low for WCAG AA (4.5:1). Pick a darker or lighter colour.', 'beziworld-cookie-consent' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Prints the result notice of a form handled on admin-post.php.
	 */
	protected function flash(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag set on redirect after a nonce-checked action.
		$status = isset( $_GET['bwcc_notice'] ) ? sanitize_key( wp_unslash( $_GET['bwcc_notice'] ) ) : '';
		$texts  = array(
			'saved'      => array( 'success', __( 'Settings saved. Clear the page cache if the site uses one.', 'beziworld-cookie-consent' ) ),
			'savefail'   => array( 'error', __( 'The settings could not be saved. Please try again or check the database connection.', 'beziworld-cookie-consent' ) ),
			'imported'   => array( 'success', __( 'The configuration was imported.', 'beziworld-cookie-consent' ) ),
			'importfail' => array( 'error', __( 'The file is not a valid configuration.', 'beziworld-cookie-consent' ) ),
			'reconsent'  => array( 'success', __( 'The policy version was raised. Every visitor will be asked for consent again.', 'beziworld-cookie-consent' ) ),
			'mmdb'       => array( 'success', __( 'The geolocation database was uploaded and works.', 'beziworld-cookie-consent' ) ),
			'mmdbfail'   => array( 'error', __( 'The file is not a valid MaxMind DB (MMDB) database.', 'beziworld-cookie-consent' ) ),
			'mmdbdel'    => array( 'success', __( 'The geolocation database was removed.', 'beziworld-cookie-consent' ) ),
			'service'    => array( 'success', __( 'The service was saved.', 'beziworld-cookie-consent' ) ),
			'deleted'    => array( 'success', __( 'The service was removed.', 'beziworld-cookie-consent' ) ),
			'reviewed'   => array( 'success', __( 'All services are marked as reviewed.', 'beziworld-cookie-consent' ) ),
			'fonts'      => array( 'success', __( 'Local font copies were removed.', 'beziworld-cookie-consent' ) ),
			'wizard'     => array( 'success', __( 'The banner is live. Visitors now see it and nothing optional loads before consent.', 'beziworld-cookie-consent' ) ),
			'statsreset' => array( 'success', __( 'All totals were deleted.', 'beziworld-cookie-consent' ) ),
			'purged'     => array( 'success', __( 'Records older than the retention period were deleted.', 'beziworld-cookie-consent' ) ),
			'network'    => array( 'success', __( 'The network setting was saved.', 'beziworld-cookie-consent' ) ),
		);
		if ( isset( $texts[ $status ] ) ) {
			printf(
				'<div class="bw-notice bw-notice--%1$s" role="status"><div class="bw-notice__body">%2$s</div></div>',
				esc_attr( $texts[ $status ][0] ),
				esc_html( $texts[ $status ][1] )
			);
		}
	}

	/**
	 * Admin notices: services to review, conflicting plugins.
	 */
	public function notices(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'settings_page_' . self::SLUG ), true ) ) {
			return;
		}
		$conflicts = Conflicts::active();
		if ( array() !== $conflicts ) {
			printf(
				'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p></div>',
				esc_html__( 'Cookie Consent:', 'beziworld-cookie-consent' ),
				esc_html(
					sprintf(
						/* translators: %s: plugin names. */
						__( 'Another cookie consent plugin is active (%s). Two banners confuse visitors and the plugins can block each other. Deactivate one of them.', 'beziworld-cookie-consent' ),
						implode( ', ', $conflicts )
					)
				)
			);
		}
		$count = (int) get_option( 'bwcc_attention', 0 );
		if ( $count > 0 && $this->plugin->settings()->get( 'notify_new' ) && 'settings_page_' . self::SLUG !== $screen->id ) {
			printf(
				'<div class="notice notice-info"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
				esc_html__( 'Cookie Consent:', 'beziworld-cookie-consent' ),
				esc_html(
					sprintf(
						/* translators: %d: number of items. */
						_n( 'The scan found %d new service or cookie to review.', 'The scan found %d new services or cookies to review.', $count, 'beziworld-cookie-consent' ),
						$count
					)
				),
				esc_url( self::url( 'services' ) ),
				esc_html__( 'Review now', 'beziworld-cookie-consent' )
			);
		}
	}

	/**
	 * Adds the Settings link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$links = is_array( $links ) ? $links : array();
		array_unshift( $links, '<a href="' . esc_url( self::url( 'dashboard' ) ) . '">' . esc_html__( 'Settings', 'beziworld-cookie-consent' ) . '</a>' );
		return $links;
	}

	/**
	 * Adds the "About the author" link to the plugin row.
	 *
	 * @param string[] $meta Row meta.
	 * @param string   $file Plugin file.
	 * @return string[]
	 */
	public function row_meta( $meta, $file ) {
		$meta = is_array( $meta ) ? $meta : array();
		if ( BWCC_BASENAME === $file && current_user_can( Plugin::capability() ) ) {
			$meta[] = '<a href="' . esc_url( self::url( 'about' ) ) . '">' . esc_html__( 'About the author', 'beziworld-cookie-consent' ) . '</a>';
		}
		return $meta;
	}
}
