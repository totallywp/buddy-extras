<?php
/**
 * Post Audience: the level of what is being saved (docs/features/audience.md,
 * "Saving"). One place reads a member's choice, for every way a post is made.
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The activity meta of a post written on another member's profile: that
 * member. BuddyPress only has the mention in the text.
 */
const COMMUNITYKIT_AUDIENCE_WALL_META = 'communitykit_audience_wall';

/**
 * The member whose profile a new post is written on (their Wall), or 0.
 *
 * @since 1.6.0
 *
 * @param BP_Activity_Activity $activity Post about to be saved.
 * @return int
 */
function communitykit_audience_wall_of( $activity ) {
	$displayed = 'groups' === $activity->component ? 0 : (int) bp_displayed_user_id();

	return (int) $activity->user_id === $displayed ? 0 : $displayed;
}

/**
 * The level the request of the REST API asks for, kept until BuddyPress
 * saves the post (its fields are only written after that, when the mentions
 * have gone out).
 *
 * @since 1.6.0
 * @access private
 *
 * @param string|null|false $set New value, null for none; false to read.
 * @return string|null
 */
function communitykit_audience_rest_choice( $set = false ) {
	static $choice = null;
	if ( false !== $set ) {
		$choice = $set;
	}

	return $choice;
}

/**
 * The level asked for by whoever makes a new post: the field
 * `communitykit_audience` of a member's posting form, or the site's default
 * for a form without it. Null for anything that is not a member posting an
 * update of their own (imports, WP-CLI, other plugins' code, shares, blog
 * posts, forum posts): that stays for everyone.
 *
 * Every posting form of both template packs, of Buddy Classic and the one
 * without JavaScript sends the nonce tested here, whatever else it posts
 * (photos, a poll, a GIF).
 *
 * @since 1.6.0
 *
 * @param BP_Activity_Activity $activity Post about to be saved.
 * @return string|null
 */
