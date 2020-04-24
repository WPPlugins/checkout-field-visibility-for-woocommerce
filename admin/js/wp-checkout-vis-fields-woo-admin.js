/**
 * Plugin specific JQuery functionality
 *
 */

(function ($) {
	'use strict';
	var visCheckout = {
		reset_accordion_number: function () {
			var loop = 1;
			$('.wwcvf .woo-checkout-loop-number').each(function () {
				$(this).html(loop);
				loop++;
			});
		},
		paid_error: function (element) {
			if (element.parent().find(".woo-checkout-message.error").length === 0) {
				$('<span class="woo-checkout-message error">Error: Use with Paid Version Only</span>').appendTo(element.parent());
			}
		},
		clear_message: function (message) {
			message.removeClass('inline');
			message.removeClass('success');
			message.removeClass('updated');
			message.removeClass('error');
			message.html('');
		},
		coreHandler: function (zamartzMain) {
			$(document).ready(function () {

				//Initialize variables
				var woo_checkout_section_type = zamartzMain.getSectionType();
				var woo_checkout_select2_args = zamartzMain.getSelect2Args();

				//Reset duplicate ruleset priority
				$('.wwcvf #publishing-action input[name=save]').on('click', function (e) {
					var unique_ruleset_array = [];
					$($('input.woo-checkout-rule-set-priority').get().reverse()).each(function () {
						var input_value = $(this).val();
						if (jQuery.inArray(input_value, unique_ruleset_array) === -1) {
							unique_ruleset_array.push(input_value);
						} else {
							$(this).val('')
						}
					});
					$('.ruleset-message').each(function (e) {
						$(this).remove();
					});
				});

				$('.wwcvf').on('click', '.woo-checkout-add-rule-set', function (e) {
					e.preventDefault();
					var dashicon = $(this).parent().find('span.dashicons');
					var key = $('.woo-checkout-form-rule-section .woo-checkout-form-section').last().data('current_key');

					var message = $('.woo-checkout-add-rule-set-wrapper .woo-checkout-message');
					visCheckout.clear_message(message);
					dashicon.show();
					$.ajax({
						url: woo_checkout_localized_object.ajax_url,
						type: 'POST',
						data: {
							action: 'woo_checkout_get_form_section_ajax',
							section_type: woo_checkout_section_type,
							key: key
						},
						success: function (json) {
							var response = jQuery.parseJSON(json);
							if (response.status === true) {
								$(response.message).insertAfter($('.woo-checkout-form-rule-section').last());
								visCheckout.reset_accordion_number();
								$('.wwcvf').trigger('wc-enhanced-select-init');
								zamartzMain.activateTipTip();
								$('.wwcvf').find('.woo-checkout-accordion-delete .woo-checkout-panel-header .woo-checkout-toggle-indicator').last().click().focus();
							} else if (response.status === false) {
								message.addClass('error').html(response.message);
								message.focus();
							}
							dashicon.hide();
						}
					});
				});

				$('.wwcvf').on("select2:select", '.woo-checkout-form-conditions', function (e) {
					if ($(this).closest('.wwcvf').hasClass('plugin-free-version')) {
						visCheckout.paid_error($(this));
					}
					var selected_condition = $(this).val();
					var parent_this = $(this);
					var key = $('.woo-checkout-form-rule-section .woo-checkout-form-section').last().data('current_key')
					$.ajax({
						url: woo_checkout_localized_object.ajax_url,
						type: 'POST',
						data: {
							action: 'get_form_operator_dropdown_ajax',
							selected_condition: selected_condition,
							section_type: woo_checkout_section_type,
							key: key
						},
						success: function (json) {
							var response = jQuery.parseJSON(json);
							parent_this.closest('.form-table').find('.woo-checkout-form-operator').html(response.form_operator_dropdown);
							var condition_subfield = parent_this.closest('.form-table').find('.woo-checkout-condition-subfield');
							condition_subfield.html(response.form_condition_subfield);
							condition_subfield.find('.woo-checkout-select2-search-dropdown').select2(woo_checkout_select2_args);
							$('.wwcvf').trigger('wc-enhanced-select-init');
							zamartzMain.activateTipTip();
						}
					});
				});


				$('.wwcvf').on('click', '.woo-checkout-delete-accordion', function (e) {
					e.stopImmediatePropagation();
					if ($('.wwcvf .woo-checkout-delete-accordion').length == 1) {
						$('#wwcvf-message').html('').removeClass();
						$('#wwcvf-message').addClass('error inline').html('<p>Error: One rule set must be active. If there are no rulesets deactivate section or set a rule that would not happen in normal use.</p>');
						setTimeout(function () {
							$('#wwcvf-message').html('').removeClass();
						}, 7000);
						return;
					}
					$(this).closest('.woo-checkout-form-section').hide('slow', function () {
						$(this).remove();
						visCheckout.reset_accordion_number();
					});

				});

				$('.wwcvf').on('change', '.woo-checkout-rule-set-priority', function (e) {
					var main_this = $(this);
					main_this.parent().find('.ruleset-message').remove();
					var current_value = main_this.val();
					$('input.woo-checkout-rule-set-priority').each(function () {
						if ($(this).val() != '' && !$(this).is(main_this) && $(this).val() === current_value) {
							main_this.after('<span class="ruleset-message woo-checkout-message error">No two rules can have same value. All preceding rulesets will be cleared.</span>');
							return false;
						}
					});
				});

				$('.wwcvf .woo-checkout-enable-disable-api').on('click', 'button', function (e) {
					var button = $(this);
					var type = button.data('type');
					var license_key = $('input[name="woo_checkout_api_license_key"]').val();
					var api_password = $('input[name="woo_checkout_api_password"]').val();
					var product_id = $('input[name="woo_checkout_api_product_id"]').val();
					var purchase_email = $('input[name="woo_checkout_api_purchase_emails"]').val();
					var settings_nonce = $('#woo_checkout_settings_nonce').val();
					var dashicon = button.parent().find('span.dashicons');
					var message = button.parent().find('.woo-checkout-message');
					//Clear message
					visCheckout.clear_message(message);

					dashicon.show();
					$.ajax({
						url: woo_checkout_localized_object.ajax_url,
						type: 'POST',
						data: {
							action: 'woo_checkout_activate_ajax',
							license_key: license_key,
							product_id: product_id,
							purchase_email: purchase_email,
							api_password: api_password,
							settings_nonce: settings_nonce,
							type: type,
						}
					}).always(function (json) {
						//Hide spinner
						dashicon.hide();

						//Get AJAX response
						var response = jQuery.parseJSON(json);
						if (response.status === false) {
							message.addClass('error').html(response.message);
						} else {
							//Display success message
							message.addClass('success').html(response.message);

							//Update button content
							button.removeClass(); //Clear all classes
							button.addClass(response.data.button_class);
							button.html(response.data.button_text);
							button.data('type', response.data.button_attr);

							if (response.data.button_attr == 'activation') {
								$('input[name="woo_checkout_api_license_key"]').val('').removeAttr('readonly');
								$('input[name="woo_checkout_api_password"]').val('').removeAttr('readonly');
								$('input[name="woo_checkout_api_product_id"]').val('').removeAttr('readonly');
								$('input[name="woo_checkout_api_purchase_emails"]').val('').removeAttr('readonly');
							} else {
								$('input[name="woo_checkout_api_license_key"]').attr('readonly', true);
								$('input[name="woo_checkout_api_password"]').attr('readonly', true);
								$('input[name="woo_checkout_api_product_id"]').attr('readonly', true);
								$('input[name="woo_checkout_api_purchase_emails"]').attr('readonly', true);
							}

							//Update sidebar plugin information
							$('#woo-checkout-plugin-api-version td:nth-of-type(2)').html(response.data.plugin_api_version);
							$('#woo-checkout-plugin-api-authorization td:nth-of-type(2)').html(response.data.plugin_api_authorization);
						}
						message.focus();
					});
				});

				$('.wwcvf .woo-checkout-import-settings').on('click', 'button', function (e) {
					var button = $(this);
					var settings_nonce = $('#woo_checkout_settings_nonce').val();
					var dashicon = button.parent().find('span.dashicons');
					var message = button.parent().find('.woo-checkout-message');
					//Clear message
					visCheckout.clear_message(message);

					dashicon.show();
					$.ajax({
						url: woo_checkout_localized_object.ajax_url,
						type: 'POST',
						data: {
							action: 'woo_checkout_import_settings_ajax',
							settings_nonce: settings_nonce,
						}
					}).always(function (json) {
						//Hide spinner
						dashicon.hide();

						//Get AJAX response
						var response = jQuery.parseJSON(json);
						if (response.status === false) {
							message.addClass('error').html(response.message);
						} else {
							//Display success message
							message.addClass('success').html(response.message);
						}
						message.focus();
					});
				});

				$('#woo-checkout-status-debug').on('click', function () {
					var message = $('#wwcvf-message');
					visCheckout.clear_message(message);

					var dashicon = $(this).parent().find('.dashicons');
					dashicon.show();
					$.ajax({
						url: woo_checkout_localized_object.ajax_url,
						type: 'POST',
						data: {
							action: 'woo_checkout_get_api_status_ajax',
						}
					}).always(function (json) {
						//Hide dashicon spinnger
						dashicon.hide();

						//Get AJAX response
						var response = jQuery.parseJSON(json);

						if (response.status === false) {
							message.html(response.message).addClass(response.class);
						} else {
							//Display success message
							message.html(response.message);
						}
					});
				});

				if ($('.wwcvf').hasClass('plugin-free-version')) {
					$('.wwcvf .woo-checkout-condition-subfield').on('change', 'input', function () {
						var element = $(this).closest('table').find('.woo-checkout-form-conditions');
						visCheckout.paid_error(element);
					});
					$('.wwcvf').on('change', '.woo-checkout-rule-set-priority', function () {
						visCheckout.paid_error($(this));
					});
					$('.wwcvf').on('change', '.switch', function () {
						visCheckout.paid_error($(this));
					});
				}

				$('.wwcvf').on('click', '#woo-checkout-api-key-refresh', function () {

					var refresh_spinner = $(this);
					var settings_nonce = $('#woo_checkout_settings_nonce').val();
					var message = $('#wwcvf-message');

					refresh_spinner.addClass('spin');
					//Run ajax call to retrieve API data
					$.ajax({
						url: woo_checkout_localized_object.ajax_url,
						type: 'POST',
						data: {
							action: 'woo_checkout_get_network_api_status_ajax',
							settings_nonce: settings_nonce,
						}
					}).always(function (json) {
						refresh_spinner.removeClass('spin');
						//Get AJAX response
						var response = jQuery.parseJSON(json);
						message.html(response.message).addClass(response.class);
						setTimeout(function () {
							message.html('').removeClass(response.class);
						}, 5000);
						if (response.status !== false) {
							$('#woo-checkout-api-key-used td:nth-of-type(2)').html(response.data.total_activations);
							$('#woo-checkout-api-key-available td:nth-of-type(2)').html(response.data.activations_remaining);
							$('#woo-checkout-api-key-count-update td:nth-of-type(2) .woo-checkout-text-red').html(response.data.count_updated);
						}
					});
				});

				if ($('.wwcvf .woo-checkout-accordion-sidebar').hasClass('woo-checkout-get-api-data')) {
					$('#woo-checkout-api-key-refresh').click();
					$('.wwcvf .woo-checkout-accordion-sidebar').removeClass('woo-checkout-get-api-data');
				}

			});
		}
	};
	visCheckout.coreHandler(window.zamartzMain);
})(jQuery);