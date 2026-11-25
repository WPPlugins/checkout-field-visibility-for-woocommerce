<?php

defined( 'ABSPATH' ) || exit;

/**
 * The network admin dashboard specific functionality of the plugin. 
 * The admin-specific functionality of the plugin.
 * Defines the functionality for zamartz network admin
 * 
 * @link       https://zamartz.com
 * @since      1.0.0
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Zamartz_Network_Dashboard
{
    /**
     * Incorporate the trait functionalities for Zamartz General in this class
     * @see     zamartz/helper/trait-zamartz-general.php
     * 
     * Incorporate the trait functionalities for RSS methods in this class
     * @see     zamartz/helper/trait-zamartz-rss-methods.php
     */
    use Zamartz_General, Zamartz_RSS_Methods;

    /**
     * Stores RSS feeds to display.
     * 
     * @since    1.0.0
     * @access   public
     * @var      array    $rss_feeds    RSS feeds data.
     */
    public $rss_feeds;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     */
    public function init()
    {

        $is_remove_ads = apply_filters('zamartz_network_is_remove_ads', false);
        $this->is_remove_ads = $is_remove_ads;
        $table_section_array = apply_filters('zamartz_network_dashboard_accordion_settings', array());
        $table_section_array = is_array($table_section_array) ? $table_section_array : array();
        $addon_page_content = apply_filters('zamartz_network_dashboard_accordion_information', array());
        $site_list = apply_filters('zamartz_network_dashboard_active_addons_site_list', array());
        $page_structure = array();

        $table_section_array['row_footer'] = array(
            'is_link' => array(
                'link' => network_admin_url('admin.php?page=zamartz-network-settings&tab=addons'),
                'title' => __("Manage Add-ons", "checkout-field-visibility-for-woocommerce"),
                'alt' => __("Click to see all add-on settings", "checkout-field-visibility-for-woocommerce"),
            )
        );
        $accordion_settings = array(
            'type' => 'simple_accordion',
            'accordion_class' => '',
            'title' => __('My Add-ons', "checkout-field-visibility-for-woocommerce")
        );
        //Printed in place when the column is drawn (since 2.4.3), so every value is escaped where it is printed.
        //As before, the column is empty when no site has an add-on active.
        $page_structure[] = array(
            'desktop_span' => '50',
            'mobile_span' => '100',
            'content' => function () use ($accordion_settings, $table_section_array, $site_list) {
                $site_table_section_array = $this->get_active_addons_site_list($site_list);
                if (empty($site_table_section_array['row_data'])) {
                    return;
                }
                $this->generate_accordion_html($accordion_settings, $table_section_array);
                $this->print_active_addons_site_list($site_table_section_array);
            }
        );

        //Render the second column of the dashboard
        $this->render_dashboard_ad_column($is_remove_ads, $page_structure, $addon_page_content);
    }

    /**
     * Render the accordion for Site with Active Add-ons
     */
    public function render_active_addons_site_list($site_list, $html_content = '')
    {
        //Define settings for Add-on network dashboard accordion
        $table_section_array =  $this->get_active_addons_site_list($site_list);

        if (empty($table_section_array['row_data'])) {
            return '';
        }

        ob_start();
        $this->print_active_addons_site_list($table_section_array);
        return $html_content .= ob_get_clean();
    }

    /**
     * Print the "Site with Active Add-ons" accordion in place.
     *
     * @since 2.4.3
     * @param array $table_section_array  From get_active_addons_site_list().
     */
    public function print_active_addons_site_list($table_section_array)
    {
        $accordion_settings = array(
            'type' => 'simple_accordion',
            'accordion_class' => 'site-active-add-ons',
            'title' => __("Site with Active Add-ons", "checkout-field-visibility-for-woocommerce")
        );
        $this->generate_accordion_html($accordion_settings, $table_section_array);
    }

    /**
     * Generate the table section array settings for the current sites with the add-on active
     */
    public function get_active_addons_site_list($site_list)
    {
        //Define settings for Add-on network dashboard accordion
        $table_section_array = array();
        foreach ((array) $site_list as $domain) {
            if (!is_object($domain)) {
                continue;
            }
            $domain_url = $domain->domain . $domain->path;
            $blog_details = get_blog_details(array('blog_id' => $domain->blog_id));
            $title = is_object($blog_details) ? $blog_details->blogname : '';
            $settings_url = get_admin_url($domain->blog_id, 'admin.php?page=zamartz-settings&tab=addons');
            $table_section_array['row_data'][] = array(
                'data' => array(
                    '<strong>' . esc_html($title . ' (' . $domain_url . ')') . '</strong>',
                    '<a href="' . esc_url($settings_url) . '">' . esc_html__("Site Settings", "checkout-field-visibility-for-woocommerce") . '</a>',
                ),
            );
        }
        return $table_section_array;
    }
}
