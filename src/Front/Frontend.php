<?php
/**
 * Front-end output.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Front;

use Beziworld\CookieConsent\Blocking\OutputBuffer;
use Beziworld\CookieConsent\Consent\Categories;
use Beziworld\CookieConsent\Plugin;
use Beziworld\CookieConsent\Settings\Schema;
use Beziworld\CookieConsent\Settings\Settings;
use Beziworld\CookieConsent\Support\Request;
use Beziworld\CookieConsent\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the head bootstrap, the banner, the preference centre and the
 * assets.
 *
 * The head bootstrap is the first script of the head: the output buffer
 * inserts it right after <head>; without the buffer it is printed at the
 * very start of wp_head. Every visitor receives the same HTML.
 */
class Frontend {

	/**
	 * Attributes that keep optimisation plugins from deferring, delaying,
	 * combining or minifying the head bootstrap.
	 */
	public const NO_OPTIMIZE = array(
		'data-no-optimize'        => '1',
		'data-no-defer'           => '1',
		'data-no-minify'          => '1',
		'data-cfasync'            => 'false',
		'data-pagespeed-no-defer' => true,
		'nowprocket'              => true,
		'data-ao-skip'            => true,
		'data-wpfc-render'        => 'false',
		'data-noptimize'          => '1',
		'data-cookieconsent'      => 'ignore',
	);

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Whether the head bootstrap was printed.
	 *
	 * @var bool
	 */
	protected static $head_printed = false;

