/**
 * Zamartz common JS logic
 *
 */
(function ($) {
    'use strict';

    /**
     * The license screen of a paid add-on (since 2.4.2): reading replies safely,
     * the Status & Debug answer, secret fields, per-field notes and the
     * zamartz:license-changed event.
     *
     * A license reply is the JSON a handler prints with wp_json_encode() and
     * wp_die(): { status, message, class?, data?, field_notes? }.
     * - data: button_class, button_text, button_attr ('activation' or
     *   'deactivation'), plugin_api_version, plugin_api_authorization.
     * - field_notes (optional): { field name: note HTML }, built on the server
     *   with get_zamartz_field_notes_for_reply(). A note replaces the field's
     *   note (<p class="zamartz-field-note" id="<name>_note">) or adds one; an
     *   empty note removes it. Fields not listed are left alone.
     *
     * After a license is activated, deactivated or cleared, one event is
     * triggered on document:
     *
     *     jQuery( document ).on( 'zamartz:license-changed', function ( event, change ) {
     *         // change.action:    'activated', 'deactivated' or 'cleared'
     *         // change.prefix:    the screen's input prefix, such as 'woo_disqus_'
     *         // change.is_active: whether the license is now active (true only after 'activated')
     *         // change.status:    the reply's status (true: a change is announced only after success)
     *         // change.answer:    the reply, as read
     *     } );
     */
    var zamartzLicense = {
        /**
         * The words shown when a request fails or its answer cannot be read.
         */
        getRequestFailedMessage: function () {
            var localized = window.zamartz_localized_object || {};
            return localized.request_failed_message || 'The request could not be completed. Try again.';
        },
        /**
         * The reply as an object, or null when it is missing or not JSON. Never throws.
         */
        readReply: function (reply) {
            var answer = reply;
            if (typeof reply === 'string') {
                try {
                    answer = JSON.parse(reply);
                } catch (error) {
                    return null;
                }
            }
            if (!answer || typeof answer !== 'object' || Array.isArray(answer)) {
                return null;
            }
            return answer;
        },
        /**
         * The reply's message as text for .html(), '' when it has none.
         */
        getMessage: function (answer) {
            return answer && typeof answer.message === 'string' ? answer.message : '';
        },
        /**
         * Post a license request. onAnswer receives the reply as read, or null when the request failed or the reply cannot be read.
         */
        send: function (requestData, onAnswer) {
            $.ajax({
                url: zamartz_localized_object.ajax_url,
                type: 'POST',
                data: requestData
            }).done(function (replyText) {
                onAnswer(zamartzLicense.readReply(replyText));
            }).fail(function () {
                onAnswer(null);
            });
        },
        /**
         * The license panel around an element: its accordion, or the whole screen.
         */
        getPanel: function (element) {
            var panel = $(element).closest('.zamartz-form-section');
            return panel.length ? panel : $(element).closest('.zamartz-wrapper');
        },
        /**
         * Empty the fields of the panel marked secret ('secret' => true in the field). Returns how many there were.
         */
        emptySecretFields: function (panel) {
            var secret_fields = panel.find('[data-zamartz-secret="true"]');
            secret_fields.val('');
            return secret_fields.length;
        },
        isFieldName: function (field_name) {
            return typeof field_name === 'string' && /^[A-Za-z0-9_\-\[\]]+$/.test(field_name);
        },
        changeDescribedBy: function (control, note_id, should_add) {
            var described_by = (control.attr('aria-describedby') || '').split(/\s+/).filter(function (described_by_id) {
                return described_by_id !== '' && described_by_id !== note_id;
            });
            if (should_add) {
                described_by.push(note_id);
            }
            if (described_by.length) {
                control.attr('aria-describedby', described_by.join(' '));
            } else {
                control.removeAttr('aria-describedby');
            }
        },
        /**
         * Update, add or remove each field's note from the reply's field_notes.
         */
        updateFieldNotes: function (field_notes, panel) {
            if (!field_notes || typeof field_notes !== 'object' || Array.isArray(field_notes)) {
                return;
            }
            Object.keys(field_notes).forEach(function (field_name) {
                if (!zamartzLicense.isFieldName(field_name)) {
                    return;
                }
                var control = panel.find('[name="' + field_name + '"]').first();
                if (!control.length) {
                    control = $('.zamartz-wrapper [name="' + field_name + '"]').first();
                }
                var note_id = field_name + '_note';
                var note = $('[id="' + note_id + '"]').first();
                var note_html = typeof field_notes[field_name] === 'string' ? field_notes[field_name] : '';
                if (note_html === '') {
                    note.remove();
                    if (control.length) {
                        zamartzLicense.changeDescribedBy(control, note_id, false);
                    }
                    return;
                }
                if (!note.length) {
                    if (!control.length) {
                        return;
                    }
                    note = $('<p class="description zamartz-field-note"></p>').attr('id', note_id);
                    var password_control = control.closest('.zamartz-password-control');
                    note.insertAfter(password_control.length ? password_control : control);
                    zamartzLicense.changeDescribedBy(control, note_id, true);
                }
                //Cleaned on the server through the shared allow-list (get_zamartz_field_notes_for_reply())
                note.html(note_html);
            });
        },
        /**
         * Update the button and the right rail from a reply's data, as before 2.4.2.
         */
        applyScreenData: function (button, data) {
            if (!data || typeof data !== 'object') {
                return;
            }
            if (button && button.length) {
                button.removeClass(); //Clear all classes
                button.addClass(data.button_class);
                button.html(data.button_text);
                button.data('type', data.button_attr);
            }
            $('#zamartz-plugin-api-version td:nth-of-type(2)').html(data.plugin_api_version);
            $('#zamartz-plugin-api-authorization td:nth-of-type(2)').html(data.plugin_api_authorization);
        },
        /**
         * What every successful license change does after the handler's own updates: secret fields, notes, the event.
         */
        finishChange: function (action, input_prefix, answer, panel) {
            zamartzLicense.emptySecretFields(panel);
            zamartzLicense.updateFieldNotes(answer.field_notes, panel);
            $(document).trigger('zamartz:license-changed', [{
                action: action,
                prefix: input_prefix,
                is_active: action === 'activated',
                status: answer.status,
                answer: answer
            }]);
        },
        /**
         * The region beside a Status & Debug link that shows its answer, created when the page has none.
         */
        getStatusRegion: function (link) {
            var holder = link.closest('.zamartz-rail-link');
            if (!holder.length) {
                holder = link;
            }
            var region = holder.siblings('.zamartz-status-debug-answer').first();
            if (!region.length) {
                region = $('<div class="zamartz-status-debug-answer" role="status" aria-live="polite" tabindex="-1"></div>');
                region.insertAfter(holder);
            }
            return region;
        }
    };

    var zamartzMain = {
        activateTipTip: function () {
            jQuery('.zamartz-wrapper .zamartz-help-tip').tipTip({
                'attribute': 'data-tip',
                'fadeIn': 50,
                'fadeOut': 50,
                'delay': 200
            });
        },
        clear_message: function (message) {
            message.removeClass('inline');
            message.removeClass('success');
            message.removeClass('updated');
            message.removeClass('error');
            message.html('');
        },
        init: function () {
            var zamartz_section_type = zamartzMain.getSectionType();
            var zamartz_select2_args = zamartzMain.getSelect2Args();
            zamartzMain.mainHandler(zamartz_section_type, zamartz_select2_args);
            zamartzMain.affixHandler();
        },
        getSectionType: function () {
            return $('.zamartz-wrapper').data('section_type');
        },
        getSelect2Args: function () {
            return {
                ajax: {
                    url: zamartz_localized_object.ajax_url,
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return {
                            term: params.term,
                            page: params.page || 1,
                            action: $(this).data('action'),
                            type: $(this).data('type'),
                            limit: $(this).data('limit') || 5,
                        };
                    },
                    processResults: function (data) {
                        var terms = [];
                        var pagination = [];
                        if (data) {
                            terms = data.query_data;
                            pagination = data.pagination
                        }
                        return {
                            results: terms,
                            pagination: pagination
                        };
                    },
                    cache: true
                },
                escapeMarkup: function (markup) { return markup; },
                allowClear: $(this).data('allow_clear') ? true : false,
                placeholder: $(this).data('placeholder'),
                minimumInputLength: 4
            }
        },
        getValidation: function (form) {
            var return_value = true;
            //Reset all form accordion errors
            $('.zamartz-form-section').each(function () {
                $(this).removeClass('zamartz-accordion-error');
            });
            //A disabled field is not posted and not saved, so it is not checked either
            form.find('input:not([type="checkbox"]), textarea, select').not(':disabled').each(function () {
                var element = $(this);
                var form_accordion = element.closest('.zamartz-form-section');
                var attr = element.attr('required');
                if (typeof attr !== typeof undefined && attr !== false && element.val() === '') {
                    if (element.parent().find(".zamartz-message.error").length === 0) {
                        $('<span class="zamartz-message error">Field is required and cannot be empty</span>').appendTo(element.parent());
                        form_accordion.addClass('zamartz-accordion-error');
                        return_value = false;
                    }
                } else {
                    element.parent().find(".zamartz-message.error").remove();
                }
            });
            return return_value;
        },
        reset_accordion_number: function () {
            var loop = 1;
            $('.zamartz-wrapper .zamartz-loop-number').each(function () {
                $(this).html(loop);
                loop++;
            });
        },
        mainHandler: function (zamartz_section_type, zamartz_select2_args) {
            var input_prefix = $('.zamartz-wrapper').data('input_prefix');

            //select2 comes from WooCommerce; without it the dropdowns stay plain selects
            if (typeof $.fn.select2 === 'function') {
                $(".zamartz-select2-search-dropdown").each(function () {
                    $(this).select2(zamartz_select2_args);
                });
            }

            $('.zamartz-wrapper #publishing-action input[name=save]').on('click', function (e) {
                e.preventDefault();
                var current_object = $(this);
                if (current_object.hasClass('disabled')) {
                    return;
                }

                var form_action = current_object.data('action');

                $('#publishing-action .spinner').addClass('is-active');
                current_object.addClass('disabled');
                current_object.val('Saving...');

                //Get form data
                var form = current_object.closest('form');

                //Add validation function here
                var return_value = zamartzMain.getValidation(form);
                if (return_value === false) {
                    current_object.val('Error!');
                    $('#publishing-action .spinner').removeClass('is-active');
                    setTimeout(function () {
                        current_object.removeClass('disabled');
                        current_object.val('Save changes');
                    }, 1500);
                    return false;
                }

                form.find('.zamartz-checkbox').each(function () {
                    if ($(this).is(':checked')) {
                        $(this).parent().find('input[type=hidden]').val('yes');
                    } else {
                        $(this).parent().find('input[type=hidden]').val('no');
                    }
                });
                var serialize_data = form.serialize();
                
                //Checkout Field Visibility's billing screen sends its empty selects differently; kept as it was
                var pageChk = form.find('input[name=_wp_http_referer]').val() || '';
                if( pageChk.indexOf("billing_field_visibility") >= 0 ){
                    form.find('select').not(':disabled').each(function () {
                        if ( $(this).val() == null ) {
                            var name = $(this).attr('name');
                            var encodedUrl = encodeURIComponent(name);
                            serialize_data = serialize_data + '&' + encodedUrl;
                        }
                    });
                }
                else {
                    form.find('select').not(':disabled').each(function () {
                        //A chosen option that cannot be picked (disabled) is left out of the post, so the stored value is kept
                        if ( $(this).find('option:selected:disabled').length > 0 ) {
                            return;
                        }
                        var select_value = $(this).val();
                        if ( select_value === null || select_value.length === 0 ) {
                            var name = $(this).attr('name');
                            var encodedUrl = encodeURIComponent(name);
                            serialize_data = serialize_data + '&' + encodedUrl;
                        }
                    });
                }

                var data = {
                    form_data: serialize_data,
                    is_network_admin: zamartz_localized_object.is_network_admin
                }
                if (typeof form_action != 'undefined') {
                    data['action'] = form_action;
                }
                if (typeof zamartz_section_type != 'undefined') {
                    data['section_type'] = zamartz_section_type;
                }

                /*
                 * Since 2.4.2 a failed request or an answer that cannot be read gives the button back at once
                 * and shows a plain message, instead of staying on "Saving..." with nothing said.
                 */
                var show_save_failure = function () {
                    $('#publishing-action .spinner').removeClass('is-active');
                    current_object.removeClass('disabled');
                    current_object.val('Save changes');
                    $('#zamartz-message').removeClass().addClass('error inline').html($('<p></p>').text(zamartzLicense.getRequestFailedMessage())).attr('tabindex', '-1').trigger('focus');
                };

                //Pass to ajax
                $.ajax({
                    url: zamartz_localized_object.ajax_url,
                    type: 'POST',
                    data: data,
                    success: function (json) {
                        var response = zamartzLicense.readReply(json);
                        if (response === null) {
                            show_save_failure();
                            return;
                        }
                        $('#zamartz-message').html(response.message).removeClass();
                        $('#zamartz-message').html(response.message).addClass(response.class);
                        current_object.val('Saved!');
                        $('#publishing-action .spinner').removeClass('is-active');
                        setTimeout(function () {
                            current_object.removeClass('disabled');
                            current_object.val('Save changes');
                        }, 1500);
                        setTimeout(function () {
                            $('#zamartz-message').html('').removeClass();
                        }, 3000);
                    },
                    error: show_save_failure
                })
            });

            $('.zamartz-wrapper').on('click', '.zamartz-panel-header', function () {
                var current_this = $(this);
                var current_toggle_indicator = current_this.find('.zamartz-toggle-indicator');
                var parent_section = current_this.closest('.zamartz-form-section');
                if (parent_section.data('linked_class')) {
                    //Linked accordion class logic

                    //Store linked class name
                    var linked_class_string = parent_section.data('linked_class');
                    var linked_class_obj = $('.zamartz-wrapper').find('.' + linked_class_string);

                    if (current_toggle_indicator.hasClass('closed')) {

                        linked_class_obj.each(function () {
                            $(this).find('.zamartz-form-table').slideUp();
                            $(this).find('.zamartz-toggle-indicator').addClass('closed').attr("aria-expanded", "false");
                        });
                        current_toggle_indicator.removeClass('closed').attr("aria-expanded", "true");
                        parent_section.find('.zamartz-form-table').slideToggle();
                    } else {
                        current_toggle_indicator.addClass('closed').attr("aria-expanded", "false");
                        parent_section.find('.zamartz-form-table').slideUp();
                    }
                } else {
                    //Simple accordion logic
                    if (current_toggle_indicator.hasClass('closed')) {
                        current_toggle_indicator.removeClass('closed').attr("aria-expanded", "true");
                        parent_section.find('.zamartz-form-table').slideToggle();
                    } else {
                        current_toggle_indicator.addClass('closed').attr("aria-expanded", "false");
                        parent_section.find('.zamartz-form-table').slideUp();
                    }
                }
            });

            $('.zamartz-wrapper').on('click', '.zamartz-dismiss-notice button.notice-dismiss', function () {
                $(this).closest('.zamartz-dismiss-notice').hide('slow', function ($) {
                    $(this).remove();
                });
            });

            /**
             * AJAX call run to update event tracking information on first run
             */
            $('.zamartz-event-tracker-button').on('click', function (e) {
                e.preventDefault();
                var btn_type = $(this).data('type');
                $.ajax({
                    url: zamartz_localized_object.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'wp_zamartz_admin_event_tracker_ajax',
                        btn_type: btn_type,
                        zamartz_nonce: zamartz_localized_object.event_tracker_nonce,
                        is_network_admin: zamartz_localized_object.is_network_admin
                    },
                    success: function (response) {
                        var responseData = jQuery.parseJSON(response);
                        if (responseData.success == true) {
                            $('.zamartz-admin-tracker-notice').hide('slow');
                        }
                    }
                });
            });

            /**
             * The notice's own close button hides it for this user only
             */
            $(document).on('click', '.zamartz-admin-tracker-notice .notice-dismiss', function () {
                $(this).closest('.zamartz-admin-tracker-notice').hide('slow');
                $.ajax({
                    url: zamartz_localized_object.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'wp_zamartz_admin_event_tracker_ajax',
                        btn_type: 'dismiss',
                        zamartz_nonce: zamartz_localized_object.event_tracker_nonce,
                        is_network_admin: zamartz_localized_object.is_network_admin
                    }
                });
            });

            $('.zamartz-wrapper').on('click', '.zamartz-dashicon-button.dashicons', function () {
                if ($(this).hasClass('dashicons-visibility')) {
                    $(this).siblings('input[type="password"]').attr('type', 'text');
                    $(this).addClass('dashicons-hidden').removeClass('dashicons-visibility');
                    $(this).attr("aria-expanded", "true");
                } else if ($(this).hasClass('dashicons-hidden')) {
                    $(this).siblings('input[type="text"]').attr('type', 'password');
                    $(this).addClass('dashicons-visibility').removeClass('dashicons-hidden');
                    $(this).attr("aria-expanded", "false");
                }
            });

            $('.zamartz-wrapper').on('keyup', 'input[type="number"]', function () {
                let this_value = $(this).val();
                if (isNaN(parseInt(this_value))) {
                    $(this).val('')
                }
            });
            $('.zamartz-wrapper').on('change', 'input[type="number"]', function () {
                var this_value = parseInt($(this).val());
                if ($(this).get(0).hasAttribute('min')) {
                    var min_value = parseInt($(this).attr('min'));
                    if (this_value < min_value) {
                        $(this).val(min_value);
                    }
                }
                if ($(this).get(0).hasAttribute('max')) {
                    var max_value = $(this).attr('max');
                    if (this_value > max_value) {
                        $(this).val(max_value);
                    }
                }
                // var this_value = $(this).val();
            });

            /**
             * "Clear the license details on this site" (a link in the license message).
             * A failed or unreadable reply shows a plain message instead of throwing (since 2.4.2).
             */
            $('.zamartz-wrapper').on('click', '.zamartz-clear-api-credentials', function (e) {
                e.preventDefault();
                var link = $(this);
                var parent = link.closest('.zamartz-enable-disable-api');
                if (parent.data('zamartzBusy')) {
                    return;
                }
                var panel = zamartzLicense.getPanel(parent);
                var button = parent.find('button');
                var dashicon = parent.find('span.dashicons');
                var message = parent.find('.zamartz-message');
                var settings_nonce = $('#zamartz_settings_nonce').val();

                message.removeClass().html('').addClass('zamartz-message'); //Clear message
                dashicon.show(); //Display spin icon
                parent.data('zamartzBusy', true);
                button.prop('disabled', true);
                zamartzLicense.send({
                    action: input_prefix + 'clear_api_credentials_ajax',
                    input_prefix: input_prefix,
                    settings_nonce: settings_nonce
                }, function (response) {
                    //Hide spinner
                    dashicon.hide();
                    parent.data('zamartzBusy', false);
                    button.prop('disabled', false);

                    if (response === null) {
                        message.addClass('error').text(zamartzLicense.getRequestFailedMessage());
                    } else if (response.status === false) {
                        message.addClass('error').html(zamartzLicense.getMessage(response));
                    } else {
                        //Display success message
                        message.addClass('success').html(zamartzLicense.getMessage(response));

                        $('input[name="' + input_prefix + 'api_license_key"]').val('').removeAttr('readonly');
                        $('input[name="' + input_prefix + 'api_password"]').val('').removeAttr('readonly');
                        $('input[name="' + input_prefix + 'api_product_id"]').val('').removeAttr('readonly');
                        $('input[name="' + input_prefix + 'api_purchase_emails"]').val('').removeAttr('readonly');

                        //Update button content and the sidebar plugin information
                        zamartzLicense.applyScreenData(button, response.data);
                        zamartzLicense.finishChange('cleared', input_prefix, response, panel);
                    }
                    message.focus();
                });
            });

            /**
             * The license button: Activate or Deactivate.
             * A failed or unreadable reply shows a plain message instead of throwing; the button is
             * disabled while the request runs (since 2.4.2).
             */
            $('.zamartz-wrapper .zamartz-enable-disable-api').on('click', 'button', function (e) {
                var button = $(this);
                if (button.data('zamartzBusy')) {
                    return;
                }
                var type = button.data('type');
                var panel = zamartzLicense.getPanel(button);
                var license_key = $('input[name="' + input_prefix + 'api_license_key"]').val();
                var api_password = $('input[name="' + input_prefix + 'api_password"]').val();
                var product_id = $('input[name="' + input_prefix + 'api_product_id"]').val();
                var purchase_email = $('input[name="' + input_prefix + 'api_purchase_emails"]').val();
                var settings_nonce = $('#zamartz_settings_nonce').val();
                var dashicon = button.parent().find('span.dashicons');
                var message = button.parent().find('.zamartz-message');
                //Clear message
                zamartzMain.clear_message(message);
                dashicon.show();
                button.data('zamartzBusy', true).prop('disabled', true);

                zamartzLicense.send({
                    action: input_prefix + 'activate_ajax',
                    license_key: license_key,
                    product_id: product_id,
                    purchase_email: purchase_email,
                    api_password: api_password,
                    settings_nonce: settings_nonce,
                    type: type,
                }, function (response) {
                    //Hide spinner, give the button back
                    dashicon.hide();
                    button.data('zamartzBusy', false).prop('disabled', false);

                    if (response === null) {
                        message.addClass('error').text(zamartzLicense.getRequestFailedMessage());
                    } else if (response.status === false) {
                        message.addClass('error').html(zamartzLicense.getMessage(response));
                    } else {
                        //Display success message
                        message.addClass('success').html(zamartzLicense.getMessage(response));
                        var data = response.data && typeof response.data === 'object' ? response.data : null;

                        //Update button content and the sidebar plugin information
                        zamartzLicense.applyScreenData(button, data);

                        if (data && data.button_attr == 'activation') {
                            $('input[name="' + input_prefix + 'api_license_key"]').val('').removeAttr('readonly');
                            $('input[name="' + input_prefix + 'api_password"]').val('').removeAttr('readonly');
                            $('input[name="' + input_prefix + 'api_product_id"]').val('').removeAttr('readonly');
                            $('input[name="' + input_prefix + 'api_purchase_emails"]').val('').removeAttr('readonly');
                        } else if (data) {
                            $('input[name="' + input_prefix + 'api_license_key"]').attr('readonly', true);
                            $('input[name="' + input_prefix + 'api_password"]').attr('readonly', true);
                            $('input[name="' + input_prefix + 'api_product_id"]').attr('readonly', true);
                            $('input[name="' + input_prefix + 'api_purchase_emails"]').attr('readonly', true);
                        }
                        zamartzLicense.finishChange(type === 'deactivation' ? 'deactivated' : 'activated', input_prefix, response, panel);
                    }
                    message.focus();
                });
            });

            /**
             * Enter in a field of the license panel presses the panel's button when it activates,
             * and never submits an outer form (since 2.4.2). Other panels are left alone.
             */
            $('.zamartz-wrapper').on('keydown', 'input', function (e) {
                if (e.key !== 'Enter' && e.which !== 13 && e.keyCode !== 13) {
                    return;
                }
                var input = $(this);
                var input_type = String(input.attr('type') || 'text').toLowerCase();
                if (['checkbox', 'radio', 'button', 'submit', 'reset', 'file', 'hidden'].indexOf(input_type) !== -1) {
                    return;
                }
                var license_button = zamartzLicense.getPanel(input).find('.zamartz-enable-disable-api button').first();
                if (!license_button.length) {
                    return;
                }
                e.preventDefault();
                //Only Activate, never Deactivate, and not while the license fields are read-only (an active license)
                if (license_button.data('type') === 'activation' && !license_button.prop('disabled') && input.attr('readonly') === undefined) {
                    license_button.trigger('click');
                }
            });

            $('.zamartz-wrapper .zamartz-import-settings').on('click', 'button', function (e) {
                var button = $(this);
                var settings_nonce = $('#zamartz_settings_nonce').val();
                var dashicon = button.parent().find('span.dashicons');
                var message = button.parent().find('.zamartz-message');
                //Clear message
                zamartzMain.clear_message(message);

                dashicon.show();
                zamartzLicense.send({
                    action: input_prefix + 'import_settings_ajax',
                    settings_nonce: settings_nonce,
                }, function (response) {
                    //Hide spinner
                    dashicon.hide();
                    if (response === null) {
                        message.addClass('error').text(zamartzLicense.getRequestFailedMessage());
                    } else if (response.status === false) {
                        message.addClass('error').html(zamartzLicense.getMessage(response));
                    } else {
                        //Display success message
                        message.addClass('success').html(zamartzLicense.getMessage(response));
                    }
                    message.focus();
                });
            });

            $('.zamartz-wrapper').on('click', '.zamartz-delete-accordion', function (e) {
                e.stopImmediatePropagation();
                if ($('.zamartz-wrapper .zamartz-delete-accordion').length == 1) {
                    $('#zamartz-message').html('').removeClass();
                    //Translated since 2.4.2 (zamartz_localized_object.last_rule_set_message); the English words stay as the fallback
                    $('#zamartz-message').addClass('error inline').html($('<p></p>').text(zamartz_localized_object.last_rule_set_message || 'Error: One rule set must be active. If there are no rulesets deactivate section or set a rule that would not happen in normal use.'));
                    setTimeout(function () {
                        $('#zamartz-message').html('').removeClass();
                    }, 7000);
                    return;
                }
                $(this).closest('.zamartz-accordion-delete').hide('slow', function () {
                    $(this).remove();
                    zamartzMain.reset_accordion_number();
                });

            });

            /**
             * Status & Debug: the answer is drawn in the region beside the link, which gets focus (since 2.4.2).
             * #zamartz-message at the top of the page is no longer written for it: no released plugin reads it there.
             */
            $('#zamartz-status-debug').on('click', function (e) {
                e.preventDefault();
                var link = $(this);
                if (link.data('zamartzBusy')) {
                    return;
                }
                var answer_region = zamartzLicense.getStatusRegion(link);
                answer_region.attr('class', 'zamartz-status-debug-answer').html('');

                var dashicon = link.parent().find('.dashicons');
                dashicon.show();
                link.data('zamartzBusy', true).attr('aria-busy', 'true');
                zamartzLicense.send({
                    action: input_prefix + 'get_api_status_ajax',
                    settings_nonce: $('#zamartz_settings_nonce').val(),
                    is_network_admin: zamartz_localized_object.is_network_admin
                }, function (response) {
                    //Hide dashicon spinner
                    dashicon.hide();
                    link.data('zamartzBusy', false).removeAttr('aria-busy');

                    if (response === null) {
                        answer_region.addClass('error').text(zamartzLicense.getRequestFailedMessage());
                    } else if (response.status === false) {
                        answer_region.html(zamartzLicense.getMessage(response)).addClass(typeof response.class === 'string' ? response.class : 'error');
                    } else {
                        answer_region.html(zamartzLicense.getMessage(response));
                    }
                    answer_region.trigger('focus');
                });
            });


            $('.zamartz-wrapper').on('click', '#zamartz-api-key-refresh', function () {

                var refresh_spinner = $(this);
                var settings_nonce = $('#zamartz_settings_nonce').val();
                var message = $('#zamartz-message');
                var plugin_prefix = $(this).data('plugin_prefix');

                refresh_spinner.addClass('spin');
                //Run ajax call to retrieve API data
                zamartzLicense.send({
                    action: plugin_prefix + 'get_network_api_status_ajax',
                    settings_nonce: settings_nonce,
                }, function (response) {
                    refresh_spinner.removeClass('spin');
                    if (response === null) {
                        message.addClass('error inline').text(zamartzLicense.getRequestFailedMessage());
                        return;
                    }
                    var response_class = typeof response.class === 'string' ? response.class : '';
                    message.html(zamartzLicense.getMessage(response)).addClass(response_class);
                    setTimeout(function () {
                        message.html('').removeClass(response_class);
                    }, 5000);
                    if (response.status !== false && response.data && typeof response.data === 'object') {
                        $('#zamartz-api-key-used td:nth-of-type(2)').html(response.data.total_activations);
                        $('#zamartz-api-key-available td:nth-of-type(2)').html(response.data.activations_remaining);
                        $('#zamartz-api-key-count-update td:nth-of-type(2) .zamartz-text-red').html(response.data.count_updated);
                    }
                });
            });

            $('tr').on('click', '.deactivate a', function (e) {
                var data_plugin = $(this).closest('tr').data('plugin');
                if ($('.zamartz-modal[data-plugin="' + data_plugin + '"]').length) {
                    e.preventDefault();
                    $('.zamartz-modal[data-plugin="' + data_plugin + '"]').show();
                }
            });
            $('.zamartz-modal-close').on('click', function () {
                $(this).closest('.zamartz-modal').hide();
            });
            $('input[name="zamartz-deactivation-option"]').on('click', function () {
                $(this).closest('.zamartz-modal-body').find('.zamartz-modal-input').each(function () {
                    $(this).find('input').hide();
                });
                $(this).parent().find('.zamartz-modal-input input').show();
            });
            $('.zamartz-submit-deactivate').on('click', function (e) {
                var modal = $(this).closest('.zamartz-modal');
                var action = $(this).data('action');
                var option_selector = modal.find('.zamartz-checkbox:checked');
                var option_selected = option_selector.val();
                var option_value = option_selector.parent().find('.zamartz-modal-input input').val();
                var dashicon = $(this).find('.dashicons');
                //Show spinner
                dashicon.show();
                $.ajax({
                    url: zamartz_localized_object.ajax_url,
                    type: 'POST',
                    data: {
                        action: action,
                        option_selected: option_selected,
                        option_value: option_value,
                        is_network_admin: zamartz_localized_object.is_network_admin,
                        zamartz_nonce: zamartz_localized_object.deactivate_nonce
                    }
                }).always(function (json) {

                    //Hide spinner
                    dashicon.hide();
                    //Get AJAX response
                    location.reload();

                });
            });

            $('.zamartz-review-now').on('click', function (e) {
                e.preventDefault();
                var current_screen = $(this).data('current_screen');
                var current_status = $(this).data('current_status');
                $.ajax({
                    url: zamartz_localized_object.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'zamartz_review_now_ajax',
                        current_screen: current_screen,
                        current_status: current_status,
                        zamartz_nonce: zamartz_localized_object.review_nonce,
                        is_network_admin: zamartz_localized_object.is_network_admin
                    }
                }).always(function (json) {
                    //Get AJAX response
                    var response = jQuery.parseJSON(json);
                    if (response.status === true) {
                        window.location.href = "https://profiles.wordpress.org/zamartz/#content-plugins";
                    }
                });
            });

            /** Close a dashboard box (the review request, the paid add-ons notice) **/
            $('.zamartz-wrapper').on('click', '.zamartz-dismiss-box', function (e) {
                e.preventDefault();
                var close_button = $(this);
                var notice_box = close_button.closest('.zamartz-notice-box');
                var message_area = $('#zamartz-message').first();
                close_button.prop('disabled', true);
                $.ajax({
                    url: zamartz_localized_object.ajax_url,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'zamartz_dismiss_dashboard_box_ajax',
                        box_key: close_button.data('box_key'),
                        zamartz_nonce: zamartz_localized_object.dismiss_box_nonce,
                        is_network_admin: zamartz_localized_object.is_network_admin
                    }
                }).done(function (response) {
                    if (response && response.success === true) {
                        notice_box.remove();
                        //Keyboard focus would be lost with the box: move it to the status line, which announces the result
                        message_area.text(zamartz_localized_object.box_closed_message).attr('tabindex', '-1').trigger('focus');
                        return;
                    }
                    close_button.prop('disabled', false);
                    message_area.text(zamartz_localized_object.box_close_failed_message);
                }).fail(function () {
                    close_button.prop('disabled', false);
                    message_area.text(zamartz_localized_object.box_close_failed_message);
                });
            });

            /** Update Tristate button **/
            $('.zamartz-wrapper').on('click', '.zamartz-tristate-button input', function () {
                var current_input = $(this).val();
                var zamartz_tristate_button = $(this).parent();
                if (current_input == 'yes') {
                    zamartz_tristate_button.addClass('zamartz-tristate-active');
                    zamartz_tristate_button.find('.on-switch-label').addClass('active');
                    zamartz_tristate_button.find('.off-switch-label').removeClass('active');
                } else if (current_input == 'no') {
                    zamartz_tristate_button.addClass('zamartz-tristate-active');
                    zamartz_tristate_button.find('.on-switch-label').removeClass('active');
                    zamartz_tristate_button.find('.off-switch-label').addClass('active');
                } else {
                    zamartz_tristate_button.removeClass('zamartz-tristate-active');
                    zamartz_tristate_button.find('.on-switch-label').removeClass('active');
                    zamartz_tristate_button.find('.off-switch-label').removeClass('active');
                }
            });

            $(window).on('load resize', function () {
                var win = $(this); //this = window

                if (win.width() < 1200) {
                    $('.zamartz-wrapper').find('.select2-container').each(function () {
                        $(this).attr('style', 'min-width: 60% !important');
                    });
                } else if (win.width() >= 1200 && win.width() < 1375) {
                    $('.zamartz-wrapper').find('.select2-container').each(function () {
                        $(this).attr('style', 'min-width: 300px !important');
                    });
                } else {
                    $('.zamartz-wrapper').find('.select2-container').each(function () {
                        $(this).removeAttr('style');
                    });
                }
            });
        },
        /**
         * The right rail stays in view with CSS (position: sticky) since 2.4.0,
         * so there is no scroll handler. Kept, doing nothing, because older
         * plugin scripts call zamartzMain.init(), which calls it.
         */
        affixHandler: function () {
        }
    };
    zamartzMain.init();
    zamartzMain.activateTipTip();
    //For add-on scripts (since 2.4.2): the license helpers
    zamartzMain.license = zamartzLicense;
    window.zamartzMain = zamartzMain;
})(jQuery);