<?php

defined( 'ABSPATH' ) || exit;

/**
 * Core file responsible for initializing the Zamartz admin
 *
 * @link       https://zamartz.com
 * @since      2.1.3
 * @author     Zachary Martz <zam@zamartz.com>
 * 
 */
/**
 * This copy of the Zamartz admin has a working Plugins tab and a "My Plugins"
 * list on the dashboard (since 2.2.2). A plugin checks for this before it
 * registers itself there, and falls back to Add-ons with an older copy.
 */
if (!defined('WP_ZAMARTZ_ADMIN_SUPPORTS_PLUGINS_TAB')) {
	define('WP_ZAMARTZ_ADMIN_SUPPORTS_PLUGINS_TAB', true);
}

/**
 * This copy builds one settings section at a time through the per-section
 * hooks (zamartz_admin_plugin_settings_<section> and the others), and has the
 * Zamartz_Settings_Section helper for a section shown on two screens with
 * one save handler (since 2.4.0). A plugin checks for this before using them.
 */
if (!defined('WP_ZAMARTZ_ADMIN_SUPPORTS_SECTION_HOOKS')) {
	define('WP_ZAMARTZ_ADMIN_SUPPORTS_SECTION_HOOKS', true);
}

/**
 * This copy draws and saves field states and the newer section options
 * (since 2.4.1): disabled and locked fields, a note under a field, selects
 * with disabled choices, the button_row field type, the filter
 * zamartz_admin_section_savable_fields_<section>, and Zamartz_Settings_Section's
 * capability, show_save_button and late (callable) labels. A plugin checks
 * for this before relying on any of them; an older copy draws a disabled
 * field as an ordinary one and saves it.
 */
if (!defined('WP_ZAMARTZ_ADMIN_SUPPORTS_FIELD_STATES')) {
	define('WP_ZAMARTZ_ADMIN_SUPPORTS_FIELD_STATES', true);
}

/**
 * This copy has the additions of 2.4.2: the license screen's
 * zamartz:license-changed event and field_notes replies
 * (get_zamartz_field_notes_for_reply()), the 'secret' field setting, the
 * Status & Debug answer beside its link, and Zamartz_Settings_Section's
 * drawing context ('zamartz', 'woocommerce' or 'other') for label closures.
 * A plugin checks for this before relying on any of them.
 */
if (!defined('WP_ZAMARTZ_ADMIN_SUPPORTS_LICENSE_EVENTS')) {
	define('WP_ZAMARTZ_ADMIN_SUPPORTS_LICENSE_EVENTS', true);
}

class Wp_Woo_Main_Zamartz_Admin
{

	/**
	 * Real path to zamartz folder for the active zamartz admin
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $zamartz_path    Path to zamartz folder.
	 */
	private $zamartz_path;

	/**
	 * Plugin specific data currently accessing Zamartz Admin
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      array    $plugin_data    Plugin data.
	 */
	private $plugin_data;

	/**
	 * Full URL to zamartz folder for the active zamartz admin
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $zamartz_url    Url to zamartz folder.
	 */
	private $zamartz_url;

	/**
	 * Whether the shared hooks (scripts, styles, notice, Ajax handlers) have been added.
	 *
	 * @since    2.3.1
	 * @access   private
	 * @var      bool    $shared_hooks_added
	 */
	private static $shared_hooks_added = false;

