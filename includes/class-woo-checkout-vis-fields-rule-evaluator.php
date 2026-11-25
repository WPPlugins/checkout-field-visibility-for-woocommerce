<?php
/**
 * The rules engine: reads the saved rule sets and works out what checkout should do.
 *
 * @link       https://zamartz.com
 * @since      2.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * One class turns the saved rule sets into one plain result, with no output
 * of its own. The classic checkout, the Checkout block and the server-side
 * checks all apply that result, so the two checkout paths cannot disagree.
 *
 * The free plugin checks the first rule set of each section, with its order
 * total condition, and hides its fields. Everything else is added through
 * filters, which the paid add-on uses (and anyone may use):
 *
 * - woo_checkout_vis_fields_rulesets_to_check ( array( first rule set ), $section_type, $form_data, $all_ruleset_keys )
 *       The rule sets to check, in order. The add-on returns every rule set by priority.
 * - woo_checkout_vis_fields_condition_matches ( null, $condition, $operator, $value, $cart )
 *       The answer for a condition the free plugin does not check (true or false).
 *       Left null, the condition does not match.
 * - woo_checkout_vis_fields_section_result ( $result, $section_type, $ruleset_key, $form_data )
 *       What a qualifying rule set does, beyond hiding fields: required
 *       fields, the whole section, the other checkout rules and its message.
 * - woo_checkout_vis_fields_rule_stops_checking ( false, $section_type, $ruleset_key, $form_data )
 *       Whether a rule set that qualified ends the checking. Only asked of a
 *       rule set that qualified: one that did not qualify never stops anything.
 * - woo_checkout_vis_fields_section_notices ( array(), $section_type, $qualifying_ruleset_keys, $form_data )
 *       The messages to show at checkout (see format_notice()).
 *
 * When several rule sets qualify, the last one checked decides the section:
 * its result replaces the earlier ones; nothing is merged.
 *
 * @since      2.0.0
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/includes
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Woo_Checkout_Vis_Fields_Rule_Evaluator {

	/**
	 * Option name prefix.
	 *
	 * @since 2.0.0
	 * @var string
	 */
	private $plugin_input_prefix;

	/**
	 * The rule sets that qualified in the last check of each section.
	 *
	 * @since 4.0.0
	 * @var array Section type => rule set numbers, in the order checked.
	 */
	private $qualifying_rulesets = array(
		'billing'  => array(),
		'shipping' => array(),
	);

	/**
	 * Keep the option prefix.
	 *
	 * @since 2.0.0
	 * @param string $plugin_input_prefix Plugin option prefix.
	 */
	public function __construct( $plugin_input_prefix = 'woo_checkout_' ) {
		$this->plugin_input_prefix = $plugin_input_prefix;
	}

	/**
	 * The result for both sections, the checkout-wide rules and the messages, as the Checkout block receives it.
	 *
	 * @since  2.0.0
	 * @return array billing, shipping, other, notices.
	 */
	public function evaluate_for_checkout() {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return $this->empty_payload();
		}

		$billing  = $this->evaluate_section_if_on( 'billing' );
		$shipping = $this->evaluate_section_if_on( 'shipping' );

		$notices = array();
		foreach ( array( 'billing', 'shipping' ) as $section_type ) {
			if ( $this->is_section_on( $section_type ) ) {
				$notices = array_merge( $notices, $this->collect_notices( $section_type ) );
			}
		}

		return array(
			'billing'  => $billing,
			'shipping' => $shipping,
			'other'    => $this->merge_other_actions( $billing, $shipping ),
			'notices'  => $notices,
		);
	}

	/**
	 * The result for one section, in the shape the classic checkout uses.
	 *
	 * @since  2.0.0
	 * @param  string $section_type billing or shipping.
	 * @return array section_data, other, notice.
	 */
	public function evaluate_section_for_classic( $section_type ) {
		$result = $this->evaluate_section_if_on( $section_type );
		return array(
			'section_data' => $result['section_data'],
			'other'        => $result['other'],
			'notice'       => $result['notice'],
		);
	}

	/**
	 * Every message of the rule sets that qualify in one section, in the order checked.
	 *
	 * @since  2.0.0
	 * @param  string $section_type billing or shipping.
	 * @return array
	 */
	public function get_qualifying_notices_for_section( $section_type ) {
		if ( ! $this->is_section_on( $section_type ) ) {
			return array();
		}
		$this->evaluate_section( $section_type );
		return $this->collect_notices( $section_type );
	}

	/**
	 * What each rule set the section checks would do if it applied, whatever its condition says now.
	 *
	 * The Checkout block draws its forms once, so a field any of these could
	 * hide is drawn optional and hidden or shown on the page as the result
	 * changes with the cart.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return array[] One section result per rule set, in the order checked.
	 */
	public function get_possible_section_results( $section_type ) {
		if ( ! $this->is_section_on( $section_type ) ) {
			return array();
		}
		$form_data        = Woo_Checkout_Vis_Fields_Ruleset_Options::load_section( $section_type );
		$all_ruleset_keys = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_keys( $section_type, $form_data );
		if ( empty( $all_ruleset_keys ) ) {
			return array();
		}
		$rulesets_to_check = apply_filters( 'woo_checkout_vis_fields_rulesets_to_check', array( $all_ruleset_keys[0] ), $section_type, $form_data, $all_ruleset_keys );
		$results           = array();
		foreach ( (array) $rulesets_to_check as $ruleset_key ) {
			if ( Woo_Checkout_Vis_Fields_Ruleset_Options::is_ruleset_key( $ruleset_key ) && in_array( (int) $ruleset_key, $all_ruleset_keys, true ) ) {
				$results[] = $this->build_ruleset_result( $section_type, (int) $ruleset_key, $form_data );
			}
		}
		return $results;
	}

	/**
	 * The rule sets that qualified in the last check of a section.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return int[]
	 */
	public function get_qualifying_rulesets( $section_type ) {
		return isset( $this->qualifying_rulesets[ $section_type ] ) ? $this->qualifying_rulesets[ $section_type ] : array();
	}

	/**
	 * The one rules engine of this request, shared by every part that applies its result (the paid add-on included).
	 *
	 * @since  4.0.0
	 * @return Woo_Checkout_Vis_Fields_Rule_Evaluator
	 */
	public static function get_shared() {
		static $shared = null;
		if ( null === $shared ) {
			$shared = new self( 'woo_checkout_' );
		}
		return $shared;
	}

	/**
	 * Whether a section's switch is on ("Hide billing fields", "Hide shipping fields").
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return bool
	 */
	private function is_section_on( $section_type ) {
		return 'yes' === get_option( "{$this->plugin_input_prefix}hide_{$section_type}_fields_toggle" );
	}

	/**
	 * A section's result, or the empty result when its switch is off.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return array
	 */
	private function evaluate_section_if_on( $section_type ) {
		if ( ! $this->is_section_on( $section_type ) ) {
			$this->qualifying_rulesets[ $section_type ] = array();
			return $this->empty_section_result();
		}
		return $this->evaluate_section( $section_type );
	}

	/**
	 * The payload when there is no cart.
	 *
	 * @since  2.0.0
	 * @return array
	 */
	private function empty_payload() {
		return array(
			'billing'  => $this->empty_section_result(),
			'shipping' => $this->empty_section_result(),
			'other'    => self::empty_other_actions(),
			'notices'  => array(),
		);
	}

	/**
	 * A section's result when no rule set qualifies.
	 *
	 * @since  2.0.0
	 * @return array
	 */
	public function empty_section_result() {
		return array(
			'matched_rule'    => null,
			'disable_section' => false,
			'fields'          => array(),
			'section_data'    => array(),
			'other'           => self::empty_other_actions(),
			'notice'          => null,
		);
	}

	/**
	 * The checkout-wide rules, all off.
	 *
	 * @since  2.0.0
	 * @return array
	 */
	public static function empty_other_actions() {
		return array(
			'hide_terms'                  => false,
			'create_account_hide'         => false,
			'create_account_required'     => false,
			'create_account_default'      => false,
			'customer_logged_in_required' => false,
		);
	}

	/**
	 * Check one section's rule sets and return the result of the last one that qualifies.
	 *
	 * @since  2.0.0
	 * @param  string $section_type billing or shipping.
	 * @return array
	 */
	private function evaluate_section( $section_type ) {
		$this->qualifying_rulesets[ $section_type ] = array();
		$result                                     = $this->empty_section_result();

		$form_data        = Woo_Checkout_Vis_Fields_Ruleset_Options::load_section( $section_type );
		$all_ruleset_keys = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_keys( $section_type, $form_data );
		if ( empty( $all_ruleset_keys ) ) {
			return $result;
		}

		// Free: the first stored rule set only, whatever its priority (as in version 2.0.0).
		$rulesets_to_check = apply_filters( 'woo_checkout_vis_fields_rulesets_to_check', array( $all_ruleset_keys[0] ), $section_type, $form_data, $all_ruleset_keys );

		foreach ( (array) $rulesets_to_check as $ruleset_key ) {
			if ( ! Woo_Checkout_Vis_Fields_Ruleset_Options::is_ruleset_key( $ruleset_key ) || ! in_array( (int) $ruleset_key, $all_ruleset_keys, true ) ) {
				continue;
			}
			$ruleset_key = (int) $ruleset_key;
			if ( ! $this->ruleset_qualifies( $section_type, $ruleset_key, $form_data ) ) {
				// A rule set that does not qualify never stops the checking.
				continue;
			}

			$this->qualifying_rulesets[ $section_type ][] = $ruleset_key;
			$result                                       = $this->build_ruleset_result( $section_type, $ruleset_key, $form_data );

			if ( true === apply_filters( 'woo_checkout_vis_fields_rule_stops_checking', false, $section_type, $ruleset_key, $form_data ) ) {
				break;
			}
		}

		return $result;
	}

	/**
	 * Whether a rule set's condition holds now.
	 *
	 * - No condition stored (a rule set saved by the free plugin of version
	 *   2.0.0 or earlier, which could not store one, or "No condition"
	 *   chosen): it always qualifies, as it always applied before.
	 * - A condition with no value (an amount left empty): it never
	 *   qualifies, as version 2.0.0 skipped it.
	 * - A condition whose operator needs choosing (none, or one that does
	 *   not fit it: Woo_Checkout_Vis_Fields_Ruleset_Options::operator_needs_choosing()):
	 *   it never qualifies until the owner chooses an operator; the settings
	 *   screen and the Status screen say so. Before 4.0.1 a list condition
	 *   with an amount operator qualified on every order.
	 * - Otherwise: the condition is checked (condition_matches()).
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @param  int    $ruleset_key  The rule set's number.
	 * @param  array  $form_data    The section's stored values.
	 * @return bool
	 */
	public function ruleset_qualifies( $section_type, $ruleset_key, $form_data ) {
		$condition = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_value( $form_data, $section_type, 'conditions', $ruleset_key, '' );
		if ( ! is_string( $condition ) || '' === $condition ) {
			return true;
		}
		$condition_value = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_value( $form_data, $section_type, 'condition_subfield', $ruleset_key, '' );
		if ( '' === $condition_value || null === $condition_value || array() === $condition_value ) {
			return false;
		}
		$operator = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_value( $form_data, $section_type, 'operator', $ruleset_key, '' );
		if ( Woo_Checkout_Vis_Fields_Ruleset_Options::operator_needs_choosing( $condition, $operator ) ) {
			return false;
		}
		return $this->condition_matches( $condition, is_string( $operator ) ? $operator : '', $condition_value );
	}

	/**
	 * What one qualifying rule set does: the fields it hides, then whatever the filter adds.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @param  int    $ruleset_key  The rule set's number.
	 * @param  array  $form_data    The section's stored values.
	 * @return array
	 */
	private function build_ruleset_result( $section_type, $ruleset_key, $form_data ) {
		$result                 = $this->empty_section_result();
		$result['matched_rule'] = $ruleset_key;

		$section_data = array();
		foreach ( Woo_Checkout_Vis_Fields_Ruleset_Options::FIELD_KEYS as $setting => $woocommerce_key ) {
			$field_name                  = "{$section_type}_{$woocommerce_key}";
			$section_data[ $field_name ] = array(
				"{$field_name}_hide" => Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_value( $form_data, $section_type, $setting, $ruleset_key, 'no' ),
			);
		}
		$result['section_data'] = $section_data;
		$result['fields']       = self::build_fields_from_section_data( $section_type, $section_data );

		$filtered_result = apply_filters( 'woo_checkout_vis_fields_section_result', $result, $section_type, $ruleset_key, $form_data );
		return is_array( $filtered_result ) ? array_merge( $this->empty_section_result(), $filtered_result ) : $result;
	}

	/**
	 * The per-field result (hidden, required) from a section's field settings.
	 *
	 * hidden is true or false when a hide setting is stored, null otherwise;
	 * required is the stored "required" switch ("yes", "no" or "default") or null.
	 *
	 * @since  2.0.0
	 * @param  string $section_type billing or shipping.
	 * @param  array  $section_data "billing_company" => array( "billing_company_hide" => "yes", ... ).
	 * @return array WooCommerce field key => array( hidden, required ).
	 */
	public static function build_fields_from_section_data( $section_type, $section_data ) {
		$fields = array();
		foreach ( Woo_Checkout_Vis_Fields_Ruleset_Options::FIELD_KEYS as $woocommerce_key ) {
			$field_name    = "{$section_type}_{$woocommerce_key}";
			$field_payload = array(
				'hidden'   => null,
				'required' => null,
			);
			if ( isset( $section_data[ $field_name ][ "{$field_name}_hide" ] ) ) {
				$field_payload['hidden'] = ( 'yes' === $section_data[ $field_name ][ "{$field_name}_hide" ] );
			}
			if ( isset( $section_data[ $field_name ][ "{$field_name}_required" ] ) ) {
				$field_payload['required'] = $section_data[ $field_name ][ "{$field_name}_required" ];
			}
			$fields[ $woocommerce_key ] = $field_payload;
		}
		return $fields;
	}

	/**
	 * The messages of the rule sets that qualified in the last check of a section.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return array
	 */
	private function collect_notices( $section_type ) {
		$notices = apply_filters(
			'woo_checkout_vis_fields_section_notices',
			array(),
			$section_type,
			$this->get_qualifying_rulesets( $section_type ),
			Woo_Checkout_Vis_Fields_Ruleset_Options::load_section( $section_type )
		);
		return is_array( $notices ) ? array_values( $notices ) : array();
	}

	/**
	 * One message in the shape the classic checkout and the Checkout block both read.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @param  int    $ruleset_key  The rule set's number.
	 * @param  string $message_type information, success, warning or error.
	 * @param  string $message      The message.
	 * @return array
	 */
	public static function format_notice( $section_type, $ruleset_key, $message_type, $message ) {
		return array(
			'id'           => 'zamartz/ruleset-' . $section_type . '-' . $ruleset_key,
			'type'         => self::map_notice_type( $message_type ),
			'wc_type'      => self::map_notice_type_for_wc( $message_type ),
			'ruleset_type' => $message_type,
			'message'      => $message,
			'section'      => $section_type,
			'rule'         => $ruleset_key,
		);
	}

	/**
	 * A message type as the Checkout block's notices name it.
	 *
	 * @since  2.0.0
	 * @param  string $message_type The rule set's message type.
	 * @return string
	 */
	public static function map_notice_type( $message_type ) {
		switch ( $message_type ) {
			case 'success':
				return 'success';
			case 'error':
				return 'error';
			case 'warning':
				return 'warning';
			default:
				return 'info';
		}
	}

	/**
	 * A message type as WooCommerce's classic notices name it.
	 *
	 * @since  2.0.0
	 * @param  string $message_type The rule set's message type.
	 * @return string
	 */
	public static function map_notice_type_for_wc( $message_type ) {
		switch ( $message_type ) {
			case 'success':
				return 'success';
			case 'error':
				return 'error';
			default:
				return 'notice';
		}
	}

	/**
	 * The checkout-wide rules of both sections together: a rule on in either section is on.
	 *
	 * @since  2.0.0
	 * @param  array $billing  The billing result.
	 * @param  array $shipping The shipping result.
	 * @return array
	 */
	private function merge_other_actions( $billing, $shipping ) {
		$other = self::empty_other_actions();
		foreach ( array( $billing, $shipping ) as $section_result ) {
			if ( empty( $section_result['other'] ) || ! is_array( $section_result['other'] ) ) {
				continue;
			}
			foreach ( $section_result['other'] as $action_name => $is_on ) {
				if ( array_key_exists( $action_name, $other ) && true === $is_on ) {
					$other[ $action_name ] = true;
				}
			}
		}
		return $other;
	}

	/**
	 * Whether a condition holds for the current cart.
	 *
	 * The free plugin checks the order total. Any other condition is asked of
	 * the filter woo_checkout_vis_fields_condition_matches; with no answer, it
	 * does not match.
	 *
	 * @since  2.0.0
	 * @param  string $condition The condition, such as order_total.
	 * @param  string $operator  The operator, such as greater_than.
	 * @param  mixed  $value     The value the rule set compares with.
	 * @return bool
	 */
	public function condition_matches( $condition, $operator, $value ) {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return false;
		}
		$cart = WC()->cart;

		if ( 'order_total' === $condition ) {
			return self::compare_amount( (float) $cart->get_total( 'edit' ), $operator, $value );
		}

		return true === apply_filters( 'woo_checkout_vis_fields_condition_matches', null, $condition, $operator, $value, $cart );
	}

	/**
	 * Compare an amount from the cart with the amount a rule set stores.
	 *
	 * "Equal to" allows for rounding to the cent.
	 *
	 * @since  2.0.0
	 * @param  float  $amount   The cart's amount.
	 * @param  string $operator less_than, greater_than, less_than_equal, greater_than_equal or equal.
	 * @param  mixed  $value    The stored amount (see read_amount()).
	 * @return bool
	 */
	public static function compare_amount( $amount, $operator, $value ) {
		$target = self::read_amount( $value );
		$amount = (float) $amount;

		switch ( $operator ) {
			case 'less_than':
				return $amount < $target;
			case 'greater_than':
				return $amount > $target;
			case 'less_than_equal':
				return $amount <= $target || abs( $amount - $target ) < 0.005;
			case 'greater_than_equal':
				return $amount >= $target || abs( $amount - $target ) < 0.005;
			case 'equal':
				return abs( $amount - $target ) < 0.005;
			default:
				return false;
		}
	}

	/**
	 * Read a stored amount as a number.
	 *
	 * Currency signs, spaces and other characters are dropped (a minus sign
	 * too, as before: amounts are never negative). A comma is read as the
	 * decimal mark when it is ("19,99" is 19.99, "1.234,50" is 1234.50) and
	 * as a thousands separator when it groups three digits ("1,000" and
	 * "$1,000.50"). Version 2.0.0 dropped every comma, reading "19,99" as 1999.
	 *
	 * @since  4.0.0
	 * @param  mixed $value The stored amount.
	 * @return float
	 */
	public static function read_amount( $value ) {
		if ( ! is_scalar( $value ) ) {
			return 0.0;
		}
		$text       = (string) preg_replace( '/[^\d.,]/', '', (string) $value );
		$last_comma = strrpos( $text, ',' );
		$last_dot   = strrpos( $text, '.' );

		if ( false !== $last_comma && false !== $last_dot ) {
			if ( $last_comma > $last_dot ) {
				// 1.234,50: dots group thousands, the comma is the decimal mark.
				$text = str_replace( ',', '.', str_replace( '.', '', $text ) );
			} else {
				// 1,234.50: commas group thousands.
				$text = str_replace( ',', '', $text );
			}
		} elseif ( false !== $last_comma ) {
			if ( preg_match( '/^\d{1,3}(,\d{3})+$/', $text ) ) {
				$text = str_replace( ',', '', $text );
			} else {
				$text = str_replace( ',', '', substr_replace( $text, '.', $last_comma, 1 ) );
			}
		} elseif ( substr_count( $text, '.' ) > 1 ) {
			if ( preg_match( '/^\d{1,3}(\.\d{3})+$/', $text ) ) {
				$text = str_replace( '.', '', $text );
			} else {
				$last_dot = strrpos( $text, '.' );
				$text     = str_replace( '.', '', substr( $text, 0, $last_dot ) ) . substr( $text, $last_dot );
			}
		}
		return (float) $text;
	}
}
