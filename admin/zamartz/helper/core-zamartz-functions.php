<?php

defined( 'ABSPATH' ) || exit;

/**
 * Functions shared by every copy of the Zamartz admin.
 *
 * Older copies of this file (2.1.3 to 2.3.1) define the first three functions
 * without a function_exists() guard, under the same names. Every function here
 * is guarded, so this file can load after an older copy without a fatal error.
 * The names stay as they are: released plugins call them.
 */

global $zamartz_active_plugin_list;
if (!isset($zamartz_active_plugin_list) || !is_array($zamartz_active_plugin_list)) {
    $zamartz_active_plugin_list = array();
}

if (!function_exists('send_zamartz_tracker_request')) {
    /**
     * Send one anonymous event to zamartz.com, only if the site owner said yes.
     *
     * This is the one place the shared admin contacts zamartz.com for events.
     * The consent check is here, not in the callers, so nothing can send
     * without it. The request does not wait for an answer, so a slow
     * zamartz.com never slows down an admin action.
     *
     * The address and the field names must stay exactly as they are: the
     * receiver on zamartz.com and every released plugin depend on them.
     *
     * @since   1.0.0
     * @param   array   $event_data   'ec' (category), 'ea' (action) and 'el' (label).
     * @return  array|WP_Error        The request result, or a WP_Error when nothing was sent.
     */
    function send_zamartz_tracker_request($event_data)
    {
        if (get_option('wp_zamartz_admin_event_tracker') !== 'yes') {
            return new WP_Error('zamartz_tracker_no_consent', 'The site owner has not agreed to share anonymous events.');
        }

        $cache_string = time();
        $tracker_url =  'https://zamartz.com/?api-secure-refrence&nocache=' . $cache_string;

        $site_hash_url = hash('sha256', get_site_url());

        $tracker_data = array(
            'v'   => '1',
            'cid' => $site_hash_url,
            't'   => 'event',
            'ec'  => isset($event_data['ec']) ? (string) $event_data['ec'] : '',
            'ea'  => isset($event_data['ea']) ? (string) $event_data['ea'] : '',
            'el'  => isset($event_data['el']) ? (string) $event_data['el'] : '',
            'ev'  => '1',
        );

        return wp_remote_request(
            $tracker_url,
            array(
                'method'      => 'GET',
                'timeout'     => 1,
                'redirection' => 5,
                'httpversion' => '1.0',
                'blocking'    => false,
                'headers'     => array(
                    'Content-Type' => 'application/x-www-form-urlencoded'
                ),
                'body'        => $tracker_data,
                'cookies'     => array()
            )
        );
    }
}

if (!function_exists('set_zamartz_active_plugin_list')) {
    /**
     * Set currently active plugins accessing Zamartz Admin
     */
    function set_zamartz_active_plugin_list($current_plugin)
    {
        global $zamartz_active_plugin_list;
        if (!is_array($zamartz_active_plugin_list)) {
            $zamartz_active_plugin_list = array();
        }
        if (!in_array($current_plugin, $zamartz_active_plugin_list)) {
            $zamartz_active_plugin_list[] = $current_plugin;
        }
    }
}

if (!function_exists('get_zamartz_active_plugin_list')) {
    /**
     * Get currently active plugins accessing Zamartz Admin
     */
    function get_zamartz_active_plugin_list()
    {
        global $zamartz_active_plugin_list;
        return is_array($zamartz_active_plugin_list) ? $zamartz_active_plugin_list : array();
    }
}

if (!function_exists('send_zamartz_activation_events')) {
    /**
     * Send an "activate" event for every Zamartz plugin running on this site.
     *
     * Called when the site owner says yes to sharing events. The sender checks
     * consent itself, so calling this without consent sends nothing.
     *
     * @since 2.3.1
     */
    function send_zamartz_activation_events()
    {
        foreach (get_zamartz_active_plugin_list() as $plugin_name) {
            send_zamartz_tracker_request(
                array(
                    'ec' => $plugin_name,
                    'ea' => 'activate',
                    'el' => 'plugin_activated',
                )
            );
        }
    }
}

if (!function_exists('get_zamartz_admin_capability')) {
    /**
     * The capability a user needs to use the ZAMARTZ admin screens and handlers.
     *
     * On a site this is "manage_options", and a site can change it with the
     * zamartz_admin_capability filter. In the network admin it is always
     * "manage_network_options"; the filter does not lower it.
     *
     * @since 2.3.1
     * @param  bool   $is_network_admin  Whether the request comes from the network admin.
     * @return string
     */
    function get_zamartz_admin_capability($is_network_admin = false)
    {
        if ($is_network_admin) {
            return 'manage_network_options';
        }
        $capability = apply_filters('zamartz_admin_capability', 'manage_options');
        return (is_string($capability) && $capability !== '') ? $capability : 'manage_options';
    }
}

if (!function_exists('get_zamartz_admin_request_refusal')) {
    /**
     * Why the current user may not run a ZAMARTZ admin handler, or '' when they may.
     *
     * Allowed means: the user has the ZAMARTZ capability and every extra one
     * named, and the nonce is valid for the action.
     *
     * @since 2.3.1
     * @param  mixed  $nonce_value          The nonce the browser sent.
     * @param  string $nonce_action         The action the nonce was made for.
     * @param  bool   $is_network_admin     Whether the request comes from the network admin.
     * @param  array  $extra_capabilities   Further capabilities the user must have.
     * @return string  '' when allowed, otherwise 'capability' or 'nonce'.
     */
    function get_zamartz_admin_request_refusal($nonce_value, $nonce_action, $is_network_admin = false, $extra_capabilities = array())
    {
        $capabilities = array_merge(array(get_zamartz_admin_capability($is_network_admin)), (array) $extra_capabilities);
        foreach ($capabilities as $capability) {
            if (!current_user_can($capability)) {
                return 'capability';
            }
        }
        if (!is_string($nonce_value) || $nonce_value === '' || !wp_verify_nonce($nonce_value, $nonce_action)) {
            return 'nonce';
        }
        return '';
    }
}

if (!function_exists('is_zamartz_admin_request_allowed')) {
    /**
     * Whether the current user may run a ZAMARTZ admin handler. See get_zamartz_admin_request_refusal().
     *
     * @since 2.3.1
     * @return bool
     */
    function is_zamartz_admin_request_allowed($nonce_value, $nonce_action, $is_network_admin = false, $extra_capabilities = array())
    {
        return get_zamartz_admin_request_refusal($nonce_value, $nonce_action, $is_network_admin, $extra_capabilities) === '';
    }
}