	/**
	 * The user meta key that records a user closed the event sharing notice.
	 */
	const EVENT_TRACKER_NOTICE_DISMISSED_META_KEY = 'zamartz_admin_event_tracker_notice_dismissed';

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function __construct($plugin_data)
	{
		/**
		 * Zamartz admin version
		 */
		if (!defined('WP_ZAMARTZ_ADMIN_VERSION')) {
			define('WP_ZAMARTZ_ADMIN_VERSION', '2.4.3');
		}
		$this->zamartz_path = dirname(__FILE__);
		$this->zamartz_url = plugins_url(basename(dirname(__FILE__, 3))) . '/admin/zamartz/';
		$this->plugin_data = $plugin_data;

		//Include Core zamartz admin functionality
		require_once $this->zamartz_path . '/helper/core-zamartz-functions.php';

		//Include Trait class file for general paramters and methods
		if (!trait_exists('Zamartz_General')) {
			require_once $this->zamartz_path . '/helper/trait-zamartz-general.php';
		}

		//Include Trait class file for generating HTML templates
		if (!trait_exists('Zamartz_HTML_Template')) {
			require_once $this->zamartz_path . '/helper/trait-zamartz-html-template.php';
		}

		//Include Trait class file for RSS methods
		if (!trait_exists('Zamartz_RSS_Methods')) {
			require_once $this->zamartz_path . '/helper/trait-zamartz-rss-methods.php';
		}

		//A settings section drawn on the ZAMARTZ screen and on a WooCommerce settings tab, with one save handler
		if (!class_exists('Zamartz_Settings_Section')) {
			require_once $this->zamartz_path . '/helper/class-zamartz-settings-section.php';
		}

		/**
		 * Compatibility with plugins released before 2.4.0, only on sites that run one.
		 * See helper/class-zamartz-legacy-compatibility.php for why it exists.
		 */
		if (!class_exists('Zamartz_Legacy_Compatibility')) {
			require_once $this->zamartz_path . '/helper/class-zamartz-legacy-compatibility.php';
		}
		Zamartz_Legacy_Compatibility::load_license_methods();

		//Set active plugin list currently accessing Zamartz admin
		set_zamartz_active_plugin_list(isset($this->plugin_data['plugin_name']) ? $this->plugin_data['plugin_name'] : '');

		//Initialize Zamartz admin menu
		add_action('admin_menu', array($this, 'init_menu'));

		//Initialize Zamartz network admin menu
		add_action('network_admin_menu', array($this, 'init_network_menu'));

		/**
		 * Every Zamartz plugin creates its own instance of this class. The
		 * scripts, styles, notice and Ajax handlers below are shared, so they
		 * are hooked once, by the first instance. Hooking them per instance
		 * printed the localized script data once per plugin.
		 */
		if (self::$shared_hooks_added) {
			return;
		}
		self::$shared_hooks_added = true;

		//Register Zamartz common JS and CSS files everywhere, enqueue them only where they are used
		add_action('admin_enqueue_scripts', array($this, 'zamartz_enqueue_scripts'));
		add_action('admin_enqueue_scripts', array($this, 'zamartz_enqueue_styles'));
		add_action('admin_enqueue_scripts', array($this, 'add_select2_dependency_when_available'), 999);
		//The Customizer does not run admin_enqueue_scripts; Shop Page Manager draws the shared controls there
		add_action('customize_controls_enqueue_scripts', array($this, 'zamartz_enqueue_scripts'));
		add_action('customize_controls_enqueue_scripts', array($this, 'zamartz_enqueue_styles'));
		add_action('customize_controls_enqueue_scripts', array($this, 'add_select2_dependency_when_available'), 999);

		//Define global variable for multiple zamartz admin initializaion and defining notice box once
		global $is_event_tracker_display;
		//Add admin notice for event tracker
		if ($is_event_tracker_display == null) {
			$is_event_tracker_display = true;
			add_action('admin_notices', array($this, 'get_event_tracker_notice_html'));
		}

		//Event tracking notice box action
		add_action('wp_ajax_wp_zamartz_admin_event_tracker_ajax', array($this, 'wp_zamartz_admin_event_tracker_ajax'));

		//Closing a dashboard box (the review request, the paid add-ons notice)
		add_action('wp_ajax_zamartz_dismiss_dashboard_box_ajax', array($this, 'zamartz_dismiss_dashboard_box_ajax'));

		//Add ajax action to save form data
		add_action('wp_ajax_wp_zamartz_admin_general_form_data_ajax', array($this, 'save_form_data_ajax'));

		//Check permission before the license handlers of plugins released before 2.4.0 run, only when one is on the site
		Zamartz_Legacy_Compatibility::add_license_request_checks();
	}

