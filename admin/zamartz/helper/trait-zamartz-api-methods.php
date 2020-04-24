<?php

/**
 * Common functionality utilized in multiple class files. 
 * 
 * Trait class added to reduce code redundancy. Methods defined here are utilized in various classes for
 * building the API request and response based on defined parameters.
 * 
 *
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 * @author     Zachary Martz <zam@zamartz.com>
 */
trait Zamartz_API_Methods
{

    /**
     * Defines the current api license key of the plugin
     * 
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $api_license_key    API key of the activated plugin
     */
    protected $api_license_key;

    /**
     * Defines whether the cron log can be generated or not for the defined domain
     * 
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $is_cron_log    Yes/No based on toggle switch value.
     */
    protected $is_cron_log;

    /**
     * Build the API URL to send request to, based on the respective parameters
     * 
     * @since   1.0.0
     */
    public function get_zamartz_api_url($type, $api_license_key, $api_instance, $api_product_id, $api_purchase_email)
    {
        if (empty($type)) {
            return array(
                'message' => 'Get request type not defined',
                'status' => false
            );
        } elseif (empty($api_license_key)) {
            return array(
                'message' => 'API key not defined',
                'status' => false
            );
        } elseif (empty($api_instance)) {
            return array(
                'message' => 'API password not defined',
                'status' => false
            );
        } elseif (empty($api_product_id)) {
            return array(
                'message' => 'API product id not defined',
                'status' => false
            );
        } elseif (empty($api_purchase_email)) {
            return array(
                'message' => 'API purchase email not defined',
                'status' => false
            );
        }

        //Get current domain
        $platform = str_replace(array('http://', 'https://'), '', get_site_url());

        $api_purchase_url = 'https://zamartz.com/?';

        $build_url_array = array(
            'wc-api=am-software-api',
            'request=' . $type,
            'email=' . $api_purchase_email,
            'licence_key=' . $api_license_key,
            'product_id=' . $api_product_id,
            'platform=' . $platform,
            'instance=' . $api_instance,
            'software_version=',
        );
        $url = $api_purchase_url . implode('&', $build_url_array);
        return array(
            'message' => $url,
            'status' => true
        );
    }

    /**
     * Use wordpress functionality to get API response based on provided API URL
     * 
     * @param   string  $api_url    URL to get the API response from
     * @return  string  Return the json data of the API response
     * @since   1.0.0
     */
    public function get_api_response($api_url)
    {
        $request = wp_remote_get($api_url);
        if (is_wp_error($request)) {
            $json = new stdClass;
            $json->status = false;
            $json->error = $request->get_error_message();
            return json_encode($json);
        }

        return wp_remote_retrieve_body($request);
    }

    /**
     * Define cron schedule for payment handshaking
     * 
     * @since   1.0.0
     */
    public function zamartz_schedule_api_cron($hook_type, $recurrence, $start_timer = '')
    {

        if ($start_timer === '') {
            $start_timer = time();
        }

        //Unschedule existing API cron to avoid duplication
        $this->zamartz_unschedule_api_cron($hook_type);

        //Schedule an action if it's not already scheduled - double check to avoid cron duplication
        if (!wp_next_scheduled("zamartz_api_cron_schedule_$hook_type")) {
            wp_schedule_event($start_timer, $recurrence, "zamartz_api_cron_schedule_$hook_type");
        }
    }

    /**
     * Define cron schedule for payment handshaking
     * 
     * @since   1.0.0
     */
    public function zamartz_unschedule_api_cron($hook_type)
    {
        $timestamp = wp_next_scheduled("zamartz_api_cron_schedule_$hook_type");
        wp_unschedule_event($timestamp, "zamartz_api_cron_schedule_$hook_type");
    }

    /**
     * Define custom interval of Cron schedule - twice monthly
     */
    public function zamartz_interval_twice_monthly($schedules)
    {
        $schedules['zamartz_twice_monthly'] = array(
            'interval' => 1209600, //14 days interval
            'display'  => esc_html__('Zamartz twice Monthly'),
        );

        return $schedules;
    }

    /**
     * Define custom interval of Cron schedule - once in seven days
     */
    public function woo_checkout_interval_weekly($schedules)
    {
        $schedules['zamartz_weekly'] = array(
            'interval' => 604800, //7 days interval
            'display'  => esc_html__('Zamartz once weekly'),
        );

        return $schedules;
    }

