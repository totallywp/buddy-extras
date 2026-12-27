<?php
/**
 * Post Audience: the photos of a post keep to who may see the post
 * (docs/features/audience.md, "Photos").
 *
 * A photo is seen when its album (and group, or forum) allows it, as Photos
 * decides, and also the post it was posted in: a reply's photo follows the
 * reply's post. The uploader and moderators always see it. Forum photos and
 * photos without a post stay as Photos has them.
 *
 * Only through the filters of the plugin that runs Photos and the visibility
 * layer's functions: nothing here calls a function of Photos. Loaded with the rest
 * of the enforcement: while the module is on or limited posts exist. Every
 * callback also answers unchanged while audiences don't count.
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mediakit_bp_photos_privacy_sql', 'communitykit_audience_photos_sql', 20, 3 );
add_filter( 'mediakit_bp_photos_viewer_can_see', 'communitykit_audience_photos_can_see', 20, 3 );
add_filter( 'mediakit_bp_photos_tag_user_can_see', 'communitykit_audience_photos_tag_can_see', 20, 3 );
add_filter( 'mediakit_bp_photos_display_tags', 'communitykit_audience_photos_display_tags', 20, 2 );
add_action( 'communitykit_activity_audience_changed', 'communitykit_audience_photos_changed', 10, 3 );

/**
 * The post rule of photos as SQL, for a column holding the photo's post: a
 * photo is left out when its post is there and the viewer may not see it (a
 * reply: its post). So a photo without a post (0, a forum photo), or whose
 * post no longer exists, stays as Photos decides. The uploader is let
 * through by the caller.
 *
 * Asked this way round it costs one lookup by key per photo, which ends at
 * the post's level when that is everyone: on a site without limited posts
 * next to nothing.
 *
 * @since 1.6.0
 *
 * @param string   $column    Qualified column of a post id (alias.activity_id); never user input.
 * @param int|null $viewer_id User id, 0 for a visitor, null for the current user.
 * @return string Prepared SQL, or '' when nothing is left out (moderators, or audiences don't count).
 */
function communitykit_audience_photos_post_sql( $column, $viewer_id = null ) {
	global $wpdb;

	$rule = communitykit_activity_audience_sql( 'bcx_ph', $viewer_id );
	if ( '( 1 = 1 )' === $rule ) {
		return '';
	}
	if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*\.[A-Za-z_][A-Za-z0-9_]*$/', $column ) ) {
		return '( 1 = 0 )';
	}

	// COALESCE: a rule that can't tell (NULL) shows nothing.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $column is validated above; $rule is prepared by the visibility layer.
	return $wpdb->prepare( "( {$column} = 0 OR NOT EXISTS ( SELECT 1 FROM %i bcx_ph WHERE bcx_ph.id = {$column} AND NOT COALESCE( ", CommunityKit_Activity_Audience_Column::table() ) . $rule . ', 0 ) ) )';
}

/**
 * Adds the post rule to the WHERE fragment of photo listings and counts.
 * Albums are not changed: an album is seen by its own rule, and only its
 * photos depend on their posts.
 *
 * @since 1.6.0
 *
 * @param string               $sql       WHERE fragment.
 * @param int                  $viewer_id User id (0 = logged out).
 * @param array<string, mixed> $args      Type and alias.
 * @return string
 */
function communitykit_audience_photos_sql( $sql, $viewer_id, $args ) {
	global $wpdb;

	if ( 'photo' !== ( $args['type'] ?? 'photo' ) || ! communitykit_activity_audience_enforced() ) {
		return $sql;
	}

	$alias = isset( $args['alias'] ) ? (string) $args['alias'] : 'p';
	if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', $alias ) || 'bcx_ph' === $alias ) {
		return '( 1 = 0 )';
	}

	$post = communitykit_audience_photos_post_sql( "{$alias}.activity_id", (int) $viewer_id );
	if ( '' === $post ) {
		return $sql;
	}

	if ( (int) $viewer_id > 0 ) {
		$post = $wpdb->prepare( "( {$alias}.user_id = %d OR {$post} )", (int) $viewer_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $alias is validated; $post is prepared.
	}

	return "( {$sql} AND {$post} )";
}

