<?php
/**
 * Plugin bootstrap file.
 *
 * @link              https://zamartz.com
 * @since             1.0.0
 * @package           Wp_Woo_Checkout_Vis_Fields
 *
 * @wordpress-plugin
 * Plugin Name:          Checkout Field Visibility for eCommerce
 * Plugin URI:           https://zamartz.com/product/checkout-field-visibility-for-woocommerce/
 * Description:          Hides WooCommerce billing and shipping fields at checkout, on the classic checkout and the Checkout block, with one rule set for billing and one for shipping, each with an order total condition. A separate paid add-on adds more rule sets, conditions and checkout rules.
 * Version:              4.0.0
 * Requires at least:    7.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Zachary Martz
 * Author URI:           https://zamartz.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          checkout-field-visibility-for-woocommerce
 * Domain Path:          /languages
 * WC requires at least: 11.3
 * WC tested up to:      11.3
 */

// If this file is called directly, abort.
defined( 'ABSPATH' ) || exit;

/**
 * Current plugin version. The paid add-on reads this to know the free plugin is here and new enough.
 */
define( 'WP_WOO_CHECKOUT_VIS_FIELDS_VERSION', '4.0.0' );

/**
 * Full path to this file.
 */
define( 'WP_WOO_CHECKOUT_VIS_FIELDS_FILE', __FILE__ );

/**
 * The plugin's folder name.
 */
define( 'WP_WOO_CHECKOUT_VIS_FIELDS_DIR_SLUG', plugin_basename( __DIR__ ) );

/**
 * The plugin's folder and main file, as WordPress names the plugin.
 */
define( 'WP_WOO_CHECKOUT_VIS_FIELDS_DIR_FILE_SLUG', plugin_basename( __FILE__ ) );

/*
 * Every Zamartz plugin ships a copy of the shared Zamartz admin. Each one adds
 * its copy to this list, and the newest copy is the one that gets loaded.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Shared with the other Zamartz plugins, which all use this name.
global $zamartz_admin_version;
if ( ! isset( $zamartz_admin_version ) || ! is_array( $zamartz_admin_version ) ) {
	$zamartz_admin_version = array(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
}

require_once __DIR__ . '/includes/class-wp-checkout-vis-fields-woo.php';

register_activation_hook( __FILE__, array( 'Wp_Woo_Checkout_Vis_Fields', 'activate' ) );

/**
 * Start the plugin.
 *
 * @since 1.0.0
 */
function run_wp_woo_checkout_vis_fields() {
	$GLOBALS['wp_woo_checkout_vis_fields'] = new Wp_Woo_Checkout_Vis_Fields();
}
run_wp_woo_checkout_vis_fields();
