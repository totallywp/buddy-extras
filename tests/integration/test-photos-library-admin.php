<?php
/**
 * Integration test for the community's photos in wp-admin's Media Library
 * while no plugin runs Photos (includes/photo-safety/photos-library-admin.php,
 * docs/features/photos-library.md): an author, an author who is a friend, an
 * author in the hidden group, the owner (an author too), an editor and an
 * administrator, against a photo in an "Only me", a friends and a public
 * album, in a hidden group, of a deleted album (the photo in its post, and
 * only the file left), the author's own private photo and an image that was
 * never a photo. Of a community photo only its owner, editors and
 * administrators find anything. The lists, their counts, types and months,
 * one image asked by its number, featured images, galleries, enlarging images,
 * comments, XML-RPC and an export; a site without photos.
 *
 * Run through tests/integration/run.sh (wp eval-file); it runs in a process
 * without Buddy Media (without-photos.php). It deletes everything it creates.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.
// phpcs:disable WordPress.DB, WordPress.Security, WordPress.WP.GlobalVariablesOverride -- Test code that plays requests.
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Requests and queries read better on one line.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

$bxp_test = __FILE__;
require __DIR__ . '/without-photos.php';

if ( ! function_exists( 'buddy_extras_photos_library_limited' ) || ! bp_is_active( 'groups' ) || ! bp_is_active( 'friends' ) ) {
	WP_CLI::error( 'This test needs BuddyPress and its activity, groups and friends components.' );
}
foreach ( array( 'post', 'media', 'image', 'file', 'user', 'ajax-actions', 'class-wp-screen', 'screen', 'template', 'list-table' ) as $mla_file ) {
	require_once ABSPATH . 'wp-admin/includes/' . $mla_file . '.php';
}

// BuddyPress reads it, and WP-CLI does not set it.
$_SERVER['HTTP_HOST'] = (string) wp_parse_url( home_url(), PHP_URL_HOST );

$GLOBALS['mla'] = array(
	'failures'   => 0,
	'passes'     => 0,
	'restored'   => false,
	'options'    => array(),
	'users'      => array(),
	'groups'     => array(),
	'activities' => array(),
	'comments'   => array(),
	'images'     => array(),
	'posts'      => array(),
	'files'      => array(),
);

/**
 * Records that two values are the same.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What is being checked.
 */
function mla_equals( $expected, $actual, $message ) {
	if ( $expected === $actual ) {
		++$GLOBALS['mla']['passes'];
		return;
	}
	++$GLOBALS['mla']['failures'];
	WP_CLI::warning( 'FAIL: ' . $message . ': expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) );
}

/**
 * Runs what photos-library-admin.php added to an action, and nothing else of
 * it: the rest of admin_init and init is not for a test.
 *
 * @param string $action Action.
 */
function mla_fire( $action ) {
	foreach ( isset( $GLOBALS['wp_filter'][ $action ] ) ? $GLOBALS['wp_filter'][ $action ]->callbacks : array() as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			if ( is_string( $callback['function'] ) && 0 === strpos( $callback['function'], 'buddy_extras_photos_library_' ) ) {
				call_user_func( $callback['function'] );
			}
		}
	}
}

/**
 * Plays an admin-ajax.php request. wp_die() throws, see mla_play().
 *
 * @param string               $action  Action.
 * @param array<string, mixed> $request Request.
 * @return array<string, mixed>|string The decoded answer, or its text.
 */
function mla_ajax( $action, $request ) {
	$_REQUEST           = array( 'action' => $action ) + $request;
	$_POST              = $_REQUEST;
	$_GET               = array();
	$GLOBALS['pagenow'] = 'admin-ajax.php';
	ob_start();
	try {
		mla_fire( 'admin_init' );
		call_user_func( 'wp_ajax_' . str_replace( '-', '_', $action ) );
	} catch ( RuntimeException $stop ) {
		echo $stop->getMessage();
	}
	$text = (string) ob_get_clean();
	remove_filter( 'wp_prepare_attachment_for_js', '__return_false', 999 );
	$_REQUEST = array();
	$_POST    = array();
	$json     = json_decode( $text, true );

	return is_array( $json ) ? $json : $text;
}

/**
 * Makes this process one of wp-admin's, in which wp_die() throws.
 */
