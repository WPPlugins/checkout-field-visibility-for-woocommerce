<?php

/**
 * Common functionality utilized in multiple class files. 
 * 
 * Trait class added to reduce code redundancy. Methods defined here are utilized in various classes for
 * general requirements of the overall Zamartz admin area.
 * 
 *
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
 * @author     Zachary Martz <zam@zamartz.com>
 */
trait Zamartz_General
{
    /**
     * The unique display name of this plugin.
     *
     * @since    1.0.0
     * @access   public
     * @var      string    $plugin_display_name    The string used to store the display name of this plugin.
     */
    public $plugin_display_name;

    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   public
     * @var      string    $plugin_name    The ID of this plugin.
     */
    public $plugin_name;

    /**
     * Stores all path information of the current plugin.
     *
     * @see 	 includes/Wp_Woo_Checkout_Vis_Fields > get_plugin_url()
     * @since    1.0.0
     * @access   private
     * @var      array    $plugin_url    Plugin url data.
     */
    public $plugin_url;

    /**
     * The current plugin api version, paid vs free
     *
     * @since    1.0.0
     * @access   public
     * @var      string    $plugin_api_version    Stores if the plugin is paid or free.
     */
    public $plugin_api_version;

    /**
     * The current plugin api authorization, active or needs purchasing
     *
     * @since    1.0.0
     * @access   public
     * @var      string    $plugin_api_version    Stores the authorization of the plugin
     */
    public $plugin_api_authorization;

    /**
     * General settings for building PAID Add-Ons notice box
     */
    public function get_paid_addons_notice_box_settings()
    {
        return array(
            'type' => 'notice_box',
            'option_settings' => array(
                'title' => 'This section is only active for PAID Add-Ons',
                'type' => 'warning',
                'description' => 'Does it look like something is missing? Maybe, but we offer benifits to anyone who has a paid version of our Plugins / Extensions / Add-ons or Themes. This includes removing ads and activating advanced features.',
                'btn_text' => 'Buy Now',
                'btn_link' => 'https://zamartz.com/shop/'
            )
        );
    }

    /**
     * General settings for building Zamartz Review notice box
     */
    public function get_zamartz_review_notice_box_settings()
    {
        return array(
            'type' => 'notice_box',
            'option_settings' => array(
                'title' => 'If you like Zamartz leave us a <span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span> review.',
                'type' => 'info',
                'description' => 'Thank you in advance! <br>This helps us improve our products and hopefully keep the prices low.',
                'btn_text' => 'Review Now',
                'btn_link' => 'https://profiles.wordpress.org/zamartz/#content-plugins'
            )
        );
    }

    /**
     * Sets the plugin data required in various class files
     * @param   object  Settings instance of the relevant plugin file
     */
    public function set_plugin_data($plugin_settings_instance)
    {
        //Set plugin data
        $this->plugin_url = $plugin_settings_instance->plugin_url;
        $this->plugin_name = $plugin_settings_instance->plugin_name;
        $this->plugin_display_name = $plugin_settings_instance->plugin_display_name;
        $this->plugin_api_version = $plugin_settings_instance->plugin_api_version;
        $this->plugin_api_authorization = $plugin_settings_instance->plugin_api_authorization;
    }

    /**
     * Sets the default information to display on the Zamartz admin and network setting tabs
     */
    public function set_default_page_settings()
    {
        $page_settings[] = array(
            'row_field_settings' => $this->get_paid_addons_notice_box_settings(),
            'page_structure' => array(
                'desktop_span' => '50',
                'mobile_span' => '100',
            ),
        );
        $page_settings[] = array(
            'row_field_settings' => $this->get_zamartz_review_notice_box_settings(),
            'page_structure' => array(
                'desktop_span' => '50',
                'mobile_span' => '100',
            ),
        );
        return $page_settings;
    }

