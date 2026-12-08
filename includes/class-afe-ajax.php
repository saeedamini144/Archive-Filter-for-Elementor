<?php
/**
 * Endpoints for the product filter: a cacheable REST route (GET) and the
 * admin-ajax action kept for compatibility mode and as a fallback.
 *
 * Both only read public catalog data and change nothing, so they carry no
 * nonce: pages served from a page cache keep working however old they are.
 *
 * @package ArchiveFilterForElementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AFE_Ajax
 */
class AFE_Ajax {

	const REST_NAMESPACE = 'afe/v1';
	const REST_ROUTE     = '/products';

	/**
	 * Seconds a response may be reused (browser, and shared caches for anonymous visitors).
	 */
	const CACHE_SECONDS = 60;

	/**
	 * Register endpoints.
	 */
	public static function init() {
		add_action( 'wp_ajax_afe_filter_products', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_afe_filter_products', array( __CLASS__, 'ajax' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * REST route URL, used by the frontend.
	 *
	 * @return string
	 */
	public static function rest_url() {
		return rest_url( self::REST_NAMESPACE . self::REST_ROUTE );
	}

	/**
	 * Register the REST route.
	 */
	public static function register_route() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * admin-ajax handler.
	 */
	public static function ajax() {
		$result = self::handle( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only public data.

		if ( $result['success'] ) {
			wp_send_json_success( $result['data'] );
		}

		wp_send_json_error( $result['data'], $result['status'] );
	}

	/**
	 * REST handler.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest( $request ) {
		// WooCommerce does not load the session, customer and cart for REST requests;
		// product cards and tax-dependent prices need them exactly as on a normal page.
		if ( function_exists( 'wc_load_cart' ) && null === WC()->cart ) {
			wc_load_cart();
		}

		$result   = self::handle( $request->get_query_params() );
		$response = new WP_REST_Response(
			array(
				'success' => $result['success'],
				'data'    => $result['data'],
			),
			$result['status']
		);

		$response->header( 'Cache-Control', $result['success'] ? self::cache_control( $request ) : 'no-store' );
		$response->header( 'Vary', 'Cookie' );

		return $response;
	}

	/**
	 * Responses depend only on the URL for anonymous visitors without a WooCommerce
	 * session and without geolocated prices: those may be cached by shared caches too.
	 * Everyone else may only reuse their own response, in their own browser.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private static function cache_control( $request ) {
		$shared = ! is_user_logged_in()
			&& ! self::has_woocommerce_session()
			&& 0 !== strpos( (string) get_option( 'woocommerce_default_customer_address' ), 'geolocation' );

		$value = $shared
			? sprintf( 'public, max-age=%1$d, s-maxage=%1$d', self::CACHE_SECONDS )
			: sprintf( 'private, max-age=%d', self::CACHE_SECONDS );

		/**
		 * Filter the Cache-Control header of filter responses.
		 *
		 * @param string          $value   Header value.
		 * @param bool            $shared  Whether the response is the same for every anonymous visitor.
		 * @param WP_REST_Request $request Request.
		 */
		return (string) apply_filters( 'afe_rest_cache_control', $value, $shared, $request );
	}

	/**
	 * Whether the visitor has a WooCommerce session (cart, chosen address...).
	 *
	 * @return bool
	 */
	private static function has_woocommerce_session() {
		foreach ( array_keys( $_COOKIE ) as $name ) {
			if ( 0 === strpos( (string) $name, 'wp_woocommerce_session_' ) || 'woocommerce_items_in_cart' === $name ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Run a filter request.
	 *
	 * @param array $input Unslashed request parameters.
	 * @return array{success:bool,status:int,data:array}
	 */
	public static function handle( $input ) {
		$input = is_array( $input ) ? $input : array();

		$attributes = self::json_array( $input, 'attributes' );
		$categories = self::json_array( $input, 'categories' );
		$taxonomies = self::json_array( $input, 'taxonomies' );

		$clean_attributes = array();

		foreach ( $attributes as $taxonomy => $slugs ) {
			$taxonomy = sanitize_key( $taxonomy );

			if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$clean = array();

			foreach ( (array) $slugs as $slug ) {
				if ( ! is_scalar( $slug ) ) {
					continue;
				}
				$slug = sanitize_title( $slug );

				if ( '' !== $slug ) {
					$clean[] = $slug;
				}
			}

			if ( $clean ) {
				$clean_attributes[ $taxonomy ] = array_values( array_unique( $clean ) );
			}
		}

		$clean_categories = array();

		foreach ( $categories as $slug ) {
			if ( ! is_scalar( $slug ) ) {
				continue;
			}
			$slug = sanitize_title( $slug );

			if ( '' !== $slug ) {
				$clean_categories[] = $slug;
			}
		}

		$clean_taxonomies = array();

		foreach ( $taxonomies as $taxonomy ) {
			if ( ! is_string( $taxonomy ) ) {
				continue;
			}
			$taxonomy = sanitize_key( $taxonomy );

			if ( $taxonomy && taxonomy_exists( $taxonomy ) ) {
				$clean_taxonomies[] = $taxonomy;
			}
		}

		$stock = self::string( $input, 'stock', 'sanitize_key' );

		$params = array(
			'category_taxonomy' => self::string( $input, 'category_taxonomy', 'sanitize_key' ) ?: 'product_cat',
			'scope_ids'         => isset( $input['scope_ids'] ) ? array_values( array_filter( array_map( 'absint', array_filter( self::json_array( $input, 'scope_ids' ), 'is_scalar' ) ) ) ) : null,
			'category'          => self::string( $input, 'category', 'sanitize_title' ),
			'categories'        => $clean_categories,
			'attributes'        => $clean_attributes,
			'min_price'         => self::price( $input, 'min_price' ),
			'max_price'         => self::price( $input, 'max_price' ),
			'stock'             => in_array( $stock, array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $stock : '',
			'on_sale'           => ! empty( $input['on_sale'] ),
			'featured'          => ! empty( $input['featured'] ),
			'orderby'           => self::string( $input, 'orderby', 'sanitize_text_field' ),
			'taxonomies'        => $clean_taxonomies,
		);

		// REST requests send the loop token as `token`, admin-ajax as `context`.
		$token = self::string( $input, 'token', 'sanitize_key' ) ?: self::string( $input, 'context', 'sanitize_key' );

		if ( ! $token ) {
			return self::success( AFE_Query::run( $params ) );
		}

		$context = AFE_Context::get( $token );
		if ( ! $context ) {
			return self::error( __( 'Please refresh the page to load products.', 'archive-filter-for-elementor' ), 410 );
		}

		$page = isset( $input['page'] ) && is_scalar( $input['page'] ) ? absint( $input['page'] ) : 1;
		// Products per page always come from the product loop itself.
		$per_page = AFE_Context::per_page( $context );
		$data     = AFE_Query::page( $params, $context, $page, $per_page );

		if ( empty( $input['preview'] ) ) {
			try {
				$rendered           = AFE_Context::render( $context, $data, $per_page );
				$data['html']       = $rendered['html'];
				$data['pagination'] = $rendered['pagination'];
				$data['renderer']   = $context['renderer'];
			} catch ( Throwable $error ) {
				return self::error( __( 'Displaying products failed. Please try again.', 'archive-filter-for-elementor' ), 500 );
			}
		}

		return self::success( $data );
	}

	/**
	 * @param array $data Payload.
	 * @return array
	 */
	private static function success( $data ) {
		return array( 'success' => true, 'status' => 200, 'data' => $data );
	}

	/**
	 * @param string $message Message for the visitor.
	 * @param int    $status  HTTP status.
	 * @return array
	 */
	private static function error( $message, $status ) {
		return array( 'success' => false, 'status' => $status, 'data' => array( 'message' => $message ) );
	}

	/**
	 * Read a JSON array parameter.
	 *
	 * @param array  $input Request parameters.
	 * @param string $key   Parameter name.
	 * @return array
	 */
	private static function json_array( $input, $key ) {
		if ( empty( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
			return array();
		}

		$decoded = json_decode( $input[ $key ], true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Read a sanitized string parameter.
	 *
	 * @param array    $input    Request parameters.
	 * @param string   $key      Parameter name.
	 * @param callable $sanitize Sanitizer.
	 * @return string
	 */
	private static function string( $input, $key, $sanitize ) {
		return isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? (string) call_user_func( $sanitize, $input[ $key ] ) : '';
	}

	/**
	 * Read a price parameter.
	 *
	 * @param array  $input Request parameters.
	 * @param string $key   Parameter name.
	 * @return float|string
	 */
	private static function price( $input, $key ) {
		if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) || '' === $input[ $key ] ) {
			return '';
		}

		return (float) preg_replace( '/[^\d.\-]/', '', sanitize_text_field( (string) $input[ $key ] ) );
	}
}
