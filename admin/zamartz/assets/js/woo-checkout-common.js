/**
 * Zamartz common JS logic
 *
 */
(function ($) {
	'use strict';
	var zamartzMain = {
		activateTipTip: function () {
			jQuery('.wwcvf .woo-checkout-help-tip').tipTip({
				'attribute': 'data-tip',
				'fadeIn': 50,
				'fadeOut': 50,
				'delay': 200
			});
		},
		init: function () {
			var woo_checkout_section_type = zamartzMain.getSectionType();
			var woo_checkout_select2_args = zamartzMain.getSelect2Args();
			zamartzMain.mainHandler(woo_checkout_section_type, woo_checkout_select2_args);
			zamartzMain.affixHandler();
		},
		getSectionType: function () {
			return $('.wwcvf').data('section_type');
		},
		getSelect2Args: function () {
			return {
				ajax: {
					url: woo_checkout_localized_object.ajax_url,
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
			$('.woo-checkout-form-section').each(function () {
				$(this).removeClass('zamartz-accordion-error');
			});
			form.find('input:not([type="checkbox"]), textarea, select').each(function () {
				var element = $(this);
				var form_accordion = element.closest('.woo-checkout-form-section');
				var attr = element.attr('required');
				if (typeof attr !== typeof undefined && attr !== false && element.val() === '') {
					if (element.parent().find(".woo-checkout-message.error").length === 0) {
						$('<span class="woo-checkout-message error">Field is required and cannot be empty</span>').appendTo(element.parent());
						form_accordion.addClass('zamartz-accordion-error');
						return_value = false;
					}
				} else {
					element.parent().find(".woo-checkout-message.error").remove();
				}
			});
			return return_value;
		},
		mainHandler: function (woo_checkout_section_type, woo_checkout_select2_args) {
			$(".woo-checkout-select2-search-dropdown").each(function () {
				$(this).select2(woo_checkout_select2_args);
			});

			$('.wwcvf #publishing-action input[name=save]').on('click', function (e) {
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
				var form = current_object.closest('form');;

				//Add validation function here
				var return_value = zamartzMain.getValidation(form);
				if (return_value === false) {
					current_object.val('Error!');
					$('#publishing-action .spinner').removeClass('is-active');
					setTimeout(function () {
						current_object.removeClass('disabled');
						current_object.val('Save Changes');
					}, 1500);
					return false;
				}

				form.find('.woo-checkout-checkbox').each(function () {
					if ($(this).is(':checked')) {
						$(this).parent().find('input[type=hidden]').val('yes');
					} else {
						$(this).parent().find('input[type=hidden]').val('no');
					}
				});
				var serialize_data = form.serialize();
				form.find('select').each(function () {
					if ($(this).val() == null) {
						var name = $(this).attr('name')
						var encodedUrl = encodeURIComponent(name);
						serialize_data = serialize_data + '&' + encodedUrl;
					}
				});

				var data = {
					form_data: serialize_data
				}
				if (typeof form_action != 'undefined') {
					data['action'] = form_action;
				}
				if (typeof woo_checkout_section_type != 'undefined') {
					data['section_type'] = woo_checkout_section_type;
				}

				//Pass to ajax
				$.ajax({
					url: woo_checkout_localized_object.ajax_url,
					type: 'POST',
					data: data,
					success: function (json) {
						var response = jQuery.parseJSON(json);
						$('#wwcvf-message').html(response.message).removeClass();
						$('#wwcvf-message').html(response.message).addClass(response.class);
						current_object.val('Saved!');
						$('#publishing-action .spinner').removeClass('is-active');
						setTimeout(function () {
							current_object.removeClass('disabled');
							current_object.val('Save Changes');
						}, 1500);
						setTimeout(function () {
							$('#wwcvf-message').html('').removeClass();
						}, 3000);
					}
				})
			});

			$('.wwcvf').on('click', '.woo-checkout-panel-header', function () {
				var current_this = $(this);
				var current_toggle_indicator = current_this.find('.woo-checkout-toggle-indicator');
				var parent_section = current_this.closest('.woo-checkout-form-section');
				if (parent_section.data('linked_class')) {
					//Linked accordion class logic

					//Store linked class name
					var linked_class_string = parent_section.data('linked_class');
					var linked_class_obj = $('.wwcvf').find('.' + linked_class_string);

					if (current_toggle_indicator.hasClass('closed')) {

						linked_class_obj.each(function () {
							$(this).find('.woo-checkout-form-table').slideUp();
							$(this).find('.woo-checkout-toggle-indicator').addClass('closed').attr("aria-expanded", "false");
						});
						current_toggle_indicator.removeClass('closed').attr("aria-expanded", "true");
						parent_section.find('.woo-checkout-form-table').slideToggle();
					} else {
						current_toggle_indicator.addClass('closed').attr("aria-expanded", "false");
						parent_section.find('.woo-checkout-form-table').slideUp();
					}
				} else {
					//Simple accordion logic
					if (current_toggle_indicator.hasClass('closed')) {
						current_toggle_indicator.removeClass('closed').attr("aria-expanded", "true");
						parent_section.find('.woo-checkout-form-table').slideToggle();
					} else {
						current_toggle_indicator.addClass('closed').attr("aria-expanded", "false");
						parent_section.find('.woo-checkout-form-table').slideUp();
					}
				}
			});

			$('.wwcvf').on('click', '.woo-checkout-dismiss-notice button.notice-dismiss', function () {
				$(this).closest('.woo-checkout-dismiss-notice').hide('slow', function ($) {
					$(this).remove();
				});
			});

			$('.wwcvf').on('click', '.woo-checkout-dashicon-button.dashicons', function () {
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

			$('.wwcvf').on('change', 'input[type="number"]', function () {
				if ($(this).get(0).hasAttribute('min')) {
					var value = $(this).attr('min');
					if ($(this).val() < value) {
						$(this).val(value);
					}
				} else if ($(this).get(0).hasAttribute('max')) {
					var value = $(this).attr('max');
					if ($(this).val() > value) {
						$(this).val(value);
					}
				}
			});

			$('.wwcvf').on('click', '.zamartz-clear-api-credentials', function () {
				var link = $(this);
				var parent = link.closest('.woo-checkout-enable-disable-api');
				var button = parent.find('button');
				var dashicon = parent.find('span.dashicons');
				var message = parent.find('.woo-checkout-message');
				var settings_nonce = $('#woo_checkout_settings_nonce').val();

				
				message.removeClass().html('').addClass('woo-checkout-message');	//Clear message
				dashicon.show();	//Display spin icon
				$.ajax({
					url: woo_checkout_localized_object.ajax_url,
					type: 'POST',
					data: {
						action: 'zamartz_clear_api_credentials_ajax',
						settings_nonce: settings_nonce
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

						$('input[name="woo_checkout_api_license_key"]').val('').removeAttr('readonly');
						$('input[name="woo_checkout_api_password"]').val('').removeAttr('readonly');
						$('input[name="woo_checkout_api_product_id"]').val('').removeAttr('readonly');
						$('input[name="woo_checkout_api_purchase_emails"]').val('').removeAttr('readonly');

						//Update button content
						button.removeClass(); //Clear all classes
						button.addClass(response.data.button_class);
						button.html(response.data.button_text);
						button.data('type', response.data.button_attr);

						//Update sidebar plugin information
						$('#woo-checkout-plugin-api-version td:nth-of-type(2)').html(response.data.plugin_api_version);
						$('#woo-checkout-plugin-api-authorization td:nth-of-type(2)').html(response.data.plugin_api_authorization);
					}
					message.focus();
				});
			});

			$(window).on('load resize', function () {
				var win = $(this); //this = window
				if (win.width() <= 500) {
					$('.wwcvf').find('.select2-container').each(function () {
						$(this).attr('style', 'min-width: 150px !important');
					});
				} else {
					$('.wwcvf').find('.select2-container').each(function () {
						$(this).removeAttr('style');
					});
				}
			});
		},
		affixHandler: function () {
			$(document).ready(function () {

				var toggleAffix = function (affixElement, scrollElement, wrapper, custom_height_add) {

					var height = affixElement.outerHeight(),
						top = wrapper.offset().top - custom_height_add;

					if (scrollElement.scrollTop() >= top) {
						wrapper.height(height);
						affixElement.addClass("affix");
					}
					else {
						affixElement.removeClass("affix");
						wrapper.height('auto');
					}

				};


				$('[data-toggle="affix"]').each(function () {
					var ele = $(this),
						wrapper = $('<div></div>'),
						custom_height_add = 0;
					if (ele.data('custom-affix-height')) {
						custom_height_add = ele.data('custom-affix-height')
					}

					ele.before(wrapper);
					$(window).on('scroll resize', function () {
						toggleAffix(ele, $(this), wrapper, custom_height_add);
					});

					// init
					toggleAffix(ele, $(window), wrapper, custom_height_add);
				});

			});
		}
	};
	zamartzMain.init();
	zamartzMain.activateTipTip();
	window.zamartzMain = zamartzMain;
})(jQuery);
