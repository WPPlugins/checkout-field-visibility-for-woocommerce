<?php

/**
 * The class is responsible for adding sections inside the WooCommerce settings page.
 *
 * @link       https://zamartz.com
 * @since      1.0.0
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 */

/**
 * WooCommerce settings specific functionality of the plugin.
 *
 * Defines the settings for Zamartz admin settings, add-on tab
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Woo_Checkout_Admin_Settings_Addons
{

    /**
     * Incorporate the trait functionalities for Zamartz General in this class
     * @see     zamartz/helper/trait-zamartz-general.php
     * 
     * Incorporate the trait functionalities for HTML template in this class
     * @see     zamartz/helper/trait-zamartz-html-template.php
     * 
     * Incorporate the trait functionalities for API methods in this class
     * @see     zamartz/helper/trait-zamartz-api-methods.php
     */
    use Zamartz_General, Zamartz_HTML_Template, Zamartz_API_Methods;

    /**
     * Loop order defining which accordion should be given priority with open/close state
     * 
     *
     * @since    1.0.0
     * @access   protected
     * @var      array    $loop_order    The loop number of each section.
     */
    protected $loop_order;

    /**
     * The purchase URL of the current plugin on Zamartz marketplace
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $zamartz_plugin_url    Stores the Zamartz marketplace plugin URL
     */
    public $zamartz_plugin_url;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     */
    public function __construct($woo_checkout_settings_instance)
    {
        //Define plugin paramters
        $this->set_plugin_data($woo_checkout_settings_instance);

        //Define plugin data
        $this->zamartz_plugin_url = $woo_checkout_settings_instance->zamartz_plugin_url;
        
        if (is_multisite()) {
            $blog_id = get_current_blog_id();
            $this->is_cron_log = get_blog_option($blog_id, 'woo_checkout_cron_log');
        } else {
            $this->is_cron_log = get_option('woo_checkout_cron_log');
        }
        $this->api_license_key = get_option('woo_checkout_api_license_key');

        //Set accordion loop number
        $this->set_accordion_loop_order();

        //Content display settings for add-ons page
        add_action('zamartz_admin_addon_settings', array($this, 'get_addon_settings'), 10, 1);

        //Content display settings for add-ons page
        add_action('zamartz_admin_addon_information', array($this, 'get_addon_information'), 10, 1);

        //Add filter to add/remove sub-navigation for each tab
        add_filter('woo_checkout_settings_subnav', array($this, 'get_section_tab_settings'), 10, 1);

        //Add filter to add/remove sub-navigation for each tab
        add_filter('zamartz_dashboard_accordion_settings', array($this, 'get_dashboard_settings'), 10, 1);

        //Add filter to add/remove sub-navigation for each tab
        add_filter('zamartz_dashboard_accordion_information', array($this, 'get_dashboard_information'), 10, 1);

        //Add ajax action to save form data
        add_action('wp_ajax_woo_checkout_zamartz_form_data_ajax', array($this, 'save_form_data_ajax'));

        //Add ajax action to activate/deactivate plugin
        add_action('wp_ajax_woo_checkout_activate_ajax', array($this, 'set_api_license_key_ajax'));

        //Add ajax action to activate/deactivate plugin
        add_action('wp_ajax_zamartz_clear_api_credentials_ajax', array($this, 'clear_api_credentials_ajax'));

        //Add ajax action to activate/deactivate plugin
        add_action('wp_ajax_woo_checkout_import_settings_ajax', array($this, 'set_import_settings_ajax'));

        //Add ajax to get plugin status
        add_action('wp_ajax_woo_checkout_get_api_status_ajax', array($this, 'get_api_status_ajax'));

        //Create twice monthly cron schedule
        add_filter('cron_schedules', array($this, 'zamartz_interval_twice_monthly'));

        //Run the API cron scheduler handler twice a month to check for API handshake
        add_action('zamartz_api_cron_schedule_twice_monthly', array($this, 'woo_checkout_api_cron_schedule_handler'));

        //Run the API cron scheduler handler weekly for disabling API paid features (if needed)
        add_action('zamartz_api_cron_schedule_admin_notice', array($this, 'woo_checkout_disable_paid_features'));

        //Create weekly cron schedule
        add_filter('cron_schedules', array($this, 'woo_checkout_interval_weekly'));

        //Add admin notice if any
        add_action('admin_notices', array($this, 'zamartz_api_admin_notice'));
    }

    /**
     * Get zamartz dasboard add-on accordion settings
     * 
     * @since    1.0.0
     */
    public function get_dashboard_information($dashboard_information)
    {
        $dashboard_information = array(
            'title' => __('Dashboard', "wp-checkout-vis-fields-woo"),
            'description' => __("This dashboard will show all of the most recent update and activity for the ZAMARTZ family of Wordpress extensions.", "wp-checkout-vis-fields-woo")
        );
        return $dashboard_information;
    }

    /**
     * Get zamartz dasboard add-on accordion settings
     * 
     * @since    1.0.0
     */
    public function get_dashboard_settings($table_row_data)
    {
        $addon_settings_link = admin_url() . 'admin.php?page=zamartz-settings&tab=addons';
        $image_url = '<a href="' . $addon_settings_link . '">
                        <img title="' . $this->plugin_display_name . '" alt="Thumbnail for ' . $this->plugin_display_name . ', click for settings" src="' . $this->plugin_url['image_url'] . '/dashboard-default.png">
                        </a>';
        $feed_title = '<a alt="Title for ' . $this->plugin_display_name . ', click for settings" href="' . $addon_settings_link . '">' . $this->plugin_display_name . '</a>';
        $table_row_data[] = array(
            'data' => array(
                $image_url,
                '<p class="feed-item-title">' . $feed_title . '</p>
                 <p tabindex="0">Some description</p>',
            ),
            'row_class' => 'feed-row-content',
        );

        return $table_row_data;
    }

    /**
     * Get list to populate section navigation link
     * 
     * @since    1.0.0
     */
    public function get_section_tab_settings($current_tab)
    {
        if ($current_tab == 'addons') {
            $section['woo_checkout_field_visibility'] = __($this->plugin_display_name, "wp-checkout-vis-fields-woo");
            return $section;
        }
    }

    /**
     * Add-on settings for zamartz admin
     * 
     * @since   1.0.0
     */
    public function get_addon_settings($addon_settings)
    {
        //Get get_functionality settings
        $content_array['column_array'][] = $this->get_functionality_settings();

        //Get license settings
        $content_array['column_array'][] = $this->get_license_settings();

        //Check if woo checkout plugin is paid
        if ($this->plugin_api_version !== 'Free') {
            //Get advanced settings
            $content_array['column_array'][] = $this->get_advanced_settings();
        }

        //Define page structure
        $content_array['page_structure'] = array(
            'desktop_span' => '75',
            'mobile_span' => '100',
        );

        $addon_settings[] = $content_array;

        //Get sidebar settings
        $addon_settings[] = $this->get_sidebar_settings();

        return $addon_settings;
    }

    /**
     * Add-on information for zamartz admin
     * 
     * @since   1.0.0
     */
    public function get_addon_information($addon_information)
    {
        $addon_information = array(
            'title' => $this->plugin_display_name,
            'description' => __("These Add-Ons provide functionality to existing Wordpress functionality or other extensions and plugins", "wp-checkout-vis-fields-woo")
        );
        return $addon_information;
    }

    /**
     * Functionality settings inside the add-on tab
     */
    public function get_functionality_settings()
    {
        //Define accordion settings
        $accordion_settings = array(
            'type' => 'form_table',
            'is_delete' => false,
            'accordion_class' => 'woo-checkout-addon-settings',
            'accordion_loop' => $this->loop_order['zamartz_functionality_settings'],
            'form_section_data' => array(
                'linked_class' => 'woo-checkout-addon-settings'
            ),
            'title' => __("Functionality", "wp-checkout-vis-fields-woo")
        );

        $hide_shipping_fields_toggle = get_option('woo_checkout_hide_shipping_fields_toggle');
        $hide_billing_fields_toggle = get_option('woo_checkout_hide_billing_fields_toggle');
        $results_returned = get_option('woo_checkout_results_returned');

        //Define table data
        $table_section_array = array(
            array(
                'title' =>  __("Hide Shipping Fields", "wp-checkout-vis-fields-woo"),
                'tooltip_desc' =>  __("This option will enable or disable the 'Hide Shipping Fields' section of the Add-On in the WooCommerce Settings", "wp-checkout-vis-fields-woo"),
                'type' => 'toggle_switch',
                'option_settings' => array(
                    'name' => "woo_checkout_hide_shipping_fields_toggle",
                ),
                'input_value' => $hide_shipping_fields_toggle,
                'additional_content' => '
                    <div class="additional-content">
                        <a href="' . admin_url() . 'admin.php?page=wc-settings&tab=shipping&section=shipping_field_visibility' . '">
                        ' . __("Configure shipping fields", "wp-checkout-vis-fields-woo") . '
                        </a>
                    </div>'
            ),
            array(
                'title' =>  __("Hide Billing Fields", "wp-checkout-vis-fields-woo"),
                'tooltip_desc' =>  __("This option will enable or disable the 'Hide Billing Fields' section of the Add-On in the WooCommerce Settings", "wp-checkout-vis-fields-woo"),
                'type' => 'toggle_switch',
                'option_settings' => array(
                    'name' => "woo_checkout_hide_billing_fields_toggle",
                ),
                'input_value' => $hide_billing_fields_toggle,
                'additional_content' => '
                    <div class="additional-content">
                        <a href="' . admin_url() . 'admin.php?page=wc-settings&tab=billing_field_visibility' . '">
                        ' . __("Configure billing fields", "wp-checkout-vis-fields-woo") . '
                        </a>
                    </div>'
            ),
            array(
                'title' =>  __("Results returned", "wp-checkout-vis-fields-woo"),
                'tooltip_desc' => __("This will set the number of results returned in any dynamic search fields before the first pagination takes effect. Such as a category dropdown.", "wp-checkout-vis-fields-woo"),
                'type' => 'input_number',
                'option_settings' => array(
                    'name' => "woo_checkout_results_returned",
                    'min' => 7
                ),
                'input_value' => $results_returned
            ),
        );

        //Define table parameters
        $table_params = array(
            'form_data' => [],
            'section_type' => 'zamartz_functionality_settings',
        );

        return array(
            'accordion_settings' => $accordion_settings,
            'table_section_array' => $table_section_array,
            'table_params' => $table_params,
        );
    }

    /**
     * License settings inside the add-on tab
     */
    public function get_license_settings()
    {
        //Define accordion settings
        $accordion_settings = array(
            'type' => 'form_table',
            'is_delete' => false,
            'accordion_class' => 'woo-checkout-addon-settings',
            'accordion_loop' => $this->loop_order['zamartz_license_settings'],
            'form_section_data' => array(
                'linked_class' => 'woo-checkout-addon-settings'
            ),
            'title' => __("Activation", "wp-checkout-vis-fields-woo")
        );

        $api_license_key = $this->api_license_key;
        $api_password = get_option('woo_checkout_api_password');
        $api_product_id = get_option('woo_checkout_api_product_id');
        $purchase_emails = get_option('woo_checkout_api_purchase_emails');

        $api_get_response = get_option('woo_checkout_api_get_response');
        if (!empty($api_license_key) && !empty($api_get_response) && isset($api_get_response->activated) && $api_get_response->activated === true) {
            $activate_btn_text = __("Deactivate API Key", "wp-checkout-vis-fields-woo");
            $activate_btn_class = 'woo-checkout-enable';
            $activate_btn_type = 'deactivation';
            $read_only = true;
        } else {
            $activate_btn_text = __("Activate API Key", "wp-checkout-vis-fields-woo");
            $activate_btn_class = 'woo-checkout-disable';
            $activate_btn_type = 'activation';
            $read_only = false;
        }

        //Define table data
        $table_section_array = array(
            array(
                'title' =>  __("API License Key", "wp-checkout-vis-fields-woo"),
                'tooltip_desc' =>  __("Enter the license key that was provided in your email or 'my-account' for your paid purchase.", "wp-checkout-vis-fields-woo"),
                'type' => 'input_text',
                'option_settings' => array(
                    'name' => "woo_checkout_api_license_key",
                    'read_only' => $read_only
                ),
                'input_value' => $api_license_key,
            ),
            array(
                'title' =>  __("API Password", "wp-checkout-vis-fields-woo"),
                'tooltip_desc' =>  __("Enter a password unique to this activation to create a unique handshake and prevent unauthorized use of your key or unauthorized activations.", "wp-checkout-vis-fields-woo"),
                'type' => 'input_password',
                'option_settings' => array(
                    'name' => "woo_checkout_api_password",
                    'read_only' => $read_only
                ),
                'input_value' => $api_password,
            ),
            array(
                'title' =>  __("Product ID", "wp-checkout-vis-fields-woo"),
                'tooltip_desc' =>  __("Endter a product ID unique to this activation.", "wp-checkout-vis-fields-woo"),
                'type' => 'input_text',
                'option_settings' => array(
                    'name' => "woo_checkout_api_product_id",
                    'read_only' => $read_only
                ),
                'input_value' => $api_product_id,
            ),
            array(
                'title' =>  __("Purchase Emails", "wp-checkout-vis-fields-woo"),
                'tooltip_desc' =>  __("Enter the email used to purchase the paid version of the plugin. This is also you account email if you registered an account.", "wp-checkout-vis-fields-woo"),
                'type' => 'input_text',
                'option_settings' => array(
                    'name' => "woo_checkout_api_purchase_emails",
                    'read_only' => $read_only
                ),
                'input_value' => $purchase_emails,
            ),
            array(
                'section_class' => 'woo-checkout-bordered',
                'type' => 'button',
                'option_settings' => array(
                    'class' => $activate_btn_class,
                    'is_spinner_dashicon' => true,
                    'wrapper' => array(
                        'class' => 'woo-checkout-full-width-row woo-checkout-enable-disable-api'
                    ),
                    'data-params' => array(
                        'type'  => $activate_btn_type,
                    ),
                ),
                'input_value' => $activate_btn_text,
            ),
        );

        //Define table parameters
        $table_params = array(
            'form_data' => [],
            'section_type' => 'zamartz_license_settings',
        );

        return array(
            'accordion_settings' => $accordion_settings,
            'table_section_array' => $table_section_array,
            'table_params' => $table_params,
        );
    }

    /**
     * Advanced settings inside the add-on tab
     */
    public function get_advanced_settings()
    {
        //Define accordion settings
        $accordion_settings = array(
            'type' => 'form_table',
            'is_delete' => false,
            'accordion_class' => 'woo-checkout-addon-settings',
            'accordion_loop' => $this->loop_order['zamartz_advanced_settings'],
            'form_section_data' => array(
                'linked_class' => 'woo-checkout-addon-settings'
            ),
            'title' => __("Advanced", "wp-checkout-vis-fields-woo")
        );

        //Define table data
        $content = '
        <p tabindex="0"><strong>Legacy Add-On Import</strong></p>
        <p tabindex="0">
            Use this button to import settings from WooCommerce Hide Billing Fields. 
            This will always override Rule Set #1.
        </p>
        ';
        $table_section_array = array(
            array(
                'section_class' => 'woo-checkout-table-content',
                'additional_content' => $content
            ),
            array(
                'type' => 'button',
                'option_settings' => array(
                    'class' => '',
                    'is_spinner_dashicon' => true,
                    'wrapper' => array(
                        'class' => 'woo-checkout-full-width-row woo-checkout-import-settings'
                    ),
                ),
                'input_value' => 'Import Settings',
            ),
        );

        //Define table parameters
        $table_params = array(
            'form_data' => [],
            'section_type' => 'zamartz_advanced_settings',
        );

        return array(
            'accordion_settings' => $accordion_settings,
            'table_section_array' => $table_section_array,
            'table_params' => $table_params,
        );
    }

    /**
     * Generates the sidebar for Add-on settings
     *
     * @since   1.0.0
     */
    public function get_sidebar_settings()
    {
        //Define type of accordion with relevant information
        $accordion_settings = array(
            'type' => 'save_footer',
            'accordion_class' => 'woo-checkout-accordion-sidebar',
            'form_section_data' => array(
                'toggle' => 'affix'
            ),
            'title' => __("WooCheckout Field Visibility Settings", "wp-checkout-vis-fields-woo")
        );

        //Define data to display inside the accordion
        $table_section_array =
            array(
                'row_data' => array(
                    array(
                        'data' => array(
                            __("Version", "wp-checkout-vis-fields-woo"),
                            $this->plugin_api_version
                        ),
                        'row_id' => 'woo-checkout-plugin-api-version',
                        'tabindex' => 0
                    ),
                    array(
                        'data' => array(
                            __("Authorization", "wp-checkout-vis-fields-woo"),
                            $this->plugin_api_authorization
                        ),
                        'row_id' => 'woo-checkout-plugin-api-authorization',
                        'tabindex' => 0
                    ),
                ),
                'row_footer' => array(
                    'is_link' => array(
                        'link' => 'javascript:void(0)',
                        'title' => __("Status & Debug", "wp-checkout-vis-fields-woo"),
                        'id' => 'woo-checkout-status-debug',
                        'is_spinner_dashicon' => true,
                        'class' => ''
                    ),
                    'is_button' => array(
                        'name' => 'save',
                        'type' => 'submit',
                        'action' => 'woo_checkout_zamartz_form_data_ajax',
                        'class' => 'button button-primary button-large',
                        'value' => __("Save changes", "wp-checkout-vis-fields-woo"),
                    )
                ),
                'nonce' => wp_nonce_field('woo-checkout-settings', 'woo_checkout_settings_nonce')
            );

        //Define page structure
        $page_structure = array(
            'desktop_span' => '25',
            'mobile_span' => '100',
        );

        return array(
            'accordion_settings' => $accordion_settings,
            'table_section_array' => $table_section_array,
            'page_structure' => $page_structure,
        );
    }

    /**
     * Set the accordion loop order variable based on GET input in url
     * 
     * @since   1.0.0
     */
    public function set_accordion_loop_order()
    {
        $accordion = filter_input(INPUT_GET, 'accordion', FILTER_SANITIZE_STRING);
        switch ($accordion) {
            case 'license':
                $this->loop_order = array(
                    'zamartz_functionality_settings' => 2,
                    'zamartz_license_settings' => 1,
                    'zamartz_advanced_settings' => 3
                );
                break;
            case 'advanced':
                $this->loop_order = array(
                    'zamartz_functionality_settings' => 2,
                    'zamartz_license_settings' => 3,
                    'zamartz_advanced_settings' => 1
                );
                break;
            default:
                $this->loop_order = array(
                    'zamartz_functionality_settings' => 1,
                    'zamartz_license_settings' => 2,
                    'zamartz_advanced_settings' => 3
                );
                break;
        }
    }

    /**
     * Save the form data of settings page
     * 
     * @since    1.0.0
     */
    public function save_form_data_ajax()
    {
        $form_data = filter_input(INPUT_POST, 'form_data', FILTER_SANITIZE_STRING);
        parse_str($form_data, $postArray);

        if (!wp_verify_nonce(wp_unslash($postArray['woo_checkout_settings_nonce']), 'woo-checkout-settings')) {
            echo json_encode(array('status' => false, 'message' => __('Nonce could not be verified!')));
        }
        global $wpdb;

        $error = false;
        $message = 'Your settings have been saved.';
        $class = 'updated inline';


        foreach ($postArray as $key => $data) {
            if (empty($key) || strpos($key, "woo_checkout") === false || $key == 'woo_checkout_settings_nonce') {
                continue;
            }

            update_option($key, $data);
            if (!empty($wpdb->last_error)) {
                $error = true;
                $message = 'There was a problem while updating the option data';
                $class = 'error inline';
                break;
            }
        }

        echo json_encode(
            array(
                'status' => !$error,
                'message' => '<p><strong>' . $message . '</strong></p>',
                'class' => $class
            )
        );
        die();
    }

    /**
     * Functionality to test API key and email and activate plugin full functionality
     * 
     * @since   1.0.0
     */
    public function set_api_license_key_ajax()
    {
        // Get POST data from ajax
        $api_license_key = filter_input(INPUT_POST, 'license_key', FILTER_SANITIZE_STRING);
        $api_instance = filter_input(INPUT_POST, 'api_password', FILTER_SANITIZE_STRING);
        $api_product_id = filter_input(INPUT_POST, 'product_id', FILTER_SANITIZE_STRING);
        $api_purchase_email = filter_input(INPUT_POST, 'purchase_email', FILTER_SANITIZE_STRING);
        $type = filter_input(INPUT_POST, 'type', FILTER_SANITIZE_STRING);

        //Verify nonce
        $settings_nonce = filter_input(INPUT_POST, 'settings_nonce', FILTER_SANITIZE_STRING);
        if (!wp_verify_nonce(wp_unslash($settings_nonce), 'woo-checkout-settings')) {
            echo json_encode(array('status' => false, 'message' => __('Nonce could not be verified!')));
            die();
        }

        //Build API URL
        $zamartz_api_url = $this->get_zamartz_api_url($type, $api_license_key, $api_instance, $api_product_id, $api_purchase_email);
        if ($zamartz_api_url['status'] === false) {
            echo json_encode(array('status' => false, 'message' => $zamartz_api_url['message']));
            die();
        }

        //Define GET URL for wp_remote_get()
        $api_url = $zamartz_api_url['message'];
        $json_response = $this->get_api_response($api_url);
        $response_data = json_decode($json_response);

        if (!empty($response_data->success) && $response_data->success === true) {
            if (isset($response_data->activated) && $response_data->activated === true) {
                update_option('woo_checkout_api_license_key', $api_license_key);
                update_option('woo_checkout_api_password', $api_instance);
                update_option('woo_checkout_api_product_id', $api_product_id);
                update_option('woo_checkout_api_purchase_emails', $api_purchase_email);
                update_option('woo_checkout_api_get_response', $response_data);
                $button_class = 'woo-checkout-enable';
                $button_attr = 'deactivation';
                $button_text = __("Deactivate API Key", "wp-checkout-vis-fields-woo");
                $plugin_api_version = __("Paid", "wp-checkout-vis-fields-woo");
                $plugin_api_authorization = __("Active", "wp-checkout-vis-fields-woo");

                //Schedule the API cron for security
                $start_time = strtotime("+1209600 seconds", time()); // Cron start timer to run in 14-days
                $this->zamartz_schedule_api_cron('twice_monthly', 'zamartz_twice_monthly', $start_time);

                //Unschedule the admin notice cron API
                $this->zamartz_unschedule_api_cron('admin_notice');

                //Clear zamartz admin notice cache
                update_option('zamartz_api_admin_notice_data', '');
            } else {
                update_option('woo_checkout_api_license_key', '');
                update_option('woo_checkout_api_password', '');
                update_option('woo_checkout_api_product_id', '');
                update_option('woo_checkout_api_purchase_emails', '');

                //Unschedule the twice monthly cron API
                $this->zamartz_unschedule_api_cron('twice_monthly');

                //Unschedule the admin notice cron API
                $this->zamartz_unschedule_api_cron('admin_notice');

                //Clear zamartz admin notice cache
                update_option('zamartz_api_admin_notice_data', '');

                if ($response_data->deactivated === true) {
                    update_option('woo_checkout_api_get_response', $response_data);
                } else {
                    update_option('woo_checkout_api_get_response', '');
                }
                $button_class = 'woo-checkout-disable';
                $button_attr = 'activation';
                $button_text = __("Activate API Key", "wp-checkout-vis-fields-woo");
                $plugin_api_version = __("Free", "wp-checkout-vis-fields-woo");
                $plugin_api_authorization = '<a href="' . $this->zamartz_plugin_url . '">[' . __("Buy full version", "wp-checkout-vis-fields-woo") . ']</a>';
            }
            $message = __('Success: Activation of your API has been successful', "wp-checkout-vis-fields-woo");
            $this->create_api_debug_log($message, 'success');

            echo json_encode(
                array(
                    'status' => true,
                    'message' => $message,
                    'data' => array(
                        'button_class' => $button_class,
                        'button_attr' => $button_attr,
                        'button_text' => $button_text,
                        'plugin_api_version' => $plugin_api_version,
                        'plugin_api_authorization' => $plugin_api_authorization,
                        'response' => $response_data
                    )
                )
            );
            die();
        } else {
            //Error message
            $message =  $response_data->error;

            //Create API debug log
            $this->create_api_debug_log($message, 'error:' . $response_data->code);

            //Add button to clear crendetials on deactivation
            if ($type === 'deactivation') {
                $message .= ' Click <a class="zamartz-clear-api-credentials" href="javascript:void(0)">here</a> to clear API credentials for this domain.';
            }
            echo json_encode(
                array(
                    'status' => false,
                    'message' => $message,
                    'data' => $response_data
                )
            );
            die();
        }
    }

    /**
     * Functionality to import settings from legacy plugin and override Rule Set #1
     * 
     * @since   1.0.0
     */
    public function set_import_settings_ajax()
    {
        //Verify nonce
        $settings_nonce = filter_input(INPUT_POST, 'settings_nonce', FILTER_SANITIZE_STRING);
        if (!wp_verify_nonce(wp_unslash($settings_nonce), 'woo-checkout-settings')) {
            echo json_encode(array('status' => false, 'message' => __('Nonce could not be verified!')));
            die();
        }

        //Check if data exists in database for old and new plugin
        $is_woo_checkout_exists = get_option("woo_checkout_billing_first_name");
        $is_hide_billing_exists = get_option("wcbilling_hide_fn");

        //Check if legacy plugin data exists
        if ($is_hide_billing_exists === false) {
            echo json_encode(
                array(
                    'status' => false,
                    'message' => __('Legacy plugin data does not exist. No ruleset changes applied.', "wp-checkout-vis-fields-woo")
                )
            );
            die();
        }

        //Get legacy plugin values
        $legacy_plugin_key = array(
            'woo_checkout_billing_first_name' => 'wcbilling_hide_fn',
            'woo_checkout_billing_last_name' => 'wcbilling_hide_ln',
            'woo_checkout_billing_email_address' => 'wcbilling_hide_email',
            'woo_checkout_billing_company' => 'wcbilling_hide_company',
            'woo_checkout_billing_country' => 'wcbilling_hide_country',
            'woo_checkout_billing_address_line_1' => 'wcbilling_hide_address1',
            'woo_checkout_billing_address_line_2' => 'wcbilling_hide_address2',
            'woo_checkout_billing_city' => 'wcbilling_hide_city',
            'woo_checkout_billing_state' => 'wcbilling_hide_state',
            'woo_checkout_billing_postal_code' => 'wcbilling_hide_postcode',
            'woo_checkout_billing_phone_number' => 'wcbilling_hide_phone'
        );

        //Check if woo checkout plugin has data in database
        if ($is_woo_checkout_exists !== false && !empty($is_woo_checkout_exists) && is_array($is_woo_checkout_exists)) {
            global $wpdb;

            //Get first integer key of our defined rulesets
            $first_ruleset_key = key($is_woo_checkout_exists);

            //Override Ruleset #1
            foreach ($legacy_plugin_key as $new_key => $legacy_key) {
                $woo_checkout_data = get_option($new_key);
                $legacy_data_by_key = get_option($legacy_key);

                //Check if Woo Checkout plugin 
                $woo_checkout_data[$first_ruleset_key] = $legacy_data_by_key;
                update_option($new_key, $woo_checkout_data);
                if (!empty($wpdb->last_error)) {
                    echo json_encode(
                        array(
                            'status' => false,
                            'message' => __('Error: There was a problem while overriding ruleset #1', "wp-checkout-vis-fields-woo")
                        )
                    );
                    die();
                }
            }

            //Import Zero Order Total checkbox for ruleset #1
            $this->woo_checkout_set_zero_total($first_ruleset_key);

            echo json_encode(
                array(
                    'status' => true,
                    'message' => __('Success: Settings have been imported. Ruleset #1 overridden.', "wp-checkout-vis-fields-woo")
                )
            );
            die();
        } elseif ($is_woo_checkout_exists === false) {
            //Create Ruleset #1
            foreach ($legacy_plugin_key as $new_key => $legacy_key) {
                $legacy_data_by_key = get_option($legacy_key);

                //$legacy_data_by_key
                $woo_checkout_data = array(1 => $legacy_data_by_key);
                update_option($new_key, $woo_checkout_data);
            }

            //Import Zero Order Total checkbox for ruleset #1
            $this->woo_checkout_set_zero_total(1);

            echo json_encode(
                array(
                    'status' => true,
                    'message' => __('Success: Settings have been imported. Ruleset #1 created.', "wp-checkout-vis-fields-woo")
                )
            );
            die();
        }

        echo json_encode(
            array(
                'status' => false,
                'message' => __('Error: Settings could not be imported', "wp-checkout-vis-fields-woo")
            )
        );
        die();
    }

    /**
     * Define the condition, operator and sub condition value if zero total checkbox is checked in 
     * legacy plugin
     * 
     * @since   1.0.0
     */
    public function woo_checkout_set_zero_total($first_ruleset_key)
    {
        //Import Zero Order Total checkbox for ruleset #1
        $legacy_data_by_key = get_option('wcbilling_hide_zerototal');
        if ($legacy_data_by_key === 'yes') {
            //Checked
            $woo_checkout_data = get_option('woo_checkout_billing_conditions');
            $woo_checkout_data[$first_ruleset_key] = 'order_total';
            update_option('woo_checkout_billing_conditions', $woo_checkout_data);

            $woo_checkout_data = get_option('woo_checkout_billing_operator');
            $woo_checkout_data[$first_ruleset_key] = 'greater_than_equal';
            update_option('woo_checkout_billing_operator', $woo_checkout_data);

            $woo_checkout_data = get_option('woo_checkout_billing_condition_subfield');
            $woo_checkout_data[$first_ruleset_key] = '0.00';
            update_option('woo_checkout_billing_condition_subfield', $woo_checkout_data);
        } else {
            //Unchecked
            $woo_checkout_data = get_option('woo_checkout_billing_conditions');
            $woo_checkout_data[$first_ruleset_key] = 'order_total';
            update_option('woo_checkout_billing_conditions', $woo_checkout_data);

            $woo_checkout_data = get_option('woo_checkout_billing_operator');
            $woo_checkout_data[$first_ruleset_key] = 'equal';
            update_option('woo_checkout_billing_operator', $woo_checkout_data);

            $woo_checkout_data = get_option('woo_checkout_billing_condition_subfield');
            $woo_checkout_data[$first_ruleset_key] = '0.00';
            update_option('woo_checkout_billing_condition_subfield', $woo_checkout_data);
        }
    }

    /**
     * Get plugin version API status
     * 
     * @since   1.0.0
     */
    public function get_api_status_ajax()
    {
        $type = 'status';
        $api_license_key = $this->api_license_key;
        $api_instance = get_option('woo_checkout_api_password');
        $api_purchase_email = get_option('woo_checkout_api_purchase_emails');
        $api_product_id = get_option('woo_checkout_api_product_id');

        //Build API URL
        $zamartz_api_url = $this->get_zamartz_api_url($type, $api_license_key, $api_instance, $api_product_id, $api_purchase_email);
        if ($zamartz_api_url['status'] === false) {
            $this->create_api_debug_log($zamartz_api_url['message'], 'error');
            echo json_encode(
                array(
                    'status' => false,
                    'message' => '<p>' . $zamartz_api_url['message'] . '</p>',
                    'class' => 'error inline'
                )
            );
            die();
        }

        //Define GET URL for wp_remote_get()
        $api_url = $zamartz_api_url['message'];
        $json_response = $this->get_api_response($api_url);

        $build_html = '';

        $settings_json_response = array(
            'type' => 'dismiss_notice',
            'input_value' => $json_response,
        );
        ob_start();
        $this->get_field_settings($settings_json_response);
        $build_html .= ob_get_clean();

        $settings_api_url = array(
            'type' => 'dismiss_notice',
            'input_value' => $api_url,
        );
        ob_start();
        $this->get_field_settings($settings_api_url);
        $build_html .= ob_get_clean();

        $api_get_response = get_option('woo_checkout_api_get_response');
        $cron_schedule_details = $this->get_cron_schedule_details($api_get_response);

        if (!empty($cron_schedule_details)) {
            $cron_message = '<strong>Cron current run</strong>: ' . $cron_schedule_details['cron_previous_run'] . '<br>';
            $cron_message .= '<strong>Cron next run</strong>: ' . $cron_schedule_details['cron_next_run'];
            $settings_cron_status = array(
                'type' => 'dismiss_notice',
                'input_value' => $cron_message,
            );
            ob_start();
            $this->get_field_settings($settings_cron_status);
            $build_html .= ob_get_clean();
        }

        echo json_encode(array('status' => true, 'message' => $build_html));

        die();
    }

    /**
     * Cron Job handler that runs twice monthly to check plugin API status
     * 
     * @since   1.0.0
     */
    public function woo_checkout_api_cron_schedule_handler()
    {

        $api_get_response = get_option('woo_checkout_api_get_response');

        //Get if API response is defined and API is activated
        if ($api_get_response !== false && $api_get_response != '' && isset($api_get_response->activated) && $api_get_response->activated == true) {
            $type = 'status';
            $api_license_key = $this->api_license_key;
            $api_instance = get_option('woo_checkout_api_password');
            $api_purchase_email = get_option('woo_checkout_api_purchase_emails');
            $api_product_id = get_option('woo_checkout_api_product_id');

            $start_timer = strtotime("+604800 seconds", time());

            //Build API URL
            $zamartz_api_data = $this->get_zamartz_api_url($type, $api_license_key, $api_instance, $api_product_id, $api_purchase_email);


            //Check if data is missing for the activated API key
            if ($zamartz_api_data['status'] === false) {
                //Create notification for invalid API data, update cron timer
                $notice_end_date = date("M/d/Y", strtotime("+1 week", time()));
                $message = $this->plugin_display_name . ' Plugin API warning: <strong>' . $zamartz_api_data['message'] . '</strong>. Plugin paid features will be deactivated on ' . $notice_end_date . '.';
                $admin_notice_data = array(
                    'admin_notice_type' => 'warning',
                    'admin_notice_message' => $message
                );
                update_option('zamartz_api_admin_notice_data', $admin_notice_data);
                $this->zamartz_schedule_api_cron('admin_notice', 'zamartz_weekly', $start_timer);

                $this->create_api_debug_log('Cron: ' . $zamartz_api_data['message'], 'error');

                //No need for twice monthly check since admin notice cron is now scheduled
                $this->zamartz_unschedule_api_cron('twice_monthly');
                return;
            }

            $api_url = $zamartz_api_data['message'];
            $json_response = $this->get_api_response($api_url);
            $response_data = json_decode($json_response);

            //API information is invalid
            if (isset($response_data->error) && isset($response_data->code) && $response_data->code == 100) {
                $this->create_api_debug_log('Cron: ' . $response_data->error, 'error:' . $response_data->code);
                $notice_end_date = date("M/d/Y", strtotime("+1 week", time()));
                $message = $this->plugin_display_name . ' Plugin API error: <strong>API credentials are invalid</strong>. Plugin paid features will be deactivated on ' . $notice_end_date . '.';
                $admin_notice_data = array(
                    'admin_notice_type' => 'warning',
                    'admin_notice_message' => $message
                );
                update_option('zamartz_api_admin_notice_data', $admin_notice_data);
                $this->zamartz_schedule_api_cron('admin_notice', 'zamartz_weekly', $start_timer);

                //No need for twice monthly check since admin notice cron is now scheduled
                $this->zamartz_unschedule_api_cron('twice_monthly');
                return;
            } elseif (isset($response_data->error) && !isset($response_data->code)) {
                $this->create_api_debug_log('Cron: ' . $response_data->error, 'error');
            }
        }
        return;
    }

    /**
     * Cron job that runs to disable paid features on invalid API handshake
     * 
     * @since   1.0.0
     */
    public function woo_checkout_disable_paid_features()
    {
        //Unschedule API crons
        $this->zamartz_unschedule_api_cron('admin_notice');
        $this->zamartz_unschedule_api_cron('twice_monthly');

        //Display message of plugin features being disabled
        $message = $this->plugin_display_name . ' Plugin paid features have been disabled.';
        $admin_notice_data = array(
            'admin_notice_type' => 'error',
            'admin_notice_message' => $message,
            'admin_notice_dismissible' => true
        );
        update_option('zamartz_api_admin_notice_data', $admin_notice_data);
        update_option('woo_checkout_api_get_response', '');
    }
}