function mla_play() {
	set_current_screen( 'upload' );
	if ( ! defined( 'DOING_AJAX' ) ) {
		define( 'DOING_AJAX', true );
	}
	$stop = function () {
		return function ( $message ) {
			throw new RuntimeException( is_scalar( $message ) ? (string) $message : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Read by this test.
		};
	};
	foreach ( array( 'wp_die_ajax_handler', 'wp_die_json_handler', 'wp_die_handler' ) as $hook ) {
		add_filter( $hook, $stop, 99 );
	}
}

/**
 * The Media Library's list view: its main query.
 *
 * @param array<string, mixed> $vars What the address asks.
 * @return WP_Query
 */
function mla_library( $vars = array() ) {
	$page                    = $GLOBALS['pagenow'] ?? null;
	$before                  = $GLOBALS['wp_the_query'];
	$query                   = new WP_Query();
	$GLOBALS['pagenow']      = 'upload.php';
	$GLOBALS['wp_the_query'] = $query;
	$query->query( array( 'posts_per_page' => 200 ) + wp_edit_attachments_query_vars( $vars ) );
	$GLOBALS['wp_the_query'] = $before;
	$GLOBALS['pagenow']      = $page;

	return $query;
}

/**
 * The years in a list of months, those of this test only.
 *
 * @param stdClass[] $months Months.
 * @return int[]
 */
function mla_years( $months ) {
	$years = array_intersect( array_map( 'intval', wp_list_pluck( $months, 'year' ) ), range( 1981, 1988 ) );
	sort( $years );

	return array_values( array_unique( $years ) );
}

/**
 * Every month there is, as WordPress asks when no filter answers.
 *
 * @return stdClass[]
 */
function mla_all_months() {
	global $wpdb;

	return $wpdb->get_results( "SELECT DISTINCT YEAR( post_date ) AS year FROM {$wpdb->posts} WHERE post_type = 'attachment'" );
}

/**
 * Those of these images that are in a list.
 *
 * @param array<mixed>       $ids    Ids listed.
 * @param array<string, int> $images Images by name.
 * @return string[] Names.
 */
function mla_names( $ids, $images ) {
	return array_keys( array_intersect( $images, array_map( 'intval', $ids ) ) );
}

/**
 * Creates a member.
 *
 * @param string $name Short name.
 * @param string $role Role.
 * @return int
 */
function mla_user( $name, $role ) {
	$login = 'bcx-mla-' . $name;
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
	$GLOBALS['mla']['users'][] = $id;

	return $id;
}

/**
 * Creates an image with a small file of its own, so its address is its own.
 *
 * @param string $name   Name.
 * @param int    $author Author.
 * @param int    $year   Year it is from: one per image.
 * @return int
 */
function mla_image( $name, $author, $year ) {
	$folder = wp_upload_dir( '2026/12' );
	$file   = $folder['path'] . '/bcxmla-' . $name . '.jpg';
	copy( dirname( __DIR__ ) . '/e2e/fixtures/photo.jpg', $file );
	$GLOBALS['mla']['files'][] = $file;

	$id = (int) wp_insert_attachment(
		array(
			'post_title'     => 'bcxmla ' . $name,
			'post_name'      => 'bcxmla-' . $name,
			'post_author'    => $author,
			'post_date'      => $year . '-03-04 10:00:00',
			'post_date_gmt'  => $year . '-03-04 10:00:00',
			// A type of its own: the types tell nothing either.
			'post_mime_type' => 'onlyme' === $name ? 'image/x-bcxmla' : 'image/jpeg',
			'post_status'    => 'inherit',
			'comment_status' => 'open',
		),
		'2026/12/bcxmla-' . $name . '.jpg'
	);

	$GLOBALS['mla']['images'][] = $id;
	wp_update_attachment_metadata(
		$id,
		array(
			'width'  => 400,
			'height' => 300,
			'file'   => '2026/12/bcxmla-' . $name . '.jpg',
			'sizes'  => array(),
		)
	);

	return $id;
}

/**
 * Creates a post of WordPress's.
 *
 * @param array<string, mixed> $args wp_insert_post() arguments.
 * @return int
 */
function mla_post( $args ) {
	$id                       = (int) wp_insert_post( $args + array( 'post_title' => 'bcxmla post' ) );
	$GLOBALS['mla']['posts'][] = $id;

	return $id;
}

/**
 * What a visitor gets of a post's content, with what its scripts are told.
 *
 * @param int    $post_id Post.
 * @param string $content Content.
 * @return string
 */
function mla_for_visitor( $post_id, $content ) {
	$viewer_id                 = get_current_user_id();
	$GLOBALS['post']           = get_post( $post_id );
	$screen                    = $GLOBALS['current_screen'];
	$GLOBALS['current_screen'] = null;
	wp_set_current_user( 0 );
	// Said once per enlarging image, under a name of its own: only what is new.
	$before = (array) ( wp_interactivity_state( 'core/image' )['metadata'] ?? array() );
	$html   = do_shortcode( do_blocks( $content ) );
	$after  = (array) ( wp_interactivity_state( 'core/image' )['metadata'] ?? array() );
	wp_set_current_user( $viewer_id );
	$GLOBALS['current_screen'] = $screen;
	$GLOBALS['post']           = null;

	return $html . str_replace( '\\/', '/', (string) wp_json_encode( array_diff_key( $after, $before ) ) );
}

/**
 * Deletes what the test created and puts the options back.
 */
function mla_restore() {
	$mla = $GLOBALS['mla'];
	if ( $mla['restored'] ) {
		return;
	}
	$GLOBALS['mla']['restored'] = true;

	wp_set_current_user( 0 );
	$GLOBALS['current_screen'] = null;
	foreach ( $mla['comments'] as $id ) {
		wp_delete_comment( $id, true );
	}
	foreach ( $mla['activities'] as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	foreach ( $mla['groups'] as $id ) {
		groups_delete_group( $id );
	}
	bxp_clean();
	foreach ( array_merge( $mla['posts'], $mla['images'] ) as $id ) {
		if ( get_post( $id ) ) {
			wp_delete_post( $id, true );
		}
	}
	foreach ( $mla['users'] as $id ) {
		wp_delete_user( $id );
	}
	foreach ( $mla['files'] as $file ) {
		if ( file_exists( $file ) ) {
			wp_delete_file( $file );
		}
	}
	foreach ( $mla['options'] as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value );
		}
	}
	wp_cache_flush();
}
// Also when the test stops on a fatal error.
register_shutdown_function( 'mla_restore' );

