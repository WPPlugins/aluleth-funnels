/**
 * Aluleth Funnels – options, quantities and order bumps in checkouts drawn on
 * the server: the WooCommerce classic checkout (the choices travel with the
 * form when WooCommerce refreshes the order), FluentCart and Aluleth Commerce
 * (the choices go to our own request, then the store draws its summary again).
 */
( function () {
	'use strict';
	var cfg = window.alulethFunnelsOffer || null;
	var timer = 0;

	function fluent( box, ask ) {
		var ui = window.fluent_cart_checkout_ui_service;
		var status = box.querySelector( '.alfn-bump__status' );
		var body = new window.FormData();
		var commerce = 'aluleth-commerce' === cfg.store;
		body.append( 'action', cfg.action || 'aluleth_funnels_fc' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'step', cfg.step );
		body.append( commerce ? 'cart' : 'fct_cart_hash', cfg.hash );
		Object.keys( ask ).forEach( function ( key ) {
			body.append( key, ask[ key ] );
		} );
		box.classList.add( 'is-busy' );
		if ( ui && ui.disableCheckoutButton ) {
			ui.disableCheckoutButton();
		}
		window.fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( res ) {
				if ( ! res || ! res.success ) {
					throw new Error( 'refused' );
				}
				if ( res.data && res.data.reload ) {
					window.location.reload();
					return;
				}
				var focused = document.activeElement && document.activeElement.id ? document.activeElement.id : '';
				var swap = function ( old, html ) {
					if ( old && 'string' === typeof html && html ) {
						var tmp = document.createElement( 'div' );
						tmp.innerHTML = html;
						if ( tmp.firstElementChild ) {
							old.replaceWith( tmp.firstElementChild );
						}
					}
				};
				if ( res.data ) {
					swap( document.querySelector( '[data-alfn-offer]' ), res.data.offer );
					// Each place of bumps (the bumps shown can change with the order).
					Object.keys( res.data.bumps || {} ).forEach( function ( place ) {
						swap( document.querySelector( '[data-alfn-bumps="' + place + '"]' ), res.data.bumps[ place ] );
					} );
				}
				// Keyboard users stay on the control they used.
				if ( focused && document.getElementById( focused ) ) {
					document.getElementById( focused ).focus();
				}
				var fresh = document.querySelector( '[data-alfn-bump][data-key="' + ( ask.bump || 'main' ) + '"] .alfn-bump__status' );
				if ( fresh && 'bump' === ask.do ) {
					// A moment later, so screen readers notice the new live region first.
					window.setTimeout( function () {
						fresh.textContent = '1' === ask.on ? cfg.added : cfg.removed;
					}, 150 );
				}
				window.dispatchEvent( new window.Event( commerce ? 'alc:refresh' : 'fluentCartNotifyCartDrawerItemChanged' ) );
			} )
			.catch( function () {
				box.classList.remove( 'is-busy' );
				if ( status ) {
					status.textContent = cfg.failed;
				}
				var tick = box.querySelector( '.alfn-bump__tick' );
				if ( tick && 'bump' === ask.do ) {
					tick.checked = '1' !== ask.on;
				}
			} )
			.finally( function () {
				if ( ui && ui.enableCheckoutButton ) {
					ui.enableCheckoutButton();
				}
			} );
	}

	function changed( event ) {
		var input = event.target;
		var box = input.closest( '[data-alfn-offer], [data-alfn-bump]' );
		if ( ! box ) {
			return;
		}
		var ask = null;
		if ( input.classList.contains( 'alfn-bump__tick' ) ) {
			ask = { do: 'bump', on: input.checked ? '1' : '0', bump: box.getAttribute( 'data-key' ) || '' };
		} else if ( 'radio' === input.type ) {
			ask = { do: 'option', id: input.value };
		} else if ( 'number' === input.type ) {
			var qty = parseInt( input.value, 10 );
			if ( ! ( qty >= 1 && qty <= 99 ) ) {
				return;
			}
			ask = { do: 'qty', id: input.getAttribute( 'data-id' ), qty: String( qty ) };
		}
		if ( ! ask ) {
			return;
		}
		window.clearTimeout( timer );
		timer = window.setTimeout( function () {
			if ( cfg && ( 'fluentcart' === cfg.store || 'aluleth-commerce' === cfg.store ) ) {
				fluent( box, ask );
			} else if ( window.jQuery ) {
				// WooCommerce classic checkout: our fields are in the form it sends.
				window.jQuery( document.body ).trigger( 'update_checkout' );
			}
		}, 'number' === input.type ? 600 : 0 );
	}

	document.addEventListener( 'change', changed );
}() );
