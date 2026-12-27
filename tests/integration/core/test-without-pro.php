<?php
/**
 * Integration test of a site that had the modules of CommunityKit Pro on and
 * runs without Pro now (docs/pro.md): it keeps every setting of theirs, also
 * after every settings page was saved; what waited for approval or was refused
 * stays hidden, cannot be answered, liked, saved or edited, and a save does not
 * publish it; a suspension holds, nobody is newly suspended, and an
 * administrator lifts it; a limited post stays limited; no unread notification
 * of a Pro module shows; and the settings page, and only that, names them.
 *
 * Run through tests/integration/run.sh (wp eval-file). Runs itself in a new
 * process without CommunityKit Pro, so it may be active. Creates its own
 * members and posts and deletes them; puts the settings back.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Looks at the rows, and stores what Pro would have stored.
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short argument arrays.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once __DIR__ . '/../leave-nothing.php';
require_once __DIR__ . '/../fixtures/member-actions.php';

if ( ! getenv( 'BX_WITHOUT_PRO' ) ) {
	bx_note_site();
	$twp_settings = get_option( 'communitykit_settings', null );
	// What a site with all of them on has stored, in the values its owner chose.
	$twp_stored = array(
		'moderation'              => true,
		'moderation_reasons'      => "spam | Spam\nrude | Rude words",
		'moderation_roles'        => 'editor',
		'moderation_contact_line' => 'Write to the team.',
		'suspensions_enabled'     => true,
		'log_retention'           => '90',
		'posting_rules'           => true,
		'approval_enabled'        => true,
		'approval_who'            => 'all',
		'limit_posts_day'         => 7,
		'feature_roles'           => true,
		'hashtags'                => true,
		'hashtags_max'            => 4,
		'polls'                   => true,
		'polls_max_options'       => 6,
		'gifs'                    => true,
		'gifs_api_key'            => 'a-key-of-the-owner',
		'rich_text'               => true,
		'rich_text_hint'          => false,
		'sharing'                 => true,
		'trending'                => true,
		'trending_window'         => '30d',
		'points'                  => true,
		'points_like'             => 2,
		'paid_groups'             => true,
	);
	update_option( 'communitykit_settings', array_merge( (array) $twp_settings, array( 'audience' => true, 'bookmarks' => true, 'pinned_posts' => true, 'edit_activity' => true, 'delete_data' => false ), $twp_stored ) );
	putenv( 'BX_WITHOUT_PRO=' . wp_json_encode( $twp_stored ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Only for the child process below.
	$twp_child = WP_CLI::runcommand( '--skip-plugins=communitykit-pro eval-file ' . escapeshellarg( __FILE__ ), array( 'launch' => true, 'exit_error' => false, 'return' => 'all' ) );
	if ( null === $twp_settings ) {
		delete_option( 'communitykit_settings' );
	} else {
		update_option( 'communitykit_settings', $twp_settings );
	}
	bx_put_site_back();
	echo $twp_child->stdout; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
	if ( $twp_child->stderr ) {
		fwrite( STDERR, $twp_child->stderr . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	}
	if ( 0 !== (int) $twp_child->return_code ) {
		WP_CLI::error( 'Without Pro: failed.' );
	}
	exit( 0 );
}

global $twp_failures, $twp_passes, $twp_users, $twp_posts, $wpdb;
$twp_failures = array();
$twp_passes   = 0;
$twp_users    = array();
$twp_posts    = array();

/**
 * Asserts equality.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What.
 */
