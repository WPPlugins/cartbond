<?php
/**
 * Checkout and pay page: which payment methods show, the amounts in the text, the block checkout.
 *
 * @package CartBond
 */

namespace CartBond;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the payment method into the classic and block checkout and the pay page.
 */
final class Checkout {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'register' ) );
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'filter_gateways' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_main_pay_page' ) );
		add_action( 'before_woocommerce_pay_form', array( __CLASS__, 'pay_note' ) );
		add_action( 'woocommerce_blocks_payment_method_type_registration', array( __CLASS__, 'register_block' ) );
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_cart_data' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Adds the payment method to WooCommerce.
	 *
	 * @param array $gateways Gateway classes.
	 * @return array
	 */
	public static function register( $gateways ) {
		$gateways[] = Gateway::class;
		return $gateways;
	}

	/**
	 * Payment method IDs that are plain cash on delivery.
	 *
	 * @return string[]
	 */
	public static function cod_methods() {
		/**
		 * Filters which payment methods are plain cash on delivery. They are hidden when the advance is required,
		 * and never offered to pay an advance.
		 *
		 * @param string[] $ids Payment method IDs.
		 */
		return array_map( 'strval', (array) apply_filters( 'cartbond_cod_methods', array( 'cod' ) ) );
	}

	/**
	 * Payment methods allowed for paying an advance (switched on, not cash on delivery, ticked in the settings).
	 *
	 * @return array<string, string> ID => title.
	 */
	public static function pay_methods() {
		$allowed = Settings::get()['pay_methods'];
		$skip    = array_merge( self::cod_methods(), array( Advance::GATEWAY ) );
		$out     = array();
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return $out;
		}
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( in_array( $id, $skip, true ) || ! wc_string_to_bool( $gateway->enabled ) ) {
				continue;
			}
			if ( $allowed && ! in_array( $id, $allowed, true ) ) {
				continue;
			}
			$out[ $id ] = $gateway->get_method_title() ? $gateway->get_method_title() : $gateway->get_title();
		}
		return $out;
	}

	/**
	 * Whether the shop has any way for buyers to pay an advance.
	 *
	 * @return bool
	 */
	public static function has_pay_methods() {
		return (bool) self::pay_methods();
	}

	/**
	 * The order on the "Pay for order" page being shown, if any.
	 *
	 * @return \WC_Order|null
	 */
	public static function pay_page_order() {
		if ( ! function_exists( 'is_wc_endpoint_url' ) || ! did_action( 'parse_request' ) || ! is_wc_endpoint_url( 'order-pay' ) ) {
			return null;
		}
		global $wp;
		$id    = isset( $wp->query_vars['order-pay'] ) ? absint( $wp->query_vars['order-pay'] ) : 0;
		$order = $id ? wc_get_order( $id ) : null;
		return $order instanceof \WC_Order ? $order : null;
	}

	/**
	 * Hides plain cash on delivery when the advance is required, and on the pay page of an advance
	 * shows only the ways the shop allows for paying it.
	 *
	 * @param array $gateways Available gateways.
	 * @return array
	 */
	public static function filter_gateways( $gateways ) {
		if ( ! is_array( $gateways ) ) {
			return $gateways;
		}
		$order = self::pay_page_order();
		if ( $order ) {
			if ( Advance::is_advance( $order ) ) {
				$allowed = self::pay_methods();
				foreach ( array_keys( $gateways ) as $id ) {
					if ( ! isset( $allowed[ $id ] ) ) {
						unset( $gateways[ $id ] );
					}
				}
			} else {
				unset( $gateways[ Advance::GATEWAY ] );
			}
			return $gateways;
		}
		if ( isset( $gateways[ Advance::GATEWAY ] ) && 'required' === Settings::get()['mode'] ) {
			foreach ( self::cod_methods() as $id ) {
				unset( $gateways[ $id ] );
			}
		}
		return $gateways;
	}

	/**
	 * Someone opens the pay page of a buyer's order whose advance is unpaid: send them to the advance.
	 */
	public static function redirect_main_pay_page() {
		$order = self::pay_page_order();
		if ( ! $order || ! Advance::is_main( $order ) || 'unpaid' !== Advance::state( $order ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The order key is the check, as on WooCommerce's own pay page.
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$adv = Advance::advance_of( $order );
		if ( $adv && '' !== $key && hash_equals( $order->get_order_key(), $key ) ) {
			wp_safe_redirect( $adv->get_checkout_payment_url() );
			exit;
		}
	}

	/**
	 * A line above the pay form of an advance: what it is for and what is left to pay.
	 *
	 * @param \WC_Order $order Order being paid.
	 */
	public static function pay_note( $order ) {
		if ( ! Advance::is_advance( $order ) ) {
			return;
		}
		$main = Advance::main_of( $order );
		if ( ! $main ) {
			return;
		}
		$html = self::fill_html(
			Settings::text( 'pay_note' ),
			array(
				'{order}'   => esc_html( $main->get_order_number() ),
				'{advance}' => wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ),
				'{rest}'    => wc_price( $main->get_total(), array( 'currency' => $main->get_currency() ) ),
			)
		);
		echo '<div class="cartbond-note">' . wp_kses_post( $html ) . '</div>';
	}

	/**
	 * Fills {advance}, {rest} and {total} with this cart's amounts (HTML prices).
	 *
	 * @param string $text Text from the settings.
	 * @return string HTML.
	 */
	public static function fill( $text ) {
		$cart = function_exists( 'WC' ) && WC()->cart ? WC()->cart : null;
		if ( ! $cart ) {
			return esc_html( $text );
		}
		$total   = (float) $cart->get_total( 'edit' );
		$advance = Advance::for_cart();
		return self::fill_html(
			$text,
			array(
				'{advance}' => wc_price( $advance ),
				'{rest}'    => wc_price( max( 0, $total - $advance ) ),
				'{total}'   => wc_price( $total ),
			)
		);
	}

	/**
	 * Escapes a text, then puts HTML pieces in place of its placeholders.
	 *
	 * @param string $text  Plain text with placeholders.
	 * @param array  $parts Placeholder => HTML.
	 * @return string
	 */
	public static function fill_html( $text, array $parts ) {
		return strtr( nl2br( esc_html( $text ) ), $parts );
	}

	/**
	 * Registers the method with the block checkout.
	 *
	 * @param object $registry Payment method registry.
	 */
	public static function register_block( $registry ) {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}
		require_once CARTBOND_DIR . 'includes/class-block-method.php';
		$registry->register( new Block_Method() );
	}

	/**
	 * Puts this cart's advance in the cart data the block checkout reads, so the text under the method
	 * always shows the right amounts.
	 */
	public static function register_cart_data() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'cart',
				'namespace'       => 'cartbond',
				'data_callback'   => array( __CLASS__, 'cart_data' ),
				'schema_callback' => array( __CLASS__, 'cart_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * This cart's amounts as plain text.
	 *
	 * @return array
	 */
	public static function cart_data() {
		$cart = function_exists( 'WC' ) && WC()->cart ? WC()->cart : null;
		if ( ! $cart ) {
			return array(
				'advance' => '',
				'rest'    => '',
				'total'   => '',
			);
		}
		$total   = (float) $cart->get_total( 'edit' );
		$advance = Advance::for_cart();
		return array(
			'advance' => self::plain( $advance ),
			'rest'    => self::plain( max( 0, $total - $advance ) ),
			'total'   => self::plain( $total ),
		);
	}

	/**
	 * Schema of the cart data.
	 *
	 * @return array
	 */
	public static function cart_schema() {
		$field = array(
			'type'     => 'string',
			'context'  => array( 'view', 'edit' ),
			'readonly' => true,
		);
		return array(
			'advance' => $field + array( 'description' => __( 'Advance to pay now.', 'cartbond' ) ),
			'rest'    => $field + array( 'description' => __( 'Amount to pay on delivery.', 'cartbond' ) ),
			'total'   => $field + array( 'description' => __( 'Order total.', 'cartbond' ) ),
		);
	}

	/**
	 * A price as plain text.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function plain( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Small styles for the boxes on the checkout, pay, thank-you and account pages.
	 */
	public static function assets() {
		if ( ! function_exists( 'is_checkout' ) || ! ( is_checkout() || is_account_page() ) ) {
			return;
		}
		wp_enqueue_style( 'cartbond-front', CARTBOND_URL . 'assets/css/front.css', array(), CARTBOND_VERSION );
	}
}