	/**
	 * Initialize the zamartz admin menu. 
	 *
	 * @since    1.0.0
	 */
	public function init_menu()
	{
		global $admin_page_hooks, $submenu;
		$main_menu = 'zamartz-admin';
		if (empty($admin_page_hooks[$main_menu])) {
			add_menu_page(__('ZAMARTZ Admin Dashboard', 'checkout-field-visibility-for-woocommerce'), 'ZAMARTZ', get_zamartz_admin_capability(), 'zamartz-admin', array($this, 'zamartz_admin_dashboard'), $this->zamartz_url . 'assets/images/zamartz-icon-menu.png', '50');

			if (!in_array('zamartz-admin', (array) $submenu)) {
				add_submenu_page('zamartz-admin', __('Dashboard', 'checkout-field-visibility-for-woocommerce'), __('Dashboard', 'checkout-field-visibility-for-woocommerce'), get_zamartz_admin_capability(), 'zamartz-admin');
			}

			if (!in_array('zamartz-settings', (array) $submenu)) {
				add_submenu_page('zamartz-admin', __('Settings', 'checkout-field-visibility-for-woocommerce'), __('Settings', 'checkout-field-visibility-for-woocommerce'), get_zamartz_admin_capability(), 'zamartz-settings', array($this, 'zamartz_admin_settings'));
			}
			if (!in_array('zamartz-status', (array) $submenu)) {
				add_submenu_page('zamartz-admin', __('Status', 'checkout-field-visibility-for-woocommerce'), __('Status', 'checkout-field-visibility-for-woocommerce'), get_zamartz_admin_capability(), 'zamartz-status', array($this, 'zamartz_admin_status'));
			}
		}
	}

	/**
	 * Initialize the zamartz network admin menu. 
	 *
	 * @since    1.0.0
	 */
	public function init_network_menu()
	{
		global $admin_page_hooks, $submenu;
		if (empty($admin_page_hooks['zamartz-network-admin'])) {
			add_menu_page(__('ZAMARTZ Network Admin', 'checkout-field-visibility-for-woocommerce'), 'ZAMARTZ', get_zamartz_admin_capability(true), 'zamartz-network-admin', array($this, 'zamartz_network_admin_dashboard'), $this->zamartz_url . 'assets/images/zamartz-icon-menu.png', '50');
			if (!in_array('zamartz-network-admin', (array) $submenu)) {
				add_submenu_page('zamartz-network-admin', __('Dashboard', 'checkout-field-visibility-for-woocommerce'), __('Dashboard', 'checkout-field-visibility-for-woocommerce'), get_zamartz_admin_capability(true), 'zamartz-network-admin');
			}
			if (!in_array('zamartz-network-settings', (array) $submenu)) {
				add_submenu_page('zamartz-network-admin', __('Settings', 'checkout-field-visibility-for-woocommerce'), __('Settings', 'checkout-field-visibility-for-woocommerce'), get_zamartz_admin_capability(true), 'zamartz-network-settings', array($this, 'zamartz_network_admin_settings'));
			}
		}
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
		require_once $this->zamartz_path . '/class-zamartz-dashboard.php';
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
		require_once $this->zamartz_path . '/class-zamartz-settings.php';
		$zamartz_settings = new Zamartz_Settings;
		$zamartz_settings->init();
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
		require_once $this->zamartz_path . '/class-zamartz-status.php';
		$zamartz_status = new Zamartz_Status;
		$zamartz_status->init();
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
		require_once $this->zamartz_path . '/network/class-zamartz-network-dashboard.php';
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
		require_once $this->zamartz_path . '/network/class-zamartz-network-settings.php';
		$zamartz_settings = new Zamartz_Network_Settings;
		$zamartz_settings->init();
	}

