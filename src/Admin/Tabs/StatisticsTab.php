<?php
/**
 * Statistics tab.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin\Tabs;

use Beziworld\CookieConsent\Admin\Actions;
use Beziworld\CookieConsent\Admin\AdminPage;
use Beziworld\CookieConsent\Admin\Fields;
use Beziworld\CookieConsent\Consent\Statistics;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the daily totals of decisions: outcomes, categories, time and regions.
 */
class StatisticsTab extends Tab {

	/**
	 * Lengths of the report in days.
	 */
	protected const RANGES = array( 7, 30, 90, 365 );

	/**
	 * Labels of the outcomes.
	 *
	 * @return array<string, string>
	 */
	public static function outcome_labels(): array {
		return array(
			'accepted' => __( 'Accepted all', 'beziworld-cookie-consent' ),
			'partial'  => __( 'Accepted some categories', 'beziworld-cookie-consent' ),
			'rejected' => __( 'Rejected all', 'beziworld-cookie-consent' ),
			'notice'   => __( 'Notice acknowledged', 'beziworld-cookie-consent' ),
		);
	}

	/**
	 * Percentage in the format of the site language.
	 *
	 * @param float $value Percentage.
	 */
	public static function percent( float $value ): string {
		return number_format_i18n( $value, floor( $value ) === $value ? 0 : 1 ) . '%';
	}

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only choice of the period.
		$days   = isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 30;
		$days   = in_array( $days, self::RANGES, true ) ? $days : 30;
		$report = $this->plugin->get( 'statistics' )->report( $days );

		$this->card( __( 'Consent statistics', 'beziworld-cookie-consent' ), __( 'Totals of decisions, counted on this server. They count decisions, not people: a visitor who changes the choice is counted again, and visitors who ignore the banner are not counted.', 'beziworld-cookie-consent' ), __( 'Statistics', 'beziworld-cookie-consent' ) );
		echo '<p class="bwcc-actions" role="group" aria-label="' . esc_attr__( 'Period', 'beziworld-cookie-consent' ) . '">';
		foreach ( self::RANGES as $range ) {
			echo '<a class="bw-btn bw-btn--sm' . ( $range === $days ? ' bw-btn--primary' : '' ) . '"' . ( $range === $days ? ' aria-current="true"' : '' ) . ' href="' . esc_url( AdminPage::url( 'statistics', array( 'days' => $range ) ) ) . '">';
			/* translators: %d: number of days. */
			echo esc_html( sprintf( _n( '%d day', '%d days', $range, 'beziworld-cookie-consent' ), $range ) ) . '</a> ';
		}
		echo '</p>';
		if ( ! $this->plugin->settings()->get( 'stats_enabled', true ) ) {
			echo '<div class="bw-notice bw-notice--info"><div class="bw-notice__body">' . esc_html__( 'Counting is off. The totals below stop at the day it was switched off.', 'beziworld-cookie-consent' ) . '</div></div>';
		}
		echo '<div class="bwcc-tiles">';
		$this->tile( __( 'Decisions', 'beziworld-cookie-consent' ), number_format_i18n( $report['total'] ) );
		foreach ( self::outcome_labels() as $outcome => $label ) {
			$count = (int) $report['outcomes'][ $outcome ];
			if ( 'notice' === $outcome ) {
				if ( $count > 0 ) {
					$this->tile( $label, number_format_i18n( $count ) );
				}
				continue;
			}
			$this->tile( $label, $report['choices'] > 0 ? self::percent( Statistics::share( $count, $report['choices'] ) ) : '0%', number_format_i18n( $count ) );
		}
		echo '</div>';
		$this->end();

		$labels = $this->plugin->get( 'categories' )->labels();
		$this->card( __( 'Consent by category', 'beziworld-cookie-consent' ), __( 'Share of decisions that allow the category. Acknowledged notices are left out, because they are not a choice.', 'beziworld-cookie-consent' ), __( 'Categories', 'beziworld-cookie-consent' ) );
		echo '<ul class="bwcc-bars">';
		foreach ( $report['categories'] as $category => $row ) {
			echo '<li><span>' . esc_html( $labels[ $category ] ?? $category ) . '</span><span class="bwcc-bar" aria-hidden="true"><span style="width:' . esc_attr( (string) round( $row['rate'] ) ) . '%"></span></span><strong>' . esc_html( self::percent( (float) $row['rate'] ) ) . '</strong></li>';
		}
		echo '</ul>';
		$this->end();

