<?php
/**
 * Photo safety: what a post shows of its photos while no plugin runs Photos.
 *
 * The photos are still there, but nobody can say who may see them: so their
 * place is taken by one line, the same for every viewer, and no page gives
 * the address of a picture. That includes the links to a photo that Photos
 * 1.0 and BuddyBoss Media wrote into the text of a post; they are left out
 * where the text is shown. The stored text is never changed.
 *
 * Loaded with BuddyPress, except while another plugin runs Photos
 * (CommunityKit_Plugin::load_buddypress_modules()).
 *
 * @package CommunityKit
 * @since 2.0.0 (the links since 1.4.1, in photos/photos-common.php)
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The links to photos in the stored text of old posts. Before BuddyPress
// shortens a text (priority 5), which can cut a link in two.
add_filter( 'bp_get_activity_content_body', 'communitykit_photos_hide_content_links', 0, 2 );
add_filter( 'bp_get_activity_feed_item_description', 'communitykit_photos_hide_content_links', 0 );
add_filter( 'bp_get_activity_content', 'communitykit_photos_hide_comment_links', 0 );
add_filter( 'bp_get_activity_parent_content', 'communitykit_photos_hide_parent_links', 0 );
add_filter( 'bp_rest_activity_prepare_value', 'communitykit_photos_hide_rest_links', 10, 3 );
add_filter( 'bp_rest_members_prepare_value', 'communitykit_photos_hide_rest_update_links' );
add_filter( 'communitykit_edit_activity_html', 'communitykit_photos_hide_content_links', 10, 2 );

// A post whose photos are not shown may still be saved without text.
add_filter( 'communitykit_edit_activity_holds_content', 'communitykit_photos_holds_content', 10, 2 );

// The line. On a site that never had a photo, no hook: Nouveau prints an
// empty box under every entry while something hooks the entry's content.
if ( communitykit_photos_library_active() ) {
	add_action( 'bp_activity_entry_content', 'communitykit_photos_print_not_shown', 8 );
	add_filter( 'bp_activity_comment_content', 'communitykit_photos_comment_not_shown', 20, 2 );
}

/*
 * ---------------------------------------------------------------------------
 * The photos of a post
 * ---------------------------------------------------------------------------
 */

/**
 * The images of a post or reply: those of its rows in the photos table, and
 * the one Photos 1.0, BuddyBoss 3.x or BuddyBoss Media stored with it.
 *
 * In an activity loop the first call reads all its posts and replies at
 * once; the answers are kept for the request.
 *
 * @since 1.4.1
 * @since 2.0.0 Ids only: nobody is shown one.
 *
 * @param int $activity_id Activity id.
 * @return int[] Attachment ids.
 */
function communitykit_photos_post_images( $activity_id ) {
	global $wpdb, $activities_template;

	$activity_id = (int) $activity_id;
	$cache       = &communitykit_photos_post_images_cache();
	if ( $activity_id <= 0 ) {
		return array();
	}
	if ( isset( $cache[ $activity_id ] ) ) {
		return $cache[ $activity_id ];
	}

	$ids   = array( $activity_id );
	$items = isset( $activities_template->activities ) && is_array( $activities_template->activities ) ? $activities_template->activities : array();
	while ( $items ) {
		$item = array_pop( $items );
		if ( is_object( $item ) && ! empty( $item->id ) ) {
			$ids[] = (int) $item->id;
			$items = array_merge( $items, empty( $item->children ) ? array() : array_values( (array) $item->children ) );
		}
	}
	$ids    = array_values( array_diff( array_unique( $ids ), array_keys( $cache ) ) );
	$images = array_fill_keys( $ids, array() );

	if ( communitykit_photos_library_has_table() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The photos table; kept for the request. One %d per post.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT activity_id, attachment_id FROM %i WHERE activity_id IN ( ' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )', array_merge( array( communitykit_photos_library_table() ), $ids ) ) );
		foreach ( $rows as $row ) {
			$images[ (int) $row->activity_id ][] = (int) $row->attachment_id;
		}
	}

	bp_activity_update_meta_cache( $ids );
	foreach ( $ids as $id ) {
		foreach ( array( 'mediakit_bp_photo_id', 'buddy_classic_pics_aid', 'buddyboss_pics_aid', 'bboss_pics_aid', 'buddyboss_media_aid' ) as $key ) {
			// One id, or BuddyBoss Media's list of them.
			foreach ( (array) bp_activity_get_meta( $id, $key ) as $attachment_id ) {
				$images[ $id ][] = is_scalar( $attachment_id ) ? (int) $attachment_id : 0;
			}
		}
		$images[ $id ] = array_values( array_unique( array_filter( $images[ $id ] ) ) );
	}

	// For their addresses (communitykit_photos_remove_image_links()).
	_prime_post_caches( array_values( array_unique( array_merge( array(), ...array_values( $images ) ) ) ), false, true );

	$cache = $images + $cache;

	return $cache[ $activity_id ];
}

