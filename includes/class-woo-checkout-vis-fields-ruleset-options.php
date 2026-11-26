<?php
/**
 * The stored rule sets: their option names and how each stored value is cleaned.
 *
 * @link       https://zamartz.com
 * @since      4.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Names and cleaning rules for the options the rule sets are stored in.
 *
 * Every setting of a rule set is one option per section, holding an array
 * keyed by the rule set's number, for example
 * woo_checkout_billing_company = array( 1 => 'yes', 3 => 'no' ). The names
 * are the ones version 2.0.0 used and must not change: sites updating from
 * it keep every rule set.
 *
 * The free plugin saves and applies the hide settings and the order total
 * condition. The other settings belong to the paid add-on; the free plugin
 * reads them only to keep them (it never deletes or rewrites them) and to
 * remove them on uninstall when the add-on is not installed.
 *
 * @since      4.0.0
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/includes
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Woo_Checkout_Vis_Fields_Ruleset_Options {

	/**
	 * Prefix of every option the plugin owns.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const PREFIX = 'woo_checkout_';

	/**
	 * The two sections of the checkout form the rule sets work on.
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const SECTION_TYPES = array( 'billing', 'shipping' );

	/**
	 * The field names in the stored settings => WooCommerce's own field keys.
	 *
	 * @since 4.0.0
	 * @var array
	 */
	const FIELD_KEYS = array(
		'first_name'     => 'first_name',
		'last_name'      => 'last_name',
		'email_address'  => 'email',
		'phone_number'   => 'phone',
		'company'        => 'company',
		'address_line_1' => 'address_1',
		'address_line_2' => 'address_2',
		'country'        => 'country',
		'state'          => 'state',
		'city'           => 'city',
		'postal_code'    => 'postcode',
	);

	/**
	 * The fields shown under "account fields".
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const ACCOUNT_FIELDS = array( 'first_name', 'last_name', 'email_address', 'phone_number' );

	/**
	 * The fields shown under "address fields".
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const ADDRESS_FIELDS = array( 'company', 'address_line_1', 'address_line_2', 'country', 'state', 'city', 'postal_code' );

	/**
	 * The condition settings of a rule set (the free plugin uses them for the order total).
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const CONDITION_SETTINGS = array( 'conditions', 'operator', 'condition_subfield' );

	/**
	 * The rule set settings that belong to the paid add-on, without the 11 "required" switches.
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const PAID_SETTINGS = array(
		'disable_section',
		'term_conditions',
		'user_account_combination',
		'create_account',
		'create_account_switch',
		'customer_logged_in',
		'customer_logged_in_switch',
		'rule_set_priority',
		'rule_toggle',
		'ruleset_type',
		'ruleset_message',
	);

	/**
	 * The operators an amount condition compares with.
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const AMOUNT_OPERATORS = array( 'less_than', 'greater_than', 'less_than_equal', 'greater_than_equal', 'equal' );

	/**
	 * The operators a list condition (roles, products, coupons) compares with.
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const LIST_OPERATORS = array( 'is', 'is_not', 'contains', 'not_contain' );

	/**
	 * The operators that fit a condition: amount operators for an amount; for a list (roles, products, categories,
	 * variations, coupons) any list operator, "is" and "contains" alike, "is not" and "does not contain" alike. The
	 * settings screen offers "is" and "is not" for roles and "contains" and "does not contain" for the rest.
	 *
	 * With no condition every operator is accepted (none is used). A condition this list does not know gets none.
	 *
	 * @since  4.0.1
	 * @param  string $condition The condition, such as order_total.
	 * @return string[]
	 */
	public static function get_operators_for_condition( $condition ) {
		if ( '' === $condition ) {
			return array_merge( self::AMOUNT_OPERATORS, self::LIST_OPERATORS );
		}
		if ( in_array( $condition, array( 'order_total', 'order_subtotal', 'shipping_amount', 'tax_amount' ), true ) ) {
			return self::AMOUNT_OPERATORS;
		}
		// "Is" and "contains" read alike, as do "is not" and "does not contain" (2.0.0 and the add-on's comparison);
		// 4.0.0 saved either spelling for any list condition, so both fit (4.0.1 and 4.0.2 skipped the other one).
		if ( in_array( $condition, array( 'customer_roles', 'product_in_cart', 'product_variations', 'product_categories', 'coupon_applied' ), true ) ) {
			return self::LIST_OPERATORS;
		}
		return array();
	}

	/**
	 * Whether a rule set's condition and operator can be used: the one place that decides it.
	 *
	 * Not usable while the operator needs choosing: a condition with no operator, or with an operator that does
	 * not fit it (an amount compared with "is not", a list of roles or coupons with "greater than"). Such a rule
	 * set is not used at checkout until the owner chooses an operator; nothing stored is guessed or rewritten.
	 * No condition, or a condition this list does not know (another plugin's), is left to the condition check.
	 *
	 * @since  4.0.1
	 * @param  mixed $condition The stored condition.
	 * @param  mixed $operator  The stored operator.
	 * @return bool
	 */
	public static function operator_needs_choosing( $condition, $operator ) {
		if ( ! is_string( $condition ) || '' === $condition ) {
			return false;
		}
		if ( ! is_string( $operator ) || '' === $operator ) {
			return true;
		}
		$fitting = self::get_operators_for_condition( $condition );
		return array() !== $fitting && ! in_array( $operator, $fitting, true );
	}

	/**
	 * Whether an operator fits a condition (see get_operators_for_condition()).
	 *
	 * @since  4.0.1
	 * @param  string $condition The condition.
	 * @param  mixed  $operator  The operator.
	 * @return bool
	 */
	public static function operator_fits_condition( $condition, $operator ) {
		return is_string( $operator ) && in_array( $operator, self::get_operators_for_condition( (string) $condition ), true );
	}

	/**
	 * The kinds of message a rule set can show.
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const MESSAGE_TYPES = array( 'information', 'success', 'warning', 'error' );

	/**
	 * Options of the free plugin that are not rule set settings.
	 *
	 * term_and_condition_checkout_hide was written by version 2.0.0 (and never
	 * cleared); 4.0.0 no longer reads it and removes it on uninstall.
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const FREE_GENERAL_SETTINGS = array(
		'hide_billing_fields_toggle',
		'hide_shipping_fields_toggle',
		'paid_add_on_notice_dismissed',
		'term_and_condition_checkout_hide',
	);

	/**
	 * Options of the paid add-on that are not rule set settings: its settings, the license and its check.
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const PAID_GENERAL_SETTINGS = array(
		'results_returned',
		'cron_log',
		'api_license_key',
		'api_password',
		'api_product_id',
		'api_purchase_emails',
		'api_get_response',
		'api_admin_notice_data',
		'api_pending_disable',
		'api_unanswered_checks',
		'license_events_moved',
		'zamartz_api_admin_notice_data',
		'network_admin_api_status',
	);

	/**
	 * A rule set setting's option name, such as woo_checkout_billing_company.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @param  string $setting      The setting, such as company or conditions.
	 * @return string
	 */
	public static function get_option_name( $section_type, $setting ) {
		return self::PREFIX . $section_type . '_' . $setting;
	}

	/**
	 * The option of a section's on/off switch, such as woo_checkout_hide_billing_fields_toggle.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return string
	 */
	public static function get_section_switch_option_name( $section_type ) {
		return self::PREFIX . 'hide_' . $section_type . '_fields_toggle';
	}

	/**
	 * Whether a section is switched on. Only the stored word "yes" counts, as in version 2.0.0.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return bool
	 */
	public static function is_section_on( $section_type ) {
		return 'yes' === get_option( self::get_section_switch_option_name( $section_type ) );
	}

	/**
	 * The rule set settings the free plugin saves: the 11 hide settings and the condition.
	 *
	 * @since  4.0.0
	 * @return string[]
	 */
	public static function get_free_settings() {
		return array_merge( array_keys( self::FIELD_KEYS ), self::CONDITION_SETTINGS );
	}

	/**
	 * The rule set settings of the paid add-on: the 11 "required" switches and the rest.
	 *
	 * @since  4.0.0
	 * @return string[]
	 */
	public static function get_paid_settings() {
		$settings = array();
		foreach ( array_keys( self::FIELD_KEYS ) as $field_name ) {
			$settings[] = $field_name . '_switch';
		}
		return array_merge( $settings, self::PAID_SETTINGS );
	}

	/**
	 * Every stored value of one section, by option name, the free plugin's and the add-on's.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return array Option name => stored value (false when nothing is stored).
	 */
	public static function load_section( $section_type ) {
		$form_data = array();
		foreach ( array_merge( self::get_free_settings(), self::get_paid_settings() ) as $setting ) {
			$option_name               = self::get_option_name( $section_type, $setting );
			$form_data[ $option_name ] = get_option( $option_name );
		}
		return $form_data;
	}

	/**
	 * One stored value of one rule set, or the default when it has none.
	 *
	 * @since  4.0.0
	 * @param  array  $form_data     What load_section() returned.
	 * @param  string $section_type  billing or shipping.
	 * @param  string $setting       The setting, such as company.
	 * @param  int    $ruleset_key   The rule set's number.
	 * @param  mixed  $default_value What to return when nothing is stored.
	 * @return mixed
	 */
	public static function get_ruleset_value( $form_data, $section_type, $setting, $ruleset_key, $default_value = '' ) {
		$option_name = self::get_option_name( $section_type, $setting );
		if ( isset( $form_data[ $option_name ] ) && is_array( $form_data[ $option_name ] ) && array_key_exists( $ruleset_key, $form_data[ $option_name ] ) ) {
			return $form_data[ $option_name ][ $ruleset_key ];
		}
		return $default_value;
	}

	/**
	 * The numbers of the stored rule sets of a section, in the order they were stored.
	 *
	 * The first-name setting is the list of rule sets, as in version 2.0.0.
	 *
	 * @since  4.0.0
	 * @param  string     $section_type billing or shipping.
	 * @param  array|null $form_data    What load_section() returned, or null to read it now.
	 * @return int[]
	 */
	public static function get_ruleset_keys( $section_type, $form_data = null ) {
		$stored = is_array( $form_data ) && array_key_exists( self::get_option_name( $section_type, 'first_name' ), $form_data )
			? $form_data[ self::get_option_name( $section_type, 'first_name' ) ]
			: get_option( self::get_option_name( $section_type, 'first_name' ) );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$ruleset_keys = array();
		foreach ( array_keys( $stored ) as $ruleset_key ) {
			if ( self::is_ruleset_key( $ruleset_key ) ) {
				$ruleset_keys[] = (int) $ruleset_key;
			}
		}
		return $ruleset_keys;
	}

	/**
	 * Whether a value can be a rule set's number: a whole number from 0.
	 *
	 * @since  4.0.0
	 * @param  mixed $ruleset_key The value.
	 * @return bool
	 */
	public static function is_ruleset_key( $ruleset_key ) {
		return is_int( $ruleset_key ) ? $ruleset_key >= 0 : ( is_string( $ruleset_key ) && ctype_digit( $ruleset_key ) );
	}

	/**
	 * What kind of value a setting holds, which decides how it is cleaned.
	 *
	 * @since  4.0.0
	 * @param  string $setting The setting, such as company or ruleset_message.
	 * @return string yes_no, yes_no_default, condition, operator, condition_value, priority, message_type or message.
	 */
	public static function get_value_kind( $setting ) {
		if ( isset( self::FIELD_KEYS[ $setting ] ) ) {
			return 'yes_no';
		}
		if ( '_switch' === substr( $setting, -7 ) ) {
			return 'yes_no_default';
		}
		switch ( $setting ) {
			case 'conditions':
				return 'condition';
			case 'operator':
				return 'operator';
			case 'condition_subfield':
				return 'condition_value';
			case 'rule_set_priority':
				return 'priority';
			case 'ruleset_type':
				return 'message_type';
			case 'ruleset_message':
				return 'message';
			default:
				return 'yes_no';
		}
	}

	/**
	 * One rule set's value, cleaned for saving.
	 *
	 * @since  4.0.0
	 * @param  string $setting The setting, such as company.
	 * @param  mixed  $value   The posted value.
	 * @return mixed
	 */
	public static function clean_ruleset_value( $setting, $value ) {
		switch ( self::get_value_kind( $setting ) ) {
			case 'yes_no':
				return 'yes' === $value ? 'yes' : 'no';
			case 'yes_no_default':
				return in_array( $value, array( 'yes', 'no' ), true ) ? $value : 'default';
			case 'condition':
				$value = is_string( $value ) ? sanitize_key( $value ) : '';
				return array_key_exists( $value, self::get_condition_names() ) ? $value : '';
			case 'operator':
				$value = is_string( $value ) ? sanitize_key( $value ) : '';
				return in_array( $value, array_merge( self::AMOUNT_OPERATORS, self::LIST_OPERATORS ), true ) ? $value : '';
			case 'condition_value':
				if ( is_array( $value ) ) {
					$clean_values = array();
					foreach ( $value as $item ) {
						if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
							$clean_values[] = sanitize_text_field( (string) $item );
						}
					}
					return $clean_values;
				}
				return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
			case 'priority':
				$value = is_scalar( $value ) ? trim( (string) $value ) : '';
				return ctype_digit( $value ) ? $value : '';
			case 'message_type':
				return in_array( $value, self::MESSAGE_TYPES, true ) ? $value : '';
			case 'message':
				return self::clean_message( $value );
		}
		return '';
	}

	/**
	 * Stand-ins for the characters of a message that are text, not markup, while kses reads it: a "&" that starts
	 * no entity, a "<" that starts no tag and a ">" that ends none. Private-use characters kses leaves alone.
	 *
	 * @since 4.0.3
	 * @var string[]
	 */
	const TEXT_CHARACTER_STAND_INS = array(
		'&' => "\u{E000}",
		'<' => "\u{E001}",
		'>' => "\u{E002}",
	);

	/**
	 * Stand-in for the "&" of a numeric entity ("&#38;", "&#x26;"), which kses would otherwise rewrite or escape.
	 *
	 * @since 4.0.3
	 * @var string
	 */
	const NUMERIC_ENTITY_STAND_IN = "\u{E003}";

	/**
	 * How many times a save cleans a message again when the cleaning itself joined text into a tag.
	 *
	 * @since 4.0.3
	 * @var int
	 */
	const MESSAGE_CLEANING_PASSES = 5;

	/**
	 * A rule set message as it is stored: what the owner typed, less only what kses takes out.
	 *
	 * The message is simple HTML a WooCommerce notice may hold (links, bold, line breaks). It is stored as the owner
	 * wrote it, so the settings screen (the shared admin prints it with esc_textarea()) shows it back: a typed "&",
	 * "<" or ">" stays one, in the text and in a link's address, and an entity the owner typed ("&amp;", "&#38;")
	 * stays as typed. What kses takes out (a script, a javascript: address, an on* attribute) is gone. Every output
	 * filters the stored message again (get_message_html()). Browsers post line breaks as CR LF; they are stored as
	 * LF. Since 4.0.3 (before, kses's HTML was stored, so the screen showed "&gt;" for a typed ">", and a "<" in the
	 * text took text with it).
	 *
	 * Taking a tag out can join the text around it into a new tag ("<scr<script>ipt>" becomes "<script>"), so the
	 * message is cleaned again until it stops changing. What is stored is always a value that saving again does not
	 * change and that holds no tag kses would remove. If it still changes after MESSAGE_CLEANING_PASSES passes, its
	 * text is stored without tags and without "<" or ">".
	 *
	 * @since  4.0.3
	 * @param  mixed $value The posted message.
	 * @return string
	 */
	public static function clean_message( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$message = trim( str_replace( "\r\n", "\n", $value ) );
		for ( $pass = 0; $pass < self::MESSAGE_CLEANING_PASSES; $pass++ ) {
			$cleaned = self::clean_message_once( $message );
			if ( $cleaned === $message ) {
				return $cleaned;
			}
			$message = $cleaned;
		}
		if ( self::clean_message_once( $message ) === $message ) {
			return $message;
		}
		return self::clean_message_once( str_replace( array( '<', '>' ), '', wp_strip_all_tags( $message ) ) );
	}

	/**
	 * One cleaning of a message: kses on the message with its text characters marked, then the text characters back
	 * as the owner typed them.
	 *
	 * @since  4.0.3
	 * @param  string $message The message.
	 * @return string
	 */
	private static function clean_message_once( $message ) {
		// Owner text never holds the stand-ins; anything that looks like one is dropped so it cannot turn into markup.
		$message = str_replace( self::get_stand_ins(), '', (string) $message );
		$cleaned = wp_kses_post( self::mark_text_characters( $message ) );
		$cleaned = str_replace( self::NUMERIC_ENTITY_STAND_IN, '&', $cleaned );
		return trim( str_replace( array_values( self::TEXT_CHARACTER_STAND_INS ), array_keys( self::TEXT_CHARACTER_STAND_INS ), $cleaned ) );
	}

	/**
	 * Every stand-in character.
	 *
	 * @since  4.0.3
	 * @return string[]
	 */
	private static function get_stand_ins() {
		return array_merge( array_values( self::TEXT_CHARACTER_STAND_INS ), array( self::NUMERIC_ENTITY_STAND_IN ) );
	}

	/**
	 * A message with its text characters replaced by stand-ins (TEXT_CHARACTER_STAND_INS), so kses neither reads them
	 * as markup nor rewrites them as entities.
	 *
	 * - "<" is text unless a letter, "/", "!" or "?" follows it and a ">" comes later (as HTML reads it).
	 * - ">" is text outside a tag.
	 * - "&" is text unless it starts an entity: a named one kses keeps ("&amp;", "&copy;"), or a numeric one of a
	 *   valid code point, decimal or hex, however written ("&#38;", "&#0038;", "&#x26;", "&#X26;"), which gets
	 *   NUMERIC_ENTITY_STAND_IN so kses neither pads nor escapes it.
	 *
	 * @since  4.0.3
	 * @param  string $message The message.
	 * @return string
	 */
	private static function mark_text_characters( $message ) {
		$stand_ins = self::TEXT_CHARACTER_STAND_INS;
		$message   = preg_replace_callback(
			'/<(?![A-Za-z\/!?][^<]*>)/',
			static function () use ( $stand_ins ) {
				return $stand_ins['<'];
			},
			(string) $message
		);
		// What is left between tags is text: its ">" and "&" are marked; a tag's own ("&" in a link's address) too.
		$parts = preg_split( '/(<[A-Za-z\/!?][^<>]*>)/', $message, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $index => $part ) {
			$is_tag = 1 === $index % 2;
			if ( ! $is_tag ) {
				$part = str_replace( '>', $stand_ins['>'], $part );
			}
			$parts[ $index ] = preg_replace_callback(
				'/&(#?[A-Za-z0-9]+;)?/',
				static function ( $found ) use ( $stand_ins ) {
					$entity = isset( $found[1] ) ? $found[1] : '';
					if ( '' !== $entity && null !== self::get_numeric_entity_code_point( $entity ) ) {
						return self::NUMERIC_ENTITY_STAND_IN . $entity;
					}
					$is_kept_entity = '' !== $entity && '#' !== $entity[0] && wp_kses_normalize_entities( $found[0] ) === $found[0];
					return $is_kept_entity ? $found[0] : $stand_ins['&'] . $entity;
				},
				$part
			);
		}
		return implode( '', $parts );
	}

	/**
	 * The code point of a numeric entity's part after "&" ("#38;", "#x26;", "#X26;"), when it is a valid one, or null.
	 *
	 * @since  4.0.3
	 * @param  string $entity The entity without its "&".
	 * @return int|null
	 */
	private static function get_numeric_entity_code_point( $entity ) {
		if ( ! preg_match( '/^#(?:([0-9]{1,8})|[xX]([0-9A-Fa-f]{1,6}));$/', $entity, $found ) ) {
			return null;
		}
		$code_point = isset( $found[2] ) && '' !== $found[2] ? hexdec( $found[2] ) : (int) $found[1];
		return function_exists( 'valid_unicode' ) && valid_unicode( $code_point ) ? (int) $code_point : null;
	}

	/**
	 * A rule set message as HTML for a notice: WordPress's post HTML only, with a "<" that starts no tag kept as text
	 * ("Orders < $50 or > $100 ship free" keeps its middle). Stored text characters are written as entities, and a
	 * numeric entity as a decimal one kses keeps ("&#038;" for a typed "&#X26;").
	 *
	 * @since  4.0.3
	 * @param  string $message The stored message.
	 * @return string
	 */
	public static function get_message_html( $message ) {
		$message = str_replace( self::get_stand_ins(), '', (string) $message );
		$cleaned = wp_kses_post( self::mark_text_characters( $message ) );
		$cleaned = preg_replace_callback(
			'/' . self::NUMERIC_ENTITY_STAND_IN . '(#[0-9A-Za-z]+;)/u',
			static function ( $found ) {
				$code_point = self::get_numeric_entity_code_point( $found[1] );
				return null === $code_point ? '&amp;' . $found[1] : wp_kses_normalize_entities( '&#' . $code_point . ';' );
			},
			$cleaned
		);
		return str_replace( array_values( self::TEXT_CHARACTER_STAND_INS ), array( '&amp;', '&lt;', '&gt;' ), $cleaned );
	}

	/**
	 * Every condition a rule set can store, by its stored name. Labels are for people.
	 *
	 * The free plugin checks the order total; the paid add-on checks the rest.
	 * The list is the same with or without the add-on, so the free plugin can
	 * name a stored condition it does not check.
	 *
	 * @since  4.0.0
	 * @return array
	 */
	public static function get_condition_names() {
		return array(
			''                   => __( 'No condition: always use this rule set', 'checkout-field-visibility-for-woocommerce' ),
			'order_total'        => __( 'Order total', 'checkout-field-visibility-for-woocommerce' ),
			'order_subtotal'     => __( 'Order subtotal', 'checkout-field-visibility-for-woocommerce' ),
			'shipping_amount'    => __( 'Shipping amount', 'checkout-field-visibility-for-woocommerce' ),
			'tax_amount'         => __( 'Tax amount', 'checkout-field-visibility-for-woocommerce' ),
			'customer_roles'     => __( 'Customer roles', 'checkout-field-visibility-for-woocommerce' ),
			'product_in_cart'    => __( 'Product in cart', 'checkout-field-visibility-for-woocommerce' ),
			'product_variations' => __( 'Product variations in cart', 'checkout-field-visibility-for-woocommerce' ),
			'product_categories' => __( 'Product categories in cart', 'checkout-field-visibility-for-woocommerce' ),
			'coupon_applied'     => __( 'Coupon is applied', 'checkout-field-visibility-for-woocommerce' ),
		);
	}

	/**
	 * Every option of the free plugin, by its full name: what its uninstall always removes.
	 *
	 * @since  4.0.0
	 * @return string[]
	 */
	public static function get_free_option_names() {
		$option_names = array();
		foreach ( self::SECTION_TYPES as $section_type ) {
			foreach ( self::get_free_settings() as $setting ) {
				$option_names[] = self::get_option_name( $section_type, $setting );
			}
		}
		foreach ( self::FREE_GENERAL_SETTINGS as $setting ) {
			$option_names[] = self::PREFIX . $setting;
		}
		return $option_names;
	}

	/**
	 * Every option of the paid add-on, by its full name, the license included.
	 *
	 * @since  4.0.0
	 * @return string[]
	 */
	public static function get_paid_option_names() {
		$option_names = array();
		foreach ( self::SECTION_TYPES as $section_type ) {
			foreach ( self::get_paid_settings() as $setting ) {
				$option_names[] = self::get_option_name( $section_type, $setting );
			}
		}
		foreach ( self::PAID_GENERAL_SETTINGS as $setting ) {
			$option_names[] = self::PREFIX . $setting;
		}
		return $option_names;
	}
}

