<?php
/**
 * Member Privacy: the closed profile. Who may not open a member's profile
 * gets, at every address of it, the member's name and picture, a sentence
 * that says why, and Add Friend when they may ask. And the same limits in
 * the REST API. Loaded only while the module is active.
 *
 * The closed page takes the place of BuddyPress's whole profile page, before
 * any action or screen of a tab runs: a tab, a feed or a download of another
 * plugin needs no rule of its own here.
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the closed profile.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_profile_setup() {
	// After the canonical address (2), before actions (4) and screens (6).
	add_action( 'bp_template_redirect', 'communitykit_member_privacy_close_profile', 3 );
	add_filter( 'bp_attachments_pre_get_attachment', 'communitykit_member_privacy_cover', 10, 2 );
	add_filter( 'bp_get_activity_latest_update', 'communitykit_member_privacy_latest_update', 10, 2 );
	add_filter( 'bp_xprofile_get_hidden_fields_for_user', 'communitykit_member_privacy_hidden_fields', 10, 2 );
	add_filter( 'communitykit_following_lists_visible', 'communitykit_member_privacy_following_lists', 10, 3 );

	// REST.
	add_filter( 'bp_rest_members_prepare_value', 'communitykit_member_privacy_rest_member', 10, 3 );
	add_filter( 'bp_rest_group_members_prepare_value', 'communitykit_member_privacy_rest_group_member', 10, 3 );
	add_filter( 'bp_rest_member_prepare_links', 'communitykit_member_privacy_rest_links', 10, 2 );
	foreach ( array( 'attachments_member_cover_get_item', 'xprofile_data_get_item', 'xprofile_fields_get_items', 'xprofile_fields_get_item', 'xprofile_field_groups_get_items', 'xprofile_field_groups_get_item', 'friends_get_items', 'groups_get_items' ) as $route ) {
		add_filter( 'bp_rest_' . $route . '_permissions_check', 'communitykit_member_privacy_rest_data', 10, 2 );
	}
	add_action( 'bp_rest_friends_get_items', 'communitykit_member_privacy_rest_friends', 10, 3 );
}

/**
 * Whether a member's data is kept from the current viewer.
 *
 * @since 1.6.0
 *
 * @param int $member_id Member.
 * @return bool
 */
function communitykit_member_privacy_is_closed( $member_id ) {
	$viewer_id = communitykit_member_privacy_viewer();

	return null !== $viewer_id && $member_id > 0 && ! communitykit_member_can_open_profile( (int) $member_id, $viewer_id );
}

/**
 * Puts the closed profile in place of any page of a profile the viewer may
 * not open. A single post keeps its own page there (BuddyPress shows posts
 * at an address under their author's profile): who sees posts is not this
 * module's business.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_close_profile() {
	global $wp_query;

	if ( ! bp_is_user() || ( bp_is_active( 'activity' ) && bp_is_single_activity() ) || ! communitykit_member_privacy_is_closed( (int) bp_displayed_user_id() ) ) {
		return;
	}

	// From here on this is no tab of the profile: its actions (the feeds
	// are among them, which WordPress counts as not found until then) find
	// nothing to do, and its screens are taken off.
	$wp_query->is_404  = false;
	$wp_query->is_feed = false;

	$bp = buddypress();
	$bp->__set( 'current_component', 'closed-profile' );
	$bp->__set( 'current_action', '' );
	$bp->action_variables = array();
	remove_all_actions( 'bp_screens' );
	add_action( 'bp_screens', 'communitykit_member_privacy_closed_screen', 1 );

	add_filter( 'bp_get_template_part', 'communitykit_member_privacy_closed_template', 100, 2 );
	add_filter( 'bp_nouveau_get_members_buttons', 'communitykit_member_privacy_closed_nouveau_buttons', 1000, 3 );
	add_filter( 'body_class', 'communitykit_member_privacy_closed_body_class' );
	add_filter( 'wp_robots', 'communitykit_member_privacy_closed_robots' );
	add_action( 'wp_enqueue_scripts', 'communitykit_member_privacy_style', 20 );
}

/**
 * Loads the closed profile through BuddyPress's own page.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_closed_screen() {
	status_header( 200 );
	nocache_headers();
	if ( ! headers_sent() ) {
		header( 'X-Robots-Tag: noindex' );
	}
	bp_core_load_template( array( 'members/single/home' ) );
}

/**
 * The closed profile's template (members/single/closed-profile.php, which a
 * theme can override) instead of the profile's.
 *
 * @since 1.6.0
 *
 * @param string[] $templates Templates.
 * @param string   $slug      Asked for.
 * @return string[]
 */
function communitykit_member_privacy_closed_template( $templates, $slug ) {
	return 'members/single/home' === $slug ? array( 'members/single/closed-profile.php' ) : $templates;
}

/**
 * The module's stylesheet.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_style() {
	wp_enqueue_style( 'communitykit-member-privacy', COMMUNITYKIT_URL . 'assets/css/member-privacy.css', array(), COMMUNITYKIT_VERSION );
}

/**
 * Marks the page for themes.
 *
 * @since 1.6.0
 *
 * @param string[] $classes Classes.
 * @return string[]
 */
