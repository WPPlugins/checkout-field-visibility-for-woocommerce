<?php
/**
 * The classic (shortcode) checkout.
 *
 * @link       https://zamartz.com
 * @since      1.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/public
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hides fields on the classic checkout through WooCommerce's own field
 * filters, so it holds on the server: a hidden field is removed from the form
 * WooCommerce reads and validates when the order is placed, not only from the
 * page.
 *
 * The free plugin applies hiding only. After it, the filter
 * woo_checkout_vis_fields_classic_fields ( $fields, $section_type, $evaluation )
 * lets other code (the paid add-on) apply more of the rules engine's result
 * to the same fields.
 *
 * The checkout refreshes its totals (update_order_review) without drawing
 * the fields again, so a coupon or a shipping method change could leave
 * fields that the rules no longer hide, or show, as they were. The form
 * carries a short fingerprint of the result it was drawn with; when the
 * refresh finds a different result for the cart, WooCommerce's own reload
 * flag (the session's reload_checkout, read by update_order_review and acted
 * on by checkout.js) reloads the checkout page. Only on a real difference:
 * the reloaded page carries the new fingerprint.
 *
 * @since      1.0.0
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/public
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Woo_Checkout_Visibility_Front {

	/**
	 * The rules engine.
	 *
	 * @since 2.0.0
	 * @var Woo_Checkout_Vis_Fields_Rule_Evaluator
	 */
	private $rule_evaluator;

	/**
	 * Option name prefix.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	private $plugin_input_prefix;

	/**
	 * The fields of each section after the rules were applied in this request.
	 *
	 * @since 4.0.0
	 * @var array Section type => WooCommerce fields.
	 */
	public $checkout_fields = array();

	/**
	 * The name of the hidden form field that carries the fingerprint of the result the form was drawn with.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const FINGERPRINT_FIELD = 'zamartz_checkout_visibility_result';

	/**
	 * The fingerprint the refreshing form sent (update_order_review), or null outside a refresh.
	 *
	 * @since 4.0.0
	 * @var string|null
	 */
	private $posted_fingerprint = null;

	/**
	 * Register the classic checkout hooks.
	 *
	 * @since 1.0.0
	 * @param Wp_Woo_Checkout_Vis_Fields $core_instance The core plugin object.
	 */
	public function __construct( $core_instance ) {
		$this->plugin_input_prefix = $core_instance->plugin_input_prefix;
		$this->rule_evaluator      = method_exists( $core_instance, 'get_rule_evaluator' ) ? $core_instance->get_rule_evaluator() : new Woo_Checkout_Vis_Fields_Rule_Evaluator( $this->plugin_input_prefix );

		if ( 'yes' === get_option( "{$this->plugin_input_prefix}hide_billing_fields_toggle" ) ) {
			add_filter( 'woocommerce_billing_fields', array( $this, 'woo_checkout_hide_fields' ), 20 );
		}
		if ( 'yes' === get_option( "{$this->plugin_input_prefix}hide_shipping_fields_toggle" ) ) {
			add_filter( 'woocommerce_shipping_fields', array( $this, 'woo_checkout_hide_fields' ), 20 );
		}

		add_action( 'woocommerce_checkout_before_customer_details', array( $this, 'print_fingerprint_field' ) );
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'remember_posted_fingerprint' ) );
		add_action( 'woocommerce_after_calculate_totals', array( $this, 'reload_when_the_result_changed' ), 999 );
	}

	/**
	 * A short fingerprint of the classic result for the cart as it is now: every section that is on, what its fields, checkout-wide rules and message are.
	 *
	 * @since  4.0.0
	 * @return string 12 hexadecimal characters, or '' when no section is on.
	 */
	public function get_result_fingerprint() {
		$result = array();
		foreach ( array( 'billing', 'shipping' ) as $section_type ) {
			if ( 'yes' === get_option( "{$this->plugin_input_prefix}hide_{$section_type}_fields_toggle" ) ) {
				$result[ $section_type ] = $this->rule_evaluator->evaluate_section_for_classic( $section_type );
			}
		}
		if ( empty( $result ) ) {
			return '';
		}
		return substr( md5( (string) wp_json_encode( $result ) ), 0, 12 );
	}

	/**
	 * Put the fingerprint of the result the form is drawn with in the classic checkout form.
	 *
	 * @since 4.0.0
	 */
	public function print_fingerprint_field() {
		if ( self::is_block_checkout_page() ) {
			return;
		}
		$fingerprint = $this->get_result_fingerprint();
		if ( '' === $fingerprint ) {
			return;
		}
		echo '<input type="hidden" name="' . esc_attr( self::FINGERPRINT_FIELD ) . '" value="' . esc_attr( $fingerprint ) . '" />';
	}

	/**
	 * Keep the fingerprint the refreshing form sent. Hooked to woocommerce_checkout_update_order_review (the serialized form).
	 *
	 * @since 4.0.0
	 * @param string $posted_form The checkout form, serialized.
	 */
	public function remember_posted_fingerprint( $posted_form ) {
		$this->posted_fingerprint = null;
		if ( ! is_string( $posted_form ) || '' === $posted_form ) {
			return;
		}
		$fields = array();
		parse_str( $posted_form, $fields );
		if ( isset( $fields[ self::FINGERPRINT_FIELD ] ) && is_string( $fields[ self::FINGERPRINT_FIELD ] ) && preg_match( '/^[0-9a-f]{12}$/', $fields[ self::FINGERPRINT_FIELD ] ) ) {
			$this->posted_fingerprint = $fields[ self::FINGERPRINT_FIELD ];
		}
	}

	/**
	 * During a refresh, after WooCommerce worked out the totals with the new address and shipping: ask WooCommerce to reload the page when the result differs from the one the form was drawn with.
	 *
	 * @since 4.0.0
	 */
	public function reload_when_the_result_changed() {
		if ( null === $this->posted_fingerprint || ! function_exists( 'WC' ) || ! WC() || ! isset( WC()->session ) || ! is_object( WC()->session ) ) {
			return;
		}
		$current_fingerprint = $this->get_result_fingerprint();
		if ( '' !== $current_fingerprint && $current_fingerprint !== $this->posted_fingerprint ) {
			WC()->session->reload_checkout = true;
		}
	}

	/**
	 * Whether this request draws the Checkout block, so the classic filters stand aside.
	 *
	 * Never during the classic checkout's own requests (wc-ajax: refreshing
	 * the totals and placing the order), so the rules always hold when a
	 * classic checkout places its order, even when the shop's default
	 * checkout page uses the block.
	 *
	 * @since  4.0.0
	 * @return bool
	 */
	public static function is_block_checkout_page() {
		if ( defined( 'WC_DOING_AJAX' ) && WC_DOING_AJAX ) {
			return false;
		}
		return Woo_Checkout_Vis_Fields_Blocks::is_block_checkout();
	}

	/**
	 * Which section a list of WooCommerce fields belongs to, by the names of its fields.
	 *
	 * Version 2.0.0 looked at the first field only, so a field another plugin
	 * put first made the rules miss the whole section.
	 *
	 * @since  4.0.0
	 * @param  array $fields WooCommerce fields.
	 * @return string billing, shipping or ''.
	 */
	public static function get_section_type_of_fields( $fields ) {
		$counts = array(
			'billing'  => 0,
			'shipping' => 0,
		);
		foreach ( array_keys( (array) $fields ) as $field_name ) {
			foreach ( array_keys( $counts ) as $section_type ) {
				if ( 0 === strpos( (string) $field_name, $section_type . '_' ) ) {
					++$counts[ $section_type ];
				}
			}
		}
		if ( 0 === $counts['billing'] && 0 === $counts['shipping'] ) {
			return '';
		}
		return $counts['billing'] >= $counts['shipping'] ? 'billing' : 'shipping';
	}

	/**
	 * Apply the rules to a section's fields. Hooked to woocommerce_billing_fields and woocommerce_shipping_fields.
	 *
	 * Runs wherever WooCommerce builds the fields, so the rules also hold when
	 * the order is placed (WooCommerce reads and validates only these fields).
	 *
	 * @since  1.0.0
	 * @param  array $fields WooCommerce fields.
	 * @return array
	 */
	public function woo_checkout_hide_fields( $fields ) {
		if ( ! is_array( $fields ) || self::is_block_checkout_page() ) {
			return $fields;
		}

		$section_type = self::get_section_type_of_fields( $fields );
		if ( '' === $section_type ) {
			return $fields;
		}

		$evaluation = $this->rule_evaluator->evaluate_section_for_classic( $section_type );
		if ( empty( $evaluation['section_data'] ) ) {
			return $fields;
		}

		$fields = $this->woo_checkout_unset_field( $evaluation['section_data'], $fields );

		/**
		 * The section's fields after the free plugin hid its fields, for more of the result to be applied.
		 *
		 * @since 4.0.0
		 * @param array  $fields       WooCommerce fields.
		 * @param string $section_type billing or shipping.
		 * @param array  $evaluation   section_data, other and notice (Woo_Checkout_Vis_Fields_Rule_Evaluator::evaluate_section_for_classic()).
		 */
		$fields = apply_filters( 'woo_checkout_vis_fields_classic_fields', $fields, $section_type, $evaluation );

		$this->checkout_fields[ $section_type ] = $fields;
		return $fields;
	}

	/**
	 * Remove the fields the rule set hides.
	 *
	 * @since  1.0.0
	 * @param  array $section_data The rule set's field settings (see the evaluator).
	 * @param  array $fields       WooCommerce fields.
	 * @return array
	 */
	public function woo_checkout_unset_field( $section_data, $fields ) {
		foreach ( (array) $section_data as $field_name => $settings ) {
			if ( is_array( $settings ) && isset( $settings[ $field_name . '_hide' ] ) && 'yes' === $settings[ $field_name . '_hide' ] ) {
				unset( $fields[ $field_name ] );
			}
		}
		return $fields;
	}
}
