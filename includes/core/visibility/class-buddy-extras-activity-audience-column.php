<?php
/**
 * The audience of an activity in the column `privacy` of BuddyPress's
 * activity table (docs/features/audience.md, "Storage").
 *
 * @package Buddy_Extras
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the level where BuddyPress plans to keep it itself (ticket #9327):
 * the same column, with the same definition. BuddyPress loads whole rows
 * (SELECT *) into its cache group `bp_activity`, so the level of every post
 * of a loop is there without a query of its own.
 *
 * This class only reads and writes the level. What has to happen around a
 * change (hide_sitewide, replies, caches, notices) is in
 * buddy_extras_change_activity_audience().
 *
 * @since 1.6.0
 */
class Buddy_Extras_Activity_Audience_Column implements Buddy_Extras_Activity_Audience_Storage {

	/**
	 * The column, as #9327 names and defines it.
	 */
	const COLUMN     = 'privacy';
	const DEFINITION = "varchar(75) NOT NULL DEFAULT 'public'";

	/**
	 * The longest level name (`grouponly`): a shorter column can't hold them.
	 */
	const MIN_LENGTH = 9;

	/**
	 * The value of a post or reply that waits for a moderator (Posting Rules,
	 * docs/foundation/safety.md, "What waits for approval"). Not a level: it is never
	 * offered, never accepted from a request, and level() reads it as onlyme,
	 * as it does any value that is not a level.
	 *
	 * @since 1.7.0
	 */
	const WAITING = 'waiting';

	/**
	 * BuddyPress's activity table. Also right while the activity component
	 * is off, when BuddyPress does not say its name.
	 *
	 * @since 1.6.0
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return ( function_exists( 'bp_core_get_table_prefix' ) ? (string) bp_core_get_table_prefix() : $wpdb->base_prefix ) . 'bp_activity';
	}

	/**
	 * The column, qualified, for SQL.
	 *
	 * @since 1.6.0
	 *
	 * @param string $alias Alias of the activity table in the query, or its name.
	 * @return string E.g. a.privacy.
	 */
	public function column( $alias ) {
		return $alias . '.' . self::COLUMN;
	}

