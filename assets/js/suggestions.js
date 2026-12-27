/**
 * CommunityKit: the suggestion list of the activity forms
 * (includes/mentions/suggestions.php), shared by Mentions (@, mentions.js)
 * and Hashtags (#, hashtags-suggestions.js). Global
 * communityKit.suggestions.
 *
 * A module registers a source with communityKit.suggestions.register():
 *
 * - id (string): the list's id is communitykit-<id>-list.
 * - fields (string): CSS selectors of the textareas it works in.
 * - label (string): the list's name for screen readers.
 * - delay (number): the pause in the typing before load(), in ms.
 * - term( before, field ): what is being typed just before the caret as
 *   { length, term } (length: the characters to replace), or null.
 * - key( term, field ): the term's key among the answers kept.
 * - load( term, field ): a promise of the items, or of null (no answer).
 * - fromKept( term, find ): optional; the items worked out from an answer
 *   kept before (find( key )), or null.
 * - fits( item, term ): optional; whether an item still answers the term.
 *   A list with one that does not closes until the new answer is there.
 * - group( item ): optional; the heading the item goes under.
 * - fill( option, item, el ): puts the item's content in its option.
 * - text( item ): what is inserted, without the space after it.
 * - first( items, term ): optional; the index of the active option, the
 *   first by default. -1: none until Down or Up, so Enter and Tab keep
 *   doing what they do in the field.
 * - none (string): said when nothing is found; without it the list closes.
 * - found( count ), inserted( text ): what a screen reader hears.
 * - takeOver( textarea ): optional; run when a field is set up and on every
 *   key (Mentions removes BuddyPress's own list).
 *
 * Everything is delegated from the document, so forms that arrive later
 * (Nouveau's stream and its rebuilt post form, "Load more") need nothing; a
 * field is set up the first time it gets the focus. It becomes a combobox
 * (aria-autocomplete="list", aria-expanded, aria-controls,
 * aria-activedescendant) for a listbox; a status region announces how many
 * were found. Up and Down move, Enter or Tab insert, Escape closes; a click
 * or a tap inserts too. One list is open at a time.
 *
 * Every field is read and written through the text field of the interface
 * layer (communityKit.composer.field(), docs/foundation/ui.md): the textarea
 * itself, or the Rich Text Editor's surface over it. The combobox attributes
 * go on the element the member types in (field.el), the list opens under
 * the caret (field.caretRect()), and the choice is written with
 * replaceBeforeCaret().
 *
 * No library.
 */
