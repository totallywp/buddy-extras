<?php
/**
 * Safety: the gate. Refuses, at the start of a request, whatever a suspended
 * member may not do, before the code that would do it runs.
 *
 * BuddyPress asks no capability for posting, replying, messages or friend
 * requests, so the request is the one place that catches everything:
 *
 * | Way in | Where it is stopped |
 * | --- | --- |
 * | admin-ajax.php, admin-post.php | before the first callback of the action |
 * | the REST API (cookie, application password, batch) | rest_request_before_callbacks |
 * | links and forms on community pages | bp_actions and bp_screens, 0 |
 * | bbPress's forms, links and AJAX | bbp_post_request and bbp_get_request, 0 |
 *
 * It fails closed, but only for BuddyPress, bbPress and this plugin: what is
 * theirs and on none of the lists of communitykit_gate_rules() is refused, a
 * request of any other plugin passes. A member who is not suspended costs
 * one look in user meta WordPress has already loaded.
 *
 * Behind it stand the write functions (gate-writes.php), for code that calls
 * BuddyPress directly; gate-ui.php leaves out the buttons.
 *
 * Loaded with BuddyPress, also with every module off: a suspension holds
 * until it ends. See docs/foundation/safety.md, "What a suspension stops".
 *
 * @package CommunityKit
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Arguments with which this plugin's links and forms write, on any page.
 */
const COMMUNITYKIT_GATE_ARGUMENTS = array( 'communitykit_bookmark', 'communitykit_pin', 'communitykit_follow', 'mediakit_bp_album_action' );

add_action( 'admin_init', 'communitykit_gate_admin', 0 );
add_filter( 'rest_request_before_callbacks', 'communitykit_gate_rest', 999, 3 );
add_action( 'bp_actions', 'communitykit_gate_page', 0 );
add_action( 'bp_screens', 'communitykit_gate_page', 0 );
add_action( 'bbp_post_request', 'communitykit_gate_bbpress', 0 );
add_action( 'bbp_get_request', 'communitykit_gate_bbpress', 0 );

/**
 * The first sentence of a suspension: until when. Every refusal says it.
 *
 * @since 1.7.0
 *
 * @param int|null $user_id Member; null = the current user.
 * @return string Plain text; '' when the member is not suspended.
 */
function communitykit_suspension_sentence( $user_id = null ) {
	$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
	if ( ! communitykit_is_suspended( $user_id ) ) {
		return '';
	}

	$stored = communitykit_stored_suspension( $user_id );
	if ( null === $stored || 0 === $stored['until'] ) {
		return __( 'Your account is suspended until a moderator lifts the suspension.', 'communitykit-for-buddypress' );
	}

	/* translators: %s: date and time, such as "Thursday 24 December 2026, 10:49". */
	return sprintf( __( 'Your account is suspended until %s.', 'communitykit-for-buddypress' ), communitykit_safety_date( $stored['until'], true ) );
}

/*
 * ---------------------------------------------------------------------------
 * The lists
 * ---------------------------------------------------------------------------
 */

/**
 * What a suspended member may still ask of BuddyPress, bbPress and this
 * plugin. Each list is request => true, or a callable that looks at the
 * request and answers whether this one may pass.
 *
 * - `ajax`: the `action` of admin-ajax.php and admin-post.php.
 * - `rest`: `DELETE` or `WRITE` (POST, PUT, PATCH) and the route, where
 *   `{id}` stands for one part of it. A route of BuddyPress is written
 *   without `/buddypress/v1/`, any other in full with its first slash.
 *   Reading always passes.
 * - `page`: component and action of a BuddyPress page (`settings/general`),
 *   `*` for every action.
 * - `bbpress`: the `action` of bbPress's forms and links.
 *
 * @since 1.7.0
 *
 * @param string $kind `ajax`, `rest`, `page` or `bbpress`.
 * @return array<string, true|callable>
 */
