<?php
/**
 * Tools tab.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin\Tabs;

use Beziworld\CookieConsent\Admin\Actions;
use Beziworld\CookieConsent\Admin\AdminPage;
use Beziworld\CookieConsent\Diagnostics\Diagnostics;
use Beziworld\CookieConsent\Privacy\LocalFonts;
use Beziworld\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Diagnostics, local Google Fonts, asking again for consent, configuration
 * transfer, cache instructions, shortcodes and multisite.
 */
class ToolsTab extends Tab {

	/**
	 * Renders the tab.
	 */
	public function render(): void {
		$sections = array(
			'diagnostics' => __( 'Diagnostics', 'beziworld-cookie-consent' ),
			'fonts'       => __( 'Local Google Fonts', 'beziworld-cookie-consent' ),
			'policy'      => __( 'Ask again for consent', 'beziworld-cookie-consent' ),
			'transfer'    => __( 'Export and import', 'beziworld-cookie-consent' ),
			'cache'       => __( 'Caching and optimisation', 'beziworld-cookie-consent' ),
			'embed'       => __( 'Shortcodes and blocks', 'beziworld-cookie-consent' ),
		);
		if ( is_multisite() && current_user_can( 'manage_network_options' ) && is_main_site() ) {
			$sections['network'] = __( 'Multisite', 'beziworld-cookie-consent' );
		}
		$current = $this->section( $sections );
		echo '<div class="bw-split">';
		$this->split_nav( 'tools', $sections, $current );
		echo '<div class="bw-split__content">';
		$method = 'section_' . $current;
		$this->$method();
		echo '</div></div>';
	}

	/**
	 * Diagnostics.
	 */
	protected function section_diagnostics(): void {
		$this->card( __( 'Environment', 'beziworld-cookie-consent' ), __( 'Checks that need no network request.', 'beziworld-cookie-consent' ), __( 'Diagnostics', 'beziworld-cookie-consent' ) );
		$this->checks( $this->plugin->get( 'diagnostics' )->environment() );
		$this->end();
		( new ScannerTab( $this->plugin ) )->pre_consent();
	}

	/**
	 * Local Google Fonts.
	 */
	protected function section_fonts(): void {
		$fonts = $this->plugin->get( 'fonts' );
		$state = $this->plugin->get( 'scanner' )->state();
		$found = (array) ( $state['summary']['fonts'] ?? array() );
		$this->card( __( 'Host Google Fonts locally', 'beziworld-cookie-consent' ), __( 'Loading fonts from fonts.googleapis.com sends every visitor IP address to Google; a German court found this unlawful without consent (LG München I, 3 O 17493/20). The tool downloads the stylesheet and the WOFF2 files to this site once; links to Google are then replaced automatically.', 'beziworld-cookie-consent' ), __( 'Privacy', 'beziworld-cookie-consent' ) );
		$local = $fonts->all();
		if ( array() !== $local ) {
			echo '<ul class="bwcc-list">';
			foreach ( $local as $item ) {
				echo '<li>';
				$this->render_badge( __( 'Local', 'beziworld-cookie-consent' ), 'ok' );
				echo ' <code class="bwcc-ellipsis">' . esc_html( (string) $item['source'] ) . '</code> <span class="bwcc-muted">' . esc_html( sprintf( /* translators: %d: number of files. */ _n( '%d file', '%d files', (int) $item['files'], 'beziworld-cookie-consent' ), (int) $item['files'] ) ) . '</span></li>';
			}
			echo '</ul>';
		}
		$queued = array();
		foreach ( $fonts->pending() as $key => $item ) {
			$queued[ $key ] = (int) $item['tries'] >= LocalFonts::MAX_TRIES ? 'failed' : 'queued';
			$found[]        = (string) $item['url'];
		}
		$pending = array();
		foreach ( $found as $url ) {
			if ( '' === $fonts->local_url( (string) $url ) ) {
				$pending[ LocalFonts::key( (string) $url ) ] = (string) $url;
			}
		}
		if ( array() !== $pending ) {
			echo '<p><strong>' . esc_html__( 'Found on the site:', 'beziworld-cookie-consent' ) . '</strong></p><ul class="bwcc-list">';
			foreach ( $pending as $key => $url ) {
				echo '<li>';
				if ( 'queued' === ( $queued[ $key ] ?? '' ) ) {
					$this->render_badge( __( 'Downloading in the background', 'beziworld-cookie-consent' ), 'info' );
					echo ' ';
				} elseif ( 'failed' === ( $queued[ $key ] ?? '' ) ) {
					$this->render_badge( __( 'Download failed', 'beziworld-cookie-consent' ), 'warn' );
					echo ' ';
				}
				echo '<code class="bwcc-ellipsis">' . esc_html( (string) $url ) . '</code> <button type="button" class="bw-btn bw-btn--sm bw-btn--primary" data-bwcc-font="' . esc_attr( (string) $url ) . '">' . esc_html__( 'Host locally', 'beziworld-cookie-consent' ) . '</button></li>';
			}
			echo '</ul>';
		}
		echo '<p class="bwcc-font-form"><label class="bw-field__label" for="bwcc-font-url">' . esc_html__( 'Stylesheet URL', 'beziworld-cookie-consent' ) . '</label> <input type="url" class="bw-input" id="bwcc-font-url" placeholder="https://fonts.googleapis.com/css2?family=Inter:wght@400;700&amp;display=swap"> <button type="button" class="bw-btn" data-bwcc-font-manual>' . esc_html__( 'Host locally', 'beziworld-cookie-consent' ) . '</button></p>';
		echo '<p class="bwcc-muted" data-bwcc-font-status aria-live="polite"></p>';
		if ( array() !== $local ) {
			Actions::open( 'clear_fonts', 'bwcc-actions' );
			echo '<button type="submit" class="bw-btn bw-btn--sm bw-btn--ghost">' . esc_html__( 'Remove local copies', 'beziworld-cookie-consent' ) . '</button></form>';
		}
		$this->end();
	}

