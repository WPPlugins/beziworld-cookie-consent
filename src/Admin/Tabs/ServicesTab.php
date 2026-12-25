<?php
/**
 * Services and cookies tab.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin\Tabs;

use Beziworld\CookieConsent\Admin\Actions;
use Beziworld\CookieConsent\Admin\AdminPage;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the services of the site with their cookies, lets the administrator
 * change categories, hide services, classify unknown items and add services
 * by hand.
 */
class ServicesTab extends Tab {

	/**
	 * Short summary by category, used by the wizard.
	 */
	public function summary(): void {
		$labels = $this->plugin->get( 'categories' )->labels();
		$groups = array();
		foreach ( $this->plugin->get( 'services' )->active() as $service ) {
			$groups[ (string) $service['category'] ][] = (string) $service['name'];
		}
		echo '<ul class="bwcc-summary">';
		foreach ( $labels as $id => $label ) {
			echo '<li><span class="bw-badge bw-badge--' . esc_attr( $this->category_kind( $id ) ) . '">' . esc_html( $label ) . '</span> ' . esc_html( implode( ', ', $groups[ $id ] ?? array( __( 'none', 'beziworld-cookie-consent' ) ) ) ) . '</li>';
		}
		$count = count( $this->plugin->get( 'services' )->unclassified() );
		if ( $count > 0 ) {
			/* translators: %d: number of items. */
			echo '<li><span class="bw-badge bw-badge--warn">' . esc_html__( 'Unclassified', 'beziworld-cookie-consent' ) . '</span> ' . esc_html( sprintf( _n( '%d item', '%d items', $count, 'beziworld-cookie-consent' ), $count ) ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Prints a category select, escaping every attribute on output.
	 *
	 * @param string                $current    Current category.
	 * @param array<string, string> $attributes Extra attributes, name => value.
	 * @param bool                  $ignore     Whether to offer "Ignore".
	 */
	protected function render_category_select( string $current, array $attributes, bool $ignore = false ): void {
		echo '<select class="bw-select bw-select--sm"';
		foreach ( $attributes as $name => $value ) {
			echo ' ' . esc_attr( (string) $name ) . '="' . esc_attr( (string) $value ) . '"';
		}
		echo '>';
		if ( $ignore ) {
			echo '<option value="">' . esc_html__( 'Choose a category', 'beziworld-cookie-consent' ) . '</option>';
		}
		foreach ( $this->plugin->get( 'categories' )->labels() as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $current, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		if ( $ignore ) {
			echo '<option value="ignore">' . esc_html__( 'Ignore (not a tracker)', 'beziworld-cookie-consent' ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		$store        = $this->plugin->get( 'services' );
		$services     = $store->all();
		$unclassified = $store->unclassified();
		$labels       = $this->plugin->get( 'categories' )->labels();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filter only.
		$filter = isset( $_GET['category'] ) ? sanitize_key( wp_unslash( $_GET['category'] ) ) : '';

		if ( array() !== $unclassified ) {
			$this->card(
				__( 'To classify', 'beziworld-cookie-consent' ),
				__( 'Hosts, cookies and storage keys the database does not know. In the safe mode unknown external scripts are not blocked, so assign a category to everything that tracks visitors.', 'beziworld-cookie-consent' ),
				__( 'Attention', 'beziworld-cookie-consent' ),
				'bwcc-unclassified'
			);
			echo '<div class="bw-table-wrap"><table class="bw-table"><thead><tr><th scope="col">' . esc_html__( 'Item', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Type', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Seen on', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Category', 'beziworld-cookie-consent' ) . '</th></tr></thead><tbody>';
			$types = array(
				'host'    => __( 'External host', 'beziworld-cookie-consent' ),
				'cookie'  => __( 'Cookie', 'beziworld-cookie-consent' ),
				'storage' => __( 'Browser storage', 'beziworld-cookie-consent' ),
			);
			foreach ( $unclassified as $key => $item ) {
				echo '<tr data-bwcc-item="' . esc_attr( (string) $key ) . '"><td><code>' . esc_html( (string) $item['name'] ) . '</code>';
				foreach ( (array) ( $item['samples'] ?? array() ) as $sample ) {
					echo '<div class="bwcc-muted bwcc-ellipsis">' . esc_html( (string) $sample ) . '</div>';
				}
				echo '</td><td>' . esc_html( $types[ (string) $item['type'] ] ?? (string) $item['type'] ) . '</td><td>' . esc_html( implode( ' · ', array_map( array( $this, 'short_url' ), (array) ( $item['pages'] ?? array() ) ) ) ) . '</td><td>';
				$this->render_category_select(
					'',
					array(
						'data-bwcc-classify' => '',
						'aria-label'         => __( 'Category', 'beziworld-cookie-consent' ),
					),
					true
				);
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
			$this->end();
		}

		$this->card( __( 'Services on this site', 'beziworld-cookie-consent' ), __( 'Found by the scanner, recognised from the built-in database and the Open Cookie Database, or added by hand. A changed category applies at once to blocking, the banner and the cookie declaration.', 'beziworld-cookie-consent' ), __( 'Inventory', 'beziworld-cookie-consent' ) );
		echo '<p class="bwcc-filter">';
		echo '<a class="bw-btn bw-btn--sm' . ( '' === $filter ? ' bw-btn--primary' : '' ) . '" href="' . esc_url( AdminPage::url( 'services' ) ) . '">' . esc_html__( 'All', 'beziworld-cookie-consent' ) . '</a> ';
		foreach ( $labels as $id => $label ) {
			echo '<a class="bw-btn bw-btn--sm' . ( $filter === $id ? ' bw-btn--primary' : '' ) . '" href="' . esc_url( AdminPage::url( 'services', array( 'category' => $id ) ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</p>';
		echo '<div class="bw-table-wrap"><table class="bw-table bwcc-services"><thead><tr><th scope="col">' . esc_html__( 'Service', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Category', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Cookies and storage', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Found on', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'In the banner', 'beziworld-cookie-consent' ) . '</th><th scope="col"><span class="bw-sr-only">' . esc_html__( 'Actions', 'beziworld-cookie-consent' ) . '</span></th></tr></thead><tbody>';
		uasort(
			$services,
			static function ( $a, $b ) {
				$order = array(
					'necessary'   => 0,
					'preferences' => 1,
					'statistics'  => 2,
					'marketing'   => 3,
				);
				$diff  = ( $order[ $a['category'] ] ?? 4 ) - ( $order[ $b['category'] ] ?? 4 );
				return 0 !== $diff ? $diff : strcasecmp( (string) $a['name'], (string) $b['name'] );
			}
		);
		$sources = array(
			'scan'    => __( 'scan', 'beziworld-cookie-consent' ),
			'builtin' => __( 'built in', 'beziworld-cookie-consent' ),
			'ocd'     => __( 'Open Cookie Database', 'beziworld-cookie-consent' ),
			'manual'  => __( 'added by hand', 'beziworld-cookie-consent' ),
		);
		foreach ( $services as $id => $service ) {
			if ( '' !== $filter && $filter !== $service['category'] ) {
				continue;
			}
			echo '<tr data-bwcc-service="' . esc_attr( (string) $id ) . '"><td><strong>' . esc_html( (string) $service['name'] ) . '</strong>';
			if ( ! empty( $service['is_new'] ) ) {
				echo ' ';
				$this->render_badge( __( 'New', 'beziworld-cookie-consent' ), 'warn' );
			}
			if ( ! empty( $service['tcf_required'] ) ) {
				echo ' ';
				$this->render_badge( __( 'Needs a certified TCF CMP', 'beziworld-cookie-consent' ), 'danger' );
			}
			if ( ! empty( $service['ip_transfer'] ) && 'necessary' === $service['category'] ) {
				echo ' ';
				$this->render_badge( __( 'Sends the IP address', 'beziworld-cookie-consent' ), 'info' );
			}
			echo '<div class="bwcc-muted">' . esc_html( (string) $service['provider'] ) . ' · ' . esc_html( $sources[ (string) $service['source'] ] ?? (string) $service['source'] ) . '</div>';
			if ( '' !== (string) $service['description'] ) {
				echo '<div class="bwcc-desc">' . esc_html( (string) $service['description'] ) . '</div>';
			}
			echo '</td><td>';
			$this->render_category_select(
				(string) $service['category'],
				array(
					'data-bwcc-category-select' => '',
					'aria-label'                => __( 'Category', 'beziworld-cookie-consent' ),
				)
			);
			echo '</td>';
			echo '<td>';
			$names = array_map(
				static function ( $cookie ) {
					return (string) $cookie['name'];
				},
				(array) $service['cookies']
			);
			$names = array_merge( $names, array_map( 'strval', (array) $service['storage'] ) );
			if ( array() === $names ) {
				echo '<span class="bwcc-muted">' . esc_html__( 'none', 'beziworld-cookie-consent' ) . '</span>';
			} else {
				echo '<details><summary>' . esc_html( (string) count( $names ) ) . '</summary><ul class="bwcc-cookie-list">';
				foreach ( (array) $service['cookies'] as $cookie ) {
					echo '<li><code>' . esc_html( (string) $cookie['name'] ) . '</code> <span class="bwcc-muted">' . esc_html( (string) $cookie['duration'] ) . '</span></li>';
				}
				foreach ( (array) $service['storage'] as $key ) {
					echo '<li><code>' . esc_html( (string) $key ) . '</code> <span class="bwcc-muted">' . esc_html__( 'storage', 'beziworld-cookie-consent' ) . '</span></li>';
				}
				echo '</ul></details>';
			}
			echo '</td><td>' . esc_html( implode( ' · ', array_map( array( $this, 'short_url' ), array_slice( (array) $service['pages'], 0, 3 ) ) ) ) . '</td>';
			echo '<td><label class="bw-switch"><input type="checkbox" data-bwcc-visible' . checked( 'ignored' !== $service['status'], true, false ) . ' aria-label="' . esc_attr__( 'Show in the banner and the declaration', 'beziworld-cookie-consent' ) . '"><span class="bw-switch__track" aria-hidden="true"></span></label></td>';
			echo '<td>';
			if ( 'builtin' !== $service['source'] || ! in_array( $id, array( 'beziworld-cookie-consent', 'wordpress' ), true ) ) {
				Actions::open( 'delete_service', 'bwcc-inline-form' );
				echo '<input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '"><button type="submit" class="bw-btn bw-btn--sm bw-btn--ghost" aria-label="' . esc_attr( sprintf( /* translators: %s: service name. */ __( 'Remove %s', 'beziworld-cookie-consent' ), (string) $service['name'] ) ) . '">' . esc_html__( 'Remove', 'beziworld-cookie-consent' ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		Actions::open( 'mark_reviewed', 'bwcc-actions' );
		echo '<button type="submit" class="bw-btn bw-btn--sm">' . esc_html__( 'Mark everything as reviewed', 'beziworld-cookie-consent' ) . '</button></form>';
		$this->end();

		$this->card( __( 'Add a service', 'beziworld-cookie-consent' ), __( 'For services the scanner cannot see, for example scripts added only after a login or in a checkout step. URL patterns are blocked until consent to the chosen category.', 'beziworld-cookie-consent' ), __( 'Manual', 'beziworld-cookie-consent' ) );
		Actions::open( 'save_service', 'bwcc-service-form' );
		echo '<div class="bw-fields">';
		echo '<div class="bw-field"><label class="bw-field__label" for="bwcc-s-name">' . esc_html__( 'Name', 'beziworld-cookie-consent' ) . '</label><input class="bw-input" id="bwcc-s-name" name="name" required></div>';
		echo '<div class="bw-field"><label class="bw-field__label" for="bwcc-s-provider">' . esc_html__( 'Provider', 'beziworld-cookie-consent' ) . '</label><input class="bw-input" id="bwcc-s-provider" name="provider"></div>';
		echo '<div class="bw-field"><label class="bw-field__label" for="bwcc-s-category">' . esc_html__( 'Category', 'beziworld-cookie-consent' ) . '</label>';
		$this->render_category_select(
			'marketing',
			array(
				'id'   => 'bwcc-s-category',
				'name' => 'category',
			)
		);
		echo '</div>';
		echo '<div class="bw-field"><label class="bw-field__label" for="bwcc-s-country">' . esc_html__( 'Countries of processing', 'beziworld-cookie-consent' ) . '</label><input class="bw-input" id="bwcc-s-country" name="country" placeholder="US, IE"></div>';
		echo '<div class="bw-field bw-field--wide"><label class="bw-field__label" for="bwcc-s-privacy">' . esc_html__( 'Privacy policy URL of the provider', 'beziworld-cookie-consent' ) . '</label><input class="bw-input" type="url" id="bwcc-s-privacy" name="privacy"></div>';
		echo '<div class="bw-field bw-field--wide"><label class="bw-field__label" for="bwcc-s-desc">' . esc_html__( 'Purpose', 'beziworld-cookie-consent' ) . '</label><textarea class="bw-textarea" id="bwcc-s-desc" name="description" rows="2"></textarea></div>';
		echo '<div class="bw-field bw-field--wide"><label class="bw-field__label" for="bwcc-s-hosts">' . esc_html__( 'URL patterns to block, one per line', 'beziworld-cookie-consent' ) . '</label><textarea class="bw-textarea" id="bwcc-s-hosts" name="hosts" rows="3" placeholder="widget.example.com&#10;example.net/pixel.js"></textarea></div>';
		echo '<div class="bw-field bw-field--wide"><label class="bw-field__label" for="bwcc-s-cookies">' . esc_html__( 'Cookies, one per line: name | lifetime | purpose', 'beziworld-cookie-consent' ) . '</label><textarea class="bw-textarea" id="bwcc-s-cookies" name="cookies" rows="3" placeholder="_example_id | 1 year | Visitor identifier"></textarea></div>';
		echo '</div>';
		echo '<div class="bw-savebar"><button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Add the service', 'beziworld-cookie-consent' ) . '</button></div></form>';
		$this->end();
	}
}
