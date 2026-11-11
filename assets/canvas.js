/**
 * Aluleth Funnels: the canvas (select, drag or move steps with the keyboard,
 * arrows redrawn, positions saved), product search in checkout panels, and
 * confirmation before deleting.
 */
( function () {
	'use strict';

	var cfg = window.alfnCanvas || { text: {} };
	var T = cfg.text || {};

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json();
		} );
	}

	// Delete buttons ask first.
	document.querySelectorAll( 'form[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( T.confirm ) ) {
				e.preventDefault();
			}
		} );
	} );

	// The funnel's tracking dropdown stays inside the screen, however many buttons come before it.
	document.querySelectorAll( '.alfn-ftr' ).forEach( function ( d ) {
		d.addEventListener( 'toggle', function () {
			var panel = d.querySelector( '.alfn-ftr-panel' );
			if ( ! d.open || ! panel ) {
				return;
			}
			panel.style.right = '';
			var area = document.getElementById( 'wpbody-content' ) || document.body;
			var min = area.getBoundingClientRect().left + 8;
			var left = panel.getBoundingClientRect().left;
			if ( left < min ) {
				panel.style.right = ( left - min ) + 'px';
			}
		} );
	} );

	var board = document.querySelector( '.alfn-board' );
	if ( board ) {
		initBoard( board );
	}
	document.querySelectorAll( '.alfn-products, .alfn-bump-product, .alfn-offer-product' ).forEach( initProducts );

	function initBoard( board ) {
		var data = JSON.parse( board.getAttribute( 'data-funnel' ) || '{}' );
		var box = board.closest( '.alfn-canvas-box' );
		var stage = board.querySelector( '.alfn-stage' );
		var svg = board.querySelector( '.alfn-edges' );
		var live = document.querySelector( '.alfn-live-msg' );
		var tools = box.querySelector( '.alfn-tools' );
		var pct = box.querySelector( '.alfn-zoom-pct' );
		var undoBtn = box.querySelector( '[data-undo]' );
		var map = box.querySelector( '.alfn-map' );
		var palette = box.querySelector( '.alfn-palette' );
		var mapIn = map ? map.querySelector( '.alfn-map-in' ) : null;
		var mapView = map ? map.querySelector( '.alfn-map-view' ) : null;
		var nodes = {};
		var labels = board.querySelectorAll( '.alfn-edge' );
		var scale = 1;
		var off = { x: 0, y: 0 };
		var saveTimer = null;
		var work = box.closest( '.alfn-work' );
		var panels = work ? work.querySelector( '.alfn-panels' ) : null;
		var history = [];
		board.querySelectorAll( '.alfn-node' ).forEach( function ( el ) {
			nodes[ el.getAttribute( 'data-id' ) ] = el;
		} );
		board.classList.add( 'is-js' );
		box.classList.add( 'is-js' );
		// The scaled canvas keeps a scroll area of its scaled size.
		var sizer = document.createElement( 'div' );
		sizer.className = 'alfn-sizer';
		stage.parentNode.insertBefore( sizer, stage );
		sizer.appendChild( stage );
		stage.style.transformOrigin = '0 0';
		if ( tools ) {
			tools.hidden = false;
		}
		if ( map ) {
			map.hidden = false;
		}

		function pos( el ) {
			return { x: parseInt( el.style.left, 10 ) || 0, y: parseInt( el.style.top, 10 ) || 0 };
		}

		function arrow( a, b ) {
			var x1 = a.x + data.w, y1 = a.y + data.port, x2 = b.x - 8, y2 = b.y + data.port;
			if ( x2 < x1 + 20 ) {
				var down = Math.max( y1, y2 ) + data.h - data.port + 40;
				return 'M' + x1 + ' ' + y1 + ' C' + ( x1 + 60 ) + ' ' + y1 + ' ' + ( x1 + 60 ) + ' ' + down + ' ' + Math.round( ( x1 + x2 ) / 2 ) + ' ' + down + ' S' + ( x2 - 60 ) + ' ' + y2 + ' ' + x2 + ' ' + y2;
			}
			var dx = Math.max( 40, Math.abs( x2 - x1 ) / 2 );
			return 'M' + x1 + ' ' + y1 + ' C' + ( x1 + dx ) + ' ' + y1 + ' ' + ( x2 - dx ) + ' ' + y2 + ' ' + x2 + ' ' + y2;
		}

		function middle( a, b ) {
			var x1 = a.x + data.w, x2 = b.x;
			if ( x2 < x1 + 20 ) {
				return { x: Math.round( ( x1 + x2 ) / 2 ), y: Math.max( a.y, b.y ) + data.h + 40 };
			}
			return { x: Math.round( ( x1 + x2 ) / 2 ), y: Math.round( ( a.y + b.y ) / 2 + data.port ) };
		}

		function redraw() {
			var w = 1100, h = 640;
			Object.keys( nodes ).forEach( function ( id ) {
				var p = pos( nodes[ id ] );
				w = Math.max( w, p.x + data.w + 160 );
				h = Math.max( h, p.y + data.h + 140 );
			} );
			stage.style.width = w + 'px';
			stage.style.height = h + 'px';
			sizer.style.width = Math.ceil( w * scale + Math.max( 0, off.x ) ) + 'px';
			sizer.style.height = Math.ceil( h * scale + Math.max( 0, off.y ) ) + 'px';
			stage.style.transform = 'translate(' + off.x + 'px,' + off.y + 'px) scale(' + scale + ')';
			svg.setAttribute( 'width', w );
			svg.setAttribute( 'height', h );
			svg.querySelectorAll( 'path[data-from]' ).forEach( function ( path ) {
				var a = nodes[ path.getAttribute( 'data-from' ) ], b = nodes[ path.getAttribute( 'data-to' ) ];
				if ( a && b ) {
					path.setAttribute( 'd', arrow( pos( a ), pos( b ) ) );
				}
			} );
			labels.forEach( function ( label ) {
				var a = nodes[ label.getAttribute( 'data-from' ) ], b = nodes[ label.getAttribute( 'data-to' ) ];
				if ( a && b ) {
					var m = middle( pos( a ), pos( b ) );
					label.style.left = m.x + 'px';
					label.style.top = m.y + 'px';
				}
			} );
			drawMap();
		}

		function snapshot() {
			var out = {};
			Object.keys( nodes ).forEach( function ( id ) {
				out[ id ] = pos( nodes[ id ] );
			} );
			return out;
		}

		function remember() {
			history.push( snapshot() );
			if ( history.length > 30 ) {
				history.shift();
			}
			if ( undoBtn ) {
				undoBtn.disabled = false;
			}
		}

		function apply( positions ) {
			Object.keys( positions ).forEach( function ( id ) {
				if ( nodes[ id ] ) {
					nodes[ id ].style.left = Math.max( 0, positions[ id ].x ) + 'px';
					nodes[ id ].style.top = Math.max( 0, positions[ id ].y ) + 'px';
				}
			} );
			redraw();
			save();
		}

		function save() {
			clearTimeout( saveTimer );
			saveTimer = setTimeout( function () {
				post( 'aluleth_funnels_layout', { funnel: data.funnel, nodes: JSON.stringify( snapshot() ) } ).then( function ( r ) {
					if ( ! r || ! r.success ) {
						say( T.notSaved );
					}
				} ).catch( function () {
					say( T.notSaved );
				} );
			}, 400 );
		}

		function say( text ) {
			if ( live ) {
				live.textContent = '';
				setTimeout( function () {
					live.textContent = text;
				}, 50 );
			}
		}

		function select( id ) {
			Object.keys( nodes ).forEach( function ( k ) {
				var on = k === String( id );
				var link = nodes[ k ].querySelector( '.alfn-node-open' );
				nodes[ k ].classList.toggle( 'is-selected', on );
				if ( link ) {
					if ( on ) {
						link.setAttribute( 'aria-current', 'true' );
					} else {
						link.removeAttribute( 'aria-current' );
					}
				}
			} );
			document.querySelectorAll( '.alfn-panel' ).forEach( function ( p ) {
				p.hidden = p.getAttribute( 'data-step' ) !== String( id );
			} );
			if ( panels ) {
				panels.classList.add( 'is-open' );
			}
			document.querySelectorAll( '.alfn-after' ).forEach( function ( input ) {
				input.value = id;
			} );
			try {
				var url = new URL( window.location.href );
				url.searchParams.set( 'step', id );
				url.searchParams.delete( 'done' );
				url.searchParams.delete( 'error' );
				window.history.replaceState( null, '', url.toString() );
			} catch ( e ) {}
		}

		Object.keys( nodes ).forEach( function ( id ) {
			var el = nodes[ id ];
			var link = el.querySelector( '.alfn-node-open' );
			var start = null, moved = false;
			el.querySelectorAll( 'a' ).forEach( function ( a ) {
				// Links are draggable by default: the browser's own drag would stop ours.
				a.setAttribute( 'draggable', 'false' );
			} );
			el.addEventListener( 'dragstart', function ( e ) {
				e.preventDefault();
			} );

			if ( link ) {
				link.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					if ( moved ) {
						moved = false;
						return;
					}
					select( id );
					var panel = document.getElementById( 'alfn-panel-' + id );
					var title = panel ? panel.querySelector( '.alfn-panel-title' ) : null;
					if ( title ) {
						// The settings come after the canvas: take keyboard users there.
						title.setAttribute( 'tabindex', '-1' );
						title.focus( { preventScroll: true } );
					}
					if ( panel && window.matchMedia( '(max-width: 1180px)' ).matches ) {
						panel.scrollIntoView( { behavior: 'smooth', block: 'start' } );
					}
				} );
			}

			el.addEventListener( 'pointerdown', function ( e ) {
				if ( e.button !== 0 || e.target.closest( '.alfn-node-actions' ) ) {
					return;
				}
				var p = pos( el );
				start = { mx: e.clientX, my: e.clientY, x: p.x, y: p.y, id: e.pointerId, before: snapshot() };
				moved = false;
			} );
			el.addEventListener( 'pointermove', function ( e ) {
				if ( ! start || e.pointerId !== start.id ) {
					return;
				}
				var dx = ( e.clientX - start.mx ) / scale, dy = ( e.clientY - start.my ) / scale;
				if ( ! moved && Math.abs( dx ) + Math.abs( dy ) < 5 ) {
					return;
				}
				if ( ! moved ) {
					moved = true;
					history.push( start.before );
					if ( undoBtn ) {
						undoBtn.disabled = false;
					}
					el.setPointerCapture( e.pointerId );
					el.classList.add( 'is-dragging' );
				}
				el.style.left = Math.max( 0, Math.round( start.x + dx ) ) + 'px';
				el.style.top = Math.max( 0, Math.round( start.y + dy ) ) + 'px';
				redraw();
			} );
			function end() {
				if ( start && moved ) {
					el.classList.remove( 'is-dragging' );
					save();
					// The click that ends a drag is skipped; later ones are not.
					setTimeout( function () {
						moved = false;
					}, 0 );
				}
				start = null;
			}
			el.addEventListener( 'pointerup', end );
			el.addEventListener( 'pointercancel', end );

			( link || el ).addEventListener( 'keydown', function ( e ) {
				var step = e.shiftKey ? 40 : 10, p = pos( el ), key = e.key;
				if ( [ 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown' ].indexOf( key ) < 0 ) {
					return;
				}
				e.preventDefault();
				remember();
				if ( key === 'ArrowLeft' ) {
					p.x -= step;
				} else if ( key === 'ArrowRight' ) {
					p.x += step;
				} else if ( key === 'ArrowUp' ) {
					p.y -= step;
				} else {
					p.y += step;
				}
				el.style.left = Math.max( 0, p.x ) + 'px';
				el.style.top = Math.max( 0, p.y ) + 'px';
				redraw();
				save();
				say( T.moved );
			} );
		} );

		function zoom( z ) {
			scale = Math.round( Math.max( 0.3, Math.min( 1.5, z ) ) * 100 ) / 100;
			if ( pct ) {
				pct.textContent = Math.round( scale * 100 ) + '%';
			}
			redraw();
		}
		// Fit: every step in view, right of the list of steps you can add.
		function fit() {
			var ids = Object.keys( nodes );
			var left = palette && getComputedStyle( palette ).position === 'absolute' ? palette.offsetWidth + 40 : 24;
			if ( ! ids.length ) {
				off = { x: 0, y: 0 };
				zoom( 1 );
				return;
			}
			var minX = Infinity, minY = Infinity, maxX = 0, maxY = 0;
			ids.forEach( function ( id ) {
				var p = pos( nodes[ id ] );
				minX = Math.min( minX, p.x );
				minY = Math.min( minY, p.y );
				maxX = Math.max( maxX, p.x + data.w );
				maxY = Math.max( maxY, p.y + data.h );
			} );
			var zx = ( board.clientWidth - left - 40 ) / Math.max( maxX - minX, 1 ), zy = ( board.clientHeight - 90 ) / Math.max( maxY - minY + 60, 1 );
			var k = Math.max( 0.5, Math.min( 1, Math.min( zx, zy ) ) );
			off = { x: Math.max( 0, Math.round( left - minX * k ) ), y: Math.max( 0, Math.round( 40 - minY * k ) ) };
			zoom( k );
			board.scrollLeft = 0;
			board.scrollTop = 0;
		}
		function tidy() {
			remember();
			var out = {}, x = data.startX || 250;
			( data.path || [] ).forEach( function ( id ) {
				if ( nodes[ id ] ) {
					out[ id ] = { x: x, y: data.startY || 120 };
					x += data.gap;
				}
			} );
			Object.keys( nodes ).forEach( function ( id ) {
				if ( ! out[ id ] ) {
					out[ id ] = { x: x, y: data.startY || 120 };
					x += data.gap;
				}
			} );
			apply( out );
			say( T.tidied );
		}
		function undo() {
			var last = history.pop();
			if ( last ) {
				apply( last );
				say( T.undone );
			}
			if ( undoBtn ) {
				undoBtn.disabled = ! history.length;
			}
		}
		if ( tools ) {
			tools.addEventListener( 'click', function ( e ) {
				var b = e.target.closest( 'button' );
				if ( ! b ) {
					return;
				}
				if ( b.hasAttribute( 'data-tidy' ) ) {
					tidy();
				} else if ( b.hasAttribute( 'data-undo' ) ) {
					undo();
				} else if ( b.hasAttribute( 'data-zoom' ) ) {
					var d = parseInt( b.getAttribute( 'data-zoom' ), 10 );
					if ( d === 0 ) {
						fit();
					} else {
						zoom( scale + d * 0.1 );
					}
				}
			} );
		}

		// The map of the funnel: the steps, and the part of the canvas you see.
		function drawMap() {
			if ( ! mapIn ) {
				return;
			}
			var w = parseInt( stage.style.width, 10 ) || 1, h = parseInt( stage.style.height, 10 ) || 1;
			var k = Math.min( map.clientWidth / w, map.clientHeight / h );
			mapIn.innerHTML = '';
			Object.keys( nodes ).forEach( function ( id ) {
				var p = pos( nodes[ id ] ), r = document.createElement( 'span' );
				var band = nodes[ id ].querySelector( '.alfn-node-band' );
				r.style.left = Math.round( p.x * k ) + 'px';
				r.style.top = Math.round( p.y * k ) + 'px';
				r.style.width = Math.max( 4, Math.round( data.w * k ) ) + 'px';
				r.style.height = Math.max( 4, Math.round( data.h * k ) ) + 'px';
				r.style.background = band ? band.style.backgroundColor : '#6b7280';
				mapIn.appendChild( r );
			} );
			mapView.style.left = Math.max( 0, Math.round( ( board.scrollLeft - off.x ) / scale * k ) ) + 'px';
			mapView.style.top = Math.max( 0, Math.round( ( board.scrollTop - off.y ) / scale * k ) ) + 'px';
			mapView.style.width = Math.round( Math.min( w, board.clientWidth / scale ) * k ) + 'px';
			mapView.style.height = Math.round( Math.min( h, board.clientHeight / scale ) * k ) + 'px';
		}
		if ( map ) {
			board.addEventListener( 'scroll', drawMap );
			map.addEventListener( 'click', function ( e ) {
				var w = parseInt( stage.style.width, 10 ) || 1, h = parseInt( stage.style.height, 10 ) || 1;
				var k = Math.min( map.clientWidth / w, map.clientHeight / h ), rect = map.getBoundingClientRect();
				board.scrollLeft = ( e.clientX - rect.left ) / k * scale + off.x - board.clientWidth / 2;
				board.scrollTop = ( e.clientY - rect.top ) / k * scale + off.y - board.clientHeight / 2;
			} );
		}

		// A step dragged from the list onto the canvas is added where it is dropped.
		box.querySelectorAll( '.alfn-add' ).forEach( function ( btn ) {
			var start = null, ghost = null;
			function move( e ) {
				if ( ! start || e.pointerId !== start.id ) {
					return;
				}
				if ( ! ghost && Math.abs( e.clientX - start.x ) + Math.abs( e.clientY - start.y ) > 6 ) {
					ghost = btn.cloneNode( true );
					ghost.className += ' alfn-ghost';
					ghost.setAttribute( 'aria-hidden', 'true' );
					document.body.appendChild( ghost );
				}
				if ( ghost ) {
					e.preventDefault();
					ghost.style.left = e.clientX + 8 + 'px';
					ghost.style.top = e.clientY + 8 + 'px';
				}
			}
			function drop( e ) {
				if ( ! start || e.pointerId !== start.id ) {
					return;
				}
				document.removeEventListener( 'pointermove', move );
				document.removeEventListener( 'pointerup', drop );
				document.removeEventListener( 'pointercancel', drop );
				var was = ghost;
				start = null;
				ghost = null;
				if ( ! was ) {
					return;
				}
				was.remove();
				// The click that follows a drag does not add the step after the selected one.
				var stop = function ( ev ) {
					ev.preventDefault();
					ev.stopPropagation();
				};
				window.addEventListener( 'click', stop, true );
				setTimeout( function () {
					window.removeEventListener( 'click', stop, true );
				}, 0 );
				var r = board.getBoundingClientRect();
				var inside = e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom;
				var over = document.elementFromPoint( e.clientX, e.clientY );
				// Dropped back on the list, the tools or the map: nothing is added.
				if ( ! inside || e.type === 'pointercancel' || ( over && over.closest( '.alfn-palette, .alfn-tools, .alfn-map, .alfn-panels' ) ) ) {
					return;
				}
				var form = btn.closest( 'form' );
				form.querySelector( '.alfn-drop-x' ).value = Math.max( 0, Math.round( ( e.clientX - r.left + board.scrollLeft - off.x ) / scale - data.w / 2 ) );
				form.querySelector( '.alfn-drop-y' ).value = Math.max( 0, Math.round( ( e.clientY - r.top + board.scrollTop - off.y ) / scale - 40 ) );
				say( T.adding );
				form.submit();
			}
			btn.addEventListener( 'pointerdown', function ( e ) {
				if ( e.button !== 0 || ! palette || getComputedStyle( palette ).position !== 'absolute' ) {
					return;
				}
				start = { x: e.clientX, y: e.clientY, id: e.pointerId };
				document.addEventListener( 'pointermove', move );
				document.addEventListener( 'pointerup', drop );
				document.addEventListener( 'pointercancel', drop );
			} );
		} );

		// One "add a step" menu open at a time.
		board.querySelectorAll( '.alfn-edge-add' ).forEach( function ( d ) {
			d.addEventListener( 'toggle', function () {
				if ( d.open ) {
					board.querySelectorAll( '.alfn-edge-add[open]' ).forEach( function ( o ) {
						if ( o !== d ) {
							o.open = false;
						}
					} );
				}
			} );
		} );

		// Step settings open beside the canvas, over it, and close again.
		if ( work && panels ) {
			work.classList.add( 'is-js' );
			var asked = false;
			try {
				asked = new URL( window.location.href ).searchParams.has( 'step' );
			} catch ( e ) {}
			if ( asked ) {
				panels.classList.add( 'is-open' );
			}
			panels.querySelectorAll( '.alfn-panel' ).forEach( function ( p ) {
				var close = document.createElement( 'button' );
				close.type = 'button';
				close.className = 'alfn-panel-close';
				close.setAttribute( 'aria-label', T.close );
				close.textContent = '×';
				close.addEventListener( 'click', function () {
					panels.classList.remove( 'is-open' );
					var node = nodes[ p.getAttribute( 'data-step' ) ];
					var link = node ? node.querySelector( '.alfn-node-open' ) : null;
					if ( link ) {
						link.focus();
					}
				} );
				p.insertBefore( close, p.firstChild );
			} );
			document.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Escape' && panels.classList.contains( 'is-open' ) && panels.contains( document.activeElement ) ) {
					panels.querySelector( '.alfn-panel:not([hidden]) .alfn-panel-close' ).click();
				}
			} );
		}
		// Escape also closes an open "add a step" menu.
		board.addEventListener( 'keydown', function ( e ) {
			var open = e.target.closest ? e.target.closest( '.alfn-edge-add[open]' ) : null;
			if ( e.key === 'Escape' && open ) {
				open.open = false;
				open.querySelector( 'summary' ).focus();
			}
		} );

		redraw();
		fit();
	}

	function initProducts( box ) {
		var search = box.querySelector( '.alfn-search' );
		var input = box.querySelector( '.alfn-search-input' );
		var results = box.querySelector( '.alfn-results' );
		var lines = box.querySelector( '.alfn-lines' );
		var holder = box.closest( '[data-funnel]' );
		var funnel = holder ? holder.getAttribute( 'data-funnel' ) : '';
		// Bump and one-click offer: one product, set in the ID field.
		var single = box.querySelector( 'input[name="bump[product]"], input[data-alfn-single]' );
		var singleName = box.querySelector( '.alfn-bump-name, .alfn-single-name' );
		var count = box.querySelector( '.alfn-results-count' );
		var timer = null;
		if ( ! search || ! input ) {
			return;
		}
		search.hidden = false;
		box.querySelectorAll( '.alfn-line-remove' ).forEach( function ( b ) {
			b.hidden = false;
		} );
		( lines || box ).addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '.alfn-line-remove' );
			if ( b ) {
				b.closest( 'li' ).remove();
				input.focus();
			}
		} );

		function addLine( item ) {
			if ( single ) {
				single.value = item.id;
				if ( singleName ) {
					singleName.textContent = item.label + ' · ' + item.text;
				}
				return;
			}
			var li = document.createElement( 'li' );
			li.className = 'alfn-line';
			var hidden = document.createElement( 'input' );
			hidden.type = 'hidden';
			hidden.name = 'product[]';
			hidden.value = item.id;
			var name = document.createElement( 'span' );
			name.className = 'alfn-line-name';
			name.textContent = item.label + ' · ' + item.text;
			var qty = document.createElement( 'input' );
			qty.type = 'number';
			qty.name = 'qty[]';
			qty.value = '1';
			qty.min = '1';
			qty.max = '99';
			qty.className = 'small-text';
			qty.setAttribute( 'aria-label', T.qty );
			var rm = document.createElement( 'button' );
			rm.type = 'button';
			rm.className = 'al-button al-button--ghost alfn-line-remove';
			rm.textContent = T.remove;
			li.appendChild( hidden );
			li.appendChild( name );
			li.appendChild( qty );
			li.appendChild( rm );
			lines.appendChild( li );
		}

		function show( items ) {
			results.innerHTML = '';
			if ( count ) {
				count.textContent = ( T.found || '%d' ).replace( '%d', items.length );
			}
			if ( ! items.length ) {
				var none = document.createElement( 'li' );
				none.className = 'alfn-result-none';
				none.textContent = T.none;
				results.appendChild( none );
				return;
			}
			items.forEach( function ( item ) {
				var li = document.createElement( 'li' );
				var b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'alfn-result';
				b.textContent = item.label + ' · ' + item.text;
				b.addEventListener( 'click', function () {
					addLine( item );
					results.innerHTML = '';
					input.value = '';
					input.focus();
				} );
				li.appendChild( b );
				results.appendChild( li );
			} );
		}

		input.addEventListener( 'input', function () {
			clearTimeout( timer );
			var term = input.value.trim();
			if ( term.length < 2 ) {
				results.innerHTML = '';
				return;
			}
			timer = setTimeout( function () {
				results.innerHTML = '';
				var wait = document.createElement( 'li' );
				wait.className = 'alfn-result-none';
				wait.textContent = T.searching;
				results.appendChild( wait );
				post( 'aluleth_funnels_products', { funnel: funnel, term: term } ).then( function ( r ) {
					show( r && r.success ? r.data.items : [] );
				} ).catch( function () {
					show( [] );
				} );
			}, 250 );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			// Enter in the search adds the first result instead of saving the form.
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				var first = results.querySelector( '.alfn-result' );
				if ( first ) {
					first.click();
				}
			}
		} );
	}

	// Template library: filters apply as they change; the search filters the cards as you type.
	var filters = document.querySelector( 'form[data-alfn-autosubmit]' );
	if ( filters ) {
		// A click or tap shows the result at once; with the keyboard, the Show button does.
		var byPointer = false;
		filters.addEventListener( 'pointerdown', function () {
			byPointer = true;
		} );
		filters.addEventListener( 'keydown', function () {
			byPointer = false;
		} );
		filters.addEventListener( 'change', function ( e ) {
			if ( e.target.name !== 'q' && byPointer ) {
				filters.submit();
			}
		} );
		var q = filters.querySelector( 'input[name="q"]' );
		var cards = document.querySelectorAll( '.alfn-lib-grid .alfn-tpl[data-text]' );
		if ( q ) {
			q.addEventListener( 'input', function () {
				var term = q.value.trim().toLowerCase();
				cards.forEach( function ( c ) {
					c.hidden = term !== '' && c.getAttribute( 'data-text' ).indexOf( term ) < 0;
				} );
			} );
		}
	}

	// Template preview: screen sizes, pages and colours without reloading.
	var pv = document.querySelector( '.alfn-pv' );
	if ( pv ) {
		initPreview( pv );
	}

	function initPreview( pv ) {
		var frame = pv.querySelector( 'iframe' );
		var screen = pv.querySelector( '.alfn-pv-screen' );
		var stage = pv.querySelector( '.alfn-pv-stage' );
		var form = pv.querySelector( '.alfn-pv-choose' );
		var importForm = pv.querySelector( '.alfn-pv-import-form' );
		var widths = { desktop: 1280, tablet: 820, phone: 390 };
		var refresh = form.querySelector( '.alfn-pv-refresh' );
		pv.classList.add( 'is-js' );
		function fitFrame() {
			var device = pv.getAttribute( 'data-device' ) || 'desktop';
			var w = widths[ device ] || 1280;
			var room = stage.clientWidth - 24;
			var k = Math.min( 1, room / w );
			var h = Math.max( 500, Math.round( ( stage.clientHeight - 24 ) / k ) );
			frame.style.width = w + 'px';
			frame.style.height = h + 'px';
			frame.style.transform = 'scale(' + k + ')';
			screen.style.width = Math.round( w * k ) + 'px';
			screen.style.height = Math.round( h * k ) + 'px';
		}
		function frameUrl( changes ) {
			var url = new URL( frame.src, window.location.href );
			Object.keys( changes ).forEach( function ( k ) {
				url.searchParams.set( k, changes[ k ] );
			} );
			return url.toString();
		}
		function setField( f, name, value ) {
			var input = f ? f.querySelector( 'input[type="hidden"][name="' + name + '"]' ) : null;
			if ( input ) {
				input.value = value;
			}
		}
		pv.querySelectorAll( '.alfn-pv-devices a' ).forEach( function ( a ) {
			a.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				pv.setAttribute( 'data-device', a.getAttribute( 'data-device' ) );
				pv.querySelectorAll( '.alfn-pv-devices a' ).forEach( function ( o ) {
					if ( o === a ) {
						o.setAttribute( 'aria-current', 'true' );
					} else {
						o.removeAttribute( 'aria-current' );
					}
				} );
				setField( form, 'device', a.getAttribute( 'data-device' ) );
				fitFrame();
			} );
		} );
		pv.querySelectorAll( '.alfn-pv-steps a' ).forEach( function ( a ) {
			a.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				frame.src = frameUrl( { step: a.getAttribute( 'data-step' ) } );
				pv.querySelectorAll( '.alfn-pv-steps a' ).forEach( function ( o ) {
					if ( o === a ) {
						o.setAttribute( 'aria-current', 'page' );
					} else {
						o.removeAttribute( 'aria-current' );
					}
				} );
				setField( form, 'step', a.getAttribute( 'data-step' ) );
			} );
		} );
		form.addEventListener( 'change', function ( e ) {
			if ( e.target.name === 'builder' ) {
				form.submit();
				return;
			}
			if ( e.target.name === 'palette' || e.target.name === 'fonts' ) {
				var pal = form.querySelector( 'input[name="palette"]:checked' );
				var fonts = form.querySelector( 'select[name="fonts"]' );
				frame.src = frameUrl( { palette: pal ? pal.value : '', fonts: fonts ? fonts.value : '' } );
				setField( importForm, 'palette', pal ? pal.value : '' );
				setField( importForm, 'fonts', fonts ? fonts.value : '' );
				form.querySelectorAll( '.alfn-pv-color' ).forEach( function ( l ) {
					l.classList.toggle( 'is-on', l.contains( pal ) );
				} );
			}
		} );
		if ( refresh ) {
			refresh.hidden = true;
		}
		window.addEventListener( 'resize', fitFrame );
		fitFrame();
	}
}() );
