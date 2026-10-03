/**
 * DadsFam Login Security - one tap, one sign-in.
 * After the first tap the button says "Signing you in…" and further taps do nothing,
 * so an impatient double tap can't start two sign-ins (or send two codes).
 */
( function () {
	'use strict';
	var form = document.getElementById( 'loginform' );
	if ( ! form ) {
		return;
	}
	var busy = false;
	var reset = function () {
		busy = false;
		var b = document.getElementById( 'wp-submit' );
		if ( b ) {
			b.disabled = false;
			if ( b.getAttribute( 'data-label' ) ) {
				b.value = b.getAttribute( 'data-label' );
			}
		}
	};
	form.addEventListener( 'submit', function ( e ) {
		if ( busy ) {
			e.preventDefault();
			return;
		}
		busy = true;
		var btn = document.getElementById( 'wp-submit' );
		if ( ! btn ) {
			return;
		}
		btn.setAttribute( 'data-label', btn.value );
		window.setTimeout( function () {
			btn.disabled = true;
			btn.value = ( window.dflsLoginGuard && window.dflsLoginGuard.busy ) || btn.value;
		}, 0 );
		window.setTimeout( reset, 15000 ); // a lost connection never leaves the button dead.
	} );
	window.addEventListener( 'pageshow', reset ); // coming back with the Back button.
}() );
