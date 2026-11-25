<?php

defined( 'ABSPATH' ) || exit;

/**
 * One settings section, defined once, shown on two screens, saved by one handler.
 *
 * A plugin defines a section (its accordions of fields and its right rail)
 * once. The section is then drawn:
 *
 * 1. on its own screen under ZAMARTZ > Settings (Plugins tab by default),
 *    through the per-section hook zamartz_admin_plugin_settings_<section>, so
 *    only that section is built when it is viewed; and
 * 2. anywhere else the plugin calls render(), for example on its WooCommerce
 *    settings tab.
 *
 * Both screens post to the same Ajax action, handled by save_section_ajax(),
 * which saves only the option names the section declares. They cannot drift
 * apart, because there is only one definition.
 *
 * A paid add-on puts its fields into the same section with the filter
 * zamartz_admin_section_accordions_<section>: it can add fields to an
 * accordion or add an accordion. Those fields are drawn and saved like the
 * free plugin's, on both screens.
 *
 * Use it only when the shared admin in use has it (2.4.0 and later):
 *
 *     if ( defined( 'WP_ZAMARTZ_ADMIN_SUPPORTS_SECTION_HOOKS' ) ) { ... }
 *
 * Since 2.4.1 (check WP_ZAMARTZ_ADMIN_SUPPORTS_FIELD_STATES): fields can be
 * disabled or locked and carry a note, selects can have choices that cannot
 * be picked, a button_row field saves nothing, the section can have its own
 * capability, and its title, description, labels and rail rows can be given
 * as closures resolved when the section is drawn.
 *
 * Since 2.4.2 (check WP_ZAMARTZ_ADMIN_SUPPORTS_LICENSE_EVENTS): closures for
 * labels, the accordions callable and the filter
 * zamartz_admin_section_accordions_<section> are told where the section is
 * drawn: 'zamartz', 'woocommerce' or 'other' (see get_draw_context()).
 *
 * See README.md, "One section on two screens", for an example.
 *
 * @since      2.4.0
 * @author     Zachary Martz <zam@zamartz.com>
 */
