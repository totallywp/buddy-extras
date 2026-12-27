/**
 * CommunityKit: Reactions (includes/reactions/).
 *
 * The Like/Favorite button of a post stays the one BuddyPress (Legacy or
 * Nouveau), the Wall or Buddy Classic prints: a click is a like through their
 * own request, as before. This script:
 *
 * - puts the module's disclosure button (.communitykit-reactions__toggle)
 *   right after that button and opens the picker from it (click, Enter,
 *   Space), on hover of the Like button, and on a long press (touch);
 * - sends anything but the plain like through its own request
 *   (communitykit_react); a first reaction other than a like goes through the
 *   Like button first (so the pack's button changes as it always does), then
 *   sets the reaction;
 * - after BuddyPress's like/unlike request, asks for the item's state and
 *   updates the disclosure button and the summary;
 * - opens the list of who reacted in a dialog from the summary.
 *
 * Entries that arrive later (Nouveau's stream, "Load more", a new post) are
 * picked up by a MutationObserver.
 *
 * @package CommunityKit
 * @license GPL-3.0-or-later
 */
( function ( $, window, document ) {
	'use strict';

	var cfg = window.communityKitReactions;
	if ( ! cfg || ! $ ) {
		return;
	}

	var LONG_PRESS = 450,
		HOVER_OPEN = 500,
		HOVER_CLOSE = 400,
		types = {},
		offered = [],
		pending = {},
		picker = null,
		openBox = null,
		hoverOpened = false,
		hoverTimer = 0,
		closeTimer = 0,
		pressTimer = 0,
		pressStart = null,
		suppressClick = null,
		dialog = null,
		dialogState = null,
		scanQueued = false;

	cfg.types.forEach( function ( type ) {
		types[ type.key ] = type;
		if ( type.enabled ) {
			offered.push( type );
		}
	} );

	function sprintf( text, value ) {
		return String( text ).replace( '%s', value );
	}

	function post( data ) {
		data.nonce = cfg.nonce;
		return $.ajax( { url: cfg.ajaxUrl, type: 'POST', data: data, dataType: 'json' } );
	}

	function boxesFor( id ) {
		return Array.prototype.slice.call( document.querySelectorAll( '.communitykit-reactions[data-activity-id="' + id + '"]' ) );
	}

	/** The Like/Favorite button of a post's box (the pack's or the theme's). */
	function favButton( box ) {
		var meta;
		if ( 'comment' === box.getAttribute( 'data-context' ) ) {
			return null;
		}
		meta = box.closest( '.activity-meta' ) || box.parentElement;
		return meta ? meta.querySelector( 'a.fav, a.unfav, button.fav, button.unfav' ) : null;
	}

	/** The element a long press or hover opens the picker from. */
	function hostOf( box ) {
		return 'comment' === box.getAttribute( 'data-context' ) ? box.querySelector( '.communitykit-reactions__main' ) : favButton( box );
	}

	function boxOfHost( el ) {
		var host = el && el.closest ? el.closest( '.communitykit-reactions-host' ) : null;
		var box;
		if ( ! host ) {
			return null;
		}
		box = host.closest( '.communitykit-reactions' );
		if ( box ) {
			return box;
		}
		return document.querySelector( '.communitykit-reactions[data-activity-id="' + host.getAttribute( 'data-communitykit-reactions' ) + '"][data-context="activity"]' );
	}

	function showMine( box ) {
		var mine = box.getAttribute( 'data-mine' ) || '',
			type = types[ mine ],
			toggle = box.querySelector( '.communitykit-reactions__toggle' ),
			mineEl = box.querySelector( '.communitykit-reactions__mine' ),
			main = box.querySelector( '.communitykit-reactions__main' ),
			label = type ? sprintf( cfg.i18n.yours, type.label ) : cfg.i18n.choose;

		if ( toggle ) {
			toggle.setAttribute( 'aria-label', label );
			toggle.setAttribute( 'title', label );
		}
		if ( mineEl ) {
			mineEl.textContent = type && 'like' !== mine ? type.emoji : '';
		}
		box.classList.toggle( 'has-reaction', !! type );
		if ( main ) {
			main.textContent = type ? type.emoji + ' ' + type.label : types.like.label;
			main.setAttribute( 'aria-pressed', type ? 'true' : 'false' );
		}
	}

	function init( box ) {
		var fav, host, toggle;
		if ( box.hasAttribute( 'data-ready' ) ) {
			return;
		}
		box.setAttribute( 'data-ready', '1' );
		// Both buttons need the script: hidden without it.
		toggle = box.querySelector( '.communitykit-reactions__toggle' );
		if ( toggle ) {
			toggle.hidden = false;
		}
		if ( box.querySelector( '.communitykit-reactions__main' ) ) {
			box.querySelector( '.communitykit-reactions__main' ).hidden = false;
		}

		fav = favButton( box );
		if ( fav ) {
			// Right after the Like button (in Nouveau, after its wrapper).
			( fav.closest( '.generic-button' ) || fav ).insertAdjacentElement( 'afterend', box );
			fav.setAttribute( 'data-communitykit-reactions', box.getAttribute( 'data-activity-id' ) );
		}
		host = hostOf( box );
		if ( host ) {
			host.classList.add( 'communitykit-reactions-host' );
		}
		dressLike( box );
		showMine( box );
	}

	/**
	 * A reply's Like, its arrow and its summary take the look of the reply's
	 * other links (Delete, Report; else Reply): themes and packs style those
	 * by their `a` tag, which a button does not match, so the Like stood out
	 * (larger and underlined in Buddy Classic, a bare link between boxed
	 * buttons in Nouveau).
	 */
	function dressLike( box ) {
		// Legacy: .acomment-options; Nouveau: the reply's .activity-meta.
		var options = box.classList.contains( 'communitykit-reactions--comment' ) ? box.closest( '.acomment-options, .activity-meta' ) : null,
			main = box.querySelector( '.communitykit-reactions__main' ),
			links, model, look, summary, inner;

		if ( ! options || ! main ) {
			return;
		}
		links = Array.prototype.filter.call( options.querySelectorAll( 'a' ), function ( a ) {
			return a.offsetParent !== null && ! box.contains( a );
		} );
		model = links.filter( function ( a ) {
			return a.classList.contains( 'bp-secondary-action' );
		} )[ 0 ] || links[ 0 ];
		if ( ! model ) {
			return;
		}
		look = window.getComputedStyle( model );
		[ 'color', 'fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'textDecorationLine', 'textTransform', 'letterSpacing', 'padding', 'borderTop', 'borderRight', 'borderBottom', 'borderLeft', 'borderRadius', 'backgroundColor', 'verticalAlign' ].forEach( function ( prop ) {
			main.style[ prop ] = look[ prop ];
		} );
		// A boxed inline link (Nouveau) is as tall as its font's content
		// area plus padding and border, whatever its line-height; the Like
		// button (a block in its flex box) follows its line-height, which
		// made its box 2px shorter and its text higher than its neighbours'.
		if ( 'inline' === look.display && parseFloat( look.borderTopWidth ) > 0 ) {
			inner = model.getBoundingClientRect().height - parseFloat( look.paddingTop ) - parseFloat( look.paddingBottom ) - parseFloat( look.borderTopWidth ) - parseFloat( look.borderBottomWidth );
			if ( inner > 0 ) {
				main.style.lineHeight = inner + 'px';
			}
		}
		[ box.querySelector( '.communitykit-reactions__toggle' ), ( summary = options.querySelector( '.communitykit-reactions-summary__open' ) ) ].forEach( function ( el ) {
			if ( el ) {
				el.style.color = look.color;
				el.style.fontSize = look.fontSize;
			}
		} );
		if ( summary ) {
			summary.style.fontFamily = look.fontFamily;
		}
	}

	/** Buddy Classic: the summary starts where the theme's buttons start (its rules change with the width). */
	function align() {
		Array.prototype.forEach.call( document.querySelectorAll( '.communitykit-reactions-summary--activity.communitykit-reactions-summary--theme' ), function ( summary ) {
			var meta = summary.parentElement ? summary.parentElement.querySelector( '.activity-meta' ) : null;
			if ( meta ) {
				summary.style.marginLeft = window.getComputedStyle( meta ).marginLeft;
			}
		} );
	}

	function scan() {
		scanQueued = false;
		Array.prototype.forEach.call( document.querySelectorAll( '.communitykit-reactions:not([data-ready])' ), init );
		align();
	}

	function queueScan() {
		if ( ! scanQueued ) {
			scanQueued = true;
			window.requestAnimationFrame( scan );
		}
	}

	/* The picker ---------------------------------------------------------- */

	function buildPicker() {
		picker = document.createElement( 'div' );
		picker.className = 'communitykit-reactions-picker';
		picker.setAttribute( 'role', 'group' );
		picker.setAttribute( 'aria-label', cfg.i18n.picker );
		picker.hidden = true;
		offered.forEach( function ( type ) {
			var b = document.createElement( 'button' ),
				e = document.createElement( 'span' );
			b.type = 'button';
			b.className = 'communitykit-reactions-picker__option';
			b.setAttribute( 'data-reaction', type.key );
			b.setAttribute( 'aria-label', type.label );
			b.setAttribute( 'title', type.label );
			b.setAttribute( 'aria-pressed', 'false' );
			e.setAttribute( 'aria-hidden', 'true' );
			e.textContent = type.emoji;
			b.appendChild( e );
			picker.appendChild( b );
		} );
		picker.addEventListener( 'keydown', pickerKeys );
	}

	function options() {
		return Array.prototype.slice.call( picker.querySelectorAll( '.communitykit-reactions-picker__option' ) );
	}

	function openPicker( box, focus ) {
		var mine = box.getAttribute( 'data-mine' ) || '',
			current = null;
		if ( ! picker ) {
			buildPicker();
		}
		if ( openBox && openBox !== box ) {
			closePicker( false );
		}
		window.clearTimeout( closeTimer );
		hoverOpened = ! focus;
		openBox = box;
		box.appendChild( picker );
		picker.hidden = false;
		box.classList.add( 'is-open' );
		box.querySelector( '.communitykit-reactions__toggle' ).setAttribute( 'aria-expanded', 'true' );
		options().forEach( function ( b ) {
			var on = b.getAttribute( 'data-reaction' ) === mine;
			b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			if ( on ) {
				current = b;
			}
		} );
		place();
		if ( focus ) {
			( current || options()[ 0 ] ).focus( { preventScroll: true } );
		}
	}

	/** Keeps the picker inside the window: below the button when there is no room above, shifted sideways at the edges. */
	function place() {
		var rect, shift = 0, margin = 8;
		picker.classList.remove( 'is-below' );
		picker.style.left = '0px';
		rect = picker.getBoundingClientRect();
		if ( rect.top < margin ) {
			picker.classList.add( 'is-below' );
			rect = picker.getBoundingClientRect();
		}
		if ( rect.right > document.documentElement.clientWidth - margin ) {
			shift = document.documentElement.clientWidth - margin - rect.right;
		}
		if ( rect.left + shift < margin ) {
			shift = margin - rect.left;
		}
		picker.style.left = shift + 'px';
		if ( picker.scrollIntoView ) {
			picker.scrollIntoView( { block: 'nearest', inline: 'nearest' } );
		}
	}

	function closePicker( returnFocus ) {
		var box = openBox,
			toggle;
		if ( ! box ) {
			return;
		}
		openBox = null;
		picker.hidden = true;
		box.classList.remove( 'is-open' );
		toggle = box.querySelector( '.communitykit-reactions__toggle' );
		toggle.setAttribute( 'aria-expanded', 'false' );
		if ( returnFocus ) {
			toggle.focus();
		}
	}

	function pickerKeys( e ) {
		var list = options(),
			i = list.indexOf( document.activeElement ),
			next = -1;
		if ( 'Escape' === e.key ) {
			e.preventDefault();
			closePicker( true );
			return;
		}
		if ( 'ArrowRight' === e.key || 'ArrowDown' === e.key ) {
			next = ( i + 1 ) % list.length;
		} else if ( 'ArrowLeft' === e.key || 'ArrowUp' === e.key ) {
			next = ( i - 1 + list.length ) % list.length;
		} else if ( 'Home' === e.key ) {
			next = 0;
		} else if ( 'End' === e.key ) {
			next = list.length - 1;
		}
		if ( next > -1 ) {
			e.preventDefault();
			list[ next ].focus();
		}
	}

	/* Changing a reaction -------------------------------------------------- */

	function applyState( state ) {
		var id = state.id;
		boxesFor( id ).forEach( function ( box ) {
			box.setAttribute( 'data-mine', state.mine || '' );
			box.classList.remove( 'is-busy' );
			showMine( box );
		} );
		Array.prototype.forEach.call( document.querySelectorAll( '.communitykit-reactions-summary[data-activity-id="' + id + '"]' ), function ( el ) {
			var tmp = document.createElement( 'div' );
			tmp.innerHTML = state.summary;
			if ( tmp.firstElementChild ) {
				el.replaceWith( tmp.firstElementChild );
			}
		} );
	}

	function fail( box, xhr ) {
		var message = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : cfg.i18n.error;
		box.classList.remove( 'is-busy' );
		window.alert( message ); // eslint-disable-line no-alert
	}

	function react( box, reaction ) {
		var id = box.getAttribute( 'data-activity-id' );
		box.classList.add( 'is-busy' );
		return post( { action: 'communitykit_react', id: id, reaction: reaction } ).done( function ( json ) {
			if ( json && json.success ) {
				applyState( json.data );
			} else {
				fail( box );
			}
		} ).fail( function ( xhr ) {
			fail( box, xhr );
		} );
	}

	function pick( box, reaction ) {
		var mine = box.getAttribute( 'data-mine' ) || '',
			fav = favButton( box );

		closePicker( true );
		if ( reaction === mine ) {
			return;
		}
		// A first reaction on a post: the Like button first, so the pack's
		// (or the theme's) button changes the way it always does.
		if ( '' === mine && fav && ! fav.classList.contains( 'loading' ) ) {
			if ( 'like' !== reaction ) {
				pending[ box.getAttribute( 'data-activity-id' ) ] = reaction;
			}
			box.classList.add( 'is-busy' );
			fav.click();
			return;
		}
		react( box, reaction );
	}

	// After BuddyPress's (or the Wall's) like/unlike request.
	$( document ).ajaxComplete( function ( event, xhr, settings ) {
		var data = 'string' === typeof settings.data ? new URLSearchParams( settings.data ) : null,
			action = data ? data.get( 'action' ) : '',
			id,
			box;
		if ( 'activity_mark_fav' !== action && 'activity_mark_unfav' !== action ) {
			return;
		}
		id = data.get( 'id' );
		box = boxesFor( id )[ 0 ];
		if ( ! box ) {
			return;
		}
		if ( pending[ id ] && 'activity_mark_fav' === action ) {
			react( box, pending[ id ] );
		} else {
			post( { action: 'communitykit_reactions_state', id: id } ).done( function ( json ) {
				if ( json && json.success ) {
					applyState( json.data );
				}
			} );
		}
		delete pending[ id ];
	} );

	/* The list of who reacted ----------------------------------------------- */

	function buildDialog() {
		dialog = document.createElement( 'dialog' );
		dialog.className = 'communitykit-reactions-dialog';
		dialog.setAttribute( 'aria-labelledby', 'communitykit-reactions-dialog-title' );
		dialog.innerHTML = '<div class="communitykit-reactions-dialog__head"><h2 id="communitykit-reactions-dialog-title"></h2>' +
			'<button type="button" class="communitykit-reactions-dialog__close"><span aria-hidden="true">&times;</span></button></div>' +
			'<div class="communitykit-reactions-dialog__tabs" role="group"></div>' +
			'<ul class="communitykit-reactions-dialog__list"></ul>' +
			'<p class="communitykit-reactions-dialog__status" role="status"></p>' +
			'<button type="button" class="communitykit-reactions-dialog__more" hidden></button>';
		dialog.querySelector( 'h2' ).textContent = cfg.i18n.dialog;
		dialog.querySelector( '.communitykit-reactions-dialog__close' ).setAttribute( 'aria-label', cfg.i18n.close );
		dialog.querySelector( '.communitykit-reactions-dialog__tabs' ).setAttribute( 'aria-label', cfg.i18n.picker );
		dialog.querySelector( '.communitykit-reactions-dialog__more' ).textContent = cfg.i18n.more;
		dialog.querySelector( '.communitykit-reactions-dialog__close' ).addEventListener( 'click', function () {
			dialog.close();
		} );
		dialog.querySelector( '.communitykit-reactions-dialog__more' ).addEventListener( 'click', function () {
			loadMembers( dialogState.type, dialogState.page + 1 );
		} );
		dialog.querySelector( '.communitykit-reactions-dialog__tabs' ).addEventListener( 'click', function ( e ) {
			var tab = e.target.closest( 'button' );
			if ( tab ) {
				loadMembers( tab.getAttribute( 'data-type' ), 1 );
			}
		} );
		dialog.addEventListener( 'click', function ( e ) {
			// A click on the backdrop closes it.
			if ( e.target === dialog ) {
				dialog.close();
			}
		} );
		dialog.addEventListener( 'close', function () {
			if ( dialogState && dialogState.opener && document.contains( dialogState.opener ) ) {
				dialogState.opener.focus();
			}
		} );
		document.body.appendChild( dialog );
	}

	function renderTabs( data ) {
		var wrap = dialog.querySelector( '.communitykit-reactions-dialog__tabs' );
		var all = [ { key: '', emoji: '', label: cfg.i18n.all, count: data.total } ].concat( data.tabs );
		wrap.innerHTML = '';
		all.forEach( function ( tab ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'communitykit-reactions-dialog__tab';
			b.setAttribute( 'data-type', tab.key );
			b.setAttribute( 'aria-pressed', tab.key === data.type ? 'true' : 'false' );
			b.setAttribute( 'aria-label', tab.label + ' ' + tab.count );
			b.textContent = ( tab.emoji ? tab.emoji + ' ' : tab.label + ' ' ) + tab.count;
			wrap.appendChild( b );
		} );
	}

	function loadMembers( type, page ) {
		var list = dialog.querySelector( '.communitykit-reactions-dialog__list' ),
			status = dialog.querySelector( '.communitykit-reactions-dialog__status' ),
			more = dialog.querySelector( '.communitykit-reactions-dialog__more' );
		dialogState.type = type || '';
		dialogState.page = page;
		status.textContent = cfg.i18n.loading;
		more.hidden = true;
		if ( 1 === page ) {
			list.innerHTML = '';
		}
		post( { action: 'communitykit_reactions_members', id: dialogState.id, type: dialogState.type, page: page } ).done( function ( json ) {
			if ( ! json || ! json.success ) {
				status.textContent = cfg.i18n.error;
				return;
			}
			renderTabs( json.data );
			json.data.members.forEach( function ( m ) {
				var li = document.createElement( 'li' ),
					a = document.createElement( 'a' ),
					img = document.createElement( 'img' ),
					name = document.createElement( 'span' ),
					emoji = document.createElement( 'span' );
				li.className = 'communitykit-reactions-dialog__member';
				a.href = m.url;
				img.src = m.avatar;
				img.alt = '';
				img.width = 32;
				img.height = 32;
				img.className = 'avatar';
				name.className = 'communitykit-reactions-dialog__name';
				name.textContent = m.name;
				emoji.className = 'communitykit-reactions-dialog__emoji';
				emoji.textContent = m.emoji;
				emoji.setAttribute( 'role', 'img' );
				emoji.setAttribute( 'aria-label', m.label );
				emoji.title = m.label;
				a.appendChild( img );
				a.appendChild( name );
				li.appendChild( a );
				li.appendChild( emoji );
				list.appendChild( li );
			} );
			status.textContent = list.children.length ? '' : cfg.i18n.nobody;
			more.hidden = ! json.data.more;
		} ).fail( function () {
			status.textContent = cfg.i18n.error;
		} );
	}

	function openDialog( summary, opener ) {
		if ( ! dialog ) {
			buildDialog();
		}
		dialogState = { id: summary.getAttribute( 'data-activity-id' ), type: '', page: 1, opener: opener };
		dialog.querySelector( '.communitykit-reactions-dialog__tabs' ).innerHTML = '';
		dialog.showModal();
		dialog.querySelector( '.communitykit-reactions-dialog__close' ).focus();
		loadMembers( '', 1 );
	}

	/* Events ---------------------------------------------------------------- */

	document.addEventListener( 'click', function ( e ) {
		var t = e.target,
			toggle = t.closest && t.closest( '.communitykit-reactions__toggle' ),
			option = t.closest && t.closest( '.communitykit-reactions-picker__option' ),
			main = t.closest && t.closest( '.communitykit-reactions__main' ),
			summary = t.closest && t.closest( '.communitykit-reactions-summary__open' ),
			box;

		if ( toggle ) {
			e.preventDefault();
			box = toggle.closest( '.communitykit-reactions' );
			// A picker that opened on hover stays open and takes the focus.
			if ( openBox === box && ! hoverOpened ) {
				closePicker( true );
			} else {
				openPicker( box, true );
			}
			return;
		}
		if ( option ) {
			e.preventDefault();
			pick( option.closest( '.communitykit-reactions' ), option.getAttribute( 'data-reaction' ) );
			return;
		}
		if ( main ) {
			e.preventDefault();
			box = main.closest( '.communitykit-reactions' );
			closePicker( false );
			react( box, box.getAttribute( 'data-mine' ) ? '' : 'like' );
			return;
		}
		if ( summary ) {
			e.preventDefault();
			openDialog( summary.closest( '.communitykit-reactions-summary' ), summary );
			return;
		}
		if ( openBox && ! openBox.contains( t ) ) {
			closePicker( false );
		}
	} );

	// A long press must not also click the Like button.
	document.addEventListener( 'click', function ( e ) {
		if ( suppressClick && e.target.closest && e.target.closest( '.communitykit-reactions-host' ) === suppressClick ) {
			e.preventDefault();
			e.stopImmediatePropagation();
			suppressClick = null;
		}
	}, true );

	document.addEventListener( 'focusout', function ( e ) {
		if ( openBox && e.relatedTarget && ! openBox.contains( e.relatedTarget ) ) {
			closePicker( false );
		}
	} );

	document.addEventListener( 'pointerdown', function ( e ) {
		var box = 'touch' === e.pointerType || 'pen' === e.pointerType ? boxOfHost( e.target ) : null;
		window.clearTimeout( pressTimer );
		// A click is a click: no picker popping up over it afterwards.
		window.clearTimeout( hoverTimer );
		if ( ! box ) {
			return;
		}
		pressStart = { x: e.clientX, y: e.clientY };
		pressTimer = window.setTimeout( function () {
			suppressClick = e.target.closest( '.communitykit-reactions-host' );
			openPicker( box, true );
		}, LONG_PRESS );
	} );
	document.addEventListener( 'pointermove', function ( e ) {
		if ( pressStart && ( Math.abs( e.clientX - pressStart.x ) > 10 || Math.abs( e.clientY - pressStart.y ) > 10 ) ) {
			window.clearTimeout( pressTimer );
			pressStart = null;
		}
	} );
	[ 'pointerup', 'pointercancel' ].forEach( function ( type ) {
		document.addEventListener( type, function () {
			window.clearTimeout( pressTimer );
			pressStart = null;
		} );
	} );
	document.addEventListener( 'contextmenu', function ( e ) {
		if ( suppressClick || ( e.target.closest && e.target.closest( '.communitykit-reactions-host' ) && openBox ) ) {
			e.preventDefault();
		}
	} );

	// Hover (a mouse): open after a moment over the Like button or the
	// disclosure button, close a moment after leaving both and the picker.
	document.addEventListener( 'pointerover', function ( e ) {
		var box;
		if ( 'mouse' !== e.pointerType ) {
			return;
		}
		box = boxOfHost( e.target ) || ( e.target.closest && e.target.closest( '.communitykit-reactions' ) );
		if ( box ) {
			window.clearTimeout( closeTimer );
			if ( openBox !== box ) {
				window.clearTimeout( hoverTimer );
				hoverTimer = window.setTimeout( function () {
					openPicker( box, false );
				}, HOVER_OPEN );
			}
		} else {
			window.clearTimeout( hoverTimer );
			if ( openBox && ! openBox.contains( document.activeElement ) ) {
				window.clearTimeout( closeTimer );
				closeTimer = window.setTimeout( function () {
					closePicker( false );
				}, HOVER_CLOSE );
			}
		}
	} );

	scan();
	$( scan );
	window.addEventListener( 'resize', align );
	if ( window.MutationObserver ) {
		new window.MutationObserver( queueScan ).observe( document.body, { childList: true, subtree: true } );
	}
}( window.jQuery, window, document ) );
