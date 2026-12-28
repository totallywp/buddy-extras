<?php
/**
 * Integration test of the layer "stored data" (docs/foundation/stored-data.md):
 * what CommunityKit Pro stored about a member is exported once, erased, and
 * goes with a deleted account, whether or not Pro is there.
 *
 * The same members, with the same data of every module of Pro, are made, and
 * every exporter and eraser of the site is run, in up to three processes:
 * without Pro; with Pro and its modules off; with them on. The last two only
 * where CommunityKit Pro is active.
 *
 * Run through tests/integration/run.sh (wp eval-file). Deletes what it makes,
 * puts the settings and options back, and drops the tables of Pro again on a
 * site that had none.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Stores what Pro would have stored, and looks at the rows.
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short argument arrays.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once __DIR__ . '/../leave-nothing.php';
require_once __DIR__ . '/../fixtures/member-actions.php';

/*
 * The first process: the tables, the settings, and a process for each state.
 */
if ( ! getenv( 'BX_STORED_DATA' ) ) {
	global $wpdb;
	bx_note_site();
	$tsd_pro     = class_exists( 'CommunityKit_Pro' );
	$tsd_prefix  = bp_core_get_table_prefix();
	$tsd_options = array();
	foreach ( array( 'communitykit_settings', 'communitykit_moderation_schema', 'communitykit_hashtags_schema', 'communitykit_points_schema', 'communitykit_hashtags_backfill', 'communitykit_posting_rules_since', 'communitykit_waiting_told', 'communitykit_paid_groups_schema' ) as $tsd_name ) {
		$tsd_options[ $tsd_name ] = get_option( $tsd_name, null );
	}
	// As Pro makes them.
	$tsd_tables = array(
		'communitykit_reports'      => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, reporter_id bigint(20) unsigned NOT NULL DEFAULT 0, object_type varchar(20) NOT NULL DEFAULT '', object_id bigint(20) unsigned NOT NULL DEFAULT 0, object_author bigint(20) unsigned NOT NULL DEFAULT 0, reason varchar(40) NOT NULL DEFAULT '', note text NOT NULL, status varchar(20) NOT NULL DEFAULT 'open', handled_by bigint(20) unsigned NOT NULL DEFAULT 0, handled_action varchar(40) NOT NULL DEFAULT '', handled_note text NOT NULL, date_recorded datetime NOT NULL DEFAULT '0000-00-00 00:00:00', date_updated datetime NOT NULL DEFAULT '0000-00-00 00:00:00', date_handled datetime NOT NULL DEFAULT '0000-00-00 00:00:00', PRIMARY KEY  (id)",
		'communitykit_hashtags'     => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, activity_id bigint(20) unsigned NOT NULL, tag_key varchar(100) NOT NULL, tag varchar(100) NOT NULL, date_recorded datetime NOT NULL DEFAULT '0000-00-00 00:00:00', PRIMARY KEY  (id)",
		'communitykit_points'       => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, user_id bigint(20) unsigned NOT NULL, points int(11) NOT NULL, action varchar(30) NOT NULL, object_type varchar(20) NOT NULL DEFAULT '', object_id bigint(20) unsigned NOT NULL DEFAULT 0, item_id bigint(20) unsigned NOT NULL DEFAULT 0, note varchar(255) NOT NULL DEFAULT '', date_recorded datetime NOT NULL DEFAULT '0000-00-00 00:00:00', PRIMARY KEY  (id)",
		'communitykit_paid_members' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, group_id bigint(20) unsigned NOT NULL DEFAULT 0, user_id bigint(20) unsigned NOT NULL DEFAULT 0, state varchar(10) NOT NULL DEFAULT 'active', source varchar(20) NOT NULL DEFAULT '', product_id bigint(20) unsigned NOT NULL DEFAULT 0, access_until bigint(20) unsigned NOT NULL DEFAULT 0, granted varchar(20) NOT NULL DEFAULT '', granted_until bigint(20) unsigned NOT NULL DEFAULT 0, date_joined datetime NOT NULL DEFAULT '0000-00-00 00:00:00', date_changed datetime NOT NULL DEFAULT '0000-00-00 00:00:00', PRIMARY KEY  (id), UNIQUE KEY group_user (group_id,user_id)",
	);
	$tsd_made   = array();
	foreach ( $tsd_tables as $tsd_table => $tsd_columns ) {
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tsd_prefix . $tsd_table ) ) ) ) {
			$wpdb->query( "CREATE TABLE {$tsd_prefix}{$tsd_table} ( {$tsd_columns} ) " . $wpdb->get_charset_collate() ); // phpcs:ignore WordPress.DB -- Literals above.
			$tsd_made[] = $tsd_prefix . $tsd_table;
		}
	}
	update_option( 'communitykit_moderation_schema', 1 );
	update_option( 'communitykit_hashtags_schema', 1 );
	update_option( 'communitykit_points_schema', 1 );
	update_option( 'communitykit_paid_groups_schema', 1 );

	$tsd_put_back = static function () use ( &$tsd_options, $tsd_made ) {
		global $wpdb;
		foreach ( $tsd_options as $name => $value ) {
			if ( null === $value ) {
				delete_option( $name );
			} else {
				update_option( $name, $value );
			}
		}
		foreach ( $tsd_options ? $tsd_made : array() as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Made above.
		}
		if ( $tsd_options ) {
			bx_put_site_back();
		}
		$tsd_options = array();
	};
	register_shutdown_function( $tsd_put_back );

	$tsd_states = array( 'without Pro' => array( '--skip-plugins=communitykit-pro', false ) );
	if ( $tsd_pro ) {
		$tsd_states['with Pro, its modules off'] = array( '', false );
		$tsd_states['with Pro, its modules on']  = array( '', true );
	} else {
		WP_CLI::log( 'CommunityKit Pro is not active: only the state without it is tested.' );
	}

	$tsd_failed = false;
	foreach ( $tsd_states as $tsd_state => $tsd_how ) {
		$tsd_settings = (array) $tsd_options['communitykit_settings'];
		foreach ( array_keys( communitykit_pro_modules() ) as $tsd_id ) {
			$tsd_settings[ $tsd_id ] = $tsd_how[1];
		}
		update_option( 'communitykit_settings', $tsd_settings );
		putenv( 'BX_STORED_DATA=' . $tsd_state ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Only for the child process below.
		$tsd_child = WP_CLI::runcommand( trim( $tsd_how[0] . ' eval-file ' . escapeshellarg( __FILE__ ) ), array( 'launch' => true, 'exit_error' => false, 'return' => 'all' ) );
		echo $tsd_child->stdout . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
		if ( $tsd_child->stderr ) {
			fwrite( STDERR, $tsd_child->stderr . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
		}
		$tsd_failed = $tsd_failed || 0 !== (int) $tsd_child->return_code;
	}
	$tsd_put_back();
	if ( $tsd_failed ) {
		WP_CLI::error( 'Stored data: failed.' );
	}
	WP_CLI::success( 'Stored data: passed in ' . count( $tsd_states ) . ' state(s).' );
	exit( 0 );
}

global $tsd_failures, $tsd_passes, $tsd_users, $tsd_posts, $wpdb;
$tsd_failures = array();
$tsd_passes   = 0;
$tsd_users    = array();
$tsd_posts    = array();

/**
 * Asserts equality.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What.
 */
function tsd_equals( $expected, $actual, $message ) {
	global $tsd_failures, $tsd_passes;
	if ( $expected === $actual ) {
		++$tsd_passes;
		return;
	}
	$tsd_failures[] = $message;
	WP_CLI::line( 'FAIL: ' . $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . substr( (string) wp_json_encode( $actual ), 0, 600 ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Short name.
 * @param string $role Role.
 * @return int
 */
function tsd_user( $name, $role = 'subscriber' ) {
	global $tsd_users;
	$login = 'bcxstored' . $name;
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		bx_delete_old_member( $old->ID );
	}
	$id          = (int) wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.invalid', 'display_name' => 'Stored ' . $name, 'role' => $role ) );
	$tsd_users[] = $id;
	bp_update_user_last_activity( $id );

	return $id;
}

/**
 * Acts as a member.
 *
 * @param int $user_id Member.
 */
function tsd_as( $user_id ) {
	wp_set_current_user( $user_id );
	$GLOBALS['bp']->loggedin_user->id             = $user_id;
	$GLOBALS['bp']->loggedin_user->is_super_admin = user_can( $user_id, 'manage_options' );
	communitykit_visibility_flush_members();
}

/**
 * The number of rows that match.
 *
 * @param string             $table Table without BuddyPress's prefix.
 * @param array<string, int|string> $where Column => value.
 * @return int
 */
function tsd_count( $table, array $where ) {
	global $wpdb;
	$sql = $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE 1 = 1', bp_core_get_table_prefix() . $table );
	foreach ( $where as $column => $value ) {
		$sql .= $wpdb->prepare( ' AND %i = %s', $column, $value );
	}

	return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
}

/**
 * Adds a post.
 *
 * @param string               $key   Its name in $tsd_posts.
 * @param int                  $user  Member.
 * @param string               $text  Text.
 * @param array<string, mixed> $more  More arguments of bp_activity_add().
 * @return int
 */
function tsd_post( $key, $user, $text, array $more = array() ) {
	global $tsd_posts;
	tsd_as( $user );
	$tsd_posts[ $key ] = (int) bp_activity_add( array_merge( array( 'user_id' => $user, 'component' => 'activity', 'type' => 'activity_update', 'action' => 'Stored', 'content' => $text ), $more ) );

	return $tsd_posts[ $key ];
}

/**
 * What every module of Pro would have stored for a member.
 *
 * @param string $who    Name, part of every text.
 * @param int    $me     The member.
 * @param int    $other  Another member, who wrote the post $open.
 * @param int    $boss   The moderator.
 * @param int    $open   Post of $other, with a poll.
 * @return array<string, int> Ids.
 */
function tsd_seed( $who, $me, $other, $boss, $open ) {
	global $wpdb;
	$bp    = bp_core_get_table_prefix();
	$table = CommunityKit_Activity_Audience_Column::table();

	// Sharing, and a hashtag in the share.
	$ids['share'] = tsd_post( "$who share", $me, "My words $who", array( 'type' => 'communitykit_share', 'item_id' => $open ) );
	// A poll and a GIF of the member's own.
	$ids['poll'] = tsd_post( "$who poll", $me, "My poll $who" );
	bp_activity_update_meta( $ids['poll'], 'communitykit_poll', array( 'version' => 1, 'options' => array( array( 'id' => 'a1', 'label' => "Rye $who" ), array( 'id' => 'b2', 'label' => "Spelt $who" ) ) ) );
	bp_activity_update_meta( $ids['poll'], 'communitykit_gif', array( 'url' => "https://example.invalid/$who.gif", 'still' => "https://example.invalid/$who.png" ) );
	// Hashtags.
	foreach ( array( 'share', 'poll' ) as $name ) {
		$wpdb->delete( $bp . 'communitykit_hashtags', array( 'activity_id' => $ids[ $name ] ) );
		$wpdb->insert( $bp . 'communitykit_hashtags', array( 'activity_id' => $ids[ $name ], 'tag_key' => "stored$who", 'tag' => "stored$who", 'date_recorded' => gmdate( 'Y-m-d H:i:s' ) ) );
	}
	// Posting Rules: one waits, one was refused.
	foreach ( array( 'waiting', 'refused' ) as $name ) {
		$ids[ $name ] = tsd_post( "$who $name", $me, "My $name $who" );
		$wpdb->update( $table, array( 'privacy' => 'waiting', 'hide_sitewide' => 1 ), array( 'id' => $ids[ $name ] ) );
		bp_activity_update_meta( $ids[ $name ], COMMUNITYKIT_WAITING_META, array( 'audience' => 'public', 'why' => 'member', 'hidden' => false, 'edited' => 0 ) );
	}
	bp_activity_update_meta( $ids['refused'], COMMUNITYKIT_REFUSED_META, array( 'reason' => 'spam', 'message' => "Not here $who", 'by' => $boss, 'time' => time() ) );
	update_user_meta( $me, 'communitykit_needs_approval', 1 );
	update_user_meta( $me, 'communitykit_request_times', array( time() ) );
	// Reports: one the member sent, one about the member's post, one that was handled.
	$report         = function ( $by, $author, $thing, $note, $status = 'open' ) use ( $bp ) {
		global $wpdb;
		$wpdb->insert( $bp . 'communitykit_reports', array( 'reporter_id' => $by, 'object_type' => 'activity', 'object_id' => $thing, 'object_author' => $author, 'reason' => 'spam', 'note' => $note, 'status' => $status, 'handled_note' => '', 'handled_action' => 'open' === $status ? '' : 'dismiss', 'date_recorded' => '2026-01-02 03:04:05', 'date_updated' => '2026-01-02 03:04:05' ) );
		return (int) $wpdb->insert_id;
	};
	$ids['sent']    = $report( $me, $other, $open, "My report $who" );
	$ids['about']   = $report( $other, $me, $ids['poll'], "Their report $who" );
	$ids['handled'] = $report( $other, $me, $ids['share'], "Their old report $who", 'dismissed' );
	// A warning, and its line in the log.
	$ids['warning'] = bx_add_member_action( array( 'user_id' => $me, 'kind' => 'warning', 'reason' => 'spam', 'message' => "Please stop $who", 'note' => "Moderators only $who", 'created_by' => $boss ) );
	$wpdb->insert( CommunityKit_Safety_Schema::log_table(), array( 'actor_id' => $boss, 'event' => 'warned', 'user_id' => $me, 'note' => "Log $who", 'date_recorded' => gmdate( 'Y-m-d H:i:s' ) ) );
	// Points: a like by the other member, one by hand with a note, and one the member gave the other.
	foreach ( array( array( $me, 1, 'like', $other, '' ), array( $me, 4, 'manual', $boss, "Points note $who" ), array( $other, 1, 'like', $me, '' ) ) as $row ) {
		$wpdb->insert( $bp . 'communitykit_points', array( 'user_id' => $row[0], 'points' => $row[1], 'action' => $row[2], 'object_type' => 'like' === $row[2] ? 'activity' : '', 'object_id' => 'like' === $row[2] ? $open : 0, 'item_id' => $row[3], 'note' => $row[4], 'date_recorded' => gmdate( 'Y-m-d H:i:s' ) ) );
	}
	update_user_meta( $me, 'communitykit_points_total', 5 );
	update_user_meta( $me, 'communitykit_points_level', 2 );
	// Paid groups: access to one group, and one that ended in a group that is gone.
	foreach ( array( array( TSD_PAID_GROUP, 'active', 'subscription', 1893456000 ), array( TSD_PAID_GROUP + 1, 'reader', 'purchase', 0 ) ) as $paid ) {
		$wpdb->insert( $bp . 'communitykit_paid_members', array( 'group_id' => $paid[0], 'user_id' => $me, 'state' => $paid[1], 'source' => $paid[2], 'access_until' => $paid[3], 'date_joined' => '2026-01-02 03:04:05', 'date_changed' => '2026-01-02 03:04:05' ) );
	}
	// The vote.
	$wpdb->insert( $bp . 'communitykit_content_relations', array( 'user_id' => $me, 'object_type' => 'activity', 'object_id' => $open, 'type' => 'vote', 'value' => 'oat', 'date_recorded' => gmdate( 'Y-m-d H:i:s' ) ) );
	// Notifications.
	foreach ( array( array( $boss, 'moderation_report', $ids['sent'], $me ), array( $boss, 'moderation_report', $ids['about'], $other ), array( $me, 'moderation_reviewed', $ids['sent'], 0 ), array( $other, 'share', $ids['share'], $me ), array( $me, 'post_refused', $ids['refused'], 0 ) ) as $note ) {
		$wpdb->insert( $bp . 'bp_notifications', array( 'user_id' => $note[0], 'component_name' => 'communitykit', 'component_action' => $note[1], 'item_id' => $note[2], 'secondary_item_id' => $note[3], 'date_notified' => gmdate( 'Y-m-d H:i:s' ), 'is_new' => 1 ) );
	}
	wp_cache_flush();

	return $ids;
}

/**
 * Runs every exporter or eraser of the site for a member, all pages.
 *
 * @param string $which   `exporters` or `erasers`.
 * @param int    $user_id Member.
 * @return array<string, mixed[]> Items of the export, or answers of the erasers, by exporter.
 */
function tsd_run( $which, $user_id ) {
	$email = get_userdata( $user_id )->user_email;
	$found = array();
	// Both tools run in an AJAX request of an administrator.
	add_filter( 'wp_doing_ajax', '__return_true' );
	$GLOBALS['wp_current_filter'][] = 'exporters' === $which ? 'wp_ajax_wp-privacy-export-personal-data' : 'wp_ajax_wp-privacy-erase-personal-data'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As in that request; taken off below.
	foreach ( apply_filters( 'wp_privacy_personal_data_' . $which, array() ) as $key => $handler ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WordPress's.
		$page          = 1;
		$found[ $key ] = array();
		do {
			$answer        = call_user_func( $handler['callback'], $email, $page );
			$found[ $key ] = array_merge( $found[ $key ], 'exporters' === $which ? $answer['data'] : array( $answer ) );
		} while ( ! $answer['done'] && ++$page < 20 );
	}
	array_pop( $GLOBALS['wp_current_filter'] );
	remove_filter( 'wp_doing_ajax', '__return_true' );

	return $found;
}

/**
 * Deletes what the test made.
 */
function tsd_clean() {
	global $tsd_users, $tsd_posts, $wpdb;
	if ( ! $tsd_users ) {
		return;
	}
	$bp = bp_core_get_table_prefix();
	tsd_as( 0 );
	foreach ( $tsd_posts as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
		$wpdb->delete( $bp . 'communitykit_reports', array( 'object_type' => 'activity', 'object_id' => $id ) );
		$wpdb->delete( $bp . 'communitykit_hashtags', array( 'activity_id' => $id ) );
	}
	foreach ( $tsd_users as $id ) {
		$wpdb->delete( $bp . 'communitykit_points', array( 'user_id' => $id ) );
	}
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE group_id IN ( %d, %d )', $bp . 'communitykit_paid_members', TSD_PAID_GROUP, TSD_PAID_GROUP + 1 ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE message = %s AND user_id = 0 AND date_created >= %s', CommunityKit_Safety_Schema::actions_table(), '', $GLOBALS['tsd_start'] ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = 0 AND actor_id IN ( 0, %d ) AND date_recorded >= %s', CommunityKit_Safety_Schema::log_table(), $tsd_users[0], $GLOBALS['tsd_start'] ) );
	$ids = $tsd_users;
	foreach ( $ids as $id ) {
		bx_delete_old_member( $id );
	}
	$tsd_users = array();
	$tsd_posts = array();
	bx_put_site_back( $ids );
	CommunityKit_Activity_Audience_Column::refresh_limited();
}

// Paid groups of the test: ids no group has, so they read as deleted groups.
const TSD_PAID_GROUP = 987650;

bx_note_site();
$GLOBALS['tsd_start'] = gmdate( 'Y-m-d H:i:s' );
register_shutdown_function( 'tsd_clean' );
require_once ABSPATH . 'wp-admin/includes/admin.php';
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
// WP-CLI sees every post; the test asks as a page does.
add_filter( 'communitykit_audience_list_exempt', '__return_false' );

try {
	$tsd_state = (string) getenv( 'BX_STORED_DATA' );
	$tsd_bp    = bp_core_get_table_prefix();
	WP_CLI::log( '-- ' . $tsd_state );
	tsd_equals( 'without Pro' !== $tsd_state, class_exists( 'CommunityKit_Pro' ), 'Pro is there only where it should be' );
	tsd_equals( 'with Pro, its modules on' === $tsd_state, communitykit_is_module_active( 'sharing' ) && communitykit_is_module_active( 'moderation' ) && communitykit_is_module_active( 'hashtags' ), 'and its modules are on only where they should be' );

	$boss = tsd_user( 'boss', 'administrator' );
	$bob  = tsd_user( 'bob' );
	$ann  = tsd_user( 'ann' );
	$zed  = tsd_user( 'zed' );
	$open = tsd_post( 'open', $bob, 'Which milk?' );
	bp_activity_update_meta( $open, 'communitykit_poll', array( 'version' => 1, 'options' => array( array( 'id' => 'oat', 'label' => 'Oat drink' ), array( 'id' => 'soy', 'label' => 'Soy drink' ) ) ) );
	CommunityKit_Safety_Schema::maybe_install();
	$of_ann = tsd_seed( 'ann', $ann, $bob, $boss, $open );
	$of_zed = tsd_seed( 'zed', $zed, $bob, $boss, $open );
	CommunityKit_Activity_Audience_Column::refresh_limited();
	communitykit_waiting_setup(); // As bp_include does it on the next request.
	tsd_equals( '2', (string) bp_activity_get_meta( $open, 'communitykit_share_count', true ), 'setup: the shared post has two shares, counted when they were saved' );

	WP_CLI::log( '1. Export' );
	tsd_as( $boss );
	$tsd_export = tsd_run( 'exporters', $ann );
	$tsd_keys   = array();
	$tsd_words  = array();
	$tsd_lines  = array();
	foreach ( $tsd_export as $items ) {
		foreach ( $items as $item ) {
			$tsd_keys[] = $item['group_id'] . ' ' . $item['item_id'];
			foreach ( $item['data'] as $line ) {
				$tsd_words[]                                    = (string) $line['value'];
				$tsd_lines[ $item['item_id'] ][ $line['name'] ] = (string) $line['value'];
				$tsd_lines[ $item['item_id'] ]['group']         = $item['group_label'];
			}
		}
	}
	tsd_equals( array(), array_values( array_diff_assoc( $tsd_keys, array_unique( $tsd_keys ) ) ), 'no item is there twice' );
	$tsd_all = implode( "\n", $tsd_words );
	foreach ( array( 'My words ann', 'My poll ann', 'Rye ann, Spelt ann', 'https://example.invalid/ann.gif', 'My waiting ann', 'My refused ann', 'Not here ann', 'My report ann', 'Please stop ann', 'Oat drink', 'Points note ann' ) as $tsd_text ) {
		tsd_equals( 1, substr_count( $tsd_all, $tsd_text ), 'exported once: ' . $tsd_text );
	}
	foreach ( array( 'zed', 'Their report', 'Their old report', 'Moderators only', 'Log ann', 'Stored boss' ) as $tsd_text ) {
		tsd_equals( 0, substr_count( $tsd_all, $tsd_text ), 'not exported: ' . $tsd_text );
	}
	$tsd_of   = function ( $id, $names ) use ( $tsd_lines ) {
		return array_intersect_key( $tsd_lines[ 'bp-activity-' . $id ] ?? array(), array_flip( $names ) );
	};
	$tsd_link = bp_activity_get_permalink( $open );
	tsd_equals( array( 'Shared post' => $tsd_link ), $tsd_of( $of_ann['share'], array( 'Shared post', 'State', 'Poll', 'GIF' ) ), 'the share says which post it is of' );
	tsd_equals( array( 'State' => 'Waiting for approval' ), $tsd_of( $of_ann['waiting'], array( 'State', 'Reason', 'Message', 'Who can see it' ) ), 'a post that waits says so' );
	tsd_equals( array( 'State' => 'Not approved', 'Reason' => 'Spam', 'Message' => 'Not here ann' ), $tsd_of( $of_ann['refused'], array( 'State', 'Reason', 'Message', 'Who can see it' ) ), 'a refused post says why' );
	$tsd_report = $tsd_lines[ 'communitykit-report-' . $of_ann['sent'] ] ?? array();
	tsd_equals( array( 'Post (' . $tsd_link . ')', 'Spam', 'My report ann', 'Reports' ), array( $tsd_report['Reported'] ?? '', $tsd_report['Reason'] ?? '', $tsd_report['Note'] ?? '', $tsd_report['group'] ?? '' ), 'the report: what, why, the note' );
	$tsd_paid = array_values( array_filter( $tsd_lines, function ( $item ) { return 'Paid groups' === $item['group']; } ) ); // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration, Generic.Functions.OpeningFunctionBraceKernighanRitchie, Generic.Formatting.DisallowMultipleStatements -- Short.
	tsd_equals( array( 2, 'Subscription', 'Has access', 'Purchase', 'Access ended; can still read', 'No end date' ), array( count( $tsd_paid ), $tsd_paid[0]['How they joined'] ?? '', $tsd_paid[0]['Access'] ?? '', $tsd_paid[1]['How they joined'] ?? '', $tsd_paid[1]['Access'] ?? '', $tsd_paid[1]['Access until'] ?? '' ), 'paid groups: how they joined and whether they still have access' );
	$tsd_vote = array_values( array_filter( $tsd_lines, function ( $item ) { return 'Poll votes' === $item['group']; } ) ); // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration, Generic.Functions.OpeningFunctionBraceKernighanRitchie, Generic.Formatting.DisallowMultipleStatements -- Short.
	tsd_equals( array( 1, 'Oat drink', $tsd_link ), array( count( $tsd_vote ), $tsd_vote[0]['Value'] ?? '', $tsd_vote[0]['Item'] ?? '' ), 'the vote: its poll and what was chosen' );

	$tsd_points = array_values( array_filter( $tsd_lines, function ( $item ) { return 'Points' === $item['group']; } ) ); // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration, Generic.Functions.OpeningFunctionBraceKernighanRitchie, Generic.Formatting.DisallowMultipleStatements -- Short.
	tsd_equals( array( 3, '5' ), array( count( $tsd_points ), $tsd_points[0]['Points of all time'] ?? '' ), 'points: the total and the member\'s own two rows, not the one they gave' );

	WP_CLI::log( '2. Erasure' );
	$tsd_done = tsd_run( 'erasers', $ann );
	tsd_equals( array( true, true ), array( $tsd_done['communitykit-moderation'][0]['items_removed'], $tsd_done['communitykit-moderation'][0]['items_retained'] ), 'reports: taken out of them, and said that they stay' );
	tsd_equals( array( 0, 1 ), array( tsd_count( 'communitykit_reports', array( 'reporter_id' => $ann ) ), tsd_count( 'communitykit_reports', array( 'id' => $of_ann['sent'], 'reporter_id' => 0, 'note' => '', 'status' => 'open' ) ) ), 'the report is open without name and note' );
	tsd_equals( 0, tsd_count( 'bp_notifications', array( 'user_id' => $ann, 'component_action' => 'moderation_reviewed' ) ), '"we reviewed your report" is gone' );
	tsd_equals( 1, tsd_count( 'communitykit_reports', array( 'id' => $of_ann['about'], 'object_author' => $ann, 'note' => 'Their report ann', 'status' => 'open' ) ), 'a report about the member stays the moderators\'' );
	tsd_equals( array( 0, 1 ), array( tsd_count( 'bp_activity', array( 'id' => $of_ann['share'] ) ), tsd_count( 'bp_activity', array( 'id' => $open ) ) ), 'the share is gone, the shared post is not' );
	tsd_equals( '1', (string) bp_activity_get_meta( $open, 'communitykit_share_count', true ), 'which has one share less' );
	tsd_equals( array( 0, 0 ), array( tsd_count( 'communitykit_hashtags', array( 'activity_id' => $of_ann['share'] ) ), tsd_count( 'bp_notifications', array( 'component_action' => 'share', 'item_id' => $of_ann['share'] ) ) ), 'the share\'s hashtags and notification went along' );
	tsd_equals( array( 'spam', '' ), array( communitykit_refused_details( $of_ann['refused'] )['reason'] ?? null, communitykit_refused_details( $of_ann['refused'] )['message'] ?? null ), 'the moderator\'s message about a refused post is gone' );
	tsd_equals( array( 1, 1 ), array( tsd_count( 'bp_activity', array( 'id' => $of_ann['refused'], 'privacy' => 'waiting' ) ), tsd_count( 'bp_activity', array( 'id' => $of_ann['waiting'], 'privacy' => 'waiting' ) ) ), 'both posts stay hidden' );
	tsd_equals( 0, tsd_count( 'communitykit_content_relations', array( 'user_id' => $ann ) ), 'the vote is gone' );
	tsd_equals( array( 0, 0 ), array( tsd_count( 'communitykit_member_actions', array( 'user_id' => $ann ) ), tsd_count( 'communitykit_moderation_log', array( 'user_id' => $ann ) ) ), 'the warning and the log do not name the member' );
	tsd_equals( array( true, 0, 0, '' ), array( $tsd_done['communitykit-points'][0]['items_removed'], tsd_count( 'communitykit_points', array( 'user_id' => $ann ) ), tsd_count( 'communitykit_points', array( 'item_id' => $ann ) ), (string) get_user_meta( $ann, 'communitykit_points_total', true ) ), 'points: the rows and total are gone, and the member is no longer named in the like they gave' );
	tsd_equals( 1, tsd_count( 'communitykit_points', array( 'user_id' => $bob, 'item_id' => 0, 'action' => 'like' ) ), 'the other member keeps the point' );
	tsd_equals( array( true, 0, 2 ), array( $tsd_done['communitykit-paid-groups'][0]['items_removed'], tsd_count( 'communitykit_paid_members', array( 'user_id' => $ann ) ), tsd_count( 'communitykit_paid_members', array( 'user_id' => $zed ) ) ), 'paid groups: the member\'s lines are gone, another\'s are not' );
	$tsd_again = tsd_run( 'erasers', $ann );
	foreach ( array( 'communitykit-moderation', 'communitykit-sharing', 'communitykit-approval', 'communitykit-safety', 'communitykit-paid-groups' ) as $tsd_key ) {
		tsd_equals( array( 1, false ), array( count( $tsd_again[ $tsd_key ] ), $tsd_again[ $tsd_key ][0]['items_removed'] ), 'a second time there is nothing: ' . $tsd_key );
	}
	$tsd_left = wp_json_encode( tsd_run( 'exporters', $ann ) );
	foreach ( array( 'My report ann', 'My words ann', 'Not here ann', 'Please stop ann', 'Oat drink', 'Points note ann' ) as $tsd_text ) {
		tsd_equals( false, strpos( (string) $tsd_left, $tsd_text ), 'not in an export any more: ' . $tsd_text );
	}

	WP_CLI::log( '3. A deleted account' );
	tsd_equals( array( 1, 1, 1, 1 ), array( tsd_count( 'communitykit_reports', array( 'reporter_id' => $zed ) ), tsd_count( 'communitykit_content_relations', array( 'user_id' => $zed ) ), tsd_count( 'communitykit_member_actions', array( 'user_id' => $zed ) ), tsd_count( 'bp_notifications', array( 'component_action' => 'share', 'item_id' => $of_zed['share'] ) ) ), 'setup: erasing one member touched no other' );
	$wpdb->insert( $tsd_bp . 'communitykit_paid_members', array( 'group_id' => TSD_PAID_GROUP + 1, 'user_id' => $bob, 'state' => 'active', 'source' => 'manual' ) );
	communitykit_stored_paid_group_deleted( TSD_PAID_GROUP + 1 );
	tsd_equals( array( 0, 1 ), array( tsd_count( 'communitykit_paid_members', array( 'group_id' => TSD_PAID_GROUP + 1 ) ), tsd_count( 'communitykit_paid_members', array( 'group_id' => TSD_PAID_GROUP, 'user_id' => $zed ) ) ), 'a deleted group: its paid lines go, another group\'s stay' );
	wp_delete_user( $zed );
	tsd_equals( 0, tsd_count( 'communitykit_paid_members', array( 'user_id' => $zed ) ), 'paid groups: gone with the account' );
	tsd_equals( 0, tsd_count( 'bp_activity', array( 'user_id' => $zed ) ), 'posts: gone, also what waited and was refused' );
	tsd_equals( '', (string) bp_activity_get_meta( $open, 'communitykit_share_count', true ), 'the shared post has no shares' );
	tsd_equals( array( 0, 0 ), array( tsd_count( 'communitykit_hashtags', array( 'activity_id' => $of_zed['poll'] ) ), tsd_count( 'communitykit_hashtags', array( 'activity_id' => $of_zed['share'] ) ) ), 'hashtags: gone' );
	tsd_equals( 0, tsd_count( 'communitykit_content_relations', array( 'user_id' => $zed ) ), 'votes: gone' );
	tsd_equals( array( 0, 0 ), array( tsd_count( 'communitykit_reports', array( 'reporter_id' => $zed ) ), tsd_count( 'communitykit_reports', array( 'id' => $of_zed['sent'] ) ) ), 'reports the member sent: gone' );
	tsd_equals( 1, tsd_count( 'communitykit_reports', array( 'id' => $of_zed['about'], 'status' => 'resolved', 'handled_by' => 0, 'handled_action' => 'deleted' ) ), 'an open report about a post of theirs: closed, because the post is gone' );
	tsd_equals( 1, tsd_count( 'communitykit_reports', array( 'id' => $of_zed['handled'], 'status' => 'dismissed', 'handled_action' => 'dismiss' ) ), 'a handled one: as it was' );
	tsd_equals( 1, tsd_count( 'communitykit_reports', array( 'id' => $of_ann['about'], 'status' => 'open' ) ), 'another member\'s: as it was' );
	tsd_equals( array( 0, 0 ), array( tsd_count( 'bp_notifications', array( 'secondary_item_id' => $zed, 'component_name' => 'communitykit' ) ), tsd_count( 'bp_notifications', array( 'component_action' => 'moderation_report', 'item_id' => $of_zed['about'] ) ) ), 'notifications about them: gone' );
	tsd_equals( 1, tsd_count( 'bp_notifications', array( 'component_action' => 'moderation_report', 'item_id' => $of_ann['about'] ) ), 'those about another member\'s post: not' );
	tsd_equals( array( 0, 0 ), array( tsd_count( 'communitykit_member_actions', array( 'user_id' => $zed ) ), tsd_count( 'communitykit_moderation_log', array( 'user_id' => $zed ) ) ), 'the warning and the log do not name them' );
	tsd_equals( array( 0, 0 ), array( tsd_count( 'communitykit_points', array( 'user_id' => $zed ) ), tsd_count( 'communitykit_points', array( 'item_id' => $zed ) ) ), 'points: gone, and not named in others\' rows' );
	tsd_equals( array(), $wpdb->get_col( $wpdb->prepare( 'SELECT meta_key FROM %i WHERE user_id = %d', $wpdb->usermeta, $zed ) ), 'nothing is left of the account' );

	// A thing of another plugin (MediaKit's files), which says itself that it is gone.
	$tsd_table = bp_core_get_table_prefix() . 'communitykit_reports';
	foreach ( array( 901, 902 ) as $tsd_file ) {
		$wpdb->insert( $tsd_table, array( 'reporter_id' => $ann, 'object_type' => 'tsd_file', 'object_id' => $tsd_file, 'reason' => 'spam', 'note' => '', 'status' => 'open', 'handled_note' => '', 'date_recorded' => '2026-01-02 03:04:05', 'date_updated' => '2026-01-02 03:04:05' ) );
	}
	communitykit_moderation_thing_gone( 'tsd_file', 901 );
	tsd_equals( array( 1, 1 ), array( tsd_count( 'communitykit_reports', array( 'object_type' => 'tsd_file', 'object_id' => 901, 'status' => 'resolved', 'handled_action' => 'deleted' ) ), tsd_count( 'communitykit_reports', array( 'object_type' => 'tsd_file', 'object_id' => 902, 'status' => 'open' ) ) ), 'another plugin\'s deleted thing: its report is closed, the other stays open' );
	$wpdb->delete( $tsd_table, array( 'object_type' => 'tsd_file' ) );

	WP_CLI::log( '4. A site that never had Pro' );
	$tsd_schemas = array( get_option( 'communitykit_moderation_schema' ), get_option( 'communitykit_hashtags_schema' ), get_option( 'communitykit_points_schema' ), get_option( 'communitykit_paid_groups_schema' ) );
	delete_option( 'communitykit_moderation_schema' );
	delete_option( 'communitykit_hashtags_schema' );
	delete_option( 'communitykit_points_schema' );
	delete_option( 'communitykit_paid_groups_schema' );
	$tsd_asked = array();
	$tsd_watch = function ( $sql ) use ( &$tsd_asked ) {
		if ( preg_match( '/communitykit_(reports|hashtags|points|paid_members)\b/', $sql ) ) {
			$tsd_asked[] = $sql;
		}
		return $sql;
	};
	add_filter( 'query', $tsd_watch );
	$tsd_none = array( communitykit_stored_reports_export( get_userdata( $bob )->user_email ), communitykit_stored_reports_erase( get_userdata( $bob )->user_email )['done'] );
	communitykit_stored_reports_user_deleted( $bob );
	communitykit_stored_reports_activities_deleted( array( $open ) );
	communitykit_stored_posts_ids_deleted( array( 0 ) );
	$tsd_none[] = communitykit_stored_points_export( get_userdata( $bob )->user_email );
	communitykit_stored_points_user_deleted( $bob );
	$tsd_none[] = communitykit_stored_paid_export( get_userdata( $bob )->user_email );
	$tsd_none[] = communitykit_stored_paid_erase( get_userdata( $bob )->user_email )['items_removed'];
	communitykit_stored_paid_user_deleted( $bob );
	communitykit_stored_paid_group_deleted( TSD_PAID_GROUP );
	remove_filter( 'query', $tsd_watch );
	update_option( 'communitykit_moderation_schema', $tsd_schemas[0] );
	update_option( 'communitykit_hashtags_schema', $tsd_schemas[1] );
	update_option( 'communitykit_points_schema', $tsd_schemas[2] );
	update_option( 'communitykit_paid_groups_schema', $tsd_schemas[3] );
	tsd_equals( array( array( array( 'data' => array(), 'done' => true ), true, array( 'data' => array(), 'done' => true ), array( 'data' => array(), 'done' => true ), false ), array() ), array( $tsd_none, $tsd_asked ), 'nothing asks for the tables of Pro' );
} catch ( Throwable $e ) {
	$tsd_failures[] = 'exception';
	WP_CLI::line( 'FAIL: ' . get_class( $e ) . ': ' . $e->getMessage() . ' in ' . basename( $e->getFile() ) . ':' . $e->getLine() );
}

tsd_clean();

if ( $tsd_failures ) {
	WP_CLI::error( count( $tsd_failures ) . ' of ' . ( count( $tsd_failures ) + $tsd_passes ) . ' checks failed.' );
}
WP_CLI::success( $tsd_passes . ' checks passed.' );
