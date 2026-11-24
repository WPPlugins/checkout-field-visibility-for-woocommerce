<?php

/**
 * The Zamartz admin status specific functionality of the plugin. 
 * The admin-specific functionality of the plugin.
 * Defines the plugin name, version, and all Zamartz settings related functionality.
 * 
 * @link       https://zamartz.com
 * @since      1.0.0
 * @author     Zachary Martz <zam@zamartz.com>
 */
class Zamartz_Status
{
	/**
	 * Incorporate the trait functionalities for HTML template in this class
	 * 
	 * @see     zamartz/helper/trait-zamartz-html-template.php
	 */
	use Zamartz_HTML_Template;

	/**
	 * Initialize the class and set its properties.
	 *
	 * Draws the site's table first (WordPress, PHP and WooCommerce versions,
	 * and which copy of the shared admin is running), then one table per
	 * plugin from the zamartz_plugin_status filter. A paid add-on adds rows
	 * to its plugin's table with zamartz_plugin_status_rows_<table key>, where
	 * the key is the one the plugin used in the zamartz_plugin_status array
	 * (for example "woo_checkout_table"). Everything printed is escaped; this
	 * screen is what customers screenshot for support, so it never shows a
	 * license key, email or password.
	 *
	 * @since    1.0.0
	 */
	public function init()
	{
		echo '<div class="wrap zamartz-status">';
		echo '<h1>' . esc_html__('ZAMARTZ Status', 'checkout-field-visibility-for-woocommerce') . '</h1>';

		$site_table = $this->get_site_status_table();
		echo $this->generate_simple_table_html($site_table['table_section_array'], $site_table['table_params']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it is built.

		$status_settings_array = apply_filters('zamartz_plugin_status', array());
		foreach ((array) $status_settings_array as $table_key => $settings) {
			if (!is_array($settings) || !isset($settings['table_section_array']) || !is_array($settings['table_section_array'])) {
				continue;
			}
			$table_section_array = $settings['table_section_array'];
			if (is_string($table_key)) {
				$row_data = isset($table_section_array['row_data']) ? (array) $table_section_array['row_data'] : array();
				$table_section_array['row_data'] = (array) apply_filters('zamartz_plugin_status_rows_' . $table_key, $row_data, $table_key);
			}
			$table_params = isset($settings['table_params']) && is_array($settings['table_params']) ? $settings['table_params'] : array();

			echo $this->generate_simple_table_html($table_section_array, $table_params); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it is built.
		}
		echo '</div>';
	}

	/**
	 * The site's table: what support needs to know before anything else.
	 *
	 * @since    2.4.0
	 * @return   array   'table_section_array' and 'table_params', as the zamartz_plugin_status filter uses.
	 */
	public function get_site_status_table()
	{
		$copy_in_use = get_zamartz_admin_copy_in_use();
		$supplied_by = $copy_in_use ? $copy_in_use['plugin_folder'] : __('Unknown', 'checkout-field-visibility-for-woocommerce');

		$other_copies = array();
		foreach (get_zamartz_admin_copies() as $copy) {
			if ($copy_in_use && $copy['path'] === $copy_in_use['path']) {
				continue;
			}
			/* translators: 1: a plugin's folder name, 2: the version its copy announces. */
			$other_copies[] = sprintf(__('%1$s (announces %2$s)', 'checkout-field-visibility-for-woocommerce'), $copy['plugin_folder'], $copy['version']);
		}

		$status_rows = array(
			__('WordPress version', 'checkout-field-visibility-for-woocommerce') => get_bloginfo('version'),
			__('PHP version', 'checkout-field-visibility-for-woocommerce') => PHP_VERSION,
			__('WooCommerce version', 'checkout-field-visibility-for-woocommerce') => defined('WC_VERSION') ? WC_VERSION : __('Not active', 'checkout-field-visibility-for-woocommerce'),
			__('ZAMARTZ admin version in use', 'checkout-field-visibility-for-woocommerce') => defined('WP_ZAMARTZ_ADMIN_VERSION') ? WP_ZAMARTZ_ADMIN_VERSION : '',
			__('ZAMARTZ admin supplied by', 'checkout-field-visibility-for-woocommerce') => $supplied_by,
			__('Other copies on this site', 'checkout-field-visibility-for-woocommerce') => empty($other_copies) ? __('None', 'checkout-field-visibility-for-woocommerce') : implode(', ', $other_copies),
			__('Sharing with zamartz.com', 'checkout-field-visibility-for-woocommerce') => get_option('wp_zamartz_admin_event_tracker') === 'yes' ? __('On', 'checkout-field-visibility-for-woocommerce') : __('Off', 'checkout-field-visibility-for-woocommerce'),
		);

		$row_data = array();
		foreach ($status_rows as $label => $value) {
			$row_data[] = array(
				'column_data' => array(esc_html($label), esc_html((string) $value)),
				'tabindex' => 0,
			);
		}

		return array(
			'table_params' => array(
				'class' => 'zamartz-simple-table widefat',
			),
			'table_section_array' => array(
				'row_head' => array(
					'title' => esc_html__('This site', 'checkout-field-visibility-for-woocommerce'),
					'colspan' => 2,
				),
				'row_data' => $row_data,
			),
		);
	}
}
