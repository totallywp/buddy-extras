/**
 * Test-only script of the entry action e2e-toggle and the composer tool
 * e2e-tool (core-ui-items.php). Records every event in window.bcE2ECoreUi
 * for tests/e2e/specs/core-ui.spec.js.
 */
( function ( window ) {
	'use strict';

	var log = ( window.bcE2ECoreUi = { open: 0, openWithTool: 0, submit: 0, posted: 0, postedState: [], reset: 0, clicks: [], stored: [] } );

	window.communityKit.entryActions.on( 'e2e-toggle', function ( button, activityId, context ) {
		var pressed = window.communityKit.entryActions.toggle( button );

		log.clicks.push( activityId + ':' + context + ':' + pressed );
		window.fetch( window.bcE2ECoreUiAjax, {
			method: 'POST',
			credentials: 'same-origin',
			body: new window.URLSearchParams( { action: 'bc_e2e_core_ui_toggle', activity_id: activityId, nonce: button.getAttribute( 'data-nonce' ) } )
		} ).then( function ( r ) {
			return r.json();
		} ).then( function ( json ) {
			log.stored.push( activityId + ':' + json.data.pressed );
		} );
	} );

	window.communityKit.composer.register( 'e2e-tool', {
		onOpen: function ( ctx ) {
			log.open++;
			if ( ctx.tool ) {
				log.openWithTool++;
			}
		},
		onSubmit: function ( data, ctx ) {
			log.submit++;
			ctx.state.n = log.submit;
			data.bc_e2e_core_ui_field = 'value-' + log.submit;
		},
		onPosted: function ( response, ctx ) {
			log.posted++;
			log.postedState.push( ctx.state.n );
		},
		onReset: function () {
			log.reset++;
		}
	} );
}( window ) );
