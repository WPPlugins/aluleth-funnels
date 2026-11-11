/**
 * Aluleth Funnels – one-click offer: the answer is sent once, and the buyer
 * sees that it is on its way (a payment can take a few seconds).
 */
( function () {
	'use strict';
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form.classList || ! form.classList.contains( 'alfn-offer-form' ) ) {
			return;
		}
		if ( form.getAttribute( 'data-sent' ) ) {
			event.preventDefault();
			return;
		}
		form.setAttribute( 'data-sent', '1' );
		var button = event.submitter || document.activeElement;
		var answer = button && button.value ? button.value : 'no';
		// Disabled buttons are not sent: the answer travels in a field instead.
		var field = document.createElement( 'input' );
		field.type = 'hidden';
		field.name = 'alfn_answer';
		field.value = answer;
		form.appendChild( field );
		form.setAttribute( 'aria-busy', 'true' );
		Array.prototype.forEach.call( form.querySelectorAll( 'button' ), function ( b ) {
			b.removeAttribute( 'name' );
			b.disabled = true;
		} );
		var status = form.querySelector( '.alfn-offer-status' );
		if ( status ) {
			status.textContent = form.getAttribute( 'yes' === answer ? 'data-busy' : 'data-leaving' ) || '';
		}
		if ( 'yes' === answer && button ) {
			button.classList.add( 'is-busy' );
		}
	} );
}() );
