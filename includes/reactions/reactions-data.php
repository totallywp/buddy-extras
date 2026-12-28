<?php
/**
 * Reactions: the data model. Loaded whenever BuddyPress is (see module.php).
 *
 * Every reaction is a BuddyPress favorite (user meta bp_favorite_activities,
 * activity meta favorite_count), so My Likes, BuddyPress's own screens and the
 * likes a site already has keep working, and switching the module off leaves
 * plain likes. The kind of reaction is a content relation of type `reaction`
 * (object type `activity` or `activity_comment`, one per member and item, the
 * value the reaction's key). A favorite without such a row is a `like`, so
 * existing likes need no migration, and a `like` is never stored as a row.
 *
 * - React: the row (unless it is a like), then the favorite if missing,
 *   through BuddyPress.
 * - Change: the row only.
 * - Remove: the favorite through BuddyPress; the row goes with it.
 * - A favorite removed anywhere else (BuddyPress's button, REST, the eraser)
 *   takes the row with it (bp_activity_remove_user_favorite), whether or not
 *   the module is on.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option holding the site's reaction types: their order, which are offered
 * and their labels.
 */
const COMMUNITYKIT_REACTIONS_OPTION = 'communitykit_reactions_types';

if ( function_exists( 'communitykit_register_relation_type' ) ) {
	communitykit_register_relation_type(
		'content',
		'reaction',
		array(
			'label'          => 'communitykit_reactions_relation_label',
			'object_types'   => array( 'activity', 'activity_comment' ),
			'sanitize_value' => 'sanitize_key',
		)
	);
}

add_action( 'bp_activity_remove_user_favorite', 'communitykit_reactions_favorite_removed', 10, 2 );

/**
 * The label of the relation type (personal data export).
 *
 * @since 1.5.0
 *
 * @return string
 */
function communitykit_reactions_relation_label() {
	return __( 'Reactions', 'communitykit-for-buddypress' );
}

/**
 * Every reaction type the plugin knows, with its emoji and default label.
 * `like` is the favorite itself and must stay first in this list.
 *
 * @since 1.5.0
 *
 * @return array<string, array{emoji: string, label: string}>
 */
function communitykit_reactions_known_types() {
	$types = array(
		'like'  => array(
			'emoji' => "\u{1F44D}",
			'label' => __( 'Like', 'communitykit-for-buddypress' ),
		),
		'love'  => array(
			'emoji' => "\u{2764}\u{FE0F}",
			'label' => __( 'Love', 'communitykit-for-buddypress' ),
		),
		'haha'  => array(
			'emoji' => "\u{1F602}",
			'label' => __( 'Haha', 'communitykit-for-buddypress' ),
		),
		'wow'   => array(
			'emoji' => "\u{1F62E}",
			'label' => __( 'Wow', 'communitykit-for-buddypress' ),
		),
		'sad'   => array(
			'emoji' => "\u{1F622}",
			'label' => __( 'Sad', 'communitykit-for-buddypress' ),
		),
		'angry' => array(
			'emoji' => "\u{1F621}",
			'label' => __( 'Angry', 'communitykit-for-buddypress' ),
		),
	);

	/**
	 * Filters the reaction types the plugin knows (key => emoji and label).
	 * Keys are lowercase letters, digits and underscores; `like` cannot be
	 * removed. The site owner chooses among these on the settings page.
	 *
	 * @since 1.5.0
	 *
	 * @param array $types Key => array( 'emoji' => string, 'label' => string ).
	 */
	$filtered = (array) apply_filters( 'communitykit_reactions_known_types', $types );
	$known    = array( 'like' => $types['like'] );
	foreach ( $filtered as $key => $type ) {
		$key = sanitize_key( (string) $key );
		if ( 'like' !== $key && '' !== $key && strlen( $key ) <= 64 && is_array( $type ) && ! empty( $type['emoji'] ) ) {
			$known[ $key ] = array(
				'emoji' => (string) $type['emoji'],
				'label' => isset( $type['label'] ) ? (string) $type['label'] : $key,
			);
		}
	}

	return $known;
}

/**
 * The site's reaction types in the site's order: key => emoji, label (the
 * site's own if it set one) and whether it is offered. A type that is not
 * offered still shows on the posts that have it.
 *
 * @since 1.5.0
 *
 * @param bool $offered_only Only the types members can choose.
 * @return array<string, array{emoji: string, label: string, enabled: bool}>
 */
