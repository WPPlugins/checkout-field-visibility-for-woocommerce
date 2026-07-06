(function ($) {
	'use strict';

	var config = window.zamartzCheckoutVisibility || null;
	if (!config || !config.actions) {
		return;
	}

	var actions = config.actions;
	var notices = config.notices || [];
	var i18n = config.i18n || {};
	var noticeContext = 'wc/checkout';
	var rulesetNoticesDispatched = false;
	var validationIds = {
		loggedIn: 'zamartz/logged-in-required',
		createAccount: 'zamartz/create-account-required',
	};

	function getDataStores() {
		if (!window.wp || !window.wp.data) {
			return null;
		}

		return {
			select: window.wp.data.select,
			dispatch: window.wp.data.dispatch,
		};
	}

	function getValidationStoreName() {
		if (window.wc && window.wc.wcBlocksData && window.wc.wcBlocksData.validationStore) {
			return window.wc.wcBlocksData.validationStore;
		}

		return 'wc/store/validation';
	}

	function getCheckoutStoreName() {
		if (window.wc && window.wc.wcBlocksData && window.wc.wcBlocksData.checkoutStore) {
			return window.wc.wcBlocksData.checkoutStore;
		}

		return 'wc/store/checkout';
	}

	function clearValidationError(errorId) {
		var stores = getDataStores();
		if (!stores) {
			return;
		}

		var validationStore = getValidationStoreName();
		if (stores.dispatch(validationStore) && stores.dispatch(validationStore).clearValidationError) {
			stores.dispatch(validationStore).clearValidationError(errorId);
		}
	}

	function setHiddenValidationError(errorId, message) {
		var stores = getDataStores();
		if (!stores) {
			return;
		}

		var validationStore = getValidationStoreName();
		if (!stores.dispatch(validationStore) || !stores.dispatch(validationStore).setValidationErrors) {
			return;
		}

		var errors = {};
		errors[errorId] = {
			message: message,
			hidden: true,
		};
		stores.dispatch(validationStore).setValidationErrors(errors);
	}

	function clearTermsValidationErrors() {
		var stores = getDataStores();
		if (!stores) {
			return;
		}

		var validationStore = getValidationStoreName();
		var store = stores.select(validationStore);
		if (!store || !store.getValidationErrors) {
			return;
		}

		var errors = store.getValidationErrors();
		if (!errors) {
			return;
		}

		Object.keys(errors).forEach(function (errorId) {
			if (errorId.indexOf('terms-and-conditions-') === 0) {
				clearValidationError(errorId);
			}
		});
	}

	function hideElement(selector) {
		$(selector).each(function () {
			this.style.display = 'none';
			this.setAttribute('aria-hidden', 'true');
		});
	}

	function applySectionVisibility() {
		if (actions.billing && actions.billing.disable_section) {
			hideElement('.wc-block-checkout__billing-fields, .wp-block-woocommerce-checkout-billing-address-block');
		}

		if (actions.shipping && actions.shipping.disable_section) {
			hideElement('.wc-block-checkout__shipping-fields, .wp-block-woocommerce-checkout-shipping-address-block');
		}
	}

	function applyTermsVisibility() {
		if (!actions.other || !actions.other.hide_terms) {
			return;
		}

		hideElement('.wp-block-woocommerce-checkout-terms-block, [data-block-name="woocommerce/checkout-terms-block"]');
		clearTermsValidationErrors();
	}

	function getCreateAccountCheckbox() {
		return $('.wc-block-checkout__create-account .wc-block-components-checkbox__input, .wc-block-checkout__create-account input[type="checkbox"]').first();
	}

	function applyCreateAccountRules() {
		if (!actions.other || isUserLoggedIn()) {
			return;
		}

		var $checkbox = getCreateAccountCheckbox();
		if (!$checkbox.length) {
			return;
		}

		if (actions.other.create_account_hide) {
			hideElement('.wc-block-checkout__create-account');
			clearValidationError(validationIds.createAccount);
			return;
		}

		if (actions.other.create_account_required || actions.other.create_account_default) {
			$checkbox.prop('checked', true).trigger('change');

			if (actions.other.create_account_required) {
				$checkbox.on('change.zamartzCreateAccount', function () {
					if (!$checkbox.prop('checked')) {
						$checkbox.prop('checked', true).trigger('change');
					}
				});

				setHiddenValidationError(
					validationIds.createAccount,
					i18n.createAccountRequired || 'Please select create an account to continue.'
				);
			}
		}
	}

	function isUserLoggedIn() {
		var stores = getDataStores();
		if (!stores) {
			return false;
		}

		var cartStore = 'wc/store/cart';
		if (!stores.select(cartStore) || !stores.select(cartStore).getCartData) {
			return false;
		}

		var cartData = stores.select(cartStore).getCartData();
		return !!(cartData && cartData.customerId);
	}

	function applyLoggedInRequirement() {
		if (!actions.other || !actions.other.customer_logged_in_required || isUserLoggedIn()) {
			clearValidationError(validationIds.loggedIn);
			return;
		}

		setHiddenValidationError(
			validationIds.loggedIn,
			i18n.loggedInRequired || 'You must be logged in to complete this order.'
		);
	}

	function isStoreNoticesBlockPresent() {
		if (config.hasStoreNoticesBlock) {
			return true;
		}

		return (
			document.querySelector('.wp-block-woocommerce-store-notices') !== null ||
			document.querySelector('[data-block-name="woocommerce/store-notices"]') !== null
		);
	}

	function noticeAlreadyExists(noticeId) {
		var stores = getDataStores();
		if (!stores) {
			return false;
		}

		var noticesStore = stores.select('core/notices');
		if (!noticesStore || !noticesStore.getNotices) {
			return false;
		}

		var existingNotices = noticesStore.getNotices(noticeContext) || [];
		return existingNotices.some(function (existingNotice) {
			return existingNotice.id === noticeId;
		});
	}

	function allRulesetNoticesPresent() {
		if (!notices.length) {
			return true;
		}

		return notices.every(function (notice) {
			if (!notice || !notice.message) {
				return true;
			}

			var noticeId = notice.id || ('zamartz/ruleset-' + (notice.section || 'checkout') + '-' + (notice.rule || '0'));
			return noticeAlreadyExists(noticeId);
		});
	}

	function applyRulesetNotices() {
		if (!notices.length || !isStoreNoticesBlockPresent()) {
			rulesetNoticesDispatched = true;
			return true;
		}

		var stores = getDataStores();
		if (!stores) {
			return false;
		}

		var noticesDispatch = stores.dispatch('core/notices');
		if (!noticesDispatch || !noticesDispatch.createNotice) {
			return false;
		}

		notices.forEach(function (notice) {
			if (!notice || !notice.message) {
				return;
			}

			var noticeId = notice.id || ('zamartz/ruleset-' + (notice.section || 'checkout') + '-' + (notice.rule || '0'));

			if (noticeAlreadyExists(noticeId)) {
				return;
			}

			noticesDispatch.createNotice(
				notice.type || 'info',
				notice.message,
				{
					id: noticeId,
					context: noticeContext,
					isDismissible: true,
				}
			);
		});

		if (allRulesetNoticesPresent()) {
			rulesetNoticesDispatched = true;
			return true;
		}

		return false;
	}

	function tryDispatchRulesetNotices() {
		if (rulesetNoticesDispatched) {
			return;
		}

		applyRulesetNotices();
	}

	function applyRules() {
		applySectionVisibility();
		applyTermsVisibility();
		applyCreateAccountRules();
		applyLoggedInRequirement();
	}

	function bindCheckoutValidation() {
		var stores = getDataStores();
		if (!stores) {
			return;
		}

		var checkoutStore = getCheckoutStoreName();
		var previousStatus = '';

		window.wp.data.subscribe(function () {
			var status = stores.select(checkoutStore) && stores.select(checkoutStore).getCheckoutStatus
				? stores.select(checkoutStore).getCheckoutStatus()
				: '';

			if (status === previousStatus) {
				return;
			}

			previousStatus = status;

			if (status === 'before_processing') {
				applyLoggedInRequirement();

				if (actions.other && actions.other.create_account_required && !isUserLoggedIn()) {
					var $checkbox = getCreateAccountCheckbox();
					if ($checkbox.length && !$checkbox.prop('checked')) {
						setHiddenValidationError(
							validationIds.createAccount,
							i18n.createAccountRequired || 'Please select create an account to continue.'
						);
					}
				}
			}
		});
	}

	function init() {
		applyRules();
		bindCheckoutValidation();
		tryDispatchRulesetNotices();

		var stores = getDataStores();
		if (stores) {
			window.wp.data.subscribe(function () {
				applySectionVisibility();
				applyTermsVisibility();
				tryDispatchRulesetNotices();
			});
		}

		$(document.body).on('updated_checkout', applyRules);
	}

	$(function () {
		init();
		window.setTimeout(tryDispatchRulesetNotices, 500);
		window.setTimeout(tryDispatchRulesetNotices, 1500);
	});
})(jQuery);
