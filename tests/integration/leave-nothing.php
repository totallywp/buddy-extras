<?php
/**
 * What the tests of the safety tools leave besides the members, groups and
 * posts they delete themselves, and how it goes away:
 *
 * - a private message, an invitation and a notification to somebody else stay
 *   when BuddyPress deletes the member who sent them;
 * - an email of this plugin is installed, with its term, the first time it is
 *   sent;
 * - the first line of the moderation log schedules its daily cleanup, a
 *   published blog post schedules do_pings, and the first application password
 *   of a site sets an option;
 * - deleting a member who followed somebody forgets everybody's stored totals.
 *
 * A test calls bx_note_site() before it writes anything, and
 * bx_put_site_back() with the ids of its members after it deleted them, from
 * a function that also runs at shutdown. Only what belongs to those members,
 * or was not there when bx_note_site() ran, is removed.
 *
 * The two tables of the safety tools stay when a test was the first to need
 * them: the plugin makes them at first use and an empty table does no harm,
 * while dropping one could take what the site wrote in the meantime.
 * bx_note_site() says so when it happens.
 *
 * See what a test leaves with site-state.php (AGENTS.md, "Checks").
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Helpers of test scripts run by wp eval-file, not plugin code.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Looks at and removes rows of the test.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

/**
 * The emails of this plugin on the site, and their terms.
 *
 * @return array{posts: int[], terms: int[]} Post ids (of any status), term ids.
 */
function bx_site_emails() {
	global $wpdb;
	$like = $wpdb->esc_like( 'buddy-extras-' ) . '%';

	return array(
		'posts' => array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT p.ID FROM %i p JOIN %i r ON r.object_id = p.ID JOIN %i x ON x.term_taxonomy_id = r.term_taxonomy_id JOIN %i t ON t.term_id = x.term_id WHERE p.post_type = %s AND x.taxonomy = %s AND t.slug LIKE %s', $wpdb->posts, $wpdb->term_relationships, $wpdb->term_taxonomy, $wpdb->terms, bp_get_email_post_type(), bp_get_email_tax_type(), $like ) ) ),
		'terms' => array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT t.term_id FROM %i t JOIN %i x ON x.term_id = t.term_id WHERE x.taxonomy = %s AND t.slug LIKE %s', $wpdb->terms, $wpdb->term_taxonomy, bp_get_email_tax_type(), $like ) ) ),
	);
}

/**
 * The stored totals of follows.
 *
 * @return object[] Rows: user_id, meta_key, meta_value.
 */
function bx_site_follow_totals() {
	global $wpdb;

	return $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, meta_key, meta_value FROM %i WHERE meta_key IN ( %s, %s )', $wpdb->usermeta, 'buddy_extras_following_count', 'buddy_extras_followers_count' ) );
}

/**
 * Notes what the site has before the test writes anything. The first call
 * counts.
 *
 * Also keeps WordPress's handler of fatal errors out: it runs first, prints
 * its page and ends the process, so a test's own shutdown function would never
 * run. PHP still reports the error, and WP-CLI still fails.
 */
function bx_note_site() {
	if ( ! defined( 'WP_SANDBOX_SCRAPING' ) ) {
		define( 'WP_SANDBOX_SCRAPING', true );
	}
	if ( isset( $GLOBALS['bx_site'] ) ) {
		return;
	}
	$GLOBALS['bx_site'] = array(
		'emails'   => bx_site_emails(),
		'totals'   => bx_site_follow_totals(),
		'password' => get_network_option( null, 'using_application_passwords', null ),
		'pings'    => wp_next_scheduled( 'do_pings' ),
		'cleanup'  => wp_next_scheduled( 'buddy_extras_log_cleanup' ),
	);
	if ( ! Buddy_Extras_Safety_Schema::exist() ) {
		WP_CLI::log( 'This site has no tables of the safety tools yet: they are made now, as at their first use, and stay.' );
	}
}

/**
 * Removes what members of a test left in BuddyPress's and WordPress's tables.
 * The members themselves are deleted before.
 *
 * @param int[] $user_ids Members of the test.
 */