function communitykit_gate_rules( $kind ) {
	$rules = array();

	if ( 'ajax' === $kind ) {
		$rules = array_merge(
			array_fill_keys(
				array(
					// Reading: lists, "load more", suggestions, what a dialog shows.
					'activity_filter',
					'activity_get_older_updates',
					'activity_widget_filter',
					'blogs_filter',
					'forums_filter',
					'groups_filter',
					'members_filter',
					'messages_filter',
					'invite_filter',
					'requests_filter',
					'notifications_filter',
					'get_single_activity_content',
					'bp_nouveau_get_activity_objects',
					'groups_get_group_potential_invites',
					'messages_autocomplete_results',
					'messages_get_user_message_threads',
					'messages_get_thread_messages',
					'bp_get_suggestions',
					'bbp_reply_topic_forum',
					'bbp_suggest_topic',
					'bbp_suggest_user',
					'communitykit_audience_box',
					'communitykit_audience_mentions',
					'communitykit_edit_activity_form',
					'communitykit_mentions',
					'communitykit_reactions_members',
					'communitykit_reactions_state',
					// The member's own mailbox and notices: nobody else notices.
					'activity_clear_new_mentions',
					'messages_close_notice',
					'messages_dismiss_sitewide_notice',
					'messages_delete',
					'messages_exit',
					'messages_markread',
					'messages_markunread',
					'messages_read',
					'messages_unread',
					'messages_thread_read',
					'messages_star',
					'messages_unstar',
					// Protecting oneself, and answering a warning.
					'communitykit_privacy',
					'communitykit_acknowledge_warning',
					// Leaving.
					'friends_remove_friend',
					'friends_withdraw_friendship',
					'groups_leave_group',
				),
				true
			),
			array(
				'delete_activity'         => 'communitykit_gate_is_own_activity',
				'delete_activity_comment' => 'communitykit_gate_is_own_activity',
				'addremove_friend'        => 'communitykit_gate_is_unfriending',
				'joinleave_group'         => 'communitykit_gate_is_leaving_group',
			)
		);
	} elseif ( 'rest' === $kind ) {
		$rules = array(
			'WRITE notifications/{id}'        => true,
			'DELETE notifications/{id}'       => true,
			'WRITE sitewide-notices/dismiss'  => true,
			'WRITE messages/{id}'             => true,
			'WRITE messages/starred/{id}'     => true,
			'DELETE messages/{id}'            => true,
			'DELETE activity/{id}'            => 'communitykit_gate_rest_is_own_activity',
			'DELETE friends/{id}'             => 'communitykit_gate_rest_is_unfriending',
			'DELETE groups/{id}/members/{id}' => 'communitykit_gate_rest_is_self',
			'WRITE members/me'                => 'communitykit_gate_rest_is_account',
			'WRITE members/{id}'              => 'communitykit_gate_rest_is_account',
			'DELETE members/me'               => true,
			'DELETE members/{id}'             => 'communitykit_gate_rest_is_self',
			// Own comments may go, as own posts may.
			'DELETE /wp/v2/comments/{id}'     => true,
		);
	} elseif ( 'page' === $kind ) {
		$rules = array(
			'settings/*'            => true,
			'notifications/*'       => true,
			'messages/*'            => 'communitykit_gate_is_own_mailbox',
			'friends/remove-friend' => true,
			'friends/requests'      => 'communitykit_gate_is_withdrawing',
			'groups/leave-group'    => true,
			'activity/delete'       => 'communitykit_gate_is_own_activity',
		);
	} elseif ( 'bbpress' === $kind ) {
		$rules = array(
			'bbp-search-request'     => true,
			'bbp_mark_read'          => true,
			// The account: email and password. Names are held in gate-writes.php.
			'bbp-update-user'        => true,
			'bbp-update-user-email'  => true,
			'bbp_toggle_topic_trash' => 'communitykit_gate_is_own_forum_post',
			'bbp_toggle_reply_trash' => 'communitykit_gate_is_own_forum_post',
		);
	}

	/**
	 * Filters what a suspended member may still ask of BuddyPress, bbPress
	 * and CommunityKit. Add a request of your own that reads, or that
	 * concerns nobody but the member. Requests whose callbacks belong to
	 * another plugin are never refused and need no entry.
	 *
	 * @since 1.7.0
	 *
	 * @param array<string, true|callable> $rules Request => true, or a callable that decides (see communitykit_gate_rules()).
	 * @param string                       $kind  `ajax` (admin-ajax and admin-post), `rest`, `page` or `bbpress`.
	 */
	return (array) apply_filters( 'communitykit_suspended_allowed_actions', $rules, $kind );
}

