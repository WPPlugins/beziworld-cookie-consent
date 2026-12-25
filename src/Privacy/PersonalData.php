<?php
/**
 * Personal data export and erasure.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Privacy;

use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the consent records of logged-in users to the WordPress personal
 * data export and erasure tools. Records of guests are not linked to a
 * person: they hold a random consent ID and keyed hashes only.
 */
class PersonalData {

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
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
	}

	/**
	 * Registers the exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public function exporters( $exporters ) {
		$exporters                             = is_array( $exporters ) ? $exporters : array();
		$exporters['beziworld-cookie-consent'] = array(
			'exporter_friendly_name' => __( 'Cookie consent records', 'beziworld-cookie-consent' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Registers the eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public function erasers( $erasers ) {
		$erasers                             = is_array( $erasers ) ? $erasers : array();
		$erasers['beziworld-cookie-consent'] = array(
			'eraser_friendly_name' => __( 'Cookie consent records', 'beziworld-cookie-consent' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exports the consent records of a user, 500 per page.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page.
	 * @return array{data: array<int, mixed>, done: bool}
	 */
	public function export( $email, $page = 1 ) {
		$user  = get_user_by( 'email', (string) $email );
		$data  = array();
		$rows  = array();
		$done  = true;
		$store = $this->plugin->get( 'consent_store' );
		if ( $user && method_exists( $store, 'for_user_page' ) ) {
			$rows = $store->for_user_page( (int) $user->ID, (int) $page, 500 );
			$done = count( $rows ) < 500;
		} elseif ( $user ) {
			$rows = $store->for_user( (int) $user->ID );
		}
		if ( $user ) {
			foreach ( $rows as $row ) {
				$data[] = array(
					'group_id'    => 'bwcc-consents',
					'group_label' => __( 'Cookie consent records', 'beziworld-cookie-consent' ),
					'item_id'     => 'bwcc-consent-' . (int) $row['id'],
					'data'        => array(
						array(
							'name'  => __( 'Consent ID', 'beziworld-cookie-consent' ),
							'value' => (string) $row['consent_id'],
						),
						array(
							'name'  => __( 'Date (UTC)', 'beziworld-cookie-consent' ),
							'value' => (string) $row['created_at'],
						),
						array(
							'name'  => __( 'Categories', 'beziworld-cookie-consent' ),
							'value' => (string) $row['categories'],
						),
						array(
							'name'  => __( 'Method', 'beziworld-cookie-consent' ),
							'value' => (string) $row['method'],
						),
						array(
							'name'  => __( 'Region', 'beziworld-cookie-consent' ),
							'value' => (string) $row['region'],
						),
						array(
							'name'  => __( 'Policy version', 'beziworld-cookie-consent' ),
							'value' => (string) $row['policy_version'],
						),
					),
				);
			}
		}
		return array(
			'data' => $data,
			'done' => $done,
		);
	}

	/**
	 * Erases the consent records of a user.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( $email, $page = 1 ) {
		unset( $page );
		$user    = get_user_by( 'email', (string) $email );
		$removed = $user ? $this->plugin->get( 'consent_store' )->delete_for_user( (int) $user->ID ) : 0;
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
