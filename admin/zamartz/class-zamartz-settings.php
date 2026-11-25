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
	 * Old tab slugs that now open another tab. Extensions was merged into Plugins in 2.4.0.
	 *
	 * @since    2.4.0
	 */
	const TAB_ALIASES = array(
		'extensions' => 'plugins',
	);

	/**
	 * The tabs: General | Plugins | Paid Add-Ons.
	 *
	 * The Paid Add-Ons tab keeps the slug "addons": its class, its
	 * sub-navigation key and every older link use it.
	 *
	 * @since    2.4.0
	 * @return   array
	 */
	public function get_tab_list()
	{
		return array(
			array(
				'title' => __('General', 'checkout-field-visibility-for-woocommerce'),
				'slug' => 'general'
			),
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
	 * The tab to open: the one in the address, after old slugs are mapped, or the default.
	 *
	 * @since    2.4.0
	 * @param    string    $requested_tab    The tab slug from the address.
	 * @param    array     $tab_list         The tabs.
	 * @param    string    $default_tab      The tab opened when the address names none, or one that does not exist.
	 * @return   string
	 */
	public static function resolve_tab($requested_tab, $tab_list, $default_tab)
	{
		$requested_tab = (string) $requested_tab;
		if (isset(self::TAB_ALIASES[$requested_tab])) {
			$requested_tab = self::TAB_ALIASES[$requested_tab];
		}
		$allowed_tabs = array_map(
			static function ($tab) {
				return $tab['slug'];
			},
			$tab_list
		);
		return in_array($requested_tab, $allowed_tabs, true) ? $requested_tab : $default_tab;
	}

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function init()
	{
		$this->zamartz_settings_path = dirname(__FILE__) . '/settings';

		$tab_list = $this->get_tab_list();
		$current_tab = self::resolve_tab(get_zamartz_requested_value('tab'), $tab_list, 'general');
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
		$current_tab = self::resolve_tab($current_tab, $this->get_tab_list(), 'general');

		//The tab comes from a fixed list, so the file name cannot point anywhere else
		require_once $this->zamartz_settings_path . "/class-zamartz-settings-{$current_tab}.php";
		$class_name = 'Zamartz_Settings_' . ucfirst($current_tab);
		$zamartz_settings = new $class_name;

		//Initialize class core settings: only the section being viewed is built where the plugin allows it
		$zamartz_settings->init($current_section);

		//Return settings
		return $zamartz_settings->get_page_settings();
	}
}
