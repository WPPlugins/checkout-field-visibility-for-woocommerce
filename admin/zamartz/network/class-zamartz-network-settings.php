<?php

defined( 'ABSPATH' ) || exit;

/**
 * The network admin settings specific functionality of the plugin. 
 * The admin-specific functionality of the plugin.
 * Defines the functionality for zamartz network admin
 *
 * @link       https://zamartz.com
 * @since      1.0.0
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Zamartz_Network_Settings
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
	 * @var      string    $zamartz_settings_path    Path to Plugin > admin > zamartz > network > settings.
	 */
	private $zamartz_settings_path;

	/**
	 * The network tabs: Plugins | Paid Add-Ons. Extensions was merged into Plugins in 2.4.0.
	 *
	 * @since    2.4.0
	 * @return   array
	 */
	public function get_tab_list()
	{
		return array(
			array(
				'title' => __('Plugins', 'checkout-field-visibility-for-woocommerce'),
				'slug' => 'plugins'
			),
			array(
				'title' => __('Paid Add-Ons', 'checkout-field-visibility-for-woocommerce'),
				'slug' => 'addons'
			),
		);
	}

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function init()
	{
		$this->zamartz_settings_path = dirname(__FILE__) . '/settings';

		if (!class_exists('Zamartz_Settings')) {
			require_once dirname(__DIR__) . '/class-zamartz-settings.php';
		}
		$tab_list = $this->get_tab_list();
		$current_tab = Zamartz_Settings::resolve_tab(get_zamartz_requested_value('tab'), $tab_list, 'plugins');
		$current_section = get_zamartz_requested_value('section');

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
		if (empty($this->zamartz_settings_path)) {
			$this->zamartz_settings_path = dirname(__FILE__) . '/settings';
		}
		if (!class_exists('Zamartz_Settings')) {
			require_once dirname(__DIR__) . '/class-zamartz-settings.php';
		}
		$current_tab = Zamartz_Settings::resolve_tab($current_tab, $this->get_tab_list(), 'plugins');

		//The tab comes from a fixed list, so the file name cannot point anywhere else
		require_once $this->zamartz_settings_path . "/class-network-settings-{$current_tab}.php";
		$class_name = 'Zamartz_Network_Settings_' . ucfirst($current_tab);
		$zamartz_settings = new $class_name;
		$zamartz_settings->init($current_section);
		return $zamartz_settings->get_page_settings();
	}
}
