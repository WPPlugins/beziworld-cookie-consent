<?php
/**
 * Uninstall cleanup.
 *
 * Settings, services, scan results, statistics, local copies of fonts and
 * thumbnails and the consent log are removed only when the site owner switched on "Delete
 * the plugin data on uninstall". The consent log is proof of consent, so it
 * is kept by default.
 *
 * @package Beziworld\CookieConsent
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes the plugin data of the current site when the owner asked for it.
 */
function bwcc_uninstall_site() {
	global $wpdb;

	wp_clear_scheduled_hook( 'bwcc_daily_maintenance' );
	wp_clear_scheduled_hook( 'bwcc_scan_batch' );
	wp_clear_scheduled_hook( 'bwcc_localize_fonts' );

	$bwcc_settings = get_option( 'bwcc_settings', array() );
	if ( ! is_array( $bwcc_settings ) || empty( $bwcc_settings['delete_on_uninstall'] ) ) {
		return;
	}

	foreach ( array( 'bwcc_settings', 'bwcc_version', 'bwcc_services', 'bwcc_rules', 'bwcc_secret', 'bwcc_scan_state', 'bwcc_beacon', 'bwcc_diagnostics', 'bwcc_local_fonts', 'bwcc_local_fonts_queue', 'bwcc_attention', 'bwcc_stats_since' ) as $bwcc_option ) {
		delete_option( $bwcc_option );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes the plugin's own consent log table on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'bwcc_consents' ) );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes the plugin's own statistics table on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'bwcc_stats' ) );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk removal of the plugin's own rate limit transients on uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_bwcc_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_bwcc_' ) . '%'
		)
	);

	$bwcc_uploads = wp_upload_dir( null, false );
	$bwcc_dir     = trailingslashit( (string) $bwcc_uploads['basedir'] ) . 'bwcc';
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	global $wp_filesystem;
	if ( WP_Filesystem() && $wp_filesystem && $wp_filesystem->is_dir( $bwcc_dir ) ) {
		$wp_filesystem->delete( $bwcc_dir, true );
	}
}

if ( is_multisite() ) {
	$bwcc_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $bwcc_sites as $bwcc_site_id ) {
		switch_to_blog( (int) $bwcc_site_id );
		bwcc_uninstall_site();
		restore_current_blog();
	}
	delete_site_option( 'bwcc_network_shared' );
} else {
	bwcc_uninstall_site();
}
