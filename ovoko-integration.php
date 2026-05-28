<?php
/**
 * Plugin Name: Ovoko API Integration for WooCommerce
 * Description: Custom WooCommerce plugin to integrate with the Ovoko (rrr.lt) API. Adds product meta boxes and category custom fields.
 * Version: 1.2.1
 * Author: Bassel
 * Text Domain: ovoko-integration
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Define API constants (Placeholders - adjust endpoints as per actual Ovoko API documentation)
define( 'OVOKO_DEMO_API_BASE', 'https://api.rrr.lt' ); 
define( 'OVOKO_DEMO_API_USER', 'demoapi' );
define( 'OVOKO_DEMO_API_PASS', 'XbsUi56RDjRDGAa5' );

// Require component files
require_once plugin_dir_path( __FILE__ ) . 'includes/admin-dashboard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin-ui.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/api-handler.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/ajax-handler.php';
