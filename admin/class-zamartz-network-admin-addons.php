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
 * Defines the settings for billing and shipping
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Woo_Checkout_Network_Admin_Settings_Addons
{

    /**
     * Incorporate the trait functionalities for Zamartz General in this class
     * @see     zamartz/helper/trait-zamartz-general.php
     * 
     * Incorporate the trait functionalities for HTML template in this class
     * @see     zamartz/helper/trait-zamartz-html-template.php
     * 
     * Incorporate the trait functionalities for API methods in this plugin
     * @see     zamartz/helper/trait-zamartz-api-methods.php
     */
    use Zamartz_General, Zamartz_HTML_Template, Zamartz_API_Methods;

    /**
     * The purchase URL of the current plugin on Zamartz marketplace
     *
     * @since    1.0.0
     * @access   public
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
        $instance = new stdClass;
        $instance->plugin_url = $woo_checkout_settings_instance->plugin_url;
        $instance->plugin_name = $woo_checkout_settings_instance->plugin_name;
        $instance->plugin_display_name = $woo_checkout_settings_instance->plugin_display_name;

        $this->zamartz_plugin_url = $woo_checkout_settings_instance->zamartz_plugin_url;

        //Get plugin API version
        if ($this->is_any_site_plugin_paid_zamartz()) {
            $instance->plugin_api_version = 'Paid';
            $instance->plugin_api_authorization = 'Active';
        } else {
            $instance->plugin_api_version = 'Free';
            $instance->plugin_api_authorization = '<a href="' . $this->zamartz_plugin_url . '">[' . __("Buy full version", "wp-checkout-vis-fields-woo") . ']</a>';
        }

        $this->set_plugin_data($instance);

        //Content display settings for Network Admin add-ons page
        add_action('zamartz_network_addon_settings', array($this, 'get_network_addon_settings'), 10, 1);

        //Content display information for Network Admin add-ons page
        add_action('zamartz_network_addon_information', array($this, 'get_network_addon_information'), 10, 1);

        //Get network api status
        add_action('wp_ajax_woo_checkout_get_network_api_status_ajax', array($this, 'get_network_api_status_ajax'));

        //Add ajax action to save form data
        add_action('wp_ajax_woo_checkout_network_addon_form_data_ajax', array($this, 'save_form_data_ajax'));

        //Add filter to display information for network dashboard
        add_filter('zamartz_network_dashboard_accordion_information', array($this, 'get_network_dashboard_information'), 10, 1);

        //Add filter to display dashboard accordion for network dashboard
        add_filter('zamartz_network_dashboard_accordion_settings', array($this, 'get_network_dashboard_settings'), 10, 1);

        if ($this->plugin_api_version === 'Paid') {
            add_filter('zamartz_network_is_remove_ads', function () {
                return true;
            });
        }
    }

    /**
     * Content to display on network admin dashboard
     * 
     * @since   1.0.0
     */
    public function get_network_dashboard_information($dashboard_information)
    {
        $dashboard_information = array(
            'title' => __('Dashboard', "wp-checkout-vis-fields-woo"),
            'description' => __("This dashboard will show all of the most recent update and activity for the ZAMARTZ family of Wordpress extensions.", "wp-checkout-vis-fields-woo")
        );
        return $dashboard_information;
    }

    /**
     * Add-on settings for zamartz admin
     * 
     * @since   1.0.0
     */
    public function get_network_dashboard_settings($html_content)
    {
        if ($this->plugin_api_version !== 'Paid') {
            // Check if paid feature

            $addon_settings_link = network_admin_url() . 'admin.php?page=zamartz-network-settings&tab=addons';
            $image_url = '<a href="' . $addon_settings_link . '">
                <img title="' . $this->plugin_display_name . '" alt="Thumbnail for ' . $this->plugin_display_name . ', click for settings" src="' . $this->plugin_url['image_url'] . '/dashboard-default.png">
            </a>';
            $feed_title = '<a alt="Title for ' . $this->plugin_display_name . ', click for settings" href="' . $addon_settings_link . '">' . $this->plugin_display_name . '</a>';
            $table_section_array['row_data'][] = array(
                'data' => array(
                    $image_url,
                    '<p class="feed-item-title">' . $feed_title . '</p>
                    <p tabindex="0">Some description</p>',
                ),
                'row_class' => 'feed-row-content',
            );
            $table_section_array['row_footer'] = array(
                'is_link' => array(
                    'link' => $addon_settings_link,
                    'title' => __("Manage Add-ons", "wp-checkout-vis-fields-woo"),
                    'alt' => __("Click to see all {$this->plugin_display_name} settings", "wp-checkout-vis-fields-woo"),
                )
            );
            $accordion_settings = array(
                'type' => 'simple_accordion',
                'accordion_class' => '',
                'title' => __("My AddOns", "wp-checkout-vis-fields-woo")
            );

            ob_start();
            $this->generate_accordion_html($accordion_settings, $table_section_array);
            $html_content .= ob_get_clean();
        }

        //Define settings for Add-on network dashboard accordion
        $domain_list = get_sites();
        $table_section_array = array('row_data');
        foreach ($domain_list as $domain) {
            $domain_url = $domain->domain . $domain->path;
            $blog_id = $domain->blog_id;
            $blog_details = get_blog_details(array('blog_id' => $blog_id));

            //Add logic to test for plugin active state for the respective blog
            if ($blog_details->deleted || !$this->is_plugin_active_zamartz($blog_id)) {
                continue;
            }

            $title = $blog_details->blogname;

            $settings_url = '//' . $domain_url . 'wp-admin/admin.php?page=zamartz-settings&tab=addons';

            $table_section_array['row_data'][] = array(
                'data' => array(
                    '<strong>' . __($title . ' (' . $domain_url . ')', "wp-checkout-vis-fields-woo") . '</strong>',
                    '<a href="' . $settings_url . '">' . __("Site Settings", "wp-checkout-vis-fields-woo") . '</a>',
                ),
            );
        }

        if (empty($table_section_array['row_data'])) {
            return '';
        }

        $accordion_settings = array(
            'type' => 'simple_accordion',
            'accordion_class' => 'site-active-add-ons',
            'title' => __("Site with Active Add-ons", "wp-checkout-vis-fields-woo")
        );
        ob_start();
        $this->generate_accordion_html($accordion_settings, $table_section_array);
        $html_content .= ob_get_clean();
        return $html_content;
    }

    /**
     * Add-on settings for zamartz admin
     * 
     * @since   1.0.0
     */
    public function get_network_addon_information($addon_information)
    {
        $addon_information = array(
            'title' => $this->plugin_display_name,
            'description' => __("This dashboard will allow you to quickly manage high-level features of this add-on and see global use of API keys", "wp-checkout-vis-fields-woo")
        );
        return $addon_information;
    }

    /**
     * Add-on settings for zamartz admin
     * 
     * @since   1.0.0
     */
    public function get_network_addon_settings($addon_settings)
    {

        if ($this->plugin_api_version !== 'Paid') {
            $addon_settings[] = array(
                'row_field_settings' => $this->get_paid_addons_notice_box_settings(),
                'page_structure' => array(
                    'desktop_span' => '50',
                    'mobile_span' => '100',
                ),
            );
            $addon_settings[] = array(
                'row_field_settings' => $this->get_zamartz_review_notice_box_settings(),
                'page_structure' => array(
                    'desktop_span' => '50',
                    'mobile_span' => '100',
                ),
            );
            return $addon_settings;
        }

        //Get get_functionality settings
        $content_array['column_array'] = $this->get_domain_settings();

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
     * Functionality settings inside the add-on tab
     */
    public function get_domain_settings()
    {
        $domain_list = get_sites();
        $column_array = [];

        foreach ($domain_list as $domain) {


            $domain_url = $domain->domain . $domain->path;
            $blog_id = $domain->blog_id;
            $blog_details = get_blog_details(array('blog_id' => $blog_id));

            //Add logic to check if plugin is active for this blog
            if ($blog_details->deleted || !$this->is_plugin_active_zamartz($blog_id)) {
                continue;
            }

            $title = $blog_details->blogname;

            //Define accordion settings
            $accordion_settings = array(
                'type' => 'form_table',
                'is_delete' => false,
                'accordion_class' => 'woo-checkout-addon-settings',
                'accordion_loop' => $blog_id,
                'form_section_data' => array(
                    'linked_class' => 'woo-checkout-addon-settings'
                ),
                'title' => __($title . ' (' . $domain_url . ')', "wp-checkout-vis-fields-woo")
            );

            //get_blog_option( int $id, string $option, mixed $default = false )
            $hide_shipping_fields_toggle = get_blog_option($blog_id, 'woo_checkout_hide_shipping_fields_toggle');
            $hide_billing_fields_toggle = get_blog_option($blog_id, 'woo_checkout_hide_billing_fields_toggle');
            $results_returned = get_blog_option($blog_id, 'woo_checkout_results_returned');
            $cron_log = get_blog_option($blog_id, 'woo_checkout_cron_log');

            //Define table data
            $admin_url = get_admin_url($blog_id);   //Get admin url based on domain
            $table_section_array = array(
                array(
                    'title' =>  __("Add-on activation status", "wp-checkout-vis-fields-woo"),
                    'type' => '',
                    'additional_content' => '
                    <div class="additional-content">
                        <a href="' . $admin_url . 'admin.php?page=zamartz-settings&tab=addons">
                        ' . __("[Network activated]", "wp-checkout-vis-fields-woo") . '
                        </a>
                    </div>'
                ),
                array(
                    'title' =>  __("WooCommerce Status", "wp-checkout-vis-fields-woo"),
                    'type' => '',
                    'additional_content' => '
                    <div class="additional-content">
                        <a href="' . $admin_url . 'admin.php?page=wc-status">
                        ' . __("[Site activated]", "wp-checkout-vis-fields-woo") . '
                        </a>
                    </div>'
                ),
                array(
                    'title' =>  __("API Key Status", "wp-checkout-vis-fields-woo"),
                    'type' => '',
                    'additional_content' => '
                    <div class="additional-content">
                        <a href="' . $admin_url . 'admin.php?page=zamartz-settings&tab=addons&accordion=license">
                        ' . __("[Site activated]", "wp-checkout-vis-fields-woo") . '
                        </a>
                    </div>'
                ),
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
                        <a href="' . $admin_url . 'admin.php?page=wc-settings&tab=shipping&section=shipping_field_visibility' . '">
                        ' . __("[Configure shipping fields]", "wp-checkout-vis-fields-woo") . '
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
                        <a href="' . $admin_url . 'admin.php?page=wc-settings&tab=billing_field_visibility' . '">
                        ' . __("[Configure billing fields]", "wp-checkout-vis-fields-woo") . '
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
                array(
                    'title' =>  __("CRON Log", "wp-checkout-vis-fields-woo"),
                    'tooltip_desc' => __("Enabling this will create a debug log for each time the activation status cron job is run. Turning off will delete the log.", "wp-checkout-vis-fields-woo"),
                    'type' => 'toggle_switch',
                    'option_settings' => array(
                        'name' => "woo_checkout_cron_log",
                    ),
                    'input_value' => $cron_log,
                    'additional_content' => '
                    <div class="additional-content">
                        ' . __("Created per site", "wp-checkout-vis-fields-woo") . '
                    </div>'
                ),
            );

            //Define table parameters
            $table_params = array(
                'form_data' => [],
                'section_type' => 'zamartz_network_domain_settings',
                'key' => $blog_id
            );
            $column_array[] = array(
                'accordion_settings' => $accordion_settings,
                'table_section_array' => $table_section_array,
                'table_params' => $table_params,
            );
        }
        return $column_array;
    }

    /**
     * Generates the sidebar for Add-on settings
     *
     * @since   1.0.0
     */
    public function get_sidebar_settings()
    {

        $network_api_status_data = get_option('woo_checkout_network_admin_api_status');

        if ($network_api_status_data === false) {
            $total_activations = '-';
            $activations_remaining = '-';
            $count_updated = '-';
            $add_accordion_class = ' woo-checkout-get-api-data';
        } else {
            $total_activations = $network_api_status_data['total_activations'];
            $activations_remaining = $network_api_status_data['activations_remaining'];
            $count_updated = $network_api_status_data['count_updated'];
            $add_accordion_class = '';
        }

        //Define type of accordion with relevant information
        $accordion_settings = array(
            'type' => 'save_footer',
            'accordion_class' => 'woo-checkout-accordion-sidebar' . $add_accordion_class,
            'form_section_data' => array(
                'toggle' => 'affix'
            ),
            'title' => __("WooCheckout Field Visibility Status", "wp-checkout-vis-fields-woo")
        );
        //Define data to display inside the accordion

        $table_section_array =
            array(
                'row_data' => array(
                    array(
                        'data' => array(
                            __("API Keys Used:", "wp-checkout-vis-fields-woo"),
                            $total_activations
                        ),
                        'row_id' => 'woo-checkout-api-key-used',
                        'tabindex' => 0
                    ),
                    array(
                        'data' => array(
                            __("API Keys Available:", "wp-checkout-vis-fields-woo"),
                            $activations_remaining
                        ),
                        'row_id' => 'woo-checkout-api-key-available',
                        'tabindex' => 0
                    ),
                    array(
                        'data' => array(
                            __("API Key Count Updated:", "wp-checkout-vis-fields-woo"),
                            '<span class="woo-checkout-text-red">' . $count_updated . '</span>' .
                                '<span tabindex="0" aria-label="API Active count refresh, clicking this button will refresh the status of all api keys" id="woo-checkout-api-key-refresh" class="dashicons dashicons-update"></span>',
                        ),
                        'row_id' => 'woo-checkout-api-key-count-update',
                        'tabindex' => 0
                    ),
                ),
                'row_footer' => array(
                    'is_button' => array(
                        'name' => 'save',
                        'type' => 'submit',
                        'action' => 'woo_checkout_network_addon_form_data_ajax',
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
     * Get API key data for used and available keys
     * 
     * @since   1.0.0
     */
    public function get_network_api_status_ajax()
    {
        //Get current domain list
        $domain_list = get_sites();

        // Initialize data
        $data = [];
        $status = false;
        $message = '<p><strong>API data not found for any domain.</strong></p>';
        $class = 'error inline';

        //Run foreach domain list to retrieve the get response
        foreach ($domain_list as $domain) {
            $blog_id = $domain->blog_id;
            $blog_details = get_blog_details(array('blog_id' => $blog_id));

            //Add logic to check if blog is deleted/deactivated
            if ($blog_details->deleted) {
                continue;
            }
            $api_get_response = get_blog_option($blog_id, 'woo_checkout_api_get_response');
            //Get if API response is defined and API is activated
            if ($api_get_response !== false && $api_get_response != '' && isset($api_get_response->activated) && $api_get_response->activated == true) {

                $api_license_key = get_blog_option($blog_id, 'woo_checkout_api_license_key');
                $api_instance = get_blog_option($blog_id, 'woo_checkout_api_password');
                $api_purchase_email = get_blog_option($blog_id, 'woo_checkout_api_purchase_emails');
                $api_product_id = get_blog_option($blog_id, 'woo_checkout_api_product_id');

                $zamartz_api_url = $this->get_zamartz_api_url('status', $api_license_key, $api_instance, $api_product_id, $api_purchase_email);
                if ($zamartz_api_url['status'] === false) {
                    echo json_encode(
                        array(
                            'status' => false,
                            'message' => $zamartz_api_url['message'],
                            'class' => 'error inline'
                        )
                    );

                    $admin_notice = get_option('zamartz_api_admin_notice_data');
                    if ($admin_notice === false || $admin_notice === '') {

                        //Plugin active but API response is false
                        //Create 7-day notification
                        $notice_end_date = date("M/d/Y", strtotime("+1 week", time()));
                        $start_timer = strtotime("+150 seconds", time()); //Start time to 7-days
                        $message = $this->plugin_display_name . ' Plugin API error: <strong>' . $zamartz_api_url['message'] . '</strong>. Plugin paid features will be deactivated on ' . $notice_end_date . '.';
                        $admin_notice_data = array(
                            'admin_notice_type' => 'warning',
                            'admin_notice_message' => $message
                        );
                        update_option('zamartz_api_admin_notice_data', $admin_notice_data);
                        $this->zamartz_schedule_api_cron('admin_notice', 'zamartz_weekly', $start_timer);

                        //No need for twice monthly check since admin notice cron is now scheduled
                        $this->zamartz_unschedule_api_cron('twice_monthly');
                    }

                    die();
                }

                //Define GET URL for wp_remote_get()
                $api_url = $zamartz_api_url['message'];
                $json_response = $this->get_api_response($api_url);
                $json_decode = json_decode($json_response);
                if (isset($json_decode->success) && $json_decode->success == '1') {
                    $data = array(
                        'total_activations' => $json_decode->data->total_activations,
                        'activations_remaining' => $json_decode->data->activations_remaining,
                        'count_updated' => date('m/d/Y')
                    );
                    update_option('woo_checkout_network_admin_api_status', $data);
                    $status = true;
                    $message = '<p><strong>API data retrieved, API status saved.</strong></p>';
                    $class = 'updated inline';

                    //Reset cron timer
                    $start_time = strtotime("+300 seconds", time()); //Start time = 14-days
                    $this->zamartz_schedule_api_cron('twice_monthly', 'zamartz_twice_monthly', $start_time);

                    //Clear any and all zamartz admin notice cache
                    update_option('zamartz_api_admin_notice_data', '');

                    //Unschedule the admin notice cron API
                    $this->zamartz_unschedule_api_cron('admin_notice');
                } else {
                    $admin_notice = get_option('zamartz_api_admin_notice_data');
                    if ($admin_notice === false || $admin_notice === '') {
                        //Plugin API response is invalid
                        //Create 7-day notification
                        $start_timer = strtotime("+150 seconds", time()); //Start time to 7-days
                        $notice_end_date = date("M/d/Y", strtotime("+1 week", time()));
                        $message = $this->plugin_display_name . ' Plugin API error: <strong>API credentials are invalid</strong>. Plugin paid features will be deactivated on ' . $notice_end_date . '.';
                        $admin_notice_data = array(
                            'admin_notice_type' => 'error',
                            'admin_notice_message' => $message
                        );
                        update_option('zamartz_api_admin_notice_data', $admin_notice_data);
                        $this->zamartz_schedule_api_cron('admin_notice', 'zamartz_weekly', $start_timer);

                        //No need for twice monthly check since admin notice cron is now scheduled
                        $this->zamartz_unschedule_api_cron('twice_monthly');
                    }
                    $status = false;
                    $message = '<p><strong>' . $json_decode->error . '</strong></p>';
                    $message .= '<p><strong>API key: ' . $api_license_key . '</strong></p>';
                    $class = 'error inline';
                }
                break;  //Exit loop
            }
        }

        //Add logic to reset cron

        echo json_encode(
            array(
                'status' => $status,
                'message' => $message,
                'class' => $class,
                'data' => $data
            )
        );
        die();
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

        foreach ($postArray as $option_name => $data) {
            if (empty($option_name) || strpos($option_name, "woo_checkout") === false || $option_name == 'woo_checkout_settings_nonce') {
                continue;
            }

            foreach ($data as $blog_id => $value) {
                if (!current_user_can_for_blog($blog_id, 'manage_options')) {
                    continue;
                }
                update_blog_option($blog_id, $option_name, $value);
                if (!empty($wpdb->last_error)) {
                    $error = true;
                    $message = 'There was a problem while updating the option data';
                    $class = 'error inline';
                    break 2;
                }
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
}
