/**
 * Checkout block: hide each section's hidden fields, and keep the hiding in step with the cart.
 *
 * The hiding is one style element (printed by the plugin with the result
 * the page loaded with). The result is worked out again by the server for
 * every Store API cart response (a coupon, a quantity, a shipping method or
 * an address change) and sent under extensions[ namespace ]; when it
 * changes, the style element is rewritten, so a field hidden a moment ago
 * comes back and the other way round. The block draws every field that
 * could be hidden as optional, so a hidden field never blocks the order.
 * display:none takes a hidden field out of the tab order and out of what
 * assistive technology reads, not only out of sight.
 *
 * - The cart store starts from a copy of the cart the browser kept from an
 *   earlier visit, then fetches the cart. Until that first fetch has
 *   finished (hasFinishedResolution( 'getCartData' ), as WooCommerce's own
 *   blocks check it), only the page's own data is used; the first fetched
 *   result is applied without a word.
 * - After that, each change is told to screen readers once, in plain words
 *   (wp.a11y.speak when WordPress loaded it, otherwise a polite region of
 *   the plugin's own): which fields are no longer needed, which are needed
 *   again.
 * - Nothing is hidden under the shopper's cursor: a field, or a page part
 *   (a whole section, the terms, "Create an account"), that holds the
 *   element with focus stays until focus has left it. One delegated
 *   focusin/focusout listener on the document watches while something is
 *   held (WooCommerce redraws its inputs, so a listener on an input would
 *   be lost), and is removed when nothing is.
 *
 * Reads the 'wc/store/cart' store by its name, never dispatches. Nothing
 * here may throw: on any problem the page keeps the style it has.
 *
 * Data: zamartzCheckoutVisibility = { hiddenFields: { billing: [ keys ], shipping: [ keys ] }, hiddenParts: [ selectors ],
 *       namespace, styleId, fieldLabels: { billing: { key: name } }, i18n: { fieldsHidden, fieldsShown, listJoiner } }.
 */
