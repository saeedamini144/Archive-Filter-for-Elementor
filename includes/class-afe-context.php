<?php
/** Original loop queries and renderers, stored on the server rather than trusted from POST. */
defined( 'ABSPATH' ) || exit;

class AFE_Context {
	private static $shortcode = null;
	private static $rendering = false;

	public static function init() {
		add_filter( 'elementor/widget/render_content', array( __CLASS__, 'elementor' ), 20, 2 );
		add_filter( 'woocommerce_shortcode_products_query_results', array( __CLASS__, 'shortcode' ), 20, 2 );
		add_filter( 'woocommerce_product_loop_start', array( __CLASS__, 'woocommerce' ), 20 );
		add_filter( 'posts_clauses', array( 'AFE_Query', 'price_clauses' ), 20, 2 );
		add_filter( 'posts_clauses', array( 'AFE_Query', 'ordering_clauses' ), 30, 2 );
	}

	public static function store( $context ) {
		$source_page = max( 1, absint( $context['query']['paged'] ?? 1 ) );
		if ( ! empty( $context['query']['offset'] ) ) {
			$context['query']['offset'] = max( 0, absint( $context['query']['offset'] ) - ( $source_page - 1 ) * max( 0, (int) ( $context['query']['posts_per_page'] ?? 0 ) ) );
		}
		$context['query']['paged'] = 1;
		$token = wp_hash( wp_json_encode( $context ) );
		if ( false === get_transient( 'afe_context_' . $token ) ) { set_transient( 'afe_context_' . $token, $context, WEEK_IN_SECONDS ); }
		return $token;
	}

	public static function get( $token ) {
		return preg_match( '/^[a-f0-9]{32}$/', $token ) ? get_transient( 'afe_context_' . $token ) : false;
	}

	public static function elementor( $html, $widget ) {
		if ( self::$rendering || ! in_array( $widget->get_name(), array( 'loop-grid', 'loop-carousel' ), true ) || ! $widget->get_query() ) { return $html; }
		$query = $widget->get_query();
		if ( ! in_array( 'product', (array) $query->get( 'post_type' ), true ) && ( empty( $query->posts ) || 'product' !== get_post_type( $query->posts[0] ) ) ) { return $html; }
		$token = self::store( array( 'query' => $query->query_vars, 'renderer' => 'elementor', 'widget' => $widget->get_data() ) );
		$page = method_exists( $widget, 'get_current_page' ) ? max( 1, (int) $widget->get_current_page() ) : 1;
		return preg_replace( '/(<div\b[^>]*\bclass=["\'][^"\']*\belementor-loop-container\b[^"\']*["\'])/', '$1 data-afe-context="' . esc_attr( $token ) . '" data-afe-page="' . $page . '"', $html, 1 );
	}

	public static function shortcode( $results, $shortcode ) {
		self::$shortcode = $shortcode->get_query_args();
		return $results;
	}

	public static function woocommerce( $html ) {
		if ( self::$rendering ) { return $html; }
		$query = null;
		$shortcode = (bool) wc_get_loop_prop( 'is_shortcode' );
		if ( $shortcode ) {
			$query = self::$shortcode;
			self::$shortcode = null;
		} elseif ( empty( wc_get_loop_prop( 'name' ) ) && ( is_shop() || is_product_taxonomy() || is_search() ) ) {
			$query = $GLOBALS['wp_query']->query_vars;
		}
		if ( ! $query ) { return $html; }
		$token = self::store( array( 'query' => $query, 'renderer' => 'woocommerce', 'columns' => wc_get_loop_prop( 'columns', 4 ), 'paginate' => (bool) wc_get_loop_prop( 'is_paginated', true ), 'shortcode' => $shortcode ) );
		$page = max( 1, (int) wc_get_loop_prop( 'current_page', 1 ) );
		return preg_replace( '/<ul\b/', '<ul data-afe-context="' . esc_attr( $token ) . '" data-afe-page="' . $page . '"', $html, 1 );
	}

	/**
	 * Products per page, read from the product loop's own query.
	 *
	 * @param array $context Stored loop context.
	 * @return int
	 */
	public static function per_page( $context ) {
		$query = (array) ( $context['query'] ?? array() );
		$per_page = (int) ( $query['posts_per_page'] ?? 0 );
		if ( ! empty( $query['nopaging'] ) || -1 === $per_page ) {
			return AFE_Query::MAX_PER_PAGE;
		}
		if ( $per_page < 1 ) {
			$per_page = (int) get_option( 'posts_per_page', 10 );
		}
		return max( 1, min( AFE_Query::MAX_PER_PAGE, $per_page ) );
	}

