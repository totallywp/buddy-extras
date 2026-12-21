<?php
/**
 * Safety: every query on the table of warnings and suspensions.
 *
 * One row per warning or suspension. Nothing here checks permissions, prints,
 * or keeps the user meta in step: buddy_extras_lift_suspension(),
 * buddy_extras_acknowledge_warning() and their counterparts do, and are what
 * other code calls to change something. Adding a row, and the queries of the
 * moderators' screens and of the cleanup, are Buddy Extras Pro's
 * (buddy_extras_warn_member(), buddy_extras_suspend_member(),
 * Buddy_Extras_Moderation_Records).
 *
 * Rows come back as objects with numbers as int and dates as UTC strings
 * ("2026-12-24 08:40:00") or null.
 *
 * @package Buddy_Extras
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The warnings and suspensions.
 *
 * @since 1.7.0
 */
final class Buddy_Extras_Member_Actions {

	/**
	 * Kinds.
	 */
	const WARNING    = 'warning';
	const SUSPENSION = 'suspension';

	/**
	 * The rows get() read in this request. Not in the object cache: only a
	 * suspended or warned member's own pages read a row, by its key.
	 *
	 * @var array<int, object>
	 */
	private static $rows = array();

	/**
	 * What a suspension that runs looks like; takes the time of now. A row
	 * without its member (an account that was deleted) does not run.
	 */
	const RUNNING = "kind = 'suspension' AND user_id > 0 AND date_lifted IS NULL AND ( date_end IS NULL OR date_end > %s )";

		/**
	 * One row, read once per request.
	 *
	 * @param int $id Row id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$id = (int) $id;
		if ( $id <= 0 || ! Buddy_Extras_Safety_Schema::ready() ) {
			return null;
		}
		if ( ! isset( self::$rows[ $id ] ) ) {
			$table = Buddy_Extras_Safety_Schema::actions_table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, kept in self::$rows for the request.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ) );
			if ( ! is_object( $row ) ) {
				return null;
			}
			self::$rows[ $id ] = self::cast( $row );
		}

		return clone self::$rows[ $id ];
	}

	/**
	 * A member's warnings and suspensions, newest first.
	 *
	 * @param int    $user_id  Member.
	 * @param string $kind     `warning`, `suspension`, or '' for both.
	 * @param int    $per_page Rows, 0 for all.
	 * @param int    $page     Page.
	 * @return object[]
	 */
	public static function of_member( $user_id, $kind = '', $per_page = 0, $page = 1 ) {
		$where  = 'user_id = %d';
		$values = array( (int) $user_id );
		if ( '' !== $kind ) {
			$where   .= ' AND kind = %s';
			$values[] = (string) $kind;
		}

		return self::select( $where, $values, 'date_created DESC, id DESC', $per_page, $page );
	}

	/**
	 * The suspensions that run, newest first.
	 *
	 * @param int $user_id  One member, or 0 for everyone.
	 * @param int $per_page Rows, 0 for all.
	 * @param int $page     Page.
	 * @return object[]
	 */
	public static function running( $user_id = 0, $per_page = 0, $page = 1 ) {
		$where  = self::RUNNING;
		$values = array( self::now() );
		if ( $user_id > 0 ) {
			$where   .= ' AND user_id = %d';
			$values[] = (int) $user_id;
		}

		return self::select( $where, $values, 'id DESC', $per_page, $page );
	}

	/**
	 * How many suspensions run.
	 *
	 * @return int
	 */
	public static function running_count() {
		return self::count( self::RUNNING, array( self::now() ) );
	}

					/**
	 * Marks a member's running suspensions lifted. Two moderators at the same
	 * moment: only the first gets a number above 0.
	 *
	 * @param int $user_id Member.
	 * @param int $by      Who lifts, 0 = a rule.
	 * @param int $before  Only rows with a smaller id (the ones a newer suspension replaces), 0 for all.
	 * @return int Rows changed.
	 */
	public static function lift( $user_id, $by, $before = 0 ) {
		$where  = self::RUNNING . ' AND user_id = %d';
		$values = array( self::now(), (int) $by, self::now(), (int) $user_id );
		if ( $before > 0 ) {
			$where   .= ' AND id < %d';
			$values[] = (int) $before;
		}

		return self::update( 'date_lifted = %s, lifted_by = %d', $where, $values );
	}

	/**
	 * Marks a warning seen ("I understand").
	 *
	 * @param int $id Row id.
	 * @return bool Whether it was open until now.
	 */
	public static function see( $id ) {
		return self::update( 'date_seen = %s', "id = %d AND kind = 'warning' AND date_seen IS NULL", array( self::now(), (int) $id ) ) > 0;
	}