global $wpdb;
$mla_page = $GLOBALS['pagenow'] ?? null;
// The site has photos.
$GLOBALS['mla']['options']['buddy_extras_photos_library'] = get_option( 'buddy_extras_photos_library', null );
update_option( 'buddy_extras_photos_library', '1' );

try {
	$owner   = mla_user( 'owner', 'author' );
	$viewers = array(
		'author' => mla_user( 'author', 'author' ),
		'friend' => mla_user( 'friend', 'author' ),
		'member' => mla_user( 'member', 'author' ),
		'owner'  => $owner,
		'editor' => mla_user( 'editor', 'editor' ),
		'admin'  => mla_user( 'admin', 'administrator' ),
	);
	friends_add_friend( $owner, $viewers['friend'], true );
	$group                     = (int) groups_create_group( array( 'creator_id' => $owner, 'name' => 'bcxmla hidden', 'status' => 'hidden' ) );
	$GLOBALS['mla']['groups'][] = $group;
	groups_join_group( $group, $viewers['member'] );

	$images = array();
	$years  = array();
	foreach ( array( 'public', 'friends', 'onlyme', 'group', 'loose', 'left', 'mine', 'plain' ) as $name ) {
		$years[ $name ]  = 1981 + count( $years );
		$who             = 'mine' === $name ? $viewers['author'] : $owner;
		$images[ $name ] = mla_image( $name, 'plain' === $name ? $viewers['admin'] : $who, $years[ $name ] );
		if ( 'plain' === $name ) {
			continue;
		}

		$row = array(
			'attachment_id' => $images[ $name ],
			'user_id'       => $who,
		);
		if ( 'group' === $name ) {
			$row['group_id']    = $group;
			$row['activity_id'] = (int) groups_post_update( array( 'user_id' => $who, 'content' => 'bcxmla ' . $name, 'group_id' => $group ) );
		} else {
			$row['album_id']           = bxp_add_album(
				array(
					'user_id' => $who,
					'title'   => 'bcxmla ' . $name,
					'privacy' => in_array( $name, array( 'public', 'friends' ), true ) ? $name : 'onlyme',
				)
			);
			$row['activity_id']        = (int) bp_activity_post_update( array( 'user_id' => $who, 'content' => 'bcxmla ' . $name ) );
		}
		$GLOBALS['mla']['activities'][] = $row['activity_id'];
		if ( 'loose' === $name ) {
			$row['album_id'] = null;
		}
		$photo = bxp_add_photo( $row );
		// As the plugin that runs Photos marks it.
		update_post_meta( $images[ $name ], BUDDY_EXTRAS_PHOTO_LIBRARY_META, '1' );
		if ( 'left' === $name ) {
			bxp_clean( $photo );
		}
	}

	$all = array_keys( $images );
	// Who may see a photo is not known here: only these can be sure.
	$may = array(
		'author' => array( 'mine', 'plain' ),
		'friend' => array( 'plain' ),
		'member' => array( 'plain' ),
		'owner'  => array( 'public', 'friends', 'onlyme', 'group', 'loose', 'left', 'plain' ),
		'editor' => $all,
		'admin'  => $all,
	);

	// A comment on each, awaiting moderation.
	$comments = array();
	foreach ( $images as $name => $image ) {
		$comments[ $name ]           = (int) wp_insert_comment(
			array(
				'comment_post_ID'  => $image,
				'comment_content'  => 'bcxmla on ' . $name,
				'comment_approved' => 0,
			)
		);
		$GLOBALS['mla']['comments'][] = $comments[ $name ];
	}

	mla_play();

	// The two queries without a hook, in the words of the installed WordPress.
	$source = (string) file_get_contents( ABSPATH . 'wp-admin/includes/media.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of WordPress.
	preg_match( '/"(SELECT DISTINCT YEAR\( post_date \)[^"]+)"/', $source, $found );
	$months_sql = str_replace( '$wpdb->posts', $wpdb->posts, $found[1] ?? '' );
	mla_equals( true, '' !== $months_sql && false === strpos( $months_sql, '$' ), 'WordPress\'s query for the months of the old window' );
	$source = (string) file_get_contents( ABSPATH . 'wp-admin/includes/export.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of WordPress.
	mla_equals( array( true, true ), array( false !== strpos( $source, "'WHERE ID IN (' . implode( ',', \$next_posts ) . ')'" ), false !== strpos( $source, '"SELECT * FROM {$wpdb->posts} $where"' ) ), 'WordPress\'s query for an export' );
	$export_sql = "SELECT * FROM {$wpdb->posts} WHERE ID IN (" . implode( ',', $images ) . ')';

	$pending = array();
	foreach ( $viewers as $who => $viewer_id ) {
		wp_set_current_user( $viewer_id );
		$want = $may[ $who ];
		$mine = array_values( array_intersect_key( $years, array_flip( $want ) ) );

		// The list view: the query, its total, "Unattached", a month.
		$query = mla_library( array( 's' => 'bcxmla' ) );
		mla_equals( $want, mla_names( wp_list_pluck( $query->posts, 'ID' ), $images ), "{$who}: the list view" );
		mla_equals( count( $want ), (int) $query->found_posts, "{$who}: the number over the list" );
		mla_equals( $want, mla_names( wp_list_pluck( mla_library( array( 'detached' => 1, 's' => 'bcxmla' ) )->posts, 'ID' ), $images ), "{$who}: unattached images" );
		foreach ( $images as $name => $image ) {
			mla_equals( in_array( $name, $want, true ) ? 1 : 0, (int) mla_library( array( 'm' => $years[ $name ] . '03' ) )->found_posts, "{$who}: the month of {$name}" );
		}

		// What is said about the list.
		$months = apply_filters( 'pre_months_dropdown_query', false, 'attachment' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's.
		mla_equals( $mine, mla_years( is_array( $months ) ? $months : mla_all_months() ), "{$who}: the months over the list" );
		$months = apply_filters( 'media_library_months_with_files', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's.
		mla_equals( $mine, mla_years( is_array( $months ) ? $months : mla_all_months() ), "{$who}: the months in the modals" );
		$sees = in_array( 'onlyme', $want, true );
		mla_equals( $sees, in_array( 'image/x-bcxmla', get_available_post_mime_types( 'attachment' ), true ), "{$who}: the types over the list" );
		mla_equals( $sees ? 1 : 0, (int) ( ( (array) wp_count_attachments( 'image/x-bcxmla' ) )['image/x-bcxmla'] ?? 0 ), "{$who}: the count of a type" );
		$counts = (array) wp_count_attachments();
		unset( $counts['trash'] );
		mla_equals( (int) mla_library()->found_posts, (int) array_sum( $counts ), "{$who}: the counts add up to the list" );

		// The old upload window, with a list of its own, and an export.
		$GLOBALS['pagenow'] = 'media-upload.php';
		mla_equals( $mine, mla_years( $wpdb->get_results( $months_sql ) ), "{$who}: the months in the old window" );
		mla_equals( $want, mla_names( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 's' => 'bcxmla', 'numberposts' => 50, 'fields' => 'ids' ) ), $images ), "{$who}: a list in the old window" );
		$GLOBALS['pagenow'] = 'export.php';
		mla_equals( $want, mla_names( wp_list_pluck( $wpdb->get_results( $export_sql ), 'ID' ), $images ), "{$who}: an export" );
		$GLOBALS['pagenow'] = 'index.php';
		mla_equals( $all, mla_names( wp_list_pluck( $wpdb->get_results( $export_sql ), 'ID' ), $images ), "{$who}: the same query elsewhere is left alone" );

		// The modals and the grid.
		$answer = mla_ajax( 'query-attachments', array( 'query' => array( 's' => 'bcxmla', 'posts_per_page' => 40 ) ) );
		mla_equals( $want, mla_names( wp_list_pluck( $answer['data'] ?? array(), 'id' ), $images ), "{$who}: the grid" );

		$draft = mla_post( array( 'post_author' => $viewer_id ) );
		foreach ( $images as $name => $image ) {
			$sees  = in_array( $name, $want, true );
			$about = "{$who}, {$name}: ";
			$file  = 'bcxmla-' . $name . '.jpg';

			// One image by its number.
			$answer = mla_ajax( 'get-attachment', array( 'id' => $image ) );
			mla_equals( $sees, true === $answer['success'], $about . 'get-attachment' );
			if ( ! $sees ) {
				mla_equals( mla_ajax( 'get-attachment', array( 'id' => 999999999 ) ), $answer, $about . 'get-attachment as for a missing id' );
			}
			$answer = mla_ajax( 'send-attachment-to-editor', array( 'nonce' => wp_create_nonce( 'media-send-to-editor' ), 'post_id' => 0, 'attachment' => array( 'id' => $image, 'url' => '', 'post_title' => '', 'post_excerpt' => '' ) ) );
			mla_equals( $sees, true === $answer['success'], $about . 'send-attachment-to-editor' );
			$answer = mla_ajax( 'media-create-image-subsizes', array( '_ajax_nonce' => wp_create_nonce( 'media-form' ), 'attachment_id' => $image ) );
			mla_equals( $sees, true === $answer['success'], $about . 'media-create-image-subsizes' );
			mla_equals( $sees ? 'x' : '', apply_filters( 'media_send_to_editor', 'x', $image, array( 'url' => '', 'post_title' => '', 'post_excerpt' => '' ) ), $about . 'sent to the editor by the old window' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's.

			// The edit screen and the comments of one image ask for another number.
			foreach ( array( 'post.php' => 'post', 'edit-comments.php' => 'p' ) as $page => $key ) {
				$GLOBALS['pagenow'] = $page;
				$_GET               = array( $key => (string) $image );
				$_REQUEST           = $_GET;
				mla_fire( 'admin_init' );
				mla_equals( array( $sees, $sees ), array( get_post( (int) $_GET[ $key ] ) instanceof WP_Post, get_post( (int) $_REQUEST[ $key ] ) instanceof WP_Post ), $about . "the address {$page}" );
			}
			$GLOBALS['pagenow'] = 'async-upload.php';
			$_GET               = array();
			$_REQUEST           = array( 'attachment_id' => (string) $image, 'fetch' => '3' );
			$said               = '';
			try {
				mla_fire( 'admin_init' );
			} catch ( RuntimeException $stop ) {
				$said = $stop->getMessage();
			}
			mla_equals( $sees ? '' : __( 'Invalid post type.' ), $said, $about . 'async-upload.php' ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own text.
			$_REQUEST           = array();
			$GLOBALS['pagenow'] = 'post.php';

			// A featured image: added, in place of another, over REST, in the box, in a preview.
			delete_post_meta( $draft, '_thumbnail_id' );
			add_post_meta( $draft, '_thumbnail_id', $image );
			mla_equals( $sees ? $image : 0, (int) get_post_meta( $draft, '_thumbnail_id', true ), $about . 'as a featured image, added' );
			delete_post_meta( $draft, '_thumbnail_id' );
			add_post_meta( $draft, '_thumbnail_id', $images['plain'] );
			set_post_thumbnail( $draft, $image );
			mla_equals( $sees ? $image : $images['plain'], (int) get_post_thumbnail_id( $draft ), $about . 'as a featured image, in place of another' );
			delete_post_meta( $draft, '_thumbnail_id' );
			$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $draft );
			$request->set_body_params( array( 'featured_media' => $image ) );
			rest_do_request( $request );
			mla_equals( $sees ? $image : 0, (int) get_post_thumbnail_id( $draft ), $about . 'as a featured image over REST' );
			delete_post_meta( $draft, '_thumbnail_id' );
			$box = _wp_post_thumbnail_html( $image, $draft );
			mla_equals( array( $sees, true ), array( false !== strpos( $box, $file ), false !== strpos( $box, 'value="' . $image . '"' ) ), $about . 'the featured image box shows the image, and keeps its number' );
			$_REQUEST = array( 'preview_id' => (string) $draft, '_thumbnail_id' => (string) $image );
			mla_fire( 'init' );
			mla_equals( $sees, get_post( (int) $_REQUEST['_thumbnail_id'] ) instanceof WP_Post, $about . 'the featured image of a preview' );
			$_REQUEST = array();

			// In a post of theirs, for a visitor.
			$html = mla_for_visitor( $draft, '[gallery ids="' . $image . '"]' );
			$there = false !== strpos( $html, 'bcxmla-' . $name );
			mla_equals( $sees, $there, $about . 'its address in a gallery' );
			$block = '<!-- wp:image {"id":' . $image . ',"lightbox":{"enabled":true}} --><figure class="wp-block-image"><img src="https://example.com/other.jpg" alt=""/></figure><!-- /wp:image -->';
			$html  = mla_for_visitor( $draft, $block );
			mla_equals( array( $sees, true ), array( false !== strpos( $html, $file ), false !== strpos( $html, 'other.jpg' ) ), $about . 'its address in an image that enlarges' );
		}

		// Comments.
		$listed = array_map( 'intval', get_comments( array( 'comment__in' => array_values( $comments ), 'fields' => 'ids', 'status' => 'all' ) ) );
		mla_equals( $want, array_keys( array_intersect( $comments, $listed ) ), "{$who}: the Comments screen" );
		$pending[ $who ] = (int) wp_count_comments()->moderated;
	}
	foreach ( $may as $who => $names ) {
		mla_equals( count( $all ) - count( $names ), $pending['admin'] - $pending[ $who ], "{$who}: the number of comments waiting" );
	}

	// admin-post.php?action=thumbnail_html runs the box's filter, with nothing in it.
	$html = '';
	try {
		do_action( 'admin_post_thumbnail_html' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's.
	} catch ( ArgumentCountError $e ) {
		$html = $e->getMessage();
	}
	mla_equals( '', $html, 'admin-post.php with the name of the filter of the featured image box: nothing happens' );

	// A gallery with one hidden and one other image keeps the other.
	wp_set_current_user( $viewers['author'] );
	$draft = mla_post( array( 'post_author' => $viewers['author'] ) );
	$html  = mla_for_visitor( $draft, '[gallery ids="' . $images['onlyme'] . ',' . $images['plain'] . '"]' );
	mla_equals( array( false, true ), array( false !== strpos( $html, 'bcxmla-onlyme' ), false !== strpos( $html, 'bcxmla-plain' ) ), 'a gallery with a hidden photo: the other image stays' );

	// What an editor chose stays when an author saves the post.
	wp_set_current_user( $viewers['editor'] );
	set_post_thumbnail( $draft, $images['onlyme'] );
	wp_set_current_user( $viewers['author'] );
	wp_update_post( array( 'ID' => $draft, 'post_title' => 'bcxmla saved', '_thumbnail_id' => $images['onlyme'] ) );
	mla_equals( $images['onlyme'], (int) get_post_thumbnail_id( $draft ), 'saved with the same featured image: it stays' );
	set_post_thumbnail( $draft, $images['friends'] );
	mla_equals( $images['onlyme'], (int) get_post_thumbnail_id( $draft ), 'another hidden one instead: the first stays' );
	set_post_thumbnail( $draft, $images['plain'] );
	mla_equals( $images['plain'], (int) get_post_thumbnail_id( $draft ), 'an ordinary image instead: taken' );

	// A guessed address in a published post does not make a photo public.
	$content = '<img src="' . wp_get_attachment_url( $images['onlyme'] ) . '">';
	foreach ( array( 'author' => false, 'nobody, for the author' => false, 'editor' => true ) as $who => $counts ) {
		wp_set_current_user( $viewers[ $who ] ?? 0 );
		$public = mla_post( array( 'post_status' => 'publish', 'post_author' => $viewers[ $who ] ?? $viewers['author'], 'post_content' => $content ) );
		mla_equals( $counts ? array( (string) $images['onlyme'] ) : array(), get_post_meta( $public, BUDDY_EXTRAS_PHOTO_USED_META, false ), "the address of a hidden photo in a post saved by {$who}" );
		mla_equals( $counts, buddy_extras_photos_library_can_see( $images['onlyme'], 0 ), "and whether it is public after {$who}" );
		if ( 'editor' === $who ) {
			wp_set_current_user( $viewers['author'] );
			wp_update_post( array( 'ID' => $public, 'post_title' => 'bcxmla again' ) );
			mla_equals( array( (string) $images['onlyme'] ), get_post_meta( $public, BUDDY_EXTRAS_PHOTO_USED_META, false ), 'and it stays when somebody else saves that post' );
		}
		wp_delete_post( $public, true );
	}

	/*
	 * Nothing is added, and nothing asked, on a site without photos and for
	 * who sees all.
	 */
	$untouched = function ( $viewer_id ) use ( $images, $months_sql, $export_sql ) {
		global $wpdb;
		// Their own post: what a post shows is what its author may see.
		$draft = mla_post( array( 'post_author' => $viewer_id ) );
		wp_set_current_user( $viewer_id );
		$GLOBALS['pagenow'] = 'upload.php';
		$image              = $images['onlyme'];
		$rule               = array();
		$rule['list']       = isset( mla_library()->query_vars[ BUDDY_EXTRAS_PHOTO_LIBRARY_VAR ] );
		$comments           = new WP_Comment_Query();
		$comments->query( array( 'number' => 1 ) );
		$rule['comments'] = isset( $comments->query_vars[ BUDDY_EXTRAS_PHOTO_LIBRARY_VAR ] );
		// What is asked once per request for any user (capabilities, the draft) is read by now.
		$ask = function () use ( $image, $draft, $months_sql, $export_sql ) {
			$args                = array( 'post_type' => 'attachment' );
			$counts              = (object) array( 'image/jpeg' => 3 );
			$GLOBALS['post']     = get_post( $draft );
			$_GET                = array( 'post' => (string) $image );
			$_REQUEST            = $_GET + array( 'preview_id' => '1', '_thumbnail_id' => (string) $image );
			$GLOBALS['pagenow']  = 'post.php';
			$request             = $_REQUEST;
			mla_fire( 'admin_init' );
			mla_fire( 'init' );
			$same               = array( 'requests' => $request === $_REQUEST );
			$GLOBALS['pagenow'] = 'media-upload.php';
			$same['old window'] = apply_filters( 'query', $months_sql ) === $months_sql; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's, as are those below.
			$GLOBALS['pagenow'] = 'export.php';
			$same['export']     = apply_filters( 'query', $export_sql ) === $export_sql; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- As above.
			$same['grid']       = buddy_extras_photos_library_rest_query( $args ) === $args;
			$same['counts']     = buddy_extras_photos_library_count( $counts, '' ) === $counts;
			$same['types']      = null === buddy_extras_photos_library_types( null, 'attachment' );
			$same['months']     = null === buddy_extras_photos_library_modal_months( null ) && false === buddy_extras_photos_library_list_months( false, 'attachment' );
			$same['comments']   = array() === buddy_extras_photos_library_count_comments( array(), 0 );
			$same['send']       = 'x' === buddy_extras_photos_library_send( 'x', $image );
			$same['box']        = 'x' === buddy_extras_photos_library_thumbnail_html( 'x', $draft, $image );
			$same['featured']   = null === buddy_extras_photos_library_set_thumbnail( null, $draft, '_thumbnail_id', $image );
			$same['in a post']  = array( $image ) === buddy_extras_photos_library_in_post( array( $image ) );
			$GLOBALS['post']    = null;
			$_GET               = array();
			$_REQUEST           = array();

			return $same;
		};
		$ask();
		$before = $wpdb->num_queries;
		$same   = $ask();

		return array( array_keys( array_filter( $rule ) ), array_keys( $same, false, true ), $wpdb->num_queries - $before );
	};
	foreach ( array( 'editor', 'admin' ) as $who ) {
		mla_equals( array( array(), array(), 0 ), $untouched( $viewers[ $who ] ), "{$who}: no condition, no change, no query" );
	}
	$none = function () {
		return '0';
	};
	add_filter( 'pre_option_' . BUDDY_EXTRAS_PHOTO_LIBRARY_OPTION, $none );
	mla_equals( array( array(), array(), 0 ), $untouched( $viewers['author'] ), 'a site without photos, as an author: no condition, no change, no query' );
	remove_filter( 'pre_option_' . BUDDY_EXTRAS_PHOTO_LIBRARY_OPTION, $none );
	mla_equals( true, array( array(), array(), 0 ) !== $untouched( $viewers['author'] ), 'the same check does see the rule at work' );

	/*
	 * XML-RPC, last: its constant stays for the process.
	 */
	// Not define() itself: PHPStan would take the constant to be true everywhere.
	call_user_func( 'define', 'XMLRPC_REQUEST', true );
	require_once ABSPATH . 'wp-includes/class-IXR.php';
	require_once ABSPATH . 'wp-includes/class-wp-xmlrpc-server.php';
	$GLOBALS['current_screen'] = null;
	$GLOBALS['pagenow']        = 'xmlrpc.php';
	add_filter( 'xmlrpc_enabled', '__return_true', 99 );
	foreach ( $viewers as $who => $viewer_id ) {
		wp_set_password( 'bcxmla-pass', $viewer_id );
		$login                       = get_userdata( $viewer_id )->user_login;
		$server                      = new wp_xmlrpc_server();
		$GLOBALS['wp_xmlrpc_server'] = $server;
		$list                        = $server->wp_getMediaLibrary( array( 1, $login, 'bcxmla-pass', array( 'number' => 500 ) ) );
		mla_equals( $may[ $who ], mla_names( wp_list_pluck( is_array( $list ) ? $list : array(), 'attachment_id' ), $images ), "{$who}: the list of XML-RPC" );
		foreach ( $images as $name => $image ) {
			$item = $server->wp_getMediaItem( array( 1, $login, 'bcxmla-pass', $image ) );
			mla_equals( in_array( $name, $may[ $who ], true ) ? 0 : 404, $item instanceof IXR_Error ? (int) $item->code : 0, "{$who}, {$name}: one image over XML-RPC" );
		}
		// A post of theirs, to which an editor gave a featured image.
		$own = mla_post( array( 'post_author' => $viewer_id ) );
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $own, 'meta_key' => '_thumbnail_id', 'meta_value' => $images['onlyme'] ) );
		clean_post_cache( $own );
		$post = $server->wp_getPost( array( 1, $login, 'bcxmla-pass', $own, array( 'post' ) ) );
		mla_equals( in_array( 'onlyme', $may[ $who ], true ), ! empty( $post['post_thumbnail'] ), "{$who}: the featured image of a post over XML-RPC" );
	}
} catch ( Throwable $e ) {
	mla_equals( '', get_class( $e ) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), 'the test runs to its end' );
}

$GLOBALS['pagenow'] = $mla_page;
mla_restore();

if ( $GLOBALS['mla']['failures'] ) {
	WP_CLI::error( 'Photos in wp-admin\'s Media Library: ' . $GLOBALS['mla']['failures'] . ' failed, ' . $GLOBALS['mla']['passes'] . ' passed.' );
}
WP_CLI::success( 'Photos in wp-admin\'s Media Library: ' . $GLOBALS['mla']['passes'] . ' assertions passed.' );
