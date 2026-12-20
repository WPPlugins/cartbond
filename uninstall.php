<?php
/**
 * Runs when the plugin is deleted. Removes settings only when the shop asked for it.
 * WooCommerce orders (and their advance orders) are never touched.
 *
 * @package CartBond
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$cartbond_options = get_option( 'cartbond_options', array() );

if ( is_array( $cartbond_options ) && ! empty( $cartbond_options['delete_data'] ) ) {
	delete_option( 'cartbond_options' );
	delete_option( 'woocommerce_cartbond_settings' );
}
