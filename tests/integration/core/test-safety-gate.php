<?php
/**
 * Integration test of what a suspension stops (includes/core/safety/gate.php
 * and gate-writes.php, docs/foundation/safety.md):
 *
 * - one table of everything a member can write, run twice: as a suspended
 *   member (refused, nothing written) and as one who is not (written);
 * - the same at the request: admin-ajax, admin-post, REST with a cookie, an
 *   application password and a batch, BuddyPress's links and forms,
 *   bbPress's forms: refused in the form each caller reads, or let through;
 * - what stays possible works;
 * - everything BuddyPress, bbPress and this plugin register is on a list: an
 *   action that is on none fails the test, so a new one gets classified;
 * - other plugins' requests pass; a suspension that ends between two
 *   requests; a member who becomes a moderator; a moderator at work on a
 *   suspended member's post.
 *
 * Run through tests/integration/run.sh (wp eval-file). Runs itself again in
 * a new process with every module on, then puts the settings back. Creates
 * its own members, groups, posts and forum, and deletes them.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short argument arrays on one line keep the table readable.
// phpcs:disable WordPress.Security.NonceVerification, WordPress.DB.DirectDatabaseQuery -- Imitates requests and looks at rows.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Imitates requests.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once __DIR__ . '/../leave-nothing.php';
require_once __DIR__ . '/../fixtures/member-actions.php';
bx_note_site();

if ( ! getenv( 'BX_GATE_CHILD' ) ) {
	$tg_settings = get_option( 'communitykit_settings' );
	$tg_on       = (array) $tg_settings;
	foreach ( array_keys( communitykit_registered_modules() ) as $tg_id ) {
		$tg_on[ $tg_id ] = true;
	}
	$tg_on = array_merge( $tg_on, array( 'suspensions_enabled' => true, 'suspensions_who' => 'all', 'suspension_longest' => 0, 'moderation_roles' => 'editor', 'pinned_posts_profile' => true ) );
	update_option( 'communitykit_settings', $tg_on );
	putenv( 'BX_GATE_CHILD=1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Only for the child process below.
	$tg_child = WP_CLI::runcommand( 'eval-file ' . escapeshellarg( __FILE__ ), array( 'launch' => true, 'exit_error' => false, 'return' => 'all' ) );
	update_option( 'communitykit_settings', $tg_settings );
	bx_put_site_back(); // What loading every module, or a child that died, left.
	echo $tg_child->stdout; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
	if ( $tg_child->stderr ) {
		fwrite( STDERR, $tg_child->stderr ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	}
	if ( 0 !== (int) $tg_child->return_code ) {
		WP_CLI::error( 'Suspension gate tests failed.' );
	}
	exit( 0 );
}

global $tg_failures, $tg_passes, $tg_users, $tg_groups, $tg_posts, $tg_first, $tg_date, $wpdb;
$tg_date     = get_option( 'date_format' );
$tg_failures = array();
$tg_passes   = 0;
$tg_users    = array();
$tg_groups   = array();
$tg_posts    = array();
$tg_first    = array(
	'actions' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', CommunityKit_Safety_Schema::actions_table() ) ),
	'log'     => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', CommunityKit_Safety_Schema::log_table() ) ),
);

/**
 * Asserts.
 *
 * @param bool   $ok      Assertion.
 * @param string $message What.
 * @param mixed  $got     Shown when it fails.
 */
function tg_assert( $ok, $message, $got = null ) {
	global $tg_failures, $tg_passes;
	if ( $ok ) {
		++$tg_passes;
		return;
	}
	$tg_failures[] = $message;
	// On stdout, and not without end: the process that started this one reads
	// stderr last, and a full pipe would stop both.
	if ( count( $tg_failures ) <= 60 ) {
		WP_CLI::line( 'FAIL: ' . $message . ( null === $got ? '' : ' (got ' . substr( (string) wp_json_encode( $got ), 0, 300 ) . ')' ) );
	}
}

/**
 * Creates a member.
 *
 * @param string $name Short name.
 * @param string $role Role.
 * @return int
 */
function tg_user( $name, $role = 'subscriber' ) {
	global $tg_users;
	$login = 'bcxgate' . $name;
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		bx_delete_old_member( $old->ID );
	}
	$id         = (int) wp_insert_user( array( 'user_login' => $login, 'user_pass' => 'password', 'user_email' => $login . '@example.invalid', 'display_name' => 'Gate ' . $name, 'role' => $role ) );
	$tg_users[] = $id;
	bp_update_user_last_activity( $id );

	return $id;
}

/**
 * Suspends a member: with CommunityKit Pro as a moderator does it; without it,
 * when nobody can suspend, what a site has from before Pro was switched off.
 *
 * @param int    $user_id Member.
 * @param string $message Message.
 * @param int    $until   End, 0 for none.
 * @return int|WP_Error The suspension.
 */
function tg_suspend( $user_id, $message, $until ) {
	if ( function_exists( 'communitykit_suspend_member' ) ) {
		return communitykit_suspend_member( $user_id, array( 'reason' => 'spam', 'message' => $message, 'until' => $until ) );
	}
	$id = bx_add_member_action( array( 'user_id' => $user_id, 'kind' => CommunityKit_Member_Actions::SUSPENSION, 'reason' => 'spam', 'message' => $message, 'created_by' => get_current_user_id(), 'date_end' => $until > 0 ? gmdate( 'Y-m-d H:i:s', $until ) : null ) );
	communitykit_sync_suspension( $user_id, get_current_user_id() );

	return $id;
}

/**
 * Acts as a member.
 *
 * @param int $user_id Member.
 */
function tg_as( $user_id ) {
	wp_set_current_user( $user_id );
	$GLOBALS['bp']->loggedin_user->id             = $user_id;
	$GLOBALS['bp']->loggedin_user->is_super_admin = false;
	communitykit_visibility_flush_members();
}

/**
 * Runs something that may end the request: an exception stands for the end.
 *
 * @param callable $run What.
 * @return array{ended: bool, body: string, to: string} Whether it ended, what it printed, where it redirected.
 */
function tg_request( $run ) {
	$to    = '';
	$die   = function () {
		return function ( $message = '' ) {
			if ( is_scalar( $message ) ) {
				echo $message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Kept as text.
			}
			throw new DomainException( 'die' );
		};
	};
	$moved = function ( $location ) use ( &$to ) {
		$to = $location;
		if ( is_string( $location ) ) {
			throw new DomainException( 'redirect' );
		}
		return $location;
	};
	foreach ( array( 'wp_die_ajax_handler', 'wp_die_handler' ) as $hook ) {
		add_filter( $hook, $die, 99 );
	}
	// Before WP-CLI's own, which stops every redirect with a warning.
	add_filter( 'wp_redirect', $moved, 1 );
	$ended = false;
	$level = ob_get_level();
	ob_start();
	try {
		$run();
	} catch ( DomainException $e ) {
		$ended = true;
	}
	$body = '';
	while ( ob_get_level() > $level ) {
		$body = ob_get_clean() . $body;
	}
	foreach ( array( 'wp_die_ajax_handler', 'wp_die_handler' ) as $hook ) {
		remove_filter( $hook, $die, 99 );
	}
	remove_filter( 'wp_redirect', $moved, 1 );

	return array( 'ended' => $ended, 'body' => $body, 'to' => $to );
}

/**
 * Sends an AJAX or admin-post action to the gate alone: BuddyPress's own
 * handlers end the process. (The browser test sends them through.)
 *
 * @param string $action Action.
 * @param array  $post   Fields.
 * @param string $prefix `wp_ajax_` or `admin_post_`.
 * @return array{ended: bool, body: string, to: string}
 */
function tg_ajax( $action, $post = array(), $prefix = 'wp_ajax_' ) {
	global $wp_filter, $pagenow;
	$hook     = $prefix . $action;
	$before   = isset( $wp_filter[ $hook ] ) ? clone $wp_filter[ $hook ] : null;
	$old_page = $pagenow;
	$_POST    = $post;
	$_REQUEST = array_merge( $post, array( 'action' => $action ) );
	if ( 'wp_ajax_' === $prefix ) {
		add_filter( 'wp_doing_ajax', '__return_true' );
	} else {
		$pagenow = 'admin-post.php';
	}

	communitykit_gate_admin();
	// Only the gate runs; its look at the owners of the hook is answered first.
	$result = tg_request(
		function () use ( $hook ) {
			global $wp_current_filter;
			if ( has_action( $hook, 'communitykit_gate_ajax' ) ) {
				$wp_current_filter[] = $hook;
				try {
					communitykit_gate_ajax();
				} finally {
					array_pop( $wp_current_filter );
				}
			}
		}
	);

	remove_filter( 'wp_doing_ajax', '__return_true' );
	$pagenow  = $old_page;
	$_POST    = array();
	$_REQUEST = array();
	if ( null === $before ) {
		unset( $wp_filter[ $hook ] );
	} else {
		$wp_filter[ $hook ] = $before;
	}

	return $result;
}

