<?php
/**
 * The plugin's settings: the billing and shipping rule sets, on WooCommerce's settings and on ZAMARTZ > Settings > Plugins.
 *
 * @link       https://zamartz.com
 * @since      1.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Two settings sections, billing and shipping, each defined once.
 *
 * Each section is a Zamartz_Settings_Section (shared admin 2.4.0 and later):
 * one definition, drawn on its WooCommerce settings screen (WooCommerce >
 * Settings > Billing, and WooCommerce > Settings > Shipping > Shipping Field
 * Visibility, where it has always been) and on ZAMARTZ > Settings > Plugins,
 * with one save handler (zamartz_save_section_<section>).
 *
 * Administrators and WooCommerce Shop Managers (manage_woocommerce) may see
 * and save the sections. The ZAMARTZ General tab stays administrators only.
 *
 * The section holds the section's switch ("Hide billing fields") and the
 * rule sets (Woo_Checkout_Vis_Fields_Ruleset_Form). The rule set inputs are
 * the plugin's own markup; their option names are added to the save through
 * the shared admin's filter zamartz_admin_section_savable_fields_<section>,
 * each with this class's cleaning (sanitize_ruleset_option()).
 *
 * The free plugin shows and saves the first rule set of each section. A save
 * changes only the rule sets it posts: other rule sets, and settings the free
 * plugin does not show (a paid add-on's), are kept as they are. With the paid
 * add-on active, every rule set is shown and posted, and a save replaces the
 * stored rule sets, so a removed rule set is removed.
 *
 * When an older shared admin wins (no WP_ZAMARTZ_ADMIN_SUPPORTS_SECTION_HOOKS),
 * the same accordions are drawn on the WooCommerce screens only, with this
 * class's own save handler (woo_checkout_vis_field_form_data_ajax) and the
 * same checks and cleaning.
 *
 * @since      1.0.0
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Woo_Checkout_Visibility_Settings {

	/*
	 * The deactivation pop-up and its handler, and the screen markup.
	 */
	use Zamartz_General, Zamartz_HTML_Template;

	/**
	 * The settings sections' slugs, in the address of ZAMARTZ > Settings > Plugins.
	 *
	 * @since 4.0.0
	 * @var array Section type => slug.
	 */
	const SECTIONS = array(
		'billing'  => 'checkout_field_visibility_billing',
		'shipping' => 'checkout_field_visibility_shipping',
	);

	/**
	 * The capability that may see and save the sections: WooCommerce Shop Managers and administrators.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const SAVE_CAPABILITY = 'manage_woocommerce';

	/**
	 * The save handler used when an older shared admin is loaded. Kept from version 2.0.0.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const FALLBACK_SAVE_ACTION = 'woo_checkout_vis_field_form_data_ajax';

	/**
	 * The WooCommerce settings tab of the billing section.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const BILLING_TAB = 'billing_field_visibility';

	/**
	 * The section of WooCommerce > Settings > Shipping that holds the shipping section.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const SHIPPING_SECTION = 'shipping_field_visibility';

	/**
	 * The sections, once defined. Empty when an older shared admin is loaded.
	 *
	 * @since 4.0.0
	 * @var Zamartz_Settings_Section[] Section type => section.
	 */
	private $settings_sections = array();

	/**
	 * The rule set form.
	 *
	 * @since 4.0.0
	 * @var Woo_Checkout_Vis_Fields_Ruleset_Form
	 */
	private $ruleset_form;

	/**
	 * Register the sections, the WooCommerce screens, the dashboard entry and the deactivation pop-up.
	 *
	 * @since 1.0.0
	 * @param Wp_Woo_Checkout_Vis_Fields $core_instance The core plugin object.
	 */
	public function __construct( $core_instance ) {
		$this->set_plugin_data( $core_instance );
		$this->ruleset_form = new Woo_Checkout_Vis_Fields_Ruleset_Form();

		// The section's words are translated, so it is defined once WordPress has loaded translations.
		if ( did_action( 'init' ) ) {
			$this->register_settings_sections();
		} else {
			add_action( 'init', array( $this, 'register_settings_sections' ), 1 );
		}

		add_filter( 'woocommerce_settings_tabs_array', array( $this, 'add_billing_field_visibility_tab' ), 50 );
		add_action( 'woocommerce_settings_tabs_' . self::BILLING_TAB, array( $this, 'render_billing_tab' ) );
		add_filter( 'woocommerce_get_sections_shipping', array( $this, 'add_shipping_field_visibility_tab' ) );
		add_filter( 'woocommerce_get_settings_shipping', array( $this, 'woo_checkout_field_visibility_get_settings' ), 10, 2 );
		add_action( 'woocommerce_settings_shipping', array( $this, 'render_shipping_tab' ), 20 );

		add_filter( 'zamartz_dashboard_accordion_information', array( $this, 'get_dashboard_information' ) );
		add_filter( 'zamartz_dashboard_plugin_settings', array( $this, 'get_dashboard_settings' ) );

		add_action( 'admin_footer', array( $this, 'get_deactivation_plugin_modal' ) );
		add_action( 'wp_ajax_' . $this->plugin_input_prefix . 'deactitvate_plugin', array( $this, 'zamartz_deactitvate_plugin' ) );
	}

	/**
	 * Define both sections once and register them with their save handler, or the fallback with an older shared admin.
	 *
	 * @since 4.0.0
	 */
	public function register_settings_sections() {
		if ( ! empty( $this->settings_sections ) ) {
			return;
		}
		if ( ! self::has_section_hooks() ) {
			if ( ! has_action( 'wp_ajax_' . self::FALLBACK_SAVE_ACTION, array( $this, 'save_fallback_ajax' ) ) ) {
				add_action( 'wp_ajax_' . self::FALLBACK_SAVE_ACTION, array( $this, 'save_fallback_ajax' ) );
			}
			return;
		}

		foreach ( self::SECTIONS as $section_type => $section_slug ) {
			$section_label = Woo_Checkout_Vis_Fields_Ruleset_Form::get_section_label( $section_type );
			$section       = new Zamartz_Settings_Section(
				array(
					'section'       => $section_slug,
					'option_prefix' => $this->plugin_input_prefix,
					/* translators: %s: Billing or Shipping. */
					'title'         => sprintf( __( 'Checkout Field Visibility: %s', 'checkout-field-visibility-for-woocommerce' ), $section_label ),
					'description'   => array( $this, 'billing' === $section_type ? 'get_billing_description' : 'get_shipping_description' ),
					'rail_title'    => __( 'Checkout Field Visibility', 'checkout-field-visibility-for-woocommerce' ),
					'rail_rows'     => array( __( 'Version', 'checkout-field-visibility-for-woocommerce' ) => $this->version ),
					'rail_top'      => 88,
					'accordions'    => array( $this, 'billing' === $section_type ? 'get_billing_accordions' : 'get_shipping_accordions' ),
					'capability'    => self::SAVE_CAPABILITY,
				)
			);
			$section->register();
			$this->settings_sections[ $section_type ] = $section;
			add_filter( "zamartz_admin_section_savable_fields_{$section_slug}", array( $this, 'billing' === $section_type ? 'add_billing_ruleset_option_names' : 'add_shipping_ruleset_option_names' ) );
		}

		// A 2.4.0 copy has no per-section capability: lower the shared check for these saves only, as Disqus 4.0.0 does.
		if ( ! defined( 'WP_ZAMARTZ_ADMIN_SUPPORTS_FIELD_STATES' ) ) {
			add_filter( 'zamartz_admin_capability', array( $this, 'allow_shop_managers_to_save_sections' ) );
		}
	}

	/**
	 * Whether the shared admin in use has Zamartz_Settings_Section and its hooks (2.4.0 and later).
	 *
	 * @since  4.0.0
	 * @return bool
	 */
	public static function has_section_hooks() {
		return defined( 'WP_ZAMARTZ_ADMIN_SUPPORTS_SECTION_HOOKS' ) && class_exists( 'Zamartz_Settings_Section' );
	}

	/**
	 * A section's description, naming the OTHER screen it is on: the ZAMARTZ screen from WooCommerce's, WooCommerce's from the ZAMARTZ one, and both elsewhere.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @param  string $context      Where it is drawn, as the shared section says (2.4.2): 'zamartz', 'woocommerce' or 'other'.
	 * @return string
	 */
	public static function get_section_description( $section_type, $context = 'zamartz' ) {
		$intro = 'shipping' === $section_type
			? __( 'Choose which shipping fields to hide at checkout. A hidden field is hidden even when WooCommerce would require it.', 'checkout-field-visibility-for-woocommerce' )
			: __( 'Choose which billing fields to hide at checkout. A hidden field is hidden even when WooCommerce would require it.', 'checkout-field-visibility-for-woocommerce' );
		if ( 'woocommerce' === $context ) {
			$other_screen = 'shipping' === $section_type
				? __( 'These settings are also under ZAMARTZ > Settings > Plugins > Checkout Field Visibility: Shipping.', 'checkout-field-visibility-for-woocommerce' )
				: __( 'These settings are also under ZAMARTZ > Settings > Plugins > Checkout Field Visibility: Billing.', 'checkout-field-visibility-for-woocommerce' );
		} elseif ( 'zamartz' === $context ) {
			$other_screen = 'shipping' === $section_type
				? __( 'These settings are also under WooCommerce > Settings > Shipping > Shipping Field Visibility.', 'checkout-field-visibility-for-woocommerce' )
				: __( 'These settings are also under WooCommerce > Settings > Billing.', 'checkout-field-visibility-for-woocommerce' );
		} else {
			$other_screen = 'shipping' === $section_type
				? __( 'These settings are under WooCommerce > Settings > Shipping > Shipping Field Visibility and under ZAMARTZ > Settings > Plugins > Checkout Field Visibility: Shipping.', 'checkout-field-visibility-for-woocommerce' )
				: __( 'These settings are under WooCommerce > Settings > Billing and under ZAMARTZ > Settings > Plugins > Checkout Field Visibility: Billing.', 'checkout-field-visibility-for-woocommerce' );
		}
		return $intro . ' ' . $other_screen;
	}

	/**
	 * The billing section's description, for the screen it is drawn on.
	 *
	 * @since  4.0.0
	 * @param  string $context 'zamartz', 'woocommerce' or 'other' (the shared section passes it).
	 * @return string
	 */
	public function get_billing_description( $context = 'zamartz' ) {
		return self::get_section_description( 'billing', $context );
	}

	/**
	 * The shipping section's description, for the screen it is drawn on.
	 *
	 * @since  4.0.0
	 * @param  string $context 'zamartz', 'woocommerce' or 'other' (the shared section passes it).
	 * @return string
	 */
	public function get_shipping_description( $context = 'zamartz' ) {
		return self::get_section_description( 'shipping', $context );
	}

	/**
	 * A section, for the paid add-on and the tests.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return Zamartz_Settings_Section|null
	 */
	public function get_settings_section( $section_type ) {
		return isset( $this->settings_sections[ $section_type ] ) ? $this->settings_sections[ $section_type ] : null;
	}

	/**
	 * The rule set form, for the paid add-on.
	 *
	 * @since  4.0.0
	 * @return Woo_Checkout_Vis_Fields_Ruleset_Form
	 */
	public function get_ruleset_form() {
		return $this->ruleset_form;
	}

	/**
	 * The billing section's accordions.
	 *
	 * @since  4.0.0
	 * @return array
	 */
	public function get_billing_accordions() {
		return $this->get_section_accordions( 'billing' );
	}

	/**
	 * The shipping section's accordions.
	 *
	 * @since  4.0.0
	 * @return array
	 */
	public function get_shipping_accordions() {
		return $this->get_section_accordions( 'shipping' );
	}

	/**
	 * A section's accordions: its switch, then its rule sets.
	 *
	 * @since  4.0.0
	 * @param  string $section_type billing or shipping.
	 * @return array
	 */
	public function get_section_accordions( $section_type ) {
		$section_label = Woo_Checkout_Vis_Fields_Ruleset_Form::get_section_label( $section_type );
		$accordions    = array(
			'switch' => array(
				/* translators: %s: Billing or Shipping. */
				'title'  => sprintf( __( '%s fields', 'checkout-field-visibility-for-woocommerce' ), $section_label ),
				'fields' => array(
					array(
						'title'             => 'shipping' === $section_type ? __( 'Hide shipping fields', 'checkout-field-visibility-for-woocommerce' ) : __( 'Hide billing fields', 'checkout-field-visibility-for-woocommerce' ),
						'tooltip_desc'      => __( 'Turns this section\'s rule sets on or off at checkout.', 'checkout-field-visibility-for-woocommerce' ),
						'type'              => 'toggle_switch',
						'option_settings'   => array( 'name' => Woo_Checkout_Vis_Fields_Ruleset_Options::get_section_switch_option_name( $section_type ) ),
						'default'           => 'no',
						'sanitize_callback' => array( __CLASS__, 'sanitize_yes_no' ),
					),
				),
			),
		);
		return array_merge( $accordions, $this->ruleset_form->get_accordions( $section_type ) );
	}

	/**
	 * Each section's stored conditions as they were when this save began (the conditions are saved before the operators).
	 *
	 * @since 4.0.1
	 * @var array
	 */
	private static $conditions_before_save = array();

	/**
	 * A switch's saved value: "yes" or "no".
	 *
	 * @since  4.0.0
	 * @param  mixed $value The submitted value.
	 * @return string
	 */
	public static function sanitize_yes_no( $value ) {
		return 'yes' === $value ? 'yes' : 'no';
	}

	/**
	 * Add the billing rule set options to the billing section's save.
	 *
	 * @since  4.0.0
	 * @param  array $savable_fields Option name => field.
	 * @return array
	 */
	public function add_billing_ruleset_option_names( $savable_fields ) {
		return self::add_ruleset_option_names( $savable_fields, 'billing', Woo_Checkout_Vis_Fields_Ruleset_Options::get_free_settings() );
	}

	/**
	 * Add the shipping rule set options to the shipping section's save.
	 *
	 * @since  4.0.0
	 * @param  array $savable_fields Option name => field.
	 * @return array
	 */
	public function add_shipping_ruleset_option_names( $savable_fields ) {
		return self::add_ruleset_option_names( $savable_fields, 'shipping', Woo_Checkout_Vis_Fields_Ruleset_Options::get_free_settings() );
	}

	/**
	 * Add rule set options to a section's save, each with the rule set cleaning. The paid add-on uses it for its own.
	 *
	 * @since  4.0.0
	 * @param  array    $savable_fields Option name => field.
	 * @param  string   $section_type   billing or shipping.
	 * @param  string[] $settings       The settings, such as company.
	 * @return array
	 */
	public static function add_ruleset_option_names( $savable_fields, $section_type, $settings ) {
		$savable_fields = is_array( $savable_fields ) ? $savable_fields : array();
		foreach ( $settings as $setting ) {
			$savable_fields[ Woo_Checkout_Vis_Fields_Ruleset_Options::get_option_name( $section_type, $setting ) ] = array(
				'type'              => 'ruleset_option',
				'ruleset_setting'   => $setting,
				'section_type'      => $section_type,
				'sanitize_callback' => array( __CLASS__, 'sanitize_ruleset_option' ),
			);
		}
		return $savable_fields;
	}

	/**
	 * The value a save stores for one rule set option.
	 *
	 * - Each posted rule set is cleaned (Woo_Checkout_Vis_Fields_Ruleset_Options::clean_ruleset_value()).
	 * - The posted rule sets are written over the stored ones and every other
	 *   stored rule set is kept, unless the filter
	 *   woo_checkout_vis_fields_save_replaces_rulesets says the page posted
	 *   every rule set (the paid add-on does): then they replace the stored
	 *   ones, so a removed rule set is removed.
	 * - Only the conditions, operators and kinds of value the filters
	 *   woo_checkout_vis_fields_savable_conditions, _savable_operators and
	 *   _savable_list_values allow are written (the free plugin: none or the
	 *   order total, the amount operators, an amount). Anything else posted
	 *   keeps the stored value. Nothing stored is rewritten.
	 * - A value posted exactly as stored is kept as stored, byte for byte
	 *   (an amount such as " 20 " that the cleaning would trim). Nothing is
	 *   decided by comparing cleaned values, so a cleared or changed value is
	 *   always stored.
	 * - An operator that does not fit the rule set's condition as saved
	 *   (Woo_Checkout_Vis_Fields_Ruleset_Options::get_operators_for_condition())
	 *   is stored empty, so a new condition never keeps the old one's
	 *   operator (checkout does not use a rule set with a condition and no
	 *   operator). Only a pair already stored that way and posted unchanged
	 *   is kept (the screen shows it as not fitting; checkout treats it as
	 *   4.0.0 did).
	 * - Rule set priorities: of two equal ones, the earlier rule set's is
	 *   cleared, as in version 2.0.0.
	 *
	 * @since  4.0.0
	 * @param  mixed $value The posted value: rule set number => value.
	 * @param  array $field The field, with ruleset_setting and section_type.
	 * @return mixed
	 */
	public static function sanitize_ruleset_option( $value, $field = array() ) {
		$setting      = isset( $field['ruleset_setting'] ) ? (string) $field['ruleset_setting'] : '';
		$section_type = isset( $field['section_type'] ) && 'shipping' === $field['section_type'] ? 'shipping' : 'billing';
		$stored       = get_option( Woo_Checkout_Vis_Fields_Ruleset_Options::get_option_name( $section_type, $setting ) );
		$stored       = is_array( $stored ) ? $stored : array();
		if ( '' === $setting || ! is_array( $value ) ) {
			return $stored;
		}

		$savable_conditions = (array) apply_filters( 'woo_checkout_vis_fields_savable_conditions', array( '', 'order_total' ), $section_type );
		$savable_operators  = (array) apply_filters( 'woo_checkout_vis_fields_savable_operators', Woo_Checkout_Vis_Fields_Ruleset_Options::AMOUNT_OPERATORS, $section_type );
		$saves_list_values  = true === apply_filters( 'woo_checkout_vis_fields_savable_list_values', false, $section_type );

		if ( 'conditions' === $setting ) {
			// The conditions as they were before this save, for the operators saved next (get_operator_for_saved_condition()).
			self::$conditions_before_save[ $section_type ] = $stored;
		}

		$cleaned = array();
		foreach ( $value as $ruleset_key => $item ) {
			if ( ! Woo_Checkout_Vis_Fields_Ruleset_Options::is_ruleset_key( $ruleset_key ) ) {
				continue;
			}
			$ruleset_key  = (int) $ruleset_key;
			$stored_value = array_key_exists( $ruleset_key, $stored ) ? $stored[ $ruleset_key ] : '';
			if ( is_string( $item ) && is_string( $stored_value ) && $item === $stored_value ) {
				$cleaned[ $ruleset_key ] = $stored_value; // Posted exactly as stored: left alone.
			} else {
				$clean_value = Woo_Checkout_Vis_Fields_Ruleset_Options::clean_ruleset_value( $setting, $item );
				$is_allowed  = true;
				if ( 'conditions' === $setting ) {
					$is_allowed = in_array( $clean_value, $savable_conditions, true );
				} elseif ( 'operator' === $setting ) {
					$is_allowed = '' === $clean_value || in_array( $clean_value, $savable_operators, true );
				} elseif ( 'condition_subfield' === $setting ) {
					$is_allowed = ! is_array( $clean_value ) || $saves_list_values;
				}
				$cleaned[ $ruleset_key ] = $is_allowed ? $clean_value : $stored_value;
			}
			if ( 'operator' === $setting ) {
				$cleaned[ $ruleset_key ] = self::get_operator_for_saved_condition( $section_type, $ruleset_key, $cleaned[ $ruleset_key ], $stored_value, $savable_conditions );
			}
		}

		if ( 'rule_set_priority' === $setting ) {
			$cleaned = self::clear_repeated_priorities( $cleaned );
		}
		if ( 'operator' === $setting ) {
			unset( self::$conditions_before_save[ $section_type ] );
		}

		if ( true === apply_filters( 'woo_checkout_vis_fields_save_replaces_rulesets', false, $section_type ) ) {
			return $cleaned;
		}
		foreach ( $cleaned as $ruleset_key => $clean_value ) {
			$stored[ $ruleset_key ] = $clean_value;
		}
		return $stored;
	}

	/**
	 * The operator a save stores for one rule set, given the condition the same save stores.
	 *
	 * The condition is the one posted with it, when it may be saved, or else the stored one. An operator that
	 * fits that condition is stored; one that does not is stored empty, unless the stored pair is posted
	 * unchanged (kept as it is: the screen shows it as not fitting, and checkout treats it as 4.0.0 did).
	 *
	 * @since  4.0.1
	 * @param  string   $section_type       billing or shipping.
	 * @param  int      $ruleset_key        The rule set.
	 * @param  mixed    $operator           The operator this save would store.
	 * @param  mixed    $stored_operator    The stored operator.
	 * @param  string[] $savable_conditions The conditions this site may save.
	 * @return mixed
	 */
	private static function get_operator_for_saved_condition( $section_type, $ruleset_key, $operator, $stored_operator, $savable_conditions ) {
		$conditions_option = Woo_Checkout_Vis_Fields_Ruleset_Options::get_option_name( $section_type, 'conditions' );
		$stored_conditions = isset( self::$conditions_before_save[ $section_type ] ) ? self::$conditions_before_save[ $section_type ] : get_option( $conditions_option );
		$stored_condition  = is_array( $stored_conditions ) && isset( $stored_conditions[ $ruleset_key ] ) && is_string( $stored_conditions[ $ruleset_key ] ) ? $stored_conditions[ $ruleset_key ] : '';
		$posted_form       = self::read_posted_form();
		$condition         = $stored_condition;
		if ( isset( $posted_form[ $conditions_option ] ) && is_array( $posted_form[ $conditions_option ] ) && array_key_exists( $ruleset_key, $posted_form[ $conditions_option ] ) ) {
			$posted_condition = $posted_form[ $conditions_option ][ $ruleset_key ];
			if ( ! ( is_string( $posted_condition ) && $posted_condition === $stored_condition ) ) {
				$posted_condition = Woo_Checkout_Vis_Fields_Ruleset_Options::clean_ruleset_value( 'conditions', $posted_condition );
				$condition        = in_array( $posted_condition, $savable_conditions, true ) ? $posted_condition : $stored_condition;
			}
		}

		if ( '' === $condition || array() === Woo_Checkout_Vis_Fields_Ruleset_Options::get_operators_for_condition( $condition ) || Woo_Checkout_Vis_Fields_Ruleset_Options::operator_fits_condition( $condition, $operator ) ) {
			return $operator;
		}
		if ( $condition === $stored_condition && $operator === $stored_operator ) {
			return $operator;
		}
		return '';
	}

	/**
	 * Of two rule sets with the same priority, clear the earlier one's (version 2.0.0's rule).
	 *
	 * @since  4.0.0
	 * @param  array $priorities Rule set number => priority.
	 * @return array
	 */
	public static function clear_repeated_priorities( $priorities ) {
		$seen = array();
		foreach ( $priorities as $ruleset_key => $priority ) {
			if ( '' === $priority ) {
				continue;
			}
			if ( isset( $seen[ $priority ] ) ) {
				$priorities[ $seen[ $priority ] ] = '';
			}
			$seen[ $priority ] = $ruleset_key;
		}
		return $priorities;
	}

	/**
	 * With a 2.4.0 shared admin: let shop managers save these sections, and only these.
	 *
	 * @since  4.0.0
	 * @param  string $capability The capability the shared admin would check.
	 * @return string
	 */
	public function allow_shop_managers_to_save_sections( $capability ) {
		if ( ! wp_doing_ajax() ) {
			return $capability;
		}
		// The section's own save request: WordPress is running its wp_ajax_<action> hook (the handler checks the nonce).
		foreach ( $this->settings_sections as $section ) {
			if ( doing_action( 'wp_ajax_' . $section->get_save_action() ) ) {
				return self::SAVE_CAPABILITY;
			}
		}
		return $capability;
	}

	/* The WooCommerce screens. */

	/**
	 * Add the "Billing" tab to WooCommerce > Settings.
	 *
	 * @since  1.0.0
	 * @param  array $settings_tabs WooCommerce's tabs.
	 * @return array
	 */
	public function add_billing_field_visibility_tab( $settings_tabs ) {
		$settings_tabs                      = is_array( $settings_tabs ) ? $settings_tabs : array();
		$settings_tabs[ self::BILLING_TAB ] = __( 'Billing', 'checkout-field-visibility-for-woocommerce' );
		return $settings_tabs;
	}

	/**
	 * Add "Shipping Field Visibility" to the sections of WooCommerce > Settings > Shipping.
	 *
	 * @since  1.0.0
	 * @param  array $sections WooCommerce's sections of the Shipping tab.
	 * @return array
	 */
	public function add_shipping_field_visibility_tab( $sections ) {
		$sections                           = is_array( $sections ) ? $sections : array();
		$sections[ self::SHIPPING_SECTION ] = __( 'Shipping Field Visibility', 'checkout-field-visibility-for-woocommerce' );
		return $sections;
	}

	/**
	 * WooCommerce's own settings list for the Shipping Field Visibility section is empty: the section draws itself.
	 *
	 * @since  1.0.0
	 * @param  array  $settings        WooCommerce's settings for the section.
	 * @param  string $current_section The section shown.
	 * @return array
	 */
	public function woo_checkout_field_visibility_get_settings( $settings, $current_section = '' ) {
		if ( self::SHIPPING_SECTION === $current_section ) {
			return array();
		}
		return $settings;
	}

	/**
	 * Draw the billing section on its WooCommerce tab.
	 *
	 * @since 4.0.0
	 */
	public function render_billing_tab() {
		$this->render_section( 'billing' );
	}

	/**
	 * Draw the shipping section under WooCommerce > Settings > Shipping > Shipping Field Visibility.
	 *
	 * @since 4.0.0
	 */
	public function render_shipping_tab() {
		global $current_section;
		if ( self::SHIPPING_SECTION !== $current_section ) {
			return;
		}
		$this->render_section( 'shipping' );
	}

	/**
	 * Draw a section on its WooCommerce screen: the shared section, or the fallback.
	 *
	 * @since 4.0.0
	 * @param string $section_type billing or shipping.
	 */
	public function render_section( $section_type ) {
		if ( isset( $this->settings_sections[ $section_type ] ) ) {
			$this->settings_sections[ $section_type ]->render();
			return;
		}
		if ( ! current_user_can( self::SAVE_CAPABILITY ) ) {
			return;
		}
		$this->render_fallback_section( $section_type );
	}

	/**
	 * Draw a section with an older shared admin: the same accordions, and a rail with this plugin's own save handler.
	 *
	 * @since 4.0.0
	 * @param string $section_type billing or shipping.
	 */
	private function render_fallback_section( $section_type ) {
		$GLOBALS['hide_save_button'] = true;

		/*
		 * The stored section switch, for an older shared admin's template: it draws a toggle from its input_value or
		 * from form_data, never from the option itself (2.4.0 and later read the option). Without it the switch was
		 * drawn off, and the next save stored "no" and turned the section off (since 4.0.3).
		 */
		$switch_name = Woo_Checkout_Vis_Fields_Ruleset_Options::get_section_switch_option_name( $section_type );
		$form_data   = array( $switch_name => 'yes' === get_option( $switch_name ) ? 'yes' : 'no' );

		ob_start();
		foreach ( $this->get_section_accordions( $section_type ) as $accordion_id => $accordion ) {
			$this->generate_accordion_html(
				array(
					'type'            => 'form_table',
					'is_delete'       => false,
					'accordion_class' => 'zamartz-section-accordion zamartz-section-accordion-' . sanitize_html_class( $accordion_id ),
					'accordion_loop'  => 1,
					'title'           => $accordion['title'],
				),
				$accordion['fields'],
				array(
					'form_data'    => $form_data,
					'section_type' => '',
				)
			);
		}
		$accordions_html = ob_get_clean();

		ob_start();
		$this->generate_accordion_html(
			array(
				'type'              => 'save_footer',
				'accordion_class'   => 'zamartz-accordion-sidebar',
				'form_section_data' => array(
					'toggle'              => 'affix',
					'custom-affix-height' => '88',
				),
				'title'             => __( 'Checkout Field Visibility', 'checkout-field-visibility-for-woocommerce' ),
			),
			array(
				'row_data'   => array(
					array(
						'data'     => array( esc_html__( 'Version', 'checkout-field-visibility-for-woocommerce' ), esc_html( $this->version ) ),
						'tabindex' => 0,
					),
				),
				'row_footer' => array(
					'is_button' => array(
						'name'   => 'save',
						'type'   => 'submit',
						'action' => self::FALLBACK_SAVE_ACTION,
						'class'  => 'button button-primary button-large',
						'value'  => __( 'Save changes', 'checkout-field-visibility-for-woocommerce' ),
					),
				),
				'nonce'      => wp_nonce_field( 'zamartz-settings', 'zamartz_settings_nonce', true, false ),
			)
		);
		$rail_html = ob_get_clean();

		echo '<div class="zamartz-wrapper" data-input_prefix="' . esc_attr( $this->plugin_input_prefix ) . '" data-section_type="' . esc_attr( $section_type ) . '"><div id="zamartz-message"></div>';
		$this->generate_column_html(
			array(
				array(
					'desktop_span' => '75',
					'mobile_span'  => '100',
					'content'      => $accordions_html,
				),
				array(
					'desktop_span' => '25',
					'mobile_span'  => '100',
					'content'      => $rail_html,
				),
			),
			array(
				/* translators: %s: Billing or Shipping. */
				'title'       => sprintf( __( 'Checkout Field Visibility: %s', 'checkout-field-visibility-for-woocommerce' ), Woo_Checkout_Vis_Fields_Ruleset_Form::get_section_label( $section_type ) ),
				'description' => self::get_section_description( $section_type, 'woocommerce' ),
			)
		);
		echo '</div>';
	}

	/**
	 * The fallback save (wp_ajax_woo_checkout_vis_field_form_data_ajax), only registered with an older shared admin.
	 *
	 * Same rules as the section save: shop managers and administrators, the
	 * settings nonce, and only the section's own options, cleaned.
	 *
	 * @since 4.0.0
	 */
	public function save_fallback_ajax() {
		$posted_fields = self::read_posted_form();
		$nonce_value   = isset( $posted_fields['zamartz_settings_nonce'] ) && is_string( $posted_fields['zamartz_settings_nonce'] ) ? $posted_fields['zamartz_settings_nonce'] : '';

		if ( ! current_user_can( self::SAVE_CAPABILITY ) ) {
			self::send_save_answer( false, __( 'You are not allowed to do this.', 'checkout-field-visibility-for-woocommerce' ) );
			return;
		}
		if ( '' === $nonce_value || ! wp_verify_nonce( $nonce_value, 'zamartz-settings' ) ) {
			self::send_save_answer( false, __( 'Nonce could not be verified!', 'checkout-field-visibility-for-woocommerce' ) );
			return;
		}

		$section_type   = isset( $_POST['section_type'] ) && 'shipping' === sanitize_key( wp_unslash( $_POST['section_type'] ) ) ? 'shipping' : 'billing';
		$section_slug   = self::SECTIONS[ $section_type ];
		$switch_name    = Woo_Checkout_Vis_Fields_Ruleset_Options::get_section_switch_option_name( $section_type );
		$savable_fields = self::add_ruleset_option_names(
			array(
				$switch_name => array( 'sanitize_callback' => array( __CLASS__, 'sanitize_yes_no' ) ),
			),
			$section_type,
			Woo_Checkout_Vis_Fields_Ruleset_Options::get_free_settings()
		);
		$savable_fields = apply_filters( "zamartz_admin_section_savable_fields_{$section_slug}", $savable_fields, $section_slug, null );

		foreach ( (array) $savable_fields as $option_name => $field ) {
			$option_name = (string) $option_name;
			if ( 0 !== strpos( $option_name, $this->plugin_input_prefix ) || ! array_key_exists( $option_name, $posted_fields ) ) {
				continue;
			}
			$value = $posted_fields[ $option_name ];
			if ( is_array( $field ) && isset( $field['sanitize_callback'] ) && is_callable( $field['sanitize_callback'] ) ) {
				$value = call_user_func( $field['sanitize_callback'], $value, $field );
			} elseif ( function_exists( 'sanitize_zamartz_setting_value' ) ) {
				$value = sanitize_zamartz_setting_value( $value );
			} else {
				$value = is_string( $value ) ? sanitize_text_field( $value ) : '';
			}
			update_option( $option_name, $value );
		}
		self::send_save_answer( true, __( 'Your settings have been saved.', 'checkout-field-visibility-for-woocommerce' ) );
	}

	/**
	 * The settings form the shared script posts, as field name => value.
	 *
	 * @since  4.0.0
	 * @return array
	 */
	public static function read_posted_form() {
		// The shared admin (2.4.0 and later, which this plugin ships) reads and cleans the serialized form.
		if ( function_exists( 'get_zamartz_posted_form_data' ) ) {
			return (array) get_zamartz_posted_form_data();
		}
		/*
		 * An older shared admin won (another ZAMARTZ plugin loaded its copy first) and has no reader: read the form
		 * here, as the shared reader does (since 4.0.3; 4.0.2 read nothing, so every save was refused). The form is
		 * URL-encoded by the script, so it holds no tags. The caller checks the capability and the nonce in the form
		 * before anything is used, and each value is cleaned before it is saved.
		 */
		$serialized_form = filter_input( INPUT_POST, 'form_data', FILTER_UNSAFE_RAW );
		$form_fields     = array();
		if ( is_string( $serialized_form ) ) {
			parse_str( wp_strip_all_tags( $serialized_form ), $form_fields ); // filter_input() reads the raw request: no slashes added.
		}
		return is_array( $form_fields ) ? $form_fields : array();
	}

	/**
	 * Answer a save in the shape the shared script reads, then stop.
	 *
	 * @since 4.0.0
	 * @param bool   $is_saved Whether it was saved.
	 * @param string $message  The message.
	 */
	private static function send_save_answer( $is_saved, $message ) {
		echo wp_json_encode(
			array(
				'status'  => $is_saved,
				'message' => '<p><strong>' . esc_html( $message ) . '</strong></p>',
				'class'   => $is_saved ? 'updated inline' : 'error inline',
			)
		);
		wp_die();
	}

	/* The ZAMARTZ dashboard. */

	/**
	 * The dashboard's heading, when no other Zamartz plugin gave one.
	 *
	 * @since  1.0.0
	 * @param  array $dashboard_information What other plugins gave.
	 * @return array
	 */
	public function get_dashboard_information( $dashboard_information ) {
		if ( ! empty( $dashboard_information ) ) {
			return $dashboard_information;
		}
		return array(
			'title'       => __( 'Dashboard', 'checkout-field-visibility-for-woocommerce' ),
			'description' => __( 'The latest updates and activity for your ZAMARTZ plugins.', 'checkout-field-visibility-for-woocommerce' ),
		);
	}

	/**
	 * This plugin's row under "My Plugins" on the ZAMARTZ dashboard.
	 *
	 * @since  1.0.0
	 * @param  array $table_row_data The rows other plugins added.
	 * @return array
	 */
	public function get_dashboard_settings( $table_row_data ) {
		$table_row_data   = is_array( $table_row_data ) ? $table_row_data : array();
		$settings_address = admin_url( 'admin.php?page=zamartz-settings&tab=plugins&section=' . self::SECTIONS['billing'] );
		$image            = '<a href="' . esc_url( $settings_address ) . '"><img alt="' . esc_attr(
			/* translators: %s: the plugin's name. */
			sprintf( __( '%s settings', 'checkout-field-visibility-for-woocommerce' ), $this->plugin_display_name )
		) . '" src="' . esc_url( $this->plugin_url['image_url'] . '/dashboard-default.svg' ) . '" width="100" height="100"></a>';
		$title            = '<a href="' . esc_url( $settings_address ) . '">' . esc_html( $this->plugin_display_name ) . '</a>';

		$table_row_data[] = array(
			'data'      => array(
				$image,
				'<p class="feed-item-title">' . $title . '</p><p tabindex="0">' . esc_html__( 'Hides billing and shipping fields at checkout.', 'checkout-field-visibility-for-woocommerce' ) . '</p>',
			),
			'row_class' => 'feed-row-content',
		);
		return $table_row_data;
	}
}
