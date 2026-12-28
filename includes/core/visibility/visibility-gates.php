<?php
/**
 * Visibility layer: the member gates (docs/foundation/visibility.md).
 *
 * The single place blocks, mutes (and later suspensions) plug into. They
 * read member relations of type block and mute through the Relations layer
 * when it is there (communitykit_member_relation_ids()), and otherwise answer
 * "nothing is blocked". Nothing calls them yet: the Block/Mute feature hooks
 * them into the screens and queries listed in the notes.
 *
 * Rules:
 * - A block works both ways: neither member sees or reaches the other.
 * - A mute is one-way and only hides: the member who muted no longer sees
 *   the muted member's content; the muted member notices nothing and may
 *   still interact.
 * - Moderators (bp_moderate) are never hidden and always see: a block or
 *   mute against a moderator, or by a moderator, is kept but not enforced,
 *   so moderators can always read and reach members, and members always
 *   see moderators' notices. The Block/Mute feature should not offer to
 *   block or mute a moderator.
 * - Logged-out visitors have no relations: nothing is hidden from them.
 *
 * Every answer is kept for the request; a relation added or removed
 * through the Relations layer clears it.
 *
 * The two relation types the gates read, block and mute, are registered
 * here, so a row and its meaning have one owner. No screen adds such a row
 * yet: that is the Block/Mute feature.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'communitykit_register_relation_type' ) ) {
	communitykit_register_relation_type( 'member', 'block', array( 'label' => 'communitykit_visibility_block_label' ) );
	communitykit_register_relation_type( 'member', 'mute', array( 'label' => 'communitykit_visibility_mute_label' ) );
}

add_action( 'communitykit_member_relation_added', 'communitykit_visibility_flush_members' );
add_action( 'communitykit_member_relation_removed', 'communitykit_visibility_flush_members' );
add_action( 'deleted_user', 'communitykit_visibility_flush_members' );

/**
 * The label of the block relation type (personal data export).
 *
 * @since 1.5.0
 *
 * @return string
 */
function communitykit_visibility_block_label() {
	return __( 'Blocked members', 'communitykit-for-buddypress' );
}

/**
 * The label of the mute relation type (personal data export).
 *
 * @since 1.5.0
 *
 * @return string
 */
function communitykit_visibility_mute_label() {
	return __( 'Muted members', 'communitykit-for-buddypress' );
}

/**
 * The request cache of the gates.
 *
 * @since 1.5.0
 * @access private
 *
 * @return array<string, mixed>
 */
function &communitykit_visibility_members_cache() {
	static $cache = array();

	return $cache;
}

/**
 * Forgets every member relation kept for the request.
 *
 * @since 1.5.0
 */
function communitykit_visibility_flush_members() {
	$cache = &communitykit_visibility_members_cache();
	$cache = array();
}

/**
 * Ids of the members related to a member through a relation type, through
 * the Relations layer (empty while it does not exist).
 *
 * @since 1.5.0
 * @access private
 *
 * @param int    $user_id  User id.
 * @param string $type     block or mute.
 * @param bool   $outgoing True for the members $user_id relates to (whom they block), false for those who relate to $user_id (who blocks them).
 * @return int[]
 */
function communitykit_visibility_relation_ids( $user_id, $type, $outgoing ) {
	if ( ! function_exists( 'communitykit_member_relation_ids' ) ) {
		return array();
	}

	// Contract (docs/foundation.md, 2. Relations): direction "to" lists the
	// targets of $user_id's rows, "from" the members whose rows target $user_id.
	$ids = communitykit_member_relation_ids( $user_id, $type, $outgoing ? 'to' : 'from', array( 'per_page' => 0 ) );

	return array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
}

/**
 * A member's block and mute relations, kept for the request.
 *
 * @since 1.5.0
 *
 * @param int $user_id User id.
 * @return array{blocks: int[], blocked_by: int[], mutes: int[]} Whom they block, who blocks them, whom they mute.
 */