	/**
	 * The page holding the loop, without its paging arguments, so pagination
	 * rendered during AJAX points back to that page instead of admin-ajax.php.
	 *
	 * @return string
	 */
	private static function base_url() {
		$url = wp_get_raw_referer();
		$url = $url ? wp_validate_redirect( $url, home_url( '/' ) ) : home_url( '/' );
		$url = preg_replace( '#/page/\d+/?(?=$|[?\#])#', '/', $url );
		$args = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
		$remove = array( 'paged', 'page', 'product-page' );
		foreach ( array_keys( $args ) as $key ) {
			if ( 0 === strpos( (string) $key, 'e-page-' ) ) {
				$remove[] = $key;
			}
		}
		return remove_query_arg( $remove, $url );
	}

	/**
	 * Render one page of products together with the loop's own pagination.
	 *
	 * @param array $context  Stored loop context.
	 * @param array $data     Query result (ids, total, page, pages).
	 * @param int   $per_page Products per page.
	 * @return array { html: string, pagination: string }
	 */
	public static function render( $context, $data, $per_page ) {
		$saved = array();
		foreach ( array( 'post', 'product', 'wp_query', 'woocommerce_loop', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' ) as $key ) { $saved[ $key ] = $GLOBALS[ $key ] ?? null; }
		self::$rendering = true;
		$level = ob_get_level();
		ob_start();
		$override = null;
		$visibility = null;
		$pagination = '';
		$base = self::base_url();
		$page_link = static function ( $result, $pagenum = 1 ) use ( $base ) {
			return $pagenum > 1 ? add_query_arg( 'paged', (int) $pagenum, $base ) : $base;
		};
		add_filter( 'get_pagenum_link', $page_link, PHP_INT_MAX, 2 );
		$page_key = null;
		$saved_page = null;
		// Load posts, meta and terms for the whole page in a few queries instead of several per product.
		if ( $data['ids'] ) {
			_prime_post_caches( $data['ids'], true, true );
		}
		try {
			if ( 'elementor' === $context['renderer'] ) {
				$widget = \Elementor\Plugin::instance()->elements_manager->create_element_instance( $context['widget'] );
				if ( ! $widget ) { throw new RuntimeException( 'Loop widget is unavailable.' ); }
				// The loop's pagination reads its current page from the request.
				$page_key = 'e-page-' . $widget->get_id();
				$saved_page = array_key_exists( $page_key, $_GET ) ? $_GET[ $page_key ] : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$_GET[ $page_key ] = (string) $data['page'];
				$override = static function ( $query, $current_widget ) use ( $widget, $data, $per_page ) {
					if ( $current_widget !== $widget ) { return; }
					$query->posts = array_map( 'get_post', $data['ids'] );
					$query->post_count = count( $query->posts );
					$query->found_posts = $data['total'];
					$query->max_num_pages = $data['pages'];
					$query->set( 'paged', $data['page'] );
					$query->set( 'posts_per_page', $per_page );
					$query->rewind_posts();
				};
				add_action( 'elementor/query/query_results', $override, PHP_INT_MAX, 2 );
				$widget->render_content();
			} else {
				$visibility = static function ( $visible, $id ) use ( $data ) { return in_array( (int) $id, $data['ids'], true ) ? true : $visible; };
				add_filter( 'woocommerce_product_is_visible', $visibility, PHP_INT_MAX, 2 );
				wc_setup_loop( array( 'columns' => $context['columns'], 'loop' => ( $data['page'] - 1 ) * $per_page, 'total' => $data['total'] ) );
				foreach ( $data['ids'] as $id ) {
					$GLOBALS['post'] = get_post( $id );
					setup_postdata( $GLOBALS['post'] );
					$GLOBALS['product'] = wc_get_product( $id );
					wc_get_template_part( 'content', 'product' );
				}
				if ( ! empty( $context['paginate'] ) && $data['pages'] > 1 ) {
					ob_start();
					wc_get_template(
						'loop/pagination.php',
						array(
							'total'   => $data['pages'],
							'current' => $data['page'],
							'base'    => esc_url_raw( add_query_arg( empty( $context['shortcode'] ) ? 'paged' : 'product-page', '%#%', $base ) ),
							'format'  => '',
						)
					);
					$pagination = ob_get_clean();
				}
			}
			return array( 'html' => ob_get_clean(), 'pagination' => $pagination );
		} finally {
			remove_filter( 'get_pagenum_link', $page_link, PHP_INT_MAX );
			if ( $page_key ) {
				if ( null === $saved_page ) { unset( $_GET[ $page_key ] ); } else { $_GET[ $page_key ] = $saved_page; }
			}
			if ( $override ) { remove_action( 'elementor/query/query_results', $override, PHP_INT_MAX ); }
			if ( $visibility ) { remove_filter( 'woocommerce_product_is_visible', $visibility, PHP_INT_MAX ); }
			while ( ob_get_level() > $level ) { ob_end_clean(); }
			$GLOBALS['wp_query'] = $saved['wp_query'];
			if ( $saved['post'] ) { setup_postdata( $saved['post'] ); }
			foreach ( $saved as $key => $value ) { $GLOBALS[ $key ] = $value; }
			self::$rendering = false;
		}
	}
}
