<?php
/**
 * Safety: what a suspended member is not offered. The refusing is in
 * gate.php and gate-writes.php; this only leaves out what would be refused,
 * with a line in the place of a form.
 *
 * Everything hangs on BuddyPress's, bbPress's and this plugin's own hooks,
 * for the three setups alike (bp-legacy, Nouveau, Buddy Classic). For anybody
 * else nothing is hooked and nothing is printed.
 *
 * What stays: reading, Report, Block, Mute, Delete on an own post, Leave
 * Group, Cancel Friendship, removing an own photo tag, the Privacy page,
 * notifications and the account settings.
 *
 * @package CommunityKit
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Before the navigation is set up (bp_init 6).
add_action( 'bp_init', 'communitykit_gate_ui_start', 1 );

/**
 * Hooks the changes to the pages, for a suspended member only.
 *
 * @since 1.7.0
 */
function communitykit_gate_ui_start() {
	if ( ! communitykit_is_suspended() ) {
		return;
	}

	// Forms: a line in their place.
	add_filter( 'bp_get_template_part', 'communitykit_gate_ui_template', 99, 4 );
	add_action( 'comment_form_before', 'communitykit_gate_ui_comment_form_start', 0 );
	add_action( 'comment_form_after', 'communitykit_gate_ui_comment_form_end', PHP_INT_MAX );
	add_filter( 'comment_reply_link', '__return_empty_string', 99 );

	// The scripts of the photo and cover screens look for their form.
	add_filter( 'bp_avatar_is_front_edit', '__return_false', 99 );
	add_filter( 'bp_attachments_cover_image_is_edit', '__return_false', 99 );

	// Under posts and replies.
	add_action( 'bp_init', 'communitykit_gate_ui_registries', 99 );
	add_filter( 'bp_activity_can_comment', 'communitykit_gate_ui_can_comment', 99 );
	add_filter( 'bp_activity_can_comment_reply', '__return_false', 99 );
	add_filter( 'bp_activity_can_favorite', 'communitykit_gate_ui_can_favorite', 99 );
	add_action( 'bp_before_activity_entry_comments', 'communitykit_gate_ui_summary_start', 0 );
	add_action( 'bp_before_activity_entry_comments', 'communitykit_gate_ui_replies_start', PHP_INT_MAX );
	add_filter( 'bp_activity_recurse_comments_start_ul', 'communitykit_gate_ui_replies_end', 0 );
	add_action( 'bp_after_activity_entry_comments', 'communitykit_gate_ui_entry_end', 0 );
	add_filter( 'mediakit_bp_photos_viewer_post_data', 'communitykit_gate_ui_photo_viewer', 99 );

	// Members.
	add_filter( 'bp_get_add_friend_button', 'communitykit_gate_ui_friend_button', 99 );
	add_filter( 'bp_get_send_message_button_args', '__return_empty_array', 99 );
	add_filter( 'bp_get_send_public_message_button', '__return_empty_array', 99 );
	add_filter( 'communitykit_following_button_args', '__return_null', 99 );
	add_filter( 'bp_nouveau_get_members_buttons', 'communitykit_gate_ui_nouveau_buttons', 99 );

	// Groups.
	add_filter( 'bp_get_group_join_button', 'communitykit_gate_ui_group_button', 99 );
	add_filter( 'bp_nouveau_get_groups_buttons', 'communitykit_gate_ui_nouveau_buttons', 99 );
	add_filter( 'bp_get_group_create_button', '__return_empty_array', 99 );
	add_filter( 'bp_user_can_create_groups', '__return_false', 99 );
	add_filter( 'bp_groups_user_can_send_invites', '__return_false', 99 );

	// Messages: the Compose tab (Nouveau opens its form without a new page).
	add_filter( 'bp_get_options_nav_compose', '__return_empty_string', 99 );
	add_filter( 'bp_nouveau_get_nav', 'communitykit_gate_ui_nouveau_nav', 99 );
	add_action( 'admin_bar_menu', 'communitykit_gate_ui_admin_bar', 999 );

	// Forums.
	add_filter( 'bbp_current_user_can_publish_topics', '__return_false', 99 );
	add_filter( 'bbp_current_user_can_publish_replies', '__return_false', 99 );
	add_filter( 'bbp_current_user_can_access_create_topic_form', '__return_false', 99 );
	add_filter( 'bbp_current_user_can_access_create_reply_form', '__return_false', 99 );
	add_filter( 'bbp_topic_admin_links', 'communitykit_gate_ui_forum_links', 99 );
	add_filter( 'bbp_reply_admin_links', 'communitykit_gate_ui_forum_links', 99 );
	add_filter( 'edit_post_link', 'communitykit_gate_ui_edit_post_link', 99, 2 );
	foreach ( array( 'bbp_get_user_favorites_link', 'bbp_get_user_subscribe_link', 'bbp_get_topic_favorite_link', 'bbp_get_topic_subscribe_link', 'bbp_get_forum_subscribe_link' ) as $link ) {
		add_filter( $link, '__return_empty_string', 99 );
	}

	add_action( 'wp_enqueue_scripts', 'communitykit_gate_ui_style' );
	add_action( 'wp_body_open', 'communitykit_gate_ui_message', 20 );
}

