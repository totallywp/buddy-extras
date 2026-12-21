<?php
/**
 * Relations: the store behind the public functions in relations-functions.php.
 *
 * Every query is prepared (table names through %i), every id is cast, every
 * value sanitised. Reads are cached in the group 'buddy_extras_relations';
 * a change deletes exactly the keys it affects (see the key list at
 * cache_key()), and the bulk cleanups bump one group-wide salt.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Relation types, rows and their cache.
 *
 * @since 1.5.0
 */
final class Buddy_Extras_Relations {

	/**
	 * Object cache group.
	 */
	const CACHE_GROUP = 'buddy_extras_relations';

	/**
	 * Longest type and object type (the columns are varchar(20)).
	 */
	const TYPE_LENGTH = 20;

	/**
	 * Longest value (the column is varchar(64)).
	 */
	const VALUE_LENGTH = 64;

	/**
	 * Registered types: kind => type => args.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private static $types = array(
		'member'  => array(),
		'content' => array(),
	);

	/*
	 * ---------------------------------------------------------------------
	 * Types
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Registers a relation type. See buddy_extras_register_relation_type().
	 *
	 * @param string               $kind 'member' or 'content'.
	 * @param string               $type Type, a key of at most 20 characters.
	 * @param array<string, mixed> $args Arguments.
	 * @return bool False for an unknown kind or an invalid name.
	 */
	public static function register_type( $kind, $type, $args = array() ) {
		$kind = (string) $kind;
		if ( ! isset( self::$types[ $kind ] ) || ! self::valid_key( $type ) ) {
			return false;
		}

		$args = wp_parse_args(
			(array) $args,
			array(
				'label'          => null,
				'multiple'       => false,
				'self'           => false,
				'object_types'   => array(),
				'sanitize_value' => null,
			)
		);

		$object_types = array();
		foreach ( (array) $args['object_types'] as $object_type ) {
			if ( self::valid_key( $object_type ) ) {
				$object_types[] = (string) $object_type;
			}
		}
		if ( 'content' === $kind && ! $object_types ) {
			return false;
		}

		self::$types[ $kind ][ (string) $type ] = array(
			'label'          => is_callable( $args['label'] ) ? $args['label'] : null,
			'multiple'       => 'content' === $kind && (bool) $args['multiple'],
			'self'           => 'member' === $kind && (bool) $args['self'],
			'object_types'   => $object_types,
			'sanitize_value' => is_callable( $args['sanitize_value'] ) ? $args['sanitize_value'] : null,
		);

		return true;
	}

	/**
	 * A registered type's arguments, or null.
	 *
	 * @param string $kind 'member' or 'content'.
	 * @param string $type Type.
	 * @return array<string, mixed>|null
	 */
	public static function get_type( $kind, $type ) {
		return self::$types[ (string) $kind ][ (string) $type ] ?? null;
	}

	/**
	 * The registered types of a kind.
	 *
	 * @param string $kind 'member' or 'content'.
	 * @return array<string, array<string, mixed>> Type => arguments.
	 */
	public static function get_types( $kind ) {
		return self::$types[ (string) $kind ] ?? array();
	}

	/**
	 * Removes a type (for tests; rows stay).
	 *
	 * @param string $kind 'member' or 'content'.
	 * @param string $type Type.
	 */
	public static function unregister_type( $kind, $type ) {
		unset( self::$types[ (string) $kind ][ (string) $type ] );
	}

	/**
	 * The label of a type, for the personal data export.
	 *
	 * @param string $kind 'member' or 'content'.
	 * @param string $type Type.
	 * @return string
	 */
	public static function type_label( $kind, $type ) {
		$args = self::get_type( $kind, $type );
		if ( $args && $args['label'] ) {
			return (string) call_user_func( $args['label'] );
		}

		return (string) $type;
	}

	/**
	 * Whether a string can be a type or object type: lowercase letters,
	 * digits, - and _, 1 to 20 characters.
	 *
	 * @param mixed $key Candidate.
	 * @return bool
	 */
	private static function valid_key( $key ) {
		return is_string( $key ) && 1 === preg_match( '/^[a-z0-9_-]{1,' . self::TYPE_LENGTH . '}$/', $key );
	}

