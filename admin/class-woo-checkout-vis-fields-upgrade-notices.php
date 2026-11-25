<?php
/**
 * The upgrade notice under the plugin's row on the Plugins screen.
 *
 * @link       https://zamartz.com
 * @since      4.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 */

defined( 'ABSPATH' ) || exit;

/**
 * On the Plugins screen, under this plugin's row when an update is offered:
 * the update's own upgrade notice from the readme.
 *
 * 4.0.0 also showed a one-time notice to sites with a stored 2.0.0 license
 * and no add-on. 4.0.1 removed it (the free plugin shows no admin notice
 * about the paid add-on). The option that recorded it was closed,
 * woo_checkout_paid_add_on_notice_dismissed, is no longer written; the
 * uninstall still deletes it.
 *
 * @since 4.0.0
 */
class Woo_Checkout_Vis_Fields_Upgrade_Notices {

	/**
	 * Register the update message.
	 *
	 * @since 4.0.0
	 * @param Wp_Woo_Checkout_Vis_Fields $core_instance The core plugin object.
	 */
	public function __construct( $core_instance ) {
		add_action( 'in_plugin_update_message-' . $core_instance->plugin_url['base_plugin_name'], array( $this, 'render_update_message' ), 10, 2 );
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
}
