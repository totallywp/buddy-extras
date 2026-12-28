<?php
/**
 * Post Audience: which choices a place offers and their words, and what an
 * author may change a post to (docs/features/audience.md). The words and
 * rules are those of the approved design.
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How many people a level reaches, to compare two levels of one place.
 *
 * @since 1.6.0
 *
 * @param string $level Level.
 * @return int 4 (everyone) to 1 (only me, and anything unknown).
 */
function communitykit_activity_audience_size( $level ) {
	$sizes = array(
		'public'    => 4,
		'loggedin'  => 3,
		'friends'   => 2,
		'grouponly' => 2,
	);

	return isset( $sizes[ $level ] ) ? $sizes[ $level ] : 1;
}

/**
 * Whether the whole community is for members only (BuddyPress's community
 * visibility): "Everyone" then already means every member.
 *
 * @since 1.6.0
 *
 * @return bool
 */
function communitykit_activity_audience_members_only() {
	return function_exists( 'bp_get_community_visibility' ) && 'members' === bp_get_community_visibility( 'activity' );
}

/**
 * The name, explanation and icon id of each level, for its author.
 *
 * @since 1.6.0
 *
 * @return array<string, array{id: string, name: string, explanation: string, icon: string}>
 */
function communitykit_activity_audience_words() {
	return array(
		'public'    => array(
			'id'          => 'public',
			'name'        => __( 'Everyone', 'communitykit-for-buddypress' ),
			'explanation' => communitykit_activity_audience_members_only() ? __( 'Anyone who is logged in', 'communitykit-for-buddypress' ) : __( 'Anyone, also people who are not logged in', 'communitykit-for-buddypress' ),
			'icon'        => 'everyone',
		),
		'loggedin'  => array(
			'id'          => 'loggedin',
			'name'        => __( 'Logged-in members', 'communitykit-for-buddypress' ),
			'explanation' => __( 'Anyone who is logged in', 'communitykit-for-buddypress' ),
			'icon'        => 'members',
		),
		'friends'   => array(
			'id'          => 'friends',
			'name'        => __( 'My friends', 'communitykit-for-buddypress' ),
			'explanation' => __( 'Only your friends', 'communitykit-for-buddypress' ),
			'icon'        => 'friends',
		),
		'grouponly' => array(
			'id'          => 'grouponly',
			'name'        => __( 'Group members', 'communitykit-for-buddypress' ),
			'explanation' => __( 'Only the members of this group', 'communitykit-for-buddypress' ),
			'icon'        => 'group',
		),
		'onlyme'    => array(
			'id'          => 'onlyme',
			'name'        => __( 'Only me', 'communitykit-for-buddypress' ),
			'explanation' => __( 'Nobody else', 'communitykit-for-buddypress' ),
			'icon'        => 'onlyme',
		),
	);
}

/**
 * The choices for the place a post goes to, in order.
 *
 * Own profile: Everyone, Logged-in members, My friends, Only me. Another
 * member's profile (their Wall): without Only me, and My friends only when
 * the two are friends. A public group: Everyone, Logged-in members, Group
 * members. A private or hidden group: no choice, `sentence` says why.
 * Logged-in members is left out on a site that is for members only.
 *
 * @since 1.6.0
 *
 * @param array<string, int> $args {
 *     Optional. The place.
 *
 *     @type int $user_id      The author. Default the current user.
 *     @type int $group_id     The group the post goes to.
 *     @type int $wall_user_id The member whose profile it goes to.
 * }
 * @return array{levels: array<string, array{id: string, name: string, explanation: string, icon: string}>, start: string, locked: bool, sentence: string}
 */
