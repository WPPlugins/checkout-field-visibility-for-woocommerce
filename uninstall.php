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
 * While the paid add-on is installed (every installed copy 4.0.3 or later), the rule set settings and the
 * section switches stay: those options also hold rule sets 2 and up, paid
 * conditions and their values, so deleting them would delete paid settings
 * (Zach: the free uninstall removes nothing paid while the add-on is
 * installed). Only the closed-notice flag and the 2.0.0 terms option go. The
 * add-on removes the kept options when it is deleted with no free copy left
 * (since 4.0.3).
 *
 * Nothing is deleted while another copy of this plugin at 4.0.0 or later is installed (any other folder whose main
 * file is wp-checkout-vis-fields-woo.php), active or not: it uses the same settings and removes them when it is
 * deleted itself. A copy older than 4.0.0 (2.0.0) deletes nothing when it is deleted, so it keeps a site's settings
 * only while it is active there (or network-active); an inactive one keeps nothing, or the settings would stay in
 * the database for good.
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

if ( ! function_exists( 'woo_checkout_uninstall_find_other_copies' ) ) {
	/**
	 * The other installed copies of this plugin (any folder whose main file is wp-checkout-vis-fields-woo.php: the
	 * WordPress.org folder, an older zip, a site's own copy), by what they do when deleted themselves.
	 *
	 * @since 4.0.3
	 *
	 * @param array  $plugins          Installed plugins: file as WordPress names it (folder/file.php) => headers.
	 * @param string $this_plugin_file The copy being uninstalled, as WordPress names it.
	 * @return array 'cleaning' (bool): a copy at 4.0.0 or later, which removes the settings when it is deleted;
	 *               'older' (string[]): copies older than 4.0.0, which delete nothing when they are deleted.
	 */
	function woo_checkout_uninstall_find_other_copies( $plugins, $this_plugin_file ) {
		$copies = array(
			'cleaning' => false,
			'older'    => array(),
		);
		foreach ( (array) $plugins as $plugin_file => $headers ) {
			$plugin_file = (string) $plugin_file;
			$is_a_copy   = 'wp-checkout-vis-fields-woo.php' === basename( $plugin_file ) && '.' !== dirname( $plugin_file );

			// The list can name a copy whose files were deleted earlier in this request: it is not installed.
			if ( ! $is_a_copy || (string) $this_plugin_file === $plugin_file || ! file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
				continue;
			}
			$version = is_array( $headers ) && isset( $headers['Version'] ) && is_string( $headers['Version'] ) ? $headers['Version'] : '';
			if ( '' !== $version && version_compare( $version, '4.0.0', '<' ) ) {
				$copies['older'][] = $plugin_file;
			} else {
				$copies['cleaning'] = true;
			}
		}
		return $copies;
	}
}

if ( ! function_exists( 'woo_checkout_uninstall_runs_on_this_site' ) ) {
	/**
	 * Whether any of these plugins is active on the site in use (switched to, on a network), or network-active.
	 *
	 * @since 4.0.3
	 *
	 * @param string[] $plugin_files Plugins as WordPress names them.
	 * @return bool
	 */
	function woo_checkout_uninstall_runs_on_this_site( $plugin_files ) {
		$active_plugins  = (array) get_option( 'active_plugins', array() );
		$network_plugins = is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
		foreach ( (array) $plugin_files as $plugin_file ) {
			if ( in_array( $plugin_file, $active_plugins, true ) || isset( $network_plugins[ $plugin_file ] ) ) {
				return true;
			}
		}
		return false;
	}
}

/*
 * The copy being uninstalled, as WordPress names it: plugin_basename() turns the real path PHP gives __FILE__ back
 * into the plugins-folder name, symlinked folder included (uninstall_plugin() registers it first). Not from
 * WP_UNINSTALL_PLUGIN (WordPress defines it once a request, so a second copy deleted in the same request would still
 * see the first one's name). Worked out here on each include.
 */
$woo_checkout_this_copy = dirname( plugin_basename( __FILE__ ) ) . '/wp-checkout-vis-fields-woo.php';

if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

// get_plugins() keeps the list it read earlier in this request, and deleting a plugin's files does not clear it.
wp_clean_plugins_cache( false );

// Another copy at 4.0.0 or later, active or not, uses the same settings and removes them when it is deleted itself:
// keep every site's settings (since 4.0.3). A copy older than 4.0.0 deletes nothing when it is deleted, so it keeps
// a site's settings only while it runs there (checked on each site below).
$woo_checkout_other_copies = woo_checkout_uninstall_find_other_copies( get_plugins(), $woo_checkout_this_copy );
if ( $woo_checkout_other_copies['cleaning'] ) {
	return;
}

// Every installed copy of the paid add-on (active or not) at 4.0.3 or later: it reads the rule set options and
// removes them when it is deleted itself (since 4.0.3). An add-on older than 4.0.3 does not remove them, so beside it
// (even beside a newer copy, which may be deleted first) the free plugin deletes its options as 4.0.2 did, and
// nothing is left behind for good.
$woo_checkout_add_on_versions = array();
foreach ( (array) get_plugins() as $woo_checkout_plugin_file => $woo_checkout_plugin_headers ) {
	$woo_checkout_plugin_file = (string) $woo_checkout_plugin_file;
	if ( 'checkout-field-visibility-for-ecommerce-paid-add-on.php' === basename( $woo_checkout_plugin_file ) && '.' !== dirname( $woo_checkout_plugin_file ) && file_exists( WP_PLUGIN_DIR . '/' . $woo_checkout_plugin_file ) ) {
		$woo_checkout_add_on_versions[] = is_array( $woo_checkout_plugin_headers ) && isset( $woo_checkout_plugin_headers['Version'] ) && is_string( $woo_checkout_plugin_headers['Version'] ) ? $woo_checkout_plugin_headers['Version'] : '';
	}
}
$woo_checkout_is_add_on_installed = array() !== $woo_checkout_add_on_versions;
foreach ( $woo_checkout_add_on_versions as $woo_checkout_add_on_version ) {
	if ( '' === $woo_checkout_add_on_version || version_compare( $woo_checkout_add_on_version, '4.0.3', '<' ) ) {
		$woo_checkout_is_add_on_installed = false;
	}
}

// Another copy deleted earlier in this request (or the copy WP-CLI loaded before uninstalling) may have declared the
// class already, from its own folder: loading this copy's file too would stop the request with "Cannot declare class".
if ( ! class_exists( 'Woo_Checkout_Vis_Fields_Ruleset_Options', false ) ) {
	require_once __DIR__ . '/includes/class-woo-checkout-vis-fields-ruleset-options.php';
}

$woo_checkout_remove_site_data = static function () use ( $woo_checkout_other_copies, $woo_checkout_is_add_on_installed ) {
	if ( woo_checkout_uninstall_runs_on_this_site( $woo_checkout_other_copies['older'] ) ) {
		return;
	}
	foreach ( Woo_Checkout_Vis_Fields_Ruleset_Options::FREE_GENERAL_SETTINGS as $woo_checkout_setting ) {
		// The section switches decide whether the rule sets kept for the add-on apply: they stay with them.
		if ( $woo_checkout_is_add_on_installed && in_array( $woo_checkout_setting, array( 'hide_billing_fields_toggle', 'hide_shipping_fields_toggle' ), true ) ) {
			continue;
		}
		delete_option( Woo_Checkout_Vis_Fields_Ruleset_Options::PREFIX . $woo_checkout_setting );
	}
	if ( $woo_checkout_is_add_on_installed ) {
		return;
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
