<?php
/**
 * Plugin Name: MM Sticky Contact Bar
 * Description: Create and manage sticky contact entries with per-page assignment and configurable behavior.
 * Version: 1.0.0
 * Author: MM
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Tested up to: 6.8
 * Text Domain: mm-plg-sticky-contact
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package MM_Plugin_Sticky_Contact
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MM_PLG_STICKY_CONTACT_VERSION', '1.0.0' );
define( 'MM_PLG_STICKY_CONTACT_PATH', plugin_dir_path( __FILE__ ) );
define( 'MM_PLG_STICKY_CONTACT_URL', plugin_dir_url( __FILE__ ) );

require_once MM_PLG_STICKY_CONTACT_PATH . 'includes/class-mm-plg-sticky-contact-cpt.php';
require_once MM_PLG_STICKY_CONTACT_PATH . 'includes/class-mm-plg-sticky-contact-meta.php';
require_once MM_PLG_STICKY_CONTACT_PATH . 'includes/class-mm-plg-sticky-contact-admin-list.php';
require_once MM_PLG_STICKY_CONTACT_PATH . 'includes/class-mm-plg-sticky-contact-frontend.php';

/**
 * Loads plugin components.
 */
function mm_plg_sticky_contact_boot() {
	load_plugin_textdomain(
		'mm-plg-sticky-contact',
		false,
		dirname( plugin_basename( __FILE__ ) ) . '/languages'
	);

	if ( class_exists( 'MM_Plg_Sticky_Contact_CPT' ) ) {
		MM_Plg_Sticky_Contact_CPT::init();
	}

	if ( class_exists( 'MM_Plg_Sticky_Contact_Meta' ) ) {
		MM_Plg_Sticky_Contact_Meta::init();
	}

	if ( class_exists( 'MM_Plg_Sticky_Contact_Admin_List' ) ) {
		MM_Plg_Sticky_Contact_Admin_List::init();
	}

	if ( class_exists( 'MM_Plg_Sticky_Contact_Frontend' ) ) {
		MM_Plg_Sticky_Contact_Frontend::init();
	}
}
add_action( 'plugins_loaded', 'mm_plg_sticky_contact_boot' );
