<?php
/**
 * Plugin Name:       Bone FAQ Manager
 * Description:       Manage FAQs from wp-admin and display them anywhere with a searchable, filterable accordion using the [bone_faq] shortcode. Works with Elementor, the block editor and any theme.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            ADX Depot
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bone-faq
 */

defined( 'ABSPATH' ) || exit;

define( 'BFAQ_VERSION', '1.1.0' );
define( 'BFAQ_FILE', __FILE__ );
define( 'BFAQ_DIR', plugin_dir_path( __FILE__ ) );
define( 'BFAQ_URL', plugin_dir_url( __FILE__ ) );
define( 'BFAQ_POST_TYPE', 'bfaq' );
define( 'BFAQ_TAXONOMY', 'bfaq_category' );
define( 'BFAQ_OPTION', 'bfaq_settings' );

require_once BFAQ_DIR . 'includes/class-bfaq-shortcode.php';
if ( is_admin() ) {
	require_once BFAQ_DIR . 'includes/class-bfaq-admin.php';
	require_once BFAQ_DIR . 'includes/class-bfaq-import.php';
}

/**
 * Core: content types, settings and assets.
 */
final class BFAQ_Plugin {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_content' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );

		// Elementor renders widgets in its editor preview via AJAX, after the page
		// has loaded, so load the assets up front there.
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'elementor/preview/enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		BFAQ_Shortcode::init();

		if ( is_admin() ) {
			BFAQ_Admin::init();
			BFAQ_Import::init();
		}
	}

	public static function register_content() {
		register_post_type(
			BFAQ_POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'FAQs', 'bone-faq' ),
					'singular_name'      => __( 'FAQ', 'bone-faq' ),
					'menu_name'          => __( 'FAQs', 'bone-faq' ),
					'all_items'          => __( 'All FAQs', 'bone-faq' ),
					'add_new'            => __( 'Add FAQ', 'bone-faq' ),
					'add_new_item'       => __( 'Add New FAQ', 'bone-faq' ),
					'edit_item'          => __( 'Edit FAQ', 'bone-faq' ),
					'new_item'           => __( 'New FAQ', 'bone-faq' ),
					'search_items'       => __( 'Search FAQs', 'bone-faq' ),
					'not_found'          => __( 'No FAQs found.', 'bone-faq' ),
					'not_found_in_trash' => __( 'No FAQs found in Trash.', 'bone-faq' ),
				),
				// FAQs are only ever shown through the shortcode, so they get no
				// public URLs of their own (no thin pages, no rewrite rules to flush).
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => true,
				'exclude_from_search' => true,
				'menu_position'       => 25,
				'menu_icon'           => 'dashicons-editor-help',
				'supports'            => array( 'title', 'editor', 'page-attributes', 'revisions' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);

		register_taxonomy(
			BFAQ_TAXONOMY,
			BFAQ_POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'FAQ Categories', 'bone-faq' ),
					'singular_name' => __( 'FAQ Category', 'bone-faq' ),
					'menu_name'     => __( 'Categories', 'bone-faq' ),
					'all_items'     => __( 'All Categories', 'bone-faq' ),
					'edit_item'     => __( 'Edit Category', 'bone-faq' ),
					'add_new_item'  => __( 'Add New Category', 'bone-faq' ),
					'search_items'  => __( 'Search Categories', 'bone-faq' ),
					'not_found'     => __( 'No categories found.', 'bone-faq' ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'hierarchical'      => true,
				'rewrite'           => false,
			)
		);
	}

	public static function register_assets() {
		wp_register_style( 'bone-faq', BFAQ_URL . 'assets/css/bone-faq.css', array(), BFAQ_VERSION );
		wp_register_script( 'bone-faq', BFAQ_URL . 'assets/js/bone-faq.js', array(), BFAQ_VERSION, true );
	}

	/**
	 * Assets are only loaded on pages that actually render the shortcode.
	 */
	public static function enqueue_assets() {
		if ( ! wp_style_is( 'bone-faq', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'bone-faq' );
		wp_enqueue_script( 'bone-faq' );
	}

	public static function defaults() {
		return array(
			'eyebrow'            => get_bloginfo( 'name' ),
			'title'              => __( 'How can we help?', 'bone-faq' ),
			'intro'              => __( 'Find answers to common questions about ordering, delivery, products and services.', 'bone-faq' ),
			'search_placeholder' => __( 'Search frequently asked questions...', 'bone-faq' ),
			'all_label'          => __( 'All', 'bone-faq' ),
			'no_results'         => __( 'No questions match your search. Try different keywords.', 'bone-faq' ),
			'theme'              => 'light',
			'accent'             => '',
			'accent_text'        => '',
			'contact_enabled'    => 1,
			'contact_title'      => __( 'Still have a question?', 'bone-faq' ),
			'contact_text'       => __( 'Our team is here to help with products, orders and project enquiries.', 'bone-faq' ),
			'button_text'        => __( 'Contact us', 'bone-faq' ),
			'button_url'         => '',
			'button_new_tab'     => 0,
			'schema'             => 1,
		);
	}

	public static function settings() {
		$saved    = get_option( BFAQ_OPTION, array() );
		$defaults = self::defaults();
		$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );

		// Header/contact text may be cleared on purpose to hide it; these may not.
		foreach ( array( 'search_placeholder', 'all_label', 'no_results' ) as $key ) {
			if ( '' === trim( (string) $settings[ $key ] ) ) {
				$settings[ $key ] = $defaults[ $key ];
			}
		}
		return $settings;
	}
}

BFAQ_Plugin::init();