function communitykit_member_privacy_closed_body_class( $classes ) {
	$classes[] = 'communitykit-closed-profile';

	return $classes;
}

/**
 * Search engines leave a closed profile out.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed> $robots Directives.
 * @return array<string, mixed>
 */
function communitykit_member_privacy_closed_robots( $robots ) {
	unset( $robots['index'] );
	$robots['noindex'] = true;

	return $robots;
}

/**
 * The sentence on a closed profile.
 *
 * @since 1.6.0
 *
 * @param int $member_id Member.
 * @return string
 */
function communitykit_member_privacy_closed_text( $member_id ) {
	$name = bp_get_user_firstname( bp_core_get_user_displayname( $member_id ) );
	if ( 'friends' !== communitykit_member_privacy_answer( $member_id, 'profile' ) ) {
		return __( 'Only logged-in members can open this profile.', 'communitykit-for-buddypress' );
	}
	if ( ! bp_is_active( 'friends' ) ) {
		return __( 'This profile is closed.', 'communitykit-for-buddypress' );
	}

	/* translators: %s: the member's first name. */
	return sprintf( __( 'Only %s\'s friends can open this profile.', 'communitykit-for-buddypress' ), $name );
}

/**
 * Prints the buttons of a closed profile: the friendship one, and (they say
 * nothing about the member, and protect who looks) Block, Mute and Report
 * where those modules are on.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_closed_buttons() {
	if ( ! is_user_logged_in() ) {
		return;
	}
	if ( communitykit_is_nouveau() ) {
		// Filtered by communitykit_member_privacy_closed_nouveau_buttons().
		remove_all_actions( 'bp_member_header_actions' );
		// The Report button of Reporting and Moderation, with CommunityKit Pro.
		add_action(
			'bp_member_header_actions',
			static function () {
				if ( function_exists( 'communitykit_moderation_member_button' ) ) {
					communitykit_moderation_member_button();
				}
			}
		);
		bp_nouveau_member_header_buttons( array( 'container_classes' => array( 'member-header-actions' ) ) );

		return;
	}

	if ( bp_is_active( 'friends' ) ) {
		bp_add_friend_button( bp_displayed_user_id() );
	}
	foreach ( array( 'communitykit_privacy_header_buttons', 'communitykit_moderation_member_button' ) as $buttons ) {
		if ( has_action( 'bp_member_header_actions', $buttons ) ) {
			call_user_func( $buttons );
		}
	}
}

/**
 * Nouveau's buttons on a closed profile: the same ones.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed> $buttons Buttons.
 * @param int                  $user_id Member.
 * @param string               $type    profile, loop, ...
 * @return array<string, mixed>
 */
function communitykit_member_privacy_closed_nouveau_buttons( $buttons, $user_id, $type ) {
	if ( 'profile' !== $type ) {
		return $buttons;
	}
	foreach ( array_keys( $buttons ) as $key ) {
		if ( 'member_friendship' !== $key && 0 !== strpos( (string) $key, 'communitykit_privacy_' ) && 0 !== strpos( (string) $key, 'communitykit_moderation' ) ) {
			unset( $buttons[ $key ] );
		}
	}

	return $buttons;
}

/**
 * No cover image of a member whose profile is closed (the site's default
 * one shows).
 *
 * @since 1.6.0
 *
 * @param string|null          $value Address so far.
 * @param array<string, mixed> $args  object_dir, item_id, type.
 * @return string|null
 */
function communitykit_member_privacy_cover( $value, $args ) {
	if ( null === $value && 'members' === $args['object_dir'] && 'cover-image' === $args['type'] && communitykit_member_privacy_is_closed( (int) $args['item_id'] ) ) {
		return '';
	}

	return $value;
}

/**
 * No latest update of a member whose profile is closed.
 *
 * @since 1.6.0
 *
 * @param string|bool $update  Update.
 * @param int         $user_id Member.
 * @return string|bool
 */
function communitykit_member_privacy_latest_update( $update, $user_id ) {
	return communitykit_member_privacy_is_closed( (int) $user_id ) ? '' : $update;
}

/**
 * No profile fields but the name of a member whose profile is closed, where
 * a theme or the REST API lists fields outside the profile.
 *
 * @since 1.6.0
 *
 * @param int[] $hidden    Hidden fields.
 * @param int   $member_id Member.
 * @return int[]
 */
function communitykit_member_privacy_hidden_fields( $hidden, $member_id ) {
	global $wpdb;

	if ( ! communitykit_member_privacy_is_closed( (int) $member_id ) ) {
		return $hidden;
	}

	$table = bp_core_get_table_prefix() . 'bp_xprofile_fields';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only for a closed profile; BuddyPress's table.
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE parent_id = 0 AND id <> %d', $table, bp_xprofile_fullname_field_id() ) ) );
}

/**
 * Following: whom a member follows and who follows them are part of the
 * profile.
 *
 * @since 1.6.0
 *
 * @param bool $visible   Whether the lists show.
 * @param int  $member_id Member.
 * @param int  $viewer_id Viewer.
 * @return bool
 */