if (!function_exists('get_zamartz_admin_refusal_message')) {
    /**
     * The message a handler answers with when a request is refused.
     *
     * The nonce message is the one handlers have always sent.
     *
     * @since 2.3.1
     * @param  string $refusal_reason  'capability' or 'nonce'.
     * @return string
     */
    function get_zamartz_admin_refusal_message($refusal_reason)
    {
        if ($refusal_reason === 'capability') {
            return __('You are not allowed to do this.', 'checkout-field-visibility-for-woocommerce');
        }
        return __('Nonce could not be verified!', 'checkout-field-visibility-for-woocommerce');
    }
}

if (!function_exists('get_zamartz_posted_value')) {
    /**
     * One value from the POST request, with WordPress's added slashes removed, or '' when absent.
     *
     * Since 2.4.3 the value is also cleaned with sanitize_text_field() where
     * it is read. Every caller (nonces, keys, the review and deactivation
     * answers) already cleaned it that way or more strictly, so nothing it
     * gives them changes. The serialized settings form is read by
     * get_zamartz_posted_form_data(), not through this.
     *
     * @since 2.3.1
     * @param  string $field_name
     * @return string
     */
    function get_zamartz_posted_value($field_name)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers verify the nonce.
        if (!isset($_POST[$field_name]) || !is_scalar($_POST[$field_name])) {
            return '';
        }
        //Cleaned where it is read (since 2.4.3, WordPress.org's automated check); every caller cleaned it further already
        return sanitize_text_field(wp_unslash((string) $_POST[$field_name])); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }
}

if (!function_exists('is_zamartz_network_admin_request')) {
    /**
     * Whether an Ajax request was sent from a network admin screen.
     *
     * admin-ajax.php is never itself a network admin screen, so the shared
     * script sends "is_network_admin". Saying yes only raises the capability
     * needed, so a browser cannot use it to get past a check.
     *
     * @since 2.3.1
     * @return bool
     */
    function is_zamartz_network_admin_request()
    {
        if (is_network_admin()) {
            return true;
        }
        return filter_var(get_zamartz_posted_value('is_network_admin'), FILTER_VALIDATE_BOOLEAN) === true;
    }
}

if (!function_exists('sanitize_zamartz_setting_value')) {
    /**
     * Clean one submitted setting value before it is saved, arrays included.
     *
     * Removes HTML tags (and the contents of script and style elements) and
     * invalid UTF-8. Leaves everything else as typed: quotes, apostrophes,
     * ampersands, percent signs, a lone "<", and line breaks. The settings
     * hold plain text (choices, selectors, keys, passwords), so stricter
     * cleaning such as sanitize_text_field() would change values people typed
     * (it removes "%" followed by two hex digits, which a password can contain).
     *
     * @since 2.3.1
     * @param  mixed $value
     * @return mixed
     */
    function sanitize_zamartz_setting_value($value)
    {
        if (is_array($value)) {
            $clean_values = array();
            foreach ($value as $key => $item) {
                $clean_values[$key] = sanitize_zamartz_setting_value($item);
            }
            return $clean_values;
        }
        if (!is_string($value)) {
            return $value;
        }
        if (function_exists('wp_check_invalid_utf8')) {
            $value = wp_check_invalid_utf8($value);
        }
        $value = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $value);
        $value = preg_replace('@<[a-zA-Z/!?][^>]*>@', '', $value);
        return $value;
    }
}

if (!function_exists('is_zamartz_option_name_allowed')) {
    /**
     * Whether a settings save may write this field: its name must start with the caller's prefix.
     *
     * The prefix must not be empty. A name of the form "<prefix>__remove__<name>"
     * is allowed too; the save then writes <name> (Shop Page Manager uses this
     * to save WooCommerce's own options from its screen).
     *
     * @since 2.3.1
     * @param  string $field_name    The submitted field name.
     * @param  string $option_prefix The caller's prefix, such as "woo_checkout_".
     * @return bool
     */
    function is_zamartz_option_name_allowed($field_name, $option_prefix)
    {
        if (!is_string($option_prefix) || $option_prefix === '' || !is_string($field_name) || $field_name === '') {
            return false;
        }
        if (strpos($field_name, $option_prefix) !== 0) {
            return false;
        }
        $remove_marker = $option_prefix . '__remove__';
        if (strpos($field_name, $remove_marker) === 0 && strlen($field_name) === strlen($remove_marker)) {
            return false;
        }
        return true;
    }
}

if (!function_exists('get_zamartz_setting_option_name')) {
    /**
     * The option a submitted field is saved to: the field name, or for "<prefix>__remove__<name>", <name>.
     *
     * @since 2.3.1
     */
    function get_zamartz_setting_option_name($field_name, $option_prefix)
    {
        $remove_marker = $option_prefix . '__remove__';
        if ($option_prefix !== '' && strpos($field_name, $remove_marker) === 0) {
            return substr($field_name, strlen($remove_marker));
        }
        return $field_name;
    }
}

if (!function_exists('get_zamartz_admin_screen_rules')) {
    /**
     * The WooCommerce settings screens where released Zamartz plugins draw the shared admin's
     * accordions and forms. Each rule is the "tab" and, when needed, the "section" in the address.
     *
     * Checkout Field Visibility: tab=billing_field_visibility, and tab=shipping&section=shipping_field_visibility.
     * Shop Page Manager: tab=products&section=shop_page_manager.
     * Disqus Comments and Ratings: tab=products&section=disqus_comments_ratings.
     *
     * @since 2.3.1
     * @return array
     */
    function get_zamartz_admin_screen_rules()
    {
        return array(
            array('tab' => 'billing_field_visibility', 'section' => ''),
            array('tab' => 'shipping', 'section' => 'shipping_field_visibility'),
            array('tab' => 'products', 'section' => 'shop_page_manager'),
            array('tab' => 'products', 'section' => 'disqus_comments_ratings'),
        );
    }
}

