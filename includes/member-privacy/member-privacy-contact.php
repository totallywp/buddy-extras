<?php
/**
 * Member Privacy: who may send a member a friend request and who may start a
 * private conversation with them, at every way in: the buttons, the AJAX
 * handlers of both template packs, the forms and links without JavaScript
 * and the REST API. Loaded only while the module is active.
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks both.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_contact_setup() {
	if ( bp_is_active( 'friends' ) ) {
		add_filter( 'bp_get_add_friend_button', 'communitykit_member_privacy_friend_button' );
		add_action( 'wp_ajax_friends_add_friend', 'communitykit_member_privacy_ajax_request', 1 );
		add_action( 'wp_ajax_addremove_friend', 'communitykit_member_privacy_ajax_request', 1 );
		add_action( 'bp_actions', 'communitykit_member_privacy_action_request', 1 );
		add_filter( 'bp_rest_friends_create_item_permissions_check', 'communitykit_member_privacy_rest_request', 10, 2 );
		add_action( 'friends_friendship_requested', 'communitykit_member_privacy_requested', 1, 3 );
	}

	if ( bp_is_active( 'messages' ) ) {
		add_filter( 'bp_get_send_message_button_args', 'communitykit_member_privacy_message_button' );
		// Before BuddyPress reads its messages (5) and sends (10).
		add_action( 'bp_actions', 'communitykit_member_privacy_compose', 4 );
		add_filter( 'bp_messages_recipients', 'communitykit_member_privacy_ajax_recipients' );
		add_filter( 'bp_rest_messages_create_item_permissions_check', 'communitykit_member_privacy_rest_message', 10, 2 );
		add_action( 'messages_message_before_save', 'communitykit_member_privacy_before_message', 5 );
		add_filter( 'bp_members_suggestions_query_args', 'communitykit_member_privacy_recipient_suggestions' );
	}
}

/*
 * ---------------------------------------------------------------------------
 * Friend requests
 * ---------------------------------------------------------------------------
 */

/**
 * Whether a friend request is a new one that the member asked does not take.
 * A request or a friendship that exists is no new request: it can still be
 * withdrawn, answered or ended. A block is left to the Privacy module, which
 * refuses without saying why.
 *
 * @since 1.6.0
 *
 * @param int $initiator_id Who asks.
 * @param int $member_id    Who is asked.
 * @return bool
 */
function communitykit_member_privacy_refuses_request( $initiator_id, $member_id ) {
	return $initiator_id > 0 && $member_id > 0 && $initiator_id !== $member_id
		&& ! communitykit_member_can_be_befriended( $member_id, $initiator_id )
		&& communitykit_can_interact( $initiator_id, $member_id, 'friend_request' )
		&& 'not_friends' === friends_check_friendship_status( $initiator_id, $member_id );
}

/**
 * What a refused request answers.
 *
 * @since 1.6.0
 *
 * @param int $member_id Who was asked.
 * @return string
 */
function communitykit_member_privacy_request_text( $member_id ) {
	/* translators: %s: member's name. */
	return sprintf( __( '%s does not take friend requests from you.', 'communitykit-for-buddypress' ), bp_core_get_user_displayname( $member_id ) );
}

/**
 * No Add Friend button where the request would be refused. The other states
 * of the button (requested, friends) stay.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed> $button Button arguments.
 * @return array<string, mixed>
 */
function communitykit_member_privacy_friend_button( $button ) {
	if ( ! isset( $button['id'], $button['link_id'] ) || 'not_friends' !== $button['id'] ) {
		return $button;
	}
	$member_id = (int) str_replace( 'friend-', '', $button['link_id'] );

	return is_user_logged_in() && ! communitykit_member_can_be_befriended( $member_id ) ? array() : $button;
}

