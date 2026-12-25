<?php
/**
 * Settings schema.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Describes every setting: type, default value, admin section and labels.
 *
 * Defaults are available without translations (defaults()), so the front end
 * never loads the labels. Add-ons add fields through the bwcc/settings/fields
 * filter; unknown keys are never stored.
 */
class Schema {

	/**
	 * Default values, without labels.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$defaults = array(
			// General.
			'enabled'                  => true,
			'blocking'                 => true,
			'blocking_mode'            => 'safe',
			'dynamic_blocking'         => true,
			'allow_hosts'              => '',
			'policy_version'           => 1,
			'reconsent_new_services'   => true,
			'cookie_domain'            => '',
			'hide_for_bots'            => true,
			// Banner layout.
			'layout'                   => 'bar',
			'bar_position'             => 'bottom',
			'corner_position'          => 'right',
			'theme'                    => 'auto',
			'colors'                   => 'theme',
			'color_accent'             => '#0b6e6f',
			'color_background'         => '#ffffff',
			'color_text'               => '#1d2327',
			'radius'                   => 12,
			'show_reopen'              => true,
			'reopen_position'          => 'left',
			'close_button'             => false,
			'scroll_lock'              => false,
			// Texts; empty means the translated default for the legal model.
			'text_title'               => '',
			'text_message'             => '',
			'text_optout_message'      => '',
			'text_notice_message'      => '',
			'text_accept'              => '',
			'text_reject'              => '',
			'text_settings'            => '',
			'text_save'                => '',
			'privacy_page'             => 0,
			'declaration_page'         => 0,
			// Regions.
			'geo_mode'                 => 'browser',
			'default_preset'           => 'eu_gdpr',
			'geo_headers'              => "CF-IPCountry\nCF-Region-Code\nCloudFront-Viewer-Country\nCloudFront-Viewer-Country-Region\nX-Country-Code\nX-Vercel-IP-Country\nX-Vercel-IP-Country-Region\nFastly-Client-Country\nX-Geo-Country\nX-Akamai-Edgescape",
			'mmdb_file'                => '',
			'region_overrides'         => '',
			'preset_expiry'            => array(),
			'gpc_optin_marketing'      => true,
			'heuristics_tighten'       => true,
			// Google and integrations.
			'cm_enabled'               => true,
			'cm_mode'                  => 'basic',
			'cm_wait'                  => 500,
			'cm_ads_redaction'         => true,
			'cm_url_passthrough'       => false,
			'cm_region_defaults'       => true,
			'gtm_id'                   => '',
			'wp_consent_api'           => true,
			'adapter_uet'              => true,
			'adapter_clarity'          => true,
			'adapter_meta'             => true,
			'adapter_tiktok'           => true,
			'adapter_matomo'           => true,
			'adapter_hotjar'           => true,
			'wc_attribution_category'  => 'statistics',
			// Privacy hardening.
			'disable_emoji'            => true,
			'gravatar'                 => 'consent',
			'local_fonts'              => false,
			'download_thumbnails'      => false,
			// Scanner.
			'scan_limit'               => 25,
			'scan_batch'               => 3,
			'scan_schedule'            => 'weekly',
			'beacon_admin'             => true,
			'beacon_sample'            => 0,
			'notify_new'               => true,
			'notify_email'             => false,
			// Consent log.
			'log_enabled'              => true,
			'log_retention_months'     => 24,
			'rate_limit'               => 20,
			// Visitors behind a proxy.
			'proxy_mode'               => 'off',
			'trusted_proxies'          => '',
			'proxy_header'             => 'x-forwarded-for',
			// Aggregate statistics.
			'stats_enabled'            => true,
			// Housekeeping.
			'delete_on_uninstall'      => false,
			'wizard_done'              => false,
		);

		/**
		 * Filters the default settings.
		 *
		 * @param array<string, mixed> $defaults Defaults by key.
		 */
		return (array) apply_filters( 'bwcc/settings/defaults', $defaults );
	}

	/**
	 * Field definitions with labels, for the admin screens and sanitising.
	 *
	 * Types: bool, text, textarea, int, select, color, page, map.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields(): array {
		$layouts = array(
			'bar'    => __( 'Bar', 'beziworld-cookie-consent' ),
			'corner' => __( 'Box in a corner', 'beziworld-cookie-consent' ),
			'modal'  => __( 'Centred dialog', 'beziworld-cookie-consent' ),
		);

		$fields = array(
			'enabled'                 => array(
				'type'        => 'bool',
				'section'     => 'general',
				'label'       => __( 'Consent banner', 'beziworld-cookie-consent' ),
				'description' => __( 'Shows the banner and the preference centre to visitors.', 'beziworld-cookie-consent' ),
			),
			'blocking'                => array(
				'type'        => 'bool',
				'section'     => 'general',
				'label'       => __( 'Block before consent', 'beziworld-cookie-consent' ),
				'description' => __( 'Rewrites scripts, iframes and pixels of known services in the page HTML so they wait for consent. The HTML is the same for every visitor, so page caching keeps working.', 'beziworld-cookie-consent' ),
			),
			'blocking_mode'           => array(
				'type'        => 'select',
				'section'     => 'general',
				'label'       => __( 'Unknown external scripts', 'beziworld-cookie-consent' ),
				'options'     => array(
					'safe'   => __( 'Safe: report them for review, do not block', 'beziworld-cookie-consent' ),
					'strict' => __( 'Strict: block every unknown script from another domain', 'beziworld-cookie-consent' ),
				),
				'description' => __( 'Scripts of WordPress, the theme and plugins served from this domain are never blocked unless they match a tracking signature.', 'beziworld-cookie-consent' ),
			),
			'dynamic_blocking'        => array(
				'type'        => 'bool',
				'section'     => 'general',
				'label'       => __( 'Block injected scripts', 'beziworld-cookie-consent' ),
				'description' => __( 'Also holds back scripts and iframes that other scripts add to the page later.', 'beziworld-cookie-consent' ),
			),
			'allow_hosts'             => array(
				'type'        => 'textarea',
				'section'     => 'general',
				'label'       => __( 'Never block', 'beziworld-cookie-consent' ),
				'description' => __( 'One host or URL fragment per line, for example cdn.example.com.', 'beziworld-cookie-consent' ),
			),
			'reconsent_new_services'  => array(
				'type'        => 'bool',
				'section'     => 'general',
				'label'       => __( 'Ask again for new services', 'beziworld-cookie-consent' ),
				'description' => __( 'Shows the banner again when a service is added to a category the visitor accepted.', 'beziworld-cookie-consent' ),
			),
			'cookie_domain'           => array(
				'type'        => 'domain',
				'section'     => 'general',
				'label'       => __( 'Consent cookie domain', 'beziworld-cookie-consent' ),
				'placeholder' => '.example.com',
				'description' => __( 'Leave empty for this host only. Enter the parent domain to share the consent between subdomains.', 'beziworld-cookie-consent' ),
			),
			'hide_for_bots'           => array(
				'type'        => 'bool',
				'section'     => 'general',
				'label'       => __( 'Hide the banner from search engine crawlers', 'beziworld-cookie-consent' ),
				'description' => __( 'Only the banner is hidden; the page content stays the same for crawlers and visitors.', 'beziworld-cookie-consent' ),
			),
			'layout'                  => array(
				'type'    => 'select',
				'section' => 'layout',
				'label'   => __( 'Layout', 'beziworld-cookie-consent' ),
				'options' => $layouts,
			),
			'bar_position'            => array(
				'type'    => 'select',
				'section' => 'layout',
				'label'   => __( 'Bar position', 'beziworld-cookie-consent' ),
				'options' => array(
					'bottom' => __( 'Bottom', 'beziworld-cookie-consent' ),
					'top'    => __( 'Top', 'beziworld-cookie-consent' ),
				),
			),
			'corner_position'         => array(
				'type'    => 'select',
				'section' => 'layout',
				'label'   => __( 'Corner', 'beziworld-cookie-consent' ),
				'options' => array(
					'right' => __( 'Bottom right', 'beziworld-cookie-consent' ),
					'left'  => __( 'Bottom left', 'beziworld-cookie-consent' ),
				),
			),
			'theme'                   => array(
				'type'    => 'select',
				'section' => 'layout',
				'label'   => __( 'Colour scheme', 'beziworld-cookie-consent' ),
				'options' => array(
					'auto'  => __( 'Auto (follows the device)', 'beziworld-cookie-consent' ),
					'light' => __( 'Light', 'beziworld-cookie-consent' ),
					'dark'  => __( 'Dark', 'beziworld-cookie-consent' ),
				),
			),
			'colors'                  => array(
				'type'        => 'select',
				'section'     => 'layout',
				'label'       => __( 'Colours', 'beziworld-cookie-consent' ),
				'options'     => array(
					'theme'  => __( 'From the theme (theme.json presets)', 'beziworld-cookie-consent' ),
					'custom' => __( 'Custom', 'beziworld-cookie-consent' ),
				),
				'description' => __( 'Theme colours are used through CSS custom properties with accessible fallbacks.', 'beziworld-cookie-consent' ),
			),
			'color_accent'            => array(
				'type'    => 'color',
				'section' => 'layout',
				'label'   => __( 'Button colour', 'beziworld-cookie-consent' ),
			),
			'color_background'        => array(
				'type'    => 'color',
				'section' => 'layout',
				'label'   => __( 'Background', 'beziworld-cookie-consent' ),
			),
			'color_text'              => array(
				'type'    => 'color',
				'section' => 'layout',
				'label'   => __( 'Text', 'beziworld-cookie-consent' ),
			),
			'radius'                  => array(
				'type'    => 'int',
				'section' => 'layout',
				'label'   => __( 'Corner radius', 'beziworld-cookie-consent' ),
				'min'     => 0,
				'max'     => 32,
				'suffix'  => 'px',
			),
			'show_reopen'             => array(
				'type'        => 'bool',
				'section'     => 'layout',
				'label'       => __( 'Floating settings button', 'beziworld-cookie-consent' ),
				'description' => __( 'A small, permanent button that reopens the preferences, so consent is as easy to withdraw as to give.', 'beziworld-cookie-consent' ),
			),
			'reopen_position'         => array(
				'type'    => 'select',
				'section' => 'layout',
				'label'   => __( 'Settings button position', 'beziworld-cookie-consent' ),
				'options' => array(
					'left'  => __( 'Bottom left', 'beziworld-cookie-consent' ),
					'right' => __( 'Bottom right', 'beziworld-cookie-consent' ),
				),
			),
			'close_button'            => array(
				'type'        => 'bool',
				'section'     => 'layout',
				'label'       => __( 'Close button', 'beziworld-cookie-consent' ),
				'description' => __( 'Closing the banner counts as rejecting optional cookies (CNIL).', 'beziworld-cookie-consent' ),
			),
			'scroll_lock'             => array(
				'type'        => 'bool',
				'section'     => 'layout',
				'label'       => __( 'Lock scrolling in the dialog layout', 'beziworld-cookie-consent' ),
				'description' => __( 'Off by default: visitors can read the page before deciding.', 'beziworld-cookie-consent' ),
			),
			'text_title'              => array(
				'type'    => 'text',
				'section' => 'texts',
				'label'   => __( 'Title', 'beziworld-cookie-consent' ),
			),
			'text_message'            => array(
				'type'    => 'textarea',
				'section' => 'texts',
				'label'   => __( 'Message (consent regions)', 'beziworld-cookie-consent' ),
			),
			'text_optout_message'     => array(
				'type'    => 'textarea',
				'section' => 'texts',
				'label'   => __( 'Message (opt-out regions, for example California)', 'beziworld-cookie-consent' ),
			),
			'text_notice_message'     => array(
				'type'    => 'textarea',
				'section' => 'texts',
				'label'   => __( 'Message (notice-only regions)', 'beziworld-cookie-consent' ),
			),
			'text_accept'             => array(
				'type'    => 'text',
				'section' => 'texts',
				'label'   => __( 'Accept button', 'beziworld-cookie-consent' ),
			),
			'text_reject'             => array(
				'type'    => 'text',
				'section' => 'texts',
				'label'   => __( 'Reject button', 'beziworld-cookie-consent' ),
			),
			'text_settings'           => array(
				'type'    => 'text',
				'section' => 'texts',
				'label'   => __( 'Settings button', 'beziworld-cookie-consent' ),
			),
			'text_save'               => array(
				'type'    => 'text',
				'section' => 'texts',
				'label'   => __( 'Save button', 'beziworld-cookie-consent' ),
			),
			'privacy_page'            => array(
				'type'    => 'page',
				'section' => 'texts',
				'label'   => __( 'Privacy policy page', 'beziworld-cookie-consent' ),
			),
			'declaration_page'        => array(
				'type'        => 'page',
				'section'     => 'texts',
				'label'       => __( 'Cookie declaration page', 'beziworld-cookie-consent' ),
				'description' => __( 'A page with the [bwcc_cookie_declaration] shortcode or the Cookie declaration block.', 'beziworld-cookie-consent' ),
			),
			'geo_mode'                => array(
				'type'        => 'select',
				'section'     => 'regions',
				'label'       => __( 'Region detection', 'beziworld-cookie-consent' ),
				'options'     => array(
					'browser' => __( 'In the browser (works with full page caching)', 'beziworld-cookie-consent' ),
					'server'  => __( 'In the page HTML (only without page caching)', 'beziworld-cookie-consent' ),
					'off'     => __( 'Off: one legal preset everywhere', 'beziworld-cookie-consent' ),
				),
				'description' => __( 'Until the region is known, and whenever it cannot be detected, the strictest preset (opt-in) applies.', 'beziworld-cookie-consent' ),
			),
			'default_preset'          => array(
				'type'        => 'preset',
				'section'     => 'regions',
				'label'       => __( 'Preset when detection is off', 'beziworld-cookie-consent' ),
			),
			'geo_headers'             => array(
				'type'        => 'textarea',
				'section'     => 'regions',
				'label'       => __( 'Country headers', 'beziworld-cookie-consent' ),
				'description' => __( 'Request headers set by your CDN or proxy, checked in this order. One per line.', 'beziworld-cookie-consent' ),
			),
			'region_overrides'        => array(
				'type'        => 'textarea',
				'section'     => 'regions',
				'label'       => __( 'Region overrides', 'beziworld-cookie-consent' ),
				'placeholder' => "SG=eu_gdpr\nUS-WA=us_states",
				'description' => __( 'One per line: country or subdivision code, equals sign, preset id. An override can only make the rules stricter than the built-in mapping when "Never weaken" is on.', 'beziworld-cookie-consent' ),
			),
			'preset_expiry'           => array(
				'type'       => 'map',
				'section'    => 'presets',
				'label'      => __( 'Consent lifetime by legal preset', 'beziworld-cookie-consent' ),
				'value_type' => 'int',
				'min'        => 1,
				'max'        => 24,
			),
			'gpc_optin_marketing'     => array(
				'type'        => 'bool',
				'section'     => 'regions',
				'label'       => __( 'GPC rejects marketing in consent regions', 'beziworld-cookie-consent' ),
				'description' => __( 'A Global Privacy Control signal pre-selects "no" for marketing where consent is required. In opt-out regions GPC is always honoured as an opt-out of sale, sharing and targeted advertising.', 'beziworld-cookie-consent' ),
			),
			'heuristics_tighten'      => array(
				'type'        => 'bool',
				'section'     => 'regions',
				'label'       => __( 'Never weaken', 'beziworld-cookie-consent' ),
				'description' => __( 'Uses the device time zone only to make the rules stricter (a European time zone switches to opt-in), never to relax them.', 'beziworld-cookie-consent' ),
			),
			'cm_enabled'              => array(
				'type'        => 'bool',
				'section'     => 'google',
				'label'       => __( 'Google Consent Mode v2', 'beziworld-cookie-consent' ),
				'description' => __( 'Sends gtag consent default as the first script in the head and consent update after every decision.', 'beziworld-cookie-consent' ),
			),
			'cm_mode'                 => array(
				'type'        => 'select',
				'section'     => 'google',
				'label'       => __( 'Consent Mode type', 'beziworld-cookie-consent' ),
				'options'     => array(
					'basic'    => __( 'Basic: Google tags are blocked until consent', 'beziworld-cookie-consent' ),
					'advanced' => __( 'Advanced: Google tags load with consent denied and send cookieless pings', 'beziworld-cookie-consent' ),
				),
			),
			'cm_wait'                 => array(
				'type'    => 'int',
				'section' => 'google',
				'label'   => __( 'wait_for_update', 'beziworld-cookie-consent' ),
				'min'     => 0,
				'max'     => 5000,
				'suffix'  => 'ms',
			),
			'cm_ads_redaction'        => array(
				'type'    => 'bool',
				'section' => 'google',
				'label'   => __( 'ads_data_redaction', 'beziworld-cookie-consent' ),
			),
			'cm_url_passthrough'      => array(
				'type'    => 'bool',
				'section' => 'google',
				'label'   => __( 'url_passthrough', 'beziworld-cookie-consent' ),
			),
			'cm_region_defaults'      => array(
				'type'        => 'bool',
				'section'     => 'google',
				'label'       => __( 'Regional defaults', 'beziworld-cookie-consent' ),
				'description' => __( 'Until the region is known, adds region-specific defaults (the region parameter) so Google applies opt-out defaults only in opt-out regions.', 'beziworld-cookie-consent' ),
			),
			'gtm_id'                  => array(
				'type'        => 'gtm',
				'section'     => 'google',
				'label'       => __( 'Google Tag Manager container', 'beziworld-cookie-consent' ),
				'placeholder' => 'GTM-XXXXXXX',
				'description' => __( 'Optional. Leave empty when the theme or another plugin already adds GTM.', 'beziworld-cookie-consent' ),
			),
			'wp_consent_api'          => array(
				'type'        => 'bool',
				'section'     => 'integrations',
				'label'       => __( 'WP Consent API', 'beziworld-cookie-consent' ),
				'description' => __( 'Shares the decision with plugins that read the WP Consent API (WooCommerce, Site Kit and others) when the WP Consent API plugin is active.', 'beziworld-cookie-consent' ),
			),
			'adapter_uet'             => array(
				'type'    => 'bool',
				'section' => 'integrations',
				'label'   => __( 'Microsoft UET consent mode', 'beziworld-cookie-consent' ),
			),
			'adapter_clarity'         => array(
				'type'    => 'bool',
				'section' => 'integrations',
				'label'   => __( 'Microsoft Clarity consent API', 'beziworld-cookie-consent' ),
			),
			'adapter_meta'            => array(
				'type'    => 'bool',
				'section' => 'integrations',
				'label'   => __( 'Meta Pixel consent', 'beziworld-cookie-consent' ),
			),
			'adapter_tiktok'          => array(
				'type'    => 'bool',
				'section' => 'integrations',
				'label'   => __( 'TikTok Pixel consent', 'beziworld-cookie-consent' ),
			),
			'adapter_matomo'          => array(
				'type'    => 'bool',
				'section' => 'integrations',
				'label'   => __( 'Matomo requireConsent', 'beziworld-cookie-consent' ),
			),
			'adapter_hotjar'          => array(
				'type'    => 'bool',
				'section' => 'integrations',
				'label'   => __( 'Hotjar', 'beziworld-cookie-consent' ),
			),
			'wc_attribution_category' => array(
				'type'        => 'select',
				'section'     => 'integrations',
				'label'       => __( 'WooCommerce order attribution', 'beziworld-cookie-consent' ),
				'options'     => array(
					'statistics' => __( 'Statistics', 'beziworld-cookie-consent' ),
					'marketing'  => __( 'Marketing', 'beziworld-cookie-consent' ),
				),
				'description' => __( 'Category that controls the sbjs_* cookies of WooCommerce order attribution.', 'beziworld-cookie-consent' ),
			),
			'disable_emoji'           => array(
				'type'        => 'bool',
				'section'     => 'privacy',
				'label'       => __( 'Do not load emoji from s.w.org', 'beziworld-cookie-consent' ), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Label naming the host that is switched off.
				'description' => __( 'The WordPress emoji script can download images from a WordPress.org server, which receives the visitor IP address.', 'beziworld-cookie-consent' ),
			),
			'gravatar'                => array(
				'type'        => 'select',
				'section'     => 'privacy',
				'label'       => __( 'Gravatar', 'beziworld-cookie-consent' ),
				'options'     => array(
					'consent' => __( 'Load after consent to preferences, local avatar before', 'beziworld-cookie-consent' ),
					'local'   => __( 'Always use a local avatar', 'beziworld-cookie-consent' ),
					'allow'   => __( 'Load from Gravatar without consent', 'beziworld-cookie-consent' ),
				),
			),
			'local_fonts'             => array(
				'type'        => 'bool',
				'section'     => 'privacy',
				'label'       => __( 'Serve hosted Google Fonts locally', 'beziworld-cookie-consent' ),
				'description' => __( 'Off by default. When on, your server downloads Google Fonts found on the site from fonts.googleapis.com and fonts.gstatic.com (no visitor data is sent) and links to them are replaced with the local copies. Copies can also be made by hand in the Tools tab.', 'beziworld-cookie-consent' ),
			),
			'download_thumbnails'     => array(
				'type'        => 'bool',
				'section'     => 'privacy',
				'label'       => __( 'Download video thumbnails during the scan', 'beziworld-cookie-consent' ),
				'description' => __( 'Off by default. When on, your server downloads YouTube and Vimeo preview images of embedded videos during the scan (only the video ID is sent), so placeholders never load images from those services before consent.', 'beziworld-cookie-consent' ),
			),
			'scan_limit'              => array(
				'type'    => 'int',
				'section' => 'scanner',
				'label'   => __( 'Pages per scan', 'beziworld-cookie-consent' ),
				'min'     => 1,
				'max'     => 500,
			),
			'scan_batch'              => array(
				'type'    => 'int',
				'section' => 'scanner',
				'label'   => __( 'Pages per batch', 'beziworld-cookie-consent' ),
				'min'     => 1,
				'max'     => 20,
			),
			'scan_schedule'           => array(
				'type'    => 'select',
				'section' => 'scanner',
				'label'   => __( 'Automatic scan', 'beziworld-cookie-consent' ),
				'options' => array(
					'weekly'  => __( 'Weekly', 'beziworld-cookie-consent' ),
					'monthly' => __( 'Monthly', 'beziworld-cookie-consent' ),
					'off'     => __( 'Off', 'beziworld-cookie-consent' ),
				),
			),
			'beacon_admin'            => array(
				'type'        => 'bool',
				'section'     => 'scanner',
				'label'       => __( 'Browser scanner for administrators', 'beziworld-cookie-consent' ),
				'description' => __( 'While you browse the site, reports cookie and storage names and requested domains set by scripts. No personal data is sent.', 'beziworld-cookie-consent' ),
			),
			'beacon_sample'           => array(
				'type'        => 'int',
				'section'     => 'scanner',
				'label'       => __( 'Browser scanner for visitors', 'beziworld-cookie-consent' ),
				'min'         => 0,
				'max'         => 100,
				'suffix'      => '%',
				'description' => __( 'Share of page views that report names of cookies and domains. 0 turns it off.', 'beziworld-cookie-consent' ),
			),
			'notify_new'              => array(
				'type'        => 'bool',
				'section'     => 'scanner',
				'label'       => __( 'Notice about new services', 'beziworld-cookie-consent' ),
				'description' => __( 'Shows an admin notice when a scan finds services or cookies that need a category.', 'beziworld-cookie-consent' ),
			),
			'notify_email'            => array(
				'type'        => 'bool',
				'section'     => 'scanner',
				'label'       => __( 'E-mail about new services', 'beziworld-cookie-consent' ),
				'description' => __( 'Sends a short e-mail to the site administrator after a scheduled scan finds something to classify.', 'beziworld-cookie-consent' ),
			),
			'log_enabled'             => array(
				'type'        => 'bool',
				'section'     => 'log',
				'label'       => __( 'Consent log', 'beziworld-cookie-consent' ),
				'description' => __( 'Stores each decision as proof: consent ID, time, versions, categories, region, method and keyed hashes of the IP address and browser. No IP address is stored.', 'beziworld-cookie-consent' ),
			),
			'log_retention_months'    => array(
				'type'    => 'int',
				'section' => 'log',
				'label'   => __( 'Keep records for', 'beziworld-cookie-consent' ),
				'min'     => 1,
				'max'     => 120,
				'suffix'  => __( 'months', 'beziworld-cookie-consent' ),
			),
			'rate_limit'              => array(
				'type'        => 'int',
				'section'     => 'log',
				'label'       => __( 'Decisions per visitor in 10 minutes', 'beziworld-cookie-consent' ),
				'min'         => 1,
				'max'         => 500,
				'description' => __( 'Limits the public consent endpoint per IP address hash. Behind a proxy or CDN set up the trusted proxy in this tab, so visitors do not share one limit.', 'beziworld-cookie-consent' ),
			),
			'proxy_mode'              => array(
				'type'        => 'select',
				'section'     => 'proxy',
				'label'       => __( 'Proxy in front of the site', 'beziworld-cookie-consent' ),
				'options'     => array(
					'off'        => __( 'None, use the connection address', 'beziworld-cookie-consent' ),
					'cloudflare' => __( 'Cloudflare', 'beziworld-cookie-consent' ),
					'custom'     => __( 'Other proxy or load balancer', 'beziworld-cookie-consent' ),
				),
				'description' => __( 'Cloudflare uses CF-Connecting-IP, only for connections from the Cloudflare address ranges.', 'beziworld-cookie-consent' ),
			),
			'trusted_proxies'         => array(
				'type'        => 'proxies',
				'section'     => 'proxy',
				'label'       => __( 'Trusted proxy addresses', 'beziworld-cookie-consent' ),
				'placeholder' => "203.0.113.10\n2001:db8::/32",
				'description' => __( 'For the other proxy: one IP address or CIDR range per line. "private" stands for local networks, "cloudflare" for the Cloudflare ranges. Lines that are not addresses are removed.', 'beziworld-cookie-consent' ),
			),
			'proxy_header'            => array(
				'type'        => 'select',
				'section'     => 'proxy',
				'label'       => __( 'Header with the visitor address', 'beziworld-cookie-consent' ),
				'options'     => array(
					'x-forwarded-for'     => 'X-Forwarded-For',
					'x-real-ip'           => 'X-Real-IP',
					'cf-connecting-ip'    => 'CF-Connecting-IP',
					'true-client-ip'      => 'True-Client-IP',
					'fastly-client-ip'    => 'Fastly-Client-IP',
					'x-cluster-client-ip' => 'X-Cluster-Client-IP',
				),
				'description' => __( 'For the other proxy. Choose a header that the proxy always sets itself; otherwise visitors could send their own value.', 'beziworld-cookie-consent' ),
			),
			'stats_enabled'           => array(
				'type'        => 'bool',
				'section'     => 'statistics',
				'label'       => __( 'Count decisions', 'beziworld-cookie-consent' ),
				'description' => __( 'Keeps daily totals per region, method and categories on this server. No consent ID, address, browser or page is stored with them.', 'beziworld-cookie-consent' ),
			),
			'delete_on_uninstall'     => array(
				'type'        => 'bool',
				'section'     => 'log',
				'label'       => __( 'Delete the plugin data on uninstall', 'beziworld-cookie-consent' ),
				'description' => __( 'Removes settings, services, scan results, statistics and the consent log when the plugin is deleted.', 'beziworld-cookie-consent' ),
			),
		);

		/**
		 * Filters the settings fields.
		 *
		 * @param array<string, array<string, mixed>> $fields Field definitions by key.
		 */
		return (array) apply_filters( 'bwcc/settings/fields', $fields );
	}
}
