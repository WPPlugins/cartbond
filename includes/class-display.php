<?php
/**
 * What buyers see: the advance box on the thank-you and order pages, the lines in emails, a tidy order list.
 *
 * @package CartBond
 */

namespace CartBond;

defined( 'ABSPATH' ) || exit;

/**
 * "Paid now / Pay on delivery" for buyers, everywhere they look at their order.
 */
final class Display {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_before_thankyou', array( __CLASS__, 'thankyou_box' ), 5 );
		add_action( 'woocommerce_view_order', array( __CLASS__, 'view_order_box' ), 5 );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email_box' ), 10, 4 );
		add_filter( 'woocommerce_my_account_my_orders_query', array( __CLASS__, 'hide_advances' ) );
		add_filter( 'woocommerce_get_order_item_totals', array( __CLASS__, 'advance_totals' ), 10, 2 );
		foreach ( self::muted_emails() as $email_id ) {
			add_filter( 'woocommerce_email_enabled_' . $email_id, array( __CLASS__, 'mute_for_advance' ), 10, 2 );
		}
	}

	/**
	 * An advance order has no products, so its "Subtotal: 0" line only confuses the buyer.
	 *
	 * @param array     $rows  Total rows.
	 * @param \WC_Order $order Order.
	 * @return array
	 */
	public static function advance_totals( $rows, $order ) {
		if ( is_array( $rows ) && $order instanceof \WC_Order && Advance::is_advance( $order ) ) {
			unset( $rows['cart_subtotal'] );
		}
		return $rows;
	}

	/**
	 * Order emails an advance order never sends: the buyer's order sends them instead.
	 *
	 * @return string[]
	 */
	public static function muted_emails() {
		return array(
			'new_order',
			'cancelled_order',
			'failed_order',
			'customer_on_hold_order',
			'customer_processing_order',
			'customer_completed_order',
			'customer_cancelled_order',
			'customer_failed_order',
		);
	}

	/**
	 * Stops an order email for advance orders.
	 *
	 * @param bool  $enabled Whether the email is sent.
	 * @param mixed $order   Order the email is about.
	 * @return bool
	 */
	public static function mute_for_advance( $enabled, $order ) {
		return Advance::is_advance( $order ) ? false : $enabled;
	}

	/**
	 * Advance orders stay out of the buyer's order list: the box on their real order covers them.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public static function hide_advances( $args ) {
		$args = is_array( $args ) ? $args : array();
		if ( empty( $args['meta_key'] ) ) {
			// meta_key works with both order storages; WooCommerce's older one (posts) ignores meta_query.
			$args['meta_key']     = Advance::META_MAIN; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only the buyer's own few orders.
			$args['meta_compare'] = 'NOT EXISTS';
			return $args;
		}
		$meta               = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$meta[]             = array(
			'key'     => Advance::META_MAIN,
			'compare' => 'NOT EXISTS',
		);
		$args['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only the buyer's own few orders.
		return $args;
	}

	/**
	 * Box at the top of the thank-you page.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function thankyou_box( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( Advance::is_main( $order ) ) {
			$extra = self::payment_instructions( $order );
			self::box( $order );
			echo wp_kses_post( $extra );
		} elseif ( Advance::is_advance( $order ) ) {
			self::advance_box( $order );
		}
	}

	/**
	 * Box at the top of an order in My Account.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function view_order_box( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( Advance::is_main( $order ) ) {
			self::box( $order );
		} elseif ( Advance::is_advance( $order ) ) {
			self::advance_box( $order );
		}
	}

	/**
	 * Lets the advance's payment method print what it prints on its own thank-you page (bank details for a
	 * bank transfer, or a payment check), because the buyer comes back to their real order's page instead.
	 *
	 * @param \WC_Order $main Buyer's order.
	 * @return string HTML.
	 */
	private static function payment_instructions( \WC_Order $main ) {
		$adv = Advance::advance_of( $main );
		if ( ! $adv || '' === $adv->get_payment_method() || ! in_array( Advance::state( $main ), array( 'unpaid', 'waiting' ), true ) ) {
			return '';
		}
		ob_start();
		do_action( 'woocommerce_thankyou_' . $adv->get_payment_method(), $adv->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook, for the advance order.
		$html = (string) ob_get_clean();
		return '' === trim( $html ) ? '' : '<div class="cartbond-instructions">' . $html . '</div>';
	}

	/**
	 * Texts for each state of the advance.
	 *
	 * @param string $state State from Advance::state().
	 * @return array{0:string,1:string} Title and line.
	 */
	public static function state_texts( $state ) {
		switch ( $state ) {
			case 'paid':
				return array( __( 'Advance paid', 'cartbond' ), __( 'Thank you. Your order is confirmed.', 'cartbond' ) );
			case 'waiting':
				return array( __( 'Advance waiting to be confirmed', 'cartbond' ), __( 'We confirm your order as soon as your payment reaches us.', 'cartbond' ) );
			case 'refunded':
				return array( __( 'Advance refunded', 'cartbond' ), __( 'The advance for this order was refunded.', 'cartbond' ) );
			case 'cancelled':
				return array( __( 'Order cancelled', 'cartbond' ), __( 'This order was cancelled because the advance was not paid.', 'cartbond' ) );
			default:
				return array( __( 'Advance not paid yet', 'cartbond' ), __( 'Your order is confirmed once the advance is paid.', 'cartbond' ) );
		}
	}

	/**
	 * The box on a buyer's order.
	 *
	 * @param \WC_Order $main Buyer's order.
	 */
	public static function box( \WC_Order $main ) {
		$state    = Advance::state( $main );
		$texts    = self::state_texts( $state );
		$adv      = Advance::advance_of( $main );
		$currency = array( 'currency' => $main->get_currency() );
		?>
		<section class="cartbond-box cartbond-box--<?php echo esc_attr( $state ); ?>" data-cartbond-state="<?php echo esc_attr( $state ); ?>">
			<p class="cartbond-box__title"><?php echo esc_html( $texts[0] ); ?></p>
			<p class="cartbond-box__text"><?php echo esc_html( $texts[1] ); ?></p>
			<?php if ( 'cancelled' !== $state ) : ?>
				<dl class="cartbond-box__rows">
					<div>
						<dt><?php echo esc_html( 'paid' === $state || 'refunded' === $state ? __( 'Paid now', 'cartbond' ) : __( 'Advance', 'cartbond' ) ); ?></dt>
						<dd><?php echo wp_kses_post( wc_price( Advance::amount_of( $main ), $currency ) ); ?></dd>
					</div>
					<div class="cartbond-box__due">
						<dt><?php esc_html_e( 'Pay on delivery', 'cartbond' ); ?></dt>
						<dd><?php echo wp_kses_post( wc_price( $main->get_total(), $currency ) ); ?></dd>
					</div>
				</dl>
			<?php endif; ?>
			<?php if ( 'unpaid' === $state && $adv && $adv->needs_payment() ) : ?>
				<p class="cartbond-box__action"><a class="button wp-element-button cartbond-box__pay" href="<?php echo esc_url( $adv->get_checkout_payment_url() ); ?>"><?php esc_html_e( 'Pay the advance', 'cartbond' ); ?></a></p>
			<?php endif; ?>
			<?php
			/**
			 * Runs at the end of the box on a buyer's order (thank-you page and My Account).
			 *
			 * @param \WC_Order      $main  Buyer's order.
			 * @param string         $state Where the advance stands: unpaid, waiting, paid, refunded or cancelled.
			 * @param \WC_Order|null $adv   Advance order.
			 */
			do_action( 'cartbond_box_end', $main, $state, $adv );
			?>
		</section>
		<?php
	}

	/**
	 * The box on an advance order: a link back to the real order.
	 *
	 * @param \WC_Order $adv Advance order.
	 */
	private static function advance_box( \WC_Order $adv ) {
		$main = Advance::main_of( $adv );
		if ( ! $main ) {
			return;
		}
		$url = is_user_logged_in() && (int) $main->get_customer_id() === get_current_user_id() ? $main->get_view_order_url() : $main->get_checkout_order_received_url();
		?>
		<section class="cartbond-box cartbond-box--link">
			<p class="cartbond-box__text">
				<?php
				/* translators: %s: number of the buyer's order. */
				echo esc_html( sprintf( __( 'This is the advance for your order #%s.', 'cartbond' ), $main->get_order_number() ) );
				?>
				<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'See your order', 'cartbond' ); ?></a>
			</p>
		</section>
		<?php
	}

	/**
	 * Lines under the order table in emails about a buyer's order. Emails about a bank transfer
	 * advance also get the bank details, because the advance order sends no email of its own.
	 *
	 * @param \WC_Order $order         Order.
	 * @param bool      $sent_to_admin Whether the email goes to the shop.
	 * @param bool      $plain_text    Plain text email.
	 * @param mixed     $email         Email object.
	 */
	public static function email_box( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		unset( $email );
		if ( ! Advance::is_main( $order ) ) {
			return;
		}
		$state    = Advance::state( $order );
		$texts    = self::state_texts( $state );
		$currency = array( 'currency' => $order->get_currency() );
		$advance  = Advance::plain_price( Advance::amount_of( $order ), $order );
		$rest     = Advance::plain_price( $order->get_total(), $order );
		$adv      = Advance::advance_of( $order );

		if ( $plain_text ) {
			echo "\n" . esc_html( $texts[0] ) . "\n";
			echo esc_html( ( 'paid' === $state ? __( 'Paid now', 'cartbond' ) : __( 'Advance', 'cartbond' ) ) . ': ' . $advance ) . "\n";
			echo esc_html( __( 'Pay on delivery', 'cartbond' ) . ': ' . $rest ) . "\n";
			if ( 'unpaid' === $state && $adv && ! $sent_to_admin ) {
				echo esc_html( __( 'Pay the advance', 'cartbond' ) . ': ' . $adv->get_checkout_payment_url() ) . "\n";
			}
			echo "\n";
		} else {
			echo '<div style="margin:0 0 24px;padding:12px 16px;border:1px solid #e5e5e5;border-radius:6px;">';
			echo '<p style="margin:0 0 6px;font-weight:bold;">' . esc_html( $texts[0] ) . '</p>';
			echo '<p style="margin:0 0 4px;">' . esc_html( 'paid' === $state ? __( 'Paid now', 'cartbond' ) : __( 'Advance', 'cartbond' ) ) . ': ' . wp_kses_post( wc_price( Advance::amount_of( $order ), $currency ) ) . '</p>';
			echo '<p style="margin:0;font-weight:bold;">' . esc_html__( 'Pay on delivery', 'cartbond' ) . ': ' . wp_kses_post( wc_price( $order->get_total(), $currency ) ) . '</p>';
			if ( 'unpaid' === $state && $adv && ! $sent_to_admin ) {
				echo '<p style="margin:10px 0 0;"><a href="' . esc_url( $adv->get_checkout_payment_url() ) . '">' . esc_html__( 'Pay the advance', 'cartbond' ) . '</a></p>';
			}
			echo '</div>';
		}

		// Bank details and similar for an advance waiting for a manual payment.
		if ( ! $sent_to_admin && $adv && 'waiting' === $state && function_exists( 'WC' ) ) {
			$gateways = WC()->payment_gateways()->payment_gateways();
			$gateway  = isset( $gateways[ $adv->get_payment_method() ] ) ? $gateways[ $adv->get_payment_method() ] : null;
			if ( $gateway && is_callable( array( $gateway, 'email_instructions' ) ) ) {
				$gateway->email_instructions( $adv, false, $plain_text );
			}
		}
	}
}
