/**
 * CommunityKit: Activity Feed (docs/features/feed.md).
 *
 * 1. Infinite scrolling (ACT-02): when the pack's own "Load More" entry
 *    (`ul.activity-list > li.load-more`) comes into view, its link is
 *    pressed for the member, up to `limit` times in a row; then the button
 *    waits for a click (which allows `limit` more). The button stays, for
 *    keyboard users and without JavaScript. New entries are announced in a
 *    polite live region; focus does not move. Both packs and Buddy Classic
 *    replace the stream on tab and filter changes, so nothing captured at
 *    page load is kept: a MutationObserver finds the current button again.
 *
 * 2. The "new posts" bar (ACT-03): BuddyPress asks through Heartbeat for
 *    new entries and adds a "Load newest" entry at the top of the list.
 *    The bar says how many there are; at the very top of the stream the
 *    posts move down by its height, further down it sits over the stream
 *    without taking room (nothing moves while the member reads), and
 *    pressing it presses the pack's own entry. Buddy Classic's stream
 *    script has no Heartbeat part: there this script asks and inserts.
 *    The count goes in the document title while the tab is in the
 *    background (Nouveau does that itself already).
 *    BuddyPress asks on the activity directory and in groups only. On a
 *    member's profile (`stream`: their activity, the Wall, the News Feed)
 *    this script asks and inserts in every pack, and the module answers
 *    (feed-refresh.php).
 *
 * Settings come from `window.communityKitFeed` (feed-assets.php).
 */
