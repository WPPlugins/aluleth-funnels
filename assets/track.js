/**
 * Aluleth Funnels: pixels of the ad platforms on funnel pages.
 *
 * Nothing loads and nothing is sent before the visitor's consent: Meta,
 * TikTok and Google Ads need "marketing", Google Analytics 4 "statistics".
 * Consent comes from a cookie banner using the WP Consent API, from the
 * Aluleth cookie banner, or is not needed when the site owner said so.
 * Events carry an id; the server of Aluleth Funnels Pro sends purchases with
 * the same id, so each platform counts them once.
 */
( function () {
	'use strict';

	var cfg = window.alfnTrack;
	if ( ! cfg || ! cfg.events ) {
		return;
	}

	var NAMES = {
		meta: { view: 'ViewContent', checkout: 'InitiateCheckout', add: 'AddToCart', lead: 'Lead', purchase: 'Purchase' },
		ga4: { view: 'view_item', checkout: 'begin_checkout', add: 'add_to_cart', lead: 'generate_lead', purchase: 'purchase' },
		tiktok: { view: 'ViewContent', checkout: 'InitiateCheckout', add: 'AddToCart', lead: 'Lead', purchase: 'Purchase' }
	};
	var queue = cfg.events.slice();
	var started = {};
	var fired = { meta: {}, ga4: {}, ads: {}, tiktok: {} };
	var google = {};

	// The Aluleth cookie banner's saved choice ({"v":1,"analytics":1,"marketing":0}), or null.
	function saved( kind ) {
		var m = document.cookie.match( /(?:^|; )al_consent=([^;]*)/ );
		if ( ! m ) {
			return null;
		}
		try {
			var o = JSON.parse( decodeURIComponent( m[ 1 ] ) );
			return o && 1 === o.v ? !! o[ 'statistics' === kind ? 'analytics' : 'marketing' ] : null;
		} catch ( e ) {
			return null;
		}
	}

	// Whether the visitor allowed a kind of cookies: "statistics" or "marketing".
	// A banner's choice always wins; "open" (no banner needed) only counts without a banner.
	function allowed( kind ) {
		if ( cfg.cmp ) {
			return 'function' === typeof window.wp_has_consent ? !! window.wp_has_consent( kind ) : false;
		}
		if ( 'function' === typeof window.alfnConsent ) {
			return !! window.alfnConsent( kind );
		}
		if ( window.alConsent && 'function' === typeof window.alConsent.has ) {
			return !! window.alConsent.has( 'statistics' === kind ? 'analytics' : 'marketing' );
		}
		var choice = saved( kind );
		if ( null !== choice ) {
			return choice;
		}
		return cfg.banner ? false : !! cfg.open;
	}

	// Libraries really loaded (a blocked script never counts as sent).
	var loaded = {};
	function script( src, platform ) {
		var s = document.createElement( 'script' );
		s.async = true;
		s.src = src;
		s.onload = function () {
			loaded[ platform ] = true;
		};
		document.head.appendChild( s );
	}

	function ready( platform ) {
		if ( loaded[ platform ] ) {
			return true;
		}
		if ( 'meta' === platform ) {
			return !! ( window.fbq && 'function' === typeof window.fbq.callMethod );
		}
		if ( 'ga4' === platform || 'ads' === platform ) {
			return !! window.google_tag_manager;
		}
		return false;
	}

	// Says an event left (for Aluleth Funnels Pro's numbers), once its platform's library is really there.
	function told( platform, ev, tries ) {
		tries = tries || 0;
		if ( ! ready( 'ga4' === platform || 'ads' === platform ? 'google' : platform ) && ! ready( platform ) ) {
			if ( tries < 30 ) {
				window.setTimeout( function () {
					told( platform, ev, tries + 1 );
				}, 500 );
			}
			return;
		}
		try {
			document.dispatchEvent( new CustomEvent( 'alfn:tracked', { detail: { platform: platform, name: ev.n, id: ev.id } } ) );
		} catch ( e ) {}
	}

	// Meta pixel.
	function startMeta() {
		var id = cfg.meta && cfg.meta.id;
		if ( ! id ) {
			return false;
		}
		if ( ! window.fbq ) {
			if ( ! cfg.meta.load ) {
				return false; // The site's own code is not there (or waits for consent itself).
			}
			var n = window.fbq = function () {
				if ( n.callMethod ) {
					n.callMethod.apply( n, arguments );
				} else {
					n.queue.push( arguments );
				}
			};
			if ( ! window._fbq ) {
				window._fbq = n;
			}
			n.push = n;
			n.loaded = true;
			n.version = '2.0';
			n.queue = [];
			script( 'https://connect.facebook.net/en_US/fbevents.js', 'meta' );
		}
		if ( cfg.meta.load ) {
			window.fbq( 'init', id );
			window.fbq( 'trackSingle', id, 'PageView' );
		}
		return true;
	}

	function sendMeta( ev ) {
		var data = {};
		if ( ev.items ) {
			data = {
				value: ev.value,
				currency: ev.cur,
				content_type: 'product',
				content_ids: ev.items.map( function ( i ) {
					return i.id;
				} ),
				contents: ev.items.map( function ( i ) {
					return { id: i.id, quantity: i.qty };
				} ),
				num_items: ev.items.reduce( function ( a, i ) {
					return a + i.qty;
				}, 0 )
			};
		}
		window.fbq( 'trackSingle', cfg.meta.id, NAMES.meta[ ev.n ], data, { eventID: ev.id } );
	}

	// Google tag (Analytics 4 and Google Ads).
	function startGoogle() {
		var ga4 = cfg.ga4 && cfg.ga4.id, ads = cfg.ads && cfg.ads.id;
		var stats = allowed( 'statistics' ), ads_ok = allowed( 'marketing' );
		if ( ! ( ( ga4 && stats ) || ( ads && ads_ok ) ) ) {
			return false;
		}
		var load = ( ga4 && cfg.ga4.load ) || ( ads && cfg.ads.load );
		if ( ! window.gtag ) {
			if ( ! load ) {
				return false;
			}
			window.dataLayer = window.dataLayer || [];
			window.gtag = function () {
				window.dataLayer.push( arguments );
			};
			// Consent Mode: denied until the visitor's choice, then their choice.
			window.gtag( 'consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied' } );
			window.gtag( 'js', new Date() );
			script( 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent( ga4 || ads.split( '/' )[ 0 ] ), 'google' );
		}
		var now = ( stats ? 's' : '' ) + ( ads_ok ? 'm' : '' );
		if ( load && google.consent !== now ) {
			google.consent = now;
			window.gtag( 'consent', 'update', {
				analytics_storage: stats ? 'granted' : 'denied',
				ad_storage: ads_ok ? 'granted' : 'denied',
				ad_user_data: ads_ok ? 'granted' : 'denied',
				ad_personalization: ads_ok ? 'granted' : 'denied'
			} );
		}
		if ( ga4 && stats && cfg.ga4.load && ! google.ga4 ) {
			google.ga4 = true;
			window.gtag( 'config', ga4 );
		}
		if ( ads && ads_ok && cfg.ads.load && ! google.ads ) {
			google.ads = true;
			window.gtag( 'config', ads.split( '/' )[ 0 ] );
		}
		return true;
	}

	function sendGoogle( ev ) {
		var params = {};
		if ( ev.items ) {
			params = {
				value: ev.value,
				currency: ev.cur,
				items: ev.items.map( function ( i ) {
					return { item_id: i.id, item_name: i.name, quantity: i.qty, price: i.price };
				} )
			};
		}
		if ( 'purchase' === ev.n ) {
			params.transaction_id = ev.id;
		}
		var ga4 = cfg.ga4 && cfg.ga4.id, ads = cfg.ads && cfg.ads.id;
		if ( ga4 && allowed( 'statistics' ) && ! fired.ga4[ ev.id ] ) {
			fired.ga4[ ev.id ] = true;
			params.send_to = ga4;
			window.gtag( 'event', NAMES.ga4[ ev.n ], params );
			told( 'ga4', ev );
		}
		// Google Ads: purchases, as the conversion of the label set.
		if ( ads && 'purchase' === ev.n && -1 !== ads.indexOf( '/' ) && allowed( 'marketing' ) && ! fired.ads[ ev.id ] ) {
			fired.ads[ ev.id ] = true;
			window.gtag( 'event', 'conversion', { send_to: ads, value: ev.value, currency: ev.cur, transaction_id: ev.id } );
			told( 'ads', ev );
		}
	}

	// TikTok pixel.
	function startTiktok() {
		var id = cfg.tiktok && cfg.tiktok.id;
		if ( ! id ) {
			return false;
		}
		if ( ! window.ttq ) {
			if ( ! cfg.tiktok.load ) {
				return false;
			}
			/* TikTok's own loader, as TikTok gives it. */
			( function ( w, d, t ) {
				w.TiktokAnalyticsObject = t;
				var ttq = w[ t ] = w[ t ] || [];
				ttq.methods = [ 'page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie', 'holdConsent', 'revokeConsent', 'grantConsent' ];
				ttq.setAndDefer = function ( o, e ) {
					o[ e ] = function () {
						o.push( [ e ].concat( Array.prototype.slice.call( arguments, 0 ) ) );
					};
				};
				for ( var i = 0; i < ttq.methods.length; i++ ) {
					ttq.setAndDefer( ttq, ttq.methods[ i ] );
				}
				ttq.instance = function ( k ) {
					var e = ttq._i[ k ] || [];
					for ( var n = 0; n < ttq.methods.length; n++ ) {
						ttq.setAndDefer( e, ttq.methods[ n ] );
					}
					return e;
				};
				ttq.load = function ( e, n ) {
					var r = 'https://analytics.tiktok.com/i18n/pixel/events.js';
					ttq._i = ttq._i || {};
					ttq._i[ e ] = [];
					ttq._i[ e ]._u = r;
					ttq._t = ttq._t || {};
					ttq._t[ e ] = +new Date();
					ttq._o = ttq._o || {};
					ttq._o[ e ] = n || {};
					var s = d.createElement( 'script' );
					s.type = 'text/javascript';
					s.async = true;
					s.onload = function () {
						loaded.tiktok = true;
					};
					s.src = r + '?sdkid=' + e + '&lib=' + t;
					var f = d.getElementsByTagName( 'script' )[ 0 ];
					f.parentNode.insertBefore( s, f );
				};
			}( window, document, 'ttq' ) );
		}
		if ( cfg.tiktok.load ) {
			window.ttq.load( id );
			window.ttq.instance( id ).page();
		}
		return true;
	}

	function sendTiktok( ev ) {
		var data = {};
		if ( ev.items ) {
			data = {
				value: ev.value,
				currency: ev.cur,
				content_type: 'product',
				contents: ev.items.map( function ( i ) {
					return { content_id: i.id, content_name: i.name, quantity: i.qty, price: i.price };
				} )
			};
		}
		var to = 'function' === typeof window.ttq.instance ? window.ttq.instance( cfg.tiktok.id ) : window.ttq;
		to.track( NAMES.tiktok[ ev.n ], data, { event_id: ev.id } );
	}

	var platforms = {
		meta: { need: 'marketing', start: startMeta, send: sendMeta },
		google: { need: null, start: startGoogle, send: sendGoogle },
		tiktok: { need: 'marketing', start: startTiktok, send: sendTiktok }
	};

	// Starts each platform the visitor allows, then sends what is waiting.
	function run() {
		Object.keys( platforms ).forEach( function ( key ) {
			var p = platforms[ key ];
			if ( p.need && ! allowed( p.need ) ) {
				return;
			}
			if ( ! started[ key ] ) {
				started[ key ] = !! p.start();
			} else if ( 'google' === key ) {
				p.start(); // A new choice may allow Analytics or Ads now.
			}
			if ( ! started[ key ] ) {
				return;
			}
			queue.forEach( function ( ev ) {
				if ( 'google' === key ) {
					p.send( ev );
					return;
				}
				if ( fired[ key ][ ev.id ] ) {
					return;
				}
				fired[ key ][ ev.id ] = true;
				try {
					p.send( ev );
					told( key, ev );
				} catch ( e ) {}
			} );
		} );
	}

	// An order bump ticked: added to the cart.
	document.addEventListener( 'change', function ( event ) {
		var input = event.target;
		if ( ! input || ! input.classList || ! input.classList.contains( 'alfn-bump__tick' ) || ! input.checked ) {
			return;
		}
		var box = input.closest( '[data-alfn-bump]' );
		var key = input.getAttribute( 'data-key' ) || ( box ? box.getAttribute( 'data-key' ) : '' ) || 'main';
		var bump = cfg.bumps && cfg.bumps[ key ];
		if ( ! bump ) {
			return;
		}
		var ev = JSON.parse( JSON.stringify( bump ) );
		ev.id = 'add-' + key + '-' + Date.now();
		queue.push( ev );
		run();
	} );

	document.addEventListener( 'wp_listen_for_consent_change', run );
	document.addEventListener( 'wp_consent_type_defined', run );
	document.addEventListener( 'al-consent', run );
	document.addEventListener( 'alfn-consent', run );
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', run );
	} else {
		run();
	}
	window.addEventListener( 'load', run );
}() );
