<?php
/**
 * The rule set form: the rows of one rule set, drawn inside the settings section.
 *
 * @link       https://zamartz.com
 * @since      4.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the form of a rule set: the fields to hide and the condition.
 *
 * Each rule set is one accordion of the section ("Rule set #1"), holding the
 * rule set's own form table, drawn with the shared admin's templates. Its
 * inputs are named as in version 2.0.0, such as
 * woo_checkout_billing_company[1], and saved by the section's save handler.
 *
 * The paid add-on adds to the form through these filters:
 *
 * - woo_checkout_vis_fields_admin_ruleset_keys ( array( first rule set ), $section_type, $stored_ruleset_keys )
 *       The rule sets shown. The free plugin shows the first one.
 * - woo_checkout_vis_fields_ruleset_rows ( $rows, $section_type, $ruleset_key, $form_data )
 *       The rows of one rule set, by row id (account_fields, address_fields,
 *       condition, operator, condition_value, or condition_notice).
 * - woo_checkout_vis_fields_ruleset_shows_required_switches ( false, $section_type, $ruleset_key )
 *       Whether each field shows its "Require" switch.
 * - woo_checkout_vis_fields_condition_choices ( array( '' => ..., 'order_total' => ... ) )
 *       The conditions that can be chosen.
 * - woo_checkout_vis_fields_condition_is_available ( false, $condition )
 *       Whether a stored condition can be shown and changed. When it cannot,
 *       the form says so and leaves the condition as it is stored.
 *
 * @since      4.0.0
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Woo_Checkout_Vis_Fields_Ruleset_Form {

	/*
	 * The shared admin's form table and accordion templates.
	 */
	use Zamartz_HTML_Template;

	/**
	 * Option name prefix.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const PREFIX = 'woo_checkout_';

	/**
	 * A section's name as people see it: "Billing" or "Shipping".
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return string
	 */
	public static function get_section_label( $section_type ) {
		return 'shipping' === $section_type ? __( 'Shipping', 'checkout-field-visibility-for-woocommerce' ) : __( 'Billing', 'checkout-field-visibility-for-woocommerce' );
	}

	/**
	 * The names people see for each field.
	 *
	 * @since  4.0.0
	 * @return array Stored field name => name.
	 */
	public static function get_field_labels() {
		return array(
			'first_name'     => __( 'First name', 'checkout-field-visibility-for-woocommerce' ),
			'last_name'      => __( 'Last name', 'checkout-field-visibility-for-woocommerce' ),
			'email_address'  => __( 'Email address', 'checkout-field-visibility-for-woocommerce' ),
			'phone_number'   => __( 'Phone number', 'checkout-field-visibility-for-woocommerce' ),
			'company'        => __( 'Company', 'checkout-field-visibility-for-woocommerce' ),
			'address_line_1' => __( 'Address line 1', 'checkout-field-visibility-for-woocommerce' ),
			'address_line_2' => __( 'Address line 2', 'checkout-field-visibility-for-woocommerce' ),
			'country'        => __( 'Country', 'checkout-field-visibility-for-woocommerce' ),
			'state'          => __( 'State or region', 'checkout-field-visibility-for-woocommerce' ),
			'city'           => __( 'City', 'checkout-field-visibility-for-woocommerce' ),
			'postal_code'    => __( 'Postal code', 'checkout-field-visibility-for-woocommerce' ),
		);
	}

	/**
	 * The conditions that can be chosen. The free plugin offers none and the order total.
	 *
	 * @since  4.0.0
	 * @return array Condition => label.
	 */
	public static function get_condition_choices() {
		$names   = Woo_Checkout_Vis_Fields_Ruleset_Options::get_condition_names();
		$choices = apply_filters(
			'woo_checkout_vis_fields_condition_choices',
			array(
				''            => $names[''],
				'order_total' => $names['order_total'],
			)
		);
		return is_array( $choices ) ? $choices : array();
	}

	/**
	 * Whether a stored condition can be shown and changed on this site.
	 *
	 * @since  4.0.0
	 * @param  string $condition The stored condition.
	 * @return bool
	 */
	public static function is_condition_available( $condition ) {
		if ( '' === $condition || 'order_total' === $condition ) {
			return true;
		}
		return true === apply_filters( 'woo_checkout_vis_fields_condition_is_available', false, $condition );
	}

	/**
	 * The operators of an amount condition, with their labels.
	 *
	 * @since  4.0.0
	 * @return array
	 */
	public static function get_amount_operator_choices() {
		return array(
			'less_than'          => __( 'Less than', 'checkout-field-visibility-for-woocommerce' ),
			'greater_than'       => __( 'Greater than', 'checkout-field-visibility-for-woocommerce' ),
			'less_than_equal'    => __( 'Less than or equal to', 'checkout-field-visibility-for-woocommerce' ),
			'greater_than_equal' => __( 'Greater than or equal to', 'checkout-field-visibility-for-woocommerce' ),
			'equal'              => __( 'Equal to', 'checkout-field-visibility-for-woocommerce' ),
		);
	}

	/**
	 * An operator's name, for people. A name this plugin does not know is shown as stored.
	 *
	 * @since  4.0.1
	 * @param  string $operator The stored operator.
	 * @return string
	 */
	public static function get_operator_label( $operator ) {
		$labels = self::get_amount_operator_choices() + array(
			'is'          => __( 'Is', 'checkout-field-visibility-for-woocommerce' ),
			'is_not'      => __( 'Is not', 'checkout-field-visibility-for-woocommerce' ),
			'contains'    => __( 'Contains', 'checkout-field-visibility-for-woocommerce' ),
			'not_contain' => __( 'Does not contain', 'checkout-field-visibility-for-woocommerce' ),
		);
		return isset( $labels[ $operator ] ) ? $labels[ $operator ] : (string) $operator;
	}

	/**
	 * An operator select's choices with the stored operator in them, so the select shows what is stored.
	 *
	 * A select shows its first choice when the stored value is not among them, and a save would then store that
	 * choice. So a stored operator that is not a choice (none, one that belongs to another condition, or the other
	 * spelling of a list operator) is put first and chosen: "Choose an operator" for none, its name marked as not
	 * fitting, or its plain name when it fits. Saving it unchanged
	 * keeps it. get_operator_note() says what that means.
	 *
	 * @since  4.0.1
	 * @param  array  $choices         Operator => name, for the condition.
	 * @param  mixed  $stored_operator The stored operator.
	 * @param  string $condition       The stored condition.
	 * @return array
	 */
	public static function get_operator_choices_with_stored( $choices, $stored_operator, $condition ) {
		if ( ! is_string( $stored_operator ) || array_key_exists( $stored_operator, $choices ) ) {
			return $choices;
		}
		if ( '' === $stored_operator ) {
			return array( '' => __( 'Choose an operator', 'checkout-field-visibility-for-woocommerce' ) ) + $choices;
		}
		$label = self::get_operator_label( $stored_operator );
		// The other spelling of a list operator ("contains" for roles, "is" for coupons) fits: shown as itself.
		if ( '' !== (string) $condition && ! Woo_Checkout_Vis_Fields_Ruleset_Options::operator_fits_condition( $condition, $stored_operator ) ) {
			/* translators: %s: an operator's name, such as "Is not". */
			$label = sprintf( __( '%s (does not fit)', 'checkout-field-visibility-for-woocommerce' ), $label );
		}
		return array( $stored_operator => $label ) + $choices;
	}

	/**
	 * What the saved operator means, in plain words, when it needs choosing
	 * (Woo_Checkout_Vis_Fields_Ruleset_Options::operator_needs_choosing()); '' otherwise.
	 *
	 * @since  4.0.1
	 * @param  string $condition       The stored condition.
	 * @param  mixed  $stored_operator The stored operator.
	 * @return string Plain text.
	 */
	public static function get_operator_note( $condition, $stored_operator ) {
		if ( ! Woo_Checkout_Vis_Fields_Ruleset_Options::operator_needs_choosing( $condition, $stored_operator ) ) {
			return '';
		}
		$condition_names = Woo_Checkout_Vis_Fields_Ruleset_Options::get_condition_names();
		$condition_name  = isset( $condition_names[ $condition ] ) ? $condition_names[ $condition ] : (string) $condition;
		if ( ! is_string( $stored_operator ) || '' === $stored_operator ) {
			/* translators: %s: the condition's name, such as "Customer roles". */
			return sprintf( __( 'No operator is saved for the condition "%s". This rule set is not used at checkout until you choose an operator.', 'checkout-field-visibility-for-woocommerce' ), $condition_name );
		}
		/* translators: 1: an operator's name, such as "Greater than", 2: the condition's name, such as "Customer roles". */
		return sprintf( __( 'The saved operator "%1$s" does not fit the condition "%2$s". This rule set is not used at checkout until you choose an operator.', 'checkout-field-visibility-for-woocommerce' ), self::get_operator_label( $stored_operator ), $condition_name );
	}

	/**
	 * get_operator_note() as a paragraph for under the operator select, or ''.
	 *
	 * @since  4.0.1
	 * @param  string $condition       The stored condition.
	 * @param  mixed  $stored_operator The stored operator.
	 * @return string HTML.
	 */
	public static function get_operator_note_html( $condition, $stored_operator ) {
		$note = self::get_operator_note( $condition, $stored_operator );
		return '' === $note ? '' : '<p class="description zamartz-field-note woo-checkout-operator-note">' . esc_html( $note ) . '</p>';
	}

	/**
	 * The checkbox choices of a row of fields to hide.
	 *
	 * @since  4.0.0
	 * @param  string   $section_type billing or shipping.
	 * @param  string[] $field_names  Stored field names.
	 * @return array
	 */
	private static function get_hide_choices( $section_type, $field_names ) {
		$labels        = self::get_field_labels();
		$section_label = self::get_section_label( $section_type );
		$choices       = array();
		foreach ( $field_names as $field_name ) {
			/* translators: 1: Billing or Shipping, 2: a field's name, such as "Company". */
			$label                       = sprintf( __( '%1$s: %2$s', 'checkout-field-visibility-for-woocommerce' ), $section_label, $labels[ $field_name ] );
			$choices[ '_' . $field_name ] = array(
				'label'              => $label,
				/* translators: %s: a field's name, such as "Billing: Company". */
				'desc'               => sprintf( __( 'Check that %s is not needed for delivery before hiding it.', 'checkout-field-visibility-for-woocommerce' ), $label ),
				/* translators: %s: a field's name, such as "Billing: Company". */
				'tooltip_desc'       => sprintf( __( 'Hides %s at checkout when this rule set is used.', 'checkout-field-visibility-for-woocommerce' ), $label ),
				'is_tristate_active' => true,
			);
		}
		return $choices;
	}

	/**
	 * A row holding a select with an accessible name (the shared template's select has none).
	 *
	 * The row draws no control of its own; the select is its content. Its
	 * help text keeps the template's id, which the select points at.
	 *
	 * @since  4.0.0
	 * @param  string $title       The label, also the select's accessible name.
	 * @param  string $help        The help text.
	 * @param  string $option_name The option name; the input is named option_name[rule set].
	 * @param  int    $ruleset_key The rule set's number.
	 * @param  array  $choices     Value => label, or value => array( 'label' => ..., 'disabled' => true ).
	 * @param  mixed  $selected    The stored value (a list for a multiple choice).
	 * @param  array  $arguments   class, section_class, is_multi, is_select2 (every listed choice chosen), data_params, disabled, note_html.
	 * @return array
	 */
	public static function get_select_row( $title, $help, $option_name, $ruleset_key, $choices, $selected, $arguments = array() ) {
		$arguments = array_merge(
			array(
				'class'         => '',
				'section_class' => '',
				'is_multi'      => false,
				'is_select2'    => false,
				'data_params'   => array(),
				'disabled'      => false,
				'note_html'     => '',
			),
			$arguments
		);
		$field_id    = $option_name . '_' . $ruleset_key;
		$described   = array( $field_id . '_tooltip' );
		$note_html   = (string) $arguments['note_html'];
		if ( '' !== $note_html ) {
			$described[] = $field_id . '_note';
			$note_html   = '<div id="' . esc_attr( $field_id . '_note' ) . '">' . $note_html . '</div>';
		}
		$data_attributes = '';
		foreach ( (array) $arguments['data_params'] as $attribute_name => $attribute_value ) {
			$attribute_name = preg_replace( '/[^a-z0-9_-]/i', '', (string) $attribute_name );
			if ( '' !== $attribute_name && is_scalar( $attribute_value ) ) {
				$data_attributes .= ' data-' . $attribute_name . '="' . esc_attr( (string) $attribute_value ) . '"';
			}
		}
		$html = '<select name="' . esc_attr( $option_name . '[' . $ruleset_key . ']' . ( $arguments['is_multi'] ? '[]' : '' ) ) . '" id="' . esc_attr( $field_id ) . '" aria-label="' . esc_attr( wp_strip_all_tags( $title ) ) . '" aria-describedby="' . esc_attr( implode( ' ', $described ) ) . '" class="' . esc_attr( $arguments['class'] ) . '"' . ( $arguments['is_multi'] ? ' multiple="multiple"' : '' ) . $data_attributes . ( $arguments['disabled'] ? ' disabled' : '' ) . '>';
		foreach ( (array) $choices as $choice => $label ) {
			$is_disabled_choice = is_array( $label ) && ! empty( $label['disabled'] );
			$label              = is_array( $label ) ? ( isset( $label['label'] ) ? $label['label'] : '' ) : $label;
			if ( $arguments['is_select2'] ) {
				$is_selected = true;
			} elseif ( is_array( $selected ) ) {
				$is_selected = in_array( (string) $choice, array_map( 'strval', $selected ), true );
			} else {
				$is_selected = (string) $selected === (string) $choice;
			}
			$html .= '<option value="' . esc_attr( (string) $choice ) . '"' . ( $is_selected ? ' selected' : '' ) . ( $is_disabled_choice ? ' disabled' : '' ) . '>' . esc_html( (string) $label ) . '</option>';
		}
		$html .= '</select>' . $note_html;

		return array(
			'title'              => $title,
			'tooltip_desc'       => $help,
			'type'               => '',
			'key'                => $ruleset_key,
			'option_settings'    => array( 'name' => $option_name ),
			'section_class'      => trim( $arguments['section_class'] . ( $arguments['disabled'] ? ' zamartz-field-row-disabled zamartz-field-row-locked' : '' ) ),
			'additional_content' => $html,
		);
	}

	/**
	 * The rows of one rule set, by row id.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @param  int    $ruleset_key  The rule set's number.
	 * @param  array  $form_data    The section's stored values.
	 * @return array
	 */
	public function get_rows( $section_type, $ruleset_key, $form_data ) {
		$rows = array(
			'account_fields' => array(
				'title'         => 'shipping' === $section_type ? __( 'Hide shipping account fields', 'checkout-field-visibility-for-woocommerce' ) : __( 'Hide billing account fields', 'checkout-field-visibility-for-woocommerce' ),
				'type'          => 'checkbox',
				'field_options' => self::get_hide_choices( $section_type, Woo_Checkout_Vis_Fields_Ruleset_Options::ACCOUNT_FIELDS ),
			),
			'address_fields' => array(
				'title'         => 'shipping' === $section_type ? __( 'Hide shipping address fields', 'checkout-field-visibility-for-woocommerce' ) : __( 'Hide billing address fields', 'checkout-field-visibility-for-woocommerce' ),
				'type'          => 'checkbox',
				'field_options' => self::get_hide_choices( $section_type, Woo_Checkout_Vis_Fields_Ruleset_Options::ADDRESS_FIELDS ),
			),
		);

		$condition = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_value( $form_data, $section_type, 'conditions', $ruleset_key, '' );
		$condition = is_string( $condition ) ? $condition : '';

		if ( ! self::is_condition_available( $condition ) ) {
			$names          = Woo_Checkout_Vis_Fields_Ruleset_Options::get_condition_names();
			$condition_name = isset( $names[ $condition ] ) ? $names[ $condition ] : $condition;
			$kept_note      = esc_html(
				sprintf(
					/* translators: %s: the condition's name, such as "Coupon is applied". */
					__( 'This rule set uses the condition "%s", which this plugin does not check. It is kept as saved and is not used at checkout.', 'checkout-field-visibility-for-woocommerce' ),
					$condition_name
				)
			);
			/**
			 * The note of a rule set whose stored condition this site cannot change (simple HTML).
			 *
			 * The free plugin's note names no add-on, license or link. The paid
			 * add-on, installed without an active license, gives its own note
			 * with "Activate your license to use this." and the link.
			 *
			 * @since 4.0.1
			 * @param string $kept_note      The note, as HTML.
			 * @param string $condition      The stored condition.
			 * @param string $condition_name Its name.
			 */
			$kept_note                = apply_filters( 'woo_checkout_vis_fields_kept_condition_note', $kept_note, $condition, $condition_name );
			$rows['condition_notice'] = array(
				'title'              => __( 'Condition', 'checkout-field-visibility-for-woocommerce' ),
				'type'               => '',
				'section_class'      => 'zamartz-bordered',
				'additional_content' => '<p class="description woo-checkout-condition-kept">' . wp_kses_post( (string) $kept_note ) . '</p>',
			);
		} else {
			$operator               = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_value( $form_data, $section_type, 'operator', $ruleset_key, '' );
			$condition_value        = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_value( $form_data, $section_type, 'condition_subfield', $ruleset_key, '' );
			$rows['condition']       = self::get_select_row(
				__( 'Condition', 'checkout-field-visibility-for-woocommerce' ),
				__( 'What is checked at checkout to decide whether this rule set is used. With no condition, it is always used.', 'checkout-field-visibility-for-woocommerce' ),
				self::PREFIX . $section_type . '_conditions',
				$ruleset_key,
				self::get_condition_choices(),
				$condition,
				array(
					'class'         => 'woo-checkout-form-conditions',
					'section_class' => 'zamartz-bordered woo-checkout-form-condition',
				)
			);
			$rows['operator']        = self::get_select_row(
				__( 'Operator', 'checkout-field-visibility-for-woocommerce' ),
				__( 'How the order total is compared with the amount.', 'checkout-field-visibility-for-woocommerce' ),
				self::PREFIX . $section_type . '_operator',
				$ruleset_key,
				self::get_operator_choices_with_stored( self::get_amount_operator_choices(), $operator, is_string( $condition ) ? $condition : '' ),
				is_string( $operator ) ? $operator : '',
				array(
					'section_class' => 'woo-checkout-form-operator',
					'note_html'     => self::get_operator_note_html( is_string( $condition ) ? $condition : '', $operator ),
				)
			);
			$rows['condition_value'] = array(
				'title'           => __( 'Amount', 'checkout-field-visibility-for-woocommerce' ),
				'tooltip_desc'    => __( 'The order total to compare with, such as 50 or 19.99. With "Order total" chosen and no amount, this rule set is not used.', 'checkout-field-visibility-for-woocommerce' ),
				'type'            => 'input_text',
				'key'             => $ruleset_key,
				'option_settings' => array(
					'name'  => self::PREFIX . $section_type . '_condition_subfield',
					'class' => 'woo-checkout-condition-amount',
				),
				'input_value'     => is_scalar( $condition_value ) ? (string) $condition_value : '',
				'section_class'   => 'woo-checkout-condition-subfield',
			);
		}

		$rows = apply_filters( 'woo_checkout_vis_fields_ruleset_rows', $rows, $section_type, $ruleset_key, $form_data );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One rule set's form table, as HTML.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @param  int    $ruleset_key  The rule set's number.
	 * @param  array  $form_data    The section's stored values.
	 * @return string
	 */
	public function get_table_html( $section_type, $ruleset_key, $form_data ) {
		$table_params = array(
			'form_data'          => $form_data,
			'section_type'       => $section_type,
			'input_prefix'       => self::PREFIX,
			'key'                => $ruleset_key,
			'is_tristate_button' => true === apply_filters( 'woo_checkout_vis_fields_ruleset_shows_required_switches', false, $section_type, $ruleset_key ),
		);
		ob_start();
		echo '<div class="woo-checkout-ruleset" data-section_type="' . esc_attr( $section_type ) . '" data-ruleset_key="' . esc_attr( (string) $ruleset_key ) . '">';
		$this->generate_form_table_html( $this->get_rows( $section_type, $ruleset_key, $form_data ), $table_params );
		echo '</div>';
		return (string) ob_get_clean();
	}

	/**
	 * A rule set's title: "Rule set #2", numbered as shown.
	 *
	 * @since  4.0.0
	 * @param  int $number The rule set's place in the list, from 1.
	 * @return string
	 */
	public static function get_ruleset_title( $number ) {
		return sprintf(
			/* translators: %s: the rule set's number. */
			esc_html__( 'Rule set #%s', 'checkout-field-visibility-for-woocommerce' ),
			'<span class="zamartz-loop-number">' . (int) $number . '</span>'
		);
	}

	/**
	 * One rule set as an accordion of the settings section: its title and one row holding its form table.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @param  int    $ruleset_key  The rule set's number.
	 * @param  int    $number       Its place in the list, from 1.
	 * @param  array  $form_data    The section's stored values.
	 * @return array
	 */
	public function get_accordion( $section_type, $ruleset_key, $number, $form_data ) {
		return array(
			'title'  => self::get_ruleset_title( $number ),
			'fields' => array(
				array(
					// A row with no option of its own: the rule set's inputs are in its content.
					'type'               => 'button_row',
					'option_settings'    => array( 'class' => 'woo-checkout-ruleset-row' ),
					'additional_content' => $this->get_table_html( $section_type, $ruleset_key, $form_data ),
				),
			),
		);
	}

	/**
	 * The rule set accordions of a section, by accordion id (ruleset_<number>).
	 *
	 * With nothing stored yet, an empty rule set number 1 is shown.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return array
	 */
	public function get_accordions( $section_type ) {
		$form_data   = Woo_Checkout_Vis_Fields_Ruleset_Options::load_section( $section_type );
		$stored_keys = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_keys( $section_type, $form_data );
		$shown_keys  = apply_filters( 'woo_checkout_vis_fields_admin_ruleset_keys', array( empty( $stored_keys ) ? 1 : $stored_keys[0] ), $section_type, $stored_keys );

		$accordions = array();
		$number     = 1;
		foreach ( (array) $shown_keys as $ruleset_key ) {
			if ( ! Woo_Checkout_Vis_Fields_Ruleset_Options::is_ruleset_key( $ruleset_key ) ) {
				continue;
			}
			$accordions[ 'ruleset_' . (int) $ruleset_key ] = $this->get_accordion( $section_type, (int) $ruleset_key, $number, $form_data );
			++$number;
		}
		return $accordions;
	}

	/**
	 * One rule set's accordion as HTML, as the settings section draws it (for a rule set added on the page).
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @param  int    $ruleset_key  The rule set's number.
	 * @param  int    $number       Its place in the list, from 1.
	 * @return string
	 */
	public function get_accordion_html( $section_type, $ruleset_key, $number ) {
		$accordion = $this->get_accordion( $section_type, $ruleset_key, $number, Woo_Checkout_Vis_Fields_Ruleset_Options::load_section( $section_type ) );
		ob_start();
		$this->generate_accordion_html(
			array(
				'type'              => 'form_table',
				'is_delete'         => false,
				'accordion_class'   => 'zamartz-section-accordion zamartz-section-accordion-ruleset_' . (int) $ruleset_key,
				'accordion_loop'    => 1,
				'form_section_data' => array( 'accordion' => 'ruleset_' . (int) $ruleset_key ),
				'title'             => $accordion['title'],
			),
			$accordion['fields'],
			array(
				'form_data'    => array(),
				'section_type' => '',
			)
		);
		return (string) ob_get_clean();
	}
}
