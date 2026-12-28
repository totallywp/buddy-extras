/**
 * CommunityKit: the emoji picker (includes/emoji/emoji.php).
 *
 * One picker for the whole page, opened by:
 * - the "Add an emoji" tool of the post form (printed by the interface
 *   layer, includes/core/ui/composer-tools.php; Nouveau builds that form
 *   anew after every post, so clicks are delegated from the document);
 * - a small button this script adds next to the text field of reply forms
 *   (form.ac-form, cloned per entry by Nouveau) and of Edit Activity's edit
 *   box (form.communitykit-edit-form), when they appear.
 *
 * The picker is a non-modal dialog appended to the body (so its keys never
 * reach the form it writes into): a search field, the categories, and the
 * emoji as a grid (role grid, one tab stop, arrow keys, Home/End, Enter or
 * Space inserts, Escape closes and puts the focus back in the text field).
 * The emoji (assets/js/emoji-data.js) load the first time it opens. An emoji
 * goes in at the caret, replacing any selection, and the caret stays after
 * it. Recently used emoji are kept in localStorage, per browser.
 *
 * @package CommunityKit
 * @license GPL-3.0-or-later
 */
( function ( window, document ) {
	'use strict';

	var settings = window.communityKitEmoji || {},
		strings = settings.strings || {},
		labels = settings.categories || {},
		where = settings.where || {},
		COLS = 8,
		RECENT_KEY = 'communitykit_emoji_recent',
		RECENT_MAX = 24,
		data = null, // [ { id, items: [ { e, n, k } ] } ]
		loading = null,
		picker = null,
		state = { field: null, opener: null, restore: null, category: '', query: '' },
		uid = 0;

	/* ------------------------------------------------------------------ */
	/* Data                                                                */
	/* ------------------------------------------------------------------ */

	function parse( raw ) {
		return ( raw || [] ).map( function ( cat ) {
			return {
				id: cat.id,
				items: String( cat.emoji ).split( ';' ).map( function ( entry ) {
					var parts = entry.split( '|' );
					return { e: parts[ 0 ], n: parts[ 1 ] || '', k: parts[ 2 ] || '' };
				} )
			};
		} );
	}

	/**
	 * Loads assets/js/emoji-data.js once.
	 *
	 * @param {Function} done Called with true when the emoji are there.
	 */
	function load( done ) {
		var script;

		if ( data ) {
			done( true );
			return;
		}
		if ( window.communityKitEmojiData ) {
			data = parse( window.communityKitEmojiData );
			done( true );
			return;
		}
		if ( loading ) {
			loading.push( done );
			return;
		}
		loading = [ done ];
		script = document.createElement( 'script' );
		script.src = settings.data;
		script.async = true;
		script.onload = function () {
			var waiting = loading;
			loading = null;
			data = window.communityKitEmojiData ? parse( window.communityKitEmojiData ) : null;
			waiting.forEach( function ( fn ) {
				fn( !! data );
			} );
		};
		script.onerror = function () {
			var waiting = loading;
			loading = null;
			script.parentNode.removeChild( script );
			waiting.forEach( function ( fn ) {
				fn( false );
			} );
		};
		document.head.appendChild( script );
	}

	function byChar( ch ) {
		var found = null;
		( data || [] ).some( function ( cat ) {
			return cat.items.some( function ( item ) {
				if ( item.e === ch ) {
					found = item;
					return true;
				}
				return false;
			} );
		} );
		return found;
	}

	function recent() {
		var list = [];
		try {
			list = JSON.parse( window.localStorage.getItem( RECENT_KEY ) || '[]' );
		} catch ( e ) {
			list = [];
		}
		return Array.isArray( list ) ? list.filter( function ( ch ) {
			return 'string' === typeof ch && byChar( ch );
		} ) : [];
	}

	function remember( ch ) {
		var list = recent().filter( function ( c ) {
			return c !== ch;
		} );
		list.unshift( ch );
		try {
			window.localStorage.setItem( RECENT_KEY, JSON.stringify( list.slice( 0, RECENT_MAX ) ) );
		} catch ( e ) {
			// Private mode or full storage: nothing is remembered.
		}
	}

	function search( query ) {
		var words = query.toLowerCase().split( /\s+/ ).filter( Boolean ),
			out = [];
		data.forEach( function ( cat ) {
			cat.items.forEach( function ( item ) {
				var hay = item.n + ' ' + item.k;
				if ( words.every( function ( w ) {
					return -1 !== hay.indexOf( w );
				} ) ) {
					out.push( item );
				}
			} );
		} );
		return out;
	}

	/* ------------------------------------------------------------------ */
	/* The picker                                                          */
	/* ------------------------------------------------------------------ */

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

	function build() {
		var searchId = 'communitykit-emoji-search',
			head,
			close;

		picker = {};
		picker.root = el( 'div', { class: 'communitykit-emoji', role: 'dialog', 'aria-label': strings.dialog || 'Emoji', hidden: '' } );
		head = el( 'div', { class: 'communitykit-emoji__head' } );
		head.appendChild( el( 'label', { class: 'communitykit-emoji__sr', for: searchId }, strings.search ) );
		picker.search = el( 'input', { type: 'search', id: searchId, class: 'communitykit-emoji__search', placeholder: strings.search, autocomplete: 'off', spellcheck: 'false' } );
		head.appendChild( picker.search );
		close = el( 'button', { type: 'button', class: 'communitykit-emoji__close', 'aria-label': strings.close } );
		close.appendChild( el( 'span', { 'aria-hidden': 'true' }, '×' ) );
		head.appendChild( close );
		picker.root.appendChild( head );

		picker.cats = el( 'div', { class: 'communitykit-emoji__cats', role: 'group', 'aria-label': strings.dialog || 'Emoji' } );
		picker.root.appendChild( picker.cats );

		picker.title = el( 'p', { class: 'communitykit-emoji__title', id: 'communitykit-emoji-title', 'aria-hidden': 'true' } );
		picker.root.appendChild( picker.title );
		picker.grid = el( 'div', { class: 'communitykit-emoji__grid', role: 'grid', 'aria-labelledby': 'communitykit-emoji-title' } );
		picker.root.appendChild( picker.grid );
		picker.empty = el( 'p', { class: 'communitykit-emoji__empty', hidden: '' }, strings.none );
		picker.root.appendChild( picker.empty );
		document.body.appendChild( picker.root );
		// Outside the picker: it is still heard once the picker has closed.
		picker.status = el( 'div', { class: 'communitykit-emoji__sr', role: 'status', 'aria-live': 'polite' } );
		document.body.appendChild( picker.status );

		close.addEventListener( 'click', function () {
			hide( true );
		} );
		picker.search.addEventListener( 'input', function () {
			state.query = picker.search.value.trim();
			// Typed before the emoji arrived: the search runs once they are there.
			if ( ! data ) {
				return;
			}
			render();
			announce( state.query ? ( strings.found || '%d' ).replace( '%d', String( picker.grid.querySelectorAll( 'button' ).length ) ) : '' );
		} );
		picker.search.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key || ( 'Enter' === e.key && state.query ) ) {
				e.preventDefault();
				focusCell( 0 );
			}
		} );
		picker.cats.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( 'button[data-category]' );
			if ( button ) {
				state.category = button.getAttribute( 'data-category' );
				state.query = '';
				picker.search.value = '';
				render();
			}
		} );
		picker.grid.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( 'button[data-emoji]' );
			if ( button ) {
				insert( button.getAttribute( 'data-emoji' ), button.getAttribute( 'aria-label' ) );
			}
		} );
		picker.grid.addEventListener( 'keydown', gridKeys );
		picker.root.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				e.preventDefault();
				// Only the picker's: not Buddy Classic's, which folds the form.
				window.communityKit.composer.ownEscape( e );
				hide( true );
			}
		} );
		// Tabbing out of the picker, or clicking elsewhere, closes it.
		picker.root.addEventListener( 'focusout', function ( e ) {
			if ( e.relatedTarget && ! picker.root.contains( e.relatedTarget ) && e.relatedTarget !== state.opener ) {
				hide( false );
			}
		} );
		document.addEventListener( 'mousedown', function ( e ) {
			if ( isOpen() && ! picker.root.contains( e.target ) && ! ( state.opener && state.opener.contains( e.target ) ) ) {
				hide( false );
			}
		} );
		window.addEventListener( 'resize', function () {
			if ( isOpen() ) {
				place();
			}
		} );
	}

	function announce( text ) {
		picker.status.textContent = '';
		window.setTimeout( function () {
			picker.status.textContent = text || '';
		}, 50 );
	}

	function isOpen() {
		return !! picker && ! picker.root.hasAttribute( 'hidden' );
	}

	function renderCategories() {
		var list = recent().length ? [ { id: 'recent', items: [] } ].concat( data ) : data;

		picker.cats.textContent = '';
		list.forEach( function ( cat ) {
			var first = 'recent' === cat.id ? '\u{1F552}' : cat.items[ 0 ].e,
				button = el( 'button', { type: 'button', class: 'communitykit-emoji__cat', 'data-category': cat.id, 'aria-pressed': String( ! state.query && cat.id === state.category ), title: labels[ cat.id ] || cat.id } );
			button.appendChild( el( 'span', { 'aria-hidden': 'true' }, first ) );
			button.appendChild( el( 'span', { class: 'communitykit-emoji__sr' }, labels[ cat.id ] || cat.id ) );
			picker.cats.appendChild( button );
		} );
	}

	function items() {
		var cat;
		if ( state.query ) {
			return search( state.query );
		}
		if ( 'recent' === state.category ) {
			return recent().map( byChar );
		}
		cat = data.filter( function ( c ) {
			return c.id === state.category;
		} )[ 0 ] || data[ 0 ];
		state.category = cat.id;
		return cat.items;
	}

	function render() {
		var list = items(),
			row = null;

		renderCategories();
		picker.title.textContent = state.query ? strings.results : ( labels[ state.category ] || state.category );
		picker.grid.textContent = '';
		list.forEach( function ( item, i ) {
			var cell, button;
			if ( 0 === i % COLS ) {
				row = el( 'div', { role: 'row', class: 'communitykit-emoji__row' } );
				picker.grid.appendChild( row );
			}
			cell = el( 'span', { role: 'gridcell' } );
			button = el( 'button', { type: 'button', class: 'communitykit-emoji__item', 'data-emoji': item.e, 'aria-label': item.n, title: item.n, tabindex: 0 === i ? '0' : '-1' }, item.e );
			cell.appendChild( button );
			row.appendChild( cell );
		} );
		picker.empty.hidden = list.length > 0;
		picker.grid.hidden = ! list.length;
		// Search results take only the rows they need (a category keeps its
		// fixed height, so switching categories does not jump).
		picker.grid.classList.toggle( 'is-results', !! state.query );
	}

	function cells() {
		return Array.prototype.slice.call( picker.grid.querySelectorAll( 'button[data-emoji]' ) );
	}

	function focusCell( index ) {
		var all = cells();
		if ( ! all.length ) {
			return;
		}
		index = Math.max( 0, Math.min( all.length - 1, index ) );
		all.forEach( function ( b, i ) {
			b.setAttribute( 'tabindex', i === index ? '0' : '-1' );
		} );
		all[ index ].focus();
	}

	function gridKeys( e ) {
		var all = cells(),
			i = all.indexOf( document.activeElement ),
			moves = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: COLS, ArrowUp: -COLS };

		if ( -1 === i ) {
			return;
		}
		if ( Object.prototype.hasOwnProperty.call( moves, e.key ) ) {
			e.preventDefault();
			if ( 'ArrowUp' === e.key && i < COLS ) {
				picker.search.focus();
				return;
			}
			focusCell( i + moves[ e.key ] );
		} else if ( 'Home' === e.key ) {
			e.preventDefault();
			focusCell( e.ctrlKey ? 0 : i - ( i % COLS ) );
		} else if ( 'End' === e.key ) {
			e.preventDefault();
			focusCell( e.ctrlKey ? all.length - 1 : i - ( i % COLS ) + COLS - 1 );
		}
		// Enter and Space click the focused button.
	}

	/**
	 * Puts the picker under (or, without room, over) the button that opened it.
	 */
	function place() {
		var rect = state.opener.getBoundingClientRect(),
			width = picker.root.offsetWidth,
			height = picker.root.offsetHeight,
			viewW = document.documentElement.clientWidth,
			viewH = window.innerHeight,
			left = Math.max( 8, Math.min( rect.left, viewW - width - 8 ) ),
			top = rect.bottom + 4;

		if ( top + height > viewH && rect.top - height - 4 > 0 ) {
			top = rect.top - height - 4;
		}
		picker.root.style.left = ( left + window.pageXOffset ) + 'px';
		picker.root.style.top = ( top + window.pageYOffset ) + 'px';
	}

	/**
	 * The text field of a textarea (communityKit.composer.field(): the plain
	 * textarea, or the Rich Text Editor's surface over it).
	 *
	 * @param {HTMLElement} node Textarea (or an element in its form).
	 * @return {?Object} Field.
	 */
	function textField( node ) {
		var c = window.communityKit && window.communityKit.composer;
		return node && c && c.field ? c.field( node ) : null;
	}

	/**
	 * Opens the picker for a text field.
	 *
	 * @param {HTMLElement} opener The button.
	 * @param {HTMLElement} node   The textarea it writes into (or its field's element).
	 */
	function show( opener, node ) {
		var field = textField( node );
		if ( ! field ) {
			return;
		}
		if ( ! picker ) {
			build();
		}
		if ( isOpen() && state.opener === opener ) {
			hide( true );
			return;
		}
		if ( isOpen() ) {
			hide( false );
		}
		state.opener = opener;
		state.field = field;
		// Before the search field takes the focus (and, in the editor, the selection).
		state.restore = field.keepCaret();
		state.query = '';
		picker.search.value = '';
		opener.setAttribute( 'aria-expanded', 'true' );
		picker.root.removeAttribute( 'hidden' );
		picker.root.setAttribute( 'aria-busy', 'true' );
		picker.grid.textContent = '';
		picker.empty.hidden = false;
		picker.empty.textContent = strings.loading;
		place();
		// Typing can start at once; the search runs when the emoji are there.
		picker.search.focus();

		load( function ( ok ) {
			if ( state.opener !== opener || ! isOpen() ) {
				return;
			}
			picker.root.removeAttribute( 'aria-busy' );
			picker.empty.textContent = ok ? strings.none : strings.failed;
			if ( ! ok ) {
				return;
			}
			state.category = recent().length ? 'recent' : data[ 0 ].id;
			// Keep what the member typed while the emoji were loading.
			state.query = picker.search.value.trim();
			render();
			place();
			if ( document.activeElement !== picker.search ) {
				picker.search.focus();
			}
		} );
	}

	/**
	 * Closes the picker.
	 *
	 * @param {boolean} refocus Put the focus back in the text field.
	 */
	function hide( refocus ) {
		if ( ! isOpen() ) {
			return;
		}
		picker.root.setAttribute( 'hidden', '' );
		if ( state.opener ) {
			state.opener.setAttribute( 'aria-expanded', 'false' );
		}
		if ( refocus && state.field && state.restore && document.documentElement.contains( state.field.el ) ) {
			state.restore();
		}
	}

	/**
	 * Inserts an emoji at the caret (replacing the selection), keeps the caret
	 * after it and closes the picker.
	 *
	 * @param {string} ch   Emoji.
	 * @param {string} name Its name.
	 */
	function insert( ch, name ) {
		var field = state.field;

		if ( ! field || ! document.documentElement.contains( field.el ) ) {
			hide( false );
			return;
		}
		remember( ch );
		hide( false );
		// The caret where it was when the picker opened, then the emoji there:
		// insertText() leaves the caret after it and fires the change (an
		// input event on the textarea, which Nouveau's form model and the
		// reply forms see, as before).
		if ( state.restore ) {
			state.restore();
		}
		field.insertText( ch );
		state.restore = field.keepCaret();
		field.textarea.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
		announce( ( strings.inserted || '%s' ).replace( '%s', name || ch ) );
	}

	/* ------------------------------------------------------------------ */
	/* Buttons                                                             */
	/* ------------------------------------------------------------------ */

	var FORMS = [];
	if ( where.comments ) {
		FORMS.push( 'form.ac-form textarea' );
	}
	if ( where.edit ) {
		FORMS.push( 'form.communitykit-edit-form textarea' );
	}

	/**
	 * Adds the emoji button next to a reply or edit field, once.
	 *
	 * @param {HTMLTextAreaElement} field Text field.
	 */
	function addButton( field ) {
		var button, anchor;

		if ( field.getAttribute( 'data-communitykit-emoji' ) ) {
			return;
		}
		if ( ! field.id ) {
			field.id = 'communitykit-emoji-field-' + ( ++uid );
		}
		field.setAttribute( 'data-communitykit-emoji', '1' );
		button = el( settings.link ? 'a' : 'button', { type: 'button', class: 'communitykit-emoji-button', 'aria-expanded': 'false', 'aria-label': strings.button, title: strings.button, 'data-communitykit-emoji-for': field.id } );
		if ( settings.link ) {
			button.removeAttribute( 'type' );
			button.setAttribute( 'href', '#' );
			button.setAttribute( 'role', 'button' );
			button.className = 'button ' + button.className;
			button.addEventListener( 'keydown', function ( e ) {
				if ( ' ' === e.key || 'Spacebar' === e.key ) {
					e.preventDefault();
					button.click();
				}
			} );
		}
		button.appendChild( el( 'span', { 'aria-hidden': 'true' }, '\u{1F642}' ) );
		// After the field's wrapper in reply forms (the packs size the field
		// to its wrapper), right after the field in the edit box: after the
		// editor's surface when the Rich Text Editor has the field (an
		// editor attached later puts its surface right after the textarea,
		// so before this button, too).
		anchor = field.parentNode && field.parentNode.classList.contains( 'ac-textarea' ) ? field.parentNode : field;
		if ( anchor === field && textField( field ) && textField( field ).rich && textField( field ).el.parentNode === field.parentNode ) {
			anchor = textField( field ).el;
		}
		anchor.parentNode.insertBefore( button, anchor.nextSibling );
	}

	function scan( root ) {
		if ( ! FORMS.length || ! root.querySelectorAll ) {
			return;
		}
		Array.prototype.forEach.call( root.querySelectorAll( FORMS.join( ', ' ) ), addButton );
	}

	function fieldFor( button ) {
		var form, id;
		if ( button.matches( '[data-communitykit-tool="emoji"]' ) ) {
			form = button.closest( 'form' ) || document.getElementById( 'whats-new-form' );
			return form ? form.querySelector( '#whats-new, textarea' ) : null;
		}
		id = button.getAttribute( 'data-communitykit-emoji-for' );
		return id ? document.getElementById( id ) : null;
	}

	document.addEventListener( 'click', function ( e ) {
		var button = e.target.closest && e.target.closest( '[data-communitykit-tool="emoji"], .communitykit-emoji-button' ),
			field;
		if ( ! button ) {
			return;
		}
		e.preventDefault();
		field = fieldFor( button );
		if ( field ) {
			show( button, field );
		}
	} );

	// Reply forms show on focus in some setups; add the button then at the latest.
	document.addEventListener( 'focusin', function ( e ) {
		var ta = e.target && e.target.communityKitTextarea ? e.target.communityKitTextarea : e.target;
		if ( FORMS.length && ta.matches && ta.matches( FORMS.join( ', ' ) ) ) {
			addButton( ta );
		}
	} );

	/**
	 * Buddy Classic prints the post form's tools in its own icon area
	 * (#whats-new-icons), where "Add Photos" (#whats-new-pic) is a compact
	 * link on wide screens and a white button on phones, styled by its id.
	 * The emoji tool takes that same look from the page (whatever colours
	 * the theme was given) and sits next to it, with its label shown.
	 */
	function mirrorThemeTool() {
		var pic = document.getElementById( 'whats-new-pic' ),
			tool = document.querySelector( '#whats-new-icons [data-communitykit-tool="emoji"]' ),
			look,
			left;

		if ( ! pic || ! tool ) {
			return;
		}
		look = window.getComputedStyle( pic );
		left = 'left' === look.float;
		tool.classList.add( 'communitykit-composer-tool--theme' );
		[ 'color', 'backgroundColor', 'borderTop', 'borderRight', 'borderBottom', 'borderLeft', 'borderRadius', 'boxShadow', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'textTransform', 'letterSpacing' ].forEach( function ( prop ) {
			tool.style[ prop ] = look[ prop ];
		} );
		tool.style.float = left ? 'left' : 'right';
		// Phone layout: the theme floats "Add Photos" left on its own line
		// with its own margins; line up under it with the same spacing.
		tool.style.margin = left ? [ look.marginTop, look.marginRight, look.marginBottom, look.marginLeft === '0px' ? '0.5em' : look.marginLeft ].join( ' ' ) : '0 1.25em 0 0';
		tool.style.clear = 'none';
	}

	function start() {
		scan( document );
		mirrorThemeTool();
		window.addEventListener( 'resize', mirrorThemeTool );
		if ( window.MutationObserver && FORMS.length ) {
			new window.MutationObserver( function ( records ) {
				records.forEach( function ( record ) {
					Array.prototype.forEach.call( record.addedNodes, function ( node ) {
						if ( 1 === node.nodeType ) {
							scan( node.parentNode || node );
						}
					} );
				} );
			} ).observe( document.body, { childList: true, subtree: true } );
		}
		// The post form's toolbar is closed or rebuilt (Nouveau): close the picker.
		if ( window.communityKit && window.communityKit.composer ) {
			window.communityKit.composer.register( 'emoji', {
				onReset: function () {
					if ( isOpen() && state.opener && ! document.documentElement.contains( state.opener ) ) {
						hide( false );
					}
				}
			} );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}

	window.communityKit = window.communityKit || {};
	window.communityKit.emoji = { open: show, close: hide };
}( window, document ) );