	/**
	 * Policy version.
	 */
	protected function section_policy(): void {
		$version = (int) $this->plugin->settings()->get( 'policy_version', 1 );
		$this->card( __( 'Ask every visitor again', 'beziworld-cookie-consent' ), __( 'Raise the policy version after a material change of your privacy or cookie policy. Every stored consent becomes outdated and visitors see the banner again. Consents also expire after the period of their legal preset and when a new service joins a category the visitor accepted.', 'beziworld-cookie-consent' ), __( 'Versions', 'beziworld-cookie-consent' ) );
		/* translators: %d: version number. */
		echo '<p>' . esc_html( sprintf( __( 'Current policy version: %d', 'beziworld-cookie-consent' ), $version ) ) . '</p>';
		Actions::open( 'reconsent' );
		echo '<button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Raise the version and ask again', 'beziworld-cookie-consent' ) . '</button></form>';
		$this->end();
	}

	/**
	 * Export and import.
	 */
	protected function section_transfer(): void {
		$this->card( __( 'Export the configuration', 'beziworld-cookie-consent' ), __( 'Settings and services as a JSON file, for a backup or another site. The consent log and the site secret are not included.', 'beziworld-cookie-consent' ), __( 'Transfer', 'beziworld-cookie-consent' ) );
		Actions::open( 'export_json' );
		echo '<button type="submit" class="bw-btn">' . esc_html__( 'Download JSON', 'beziworld-cookie-consent' ) . '</button></form>';
		$this->end();
		$this->card( __( 'Import a configuration', 'beziworld-cookie-consent' ), __( 'Replaces the settings and the services of this site.', 'beziworld-cookie-consent' ), __( 'Transfer', 'beziworld-cookie-consent' ) );
		Actions::open( 'import_json', 'bwcc-upload', true );
		$this->file_field( 'bwcc-import', 'bwcc_file', '.json,application/json', __( 'JSON file', 'beziworld-cookie-consent' ), __( 'Choose a JSON file', 'beziworld-cookie-consent' ) );
		echo '<p><button type="submit" class="bw-btn">' . esc_html__( 'Import', 'beziworld-cookie-consent' ) . '</button></p></form>';
		echo '<p class="bwcc-muted">' . esc_html__( 'WP-CLI: wp bwcc export --file=config.json and wp bwcc import config.json', 'beziworld-cookie-consent' ) . '</p>';
		$this->end();
	}

	/**
	 * Cache instructions.
	 */
	protected function section_cache(): void {
		$this->card( __( 'Caching and optimisation plugins', 'beziworld-cookie-consent' ), __( 'Pages contain the same HTML for every visitor, so full page caching (WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, Cloudflare APO) works without exceptions. Only JavaScript optimisation needs exclusions, and the plugin adds them itself where the cache plugin allows it.', 'beziworld-cookie-consent' ), __( 'Performance', 'beziworld-cookie-consent' ) );
		$automatic = Diagnostics::cache_plugins( true );
		$manual    = array_diff( Diagnostics::cache_plugins(), $automatic, array( 'WP Super Cache' ) );
		echo '<dl class="bwcc-dl"><dt>' . esc_html__( 'Excluded automatically', 'beziworld-cookie-consent' ) . '</dt><dd>';
		if ( array() !== $automatic ) {
			foreach ( $automatic as $name ) {
				$this->render_badge( $name, 'ok' );
				echo ' ';
			}
		} else {
			echo esc_html__( 'No supported cache plugin is active.', 'beziworld-cookie-consent' );
		}
		echo '<p class="bwcc-muted">' . esc_html__( 'Supported: WP Rocket, LiteSpeed Cache, W3 Total Cache, Autoptimize, SiteGround Optimizer, Breeze, Hummingbird and WP-Optimize.', 'beziworld-cookie-consent' ) . '</p></dd>';
		if ( array() !== $manual ) {
			echo '<dt>' . esc_html__( 'Needs manual exclusions', 'beziworld-cookie-consent' ) . '</dt><dd>';
			foreach ( $manual as $name ) {
				$this->render_badge( $name, 'warn' );
				echo ' ';
			}
			echo '</dd>';
		}
		echo '</dl>';
		echo '<ul class="bwcc-list">';
		echo '<li>' . esc_html__( 'In other optimisation plugins exclude "bwcc-head", "bwccConfig" and "beziworld-cookie-consent/assets/js/". The head script already carries data-no-optimize, data-no-defer, data-cfasync="false" and nowprocket.', 'beziworld-cookie-consent' ) . '</li>';
		echo '<li>' . esc_html__( 'Held-back scripts have type="text/plain" and data-bwcc-category; do not let optimisers change their type or move them.', 'beziworld-cookie-consent' ) . '</li>';
		echo '<li>' . esc_html__( 'Do not cache the REST routes /wp-json/bwcc/v1/geo and /wp-json/bwcc/v1/consent (they send no-cache headers; some CDNs need an extra rule).', 'beziworld-cookie-consent' ) . '</li>';
		echo '<li>' . esc_html__( 'The plugin clears the page cache of the supported plugins when its settings change. Clear other caches and the CDN yourself after changing the banner, the services or the policy version.', 'beziworld-cookie-consent' ) . '</li>';
		echo '<li>' . esc_html__( 'Region detection with a CDN header: let the CDN pass CF-IPCountry (Cloudflare) or CloudFront-Viewer-Country to WordPress; the geo endpoint reads it, the cached page does not need to vary.', 'beziworld-cookie-consent' ) . '</li>';
		echo '</ul>';
		$this->end();
	}

	/**
	 * Shortcodes and blocks.
	 */
	protected function section_embed(): void {
		$this->card( __( 'Shortcodes, blocks and links', 'beziworld-cookie-consent' ), '', __( 'Content', 'beziworld-cookie-consent' ) );
		$items = array(
			'[bwcc_cookie_declaration]'                   => __( 'Cookie declaration table generated from the scan (also as the "Cookie declaration" block).', 'beziworld-cookie-consent' ),
			'[bwcc_settings_link text="Cookie settings"]' => __( 'Link that reopens the settings (also as a block). In menus add a custom link with the URL #bwcc-settings.', 'beziworld-cookie-consent' ),
			'[bwcc_privacy_choices]'                      => __( '"Your Privacy Choices" link with the official icon, visible only in US opt-out regions.', 'beziworld-cookie-consent' ),
			'[bwcc_block category="marketing" embed="https://youtu.be/…"]…[/bwcc_block]' => __( 'Text and images shown only after consent to a category, optionally with a YouTube, Vimeo or Google Maps embed built from its URL (also as the "Consent gate" block). Scripts, iframes and custom HTML are removed.', 'beziworld-cookie-consent' ),
			'<script data-bwcc-category="statistics">'    => __( 'Manual blocking for developers: a script or iframe that is already in your theme markup and carries this attribute waits for the category. The plugin never stores script code.', 'beziworld-cookie-consent' ),
			'data-bwcc-ignore'                            => __( 'Attribute that keeps a script or iframe out of the automatic blocking.', 'beziworld-cookie-consent' ),
		);
		echo '<dl class="bwcc-dl bwcc-dl--code">';
		foreach ( $items as $code => $text ) {
			echo '<dt><code>' . esc_html( $code ) . '</code></dt><dd>' . esc_html( $text ) . '</dd>';
		}
		echo '</dl>';
		echo '<p class="bwcc-muted">' . esc_html__( 'JavaScript API: window.bwcc.getConsent(), setConsent(), open(), onChange(); events bwcc:ready and bwcc:consent. Templates can be overridden in yourtheme/beziworld-cookie-consent/. See docs/developers.md in the plugin folder.', 'beziworld-cookie-consent' ) . '</p>';
		$this->end();
	}

	/**
	 * Multisite.
	 */
	protected function section_network(): void {
		$shared = (bool) get_site_option( Settings::NETWORK_OPTION, false );
		$this->card( __( 'Settings on the network', 'beziworld-cookie-consent' ), __( 'By default every site has its own settings, services and consent log. Shared mode makes every site use the settings of the main site; services and logs stay per site.', 'beziworld-cookie-consent' ), __( 'Multisite', 'beziworld-cookie-consent' ) );
		Actions::open( 'network' );
		echo '<p><label class="bw-switch"><input type="checkbox" name="shared" value="1"' . checked( $shared, true, false ) . '><span class="bw-switch__track" aria-hidden="true"></span><span>' . esc_html__( 'Share the settings of the main site', 'beziworld-cookie-consent' ) . '</span></label></p>';
		echo '<p><button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Save', 'beziworld-cookie-consent' ) . '</button> <a class="bw-btn bw-btn--ghost" href="' . esc_url( AdminPage::url( 'tools' ) ) . '">' . esc_html__( 'Cancel', 'beziworld-cookie-consent' ) . '</a></p></form>';
		$this->end();
	}
}
