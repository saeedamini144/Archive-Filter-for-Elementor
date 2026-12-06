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

		add_action( 'woocommerce_update_product', array( $this, 'flush_price_range_cache' ) );
		add_action( 'woocommerce_new_product', array( $this, 'flush_price_range_cache' ) );
		add_action( 'woocommerce_delete_product', array( $this, 'flush_price_range_cache' ) );
		add_action( 'woocommerce_product_set_stock', array( $this, 'flush_price_range_cache' ) );
		add_action( 'woocommerce_variation_set_stock', array( $this, 'flush_price_range_cache' ) );
		add_action( 'woocommerce_update_product_variation', array( $this, 'flush_price_range_cache' ) );
		add_action( 'set_object_terms', array( $this, 'flush_price_range_cache' ) );
		add_action( 'transition_post_status', array( $this, 'flush_price_range_cache' ) );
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

		wp_register_style( 'afe-filter', AFE_URL . 'assets/css/afe-filter.css', array(), AFE_VERSION );
		wp_register_script( 'afe-filter', AFE_URL . 'assets/js/afe-filter.js', array(), AFE_VERSION, true );
		wp_register_script( 'afe-enhancements', AFE_URL . 'assets/js/afe-enhancements.js', array( 'afe-filter' ), AFE_VERSION, true );

		wp_localize_script(
			'afe-filter',
			'AFE_DATA',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'afe_filter' ),
			)
		);
	}

	/**
	 * Drop the cached price range when products change.
	 */
	public function flush_price_range_cache() {
		delete_transient( 'afe_price_range' );
		update_option( 'afe_cache_version', microtime( true ), false );
	}
}