( function () {
	'use strict';

	var config = window.zamartzCheckoutVisibility || null;
	if ( ! config || ! config.hiddenFields ) {
		return;
	}

	var CART_STORE = 'wc/store/cart';
	var CHECKOUT_STORE = 'wc/store/checkout';
	var SECTIONS = [ 'billing', 'shipping' ];
	var FIELDS_HIDDEN_ON_THE_PAGE = [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'phone' ];
	var BILLING_FORM_DRAWN = '.wc-block-checkout:has(.wc-block-checkout__billing-fields)';
	var SELECTOR_PATTERN = /^[A-Za-z0-9_\-.#\[\]="\/: >()]+$/;
	var STYLE_ID = config.styleId || 'zamartz-checkout-visibility-hiding-inline-css';
	var REGION_ID = 'zamartz-checkout-visibility-hiding-announcements';
	var labels = config.fieldLabels || {};
	var texts = config.i18n || {};

	var lastAppliedText = null;
	/** The result the page should show (whatever focus holds back): { fields, parts }. */
	var wanted = null;
	/** What is hidden on the page now: { fields, parts }. */
	var applied = null;
	var lastExtension = null;
	var isCartFetched = false;
	var isApplying = false;
	var isWatchingFocus = false;
	var focusTimer = null;
	/** Whether the billing form was drawn when the shopper was last told about the fields. */
	var wasBillingFormDrawn = null;

	function safely( action, fallback ) {
		try {
			return action();
		} catch ( error ) {
			return fallback;
		}
	}

	/** The selectors that hide one field in one address form (the plugin builds the same, see get_field_selectors()). */
	function fieldSelectors( section, key ) {
		var selectors = [];
		[ '#' + section, '.wc-block-checkout__' + section + '-fields' ].forEach( function ( form ) {
			selectors.push( form + ' .wc-block-components-address-form__' + key );
			if ( 'address_2' === key ) {
				selectors.push( form + ' .wc-block-components-address-form__address_2-toggle' );
			}
		} );
		return selectors;
	}

	/** A result's hidden fields and page parts, cleaned. */
	function resultOf( data ) {
		var hiddenFields = data && data.hiddenFields ? data.hiddenFields : {};
		var result = { fields: {}, parts: [], shippingWithBillingForm: [] };
		if ( data && Array.isArray( data.shippingFieldsHiddenWithBillingForm ) ) {
			result.shippingWithBillingForm = data.shippingFieldsHiddenWithBillingForm.filter( function ( key ) {
				return FIELDS_HIDDEN_ON_THE_PAGE.indexOf( key ) !== -1;
			} );
		}
		SECTIONS.forEach( function ( section ) {
			var keys = Array.isArray( hiddenFields[ section ] ) ? hiddenFields[ section ] : [];
			result.fields[ section ] = keys.filter( function ( key ) {
				return FIELDS_HIDDEN_ON_THE_PAGE.indexOf( key ) !== -1;
			} );
		} );
		( data && Array.isArray( data.hiddenParts ) ? data.hiddenParts : [] ).forEach( function ( selector ) {
			if ( typeof selector === 'string' && selector.trim() !== '' && SELECTOR_PATTERN.test( selector ) && result.parts.indexOf( selector.trim() ) === -1 ) {
				result.parts.push( selector.trim() );
			}
		} );
		return result;
	}

	/** The style text for a result: the same text the plugin prints (get_hiding_css()). */
	function hidingCss( result ) {
		var selectors = [];
		SECTIONS.forEach( function ( section ) {
			result.fields[ section ].forEach( function ( key ) {
				var keySelectors = fieldSelectors( section, key );
				// Hidden in shipping only while the billing form is drawn (get_shipping_fields_hidden_with_billing_form()).
				if ( 'shipping' === section && result.shippingWithBillingForm && result.shippingWithBillingForm.indexOf( key ) !== -1 ) {
					keySelectors = keySelectors.map( function ( selector ) {
						return BILLING_FORM_DRAWN + ' ' + selector;
					} );
				}
				selectors = selectors.concat( keySelectors );
			} );
		} );
		result.parts.forEach( function ( selector ) {
			if ( selectors.indexOf( selector ) === -1 ) {
				selectors.push( selector );
			}
		} );
		// A selector with a parenthesis (:has()) gets its own rule, so a browser that cannot read it drops only that rule.
		var ownRules = selectors.filter( function ( selector ) {
			return selector.indexOf( '(' ) !== -1;
		} );
		var shared = selectors.filter( function ( selector ) {
			return selector.indexOf( '(' ) === -1;
		} );
		var css = shared.length ? shared.join( ',' ) + '{display:none!important}' : '';
		ownRules.forEach( function ( selector ) {
			css += selector + '{display:none!important}';
		} );
		return css;
	}

	function styleElement() {
		var element = document.getElementById( STYLE_ID );
		if ( element ) {
			return element;
		}
		element = document.createElement( 'style' );
		element.id = STYLE_ID;
		( document.head || document.body ).appendChild( element );
		return element;
	}

	/** Whether the element with focus is inside something one of the selectors matches. */
	function holdsFocus( selectors ) {
		return safely( function () {
			var focused = document.activeElement;
			if ( ! focused || typeof focused.closest !== 'function' ) {
				return false;
			}
			return selectors.some( function ( selector ) {
				return focused.closest( selector ) !== null;
			} );
		}, false );
	}

	/** Whether the section's address form is on the page (with "use the same address" there is no billing form). */
	function isFormOnPage( section ) {
		return safely( function () {
			return null !== document.getElementById( section ) || null !== document.querySelector( '.wc-block-checkout__' + section + '-fields' );
		}, false );
	}

	/**
	 * Whether the billing address form is drawn: always when the cart needs no shipping, otherwise only while "Use
	 * same address for billing" is unticked. Read from WooCommerce's stores, which change before the form is redrawn;
	 * from the page when they cannot say.
	 */
	function isBillingFormDrawn() {
		return safely( function () {
			var data = window.wp && window.wp.data ? window.wp.data : null;
			var checkout = data && typeof data.select === 'function' ? data.select( CHECKOUT_STORE ) : null;
			if ( checkout && typeof checkout.getUseShippingAsBilling === 'function' ) {
				var cart = data.select( CART_STORE );
				var needsShipping = cart && typeof cart.getNeedsShipping === 'function' ? false !== cart.getNeedsShipping() : true;
				return ! needsShipping || true !== checkout.getUseShippingAsBilling();
			}
			return isFormOnPage( 'billing' );
		}, true );
	}

	/**
	 * The fields of a section the shopper does not see: a shipping field kept for the billing copy shows while the
	 * billing form is not drawn (the hiding style waits for that form).
	 */
	function fieldsOutOfSight( result, section, isBillingDrawn ) {
		var waiting = 'shipping' === section && ! isBillingDrawn && result.shippingWithBillingForm ? result.shippingWithBillingForm : [];
		return result.fields[ section ].filter( function ( key ) {
			return waiting.indexOf( key ) === -1;
		} );
	}

	/** Say something politely: through wp.a11y.speak when WordPress loaded it, otherwise through the plugin's own region. */
	function speak( message ) {
		safely( function () {
			if ( window.wp && window.wp.a11y && typeof window.wp.a11y.speak === 'function' ) {
				window.wp.a11y.speak( message, 'polite' );
				return;
			}
			var region = document.getElementById( REGION_ID );
			if ( ! region ) {
				region = document.createElement( 'div' );
				region.id = REGION_ID;
				region.className = 'screen-reader-text';
				region.setAttribute( 'aria-live', 'polite' );
				region.setAttribute( 'aria-atomic', 'true' );
				// Visually hidden even where the theme has no screen-reader-text rule.
				region.setAttribute( 'style', 'position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;' );
				( document.body || document.head ).appendChild( region );
			}
			region.textContent = message;
		} );
	}

	/**
	 * Tell screen readers which fields went away and which came back for the shopper: between two results, and
	 * when the billing form comes or goes ("Use same address for billing" unticked or ticked).
	 */
	function announceChange( before, after, wasBillingDrawn, isBillingDrawn ) {
		var hidden = [];
		var shown = [];
		SECTIONS.forEach( function ( section ) {
			// A form that is not on the page (or just came) has nothing that went or came back.
			if ( ! isFormOnPage( section ) || ( 'billing' === section && ! wasBillingDrawn ) ) {
				return;
			}
			var names = labels[ section ] || {};
			var hiddenBefore = fieldsOutOfSight( before, section, wasBillingDrawn );
			var hiddenAfter = fieldsOutOfSight( after, section, isBillingDrawn );
			hiddenAfter.forEach( function ( key ) {
				if ( hiddenBefore.indexOf( key ) === -1 && names[ key ] ) {
					hidden.push( names[ key ] );
				}
			} );
			hiddenBefore.forEach( function ( key ) {
				if ( hiddenAfter.indexOf( key ) === -1 && names[ key ] ) {
					shown.push( names[ key ] );
				}
			} );
		} );
		var joiner = typeof texts.listJoiner === 'string' ? texts.listJoiner : ', ';
		var sentences = [];
		// The list goes in through a function, so "$&" or "$1" in a field's name is never read as a replacement pattern.
		if ( hidden.length && typeof texts.fieldsHidden === 'string' ) {
			sentences.push( texts.fieldsHidden.replace( '%s', function () {
				return hidden.join( joiner );
			} ) );
		}
		if ( shown.length && typeof texts.fieldsShown === 'string' ) {
			sentences.push( texts.fieldsShown.replace( '%s', function () {
				return shown.join( joiner );
			} ) );
		}
		if ( sentences.length ) {
			speak( sentences.join( ' ' ) );
		}
	}

	/** Watch focus with one delegated listener on the document, only while something is held. */
	function onFocusChange() {
		if ( focusTimer ) {
			return;
		}
		// Focus has not settled during focusout; look once it has.
		focusTimer = setTimeout( function () {
			focusTimer = null;
			applyWanted();
		}, 0 );
	}

	function watchFocus( isNeeded ) {
		safely( function () {
			if ( isNeeded && ! isWatchingFocus ) {
				document.addEventListener( 'focusout', onFocusChange, true );
				document.addEventListener( 'focusin', onFocusChange, true );
				isWatchingFocus = true;
			} else if ( ! isNeeded && isWatchingFocus ) {
				document.removeEventListener( 'focusout', onFocusChange, true );
				document.removeEventListener( 'focusin', onFocusChange, true );
				isWatchingFocus = false;
			}
		} );
	}

	/** Write what is wanted, holding back any field or part that is newly hidden and holds focus. Silent. */
	function applyWanted() {
		safely( function () {
			if ( ! wanted ) {
				return;
			}
			var isHolding = false;
			var shown = { fields: {}, parts: [], shippingWithBillingForm: wanted.shippingWithBillingForm || [] };
			SECTIONS.forEach( function ( section ) {
				shown.fields[ section ] = wanted.fields[ section ].filter( function ( key ) {
					var isNewlyHidden = ! applied || applied.fields[ section ].indexOf( key ) === -1;
					if ( applied && isNewlyHidden && holdsFocus( fieldSelectors( section, key ) ) ) {
						isHolding = true;
						return false;
					}
					return true;
				} );
			} );
			shown.parts = wanted.parts.filter( function ( selector ) {
				var isNewlyHidden = ! applied || applied.parts.indexOf( selector ) === -1;
				if ( applied && isNewlyHidden && holdsFocus( [ selector ] ) ) {
					isHolding = true;
					return false;
				}
				return true;
			} );

			var text = hidingCss( shown );
			if ( text !== lastAppliedText ) {
				styleElement().textContent = text;
				lastAppliedText = text;
			}
			applied = shown;
			watchFocus( isHolding );
		} );
	}

	/**
	 * Take a new result: announce the change (when asked) at once, the held parts included, then apply it.
	 *
	 * @param {Object}  data        The result (page data or the cart's extension data).
	 * @param {boolean} isAnnounced Whether to tell screen readers (not for the page's own data or the first fetched cart).
	 */
	function takeResult( data, isAnnounced ) {
		safely( function () {
			var next = resultOf( data );
			var isBillingDrawn = isBillingFormDrawn();
			if ( isAnnounced && wanted ) {
				announceChange( wanted, next, null === wasBillingFormDrawn ? isBillingDrawn : wasBillingFormDrawn, isBillingDrawn );
			}
			wasBillingFormDrawn = isBillingDrawn;
			wanted = next;
			applyWanted();
		} );
	}

	/** Whether the cart store has finished fetching the cart (it starts from a copy kept from an earlier visit). */
	function hasFetchedCart( cart ) {
		if ( typeof cart.hasFinishedResolution !== 'function' ) {
			return true;
		}
		return true === cart.hasFinishedResolution( 'getCartData' );
	}

	/** The plugin's data in the fetched cart, or null (also while the first fetch is still running). */
	function cartExtension() {
		return safely( function () {
			var data = window.wp && window.wp.data ? window.wp.data : null;
			var cart = data && typeof data.select === 'function' ? data.select( CART_STORE ) : null;
			if ( ! cart || typeof cart.getCartData !== 'function' ) {
				return null;
			}
			// Asking for the cart starts its fetch, as WooCommerce's own blocks do.
			var cartData = cart.getCartData();
			if ( ! hasFetchedCart( cart ) ) {
				return null;
			}
			var extensions = cartData && cartData.extensions ? cartData.extensions : null;
			var extension = extensions ? extensions[ config.namespace ] : null;
			return extension && typeof extension === 'object' && extension.hiddenFields ? extension : null;
		}, null );
	}

	/** On a store change: apply the fetched cart's result when it is a new one. */
	function followCart() {
		if ( isApplying ) {
			return;
		}
		isApplying = true;
		try {
			var extension = cartExtension();
			if ( extension && extension !== lastExtension ) {
				lastExtension = extension;
				takeResult( extension, isCartFetched );
				isCartFetched = true;
			} else if ( wanted && isCartFetched ) {
				// The same result, but the shopper ticked or unticked "Use same address for billing".
				var isBillingDrawn = isBillingFormDrawn();
				if ( null !== wasBillingFormDrawn && isBillingDrawn !== wasBillingFormDrawn ) {
					announceChange( wanted, wanted, wasBillingFormDrawn, isBillingDrawn );
				}
				wasBillingFormDrawn = isBillingDrawn;
			}
		} catch ( error ) {
			// Keep the style as it is.
		} finally {
			isApplying = false;
		}
	}

	function start() {
		// The plugin printed the page's style already; the script only writes when the result differs.
		lastAppliedText = safely( function () {
			var element = document.getElementById( STYLE_ID );
			// WordPress prints the inline style with a line break around it.
			return element ? element.textContent.trim() : null;
		}, null );
		takeResult( config, false );
		followCart();
		safely( function () {
			var data = window.wp && window.wp.data ? window.wp.data : null;
			if ( data && typeof data.subscribe === 'function' ) {
				data.subscribe( followCart );
			}
		} );
	}

	safely( function () {
		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', function () {
				safely( start );
			} );
		} else {
			start();
		}
	} );
} )();
