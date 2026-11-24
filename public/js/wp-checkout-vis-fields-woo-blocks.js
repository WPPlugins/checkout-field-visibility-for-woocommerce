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
 *
 * Reads the 'wc/store/cart' store by its name, never dispatches. The store
 * subscriber is cheap: it compares the extension data it last applied and
 * does nothing else when it is the same. Nothing here may throw: on any
 * problem the page keeps the style it has.
 *
 * Data: zamartzCheckoutVisibility = { hiddenFields: { billing: [ keys ], shipping: [ keys ] }, hiddenParts: [ selectors ], namespace, styleId }.
 */
( function () {
	'use strict';

	var config = window.zamartzCheckoutVisibility || null;
	if ( ! config || ! config.hiddenFields ) {
		return;
	}

	var CART_STORE = 'wc/store/cart';
	var FIELDS_HIDDEN_ON_THE_PAGE = [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'phone' ];
	var SELECTOR_PATTERN = /^[A-Za-z0-9_\-.#\[\]="\/: >]+$/;
	var STYLE_ID = config.styleId || 'zamartz-checkout-visibility-hiding';

	var lastAppliedText = null;
	var lastExtension = null;
	var isApplying = false;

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

	/** The style text for a result: the same text the plugin prints (get_hiding_css()). */
	function hidingCss( data ) {
		var selectors = [];
		var hiddenFields = data && data.hiddenFields ? data.hiddenFields : {};
		[ 'billing', 'shipping' ].forEach( function ( section ) {
			var keys = Array.isArray( hiddenFields[ section ] ) ? hiddenFields[ section ] : [];
			keys.forEach( function ( key ) {
				if ( FIELDS_HIDDEN_ON_THE_PAGE.indexOf( key ) !== -1 ) {
					selectors = selectors.concat( fieldSelectors( section, key ) );
				}
			} );
		} );
		var parts = data && Array.isArray( data.hiddenParts ) ? data.hiddenParts : [];
		parts.forEach( function ( selector ) {
			if ( typeof selector === 'string' && selector.trim() !== '' && SELECTOR_PATTERN.test( selector ) && selectors.indexOf( selector.trim() ) === -1 ) {
				selectors.push( selector.trim() );
			}
		} );
		return selectors.length ? selectors.join( ',' ) + '{display:none!important}' : '';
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

	/** Rewrite the style element when the hiding changed. */
	function applyData( data ) {
		safely( function () {
			var text = hidingCss( data );
			if ( text === lastAppliedText ) {
				return;
			}
			styleElement().textContent = text;
			lastAppliedText = text;
		} );
	}

	/** The plugin's data in the current cart, or null. */
	function cartExtension() {
		return safely( function () {
			var data = window.wp && window.wp.data ? window.wp.data : null;
			var cart = data && typeof data.select === 'function' ? data.select( CART_STORE ) : null;
			var cartData = cart && typeof cart.getCartData === 'function' ? cart.getCartData() : null;
			var extensions = cartData && cartData.extensions ? cartData.extensions : null;
			var extension = extensions ? extensions[ config.namespace ] : null;
			return extension && typeof extension === 'object' && extension.hiddenFields ? extension : null;
		}, null );
	}

	/** On a store change: apply the cart's result when it is a new one. */
	function followCart() {
		if ( isApplying ) {
			return;
		}
		isApplying = true;
		try {
			var extension = cartExtension();
			if ( extension && extension !== lastExtension ) {
				lastExtension = extension;
				applyData( extension );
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
			return element ? element.textContent : null;
		}, null );
		applyData( config );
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
