/**
 * Aluleth Funnels – which PayPal button the buyer used (PayPal account, card,
 * Pay Later…), sent with the order in the field alfn_funding. Only the PayPal
 * account button keeps the account for a one-click offer. If anything here
 * fails, the field stays empty and the offer is simply skipped.
 */
( function () {
	'use strict';
	function mark( source ) {
		document.querySelectorAll( 'input[name="alfn_funding"]' ).forEach( function ( input ) {
			input.value = 'string' === typeof source ? source : '';
		} );
	}
	var wraps = new WeakMap();
	function wrap( buttons ) {
		if ( 'function' !== typeof buttons || buttons.alfnWrapped ) {
			return buttons;
		}
		if ( wraps.has( buttons ) ) {
			return wraps.get( buttons );
		}
		var wrapped = function ( options ) {
			var opts = Object.assign( {}, options || {} );
			var click = opts.onClick;
			opts.onClick = function ( data ) {
				mark( data && data.fundingSource );
				return 'function' === typeof click ? click.apply( this, arguments ) : undefined;
			};
			return buttons.call( this, opts );
		};
		Object.keys( buttons ).forEach( function ( key ) {
			wrapped[ key ] = buttons[ key ];
		} );
		wrapped.alfnWrapped = true;
		wraps.set( buttons, wrapped );
		return wrapped;
	}
	var proxies = new WeakMap();
	function view( sdk ) {
		if ( ! sdk || ( 'object' !== typeof sdk && 'function' !== typeof sdk ) || 'function' !== typeof window.Proxy ) {
			return sdk;
		}
		if ( ! proxies.has( sdk ) ) {
			proxies.set( sdk, new Proxy( sdk, {
				get: function ( target, prop ) {
					var value = Reflect.get( target, prop );
					return 'Buttons' === prop ? wrap( value ) : value;
				}
			} ) );
		}
		return proxies.get( sdk );
	}
	try {
		var current = window.paypal;
		Object.defineProperty( window, 'paypal', {
			configurable: true,
			enumerable: true,
			get: function () {
				return view( current );
			},
			set: function ( value ) {
				current = value;
			}
		} );
	} catch ( e ) {
		// The field stays empty: the offer is skipped, the payment works as usual.
	}
}() );
