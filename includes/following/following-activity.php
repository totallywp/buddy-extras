<?php
/**
 * Following: the `following` activity scope (roadmap ACT-05): a Following
 * tab on the activity directory (next to My Friends, in both packs), a
 * Following sub-tab of the member's own Activity, and followed members'
 * posts in the Wall's News Feed. Loaded while the module is active.
 *
 * Privacy is BuddyPress's own for friends' posts: only items shown in the
 * site-wide stream (`hide_sitewide = 0`), so posts in private and hidden
 * groups never come in through a follow, and spam is left out by
 * BuddyPress. Members hidden from the viewer (blocks, mutes) are left out.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the feeds.
 *
 * @since 1.5.0
 */
function communitykit_following_activity_setup() {
	add_filter( 'bp_activity_set_following_scope_args', 'communitykit_following_scope_args', 10, 2 );
	add_action( 'bp_before_activity_type_tab_groups', 'communitykit_following_legacy_activity_tab' );
	add_filter( 'bp_nouveau_get_activity_directory_nav_items', 'communitykit_following_nouveau_activity_tab' );
	add_action( 'bp_setup_nav', 'communitykit_following_activity_subnav', 20 );
	add_filter( 'communitykit_wall_feed_member_ids', 'communitykit_following_wall_feed_ids', 10, 2 );
}

/**
 * Whose posts a member's Following stream shows: the members they follow,
 * without those hidden from them (mutes count here: it is content).
 *
 * @since 1.5.0
 *
 * @param int $user_id Member.
 * @return int[]
 */
function communitykit_following_stream_ids( $user_id ) {
	$ids = communitykit_following_get_following( (int) $user_id, array( 'viewer_id' => false ) );
	if ( $ids && function_exists( 'communitykit_hidden_member_ids' ) ) {
		$ids = array_values( array_diff( $ids, array_map( 'intval', (array) communitykit_hidden_member_ids( (int) $user_id ) ) ) );
	}

	return $ids;
}

/**
 * The `following` scope: posts by the members followed, as BuddyPress's
 * friends scope does for friends.
 *
 * @since 1.5.0
 *
 * @param array $retval Scope arguments.
 * @param array $filter The query's arguments.
 * @return array
 */
function communitykit_following_scope_args( $retval = array(), $filter = array() ) {
	if ( ! empty( $filter['user_id'] ) ) {
		$user_id = (int) $filter['user_id'];
	} else {
		$user_id = bp_displayed_user_id() ? (int) bp_displayed_user_id() : (int) bp_loggedin_user_id();
	}

	$ids = $user_id ? communitykit_following_stream_ids( $user_id ) : array();

	return array(
		'relation' => 'AND',
		array(
			'column'  => 'user_id',
			'compare' => 'IN',
			'value'   => $ids ? $ids : array( 0 ),
		),
		// As for friends: only what the site-wide stream shows.
		array(
			'column' => 'hide_sitewide',
			'value'  => 0,
		),
		'override' => array(
			'filter'      => array( 'user_id' => 0 ),
			'show_hidden' => true,
		),
	);
}

/**
 * The address of the logged-in member's Following stream.
 *
 * @since 1.5.0
 *
 * @return string
 */
function communitykit_following_activity_url() {
	return bp_loggedin_user_url( bp_members_get_path_chunks( array( bp_get_activity_slug(), 'following' ) ) );
}

/**
 * The activity directory's Following tab, bp-legacy and Buddy Classic:
 * printed before My Groups, so right after My Friends. Legacy's script
 * reads the scope from the id (`activity-following`).
 *
 * @since 1.5.0
 */
function communitykit_following_legacy_activity_tab() {
	if ( ! is_user_logged_in() ) {
		return;
	}

	printf(
		'<li id="activity-following"><a href="%1$s">%2$s</a></li>',
		esc_url( communitykit_following_activity_url() ),
		esc_html__( 'Following', 'communitykit-for-buddypress' )
	);
}

/**
 * The activity directory's Following tab, Nouveau (after My Friends, 15).
 *
 * @since 1.5.0
 *
 * @param array $items Nav items.
 * @return array
 */
function communitykit_following_nouveau_activity_tab( $items ) {
	if ( ! is_user_logged_in() ) {
		return $items;
	}

	$items['following'] = array(
		'component' => 'activity',
		'slug'      => 'following',
		'li_class'  => array( 'dynamic' ),
		'link'      => communitykit_following_activity_url(),
		'text'      => __( 'Following', 'communitykit-for-buddypress' ),
		'count'     => '',
		'position'  => 16,
	);

	return $items;
}

/**
 * The Following sub-tab of a member's own Activity tab (as My Friends: only
 * the member and those who may edit them see it).
 *
 * @since 1.5.0
 */
function communitykit_following_activity_subnav() {
	$user_id = (int) bp_displayed_user_id();
	if ( ! $user_id || ! bp_is_active( 'activity' ) ) {
		return;
	}

	bp_core_new_subnav_item(
		array(
			'name'            => _x( 'Following', 'Member activity sub-tab', 'communitykit-for-buddypress' ),
			'slug'            => 'following',
			'parent_url'      => bp_displayed_user_url( bp_members_get_path_chunks( array( bp_get_activity_slug() ) ) ),
			'parent_slug'     => bp_get_activity_slug(),
			'screen_function' => 'communitykit_following_activity_screen',
			'position'        => 25,
			'item_css_id'     => 'activity-following',
			'user_has_access' => bp_core_can_edit_settings(),
		),
		'members'
	);
}

/**
 * The Following sub-tab's screen: the member's activity template; the
 * stream's scope is the current action (`following`).
 *
 * @since 1.5.0
 */
function communitykit_following_activity_screen() {
	bp_update_is_item_admin( bp_current_user_can( 'bp_moderate' ), 'activity' );
	bp_core_load_template( array( 'members/single/home' ) );
}

/**
 * Wall News Feed: adds the members followed to the members whose posts the
 * feed shows (as friends: only what the site-wide stream shows), while
 * "Followed members in the News Feed" is on.
 *
 * @since 1.5.0
 *
 * @param int[] $member_ids Friends so far.
 * @param int   $user_id    Member whose feed it is.
 * @return int[]
 */
function communitykit_following_wall_feed_ids( $member_ids, $user_id ) {
	if ( ! communitykit_get_setting( 'following_news_feed' ) ) {
		return $member_ids;
	}

	return array_values( array_unique( array_merge( array_map( 'intval', (array) $member_ids ), communitykit_following_stream_ids( (int) $user_id ) ) ) );
}