/*
 * ---------------------------------------------------------------------------
 * The lines in the place of a form
 * ---------------------------------------------------------------------------
 */

/**
 * The day a suspension ends, without the year when the site writes the
 * month as a word ("24 December"), unless it is more than ten months away.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int $until Unix time.
 * @return string
 */
function communitykit_gate_ui_day( $until ) {
	$format = (string) get_option( 'date_format' );
	if ( $until - time() < 300 * DAY_IN_SECONDS && preg_match( '/(?<!\\\\)[FM]/', $format ) ) {
		$short = trim( (string) preg_replace( '/[\s,.\/-]*(?<!\\\\)[Yyo][\s,.\/-]*/', ' ', $format ) );
		// A format with words of its own ("j \d\e F \d\e Y") stays whole.
		$format = '' !== $short && false === strpos( $format, '\\' ) ? $short : $format;
	}

	return (string) wp_date( $format, (int) $until );
}

/**
 * The line in the place of a form.
 *
 * @since 1.7.0
 *
 * @param string $what `post`, `profile`, or anything else for the sentence about the account.
 * @return string Plain text, '' for a member who is not suspended.
 */
function communitykit_gate_ui_line( $what = 'post' ) {
	$user_id = get_current_user_id();
	if ( ! communitykit_is_suspended( $user_id ) ) {
		return '';
	}
	if ( 'post' !== $what && 'profile' !== $what ) {
		return communitykit_suspension_sentence( $user_id );
	}

	$stored = communitykit_stored_suspension( $user_id );
	$until  = null === $stored ? 0 : (int) $stored['until'];
	if ( 0 === $until ) {
		return 'post' === $what
			? __( 'You cannot post while your account is suspended.', 'communitykit-for-buddypress' )
			: __( 'You cannot change your profile while your account is suspended.', 'communitykit-for-buddypress' );
	}

	return 'post' === $what
		/* translators: %s: day and month, such as "24 December". */
		? sprintf( __( 'You can post again on %s.', 'communitykit-for-buddypress' ), communitykit_gate_ui_day( $until ) )
		/* translators: %s: day and month, such as "24 December". */
		: sprintf( __( 'You can change your profile again on %s.', 'communitykit-for-buddypress' ), communitykit_gate_ui_day( $until ) );
}

/**
 * Prints the line in the place of a form.
 *
 * @since 1.7.0
 *
 * @param string $what See communitykit_gate_ui_line().
 */
function communitykit_gate_ui_print_line( $what = 'post' ) {
	// Buddy Classic gives the parts of its pages their own distance from the edge of a phone.
	$theme = 'theme' === communitykit_ui_flavour() ? ' communitykit-suspended-line--theme' : '';
	echo '<p class="communitykit-suspended-line' . esc_attr( $theme ) . '">' . esc_html( communitykit_gate_ui_line( $what ) ) . '</p>';
}