if (!function_exists('should_zamartz_admin_load_assets')) {
    /**
     * Whether the shared admin's scripts and styles belong on this admin screen.
     *
     * Yes on the ZAMARTZ screens, the Plugins screen (the deactivation pop-up),
     * the WooCommerce settings screens listed in get_zamartz_admin_screen_rules(),
     * the Customizer (Shop Page Manager's controls) and the product editor
     * (Disqus Comments and Ratings' product box). Any other screen can opt in
     * with the zamartz_admin_load_assets filter, which receives the screen id.
     *
     * @since 2.3.1
     * @param  string $screen_id          The current screen id, such as "plugins".
     * @param  array  $request_arguments  The address's query values (tab, section). Defaults to $_GET.
     * @return bool
     */
    function should_zamartz_admin_load_assets($screen_id, $request_arguments = null)
    {
        $screen_id = (string) $screen_id;
        if ($request_arguments === null) {
            // preflight-reviewed: only compared with screen names below (is_string checked) to choose which files to load.
            $request_arguments = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only read to choose which files to load.
        }
        $current_tab = isset($request_arguments['tab']) && is_string($request_arguments['tab']) ? $request_arguments['tab'] : '';
        $current_section = isset($request_arguments['section']) && is_string($request_arguments['section']) ? $request_arguments['section'] : '';

        $should_load = false;
        if (strpos($screen_id, 'zamartz') !== false) {
            $should_load = true;
        } elseif (in_array($screen_id, array('plugins', 'plugins-network', 'customize', 'product'), true)) {
            $should_load = true;
        } elseif ($screen_id === 'woocommerce_page_wc-settings') {
            foreach (get_zamartz_admin_screen_rules() as $screen_rule) {
                if ($current_tab === $screen_rule['tab'] && ($screen_rule['section'] === '' || $current_section === $screen_rule['section'])) {
                    $should_load = true;
                    break;
                }
            }
        }

        return (bool) apply_filters('zamartz_admin_load_assets', $should_load, $screen_id);
    }
}

if (!function_exists('get_zamartz_posted_form_data')) {
    /**
     * The settings form the shared script posts, as an array of field name => value.
     *
     * The script sends the whole form as one serialized string ("form_data").
     * It is read with WordPress's slashes removed and nothing else done to it,
     * then split into fields. Each value is cleaned later, field by field.
     *
     * Plugins written before 2.4.0 read it with filter_input() and PHP's
     * string-sanitizing filter (deprecated in PHP 8.1). That turned an
     * apostrophe into "&#39;", and the "&" then split the string, so
     * "We don't ship" was saved as "We don". Plugin handlers should read the
     * form with this function instead.
     *
     * @since 2.4.0
     * @param  string $field_name  The POST field that holds the serialized form.
     * @return array
     */
    function get_zamartz_posted_form_data($field_name = 'form_data')
    {
        $form_fields = array();
        /*
         * The form is URL-encoded by the script (jQuery's serialize()), so it
         * holds no tags and no spaces: wp_strip_all_tags() leaves it exactly as
         * it is, and removes tags from anything else posted there (since 2.4.3).
         */
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers verify the nonce.
        $form_string = isset($_POST[$field_name]) && is_string($_POST[$field_name]) ? wp_strip_all_tags(wp_unslash($_POST[$field_name])) : '';
        parse_str($form_string, $form_fields);
        return is_array($form_fields) ? $form_fields : array();
    }
}

if (!function_exists('get_zamartz_requested_value')) {
    /**
     * One value from the address (GET), as a key: lower case letters, digits, "_" and "-" only, or '' when absent.
     *
     * Used for the tab and section of the settings screen, which only choose
     * what to show.
     *
     * @since 2.4.0
     * @param  string $field_name
     * @return string
     */
    function get_zamartz_requested_value($field_name)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
        if (!isset($_GET[$field_name]) || !is_string($_GET[$field_name])) {
            return '';
        }
        return sanitize_key(wp_unslash($_GET[$field_name])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }
}