function communitykit_member_privacy_following_lists( $visible, $member_id, $viewer_id ) {
	return $visible && communitykit_member_can_open_profile( $member_id, $viewer_id );
}

/*
 * ---------------------------------------------------------------------------
 * REST
 * ---------------------------------------------------------------------------
 */

/**
 * Takes out of a member's REST data what the viewer may not see.
 *
 * @since 1.6.0
 *
 * @param WP_REST_Response $response  Answer.
 * @param int              $member_id Member.
 * @return WP_REST_Response
 */
function communitykit_member_privacy_rest_strip( $response, $member_id ) {
	$viewer_id = communitykit_member_privacy_viewer();
	if ( null === $viewer_id ) {
		return $response;
	}

	$data   = (array) $response->get_data();
	$active = communitykit_member_shows_last_active( $member_id, $viewer_id );
	$empty  = array();
	if ( ! $active ) {
		// An empty text: BuddyPress's blocks print it after "Active".
		$empty['last_activity'] = array(
			'timediff' => '',
			'date'     => null,
			'date_gmt' => null,
		);
	}
	if ( ! communitykit_member_can_open_profile( $member_id, $viewer_id ) ) {
		$empty += array(
			'user_login'         => '',
			'member_types'       => array(),
			'xprofile'           => array(),
			'registered_since'   => '',
			'latest_update'      => array(
				'id'       => 0,
				'raw'      => '',
				'rendered' => '',
			),
			'total_friend_count' => 0,
		);
	}

	$empty = array_intersect_key( $empty, $data );
	if ( $empty ) {
		$response->set_data( array_merge( $data, $empty ) );
	}

	return $response;
}

/**
 * REST: a member, alone or in a list.
 *
 * @since 1.6.0
 *
 * @param WP_REST_Response $response Answer.
 * @param WP_REST_Request  $request  Request.
 * @param object           $user     Member.
 * @return WP_REST_Response
 */
function communitykit_member_privacy_rest_member( $response, $request, $user ) {
	return communitykit_member_privacy_rest_strip( $response, (int) $user->ID );
}

/**
 * REST: a group's member.
 *
 * @since 1.6.0
 *
 * @param WP_REST_Response $response Answer.
 * @param WP_REST_Request  $request  Request.
 * @param BP_Groups_Member $member   Group member.
 * @return WP_REST_Response
 */
function communitykit_member_privacy_rest_group_member( $response, $request, $member ) {
	return communitykit_member_privacy_rest_strip( $response, (int) $member->user_id );
}

/**
 * REST: no "add friend" or "write a message" link where it would be refused.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed> $links Links.
 * @param object               $user  Member.
 * @return array<string, mixed>
 */
function communitykit_member_privacy_rest_links( $links, $user ) {
	if ( isset( $links['bp-action-add-friendship'] ) && ! communitykit_member_can_be_befriended( (int) $user->ID ) ) {
		unset( $links['bp-action-add-friendship'] );
	}
	if ( isset( $links['bp-action-create-thread'] ) && ! communitykit_member_can_be_messaged( (int) $user->ID ) ) {
		unset( $links['bp-action-create-thread'] );
	}

	return $links;
}

/**
 * REST: the cover image, profile fields, friends and groups of one member
 * (`user_id`).
 *
 * @since 1.6.0
 *
 * @param true|WP_Error   $retval  Permission.
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function communitykit_member_privacy_rest_data( $retval, $request ) {
	if ( true === $retval && communitykit_member_privacy_is_closed( (int) $request->get_param( 'user_id' ) ) ) {
		return new WP_Error( 'bp_rest_authorization_required', __( 'Sorry, you are not allowed to see this profile.', 'communitykit-for-buddypress' ), array( 'status' => rest_authorization_required_code() ) );
	}

	return $retval;
}

/**
 * REST: somebody else's list of friends does not name who the viewer does
 * not find in lists. BuddyPress has no filter on that query, so the rows are
 * taken out of the answer (a page can come back short, as for a block).
 *
 * @since 1.6.0
 *
 * @param object[]         $friendships Friendships.
 * @param WP_REST_Response $response    Answer.
 * @param WP_REST_Request  $request     Request.
 */
function communitykit_member_privacy_rest_friends( $friendships, $response, $request ) {
	$viewer_id = communitykit_member_privacy_viewer();
	$member_id = (int) $request->get_param( 'user_id' );
	if ( null === $viewer_id || $member_id === $viewer_id ) {
		return;
	}

	$rows = (array) $response->get_data();
	$kept = array();
	foreach ( $rows as $row ) {
		$friend_id = (int) $row['initiator_id'] === $member_id ? (int) $row['friend_id'] : (int) $row['initiator_id'];
		if ( communitykit_member_is_listed( $friend_id, $viewer_id ) ) {
			$kept[] = $row;
		}
	}
	if ( count( $kept ) < count( $rows ) ) {
		$headers = $response->get_headers();
		$response->set_data( $kept );
		if ( isset( $headers['X-WP-Total'] ) ) {
			$response->header( 'X-WP-Total', (string) max( 0, (int) $headers['X-WP-Total'] - count( $rows ) + count( $kept ) ) );
		}
	}
}
