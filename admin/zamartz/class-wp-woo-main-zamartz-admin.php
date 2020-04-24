<?php

/**
 * The Zamartz admin dashboard specific functionality of the plugin. 
 *
 * @link       https://zamartz.com
 * @since      1.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and all Zamartz dashboard related functionality.
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Wp_Woo_Main_Zamartz_Admin
{

	/**
	 * Stores all path information of the current plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      array    $plugin_url    Plugin url data.
	 */
	private $plugin_url;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $plugin_name       The name of this plugin.
	 * @param      string    $version    		The version of this plugin.
	 * @param      array    $plugin_url    		The plugin url data.
	 */
	public function __construct($plugin_url)
	{
		$this->plugin_url = $plugin_url;

		//Enqueue Zamartz common JS and CSS files
		add_action('admin_enqueue_scripts', array($this, 'zamartz_enqueue_scripts'));
		add_action('admin_enqueue_scripts', array($this, 'zamartz_enqueue_styles'));

		//Include Trait class file for general paramters and methods
		require_once $this->plugin_url['admin_path'] . '/zamartz/helper/trait-zamartz-general.php';

		//Include Trait class file for generating HTML templates
		require_once $this->plugin_url['admin_path'] . '/zamartz/helper/trait-zamartz-html-template.php';
		
		//Include Trait class file for API methods
		require_once $this->plugin_url['admin_path'] . '/zamartz/helper/trait-zamartz-api-methods.php';

		//Include Trait class file for RSS methods
		require_once $this->plugin_url['admin_path'] . '/zamartz/helper/trait-zamartz-rss-methods.php';

		//Initialize Zamartz admin menu
		add_action('admin_menu', array($this, 'init_menu'));

		//Initialize Zamartz network admin menu
		add_action('network_admin_menu', array($this, 'init_network_menu'));
	}

	/**
	 * Initialize the zamartz admin menu. 
	 *
	 * @since    1.0.0
	 */
	public function init_menu()
	{
		add_menu_page('ZAMARTZ Admin Dashboard', 'ZAMARTZ', 'manage_options', 'zamartz-admin', array($this, 'zamartz_admin_dashboard'), $this->plugin_url['image_url'] . '/zamartz-icon-menu.svg', '50');
		add_submenu_page('zamartz-admin', 'Dashboard', 'Dashboard', 'manage_options', 'zamartz-admin');
		add_submenu_page('zamartz-admin', 'Settings', 'Settings', 'manage_options', 'zamartz-settings', array($this, 'zamartz_admin_settings'));
		add_submenu_page('zamartz-admin', 'Status', 'Status', 'manage_options', 'zamartz-status', array($this, 'zamartz_admin_status'));
	}

	/**
	 * Initialize the zamartz network admin menu. 
	 *
	 * @since    1.0.0
	 */
	public function init_network_menu()
	{
		add_menu_page('ZAMARTZ Network Admin', 'ZAMARTZ', 'manage_options', 'zamartz-network-admin', array($this, 'zamartz_network_admin_dashboard'), $this->plugin_url['image_url'] . '/zamartz-icon-menu.svg', '50');
		add_submenu_page('zamartz-network-admin', 'Dashboard', 'Dashboard', 'manage_options', 'zamartz-network-admin');
		add_submenu_page('zamartz-network-admin', 'Settings', 'Settings', 'manage_options', 'zamartz-network-settings', array($this, 'zamartz_network_admin_settings'));
	}

	/**
	 * Function is responsible of displaying the data on the dashboard. There are two instances
	 * free and paid version. For either case, the modules will be displayed accordingly.
	 *
	 * @since    1.0.0
	 */
	public function zamartz_admin_dashboard()
	{
		/**
		 * The class responsible for defining all actions that occur in the Zamartz dashboard.
		 */
		require_once $this->plugin_url['admin_path'] . '/zamartz/class-zamartz-dashboard.php';
		$zamartz_dashboard = new Zamartz_Dashboard;
		$zamartz_dashboard->init();
	}

	/**
	 * Function is responsible of displaying all admin related general settings. 
	 * There are two instances free and paid version. 
	 * For either case, the modules will be displayed accordingly.
	 *
	 * @since    1.0.0
	 */
	public function zamartz_admin_settings()
	{
		/**
		 * The class responsible for defining all actions that occur in the Zamartz settings.
		 */
		require_once $this->plugin_url['admin_path'] . '/zamartz/class-zamartz-settings.php';
		$zamartz_dashboard = new Zamartz_Settings;
		$zamartz_dashboard->init();
	}

	/**
	 * Function is responsible for displaying the current status of the plugins.
	 * 
	 * @since    1.0.0
	 */
	public function zamartz_admin_status()
	{
		/**
		 * The class responsible for defining all actions that occur in the Zamartz status.
		 */
		require_once $this->plugin_url['admin_path'] . '/zamartz/class-zamartz-status.php';
		$zamartz_dashboard = new Zamartz_Status;
		$zamartz_dashboard->init();
	}

	/**
	 * Function is responsible of displaying the data on the network dashboard for Zamartz admin. 
	 * There are two instances free and paid version. 
	 * For either case, the modules will be displayed accordingly.
	 * 
	 * @since    1.0.0
	 */
	public function zamartz_network_admin_dashboard()
	{
		/**
		 * The class responsible for defining all actions that occur in the Zamartz status.
		 */
		require_once $this->plugin_url['admin_path'] . '/zamartz/network/class-zamartz-network-dashboard.php';
		$zamartz_dashboard = new Zamartz_Network_Dashboard;
		$zamartz_dashboard->init();
	}

	/**
	 * Function is responsible of displaying all admin related general settings. 
	 * There are two instances free and paid version. 
	 * For either case, the modules will be displayed accordingly.
	 *
	 * @since    1.0.0
	 */
	public function zamartz_network_admin_settings()
	{
		/**
		 * The class responsible for defining all actions that occur in the Zamartz settings.
		 */
		require_once $this->plugin_url['admin_path'] . '/zamartz/network/class-zamartz-network-settings.php';
		$zamartz_dashboard = new Zamartz_Network_Settings;
		$zamartz_dashboard->init();
	}
	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function zamartz_enqueue_scripts()
	{
		$zamartz_dir = $this->plugin_url['base_url'] . '/admin/zamartz/assets';
		wp_register_script(
			'woo-checkout-jquery-tiptip',
			$zamartz_dir . '/js/jquery-tiptip/jquery.tipTip.min.js',
			array('jquery'),
			WP_WOO_CHECKOUT_VIS_FIELDS_VERSION,
			true
		);
		wp_enqueue_script(
			'zamartz-admin-js',
			$zamartz_dir . '/js/woo-checkout-common.js',
			array('jquery', 'woo-checkout-jquery-tiptip'),
			WP_WOO_CHECKOUT_VIS_FIELDS_VERSION,
			true
		);
		wp_localize_script(
			'zamartz-admin-js',
			'woo_checkout_localized_object',
			array(
				'ajax_url' => admin_url('admin-ajax.php'),
			)
		);
	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function zamartz_enqueue_styles()
	{
		$zamartz_dir = $this->plugin_url['base_url'] . '/admin/zamartz/assets';
		wp_enqueue_style(
			'woo-checkout-tiptip-css',
			$zamartz_dir . '/css/jquery-tooltip/tipTip.css',
			array(),
			WP_WOO_CHECKOUT_VIS_FIELDS_VERSION,
			'all'
		);
		wp_enqueue_style(
			'zamartz-admin-css',
			$zamartz_dir . '/css/woo-checkout-common.css',
			array(),
			WP_WOO_CHECKOUT_VIS_FIELDS_VERSION,
			'all'
		);
	}
}
