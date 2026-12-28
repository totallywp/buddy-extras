<?php
/**
 * Integration test of Pinned Posts (includes/pinned-posts/, docs/features/pinned-posts.md):
 * - the registration (off, experimental, its settings and tab) and the
 *   multi-valued `pin` relation type;
 * - who may pin where (moderators to the site stream, members their own
 *   posts to their profile), public posts only, each place's switch;
 * - the site limit (the oldest pin goes), one profile pin (replaced);
 * - the stream: pinned first on page 1 only, not repeated, not on page 2,
 *   not in "Load newest" requests, never for a viewer who could not see
 *   the post (blocked author, group made private);
 * - unpinned on spam and deletion; personal data export; module off.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $tpp_failures, $tpp_passes, $tpp_created, $tpp_settings;

$tpp_failures = array();
$tpp_passes   = 0;
$tpp_created  = array(
	'users'      => array(),
	'activities' => array(),
	'groups'     => array(),
);
$tpp_settings = get_option( COMMUNITYKIT_SETTINGS_OPTION, null );
// Blocks apply only while Block and Mute is on (it is off on a new site).
update_option( COMMUNITYKIT_SETTINGS_OPTION, array_merge( (array) get_option( COMMUNITYKIT_SETTINGS_OPTION, array() ), array( 'privacy' => true ) ) );

if ( ! function_exists( 'communitykit_pinned_posts_set' ) || ! function_exists( 'communitykit_content_relation_set' ) ) {
	WP_CLI::error( 'CommunityKit must be active, with BuddyPress and its activity component.' );
}

/**
 * Records a check.
 *
 * @param bool   $condition Passed.
 * @param string $message   What.
 */
function tpp_assert( $condition, $message ) {
	global $tpp_failures, $tpp_passes;
	if ( $condition ) {
		++$tpp_passes;
	} else {
		$tpp_failures[] = $message;
		WP_CLI::warning( 'FAIL: ' . $message );
	}
}

/**
 * Records an equality check.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What.
 */
function tpp_equals( $expected, $actual, $message ) {
	tpp_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Name.
 * @return int
 */
function tpp_user( $name ) {
	global $tpp_created;
	$login = 'bx-pin-' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name . ' Pintest',
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create ' . $login . ': ' . $id->get_error_message() );
	}
	$tpp_created['users'][] = (int) $id;
	return (int) $id;
}

/**
 * Creates a post.
 *
 * @param int    $user_id Author.
 * @param string $text    Text.
 * @return int
 */
function tpp_post( $user_id, $text ) {
	global $tpp_created;
	$id                          = (int) bp_activity_post_update(
		array(
			'user_id' => $user_id,
			'content' => $text,
		)
	);
	$tpp_created['activities'][] = $id;
	return $id;
}

/**
 * Acts as a member (WordPress and BuddyPress).
 *
 * @param int $user_id Member (0 = logged out).
 */
function tpp_as( $user_id ) {
	wp_set_current_user( $user_id );
	if ( function_exists( 'communitykit_visibility_flush_members' ) ) {
		communitykit_visibility_flush_members();
	}
}


/**
 * Changes settings (merged).
 *
 * @param array<string, mixed> $values Values.
 */
function tpp_settings( $values ) {
	$settings = (array) get_option( COMMUNITYKIT_SETTINGS_OPTION, array() );
	update_option( COMMUNITYKIT_SETTINGS_OPTION, array_merge( $settings, $values ) );
}

/**
 * The stream as the current member sees it, in a pinned context.
 *
 * @param string               $context  `site` or `profile`.
 * @param array<string, mixed> $args     bp_has_activities() arguments.
 * @return array{ids: int[], pinned: int[]}
 */
function tpp_stream( $context, $args = array() ) {
	global $activities_template;
	$force = static function () use ( $context ) {
		return $context;
	};
	add_filter( 'communitykit_pinned_posts_context', $force );
	bp_has_activities(
		array_merge(
			array(
				'per_page' => 3,
				'page'     => 1,
			),
			$args
		)
	);
	remove_filter( 'communitykit_pinned_posts_context', $force );
	$ids    = array();
	$pinned = array();
	foreach ( (array) $activities_template->activities as $item ) {
		$ids[] = (int) $item->id;
		if ( ! empty( $item->communitykit_pinned ) ) {
			$pinned[] = (int) $item->id;
		}
	}
	return array(
		'ids'    => $ids,
		'pinned' => $pinned,
	);
}

/**
 * Deletes what the test created.
 */
