<?php
/**
 * Server-side crawler of the site.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * Loads pages of the site through a loopback request, as a guest, keeping
 * the cookies of earlier pages like a browser, and lists their resources and
 * Set-Cookie headers. Nothing leaves the server except the request to the
 * site itself.
 */
class CrawlerSource implements SourceInterface {

	/**
	 * Classifier.
	 *
	 * @var Classifier
	 */
	protected $classifier;

	/**
	 * Creates the source.
	 *
	 * @param Classifier $classifier Classifier.
	 */
	public function __construct( Classifier $classifier ) {
		$this->classifier = $classifier;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'crawler';
	}

	/**
	 * {@inheritDoc}
	 */
	public function items( int $limit ): array {
		global $wpdb;
		$urls   = array( home_url( '/' ) );
		$latest = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		foreach ( $latest as $id ) {
			$urls[] = (string) get_permalink( $id );
		}
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'orderby'        => 'modified',
			)
		);
		foreach ( $pages as $id ) {
			$urls[] = (string) get_permalink( $id );
		}

		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
				$id = (int) wc_get_page_id( $page );
				if ( $id > 0 && 'publish' === get_post_status( $id ) ) {
					$urls[] = (string) get_permalink( $id );
				}
			}
			$products = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			foreach ( $products as $id ) {
				$urls[] = (string) get_permalink( $id );
			}
		}

		$category = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => true,
				'number'     => 1,
			)
		);
		if ( is_array( $category ) && isset( $category[0] ) && $category[0] instanceof \WP_Term ) {
			$link = get_term_link( $category[0] );
			if ( is_string( $link ) ) {
				$urls[] = $link;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One admin-time lookup of pages with forms.
		$forms = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY post_modified DESC LIMIT 3",
				'%' . $wpdb->esc_like( '<form' ) . '%',
				'%' . $wpdb->esc_like( '[contact-form' ) . '%',
				'%' . $wpdb->esc_like( 'wp:wpforms' ) . '%',
				'%' . $wpdb->esc_like( 'wp:contact-form' ) . '%'
			)
		);
		foreach ( (array) $forms as $id ) {
			$urls[] = (string) get_permalink( (int) $id );
		}

		$urls[] = add_query_arg( 's', 'cookie', home_url( '/' ) );

		if ( count( array_unique( $urls ) ) < $limit ) {
			$more = get_posts(
				array(
					'post_type'      => array( 'page', 'post' ),
					'post_status'    => 'publish',
					'posts_per_page' => $limit,
					'fields'         => 'ids',
					'orderby'        => 'modified',
				)
			);
			foreach ( $more as $id ) {
				$urls[] = (string) get_permalink( $id );
			}
		}

		$urls = array_slice( array_values( array_unique( array_filter( $urls ) ) ), 0, max( 1, $limit ) );

		/**
		 * Filters the pages the crawler loads.
		 *
		 * @param string[] $urls  URLs.
		 * @param int      $limit Page limit.
		 */
		return array_values( (array) apply_filters( 'bwcc/scanner/urls', $urls, $limit ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function process( string $item, array &$context, array $findings ): array {
		/**
		 * Filters the URL actually requested by the crawler (for example to reach the site on another host or port).
		 *
		 * @param string $url URL.
		 */
		$request_url = (string) apply_filters( 'bwcc/scanner/request_url', $item );
		$jar         = isset( $context['jar'] ) && is_array( $context['jar'] ) ? $context['jar'] : array();
		$cookies     = array();
		foreach ( $jar as $name => $value ) {
			$cookies[] = new \WP_Http_Cookie(
				array(
					'name'  => (string) $name,
					'value' => (string) $value,
				)
			);
		}
		$response = wp_remote_get(
			$request_url,
			array(
				'timeout'     => 20,
				'redirection' => 3,
				'cookies'     => $cookies,
				'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36 BeziworldCookieScanner/' . BWCC_VERSION,
				'headers'     => array(
					ScanToken::HEADER => ScanToken::token(),
					'Accept'          => 'text/html,application/xhtml+xml',
				),
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter for loopback requests.
				'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'findings' => $findings,
				'status'   => 0,
				'error'    => $response->get_error_message(),
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$set    = array();
		foreach ( wp_remote_retrieve_cookies( $response ) as $cookie ) {
			if ( ! $cookie instanceof \WP_Http_Cookie ) {
				continue;
			}
			$set[]                         = array(
				'name'    => (string) $cookie->name,
				'domain'  => (string) $cookie->domain,
				'expires' => (int) $cookie->expires,
			);
			$context['jar'][ $cookie->name ] = (string) $cookie->value;
		}
		$findings = $this->classifier->add_cookies( $findings, $set, $item );
		$body     = (string) wp_remote_retrieve_body( $response );
		if ( '' !== $body ) {
			$findings = $this->classifier->add_page( $findings, HtmlParser::parse( $body ), $item );
		}
		return array(
			'findings' => $findings,
			'status'   => $status,
			'error'    => $status >= 400 ? 'HTTP ' . $status : '',
		);
	}
}
