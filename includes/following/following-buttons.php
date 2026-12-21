<?php
/**
 * Following: the Follow / Following button (roadmap FOL-01), its AJAX
 * action, its no-JavaScript link and its assets. Loaded while the module is
 * active.
 *
 * Where it is printed, right after BuddyPress's friendship button:
 * - bp-legacy and Buddy Classic: `bp_member_header_actions` (the profile
 *   header; friendship is at 5), `bp_directory_members_actions` (every
 *   members loop: the directory, friends lists, the Following and Followers
 *   tabs) and `bp_group_members_list_item_action` (a group's members);
 * - Nouveau: its button list (`bp_nouveau_get_members_buttons`, types
 *   `profile`, `loop`, `group_member`), position 6 (friendship is 5).
 *
 * Markup: BuddyPress's (`bp_get_button()`: `div.generic-button > a`; in
 * Nouveau the parent element its list asks for), a link to the
 * no-JavaScript action with a nonce; `aria-pressed` says whether the
 * member is followed. Not shown logged out (as the friendship button).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Query argument of the no-JavaScript link: `follow` or `unfollow`.
 */
const BUDDY_EXTRAS_FOLLOWING_QUERY_ARG = 'buddy_extras_follow';

/**
 * Hooks the module's front end. Called on bp_include while it is active.
 *
 * @since 1.5.0
 */
function buddy_extras_following_setup() {
	// Buttons.
	add_action( 'bp_member_header_actions', 'buddy_extras_following_header_button', 6 );
	add_action( 'bp_directory_members_actions', 'buddy_extras_following_loop_button', 11 );
	add_action( 'bp_group_members_list_item_action', 'buddy_extras_following_group_member_button', 5 );
	add_filter( 'bp_nouveau_get_members_buttons', 'buddy_extras_following_nouveau_buttons', 10, 4 );

	// Actions.
	add_action( 'wp_ajax_buddy_extras_follow', 'buddy_extras_following_ajax' );
	add_action( 'bp_actions', 'buddy_extras_following_nojs_action', 5 );
	add_action( 'wp_enqueue_scripts', 'buddy_extras_following_assets', 20 );

	buddy_extras_following_profile_setup();
	buddy_extras_following_activity_setup();
}

/**
 * The link of the no-JavaScript action.
 *
 * @since 1.5.0
 *
 * @param int    $user_id Member to follow or unfollow.
 * @param string $action  'follow' or 'unfollow'.
 * @return string
 */
function buddy_extras_following_action_url( $user_id, $action ) {
	return wp_nonce_url(
		add_query_arg(
			array(
				BUDDY_EXTRAS_FOLLOWING_QUERY_ARG => $action,
				'member'                         => (int) $user_id,
			),
			bp_members_get_user_url( (int) $user_id )
		),
		'buddy_extras_follow_' . (int) $user_id
	);
}

/**
 * The texts of the button.
 *
 * @since 1.5.0
 *
 * @return array{follow: string, following: string, unfollow: string}
 */
function buddy_extras_following_button_texts() {
	return array(
		'follow'    => _x( 'Follow', 'button', 'buddy-extras' ),
		'following' => _x( 'Following', 'button: the member is followed', 'buddy-extras' ),
		'unfollow'  => _x( 'Unfollow', 'button', 'buddy-extras' ),
	);
}

/**
 * The button of a member, as BP_Button arguments, or null when there is
 * none for the current member (logged out, oneself, not allowed).
 *
 * @since 1.5.0
 *
 * @param int $user_id Member the button is for.
 * @return array|null
 */
function buddy_extras_following_button_args( $user_id ) {
	$user_id   = (int) $user_id;
	$viewer_id = get_current_user_id();

	if ( $viewer_id <= 0 || $user_id <= 0 || $viewer_id === $user_id ) {
		return null;
	}

	$following = buddy_extras_following_is_following( $viewer_id, $user_id );
	if ( ! $following && ! buddy_extras_following_can_follow( $viewer_id, $user_id ) ) {
		return null;
	}

	$texts = buddy_extras_following_button_texts();
	$undo  = $following && ! buddy_extras_member_can_use( 'following', $viewer_id );
	$args  = array(
		'id'                => 'buddy_extras_follow',
		'component'         => 'members',
		'must_be_logged_in' => true,
		'block_self'        => false,
		'parent_element'    => 'div',
		'parent_attr'       => array(
			'id'    => 'buddy-extras-follow-' . $user_id,
			'class' => 'generic-button buddy-extras-follow',
		),
		'button_element'    => 'a',
		'button_attr'       => array(
			'href'                     => buddy_extras_following_action_url( $user_id, $following ? 'unfollow' : 'follow' ),
			'class'                    => 'buddy-extras-follow-button ' . ( $following ? 'is-following' : 'is-not-following' ),
			'role'                     => 'button',
			'aria-pressed'             => $following ? 'true' : 'false',
			'data-buddy-extras-follow' => (string) $user_id,
			'data-nonce'               => wp_create_nonce( 'buddy_extras_follow_' . $user_id ),
			'rel'                      => 'nofollow',
		),
		'link_text'         => $following ? $texts['following'] : $texts['follow'],
	);
	if ( $undo ) {
		// Only there to unfollow: the script removes it afterwards.
		$args['button_attr']['data-buddy-extras-undo'] = '1';
	}

	/**
	 * Filters the Follow button's BP_Button arguments (null: no button).
	 *
	 * @since 1.5.0
	 *
	 * @param array|null $args    Arguments.
	 * @param int        $user_id Member the button is for.
	 */
	return apply_filters( 'buddy_extras_following_button_args', $args, $user_id );
}

