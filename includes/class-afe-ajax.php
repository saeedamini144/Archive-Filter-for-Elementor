<?php
/**
 * AJAX endpoint for the product filter.
 *
 * @package ArchiveFilterForElementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AFE_Ajax
 */
class AFE_Ajax {

	/**
	 * Register endpoints.
	 */
	public static function init() {
		add_action( 'wp_ajax_afe_filter_products', array( __CLASS__, 'filter' ) );
		add_action( 'wp_ajax_nopriv_afe_filter_products', array( __CLASS__, 'filter' ) );
	}

	/**
	 * Return the IDs of the products matching the posted filters.
	 */
	public static function filter() {
		if ( false === check_ajax_referer( 'afe_filter', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The filter session has expired. Please refresh the page.', 'archive-filter-for-elementor' ) ), 403 );
		}

		$attributes = self::json_array( 'attributes' );
		$categories = self::json_array( 'categories' );
		$taxonomies = self::json_array( 'taxonomies' );

		$clean_attributes = array();

		foreach ( $attributes as $taxonomy => $slugs ) {
			$taxonomy = sanitize_key( $taxonomy );

			if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$clean = array();

			foreach ( (array) $slugs as $slug ) {
				if ( ! is_scalar( $slug ) ) { continue; }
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
			if ( ! is_scalar( $slug ) ) { continue; }
			$slug = sanitize_title( $slug );

			if ( '' !== $slug ) {
				$clean_categories[] = $slug;
			}
		}

		$clean_taxonomies = array();

		foreach ( $taxonomies as $taxonomy ) {
			if ( ! is_string( $taxonomy ) ) { continue; }
			$taxonomy = sanitize_key( $taxonomy );

			if ( $taxonomy && taxonomy_exists( $taxonomy ) ) {
				$clean_taxonomies[] = $taxonomy;
			}
		}

		$stock = isset( $_POST['stock'] ) && is_string( $_POST['stock'] ) ? sanitize_key( wp_unslash( $_POST['stock'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$params = array(
			'category_taxonomy' => isset( $_POST['category_taxonomy'] ) && is_string( $_POST['category_taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['category_taxonomy'] ) ) : 'product_cat',
			'scope_ids'  => isset( $_POST['scope_ids'] ) ? array_values( array_filter( array_map( 'absint', array_filter( self::json_array( 'scope_ids' ), 'is_scalar' ) ) ) ) : null,
			'category'   => isset( $_POST['category'] ) && is_string( $_POST['category'] ) ? sanitize_title( wp_unslash( $_POST['category'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'categories' => $clean_categories,
			'attributes' => $clean_attributes,
			'min_price'  => self::posted_price( 'min_price' ),
			'max_price'  => self::posted_price( 'max_price' ),
			'stock'      => in_array( $stock, array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $stock : '',
			'on_sale'    => ! empty( $_POST['on_sale'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'featured'   => ! empty( $_POST['featured'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'orderby'    => isset( $_POST['orderby'] ) && is_string( $_POST['orderby'] ) ? sanitize_text_field( wp_unslash( $_POST['orderby'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'taxonomies' => $clean_taxonomies,
		);

		$token = isset( $_POST['context'] ) && is_string( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : '';
		if ( $token ) {
			$context = AFE_Context::get( $token );
			if ( ! $context ) {
				wp_send_json_error( array( 'message' => __( 'Please refresh the page to load products.', 'archive-filter-for-elementor' ) ), 410 );
			}
			$page = isset( $_POST['page'] ) && is_scalar( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
			$per_page = isset( $_POST['per_page'] ) && is_scalar( $_POST['per_page'] ) ? max( 1, min( 48, absint( $_POST['per_page'] ) ) ) : 12;
			$data = AFE_Query::page( $params, $context, $page, $per_page );
			if ( empty( $_POST['preview'] ) ) {
				try {
					$data['html'] = AFE_Context::render( $context, $data, $per_page );
					$data['renderer'] = $context['renderer'];
				} catch ( Throwable $error ) {
					wp_send_json_error( array( 'message' => __( 'Displaying products failed. Please try again.', 'archive-filter-for-elementor' ) ), 500 );
				}
			}
			wp_send_json_success( $data );
		} else {
			wp_send_json_success( AFE_Query::run( $params ) );
		}
	}

	/**
	 * Read a posted JSON array.
	 *
	 * @param string $key Request key.
	 * @return array
	 */
	private static function json_array( $key ) {
		if ( empty( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return array();
		}

		if ( ! is_string( $_POST[ $key ] ) ) {
			return array();
		}

		$raw = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Read a posted price value.
	 *
	 * @param string $key Request key.
	 * @return float|string
	 */
	private static function posted_price( $key ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) || '' === $_POST[ $key ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return '';
		}

		$raw = sanitize_text_field( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		return (float) preg_replace( '/[^\d.\-]/', '', $raw );
	}
}