function communitykit_visibility_member_relations( $user_id ) {
	$user_id = (int) $user_id;
	$cache   = &communitykit_visibility_members_cache();

	if ( isset( $cache['relations'][ $user_id ] ) ) {
		return $cache['relations'][ $user_id ];
	}

	$relations = array(
		'blocks'     => array(),
		'blocked_by' => array(),
		'mutes'      => array(),
	);

	if ( $user_id > 0 ) {
		$relations = array(
			'blocks'     => communitykit_visibility_relation_ids( $user_id, 'block', true ),
			'blocked_by' => communitykit_visibility_relation_ids( $user_id, 'block', false ),
			'mutes'      => communitykit_visibility_relation_ids( $user_id, 'mute', true ),
		);

		/**
		 * Filters a member's block and mute relations, the data every gate
		 * reads. A suspension or another source of blocks plugs in here so
		 * all gates agree.
		 *
		 * @since 1.5.0
		 *
		 * @param array<string, int[]> $relations blocks (whom they block), blocked_by (who blocks them), mutes (whom they mute).
		 * @param int                  $user_id   User id.
		 */
		$relations = (array) apply_filters( 'communitykit_visibility_member_relations', $relations, $user_id );

		foreach ( array( 'blocks', 'blocked_by', 'mutes' ) as $key ) {
			$relations[ $key ] = isset( $relations[ $key ] ) ? array_values( array_unique( array_filter( array_map( 'intval', (array) $relations[ $key ] ) ) ) ) : array();
		}
	}

	$cache['relations'][ $user_id ] = $relations;

	return $relations;
}

/**
 * Loads what the gates need for a viewer and a page of authors at once (the
 * viewer's relations, the authors' capabilities for the moderator check), so
 * a loop asks nothing per entry.
 *
 * @since 1.5.0
 *
 * @param int|null $viewer_id  User id, null for the current user.
 * @param int[]    $author_ids Authors of the page.
 */
function communitykit_visibility_prime_members( $viewer_id, $author_ids = array() ) {
	$viewer_id = communitykit_visibility_resolve_viewer( $viewer_id );
	if ( $viewer_id > 0 ) {
		communitykit_visibility_member_relations( $viewer_id );
	}

	$author_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $author_ids ) ) ) );
	if ( $author_ids ) {
		cache_users( $author_ids );
	}
}

/**
 * Whether one of two members has blocked the other (either direction). The
 * plain fact: moderators are not special here (see the gates below).
 *
 * @since 1.5.0
 *
 * @param int $a User id.
 * @param int $b Other user id.
 * @return bool
 */
function communitykit_members_blocked( $a, $b ) {
	$a       = (int) $a;
	$b       = (int) $b;
	$blocked = false;

	if ( $a > 0 && $b > 0 && $a !== $b ) {
		$relations = communitykit_visibility_member_relations( $a );
		$blocked   = in_array( $b, $relations['blocks'], true ) || in_array( $b, $relations['blocked_by'], true );
	}

	/**
	 * Filters whether one of two members has blocked the other.
	 *
	 * @since 1.5.0
	 *
	 * @param bool $blocked Whether either blocked the other.
	 * @param int  $a       User id.
	 * @param int  $b       Other user id.
	 */
	return (bool) apply_filters( 'communitykit_members_blocked', $blocked, $a, $b );
}

/**
 * Whether a viewer does not get to see an author's content: the viewer
 * muted or blocked the author, or the author blocked the viewer. Never for
 * a logged-out viewer, the author themself, or when either is a moderator.
 *
 * @since 1.5.0
 *
 * @param int|null $viewer_id User id, 0 for a logged-out visitor, null for the current user.
 * @param int      $author_id Author.
 * @return bool
 */
function communitykit_member_hides( $viewer_id, $author_id ) {
	$viewer_id = communitykit_visibility_resolve_viewer( $viewer_id );
	$author_id = (int) $author_id;
	$hides     = false;

	if ( $viewer_id > 0 && $author_id > 0 && $viewer_id !== $author_id
		&& ! communitykit_visibility_is_moderator( $viewer_id ) && ! communitykit_visibility_is_moderator( $author_id ) ) {
		$relations = communitykit_visibility_member_relations( $viewer_id );
		$hides     = in_array( $author_id, $relations['mutes'], true )
			|| in_array( $author_id, $relations['blocks'], true )
			|| in_array( $author_id, $relations['blocked_by'], true );
	}

	/**
	 * Filters whether a viewer does not get to see an author's content.
	 *
	 * @since 1.5.0
	 *
	 * @param bool $hides     Whether the author is hidden from the viewer.
	 * @param int  $viewer_id User id (0 = logged out).
	 * @param int  $author_id Author.
	 */
	return (bool) apply_filters( 'communitykit_member_hides', $hides, $viewer_id, $author_id );
}

/**
 * Whether a member may act towards another (mention, post on their Wall,
 * tag, react, follow, message, ...): not if either blocked the other. A
 * mute does not stop anything. Always when either is a moderator or it is
 * the same member. This is only the gate: the caller still checks its own
 * permission (logged in, friends, group member, ...).
 *
 * @since 1.5.0
 *
 * @param int    $actor_id  Who acts.
 * @param int    $target_id Towards whom.
 * @param string $context   What: mention, wall_post, tag, react, comment, follow, friend_request, message, group_invite, ...
 * @return bool
 */
