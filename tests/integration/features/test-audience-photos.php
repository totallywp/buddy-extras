<?php
/**
 * Integration test of Post Audience for photos (includes/audience/audience-photos.php,
 * docs/features/audience.md, "Photos"): what it answers the plugin that runs
 * Photos, through the filters that plugin asks. It needs no photos and no
 * such plugin: a photo is here what the filters get, its post and uploader.
 * - the matrix: every level x profile or group x photo of the post or of a
 *   reply x every kind of viewer; the expected answer is written out below
 *   (the uploader and moderators always), not taken from the code; PHP = SQL
 *   = tagging; a no of the photo's own rules stays a no;
 * - the same with the module off while limited posts exist;
 * - a reply's photo by another member; tags and their unread notices when an
 *   audience shrinks and widens.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride, WordPress.DB.DirectDatabaseQuery -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $wpdb, $tap_failures, $tap_passes, $tap_created, $tap_settings, $tap_state;

$tap_failures = array();
$tap_passes   = 0;
$tap_created  = array(
	'users'      => array(),
	'activities' => array(),
	'groups'     => array(),
);
$tap_settings = get_option( COMMUNITYKIT_SETTINGS_OPTION, null );
$tap_state    = get_option( COMMUNITYKIT_AUDIENCE_OPTION, null );

if ( ! function_exists( 'communitykit_activity_audience_sql' ) || ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'activity' ) || ! bp_is_active( 'groups' ) || ! bp_is_active( 'friends' ) || ! bp_is_active( 'notifications' ) ) {
	WP_CLI::warning( 'Skipped: needs BuddyPress with its activity, groups, friends and notifications components.' );
	return;
}

/**
 * Records a check.
 *
 * @param bool   $condition Passed.
 * @param string $message   What.
 */
function tap_assert( $condition, $message ) {
	global $tap_failures, $tap_passes;
	if ( $condition ) {
		++$tap_passes;
	} else {
		$tap_failures[] = $message;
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
function tap_equals( $expected, $actual, $message ) {
	tap_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Name (one word).
 * @return int
 */
function tap_user( $name ) {
	global $tap_created;
	$login = 'bxaph' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $old->ID );
	}
	$id = (int) wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.test',
			'display_name' => $name,
		)
	);
	bp_update_user_last_activity( $id, bp_core_current_time() );
	$tap_created['users'][] = $id;

	return $id;
}

/**
 * Acts as a member.
 *
 * @param int $user_id Member, 0 for a visitor.
 */
function tap_as( $user_id ) {
	wp_set_current_user( $user_id );
	tap_bp_user( 'loggedin_user', $user_id );
}

/**
 * Tells BuddyPress who is logged in.
 *
 * @param string $which   loggedin_user.
 * @param int    $user_id Member, 0 for nobody.
 */
function tap_bp_user( $which, $user_id ) {
	$bp               = buddypress();
	$bp->{$which}->id = $user_id;
}

/**
 * What the filters answer about a photo: may the viewer see it, in PHP and
 * in SQL.
 *
 * @param int  $activity_id Post or reply it is in.
 * @param int  $uploader    Whose it is.
 * @param int  $viewer      Viewer, 0 for a visitor.
 * @param bool $so_far      What the photo's own rules said.
 * @return bool[] PHP, SQL.
 */
