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
		return preg_replace( '/(<div\b[^>]*\bclass=["\'][^"\']*\belementor-loop-container\b[^"\']*["\'])/', '$1 data-afe-context="' . esc_attr( $token ) . '"', $html, 1 );
	}

	public static function shortcode( $results, $shortcode ) {
		self::$shortcode = $shortcode->get_query_args();
		return $results;
	}

	public static function woocommerce( $html ) {
		if ( self::$rendering ) { return $html; }
		$query = null;
		if ( wc_get_loop_prop( 'is_shortcode' ) ) {
			$query = self::$shortcode;
			self::$shortcode = null;
		} elseif ( empty( wc_get_loop_prop( 'name' ) ) && ( is_shop() || is_product_taxonomy() || is_search() ) ) {
			$query = $GLOBALS['wp_query']->query_vars;
		}
		if ( ! $query ) { return $html; }
		$token = self::store( array( 'query' => $query, 'renderer' => 'woocommerce', 'columns' => wc_get_loop_prop( 'columns', 4 ) ) );
		return preg_replace( '/<ul\b/', '<ul data-afe-context="' . esc_attr( $token ) . '"', $html, 1 );
	}

	public static function render( $context, $data, $per_page ) {
		$saved = array();
		foreach ( array( 'post', 'product', 'wp_query', 'woocommerce_loop', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' ) as $key ) { $saved[ $key ] = $GLOBALS[ $key ] ?? null; }
		self::$rendering = true;
		$level = ob_get_level();
		ob_start();
		$override = null;
		$visibility = null;
		try {
			if ( 'elementor' === $context['renderer'] ) {
				$widget = \Elementor\Plugin::instance()->elements_manager->create_element_instance( $context['widget'] );
				if ( ! $widget ) { throw new RuntimeException( 'Loop widget is unavailable.' ); }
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
			}
			return ob_get_clean();
		} finally {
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
