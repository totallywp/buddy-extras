/**
 * Block and Mute: the buttons without a page reload (includes/privacy/).
 * Without JavaScript the same links and forms work as plain requests.
 *
 * Block asks first (the text says what a block does), then blocks and goes
 * to the Blocked members screen (the profile is gone for the blocker), or,
 * in the members directory, takes the member's row out. Mute and Unmute
 * toggle in place. Unblock and Unmute on the Settings screens take the row
 * out of the list.
 */
( function () {
	'use strict';

	var settings = window.communityKitPrivacy || {};

	function send( what, member, nonce ) {
		var body = new URLSearchParams();
		body.append( 'action', 'communitykit_privacy' );
		body.append( 'what', what );
		body.append( 'member', member );
		body.append( 'nonce', nonce );

		return fetch( settings.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function announce( element, text ) {
		var live = document.getElementById( 'communitykit-privacy-live' );
		if ( ! live ) {
			live = document.createElement( 'div' );
			live.id = 'communitykit-privacy-live';
			live.className = 'bp-screen-reader-text';
			live.setAttribute( 'role', 'status' );
			document.body.appendChild( live );
		}
		live.textContent = text;
	}

	function fail( button ) {
		button.removeAttribute( 'aria-busy' );
		window.alert( settings.error );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-communitykit-privacy]' ) : null;
		var what, member, nonce;

		if ( ! button || 'true' === button.getAttribute( 'aria-busy' ) ) {
			return;
		}

		what = button.getAttribute( 'data-communitykit-privacy' );
		member = button.getAttribute( 'data-member-id' );
		nonce = button.getAttribute( 'data-nonce' );
		if ( 'mute' === what && 'true' === button.getAttribute( 'aria-pressed' ) ) {
			what = 'unmute';
		}

		event.preventDefault();
		if ( 'block' === what && ! window.confirm( button.getAttribute( 'data-confirm' ) ) ) {
			return;
		}

		button.setAttribute( 'aria-busy', 'true' );
		send( what, member, nonce ).then( function ( json ) {
			var row;

			if ( ! json || ! json.success ) {
				fail( button );
				return;
			}
			button.removeAttribute( 'aria-busy' );

			if ( 'block' === what ) {
				row = button.closest( '#members-list > li, #members-dir-list li.item-entry, ul.members-list > li' );
				if ( row && ! document.body.classList.contains( 'bp-user' ) ) {
					row.parentNode.removeChild( row );
					announce( button, json.data.message );
					return;
				}
				window.location.href = json.data.redirect;
				return;
			}

			if ( 'unblock' === what || ( 'unmute' === what && button.closest( '.communitykit-privacy-screen' ) ) ) {
				row = button.closest( 'li' );
				if ( row ) {
					row.parentNode.removeChild( row );
				}
				announce( button, json.data.message );
				return;
			}

			// Mute / Unmute toggle in place.
			button.setAttribute( 'aria-pressed', json.data.pressed ? 'true' : 'false' );
			button.textContent = json.data.pressed ? button.getAttribute( 'data-label-pressed' ) : button.getAttribute( 'data-label' );
			announce( button, json.data.message );
		} ).catch( function () {
			fail( button );
		} );
	} );
}() );
