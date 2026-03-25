<?php
/**
 * Uninstall handler.
 *
 * Default behavior: keep data on uninstall.
 * Opt-in cleanup: define MM_PLG_STICKY_CONTACT_DELETE_DATA_ON_UNINSTALL as true.
 *
 * @package MM_Plugin_Sticky_Contact
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'MM_PLG_STICKY_CONTACT_DELETE_DATA_ON_UNINSTALL' ) || true !== MM_PLG_STICKY_CONTACT_DELETE_DATA_ON_UNINSTALL ) {
	return;
}

if ( ! function_exists( 'get_posts' ) ) {
	return;
}

$posts = get_posts(
	array(
		'post_type'      => 'mm_sticky_contact',
		'post_status'    => 'any',
		'numberposts'    => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'cache_results'  => false,
		'suppress_filters' => true,
	)
);

foreach ( $posts as $post_id ) {
	wp_delete_post( (int) $post_id, true );
}

