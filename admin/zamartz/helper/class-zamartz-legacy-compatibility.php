<?php

defined( 'ABSPATH' ) || exit;

/**
 * Legacy compatibility: what the shared admin still does for Zamartz plugins released before 2.4.0.
 *
 * Why this file exists
 * --------------------
 * Plugins released before 2.4.0 (Checkout Field Visibility, Shop Page Manager,
 * the older Disqus Comments and Ratings, Campaign Link Builder) carry the
 * shared admin 2.1.3 to 2.3.1 with its license code built in. Their classes
 * `use Zamartz_API_Methods`, and they hook its license Ajax handlers
 * (<prefix>activate_ajax, <prefix>clear_api_credentials_ajax,
 * <prefix>get_api_status_ajax, <prefix>get_network_api_status_ajax) and its
 * cron events. Since 2.4.0 the shared admin carries no license code (it lives
 * in the paid add-ons; WordPress.org guidelines 5, 6 and 8). When a newer copy
 * wins the version race on a site that still runs one of those plugins:
 *
 * 1. the license trait must exist before the older plugin declares its
 *    classes, or the site stops with a fatal error. It is read, unchanged,
 *    from the older plugin's own copy on disk (paths from the
 *    $zamartz_admin_version global), so nothing is renamed; and
 * 2. some of those older license handlers check no permission (the status
 *    handler returned the license request to any signed-in user), so the
 *    shared admin checks the ZAMARTZ capability (and, for the status request,
 *    the settings nonce) first, at priority 1.
 *
 * Both happen only when an older copy is actually announced on the site:
 * a plugin put a version below 2.4.0 in $zamartz_admin_version. A free
 * plugin running alone, or beside other plugins on 2.4.0 or later, loads no
 * license code and registers nothing from this file.
 *
 * This file only defines things when it is included. It can be deleted, with
 * its two calls in class-wp-woo-main-zamartz-admin.php, once no site runs a
 * Zamartz plugin released before 2.4.0.
 *
 * @since      2.4.1 (the behaviour since 2.4.0, moved here and limited to sites that need it)
 * @author     Zachary Martz <zam@zamartz.com>
 */

if (!function_exists('get_zamartz_legacy_license_actions')) {
    /**
     * The license Ajax actions that plugins released before 2.4.0 register, without the prefix.
     *
     * @since 2.4.0
     * @return array  Action suffix => whether it is a network admin action.
     */
    function get_zamartz_legacy_license_actions()
    {
        return array(
            'activate_ajax' => false,
            'clear_api_credentials_ajax' => false,
            'get_api_status_ajax' => false,
            'get_network_api_status_ajax' => true,
        );
    }
}

if (!function_exists('get_zamartz_older_admin_copies')) {
    /**
     * The announced copies of the shared admin older than 2.4.0: the ones that carry license code.
     *
     * @since 2.4.1
     * @return array  Entries from get_zamartz_admin_copies().
     */
    function get_zamartz_older_admin_copies()
    {
        $older_copies = array();
        foreach (get_zamartz_admin_copies() as $copy) {
            if ($copy['version'] !== '' && version_compare($copy['version'], '2.4.0', '<')) {
                $older_copies[] = $copy;
            }
        }
        return $older_copies;
    }
}

if (!function_exists('load_zamartz_legacy_license_methods')) {
    /**
     * Load the license trait from an older plugin's own copy, when an older copy is on the site.
     *
     * Runs before the older plugin requires its own classes, because each
     * plugin creates Wp_Woo_Main_Zamartz_Admin first.
     *
     * @since 2.4.0
     * @return string  The file that was loaded, '' when the trait already existed or no older copy has it.
     */
    function load_zamartz_legacy_license_methods()
    {
        if (trait_exists('Zamartz_API_Methods', false)) {
            return '';
        }
        $this_folder = realpath(dirname(__DIR__));
        foreach (get_zamartz_older_admin_copies() as $copy) {
            $copy_folder = realpath(dirname($copy['path']));
            if ($copy_folder === false || $copy_folder === $this_folder) {
                continue;
            }
            $trait_file = $copy_folder . '/helper/trait-zamartz-api-methods.php';
            if (!is_readable($trait_file)) {
                continue;
            }
            // The traits it uses alongside (Zamartz_General) are already defined by this copy.
            require_once $trait_file;
            if (trait_exists('Zamartz_API_Methods', false)) {
                return $trait_file;
            }
        }
        return '';
    }
}

if (!class_exists('Zamartz_Legacy_Compatibility')) {

    /**
     * Turns the legacy compatibility on, only on sites with a Zamartz plugin released before 2.4.0.
     *
     * @since 2.4.1
     */
    class Zamartz_Legacy_Compatibility
    {
        /**
         * Whether the permission checks were hooked (they are hooked once per request).
         *
         * @var bool
         */
        private static $request_checks_added = false;

        /**
         * Whether a copy older than 2.4.0 is announced on this site.
         *
         * @return bool
         */
        public static function is_older_copy_present()
        {
            return !empty(get_zamartz_older_admin_copies());
        }

        /**
         * Load the license trait from the older copy, when there is one. Called by every Wp_Woo_Main_Zamartz_Admin.
         *
         * @return bool  Whether an older copy is present (and the compatibility is on).
         */
        public static function load_license_methods()
        {
            if (!self::is_older_copy_present()) {
                return false;
            }
            load_zamartz_legacy_license_methods();
            return true;
        }

        /**
         * Check permission before each license Ajax handler of the older plugins, at priority 1.
         *
         * Hooked only for the option prefixes of the older copies, and only once per request.
         *
         * @return bool  Whether checks were added.
         */
        public static function add_license_request_checks()
        {
            if (self::$request_checks_added) {
                return false;
            }
            $older_copies = get_zamartz_older_admin_copies();
            if (empty($older_copies)) {
                return false;
            }
            self::$request_checks_added = true;
            foreach ($older_copies as $copy) {
                if ($copy['prefix'] === '') {
                    continue;
                }
                foreach (array_keys(get_zamartz_legacy_license_actions()) as $action_suffix) {
                    add_action('wp_ajax_' . $copy['prefix'] . $action_suffix, array(__CLASS__, 'refuse_legacy_license_request'), 1);
                }
            }
            return true;
        }

        /**
         * Stop a legacy license request from a user without permission. See add_license_request_checks().
         *
         * Answers with the JSON the shared script expects (status, message, class).
         */
        public static function refuse_legacy_license_request()
        {
            $action_name = sanitize_key(get_zamartz_posted_value('action'));
            $is_network_action = false;
            $needs_nonce = false;
            foreach (get_zamartz_legacy_license_actions() as $action_suffix => $is_network) {
                if (substr($action_name, -strlen($action_suffix)) === $action_suffix) {
                    $is_network_action = $is_network;
                    $needs_nonce = ($action_suffix === 'get_api_status_ajax');
                    break;
                }
            }
            $capability = get_zamartz_admin_capability($is_network_action || is_zamartz_network_admin_request());
            $refusal_reason = '';
            if (!current_user_can($capability)) {
                $refusal_reason = 'capability';
            } elseif ($needs_nonce && !is_zamartz_admin_request_allowed(get_zamartz_posted_value('settings_nonce'), 'zamartz-settings', is_zamartz_network_admin_request())) {
                $refusal_reason = 'nonce';
            }
            if ($refusal_reason === '') {
                return;
            }
            echo wp_json_encode(
                array(
                    'status' => false,
                    'message' => '<p>' . esc_html(get_zamartz_admin_refusal_message($refusal_reason)) . '</p>',
                    'class' => 'error inline',
                )
            );
            wp_die();
        }
    }
}
