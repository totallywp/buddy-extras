<?php
/**
 * Photo safety: what WordPress itself shows of the community's photos.
 *
 * Photos is the plugin MediaKit since 2.0.0. The photos stay in the media
 * library, and a photo is an attachment without a parent, which WordPress
 * treats as published: its REST API, oEmbed and attachment pages would give
 * anyone the address of a photo in an album for friends only. While MediaKit
 * (or another plugin) runs Photos it answers for them by the photo's
 * own rules. While nothing does, this file does, and it cannot know who may
 * see a photo: it hides. The notes, with every place that was checked, are in
 * docs/features/photos-library.md.
 *
 * The one rule (communitykit_photos_library_sql()): an image that is, or ever
 * was, a community photo is shown to a viewer who
 *
 * - uploaded it, or may edit every image (editors, administrators);
 * - or when it is also used publicly outside Photos: in or on a published
 *   post or page, or as the site's icon or logo.
 *
 * For anyone else it is as if it did not exist. Images that were never a
 * community photo are not touched.
 *
 * "Ever a community photo" is a row in the photos table, the post meta
 * COMMUNITYKIT_PHOTO_LIBRARY_META, which every plugin that runs Photos writes
 * and which stays when the photo is deleted and its file kept, an upload
 * that was never posted, or the photo of a Photos 1.0 post that was not
 * copied yet. Only read here: nothing of it is written or removed.
 *
 * Loaded always, also without BuddyPress, except while another plugin runs
 * Photos (CommunityKit_Plugin::load_photo_safety()).
 *
 * @package CommunityKit
 * @since 1.4.1
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attachment meta: the image is, or once was, a community photo ("1").
 * Written by the plugin that runs Photos.
 */
const COMMUNITYKIT_PHOTO_LIBRARY_META = '_mediakit_bp_photo';

/**
 * Post meta of a post, page, ...: the id of a community photo whose file its
 * content shows (one row per image). A photo used as a featured image needs
 * none: WordPress stores that itself.
 */
const COMMUNITYKIT_PHOTO_USED_META = '_mediakit_bp_photo_used';

/**
 * Option: "1" once the site has (had) a community photo, "0" when none was
 * found. With "0" nothing here adds anything to a request. Shared with the
 * plugin that runs Photos, which sets it to "1" with the first photo.
 */
const COMMUNITYKIT_PHOTO_LIBRARY_OPTION = 'mediakit_bp_photos_library';

/**
 * Query variable (and WP_Comment_Query argument) that asks for the rule; its
 * value is the viewer's user id.
 */
const COMMUNITYKIT_PHOTO_LIBRARY_VAR = 'communitykit_photos_library';

// Which community photos a page shows.
add_action( 'save_post', 'communitykit_photos_library_post_saved', 20, 2 );

// The REST API: the media list, one item (also embedded), and comments on an image.
add_filter( 'rest_attachment_query', 'communitykit_photos_library_rest_query', 99 );
add_filter( 'posts_where', 'communitykit_photos_library_posts_where', 99, 2 );
add_filter( 'the_posts', 'communitykit_photos_library_prime', 1, 2 );
add_filter( 'rest_request_before_callbacks', 'communitykit_photos_library_rest_item', 10, 3 );
add_filter( 'rest_comment_query', 'communitykit_photos_library_rest_comments', 99 );
add_filter( 'comments_clauses', 'communitykit_photos_library_comments_clauses', 99, 2 );

// Attachment pages (their feeds and embeds too), oEmbed, comments, trackbacks.
add_filter( 'posts_results', 'communitykit_photos_library_page', 1, 2 );
add_filter( 'redirect_canonical', 'communitykit_photos_library_no_redirect' );
add_filter( 'oembed_request_post_id', 'communitykit_photos_library_oembed' );
add_filter( 'comment_feed_where', 'communitykit_photos_library_comment_feed', 99 );
add_filter( 'comments_open', 'communitykit_photos_library_comments_open', 99, 2 );
add_filter( 'pings_open', 'communitykit_photos_library_comments_open', 99, 2 );
add_filter( 'attachment_link', 'communitykit_photos_library_trackback_link', 99, 2 );

/*
 * ---------------------------------------------------------------------------
 * Which images
 * ---------------------------------------------------------------------------
 */

