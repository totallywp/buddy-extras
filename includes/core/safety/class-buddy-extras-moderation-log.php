<?php
/**
 * Safety: every query on the table of the moderation log.
 *
 * Other code writes with buddy_extras_moderation_log(), which knows whether
 * the log is on. The log is history: no screen reads a state from it.
 * Reading it, and its cleanup, are Buddy Extras Pro's
 * (Buddy_Extras_Moderation_Records); erasing a member is here.
 *
 * @package Buddy_Extras
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The lines of the log.
 *
 * @since 1.7.0
 */
final class Buddy_Extras_Moderation_Log {

	/**
	 * Writes a line. Creates the tables when this is the first.
	 *
	 * @param array $line actor_id, event, user_id, object_type, object_id, related_id, note, date_recorded.
	 * @return int Line id, 0 when it could not be saved.
	 */
	public static function add( array $line ) {
		global $wpdb;

		if ( ! Buddy_Extras_Safety_Schema::maybe_install() ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
		$ok = $wpdb->insert(
			Buddy_Extras_Safety_Schema::log_table(),
			array(
				'actor_id'      => (int) $line['actor_id'],
				'event'         => (string) $line['event'],
				'user_id'       => (int) $line['user_id'],
				'object_type'   => (string) $line['object_type'],
				'object_id'     => (int) $line['object_id'],
				'related_id'    => (int) $line['related_id'],
				'note'          => (string) $line['note'],
				'date_recorded' => (string) $line['date_recorded'],
			),
			array( '%d', '%s', '%d', '%s', '%d', '%d', '%s', '%s' )
		);

		return $ok ? (int) $wpdb->insert_id : 0;
	}

									/**
	 * Takes a member out of the log: the lines about them lose the member and
	 * the note, the lines of what they did as a moderator their name and note.
	 *
	 * @param int   $user_id Member.
	 * @param int[] $keep    Suspensions that run: their line about the member stays.
	 * @return int Lines changed.
	 */
	public static function erase( $user_id, array $keep = array() ) {
		global $wpdb;

		if ( ! Buddy_Extras_Safety_Schema::ready() ) {
			return 0;
		}
		$user_id = (int) $user_id;
		$table   = Buddy_Extras_Safety_Schema::log_table();
		$not     = $keep ? " AND NOT ( event = 'suspended' AND related_id IN ( " . implode( ', ', wp_parse_id_list( $keep ) ) . ' ) )' : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; $not holds numbers only.
		// A line about "the member" itself names them a second time.
		$changed  = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET object_id = CASE WHEN object_type = 'member' THEN 0 ELSE object_id END, user_id = 0, note = '' WHERE user_id = %d{$not}", $table, $user_id ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $not holds integers only (wp_parse_id_list()).
		$changed += (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET actor_id = 0, note = '' WHERE actor_id = %d", $table, $user_id ) );
		// phpcs:enable

		return $changed;
	}
}
