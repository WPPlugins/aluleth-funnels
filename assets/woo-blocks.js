/**
 * Aluleth Funnels – options, quantities and order bumps inside the WooCommerce
 * Checkout block of a funnel checkout. The data comes from the cart
 * (extensions['aluleth-funnels']); every change goes back to the server,
 * which checks it against the step's settings and works out the prices.
 */
( function () {
	'use strict';
	if ( ! window.wc || ! window.wc.blocksCheckout || ! window.wp || ! window.wp.element || ! window.wp.data ) {
		return;
	}
	var checkout = window.wc.blocksCheckout;
	var el = window.wp.element.createElement;
	var useState = window.wp.element.useState;
	var useSelect = window.wp.data.useSelect;
	var __ = window.wp.i18n ? window.wp.i18n.__ : function ( s ) { return s; };
	var sprintf = window.wp.i18n ? window.wp.i18n.sprintf : function ( s, a ) { return s.replace( '%s', a ); };

	function useOffer() {
		return useSelect( function ( select ) {
			var store = select( 'wc/store/cart' );
			var cart = store && store.getCartData ? store.getCartData() : null;
			return cart && cart.extensions ? cart.extensions[ 'aluleth-funnels' ] : null;
		}, [] );
	}

	var qtyTimer = 0;
	var ours = 0;

	// Our own changes say what happened in our part: no extra "removed from your cart" notices for them.
	if ( window.wp.hooks ) {
		[ 'woocommerce_show_cart_item_removed_notice', 'woocommerce_show_cart_item_quantity_changed_notice' ].forEach( function ( hook ) {
			window.wp.hooks.addFilter( hook, 'aluleth-funnels', function ( show ) {
				return ours > 0 ? false : show;
			} );
		} );
	}

	function send( data ) {
		ours++;
		return checkout.extensionCartUpdate( { namespace: 'aluleth-funnels', data: data } ).finally( function () {
			window.setTimeout( function () {
				ours = Math.max( 0, ours - 1 );
			}, 0 );
		} );
	}

	function Bump( props ) {
		var data = props.data;
		var bump = props.bump;
		var busyState = useState( false );
		var busy = busyState[ 0 ], setBusy = busyState[ 1 ];
		var msgState = useState( '' );
		var msg = msgState[ 0 ], setMsg = msgState[ 1 ];
		var wantState = useState( null );
		var want = wantState[ 0 ], setWant = wantState[ 1 ];
		var id = 'alfn-bump-' + data.step + ( 'main' === bump.key ? '' : '-' + bump.key );
		function change( event ) {
			var on = event.target.checked;
			if ( busy ) {
				return;
			}
			setBusy( true );
			setWant( on );
			setMsg( '' );
			send( { action: 'bump', on: on, bump: bump.key } ).then( function () {
				setMsg( on ? __( 'Added to your order.', 'aluleth-funnels' ) : __( 'Removed from your order.', 'aluleth-funnels' ) );
			} ).catch( function () {
				setMsg( __( 'Sorry, this could not be changed. Please try again.', 'aluleth-funnels' ) );
			} ).finally( function () {
				setBusy( false );
				setWant( null );
			} );
		}
		var ticked = null === want ? !! bump.taken : want;
		var body = [
			el( 'input', {
				key: 'tick',
				type: 'checkbox',
				className: 'alfn-bump__tick',
				id: id,
				'data-key': bump.key,
				checked: ticked,
				'aria-busy': busy ? 'true' : undefined,
				onChange: change,
				'aria-describedby': bump.text ? id + '-text' : undefined
			} ),
			el( 'label', { key: 'head', className: 'alfn-bump__head', htmlFor: id }, bump.headline )
		];
		if ( bump.text ) {
			body.push( el( 'p', { key: 'text', className: 'alfn-bump__text', id: id + '-text' }, bump.text ) );
		}
		body.push( el( 'p', { key: 'price', className: 'alfn-bump__price' },
			bump.regular ? el( 'del', null, bump.regular ) : null,
			bump.regular ? ' ' : null,
			el( 'strong', null, bump.price )
		) );
		body.push( el( 'p', { key: 'status', className: 'alfn-bump__status', role: 'status', 'aria-live': 'polite' }, msg ) );
		return el( 'div', { className: 'alfn-bump alfn-bump--' + bump.look + ( ticked ? ' is-taken' : '' ) + ( busy ? ' is-busy' : '' ) },
			'card' === bump.look && bump.image ? el( 'img', { className: 'alfn-bump__image', src: bump.image, alt: '', width: 64, height: 64 } ) : null,
			el( 'div', { className: 'alfn-bump__body' }, body )
		);
	}

	// The bumps of one place.
	function bumpsAt( place ) {
		return function () {
			var data = useOffer();
			var list = data && data.bumps ? data.bumps.filter( function ( b ) {
				return place === b.place;
			} ) : [];
			if ( ! list.length ) {
				return null;
			}
			return el( 'div', { className: 'alfn-bumps' }, list.map( function ( bump ) {
				return el( Bump, { key: bump.key, data: data, bump: bump } );
			} ) );
		};
	}

	function Offer() {
		var data = useOffer();
		var busyState = useState( false );
		var busy = busyState[ 0 ], setBusy = busyState[ 1 ];
		var pickState = useState( 0 );
		var pick = pickState[ 0 ], setPick = pickState[ 1 ];
		if ( ! data || ! data.options || ! data.options.length ) {
			return null;
		}
		var one = 'one' === data.choice;
		function run( ask ) {
			if ( busy ) {
				return;
			}
			setBusy( true );
			if ( 'option' === ask.action ) {
				setPick( ask.id );
			}
			send( ask ).finally( function () {
				setBusy( false );
				setPick( 0 );
			} );
		}
		var rows = data.options.map( function ( option ) {
			var id = 'alfn-option-' + option.id;
			var parts = [];
			if ( one ) {
				parts.push( el( 'input', {
					key: 'pick',
					type: 'radio',
					className: 'alfn-offer__pick',
					name: 'alfn_option',
					id: id,
					value: option.id,
					checked: pick ? pick === option.id : !! option.selected,
					'aria-busy': busy ? 'true' : undefined,
					onChange: function () {
						run( { action: 'option', id: option.id } );
					}
				} ) );
				parts.push( el( 'label', { key: 'name', className: 'alfn-offer__name', htmlFor: id }, option.label ) );
			} else {
				parts.push( el( 'span', { key: 'name', className: 'alfn-offer__name' }, option.label ) );
			}
			parts.push( el( 'span', { key: 'price', className: 'alfn-offer__price' }, option.price ) );
			if ( data.qty && ( ! one || option.selected ) ) {
				parts.push( el( 'label', { key: 'qty', className: 'alfn-offer__qty' },
					el( 'span', { className: 'screen-reader-text' }, sprintf( __( 'Quantity of %s', 'aluleth-funnels' ), option.label ) ),
					el( 'input', {
						type: 'number',
						min: 1,
						max: 99,
						step: 1,
						inputMode: 'numeric',
						defaultValue: option.qty,
						key: 'q' + option.qty,
						'aria-busy': busy ? 'true' : undefined,
						onChange: function ( event ) {
							var qty = parseInt( event.target.value, 10 );
							window.clearTimeout( qtyTimer );
							if ( qty >= 1 && qty <= 99 && qty !== option.qty ) {
								// Wait until the buyer stops typing.
								qtyTimer = window.setTimeout( function () {
									run( { action: 'qty', id: option.id, qty: qty } );
								}, 600 );
							}
						}
					} )
				) );
			}
			return el( 'div', { key: option.id, className: 'alfn-offer__row' + ( option.selected ? ' is-selected' : '' ) }, parts );
		} );
		return el( 'fieldset', { className: 'alfn-offer' + ( busy ? ' is-busy' : '' ) },
			el( 'legend', { className: 'alfn-offer__title' }, one ? __( 'Choose your option', 'aluleth-funnels' ) : __( 'Your order', 'aluleth-funnels' ) ),
			rows
		);
	}

	var parents = [ 'woocommerce/checkout-fields-block', 'woocommerce/checkout-totals-block' ];
	try {
		checkout.registerCheckoutBlock( { metadata: { name: 'aluleth-funnels/bump', parent: parents }, component: bumpsAt( 'pay' ) } );
		checkout.registerCheckoutBlock( { metadata: { name: 'aluleth-funnels/bump-contact', parent: parents }, component: bumpsAt( 'contact' ) } );
		checkout.registerCheckoutBlock( { metadata: { name: 'aluleth-funnels/bump-summary', parent: parents }, component: bumpsAt( 'summary' ) } );
		checkout.registerCheckoutBlock( { metadata: { name: 'aluleth-funnels/offer', parent: parents }, component: Offer } );
	} catch ( e ) {
		if ( window.console ) {
			window.console.error( 'Aluleth Funnels:', e );
		}
	}
}() );