/**
 * Whether the site has, or had, community photos. The first time it is asked
 * on a site that never found out, it looks, and keeps the answer.
 *
 * @since 1.4.1
 * @since 2.0.0 Looks for itself (before: the migration did).
 *
 * @return bool
 */
function communitykit_photos_library_active() {
	$stored = get_option( COMMUNITYKIT_PHOTO_LIBRARY_OPTION );

	if ( false === $stored ) {
		$stored = communitykit_photos_library_find_any() ? '1' : '0';
		update_option( COMMUNITYKIT_PHOTO_LIBRARY_OPTION, $stored, true );
	}

	return '1' === (string) $stored;
}

/**
 * Looks for a community photo of any kind.
 *
 * @since 2.0.0
 * @access private
 *
 * @return bool
 */
function communitykit_photos_library_find_any() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Asked once per site; built from prepared parts.
	return null !== $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i bcx_l WHERE bcx_l.post_type = 'attachment' AND ", $wpdb->posts ) . communitykit_photos_library_community_sql( 'bcx_l.ID' ) . ' LIMIT 1' );
}

/**
 * The photos table of this site (a stored name: it never changes).
 *
 * @since 2.0.0
 * @access private
 *
 * @return string
 */
function communitykit_photos_library_table() {
	global $wpdb;

	return $wpdb->prefix . 'mediakit_bp_photos';
}

/**
 * Whether a table exists. A yes is kept for the request.
 *
 * @since 2.0.0
 * @access private
 *
 * @param string $table Table name.
 * @return bool
 */
function communitykit_photos_library_table_exists( $table ) {
	global $wpdb;
	static $there = array();

	if ( ! isset( $there[ $table ] ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Kept for the request.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return false;
		}
		$there[ $table ] = true;
	}

	return true;
}

/**
 * Whether the photos table exists.
 *
 * @since 1.4.1
 * @since 2.0.0 Looks (before: by the stored data version, which no longer says it).
 * @access private
 *
 * @return bool
 */
function communitykit_photos_library_has_table() {
	return communitykit_photos_library_table_exists( communitykit_photos_library_table() );
}

/**
 * The activity meta table, while it may hold photos of Photos 1.0 or
 * BuddyBoss 3.x that were never copied into the photos table; else ''. The
 * two options are those of the copy: how far it is while it is not finished,
 * and "done" once every photo is marked.
 *
 * @since 2.0.0
 * @access private
 *
 * @return string
 */
function communitykit_photos_library_uncopied_table() {
	global $wpdb;

	if ( 'done' === get_option( 'mediakit_bp_photos_library_step' ) && false === get_option( 'mediakit_bp_photos_1_cursor' ) ) {
		return '';
	}

	$table = ( function_exists( 'bp_core_get_table_prefix' ) ? bp_core_get_table_prefix() : $wpdb->base_prefix ) . 'bp_activity_meta';

	return communitykit_photos_library_table_exists( $table ) ? $table : '';
}

/**
 * "The image in this column is, or was, a community photo" as SQL: marked,
 * waiting to be posted, in the photos table, or the photo of a Photos 1.0
 * post that was not copied yet. Sub-selects that do not depend on the row, so
 * the database reads each once for a whole list instead of looking every
 * image up.
 *
 * @since 1.4.1
 * @access private
 *
 * @param string $column Qualified column holding an attachment id; never user input.
 * @return string
 */
function communitykit_photos_library_community_sql( $column ) {
	global $wpdb;

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $column is a column name from this file.
	$sql = $wpdb->prepare(
		"{$column} IN ( SELECT bcx_lm.post_id FROM %i bcx_lm WHERE bcx_lm.meta_key IN ( %s, '_mediakit_bp_pending_upload' ) )",
		$wpdb->postmeta,
		COMMUNITYKIT_PHOTO_LIBRARY_META
	);
	if ( communitykit_photos_library_has_table() ) {
		$sql .= $wpdb->prepare( " OR {$column} IN ( SELECT bcx_lc.attachment_id FROM %i bcx_lc )", communitykit_photos_library_table() );
	}
	$uncopied = communitykit_photos_library_uncopied_table();
	if ( '' !== $uncopied ) {
		$sql .= $wpdb->prepare( " OR {$column} IN ( SELECT CAST( bcx_lo.meta_value AS UNSIGNED ) FROM %i bcx_lo WHERE bcx_lo.meta_key IN ( 'mediakit_bp_photo_id', 'buddy_classic_pics_aid', 'buddyboss_pics_aid', 'bboss_pics_aid' ) )", $uncopied );
	}
	// phpcs:enable

	return "( {$sql} )";
}

