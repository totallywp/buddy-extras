<?php
/**
 * The modules that are in the add-on Buddy Extras Pro (docs/pro.md). The first
 * nine were part of this plugin until 2.0.0; Points and Levels and Paid Groups
 * were made for Pro.
 *
 * No code of them is here: only their names, for the settings page, which says
 * where they are (Features), and the names of what they stored, for
 * uninstall.php. Their switches and settings stay in bc_extras_settings
 * whether or not Pro is there (Buddy_Extras_Settings::sanitize()).
 *
 * Also loaded by uninstall.php without the plugin: only functions, and nothing
 * translated before it is asked for.
 *
 * @package Buddy_Extras
 * @since 3.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Pro modules: module id => the id of its page on the settings screen
 * ('' = none), its options and its tables (without prefix). The same as Pro
 * registers them (a test compares the two).
 *
 * @since 3.0.0
 *
 * @return array<string, array{tab: string, options: string[], tables: string[]}>
 */
function buddy_extras_pro_modules() {
	return array(
		'moderation'    => array(
			'tab'     => 'moderation',
			'options' => array( 'buddy_extras_moderation_schema' ),
			'tables'  => array( 'buddy_extras_reports' ),
		),
		'posting_rules' => array(
			'tab'     => 'posting_rules',
			'options' => array( 'buddy_extras_posting_rules_since', 'buddy_extras_waiting_told' ),
			'tables'  => array(),
		),
		'feature_roles' => array(
			'tab'     => 'feature-roles',
			'options' => array( 'buddy_extras_feature_roles' ),
			'tables'  => array(),
		),
		'hashtags'      => array(
			'tab'     => 'hashtags',
			'options' => array( 'buddy_extras_hashtags_schema', 'buddy_extras_hashtags_backfill' ),
			'tables'  => array( 'buddy_extras_hashtags' ),
		),
		'polls'         => array(
			'tab'     => 'polls',
			'options' => array(),
			'tables'  => array(),
		),
		'gifs'          => array(
			'tab'     => 'gifs',
			'options' => array(),
			'tables'  => array(),
		),
		'rich_text'     => array(
			'tab'     => 'rich_text',
			'options' => array(),
			'tables'  => array(),
		),
		'sharing'       => array(
			'tab'     => '',
			'options' => array(),
			'tables'  => array(),
		),
		'trending'      => array(
			'tab'     => 'trending',
			'options' => array( '_transient_buddy_extras_trending', '_transient_timeout_buddy_extras_trending' ),
			'tables'  => array(),
		),
		'points'        => array(
			'tab'     => 'points',
			'options' => array( 'buddy_extras_points_schema', 'buddy_extras_points_page', '_transient_buddy_extras_points_levels_share', '_transient_timeout_buddy_extras_points_levels_share' ),
			'tables'  => array( 'buddy_extras_points' ),
		),
		'paid_groups'   => array(
			'tab'     => 'paid-groups',
			'options' => array( 'buddy_extras_paid_groups_schema', 'buddy_extras_paid_groups_last_check' ),
			'tables'  => array( 'buddy_extras_paid_members' ),
		),
	);
}

/**
 * The names of the Pro modules and one sentence each, for the settings page.
 * From init on: it translates.
 *
 * @since 3.0.0
 *
 * @return array<string, array{label: string, summary: string}> Module id => texts.
 */