/**
 * Refuses a request by AJAX, before BuddyPress's handler: Nouveau
 * (friends_add_friend) and Legacy (addremove_friend).
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_ajax_request() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only reads whom; BuddyPress's handler checks the nonce, this only refuses.
	$member_id = isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : ( isset( $_POST['fid'] ) ? absint( $_POST['fid'] ) : 0 );
	if ( ! communitykit_member_privacy_refuses_request( (int) bp_loggedin_user_id(), $member_id ) ) {
		return;
	}

	$text = communitykit_member_privacy_request_text( $member_id );
	if ( 'wp_ajax_friends_add_friend' === current_action() ) {
		wp_send_json_error( array( 'feedback' => '<div class="bp-feedback error"><span class="bp-icon" aria-hidden="true"></span><p>' . esc_html( $text ) . '</p></div>' ) );
	}

	echo esc_html( $text );
	exit;
}

/**
 * Refuses a request by its link, without JavaScript.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_action_request() {
	if ( ! bp_is_friends_component() || ! bp_is_current_action( 'add-friend' ) ) {
		return;
	}

	$member_id = (int) bp_action_variable( 0 );
	if ( communitykit_member_privacy_refuses_request( (int) bp_loggedin_user_id(), $member_id ) ) {
		bp_core_add_message( communitykit_member_privacy_request_text( $member_id ), 'error' );
		bp_core_redirect( wp_get_referer() ? wp_get_referer() : bp_loggedin_user_url() );
	}
}

/**
 * Refuses a request through the REST API.
 *
 * @since 1.6.0
 *
 * @param true|WP_Error   $retval  Permission.
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function communitykit_member_privacy_rest_request( $retval, $request ) {
	$initiator_id = (int) $request->get_param( 'initiator_id' );
	$member_id    = (int) $request->get_param( 'friend_id' );
	if ( true === $retval && communitykit_member_privacy_refuses_request( $initiator_id ? $initiator_id : (int) bp_loggedin_user_id(), $member_id ) ) {
		return new WP_Error( 'communitykit_member_privacy_request', communitykit_member_privacy_request_text( $member_id ), array( 'status' => rest_authorization_required_code() ) );
	}

	return $retval;
}

/**
 * The last line: a request made by any other code (friends_add_friend() has
 * no hook to refuse) is taken back at once, without a notification or an
 * email.
 *
 * @since 1.6.0
 *
 * @param int $id           Friendship id.
 * @param int $initiator_id Who asked.
 * @param int $member_id    Who was asked.
 */
function communitykit_member_privacy_requested( $id, $initiator_id, $member_id ) {
	if ( communitykit_member_can_be_befriended( (int) $member_id, (int) $initiator_id ) ) {
		return;
	}

	$friendship = new BP_Friends_Friendship( (int) $id );
	$friendship->delete();

	$tell = array( 'friends_notification_new_request', 'bp_friends_friendship_requested_notification' );
	foreach ( $tell as $callback ) {
		if ( remove_action( 'friends_friendship_requested', $callback, 10 ) ) {
			add_action(
				'friends_friendship_requested',
				static function () use ( $callback ) {
					// Back in place for the next request.
					if ( ! has_action( 'friends_friendship_requested', $callback ) ) {
						add_action( 'friends_friendship_requested', $callback, 10, 3 );
					}
				},
				100
			);
		}
	}
}

/*
 * ---------------------------------------------------------------------------
 * Private messages
 * ---------------------------------------------------------------------------
 */

/**
 * The members among some recipients that a member cannot start a
 * conversation with. A block is left to the Privacy module, which does not
 * say who blocked whom.
 *
 * @since 1.6.0
 *
 * @param array<int, mixed> $recipients Mention names, logins or ids, as BuddyPress takes them.
 * @param int|null          $sender_id  Who writes (null: the current member).
 * @return int[]
 */
function communitykit_member_privacy_refused_recipients( $recipients, $sender_id = null ) {
	$refused = array();
	$sender  = null === $sender_id ? (int) bp_loggedin_user_id() : (int) $sender_id;
	foreach ( (array) $recipients as $recipient ) {
		$recipient = trim( (string) $recipient, " \t\n\r@" );
		if ( '' === $recipient ) {
			continue;
		}
		$id = bp_is_username_compatibility_mode() ? (int) bp_core_get_userid( urldecode( $recipient ) ) : (int) bp_core_get_userid_from_nicename( $recipient );
		if ( ! $id && is_numeric( $recipient ) ) {
			$id = (int) $recipient;
		}
		if ( $id && get_userdata( $id ) && ! communitykit_member_can_be_messaged( $id, $sender ) && communitykit_can_interact( $sender, $id, 'message' ) ) {
			$refused[ $id ] = $id;
		}
	}

	return array_values( $refused );
}