function communitykit_reactions_types( $offered_only = false ) {
	$known  = communitykit_reactions_known_types();
	$stored = get_option( COMMUNITYKIT_REACTIONS_OPTION, array() );
	$stored = is_array( $stored ) ? $stored : array();
	$order  = isset( $stored['order'] ) && is_array( $stored['order'] ) ? array_map( 'strval', $stored['order'] ) : array();
	$on     = isset( $stored['enabled'] ) && is_array( $stored['enabled'] ) ? array_map( 'strval', $stored['enabled'] ) : array_keys( $known );
	$labels = isset( $stored['labels'] ) && is_array( $stored['labels'] ) ? $stored['labels'] : array();

	// The stored order first, then the types it does not name (new ones).
	$keys  = array_values( array_unique( array_merge( array_intersect( $order, array_keys( $known ) ), array_keys( $known ) ) ) );
	$types = array();
	foreach ( $keys as $key ) {
		$enabled = 'like' === $key || in_array( $key, $on, true );
		if ( $offered_only && ! $enabled ) {
			continue;
		}
		$label         = isset( $labels[ $key ] ) && is_string( $labels[ $key ] ) && '' !== trim( $labels[ $key ] ) ? $labels[ $key ] : $known[ $key ]['label'];
		$types[ $key ] = array(
			'emoji'   => $known[ $key ]['emoji'],
			'label'   => $label,
			'enabled' => $enabled,
		);
	}

	return $types;
}

/**
 * One reaction type for display (offered or not); an unknown key (a type a
 * filter took away) shows as a like.
 *
 * @since 1.5.0
 *
 * @param string $key Reaction key.
 * @return array{key: string, emoji: string, label: string, enabled: bool}
 */
function communitykit_reactions_type( $key ) {
	$types = communitykit_reactions_types();
	$key   = isset( $types[ $key ] ) ? $key : 'like';

	return array( 'key' => $key ) + $types[ $key ];
}

/**
 * Cleans the stored types setting: order (known keys), offered keys (always
 * `like`) and labels (plain text, at most 40 characters; empty = the default).
 *
 * @since 1.5.0
 *
 * @param mixed $value Raw value: order (keys), enabled (keys), labels (key => text).
 * @return array{order: string[], enabled: string[], labels: array<string, string>}
 */
function communitykit_reactions_sanitize_types( $value ) {
	$known = array_keys( communitykit_reactions_known_types() );
	$value = is_array( $value ) ? $value : array();
	$clean = array(
		'order'   => array(),
		'enabled' => array( 'like' ),
		'labels'  => array(),
	);

	foreach ( isset( $value['order'] ) && is_array( $value['order'] ) ? $value['order'] : array() as $key ) {
		if ( is_string( $key ) && in_array( $key, $known, true ) && ! in_array( $key, $clean['order'], true ) ) {
			$clean['order'][] = $key;
		}
	}
	$clean['order'] = array_values( array_unique( array_merge( $clean['order'], $known ) ) );

	foreach ( isset( $value['enabled'] ) && is_array( $value['enabled'] ) ? $value['enabled'] : array() as $key ) {
		if ( is_string( $key ) && in_array( $key, $known, true ) && ! in_array( $key, $clean['enabled'], true ) ) {
			$clean['enabled'][] = $key;
		}
	}

	foreach ( isset( $value['labels'] ) && is_array( $value['labels'] ) ? $value['labels'] : array() as $key => $label ) {
		if ( in_array( (string) $key, $known, true ) && is_string( $label ) ) {
			$label = trim( sanitize_text_field( $label ) );
			if ( '' !== $label ) {
				$clean['labels'][ (string) $key ] = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 40 ) : substr( $label, 0, 40 );
			}
		}
	}

	return $clean;
}

/**
 * The relation's object type for an activity item: `activity_comment` for a
 * reply, else `activity`.
 *
 * @since 1.5.0
 *
 * @param object|null $activity Activity item (needs `type`).
 * @return string
 */
function communitykit_reactions_object_type( $activity ) {
	return is_object( $activity ) && isset( $activity->type ) && 'activity_comment' === $activity->type ? 'activity_comment' : 'activity';
}