/**
 * The button's HTML ('' for none).
 *
 * @since 1.5.0
 *
 * @param int $user_id Member.
 * @return string
 */
function buddy_extras_following_get_button( $user_id ) {
	$args = buddy_extras_following_button_args( $user_id );

	return is_array( $args ) ? (string) bp_get_button( $args ) : '';
}

/**
 * Prints the button in the profile header (bp-legacy, Buddy Classic).
 *
 * @since 1.5.0
 */
function buddy_extras_following_header_button() {
	// Nouveau fires this action after printing its button list, which
	// already holds the button (buddy_extras_following_nouveau_buttons()).
	if ( buddy_extras_is_nouveau() ) {
		return;
	}
	echo wp_kses( buddy_extras_following_get_button( bp_displayed_user_id() ), buddy_extras_allowed_html() );
}

/**
 * Prints the button in a members loop (bp-legacy, Buddy Classic).
 *
 * @since 1.5.0
 */
function buddy_extras_following_loop_button() {
	// Nouveau fires this action after printing its button list, which
	// already holds the button (buddy_extras_following_nouveau_buttons()).
	if ( buddy_extras_is_nouveau() ) {
		return;
	}
	echo wp_kses( buddy_extras_following_get_button( bp_get_member_user_id() ), buddy_extras_allowed_html() );
}

/**
 * Prints the button in a group's members list (bp-legacy, Buddy Classic).
 *
 * @since 1.5.0
 */
function buddy_extras_following_group_member_button() {
	// Nouveau fires this action after printing its button list, which
	// already holds the button (buddy_extras_following_nouveau_buttons()).
	if ( buddy_extras_is_nouveau() ) {
		return;
	}
	echo wp_kses( buddy_extras_following_get_button( bp_get_group_member_id() ), buddy_extras_allowed_html() );
}

/**
 * Adds the button to Nouveau's member buttons, right after friendship.
 *
 * @since 1.5.0
 *
 * @param array  $buttons Buttons.
 * @param int    $user_id Member (Nouveau's guess for the type).
 * @param string $type    profile, loop, group_member, friendship_request...
 * @param array  $args    Nouveau's arguments (parent element and class).
 * @return array
 */
function buddy_extras_following_nouveau_buttons( $buttons, $user_id, $type, $args = array() ) {
	if ( ! in_array( $type, array( 'profile', 'loop', 'group_member' ), true ) ) {
		return $buttons;
	}

	$button = buddy_extras_following_button_args( $user_id );
	if ( ! $button ) {
		return $buttons;
	}

	$parent_element = false;
	if ( ! empty( $args['container'] ) && 'ul' === $args['container'] ) {
		$parent_element = 'li';
	} elseif ( ! empty( $args['parent_element'] ) ) {
		$parent_element = $args['parent_element'];
	}
	$parent_class = ! empty( $args['parent_attr']['class'] ) ? $args['parent_attr']['class'] . ' ' : '';

	$button['position']             = 6;
	$button['parent_element']       = $parent_element;
	$button['parent_attr']          = array(
		'id'    => $button['parent_attr']['id'],
		'class' => $parent_class . 'buddy-extras-follow',
	);
	$buttons['buddy_extras_follow'] = $button;

	return $buttons;
}

/**
 * What the button looks like for a member after a change, for the AJAX
 * answer.
 *
 * @since 1.5.0
 *
 * @param int $user_id Member.
 * @return array
 */