( function () {
	'use strict';

	var sources = [],
		lists = {},
		state = { source: null, field: null, length: 0, term: '', items: [], active: -1, timer: 0, seq: 0 },
		status, uid = 0;

	window.communityKit = window.communityKit || {};
	if ( window.communityKit.suggestions ) {
		return;
	}

	/**
	 * Creates an element.
	 *
	 * @param {string} tag   Tag name.
	 * @param {Object} attrs Attributes.
	 * @param {string} text  Text content.
	 * @return {HTMLElement} The element.
	 */
	function el( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( name ) {
			node.setAttribute( name, attrs[ name ] );
		} );
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	/**
	 * A source's listbox, created with the status region on first use.
	 *
	 * @param {Object} source Source.
	 * @return {HTMLElement} The listbox.
	 */
	function listOf( source ) {
		var list = lists[ source.id ];
		if ( list ) {
			return list;
		}
		list = el( 'div', { id: 'communitykit-' + source.id + '-list', class: 'communitykit-suggestions', role: 'listbox', 'aria-label': source.label, hidden: '' } );
		lists[ source.id ] = list;
		document.body.appendChild( list );
		if ( ! status ) {
			status = el( 'div', { class: 'communitykit-suggestions__sr', role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true' } );
			document.body.appendChild( status );
		}

		// Keep the focus in the field.
		list.addEventListener( 'mousedown', function ( e ) {
			e.preventDefault();
		} );
		list.addEventListener( 'click', function ( e ) {
			var option = e.target.closest( '[role="option"]' );
			if ( option ) {
				choose( parseInt( option.getAttribute( 'data-index' ), 10 ) );
			}
		} );
		return list;
	}

	/**
	 * The open list, if any.
	 *
	 * @return {?HTMLElement} Listbox.
	 */
	function openList() {
		var list = state.source ? lists[ state.source.id ] : null;
		return list && ! list.hidden ? list : null;
	}

	/**
	 * The sources that work in a field.
	 *
	 * @param {HTMLElement} area Textarea.
	 * @return {Object[]} Sources.
	 */
	function sourcesOf( area ) {
		return sources.filter( function ( source ) {
			return area.matches( source.fields );
		} );
	}

	/**
	 * Whether a field is one of ours.
	 *
	 * @param {Element} field Element.
	 * @return {boolean} Whether.
	 */
	function isField( field ) {
		return !! field && 'TEXTAREA' === field.tagName && sourcesOf( field ).length > 0;
	}

	/**
	 * The textarea behind an event's target: the target itself, or the one
	 * the Rich Text Editor's surface stands for.
	 *
	 * @param {EventTarget} node Target.
	 * @return {?HTMLElement} Textarea of one of our fields, or null.
	 */
	function areaOf( node ) {
		var host;
		if ( ! node || 1 !== node.nodeType ) {
			return null;
		}
		host = node.closest ? node.closest( '[data-communitykit-field]' ) : null;
		node = host && host.communityKitTextarea ? host.communityKitTextarea : node;
		return isField( node ) ? node : null;
	}

	/**
	 * The text field of a textarea.
	 *
	 * @param {HTMLElement} area Textarea.
	 * @return {?Object} Field.
	 */
	function fieldOf( area ) {
		var c = window.communityKit && window.communityKit.composer;
		return area && c && c.field ? c.field( area ) : null;
	}

	/**
	 * Lets the sources take a field over from another list.
	 *
	 * @param {HTMLElement} area Textarea.
	 */
	function takeOver( area ) {
		sourcesOf( area ).forEach( function ( source ) {
			if ( source.takeOver ) {
				source.takeOver( area );
			}
		} );
	}

	/**
	 * Makes a field a combobox, once.
	 *
	 * @param {HTMLElement} area Textarea.
	 */
	function setUp( area ) {
		var field = fieldOf( area );
		takeOver( area );
		if ( ! field ) {
			return;
		}
		if ( ! area.communityKitSuggestions ) {
			area.communityKitSuggestions = true;
			// Every change: typing, a tool, a reset (an input event on the
			// textarea, which the editor fires too).
			field.onChange( function () {
				update( field );
			} );
		}
		dress( field );
	}

	/**
	 * The combobox attributes on the element the member types in. A field's
	 * element changes when the Rich Text Editor takes a textarea over after
	 * the first focus (reply forms): update() asks again.
	 *
	 * @param {Object} field Text field.
	 */
	function dress( field ) {
		var box = field.el;
		if ( ! box || box.hasAttribute( 'data-communitykit-suggestions' ) ) {
			return;
		}
		box.setAttribute( 'data-communitykit-suggestions', '1' );
		box.setAttribute( 'role', 'combobox' );
		box.setAttribute( 'aria-multiline', 'true' );
		box.setAttribute( 'aria-autocomplete', 'list' );
		box.setAttribute( 'aria-haspopup', 'listbox' );
		box.setAttribute( 'aria-expanded', 'false' );
		box.setAttribute( 'aria-controls', listOf( sourcesOf( field.textarea )[ 0 ] ).id );
	}

	/**
	 * Whether text is selected in a field (then there is no list).
	 *
	 * @param {Object} field Text field.
	 * @return {boolean} Whether.
	 */
	function hasSelection( field ) {
		var sel = window.getSelection ? window.getSelection() : null;
		return 'TEXTAREA' === field.el.tagName ? field.el.selectionStart !== field.el.selectionEnd : !! ( sel && ! sel.isCollapsed );
	}

	/**
	 * What is being typed before the caret, and for which source.
	 *
	 * @param {Object} field Text field.
	 * @return {?{source: Object, length: number, term: string}} Or null.
	 */
	function termAt( field ) {
		var before, found = null;
		if ( hasSelection( field ) ) {
			return null;
		}
		before = field.textBeforeCaret( 64 );
		sourcesOf( field.textarea ).some( function ( source ) {
			var at = source.term( before, field );
			found = at ? { source: source, length: at.length, term: at.term } : null;
			return !! found;
		} );
		return found;
	}

	/** Closes the list. */
	function close() {
		var list = openList();
		clearTimeout( state.timer );
		state.seq++;
		if ( state.field ) {
			state.field.el.setAttribute( 'aria-expanded', 'false' );
			state.field.el.removeAttribute( 'aria-activedescendant' );
		}
		if ( list ) {
			list.hidden = true;
			list.textContent = '';
		}
		state.items = [];
		state.active = -1;
	}

	/** Puts the list under the caret, inside the window. */
	function place() {
		var list = openList(),
			box = state.field.el.getBoundingClientRect(),
			caret = state.field.caretRect() || box,
			width = Math.max( Math.min( box.width, 360 ), 220 ),
			viewW = document.documentElement.clientWidth,
			// Right-to-left, the text goes on to the left of the caret.
			start = 'rtl' === window.getComputedStyle( state.field.el ).direction ? caret.left - width : caret.left,
			left = Math.max( 4, Math.min( start, viewW - width - 4 ) );
		list.style.top = ( caret.bottom + window.pageYOffset + 2 ) + 'px';
		list.style.left = ( left + window.pageXOffset ) + 'px';
		list.style.width = width + 'px';
	}

	/**
	 * Marks an option active.
	 *
	 * @param {number} index Option index.
	 */
	function activate( index ) {
		var options = openList().querySelectorAll( '[role="option"]' );
		if ( ! options.length ) {
			return;
		}
		state.active = ( index + options.length ) % options.length;
		Array.prototype.forEach.call( options, function ( option, i ) {
			option.setAttribute( 'aria-selected', String( i === state.active ) );
		} );
		state.field.el.setAttribute( 'aria-activedescendant', options[ state.active ].id );
		options[ state.active ].scrollIntoView( { block: 'nearest' } );
	}

	/**
	 * Says something in the status region.
	 *
	 * @param {string} text Text.
	 */
	function announce( text ) {
		status.textContent = '';
		// A new node, so the same text is announced again.
		window.setTimeout( function () {
			status.textContent = text;
		}, 30 );
	}

	/**
	 * Shows what was found.
	 *
	 * @param {Array} items Suggestions.
	 */
	function render( items ) {
		var source = state.source,
			list = listOf( source ),
			groups = {},
			first;
		if ( ! items.length && ! source.none ) {
			close();
			return;
		}
		state.field.el.setAttribute( 'aria-controls', list.id );
		list.textContent = '';
		state.items = items;
		state.active = -1;

		if ( ! items.length ) {
			list.appendChild( el( 'div', { class: 'communitykit-suggestions__empty', role: 'presentation' }, source.none ) );
			list.hidden = false;
			state.field.el.setAttribute( 'aria-expanded', 'false' );
			state.field.el.removeAttribute( 'aria-activedescendant' );
			place();
			announce( source.none );
			return;
		}

		items.forEach( function ( item, i ) {
			var heading = source.group ? source.group( item ) : '',
				parent = groups[ heading ] || list,
				option, label;
			if ( heading && ! groups[ heading ] ) {
				label = 'communitykit-' + source.id + '-group-' + ( ++uid );
				parent = el( 'div', { class: 'communitykit-suggestions__group', role: 'group', 'aria-labelledby': label } );
				parent.appendChild( el( 'div', { class: 'communitykit-suggestions__heading', id: label, role: 'presentation' }, heading ) );
				groups[ heading ] = parent;
				list.appendChild( parent );
			}
			option = el( 'div', { class: 'communitykit-suggestions__option', role: 'option', id: 'communitykit-' + source.id + '-option-' + ( ++uid ), 'aria-selected': 'false', 'data-index': String( i ) } );
			source.fill( option, item, el );
			parent.appendChild( option );
		} );

		list.hidden = false;
		state.field.el.setAttribute( 'aria-expanded', 'true' );
		place();
		first = source.first ? source.first( items, state.term ) : 0;
		if ( first >= 0 ) {
			activate( first );
		} else {
			state.field.el.removeAttribute( 'aria-activedescendant' );
		}
		announce( source.found( items.length ) );
	}

	/** Shows the answer for the current term: one kept before, or a new one. */
	function lookUp() {
		var field = state.field,
			source = state.source,
			term = state.term,
			key = source.key( term, field ),
			seq = ++state.seq;

		function kept( wanted ) {
			return source.kept[ wanted ] || null;
		}

		if ( ! kept( key ) && source.fromKept ) {
			source.kept[ key ] = source.fromKept( term, kept );
		}
		if ( kept( key ) ) {
			render( kept( key ) );
			return;
		}
		source.load( term, field ).then( function ( items ) {
			if ( ! Array.isArray( items ) ) {
				return;
			}
			source.kept[ key ] = items;
			// Still what the member is looking for.
			if ( seq === state.seq && field === state.field && document.activeElement === field.el ) {
				render( items );
			}
		} ).catch( function () {} );
	}

	/**
	 * Reacts to typing: opens, updates or closes the list.
	 *
	 * @param {Object} field Text field.
	 */
	function update( field ) {
		var at;
		dress( field );
		at = termAt( field );
		if ( ! at ) {
			close();
			return;
		}
		if ( state.field !== field || state.source !== at.source ) {
			close();
		}
		if ( at.source.fits && state.items.some( function ( item ) {
			return ! at.source.fits( item, at.term );
		} ) ) {
			close();
		}
		state.source = at.source;
		state.field = field;
		state.length = at.length;
		if ( at.term === state.term && openList() ) {
			return;
		}
		state.term = at.term;
		clearTimeout( state.timer );
		state.timer = window.setTimeout( lookUp, at.source.delay );
	}

	/**
	 * Inserts the chosen item.
	 *
	 * @param {number} index Item index.
	 */
	function choose( index ) {
		var field = state.field,
			source = state.source,
			item = state.items[ index ],
			at, text;
		if ( ! field || ! item ) {
			return;
		}
		text = source.text( item );
		// Where the term is now (the member may have typed on meanwhile).
		at = termAt( field );
		close();
		state.term = '';
		// Plain text in both kinds of field: the editor stores it as typed,
		// and it is linked when the post is saved or shown.
		field.replaceBeforeCaret( at ? at.length : state.length, text + ' ' );
		field.focus();
		announce( source.inserted( text ) );
	}

	document.addEventListener( 'focusin', function ( e ) {
		var area = areaOf( e.target );
		if ( area ) {
			setUp( area );
		}
	} );

	// A field changed before it had the focus (a script filled it).
	document.addEventListener( 'input', function ( e ) {
		var area = areaOf( e.target );
		if ( area && ! area.communityKitSuggestions ) {
			setUp( area );
			update( fieldOf( area ) );
		}
	} );

	document.addEventListener( 'focusout', function ( e ) {
		if ( state.field && e.target === state.field.el ) {
			close();
		}
	} );

	// Capture: before the packs' own keydown handlers (Ctrl+Enter posts,
	// Escape closes a reply form or the edit box) and before the Rich Text
	// Editor's (Enter would also break the line, Tab, the arrows).
	document.addEventListener( 'keydown', function ( e ) {
		var area = areaOf( e.target );
		if ( ! area ) {
			return;
		}
		takeOver( area );
		if ( ! state.field || e.target !== state.field.el || ! openList() ) {
			return;
		}
		if ( 'Escape' === e.key ) {
			close();
			// Only the list's: not Buddy Classic's, which folds the form.
			window.communityKit.composer.ownEscape( e );
		} else if ( ! state.items.length || e.altKey || e.ctrlKey || e.metaKey ) {
			return;
		} else if ( 'ArrowDown' === e.key ) {
			activate( state.active + 1 );
		} else if ( 'ArrowUp' === e.key ) {
			activate( Math.max( state.active, 0 ) - 1 );
		} else if ( ( 'Enter' === e.key || 'Tab' === e.key ) && state.active >= 0 && ! e.shiftKey ) {
			choose( state.active );
		} else {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
	}, true );

	// Moving the caret with the mouse or arrows outside a term closes the list.
	document.addEventListener( 'click', function ( e ) {
		if ( state.field && areaOf( e.target ) && state.field.el.contains( e.target ) ) {
			update( state.field );
		}
	} );

	window.addEventListener( 'resize', function () {
		if ( state.field && openList() ) {
			place();
		}
	} );

	window.communityKit.suggestions = {
		/**
		 * Adds a source (see the top of this file).
		 *
		 * @param {Object} source Source.
		 */
		register: function ( source ) {
			source.kept = {};
			sources.push( source );
		}
	};
}() );
