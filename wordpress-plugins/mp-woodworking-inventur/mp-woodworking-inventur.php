<?php
/**
 * Plugin Name: MP Woodworking Inventur
 * Description: Inventur-Packliste im WordPress-Dashboard: Fotos mit nummerierten Markierungen, Abhakliste, geräteübergreifend gespeicherte Haken, Shop-Abgleich mit WooCommerce und Excel-Export.
 * Version: 1.1.0
 * Author: MP Woodworking
 * Text Domain: mp-woodworking-inventur
 * Requires at least: 6.6
 * Requires PHP: 8.1
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MPW_INV_VERSION', '1.1.0' );
define( 'MPW_INV_FILE', __FILE__ );
define( 'MPW_INV_DIR', plugin_dir_path( __FILE__ ) );

if ( class_exists( 'MPW_Inventory' ) ) {
	return; // Bereits geladen (z. B. alte Core-Testversion mit Inventur).
}

require_once MPW_INV_DIR . 'includes/class-mpw-inventory.php';
require_once MPW_INV_DIR . 'includes/class-mpw-inventory-items.php';
require_once MPW_INV_DIR . 'includes/class-mpw-inventory-shop.php';
require_once MPW_INV_DIR . 'includes/class-mpw-xlsx.php';

add_action( 'plugins_loaded', array( 'MPW_Inventory', 'init' ) );
add_action( 'plugins_loaded', array( 'MPW_Inventory_Shop', 'init' ) );