/*
 * ---------------------------------------------------------------------------
 * Used publicly outside Photos
 * ---------------------------------------------------------------------------
 */

/**
 * The post types whose published posts anyone can see, so that an image in
 * one of them is public already. Not bbPress's: a topic is "published" in a
 * private forum too, and forum photos have their own rule.
 *
 * @since 1.4.1
 *
 * @return string[]
 */
function communitykit_photos_library_public_types() {
	$forums = function_exists( 'bbp_get_topic_post_type' ) ? array( bbp_get_forum_post_type(), bbp_get_topic_post_type(), bbp_get_reply_post_type() ) : array( 'forum', 'topic', 'reply' );
	$types  = array_diff( get_post_types( array( 'public' => true ) ), $forums, array( 'attachment' ) );
	// Not public by themselves, but shown to everyone: slides, and the
	// templates, parts and patterns of a block theme.
	$types = array_merge( $types, array( 'buddy_classic_slides', 'wp_block', 'wp_template', 'wp_template_part' ) );

	/**
	 * Filters the post types whose published, password-free posts make the
	 * images they show public, also when the image is a community photo.
	 *
	 * @since 1.4.1
	 *
	 * @param string[] $types Post types.
	 */
	return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'communitykit_photos_library_public_types', array_values( $types ) ) ) ) );
}

/**
 * "The post under this alias can be seen by anyone" as SQL.
 *
 * @since 1.4.1
 * @access private
 *
 * @param string $alias Alias of the posts table; never user input.
 * @return string
 */
function communitykit_photos_library_public_post_sql( $alias ) {
	$types = communitykit_photos_library_public_types();
	if ( ! $types ) {
		return '( 1 = 0 )';
	}

	return "( {$alias}.post_status = 'publish' AND {$alias}.post_password = '' AND {$alias}.post_type IN ( '" . implode( "', '", array_map( 'esc_sql', $types ) ) . "' ) )";
}

/**
 * The names under which the uploads folder may hold the images a text shows.
 *
 * Uploads are stored by their path in the uploads folder, which may be
 * anywhere in an address (a CDN's too): every tail of it, as it is and
 * without a size suffix.
 *
 * @since 1.4.1
 * @access private
 *
 * @param string $content Post content.
 * @return string[] As in the meta _wp_attached_file.
 */
function communitykit_photos_library_files_in( $content ) {
	$content = rawurldecode( str_replace( '\\/', '/', (string) $content ) );
	if ( ! preg_match_all( '~/([^\s"\'<>()|?#,;]+)\.(jpe?g|jpe|png|gif|webp|avif|heic)\b~i', $content, $found, PREG_SET_ORDER ) ) {
		return array();
	}

	$files = array();
	foreach ( $found as $match ) {
		$parts = explode( '/', $match[1] );
		$name  = (string) array_pop( $parts );
		$tails = array( '' );
		foreach ( array_slice( array_reverse( $parts ), 0, 6 ) as $part ) {
			$tails[] = $part . '/' . end( $tails );
		}
		$bare = (string) preg_replace( '/(-\d+x\d+|-scaled|-rotated)+$/', '', $name );
		foreach ( $tails as $tail ) {
			foreach ( array( $name, $bare, $bare . '-scaled', $bare . '-rotated' ) as $variant ) {
				$files[ $tail . $variant . '.' . $match[2] ] = true;
			}
		}
	}

	return array_map( 'strval', array_keys( $files ) );
}

/**
 * Which of these files are community photos. File names have no index, so
 * each query reads the names of all attachments: ask for many at a time.
 *
 * @since 1.4.1
 * @access private
 *
 * @param string[] $files Names as in the meta _wp_attached_file.
 * @return array<string, int[]> File => attachment ids.
 */
function communitykit_photos_library_find_files( $files ) {
	global $wpdb;

	$ids = array();
	foreach ( array_chunk( array_values( array_unique( $files ) ), 2000 ) as $chunk ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Attachments by file name; only when a post with images is saved, and for a text with links to images. One %s per name; the condition is built from prepared parts.
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT bcx_f.post_id, bcx_f.meta_value FROM %i bcx_f WHERE bcx_f.meta_key = %s AND bcx_f.meta_value IN ( ' . implode( ', ', array_fill( 0, count( $chunk ), '%s' ) ) . ' )', array_merge( array( $wpdb->postmeta, '_wp_attached_file' ), $chunk ) ) . ' AND ' . communitykit_photos_library_community_sql( 'bcx_f.post_id' ) ) as $row ) {
			$ids[ (string) $row->meta_value ][] = (int) $row->post_id;
		}
	}

	return $ids;
}

