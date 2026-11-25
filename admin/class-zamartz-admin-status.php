<?php
/**
 * The plugin's table on ZAMARTZ > Status.
 *
 * @link       https://zamartz.com
 * @since      1.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds this plugin's table to ZAMARTZ > Status: the version, the section
 * switches and how many rule sets each section has stored.
 *
 * The paid add-on adds its own rows (add-on version, license, last and next
 * check) to the same table through zamartz_plugin_status_rows_woo_checkout_table.
 * No license key, email or password is ever shown.
 *
 * @since      1.0.0
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Woo_Checkout_Admin_Status {

	/**
	 * This plugin's key in the zamartz_plugin_status list. The add-on's rows filter is named after it.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const STATUS_TABLE_KEY = 'woo_checkout_table';

	/**
	 * The plugin's name as people see it.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	private $plugin_display_name;

	/**
	 * The plugin version.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	private $version;

	/**
	 * Register the table.
	 *
	 * @since 1.0.0
	 * @param Wp_Woo_Checkout_Vis_Fields $core_instance The core plugin object.
	 */
	public function __construct( $core_instance ) {
		$this->plugin_display_name = $core_instance->plugin_display_name;
		$this->version             = $core_instance->version;

		add_filter( 'zamartz_plugin_status', array( $this, 'get_status_settings' ) );
	}

	/**
	 * One row of the table, escaped.
	 *
	 * @since  4.0.0
	 * @param  string $label The row's label.
	 * @param  string $value The row's value.
	 * @return array
	 */
	public static function get_status_row( $label, $value ) {
		return array(
			'column_data' => array( esc_html( $label ), esc_html( (string) $value ) ),
			'tabindex'    => 0,
		);
	}

	/**
	 * Add this plugin's table.
	 *
	 * @since  1.0.0
	 * @param  array $status_settings_array The tables other plugins added.
	 * @return array
	 */
	public function get_status_settings( $status_settings_array ) {
		$status_settings_array = is_array( $status_settings_array ) ? $status_settings_array : array();
		$on                    = __( 'On', 'checkout-field-visibility-for-woocommerce' );
		$off                   = __( 'Off', 'checkout-field-visibility-for-woocommerce' );

		$status_settings_array[ self::STATUS_TABLE_KEY ] = array(
			'table_params'        => array(
				'class' => 'zamartz-simple-table widefat',
			),
			'table_section_array' => array(
				'row_head' => array(
					'title'   => esc_html(
						/* translators: %s: the plugin's name. */
						sprintf( __( '%s Status', 'checkout-field-visibility-for-woocommerce' ), $this->plugin_display_name )
					),
					'colspan' => 2,
				),
				'row_data' => array(
					self::get_status_row( __( 'Plugin Version', 'checkout-field-visibility-for-woocommerce' ), $this->version ),
					self::get_status_row( __( 'Hide Billing Fields', 'checkout-field-visibility-for-woocommerce' ), Woo_Checkout_Vis_Fields_Ruleset_Options::is_section_on( 'billing' ) ? $on : $off ),
					self::get_status_row( __( 'Hide Shipping Fields', 'checkout-field-visibility-for-woocommerce' ), Woo_Checkout_Vis_Fields_Ruleset_Options::is_section_on( 'shipping' ) ? $on : $off ),
					self::get_status_row( __( 'Billing rule sets saved', 'checkout-field-visibility-for-woocommerce' ), (string) count( Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_keys( 'billing' ) ) ),
					self::get_status_row( __( 'Shipping rule sets saved', 'checkout-field-visibility-for-woocommerce' ), (string) count( Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_keys( 'shipping' ) ) ),
				),
			),
		);

		$waiting_labels = array(
			'billing'  => __( 'Billing rule sets not used until an operator is chosen', 'checkout-field-visibility-for-woocommerce' ),
			'shipping' => __( 'Shipping rule sets not used until an operator is chosen', 'checkout-field-visibility-for-woocommerce' ),
		);
		foreach ( $waiting_labels as $section_type => $label ) {
			$waiting = self::count_rulesets_needing_an_operator( $section_type );
			if ( $waiting > 0 ) {
				$status_settings_array[ self::STATUS_TABLE_KEY ]['table_section_array']['row_data'][] = self::get_status_row( $label, (string) $waiting );
			}
		}
		return $status_settings_array;
	}

	/**
	 * How many of a section's rule sets checkout would check but does not use, because their operator needs
	 * choosing (Woo_Checkout_Vis_Fields_Ruleset_Options::operator_needs_choosing()). Only rule sets whose condition
	 * this site checks count; a kept condition it does not check is not used for that reason instead.
	 *
	 * @since  4.0.1
	 * @param  string $section_type billing or shipping.
	 * @return int
	 */
	public static function count_rulesets_needing_an_operator( $section_type ) {
		$form_data    = Woo_Checkout_Vis_Fields_Ruleset_Options::load_section( $section_type );
		$ruleset_keys = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_keys( $section_type, $form_data );
		if ( empty( $ruleset_keys ) ) {
			return 0;
		}
		// The same rule sets checkout checks (the free plugin: the first only).
		$checked = apply_filters( 'woo_checkout_vis_fields_rulesets_to_check', array( $ruleset_keys[0] ), $section_type, $form_data, $ruleset_keys );
		$count   = 0;
		foreach ( array_unique( array_map( 'intval', (array) $checked ) ) as $ruleset_key ) {
			if ( ! in_array( $ruleset_key, $ruleset_keys, true ) ) {
				continue;
			}
			$condition = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_value( $form_data, $section_type, 'conditions', $ruleset_key, '' );
			$operator  = Woo_Checkout_Vis_Fields_Ruleset_Options::get_ruleset_value( $form_data, $section_type, 'operator', $ruleset_key, '' );
			if ( is_string( $condition ) && Woo_Checkout_Vis_Fields_Ruleset_Form::is_condition_available( $condition ) && Woo_Checkout_Vis_Fields_Ruleset_Options::operator_needs_choosing( $condition, $operator ) ) {
				++$count;
			}
		}
		return $count;
	}
}