	/**
	 * Creates the module.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Whether the banner and the bootstrap run on this request.
	 */
	public static function active(): bool {
		$active = (bool) bwcc()->settings()->get( 'enabled' ) && ! is_admin() && ! Request::is_builder_preview() && ! ( function_exists( 'is_feed' ) && is_feed() );

		/**
		 * Filters whether the consent banner and the head bootstrap are printed.
		 *
		 * @param bool $active Whether they are printed.
		 */
		return (bool) apply_filters( 'bwcc/front/active', $active );
	}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'print_head' ), -999999 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_footer', array( $this, 'footer' ), 5 );
		add_filter( 'script_loader_tag', array( $this, 'protect_tag' ), 10, 2 );
	}

	/**
	 * Inline scripts of the head bootstrap, in output order: the consent
	 * defaults, the optional GTM container and the scripts of enabled consent
	 * frameworks.
	 *
	 * @return array<int, array{code: string, attributes: array<string, string|bool>}>
	 */
	public function head_scripts(): array {
		$config  = $this->plugin->get( 'config' )->head();
		$scripts = array(
			array(
				'code'       => 'window.bwccConfig=' . wp_json_encode( $config ) . ';' . self::script_source( 'head.js' ),
				'attributes' => array_merge( array( 'id' => 'bwcc-head' ), self::NO_OPTIMIZE ),
			),
		);

		$gtm = strtoupper( trim( (string) $this->plugin->settings()->get( 'gtm_id', '' ) ) );
		if ( preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $gtm ) ) {
			$scripts[] = array(
				'code'       => "(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer'," . wp_json_encode( $gtm ) . ');',
				'attributes' => self::gtm_attributes( $this->plugin->settings() ),
			);
		}

		/**
		 * Filters the inline scripts printed at the start of the head.
		 *
		 * Each entry holds the JavaScript code and the attributes of its tag.
		 * The tags are always built by wp_get_inline_script_tag() or printed by
		 * wp_print_inline_script_tag(), so the attributes are escaped by
		 * WordPress.
		 *
		 * @param array<int, array{code: string, attributes: array<string, string|bool>}> $scripts Scripts.
		 */
		$scripts = (array) apply_filters( 'bwcc/head_scripts', $scripts );

		$valid = array();
		foreach ( $scripts as $script ) {
			if ( is_array( $script ) && isset( $script['code'] ) && is_string( $script['code'] ) && '' !== $script['code'] ) {
				$valid[] = array(
					'code'       => $script['code'],
					'attributes' => isset( $script['attributes'] ) && is_array( $script['attributes'] ) ? $script['attributes'] : array(),
				);
			}
		}
		return $valid;
	}

	/**
	 * Markup of the head bootstrap, inserted by the output buffer right after
	 * the opening head tag.
	 */
	public function head_markup(): string {
		$markup = '';
		foreach ( $this->head_scripts() as $script ) {
			$markup .= wp_get_inline_script_tag( $script['code'], $script['attributes'] );
		}
		return $markup;
	}

	/**
	 * Attributes of the optional Google Tag Manager container snippet.
	 *
	 * Unless the site owner chose the advanced Consent Mode, the container is
	 * printed inert (text/plain) and runs only after the visitor accepts the
	 * statistics or the marketing category, so nothing is requested from
	 * Google before consent.
	 *
	 * @param Settings $settings Settings.
	 * @return array<string, string>
	 */
	public static function gtm_attributes( Settings $settings ): array {
		$attributes = array( 'id' => 'bwcc-gtm' );
		if ( ! $settings->get( 'cm_enabled' ) || 'advanced' !== $settings->get( 'cm_mode' ) ) {
			$attributes['type']               = 'text/plain';
			$attributes['data-bwcc-category'] = 'statistics marketing';
			$attributes['data-bwcc-service']  = 'google-tag-manager';
		}
		return $attributes;
	}

	/**
	 * Source of a front-end script with comments and indentation removed.
	 *
	 * @param string $file File name in assets/js.
	 */
	public static function script_source( string $file ): string {
		static $cache = array();
		if ( isset( $cache[ $file ] ) ) {
			return $cache[ $file ];
		}
		$path = BWCC_DIR . 'assets/js/' . basename( $file );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a script bundled with the plugin to print it inline.
		$code = is_readable( $path ) ? (string) file_get_contents( $path ) : '';
		$code = (string) preg_replace( '#/\*\*.*?\*/#s', '', $code );
		$code = (string) preg_replace( '#^\s*//[^\n]*\n#m', '', $code );
		$code = (string) preg_replace( '#^[ \t]+#m', '', $code );
		$code = (string) preg_replace( "#\n{2,}#", "\n", $code );

		$cache[ $file ] = trim( $code );
		return $cache[ $file ];
	}

	/**
	 * Prints the head bootstrap when the output buffer does not insert it.
	 */
	public function print_head(): void {
		if ( self::$head_printed || ! self::active() || OutputBuffer::is_active() ) {
			return;
		}
		self::$head_printed = true;
		foreach ( $this->head_scripts() as $script ) {
			wp_print_inline_script_tag( $script['code'], $script['attributes'] );
		}
	}

	/**
	 * Registers and enqueues the banner script.
	 */
	public function enqueue(): void {
		if ( ! self::active() ) {
			return;
		}
		wp_register_script(
			'bwcc',
			BWCC_URL . 'assets/js/' . ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? 'consent.js' : 'consent.min.js' ),
			array(),
			BWCC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( 'bwcc', 'window.bwccUi=' . wp_json_encode( $this->plugin->get( 'config' )->ui() ) . ';', 'before' );
		wp_enqueue_script( 'bwcc' );
	}

	/**
	 * Adds no-optimise attributes to the banner script tags.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Handle.
	 * @return string
	 */
	public function protect_tag( $tag, $handle ) {
		if ( 'bwcc' !== $handle || ! is_string( $tag ) ) {
			return $tag;
		}
		return str_replace( '<script ', '<script data-no-optimize="1" data-cfasync="false" data-cookieconsent="ignore" ', $tag );
	}

	/**
	 * Prints the stylesheet, the banner, the preference centre and the settings button.
	 */
	public function footer(): void {
		if ( ! self::active() ) {
			return;
		}
		wp_enqueue_style( 'bwcc', BWCC_URL . 'assets/css/consent.css', array(), BWCC_VERSION );
		wp_add_inline_style( 'bwcc', $this->custom_properties() );

		$settings = $this->plugin->settings();
		$layout   = (string) $settings->get( 'layout', 'bar' );
		$position = 'bar' === $layout ? (string) $settings->get( 'bar_position', 'bottom' ) : (string) $settings->get( 'corner_position', 'right' );
		$classes  = array( 'bwcc', 'bwcc--' . $layout, 'bwcc--pos-' . $position, 'bwcc--theme-' . $settings->get( 'theme', 'auto' ) );

		/**
		 * Filters the CSS classes of the banner root.
		 *
		 * @param string[] $classes Classes.
		 */
		$classes = (array) apply_filters( 'bwcc/banner/classes', $classes );

		Templates::render(
			'banner.php',
			array(
				'texts'           => Texts::all(),
				'categories'      => self::grouped(),
				'classes'         => implode( ' ', array_map( 'sanitize_html_class', $classes ) ),
				'close_button'    => (bool) $settings->get( 'close_button' ),
				'privacy_url'     => self::page_url( (int) $settings->get( 'privacy_page', 0 ), true ),
				'declaration_url' => self::page_url( (int) $settings->get( 'declaration_page', 0 ), false ),
			)
		);
		if ( $settings->get( 'show_reopen' ) ) {
			Templates::render( 'reopen.php', array( 'position' => (string) $settings->get( 'reopen_position', 'left' ) ) );
		}
		Templates::render(
			'privacy-choices.php',
			array(
				'label' => __( 'Your Privacy Choices', 'beziworld-cookie-consent' ),
				'class' => 'bwcc-choices--floating bwcc-choices--' . (string) $settings->get( 'reopen_position', 'left' ),
			)
		);
	}

	/**
	 * URL of a page from the settings, or the WordPress privacy page.
	 *
	 * @param int  $page_id          Page ID.
	 * @param bool $privacy_fallback Whether to fall back to the WordPress privacy page.
	 */
	public static function page_url( int $page_id, bool $privacy_fallback ): string {
		if ( $page_id <= 0 && $privacy_fallback ) {
			$page_id = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		}
		if ( $page_id <= 0 || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}
		return (string) get_permalink( $page_id );
	}

	/**
	 * CSS custom properties of the banner from the settings.
	 */
	protected function custom_properties(): string {
		$settings       = $this->plugin->settings();
		$color_defaults = Schema::defaults();
		$props          = array( '--bwcc-radius:' . (int) $settings->get( 'radius', 12 ) . 'px' );
		if ( 'custom' === $settings->get( 'colors' ) ) {
			$color_keys = array(
				'accent' => 'color_accent',
				'bg'     => 'color_background',
				'fg'     => 'color_text',
			);
			foreach ( $color_keys as $property => $key ) {
				$color   = Settings::sanitize_color( (string) $settings->get( $key ) );
				$color   = '' !== $color ? $color : (string) $color_defaults[ $key ];
				$props[] = '--bwcc-' . $property . ':' . $color;
			}
		}

		/**
		 * Filters the CSS custom properties of the banner.
		 *
		 * @param string[] $props Declarations such as --bwcc-accent:#0b6e6f.
		 */
		$props = (array) apply_filters( 'bwcc/banner/css_properties', $props );
		return '#bwcc.bwcc,#bwcc-reopen,.bwcc-placeholder,.bwcc-gate,.bwcc-declaration{' . wp_strip_all_tags( implode( ';', $props ) ) . '}';
	}

	/**
	 * Categories with their services, for the preference centre and the declaration.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function grouped(): array {
		$categories = bwcc()->get( 'categories' )->all();
		$services   = bwcc()->get( 'services' )->active();
		if ( ! isset( $services['beziworld-cookie-consent'] ) ) {
			$own = bwcc()->get( 'signatures' )->service( 'beziworld-cookie-consent' );
			if ( $own ) {
				$services = array( 'beziworld-cookie-consent' => $own ) + $services;
			}
		}
		$out = array();
		foreach ( $categories as $id => $category ) {
			$out[ $id ] = array(
				'label'       => (string) $category['label'],
				'description' => (string) $category['description'],
				'required'    => ! empty( $category['required'] ),
				'services'    => array(),
			);
		}
		foreach ( $services as $id => $service ) {
			$cat = (string) $service['category'];
			if ( ! isset( $out[ $cat ] ) || ( isset( $service['status'] ) && 'hidden' === $service['status'] ) ) {
				continue;
			}
			$out[ $cat ]['services'][ $id ] = array(
				'name'        => (string) $service['name'],
				'provider'    => (string) $service['provider'],
				'description' => (string) $service['description'],
				'country'     => (string) $service['country'],
				'privacy'     => (string) $service['privacy'],
				'cookies'     => (array) $service['cookies'],
			);
		}
		if ( isset( $out[ Categories::NECESSARY ] ) ) {
			$out[ Categories::NECESSARY ]['required'] = true;
		}

		/**
		 * Filters the categories and services shown to visitors.
		 *
		 * @param array<string, array<string, mixed>> $out Categories with services.
		 */
		return (array) apply_filters( 'bwcc/front/grouped', $out );
	}
}