/**
 * The community photos whose file a text shows. An image counts only when
 * its file's address is in the text (any size), which is then public with
 * it; the editors' class `wp-image-{id}` alone proves nothing.
 *
 * @since 1.4.1
 *
 * @param string $content Post content.
 * @return int[] Attachment ids.
 */
function communitykit_photos_library_ids_in( $content ) {
	$files = communitykit_photos_library_files_in( $content );
	$known = communitykit_photos_library_find_files( $files );
	$ids   = array();
	foreach ( $files as $file ) {
		$ids = array_merge( $ids, $known[ $file ] ?? array() );
	}

	return array_values( array_unique( $ids ) );
}

/**
 * Keeps, with a post, which community photos its content shows
 * (COMMUNITYKIT_PHOTO_USED_META). Whether the post is public is asked when
 * the images are listed, so nothing is to be done when that changes.
 *
 * @since 1.4.1
 *
 * @param int     $post_id Post id.
 * @param WP_Post $post    Post.
 * @return int Number of images recorded anew.
 */
function communitykit_photos_library_record_uses( $post_id, $post ) {
	$post_id = (int) $post_id;
	if ( ! communitykit_photos_library_active() || ! in_array( $post->post_type, communitykit_photos_library_public_types(), true ) ) {
		return 0;
	}

	$now    = communitykit_photos_library_ids_in( $post->post_content );
	$before = array_map( 'intval', (array) get_post_meta( $post_id, COMMUNITYKIT_PHOTO_USED_META, false ) );
	// Who saves the post, or its author when WordPress publishes it, cannot
	// make a photo public that they may not see, by an address they guessed.
	$viewer_id = get_current_user_id() ? get_current_user_id() : (int) $post->post_author;
	$new       = array_filter(
		array_diff( $now, $before ),
		function ( $attachment_id ) use ( $viewer_id ) {
			return communitykit_photos_library_can_see( $attachment_id, $viewer_id );
		}
	);

	foreach ( array_diff( $before, $now ) as $attachment_id ) {
		delete_post_meta( $post_id, COMMUNITYKIT_PHOTO_USED_META, (string) $attachment_id );
	}
	foreach ( $new as $attachment_id ) {
		add_post_meta( $post_id, COMMUNITYKIT_PHOTO_USED_META, (string) $attachment_id );
	}

	return count( $new );
}

/**
 * A post or page was saved: see communitykit_photos_library_record_uses().
 *
 * @since 1.4.1
 *
 * @param int     $post_id Post id.
 * @param WP_Post $post    Post.
 */
function communitykit_photos_library_post_saved( $post_id, $post ) {
	communitykit_photos_library_record_uses( $post_id, $post );
}

/*
 * ---------------------------------------------------------------------------
 * The rule
 * ---------------------------------------------------------------------------
 */

/**
 * Whether a viewer may edit every image in the media library, and so sees
 * them all: editors and administrators, also the community's (bp_moderate).
 *
 * @since 1.4.1
 *
 * @param int $viewer_id User id (0 = logged out).
 * @return bool
 */
function communitykit_photos_library_sees_all( $viewer_id ) {
	$type = get_post_type_object( 'attachment' );

	return $viewer_id > 0 && $type && (
		communitykit_member_is_administrator( $viewer_id )
		|| ( user_can( $viewer_id, $type->cap->edit_others_posts ) && user_can( $viewer_id, $type->cap->edit_published_posts ) )
	);
}

/**
 * The rule as SQL: a condition that keeps the posts in a column, except the
 * community photos the viewer may not see. Part of the query that lists them
 * (no query per image); on a site without photos, and for who sees every
 * image, ''.
 *
 * @since 1.4.1
 *
 * @param string   $column    Qualified column holding a post id; never user input.
 * @param int|null $viewer_id User id, 0 for a logged-out visitor, null for the current user.
 * @return string Complete, prepared SQL in parentheses, or '' to keep everything.
 */