    /**
     * Create admin notification
     * 
     */
    public function zamartz_api_admin_notice()
    {
        $admin_notice_data = get_option('zamartz_api_admin_notice_data');
        if ($admin_notice_data === false || empty($admin_notice_data)) {
            return;
        }

        $add_class = '';
        if (isset($admin_notice_data['admin_notice_dismissible']) && $admin_notice_data['admin_notice_dismissible'] === true) {
            $add_class =  ' is-dismissible';
            update_option('zamartz_api_admin_notice_data', '');
        }

        $class = "notice notice-{$admin_notice_data['admin_notice_type']}" . $add_class;
        $message = __($admin_notice_data['admin_notice_message'], "wp-zamartz-admin");
        printf('<div class="%1$s"><p>%2$s</p></div>', esc_attr($class), $message);
    }

    /**
     * Create debug log
     * 
     * @param   string  $message    Message to display on the debug log
     * @param  string  $status     Status of the current log - error/success
     */
    public function create_api_debug_log($message, $status = 'error')
    {
        if ($message == '' || $this->is_cron_log !== 'yes' || WP_DEBUG !== true || WP_DEBUG_LOG != true) {
            return;
        }

        // wp-checkout-vis-fields-woo | local.zamartz.com | 0123456 | 2004-02-12T15:19:21+00:00 | error | $message
        $message_array[] = $this->plugin_name;

        $blog_info = get_blog_details();
        $message_array[] = $blog_info->domain;
        if ($this->api_license_key != '') {
            $message_array[] = substr($this->api_license_key, -7);
        } else {
            $message_array[] = '';
        }
        $message_array[] = gmdate(DATE_W3C);
        $message_array[] = $status;
        $message_array[] = $message;

        $log_message = implode(' | ', $message_array);

        //Generate debug log inside the path specified
        error_log($log_message);
    }

    /**
     * Display cron schedule details if API plugin is active
     * 
     * @param   string   $api_get_response   Json encode get resposne of API
     */
    public function get_cron_schedule_details($api_get_response)
    {
        if ($api_get_response !== false && $api_get_response != '' && isset($api_get_response->activated) && $api_get_response->activated == true) {
            $wp_get_schedules = wp_get_schedules('zamartz_twice_monthly');
            $twice_monthly_interval = $wp_get_schedules['zamartz_twice_monthly']['interval'];
            $cron_schedule = wp_next_scheduled("zamartz_api_cron_schedule_twice_monthly");
            $cron_previous_run = date('Y-m-d h:i:s', ($cron_schedule - $twice_monthly_interval));
            $cron_next_run = date('Y-m-d h:i:s', $cron_schedule);

            return array(
                'cron_previous_run' => $cron_previous_run,
                'cron_next_run' => $cron_next_run
            );
        } else {
            return array();
        }
    }

    /**
     * Clears API key data for the current domain
     */
    public function clear_api_credentials_ajax()
    {
        //Verify nonce
        $settings_nonce = filter_input(INPUT_POST, 'settings_nonce', FILTER_SANITIZE_STRING);
        if (!wp_verify_nonce(wp_unslash($settings_nonce), 'woo-checkout-settings')) {
            echo json_encode(array('status' => false, 'message' => __('Nonce could not be verified!')));
            die();
        }
        try {
            $blog_id = get_current_blog_id();
            update_blog_option($blog_id, 'woo_checkout_api_get_response', '');
            update_blog_option($blog_id, 'woo_checkout_api_license_key', '');
            update_blog_option($blog_id, 'woo_checkout_api_password', '');
            update_blog_option($blog_id, 'woo_checkout_api_product_id', '');
            update_blog_option($blog_id, 'woo_checkout_api_purchase_emails', '');
            $message = 'API key information has been cleared.';
            $button_class = 'woo-checkout-disable';
            $button_attr = 'activation';
            $button_text = __("Activate API Key", "wp-checkout-vis-fields-woo");
            $plugin_api_version = __("Free", "wp-checkout-vis-fields-woo");
            $plugin_api_authorization = '<a href="' . $this->zamartz_plugin_url . '">[' . __("Buy full version", "wp-checkout-vis-fields-woo") . ']</a>';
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
                    )
                )
            );
        } catch (Exception $e) {
            echo json_encode(
                array(
                    'status' => false,
                    'message' => $e->getMessage(),
                )
            );
        }
        die();
    }
}