function communitykit_can_interact( $actor_id, $target_id, $context = '' ) {
	$actor_id  = (int) $actor_id;
	$target_id = (int) $target_id;
	$can       = true;

	if ( $actor_id > 0 && $target_id > 0 && $actor_id !== $target_id
		&& ! communitykit_visibility_is_moderator( $actor_id ) && ! communitykit_visibility_is_moderator( $target_id ) ) {
		$can = ! communitykit_members_blocked( $actor_id, $target_id );
	}

	/**
	 * Filters whether a member may act towards another.
	 *
	 * @since 1.5.0
	 *
	 * @param bool   $can       Whether they may.
	 * @param int    $actor_id  Who acts.
	 * @param int    $target_id Towards whom.
	 * @param string $context   What.
	 */
	return (bool) apply_filters( 'communitykit_can_interact', $can, $actor_id, $target_id, (string) $context );
}

/**
 * The members whose content a viewer does not get to see (see
 * communitykit_member_hides()), sorted, moderators left out. People lists
 * (directories, suggestions) that should hide blocks but not mutes pass
 * `mutes => false`.
 *
 * @since 1.5.0
 *
 * @param int|null             $viewer_id User id, 0 for a logged-out visitor, null for the current user.
 * @param array<string, mixed> $args {
 *     Optional.
 *
 *     @type bool $mutes Whether muted members count. Default true.
 * }
 * @return int[]
 */
function communitykit_hidden_member_ids( $viewer_id = null, $args = array() ) {
	$viewer_id = communitykit_visibility_resolve_viewer( $viewer_id );
	$mutes     = ! isset( $args['mutes'] ) || (bool) $args['mutes'];
	$cache     = &communitykit_visibility_members_cache();
	$key       = $viewer_id . ( $mutes ? ':all' : ':blocks' );

	if ( ! isset( $cache['hidden'][ $key ] ) ) {
		$ids = array();

		if ( $viewer_id > 0 && ! communitykit_visibility_is_moderator( $viewer_id ) ) {
			$relations = communitykit_visibility_member_relations( $viewer_id );
			$ids       = array_merge( $relations['blocks'], $relations['blocked_by'], $mutes ? $relations['mutes'] : array() );
			$ids       = array_values( array_unique( array_diff( $ids, array( $viewer_id ) ) ) );
			if ( $ids ) {
				cache_users( $ids );
				$ids = array_values( array_filter( $ids, 'get_userdata' ) );
				$ids = array_values( array_filter( $ids, static fn( $id ) => ! communitykit_visibility_is_moderator( $id ) ) );
			}
			sort( $ids );
		}

		$cache['hidden'][ $key ] = $ids;
	}

	/**
	 * Filters the members whose content a viewer does not get to see.
	 *
	 * @since 1.5.0
	 *
	 * @param int[]                $ids       User ids.
	 * @param int                  $viewer_id User id (0 = logged out).
	 * @param array<string, mixed> $args      Arguments.
	 */
	$ids = (array) apply_filters( 'communitykit_hidden_member_ids', $cache['hidden'][ $key ], $viewer_id, $args );

	return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
}

/**
 * A WHERE fragment that leaves out rows whose member column holds a member
 * hidden from the viewer (see communitykit_hidden_member_ids()), wrapped in
 * parentheses; "( 1 = 1 )" when nobody is hidden. The column must not be
 * NULL (wrap the fragment yourself for a nullable column). A column that is
 * not a plain (alias.)column name gives "( 1 = 0 )".
 *
 * @since 1.5.0
 *
 * @param string               $column    Member id column, e.g. a.user_id.
 * @param int|null             $viewer_id User id, 0 for a logged-out visitor, null for the current user.
 * @param array<string, mixed> $args      Optional. As communitykit_hidden_member_ids().
 * @return string
 */
function communitykit_hidden_members_sql( $column, $viewer_id = null, $args = array() ) {
	$viewer_id = communitykit_visibility_resolve_viewer( $viewer_id );

	if ( ! communitykit_visibility_valid_column( $column ) ) {
		$sql = '( 1 = 0 )';
	} else {
		$ids = communitykit_hidden_member_ids( $viewer_id, $args );
		$sql = $ids ? '( ' . $column . ' NOT IN ( ' . implode( ', ', $ids ) . ' ) )' : '( 1 = 1 )';
	}

	/**
	 * Filters the WHERE fragment that leaves out hidden members.
	 *
	 * @since 1.5.0
	 *
	 * @param string               $sql       WHERE fragment.
	 * @param string               $column    Member id column.
	 * @param int                  $viewer_id User id (0 = logged out).
	 * @param array<string, mixed> $args      Arguments.
	 */
	return (string) apply_filters( 'communitykit_hidden_members_sql', $sql, $column, $viewer_id, $args );
}