/**
 * The request cache of communitykit_photos_post_images().
 *
 * @since 1.4.1
 * @access private
 *
 * @return array<int, int[]>
 */
function &communitykit_photos_post_images_cache() {
	static $cache = array();

	return $cache;
}

/**
 * Whether BuddyBoss Media runs and shows this post's photos itself.
 *
 * @since 2.0.0
 * @access private
 *
 * @param int $activity_id Activity id.
 * @return bool
 */
function communitykit_photos_shown_by_media( $activity_id ) {
	if ( ! defined( 'BUDDYBOSS_MEDIA_PLUGIN_VERSION' ) ) {
		return false;
	}

	foreach ( array( 'buddyboss_media_aid', 'buddyboss_pics_aid', 'bboss_pics_aid' ) as $key ) {
		if ( bp_activity_get_meta( $activity_id, $key ) ) {
			return true;
		}
	}

	return false;
}

/*
 * ---------------------------------------------------------------------------
 * The line
 * ---------------------------------------------------------------------------
 */

/**
 * The line in the place of a post's photos, or '' for a post without any.
 *
 * @since 2.0.0
 *
 * @param int $activity_id Activity id.
 * @return string HTML.
 */
function communitykit_photos_not_shown_html( $activity_id ) {
	$images = communitykit_photos_post_images( $activity_id );
	if ( ! $images || communitykit_photos_shown_by_media( (int) $activity_id ) ) {
		return '';
	}

	return '<p class="communitykit-photos-not-shown">' . esc_html__( 'Photos in this post are not shown at the moment.', 'communitykit-for-buddypress' ) . '</p>';
}

/**
 * Prints the line under a post's text. Also for a post without text and for
 * the original inside a shared post.
 *
 * @since 2.0.0
 * @access private
 */
function communitykit_photos_print_not_shown() {
	global $activities_template;

	echo wp_kses( communitykit_photos_not_shown_html( (int) ( $activities_template->activity->id ?? 0 ) ), communitykit_allowed_html() );
}

/**
 * Adds the line to a reply. The filter also runs when a reply is saved
 * (context "new"): then nothing is added.
 *
 * @since 2.0.0
 * @access private
 *
 * @param mixed  $content Text.
 * @param string $context "get" when it is shown.
 * @return mixed
 */
function communitykit_photos_comment_not_shown( $content, $context = '' ) {
	global $activities_template;

	$id = (int) ( $activities_template->activity->current_comment->id ?? 0 );

	return 'get' === $context && is_string( $content ) && $id > 0 ? $content . communitykit_photos_not_shown_html( $id ) : $content;
}

/**
 * Edit Activity: a post with photos is not empty without text.
 *
 * @since 2.0.0
 * @access private
 *
 * @param bool   $holds    Whether it holds something besides the text.
 * @param object $activity Activity item.
 * @return bool
 */
function communitykit_photos_holds_content( $holds, $activity ) {
	return $holds || array() !== communitykit_photos_post_images( (int) $activity->id );
}

/*
 * ---------------------------------------------------------------------------
 * Links to photos in a text
 * ---------------------------------------------------------------------------
 */

/**
 * Leaves the links to photos out of a text that is about to be shown. Photos
 * 1.0 and BuddyBoss Media put a link to the photo in the post's own text, for
 * when their plugin is off; the photo may be in a private album since. The
 * stored text is not changed.
 *
 * @since 1.4.1
 * @since 2.0.0 For everyone, whoever may see the photo.
 *
 * @param mixed $content     Text (a string).
 * @param int   $activity_id The post or reply; 0 when it is not known: then the photos are found by their address.
 * @return mixed
 */
function communitykit_photos_hide_links( $content, $activity_id = 0 ) {
	if ( ! is_string( $content ) || ! preg_match( '#<a\s[^>]*(\.(jpe?g|png|gif|webp|avif|heic)\b|buddyboss-media-photo-link|photos-picture-link)#i', $content ) ) {
		return $content;
	}

	if ( $activity_id > 0 ) {
		$hidden = communitykit_photos_post_images( $activity_id );
	} else {
		$hidden = communitykit_photos_library_active() ? communitykit_photos_library_ids_in( stripslashes( $content ) ) : array();
	}

	// Their own links go by their class too, whatever became of the image.
	// BuddyBoss Media, while it runs, shows its photos by them.
	return communitykit_photos_remove_image_links( $content, $hidden, ! defined( 'BUDDYBOSS_MEDIA_PLUGIN_VERSION' ) );
}

/**
 * A post's text: in the stream, its feed, a shared post, the REST API, the
 * edit box.
 *
 * @since 1.4.1
 * @access private
 *
 * @param mixed $content  Text.
 * @param mixed $activity Activity item, when it is passed.
 * @return mixed
 */