function communitykit_activity_audience_levels( $args = array() ) {
	$user_id  = isset( $args['user_id'] ) ? (int) $args['user_id'] : (int) get_current_user_id();
	$group_id = isset( $args['group_id'] ) ? (int) $args['group_id'] : 0;
	$wall_id  = isset( $args['wall_user_id'] ) ? (int) $args['wall_user_id'] : 0;
	$result   = array(
		'levels'   => array(),
		'start'    => 'public',
		'locked'   => false,
		'sentence' => '',
	);

	if ( $group_id > 0 ) {
		$group = bp_is_active( 'groups' ) ? groups_get_group( $group_id ) : null;
		if ( ! $group || empty( $group->id ) || 'public' !== $group->status ) {
			$result['start']    = 'grouponly';
			$result['locked']   = true;
			$result['sentence'] = $group && ! empty( $group->id )
				/* translators: %s: name of a group. */
				? sprintf( __( '%s is a private group: only its members can see this post.', 'communitykit-for-buddypress' ), $group->name )
				: __( 'Only the members of this group can see this post.', 'communitykit-for-buddypress' );

			return $result;
		}
		$ids = array( 'public', 'loggedin', 'grouponly' );
	} else {
		$ids = array( 'public', 'loggedin' );
		if ( bp_is_active( 'friends' ) && ( $wall_id <= 0 || $wall_id === $user_id || communitykit_visibility_are_friends( $user_id, $wall_id ) ) ) {
			$ids[] = 'friends';
		}
		if ( $wall_id <= 0 || $wall_id === $user_id ) {
			$ids[] = 'onlyme';
		}
	}
	if ( communitykit_activity_audience_members_only() ) {
		$ids = array_diff( $ids, array( 'loggedin' ) );
	}

	$words = communitykit_activity_audience_words();
	foreach ( $ids as $id ) {
		$result['levels'][ $id ] = $words[ $id ];
	}
	$result['start'] = communitykit_activity_audience_fit( (string) communitykit_get_settings()['audience_default'], $result );

	return $result;
}

/**
 * A level as it can be used in a place: itself when the place offers it,
 * else the narrowest the place offers. In a private group that is its
 * members, whatever was chosen.
 *
 * @since 1.6.0
 *
 * @param string                                            $level   Level; anything unknown counts as onlyme.
 * @param array{levels: array<string, mixed>, locked: bool} $offered Result of communitykit_activity_audience_levels().
 * @return string
 */
function communitykit_activity_audience_fit( $level, $offered ) {
	$level = communitykit_visibility_sanitize( $level, 'activity' );
	if ( $offered['locked'] ) {
		return 'public' === $level ? 'public' : 'grouponly';
	}
	if ( isset( $offered['levels'][ $level ] ) ) {
		return $level;
	}
	if ( 'loggedin' === $level && communitykit_activity_audience_members_only() ) {
		// Not offered there because it says the same as Everyone; it still
		// holds when the site opens up later.
		return 'loggedin';
	}

	$narrowest = 'public';
	foreach ( array_keys( $offered['levels'] ) as $id ) {
		if ( communitykit_activity_audience_size( $id ) < communitykit_activity_audience_size( $narrowest ) ) {
			$narrowest = $id;
		}
	}

	return $narrowest;
}

/**
 * The choice after a member moved the post they are writing to another place
 * ("Post in"), with the words for them when it had to change. Only for the
 * form: they see it and can still choose. What a request may store is
 * decided by communitykit_activity_audience_fit().
 *
 * @since 1.6.0
 *
 * @param string             $level Level chosen so far.
 * @param array<string, int> $place The new place, see communitykit_activity_audience_levels().
 * @return array{level: string, changed: bool, message: string}
 */
function communitykit_activity_audience_move( $level, $place ) {
	$offered = communitykit_activity_audience_levels( $place );
	if ( $offered['locked'] ) {
		return array(
			'level'   => $offered['start'],
			'changed' => $offered['start'] !== $level,
			'message' => $offered['sentence'],
		);
	}
	if ( isset( $offered['levels'][ $level ] ) ) {
		return array(
			'level'   => $level,
			'changed' => false,
			'message' => '',
		);
	}

	// The place's own smallest choice that is shared with others.
	$next = 'public';
	foreach ( array( 'loggedin', 'friends', 'grouponly' ) as $id ) {
		if ( isset( $offered['levels'][ $id ] ) ) {
			$next = $id;
		}
	}
	if ( 'onlyme' !== $level && communitykit_activity_audience_size( $next ) > communitykit_activity_audience_size( $level ) ) {
		// Never to more people (no friends on this site, or a Wall of someone
		// who is no friend): the smallest the place has.
		$next = communitykit_activity_audience_fit( $level, $offered );
	}
	$words = communitykit_activity_audience_words();
	$where = __( 'My Profile', 'communitykit-for-buddypress' );
	if ( ! empty( $place['group_id'] ) ) {
		$where = groups_get_group( (int) $place['group_id'] )->name;
	} elseif ( ! empty( $place['wall_user_id'] ) ) {
		$where = bp_core_get_user_displayname( (int) $place['wall_user_id'] );
	}

	return array(
		'level'   => $next,
		'changed' => true,
		'message' => sprintf(
			/* translators: 1: a choice of who can see the post, e.g. Only me. 2: where the post goes, e.g. the name of a group. 3: the new choice. */
			__( '“%1$s” does not exist in %2$s. This post is now for %3$s.', 'communitykit-for-buddypress' ),
			isset( $words[ $level ] ) ? $words[ $level ]['name'] : $level,
			$where,
			$words[ $next ]['name']
		),
	);
}

