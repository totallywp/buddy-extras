/**
 * CommunityKit: Edit Activity.
 *
 * The Edit button of a post or reply (includes/edit-activity/edit-activity.php)
 * opens an edit form in place of its text: the text, and the fields others
 * added (PHP filter communitykit_edit_activity_fields). Save sends the form,
 * every field with a name (admin-ajax communitykit_edit_activity_save), and
 * puts the entry as the stream shows it in place of the old one; Cancel (or
 * Escape) puts the old text back. One form at a time. The button says whether its form is open
 * (aria-expanded); after saving or cancelling the focus returns to it, and a
 * polite status region says what happened.
 *
 * For the scripts of those fields, DOM events on the form element; they
 * bubble, so one listener on document is enough:
 *
 * - communitykit-edit-form:open: the form is in the page. Set your field up.
 *   detail: { id, comment } (the post's id, whether it is a reply).
 * - communitykit-edit-form:save: the member pressed Save, nothing is sent
 *   yet. Not ready (an upload is running)? Call event.preventDefault() and
 *   set event.detail.message to what the member should read; they press Save
 *   again later. detail: { id, comment, message }.
 * - communitykit-edit-form:close: the form is about to go. Clean up.
 *   detail: { id, comment, saved }: saved is true after a successful save,
 *   false when the changes are dropped.
 * - communitykit-edit-form:change: the other way round. Dispatch it, with
 *   bubbles, on your field or on the form when the member changed something,
 *   so closing the form asks "Discard your changes?" first.
 *
 *     document.addEventListener( 'communitykit-edit-form:save', function ( e ) {
 *         if ( e.target.querySelector( '.my-field.is-loading' ) ) {
 *             e.preventDefault();
 *             e.detail.message = 'Please wait until the map has loaded.';
 *         }
 *     } );
 *
 * After a save, once the new entry is in the page, document gets the jQuery
 * event communitykit-activity-edited (post id, entry).
 *
 * @package CommunityKit
 * @license GPL-3.0-or-later
 */
