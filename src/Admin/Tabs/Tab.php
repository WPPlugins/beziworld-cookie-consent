<?php
/**
 * Base of the admin tabs.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin\Tabs;

use Beziworld\CookieConsent\Admin\AdminPage;
use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Shared helpers of the tabs: cards, badges, check lists and split navigation.
 */
abstract class Tab {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Creates the tab.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Renders the tab.
	 */
	abstract public function render(): void;

	/**
	 * Opens a card.
	 *
	 * @param string $title   Title.
	 * @param string $lead    Lead text.
	 * @param string $eyebrow Small label above the title.
	 * @param string $class   Extra class.
	 */
	protected function card( string $title, string $lead = '', string $eyebrow = '', string $class = '' ): void {
		echo '<section class="bw-card ' . esc_attr( $class ) . '">';
		if ( '' !== $eyebrow ) {
			echo '<p class="bw-eyebrow">' . esc_html( $eyebrow ) . '</p>';
		}
		echo '<h2 class="bw-card__title">' . esc_html( $title ) . '</h2>';
		if ( '' !== $lead ) {
			echo '<p class="bw-card__lead">' . esc_html( $lead ) . '</p>';
		}
	}

	/**
	 * Closes a card.
	 */
	protected function end(): void {
		echo '</section>';
	}

	/**
	 * Prints a file field drawn as a translated button.
	 *
	 * The native control stays in the markup for the keyboard and assistive
	 * technology, but its browser-language "Choose File" text is not shown.
	 *
	 * @param string $id     Field id.
	 * @param string $name   Field name.
	 * @param string $accept Accepted types.
	 * @param string $label  Field label.
	 * @param string $button Button text.
	 */
	protected function file_field( string $id, string $name, string $accept, string $label, string $button ): void {
		echo '<div class="bwcc-file-field"><span class="bw-field__label">' . esc_html( $label ) . '</span><span class="bwcc-file">';
		echo '<input type="file" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" accept="' . esc_attr( $accept ) . '" required class="bwcc-file__input">';
		echo '<label for="' . esc_attr( $id ) . '" class="bw-btn bwcc-file__button">' . esc_html( $button ) . '</label>';
		echo '<span class="bwcc-file__name" data-bwcc-file-name>' . esc_html__( 'No file chosen', 'beziworld-cookie-consent' ) . '</span>';
		echo '</span></div>';
	}

	/**
	 * Prints a badge, escaping the kind and the text on output.
	 *
	 * @param string $text Text.
	 * @param string $kind ok, warn, danger or info.
	 */
	protected function render_badge( string $text, string $kind = 'info' ): void {
		echo '<span class="bw-badge bw-badge--' . esc_attr( $kind ) . '">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Badge kind of a category.
	 *
	 * @param string $category Category id.
	 */
	protected function category_kind( string $category ): string {
		$kinds = array(
			'necessary'    => 'ok',
			'preferences'  => 'info',
			'statistics'   => 'warn',
			'marketing'    => 'danger',
			'unclassified' => 'warn',
		);
		return $kinds[ $category ] ?? 'info';
	}

	/**
	 * Prints a list of checks with OK / fix status and action links.
	 *
	 * @param array<int, array<string, mixed>> $checks Checks.
	 */
	protected function checks( array $checks ): void {
		$labels = array(
			'ok'   => __( 'OK', 'beziworld-cookie-consent' ),
			'fix'  => __( 'To fix', 'beziworld-cookie-consent' ),
			'warn' => __( 'Review', 'beziworld-cookie-consent' ),
			'info' => __( 'Info', 'beziworld-cookie-consent' ),
		);
		$kinds  = array(
			'ok'   => 'ok',
			'fix'  => 'danger',
			'warn' => 'warn',
			'info' => 'info',
		);
		usort(
			$checks,
			static function ( $a, $b ) {
				$order = array(
					'fix'  => 0,
					'warn' => 1,
					'info' => 2,
					'ok'   => 3,
				);
				return ( $order[ $a['status'] ] ?? 4 ) - ( $order[ $b['status'] ] ?? 4 );
			}
		);
		echo '<ul class="bwcc-checks">';
		foreach ( $checks as $check ) {
			$status = (string) $check['status'];
			echo '<li class="bwcc-check bwcc-check--' . esc_attr( $status ) . '">';
			echo '<span class="bw-badge bw-badge--' . esc_attr( $kinds[ $status ] ?? 'info' ) . '">' . esc_html( $labels[ $status ] ?? $status ) . '</span>';
			echo '<div class="bwcc-check__body"><strong>' . esc_html( (string) $check['title'] ) . '</strong>';
			if ( ! empty( $check['detail'] ) ) {
				echo '<p>' . esc_html( (string) $check['detail'] ) . '</p>';
			}
			if ( ! empty( $check['pages'] ) && count( (array) $check['pages'] ) > 0 && 'ok' !== $status ) {
				echo '<p class="bwcc-muted">' . esc_html( implode( ' · ', array_map( array( $this, 'short_url' ), (array) $check['pages'] ) ) ) . '</p>';
			}
			echo '</div>';
			if ( ! empty( $check['action'] ) && 'ok' !== $status ) {
				$external = 0 !== strpos( (string) $check['action'], admin_url() );
				echo '<a class="bw-btn bw-btn--sm" href="' . esc_url( (string) $check['action'] ) . '"' . ( $external ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . esc_html__( 'Fix', 'beziworld-cookie-consent' ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Path of a URL of the site for compact lists.
	 *
	 * @param string $url URL.
	 */
	public function short_url( string $url ): string {
		$home = untrailingslashit( home_url() );
		$path = 0 === strpos( $url, $home ) ? substr( $url, strlen( $home ) ) : $url;
		return '' === $path ? '/' : $path;
	}

	/**
	 * Vertical section navigation of a split layout.
	 *
	 * @param string                $tab      Tab id.
	 * @param array<string, string> $sections Section id => label.
	 * @param string                $current  Current section.
	 */
	protected function split_nav( string $tab, array $sections, string $current ): void {
		echo '<nav class="bw-split__nav" aria-label="' . esc_attr__( 'Sections', 'beziworld-cookie-consent' ) . '">';
		foreach ( $sections as $id => $label ) {
			printf(
				'<a href="%s"%s>%s</a>',
				esc_url( AdminPage::url( $tab, array( 'section' => $id ) ) ),
				$id === $current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
	}

	/**
	 * Current section of a split layout.
	 *
	 * @param array<string, string> $sections Sections.
	 */
	protected function section( array $sections ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Section selection only.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		return isset( $sections[ $section ] ) ? $section : (string) array_key_first( $sections );
	}

	/**
	 * Formats a time stamp in the site time zone.
	 *
	 * @param int $time Unix time.
	 */
	protected function date( int $time ): string {
		return $time > 0 ? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) : __( 'never', 'beziworld-cookie-consent' );
	}
}