	/**
	 * The row of an activity, from BuddyPress's own cache when it is there.
	 *
	 * @since 1.6.0
	 *
	 * @param int $activity_id Activity id.
	 * @return object|null
	 */
	public static function row( $activity_id ) {
		global $wpdb;

		$activity_id = (int) $activity_id;
		if ( $activity_id <= 0 ) {
			return null;
		}

		$row = wp_cache_get( $activity_id, 'bp_activity' );
		// A row a persistent cache kept from before the column existed is read again.
		if ( ! is_object( $row ) || ! property_exists( $row, self::COLUMN ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $activity_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Cached below, in BuddyPress's own group and form.
			if ( ! is_object( $row ) ) {
				return null;
			}
			wp_cache_set( $activity_id, $row, 'bp_activity' );
		}

		return $row;
	}

	/**
	 * Loads the rows of several activities at once, and the posts of the
	 * replies among them, so asking for their audience asks no query.
	 *
	 * @since 1.6.0
	 *
	 * @param int[] $activity_ids Activity ids.
	 */
	public static function prime( $activity_ids ) {
		global $wpdb;

		// Twice: the second time for the posts of the replies.
		for ( $pass = 0; $pass < 2; $pass++ ) {
			$activity_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $activity_ids ) ) ) );
			$missing      = array();
			foreach ( $activity_ids as $activity_id ) {
				$row = wp_cache_get( $activity_id, 'bp_activity' );
				if ( ! is_object( $row ) || ! property_exists( $row, self::COLUMN ) ) {
					$missing[] = $activity_id;
				}
			}
			if ( $missing ) {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $missing ), '%d' ) ) . ')', array_merge( array( self::table() ), $missing ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Cached below, in BuddyPress's own group and form.
				foreach ( (array) $rows as $row ) {
					wp_cache_set( (int) $row->id, $row, 'bp_activity' );
				}
			}

			$parents = array();
			foreach ( $activity_ids as $activity_id ) {
				$row = wp_cache_get( $activity_id, 'bp_activity' );
				if ( is_object( $row ) && 'activity_comment' === $row->type ) {
					$parents[] = (int) $row->item_id;
				}
			}
			if ( ! $parents ) {
				return;
			}
			$activity_ids = $parents;
		}
	}

	/**
	 * The row that decides who sees an activity: its own, or for a reply its
	 * post's (null when that post is gone).
	 *
	 * @since 1.6.0
	 *
	 * @param object $row Row of an activity.
	 * @return object|null
	 */
	public static function deciding_row( $row ) {
		return 'activity_comment' === $row->type ? self::row( (int) $row->item_id ) : $row;
	}

	/**
	 * The level in a row. Compared as the database compares it (case and
	 * trailing spaces do not count), so PHP and SQL answer the same; any
	 * value nobody knows is onlyme.
	 *
	 * @since 1.6.0
	 *
	 * @param object $row Row.
	 * @return string
	 */
	public static function level( $row ) {
		$level = isset( $row->{self::COLUMN} ) ? strtolower( rtrim( (string) $row->{self::COLUMN}, ' ' ) ) : '';

		return in_array( $level, buddy_extras_visibility_levels( 'activity' ), true ) ? $level : 'onlyme';
	}

	/**
	 * Whether a row itself waits for a moderator (a reply's post is not
	 * asked). Compared as level() compares.
	 *
	 * @since 1.7.0
	 *
	 * @param object $row Row.
	 * @return bool
	 */
	public static function is_waiting( $row ) {
		return isset( $row->{self::COLUMN} ) && self::WAITING === strtolower( rtrim( (string) $row->{self::COLUMN}, ' ' ) );
	}

	/**
	 * The audience of an activity; a reply has that of its post, unless it
	 * waits for a moderator itself.
	 *
	 * @since 1.6.0
	 *
	 * @param int $activity_id Activity id.
	 * @return string
	 */
	public function get( $activity_id ) {
		$row = self::row( $activity_id );
		if ( ! $row ) {
			return 'public';
		}
		if ( self::is_waiting( $row ) ) {
			return 'onlyme';
		}
		$deciding = self::deciding_row( $row );

		return self::level( $deciding ? $deciding : $row );
	}

	/**
	 * Writes the level of one row and drops its cached copy.
	 *
	 * @since 1.6.0
	 *
	 * @param int    $activity_id Activity id.
	 * @param string $level       Level.
	 * @return bool
	 */
	public function set( $activity_id, $level ) {
		global $wpdb;

		$written = $wpdb->update( self::table(), array( self::COLUMN => $level ), array( 'id' => (int) $activity_id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- BuddyPress writes a fixed list of columns; the cached row is dropped next.
		wp_cache_delete( (int) $activity_id, 'bp_activity' );

		return false !== $written;
	}

	/**
	 * Whether the column is there (kept in the option: no query).
	 *
	 * @since 1.6.0
	 *
	 * @return bool
	 */
	public function stores() {
		return 'ok' === buddy_extras_activity_audience_state( 'column' );
	}

	/*
	 * ---------------------------------------------------------------------
	 * The column itself
	 * ---------------------------------------------------------------------
	 */

	/**
	 * The column as the database describes it.
	 *
	 * @since 1.6.0
	 *
	 * @return object|null Field, Type, Null, Default; null without the column.
	 */
	private static function describe() {
		global $wpdb;

		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', self::table() ) ) as $column ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Asked only when installing.
			if ( self::COLUMN === $column->Field ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The database's name.
				return $column;
			}
		}

		return null;
	}

	/**
	 * Whether a column found can hold the levels, and gives a post without
	 * one `public`.
	 *
	 * @since 1.6.0
	 *
	 * @param object $column Row of describe().
	 * @return string ok, change (right kind, wrong default or NULL allowed) or wrong.
	 */
	private static function judge( $column ) {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The database's names.
		$type = strtolower( (string) $column->Type );
		if ( ! preg_match( '/^(?:varchar|char)\((\d+)\)|^(?:tiny|medium|long)?text/', $type, $match ) || ( isset( $match[1] ) && (int) $match[1] < self::MIN_LENGTH ) ) {
			return 'wrong';
		}

		return 'NO' === strtoupper( (string) $column->Null ) && 'public' === trim( (string) $column->Default, "'" ) ? 'ok' : 'change';
		// phpcs:enable
	}

	/**
	 * Adds the column and its key, or takes over one that is already there
	 * (BuddyPress's own one day, or another plugin's). Safe to run again;
	 * records the outcome in the option.
	 *
	 * A column with another definition is only changed when a new post would
	 * not read as public in it (NULL or another default): those are then
	 * "nothing stored" and become public, and the type stays. A column that
	 * can't hold the levels is left alone and the feature stays off.
	 *
	 * @since 1.6.0
	 *
	 * @param bool $execute False to only say what would happen.
	 * @return string exists, added, changed, no-table, refused or wrong.
	 */
	public static function install( $execute = true ) {
		global $wpdb;

		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The schema, asked and changed only here.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return 'no-table';
		}

		$column = self::describe();
		$judged = $column ? self::judge( $column ) : 'missing';
		if ( ! $execute ) {
			$would = array(
				'ok'      => 'exists',
				'missing' => 'added',
				'change'  => 'changed',
			);
			return isset( $would[ $judged ] ) ? $would[ $judged ] : 'wrong';
		}

		$result = 'exists';
		$shown  = $wpdb->suppress_errors( true );
		if ( 'missing' === $judged ) {
			$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN %i varchar(75) NOT NULL DEFAULT 'public'", $table, self::COLUMN ) ); // The same as self::DEFINITION.
			$result = 'added';
		} elseif ( 'change' === $judged ) {
			$type = preg_replace( '/[^a-z0-9() ]/', '', strtolower( (string) $column->Type ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The database's name.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET %i = 'public' WHERE %i IS NULL OR %i = ''", $table, self::COLUMN, self::COLUMN, self::COLUMN ) );
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i MODIFY COLUMN ' . self::COLUMN . " {$type} NOT NULL DEFAULT 'public'", $table ) ); // phpcs:ignore WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Constants, and the type the database gave.
			$result = 'changed';
		}

		$column = self::describe();
		if ( ! $column || 'ok' !== self::judge( $column ) ) {
			$wpdb->suppress_errors( $shown );
			$result = $column ? 'wrong' : 'refused';
			buddy_extras_activity_audience_update_state( array( 'column' => $result ) );
			return $result;
		}

		$keys = wp_list_pluck( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ) ), 'Column_name' );
		if ( ! in_array( self::COLUMN, $keys, true ) ) {
			// Without the key everything works, only slower.
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD KEY %i (%i)', $table, self::COLUMN, self::COLUMN ) );
		}
		$wpdb->suppress_errors( $shown );
		// phpcs:enable

		$first = 'ok' !== buddy_extras_activity_audience_state( 'column' );
		if ( $first && 'added' !== $result ) {
			self::close_found_posts();
		}
		buddy_extras_activity_audience_update_state( array( 'column' => 'ok' ) );
		self::refresh_limited();

		return $result;
	}

	/**
	 * A column that was there may hold limited posts of another plugin: they
	 * get the hide_sitewide of a limited post, and so do their replies.
	 *
	 * @since 1.6.0
	 */
	private static function close_found_posts() {
		global $wpdb;

		$table = self::table();
		$last  = 0;
		do {
			$posts = $wpdb->get_results( $wpdb->prepare( "SELECT id, %i FROM %i WHERE %i <> 'public' AND type <> 'activity_comment' AND id > %d ORDER BY id LIMIT 500", self::COLUMN, $table, self::COLUMN, $last ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Once, when the column is taken over.
			foreach ( (array) $posts as $post ) {
				$last = (int) $post->id;
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hide_sitewide = 1 WHERE id = %d', $table, $last ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- As above.
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET hide_sitewide = 1, %i = %s WHERE type = 'activity_comment' AND item_id = %d AND %i <> %s", $table, self::COLUMN, $post->{self::COLUMN}, $last, self::COLUMN, self::WAITING ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- As above.
			}
			$more = 500 === count( (array) $posts );
		} while ( $more );
	}

	/**
	 * Asks the database whether any limited post exists, and keeps the
	 * answer (one row through the key).
	 *
	 * @since 1.6.0
	 *
	 * @return bool
	 */
	public static function refresh_limited() {
		global $wpdb;

		if ( 'ok' !== buddy_extras_activity_audience_state( 'column' ) ) {
			return false;
		}

		$shown   = $wpdb->suppress_errors( true );
		$limited = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE %i <> 'public' LIMIT 1", self::table(), self::COLUMN ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Asked on the settings page only.
		$failed  = '' !== $wpdb->last_error;
		$wpdb->suppress_errors( $shown );
		// A query that failed proves nothing: what was known stays.
		if ( $failed ) {
			return (bool) buddy_extras_activity_audience_state( 'limited' );
		}
		buddy_extras_activity_audience_update_state( array( 'limited' => (bool) $limited ) );

		return (bool) $limited;
	}
}
