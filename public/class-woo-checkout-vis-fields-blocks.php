<?php
/**
 * The Checkout block, on the page and in the Store API.
 *
 * @link       https://zamartz.com
 * @since      2.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/public
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hides fields on the Checkout block, on the page and again on the server when
 * the block places the order through the Store API (/wc/store/v1/checkout).
 *
 * WooCommerce validates both addresses of a block order against one shared
 * field setup (the country locale), in OrderController::validate_addresses()
 * after woocommerce_store_api_checkout_update_order_from_request. So:
 *
 * - The locale is changed on the checkout page AND in Store API requests
 *   (where is_checkout() is false). In Store API requests it follows the
 *   current result: a field hidden in every address form is hidden and
 *   optional, a field hidden in one form only is optional, and the server
 *   checks the other form's field as WooCommerce would have (required when
 *   WooCommerce requires it), so the other address does not become optional.
 * - On the page the block draws its forms from the locale once, and a field
 *   marked hidden there is never drawn, so it could not come back when the
 *   cart changes. So on the page a field that the current result or any rule
 *   set of the section could hide is only made optional, never hidden, and
 *   the hiding itself is one style element (printed with the load-time
 *   result, rewritten by the block script) that can be undone.
 * - The result follows the cart: every Store API cart response carries it
 *   under extensions[ EXTENSION_NAMESPACE ], worked out from the cart of that
 *   response (coupons, quantities, shipping method, address), and the block
 *   scripts apply it when it changes.
 * - When the order is placed (a POST, not the draft updates sent while the
 *   customer types), each section's hidden fields are emptied on the order
 *   (never the email or the country).
 *
 * The free plugin applies hiding only. Other code (the paid add-on) can mark
 * more fields of a section hidden or optional through the filter
 * woo_checkout_vis_fields_block_field_plan ( $plan, $section_type, $section_result ),
 * add to the page data (on load and in the cart response) with
 * woo_checkout_vis_fields_block_script_data ( $data, $payload ), including
 * CSS selectors of page parts to hide under 'hiddenParts', and read the
 * result with get_checkout_payload().
 *
 * @since      2.0.0
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/public
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Woo_Checkout_Vis_Fields_Blocks {

	/**
	 * The script handle of the block checkout script.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const SCRIPT_HANDLE = 'zamartz-checkout-visibility-blocks-js';

	/**
	 * The fields of the Checkout block's address forms (the email is in its own contact form).
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const ADDRESS_FORM_FIELDS = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' );

	/**
	 * The hidden fields emptied on the order. Not the email (the block always asks for it) nor the country (shipping and tax need it).
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const FIELDS_EMPTIED_WHEN_HIDDEN = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'phone' );

	/**
	 * The namespace of the plugin's data in the Store API cart response (extensions[ namespace ]).
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const EXTENSION_NAMESPACE = 'checkout-field-visibility-for-woocommerce';

	/**
	 * The style handle whose inline style hides fields and page parts on the Checkout block.
	 *
	 * @since 4.0.2
	 * @var string
	 */
	const STYLE_HANDLE = 'zamartz-checkout-visibility-hiding';

	/**
	 * The id of that style element: WordPress prints a handle's inline style as <style id="<handle>-inline-css">.
	 * Since 4.0.2 (before: zamartz-checkout-visibility-hiding, printed by the plugin itself).
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const STYLE_ELEMENT_ID = 'zamartz-checkout-visibility-hiding-inline-css';

	/**
	 * The fields that can be hidden by CSS in an address form (not the email, which is in its own form, nor the country).
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	const FIELDS_HIDDEN_ON_THE_PAGE = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'phone' );

	/**
	 * Option name prefix.
	 *
	 * @since 2.0.0
	 * @var string
	 */
	private $plugin_input_prefix;

	/**
	 * Paths inside the plugin.
	 *
	 * @since 4.0.0
	 * @var array
	 */
	private $plugin_url = array();

	/**
	 * The rules engine's result, worked out once per request (see get_checkout_payload()).
	 *
	 * @since 4.0.0
	 * @var array|null
	 */
	private static $payload = null;

	/**
	 * WooCommerce's own "required" of each field before this plugin changed the locale: country => field => bool. 'default' is the default locale.
	 *
	 * @since 4.0.0
	 * @var array
	 */
	private static $original_requirements = array();

	/**
	 * How many times the base locale filter ran in this locale build: the first time is the default locale.
	 *
	 * @since 4.0.0
	 * @var int
	 */
	private static $base_locale_calls = 0;

	/**
	 * The fields any rule set could hide, per section, worked out once per request (see get_possibly_hidden_fields()).
	 *
	 * @since 4.0.0
	 * @var array|null
	 */
	private static $possibly_hidden_fields = null;

	/**
	 * Register the Checkout block hooks.
	 *
	 * @since 2.0.0
	 * @param Wp_Woo_Checkout_Vis_Fields $core_instance The core plugin object.
	 */
	public function __construct( $core_instance ) {
		$this->plugin_input_prefix = $core_instance->plugin_input_prefix;
		$this->plugin_url          = $core_instance->plugin_url;

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_blocks_assets' ), 20 );
		add_filter( 'woocommerce_get_country_locale', array( $this, 'filter_country_locale' ), 20 );
		add_filter( 'woocommerce_get_country_locale_base', array( $this, 'filter_country_locale_base' ), 20 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_store_api_checkout' ), 5, 2 );

		// WooCommerce's documented moment to extend the Store API; it may have passed already when this plugin loads.
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_cart_extension();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_cart_extension' ) );
		}
	}

	/**
	 * Add the result to every Store API cart response, under extensions[ EXTENSION_NAMESPACE ].
	 *
	 * With woocommerce_store_api_register_endpoint_data(), WooCommerce's
	 * supported way (WooCommerce 10.2: src/StoreApi/functions.php and
	 * Schemas/ExtendSchema.php); the cart schema calls the data callback each
	 * time it builds a cart response, after the route changed the cart.
	 *
	 * @since 4.0.0
	 * @return bool Whether it was registered.
	 */
	public static function register_cart_extension() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return false;
		}
		$registered = woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'cart',
				'namespace'       => self::EXTENSION_NAMESPACE,
				'data_callback'   => array( __CLASS__, 'get_cart_extension_data' ),
				'schema_callback' => array( __CLASS__, 'get_cart_extension_schema' ),
				'schema_type'     => defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A',
			)
		);
		return true === $registered;
	}

	/**
	 * The result for the cart of this Store API response: the same data the page gets when it loads.
	 *
	 * Worked out again from the cart as it is now (the route may have
	 * changed it). Never throws: on any problem the answer is empty and the
	 * page keeps what it has.
	 *
	 * @since  4.0.0
	 * @return array
	 */
	public static function get_cart_extension_data() {
		try {
			if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart || ! self::is_any_section_on() ) {
				return array();
			}
			self::$payload = Woo_Checkout_Vis_Fields_Rule_Evaluator::get_shared()->evaluate_for_checkout();
			return self::get_page_data( self::$payload );
		} catch ( \Throwable $problem ) {
			return array();
		}
	}

	/**
	 * The schema of the cart extension data.
	 *
	 * @since  4.0.0
	 * @return array
	 */
	public static function get_cart_extension_schema() {
		return array(
			'hiddenFields' => array(
				'description' => __( 'The address fields hidden on the Checkout block, by address form.', 'checkout-field-visibility-for-woocommerce' ),
				'type'        => 'object',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'hiddenParts'  => array(
				'description' => __( 'Other parts of the Checkout block that are hidden, as CSS selectors.', 'checkout-field-visibility-for-woocommerce' ),
				'type'        => 'array',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}

	/**
	 * Whether the page shown holds the Checkout block, whether or not it is the shop's checkout page.
	 *
	 * WooCommerce's is_checkout() is true only for the page set as the
	 * checkout and for pages with the classic shortcode, while the Checkout
	 * block works on any page and its Store API requests get the rules. So a
	 * front-end singular page whose content holds the block counts, and in a
	 * block theme the template being drawn ($_wp_current_template_content,
	 * set by WordPress's template loader before the head) counts too. Never
	 * in the admin, where the edited page is not being shown to a shopper.
	 *
	 * @since  4.0.1
	 * @return bool
	 */
	public static function page_shows_checkout_block() {
		if ( ! function_exists( 'has_block' ) || ( function_exists( 'is_admin' ) && is_admin() ) ) {
			return false;
		}
		global $post, $_wp_current_template_content;
		if ( function_exists( 'is_singular' ) && is_singular() && $post instanceof WP_Post && has_block( 'woocommerce/checkout', $post ) ) {
			return true;
		}
		return is_string( $_wp_current_template_content ) && '' !== $_wp_current_template_content && has_block( 'woocommerce/checkout', $_wp_current_template_content );
	}

	/**
	 * Whether the page uses the Checkout block: it holds the block (page_shows_checkout_block()), or it is the checkout and the checkout uses the block.
	 *
	 * A page that holds both the block and the classic shortcode counts as a
	 * Checkout block page: the block's hiding runs and the classic field
	 * filters stand aside while the page is drawn (the classic form's own
	 * order placement, a wc-ajax request, still gets the classic rules).
	 *
	 * @since  2.0.0
	 * @return bool
	 */
	public static function is_block_checkout() {
		if ( self::page_shows_checkout_block() ) {
			return true;
		}
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return false;
		}
		// The page shown decides first: a page can hold the Checkout block or the classic shortcode, whatever the default checkout page uses.
		global $post;
		if ( $post instanceof WP_Post && function_exists( 'has_block' ) ) {
			if ( has_block( 'woocommerce/checkout', $post ) ) {
				return true;
			}
			if ( function_exists( 'has_shortcode' ) && isset( $post->post_content ) && has_shortcode( (string) $post->post_content, 'woocommerce_checkout' ) ) {
				return false;
			}
		}
		if ( class_exists( '\Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils' ) ) {
			return \Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils::is_checkout_block_default();
		}
		if ( function_exists( 'has_block' ) ) {
			$checkout_page_id = wc_get_page_id( 'checkout' );
			return $checkout_page_id > 0 && has_block( 'woocommerce/checkout', $checkout_page_id );
		}
		return false;
	}

	/**
	 * Whether this is a request to WooCommerce's Store API, which the Checkout block uses to place the order.
	 *
	 * @since  4.0.0
	 * @return bool
	 */
	public static function is_store_api_request() {
		return function_exists( 'WC' ) && WC() && method_exists( WC(), 'is_store_api_request' ) && WC()->is_store_api_request();
	}

	/**
	 * Whether either section's switch is on.
	 *
	 * @since  4.0.0
	 * @return bool
	 */
	public static function is_any_section_on() {
		return Woo_Checkout_Vis_Fields_Ruleset_Options::is_section_on( 'billing' ) || Woo_Checkout_Vis_Fields_Ruleset_Options::is_section_on( 'shipping' );
	}

	/**
	 * Whether the rules apply to this request's block checkout: the block checkout page or a Store API request, with a cart, and a section on.
	 *
	 * @since  4.0.0
	 * @return bool
	 */
	public static function applies_to_request() {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart || ! self::is_any_section_on() ) {
			return false;
		}
		return self::is_store_api_request() || self::is_block_checkout();
	}

	/**
	 * The rules engine's result for the block checkout, worked out once per request.
	 *
	 * @since  4.0.0
	 * @return array billing, shipping, other, notices.
	 */
	public static function get_checkout_payload() {
		if ( null === self::$payload ) {
			self::$payload = Woo_Checkout_Vis_Fields_Rule_Evaluator::get_shared()->evaluate_for_checkout();
		}
		return self::$payload;
	}

	/**
	 * Forget the result, so it is worked out again (when the cart changed, and between tests).
	 *
	 * @since 4.0.0
	 */
	public static function forget_checkout_payload() {
		self::$payload                = null;
		self::$original_requirements  = array();
		self::$base_locale_calls      = 0;
		self::$possibly_hidden_fields = null;
	}

	/**
	 * The sections whose address form is on the page: billing, and shipping when the cart needs shipping.
	 *
	 * @since  4.0.0
	 * @return string[]
	 */
	public static function get_sections_in_checkout() {
		$sections = array( 'billing' );
		$cart     = function_exists( 'WC' ) && WC() ? WC()->cart : null;
		if ( ! $cart || ! method_exists( $cart, 'needs_shipping' ) || $cart->needs_shipping() ) {
			$sections[] = 'shipping';
		}
		return $sections;
	}

	/**
	 * What happens to each field of one section: hidden, optional, or as WooCommerce has it ('default').
	 *
	 * The free plugin marks the fields its rule set hides. The filter
	 * woo_checkout_vis_fields_block_field_plan lets other code mark more.
	 *
	 * @since  4.0.0
	 * @param  string     $section_type billing or shipping.
	 * @param  array|null $payload      A result (get_checkout_payload() when null).
	 * @return array WooCommerce field key => hidden, optional or default.
	 */
	public static function get_section_plan( $section_type, $payload = null ) {
		$payload        = null === $payload ? self::get_checkout_payload() : $payload;
		$section_result = isset( $payload[ $section_type ] ) ? $payload[ $section_type ] : array();
		return self::get_plan_for_section_result( $section_type, $section_result );
	}

	/**
	 * What happens to each field of one section for one section result (see get_section_plan()).
	 *
	 * @since  4.0.0
	 * @param  string $section_type   billing or shipping.
	 * @param  array  $section_result The section's result.
	 * @return array WooCommerce field key => hidden, optional or default.
	 */
	public static function get_plan_for_section_result( $section_type, $section_result ) {
		$section_result = is_array( $section_result ) ? $section_result : array();
		$plan           = array();
		foreach ( array_values( Woo_Checkout_Vis_Fields_Ruleset_Options::FIELD_KEYS ) as $woocommerce_key ) {
			$is_hidden                  = isset( $section_result['fields'][ $woocommerce_key ]['hidden'] ) && true === $section_result['fields'][ $woocommerce_key ]['hidden'];
			$plan[ $woocommerce_key ] = $is_hidden ? 'hidden' : 'default';
		}
		$filtered_plan = apply_filters( 'woo_checkout_vis_fields_block_field_plan', $plan, $section_type, $section_result );
		foreach ( (array) $filtered_plan as $woocommerce_key => $state ) {
			if ( isset( $plan[ $woocommerce_key ] ) && in_array( $state, array( 'hidden', 'optional', 'default' ), true ) ) {
				$plan[ $woocommerce_key ] = $state;
			}
		}
		// The block always needs the email and the country.
		foreach ( array( 'email', 'country' ) as $woocommerce_key ) {
			if ( 'hidden' === $plan[ $woocommerce_key ] ) {
				$plan[ $woocommerce_key ] = 'optional';
			}
		}
		return $plan;
	}

	/**
	 * Each address field's state in every address form on the page.
	 *
	 * @since  4.0.0
	 * @return array Field key => ( section type => state ).
	 */
	public static function get_field_states( $payload = null ) {
		$plans = array();
		foreach ( self::get_sections_in_checkout() as $section_type ) {
			$plans[ $section_type ] = self::get_section_plan( $section_type, $payload );
		}
		$states = array();
		foreach ( self::ADDRESS_FORM_FIELDS as $woocommerce_key ) {
			foreach ( $plans as $section_type => $plan ) {
				$states[ $woocommerce_key ][ $section_type ] = $plan[ $woocommerce_key ];
			}
		}
		return $states;
	}

	/**
	 * The fields that the current result or any rule set of a section could hide on the page, per section in the checkout.
	 *
	 * Worked out once per request.
	 *
	 * @since  4.0.0
	 * @return array Section type => WooCommerce field keys.
	 */
	public static function get_possibly_hidden_fields() {
		if ( null !== self::$possibly_hidden_fields ) {
			return self::$possibly_hidden_fields;
		}
		$evaluator      = Woo_Checkout_Vis_Fields_Rule_Evaluator::get_shared();
		$current_states = self::get_field_states();
		$possible       = array();
		foreach ( self::get_sections_in_checkout() as $section_type ) {
			$keys = array();
			foreach ( $current_states as $woocommerce_key => $section_states ) {
				if ( isset( $section_states[ $section_type ] ) && 'hidden' === $section_states[ $section_type ] ) {
					$keys[] = $woocommerce_key;
				}
			}
			foreach ( $evaluator->get_possible_section_results( $section_type ) as $section_result ) {
				foreach ( self::get_plan_for_section_result( $section_type, $section_result ) as $woocommerce_key => $state ) {
					if ( 'hidden' === $state ) {
						$keys[] = $woocommerce_key;
					}
				}
			}
			$possible[ $section_type ] = array_values( array_intersect( self::FIELDS_HIDDEN_ON_THE_PAGE, array_unique( $keys ) ) );
		}
		self::$possibly_hidden_fields = $possible;
		return $possible;
	}

	/**
	 * Whether a field could be hidden on the page in any address form.
	 *
	 * @since  4.0.0
	 * @param  string $woocommerce_key The field.
	 * @return bool
	 */
	public static function is_possibly_hidden_on_the_page( $woocommerce_key ) {
		foreach ( self::get_possibly_hidden_fields() as $keys ) {
			if ( in_array( $woocommerce_key, $keys, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Change one locale entry (the default, or one country's) as the field states say.
	 *
	 * In a Store API request: as the current result says (hidden in every
	 * form: hidden and optional; hidden or optional in one form: optional).
	 * On the page: never hidden (a hidden field is never drawn and could not
	 * come back); a field that is or could be hidden, or is optional in a
	 * form, is optional, and the style element hides it.
	 *
	 * @since  4.0.0
	 * @param  array $entry            Field key => settings.
	 * @param  bool  $add_missing_keys Whether to add a field the entry does not have (the default entry does).
	 * @param  array $states           Field key => ( section type => state ), from get_field_states().
	 * @param  bool  $is_page          Whether the locale is for the page (not a Store API request).
	 * @return array
	 */
	private static function apply_states_to_locale_entry( $entry, $add_missing_keys, $states, $is_page ) {
		$entry = is_array( $entry ) ? $entry : array();
		foreach ( $states as $woocommerce_key => $section_states ) {
			$distinct_states = array_values( array_unique( $section_states ) );
			$could_be_hidden = $is_page && self::is_possibly_hidden_on_the_page( $woocommerce_key );
			if ( array( 'default' ) === $distinct_states && ! $could_be_hidden ) {
				continue;
			}
			if ( ! isset( $entry[ $woocommerce_key ] ) || ! is_array( $entry[ $woocommerce_key ] ) ) {
				if ( ! $add_missing_keys ) {
					continue;
				}
				$entry[ $woocommerce_key ] = array();
			}
			if ( ! $is_page && array( 'hidden' ) === $distinct_states ) {
				$entry[ $woocommerce_key ]['hidden']   = true;
				$entry[ $woocommerce_key ]['required'] = false;
			} else {
				// Hidden, optional or hideable in one form at least: optional here. The server checks the other forms (validate_store_api_checkout()).
				$entry[ $woocommerce_key ]['required'] = false;
			}
		}
		return $entry;
	}

	/**
	 * Remember WooCommerce's own "required" of the fields of a locale entry, before any change.
	 *
	 * @since 4.0.0
	 * @param string $country_code The country, or 'default'.
	 * @param array  $entry        Field key => settings.
	 */
	private static function remember_original_requirements( $country_code, $entry ) {
		foreach ( (array) $entry as $woocommerce_key => $settings ) {
			if ( is_array( $settings ) && array_key_exists( 'required', $settings ) ) {
				self::$original_requirements[ $country_code ][ $woocommerce_key ] = true === wc_string_to_bool( $settings['required'] );
			}
		}
	}

	/**
	 * Whether WooCommerce itself requires a field for an address in a country (before this plugin's changes).
	 *
	 * @since  4.0.0
	 * @param  string $country_code    The address's country.
	 * @param  string $woocommerce_key The field.
	 * @return bool
	 */
	public static function is_originally_required( $country_code, $woocommerce_key ) {
		if ( isset( self::$original_requirements[ $country_code ][ $woocommerce_key ] ) ) {
			return self::$original_requirements[ $country_code ][ $woocommerce_key ];
		}
		return ! empty( self::$original_requirements['default'][ $woocommerce_key ] );
	}

	/**
	 * Change the country locales (every country's own field settings). Hooked to woocommerce_get_country_locale.
	 *
	 * @since  4.0.0
	 * @param  array $locale Country code => field key => settings.
	 * @return array
	 */
	public function filter_country_locale( $locale ) {
		self::$base_locale_calls = 0;
		if ( ! is_array( $locale ) || ! self::applies_to_request() ) {
			return $locale;
		}
		$states  = self::get_field_states();
		$is_page = ! self::is_store_api_request();
		foreach ( $locale as $country_code => $entry ) {
			self::remember_original_requirements( (string) $country_code, $entry );
			$locale[ $country_code ] = self::apply_states_to_locale_entry( $entry, false, $states, $is_page );
		}
		return $locale;
	}

	/**
	 * Change the default and the shop's base country locale. Hooked to woocommerce_get_country_locale_base.
	 *
	 * WooCommerce runs it twice per locale build: first for the default locale, then for the base country's.
	 *
	 * @since  2.0.0
	 * @param  array $locale Field key => settings.
	 * @return array
	 */
	public function filter_country_locale_base( $locale ) {
		$is_default_entry = 0 === self::$base_locale_calls;
		++self::$base_locale_calls;
		if ( ! self::applies_to_request() ) {
			return $locale;
		}
		if ( $is_default_entry ) {
			self::remember_original_requirements( 'default', $locale );
		}
		return self::apply_states_to_locale_entry( $locale, true, self::get_field_states(), ! self::is_store_api_request() );
	}

	/**
	 * What the page applies for a result: the hidden fields of each address form, and other parts to hide.
	 *
	 * The same data is handed to the page when it loads and returned in every
	 * Store API cart response. Other code adds to it through
	 * woo_checkout_vis_fields_block_script_data ( $data, $payload ): CSS
	 * selectors under 'hiddenParts', and its own keys.
	 *
	 * @since  4.0.0
	 * @param  array|null $payload A result (get_checkout_payload() when null).
	 * @return array hiddenFields (section type => field keys), hiddenParts (CSS selectors), and what filters add.
	 */
	public static function get_page_data( $payload = null ) {
		$payload       = null === $payload ? self::get_checkout_payload() : $payload;
		$hidden_fields = array();
		foreach ( array( 'billing', 'shipping' ) as $section_type ) {
			$hidden_fields[ $section_type ] = array_values(
				array_intersect(
					self::FIELDS_HIDDEN_ON_THE_PAGE,
					array_keys(
						array_filter(
							self::get_section_plan( $section_type, $payload ),
							static function ( $state ) {
								return 'hidden' === $state;
							}
						)
					)
				)
			);
		}
		$data = apply_filters(
			'woo_checkout_vis_fields_block_script_data',
			array(
				'hiddenFields' => $hidden_fields,
				'hiddenParts'  => array(),
			),
			$payload
		);
		$data                 = is_array( $data ) ? $data : array();
		$data['hiddenFields'] = $hidden_fields;
		$data['hiddenParts']  = self::clean_selectors( isset( $data['hiddenParts'] ) ? $data['hiddenParts'] : array() );
		return $data;
	}

	/**
	 * Keep the CSS selectors that are plain selectors: letters, digits, spaces and . # [ ] = " / : > ( ) - _ only.
	 * Parentheses since 4.0.2, for :has(): such a selector gets a rule of its own (get_hiding_css()).
	 *
	 * @since  4.0.0
	 * @param  mixed $selectors The selectors.
	 * @return string[]
	 */
	public static function clean_selectors( $selectors ) {
		$kept = array();
		foreach ( (array) $selectors as $selector ) {
			if ( is_string( $selector ) && '' !== trim( $selector ) && preg_match( '#^[A-Za-z0-9_\-.\#\[\]="/: >()]+$#', $selector ) ) {
				$kept[] = trim( $selector );
			}
		}
		return array_values( array_unique( $kept ) );
	}

	/**
	 * The CSS selectors that hide one field in one address form.
	 *
	 * The Checkout block draws each address form as
	 * <div id="billing|shipping" class="wc-block-components-address-form"> and
	 * gives each field the class wc-block-components-address-form__<key>
	 * (WooCommerce 10.2 and 11.3); address line 2 has a "+ Add" link of its own.
	 *
	 * @since  4.0.0
	 * @param  string $section_type    billing or shipping.
	 * @param  string $woocommerce_key The field.
	 * @return string[]
	 */
	public static function get_field_selectors( $section_type, $woocommerce_key ) {
		$selectors = array();
		foreach ( array( '#' . $section_type, '.wc-block-checkout__' . $section_type . '-fields' ) as $form ) {
			$selectors[] = $form . ' .wc-block-components-address-form__' . $woocommerce_key;
			if ( 'address_2' === $woocommerce_key ) {
				$selectors[] = $form . ' .wc-block-components-address-form__address_2-toggle';
			}
		}
		return $selectors;
	}

	/**
	 * The style that hides what the page data says. The block script builds the same text.
	 *
	 * @since  4.0.0
	 * @param  array $page_data From get_page_data().
	 * @return string CSS, or '' when nothing is hidden.
	 */
	public static function get_hiding_css( $page_data ) {
		$selectors = array();
		foreach ( array( 'billing', 'shipping' ) as $section_type ) {
			$keys = isset( $page_data['hiddenFields'][ $section_type ] ) ? (array) $page_data['hiddenFields'][ $section_type ] : array();
			foreach ( $keys as $woocommerce_key ) {
				if ( in_array( $woocommerce_key, self::FIELDS_HIDDEN_ON_THE_PAGE, true ) ) {
					$selectors = array_merge( $selectors, self::get_field_selectors( $section_type, $woocommerce_key ) );
				}
			}
		}
		$selectors = array_merge( $selectors, self::clean_selectors( isset( $page_data['hiddenParts'] ) ? $page_data['hiddenParts'] : array() ) );
		$selectors = array_values( array_unique( $selectors ) );
		// A selector with a parenthesis (:has()) gets its own rule, so a browser that cannot read it drops only that rule.
		$own_rules = array_values( array_filter( $selectors, static function ( $selector ) { return false !== strpos( $selector, '(' ); } ) );
		$shared    = array_values( array_diff( $selectors, $own_rules ) );
		$css       = empty( $shared ) ? '' : implode( ',', $shared ) . '{display:none!important}';
		foreach ( $own_rules as $selector ) {
			$css .= $selector . '{display:none!important}';
		}
		return $css;
	}

	/**
	 * Enqueue the block checkout script and hand it the result; print the hiding style for it.
	 *
	 * @since 2.0.0
	 */
	public function enqueue_blocks_assets() {
		if ( ! self::is_block_checkout() || ! self::is_any_section_on() ) {
			return;
		}

		$script_path = $this->plugin_url['public_path'] . '/js/wp-checkout-vis-fields-woo-blocks.js';
		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			plugins_url( 'public/js/wp-checkout-vis-fields-woo-blocks.js', WP_WOO_CHECKOUT_VIS_FIELDS_FILE ),
			// Not wp-a11y: if a site removed it, WordPress would drop this script and the hiding would stop following the cart. The script speaks through wp.a11y when it is there, otherwise through its own region.
			array( 'wp-data' ),
			Wp_Woo_Checkout_Vis_Fields::get_file_version( $script_path ),
			true
		);

		$page_data = self::get_page_data();
		wp_localize_script(
			self::SCRIPT_HANDLE,
			'zamartzCheckoutVisibility',
			array_merge(
				$page_data,
				array(
					'namespace'   => self::EXTENSION_NAMESPACE,
					'styleId'     => self::STYLE_ELEMENT_ID,
					'fieldLabels' => self::get_field_labels_for_announcements(),
					'i18n'        => array(
						/* translators: %s: a list of checkout fields, such as "Billing last name, Billing postal code". */
						'fieldsHidden' => __( 'No longer needed: %s.', 'checkout-field-visibility-for-woocommerce' ),
						/* translators: %s: a list of checkout fields, such as "Billing last name, Billing postal code". */
						'fieldsShown'  => __( 'Needed again: %s.', 'checkout-field-visibility-for-woocommerce' ),
						'listJoiner'   => _x( ', ', 'between the names of a list of checkout fields', 'checkout-field-visibility-for-woocommerce' ),
					),
				)
			)
		);

		self::add_hiding_style( $page_data );
	}

	/**
	 * Hand WordPress the style with the load-time result, as the inline style of a style handle with no file.
	 *
	 * WordPress prints it in the head, so nothing hidden shows before the script runs, or in the footer when the
	 * head is already out. With nothing hidden there is no style element; the block script makes one when the
	 * result changes, and rewrites it as the cart changes.
	 *
	 * @since 4.0.2
	 * @param array $page_data From get_page_data().
	 */
	public static function add_hiding_style( $page_data ) {
		wp_register_style( self::STYLE_HANDLE, false, array(), WP_WOO_CHECKOUT_VIS_FIELDS_VERSION );
		wp_enqueue_style( self::STYLE_HANDLE );
		$css = self::get_hiding_css( $page_data );
		if ( '' !== $css ) {
			wp_add_inline_style( self::STYLE_HANDLE, $css );
		}
	}

	/**
	 * The names of the fields the page can hide, as a screen reader announces them when they hide or come back: section => field => name.
	 *
	 * @since  4.0.1
	 * @return array
	 */
	public static function get_field_labels_for_announcements() {
		$field_names = array(
			'first_name' => __( 'first name', 'checkout-field-visibility-for-woocommerce' ),
			'last_name'  => __( 'last name', 'checkout-field-visibility-for-woocommerce' ),
			'company'    => __( 'company', 'checkout-field-visibility-for-woocommerce' ),
			'address_1'  => __( 'address line 1', 'checkout-field-visibility-for-woocommerce' ),
			'address_2'  => __( 'address line 2', 'checkout-field-visibility-for-woocommerce' ),
			'city'       => __( 'city', 'checkout-field-visibility-for-woocommerce' ),
			'state'      => __( 'state or region', 'checkout-field-visibility-for-woocommerce' ),
			'postcode'   => __( 'postal code', 'checkout-field-visibility-for-woocommerce' ),
			'phone'      => __( 'phone number', 'checkout-field-visibility-for-woocommerce' ),
		);
		$labels      = array();
		foreach ( self::FIELDS_HIDDEN_ON_THE_PAGE as $woocommerce_key ) {
			/* translators: %s: a field's name, such as "last name". */
			$labels['billing'][ $woocommerce_key ] = sprintf( __( 'Billing %s', 'checkout-field-visibility-for-woocommerce' ), $field_names[ $woocommerce_key ] );
			/* translators: %s: a field's name, such as "last name". */
			$labels['shipping'][ $woocommerce_key ] = sprintf( __( 'Shipping %s', 'checkout-field-visibility-for-woocommerce' ), $field_names[ $woocommerce_key ] );
		}
		return $labels;
	}

	/**
	 * Apply the hiding on the server when the Checkout block places the order.
	 *
	 * Hooked to woocommerce_store_api_checkout_update_order_from_request, which
	 * WooCommerce runs before it validates the addresses. It also runs for the
	 * draft order updates (PUT) sent while the customer types; only the
	 * place-order request (POST) is acted on.
	 *
	 * The locale is built again here, with the cart as it is now, so
	 * WooCommerce's address check uses the rules.
	 *
	 * @since 2.0.0
	 * @param WC_Order|null        $order   The order being placed.
	 * @param WP_REST_Request|null $request The checkout request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When a field the other address needs is empty.
	 */
	public function validate_store_api_checkout( $order, $request ) {
		if ( ! self::is_place_order_request( $request ) || ! self::is_any_section_on() || ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return;
		}
		self::forget_checkout_payload();
		if ( isset( WC()->countries ) && is_object( WC()->countries ) && property_exists( WC()->countries, 'locale' ) ) {
			WC()->countries->locale = array();
			WC()->countries->get_country_locale();
		}
		if ( ! is_object( $order ) ) {
			return;
		}

		foreach ( self::get_field_states() as $woocommerce_key => $section_states ) {
			foreach ( self::get_sections_in_checkout() as $section_type ) {
				$state = isset( $section_states[ $section_type ] ) ? $section_states[ $section_type ] : 'default';
				if ( 'hidden' === $state ) {
					$setter = "set_{$section_type}_{$woocommerce_key}";
					if ( in_array( $woocommerce_key, self::FIELDS_EMPTIED_WHEN_HIDDEN, true ) && is_callable( array( $order, $setter ) ) ) {
						$order->$setter( '' );
					}
					continue;
				}
				if ( 'default' !== $state || ! in_array( 'hidden', $section_states, true ) && ! in_array( 'optional', $section_states, true ) ) {
					continue;
				}
				// Optional in the shared locale because another form hides it: check this form as WooCommerce would have.
				$getter  = "get_{$section_type}_{$woocommerce_key}";
				$country = is_callable( array( $order, "get_{$section_type}_country" ) ) ? (string) $order->{"get_{$section_type}_country"}() : '';
				if ( self::is_originally_required( $country, $woocommerce_key ) && is_callable( array( $order, $getter ) ) && '' === trim( (string) $order->$getter() ) ) {
					self::refuse( 'zamartz_required_field', self::get_required_field_message( $section_type, $woocommerce_key ) );
				}
			}
		}
	}

	/**
	 * Whether a Store API checkout request places the order (POST), not a draft update (PUT or PATCH).
	 *
	 * @since  4.0.0
	 * @param  mixed $request The request.
	 * @return bool
	 */
	public static function is_place_order_request( $request ) {
		return is_object( $request ) && method_exists( $request, 'get_method' ) && 'POST' === strtoupper( (string) $request->get_method() );
	}

	/**
	 * Refuse the order with a message the Checkout block shows.
	 *
	 * @since  4.0.0
	 * @param  string $error_code The error code.
	 * @param  string $message    The message.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException Always, when WooCommerce has the class.
	 */
	public static function refuse( $error_code, $message ) {
		if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
			// Escaped as WooCommerce escapes its own: the Checkout block decodes the entities (decodeEntities) before showing the message.
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( esc_html( $error_code ), esc_html( $message ), 400 );
		}
	}

	/**
	 * The message for a required field the customer left empty.
	 *
	 * @since  4.0.0
	 * @param  string $section_type    billing or shipping.
	 * @param  string $woocommerce_key The field.
	 * @return string
	 */
	public static function get_required_field_message( $section_type, $woocommerce_key ) {
		$field_names = array(
			'first_name' => __( 'first name', 'checkout-field-visibility-for-woocommerce' ),
			'last_name'  => __( 'last name', 'checkout-field-visibility-for-woocommerce' ),
			'email'      => __( 'email address', 'checkout-field-visibility-for-woocommerce' ),
			'phone'      => __( 'phone number', 'checkout-field-visibility-for-woocommerce' ),
			'company'    => __( 'company', 'checkout-field-visibility-for-woocommerce' ),
			'address_1'  => __( 'address line 1', 'checkout-field-visibility-for-woocommerce' ),
			'address_2'  => __( 'address line 2', 'checkout-field-visibility-for-woocommerce' ),
			'country'    => __( 'country', 'checkout-field-visibility-for-woocommerce' ),
			'state'      => __( 'state or region', 'checkout-field-visibility-for-woocommerce' ),
			'city'       => __( 'city', 'checkout-field-visibility-for-woocommerce' ),
			'postcode'   => __( 'postal code', 'checkout-field-visibility-for-woocommerce' ),
		);
		$field_name  = isset( $field_names[ $woocommerce_key ] ) ? $field_names[ $woocommerce_key ] : $woocommerce_key;
		if ( 'shipping' === $section_type ) {
			/* translators: %s: a field's name, such as "company". */
			return sprintf( __( 'Shipping %s is a required field.', 'checkout-field-visibility-for-woocommerce' ), $field_name );
		}
		/* translators: %s: a field's name, such as "company". */
		return sprintf( __( 'Billing %s is a required field.', 'checkout-field-visibility-for-woocommerce' ), $field_name );
	}
}
