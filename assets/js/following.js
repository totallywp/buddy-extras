/**
 * CommunityKit: Following. The Follow / Following button without a page
 * reload, in every pack (the button is a link to the no-JavaScript action,
 * so this only takes over the click), "Unfollow" on hover and focus, and the
 * counts of the profile header.
 *
 * Delegated from the document: buttons that arrive later (Nouveau's AJAX
 * member lists, Legacy's directory tabs) need nothing more.
 *
 * @since 1.5.0
 */
( function () {
	'use strict';

	var config = window.communityKitFollowing || {};
	var texts = config.texts || { follow: 'Follow', following: 'Following', unfollow: 'Unfollow' };

	function buttonOf( target ) {
		return target && target.closest ? target.closest( 'a.communitykit-follow-button' ) : null;
	}

	function isFollowing( button ) {
		return 'true' === button.getAttribute( 'aria-pressed' );
	}

	function setState( button, following, href ) {
		button.setAttribute( 'aria-pressed', following ? 'true' : 'false' );
		button.classList.toggle( 'is-following', following );
		button.classList.toggle( 'is-not-following', ! following );
		if ( href ) {
			button.setAttribute( 'href', href );
		}
		label( button );
	}

	// The label: Follow, Following, or Unfollow while a followed member's
	// button is hovered or focused.
	function label( button ) {
		var hot = button.matches( ':hover' ) || document.activeElement === button;
		var text = ! isFollowing( button ) ? texts.follow : ( hot ? texts.unfollow : texts.following );
		if ( button.textContent !== text ) {
			button.textContent = text;
		}
	}

	// The member may not follow (any more): the button was only there to
	// unfollow, and goes once they did.
	function undone( button ) {
		var item = button.closest( '.communitykit-follow' ) || button;
		var next;
		if ( isFollowing( button ) || ! button.hasAttribute( 'data-communitykit-undo' ) ) {
			return;
		}
		if ( button === document.activeElement ) {
			next = item.previousElementSibling || item.nextElementSibling;
			next = next && ( next.matches( 'a, button' ) ? next : next.querySelector( 'a, button' ) );
			if ( next ) {
				next.focus();
			}
		}
		item.parentNode.removeChild( item );
	}

	function updateCounts( memberId, data ) {
		document.querySelectorAll( '[data-communitykit-counts="' + memberId + '"]' ).forEach( function ( line ) {
			var followers = line.querySelector( '.communitykit-followers-count' );
			var following = line.querySelector( '.communitykit-following-count' );
			if ( followers && data.counts ) {
				followers.textContent = data.counts.followers;
			}
			if ( following && data.counts ) {
				following.textContent = data.counts.following;
			}
		} );
	}

	function send( button ) {
		var memberId = button.getAttribute( 'data-communitykit-follow' );
		var following = isFollowing( button );
		var body = new URLSearchParams();

		if ( button.getAttribute( 'aria-busy' ) === 'true' ) {
			return;
		}
		button.setAttribute( 'aria-busy', 'true' );
		body.append( 'action', 'communitykit_follow' );
		body.append( 'member', memberId );
		body.append( 'do', following ? 'unfollow' : 'follow' );
		body.append( 'nonce', button.getAttribute( 'data-nonce' ) || '' );

		// Optimistic: the button changes at once, and goes back on a refusal.
		setState( button, ! following );

		fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				var data = json && json.data ? json.data : {};
				if ( json && json.success ) {
					// Every button for this member on the page.
					document.querySelectorAll( 'a.communitykit-follow-button[data-communitykit-follow="' + memberId + '"]' ).forEach( function ( other ) {
						setState( other, !! data.following, data.href );
						undone( other );
					} );
					updateCounts( memberId, data );
				} else {
					setState( button, typeof data.following === 'boolean' ? data.following : following, data.href );
					if ( data.message ) {
						window.alert( data.message ); // eslint-disable-line no-alert
					}
				}
			} )
			.catch( function () {
				setState( button, following );
			} )
			.then( function () {
				button.removeAttribute( 'aria-busy' );
			} );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = buttonOf( event.target );
		if ( ! button || ! config.ajaxUrl ) {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
		send( button );
	}, true );

	// role="button": Space activates it too.
	document.addEventListener( 'keydown', function ( event ) {
		var button = buttonOf( event.target );
		if ( button && ( ' ' === event.key || 'Spacebar' === event.key ) ) {
			event.preventDefault();
			send( button );
		}
	} );

	[ 'mouseover', 'mouseout', 'focusin', 'focusout' ].forEach( function ( type ) {
		document.addEventListener( type, function ( event ) {
			var button = buttonOf( event.target );
			if ( button ) {
				// After the event, so :hover and the focus are up to date.
				window.setTimeout( function () {
					label( button );
				}, 0 );
			}
		} );
	} );

	// Legacy's script turns pagination links into its own AJAX requests for
	// the directory it thinks it is on; the profile tabs' lists are plain
	// pages.
	function plainPagination() {
		document.querySelectorAll( '.communitykit-following-list .pagination' ).forEach( function ( pagination ) {
			pagination.classList.add( 'no-ajax' );
		} );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', plainPagination );
	} else {
		plainPagination();
	}
}() );