function tpp_cleanup() {
	global $tpp_created;
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $tpp_created['activities'] as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	foreach ( $tpp_created['groups'] as $id ) {
		groups_delete_group( $id );
	}
	foreach ( $tpp_created['users'] as $id ) {
		wp_delete_user( $id );
	}
}

add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );

if ( ! has_filter( 'bp_has_activities', 'communitykit_pinned_posts_prepend' ) ) {
	communitykit_pinned_posts_setup();
}

try {
	// Registration.
	$module = communitykit_get_module( 'pinned_posts' );
	tpp_assert( is_array( $module ), 'registration: registered' );
	tpp_equals( false, $module['default'], 'registration: off by default' );
	tpp_equals( true, $module['experimental'], 'registration: experimental' );
	tpp_equals( array(), $module['options'], 'registration: no options of its own (settings live in communitykit_settings)' );
	tpp_equals( null, $module['tables'], 'registration: no table' );
	$defaults = communitykit_default_settings();
	tpp_equals( array( false, true, 1, true ), array( $defaults['pinned_posts'], $defaults['pinned_posts_site'], $defaults['pinned_posts_site_limit'], $defaults['pinned_posts_profile'] ), 'registration: defaults' );
	tpp_equals( 5, communitykit_sanitize_setting( 'pinned_posts_site_limit', 9 ), 'settings: limit at most 5' );
	tpp_equals( 1, communitykit_sanitize_setting( 'pinned_posts_site_limit', 0 ), 'settings: limit at least 1' );
	$tpp_type = communitykit_get_relation_type( 'content', 'pin' );
	tpp_assert( is_array( $tpp_type ) && ! empty( $tpp_type['multiple'] ), 'relation: `pin` is multi-valued' );

	$admin = tpp_user( 'Admin' );
	( new WP_User( $admin ) )->set_role( 'administrator' );
	$alice = tpp_user( 'Alice' );
	$bob   = tpp_user( 'Bob' );

	// Five posts of Alice's (oldest first), one of Bob's, one of the admin's.
	$tpp_posts = array();
	for ( $i = 1; $i <= 5; $i++ ) {
		$tpp_posts[ $i ] = tpp_post( $alice, 'Pin test ' . $i );
	}
	$b1 = tpp_post( $bob, 'Bob pin test' );
	$m1 = tpp_post( $admin, 'Admin pin test' );

	// A private group's post.
	$group                       = (int) groups_create_group(
		array(
			'creator_id' => $alice,
			'name'       => 'Pin test group',
			'slug'       => 'bx-pin-group-' . wp_generate_password( 6, false, false ),
			'status'     => 'public',
		)
	);
	$tpp_created['groups'][]     = $group;
	$g1                          = (int) groups_post_update(
		array(
			'user_id'  => $alice,
			'group_id' => $group,
			'content'  => 'Pin test group post',
		)
	);
	$tpp_created['activities'][] = $g1;

	$reply                       = (int) bp_activity_new_comment(
		array(
			'user_id'     => $bob,
			'activity_id' => $tpp_posts[1],
			'parent_id'   => $tpp_posts[1],
			'content'     => 'A reply',
		)
	);
	$tpp_created['activities'][] = $reply;

	// Permissions.
	tpp_assert( communitykit_pinned_posts_can_pin( $tpp_posts[1], $admin, 'site' ), 'permissions: a moderator pins to the site' );
	tpp_assert( ! communitykit_pinned_posts_can_pin( $tpp_posts[1], $alice, 'site' ), 'permissions: a member does not pin to the site' );
	tpp_assert( communitykit_pinned_posts_can_pin( $tpp_posts[1], $alice, 'profile' ), 'permissions: a member pins their own post to their profile' );
	tpp_assert( ! communitykit_pinned_posts_can_pin( $tpp_posts[1], $bob, 'profile' ), 'permissions: not someone else\'s post' );
	tpp_assert( ! communitykit_pinned_posts_can_pin( $tpp_posts[1], $admin, 'profile' ), 'permissions: a moderator does not pin someone\'s post to their profile' );
	tpp_assert( ! communitykit_pinned_posts_can_pin( $reply, $admin, 'site' ), 'permissions: not a reply' );
	tpp_assert( ! communitykit_pinned_posts_can_pin( $tpp_posts[1], 0, 'site' ), 'permissions: not logged out' );
	tpp_assert( communitykit_pinned_posts_can_pin( $g1, $admin, 'site' ), 'permissions: a public group\'s post' );
	tpp_assert( is_wp_error( communitykit_pinned_posts_set( $alice, $tpp_posts[1], 'site', true ) ), 'permissions: refused for a member' );
	tpp_assert( is_wp_error( communitykit_pinned_posts_set( $admin, $tpp_posts[1], 'elsewhere', true ) ), 'permissions: unknown place refused' );
	tpp_settings( array( 'pinned_posts_site' => false ) );
	tpp_assert( ! communitykit_pinned_posts_can_pin( $tpp_posts[1], $admin, 'site' ), 'settings: site pinning off' );
	tpp_settings( array( 'pinned_posts_site' => true ) );

	// Labels: the place named only when both apply.
	wp_set_current_user( $admin );
	$own = new BP_Activity_Activity( $m1 );
	tpp_equals( 'Pin to site activity', communitykit_pinned_posts_button_label( $own, 'site', false ), 'label: both places, site' );
	tpp_equals( 'Unpin from my profile', communitykit_pinned_posts_button_label( $own, 'profile', true ), 'label: both places, profile' );
	tpp_equals( 'Pin', communitykit_pinned_posts_button_label( new BP_Activity_Activity( $tpp_posts[1] ), 'site', false ), 'label: one place' );

	// Site limit 1: pinning another replaces it.
	tpp_equals( true, communitykit_pinned_posts_set( $admin, $tpp_posts[1], 'site', true ), 'site: pinned' );
	tpp_equals( true, communitykit_pinned_posts_set( $admin, $tpp_posts[2], 'site', true ), 'site: another pinned' );
	tpp_equals( array( $tpp_posts[2] ), communitykit_pinned_posts_site_ids(), 'site limit 1: replaced' );
	tpp_settings( array( 'pinned_posts_site_limit' => 2 ) );
	communitykit_pinned_posts_set( $admin, $tpp_posts[3], 'site', true );
	communitykit_pinned_posts_set( $admin, $tpp_posts[4], 'site', true );
	tpp_equals( array( $tpp_posts[4], $tpp_posts[3] ), communitykit_pinned_posts_site_ids(), 'site limit 2: the oldest pin goes' );

	// Profile: one, replaced.
	tpp_equals( true, communitykit_pinned_posts_set( $alice, $tpp_posts[1], 'profile', true ), 'profile: pinned' );
	tpp_equals( true, communitykit_pinned_posts_set( $alice, $tpp_posts[5], 'profile', true ), 'profile: another' );
	tpp_equals( $tpp_posts[5], communitykit_pinned_posts_profile_id( $alice ), 'profile: replaced' );
	tpp_assert( ! communitykit_pinned_posts_is_pinned( $tpp_posts[1], 'profile' ), 'profile: the first is unpinned' );

	// One post in both places.
	communitykit_pinned_posts_set( $admin, $m1, 'profile', true );
	communitykit_pinned_posts_set( $admin, $m1, 'site', true );
	tpp_assert( communitykit_pinned_posts_is_pinned( $m1, 'profile' ) && communitykit_pinned_posts_is_pinned( $m1, 'site' ), 'both places at once' );
	communitykit_pinned_posts_set( $admin, $m1, 'site', false );
	tpp_assert( communitykit_pinned_posts_is_pinned( $m1, 'profile' ) && ! communitykit_pinned_posts_is_pinned( $m1, 'site' ), 'unpinning one place keeps the other' );
	tpp_equals( array( $tpp_posts[4] ), communitykit_pinned_posts_site_ids(), 'site: the admin\'s pin had replaced the oldest (limit 2), and is gone again' );

	// Site stream with posts 4 and 2 pinned, as Bob, three per page.
	communitykit_pinned_posts_set( $admin, $tpp_posts[2], 'site', true );
	tpp_equals( array( $tpp_posts[2], $tpp_posts[4] ), communitykit_pinned_posts_site_ids(), 'site: newest pin first' );
	tpp_as( $bob );
	$scope = array(
		'filter_query' => array(
			array(
				'column'  => 'user_id',
				'value'   => array( $alice, $bob, $admin ),
				'compare' => 'IN',
			),
		),
	);
	$page1 = tpp_stream( 'site', $scope );
	tpp_equals( array( $tpp_posts[2], $tpp_posts[4] ), array_slice( $page1['ids'], 0, 2 ), 'stream: pinned first, newest pin first' );
	tpp_equals( array( $tpp_posts[2], $tpp_posts[4] ), $page1['pinned'], 'stream: marked as pinned' );
	tpp_equals( 5, count( $page1['ids'] ), 'stream: page 1 has its own three entries after the pinned ones' );
	tpp_equals( count( $page1['ids'] ), count( array_unique( $page1['ids'] ) ), 'stream: no entry twice' );
	$page2 = tpp_stream( 'site', array_merge( $scope, array( 'page' => 2 ) ) );
	tpp_equals( array(), array_intersect( $page2['ids'], array( $tpp_posts[2], $tpp_posts[4] ) ), 'stream: not on page 2' );
	tpp_equals( array(), $page2['pinned'], 'stream: page 2 has no pinned entry' );
	tpp_equals( array(), array_intersect( $page1['ids'], $page2['ids'] ), 'stream: pages do not overlap' );
	$newest = tpp_stream( 'site', array_merge( $scope, array( 'since' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ) );
	tpp_equals( array(), array_intersect( $newest['ids'], array( $tpp_posts[2], $tpp_posts[4] ) ), 'stream: "Load newest" requests do not bring the pinned posts again' );
	$none = tpp_stream( '', $scope );
	tpp_equals( array(), $none['pinned'], 'stream: other streams untouched' );

	// Profile stream.
	add_filter(
		'bp_displayed_user_id',
		$tpp_displayed = static function () use ( $alice ) {
			return $alice;
		}
	);
	$profile = tpp_stream( 'profile', array( 'user_id' => $alice ) );
	tpp_equals( $tpp_posts[5], $profile['ids'][0], 'profile: the pinned post first' );
	tpp_equals( array( $tpp_posts[5] ), $profile['pinned'], 'profile: marked' );
	tpp_equals( 1, count( array_keys( $profile['ids'], $tpp_posts[5], true ) ), 'profile: once' );

	// The load-more link of page 1 takes its offset from the first entry that is not pinned.
	global $activities_template;
	$force = static function () {
		return 'site';
	};
	add_filter( 'communitykit_pinned_posts_context', $force );
	bp_has_activities( array_merge( $scope, array( 'per_page' => 3 ) ) );
	remove_filter( 'communitykit_pinned_posts_context', $force );
	$first_unpinned = 0;
	foreach ( $activities_template->activities as $item ) {
		if ( empty( $item->communitykit_pinned ) ) {
			$first_unpinned = (int) $item->id;
			break;
		}
	}
	$tpp_link = communitykit_pinned_posts_load_more_link( add_query_arg( 'offset_lower', $tpp_posts[2], 'http://example.invalid/activity/?acpage=2' ), '', $activities_template );
	tpp_equals( (string) $first_unpinned, (string) wp_parse_args( (string) wp_parse_url( $tpp_link, PHP_URL_QUERY ) )['offset_lower'], 'load more: offset from the first entry that is not pinned' );

	// The Wall's profile stream passes its own ids as `include`: the pin leaves that list.
	$wall_on    = static function () {
		return true;
	};
	$profile_on = static function () {
		return 'profile';
	};
	{
		add_filter( 'communitykit_pinned_posts_is_wall', $wall_on );
		add_filter( 'communitykit_pinned_posts_context', $profile_on );
		$r = communitykit_pinned_posts_parse_args(
			array(
				'include' => $tpp_posts[5] . ',' . $tpp_posts[4],
				'user_id' => $alice,
				'scope'   => 'just-me',
			)
		);
		remove_filter( 'communitykit_pinned_posts_is_wall', $wall_on );
		remove_filter( 'communitykit_pinned_posts_context', $profile_on );
		tpp_equals( (string) $tpp_posts[4], (string) $r['include'], 'wall: the pinned post leaves the Wall\'s list' );
	}
	remove_filter( 'bp_displayed_user_id', $tpp_displayed );

	// A blocked viewer: Alice blocks Bob, her pinned posts are not shown to him.
	communitykit_member_relation_add( $alice, $bob, 'block' );
	tpp_as( $bob );
	tpp_equals( array(), tpp_stream( 'site', $scope )['pinned'], 'blocked: no pinned post of the author' );
	communitykit_member_relation_remove( $alice, $bob, 'block' );
	tpp_as( $bob );

	// A pinned group post whose group goes private.
	tpp_settings( array( 'pinned_posts_site_limit' => 3 ) );
	communitykit_pinned_posts_set( $admin, $g1, 'site', true );
	tpp_assert( in_array( $g1, tpp_stream( 'site' )['pinned'], true ), 'group: a public group\'s pinned post is shown' );
	groups_edit_group_settings( $group, false, 'private' );
	$item                = new BP_Activity_Activity( $g1 );
	$item->hide_sitewide = 1;
	$item->save();
	tpp_as( $bob );
	tpp_assert( ! in_array( $g1, tpp_stream( 'site' )['pinned'], true ), 'group: not shown once the group is private' );

	// Spam unpins; deletion removes the rows.
	$spam = new BP_Activity_Activity( $tpp_posts[2] );
	bp_activity_mark_as_spam( $spam );
	$spam->save();
	tpp_assert( ! communitykit_pinned_posts_is_pinned( $tpp_posts[2], 'site' ), 'spam: unpinned' );
	bp_activity_delete( array( 'id' => $tpp_posts[4] ) );
	tpp_assert( ! in_array( $tpp_posts[4], communitykit_pinned_posts_site_ids(), true ), 'deleted: unpinned' );

	// Personal data.
	$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
	$export    = call_user_func( $exporters['communitykit-content-relations']['callback'], get_userdata( $alice )->user_email, 1 );
	tpp_assert( in_array( 'Pinned posts', wp_list_pluck( $export['data'], 'group_label' ), true ), 'export: pins under their own label' );

	// Buttons: only while the module is active, only for those who may.
	tpp_settings( array( 'pinned_posts' => false ) );
	tpp_as( $admin );
	tpp_assert( false === strpos( communitykit_ui_entry_actions_html( new BP_Activity_Activity( $tpp_posts[3] ), 'activity', $admin ), 'pin-site' ), 'module off: no Pin button' );
	tpp_settings( array( 'pinned_posts' => true ) );
	$html = communitykit_ui_entry_actions_html( new BP_Activity_Activity( $tpp_posts[3] ), 'activity', $admin );
	tpp_assert( false !== strpos( $html, 'data-communitykit-action="pin-site"' ), 'module on: the moderator\'s Pin button' );
	tpp_assert( false === strpos( $html, 'pin-profile' ), 'module on: no profile pin of someone else\'s post' );
	tpp_as( $bob );
	tpp_assert( false === strpos( communitykit_ui_entry_actions_html( new BP_Activity_Activity( $tpp_posts[3] ), 'activity', $bob ), 'pin-' ), 'module on: a member gets no button on another\'s post' );

	/*
	 * The settings tab: a card like every other module tab, same fields.
	 */
	ob_start();
	communitykit_pinned_posts_render_tab( 'pinned_posts' );
	$tpp_tab = (string) ob_get_clean();
	tpp_assert( false !== strpos( $tpp_tab, 'class="communitykit-admin-card"' ) && false === strpos( $tpp_tab, 'form-table' ), 'tab: the settings are in a card, not a form table' );
	tpp_assert( false !== strpos( $tpp_tab, 'value="Save changes"' ) && false !== strpos( $tpp_tab, 'Saves the Pinned Posts settings.' ), 'tab: Save changes and what it saves' );
	tpp_assert( false !== strpos( $tpp_tab, 'Good to know' ), 'tab: a Good to know list' );
	tpp_assert( false !== strpos( $tpp_tab, 'name="communitykit_settings[_tab]" value="pinned-posts"' ), 'tab: saves only its own keys' );
	foreach ( array( 'pinned_posts_site', 'pinned_posts_site_limit', 'pinned_posts_profile' ) as $tpp_field ) {
		tpp_assert( false !== strpos( $tpp_tab, 'name="communitykit_settings[' . $tpp_field . ']"' ), 'tab: the field ' . $tpp_field );
	}
} catch ( Throwable $e ) {
	tpp_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

// Clean up.
tpp_as( 0 );
tpp_cleanup();
if ( null === $tpp_settings ) {
	delete_option( COMMUNITYKIT_SETTINGS_OPTION );
} else {
	update_option( COMMUNITYKIT_SETTINGS_OPTION, $tpp_settings );
}
tpp_assert( array() === communitykit_pinned_posts_site_ids() || ! array_intersect( communitykit_pinned_posts_site_ids(), $tpp_created['activities'] ), 'cleanup: no pin left' );

// @phpstan-ignore if.alwaysFalse ($tpp_failures is filled by tpp_assert() through a global.)
if ( $tpp_failures ) {
	WP_CLI::error( sprintf( 'Pinned Posts tests: %d passed, %d failed.', $tpp_passes, count( $tpp_failures ) ) );
}
WP_CLI::success( sprintf( 'Pinned Posts tests: %d passed.', $tpp_passes ) );