	/**
	 * Save the form data of settings page
	 * 
	 * Answers with the same JSON as always (status, message, class), as text,
	 * because the shared script reads it with jQuery.parseJSON.
	 *
	 * @since    1.0.0
	 */
	public function save_form_data_ajax()
	{
		$posted_fields = get_zamartz_posted_form_data();

		$nonce_value = isset($posted_fields['zamartz_settings_nonce']) && is_string($posted_fields['zamartz_settings_nonce']) ? $posted_fields['zamartz_settings_nonce'] : '';
		$refusal_reason = get_zamartz_admin_request_refusal($nonce_value, 'zamartz-settings', is_zamartz_network_admin_request());
		if ($refusal_reason !== '') {
			echo wp_json_encode(array('status' => false, 'message' => get_zamartz_admin_refusal_message($refusal_reason)));
			wp_die();
		}
		global $wpdb;

		$option_prefix = 'wp_zamartz_admin';
		$error = false;
		$message = __('Your settings have been saved.', 'checkout-field-visibility-for-woocommerce');
		$class = 'updated inline';
		foreach ($posted_fields as $key => $data) {
			if (!is_zamartz_option_name_allowed((string) $key, $option_prefix)) {
				continue;
			}
			//The General screen has no "__remove__" fields, so the field name is the option name
			$option_name = (string) $key;
			$data = sanitize_zamartz_setting_value($data);
			$consent_before_save = get_option('wp_zamartz_admin_event_tracker');

			update_option($option_name, $data);
			if (isset($wpdb) && !empty($wpdb->last_error)) {
				$error = true;
				$message = __('There was a problem while updating the option data', 'checkout-field-visibility-for-woocommerce');
				$class = 'error inline';
				break;
			}

			//Send the activate events only when consent changes to yes, not on every save
			if ($option_name === 'wp_zamartz_admin_event_tracker' && $data === 'yes' && $consent_before_save !== 'yes') {
				send_zamartz_activation_events();
			}
		}

		echo wp_json_encode(
			array(
				'status' => !$error,
				'message' => '<p><strong>' . esc_html($message) . '</strong></p>',
				'class' => $class
			)
		);
		wp_die();
	}

	/**
	 * Whether the event sharing notice belongs on this screen for this user.
	 *
	 * Only to users with the ZAMARTZ capability, only on the ZAMARTZ screens
	 * and the Plugins screen, only while the site has not answered, and not
	 * to a user who closed it.
	 *
	 * @since    2.3.1
	 * @param    string    $screen_id    The current screen id.
	 * @return   bool
	 */
	public function should_show_event_tracker_notice($screen_id)
	{
		if (get_option('wp_zamartz_admin_event_tracker') !== false) {
			return false;
		}
		if (!current_user_can(get_zamartz_admin_capability(is_network_admin()))) {
			return false;
		}
		$screen_id = (string) $screen_id;
		if (strpos($screen_id, 'zamartz') === false && !in_array($screen_id, array('plugins', 'plugins-network'), true)) {
			return false;
		}
		return get_user_meta(get_current_user_id(), self::EVENT_TRACKER_NOTICE_DISMISSED_META_KEY, true) !== 'yes';
	}

	/**
	 * Add admin event tracker notice
	 */
	public function get_event_tracker_notice_html()
	{
		$screen = function_exists('get_current_screen') ? get_current_screen() : null;
		$screen_id = ($screen && isset($screen->id)) ? $screen->id : '';
		if (!$this->should_show_event_tracker_notice($screen_id)) {
			return;
		}
		//Text, the two buttons, then the dismiss control, each in its own space (laid out with flex in the stylesheet).
		echo '<div class="notice notice-warning zamartz-admin-tracker-notice">
				<div class="zamartz-admin-tracker-notice-text">
					<strong>' . esc_html__('Share anonymous events for ZAMARTZ plugins.', 'checkout-field-visibility-for-woocommerce') . ' <a href="' . esc_url('https://zamartz.com/privacy-policy/') . '">https://zamartz.com/privacy-policy/</a> ' . esc_html__('WordPress does not give us meaningful info so please help.', 'checkout-field-visibility-for-woocommerce') . '</strong>
				</div>
				<div class="zamartz-admin-tracker-notice-buttons">
					<button data-type="accept" type="button" class="button button-primary button-large zamartz-event-tracker-button">
						' . esc_html__('Yes Share Anonymously', 'checkout-field-visibility-for-woocommerce') . '
					</button>
					<button data-type="reject" type="button" class="button button-secondary button-large zamartz-event-tracker-button">
						' . esc_html__('No Thanks', 'checkout-field-visibility-for-woocommerce') . '
					</button>
				</div>
				<button type="button" class="notice-dismiss zamartz-admin-tracker-notice-dismiss">
					<span class="screen-reader-text">' . esc_html__('Dismiss this notice.', 'checkout-field-visibility-for-woocommerce') . '</span>
				</button>
			</div>';
	}

