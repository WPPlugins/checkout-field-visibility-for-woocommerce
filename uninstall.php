<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Removes the free plugin's own data, by full name, on each site, and never
 * anything of the paid add-on or the license (woo_checkout_api_*, the
 * add-on's own settings and its events):
 *
 * - The free plugin's options that are not rule set settings: the two
 *   section switches, the closed-notice flag, and the terms option version
 *   2.0.0 left behind.
 * - The rule set settings it owns: the 11 hide settings and the condition,
 *   operator and condition value of each section, every rule set's entry in
 *   them included (the paid add-on's rule sets and conditions are stored in
 *   these same options, which belong to the free plugin).
 *
 * The paid add-on removes only its own data when it is deleted (the license,
 * its events and its paid-only settings) and never a free setting.
 *
 * The free plugin schedules no event of its own (the license check is the
 * add-on's), so none is cleared. Version 2.0.0 added the option prefix twice
 * here and deleted nothing.
 *
 * @link       https://zamartz.com
 * @since      1.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-woo-checkout-vis-fields-ruleset-options.php';

$woo_checkout_remove_site_data = static function () {
	foreach ( Woo_Checkout_Vis_Fields_Ruleset_Options::FREE_GENERAL_SETTINGS as $woo_checkout_setting ) {
		delete_option( Woo_Checkout_Vis_Fields_Ruleset_Options::PREFIX . $woo_checkout_setting );
	}
	foreach ( Woo_Checkout_Vis_Fields_Ruleset_Options::SECTION_TYPES as $woo_checkout_section_type ) {
		foreach ( Woo_Checkout_Vis_Fields_Ruleset_Options::get_free_settings() as $woo_checkout_setting ) {
			delete_option( Woo_Checkout_Vis_Fields_Ruleset_Options::get_option_name( $woo_checkout_section_type, $woo_checkout_setting ) );
		}
	}
};

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $woo_checkout_site_id ) {
		switch_to_blog( (int) $woo_checkout_site_id );
		$woo_checkout_remove_site_data();
		restore_current_blog();
	}
} else {
	$woo_checkout_remove_site_data();
}

// An anonymous "deleted" event, only if the site owner agreed to share them. The shared sender checks that itself.
if ( ! function_exists( 'send_zamartz_tracker_request' ) ) {
	require_once __DIR__ . '/admin/zamartz/helper/core-zamartz-functions.php';
}
send_zamartz_tracker_request(
	array(
		'ec' => 'wp-checkout-vis-fields-woo',
		'ea' => 'delete',
		'el' => 'plugin options deleted',
	)
);
