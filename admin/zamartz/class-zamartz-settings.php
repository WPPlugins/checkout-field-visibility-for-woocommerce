<?php

/**
 * The Zamartz admin settings specific functionality of the plugin. 
 * The admin-specific functionality of the plugin.
 * Defines the plugin name, version, and all Zamartz settings related functionality.
 * 
 * @link       https://zamartz.com
 * @since      1.0.0
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Zamartz_Settings
{

	/**
	 * Incorporate the trait functionalities for Zamartz General in this class
	 * @see     zamartz/helper/trait-zamartz-general.php
	 * 
	 * Incorporate the trait functionalities for HTML template in this class
	 * @see     zamartz/helper/trait-zamartz-html-template.php
	 */
	use Zamartz_General, Zamartz_HTML_Template;

	/**
	 * Stores the path information to zamartz settings folder
	 * 
	 * @since    1.0.0
	 * @var      string    $zamartz_settings_path    Path to Plugin > admin > zamartz > settings.
	 */
	private $zamartz_settings_path;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function init()
	{

		$base_plugin_path = plugin_dir_path(dirname(__FILE__));
		$this->zamartz_settings_path = $base_plugin_path . '/zamartz/settings';

		$tab_list = array(
			array(
				'title' => 'General',
				'slug' => 'general'
			),
			array(
				'title' => 'Extensions',
				'slug' => 'extensions'
			),
			array(
				'title' => 'Plugins',
				'slug' => 'plugins'
			),
			array(
				'title' => 'Add-ons',
				'slug' => 'addons'
			),
		);

		// Get allowed tab slugs from the tab_list
		$allowed_tabs = array_map(function($item) {
			return $item['slug'];
		}, $tab_list);

		$current_tab = filter_input(INPUT_GET, 'tab', FILTER_SANITIZE_STRING);
		// Validate tab against allowed values
		if (empty($current_tab) || !in_array($current_tab, $allowed_tabs, true)) {
			$current_tab = 'general';
		}

		$current_section = filter_input(INPUT_GET, 'section', FILTER_SANITIZE_STRING);
		if (empty($current_section)) {
			$current_section = '';
		}

		//Get settings of the current accessed page
		$page_settings = $this->get_page_content($current_tab, $current_section);

		//Render the page
		$this->render_settings_page_content($tab_list, $current_tab, $current_section, $page_settings);
	}

	/**
	 * Retrieve the tab or section content of the current settings page
	 * 
	 * @since    1.0.0
	 * @param	string	$current_tab		Current selected tab
	 * @param	string	$current_section	Current selected section
	 */
	public function get_page_content($current_tab, $current_section)
	{
		// Define allowed tabs
		$allowed_tabs = array('general', 'extensions', 'plugins', 'addons');
		
		// Additional validation to prevent path traversal
		if (!in_array($current_tab, $allowed_tabs, true)) {
			$current_tab = 'general'; // Default to general if invalid
		}
		
		// Ensure the file exists before requiring it
		$file_path = $this->zamartz_settings_path . "/class-zamartz-settings-{$current_tab}.php";
		if (!file_exists($file_path)) {
			// Fallback to general if file doesn't exist
			$current_tab = 'general';
			$file_path = $this->zamartz_settings_path . "/class-zamartz-settings-general.php";
		}
		
		//Add respective class file
		require_once $file_path;

		//Dynamically define class name
		$class_name = 'Zamartz_Settings_' . ucfirst($current_tab);

		//Class instantiate
		$zamartz_settings = new $class_name;

		//Initialize class core settings
		$zamartz_settings->init();

		//Get page content settings
		$page_content_settings = $zamartz_settings->get_page_settings();

		//Return settings
		return $page_content_settings;
	}
}
