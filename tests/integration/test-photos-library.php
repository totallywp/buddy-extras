<?php
/**
 * Integration test for what WordPress itself shows of the community's photos
 * while no plugin runs Photos (includes/photo-safety/photos-library.php,
 * docs/features/photos-library.md): the REST media list with its totals, one
 * item, embedded media, the search, comments, oEmbed and attachment pages,
 * for a stranger, a member, a friend, a group member, the owner, an author,
 * an editor and an admin, against a photo in each album level (a public one
 * too: nobody can tell, so it is hidden), in a private and a hidden group, in
 * forums, of a post marked as spam, an upload not posted yet, an image left
 * behind and one of Photos 1.0 that was never copied; images also used in
 * public pages; a site that never found out whether it has photos, and one
 * without any; what the migration leaves alone.
 *
 * Run through tests/integration/run.sh (wp eval-file); it runs in a process
 * without MediaKit (without-photos.php). The forum cases need bbPress and
 * are left out without it. It deletes everything it creates.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.
// phpcs:disable WordPress.WP.GlobalVariablesOverride -- wp eval-file runs this file inside a function: these are not globals.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

$bxp_test = __FILE__;
require __DIR__ . '/without-photos.php';
require_once __DIR__ . '/leave-nothing.php';

global $wpdb, $tl_failures, $tl_passes, $tl_created, $tl_backup, $tl_restored;

$tl_failures = array();
$tl_passes   = 0;
$tl_restored = false;
$tl_created  = array(
	'users'      => array(),
	'groups'     => array(),
	'activities' => array(),
	'posts'      => array(),
	'comments'   => array(),
);

/**
 * Records an assertion.
 *
 * @param bool   $condition Assertion.
 * @param string $message   What is being checked.
 */
function tl_assert( $condition, $message ) {
	global $tl_failures, $tl_passes;
	if ( $condition ) {
		++$tl_passes;
	} else {
		$tl_failures[] = $message;
		WP_CLI::warning( 'FAIL: ' . $message );
	}
}

/**
 * Asserts equality.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  What is being checked.
 */
function tl_equals( $expected, $actual, $message ) {
	tl_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Short name.
 * @param string $role Role.
 * @return int
 */
function tl_user( $name, $role = 'subscriber' ) {
	global $tl_created;
	$login = 'bcx-lib-' . $name;
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => 'Library test ' . $name,
			'role'         => $role,
		)
	);
	bp_update_user_last_activity( $id );
	$tl_created['users'][] = $id;

	return (int) $id;
}

/**
 * Creates an image (the attachment only, no file).
 *
 * @param int    $author Author.
 * @param string $name   File name without extension.
 * @return int
 */
function tl_image( $author, $name ) {
	global $tl_created;
	$id                    = (int) wp_insert_attachment(
		array(
			'post_title'     => 'bcxlib ' . $name,
			'post_name'      => 'bcxlib-' . $name,
			'post_author'    => $author,
			'post_mime_type' => 'image/jpeg',
			'post_status'    => 'inherit',
			'comment_status' => 'open',
		),
		'2026/12/bcxlib-' . $name . '.jpg'
	);
	$tl_created['posts'][] = $id;

	return $id;
}

/**
 * Creates a post of the owner's with one photo.
 *
 * @param int                  $owner Owner.
 * @param string               $name  Image name.
 * @param array<string, mixed> $args  Photo columns: album_id, group_id, post_id.
 * @return array{0: int, 1: int, 2: int} Attachment, activity, photo row.
 */
function tl_photo( $owner, $name, $args = array() ) {
	global $tl_created;
	$image    = tl_image( $owner, $name );
	$activity = 0;
	if ( empty( $args['post_id'] ) ) {
		$post     = array(
			'user_id' => $owner,
			'content' => 'bcxlib ' . $name,
		);
		$activity = empty( $args['group_id'] ) ? (int) bp_activity_post_update( $post ) : (int) groups_post_update( $post + array( 'group_id' => $args['group_id'] ) );

		$tl_created['activities'][] = $activity;
	}
	$row = bxp_add_photo(
		$args + array(
			'attachment_id' => $image,
			'user_id'       => $owner,
			'activity_id'   => $activity,
		)
	);
	// As the plugin that runs Photos marks it.
	update_post_meta( $image, COMMUNITYKIT_PHOTO_LIBRARY_META, '1' );

	return array( $image, $activity, $row );
}

