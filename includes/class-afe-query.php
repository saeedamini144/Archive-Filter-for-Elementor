<?php
/**
 * Product query builder for the archive filter.
 *
 * @package ArchiveFilterForElementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AFE_Query
 */
class AFE_Query {

	/**
	 * Upper bound for products rendered in one request (loops set to show all products).
	 */
	const MAX_PER_PAGE = 500;

	/**
	 * Available WooCommerce attribute taxonomies (pa_*) with their labels.
	 *
	 * @return array<string,string>
	 */
	public static function attribute_taxonomies() {
		$out = array();

		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return $out;
		}

		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$taxonomy = wc_attribute_taxonomy_name( $attribute->attribute_name );

			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$label = $attribute->attribute_label ? $attribute->attribute_label : $attribute->attribute_name;

			$out[ $taxonomy ] = $label;
		}

		return $out;
	}

	/**
	 * Lowest and highest catalog price, cached for an hour.
	 *
	 * @return array{min:float,max:float}
	 */
	public static function price_range() {
		$cached = get_transient( 'afe_price_range' );

		if ( is_array( $cached ) && isset( $cached['min'], $cached['max'] ) ) {
			return $cached;
		}

		global $wpdb;

		$row = $wpdb->get_row(
			"SELECT MIN(prices.min_price) AS min_price, MAX(prices.max_price) AS max_price
			   FROM {$wpdb->prefix}wc_product_meta_lookup prices
			   INNER JOIN {$wpdb->posts} p ON p.ID = prices.product_id
			  WHERE p.post_type = 'product'
			    AND p.post_status = 'publish'" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);

		$range = array(
			'min' => ( $row && null !== $row->min_price ) ? (float) $row->min_price : 0,
			'max' => ( $row && null !== $row->max_price ) ? (float) $row->max_price : 0,
		);

		$range['max'] = max( $range['max'], $range['min'] );

		set_transient( 'afe_price_range', $range, HOUR_IN_SECONDS );

		return $range;
	}

	/**
	 * Run a filter request.
	 *
	 * @param array $params Filter parameters.
	 * @return array{ids:array<int>,total:int,counts:array}
	 */
	public static function run( $params ) {
		$params = self::defaults( $params );
		$ids    = self::matched_ids( $params );

		return array( 'ids' => $ids, 'total' => count( $ids ), 'counts' => self::facet_counts( $params, $ids ) );
	}

	private static function defaults( $params ) {
		return wp_parse_args(
			$params,
			array(
				'category'   => '',
				'category_taxonomy' => 'product_cat',
				'categories' => array(),
				'scope_ids'  => null,
				'attributes' => array(),
				'min_price'  => '',
				'max_price'  => '',
				'stock'      => '',
				'on_sale'    => false,
				'featured'   => false,
				'orderby'    => '',
				'taxonomies' => array(),
				'base_args'  => array(),
			)
		);

	}

	/** Page data is cached briefly; card HTML is always rendered for this visitor. */
	public static function page( $params, $context, $page, $per_page ) {
		$params = self::defaults( $params );
		$params['scope_ids'] = null;
		$params['base_args'] = $context['query'];
		$page = max( 1, absint( $page ) );
		$per_page = max( 1, min( self::MAX_PER_PAGE, absint( $per_page ) ) );
		$version = get_option( 'afe_cache_version', '' );
		$tax_address = WC()->customer ? WC()->customer->get_taxable_address() : array();
		$identity = apply_filters( 'afe_query_cache_identity', array( $version, get_current_user_id(), get_locale(), get_woocommerce_currency(), $tax_address, get_option( 'woocommerce_tax_display_shop' ), wc_prices_include_tax(), WC()->customer ? WC()->customer->get_is_vat_exempt() : false ), $params );
		$key = 'afe_page_' . md5( wp_json_encode( array( $params, $page, $per_page, $identity ) ) );
		$facet_key = 'afe_facet_' . md5( wp_json_encode( array( $params, $identity ) ) );
		$data = get_transient( $key );
		if ( is_array( $data ) ) {
			return $data;
		}
		$args = self::arguments( $params );
		if ( null === $args ) {
			$data = array( 'ids' => array(), 'total' => 0, 'page' => 1, 'pages' => 0 );
		} else {
			$args['posts_per_page'] = $per_page;
			$args['paged'] = $page;
			$args['no_found_rows'] = false;
			// Offset in the source query means a fixed initial skip, not a page number.
			if ( ! empty( $params['base_args']['offset'] ) ) {
				$args['offset'] = absint( $params['base_args']['offset'] ) + ( $page - 1 ) * $per_page;
			}
			$query = new WP_Query( $args );
			// WP_Query can skip FOUND_ROWS when the requested page is empty.
			if ( ! $query->posts && $page > 1 ) {
				$args['paged'] = 1;
				if ( isset( $args['offset'] ) ) { $args['offset'] = absint( $params['base_args']['offset'] ?? 0 ); }
				$query = new WP_Query( $args );
			}
			$total = max( 0, (int) $query->found_posts - absint( $params['base_args']['offset'] ?? 0 ) );
			$pages = (int) ceil( $total / $per_page );
			if ( $page > max( 1, $pages ) ) {
				$page = max( 1, $pages );
				$args['paged'] = $page;
				if ( isset( $args['offset'] ) ) { $args['offset'] = absint( $params['base_args']['offset'] ?? 0 ) + ( $page - 1 ) * $per_page; }
				$query = new WP_Query( $args );
			}
			$data = array( 'ids' => array_map( 'intval', $query->posts ), 'total' => $total, 'page' => $page, 'pages' => $pages );
		}
		$data['counts'] = get_transient( $facet_key );
		if ( false === $data['counts'] ) {
			$data['counts'] = self::facet_counts( $params );
			set_transient( $facet_key, $data['counts'], MINUTE_IN_SECONDS );
		}
		set_transient( $key, $data, MINUTE_IN_SECONDS );
		return $data;
	}

	/**
	 * Disjunctive facets: a group's own selections do not erase its alternatives.
	 * Taxonomies that share the same conditions are counted together, in one query.
	 *
	 * @param array      $params      Filter parameters.
	 * @param array|null $matched_ids Product IDs already matched for $params, if known.
	 * @return array<string,array<string,int>>
	 */
	private static function facet_counts( $params, $matched_ids = null ) {
		$groups = array();
		foreach ( self::count_taxonomies( $params ) as $taxonomy ) {
			$facet = $params;
			unset( $facet['attributes'][ $taxonomy ] );
			if ( $taxonomy === $params['category_taxonomy'] ) {
				$facet['category'] = '';
				$facet['categories'] = array();
			}
			$key = md5( wp_json_encode( $facet ) );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array( 'facet' => $facet, 'taxonomies' => array() );
			}
			$groups[ $key ]['taxonomies'][] = $taxonomy;
		}
		$counts = array();
		foreach ( $groups as $group ) {
			$source = ( null !== $matched_ids && $group['facet'] === $params ) ? $matched_ids : self::matched_source( $group['facet'] );
			$counts = array_merge( $counts, self::term_counts( $source, $group['taxonomies'] ) );
		}
		return $counts;
	}

	/**
	 * The matching products as an SQL subquery, so counting never moves the
	 * whole ID list through PHP. Falls back to an ID list when SQL is not usable.
	 *
	 * @param array $params Filter parameters.
	 * @return string|array<int> SQL selecting product IDs, or the IDs.
	 */
	private static function matched_source( $params ) {
		$params = self::defaults( $params );
		// An offset is applied after the query (see matched_ids()); SQL cannot express it here.
		if ( ! empty( $params['base_args']['offset'] ) ) {
			return self::matched_ids( $params );
		}
		$args = self::arguments( $params );
		if ( null === $args ) {
			return array();
		}
		// Order is irrelevant for counting; dropping it also drops the ordering joins.
		unset( $args['afe_ordering'], $args['order'] );
		$args['orderby'] = 'none';

		$query   = new WP_Query();
		$sql     = '';
		$capture = static function ( $posts, $current ) use ( $query, &$sql ) {
			if ( $current === $query ) {
				$sql = $current->request;
				return array();
			}
			return $posts;
		};
		add_filter( 'posts_pre_query', $capture, PHP_INT_MAX, 2 );
		try {
			$query->query( $args );
		} finally {
			remove_filter( 'posts_pre_query', $capture, PHP_INT_MAX );
		}

		// Search engines (ElasticPress and the like) may replace the SQL: use real IDs then.
		$sql = trim( (string) $sql );
		if ( ! preg_match( '/^SELECT\s/i', $sql ) || preg_match( '/\bLIMIT\b/i', $sql ) ) {
			return self::matched_ids( $params );
		}
		return $sql;
	}
	/**
	 * Product IDs matching every active filter.
	 *
	 * @param array $params Filter parameters.
	 * @return array<int>
	 */
	public static function matched_ids( $params ) {
		$args = self::arguments( self::defaults( $params ) );
		if ( null === $args ) {
			return array();
		}
		$query = new WP_Query( $args );
		$ids = array_values( array_unique( array_map( 'intval', $query->posts ) ) );
		return array_slice( $ids, absint( $params['base_args']['offset'] ?? 0 ) );
	}

	private static function arguments( $params ) {
		$tax_query  = array( 'relation' => 'AND' );
		$meta_query = array( 'relation' => 'AND' );
		$post_in    = array();
		$scoped     = isset( $params['scope_ids'] ) && is_array( $params['scope_ids'] );

		// The original loop defines the scope, including custom Elementor queries.
		// An empty scope must never fall back to querying the entire catalog.
		if ( $scoped ) {
			$post_in = array_values( array_unique( array_filter( array_map( 'absint', array_filter( $params['scope_ids'], 'is_scalar' ) ) ) ) );

			if ( ! $post_in ) {
				return null;
			}
		}

		// Catalog visibility.
		if ( function_exists( 'wc_get_product_visibility_term_ids' ) ) {
			$visibility = wc_get_product_visibility_term_ids();
			$exclude    = array();

			if ( ! $scoped && empty( $params['base_args'] ) && ! empty( $visibility['exclude-from-catalog'] ) ) {
				$exclude[] = (int) $visibility['exclude-from-catalog'];
			}

			if ( ! $scoped && empty( $params['base_args'] ) && 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! empty( $visibility['outofstock'] ) ) {
				$exclude[] = (int) $visibility['outofstock'];
			}

			if ( $exclude ) {
				$tax_query[] = array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => $exclude,
					'operator' => 'NOT IN',
				);
			}

			if ( ! empty( $params['featured'] ) && ! empty( $visibility['featured'] ) ) {
				$tax_query[] = array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => array( (int) $visibility['featured'] ),
					'operator' => 'IN',
				);
			}
		}

		// Categories: the active tab plus the category checkboxes.
		$categories = array();

		if ( ! empty( $params['category'] ) ) {
			$categories[] = sanitize_title( $params['category'] );
		}

		if ( ! empty( $params['categories'] ) && is_array( $params['categories'] ) ) {
			foreach ( $params['categories'] as $slug ) {
				$slug = sanitize_title( $slug );

				if ( '' !== $slug ) {
					$categories[] = $slug;
				}
			}
		}

		$categories = array_values( array_unique( array_filter( $categories ) ) );

		$category_taxonomy = ! empty( $params['category_taxonomy'] ) ? sanitize_key( $params['category_taxonomy'] ) : 'product_cat';
		if ( ! is_object_in_taxonomy( 'product', $category_taxonomy ) ) {
			$category_taxonomy = 'product_cat';
		}

		if ( $categories ) {
			$tax_query[] = array(
				'taxonomy'         => $category_taxonomy,
				'field'            => 'slug',
				'terms'            => $categories,
				'operator'         => 'IN',
				'include_children' => true,
			);
		}

		// Attribute filters (pa_* taxonomies).
		if ( ! empty( $params['attributes'] ) && is_array( $params['attributes'] ) ) {
			foreach ( $params['attributes'] as $taxonomy => $slugs ) {
				$taxonomy = sanitize_key( $taxonomy );

				if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
					continue;
				}

				$terms = array();

				foreach ( (array) $slugs as $slug ) {
					$slug = sanitize_title( $slug );

					if ( '' !== $slug ) {
						$terms[] = $slug;
					}
				}

				if ( ! $terms ) {
					continue;
				}

				$tax_query[] = array(
					'taxonomy'         => $taxonomy,
					'field'            => 'slug',
					'terms'            => array_values( array_unique( $terms ) ),
					'operator'         => 'IN',
					'include_children' => true,
				);
			}
		}

		// Stock status.
		$stock = isset( $params['stock'] ) ? (string) $params['stock'] : '';

		if ( in_array( $stock, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			$meta_query[] = array(
				'key'     => '_stock_status',
				'value'   => $stock,
				'compare' => '=',
			);
		}

		// Price.
		$min = ( '' !== $params['min_price'] && null !== $params['min_price'] ) ? (float) $params['min_price'] : '';
		$max = ( '' !== $params['max_price'] && null !== $params['max_price'] ) ? (float) $params['max_price'] : '';

		if ( '' !== $min && '' !== $max && $min > $max ) {
			list( $min, $max ) = array( $max, $min );
		}

		// On sale only.
		if ( ! empty( $params['on_sale'] ) ) {
			$on_sale = wc_get_product_ids_on_sale();

			if ( empty( $on_sale ) ) {
				return null;
			}

			$on_sale = array_map( 'intval', $on_sale );
			$post_in = $scoped ? array_values( array_intersect( $post_in, $on_sale ) ) : $on_sale;

			if ( ! $post_in ) {
				return null;
			}
		}

		$args = array(
			'post_type'           => 'product',
			'post_status'         => 'publish',
			'posts_per_page'      => -1,
			'fields'              => 'ids',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'tax_query'           => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			'meta_query'          => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'afe_min_price'       => $min,
			'afe_max_price'       => $max,
		);

		$base = $params['base_args'];
		if ( $base ) {
			foreach ( array( 'tax_query', 'meta_query' ) as $key ) {
				if ( ! empty( $base[ $key ] ) ) {
					$args[ $key ] = array( 'relation' => 'AND', $base[ $key ], $args[ $key ] );
				}
			}
			if ( ! empty( $base['post__in'] ) ) {
				$post_in = $post_in ? array_values( array_intersect( $base['post__in'], $post_in ) ) : $base['post__in'];
				if ( ! $post_in ) {
					return null;
				}
			}
			$args = array_merge( $base, $args );
			// WP_Query must derive nopaging again from the new posts_per_page.
			unset( $args['offset'], $args['nopaging'] );
		}

		if ( $post_in ) {
			$args['post__in'] = $post_in;
		}

		$args = array_merge( $args, self::ordering_args( isset( $params['orderby'] ) ? $params['orderby'] : '', $base, $scoped ) );

		/**
		 * Filter the WP_Query arguments before the filtered product list is fetched.
		 *
		 * @param array $args   Query arguments.
		 * @param array $params Raw filter parameters.
		 */
		$args = apply_filters( 'afe_query_args', $args, $params );

		return $args;
	}

	/** Apply price conditions only to queries explicitly built by this plugin. */
	public static function price_clauses( $clauses, $query ) {
		$min = $query->get( 'afe_min_price', '' );
		$max = $query->get( 'afe_max_price', '' );
		if ( '' === $min && '' === $max ) { return $clauses; }
		global $wpdb;
		$conditions = array( "afe_prices.product_id = {$wpdb->posts}.ID" );
		if ( '' !== $min ) { $min = self::price_bound( $min, true ); }
		if ( '' !== $max ) { $max = self::price_bound( $max, true ); }
		if ( '' !== $min ) { $conditions[] = $wpdb->prepare( 'afe_prices.max_price >= %f', $min ); }
		if ( '' !== $max ) { $conditions[] = $wpdb->prepare( 'afe_prices.min_price <= %f', $max ); }
		$clauses['where'] .= " AND EXISTS (SELECT 1 FROM {$wpdb->prefix}wc_product_meta_lookup afe_prices WHERE " . implode( ' AND ', $conditions ) . ')';
		return $clauses;
	}

	/** Convert through the net price using the same filter tax class as WooCommerce. */
	public static function price_bound( $value, $to_stored = false ) {
		if ( ! wc_tax_enabled() ) { return (float) $value; }
		$class = apply_filters( 'woocommerce_price_filter_widget_tax_class', '' );
		$base_rates = WC_Tax::get_base_tax_rates( $class );
		$display_rates = WC_Tax::get_rates( $class );
		$display_includes = 'incl' === get_option( 'woocommerce_tax_display_shop' ) && ! ( WC()->customer && WC()->customer->get_is_vat_exempt() );
		$from_includes = $to_stored ? $display_includes : wc_prices_include_tax();
		$to_includes = $to_stored ? wc_prices_include_tax() : $display_includes;
		$from_rates = $to_stored ? $display_rates : $base_rates;
		$to_rates = $to_stored ? $base_rates : $display_rates;
		$net = (float) $value;
		if ( $from_includes ) { $net -= array_sum( WC_Tax::calc_tax( $net, $from_rates, true ) ); }
		return $to_includes ? $net + array_sum( WC_Tax::calc_tax( $net, $to_rates, false ) ) : $net;
	}

	public static function ordering_clauses( $clauses, $query ) {
		$callbacks = array( 'price' => 'order_by_price_asc_post_clauses', 'price-desc' => 'order_by_price_desc_post_clauses', 'rating' => 'order_by_rating_post_clauses', 'popularity' => 'order_by_popularity_post_clauses' );
		$key = $query->get( 'afe_ordering' );
		return isset( $callbacks[ $key ] ) ? WC()->query->{$callbacks[ $key ]}( $clauses ) : $clauses;
	}

	/**
	 * Catalog ordering arguments. Without a chosen order the original loop decides.
	 *
	 * @param string $orderby Order key.
	 * @param array  $base    Query variables of the original loop.
	 * @param bool   $scoped  Whether the request lists the existing cards.
	 * @return array
	 */
	private static function ordering_args( $orderby, $base = array(), $scoped = false ) {
		$orderby = is_string( $orderby ) ? $orderby : '';
		if ( ! in_array( $orderby, array( 'menu_order', 'popularity', 'rating', 'date', 'price', 'price-desc' ), true ) ) {
			$orderby = '';
		}

		if ( ! $orderby && $base ) {
			// WooCommerce sorts by price, popularity and rating through SQL clauses.
			$key = isset( $base['orderby'] ) && is_string( $base['orderby'] ) ? strtolower( $base['orderby'] ) : '';
			if ( 'price' === $key && isset( $base['order'] ) && 'DESC' === strtoupper( (string) $base['order'] ) ) {
				$key = 'price-desc';
			}

			return array( 'afe_ordering' => $key );
		}

		if ( ! $orderby && $scoped ) {
			return array( 'orderby' => 'post__in' );
		}

		if ( ! $orderby ) {
			return array(
				'orderby' => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'order'   => 'ASC',
			);
		}

		if ( function_exists( 'WC' ) && WC()->query ) {
			$order = in_array( $orderby, array( 'price-desc', 'date' ), true ) ? 'DESC' : 'ASC';
			$key   = 'price-desc' === $orderby ? 'price' : $orderby;
			$callbacks = array( 'order_by_price_asc_post_clauses', 'order_by_price_desc_post_clauses', 'order_by_popularity_post_clauses', 'order_by_rating_post_clauses' );
			$registered = array();
			foreach ( $callbacks as $callback ) { $registered[ $callback ] = has_filter( 'posts_clauses', array( WC()->query, $callback ) ); }
			$args  = WC()->query->get_catalog_ordering_args( $key, $order );
			foreach ( $callbacks as $callback ) { if ( false === $registered[ $callback ] ) { remove_filter( 'posts_clauses', array( WC()->query, $callback ) ); } }

			if ( is_array( $args ) && $args ) {
				$args['afe_ordering'] = $orderby;
				return $args;
			}
		}

		return array();
	}

	/**
	 * Taxonomies whose term counts are sent back to the browser.
	 *
	 * @param array $params Filter parameters.
	 * @return array<string>
	 */
	private static function count_taxonomies( $params ) {
		$taxes = array( ! empty( $params['category_taxonomy'] ) && is_object_in_taxonomy( 'product', $params['category_taxonomy'] ) ? $params['category_taxonomy'] : 'product_cat' );

		if ( ! empty( $params['taxonomies'] ) && is_array( $params['taxonomies'] ) ) {
			foreach ( $params['taxonomies'] as $taxonomy ) {
				$taxonomy = sanitize_key( $taxonomy );

				if ( $taxonomy && taxonomy_exists( $taxonomy ) ) {
					$taxes[] = $taxonomy;
				}
			}
		}

		return array_values( array_unique( $taxes ) );
	}

	/**
	 * Count matched products per term, for the live counters shown in the panel.
	 * One aggregate query for flat taxonomies; for hierarchical ones a product
	 * also counts once for every ancestor of its terms.
	 *
	 * @param string|array<int> $source     SQL selecting product IDs, or the IDs.
	 * @param array<string>     $taxonomies Taxonomies to count.
	 * @return array<string,array<string,int>>
	 */
	private static function term_counts( $source, $taxonomies ) {
		global $wpdb;

		$counts = array();
		foreach ( $taxonomies as $taxonomy ) {
			$counts[ $taxonomy ] = array();
		}

		if ( ! $taxonomies || ( is_array( $source ) && ! $source ) || '' === $source ) {
			return $counts;
		}

		$objects = is_array( $source ) ? implode( ',', array_map( 'intval', $source ) ) : $source;
		$flat    = array();
		$tree    = array();
		foreach ( $taxonomies as $taxonomy ) {
			if ( is_taxonomy_hierarchical( $taxonomy ) ) {
				$tree[] = $taxonomy;
			} else {
				$flat[] = $taxonomy;
			}
		}
		$in = static function ( $list ) use ( $wpdb ) {
			return implode( ',', array_map( static function ( $taxonomy ) use ( $wpdb ) { return $wpdb->prepare( '%s', $taxonomy ); }, $list ) );
		};

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- taxonomies are prepared above; $objects is integers or SQL built by WP_Query.
		if ( $flat ) {
			$rows = $wpdb->get_results(
				"SELECT tt.taxonomy, tt.term_id, COUNT(DISTINCT tr.object_id) AS total
				   FROM {$wpdb->term_relationships} tr
				   INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				  WHERE tt.taxonomy IN (" . $in( $flat ) . ")
				    AND tr.object_id IN ( {$objects} )
				  GROUP BY tt.term_taxonomy_id",
				ARRAY_N
			);
			foreach ( (array) $rows as $row ) {
				$counts[ $row[0] ][ (string) $row[1] ] = (int) $row[2];
			}
		}

		if ( $tree ) {
			$rows = $wpdb->get_results(
				"SELECT tt.taxonomy, tt.term_id, tr.object_id
				   FROM {$wpdb->term_relationships} tr
				   INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				  WHERE tt.taxonomy IN (" . $in( $tree ) . ")
				    AND tr.object_id IN ( {$objects} )",
				ARRAY_N
			);
			$ancestors = array();
			$seen      = array();
			foreach ( (array) $rows as $row ) {
				list( $taxonomy, $term_id, $object_id ) = $row;
				if ( ! isset( $ancestors[ $taxonomy ][ $term_id ] ) ) {
					$ancestors[ $taxonomy ][ $term_id ] = array_merge( array( (int) $term_id ), get_ancestors( (int) $term_id, $taxonomy, 'taxonomy' ) );
				}
				foreach ( $ancestors[ $taxonomy ][ $term_id ] as $count_id ) {
					if ( isset( $seen[ $taxonomy ][ $count_id ][ $object_id ] ) ) {
						continue;
					}
					$seen[ $taxonomy ][ $count_id ][ $object_id ] = true;
					$counts[ $taxonomy ][ (string) $count_id ] = ( $counts[ $taxonomy ][ (string) $count_id ] ?? 0 ) + 1;
				}
			}
		}
		// phpcs:enable

		return $counts;
	}
}