/**
 * Whether a rule lets a request pass.
 *
 * @since 1.7.0
 * @access private
 *
 * @param mixed $rule    True, a callable, or anything else for no.
 * @param mixed ...$args For the callable.
 * @return bool
 */
function communitykit_gate_passes( $rule, ...$args ) {
	return true === $rule || ( is_callable( $rule ) && true === (bool) call_user_func_array( $rule, $args ) );
}

/**
 * A number from the request. Only used to decide whether to refuse; the code
 * that acts checks its own nonce.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string $key Name.
 * @return int
 */
function communitykit_gate_request_id( $key ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only read to refuse, see above.
	return isset( $_REQUEST[ $key ] ) && is_scalar( $_REQUEST[ $key ] ) ? absint( $_REQUEST[ $key ] ) : 0;
}

/**
 * Whether a post or reply is the current member's own.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int|string $activity_id Activity id; anything else: from the request or the address.
 * @return bool
 */
function communitykit_gate_is_own_activity( $activity_id = 0 ) {
	$id = is_numeric( $activity_id ) ? (int) $activity_id : 0;
	if ( ! $id ) {
		$id = wp_doing_ajax() ? communitykit_gate_request_id( 'id' ) : (int) bp_action_variable( 0 );
	}
	if ( ! $id || ! bp_is_active( 'activity' ) ) {
		return false;
	}

	$activity = new BP_Activity_Activity( $id );

	return get_current_user_id() === (int) $activity->user_id;
}

/**
 * Legacy has one action for adding, cancelling and ending a friendship: only
 * the last two pass.
 *
 * @since 1.7.0
 * @access private
 *
 * @param mixed $action    Unused: the action's name.
 * @param int   $member_id The other member; 0 = from the request.
 * @return bool
 */
function communitykit_gate_is_unfriending( $action = '', $member_id = 0 ) {
	$member_id = $member_id ? (int) $member_id : communitykit_gate_request_id( 'fid' );

	return $member_id && bp_is_active( 'friends' )
		&& in_array( BP_Friends_Friendship::check_is_friend( get_current_user_id(), $member_id ), array( 'is_friend', 'pending' ), true );
}

/**
 * Legacy has one action for joining and leaving a group: a member leaves.
 *
 * @since 1.7.0
 * @access private
 *
 * @return bool
 */
function communitykit_gate_is_leaving_group() {
	$group_id = communitykit_gate_request_id( 'gid' );

	return $group_id && bp_is_active( 'groups' ) && (bool) groups_is_user_member( get_current_user_id(), $group_id );
}

/**
 * Taking back a friend request one sent (friends/requests/cancel/{id}).
 * Accepting and rejecting wait: requests stay until the member is back.
 *
 * @since 1.7.0
 * @access private
 *
 * @return bool
 */
function communitykit_gate_is_withdrawing() {
	return bp_is_action_variable( 'cancel', 0 );
}

/**
 * Reading, deleting, starring and leaving conversations, but not writing
 * one, replying, or writing a notice.
 *
 * @since 1.7.0
 * @access private
 *
 * @return bool
 */
function communitykit_gate_is_own_mailbox() {
	if ( bp_is_current_action( 'compose' ) ) {
		return false;
	}
	if ( bp_is_current_action( 'notices' ) ) {
		return bp_is_action_variable( 'dismiss', 0 );
	}

	return ! ( bp_is_current_action( 'view' ) && bp_is_post_request() );
}

/**
 * Putting one's own topic or reply in the Trash, where the forum's roles
 * allow it.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string $action bbPress's action.
 * @return bool
 */