function buddy_extras_pro_module_texts() {
	return array(
		'moderation'    => array(
			'label'   => __( 'Reporting and Moderation', 'buddy-extras' ),
			'summary' => __( 'Members report what is wrong; moderators work one queue, warn and suspend.', 'buddy-extras' ),
		),
		'posting_rules' => array(
			'label'   => __( 'Posting Rules', 'buddy-extras' ),
			'summary' => __( 'Approval before posts appear, limits for new members and on fast posting.', 'buddy-extras' ),
		),
		'feature_roles' => array(
			'label'   => __( 'Who Can Use What', 'buddy-extras' ),
			'summary' => __( 'Give a feature to every member, or only to the roles you choose.', 'buddy-extras' ),
		),
		'hashtags'      => array(
			'label'   => __( 'Hashtags', 'buddy-extras' ),
			'summary' => __( '#tags in posts and replies become links to a feed of everything with that tag.', 'buddy-extras' ),
		),
		'polls'         => array(
			'label'   => __( 'Polls', 'buddy-extras' ),
			'summary' => __( 'Members add a poll to a post: two or more options, and a closing date if they like.', 'buddy-extras' ),
		),
		'gifs'          => array(
			'label'   => __( 'GIF Picker', 'buddy-extras' ),
			'summary' => __( 'Members search GIPHY through your site and add a GIF to their post.', 'buddy-extras' ),
		),
		'rich_text'     => array(
			'label'   => __( 'Rich Text Editor', 'buddy-extras' ),
			'summary' => __( 'Bold, italic, links, lists and quotes in posts and replies.', 'buddy-extras' ),
		),
		'sharing'       => array(
			'label'   => __( 'Sharing', 'buddy-extras' ),
			'summary' => __( 'Members share another member\'s public post to their own profile, with a few words of their own.', 'buddy-extras' ),
		),
		'trending'      => array(
			'label'   => __( 'Trending Posts', 'buddy-extras' ),
			'summary' => __( 'A Trending tab and block with the public posts that got the most likes, reactions and comments.', 'buddy-extras' ),
		),
		'points'        => array(
			'label'   => __( 'Points and Levels', 'buddy-extras' ),
			'summary' => __( 'Likes earn points, points give levels, and a leaderboard ranks the members.', 'buddy-extras' ),
		),
		'paid_groups'   => array(
			'label'   => __( 'Paid Groups', 'buddy-extras' ),
			'summary' => __( 'Sell access to groups with WooCommerce products: buyers join, and leave when their access ends.', 'buddy-extras' ),
		),
	);
}

/**
 * Whether the active Buddy Extras Pro is too old for this copy: one made for
 * BUDDY_EXTRAS_OPEN_CORE 1 (Pro 3.0.0) still has approving what waits, which
 * is here now, and lacks warning and suspending, which it took over.
 *
 * @since 4.0.0
 *
 * @return bool
 */
function buddy_extras_pro_too_old() {
	return defined( 'BUDDY_EXTRAS_PRO_NEEDS' ) && (int) constant( 'BUDDY_EXTRAS_PRO_NEEDS' ) < 2;
}

/**
 * Keeps a Buddy Extras Pro that is too old from registering its modules
 * (plugins_loaded 0, before the registry asks for them): two copies of the
 * same functions would stop the site. The settings page says to update it.
 *
 * @since 4.0.0
 * @access private
 */
function buddy_extras_pro_hold_back() {
	if ( buddy_extras_pro_too_old() && class_exists( 'Buddy_Extras_Pro' ) ) {
		remove_action( 'buddy_extras_register_modules', array( 'Buddy_Extras_Pro', 'register_modules' ) );
		remove_action( 'buddy_extras_register_modules', array( 'Buddy_Extras_Pro', 'register_commands' ) );
	}
}

/**
 * The ids of the Pro modules that are not here: all of them without Buddy
 * Extras Pro, none with it.
 *
 * @since 3.0.0
 *
 * @return string[]
 */
function buddy_extras_pro_modules_missing() {
	return array_values(
		array_filter(
			array_keys( buddy_extras_pro_modules() ),
			function ( $id ) {
				return null === buddy_extras_get_module( $id );
			}
		)
	);
}

/**
 * Those of them that this site had switched on, which therefore stopped.
 *
 * @since 3.0.0
 *
 * @return string[]
 */
function buddy_extras_pro_modules_stopped() {
	return array_values(
		array_filter(
			buddy_extras_pro_modules_missing(),
			function ( $id ) {
				return ! empty( buddy_extras_stored_setting( $id ) );
			}
		)
	);
}

/**
 * How many posts and replies wait for a moderator, for the settings page of a
 * site without Posting Rules: nobody can approve them, so they stay hidden.
 * What a moderator refused is not counted.
 *
 * @since 3.0.0
 *
 * @return int
 */
function buddy_extras_pro_waiting_posts() {
	global $wpdb;

	if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'activity' ) || ! buddy_extras_activity_audience_enforced() ) {
		return 0;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Once, on one admin page; the number must be the one of now.
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*) FROM %i a WHERE a.privacy = %s AND a.is_spam = 0 AND NOT EXISTS ( SELECT 1 FROM %i m WHERE m.activity_id = a.id AND m.meta_key = %s )',
			Buddy_Extras_Activity_Audience_Column::table(),
			Buddy_Extras_Activity_Audience_Column::WAITING,
			bp_core_get_table_prefix() . 'bp_activity_meta',
			BUDDY_EXTRAS_REFUSED_META
		)
	);
}
