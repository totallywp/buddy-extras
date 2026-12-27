/**
 * The notice of a warned or suspended member (includes/core/safety/tell-notice.php).
 *
 * Everything works without this script. With it, "I understand" needs no new
 * page, and a notice that a theme could only print at the end of the page
 * stands at the top.
 */
( function () {
	'use strict';

	var settings = window.communityKitSafetyNotice || {};
	var box = document.querySelector( '.communitykit-safety-notices' );

	if ( box && box.hasAttribute( 'data-move' ) ) {
		document.body.insertBefore( box, document.body.firstChild );
	}

	/** HTML of this plugin's own server, as an element. */
	function element( html ) {
		var template = document.createElement( 'template' );
		template.innerHTML = html;
		return template.content.firstElementChild;
	}

	function answered( data ) {
		var old = box && box.querySelector( '.communitykit-safety-notice[data-kind="warning"]' );
		var next = data.next ? element( data.next ) : null;
		var page = document.querySelector( '.communitykit-safety-page .communitykit-safety-understand' );
		var status = box && box.querySelector( '.communitykit-safety-status' );

		if ( page ) {
			var line = document.createElement( 'p' );
			line.className = 'communitykit-safety-muted';
			line.tabIndex = -1;
			line.textContent = data.answered;
			page.replaceWith( line );
			line.focus( { preventScroll: true } );
		}
		if ( old ) {
			old.remove();
		}
		if ( next && box ) {
			// Read out because it gets the focus.
			box.insertBefore( next, status );
			next.focus( { preventScroll: true } );
		} else if ( status && ! page ) {
			// The button that had the focus is gone.
			status.focus( { preventScroll: true } );
			status.textContent = data.message;
		}
	}

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form.matches || ! form.matches( '.communitykit-safety-understand' ) || ! window.fetch || ! settings.ajaxUrl ) {
			return;
		}
		event.preventDefault();
		if ( form.dataset.sending ) {
			return;
		}
		form.dataset.sending = '1';

		window.fetch( settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: new FormData( form ) } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( answer ) {
				if ( ! answer || ! answer.success ) {
					throw new Error( 'refused' );
				}
				answered( answer.data );
			} )
			.catch( function () {
				// The long way: it comes back with a fresh page.
				form.submit();
			} );
	} );
}() );