/**
 * Where a stored post is, in the form of
 * communitykit_activity_audience_levels(). The member whose Wall it was
 * written on is known for posts made since the module exists.
 *
 * @since 1.6.0
 *
 * @param object $row Row of a post.
 * @return array{user_id: int, group_id: int, wall_user_id: int}
 */
function communitykit_activity_audience_place( $row ) {
	return array(
		'user_id'      => (int) $row->user_id,
		'group_id'     => 'groups' === $row->component ? (int) $row->item_id : 0,
		'wall_user_id' => (int) bp_activity_get_meta( (int) $row->id, COMMUNITYKIT_AUDIENCE_WALL_META ),
	);
}

/**
 * "Bob", "Bob and Carol", "Bob, Carol and Dave". Members are called by
 * their first name, as the mention warning calls them (and BuddyPress
 * greets: "What's new, Alice?"); by their display name when two of them
 * share a first name.
 *
 * @since 1.6.0
 *
 * @param int[] $user_ids Members.
 * @return string Plain text.
 */
function communitykit_activity_audience_names( $user_ids ) {
	$full  = array();
	$first = array();
	foreach ( $user_ids as $user_id ) {
		$name    = html_entity_decode( (string) bp_core_get_user_displayname( $user_id ), ENT_QUOTES, 'UTF-8' );
		$name    = '' !== $name ? $name : __( 'A member', 'communitykit-for-buddypress' );
		$full[]  = $name;
		$first[] = (string) bp_get_user_firstname( $name );
	}
	$counts = array_count_values( $first );
	$names  = array();
	foreach ( $full as $i => $name ) {
		$names[] = '' !== $first[ $i ] && 1 === $counts[ $first[ $i ] ] ? $first[ $i ] : $name;
	}
	if ( count( $names ) < 2 ) {
		return implode( '', $names );
	}
	$last = array_pop( $names );

	/* translators: 1: a member's name, or several names joined by the list separator, 2: the last name. */
	return sprintf( __( '%1$s and %2$s', 'communitykit-for-buddypress' ), implode( _x( ', ', 'between names', 'communitykit-for-buddypress' ), $names ), $last );
}

/**
 * The activity meta of a reply: the audience its post had when it was
 * written. Only kept when that was not everyone.
 */
const COMMUNITYKIT_AUDIENCE_WRITTEN_META = 'communitykit_audience_written';

/**
 * The replies of other members under a post, with the audience each was
 * written under.
 *
 * @since 1.6.0
 *
 * @param object $post Row of the post.
 * @return array<int, array{user_id: int, written: string}> Reply id => facts.
 */
function communitykit_activity_audience_replies( $post ) {
	global $wpdb;

	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, user_id, privacy FROM %i WHERE type = 'activity_comment' AND item_id = %d AND user_id <> %d AND is_spam = 0 ORDER BY id", CommunityKit_Activity_Audience_Column::table(), $post->id, $post->user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Asked when an author opens or makes a change; must be the present state.
	if ( ! $rows ) {
		return array();
	}

	bp_activity_update_meta_cache( wp_list_pluck( $rows, 'id' ) );
	$now     = CommunityKit_Activity_Audience_Column::level( $post );
	$replies = array();
	foreach ( $rows as $row ) {
		$written = (string) bp_activity_get_meta( (int) $row->id, COMMUNITYKIT_AUDIENCE_WRITTEN_META );
		if ( '' === $written ) {
			// A reply that does not carry its post's level was written while the
			// plugin was off, under the level the post has.
			$written = CommunityKit_Activity_Audience_Column::level( $row ) !== $now ? $now : 'public';
		}
		$replies[ (int) $row->id ] = array(
			'user_id' => (int) $row->user_id,
			'written' => communitykit_visibility_sanitize( $written, 'activity' ),
		);
	}

	return $replies;
}

/**
 * What the author of a post may change its audience to: one row per choice
 * of its place, and the present one when the place no longer offers it.
 *
 * Smaller is always allowed; `note` then says who replied and will no
 * longer see the post (`lost`). Bigger is refused, with the `reason`, when
 * someone else replied while the audience was smaller than the new one.
 *
 * @since 1.6.0
 *
 * @param int $activity_id Post.
 * @param int $user_id     The member who wants to change it.
 * @return array<string, array{id: string, name: string, explanation: string, icon: string, current: bool, allowed: bool, reason: string, note: string, lost: int[]}>
 *         Level => row; empty when there is nothing to choose: not the member's own post, a reply, another kind of activity, or a private group.
 */
