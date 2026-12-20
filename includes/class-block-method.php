<?php
/**
 * The payment method in the block checkout.
 *
 * @package CartBond
 */

namespace CartBond;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the block checkout about "Cash on delivery with advance".
 */
final class Block_Method extends AbstractPaymentMethodType {

	/**
	 * Payment method name, the same as the gateway ID.
	 *
	 * @var string
	 */
	protected $name = 'cartbond';

	/**
	 * Nothing to load up front.
	 */
	public function initialize() {
		$this->settings = Settings::get();
	}

	/**
	 * Whether the method is switched on. WooCommerce still asks the gateway whether it fits the cart.
	 *
	 * @return bool
	 */
	public function is_active() {
		return Settings::gateway_enabled();
	}

	/**
	 * The script that shows the method.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'cartbond-checkout-block',
			CARTBOND_URL . 'assets/js/checkout-block.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
			CARTBOND_VERSION,
			true
		);
		return array( 'cartbond-checkout-block' );
	}

	/**
	 * Title and text for the script. Amounts come with the cart, so they follow every change.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		return array(
			'title'       => Settings::text( 'title' ),
			'description' => Settings::text( 'description' ),
			'supports'    => array( 'products' ),
		);
	}
}