/**
 * Leaves out the templates that are a form, and the forms and buttons that a
 * template prints without a hook.
 *
 * @since 1.7.0
 *
 * @param array  $templates Files, the first found is loaded.
 * @param string $slug      Template part.
 * @param string $name      Its variant.
 * @param array  $args      Arguments for the template.
 * @return array Nothing when this function printed what belongs there.
 */
function communitykit_gate_ui_template( $templates, $slug, $name = null, $args = array() ) {
	$lines    = array(
		'activity/post-form'                        => 'post',
		'members/single/profile/edit'               => 'profile',
		'members/single/profile/change-avatar'      => 'profile',
		'members/single/profile/change-cover-image' => 'profile',
		'members/single/messages/compose'           => 'account',
		'members/single/invitations/send-invites'   => 'account',
		'members/single/invitations/list-invites'   => 'account',
		'groups/create'                             => 'account',
		'groups/single/admin'                       => 'account',
		'groups/single/send-invites'                => 'account',
		'groups/single/request-membership'          => 'account',
	);
	$headings = array(
		'members/single/profile/edit'               => __( 'Edit Profile', 'communitykit-for-buddypress' ),
		'members/single/profile/change-avatar'      => __( 'Change Profile Photo', 'communitykit-for-buddypress' ),
		'members/single/profile/change-cover-image' => __( 'Change Cover Image', 'communitykit-for-buddypress' ),
	);
	if ( isset( $lines[ $slug ] ) ) {
		// On the Wall of somebody who is no friend there is no form to wait for.
		if ( 'activity/post-form' === $slug && bp_is_user() && ! bp_is_my_profile() && ! ( function_exists( 'communitykit_wall_is_friend' ) && communitykit_wall_is_friend() ) ) {
			return array();
		}
		if ( isset( $headings[ $slug ] ) ) {
			echo '<h2 class="communitykit-suspended-heading">' . esc_html( $headings[ $slug ] ) . '</h2>';
		}
		communitykit_gate_ui_print_line( $lines[ $slug ] );

		return array();
	}

	$messages = 'common/js-templates/messages/index';
	if ( $messages === $slug && bp_is_current_action( 'compose' ) ) {
		// Nouveau's script would look for the form.
		wp_dequeue_script( 'bp-nouveau-messages' );
		communitykit_gate_ui_print_line( 'account' );

		return array();
	}

	$forms = array( $messages, 'members/single/messages/single' );
	$links = array( 'members/single/friends/requests', 'members/single/groups/invites' );
	if ( ! in_array( $slug, array_merge( $forms, $links ), true ) ) {
		return $templates;
	}

	ob_start();
	bp_locate_template( $templates, true, false, $args );
	$html = (string) ob_get_clean();
	$cut  = in_array( $slug, $forms, true )
		? preg_replace( '#<form\b[^>]*\bid="send-reply".*?</form>#s', '<p class="communitykit-suspended-line">' . esc_html( communitykit_gate_ui_line( 'account' ) ) . '</p>', $html )
		: preg_replace( '#<a class="button (?:accept|reject)\b[^>]*>.*?</a>(?:\s*&nbsp;)?#s', '', $html );

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A template's own output, with a part taken out.
	echo null === $cut ? $html : $cut;

	return array();
}

/**
 * Keeps WordPress's comment form back: closing the comments instead would
 * tell the member that they are closed for everybody.
 *
 * @since 1.7.0
 */
function communitykit_gate_ui_comment_form_start() {
	ob_start();
}

/**
 * Prints the line where the comment form was.
 *
 * @since 1.7.0
 */
function communitykit_gate_ui_comment_form_end() {
	ob_end_clean();
	communitykit_gate_ui_print_line( 'post' );
}

/*
 * ---------------------------------------------------------------------------
 * Under posts and replies
 * ---------------------------------------------------------------------------
 */

/**
 * Hides this plugin's buttons and takes the tools of the post form out of
 * their registry, except what stays possible. A button another plugin registered
 * goes too: it stands under somebody's post to do something with it.
 *
 * @since 1.7.0
 */