/**
 * An activity item by id, or null.
 *
 * @since 1.5.0
 *
 * @param int $activity_id Activity id.
 * @return BP_Activity_Activity|null
 */
function communitykit_reactions_activity( $activity_id ) {
	$activity_id = (int) $activity_id;
	if ( $activity_id <= 0 || ! class_exists( 'BP_Activity_Activity' ) ) {
		return null;
	}
	$activity = new BP_Activity_Activity( $activity_id );

	return empty( $activity->id ) ? null : $activity;
}

/**
 * Whether a member has favorited an item (BuddyPress's user meta).
 *
 * @since 1.5.0
 *
 * @param int $user_id     Member.
 * @param int $activity_id Activity id.
 * @return bool
 */
function communitykit_reactions_is_favorite( $user_id, $activity_id ) {
	if ( (int) $user_id <= 0 ) {
		return false;
	}
	$favorites = bp_get_user_meta( (int) $user_id, 'bp_favorite_activities', true );

	return is_array( $favorites ) && in_array( (int) $activity_id, array_map( 'intval', $favorites ), true );
}

/**
 * A member's reaction to an item: '' for none, `like` for a favorite
 * without a reaction row, else the row's key.
 *
 * @since 1.5.0
 *
 * @param int        $user_id  Member.
 * @param object|int $activity Activity item or id.
 * @return string
 */
function communitykit_reactions_get( $user_id, $activity ) {
	if ( ! is_object( $activity ) ) {
		$activity = communitykit_reactions_activity( (int) $activity );
	}
	if ( ! $activity || ! communitykit_reactions_is_favorite( (int) $user_id, (int) $activity->id ) ) {
		return '';
	}
	$value = function_exists( 'communitykit_content_relation_get' )
		? communitykit_content_relation_get( (int) $user_id, communitykit_reactions_object_type( $activity ), (int) $activity->id, 'reaction' )
		: null;

	return is_string( $value ) && '' !== $value ? $value : 'like';
}

/**
 * Sets, changes or removes a member's reaction. No permission check: the
 * callers (the AJAX handler, the no-JavaScript link) check the nonce, that
 * the member may read the item and the interaction gate.
 *
 * @since 1.5.0
 *
 * @param int        $user_id  Member.
 * @param object|int $activity Activity item or id.
 * @param string     $reaction A reaction key, or '' to remove.
 * @return true|WP_Error
 */
function communitykit_reactions_react( $user_id, $activity, $reaction ) {
	$user_id = (int) $user_id;
	if ( ! is_object( $activity ) ) {
		$activity = communitykit_reactions_activity( (int) $activity );
	}
	if ( $user_id <= 0 || ! $activity ) {
		return new WP_Error( 'communitykit_reactions_item', __( 'This post does not exist any more.', 'communitykit-for-buddypress' ) );
	}

	$activity_id = (int) $activity->id;
	$object_type = communitykit_reactions_object_type( $activity );
	$current     = communitykit_reactions_get( $user_id, $activity );
	$reaction    = (string) $reaction;

	if ( '' === $reaction ) {
		if ( '' !== $current ) {
			bp_activity_remove_user_favorite( $activity_id, $user_id );
		}
		// Also a row left by an older path; the listener removed it otherwise.
		communitykit_content_relation_remove( $user_id, $object_type, $activity_id, 'reaction' );

		return true;
	}

	$waiting = communitykit_activity_waiting_refusal( $activity, $user_id );
	if ( '' !== $waiting ) {
		return new WP_Error( 'communitykit_reactions_refused', $waiting );
	}
	if ( communitykit_activity_is_waiting( $activity ) ) {
		// They may not see it: the answer above for what does not exist.
		return new WP_Error( 'communitykit_reactions_item', __( 'This post does not exist any more.', 'communitykit-for-buddypress' ) );
	}

	$offered = communitykit_reactions_types( true );
	if ( $reaction !== $current && ! isset( $offered[ $reaction ] ) ) {
		return new WP_Error( 'communitykit_reactions_type', __( 'This reaction is not available.', 'communitykit-for-buddypress' ) );
	}

	// The row before the favorite: the favorite's notification reads it.
	if ( 'like' === $reaction ) {
		communitykit_content_relation_remove( $user_id, $object_type, $activity_id, 'reaction' );
	} elseif ( ! communitykit_content_relation_set( $user_id, $object_type, $activity_id, 'reaction', $reaction ) ) {
		return new WP_Error( 'communitykit_reactions_refused', __( 'Your reaction could not be saved.', 'communitykit-for-buddypress' ) );
	}

	if ( '' === $current && ! bp_activity_add_user_favorite( $activity_id, $user_id ) ) {
		communitykit_content_relation_remove( $user_id, $object_type, $activity_id, 'reaction' );

		return new WP_Error( 'communitykit_reactions_refused', __( 'Your reaction could not be saved.', 'communitykit-for-buddypress' ) );
	}

	/**
	 * Fires after a member's reaction was set or changed.
	 *
	 * @since 1.5.0
	 *
	 * @param int    $user_id     Member.
	 * @param int    $activity_id Item.
	 * @param string $reaction    The new reaction.
	 * @param string $previous    The reaction before ('' for none).
	 */
	do_action( 'communitykit_reaction_set', $user_id, $activity_id, $reaction, $current );

	return true;
}

