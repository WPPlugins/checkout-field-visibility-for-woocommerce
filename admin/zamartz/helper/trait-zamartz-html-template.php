<?php

defined( 'ABSPATH' ) || exit;

/**
 * Generates the HTML template and utilized in multiple class files. 
 * 
 * Trait class added to reduce code redundancy. Methods defined here are utilized in various classes for
 * building the HTML template of the plugin.
 * 
 * @since      1.0.0
 * @author     Zachary Martz <zam@zamartz.com>
 */
trait Zamartz_HTML_Template
{

    /**
     * Generate the desktop and mobile column structure based on the defined parameters
     *
     * The columns sit in one flex row (since 2.4.0), so a column is as tall
     * as the tallest beside it. That is what lets the right rail stay in view
     * with CSS position: sticky while the settings beside it scroll.
     *
     * @since	1.0.0
     * @param	array	$page_structure		Defined 'div' structure of the current page
     * @param	array	$page_content		Optional 'title' and 'description' shown above the columns
     */
    private function draw_generate_column_html($page_structure, $page_content = '')
    {
        if (isset($page_content['title']) && !empty($page_content['title'])) {
            echo '<h2>' . wp_kses(get_zamartz_scalar_text($page_content['title']), get_zamartz_allowed_plugin_html()) . '</h2>';
        }
        if (isset($page_content['description']) && !empty($page_content['description'])) {
            echo '<p>' . wp_kses(get_zamartz_scalar_text($page_content['description']), get_zamartz_allowed_plugin_html()) . '</p>';
        }

        echo '<div class="zamartz-columns">';
        foreach ((array) $page_structure as $data) {
            $class = array();
            if (isset($data['desktop_span']) && !empty($data['desktop_span'])) {
                $class[] = 'zamartz-col-' . sanitize_html_class($data['desktop_span']);
            }
            if (isset($data['mobile_span']) && !empty($data['mobile_span'])) {
                $class[] = 'zamartz-col-mobile-' . sanitize_html_class($data['mobile_span']);
            }
            echo '<div class="' . esc_attr(implode(' ', $class)) . '">';
            if (isset($data['content'])) {
                $this->print_column_content($data['content']);
            }
            echo '</div>';
        }
        echo '</div><!-- /.zamartz-columns -->';
    }

    /**
     * Print a column's content (see generate_column_html()).
     *
     * Since 2.4.3 the content may be a callable (a closure, or array( $object,
     * 'method' )) that prints the column itself; the shared admin's own
     * screens pass one, so everything they print is escaped where it is
     * printed. A string is markup a plugin built itself, printed through
     * the shared allow-list (see print_plugin_built_markup()). A string is
     * never called, even when it names a function.
     *
     * @since	2.4.3
     * @param	callable|string	$content	The column's content.
     */
    public function print_column_content($content)
    {
        if ((is_object($content) || is_array($content)) && is_callable($content)) {
            call_user_func($content);
            return;
        }
        if (is_scalar($content)) {
            $this->print_plugin_built_markup((string) $content);
        }
    }

    /**
     * Print markup that a plugin built itself and handed over as a finished string.
     *
     * A column's string 'content' and a field's string 'additional_content'.
     * Before 2.4.3 it was printed as given; since 2.4.3 it goes through
     * wp_kses() with get_zamartz_allowed_plugin_html( 'markup' ), which
     * carries everything the Zamartz plugins pass today (whole rendered
     * forms, Chart Blocks' SVG previews with their colors, a style element;
     * tests/php/kses/plugin-content-survives-kses.php). Anything else (a
     * script, a template element) is removed: pass a callable instead, to
     * print it from the plugin's own code, or extend the list with the
     * zamartz_admin_allowed_html filter.
     *
     * @since	2.4.3
     * @param	string	$markup	The plugin's markup, escaped by the plugin.
     */
    private function print_plugin_built_markup($markup)
    {
        echo wp_kses($markup, get_zamartz_allowed_plugin_html('markup'));
    }

    /**
     * Print form_section_data as data attributes, each value escaped where it is printed.
     *
     * The same attributes as get_data_attributes_html(), for printing in place.
     *
     * @since	2.4.3
     * @param	array	$form_section_data	Attribute name (without "data-") => value.
     */
    public function print_data_attributes($form_section_data)
    {
        foreach ((array) $form_section_data as $attribute_name => $attribute_value) {
            $attribute_name = preg_replace('/[^a-z0-9_-]/i', '', (string) $attribute_name);
            if ($attribute_name === '' || !is_scalar($attribute_value)) {
                continue;
            }
            echo ' data-' . esc_attr($attribute_name) . '="' . esc_attr($attribute_value) . '"';
        }
    }

    /**
     * Turn form_section_data into data attributes.
     *
     * @since	2.4.0
     * @param	array	$form_section_data	Attribute name (without "data-") => value.
     * @return	string	' data-name="value"' for each, escaped.
     */
    public function get_data_attributes_html($form_section_data)
    {
        $attributes_html = '';
        foreach ((array) $form_section_data as $attribute_name => $attribute_value) {
            $attribute_name = preg_replace('/[^a-z0-9_-]/i', '', (string) $attribute_name);
            if ($attribute_name === '' || !is_scalar($attribute_value)) {
                continue;
            }
            $attributes_html .= ' data-' . $attribute_name . '="' . esc_attr($attribute_value) . '"';
        }
        return $attributes_html;
    }

    /**
     * Generate the accordion HTML based on the provided accordion settings
     * 
     * @since	1.0.0
     * @param 	array	$accordion_settings		Generate respective accordion based on these settings
     * @param 	array	$table_section_array	Generate respective table inside the accordion
     * @param 	array	$table_params			Added information for the table that is generating
     */
    private function draw_generate_accordion_html($accordion_settings, $table_section_array = array(), $table_params = array())
    {
        $accordion_type = isset($accordion_settings['type']) ? $accordion_settings['type'] : '';
        $accordion_class = isset($accordion_settings['accordion_class']) ? (string) $accordion_settings['accordion_class'] : '';
        $form_section_data = isset($accordion_settings['form_section_data']) && is_array($accordion_settings['form_section_data']) ? $accordion_settings['form_section_data'] : array();
        $accordion_title = isset($accordion_settings['title']) ? $accordion_settings['title'] : '';

        if ($accordion_type == 'form_table') {
            $loop = isset($accordion_settings['accordion_loop']) ? $accordion_settings['accordion_loop'] : 1;
            $is_closed = $loop > 1;
            $is_delete = isset($accordion_settings['is_delete']) ? $accordion_settings['is_delete'] : false;

            echo '<div class="' . esc_attr(($is_delete ? 'zamartz-accordion-delete ' : 'zamartz-accordion-simple ') . $accordion_class) . '">
					<div class="zamartz-form-section"';
            $this->print_data_attributes($form_section_data);
            echo '>
						<p class="zamartz-panel-header">
							';
            if ($is_delete) {
                echo '<button type="button" class="zamartz-toggle-indicator' . ($is_closed ? ' closed' : '') . '"' . ($is_closed ? ' aria-expanded="false"' : ' aria-expanded="true"') . '>
										' . wp_kses(get_zamartz_scalar_text($accordion_title), get_zamartz_allowed_plugin_html()) . '
									</button>
									<button aria-label="' . esc_attr(
                    /* translators: %s: the title of the section being removed. */
                    sprintf(__('Remove %s', 'checkout-field-visibility-for-woocommerce'), wp_strip_all_tags((string) $accordion_title))
                ) . '" type="button" class="zamartz-delete-accordion"></button>
                                    ';
            } else {
                echo '<button type="button" class="zamartz-toggle-indicator' . ($is_closed ? ' closed' : '') . '"' . ($is_closed ? ' aria-expanded="false"' : ' aria-expanded="true"') . '>' . wp_kses(get_zamartz_scalar_text($accordion_title), get_zamartz_allowed_plugin_html()) . '</button>';
            }
            echo '
						</p>
						<div class="zamartz-form-table"' . ($is_closed ? ' style="display: none;"' : '') . '>';
            $this->generate_form_table_html($table_section_array, $table_params);
            echo '</div>
				</div>
			</div>';
            return;
        }

        $nonce = isset($table_section_array['nonce']) && is_string($table_section_array['nonce']) ? $table_section_array['nonce'] : '';
        $row_data = isset($table_section_array['row_data']) && is_array($table_section_array['row_data']) ? $table_section_array['row_data'] : array();
        $row_footer = isset($table_section_array['row_footer']) && is_array($table_section_array['row_footer']) ? $table_section_array['row_footer'] : array();

        $is_link = (isset($row_footer['is_link']) && $row_footer['is_link'] !== false) ? $row_footer['is_link'] : false;
        $is_button = (isset($row_footer['is_button']) && $row_footer['is_button'] !== false) ? $row_footer['is_button'] : false;

        if ($accordion_type == 'save_footer') {
            $has_ajax_action = !empty($table_section_array['has_ajax_action']);
            //The rows are passed as data (since 2.4.3), so the rail prints each cell escaped
            $this->generate_rail_html($accordion_settings, $row_data, $is_link, $is_button, $nonce, $has_ajax_action);
            return;
        }