	/**
	 * Set the value for the admin tracker share anonmously notice
	 *
	 * btn_type "accept" saves yes and sends the activate events, "reject"
	 * saves no, "dismiss" (the notice's close button) hides the notice for
	 * this user only and leaves the site's answer unset.
	 */
	public function wp_zamartz_admin_event_tracker_ajax()
	{
		if (!is_zamartz_admin_request_allowed(get_zamartz_posted_value('zamartz_nonce'), 'zamartz-event-tracker', is_zamartz_network_admin_request())) {
			echo wp_json_encode(array('success' => false));
			wp_die();
		}
		$btn_type = sanitize_key(get_zamartz_posted_value('btn_type'));
		if ($btn_type === 'accept') {
			update_option('wp_zamartz_admin_event_tracker', 'yes');
			send_zamartz_activation_events();
		} elseif ($btn_type === 'reject') {
			update_option('wp_zamartz_admin_event_tracker', 'no');
		} elseif ($btn_type === 'dismiss') {
			update_user_meta(get_current_user_id(), self::EVENT_TRACKER_NOTICE_DISMISSED_META_KEY, 'yes');
		} else {
			echo wp_json_encode(array('success' => false));
			wp_die();
		}
		echo wp_json_encode(array('success' => true));
		wp_die();
	}

	/**
	 * Remember that this user closed one box on the ZAMARTZ dashboard.
	 *
	 * Needs the ZAMARTZ capability and the nonce "zamartz-dismiss-dashboard-box".
	 * The box key must be one of get_zamartz_dashboard_box_keys(); anything else
	 * is refused and nothing is saved. Saved per user, in the user meta
	 * zamartz_dismissed_dashboard_boxes.
	 *
	 * @since    2.4.0
	 */
	public function zamartz_dismiss_dashboard_box_ajax()
	{
		$refusal_reason = get_zamartz_admin_request_refusal(get_zamartz_posted_value('zamartz_nonce'), 'zamartz-dismiss-dashboard-box', is_zamartz_network_admin_request());
		if ($refusal_reason !== '') {
			echo wp_json_encode(array('success' => false, 'message' => get_zamartz_admin_refusal_message($refusal_reason)));
			wp_die();
		}
		if (!dismiss_zamartz_dashboard_box(sanitize_key(get_zamartz_posted_value('box_key')))) {
			echo wp_json_encode(array('success' => false, 'message' => __('That box cannot be closed.', 'checkout-field-visibility-for-woocommerce')));
			wp_die();
		}
		echo wp_json_encode(array('success' => true));
		wp_die();
	}

	/**
	 * The id of the admin screen being drawn, for deciding which files to load.
	 *
	 * @since    2.3.1
	 * @return   string
	 */
	private function get_current_screen_id()
	{
		if (function_exists('current_filter') && current_filter() === 'customize_controls_enqueue_scripts') {
			return 'customize';
		}
		$screen = function_exists('get_current_screen') ? get_current_screen() : null;
		return ($screen && isset($screen->id)) ? (string) $screen->id : '';
	}