/**
 * A favorite was removed (by any path): its reaction row goes too.
 *
 * @since 1.5.0
 *
 * @param int $activity_id Activity id.
 * @param int $user_id     Member.
 */
function communitykit_reactions_favorite_removed( $activity_id, $user_id ) {
	if ( ! function_exists( 'communitykit_content_relation_remove' ) ) {
		return;
	}
	foreach ( array( 'activity', 'activity_comment' ) as $object_type ) {
		communitykit_content_relation_remove( (int) $user_id, $object_type, (int) $activity_id, 'reaction' );
	}
}

/**
 * The reactions of an item as a viewer gets to see them: the total, the
 * count per type (largest first, then the site's order) and the viewer's
 * own. Members hidden from the viewer (blocks, mutes) are left out of the
 * counts: the viewer sees the total of the reactions they could list.
 *
 * @since 1.5.0
 *
 * @param object|int $activity  Activity item or id.
 * @param int|null   $viewer_id Viewer; null for the current member.
 * @return array{total: int, counts: array<string, int>, mine: string}
 */
function communitykit_reactions_summary( $activity, $viewer_id = null ) {
	if ( ! is_object( $activity ) ) {
		$activity = communitykit_reactions_activity( (int) $activity );
	}
	$summary = array(
		'total'  => 0,
		'counts' => array(),
		'mine'   => '',
	);
	if ( ! $activity ) {
		return $summary;
	}

	$viewer_id   = null === $viewer_id ? (int) get_current_user_id() : (int) $viewer_id;
	$activity_id = (int) $activity->id;
	$object_type = communitykit_reactions_object_type( $activity );
	$total       = max( 0, (int) bp_activity_get_meta( $activity_id, 'favorite_count' ) );
	$counts      = array();

	foreach ( (array) communitykit_content_relation_counts( $object_type, $activity_id, 'reaction' ) as $key => $count ) {
		$type = communitykit_reactions_type( (string) $key );
		if ( 'like' !== $type['key'] ) {
			$counts[ $type['key'] ] = ( $counts[ $type['key'] ] ?? 0 ) + (int) $count;
		}
	}

	$hidden = function_exists( 'communitykit_hidden_member_ids' ) && $viewer_id > 0 ? communitykit_hidden_member_ids( $viewer_id ) : array();
	foreach ( $hidden as $hidden_id ) {
		$theirs = communitykit_reactions_get( (int) $hidden_id, $activity );
		if ( '' === $theirs ) {
			continue;
		}
		--$total;
		if ( 'like' !== $theirs && isset( $counts[ $theirs ] ) ) {
			--$counts[ $theirs ];
		}
	}

	$counts['like'] = max( 0, $total - array_sum( $counts ) );
	$order          = array_flip( array_keys( communitykit_reactions_types() ) );
	$counts         = array_filter( $counts );
	uksort(
		$counts,
		function ( $a, $b ) use ( $counts, $order ) {
			return array( $counts[ $b ], $order[ $a ] ?? 99 ) <=> array( $counts[ $a ], $order[ $b ] ?? 99 );
		}
	);

	$summary['total']  = max( 0, $total );
	$summary['counts'] = $counts;
	$summary['mine']   = $viewer_id > 0 ? communitykit_reactions_get( $viewer_id, $activity ) : '';

	return $summary;
}