function communitykit_photos_library_sql( $column, $viewer_id = null ) {
	global $wpdb;

	$viewer_id = null === $viewer_id ? (int) get_current_user_id() : max( 0, (int) $viewer_id );
	if ( ! communitykit_photos_library_active() || communitykit_photos_library_sees_all( $viewer_id ) ) {
		return '';
	}

	$rules = array( 'NOT ' . communitykit_photos_library_community_sql( $column ) );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $column is a column name from this file; the fragments are built from prepared parts.

	// The site's icon and logo.
	$site = array_filter( array_map( 'intval', array( get_option( 'site_icon' ), get_option( 'site_logo' ), get_theme_mod( 'custom_logo' ) ) ) );
	if ( $site ) {
		$rules[] = "{$column} IN ( " . implode( ', ', $site ) . ' )';
	}

	// The featured image of a public post, or in its content.
	$rules[] = "{$column} IN ( " . $wpdb->prepare(
		'SELECT CAST( bcx_lu.meta_value AS UNSIGNED ) FROM %i bcx_lu INNER JOIN %i bcx_lq ON bcx_lq.ID = bcx_lu.post_id WHERE bcx_lu.meta_key IN ( %s, %s )',
		$wpdb->postmeta,
		$wpdb->posts,
		'_thumbnail_id',
		COMMUNITYKIT_PHOTO_USED_META
	) . ' AND ' . communitykit_photos_library_public_post_sql( 'bcx_lq' ) . ' )';

	// The uploader's own, and images attached to a public post. Last: the
	// one part that is looked up for each image the others left out.
	$parent  = communitykit_photos_library_public_post_sql( 'bcx_lp' );
	$rules[] = $wpdb->prepare( "EXISTS ( SELECT 1 FROM %i bcx_la LEFT JOIN %i bcx_lp ON bcx_lp.ID = bcx_la.post_parent WHERE bcx_la.ID = {$column} AND ( ", $wpdb->posts, $wpdb->posts )
		. ( $viewer_id > 0 ? $wpdb->prepare( 'bcx_la.post_author = %d OR ', $viewer_id ) : '' )
		. "{$parent} ) )";
	// phpcs:enable

	return '( ' . implode( ' OR ', $rules ) . ' )';
}

/**
 * Whether WordPress may show a viewer an image: the rule for one attachment.
 * True for anything that is not one.
 *
 * @since 1.4.1
 *
 * @param int      $attachment_id Attachment id.
 * @param int|null $viewer_id     User id, 0 for a logged-out visitor, null for the current user.
 * @return bool
 */
function communitykit_photos_library_can_see( $attachment_id, $viewer_id = null ) {
	global $wpdb;

	$attachment_id = (int) $attachment_id;
	$viewer_id     = null === $viewer_id ? (int) get_current_user_id() : max( 0, (int) $viewer_id );
	if ( $attachment_id <= 0 || ! communitykit_photos_library_active() || 'attachment' !== get_post_type( $attachment_id ) ) {
		return true;
	}
	if ( $viewer_id > 0 && user_can( $viewer_id, 'edit_post', $attachment_id ) ) {
		return true;
	}

	$sql = communitykit_photos_library_sql( 'bcx_l.ID', $viewer_id );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Depends on the viewer; $sql is built from prepared parts.
	return '' === $sql || null !== $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i bcx_l WHERE bcx_l.ID = %d AND ', $wpdb->posts, $attachment_id ) . $sql );
}

/*
 * ---------------------------------------------------------------------------
 * The REST API
 * ---------------------------------------------------------------------------
 */

/**
 * The media list (/wp/v2/media): asks its query for the rule, so the totals
 * and page counts are right too.
 *
 * The result is not kept in the object cache: WordPress renews that when a
 * post changes, not when a photo does.
 *
 * @since 1.4.1
 *
 * @param array<string, mixed> $args WP_Query arguments.
 * @return array<string, mixed>
 */
function communitykit_photos_library_rest_query( $args ) {
	$viewer_id = (int) get_current_user_id();
	if ( ! communitykit_photos_library_active() || communitykit_photos_library_sees_all( $viewer_id ) ) {
		return $args;
	}

	$args[ COMMUNITYKIT_PHOTO_LIBRARY_VAR ] = $viewer_id;
	$args['cache_results']                  = false;

	return $args;
}

/**
 * The viewer a query asks the rule for, or null for any other query.
 *
 * @since 1.4.1
 * @access private
 *
 * @param WP_Query|WP_Comment_Query $query Query.
 * @return int|null
 */