/**
 * The sentence that names who cannot be written to.
 *
 * @since 1.6.0
 *
 * @param int[] $refused Members.
 * @param bool  $sending Whether a message was being sent.
 * @return string
 */
function communitykit_member_privacy_message_text( $refused, $sending = true ) {
	$names = wp_sprintf( '%l', array_map( 'bp_core_get_user_displayname', $refused ) );
	$count = count( $refused );
	if ( $sending ) {
		/* translators: %s: one name, or a list of names. */
		return sprintf( _n( 'Your message was not sent: %s does not take private messages from you.', 'Your message was not sent: %s do not take private messages from you.', $count, 'communitykit-for-buddypress' ), $names );
	}

	/* translators: %s: one name, or a list of names. */
	return sprintf( _n( '%s does not take private messages from you.', '%s do not take private messages from you.', $count, 'communitykit-for-buddypress' ), $names );
}

/**
 * No Private Message button where a message would be refused.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed> $args Button arguments.
 * @return array<string, mixed>
 */
function communitykit_member_privacy_message_button( $args ) {
	global $members_template;

	$member_id = isset( $members_template->member->ID ) ? (int) $members_template->member->ID : (int) bp_displayed_user_id();

	return $member_id && is_user_logged_in() && ! communitykit_member_can_be_messaged( $member_id ) ? array() : $args;
}

/**
 * The compose screen. Its address with `?r=name` does not fill in who cannot
 * be written to, in either pack (Nouveau's script reads the address itself,
 * so the name is taken out of it). And a message sent from BuddyPress's form
 * without JavaScript is refused before BuddyPress handles it: the screen
 * shows again with everything that was typed, of any length (BuddyPress
 * keeps it in cookies, which a long text does not fit in).
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_compose() {
	if ( ! bp_is_messages_component() ) {
		return;
	}

	$asked = isset( $_GET['r'] ) && is_string( $_GET['r'] ) ? sanitize_text_field( wp_unslash( $_GET['r'] ) ) : '';
	if ( '' !== $asked && ! bp_is_post_request() ) {
		$names   = preg_split( '/[\s,]+/', $asked, -1, PREG_SPLIT_NO_EMPTY );
		$refused = communitykit_member_privacy_refused_recipients( $names );
		if ( $refused ) {
			$left = array_filter(
				$names,
				static function ( $name ) {
					return ! communitykit_member_privacy_refused_recipients( array( $name ) );
				}
			);
			bp_core_add_message( communitykit_member_privacy_message_text( $refused, false ), 'error' );
			bp_core_redirect( $left ? add_query_arg( 'r', rawurlencode( implode( ' ', $left ) ) ) : remove_query_arg( 'r' ) );
		}

		return;
	}

	if ( ! bp_is_post_request() || ! bp_is_current_action( 'compose' ) || isset( $_POST['send-notice'] ) ) {
		return;
	}
	check_admin_referer( 'messages_send_message' );

	$typed      = isset( $_POST['send_to_usernames'] ) ? sanitize_text_field( wp_unslash( $_POST['send_to_usernames'] ) ) : '';
	$picked     = isset( $_POST['send-to-input'] ) ? sanitize_text_field( wp_unslash( $_POST['send-to-input'] ) ) : '';
	$recipients = preg_split( '/[\s,]+/', $typed . ' ' . $picked, -1, PREG_SPLIT_NO_EMPTY );
	$refused    = communitykit_member_privacy_refused_recipients( $recipients );
	if ( ! $refused ) {
		return;
	}

	remove_action( 'bp_actions', 'bp_messages_action_create_message' );
	// BuddyPress's form fills the subject and the text from the request, and
	// the names from here.
	$_COOKIE['bp_messages_send_to'] = implode( ' ', $recipients );
	bp_core_add_message( communitykit_member_privacy_message_text( $refused ), 'error' );
}

/**
 * Nouveau's composer: BuddyPress hands over the recipients right before it
 * sends, so the answer goes out here; the form stays as it is.
 *
 * @since 1.6.0
 *
 * @param array<int, mixed> $recipients Recipients.
 * @return array<int, mixed>
 */
