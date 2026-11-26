<?php
/**
 * The core plugin class.
 *
 * @link       https://zamartz.com
 * @since      1.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/includes
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-woo-checkout-vis-fields-ruleset-options.php';
require_once __DIR__ . '/class-woo-checkout-vis-fields-rule-evaluator.php';

/**
 * Holds the plugin's names and paths, checks what it needs, and loads its parts.
 *
 * The free plugin is complete in itself: one rule set for billing fields and
 * one for shipping fields, each with an order total condition, applied on the
 * classic checkout and the Checkout block. A separate paid add-on, from
 * zamartz.com, adds to it through the filters documented in
 * Woo_Checkout_Vis_Fields_Rule_Evaluator and Woo_Checkout_Vis_Fields_Ruleset_Form.
 *
 * @since      1.0.0
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/includes
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Wp_Woo_Checkout_Vis_Fields {

	/**
	 * The version of the shared Zamartz admin in admin/zamartz. Must equal its WP_ZAMARTZ_ADMIN_VERSION.
	 *
	 * Each part stays one digit, because older plugins compare versions as text.
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const BUNDLED_ZAMARTZ_ADMIN_VERSION = '2.4.4';

	/**
	 * The paid add-on's product page on zamartz.com (the plugin's own Plugin URI since version 1).
	 *
	 * @since 4.0.0
	 * @var string
	 */
	const PAID_ADD_ON_PRODUCT_URL = 'https://zamartz.com/product/checkout-field-visibility-for-woocommerce/';

	/**
	 * Prefix of every option this plugin owns. The shared admin uses it to tell plugins apart.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public $plugin_input_prefix = 'woo_checkout_';

	/**
	 * The plugin's folder name.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public $plugin_name;

	/**
	 * The plugin's name as people see it.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public $plugin_display_name = 'Checkout Field Visibility for eCommerce';

	/**
	 * The plugin version.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public $version;

	/**
	 * The paid add-on's product page on zamartz.com.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public $zamartz_plugin_url = self::PAID_ADD_ON_PRODUCT_URL;

	/**
	 * Paths and addresses inside the plugin.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	public $plugin_url = array();

	/**
	 * The one rules engine of this request, shared by the classic checkout and the Checkout block.
	 *
	 * @since 4.0.0
	 * @var Woo_Checkout_Vis_Fields_Rule_Evaluator|null
	 */
	private $rule_evaluator = null;

	/**
	 * Whether the plugin's parts loaded in this request.
	 *
	 * @since 4.0.0
	 * @var bool
	 */
	private static $is_loaded = false;

	/**
	 * Problems found when the plugin started, shown as an admin notice.
	 *
	 * @since 4.0.0
	 * @var string[]
	 */
	private $error_messages = array();

	/**
	 * The plugin this one replaced, which must not run at the same time.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $legacy_plugin_path = 'woohide-hide-billing-fields/woocommerce-hide-billing-fields.php';

	/**
	 * WooCommerce's plugin file.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $woocommerce_plugin_path = 'woocommerce/woocommerce.php';

	/**
	 * The running plugin, made by start(). Kept here so the plugin creates no global variable.
	 *
	 * @since 4.0.2
	 * @var Wp_Woo_Checkout_Vis_Fields|null
	 */
	private static $running_instance = null;

	/**
	 * Start the plugin once and return it (the main file calls this).
	 *
	 * @since  4.0.2
	 * @return Wp_Woo_Checkout_Vis_Fields
	 */
	public static function start() {
		if ( null === self::$running_instance ) {
			self::$running_instance = new self();
		}
		return self::$running_instance;
	}

	/**
	 * The running plugin, or null before it started.
	 *
	 * @since  4.0.2
	 * @return Wp_Woo_Checkout_Vis_Fields|null
	 */
	public static function get_running_instance() {
		return self::$running_instance;
	}

	/**
	 * Set the plugin up and register its hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->version     = WP_WOO_CHECKOUT_VIS_FIELDS_VERSION;
		$this->plugin_name = WP_WOO_CHECKOUT_VIS_FIELDS_DIR_SLUG;
		$this->set_plugin_url();

		add_action( 'before_woocommerce_init', array( $this, 'declare_woocommerce_compatibility' ) );

		$this->check_dependencies();

		// Announce this plugin's copy of the shared admin, then load the newest copy.
		add_action( 'plugins_loaded', array( $this, 'set_zamartz_admin_version' ), 11 );
		add_action( 'plugins_loaded', array( $this, 'load_plugin_parts' ), 13 );

		if ( ! empty( $this->error_messages ) ) {
			add_action( is_network_admin() ? 'network_admin_notices' : 'admin_notices', array( $this, 'render_error_message' ) );
			return;
		}

		add_filter( 'plugin_action_links_' . $this->plugin_url['base_plugin_name'], array( $this, 'plugin_settings_link' ) );
	}

	/**
	 * Store the paths and addresses inside the plugin.
	 *
	 * @since 1.0.0
	 */
	private function set_plugin_url() {
		$this->plugin_url['base_plugin_name'] = WP_WOO_CHECKOUT_VIS_FIELDS_DIR_FILE_SLUG;
		$this->plugin_url['base_plugin_path'] = plugin_dir_path( __DIR__ );
		$this->plugin_url['base_url']         = plugins_url( $this->plugin_name );
		$this->plugin_url['public_path']      = $this->plugin_url['base_plugin_path'] . 'public';
		$this->plugin_url['admin_path']       = $this->plugin_url['base_plugin_path'] . 'admin';
		$this->plugin_url['admin_image_path'] = $this->plugin_url['admin_path'] . '/images';
		$this->plugin_url['image_url']        = $this->plugin_url['base_url'] . '/admin/images';
		$this->plugin_url['includes_path']    = $this->plugin_url['base_plugin_path'] . 'includes';
	}

	/**
	 * The address of this plugin's settings screen (the billing rule set).
	 *
	 * @since  4.0.0
	 * @return string
	 */
	public function get_settings_address() {
		return admin_url( 'admin.php?page=wc-settings&tab=billing_field_visibility' );
	}

	/**
	 * Add a Settings link to the plugin's row on the Plugins screen.
	 *
	 * It goes to the WooCommerce settings tab, which administrators and shop managers can both open.
	 *
	 * @since 1.0.0
	 * @param  array $links The row's links.
	 * @return array
	 */
	public function plugin_settings_link( $links ) {
		$settings_link = '<a href="' . esc_url( $this->get_settings_address() ) . '">' . esc_html__( 'Settings', 'checkout-field-visibility-for-woocommerce' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Tell WooCommerce which of its features this plugin works with.
	 *
	 * The plugin never reads or writes orders through the posts table, so it
	 * works with order storage in custom tables, and it supports the Checkout block.
	 *
	 * @since 4.0.0
	 */
	public function declare_woocommerce_compatibility() {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WP_WOO_CHECKOUT_VIS_FIELDS_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WP_WOO_CHECKOUT_VIS_FIELDS_FILE, true );
	}

	/**
	 * Whether a plugin is active for the current site (or network-wide).
	 *
	 * @since 1.0.0
	 * @param  string $plugin_to_test The plugin's folder and main file.
	 * @return bool
	 */
	public function is_plugin_active_for_blog( $plugin_to_test ) {
		if ( is_multisite() ) {
			$network_plugins = get_site_option( 'active_sitewide_plugins' );
			if ( is_array( $network_plugins ) && isset( $network_plugins[ $plugin_to_test ] ) ) {
				return true;
			}
			if ( is_network_admin() ) {
				return false;
			}
		}
		$active_plugins = get_option( 'active_plugins' );
		return is_array( $active_plugins ) && in_array( $plugin_to_test, $active_plugins, true );
	}

	/**
	 * Check that WooCommerce is active and the replaced legacy plugin is not.
	 *
	 * Either problem gives an admin notice, and the plugin switches itself off.
	 *
	 * @since 1.0.0
	 */
	public function check_dependencies() {
		$is_deactivate = false;

		if ( ! is_network_admin() && ! $this->is_plugin_active_for_blog( $this->woocommerce_plugin_path ) ) {
			$is_deactivate          = true;
			$this->error_messages[] = 'woocommerce_missing';
		}

		if ( $this->is_plugin_active_for_blog( $this->legacy_plugin_path ) ) {
			$is_deactivate          = true;
			$this->error_messages[] = 'legacy_plugin_active';
		}

		if ( $is_deactivate ) {
			add_action( 'admin_init', array( $this, 'deactivate_self' ) );
		}
	}

	/**
	 * Show the problems found when the plugin started. Translated here, when the notice is drawn.
	 *
	 * @since 1.0.0
	 */
	public function render_error_message() {
		if ( empty( $this->error_messages ) ) {
			return;
		}
		echo '<div class="notice notice-error">';
		foreach ( $this->error_messages as $problem ) {
			echo '<p>';
			if ( 'woocommerce_missing' === $problem ) {
				echo wp_kses(
					sprintf(
						/* translators: 1: this plugin's name, 2: link to WooCommerce. */
						__( '%1$s needs %2$s to be installed and active.', 'checkout-field-visibility-for-woocommerce' ),
						esc_html( $this->plugin_display_name ),
						'<a href="https://wordpress.org/plugins/woocommerce/">WooCommerce</a>'
					),
					array( 'a' => array( 'href' => array() ) )
				);
			} else {
				echo esc_html(
					sprintf(
						/* translators: %s: this plugin's name. */
						__( 'The older WooCommerce Hide Billing Fields plugin is active. Deactivate it to use %s.', 'checkout-field-visibility-for-woocommerce' ),
						$this->plugin_display_name
					)
				);
			}
			echo '</p>';
		}
		echo '</div>';
	}

	/**
	 * Switch this plugin off.
	 *
	 * @since 1.0.0
	 */
	public function deactivate_self() {
		deactivate_plugins( $this->plugin_url['base_plugin_name'], false, is_network_admin() );
	}

	/**
	 * Add this plugin's copy of the shared admin to the list of copies.
	 *
	 * @since 1.0.0
	 */
	public function set_zamartz_admin_version() {
		global $zamartz_admin_version;
		if ( ! is_array( $zamartz_admin_version ) ) {
			$zamartz_admin_version = array();
		}
		$zamartz_admin_version[ $this->plugin_input_prefix ] = array(
			'version' => self::BUNDLED_ZAMARTZ_ADMIN_VERSION,
			'path'    => $this->plugin_url['admin_path'] . '/zamartz/class-wp-woo-main-zamartz-admin.php',
		);
	}

	/**
	 * The main file of the newest copy of the shared admin that a plugin announced.
	 *
	 * @since  1.0.0
	 * @return string '' when no copy was announced.
	 */
	public function get_zamartz_admin_path() {
		global $zamartz_admin_version;
		$newest_version = '0.0.0';
		$newest_path    = '';
		foreach ( (array) $zamartz_admin_version as $copy ) {
			if ( ! is_array( $copy ) || empty( $copy['path'] ) || ! isset( $copy['version'] ) ) {
				continue;
			}
			if ( version_compare( (string) $copy['version'], $newest_version, '>' ) ) {
				$newest_version = (string) $copy['version'];
				$newest_path    = (string) $copy['path'];
			}
		}
		return $newest_path;
	}

	/**
	 * The one rules engine of this request.
	 *
	 * @since  4.0.0
	 * @return Woo_Checkout_Vis_Fields_Rule_Evaluator
	 */
	public function get_rule_evaluator() {
		if ( null === $this->rule_evaluator ) {
			$this->rule_evaluator = Woo_Checkout_Vis_Fields_Rule_Evaluator::get_shared();
		}
		return $this->rule_evaluator;
	}

	/**
	 * Load the parts of the plugin: checkout everywhere it can run (pages, wc-ajax and the Store API), the admin screens in the admin.
	 *
	 * @since 4.0.0
	 */
	public function load_plugin_parts() {
		if ( ! empty( $this->error_messages ) ) {
			return;
		}

		require_once $this->plugin_url['public_path'] . '/class-woo-checkout-vis-fields-blocks.php';
		require_once $this->plugin_url['public_path'] . '/class-woo-checkout-vis-fields-front.php';
		new Woo_Checkout_Visibility_Front( $this );
		new Woo_Checkout_Vis_Fields_Blocks( $this );

		if ( is_admin() ) {
			$this->load_admin();
		}

		self::$is_loaded = true;
		/**
		 * Fires once the free plugin's parts are loaded (WooCommerce is active, no legacy
		 * plugin blocks it). The paid add-on starts only after this. In the admin, the
		 * shared ZAMARTZ admin has loaded by now.
		 *
		 * @since 4.0.0
		 * @param Wp_Woo_Checkout_Vis_Fields $core The core plugin object.
		 */
		do_action( 'woo_checkout_vis_fields_loaded', $this );
	}

	/**
	 * Whether the plugin's parts loaded in this request (see load_plugin_parts()).
	 *
	 * @since  4.0.0
	 * @return bool
	 */
	public static function is_loaded() {
		return self::$is_loaded;
	}

	/**
	 * Load the newest shared admin and this plugin's settings, status and notices.
	 *
	 * @since 4.0.0
	 */
	private function load_admin() {
		require_once $this->plugin_url['admin_path'] . '/class-woo-checkout-vis-fields-upgrade-notices.php';
		new Woo_Checkout_Vis_Fields_Upgrade_Notices( $this );

		$zamartz_admin_path = $this->get_zamartz_admin_path();
		if ( '' === $zamartz_admin_path || ! file_exists( $zamartz_admin_path ) ) {
			return;
		}
		if ( ! class_exists( 'Wp_Woo_Main_Zamartz_Admin' ) ) {
			require_once $zamartz_admin_path;
		}
		if ( ! class_exists( 'Wp_Woo_Main_Zamartz_Admin' ) ) {
			return;
		}
		new Wp_Woo_Main_Zamartz_Admin(
			array(
				'plugin_url'  => $this->plugin_url,
				'plugin_name' => $this->plugin_name,
			)
		);

		require_once $this->plugin_url['admin_path'] . '/class-woo-checkout-vis-fields-ruleset-form.php';
		require_once $this->plugin_url['admin_path'] . '/class-wp-checkout-vis-fields-woo-settings.php';
		require_once $this->plugin_url['admin_path'] . '/class-zamartz-admin-status.php';
		new Woo_Checkout_Visibility_Settings( $this );
		new Woo_Checkout_Admin_Status( $this );
	}

	/**
	 * Runs when the plugin is activated: an "activate" event, only if the site owner agreed to share them.
	 *
	 * The shared admin's sender checks that consent itself and does not wait for an answer.
	 *
	 * @since 4.0.0
	 */
	public static function activate() {
		if ( ! function_exists( 'send_zamartz_tracker_request' ) ) {
			require_once dirname( __DIR__ ) . '/admin/zamartz/helper/core-zamartz-functions.php';
		}
		send_zamartz_tracker_request(
			array(
				'ec' => WP_WOO_CHECKOUT_VIS_FIELDS_DIR_SLUG,
				'ea' => 'activate',
				'el' => 'plugin_activated',
			)
		);
	}

	/**
	 * The plugin's folder name.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * The plugin version.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	public function get_version() {
		return $this->version;
	}

	/**
	 * The version to put on an enqueued file: the plugin version, the file's change time and its size.
	 *
	 * A file's address changes whenever the file does, so a browser never keeps an old copy.
	 *
	 * @since  4.0.0
	 * @param  string $file_path Full path to the file.
	 * @return string
	 */
	public static function get_file_version( $file_path ) {
		$version = defined( 'WP_WOO_CHECKOUT_VIS_FIELDS_VERSION' ) ? WP_WOO_CHECKOUT_VIS_FIELDS_VERSION : '';
		if ( ! is_readable( $file_path ) ) {
			return $version;
		}
		return $version . '-' . filemtime( $file_path ) . '-' . filesize( $file_path );
	}
}