/**
 * Creates a page or post.
 *
 * @param array<string, mixed> $args wp_insert_post() arguments.
 * @return int
 */
function tl_post( $args ) {
	global $tl_created;
	$id                    = (int) wp_insert_post(
		$args + array(
			'post_title'  => 'bcxlib page',
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_author' => 1,
		)
	);
	$tl_created['posts'][] = $id;

	return $id;
}

/**
 * Acts as a member (or 0).
 *
 * @param int $user_id Member.
 */
function tl_as( $user_id ) {
	wp_set_current_user( $user_id );
}

/**
 * The media list of the current user, all pages.
 *
 * @param array<string, mixed> $params Request parameters.
 * @param string               $route  Route.
 * @return array{0: int[], 1: int, 2: int} Ids (sorted), total, pages.
 */
function tl_list( $params, $route = '/wp/v2/media' ) {
	$request = new WP_REST_Request( 'GET', $route );
	$request->set_query_params( $params + array( 'per_page' => 100 ) );
	$response = rest_do_request( $request );
	if ( $response->is_error() ) {
		return array( array( -1 ), -1, -1 );
	}
	$headers = $response->get_headers();
	$ids     = array_map( 'intval', wp_list_pluck( $response->get_data(), 'id' ) );
	sort( $ids );

	return array( $ids, (int) $headers['X-WP-Total'], (int) $headers['X-WP-TotalPages'] );
}

/**
 * The answer for one item of the REST API.
 *
 * @param string $route  Route.
 * @param string $method Method.
 * @return array{0: int, 1: string} Status and error code.
 */
function tl_item( $route, $method = 'GET' ) {
	$response = rest_do_request( new WP_REST_Request( $method, $route ) );
	$data     = $response->get_data();

	return array( (int) $response->get_status(), is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : '' );
}

/**
 * Whether a front-end request finds a post.
 *
 * @param array<string, mixed> $vars Query variables.
 * @return bool
 */
function tl_page( $vars ) {
	$GLOBALS['wp_the_query'] = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The main query of a page, as WordPress makes it.
	$GLOBALS['wp_query']     = $GLOBALS['wp_the_query']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As above.

	return (bool) $GLOBALS['wp_the_query']->query( $vars );
}