function communitykit_gate_ui_registries() {
	$reactions = communitykit_get_entry_action( 'reactions' );

	/**
	 * Filters the buttons under posts and replies (ids of
	 * communitykit_register_entry_action()) that a suspended member keeps.
	 *
	 * @since 1.7.0
	 *
	 * @param string[] $ids Ids. `photos-tag` prints only "Remove tag" for them.
	 */
	$stay = (array) apply_filters( 'communitykit_suspended_entry_actions', array( 'report', 'photos-tag' ) );
	foreach ( communitykit_entry_actions() as $id => $action ) {
		// Registered again without showing: its stylesheet may also draw what
		// stays, such as the options of a poll.
		if ( ! in_array( $id, $stay, true ) ) {
			$action['show'] = '__return_false';
			communitykit_register_entry_action( $id, $action );
		}
	}
	foreach ( array_keys( communitykit_composer_tools() ) as $id ) {
		communitykit_unregister_composer_tool( $id );
	}

	// Who reacted to a reply can still be read.
	if ( $reactions ) {
		$reactions['where']  = 'comment';
		$reactions['show']   = null;
		$reactions['render'] = 'communitykit_gate_ui_reply_reactions';
		communitykit_register_entry_action( 'reactions', $reactions );
	}
}

/**
 * The reactions to a reply, without the controls to react.
 *
 * @since 1.7.0
 *
 * @param object $activity Reply.
 * @return string
 */
function communitykit_gate_ui_reply_reactions( $activity ) {
	// Nothing without any: its empty place would keep the row of buttons open.
	return communitykit_reactions_summary( $activity )['total'] > 0 ? ' ' . communitykit_reactions_summary_html( $activity, 'comment' ) : '';
}

/**
 * What is being printed of an entry: BuddyPress asks the same question for a
 * button and for what stands below it.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string|null $set `summary`, `replies` or ''; null only asks.
 * @return string The place.
 */
function communitykit_gate_ui_place( $set = null ) {
	static $place = '';

	if ( null !== $set ) {
		$place = $set;
	}

	return $place;
}

/**
 * The line of who reacted comes now.
 *
 * @since 1.7.0
 */
function communitykit_gate_ui_summary_start() {
	communitykit_gate_ui_place( 'summary' );

	// With the button gone, nothing else loads the dialog behind that line.
	if ( communitykit_is_module_active( 'reactions' ) ) {
		wp_enqueue_style( 'communitykit_reactions' );
		wp_enqueue_script( 'communitykit_reactions' );
	}
}

/**
 * The replies come now, when the post has any. Buddy Classic prints them
 * only for members who may comment while the Wall is on.
 *
 * @since 1.7.0
 */
function communitykit_gate_ui_replies_start() {
	global $activities_template;

	communitykit_gate_ui_place( empty( $activities_template->activity->children ) ? '' : 'replies' );
}

/**
 * The entry is over.
 *
 * @since 1.7.0
 */
function communitykit_gate_ui_entry_end() {
	communitykit_gate_ui_place( '' );
}

/**
 * The list of replies starts (BuddyPress opens it for a post that has any):
 * from here on it is about the reply form.
 *
 * @since 1.7.0
 *
 * @param mixed $html Filtered value, kept.
 * @return mixed
 */
function communitykit_gate_ui_replies_end( $html ) {
	communitykit_gate_ui_place( '' );

	return $html;
}

/**
 * No Comment button and no reply form.
 *
 * @since 1.7.0
 *
 * @param bool $can Whether one may comment.
 * @return bool
 */
function communitykit_gate_ui_can_comment( $can ) {
	return 'replies' === communitykit_gate_ui_place() && $can;
}

/**
 * No Like or Favorite button; the line of who reacted stays.
 *
 * @since 1.7.0
 *
 * @param bool $can Whether one may favorite.
 * @return bool
 */
function communitykit_gate_ui_can_favorite( $can ) {
	return 'summary' === communitykit_gate_ui_place() && $can;
}

/**
 * No Like and no Comment in the photo viewer.
 *
 * @since 1.7.0
 *
 * @param array $data What the viewer knows about a post.
 * @return array
 */
function communitykit_gate_ui_photo_viewer( $data ) {
	$data['canFavorite'] = false;
	$data['replyUrl']    = '';

	return $data;
}