function communitykit_photos_library_query_viewer( $query ) {
	return isset( $query->query_vars[ COMMUNITYKIT_PHOTO_LIBRARY_VAR ] ) ? (int) $query->query_vars[ COMMUNITYKIT_PHOTO_LIBRARY_VAR ] : null;
}

/**
 * Adds the rule to a query that asks for it.
 *
 * @since 1.4.1
 *
 * @param string   $where WHERE clause.
 * @param WP_Query $query Query.
 * @return string
 */
function communitykit_photos_library_posts_where( $where, $query ) {
	global $wpdb;

	$viewer_id = communitykit_photos_library_query_viewer( $query );
	$sql       = null === $viewer_id ? '' : communitykit_photos_library_sql( "{$wpdb->posts}.ID", $viewer_id );

	return '' === $sql ? $where : $where . ' AND ' . $sql;
}

/**
 * Reads the meta and terms of the listed images in one go, which WordPress
 * leaves out for a query whose result is not cached.
 *
 * @since 1.4.1
 *
 * @param WP_Post[] $posts Posts.
 * @param WP_Query  $query Query.
 * @return WP_Post[]
 */
function communitykit_photos_library_prime( $posts, $query ) {
	if ( $posts && null !== communitykit_photos_library_query_viewer( $query ) ) {
		update_post_caches( $posts, 'attachment' );
	}

	return $posts;
}

/**
 * One image (/wp/v2/media/{id}, whatever the method, also as embedded media)
 * and one comment on an image: for who may not see the image, the answer
 * WordPress gives when there is none.
 *
 * @since 1.4.1
 *
 * @param mixed                $response Answer so far.
 * @param array<string, mixed> $handler  Route handler.
 * @param WP_REST_Request      $request  Request.
 * @return mixed
 */
function communitykit_photos_library_rest_item( $response, $handler, $request ) {
	$controller = isset( $handler['callback'] ) && is_array( $handler['callback'] ) ? reset( $handler['callback'] ) : null;
	$id         = isset( $request['id'] ) && is_numeric( $request['id'] ) ? (int) $request['id'] : 0;
	if ( is_wp_error( $response ) || $id <= 0 ) {
		return $response;
	}

	if ( $controller instanceof WP_REST_Attachments_Controller ) {
		if ( ! communitykit_photos_library_can_see( $id ) ) {
			// WordPress's own words for an id that does not exist, so a hidden photo looks like none.
			return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'communitykit-for-buddypress' ), array( 'status' => 404 ) );
		}
	} elseif ( $controller instanceof WP_REST_Comments_Controller ) {
		$comment = communitykit_photos_library_active() ? get_comment( $id ) : null;
		if ( $comment instanceof WP_Comment && ! communitykit_photos_library_can_see( (int) $comment->comment_post_ID ) ) {
			return new WP_Error( 'rest_comment_invalid_id', __( 'Invalid comment ID.', 'communitykit-for-buddypress' ), array( 'status' => 404 ) );
		}
	}

	return $response;
}

/**
 * The comments list (/wp/v2/comments): a comment on an image holds the
 * address of the image's page. WordPress always keeps the result, so the key
 * holds the viewer and the minute.
 *
 * @since 1.4.1
 *
 * @param array<string, mixed> $args WP_Comment_Query arguments.
 * @return array<string, mixed>
 */
function communitykit_photos_library_rest_comments( $args ) {
	$viewer_id = (int) get_current_user_id();
	if ( ! communitykit_photos_library_active() || communitykit_photos_library_sees_all( $viewer_id ) ) {
		return $args;
	}

	$args[ COMMUNITYKIT_PHOTO_LIBRARY_VAR ] = $viewer_id;
	$args['cache_domain']                   = 'communitykit_photos_' . $viewer_id . '_' . (int) ( time() / MINUTE_IN_SECONDS );

	return $args;
}

/**
 * Adds the rule to a comment query that asks for it.
 *
 * @since 1.4.1
 *
 * @param array<string, string> $clauses SQL clauses.
 * @param WP_Comment_Query      $query   Query.
 * @return array<string, string>
 */
function communitykit_photos_library_comments_clauses( $clauses, $query ) {
	global $wpdb;

	$viewer_id = communitykit_photos_library_query_viewer( $query );
	$sql       = null === $viewer_id ? '' : communitykit_photos_library_sql( "{$wpdb->comments}.comment_post_ID", $viewer_id );
	if ( '' !== $sql ) {
		$clauses['where'] = ( '' !== trim( (string) $clauses['where'] ) ? $clauses['where'] . ' AND ' : '' ) . $sql;
	}

	return $clauses;
}

