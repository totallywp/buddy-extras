<?php
/**
 * Relations: the public API (docs/foundation.md, "2. Relations"; notes in
 * docs/foundation/relations.md).
 *
 * Member relations: one member to another (follow, block, mute). Content
 * relations: a member to an object (like, reaction, bookmark, pin, vote),
 * with a value where the type uses one. A type must be registered before use;
 * unknown types, unknown object types and changes before the tables exist are
 * refused (false, or an empty result). None of these functions checks
 * capabilities or nonces: callers do.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers a relation type.
 *
 * @since 1.5.0
 *
 * @param string               $kind 'member' or 'content'.
 * @param string               $type Type: lowercase letters, digits, - and _, at most 20 characters.
 * @param array<string, mixed> $args {
 *     Optional.
 *
 *     @type callable|null $label          Returns the translated name (personal data export).
 *     @type bool          $multiple       Content: several values per member and object (default false).
 *     @type bool          $self           Member: a member may have it to themselves (default false).
 *     @type string[]      $object_types   Content (required): the object types it applies to.
 *     @type callable|null $sanitize_value Content: gets the sanitised value, returns it (string) or anything else to refuse it.
 * }
 * @return bool False for an unknown kind, an invalid name, or a content type without object types.
 */
function buddy_extras_register_relation_type( $kind, $type, $args = array() ) {
	return Buddy_Extras_Relations::register_type( $kind, $type, $args );
}

/**
 * A registered relation type's arguments, or null.
 *
 * @since 1.5.0
 *
 * @param string $kind 'member' or 'content'.
 * @param string $type Type.
 * @return array<string, mixed>|null
 */
function buddy_extras_get_relation_type( $kind, $type ) {
	return Buddy_Extras_Relations::get_type( $kind, $type );
}

/**
 * Whether the relation tables exist (cheap: reads options only).
 *
 * @since 1.5.0
 *
 * @return bool
 */
function buddy_extras_relations_ready() {
	return Buddy_Extras_Relations_Schema::ready();
}

/*
 * ---------------------------------------------------------------------------
 * Member relations
 * ---------------------------------------------------------------------------
 */

/**
 * Adds a member relation ($user_id follows, blocks or mutes $target_id).
 * Fires buddy_extras_member_relation_added when a row was added; the filter
 * buddy_extras_member_relation_allowed may refuse.
 *
 * @since 1.5.0
 *
 * @param int    $user_id   Who.
 * @param int    $target_id Whom.
 * @param string $type      Registered member type.
 * @return bool Whether the relation exists now.
 */
function buddy_extras_member_relation_add( $user_id, $target_id, $type ) {
	return Buddy_Extras_Relations::member_add( $user_id, $target_id, $type );
}

/**
 * Removes a member relation. Fires buddy_extras_member_relation_removed when
 * a row was removed.
 *
 * @since 1.5.0
 *
 * @param int    $user_id   Who.
 * @param int    $target_id Whom.
 * @param string $type      Registered member type.
 * @return bool Whether the relation is gone now (false when refused).
 */
function buddy_extras_member_relation_remove( $user_id, $target_id, $type ) {
	return Buddy_Extras_Relations::member_remove( $user_id, $target_id, $type );
}

/**
 * Whether $user_id has the relation to $target_id.
 *
 * @since 1.5.0
 *
 * @param int    $user_id   Who.
 * @param int    $target_id Whom.
 * @param string $type      Registered member type.
 * @return bool
 */
function buddy_extras_member_relation_exists( $user_id, $target_id, $type ) {
	return Buddy_Extras_Relations::member_exists( $user_id, $target_id, $type );
}

/**
 * Member ids on the other side of a relation, newest first.
 *
 * @since 1.5.0
 *
 * @param int                  $user_id   The member.
 * @param string               $type      Registered member type.
 * @param string               $direction 'to': the members $user_id has it to (whom X follows);
 *                                        'from': the members who have it to $user_id (X's followers).
 * @param array<string, mixed> $args      per_page (0 = all, the default), page (from 1).
 * @return int[]
 */
function buddy_extras_member_relation_ids( $user_id, $type, $direction = 'to', $args = array() ) {
	return Buddy_Extras_Relations::member_ids( $user_id, $type, $direction, $args );
}

/**
 * How many members are on the other side of a relation.
 *
 * @since 1.5.0
 *
 * @param int    $user_id   The member.
 * @param string $type      Registered member type.
 * @param string $direction 'to' or 'from', as in buddy_extras_member_relation_ids().
 * @return int
 */
function buddy_extras_member_relation_count( $user_id, $type, $direction = 'to' ) {
	return Buddy_Extras_Relations::member_count( $user_id, $type, $direction );
}

/**
 * Loads, in one query, the relations between a member and a page of members
 * in both directions, so buddy_extras_member_relation_exists() (and mutual
 * checks) in the loop ask no more queries.
 *
 * @since 1.5.0
 *
 * @param int      $user_id    The member (usually the viewer).
 * @param int[]    $member_ids The page of members.
 * @param string[] $types      Types; empty for every registered member type.
 */
function buddy_extras_member_relations_prime( $user_id, $member_ids, $types = array() ) {
	Buddy_Extras_Relations::member_prime( $user_id, $member_ids, $types );
}

