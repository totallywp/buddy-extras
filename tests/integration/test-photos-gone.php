<?php
/**
 * Integration test for this plugin without Photos (since 2.0.0: the plugin
 * MediaKit), and the rules that stayed for the photos a site has:
 *
 * 1. In no kind of request is anything of Photos loaded, hooked, scheduled or
 *    offered; what remains is listed in fixtures/photos-elsewhere/. Nor
 *    does a place to set it. In both cases: no plugin runs Photos, and
 *    another one does.
 * 2. The old constants say that photos are off.
 * 3. Stored settings that no module here registered stay as they are,
 *    whatever page is saved, and a form cannot add one.
 * 4. While no plugin runs Photos: one line in the place of a post's photos,
 *    the address of a picture for nobody (stream, feed, replies, shared
 *    posts, REST API, edit box), and a post without text can still be edited.
 * 5. The notice in wp-admin: what it says, to whom, and when it is gone.
 *
 * Run through tests/integration/run.sh (wp eval-file). What a request loads
 * is decided while it starts, so part 1 runs this file again, once per kind;
 * the rest runs in a process without MediaKit (without-photos.php). It
 * deletes everything it creates and stores no setting.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.
// phpcs:disable WordPress.WP.GlobalVariablesOverride -- wp eval-file runs this file inside a function: these are not globals.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- How the processes get their case.
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Cases and queries read better on one line.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

/**
 * The HTML a callable prints.
 *
 * @param callable $callback Callable.
 * @return string
 */
function pg_html( $callback ) {
	ob_start();
	call_user_func( $callback );
	return (string) ob_get_clean();
}

/**
 * What the stream, its feed and the replies show of some posts, by post.
 *
 * @param int[] $ids Posts.
 * @return array<int, string>
 */