function communitykit_gate_is_own_forum_post( $action = '' ) {
	$post_id = communitykit_gate_request_id( 'bbp_toggle_topic_trash' === $action ? 'topic_id' : 'reply_id' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only read to refuse; bbPress checks its nonce.
	$sub = isset( $_GET['sub_action'] ) ? sanitize_key( wp_unslash( $_GET['sub_action'] ) ) : '';

	return $post_id && 'trash' === $sub && get_current_user_id() === (int) get_post_field( 'post_author', $post_id );
}

/**
 * REST: the post or reply is the member's own.
 *
 * @since 1.7.0
 * @access private
 *
 * @param WP_REST_Request $request Request.
 * @return bool
 */
function communitykit_gate_rest_is_own_activity( $request ) {
	return (int) $request['id'] > 0 && communitykit_gate_is_own_activity( (int) $request['id'] );
}

/**
 * REST: ends a friendship or takes back an own request (BuddyPress's route
 * also rejects a request with it).
 *
 * @since 1.7.0
 * @access private
 *
 * @param WP_REST_Request $request Request.
 * @return bool
 */
function communitykit_gate_rest_is_unfriending( $request ) {
	$member = get_user_by( 'id', (int) $request['id'] );

	return $member && communitykit_gate_is_unfriending( '', (int) $member->ID );
}

/**
 * REST: the route is about the member, not about somebody else.
 *
 * @since 1.7.0
 * @access private
 *
 * @param WP_REST_Request $request Request.
 * @return bool
 */
function communitykit_gate_rest_is_self( $request ) {
	$params = $request->get_url_params();

	return get_current_user_id() === (int) ( $params['user_id'] ?? $params['id'] ?? 0 );
}

/**
 * REST: changes the member's own email or password and nothing else (the
 * same route changes the name and the description, which others see).
 *
 * @since 1.7.0
 * @access private
 *
 * @param WP_REST_Request $request Request.
 * @return bool
 */
function communitykit_gate_rest_is_account( $request ) {
	$params = $request->get_url_params();
	if ( isset( $params['id'] ) && get_current_user_id() !== (int) $params['id'] ) {
		return false;
	}

	$sent = array_merge( (array) $request->get_query_params(), (array) $request->get_body_params(), (array) $request->get_json_params() );

	return ! array_diff( array_keys( $sent ), array( 'id', 'email', 'password', 'context', '_locale', '_wpnonce', '_method', '_fields', 'rest_route' ) );
}

/*
 * ---------------------------------------------------------------------------
 * Whose code is it
 * ---------------------------------------------------------------------------
 */

/**
 * Whether a callback belongs to BuddyPress, bbPress or this plugin (with
 * CommunityKit Pro): by its name, or, for names without a prefix (groups_screen_group_home()) and for
 * closures, by the folder of its file.
 *
 * @since 1.7.0
 * @access private
 *
 * @param mixed $callback Callback.
 * @return bool
 */
function communitykit_gate_is_community_callback( $callback ) {
	try {
		if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
			$callback = explode( '::', $callback, 2 );
		}
		if ( is_array( $callback ) && isset( $callback[0] ) ) {
			$name       = is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0];
			$reflection = new ReflectionClass( $name );
		} elseif ( is_string( $callback ) || $callback instanceof Closure ) {
			$name       = is_string( $callback ) ? $callback : '';
			$reflection = new ReflectionFunction( $callback );
		} elseif ( is_object( $callback ) ) {
			$name       = get_class( $callback );
			$reflection = new ReflectionClass( $callback );
		} else {
			return false;
		}
	} catch ( ReflectionException $e ) {
		return false;
	}

	if ( preg_match( '/^(bp_|bbp_|communitykit_)/i', $name ) ) {
		return true;
	}

	$file = wp_normalize_path( (string) $reflection->getFileName() );
	$dirs = array( COMMUNITYKIT_DIR, $GLOBALS['bp']->plugin_dir );
	if ( function_exists( 'bbpress' ) ) {
		$dirs[] = bbpress()->plugin_dir;
	}

	/**
	 * Filters the folders whose code a suspended member is kept from:
	 * CommunityKit Pro adds its own. Functions and classes that start with
	 * communitykit_ count wherever they are.
	 *
	 * @since 3.0.0
	 *
	 * @param string[] $dirs Folders.
	 */
	$dirs = (array) apply_filters( 'communitykit_gate_community_dirs', $dirs );
	foreach ( $dirs as $dir ) {
		// A worktree or a symlinked plugin folder has two names.
		foreach ( array( $dir, (string) realpath( $dir ) ) as $path ) {
			if ( '' !== $path && 0 === strpos( $file, trailingslashit( wp_normalize_path( $path ) ) ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Whether one of the callbacks of a hook belongs to BuddyPress, bbPress or
 * this plugin.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string $hook Hook.
 * @return bool
 */
function communitykit_gate_is_community_hook( $hook ) {
	global $wp_filter;

	if ( ! isset( $wp_filter[ $hook ] ) ) {
		return false;
	}
	foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			if ( 'communitykit_gate_ajax' !== $callback['function'] && communitykit_gate_is_community_callback( $callback['function'] ) ) {
				return true;
			}
		}
	}

	return false;
}

/*
 * ---------------------------------------------------------------------------
 * wp-admin: AJAX, admin-post, the profile screen
 * ---------------------------------------------------------------------------
 */

/**
 * Stands in front of the AJAX or admin-post action of this request. The
 * decision waits until the action fires: BuddyPress Nouveau registers its
 * AJAX actions on admin_init 12.
 *
 * @since 1.7.0
 */
function communitykit_gate_admin() {
	if ( ! communitykit_is_suspended() ) {
		return;
	}

	// phpcs:disable WordPress.Security.NonceVerification -- Only read to refuse; the code that acts checks its own nonce.
	$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
	$page   = isset( $_REQUEST['page'] ) && is_string( $_REQUEST['page'] ) ? sanitize_key( $_REQUEST['page'] ) : '';
	// phpcs:enable WordPress.Security.NonceVerification

	$prefix = '';
	if ( wp_doing_ajax() ) {
		$prefix = 'wp_ajax_';
	} elseif ( 'admin-post.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
		$prefix = 'admin_post_';
	}
	if ( '' !== $prefix ) {
		if ( '' !== $action ) {
			add_action( $prefix . $action, 'communitykit_gate_ajax', PHP_INT_MIN );
		}
		return;
	}

	// BuddyPress's own profile screen (Users > Your Profile > Extended
	// Profile), and what a forum moderator does in the lists of topics.
	if ( ( 'bp-profile-edit' === $page && communitykit_gate_has_nonce() ) || 0 === strpos( $action, 'bbp_toggle_' ) ) {
		wp_die(
			esc_html( communitykit_suspension_sentence() ),
			'',
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}
}

/**
 * Whether the gate refuses an AJAX or admin-post action.
 *
 * @since 1.7.0
 *
 * @param string $action The action.
 * @param string $prefix `wp_ajax_` or `admin_post_`.
 * @return bool
 */
function communitykit_gate_refuses_ajax( $action, $prefix = 'wp_ajax_' ) {
	return communitykit_gate_is_community_hook( $prefix . $action )
		&& ! communitykit_gate_passes( communitykit_gate_rules( 'ajax' )[ $action ] ?? false, $action );
}

/**
 * Refuses the AJAX or admin-post action that is about to run.
 *
 * @since 1.7.0
 * @access private
 */
function communitykit_gate_ajax() {
	$hook   = (string) current_action();
	$prefix = 0 === strpos( $hook, 'admin_post_' ) ? 'admin_post_' : 'wp_ajax_';
	$action = substr( $hook, strlen( $prefix ) );
	if ( ! communitykit_is_suspended() || ! communitykit_gate_refuses_ajax( $action, $prefix ) ) {
		return;
	}

	if ( 'admin_post_' === $prefix ) {
		communitykit_gate_redirect();
	}

	$answer = communitykit_gate_ajax_answer( $action );
	if ( is_array( $answer['body'] ) ) {
		wp_send_json_error( $answer['body'], $answer['status'] );
	}

	echo wp_kses_post( $answer['body'] );
	wp_die();
}

/**
 * The refusal of an AJAX action in the form its script reads.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string $action The action.
 * @return array{status: int, body: array<string, string>|string} An array is sent as a JSON error, a text as it is.
 */
function communitykit_gate_ajax_answer( $action ) {
	$sentence = communitykit_suspension_sentence();

	// This plugin's scripts read `message`, whatever the status; so does
	// MediaKit's uploader, whose request is refused here while Posting
	// Rules looks at it too. Its other requests ask the photo permissions
	// (gate-writes.php).
	if ( 0 === strpos( $action, 'communitykit_' ) || 0 === strpos( $action, 'mediakit_bp_' ) ) {
		return array(
			'status' => 403,
			'body'   => array(
				'message' => $sentence,
				'code'    => 'communitykit_suspended',
			),
		);
	}

	// BuddyPress's scripts read the answer only when the status is 200.
	// Its uploader and Nouveau's post form show `message`; Nouveau's
	// messages and invitations show `feedback` as text, with its `type`;
	// the rest of Nouveau puts `feedback` into the page as it is.
	if ( 0 === strpos( $action, 'bp_avatar_' ) || 0 === strpos( $action, 'bp_cover_image_' ) || communitykit_is_nouveau() ) {
		$plain = 0 === strpos( $action, 'messages_' ) || in_array( $action, array( 'groups_send_group_invites', 'groups_delete_group_invite' ), true );

		return array(
			'status' => 200,
			'body'   => array(
				'message'  => $sentence,
				'feedback' => $plain ? $sentence : '<div class="bp-feedback error bp-ajax-message"><span class="bp-icon" aria-hidden="true"></span><p>' . esc_html( $sentence ) . '</p></div>',
				'type'     => 'error',
			),
		);
	}

	// Legacy puts these answers in the place of the button.
	if ( in_array( $action, array( 'addremove_friend', 'joinleave_group', 'groups_invite_user', 'activity_mark_fav', 'activity_mark_unfav' ), true ) ) {
		return array(
			'status' => 200,
			'body'   => esc_html( $sentence ),
		);
	}

	return array(
		'status' => 200,
		'body'   => '-1<div id="message" class="error bp-ajax-message"><p>' . esc_html( $sentence ) . '</p></div>',
	);
}

/*
 * ---------------------------------------------------------------------------
 * REST
 * ---------------------------------------------------------------------------
 */

/**
 * Whether the gate refuses a REST request.
 *
 * @since 1.7.0
 *
 * @param WP_REST_Request      $request Request.
 * @param array<string, mixed> $handler The route's handler.
 * @return bool
 */
function communitykit_gate_refuses_rest( $request, $handler = array() ) {
	$method = strtoupper( (string) $request->get_method() );
	if ( in_array( $method, array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
		return false;
	}

	$route = untrailingslashit( (string) $request->get_route() );
	if ( preg_match( '#^/buddypress/v\d+/(.+)$#', $route, $match ) ) {
		$route = $match[1];
	} elseif ( 0 === strpos( $route, '/wp/' ) ) {
		// WordPress's own routes: only comments are the community's. bbPress
		// answers for WordPress's media route, which authors need.
		if ( ! preg_match( '#^/wp/v\d+/comments(/|$)#', $route ) ) {
			return false;
		}
	} elseif ( 0 !== strpos( $route, '/buddypress/' ) && ! communitykit_gate_is_community_callback( $handler['callback'] ?? null ) ) {
		return false;
	}

	$asked = ( 'DELETE' === $method ? 'DELETE ' : 'WRITE ' ) . $route;
	$rules = communitykit_gate_rules( 'rest' );
	if ( isset( $rules[ $asked ] ) ) {
		return ! communitykit_gate_passes( $rules[ $asked ], $request );
	}
	foreach ( $rules as $pattern => $rule ) {
		if ( preg_match( '#^' . str_replace( '\{id\}', '[^/]+', preg_quote( $pattern, '#' ) ) . '$#', $asked ) ) {
			return ! communitykit_gate_passes( $rule, $request );
		}
	}

	return true;
}

/**
 * Refuses a REST request before its permission check, however the member
 * logged in. A batch asks for each of its requests.
 *
 * @since 1.7.0
 *
 * @param mixed                $response Answer so far.
 * @param array<string, mixed> $handler  The route's handler.
 * @param WP_REST_Request      $request  Request.
 * @return mixed
 */
function communitykit_gate_rest( $response, $handler, $request ) {
	if ( is_wp_error( $response ) || ! communitykit_is_suspended() || ! communitykit_gate_refuses_rest( $request, (array) $handler ) ) {
		return $response;
	}

	return new WP_Error( 'communitykit_suspended', communitykit_suspension_sentence(), array( 'status' => 403 ) );
}

/*
 * ---------------------------------------------------------------------------
 * Links and forms
 * ---------------------------------------------------------------------------
 */

/**
 * Whether the request carries a nonce. Everything BuddyPress writes from a
 * page, by POST or by a link, checks one, so a request without any (a
 * search, a filter, a form of another plugin) changes nothing there.
 *
 * Why every key and not a list of names: this only decides whether to
 * refuse a suspended member's request before BuddyPress handles it. The
 * nonce fields of BuddyPress and of the plugins that build on it have many
 * names (_wpnonce, _wpnonce_post_update, _bp_as_nonce, nonce, and others of
 * their own), and a name missing from a list would let a suspended member
 * write. Only the names of the keys are read, never a value; nothing is
 * stored or printed, and no nonce is checked here (BuddyPress checks its own).
 *
 * @since 1.7.0
 * @access private
 *
 * @return bool
 */
function communitykit_gate_has_nonce() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Only the key names are read, to refuse a suspended member; see the function's description.
	foreach ( array_merge( array_keys( $_GET ), array_keys( $_POST ) ) as $key ) {
		if ( false !== stripos( (string) $key, 'nonce' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether the page is another plugin's: its own tab on a profile or in a
 * group. Its forms are its own matter.
 *
 * @since 1.7.0
 * @access private
 *
 * @return bool
 */
function communitykit_gate_is_foreign_screen() {
	$bp    = buddypress();
	$items = array();
	if ( bp_is_user() ) {
		$items = (array) $bp->members->nav->get_secondary(
			array(
				'parent_slug' => bp_current_component(),
				'slug'        => bp_current_action(),
			),
			false
		);
		if ( ! array_filter( $items ) ) {
			$items = (array) $bp->members->nav->get_primary( array( 'slug' => bp_current_component() ), false );
		}
	} elseif ( bp_is_active( 'groups' ) && bp_is_group() ) {
		$manage = bp_is_current_action( 'admin' );
		$items  = (array) $bp->groups->nav->get_secondary(
			array(
				'parent_slug' => bp_get_current_group_slug() . ( $manage ? '_manage' : '' ),
				'slug'        => $manage ? bp_action_variable( 0 ) : bp_current_action(),
			),
			false
		);
	}

	$item = current( array_filter( $items ) );

	return is_object( $item ) && ! empty( $item->screen_function ) && is_callable( $item->screen_function )
		&& ! communitykit_gate_is_community_callback( $item->screen_function );
}

/**
 * Whether the gate refuses what this page request asks.
 *
 * @since 1.7.0
 *
 * @return bool
 */
function communitykit_gate_refuses_page() {
	$action = isset( $_GET['action'] ) && is_string( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
	if ( '' !== $action && communitykit_gate_refuses_bbpress( $action ) ) {
		// bbPress's favorites and subscriptions on a profile.
		return true;
	}

	// This plugin's own links and forms work on every page.
	foreach ( COMMUNITYKIT_GATE_ARGUMENTS as $argument ) {
		if ( isset( $_REQUEST[ $argument ] ) ) {
			return true;
		}
	}
	if ( isset( $_REQUEST['communitykit_privacy'], $_REQUEST['_communitykit_privacy_nonce'] ) && communitykit_is_module_active( 'privacy' )
		&& in_array( $_REQUEST['communitykit_privacy'], array( 'block', 'unblock', 'mute', 'unmute' ), true )
		&& is_string( $_REQUEST['_communitykit_privacy_nonce'] )
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_communitykit_privacy_nonce'] ) ), 'communitykit_privacy_' . communitykit_gate_request_id( 'member' ) )
	) {
		// Block and Mute answers these itself and ends the request, before
		// anything of BuddyPress runs.
		return false;
	}

	$component = (string) bp_current_component();
	if ( ( '' === $component && ! is_buddypress() ) || ! communitykit_gate_has_nonce() || communitykit_gate_is_foreign_screen() ) {
		return false;
	}

	// A site can rename the slugs; the rules know the components.
	foreach ( array( 'activity', 'friends', 'groups', 'messages', 'notifications', 'settings' ) as $id ) {
		if ( bp_is_current_component( $id ) ) {
			$component = $id;
			break;
		}
	}
	$rules = communitykit_gate_rules( 'page' );

	return ! communitykit_gate_passes( $rules[ $component . '/' . bp_current_action() ] ?? $rules[ $component . '/*' ] ?? false );
}

/**
 * Refuses a link or form on a page, before BuddyPress acts on it.
 *
 * @since 1.7.0
 */
function communitykit_gate_page() {
	if ( communitykit_is_suspended() && communitykit_gate_refuses_page() ) {
		communitykit_gate_redirect();
	}
}

/**
 * Whether the gate refuses an action of bbPress's forms and links. Other
 * plugins may use bbPress's hook for their own: those pass.
 *
 * @since 1.7.0
 *
 * @param string $action The action.
 * @return bool
 */
function communitykit_gate_refuses_bbpress( $action ) {
	$action = (string) $action;
	if ( function_exists( 'bbp_is_ajax' ) && bbp_is_ajax() && communitykit_gate_is_community_hook( 'bbp_ajax_' . $action ) ) {
		// `favorite` and `subscription`: no prefix.
		return true;
	}

	return 1 === preg_match( '/^bbp[-_]/', $action )
		&& ! communitykit_gate_passes( communitykit_gate_rules( 'bbpress' )[ $action ] ?? false, $action );
}

/**
 * Refuses a form, link or AJAX request of bbPress.
 *
 * @since 1.7.0
 *
 * @param string $action The action.
 */
function communitykit_gate_bbpress( $action = '' ) {
	if ( ! communitykit_is_suspended() || ! communitykit_gate_refuses_bbpress( (string) $action ) ) {
		return;
	}

	if ( function_exists( 'bbp_is_ajax' ) && bbp_is_ajax() ) {
		bbp_ajax_response( false, esc_html( communitykit_suspension_sentence() ), 403 );
	}
	communitykit_gate_redirect();
}

/**
 * Answers a link or form: the sentence as BuddyPress's notice, on the page
 * the member came from. Ends the request.
 *
 * @since 1.7.0
 * @access private
 */
function communitykit_gate_redirect() {
	$back = wp_validate_redirect( (string) wp_get_raw_referer(), '' );

	// Without the nonce, or the page would be refused again.
	$query = array();
	wp_parse_str( (string) wp_parse_url( $back, PHP_URL_QUERY ), $query );
	foreach ( array_keys( $query ) as $key ) {
		if ( false !== stripos( (string) $key, 'nonce' ) || in_array( $key, COMMUNITYKIT_GATE_ARGUMENTS, true ) ) {
			$back = remove_query_arg( $key, $back );
		}
	}
	// A link opened by its address has no page to go back to.
	if ( '' === $back ) {
		$back = bp_loggedin_user_url();
	}

	bp_core_add_message( communitykit_suspension_sentence(), 'error' );
	bp_core_redirect( $back );
}