    /**
     * Render the page content for the Zamartz admin and network setting tabs
     * 
     * @param	array	$tab_list		    In-page sub menu navigation settings
     * @param	string	$current_tab		Current selected tab
     * @param	string	$current_section	Current selected section
     * @param	array	$settings	        Settings of the current page content
     */
    public function render_settings_page_content($tab_list, $current_tab, $current_section, $page_data)
    {
        $page_content = array();
        $page_structure = array();
        $i = 0;
        //Get page settings
        if (!isset($page_data['settings']) && empty($page_data['settings'])) {
            $settings = $this->set_default_page_settings();
        } else {
            $settings = $page_data['settings'];
        }

        //Run foreach based on page settings to generate relevant fields
        foreach ($settings as $page_settings) {
            $page_structure[$i] = isset($page_settings['page_structure']) ? $page_settings['page_structure'] : array();
            ob_start();
            if (!empty($page_settings['column_array']) && is_array($page_settings['column_array'])) {
                foreach ($page_settings['column_array'] as $accordion_data) {
                    $accordion_settings = isset($accordion_data['accordion_settings']) ? $accordion_data['accordion_settings'] : array();
                    $table_section_array = isset($accordion_data['table_section_array']) ? $accordion_data['table_section_array'] : array();
                    $table_params = isset($accordion_data['table_params']) ? $accordion_data['table_params'] : array();
                    $this->generate_accordion_html($accordion_settings, $table_section_array, $table_params);
                }
            } elseif (!empty($page_settings['row_field_settings']) && $page_settings['row_field_settings'] != '') {
                $this->get_field_settings($page_settings['row_field_settings']);
            } else {
                $accordion_settings = isset($page_settings['accordion_settings']) ? $page_settings['accordion_settings'] : array();
                $table_section_array = isset($page_settings['table_section_array']) ? $page_settings['table_section_array'] : array();
                $table_params = isset($page_settings['table_params']) ? $page_settings['table_params'] : array();
                $this->generate_accordion_html($accordion_settings, $table_section_array, $table_params);
            }
            $page_structure[$i]['content'] = ob_get_clean();
            $i++;
        }

        //Get page information
        $page_content = isset($page_data['information']) && !empty($page_data['information']) ? $page_data['information'] : '';

        //Generate form
        echo '<form method="post" action="" enctype="multipart/form-data">';
        echo '<div class="wrap">';
        echo '<h2>' . __('Settings', 'wp-zamartz-admin') . '</h2>';
        $section_array = apply_filters("woo_checkout_settings_subnav", $current_tab);
        $this->get_navigation_html($tab_list, $current_tab, $section_array, $current_section);
        if (!empty($page_structure)) {
            echo '<div class="wwcvf">';
            echo '<div id="wwcvf-message"></div>';
            $this->generate_column_html($page_structure, $page_content);
            echo '</div><!-- /.wwcvf -->';
        }
        echo '</div><!--- /.wrap -->';
        echo '</form><!--- /.form -->';
    }

    /**
     * Render the second column page content for the Zamartz admin and network dashboard
     * 
     * @param   boolean $is_remove_ads      Stores true/false for removing/displaying ads
     * @param   array   $page_structure     Settings for displaying content on page
     * @param   array   $page_content       Title or description to display on page
     */
    public function render_dashboard_ad_column($is_remove_ads, $page_structure, $page_content = '')
    {
        //Review notice box
        $settings = $this->get_zamartz_review_notice_box_settings();
        ob_start();
        $this->get_field_settings($settings);
        $second_column = ob_get_clean();


        //Set RSS feeds
        if ($is_remove_ads !== true) {
            $this->set_ads_feed_url();
            $second_column .= $this->rss_feed_setup();

            //Paid addons notice box
            $settings = $this->get_paid_addons_notice_box_settings();
            ob_start();
            $this->get_field_settings($settings);
            $second_column .= ob_get_clean();
        }

        //Define second column
        $page_structure[] = array(
            'desktop_span' => '50',
            'mobile_span' => '100',
            'content' => $second_column
        );

        if (!empty($page_structure)) {
            echo '<div class="wwcvf">
			<div id="wwcvf-message"></div>';
            $this->generate_column_html($page_structure, $page_content);
            echo '</div>';
        }
    }

    /**
     * Check if plugin is active for the current blog id
     * 
     * @param   string  $blog_id            The current domain id
     */
    public function is_plugin_active_zamartz($blog_id)
    {
        $plugin_slug = $this->plugin_name;
        $plugin_to_test = $plugin_slug . '/' . $plugin_slug . '.php';
        if (is_multisite() && is_network_admin()) {
            $plugins = get_site_option('active_sitewide_plugins');
            $is_network_plugin_exists = isset($plugins[$plugin_to_test]);
            //Get active plugin list for current blog
            if (!$is_network_plugin_exists) {
                $active_plugins = get_blog_option($blog_id, 'active_plugins');
                return in_array($plugin_to_test, $active_plugins);
            }
            return $is_network_plugin_exists;
        } elseif (is_multisite()) {
            $active_plugins = get_blog_option($blog_id, 'active_plugins');
            return in_array($plugin_to_test, $active_plugins);
        } else {
            $active_plugins = get_option('active_plugins');
            return in_array($plugin_to_test, $active_plugins);
        }
    }

    /**
     * Check if any of the domain has a paid plugin for network admin settings
     */
    public function is_any_site_plugin_paid_zamartz()
    {
        //If single site
        if (!is_multisite()) {
            $api_license_key = get_option('woo_checkout_api_license_key');
            $api_get_response = get_option('woo_checkout_api_get_response');
            if (!empty($api_license_key) && !empty($api_get_response) && isset($api_get_response->activated) && $api_get_response->activated === true) {
                return true;
            } else {
                return false;
            }
        }

        //Get current domain list
        $domain_list = get_sites();
        foreach ($domain_list as $domain) {
            $blog_id = $domain->blog_id;
            $api_license_key = get_blog_option($blog_id, 'woo_checkout_api_license_key');
            $api_get_response = get_blog_option($blog_id, 'woo_checkout_api_get_response');
            if (!empty($api_license_key) && !empty($api_get_response) && isset($api_get_response->activated) && $api_get_response->activated === true) {
                return true;
            }
        }
        return false;
    }
}
