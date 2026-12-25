<?php
/**
 * Admin form actions.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin;

use Beziworld\CookieConsent\Geo\MmdbReader;
use Beziworld\CookieConsent\Plugin;
use Beziworld\CookieConsent\Services\ServiceStore;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the forms of the plugin screen posted to admin-post.php
 * (action=bwcc_action, do=<task>). Every task checks the capability and its
 * own nonce.
 */
class Actions {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Creates the handler.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hidden fields of an action form.
	 *
	 * @param string $task Task.
	 */
	public static function fields( string $task ): void {
		echo '<input type="hidden" name="action" value="bwcc_action">';
		echo '<input type="hidden" name="do" value="' . esc_attr( $task ) . '">';
		wp_nonce_field( 'bwcc_action_' . $task );
	}

	/**
	 * Opening tag of an action form.
	 *
	 * @param string $task  Task.
	 * @param string $css_class CSS class.
	 * @param bool   $files Whether the form uploads files.
	 */
	public static function open( string $task, string $css_class = '', bool $files = false ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $css_class ) . '"' . ( $files ? ' enctype="multipart/form-data"' : '' ) . '>';
		self::fields( $task );
	}

	/**
	 * Dispatches a task.
	 */
	public function handle(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'beziworld-cookie-consent' ), 403 );
		}
		$task = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		check_admin_referer( 'bwcc_action_' . $task );
		$shared_tasks = array( 'import_json', 'upload_mmdb', 'delete_mmdb', 'reconsent', 'wizard' );
		if ( $this->plugin->settings()->is_shared() && in_array( $task, $shared_tasks, true ) && ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'These settings are shared from the main site and can only be changed by a network administrator.', 'beziworld-cookie-consent' ), 403 );
		}
		$method = 'task_' . $task;
		if ( '' === $task || ! method_exists( $this, $method ) ) {
			wp_die( esc_html__( 'Unknown action.', 'beziworld-cookie-consent' ), 400 );
		}
		$this->$method();
	}

	/**
	 * One sanitised field of the submitted form.
	 *
	 * Fields are read one by one, after the nonce and capability checks in
	 * handle(), and cleaned with the WordPress sanitiser of their type.
	 *
	 * @param string $key  Field name.
	 * @param string $type Sanitiser: text, textarea, key or url.
	 */
	protected function input( string $key, string $type = 'text' ): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce is verified in handle() before any task runs.
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return '';
		}
		switch ( $type ) {
			case 'textarea':
				$value = sanitize_textarea_field( wp_unslash( (string) $_POST[ $key ] ) );
				break;
			case 'key':
				$value = sanitize_key( wp_unslash( (string) $_POST[ $key ] ) );
				break;
			case 'url':
				$value = esc_url_raw( wp_unslash( (string) $_POST[ $key ] ) );
				break;
			default:
				$value = sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $value;
	}

	/**
	 * Settings submitted by a wizard step, cleaned with sanitize_textarea_field().
	 *
	 * Settings::update() then validates every value against its field
	 * definition and ignores keys outside the given whitelist.
	 *
	 * @return array<string, mixed>
	 */
	protected function settings_input(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is verified in handle() before any task runs.
		return isset( $_POST['bwcc'] ) && is_array( $_POST['bwcc'] ) ? (array) map_deep( wp_unslash( $_POST['bwcc'] ), 'sanitize_textarea_field' ) : array();
	}

	/**
	 * Sanitised description of an uploaded file.
	 *
	 * The temporary path is not unslashed, because WordPress does not slash
	 * $_FILES and the path may contain backslashes on Windows.
	 *
	 * @param string $field Form field name.
	 * @return array{name: string, type: string, tmp_name: string, error: int, size: int}|null
	 */
	protected function upload( string $field ): ?array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce is verified in handle() before any task runs.
		if ( ! isset( $_FILES[ $field ] ) || ! is_array( $_FILES[ $field ] ) ) {
			return null;
		}
		$upload = array(
			'name'     => isset( $_FILES[ $field ]['name'] ) && is_string( $_FILES[ $field ]['name'] ) ? sanitize_file_name( $_FILES[ $field ]['name'] ) : '',
			'type'     => isset( $_FILES[ $field ]['type'] ) && is_string( $_FILES[ $field ]['type'] ) ? sanitize_mime_type( $_FILES[ $field ]['type'] ) : '',
			'tmp_name' => isset( $_FILES[ $field ]['tmp_name'] ) && is_string( $_FILES[ $field ]['tmp_name'] ) ? sanitize_text_field( $_FILES[ $field ]['tmp_name'] ) : '',
			'error'    => isset( $_FILES[ $field ]['error'] ) ? absint( $_FILES[ $field ]['error'] ) : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $_FILES[ $field ]['size'] ) ? absint( $_FILES[ $field ]['size'] ) : 0,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $upload;
	}

	/**
	 * Redirects back to a tab with a notice.
	 *
	 * @param string               $tab    Tab.
	 * @param string               $notice Notice key.
	 * @param array<string, mixed> $args   Extra arguments.
	 */
	protected function back( string $tab, string $notice, array $args = array() ): void {
		wp_safe_redirect( AdminPage::url( $tab, array_merge( array( 'bwcc_notice' => $notice ), $args ) ) );
		exit;
	}

	/**
	 * Downloads the configuration as JSON.
	 */
	protected function task_export_json(): void {
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="beziworld-cookie-consent-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( Transfer::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Imports a configuration file.
	 */
	protected function task_import_json(): void {
		$upload = $this->upload( 'bwcc_file' );
		$file   = null !== $upload ? $upload['tmp_name'] : '';
		if ( '' === $file || ! is_uploaded_file( $file ) ) {
			$this->back( 'tools', 'importfail' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the uploaded temporary file.
		$result = Transfer::import( (string) file_get_contents( $file ) );
		$this->back( 'tools', $result['ok'] ? 'imported' : 'importfail' );
	}

	/**
	 * Downloads the consent log as CSV.
	 */
	protected function task_export_csv(): void {
		$args = array(
			'search' => $this->input( 'search' ),
			'region' => $this->input( 'region' ),
			'method' => $this->input( 'method', 'key' ),
		);
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$columns = array( 'consent_id', 'created_at', 'policy_version', 'banner_version', 'categories', 'region', 'preset', 'method', 'gpc', 'ip_hash', 'ua_hash', 'user_id', 'url' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writes the CSV download to the PHP output stream; no file is created.
		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			exit;
		}
		fputcsv( $output, $columns, ',', '"', '' );
		$this->plugin->get( 'consent_store' )->each(
			$args,
			static function ( $row ) use ( $columns, $output ) {
				$cells = array();
				foreach ( $columns as $column ) {
					$value = (string) ( $row[ $column ] ?? '' );
					// Values that a spreadsheet would run as formulas are prefixed.
					if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
						$value = "'" . $value;
					}
					$cells[] = $value;
				}
				fputcsv( $output, $cells, ',', '"', '' );
			}
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the PHP output stream opened above.
		fclose( $output );
		exit;
	}

	/**
	 * Uploads a MaxMind DB file.
	 */
	protected function task_upload_mmdb(): void {
		$upload = $this->upload( 'bwcc_mmdb' );
		if ( null === $upload ) {
			$this->back( 'regions', 'mmdbfail' );
			return;
		}
		$name = $upload['name'];
		if ( '.mmdb' !== strtolower( substr( $name, -5 ) ) ) {
			$this->back( 'regions', 'mmdbfail' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$set_dir = static function ( $dirs ) {
			$dirs['subdir'] = '/bwcc/geo';
			$dirs['path']   = $dirs['basedir'] . '/bwcc/geo';
			$dirs['url']    = $dirs['baseurl'] . '/bwcc/geo';
			return $dirs;
		};
		$mimes   = static function ( $types ) {
			$types['mmdb'] = 'application/octet-stream';
			return $types;
		};
		add_filter( 'upload_dir', $set_dir );
		add_filter( 'upload_mimes', $mimes );
		$result = wp_handle_upload(
			$upload,
			array(
				'test_form' => false,
				'test_type' => false,
			)
		);
		remove_filter( 'upload_dir', $set_dir );
		remove_filter( 'upload_mimes', $mimes );
		if ( ! is_array( $result ) || empty( $result['file'] ) ) {
			$this->back( 'regions', 'mmdbfail' );
		}
		try {
			$reader = new MmdbReader( (string) $result['file'] );
			unset( $reader );
		} catch ( \RuntimeException $e ) {
			wp_delete_file( (string) $result['file'] );
			$this->back( 'regions', 'mmdbfail' );
		}
		$uploads  = wp_upload_dir( null, false );
		$relative = ltrim( substr( (string) $result['file'], strlen( (string) $uploads['basedir'] ) ), '/\\' );
		$this->plugin->settings()->set( 'mmdb_file', str_replace( '\\', '/', $relative ) );
		$this->back( 'regions', 'mmdb' );
	}

	/**
	 * Removes the MaxMind DB file.
	 */
	protected function task_delete_mmdb(): void {
		$path = \Beziworld\CookieConsent\Geo\MmdbGeoProvider::path( (string) $this->plugin->settings()->get( 'mmdb_file', '' ) );
		if ( '' !== $path ) {
			wp_delete_file( $path );
		}
		$this->plugin->settings()->set( 'mmdb_file', '' );
		$this->back( 'regions', 'mmdbdel' );
	}

	/**
	 * Adds or edits a manual service.
	 */
	protected function task_save_service(): void {
		$name     = $this->input( 'name' );
		$category = $this->input( 'category', 'key' );
		if ( '' === $name || ! $this->plugin->get( 'categories' )->has( $category ) ) {
			$this->back( 'services', 'saved' );
		}
		$id      = $this->input( 'id', 'key' );
		$id      = '' !== $id ? $id : 'custom-' . sanitize_title( $name );
		$hosts   = array_values( array_filter( array_map( 'trim', explode( "\n", $this->input( 'hosts', 'textarea' ) ) ) ) );
		$cookies = array();
		$lines   = explode( "\n", $this->input( 'cookies', 'textarea' ) );
		foreach ( $lines as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( '' !== $parts[0] ) {
				$cookies[] = array( $parts[0], $parts[1] ?? '', $parts[2] ?? '' );
			}
		}
		$store = $this->plugin->get( 'services' );
		$store->upsert(
			$id,
			array(
				'name'          => $name,
				'provider'      => $this->input( 'provider' ),
				'description'   => $this->input( 'description', 'textarea' ),
				'privacy'       => $this->input( 'privacy', 'url' ),
				'country'       => $this->input( 'country' ),
				'category'      => $category,
				'user_category' => $category,
				'hosts'         => array_slice( $hosts, 0, 50 ),
				'cookies'       => $cookies,
				'source'        => 'manual',
				'status'        => 'active',
				'is_new'        => false,
			)
		);
		$store->update(
			$id,
			array(
				'user_category' => $category,
				'name'          => $name,
				'cookies'       => ServiceStore::merge_cookies( array(), $cookies ),
				'hosts'         => array_slice( $hosts, 0, 50 ),
			)
		);
		$this->plugin->get( 'rules' )->flush();
		$this->back( 'services', 'service' );
	}

	/**
	 * Removes a service.
	 */
	protected function task_delete_service(): void {
		$id = $this->input( 'id', 'key' );
		$this->plugin->get( 'services' )->delete( $id );
		$this->plugin->get( 'rules' )->flush();
		$this->back( 'services', 'deleted' );
	}

	/**
	 * Marks every service as reviewed.
	 */
	protected function task_mark_reviewed(): void {
		$this->plugin->get( 'services' )->mark_reviewed();
		update_option( 'bwcc_attention', count( $this->plugin->get( 'services' )->unclassified() ), false );
		$this->back( 'services', 'reviewed' );
	}

	/**
	 * Raises the policy version so every visitor is asked again.
	 */
	protected function task_reconsent(): void {
		$settings = $this->plugin->settings();
		$settings->set( 'policy_version', (int) $settings->get( 'policy_version', 1 ) + 1 );
		$this->back( 'tools', 'reconsent' );
	}

	/**
	 * Removes local font copies.
	 */
	protected function task_clear_fonts(): void {
		$this->plugin->get( 'fonts' )->clear();
		$this->back( 'tools', 'fonts', array( 'section' => 'fonts' ) );
	}

	/**
	 * Deletes log records older than the retention period.
	 */
	protected function task_purge_log(): void {
		$module = $this->plugin->module( \Beziworld\CookieConsent\Consent\Maintenance::class );
		if ( $module ) {
			$module->purge();
		}
		$this->back( 'consents', 'purged' );
	}

	/**
	 * Deletes the daily totals of the statistics.
	 */
	protected function task_reset_stats(): void {
		$this->plugin->get( 'statistics' )->reset();
		$this->back( 'statistics', 'statsreset' );
	}

	/**
	 * Saves a step of the setup wizard.
	 */
	protected function task_wizard(): void {
		$step     = $this->input( 'step', 'key' );
		$settings = $this->plugin->settings();
		$input    = $this->settings_input();
		$next     = 'scan';
		switch ( $step ) {
			case 'region':
				$settings->update( (array) $input, array( 'geo_mode', 'default_preset' ) );
				$next = 'scan';
				break;
			case 'review':
				$this->plugin->get( 'services' )->mark_reviewed();
				$next = 'look';
				break;
			case 'look':
				$settings->update( (array) $input, array( 'layout', 'theme', 'colors', 'color_accent', 'privacy_page' ) );
				$next = 'publish';
				break;
			case 'publish':
				$settings->update(
					array(
						'enabled'     => true,
						'blocking'    => true,
						'wizard_done' => true,
					)
				);
				$this->plugin->get( 'rules' )->flush();
				$this->back( 'dashboard', 'wizard' );
				break;
			case 'skip':
				$settings->set( 'wizard_done', true );
				$this->back( 'dashboard', 'saved' );
				break;
		}
		wp_safe_redirect( AdminPage::url( 'dashboard', array( 'step' => $next ) ) );
		exit;
	}

	/**
	 * Shares the settings of the main site with the network.
	 */
	protected function task_network(): void {
		if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'beziworld-cookie-consent' ), 403 );
		}
		update_site_option( \Beziworld\CookieConsent\Settings\Settings::NETWORK_OPTION, ! empty( $this->input( 'shared', 'key' ) ) );
		$this->back( 'tools', 'network' );
	}
}