( function ( $, window, document ) {
	'use strict';

	var settings = window.CommunityKitEditActivity || {},
		strings = settings.strings || {},
		open = null,
		$status = null,
		// What saving disables: Save is an input in bp-legacy and Nouveau.
		FIELDS = 'button, input[type="submit"], textarea';

	/**
	 * Announces a message to screen readers.
	 *
	 * @param {string} text Message.
	 */
	function speak( text ) {
		if ( ! $status ) {
			$status = $( '<div class="communitykit-screen-reader-text" role="status" aria-live="polite"></div>' ).appendTo( document.body );
		}
		$status.text( '' );
		window.setTimeout( function () {
			$status.text( text || '' );
		}, 50 );
	}

	/**
	 * What an Edit button edits: the element with the text (hidden while
	 * editing) and where the form goes.
	 *
	 * @param {jQuery} $button Edit button.
	 * @return {Object|null} { id, comment, $item, $target }
	 */
	function targetOf( $button ) {
		var id = parseInt( $button.attr( 'data-communitykit-edit-activity' ), 10 ),
			comment = '1' === $button.attr( 'data-communitykit-edit-comment' ),
			$item,
			$target;

		if ( comment ) {
			$item = $( '#acomment-' + id );
			$target = $item.children( '.acomment-content' ).first();
		} else {
			$item = $( '#activity-' + id );
			$target = $item.find( '.activity-content' ).first().children( '.activity-inner' ).first();
			if ( ! $target.length ) {
				$target = $item.find( '.activity-content' ).first().children( '.activity-header' ).first();
				$target = $target.length ? $target : $item.find( '.activity-content' ).first();
				$target.data( 'communityKitKeep', true );
			}
		}

		return $item.length && $target.length ? { id: id, comment: comment, $item: $item, $target: $target, $button: $button } : null;
	}

	/**
	 * Tells the form's fields what happens (see the top of this file).
	 *
	 * @param {Object} current The open form.
	 * @param {string} name    open, save or close.
	 * @param {Object} detail  More than the post's id and whether it is a reply.
	 * @return {Event} The event, after its listeners ran.
	 */
	function tell( current, name, detail ) {
		var event = new window.CustomEvent( 'communitykit-edit-form:' + name, {
			bubbles: true,
			cancelable: 'save' === name,
			detail: $.extend( { id: current.id, comment: current.comment }, detail )
		} );
		current.form.dispatchEvent( event );
		return event;
	}

	/**
	 * Closes the open form and shows the text again.
	 *
	 * @param {boolean} focus Whether to return the focus to the Edit button.
	 */
	function close( focus ) {
		var current = open;

		if ( ! current ) {
			return;
		}
		open = null;
		tell( current, 'close', { saved: false } );
		current.$form.remove();
		if ( ! current.$target.data( 'communityKitKeep' ) ) {
			current.$target.prop( 'hidden', false );
		}
		current.$button.attr( 'aria-expanded', 'false' ).prop( 'disabled', false );
		if ( focus ) {
			current.$button.trigger( 'focus' );
		}
	}

	/**
	 * Whether the open form has changes to lose: one of its fields said so,
	 * or its text differs from what it opened with (the field's value: the
	 * Rich Text Editor keeps the textarea up to date).
	 *
	 * @return {boolean}
	 */
	function changed() {
		return !! open && ( open.dirty || open.$text.val() !== open.text );
	}

	/**
	 * Sends a request to admin-ajax.
	 *
	 * @param {Object|FormData} data Fields.
	 * @return {jQuery.Deferred}
	 */
	function request( data ) {
		return $.ajax( {
			url: settings.ajaxUrl,
			type: 'POST',
			data: data,
			dataType: 'json',
			processData: ! ( data instanceof window.FormData ),
			contentType: data instanceof window.FormData ? false : 'application/x-www-form-urlencoded; charset=UTF-8'
		} );
	}

	/**
	 * The message of a failed request.
	 *
	 * @param {Object} xhr jQuery XHR.
	 * @return {string}
	 */
	function errorOf( xhr ) {
		var json = xhr && xhr.responseJSON;
		return json && json.data && json.data.message ? json.data.message : strings.error;
	}

	/**
	 * Opens the edit form of a post or reply.
	 *
	 * @param {jQuery} $button Edit button.
	 */
	function edit( $button ) {
		var target = targetOf( $button );

		// A link (bp-legacy, Nouveau) cannot be disabled: ignore a second
		// press while its form is loading.
		if ( ! target || 'true' === $button.attr( 'aria-busy' ) ) {
			return;
		}
		if ( open ) {
			if ( open.$button.is( $button ) ) {
				open.$text.trigger( 'focus' );
				return;
			}
			if ( changed() && ! window.confirm( strings.confirm ) ) {
				return;
			}
			close( false );
		}

		$button.prop( 'disabled', true ).attr( 'aria-busy', 'true' );
		speak( strings.loading );
		request( { action: 'communitykit_edit_activity_form', nonce: settings.nonce, activity_id: target.id } )
			.done( function ( response ) {
				var $form,
					$text;
				if ( ! response || ! response.success ) {
					speak( strings.error );
					return;
				}
				$form = $( response.data.html );
				$text = $form.find( 'textarea' ).first(); // the fields of others come after it
				if ( target.$target.data( 'communityKitKeep' ) ) {
					target.$target.after( $form );
				} else {
					target.$target.prop( 'hidden', true ).after( $form );
				}
				// The text it opened with: "discard changes?" compares with it, so
				// a box changed and changed back (or never touched) asks nothing.
				open = $.extend( target, { $form: $form, form: $form.filter( 'form' ).add( $form.find( 'form' ) )[ 0 ], $text: $text, dirty: false, text: $text.val() } );
				$button.attr( 'aria-expanded', 'true' );
				tell( open, 'open' );
				$form.on( 'communitykit-edit-form:change', function () {
					if ( open ) {
						open.dirty = true;
					}
				} );
				// BuddyPress's @mention suggestions, as in its own forms.
				if ( $.fn.bp_mentions && window.bp && window.bp.mentions ) {
					$text.bp_mentions( window.bp.mentions.users || [] );
				}
				$text.trigger( 'focus' );
			} )
			.fail( function ( xhr ) {
				speak( errorOf( xhr ) );
				window.alert( errorOf( xhr ) );
			} )
			.always( function () {
				$button.prop( 'disabled', false ).removeAttr( 'aria-busy' );
			} );
	}

	/**
	 * Saves the open form and puts the edited entry in place.
	 */
	function save() {
		var current = open,
			ready,
			data,
			$message;

		if ( ! current ) {
			return;
		}
		$message = current.$form.find( '.communitykit-edit-form__message' );
		ready = tell( current, 'save', { message: '' } );
		if ( ready.defaultPrevented ) {
			$message.text( ready.detail.message || strings.wait );
			return;
		}

		// Every field with a name, then the four of this request.
		data = new window.FormData( current.form );
		data.set( 'action', 'communitykit_edit_activity_save' );
		data.set( 'nonce', settings.nonce );
		data.set( 'activity_id', String( current.id ) );
		data.set( 'content', current.$text.val() );

		current.$form.attr( 'aria-busy', 'true' ).find( FIELDS ).prop( 'disabled', true );
		$message.text( '' );
		speak( strings.saving );

		request( data )
			.done( function ( response ) {
				var html = response && response.success ? $.parseHTML( response.data.html, document, false ) : null,
					$fresh = html ? $( '<div></div>' ).append( html ) : $(),
					$part,
					$button;

				if ( ! response || ! response.success ) {
					$message.text( strings.error );
					return;
				}
				tell( current, 'close', { saved: true } );
				if ( current.comment ) {
					$part = $fresh.find( '#acomment-' + current.id ).children( '.acomment-content' ).first();
					if ( $part.length ) {
						current.$target.replaceWith( $part );
					}
				} else {
					$part = $fresh.find( '#activity-' + current.id + ' .activity-content' ).first();
					if ( $part.length ) {
						current.$item.find( '.activity-content' ).first().replaceWith( $part );
					}
				}
				open = null;
				current.$form.remove();
				current.$target.prop( 'hidden', false );
				// The fresh markup may hold a new Edit button (it sits in the
				// part that was replaced): focus the one on the page.
				$button = current.$item.find( '.communitykit-edit-button[data-communitykit-edit-activity="' + current.id + '"]' ).first();
				( $button.length ? $button : current.$button ).attr( 'aria-expanded', 'false' ).trigger( 'focus' );
				speak( strings.saved );
				$( document ).trigger( 'communitykit-activity-edited', [ current.id, current.$item ] );
			} )
			.fail( function ( xhr ) {
				$message.text( errorOf( xhr ) );
			} )
			.always( function () {
				current.$form.attr( 'aria-busy', 'false' ).find( FIELDS ).prop( 'disabled', false );
			} );
	}

	$( document )
		.on( 'click', '.communitykit-edit-button', function ( e ) {
			e.preventDefault();
			edit( $( this ) );
		} )
		.on( 'submit', '.communitykit-edit-form', function ( e ) {
			e.preventDefault();
			save();
		} )
		.on( 'click', '.communitykit-edit-form__cancel', function ( e ) {
			e.preventDefault();
			if ( changed() && ! window.confirm( strings.confirm ) ) {
				return;
			}
			close( true );
			speak( strings.cancel );
		} )
		// In bp-legacy and Nouveau, Edit (and bp-legacy's Cancel) are links
		// with role="button", as the pack prints its own: Space presses them
		// as it presses a button (Enter already follows the link's click).
		.on( 'keydown', 'a.communitykit-edit-button[role="button"], a.communitykit-edit-form__cancel[role="button"]', function ( e ) {
			if ( ' ' === e.key || 'Spacebar' === e.key ) {
				e.preventDefault();
				$( this ).trigger( 'click' );
			}
		} )
		.on( 'keydown', '.communitykit-edit-form', function ( e ) {
			if ( 'Escape' === e.key && open && ! $( e.target ).closest( '.atwho-view' ).length ) {
				e.preventDefault();
				if ( changed() && ! window.confirm( strings.confirm ) ) {
					return;
				}
				close( true );
				speak( strings.cancel );
			}
		} );
}( jQuery, window, document ) );
