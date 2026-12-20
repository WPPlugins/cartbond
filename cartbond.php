<?php
/**
 * Plugin Name:          CartBond – COD Advance Payment for WooCommerce
 * Plugin URI:           https://oneclickorderpro.com/cartbond/
 * Description:          Cash on delivery with a small advance: buyers pay part of the order online now and the rest in cash when it arrives. Works with the block and classic checkout.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Plugin Nest
 * Author URI:           https://profiles.wordpress.org/pluginnest/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          cartbond
 * Domain Path:          /languages
 * WC requires at least: 8.5
 * WC tested up to:      11.3
 *
 * @package CartBond
 */

defined( 'ABSPATH' ) || exit;

define( 'CARTBOND_VERSION', '1.0.0' );
define( 'CARTBOND_FILE', __FILE__ );
define( 'CARTBOND_DIR', plugin_dir_path( __FILE__ ) );
define( 'CARTBOND_URL', plugin_dir_url( __FILE__ ) );

require_once CARTBOND_DIR . 'includes/class-plugin.php';

// Tell WooCommerce we work with its order tables (HPOS) and with the block cart and checkout.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CARTBOND_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CARTBOND_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'CartBond\Plugin', 'instance' ) );
