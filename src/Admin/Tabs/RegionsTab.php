<?php
/**
 * Regions tab.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin\Tabs;

use Beziworld\CookieConsent\Admin\Actions;
use Beziworld\CookieConsent\Admin\Fields;
use Beziworld\CookieConsent\Geo\MmdbGeoProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Legal presets per region, region detection without external services and
 * the optional local MMDB database.
 */
class RegionsTab extends Tab {

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		$presets  = $this->plugin->get( 'presets' )->all();
		$settings = $this->plugin->settings();
		$expiry   = (array) $settings->get( 'preset_expiry', array() );
		$models   = array(
			'opt-in'  => array( __( 'Opt-in', 'beziworld-cookie-consent' ), 'danger' ),
			'opt-out' => array( __( 'Opt-out', 'beziworld-cookie-consent' ), 'warn' ),
			'notice'  => array( __( 'Notice', 'beziworld-cookie-consent' ), 'info' ),
		);
		$gpc      = array(
			'optout'           => __( 'Opt-out of sale, sharing, targeted ads', 'beziworld-cookie-consent' ),
			'reject_marketing' => __( 'Marketing off by default', 'beziworld-cookie-consent' ),
			'ignore'           => __( 'Not applied', 'beziworld-cookie-consent' ),
		);

		echo '<div class="bwcc-grid bwcc-grid--wide">';
		$this->card( __( 'Region detection', 'beziworld-cookie-consent' ), __( 'The page HTML is the same for everyone. The browser asks a small, never-cached endpoint for the region (CDN headers or the local database) and stores it in a session cookie. Until the answer arrives, and whenever the region is unknown, the strictest preset applies. The device time zone can only make the rules stricter.', 'beziworld-cookie-consent' ), __( 'Geolocation', 'beziworld-cookie-consent' ) );
		$keys = Fields::section_keys( 'regions' );
		Fields::open_form( 'regions', $keys );
		Fields::table( $keys );
		Fields::close_form();
		$this->end();

		$geo = $this->plugin->get( 'geo' );
		$now = $geo->locate();
		$this->card( __( 'Local geolocation database', 'beziworld-cookie-consent' ), __( 'Optional. Upload a GeoLite2 Country or City, GeoIP2 or IP2Location file in MMDB format; it is read by the plugin itself, no extension or service is needed. A City database also gives US states and Canadian provinces.', 'beziworld-cookie-consent' ), __( 'MMDB', 'beziworld-cookie-consent' ) );
		$mmdb = $geo->providers()['mmdb'] ?? null;
		if ( $mmdb instanceof MmdbGeoProvider && $mmdb->available() && $mmdb->reader() ) {
			$meta = $mmdb->reader()->metadata();
			echo '<p>';
			$this->render_badge( __( 'Loaded', 'beziworld-cookie-consent' ), 'ok' );
			echo ' <code>' . esc_html( (string) ( $meta['database_type'] ?? '' ) ) . '</code> ' . esc_html( isset( $meta['build_epoch'] ) ? wp_date( (string) get_option( 'date_format' ), (int) $meta['build_epoch'] ) : '' ) . '</p>';
			Actions::open( 'delete_mmdb' );
			echo '<button type="submit" class="bw-btn bw-btn--sm bw-btn--ghost">' . esc_html__( 'Remove the database', 'beziworld-cookie-consent' ) . '</button></form>';
		} else {
			Actions::open( 'upload_mmdb', 'bwcc-upload', true );
			$this->file_field( 'bwcc-mmdb', 'bwcc_mmdb', '.mmdb', __( 'MMDB file', 'beziworld-cookie-consent' ), __( 'Choose an MMDB file', 'beziworld-cookie-consent' ) );
			echo '<p><button type="submit" class="bw-btn">' . esc_html__( 'Upload', 'beziworld-cookie-consent' ) . '</button></p></form>';
		}
		echo '<p class="bwcc-muted">' . esc_html(
			'' !== $now['code']
				/* translators: 1: region code, 2: source. */
				? sprintf( __( 'Your current request: %1$s (from %2$s).', 'beziworld-cookie-consent' ), $now['code'], $now['source'] )
				: __( 'Your current request: region unknown, the strictest preset applies.', 'beziworld-cookie-consent' )
		) . '</p>';
		$this->end();
		echo '</div>';