/**
 * Opens an address of BuddyPress as far as the gate.
 *
 * @param string $component Component.
 * @param string $action    Action.
 * @param array  $vars      Action variables.
 * @param array  $get       Query.
 * @param array  $post      Form; sent by POST when not empty.
 * @return array{ended: bool, body: string, to: string, message: string}
 */
function tg_page( $component, $action = '', $vars = array(), $get = array(), $post = array() ) {
	$bp                        = $GLOBALS['bp'];
	$bp->current_component     = $component;
	$bp->current_action        = $action;
	$bp->action_variables      = $vars;
	$_GET                      = $get;
	$_POST                     = $post;
	$_REQUEST                  = array_merge( $get, $post );
	$_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
	$_SERVER['HTTP_REFERER']   = home_url( '/came-from/?_wpnonce=old&x=1' );
	$bp->displayed_user->id    = in_array( $component, array( '', 'groups', 'activity' ), true ) ? 0 : get_current_user_id();
	$bp->template_message      = '';
	$result                    = tg_request( 'communitykit_gate_page' ) + array( 'message' => (string) $bp->template_message );
	$bp->current_component     = '';
	$bp->current_action        = '';
	$bp->action_variables      = array();
	$bp->displayed_user->id    = 0;
	$_GET                      = array();
	$_POST                     = array();
	$_REQUEST                  = array();
	$_SERVER['REQUEST_METHOD'] = 'GET';
	unset( $_SERVER['HTTP_REFERER'] );

	return $result;
}

/**
 * Sends a REST request.
 *
 * @param string $method Method.
 * @param string $route  Route.
 * @param array  $params Parameters.
 * @return WP_REST_Response
 */
function tg_rest( $method, $route, $params = array() ) {
	$request = new WP_REST_Request( $method, $route );
	$request->set_body_params( $params );

	return rest_ensure_response( rest_do_request( $request ) );
}

/**
 * An activity item as it is stored now.
 *
 * @param int $id Id.
 * @return object|null
 */
function tg_activity( $id ) {
	global $wpdb;

	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', buddypress()->activity->table_name, $id ) );
}

/**
 * Rows of a table that match.
 *
 * @param string $table Table.
 * @param array  $where Column => value.
 * @return int
 */
function tg_rows( $table, $where ) {
	global $wpdb;
	$sql  = 'SELECT COUNT(*) FROM %i WHERE 1 = 1';
	$args = array( $table );
	foreach ( $where as $column => $value ) {
		$sql   .= ' AND %i = %s';
		$args[] = $column;
		$args[] = $value;
	}

	return (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared here.
}

/**
 * Deletes what the test made.
 */
function tg_restore() {
	global $tg_users, $tg_groups, $tg_posts, $tg_first, $tg_date, $wpdb;
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_set_current_user( 0 );
	foreach ( array_filter( $tg_posts ) as $id ) { // What was refused has no id.
		wp_delete_post( $id, true );
	}
	foreach ( $tg_groups as $id ) {
		groups_delete_group( $id );
	}
	foreach ( $tg_users as $id ) {
		bp_activity_delete( array( 'user_id' => $id ) );
		wp_delete_user( $id );
	}
	bx_put_site_back( $tg_users );
	update_option( 'date_format', $tg_date );
	$tg_users = array();
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', CommunityKit_Safety_Schema::actions_table(), $tg_first['actions'] ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', CommunityKit_Safety_Schema::log_table(), $tg_first['log'] ) );
}
register_shutdown_function( 'tg_restore' );

add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'bp_get_members_invitations_allowed', '__return_true' );
require_once ABSPATH . 'wp-admin/includes/user.php';

/*
 * The members: Sue is suspended, Fay is not. Ann writes, Pat asks both to be
 * friends, Mia is a moderator. Everything exists before the suspension.
 */
// With CommunityKit Pro also what its modules add: the test runs either way.
$pro = class_exists( 'CommunityKit_Pro' ) && CommunityKit_Pro::is_supported();
$ann = tg_user( 'ann' );
$pat = tg_user( 'pat' );
$tom = tg_user( 'tom' );
// The moderators' role is a setting of Reporting and Moderation; without CommunityKit
//  Pro the moderators are the administrators.
$moderators = $pro ? 'editor' : 'administrator';
$mia        = tg_user( 'mia', $moderators );
$sue        = tg_user( 'sue' );
$fay        = tg_user( 'fay' );
$things     = array();

$group = function ( $name, $status, $owner ) use ( &$tg_groups ) {
	$id          = (int) groups_create_group( array( 'creator_id' => $owner, 'name' => 'Gate ' . $name, 'description' => 'x', 'status' => $status, 'enable_forum' => 0 ) );
	$tg_groups[] = $id;
	groups_update_groupmeta( $id, 'invite_status', 'members' );

	return $id;
};
tg_as( $ann );
$public  = $group( 'public', 'public', $ann );
$private = $group( 'private', 'private', $ann );
$closed  = $group( 'invited', 'private', $ann );
$post    = (int) bp_activity_post_update( array( 'user_id' => $ann, 'content' => 'Gate: a post of Ann' ) );
$poll    = (int) bp_activity_post_update( array( 'user_id' => $ann, 'content' => 'Gate: a poll' ) );
if ( $pro ) {
	communitykit_polls_save( $poll, array( 'question' => 'Q', 'options' => array( array( 'id' => 'aaaaaaaa', 'label' => 'A' ), array( 'id' => 'bbbbbbbb', 'label' => 'B' ) ), 'multiple' => false, 'closes' => 0, 'closed' => 0 ) );
}
$blog       = (int) wp_insert_post( array( 'post_title' => 'Gate blog', 'post_content' => 'x', 'post_status' => 'publish', 'post_author' => $ann, 'comment_status' => 'open' ) );
$tg_posts[] = $blog;
$forum      = 0;
if ( function_exists( 'bbp_insert_forum' ) ) {
	$forum      = (int) bbp_insert_forum( array( 'post_title' => 'Gate forum', 'post_content' => 'x' ) );
	$ann_topic  = (int) bbp_insert_topic( array( 'post_parent' => $forum, 'post_title' => 'Ann topic', 'post_content' => 'x', 'post_author' => $ann ), array( 'forum_id' => $forum ) );
	$tg_posts[] = $ann_topic;
	$tg_posts[] = $forum;
}

foreach ( array( $sue, $fay ) as $me ) {
	tg_as( $me );
	$mine           = array();
	$mine['post']   = (int) bp_activity_post_update( array( 'user_id' => $me, 'content' => 'Gate: my own post' ) );
	$mine['post2']  = (int) bp_activity_post_update( array( 'user_id' => $me, 'content' => 'Gate: my second post' ) );
	$mine['group']  = $group( 'own ' . $me, 'public', $me );
	$mine['left']   = $group( 'left ' . $me, 'public', $ann );
	$mine['thread'] = (int) messages_new_message( array( 'sender_id' => $me, 'recipients' => array( $ann ), 'subject' => 'Hi', 'content' => 'Before', 'error_type' => 'wp_error' ) );
	groups_join_group( $mine['left'], $me );
	groups_join_group( $mine['group'], $tom );
	friends_add_friend( $me, $tom, true );
	tg_as( $pat );
	friends_add_friend( $pat, $me );
	$mine['request'] = (int) BP_Friends_Friendship::get_friendship_id( $pat, $me );
	tg_as( $ann );
	groups_invite_user( array( 'user_id' => $me, 'group_id' => $closed, 'inviter_id' => $ann, 'send_invite' => 1 ) );
	if ( $forum ) {
		$mine['topic'] = (int) bbp_insert_topic( array( 'post_parent' => $forum, 'post_title' => 'Own topic', 'post_content' => 'before', 'post_author' => $me ), array( 'forum_id' => $forum ) );
		$tg_posts[]    = $mine['topic'];
	}
	$things[ $me ] = $mine;
}

$until = time() + 3 * DAY_IN_SECONDS;
tg_as( $mia );
$done = tg_suspend( $sue, 'Gate test', $until );
tg_assert( is_int( $done ) && communitykit_is_suspended( $sue ) && ! communitykit_is_suspended( $fay ), 'Sue is suspended, Fay is not', $done );
$sentence = communitykit_suspension_sentence( $sue );
tg_assert( 'Your account is suspended until ' . communitykit_safety_date( $until, true ) . '.' === $sentence, 'The sentence says until when', $sentence );
tg_assert( '' === communitykit_suspension_sentence( $fay ), 'No sentence for a member who is not suspended' );

