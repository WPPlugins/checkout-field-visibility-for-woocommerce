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
        
        //Filter Frontend
        $hide_shipping_fields_toggle = get_option("{$this->plugin_input_prefix}hide_shipping_fields_toggle");
        if ($hide_shipping_fields_toggle === 'yes') {
            add_filter('woocommerce_shipping_fields', array($this, "{$this->plugin_input_prefix}hide_fields"), 20);
        }

        $hide_billing_fields_toggle = get_option("{$this->plugin_input_prefix}hide_billing_fields_toggle");
        if ($hide_billing_fields_toggle === 'yes') {
            add_filter('woocommerce_billing_fields', array($this, "{$this->plugin_input_prefix}hide_fields"), 20);
        }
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
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_last_name"] = get_option("{$this->plugin_input_prefix}{$section_type}_last_name");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_email_address"] = get_option("{$this->plugin_input_prefix}{$section_type}_email_address");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_phone_number"] = get_option("{$this->plugin_input_prefix}{$section_type}_phone_number");

        //Form address fields
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_company"] = get_option("{$this->plugin_input_prefix}{$section_type}_company");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_1"] = get_option("{$this->plugin_input_prefix}{$section_type}_address_line_1");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_2"] = get_option("{$this->plugin_input_prefix}{$section_type}_address_line_2");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_country"] = get_option("{$this->plugin_input_prefix}{$section_type}_country");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_state"] = get_option("{$this->plugin_input_prefix}{$section_type}_state");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_city"] = get_option("{$this->plugin_input_prefix}{$section_type}_city");
        $this->form_data["{$this->plugin_input_prefix}{$section_type}_postal_code"] = get_option("{$this->plugin_input_prefix}{$section_type}_postal_code");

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
        $this->woo_checkout_set_form_data();

        $plugin_status = $this->get_plugin_status();

        if ($plugin_status === false) {

            $array_key_list = array_keys($this->form_data["{$this->plugin_input_prefix}{$section_type}_first_name"]);

            $section_data = $this->get_section_data_array($section_type, $array_key_list[0]);
            
            //Unset field based on current condition
            return $this->woo_checkout_unset_field($section_data, $fields);
        }

        $rule_set_priority = $this->sort_key_by_value_ascending($this->form_data["{$this->plugin_input_prefix}{$section_type}_rule_set_priority"]);
        foreach ($rule_set_priority as $loop_index => $value) {
            $break_loop = false;
            $rule_toggle = $this->form_data["{$this->plugin_input_prefix}{$section_type}_rule_toggle"][$loop_index];
            $condition_subfield = $this->form_data["{$this->plugin_input_prefix}{$section_type}_condition_subfield"][$loop_index];
            if ($rule_toggle == 'yes' && !empty($condition_subfield)) {
                //Stop other rules if current is toggled as yes
                $break_loop = true;
            } elseif (empty($condition_subfield)) {
                continue;
            }

            //Check if current condition matches
            $condition =  $this->form_data["{$this->plugin_input_prefix}{$section_type}_conditions"][$loop_index];
            $operator =  $this->form_data["{$this->plugin_input_prefix}{$section_type}_operator"][$loop_index];

            $is_condition_true = $this->woo_checkout_condition_check($condition, $operator, $condition_subfield);

            if ($is_condition_true === false && $break_loop !== true) {
                continue;
            } elseif ($is_condition_true === false && $break_loop === true) {
                break;
            }

            $section_data = $this->get_section_data_array($section_type, $loop_index);

            //Unset field based on current condition
            $fields = $this->woo_checkout_unset_field($section_data, $fields);

            if ($break_loop) {
                break;
            }
        }
        return $fields;
    }

    /**
     * Get the stauts of the plugin. Check if plugin is paid or free.
     */
    public function get_plugin_status()
    {
        $api_license_key = get_option("{$this->plugin_input_prefix}api_license_key");
        $api_get_response = get_option("{$this->plugin_input_prefix}api_get_response");
        if (!empty($api_license_key) && !empty($api_get_response) && isset($api_get_response->activated) && $api_get_response->activated === true) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * Generate the section data array for unsetting the field based on selected conditions
     */
    public function get_section_data_array($section_type, $loop_index = 0)
    {
        //Current loop section data
        $section_data["{$section_type}_first_name"] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_first_name"][$loop_index];
        $section_data["{$section_type}_last_name"] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_last_name"][$loop_index];
        $section_data["{$section_type}_email"] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_email_address"][$loop_index];
        $section_data["{$section_type}_phone"] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_phone_number"][$loop_index];
        $section_data["{$section_type}_company"] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_company"][$loop_index];
        $section_data["{$section_type}_address_1"] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_1"][$loop_index];
        $section_data["{$section_type}_address_2"] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_address_line_2"][$loop_index];
        $section_data["{$section_type}_country"] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_country"][$loop_index];
        $section_data["{$section_type}_state"] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_state"][$loop_index];
        $section_data["{$section_type}_city"] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_city"][$loop_index];
        $section_data["{$section_type}_postcode"] = $this->form_data["{$this->plugin_input_prefix}{$section_type}_postal_code"][$loop_index];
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
            if ($value === 'yes' && isset($fields[$name])) {
                unset($fields[$name]);
            }
        }
        return $fields;
    }

    /**
     * Check condition type and value - return true if condition meets else false
     * 
     * @since   1.0.0
     */
    public function woo_checkout_condition_check($condition, $operator, $condition_subfield)
    {
        global $woocommerce;

        $condition_type = 'amount';
        switch ($condition) {
            case 'order_total':
                $amount = $woocommerce->cart->total;
                break;
            case 'order_subtotal':
                $amount = $woocommerce->cart->get_cart_subtotal();
                break;
            case 'shipping_amount':
                $amount = $woocommerce->cart->get_cart_shipping_total();
                break;
            case 'tax_amount':
                $amount = $woocommerce->cart->get_total_tax();
                break;
            default:
                $condition_type = 'dropdown';
                break;
        }
        //Check operator that needs to be applied
        if ($condition_type === 'amount') {
            return $this->woo_checkout_check_amount_condition($amount, $operator, $condition_subfield);
        } elseif ($condition_type === 'dropdown') {
            $cart_data = $woocommerce->cart->get_cart();
            if (!empty($cart_data)) {
                return $this->woo_checkout_is_id_exists($condition, $operator, $condition_subfield);
            } else {
                return false;
            }
        }

        return false;
    }

    /**
     * Return boolean based on selected operator and value
     */
    public function woo_checkout_check_amount_condition($amount, $operator, $condition_subfield)
    {
        //Remove any symbols prior to actual value
        $amount = floatval(preg_replace('#[^\d.]#', '', $amount));

        //Operator based conditional check
        if ($operator == 'less_than') {
            return ($amount < $condition_subfield);
        } elseif ($operator == 'greater_than') {
            return ($amount > $condition_subfield);
        } elseif ($operator == 'less_than_equal') {
            return ($amount <= $condition_subfield);
        } elseif ($operator == 'greater_than_equal') {
            return ($amount >= $condition_subfield);
        } elseif ($operator == 'equal') {
            return ($amount == $condition_subfield);
        } else {
            return false;
        }
    }

    /**
     * Check if id exists in the cart. ID can be either product, variation, category or coupon
     * 
     * @since   1.0.0
     */
    public function woo_checkout_is_id_exists($condition, $operator, $condition_subfield)
    {
        $ids_in_cart = $this->woo_checkout_get_cart_id_array($condition);
        foreach ($condition_subfield as $id) {
            if (($operator === 'contains' || $operator === 'is') && in_array($id, $ids_in_cart)) {
                return true;
            } elseif (($operator === 'not_contain' || $operator === 'is_not') && in_array($id, $ids_in_cart)) {
                return false;
            }
        }
        if ($operator === 'contains' || $operator === 'is') {
            return false;
        } else {
            return true;
        }
    }

    /**
     * Checks cart and creates an array with list of all existing ids based on condition type
     * 
     * @since   1.0.0
     */
    public function woo_checkout_get_cart_id_array($condition_type)
    {
        global $woocommerce;
        $cart_data = $woocommerce->cart->get_cart();
        $id_array_list = [];
        if ($condition_type === 'product_in_cart') {
            foreach ($cart_data as $cart) {
                $product_id = $cart['product_id'];
                if (!in_array($product_id, $id_array_list)) {
                    $id_array_list[] = $product_id;
                }
            }
        } elseif ($condition_type === 'product_variations') {
            foreach ($cart_data as $cart) {
                $variation_id = $cart['variation_id'];
                if ($variation_id !== 0 && !in_array($variation_id, $id_array_list)) {
                    $id_array_list[] = $variation_id;
                }
            }
        } elseif ($condition_type === 'product_categories') {
            foreach ($cart_data as $cart) {
                $product_id = $cart['product_id'];
                $product_category_array = get_the_terms($product_id, 'product_cat');
                foreach ($product_category_array as $category) {
                    if (!in_array($category->term_id, $id_array_list)) {
                        $id_array_list[] = $category->term_id;
                    }
                }
            }
        } elseif ($condition_type === 'coupon_applied') {
            $coupons = $woocommerce->cart->get_applied_coupons();
            foreach ($coupons as $coupon_code) {
                $id_array_list[] = wc_get_coupon_id_by_code($coupon_code);
            }
        } elseif ($condition_type === 'customer_roles') {
            if (is_user_logged_in()) {
                $user = wp_get_current_user();
                $id_array_list = (array) $user->roles;
            } else {
                $id_array_list = array();
            }
        }
        return $id_array_list;
    }
}