/*
 * ---------------------------------------------------------------------------
 * Content relations
 * ---------------------------------------------------------------------------
 */

/**
 * Sets a content relation: adds it, or for a single-valued type gives the
 * member's relation the new value; for a multi-valued type adds the value.
 * Fires buddy_extras_content_relation_set on a change; the filter
 * buddy_extras_content_relation_allowed may refuse.
 *
 * @since 1.5.0
 *
 * @param int    $user_id     Member.
 * @param string $object_type Object type the type is registered for.
 * @param int    $object_id   Object id.
 * @param string $type        Registered content type.
 * @param string $value       Value ('' when the type uses none; at most 64 characters, sanitised as text).
 * @return bool Whether the relation exists with that value now.
 */
function buddy_extras_content_relation_set( $user_id, $object_type, $object_id, $type, $value = '' ) {
	return Buddy_Extras_Relations::content_set( $user_id, $object_type, $object_id, $type, $value );
}

/**
 * Removes a content relation (every value, or one value of a multi-valued
 * type). Fires buddy_extras_content_relation_removed per removed value.
 *
 * @since 1.5.0
 *
 * @param int         $user_id     Member.
 * @param string      $object_type Object type.
 * @param int         $object_id   Object id.
 * @param string      $type        Registered content type.
 * @param string|null $value       The value to remove (multi-valued types), or null for all.
 * @return bool Whether it is gone now (false when refused).
 */
function buddy_extras_content_relation_remove( $user_id, $object_type, $object_id, $type, $value = null ) {
	return Buddy_Extras_Relations::content_remove( $user_id, $object_type, $object_id, $type, $value );
}

/**
 * A member's relation of a type on an object.
 *
 * @since 1.5.0
 *
 * @param int    $user_id     Member.
 * @param string $object_type Object type.
 * @param int    $object_id   Object id.
 * @param string $type        Registered content type.
 * @return string|string[]|null Single-valued types: the value ('' for a type without values) or null for none.
 *                              Multi-valued types: the values (empty for none).
 */
function buddy_extras_content_relation_get( $user_id, $object_type, $object_id, $type ) {
	$values = Buddy_Extras_Relations::content_get( $user_id, $object_type, $object_id, $type );
	$args   = Buddy_Extras_Relations::get_type( 'content', $type );
	if ( $args && $args['multiple'] ) {
		return $values;
	}

	return $values ? $values[0] : null;
}

/**
 * Counts per value of a type on an object.
 *
 * @since 1.5.0
 *
 * @param string $object_type Object type.
 * @param int    $object_id   Object id.
 * @param string $type        Registered content type.
 * @return array<string, int> Value => count, largest first ('' => count for a type without values). Sum it for the total.
 */
function buddy_extras_content_relation_counts( $object_type, $object_id, $type ) {
	return Buddy_Extras_Relations::content_counts( $object_type, $object_id, $type );
}

/**
 * Members with a relation of a type on an object, newest first.
 *
 * @since 1.5.0
 *
 * @param string               $object_type Object type.
 * @param int                  $object_id   Object id.
 * @param string               $type        Registered content type.
 * @param array<string, mixed> $args        value (only that value), per_page (0 = all), page.
 * @return int[]
 */
function buddy_extras_content_relation_users( $object_type, $object_id, $type, $args = array() ) {
	return Buddy_Extras_Relations::content_users( $object_type, $object_id, $type, $args );
}

/**
 * Objects a member has a relation of a type with (a member's bookmarks),
 * newest first.
 *
 * @since 1.5.0
 *
 * @param int                  $user_id     Member.
 * @param string               $object_type Object type.
 * @param string               $type        Registered content type.
 * @param array<string, mixed> $args        value, per_page (0 = all), page, order ('DESC' or 'ASC').
 * @return int[]
 */
function buddy_extras_content_relation_objects( $user_id, $object_type, $type, $args = array() ) {
	return Buddy_Extras_Relations::content_objects( $user_id, $object_type, $type, $args );
}

/**
 * The objects with the most relations of a type since a date (Trending).
 * Cached for five minutes.
 *
 * @since 1.5.0
 *
 * @param string               $object_type Object type.
 * @param string               $type        Registered content type.
 * @param array<string, mixed> $args        since (GMT 'Y-m-d H:i:s', default a day ago), limit (1-100, default 10).
 * @return array<int, int> Object id => count, largest first.
 */
function buddy_extras_content_relation_top_objects( $object_type, $type, $args = array() ) {
	return Buddy_Extras_Relations::content_top_objects( $object_type, $type, $args );
}

/**
 * Loads, in one query each, the counts of every content type for a page of
 * objects and (with a member) that member's own relations on them, so
 * buddy_extras_content_relation_counts() and _get() in the loop ask no more
 * queries. For an activity page call it once for 'activity' with the
 * entries' ids and once for 'activity_comment' with their comments' ids.
 *
 * @since 1.5.0
 *
 * @param string $object_type Object type.
 * @param int[]  $object_ids  Object ids.
 * @param int    $user_id     Member (usually the viewer), or 0 for counts only.
 */
function buddy_extras_content_relations_prime( $object_type, $object_ids, $user_id = 0 ) {
	Buddy_Extras_Relations::content_prime( $object_type, $object_ids, $user_id, true );
}