	/**
	 * A member's oldest warning not answered with "I understand".
	 *
	 * @param int $user_id Member.
	 * @return int Row id, 0 for none.
	 */
	public static function oldest_open_warning( $user_id ) {
		$rows = self::select( "user_id = %d AND kind = 'warning' AND date_seen IS NULL", array( (int) $user_id ), 'id ASC', 1 );

		return $rows ? $rows[0]->id : 0;
	}

	/**
	 * Takes a member out of the table: the rows about them lose the member,
	 * the message and the note; the rows they made as a moderator lose their
	 * name and their note.
	 *
	 * @param int   $user_id Member.
	 * @param int[] $keep    Rows about them that stay as they are (a suspension that runs).
	 * @return int Rows changed.
	 */
	public static function erase( $user_id, array $keep = array() ) {
		$user_id = (int) $user_id;
		$not     = $keep ? ' AND id NOT IN ( ' . implode( ', ', array_map( 'intval', $keep ) ) . ' )' : '';

		// A row about "the member" itself names them a second time.
		return self::update( "object_id = CASE WHEN object_type = 'member' THEN 0 ELSE object_id END, user_id = 0, message = '', note = ''", 'user_id = %d' . $not, array( $user_id ) )
			+ self::update( "created_by = 0, note = ''", 'created_by = %d', array( $user_id ) )
			+ self::update( 'lifted_by = 0', 'lifted_by = %d', array( $user_id ) );
	}

		/**
	 * Now, as the table stores dates.
	 *
	 * @return string
	 */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Rows.
	 *
	 * @param string $where    Condition with placeholders.
	 * @param array  $values   Its values.
	 * @param string $order    ORDER BY.
	 * @param int    $per_page Rows, 0 for all.
	 * @param int    $page     Page.
	 * @return object[]
	 */
	private static function select( $where, array $values, $order, $per_page = 0, $page = 1 ) {
		global $wpdb;

		if ( ! Buddy_Extras_Safety_Schema::ready() ) {
			return array();
		}
		$sql = "SELECT * FROM %i WHERE {$where} ORDER BY {$order}";
		array_unshift( $values, Buddy_Extras_Safety_Schema::actions_table() );
		if ( $per_page > 0 ) {
			$sql     .= ' LIMIT %d OFFSET %d';
			$values[] = (int) $per_page;
			$values[] = ( max( 1, (int) $page ) - 1 ) * (int) $per_page;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where and $order are literals of this class's callers, with placeholders; every value goes through prepare().
		return array_map( array( __CLASS__, 'cast' ), (array) $wpdb->get_results( $wpdb->prepare( $sql, $values ) ) );
	}

	/**
	 * Counts rows.
	 *
	 * @param string $where  Condition with placeholders.
	 * @param array  $values Its values.
	 * @return int
	 */
	private static function count( $where, array $values ) {
		global $wpdb;

		if ( ! Buddy_Extras_Safety_Schema::ready() ) {
			return 0;
		}

		$sql = "SELECT COUNT(*) FROM %i WHERE {$where}";
		array_unshift( $values, Buddy_Extras_Safety_Schema::actions_table() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is a literal of this class's callers, with placeholders; every value goes through prepare().
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $values ) );
	}

	/**
	 * Changes rows, in one statement.
	 *
	 * @param string $set    Assignments with placeholders.
	 * @param string $where  Condition with placeholders.
	 * @param array  $values The values of both.
	 * @return int Rows changed.
	 */
	private static function update( $set, $where, array $values ) {
		global $wpdb;

		if ( ! Buddy_Extras_Safety_Schema::ready() ) {
			return 0;
		}
		$sql = "UPDATE %i SET {$set} WHERE {$where}";
		array_unshift( $values, Buddy_Extras_Safety_Schema::actions_table() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $set and $where are literals of this class's callers, with placeholders; every value goes through prepare().
		$changed = (int) $wpdb->query( $wpdb->prepare( $sql, $values ) );
		if ( $changed > 0 ) {
			self::$rows = array();
		}

		return $changed;
	}

	/**
	 * Casts a row's numbers.
	 *
	 * @param object $row Row.
	 * @return object
	 */
	private static function cast( $row ) {
		foreach ( array( 'id', 'user_id', 'object_id', 'created_by', 'lifted_by' ) as $key ) {
			$row->$key = (int) $row->$key;
		}

		return $row;
	}
}
