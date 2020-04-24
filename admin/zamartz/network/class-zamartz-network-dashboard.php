<?php

/**
 * The network admin dashboard specific functionality of the plugin. 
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
 * Defines the functionality for zamartz network admin
 *
 * @package    Wp_Woo_Checkout_Vis_Fields
 * @subpackage Wp_Woo_Checkout_Vis_Fields/admin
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
        $addon_content = apply_filters('zamartz_network_dashboard_accordion_settings', '');
        $addon_page_content = apply_filters('zamartz_network_dashboard_accordion_information', array());

        $page_structure[] = array(
            'desktop_span' => '50',
            'mobile_span' => '100',
            'content' => $addon_content
        );
        
        //Render the second column of the dashboard
        $this->render_dashboard_ad_column($is_remove_ads, $page_structure, $addon_page_content);
    }
}
