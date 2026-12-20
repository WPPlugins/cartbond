<?php
/**
 * What the shop sees: a box on the order screen and a column in the orders list.
 *
 * @package CartBond
 */

namespace CartBond;

defined( 'ABSPATH' ) || exit;

/**
 * Advance status on orders, and "Mark advance as received" for bank transfers.
 */
final class Order_Screen {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ), 30 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'column_hpos' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'column_legacy' ), 10, 2 );
		add_action( 'admin_post_cartbond_mark_received', array( __CLASS__, 'mark_received' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * Screen IDs of the order edit screen and the orders list (new and old order tables).
	 *
	 * @return string[]
	 */
	private static function screens() {
		$ids = array( 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$ids[] = wc_get_page_screen_id( 'shop-order' );
		}
		return array_unique( $ids );
	}

	/**
	 * Small styles for the box and the column.
	 */
	public static function assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && in_array( $screen->id, self::screens(), true ) ) {
			wp_enqueue_style( 'cartbond-order', CARTBOND_URL . 'assets/css/order.css', array(), CARTBOND_VERSION );
		}
	}

	/**
	 * Adds the box on orders that have an advance, and on advance orders.
	 *
	 * @param string $screen_id Screen ID.
	 */
	public static function add_box( $screen_id = '' ) {
		unset( $screen_id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'cartbond-advance', __( 'CartBond: advance', 'cartbond' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'high' );
	}

	/**
	 * The box.
	 *
	 * @param \WP_Post|\WC_Order $item Order or its post.
	 */
	public static function render_box( $item ) {
		$order = $item instanceof \WC_Order ? $item : wc_get_order( $item instanceof \WP_Post ? $item->ID : 0 );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( Advance::is_advance( $order ) ) {
			$main = Advance::main_of( $order );
			echo '<div class="cartbond-box">';
			if ( $main ) {
				echo '<p>' . esc_html__( 'This small order collects the advance for:', 'cartbond' ) . '</p>';
				echo '<p><a class="button" href="' . esc_url( $main->get_edit_order_url() ) . '">';
				/* translators: %s: order number. */
				echo esc_html( sprintf( __( 'Order #%s', 'cartbond' ), $main->get_order_number() ) ) . '</a></p>';
				if ( in_array( Advance::state( $main ), array( 'unpaid', 'waiting' ), true ) ) {
					self::received_button( $order );
				}
			} else {
				echo '<p>' . esc_html__( 'The order this advance was for no longer exists.', 'cartbond' ) . '</p>';
			}
			echo '</div>';
			return;
		}
		if ( ! Advance::is_main( $order ) ) {
			echo '<div class="cartbond-box"><p class="cartbond-muted">';
			if ( Advance::GATEWAY === $order->get_payment_method() ) {
				esc_html_e( 'No advance was needed for this order.', 'cartbond' );
			} else {
				esc_html_e( 'This order did not use cash on delivery with advance.', 'cartbond' );
			}
			echo '</p></div>';
			return;
		}

		$state    = Advance::state( $order );
		$adv      = Advance::advance_of( $order );
		$currency = array( 'currency' => $order->get_currency() );
		?>
		<div class="cartbond-box">
			<p><span class="cartbond-pill cartbond-pill--<?php echo esc_attr( $state ); ?>"><?php echo esc_html( self::state_label( $state ) ); ?></span></p>
			<ul class="cartbond-box__facts">
				<li><span><?php esc_html_e( 'Advance', 'cartbond' ); ?></span><strong><?php echo wp_kses_post( wc_price( Advance::amount_of( $order ), $currency ) ); ?></strong></li>
				<li><span><?php esc_html_e( 'Collect on delivery', 'cartbond' ); ?></span><strong><?php echo wp_kses_post( wc_price( $order->get_total(), $currency ) ); ?></strong></li>
				<?php if ( $adv && $adv->get_payment_method_title() ) : ?>
					<li><span><?php esc_html_e( 'Paid with', 'cartbond' ); ?></span><strong><?php echo esc_html( $adv->get_payment_method_title() ); ?></strong></li>
				<?php endif; ?>
			</ul>
			<?php if ( $adv ) : ?>
				<p><a href="<?php echo esc_url( $adv->get_edit_order_url() ); ?>">
					<?php
					/* translators: %s: order number. */
					echo esc_html( sprintf( __( 'Advance order #%s', 'cartbond' ), $adv->get_order_number() ) );
					?>
				</a></p>
				<?php
				if ( in_array( $state, array( 'unpaid', 'waiting' ), true ) ) {
					self::received_button( $adv );
				}
				?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Words for each state, for the shop.
	 *
	 * @param string $state State.
	 * @return string
	 */
	public static function state_label( $state ) {
		$labels = array(
			'paid'      => __( 'Advance paid', 'cartbond' ),
			'waiting'   => __( 'Waiting for the money', 'cartbond' ),
			'unpaid'    => __( 'Advance not paid', 'cartbond' ),
			'refunded'  => __( 'Advance refunded', 'cartbond' ),
			'cancelled' => __( 'Advance cancelled', 'cartbond' ),
		);
		return isset( $labels[ $state ] ) ? $labels[ $state ] : '';
	}

	/**
	 * "Mark advance as received" (a bank transfer arrived, or the buyer paid another way).
	 *
	 * @param \WC_Order $adv Advance order.
	 */
	private static function received_button( \WC_Order $adv ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=cartbond_mark_received&order=' . $adv->get_id() ), 'cartbond_mark_received_' . $adv->get_id() );
		echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '" data-cartbond-received>' . esc_html__( 'Mark advance as received', 'cartbond' ) . '</a></p>';
		echo '<p class="cartbond-muted">' . esc_html__( 'Only when the money is in your account.', 'cartbond' ) . '</p>';
	}

	/**
	 * Marks an advance as paid.
	 */
	public static function mark_received() {
		$id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		check_admin_referer( 'cartbond_mark_received_' . $id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cartbond' ), 403 );
		}
		$adv  = wc_get_order( $id );
		$main = Advance::is_advance( $adv ) ? Advance::main_of( $adv ) : null;
		if ( ! $main ) {
			wp_die( esc_html__( 'Order not found.', 'cartbond' ), 404 );
		}
		if ( ! $adv->is_paid() ) {
			$user = wp_get_current_user();
			$adv->add_order_note(
				/* translators: %s: name of the shop user. */
				sprintf( __( 'Advance marked as received by %s.', 'cartbond' ), $user->display_name )
			);
			$adv->payment_complete();
		}
		wp_safe_redirect( add_query_arg( 'cartbond_received', '1', $main->get_edit_order_url() ) );
		exit;
	}

	/**
	 * Message after marking an advance as received.
	 */
	public static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( $screen && in_array( $screen->id, self::screens(), true ) && isset( $_GET['cartbond_received'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Advance marked as received. The order can go ahead.', 'cartbond' ) . '</p></div>';
		}
	}

	/**
	 * Adds the Advance column after the status.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$out['cartbond'] = __( 'Advance', 'cartbond' );
			}
		}
		if ( ! isset( $out['cartbond'] ) ) {
			$out['cartbond'] = __( 'Advance', 'cartbond' );
		}
		return $out;
	}

	/**
	 * Column on the new orders list.
	 *
	 * @param string    $column Column ID.
	 * @param \WC_Order $order  Order.
	 */
	public static function column_hpos( $column, $order ) {
		if ( 'cartbond' === $column ) {
			self::column( $order );
		}
	}

	/**
	 * Column on the old orders list.
	 *
	 * @param string $column  Column ID.
	 * @param int    $post_id Order ID.
	 */
	public static function column_legacy( $column, $post_id ) {
		if ( 'cartbond' === $column ) {
			self::column( wc_get_order( $post_id ) );
		}
	}

	/**
	 * Column content.
	 *
	 * @param mixed $order Order.
	 */
	private static function column( $order ) {
		if ( Advance::is_main( $order ) ) {
			$state = Advance::state( $order );
			echo '<span class="cartbond-pill cartbond-pill--' . esc_attr( $state ) . '">' . esc_html( self::state_label( $state ) ) . '</span>';
		} elseif ( Advance::is_advance( $order ) ) {
			$main = Advance::main_of( $order );
			if ( $main ) {
				/* translators: %s: order number. */
				echo '<span class="cartbond-muted">' . esc_html( sprintf( __( 'For #%s', 'cartbond' ), $main->get_order_number() ) ) . '</span>';
			}
		}
	}
}
