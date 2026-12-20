<?php
/**
 * The advance: how much it is, the small order that collects it, and what happens when it is paid or cancelled.
 *
 * @package CartBond
 */

namespace CartBond;

defined( 'ABSPATH' ) || exit;

/**
 * The buyer's order keeps its products and shows the amount to collect on delivery.
 * The advance is a separate small order with one line, paid with any online method.
 */
final class Advance {

	/**
	 * On the buyer's order: ID of its advance order.
	 */
	const META_ADVANCE = '_cartbond_advance';

	/**
	 * On the buyer's order: the advance amount.
	 */
	const META_AMOUNT = '_cartbond_amount';

	/**
	 * On the buyer's order: time the advance was paid.
	 */
	const META_PAID = '_cartbond_paid';

	/**
	 * On the advance order: ID of the buyer's order.
	 */
	const META_MAIN = '_cartbond_main';

	/**
	 * On the fee line that takes the advance off the buyer's order.
	 */
	const META_FEE = '_cartbond_fee';

	/**
	 * The "created via" value of advance orders.
	 */
	const CREATED_VIA = 'cartbond';

	/**
	 * Payment method ID.
	 */
	const GATEWAY = 'cartbond';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'on_payment_complete' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 10, 4 );
		add_filter( 'woocommerce_cancel_unpaid_order', array( __CLASS__, 'cancel_unpaid' ), 10, 2 );
		add_filter( 'woocommerce_get_checkout_payment_url', array( __CLASS__, 'payment_url' ), 10, 2 );
		add_filter( 'woocommerce_get_return_url', array( __CLASS__, 'return_url' ), 10, 2 );
	}

	// Amounts.

	/**
	 * Works out the advance from the settings.
	 *
	 * @param float      $total    Order total.
	 * @param float      $shipping Delivery fee with its tax.
	 * @param array|null $s        Settings (the saved ones when null).
	 * @return float
	 */
	public static function calculate( $total, $shipping, $s = null ) {
		$s        = is_array( $s ) ? $s : Settings::get();
		$total    = max( 0.0, (float) $total );
		$shipping = max( 0.0, (float) $shipping );

		if ( $total <= 0 || $total < (float) $s['min_total'] ) {
			return 0.0;
		}
		switch ( $s['advance_type'] ) {
			case 'fixed':
				$amount = (float) $s['advance_fixed'];
				break;
			case 'shipping':
				$amount = $shipping;
				break;
			default:
				$amount = $total * (int) $s['advance_percent'] / 100;
		}
		return self::round( min( $total, max( 0.0, $amount ) ) );
	}

	/**
	 * Rounds an amount to the shop's decimals.
	 *
	 * @param float $amount Amount.
	 * @return float
	 */
	public static function round( $amount ) {
		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		return round( (float) $amount, $decimals );
	}

	/**
	 * The advance for the current cart.
	 *
	 * @return float
	 */
	public static function for_cart() {
		$cart = function_exists( 'WC' ) && WC()->cart ? WC()->cart : null;
		if ( ! $cart ) {
			return 0.0;
		}
		$total    = (float) $cart->get_total( 'edit' );
		$shipping = (float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax();
		return self::filtered( self::calculate( $total, $shipping ), $total, $shipping, array( 'cart' => $cart ) );
	}

	/**
	 * The advance for an order, before any advance was taken off it.
	 *
	 * @param \WC_Order $order Order.
	 * @return float
	 */
	public static function for_order( \WC_Order $order ) {
		$total    = (float) $order->get_total();
		$shipping = (float) $order->get_shipping_total() + (float) $order->get_shipping_tax();
		return self::filtered( self::calculate( $total, $shipping ), $total, $shipping, array( 'order' => $order ) );
	}

	/**
	 * Lets add-ons change the advance (rules by product, city, buyer…).
	 *
	 * @param float $amount   Advance from the settings.
	 * @param float $total    Order total.
	 * @param float $shipping Delivery fee with its tax.
	 * @param array $context  'cart' => WC_Cart or 'order' => WC_Order.
	 * @return float
	 */
	private static function filtered( $amount, $total, $shipping, array $context ) {
		/**
		 * Filters the advance. Return 0 for no advance (the order is then plain cash on delivery).
		 *
		 * @param float $amount   Advance.
		 * @param float $total    Order total.
		 * @param float $shipping Delivery fee with its tax.
		 * @param array $context  'cart' => WC_Cart while shopping, or 'order' => WC_Order when the order is placed.
		 */
		$amount = (float) apply_filters( 'cartbond_advance_amount', $amount, $total, $shipping, $context );
		return self::round( min( max( 0.0, $total ), max( 0.0, $amount ) ) );
	}

	// Finding the orders.

	/**
	 * Whether this is an advance order.
	 *
	 * @param mixed $order Order.
	 * @return bool
	 */
	public static function is_advance( $order ) {
		return $order instanceof \WC_Order && (int) $order->get_meta( self::META_MAIN ) > 0;
	}

	/**
	 * Whether this is a buyer's order with an advance.
	 *
	 * @param mixed $order Order.
	 * @return bool
	 */
	public static function is_main( $order ) {
		return $order instanceof \WC_Order && (int) $order->get_meta( self::META_ADVANCE ) > 0;
	}

	/**
	 * The advance order of a buyer's order.
	 *
	 * @param \WC_Order $main Buyer's order.
	 * @return \WC_Order|null
	 */
	public static function advance_of( \WC_Order $main ) {
		$id  = (int) $main->get_meta( self::META_ADVANCE );
		$adv = $id ? wc_get_order( $id ) : null;
		return $adv instanceof \WC_Order && (int) $adv->get_meta( self::META_MAIN ) === $main->get_id() ? $adv : null;
	}

	/**
	 * The buyer's order of an advance order.
	 *
	 * @param \WC_Order $adv Advance order.
	 * @return \WC_Order|null
	 */
	public static function main_of( \WC_Order $adv ) {
		$id   = (int) $adv->get_meta( self::META_MAIN );
		$main = $id ? wc_get_order( $id ) : null;
		return $main instanceof \WC_Order ? $main : null;
	}

	/**
	 * The advance amount of a buyer's order.
	 *
	 * @param \WC_Order $main Buyer's order.
	 * @return float
	 */
	public static function amount_of( \WC_Order $main ) {
		return (float) $main->get_meta( self::META_AMOUNT );
	}

	/**
	 * Where the advance of a buyer's order stands.
	 *
	 * @param \WC_Order $main Buyer's order.
	 * @return string none, unpaid, waiting (bank transfer or a payment being checked), paid, refunded or cancelled.
	 */
	public static function state( \WC_Order $main ) {
		if ( ! self::is_main( $main ) ) {
			return 'none';
		}
		$adv = self::advance_of( $main );
		if ( $adv && $adv->has_status( 'refunded' ) ) {
			return 'refunded';
		}
		if ( $main->get_meta( self::META_PAID ) || ( $adv && $adv->has_status( array( 'processing', 'completed' ) ) ) ) {
			return 'paid';
		}
		if ( ! $adv || $adv->has_status( array( 'cancelled', 'trash' ) ) ) {
			return 'cancelled';
		}
		if ( $adv->has_status( 'on-hold' ) ) {
			return 'waiting';
		}
		return 'unpaid';
	}

	// Placing the order.

	/**
	 * Called by the payment method when the buyer places the order.
	 *
	 * @param \WC_Order $order    Buyer's order.
	 * @param string    $fallback Address to go to when there is no advance (the order's thank-you page).
	 * @return array Result for WooCommerce.
	 * @throws \Exception When the advance order cannot be made; WooCommerce shows the message.
	 */
	public static function start( \WC_Order $order, $fallback ) {
		// From an earlier try at paying the same order.
		self::detach( $order );

		$amount = self::for_order( $order );
		if ( $amount <= 0 ) {
			return self::as_cash_on_delivery( $order, $fallback );
		}

		$adv = self::create_advance( $order, $amount );
		if ( ! $adv ) {
			throw new \Exception( esc_html__( 'Sorry, we could not set up the advance payment. Please try again.', 'cartbond' ) );
		}

		$fee = new \WC_Order_Item_Fee();
		$fee->set_props(
			array(
				/* translators: %s: number of the advance order. */
				'name'       => sprintf( __( 'Advance payment (order #%s)', 'cartbond' ), $adv->get_order_number() ),
				'tax_status' => 'none',
				'tax_class'  => '',
				'amount'     => wc_format_decimal( -$amount ),
				'total'      => wc_format_decimal( -$amount ),
				'total_tax'  => 0,
			)
		);
		$fee->add_meta_data( self::META_FEE, 'yes', true );
		$order->add_item( $fee );
		$order->set_total( (float) $order->get_total() - $amount );
		$order->update_meta_data( self::META_ADVANCE, $adv->get_id() );
		$order->update_meta_data( self::META_AMOUNT, wc_format_decimal( $amount ) );
		$order->delete_meta_data( self::META_PAID );
		$order->add_order_note(
			sprintf(
				/* translators: 1: advance amount, 2: advance order number, 3: amount to collect on delivery. */
				__( 'Waiting for the advance of %1$s (order #%2$s). The rest, %3$s, is paid in cash on delivery.', 'cartbond' ),
				self::plain_price( $amount, $order ),
				$adv->get_order_number(),
				self::plain_price( $order->get_total(), $order )
			)
		);
		$order->save();

		/**
		 * Runs after the advance order is made for a buyer's order.
		 *
		 * @param \WC_Order $adv   Advance order.
		 * @param \WC_Order $order Buyer's order.
		 */
		do_action( 'cartbond_advance_created', $adv, $order );

		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}
		return array(
			'result'   => 'success',
			'redirect' => $adv->get_checkout_payment_url(),
		);
	}

	/**
	 * No advance for this order: it goes through as plain cash on delivery.
	 *
	 * @param \WC_Order $order    Order.
	 * @param string    $fallback Thank-you page address.
	 * @return array
	 */
	private static function as_cash_on_delivery( \WC_Order $order, $fallback ) {
		if ( $order->get_total() > 0 ) {
			$order->update_status( 'processing', __( 'No advance needed for this order. Payment to be made on delivery.', 'cartbond' ) );
		} else {
			$order->payment_complete();
		}
		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}
		return array(
			'result'   => 'success',
			'redirect' => $fallback,
		);
	}

	/**
	 * Makes the advance order: one line, the buyer's details, waiting for payment.
	 *
	 * @param \WC_Order $main   Buyer's order.
	 * @param float     $amount Advance.
	 * @return \WC_Order|null
	 */
	public static function create_advance( \WC_Order $main, $amount ) {
		$adv = wc_create_order(
			array(
				'customer_id' => $main->get_customer_id(),
				'created_via' => self::CREATED_VIA,
				'status'      => 'pending',
			)
		);
		if ( ! $adv instanceof \WC_Order ) {
			return null;
		}
		$adv->set_currency( $main->get_currency() );
		$adv->set_prices_include_tax( $main->get_prices_include_tax() );
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			foreach ( $main->get_address( $type ) as $key => $value ) {
				$setter = 'set_' . $type . '_' . $key;
				if ( is_callable( array( $adv, $setter ) ) ) {
					$adv->{$setter}( $value );
				}
			}
		}
		if ( $main->get_customer_ip_address() ) {
			$adv->set_customer_ip_address( $main->get_customer_ip_address() );
		}

		$fee = new \WC_Order_Item_Fee();
		$fee->set_props(
			array(
				/* translators: %s: number of the buyer's order. */
				'name'       => sprintf( __( 'Advance for order #%s', 'cartbond' ), $main->get_order_number() ),
				'tax_status' => 'none',
				'tax_class'  => '',
				'amount'     => wc_format_decimal( $amount ),
				'total'      => wc_format_decimal( $amount ),
				'total_tax'  => 0,
			)
		);
		$adv->add_item( $fee );
		$adv->set_total( $amount );
		$adv->update_meta_data( self::META_MAIN, $main->get_id() );
		$adv->save();
		$adv->add_order_note(
			/* translators: %s: number of the buyer's order. */
			sprintf( __( 'Advance for order #%s. Paid online; the rest is paid in cash on delivery.', 'cartbond' ), $main->get_order_number() )
		);
		return $adv;
	}

	/**
	 * Undoes an earlier advance on a buyer's order (the buyer tried again, or picked another way to pay).
	 * A paid advance is never undone.
	 *
	 * @param \WC_Order $main Buyer's order.
	 */
	public static function detach( \WC_Order $main ) {
		if ( ! self::is_main( $main ) || 'paid' === self::state( $main ) ) {
			return;
		}
		$adv = self::advance_of( $main );
		if ( $adv && $adv->has_status( array( 'pending', 'failed', 'on-hold' ) ) ) {
			$adv->update_status(
				'cancelled',
				/* translators: %s: number of the buyer's order. */
				sprintf( __( 'Order #%s was placed again, so this advance is no longer needed.', 'cartbond' ), $main->get_order_number() )
			);
		}
		$total = (float) $main->get_total();
		foreach ( $main->get_fees() as $item_id => $fee ) {
			if ( 'yes' === $fee->get_meta( self::META_FEE ) ) {
				$total -= (float) $fee->get_total();
				$main->remove_item( $item_id );
			}
		}
		$main->set_total( $total );
		$main->delete_meta_data( self::META_ADVANCE );
		$main->delete_meta_data( self::META_AMOUNT );
		$main->save();
	}

	// After the order.

	/**
	 * An online payment finished.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function on_payment_complete( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( self::is_advance( $order ) ) {
			self::mark_paid( $order );
		}
	}

	/**
	 * Keeps the two orders in step.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $from     Old status.
	 * @param string    $to       New status.
	 * @param \WC_Order $order    Order.
	 */
	public static function on_status_changed( $order_id, $from, $to, $order ) {
		unset( $order_id, $from );
		if ( self::is_advance( $order ) ) {
			self::advance_changed( $order, $to );
		} elseif ( self::is_main( $order ) && 'cancelled' === $to ) {
			self::main_cancelled( $order );
		}
	}

	/**
	 * The advance order changed status.
	 *
	 * @param \WC_Order $adv Advance order.
	 * @param string    $to  New status.
	 */
	private static function advance_changed( \WC_Order $adv, $to ) {
		if ( in_array( $to, array( 'processing', 'completed' ), true ) ) {
			self::mark_paid( $adv );
			return;
		}
		$main = self::main_of( $adv );
		if ( ! $main || (int) $main->get_meta( self::META_ADVANCE ) !== $adv->get_id() ) {
			return;
		}
		if ( 'on-hold' === $to && $main->has_status( array( 'pending', 'failed' ) ) ) {
			$main->update_status(
				'on-hold',
				sprintf(
					/* translators: 1: advance order number, 2: payment method. */
					__( 'The advance (order #%1$s) is waiting to be confirmed (%2$s). Press "Mark advance as received" when the money arrives.', 'cartbond' ),
					$adv->get_order_number(),
					$adv->get_payment_method_title()
				)
			);
		} elseif ( 'cancelled' === $to && ! $main->get_meta( self::META_PAID ) && $main->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) {
			$main->update_status(
				'cancelled',
				/* translators: %s: advance order number. */
				sprintf( __( 'Cancelled because the advance (order #%s) was not paid.', 'cartbond' ), $adv->get_order_number() )
			);
		} elseif ( 'refunded' === $to ) {
			$main->add_order_note(
				/* translators: %s: advance order number. */
				sprintf( __( 'The advance (order #%s) was refunded.', 'cartbond' ), $adv->get_order_number() )
			);
		}
	}

	/**
	 * The buyer's order was cancelled: cancel an unpaid advance, or remind the shop to refund a paid one.
	 *
	 * @param \WC_Order $main Buyer's order.
	 */
	private static function main_cancelled( \WC_Order $main ) {
		$adv = self::advance_of( $main );
		if ( ! $adv ) {
			return;
		}
		if ( $adv->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) {
			$adv->update_status(
				'cancelled',
				/* translators: %s: number of the buyer's order. */
				sprintf( __( 'Order #%s was cancelled.', 'cartbond' ), $main->get_order_number() )
			);
		} elseif ( $adv->has_status( array( 'processing', 'completed' ) ) ) {
			$main->add_order_note(
				sprintf(
					/* translators: 1: amount, 2: advance order number. */
					__( 'The advance of %1$s was paid (order #%2$s). Refund it there if the buyer should get it back.', 'cartbond' ),
					self::plain_price( $adv->get_total(), $adv ),
					$adv->get_order_number()
				)
			);
		}
	}

	/**
	 * The advance is paid: the buyer's order goes ahead.
	 *
	 * @param \WC_Order $adv Advance order.
	 */
	public static function mark_paid( \WC_Order $adv ) {
		$main = self::main_of( $adv );
		if ( ! $main || $main->get_meta( self::META_PAID ) || (int) $main->get_meta( self::META_ADVANCE ) !== $adv->get_id() ) {
			return;
		}
		$main->update_meta_data( self::META_PAID, time() );
		$note = sprintf(
			/* translators: 1: amount, 2: advance order number, 3: payment method, 4: amount to collect. */
			__( 'Advance of %1$s paid (order #%2$s, %3$s). Collect %4$s in cash on delivery.', 'cartbond' ),
			self::plain_price( $adv->get_total(), $adv ),
			$adv->get_order_number(),
			$adv->get_payment_method_title() ? $adv->get_payment_method_title() : __( 'marked as received', 'cartbond' ),
			self::plain_price( $main->get_total(), $main )
		);

		/**
		 * Filters the status the buyer's order gets once its advance is paid.
		 *
		 * @param string    $status Status, without "wc-".
		 * @param \WC_Order $main   Buyer's order.
		 * @param \WC_Order $adv    Advance order.
		 */
		$status = (string) apply_filters( 'cartbond_paid_order_status', 'processing', $main, $adv );
		if ( $main->has_status( array( 'pending', 'on-hold', 'failed', 'cancelled' ) ) ) {
			$main->update_status( $status, $note );
		} else {
			$main->add_order_note( $note );
			$main->save();
		}

		/**
		 * Runs once the advance of an order is paid.
		 *
		 * @param \WC_Order $adv  Advance order.
		 * @param \WC_Order $main Buyer's order.
		 */
		do_action( 'cartbond_advance_paid', $adv, $main );
	}

	/**
	 * WooCommerce cancels unpaid checkout orders after the "Hold stock" minutes. Advance orders too.
	 *
	 * @param bool      $cancel Whether to cancel.
	 * @param \WC_Order $order  Order.
	 * @return bool
	 */
	public static function cancel_unpaid( $cancel, $order ) {
		if ( self::is_advance( $order ) ) {
			return true;
		}
		return $cancel;
	}

	/**
	 * "Pay" links of a buyer's order go to its unpaid advance.
	 *
	 * @param string    $url   Payment page address.
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	public static function payment_url( $url, $order ) {
		if ( self::is_main( $order ) && 'unpaid' === self::state( $order ) ) {
			$adv = self::advance_of( $order );
			if ( $adv ) {
				return $adv->get_checkout_payment_url();
			}
		}
		return $url;
	}

	/**
	 * After paying the advance, the buyer lands on the thank-you page of their real order.
	 *
	 * @param string         $url   Address.
	 * @param \WC_Order|null $order Order being paid.
	 * @return string
	 */
	public static function return_url( $url, $order = null ) {
		if ( ! self::is_advance( $order ) ) {
			return $url;
		}
		/**
		 * Filters whether buyers go back to their real order after paying the advance.
		 *
		 * @param bool      $back  Default true.
		 * @param \WC_Order $order Advance order.
		 */
		if ( ! apply_filters( 'cartbond_return_to_order', true, $order ) ) {
			return $url;
		}
		$main = self::main_of( $order );
		return $main ? $main->get_checkout_order_received_url() : $url;
	}

	/**
	 * A price as plain text, for order notes.
	 *
	 * @param float     $amount Amount.
	 * @param \WC_Order $order  Order (for the currency).
	 * @return string
	 */
	public static function plain_price( $amount, \WC_Order $order ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount, array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );
	}
}
