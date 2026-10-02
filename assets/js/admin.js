/**
 * DadsFam Login Security — admin behaviour.
 * Everything here is progressive: every action also works as a plain link.
 */
( function () {
	'use strict';

	var cfg  = window.DFLS || {};
	var i18n = cfg.i18n || {};
	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	function $( sel, root ) {
		return ( root || document ).querySelector( sel );
	}
	function $$( sel, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) );
	}
	function esc( s ) {
		return String( s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}
	function fmt( n ) {
		try {
			return new Intl.NumberFormat().format( n );
		} catch ( e ) {
			return String( n );
		}
	}
	function post( action, data ) {
		var body = new URLSearchParams();
		body.set( 'action', action );
		Object.keys( data || {} ).forEach( function ( k ) {
			body.set( k, data[ k ] );
		} );
		return fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} );
	}

	/* ------------------------------------------------------------------
	   Confirmations
	   ------------------------------------------------------------------ */
	document.addEventListener( 'click', function ( e ) {
		var a = e.target.closest( 'a' );
		if ( ! a ) {
			return;
		}
		if ( a.classList.contains( 'dfls-clear-log' ) && ! window.confirm( i18n.confirmClear || 'Clear the log?' ) ) {
			e.preventDefault();
		}
		if ( a.classList.contains( 'dfls-deny' ) && ! window.confirm( i18n.confirmBlock || 'Block this IP?' ) ) {
			e.preventDefault();
		}
	} );

	/* ------------------------------------------------------------------
	   Unblock without a page reload
	   ------------------------------------------------------------------ */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.dfls-unblock' );
		if ( ! btn || ! cfg.ajax ) {
			return;
		}
		e.preventDefault();
		btn.classList.add( 'is-busy' );
		post( 'dfls_unblock', { ip: btn.getAttribute( 'data-ip' ), nonce: cfg.nonce } ).then( function ( res ) {
			if ( ! res || ! res.success ) {
				window.location.href = btn.href; // fall back to the full-page route.
				return;
			}
			var row = btn.closest( 'tr' );
			if ( row ) {
				row.classList.add( 'is-leaving' );
				setTimeout( function () {
					var tbody = row.parentNode;
					row.remove();
					if ( tbody && ! tbody.children.length ) {
						var box = $( '#dfls-lockouts' );
						if ( box ) {
							box.innerHTML = '<div class="dfls-empty"><span class="dashicons dashicons-smiley"></span>' + esc( i18n.noLock || '' ) + '</div>';
						}
						var all = $( '#dfls-unblock-all' );
						if ( all ) {
							all.remove();
						}
					}
					bumpStat( 'active', -1 );
				}, reduce ? 0 : 250 );
			}
		} ).catch( function () {
			window.location.href = btn.href;
		} );
	} );

	function bumpStat( key, delta ) {
		var tile = $( '.dfls-stat[data-stat="' + key + '"]' );
		if ( ! tile ) {
			return;
		}
		var num = $( '.dfls-stat-num', tile );
		var cur = parseInt( num.getAttribute( 'data-value' ) || '0', 10 ) || 0;
		setStat( key, Math.max( 0, cur + delta ) );
	}

	function setStat( key, value ) {
		var tile = $( '.dfls-stat[data-stat="' + key + '"]' );
		if ( ! tile ) {
			return;
		}
		var num = $( '.dfls-stat-num', tile );
		var cur = parseInt( num.getAttribute( 'data-value' ) || '0', 10 ) || 0;
		if ( cur === value ) {
			return;
		}
		num.setAttribute( 'data-value', String( value ) );
		num.textContent = fmt( value );
		var lbl = $( '.dfls-stat-lbl', tile );
		if ( lbl && lbl.getAttribute( 'data-one' ) ) {
			lbl.textContent = 1 === value ? lbl.getAttribute( 'data-one' ) : lbl.getAttribute( 'data-many' );
		}
		if ( ! reduce ) {
			tile.classList.add( 'is-bumped' );
			setTimeout( function () {
				tile.classList.remove( 'is-bumped' );
			}, 250 );
		}
	}

	/* ------------------------------------------------------------------
	   Live dashboard
	   ------------------------------------------------------------------ */
	function renderChart( data ) {
		var box = $( '#dfls-chart' );
		if ( ! box || ! data || ! data.length ) {
			return;
		}
		var max = 1, sum = 0;
		data.forEach( function ( d ) {
			if ( d.value > max ) {
				max = d.value;
			}
			sum += d.value;
		} );
		var bars = $$( '.dfls-bar', box );
		if ( bars.length === data.length ) {
			data.forEach( function ( d, i ) {
				var fill = $( '.dfls-bar-fill', bars[ i ] );
				var val  = $( '.dfls-bar-val', bars[ i ] );
				var h    = Math.max( 3, Math.round( ( d.value / max ) * 100 ) );
				fill.style.height = h + '%';
				val.textContent   = fmt( d.value );
				bars[ i ].setAttribute( 'title', d.label + ': ' + fmt( d.value ) );
			} );
		}
		var total = $( '#dfls-chart-total' );
		if ( total ) {
			total.textContent = total.textContent.replace( /[\d.,\s]+/, fmt( sum ) + ' ' );
		}
	}

	function replaceHtml( id, html ) {
		var el = $( '#' + id );
		if ( el && typeof html === 'string' && el.innerHTML !== html ) {
			el.innerHTML = html;
			return true;
		}
		return false;
	}

	function startLive() {
		if ( ! cfg.live || ! cfg.ajax ) {
			return;
		}
		var timer = null;
		function tick() {
			if ( document.hidden ) {
				return;
			}
			post( 'dfls_live_stats', { nonce: cfg.liveNonce } ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					return;
				}
				var d = res.data;
				Object.keys( d.stats || {} ).forEach( function ( k ) {
					setStat( k, parseInt( d.stats[ k ], 10 ) || 0 );
				} );
				renderChart( d.chart );
				replaceHtml( 'dfls-lockouts', d.lockouts );
				replaceHtml( 'dfls-topips', d.topips );
				if ( replaceHtml( 'dfls-feed', d.feed ) && ! reduce ) {
					var first = $( '#dfls-feed .dfls-feed-item' );
					if ( first ) {
						first.classList.add( 'is-new' );
					}
				}
			} ).catch( function () {} );
		}
		timer = setInterval( tick, 15000 );
		document.addEventListener( 'visibilitychange', function () {
			if ( ! document.hidden ) {
				tick();
			}
		} );
		return timer;
	}

	/* ------------------------------------------------------------------
	   Settings: presets ↔ numbers, toggles that reveal fields, add my IP
	   ------------------------------------------------------------------ */
	function initSettings() {
		var form = $( '#dfls-settings-form' );
		if ( ! form ) {
			return;
		}
		var presets = cfg.presets || {};
		var hidden  = $( '#dfls-preset' );
		var keys    = [ 'max_retries', 'lockout_duration', 'max_lockouts', 'extended_duration', 'retry_window' ];

		function field( k ) {
			return $( '#dfls-' + k, form );
		}
		function markActive( slug ) {
			$$( '.dfls-preset', form ).forEach( function ( card ) {
				var on = card.getAttribute( 'data-preset' ) === slug;
				card.classList.toggle( 'is-active', on );
				var r = $( 'input', card );
				if ( r ) {
					r.checked = on;
				}
			} );
			if ( hidden ) {
				hidden.value = slug;
			}
		}
		function matchPreset() {
			var found = 'custom';
			Object.keys( presets ).forEach( function ( slug ) {
				var ok = true;
				keys.forEach( function ( k ) {
					var f = field( k );
					if ( f && parseInt( f.value, 10 ) !== presets[ slug ][ k ] ) {
						ok = false;
					}
				} );
				if ( ok ) {
					found = slug;
				}
			} );
			markActive( found );
			updateCustomNums();
		}
		function updateCustomNums() {
			var el = $( '#dfls-custom-nums' );
			var r  = field( 'max_retries' );
			var m  = field( 'lockout_duration' );
			if ( el && r && m ) {
				el.textContent = r.value + ' tries · ' + m.value + ' min time-out';
			}
		}

		$$( '.dfls-preset input', form ).forEach( function ( radio ) {
			radio.addEventListener( 'change', function () {
				var slug = radio.value;
				if ( presets[ slug ] ) {
					keys.forEach( function ( k ) {
						var f = field( k );
						if ( f ) {
							f.value = presets[ slug ][ k ];
						}
					} );
				} else {
					var det = $( '#dfls-numbers' );
					if ( det ) {
						det.open = true;
					}
				}
				markActive( slug );
				updateCustomNums();
			} );
		} );
		keys.forEach( function ( k ) {
			var f = field( k );
			if ( f ) {
				f.addEventListener( 'input', matchPreset );
			}
		} );

		// Toggles that show/hide a sub-panel.
		$$( '.dfls-toggle[data-controls]', form ).forEach( function ( t ) {
			var target = $( '#' + t.getAttribute( 'data-controls' ) );
			var box    = $( 'input[type="checkbox"]', t );
			if ( ! target || ! box ) {
				return;
			}
			function sync() {
				target.classList.toggle( 'is-hidden', ! box.checked );
			}
			box.addEventListener( 'change', sync );
			sync();
		} );

		// Proxy mode reveals the trusted proxies box.
		var proxies = $( '#dfls-proxies' );
		function syncProxy() {
			var v = ( $( 'input[name="proxy_mode"]:checked', form ) || {} ).value;
			if ( proxies ) {
				proxies.classList.toggle( 'is-hidden', v !== 'forwarded' );
			}
			$$( '.dfls-choice', form ).forEach( function ( c ) {
				c.classList.toggle( 'is-active', ( $( 'input', c ) || {} ).checked );
			} );
		}
		$$( 'input[name="proxy_mode"]', form ).forEach( function ( r ) {
			r.addEventListener( 'change', syncProxy );
		} );
		syncProxy();

		// Add my IP to the allow list (then they save).
		var add = $( '#dfls-add-me' );
		if ( add ) {
			add.addEventListener( 'click', function () {
				var ta  = field( 'whitelist' );
				var msg = $( '#dfls-add-me-msg' );
				if ( ! ta || ! cfg.myIp ) {
					return;
				}
				var lines = ta.value.split( /\r?\n/ ).map( function ( l ) {
					return l.trim();
				} );
				if ( lines.indexOf( cfg.myIp ) !== -1 ) {
					if ( msg ) {
						msg.textContent = i18n.already || '';
					}
					return;
				}
				ta.value = ( ta.value.trim() ? ta.value.trim() + '\n' : '' ) + cfg.myIp;
				if ( msg ) {
					msg.textContent = i18n.added || '';
				}
				ta.focus();
			} );
		}
	}

	/* ------------------------------------------------------------------
	   Copy buttons (Pro uses these for the login address)
	   ------------------------------------------------------------------ */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-copy]' );
		if ( ! btn ) {
			return;
		}
		e.preventDefault();
		var text = btn.getAttribute( 'data-copy' );
		var done = function () {
			var was = btn.textContent;
			btn.textContent = i18n.copied || 'Copied';
			setTimeout( function () {
				btn.textContent = was;
			}, 1500 );
		};
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( done, function () {} );
		} else {
			var ta = document.createElement( 'textarea' );
			ta.value = text;
			document.body.appendChild( ta );
			ta.select();
			try {
				document.execCommand( 'copy' );
				done();
			} catch ( err ) {}
			ta.remove();
		}
	} );

	/* ------------------------------------------------------------------
	   Boot
	   ------------------------------------------------------------------ */
	function boot() {
		initSettings();
		startLive();
		// Jump to a section when a setup step links to #anchor.
		if ( window.location.hash ) {
			var target = $( window.location.hash );
			if ( target ) {
				setTimeout( function () {
					target.scrollIntoView( { behavior: reduce ? 'auto' : 'smooth', block: 'start' } );
				}, 100 );
			}
		}
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}

	/* ── 1.7.0: find a setting, and a save bar that tells you ─────────────── */
	( function () {
		var box = document.getElementById( 'dfls-find' );
		var form = document.getElementById( 'dfls-settings-form' );
		if ( box && form ) {
			var rows = $$( '.dfls-field, .dfls-toggle, .dfls-preset, .dfls-fields > *', form );
			rows.forEach( function ( r ) { r.setAttribute( 'data-find', ( r.textContent || '' ).toLowerCase().replace( /\s+/g, ' ' ) ); } );
			var cards = $$( '.dfls-card', form );
			var empty = document.getElementById( 'dfls-find-empty' );
			function run() {
				var q = box.value.toLowerCase().trim();
				if ( ! q ) {
					rows.forEach( function ( r ) { r.classList.remove( 'dfls-hide' ); } );
					cards.forEach( function ( c ) { c.classList.remove( 'dfls-hide' ); c.querySelectorAll( 'details' ).forEach( function ( d ) { d.open = false; } ); } );
					if ( empty ) { empty.hidden = true; }
					return;
				}
				var words = q.split( /\s+/ ), shown = 0;
				rows.forEach( function ( r ) {
					var t = r.getAttribute( 'data-find' ) || '';
					var ok = words.every( function ( w ) { return t.indexOf( w ) !== -1; } );
					r.classList.toggle( 'dfls-hide', ! ok );
					if ( ok ) { shown++; }
				} );
				cards.forEach( function ( c ) {
					c.classList.remove( 'dfls-hide' );
					c.querySelectorAll( 'details' ).forEach( function ( d ) { d.open = true; } );
					var any = c.querySelector( '.dfls-field:not(.dfls-hide), .dfls-toggle:not(.dfls-hide), .dfls-preset:not(.dfls-hide), .dfls-fields > *:not(.dfls-hide)' );
					c.classList.toggle( 'dfls-hide', ! any );
				} );
				if ( empty ) { empty.hidden = shown > 0; }
			}
			box.addEventListener( 'input', run );
			box.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' ) { box.value = ''; run(); } } );
		}

		var bar = document.getElementById( 'dfls-savebar' ), hint = document.getElementById( 'dfls-savebar-hint' );
		if ( form && bar ) {
			var dirty = false, i18n = ( window.DFLS && DFLS.i18n ) || {};
			function mark( e ) {
				if ( dirty || ( e.target && e.target.id === 'dfls-find' ) ) { return; }
				dirty = true;
				bar.classList.add( 'is-dirty' );
				if ( hint ) { hint.textContent = '\u25cf ' + ( i18n.unsaved || 'You have unsaved changes' ); }
				window.onbeforeunload = function () { return true; };
			}
			form.addEventListener( 'change', mark );
			form.addEventListener( 'input', mark );
			form.addEventListener( 'submit', function () { dirty = false; window.onbeforeunload = null; } );
		}
	}() );
} )();

/* The Brain screens: confirm before anything that cannot be undone. */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var el = e.target && e.target.closest ? e.target.closest( '[data-dfls-confirm]' ) : null;
		if ( el && ! window.confirm( el.getAttribute( 'data-dfls-confirm' ) ) ) {
			e.preventDefault();
		}
	} );
} )();
