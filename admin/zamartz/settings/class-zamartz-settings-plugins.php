<?php

defined( 'ABSPATH' ) || exit;

/**
 * The class is responsible for adding sections inside the Zamartz admin settings, Plugins tab.
 *
 * Every Zamartz plugin has one screen (section) here with all of its settings,
 * free and paid together. A plugin that answers
 * zamartz_admin_plugin_settings_<section> has only its own section built when
 * it is viewed; older plugins add their screen through the two filters below.
 * See get_zamartz_tab_page_settings().
 *
 * @link       https://zamartz.com
 * @since      1.0.0
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Zamartz_Settings_Plugins
{

	/**
	 * Page settings
	 *
	 * @since    2.2.2
	 * @access   private
	 * @var      array    $page_settings    Stores the settings and information of each plugin section.
	 */
	private $page_settings = array();

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function init($current_section = '')
	{
		$this->page_settings = get_zamartz_tab_page_settings('plugin', 'plugins', $current_section);
	}

	/**
	 * Get the settings of the Plugins tab
	 *
	 * @since    1.0.0
	 */
	public function get_page_settings()
	{
		return $this->page_settings;
	}

	/**
	 * Get the settings of each plugin section
	 *
	 * @since    2.2.2
	 */
	public function get_plugin_settings($plugin_settings = array())
	{
		$plugin_settings = apply_filters('zamartz_admin_plugin_settings', $plugin_settings);
		return $plugin_settings;
	}

	/**
	 * Get the title and description of each plugin section
	 *
	 * @since    2.2.2
	 */
	public function get_plugin_information($plugin_information = array())
	{
		$plugin_information = apply_filters('zamartz_admin_plugin_information', $plugin_information);
		return $plugin_information;
	}
}
