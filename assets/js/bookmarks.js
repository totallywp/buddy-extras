/**
 * CommunityKit: the Save / Saved button of Bookmarks
 * (includes/bookmarks/bookmarks-functions.php).
 *
 * The button is a link that works without JavaScript (it saves and comes
 * back); with JavaScript it toggles in place through admin-ajax and puts
 * the state back if the server refuses.
 *
 * @package CommunityKit
 * @license GPL-3.0-or-later
 */
( function ( window ) {
	'use strict';

	var settings = window.communityKitBookmarks || {},
		actions = window.communityKit && window.communityKit.entryActions;

	if ( ! actions || ! settings.ajaxUrl ) {
		return;
	}

	actions.on( 'bookmark', function ( button, activityId ) {
		var save = 'true' !== button.getAttribute( 'aria-pressed' ),
			body = new URLSearchParams();

		if ( button.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}
		button.setAttribute( 'aria-busy', 'true' );
		actions.toggle( button, save );

		body.append( 'action', 'communitykit_bookmark' );
		body.append( 'activity_id', String( activityId ) );
		body.append( 'nonce', button.getAttribute( 'data-nonce' ) || '' );
		body.append( 'save', save ? '1' : '0' );

		window.fetch( settings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json().catch( function () {
					return { success: false };
				} );
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					actions.toggle( button, ! save );
					window.alert( ( json && json.data && json.data.message ) || settings.error );
					return;
				}
				actions.toggle( button, !! json.data.saved );
				actions.undone( button );
			} )
			.catch( function () {
				actions.toggle( button, ! save );
			} )
			.then( function () {
				button.removeAttribute( 'aria-busy' );
			} );
	} );
}( window ) );
