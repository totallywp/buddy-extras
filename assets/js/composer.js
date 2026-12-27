/**
 * CommunityKit: the post form's tools (the "composer") of the interface
 * layer (includes/core/ui/composer-tools.php), global communityKit.composer.
 *
 * A tool's script is written once for both template packs and Buddy Classic:
 *
 *   communityKit.composer.register( 'emoji', {
 *       onOpen: function ( ctx ) {},             // the toolbar is in the form
 *       onSubmit: function ( data, ctx ) {       // the update is being sent
 *           data.communitykit_emoji = '…';       // fields to add ("name[]": an array)
 *       },
 *       onPosted: function ( response, ctx ) {}, // it was posted
 *       onReset: function ( ctx ) {}             // the form was emptied or closed
 *   } );
 *
 * A tool reads and writes the text through the text field, never the
 * textarea itself (docs/foundation/ui.md, "The text field"):
 *
 *   var field = communityKit.composer.field( textareaOrElementInItsForm );
 *   field.insertText( '🙂' );
 *
 * A tool that closes on Escape calls communityKit.composer.ownEscape( event )
 * from its keydown handler (see there: Buddy Classic folds the post form on
 * any Escape that reaches the document).
 *
 * ctx: { id, form, toolbar, tool (the tool's button, if the layer printed
 * one), pack ('legacy' or 'nouveau'), state (an object kept from onSubmit to
 * onPosted and onReset of the same post) }.
 *
 * How the packs differ, and what this hides:
 * - bp-legacy (and Buddy Classic) print the form with the page and keep it:
 *   onOpen runs when the page is ready and again after each post.
 * - Nouveau builds the form in the browser when it is first used, and
 *   builds it anew after every post (or when it is closed): onOpen runs
 *   each time the toolbar appears, onReset when it goes.
 * - Both send the update with admin-ajax's post_update: onSubmit's fields
 *   are added to that request, unless the request already has them (Nouveau
 *   sends the form's own fields itself). onPosted follows a successful
 *   answer (bp-legacy answers HTML, or "-1" for a refusal; Nouveau JSON,
 *   with success false for a refusal).
 *
 * @package CommunityKit
 * @license GPL-3.0-or-later
 */