/*
 * ---------------------------------------------------------------------------
 * Members, groups, messages
 * ---------------------------------------------------------------------------
 */

/**
 * Keeps Cancel Friendship and Cancel Friendship Request.
 *
 * @since 1.7.0
 *
 * @param array $args BP_Button arguments.
 * @return array
 */
function communitykit_gate_ui_friend_button( $args ) {
	return in_array( $args['id'] ?? '', array( 'is_friend', 'pending' ), true ) ? $args : array();
}

/**
 * Keeps Leave Group, and the note that a request was sent.
 *
 * @since 1.7.0
 *
 * @param array $args BP_Button arguments.
 * @return array
 */
function communitykit_gate_ui_group_button( $args ) {
	return in_array( $args['id'] ?? '', array( 'leave_group', 'membership_requested' ), true ) ? $args : array();
}

/**
 * Nouveau's buttons to answer a request or an invitation and to manage a
 * group's members.
 *
 * @since 1.7.0
 *
 * @param array $buttons Buttons by id.
 * @return array
 */
function communitykit_gate_ui_nouveau_buttons( $buttons ) {
	return array_diff_key(
		(array) $buttons,
		array_flip( array( 'accept_friendship', 'reject_friendship', 'public_message', 'private_message', 'accept_invite', 'reject_invite', 'group_membership_accept', 'group_membership_reject', 'unban_member', 'ban_member', 'promote_mod', 'promote_admin', 'remove_member' ) )
	);
}

/**
 * Nouveau's Compose tab.
 *
 * @since 1.7.0
 *
 * @param array $nav Items.
 * @return array
 */
function communitykit_gate_ui_nouveau_nav( $nav ) {
	$compose = bp_get_messages_slug() . '/compose';

	return array_values(
		array_filter(
			$nav,
			function ( $item ) use ( $compose ) {
				return ! is_object( $item ) || implode( '/', array( $item->parent_slug ?? '', $item->slug ?? '' ) ) !== $compose;
			}
		)
	);
}

/**
 * Compose in WordPress's toolbar.
 *
 * @since 1.7.0
 *
 * @param WP_Admin_Bar $bar Toolbar.
 */
function communitykit_gate_ui_admin_bar( $bar ) {
	$bar->remove_node( 'my-account-messages-compose' );
}

/**
 * Under a topic or forum reply only Trash stays, on an own one.
 *
 * @since 1.7.0
 *
 * @param array $links Links by what they do.
 * @return array
 */
function communitykit_gate_ui_forum_links( $links ) {
	$post = get_post( bbp_get_reply_id() ? bbp_get_reply_id() : bbp_get_topic_id() );

	return $post && get_current_user_id() === (int) $post->post_author ? array_intersect_key( $links, array( 'trash' => 1 ) ) : array();
}

/**
 * No link to WordPress's editor for a topic or forum reply. (A blog post is
 * WordPress's own: an author keeps it.)
 *
 * @since 1.7.0
 *
 * @param string $link    Link.
 * @param int    $post_id Post.
 * @return string
 */
function communitykit_gate_ui_edit_post_link( $link, $post_id ) {
	return in_array( get_post_type( $post_id ), array( 'forum', 'topic', 'reply' ), true ) ? '' : $link;
}

/*
 * ---------------------------------------------------------------------------
 * Look and message
 * ---------------------------------------------------------------------------
 */

/**
 * The few rules for the line and for what would be left of an empty row of
 * buttons.
 *
 * @since 1.7.0
 */
function communitykit_gate_ui_style() {
	wp_enqueue_style( 'communitykit_suspended', COMMUNITYKIT_URL . 'assets/css/suspended.css', array(), COMMUNITYKIT_VERSION );
}

/**
 * The reason of a refused link or form on a page without BuddyPress's
 * notices (a forum, a blog post).
 *
 * @since 1.7.0
 */
function communitykit_gate_ui_message() {
	$message = (string) ( $GLOBALS['bp']->template_message ?? '' );
	if ( '' === $message || is_buddypress() ) {
		return;
	}

	echo '<div class="communitykit-suspended-message" role="alert"><p>' . esc_html( $message ) . '</p></div>';
}