function tap_sees( $activity_id, $uploader, $viewer, $so_far = true ) {
	global $wpdb;
	$photo = (object) array(
		'activity_id' => $activity_id,
		'user_id'     => $uploader,
	);
	$rule  = apply_filters(
		'mediakit_bp_photos_privacy_sql',
		$so_far ? '( 1 = 1 )' : '( 1 = 0 )',
		$viewer,
		array(
			'type'  => 'photo',
			'alias' => 'p',
		)
	);

	return array(
		apply_filters( 'mediakit_bp_photos_viewer_can_see', $so_far, $photo, $viewer ),
		null !== $wpdb->get_var( $wpdb->prepare( "SELECT p.activity_id FROM ( SELECT %d AS activity_id, %d AS user_id ) p WHERE {$rule}", $activity_id, $uploader ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The rule under test, prepared by it.
	);
}

/**
 * Makes a post.
 *
 * @param int $author   Author.
 * @param int $group_id Group, 0 for the profile.
 * @return int
 */
function tap_post( $author, $group_id = 0 ) {
	global $tap_created;
	$id = (int) bp_activity_add(
		array(
			'user_id'       => $author,
			'component'     => $group_id ? 'groups' : 'activity',
			'type'          => 'activity_update',
			'content'       => 'Audience photo test',
			'item_id'       => $group_id,
			'hide_sitewide' => 0,
		)
	);

	$tap_created['activities'][] = $id;

	return $id;
}

/**
 * Replies to a post.
 *
 * @param int $author Who replies.
 * @param int $post   Post.
 * @return int
 */
function tap_reply( $author, $post ) {
	return (int) bp_activity_new_comment(
		array(
			'activity_id' => $post,
			'parent_id'   => $post,
			'user_id'     => $author,
			'content'     => 'A reply with a photo',
		)
	);
}

/**
 * Settings.
 *
 * @param array<string, mixed> $values Values.
 */
function tap_settings( $values ) {
	update_option( COMMUNITYKIT_SETTINGS_OPTION, array_merge( (array) get_option( COMMUNITYKIT_SETTINGS_OPTION, array() ), $values ) );
}

/**
 * Deletes what the test made and puts the options back.
 */
function tap_restore() {
	global $tap_created, $tap_settings, $tap_state;
	tap_as( 0 );
	foreach ( $tap_created['activities'] as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	foreach ( $tap_created['groups'] as $id ) {
		groups_delete_group( $id );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $tap_created['users'] as $id ) {
		if ( get_userdata( $id ) ) {
			wp_delete_user( $id );
		}
	}
	$tap_created = array(
		'users'      => array(),
		'activities' => array(),
		'groups'     => array(),
	);
	if ( null === $tap_settings ) {
		delete_option( COMMUNITYKIT_SETTINGS_OPTION );
	} else {
		update_option( COMMUNITYKIT_SETTINGS_OPTION, $tap_settings );
	}
	if ( null !== $tap_state ) {
		update_option( COMMUNITYKIT_AUDIENCE_OPTION, $tap_state );
	}
	CommunityKit_Activity_Audience_Column::refresh_limited();
}
register_shutdown_function( 'tap_restore' );

$_SERVER['HTTP_HOST'] = (string) wp_parse_url( home_url(), PHP_URL_HOST );
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
// WP-CLI is exempt from the list rule: the test asks as a page would.
add_filter( 'communitykit_audience_list_exempt', '__return_false' );

try {
	tap_settings(
		array(
			'audience' => true,
			'privacy'  => false,
		)
	);
	$module = communitykit_get_module( 'audience' );
	call_user_func( $module['load'], true );
	require_once COMMUNITYKIT_DIR . 'includes/audience/audience-photos.php';
	tap_equals( true, communitykit_activity_audience_enforced(), 'on: enforced' );
	tap_equals( 20, has_filter( 'mediakit_bp_photos_privacy_sql', 'communitykit_audience_photos_sql' ), 'the photo rule is hooked' );

	/*
	 * People and a public group.
	 */
	$author = tap_user( 'Ann' );
	$friend = tap_user( 'Bea' );
	$other  = tap_user( 'Cas' );
	$member = tap_user( 'Dan' );
	$mod    = tap_user( 'Gus' );
	( new WP_User( $mod ) )->add_cap( 'bp_moderate' );
	clean_user_cache( $mod );
	friends_add_friend( $author, $friend, true );

	$group                   = (int) groups_create_group(
		array(
			'creator_id' => $author,
			'name'       => 'Audience photos',
			'slug'       => 'bxaph-group-' . wp_rand(),
			'status'     => 'public',
		)
	);
	$tap_created['groups'][] = $group;
	groups_join_group( $group, $member );

	$viewers = array(
		'author'    => $author,
		'friend'    => $friend,
		'stranger'  => $other,
		'member'    => $member,
		'visitor'   => 0,
		'moderator' => $mod,
	);

	/**
	 * Who the level lets in, written out (author and moderators apart).
	 */
	$level_allows = static function ( $level, $viewer, $in_group ) use ( $friend, $member, $author ) {
		switch ( $level ) {
			case 'public':
				return true;
			case 'loggedin':
				return $viewer > 0;
			case 'friends':
				return $viewer === $friend;
			case 'grouponly':
				return $in_group && in_array( $viewer, array( $author, $member ), true );
			default:
				return false;
		}
	};

	/*
	 * The cases: a post and a reply by the author, per level, on the profile
	 * and in the group.
	 */
	$cases = array();
	foreach ( array( 'profile', 'group' ) as $place ) {
		$levels = 'group' === $place ? array( 'public', 'loggedin', 'grouponly', 'friends', 'onlyme' ) : array( 'public', 'loggedin', 'friends', 'onlyme' );
		foreach ( $levels as $level ) {
			tap_as( $author );
			$post  = tap_post( $author, 'group' === $place ? $group : 0 );
			$reply = tap_reply( $author, $post );
			tap_equals( true, communitykit_set_activity_audience( $post, $level ), "set {$level} on a {$place} post" );
			$cases[] = array( "photo of a {$place} {$level} post", $place, $level, $post );
			$cases[] = array( "photo of a reply to a {$place} {$level} post", $place, $level, $reply );
		}
	}

	$matrix = static function ( $when ) use ( $cases, $viewers, $level_allows, $author, $mod ) {
		foreach ( $viewers as $who => $viewer ) {
			tap_as( $viewer );
			foreach ( $cases as $case ) {
				list( $label, $place, $level, $activity_id ) = $case;

				$want = $viewer === $author || $viewer === $mod || $level_allows( $level, $viewer, 'group' === $place );
				tap_equals( array( $want, $want ), tap_sees( $activity_id, $author, $viewer ), "{$when}: {$who} and the {$label}: PHP and SQL" );
				tap_equals( array( false, false ), tap_sees( $activity_id, $author, $viewer, false ), "{$when}: {$who} and the {$label}: a no stays a no" );
				if ( $viewer > 0 ) {
					tap_equals( $want, apply_filters( 'mediakit_bp_photos_tag_user_can_see', true, new BP_Activity_Activity( $activity_id ), $viewer ), "{$when}: {$who} and the {$label}: may be tagged" );
				}
			}
			// Without a post, or with one that is gone, only the photo's own rules count.
			foreach ( array( 0, 999999999 ) as $none ) {
				tap_equals( array( true, true ), tap_sees( $none, $author, $viewer ), "{$when}: {$who} and a photo of the post {$none}" );
			}
			tap_equals( true, apply_filters( 'mediakit_bp_photos_viewer_can_see', true, (object) array( 'user_id' => $author ), $viewer ), "{$when}: {$who}: an object without a post (an album) is left alone" );
			tap_equals( '( 1 = 1 )', apply_filters( 'mediakit_bp_photos_privacy_sql', '( 1 = 1 )', $viewer, array( 'type' => 'album', 'alias' => 'a' ) ), "{$when}: {$who}: albums are left alone in SQL" ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One line.
		}
		tap_as( 0 );
	};
	$matrix( 'module on' );
	tap_equals( '( 1 = 0 )', apply_filters( 'mediakit_bp_photos_privacy_sql', '( 1 = 1 )', $other, array( 'type' => 'photo', 'alias' => 'p; x' ) ), 'an alias that is none: nothing' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One line.

	/*
	 * A reply's photo by another member follows the post; its uploader still sees it.
	 */
	tap_as( $author );
	$post = tap_post( $author );
	communitykit_set_activity_audience( $post, 'friends' );
	tap_as( $friend );
	$reply = tap_reply( $friend, $post );
	tap_assert( $reply > 0, 'a friend replies to a friends post' );
	tap_as( $author );
	tap_equals( true, communitykit_change_activity_audience( $post, 'onlyme', array( 'user_id' => $author ) ), 'the author makes it smaller' );
	foreach ( array(
		$friend => true,
		$author => true,
		$mod    => true,
		$other  => false,
		$member => false,
		0       => false,
	) as $viewer => $want ) {
		tap_equals( array( $want, $want ), tap_sees( $reply, $friend, $viewer ), "reply photo of the friend in an only-me post, viewer {$viewer}: PHP and SQL" );
	}

	/*
	 * Tags: hidden with their unread notice when the audience shrinks, back
	 * when it widens. The plugin that runs Photos holds them.
	 */
	tap_as( $author );
	$post = tap_post( $author );
	communitykit_set_activity_audience( $post, 'friends' );
	$notice  = array(
		'user_id'          => $friend,
		'item_id'          => $post,
		'component_name'   => 'mediakit_bp_photos',
		'component_action' => 'mediakit_bp_photo_tagged',
	);
	$notices = static function () use ( $notice ) {
		return (int) BP_Notifications_Notification::get_total_count( $notice + array( 'is_new' => 1 ) );
	};
	$shown   = static function () use ( $friend, $post, $author ) {
		return apply_filters( 'mediakit_bp_photos_display_tags', array( $friend ), $post, $author );
	};
	$tagged  = static function ( $ids, $activity_id ) use ( $friend, $post ) {
		return (int) $activity_id === (int) $post ? array( $friend ) : $ids;
	};
	add_filter( 'communitykit_audience_photos_tagged', $tagged, 10, 2 );
	bp_notifications_add_notification(
		$notice + array(
			'secondary_item_id' => $author,
			'allow_duplicate'   => true,
		)
	);
	tap_equals( array( array( $friend ), 1 ), array( $shown(), $notices() ), 'a friend is tagged in a friends post, and told' );
	tap_equals( true, communitykit_change_activity_audience( $post, 'onlyme', array( 'user_id' => $author ) ), 'the author makes it only me' );
	tap_equals( array( array(), 0 ), array( $shown(), $notices() ), 'the tag is no longer shown, the unread notice is gone' );
	tap_equals(
		true,
		communitykit_change_activity_audience(
			$post,
			'friends',
			array(
				'user_id' => $author,
				'force'   => true,
			)
		),
		'it is for friends again'
	);
	tap_equals( array( $friend ), $shown(), 'the tag shows again' );
	remove_filter( 'communitykit_audience_photos_tagged', $tagged, 10 );

	/*
	 * The module off with limited posts left: still closed.
	 */
	tap_settings( array( 'audience' => false ) );
	CommunityKit_Activity_Audience_Column::refresh_limited();
	tap_equals( true, communitykit_activity_audience_enforced(), 'off with limited posts: still enforced' );
	$matrix( 'module off' );
} catch ( Throwable $e ) {
	tap_assert( false, 'Exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

tap_restore();

$tap_failed = count( (array) $GLOBALS['tap_failures'] );
if ( $tap_failed > 0 ) {
	WP_CLI::error( $tap_failed . ' audience photo check(s) failed, ' . $tap_passes . ' passed.' );
}
WP_CLI::success( $tap_passes . ' audience photo checks passed.' );
