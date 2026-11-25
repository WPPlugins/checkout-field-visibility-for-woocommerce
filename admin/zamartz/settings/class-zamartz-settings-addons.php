<?php

defined( 'ABSPATH' ) || exit;

/**
 * The Paid Add-Ons tab (slug "addons"): activation only, one section per paid add-on.
 *
 * A paid add-on's settings go into its free plugin's section on the Plugins
 * tab, never here. Plugins released before 2.4.0 put their whole screen here
 * through zamartz_admin_addon_settings, and keep working.
 *
 * The admin-specific functionality of the plugin.
 * Defines the plugin name, version, and all Zamartz settings related functionality.
 * 
 * @link       https://zamartz.com
 * @since      1.0.0
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Zamartz_Settings_Addons
{

	/**
	 * Stores all settings for rendering the current section.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      array    $page_settings    Current page settings.
	 */
	private $page_settings;

	/**
	 * Initialize current class settings
	 *
	 * @since    1.0.0
	 */
	public function init($current_section = '')
	{
		$this->page_settings = get_zamartz_tab_page_settings('addon', 'addons', $current_section);
	}

	/**
	 * Get $page_settings variable data
	 * 
	 * @since    1.0.0
	 */
	public function get_page_settings()
	{
		return $this->page_settings;
	}

	/**
	 * Get section settings.
	 *
	 * @since    1.0.0
	 */
	public function get_addon_settings($addon_settings = array())
	{
		$addon_settings = apply_filters('zamartz_admin_addon_settings', $addon_settings);
		return $addon_settings;
	}

	/**
	 * Get section information.
	 *
	 * @since    1.0.0
	 */
	public function get_addon_information($addon_settings = array())
	{
		$addon_information = apply_filters('zamartz_admin_addon_information', $addon_settings);
		return $addon_information;
	}
}