function communitykit_audience_requested( $activity ) {
	if ( 'activity_update' !== $activity->type || ! in_array( $activity->component, array( 'activity', 'groups' ), true ) ) {
		return null;
	}
	if ( ! is_user_logged_in() || get_current_user_id() !== (int) $activity->user_id ) {
		return null;
	}
	if ( null !== communitykit_audience_rest_choice() ) {
		return communitykit_audience_rest_choice();
	}
	if ( ! isset( $_POST['_wpnonce_post_update'] ) || ! is_string( $_POST['_wpnonce_post_update'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce_post_update'] ) ), 'post_update' ) ) {
		return null;
	}

	if ( isset( $_POST['communitykit_audience'] ) ) {
		// Also with the module off (a form that was still open): what the
		// member chose is never made wider.
		return is_string( $_POST['communitykit_audience'] ) ? sanitize_key( wp_unslash( $_POST['communitykit_audience'] ) ) : 'onlyme';
	}

	return communitykit_is_module_active( 'audience' ) ? (string) communitykit_get_settings()['audience_default'] : null;
}

/**
 * What before_save decided, for after_save: the level of the activity that
 * is being saved. Keyed by the object, since saving one can save another.
 *
 * @since 1.6.0
 * @access private
 *
 * @param object                          $activity Activity object.
 * @param array<string, mixed>|null|false $set      New value, null to forget; false to read.
 * @return array<string, mixed>|null
 */
function communitykit_audience_pending( $activity, $set = false ) {
	static $pending = array();

	$key = spl_object_hash( $activity );
	if ( null === $set ) {
		unset( $pending[ $key ] );
	} elseif ( false !== $set ) {
		$pending[ $key ] = $set;
	}

	return isset( $pending[ $key ] ) ? $pending[ $key ] : null;
}

/**
 * Decides the level before BuddyPress writes the row, and closes a limited
 * post at once through hide_sitewide. Late (90), when other code has settled
 * what the activity is.
 *
 * @since 1.6.0
 *
 * @param BP_Activity_Activity $activity Activity about to be saved.
 */
function communitykit_audience_before_save( $activity ) {
	// An object saved before, or another one that got its place in memory.
	communitykit_audience_pending( $activity, null );

	if ( 'activity_comment' === $activity->type ) {
		communitykit_audience_before_save_reply( $activity );
		return;
	}
	if ( ! empty( $activity->id ) ) {
		communitykit_audience_before_save_existing( $activity );
		return;
	}

	$asked = communitykit_audience_requested( $activity );
	if ( null === $asked ) {
		return;
	}

	$wall  = communitykit_audience_wall_of( $activity );
	$level = communitykit_activity_audience_fit(
		$asked,
		communitykit_activity_audience_levels(
			array(
				'user_id'      => (int) $activity->user_id,
				'group_id'     => 'groups' === $activity->component ? (int) $activity->item_id : 0,
				'wall_user_id' => $wall,
			)
		)
	);

	communitykit_audience_hold( $activity, $level, array( 'wall' => $wall ) );
}

/**
 * Gives the object its level and, when limited, hide_sitewide = 1, and
 * remembers what after_save has to write.
 *
 * @since 1.6.0
 * @access private
 *
 * @param BP_Activity_Activity $activity Activity.
 * @param string               $level    Level.
 * @param array<string, mixed> $more     Optional. wall, old (the level before), written (for a reply).
 */
function communitykit_audience_hold( $activity, $level, $more = array() ) {
	$limited = 'public' !== $level;
	if ( $limited ) {
		// Before the row exists, so no request can load it without the checks.
		communitykit_activity_audience_update_state( array( 'limited' => true ) );
	}

	communitykit_audience_pending(
		$activity,
		array_merge(
			array(
				'level'    => $level,
				'old'      => 'public',
				'hidden'   => ! empty( $activity->hide_sitewide ),
				'wall'     => 0,
				'existing' => false,
			),
			$more
		)
	);

	if ( $limited ) {
		$activity->hide_sitewide = 1;
	}
	if ( property_exists( 'BP_Activity_Activity', 'privacy' ) ) {
		// BuddyPress keeps the level itself (#9327): it writes the object's.
		$activity->privacy = $level; // @phpstan-ignore property.notFound (a later BuddyPress)
	}
}

/**
 * A reply has the level of its post, and is refused when its author may not
 * see that post (the REST API and other code do not ask).
 *
 * @since 1.6.0
 * @access private
 *
 * @param BP_Activity_Activity $activity Reply about to be saved.
 */
function communitykit_audience_before_save_reply( $activity ) {
	$post = CommunityKit_Activity_Audience_Column::row( (int) $activity->item_id );
	if ( ! $post ) {
		return;
	}

	if ( empty( $activity->id ) && ! communitykit_user_can_see_activity( $post, (int) $activity->user_id ) ) {
		if ( 'wp_error' === $activity->error_type ) {
			$activity->errors->add( 'communitykit_audience_reply', __( 'Your reply could not be posted.', 'communitykit-for-buddypress' ) );
		} else {
			// The way to stop BuddyPress's save() without an error object.
			$activity->component = '';
		}

		return;
	}

	if ( ! empty( $activity->id ) && communitykit_activity_is_waiting( (int) $activity->id ) ) {
		// It waits for a moderator: saving it again never gives it its post's level.
		$activity->hide_sitewide = 1;
		return;
	}

	$level = CommunityKit_Activity_Audience_Column::level( $post );
	if ( 'public' !== $level ) {
		communitykit_audience_hold( $activity, $level, array( 'written' => empty( $activity->id ) ? $level : '' ) );
	}
}

/**
 * Saving a limited post again (an edit, other code, the `hidden` of the REST
 * API) keeps it as limited as it was; moving it to another place never makes
 * it wider.
 *
 * @since 1.6.0
 * @access private
 *
 * @param BP_Activity_Activity $activity Post about to be saved.
 */
function communitykit_audience_before_save_existing( $activity ) {
	$row = CommunityKit_Activity_Audience_Column::row( (int) $activity->id );
	if ( ! $row ) {
		return;
	}

	$old   = CommunityKit_Activity_Audience_Column::level( $row );
	$level = $old;
	$moved = 'activity_update' === $row->type && ( $row->component !== $activity->component || ( 'groups' === $row->component && (int) $row->item_id !== (int) $activity->item_id ) );
	if ( $moved && ( 'grouponly' === $old || communitykit_activity_audience_in_closed_group( $row ) ) ) {
		// It was for members of the group it leaves, and nobody in the new
		// place is one of them for certain: only its author is left.
		$level = 'onlyme';
	}

	if ( 'public' !== $level ) {
		communitykit_audience_hold(
			$activity,
			$level,
			array(
				'old'      => $old,
				'hidden'   => false,
				'existing' => true,
			)
		);
	}
}

/**
 * Writes the level right after BuddyPress wrote the row: at priority 1, so
 * before mentions are told (10) and before any other module looks.
 *
 * @since 1.6.0
 *
 * @param BP_Activity_Activity $activity Saved activity.
 */
function communitykit_audience_after_save( $activity ) {
	$pending = communitykit_audience_pending( $activity );
	communitykit_audience_pending( $activity, null );
	if ( null === $pending || empty( $activity->id ) ) {
		return;
	}

	$id      = (int) $activity->id;
	$limited = 'public' !== $pending['level'];
	if ( $pending['wall'] > 0 ) {
		bp_activity_update_meta( $id, COMMUNITYKIT_AUDIENCE_WALL_META, (int) $pending['wall'] );
	}
	if ( ! $limited ) {
		return;
	}

	if ( ! empty( $pending['existing'] ) ) {
		$row = CommunityKit_Activity_Audience_Column::row( $id );
		if ( $row && $pending['old'] !== $pending['level'] ) {
			// Moved: a change like any other, with its replies and copies.
			if ( 'public' === $pending['old'] ) {
				$row->hide_sitewide = 0;
			}
			communitykit_activity_audience_write( $row, $pending['level'] );
		}
		return;
	}

	// When this fails the row stays hidden (hide_sitewide = 1) and nobody but
	// its author meets it in a stream.
	communitykit_activity_audience_storage()->set( $id, $pending['level'] );

	if ( 'activity_comment' === $activity->type ) {
		if ( ! empty( $pending['written'] ) ) {
			bp_activity_update_meta( $id, COMMUNITYKIT_AUDIENCE_WRITTEN_META, $pending['written'] );
		}
		return;
	}

	if ( $pending['hidden'] ) {
		bp_activity_update_meta( $id, COMMUNITYKIT_AUDIENCE_HIDDEN_META, '1' );
	}

	/** This action is documented in includes/audience/audience-change.php */
	do_action( 'communitykit_activity_audience_changed', $id, $pending['level'], 'public' );
}
