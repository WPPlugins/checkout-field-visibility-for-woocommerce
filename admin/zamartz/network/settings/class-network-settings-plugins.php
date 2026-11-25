<?php

defined( 'ABSPATH' ) || exit;

/**
 * The Zamartz admin settings specific functionality of the plugin. 
 * The admin-specific functionality of the plugin.
 * Defines the plugin name, version, and all Zamartz settings related functionality.
 *
 * @link       https://zamartz.com
 * @since      1.0.0
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Zamartz_Network_Settings_Plugins
{

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function init($current_section = '')
	{
	}

	/**
	 * Get $page_settings variable data
	 * 
	 * @since    1.0.0
	 */
	public function get_page_settings()
	{
		return array();
	}
}