	/**
	 * A file's version for its address: the admin version plus the file's
	 * modified time and size, so the address changes whenever the file does
	 * (WP Engine tells browsers to keep scripts and styles for a year).
	 *
	 * @since    2.3.1
	 * @param    string    $relative_path    Path inside the assets folder, such as "js/zamartz-common.js".
	 * @return   string
	 */
	private function get_asset_version($relative_path)
	{
		$file_path = $this->zamartz_path . '/assets/' . $relative_path;
		if (!is_readable($file_path)) {
			return WP_ZAMARTZ_ADMIN_VERSION;
		}
		return WP_ZAMARTZ_ADMIN_VERSION . '-' . filemtime($file_path) . '-' . filesize($file_path);
	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * The scripts are registered on every admin screen, so a released plugin
	 * whose own script lists "zamartz-admin-js" as a dependency still gets it.
	 * They are enqueued only where should_zamartz_admin_load_assets() says.
	 *
	 * @since    1.0.0
	 */
	public function zamartz_enqueue_scripts()
	{
		$zamartz_dir = $this->zamartz_url . 'assets';
		if (!wp_script_is('zamartz-admin-js', 'registered')) {
			wp_register_script(
				'zamartz-jquery-tiptip',
				$zamartz_dir . '/js/zamartz-tipTip.min.js',
				array('jquery'),
				$this->get_asset_version('js/zamartz-tipTip.min.js'),
				true
			);
			//select2 is added later, only when something (WooCommerce) provides it
			wp_register_script(
				'zamartz-admin-js',
				$zamartz_dir . '/js/zamartz-common.js',
				array('jquery', 'zamartz-jquery-tiptip'),
				$this->get_asset_version('js/zamartz-common.js'),
				true
			);
			wp_localize_script(
				'zamartz-admin-js',
				'zamartz_localized_object',
				array(
					'ajax_url' => admin_url('admin-ajax.php'),
					'is_network_admin' => is_network_admin(),
					'event_tracker_nonce' => wp_create_nonce('zamartz-event-tracker'),
					'review_nonce' => wp_create_nonce('zamartz-review-now'),
					'deactivate_nonce' => wp_create_nonce('zamartz-deactivate-plugin'),
					'dismiss_box_nonce' => wp_create_nonce('zamartz-dismiss-dashboard-box'),
					'box_closed_message' => __('Box closed.', 'checkout-field-visibility-for-woocommerce'),
					'box_close_failed_message' => __('The box could not be closed. Please try again.', 'checkout-field-visibility-for-woocommerce'),
					//License buttons and Status & Debug, when the request fails or its answer cannot be read (since 2.4.2)
					'request_failed_message' => __('The request could not be completed. Try again.', 'checkout-field-visibility-for-woocommerce'),
					//The rule set delete guard (since 2.4.2; was typed into the script in English)
					'last_rule_set_message' => __('Error: One rule set must be active. If there are no rulesets deactivate section or set a rule that would not happen in normal use.', 'checkout-field-visibility-for-woocommerce'),
				)
			);
		}
		if (should_zamartz_admin_load_assets($this->get_current_screen_id())) {
			wp_enqueue_script('zamartz-admin-js');
		}
	}

	/**
	 * Make the shared script load after select2 when WooCommerce (or anything
	 * else) has registered it, without making the script depend on it. With a
	 * hard dependency, WordPress dropped the whole script on sites without
	 * select2, including the deactivation pop-up on the Plugins screen.
	 *
	 * @since    2.3.1
	 */
	public function add_select2_dependency_when_available()
	{
		if (!wp_script_is('select2', 'registered')) {
			return;
		}
		$registered_script = wp_scripts()->query('zamartz-admin-js', 'registered');
		if ($registered_script && !in_array('select2', $registered_script->deps, true)) {
			$registered_script->deps[] = 'select2';
		}
	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function zamartz_enqueue_styles()
	{
		$zamartz_dir = $this->zamartz_url . 'assets';
		wp_register_style(
			'zamartz-tiptip-css',
			$zamartz_dir . '/css/zamartz-tipTip.css',
			array(),
			$this->get_asset_version('css/zamartz-tipTip.css'),
			'all'
		);
		wp_register_style(
			'zamartz-admin-css',
			$zamartz_dir . '/css/zamartz-common.css',
			array(),
			$this->get_asset_version('css/zamartz-common.css'),
			'all'
		);
		if (should_zamartz_admin_load_assets($this->get_current_screen_id())) {
			wp_enqueue_style('zamartz-tiptip-css');
			wp_enqueue_style('zamartz-admin-css');
		}
	}
}
