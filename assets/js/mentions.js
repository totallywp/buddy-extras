/**
 * CommunityKit: @mention suggestions (includes/mentions/mentions-functions.php,
 * docs/features/mentions.md).
 *
 * What Mentions adds to the shared list (suggestions.js, which has the
 * combobox, the keyboard and the announcements): members for what follows an
 * @, in groups (friends, followed members, the group's members, others).
 * Takes over BuddyPress's At.js list in the activity forms
 * (communityKitMentions.fields); elsewhere BuddyPress's list stays. Answers
 * are kept per term and group.
 *
 * jQuery only to remove At.js from a field where it is there.
 */
( function () {
	'use strict';

	var cfg = window.communityKitMentions || {},
		strings = cfg.strings || {},
		minChars = Math.max( 1, parseInt( cfg.minChars, 10 ) || 1 );

	if ( ! cfg.ajaxUrl || ! cfg.fields || ! window.communityKit || ! window.communityKit.suggestions ) {
		return;
	}

	/**
	 * The group the form is in: the field's data-suggestions-group-id (as
	 * BuddyPress's list reads it), else the group page's.
	 *
	 * @param {Object} field Text field.
	 * @return {number} Group id or 0.
	 */
	function groupOf( field ) {
		var id = parseInt( field.textarea.getAttribute( 'data-suggestions-group-id' ), 10 );
		return id > 0 ? id : ( parseInt( cfg.groupId, 10 ) || 0 );
	}

	window.communityKit.suggestions.register( {
		id: 'mentions',
		fields: cfg.fields,
		label: strings.list || 'Members to mention',
		delay: 150,
		none: strings.none,

		term: function ( before ) {
			var match = /(?:^|[\s(\[{"'>])@([\p{L}\p{N}._-]*)$/u.exec( before );
			return match && match[ 1 ].length >= minChars ? { length: match[ 1 ].length + 1, term: match[ 1 ] } : null;
		},

		key: function ( term, field ) {
			return groupOf( field ) + ':' + term.toLowerCase();
		},

		load: function ( term, field ) {
			var group = groupOf( field ),
				url = cfg.ajaxUrl + '?action=communitykit_mentions&_wpnonce=' + encodeURIComponent( cfg.nonce ) +
					'&term=' + encodeURIComponent( term ) + ( group ? '&group_id=' + group : '' );
			return window.fetch( url, { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
				.then( function ( response ) {
					return response.ok ? response.json() : null;
				} )
				.then( function ( json ) {
					return json && json.success ? json.data : null;
				} );
		},

		group: function ( item ) {
			var key = item.group || 'members';
			return strings[ key ] || key;
		},

		fill: function ( option, item, el ) {
			if ( item.avatar ) {
				option.appendChild( el( 'img', { class: 'communitykit-mentions__avatar', src: item.avatar, alt: '', width: '32', height: '32', loading: 'lazy' } ) );
			}
			option.appendChild( el( 'span', { class: 'communitykit-suggestions__name' }, item.name ) );
			option.appendChild( el( 'span', { class: 'communitykit-suggestions__detail' }, '@' + item.mention ) );
		},

		text: function ( item ) {
			return '@' + item.mention;
		},

		found: function ( count ) {
			return ( cfg.counts && cfg.counts[ count ] ) || String( count );
		},

		inserted: function ( text ) {
			return ( strings.inserted || '%s' ).replace( '%s', text );
		},

		/**
		 * Removes At.js from a field (BuddyPress binds it on load, Edit
		 * Activity when it opens the box), so one list opens, not two.
		 *
		 * @param {HTMLElement} area Textarea.
		 */
		takeOver: function ( area ) {
			var $ = window.jQuery;
			if ( $ && $.fn && $.fn.atwho && $( area ).data( 'atwho' ) ) {
				try {
					$( area ).atwho( 'destroy' );
				} catch ( err ) {
					// At.js not set up on it after all.
				}
			}
		}
	} );
}() );