function communitykit_photos_hide_content_links( $content, $activity = null ) {
	global $activities_template;

	$activity = is_object( $activity ) ? $activity : ( $activities_template->activity ?? null );

	return communitykit_photos_hide_links( $content, (int) ( $activity->id ?? 0 ) );
}

/**
 * A reply's text, and a member's latest update (then without a post).
 *
 * @since 1.4.1
 * @access private
 *
 * @param mixed $content Text.
 * @return mixed
 */
function communitykit_photos_hide_comment_links( $content ) {
	global $activities_template;

	return communitykit_photos_hide_links( $content, (int) ( $activities_template->activity->current_comment->id ?? 0 ) );
}

/**
 * The text of the post a reply answers ("In reply to").
 *
 * @since 2.0.0
 * @access private
 *
 * @param mixed $content Text.
 * @return mixed
 */
function communitykit_photos_hide_parent_links( $content ) {
	global $activities_template;

	return communitykit_photos_hide_links( $content, (int) ( $activities_template->activity->item_id ?? 0 ) );
}

/**
 * The stored text ("raw") that BuddyPress's REST API gives besides the
 * rendered one, of a post or reply.
 *
 * @since 1.4.1
 * @access private
 *
 * @param WP_REST_Response $response Answer.
 * @param WP_REST_Request  $request  Request.
 * @param object           $activity Activity item.
 * @return WP_REST_Response
 */
function communitykit_photos_hide_rest_links( $response, $request, $activity ) {
	$data = $response->get_data();
	if ( isset( $data['content']['raw'] ) ) {
		$data['content']['raw'] = communitykit_photos_hide_links( $data['content']['raw'], (int) $activity->id );
		$response->set_data( $data );
	}

	return $response;
}

/**
 * The same for a member's latest update.
 *
 * @since 1.4.1
 * @access private
 *
 * @param WP_REST_Response $response Answer.
 * @return WP_REST_Response
 */
function communitykit_photos_hide_rest_update_links( $response ) {
	$data = $response->get_data();
	if ( isset( $data['latest_update']['raw'] ) ) {
		$data['latest_update']['raw'] = communitykit_photos_hide_links( $data['latest_update']['raw'] );
		$response->set_data( $data );
	}

	return $response;
}

/**
 * Removes the links to images (any size) from HTML.
 *
 * @since 1.4.1 (the code since 1.1.0, in communitykit_photos_strip_photo_links())
 * @access private
 *
 * @param string   $content        HTML.
 * @param int[]    $attachment_ids Images whose links go.
 * @param bool     $by_class       Also links with the class buddyboss-media-photo-link or photos-picture-link, whatever the image.
 * @param string[] $addresses      Addresses of more images, which may be deleted already.
 * @return string
 */
function communitykit_photos_remove_image_links( $content, $attachment_ids, $by_class = false, $addresses = array() ) {
	if ( false === stripos( $content, '<a' ) ) {
		return $content;
	}

	// The path of each image without its extension and the suffixes
	// WordPress adds to big or rotated originals: "/wp-content/uploads/2026/12/photo".
	$stems = array();
	foreach ( array_unique( array_filter( array_map( 'intval', $attachment_ids ) ) ) as $attachment_id ) {
		$addresses[] = (string) wp_get_attachment_url( $attachment_id );
	}
	foreach ( $addresses as $address ) {
		$path = '' !== $address ? (string) wp_parse_url( $address, PHP_URL_PATH ) : '';
		if ( '' !== $path ) {
			$stems[] = preg_replace( '/(-scaled|-rotated)?\.[a-z0-9]+$/i', '', $path );
		}
	}

	// The text may still carry the slashes BuddyPress strips later (priority
	// 5): href=\"...\" is matched too.
	$stripped = preg_replace_callback(
		'#<a\s[^>]*>.*?</a>#is',
		function ( $link ) use ( $stems, $by_class ) {
			if ( $by_class && preg_match( '/\sclass\s*=\s*\\\\?(["\'])[^"\']*\b(buddyboss-media-photo-link|photos-picture-link)\b/i', $link[0] ) ) {
				return '';
			}

			if ( $stems && preg_match( '/\shref\s*=\s*\\\\?(["\'])(.*?)\\\\?\1/is', $link[0], $href ) ) {
				// Matched by the image's path anywhere in the address: the
				// post form's slashes made kses store 1.0's links mangled,
				// e.g. href="8881/wp-content/uploads/2026/12/photo-501x376.jpg\&quot;".
				$address = html_entity_decode( $href[2], ENT_QUOTES );
				foreach ( $stems as $stem ) {
					$at = strpos( $address, $stem );
					if ( false !== $at && preg_match( '/^(-scaled|-rotated)?(-\d+x\d+)?\.(jpe?g|png|gif|webp|avif|heic)([?#][^"\'\s]*)?[\\\\"\'\s]*$/i', substr( $address, $at + strlen( $stem ) ) ) ) {
						return '';
					}
				}
			}

			return $link[0];
		},
		$content
	);

	return null === $stripped ? $content : $stripped;
}