// The lines in the place of a form, in the site's own date format.
tg_as( $sue );
$format = get_option( 'date_format' );
foreach ( array( 'j F Y' => 'j F', 'F j, Y' => 'F j', 'd/m/Y' => 'd/m/Y', 'Y-m-d' => 'Y-m-d', 'j \\d\\e F \\d\\e Y' => 'j \\d\\e F \\d\\e Y' ) as $site => $short ) {
	update_option( 'date_format', $site );
	tg_assert( 'You can post again on ' . wp_date( $short, $until ) . '.' === communitykit_gate_ui_line( 'post' ), 'The line for posts with the date format ' . $site, communitykit_gate_ui_line( 'post' ) );
}
update_option( 'date_format', 'j F Y' );
tg_assert( 'You can change your profile again on ' . wp_date( 'j F', $until ) . '.' === communitykit_gate_ui_line( 'profile' ), 'The line for the profile' );
$next = time() + YEAR_IN_SECONDS;
$day  = communitykit_gate_ui_day( $next );
tg_assert( 0 === strcmp( $day, wp_date( 'j F Y', $next ) ), 'A day next year has its year' );
update_option( 'date_format', $format );
tg_assert( communitykit_gate_ui_line( 'account' ) === $sentence, 'Elsewhere the sentence about the account' );
tg_as( $fay );
tg_assert( '' === communitykit_gate_ui_line( 'post' ), 'No line for a member who is not suspended' );

/*
 * ---------------------------------------------------------------------------
 * 1. The write functions, one table for both members
 * ---------------------------------------------------------------------------
 *
 * Each row writes as the member and answers whether it was written, read
 * back from the database.
 */
