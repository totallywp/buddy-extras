<?php
/**
 * Writes a warning or a suspension as Buddy Extras Pro writes it, for tests
 * of what this plugin does with one that exists (Pro adds them; this plugin
 * has no code that does).
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- A helper of test scripts run by wp eval-file, not plugin code.

if ( ! function_exists( 'bx_add_member_action' ) ) {
	/**
	 * Adds a row to the table of warnings and suspensions.
	 *
	 * @param array $data user_id, kind, reason, message, note, object_type, object_id, created_by, date_end (UTC string or null).
	 * @return int Row id.
	 */
	function bx_add_member_action( array $data ) {
		global $wpdb;

		Buddy_Extras_Safety_Schema::maybe_install();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- A test writes the row as Pro does.
		$wpdb->insert(
			Buddy_Extras_Safety_Schema::actions_table(),
			array(
				'user_id'      => (int) $data['user_id'],
				'kind'         => (string) $data['kind'],
				'reason'       => (string) ( $data['reason'] ?? '' ),
				'message'      => (string) ( $data['message'] ?? '' ),
				'note'         => (string) ( $data['note'] ?? '' ),
				'object_type'  => (string) ( $data['object_type'] ?? '' ),
				'object_id'    => (int) ( $data['object_id'] ?? 0 ),
				'created_by'   => (int) ( $data['created_by'] ?? 0 ),
				'date_created' => Buddy_Extras_Member_Actions::now(),
				'date_end'     => $data['date_end'] ?? null,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}
}