( function ( $, window, document ) {
	'use strict';

	var tools = {},
		order = [],
		seen = window.WeakMap ? new window.WeakMap() : null,
		TOOLBAR = '#whats-new-form .communitykit-photo-tools, #whats-new-form #whats-new-icons';

	function pack() {
		return window.BP_Nouveau ? 'nouveau' : 'legacy';
	}

	function form() {
		return document.getElementById( 'whats-new-form' );
	}

	function toolbar() {
		var f = form();
		return f ? f.querySelector( '.communitykit-photo-tools' ) || f.querySelector( '#whats-new-icons' ) : null;
	}

	function context( id, bar, state ) {
		return {
			id: id,
			form: bar && bar.closest ? bar.closest( 'form' ) || form() : form(),
			toolbar: bar || null,
			tool: bar ? bar.querySelector( '[data-communitykit-tool="' + id + '"]' ) : null,
			pack: pack(),
			state: state || {}
		};
	}

	function call( id, event, args ) {
		var handler = tools[ id ] && tools[ id ][ event ];
		if ( 'function' === typeof handler ) {
			try {
				handler.apply( null, args );
			} catch ( err ) {
				if ( window.console ) {
					window.console.error( err );
				}
			}
		}
	}

	function state( bar ) {
		var s = seen ? seen.get( bar ) : bar.communityKitComposer;
		if ( ! s ) {
			s = { open: false };
			if ( seen ) {
				seen.set( bar, s );
			} else {
				bar.communityKitComposer = s;
			}
		}
		return s;
	}

	function open( bar ) {
		var s = state( bar );
		if ( s.open ) {
			return;
		}
		s.open = true;
		order.forEach( function ( id ) {
			call( id, 'onOpen', [ context( id, bar ) ] );
		} );
	}

	function reset( bar, contexts ) {
		if ( bar ) {
			state( bar ).open = false;
		}
		order.forEach( function ( id ) {
			call( id, 'onReset', [ ( contexts && contexts[ id ] ) || context( id, bar ) ] );
		} );
	}

	function scan( root ) {
		if ( root && root.querySelectorAll ) {
			Array.prototype.forEach.call( root.querySelectorAll( TOOLBAR ), open );
			if ( root.matches && root.matches( TOOLBAR ) ) {
				open( root );
			}
		}
	}

	/**
	 * Registers a tool's events (see above). A tool registered after its
	 * toolbar appeared gets onOpen at once.
	 *
	 * @param {string} id       The tool's id, as registered in PHP.
	 * @param {Object} handlers onOpen, onSubmit, onPosted, onReset.
	 */
	function register( id, handlers ) {
		var bar = toolbar();

		if ( ! tools[ id ] ) {
			order.push( id );
		}
		tools[ id ] = handlers || {};
		if ( bar && state( bar ).open ) {
			call( id, 'onOpen', [ context( id, bar ) ] );
		}
	}

	function params( options ) {
		return options && 'string' === typeof options.data && window.URLSearchParams ? new window.URLSearchParams( options.data ) : null;
	}

	function refused( xhr, text ) {
		var json = xhr && xhr.responseJSON;

		if ( '-1' === text.substr( 0, 2 ) ) {
			return true;
		}
		if ( ! json && '{' === text.charAt( 0 ) ) {
			try {
				json = JSON.parse( text );
			} catch ( e ) {
				json = null;
			}
		}
		return !! json && false === json.success;
	}

	// The update is being sent: the tools add their fields.
	$.ajaxPrefilter( function ( options ) {
		var p = params( options ),
			bar,
			contexts = {},
			changed = false;

		if ( ! p || 'post_update' !== p.get( 'action' ) || ! form() || ! order.length ) {
			return;
		}

		bar = toolbar();
		order.forEach( function ( id ) {
			var data = {},
				ctx = context( id, bar );

			contexts[ id ] = ctx;
			call( id, 'onSubmit', [ data, ctx ] );
			Object.keys( data ).forEach( function ( key ) {
				var value = data[ key ];
				if ( p.has( key ) || null === value || undefined === value ) {
					return;
				}
				( Array.isArray( value ) ? value : [ value ] ).forEach( function ( v ) {
					p.append( key, v );
					changed = true;
				} );
			} );
		} );

		if ( changed ) {
			options.data = p.toString();
		}
		// Kept for the answer: Nouveau has built its form anew by then.
		options.communityKitComposer = { toolbar: bar, contexts: contexts };
	} );

	// Posted: onPosted, then onReset (the form is empty again).
	$( document ).ajaxSuccess( function ( e, xhr, options ) {
		var sent = options && options.communityKitComposer,
			text = xhr && 'string' === typeof xhr.responseText ? xhr.responseText : '';

		if ( ! sent || refused( xhr, text ) ) {
			return;
		}
		order.forEach( function ( id ) {
			call( id, 'onPosted', [ ( xhr && xhr.responseJSON ) || text, sent.contexts[ id ] || context( id, sent.toolbar ) ] );
		} );
		reset( sent.toolbar, sent.contexts );

		// bp-legacy keeps its form: it is open again for the next post.
		if ( sent.toolbar && document.documentElement.contains( sent.toolbar ) ) {
			open( sent.toolbar );
		}
	} );

	$( function () {
		scan( document );
		if ( ! window.MutationObserver ) {
			return;
		}
		new window.MutationObserver( function ( records ) {
			records.forEach( function ( record ) {
				Array.prototype.forEach.call( record.addedNodes, function ( node ) {
					if ( 1 === node.nodeType ) {
						scan( node );
					}
				} );
				Array.prototype.forEach.call( record.removedNodes, function ( node ) {
					var bars;
					if ( 1 !== node.nodeType || ! node.querySelectorAll ) {
						return;
					}
					bars = Array.prototype.slice.call( node.querySelectorAll( '.communitykit-photo-tools, #whats-new-icons' ) );
					if ( node.matches && node.matches( '.communitykit-photo-tools, #whats-new-icons' ) ) {
						bars.push( node );
					}
					bars.forEach( function ( bar ) {
						// Nouveau closed or rebuilt its form without a post.
						if ( state( bar ).open ) {
							reset( bar );
						}
					} );
				} );
			} );
		} ).observe( document.body, { childList: true, subtree: true } );
	} );

	// In bp-legacy a tool is a link with role="button" (the pack styles no
	// <button> in its post form): its "#" goes nowhere, and Space presses it
	// as it presses a button.
	document.addEventListener( 'click', function ( e ) {
		if ( e.target && e.target.closest && e.target.closest( 'a[data-communitykit-tool]' ) ) {
			e.preventDefault();
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		var link = ( ' ' === e.key || 'Spacebar' === e.key ) && e.target && e.target.closest ? e.target.closest( 'a[data-communitykit-tool]' ) : null;
		if ( link ) {
			e.preventDefault();
			link.click();
		}
	} );

	/**
	 * Keeps an Escape a tool used (to close its panel, picker or list) from
	 * also reaching the page. Buddy Classic's script folds the post form and
	 * disables Post Update on any Escape keydown that reaches the document,
	 * and again 33 ms after any Escape keyup that does, so after closing a
	 * tool the member could not post without clicking into the text first.
	 * Call it from the tool's keydown handler with the event: it stops the
	 * keydown and swallows the keyup that follows (only that one).
	 *
	 * @param {KeyboardEvent} [e] The Escape keydown.
	 */
	function ownEscape( e ) {
		var timer,
			swallow = function ( up ) {
				if ( 'Escape' !== up.key ) {
					return;
				}
				done();
				up.stopPropagation();
			},
			done = function () {
				window.clearTimeout( timer );
				document.removeEventListener( 'keyup', swallow, true );
			};
		if ( e && e.stopPropagation ) {
			e.stopPropagation();
		}
		document.addEventListener( 'keyup', swallow, true );
		// A keyup that never comes here (the window lost focus) must not
		// swallow a later, unrelated Escape.
		timer = window.setTimeout( done, 1000 );
	}


	/* ---------------------------------------------------------------------
	 * The text field: what a tool reads and writes instead of the textarea
	 * (docs/foundation/ui.md, "The text field").
	 * ------------------------------------------------------------------- */

	var providers = [],
		fieldCache = window.WeakMap ? new window.WeakMap() : null,
		fieldList = [],
		URL_RE = /\bhttps?:\/\/[^\s<>"]+[^\s<>".,;:!?)\]']/g;

	function fire( ta ) {
		ta.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
	}

	/* The viewport rectangle of a textarea's caret (a mirror of its text). */
	function textareaCaretRect( ta ) {
		var cs = window.getComputedStyle( ta ),
			mirror = document.createElement( 'div' ),
			marker = document.createElement( 'span' ),
			r = ta.getBoundingClientRect(),
			pos = ta.selectionStart || 0,
			m,
			out;
		[ 'boxSizing', 'width', 'fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'lineHeight', 'letterSpacing', 'textTransform', 'wordSpacing', 'textIndent',
			'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth', 'direction', 'tabSize' ].forEach( function ( p ) {
			mirror.style[ p ] = cs[ p ];
		} );
		mirror.style.position = 'absolute';
		mirror.style.visibility = 'hidden';
		mirror.style.top = '0';
		mirror.style.left = '-9999px';
		mirror.style.whiteSpace = 'pre-wrap';
		mirror.style.overflowWrap = 'break-word';
		mirror.style.borderStyle = 'solid';
		mirror.textContent = ta.value.slice( 0, pos );
		marker.textContent = ta.value.slice( pos ) || '.';
		mirror.appendChild( marker );
		document.body.appendChild( mirror );
		m = mirror.getBoundingClientRect();
		out = marker.getBoundingClientRect();
		document.body.removeChild( mirror );
		var left = Math.min( r.right, Math.max( r.left, r.left + ( out.left - m.left ) - ta.scrollLeft ) ),
			top = Math.min( r.bottom, Math.max( r.top, r.top + ( out.top - m.top ) - ta.scrollTop ) ),
			height = parseFloat( cs.lineHeight ) || out.height;
		return { left: left, right: left, top: top, bottom: Math.min( r.bottom, top + height ), width: 0, height: Math.min( height, r.bottom - top ), x: left, y: top };
	}

	/* The plain textarea as a field. */
	function plainField( ta ) {
		function lineStart() {
			var pos = ta.selectionStart || 0;
			return ta.value.lastIndexOf( '\n', pos - 1 ) + 1;
		}
		return {
			el: ta,
			rich: false,
			getText: function () {
				return ta.value;
			},
			getStored: function () {
				return ta.value;
			},
			isEmpty: function () {
				return '' === ta.value.trim();
			},
			focus: function () {
				ta.focus();
			},
			insertText: function ( text ) {
				var s = 'number' === typeof ta.selectionStart ? ta.selectionStart : ta.value.length,
					e = 'number' === typeof ta.selectionEnd ? ta.selectionEnd : s;
				if ( document.activeElement !== ta ) {
					ta.focus();
				}
				ta.setRangeText( String( text ), s, e, 'end' );
				fire( ta );
			},
			textBeforeCaret: function ( max ) {
				var t = ta.value.slice( lineStart(), ta.selectionStart || 0 );
				return max ? t.slice( -max ) : t;
			},
			replaceBeforeCaret: function ( chars, text ) {
				var e = ta.selectionStart || 0,
					s = Math.max( lineStart(), e - ( chars || 0 ) );
				if ( document.activeElement !== ta ) {
					ta.focus();
				}
				ta.setRangeText( String( text ), s, ta.selectionEnd || e, 'end' );
				fire( ta );
			},
			caretRect: function () {
				return textareaCaretRect( ta );
			},
			keepCaret: function () {
				var s = 'number' === typeof ta.selectionStart ? ta.selectionStart : ta.value.length,
					e = 'number' === typeof ta.selectionEnd ? ta.selectionEnd : s;
				return function () {
					ta.focus();
					try {
						ta.setSelectionRange( Math.min( s, ta.value.length ), Math.min( e, ta.value.length ) );
					} catch ( err ) {
						// Not a text field.
					}
				};
			},
			links: function () {
				var out = [];
				( ta.value.match( URL_RE ) || [] ).forEach( function ( u ) {
					if ( out.indexOf( u ) < 0 ) {
						out.push( u );
					}
				} );
				return out;
			}
		};
	}

	/* The plain text box a tool names: a textarea, or an element inside its form. */
	function textareaFor( node ) {
		var f;
		if ( ! node || 1 !== node.nodeType ) {
			return null;
		}
		if ( 'TEXTAREA' === node.tagName ) {
			return node;
		}
		if ( node.textarea && 'TEXTAREA' === node.textarea.tagName ) {
			return node.textarea;
		}
		f = node.closest ? node.closest( '[data-communitykit-field]' ) : null;
		if ( f && f.communityKitTextarea ) {
			return f.communityKitTextarea;
		}
		f = 'FORM' === node.tagName ? node : ( node.closest ? node.closest( 'form' ) : null );
		return f ? f.querySelector( 'textarea' ) : null;
	}

	/**
	 * The field of a text box: the textarea itself, or the editor a module
	 * put over it (fieldProvider()). The same textarea always gives the same
	 * object; each call asks the providers again, so a tool may keep it.
	 *
	 * @param {Element} node A textarea, or an element inside its form.
	 * @return {Object|null} { el, textarea, rich, getText(), getStored(),
	 *     isEmpty(), focus(), insertText( text ), textBeforeCaret( max ),
	 *     replaceBeforeCaret( chars, text ), caretRect(), onChange( fn ),
	 *     links(), keepCaret() }.
	 */
	function field( node ) {
		var ta = textareaFor( node ),
			api,
			plain,
			listeners = [],
			i;
		if ( ! ta ) {
			return null;
		}
		if ( fieldCache && fieldCache.has( ta ) ) {
			return fieldCache.get( ta );
		}
		for ( i = 0; i < fieldList.length; i++ ) {
			if ( fieldList[ i ].textarea === ta ) {
				return fieldList[ i ];
			}
		}
		plain = plainField( ta );
		function impl() {
			var j, f;
			for ( j = 0; j < providers.length; j++ ) {
				try {
					f = providers[ j ]( ta );
				} catch ( err ) {
					f = null;
				}
				if ( f ) {
					return f;
				}
			}
			return plain;
		}
		// Both kinds keep the textarea's value and fire input on it.
		ta.addEventListener( 'input', function () {
			listeners.slice().forEach( function ( fn ) {
				try {
					fn( api );
				} catch ( err ) {
					if ( window.console ) {
						window.console.error( err );
					}
				}
			} );
		} );
		api = {
			textarea: ta,
			getText: function () {
				return impl().getText();
			},
			getStored: function () {
				return impl().getStored();
			},
			isEmpty: function () {
				return impl().isEmpty();
			},
			focus: function () {
				impl().focus();
			},
			insertText: function ( text ) {
				impl().insertText( text );
			},
			textBeforeCaret: function ( max ) {
				return impl().textBeforeCaret( max );
			},
			replaceBeforeCaret: function ( chars, text ) {
				impl().replaceBeforeCaret( chars, text );
			},
			caretRect: function () {
				return impl().caretRect();
			},
			links: function () {
				return impl().links();
			},
			// For a tool that takes the focus (a picker with a search field):
			// call it before, call what it returns to get the caret back.
			keepCaret: function () {
				var f = impl();
				if ( 'function' === typeof f.keepCaret ) {
					return f.keepCaret();
				}
				if ( 'function' === typeof f.saveSelection && 'function' === typeof f.restoreSelection ) {
					f.saveSelection();
					return function () {
						f.restoreSelection();
					};
				}
				return function () {
					f.focus();
				};
			},
			onChange: function ( fn ) {
				listeners.push( fn );
				return function () {
					var k = listeners.indexOf( fn );
					if ( k > -1 ) {
						listeners.splice( k, 1 );
					}
				};
			}
		};
		Object.defineProperty( api, 'el', {
			enumerable: true,
			get: function () {
				return impl().el;
			}
		} );
		Object.defineProperty( api, 'rich', {
			enumerable: true,
			get: function () {
				return !! impl().rich;
			}
		} );
		if ( fieldCache ) {
			fieldCache.set( ta, api );
		} else {
			fieldList.push( api );
		}
		return api;
	}

	/**
	 * Registers a provider: a function given a textarea that returns the
	 * field that replaces it (an object with the methods above), or null.
	 *
	 * @param {Function} fn Provider.
	 */
	function fieldProvider( fn ) {
		if ( 'function' === typeof fn && providers.indexOf( fn ) < 0 ) {
			providers.push( fn );
		}
	}

	window.communityKit = window.communityKit || {};
	window.communityKit.composer = {
		register: register,
		toolbar: toolbar,
		ownEscape: ownEscape,
		field: field,
		fieldProvider: fieldProvider
	};
}( jQuery, window, document ) );
