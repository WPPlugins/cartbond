<?php
/**
 * Admin screen (WooCommerce → CartBond): the advance settings, help and our other plugins.
 *
 * @package CartBond
 */

namespace CartBond;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class Admin {

	/**
	 * Page slug.
	 */
	const SLUG = 'cartbond';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_cartbond_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CARTBOND_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Capability needed to change settings.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters who may change the settings.
		 *
		 * @param string $capability Capability.
		 */
		return apply_filters( 'cartbond_admin_capability', 'manage_woocommerce' );
	}

	/**
	 * Adds the page under the WooCommerce menu.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'CartBond', 'cartbond' ),
			__( 'CartBond', 'cartbond' ),
			self::capability(),
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Settings and Get Pro links on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$own = array( '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'cartbond' ) . '</a>' );
		if ( ! Plugin::pro_installed() ) {
			$own[] = '<a href="' . esc_url( Plugin::pro_url( 'plugins-list' ) ) . '" target="_blank" rel="noopener" style="font-weight:600">' . esc_html__( 'Get Pro', 'cartbond' ) . '</a>';
		}
		return array_merge( $own, $links );
	}

	/**
	 * Settings page URL.
	 *
	 * @param string $tab Tab ID.
	 * @return string
	 */
	public static function url( $tab = '' ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		return $tab ? $url . '#' . $tab : $url;
	}

	/**
	 * Whether the current screen is ours.
	 *
	 * @return bool
	 */
	public static function is_our_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && ( false !== strpos( $screen->id, self::SLUG ) );
	}

	/**
	 * Loads admin files on our screen only.
	 */
	public static function assets() {
		if ( ! self::is_our_screen() ) {
			return;
		}
		add_thickbox(); // "More details" on the More plugins tab opens WordPress's own plugin window.
		wp_enqueue_style( 'cartbond-admin', CARTBOND_URL . 'assets/css/admin.css', array(), CARTBOND_VERSION );
		wp_enqueue_script( 'cartbond-admin', CARTBOND_URL . 'assets/js/admin.js', array(), CARTBOND_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			'cartbond-admin',
			'window.cartbondAdmin = ' . wp_json_encode( array( 'unsaved' => __( 'You have unsaved changes.', 'cartbond' ) ) ) . ';',
			'before'
		);
	}

	/**
	 * Tabs on the settings page.
	 *
	 * @return array<string, string> ID => label.
	 */
	public static function tabs() {
		$tabs = array(
			'settings' => __( 'Settings', 'cartbond' ),
			'help'     => __( 'Help', 'cartbond' ),
		);
		if ( ! Plugin::pro_installed() ) {
			$tabs['pro'] = __( 'Pro', 'cartbond' );
		}

		/**
		 * Filters the settings tabs. Add-ons add their own.
		 *
		 * @param array $tabs ID => label.
		 */
		$tabs = apply_filters( 'cartbond_admin_tabs', $tabs );

		// Always last: our other free plugins.
		$tabs['more'] = __( 'More plugins', 'cartbond' );
		return $tabs;
	}

	/**
	 * Saves the settings form.
	 */
	public static function save() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'cartbond' ), 403 );
		}
		check_admin_referer( 'cartbond_save' );

		// Cleaned here, then checked field by field in Settings::sanitize(). The two longer texts keep their line breaks.
		$input = isset( $_POST['cartbond'] ) && is_array( $_POST['cartbond'] ) ? map_deep( wp_unslash( $_POST['cartbond'] ), 'sanitize_text_field' ) : array();
		foreach ( array( 'description', 'pay_note' ) as $key ) {
			if ( isset( $_POST['cartbond'][ $key ] ) ) {
				$input[ $key ] = sanitize_textarea_field( wp_unslash( $_POST['cartbond'][ $key ] ) );
			}
		}
		Settings::save( $input );

		/**
		 * Runs after settings are saved. Add-ons save their own fields here.
		 */
		do_action( 'cartbond_settings_saved' );

		$tab = isset( $_POST['cartbond_tab'] ) ? sanitize_key( wp_unslash( $_POST['cartbond_tab'] ) ) : '';
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=' . self::SLUG ) ) . ( $tab ? '#' . $tab : '' ) );
		exit;
	}

	/**
	 * Renders the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$s    = Settings::get();
		$tabs = self::tabs();
		?>
		<div class="wrap cartbond-admin">
			<h1 class="screen-reader-text"><?php esc_html_e( 'CartBond', 'cartbond' ); ?></h1>

			<header class="cartbond-admin__header">
				<div class="cartbond-admin__brand">
					<span class="cartbond-admin__logo" aria-hidden="true"></span>
					<div>
						<div class="cartbond-admin__title"><?php esc_html_e( 'CartBond', 'cartbond' ); ?></div>
						<div class="cartbond-admin__version">
							<?php
							/* translators: %s: version number. */
							echo esc_html( sprintf( __( 'Version %s', 'cartbond' ), CARTBOND_VERSION ) );
							if ( Plugin::is_pro() ) {
								echo ' · <span class="cartbond-admin__pro-badge">' . esc_html__( 'Pro', 'cartbond' ) . '</span>';
							}
							?>
						</div>
					</div>
				</div>
				<div class="cartbond-admin__actions">
					<?php if ( ! Plugin::pro_installed() ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( Plugin::pro_url( 'settings-header' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'cartbond' ); ?></a>
					<?php endif; ?>
				</div>
			</header>
			<hr class="wp-header-end">

			<?php self::notices(); ?>

			<?php
			/**
			 * Add-ons print notices here (licence reminders…).
			 */
			do_action( 'cartbond_admin_notices' );
			?>

			<nav class="cartbond-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Sections', 'cartbond' ); ?>">
				<?php foreach ( $tabs as $id => $label ) : ?>
					<a href="#<?php echo esc_attr( $id ); ?>" class="cartbond-tabs__tab<?php echo 'pro' === $id ? ' cartbond-tabs__tab--pro' : ''; ?>" role="tab" id="cartbond-tab-<?php echo esc_attr( $id ); ?>" aria-controls="cartbond-panel-<?php echo esc_attr( $id ); ?>" data-cartbond-tab="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cartbond-admin__form" data-cartbond-settings>
				<?php // Pressing Enter in a field uses the first submit button in the form, so the first one must be Save. ?>
				<button type="submit" name="submit" value="save" class="cartbond-admin__enter-save" tabindex="-1" aria-hidden="true"></button>
				<input type="hidden" name="action" value="cartbond_save">
				<input type="hidden" name="cartbond_tab" value="" data-cartbond-current-tab>
				<?php wp_nonce_field( 'cartbond_save' ); ?>

				<?php foreach ( $tabs as $id => $label ) : ?>
					<section class="cartbond-panel" id="cartbond-panel-<?php echo esc_attr( $id ); ?>" role="tabpanel" aria-labelledby="cartbond-tab-<?php echo esc_attr( $id ); ?>" data-cartbond-panel="<?php echo esc_attr( $id ); ?>">
						<?php
						$method = 'tab_' . $id;
						if ( method_exists( __CLASS__, $method ) ) {
							self::$method( $s );
						}

						/**
						 * Prints the content of a tab (add-on tabs) or extra cards at the end of a tab.
						 *
						 * @param array $s Settings.
						 */
						do_action( 'cartbond_admin_tab_' . $id, $s );
						?>
					</section>
				<?php endforeach; ?>

				<div class="cartbond-savebar" data-cartbond-savebar>
					<?php submit_button( __( 'Save changes', 'cartbond' ), 'primary large', 'submit', false ); ?>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Messages after an action.
	 */
	private static function notices() {
		$messages = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only: which message to show.
		if ( isset( $_GET['updated'] ) ) {
			$messages[] = array( 'success', __( 'Settings saved.', 'cartbond' ) );
		}
		$s = Settings::get();
		if ( ! $s['enabled'] ) {
			$messages[] = array( 'warning', __( 'Cash on delivery with advance is switched off, so buyers do not see it. Switch it on below.', 'cartbond' ) );
		}
		if ( ! Checkout::has_pay_methods() ) {
			$messages[] = array( 'error', __( 'Buyers have no way to pay the advance. Switch on bank transfer or an online payment method in WooCommerce → Settings → Payments, then tick it under "Ways to pay the advance".', 'cartbond' ) );
		}
		if ( 'yes' !== get_option( 'woocommerce_manage_stock' ) || absint( get_option( 'woocommerce_hold_stock_minutes' ) ) < 1 ) {
			$messages[] = array( 'warning', __( 'Unpaid advances are not cancelled by themselves: WooCommerce does that only when "Manage stock" is on and "Hold stock (minutes)" has a number, in WooCommerce → Settings → Products → Inventory.', 'cartbond' ) );
		}
		foreach ( $messages as $message ) {
			echo '<div class="notice notice-' . esc_attr( $message[0] ) . ' is-dismissible cartbond-admin__notice"><p>' . esc_html( $message[1] ) . '</p></div>';
		}
	}

	// Tabs.

	/**
	 * Settings tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_settings( array $s ) {
		$texts    = Settings::default_texts();
		$symbol   = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$skip     = array_merge( Checkout::cod_methods(), array( Advance::GATEWAY ) );

		self::card_start( __( 'Cash on delivery with advance', 'cartbond' ), __( 'Buyers pay a small part of the order online when they order, and the rest in cash when it arrives. Someone who pays an advance really wants the parcel.', 'cartbond' ) );
		self::toggle( 'enabled', __( 'Offer it at checkout', 'cartbond' ), $s['enabled'] );
		self::choices(
			'mode',
			__( 'Plain cash on delivery', 'cartbond' ),
			$s['mode'],
			array(
				'required' => array( __( 'Hide it: the advance is required', 'cartbond' ), __( 'Recommended. Buyers choose between paying in full online and cash on delivery with advance.', 'cartbond' ) ),
				'optional' => array( __( 'Keep it: the advance is a choice', 'cartbond' ), __( 'Buyers can still pick cash on delivery without an advance.', 'cartbond' ) ),
			)
		);
		self::card_end();

		self::card_start( __( 'How much to pay now', 'cartbond' ) );
		self::choices(
			'advance_type',
			__( 'Advance', 'cartbond' ),
			$s['advance_type'],
			array(
				'percent'  => array( __( 'A part of the order total', 'cartbond' ), __( 'For example 20% of the total.', 'cartbond' ) ),
				'fixed'    => array( __( 'A fixed amount', 'cartbond' ), __( 'The same amount on every order, or the whole total when it is smaller.', 'cartbond' ) ),
				'shipping' => array( __( 'The delivery fee', 'cartbond' ), __( 'The buyer pays the delivery fee now and the products on delivery. Orders with free delivery need no advance.', 'cartbond' ) ),
			)
		);
		self::number( 'advance_percent', __( 'Percent of the order total', 'cartbond' ), $s['advance_percent'], 1, 100, '', array( 'data-cartbond-show-when' => 'advance_type=percent' ) );
		/* translators: %s: currency symbol. */
		self::money( 'advance_fixed', sprintf( __( 'Amount (%s)', 'cartbond' ), $symbol ), $s['advance_fixed'], '', array( 'data-cartbond-show-when' => 'advance_type=fixed' ) );
		/* translators: %s: currency symbol. */
		self::money( 'min_total', sprintf( __( 'Only for orders from (%s)', 'cartbond' ), $symbol ), $s['min_total'], __( 'Orders below this total are plain cash on delivery, with no advance. 0 asks every order.', 'cartbond' ) );
		self::card_end();

		self::card_start( __( 'Ways to pay the advance', 'cartbond' ), __( 'The payment methods buyers can use for the advance. Tick none to allow every one that is switched on. Cash on delivery is never offered for an advance.', 'cartbond' ) );
		self::row_start( 'pay_methods', __( 'Payment methods', 'cartbond' ), array(), false );
		echo '<input type="hidden" name="cartbond[pay_methods][]" value="">';
		echo '<div class="cartbond-checks" role="group" aria-labelledby="cartbond-pay_methods-label">';
		$shown = 0;
		foreach ( $gateways as $id => $gateway ) {
			if ( in_array( $id, $skip, true ) ) {
				continue;
			}
			$on    = wc_string_to_bool( $gateway->enabled );
			$title = $gateway->get_method_title() ? $gateway->get_method_title() : $gateway->get_title();
			echo '<label><input type="checkbox" name="cartbond[pay_methods][]" value="' . esc_attr( $id ) . '" ' . checked( in_array( $id, $s['pay_methods'], true ), true, false ) . '> ' . esc_html( wp_strip_all_tags( $title ) );
			if ( ! $on ) {
				echo ' <span class="cartbond-muted">' . esc_html__( '(switched off in WooCommerce)', 'cartbond' ) . '</span>';
			}
			echo '</label>';
			++$shown;
		}
		if ( ! $shown ) {
			echo '<p class="cartbond-muted">' . esc_html__( 'No other payment methods yet.', 'cartbond' ) . '</p>';
		}
		echo '</div>';
		self::row_end( __( 'Bank transfer works too: the order waits until you press "Mark advance as received" on it.', 'cartbond' ) );
		self::card_end();

		self::card_start( __( 'Texts buyers see', 'cartbond' ), __( 'Leave a box empty to use the text shown in it.', 'cartbond' ) );
		self::text( 'title', __( 'Payment method name', 'cartbond' ), $s['title'], $texts['title'] );
		self::textarea( 'description', __( 'Text under it at checkout', 'cartbond' ), $s['description'], $texts['description'], __( '{advance} is the amount to pay now, {rest} the amount to pay on delivery and {total} the order total.', 'cartbond' ) );
		self::textarea( 'pay_note', __( 'Text on the page where they pay', 'cartbond' ), $s['pay_note'], $texts['pay_note'], __( '{order} is the order number, {advance} the advance and {rest} the amount to pay on delivery.', 'cartbond' ) );
		self::card_end();
	}

	/**
	 * Help tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_help( array $s ) {
		self::card_start( __( 'How it works', 'cartbond' ) );
		?>
		<ol class="cartbond-steps">
			<li><?php esc_html_e( 'At checkout the buyer picks "Cash on delivery with advance" and sees how much to pay now and how much on delivery.', 'cartbond' ); ?></li>
			<li><?php esc_html_e( 'After Place order, they pay the advance with one of your online payment methods. The advance is its own small order, linked to the real one.', 'cartbond' ); ?></li>
			<li><?php esc_html_e( 'Once it is paid, the real order moves to Processing and shows "Pay on delivery" with the rest. You collect only that amount in cash.', 'cartbond' ); ?></li>
			<li><?php esc_html_e( 'If the advance is not paid, WooCommerce cancels both orders after the "Hold stock" minutes, and the stock goes back.', 'cartbond' ); ?></li>
		</ol>
		<?php
		self::card_end();

		self::card_start( __( 'Good to know', 'cartbond' ) );
		echo '<p class="cartbond-card__text">' . esc_html__( 'The real order keeps all its products and prices. A line "Advance payment" takes the advance off, so its total is what your courier collects.', 'cartbond' ) . '</p>';
		echo '<p class="cartbond-card__text">' . esc_html__( 'Bank transfer advances wait on hold. Press "Mark advance as received" on the order when the money arrives.', 'cartbond' ) . '</p>';
		echo '<p class="cartbond-card__text">' . esc_html__( 'If you cancel an order whose advance was paid, a note reminds you to refund the advance in its own order.', 'cartbond' ) . '</p>';
		self::card_end();

		self::card_start( __( 'Need help?', 'cartbond' ) );
		echo '<p class="cartbond-card__text">';
		printf(
			/* translators: %s: support email link. */
			esc_html__( 'Email us at %s and we will reply as soon as we can.', 'cartbond' ),
			'<a href="mailto:pluginnest1@gmail.com">pluginnest1@gmail.com</a>'
		);
		echo '</p><p class="cartbond-card__text"><a href="https://wordpress.org/support/plugin/cartbond/reviews/#new-post" target="_blank" rel="noopener">' . esc_html__( 'Like the plugin? Please leave a review.', 'cartbond' ) . '</a></p>';
		self::card_end();

		More_Plugins::hire_box();

		self::card_start( __( 'When deleting the plugin', 'cartbond' ) );
		self::toggle( 'delete_data', __( 'Remove the settings', 'cartbond' ), $s['delete_data'], __( 'Delete this plugin\'s settings when the plugin is deleted. Your WooCommerce orders are never touched.', 'cartbond' ) );
		self::card_end();
	}

	/**
	 * Pro tab (shown while Pro is not installed).
	 *
	 * @param array $s Settings.
	 */
	private static function tab_pro( array $s ) {
		unset( $s );
		$features = array(
			array( __( 'Rules', 'cartbond' ), __( 'Ask the advance only for some products, categories, cities or postcodes, or only from first-time buyers.', 'cartbond' ) ),
			array( __( 'Risky buyers pay more', 'cartbond' ), __( 'With CartFence, buyers who refused parcels before pay a bigger advance or the whole order.', 'cartbond' ) ),
			array( __( 'Discount for paying in full', 'cartbond' ), __( 'Give a small discount to buyers who pay the whole order online.', 'cartbond' ) ),
			array( __( 'Payment receipt upload', 'cartbond' ), __( 'Buyers who pay by bank transfer upload a photo of the receipt. You see it on the order.', 'cartbond' ) ),
			array( __( 'Reminder and your own wait time', 'cartbond' ), __( 'Email buyers who have not paid the advance yet, and choose how many hours to wait before cancelling.', 'cartbond' ) ),
			array( __( 'Report', 'cartbond' ), __( 'Advances paid, orders waiting and orders cancelled because nobody paid.', 'cartbond' ) ),
		);
		?>
		<div class="cartbond-card cartbond-pro">
			<div class="cartbond-pro__intro">
				<h2 class="cartbond-card__title"><?php esc_html_e( 'CartBond Pro', 'cartbond' ); ?></h2>
				<p class="cartbond-card__text"><?php esc_html_e( 'Everything in the free plugin, plus rules for who pays an advance and how much.', 'cartbond' ); ?></p>
			</div>
			<ul class="cartbond-pro__list">
				<?php foreach ( $features as $feature ) : ?>
					<li>
						<span class="cartbond-pro__name"><?php echo esc_html( $feature[0] ); ?></span>
						<span class="cartbond-pro__desc"><?php echo esc_html( $feature[1] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><a class="button button-primary button-hero" href="<?php echo esc_url( Plugin::pro_url( 'settings-pro-tab' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'cartbond' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * More plugins tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_more( array $s ) {
		unset( $s );
		More_Plugins::render();
	}

	// Building blocks (public so add-ons can use them).

	/**
	 * Prints HTML attributes, each one escaped.
	 *
	 * @param array $attrs Name => value.
	 */
	public static function print_attrs( array $attrs ) {
		foreach ( $attrs as $name => $value ) {
			echo ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
		}
	}

	/**
	 * Name attribute for a setting.
	 *
	 * @param string $key   Setting key.
	 * @param string $group Form group (add-ons use their own).
	 * @return string
	 */
	public static function name( $key, $group = 'cartbond' ) {
		return $group . '[' . $key . ']';
	}

	/**
	 * Opens a card.
	 *
	 * @param string $title Title.
	 * @param string $text  Optional intro.
	 * @param array  $attrs Extra attributes.
	 */
	public static function card_start( $title, $text = '', array $attrs = array() ) {
		echo '<div class="cartbond-card"';
		self::print_attrs( $attrs );
		echo '>';
		echo '<h2 class="cartbond-card__title">' . esc_html( $title ) . '</h2>';
		if ( $text ) {
			echo '<p class="cartbond-card__text">' . esc_html( $text ) . '</p>';
		}
	}

	/**
	 * Closes a card.
	 */
	public static function card_end() {
		echo '</div>';
	}

	/**
	 * Row wrapper start.
	 *
	 * @param string $key       Setting key.
	 * @param string $label     Label.
	 * @param array  $attrs     Row attributes.
	 * @param bool   $label_for Whether the label points at an input with the key's ID.
	 */
	public static function row_start( $key, $label, array $attrs = array(), $label_for = true ) {
		echo '<div class="cartbond-row"';
		self::print_attrs( $attrs );
		echo '>';
		if ( $label_for ) {
			echo '<label class="cartbond-row__label" for="' . esc_attr( 'cartbond-' . $key ) . '">' . esc_html( $label ) . '</label>';
		} else {
			echo '<div class="cartbond-row__label" id="' . esc_attr( 'cartbond-' . $key . '-label' ) . '">' . esc_html( $label ) . '</div>';
		}
		echo '<div class="cartbond-row__control">';
	}

	/**
	 * Row wrapper end with an optional description.
	 *
	 * @param string $desc Description.
	 */
	public static function row_end( $desc = '' ) {
		if ( $desc ) {
			echo '<p class="cartbond-row__desc">' . esc_html( $desc ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * On/off switch.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param bool   $value Value.
	 * @param string $desc  Description.
	 * @param array  $attrs Row attributes.
	 * @param string $group Form group.
	 */
	public static function toggle( $key, $label, $value, $desc = '', array $attrs = array(), $group = 'cartbond' ) {
		self::row_start( $key, $label, $attrs );
		echo '<input type="hidden" name="' . esc_attr( self::name( $key, $group ) ) . '" value="0">';
		echo '<span class="cartbond-switch"><input type="checkbox" role="switch" id="' . esc_attr( 'cartbond-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="1" ' . checked( (bool) $value, true, false ) . '><span class="cartbond-switch__track" aria-hidden="true"></span></span>';
		self::row_end( $desc );
	}

	/**
	 * Text input.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param string $value       Value.
	 * @param string $placeholder Placeholder (usually the default text).
	 * @param string $desc        Description.
	 * @param array  $attrs       Row attributes.
	 * @param string $group       Form group.
	 */
	public static function text( $key, $label, $value, $placeholder = '', $desc = '', array $attrs = array(), $group = 'cartbond' ) {
		self::row_start( $key, $label, $attrs );
		echo '<input type="text" class="large-text" id="' . esc_attr( 'cartbond-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="' . esc_attr( (string) $value ) . '" placeholder="' . esc_attr( $placeholder ) . '">';
		self::row_end( $desc );
	}

	/**
	 * Text box for a sentence or two.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param string $value       Value.
	 * @param string $placeholder Placeholder (the default text).
	 * @param string $desc        Description.
	 * @param array  $attrs       Row attributes.
	 * @param string $group       Form group.
	 */
	public static function textarea( $key, $label, $value, $placeholder = '', $desc = '', array $attrs = array(), $group = 'cartbond' ) {
		self::row_start( $key, $label, $attrs );
		echo '<textarea class="large-text" rows="2" id="' . esc_attr( 'cartbond-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" placeholder="' . esc_attr( $placeholder ) . '">' . esc_textarea( (string) $value ) . '</textarea>';
		self::row_end( $desc );
	}

	/**
	 * Number input.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param int    $value Value.
	 * @param int    $min   Minimum.
	 * @param int    $max   Maximum.
	 * @param string $desc  Description.
	 * @param array  $attrs Row attributes.
	 * @param string $group Form group.
	 */
	public static function number( $key, $label, $value, $min, $max, $desc = '', array $attrs = array(), $group = 'cartbond' ) {
		self::row_start( $key, $label, $attrs );
		echo '<input type="number" class="small-text" id="' . esc_attr( 'cartbond-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="' . esc_attr( (string) $value ) . '" min="' . esc_attr( (string) $min ) . '" max="' . esc_attr( (string) $max ) . '">';
		self::row_end( $desc );
	}

	/**
	 * Dropdown.
	 *
	 * @param string $key     Setting key.
	 * @param string $label   Label.
	 * @param string $value   Value.
	 * @param array  $options Value => label.
	 * @param string $desc    Description.
	 * @param array  $attrs   Row attributes.
	 * @param string $group   Form group.
	 */
	public static function select( $key, $label, $value, array $options, $desc = '', array $attrs = array(), $group = 'cartbond' ) {
		self::row_start( $key, $label, $attrs );
		echo '<select id="' . esc_attr( 'cartbond-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '">';
		foreach ( $options as $option => $text ) {
			echo '<option value="' . esc_attr( $option ) . '" ' . selected( (string) $value, (string) $option, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
		self::row_end( $desc );
	}

	/**
	 * Choice cards (radio buttons).
	 *
	 * @param string $key     Setting key.
	 * @param string $label   Label.
	 * @param string $value   Value.
	 * @param array  $options Value => array( title, description ).
	 * @param array  $attrs   Row attributes.
	 * @param string $group   Form group.
	 */
	public static function choices( $key, $label, $value, array $options, array $attrs = array(), $group = 'cartbond' ) {
		self::row_start( $key, $label, $attrs, false );
		echo '<div class="cartbond-choices" role="radiogroup" aria-labelledby="' . esc_attr( 'cartbond-' . $key . '-label' ) . '">';
		foreach ( $options as $option => $texts ) {
			$id = 'cartbond-' . $key . '-' . $option;
			echo '<label class="cartbond-choices__item" for="' . esc_attr( $id ) . '">';
			echo '<input type="radio" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="' . esc_attr( $option ) . '" ' . checked( (string) $value, (string) $option, false ) . '>';
			echo '<span class="cartbond-choices__title">' . esc_html( $texts[0] ) . '</span>';
			if ( ! empty( $texts[1] ) ) {
				echo '<span class="cartbond-choices__desc">' . esc_html( $texts[1] ) . '</span>';
			}
			echo '</label>';
		}
		echo '</div>';
		self::row_end();
	}

	/**
	 * Money input (decimal).
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $desc  Description.
	 * @param array  $attrs Row attributes.
	 * @param string $group Form group.
	 */
	public static function money( $key, $label, $value, $desc = '', array $attrs = array(), $group = 'cartbond' ) {
		self::row_start( $key, $label, $attrs );
		echo '<input type="text" inputmode="decimal" class="small-text cartbond-money" id="' . esc_attr( 'cartbond-' . $key ) . '" name="' . esc_attr( self::name( $key, $group ) ) . '" value="' . esc_attr( wc_format_localized_price( (string) $value ) ) . '">';
		self::row_end( $desc );
	}
}
