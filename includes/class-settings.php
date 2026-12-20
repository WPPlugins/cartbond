<?php
/**
 * Settings: defaults, reading and cleaning.
 *
 * @package CartBond
 */

namespace CartBond;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings, stored in one option. The on/off switch lives in the payment method's own option,
 * so WooCommerce's Payments screen and our page always agree.
 */
class Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'cartbond_options';

	/**
	 * Option WooCommerce keeps for the payment method.
	 */
	const GATEWAY_OPTION = 'woocommerce_cartbond_settings';

	/**
	 * Cached settings for this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'         => false,
			'mode'            => 'required',
			'advance_type'    => 'percent',
			'advance_percent' => 20,
			'advance_fixed'   => '0',
			'min_total'       => '0',
			'pay_methods'     => array(),
			'title'           => '',
			'description'     => '',
			'pay_note'        => '',
			'delete_data'     => false,
		);
	}

	/**
	 * Allowed values for the choice settings.
	 *
	 * @return array<string, string[]>
	 */
	public static function choices() {
		return array(
			'mode'         => array( 'required', 'optional' ),
			'advance_type' => array( 'percent', 'fixed', 'shipping' ),
		);
	}

	/**
	 * Whole-number settings: key => array( min, max ).
	 *
	 * @return array<string, int[]>
	 */
	public static function ranges() {
		return array(
			'advance_percent' => array( 1, 100 ),
		);
	}

	/**
	 * Money settings, kept as decimal strings.
	 *
	 * @return string[]
	 */
	public static function money_keys() {
		return array( 'advance_fixed', 'min_total' );
	}

	/**
	 * Texts used when a text setting is left empty. Translated, so they follow the shop's language.
	 *
	 * @return array<string, string>
	 */
	public static function default_texts() {
		return array(
			'title'       => __( 'Cash on delivery with advance', 'cartbond' ),
			/* translators: Keep {advance} and {rest} as they are: they become amounts. */
			'description' => __( 'Pay {advance} online now to confirm your order. Pay the rest, {rest}, in cash when it arrives.', 'cartbond' ),
			/* translators: Keep {order} and {rest} as they are: they become the order number and an amount. */
			'pay_note'    => __( 'This is the advance for your order #{order}. Pay the rest, {rest}, in cash when it arrives.', 'cartbond' ),
		);
	}

	/**
	 * A text setting, or its default text when it is empty.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function text( $key ) {
		$s     = self::get();
		$value = isset( $s[ $key ] ) ? trim( (string) $s[ $key ] ) : '';
		if ( '' !== $value ) {
			return $value;
		}
		$texts = self::default_texts();
		return isset( $texts[ $key ] ) ? $texts[ $key ] : '';
	}

	/**
	 * Current settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null === self::$cache ) {
			$saved            = get_option( self::OPTION, array() );
			$saved            = is_array( $saved ) ? $saved : array();
			$saved['enabled'] = self::gateway_enabled();
			self::$cache      = self::sanitize( $saved );
		}
		return self::$cache;
	}

	/**
	 * Whether the payment method is switched on in WooCommerce.
	 *
	 * @return bool
	 */
	public static function gateway_enabled() {
		$gateway = get_option( self::GATEWAY_OPTION, array() );
		return is_array( $gateway ) && isset( $gateway['enabled'] ) && 'yes' === $gateway['enabled'];
	}

	/**
	 * Cleans raw input (from the form or the database) into a full settings array.
	 *
	 * @param array $input Raw values.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$defaults = self::defaults();
		$ranges   = self::ranges();
		$clean    = array();
		foreach ( $defaults as $key => $default ) {
			$value = array_key_exists( $key, $input ) ? $input[ $key ] : $default;
			if ( is_bool( $default ) ) {
				$clean[ $key ] = (bool) $value && '0' !== $value;
			} elseif ( isset( self::choices()[ $key ] ) ) {
				$value         = sanitize_key( (string) $value );
				$clean[ $key ] = in_array( $value, self::choices()[ $key ], true ) ? $value : $default;
			} elseif ( isset( $ranges[ $key ] ) ) {
				$clean[ $key ] = min( $ranges[ $key ][1], max( $ranges[ $key ][0], (int) $value ) );
			} elseif ( in_array( $key, self::money_keys(), true ) ) {
				$clean[ $key ] = self::money( $value );
			} elseif ( 'pay_methods' === $key ) {
				$clean[ $key ] = is_array( $value ) ? array_values( array_unique( array_filter( array_map( 'sanitize_key', array_map( 'strval', $value ) ) ) ) ) : array();
			} elseif ( in_array( $key, array( 'description', 'pay_note' ), true ) ) {
				// Browsers send lines in a text box as \r\n; keep plain \n.
				$clean[ $key ] = sanitize_textarea_field( str_replace( array( "\r\n", "\r" ), "\n", (string) $value ) );
			} else {
				$clean[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $clean;
	}

	/**
	 * Cleans a money value: a plain decimal string, never below zero.
	 *
	 * @param mixed $value Raw value, may use the shop's decimal separator.
	 * @return string
	 */
	public static function money( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value || '-' === $value[0] ) {
			return '0';
		}
		$decimal = function_exists( 'wc_get_price_decimal_separator' ) ? wc_get_price_decimal_separator() : '.';
		if ( '.' !== $decimal && false === strpos( $value, '.' ) ) {
			$value = str_replace( $decimal, '.', $value );
		}
		$value = preg_replace( '/[^0-9.]/', '', $value );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return '0';
		}
		return function_exists( 'wc_format_decimal' ) ? (string) wc_format_decimal( max( 0, (float) $value ) ) : (string) max( 0, (float) $value );
	}

	/**
	 * Saves settings from the form. The on/off switch goes to the payment method's option.
	 *
	 * @param array $input Raw form values.
	 */
	public static function save( array $input ) {
		$clean   = self::sanitize( $input );
		$gateway = get_option( self::GATEWAY_OPTION, array() );
		$gateway = is_array( $gateway ) ? $gateway : array();

		$gateway['enabled'] = $clean['enabled'] ? 'yes' : 'no';
		update_option( self::GATEWAY_OPTION, $gateway );

		$stored = $clean;
		unset( $stored['enabled'] );
		update_option( self::OPTION, $stored );
		self::$cache = $clean;
	}

	/**
	 * Forgets the cached settings (tests and add-ons that change the option directly).
	 */
	public static function flush() {
		self::$cache = null;
	}
}