/*
 * ---------------------------------------------------------------------------
 * Pages, oEmbed, comments
 * ---------------------------------------------------------------------------
 */

/**
 * An image's own page (by its address, ?attachment_id= or ?p=; also its feed
 * and embed): for who may not see the image, a page that does not exist.
 * Only a request that found one attachment costs a query.
 *
 * @since 1.4.1
 *
 * @param WP_Post[] $posts Posts found.
 * @param WP_Query  $query Query.
 * @return WP_Post[]
 */
function communitykit_photos_library_page( $posts, $query ) {
	if ( 1 !== count( (array) $posts ) || is_admin() || ! $query->is_singular || ! $query->is_main_query() ) {
		return $posts;
	}

	$post = reset( $posts );
	if ( 'attachment' !== $post->post_type || communitykit_photos_library_can_see( $post->ID ) ) {
		return $posts;
	}

	$query->set( COMMUNITYKIT_PHOTO_LIBRARY_VAR . '_hidden', 1 );
	// WordPress may have looked the image up by its address already.
	unset( $query->queried_object, $query->queried_object_id );

	return array();
}

/**
 * No redirect from ?attachment_id=, ?p= or ?page_id= to the address of a
 * hidden image: it holds the file's name, and with attachment pages off it
 * is the file itself. WordPress does this also for a number its query did
 * not find (?p= never finds an attachment), so the number is asked too.
 *
 * @since 1.4.1
 *
 * @param string|false $redirect_url Where WordPress would redirect to.
 * @return string|false
 */
function communitykit_photos_library_no_redirect( $redirect_url ) {
	if ( get_query_var( COMMUNITYKIT_PHOTO_LIBRARY_VAR . '_hidden' ) ) {
		return false;
	}

	foreach ( array( 'p', 'page_id', 'attachment_id' ) as $var ) {
		if ( ! communitykit_photos_library_can_see( (int) get_query_var( $var ) ) ) {
			return false;
		}
	}

	return $redirect_url;
}

/**
 * OEmbed, which gives the image's address: only for what everyone may see,
 * whoever asks, because other sites (and WordPress) keep the answer.
 *
 * @since 1.4.1
 *
 * @param int $post_id Post found for the address.
 * @return int -1 for a hidden image: no post has it, while WordPress takes 0
 *             for the current post, if there is one.
 */
function communitykit_photos_library_oembed( $post_id ) {
	return communitykit_photos_library_can_see( (int) $post_id, 0 ) ? $post_id : -1;
}

/**
 * The feed of all comments, which holds comments on images with the image's
 * title and page. WordPress keeps the result by its SQL, so the minute is in
 * it, in a condition that is always true.
 *
 * @since 1.4.1
 *
 * @param string $where WHERE clause.
 * @return string
 */
function communitykit_photos_library_comment_feed( $where ) {
	global $wpdb;

	$sql = communitykit_photos_library_sql( "{$wpdb->comments}.comment_post_ID" );

	return '' === $sql ? $where : $where . ' AND ' . $sql . ' AND ' . (int) ( time() / MINUTE_IN_SECONDS ) . ' > 0';
}

/**
 * No comments, trackbacks or pingbacks on an image the visitor may not see:
 * WordPress answers them with the address of the image's page.
 *
 * @since 1.4.1
 *
 * @param bool $open    Whether they are open.
 * @param int  $post_id Post id.
 * @return bool
 */
function communitykit_photos_library_comments_open( $open, $post_id ) {
	return $open && communitykit_photos_library_can_see( (int) $post_id );
}

/**
 * The address wp-trackback.php redirects to for a hidden image: the one with
 * its number, which the visitor had already, not the one with its name.
 *
 * @since 1.4.1
 *
 * @param string $link    Address of the image's page.
 * @param int    $post_id Attachment id.
 * @return string
 */
function communitykit_photos_library_trackback_link( $link, $post_id ) {
	if ( ! isset( $GLOBALS['wp_query'] ) || ! get_query_var( 'tb' ) || communitykit_photos_library_can_see( (int) $post_id ) ) {
		return $link;
	}

	return home_url( '/?attachment_id=' . (int) $post_id );
}
