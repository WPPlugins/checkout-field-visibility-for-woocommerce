<?php
/**
 * Notices about the 4.0.0 change: paid features moved to a separate add-on.
 *
 * @link       https://zamartz.com
 * @since      4.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tells site owners where the paid features went.
 *
 * - On the Plugins screen, under this plugin's row when an update is offered,
 *   the update's own upgrade notice from the readme.
 * - Once, on sites that had a paid license activated before 4.0.0 and do not
 *   run the add-on yet: a notice that the paid features now come from the
 *   add-on, with the product page link. It can be closed, and stays closed.
 *
 * @since 4.0.0
 */
class Woo_Checkout_Vis_Fields_Upgrade_Notices {

	/**
	 * The option that records the paid add-on notice was closed.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const DISMISSED_OPTION = 'woo_checkout_paid_add_on_notice_dismissed';

	/**
	 * The nonce action of the close link.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const DISMISS_NONCE_ACTION = 'woo_checkout_dismiss_paid_add_on_notice';

	/**
	 * The address value of the close link.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const DISMISS_QUERY_NAME = 'woo_checkout_dismiss_paid_add_on_notice';

	/**
	 * The core plugin object.
	 *
	 * @since 4.0.0
	 * @var Wp_Woo_Checkout_Vis_Fields
	 */
	private $core;

	/**
	 * Register the notices.
	 *
	 * @since 4.0.0
	 * @param Wp_Woo_Checkout_Vis_Fields $core_instance The core plugin object.
	 */
	public function __construct( $core_instance ) {
		$this->core = $core_instance;

		add_action( 'in_plugin_update_message-' . $core_instance->plugin_url['base_plugin_name'], array( $this, 'render_update_message' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'render_paid_add_on_notice' ) );
		add_action( 'admin_init', array( $this, 'dismiss_paid_add_on_notice' ) );
	}

	/**
	 * The message under the plugin's row on the Plugins screen when an update is offered.
	 *
	 * WordPress runs this hook from the version that is installed, so it
	 * shows for updates after 4.0.0. Sites on 2.0.0 see the readme's Upgrade
	 * Notice on the Updates screen instead.
	 *
	 * @since 4.0.0
	 * @param array  $plugin_data The installed plugin's details.
	 * @param object $response    The update offered.
	 */
	public function render_update_message( $plugin_data, $response ) {
		$upgrade_notice = is_object( $response ) && isset( $response->upgrade_notice ) && is_string( $response->upgrade_notice ) ? $response->upgrade_notice : '';
		if ( '' === trim( $upgrade_notice ) ) {
			return;
		}
		echo '<br><strong>' . esc_html__( 'Upgrade notice:', 'checkout-field-visibility-for-woocommerce' ) . '</strong> ' . esc_html( wp_strip_all_tags( $upgrade_notice ) );
	}

	/**
	 * Whether this site has a paid license that was activated with version 2.0.0 or earlier.
	 *
	 * Only reads the stored options; nothing is checked with zamartz.com.
	 *
	 * @since  4.0.0
	 * @return bool
	 */
	public function has_stored_activated_license() {
		$license_key = get_option( $this->core->plugin_input_prefix . 'api_license_key' );
		$response    = get_option( $this->core->plugin_input_prefix . 'api_get_response' );
		return ! empty( $license_key ) && is_object( $response ) && isset( $response->activated ) && true === $response->activated;
	}

	/**
	 * Whether the paid add-on notice should show now.
	 *
	 * @since  4.0.0
	 * @return bool
	 */
	public function should_show_paid_add_on_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		if ( defined( 'WOO_CHECKOUT_PAID_ADD_ON_VERSION' ) ) {
			return false;
		}
		if ( 'yes' === get_option( self::DISMISSED_OPTION ) ) {
			return false;
		}
		return $this->has_stored_activated_license();
	}

	/**
	 * Show the one-time notice about the paid add-on.
	 *
	 * @since 4.0.0
	 */
	public function render_paid_add_on_notice() {
		if ( ! $this->should_show_paid_add_on_notice() ) {
			return;
		}
		$dismiss_address = wp_nonce_url( add_query_arg( self::DISMISS_QUERY_NAME, '1' ), self::DISMISS_NONCE_ACTION );

		echo '<div class="notice notice-info"><p><strong>' . esc_html( $this->core->plugin_display_name ) . ' 4.0.0:</strong> ';
		echo esc_html__( 'The paid features (more rule sets, the other conditions, required fields, messages, and the terms, create account and signed-in rules) now come from a separate paid add-on. Your rule sets and your license are kept. Download the add-on from your account on zamartz.com and activate it to turn the paid features back on.', 'checkout-field-visibility-for-woocommerce' );
		echo '</p><p><a class="button button-primary" href="' . esc_url( Wp_Woo_Checkout_Vis_Fields::PAID_ADD_ON_PRODUCT_URL ) . '">' . esc_html__( 'Get the paid add-on', 'checkout-field-visibility-for-woocommerce' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( $dismiss_address ) . '">' . esc_html__( 'Hide this message', 'checkout-field-visibility-for-woocommerce' ) . '</a></p></div>';
	}

	/**
	 * Close the notice for good when its close link is followed.
	 *
	 * @since 4.0.0
	 */
	public function dismiss_paid_add_on_notice() {
		if ( ! isset( $_GET[ self::DISMISS_QUERY_NAME ], $_GET['_wpnonce'] ) || ! is_string( $_GET['_wpnonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), self::DISMISS_NONCE_ACTION ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		update_option( self::DISMISSED_OPTION, 'yes', false );
		wp_safe_redirect( remove_query_arg( array( self::DISMISS_QUERY_NAME, '_wpnonce' ) ) );
		exit;
	}
}