/**
 * The same rule for one photo.
 *
 * @since 1.6.0
 *
 * @param bool   $can_see   Whether the viewer may see it so far.
 * @param object $item      Photo (an object with `activity_id` and `user_id`, of whatever plugin holds the photos) or album.
 * @param int    $viewer_id User id (0 = logged out).
 * @return bool
 */
function communitykit_audience_photos_can_see( $can_see, $item, $viewer_id ) {
	// By its properties, not its class: the photos may be another plugin's.
	// An album has no post of its own.
	if ( ! $can_see || ! isset( $item->activity_id, $item->user_id ) || (int) $item->activity_id <= 0 || ! communitykit_activity_audience_enforced() ) {
		return $can_see;
	}

	$viewer_id = (int) $viewer_id;
	if ( $viewer_id > 0 && (int) $item->user_id === $viewer_id ) {
		return true;
	}
	if ( ! CommunityKit_Activity_Audience_Column::row( (int) $item->activity_id ) ) {
		// A post that is gone: Photos decides, as in SQL.
		return true;
	}

	return communitykit_user_can_see_activity( (int) $item->activity_id, $viewer_id );
}

/**
 * Whether a member may see a photo post, for tagging: also its audience. A
 * tag never gives the right to see.
 *
 * @since 1.6.0
 *
 * @param bool        $can      Whether they may so far.
 * @param object|null $activity Activity item.
 * @param int         $user_id  Member id.
 * @return bool
 */
function communitykit_audience_photos_tag_can_see( $can, $activity, $user_id ) {
	if ( ! $can || ! is_object( $activity ) || empty( $activity->id ) ) {
		return $can;
	}

	return communitykit_user_can_see_activity( (int) $activity->id, (int) $user_id );
}

/**
 * Leaves out the tags of members who may not see the post: they stay
 * stored, and show again when the post is for them again.
 *
 * @since 1.6.0
 *
 * @param int[] $tags        Tagged members.
 * @param int   $activity_id Post.
 * @return int[]
 */
function communitykit_audience_photos_display_tags( $tags, $activity_id ) {
	if ( ! $tags || ! communitykit_activity_audience_enforced() || 'public' === communitykit_get_activity_audience( (int) $activity_id ) ) {
		return $tags;
	}

	return array_values(
		array_filter(
			(array) $tags,
			static function ( $member_id ) use ( $activity_id ) {
				return communitykit_user_can_see_activity( (int) $activity_id, (int) $member_id );
			}
		)
	);
}

/**
 * When a post's audience changed: the unread tag notices of members who
 * can no longer see it are deleted (a read one stays, and its link leads to
 * the check). They are not sent again when it widens; the tag shows again.
 *
 * @since 1.6.0
 *
 * @param int    $activity_id Post.
 * @param string $level       New level.
 * @param string $old         Old level.
 */
function communitykit_audience_photos_changed( $activity_id, $level, $old ) {
	unset( $old );
	if ( 'public' === $level || ! bp_is_active( 'notifications' ) ) {
		return;
	}

	/**
	 * Filters the members tagged in a post, for the tag notices to take
	 * back when its audience got smaller. The plugin that runs Photos
	 * holds the tags and answers here.
	 *
	 * @since 1.6.0
	 *
	 * @param int[] $member_ids  Tagged members.
	 * @param int   $activity_id Post.
	 */
	$tagged = (array) apply_filters( 'communitykit_audience_photos_tagged', array(), (int) $activity_id );

	foreach ( array_filter( array_map( 'intval', $tagged ) ) as $member_id ) {
		if ( communitykit_user_can_see_activity( (int) $activity_id, (int) $member_id ) ) {
			continue;
		}

		// Stored names of the tag notification.
		BP_Notifications_Notification::delete(
			array(
				'user_id'          => (int) $member_id,
				'item_id'          => (int) $activity_id,
				'component_name'   => 'mediakit_bp_photos',
				'component_action' => 'mediakit_bp_photo_tagged',
				'is_new'           => 1,
			)
		);
	}
}
