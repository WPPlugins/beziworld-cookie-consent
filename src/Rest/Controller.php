<?php
/**
 * REST API.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Rest;

use Beziworld\CookieConsent\Consent\ConsentCookie;
use Beziworld\CookieConsent\Consent\Recorder;
use Beziworld\CookieConsent\Plugin;
use Beziworld\CookieConsent\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Routes of the bwcc/v1 namespace.
 *
 * Public: POST /consent (records a decision, returns the signed cookie),
 * GET /geo (region of the request, never cached) and POST /beacon (browser
 * scanner reports). Everything else requires the plugin capability.
 */
class Controller {

	public const NS = 'bwcc/v1';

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
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Permission check of the administrative routes.
	 */
	public function can_manage(): bool {
		return current_user_can( Plugin::capability() );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		register_rest_route(
			self::NS,
			'/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'consent' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/geo',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'geo' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/beacon',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'beacon' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/scan',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'scan_status' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'scan_start' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/services',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'services' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/services/(?P<id>[a-z0-9_-]{1,80})',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'service_update' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'category' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
					'status'   => array(
						'type' => 'string',
						'enum' => array( 'active', 'ignored' ),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/classify',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'classify' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'key'      => array(
						'type'     => 'string',
						'required' => true,
					),
					'category' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/consents',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'consents' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'stats' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'days' => array(
						'type'    => 'integer',
						'default' => 30,
						'minimum' => 1,
						'maximum' => 3650,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/diagnostics',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'diagnostics' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/fonts',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'fonts' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'url' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Records a consent decision.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function consent( \WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || strlen( (string) $request->get_body() ) > 4096 ) {
			return new \WP_REST_Response( array( 'code' => 'invalid' ), 400 );
		}
		$result = ( new Recorder( $this->plugin ) )->record( $body, get_current_user_id() );
		if ( ! $result['ok'] ) {
			return new \WP_REST_Response( array( 'code' => $result['code'] ), 'rate_limited' === $result['code'] ? 429 : 400 );
		}
		$response = new \WP_REST_Response(
			array(
				'value'   => $result['value'],
				'expires' => $result['expires'],
				'id'      => $result['consent']['id'],
				'logged'  => $result['logged'],
			),
			200
		);
		$response->set_headers( wp_get_nocache_headers() );
		return $response;
	}

	/**
	 * Region of the request, never cached; also sets the region cookie.
	 *
	 * @return \WP_REST_Response
	 */
	public function geo() {
		$geo    = $this->plugin->get( 'geo' )->locate();
		$preset = $this->plugin->get( 'regions' )->preset_for( $geo['code'] );
		$code   = '' !== $geo['code'] ? $geo['code'] : 'XX';
		if ( ! headers_sent() ) {
			$options = $this->plugin->get( 'consent_cookie' )->cookie_options( 1 );
			unset( $options['expires'] );
			// Necessary session cookie with the detected region, read by the browser.
			setcookie( ConsentCookie::REGION_COOKIE, $code, $options );
		}
		$response = new \WP_REST_Response(
			array(
				'region' => $code,
				'preset' => $preset->id(),
				'model'  => $preset->model(),
				'gpc'    => Request::gpc(),
			),
			200
		);
		$response->set_headers(
			array_merge(
				wp_get_nocache_headers(),
				array(
					'Vary'              => '*',
					'CDN-Cache-Control' => 'no-store',
				)
			)
		);
		return $response;
	}

	/**
	 * Browser scanner report.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function beacon( \WP_REST_Request $request ) {
		$settings = $this->plugin->settings();
		$is_admin = $this->can_manage();
		if ( ! $is_admin && (int) $settings->get( 'beacon_sample', 0 ) <= 0 ) {
			return new \WP_REST_Response( array( 'code' => 'disabled' ), 403 );
		}
		if ( strlen( (string) $request->get_body() ) > 32768 ) {
			return new \WP_REST_Response( array( 'code' => 'too_large' ), 413 );
		}
		if ( ! $is_admin && ! $this->plugin->get( 'rate_limiter' )->hit( 'beacon|' . ConsentCookie::hash( Request::client_ip(), 'ip' ), 10, HOUR_IN_SECONDS ) ) {
			return new \WP_REST_Response( array( 'code' => 'rate_limited' ), 429 );
		}
		$body   = (array) $request->get_json_params();
		$names  = static function ( $list, int $max ) {
			$out = array();
			foreach ( is_array( $list ) ? array_slice( $list, 0, $max ) : array() as $item ) {
				if ( is_string( $item ) && preg_match( '/^[\x21-\x7E]{1,120}$/', $item ) ) {
					$out[] = $item;
				}
			}
			return array_values( array_unique( $out ) );
		};
		$hosts  = array_filter(
			$names( $body['hosts'] ?? array(), 200 ),
			static function ( $host ) {
				return (bool) preg_match( '/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host );
			}
		);
		$report = array(
			'page'    => '/' . ltrim( (string) wp_parse_url( '/' . ltrim( sanitize_text_field( (string) ( $body['page'] ?? '/' ) ), '/' ), PHP_URL_PATH ), '/' ),
			'cookies' => $names( $body['cookies'] ?? array(), 200 ),
			'local'   => $names( $body['local'] ?? array(), 200 ),
			'session' => $names( $body['session'] ?? array(), 200 ),
			'idb'     => $names( $body['idb'] ?? array(), 50 ),
			'hosts'   => array_values( array_map( 'strtolower', $hosts ) ),
		);
		$this->plugin->get( 'scanner' )->beacon( $report, $is_admin );
		return new \WP_REST_Response( array( 'code' => 'ok' ), 200 );
	}

	/**
	 * Scan status; advances a running scan by one batch.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function scan_status( \WP_REST_Request $request ) {
		$scanner = $this->plugin->get( 'scanner' );
		if ( $scanner->is_running() && $request->get_param( 'step' ) ) {
			$scanner->run_batch();
		}
		return new \WP_REST_Response( self::public_state( $scanner->state() ), 200 );
	}

	/**
	 * Starts a scan.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function scan_start( \WP_REST_Request $request ) {
		$limit = (int) $request->get_param( 'limit' );
		$args  = array( 'trigger' => 'manual' );
		if ( $limit > 0 ) {
			$args['limit'] = min( 500, $limit );
		}
		return new \WP_REST_Response( self::public_state( $this->plugin->get( 'scanner' )->start( $args ) ), 200 );
	}

	/**
	 * Scan state without internal data.
	 *
	 * @param array<string, mixed> $state State.
	 * @return array<string, mixed>
	 */
	public static function public_state( array $state ): array {
		return array(
			'status'   => (string) ( $state['status'] ?? 'idle' ),
			'total'    => (int) ( $state['total'] ?? 0 ),
			'done'     => count( (array) ( $state['done'] ?? array() ) ),
			'errors'   => (array) ( $state['errors'] ?? array() ),
			'started'  => (int) ( $state['started'] ?? 0 ),
			'finished' => (int) ( $state['finished'] ?? 0 ),
			'summary'  => (array) ( $state['summary'] ?? array() ),
		);
	}

	/**
	 * Services and items to classify.
	 *
	 * @return \WP_REST_Response
	 */
	public function services() {
		$store = $this->plugin->get( 'services' );
		return new \WP_REST_Response(
			array(
				'services'     => array_values( $store->all() ),
				'unclassified' => array_values( $store->unclassified() ),
			),
			200
		);
	}

	/**
	 * Updates the category or status of a service.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function service_update( \WP_REST_Request $request ) {
		$id     = (string) $request['id'];
		$fields = array( 'is_new' => false );
		$cat    = (string) $request->get_param( 'category' );
		if ( '' !== $cat ) {
			if ( ! $this->plugin->get( 'categories' )->has( $cat ) ) {
				return new \WP_REST_Response( array( 'code' => 'invalid_category' ), 400 );
			}
			$fields['user_category'] = $cat;
		}
		$status = (string) $request->get_param( 'status' );
		if ( '' !== $status ) {
			$fields['status'] = $status;
		}
		if ( ! $this->plugin->get( 'services' )->update( $id, $fields ) ) {
			return new \WP_REST_Response( array( 'code' => 'not_found' ), 404 );
		}
		$this->plugin->get( 'rules' )->flush();
		return new \WP_REST_Response( $this->plugin->get( 'services' )->get( $id ), 200 );
	}

	/**
	 * Assigns an unclassified item to a category.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function classify( \WP_REST_Request $request ) {
		$category = (string) $request->get_param( 'category' );
		if ( 'ignore' !== $category && ! $this->plugin->get( 'categories' )->has( $category ) ) {
			return new \WP_REST_Response( array( 'code' => 'invalid_category' ), 400 );
		}
		$ok = $this->plugin->get( 'services' )->classify( sanitize_text_field( (string) $request->get_param( 'key' ) ), $category );
		$this->plugin->get( 'rules' )->flush();
		return new \WP_REST_Response( array( 'ok' => $ok ), $ok ? 200 : 404 );
	}

	/**
	 * Consent log search.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function consents( \WP_REST_Request $request ) {
		$result = $this->plugin->get( 'consent_store' )->search(
			array(
				'search'   => sanitize_text_field( (string) $request->get_param( 'search' ) ),
				'region'   => sanitize_text_field( (string) $request->get_param( 'region' ) ),
				'method'   => sanitize_key( (string) $request->get_param( 'method' ) ),
				'page'     => max( 1, (int) $request->get_param( 'page' ) ),
				'per_page' => max( 1, min( 200, (int) ( $request->get_param( 'per_page' ) ? $request->get_param( 'per_page' ) : 50 ) ) ),
			)
		);
		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * Totals of decisions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function stats( \WP_REST_Request $request ) {
		return new \WP_REST_Response( $this->plugin->get( 'statistics' )->report( (int) $request->get_param( 'days' ) ), 200 );
	}

	/**
	 * Runs the before-consent check.
	 *
	 * @return \WP_REST_Response
	 */
	public function diagnostics() {
		$diagnostics = $this->plugin->get( 'diagnostics' );
		return new \WP_REST_Response(
			array(
				'pre_consent' => $diagnostics->run_pre_consent(),
				'environment' => $diagnostics->environment(),
			),
			200
		);
	}

	/**
	 * Downloads a Google Fonts stylesheet to the site.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function fonts( \WP_REST_Request $request ) {
		$result = $this->plugin->get( 'fonts' )->localize( esc_url_raw( (string) $request->get_param( 'url' ) ) );
		return new \WP_REST_Response( $result, $result['ok'] ? 200 : 400 );
	}
}
