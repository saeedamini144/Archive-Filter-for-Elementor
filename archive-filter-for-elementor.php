<?php
/**
 * Plugin Name:       Archive Filter for Elementor
 * Plugin URI:        https://github.com/saeedamini144/archive-filter-for-elementor
 * Description:       Elementor “Product Archive Filter” widget for WooCommerce: categories, attribute filters, price, stock status and sorting; compatible with Loop Grid, Loop Carousel and any product card layout.
 * Version:           1.2.0
 * Author:            Saeed Amini
 * Author URI:        https://github.com/saeedamini144
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Text Domain:       archive-filter-for-elementor
 * Domain Path:       /languages
 * WC requires at least: 7.0
 */

defined( 'ABSPATH' ) || exit;

define( 'AFE_VERSION', '1.2.0' );
define( 'AFE_FILE', __FILE__ );
define( 'AFE_DIR', plugin_dir_path( __FILE__ ) );
define( 'AFE_URL', plugin_dir_url( __FILE__ ) );

require_once AFE_DIR . 'includes/class-afe-query.php';

register_activation_hook( __FILE__, 'afe_activate' );
add_action( 'init', 'afe_load_textdomain', 0 );
add_action( 'plugins_loaded', 'afe_bootstrap', 20 );

/**
 * Load translations.
 *
 * Source strings are English, so any site language without a translation
 * falls back to English. Persian sites (fa_IR, fa_AF, ...) use the bundled
 * fa_IR translation.
 */
function afe_load_textdomain() {
	if ( is_textdomain_loaded( 'archive-filter-for-elementor' ) ) {
		return;
	}

	load_plugin_textdomain( 'archive-filter-for-elementor', false, dirname( plugin_basename( AFE_FILE ) ) . '/languages' );

	$locale = determine_locale();

	if ( ! is_textdomain_loaded( 'archive-filter-for-elementor' ) && 0 === strpos( $locale, 'fa' ) ) {
		load_textdomain( 'archive-filter-for-elementor', AFE_DIR . 'languages/archive-filter-for-elementor-fa_IR.mo', $locale );
	}
}

/**
 * Refuse activation while WooCommerce is not active.
 *
 * WordPress 6.5+ already enforces this through the "Requires Plugins" header;
 * this guard covers older versions and network activation.
 */
function afe_activate() {
	if ( class_exists( 'WooCommerce' ) ) {
		return;
	}

	afe_load_textdomain();

	wp_die(
		esc_html__( 'Archive Filter for Elementor requires WooCommerce. Please install and activate WooCommerce first, then activate this plugin.', 'archive-filter-for-elementor' ),
		esc_html__( 'Plugin activation failed', 'archive-filter-for-elementor' ),
		array( 'back_link' => true )
	);
}

/**
 * Load the plugin once every dependency had a chance to boot.
 */
function afe_bootstrap() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'afe_notice_woocommerce' );
		return;
	}

	if ( ! did_action( 'elementor/loaded' ) ) {
		add_action( 'admin_notices', 'afe_notice_elementor' );
		return;
	}

	require_once AFE_DIR . 'includes/class-afe-plugin.php';
	require_once AFE_DIR . 'includes/class-afe-ajax.php';
	require_once AFE_DIR . 'includes/class-afe-context.php';

	AFE_Plugin::instance();
}

/**
 * Elementor missing notice.
 */
function afe_notice_elementor() {
	afe_admin_notice( __( 'The “Product Archive Filter” widget requires the Elementor plugin to be installed and active.', 'archive-filter-for-elementor' ) );
}

/**
 * WooCommerce missing notice.
 */
function afe_notice_woocommerce() {
	afe_admin_notice( __( 'The “Product Archive Filter” widget requires the WooCommerce plugin to be installed and active.', 'archive-filter-for-elementor' ) );
}

/**
 * Print an admin notice.
 *
 * @param string $message Notice body.
 */
function afe_admin_notice( $message ) {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $message ) );
}
