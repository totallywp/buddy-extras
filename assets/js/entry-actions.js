/**
 * CommunityKit: the entry actions of the interface layer
 * (includes/core/ui/entry-actions.php), global communityKit.entryActions.
 *
 * One click handler on the document for every action button
 * ([data-communitykit-action]), so buttons in entries loaded later (Nouveau
 * loads the stream after the page; "Load more"; a new post) work too.
 *
 *   communityKit.entryActions.on( 'bookmark', function ( button, activityId, context ) {
 *       // context: 'activity' or 'comment'
 *       communityKit.entryActions.toggle( button ); // flips aria-pressed and the label
 *   } );
 *
 *   toggle( button, pressed?, count? ) sets the state (or flips it): aria-pressed,
 *   the class is-pressed, the label (data-label / data-label-pressed, also
 *   Nouveau's tooltip) and the count (.communitykit-action__count).
 *
 *   undone( button ) removes a button that was only there to take something
 *   back (data-communitykit-undo: the member may not use the feature any more),
 *   once it was; call it after the server said yes. Others it leaves alone.
 *
 * @package CommunityKit
 * @license GPL-3.0-or-later
 */
( function ( window, document ) {
	'use strict';

	var handlers = {};

	function on( id, callback ) {
		( handlers[ id ] = handlers[ id ] || [] ).push( callback );
	}

	function off( id, callback ) {
		handlers[ id ] = ( handlers[ id ] || [] ).filter( function ( cb ) {
			return callback && cb !== callback;
		} );
	}

	function toggle( button, pressed, count ) {
		var label, labelEl, countEl;

		if ( ! button ) {
			return false;
		}
		if ( 'boolean' !== typeof pressed ) {
			pressed = 'true' !== button.getAttribute( 'aria-pressed' );
		}
		button.setAttribute( 'aria-pressed', pressed ? 'true' : 'false' );
		button.classList.toggle( 'is-pressed', pressed );

		label = ( pressed && button.getAttribute( 'data-label-pressed' ) ) || button.getAttribute( 'data-label' ) || '';
		labelEl = button.querySelector( '.communitykit-action__label' );
		if ( labelEl && label ) {
			labelEl.textContent = label;
		}
		if ( button.hasAttribute( 'data-bp-tooltip' ) && label ) {
			button.setAttribute( 'data-bp-tooltip', label );
		}

		if ( 'number' === typeof count ) {
			countEl = button.querySelector( '.communitykit-action__count' );
			if ( ! countEl ) {
				countEl = document.createElement( 'span' );
				countEl.className = 'communitykit-action__count';
				button.appendChild( document.createTextNode( ' ' ) );
				button.appendChild( countEl );
			}
			countEl.textContent = String( count );
		}

		return pressed;
	}

	function undone( button ) {
		var item, next;

		if ( ! button || ! button.hasAttribute( 'data-communitykit-undo' ) || 'true' === button.getAttribute( 'aria-pressed' ) ) {
			return;
		}
		item = button.closest( '.generic-button' ) || button;
		// The keyboard stays in the entry: on the button next to it.
		if ( button === document.activeElement ) {
			next = item.previousElementSibling || item.nextElementSibling;
			next = next && ( next.matches( 'a, button' ) ? next : next.querySelector( 'a, button' ) );
			if ( next ) {
				next.focus();
			}
		}
		item.parentNode.removeChild( item );
	}

	document.addEventListener( 'click', function ( e ) {
		var button = e.target && e.target.closest ? e.target.closest( '[data-communitykit-action]' ) : null,
			id = button ? button.getAttribute( 'data-communitykit-action' ) : '';

		if ( ! button || ! handlers[ id ] || ! handlers[ id ].length ) {
			return;
		}
		e.preventDefault();
		handlers[ id ].forEach( function ( callback ) {
			callback( button, parseInt( button.getAttribute( 'data-activity-id' ), 10 ) || 0, button.getAttribute( 'data-communitykit-context' ) || 'activity', e );
		} );
	} );

	window.communityKit = window.communityKit || {};
	window.communityKit.entryActions = { on: on, off: off, toggle: toggle, undone: undone };
}( window, document ) );
