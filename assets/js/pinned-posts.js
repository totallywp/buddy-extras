/**
 * CommunityKit: the Pin / Unpin buttons of Pinned Posts
 * (includes/pinned-posts/pinned-posts-functions.php), one per place
 * (`pin-site`, `pin-profile`).
 *
 * The buttons are links that work without JavaScript (they pin and come
 * back); with JavaScript they toggle in place through admin-ajax and put the
 * state back if the server refuses. The stream's order changes on the next
 * load of the page: a pinned post is moved to the top by the server, not by
 * moving it in the page.
 *
 * @package CommunityKit
 * @license GPL-3.0-or-later
 */
( function ( window ) {
	'use strict';

	var settings = window.communityKitPinnedPosts || {},
		actions = window.communityKit && window.communityKit.entryActions;

	if ( ! actions || ! settings.ajaxUrl ) {
		return;
	}

	function handle( button, activityId ) {
		var pin = 'true' !== button.getAttribute( 'aria-pressed' ),
			body = new URLSearchParams();

		if ( 'true' === button.getAttribute( 'aria-busy' ) ) {
			return;
		}
		button.setAttribute( 'aria-busy', 'true' );
		actions.toggle( button, pin );

		body.append( 'action', 'communitykit_pin' );
		body.append( 'activity_id', String( activityId ) );
		body.append( 'place', button.getAttribute( 'data-communitykit-pin' ) || '' );
		body.append( 'nonce', button.getAttribute( 'data-nonce' ) || '' );
		body.append( 'pin', pin ? '1' : '0' );

		window.fetch( settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json().catch( function () {
					return { success: false };
				} );
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					actions.toggle( button, ! pin );
					window.alert( ( json && json.data && json.data.message ) || settings.error );
					return;
				}
				actions.toggle( button, !! json.data.pinned );
				actions.undone( button );
			} )
			.catch( function () {
				actions.toggle( button, ! pin );
			} )
			.then( function () {
				button.removeAttribute( 'aria-busy' );
			} );
	}

	actions.on( 'pin-site', handle );
	actions.on( 'pin-profile', handle );
}( window ) );