$favorites = function ( $me ) {
	return array_map( 'intval', array_filter( (array) bp_get_user_meta( $me, 'bp_favorite_activities', true ) ) );
};
$writes    = array(
	'post'                      => function ( $me ) {
		$id = bp_activity_post_update( array( 'user_id' => $me, 'content' => 'Gate: new post', 'error_type' => 'wp_error' ) );
		return is_int( $id ) && null !== tg_activity( $id );
	},
	'post on a friend\'s Wall'  => function ( $me ) use ( $tom ) {
		bp_activity_post_update( array( 'user_id' => $me, 'content' => '@' . bp_members_get_user_slug( $tom ) . ' gate wall' ) );
		return tg_rows( buddypress()->activity->table_name, array( 'user_id' => $me, 'type' => 'activity_update' ) ) > 2 && (bool) bp_activity_get( array( 'search_terms' => 'gate wall', 'filter' => array( 'user_id' => $me ) ) )['activities'];
	},
	'post in a group'           => function ( $me, $mine ) {
		groups_post_update( array( 'content' => 'Gate group post', 'user_id' => $me, 'group_id' => $mine['left'] ) );
		return tg_rows( buddypress()->activity->table_name, array( 'user_id' => $me, 'component' => 'groups', 'type' => 'activity_update' ) ) > 0;
	},
	'reply'                     => function ( $me ) use ( $post ) {
		bp_activity_new_comment( array( 'user_id' => $me, 'content' => 'Gate reply', 'activity_id' => $post ) );
		return tg_rows( buddypress()->activity->table_name, array( 'user_id' => $me, 'type' => 'activity_comment' ) ) > 0;
	},
	'edit an own post'          => function ( $me, $mine ) {
		$item          = new BP_Activity_Activity( $mine['post2'] );
		$item->content = 'Gate: changed';
		$item->save();
		return 'Gate: changed' === tg_activity( $mine['post2'] )->content;
	},
	'may edit an own post'      => function ( $me, $mine ) {
		return communitykit_edit_activity_user_can( new BP_Activity_Activity( $mine['post2'] ), $me );
	},
	'like'                      => function ( $me ) use ( $post, $favorites ) {
		$count = (int) bp_activity_get_meta( $post, 'favorite_count' );
		bp_activity_add_user_favorite( $post, $me );
		$listed  = in_array( $post, $favorites( $me ), true );
		$counted = (int) bp_activity_get_meta( $post, 'favorite_count' ) === $count + 1;
		tg_assert( $listed === $counted, 'A like is in the list and in the count, or in neither' );
		return $listed;
	},
	'react'                     => function ( $me ) use ( $poll ) {
		communitykit_reactions_react( $me, new BP_Activity_Activity( $poll ), 'love' );
		return null !== communitykit_content_relation_get( $me, 'activity', $poll, 'reaction' ) && '' !== (string) communitykit_content_relation_get( $me, 'activity', $poll, 'reaction' );
	},
	'follow'                    => function ( $me ) use ( $ann ) {
		communitykit_following_follow( $me, $ann );
		return communitykit_member_relation_exists( $me, $ann, 'follow' );
	},
	'bookmark'                  => function ( $me ) use ( $post ) {
		communitykit_bookmarks_set( $me, $post, true );
		return communitykit_bookmarks_has( $me, $post );
	},
	'pin to the profile'        => function ( $me, $mine ) {
		return true === communitykit_pinned_posts_set( $me, $mine['post'], 'profile', true );
	},
	'upload photos'             => function ( $me ) {
		return (bool) apply_filters( 'mediakit_bp_photos_user_can_upload', true, $me );
	},
	'make an album'             => function ( $me ) {
		return (bool) apply_filters( 'mediakit_bp_photos_user_can_create_album', true, $me, 0, $me );
	},
	'private message'           => function ( $me ) use ( $pat ) {
		messages_new_message( array( 'sender_id' => $me, 'recipients' => array( $pat ), 'subject' => 'New', 'content' => 'Gate message' ) );
		return tg_rows( $GLOBALS['bp']->messages->table_name_messages, array( 'sender_id' => $me, 'subject' => 'New' ) ) > 0;
	},
	'reply to a message'        => function ( $me, $mine ) {
		$before = tg_rows( $GLOBALS['bp']->messages->table_name_messages, array( 'thread_id' => $mine['thread'] ) );
		messages_new_message( array( 'sender_id' => $me, 'thread_id' => $mine['thread'], 'content' => 'Gate answer' ) );
		return tg_rows( $GLOBALS['bp']->messages->table_name_messages, array( 'thread_id' => $mine['thread'] ) ) > $before;
	},
	'friend request'            => function ( $me ) use ( $ann ) {
		friends_add_friend( $me, $ann );
		$asked = tg_rows( buddypress()->friends->table_name, array( 'initiator_user_id' => $me, 'friend_user_id' => $ann ) ) > 0;
		$told  = tg_rows( buddypress()->notifications->table_name, array( 'user_id' => $ann, 'item_id' => $me, 'component_action' => 'friendship_request' ) ) > 0;
		tg_assert( $asked === $told, 'A friend request and its notification go together' );
		return $asked;
	},
	'accept a friend request'   => function ( $me, $mine ) use ( $pat ) {
		$total = (int) friends_get_total_friend_count( $me );
		friends_accept_friendship( $mine['request'] );
		$friends = tg_rows( buddypress()->friends->table_name, array( 'id' => $mine['request'], 'is_confirmed' => 1 ) ) > 0;
		tg_assert( ( (int) friends_get_total_friend_count( $me ) === $total + 1 ) === $friends, 'The number of friends follows' );
		tg_assert( ( 'is_friend' === BP_Friends_Friendship::check_is_friend( $me, $pat ) ) === $friends, 'BuddyPress answers the same from its cache' );
		tg_assert( 1 === tg_rows( buddypress()->friends->table_name, array( 'id' => $mine['request'] ) ), 'The request itself is not lost' );
		return $friends;
	},
	'join a group'              => function ( $me ) use ( $public ) {
		groups_join_group( $public, $me );
		return tg_rows( $GLOBALS['bp']->groups->table_name_members, array( 'user_id' => $me, 'group_id' => $public ) ) > 0;
	},
	'ask to join a group'       => function ( $me ) use ( $private ) {
		groups_send_membership_request( array( 'user_id' => $me, 'group_id' => $private ) );
		return (bool) groups_check_for_membership_request( $me, $private );
	},
	'accept a group invitation' => function ( $me ) use ( $closed ) {
		groups_accept_invite( $me, $closed );
		$in = tg_rows( $GLOBALS['bp']->groups->table_name_members, array( 'user_id' => $me, 'group_id' => $closed ) ) > 0;
		tg_assert( $in || (bool) groups_check_user_has_invite( $me, $closed ), 'A refused acceptance leaves the invitation' );
		return $in;
	},
	'invite to a group'         => function ( $me, $mine ) use ( $pat ) {
		groups_invite_user( array( 'user_id' => $pat, 'group_id' => $mine['group'], 'inviter_id' => $me, 'send_invite' => 1 ) );
		return (bool) groups_check_user_has_invite( $pat, $mine['group'] );
	},
	'invite to the site'        => function ( $me ) {
		bp_members_invitations_invite_user( array( 'invitee_email' => 'gate' . $me . '@example.invalid', 'inviter_id' => $me, 'send_invite' => 1 ) );
		return tg_rows( bp_core_get_table_prefix() . 'bp_invitations', array( 'invitee_email' => 'gate' . $me . '@example.invalid' ) ) > 0;
	},
	'create a group'            => function ( $me ) use ( &$tg_groups ) {
		$id = groups_create_group( array( 'creator_id' => $me, 'name' => 'Gate created by ' . $me, 'description' => 'x', 'status' => 'public' ) );
		if ( $id ) {
			$tg_groups[] = (int) $id;
		}
		return tg_rows( $GLOBALS['bp']->groups->table_name, array( 'creator_id' => $me, 'name' => 'Gate created by ' . $me ) ) > 0;
	},
	'change an own group'       => function ( $me, $mine ) {
		$item              = groups_get_group( $mine['group'] );
		$item->description = 'Gate: changed';
		$item->save();
		return tg_rows( $GLOBALS['bp']->groups->table_name, array( 'id' => $mine['group'], 'description' => 'Gate: changed' ) ) > 0;
	},
	'promote in an own group'   => function ( $me, $mine ) use ( $tom ) {
		$row = new BP_Groups_Member( $tom, $mine['group'] );
		$row->promote( 'mod' );
		return tg_rows( $GLOBALS['bp']->groups->table_name_members, array( 'user_id' => $tom, 'group_id' => $mine['group'], 'is_mod' => 1 ) ) > 0;
	},
	'change a profile field'    => function ( $me ) {
		xprofile_set_field_data( 1, $me, 'Gate changed' );
		return tg_rows( $GLOBALS['bp']->profile->table_name_data, array( 'user_id' => $me, 'field_id' => 1, 'value' => 'Gate changed' ) ) > 0;
	},
	'change the name and about' => function ( $me ) {
		wp_update_user( array( 'ID' => $me, 'display_name' => 'Gate renamed', 'description' => 'Gate about' ) );
		$named = 'Gate renamed' === get_userdata( $me )->display_name;
		tg_assert( ( 'Gate about' === get_user_meta( $me, 'description', true ) ) === $named, 'The description follows the name' );
		return $named;
	},
	'profile photo and cover'   => function ( $me ) {
		$upload = apply_filters( 'bp_avatar_upload_prefilter', array( 'name' => 'x.png', 'error' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's.
		$cover  = apply_filters( 'bp_cover_image_upload_prefilter', array( 'name' => 'x.png', 'error' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's.
		$may    = bp_attachments_current_user_can( 'edit_avatar', array( 'item_id' => $me, 'object' => 'user' ) );
		tg_assert( empty( $upload['error'] ) === $may && empty( $cover['error'] ) === $may, 'The file is refused with the permission' );
		return $may;
	},
	'comment on a blog post'    => function ( $me ) use ( $blog ) {
		$user = get_userdata( $me );
		wp_new_comment( array( 'comment_post_ID' => $blog, 'comment_content' => 'Gate comment ' . $me, 'user_id' => $me, 'comment_author' => $user->display_name, 'comment_author_email' => $user->user_email, 'comment_author_url' => '', 'comment_type' => 'comment' ), true );
		return (int) get_comments( array( 'post_id' => $blog, 'user_id' => $me, 'count' => true, 'status' => 'any' ) ) > 0;
	},
);
if ( $pro ) {
	$writes['share'] = function ( $me ) use ( $post ) {
		return is_int( communitykit_sharing_share( $me, $post ) );
	};
	$writes['vote']  = function ( $me ) use ( $poll ) {
		communitykit_polls_vote( $poll, $me, array( 'aaaaaaaa' ) );
		return array() !== communitykit_polls_user_choices( $poll, $me, communitykit_polls_get( $poll ) );
	};
}
if ( $forum ) {
	$writes['forum topic']        = function () use ( $forum, &$tg_posts ) {
		$id         = (int) bbp_insert_topic( array( 'post_parent' => $forum, 'post_title' => 'Gate new topic', 'post_content' => 'x' ), array( 'forum_id' => $forum ) );
		$tg_posts[] = $id;
		return $id > 0;
	};
	$writes['forum reply']        = function () use ( $forum, $ann_topic, &$tg_posts ) {
		$id         = (int) bbp_insert_reply( array( 'post_parent' => $ann_topic, 'post_content' => 'Gate new reply' ), array( 'forum_id' => $forum, 'topic_id' => $ann_topic ) );
		$tg_posts[] = $id;
		return $id > 0;
	};
	$writes['edit a forum topic'] = function ( $me, $mine ) {
		wp_update_post( array( 'ID' => $mine['topic'], 'post_content' => 'Gate changed' ) );
		clean_post_cache( $mine['topic'] );
		return 'Gate changed' === get_post( $mine['topic'] )->post_content;
	};
}

foreach ( $writes as $name => $write ) {
	foreach ( array( $sue, $fay ) as $me ) {
		tg_as( $me );
		$written = (bool) $write( $me, $things[ $me ] );
		tg_assert( ( $me === $fay ) === $written, ( $me === $fay ? 'Not suspended, works: ' : 'Suspended, refused: ' ) . $name );
	}
}

// The reasons that reach the member.
tg_as( $sue );
$error = bp_activity_post_update( array( 'user_id' => $sue, 'content' => 'x', 'error_type' => 'wp_error' ) );
tg_assert( is_wp_error( $error ) && $sentence === $error->get_error_message(), 'A refused post gives the sentence', $error );
$error = wp_new_comment( array( 'comment_post_ID' => $blog, 'comment_content' => 'Once more', 'user_id' => $sue, 'comment_author' => 'S', 'comment_author_email' => 's@example.invalid', 'comment_author_url' => '', 'comment_type' => 'comment' ), true );
tg_assert( is_wp_error( $error ) && $sentence === $error->get_error_message(), 'A refused comment gives the sentence', $error );

// What another current member does with the suspended member's rows.
tg_as( $mia );
$item          = new BP_Activity_Activity( $things[ $sue ]['post2'] );
$item->content = 'Gate: by a moderator';
tg_assert( true === $item->save() && 'Gate: by a moderator' === tg_activity( $things[ $sue ]['post2'] )->content, 'A moderator can change a suspended member\'s post' );
tg_as( 0 );
tg_assert( is_int( bp_activity_add( array( 'user_id' => $sue, 'component' => 'activity', 'type' => 'activity_update', 'content' => 'Gate: imported' ) ) ), 'An import or a job writes for a suspended member' );
tg_as( $sue );
tg_assert( is_int( bp_activity_add( array( 'user_id' => $sue, 'component' => 'members', 'type' => 'new_member', 'action' => 'x' ) ) ), 'Automatic activity of a suspended member is recorded' );
tg_assert( is_int( bp_activity_add( array( 'user_id' => $sue, 'component' => 'shop', 'type' => 'shop_order', 'action' => 'x' ) ) ), 'Activity of another plugin is recorded' );

/*
 * ---------------------------------------------------------------------------
 * 2. Requests
 * ---------------------------------------------------------------------------
 */
$n = array( '_wpnonce' => 'x' );

// Every AJAX action that takes part, and the shape of its refusal.
$refused_ajax = array(
	'post_update', 'new_activity_comment', 'activity_mark_fav', 'activity_mark_unfav', 'bp_spam_activity', 'bp_spam_activity_comment', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of names.
	'accept_friendship', 'reject_friendship', 'friends_accept_friendship', 'friends_add_friend', 'friends_reject_friendship', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of names.
	'groups_invite_user', 'groups_accept_invite', 'groups_delete_group_invite', 'groups_join_group', 'groups_reject_invite', 'groups_request_membership', 'groups_send_group_invites', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of names.
	'messages_send_message', 'messages_send_reply', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of names.
	'bp_avatar_upload', 'bp_avatar_set', 'bp_avatar_delete', 'bp_avatar_recycle_previous', 'bp_avatar_delete_previous', 'bp_cover_image_upload', 'bp_cover_image_delete', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of names.
	'communitykit_audience_change', 'communitykit_bookmark', 'communitykit_edit_activity_save', 'communitykit_follow', 'communitykit_link_preview', 'communitykit_link_preview_remove', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of names.
	'communitykit_pin', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of names.
	'communitykit_decide', 'communitykit_poll_close', 'communitykit_poll_vote', 'communitykit_react', 'communitykit_share', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of names.
);
// The same decisions without JavaScript, on admin-post only.
$refused_posts = $pro ? array( 'communitykit_approve', 'communitykit_refuse', 'communitykit_share', 'communitykit_poll_vote', 'communitykit_poll_close' ) : array();
// Tools of the site's administrators, who are never suspended.
$site_tools = array(
	'bp_dismiss_notice', 'bp_group_admin_member_autocomplete', 'xprofile_remove_signup_field', 'xprofile_reorder_fields', 'xprofile_reorder_groups', 'bbp_converter_process', 'bbp_test_delivery', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of names.
	'communitykit_activity_types_save', 'communitykit_copy_old_plugin', 'communitykit_hashtags_backfill', 'communitykit_posting_rules_preview', 'communitykit_reactions_save', 'communitykit_run_migration', 'communitykit_publish_waiting', 'communitykit_photos_moved_dismissed', 'communitykit_lift_suspension', 'communitykit_points_page', 'communitykit_points_recount', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of names.
);

tg_as( $sue );
foreach ( $refused_ajax as $action ) {
	if ( ! communitykit_gate_is_community_hook( 'wp_ajax_' . $action ) ) {
		continue; // The other template pack's (Nouveau adds its own in an AJAX request only; what is left is MediaKit's), or Pro's without Pro.
	}
	$answer = tg_ajax( $action, $n );
	tg_assert( $answer['ended'], 'AJAX refused: ' . $action );
	$json = json_decode( $answer['body'], true );
	if ( 0 === strpos( $action, 'communitykit_' ) || ( 0 === strpos( $action, 'bp_' ) && false === strpos( $action, 'spam' ) ) ) {
		tg_assert( is_array( $json ) && false === $json['success'] && $sentence === $json['data']['message'], 'JSON with the sentence: ' . $action, $answer['body'] );
	} elseif ( in_array( $action, array( 'groups_invite_user', 'activity_mark_fav', 'activity_mark_unfav' ), true ) ) {
		tg_assert( esc_html( $sentence ) === $answer['body'], 'The sentence alone: ' . $action, $answer['body'] );
	} elseif ( ! communitykit_is_nouveau() ) {
		tg_assert( 0 === strpos( $answer['body'], '-1<div' ) && false !== strpos( $answer['body'], esc_html( $sentence ) ), '-1 and the notice: ' . $action, $answer['body'] );
	} else {
		tg_assert( is_array( $json ) && false === $json['success'] && false !== strpos( $json['data']['feedback'], $sentence ), 'JSON with feedback: ' . $action, $answer['body'] );
	}
}
foreach ( array_merge( $refused_posts, array( 'communitykit_link_preview_remove' ) ) as $action ) {
	$GLOBALS['bp']->template_message = '';
	$answer                          = tg_ajax( $action, $n, 'admin_post_' );
	tg_assert( $answer['ended'] && '' !== $answer['to'] && $GLOBALS['bp']->template_message === $sentence, 'admin-post refused with a notice and a redirect: ' . $action, $answer );
}
foreach ( array_keys( array_filter( communitykit_gate_rules( 'ajax' ), function ( $rule ) { return true === $rule; } ) ) as $action ) { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration, Generic.Functions.OpeningFunctionBraceKernighanRitchie, Generic.Formatting.DisallowMultipleStatements -- Short.
	tg_assert( ! tg_ajax( $action, $n )['ended'], 'AJAX passes while suspended: ' . $action );
}
tg_assert( ! tg_ajax( 'communitykit_report', $n, 'admin_post_' )['ended'], 'Reporting without JavaScript passes' );

// Decided by what the request is about.
$mixed = array(
	'delete an own post'           => array( true, 'delete_activity', array( 'id' => $things[ $sue ]['post'] ) ),
	'delete somebody else\'s post' => array( false, 'delete_activity', array( 'id' => $post ) ),
	'end a friendship'             => array( true, 'addremove_friend', array( 'fid' => $tom ) ),
	'ask for a friendship'         => array( false, 'addremove_friend', array( 'fid' => $ann ) ),
	'answer a request that way'    => array( false, 'addremove_friend', array( 'fid' => $pat ) ),
	'leave a group'                => array( true, 'joinleave_group', array( 'gid' => $things[ $sue ]['left'] ) ),
	'join a group'                 => array( false, 'joinleave_group', array( 'gid' => $public ) ),
);
add_filter( 'wp_ajax_addremove_friend', 'bp_legacy_theme_ajax_addremove_friend' );
add_filter( 'wp_ajax_joinleave_group', 'bp_legacy_theme_ajax_joinleave_group' );
// Nouveau registers its own on admin_init.
add_action( 'wp_ajax_delete_activity', 'bp_core_add_message' );
add_action( 'wp_ajax_addremove_friend', 'bp_core_add_message' );
add_action( 'wp_ajax_joinleave_group', 'bp_core_add_message' );
foreach ( $mixed as $name => $row ) {
	tg_assert( ! tg_ajax( $row[1], $row[2] )['ended'] === $row[0], 'AJAX, ' . ( $row[0] ? 'passes: ' : 'refused: ' ) . $name );
}

// Other plugins pass, also when they share nothing with the lists.
$foreign = function () {};
add_action( 'wp_ajax_shop_checkout', $foreign );
add_filter( 'wp_ajax_shop_checkout', 'wp_kses_post' );
tg_assert( ! tg_ajax( 'shop_checkout' )['ended'], 'Another plugin\'s AJAX action passes' );
add_action( 'wp_ajax_new_community_thing', 'bp_core_add_message' );
tg_assert( tg_ajax( 'new_community_thing' )['ended'], 'An unknown action of BuddyPress is refused' );
$allow = function ( $rules, $kind ) {
	return 'ajax' === $kind ? $rules + array( 'new_community_thing' => true ) : $rules;
};
add_filter( 'communitykit_suspended_allowed_actions', $allow, 10, 2 );
tg_assert( ! tg_ajax( 'new_community_thing' )['ended'], 'The filter lets it pass' );
remove_filter( 'communitykit_suspended_allowed_actions', $allow, 10 );

// Links and forms: component, action, variables, query, form.
$pages = array(
	'post form'              => array( false, 'activity', 'post', array(), array(), array( '_wpnonce_post_update' => 'x' ) ),
	'reply form'             => array( false, 'activity', 'reply', array(), array(), array( '_wpnonce_new_activity_comment' => 'x' ) ),
	'favorite link'          => array( false, 'activity', 'favorite', array( (string) $post ), $n, array() ),
	'unfavorite link'        => array( false, 'activity', 'unfavorite', array( (string) $post ), $n, array() ),
	'spam link'              => array( false, 'activity', 'spam', array( (string) $post ), $n, array() ),
	'delete another\'s post' => array( false, 'activity', 'delete', array( (string) $post ), $n, array() ),
	'delete an own post'     => array( true, 'activity', 'delete', array( (string) $things[ $sue ]['post'] ), $n, array() ),
	'read the stream'        => array( true, 'activity', '', array(), array(), array() ),
	'filter by a form'       => array( true, 'activity', '', array(), array(), array( 'activity_search' => 'x' ) ),
	'add friend'             => array( false, 'friends', 'add-friend', array( (string) $ann ), $n, array() ),
	'remove friend'          => array( true, 'friends', 'remove-friend', array( (string) $tom ), $n, array() ),
	'accept a request'       => array( false, 'friends', 'requests', array( 'accept', '1' ), $n, array() ),
	'reject a request'       => array( false, 'friends', 'requests', array( 'reject', '1' ), $n, array() ),
	'take back a request'    => array( true, 'friends', 'requests', array( 'cancel', '1' ), $n, array() ),
	'write a message'        => array( false, 'messages', 'compose', array(), array(), $n ),
	'answer a message'       => array( false, 'messages', 'view', array( '1' ), array(), array( 'send_message_nonce' => 'x' ) ),
	'delete a message'       => array( true, 'messages', 'inbox', array( 'delete', '1' ), $n, array() ),
	'leave a thread'         => array( true, 'messages', 'view', array( '1', 'exit' ), $n, array() ),
	'messages in bulk'       => array( true, 'messages', 'bulk-manage', array(), array(), array( 'messages_bulk_nonce' => 'x' ) ),
	'join a group'           => array( false, 'groups', 'join', array(), $n, array() ),
	'leave a group'          => array( true, 'groups', 'leave-group', array(), $n, array() ),
	'create a group'         => array( false, 'groups', 'create', array( 'step' ), array(), $n ),
	'manage a group'         => array( false, 'groups', 'admin', array( 'edit-details' ), array(), $n ),
	'invite to a group'      => array( false, 'groups', 'send-invites', array( 'send' ), array(), array( '_wpnonce_send_invites' => 'x' ) ),
	'ask for membership'     => array( false, 'groups', 'request-membership', array(), array(), $n ),
	'edit the profile'       => array( false, 'profile', 'edit', array( 'group', '1' ), array(), $n ),
	'profile photo'          => array( false, 'profile', 'change-avatar', array(), array(), $n ),
	'delete the photo'       => array( false, 'profile', 'change-avatar', array( 'delete-avatar' ), $n, array() ),
	'cover image'            => array( false, 'profile', 'change-cover-image', array(), array(), $n ),
	'invite to the site'     => array( false, 'members', 'send-invites', array(), array(), $n ),
	'email and password'     => array( true, 'settings', 'general', array(), array(), $n ),
	'email choices'          => array( true, 'settings', 'notifications', array(), array(), $n ),
	'who sees the fields'    => array( true, 'settings', 'profile', array(), array(), $n ),
	'export'                 => array( true, 'settings', 'data', array(), array(), array( 'bp-data-export-nonce' => 'x' ) ),
	'delete the account'     => array( true, 'settings', 'delete-account', array(), array(), $n ),
	'privacy answers'        => array( true, 'settings', 'privacy', array(), array(), $n ),
	'mark notifications'     => array( true, 'notifications', 'unread', array(), $n, array() ),
	'delete notifications'   => array( true, 'notifications', 'bulk-manage', array(), array(), array( 'notifications_bulk_nonce' => 'x' ) ),
	'bookmark link'          => array( false, '', '', array(), array( 'communitykit_bookmark' => '1' ) + $n, array() ),
	'pin link'               => array( false, '', '', array(), array( 'communitykit_pin' => '1' ) + $n, array() ),
	'follow link'            => array( false, '', '', array(), array( 'communitykit_follow' => 'follow', 'member' => (string) $ann ) + $n, array() ),
	'album form'             => array( false, 'photos', 'albums', array(), array(), array( 'mediakit_bp_album_action' => 'save' ) + $n ),
	'forum favorite'         => array( false, 'forums', 'favorites', array(), array( 'action' => 'bbp_favorite_add', 'object_id' => '1' ) + $n, array() ),
	'form on another page'   => array( true, '', '', array(), array(), $n ),
);
foreach ( array( $sue, $fay ) as $me ) {
	tg_as( $me );
	foreach ( $pages as $name => $row ) {
		if ( ! $forum && 'forum favorite' === $name ) {
			continue;
		}
		$answer = tg_page( $row[1], $row[2], $row[3], $row[4], $row[5] );
		$passes = $me === $fay || $row[0];
		tg_assert( ! $answer['ended'] === $passes, ( $me === $fay ? 'Not suspended, page: ' : ( $passes ? 'Page passes: ' : 'Page refused: ' ) ) . $name );
		if ( ! $passes && $answer['ended'] ) {
			tg_assert( $sentence === $answer['message'] && home_url( '/came-from/?x=1' ) === $answer['to'], 'With the sentence, back without the nonce: ' . $name, $answer );
		}
	}
}
tg_as( $sue );
// Blocking by link and form, with a real nonce; a made-up one opens nothing.
$block = array( 'communitykit_privacy' => 'mute', 'member' => (string) $ann, '_communitykit_privacy_nonce' => wp_create_nonce( 'communitykit_privacy_' . $ann ) );
tg_assert( ! tg_page( 'activity', '', array(), $block )['ended'], 'Muting by a link passes' );
$block['_communitykit_privacy_nonce'] = 'false';
tg_assert( tg_page( 'activity', 'post', array(), array(), $block + array( '_wpnonce_post_update' => 'x' ) )['ended'], 'A post does not slip through as a mute' );

// A tab another plugin added to the profile is its own matter.
if ( ! function_exists( 'tg_shop_screen' ) ) {
	/**
	 * Screen of another plugin.
	 */
	function tg_shop_screen() {}
}
$nav = buddypress()->members->nav;
$nav->add_nav( array( 'slug' => 'orders', 'name' => 'Orders', 'screen_function' => 'wp_kses_post', 'primary' => true ) );
$nav->add_nav( array( 'slug' => 'own-tab', 'name' => 'Own', 'screen_function' => 'bp_core_add_message', 'primary' => true ) );
tg_assert( ! tg_page( 'orders', '', array(), array(), $n )['ended'], 'A form on another plugin\'s tab passes' );
tg_assert( tg_page( 'own-tab', '', array(), array(), $n )['ended'], 'A form on an unknown tab of BuddyPress is refused' );
$nav->delete_nav( 'orders' );
$nav->delete_nav( 'own-tab' );

// bbPress.
if ( $forum ) {
	$forum_actions = array(
		false => array( 'bbp-new-topic', 'bbp-new-reply', 'bbp-edit-topic', 'bbp-edit-reply', 'bbp-edit-topic-tag', 'bbp-manage-topic-tag', 'bbp-merge-topic', 'bbp-split-topic', 'bbp-move-reply', 'bbp-new-forum', 'bbp-edit-forum', 'bbp_favorite_add', 'bbp_favorite_remove', 'bbp_subscribe', 'bbp_unsubscribe', 'bbp_toggle_topic_close', 'bbp_toggle_topic_stick', 'bbp_toggle_reply_spam' ),
		true  => array( 'bbp-search-request', 'bbp_mark_read', 'bbp-update-user', 'bbp-update-user-email', 'another-plugins-action' ),
	);
	foreach ( $forum_actions as $passes => $actions ) {
		foreach ( $actions as $action ) {
			$run = function () use ( $action ) {
				communitykit_gate_bbpress( $action );
			};
			tg_as( $sue );
			tg_assert( ! tg_request( $run )['ended'] === (bool) $passes, 'bbPress, ' . ( $passes ? 'passes: ' : 'refused: ' ) . $action );
			tg_as( $fay );
			tg_assert( ! tg_request( $run )['ended'], 'bbPress, not suspended: ' . $action );
		}
	}
	tg_as( $sue );
	foreach ( array( $things[ $sue ]['topic'] => true, $ann_topic => false ) as $topic_id => $passes ) {
		$_GET     = array( 'sub_action' => 'trash' );
		$_REQUEST = array( 'topic_id' => (string) $topic_id );
		tg_assert( communitykit_gate_refuses_bbpress( 'bbp_toggle_topic_trash' ) !== $passes, 'Only an own topic can go in the Trash' );
		$_GET     = array();
		$_REQUEST = array();
	}
}

// REST: refused for Sue, not by the gate for Fay.
$base  = '/buddypress/v1/';
$calls = array(
	'post'                   => array( false, 'POST', $base . 'activity', array( 'content' => 'Gate REST' ) ),
	'edit a post'            => array( false, 'PUT', $base . 'activity/OWN', array( 'content' => 'x', 'type' => 'activity_update' ) ),
	'favorite'               => array( false, 'POST', $base . 'activity/' . $post . '/favorite', array() ),
	'message'                => array( false, 'POST', $base . 'messages', array( 'recipients' => array( $ann ), 'message' => 'x' ) ),
	'friend request'         => array( false, 'POST', $base . 'friends', array( 'initiator_id' => 0, 'friend_id' => $mia ) ),
	'accept a request'       => array( false, 'PUT', $base . 'friends/' . $pat, array() ),
	'reject a request'       => array( false, 'DELETE', $base . 'friends/' . $pat, array() ),
	'join a group'           => array( false, 'POST', $base . 'groups/' . $public . '/members', array() ),
	'create a group'         => array( false, 'POST', $base . 'groups', array( 'name' => 'x', 'description' => 'x' ) ),
	'ask for membership'     => array( false, 'POST', $base . 'groups/membership-requests', array( 'group_id' => $private ) ),
	'invite'                 => array( false, 'POST', $base . 'groups/invites', array( 'user_id' => $pat, 'group_id' => $public ) ),
	'remove another member'  => array( false, 'DELETE', $base . 'groups/' . $public . '/members/' . $ann, array() ),
	'a profile field'        => array( false, 'POST', $base . 'xprofile/1/data/OWNID', array( 'value' => 'x' ) ),
	'profile photo'          => array( false, 'POST', $base . 'members/OWNID/avatar', array() ),
	'delete the photo'       => array( false, 'DELETE', $base . 'members/OWNID/avatar', array() ),
	'cover'                  => array( false, 'POST', $base . 'members/OWNID/cover', array() ),
	'the name'               => array( false, 'PUT', $base . 'members/me', array( 'name' => 'Gate REST name' ) ),
	'delete another\'s post' => array( false, 'DELETE', $base . 'activity/' . $poll, array() ),
	'comment'                => array( false, 'POST', '/wp/v2/comments', array( 'post' => $blog, 'content' => 'Gate REST comment' ) ),
	'read the stream'        => array( true, 'GET', $base . 'activity', array() ),
	'star a message'         => array( true, 'PUT', $base . 'messages/starred/1', array() ),
	'end a friendship'       => array( true, 'DELETE', $base . 'friends/' . $tom, array( 'force' => true ) ),
	'delete an own post'     => array( true, 'DELETE', $base . 'activity/OWN', array() ),
	'leave a group'          => array( true, 'DELETE', $base . 'groups/LEFT/members/OWNID', array() ),
	'password'               => array( true, 'PUT', $base . 'members/me', array( 'password' => 'password' ) ),
);
$said  = function ( $response ) use ( $sentence ) {
	$data = $response->get_data();
	return 403 === $response->get_status() && is_array( $data ) && 'communitykit_suspended' === ( $data['code'] ?? '' ) && $sentence === $data['message'];
};
foreach ( array( $sue, $fay ) as $me ) {
	tg_as( $me );
	foreach ( $calls as $name => $call ) {
		$route    = strtr( $call[2], array( 'OWNID' => $me, 'OWN' => $things[ $me ]['post'], 'LEFT' => $things[ $me ]['left'] ) );
		$fields   = isset( $call[3]['initiator_id'] ) ? array( 'initiator_id' => $me ) + $call[3] : $call[3];
		$response = tg_rest( $call[1], $route, $fields );
		$passes   = $me === $fay || $call[0];
		tg_assert( $said( $response ) !== $passes, ( $me === $fay ? 'Not suspended, REST: ' : ( $passes ? 'REST passes: ' : 'REST refused: ' ) ) . $name, $response->get_data() );
		if ( $call[0] && 'star a message' !== $name ) {
			tg_assert( $response->get_status() < 300, 'And works: ' . $name, $response->get_data() );
		}
	}
}
tg_as( $sue );
$batch = new WP_REST_Request( 'POST', '/batch/v1' );
$batch->set_body_params( array( 'requests' => array( array( 'method' => 'POST', 'path' => '/wp/v2/comments', 'body' => array( 'post' => $blog, 'content' => 'Gate batch' ) ) ) ) );
rest_do_request( $batch );
tg_assert( 0 === (int) get_comments( array( 'post_id' => $blog, 'user_id' => $sue, 'count' => true, 'status' => 'any' ) ), 'Nothing is written through a batch' );

// An application password logs in on its own.
add_filter( 'application_password_is_api_request', '__return_true' );
add_filter( 'wp_is_application_passwords_available', '__return_true' );
list( $secret ) = WP_Application_Passwords::create_new_application_password( $sue, array( 'name' => 'Gate' ) );
tg_as( 0 );
$_SERVER['PHP_AUTH_USER'] = get_userdata( $sue )->user_login;
$_SERVER['PHP_AUTH_PW']   = $secret;
$who                      = (int) wp_validate_application_password( false );
tg_assert( $who === $sue, 'The application password logs Sue in' );
tg_as( $who );
tg_assert( $said( tg_rest( 'POST', $base . 'activity', array( 'content' => 'x' ) ) ), 'REST with an application password is refused' );
unset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] );

/*
 * ---------------------------------------------------------------------------
 * 3. What stays possible, through the functions
 * ---------------------------------------------------------------------------
 */
tg_as( $sue );
$mine = $things[ $sue ];
tg_assert( bp_activity_delete( array( 'id' => $mine['post2'] ) ) && null === tg_activity( $mine['post2'] ), 'Deletes an own post' );
tg_assert( communitykit_privacy_do( 'mute', $ann ) && communitykit_privacy_do( 'unmute', $ann ), 'Mutes and unmutes' );
tg_assert( communitykit_privacy_do( 'block', $ann ) && communitykit_member_relation_exists( $sue, $ann, 'block' ) && communitykit_privacy_do( 'unblock', $ann ), 'Blocks and unblocks' );
if ( $pro ) {
	$report = communitykit_moderation_report( $sue, 'activity', $post, 'spam' );
	tg_assert( ! is_wp_error( $report ) && $report, 'Reports', $report );
}
wp_update_user( array( 'ID' => $sue, 'user_pass' => 'gate-new-password', 'user_email' => 'gatenew@example.invalid', 'display_name' => 'Not this' ) );
$account = get_userdata( $sue );
tg_assert( wp_check_password( 'gate-new-password', $account->user_pass, $sue ) && 'gatenew@example.invalid' === $account->user_email && 'Gate sue' === $account->display_name, 'Password and email change, the name does not' );
messages_mark_thread_read( $mine['thread'], $sue );
tg_assert( 0 === (int) messages_get_unread_count( $sue ), 'Marks a message read', messages_get_unread_count( $sue ) );
tg_assert( messages_delete_thread( $mine['thread'], $sue ), 'Deletes a message' );
$star = bp_notifications_add_notification( array( 'user_id' => $sue, 'item_id' => 1, 'component_name' => 'gate', 'component_action' => 'gate' ) );
tg_assert( BP_Notifications_Notification::delete( array( 'id' => $star ) ) > 0, 'Clears a notification' );

/*
 * ---------------------------------------------------------------------------
 * 4. Nothing is unclassified
 * ---------------------------------------------------------------------------
 */
// Policy texts belong to wp-admin only: outside it WordPress writes a notice for each.
remove_action( 'admin_init', 'communitykit_gifs_privacy_policy' );
remove_action( 'admin_init', 'mediakit_bp_privacy_policy' );
remove_action( 'admin_init', array( 'WP_Privacy_Policy_Content', 'add_suggested_content' ), 1 );
do_action( 'admin_init' );
$source = function ( $dir, $pattern, $group_no = 1 ) {
	$found = array();
	$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $files as $file ) {
		if ( 'php' === $file->getExtension() && preg_match_all( $pattern, (string) file_get_contents( $file->getPathname() ), $match ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			$found = array_merge( $found, $match[ $group_no ] );
		}
	}
	return array_values( array_unique( $found ) );
};
$bp_dir = $GLOBALS['bp']->plugin_dir;

// Everything on admin-ajax and admin-post: what is registered, and what the
// sources register elsewhere (the other template pack, other screens).
$actions = array();
foreach ( array_keys( $GLOBALS['wp_filter'] ) as $hook ) {
	if ( preg_match( '/^(wp_ajax_|admin_post_)(?!nopriv)(.+)$/', $hook, $match ) && communitykit_gate_is_community_hook( $hook ) ) {
		$actions[] = $match[2];
	}
}
tg_assert( count( $actions ) > 30, 'The site registers many actions', count( $actions ) );
$actions = array_merge(
	$actions,
	$source( $bp_dir . 'bp-templates/bp-nouveau/includes', '/\'([a-z_]+)\'\s*=>\s*array\(\s*\'function\'/' ),
	$source( $bp_dir . 'bp-templates/bp-legacy', '/\'([a-z_]+)\'\s*=>\s*\'bp_legacy_theme_/' ),
	$source( $bp_dir, '/[\'"]wp_ajax_(?!nopriv)([a-z_]+)[\'"]\s*,/' ),
	function_exists( 'bbpress' ) ? $source( bbpress()->includes_dir, '/[\'"]wp_ajax_(?!nopriv)([a-z_]+)[\'"]\s*,/' ) : array(),
	$source( COMMUNITYKIT_DIR . 'includes', '/[\'"](?:wp_ajax|admin_post)_(?!nopriv)([a-z_]+[a-z])[\'"]\s*,/' ),
	$pro ? $source( COMMUNITYKIT_PRO_DIR . 'includes', '/[\'"](?:wp_ajax|admin_post)_(?!nopriv)([a-z_]+[a-z])[\'"]\s*,/' ) : array()
);
$known   = array_merge( array_keys( communitykit_gate_rules( 'ajax' ) ), $refused_ajax, $refused_posts, $site_tools, array( 'new_community_thing' ) );
$known[] = 'mediakit_bp_photo_upload'; // Another plugin's: Posting Rules looks at it first, and it asks the permission "upload photos" above.
$known[] = 'thumbnail_html'; // No action: WordPress's filter admin_post_thumbnail_html, for the "Featured image" box.
foreach ( array_unique( $actions ) as $action ) {
	tg_assert( in_array( $action, $known, true ), 'AJAX action is on a list (docs/foundation/safety.md, "What a suspension stops"): ' . $action );
}
tg_assert( array() === array_intersect( $refused_ajax, array_keys( communitykit_gate_rules( 'ajax' ) ) ), 'No action is on two lists' );

// REST routes that write.
$refused_rest = array(
	'WRITE activity', 'WRITE activity/{id}', 'WRITE activity/{id}/favorite', 'WRITE friends', 'WRITE friends/{id}', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of routes.
	'WRITE groups', 'WRITE groups/{id}', 'DELETE groups/{id}', 'WRITE groups/{id}/members', 'WRITE groups/{id}/members/{id}', 'WRITE groups/{id}/avatar', 'DELETE groups/{id}/avatar', 'WRITE groups/{id}/cover', 'DELETE groups/{id}/cover', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of routes.
	'WRITE groups/invites', 'WRITE groups/invites/{id}', 'DELETE groups/invites/{id}', 'WRITE groups/membership-requests', 'WRITE groups/membership-requests/{id}', 'DELETE groups/membership-requests/{id}', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of routes.
	'WRITE messages', 'WRITE members/{id}/avatar', 'DELETE members/{id}/avatar', 'WRITE members/{id}/cover', 'DELETE members/{id}/cover', 'WRITE xprofile/{id}/data/{id}', 'DELETE xprofile/{id}/data/{id}', 'WRITE /wp/v2/comments', 'WRITE /wp/v2/comments/{id}', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of routes.
	// The site's administrators.
	'WRITE components', 'WRITE members', 'WRITE notifications', 'WRITE sitewide-notices', 'WRITE sitewide-notices/{id}', 'DELETE sitewide-notices/{id}', 'WRITE xprofile/fields', 'WRITE xprofile/fields/{id}', 'DELETE xprofile/fields/{id}', 'WRITE xprofile/groups', 'WRITE xprofile/groups/{id}', 'DELETE xprofile/groups/{id}', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of routes.
	'WRITE signup', 'WRITE signup/{id}', 'DELETE signup/{id}', 'WRITE signup/activate/{id}', 'WRITE signup/resend', 'WRITE blogs', 'WRITE blogs/{id}/avatar', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.ArrayItemNoNewLine -- A list of routes.
);
$known_rest   = array_merge( $refused_rest, array_keys( communitykit_gate_rules( 'rest' ) ) );
$seen         = 0;
foreach ( rest_get_server()->get_routes() as $route => $handlers ) {
	foreach ( $handlers as $handler ) {
		$ours = 0 === strpos( $route, '/buddypress/v' ) || preg_match( '#^/wp/v\d+/comments#', $route ) || ( 0 !== strpos( $route, '/wp/' ) && isset( $handler['callback'] ) && communitykit_gate_is_community_callback( $handler['callback'] ) );
		foreach ( $ours ? array_keys( array_filter( (array) $handler['methods'] ) ) : array() as $method ) {
			if ( in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
				continue;
			}
			++$seen;
			$plain = preg_replace( '#\(\?P?<[^>]+>(?:[^()]|\([^()]*\))*\)#', '{id}', $route );
			$plain = ( 'DELETE' === $method ? 'DELETE ' : 'WRITE ' ) . preg_replace( '#^/buddypress/v\d+/#', '', $plain );
			tg_assert( in_array( $plain, $known_rest, true ), 'REST route is on a list: ' . $plain );
		}
	}
}
tg_assert( $seen > 50, 'The site has many routes that write', $seen );

// What answers pages. Each callback reads, belongs to a page rule, or is
// refused because no rule lets its page through.
$page_callbacks = array(
	'read'    => array( 'communitykit_safety_page_screen', 'bp_activity_action_favorites_feed', 'bp_activity_action_friends_feed', 'bp_activity_action_mentions_feed', 'bp_activity_action_my_groups_feed', 'bp_activity_action_permalink_router', 'bp_activity_action_personal_feed', 'bp_activity_action_sitewide_feed', 'bp_activity_remove_screen_notifications_for_non_mentions', 'bp_activity_screen_index', 'bp_activity_screen_single_activity_permalink', 'bp_blogs_redirect_to_random_blog', 'bp_blogs_screen_index', 'bp_core_get_random_member', 'bp_core_setup_message', 'bp_groups_group_access_protection', 'bp_members_mark_read_accepted_invitation_notification', 'bp_members_screen_display_profile', 'bp_members_screen_index', 'bp_settings_remove_email_subnav', 'groups_action_group_feed', 'groups_action_redirect_to_random_group', 'groups_directory_groups_setup', 'groups_screen_group_activity_permalink', 'communitykit_feed_legacy_start_scope', 'communitykit_gate_page', 'communitykit_hashtags_screen', 'communitykit_hashtags_search_redirect', 'communitykit_member_privacy_compose', 'communitykit_privacy_action_friend_request', 'communitykit_member_privacy_action_request', 'communitykit_tabs_apply_on_screens', 'communitykit_tabs_missing_group_default', 'communitykit_member_privacy_closed_screen', 'bp_core_screen_signup', 'bp_core_screen_activation', 'bp_members_action_activate_account', 'BP_Nouveau::neutralize_core_template_notices', 'BP_Nouveau::setup_directory_nav' ),
	'allowed' => array( 'bp_activity_action_delete_activity', 'bp_messages_action_bulk_manage', 'bp_messages_action_dismiss_notice', 'bp_messages_action_exit_thread', 'bp_messages_action_mark_read', 'bp_messages_action_mark_unread', 'bp_messages_star_action_handler', 'bp_messages_star_bulk_manage_handler', 'messages_action_bulk_delete', 'messages_action_delete_message', 'bp_notifications_action_bulk_manage', 'bp_notifications_action_delete', 'bp_notifications_action_mark_read', 'bp_notifications_action_mark_unread', 'bp_settings_action_capabilities', 'bp_settings_action_data', 'bp_settings_action_delete_account', 'bp_settings_action_general', 'bp_settings_action_notifications', 'bp_settings_verify_email_change', 'bp_xprofile_action_settings', 'friends_action_remove_friend', 'groups_action_leave_group', 'communitykit_member_privacy_handle_save', 'communitykit_notification_prefs_handle_save', 'communitykit_privacy_handle_request' ),
	// Posting Rules' three are refusals themselves, on pages the gate has refused before them.
	'refused' => array( 'communitykit_posting_rules_action_request', 'communitykit_posting_rules_action_message', 'communitykit_posting_rules_action_create_group', 'bp_activity_action_mark_favorite', 'bp_activity_action_post_comment', 'bp_activity_action_post_update', 'bp_activity_action_remove_favorite', 'bp_activity_action_spam_activity', 'bp_blogs_screen_create_a_blog', 'bp_members_action_delete_avatar', 'bp_members_invitations_action_bulk_manage', 'bp_messages_action_create_message', 'bp_messages_action_edit_notice', 'messages_action_conversation', 'messages_screen_conversation', 'friends_action_add_friend', 'groups_action_create_group', 'groups_action_join_group', 'groups_remove_group_invite', 'groups_screen_group_admin_avatar', 'groups_screen_group_admin_cover_image', 'groups_screen_group_admin_delete_group', 'groups_screen_group_admin_edit_details', 'groups_screen_group_admin_manage_members', 'groups_screen_group_admin_requests', 'groups_screen_group_admin_settings', 'communitykit_bookmarks_link_action', 'communitykit_following_nojs_action', 'communitykit_pinned_posts_link_action', 'BBP_BuddyPress_Members::engagements_handler' ),
	// Checked by the tab they are on (communitykit_gate_is_foreign_screen()).
	'screens' => array( 'BBP_Forums_Group_Extension::_register', 'CommunityKit_Points_Group_Tab::_register' ),
);
$known_pages = array_merge( ...array_values( $page_callbacks ) );
$callbacks   = array_merge(
	$source( $bp_dir, '/add_action\(\s*\'bp_(?:actions|screens)\',\s*\'([a-z_]+)\'/' ),
	$source( COMMUNITYKIT_DIR . 'includes', '/add_action\(\s*\'bp_(?:actions|screens)\',\s*\'([a-z_]+)\'/' ),
	$pro ? $source( COMMUNITYKIT_PRO_DIR . 'includes', '/add_action\(\s*\'bp_(?:actions|screens)\',\s*\'([a-z_]+)\'/' ) : array()
);
foreach ( array( 'bp_actions', 'bp_screens' ) as $hook ) {
	foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks as $at ) {
		foreach ( $at as $callback ) {
			$callback = $callback['function'];
			if ( ! $callback instanceof Closure && communitykit_gate_is_community_callback( $callback ) ) {
				$callbacks[] = is_array( $callback ) ? ( is_object( $callback[0] ) ? get_class( $callback[0] ) : $callback[0] ) . '::' . $callback[1] : $callback;
			}
		}
	}
}
foreach ( array_unique( $callbacks ) as $callback ) {
	tg_assert( in_array( $callback, $known_pages, true ), 'bp_actions or bp_screens callback is on a list: ' . $callback );
}

// bbPress's actions by name.
if ( $forum ) {
	$known_forum = array_merge( $forum_actions[0], $forum_actions[1], array_keys( communitykit_gate_rules( 'bbpress' ) ), array( 'bbp_toggle_topic_spam', 'bbp_toggle_topic_super', 'bbp_toggle_topic_approve', 'bbp_toggle_reply_approve', 'bbp_toggle_forum_close' ) );
	$named       = array_merge(
		$source( bbpress()->includes_dir, '/\'(bbp[-_][a-z_-]+)\'\s*(?:!==|===)\s*\$action/' ),
		$source( bbpress()->includes_dir, '/\'(bbp_toggle_(?:topic|reply)_(?!handler|missing|permission|admin)[a-z]+)\'/' )
	);
	foreach ( array_unique( $named ) as $action ) {
		tg_assert( in_array( $action, $known_forum, true ), 'bbPress action is on a list: ' . $action );
	}
}

/*
 * ---------------------------------------------------------------------------
 * 5. How it ends
 * ---------------------------------------------------------------------------
 */
tg_as( $sue );
( new WP_User( $sue ) )->set_role( $moderators );
tg_as( $sue );
tg_assert( ! communitykit_is_suspended( $sue ) && ! tg_ajax( 'communitykit_react', $n )['ended'] && is_int( bp_activity_post_update( array( 'user_id' => $sue, 'content' => 'As a moderator' ) ) ), 'Free at once as a moderator' );
( new WP_User( $sue ) )->set_role( 'subscriber' );
tg_as( $sue );
tg_assert( tg_ajax( 'communitykit_react', $n )['ended'], 'And held again without the role' );

update_user_meta( $sue, COMMUNITYKIT_SUSPENDED_META, array( 'id' => $done, 'until' => 0 ) );
tg_assert( 'Your account is suspended until a moderator lifts the suspension.' === communitykit_suspension_sentence( $sue ), 'Without an end the sentence says so' );

update_user_meta( $sue, COMMUNITYKIT_SUSPENDED_META, array( 'id' => $done, 'until' => time() - 1 ) );
tg_assert( ! tg_ajax( 'communitykit_react', $n )['ended'] && is_int( bp_activity_post_update( array( 'user_id' => $sue, 'content' => 'Back again' ) ) ), 'The next request after the end works, without a job' );
tg_assert( '' === get_user_meta( $sue, COMMUNITYKIT_SUSPENDED_META, true ), 'And the state is gone' );

// An account can be deleted while suspended, likes and friendships too.
tg_as( $mia );
$done = tg_suspend( $sue, 'Again', 0 );
tg_as( $sue );
tg_assert( bp_core_delete_account( $sue ) && ! get_userdata( $sue ), 'A suspended member can delete the account' );

// @phpstan-ignore if.alwaysFalse ($tg_failures is filled by tg_assert() through a global.)
if ( $tg_failures ) {
	WP_CLI::error( count( $tg_failures ) . ' of ' . ( count( $tg_failures ) + $tg_passes ) . ' checks failed.' );
}
WP_CLI::success( $tg_passes . ' checks passed.' );
