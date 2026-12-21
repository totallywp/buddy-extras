// What the members of a run leave when they are deleted: messages and
// invitations to others, warnings, lines in the moderation log, hashtags of
// posts, the emails and options a feature makes at its first use. Global setup notes the site,
// global teardown (or the next setup, after a killed run) puts it back, with
// the helpers of the integration tests (tests/integration/leave-nothing.php).
//
// Only what appeared after the note and belongs to members who are gone, and
// were made after it too, is removed: what somebody does on the site during a
// run stays.

import fs from 'node:fs';
import path from 'node:path';
import { REPO_DIR, php } from './wp.js';

const TRACES_FILE = path.join(REPO_DIR, 'test-results', 'e2e-traces.json');
const HELPERS = path.join(REPO_DIR, 'tests/integration/leave-nothing.php');
// Any argument makes php() start WP-CLI instead of the bridge, as the helpers ask.
const CLI = ['--no-color'];

/** Notes the site before the run writes anything. */
export function noteTraces() {
	const site = php(
		`require_once $args; bx_note_site(); global $wpdb;
		$p = bp_core_get_table_prefix(); $max = array( 'users' => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->users}" ) );
		foreach ( array( 'bp_messages_messages', 'bp_invitations', 'bp_notifications', 'buddy_extras_member_actions', 'buddy_extras_moderation_log', 'buddy_extras_hashtags' ) as $t ) {
			$max[ $t ] = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . $t ) ) ? (int) $wpdb->get_var( "SELECT MAX(id) FROM {$p}{$t}" ) : 0;
		}
		$mods = array();
		foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'theme\\\\_mods\\\\_%'" ) as $o ) { $mods[ $o ] = base64_encode( serialize( get_option( $o ) ) ); }
		$new = array_values( array_filter( array( 'buddy_extras_posting_rules_since', 'buddy_extras_waiting_told' ), function ( $o ) { return false === get_option( $o ); } ) );
		return array( 'site' => $GLOBALS['bx_site'], 'max' => $max, 'mods' => $mods, 'unset' => $new );`,
		HELPERS,
		CLI
	);
	fs.mkdirSync(path.dirname(TRACES_FILE), { recursive: true });
	fs.writeFileSync(TRACES_FILE, JSON.stringify(site));
}

/** Puts the site back as noteTraces() found it, after the run's members were deleted. */
export function clearTraces() {
	if (!fs.existsSync(TRACES_FILE)) {
		return;
	}
	php(
		`require_once $args['helpers']; global $wpdb;
		$note = $args['note']; $max = $note['max']; $p = bp_core_get_table_prefix();
		$GLOBALS['bx_site'] = $note['site'];
		$GLOBALS['bx_site']['totals'] = array_map( function ( $row ) { return (object) $row; }, $note['site']['totals'] );

		// The members of the run who are gone, by what they left.
		$ids = array();
		foreach ( array( 'bp_messages_messages' => array( 'sender_id' ), 'bp_invitations' => array( 'user_id', 'inviter_id' ), 'bp_notifications' => array( 'user_id' ) ) as $t => $columns ) {
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . $t ) ) ) { continue; }
			foreach ( $columns as $c ) { $ids = array_merge( $ids, $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT %i FROM %i WHERE id > %d AND %i > %d', $c, $p . $t, $max[ $t ], $c, $max['users'] ) ) ); }
		}
		$gone = array_filter( array_unique( array_map( 'intval', $ids ) ), function ( $id ) { return ! get_userdata( $id ); } );

		// Deleting a member keeps the warning and the log line, without the member.
		foreach ( array( 'buddy_extras_member_actions', 'buddy_extras_moderation_log' ) as $t ) {
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . $t ) ) ) { continue; }
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, user_id FROM %i WHERE id > %d', $p . $t, $max[ $t ] ) ) as $row ) {
				if ( ! (int) $row->user_id || ( (int) $row->user_id > $max['users'] && ! get_userdata( (int) $row->user_id ) ) ) { $wpdb->delete( $p . $t, array( 'id' => (int) $row->id ) ); }
			}
		}
		bx_put_site_back( $gone );

		// A post deleted while Hashtags is off keeps its rows.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . 'buddy_extras_hashtags' ) ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d AND activity_id NOT IN ( SELECT id FROM %i )', $p . 'buddy_extras_hashtags', $max['buddy_extras_hashtags'], $p . 'bp_activity' ) );
		}

		foreach ( $note['unset'] as $o ) { delete_option( $o ); }
		foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'theme\\\\_mods\\\\_%'" ) as $o ) {
			if ( ! isset( $note['mods'][ $o ] ) && 'theme_mods_' . get_stylesheet() !== $o ) { delete_option( $o ); }
		}
		foreach ( $note['mods'] as $o => $v ) { update_option( $o, unserialize( base64_decode( $v ), array( 'allowed_classes' => false ) ) ); }
		return true;`,
		{ helpers: HELPERS, note: JSON.parse(fs.readFileSync(TRACES_FILE, 'utf8')) },
		CLI
	);
	fs.rmSync(TRACES_FILE, { force: true });
}
