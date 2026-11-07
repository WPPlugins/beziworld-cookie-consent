<?php
/**
 * Consent log tab.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin\Tabs;

use Beziworld\CookieConsent\Admin\Actions;
use Beziworld\CookieConsent\Admin\AdminPage;
use Beziworld\CookieConsent\Admin\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Searches the consent log by consent ID, exports it as CSV and shows
 * decision statistics per region.
 */
class ConsentsTab extends Tab {

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only search filters.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$region = isset( $_GET['region'] ) ? sanitize_text_field( wp_unslash( $_GET['region'] ) ) : '';
		$method = isset( $_GET['method'] ) ? sanitize_key( wp_unslash( $_GET['method'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$store   = $this->plugin->get( 'consent_store' );
		$result  = $store->search(
			array(
				'search'   => $search,
				'region'   => $region,
				'method'   => $method,
				'page'     => $page,
				'per_page' => 25,
			)
		);
		$methods = array(
			''            => __( 'All methods', 'beziworld-cookie-consent' ),
			'accept_all'  => __( 'Accept all', 'beziworld-cookie-consent' ),
			'reject_all'  => __( 'Reject all', 'beziworld-cookie-consent' ),
			'custom'      => __( 'Custom choice', 'beziworld-cookie-consent' ),
			'placeholder' => __( 'Placeholder', 'beziworld-cookie-consent' ),
			'implicit'    => __( 'Notice', 'beziworld-cookie-consent' ),
			'close'       => __( 'Closed', 'beziworld-cookie-consent' ),
			'gpc'         => __( 'GPC signal', 'beziworld-cookie-consent' ),
			'api'         => __( 'API', 'beziworld-cookie-consent' ),
		);

		$this->card( __( 'Consent log', 'beziworld-cookie-consent' ), __( 'Proof of every decision. Visitors see their consent ID in the cookie settings; search for it here. No IP address is stored, only keyed hashes.', 'beziworld-cookie-consent' ), __( 'Proof', 'beziworld-cookie-consent' ) );
		echo '<form method="get" class="bwcc-search" role="search">';
		echo '<input type="hidden" name="page" value="' . esc_attr( AdminPage::SLUG ) . '"><input type="hidden" name="tab" value="consents">';
		echo '<label class="bw-sr-only" for="bwcc-log-s">' . esc_html__( 'Consent ID', 'beziworld-cookie-consent' ) . '</label><input class="bw-input" id="bwcc-log-s" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Consent ID or its beginning', 'beziworld-cookie-consent' ) . '">';
		echo '<label class="bw-sr-only" for="bwcc-log-region">' . esc_html__( 'Region', 'beziworld-cookie-consent' ) . '</label><input class="bw-input bwcc-input-short" id="bwcc-log-region" name="region" value="' . esc_attr( $region ) . '" placeholder="' . esc_attr__( 'Region, e.g. PL', 'beziworld-cookie-consent' ) . '">';
		echo '<label class="bw-sr-only" for="bwcc-log-method">' . esc_html__( 'Method', 'beziworld-cookie-consent' ) . '</label><select class="bw-select" id="bwcc-log-method" name="method">';
		foreach ( $methods as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $method, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <button type="submit" class="bw-btn">' . esc_html__( 'Search', 'beziworld-cookie-consent' ) . '</button></form>';

		/* translators: %d: number of records. */
		echo '<p class="bwcc-muted">' . esc_html( sprintf( _n( '%d record', '%d records', (int) $result['total'], 'beziworld-cookie-consent' ), (int) $result['total'] ) ) . '</p>';
		echo '<div class="bw-table-wrap"><table class="bw-table bwcc-log"><thead><tr>';
		foreach ( array( __( 'Consent ID', 'beziworld-cookie-consent' ), __( 'Time (UTC)', 'beziworld-cookie-consent' ), __( 'Categories', 'beziworld-cookie-consent' ), __( 'Method', 'beziworld-cookie-consent' ), __( 'Region', 'beziworld-cookie-consent' ), __( 'Versions', 'beziworld-cookie-consent' ), __( 'Page', 'beziworld-cookie-consent' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( array() === $result['rows'] ) {
			echo '<tr><td colspan="7" class="bwcc-muted">' . esc_html__( 'No records.', 'beziworld-cookie-consent' ) . '</td></tr>';
		}
		foreach ( $result['rows'] as $row ) {
			echo '<tr><td><code>' . esc_html( (string) $row['consent_id'] ) . '</code></td><td>' . esc_html( (string) $row['created_at'] ) . '</td><td>';
			foreach ( array_filter( explode( ',', (string) $row['categories'] ) ) as $cat ) {
				$this->render_badge( $cat, $this->category_kind( $cat ) );
				echo ' ';
			}
			echo '</td><td>' . esc_html( $methods[ (string) $row['method'] ] ?? (string) $row['method'] );
			if ( (int) $row['gpc'] ) {
				echo ' ';
				$this->render_badge( 'GPC', 'info' );
			}
			echo '</td>';
			echo '<td>' . esc_html( '' !== (string) $row['region'] ? (string) $row['region'] : '—' ) . '<div class="bwcc-muted">' . esc_html( (string) $row['preset'] ) . '</div></td>';
			/* translators: 1: policy version, 2: banner version. */
			echo '<td class="bwcc-muted">' . esc_html( sprintf( __( 'policy %1$s · banner %2$s', 'beziworld-cookie-consent' ), (string) $row['policy_version'], (string) $row['banner_version'] ) ) . '</td>';
			echo '<td class="bwcc-muted">' . esc_html( (string) $row['url'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$pages = (int) ceil( (int) $result['total'] / 25 );
		if ( $pages > 1 ) {
			echo '<p class="bwcc-pager">';
			for ( $i = 1; $i <= min( $pages, 20 ); $i++ ) {
				echo '<a class="bw-btn bw-btn--sm' . ( $i === $page ? ' bw-btn--primary' : '' ) . '" href="' . esc_url(
					AdminPage::url(
						'consents',
						array(
							's'      => $search,
							'region' => $region,
							'method' => $method,
							'paged'  => $i,
						)
					)
				) . '">' . esc_html( (string) $i ) . '</a> ';
			}
			echo '</p>';
		}
		Actions::open( 'export_csv', 'bwcc-actions' );
		echo '<input type="hidden" name="search" value="' . esc_attr( $search ) . '"><input type="hidden" name="region" value="' . esc_attr( $region ) . '"><input type="hidden" name="method" value="' . esc_attr( $method ) . '">';
		echo '<button type="submit" class="bw-btn">' . esc_html__( 'Export CSV', 'beziworld-cookie-consent' ) . '</button></form>';
		$this->end();

		echo '<div class="bwcc-grid bwcc-grid--wide">';
		$this->card( __( 'Decisions by region (90 days)', 'beziworld-cookie-consent' ), '', __( 'Statistics', 'beziworld-cookie-consent' ) );
		$stats = $store->stats( time() - 90 * DAY_IN_SECONDS );
		echo '<div class="bw-table-wrap"><table class="bw-table"><thead><tr><th scope="col">' . esc_html__( 'Region', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Method', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Decisions', 'beziworld-cookie-consent' ) . '</th></tr></thead><tbody>';
		if ( array() === $stats ) {
			echo '<tr><td colspan="3" class="bwcc-muted">' . esc_html__( 'No decisions yet.', 'beziworld-cookie-consent' ) . '</td></tr>';
		}
		foreach ( array_slice( $stats, 0, 30 ) as $row ) {
			echo '<tr><td>' . esc_html( '' !== (string) $row['region'] ? (string) $row['region'] : __( 'unknown', 'beziworld-cookie-consent' ) ) . '</td><td>' . esc_html( $methods[ (string) $row['method'] ] ?? (string) $row['method'] ) . '</td><td>' . esc_html( (string) $row['total'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$this->end();

		$this->card( __( 'Log settings', 'beziworld-cookie-consent' ), '', __( 'Retention', 'beziworld-cookie-consent' ) );
		$keys = Fields::section_keys( 'log' );
		Fields::open_form( 'consents', $keys );
		Fields::table( $keys );
		Fields::close_form();
		Actions::open( 'purge_log', 'bwcc-actions' );
		echo '<button type="submit" class="bw-btn bw-btn--sm bw-btn--ghost">' . esc_html__( 'Delete records older than the retention period now', 'beziworld-cookie-consent' ) . '</button></form>';
		$this->end();
		echo '</div>';
	}
}