	/**
	 * The value of a content relation, sanitised, or null when it is not
	 * acceptable (too long, or refused by the type's own sanitiser).
	 *
	 * @param array<string, mixed> $args  The type.
	 * @param mixed                $value Value.
	 * @return string|null
	 */
	private static function sanitize_value( $args, $value ) {
		if ( ! is_scalar( $value ) && null !== $value ) {
			return null;
		}
		$value = trim( sanitize_text_field( (string) $value ) );
		if ( $args['sanitize_value'] ) {
			$value = call_user_func( $args['sanitize_value'], $value );
			if ( ! is_string( $value ) ) {
				return null;
			}
		}
		if ( mb_strlen( $value ) > self::VALUE_LENGTH ) {
			return null;
		}

		return $value;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Cache
	 * ---------------------------------------------------------------------
	 */

	/**
	 * A cache key, prefixed with the group-wide salt (bumped by the bulk
	 * cleanups, which cannot know every key they affect).
	 *
	 * Keys:
	 * - me:{type}:{user}:{target}  member relation exists (0/1)
	 * - mc:{type}:{dir}:{user}     member relation count
	 * - ml:{type}:{dir}:{user}:{salt}:{args}  member id lists (salt ms:{type}:{dir}:{user})
	 * - cu:{object_type}:{id}:{user}  a member's rows on an object: type => values
	 * - cc:{object_type}:{id}      counts on an object: type => value => count
	 * - cl:{object_type}:{id}:{salt}:{args}  member lists of an object (salt cs:{object_type}:{id})
	 * - co:{user}:{salt}:{args}    object lists of a member (salt us:{user})
	 * - ct:{args}                  top objects (five minutes, not invalidated)
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function cache_key( $key ) {
		return self::salt( 'all' ) . ':' . $key;
	}

	/**
	 * Gets from the cache.
	 *
	 * @param string $key   Key (without the group salt).
	 * @param bool   $found Set to whether it was there.
	 * @return mixed
	 */
	private static function cache_get( $key, &$found = null ) {
		return wp_cache_get( self::cache_key( $key ), self::CACHE_GROUP, false, $found );
	}

	/**
	 * Stores in the cache.
	 *
	 * @param string $key    Key (without the group salt).
	 * @param mixed  $value  Value.
	 * @param int    $expire Seconds, 0 for no expiry.
	 */
	private static function cache_set( $key, $value, $expire = 0 ) {
		wp_cache_set( self::cache_key( $key ), $value, self::CACHE_GROUP, $expire );
	}

	/**
	 * Deletes from the cache.
	 *
	 * @param string $key Key (without the group salt).
	 */
	private static function cache_delete( $key ) {
		wp_cache_delete( self::cache_key( $key ), self::CACHE_GROUP );
	}

	/**
	 * A salt: changes when the lists it stands for change.
	 *
	 * @param string $name Salt name.
	 * @return string
	 */
	private static function salt( $name ) {
		$salt = wp_cache_get( 'salt:' . $name, self::CACHE_GROUP );
		if ( false === $salt ) {
			$salt = self::bump( $name );
		}

		return (string) $salt;
	}

	/**
	 * Changes a salt.
	 *
	 * @param string $name Salt name.
	 * @return string The new salt.
	 */
	private static function bump( $name ) {
		$salt = str_replace( '.', '', uniqid( '', true ) );
		wp_cache_set( 'salt:' . $name, $salt, self::CACHE_GROUP );

		return $salt;
	}

	/**
	 * Drops every cached read of the layer (after a bulk cleanup).
	 */
	public static function flush_cache() {
		self::bump( 'all' );
	}

	/**
	 * Drops what a change of a member relation affects.
	 *
	 * @param int    $user_id   Who.
	 * @param int    $target_id Whom.
	 * @param string $type      Type.
	 */
	private static function forget_member( $user_id, $target_id, $type ) {
		self::cache_delete( "me:{$type}:{$user_id}:{$target_id}" );
		self::cache_delete( "mc:{$type}:to:{$user_id}" );
		self::cache_delete( "mc:{$type}:from:{$target_id}" );
		self::bump( "ms:{$type}:to:{$user_id}" );
		self::bump( "ms:{$type}:from:{$target_id}" );
	}

	/**
	 * Drops what a change of a content relation affects.
	 *
	 * @param int    $user_id     Member.
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object id.
	 */
	private static function forget_content( $user_id, $object_type, $object_id ) {
		self::cache_delete( "cu:{$object_type}:{$object_id}:{$user_id}" );
		self::cache_delete( "cc:{$object_type}:{$object_id}" );
		self::bump( "cs:{$object_type}:{$object_id}" );
		self::bump( "us:{$user_id}" );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Member relations
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Checks a member relation change: type registered, tables there, both
	 * ids valid, not to oneself unless the type allows it, and the filter.
	 *
	 * @param int    $user_id   Who.
	 * @param int    $target_id Whom.
	 * @param string $type      Type.
	 * @param string $action    'add' or 'remove'.
	 * @param bool   $check     Apply the filter.
	 * @return bool
	 */
	private static function member_allowed( $user_id, $target_id, $type, $action, $check ) {
		$args = self::get_type( 'member', $type );
		if ( null === $args || ! Buddy_Extras_Relations_Schema::ready() || $user_id <= 0 || $target_id <= 0 ) {
			return false;
		}
		if ( $user_id === $target_id && ! $args['self'] ) {
			return false;
		}
		if ( ! $check ) {
			return true;
		}

		/**
		 * Filters whether a member relation may be added or removed. Return
		 * false to refuse (blocks, limits, moderation).
		 *
		 * @since 1.5.0
		 *
		 * @param bool   $allowed   True.
		 * @param int    $user_id   Who.
		 * @param int    $target_id Whom.
		 * @param string $type      Type (follow, block, mute, ...).
		 * @param string $action    'add' or 'remove'.
		 */
		return (bool) apply_filters( 'buddy_extras_member_relation_allowed', true, $user_id, $target_id, $type, $action );
	}

	/**
	 * Adds a member relation. See buddy_extras_member_relation_add().
	 *
	 * @param int    $user_id   Who.
	 * @param int    $target_id Whom.
	 * @param string $type      Type.
	 * @param bool   $check     Apply the filter.
	 * @return bool
	 */
	public static function member_add( $user_id, $target_id, $type, $check = true ) {
		global $wpdb;

		$user_id   = (int) $user_id;
		$target_id = (int) $target_id;
		$type      = (string) $type;
		if ( ! self::member_allowed( $user_id, $target_id, $type, 'add', $check ) ) {
			return false;
		}
		if ( self::member_exists( $user_id, $target_id, $type ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the cache is updated below.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (user_id, target_id, type, date_recorded) VALUES (%d, %d, %s, %s)',
				Buddy_Extras_Relations_Schema::member_table(),
				$user_id,
				$target_id,
				$type,
				current_time( 'mysql', true )
			)
		);
		self::forget_member( $user_id, $target_id, $type );
		if ( ! $inserted ) {
			// Another request added it first (the unique key), or the database failed.
			return self::member_exists( $user_id, $target_id, $type );
		}

		/**
		 * Fires after a member relation was added.
		 *
		 * @since 1.5.0
		 *
		 * @param int    $user_id   Who.
		 * @param int    $target_id Whom.
		 * @param string $type      Type.
		 */
		do_action( 'buddy_extras_member_relation_added', $user_id, $target_id, $type );

		return true;
	}

	/**
	 * Removes a member relation. See buddy_extras_member_relation_remove().
	 *
	 * @param int    $user_id   Who.
	 * @param int    $target_id Whom.
	 * @param string $type      Type.
	 * @param bool   $check     Apply the filter.
	 * @return bool
	 */
	public static function member_remove( $user_id, $target_id, $type, $check = true ) {
		global $wpdb;

		$user_id   = (int) $user_id;
		$target_id = (int) $target_id;
		$type      = (string) $type;
		if ( ! self::member_allowed( $user_id, $target_id, $type, 'remove', $check ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the cache is updated below.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE user_id = %d AND target_id = %d AND type = %s',
				Buddy_Extras_Relations_Schema::member_table(),
				$user_id,
				$target_id,
				$type
			)
		);
		self::forget_member( $user_id, $target_id, $type );
		if ( false === $deleted ) {
			return false;
		}

		if ( $deleted > 0 ) {
			/**
			 * Fires after a member relation was removed.
			 *
			 * @since 1.5.0
			 *
			 * @param int    $user_id   Who.
			 * @param int    $target_id Whom.
			 * @param string $type      Type.
			 */
			do_action( 'buddy_extras_member_relation_removed', $user_id, $target_id, $type );
		}

		return true;
	}

	/**
	 * Whether a member relation exists.
	 *
	 * @param int    $user_id   Who.
	 * @param int    $target_id Whom.
	 * @param string $type      Type.
	 * @return bool
	 */
	public static function member_exists( $user_id, $target_id, $type ) {
		global $wpdb;

		$user_id   = (int) $user_id;
		$target_id = (int) $target_id;
		$type      = (string) $type;
		if ( null === self::get_type( 'member', $type ) || ! Buddy_Extras_Relations_Schema::ready() || $user_id <= 0 || $target_id <= 0 ) {
			return false;
		}

		$key    = "me:{$type}:{$user_id}:{$target_id}";
		$cached = self::cache_get( $key, $found );
		if ( $found ) {
			return (bool) $cached;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached right below.
		$exists = (bool) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT 1 FROM %i WHERE user_id = %d AND target_id = %d AND type = %s',
				Buddy_Extras_Relations_Schema::member_table(),
				$user_id,
				$target_id,
				$type
			)
		);
		self::cache_set( $key, (int) $exists );

		return $exists;
	}

	/**
	 * Primes member_exists() in both directions between one member and a
	 * page of members, for every member type (or the given ones): one query.
	 *
	 * @param int      $user_id    The member.
	 * @param int[]    $member_ids The page of members.
	 * @param string[] $types      Types; empty for every registered member type.
	 */
	public static function member_prime( $user_id, $member_ids, $types = array() ) {
		global $wpdb;

		$user_id    = (int) $user_id;
		$member_ids = array_values( array_diff( wp_parse_id_list( $member_ids ), array( 0 ) ) );
		$types      = $types ? array_values( array_filter( array_map( 'strval', (array) $types ), array( __CLASS__, 'is_member_type' ) ) ) : array_keys( self::get_types( 'member' ) );
		if ( $user_id <= 0 || ! $member_ids || ! $types || ! Buddy_Extras_Relations_Schema::ready() ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached right below.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT user_id, target_id, type FROM %i WHERE type IN ( ' . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ' ) AND ( ( user_id = %d AND target_id IN ( ' . implode( ', ', array_fill( 0, count( $member_ids ), '%d' ) ) . ' ) ) OR ( target_id = %d AND user_id IN ( ' . implode( ', ', array_fill( 0, count( $member_ids ), '%d' ) ) . ' ) ) )',
				array_merge( array( Buddy_Extras_Relations_Schema::member_table() ), $types, array( $user_id ), $member_ids, array( $user_id ), $member_ids )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		$found = array();
		foreach ( (array) $rows as $row ) {
			$found[ $row->type . ':' . (int) $row->user_id . ':' . (int) $row->target_id ] = true;
		}
		foreach ( $types as $type ) {
			foreach ( $member_ids as $member_id ) {
				foreach ( array( array( $user_id, $member_id ), array( $member_id, $user_id ) ) as $pair ) {
					$id = "{$type}:{$pair[0]}:{$pair[1]}";
					self::cache_set( 'me:' . $id, isset( $found[ $id ] ) ? 1 : 0 );
				}
			}
		}
	}

	/**
	 * Whether a type is a registered member type.
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	private static function is_member_type( $type ) {
		return null !== self::get_type( 'member', $type );
	}

	/**
	 * Member ids on the other side of a relation, newest first. See
	 * buddy_extras_member_relation_ids().
	 *
	 * @param int                  $user_id   The member.
	 * @param string               $type      Type.
	 * @param string               $direction 'to' or 'from'.
	 * @param array<string, mixed> $args      per_page (0 = all), page.
	 * @return int[]
	 */
	public static function member_ids( $user_id, $type, $direction = 'to', $args = array() ) {
		global $wpdb;

		$user_id   = (int) $user_id;
		$type      = (string) $type;
		$direction = 'from' === $direction ? 'from' : 'to';
		$args      = wp_parse_args(
			(array) $args,
			array(
				'per_page' => 0,
				'page'     => 1,
			)
		);
		$per_page  = max( 0, (int) $args['per_page'] );
		$page      = max( 1, (int) $args['page'] );
		if ( null === self::get_type( 'member', $type ) || ! Buddy_Extras_Relations_Schema::ready() || $user_id <= 0 ) {
			return array();
		}

		$key    = "ml:{$type}:{$direction}:{$user_id}:" . self::salt( "ms:{$type}:{$direction}:{$user_id}" ) . ":{$per_page}:{$page}";
		$cached = self::cache_get( $key, $found );
		if ( $found ) {
			return (array) $cached;
		}

		$select = 'to' === $direction ? 'target_id' : 'user_id';
		$where  = 'to' === $direction ? 'user_id' : 'target_id';
		$limit  = $per_page > 0 ? $wpdb->prepare( ' LIMIT %d, %d', ( $page - 1 ) * $per_page, $per_page ) : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Cached right below; $limit is prepared above.
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i = %d AND type = %s ORDER BY date_recorded DESC, id DESC', $select, Buddy_Extras_Relations_Schema::member_table(), $where, $user_id, $type ) . $limit ) );
		self::cache_set( $key, $ids );

		return $ids;
	}

	/**
	 * How many members are on the other side of a relation.
	 *
	 * @param int    $user_id   The member.
	 * @param string $type      Type.
	 * @param string $direction 'to' or 'from'.
	 * @return int
	 */
	public static function member_count( $user_id, $type, $direction = 'to' ) {
		global $wpdb;

		$user_id   = (int) $user_id;
		$type      = (string) $type;
		$direction = 'from' === $direction ? 'from' : 'to';
		if ( null === self::get_type( 'member', $type ) || ! Buddy_Extras_Relations_Schema::ready() || $user_id <= 0 ) {
			return 0;
		}

		$key    = "mc:{$type}:{$direction}:{$user_id}";
		$cached = self::cache_get( $key, $found );
		if ( $found ) {
			return (int) $cached;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached right below.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i = %d AND type = %s', Buddy_Extras_Relations_Schema::member_table(), 'to' === $direction ? 'user_id' : 'target_id', $user_id, $type ) );
		self::cache_set( $key, $count );

		return $count;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Content relations
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Checks a content relation change and sanitises its value.
	 *
	 * @param int         $user_id     Member.
	 * @param string      $object_type Object type.
	 * @param int         $object_id   Object id.
	 * @param string      $type        Type.
	 * @param string|null $value       Value (null: any, for remove).
	 * @param string      $action      'set' or 'remove'.
	 * @param bool        $check       Apply the filter.
	 * @return array<string, mixed>|null The type's arguments with 'value' (sanitised), or null when refused.
	 */
	private static function content_allowed( $user_id, $object_type, $object_id, $type, $value, $action, $check ) {
		$args = self::get_type( 'content', $type );
		if ( null === $args || ! in_array( $object_type, $args['object_types'], true ) || ! Buddy_Extras_Relations_Schema::ready() || $user_id <= 0 || $object_id <= 0 ) {
			return null;
		}
		if ( null !== $value ) {
			$value = self::sanitize_value( $args, $value );
			if ( null === $value ) {
				return null;
			}
		}
		if ( $check ) {
			/**
			 * Filters whether a content relation may be set or removed. Return
			 * false to refuse (blocks, closed polls, limits).
			 *
			 * @since 1.5.0
			 *
			 * @param bool        $allowed     True.
			 * @param int         $user_id     Member.
			 * @param string      $object_type Object type (activity, activity_comment, ...).
			 * @param int         $object_id   Object id.
			 * @param string      $type        Type (like, reaction, bookmark, ...).
			 * @param string|null $value       Value, sanitised ('' when unused; null when removing every value).
			 * @param string      $action      'set' or 'remove'.
			 */
			if ( ! apply_filters( 'buddy_extras_content_relation_allowed', true, $user_id, $object_type, $object_id, $type, $value, $action ) ) {
				return null;
			}
		}

		$args['value'] = $value;

		return $args;
	}

	/**
	 * Sets a content relation. See buddy_extras_content_relation_set().
	 *
	 * @param int         $user_id     Member.
	 * @param string      $object_type Object type.
	 * @param int         $object_id   Object id.
	 * @param string      $type        Type.
	 * @param string|null $value       Value (null is '').
	 * @param bool        $check       Apply the filter.
	 * @param string      $date        Date (GMT) for a new row; empty for now.
	 * @return bool
	 */
	public static function content_set( $user_id, $object_type, $object_id, $type, $value = '', $check = true, $date = '' ) {
		global $wpdb;

		$user_id     = (int) $user_id;
		$object_type = (string) $object_type;
		$object_id   = (int) $object_id;
		$type        = (string) $type;
		$args        = self::content_allowed( $user_id, $object_type, $object_id, $type, null === $value ? '' : $value, 'set', $check );
		if ( null === $args ) {
			return false;
		}
		$value   = (string) $args['value'];
		$current = self::content_get( $user_id, $object_type, $object_id, $type );
		if ( in_array( $value, $current, true ) && ( $args['multiple'] || 1 === count( $current ) ) ) {
			return true;
		}

		$table = Buddy_Extras_Relations_Schema::content_table();
		$old   = null;
		if ( ! $args['multiple'] && $current ) {
			// Single-valued: change the value of the row there is.
			$old = (string) $current[0];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the cache is updated below.
			$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET value = %s WHERE user_id = %d AND object_type = %s AND object_id = %d AND type = %s', $table, $value, $user_id, $object_type, $object_id, $type ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the cache is updated below.
			$done = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (user_id, object_type, object_id, type, value, date_recorded) VALUES (%d, %s, %d, %s, %s, %s)', $table, $user_id, $object_type, $object_id, $type, $value, '' !== $date ? $date : current_time( 'mysql', true ) ) );
			if ( $done && ! $args['multiple'] ) {
				// Two requests may have inserted different values at once: keep the newest row.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the cache is updated below.
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d AND object_type = %s AND object_id = %d AND type = %s AND id <> %d', $table, $user_id, $object_type, $object_id, $type, (int) $wpdb->insert_id ) );
			}
		}
		self::forget_content( $user_id, $object_type, $object_id );
		if ( ! $done ) {
			return in_array( $value, self::content_get( $user_id, $object_type, $object_id, $type ), true );
		}

		/**
		 * Fires after a content relation was set (added, or a single-valued
		 * one given another value).
		 *
		 * @since 1.5.0
		 *
		 * @param int         $user_id     Member.
		 * @param string      $object_type Object type.
		 * @param int         $object_id   Object id.
		 * @param string      $type        Type.
		 * @param string      $value       Value.
		 * @param string|null $old_value   The value it had (single-valued types), or null.
		 */
		do_action( 'buddy_extras_content_relation_set', $user_id, $object_type, $object_id, $type, $value, $old );

		return true;
	}

	/**
	 * Removes a content relation. See buddy_extras_content_relation_remove().
	 *
	 * @param int         $user_id     Member.
	 * @param string      $object_type Object type.
	 * @param int         $object_id   Object id.
	 * @param string      $type        Type.
	 * @param string|null $value       One value of a multi-valued type; null for all.
	 * @param bool        $check       Apply the filter.
	 * @return bool
	 */
	public static function content_remove( $user_id, $object_type, $object_id, $type, $value = null, $check = true ) {
		global $wpdb;

		$user_id     = (int) $user_id;
		$object_type = (string) $object_type;
		$object_id   = (int) $object_id;
		$type        = (string) $type;
		$args        = self::content_allowed( $user_id, $object_type, $object_id, $type, $value, 'remove', $check );
		if ( null === $args ) {
			return false;
		}
		$current = self::content_get( $user_id, $object_type, $object_id, $type );
		$gone    = null === $args['value'] || ! $args['multiple'] ? $current : array_intersect( $current, array( $args['value'] ) );
		if ( ! $gone ) {
			return true;
		}

		$table = Buddy_Extras_Relations_Schema::content_table();
		if ( null === $args['value'] || ! $args['multiple'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the cache is updated below.
			$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d AND object_type = %s AND object_id = %d AND type = %s', $table, $user_id, $object_type, $object_id, $type ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the cache is updated below.
			$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d AND object_type = %s AND object_id = %d AND type = %s AND value = %s', $table, $user_id, $object_type, $object_id, $type, $args['value'] ) );
		}
		self::forget_content( $user_id, $object_type, $object_id );
		if ( false === $deleted ) {
			return false;
		}

		if ( $deleted > 0 ) {
			foreach ( $gone as $gone_value ) {
				/**
				 * Fires after a content relation was removed, once per value.
				 *
				 * @since 1.5.0
				 *
				 * @param int    $user_id     Member.
				 * @param string $object_type Object type.
				 * @param int    $object_id   Object id.
				 * @param string $type        Type.
				 * @param string $value       The value removed.
				 */
				do_action( 'buddy_extras_content_relation_removed', $user_id, $object_type, $object_id, $type, (string) $gone_value );
			}
		}

		return true;
	}

	/**
	 * A member's values of a type on an object ('' for a type without
	 * values); empty when there is none.
	 *
	 * @param int    $user_id     Member.
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object id.
	 * @param string $type        Type.
	 * @return string[]
	 */
	public static function content_get( $user_id, $object_type, $object_id, $type ) {
		$user_id   = (int) $user_id;
		$object_id = (int) $object_id;
		if ( null === self::get_type( 'content', (string) $type ) || $user_id <= 0 || $object_id <= 0 || ! Buddy_Extras_Relations_Schema::ready() ) {
			return array();
		}

		$key  = "cu:{$object_type}:{$object_id}:{$user_id}";
		$rows = self::cache_get( $key, $found );
		if ( ! $found ) {
			self::content_prime( (string) $object_type, array( $object_id ), $user_id, false );
			$rows = self::cache_get( $key );
		}

		return array_values( array_map( 'strval', ( (array) $rows )[ (string) $type ] ?? array() ) );
	}

	/**
	 * Counts per value of a type on an object.
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object id.
	 * @param string $type        Type.
	 * @return array<string, int> Value => count ('' for a type without values), largest first.
	 */
	public static function content_counts( $object_type, $object_id, $type ) {
		$object_id = (int) $object_id;
		if ( null === self::get_type( 'content', (string) $type ) || $object_id <= 0 || ! Buddy_Extras_Relations_Schema::ready() ) {
			return array();
		}

		$key    = "cc:{$object_type}:{$object_id}";
		$counts = self::cache_get( $key, $found );
		if ( ! $found ) {
			self::content_prime( (string) $object_type, array( $object_id ), 0, true );
			$counts = self::cache_get( $key );
		}

		return ( (array) $counts )[ (string) $type ] ?? array();
	}

	/**
	 * Primes content_counts() for a page of objects and, with a member,
	 * content_get() for that member: one query each, every type at once.
	 *
	 * @param string $object_type Object type.
	 * @param int[]  $object_ids  Object ids.
	 * @param int    $user_id     Member, or 0 for counts only.
	 * @param bool   $counts      Prime the counts too.
	 */
	public static function content_prime( $object_type, $object_ids, $user_id = 0, $counts = true ) {
		global $wpdb;

		$object_type = (string) $object_type;
		$object_ids  = array_values( array_diff( wp_parse_id_list( $object_ids ), array( 0 ) ) );
		$user_id     = (int) $user_id;
		if ( ! $object_ids || ! self::valid_key( $object_type ) || ! Buddy_Extras_Relations_Schema::ready() ) {
			return;
		}

		$table = Buddy_Extras_Relations_Schema::content_table();

		if ( $counts ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached right below.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT object_id, type, value, COUNT(*) AS total FROM %i WHERE object_type = %s AND object_id IN ( ' . implode( ', ', array_fill( 0, count( $object_ids ), '%d' ) ) . ' ) GROUP BY object_id, type, value', array_merge( array( $table, $object_type ), $object_ids ) ) );
			$all  = array_fill_keys( $object_ids, array() );
			foreach ( (array) $rows as $row ) {
				$all[ (int) $row->object_id ][ (string) $row->type ][ (string) $row->value ] = (int) $row->total;
			}
			foreach ( $all as $object_id => $types ) {
				foreach ( $types as $type => $values ) {
					arsort( $values );
					$types[ $type ] = $values;
				}
				self::cache_set( "cc:{$object_type}:{$object_id}", $types );
			}
		}

		if ( $user_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached right below.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT object_id, type, value FROM %i WHERE user_id = %d AND object_type = %s AND object_id IN ( ' . implode( ', ', array_fill( 0, count( $object_ids ), '%d' ) ) . ' ) ORDER BY id', array_merge( array( $table, $user_id, $object_type ), $object_ids ) ) );
			$mine = array_fill_keys( $object_ids, array() );
			foreach ( (array) $rows as $row ) {
				$mine[ (int) $row->object_id ][ (string) $row->type ][] = (string) $row->value;
			}
			foreach ( $mine as $object_id => $types ) {
				self::cache_set( "cu:{$object_type}:{$object_id}:{$user_id}", $types );
			}
		}
	}

	/**
	 * Members with a relation of a type on an object, newest first.
	 *
	 * @param string               $object_type Object type.
	 * @param int                  $object_id   Object id.
	 * @param string               $type        Type.
	 * @param array<string, mixed> $args        value (only that value), per_page (0 = all), page.
	 * @return int[]
	 */
	public static function content_users( $object_type, $object_id, $type, $args = array() ) {
		global $wpdb;

		$object_type = (string) $object_type;
		$object_id   = (int) $object_id;
		$type        = (string) $type;
		$args        = wp_parse_args(
			(array) $args,
			array(
				'value'    => null,
				'per_page' => 0,
				'page'     => 1,
			)
		);
		$per_page    = max( 0, (int) $args['per_page'] );
		$page        = max( 1, (int) $args['page'] );
		$value       = null === $args['value'] ? null : (string) $args['value'];
		if ( null === self::get_type( 'content', $type ) || ! self::valid_key( $object_type ) || $object_id <= 0 || ! Buddy_Extras_Relations_Schema::ready() ) {
			return array();
		}

		$key    = "cl:{$object_type}:{$object_id}:" . self::salt( "cs:{$object_type}:{$object_id}" ) . ':' . md5( wp_json_encode( array( $type, $value, $per_page, $page ) ) );
		$cached = self::cache_get( $key, $found );
		if ( $found ) {
			return (array) $cached;
		}

		$where = null === $value ? '' : $wpdb->prepare( ' AND value = %s', $value );
		$limit = $per_page > 0 ? $wpdb->prepare( ' LIMIT %d, %d', ( $page - 1 ) * $per_page, $per_page ) : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Cached right below; $where and $limit are prepared above.
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM %i WHERE object_type = %s AND object_id = %d AND type = %s', Buddy_Extras_Relations_Schema::content_table(), $object_type, $object_id, $type ) . $where . ' GROUP BY user_id ORDER BY MAX(date_recorded) DESC, MAX(id) DESC' . $limit ) );
		self::cache_set( $key, $ids );

		return $ids;
	}

	/**
	 * Objects a member has a relation of a type with, newest first.
	 *
	 * @param int                  $user_id     Member.
	 * @param string               $object_type Object type.
	 * @param string               $type        Type.
	 * @param array<string, mixed> $args        value, per_page (0 = all), page, order ('DESC' or 'ASC').
	 * @return int[]
	 */
	public static function content_objects( $user_id, $object_type, $type, $args = array() ) {
		global $wpdb;

		$user_id     = (int) $user_id;
		$object_type = (string) $object_type;
		$type        = (string) $type;
		$args        = wp_parse_args(
			(array) $args,
			array(
				'value'    => null,
				'per_page' => 0,
				'page'     => 1,
				'order'    => 'DESC',
			)
		);
		$per_page    = max( 0, (int) $args['per_page'] );
		$page        = max( 1, (int) $args['page'] );
		$order       = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$value       = null === $args['value'] ? null : (string) $args['value'];
		if ( null === self::get_type( 'content', $type ) || ! self::valid_key( $object_type ) || $user_id <= 0 || ! Buddy_Extras_Relations_Schema::ready() ) {
			return array();
		}

		$key    = "co:{$user_id}:" . self::salt( "us:{$user_id}" ) . ':' . md5( wp_json_encode( array( $object_type, $type, $value, $per_page, $page, $order ) ) );
		$cached = self::cache_get( $key, $found );
		if ( $found ) {
			return (array) $cached;
		}

		$where = null === $value ? '' : $wpdb->prepare( ' AND value = %s', $value );
		$limit = $per_page > 0 ? $wpdb->prepare( ' LIMIT %d, %d', ( $page - 1 ) * $per_page, $per_page ) : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Cached right below; $where and $limit are prepared above, $order is one of two literals.
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT object_id FROM %i WHERE user_id = %d AND type = %s AND object_type = %s', Buddy_Extras_Relations_Schema::content_table(), $user_id, $type, $object_type ) . $where . " GROUP BY object_id ORDER BY MAX(date_recorded) {$order}, MAX(id) {$order}" . $limit ) );
		self::cache_set( $key, $ids );

		return $ids;
	}

	/**
	 * The objects with the most relations of a type since a date (Trending).
	 * Cached for five minutes, not invalidated by changes.
	 *
	 * @param string               $object_type Object type.
	 * @param string               $type        Type.
	 * @param array<string, mixed> $args        since (GMT date, default a day ago), limit (default 10).
	 * @return array<int, int> Object id => count, largest first.
	 */
	public static function content_top_objects( $object_type, $type, $args = array() ) {
		global $wpdb;

		$object_type = (string) $object_type;
		$type        = (string) $type;
		$args        = wp_parse_args(
			(array) $args,
			array(
				'since' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				'limit' => 10,
			)
		);
		$since       = (string) $args['since'];
		$limit       = max( 1, min( 100, (int) $args['limit'] ) );
		if ( null === self::get_type( 'content', $type ) || ! self::valid_key( $object_type ) || ! Buddy_Extras_Relations_Schema::ready() ) {
			return array();
		}

		$key    = 'ct:' . md5( wp_json_encode( array( $object_type, $type, $since, $limit ) ) );
		$cached = self::cache_get( $key, $found );
		if ( $found ) {
			return (array) $cached;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached right below.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT object_id, COUNT(*) AS total FROM %i WHERE type = %s AND date_recorded >= %s AND object_type = %s GROUP BY object_id ORDER BY total DESC, object_id DESC LIMIT %d', Buddy_Extras_Relations_Schema::content_table(), $type, $since, $object_type, $limit ) );
		$top  = array();
		foreach ( (array) $rows as $row ) {
			$top[ (int) $row->object_id ] = (int) $row->total;
		}
		self::cache_set( $key, $top, 5 * MINUTE_IN_SECONDS );

		return $top;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Bulk removal (cleanup, erasure)
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Deletes every row of a member, in both tables and both directions.
	 * No per-row actions; fires buddy_extras_relations_deleted.
	 *
	 * @param int $user_id Member.
	 * @return int Rows deleted.
	 */
	public static function delete_member_rows( $user_id ) {
		global $wpdb;

		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! Buddy_Extras_Relations_Schema::ready() ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the whole cache group is dropped below.
		$deleted = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d OR target_id = %d', Buddy_Extras_Relations_Schema::member_table(), $user_id, $user_id ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the whole cache group is dropped below.
		$deleted += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d', Buddy_Extras_Relations_Schema::content_table(), $user_id ) );
		self::flush_cache();

		/** This action is documented in includes/core/relations/class-buddy-extras-relations.php */
		do_action( 'buddy_extras_relations_deleted', 'user_id', array( $user_id ), $deleted );

		return $deleted;
	}

	/**
	 * Deletes every content row on some objects.
	 *
	 * @param string[] $object_types Object types.
	 * @param int[]    $object_ids   Object ids.
	 * @return int Rows deleted.
	 */
	public static function delete_object_rows( $object_types, $object_ids ) {
		global $wpdb;

		$object_ids   = array_values( array_diff( wp_parse_id_list( $object_ids ), array( 0 ) ) );
		$object_types = array_values( array_filter( (array) $object_types, array( __CLASS__, 'valid_key' ) ) );
		if ( ! $object_ids || ! $object_types || ! Buddy_Extras_Relations_Schema::ready() ) {
			return 0;
		}

		$deleted = 0;
		foreach ( array_chunk( $object_ids, 500 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the whole cache group is dropped below.
			$deleted += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE object_type IN ( ' . implode( ', ', array_fill( 0, count( $object_types ), '%s' ) ) . ' ) AND object_id IN ( ' . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ' )', array_merge( array( Buddy_Extras_Relations_Schema::content_table() ), $object_types, $chunk ) ) );
		}
		if ( $deleted > 0 ) {
			self::flush_cache();
		}

		/**
		 * Fires after rows were deleted in bulk (a deleted member, deleted
		 * activity items, erased personal data), without the per-row actions.
		 *
		 * @since 1.5.0
		 *
		 * @param string $what    'user_id' or 'object_id'.
		 * @param int[]  $ids     Member or object ids.
		 * @param int    $deleted Rows deleted.
		 */
		do_action( 'buddy_extras_relations_deleted', 'object_id', $object_ids, $deleted );

		return $deleted;
	}
}