function communitykit_member_privacy_ajax_recipients( $recipients ) {
	$refused = wp_doing_ajax() ? communitykit_member_privacy_refused_recipients( $recipients ) : array();
	if ( $refused ) {
		wp_send_json_error(
			array(
				'feedback' => esc_html( communitykit_member_privacy_message_text( $refused ) ),
				'type'     => 'error',
			)
		);
	}

	return $recipients;
}

/**
 * Refuses a new conversation through the REST API.
 *
 * @since 1.6.0
 *
 * @param true|WP_Error   $retval  Permission.
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function communitykit_member_privacy_rest_message( $retval, $request ) {
	if ( true !== $retval || $request->get_param( 'id' ) ) {
		return $retval;
	}

	$sender_id = (int) $request->get_param( 'sender_id' );
	$refused   = communitykit_member_privacy_refused_recipients( (array) $request->get_param( 'recipients' ), $sender_id ? $sender_id : null );
	if ( $refused ) {
		return new WP_Error( 'communitykit_member_privacy_message', communitykit_member_privacy_message_text( $refused ), array( 'status' => rest_authorization_required_code() ) );
	}

	return $retval;
}

/**
 * The last line, for a message sent by any other code: a new conversation
 * with a member who does not take it is not stored. A reply (the thread
 * exists) always goes on.
 *
 * @since 1.6.0
 *
 * @param BP_Messages_Message $message Message about to be saved.
 */
function communitykit_member_privacy_before_message( $message ) {
	if ( ! empty( $message->thread_id ) ) {
		return;
	}
	foreach ( (array) $message->recipients as $recipient ) {
		$member_id = is_object( $recipient ) ? (int) $recipient->user_id : (int) $recipient;
		if ( ! communitykit_member_can_be_messaged( $member_id, (int) $message->sender_id ) ) {
			$message->recipients = array();

			return;
		}
	}
}

/**
 * The field "Send to" does not suggest who cannot be written to. BuddyPress
 * asks for recipients the way it asks for @mentions, so what tells them
 * apart is the page the question comes from.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed>|WP_Error $args Query arguments.
 * @return array<string, mixed>|WP_Error
 */
function communitykit_member_privacy_recipient_suggestions( $args ) {
	if ( is_array( $args ) && communitykit_member_privacy_picks_recipients() ) {
		add_filter( 'bp_user_query_uid_clauses', 'communitykit_member_privacy_recipient_query', 30, 2 );
		$args['communitykit_recipients'] = true;
	}

	return $args;
}

/**
 * Whether the request asks for recipients of a private message.
 *
 * @since 1.6.0
 *
 * @return bool
 */
function communitykit_member_privacy_picks_recipients() {
	if ( doing_action( 'wp_ajax_messages_autocomplete_results' ) || bp_is_messages_component() ) {
		return true;
	}

	$from = wp_doing_ajax() ? (string) wp_get_raw_referer() : '';
	$path = '' === $from ? '' : (string) wp_parse_url( $from, PHP_URL_PATH );
	$own  = (string) wp_parse_url( bp_loggedin_user_url( bp_members_get_path_chunks( array( bp_get_messages_slug() ) ) ), PHP_URL_PATH );

	return '' !== $path && '' !== $own && 0 === strpos( trailingslashit( $path ), trailingslashit( $own ) );
}

/**
 * Leaves out of that one query who cannot be written to.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed> $sql   Clauses.
 * @param BP_User_Query        $query Query.
 * @return array<string, mixed>
 */
function communitykit_member_privacy_recipient_query( $sql, $query ) {
	if ( empty( $query->query_vars['communitykit_recipients'] ) ) {
		return $sql;
	}

	remove_filter( 'bp_user_query_uid_clauses', 'communitykit_member_privacy_recipient_query', 30 );
	$viewer_id = (int) bp_loggedin_user_id();
	if ( ! communitykit_visibility_is_moderator( $viewer_id ) ) {
		$column  = 'u.' . ( 'user_id' === $query->uid_name ? 'user_id' : 'ID' );
		$refuses = communitykit_member_privacy_answers_sql( $column, array( array( 'messages', 'nobody' ), array( 'messages', 'friends', 'friends' ) ), $viewer_id );
		if ( '' !== $refuses ) {
			$sql['where'][] = 'NOT ' . $refuses;
		}
	}

	return $sql;
}