/**
 * The members who reacted to an item, as a viewer may see them (hidden
 * members left out), newest first, optionally of one type, paginated.
 * Reads the `like` rows the relations layer mirrors from the favorites.
 *
 * @since 1.5.0
 *
 * @param object|int $activity  Activity item or id.
 * @param int|null   $viewer_id Viewer; null for the current member.
 * @param array      $args      type ('' for all), page (1), per_page (20).
 * @return array{members: array<int, array{id: int, reaction: string}>, total: int, more: bool}
 */
function communitykit_reactions_members( $activity, $viewer_id = null, $args = array() ) {
	if ( ! is_object( $activity ) ) {
		$activity = communitykit_reactions_activity( (int) $activity );
	}
	$result = array(
		'members' => array(),
		'total'   => 0,
		'more'    => false,
	);
	if ( ! $activity ) {
		return $result;
	}

	$viewer_id   = null === $viewer_id ? (int) get_current_user_id() : (int) $viewer_id;
	$type        = isset( $args['type'] ) ? (string) $args['type'] : '';
	$page        = max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 );
	$per_page    = max( 1, min( 100, isset( $args['per_page'] ) ? (int) $args['per_page'] : 20 ) );
	$activity_id = (int) $activity->id;
	$object_type = communitykit_reactions_object_type( $activity );
	$hidden      = function_exists( 'communitykit_hidden_member_ids' ) && $viewer_id > 0 ? communitykit_hidden_member_ids( $viewer_id ) : array();

	$users  = array_map( 'intval', (array) communitykit_content_relation_users( $object_type, $activity_id, 'like', array( 'per_page' => 0 ) ) );
	$values = array();
	foreach ( array_keys( (array) communitykit_content_relation_counts( $object_type, $activity_id, 'reaction' ) ) as $key ) {
		foreach ( (array) communitykit_content_relation_users(
			$object_type,
			$activity_id,
			'reaction',
			array(
				'value'    => (string) $key,
				'per_page' => 0,
			)
		) as $user_id ) {
			$values[ (int) $user_id ] = communitykit_reactions_type( (string) $key )['key'];
		}
	}

	$members = array();
	foreach ( $users as $user_id ) {
		if ( in_array( $user_id, $hidden, true ) ) {
			continue;
		}
		$reaction = $values[ $user_id ] ?? 'like';
		if ( '' === $type || $type === $reaction ) {
			$members[] = array(
				'id'       => $user_id,
				'reaction' => $reaction,
			);
		}
	}

	$result['total']   = count( $members );
	$result['members'] = array_slice( $members, ( $page - 1 ) * $per_page, $per_page );
	$result['more']    = $result['total'] > $page * $per_page;

	return $result;
}

/**
 * Where reaction rows and favorites disagree: rows whose member has not
 * favorited the item (any longer). Together with the likes mirror
 * (communitykit_relations_likes_differences()) this proves the model.
 *
 * @since 1.5.0
 *
 * @param int[]|null $user_ids Members to check; null for everyone.
 * @return array<int, int[]> Member => activity ids of orphan rows.
 */
function communitykit_reactions_orphans( $user_ids = null ) {
	global $wpdb;

	if ( ! class_exists( 'CommunityKit_Relations_Schema' ) || ! CommunityKit_Relations_Schema::ready() ) {
		return array();
	}
	$table = CommunityKit_Relations_Schema::content_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A diagnostic, never on a page.
	$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, object_id FROM %i WHERE type = %s', $table, 'reaction' ) );
	$filter  = null === $user_ids ? null : array_map( 'intval', (array) $user_ids );
	$orphans = array();
	foreach ( (array) $rows as $row ) {
		$user_id = (int) $row->user_id;
		if ( null !== $filter && ! in_array( $user_id, $filter, true ) ) {
			continue;
		}
		if ( ! communitykit_reactions_is_favorite( $user_id, (int) $row->object_id ) ) {
			$orphans[ $user_id ][] = (int) $row->object_id;
		}
	}

	return $orphans;
}

/**
 * Whether reactions, likes and favorites agree: no reaction row without its
 * favorite, and the like mirror equal to the favorites.
 *
 * @since 1.5.0
 *
 * @param int[]|null $user_ids Members to check; null for everyone.
 * @return bool
 */
function communitykit_reactions_in_sync( $user_ids = null ) {
	$likes = function_exists( 'communitykit_relations_likes_in_sync' ) ? communitykit_relations_likes_in_sync( $user_ids ) : true;

	return $likes && ! communitykit_reactions_orphans( $user_ids );
}

