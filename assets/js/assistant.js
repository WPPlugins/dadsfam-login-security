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
				row.appendChild( el( 'span', 'dfls-msg-orb' ) );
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
					b = el( 'button', 'dfls-btn dfls-btn-primary', a.label );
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
			row.appendChild( el( 'span', 'dfls-msg-orb' ) );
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
			message( 'you', { text: q } );
			t = thinking();
			post( 'dfls_ask', { q: q, ctx: JSON.stringify( ctx ) } ).then( function ( d ) {
				window.setTimeout( function () {
					t.remove();
					message( 'brain', d );
					busy = false;
				}, Math.max( 0, 450 - ( Date.now() - started ) ) );
			} ).catch( function ( err ) {
				t.remove();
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
