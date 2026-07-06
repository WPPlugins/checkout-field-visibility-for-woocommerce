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
 * Functionality for front-end checkout page to hide/display fields based on defined
 * admin ruleset settings
 *
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Woo_Checkout_Visibility_Front
{
    /**
     * Incorporate the trait functionalities for Zamartz General in this class
     * @see     zamartz/helper/trait-zamartz-general.php
     */
    use Zamartz_General;

    /**
     * Shared rules evaluator.
     *
     * @var Woo_Checkout_Vis_Fields_Rule_Evaluator
     */
    private $rule_evaluator;

    /**
     * Form settings data
     *
     * @since    1.0.0
     * @access   private
     * @var      array    $form_data    Saves the data for our respective section form (shipping|billing).
     */
    private $form_data;

    /**
     * Current WooCommerce settings section
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $section_type    Stores the section currently accessed (shipping|billing).
     */
    public $section_type;

    /**
     * Define the show/hide state of 'Create account' checkbox
     *
     * @since    1.0.0
     * @access   public
     * @var      string    $create_account_hide
     */
    public $create_account_hide = 'no';

    /**
     * Define the required/not-required state of 'Create account' checkbox
     *
     * @since    1.0.0
     * @access   public
     * @var      string    $create_account_required
     */
    public $create_account_required;

    /**
     * Define the required/not-required state of 'Customer to be Logged-In'
     *
     * @since    1.0.0
     * @access   public
     * @var      string    $create_account_required
     */
    public $customer_logged_in_required;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     */
    public function __construct($core_instance)
    {

        //Set plugin parameter information
        $this->set_plugin_data($core_instance);

        //Set plugin paid vs free information
        $this->set_plugin_api_data();

        require_once $this->plugin_url['includes_path'] . '/class-woo-checkout-vis-fields-rule-evaluator.php';
        $this->rule_evaluator = new Woo_Checkout_Vis_Fields_Rule_Evaluator($this->plugin_input_prefix);

        if (!class_exists('Woo_Checkout_Vis_Fields_Blocks')) {
            require_once $this->plugin_url['public_path'] . '/class-woo-checkout-vis-fields-blocks.php';
        }
        new Woo_Checkout_Vis_Fields_Blocks($core_instance);

        $hide_billing_fields_toggle = get_option("{$this->plugin_input_prefix}hide_billing_fields_toggle");
        if ($hide_billing_fields_toggle === 'yes') {
            add_filter('woocommerce_billing_fields', array($this, "{$this->plugin_input_prefix}hide_fields"), 20);
        }

        $hide_shipping_fields_toggle = get_option("{$this->plugin_input_prefix}hide_shipping_fields_toggle");
        if ($hide_shipping_fields_toggle === 'yes') {
            add_filter('woocommerce_shipping_fields', array($this, "{$this->plugin_input_prefix}hide_fields"), 20);
        }

        add_action('wp_footer', array($this, 'set_default_address_fields_optional'), 4);

        if ($hide_billing_fields_toggle === 'yes' || $hide_shipping_fields_toggle === 'yes') {
            add_filter('woocommerce_shipping_fields', array($this, "set_other_checkout_fields_state"), 30);
        }

        // Show/hide terms and conditions checkbox
        add_filter('woocommerce_checkout_show_terms', array($this, 'set_terms_and_conditions_state'), 9);

        // Hide notices from checkout page
        add_action('woocommerce_after_checkout_validation', array($this, 'hide_notices_on_place_order'), 10);
    }

    /**
     * Retrieves the current section type (shipping|billing) and sets the form data.
     *
     * @since   1.0.0
     */
    private function woo_checkout_set_form_data()
    {

        $section_type = $this->section_type;

        $this->form_data = []; //clear data

        //Form account fields
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_first_name"] = get_option("{$this->plugin_input_prefix}{$section_type}_first_name");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_first_name_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_first_name_switch");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_last_name"] = get_option("{$this->plugin_input_prefix}{$section_type}_last_name");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_last_name_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_last_name_switch");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_email_address"] = get_option("{$this->plugin_input_prefix}{$section_type}_email_address");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_email_address_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_email_address_switch");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_phone_number"] = get_option("{$this->plugin_input_prefix}{$section_type}_phone_number");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_phone_number_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_phone_number_switch");

        //Form address fields
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_company"] = get_option("{$this->plugin_input_prefix}{$section_type}_company");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_company_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_company_switch");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_1"] = get_option("{$this->plugin_input_prefix}{$section_type}_address_line_1");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_1_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_address_line_1_switch");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_2"] = get_option("{$this->plugin_input_prefix}{$section_type}_address_line_2");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_2_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_address_line_2_switch");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_country"] = get_option("{$this->plugin_input_prefix}{$section_type}_country");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_country_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_country_switch");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_state"] = get_option("{$this->plugin_input_prefix}{$section_type}_state");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_state_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_state_switch");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_city"] = get_option("{$this->plugin_input_prefix}{$section_type}_city");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_city_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_city_switch");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_postal_code"] = get_option("{$this->plugin_input_prefix}{$section_type}_postal_code");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_postal_code_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_postal_code_switch");

        //Other checkout functions
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_term_conditions"] = get_option("{$this->plugin_input_prefix}{$section_type}_term_conditions");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_create_account"] = get_option("{$this->plugin_input_prefix}{$section_type}_create_account");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_create_account_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_create_account_switch");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_customer_logged_in"] = get_option("{$this->plugin_input_prefix}{$section_type}_customer_logged_in");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_customer_logged_in_switch"] = get_option("{$this->plugin_input_prefix}{$section_type}_customer_logged_in_switch");

        //Form conditions
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_conditions"] = get_option("{$this->plugin_input_prefix}{$section_type}_conditions");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_operator"] = get_option("{$this->plugin_input_prefix}{$section_type}_operator");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_condition_subfield"] = get_option("{$this->plugin_input_prefix}{$section_type}_condition_subfield");

        //Form rule settings
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_rule_set_priority"] = get_option("{$this->plugin_input_prefix}{$section_type}_rule_set_priority");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_rule_toggle"] = get_option("{$this->plugin_input_prefix}{$section_type}_rule_toggle");
    }

    /**
     * Unset checkout billing/shipping fields based on defined ruleset settings in admin
     * 
     * @since    1.0.0
     */
    public function woo_checkout_hide_fields($fields)
    {
        if (class_exists('Woo_Checkout_Vis_Fields_Blocks') && Woo_Checkout_Vis_Fields_Blocks::is_block_checkout()) {
            return $fields;
        }

        //Get option if section is enabled/disabled
        $key_name = key($fields);
        if (strpos($key_name, 'shipping') !== false) {
            $section_type = 'shipping';
        } elseif (strpos($key_name, 'billing') !== false) {
            $section_type = 'billing';
        } else {
            return $fields;
        }

        $this->section_type = $section_type;
        $evaluation = $this->rule_evaluator->evaluate_section_for_classic($section_type);
        $section_data = $evaluation['section_data'];

        if (empty($section_data)) {
            return $fields;
        }

        $fields = $this->woo_checkout_unset_field($section_data, $fields);
        $this->apply_other_checkout_settings($evaluation['other']);

        if (is_checkout()) {
            $section_notices = $this->rule_evaluator->get_qualifying_notices_for_section($section_type);
            foreach ($section_notices as $section_notice) {
                if (empty($section_notice['ruleset_type']) || empty($section_notice['message'])) {
                    continue;
                }

                echo $this->woo_checkout_generate_notices_html($section_notice['ruleset_type'], $section_notice['message']);
            }
        }

        $this->checkout_fields[$section_type] = $fields;

        return $fields;
    }

    /**
     * Get the stauts of the plugin. Check if plugin is paid or free.
     */
    public function get_plugin_status()
    {
        return $this->rule_evaluator->is_paid();
    }

    /**
     * Generate the section data array for unsetting the field based on selected conditions
     */
    public function get_account_address_array($section_type, $loop_index)
    {
        $plugin_status = $this->get_plugin_status();

        //Account fields
        $section_data["{$section_type}_first_name"][$section_type . '_first_name_hide'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_first_name"][$loop_index];
        $section_data["{$section_type}_last_name"][$section_type . '_last_name_hide'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_last_name"][$loop_index];
        $section_data["{$section_type}_email"][$section_type . '_email_hide'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_email_address"][$loop_index];
        $section_data["{$section_type}_phone"][$section_type . '_phone_hide'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_phone_number"][$loop_index];

        //Address fields
        $section_data["{$section_type}_company"][$section_type . '_company_hide'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_company"][$loop_index];
        $section_data["{$section_type}_address_1"][$section_type . '_address_1_hide'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_1"][$loop_index];
        $section_data["{$section_type}_address_2"][$section_type . '_address_2_hide'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_2"][$loop_index];
        $section_data["{$section_type}_country"][$section_type . '_country_hide'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_country"][$loop_index];
        $section_data["{$section_type}_state"][$section_type . '_state_hide'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_state"][$loop_index];
        $section_data["{$section_type}_city"][$section_type . '_city_hide'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_city"][$loop_index];
        $section_data["{$section_type}_postcode"][$section_type . '_postcode_hide'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_postal_code"][$loop_index];

        //Plugin is paid
        if ($plugin_status != false) {
            //Account fields
            $section_data["{$section_type}_first_name"][$section_type . '_first_name_required'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_first_name_switch"][$loop_index];
            $section_data["{$section_type}_last_name"][$section_type . '_last_name_required'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_last_name_switch"][$loop_index];
            $section_data["{$section_type}_email"][$section_type . '_email_required'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_email_address_switch"][$loop_index];
            $section_data["{$section_type}_phone"][$section_type . '_phone_required'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_phone_number_switch"][$loop_index];

            //Address fields
            $section_data["{$section_type}_company"][$section_type . '_company_required'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_company_switch"][$loop_index];
            $section_data["{$section_type}_address_1"][$section_type . '_address_1_required'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_1_switch"][$loop_index];
            $section_data["{$section_type}_address_2"][$section_type . '_address_2_required'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_2_switch"][$loop_index];
            $section_data["{$section_type}_country"][$section_type . '_country_required'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_country_switch"][$loop_index];
            $section_data["{$section_type}_state"][$section_type . '_state_required'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_state_switch"][$loop_index];
            $section_data["{$section_type}_city"][$section_type . '_city_required'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_city_switch"][$loop_index];
            $section_data["{$section_type}_postcode"][$section_type . '_postcode_required'] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_postal_code_switch"][$loop_index];

            $section_data["{$section_type}_ruleset_message_data"] = array(
                get_option("{$this->plugin_input_prefix}{$section_type}_ruleset_type")[$loop_index] =>  get_option("{$this->plugin_input_prefix}{$section_type}_ruleset_message")[$loop_index]
            );
        }

        return $section_data;
    }

    /**
     * Sort in ascending order of value, move empty value at the end of array
     * 
     * @since    1.0.0
     */
    public function sort_key_by_value_ascending($to_sort)
    {
        if (empty($to_sort)) return $to_sort;
        $empty_value_array = array();
        asort($to_sort); //Sort by value in ascending order
        foreach ($to_sort as $key => $value) {
            if (empty($value) && $value !== '0') {
                $empty_value_array[$key] = $value;
                unset($to_sort[$key]);
            }
        }
        return ($to_sort + $empty_value_array);
    }

    /**
     * Unset field value based on defined section data
     * 
     * @see     $this::woo_checkout_hide_fields
     * @since   1.0.0
     */
    public function woo_checkout_unset_field($section_data, $fields)
    {

        if (empty($section_data)) {
            return $fields;
        }
        foreach ($section_data as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $field_name => $field_value) {
                    // if field is checked for unset, ignore the tri state selection
                    if ($field_name == $name . '_hide' && $field_value == 'yes') {
                        unset($fields[$name]);
                        // if field is checked for required
                    } elseif ($field_name == $name . '_required' && $section_data[$name][$name . '_hide'] == 'no' && isset( $fields[$name] ) ) {
                        // if tri state required is marked 'yes'
                        if ($field_value == 'yes') {
                            $fields[$name]['required'] = true;
                            // if tri state required is marked 'no'
                        } else if ($field_value == 'no') {
                            $fields[$name]['required'] = false;
                        }
                    }
                }
            }
        }
        return $fields;
    }

    public function set_default_address_fields_optional()
    {

        $address_fields = array(
            'address_1',
            'address_2',
            'state',
            'postcode',
            'city'
        );

        $updated_address_fields = array();
        if (isset($this->checkout_fields) && !empty($this->checkout_fields)) {
            foreach ($this->checkout_fields as $section_type => $section_data) {
                foreach ($section_data as $field_name => $field_data) {
                    $name = str_replace(array('shipping_', 'billing_'), '', $field_name);
                    if (in_array($name, $address_fields)) {
                        $updated_address_fields['#' . $field_name . '_field'] = $field_data['required'];
                    }
                }
            }
        }
        wp_localize_script(
            'zamartz-checkout-visibility-front-js',
            'zamartz_address_fields_object',
            array(
                'address_fields' => $updated_address_fields,
            )
        );
    }

    /**
     * Check condition type and value - return true if condition meets else false
     * 
     * @since   1.0.0
     */
    /**
     * Show notices on checkout page based on the settings defined on backend
     * 
     * @since   1.0.0
     */

    public function woo_checkout_notices($section_data, $section_type)
    {
        if (empty($section_data[$section_type . '_ruleset_message_data'])) {
            return;
        }

        foreach ($section_data[$section_type . '_ruleset_message_data'] as $name => $value) {
            if (!empty($name) && !empty($value)) {
                echo $this->woo_checkout_generate_notices_html($name, $value);
            }
        }
    }

    /**
     * Set the status for terms and conditions checkbox using filter
     */
    public function set_terms_and_conditions_state()
    {
        if (class_exists('Woo_Checkout_Vis_Fields_Blocks') && Woo_Checkout_Vis_Fields_Blocks::is_block_checkout()) {
            return true;
        }

        $term_condition = get_option("{$this->plugin_input_prefix}term_and_condition_checkout_hide");
        if ($term_condition == 'yes') {
            return false;
        } else {
            return true;
        }
    }

    /**
     * Apply other checkout settings from evaluated actions.
     *
     * @param array $other Other checkout actions.
     */
    private function apply_other_checkout_settings($other)
    {
        if (empty($other)) {
            return;
        }

        if (!empty($other['hide_terms'])) {
            update_option("{$this->plugin_input_prefix}term_and_condition_checkout_hide", 'yes');
        }

        if (!empty($other['create_account_hide'])) {
            $this->create_account_hide = 'yes';
        }

        if (!empty($other['create_account_required'])) {
            $this->create_account_required = 'yes';
        }

        if (!empty($other['customer_logged_in_required'])) {
            $this->customer_logged_in_required = 'yes';
        }
    }

    /**
     * Show/Hide the registration on checkout page using woocommerce filters
     */
    public function set_other_checkout_fields_state($fields)
    {
        if (class_exists('Woo_Checkout_Vis_Fields_Blocks') && Woo_Checkout_Vis_Fields_Blocks::is_block_checkout()) {
            return $fields;
        }

        if ($this->create_account_hide == 'yes') {
            // Hide checkbox based on set value
            add_filter('woocommerce_checkout_registration_enabled', '__return_false');
        } elseif ($this->create_account_hide != 'yes' && $this->create_account_required == 'yes') {
            // Required/not-required state of 'create account'
            add_filter('woocommerce_checkout_registration_enabled', '__return_true');   //Override WooCommerce Settings - 'Allow customers to create an account during checkout'
            add_filter('woocommerce_checkout_registration_required', '__return_false'); //Override WooCommerce Settings - Allow customers to place orders without an account
            add_filter('woocommerce_create_account_default_checked', '__return_true');  //'Create account' checkbox "checked" by default
        }

        if ($this->customer_logged_in_required == 'yes') {
            if (!has_action('woocommerce_after_checkout_validation', array($this, 'customer_logged_in_required'))) {
                add_action('woocommerce_after_checkout_validation', array($this, 'customer_logged_in_required'));
            }
        }
        return $fields;
    }

    /**
     * Generate notice and display placing an order if user is not logged-in
     */
    public function customer_logged_in_required()
    {
        if (!is_user_logged_in()) {
            wc_add_notice('User must be logged in to proceed forward.', 'error');
        }
    }

    /**
     * Generate the notice html on the checkout page
     */
    public function woo_checkout_generate_notices_html($notice_type, $notice_message)
    {
        switch ($notice_type) {
            case 'information':
                $html = wc_print_notice($notice_message, "notice");
                break;
            case 'success':
                $html = wc_print_notice($notice_message, "success");
                break;
            case 'warning':
                $html = wc_print_notice($notice_message, "notice");
                break;
            case 'error':
                $html = wc_print_notice($notice_message, "error");
                break;
            default:
                $html = wc_print_notice($notice_message, "notice");
                break;
        }
        return $html;
    }

    /**
     * Remove notices when place order clicked
     */

    public function hide_notices_on_place_order()
    {

        $notices = WC()->session->get('wc_notices', array());

        if (!empty($notices)) {
            wc_clear_notices();
        }
    }
}