        echo '<div class="' . esc_attr(trim('zamartz-accordion-simple ' . $accordion_class)) . '">
					<div class="zamartz-form-section"';
        $this->print_data_attributes($form_section_data);
        echo '>
						<p class="zamartz-panel-header">
							<button type="button" class="zamartz-toggle-indicator" aria-expanded="true">' . wp_kses(get_zamartz_scalar_text($accordion_title), get_zamartz_allowed_plugin_html()) . '</button>
						</p>
						<div class="zamartz-form-table">
							<table class="form-table">
								<tbody>
									';
        $this->print_table_rows($row_data);

        if (!empty($row_footer) && is_array($is_link) && !empty($is_link)) {
            $link = isset($is_link['link']) ? $is_link['link'] : '';
            $link_title = isset($is_link['title']) ? $is_link['title'] : '';
            //"alt" is not an attribute of a link; it was meant as the link's description
            $has_link_description = isset($is_link['alt']) && $is_link['alt'] !== '';
            echo '<tr class="zamartz-accordion-footer-link"><td colspan="2">';
            echo '<a' . ($has_link_description ? ' title="' . esc_attr($is_link['alt']) . '"' : '') . ' target="_blank" href="' . esc_url(get_zamartz_admin_link_url($link)) . '">' . wp_kses(get_zamartz_scalar_text($link_title), get_zamartz_allowed_plugin_html()) . ' <span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__('(opens in a new tab)', 'checkout-field-visibility-for-woocommerce') . '</span></a>';
            echo '</td></tr>';
        }

