/* DadsFam Login Security — Ask the Brain: plain-English questions, answered by the plugin itself. */
( function () {
	'use strict';
	var cfg = window.dflsAssistant;
	var SVGNS = 'http://www.w3.org/2000/svg';
	if ( ! cfg ) {
		return;
	}

	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( text !== undefined && text !== null ) {
			e.textContent = text;
		}
		return e;
	}

	function svg( tag, attrs ) {
		var n = document.createElementNS( SVGNS, tag );
		Object.keys( attrs ).forEach( function ( k ) {
			n.setAttribute( k, attrs[ k ] );
		} );
		return n;
	}

	/* A small animated line chart from a list of numbers. */
	function spark( data ) {
		var vals = ( data && data.values ) || [];
		var w = 300;
		var h = 58;
		var p = 4;
		var max;
		var pts;
		var line;
		var fig;
		var s;
		if ( vals.length < 2 ) {
			return null;
		}
		max = Math.max.apply( null, vals.concat( [ 1 ] ) );
		pts = vals.map( function ( v, i ) {
			return [ p + ( i * ( w - ( 2 * p ) ) / ( vals.length - 1 ) ), h - p - ( ( v / max ) * ( h - ( 2 * p ) ) ) ];
		} );
		line = pts.map( function ( q ) {
			return q[ 0 ].toFixed( 1 ) + ',' + q[ 1 ].toFixed( 1 );
		} ).join( ' ' );
		fig = el( 'figure', 'dfls-spark' );
		s = svg( 'svg', { viewBox: '0 0 ' + w + ' ' + h, role: 'img', 'aria-label': data.label || '' } );
		s.appendChild( svg( 'polygon', { points: p + ',' + ( h - p ) + ' ' + line + ' ' + ( w - p ) + ',' + ( h - p ), 'class': 'dfls-spark-area' } ) );
		s.appendChild( svg( 'polyline', { points: line, 'class': 'dfls-spark-line' } ) );
		s.appendChild( svg( 'circle', { cx: pts[ pts.length - 1 ][ 0 ], cy: pts[ pts.length - 1 ][ 1 ], r: 3.2, 'class': 'dfls-spark-dot' } ) );
		fig.appendChild( s );
		if ( data.label ) {
			fig.appendChild( el( 'figcaption', null, data.label ) );
		}
		return fig;
	}

	/* The Login Security mark in flat colours, as the Brain's face (PHP draws the full-colour one). */
	var SHIELD = 'M32 4.5C39 8.2 46 10.2 53 10.8V29C53 43.2 44 53.6 32 59.5C20 53.6 11 43.2 11 29V10.8C18 10.2 25 8.2 32 4.5Z';
	var KEYHOLE = 'M30.6 32.42A5.6 5.6 0 1 1 33.4 32.42L35.4 41.5Q32 43 28.6 41.5Z';
	var NODES = [ [ 21, 19, 2.3 ], [ 43, 19, 2.3 ], [ 17, 33, 2.1 ], [ 47, 33, 2.1 ], [ 32, 12.6, 2 ] ];
	var LINKS = [ 'M21 19L28.4 24.2', 'M43 19L35.6 24.2', 'M17 33L26.6 28.6', 'M47 33L37.4 28.6', 'M32 12.6V21.3' ];

	function avatar() {
		var wrap = el( 'span', 'dfls-msg-avatar' );
		var m = svg( 'svg', { 'class': 'dfls-mark is-flat', viewBox: '0 0 64 64', width: '30', height: '30', 'aria-hidden': 'true', focusable: 'false' } );
		var links = svg( 'g', { 'class': 'dfm-links', fill: 'none', stroke: '#8ec8ff', 'stroke-width': '1.5', 'stroke-linecap': 'round' } );
		var nodes = svg( 'g', { 'class': 'dfm-nodes', fill: '#cfe7ff' } );
		m.appendChild( svg( 'path', { 'class': 'dfm-body', d: SHIELD, fill: '#13305d' } ) );
		LINKS.forEach( function ( d ) {
			links.appendChild( svg( 'path', { 'class': 'dfm-link', d: d } ) );
		} );
		m.appendChild( links );
		NODES.forEach( function ( n, i ) {
			nodes.appendChild( svg( 'circle', { 'class': 'dfm-node dfm-n' + ( i + 1 ), cx: n[ 0 ], cy: n[ 1 ], r: n[ 2 ] } ) );
		} );
		m.appendChild( nodes );
		m.appendChild( svg( 'circle', { 'class': 'dfm-halo', cx: '32', cy: '27', r: '7.4', fill: 'none', stroke: '#fbbf24', 'stroke-width': '1.3' } ) );
		m.appendChild( svg( 'path', { 'class': 'dfm-key', d: KEYHOLE, fill: '#fbbf24' } ) );
		m.appendChild( svg( 'circle', { 'class': 'dfm-core', cx: '32', cy: '27', r: '2.3', fill: '#fffbeb' } ) );
		m.appendChild( svg( 'path', { 'class': 'dfm-rim', d: SHIELD, fill: 'none', stroke: '#5aa2ff', 'stroke-width': '2.8', 'stroke-linejoin': 'round', pathLength: '100' } ) );
		wrap.appendChild( m );
		return wrap;
	}

	function stats( list ) {
		var wrap = el( 'div', 'dfls-msg-stats' );
		list.forEach( function ( st ) {
			var c = el( 'div', 'dfls-mstat is-' + ( st.tone || 'neutral' ) );
			c.appendChild( el( 'strong', null, st.value ) );
			c.appendChild( el( 'span', null, st.label ) );
			if ( st.trend ) {
				c.appendChild( el( 'em', null, st.trend ) );
			}
			wrap.appendChild( c );
		} );
		return wrap;
	}

	function safeUrl( url ) {
		return 'string' === typeof url && ( 0 === url.indexOf( cfg.admin || '\u0000' ) || /^https:\/\/plugins\.dadsfam\.co\.za\//.test( url ) );
	}

	function post( action, data ) {
		var fd = new window.FormData();
		fd.append( 'action', action );
		fd.append( 'nonce', cfg.nonce );
		Object.keys( data ).forEach( function ( k ) {
			fd.append( k, data[ k ] );
		} );
		return window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( j ) {
				if ( ! j || ! j.success ) {
					throw new Error( ( j && j.data && j.data.text ) || cfg.i18n.error );
				}
				return j.data;
			} );
	}

	/* One Ask the Brain box, with its own memory of the conversation. */
	function setup( box ) {
		var log = box.querySelector( '.dfls-ask-log' );
		var form = box.querySelector( '.dfls-ask-form' );
		var input = box.querySelector( '.dfls-ask-input' );
		var busy = false;
		var ctx = {};
		var first;
		if ( ! log || ! form || ! input ) {
			return;
		}

		function scrollDown() {
			log.scrollTop = log.scrollHeight;
		}

		function renderText( body, text ) {
			var list = null;
			String( text || '' ).split( '\n' ).forEach( function ( line ) {
				line = line.trim();
				if ( ! line ) {
					return;
				}
				if ( 0 === line.indexOf( '• ' ) ) {
					if ( ! list ) {
						list = el( 'ul' );
						body.appendChild( list );
					}
					list.appendChild( el( 'li', null, line.slice( 2 ) ) );
				} else {
					list = null;
					body.appendChild( el( 'p', null, line ) );
				}
			} );
		}

		function message( who, data ) {
			var row = el( 'div', 'dfls-msg is-' + who );
			var body = el( 'div', 'dfls-msg-body' );
			var acts;
			var chips;
			var sp;
			if ( 'brain' === who ) {
				row.appendChild( avatar() );
			}
			renderText( body, data.text );
			if ( data.stats && data.stats.length ) {
				body.appendChild( stats( data.stats ) );
			}
			sp = spark( data.spark );
			if ( sp ) {
				body.appendChild( sp );
			}
			if ( data.actions && data.actions.length ) {
				acts = el( 'div', 'dfls-msg-actions' );
				data.actions.forEach( function ( a ) {
					var b;
					if ( a.url ) {
						if ( ! safeUrl( a.url ) ) {
							return;
						}
						b = el( 'a', 'dfls-btn dfls-btn-link', a.label );
						b.setAttribute( 'href', a.url );
						if ( 0 !== a.url.indexOf( cfg.admin ) ) {
							b.setAttribute( 'target', '_blank' );
							b.setAttribute( 'rel', 'noopener' );
						}
						acts.appendChild( b );
						return;
					}
					b = el( 'button', 'dfls-btn ' + ( 'danger' === a.tone ? 'dfls-btn-danger is-solid' : 'dfls-btn-primary' ), a.label );
					b.type = 'button';
					b.addEventListener( 'click', function () {
						if ( a.confirm && ! window.confirm( a.confirm ) ) {
							return;
						}
						b.disabled = true;
						b.textContent = cfg.i18n.working;
						post( 'dfls_do', { act: a.act, arg: a.arg || '', lang: ctx.lang || '' } ).then( function ( d ) {
							acts.remove();
							message( 'brain', d );
						} ).catch( function ( err ) {
							b.disabled = false;
							b.textContent = a.label;
							message( 'brain', { text: err.message } );
						} );
					} );
					acts.appendChild( b );
				} );
				body.appendChild( acts );
			}
			if ( data.suggest && data.suggest.length ) {
				chips = el( 'div', 'dfls-msg-chips' );
				data.suggest.forEach( function ( q ) {
					var c = el( 'button', 'dfls-chip', q );
					c.type = 'button';
					c.addEventListener( 'click', function () {
						ask( q );
					} );
					chips.appendChild( c );
				} );
				body.appendChild( chips );
			}
			if ( data.context ) {
				ctx = data.context;
			}
			row.appendChild( body );
			log.appendChild( row );
			scrollDown();
		}

		function thinking() {
			var row = el( 'div', 'dfls-msg is-brain is-thinking' );
			var dots = el( 'div', 'dfls-msg-body dfls-dots' );
			row.appendChild( avatar() );
			dots.appendChild( el( 'i' ) );
			dots.appendChild( el( 'i' ) );
			dots.appendChild( el( 'i' ) );
			row.appendChild( dots );
			log.appendChild( row );
			scrollDown();
			return row;
		}

		function ask( q ) {
			var started = Date.now();
			var t;
			q = String( q || '' ).trim();
			if ( ! q || busy ) {
				return;
			}
			busy = true;
			box.classList.add( 'is-thinking' );
			message( 'you', { text: q } );
			t = thinking();
			post( 'dfls_ask', { q: q, ctx: JSON.stringify( ctx ) } ).then( function ( d ) {
				window.setTimeout( function () {
					t.remove();
					box.classList.remove( 'is-thinking' );
					message( 'brain', d );
					busy = false;
				}, Math.max( 0, 450 - ( Date.now() - started ) ) );
			} ).catch( function ( err ) {
				t.remove();
				box.classList.remove( 'is-thinking' );
				message( 'brain', { text: err.message } );
				busy = false;
			} );
		}

		form.addEventListener( 'submit', function ( e ) {
			var q = input.value;
			e.preventDefault();
			input.value = '';
			ask( q );
		} );

		first = 'short' === box.getAttribute( 'data-greeting' ) ? cfg.short : cfg.greeting;
		if ( first ) {
			message( 'brain', first );
		}

		// "Ask the Brain" buttons elsewhere (the Dashboard's "Needs a hand" card) open this
		// page with the question in the address: ask it once, then tidy the address.
		var preset = ( new window.URLSearchParams( window.location.search ) ).get( 'ask' );
		if ( preset && window.history && window.history.replaceState && window.URL ) {
			var here = new window.URL( window.location.href );
			here.searchParams.delete( 'ask' );
			window.history.replaceState( null, '', here.toString() );
			window.setTimeout( function () {
				ask( preset );
			}, 350 );
		}
	}

	Array.prototype.forEach.call( document.querySelectorAll( '.dfls-ask' ), setup );
} )();