function communitykit_activity_audience_change_rules( $activity_id, $user_id ) {
	$post = CommunityKit_Activity_Audience_Column::row( $activity_id );
	if ( ! $post || 'activity_update' !== $post->type || (int) $user_id <= 0 || (int) $post->user_id !== (int) $user_id ) {
		return array();
	}

	$now     = communitykit_activity_audience_chosen( $post );
	$place   = communitykit_activity_audience_place( $post );
	$offered = 'groups' === $post->component && $place['group_id'] <= 0 ? array() : communitykit_activity_audience_levels( $place )['levels'];
	if ( ! $offered ) {
		return array();
	}
	$words           = communitykit_activity_audience_words();
	$offered[ $now ] = $words[ $now ];

	$group   = $place['group_id'] > 0 ? groups_get_group( $place['group_id'] )->name : '';
	$replies = communitykit_activity_audience_replies( $post );
	$rows    = array();
	foreach ( array_keys( $words ) as $level ) {
		if ( ! isset( $offered[ $level ] ) ) {
			continue;
		}
		$row = array_merge(
			$offered[ $level ],
			array(
				'current' => $level === $now,
				'allowed' => true,
				'reason'  => '',
				'note'    => '',
				'lost'    => array(),
			)
		);

		$size  = communitykit_activity_audience_size( $level );
		$wrote = array();
		$under = '';
		foreach ( $replies as $reply ) {
			// Friends and group members are as many, but other people.
			$other = communitykit_activity_audience_size( $reply['written'] ) === $size && $reply['written'] !== $level;
			if ( $level !== $now && ( $other || communitykit_activity_audience_size( $reply['written'] ) < $size ) ) {
				$wrote[] = $reply['user_id'];
				$under   = '' === $under ? $reply['written'] : $under;
			}
		}
		if ( $wrote && $size >= communitykit_activity_audience_size( $now ) ) {
			$row['allowed'] = false;
			$row['reason']  = communitykit_activity_audience_refusal( array_values( array_unique( $wrote ) ), $under, $group );
		} elseif ( $size < communitykit_activity_audience_size( $now ) ) {
			foreach ( array_unique( wp_list_pluck( $replies, 'user_id' ) ) as $replier ) {
				if ( communitykit_user_can_see_activity( $post, $replier ) && ! communitykit_activity_audience_allows( $level, $post, $replier ) ) {
					$row['lost'][] = (int) $replier;
				}
			}
			if ( $row['lost'] ) {
				/* translators: %s: one or more names of members. */
				$row['note'] = sprintf( __( '%s replied and will no longer see this post.', 'communitykit-for-buddypress' ), communitykit_activity_audience_names( $row['lost'] ) );
			}
		}
		$rows[ $level ] = $row;
	}

	return $rows;
}

/**
 * "Bob replied when only your friends could see this."
 *
 * @since 1.6.0
 * @access private
 *
 * @param int[]  $user_ids Who replied.
 * @param string $level    The audience then.
 * @param string $group    The group's name, or ''.
 * @return string
 */
function communitykit_activity_audience_refusal( $user_ids, $level, $group ) {
	$names = communitykit_activity_audience_names( $user_ids );
	switch ( $level ) {
		case 'loggedin':
			/* translators: %s: one or more names of members. */
			return sprintf( __( '%s replied when only logged-in members could see this.', 'communitykit-for-buddypress' ), $names );
		case 'friends':
			/* translators: %s: one or more names of members. */
			return sprintf( __( '%s replied when only your friends could see this.', 'communitykit-for-buddypress' ), $names );
		case 'grouponly':
			if ( '' === $group ) {
				/* translators: %s: one or more names of members. */
				return sprintf( __( '%s replied when only members of the group could see this.', 'communitykit-for-buddypress' ), $names );
			}
			/* translators: 1: one or more names of members. 2: name of a group. */
			return sprintf( __( '%1$s replied when only members of %2$s could see this.', 'communitykit-for-buddypress' ), $names, $group );
		default:
			/* translators: %s: one or more names of members. */
			return sprintf( __( '%s replied when only you could see this.', 'communitykit-for-buddypress' ), $names );
	}
}
