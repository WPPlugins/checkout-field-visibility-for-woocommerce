<?php

/**
 * Shared rules engine for classic and block checkout.
 *
 * @package Wp_Woo_Checkout_Vis_Fields
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates checkout visibility rulesets and returns normalized actions.
 */
class Woo_Checkout_Vis_Fields_Rule_Evaluator {

	/**
	 * Option key prefix.
	 *
	 * @var string
	 */
	private $plugin_input_prefix;

	/**
	 * @param string $plugin_input_prefix Plugin option prefix.
	 */
	public function __construct( $plugin_input_prefix = 'woo_checkout_' ) {
		$this->plugin_input_prefix = $plugin_input_prefix;
	}

	/**
	 * Evaluate billing and shipping rules for block checkout.
	 *
	 * @return array
	 */
	public function evaluate_for_checkout() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $this->empty_payload();
		}

		$hide_billing  = get_option( "{$this->plugin_input_prefix}hide_billing_fields_toggle" );
		$hide_shipping = get_option( "{$this->plugin_input_prefix}hide_shipping_fields_toggle" );

		$billing  = ( 'yes' === $hide_billing ) ? $this->evaluate_section( 'billing' ) : $this->empty_section_result();
		$shipping = ( 'yes' === $hide_shipping ) ? $this->evaluate_section( 'shipping' ) : $this->empty_section_result();

		return array(
			'billing'  => $billing,
			'shipping' => $shipping,
			'other'    => $this->merge_other_actions( $billing, $shipping ),
			'notices'  => $this->collect_all_qualifying_notices(),
		);
	}

	/**
	 * Evaluate a single section and return classic-compatible section data.
	 *
	 * @param string $section_type billing|shipping.
	 * @return array
	 */
	public function evaluate_section_for_classic( $section_type ) {
		// Classic behavior respects the enable toggles (filters won't run if toggles are off),
		// but keep this guard for parity when called directly.
		$toggle = get_option( "{$this->plugin_input_prefix}hide_{$section_type}_fields_toggle" );
		if ( 'yes' !== $toggle ) {
			$result = $this->empty_section_result();
		} else {
		$result = $this->evaluate_section( $section_type );
		}

		return array(
			'section_data' => $result['section_data'],
			'other'        => $result['other'],
			'notice'       => $result['notice'],
		);
	}

	/**
	 * @return array
	 */
	private function empty_payload() {
		return array(
			'billing'  => $this->empty_section_result(),
			'shipping' => $this->empty_section_result(),
			'other'    => $this->empty_other_actions(),
			'notices'  => array(),
		);
	}

	/**
	 * @return array
	 */
	private function empty_section_result() {
		return array(
			'matched_rule'    => null,
			'disable_section' => false,
			'fields'          => array(),
			'section_data'    => array(),
			'other'           => $this->empty_other_actions(),
			'notice'          => null,
		);
	}

	/**
	 * @return array
	 */
	private function empty_other_actions() {
		return array(
			'hide_terms'                   => false,
			'create_account_hide'          => false,
			'create_account_required'      => false,
			'create_account_default'       => false,
			'customer_logged_in_required'  => false,
		);
	}

	/**
	 * @param string $section_type billing|shipping.
	 * @return array
	 */
	private function evaluate_section( $section_type ) {
		$form_data = $this->load_section_form_data( $section_type );
		$result    = $this->empty_section_result();

		if ( empty( $form_data[ "{$this->plugin_input_prefix}{$section_type}_first_name" ] ) ) {
			return $result;
		}

		if ( ! $this->is_paid() ) {
			$first_name = $form_data[ "{$this->plugin_input_prefix}{$section_type}_first_name" ];
			$keys       = array_keys( $first_name );
			if ( empty( $keys ) ) {
				return $result;
			}

			$loop_index               = $keys[0];
			$result['matched_rule']   = $loop_index;
			$result['section_data'] = $this->build_section_data( $section_type, $form_data, $loop_index );
			$result                 = $this->hydrate_section_result( $section_type, $result, $form_data, $loop_index );
			return $result;
		}

		$rule_set_priority = $form_data[ "{$this->plugin_input_prefix}{$section_type}_rule_set_priority" ];
		if ( empty( $rule_set_priority ) ) {
			return $result;
		}

		$rule_set_priority = $this->sort_key_by_value_ascending( $rule_set_priority );

		foreach ( $rule_set_priority as $loop_index => $value ) {
			$break_loop         = false;
			$rule_toggle        = isset( $form_data[ "{$this->plugin_input_prefix}{$section_type}_rule_toggle" ][ $loop_index ] )
				? $form_data[ "{$this->plugin_input_prefix}{$section_type}_rule_toggle" ][ $loop_index ]
				: 'no';
			$condition_subfield = isset( $form_data[ "{$this->plugin_input_prefix}{$section_type}_condition_subfield" ][ $loop_index ] )
				? $form_data[ "{$this->plugin_input_prefix}{$section_type}_condition_subfield" ][ $loop_index ]
				: '';

			if ( 'yes' === $rule_toggle && '' !== $condition_subfield ) {
				$break_loop = true;
			} elseif ( '' === $condition_subfield ) {
				continue;
			}

			$condition = $form_data[ "{$this->plugin_input_prefix}{$section_type}_conditions" ][ $loop_index ];
			$operator  = $form_data[ "{$this->plugin_input_prefix}{$section_type}_operator" ][ $loop_index ];

			$is_condition_true = $this->condition_matches( $condition, $operator, $condition_subfield );

			if ( false === $is_condition_true && true !== $break_loop ) {
				continue;
			}
			if ( false === $is_condition_true && true === $break_loop ) {
				break;
			}

			$result['matched_rule']   = $loop_index;
			$result['section_data']   = $this->build_section_data( $section_type, $form_data, $loop_index );
			$result                   = $this->hydrate_section_result( $section_type, $result, $form_data, $loop_index );

			if ( $break_loop ) {
				break;
			}
		}

		return $result;
	}

	/**
	 * @param string $section_type Section type.
	 * @param array  $result Current result.
	 * @param array  $form_data Form data.
	 * @param int    $loop_index Rule index.
	 * @return array
	 */
	private function hydrate_section_result( $section_type, $result, $form_data, $loop_index ) {
		$disable_section = isset( $form_data[ "{$this->plugin_input_prefix}{$section_type}_disable_section" ][ $loop_index ] )
			? $form_data[ "{$this->plugin_input_prefix}{$section_type}_disable_section" ][ $loop_index ]
			: 'no';

		$result['disable_section'] = ( 'yes' === $disable_section );
		if ( $result['disable_section'] ) {
			$result['section_data'] = $this->apply_disable_section_section_data( $section_type, $result['section_data'] );
		}
		$result['fields']          = $this->build_normalized_fields( $section_type, $result['section_data'] );
		$result['other']           = $this->build_other_actions( $section_type, $form_data, $loop_index );
		$result['notice']          = $this->build_notice( $section_type, $loop_index );

		return $result;
	}

	/**
	 * @param string $section_type Section type.
	 * @param array  $section_data Section data.
	 * @return array
	 */
	private function apply_disable_section_section_data( $section_type, $section_data ) {
		$field_keys = array(
			'first_name',
			'last_name',
			'email',
			'phone',
			'company',
			'address_1',
			'address_2',
			'country',
			'state',
			'city',
			'postcode',
		);

		foreach ( $field_keys as $field_key ) {
			$field_name = "{$section_type}_{$field_key}";
			if ( ! isset( $section_data[ $field_name ] ) || ! is_array( $section_data[ $field_name ] ) ) {
				$section_data[ $field_name ] = array();
			}
			$section_data[ $field_name ][ $section_type . '_' . $field_key . '_hide' ] = 'yes';
		}

		return $section_data;
	}

	/**
	 * @param string $section_type Section type.
	 * @param array  $section_data Classic section data.
	 * @return array
	 */
	private function build_normalized_fields( $section_type, $section_data ) {
		$map = $this->get_field_map( $section_type );
		$fields = array();

		foreach ( $map as $woo_key => $meta ) {
			$hide_key      = $section_type . '_' . $woo_key . '_hide';
			$required_key  = $section_type . '_' . $woo_key . '_required';
			$field_name    = $section_type . '_' . $woo_key;
			$field_payload = array(
				'hidden'   => null,
				'required' => null,
			);

			if ( isset( $section_data[ $field_name ][ $hide_key ] ) ) {
				$field_payload['hidden'] = ( 'yes' === $section_data[ $field_name ][ $hide_key ] );
			}

			if ( isset( $section_data[ $field_name ][ $required_key ] ) ) {
				$field_payload['required'] = $section_data[ $field_name ][ $required_key ];
			}

			$fields[ $woo_key ] = $field_payload;
		}

		return $fields;
	}

	/**
	 * @param string $section_type Section type.
	 * @return array
	 */
	private function get_field_map( $section_type ) {
		unset( $section_type );
		return array(
			'first_name' => array(),
			'last_name'  => array(),
			'email'      => array(),
			'phone'      => array(),
			'company'    => array(),
			'address_1'  => array(),
			'address_2'  => array(),
			'country'    => array(),
			'state'      => array(),
			'city'       => array(),
			'postcode'   => array(),
		);
	}

	/**
	 * @param string $section_type Section type.
	 * @param array  $form_data Form data.
	 * @param int    $loop_index Rule index.
	 * @return array
	 */
	private function build_section_data( $section_type, $form_data, $loop_index ) {
		$section_data = array();

		$section_data[ "{$section_type}_first_name" ][ $section_type . '_first_name_hide' ] = $form_data[ "{$this->plugin_input_prefix}{$section_type}_first_name" ][ $loop_index ];
		$section_data[ "{$section_type}_last_name" ][ $section_type . '_last_name_hide' ]   = $form_data[ "{$this->plugin_input_prefix}{$section_type}_last_name" ][ $loop_index ];
		$section_data[ "{$section_type}_email" ][ $section_type . '_email_hide' ]           = $form_data[ "{$this->plugin_input_prefix}{$section_type}_email_address" ][ $loop_index ];
		$section_data[ "{$section_type}_phone" ][ $section_type . '_phone_hide' ]           = $form_data[ "{$this->plugin_input_prefix}{$section_type}_phone_number" ][ $loop_index ];

		$section_data[ "{$section_type}_company" ][ $section_type . '_company_hide' ]     = $form_data[ "{$this->plugin_input_prefix}{$section_type}_company" ][ $loop_index ];
		$section_data[ "{$section_type}_address_1" ][ $section_type . '_address_1_hide' ] = $form_data[ "{$this->plugin_input_prefix}{$section_type}_address_line_1" ][ $loop_index ];
		$section_data[ "{$section_type}_address_2" ][ $section_type . '_address_2_hide' ] = $form_data[ "{$this->plugin_input_prefix}{$section_type}_address_line_2" ][ $loop_index ];
		$section_data[ "{$section_type}_country" ][ $section_type . '_country_hide' ]     = $form_data[ "{$this->plugin_input_prefix}{$section_type}_country" ][ $loop_index ];
		$section_data[ "{$section_type}_state" ][ $section_type . '_state_hide' ]         = $form_data[ "{$this->plugin_input_prefix}{$section_type}_state" ][ $loop_index ];
		$section_data[ "{$section_type}_city" ][ $section_type . '_city_hide' ]           = $form_data[ "{$this->plugin_input_prefix}{$section_type}_city" ][ $loop_index ];
		$section_data[ "{$section_type}_postcode" ][ $section_type . '_postcode_hide' ] = $form_data[ "{$this->plugin_input_prefix}{$section_type}_postal_code" ][ $loop_index ];

		if ( $this->is_paid() ) {
			$section_data[ "{$section_type}_first_name" ][ $section_type . '_first_name_required' ] = $form_data[ "{$this->plugin_input_prefix}{$section_type}_first_name_switch" ][ $loop_index ];
			$section_data[ "{$section_type}_last_name" ][ $section_type . '_last_name_required' ]   = $form_data[ "{$this->plugin_input_prefix}{$section_type}_last_name_switch" ][ $loop_index ];
			$section_data[ "{$section_type}_email" ][ $section_type . '_email_required' ]           = $form_data[ "{$this->plugin_input_prefix}{$section_type}_email_address_switch" ][ $loop_index ];
			$section_data[ "{$section_type}_phone" ][ $section_type . '_phone_required' ]           = $form_data[ "{$this->plugin_input_prefix}{$section_type}_phone_number_switch" ][ $loop_index ];

			$section_data[ "{$section_type}_company" ][ $section_type . '_company_required' ]     = $form_data[ "{$this->plugin_input_prefix}{$section_type}_company_switch" ][ $loop_index ];
			$section_data[ "{$section_type}_address_1" ][ $section_type . '_address_1_required' ] = $form_data[ "{$this->plugin_input_prefix}{$section_type}_address_line_1_switch" ][ $loop_index ];
			$section_data[ "{$section_type}_address_2" ][ $section_type . '_address_2_required' ] = $form_data[ "{$this->plugin_input_prefix}{$section_type}_address_line_2_switch" ][ $loop_index ];
			$section_data[ "{$section_type}_country" ][ $section_type . '_country_required' ]     = $form_data[ "{$this->plugin_input_prefix}{$section_type}_country_switch" ][ $loop_index ];
			$section_data[ "{$section_type}_state" ][ $section_type . '_state_required' ]         = $form_data[ "{$this->plugin_input_prefix}{$section_type}_state_switch" ][ $loop_index ];
			$section_data[ "{$section_type}_city" ][ $section_type . '_city_required' ]           = $form_data[ "{$this->plugin_input_prefix}{$section_type}_city_switch" ][ $loop_index ];
			$section_data[ "{$section_type}_postcode" ][ $section_type . '_postcode_required' ] = $form_data[ "{$this->plugin_input_prefix}{$section_type}_postal_code_switch" ][ $loop_index ];

			$ruleset_type    = get_option( "{$this->plugin_input_prefix}{$section_type}_ruleset_type" );
			$ruleset_message = get_option( "{$this->plugin_input_prefix}{$section_type}_ruleset_message" );
			if ( isset( $ruleset_type[ $loop_index ], $ruleset_message[ $loop_index ] ) ) {
				$section_data[ "{$section_type}_ruleset_message_data" ] = array(
					$ruleset_type[ $loop_index ] => $ruleset_message[ $loop_index ],
				);
			}
		}

		return $section_data;
	}

	/**
	 * @param string $section_type Section type.
	 * @param array  $form_data Form data.
	 * @param int    $loop_index Rule index.
	 * @return array
	 */
	private function build_other_actions( $section_type, $form_data, $loop_index ) {
		$other = $this->empty_other_actions();

		if ( ! $this->is_paid() ) {
			return $other;
		}

		$terms = isset( $form_data[ "{$this->plugin_input_prefix}{$section_type}_term_conditions" ][ $loop_index ] )
			? $form_data[ "{$this->plugin_input_prefix}{$section_type}_term_conditions" ][ $loop_index ]
			: '';
		$create_account_hide = isset( $form_data[ "{$this->plugin_input_prefix}{$section_type}_create_account" ][ $loop_index ] )
			? $form_data[ "{$this->plugin_input_prefix}{$section_type}_create_account" ][ $loop_index ]
			: '';
		$create_account_switch = isset( $form_data[ "{$this->plugin_input_prefix}{$section_type}_create_account_switch" ][ $loop_index ] )
			? $form_data[ "{$this->plugin_input_prefix}{$section_type}_create_account_switch" ][ $loop_index ]
			: 'default';
		$logged_in_switch = isset( $form_data[ "{$this->plugin_input_prefix}{$section_type}_customer_logged_in_switch" ][ $loop_index ] )
			? $form_data[ "{$this->plugin_input_prefix}{$section_type}_customer_logged_in_switch" ][ $loop_index ]
			: 'default';

		if ( 'yes' === $terms ) {
			$other['hide_terms'] = true;
		}

		if ( 'yes' === $create_account_hide ) {
			$other['create_account_hide'] = true;
		}

		if ( 'yes' === $create_account_switch ) {
			$other['create_account_required'] = true;
			$other['create_account_default']  = true;
		}

		if ( 'yes' === $logged_in_switch ) {
			$other['customer_logged_in_required'] = true;
		}

		return $other;
	}

	/**
	 * @param string $section_type Section type.
	 * @param int    $loop_index Rule index.
	 * @return array|null
	 */
	private function build_notice( $section_type, $loop_index ) {
		if ( ! $this->is_paid() ) {
			return null;
		}

		$ruleset_type    = get_option( "{$this->plugin_input_prefix}{$section_type}_ruleset_type" );
		$ruleset_message = get_option( "{$this->plugin_input_prefix}{$section_type}_ruleset_message" );

		if ( empty( $ruleset_type[ $loop_index ] ) || empty( $ruleset_message[ $loop_index ] ) ) {
			return null;
		}

		return array(
			'type'    => $ruleset_type[ $loop_index ],
			'message' => $ruleset_message[ $loop_index ],
		);
	}

	/**
	 * Get every qualifying ruleset message for a section.
	 *
	 * @param string $section_type billing|shipping.
	 * @return array
	 */
	public function get_qualifying_notices_for_section( $section_type ) {
		return $this->collect_all_qualifying_notices_for_section( $section_type );
	}

	/**
	 * Collect every qualifying ruleset message for checkout display.
	 *
	 * @return array
	 */
	private function collect_all_qualifying_notices() {
		$notices = array();

		foreach ( array( 'billing', 'shipping' ) as $section_type ) {
			$notices = array_merge( $notices, $this->collect_all_qualifying_notices_for_section( $section_type ) );
		}

		return $notices;
	}

	/**
	 * Collect qualifying ruleset messages for a single section.
	 *
	 * @param string $section_type billing|shipping.
	 * @return array
	 */
	private function collect_all_qualifying_notices_for_section( $section_type ) {
		$notices = array();
		$toggle  = get_option( "{$this->plugin_input_prefix}hide_{$section_type}_fields_toggle" );

		if ( 'yes' !== $toggle ) {
			return $notices;
		}

		$form_data = $this->load_section_form_data( $section_type );
		if ( empty( $form_data[ "{$this->plugin_input_prefix}{$section_type}_first_name" ] ) ) {
			return $notices;
		}

		if ( ! $this->is_paid() ) {
			$keys = array_keys( $form_data[ "{$this->plugin_input_prefix}{$section_type}_first_name" ] );
			if ( empty( $keys ) ) {
				return $notices;
			}

			$notice = $this->build_notice( $section_type, $keys[0] );
			if ( ! empty( $notice['message'] ) ) {
				$notices[] = $this->format_notice_payload( $section_type, $keys[0], $notice );
			}

			return $notices;
		}

		$rule_set_priority = $form_data[ "{$this->plugin_input_prefix}{$section_type}_rule_set_priority" ];
		if ( empty( $rule_set_priority ) ) {
			return $notices;
		}

		$rule_set_priority = $this->sort_key_by_value_ascending( $rule_set_priority );

		foreach ( $rule_set_priority as $loop_index => $value ) {
			$break_loop         = false;
			$rule_toggle        = isset( $form_data[ "{$this->plugin_input_prefix}{$section_type}_rule_toggle" ][ $loop_index ] )
				? $form_data[ "{$this->plugin_input_prefix}{$section_type}_rule_toggle" ][ $loop_index ]
				: 'no';
			$condition_subfield = isset( $form_data[ "{$this->plugin_input_prefix}{$section_type}_condition_subfield" ][ $loop_index ] )
				? $form_data[ "{$this->plugin_input_prefix}{$section_type}_condition_subfield" ][ $loop_index ]
				: '';

			if ( 'yes' === $rule_toggle && '' !== $condition_subfield ) {
				$break_loop = true;
			} elseif ( '' === $condition_subfield ) {
				continue;
			}

			$condition = $form_data[ "{$this->plugin_input_prefix}{$section_type}_conditions" ][ $loop_index ];
			$operator  = $form_data[ "{$this->plugin_input_prefix}{$section_type}_operator" ][ $loop_index ];

			$is_condition_true = $this->condition_matches( $condition, $operator, $condition_subfield );

			if ( false === $is_condition_true && true !== $break_loop ) {
				continue;
			}
			if ( false === $is_condition_true && true === $break_loop ) {
				break;
			}

			$notice = $this->build_notice( $section_type, $loop_index );
			if ( ! empty( $notice['message'] ) ) {
				$notices[] = $this->format_notice_payload( $section_type, $loop_index, $notice );
			}

			if ( $break_loop ) {
				break;
			}
		}

		return $notices;
	}

	/**
	 * @param string $section_type Section type.
	 * @param int    $loop_index Rule index.
	 * @param array  $notice Notice data.
	 * @return array
	 */
	private function format_notice_payload( $section_type, $loop_index, $notice ) {
		return array(
			'id'           => 'zamartz/ruleset-' . $section_type . '-' . $loop_index,
			'type'         => $this->map_notice_type( $notice['type'] ),
			'wc_type'      => $this->map_notice_type_for_wc( $notice['type'] ),
			'ruleset_type' => $notice['type'],
			'message'      => $notice['message'],
			'section'      => $section_type,
			'rule'         => $loop_index,
		);
	}

	/**
	 * Map admin ruleset notice types to WordPress notice types.
	 *
	 * @param string $type Ruleset message type.
	 * @return string
	 */
	private function map_notice_type( $type ) {
		switch ( $type ) {
			case 'success':
				return 'success';
			case 'error':
				return 'error';
			case 'warning':
				return 'warning';
			case 'information':
			default:
				return 'info';
		}
	}

	/**
	 * Map admin ruleset notice types to WooCommerce session notice types.
	 *
	 * @param string $type Ruleset message type.
	 * @return string
	 */
	private function map_notice_type_for_wc( $type ) {
		switch ( $type ) {
			case 'success':
				return 'success';
			case 'error':
				return 'error';
			case 'information':
			case 'warning':
			default:
				return 'notice';
		}
	}

	/**
	 * Shipping other-actions override billing, matching classic filter order.
	 *
	 * @param array $billing Billing result.
	 * @param array $shipping Shipping result.
	 * @return array
	 */
	private function merge_other_actions( $billing, $shipping ) {
		$other = $this->empty_other_actions();

		foreach ( array( $billing, $shipping ) as $section_result ) {
			if ( empty( $section_result['other'] ) ) {
				continue;
			}
			foreach ( $section_result['other'] as $key => $value ) {
				if ( $value ) {
					$other[ $key ] = $value;
				}
			}
		}

		return $other;
	}

	/**
	 * @param string $section_type Section type.
	 * @return array
	 */
	private function load_section_form_data( $section_type ) {
		return array(
			"{$this->plugin_input_prefix}{$section_type}_first_name"              => get_option( "{$this->plugin_input_prefix}{$section_type}_first_name" ),
			"{$this->plugin_input_prefix}{$section_type}_last_name"               => get_option( "{$this->plugin_input_prefix}{$section_type}_last_name" ),
			"{$this->plugin_input_prefix}{$section_type}_email_address"           => get_option( "{$this->plugin_input_prefix}{$section_type}_email_address" ),
			"{$this->plugin_input_prefix}{$section_type}_phone_number"            => get_option( "{$this->plugin_input_prefix}{$section_type}_phone_number" ),
			"{$this->plugin_input_prefix}{$section_type}_first_name_switch"       => get_option( "{$this->plugin_input_prefix}{$section_type}_first_name_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_last_name_switch"        => get_option( "{$this->plugin_input_prefix}{$section_type}_last_name_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_email_address_switch"    => get_option( "{$this->plugin_input_prefix}{$section_type}_email_address_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_phone_number_switch"     => get_option( "{$this->plugin_input_prefix}{$section_type}_phone_number_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_company"                 => get_option( "{$this->plugin_input_prefix}{$section_type}_company" ),
			"{$this->plugin_input_prefix}{$section_type}_address_line_1"          => get_option( "{$this->plugin_input_prefix}{$section_type}_address_line_1" ),
			"{$this->plugin_input_prefix}{$section_type}_address_line_2"          => get_option( "{$this->plugin_input_prefix}{$section_type}_address_line_2" ),
			"{$this->plugin_input_prefix}{$section_type}_country"                   => get_option( "{$this->plugin_input_prefix}{$section_type}_country" ),
			"{$this->plugin_input_prefix}{$section_type}_state"                     => get_option( "{$this->plugin_input_prefix}{$section_type}_state" ),
			"{$this->plugin_input_prefix}{$section_type}_city"                      => get_option( "{$this->plugin_input_prefix}{$section_type}_city" ),
			"{$this->plugin_input_prefix}{$section_type}_postal_code"             => get_option( "{$this->plugin_input_prefix}{$section_type}_postal_code" ),
			"{$this->plugin_input_prefix}{$section_type}_company_switch"          => get_option( "{$this->plugin_input_prefix}{$section_type}_company_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_address_line_1_switch"   => get_option( "{$this->plugin_input_prefix}{$section_type}_address_line_1_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_address_line_2_switch"   => get_option( "{$this->plugin_input_prefix}{$section_type}_address_line_2_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_country_switch"          => get_option( "{$this->plugin_input_prefix}{$section_type}_country_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_state_switch"              => get_option( "{$this->plugin_input_prefix}{$section_type}_state_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_city_switch"               => get_option( "{$this->plugin_input_prefix}{$section_type}_city_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_postal_code_switch"      => get_option( "{$this->plugin_input_prefix}{$section_type}_postal_code_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_disable_section"         => get_option( "{$this->plugin_input_prefix}{$section_type}_disable_section" ),
			"{$this->plugin_input_prefix}{$section_type}_term_conditions"         => get_option( "{$this->plugin_input_prefix}{$section_type}_term_conditions" ),
			"{$this->plugin_input_prefix}{$section_type}_create_account"          => get_option( "{$this->plugin_input_prefix}{$section_type}_create_account" ),
			"{$this->plugin_input_prefix}{$section_type}_create_account_switch"   => get_option( "{$this->plugin_input_prefix}{$section_type}_create_account_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_customer_logged_in_switch" => get_option( "{$this->plugin_input_prefix}{$section_type}_customer_logged_in_switch" ),
			"{$this->plugin_input_prefix}{$section_type}_conditions"              => get_option( "{$this->plugin_input_prefix}{$section_type}_conditions" ),
			"{$this->plugin_input_prefix}{$section_type}_operator"                  => get_option( "{$this->plugin_input_prefix}{$section_type}_operator" ),
			"{$this->plugin_input_prefix}{$section_type}_condition_subfield"      => get_option( "{$this->plugin_input_prefix}{$section_type}_condition_subfield" ),
			"{$this->plugin_input_prefix}{$section_type}_rule_set_priority"       => get_option( "{$this->plugin_input_prefix}{$section_type}_rule_set_priority" ),
			"{$this->plugin_input_prefix}{$section_type}_rule_toggle"               => get_option( "{$this->plugin_input_prefix}{$section_type}_rule_toggle" ),
		);
	}

	/**
	 * @return bool
	 */
	public function is_paid() {
		$api_license_key  = get_option( "{$this->plugin_input_prefix}api_license_key" );
		$api_get_response = get_option( "{$this->plugin_input_prefix}api_get_response" );
		return ! empty( $api_license_key ) && ! empty( $api_get_response ) && isset( $api_get_response->activated ) && true === $api_get_response->activated;
	}

	/**
	 * @param string $condition Condition key.
	 * @param string $operator Operator key.
	 * @param mixed  $condition_subfield Subfield value.
	 * @return bool
	 */
	public function condition_matches( $condition, $operator, $condition_subfield ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}

		$cart = WC()->cart;

		switch ( $condition ) {
			case 'order_total':
				$amount = (float) $cart->get_total( 'edit' );
				return $this->compare_amount( $amount, $operator, $condition_subfield );
			case 'order_subtotal':
				$amount = (float) $cart->get_cart_contents_total();
				return $this->compare_amount( $amount, $operator, $condition_subfield );
			case 'shipping_amount':
				$amount = (float) $cart->get_shipping_total();
				return $this->compare_amount( $amount, $operator, $condition_subfield );
			case 'tax_amount':
				$amount = (float) $cart->get_total_tax();
				return $this->compare_amount( $amount, $operator, $condition_subfield );
			default:
				if ( empty( $cart->get_cart() ) ) {
					return false;
				}
				return $this->compare_list_condition( $condition, $operator, $condition_subfield );
		}
	}

	/**
	 * @param float  $amount Amount.
	 * @param string $operator Operator.
	 * @param mixed  $condition_subfield Subfield.
	 * @return bool
	 */
	private function compare_amount( $amount, $operator, $condition_subfield ) {
		$target = floatval( preg_replace( '#[^\d.]#', '', (string) $condition_subfield ) );

		switch ( $operator ) {
			case 'less_than':
				return $amount < $target;
			case 'greater_than':
				return $amount > $target;
			case 'less_than_equal':
				return $amount <= $target;
			case 'greater_than_equal':
				return $amount >= $target;
			case 'equal':
				return $amount === $target;
			default:
				return false;
		}
	}

	/**
	 * @param string $condition Condition key.
	 * @param string $operator Operator key.
	 * @param mixed  $condition_subfield Subfield values.
	 * @return bool
	 */
	private function compare_list_condition( $condition, $operator, $condition_subfield ) {
		$values_in_context = $this->get_list_values_for_condition( $condition );
		$targets           = (array) $condition_subfield;

		if ( 'coupon_applied' === $condition ) {
			$targets           = array_map( array( $this, 'normalize_coupon_token' ), array_map( 'strval', $targets ) );
			$values_in_context = array_map( 'strtolower', $values_in_context );
		} else {
			$targets           = array_map( 'strval', $targets );
			$values_in_context = array_map( 'strval', $values_in_context );
		}

		foreach ( $targets as $target ) {
			if ( ( 'contains' === $operator || 'is' === $operator ) && in_array( $target, $values_in_context, true ) ) {
				return true;
			}
			if ( ( 'not_contain' === $operator || 'is_not' === $operator ) && in_array( $target, $values_in_context, true ) ) {
				return false;
			}
		}

		if ( 'contains' === $operator || 'is' === $operator ) {
			return false;
		}

		return true;
	}

	/**
	 * @param string $token Coupon code or post ID.
	 * @return string
	 */
	private function normalize_coupon_token( $token ) {
		if ( is_numeric( $token ) ) {
			$coupon = get_post( (int) $token );
			if ( $coupon && 'shop_coupon' === $coupon->post_type ) {
				return strtolower( $coupon->post_title );
			}
		}

		return strtolower( (string) $token );
	}

	/**
	 * @param string $condition_type Condition type.
	 * @return array
	 */
	private function get_list_values_for_condition( $condition_type ) {
		$cart      = WC()->cart;
		$cart_data = $cart->get_cart();
		$values    = array();

		switch ( $condition_type ) {
			case 'product_in_cart':
				foreach ( $cart_data as $cart_item ) {
					$product_id = (string) $cart_item['product_id'];
					if ( ! in_array( $product_id, $values, true ) ) {
						$values[] = $product_id;
					}
				}
				break;
			case 'product_variations':
				foreach ( $cart_data as $cart_item ) {
					$variation_id = (string) $cart_item['variation_id'];
					if ( '0' !== $variation_id && ! in_array( $variation_id, $values, true ) ) {
						$values[] = $variation_id;
					}
				}
				break;
			case 'product_categories':
				foreach ( $cart_data as $cart_item ) {
					$product_id            = $cart_item['product_id'];
					$product_category_list = get_the_terms( $product_id, 'product_cat' );
					if ( empty( $product_category_list ) || is_wp_error( $product_category_list ) ) {
						continue;
					}
					foreach ( $product_category_list as $category ) {
						$term_id = (string) $category->term_id;
						if ( ! in_array( $term_id, $values, true ) ) {
							$values[] = $term_id;
						}
					}
				}
				break;
			case 'coupon_applied':
				foreach ( $cart->get_applied_coupons() as $coupon_code ) {
					$values[] = strtolower( $coupon_code );
				}
				break;
			case 'customer_roles':
				if ( is_user_logged_in() ) {
					$user    = wp_get_current_user();
					$values  = array_map( 'strval', (array) $user->roles );
				}
				break;
		}

		return $values;
	}

	/**
	 * @param array $to_sort Sortable array.
	 * @return array
	 */
	private function sort_key_by_value_ascending( $to_sort ) {
		if ( empty( $to_sort ) ) {
			return $to_sort;
		}

		$empty_value_array = array();
		asort( $to_sort );
		foreach ( $to_sort as $key => $value ) {
			if ( empty( $value ) && '0' !== $value ) {
				$empty_value_array[ $key ] = $value;
				unset( $to_sort[ $key ] );
			}
		}

		return $to_sort + $empty_value_array;
	}
}
