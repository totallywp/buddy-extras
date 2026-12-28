/**
 * CommunityKit: who can see a post that exists (Post Audience,
 * includes/audience/audience-edit.php, docs/features/audience.md).
 *
 * The list comes from the server with what is allowed (choices that are not
 * are disabled, the line under it says who replied) and the note of each
 * smaller choice. This script fills the lines the post form's script fills
 * (communityKit.audience: what the choice means, the administrators' line,
 * the mention warning), only once the choice differs from the present one.
 *
 * - In Edit Activity's form, through its DOM events: Save sends the list
 *   with the text, Cancel drops both. After a refusal the list is asked
 *   for again, so the present choice is selected and what became
 *   unavailable meanwhile says why.
 * - The entry action "Change who can see this" (without Edit Activity):
 *   the list with Save and Cancel under the post's text, saved by
 *   admin-ajax communitykit_audience_change; the words after the time follow.
 *
 * @package CommunityKit
 * @license GPL-3.0-or-later
 */
( function ( $, window, document ) {
	'use strict';

	var A = window.communityKit && window.communityKit.audience,
		strings = ( window.communityKitAudienceEdit || {} ).strings || {},
		composer = window.communityKit && window.communityKit.composer,
		opened = null;

	if ( ! A ) {
		return;
	}

	/* ---------- the list ---------- */

	/**
	 * @param {Element}       root   .communitykit-audience-edit
	 * @param {Function|null} textOf The text being written, or null: the post's own.
	 */
	function List( root, textOf ) {
		this.root = root;
		this.data = JSON.parse( root.getAttribute( 'data-communitykit-audience-edit' ) || '{}' );
		this.select = root.querySelector( 'select' );
		this.means = root.querySelector( '[id$="-means"]' );
		this.warning = root.querySelector( '[id$="-warning"]' );
		this.box = root.querySelector( '.communitykit-audience' );
		this.label = this.box ? this.box.querySelector( 'label' ) : null;
		this.textOf = textOf;
		this.timer = 0;
		root.communityKitAudienceList = this;
		this.fit();
		this.paint();
		this.ask();
	}

	/*
	 * The post form's measure: the words go in the list ("Seen by: …") where
	 * the look wants it (Nouveau, Buddy Classic on a phone) or where the label
	 * and the list can't share the line.
	 */
	List.prototype.fit = function () {
		var inList;
		if ( ! this.box || ! this.label ) {
			return;
		}
		this.put( false );
		inList = A.wantsList( this.box ) || A.overflows( this.box );
		if ( inList ) {
			this.put( true );
		}
	};

	List.prototype.put = function ( inList ) {
		Array.prototype.forEach.call( this.select.options, function ( option ) {
			var name = A.cfg.names[ option.value ] || option.textContent;
			option.textContent = inList ? A.format( A.cfg.strings.seenBy, name ) : name;
		} );
		this.label.classList.toggle( 'bp-screen-reader-text', inList );
		this.box.classList.toggle( 'communitykit-audience--in-list', inList );
	};

	List.prototype.names = function () {
		return this.textOf ? A.mentioned( this.textOf() ) : ( this.data.mentions || [] );
	};

	List.prototype.place = function () {
		return this.data.name || A.cfg.strings.thisGroup;
	};

	List.prototype.paint = function () {
		var level = this.select.value,
			changed = level !== this.data.current,
			means = changed ? A.meaning( level, this.place() ) : { text: '', small: '' },
			note = changed && this.data.notes ? this.data.notes[ level ] || '' : '',
			warning = A.warningText( level, this.data.group, this.place(), this.names() ),
			span;

		this.means.textContent = means.text;
		if ( means.text && means.small ) {
			span = document.createElement( 'span' );
			span.className = 'communitykit-audience-note__small';
			span.textContent = means.small;
			this.means.appendChild( document.createTextNode( ' ' ) );
			this.means.appendChild( span );
		}
		if ( note ) {
			this.means.appendChild( document.createTextNode( ( means.text ? ' ' : '' ) + note ) );
		}
		this.means.hidden = ! this.means.textContent;
		if ( this.warning.textContent !== warning ) {
			this.warning.textContent = warning;
		}
		this.warning.hidden = ! warning;
		return warning;
	};

	List.prototype.lines = function () {
		return [ this.means, this.warning ].filter( function ( p ) {
			return ! p.hidden;
		} ).map( function ( p ) {
			return p.textContent;
		} ).join( ' ' );
	};

	/* Asks about mentioned names, a moment after the last key. */
	List.prototype.ask = function () {
		var self = this;
		window.clearTimeout( this.timer );
		this.timer = window.setTimeout( function () {
			A.lookup( self.data.group, self.names(), function () {
				var before = self.warning.textContent;
				if ( document.documentElement.contains( self.root ) && self.paint() !== before ) {
					A.say( self.warning.textContent );
				}
			} );
		}, 500 );
	};

	List.prototype.typed = function () {
		this.paint();
		this.ask();
	};

	/* The list as the server has it now, in place of this one. */
	function fresh( list, html, textOf ) {
		var $box = $( $.parseHTML( String( html || '' ), document, false ) ).filter( '.communitykit-audience-edit' ).add( $( $.parseHTML( String( html || '' ), document, false ) ).find( '.communitykit-audience-edit' ) ).first(),
			focused = document.activeElement === list.select;
		if ( ! $box.length ) {
			return list;
		}
		$( list.root ).replaceWith( $box );
		list = new List( $box[ 0 ], textOf );
		if ( focused ) {
			list.select.focus();
		}
		return list;
	}

	// Turning the phone, a narrower column: measure again.
	$( window ).on( 'resize', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '.communitykit-audience-edit' ), function ( root ) {
			if ( root.communityKitAudienceList ) {
				root.communityKitAudienceList.fit();
			}
		} );
	} );

	$( document ).on( 'change', '.communitykit-audience-edit select', function () {
		var root = this.closest( '.communitykit-audience-edit' ),
			list = root && root.communityKitAudienceList;
		if ( ! list ) {
			return;
		}
		list.paint();
		A.say( list.lines() );
		list.ask();
		// Edit Activity's Cancel asks first.
		this.dispatchEvent( new window.CustomEvent( 'communitykit-edit-form:change', { bubbles: true } ) );
	} );

	/* ---------- in Edit Activity's form ---------- */

	function textOfForm( form ) {
		var textarea = form.querySelector( 'textarea' );
		return function () {
			var field = composer && textarea ? composer.field( textarea ) : null;
			return field ? field.getText() : ( textarea ? textarea.value : '' );
		};
	}

	document.addEventListener( 'communitykit-edit-form:open', function ( e ) {
		var form = e.target,
			root = form.querySelector ? form.querySelector( '.communitykit-audience-edit[data-communitykit-audience-edit]' ) : null,
			list;
		if ( ! root ) {
			return;
		}
		list = new List( root, textOfForm( form ) );
		// The text box, or the Rich Text Editor's surface in its place.
		$( form ).on( 'input.communityKitAudience keyup.communityKitAudience', function ( event ) {
			var now = form.querySelector( '.communitykit-audience-edit' );
			if ( now && now.communityKitAudienceList && ! now.contains( event.target ) ) {
				now.communityKitAudienceList.typed();
			}
		} );
		form.communityKitAudienceList = list;
	} );

	// A refused save (somebody replied meanwhile): the list as it is now.
	$( document ).ajaxComplete( function ( e, xhr, options ) {
		var data = options && options.data,
			id,
			form,
			root;
		if ( ! ( data instanceof window.FormData ) || 'communitykit_edit_activity_save' !== data.get( 'action' ) || ( xhr.responseJSON && xhr.responseJSON.success ) || ! data.has( 'communitykit_audience' ) ) {
			return;
		}
		id = String( data.get( 'activity_id' ) );
		form = document.querySelector( '.communitykit-edit-form[data-communitykit-edit-form="' + id + '"]' );
		root = form && form.querySelector( '.communitykit-audience-edit' );
		if ( ! root || ! root.communityKitAudienceList ) {
			return;
		}
		$.post( A.cfg.ajax, { action: 'communitykit_audience_box', nonce: A.cfg.nonce, activity_id: id } ).done( function ( answer ) {
			var now = form.querySelector( '.communitykit-audience-edit' );
			if ( answer && answer.success && now && now.communityKitAudienceList ) {
				fresh( now.communityKitAudienceList, answer.data.html, textOfForm( form ) );
			}
		} );
	} );

	/* ---------- the entry action ---------- */

	function entryOf( id ) {
		return document.getElementById( 'activity-' + id );
	}

	/* Where the list goes: under the post's text, before its buttons. */
	function placeIn( entry, node ) {
		var content = entry.querySelector( '.activity-content' ) || entry,
			inner = content.querySelector( ':scope > .activity-inner' ),
			meta = content.querySelector( ':scope > .activity-meta' ) || entry.querySelector( '.activity-meta' );
		if ( inner ) {
			// In line with the text: its own room at the sides, from the theme.
			node.style.paddingInlineStart = window.getComputedStyle( inner ).paddingInlineStart;
			node.style.paddingInlineEnd = window.getComputedStyle( inner ).paddingInlineEnd;
			node.style.marginInlineStart = window.getComputedStyle( inner ).marginInlineStart;
			inner.after( node );
		} else if ( meta && meta.parentNode ) {
			meta.parentNode.insertBefore( node, meta );
		} else {
			content.appendChild( node );
		}
	}

	function close( focus, message ) {
		var current = opened;
		if ( ! current ) {
			return;
		}
		opened = null;
		$( current.form ).remove();
		current.button.setAttribute( 'aria-expanded', 'false' );
		if ( focus && document.documentElement.contains( current.button ) ) {
			current.button.focus();
		}
		A.say( message );
	}

	/* The words after the time of the post. */
	function mark( id, html ) {
		var entry = entryOf( id ),
			header = entry && entry.querySelector( '.activity-header' ),
			lines,
			where;
		if ( ! header ) {
			return;
		}
		$( header ).find( '.communitykit-audience-mark' ).remove();
		if ( ! html ) {
			return;
		}
		lines = header.querySelectorAll( 'p' );
		where = lines.length ? lines[ lines.length - 1 ] : header;
		$( where ).append( $.parseHTML( String( html ), document, false ) );
	}

	function open( button, id ) {
		var entry = entryOf( id );
		if ( ! entry || 'true' === button.getAttribute( 'aria-busy' ) ) {
			return;
		}
		if ( opened ) {
			if ( opened.id === id ) {
				opened.list.select.focus();
				return;
			}
			close( false, '' );
		}
		button.setAttribute( 'aria-busy', 'true' );
		A.say( strings.loading );
		$.post( A.cfg.ajax, { action: 'communitykit_audience_box', nonce: A.cfg.nonce, activity_id: id, form: 1 } ).done( function ( answer ) {
			var $form;
			if ( ! answer || ! answer.success ) {
				A.say( strings.error );
				return;
			}
			$form = $( $.parseHTML( String( answer.data.html ), document, false ) ).filter( 'form' );
			if ( ! $form.length ) {
				return;
			}
			placeIn( entry, $form[ 0 ] );
			opened = { id: id, button: button, form: $form[ 0 ], list: new List( $form.find( '.communitykit-audience-edit' )[ 0 ], null ) };
			button.setAttribute( 'aria-expanded', 'true' );
			opened.list.select.focus();
		} ).fail( function ( xhr ) {
			var json = xhr && xhr.responseJSON;
			A.say( json && json.data && json.data.message ? json.data.message : strings.error );
		} ).always( function () {
			button.removeAttribute( 'aria-busy' );
		} );
	}

	function save() {
		var current = opened,
			level,
			$fields,
			$message;
		if ( ! current ) {
			return;
		}
		level = current.list.select.value;
		if ( level === current.list.data.current ) {
			close( true, strings.cancel );
			return;
		}
		$message = $( current.form ).find( '.communitykit-audience-change__message' ).text( '' );
		$fields = $( current.form ).find( 'select, input[type="submit"], button' ).prop( 'disabled', true );
		current.form.setAttribute( 'aria-busy', 'true' );
		A.say( strings.saving );
		$.post( A.cfg.ajax, { action: 'communitykit_audience_change', nonce: A.cfg.nonce, activity_id: current.id, level: level } ).done( function ( answer ) {
			if ( ! answer || ! answer.success ) {
				$message.text( strings.error );
				return;
			}
			mark( current.id, answer.data.mark );
			close( true, strings.saved );
		} ).fail( function ( xhr ) {
			var json = xhr && xhr.responseJSON;
			$message.text( json && json.data && json.data.message ? json.data.message : strings.error );
			if ( json && json.data && json.data.html && opened === current ) {
				// The old choice again, with what is not available now.
				current.list = fresh( current.list, json.data.html, null );
			}
		} ).always( function () {
			current.form.removeAttribute( 'aria-busy' );
			$fields.prop( 'disabled', false );
		} );
	}

	if ( window.communityKit.entryActions ) {
		window.communityKit.entryActions.on( 'audience', function ( button, id ) {
			open( button, id );
		} );
	}

	$( document )
		.on( 'submit', '.communitykit-audience-change', function ( e ) {
			e.preventDefault();
			save();
		} )
		.on( 'click', '.communitykit-audience-change__cancel', function ( e ) {
			e.preventDefault();
			close( true, strings.cancel );
		} )
		// bp-legacy's Cancel and the action itself are links with role="button":
		// Space presses them as it presses a button.
		.on( 'keydown', 'a.communitykit-audience-change__cancel[role="button"], a[data-communitykit-action="audience"]', function ( e ) {
			if ( ' ' === e.key || 'Spacebar' === e.key ) {
				e.preventDefault();
				this.click();
			}
		} )
		.on( 'keydown', '.communitykit-audience-change', function ( e ) {
			if ( 'Escape' === e.key && opened ) {
				e.preventDefault();
				if ( composer && composer.ownEscape ) {
					composer.ownEscape( e );
				}
				close( true, strings.cancel );
			}
		} );
}( jQuery, window, document ) );