( function () {
	'use strict';

	var config = window.communityKitFeed || {};
	var i18n = window.wp && window.wp.i18n;
	var LIST = 'ul.activity-list';
	var ITEM = 'li.activity-item';

	if ( ! i18n ) {
		return;
	}

	var __ = i18n.__;
	var _n = i18n._n;
	var sprintf = i18n.sprintf;
	var reducedMotion = !! ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );

	/* Shared helpers ***************************************************/

	var live = null;

	/**
	 * Says something in the polite live region (created on first use).
	 *
	 * @param {string} text
	 */
	function announce( text ) {
		if ( ! live ) {
			live = document.createElement( 'div' );
			live.className = 'communitykit-feed-live';
			live.setAttribute( 'role', 'status' );
			live.setAttribute( 'aria-live', 'polite' );
			document.body.appendChild( live );
		}
		live.textContent = '';
		window.setTimeout( function () {
			live.textContent = text;
		}, 100 );
	}

	/**
	 * Top-level entries of a list.
	 *
	 * @param {Element} list
	 * @return {number}
	 */
	function countItems( list ) {
		if ( ! list ) {
			return 0;
		}
		var n = 0;
		for ( var i = 0; i < list.children.length; i++ ) {
			if ( list.children[ i ].matches( ITEM ) ) {
				n++;
			}
		}
		return n;
	}

	/** Whether an element is displayed. */
	function shown( el ) {
		return !! ( el && el.getClientRects().length );
	}

	/**
	 * The stream's list: the first activity list in the page's BuddyPress
	 * area (widgets have their own lists, outside it).
	 *
	 * @return {Element|null}
	 */
	function streamList() {
		return document.querySelector( '#buddypress ' + LIST + ', #content ' + LIST + ', ' + LIST );
	}

	var watchers = [];
	var scheduled = false;

	// One observer for both parts, batched per frame.
	new window.MutationObserver( function () {
		if ( scheduled ) {
			return;
		}
		scheduled = true;
		window.requestAnimationFrame( function () {
			scheduled = false;
			watchers.forEach( function ( fn ) {
				fn();
			} );
		} );
	} ).observe( document.body, { childList: true, subtree: true } );

	/* 1. Infinite scrolling ********************************************/

	function setupInfinite() {
		if ( ! ( 'IntersectionObserver' in window ) ) {
			return;
		}

		var limit = Math.max( 1, parseInt( config.limit, 10 ) || 3 );
		var autoLoads = 0;
		var pending = null;
		var observed = null;
		var lastList = null;

		/** The load-more entry in view now: the last one displayed. */
		function currentButton() {
			var all = document.querySelectorAll( LIST + ' > li.load-more' );
			for ( var i = all.length - 1; i >= 0; i-- ) {
				if ( shown( all[ i ] ) ) {
					return all[ i ];
				}
			}
			return null;
		}

		function finish() {
			if ( ! pending ) {
				return;
			}
			var added = document.contains( pending.list ) ? countItems( pending.list ) - pending.before : 0;
			window.clearTimeout( pending.timer );
			pending = null;
			if ( added > 0 ) {
				/* translators: %d: number of activity posts added to the stream. */
				announce( sprintf( _n( '%d more post loaded', '%d more posts loaded', added, 'communitykit-for-buddypress' ), added ) );
			}
			if ( autoLoads >= limit ) {
				announce( __( 'Press Load More to see more posts.', 'communitykit-for-buddypress' ) );
			}
			watch();
		}

		var io = new window.IntersectionObserver(
			function ( entries ) {
				entries.forEach( function ( entry ) {
					if ( entry.isIntersecting ) {
						press( entry.target );
					}
				} );
			},
			{ rootMargin: '0px 0px 150px 0px' }
		);

		function press( li ) {
			var link = li.querySelector( 'a' );
			if ( pending || autoLoads >= limit || ! link || li.classList.contains( 'loading' ) || ! shown( li ) ) {
				return;
			}
			var list = li.parentNode;
			autoLoads++;
			pending = {
				list: list,
				before: countItems( list ),
				timer: window.setTimeout( finish, 20000 ),
			};
			io.unobserve( li );
			observed = null;
			link.click();
		}

		function watch() {
			var li = currentButton();
			var list = li ? li.parentNode : streamList();

			// A new stream (tab, filter, search): start counting again.
			if ( list !== lastList ) {
				lastList = list;
				autoLoads = 0;
			}

			if ( pending && ( ! document.contains( pending.list ) || countItems( pending.list ) > pending.before ) ) {
				finish();
				return;
			}

			if ( li === observed ) {
				return;
			}
			if ( observed ) {
				io.unobserve( observed );
			}
			observed = null;
			if ( li && ! pending && autoLoads < limit ) {
				observed = li;
				io.observe( li );
			}
		}

		// A press by the member (mouse or keyboard) allows more automatic
		// loads after it.
		document.addEventListener(
			'click',
			function ( event ) {
				if ( event.isTrusted && event.target.closest && event.target.closest( LIST + ' > li.load-more' ) ) {
					autoLoads = 0;
					if ( ! pending ) {
						var li = event.target.closest( 'li.load-more' );
						pending = {
							list: li.parentNode,
							before: countItems( li.parentNode ),
							timer: window.setTimeout( finish, 20000 ),
						};
					}
				}
			},
			true
		);

		watchers.push( watch );
		watch();
	}

	/* 2. The "new posts" bar *******************************************/

	function setupRefresh( $ ) {
		var nouveau = 'nouveau' === config.flavour;
		var stream = config.stream || null; // A profile's stream: the module answers.
		var own = !! config.heartbeat || !! stream; // Here this script asks (Buddy Classic too).
		var askedFor = null;
		var waiting = 0;
		var newestHtml = '';
		var lastRecorded = 0;
		var baseTitle = document.title;
		var lastList = streamList();
		var wrap = null;
		var bar = null;

		document.body.classList.add( 'communitykit-feed-refresh' );

		/**
		 * The time of the newest post in the stream. Not simply the first
		 * one's: a pinned post is first and old.
		 *
		 * @param {Element|null} list
		 * @return {number}
		 */
		function newestShown( list ) {
			return Array.prototype.reduce.call( list ? list.children : [], function ( newest, li ) {
				var stamp = li.matches( ITEM ) && /(?:date-recorded|communitykit-feed-date)-([0-9]+)/.exec( li.className );
				return stamp ? Math.max( newest, Number( stamp[ 1 ] ) ) : newest;
			}, 0 );
		}

		/** The packs' cookies (their filter and tab), as bp-legacy sends them. */
		function packCookies() {
			var cookies = document.cookie.split( '; ' ).filter( function ( pair ) {
				return 0 === pair.indexOf( 'bp-' );
			} );
			return encodeURIComponent( cookies.length ? cookies.join( '&' ) : 'bp-activity-scope=' );
		}

		/** What the stream is searched for (Nouveau's field, else the address). */
		function searchTerms() {
			var field = document.querySelector( '#buddypress .dir-search input[type="search"]' );
			var query = new window.URLSearchParams( window.location.search );
			return field ? field.value : query.get( 'activity_search' ) || query.get( 's' ) || '';
		}

		/** The bar, before the stream's container (kept across tab changes). */
		function ensureBar() {
			var list = streamList();
			if ( ! list ) {
				return null;
			}
			var anchor = list.closest( 'div.activity' ) || list;
			if ( bar && document.contains( bar ) && wrap.nextElementSibling === anchor ) {
				return bar;
			}
			if ( ! wrap ) {
				wrap = document.createElement( 'div' );
				wrap.className = 'communitykit-feed-bar-wrap';
				bar = document.createElement( 'button' );
				bar.type = 'button';
				bar.className = 'communitykit-feed-bar button';
				bar.hidden = true;
				bar.addEventListener( 'click', show );
				wrap.appendChild( bar );
			}
			anchor.parentNode.insertBefore( wrap, anchor );
			return bar;
		}

		/*
		 * The bar's wrapper takes no room, so the bar never moves what the
		 * member is reading further down. At the top of the stream, though,
		 * it covered the first post's header: while the wrapper sits in its
		 * place (not stuck to the window's top), it makes room for the bar.
		 * Once it has room it keeps it until the bar goes (a sticky box's
		 * room stays where it was, so scrolling moves nothing either).
		 */
		function makeRoom() {
			var top;
			if ( ! wrap || ! bar ) {
				return;
			}
			if ( bar.hidden ) {
				wrap.style.height = '';
				return;
			}
			if ( wrap.style.height ) {
				return;
			}
			// Stuck, a sticky box sits exactly at its `top`; in its own place,
			// lower (themes' margins make comparing with the stream unsure).
			top = parseFloat( window.getComputedStyle( wrap ).top ) || 0;
			if ( wrap.getBoundingClientRect().top > top + 1 ) {
				wrap.style.height = ( bar.offsetHeight + 12 ) + 'px';
			}
		}

		// Element scrolls too (Buddy Classic scrolls #inner-wrap on a phone).
		document.addEventListener( 'scroll', function () {
			if ( bar && ! bar.hidden && ! wrap.style.height ) {
				window.requestAnimationFrame( makeRoom );
			}
		}, { capture: true, passive: true } );

		function setTitle() {
			if ( ! config.titleCount || ( nouveau && ! stream ) ) {
				return;
			}
			document.title = waiting > 0 && document.hidden ? '(' + waiting + ') ' + baseTitle : baseTitle;
		}

		function update( count ) {
			var changed = count !== waiting;
			waiting = count;
			var button = ensureBar();
			if ( button ) {
				/* translators: %d: number of new activity posts. */
				button.textContent = sprintf( _n( '%d new post', '%d new posts', waiting, 'communitykit-for-buddypress' ), waiting );
				button.hidden = waiting < 1;
				makeRoom();
			}
			setTitle();
			if ( changed && waiting > 0 ) {
				/* translators: %d: number of new activity posts. */
				announce( sprintf( _n( '%d new post. The button at the top of the stream shows it.', '%d new posts. The button at the top of the stream shows them.', waiting, 'communitykit-for-buddypress' ), waiting ) );
			}
		}

		function reset() {
			newestHtml = '';
			update( 0 );
		}

		/** Pressing the bar: the newest entries go in at the top of the stream. */
		function show() {
			var list = streamList();
			if ( ! list ) {
				return;
			}
			var before = list.firstElementChild;
			var shownCount = waiting;

			if ( own ) {
				var holder = document.createElement( 'div' );
				holder.innerHTML = newestHtml;
				Array.prototype.slice.call( holder.children ).reverse().forEach( function ( el ) {
					if ( el.id && document.getElementById( el.id ) ) {
						document.getElementById( el.id ).remove();
					}
					list.insertBefore( el, list.firstChild );
				} );
			} else {
				var link = list.querySelector( 'li.load-newest a' );
				if ( link ) {
					link.click();
				}
			}

			reset();
			if ( ! nouveau || stream ) {
				document.title = baseTitle;
			}

			var first = list.querySelector( ITEM );
			if ( first && first !== before ) {
				first.setAttribute( 'tabindex', '-1' );
				first.focus( { preventScroll: true } );
			}
			// To the wrapper's own place: while it is stuck to the window's top
			// it counts as in view, and nothing would scroll.
			wrap.style.position = 'static';
			wrap.scrollIntoView( { behavior: reducedMotion ? 'auto' : 'smooth', block: 'start' } );
			wrap.style.position = '';
			/* translators: %d: number of new activity posts now shown. */
			announce( sprintf( _n( '%d new post shown.', '%d new posts shown.', shownCount, 'communitykit-for-buddypress' ), shownCount ) );
		}

		/** The module's answer for a profile's stream. */
		function arrived( answer ) {
			var list = streamList();
			var holder = document.createElement( 'div' );
			// Nothing new, or another tab or filter was opened meanwhile.
			if ( ! answer || ! list || list !== askedFor ) {
				return;
			}
			lastRecorded = Math.max( lastRecorded, Number( answer.last ) || 0 );
			holder.innerHTML = String( answer.html || '' );
			// Already in the stream (the pack can add others' posts with the
			// member's own): not new, and never twice.
			Array.prototype.slice.call( holder.children ).forEach( function ( el ) {
				if ( el.id && document.getElementById( el.id ) ) {
					el.remove();
				}
			} );
			newestHtml = holder.innerHTML + newestHtml;
			update( waiting + countItems( holder ) );
		}

		$( document ).on( 'heartbeat-tick.communityKitFeed', function ( event, data ) {
			if ( stream ) {
				arrived( data && data.communitykit_feed );
				return;
			}
			if ( ! data || ! data.bp_activity_newest_activities ) {
				return;
			}
			var html = String( data.bp_activity_newest_activities.activities || '' );
			var holder = document.createElement( 'div' );
			holder.innerHTML = html;
			var found = holder.querySelectorAll( ':scope > ' + ITEM ).length;

			if ( own ) {
				newestHtml = html + newestHtml;
				lastRecorded = Number( data.bp_activity_newest_activities.last_recorded ) || lastRecorded;
				update( waiting + found );
				return;
			}

			// Let the pack add (or update) its own "Load newest" entry first.
			window.setTimeout( function () {
				var list = streamList();
				var entry = list && list.querySelector( 'li.load-newest a' );
				if ( ! entry ) {
					return;
				}
				var count = waiting + found;
				var inLabel = nouveau && /\((\d+)\)/.exec( entry.textContent );
				if ( inLabel ) {
					count = parseInt( inLabel[ 1 ], 10 );
				}
				update( count );
			}, 0 );
		} );

		if ( stream ) {
			if ( window.wp.heartbeat ) {
				window.wp.heartbeat.interval( stream.pulse );
			}
			$( document ).on( 'heartbeat-send.communityKitFeed', function ( event, data ) {
				askedFor = streamList();
				lastRecorded = lastRecorded || newestShown( askedFor );
				// Sent without posts in the stream too: it also tells
				// BuddyPress's own answer to stay out.
				data.communitykit_feed = {
					user: stream.user,
					stream: stream.name,
					since: lastRecorded,
					search: searchTerms(),
				};
				// Nouveau sends its own (its filter is in session storage).
				if ( ! nouveau ) {
					data.bp_heartbeat = packCookies();
				}
			} );
		} else if ( own ) {
			// What bp-legacy's script sends (Buddy Classic's does not).
			$( document ).on( 'heartbeat-send.communityKitFeed', function ( event, data ) {
				var list = streamList();
				if ( ! list ) {
					return;
				}
				lastRecorded = Math.max( lastRecorded, newestShown( list ) );
				data.bp_activity_last_recorded = lastRecorded;
				data.bp_heartbeat = packCookies();
			} );
		} else {
			// With a pinned post on top the packs ask for everything newer than
			// that old post, so posts already shown counted as new. After their
			// own handlers, which they add when the page is ready.
			$( function () {
				window.setTimeout( function () {
					$( document ).on( 'heartbeat-send.communityKitFeed', function ( event, data ) {
						var list = streamList();
						if ( list && list.querySelector( ':scope > ' + ITEM + '.communitykit-pinned' ) ) {
							data.bp_activity_last_recorded = Math.max( Number( data.bp_activity_last_recorded ) || 0, newestShown( list ) );
						}
					} );
				}, 0 );
			} );
		}

		document.addEventListener( 'visibilitychange', setTitle );

		// A new stream (tab, filter): what was waiting belonged to the old one.
		watchers.push( function () {
			var list = streamList();
			if ( list !== lastList ) {
				lastList = list;
				lastRecorded = 0;
				reset();
			}
			// Taken when the stream appears: a post of the member's own, added
			// later, must not hide what others posted just before it.
			if ( stream && ! lastRecorded ) {
				lastRecorded = newestShown( list );
			}
			ensureBar();
		} );

		if ( stream ) {
			lastRecorded = newestShown( lastList );
		}
		ensureBar();
	}

	if ( config.infinite ) {
		setupInfinite();
	}
	if ( config.refresh && window.jQuery ) {
		setupRefresh( window.jQuery );
	}
} )();
