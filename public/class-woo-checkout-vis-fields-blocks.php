<?php

/**
 * Checkout Blocks integration.
 *
 * @package Wp_Woo_Checkout_Vis_Fields
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies evaluated rules to WooCommerce Checkout Blocks.
 */
class Woo_Checkout_Vis_Fields_Blocks {

	/**
	 * @var Woo_Checkout_Vis_Fields_Rule_Evaluator
	 */
	private $evaluator;

	/**
	 * @var string
	 */
	private $plugin_input_prefix;

	/**
	 * @var string
	 */
	private $version;

	/**
	 * Cached evaluated payload.
	 *
	 * @var array|null
	 */
	private $payload = null;

	/**
	 * @param object $core_instance Core plugin instance.
	 */
	public function __construct( $core_instance ) {
		$this->plugin_input_prefix = $core_instance->plugin_input_prefix;
		$this->version             = $core_instance->get_version();

		require_once $core_instance->plugin_url['includes_path'] . '/class-woo-checkout-vis-fields-rule-evaluator.php';
		$this->evaluator = new Woo_Checkout_Vis_Fields_Rule_Evaluator( $this->plugin_input_prefix );

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_blocks_assets' ), 20 );
		add_filter( 'woocommerce_get_country_locale_base', array( $this, 'filter_country_locale_base' ), 20 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_store_api_checkout' ), 5, 2 );
	}

	/**
	 * @return bool
	 */
	public static function is_block_checkout() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return false;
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
	 * Whether the checkout page includes the Store Notices block.
	 *
	 * @return bool
	 */
	public static function has_store_notices_block() {
		if ( ! function_exists( 'has_block' ) ) {
			return false;
		}

		global $post;
		if ( $post instanceof WP_Post && has_block( 'woocommerce/store-notices', $post ) ) {
			return true;
		}

		$checkout_page_id = wc_get_page_id( 'checkout' );
		if ( $checkout_page_id <= 0 ) {
			return false;
		}

		return has_block( 'woocommerce/store-notices', $checkout_page_id );
	}

	/**
	 * @return array
	 */
	private function get_payload() {
		if ( null === $this->payload ) {
			$this->payload = $this->evaluator->evaluate_for_checkout();
		}

		return $this->payload;
	}

	/**
	 * Enqueue block checkout assets.
	 */
	public function enqueue_blocks_assets() {
		if ( ! self::is_block_checkout() ) {
			return;
		}

		$hide_billing  = get_option( "{$this->plugin_input_prefix}hide_billing_fields_toggle" );
		$hide_shipping = get_option( "{$this->plugin_input_prefix}hide_shipping_fields_toggle" );
		if ( 'yes' !== $hide_billing && 'yes' !== $hide_shipping ) {
			return;
		}

		wp_enqueue_script(
			'zamartz-checkout-visibility-blocks-js',
			plugin_dir_url( __FILE__ ) . 'js/wp-checkout-vis-fields-woo-blocks.js',
			array( 'wp-data', 'wp-hooks', 'jquery' ),
			$this->version,
			true
		);

		$payload = $this->get_payload();

		wp_localize_script(
			'zamartz-checkout-visibility-blocks-js',
			'zamartzCheckoutVisibility',
			array(
				'actions' => array(
					'billing'  => $payload['billing'],
					'shipping' => $payload['shipping'],
					'other'    => $payload['other'],
				),
				'notices' => ! empty( $payload['notices'] ) ? $payload['notices'] : array(),
				'hasStoreNoticesBlock' => self::has_store_notices_block(),
				'i18n'    => array(
					'loggedInRequired'      => __( 'You must be logged in to complete this order.', 'wp-checkout-vis-fields-woo' ),
					'createAccountRequired' => __( 'Please select create an account to continue.', 'wp-checkout-vis-fields-woo' ),
				),
			)
		);
	}

	/**
	 * Apply hidden/required state for core address fields in block checkout.
	 *
	 * @param array $locale Country locale.
	 * @return array
	 */
	public function filter_country_locale_base( $locale ) {
		if ( ! self::is_block_checkout() || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $locale;
		}

		$hide_billing  = get_option( "{$this->plugin_input_prefix}hide_billing_fields_toggle" );
		$hide_shipping = get_option( "{$this->plugin_input_prefix}hide_shipping_fields_toggle" );
		if ( 'yes' !== $hide_billing && 'yes' !== $hide_shipping ) {
			return $locale;
		}

		$payload = $this->get_payload();

		foreach ( array( 'billing', 'shipping' ) as $section_type ) {
			if ( empty( $payload[ $section_type ] ) ) {
				continue;
			}

			$section = $payload[ $section_type ];
			if ( ! empty( $section['disable_section'] ) ) {
				$locale = $this->apply_disable_section_locale( $locale );
				continue;
			}

			if ( empty( $section['fields'] ) ) {
				continue;
			}

			foreach ( $section['fields'] as $field_key => $field_state ) {
				if ( empty( $locale[ $field_key ] ) ) {
					$locale[ $field_key ] = array();
				}

				if ( true === $field_state['hidden'] ) {
					$locale[ $field_key ]['hidden']   = true;
					$locale[ $field_key ]['required'] = false;
				} elseif ( 'yes' === $field_state['required'] ) {
					$locale[ $field_key ]['required'] = true;
				} elseif ( 'no' === $field_state['required'] ) {
					$locale[ $field_key ]['required'] = false;
				}
			}
		}

		return $locale;
	}

	/**
	 * @param array $locale Country locale.
	 * @return array
	 */
	private function apply_disable_section_locale( $locale ) {
		$keys = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'phone' );

		foreach ( $keys as $field_key ) {
			$locale[ $field_key ] = array(
				'hidden'   => true,
				'required' => false,
			);
		}

		return $locale;
	}

	/**
	 * Server-side validation mirror for block checkout.
	 *
	 * @param WC_Order        $order Order.
	 * @param WP_REST_Request $request Request.
	 */
	public function validate_store_api_checkout( $order, $request ) {
		unset( $order, $request );

		if ( ! self::is_block_checkout() ) {
			return;
		}

		$hide_billing  = get_option( "{$this->plugin_input_prefix}hide_billing_fields_toggle" );
		$hide_shipping = get_option( "{$this->plugin_input_prefix}hide_shipping_fields_toggle" );
		if ( 'yes' !== $hide_billing && 'yes' !== $hide_shipping ) {
			return;
		}

		$other = $this->get_payload()['other'];

		if ( ! empty( $other['customer_logged_in_required'] ) && ! is_user_logged_in() ) {
			if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
					'zamartz_logged_in_required',
					__( 'You must be logged in to complete this order.', 'wp-checkout-vis-fields-woo' ),
					400
				);
			}
		}
	}
}