add_filter( 'bp_activity_set_favorites_scope_args', 'communitykit_reactions_favorites_scope_without_replies', 20, 2 );
add_filter( 'bp_get_total_favorite_count_for_user', 'communitykit_reactions_favorite_count_without_replies', 10, 2 );

/**
 * The replies among a member's favorites (replies are favorited only by
 * reacting to them).
 *
 * @since 1.5.0
 *
 * @param int $user_id Member.
 * @return int[]
 */
function communitykit_reactions_favorite_reply_ids( $user_id ) {
	global $wpdb;

	$favorites = bp_get_user_meta( (int) $user_id, 'bp_favorite_activities', true );
	$favorites = is_array( $favorites ) ? array_values( array_filter( array_map( 'intval', $favorites ) ) ) : array();
	if ( ! $favorites || ! bp_is_active( 'activity' ) ) {
		return array();
	}

	$cache_key = 'replies_' . md5( implode( ',', $favorites ) );
	$cached    = wp_cache_get( $cache_key, 'communitykit_reactions' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Cached below.
	$replies = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE type = %s AND id IN ( ' . implode( ', ', array_fill( 0, count( $favorites ), '%d' ) ) . ' )', array_merge( array( buddypress()->activity->table_name, 'activity_comment' ), $favorites ) ) );
	$replies = array_map( 'intval', (array) $replies );
	wp_cache_set( $cache_key, $replies, 'communitykit_reactions', 300 );

	return $replies;
}

/**
 * My Favorites / My Likes list posts only: BuddyPress's favorites scope shows
 * every favorited id as an item (display_comments on), so a reply someone
 * reacted to would appear there as a post.
 *
 * @since 1.5.0
 *
 * @param mixed $retval The scope's query arguments.
 * @param array $filter The stream's filter.
 * @return mixed
 */
function communitykit_reactions_favorites_scope_without_replies( $retval, $filter = array() ) {
	if ( ! is_array( $retval ) ) {
		return $retval;
	}
	$user_id = ! empty( $filter['filter']['user_id'] ) ? (int) $filter['filter']['user_id'] : ( ! empty( $filter['user_id'] ) ? (int) $filter['user_id'] : (int) ( bp_displayed_user_id() ? bp_displayed_user_id() : bp_loggedin_user_id() ) );
	$replies = communitykit_reactions_favorite_reply_ids( $user_id );

	return $replies ? communitykit_reactions_scope_without( $retval, $replies ) : $retval;
}

/**
 * Takes ids out of the `id IN (...)` clause of a scope's query arguments,
 * wherever it sits (other filters may nest the scope's clauses).
 *
 * @since 1.5.0
 * @access private
 *
 * @param array $clauses Query clauses.
 * @param int[] $ids     Ids to take out.
 * @return array
 */
function communitykit_reactions_scope_without( array $clauses, array $ids ) {
	foreach ( $clauses as $key => $clause ) {
		if ( 'override' === $key || ! is_array( $clause ) ) {
			continue;
		}
		if ( isset( $clause['column'], $clause['value'] ) && 'id' === $clause['column'] && ( ! isset( $clause['compare'] ) || 'IN' === strtoupper( (string) $clause['compare'] ) ) && is_array( $clause['value'] ) ) {
			$left                     = array_values( array_diff( array_map( 'intval', $clause['value'] ), $ids ) );
			$clauses[ $key ]['value'] = $left ? $left : array( 0 );
		} else {
			$clauses[ $key ] = communitykit_reactions_scope_without( $clause, $ids );
		}
	}

	return $clauses;
}

/**
 * The favorites count of the My Favorites / My Likes tab, without replies.
 *
 * @since 1.5.0
 *
 * @param int|bool $count   The count (false for none).
 * @param int      $user_id Member.
 * @return int|bool
 */
function communitykit_reactions_favorite_count_without_replies( $count, $user_id = 0 ) {
	if ( ! $count ) {
		return $count;
	}
	$user_id = $user_id ? (int) $user_id : (int) ( bp_displayed_user_id() ? bp_displayed_user_id() : bp_loggedin_user_id() );

	return max( 0, (int) $count - count( communitykit_reactions_favorite_reply_ids( $user_id ) ) );
}
