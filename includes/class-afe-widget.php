<?php
/**
 * Elementor widget: product archive filter.
 *
 * @package ArchiveFilterForElementor
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Icons_Manager;

/**
 * Class AFE_Widget
 */
class AFE_Widget extends Widget_Base {

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'afe_archive_filter';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Product Archive Filter', 'archive-filter-for-elementor' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-filter';
	}

	/**
	 * Widget categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'afe-elements' );
	}

	/**
	 * Search keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'filter', 'فیلتر', 'woocommerce', 'product', 'archive', 'آرشیو', 'دسته بندی', 'category' );
	}

	/**
	 * Frontend styles.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		return array( 'afe-filter' );
	}

	/**
	 * Frontend scripts.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		return array( 'afe-enhancements' );
	}

	/**
	 * Available catalog sorting options.
	 *
	 * @return array<string,string>
	 */
	private function sort_options() {
		return array(
			'menu_order' => __( 'Default (manual)', 'archive-filter-for-elementor' ),
			'popularity' => __( 'Best selling', 'archive-filter-for-elementor' ),
			'rating'     => __( 'Top rated', 'archive-filter-for-elementor' ),
			'date'       => __( 'Newest', 'archive-filter-for-elementor' ),
			'price'      => __( 'Price: low to high', 'archive-filter-for-elementor' ),
			'price-desc' => __( 'Price: high to low', 'archive-filter-for-elementor' ),
		);
	}

	/**
	 * Public product taxonomies for the category tabs.
	 *
	 * @return array<string,string>
	 */
	private function product_taxonomies() {
		$out  = array();
		$skip = array( 'product_type', 'product_visibility', 'product_shipping_class' );

		foreach ( get_object_taxonomies( 'product', 'objects' ) as $key => $taxonomy ) {
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}

			$out[ $key ] = $taxonomy->label . ' (' . $key . ')';
		}

		if ( empty( $out ) ) {
			$out['product_cat'] = __( 'Product categories', 'archive-filter-for-elementor' );
		}

		return $out;
	}

	/**
	 * Register widget controls.
	 */
	protected function register_controls() {
		$this->section_layout();
		$this->section_categories();
		$this->section_bar();
		$this->section_filters();
		$this->section_labels();
		$this->section_experience();

		$this->style_categories();
		$this->style_bar();
		$this->style_panel();
		$this->style_price();
		$this->style_buttons();
		$this->style_experience();
	}

	/**
	 * Content: loop target and behaviour.
	 */
	private function section_layout() {
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => __( 'Connection & Behavior', 'archive-filter-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'loop_selector',
			array(
				'label'       => __( 'Product cards selector', 'archive-filter-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => '.elementor-loop-container',
				'description' => __( 'If left empty, the widget automatically finds the nearest product loop (Loop Grid, Loop Carousel or ul.products). For pages with several loops, enter the selector of the products container.', 'archive-filter-for-elementor' ),
			)
		);

		$this->add_control(
			'panel_mode',
			array(
				'label'   => __( 'Filters layout', 'archive-filter-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'panel',
				'options' => array(
					'panel'  => __( 'Dropdown (opens on button click)', 'archive-filter-for-elementor' ),
					'inline' => __( 'Vertical (always open)', 'archive-filter-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'auto_apply',
			array(
				'label'       => __( 'Apply filters automatically', 'archive-filter-for-elementor' ),
				'type'        => Controls_Manager::SWITCHER,
				'default'     => '',
				'description' => __( 'Apply filters on every option change, without needing the “Apply” button.', 'archive-filter-for-elementor' ),
			)
		);

		$this->add_control(
			'close_on_apply',
			array(
				'label'     => __( 'Close panel after applying', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes',
				'condition' => array( 'panel_mode' => 'panel' ),
			)
		);

		$this->end_controls_section();
	}

	private function section_experience() {
		$this->start_controls_section( 'section_experience', array( 'label' => __( 'User Experience', 'archive-filter-for-elementor' ) ) );
		$this->add_control( 'save_url', array( 'label' => __( 'Save filters in the page URL', 'archive-filter-for-elementor' ), 'type' => Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		$this->add_control( 'options_limit', array( 'label' => __( 'Options before “Show more”', 'archive-filter-for-elementor' ), 'type' => Controls_Manager::NUMBER, 'default' => 6, 'min' => 3, 'max' => 30 ) );
		$this->add_control( 'button_attributes', array( 'label' => __( 'Attributes shown as buttons', 'archive-filter-for-elementor' ), 'type' => Controls_Manager::SELECT2, 'multiple' => true, 'options' => AFE_Query::attribute_taxonomies() ) );
		$swatches = new \Elementor\Repeater();
		$swatches->add_control( 'taxonomy', array( 'label' => __( 'Attribute', 'archive-filter-for-elementor' ), 'type' => Controls_Manager::SELECT, 'options' => AFE_Query::attribute_taxonomies() ) );
		$swatches->add_control( 'slug', array( 'label' => __( 'Option slug', 'archive-filter-for-elementor' ), 'type' => Controls_Manager::TEXT ) );
		$swatches->add_control( 'color', array( 'label' => __( 'Color', 'archive-filter-for-elementor' ), 'type' => Controls_Manager::COLOR ) );
		$this->add_control( 'attribute_swatches', array( 'label' => __( 'Option color swatches', 'archive-filter-for-elementor' ), 'type' => Controls_Manager::REPEATER, 'fields' => $swatches->get_controls(), 'title_field' => '{{{ slug }}}' ) );
		$this->end_controls_section();
	}

	private function style_experience() {
		$this->start_controls_section( 'style_experience', array( 'label' => __( 'Chips & Mobile Panel', 'archive-filter-for-elementor' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array( 'accent' => __( 'Accent color', 'archive-filter-for-elementor' ), 'surface' => __( 'Background', 'archive-filter-for-elementor' ), 'ink' => __( 'Text color', 'archive-filter-for-elementor' ), 'line' => __( 'Border color', 'archive-filter-for-elementor' ) ) as $key => $label ) {
			$this->add_control( 'experience_' . $key, array( 'label' => $label, 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .afe' => '--afe-' . $key . ': {{VALUE}};' ) ) );
		}
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'active_typography', 'selector' => '{{WRAPPER}} .afe__active-chip' ) );
		$this->end_controls_section();
	}

	/**
	 * Content: category tabs.
	 */
	private function section_categories() {
		$this->start_controls_section(
			'section_categories',
			array(
				'label' => __( 'Categories', 'archive-filter-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_categories',
			array(
				'label'   => __( 'Show category bar', 'archive-filter-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);

		$this->add_control(
			'cat_taxonomy',
			array(
				'label'     => __( 'Category taxonomy', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'product_cat',
				'options'   => $this->product_taxonomies(),
				'condition' => array( 'show_categories' => 'yes' ),
			)
		);

		$this->add_control(
			'cat_include',
			array(
				'label'       => __( 'Only these categories', 'archive-filter-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => 'rings, necklaces',
				'description' => __( 'Comma-separated category IDs or slugs. Empty = all categories.', 'archive-filter-for-elementor' ),
				'condition'   => array( 'show_categories' => 'yes' ),
			)
		);

		$this->add_control(
			'cat_exclude',
			array(
				'label'       => __( 'Exclude these categories', 'archive-filter-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => 'uncategorized',
				'description' => __( 'Comma-separated category IDs or slugs.', 'archive-filter-for-elementor' ),
				'condition'   => array( 'show_categories' => 'yes' ),
			)
		);

		$this->add_control(
			'cat_order_by',
			array(
				'label'     => __( 'Order by', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'name',
				'options'   => array(
					'name'    => __( 'Name', 'archive-filter-for-elementor' ),
					'count'   => __( 'Product count', 'archive-filter-for-elementor' ),
					'term_id' => __( 'ID', 'archive-filter-for-elementor' ),
				),
				'condition' => array( 'show_categories' => 'yes' ),
			)
		);

		$this->add_control(
			'cat_order',
			array(
				'label'     => __( 'Order direction', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'ASC',
				'options'   => array(
					'ASC'  => __( 'Ascending', 'archive-filter-for-elementor' ),
					'DESC' => __( 'Descending', 'archive-filter-for-elementor' ),
				),
				'condition' => array( 'show_categories' => 'yes' ),
			)
		);

		$this->add_control(
			'cat_hide_empty',
			array(
				'label'     => __( 'Hide empty categories', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes',
				'condition' => array( 'show_categories' => 'yes' ),
			)
		);

		$this->add_control(
			'cat_limit',
			array(
				'label'       => __( 'Maximum number of categories', 'archive-filter-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 0,
				'min'         => 0,
				'description' => __( 'Zero = no limit. Set this number if the category bar gets too long; on mobile the bar scrolls horizontally.', 'archive-filter-for-elementor' ),
				'condition'   => array( 'show_categories' => 'yes' ),
			)
		);

		$this->add_control(
			'cat_show_count',
			array(
				'label'     => __( 'Show product count in categories', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => '',
				'condition' => array( 'show_categories' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: results bar.
	 */
	private function section_bar() {
		$this->start_controls_section(
			'section_bar',
			array(
				'label' => __( 'Results Bar & Sorting', 'archive-filter-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_results',
			array(
				'label'   => __( 'Show results count', 'archive-filter-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);

		$this->add_control(
			'results_template',
			array(
				'label'       => __( 'Results count text', 'archive-filter-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Showing {shown} products from {categories} categories', 'archive-filter-for-elementor' ),
				'description' => __( 'Placeholders: {shown} number shown, {total} total results, {categories} number of categories.', 'archive-filter-for-elementor' ),
				'condition'   => array( 'show_results' => 'yes' ),
			)
		);

		$this->add_control(
			'show_sort',
			array(
				'label'   => __( 'Show sorting', 'archive-filter-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);

		$this->add_control(
			'sort_options',
			array(
				'label'       => __( 'Sorting options', 'archive-filter-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'default'     => array( 'popularity', 'date', 'price', 'price-desc' ),
				'options'     => $this->sort_options(),
				'condition'   => array( 'show_sort' => 'yes' ),
			)
		);

		$this->add_control(
			'sort_default',
			array(
				'label'     => __( 'Default sorting', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'popularity',
				'options'   => $this->sort_options(),
				'condition' => array( 'show_sort' => 'yes' ),
			)
		);

		$this->add_control(
			'sort_label',
			array(
				'label'     => __( 'Sorting label', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => __( 'Sort by:', 'archive-filter-for-elementor' ),
				'condition' => array( 'show_sort' => 'yes' ),
			)
		);

		$this->add_control(
			'show_filters_button',
			array(
				'label'     => __( 'Show filters button', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes',
				'condition' => array( 'panel_mode' => 'panel' ),
			)
		);

		$this->add_control(
			'filters_button_text',
			array(
				'label'     => __( 'Filters button text', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => __( 'Filters', 'archive-filter-for-elementor' ),
				'condition' => array(
					'show_filters_button' => 'yes',
					'panel_mode'          => 'panel',
				),
			)
		);

		$this->add_control(
			'filters_icon',
			array(
				'label'     => __( 'Filters button icon', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'eicon-filter',
					'library' => 'eicons',
				),
				'condition' => array(
					'show_filters_button' => 'yes',
					'panel_mode'          => 'panel',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: which filters are shown.
	 */
	private function section_filters() {
		$this->start_controls_section(
			'section_filters',
			array(
				'label' => __( 'Filters', 'archive-filter-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'attributes',
			array(
				'label'       => __( 'Attribute filters', 'archive-filter-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => AFE_Query::attribute_taxonomies(),
				'description' => __( 'WooCommerce attributes displayed as checkboxes.', 'archive-filter-for-elementor' ),
			)
		);

		$this->add_control(
			'show_cat_filter',
			array(
				'label'   => __( 'Category filter in panel', 'archive-filter-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => '',
			)
		);

		$this->add_control(
			'show_price',
			array(
				'label'   => __( 'Price filter', 'archive-filter-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);

		$this->add_control(
			'price_max_limit',
			array(
				'label'       => __( 'Slider maximum price', 'archive-filter-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 0,
				'min'         => 0,
				'description' => __( 'Zero = automatically use the highest product price in the store.', 'archive-filter-for-elementor' ),
				'condition'   => array( 'show_price' => 'yes' ),
			)
		);

		$this->add_control(
			'price_step',
			array(
				'label'     => __( 'Price slider step', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => pow( 10, -wc_get_price_decimals() ),
				'min'       => 0.0001,
				'condition' => array( 'show_price' => 'yes' ),
			)
		);

		$this->add_control(
			'show_stock',
			array(
				'label'   => __( 'Stock status filter', 'archive-filter-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);

		$this->add_control(
			'show_on_sale',
			array(
				'label'   => __( 'On-sale products filter', 'archive-filter-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);

		$this->add_control(
			'show_featured',
			array(
				'label'   => __( 'Featured products filter', 'archive-filter-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => '',
			)
		);

		$this->add_control(
			'show_term_counts',
			array(
				'label'       => __( 'Show result count next to each option', 'archive-filter-for-elementor' ),
				'type'        => Controls_Manager::SWITCHER,
				'default'     => 'yes',
				'description' => __( 'Counts are updated live after each filtering.', 'archive-filter-for-elementor' ),
			)
		);

		$this->add_control(
			'term_order_by',
			array(
				'label'   => __( 'Options order', 'archive-filter-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'name',
				'options' => array(
					'name'    => __( 'Name', 'archive-filter-for-elementor' ),
					'count'   => __( 'Product count', 'archive-filter-for-elementor' ),
					'term_id' => __( 'ID', 'archive-filter-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'term_order',
			array(
				'label'   => __( 'Options order direction', 'archive-filter-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'ASC',
				'options' => array(
					'ASC'  => __( 'Ascending', 'archive-filter-for-elementor' ),
					'DESC' => __( 'Descending', 'archive-filter-for-elementor' ),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: editable strings.
	 */
	private function section_labels() {
		$this->start_controls_section(
			'section_labels',
			array(
				'label' => __( 'Texts', 'archive-filter-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$fields = array(
			'cat_all_label'   => array( __( 'Categories “All” button', 'archive-filter-for-elementor' ), __( 'All', 'archive-filter-for-elementor' ) ),
			'cat_group_title' => array( __( 'Category group title', 'archive-filter-for-elementor' ), __( 'Category', 'archive-filter-for-elementor' ) ),
			'price_title'     => array( __( 'Price group title', 'archive-filter-for-elementor' ), __( 'Price range ({currency})', 'archive-filter-for-elementor' ) ),
			'price_to_label'  => array( __( 'Text between the two price inputs', 'archive-filter-for-elementor' ), __( 'to', 'archive-filter-for-elementor' ) ),
			'price_caption'   => array( __( 'Price slider caption', 'archive-filter-for-elementor' ), __( 'Up to {max} {currency}', 'archive-filter-for-elementor' ) ),
			'stock_title'     => array( __( 'Stock group title', 'archive-filter-for-elementor' ), __( 'Stock status', 'archive-filter-for-elementor' ) ),
			'stock_all'       => array( __( 'Stock “All” option', 'archive-filter-for-elementor' ), __( 'All', 'archive-filter-for-elementor' ) ),
			'stock_in'        => array( __( '“In stock” option', 'archive-filter-for-elementor' ), __( 'In stock', 'archive-filter-for-elementor' ) ),
			'stock_out'       => array( __( '“Out of stock” option', 'archive-filter-for-elementor' ), __( 'Out of stock', 'archive-filter-for-elementor' ) ),
			'misc_title'      => array( __( 'Other group title', 'archive-filter-for-elementor' ), __( 'Other', 'archive-filter-for-elementor' ) ),
			'on_sale_label'   => array( __( 'On-sale label', 'archive-filter-for-elementor' ), __( 'On-sale products only', 'archive-filter-for-elementor' ) ),
			'featured_label'  => array( __( 'Featured products label', 'archive-filter-for-elementor' ), __( 'Featured products only', 'archive-filter-for-elementor' ) ),
			'apply_text'      => array( __( 'Apply button text', 'archive-filter-for-elementor' ), __( 'Apply filters', 'archive-filter-for-elementor' ) ),
			'reset_text'      => array( __( 'Clear button text', 'archive-filter-for-elementor' ), __( 'Clear all', 'archive-filter-for-elementor' ) ),
			'panel_note'      => array( __( 'Panel footer text', 'archive-filter-for-elementor' ), __( 'Filters are applied without reloading the page.', 'archive-filter-for-elementor' ) ),
			'empty_text'      => array( __( '“No results found” text', 'archive-filter-for-elementor' ), __( 'No products match these filters.', 'archive-filter-for-elementor' ) ),
			'elsewhere_text'  => array( __( 'Text when results are on other pages', 'archive-filter-for-elementor' ), __( 'Matching products are on other result pages; increase the products per page to see them all.', 'archive-filter-for-elementor' ) ),
		);

		foreach ( $fields as $key => $field ) {
			$this->add_control(
				$key,
				array(
					'label'       => $field[0],
					'type'        => Controls_Manager::TEXT,
					'default'     => $field[1],
					'label_block' => true,
				)
			);
		}

		$this->end_controls_section();
	}

	/**
	 * Style: category tabs.
	 */
	private function style_categories() {
		$this->start_controls_section(
			'style_categories',
			array(
				'label' => __( 'Category Bar', 'archive-filter-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'cat_typography',
				'selector' => '{{WRAPPER}} .afe__cat',
			)
		);

		$this->add_responsive_control(
			'cats_gap',
			array(
				'label'      => __( 'Spacing between categories', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'default'    => array( 'size' => 10 ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'size_units' => array( 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__cats' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'cats_margin',
			array(
				'label'      => __( 'Margin', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'default'    => array(
					'top'    => 0,
					'right'  => 0,
					'bottom' => 24,
					'left'   => 0,
					'unit'   => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .afe__cats' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'cat_padding',
			array(
				'label'      => __( 'Buttons padding', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__cat' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'cat_radius',
			array(
				'label'      => __( 'Border radius', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'default'    => array( 'size' => 999 ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__cat' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'cat_state_tabs' );

		$this->start_controls_tab(
			'cat_state_normal',
			array( 'label' => __( 'Normal', 'archive-filter-for-elementor' ) )
		);

		$this->add_control(
			'cat_color',
			array(
				'label'     => __( 'Text color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__cat' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'cat_bg',
			array(
				'label'     => __( 'Background color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__cat' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'cat_border',
				'selector' => '{{WRAPPER}} .afe__cat',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'cat_state_hover',
			array( 'label' => __( 'Hover', 'archive-filter-for-elementor' ) )
		);

		$this->add_control(
			'cat_hover_color',
			array(
				'label'     => __( 'Text color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__cat:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'cat_hover_bg',
			array(
				'label'     => __( 'Background color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__cat:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'cat_state_active',
			array( 'label' => __( 'Active', 'archive-filter-for-elementor' ) )
		);

		$this->add_control(
			'cat_active_color',
			array(
				'label'     => __( 'Text color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__cat.is-active' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'cat_active_bg',
			array(
				'label'     => __( 'Background color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__cat.is-active' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'cat_active_border',
			array(
				'label'     => __( 'Border color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__cat.is-active' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->end_controls_section();
	}

	/**
	 * Style: results bar.
	 */
	private function style_bar() {
		$this->start_controls_section(
			'style_bar',
			array(
				'label' => __( 'Results Bar', 'archive-filter-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'bar_bg',
			array(
				'label'     => __( 'Background', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__bar' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'bar_border',
				'selector' => '{{WRAPPER}} .afe__bar',
			)
		);

		$this->add_responsive_control(
			'bar_radius',
			array(
				'label'      => __( 'Border radius', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__bar' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'bar_padding',
			array(
				'label'      => __( 'Padding', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__bar' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'count_heading',
			array(
				'label'     => __( 'Results count', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'count_typography',
				'selector' => '{{WRAPPER}} .afe__count',
			)
		);

		$this->add_control(
			'count_color',
			array(
				'label'     => __( 'Text color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__count' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'count_strong_color',
			array(
				'label'     => __( 'Numbers color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__count b' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'sort_heading',
			array(
				'label'     => __( 'Sorting', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'sort_typography',
				'selector' => '{{WRAPPER}} .afe__sort, {{WRAPPER}} .afe__sort-input',
			)
		);

		$this->add_control(
			'sort_color',
			array(
				'label'     => __( 'Text color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__sort'       => 'color: {{VALUE}};',
					'{{WRAPPER}} .afe__sort-input' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'sort_bg',
			array(
				'label'     => __( 'Select background', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__sort-input' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'sort_border',
				'selector' => '{{WRAPPER}} .afe__sort-input',
			)
		);

		$this->add_responsive_control(
			'sort_radius',
			array(
				'label'      => __( 'Select border radius', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .afe__sort-input' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'toggle_heading',
			array(
				'label'     => __( 'Filters Button', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'toggle_typography',
				'selector' => '{{WRAPPER}} .afe__toggle',
			)
		);

		$this->add_control(
			'toggle_color',
			array(
				'label'     => __( 'Text & icon color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__toggle'      => 'color: {{VALUE}};',
					'{{WRAPPER}} .afe__toggle svg'  => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'toggle_bg',
			array(
				'label'     => __( 'Background', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__toggle' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'toggle_bg_hover',
			array(
				'label'     => __( 'Background (hover)', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__toggle:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'toggle_padding',
			array(
				'label'      => __( 'Padding', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__toggle' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'toggle_radius',
			array(
				'label'      => __( 'Border radius', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .afe__toggle' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'toggle_icon_size',
			array(
				'label'     => __( 'Icon size', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 8,
						'max' => 40,
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .afe__toggle-icon'   => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .afe__toggle-icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: filter panel.
	 */
	private function style_panel() {
		$this->start_controls_section(
			'style_panel',
			array(
				'label' => __( 'Filters Panel', 'archive-filter-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'panel_bg',
			array(
				'label'     => __( 'Background', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__panel' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'panel_border',
				'selector' => '{{WRAPPER}} .afe__panel',
			)
		);

		$this->add_responsive_control(
			'panel_radius',
			array(
				'label'      => __( 'Border radius', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__panel' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'panel_padding',
			array(
				'label'      => __( 'Padding', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__panel-inner' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'panel_columns',
			array(
				'label'     => __( 'Columns', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 1,
						'max' => 5,
					),
				),
				// Each device needs its own default: Elementor copies 'default'
				// to every breakpoint, which squeezed 4 columns onto phones.
				'default'        => array( 'size' => 4 ),
				'tablet_default' => array( 'size' => 2 ),
				'mobile_default' => array( 'size' => 1 ),
				'selectors'      => array(
					'{{WRAPPER}} .afe__panel-inner' => 'grid-template-columns: repeat({{SIZE}}, minmax(0, 1fr));',
				),
			)
		);

		$this->add_responsive_control(
			'panel_gap',
			array(
				'label'      => __( 'Columns gap', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 80,
					),
				),
				'default'        => array( 'size' => 28 ),
				'tablet_default' => array( 'size' => 22 ),
				'mobile_default' => array( 'size' => 22 ),
				'selectors'      => array(
					'{{WRAPPER}} .afe__panel-inner' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'group_title_heading',
			array(
				'label'     => __( 'Group titles', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'group_title_typography',
				'selector' => '{{WRAPPER}} .afe__group-title',
			)
		);

		$this->add_control(
			'group_title_color',
			array(
				'label'     => __( 'Title color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__group-title' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'option_heading',
			array(
				'label'     => __( 'Options', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'option_typography',
				'selector' => '{{WRAPPER}} .afe__option, {{WRAPPER}} .afe__chip',
			)
		);

		$this->add_control(
			'option_color',
			array(
				'label'     => __( 'Text color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__option' => 'color: {{VALUE}};',
					'{{WRAPPER}} .afe__chip'   => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'option_spacing',
			array(
				'label'     => __( 'Spacing between options', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .afe__options' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'checkbox_size',
			array(
				'label'     => __( 'Checkbox size', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 12,
						'max' => 32,
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .afe__option input' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'checkbox_border_color',
			array(
				'label'     => __( 'Checkbox border color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__option input' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'checkbox_checked_bg',
			array(
				'label'     => __( 'Checked checkbox color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__option input:checked' => 'background-color: {{VALUE}}; border-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'checkbox_radius',
			array(
				'label'     => __( 'Checkbox border radius', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 12,
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .afe__option input' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'term_count_color',
			array(
				'label'     => __( 'Result count color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__term-count' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'chip_heading',
			array(
				'label'     => __( 'Stock chips', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'chip_bg',
			array(
				'label'     => __( 'Background', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__chip' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'chip_active_bg',
			array(
				'label'     => __( 'Active background', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__chip.is-active' => 'background-color: {{VALUE}}; border-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'chip_active_color',
			array(
				'label'     => __( 'Active text color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__chip.is-active' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'chip_padding',
			array(
				'label'      => __( 'Chip padding', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__chip' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'footer_heading',
			array(
				'label'     => __( 'Panel footer', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'footer_border_color',
			array(
				'label'     => __( 'Divider color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__footer' => 'border-top-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'footer_padding',
			array(
				'label'      => __( 'Footer padding', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__footer' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'note_typography',
				'selector' => '{{WRAPPER}} .afe__note',
			)
		);

		$this->add_control(
			'note_color',
			array(
				'label'     => __( 'Footer text color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__note' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: price range.
	 */
	private function style_price() {
		$this->start_controls_section(
			'style_price',
			array(
				'label'     => __( 'Price filter', 'archive-filter-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_price' => 'yes' ),
			)
		);

		$this->add_control(
			'price_input_bg',
			array(
				'label'     => __( 'Inputs background', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__price-input' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'price_input_color',
			array(
				'label'     => __( 'Inputs text color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__price-input' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'price_input_border',
			array(
				'label'     => __( 'Inputs border color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__price-input' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'price_input_radius',
			array(
				'label'      => __( 'Inputs border radius', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .afe__price-input' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'price_input_typography',
				'selector' => '{{WRAPPER}} .afe__price-input',
			)
		);

		$this->add_control(
			'slider_track_color',
			array(
				'label'     => __( 'Slider rail color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'separator' => 'before',
				'selectors' => array(
					'{{WRAPPER}} .afe__range-track' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'slider_fill_color',
			array(
				'label'     => __( 'Selected range color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__range-fill' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'slider_handle_color',
			array(
				'label'     => __( 'Handles color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__range-input::-webkit-slider-thumb' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .afe__range-input::-moz-range-thumb'     => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'slider_handle_size',
			array(
				'label'     => __( 'Handles size', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 10,
						'max' => 32,
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .afe__range-input'                       => '--afe-thumb-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .afe__range-input::-webkit-slider-thumb' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .afe__range-input::-moz-range-thumb'     => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: apply / reset buttons.
	 */
	private function style_buttons() {
		$this->start_controls_section(
			'style_buttons',
			array(
				'label' => __( 'Panel Buttons', 'archive-filter-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'apply_heading',
			array(
				'label' => __( 'Apply filters button', 'archive-filter-for-elementor' ),
				'type'  => Controls_Manager::HEADING,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'apply_typography',
				'selector' => '{{WRAPPER}} .afe__btn-apply',
			)
		);

		$this->add_control(
			'apply_color',
			array(
				'label'     => __( 'Text color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__btn-apply' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'apply_bg',
			array(
				'label'     => __( 'Background', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__btn-apply' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'apply_bg_hover',
			array(
				'label'     => __( 'Background (hover)', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__btn-apply:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'apply_padding',
			array(
				'label'      => __( 'Padding', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__btn-apply' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'apply_radius',
			array(
				'label'      => __( 'Border radius', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .afe__btn-apply' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'apply_shadow',
				'selector' => '{{WRAPPER}} .afe__btn-apply',
			)
		);

		$this->add_control(
			'reset_heading',
			array(
				'label'     => __( 'Clear button', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'reset_typography',
				'selector' => '{{WRAPPER}} .afe__btn-reset',
			)
		);

		$this->add_control(
			'reset_color',
			array(
				'label'     => __( 'Text color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__btn-reset' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'reset_bg',
			array(
				'label'     => __( 'Background', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__btn-reset' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'reset_border_color',
			array(
				'label'     => __( 'Border color', 'archive-filter-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .afe__btn-reset' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'reset_padding',
			array(
				'label'      => __( 'Padding', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .afe__btn-reset' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'reset_radius',
			array(
				'label'      => __( 'Border radius', 'archive-filter-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .afe__btn-reset' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Get terms for a taxonomy, honouring the widget settings.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param array  $args     Query overrides.
	 * @return array
	 */
	private function get_terms( $taxonomy, $args = array() ) {
		if ( ! $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}

		$args = wp_parse_args(
			$args,
			array(
				'include'    => '',
				'exclude'    => '',
				'orderby'    => 'name',
				'order'      => 'ASC',
				'hide_empty' => true,
				'limit'      => 0,
			)
		);

		$query = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => (bool) $args['hide_empty'],
			'orderby'    => in_array( $args['orderby'], array( 'name', 'count', 'term_id' ), true ) ? $args['orderby'] : 'name',
			'order'      => 'DESC' === strtoupper( (string) $args['order'] ) ? 'DESC' : 'ASC',
		);

		if ( (int) $args['limit'] > 0 ) {
			$query['number'] = (int) $args['limit'];
		}

		$include = $this->parse_term_tokens( $args['include'], $taxonomy );

		if ( $include ) {
			$query['include'] = $include;
		}

		$exclude = $this->parse_term_tokens( $args['exclude'], $taxonomy );

		if ( $exclude ) {
			$query['exclude'] = $exclude;
		}

		$terms = get_terms( $query );

		return is_wp_error( $terms ) ? array() : $terms;
	}

	/**
	 * Turn "12, rings" into term IDs.
	 *
	 * @param string $value    Comma separated IDs or slugs.
	 * @param string $taxonomy Taxonomy name.
	 * @return array<int>
	 */
	private function parse_term_tokens( $value, $taxonomy ) {
		$ids = array();

		foreach ( explode( ',', (string) $value ) as $token ) {
			$token = trim( $token );

			if ( '' === $token ) {
				continue;
			}

			if ( ctype_digit( $token ) ) {
				$ids[] = (int) $token;
				continue;
			}

			$term = get_term_by( 'slug', $token, $taxonomy );

			if ( $term ) {
				$ids[] = (int) $term->term_id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Render the widget.
	 */
	protected function render() {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$settings = $this->get_settings_for_display();

		$mode     = ( isset( $settings['panel_mode'] ) && 'inline' === $settings['panel_mode'] ) ? 'inline' : 'panel';
		$taxonomy = ! empty( $settings['cat_taxonomy'] ) ? $settings['cat_taxonomy'] : 'product_cat';

		$categories = $this->get_terms(
			$taxonomy,
			array(
				'include'    => isset( $settings['cat_include'] ) ? $settings['cat_include'] : '',
				'exclude'    => isset( $settings['cat_exclude'] ) ? $settings['cat_exclude'] : '',
				'orderby'    => isset( $settings['cat_order_by'] ) ? $settings['cat_order_by'] : 'name',
				'order'      => isset( $settings['cat_order'] ) ? $settings['cat_order'] : 'ASC',
				'hide_empty' => isset( $settings['cat_hide_empty'] ) && 'yes' === $settings['cat_hide_empty'],
				'limit'      => isset( $settings['cat_limit'] ) ? (int) $settings['cat_limit'] : 0,
			)
		);

		$attributes  = AFE_Query::attribute_taxonomies();
		$selected    = array_values( array_filter( (array) ( isset( $settings['attributes'] ) ? $settings['attributes'] : array() ) ) );
		$price       = AFE_Query::price_range();
		$price       = array_map( array( 'AFE_Query', 'price_bound' ), $price );
		$symbol      = get_woocommerce_currency_symbol();
		$sorts       = $this->sort_options();
		$chosen_sort = array_values( array_intersect( array_keys( $sorts ), (array) ( isset( $settings['sort_options'] ) ? $settings['sort_options'] : array() ) ) );

		$group_taxonomies = array();

		if ( ! empty( $settings['show_cat_filter'] ) && 'yes' === $settings['show_cat_filter'] && taxonomy_exists( $taxonomy ) ) {
			$group_taxonomies[] = $taxonomy;
		}

		foreach ( $selected as $attr_tax ) {
			if ( isset( $attributes[ $attr_tax ] ) ) {
				$group_taxonomies[] = $attr_tax;
			}
		}

		$pmin = (float) $price['min'];
		$pmax = (float) $price['max'];

		if ( ! empty( $settings['price_max_limit'] ) && (float) $settings['price_max_limit'] > 0 ) {
			$pmax = min( $pmax, (float) $settings['price_max_limit'] );
		}
		$precision = pow( 10, wc_get_price_decimals() );
		$pmin = floor( $pmin * $precision ) / $precision;
		$pmax = ceil( $pmax * $precision ) / $precision;

		if ( $pmax <= $pmin ) {
			$pmax = $pmin + 1;
		}

		$step = ! empty( $settings['price_step'] ) ? (float) $settings['price_step'] : 1;

		$config = array(
			'stateKey' => 'afe_' . $this->get_id(),
			'saveUrl' => ! isset( $settings['save_url'] ) || 'yes' === $settings['save_url'],
			'optionsLimit' => max( 3, (int) ( $settings['options_limit'] ?? 6 ) ),
			'buttonAttributes' => (array) ( $settings['button_attributes'] ?? array() ),
			'swatches' => (array) ( $settings['attribute_swatches'] ?? array() ),
			'labels' => array(
				'clear' => __( 'Clear all filters', 'archive-filter-for-elementor' ),
				'remove' => __( 'Remove', 'archive-filter-for-elementor' ),
				'price' => __( 'Price range', 'archive-filter-for-elementor' ),
				'loading' => __( 'Loading products…', 'archive-filter-for-elementor' ),
				'search' => __( 'Search options…', 'archive-filter-for-elementor' ),
				'more' => __( 'Show more', 'archive-filter-for-elementor' ),
				'less' => __( 'Show less', 'archive-filter-for-elementor' ),
				'close' => __( 'Close filters', 'archive-filter-for-elementor' ),
				'apply' => __( 'Show {count} products', 'archive-filter-for-elementor' ),
				'removePrice' => __( 'Remove price limit', 'archive-filter-for-elementor' ),
				/* translators: {selector} is the CSS selector entered in the widget settings. */
				'targetInvalid' => __( 'The selector "{selector}" is not a valid CSS selector.', 'archive-filter-for-elementor' ),
				/* translators: {selector} is the CSS selector entered in the widget settings. */
				'targetFallback' => __( 'No element matches the product cards selector "{selector}". The filter is using the automatically detected product loop instead. Fix or clear the selector in Connection & Behavior.', 'archive-filter-for-elementor' ),
				/* translators: {selector} is the CSS selector entered in the widget settings. */
				'targetMissing' => __( 'No element matches the product cards selector "{selector}", and no product loop was found automatically. The filter will not work until this is fixed in Connection & Behavior.', 'archive-filter-for-elementor' ),
				'targetNone' => __( 'No product loop was found on this page. Add a Loop Grid or products widget, or enter the product cards selector in Connection & Behavior.', 'archive-filter-for-elementor' ),
			),
			'ajax'            => admin_url( 'admin-ajax.php' ),
			'mode'            => $mode,
			'target'          => isset( $settings['loop_selector'] ) ? $settings['loop_selector'] : '',
			'categoryTaxonomy' => $taxonomy,
			/** Pages downloaded at most in compatibility mode (loops without server-side support). */
			'legacyPageLimit' => max( 1, (int) apply_filters( 'afe_legacy_page_limit', 20 ) ),
			'loadErrorText'   => __( 'Products did not finish loading. Please apply the filters again.', 'archive-filter-for-elementor' ),
			'requestErrorText' => __( 'Loading results failed. Please try again.', 'archive-filter-for-elementor' ),
			'autoApply'       => isset( $settings['auto_apply'] ) && 'yes' === $settings['auto_apply'],
			'closeOnApply'    => isset( $settings['close_on_apply'] ) && 'yes' === $settings['close_on_apply'],
			'resultsTemplate' => isset( $settings['results_template'] ) ? $settings['results_template'] : '',
			'emptyText'       => isset( $settings['empty_text'] ) ? $settings['empty_text'] : '',
			'elsewhereText'   => isset( $settings['elsewhere_text'] ) ? $settings['elsewhere_text'] : '',
			'categories'      => count( $categories ),
			'taxonomies'      => array_values( array_unique( $group_taxonomies ) ),
			'defaultSort'     => isset( $settings['sort_default'] ) ? $settings['sort_default'] : '',
			'price'           => array(
				'min'  => $pmin,
				'max'  => $pmax,
				'step' => $step,
			),
		);

		$classes = array( 'afe', 'afe--' . $mode );

		if ( 'panel' === $mode ) {
			$classes[] = 'is-collapsed';
		}
		?>
		<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-settings="<?php echo esc_attr( wp_json_encode( $config ) ); ?>" data-afe-root>
			<?php
			if ( 'yes' === ( isset( $settings['show_categories'] ) ? $settings['show_categories'] : '' ) && $categories ) {
				$this->render_categories( $categories, $settings );
			}
			?>
			<div class="afe__bar">
				<div class="afe__bar-start">
					<?php if ( isset( $settings['show_results'] ) && 'yes' === $settings['show_results'] ) : ?>
						<p class="afe__count">
							<?php
							echo wp_kses(
								$this->results_template_markup( isset( $settings['results_template'] ) ? $settings['results_template'] : '', count( $categories ), 0 ),
								array( 'b' => array() )
							);
							?>
						</p>
					<?php endif; ?>
				</div>
				<div class="afe__bar-end">
					<?php if ( ! empty( $chosen_sort ) && isset( $settings['show_sort'] ) && 'yes' === $settings['show_sort'] ) : ?>
						<label class="afe__sort">
							<span class="afe__sort-label"><?php echo esc_html( isset( $settings['sort_label'] ) ? $settings['sort_label'] : '' ); ?></span>
							<select class="afe__sort-input" aria-label="<?php echo esc_attr( isset( $settings['sort_label'] ) ? $settings['sort_label'] : '' ); ?>">
								<?php foreach ( $chosen_sort as $sort_key ) : ?>
									<option value="<?php echo esc_attr( $sort_key ); ?>" <?php selected( $sort_key, isset( $settings['sort_default'] ) ? $settings['sort_default'] : '' ); ?>>
										<?php echo esc_html( $sorts[ $sort_key ] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</label>
					<?php endif; ?>

					<?php if ( 'panel' === $mode && isset( $settings['show_filters_button'] ) && 'yes' === $settings['show_filters_button'] ) : ?>
						<button type="button" class="afe__toggle" aria-expanded="false">
							<?php if ( ! empty( $settings['filters_icon']['value'] ) ) : ?>
								<span class="afe__toggle-icon" aria-hidden="true">
									<?php Icons_Manager::render_icon( $settings['filters_icon'], array( 'aria-hidden' => 'true' ) ); ?>
								</span>
							<?php endif; ?>
							<span class="afe__toggle-text"><?php echo esc_html( isset( $settings['filters_button_text'] ) ? $settings['filters_button_text'] : '' ); ?></span>
						</button>
					<?php endif; ?>
				</div>
			</div>
			<?php $this->render_panel( $settings, $attributes, $selected, $taxonomy, $pmin, $pmax, $step, $symbol ); ?>
		</div>
		<?php
	}

	/**
	 * Category tabs markup.
	 *
	 * @param array $categories Terms.
	 * @param array $settings   Widget settings.
	 */
	private function render_categories( $categories, $settings ) {
		$all_label  = isset( $settings['cat_all_label'] ) ? $settings['cat_all_label'] : __( 'All', 'archive-filter-for-elementor' );
		$show_count = isset( $settings['cat_show_count'] ) && 'yes' === $settings['cat_show_count'];
		?>
		<?php // Real links keep the category pages crawlable; the script filters in place on a normal click. ?>
		<nav class="afe__cats" aria-label="<?php esc_attr_e( 'Product categories', 'archive-filter-for-elementor' ); ?>">
			<?php $this->render_category_item( '', $all_label, function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '', true ); ?>
			<?php foreach ( $categories as $term ) : ?>
				<?php
				$link = get_term_link( $term );
				$this->render_category_item( $term->slug, $term->name, is_wp_error( $link ) ? '' : $link, false, $show_count ? (int) $term->count : null );
				?>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * One item of the category bar: a link when the category has a URL.
	 *
	 * @param string   $slug   Term slug, empty for "all".
	 * @param string   $label  Visible text.
	 * @param string   $url    Category URL.
	 * @param bool     $active Whether the item starts active.
	 * @param int|null $count  Product count to show, if any.
	 */
	private function render_category_item( $slug, $label, $url, $active, $count = null ) {
		$attributes = sprintf(
			'class="afe__cat%1$s" data-afe-cat="%2$s" aria-current="%3$s"',
			$active ? ' is-active' : '',
			esc_attr( $slug ),
			$active ? 'true' : 'false'
		);
		$content = esc_html( $label );
		if ( null !== $count ) {
			$content .= ' <span class="afe__cat-count">' . esc_html( number_format_i18n( $count ) ) . '</span>';
		}
		if ( $url ) {
			printf( '<a href="%1$s" %2$s>%3$s</a>', esc_url( $url ), $attributes, $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			printf( '<button type="button" %1$s>%2$s</button>', $attributes, $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Filter panel markup.
	 *
	 * @param array  $s          Settings.
	 * @param array  $attributes Attribute taxonomies.
	 * @param array  $selected   Chosen attribute taxonomies.
	 * @param string $taxonomy   Category taxonomy.
	 * @param float  $pmin       Price min.
	 * @param float  $pmax       Price max.
	 * @param float  $step       Price step.
	 * @param string $symbol     Currency symbol.
	 */
	private function render_panel( $s, $attributes, $selected, $taxonomy, $pmin, $pmax, $step, $symbol ) {
		$counts   = isset( $s['show_term_counts'] ) && 'yes' === $s['show_term_counts'];
		$order_by = isset( $s['term_order_by'] ) ? $s['term_order_by'] : 'name';
		$order    = isset( $s['term_order'] ) ? $s['term_order'] : 'ASC';
		?>
		<div class="afe__panel" id="afe-panel-<?php echo esc_attr( $this->get_id() ); ?>">
			<div class="afe__panel-inner">
				<?php
				foreach ( $selected as $attr_tax ) :
					if ( ! isset( $attributes[ $attr_tax ] ) ) {
						continue;
					}

					$terms = $this->get_terms(
						$attr_tax,
						array(
							'orderby'    => $order_by,
							'order'      => $order,
							'hide_empty' => true,
						)
					);

					if ( ! $terms ) {
						continue;
					}
					?>
					<div class="afe__group" data-afe-group="attribute" data-taxonomy="<?php echo esc_attr( $attr_tax ); ?>">
						<h4 class="afe__group-title"><?php echo esc_html( $attributes[ $attr_tax ] ); ?></h4>
						<div class="afe__options">
							<?php foreach ( $terms as $term ) : ?>
								<label class="afe__option">
									<input type="checkbox" value="<?php echo esc_attr( $term->slug ); ?>" data-term="<?php echo esc_attr( $term->term_id ); ?>" data-afe-attr="<?php echo esc_attr( $attr_tax ); ?>">
									<span class="afe__option-label"><?php echo esc_html( $term->name ); ?></span>
									<?php if ( $counts ) : ?>
										<span class="afe__term-count" data-tax="<?php echo esc_attr( $attr_tax ); ?>" data-term="<?php echo esc_attr( $term->term_id ); ?>"><?php echo esc_html( number_format_i18n( (int) $term->count ) ); ?></span>
									<?php endif; ?>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endforeach; ?>

				<?php if ( ! empty( $s['show_price'] ) && 'yes' === $s['show_price'] ) : ?>
					<div class="afe__group" data-afe-group="price">
						<h4 class="afe__group-title"><?php echo esc_html( str_replace( '{currency}', $symbol, isset( $s['price_title'] ) ? $s['price_title'] : '' ) ); ?></h4>
						<div class="afe__price" data-afe-price data-min="<?php echo esc_attr( $pmin ); ?>" data-max="<?php echo esc_attr( $pmax ); ?>" data-step="<?php echo esc_attr( $step ); ?>">
							<div class="afe__price-inputs">
								<input type="text" class="afe__price-input afe__input--min" value="<?php echo esc_attr( number_format( $pmin, wc_get_price_decimals(), '.', ',' ) ); ?>" inputmode="decimal" aria-label="<?php esc_attr_e( 'Minimum price', 'archive-filter-for-elementor' ); ?>">
								<span class="afe__price-sep"><?php echo esc_html( isset( $s['price_to_label'] ) ? $s['price_to_label'] : '' ); ?></span>
								<input type="text" class="afe__price-input afe__input--max" value="<?php echo esc_attr( number_format( $pmax, wc_get_price_decimals(), '.', ',' ) ); ?>" inputmode="decimal" aria-label="<?php esc_attr_e( 'Maximum price', 'archive-filter-for-elementor' ); ?>">
							</div>
							<div class="afe__range">
								<span class="afe__range-track" aria-hidden="true"></span>
								<span class="afe__range-fill" aria-hidden="true"></span>
								<input type="range" class="afe__range-input afe__range--min" min="<?php echo esc_attr( $pmin ); ?>" max="<?php echo esc_attr( $pmax ); ?>" step="<?php echo esc_attr( $step ); ?>" value="<?php echo esc_attr( $pmin ); ?>" aria-label="<?php esc_attr_e( 'Minimum price', 'archive-filter-for-elementor' ); ?>">
								<input type="range" class="afe__range-input afe__range--max" min="<?php echo esc_attr( $pmin ); ?>" max="<?php echo esc_attr( $pmax ); ?>" step="<?php echo esc_attr( $step ); ?>" value="<?php echo esc_attr( $pmax ); ?>" aria-label="<?php esc_attr_e( 'Maximum price', 'archive-filter-for-elementor' ); ?>">
							</div>
							<p class="afe__price-caption">
								<?php
								$caption = isset( $s['price_caption'] ) ? $s['price_caption'] : '';
								echo esc_html( str_replace( array( '{max}', '{currency}' ), array( number_format_i18n( $pmax ), $symbol ), $caption ) );
								?>
							</p>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( isset( $s['show_cat_filter'] ) && 'yes' === $s['show_cat_filter'] ) :
					$cat_terms = $this->get_terms(
						$taxonomy,
						array(
							'orderby'    => $order_by,
							'order'      => $order,
							'hide_empty' => true,
						)
					);

					if ( $cat_terms ) :
						?>
						<div class="afe__group" data-afe-group="category" data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>">
							<h4 class="afe__group-title"><?php echo esc_html( isset( $s['cat_group_title'] ) ? $s['cat_group_title'] : '' ); ?></h4>
							<div class="afe__options">
								<?php foreach ( $cat_terms as $term ) : ?>
									<label class="afe__option">
										<input type="checkbox" value="<?php echo esc_attr( $term->slug ); ?>" data-term="<?php echo esc_attr( $term->term_id ); ?>" data-afe-cat-filter>
										<span class="afe__option-label"><?php echo esc_html( $term->name ); ?></span>
										<?php if ( $counts ) : ?>
											<span class="afe__term-count" data-tax="<?php echo esc_attr( $taxonomy ); ?>" data-term="<?php echo esc_attr( $term->term_id ); ?>"><?php echo esc_html( number_format_i18n( (int) $term->count ) ); ?></span>
										<?php endif; ?>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( isset( $s['show_stock'] ) && 'yes' === $s['show_stock'] ) : ?>
					<div class="afe__group" data-afe-group="stock">
						<h4 class="afe__group-title"><?php echo esc_html( isset( $s['stock_title'] ) ? $s['stock_title'] : '' ); ?></h4>
						<div class="afe__chips">
							<button type="button" class="afe__chip is-active" data-afe-stock=""><?php echo esc_html( isset( $s['stock_all'] ) ? $s['stock_all'] : '' ); ?></button>
							<button type="button" class="afe__chip" data-afe-stock="instock"><?php echo esc_html( isset( $s['stock_in'] ) ? $s['stock_in'] : '' ); ?></button>
							<button type="button" class="afe__chip" data-afe-stock="outofstock"><?php echo esc_html( isset( $s['stock_out'] ) ? $s['stock_out'] : '' ); ?></button>
						</div>
					</div>
				<?php endif; ?>

				<?php
				$misc = ( isset( $s['show_on_sale'] ) && 'yes' === $s['show_on_sale'] ) || ( isset( $s['show_featured'] ) && 'yes' === $s['show_featured'] );

				if ( $misc ) :
					?>
					<div class="afe__group" data-afe-group="misc">
						<h4 class="afe__group-title"><?php echo esc_html( isset( $s['misc_title'] ) ? $s['misc_title'] : '' ); ?></h4>
						<div class="afe__options">
							<?php if ( isset( $s['show_on_sale'] ) && 'yes' === $s['show_on_sale'] ) : ?>
								<label class="afe__option">
									<input type="checkbox" data-afe-toggle="on_sale">
									<span class="afe__option-label"><?php echo esc_html( isset( $s['on_sale_label'] ) ? $s['on_sale_label'] : '' ); ?></span>
								</label>
							<?php endif; ?>
							<?php if ( isset( $s['show_featured'] ) && 'yes' === $s['show_featured'] ) : ?>
								<label class="afe__option">
									<input type="checkbox" data-afe-toggle="featured">
									<span class="afe__option-label"><?php echo esc_html( isset( $s['featured_label'] ) ? $s['featured_label'] : '' ); ?></span>
								</label>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<div class="afe__footer">
				<button type="button" class="afe__btn afe__btn-apply"><?php echo esc_html( isset( $s['apply_text'] ) ? $s['apply_text'] : '' ); ?></button>
				<button type="button" class="afe__btn afe__btn-reset"><?php echo esc_html( isset( $s['reset_text'] ) ? $s['reset_text'] : '' ); ?></button>
				<p class="afe__note"><?php echo esc_html( isset( $s['panel_note'] ) ? $s['panel_note'] : '' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Build the "showing x of y categories" markup.
	 *
	 * @param string $template   Template with {shown}, {total}, {categories}.
	 * @param int    $categories Category count.
	 * @param int    $shown      Shown products.
	 * @return string
	 */
	private function results_template_markup( $template, $categories, $shown ) {
		return str_replace(
			array( '{shown}', '{total}', '{categories}' ),
			array(
				'<b>' . esc_html( number_format_i18n( $shown ) ) . '</b>',
				'<b>' . esc_html( number_format_i18n( $shown ) ) . '</b>',
				'<b>' . esc_html( number_format_i18n( $categories ) ) . '</b>',
			),
			(string) $template
		);
	}
}