        echo '
								</tbody>
							</table>
						</div>
					</div>
				</div>';
    }

    /**
     * Print the rows of an accordion's table: each cell through the shared allow-list.
     *
     * @since	2.4.3
     * @param	array	$row_data	Rows, each with 'data' (the cells) and optionally 'row_id', 'row_class', 'col_span', 'tabindex'.
     */
    private function draw_print_table_rows($row_data)
    {
        foreach ((array) $row_data as $table_row) {
            echo '<tr valign="top"';
            if (isset($table_row['row_id']) && !empty($table_row['row_id'])) {
                echo ' id="' . esc_attr($table_row['row_id']) . '"';
            }
            if (isset($table_row['row_class']) && !empty($table_row['row_class'])) {
                echo ' class="' . esc_attr($table_row['row_class']) . '"';
            }
            echo '>';
            foreach ((isset($table_row['data']) ? (array) $table_row['data'] : array()) as $table_data) {
                echo '<td';
                if (isset($table_row['col_span'])) {
                    echo ' colspan="' . absint($table_row['col_span']) . '"';
                }
                if (isset($table_row['tabindex'])) {
                    echo ' tabindex="' . intval($table_row['tabindex']) . '"';
                }
                echo '>' . wp_kses(get_zamartz_scalar_text($table_data), get_zamartz_allowed_plugin_html()) . '</td>';
            }
            echo '</tr>';
        }
    }

    /**
     * Generate the right rail: the box beside the settings with the plugin's details and Save changes.
     *
     * Since 2.4.0 it stays in view with CSS position: sticky (no scroll
     * script), has its own class names and styles (zamartz-rail-*), and its
     * footer is a flex row, not two floats in a table cell. It drops under
     * the settings on narrow screens.
     *
     * Kept for released plugins and their scripts: the classes
     * zamartz-accordion-sidebar and zamartz-form-section, the data-toggle
     * attribute, the ids publishing-action and zamartz-status-debug, the
     * spinner and the button's data-action. A data-custom-affix-height
     * (older plugins pass 88 on WooCommerce screens) sets how far from the
     * top of the window the rail stops.
     *
     * @since	2.4.0
     * @param	array			$accordion_settings		The accordion settings (title, accordion_class, form_section_data).
     * @param	array|string	$row_html				The rows as data, as in a table_section_array's row_data (since 2.4.3, printed cell by cell), or, from older callers, the rows' HTML (printed through the shared allow-list).
     * @param	array|false		$footer_link			Optional link on the left of the footer.
     * @param	array|false		$save_button			The save button.
     * @param	string			$nonce					The nonce field.
     * @param	bool			$has_ajax_action		Whether the screen has an Ajax action without a Save button (since 2.4.1).
     */
    private function draw_generate_rail_html($accordion_settings, $row_html, $footer_link, $save_button, $nonce, $has_ajax_action = false)
    {
        $accordion_class = isset($accordion_settings['accordion_class']) ? (string) $accordion_settings['accordion_class'] : '';
        $form_section_data = isset($accordion_settings['form_section_data']) && is_array($accordion_settings['form_section_data']) ? $accordion_settings['form_section_data'] : array();
        $title = isset($accordion_settings['title']) ? $accordion_settings['title'] : '';
        $has_rail_top = isset($form_section_data['custom-affix-height']) && is_numeric($form_section_data['custom-affix-height']);
        $has_footer_link = is_array($footer_link) && !empty($footer_link);
        $has_save_button = is_array($save_button) && !empty($save_button);
        $has_rows = is_array($row_html) ? !empty($row_html) : (is_string($row_html) && $row_html !== '');

        echo '<div class="' . esc_attr(trim('zamartz-accordion-simple zamartz-rail ' . $accordion_class)) . '"' . ($has_rail_top ? ' style="--zamartz-rail-top: ' . absint($form_section_data['custom-affix-height']) . 'px;"' : '') . '>
					<div class="zamartz-form-section zamartz-rail-panel"';
        $this->print_data_attributes($form_section_data);
        echo '>
						<p class="zamartz-panel-header">
							<button type="button" class="zamartz-toggle-indicator" aria-expanded="true">' . wp_kses(get_zamartz_scalar_text($title), get_zamartz_allowed_plugin_html()) . '</button>
						</p>
						<div class="zamartz-form-table zamartz-rail-body">';
        if ($has_rows) {
            echo '<table class="form-table zamartz-rail-table"><tbody>';
            if (is_array($row_html)) {
                $this->print_table_rows($row_html);
            } else {
                echo wp_kses($row_html, get_zamartz_allowed_plugin_html());
            }
            echo '</tbody></table>';
        }
        if ($has_footer_link || $has_save_button) {
            echo '<div class="zamartz-rail-footer">';
        }
        if ($has_footer_link) {
            $link_address = get_zamartz_admin_link_url(isset($footer_link['link']) ? $footer_link['link'] : '');
            echo '<p class="publishing-settings zamartz-rail-link">';
            echo '<a';
            if (isset($footer_link['id']) && !empty($footer_link['id'])) {
                echo ' id="' . esc_attr($footer_link['id']) . '"';
            }
            if (isset($footer_link['class']) && !empty($footer_link['class'])) {
                echo ' class="' . esc_attr($footer_link['class']) . '"';
            }
            echo ($link_address === '#' ? ' role="button"' : '') . ' href="' . esc_url($link_address) . '">' . wp_kses(get_zamartz_scalar_text(isset($footer_link['title']) ? $footer_link['title'] : ''), get_zamartz_allowed_plugin_html()) . '</a>';
            if (isset($footer_link['is_spinner_dashicon']) && $footer_link['is_spinner_dashicon'] === true) {
                echo '<span class="dashicons dashicons-update spin" style="display: none;" aria-hidden="true"></span>';
            }
            echo '</p>';
            /*
             * Since 2.4.2 the "Status & Debug" answer is drawn here, beside the
             * link, instead of in #zamartz-message at the top of the page. The
             * region is on the page before the answer arrives, so screen readers
             * announce it; the script moves focus to it. It creates the region
             * itself when an older template did not print it.
             */
            if (isset($footer_link['id']) && $footer_link['id'] === 'zamartz-status-debug') {
                echo '<div class="zamartz-status-debug-answer" role="status" aria-live="polite" tabindex="-1"></div>';
            }
        }
        if ($has_save_button) {
            $name = isset($save_button['name']) ? $save_button['name'] : '';
            $type = isset($save_button['type']) ? $save_button['type'] : 'submit';
            $class = isset($save_button['class']) ? $save_button['class'] : '';
            $value = isset($save_button['value']) ? $save_button['value'] : '';
            echo '<p id="publishing-action" class="zamartz-rail-actions">';
            echo '<span class="spinner zamartz-rail-spinner" aria-hidden="true"></span>';
            echo '<input' . (isset($save_button['action']) ? ' data-action="' . esc_attr($save_button['action']) . '"' : '') . ' name="' . esc_attr($name) . '" type="' . esc_attr($type) . '" class="' . esc_attr(trim($class . ' zamartz-rail-save')) . '" value="' . esc_attr($value) . '">';
            //A hidden nonce field made by wp_nonce_field()
            echo wp_kses($nonce, get_zamartz_allowed_plugin_html());
            echo '</p>';
        }
        if ($has_footer_link || $has_save_button) {
            echo '</div>';
        }

        /*
         * Without a Save button the settings nonce is still needed by any other
         * Ajax action on the screen: the "Status & Debug" link, license buttons,
         * a button row. Before 2.4.1 it was printed only beside a Save button,
         * so an activation-only screen had to print its own.
         */
        if (!$has_save_button) {
            if ($nonce !== '') {
                echo wp_kses($nonce, get_zamartz_allowed_plugin_html());
            } elseif ($has_footer_link || $has_ajax_action) {
                wp_nonce_field('zamartz-settings', 'zamartz_settings_nonce', true, true);
            }
        }
        echo '</div>
					</div>
				</div>';
    }

    /**
     * Generate the form table HTML inside the defined accordion
     * 
     * @since	1.0.0
     * @see		Zamartz_HTML_Template::generate_accordion_html()
     * @param 	array	$table_section_array	Generate respective table inside the accordion
     * @param 	array	$table_params			Added information for the table that is generating
     */
    private function draw_generate_form_table_html($table_section_array, $table_params)
    {
        $table_params = is_array($table_params) ? $table_params : array();
        $section_type = isset($table_params['section_type']) ? $table_params['section_type'] : '';
        $form_data = isset($table_params['form_data']) && is_array($table_params['form_data']) ? $table_params['form_data'] : array();
        $key = isset($table_params['key']) ? $table_params['key'] : '';
        $input_prefix = isset($table_params['input_prefix']) ? $table_params['input_prefix'] : '';
        $is_tristate_button = isset($table_params['is_tristate_button']) ? $table_params['is_tristate_button'] : false;

        echo '<table class="form-table"><tbody>';
        foreach ((array) $table_section_array as $section_data) {
            if (!is_array($section_data)) {
                continue;
            }
            $field_options = isset($section_data['field_options']) ? $section_data['field_options'] : array();
            $option_settings = isset($section_data['option_settings']) && is_array($section_data['option_settings']) ? $section_data['option_settings'] : array();
            $section_class = isset($section_data['section_class']) && !empty($section_data['section_class']) ? $section_data['section_class'] : '';
            $is_multi = isset($section_data['is_multi']) ? $section_data['is_multi'] : false;
            $is_select2 = isset($section_data['is_select2']) ? $section_data['is_select2'] : false;

            //A row with a help icon gets an extra class so narrow screens can put the icon beside the label and the field under both (added classes only; the row's own class is kept).
            $has_help_tip = isset($section_data['tooltip_desc']) && !empty($section_data['tooltip_desc']);
            $row_classes = trim($section_class . ' zamartz-field-row' . ($has_help_tip ? ' zamartz-field-row-has-help' : ''));
            //A disabled or locked field's row is marked too, so it can be styled (since 2.4.1)
            if (!empty($section_data['locked'])) {
                $row_classes .= ' zamartz-field-row-disabled zamartz-field-row-locked';
            } elseif (!empty($section_data['disabled'])) {
                $row_classes .= ' zamartz-field-row-disabled';
            }
            //A password row and a row with a note are marked, so the note can sit under the password and its show button (since 2.4.2)
            if (isset($section_data['type']) && $section_data['type'] === 'input_password') {
                $row_classes .= ' zamartz-field-row-password';
            }
            if (isset($section_data['note']) && is_scalar($section_data['note']) && trim((string) $section_data['note']) !== '') {
                $row_classes .= ' zamartz-field-row-has-note';
            }
            echo '<tr valign="top" class="' . esc_attr($row_classes) . '">';
            if (isset($section_data['title']) && !empty($section_data['title'])) {
                $section_title = $section_data['title'];
                echo '<th tabindex="0" scope="row" class="titledesc">' . wp_kses(get_zamartz_scalar_text($section_data['title']), get_zamartz_allowed_plugin_html()) . '</th>';
            } else {
                $section_title = '';
            }

            echo '<td class="zamartz-field-cell"' . ($section_title === '' ? ' colspan="2"' : '') . '>';
            if (isset($section_data['tooltip_desc']) && !empty($section_data['tooltip_desc'])) {
                $tooltip_id = isset($option_settings['name']) ? (string) $option_settings['name'] : 'zamartz_field';
                $tooltip_id .= !empty($key) ? '_' . $key : '';
                $tooltip_id_text = $tooltip_id . '_tooltip';
                $this->print_tooltip_html($section_data['tooltip_desc'], $tooltip_id_text);
                $option_settings['tooltip_id_text'] = $tooltip_id_text;
            }

            $type = isset($section_data['type']) && !empty($section_data['type']) ? $section_data['type'] : '';

            $field_settings = array(
                'title' => $section_title,                  //Section title for "Aria label"
                'key' => $key,                              //Current key of loop
                'is_multi' => $is_multi,                    //Is multi?
                'is_select2' => $is_select2,                //Is select2?
                'input_prefix' => $input_prefix,            //Prefix to add prior to name
                'form_data' => $form_data,                  //Current form data retrieved from database
                'section_type' => $section_type,            //The current section eg. Shipping|Billing|Zamartz Settings
                'type' => $type,                            //Field type to apply logic
                'field_options' => $field_options,          //Field list
                'option_settings' => $option_settings,      //Additional settings
                'is_tristate_button' => $is_tristate_button //Check if form has tristate button functionality
            );
            if (isset($section_data['input_value'])) {
                $field_settings['input_value'] = $section_data['input_value'];
            }
            //Field states (since 2.4.1): drawn disabled, a note under the control, choices that cannot be picked
            //'secret' since 2.4.2: the license script empties the field after a license change
            foreach (array('disabled', 'locked', 'note', 'disabled_choices', 'secret') as $state_name) {
                if (isset($section_data[$state_name])) {
                    $field_settings[$state_name] = $section_data[$state_name];
                }
            }
            $this->get_field_settings($field_settings);

            /*
             * Markup the plugin builds itself (escaping each value as it goes), such as
             * Chart Blocks' live chart preview: a string goes through the shared
             * allow-list, a callable (since 2.4.3) prints it from the plugin's own code.
             * See print_plugin_built_markup().
             */
            if (isset($section_data['additional_content']) && !empty($section_data['additional_content'])) {
                $this->print_column_content($section_data['additional_content']);
            }

            echo '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

    /**
     * A help icon whose text shows on hover and is read by screen readers.
     *
     * @since	2.4.0
     * @param	string	$tooltip_text	The help text. The tooltip script shows it as HTML, so simple tags such as <br> still work.
     * @param	string	$tooltip_id		Optional id, for aria-describedby on the field.
     * @return	string
     */
    public function get_tooltip_html($tooltip_text, $tooltip_id = '')
    {
        ob_start();
        $this->print_tooltip_html($tooltip_text, $tooltip_id);
        return ob_get_clean();
    }

    /**
     * Print the help icon of get_tooltip_html(), escaped where it is printed.
     *
     * @since	2.4.3
     * @param	string	$tooltip_text	The help text (simple HTML).
     * @param	string	$tooltip_id		Optional id, for aria-describedby on the field.
     */
    private function draw_print_tooltip_html($tooltip_text, $tooltip_id = '')
    {
        $tooltip_text = wp_kses(get_zamartz_scalar_text($tooltip_text), get_zamartz_allowed_plugin_html());
        echo '<span' . ($tooltip_id !== '' ? ' role="tooltip" id="' . esc_attr($tooltip_id) . '"' : '') . ' aria-label="' . esc_attr(wp_strip_all_tags($tooltip_text)) . '" data-tip="' . esc_attr($tooltip_text) . '" class="zamartz-help-tip"></span>';
    }

    /**
     * Generate a simple table with basic parameters
     * @param 	array	$table_section_array	Generate respective table inside the accordion
     * @param 	array	$table_params			Added information for the table that is generating
     * @return	string	The table's HTML. Since 2.4.3 print_simple_table_html() prints it in place.
     */
    public function generate_simple_table_html($table_section_array, $table_params)
    {
        ob_start();
        $this->print_simple_table_html($table_section_array, $table_params);
        return ob_get_clean();
    }

    /**
     * Print a simple table (see generate_simple_table_html()), escaped where it is printed.
     *
     * @since	2.4.3
     * @param 	array	$table_section_array	'row_head' (title, colspan) and 'row_data' (each with 'column_data', optionally 'tabindex').
     * @param 	array	$table_params			'class' for the table.
     */
    private function draw_print_simple_table_html($table_section_array, $table_params)
    {
        $table_class = isset($table_params['class']) && !empty($table_params['class']) ? $table_params['class'] : '';

        $row_head = isset($table_section_array['row_head']) && !empty($table_section_array['row_head']) ? $table_section_array['row_head'] : array();
        $title = isset($row_head['title']) && !empty($row_head['title']) ? $row_head['title'] : '';
        $has_colspan = isset($row_head['colspan']) && !empty($row_head['colspan']);

        $row_data = isset($table_section_array['row_data']) && !empty($table_section_array['row_data']) ? $table_section_array['row_data'] : array();
        echo '<div class="zamartz-wrapper zamartz-horizontal-bar zamartz-simple-table-wrapper">
                <table' . ($table_class !== '' ? ' class="' . esc_attr($table_class) . '"' : '') . '>
                    <thead>
                        <tr>
                            <th' . ($has_colspan ? ' colspan="' . absint($row_head['colspan']) . '"' : '') . '>
                                <h3>' . wp_kses(get_zamartz_scalar_text($title), get_zamartz_allowed_plugin_html()) . '</h3>
                            </th>
                        </tr>
                    </thead>
                    <tbody>';
        foreach ((array) $row_data as $row) {
            echo '<tr' . (isset($row['tabindex']) && $row['tabindex'] !== false ? ' tabindex="' . intval($row['tabindex']) . '"' : '') . '>';
            foreach ((isset($row['column_data']) ? (array) $row['column_data'] : array()) as $column) {
                echo '<td>' . wp_kses(get_zamartz_scalar_text($column), get_zamartz_allowed_plugin_html()) . '</td>';
            }
            echo '</tr>';
        }
        echo '      </tbody>
                </table>
            </div>';
    }

    /**
     * Generate metabox content
     * @param 	array	$meta_box_settings	    Settings to generate the meta box content
     */
    private function draw_generate_metabox_html($meta_box_settings, $plugin_input_prefix)
    {
        echo '<div class="zamartz-wrapper" data-input_prefix="' . esc_attr($plugin_input_prefix) . '">';
        foreach ((array) $meta_box_settings as $settings) {
            $class = isset($settings['class']) && !empty($settings['class']) ? $settings['class'] : '';
            $title = isset($settings['title']) ? get_zamartz_scalar_text($settings['title']) : '';
            $title_location = isset($settings['title_location']) ? $settings['title_location'] : '';
            echo '<div class="' . esc_attr(trim('zamartz-metabox-row ' . $class)) . '">';
            if ($title_location == 'top') {
                echo '<div class="zamartz-metabox-top">' . wp_kses($title, get_zamartz_allowed_plugin_html()) . '</div>';
            } elseif ($title_location == 'left') {
                echo '<div class="zamartz-metabox-left">' . wp_kses($title, get_zamartz_allowed_plugin_html()) . '</div>';
            }
            $this->get_field_settings($settings);
            if ($title_location == 'right') {
                echo '<span class="zamartz-metabox-right">' . wp_kses($title, get_zamartz_allowed_plugin_html()) . '</span>';
            } elseif ($title_location == 'bottom') {
                echo '<div class="zamartz-metabox-bottom">' . wp_kses($title, get_zamartz_allowed_plugin_html()) . '</div>';
            }
            echo '</div>';
        }
        echo '</div>';
    }

    /**
     * The stored value of a field: from input_value, or else from form_data by its name (and key).
     *
     * @since	2.4.0
     * @param	array	$settings		The field settings.
     * @param	string	$option_name	The field's name without the "[key]" part.
     * @param	string	$key			The ruleset key, or ''.
     * @return	mixed	'' when there is none.
     */
    private function get_field_stored_value($settings, $option_name, $key)
    {
        if (isset($settings['input_value'])) {
            return $settings['input_value'];
        }
        $form_data = isset($settings['form_data']) && is_array($settings['form_data']) ? $settings['form_data'] : array();
        if ($key !== '' && isset($form_data[$option_name]) && is_array($form_data[$option_name]) && isset($form_data[$option_name][$key])) {
            return $form_data[$option_name][$key];
        }
        if ($key === '' && isset($form_data[$option_name])) {
            return $form_data[$option_name];
        }
        return '';
    }

    /**
     * The id of a field's note: the option name (with the ruleset key) and "_note".
     *
     * A field with no option name (a button row) gets a numbered id.
     *
     * @since	2.4.1
     * @param	string	$option_name	The field's option name, or ''.
     * @param	string	$key			The ruleset key, or ''.
     * @return	string
     */
    public function get_field_note_id($option_name, $key)
    {
        static $unnamed_note_count = 0;
        if ($option_name === '') {
            $unnamed_note_count++;
            return 'zamartz_field_' . $unnamed_note_count . '_note';
        }
        return $option_name . ($key !== '' ? '_' . $key : '') . '_note';
    }

    /**
     * Get fieldset settings
     *
     * Every value and attribute is escaped here (since 2.4.0). Labels,
     * titles and descriptions may hold simple HTML (links, <strong>, form
     * controls); scripts and event attributes are removed.
     *
     * Field states (since 2.4.1), in the field's settings:
     * - 'disabled' => true draws the control disabled. A browser does not post
     *   a disabled control, a disabled switch or checkbox prints no hidden
     *   input, and the shared saves skip the field even when it is posted.
     * - 'locked' => true is 'disabled' for a setting that needs something
     *   first (such as an active license): disabled, never saved, and the
     *   note shown with a lock icon.
     * - 'note' => text (simple HTML) printed under the control, with an id the
     *   control's aria-describedby points at, together with its help text.
     * - For a select, 'disabled_choices' => array of choice keys, or a choice
     *   given as array( 'label' => ..., 'disabled' => true ) in field_options:
     *   shown but cannot be picked.
     *
     * Since 2.4.2, 'secret' => true on an input_text, input_password or
     * textarea (a license key, API password, purchase email): the stored
     * value is never printed (the field is drawn empty, whatever input_value
     * or the stored option holds), the browser is told not to fill it in
     * (autocomplete="off"), and data-zamartz-secret="true" lets the shared
     * script empty it after a license is activated, deactivated or cleared.
     * A handler that saves such a field must read an empty post as "keep the
     * stored value", as the paid add-ons' license handlers do. Without it
     * nothing changes.
     */
    private function draw_get_field_settings($settings, $is_label = false)
    {
        $type = isset($settings['type']) ? $settings['type'] : '';
        if (empty($type)) {
            return;
        }

        if (isset($settings['key']) && $settings['key'] !== '' && $settings['key'] !== null && $settings['key'] !== false) {
            $key = (string) $settings['key'];
            $add_input_name = '[' . $key . ']';
        } else {
            $add_input_name = '';
            $key = '';
        }

        $field_options = isset($settings['field_options']) && is_array($settings['field_options']) ? $settings['field_options'] : array();
        $form_data = isset($settings['form_data']) && is_array($settings['form_data']) ? $settings['form_data'] : array();
        $section_type = isset($settings['section_type']) ? $settings['section_type'] : '';
        $option_settings = isset($settings['option_settings']) && is_array($settings['option_settings']) ? $settings['option_settings'] : array();
        $title = isset($settings['title']) ? (string) $settings['title'] : '';
        //The control's accessible name: the title without tags (escaped where it is printed, since 2.4.3)
        $plain_title = wp_strip_all_tags($title);
        $option_name = isset($option_settings['name']) ? (string) $option_settings['name'] : '';
        $is_locked = !empty($settings['locked']);
        $is_disabled = $is_locked || !empty($settings['disabled']);

        //What the control's aria-describedby points at: the help text, a note given to a group of columns, and the field's own note
        $described_by_ids = array();
        foreach (array('tooltip_id_text', 'note_id_text') as $described_by_setting) {
            if (isset($option_settings[$described_by_setting]) && is_scalar($option_settings[$described_by_setting]) && (string) $option_settings[$described_by_setting] !== '') {
                $described_by_ids[] = (string) $option_settings[$described_by_setting];
            }
        }
        $note = isset($settings['note']) && is_scalar($settings['note']) ? trim((string) $settings['note']) : '';
        $note_id = '';
        if ($note !== '') {
            $note_id = $this->get_field_note_id($option_name, $key);
            $described_by_ids[] = $note_id;
        }
        $described_by = implode(' ', $described_by_ids);
        $is_required = isset($option_settings['is_required']) && $option_settings['is_required'] == true;
        $option_class = isset($option_settings['class']) && !empty($option_settings['class']) ? (string) $option_settings['class'] : '';
        //A secret field (since 2.4.2): the script empties it after a license change, the browser does not fill it in, and no stored value is printed
        $is_secret = !empty($settings['secret']);

        if ($is_label) {
            echo '<th tabindex="0" scope="row" class="titledesc">' . wp_kses($title, get_zamartz_allowed_plugin_html()) . '</th>
				<td>';
            if (isset($settings['tooltip_desc']) && !empty($settings['tooltip_desc'])) {
                $this->print_tooltip_html($settings['tooltip_desc']);
            }
        }

        switch ($type) {
            case 'tristate':
                $tristate_button_value = isset($settings['input_value']) ? $settings['input_value'] : '';
                $is_yes = false;
                $is_no = false;
                $is_default = false;
                if ($tristate_button_value == 'yes') {
                    $is_yes = true;
                } elseif ($tristate_button_value == 'default' || $tristate_button_value == '') {
                    $is_default = true;
                } elseif ($tristate_button_value == 'no') {
                    $is_no = true;
                }
                $tristate_class = 'zamartz-tristate-button';
                $tristate_class .= ($tristate_button_value == 'yes' || $tristate_button_value == 'no') ? ' zamartz-tristate-active' : '';
                /* translators: 1: a field's name, 2: Y, Default or N. */
                $radio_label_format = __('Require %1$s %2$s', 'checkout-field-visibility-for-woocommerce');
                echo '
                <div class="zamartz-tristate-label-and-btn-wrapper">
                    <span tabindex="0" class="zamartz-tristate-require-label">' . esc_html__('Require', 'checkout-field-visibility-for-woocommerce') . '</span>
                    <div class="' . esc_attr($tristate_class) . '" role="radiogroup">
                        <label class="zamartz-tristate-label on-switch-label' . ($is_yes ? ' active' : '') . '">Y</label>
                        <input tabindex="0" aria-label="' . ($plain_title != '' ? esc_attr(sprintf($radio_label_format, $plain_title, 'Y')) : '') . '" name="' . esc_attr($option_name) . '" type="radio" value="yes"' . ($is_yes ? ' checked' : '') . ($is_disabled ? ' disabled' : '') . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . '>
                        <input tabindex="0" aria-label="' . ($plain_title != '' ? esc_attr(sprintf($radio_label_format, $plain_title, __('Default', 'checkout-field-visibility-for-woocommerce'))) : '') . '" name="' . esc_attr($option_name) . '" type="radio" value="default"' . ($is_default ? ' checked' : '') . ($is_disabled ? ' disabled' : '') . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . '>
                        <input tabindex="0" aria-label="' . ($plain_title != '' ? esc_attr(sprintf($radio_label_format, $plain_title, 'N')) : '') . '" name="' . esc_attr($option_name) . '" type="radio" value="no"' . ($is_no ? ' checked' : '') . ($is_disabled ? ' disabled' : '') . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . '>
                        <label class="zamartz-tristate-label off-switch-label' . ($is_no ? ' active' : '') . '">N</label>
                        <div class="zamartz-tristate-indicator"></div>
                    </div>
                </div>';
                break;
            case 'checkbox':
                $input_prefix = isset($settings['input_prefix']) ? $settings['input_prefix'] : 'zamartz_admin_';
                $is_tristate_button = isset($settings['is_tristate_button']) && $settings['is_tristate_button'] != '' ? $settings['is_tristate_button'] : false;

                //Fieldsets are gathered first and printed after: linked checkboxes are printed together, after the others
                $checkbox_fieldsets = array();
                $checkbox_linked_array = array();

                foreach ($field_options as $option_index => $option_data) {
                    $input_name = $input_prefix . $section_type . $option_index;

                    if ($key !== '') {
                        $input_value = (isset($form_data[$input_name][$key]) && $form_data[$input_name][$key] == 'yes') ? true : false;
                        $tooltip_id = $input_name . '_' . $key;
                    } else {
                        $tooltip_id = $input_name;
                        $input_value = (isset($form_data[$input_name]) && $form_data[$input_name] == 'yes') ? true : false;
                    }

                    if (is_array($option_data)) {
                        $option_label = isset($option_data['label']) ? $option_data['label'] : '';
                        $checkbox_class = isset($option_data['class']) && $option_data['class'] != '' ? ' ' . $option_data['class'] : '';
                        $is_tristate_active = isset($option_data['is_tristate_active']) && $option_data['is_tristate_active'] != '' ? $option_data['is_tristate_active'] : false;
                        $is_checkbox_enabled = isset($option_data['is_checkbox_enabled']) ? $option_data['is_checkbox_enabled'] : true;
                        $tooltip_desc = isset($option_data['tooltip_desc']) ? $option_data['tooltip_desc'] : null;
                        $desc = isset($option_data['desc']) ? $option_data['desc'] : null;
                        $is_linked_checkbox = isset($option_data['is_linked_checkbox']) && $option_data['is_linked_checkbox'] != '' ? $option_data['is_linked_checkbox'] : array();
                    } else {
                        $option_label = $option_data;
                        $checkbox_class = '';
                        $tooltip_desc = null;
                        $desc = null;
                        $is_checkbox_enabled = true;
                        $is_tristate_active = false;
                        $is_linked_checkbox = array();
                    }

                    $tristate_settings = null;
                    if ($is_tristate_button && $is_tristate_active) {
                        $tristate_settings = array(
                            'title' => $option_label,
                            'key' => $key,
                            'type' => 'tristate',
                            'disabled' => $is_disabled,
                            'input_value' => (isset($form_data[$input_name . '_switch'][$key]) ? $form_data[$input_name . '_switch'][$key] : 'default'),
                            'option_settings' => array(
                                'name' => $input_name . '_switch' . $add_input_name,
                            )
                        );
                    }

                    $fieldset = array(
                        'input_name' => $input_name,
                        'hidden_input_name' => $input_name . $add_input_name,
                        'input_value' => $input_value,
                        'tooltip_id' => $tooltip_id,
                        'tooltip_desc' => $tooltip_desc,
                        'option_label' => $option_label,
                        'checkbox_class' => $checkbox_class,
                        'is_checkbox_enabled' => $is_checkbox_enabled,
                        'desc' => $desc,
                        'tristate_settings' => $tristate_settings,
                    );

                    //Is the checkbox linked with another?
                    if (!empty($is_linked_checkbox) && isset($is_linked_checkbox['id'])) {
                        $checkbox_linked_array[$is_linked_checkbox['id']]['fieldsets'][] = $fieldset;
                        $checkbox_linked_array[$is_linked_checkbox['id']]['title'] = isset($is_linked_checkbox['title']) ? $is_linked_checkbox['title'] : '';
                    } else {
                        $checkbox_fieldsets[] = $fieldset;
                    }
                }
                foreach ($checkbox_fieldsets as $fieldset) {
                    $this->print_checkbox_fieldset($fieldset, $is_disabled, $described_by);
                }
                foreach ($checkbox_linked_array as $checkbox_linked_name => $checkbox_linked_data) {
                    $linked_input_value = (isset($form_data[$checkbox_linked_name][$key]) && !empty($form_data[$checkbox_linked_name][$key])) ? $form_data[$checkbox_linked_name][$key] : '';
                    $checkbox_settings = array(
                        'title' => '',
                        'key' => $key,
                        'type' => 'toggle_switch',
                        'disabled' => $is_disabled,
                        'input_value' => $linked_input_value,
                        'option_settings' => array(
                            'name' => $checkbox_linked_name,
                        )
                    );

                    echo '<div class="zamartz-linked-checkbox">';
                    echo '<div class="zamartz-linked-checkbox-switch">';
                    echo '<span class="zamartz-linked-checkbox-switch-label">' . wp_kses(get_zamartz_scalar_text($checkbox_linked_data['title']), get_zamartz_allowed_plugin_html()) . '</span>';
                    $this->get_field_settings($checkbox_settings);
                    echo '</div>';
                    foreach ($checkbox_linked_data['fieldsets'] as $fieldset) {
                        $this->print_checkbox_fieldset($fieldset, $is_disabled, $described_by);
                    }
                    echo '</div>';
                }
                break;
            case 'button':
                $input_value = isset($settings['input_value']) ? $settings['input_value'] : '';
                $wrapper_class = isset($option_settings['wrapper']['class']) ? $option_settings['wrapper']['class'] : '';
                if (!empty($wrapper_class)) {
                    echo '<div class="' . esc_attr($wrapper_class) . '">';
                }
                $is_spinner_dashicon = isset($option_settings['is_spinner_dashicon']) ? $option_settings['is_spinner_dashicon'] : false;
                $button_class = isset($option_settings['class']) ? $option_settings['class'] : '';
                echo '<button type="button" class="' . esc_attr($button_class) . '"';
                if (isset($option_settings['data-params'])) {
                    $this->print_data_attributes($option_settings['data-params']);
                }
                echo ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . ($is_disabled ? ' disabled' : '') . '>' . wp_kses(get_zamartz_scalar_text($input_value), get_zamartz_allowed_plugin_html()) . '</button>
				' . ($is_spinner_dashicon ? '<span class="dashicons dashicons-update spin" style="display: none;" aria-hidden="true"></span>' : '') . '
				<span tabindex="0" class="zamartz-message" role="status"></span>';
                if (!empty($wrapper_class)) {
                    echo '</div>';
                }
                break;
            case 'dismiss_notice':
                $input_value = isset($settings['input_value']) ? $settings['input_value'] : '';
                $button_class = isset($option_settings['class']) ? $option_settings['class'] : '';
                echo '
				<div class="notice notice-info zamartz-dismiss-notice">
					<p>
						' . wp_kses(get_zamartz_scalar_text($input_value), get_zamartz_allowed_plugin_html()) . '
						<button type="button" class="' . esc_attr(trim('notice-dismiss ' . $button_class)) . '">
							<span class="screen-reader-text">' . esc_html__('Dismiss this notice.', 'checkout-field-visibility-for-woocommerce') . '</span>
						</button>
					</p>
				</div>';
                break;
            case 'select':
                $is_select2 = isset($settings['is_select2']) ? $settings['is_select2'] : false;
                $is_multi = isset($settings['is_multi']) ? $settings['is_multi'] : false;

                $selected_value = isset($settings['input_value']) ? $settings['input_value'] : '';
                if (empty($selected_value)) {
                    $selected_value = $this->get_field_stored_value(array('form_data' => $form_data), $option_name, $key);
                    $selected_value = $selected_value === false ? '' : $selected_value;
                }

                $input_name = $option_name . $add_input_name;
                if ($is_multi === true) {
                    $input_name .= '[]';
                }
                $select_class = isset($option_settings['class']) ? $option_settings['class'] : '';

                $disabled_choices = get_zamartz_field_disabled_choices($settings);
                /*
                 * Every select gets an accessible name (since 2.4.2): its row's title, or in a multi_column its
                 * column's label. Plugins no longer build their own select for that.
                 */
                $select_name_text = $plain_title;
                if ($select_name_text === '' && isset($settings['accessible_name']) && is_scalar($settings['accessible_name'])) {
                    $select_name_text = wp_strip_all_tags((string) $settings['accessible_name']);
                }
                echo '<select' . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . ($is_required ? ' required' : '') . ($is_disabled ? ' disabled' : '') . ' name="' . esc_attr($input_name) . '" class="' . esc_attr($select_class) . '"' . ($is_multi === true ? ' multiple="multiple"' : '');
                if (isset($option_settings['data-params'])) {
                    $this->print_data_attributes($option_settings['data-params']);
                }
                echo ($select_name_text !== '' ? ' aria-label="' . esc_attr($select_name_text) . '"' : '') . '>';
                foreach ($field_options as $option_index => $option_title) {
                    if ($is_select2 === true) {
                        $is_selected = true;
                    } elseif (is_array($selected_value) && in_array($option_index, $selected_value)) {
                        $is_selected = true;
                    } elseif (!is_array($selected_value) && (string) $selected_value === (string) $option_index) {
                        $is_selected = true;
                    } else {
                        $is_selected = false;
                    }
                    //A choice that cannot be picked (since 2.4.1); when it is the stored one it still shows as chosen
                    $is_choice_disabled = in_array((string) $option_index, $disabled_choices, true);
                    echo '<option' . ($is_selected ? ' selected' : '') . ($is_choice_disabled ? ' disabled' : '') . ' value="' . esc_attr($option_index) . '">' . esc_html(get_zamartz_field_choice_label($option_title)) . '</option>';
                }
                echo '</select>';
                break;
            case 'input_number':
                $input_name = $option_name . $add_input_name;
                $has_min = isset($option_settings['min']) && $option_settings['min'] !== false;
                $has_max = isset($option_settings['max']) && $option_settings['max'] !== false;
                $input_value = $this->get_field_stored_value($settings, $option_name, $key);

                echo '<input' . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . ($is_required ? ' required' : '') . ' aria-label="' . esc_attr($plain_title) . '"' . ($option_class !== '' ? ' class="' . esc_attr($option_class) . '"' : '') . ($has_min ? ' min="' . esc_attr($option_settings['min']) . '"' : '') . ($has_max ? ' max="' . esc_attr($option_settings['max']) . '"' : '') . ($is_disabled ? ' disabled' : '') . ' name="' . esc_attr($input_name) . '" type="number" value="' . esc_attr(is_scalar($input_value) ? $input_value : '') . '">';
                break;
            case 'input_text':
                $is_read_only = isset($option_settings['read_only']) && !empty($option_settings['read_only']);
                $input_name = $option_name . $add_input_name;
                $input_value = $is_secret ? '' : $this->get_field_stored_value($settings, $option_name, $key);

                echo '<input' . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . ($is_required ? ' required' : '') . ' aria-label="' . esc_attr($plain_title) . '"' . ($option_class !== '' ? ' class="' . esc_attr($option_class) . '"' : '') . ($is_read_only ? ' readonly' : '') . ($is_disabled ? ' disabled' : '') . ($is_secret ? ' data-zamartz-secret="true" autocomplete="off"' : '') . ' name="' . esc_attr($input_name) . '" type="text" value="' . esc_attr(is_scalar($input_value) ? $input_value : '') . '">';
                break;
            case 'input_password':
                $is_read_only = isset($option_settings['read_only']) && !empty($option_settings['read_only']);
                $input_name = $option_name . $add_input_name;
                $input_value = $is_secret ? '' : $this->get_field_stored_value($settings, $option_name, $key);

                //The password and its show button stay together on one line, so a note under them never overlaps the button (since 2.4.2)
                echo '<span class="zamartz-password-control"><input' . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . ($is_required ? ' required' : '') . ' aria-label="' . esc_attr($plain_title) . '"' . ($option_class !== '' ? ' class="' . esc_attr($option_class) . '"' : '') . ($is_read_only ? ' readonly' : '') . ($is_disabled ? ' disabled' : '') . ($is_secret ? ' data-zamartz-secret="true"' : '') . ' name="' . esc_attr($input_name) . '" type="password" autocomplete="off" value="' . esc_attr(is_scalar($input_value) ? $input_value : '') . '">
				<button type="button" class="zamartz-dashicon-button dashicons dashicons-visibility" aria-expanded="false" aria-label="' . esc_attr__('Show password', 'checkout-field-visibility-for-woocommerce') . '"></button></span>';
                break;
            case 'toggle_switch':
                $input_name = $option_name;
                $class = isset($option_settings['class']) && $option_settings['class'] !== false ? ' ' . $option_settings['class'] : '';

                if (isset($settings['input_value']) && $settings['input_value'] == 'yes') {
                    $input_value = true;
                } elseif (isset($settings['input_value']) && $settings['input_value'] == 'no') {
                    $input_value = false;
                } elseif (!isset($settings['input_value']) && $key !== '' && isset($form_data[$input_name][$key]) && $form_data[$input_name][$key] == 'yes') {
                    $input_value = true;
                } elseif (!isset($settings['input_value']) && $key === '' && isset($form_data[$input_name]) && $form_data[$input_name] == 'yes') {
                    $input_value = true;
                } else {
                    $input_value = false;
                }
                $input_name .= $add_input_name;

                echo '
				<label class="switch">
						<input' . ($is_required ? ' required' : '') . ' aria-label="' . esc_attr($plain_title) . '"' . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . ' type="checkbox" class="' . esc_attr('zamartz-checkbox' . $class) . '"' . ($input_value == true ? ' checked="checked"' : '') . ' value="1"' . ($is_disabled ? ' disabled' : '') . '>
						<span class="slider round"></span>';
                //Disabled: no hidden input, so the switch is not posted and a save cannot read it as "no"
                if (!$is_disabled) {
                    echo '
						<input' . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . ' name="' . esc_attr($input_name) . '" type="hidden">';
                }
                echo '
                </label>';
                break;
            case 'notice_box':
                $notice_title = isset($option_settings['title']) ? $option_settings['title'] : '';
                $notice_type = isset($option_settings['type']) ? $option_settings['type'] : '';
                $notice_description = isset($option_settings['description']) ? $option_settings['description'] : '';
                $notice_btn_link = isset($option_settings['btn_link']) ? $option_settings['btn_link'] : '';
                $notice_btn_text = isset($option_settings['btn_text']) ? $option_settings['btn_text'] : '';
                $notice_btn_class = isset($option_settings['btn_class']) ? ' ' . $option_settings['btn_class'] : '';
                //A box the user can close: its key is one of get_zamartz_dashboard_box_keys()
                $dismiss_key = isset($option_settings['dismiss_key']) ? sanitize_key($option_settings['dismiss_key']) : '';
                echo '
				<div class="zamartz-notice-box">
					<div class="' . esc_attr('zamartz-notice notice-' . $notice_type) . '">
						' . ($dismiss_key !== '' ? '<div class="zamartz-notice-header">' : '') . '<p>
							<strong>' . wp_kses(get_zamartz_scalar_text($notice_title), get_zamartz_allowed_plugin_html()) . '</strong>
						</p>';
                if ($dismiss_key !== '') {
                    $dismiss_label = isset($option_settings['dismiss_label']) ? (string) $option_settings['dismiss_label'] : __('Close this box', 'checkout-field-visibility-for-woocommerce');
                    echo '
						<button type="button" class="zamartz-dismiss-box" data-box_key="' . esc_attr($dismiss_key) . '">
							<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
							<span class="screen-reader-text">' . esc_html($dismiss_label) . '</span>
						</button>
					</div>';
                }
                echo '
						<p class="zamartz-notice-subcontent">
							' . wp_kses(get_zamartz_scalar_text($notice_description), get_zamartz_allowed_plugin_html()) . '
						</p>
						';
                if ($notice_btn_text !== '') {
                    $button_address = get_zamartz_admin_link_url($notice_btn_link);
                    echo '<p class="zamartz-notice-box-btn">
							<a';
                    if (isset($option_settings['data-params'])) {
                        $this->print_data_attributes($option_settings['data-params']);
                    }
                    echo ($button_address === '#' ? ' role="button"' : '') . ' class="' . esc_attr('button button-primary' . $notice_btn_class) . '" href="' . esc_url($button_address) . '">' . esc_html(wp_strip_all_tags((string) $notice_btn_text)) . '</a>
						</p>';
                }
                echo '
					</div>
				</div>
				';
                break;
            case 'textarea':
                $input_name = $option_name . $add_input_name;
                $has_rows = isset($option_settings['row']);
                //Before 2.4.0 a keyed textarea looked its value up under the name with "[key]" already added, and found nothing
                $input_value = $is_secret ? '' : $this->get_field_stored_value($settings, $option_name, $key);
                echo '<textarea' . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . ($has_rows ? ' rows="' . absint($option_settings['row']) . '"' : '') . ' aria-label="' . esc_attr($plain_title) . '"' . ($option_class !== '' ? ' class="' . esc_attr($option_class) . '"' : '') . ($is_disabled ? ' disabled' : '') . ($is_secret ? ' data-zamartz-secret="true" autocomplete="off"' : '') . ' name="' . esc_attr($input_name) . '">' . esc_textarea(is_scalar($input_value) ? (string) $input_value : '') . '</textarea>';
                break;
            case 'multi_column':
                $section_data = $option_settings;
                $depth = isset($settings['depth']) ? $settings['depth'] + 1 : 0;

                foreach ($section_data as $column) {
                    if (!is_array($column)) {
                        continue;
                    }
                    $field_type = isset($column['type']) ? $column['type'] : '';
                    $section_class = isset($column['section_class']) ? $column['section_class'] : '';
                    $column_option_settings = isset($column['option_settings']) && is_array($column['option_settings']) ? $column['option_settings'] : array();

                    if (isset($column['tooltip_desc']) && !empty($column['tooltip_desc'])) {
                        $tooltip_id = isset($column_option_settings['name']) ? (string) $column_option_settings['name'] : 'zamartz_field';
                        $tooltip_id .= $key !== '' ? '_' . $key : '';
                        $column_option_settings['tooltip_id_text'] = $tooltip_id . '_tooltip';
                    }

                    //A note on the group describes each column's control too
                    if ($note_id !== '') {
                        $column_option_settings['note_id_text'] = $note_id;
                    }

                    $row_settings = array(
                        'title' => '',
                        'key' => $key,
                        'type' => $field_type,
                        'option_settings' => $column_option_settings,
                        'field_options' => isset($column['field_options']) ? $column['field_options'] : array(),
                        'form_data' => $form_data,
                        'depth' => $depth,
                        //A select column is named by its label, or the group's title (since 2.4.2)
                        'accessible_name' => isset($column['label']) && is_scalar($column['label']) && (string) $column['label'] !== '' ? (string) $column['label'] : $title,
                        //The group's state applies to every column (since 2.4.1)
                        'disabled' => $is_disabled || !empty($column['disabled']),
                        'locked' => !empty($column['locked']),
                    );
                    foreach (array('note', 'disabled_choices') as $state_name) {
                        if (isset($column[$state_name])) {
                            $row_settings[$state_name] = $column[$state_name];
                        }
                    }

                    if (isset($column['input_value']) && $column['input_value'] != '') {
                        $row_settings['input_value'] = $column['input_value'];
                    }
                    if (isset($column['is_multi']) && $column['is_multi'] != '') {
                        $row_settings['is_multi'] = $column['is_multi'];
                    }
                    if (isset($column['is_select2']) && $column['is_select2'] != '') {
                        $row_settings['is_select2'] = $column['is_select2'];
                    }

                    if ($depth == 0) {
                        echo '<div class="' . esc_attr($section_class) . '">';
                    }
                    if (isset($column['label'])) {
                        echo '<label>' . wp_kses(get_zamartz_scalar_text($column['label']), get_zamartz_allowed_plugin_html()) . '</label>';
                    }
                    if (isset($column_option_settings['tooltip_id_text'])) {
                        $this->print_tooltip_html($column['tooltip_desc'], $column_option_settings['tooltip_id_text']);
                    }
                    $this->get_field_settings($row_settings, false);

                    if ($depth == 0) {
                        echo '</div>';
                    }
                }
                break;
            case 'button_row':
                /*
                 * A row of buttons (since 2.4.1). It has no option and saves
                 * nothing: the buttons have no name, and a save never lists it.
                 * option_settings: 'buttons' (each with 'label', and optionally
                 * 'class', 'action' for data-action, 'data-params', 'link' for
                 * an address, 'disabled'), 'class' for the row, and
                 * 'is_spinner_dashicon'. A status line follows for the answer.
                 */
                $row_class = isset($option_settings['class']) && is_string($option_settings['class']) ? $option_settings['class'] : '';
                $buttons = isset($option_settings['buttons']) && is_array($option_settings['buttons']) ? $option_settings['buttons'] : array();
                echo '<div class="' . esc_attr(trim('zamartz-button-row ' . $row_class)) . '">';
                foreach ($buttons as $button) {
                    if (!is_array($button)) {
                        continue;
                    }
                    $button_label = isset($button['label']) ? get_zamartz_scalar_text(resolve_zamartz_late_value($button['label'])) : '';
                    $button_class = isset($button['class']) && is_string($button['class']) ? $button['class'] : 'button';
                    $is_button_disabled = $is_disabled || !empty($button['disabled']);
                    $has_link = isset($button['link']) && is_scalar($button['link']) && (string) $button['link'] !== '';
                    if ($has_link && $is_button_disabled) {
                        echo '<a class="' . esc_attr(trim($button_class . ' disabled')) . '" role="link" aria-disabled="true"';
                    } elseif ($has_link) {
                        echo '<a class="' . esc_attr($button_class) . '" href="' . esc_url(get_zamartz_admin_link_url($button['link'])) . '"';
                    } else {
                        echo '<button type="button" class="' . esc_attr($button_class) . '"';
                    }
                    if (isset($button['data-params'])) {
                        $this->print_data_attributes($button['data-params']);
                    }
                    echo (isset($button['action']) && is_scalar($button['action']) ? ' data-action="' . esc_attr($button['action']) . '"' : '') . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '');
                    if ($has_link) {
                        echo '>' . wp_kses($button_label, get_zamartz_allowed_plugin_html()) . '</a>';
                        continue;
                    }
                    echo ($is_button_disabled ? ' disabled' : '') . '>' . wp_kses($button_label, get_zamartz_allowed_plugin_html()) . '</button>';
                }
                if (!empty($option_settings['is_spinner_dashicon'])) {
                    echo '<span class="dashicons dashicons-update spin" style="display: none;" aria-hidden="true"></span>';
                }
                echo '<span tabindex="0" class="zamartz-message" role="status"></span>';
                echo '</div>';
                break;
        }

        //The note under the control (since 2.4.1)
        if ($note !== '') {
            echo '<p class="description zamartz-field-note" id="' . esc_attr($note_id) . '">' . ($is_locked ? '<span class="dashicons dashicons-lock" aria-hidden="true"></span> ' : '') . wp_kses($note, get_zamartz_allowed_plugin_html()) . '</p>';
        }

        if ($is_label) {
            echo '</td>';
        }
    }

    /**
     * Print one checkbox of a 'checkbox' field, with its help icon, description and three-way switch.
     *
     * @since	2.4.3
     * @param	array	$fieldset		The checkbox, as gathered by get_field_settings().
     * @param	bool	$is_disabled	Whether the field is disabled.
     * @param	string	$described_by	The ids the control's aria-describedby lists.
     */
    private function print_checkbox_fieldset($fieldset, $is_disabled, $described_by)
    {
        $option_label = $fieldset['option_label'];
        echo '
                    <fieldset' . ($fieldset['tristate_settings'] !== null ? ' class="zamartz-tristate-button-wrapper"' : '') . '>
                            ';
        if ($fieldset['tooltip_desc'] !== null) {
            $this->print_tooltip_html($fieldset['tooltip_desc'], $fieldset['tooltip_id'] . '_tooltip');
        }
        echo '
                            <label for="' . esc_attr($fieldset['input_name']) . '">
                                ';
        if ($fieldset['is_checkbox_enabled'] && $is_disabled) {
            //Disabled: no hidden input, so nothing of it is posted
            echo '
                        <input aria-label="' . esc_attr(wp_strip_all_tags((string) $option_label)) . '"' . ($described_by !== '' ? ' aria-describedby="' . esc_attr($described_by) . '"' : '') . ' type="checkbox" class="' . esc_attr('zamartz-checkbox' . $fieldset['checkbox_class']) . '"' . ($fieldset['input_value'] == true ? ' checked="checked"' : '') . ' value="1" disabled>';
        } elseif ($fieldset['is_checkbox_enabled']) {
            echo '
                        <input aria-label="' . esc_attr(wp_strip_all_tags((string) $option_label)) . '" type="checkbox" class="' . esc_attr('zamartz-checkbox' . $fieldset['checkbox_class']) . '"' . ($fieldset['input_value'] == true ? ' checked="checked"' : '') . ' value="1">
                        <input aria-describedby="' . esc_attr($fieldset['tooltip_id']) . '" name="' . esc_attr($fieldset['hidden_input_name']) . '" type="hidden">';
        }
        echo wp_kses(get_zamartz_scalar_text($option_label), get_zamartz_allowed_plugin_html()) . '
                            </label>
                            ';
        if ($fieldset['desc'] !== null) {
            echo '<p tabindex="0" class="description">' . wp_kses(get_zamartz_scalar_text($fieldset['desc']), get_zamartz_allowed_plugin_html()) . '</p>';
        }
        echo '
                            ';
        if ($fieldset['tristate_settings'] !== null) {
            $this->get_field_settings($fieldset['tristate_settings']);
        }
        echo '
                    </fieldset>';
    }

    /**
     * Get Zamartz settings tab navigation
     * @param	array	$tab_list		    In-page sub menu navigation settings
     * @param	string	$current_tab		Current selected tab
     * @param	array	$section_list   	List to populate section navigation link
     * @param	string	$current_section	Current selected section
     */
    public function get_navigation_html($tab_list, $current_tab = '', $section_list = array(), $current_section = '')
    {
        if (empty($tab_list)) {
            return;
        }
        // The address of the tab that is open. The section links under the tabs are built from it (since 2.3.1).
        $current_tab_url = '';
        $url = '';
        echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__('ZAMARTZ settings', 'checkout-field-visibility-for-woocommerce') . '">';
        foreach ($tab_list as $tab) {
            $tab_slug = isset($tab['slug']) ? (string) $tab['slug'] : '';
            $tab_url = $tab_slug !== '' ? '&tab=' . rawurlencode($tab_slug) : '';
            if (is_network_admin()) {
                $url = network_admin_url('admin.php?page=zamartz-network-settings' . $tab_url);
            } else {
                $url = admin_url('admin.php?page=zamartz-settings' . $tab_url);
            }

            $is_current_tab = ($tab_slug == $current_tab && $tab_slug !== '');
            if ($is_current_tab) {
                $current_tab_url = $url;
            }
            echo '<a href="' . esc_url($url) . '" class="nav-tab' . ($is_current_tab ? ' nav-tab-active' : '') . '"' . ($is_current_tab ? ' aria-current="page"' : '') . '>' . esc_html(isset($tab['title']) ? $tab['title'] : '') . '</a>';
        }
        echo '</nav>';
        // Before 2.3.1 this passed the address of the last tab in the list, Add-ons, whichever tab was open.
        // A section on any other tab then linked to itself under Add-ons.
        $this->get_zamartz_sub_navigation($section_list, $current_tab, $current_section, '' !== $current_tab_url ? $current_tab_url : $url);
    }

    /**
     * Get Zamartz settings tab subnav
     *
     * @param	array	$section_list		Tab slug => (section slug => section name).
     * @param	string	$current_tab		The open tab.
     * @param	string	$current_section	The open section.
     * @param	string	$tab_url			The open tab's address, not yet escaped.
     */
    public function get_zamartz_sub_navigation($section_list, $current_tab, $current_section, $tab_url)
    {
        if (!is_array($section_list) || empty($section_list[$current_tab]) || !is_array($section_list[$current_tab])) {
            return;
        }
        echo '<ul class="subsubsub zamartz-sub-navigation">';
        foreach ($section_list[$current_tab] as $menu_slug => $menu_name) {
            $is_current = ((string) $menu_slug === (string) $current_section);
            $section_url = ((string) $menu_slug !== '') ? $tab_url . '&section=' . rawurlencode((string) $menu_slug) : $tab_url;
            echo '<li><a href="' . esc_url($section_url) . '"' . ($is_current ? ' class="current" aria-current="page"' : '') . '>' . esc_html(wp_strip_all_tags((string) $menu_name)) . '</a></li>';
        }
        echo '</ul>';
    }

    /**
     * Add modal form for deactivation
     */
    public function get_deactivation_plugin_modal()
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || ($screen->id != 'plugins' && $screen->id != 'plugins-network')) {
            return;
        }
        $base_plugin_name = (isset($this->plugin_url) && is_array($this->plugin_url) && isset($this->plugin_url['base_plugin_name'])) ? $this->plugin_url['base_plugin_name'] : '';
        $plugin_input_prefix = isset($this->plugin_input_prefix) ? (string) $this->plugin_input_prefix : '';

        $reasons = array(
            'not_needed' => array(__('I do not need this plugin any longer', 'checkout-field-visibility-for-woocommerce'), __('What changed?', 'checkout-field-visibility-for-woocommerce')),
            'better_plugin' => array(__('I found a plugin that better fulfills my needs', 'checkout-field-visibility-for-woocommerce'), __('What is the alternative plugin\'s name?', 'checkout-field-visibility-for-woocommerce')),
            'temporary_fix' => array(__('I only needed this for a short time / temporary fix', 'checkout-field-visibility-for-woocommerce'), __('What was the temporary need?', 'checkout-field-visibility-for-woocommerce')),
            'plugin_broke' => array(__('This plugin broke my site when activated', 'checkout-field-visibility-for-woocommerce'), __('What version of wordpress/other-plugins/themes are you using?', 'checkout-field-visibility-for-woocommerce')),
            'plugin_stopped' => array(__('The plugin stopped working at some point', 'checkout-field-visibility-for-woocommerce'), __('What did you do prior to it not working?', 'checkout-field-visibility-for-woocommerce')),
            'plugin_other' => array(__('Other (OR DO NOT SHARE)', 'checkout-field-visibility-for-woocommerce'), ''),
        );

        echo '
		<div data-plugin="' . esc_attr($base_plugin_name) . '" class="zamartz-modal" role="dialog" aria-modal="true">
		  <div class="zamartz-modal-content">
                <div class="zamartz-modal-header">
                    <button type="button" class="zamartz-modal-close" aria-label="' . esc_attr__('Close', 'checkout-field-visibility-for-woocommerce') . '">×</button>
                    <h3>' . esc_html__('If you have a moment, please let us know why you are deactivating', 'checkout-field-visibility-for-woocommerce') . '</h3>
                </div>
                <div class="zamartz-modal-body">';
        foreach ($reasons as $reason_value => $reason_text) {
            echo '
                    <p>
                        <label>
                            <input name="zamartz-deactivation-option" value="' . esc_attr($reason_value) . '" type="radio" class="zamartz-checkbox">
                            <span>' . esc_html($reason_text[0]) . '</span>';
            if ($reason_text[1] !== '') {
                echo '
                            <span class="zamartz-modal-input">
                                <input type="text" name="zamartz-deactivation-answer" placeholder="' . esc_attr($reason_text[1]) . '">
                            </span>';
            }
            echo '
                        </label>
                    </p>';
        }
        echo '
                </div>
                <div class="zamartz-modal-footer">
                    <button data-action="' . esc_attr($plugin_input_prefix . 'deactitvate_plugin') . '" type="button" class="zamartz-submit-deactivate button button-default">
                        ' . esc_html__('Submit & Deactivate', 'checkout-field-visibility-for-woocommerce') . '
                        <span class="dashicons dashicons-update spin" style="display: none;" aria-hidden="true"></span>
                    </button>
                    <button type="button" class="button button-primary zamartz-modal-close">' . esc_html__('Cancel', 'checkout-field-visibility-for-woocommerce') . '</button>
                </div>
		    </div>
		</div>';
    }
    /**
     * Draws through draw_generate_column_html() with the plugin style allowances on (see zamartz_allow_plugin_styles(), since 2.4.3).
     */
    public function generate_column_html($page_structure, $page_content = '')
    {
        zamartz_allow_plugin_styles();
        try {
            $this->draw_generate_column_html($page_structure, $page_content);
        } finally {
            zamartz_stop_allowing_plugin_styles();
        }
    }

    /**
     * Draws through draw_generate_accordion_html() with the plugin style allowances on (see zamartz_allow_plugin_styles(), since 2.4.3).
     */
    public function generate_accordion_html($accordion_settings, $table_section_array = array(), $table_params = array())
    {
        zamartz_allow_plugin_styles();
        try {
            $this->draw_generate_accordion_html($accordion_settings, $table_section_array, $table_params);
        } finally {
            zamartz_stop_allowing_plugin_styles();
        }
    }

    /**
     * Draws through draw_generate_rail_html() with the plugin style allowances on (see zamartz_allow_plugin_styles(), since 2.4.3).
     */
    public function generate_rail_html($accordion_settings, $row_html, $footer_link, $save_button, $nonce, $has_ajax_action = false)
    {
        zamartz_allow_plugin_styles();
        try {
            $this->draw_generate_rail_html($accordion_settings, $row_html, $footer_link, $save_button, $nonce, $has_ajax_action);
        } finally {
            zamartz_stop_allowing_plugin_styles();
        }
    }

    /**
     * Draws through draw_print_table_rows() with the plugin style allowances on (see zamartz_allow_plugin_styles(), since 2.4.3).
     */
    public function print_table_rows($row_data)
    {
        zamartz_allow_plugin_styles();
        try {
            $this->draw_print_table_rows($row_data);
        } finally {
            zamartz_stop_allowing_plugin_styles();
        }
    }

    /**
     * Draws through draw_print_tooltip_html() with the plugin style allowances on (see zamartz_allow_plugin_styles(), since 2.4.3).
     */
    public function print_tooltip_html($tooltip_text, $tooltip_id = '')
    {
        zamartz_allow_plugin_styles();
        try {
            $this->draw_print_tooltip_html($tooltip_text, $tooltip_id);
        } finally {
            zamartz_stop_allowing_plugin_styles();
        }
    }

    /**
     * Draws through draw_print_simple_table_html() with the plugin style allowances on (see zamartz_allow_plugin_styles(), since 2.4.3).
     */
    public function print_simple_table_html($table_section_array, $table_params)
    {
        zamartz_allow_plugin_styles();
        try {
            $this->draw_print_simple_table_html($table_section_array, $table_params);
        } finally {
            zamartz_stop_allowing_plugin_styles();
        }
    }

    /**
     * Draws through draw_generate_metabox_html() with the plugin style allowances on (see zamartz_allow_plugin_styles(), since 2.4.3).
     */
    public function generate_metabox_html($meta_box_settings, $plugin_input_prefix)
    {
        zamartz_allow_plugin_styles();
        try {
            $this->draw_generate_metabox_html($meta_box_settings, $plugin_input_prefix);
        } finally {
            zamartz_stop_allowing_plugin_styles();
        }
    }

    /**
     * Draws through draw_get_field_settings() with the plugin style allowances on (see zamartz_allow_plugin_styles(), since 2.4.3).
     */
    public function get_field_settings($settings, $is_label = false)
    {
        zamartz_allow_plugin_styles();
        try {
            $this->draw_get_field_settings($settings, $is_label);
        } finally {
            zamartz_stop_allowing_plugin_styles();
        }
    }
    /**
     * Draws through draw_generate_form_table_html() with the plugin style allowances on (see zamartz_allow_plugin_styles(), since 2.4.3).
     */
    public function generate_form_table_html($table_section_array, $table_params)
    {
        zamartz_allow_plugin_styles();
        try {
            $this->draw_generate_form_table_html($table_section_array, $table_params);
        } finally {
            zamartz_stop_allowing_plugin_styles();
        }
    }
}