		$this->card( __( 'Decisions by region', 'beziworld-cookie-consent' ), '', __( 'Regions', 'beziworld-cookie-consent' ) );
		$rows = array();
		foreach ( array_slice( $report['regions'], 0, 30, true ) as $region => $counts ) {
			$rows[ 'XX' === (string) $region ? __( 'unknown', 'beziworld-cookie-consent' ) : (string) $region ] = $counts;
		}
		$this->table( __( 'Region', 'beziworld-cookie-consent' ), $rows );
		$this->end();

		$heads = array(
			7   => __( 'Day (UTC)', 'beziworld-cookie-consent' ),
			30  => __( 'Day (UTC)', 'beziworld-cookie-consent' ),
			90  => __( 'Week from', 'beziworld-cookie-consent' ),
			365 => __( 'Month', 'beziworld-cookie-consent' ),
		);
		$this->card( __( 'Decisions over time', 'beziworld-cookie-consent' ), '', __( 'Time', 'beziworld-cookie-consent' ) );
		$rows = array();
		foreach ( $report['periods'] as $period => $counts ) {
			$time = (int) strtotime( $period . ' 12:00:00 UTC' );
			$rows[ (string) wp_date( 365 === $days ? 'F Y' : (string) get_option( 'date_format' ), $time, new \DateTimeZone( 'UTC' ) ) ] = $counts;
		}
		$this->table( $heads[ $days ], $rows );
		$this->end();

		$this->card( __( 'Statistics settings', 'beziworld-cookie-consent' ), '', __( 'Settings', 'beziworld-cookie-consent' ) );
		$keys = Fields::section_keys( 'statistics' );
		Fields::open_form( 'statistics', $keys );
		Fields::table( $keys );
		Fields::close_form();
		Actions::open( 'reset_stats', 'bwcc-actions' );
		echo '<button type="submit" class="bw-btn bw-btn--sm bw-btn--ghost" data-bwcc-confirm="' . esc_attr__( 'Delete all totals? This cannot be undone. The consent log stays.', 'beziworld-cookie-consent' ) . '">' . esc_html__( 'Delete all totals', 'beziworld-cookie-consent' ) . '</button></form>';
		$this->end();
	}

	/**
	 * Prints one number with its label.
	 *
	 * @param string $label Label.
	 * @param string $value Main value.
	 * @param string $note  Second value.
	 */
	protected function tile( string $label, string $value, string $note = '' ): void {
		echo '<div class="bwcc-tile"><span class="bwcc-tile__label">' . esc_html( $label ) . '</span><strong class="bwcc-tile__value">' . esc_html( $value ) . '</strong>';
		if ( '' !== $note ) {
			/* translators: %s: number of decisions. */
			echo '<span class="bwcc-muted">' . esc_html( sprintf( __( 'decisions: %s', 'beziworld-cookie-consent' ), $note ) ) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * Prints a table of outcomes with a bar for the share of "accept all".
	 *
	 * @param string                            $head Heading of the first column.
	 * @param array<string, array<string, int>> $rows Outcomes by row label.
	 */
	protected function table( string $head, array $rows ): void {
		echo '<div class="bw-table-wrap"><table class="bw-table bwcc-stats"><thead><tr><th scope="col">' . esc_html( $head ) . '</th><th scope="col">' . esc_html__( 'Decisions', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Accepted all', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Some', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Rejected all', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Acceptance rate', 'beziworld-cookie-consent' ) . '</th></tr></thead><tbody>';
		if ( array() === $rows ) {
			echo '<tr><td colspan="6" class="bwcc-muted">' . esc_html__( 'No decisions yet.', 'beziworld-cookie-consent' ) . '</td></tr>';
		}
		foreach ( $rows as $label => $counts ) {
			$rate = Statistics::share( (int) $counts['accepted'], array_sum( $counts ) - (int) $counts['notice'] );
			echo '<tr><th scope="row">' . esc_html( (string) $label ) . '</th><td>' . esc_html( number_format_i18n( array_sum( $counts ) ) ) . '</td><td>' . esc_html( number_format_i18n( $counts['accepted'] ) ) . '</td><td>' . esc_html( number_format_i18n( $counts['partial'] ) ) . '</td><td>' . esc_html( number_format_i18n( $counts['rejected'] ) ) . '</td>';
			echo '<td><span class="bwcc-rate"><span class="bwcc-bar" aria-hidden="true"><span style="width:' . esc_attr( (string) round( $rate ) ) . '%"></span></span> ' . esc_html( self::percent( $rate ) ) . '</span></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
