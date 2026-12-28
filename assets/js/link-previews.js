/**
 * CommunityKit: Link Previews. While writing, the card of the text's first
 * link appears under the text field with a "Remove preview" button (a tool
 * of the interface layer's composer, so it works in both template packs);
 * its box is there at once, with a loading line, while the site fetches it;
 * under posts, "Remove preview" removes a card without reloading.
 *
 * The text is read through the interface layer's text field
 * (communityKit.composer.field(), docs/foundation/ui.md): the textarea, or
 * the Rich Text Editor's surface over it. Whether there is an address at
 * all comes from field.links() (typed addresses and the addresses of links,
 * whose address is not in the visible text); the server is sent what will
 * be posted (field.getStored(): the text, or the stored form with its
 * <a href>), so it picks the same first address while writing as on save.
 *
 * @package CommunityKit
 * @license GPL-3.0-or-later
 */
( function ( $, window, document ) {
	'use strict';

	var settings = window.communityKitLinkPreviews || {},
		strings = settings.strings || {},
		// url: the link of the card that shows; removed: the link whose card was
		// removed (both as the server names them). asked: the link the box was
		// last opened for, off: the one it was removed for (both as firstUrl()
		// reads them here; off is null when none was).
		current = { url: '', removed: '', asked: '', off: null, shown: false, loading: false },
		players = patterns( settings.embeds ),
		timer = null,
		lastText = null,
		request = null;

	function post( data ) {
		data.nonce = settings.nonce;
		return $.ajax( { url: settings.ajaxUrl, method: 'POST', data: data, dataType: 'json', timeout: 30000 } );
	}

	function textarea( form ) {
		return form ? form.querySelector( '#whats-new' ) : null;
	}

	function fieldOf( form ) {
		var area = textarea( form ),
			c = window.communityKit && window.communityKit.composer;
		return area && c && c.field ? c.field( area ) : null;
	}

	/* PHP's "#…#i" address patterns as regular expressions; one that JavaScript cannot read is left out. */
	function patterns( list ) {
		var out = [];
		( list || [] ).forEach( function ( p ) {
			var m = /^#(.*)#(i?)$/.exec( p );
			try {
				if ( m ) {
					out.push( new RegExp( m[ 1 ], m[ 2 ] ) );
				}
			} catch ( e ) {
				// Without it the box may show for a moment for such a link; the server decides.
			}
		} );
		return out;
	}

	/*
	 * The link that will get the card, read as the server reads it
	 * (communitykit_link_previews_first_url()): the first address that does
	 * not become a player, or ''. Only to open the box and to know which link
	 * was removed; which link gets the card is the server's answer.
	 */
	function firstUrl( text ) {
		var found = String( text || '' ).match( /https?:\/\/[^\s<>"'`\\]+/gi ) || [],
			decoder = document.createElement( 'textarea' ),
			url,
			i;
		for ( i = 0; i < found.length; i++ ) {
			decoder.innerHTML = found[ i ].replace( /[.,;:!?)\]}'"]+$/, '' );
			url = decoder.value;
			if ( ! players.some( function ( p ) { // eslint-disable-line no-loop-func
				return p.test( url );
			} ) ) {
				return url;
			}
		}
		return '';
	}

	/* The site of an address that looks complete ("example.com"), or ''. */
	function siteOf( url ) {
		var m = /^https?:\/\/(?:[^\/?#@]*@)?([^\/?#:]+\.[^\/?#:.]{2,})(?=[\/?#:]|$)/i.exec( url );
		return m ? m[ 1 ].replace( /^www\./i, '' ) : '';
	}

	function slot( form ) {
		var box = form.querySelector( '.communitykit-link-preview-compose' ),
			area,
			anchor;

		if ( ! box ) {
			area = fieldOf( form );
			// Under the text: after its wrapper, else after what is visible
			// (the editor's surface, which follows the hidden textarea).
			anchor = area ? area.textarea.closest( '#whats-new-textarea' ) || area.el : null;
			if ( ! anchor ) {
				return null;
			}
			box = document.createElement( 'div' );
			box.className = 'communitykit-link-preview-compose';
			box.setAttribute( 'aria-live', 'polite' );
			box.hidden = true;
			anchor.parentNode.insertBefore( box, anchor.nextSibling );
		}
		return box;
	}

	/* Stops a fetch under way: its answer is for a text that is gone. */
	function stop() {
		var r = request;
		request = null;
		if ( r ) {
			r.abort();
		}
	}

	function clear( form ) {
		var box = form ? form.querySelector( '.communitykit-link-preview-compose' ) : null,
			focused = box && box.contains( document.activeElement ),
			area;
		if ( box ) {
			box.innerHTML = '';
			box.hidden = true;
		}
		current.url = '';
		current.shown = false;
		current.loading = false;
		if ( focused ) {
			area = fieldOf( form );
			if ( area ) {
				area.focus();
			}
		}
	}

	/* Fills the box with a card (or the loading one) and its "Remove preview" button. */
	function fill( form, asked, build ) {
		var box = slot( form ),
			focused,
			button;

		if ( ! box ) {
			return false;
		}
		focused = box.contains( document.activeElement );
		build( box );
		button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'communitykit-link-preview__remove';
		button.textContent = strings.remove || 'Remove preview';
		button.addEventListener( 'click', function () {
			current.removed = current.url;
			current.off = asked;
			stop();
			clear( form );
			var area = fieldOf( form );
			if ( area ) {
				area.focus();
			}
		} );
		( box.querySelector( '.communitykit-link-preview' ) || box ).appendChild( button );
		box.hidden = false;
		if ( focused ) {
			button.focus();
		}
		return true;
	}

	function span( className, text ) {
		var el = document.createElement( 'span' );
		el.className = className;
		if ( text ) {
			el.textContent = text;
		} else {
			el.setAttribute( 'aria-hidden', 'true' );
		}
		return el;
	}

	/*
	 * The box while the site fetches the page: the card's own shape (with
	 * room for the picture, unless pictures are off), the site's name from
	 * the address, a spinner and "Loading the link preview…".
	 */
	function showLoading( form, asked ) {
		current.url = '';
		current.shown = false;
		current.loading = fill( form, asked, function ( box ) {
			var card = document.createElement( 'div' ),
				body = span( 'communitykit-link-preview__body' ),
				line = span( 'communitykit-link-preview__title', strings.loading || 'Loading the link preview…' );

			card.className = 'communitykit-link-preview is-loading';
			if ( settings.pictures ) {
				card.appendChild( span( 'communitykit-link-preview__image' ) );
			}
			body.removeAttribute( 'aria-hidden' );
			body.appendChild( span( 'communitykit-link-preview__site', siteOf( asked ) ) );
			line.insertBefore( span( 'communitykit-link-preview__spinner' ), line.firstChild );
			body.appendChild( line );
			body.appendChild( span( 'communitykit-link-preview__placeholder' ) );
			card.appendChild( body );
			box.innerHTML = '';
			box.appendChild( card );
		} );
	}

	function show( form, asked, url, html ) {
		var done = fill( form, asked, function ( box ) {
			box.innerHTML = html;
			// The card is not a link while writing: it would leave the page.
			Array.prototype.forEach.call( box.querySelectorAll( 'a' ), function ( a ) {
				a.setAttribute( 'tabindex', '-1' );
				a.setAttribute( 'aria-hidden', 'true' );
			} );
		} );
		if ( done ) {
			current.url = url;
			current.shown = true;
			current.loading = false;
		}
	}

	function check( form ) {
		var area = fieldOf( form ),
			text = area ? area.getStored() : '',
			found = area ? area.links().length > 0 : false,
			asked,
			mine;

		if ( text === lastText ) {
			return;
		}
		lastText = text;
		asked = found ? firstUrl( text ) : '';
		if ( request && current.loading && asked && asked === current.asked ) {
			// More text after the same link: its fetch goes on.
			return;
		}
		stop();
		if ( ! found ) {
			clear( form );
			current.removed = '';
			current.asked = '';
			current.off = null;
			return;
		}
		// Another link than the last one: the box shows at once. Not again for
		// the same link (more text after it, a page without a preview), not for
		// a removed one, and not for a half-typed address.
		if ( asked !== current.asked && asked !== current.off && siteOf( asked ) ) {
			showLoading( form, asked );
		} else if ( current.loading && asked !== current.asked ) {
			clear( form );
		}
		current.asked = asked;
		mine = post( { action: 'communitykit_link_preview', text: text } );
		request = mine;
		mine.done( function ( json ) {
			var url = json && json.success && json.data ? json.data.url : '';
			if ( request !== mine ) {
				return;
			}
			if ( ! url ) {
				clear( form );
				return;
			}
			if ( url === current.removed || asked === current.off ) {
				// Removed before its card came, or written a little differently now.
				current.removed = url;
				current.off = asked;
				clear( form );
				return;
			}
			if ( url !== current.url || ! current.shown ) {
				show( form, asked, url, json.data.html );
			}
		} ).fail( function () {
			// No answer (the member's limit, the connection): no card, and no box that loads forever.
			if ( request === mine && current.loading ) {
				clear( form );
			}
		} ).always( function () {
			if ( request === mine ) {
				request = null;
			}
		} );
	}

	function watch( form ) {
		var area = textarea( form ),
			field = fieldOf( form ),
			pasted = false,
			later = function ( wait ) {
				window.clearTimeout( timer );
				timer = window.setTimeout( function () {
					pasted = false;
					check( form );
				}, wait );
			};
		if ( ! area || ! field || area.communityKitLinkPreview ) {
			return;
		}
		area.communityKitLinkPreview = true;
		lastText = null;
		// Every change of the text (typing, a link made, a tool, a reset).
		field.onChange( function () {
			later( pasted ? 50 : 700 );
		} );
		// A paste (into the textarea or the editor's surface) is checked sooner,
		// the change it makes right after included.
		form.addEventListener( 'paste', function () {
			pasted = true;
			later( 50 );
		} );
		area.addEventListener( 'change', function () {
			later( 700 );
		} );
	}

	function register() {
		if ( ! window.communityKit || ! window.communityKit.composer ) {
			return;
		}
		window.communityKit.composer.register( 'link-preview', {
			onOpen: function ( ctx ) {
				if ( ctx.form ) {
					watch( ctx.form );
					// Nouveau rebuilds the form: the text field may be there a moment later.
					window.setTimeout( function () {
						watch( ctx.form );
					}, 300 );
				}
			},
			onSubmit: function ( data, ctx ) {
				var area = fieldOf( ctx.form ),
					asked = area && area.links().length ? firstUrl( area.getStored() ) : null;
				// Only for the link it was removed for: another link since gets its card.
				if ( null !== current.off && asked === current.off ) {
					data.communitykit_link_preview_off = '1';
				}
			},
			onReset: function ( ctx ) {
				window.clearTimeout( timer );
				stop();
				clear( ctx.form || document.getElementById( 'whats-new-form' ) );
				current.removed = '';
				current.asked = '';
				current.off = null;
				lastText = null;
			}
		} );
	}

	// "Remove preview" under a post: without reloading.
	$( document ).on( 'click', '.communitykit-link-preview__remove[data-activity-id]', function ( e ) {
		var link = this,
			card = link.closest( '.communitykit-link-preview' ),
			query = new window.URLSearchParams( ( link.getAttribute( 'href' ) || '' ).split( '?' )[ 1 ] || '' );

		e.preventDefault();
		link.setAttribute( 'aria-disabled', 'true' );
		$.ajax( {
			url: settings.ajaxUrl,
			method: 'POST',
			dataType: 'json',
			data: {
				action: 'communitykit_link_preview_remove',
				activity_id: link.getAttribute( 'data-activity-id' ),
				_wpnonce: query.get( '_wpnonce' )
			}
		} ).done( function ( json ) {
			var entry;
			if ( json && json.success && card ) {
				entry = card.closest( 'li' );
				card.parentNode.removeChild( card );
				if ( window.wp && window.wp.a11y && window.wp.a11y.speak ) {
					window.wp.a11y.speak( strings.removed || '' );
				}
				if ( entry ) {
					entry.setAttribute( 'tabindex', '-1' );
					entry.focus();
				}
			} else {
				link.removeAttribute( 'aria-disabled' );
				window.alert( ( json && json.data && json.data.message ) || strings.error ); // eslint-disable-line no-alert
			}
		} ).fail( function () {
			link.removeAttribute( 'aria-disabled' );
			window.alert( strings.error ); // eslint-disable-line no-alert
		} );
	} );

	$( register );
}( jQuery, window, document ) );