if (!class_exists('Zamartz_Settings_Section')) {

    class Zamartz_Settings_Section
    {
        /**
         * Incorporate the trait functionalities for HTML template in this class
         *
         * @see     zamartz/helper/trait-zamartz-html-template.php
         */
        use Zamartz_HTML_Template;

        /**
         * The section's definition, as given to the constructor.
         *
         * @var array
         */
        private $definition;

        /**
         * The accordions once built for this request (definitions are built at most once).
         *
         * @var array|null
         */
        private $built_accordions = null;

        /**
         * Where the section is being drawn or saved: 'zamartz' (its ZAMARTZ screen), 'woocommerce' (render()) or 'other'.
         *
         * @var string
         */
        private $draw_context = 'zamartz';

        /**
         * Define a section.
         *
         * @param array $definition {
         *     @type string         $section        Required. The section slug, as in the address: lower case, digits, "_" and "-".
         *     @type string         $option_prefix  Required. Every field's option name must start with it, such as "woo_checkout_".
         *     @type string|Closure $title          Required. Shown as the section's heading and in the sub-navigation.
         *     @type string|Closure $description    Optional. Shown under the heading. May hold simple HTML.
         *     @type string         $tab            Optional. 'plugins' (default) or 'addons'.
         *     @type array|callable $accordions     Required. Accordion id => array( 'title' => ..., 'fields' => array( field, ... ) ),
         *                                          or a callable returning that, so nothing is built until the section is shown.
         *                                          A field is one row of the shared form table: 'title', 'type' (toggle_switch,
         *                                          input_text, input_number, input_password, textarea, select, button_row),
         *                                          'option_settings' with 'name' (the option name), and optionally 'tooltip_desc',
         *                                          'field_options', 'is_multi', 'default', 'sanitize_callback', and since 2.4.1
         *                                          'disabled', 'locked', 'note' and 'disabled_choices' (see
         *                                          Zamartz_HTML_Template::get_field_settings()). An accordion's 'title' and a
         *                                          field's 'title', 'tooltip_desc' and 'note' may be closures.
         *     @type string|Closure $rail_title     Optional. The heading of the right rail. Defaults to the title.
         *     @type array|Closure  $rail_rows      Optional. Label => value rows in the right rail, such as the plugin version.
         *     @type int            $rail_top       Optional. How far from the top of the window, in pixels, the rail stops when it stays in view.
         *     @type array          $option_names   Optional. More option names the save may write, for fields drawn by the plugin's own markup.
         *     @type string         $capability     Optional (2.4.1). The capability that may see and save this section, such as
         *                                          'manage_woocommerce'. Default '': the ZAMARTZ capability, as before
         *                                          (get_zamartz_admin_capability(), with its filter). It does not open the
         *                                          ZAMARTZ menu to anyone; see README.md, "A section's own capability".
         *     @type bool           $show_save_button Optional (2.4.1). False leaves the Save button out of the rail (an
         *                                          activation-only screen); the settings nonce is still printed. Default true.
         * }
         *
         * A closure here is a Closure object or array( object, method ), never a
         * function's name as a string. It is called when the section is drawn or
         * saved, so a section can be registered before init without translating early.
         * Since 2.4.2 a closure for a label (title, description, rail_title,
         * rail_rows, an accordion's title, a field's title, tooltip_desc and
         * note) that takes arguments receives where it is drawn ('zamartz',
         * 'woocommerce' or 'other', see get_draw_context()) and this section;
         * the accordions callable receives this section and, as its second
         * argument, the same context. One that takes fewer arguments gets
         * fewer, as before.
         */
        public function __construct($definition)
        {
            $this->definition = array_merge(
                array(
                    'section' => '',
                    'option_prefix' => '',
                    'title' => '',
                    'description' => '',
                    'tab' => 'plugins',
                    'accordions' => array(),
                    'rail_title' => '',
                    'rail_rows' => array(),
                    'rail_top' => 0,
                    'option_names' => array(),
                    'capability' => '',
                    'show_save_button' => true,
                ),
                is_array($definition) ? $definition : array()
            );
            $this->definition['section'] = sanitize_key($this->definition['section']);
            $this->definition['tab'] = ($this->definition['tab'] === 'addons') ? 'addons' : 'plugins';
            $this->definition['capability'] = is_string($this->definition['capability']) ? $this->definition['capability'] : '';
        }

        /**
         * The capability that may see and save this section on a site.
         *
         * The section's own capability when it has one; otherwise the ZAMARTZ
         * capability (get_zamartz_admin_capability(), with its filter), as
         * before 2.4.1. In the network admin it is always the network
         * capability.
         *
         * @since  2.4.1
         * @param  bool $is_network_admin  Whether the request comes from the network admin.
         * @return string
         */
        public function get_capability($is_network_admin = false)
        {
            if ($is_network_admin || $this->definition['capability'] === '') {
                return get_zamartz_admin_capability($is_network_admin);
            }
            return $this->definition['capability'];
        }

        /**
         * Whether the current user may see and save this section.
         *
         * @since  2.4.1
         * @return bool
         */
        public function current_user_can_use()
        {
            return current_user_can($this->get_capability(is_network_admin()));
        }

        /**
         * One of the section's words, resolved now when it was given as a closure.
         *
         * @since  2.4.1
         * @param  string $definition_name  'title', 'description' or 'rail_title'.
         * @return string
         */
        private function get_text($definition_name)
        {
            $text = $this->resolve_label($this->definition[$definition_name]);
            return is_scalar($text) ? (string) $text : '';
        }

        /**
         * Where the section is being drawn or saved, so a label can word itself for the screen.
         *
         * - 'zamartz': its screen under ZAMARTZ > Settings, its sub-navigation entry.
         * - 'woocommerce': while render() draws it (render()'s default).
         * - 'other': a render on neither screen, such as a Customizer control
         *   (render( array( 'context' => 'other' ) ), or set_draw_context()).
         *
         * During the Ajax save it is 'woocommerce' when the form was posted from
         * a WooCommerce settings screen (page=wc-settings in the form's referer
         * field), otherwise 'zamartz'.
         *
         * @since  2.4.2
         * @return string
         */
        public function get_draw_context()
        {
            return $this->draw_context;
        }

        /**
         * Change where the section is being drawn or saved; built accordions are forgotten so their labels are resolved again.
         *
         * render() and the Ajax save set it themselves.
         *
         * @since 2.4.2
         * @param string $draw_context  'zamartz', 'woocommerce' or 'other'.
         */
        public function set_draw_context($draw_context)
        {
            $draw_context = in_array($draw_context, array('woocommerce', 'other'), true) ? $draw_context : 'zamartz';
            if ($draw_context !== $this->draw_context) {
                $this->draw_context = $draw_context;
                $this->built_accordions = null;
            }
        }

        /**
         * A label, resolved now when it was given as a closure: called with the drawing context and this section, as far as it takes arguments.
         *
         * @since  2.4.2
         * @param  mixed $label
         * @return mixed
         */
        private function resolve_label($label)
        {
            return resolve_zamartz_late_value_with_arguments($label, array($this->draw_context, $this));
        }

        /**
         * The section slug.
         *
         * @return string
         */
        public function get_section_slug()
        {
            return $this->definition['section'];
        }

        /**
         * The Ajax action both screens post to: zamartz_save_section_<section>.
         *
         * @return string
         */
        public function get_save_action()
        {
            return 'zamartz_save_section_' . $this->get_section_slug();
        }

        /**
         * Hook the section into the ZAMARTZ settings screen and the save handler.
         *
         * Call it once, early (the plugin's admin class constructor is a good place).
         *
         * @return bool  False when the definition is missing its section slug or option prefix.
         */
        public function register()
        {
            $section_slug = $this->get_section_slug();
            if ($section_slug === '' || !is_string($this->definition['option_prefix']) || $this->definition['option_prefix'] === '') {
                return false;
            }
            $hook_name_part = ($this->definition['tab'] === 'addons') ? 'addon' : 'plugin';
            add_filter('zamartz_settings_subnav', array($this, 'add_to_sub_navigation'));
            add_filter("zamartz_admin_{$hook_name_part}_settings_{$section_slug}", array($this, 'get_section_page_settings'));
            add_filter("zamartz_admin_{$hook_name_part}_information_{$section_slug}", array($this, 'get_section_information'));
            add_action('wp_ajax_' . $this->get_save_action(), array($this, 'save_section_ajax'));
            return true;
        }

        /**
         * Add the section's link under its tab. Hooked to zamartz_settings_subnav.
         *
         * @param  array $section_list
         * @return array
         */
        public function add_to_sub_navigation($section_list)
        {
            $section_list = is_array($section_list) ? $section_list : array();
            $section_list[$this->definition['tab']][$this->get_section_slug()] = wp_strip_all_tags($this->get_text('title'));
            return $section_list;
        }

        /**
         * The section's heading and description. Hooked to zamartz_admin_plugin_information_<section>.
         *
         * @return array
         */
        public function get_section_information()
        {
            return array(
                'title' => $this->get_text('title'),
                'description' => $this->get_text('description'),
                'input_prefix' => $this->definition['option_prefix'],
            );
        }

        /**
         * The accordions, with what any add-on added, each field holding its stored value.
         *
         * The filter zamartz_admin_section_accordions_<section> receives the
         * accordions (id => title and fields) and this section, and returns them.
         *
         * @return array
         */
        public function get_accordions()
        {
            if ($this->built_accordions !== null) {
                return $this->built_accordions;
            }
            $accordions = $this->definition['accordions'];
            if (is_zamartz_late_value($accordions)) {
                //Since 2.4.2 a callable that takes a second argument also gets the drawing context
                $accordions = resolve_zamartz_late_value_with_arguments($accordions, array($this, $this->draw_context));
            } elseif (is_callable($accordions)) {
                $accordions = call_user_func($accordions, $this);
            }
            //The third argument (since 2.4.2) is the drawing context
            $accordions = apply_filters('zamartz_admin_section_accordions_' . $this->get_section_slug(), is_array($accordions) ? $accordions : array(), $this, $this->draw_context);

            $this->built_accordions = array();
            foreach ((array) $accordions as $accordion_id => $accordion) {
                if (!is_array($accordion)) {
                    continue;
                }
                $fields = array();
                foreach ((isset($accordion['fields']) ? (array) $accordion['fields'] : array()) as $field) {
                    if (!is_array($field)) {
                        continue;
                    }
                    //Labels given as closures are resolved now, when the section is drawn or saved (since 2.4.1)
                    foreach (array('title', 'tooltip_desc', 'note') as $text_name) {
                        if (isset($field[$text_name])) {
                            $field[$text_name] = $this->resolve_label($field[$text_name]);
                        }
                    }
                    //A row of buttons has no option and is drawn as it is (since 2.4.1)
                    if ($this->is_non_saving_field($field)) {
                        $fields[] = $field;
                        continue;
                    }
                    $option_name = $this->get_field_option_name($field);
                    if ($option_name === '') {
                        continue;
                    }
                    if (!isset($field['input_value'])) {
                        $field['input_value'] = get_option($option_name, isset($field['default']) ? $field['default'] : '');
                    }
                    $fields[] = $field;
                }
                $this->built_accordions[(string) $accordion_id] = array(
                    'title' => isset($accordion['title']) ? $this->resolve_label($accordion['title']) : '',
                    'fields' => $fields,
                );
            }
            return $this->built_accordions;
        }

        /**
         * The option name a field saves to, or '' when it has none or it does not start with the section's prefix.
         *
         * @param  array $field
         * @return string
         */
        private function get_field_option_name($field)
        {
            if (!is_array($field) || !isset($field['option_settings']['name']) || !is_string($field['option_settings']['name'])) {
                return '';
            }
            $option_name = $field['option_settings']['name'];
            return is_zamartz_option_name_allowed($option_name, $this->definition['option_prefix']) && strpos($option_name, $this->definition['option_prefix'] . '__remove__') !== 0 ? $option_name : '';
        }

        /**
         * Whether a field has no option and saves nothing (a button row).
         *
         * @param  array $field
         * @return bool
         */
        private function is_non_saving_field($field)
        {
            return isset($field['type']) && in_array($field['type'], get_zamartz_non_saving_field_types(), true);
        }

        /**
         * Every option name this section may save: its fields', an add-on's, and any listed in option_names.
         *
         * Left out (since 2.4.1): disabled and locked fields, and button rows,
         * whatever is posted. Then the filter
         * zamartz_admin_section_savable_fields_<section> receives the list, the
         * section slug and this section, and returns it: an add-on can keep
         * more fields out of a save there. A name the filter adds is saved
         * only if it starts with the section's option prefix.
         *
         * @return array  Option name => the field definition (an empty array for listed names).
         */
        public function get_savable_fields()
        {
            $savable_fields = array();
            foreach ($this->get_accordions() as $accordion) {
                foreach ($accordion['fields'] as $field) {
                    if ($this->is_non_saving_field($field)) {
                        continue;
                    }
                    $option_name = $this->get_field_option_name($field);
                    if ($option_name === '') {
                        continue;
                    }
                    //A disabled field is kept out by name, so a second definition of the same name cannot bring it back
                    if (is_zamartz_field_save_blocked($field)) {
                        $savable_fields[$option_name] = false;
                        continue;
                    }
                    //As before 2.4.1, a later definition of the same name (an add-on's) is the one used
                    if (!isset($savable_fields[$option_name]) || $savable_fields[$option_name] !== false) {
                        $savable_fields[$option_name] = $field;
                    }
                }
            }
            foreach ((array) $this->definition['option_names'] as $option_name) {
                if (is_string($option_name) && is_zamartz_option_name_allowed($option_name, $this->definition['option_prefix']) && !array_key_exists($option_name, $savable_fields)) {
                    $savable_fields[$option_name] = array();
                }
            }
            $savable_fields = array_filter(
                $savable_fields,
                static function ($field) {
                    return $field !== false;
                }
            );

            $section_slug = $this->get_section_slug();
            $filtered_fields = apply_filters("zamartz_admin_section_savable_fields_{$section_slug}", $savable_fields, $section_slug, $this);
            $savable_fields = array();
            foreach ((is_array($filtered_fields) ? $filtered_fields : array()) as $option_name => $field) {
                $option_name = (string) $option_name;
                if (!is_zamartz_option_name_allowed($option_name, $this->definition['option_prefix']) || strpos($option_name, $this->definition['option_prefix'] . '__remove__') === 0) {
                    continue;
                }
                $savable_fields[$option_name] = is_array($field) ? $field : array();
            }
            return $savable_fields;
        }

        /**
         * The section in the page-settings shape the ZAMARTZ settings screen draws.
         *
         * Hooked to zamartz_admin_plugin_settings_<section>. A later callback on
         * that hook receives this list and may add to it.
         *
         * @param  array $page_settings  What earlier callbacks returned (usually empty).
         * @return array
         */
        public function get_section_page_settings($page_settings = array())
        {
            $page_settings = is_array($page_settings) ? $page_settings : array();
            //Someone without the section's own capability sees a plain notice, not the settings (since 2.4.1)
            if ($this->definition['capability'] !== '' && !$this->current_user_can_use()) {
                array_unshift($page_settings, $this->get_not_allowed_column());
                return $page_settings;
            }
            $column = array(
                'column_array' => array(),
                'page_structure' => array(
                    'desktop_span' => '75',
                    'mobile_span' => '100',
                ),
            );
            foreach ($this->get_accordions() as $accordion_id => $accordion) {
                $column['column_array'][] = array(
                    'accordion_settings' => array(
                        'type' => 'form_table',
                        'is_delete' => false,
                        'accordion_class' => 'zamartz-section-accordion zamartz-section-accordion-' . sanitize_html_class($accordion_id),
                        'accordion_loop' => 1,
                        'form_section_data' => array(
                            'accordion' => $accordion_id,
                        ),
                        'title' => $accordion['title'],
                    ),
                    'table_section_array' => $accordion['fields'],
                    'table_params' => array(
                        'form_data' => array(),
                        'section_type' => '',
                    ),
                );
            }
            array_unshift($page_settings, $column);
            $page_settings['sidebar-settings'] = $this->get_rail_settings();
            return $page_settings;
        }

        /**
         * The column shown instead of the settings to someone without the section's capability.
         *
         * @since  2.4.1
         * @return array
         */
        private function get_not_allowed_column()
        {
            return array(
                'row_field_settings' => array(
                    'type' => 'notice_box',
                    'option_settings' => array(
                        'title' => __('You are not allowed to change these settings.', 'checkout-field-visibility-for-woocommerce'),
                        'type' => 'warning',
                        'description' => '',
                    ),
                ),
                'page_structure' => array(
                    'desktop_span' => '75',
                    'mobile_span' => '100',
                ),
            );
        }

        /**
         * The right rail: optional rows and the Save changes button, posting to this section's save action.
         *
         * Without the Save button (show_save_button false) the rail still
         * prints the settings nonce, for the screen's other Ajax actions.
         *
         * @return array
         */
        public function get_rail_settings()
        {
            $row_data = array();
            $rail_rows = $this->resolve_label($this->definition['rail_rows']);
            foreach ((is_array($rail_rows) ? $rail_rows : array()) as $row_label => $row_value) {
                $row_value = $this->resolve_label($row_value);
                $row_data[] = array(
                    'data' => array(esc_html($row_label), esc_html(is_scalar($row_value) ? (string) $row_value : '')),
                    'tabindex' => 0,
                );
            }
            $form_section_data = array('toggle' => 'affix');
            if (!empty($this->definition['rail_top'])) {
                $form_section_data['custom-affix-height'] = absint($this->definition['rail_top']);
            }
            $save_button = false;
            if ($this->definition['show_save_button'] !== false) {
                $save_button = array(
                    'name' => 'save',
                    'type' => 'submit',
                    'action' => $this->get_save_action(),
                    'class' => 'button button-primary button-large',
                    'value' => __('Save changes', 'checkout-field-visibility-for-woocommerce'),
                );
            }
            $rail_title = $this->get_text('rail_title');
            return array(
                'accordion_settings' => array(
                    'type' => 'save_footer',
                    'accordion_class' => 'zamartz-accordion-sidebar',
                    'form_section_data' => $form_section_data,
                    'title' => $rail_title !== '' ? $rail_title : $this->get_text('title'),
                ),
                'table_section_array' => array(
                    'row_data' => $row_data,
                    'row_footer' => array(
                        'is_button' => $save_button,
                    ),
                    'nonce' => wp_nonce_field('zamartz-settings', 'zamartz_settings_nonce', true, false),
                ),
                'page_structure' => array(
                    'desktop_span' => '25',
                    'mobile_span' => '100',
                ),
            );
        }

        /**
         * Draw the section anywhere: the same accordions, rail and save action as on the ZAMARTZ screen.
         *
         * For a WooCommerce settings tab, call it from the tab's
         * woocommerce_settings_tabs_<tab> action. WooCommerce already wraps the
         * tab in a form, so by default no form is opened here, and WooCommerce's
         * own Save button is hidden (the rail has the section's).
         *
         * @param array $arguments {
         *     @type bool $inside_form   True (default) when the page already has a form around this.
         *     @type bool   $show_heading  Whether to print the title and description (default true).
         *     @type string $context       Since 2.4.2: where it is drawn, passed to closures for labels. 'woocommerce'
         *                                 (default), 'zamartz', or 'other' for neither screen (a Customizer control).
         * }
         */
        public function render($arguments = array())
        {
            $arguments = array_merge(array('inside_form' => true, 'show_heading' => true, 'context' => 'woocommerce'), is_array($arguments) ? $arguments : array());
            //A section with its own capability is drawn only for users who have it (since 2.4.1)
            if ($this->definition['capability'] !== '' && !$this->current_user_can_use()) {
                return;
            }
            $previous_context = $this->draw_context;
            $this->set_draw_context($arguments['context']);
            if ($arguments['inside_form']) {
                //WooCommerce reads this to leave out its own Save button
                $GLOBALS['hide_save_button'] = true;
            } else {
                echo '<form method="post" action="" enctype="multipart/form-data">';
            }

            $page_structure = array();
            foreach ($this->get_section_page_settings() as $page_settings) {
                $structure = isset($page_settings['page_structure']) ? $page_settings['page_structure'] : array();
                //Printed in place when the column is drawn (since 2.4.3), so every value is escaped where it is printed
                $structure['content'] = function () use ($page_settings) {
                    if (!empty($page_settings['column_array'])) {
                        foreach ($page_settings['column_array'] as $accordion_data) {
                            $this->generate_accordion_html($accordion_data['accordion_settings'], $accordion_data['table_section_array'], $accordion_data['table_params']);
                        }
                    } else {
                        $this->generate_accordion_html($page_settings['accordion_settings'], $page_settings['table_section_array'], isset($page_settings['table_params']) ? $page_settings['table_params'] : array());
                    }
                };
                $page_structure[] = $structure;
            }

            echo '<div class="zamartz-wrapper zamartz-section-' . esc_attr($this->get_section_slug()) . '" data-input_prefix="' . esc_attr($this->definition['option_prefix']) . '">';
            echo '<div id="zamartz-message" role="status" aria-live="polite"></div>';
            $this->generate_column_html($page_structure, $arguments['show_heading'] ? $this->get_section_information() : '');
            echo '</div>';

            if (!$arguments['inside_form']) {
                echo '</form>';
            }
            $this->set_draw_context($previous_context);
        }

        /**
         * Save the section. The one handler for both screens (wp_ajax_zamartz_save_section_<section>).
         *
         * Needs the section's capability (by default the ZAMARTZ capability)
         * and the settings nonce. Saves only the option names this section
         * declares (its fields, an add-on's fields, and option_names), less
         * disabled and locked fields and what the filter
         * zamartz_admin_section_savable_fields_<section> leaves out (see
         * get_savable_fields()), each cleaned by its sanitize_callback or by
         * sanitize_zamartz_setting_value(). A declared field missing from the
         * form is left as it is; a select posted with a choice that cannot be
         * picked keeps its stored value. Answers with the JSON the shared
         * script reads (status, message, class), then runs the action
         * zamartz_admin_section_saved_<section> with the saved values.
         */
        public function save_section_ajax()
        {
            $posted_fields = get_zamartz_posted_form_data();
            $nonce_value = isset($posted_fields['zamartz_settings_nonce']) && is_string($posted_fields['zamartz_settings_nonce']) ? $posted_fields['zamartz_settings_nonce'] : '';
            $is_network_admin = is_zamartz_network_admin_request();
            if ($this->definition['capability'] !== '' && !$is_network_admin) {
                //The section's own capability replaces the ZAMARTZ one for this save only
                $refusal_reason = '';
                if (!current_user_can($this->get_capability(false))) {
                    $refusal_reason = 'capability';
                } elseif (!wp_verify_nonce($nonce_value, 'zamartz-settings')) {
                    $refusal_reason = 'nonce';
                }
            } else {
                $refusal_reason = get_zamartz_admin_request_refusal($nonce_value, 'zamartz-settings', $is_network_admin);
            }
            if ($refusal_reason !== '') {
                echo wp_json_encode(
                    array(
                        'status' => false,
                        'message' => '<p><strong>' . esc_html(get_zamartz_admin_refusal_message($refusal_reason)) . '</strong></p>',
                        'class' => 'error inline',
                    )
                );
                wp_die();
            }

            //Labels resolved during the save know which screen posted it (since 2.4.2)
            $referer = isset($posted_fields['_wp_http_referer']) && is_string($posted_fields['_wp_http_referer']) ? $posted_fields['_wp_http_referer'] : '';
            $this->set_draw_context(strpos($referer, 'page=wc-settings') !== false ? 'woocommerce' : 'zamartz');

            $saved_values = array();
            foreach ($this->get_savable_fields() as $option_name => $field) {
                if (!array_key_exists($option_name, $posted_fields)) {
                    continue;
                }
                $value = $posted_fields[$option_name];
                if (isset($field['type']) && $field['type'] === 'select') {
                    $select_value = get_zamartz_select_value_to_save($field, $value, get_option($option_name));
                    if (!$select_value['save']) {
                        continue;
                    }
                    $value = $select_value['value'];
                }
                if (isset($field['sanitize_callback']) && is_callable($field['sanitize_callback'])) {
                    $value = call_user_func($field['sanitize_callback'], $value, $field);
                } else {
                    $value = sanitize_zamartz_setting_value($value);
                }
                update_option($option_name, $value);
                $saved_values[$option_name] = $value;
            }

            do_action('zamartz_admin_section_saved_' . $this->get_section_slug(), $saved_values, $this);

            echo wp_json_encode(
                array(
                    'status' => true,
                    'message' => '<p><strong>' . esc_html__('Your settings have been saved.', 'checkout-field-visibility-for-woocommerce') . '</strong></p>',
                    'class' => 'updated inline',
                )
            );
            wp_die();
        }
    }
}