function pg_stream( $ids ) {
	$shown = array();
	if ( bp_has_activities( array( 'include' => implode( ',', $ids ), 'per_page' => 100, 'display_comments' => 'threaded', 'show_hidden' => true ) ) ) {
		while ( bp_activities() ) {
			bp_the_activity();
			$activity = $GLOBALS['activities_template']->activity;
			$html     = bp_get_activity_content_body() . bp_get_activity_feed_item_description() . bp_get_activity_action();
			$html    .= pg_html(
				function () {
					do_action( 'bp_activity_entry_content' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's.
					do_action( 'bp_activity_entry_meta' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's.
				}
			);
			foreach ( empty( $activity->children ) ? array() : $activity->children as $comment ) {
				$activity->current_comment = $comment;
				$html                     .= bp_get_activity_comment_content();
				unset( $activity->current_comment );
			}
			$shown[ (int) $activity->id ] = $html;
		}
	}
	$GLOBALS['activities_template'] = null;

	return $shown;
}

/*
 * ---------------------------------------------------------------------------
 * One kind of request: its facts, for the process that asked.
 * ---------------------------------------------------------------------------
 */

$pg_case = json_decode( (string) getenv( 'BX_PHOTOS_GONE_CASE' ), true );
if ( is_array( $pg_case ) ) {
	require_once __DIR__ . '/fixtures/photos-elsewhere/loaded.php';
	wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
	if ( 'admin' === $pg_case['kind'] ) {
		do_action( 'admin_enqueue_scripts', 'settings_page_communitykit' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's.
	} elseif ( 'rest' === $pg_case['kind'] ) {
		rest_get_server();
	} elseif ( 'front' === $pg_case['kind'] ) {
		do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's.
	}
	$pg_facts = array(
		'asked'     => $GLOBALS['bx_photos_elsewhere_asked'] ?? null,
		'elsewhere' => communitykit_photos_run_elsewhere(),
		'active'    => communitykit_is_module_active( 'photos' ),
		'module'    => null !== communitykit_get_module( 'photos' ),
		'component' => is_object( communitykit_photos() ),
		'stylesafe' => function_exists( 'communitykit_photos_library_sql' ),
		'is'        => array( is_admin(), wp_doing_ajax() ),
		'constants' => array( COMMUNITYKIT_PHOTOS_STEPS_ASIDE, defined( 'BUDDYBOSS_PICS_ENABLED' ) ? BUDDYBOSS_PICS_ENABLED : null, defined( 'BUDDY_CLASSIC_PICS_ENABLED' ) ? BUDDY_CLASSIC_PICS_ENABLED : null ),
		'lines'     => bx_loaded_lines(),
		'pages'     => array(),
		'posts'     => empty( $pg_case['posts'] ) ? '' : implode( '', pg_stream( $pg_case['posts'] ) ),
	);
	if ( 'admin' === $pg_case['kind'] ) {
		set_current_screen( 'dashboard' ); // The notice is on three screens.
		$pg_facts['notice'] = substr_count(
			pg_html(
				function () {
					do_action( 'admin_notices' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's.
				}
			),
			'communitykit-photos-moved'
		);
		foreach ( array_merge( array_keys( CommunityKit_Settings::tabs() ), array( 'photos' ) ) as $pg_tab ) {
			$_GET['tab']                  = $pg_tab;
			$pg_facts['pages'][ $pg_tab ] = pg_html( array( 'CommunityKit_Settings', 'render' ) );
		}
	}
	echo "\n@@FACTS@@" . wp_json_encode( $pg_facts ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
	exit( 0 );
}

$bxp_test = __FILE__;
require __DIR__ . '/without-photos.php';

global $wpdb, $pg_failures, $pg_passes, $pg_created, $pg_restored;
$pg_failures = 0;
$pg_passes   = 0;
$pg_restored = false;
$pg_created  = array(
	'users'      => array(),
	'activities' => array(),
	'posts'      => array(),
);

/**
 * Records an assertion.
 *
 * @param bool   $condition Assertion.
 * @param string $message   What is being checked.
 */
function pg_assert( $condition, $message ) {
	global $pg_failures, $pg_passes;
	if ( $condition ) {
		++$pg_passes;
	} else {
		++$pg_failures;
		WP_CLI::warning( 'FAIL: ' . $message );
	}
}

/**
 * Asserts equality.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What is being checked.
 */
function pg_equals( $expected, $actual, $message ) {
	pg_assert( $expected === $actual, $message . ( $expected === $actual ? '' : ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' ) );
}

/**
 * Runs a request of a kind in a process of its own.
 *
 * @param string     $kind  front, admin, ajax, rest or cli.
 * @param array|null $other What the plugin that runs Photos answers; null: there is none.
 * @param int[]      $posts Posts to show.
 * @return array<string, mixed> Facts.
 * @throws Exception When the process fails.
 */
function pg_request( $kind, $other, $posts = array() ) {
	$context = array( 'front' => 'frontend', 'rest' => 'frontend', 'admin' => 'admin', 'ajax' => 'admin', 'cli' => 'cli' );
	putenv( 'BX_PHOTOS_ELSEWHERE=' . wp_json_encode( (array) $other ) );
	putenv( 'BX_PHOTOS_ELSEWHERE_ORDER=' . ( null === $other ? 'none' : 'after' ) );
	putenv( 'BX_PHOTOS_ELSEWHERE_AJAX=' . ( 'ajax' === $kind ? '1' : '' ) );
	putenv( 'BX_PHOTOS_GONE_CASE=' . wp_json_encode( compact( 'kind', 'posts' ) ) );
	$child = WP_CLI::runcommand(
		'eval-file ' . escapeshellarg( __FILE__ ) . ' --skip-plugins=mediakit-for-buddypress --context=' . $context[ $kind ] . ' --require=' . escapeshellarg( __DIR__ . '/fixtures/photos-elsewhere/start.php' ),
		array(
			'launch'     => true,
			'exit_error' => false,
			'return'     => 'all',
		)
	);
	putenv( 'BX_PHOTOS_GONE_CASE' );
	$facts = json_decode( trim( explode( '@@FACTS@@', $child->stdout )[1] ?? '' ), true );
	if ( ! is_array( $facts ) ) {
		throw new Exception( 'a process failed: ' . substr( $child->stdout . $child->stderr, -2000 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI output.
	}

	return $facts;
}

/**
 * Creates a member.
 *
 * @param string $name Short name.
 * @param string $role Role.
 * @return int
 */
function pg_user( $name, $role = 'subscriber' ) {
	global $pg_created;
	$login = 'bcx-gone-' . $name;
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = (int) wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password(),
			'user_email' => $login . '@example.invalid',
			'role'       => $role,
		)
	);
	bp_update_user_last_activity( $id );
	$pg_created['users'][] = $id;

	return $id;
}

/**
 * Creates a post or reply with a photo, as an older version stored it.
 *
 * @param int                  $owner Owner.
 * @param string               $name  Name.
 * @param array<string, mixed> $args  meta (its key; '' for a row in the photos table), list (the meta holds a list), album_id, link ('1.0' or 'media': the text has one), root (a reply on that post), text (false: none).
 * @return int Activity.
 */
function pg_photo( $owner, $name, $args = array() ) {
	global $pg_created, $wpdb;
	// The attachment only, no file.
	$image                 = (int) wp_insert_attachment(
		array(
			'post_title'     => 'bcxgone ' . $name,
			'post_author'    => $owner,
			'post_mime_type' => 'image/jpeg',
			'post_status'    => 'inherit',
		),
		'2026/12/bcxgone-' . $name . '.jpg'
	);
	$pg_created['posts'][] = $image;

	$address = (string) wp_get_attachment_url( $image );
	$text    = 'Text of ' . $name;
	$id      = empty( $args['root'] )
		? (int) bp_activity_post_update( array( 'user_id' => $owner, 'content' => $text ) )
		: (int) bp_activity_new_comment( array( 'user_id' => $owner, 'content' => $text, 'activity_id' => $args['root'], 'parent_id' => $args['root'] ) );

	$pg_created['activities'][] = $id;

	if ( ! empty( $args['link'] ) ) {
		$text .= 'media' === $args['link']
			? ' <a class="buddyboss-media-photo-link" href="' . $address . '">' . basename( $address ) . '</a>'
			: ' <a href="' . str_replace( '.jpg', '-501x376.jpg', $address ) . '">photo</a>';
	}
	if ( false === ( $args['text'] ?? true ) ) {
		$text = '';
	}
	$wpdb->update( buddypress()->activity->table_name, array( 'content' => $text ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- As the older plugins stored it.
	wp_cache_delete( $id, 'bp_activity' );

	if ( empty( $args['meta'] ) ) {
		bxp_add_photo( array( 'attachment_id' => $image, 'user_id' => $owner, 'activity_id' => $id, 'album_id' => $args['album_id'] ?? null ) );
	} else {
		bp_activity_update_meta( $id, $args['meta'], empty( $args['list'] ) ? $image : array( $image ) );
	}

	return $id;
}

/**
 * Deletes what the test created.
 */
function pg_restore() {
	global $pg_created, $pg_restored;
	if ( $pg_restored ) {
		return;
	}
	$pg_restored = true;
	wp_set_current_user( 0 );
	bxp_clean();
	foreach ( array_reverse( $pg_created['activities'] ) as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	foreach ( $pg_created['posts'] as $id ) {
		if ( get_post( $id ) ) {
			wp_delete_post( $id, true );
		}
	}
	foreach ( $pg_created['users'] as $id ) {
		wp_delete_user( $id );
	}
}

require_once ABSPATH . 'wp-admin/includes/user.php';
register_shutdown_function( 'pg_restore' );
// BuddyPress keeps its own copy of the logged-in member.
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );

$pg_line = 'Photos in this post are not shown at the moment.';
$pg_yes  = array( 'answer' => true, 'active' => true, 'slug' => 'pictures-there', 'name' => 'Other <b>Photos</b>', 'url' => admin_url( 'admin.php?page=other&tab=a' ) );

try {
	pg_assert( communitykit_photos_library_active(), 'the site has photos' );
	$owner   = pg_user( 'owner' );
	$viewers = array(
		'visitor' => 0,
		'member'  => pg_user( 'member' ),
		'author'  => $owner,
		'admin'   => pg_user( 'admin', 'administrator' ),
	);
	$private = bxp_add_album( array( 'user_id' => $owner, 'title' => 'bcxgone private', 'privacy' => 'onlyme' ) );
	$root    = (int) bp_activity_post_update( array( 'user_id' => $owner, 'content' => 'A post with a photo reply' ) );
	$plain   = (int) bp_activity_post_update( array( 'user_id' => $owner, 'content' => 'A post without photos <a href="https://example.com/a.jpg">elsewhere</a>' ) );
	array_push( $pg_created['activities'], $root, $plain );

	$posts            = array(
		'a row'                      => pg_photo( $owner, 'row' ),
		'in a private album'         => pg_photo( $owner, 'private', array( 'album_id' => $private ) ),
		'no text'                    => pg_photo( $owner, 'no-text', array( 'text' => false ) ),
		'Photos 1.0'                 => pg_photo( $owner, 'one', array( 'meta' => 'buddy_classic_pics_aid', 'link' => '1.0' ) ),
		'BuddyBoss 3'                => pg_photo( $owner, 'three', array( 'meta' => 'buddyboss_pics_aid', 'link' => '1.0' ) ),
		'an older BuddyBoss'         => pg_photo( $owner, 'older', array( 'meta' => 'bboss_pics_aid' ) ),
		'BuddyBoss Media'            => pg_photo( $owner, 'media', array( 'meta' => 'buddyboss_media_aid', 'list' => true, 'link' => 'media' ) ),
		'a link and a private album' => pg_photo( $owner, 'link-private', array( 'album_id' => $private, 'link' => 'media' ) ),
	);
	$reply            = pg_photo( $owner, 'reply', array( 'root' => $root, 'link' => 'media' ) );
	$posts['a reply'] = $root;
	$ids              = array_values( $posts );

	WP_CLI::log( '1. Nothing of Photos in any kind of request' );
	$pg_found = array();
	foreach ( array( 'nobody' => null, 'elsewhere' => $pg_yes ) as $who => $other ) {
		$file  = __DIR__ . '/fixtures/photos-elsewhere/loaded-' . $who . '.txt';
		$kinds = array();
		foreach ( array( 'cli', 'front', 'admin', 'ajax', 'rest' ) as $kind ) {
			$facts = pg_request( $kind, $other, 'front' === $kind ? $ids : array() );
			// CommunityKit Pro, when it is active, does a few things with MediaKit; the lists are of this plugin.
			$kinds[ $kind ] = array_values(
				array_filter(
					$facts['lines'],
					static function ( $line ) {
						return ! preg_match( '/communitykit_(feature_roles|posting_rules)_/', $line );
					}
				)
			);
			$about          = "{$who}, {$kind}: ";
			$yes            = null !== $other;
			pg_equals( array( $yes, $yes, $yes, false, ! $yes ), array( $facts['elsewhere'], $facts['active'], $facts['component'], $facts['module'], $facts['stylesafe'] ), $about . 'who runs Photos, whether photos are on, the component; no module; the rules of photo-safety only while nobody does' );
			pg_equals( array( in_array( $kind, array( 'admin', 'ajax' ), true ), 'ajax' === $kind ), $facts['is'], $about . 'it is that kind of request' );
			pg_equals( $yes ? array( 'communitykit_photos_run_elsewhere 1' ) : null, $facts['asked'], $about . 'asked once, on plugins_loaded' );
			// 2. The theme reads them. This plugin defines none of them (4.0.0), so only
			// Buddy Classic, when it is the theme, says false.
			$off = function_exists( 'buddy_classic_define_legacy_aliases' ) ? false : null;
			pg_equals( array( 2, $off, $off ), $facts['constants'], $about . 'the constants' );

			if ( 'front' === $kind ) {
				pg_equals( $yes ? 0 : count( $posts ), substr_count( $facts['posts'], $pg_line ), $about . 'the line, only while nobody runs Photos' );
				pg_assert( false !== strpos( $facts['posts'], 'Text of row' ), $about . 'the posts are shown' );
			}
			foreach ( $facts['pages'] as $tab => $html ) {
				pg_assert( false === strpos( $html, 'communitykit_settings[photos' ) && false === strpos( $html, 'tab=photos' ), $about . "no setting of Photos and no page of its own, {$tab}" );
			}
			if ( $facts['pages'] ) {
				pg_equals( $yes ? 0 : 1, $facts['notice'], $about . 'the notice, only while nobody runs Photos' );
				$row = explode( '</tr>', explode( 'id="communitykit-photos-elsewhere"', $facts['pages']['general'] )[1] ?? '' )[0];
				pg_assert( false !== strpos( $row, 'Photos is now a plugin of its own' ), $about . 'Features says where Photos is' );
				pg_equals( $yes, (bool) strpos( html_entity_decode( $row ), 'page=other&tab=a"' ), $about . 'with a link to its settings while it is active' );
				pg_assert( false === strpos( $row, '<b>' ), $about . 'the name of the plugin is escaped' );
			}
		}
		$all = array_values( array_unique( array_merge( ...array_values( $kinds ) ) ) );
		sort( $all );
		if ( getenv( 'BX_WRITE_LOADED' ) ) {
			file_put_contents( $file, implode( "\n", $all ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- The test's own list.
		}
		$list = file( $file, FILE_IGNORE_NEW_LINES );
		pg_assert( count( $list ) > 20, "{$who}: the list has names" );
		foreach ( $kinds as $kind => $lines ) {
			pg_equals( array(), array_values( array_diff( $lines, $list ) ), "{$who}, {$kind}: nothing is loaded that is not listed" );
		}
		pg_equals( array(), array_values( array_diff( $list, $all ) ), "{$who}: nothing is listed that is gone" );
	}

	WP_CLI::log( '3. Stored settings that no module here registered' );
	// Of CommunityKit Pro or another plugin while it is switched off, say: kept to the letter.
	$odd     = array(
		'other_module'  => '1',
		'other_number'  => 13,
		'other_zero'    => 0,
		'other_text'    => 'Our Photos',
		'other_choice'  => 'no-such-layout',
		'other_off'     => false,
		'other_on'      => true,
		'other_nothing' => null,
		'other_id'      => 987654321,
		'other_yes'     => 'yes',
		'other_list'    => array(),
	);
	$stored  = array_merge( communitykit_default_settings(), $odd, array( 'wall' => true ) );
	$pretend = function () use ( &$stored ) {
		return $stored;
	};
	add_filter( 'pre_option_communitykit_settings', $pretend );
	$attack = array_fill_keys( array_keys( $odd ), '7' );
	foreach ( array_merge( array_keys( CommunityKit_Settings::tabs() ), array( 'no-such-page', null ) ) as $tab ) {
		$about = null === $tab ? 'a save without _tab' : "a save of the page {$tab}";
		foreach ( array( array(), $attack ) as $form ) {
			$stored = array_merge( communitykit_default_settings(), $odd );
			$saved  = CommunityKit_Settings::sanitize( null === $tab ? $form : array( CommunityKit_Settings::TAB_FIELD => $tab ) + $form );
			$kept   = array();
			foreach ( array_keys( $odd ) as $key ) {
				$kept[ $key ] = array_key_exists( $key, $saved ) ? $saved[ $key ] : 'gone';
			}
			pg_equals( $odd, $kept, $about . ( $form ? ', which sends them too' : '' ) );
			$stored = $saved;
			pg_equals( $saved, CommunityKit_Settings::sanitize( $saved ), $about . ', as WordPress cleans it a second time' );
		}
	}
	$stored = communitykit_default_settings();
	foreach ( array( array( CommunityKit_Settings::TAB_FIELD => 'general' ), array() ) as $form ) {
		$saved = CommunityKit_Settings::sanitize( $form + $attack + array( 'photos' => '1', 'photos_slug' => '<b>x</b>', 'slides' => '1' ) );
		pg_equals( array(), array_diff_key( $saved, communitykit_default_settings() ), 'what is not stored and nobody registered is never stored, ' . ( $form ? 'from a page' : 'from a save without _tab' ) );
	}
	remove_filter( 'pre_option_communitykit_settings', $pretend );

	WP_CLI::log( '4. Posts with photos' );
	bp_update_user_meta( $owner, 'bp_latest_update', array( 'id' => $posts['BuddyBoss Media'], 'content' => ( new BP_Activity_Activity( $posts['BuddyBoss Media'] ) )->content ) );
	foreach ( $viewers as $viewer => $viewer_id ) {
		wp_set_current_user( $viewer_id );
		$stream  = pg_stream( array_merge( $ids, array( $plain ) ) );
		$request = new WP_REST_Request( 'GET', '/buddypress/v1/activity' );
		$request->set_query_params( array( 'include' => array_merge( $ids, array( $plain ) ), 'per_page' => 100, 'display_comments' => 'threaded' ) );
		$list = rest_do_request( $request );
		$rest = array();
		foreach ( $list->is_error() ? array() : $list->get_data() as $item ) {
			$rest[ (int) $item['id'] ] = str_replace( '\\/', '/', (string) wp_json_encode( $item ) );
		}
		pg_equals( count( $ids ) + 1, count( $rest ), "{$viewer}: REST gives every post" );
		foreach ( $posts as $name => $id ) {
			$html = $stream[ $id ] ?? '';
			pg_equals( 1, substr_count( $html, $pg_line ), "{$viewer}, {$name}: one line" );
			pg_equals( ( 'no text' !== $name ), (bool) preg_match( '/Text of/', $html ), "{$viewer}, {$name}: the text stays" );
			pg_assert( false === strpos( $html . ( $rest[ $id ] ?? '' ), 'bcxgone-' ) && false === strpos( $html, '<img' ), "{$viewer}, {$name}: no address of a picture, in the stream, the feed and REST" );
		}
		pg_assert( false === strpos( $stream[ $plain ] ?? $pg_line, $pg_line ) && false !== strpos( $stream[ $plain ], 'example.com/a.jpg' ), "{$viewer}: a post without photos is as it was" );

		$request = new WP_REST_Request( 'GET', '/buddypress/v1/members' );
		$request->set_query_params( array( 'include' => array( $owner ), 'populate_extras' => true ) );
		$data  = str_replace( '\\/', '/', (string) wp_json_encode( rest_do_request( $request )->get_data() ) );
		$block = (string) apply_filters( 'bp_get_activity_content', bp_get_user_meta( $owner, 'bp_latest_update', true )['content'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- As BuddyPress's members block shows it.
		pg_assert( false !== strpos( $data, 'Text of media' ) && false === strpos( $data . $block, 'bcxgone-' ), "{$viewer}: the member's latest update without the address" );
	}

	// "In reply to", a shared post and the edit box show the text too.
	$GLOBALS['activities_template'] = (object) array( 'activity' => (object) array( 'id' => 0, 'item_id' => $posts['BuddyBoss Media'] ) );
	$parent                         = (string) apply_filters( 'bp_get_activity_parent_content', ( new BP_Activity_Activity( $posts['BuddyBoss Media'] ) )->content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's.
	$GLOBALS['activities_template'] = null;
	pg_assert( false !== strpos( $parent, 'Text of media' ) && false === strpos( $parent, 'bcxgone-' ), 'the post a reply answers' );
	if ( function_exists( 'communitykit_sharing_original_html' ) ) {
		$card = communitykit_sharing_original_html( new BP_Activity_Activity( $posts['BuddyBoss Media'] ) );
		pg_assert( false !== strpos( $card, 'Text of media' ) && false === strpos( $card, 'bcxgone-' ), 'a shared post' );
	}
	$edit = (string) apply_filters( 'communitykit_edit_activity_html', ( new BP_Activity_Activity( $posts['Photos 1.0'] ) )->content, new BP_Activity_Activity( $posts['Photos 1.0'] ) );
	pg_assert( false !== strpos( $edit, 'Text of one' ) && false === strpos( $edit, 'bcxgone-' ), 'the edit box' );
	pg_equals( array( true, false ), array( apply_filters( 'communitykit_edit_activity_holds_content', false, new BP_Activity_Activity( $posts['no text'] ) ), apply_filters( 'communitykit_edit_activity_holds_content', false, new BP_Activity_Activity( $plain ) ) ), 'a post with photos may be saved without text' );

	// A reply is stored as it was written.
	$stored = new BP_Activity_Activity( $reply );
	pg_assert( false === strpos( (string) apply_filters( 'bp_activity_comment_content', $stored->content, 'new' ), $pg_line ) && false !== strpos( $stored->content, 'bcxgone-reply.jpg' ), 'the line is never stored, and the stored text keeps its link' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's.

	// The cost does not grow with the posts.
	$many = array();
	for ( $i = 0; $i < 12; $i++ ) {
		$many[] = pg_photo( $owner, 'many-' . $i, $i % 2 ? array( 'link' => 'media' ) : array( 'meta' => 'buddy_classic_pics_aid' ) );
	}
	$count = function ( $ids ) {
		global $wpdb;
		wp_cache_flush();
		$cache = &communitykit_photos_post_images_cache();
		$cache = array();
		bp_has_activities( array( 'include' => implode( ',', $ids ), 'per_page' => 100 ) );
		$before = $wpdb->num_queries;
		while ( bp_activities() ) {
			bp_the_activity();
			bp_get_activity_content_body();
			pg_html( 'communitykit_photos_print_not_shown' );
		}
		return $wpdb->num_queries - $before;
	};
	wp_set_current_user( $viewers['member'] );
	$two    = $count( array_slice( $many, 0, 2 ) );
	$twelve = $count( $many );
	pg_assert( $twelve <= $two, "a stream of 12 posts costs no more queries than one of 2 ({$twelve}, {$two})" );

	WP_CLI::log( '5. The notice' );
	$plugins = array( 'communitykit-for-buddypress/communitykit-for-buddypress.php' => array( 'Name' => 'CommunityKit', 'TextDomain' => 'communitykit-for-buddypress' ) );
	$media   = array( 'other-folder/media.php' => array( 'Name' => 'MediaKit', 'TextDomain' => 'mediakit-for-buddypress' ) );
	/** @var array{option: string, active: string[], rows: bool} $photos Changed between the cases. */
	$photos = array( 'option' => '1', 'active' => array(), 'rows' => true );
	$table  = communitykit_photos_library_table();
	$option = function () use ( &$photos ) {
		return $photos['option'];
	};
	$active = function () use ( &$photos ) {
		return $photos['active'];
	};
	// The photos of this site are out of the way for the case without any.
	$query = function ( $sql ) use ( &$photos, $table ) {
		return ! empty( $photos['rows'] ) ? $sql : str_replace( "SELECT 1 FROM `{$table}` LIMIT 1", "SELECT 1 FROM `{$table}` WHERE 1 = 0 LIMIT 1", $sql );
	};
	add_filter( 'pre_option_' . COMMUNITYKIT_PHOTO_LIBRARY_OPTION, $option );
	add_filter( 'pre_option_active_plugins', $active );
	add_filter( 'query', $query );
	$notice = function ( $installed ) use ( $plugins, $media ) {
		wp_cache_set( 'plugins', array( '' => $installed ? $plugins + $media : $plugins ), 'plugins' );
		return pg_html( 'communitykit_photos_moved_notice' );
	};
	$says   = 'Your photos are safe, but not shown. Install MediaKit to show them.';

	wp_set_current_user( $viewers['admin'] );
	pg_assert( false !== has_action( 'admin_notices', 'communitykit_photos_moved_notice' ), 'on every screen of wp-admin' );
	$html = $notice( false );
	pg_assert( false !== strpos( $html, $says ) && 1 === substr_count( $html, '<a ' ) && false !== strpos( $html, 'action=communitykit_photos_moved_dismissed' ), 'not installed: the sentence, and only the link that dismisses it' );
	update_user_meta( $viewers['admin'], COMMUNITYKIT_PHOTOS_MOVED_DISMISS, '1' );
	pg_equals( '', $notice( false ), 'dismissed: gone from the Dashboard' );
	set_current_screen( 'settings_page_communitykit' );
	$html = $notice( false );
	pg_assert( false !== strpos( $html, $says ) && false === strpos( $html, '<a' ), 'dismissed: it stays on the settings page, where it cannot be' );
	set_current_screen( 'dashboard' );
	delete_user_meta( $viewers['admin'], COMMUNITYKIT_PHOTOS_MOVED_DISMISS );
	$url = function () {
		return 'https://example.org/get?a=1&b="><script>';
	};
	add_filter( 'communitykit_photos_moved_url', $url );
	$html = $notice( false );
	pg_assert( false !== strpos( html_entity_decode( $html ), 'href="https://example.org/get?a=1&b=script"' ) && false === strpos( $html, '<script' ), 'an address from the filter makes a button, escaped' );
	$html = $notice( true );
	pg_assert( false !== strpos( $html, $says ) && false === strpos( $html, 'example.org' ), 'installed: the sentence, and no address to get it' );
	remove_filter( 'communitykit_photos_moved_url', $url );
	$nonce = wp_create_nonce( 'activate-plugin_other-folder/media.php' );
	pg_assert( 2 === substr_count( $html, '<a ' ) && false !== strpos( html_entity_decode( $html ), admin_url( 'plugins.php?action=activate&plugin=other-folder%2Fmedia.php&_wpnonce=' . $nonce ) ), 'installed and not active: a button that activates it, whatever its folder is called' );
	$photos['active'] = array( 'other-folder/media.php' );
	$html             = $notice( true );
	pg_assert( false !== strpos( $html, 'MediaKit is active, but' ) && false === strpos( $html, 'button' ), 'active without showing photos: no button' );
	$photos['active'] = array();

	foreach ( array( 'option', 'rows' ) as $why ) {
		$photos['option'] = 'option' === $why ? '1' : '0';
		$photos['rows']   = 'rows' === $why;
		if ( 'rows' === $why ) {
			pg_photo( $viewers['author'], 'notice' );
		}
		pg_assert( '' !== $notice( false ), "shown for one reason alone: {$why}" );
	}
	$photos = array( 'option' => '0', 'active' => array(), 'rows' => false );
	pg_equals( '', $notice( false ), 'gone: no photos' );
	$photos['option'] = '1';
	wp_set_current_user( $viewers['author'] );
	pg_equals( '', $notice( true ), 'not for a member who cannot manage plugins' );
	wp_cache_delete( 'plugins', 'plugins' );
	remove_filter( 'pre_option_' . COMMUNITYKIT_PHOTO_LIBRARY_OPTION, $option );
	remove_filter( 'pre_option_active_plugins', $active );
	remove_filter( 'query', $query );
} catch ( Throwable $e ) {
	++$pg_failures;
	WP_CLI::warning( 'exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
}

pg_restore();

if ( $pg_failures ) {
	WP_CLI::error( "Photos gone: {$pg_failures} failed, {$pg_passes} passed." );
}
WP_CLI::success( "Photos gone: {$pg_passes} assertions passed." );