if ( ! function_exists( 'bp_activity_post_update' ) || ! bp_is_active( 'groups' ) || ! bp_is_active( 'friends' ) ) {
	WP_CLI::error( 'CommunityKit must be active, with BuddyPress and its activity, groups and friends components.' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';

// BuddyPress reads the requested address when a main query runs (tl_page()).
$_SERVER['HTTP_HOST']   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
$_SERVER['REQUEST_URI'] = '/';

$tl_backup = array();
foreach ( array( 'communitykit_settings', 'site_icon', 'mediakit_bp_photos_library', 'mediakit_bp_photos_library_step', 'communitykit_db_version', 'communitykit_migration_log', '_bbp_private_forums', '_bbp_hidden_forums' ) as $tl_name ) {
	$tl_backup[ $tl_name ] = get_option( $tl_name, null );
}

/**
 * Deletes what the test created and puts the options back.
 */
function tl_restore() {
	global $tl_created, $tl_backup, $tl_restored;
	if ( $tl_restored ) {
		return;
	}
	$tl_restored = true;
	wp_set_current_user( 0 );
	foreach ( $tl_created['comments'] as $id ) {
		wp_delete_comment( $id, true );
	}
	foreach ( $tl_created['activities'] as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	foreach ( $tl_created['groups'] as $id ) {
		groups_delete_group( $id );
	}
	bxp_clean();
	foreach ( $tl_created['users'] as $id ) {
		wp_delete_user( $id );
	}
	foreach ( array_reverse( $tl_created['posts'] ) as $id ) {
		if ( get_post( $id ) ) {
			wp_delete_post( $id, true );
		}
	}
	// bbPress counts for a member who is gone when their topic is deleted.
	bx_put_site_back( $tl_created['users'] );
	foreach ( $tl_backup as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value );
		}
	}
	wp_cache_flush();
}
bx_note_site();
register_shutdown_function( 'tl_restore' );

try {
	update_option( 'mediakit_bp_photos_library', '1' );

	$viewers = array(
		'stranger' => 0,
		'member'   => tl_user( 'member' ),
		'friend'   => tl_user( 'friend' ),
		'group'    => tl_user( 'group' ),
		'owner'    => tl_user( 'owner' ),
		'author'   => tl_user( 'author', 'author' ),
		'editor'   => tl_user( 'editor', 'editor' ),
		'admin'    => tl_user( 'admin', 'administrator' ),
	);
	$owner   = $viewers['owner'];

	friends_add_friend( $owner, $viewers['friend'], true );

	$groups = array();
	foreach ( array( 'private', 'hidden' ) as $status ) {
		$groups[ $status ]      = (int) groups_create_group(
			array(
				'creator_id' => $owner,
				'name'       => 'bcxlib ' . $status,
				'status'     => $status,
			)
		);
		$tl_created['groups'][] = $groups[ $status ];
		groups_join_group( $groups[ $status ], $viewers['group'] );
	}

	$album = function ( $privacy, $group_id = null ) use ( $owner ) {
		return bxp_add_album(
			array(
				'user_id'  => $owner,
				'title'    => 'bcxlib ' . $privacy,
				'privacy'  => $privacy,
				'group_id' => $group_id,
			)
		);
	};

	// Who sees each image besides its owner, the editor and the admin: of a
	// community photo nobody.
	$everyone = array( 'stranger', 'member', 'friend', 'group', 'author' );
	$images   = array();
	$expected = array();
	$rows     = array();
	$add      = function ( $name, $image, $who ) use ( &$images, &$expected ) {
		$images[ $name ]   = (int) $image;
		$expected[ $name ] = array_merge( $who, array( 'owner', 'editor', 'admin' ) );
	};

	$photo          = tl_photo( $owner, 'public' );
	$rows['public'] = $photo;
	$add( 'public', $photo[0], array() );
	foreach ( array( 'public', 'loggedin', 'friends', 'onlyme' ) as $privacy ) {
		$rows[ $privacy . ' album' ] = tl_photo( $owner, 'album-' . $privacy, array( 'album_id' => $album( $privacy ) ) );
		$add( $privacy . ' album', $rows[ $privacy . ' album' ][0], array() );
	}
	$photo = tl_photo( $owner, 'private-group', array( 'group_id' => $groups['private'] ) );
	$add( 'private group', $photo[0], array() );
	$rows['hidden group'] = tl_photo( $owner, 'hidden-group', array( 'group_id' => $groups['hidden'] ) );
	$add( 'hidden group', $rows['hidden group'][0], array() );
	$photo = tl_photo(
		$owner,
		'group-album',
		array(
			'group_id' => $groups['private'],
			'album_id' => $album( 'grouponly', $groups['private'] ),
		)
	);
	$add( 'group album', $photo[0], array() );

	// The same image in a private album and in a public post.
	$photo = tl_photo( $owner, 'twice', array( 'album_id' => $album( 'onlyme' ) ) );
	$also  = (int) bp_activity_post_update(
		array(
			'user_id' => $owner,
			'content' => 'bcxlib twice',
		)
	);

	$tl_created['activities'][] = $also;
	bxp_add_photo(
		array(
			'attachment_id' => $photo[0],
			'user_id'       => $owner,
			'activity_id'   => $also,
		)
	);
	$add( 'also in a public post', $photo[0], array() );

	// A post marked as spam.
	$photo = tl_photo( $owner, 'spam' );
	$add( 'spam post', $photo[0], array() );
	$wpdb->update( buddypress()->activity->table_name, array( 'is_spam' => 1 ), array( 'id' => $photo[1] ) );

	$image = tl_image( $owner, 'unposted' );
	update_post_meta( $image, '_mediakit_bp_pending_upload', time() );
	$add( 'unposted upload', $image, array() );

	$photo = tl_photo( $owner, 'left-behind' );
	$add( 'left behind', $photo[0], array() );
	bp_activity_delete( array( 'id' => $photo[1] ) );
	bxp_clean( $photo[2] );

	// No mark: a row is enough.
	$photo = tl_photo( $owner, 'no-mark' );
	delete_post_meta( $photo[0], COMMUNITYKIT_PHOTO_LIBRARY_META );
	$add( 'a row without the mark', $photo[0], array() );

	// Photos of Photos 1.0 and BuddyBoss 3.x that nothing copied yet.
	update_option( 'mediakit_bp_photos_library_step', '5' );
	foreach ( array( 'buddy_classic_pics_aid', 'buddyboss_pics_aid', 'bboss_pics_aid' ) as $key ) {
		$image = tl_image( $owner, 'old-' . str_replace( '_', '-', $key ) );
		$post  = (int) bp_activity_post_update(
			array(
				'user_id' => $owner,
				'content' => 'bcxlib ' . $key,
			)
		);

		$tl_created['activities'][] = $post;
		bp_activity_update_meta( $post, $key, $image );
		$add( 'not copied yet, ' . $key, $image, array() );
	}

	if ( function_exists( 'bbp_insert_topic' ) ) {
		foreach ( array( 'publish', 'private', 'hidden' ) as $status ) {
			$forum                 = (int) bbp_insert_forum(
				array(
					'post_title'  => 'bcxlib ' . $status,
					'post_author' => 1,
					'post_status' => $status,
				)
			);
			$topic                 = (int) bbp_insert_topic(
				array(
					'post_parent' => $forum,
					'post_title'  => 'bcxlib topic',
					'post_author' => $owner,
				),
				array( 'forum_id' => $forum )
			);
			$tl_created['posts'][] = $forum;
			$tl_created['posts'][] = $topic;
			$photo                 = tl_photo( $owner, 'forum-' . $status, array( 'post_id' => $topic ) );
			$add( $status . ' forum', $photo[0], array() );
			if ( 'hidden' === $status ) {
				// Named in a topic of that forum: not public, though WordPress says "publish".
				wp_update_post(
					array(
						'ID'           => $topic,
						'post_content' => '<img class="wp-image-' . $photo[0] . '" src="' . esc_url( (string) wp_get_attachment_url( $photo[0] ) ) . '">',
					)
				);
			}
		}
	} else {
		WP_CLI::log( 'skipped: the forum cases (bbPress is not active)' );
	}

	// Used publicly outside Photos.
	$url          = wp_upload_dir()['baseurl'] . '/2026/12/bcxlib-';
	$used         = tl_photo( $owner, 'used-in-page', array( 'album_id' => $album( 'onlyme' ) ) );
	$rows['used'] = $used;
	$used_page    = tl_post( array( 'post_content' => '<!-- wp:image --><figure><img src="' . $url . 'used-in-page-300x200.jpg" class="wp-image-' . $used[0] . '"/></figure><!-- /wp:image -->' ) );
	$featured     = tl_photo( $owner, 'featured', array( 'album_id' => $album( 'onlyme' ) ) );
	$draft        = tl_photo( $owner, 'in-a-draft', array( 'album_id' => $album( 'onlyme' ) ) );
	$named        = tl_photo( $owner, 'only-named', array( 'album_id' => $album( 'onlyme' ) ) );
	$password     = tl_photo( $owner, 'with-password', array( 'album_id' => $album( 'onlyme' ) ) );
	$attached     = tl_photo( $owner, 'attached', array( 'album_id' => $album( 'onlyme' ) ) );
	$icon         = tl_photo( $owner, 'icon', array( 'album_id' => $album( 'onlyme' ) ) );
	update_post_meta( $used_page, '_thumbnail_id', $featured[0] );
	tl_post(
		array(
			'post_status'  => 'draft',
			'post_content' => '<img src="' . $url . 'in-a-draft.jpg">',
		)
	);
	tl_post( array( 'post_content' => '<img src="https://example.com/other.jpg" class="wp-image-' . $named[0] . '">' ) );
	tl_post(
		array(
			'post_password' => 'secret',
			'post_content'  => '<img src="' . $url . 'with-password.jpg">',
		)
	);
	wp_update_post(
		array(
			'ID'          => $attached[0],
			'post_parent' => $used_page,
		)
	);
	update_option( 'site_icon', $icon[0] );

	$public = $everyone;
	$add( 'in a public page', $used[0], $public );
	$add( 'featured image of a public page', $featured[0], $public );
	$add( 'attached to a public page', $attached[0], $public );
	$add( 'site icon', $icon[0], $public );
	$add( 'in a draft', $draft[0], array() );
	$add( 'only its number in a page', $named[0], array() );
	$add( 'in a page with a password', $password[0], array() );

	// Never a community photo: WordPress's own behaviour, whoever uploaded it.
	$add( 'an ordinary image', tl_image( 1, 'ordinary' ), $public );
	$add( 'a member\'s ordinary image', tl_image( $viewers['member'], 'ordinary-member' ), $public );
	$add( 'the owner\'s ordinary image', tl_image( $owner, 'shown' ), $public );

	/*
	 * Every image for every viewer: the list and its total, one item, the
	 * attachment page, and the same answer from the check for one image.
	 */
	$all = array_values( $images );
	foreach ( $viewers as $viewer => $viewer_id ) {
		tl_as( $viewer_id );
		$want = array();
		foreach ( $images as $name => $id ) {
			if ( in_array( $viewer, $expected[ $name ], true ) ) {
				$want[] = $id;
			}
		}
		sort( $want );

		list( $ids, $total, $pages ) = tl_list( array( 'include' => $all ) );
		$names                       = function ( $ids ) use ( $images ) {
			return array_values( array_intersect( array_flip( $images ), array_keys( array_intersect( $images, $ids ) ) ) );
		};
		tl_equals( array(), $names( array_diff( $ids, $want ) ), "{$viewer}: the list holds nothing it should not" );
		tl_equals( array(), $names( array_diff( $want, $ids ) ), "{$viewer}: the list misses nothing" );
		tl_equals( count( $want ), $total, "{$viewer}: the total counts what the viewer may see" );

		list( $first, $total, $pages ) = tl_list(
			array(
				'include'  => $all,
				'per_page' => 3,
			)
		);
		tl_equals( array( min( 3, count( $want ) ), count( $want ), (int) ceil( count( $want ) / 3 ) ), array( count( $first ), $total, $pages ), "{$viewer}: a full first page, the total and the number of pages" );

		foreach ( $images as $name => $id ) {
			$sees = in_array( $viewer, $expected[ $name ], true );
			tl_equals( $sees ? array( 200, '' ) : array( 404, 'rest_post_invalid_id' ), tl_item( '/wp/v2/media/' . $id ), "{$viewer}: one item, {$name}" );
			tl_equals( $sees, tl_page( array( 'attachment_id' => $id ) ), "{$viewer}: the attachment page, {$name}" );
			tl_equals( $sees, communitykit_photos_library_can_see( $id, $viewer_id ), "{$viewer}: the check, {$name}" );
		}
	}

	/*
	 * A stranger's other ways to ask.
	 */
	tl_as( 0 );
	$hidden = $images['friends album'];
	$shown  = $images['the owner\'s ordinary image'];
	foreach ( array(
		'author' => array( 'author' => $owner ),
		'search' => array( 'search' => 'bcxlib' ),
		'file'   => array( 'search' => 'bcxlib-album-friends.jpg' ),
		'parent' => array( 'parent' => 0, 'author' => $owner ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One line per request.
		'slug'   => array( 'slug' => array( 'bcxlib-album-friends', 'bcxlib-shown' ) ),
	) as $how => $params ) {
		list( $ids, $total ) = tl_list( $params );
		tl_assert( ! in_array( $hidden, $ids, true ), "list by {$how}: the hidden photo is not in it" );
		tl_equals( count( $ids ), $total, "list by {$how}: the total is that of the answer" );
		if ( 'file' !== $how ) {
			tl_assert( in_array( $shown, $ids, true ), "list by {$how}: the ordinary image is in it" );
		}
	}
	tl_equals( array( 404, 'rest_post_invalid_id' ), tl_item( '/wp/v2/media/' . $hidden, 'DELETE' ), 'deleting a hidden photo: as if it were not there' );
	tl_equals( array( 401, 'rest_cannot_delete' ), tl_item( '/wp/v2/media/' . $shown, 'DELETE' ), 'deleting a public photo: not allowed, as before' );
	tl_equals( array( 404, 'rest_post_invalid_id' ), tl_item( '/wp/v2/media/999999999' ), 'an id that does not exist gives the same answer' );

	$embed = function ( $page_id ) {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/pages/' . $page_id ) );

		return (string) wp_json_encode( rest_get_server()->response_to_data( $response, true ) );
	};
	tl_assert( false !== strpos( $embed( $used_page ), 'bcxlib-featured.jpg' ), 'embedded media: the featured image of a public page' );
	wp_update_post(
		array(
			'ID'          => $used_page,
			'post_status' => 'private',
		)
	);
	tl_equals( array( 404, 404 ), array( tl_item( '/wp/v2/media/' . $used[0] )[0], tl_item( '/wp/v2/media/' . $featured[0] )[0] ), 'the page made private: its images are hidden again' );
	wp_update_post(
		array(
			'ID'           => $used_page,
			'post_status'  => 'publish',
			'post_content' => 'No image.',
		)
	);
	tl_equals( array( 404, 'rest_post_invalid_id' ), tl_item( '/wp/v2/media/' . $used[0] ), 'the image taken out of the page: hidden again' );
	tl_equals( array(), get_post_meta( $used_page, COMMUNITYKIT_PHOTO_USED_META, false ), 'the image taken out of the page: no record left' );

	list( $ids ) = tl_list( array( 'search' => 'bcxlib' ), '/wp/v2/search' );
	tl_equals( array(), array_values( array_intersect( $ids, $all ) ), '/wp/v2/search lists no attachments' );

	foreach ( array( array( 'p' => $hidden ), array( 'name' => 'bcxlib-album-friends' ), array( 'attachment' => 'bcxlib-album-friends' ), array( 'pagename' => 'bcxlib-album-friends' ), array( 'attachment_id' => $hidden, 'feed' => 'rss2' ), array( 'attachment_id' => $hidden, 'embed' => 1 ) ) as $vars ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing -- One line.
		tl_assert( ! tl_page( $vars ), 'no page: ' . wp_json_encode( $vars ) );
		tl_assert( false === communitykit_photos_library_no_redirect( 'https://example.com/' ) || 'name' === key( $vars ), 'no redirect: ' . wp_json_encode( $vars ) );
	}
	foreach ( array( array( 'post_type' => 'attachment' ), array( 's' => 'bcxlib', 'post_type' => 'any' ), array( 'author' => $owner ), array( 's' => 'bcxlib', 'feed' => 'rss2', 'post_type' => 'attachment' ) ) as $vars ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing -- One line.
		tl_page( $vars );
		tl_equals( array(), array_values( array_intersect( wp_list_pluck( $GLOBALS['wp_the_query']->posts, 'ID' ), $all ) ), 'no images in an archive, a search or a feed: ' . wp_json_encode( $vars ) );
	}

	$oembed = function ( $id ) {
		$request = new WP_REST_Request( 'GET', '/oembed/1.0/embed' );
		$request->set_query_params( array( 'url' => home_url( '/?attachment_id=' . $id ) ) );
		return (int) rest_do_request( $request )->get_status();
	};
	tl_equals( array( 200, 404 ), array( $oembed( $shown ), $oembed( $hidden ) ), 'oEmbed: the public photo only' );
	tl_as( $owner );
	tl_equals( 404, $oembed( $hidden ), 'oEmbed: also for the owner, since others keep the answer' );
	tl_as( 0 );

	// Comments on an image's page.
	foreach ( array( $hidden, $shown ) as $id ) {
		$comment = (int) wp_insert_comment(
			array(
				'comment_post_ID'  => $id,
				'comment_content'  => 'bcxlib comment',
				'comment_author'   => 'bcxlib',
				'comment_approved' => 1,
			)
		);

		$tl_created['comments'][] = $comment;
	}
	list( $on_hidden, $on_shown ) = $tl_created['comments'];
	list( $ids, $total )          = tl_list( array( 'include' => array( $on_hidden, $on_shown ) ), '/wp/v2/comments' );
	tl_equals( array( array( $on_shown ), 1 ), array( $ids, $total ), 'comments: a stranger finds the one on the public photo' );
	tl_equals( array( 404, 'rest_comment_invalid_id' ), tl_item( '/wp/v2/comments/' . $on_hidden ), 'one comment on a hidden photo' );
	tl_equals( array( 200, '' ), tl_item( '/wp/v2/comments/' . $on_shown ), 'one comment on a public photo' );
	tl_equals( array( false, true ), array( comments_open( $hidden ), comments_open( $shown ) ), 'comments are closed on a hidden photo only' );
	tl_page( array( 'feed' => 'comments-rss2', 'withcomments' => 1 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One line.
	$feed = array_map( 'intval', wp_list_pluck( $GLOBALS['wp_the_query']->comments, 'comment_ID' ) );
	tl_assert( in_array( $on_shown, $feed, true ) && ! in_array( $on_hidden, $feed, true ), 'the feed of all comments: the one on the public photo only' );
	tl_as( $viewers['friend'] );
	tl_equals( 1, count( tl_list( array( 'include' => array( $on_hidden, $on_shown ) ), '/wp/v2/comments' )[0] ), 'comments: a friend finds one too' );
	tl_as( $owner );
	tl_equals( 2, count( tl_list( array( 'include' => array( $on_hidden, $on_shown ) ), '/wp/v2/comments' )[0] ), 'comments: the owner finds both' );

	// Sitemaps have no attachments; XML-RPC's media methods need upload_files.
	tl_assert( ! isset( ( new WP_Sitemaps_Posts() )->get_object_subtypes()['attachment'] ), 'XML sitemaps: no attachments' );

	/*
	 * Deleting never opens a photo up: the album, the group, the member.
	 */
	tl_as( 0 );
	groups_delete_group( $groups['hidden'] );
	tl_equals( array( 404, 'rest_post_invalid_id' ), tl_item( '/wp/v2/media/' . $images['hidden group'] ), 'the group deleted: its photo stays hidden' );
	wp_delete_user( $owner, $viewers['author'] );
	foreach ( array( 'friends album', 'public', 'unposted upload' ) as $name ) {
		tl_equals( array( 404, 'rest_post_invalid_id' ), tl_item( '/wp/v2/media/' . $images[ $name ] ), "the member deleted, the files kept: {$name}" );
	}
	tl_as( $viewers['author'] );
	tl_equals( array( 200, '' ), tl_item( '/wp/v2/media/' . $images['friends album'] ), 'the user the files went to sees them' );
	tl_as( 0 );

	/*
	 * One query, and none on a site without photos.
	 */
	$count = function () {
		global $wpdb;
		wp_cache_flush();
		get_option( 'communitykit_settings' );
		$before = $wpdb->num_queries;
		tl_list( array( 'per_page' => 50 ) );
		return $wpdb->num_queries - $before;
	};
	update_option( 'mediakit_bp_photos_library', '0' );
	tl_equals( '', communitykit_photos_library_sql( 'x.ID', 0 ), 'a site without photos: nothing is added to a query' );
	$without = $count();
	update_option( 'mediakit_bp_photos_library', '1' );
	$with_50 = $count();
	tl_assert( $with_50 - $without <= 12, "the list costs a fixed number of extra queries, not one per image ({$without} without, {$with_50} with)" );

	/*
	 * A site that never found out whether it has photos: it looks, and the
	 * answer is kept. Every kind of photo is enough.
	 */
	delete_option( 'mediakit_bp_photos_library' );
	tl_equals( array( true, '1' ), array( communitykit_photos_library_active(), (string) get_option( 'mediakit_bp_photos_library' ) ), 'the site has photos: found out at the first question, and kept' );
	delete_option( 'mediakit_bp_photos_library' );
	$no_photos = function ( $query ) {
		return 0 === strpos( $query, 'SELECT 1 FROM' ) && strpos( $query, 'bcx_lm' ) ? "SELECT 1 FROM {$GLOBALS['wpdb']->posts} WHERE 1 = 0" : $query;
	};
	add_filter( 'query', $no_photos );
	tl_equals( array( false, '0' ), array( communitykit_photos_library_active(), (string) get_option( 'mediakit_bp_photos_library' ) ), 'the site has none: kept too' );
	remove_filter( 'query', $no_photos );
	update_option( 'mediakit_bp_photos_library', '1' );

	/*
	 * The migration of 2.0.0 writes nothing about photos: what it would leave
	 * half done is the other plugin's to see.
	 */
	$old    = tl_photo( $viewers['member'], 'from-before' );
	$state  = function () {
		global $wpdb;
		wp_cache_flush();
		return array(
			get_option( 'mediakit_bp_photos_library', null ),
			get_option( 'mediakit_bp_photos_library_step', null ),
			get_option( 'mediakit_bp_photos_1_cursor', null ),
			(int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->prefix . 'mediakit_bp_photos' ) ),
			(int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_key IN ( %s, %s )', $wpdb->postmeta, COMMUNITYKIT_PHOTO_LIBRARY_META, COMMUNITYKIT_PHOTO_USED_META ) ),
			(int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_key LIKE %s', bp_core_get_table_prefix() . 'bp_activity_meta', '%pics%' ) ),
		);
	};
	$before = $state();
	( new CommunityKit_Migration() )->run();
	tl_equals( $before, $state(), 'a run of the migration changes nothing of the photos, nor how far their copy is' );

	// A post says which photos it shows when it is saved, in any size.
	$uses = array();
	foreach ( array( '-300x200.jpg', '-scaled.jpg', '.jpg?w=10', '-hand.jpg' ) as $suffix ) {
		$uses[] = get_post_meta( tl_post( array( 'post_content' => '<img src="' . $url . 'from-before' . $suffix . '"><img src="' . $url . 'ordinary.jpg">' ) ), COMMUNITYKIT_PHOTO_USED_META, false );
	}
	$one = array( (string) $old[0] );
	tl_equals( array( $one, $one, $one, array() ), $uses, 'each post gets the photo it shows, in any size, and no other' );
	tl_equals( '', (string) get_post_meta( $images['an ordinary image'], COMMUNITYKIT_PHOTO_LIBRARY_META, true ), 'an ordinary image is not marked' );
} catch ( Throwable $e ) {
	$tl_failures[] = 'exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine();
	WP_CLI::warning( end( $tl_failures ) );
}

tl_restore();

if ( $tl_failures ) {
	WP_CLI::error( count( $tl_failures ) . ' failed, ' . $tl_passes . ' passed.' );
}
WP_CLI::success( $tl_passes . ' assertions passed.' );