		$this->card( __( 'Legal presets', 'beziworld-cookie-consent' ), __( 'Each region gets the rules of its law. Opt-in: nothing optional before consent, "Reject all" on the first layer. Opt-out: optional cookies run until the visitor objects, with "Do Not Sell or Share" and Global Privacy Control honoured. Notice: information only. You can shorten or lengthen the time after which visitors are asked again. This is not legal advice.', 'beziworld-cookie-consent' ), __( 'Law', 'beziworld-cookie-consent' ) );
		Fields::open_form( 'regions', array( 'preset_expiry' ) );
		echo '<div class="bw-table-wrap"><table class="bw-table bwcc-presets"><thead><tr><th scope="col">' . esc_html__( 'Preset', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Model', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Regions', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Ask again after', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Global Privacy Control', 'beziworld-cookie-consent' ) . '</th><th scope="col">' . esc_html__( 'Law and sources', 'beziworld-cookie-consent' ) . '</th></tr></thead><tbody>';
		$labels = $this->plugin->get( 'categories' )->labels();
		foreach ( $presets as $id => $preset ) {
			$data  = $preset->to_array();
			$model = $models[ $preset->model() ] ?? array( $preset->model(), 'info' );
			echo '<tr><td><strong>' . esc_html( $preset->label() ) . '</strong><div class="bwcc-muted"><code>' . esc_html( (string) $id ) . '</code></div></td>';
			echo '<td>';
			$this->render_badge( $model[0], $model[1] );
			if ( array() !== $preset->optout_categories() && 'opt-in' === $preset->model() ) {
				/* translators: %s: categories. */
				echo '<div class="bwcc-muted">' . esc_html( sprintf( __( 'Objection-based: %s', 'beziworld-cookie-consent' ), implode( ', ', array_map( static function ( $category ) use ( $labels ) { return (string) ( $labels[ $category ] ?? $category ); }, $preset->optout_categories() ) ) ) ) . '</div>';
			}
			if ( $preset->privacy_choices_link() ) {
				echo '<div class="bwcc-muted">' . esc_html__( '"Your Privacy Choices" link', 'beziworld-cookie-consent' ) . '</div>';
			}
			echo '</td>';
			$regions = $preset->regions();
			echo '<td class="bwcc-regions">' . esc_html( array() === $regions ? __( 'Unknown region', 'beziworld-cookie-consent' ) : implode( ', ', $regions ) ) . '</td>';
			$value = (int) ( $expiry[ $id ] ?? $preset->expiry_months() );
			echo '<td><span class="bwcc-number"><input type="number" class="bw-input bw-input--num" min="1" max="24" name="bwcc[preset_expiry][' . esc_attr( (string) $id ) . ']" value="' . esc_attr( (string) $value ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: preset name. */ __( 'Months until %s visitors are asked again', 'beziworld-cookie-consent' ), $preset->label() ) ) . '"><span class="bwcc-suffix">' . esc_html__( 'months', 'beziworld-cookie-consent' ) . '</span></span></td>';
			echo '<td>' . esc_html( $gpc[ $preset->gpc() ] ?? $preset->gpc() ) . '</td>';
			echo '<td class="bwcc-law">' . esc_html( (string) $data['laws'] );
			foreach ( (array) $data['sources'] as $source ) {
				echo '<br><a href="' . esc_url( (string) $source ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) wp_parse_url( (string) $source, PHP_URL_HOST ) ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		Fields::close_form();
		$this->end();
	}
}