function bx_forget_members( $user_ids ) {
	global $wpdb;
	$prefix = bp_core_get_table_prefix();
	foreach ( array_unique( array_filter( array_map( 'intval', $user_ids ) ) ) as $id ) {
		if ( bp_is_active( 'messages' ) ) {
			$threads = array_unique( array_merge( $wpdb->get_col( $wpdb->prepare( 'SELECT thread_id FROM %i WHERE user_id = %d', $prefix . 'bp_messages_recipients', $id ) ), $wpdb->get_col( $wpdb->prepare( 'SELECT thread_id FROM %i WHERE sender_id = %d', $prefix . 'bp_messages_messages', $id ) ) ) );
			foreach ( $threads as $thread ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE message_id IN ( SELECT id FROM %i WHERE thread_id = %d )', $prefix . 'bp_messages_meta', $prefix . 'bp_messages_messages', $thread ) );
				$wpdb->delete( $prefix . 'bp_messages_messages', array( 'thread_id' => $thread ) );
				$wpdb->delete( $prefix . 'bp_messages_recipients', array( 'thread_id' => $thread ) );
			}
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d OR inviter_id = %d', $prefix . 'bp_invitations', $id, $id ) );
		if ( bp_is_active( 'notifications' ) ) {
			// To the member, and from the member to somebody else.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d OR ( component_name = %s AND secondary_item_id = %d )', $prefix . 'bp_notifications', $id, 'buddy_extras', $id ) );
		}
		// bbPress counts for a member who is gone when their topic is deleted.
		if ( ! get_userdata( $id ) ) {
			$wpdb->delete( $wpdb->usermeta, array( 'user_id' => $id ) );
		}
	}
}

/**
 * Deletes a member an earlier run could not delete because it was killed,
 * with their groups, posts of every type, activity and lines of the safety
 * tools. An email of this plugin is the member's too when it was installed
 * while the test acted as them, and goes unless somebody changed it since.
 * The scheduled events of such a run stay: nothing tells whose they are.
 *
 * @param int $id Member.
 */
function bx_delete_old_member( $id ) {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/user.php';
	if ( bp_is_active( 'groups' ) ) {
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE creator_id = %d', buddypress()->groups->table_name, $id ) ) as $group_id ) {
			groups_delete_group( (int) $group_id );
		}
	}
	$emails = bx_site_emails()['posts'];
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT ID, post_type, post_date, post_modified FROM %i WHERE post_author = %d', $wpdb->posts, $id ) ) as $post ) {
		if ( bp_get_email_post_type() !== $post->post_type ) {
			wp_delete_post( (int) $post->ID, true );
		} elseif ( in_array( (int) $post->ID, $emails, true ) && $post->post_date === $post->post_modified ) {
			$terms = wp_get_object_terms( (int) $post->ID, bp_get_email_tax_type(), array( 'fields' => 'ids' ) );
			wp_delete_post( (int) $post->ID, true );
			foreach ( is_array( $terms ) ? $terms : array() as $term_id ) {
				if ( ! get_objects_in_term( $term_id, bp_get_email_tax_type() ) ) {
					wp_delete_term( $term_id, bp_get_email_tax_type() );
				}
			}
		}
	}
	if ( Buddy_Extras_Safety_Schema::exist() ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d OR created_by = %d', Buddy_Extras_Safety_Schema::actions_table(), $id, $id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d OR actor_id = %d', Buddy_Extras_Safety_Schema::log_table(), $id, $id ) );
	}
	bp_activity_delete( array( 'user_id' => $id ) );
	wp_delete_user( $id );
	bx_forget_members( array( $id ) );
}

/**
 * Puts the site back as bx_note_site() found it, after the test deleted its
 * members, groups and posts. May run twice.
 *
 * @param int[] $user_ids Members of the test.
 */
function bx_put_site_back( $user_ids = array() ) {
	bx_forget_members( $user_ids );
	if ( ! isset( $GLOBALS['bx_site'] ) ) {
		return;
	}
	$site = $GLOBALS['bx_site'];

	$emails = bx_site_emails();
	foreach ( array_diff( $emails['posts'], $site['emails']['posts'] ) as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( array_diff( $emails['terms'], $site['emails']['terms'] ) as $id ) {
		wp_delete_term( $id, bp_get_email_tax_type() );
	}

	if ( null === $site['password'] ) {
		delete_network_option( null, 'using_application_passwords' );
	}
	if ( ! $site['pings'] ) {
		wp_clear_scheduled_hook( 'do_pings' );
	}
	if ( wp_next_scheduled( 'buddy_extras_log_cleanup' ) !== $site['cleanup'] ) {
		wp_clear_scheduled_hook( 'buddy_extras_log_cleanup' );
		if ( $site['cleanup'] ) {
			wp_schedule_event( $site['cleanup'], 'daily', 'buddy_extras_log_cleanup' );
		}
	}

	foreach ( $site['totals'] as $row ) {
		if ( get_userdata( (int) $row->user_id ) && ! metadata_exists( 'user', (int) $row->user_id, $row->meta_key ) ) {
			add_user_meta( (int) $row->user_id, $row->meta_key, $row->meta_value, true );
		}
	}
}
