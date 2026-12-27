( function () {
	'use strict';

	var opener = null;
	var context = {};
	var auth = null;

	function ready( fn ) {
		if ( 'loading' === document.readyState ) {
			document.addEventListener( 'DOMContentLoaded', fn );
		} else {
			fn();
		}
	}

	ready( function () {
		var dialog = document.getElementById( 'megv-bl-dialog' );

		if ( ! dialog || 'function' !== typeof dialog.showModal ) {
			return;
		}

		var form = dialog.querySelector( 'form' );
		var status = dialog.querySelector( '.megv-bl-status' );
		var send = dialog.querySelector( '.megv-bl-send' );
		var fields = dialog.querySelector( '.megv-bl-fields' );
		var done = false;

		document.querySelectorAll( '.megv-bl-open' ).forEach( function ( button ) {
			button.hidden = false;
		} );

		function say( text, isError ) {
			status.textContent = text;
			status.classList.toggle( 'is-error', !! isError );
		}

		function call( data ) {
			return fetch( window.megvBl.ajax, { method: 'POST', body: data, credentials: 'same-origin' } ).then( function ( response ) {
				return response.json();
			} );
		}

		function token() {
			var data = new FormData();
			data.append( 'action', 'megv_bl_token' );
			auth = call( data );
			return auth;
		}

		document.addEventListener( 'click', function ( event ) {
			var button = event.target.closest ? event.target.closest( '.megv-bl-open' ) : null;

			if ( ! button ) {
				return;
			}

			opener = button;
			context = {
				product: button.getAttribute( 'data-product' ) || '',
				order: button.getAttribute( 'data-order' ) || '',
				order_key: button.getAttribute( 'data-key' ) || ''
			};

			if ( done ) {
				form.reset();
				done = false;
			}

			fields.hidden = false;
			send.hidden = false;
			send.disabled = false;
			say( '' );
			form.elements.type.value = button.getAttribute( 'data-type' ) || 'broken_link';
			form.elements.message.removeAttribute( 'aria-invalid' );
			dialog.showModal();
			token().catch( function () {} );
		} );

		dialog.querySelector( '.megv-bl-close' ).addEventListener( 'click', function () {
			dialog.close();
		} );

		dialog.addEventListener( 'close', function () {
			if ( opener ) {
				opener.focus();
			}
		} );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			var message = form.elements.message;

			message.removeAttribute( 'aria-invalid' );

			if ( message.value.trim().length < 10 ) {
				message.setAttribute( 'aria-invalid', 'true' );
				say( window.megvBl.short, true );
				message.focus();
				return;
			}

			send.disabled = true;
			say( '' );

			( auth || token() ).then( function ( answer ) {
				var data = new FormData( form );

				data.append( 'action', 'megv_bl_send' );
				data.append( 'token', answer.data.token );
				data.append( 'nonce', answer.data.nonce );
				data.append( 'page', window.location.origin + window.location.pathname );

				Object.keys( context ).forEach( function ( key ) {
					data.append( key, context[ key ] );
				} );

				return call( data );
			} ).then( function ( answer ) {
				send.disabled = false;

				if ( answer.success ) {
					done = true;
					fields.hidden = true;
					send.hidden = true;
					say( answer.data.message );
					dialog.querySelector( '.megv-bl-close' ).focus();
					return;
				}

				// An expired token is replaced for the next attempt.
				if ( answer.data && 'error' === answer.data.code ) {
					auth = null;
				}

				say( answer.data && answer.data.message ? answer.data.message : window.megvBl.error, true );
			} ).catch( function () {
				auth = null;
				send.disabled = false;
				say( window.megvBl.error, true );
			} );
		} );
	} );
}() );
