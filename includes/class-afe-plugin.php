<?php
/**
 * Plugin runtime: widget category, widget registration and frontend assets.
 *
 * @package ArchiveFilterForElementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AFE_Plugin
 */
final class AFE_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var AFE_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Assets already registered flag.
	 *
	 * @var bool
	 */
	private $assets_registered = false;

	/**
	 * Absolute path of the stylesheet registered as afe-filter.
	 *
	 * @var string
	 */
	private $css_file = '';

	/**
	 * Get the single instance.
	 *
	 * @return AFE_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	private function __construct() {
		AFE_Ajax::init();
		AFE_Context::init();

		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
		add_action( 'elementor/widgets/widgets_registered', array( $this, 'register_widgets_legacy' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 1 );
		add_action( 'elementor/frontend/after_register_styles', array( $this, 'register_assets' ) );
		add_action( 'elementor/frontend/after_register_scripts', array( $this, 'register_assets' ) );
		add_filter( 'style_loader_tag', array( $this, 'inline_style_tag' ), 10, 4 );

		// Filter states shared as links must not be indexed as separate pages.
		add_filter( 'wp_robots', array( $this, 'robots_for_filter_urls' ) );
		add_action( 'send_headers', array( $this, 'robots_header_for_filter_urls' ) );

		add_action( 'woocommerce_update_product', array( $this, 'flush_price_range_cache' ) );
		add_action( 'woocommerce_new_product', array( $this, 'flush_price_range_cache' ) );
		add_action( 'woocommerce_delete_product', array( $this, 'flush_price_range_cache' ) );
		add_action( 'woocommerce_product_set_stock', array( $this, 'flush_price_range_cache' ) );
		add_action( 'woocommerce_variation_set_stock', array( $this, 'flush_price_range_cache' ) );
		add_action( 'woocommerce_update_product_variation', array( $this, 'flush_price_range_cache' ) );
		add_action( 'set_object_terms', array( $this, 'flush_on_product_terms' ), 10, 4 );
		add_action( 'transition_post_status', array( $this, 'flush_on_product_status' ), 10, 3 );
		foreach ( array( 'woocommerce_tax_rate_added', 'woocommerce_tax_rate_updated', 'woocommerce_tax_rate_deleted', 'update_option_woocommerce_tax_display_shop', 'update_option_woocommerce_prices_include_tax', 'update_option_woocommerce_calc_taxes' ) as $hook ) {
			add_action( $hook, array( $this, 'flush_price_range_cache' ) );
		}
	}

	/**
	 * Elementor widget category.
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Elements manager.
	 */
	public function register_category( $elements_manager ) {
		$elements_manager->add_category(
			'afe-elements',
			array(
				'title' => __( 'Product Filter', 'archive-filter-for-elementor' ),
				'icon'  => 'eicon-filter',
			)
		);
	}

	/**
	 * Register the widget (Elementor 3.5+).
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 */
	public function register_widgets( $widgets_manager ) {
		require_once AFE_DIR . 'includes/class-afe-widget.php';

		$widgets_manager->register( new AFE_Widget() );
	}

	/**
	 * Register the widget on Elementor < 3.5.
	 */
	public function register_widgets_legacy() {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return;
		}

		require_once AFE_DIR . 'includes/class-afe-widget.php';

		$widgets_manager = \Elementor\Plugin::instance()->widgets_manager;

		if ( ! method_exists( $widgets_manager, 'register_widget_type' ) ) {
			return;
		}

		$widgets_manager->register_widget_type( new AFE_Widget() );
	}

	/**
	 * Register (not enqueue) styles and scripts so Elementor can enqueue them
	 * only on pages that actually contain the widget.
	 */
	public function register_assets() {
		if ( $this->assets_registered ) {
			return;
		}

		$this->assets_registered = true;

		$footer = array(
			'in_footer' => true,
			'strategy'  => 'defer',
		);
		list( $css, $css_version, $this->css_file ) = $this->asset( 'assets/css/afe-filter', 'css' );
		list( $filter, $filter_version )   = $this->asset( 'assets/js/afe-filter', 'js' );
		list( $extras, $extras_version )   = $this->asset( 'assets/js/afe-enhancements', 'js' );
		wp_register_style( 'afe-filter', $css, array(), $css_version );
		wp_register_script( 'afe-filter', $filter, array(), $filter_version, $footer );
		wp_register_script( 'afe-enhancements', $extras, array( 'afe-filter' ), $extras_version, $footer );

		wp_localize_script(
			'afe-filter',
			'AFE_DATA',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				// Cacheable GET endpoint for server-side filtering.
				'restUrl'   => AFE_Ajax::rest_url(),
				// Only logged-in visitors need one (their prices may depend on the account); their pages are not page-cached.
				'restNonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			)
		);
	}

	/**
	 * Print the stylesheet inline instead of as a <link>: it is small (about 3 KB gzipped),
	 * and a separate render-blocking request costs far more (a full round trip before first paint)
	 * than the bytes it saves. Only pages that use the widget get it, as Elementor enqueues it per page.
	 * Return false from the `afe_inline_css` filter to keep the <link>.
	 *
	 * @param string $tag    The <link> tag.
	 * @param string $handle Style handle.
	 * @param string $href   Stylesheet URL.
	 * @param string $media  Media attribute.
	 * @return string
	 */
	public function inline_style_tag( $tag, $handle, $href, $media ) {
		if ( 'afe-filter' !== $handle || is_admin() || ! apply_filters( 'afe_inline_css', true ) ) {
			return $tag;
		}

		if ( '' === $this->css_file || ! is_readable( $this->css_file ) ) {
			return $tag;
		}

		$css = file_get_contents( $this->css_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $css || '' === trim( $css ) || false !== stripos( $css, '</style' ) ) {
			return $tag;
		}

		$media = ( $media && 'all' !== $media ) ? sprintf( ' media="%s"', esc_attr( $media ) ) : '';

		return sprintf( "<style id=\"%s-css\"%s>%s</style>\n", esc_attr( $handle ), $media, $css );
	}

	/**
	 * Whether the current address carries a filter state (?afe_{widget-id}=…).
	 *
	 * @return bool
	 */
	private function is_filter_url() {
		foreach ( array_keys( $_GET ) as $key ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( preg_match( '/^afe_[a-z0-9]+$/i', (string) $key ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Robots meta: noindex, follow on filtered addresses.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public function robots_for_filter_urls( $robots ) {
		if ( $this->is_filter_url() ) {
			unset( $robots['index'], $robots['nofollow'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	/**
	 * Same rule as an HTTP header, which still applies when an SEO plugin prints its own robots meta.
	 */
	public function robots_header_for_filter_urls() {
		if ( ! is_admin() && ! wp_doing_ajax() && ! headers_sent() && $this->is_filter_url() ) {
			header( 'X-Robots-Tag: noindex, follow', false );
		}
	}

	/**
	 * URL and version of an asset: the minified build (tools/build.js) unless
	 * SCRIPT_DEBUG is on or the build is older than its source.
	 *
	 * @param string $path Path without extension, relative to the plugin.
	 * @param string $ext  Extension.
	 * @return array{0:string,1:string,2:string} URL, version, absolute path.
	 */
	private function asset( $path, $ext ) {
		$file = $path . '.' . $ext;
		$min  = $path . '.min.' . $ext;
		if ( ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && file_exists( AFE_DIR . $min ) && filemtime( AFE_DIR . $min ) >= filemtime( AFE_DIR . $file ) ) {
			$file = $min;
		}
		// The file time busts browser caches whenever the file changes, even without a version bump.
		return array( AFE_URL . $file, AFE_VERSION . '.' . (int) filemtime( AFE_DIR . $file ), AFE_DIR . $file );
	}

	/**
	 * Drop the cached price range and filter results when products change.
	 * Saving one product (or an import) fires many hooks: flush once, when the request ends.
	 */
	public function flush_price_range_cache() {
		if ( ! has_action( 'shutdown', array( $this, 'flush_now' ) ) ) {
			add_action( 'shutdown', array( $this, 'flush_now' ) );
		}
	}

	/**
	 * Perform the flush scheduled by flush_price_range_cache().
	 */
	public function flush_now() {
		delete_transient( 'afe_price_range' );
		update_option( 'afe_cache_version', microtime( true ), false );
	}

	/**
	 * Term changes matter only for products.
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 */
	public function flush_on_product_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( is_object_in_taxonomy( 'product', $taxonomy ) && in_array( get_post_type( $object_id ), array( 'product', 'product_variation' ), true ) ) {
			$this->flush_price_range_cache();
		}
	}

	/**
	 * Publishing or unpublishing matters only for products, and only when the status really changes.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public function flush_on_product_status( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && $post instanceof WP_Post && in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
			$this->flush_price_range_cache();
		}
	}
}