if (!function_exists('get_zamartz_allowed_admin_html')) {
    /**
     * The HTML the shared admin lets through in labels, titles, descriptions and table cells.
     *
     * WordPress's post HTML, plus the form controls and accessibility
     * attributes the settings screens draw. Scripts, event attributes such
     * as onclick, and "javascript:" addresses are removed by wp_kses().
     *
     * @since 2.4.0
     * @return array  Allowed tags and attributes, in wp_kses()'s format.
     */
    function get_zamartz_allowed_admin_html()
    {
        static $allowed_html = null;
        if ($allowed_html !== null) {
            return $allowed_html;
        }

        $common_attributes = array(
            'class' => true,
            'id' => true,
            'style' => true,
            'title' => true,
            'role' => true,
            'tabindex' => true,
            'aria-label' => true,
            'aria-describedby' => true,
            'aria-labelledby' => true,
            'aria-controls' => true,
            'aria-current' => true,
            'aria-expanded' => true,
            'aria-hidden' => true,
            'aria-live' => true,
            //Since 2.4.3, when every label, note and table cell is printed through wp_kses() with this list
            'aria-atomic' => true,
            'aria-busy' => true,
            'aria-checked' => true,
            'aria-disabled' => true,
            'aria-haspopup' => true,
            'aria-invalid' => true,
            'aria-modal' => true,
            'aria-owns' => true,
            'aria-pressed' => true,
            'aria-required' => true,
            'aria-selected' => true,
            'hidden' => true,
            'data-*' => true,
        );
        $form_controls = array(
            'input' => array('type' => true, 'name' => true, 'value' => true, 'checked' => true, 'readonly' => true, 'disabled' => true, 'required' => true, 'min' => true, 'max' => true, 'step' => true, 'placeholder' => true, 'maxlength' => true, 'size' => true, 'pattern' => true, 'autocomplete' => true, 'multiple' => true, 'form' => true, 'list' => true, 'inputmode' => true, 'accept' => true),
            'select' => array('name' => true, 'multiple' => true, 'required' => true, 'disabled' => true, 'size' => true, 'autocomplete' => true, 'form' => true),
            'option' => array('value' => true, 'selected' => true, 'disabled' => true, 'label' => true),
            'optgroup' => array('label' => true, 'disabled' => true),
            'textarea' => array('name' => true, 'rows' => true, 'cols' => true, 'readonly' => true, 'required' => true, 'placeholder' => true, 'disabled' => true, 'autocomplete' => true, 'maxlength' => true, 'form' => true),
            'button' => array('type' => true, 'name' => true, 'value' => true, 'disabled' => true, 'form' => true),
            'label' => array('for' => true),
            'fieldset' => array('disabled' => true, 'name' => true),
            'legend' => array(),
        );

        /*
         * Inline SVG (since 2.4.3): icons in notes and labels, and the chart
         * previews Chart Blocks shows in additional_content. Names are in
         * lower case, as wp_kses() looks them up (viewBox is "viewbox"; a
         * browser puts the case back when it reads the page).
         */
        $svg_attribute_names = array(
            'xmlns', 'version', 'viewbox', 'preserveaspectratio', 'focusable', 'overflow',
            'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'dx', 'dy', 'd', 'points',
            'width', 'height', 'pathlength', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width',
            'stroke-opacity', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-linecap', 'stroke-linejoin',
            'stroke-miterlimit', 'opacity', 'transform', 'text-anchor', 'dominant-baseline', 'alignment-baseline',
            'font-size', 'font-weight', 'font-family', 'vector-effect', 'shape-rendering', 'visibility', 'display',
            'mask', 'clip-path', 'clip-rule', 'maskunits', 'maskcontentunits', 'clippathunits', 'gradientunits',
            'gradienttransform', 'offset', 'stop-color', 'stop-opacity', 'href',
        );
        $svg_attributes = array_fill_keys($svg_attribute_names, true);
        foreach (array('svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'title', 'desc', 'defs', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'use', 'symbol', 'pattern') as $svg_element) {
            $form_controls[$svg_element] = $svg_attributes;
        }

        $allowed_html = wp_kses_allowed_html('post');
        foreach ($form_controls as $tag_name => $attributes) {
            $allowed_html[$tag_name] = isset($allowed_html[$tag_name]) ? array_merge($allowed_html[$tag_name], $attributes) : $attributes;
        }
        //Table cells and parts a plugin's own markup uses (since 2.4.3)
        foreach (array('th', 'td') as $cell_element) {
            $allowed_html[$cell_element] = array_merge(isset($allowed_html[$cell_element]) ? $allowed_html[$cell_element] : array(), array('colspan' => true, 'rowspan' => true, 'headers' => true, 'scope' => true, 'abbr' => true, 'valign' => true));
        }
        foreach (array('tr', 'tbody', 'thead', 'tfoot', 'table') as $table_element) {
            $allowed_html[$table_element] = array_merge(isset($allowed_html[$table_element]) ? $allowed_html[$table_element] : array(), array('valign' => true));
        }
        foreach (array('figure', 'figcaption', 'caption', 'colgroup', 'col', 'small', 'cite', 'code', 'sup', 'sub', 'abbr') as $text_element) {
            if (!isset($allowed_html[$text_element])) {
                $allowed_html[$text_element] = array();
            }
        }
        $allowed_html['canvas'] = array('width' => true, 'height' => true);
        $allowed_html['col']['span'] = true;
        $allowed_html['colgroup']['span'] = true;
        foreach ($allowed_html as $tag_name => $attributes) {
            $allowed_html[$tag_name] = array_merge($common_attributes, is_array($attributes) ? $attributes : array());
        }
        return $allowed_html;
    }
}

if (!function_exists('get_zamartz_allowed_plugin_html')) {
    /**
     * The allow-list the shared admin prints plugin-supplied HTML with, after the zamartz_admin_allowed_html filter.
     *
     * $context is 'text' for labels, titles, descriptions, notes, help
     * text and table cells, and 'markup' for markup a plugin built itself
     * (a field's 'additional_content', a column's 'content'), which may
     * also hold a style element (Chart Blocks' site colors). A plugin
     * extends the list for its own content with the filter:
     *
     *     add_filter( 'zamartz_admin_allowed_html', function ( $allowed_html, $context ) {
     *         $allowed_html['meter'] = array( 'value' => true, 'min' => true, 'max' => true );
     *         return $allowed_html;
     *     }, 10, 2 );
     *
     * @since 2.4.3
     * @param  string $context  'text' or 'markup'.
     * @return array  Allowed tags and attributes, in wp_kses()'s format.
     */
    function get_zamartz_allowed_plugin_html($context = 'text')
    {
        $allowed_html = get_zamartz_allowed_admin_html();
        if ($context === 'markup') {
            $allowed_html['style'] = array('media' => true, 'id' => true);
        }
        $filtered_html = apply_filters('zamartz_admin_allowed_html', $allowed_html, $context);
        return is_array($filtered_html) ? $filtered_html : $allowed_html;
    }
}

if (!function_exists('zamartz_allow_plugin_styles')) {
    /**
     * Let the colors plugins write in style attributes through wp_kses() while the shared admin draws (since 2.4.3).
     *
     * WordPress's safecss_filter_attr() removes declarations with rgb(),
     * rgba(), hsl() or hsla() colors (it lets var() and calc() through).
     * Plugins pass such colors in their markup (Chart Blocks' previews and
     * pills). While the shared admin draws, a declaration whose only
     * brackets are such colors with plain numbers is allowed, and the CSS
     * property "x" (SVG) is added; nothing else changes, so url(),
     * expression() and the like are still removed. Calls nest: the
     * filters are on from the first zamartz_allow_plugin_styles() until the
     * matching zamartz_stop_allowing_plugin_styles().
     *
     * @since 2.4.3
     */
    function zamartz_allow_plugin_styles()
    {
        $GLOBALS['zamartz_plugin_styles_depth'] = isset($GLOBALS['zamartz_plugin_styles_depth']) ? $GLOBALS['zamartz_plugin_styles_depth'] + 1 : 1;
        if ($GLOBALS['zamartz_plugin_styles_depth'] === 1) {
            add_filter('safe_style_css', 'zamartz_add_plugin_style_properties');
            add_filter('safecss_filter_attr_allow_css', 'zamartz_allow_plugin_color_functions', 10, 2);
        }
    }
}

if (!function_exists('zamartz_stop_allowing_plugin_styles')) {
    /**
     * The end of zamartz_allow_plugin_styles(): wp_kses() is back to WordPress's own rules once the outermost call ends.
     *
     * @since 2.4.3
     */
    function zamartz_stop_allowing_plugin_styles()
    {
        $depth = isset($GLOBALS['zamartz_plugin_styles_depth']) ? $GLOBALS['zamartz_plugin_styles_depth'] - 1 : 0;
        $GLOBALS['zamartz_plugin_styles_depth'] = max(0, $depth);
        if ($depth <= 0) {
            remove_filter('safe_style_css', 'zamartz_add_plugin_style_properties');
            remove_filter('safecss_filter_attr_allow_css', 'zamartz_allow_plugin_color_functions', 10);
        }
    }
}

if (!function_exists('zamartz_add_plugin_style_properties')) {
    /**
     * Hooked to safe_style_css while the shared admin draws: adds the SVG property "x".
     *
     * @since 2.4.3
     * @param  array $properties
     * @return array
     */
    function zamartz_add_plugin_style_properties($properties)
    {
        return array_values(array_unique(array_merge((array) $properties, array('x'))));
    }
}

if (!function_exists('zamartz_allow_plugin_color_functions')) {
    /**
     * Hooked to safecss_filter_attr_allow_css while the shared admin draws: allows rgb(), rgba(), hsl() and hsla() colors with plain numbers.
     *
     * WordPress has already taken var(), calc() and the like out of the
     * declaration it tests. This takes those colors out too, and tests
     * what is left as WordPress does. The same rule as Chart Blocks'
     * Zamartz_Chart_Blocks_Allowed_Markup::allow_color_functions().
     *
     * @since 2.4.3
     * @param  bool   $allow_css        Whether WordPress allows the declaration.
     * @param  string $css_test_string  The declaration WordPress tested.
     * @return bool
     */
    function zamartz_allow_plugin_color_functions($allow_css, $css_test_string)
    {
        if ($allow_css || !is_string($css_test_string)) {
            return $allow_css;
        }
        $number = '[-+]?(?:\\d+(?:\\.\\d+)?|\\.\\d+)(?:%|deg)?';
        $color_pattern = '/\\b(?:rgba?|hsla?)\\(\\s*' . $number . '(?:\\s*,\\s*|\\s+)' . $number . '(?:\\s*,\\s*|\\s+)' . $number . '(?:\\s*[,\\/]\\s*' . $number . ')?\\s*\\)/i';
        $without_colors = preg_replace($color_pattern, '', $css_test_string);
        return $without_colors !== null && preg_match('%[\\\\(&=}]|/\\*%', $without_colors) === 0;
    }
}

if (!function_exists('zamartz_kses_admin_html')) {
    /**
     * Clean a piece of HTML for the shared admin's screens. See get_zamartz_allowed_admin_html().
     *
     * @since 2.4.0
     * @param  mixed $html
     * @return string
     */
    function zamartz_kses_admin_html($html)
    {
        if (!is_scalar($html)) {
            return '';
        }
        return wp_kses((string) $html, get_zamartz_allowed_plugin_html());
    }
}

if (!function_exists('get_zamartz_admin_link_address')) {
    /**
     * A link address that is safe to print.
     *
     * Older callers use "javascript:void(0)" for links that a script handles.
     * That becomes "#" (the shared script stops the jump); any other address
     * goes through esc_url().
     *
     * @since 2.4.0
     * @param  mixed $address
     * @return string  Escaped, ready for an href attribute.
     */
    function get_zamartz_admin_link_address($address)
    {
        $address = is_scalar($address) ? trim((string) $address) : '';
        if ($address === '' || stripos($address, 'javascript:') === 0) {
            return '#';
        }
        return esc_url($address);
    }
}

if (!function_exists('get_zamartz_admin_link_url')) {
    /**
     * A link address, not yet escaped: "#" for an empty or "javascript:" address.
     *
     * Print it with esc_url() where it is printed (WordPress.org's automated
     * check accepts escaping only at the point of output).
     * get_zamartz_admin_link_address() returns the same address escaped.
     *
     * @since 2.4.3
     * @param  mixed $address
     * @return string
     */
    function get_zamartz_admin_link_url($address)
    {
        $address = is_scalar($address) ? trim((string) $address) : '';
        if ($address === '' || stripos($address, 'javascript:') === 0) {
            return '#';
        }
        return $address;
    }
}

if (!function_exists('get_zamartz_scalar_text')) {
    /**
     * A label, title or note as text: '' for anything that is not a string or number.
     *
     * For printing through wp_kses() with get_zamartz_allowed_admin_html(),
     * as zamartz_kses_admin_html() does.
     *
     * @since 2.4.3
     * @param  mixed $value
     * @return string
     */
    function get_zamartz_scalar_text($value)
    {
        return is_scalar($value) ? (string) $value : '';
    }
}

if (!function_exists('get_zamartz_plan_label')) {
    /**
     * The words shown for a plugin's plan, from its fixed key.
     *
     * The key ('Free' or 'Paid') is what code compares: older plugins check
     * `$this->plugin_api_version === 'Free'`. Only the label shown to people
     * is translated, so a translation can never change what a plugin does.
     *
     * @since 2.4.0
     * @param  string $plan_key  'Free' or 'Paid'.
     * @return string
     */
    function get_zamartz_plan_label($plan_key)
    {
        if ($plan_key === 'Paid') {
            return __('Paid', 'checkout-field-visibility-for-woocommerce');
        }
        if ($plan_key === 'Free') {
            return __('Free', 'checkout-field-visibility-for-woocommerce');
        }
        return is_scalar($plan_key) ? (string) $plan_key : '';
    }
}

if (!function_exists('get_zamartz_admin_copies')) {
    /**
     * Every copy of the shared admin that a plugin on this site announced, newest first.
     *
     * Read from the $zamartz_admin_version global, which each plugin fills on
     * plugins_loaded at priority 11 with its option prefix as the key.
     *
     * @since 2.4.0
     * @return array  Each with 'prefix', 'version', 'path' (the main class file) and 'plugin_folder'.
     */
    function get_zamartz_admin_copies()
    {
        global $zamartz_admin_version;
        $copies = array();
        if (!is_array($zamartz_admin_version)) {
            return $copies;
        }
        foreach ($zamartz_admin_version as $option_prefix => $copy) {
            if (!is_array($copy) || empty($copy['path']) || !is_string($copy['path'])) {
                continue;
            }
            $copies[] = array(
                'prefix' => (string) $option_prefix,
                'version' => isset($copy['version']) && is_scalar($copy['version']) ? (string) $copy['version'] : '',
                'path' => $copy['path'],
                'plugin_folder' => basename(dirname($copy['path'], 3)),
            );
        }
        usort(
            $copies,
            static function ($first_copy, $second_copy) {
                return version_compare($second_copy['version'], $first_copy['version']);
            }
        );
        return $copies;
    }
}

if (!function_exists('get_zamartz_admin_copy_in_use')) {
    /**
     * The announced copy that is running: the one whose folder holds this file.
     *
     * @since 2.4.0
     * @return array|null  One entry from get_zamartz_admin_copies(), or null when no plugin announced this folder.
     */
    function get_zamartz_admin_copy_in_use()
    {
        $folder_in_use = realpath(dirname(__DIR__));
        foreach (get_zamartz_admin_copies() as $copy) {
            if (realpath(dirname($copy['path'])) === $folder_in_use) {
                return $copy;
            }
        }
        return null;
    }
}

if (!function_exists('is_zamartz_outside_content_allowed')) {
    /**
     * Whether the dashboard may ask zamartz.com for its news and offers on this page view.
     *
     * Only when the site owner agreed to share with ZAMARTZ (the option
     * wp_zamartz_admin_event_tracker is "yes"), or when this user just asked
     * for it with the dashboard's "Load them now" button (a link with a
     * nonce). Answers are cached, so even then zamartz.com is asked at most
     * once a day per feed.
     *
     * @since 2.4.0
     * @return bool
     */
    function is_zamartz_outside_content_allowed()
    {
        if (get_option('wp_zamartz_admin_event_tracker') === 'yes') {
            return true;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked below.
        $nonce_value = isset($_GET['zamartz_load_outside_content']) && is_string($_GET['zamartz_load_outside_content']) ? sanitize_text_field(wp_unslash($_GET['zamartz_load_outside_content'])) : '';
        if ($nonce_value === '') {
            return false;
        }
        return is_zamartz_admin_request_allowed($nonce_value, 'zamartz-load-outside-content', is_network_admin());
    }
}

if (!function_exists('get_zamartz_dashboard_box_keys')) {
    /**
     * The boxes on the ZAMARTZ dashboard a user can close, by key. The only keys the close handler accepts.
     *
     * @since 2.4.0
     * @return array
     */
    function get_zamartz_dashboard_box_keys()
    {
        return array('review', 'paid_addons');
    }
}

if (!function_exists('get_zamartz_dismissed_boxes_meta_key')) {
    /**
     * The user meta key that remembers which dashboard boxes a user closed.
     *
     * @since 2.4.0
     * @return string
     */
    function get_zamartz_dismissed_boxes_meta_key()
    {
        return 'zamartz_dismissed_dashboard_boxes';
    }
}

if (!function_exists('get_zamartz_dismissed_dashboard_boxes')) {
    /**
     * The keys of the dashboard boxes the current user closed. Unknown keys in the stored value are ignored.
     *
     * @since 2.4.0
     * @return array
     */
    function get_zamartz_dismissed_dashboard_boxes()
    {
        $stored_keys = get_user_meta(get_current_user_id(), get_zamartz_dismissed_boxes_meta_key(), true);
        if (!is_array($stored_keys)) {
            return array();
        }
        return array_values(array_intersect(get_zamartz_dashboard_box_keys(), $stored_keys));
    }
}

if (!function_exists('is_zamartz_dashboard_box_dismissed')) {
    /**
     * Whether the current user closed one dashboard box.
     *
     * @since 2.4.0
     * @param  string $box_key  One of get_zamartz_dashboard_box_keys().
     * @return bool
     */
    function is_zamartz_dashboard_box_dismissed($box_key)
    {
        return in_array($box_key, get_zamartz_dismissed_dashboard_boxes(), true);
    }
}

if (!function_exists('dismiss_zamartz_dashboard_box')) {
    /**
     * Remember, for the current user, that a dashboard box was closed.
     *
     * @since 2.4.0
     * @param  string $box_key  One of get_zamartz_dashboard_box_keys(). Anything else is refused.
     * @return bool  Whether the key is a known box (and so is now remembered as closed).
     */
    function dismiss_zamartz_dashboard_box($box_key)
    {
        if (!in_array($box_key, get_zamartz_dashboard_box_keys(), true)) {
            return false;
        }
        $dismissed_keys = get_zamartz_dismissed_dashboard_boxes();
        if (!in_array($box_key, $dismissed_keys, true)) {
            $dismissed_keys[] = $box_key;
            update_user_meta(get_current_user_id(), get_zamartz_dismissed_boxes_meta_key(), $dismissed_keys);
        }
        return true;
    }
}

if (!function_exists('get_zamartz_feed_campaign_source')) {
    /**
     * The utm_source on the links in the dashboard's news and offers.
     *
     * When the site shares with ZAMARTZ (wp_zamartz_admin_event_tracker is "yes")
     * it is the site's title, as a lower case slug. Otherwise (the feeds were
     * loaded once with "Load them now") it is the fixed value
     * "zamartz-plugin-admin", so the site's name is not passed to zamartz.com.
     * A title that leaves nothing after slugging also gets the fixed value.
     *
     * The value is plain letters, digits and hyphens; encode it with rawurlencode() when it goes into an address.
     *
     * @since 2.4.0
     * @return string
     */
    function get_zamartz_feed_campaign_source()
    {
        $fixed_source = 'zamartz-plugin-admin';
        if (get_option('wp_zamartz_admin_event_tracker') !== 'yes') {
            return $fixed_source;
        }
        $site_title_slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9-]+/', '-', (string) get_bloginfo('name')), '-'));
        return $site_title_slug !== '' ? $site_title_slug : $fixed_source;
    }
}

if (!function_exists('get_zamartz_tab_page_settings')) {
    /**
     * Build the settings and information of one section of the Plugins or Paid Add-Ons tab.
     *
     * A section that answers its own hook is the only one built:
     *
     *     zamartz_admin_plugin_settings_<section>      (Plugins tab)
     *     zamartz_admin_plugin_information_<section>
     *     zamartz_admin_addon_settings_<section>       (Paid Add-Ons tab)
     *     zamartz_admin_addon_information_<section>
     *
     * The settings filter receives the section's list of page settings (the
     * same shape one section has in the older filters), so a paid add-on can
     * hook it at a later priority and add its fields into the same section.
     *
     * Otherwise every plugin builds its whole screen through the older
     * filters (zamartz_admin_plugin_settings, zamartz_admin_addon_settings
     * and their information filters), and the screen keeps the one section
     * being viewed. Plugins released before 2.4.0 work this way.
     *
     * The section shown when none is asked for is the first in the tab's
     * sub-navigation (the zamartz_settings_subnav filter).
     *
     * @since 2.4.0
     * @param  string $hook_name_part   'plugin' or 'addon'.
     * @param  string $tab_slug         'plugins' or 'addons'.
     * @param  string $current_section  The section asked for in the address, or ''.
     * @return array  'settings' and 'information', each section slug => data.
     */
    function get_zamartz_tab_page_settings($hook_name_part, $tab_slug, $current_section)
    {
        $section_list = apply_filters('zamartz_settings_subnav', array());
        $tab_sections = (is_array($section_list) && isset($section_list[$tab_slug]) && is_array($section_list[$tab_slug])) ? $section_list[$tab_slug] : array();

        $section = (string) $current_section;
        if ($section === '' || (!isset($tab_sections[$section]) && !has_filter("zamartz_admin_{$hook_name_part}_settings_{$section}"))) {
            $section = empty($tab_sections) ? $section : (string) key($tab_sections);
        }

        if ($section !== '' && has_filter("zamartz_admin_{$hook_name_part}_settings_{$section}")) {
            $section_settings = apply_filters("zamartz_admin_{$hook_name_part}_settings_{$section}", array(), $section);
            if (!empty($section_settings) && is_array($section_settings)) {
                $section_information = apply_filters("zamartz_admin_{$hook_name_part}_information_{$section}", array(), $section);
                return array(
                    'settings' => array($section => $section_settings),
                    'information' => array($section => is_array($section_information) ? $section_information : array()),
                );
            }
        }

        return array(
            'settings' => apply_filters("zamartz_admin_{$hook_name_part}_settings", array()),
            'information' => apply_filters("zamartz_admin_{$hook_name_part}_information", array()),
        );
    }
}

if (!function_exists('get_zamartz_outside_request_timeout')) {
    /**
     * How long, in seconds, the dashboard waits for zamartz.com before giving up.
     *
     * @since 2.4.0
     * @return int
     */
    function get_zamartz_outside_request_timeout()
    {
        return 3;
    }
}

if (!function_exists('is_zamartz_late_value')) {
    /**
     * Whether a value is a late value: a closure or array( object or class, method ), called when the screen is drawn.
     *
     * A plain string is never a late value, even when it is the name of a
     * function ("date" is a label, not a call).
     *
     * @since 2.4.1
     * @param  mixed $value
     * @return bool
     */
    function is_zamartz_late_value($value)
    {
        if ($value instanceof Closure) {
            return true;
        }
        return is_array($value)
            && array_keys($value) === array(0, 1)
            && (is_object($value[0]) || is_string($value[0]))
            && is_string($value[1])
            && is_callable($value);
    }
}

if (!function_exists('resolve_zamartz_late_value')) {
    /**
     * The value itself, or what a late value returns. See is_zamartz_late_value().
     *
     * Lets a section be registered before init with labels that are
     * translated only when they are shown (WordPress warns when a
     * translation is loaded before init).
     *
     * @since 2.4.1
     * @param  mixed $value
     * @return mixed
     */
    function resolve_zamartz_late_value($value)
    {
        return is_zamartz_late_value($value) ? call_user_func($value) : $value;
    }
}

if (!function_exists('get_zamartz_callable_parameter_count')) {
    /**
     * How many arguments a callable takes, so it is never handed more than it declares.
     *
     * A closure or method written for 2.4.1 takes no arguments; one written
     * for 2.4.2 may take the drawing context. A function that takes any number
     * of arguments (...$arguments) counts as taking all of them.
     *
     * @since 2.4.2
     * @param  callable $callback
     * @return int  PHP_INT_MAX for a variadic function; 0 when it cannot be read.
     */
    function get_zamartz_callable_parameter_count($callback)
    {
        try {
            if ($callback instanceof Closure) {
                $reflection = new ReflectionFunction($callback);
            } elseif (is_array($callback) && isset($callback[0], $callback[1])) {
                $reflection = new ReflectionMethod($callback[0], $callback[1]);
            } else {
                return 0;
            }
        } catch (ReflectionException $problem) {
            //A method answered by __call() cannot be read: hand it nothing, as before 2.4.2
            return 0;
        }
        return $reflection->isVariadic() ? PHP_INT_MAX : $reflection->getNumberOfParameters();
    }
}

if (!function_exists('resolve_zamartz_late_value_with_arguments')) {
    /**
     * The value itself, or what a late value returns when called with as many of these arguments as it takes.
     *
     * Zamartz_Settings_Section passes the drawing context ('zamartz',
     * 'woocommerce' or 'other') and the section. A late value that takes no arguments
     * is called with none, exactly as resolve_zamartz_late_value() does.
     *
     * @since 2.4.2
     * @param  mixed $value
     * @param  array $arguments
     * @return mixed
     */
    function resolve_zamartz_late_value_with_arguments($value, $arguments = array())
    {
        if (!is_zamartz_late_value($value)) {
            return $value;
        }
        $arguments = array_values((array) $arguments);
        $parameter_count = get_zamartz_callable_parameter_count($value);
        return call_user_func_array($value, array_slice($arguments, 0, min($parameter_count, count($arguments))));
    }
}

if (!function_exists('get_zamartz_field_notes_for_reply')) {
    /**
     * The per-field notes of a license reply, cleaned for the shared script (the reply's "field_notes").
     *
     * A license handler that wants the screen's notes changed in place adds
     * them to its reply:
     *
     *     echo wp_json_encode( array(
     *         'status'      => true,
     *         'message'     => esc_html__( 'Your license is active on this site.', '...' ),
     *         'data'        => $screen_data,
     *         'field_notes' => get_zamartz_field_notes_for_reply( array(
     *             'woo_disqus_api_license_key' => __( 'Saved, ending in 1234.', '...' ), // replaces or adds the note
     *             'woo_disqus_api_password'    => '',                                   // removes the note
     *         ) ),
     *     ) );
     *     wp_die();
     *
     * Keys are field names (letters, digits, "_", "-", "[" and "]"; anything
     * else is dropped). Each note goes through the same allow-list as a
     * field's 'note' (zamartz_kses_admin_html()); an empty note (or null or
     * false) means "remove the note".
     *
     * @since 2.4.2
     * @param  array $notes  Field name => note HTML.
     * @return array  Field name => cleaned note HTML ('' to remove).
     */
    function get_zamartz_field_notes_for_reply($notes)
    {
        $clean_notes = array();
        foreach ((is_array($notes) ? $notes : array()) as $field_name => $note) {
            if (!is_string($field_name) || !preg_match('/^[A-Za-z0-9_\-\[\]]+$/', $field_name)) {
                continue;
            }
            //With the colors plugins write in style attributes allowed, as when the note is drawn (since 2.4.3)
            zamartz_allow_plugin_styles();
            $clean_notes[$field_name] = (is_scalar($note) && $note !== false) ? trim(zamartz_kses_admin_html((string) $note)) : '';
            zamartz_stop_allowing_plugin_styles();
        }
        return $clean_notes;
    }
}

if (!function_exists('is_zamartz_field_save_blocked')) {
    /**
     * Whether a field is never saved: it is disabled or locked.
     *
     * A save leaves such a field's stored value as it is, whatever is posted.
     *
     * @since 2.4.1
     * @param  mixed $field  A field definition.
     * @return bool
     */
    function is_zamartz_field_save_blocked($field)
    {
        return is_array($field) && (!empty($field['disabled']) || !empty($field['locked']));
    }
}

if (!function_exists('get_zamartz_non_saving_field_types')) {
    /**
     * Field types that have no option and save nothing.
     *
     * @since 2.4.1
     * @return array
     */
    function get_zamartz_non_saving_field_types()
    {
        return array('button_row');
    }
}

if (!function_exists('get_zamartz_field_choice_label')) {
    /**
     * The label of one choice of a select: the text, or the 'label' of a choice given as array( 'label' => ..., 'disabled' => true ).
     *
     * @since 2.4.1
     * @param  mixed $choice
     * @return string
     */
    function get_zamartz_field_choice_label($choice)
    {
        if (is_array($choice)) {
            $choice = isset($choice['label']) ? resolve_zamartz_late_value($choice['label']) : '';
        }
        return is_scalar($choice) ? (string) $choice : '';
    }
}

if (!function_exists('get_zamartz_field_disabled_choices')) {
    /**
     * The choices of a select that are shown but cannot be picked.
     *
     * A choice is disabled when it is given as array( 'label' => ..., 'disabled' => true )
     * in field_options, or when its key is listed in disabled_choices.
     *
     * @since 2.4.1
     * @param  array $field  A field definition.
     * @return array  The disabled choice keys, as strings.
     */
    function get_zamartz_field_disabled_choices($field)
    {
        $disabled_choices = array();
        if (!is_array($field)) {
            return $disabled_choices;
        }
        if (isset($field['field_options']) && is_array($field['field_options'])) {
            foreach ($field['field_options'] as $choice_key => $choice) {
                if (is_array($choice) && !empty($choice['disabled'])) {
                    $disabled_choices[] = (string) $choice_key;
                }
            }
        }
        if (isset($field['disabled_choices']) && is_array($field['disabled_choices'])) {
            foreach ($field['disabled_choices'] as $choice_key) {
                if (is_scalar($choice_key)) {
                    $disabled_choices[] = (string) $choice_key;
                }
            }
        }
        return array_values(array_unique($disabled_choices));
    }
}

if (!function_exists('get_zamartz_select_value_to_save')) {
    /**
     * What a save writes for a select that has disabled choices.
     *
     * A disabled choice cannot be picked, so a posted disabled choice is never
     * saved, even in a forged post:
     *
     * - One choice: a posted disabled choice keeps the stored value (nothing is written).
     * - Several choices (is_multi): the posted choices without the disabled
     *   ones, plus the disabled ones already stored (a browser does not post
     *   a chosen option that is disabled, so it is not lost).
     *
     * A select without disabled choices saves what was posted.
     *
     * @since 2.4.1
     * @param  array $field         The select's definition.
     * @param  mixed $posted_value  What was posted.
     * @param  mixed $stored_value  What is stored now.
     * @return array  'save' (bool) and 'value'.
     */
    function get_zamartz_select_value_to_save($field, $posted_value, $stored_value)
    {
        $disabled_choices = get_zamartz_field_disabled_choices($field);
        if (empty($disabled_choices)) {
            return array('save' => true, 'value' => $posted_value);
        }
        $is_multi = (is_array($field) && !empty($field['is_multi'])) || is_array($posted_value);
        if (!$is_multi) {
            if (is_scalar($posted_value) && in_array((string) $posted_value, $disabled_choices, true)) {
                return array('save' => false, 'value' => $stored_value);
            }
            return array('save' => true, 'value' => $posted_value);
        }
        $chosen_values = array();
        foreach ((array) $posted_value as $posted_choice) {
            if (is_scalar($posted_choice) && $posted_choice !== '' && !in_array((string) $posted_choice, $disabled_choices, true)) {
                $chosen_values[] = $posted_choice;
            }
        }
        foreach ((is_array($stored_value) ? $stored_value : array()) as $stored_choice) {
            if (is_scalar($stored_choice) && in_array((string) $stored_choice, $disabled_choices, true) && !in_array($stored_choice, $chosen_values, true)) {
                $chosen_values[] = $stored_choice;
            }
        }
        //Nothing chosen is saved the way the form posts it: an empty value
        return array('save' => true, 'value' => empty($chosen_values) ? '' : $chosen_values);
    }
}

if (!function_exists('get_zamartz_page_settings_fields')) {
    /**
     * Every field in a section's page settings, with the ruleset key it is drawn with ('' for none).
     *
     * Walks the shapes the settings screen draws: columns with column_array,
     * single accordions, row_field_settings, and the columns of a
     * multi_column field.
     *
     * @since 2.4.1
     * @param  array $page_settings  What zamartz_admin_plugin_settings_<section> returns.
     * @return array  Each array( 'field' => definition, 'key' => ruleset key ).
     */
    function get_zamartz_page_settings_fields($page_settings)
    {
        $found_fields = array();
        $add_fields = static function ($fields, $key, $inherited_block) use (&$add_fields, &$found_fields) {
            foreach ((array) $fields as $field) {
                if (!is_array($field)) {
                    continue;
                }
                if ($inherited_block && !is_zamartz_field_save_blocked($field)) {
                    $field['disabled'] = true;
                }
                if (isset($field['type']) && $field['type'] === 'multi_column' && isset($field['option_settings']) && is_array($field['option_settings'])) {
                    $add_fields($field['option_settings'], $key, is_zamartz_field_save_blocked($field));
                    continue;
                }
                $found_fields[] = array('field' => $field, 'key' => (string) $key);
            }
        };
        $add_accordion = static function ($accordion_data) use ($add_fields) {
            if (!is_array($accordion_data) || !isset($accordion_data['table_section_array']) || !is_array($accordion_data['table_section_array'])) {
                return;
            }
            $table_params = isset($accordion_data['table_params']) && is_array($accordion_data['table_params']) ? $accordion_data['table_params'] : array();
            $key = isset($table_params['key']) && is_scalar($table_params['key']) ? $table_params['key'] : '';
            $add_fields($accordion_data['table_section_array'], $key, false);
        };
        foreach ((array) $page_settings as $column) {
            if (!is_array($column)) {
                continue;
            }
            if (!empty($column['column_array']) && is_array($column['column_array'])) {
                foreach ($column['column_array'] as $accordion_data) {
                    $add_accordion($accordion_data);
                }
            } elseif (!empty($column['row_field_settings']) && is_array($column['row_field_settings'])) {
                $add_fields(array($column['row_field_settings']), '', false);
            } else {
                $add_accordion($column);
            }
        }
        return $found_fields;
    }
}

if (!function_exists('get_zamartz_declared_section_fields')) {
    /**
     * The fields a section declares through its per-section hooks, for a save that has no field list of its own.
     *
     * Builds the section through zamartz_admin_plugin_settings_<section> and
     * zamartz_admin_addon_settings_<section> when something hooks them. The
     * older all-at-once filters are not built (every plugin's screen would
     * be): plugins that use only those cannot disable fields this way.
     *
     * @since 2.4.1
     * @param  string $section_slug
     * @return array  Each array( 'field' => definition, 'key' => ruleset key ).
     */
    function get_zamartz_declared_section_fields($section_slug)
    {
        $section_slug = (string) $section_slug;
        $declared_fields = array();
        if ($section_slug === '') {
            return $declared_fields;
        }
        foreach (array('plugin', 'addon') as $hook_name_part) {
            $hook_name = "zamartz_admin_{$hook_name_part}_settings_{$section_slug}";
            if (!has_filter($hook_name)) {
                continue;
            }
            $page_settings = apply_filters($hook_name, array(), $section_slug);
            $declared_fields = array_merge($declared_fields, get_zamartz_page_settings_fields(is_array($page_settings) ? $page_settings : array()));
        }
        return $declared_fields;
    }
}
