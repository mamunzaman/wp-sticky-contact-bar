<?php
/**
 * Registers the Sticky Contacts CPT.
 *
 * @package MM_Plugin_Sticky_Contact
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CPT registration.
 */
final class MM_Plg_Sticky_Contact_CPT {

	public const POST_TYPE = 'mm_sticky_contact';

	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
	}

	public static function register(): void {
		$labels = array(
			'name'               => __( 'Sticky Contacts', 'mm-plg-sticky-contact' ),
			'singular_name'      => __( 'Sticky Contact', 'mm-plg-sticky-contact' ),
			'add_new'            => __( 'Add New', 'mm-plg-sticky-contact' ),
			'add_new_item'       => __( 'Add New Sticky Contact', 'mm-plg-sticky-contact' ),
			'edit_item'          => __( 'Edit Sticky Contact', 'mm-plg-sticky-contact' ),
			'new_item'           => __( 'New Sticky Contact', 'mm-plg-sticky-contact' ),
			'view_item'          => __( 'View Sticky Contact', 'mm-plg-sticky-contact' ),
			'search_items'       => __( 'Search Sticky Contacts', 'mm-plg-sticky-contact' ),
			'not_found'          => __( 'No sticky contacts found.', 'mm-plg-sticky-contact' ),
			'not_found_in_trash' => __( 'No sticky contacts found in Trash.', 'mm-plg-sticky-contact' ),
			'menu_name'          => __( 'Sticky Contacts', 'mm-plg-sticky-contact' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'             => $labels,
				'public'             => false,
				'show_ui'            => true,
				'show_in_menu'       => true,
				'menu_icon'          => 'dashicons-phone',
				'capability_type'    => 'post',
				'hierarchical'       => false,
				'supports'           => array( 'title' ),
				'has_archive'        => false,
				'rewrite'            => false,
				'query_var'          => false,
				'publicly_queryable' => false,
			)
		);
	}
}