function twp_equals( $expected, $actual, $message ) {
	global $twp_failures, $twp_passes;
	if ( $expected === $actual ) {
		++$twp_passes;
		return;
	}
	$twp_failures[] = $message;
	WP_CLI::line( 'FAIL: ' . $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . substr( (string) wp_json_encode( $actual ), 0, 400 ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Short name.
 * @param string $role Role.
 * @return int
 */
function twp_user( $name, $role = 'subscriber' ) {
	global $twp_users;
	$login = 'bcxnopro' . $name;
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		bx_delete_old_member( $old->ID );
	}
	$id          = (int) wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.invalid', 'display_name' => 'Nopro ' . $name, 'role' => $role ) );
	$twp_users[] = $id;
	bp_update_user_last_activity( $id );

	return $id;
}

/**
 * Acts as a member.
 *
 * @param int $user_id Member, 0 for a visitor.
 */
function twp_as( $user_id ) {
	wp_set_current_user( $user_id );
	$GLOBALS['bp']->loggedin_user->id             = $user_id;
	$GLOBALS['bp']->loggedin_user->is_super_admin = user_can( $user_id, 'manage_options' );
	communitykit_visibility_flush_members();
}

/**
 * The column `privacy` and hide_sitewide of a post.
 *
 * @param int $id Post.
 * @return array{0: string, 1: int}
 */
function twp_row( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT privacy, hide_sitewide FROM %i WHERE id = %d', CommunityKit_Activity_Audience_Column::table(), $id ) );

	return array( $row ? (string) $row->privacy : '', $row ? (int) $row->hide_sitewide : -1 );
}

/**
 * Which of the test's posts a member finds in the stream.
 *
 * @param int $user_id Member, 0 for a visitor.
 * @return string[] Names.
 */
function twp_stream( $user_id ) {
	global $twp_posts;
	twp_as( $user_id );
	$got = bp_activity_get( array( 'in' => array_values( $twp_posts ), 'show_hidden' => true, 'per_page' => 50 ) );

	return array_keys( array_intersect( $twp_posts, array_map( 'intval', wp_list_pluck( $got['activities'], 'id' ) ) ) );
}

/**
 * The settings page for an address.
 *
 * @param string $tab ?tab=.
 * @return string HTML.
 */
function twp_page( $tab = 'general' ) {
	$_GET['tab'] = $tab;
	ob_start();
	CommunityKit_Settings::render();
	unset( $_GET['tab'] );

	return (string) ob_get_clean();
}

/**
 * Deletes what the test made.
 */
function twp_clean() {
	global $twp_users, $twp_posts;
	twp_as( 0 );
	foreach ( $twp_posts as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	$ids = $twp_users;
	foreach ( $ids as $id ) {
		bx_delete_old_member( $id );
	}
	$twp_posts = array();
	$twp_users = array();
	if ( $ids ) {
		bx_put_site_back( $ids );
		CommunityKit_Activity_Audience_Column::refresh_limited();
	}
}

bx_note_site();
register_shutdown_function( 'twp_clean' );
require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once COMMUNITYKIT_DIR . 'includes/class-communitykit-settings.php';
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
// WP-CLI sees every post; the test asks as a page does.
add_filter( 'communitykit_audience_list_exempt', '__return_false' );

try {
	$twp_stored = json_decode( (string) getenv( 'BX_WITHOUT_PRO' ), true );
	$twp_pro    = array_keys( communitykit_pro_modules() );

	WP_CLI::log( '1. Nothing of Pro runs' );
	twp_equals( false, class_exists( 'CommunityKit_Pro' ), 'Pro is not loaded' );
	twp_equals( 11, count( $twp_pro ), 'eleven modules are in Pro' );
	twp_equals( $twp_pro, communitykit_pro_modules_missing(), 'all of them are missing' );
	twp_equals( $twp_pro, communitykit_pro_modules_stopped(), 'all of them were on' );
	twp_equals( $twp_pro, array_keys( communitykit_pro_module_texts() ), 'each has a name and a sentence' );
	foreach ( $twp_pro as $twp_id ) {
		twp_equals( false, communitykit_is_module_active( $twp_id ), $twp_id . ' is not active' );
	}

	WP_CLI::log( '2. The settings page' );
	$boss = twp_user( 'boss', 'administrator' );
	twp_as( $boss );
	$twp_html = twp_page();
	twp_equals( $twp_pro, preg_match_all( '/data-pro-module="([a-z_]+)"/', $twp_html, $twp_found ) ? $twp_found[1] : array(), 'Features names each of them' );
	foreach ( $twp_pro as $twp_id ) {
		twp_equals( false, strpos( $twp_html, 'name="communitykit_settings[' . $twp_id . ']"' ), $twp_id . ': no switch' );
	}
	twp_equals( count( $twp_pro ), preg_match_all( '#data-pro-module="[a-z_]+">\s*<div>\s*<h4>[^<]+ <span class="communitykit-admin-badge communitykit-admin-badge-pro">Pro</span></h4>#', $twp_html ), 'each with "Pro" after its name' );
	twp_equals( array( count( $twp_pro ), 16 ), array( substr_count( $twp_html, 'communitykit-admin-badge-pro"' ), substr_count( $twp_html, 'communitykit-admin-badge-free"' ) ), 'and nowhere else, also not in the menu; the sixteen say "Free"' );
	twp_equals( 1, substr_count( $twp_html, 'id="communitykit-admin-pro-stopped"' ), 'and says which of them were on' );
	twp_equals( count( $twp_pro ), substr_count( $twp_html, 'Was switched on here. Its settings and data are kept.' ), 'at each of them too' );
	twp_equals( 1, substr_count( twp_page( 'polls' ), 'id="communitykit-admin-pro-stopped"' ), 'the old address of the page of Polls opens Features, which says it' );
	// The address of a module that is off opens Features: only those that are on have their page.
	foreach ( array_merge( array_keys( array_merge( ...array_values( CommunityKit_Settings::menu() ) ) ), array( 'tools' ) ) as $twp_tab ) {
		twp_equals( false, strpos( twp_page( $twp_tab ), 'CommunityKit Pro' ), 'no word of Pro on ' . $twp_tab );
	}
	ob_start();
	do_action( 'admin_notices' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's.
	twp_equals( false, strpos( (string) ob_get_clean(), 'Extras Pro' ), 'nor in a notice on other screens' );

	WP_CLI::log( '3. Saving every page keeps the settings of Pro' );
	$twp_before = get_option( 'communitykit_settings' );
	$twp_pro    = array_intersect_key( $twp_before, $twp_stored );
	twp_equals( count( $twp_stored ), count( $twp_pro ), 'setup: they are stored' );
	foreach ( array_keys( CommunityKit_Settings::tabs() ) as $twp_tab ) {
		// What options.php does with the form of that page, with nothing ticked.
		update_option( 'communitykit_settings', CommunityKit_Settings::sanitize( array( '_tab' => $twp_tab ) ) );
		twp_equals( $twp_pro, array_intersect_key( get_option( 'communitykit_settings' ), $twp_stored ), 'saved: ' . $twp_tab );
	}
	twp_equals( false, get_option( 'communitykit_settings' )['bookmarks'], 'and the save itself counted' );
	// A form that was sent with a Pro field in it (an open tab from before).
	update_option( 'communitykit_settings', CommunityKit_Settings::sanitize( array( '_tab' => 'general', 'polls' => '0', 'gifs_api_key' => 'other' ) ) );
	twp_equals( $twp_pro, array_intersect_key( get_option( 'communitykit_settings' ), $twp_stored ), 'a Pro field in a form changes nothing' );
	update_option( 'communitykit_settings', $twp_before );

	WP_CLI::log( '4. What waits, what was refused, what is limited' );
	$ann = twp_user( 'ann' );
	$bob = twp_user( 'bob' );
	$eve = twp_user( 'eve', 'editor' );
	twp_as( $ann );
	foreach ( array( 'open', 'waiting', 'refused', 'limited', 'reply' ) as $twp_name ) {
		$twp_posts[ $twp_name ] = 'reply' === $twp_name
			? (int) bp_activity_new_comment( array( 'user_id' => $ann, 'content' => 'Nopro reply', 'activity_id' => $twp_posts['open'], 'parent_id' => $twp_posts['open'] ) )
			: (int) bp_activity_post_update( array( 'user_id' => $ann, 'content' => 'Nopro ' . $twp_name ) );
	}
	foreach ( array( 'waiting' => 'waiting', 'refused' => 'waiting', 'reply' => 'waiting', 'limited' => 'onlyme' ) as $twp_name => $twp_level ) {
		$wpdb->update( CommunityKit_Activity_Audience_Column::table(), array( 'privacy' => $twp_level, 'hide_sitewide' => 1 ), array( 'id' => $twp_posts[ $twp_name ] ) );
		wp_cache_delete( $twp_posts[ $twp_name ], 'bp_activity' );
	}
	foreach ( array( 'waiting', 'reply' ) as $twp_name ) {
		bp_activity_update_meta( $twp_posts[ $twp_name ], COMMUNITYKIT_WAITING_META, array( 'audience' => 'public', 'why' => 'member', 'hidden' => false, 'edited' => 0 ) );
	}
	bp_activity_update_meta( $twp_posts['refused'], COMMUNITYKIT_REFUSED_META, array( 'reason' => 'spam', 'by' => $boss, 'time' => time() ) );
	CommunityKit_Activity_Audience_Column::refresh_limited();
	communitykit_waiting_setup(); // As bp_include does it on the next request.
	wp_cache_flush();

	twp_equals( true, communitykit_activity_audience_enforced(), 'who may see a post is still checked' );
	twp_equals( false, communitykit_approval_enabled(), 'nothing new waits' );
	$twp_sees = array( 'a visitor' => 0, 'another member' => $bob, 'an editor' => $eve );
	foreach ( $twp_sees as $twp_who => $twp_id ) {
		twp_equals( array( 'open' ), twp_stream( $twp_id ), $twp_who . ' finds the open post only' );
		foreach ( array( 'waiting', 'refused', 'limited', 'reply' ) as $twp_name ) {
			twp_equals( false, communitykit_user_can_see_activity( new BP_Activity_Activity( $twp_posts[ $twp_name ] ), $twp_id ), $twp_who . ' cannot see: ' . $twp_name );
		}
	}
	twp_equals( true, communitykit_user_can_see_activity( new BP_Activity_Activity( $twp_posts['waiting'] ), $ann ), 'its author sees what waits' );
	twp_equals( 2, communitykit_pro_waiting_posts(), 'the settings page counts what waits, not what was refused' );
	twp_as( $boss );
	twp_equals( 1, substr_count( twp_page(), '2 posts and replies wait for approval. They stay hidden' ), 'and says so' );

	foreach ( array( 'waiting', 'refused' ) as $twp_name ) {
		foreach ( array( 'its author' => $ann, 'an administrator' => $boss ) as $twp_who => $twp_id ) {
			twp_as( $twp_id );
			$twp_about = $twp_name . ', ' . $twp_who . ': ';
			$twp_reply = bp_activity_new_comment( array( 'user_id' => $twp_id, 'content' => 'Nopro answer', 'activity_id' => $twp_posts[ $twp_name ], 'parent_id' => $twp_posts[ $twp_name ] ) );
			twp_equals( false, is_int( $twp_reply ) && $twp_reply > 0, $twp_about . 'no reply' );
			bp_activity_add_user_favorite( $twp_posts[ $twp_name ], $twp_id );
			twp_equals( false, in_array( $twp_posts[ $twp_name ], (array) bp_activity_get_user_favorites( $twp_id ), false ), $twp_about . 'no like' ); // phpcs:ignore WordPress.PHP.StrictInArray.FoundNonStrictFalse -- BuddyPress stores either.
			twp_equals( false, communitykit_bookmarks_can_save( new BP_Activity_Activity( $twp_posts[ $twp_name ] ), $twp_id ), $twp_about . 'not saved' );
			twp_equals( false, true === communitykit_pinned_posts_can_pin( new BP_Activity_Activity( $twp_posts[ $twp_name ] ), $twp_id, 'site' ), $twp_about . 'not pinned' );
		}
		twp_as( $ann );
		twp_equals( false, communitykit_edit_activity_user_can( new BP_Activity_Activity( $twp_posts[ $twp_name ] ), $ann ) && 'refused' === $twp_name, $twp_name . ': what was refused is not edited' );

		// Any save of the row by anybody's code, also one that wants it visible.
		twp_as( $boss );
		$twp_item                = new BP_Activity_Activity( $twp_posts[ $twp_name ] );
		$twp_item->content       = 'Nopro saved again';
		$twp_item->hide_sitewide = 0;
		$twp_item->save();
		twp_equals( array( 'waiting', 1 ), twp_row( $twp_posts[ $twp_name ] ), $twp_name . ': a save does not publish it' );
	}
	twp_equals( array( 'onlyme', 1 ), twp_row( $twp_posts['limited'] ), 'the limited post is as limited as it was' );
	wp_cache_flush();
	twp_equals( array( 'open' ), twp_stream( $bob ), 'after all that another member still finds the open post only' );
	twp_as( $bob );
	$twp_id           = (int) bp_activity_post_update( array( 'user_id' => $bob, 'content' => 'Nopro new' ) );
	$twp_posts['new'] = $twp_id;
	twp_equals( array( 'public', 0 ), twp_row( $twp_id ), 'a new post is public at once: approval is Pro\'s' );

	WP_CLI::log( '4b. Publish all, on Tools' );
	twp_equals( true, (bool) communitykit_publish_waiting_offered(), 'Tools offers to publish what waits' );
	twp_as( $boss );
	twp_equals( 1, substr_count( twp_page( 'tools' ), 'id="communitykit-publish-waiting-button"' ), 'with its button' );
	twp_as( $bob );
	$twp_refused = communitykit_publish_waiting();
	twp_equals( 'communitykit_act_cap', is_wp_error( $twp_refused ) ? $twp_refused->get_error_code() : $twp_refused, 'a member cannot' );
	twp_as( $boss );
	$twp_approved = array();
	$twp_hook     = static function ( $id, $by ) use ( &$twp_approved ) {
		$twp_approved[] = array( (int) $id, (int) $by );
	};
	add_action( 'communitykit_post_approved', $twp_hook, 10, 2 );
	$twp_done = communitykit_publish_waiting();
	remove_action( 'communitykit_post_approved', $twp_hook, 10 );
	twp_equals(
		array(
			'published' => 2,
			'failed'    => 0,
			'left'      => 0,
		),
		$twp_done,
		'an administrator publishes the post and the reply that waited'
	);
	twp_equals( array( array( $twp_posts['waiting'], $boss ), array( $twp_posts['reply'], $boss ) ), $twp_approved, 'each as if a moderator approved it, the oldest first' );
	wp_cache_flush();
	twp_equals( array( 'public', 0 ), twp_row( $twp_posts['waiting'] ), 'the post is public, as its author chose' );
	twp_equals( array( 'public', 0 ), twp_row( $twp_posts['reply'] ), 'and so is the reply' );
	twp_equals( array( 'waiting', 1 ), twp_row( $twp_posts['refused'] ), 'what a moderator refused stays with its author' );
	twp_equals( true, communitykit_user_can_see_activity( new BP_Activity_Activity( $twp_posts['waiting'] ), $bob ), 'another member sees the post now' );
	twp_equals( false, (bool) communitykit_publish_waiting_offered(), 'and Tools has nothing left to publish' );
	twp_equals( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE event = %s AND object_id = %d AND actor_id = %d', CommunityKit_Safety_Schema::log_table(), 'post_approved', $twp_posts['waiting'], $boss ) ), 'the log says who published it' );

	WP_CLI::log( '5. A suspension' );
	$until = time() + WEEK_IN_SECONDS;
	$twp_s = bx_add_member_action( array( 'user_id' => $bob, 'kind' => CommunityKit_Member_Actions::SUSPENSION, 'reason' => 'rude', 'message' => 'A week', 'created_by' => $boss, 'date_end' => gmdate( 'Y-m-d H:i:s', $until ) ) );
	communitykit_sync_suspension( $bob, $boss );
	twp_equals( true, communitykit_is_suspended( $bob ), 'holds' );
	twp_as( $bob );
	twp_equals( false, is_int( bp_activity_post_update( array( 'user_id' => $bob, 'content' => 'Nopro no', 'error_type' => 'wp_error' ) ) ), 'the member cannot post' );
	twp_equals( false, false === strpos( communitykit_suspension_sentence( $bob ), 'suspended until' ), 'and is told until when' );
	twp_equals( 'Rude words', communitykit_safety_reason_label( 'rude' ), 'the reason the owner wrote has its words' );
	$twp_code = static function ( $result ) {
		return is_wp_error( $result ) ? $result->get_error_code() : $result;
	};
	twp_as( $eve );
	twp_equals( 'communitykit_act_cap', $twp_code( communitykit_lift_suspension( $bob ) ), 'an editor, who moderated with Pro, does not' );
	twp_as( $boss );
	twp_equals( array( false, false ), array( function_exists( 'communitykit_suspend_member' ), function_exists( 'communitykit_warn_member' ) ), 'nobody is newly suspended or warned: that code is Pro\'s' );
	twp_equals( 1, substr_count( twp_page(), '1 member is suspended' ), 'the settings page says that one runs' );
	twp_equals( true, communitykit_lift_suspension( $bob ), 'an administrator lifts it' );
	twp_equals( false, communitykit_is_suspended( $bob ), 'and it is over' );
	$twp_row = CommunityKit_Member_Actions::get( $twp_s );
	twp_equals( $boss, (int) ( $twp_row->lifted_by ?? 0 ), 'who lifted it is kept' );
	bx_add_member_action( array( 'user_id' => $bob, 'kind' => CommunityKit_Member_Actions::SUSPENSION, 'reason' => 'rude', 'message' => 'Short', 'created_by' => $boss, 'date_end' => gmdate( 'Y-m-d H:i:s', time() - 5 ) ) );
	communitykit_sync_suspension( $bob, $boss );
	twp_equals( false, communitykit_is_suspended( $bob ), 'one that is over ends by itself' );

	WP_CLI::log( '6. The log, notifications, uninstall' );
	$twp_line = array( 'actor_id' => $boss, 'event' => 'suspended', 'user_id' => $bob, 'date_recorded' => '2020-01-01 00:00:00' );
	$wpdb->insert( CommunityKit_Safety_Schema::log_table(), $twp_line );
	do_action( 'communitykit_log_cleanup' ); // The cron event, run by hand: nothing here deletes.
	twp_equals( false, function_exists( 'communitykit_moderation_log_cleanup' ), 'old lines of the log stay until Pro is back: the cleanup is Pro\'s' );
	twp_equals( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND event = %s', CommunityKit_Safety_Schema::log_table(), $bob, 'suspended' ) ), 'the line is there' );
	twp_equals( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND event = %s AND actor_id = %d', CommunityKit_Safety_Schema::log_table(), $bob, 'suspension_lifted', $boss ) ), 'without Pro the log still records who lifted a suspension' );
	$twp_note = bp_notifications_add_notification( array( 'user_id' => $ann, 'item_id' => $twp_posts['open'], 'secondary_item_id' => $bob, 'component_name' => 'communitykit', 'component_action' => 'communitykit_shared' ) );
	twp_equals( true, (bool) $twp_note, 'setup: an unread notification of Sharing' );
	$twp_seen = BP_Notifications_Notification::get( array( 'user_id' => $ann, 'component_name' => bp_notifications_get_registered_components(), 'is_new' => 1 ) );
	twp_equals( array(), array_values( wp_list_filter( $twp_seen, array( 'component_action' => 'communitykit_shared' ) ) ), 'nobody is shown a notification that nothing can word' );
	twp_equals( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', buddypress()->notifications->table_name, $twp_note ) ), 'it stays stored' );
	foreach ( array( 'communitykit_feature_roles', 'communitykit_moderation_schema', 'communitykit_posting_rules_since' ) as $twp_name ) {
		twp_equals( true, in_array( $twp_name, communitykit_uninstall_options(), true ), 'deleting the plugin with its settings takes ' . $twp_name );
	}
} catch ( Throwable $e ) {
	$twp_failures[] = 'exception';
	WP_CLI::line( 'FAIL: ' . get_class( $e ) . ': ' . $e->getMessage() . ' in ' . basename( $e->getFile() ) . ':' . $e->getLine() );
}

twp_clean();

if ( $twp_failures ) {
	WP_CLI::error( count( $twp_failures ) . ' of ' . ( count( $twp_failures ) + $twp_passes ) . ' checks failed.' );
}
WP_CLI::success( 'Without Pro: ' . $twp_passes . ' checks passed.' );