function buddy_extras_following_state( $user_id ) {
	$viewer_id = get_current_user_id();
	$following = buddy_extras_following_is_following( $viewer_id, $user_id );

	return array(
		'following' => $following,
		'href'      => buddy_extras_following_action_url( $user_id, $following ? 'unfollow' : 'follow' ),
		'followers' => buddy_extras_following_count( $user_id, 'followers' ),
		'counts'    => buddy_extras_following_counts_text( $user_id ),
		'mine'      => buddy_extras_following_count( $viewer_id, 'following' ),
	);
}

/**
 * AJAX: follow or unfollow (`member`, `do` follow|unfollow, `nonce`).
 * Answers JSON with the new state.
 *
 * @since 1.5.0
 */
function buddy_extras_following_ajax() {
	$user_id = isset( $_POST['member'] ) ? absint( $_POST['member'] ) : 0;
	$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

	if ( ! is_user_logged_in() || ! $user_id || ! check_ajax_referer( 'buddy_extras_follow_' . $user_id, 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the page and try again.', 'buddy-extras' ) ), 403 );
	}

	$done = buddy_extras_following_do( get_current_user_id(), $user_id, $do );
	if ( ! $done ) {
		wp_send_json_error(
			array_merge(
				array( 'message' => __( 'That did not work. Reload the page and try again.', 'buddy-extras' ) ),
				buddy_extras_following_state( $user_id )
			)
		);
	}

	wp_send_json_success( buddy_extras_following_state( $user_id ) );
}

/**
 * Follows or unfollows.
 *
 * @since 1.5.0
 * @access private
 *
 * @param int    $viewer_id Member acting.
 * @param int    $user_id   Member.
 * @param string $action    'follow' or 'unfollow'.
 * @return bool
 */
function buddy_extras_following_do( $viewer_id, $user_id, $action ) {
	if ( 'follow' === $action ) {
		return buddy_extras_following_follow( $viewer_id, $user_id );
	}
	if ( 'unfollow' === $action ) {
		return buddy_extras_following_unfollow( $viewer_id, $user_id );
	}

	return false;
}

/**
 * The no-JavaScript link: follows or unfollows, then goes back where the
 * member came from, with BuddyPress's message.
 *
 * @since 1.5.0
 */
function buddy_extras_following_nojs_action() {
	if ( empty( $_GET[ BUDDY_EXTRAS_FOLLOWING_QUERY_ARG ] ) || empty( $_GET['member'] ) ) {
		return;
	}
	$action  = sanitize_key( wp_unslash( $_GET[ BUDDY_EXTRAS_FOLLOWING_QUERY_ARG ] ) );
	$user_id = absint( $_GET['member'] );

	if ( ! is_user_logged_in() ) {
		bp_core_redirect( wp_login_url( remove_query_arg( array( BUDDY_EXTRAS_FOLLOWING_QUERY_ARG, 'member', '_wpnonce' ) ) ) );
		return;
	}

	check_admin_referer( 'buddy_extras_follow_' . $user_id );

	$name = bp_core_get_user_displayname( $user_id );
	if ( buddy_extras_following_do( get_current_user_id(), $user_id, $action ) ) {
		bp_core_add_message(
			'follow' === $action
				? sprintf( /* translators: %s: member's name. */ __( 'You are now following %s.', 'buddy-extras' ), $name )
				: sprintf( /* translators: %s: member's name. */ __( 'You are no longer following %s.', 'buddy-extras' ), $name )
		);
	} else {
		bp_core_add_message( __( 'That did not work. Please try again.', 'buddy-extras' ), 'error' );
	}

	$back = wp_get_referer();
	if ( ! $back ) {
		$back = bp_members_get_user_url( $user_id );
	}
	bp_core_redirect( remove_query_arg( array( BUDDY_EXTRAS_FOLLOWING_QUERY_ARG, 'member', '_wpnonce' ), $back ) );
}

/**
 * Loads the script and style on BuddyPress pages (and only there): the
 * buttons and the tabs appear in member lists, profiles and the activity
 * directory.
 *
 * @since 1.5.0
 */
function buddy_extras_following_assets() {
	if ( ! function_exists( 'is_buddypress' ) || ! is_buddypress() ) {
		return;
	}

	wp_enqueue_style( 'buddy_extras_following', BUDDY_EXTRAS_URL . 'assets/css/following.css', array(), BUDDY_EXTRAS_VERSION );
	// Also for visitors: it keeps the tabs' pagination plain links.
	wp_enqueue_script( 'buddy_extras_following', BUDDY_EXTRAS_URL . 'assets/js/following.js', array(), BUDDY_EXTRAS_VERSION, true );
	wp_localize_script(
		'buddy_extras_following',
		'buddyExtrasFollowing',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'texts'   => buddy_extras_following_button_texts(),
		)
	);
}
