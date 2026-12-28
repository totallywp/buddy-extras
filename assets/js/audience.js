/**
 * CommunityKit: who can see a post, in the post form (Post Audience,
 * includes/audience/audience-form.php, docs/features/audience.md).
 *
 * The list is an ordinary one, printed with the form. This script:
 * - puts it beside "Post in" and its lines before the button, so nobody
 *   posts without passing them (CSS may show them lower);
 * - lets it answer to "Post in", from the answers the page came with
 *   (window.communityKitAudience), never to a smaller circle's loss without a
 *   word: the line under it says what changed;
 * - says what the choice means, and which mentioned members will not see the
 *   post (asked from the server, once per name);
 * - starts again with the site's choice after a post.
 *
 * bp-legacy keeps its form; Nouveau builds a new one for every post, and the
 * new list then starts by itself. The field is sent by bp-legacy and Nouveau
 * themselves, and for Buddy Classic through communityKit.composer.
 *
 * The lines and the warning are shared with the list of a post that exists
 * (audience-edit.js): communityKit.audience.meaning(), .warningText(),
 * .lookup() and .mentioned(). The post form's part runs only on pages with
 * a post form (window.communityKitAudienceForm).
 *
 * @package CommunityKit
 * @license GPL-3.0-or-later
 */
( function ( $, window, document ) {
	'use strict';

	var cfg = window.communityKitAudience,
		withForm = !! window.communityKitAudienceForm,
		composer = window.communityKit && window.communityKit.composer,
		// What the server said about a mentioned name, by "group|name": an
		// answer, or null for a name there is nothing to say about.
		known = {},
		asking = {},
		now = null;

	if ( ! cfg || ! composer ) {
		return;
	}
	cfg = $.extend( {}, cfg, window.communityKitAudienceForm || {} );

	function format( text, a, b, c ) {
		var args = [ a, b, c ],
			next = 0;
		return String( text ).replace( /%(?:(\d)\$)?s/g, function ( all, n ) {
			return args[ n ? n - 1 : next++ ];
		} );
	}

	function say( text ) {
		if ( text && window.wp && window.wp.a11y ) {
			window.wp.a11y.speak( text, 'polite' );
		}
	}

	/* "Bob", "Bob and Carol", "Bob, Carol and Dave" */
	function join( names ) {
		return names.length < 2 ? names.join( '' ) : format( cfg.strings.and, names.slice( 0, -1 ).join( cfg.strings.comma ), names[ names.length - 1 ] );
	}

	/*
	 * The group chosen in "Post in": its id, 0 for the profile, -1 while a
	 * group is still being looked for (Nouveau) or it is something of
	 * another plugin: the list then stays as it is.
	 */
	function chosenGroup( form ) {
		var field = form.querySelector( '[name="whats-new-post-in"]' ),
			item;
		if ( ! field || ( 'SELECT' !== field.tagName && cfg.group ) ) {
			return cfg.group;
		}
		if ( 'profile' === field.value ) {
			return 0;
		}
		if ( 'group' === field.value ) {
			item = form.querySelector( '#whats-new-post-in-box-items .selected input[type="hidden"]' );
			return item ? parseInt( item.value, 10 ) || -1 : -1;
		}
		return /^\d+$/.test( field.value ) ? parseInt( field.value, 10 ) : -1;
	}

	/* The answers for a place; locked when there is nothing to choose. */
	function placeOf( id ) {
		var group = id > 0 ? cfg.groups[ 'g' + id ] : null,
			open = id <= 0 ? cfg.profile : ( group && group.open ? cfg.open : null );
		return {
			id: id,
			name: id > 0 ? ( group ? group.name : cfg.strings.thisGroup ) : cfg.where,
			locked: ! open,
			sentence: group && ! group.open ? format( cfg.strings.private, group.name ) : cfg.strings.anyGroup,
			levels: open ? open.levels : [ 'grouponly' ],
			start: open ? open.start : 'grouponly',
			move: open ? open.move : {}
		};
	}

	/* ---------- the form that is open now ---------- */

	function Form( box ) {
		this.box = box;
		this.form = box.closest( 'form' );
		this.select = box.querySelector( 'select' );
		this.label = box.querySelector( 'label' );
		this.means = this.form.querySelector( '#communitykit-audience-means' );
		this.warning = this.form.querySelector( '#communitykit-audience-warning' );
		this.place = placeOf( Math.max( 0, chosenGroup( this.form ) ) );
		this.level = this.place.start;
		this.moved = '';
		this.timer = 0;
	}

	/* The order of the page: "Post in", the list, its lines, the button. */
	Form.prototype.arrange = function () {
		var options = this.box.parentNode,
			postIn = this.form.querySelector( '#whats-new-post-in-box' ),
			submit = this.form.querySelector( '#whats-new-submit' ),
			after = this.box;
		if ( ! submit || submit.parentNode !== options ) {
			return;
		}
		if ( postIn && postIn.parentNode === options ) {
			after = postIn;
		} else if ( submit.compareDocumentPosition( this.box ) & window.Node.DOCUMENT_POSITION_FOLLOWING ) {
			// bp-legacy without "Post in": in the place of the button.
			after = submit;
		}
		[ this.box, this.means, this.warning, submit ].forEach( function ( node ) {
			if ( node !== after ) {
				options.insertBefore( node, after.nextSibling );
			}
			after = node;
		} );
	};

	/*
	 * Where the look shows no label for "Post in", the words are in the list.
	 * Elsewhere too when the label and the list can't share a line (a narrow
	 * phone): the box doesn't wrap (CSS), so it overflows then.
	 */
	Form.prototype.fill = function () {
		var inList = wantsList( this.box );
		this.put( inList );
		if ( ! inList && overflows( this.box ) ) {
			this.put( true );
		}
		this.select.value = this.level;
	};

	/* Whether the look puts the words in the list (CSS, per pack and width). */
	function wantsList( box ) {
		return '1' === window.getComputedStyle( box ).getPropertyValue( '--communitykit-audience-in-list' ).trim();
	}

	/* Whether the label and the list don't fit their line (the box doesn't wrap). */
	function overflows( box ) {
		return !! box.clientWidth && box.scrollWidth > box.clientWidth + 1;
	}

	Form.prototype.put = function ( inList ) {
		var key = this.place.levels.join() + inList,
			select = this.select;
		if ( this.key === key ) {
			return;
		}
		this.key = key;
		select.textContent = '';
		this.place.levels.forEach( function ( id ) {
			select.add( new window.Option( inList ? format( cfg.strings.seenBy, cfg.names[ id ] ) : cfg.names[ id ], id ) );
		} );
		select.value = this.level;
		this.label.classList.toggle( 'bp-screen-reader-text', inList );
		this.box.classList.toggle( 'communitykit-audience--in-list', inList );
	};

	Form.prototype.paint = function () {
		var s = cfg.strings,
			text = '',
			small = '',
			span;
		this.fill();
		this.box.hidden = this.place.locked;
		if ( this.place.locked ) {
			text = this.place.sentence;
		} else if ( this.moved || 'public' !== this.level ) {
			// The words about a move already name the new choice.
			text = this.moved || meaning( this.level, this.place.name ).text;
			small = meaning( this.level ).small;
		}
		this.means.textContent = text;
		if ( small ) {
			span = document.createElement( 'span' );
			span.className = 'communitykit-audience-note__small';
			span.textContent = small;
			this.means.appendChild( document.createTextNode( ' ' ) );
			this.means.appendChild( span );
		}
		this.means.hidden = ! text;
		this.warn();
	};

	/* What a choice means, and the administrators' line after it. */
	function meaning( level, placeName ) {
		var s = cfg.strings;
		return {
			text: 'public' === level ? '' : format( s[ level ], placeName ),
			small: 'friends' === level ? s.adminFew : ( 'onlyme' === level ? s.adminMe : '' )
		};
	}

	/* The mentioned members who will not see the post. */
	Form.prototype.warn = function () {
		var text = warningText( this.level, this.place.id, this.place.name, mentioned( this.form ) );
		if ( this.warning.textContent !== text ) {
			this.warning.textContent = text;
		}
		this.warning.hidden = ! text;
		return text;
	};

	/*
	 * The warning about mentioned members (names without the @) who will not
	 * see a post for this level in this place, from what the server said.
	 */
	function warningText( level, group, placeName, found ) {
		var s = cfg.strings,
			whos = [],
			names = [],
			text = '';
		if ( 'public' !== level && 'loggedin' !== level ) {
			// Called by their first name, as BuddyPress greets the member;
			// by their full name when two mentioned share a first name.
			found.forEach( function ( name ) {
				var who = known[ key( group, name ) ];
				if ( who && whos.indexOf( who ) < 0 && ! whos.some( function ( w ) {
					return w.name === who.name;
				} ) ) {
					whos.push( who );
				}
			} );
			whos.forEach( function ( who ) {
				var same = whos.filter( function ( w ) {
					return ( w.first || w.name ) === ( who.first || who.name );
				} ).length;
				if ( 'onlyme' === level || ! ( 'grouponly' === level ? who.member : who.friend ) ) {
					names.push( same > 1 || ! who.first ? who.name : who.first );
				}
			} );
		}
		if ( names.length ) {
			if ( 'onlyme' === level ) {
				text = format( s.wontSee, join( names ) );
			} else if ( 'grouponly' === level ) {
				text = format( names.length > 1 ? s.notInMany : s.notIn, join( names ), placeName );
			} else {
				text = format( names.length > 1 ? s.notFriends : s.notFriend, join( names ) );
			}
		}
		return text;
	}

	/* "Post in" changed: the choice goes along when the new place has it. */
	Form.prototype.go = function () {
		var id = chosenGroup( this.form ),
			old = this.level,
			next;
		if ( id < 0 || id === this.place.id ) {
			return;
		}
		next = placeOf( id );
		this.place = next;
		this.moved = '';
		if ( next.locked ) {
			this.level = next.start;
		} else if ( next.levels.indexOf( old ) < 0 ) {
			this.level = next.move[ old ];
			this.moved = format( cfg.strings.moved, cfg.names[ old ], next.name, cfg.names[ this.level ] );
		}
		this.paint();
		say( this.lines() );
		this.ask();
	};

	Form.prototype.lines = function () {
		return [ this.means, this.warning ].filter( function ( p ) {
			return ! p.hidden;
		} ).map( function ( p ) {
			return p.textContent;
		} ).join( ' ' );
	};

	Form.prototype.choose = function ( level ) {
		this.level = level;
		this.moved = '';
		this.paint();
		say( this.lines() );
		this.ask();
	};

	/* Posted: the next one starts with the site's choice again. */
	Form.prototype.reset = function () {
		this.level = this.place.start;
		this.moved = '';
		this.paint();
	};

	/* ---------- mentions ---------- */

	function key( group, name ) {
		return Math.max( 0, group ) + '|' + name;
	}

	/* The names after an @, as BuddyPress finds them: in a post form, or in a text. */
	function mentioned( form ) {
		var field = 'string' === typeof form ? null : composer.field( form.querySelector( '#whats-new' ) ),
			found = [];
		( 'string' === typeof form ? form : ( field ? field.getText() : '' ) ).replace( /(^|[^\w@.\-])@+([A-Za-z0-9\-_.@]+)\b/g, function ( all, before, name ) {
			if ( found.indexOf( name ) < 0 ) {
				found.push( name );
			}
			return all;
		} );
		return found.slice( 0, 20 );
	}

	/* Asks about new names, a moment after the last key. */
	Form.prototype.ask = function () {
		var self = this;
		window.clearTimeout( this.timer );
		if ( 'public' === this.level || 'loggedin' === this.level ) {
			return;
		}
		this.timer = window.setTimeout( function () {
			lookup( self.place.id, mentioned( self.form ), function () {
				var before;
				if ( now ) {
					before = now.warning.textContent;
					if ( now.warn() !== before ) {
						say( now.warning.textContent );
					}
				}
			} );
		}, 500 );
	};

	/* Asks the server about the names it was not asked about yet; done() after an answer. */
	function lookup( group, found, done ) {
		var names = found.filter( function ( name ) {
			var k = key( group, name );
			return undefined === known[ k ] && ! asking[ k ];
		} );
		if ( ! names.length ) {
			return;
		}
		names.forEach( function ( name ) {
			asking[ key( group, name ) ] = true;
		} );
		$.post( cfg.ajax, { action: 'communitykit_audience_mentions', nonce: cfg.nonce, group: Math.max( 0, group ), names: names.join( ' ' ) } ).done( function ( answer ) {
			if ( ! answer || ! answer.success ) {
				return;
			}
			names.forEach( function ( name ) {
				known[ key( group, name ) ] = answer.data[ name ] || null;
			} );
			done();
		} ).always( function () {
			names.forEach( function ( name ) {
				delete asking[ key( group, name ) ];
			} );
		} );
	}

	window.communityKit = window.communityKit || {};
	window.communityKit.audience = {
		cfg: cfg,
		format: format,
		say: say,
		meaning: meaning,
		mentioned: mentioned,
		warningText: warningText,
		lookup: lookup,
		wantsList: wantsList,
		overflows: overflows
	};

	if ( ! withForm ) {
		return;
	}

	function typed() {
		if ( now ) {
			now.warn();
			now.ask();
		}
	}

	/* ---------- a form appears ---------- */

	function start( box ) {
		var form = box.closest( 'form' ),
			edit = box.closest( '.communitykit-audience-edit' ),
			textarea = form && form.querySelector( '#whats-new' ),
			postIn;
		if ( ! form || edit || box.communityKitAudience ) {
			return;
		}
		box.communityKitAudience = true;
		now = new Form( box );
		// Opening the form, turning the phone: the width the list has changes.
		if ( window.ResizeObserver ) {
			new window.ResizeObserver( function () {
				if ( now && now.box === box ) {
					now.fill();
				}
			} ).observe( box.parentNode );
		}
		now.arrange();
		now.paint();
		now.ask();
		postIn = form.querySelector( '#whats-new-post-in-box' );
		if ( postIn && window.BP_Nouveau && window.MutationObserver ) {
			// Nouveau: a group found, or taken away again.
			new window.MutationObserver( function () {
				if ( now && now.box === box ) {
					now.go();
				}
			} ).observe( postIn, { childList: true, subtree: true } );
		}
		if ( textarea && ! textarea.communityKitAudience ) {
			textarea.communityKitAudience = true;
			composer.field( textarea ).onChange( typed );
		}
	}

	function scan() {
		Array.prototype.forEach.call( document.querySelectorAll( 'form .communitykit-audience' ), start );
	}

	$( function () {
		scan();
		if ( window.BP_Nouveau && window.MutationObserver ) {
			new window.MutationObserver( scan ).observe( document.getElementById( 'bp-nouveau-activity-form' ) || document.body, { childList: true, subtree: true } );
		}
		$( window ).on( 'resize', function () {
			if ( now ) {
				now.fill();
			}
		} );
	} );

	// In the capture phase: a theme's script may stop the change of its list.
	document.addEventListener( 'change', function ( e ) {
		var el = e.target;
		if ( ! now || ! el || ! el.matches ) {
			return;
		}
		if ( now.select === el ) {
			now.choose( el.value );
		} else if ( el.matches( '[name="whats-new-post-in"]' ) && now.form.contains( el ) ) {
			now.go();
		}
	}, true );

	// Buddy Classic's script sends a fixed list of fields.
	composer.register( 'audience', {
		onSubmit: function ( data ) {
			if ( now && document.documentElement.contains( now.box ) ) {
				data.communitykit_audience = now.level;
			}
		},
		onPosted: function () {
			if ( now && document.documentElement.contains( now.box ) ) {
				now.reset();
			}
		}
	} );
}( jQuery, window, document ) );
