<?php
/**
 * The payment method buyers pick at checkout.
 *
 * @package CartBond
 */

namespace CartBond;

defined( 'ABSPATH' ) || exit;

/**
 * "Cash on delivery with advance": the buyer pays part now online, the rest in cash on delivery.
 */
class Gateway extends \WC_Payment_Gateway {

	/**
	 * Sets up the method.
	 */
	public function __construct() {
		$this->id                 = Advance::GATEWAY;
		$this->has_fields         = false;
		$this->method_title       = __( 'Cash on delivery with advance (CartBond)', 'cartbond' );
		$this->method_description = __( 'Buyers pay part of the order online now and the rest in cash on delivery.', 'cartbond' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = Settings::text( 'title' );
		$this->description = Settings::text( 'description' );
	}

	/**
	 * Only the on/off switch is kept by WooCommerce. Everything else is on our own page.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled' => array(
				'title'   => __( 'Enable/Disable', 'cartbond' ),
				'type'    => 'checkbox',
				'label'   => __( 'Offer cash on delivery with advance', 'cartbond' ),
				'default' => 'no',
			),
		);
	}

	/**
	 * Our settings page, for WooCommerce's Payments screen.
	 *
	 * @return string
	 */
	public function get_settings_url() {
		return Admin::url();
	}

	/**
	 * The old WooCommerce settings screen for this method: the switch and a link to our page.
	 */
	public function admin_options() {
		parent::admin_options();
		echo '<p><a class="button" href="' . esc_url( Admin::url() ) . '">' . esc_html__( 'Open CartBond settings', 'cartbond' ) . '</a></p>';
	}

	/**
	 * Saving on WooCommerce's screen also clears our cached settings.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$saved = parent::process_admin_options();
		Settings::flush();
		return $saved;
	}

	/**
	 * Shown at checkout only when this cart needs an advance and the shop has a way to pay it.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! parent::is_available() ) {
			return false;
		}
		if ( Checkout::pay_page_order() ) {
			return true; // The pay page decides on its own.
		}
		if ( ! Checkout::has_pay_methods() ) {
			return false;
		}
		if ( function_exists( 'WC' ) && WC()->cart ) {
			return Advance::for_cart() > 0;
		}
		return true;
	}

	/**
	 * The text under the method at checkout, with this cart's amounts.
	 *
	 * @return string
	 */
	public function get_description() {
		$text = Checkout::fill( Settings::text( 'description' ) );
		return (string) apply_filters( 'woocommerce_gateway_description', $text, $this->id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
	}

	/**
	 * The buyer placed the order: make the advance order and send the buyer to pay it.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return array( 'result' => 'failure' );
		}
		return Advance::start( $order, $this->get_return_url( $order ) );
	}
}
