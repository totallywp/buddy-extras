<?php
/**
 * The Wall: posting on friends' profiles, the News Feed and likes.
 *
 * Moved from the Buddy Classic theme (inc/wall/wall-loader.php), where it came
 * from BuddyBoss 3.x. Loaded only when the Wall is on and its requirements are
 * met (see buddy_extras_is_module_active()).
 *
 * @package Buddy_Extras
 * @since 1.0.0
 * @credits Brajesh Singh for his tutorial on in-profile posting ("Post in Wire").
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activity meta key of the "X wrote on Y's Wall" action. Stored name kept from
 * Buddy Classic 1.0.0; the migration copies BuddyBoss 3.x's buddyboss_wall_action.
 */
const BUDDY_EXTRAS_WALL_ACTION_META = 'buddy_classic_wall_action';

add_action( 'bp_before_activity_comment', 'buddy_extras_wall_likes' );
add_action( 'bp_before_activity_entry_comments', 'buddy_extras_wall_likes_without_comments' );
add_action( 'wp_enqueue_scripts', 'buddy_extras_wall_likes_style' );
add_filter( 'bp_get_activity_action', 'buddy_extras_wall_read_filter' );
add_action( 'bp_activity_after_save', 'buddy_extras_wall_input_filter' );
add_filter( 'bp_ajax_querystring', 'buddy_extras_wall_qs_filter', 111 );
add_filter( 'bp_activity_multiple_at_mentions_notification', 'buddy_extras_wall_format_mention_notification', 10, 5 );
add_filter( 'bp_activity_single_at_mentions_notification', 'buddy_extras_wall_format_mention_notification', 10, 5 );
add_action( 'bp_activity_screen_my_activity', 'buddy_extras_wall_reset_my_new_mentions' );
add_action( 'bp_before_member_activity_post_form', 'buddy_extras_wall_fallback_post_form' );
add_action( 'after_setup_theme', 'buddy_extras_wall_replace_ajax_handlers', 9999 );

/**
 * URL of a member's activity page (their Wall), optionally with a sub page.
 *
 * @since 1.0.0
 *
 * @param int    $user_id Member id.
 * @param string $sub     Sub page slug, e.g. news-feed.
 * @return string
 */
function buddy_extras_wall_url( $user_id, $sub = '' ) {
	$chunks = array( bp_get_activity_slug() );

	if ( '' !== $sub ) {
		$chunks[] = $sub;
	}

	return bp_members_get_user_url( (int) $user_id, bp_members_get_path_chunks( $chunks ) );
}

/**
 * Link to a member's profile, with their display name.
 *
 * @since 1.0.0
 *
 * @param int    $user_id Member id.
 * @param string $suffix  Text after the name, inside the link (e.g. "'s").
 * @return string HTML.
 */
function buddy_extras_wall_user_link( $user_id, $suffix = '' ) {
	return '<a href="' . esc_url( bp_members_get_user_url( (int) $user_id ) ) . '">' . esc_html( bp_core_get_user_displayname( (int) $user_id ) . $suffix ) . '</a>';
}

/**
 * Sends @mention notifications to the member's Wall.
 *
 * @since 1.0.0
 *
 * @param string|array $notification    Notification text or array.
 * @param string       $at_mention_link Link to the Mentions screen.
 * @param int          $total_items     Number of mentions.
 * @param int          $activity_id     Activity id.
 * @param int          $poster_user_id  Who mentioned the member.
 * @return string|array
 */
function buddy_extras_wall_format_mention_notification( $notification, $at_mention_link, $total_items, $activity_id, $poster_user_id ) {
	$activity_link = buddy_extras_wall_url( bp_loggedin_user_id() );
	/* translators: %s: member username */
	$title = sprintf( __( '@%s Mentions', 'buddy-extras' ), bp_get_loggedin_user_username() );

	if ( (int) $total_items > 1 ) {
		/* translators: %1$d: number of new mentions */
		$text = sprintf( __( 'You have %1$d new mentions', 'buddy-extras' ), (int) $total_items );
	} else {
		/* translators: %1$s: member name */
		$text = sprintf( __( '%1$s mentioned you', 'buddy-extras' ), bp_core_get_user_displayname( $poster_user_id ) );
	}

	if ( is_array( $notification ) ) {
		$notification['link'] = $activity_link;
	} else {
		$notification = '<a href="' . esc_url( $activity_link ) . '" title="' . esc_attr( $title ) . '">' . esc_html( $text ) . '</a>';
	}

	return $notification;
}

/**
 * Clears the new mentions count when a member views their own Wall, which
 * also lists their mentions.
 *
 * BuddyPress does the same on the Mentions screen with
 * bp_activity_reset_my_new_mentions(), which is only loaded on that screen.
 *
 * @since 1.0.0
 */
function buddy_extras_wall_reset_my_new_mentions() {
	if ( bp_is_my_profile() ) {
		bp_activity_clear_new_mentions( bp_loggedin_user_id() );
	}
}

/**
 * Number of likes of an activity item.
 *
 * Themes call this behind function_exists() to decide whether to print the
 * comments box of an item that has likes but no comments.
 *
 * @since 1.0.0
 *
 * @param int|null $activity_id Activity id; the current loop item if null.
 * @return int
 */
function buddy_extras_wall_has_likes( $activity_id = null ) {
	if ( null === $activity_id ) {
		$activity_id = bp_get_activity_id();
	}

	return (int) bp_activity_get_meta( (int) $activity_id, 'favorite_count' );
}

/**
 * Prints who likes the current activity item, once per item.
 *
 * Hooked to bp_before_activity_comment, so it shows above the comments with
 * any theme; Buddy Classic also calls it where an item has no comments.
 *
 * @since 1.0.0
 */
function buddy_extras_wall_likes() {
	echo wp_kses_post( buddy_extras_wall_get_likes( bp_get_activity_id() ) );
}

/**
 * Prints who likes an item that has no comments, above where its comments
 * would be: BuddyPress's template packs have no comment to print the line
 * before. A theme that places the likes itself (Buddy Classic) does this in
 * its own templates.
 *
 * @since 1.4.0
 */
function buddy_extras_wall_likes_without_comments() {
	if ( buddy_extras_theme_integration() || bp_activity_get_comment_count() ) {
		return;
	}

	$likes = trim( wp_strip_all_tags( buddy_extras_wall_get_likes( bp_get_activity_id() ) ) );

	if ( '' !== $likes ) {
		// Not a paragraph: the template packs space those themselves.
		echo '<div class="activity-like-count buddy-extras-like-count">' . esc_html( $likes ) . '</div>';
	}
}

/**
 * Lines up the likes of an item without comments with where its comments
 * would be, in both of BuddyPress's template packs. Two rules, so they are
 * printed in the page; not for a theme that places the likes itself.
 *
 * @since 1.4.0
 */
function buddy_extras_wall_likes_style() {
	if ( buddy_extras_theme_integration() || ! function_exists( 'is_buddypress' ) || ! is_buddypress() ) {
		return;
	}

	wp_register_style( 'buddy_extras_wall', false, array(), BUDDY_EXTRAS_VERSION );
	wp_enqueue_style( 'buddy_extras_wall' );
	wp_add_inline_style(
		'buddy_extras_wall',
		'#buddypress .buddy-extras-like-count{margin:0 0 10px;margin-inline-start:80px}'
		. '#buddypress.buddypress-wrap .buddy-extras-like-count{margin:1em 5% 10px}'
	);
}

/**
 * HTML for who likes an activity item ("You and 2 other people like this.").
 *
 * Returns an empty string after the first call for an item, and for comments
 * being posted (likes show on the parent item).
 *
 * @since 1.0.0
 *
 * @param int $activity_id Activity id.
 * @return string HTML: an <li>, wrapped in a <ul> when the item has no comments.
 */
function buddy_extras_wall_get_likes( $activity_id ) {
	static $ran = array();

	$activity_id = (int) $activity_id;

	// Likes show on the parent item, not on a comment that is being posted.
	if ( 0 === $activity_id || doing_action( 'wp_ajax_new_activity_comment' ) || isset( $ran[ $activity_id ] ) ) {
		return '';
	}

	$ran[ $activity_id ] = true;

	$count = buddy_extras_wall_has_likes( $activity_id );

	if ( 0 === $count ) {
		return '';
	}

	$subject   = ( 1 === $count ) ? __( 'person', 'buddy-extras' ) : __( 'people', 'buddy-extras' );
	$verb      = ( $count > 1 ) ? __( 'like', 'buddy-extras' ) : __( 'likes', 'buddy-extras' );
	$count_txt = number_format_i18n( $count ) . ' ';

	// "You like this" when the logged-in member likes the item.
	if ( is_user_logged_in() ) {
		$favorites = bp_get_user_meta( bp_loggedin_user_id(), 'bp_favorite_activities', true );

		if ( ! empty( $favorites ) && in_array( $activity_id, array_map( 'intval', (array) $favorites ), true ) ) {
			$count_txt = '';
			$verb      = __( 'like', 'buddy-extras' );

			if ( 1 === $count ) {
				$subject = __( 'You', 'buddy-extras' );
			} else {
				$others = $count - 1;
				/* translators: %s: number of other people who like the item. */
				$subject = sprintf( _n( 'You and %s other person', 'You and %s other people', $others, 'buddy-extras' ), number_format_i18n( $others ) );
			}
		}
	}

	$html = '<li class="activity-like-count">' . esc_html( $count_txt . $subject . ' ' . $verb . ' ' . __( 'this', 'buddy-extras' ) ) . '.</li>';

	// Outside the loop (an AJAX like) the comment count comes from the item itself.
	if ( buddy_extras_get_loop_activity_id() ) {
		$has_comments = (bool) bp_activity_get_comment_count();
	} else {
		$has_comments = false;
		if ( bp_has_activities( 'include=' . $activity_id ) ) {
			while ( bp_activities() ) {
				bp_the_activity();
				$has_comments = (bool) bp_activity_get_comment_count();
			}
		}
	}

	// Without comments there is no list to put the line in.
	$html = $has_comments ? $html : '<ul>' . $html . '</ul>';

	/**
	 * Filters the "who likes this" line of an item (also the `num_likes` of
	 * the like/unlike answers). Return '' to leave it out, e.g. when another
	 * module prints its own summary.
	 *
	 * @since 1.5.0
	 *
	 * @param string $html        HTML: an <li>, wrapped in a <ul> when the item has no comments.
	 * @param int    $activity_id Activity id.
	 * @param int    $count       Number of likes.
	 */
	return (string) apply_filters( 'buddy_extras_wall_likes_html', $html, $activity_id, $count );
}

/**
 * Shows the stored "X wrote on Y's Wall" action of an item.
 *
 * @since 1.0.0
 *
 * @param string $action Activity action HTML.
 * @return string
 */
function buddy_extras_wall_read_filter( $action ) {
	$activity_id = buddy_extras_get_loop_activity_id();

	if ( ! $activity_id ) {
		return $action;
	}

	$wall_action = bp_activity_get_meta( $activity_id, BUDDY_EXTRAS_WALL_ACTION_META );

	if ( $wall_action ) {
		// The stored action is HTML built when the item was saved (also by BuddyBoss
		// 3.x, whose values the migration copied). BuddyPress's own kses filter on
		// this hook runs before this one, so filter it here.
		return wp_kses_post( $wall_action ) . ' <a class="activity-time-since"><span class="time-since">' . esc_html( bp_core_time_since( bp_get_activity_date_recorded() ) ) . '</span></a>';
	}

	return $action;
}

/**
 * Stores the Wall action of a new item: "X wrote on Y's Wall", or the
 * mentions in an update.
 *
 * @since 1.0.0
 *
 * @param BP_Activity_Activity $activity The saved item.
 */
function buddy_extras_wall_input_filter( $activity ) {
	$user_id   = (int) bp_loggedin_user_id();
	$target_id = (int) bp_displayed_user_id();
	$action    = (string) bp_current_action();

	// On an activity page (own profile or a friend's), a target is needed.
	if ( 'just-me' === $action && 0 === $target_id ) {
		return;
	}

	$new_action = false;
	$user_link  = buddy_extras_wall_user_link( $user_id );

	if ( ( 'just-me' === $action && $user_id === $target_id ) || 'forum' === $action ) {
		// An @mention, a status update or a forum post.
		if ( empty( $activity->content ) ) {
			return;
		}

		$uids = array();
		foreach ( (array) bp_activity_find_mentions( $activity->content ) as $mention ) {
			$mentioned_id = bp_is_username_compatibility_mode() ? username_exists( $mention ) : bp_core_get_userid_from_nicename( $mention );

			if ( ! empty( $mentioned_id ) ) {
				$uids[] = (int) $mentioned_id;
			}
		}

		$len             = count( $uids );
		$mentions_action = '';

		// " mentioned @name" or " mentioned 3 people", after the poster's name.
		if ( 1 === $len ) {
			// The name BuddyPress itself uses in @mentions (the username or the
			// profile slug, depending on the site).
			$mentioned_link  = '<a href="' . esc_url( bp_members_get_user_url( $uids[0] ) ) . '">@' . esc_html( (string) bp_activity_get_user_mentionname( $uids[0] ) ) . '</a>';
			$mentions_action = ' ' . esc_html__( 'mentioned', 'buddy-extras' ) . ' ' . $mentioned_link;
		} elseif ( $len > 1 ) {
			$mentions_action = ' ' . esc_html__( 'mentioned', 'buddy-extras' ) . ' ' . $len . ' ' . esc_html__( 'people', 'buddy-extras' );
		}

		if ( 'forum' === $action ) {
			$new_action = str_replace( ' replied to the forum topic', $mentions_action . ' in the forum topic', $activity->action );
		} elseif ( $len > 0 ) {
			$new_action = $user_link . $mentions_action . ' ' . esc_html__( 'in a public message', 'buddy-extras' );
		}
	} elseif ( 'just-me' === $action && $user_id !== $target_id && ( buddy_extras_wall_is_friend( $target_id ) || buddy_extras_current_user_is_admin() ) ) {
		// A post on someone else's Wall. As in the post form, only friends (and
		// site admins) write on a Wall; anyone else's post stays a plain @mention.
		/* translators: 1: link to the poster's profile, 2: link to the profile owner's profile (with "'s"). */
		$new_action = sprintf( esc_html__( '%1$s wrote on %2$s Wall', 'buddy-extras' ), $user_link, buddy_extras_wall_user_link( $target_id, '\'s' ) );
	}

	if ( $new_action ) {
		bp_activity_update_meta( $activity->id, BUDDY_EXTRAS_WALL_ACTION_META, $new_action );
	}
}

/**
 * Filter callback that makes bp_has_activities() return false.
 *
 * @since 1.0.0
 *
 * @return false
 */
function buddy_extras_wall_no_activities() {
	return false;
}

/**
 * Shows the Wall's and News Feed's items on the member activity pages.
 *
 * @since 1.0.0
 *
 * @param string $qs BuddyPress AJAX query string.
 * @return string
 */
function buddy_extras_wall_qs_filter( $qs ) {
	Buddy_Extras_Wall::$ajax_qs = $qs;

	$action = (string) bp_current_action();

	if ( 'just-me' !== $action && 'news-feed' !== $action ) {
		return $qs;
	}

	$page = 1;
	if ( preg_match( '/page=(\d+)/', (string) $qs, $m ) ) {
		$page = (int) $m[1];
	}

	$wall       = buddy_extras_wall();
	$activities = null;

	if ( $wall ) {
		$activities = 'just-me' === $action ? $wall->get_wall_activities( $page ) : $wall->get_feed_activities( $page );
	}

	if ( ! $activities ) {
		add_filter( 'bp_has_activities', 'buddy_extras_wall_no_activities' );
	}

	// A member's own News Feed holds the items of their private and hidden
	// groups, which BuddyPress leaves out unless told to show hidden items.
	// The feed's query only picks such items for the member themselves.
	if ( 'news-feed' === $action && $wall && $wall->feed_shows_hidden() ) {
		return 'include=' . $activities . '&show_hidden=1';
	}

	return 'include=' . $activities;
}

/**
 * Whether the logged-in member and another member are friends.
 *
 * @since 1.0.0
 *
 * @param int|null $user_id Other member; the displayed member if null.
 * @return bool
 */
function buddy_extras_wall_is_friend( $user_id = null ) {
	if ( null === $user_id ) {
		$user_id = bp_displayed_user_id();
	}

	return 'is_friend' === BP_Friends_Friendship::check_is_friend( bp_loggedin_user_id(), (int) $user_id );
}

/**
 * Why the current member may not post to the Wall of the displayed member,
 * '' when they may (or no other member's profile is shown): as for the post
 * form, only friends and site admins write on a Wall.
 *
 * @since 1.7.0
 *
 * @return string Plain text.
 */
function buddy_extras_wall_post_refusal() {
	if ( ! bp_is_user() || bp_is_my_profile() || buddy_extras_wall_is_friend() || buddy_extras_current_user_is_admin() ) {
		return '';
	}

	/* translators: %s: member's name. */
	return sprintf( __( 'You and %s are not friends. Only friends can write on each other\'s Wall.', 'buddy-extras' ), bp_get_displayed_user_fullname() );
}

/**
 * Prints the post form on a friend's Wall when the theme does not.
 *
 * The members/single/activity.php template of bp-legacy shows the form on the
 * member's own profile only; Buddy Classic shows it on every Wall itself.
 *
 * @since 1.0.0
 */
function buddy_extras_wall_fallback_post_form() {
	if ( buddy_extras_theme_integration() || ! is_user_logged_in() || bp_is_my_profile() ) {
		return;
	}

	if ( bp_current_action() && ! bp_is_current_action( 'just-me' ) ) {
		return;
	}

	if ( buddy_extras_wall_is_friend() || buddy_extras_current_user_is_admin() ) {
		bp_get_template_part( 'activity/post-form' );
	}
}

/**
 * Posts an update from the activity form (AJAX "post_update").
 *
 * Follows BuddyPress's bp_legacy_theme_post_update(); the difference is that a
 * post on another member's profile mentions that member, so it shows on their Wall.
 *
 * @since 1.0.0
 * @since 1.7.0 Refuses such a post by a member who is not a friend.
 */
function buddy_extras_wall_post_update() {
	// This handler answers in bp-legacy's format. With another template pack in use
	// (Nouveau answers in JSON) step aside, so BuddyPress's own handler runs.
	if ( 'legacy' !== bp_get_theme_compat_id() ) {
		return;
	}

	if ( ! bp_is_post_request() ) {
		return;
	}

	check_admin_referer( 'post_update', '_wpnonce_post_update' );

	if ( ! is_user_logged_in() ) {
		exit( '-1' );
	}

	if ( empty( $_POST['content'] ) || ! is_string( $_POST['content'] ) ) {
		exit( '-1<div id="message" class="error"><p>' . esc_html__( 'Please enter some content to post.', 'buddy-extras' ) . '</p></div>' );
	}

	// Passed on as BuddyPress's own handler does: BuddyPress filters activity
	// content with kses before saving it and strips the slashes on output.
	$content     = $_POST['content']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised by BuddyPress (bp_activity_filter_kses), like bp_legacy_theme_post_update().
	$object      = isset( $_POST['object'] ) ? sanitize_key( wp_unslash( $_POST['object'] ) ) : '';
	$item_id     = isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : 0;
	$activity_id = false;

	if ( '' === $object && function_exists( 'bp_activity_post_update' ) ) {
		$refusal = buddy_extras_wall_post_refusal();
		if ( '' !== $refusal ) {
			exit( '-1<div id="message" class="error"><p>' . esc_html( $refusal ) . '</p></div>' );
		}
		if ( ! bp_is_my_profile() && bp_is_user() ) {
			$content = '@' . bp_get_displayed_user_username() . ' ' . $content;
		}

		$activity_id = bp_activity_post_update(
			array(
				'content'    => $content,
				'error_type' => 'wp_error',
			)
		);
	} elseif ( 'groups' === $object ) {
		// groups_post_update() checks that the user is a member of the group.
		if ( $item_id && function_exists( 'groups_post_update' ) ) {
			$activity_id = groups_post_update(
				array(
					'content'    => $content,
					'group_id'   => $item_id,
					'error_type' => 'wp_error',
				)
			);
		}
	} else {
		/** This filter is documented in bp-activity/actions/post.php (BuddyPress). */
		$activity_id = apply_filters( 'bp_activity_custom_update', false, $object, $item_id, $content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress hook for custom activity objects.
	}

	if ( is_wp_error( $activity_id ) ) {
		exit( '-1<div id="message" class="error"><p>' . esc_html( $activity_id->get_error_message() ) . '</p></div>' );
	}

	if ( ! $activity_id ) {
		exit( '-1<div id="message" class="error"><p>' . esc_html__( 'There was a problem posting your update, please try again.', 'buddy-extras' ) . '</p></div>' );
	}

	if ( bp_has_activities( 'include=' . (int) $activity_id ) ) {
		while ( bp_activities() ) {
			bp_the_activity();
			bp_get_template_part( 'activity/entry' );
		}
	}

	exit;
}

/**
 * Checks a like/unlike request and returns the activity id.
 *
 * Same checks as BuddyPress's own handlers: a POST from a logged-in user, a
 * valid mark/unmark nonce (the one in the Like link), and an item the user
 * may see. Ends the request with "-1" otherwise.
 *
 * @since 1.0.0
 *
 * @return int Activity id.
 */
function buddy_extras_wall_verify_favorite_request() {
	if ( ! bp_is_post_request() || ! is_user_logged_in() ) {
		exit( '-1' );
	}

	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

	// Either the 'mark' or 'unmark' nonce is accepted, as in BuddyPress.
	if ( ! wp_verify_nonce( $nonce, 'mark_favorite' ) && ! wp_verify_nonce( $nonce, 'unmark_favorite' ) ) {
		exit( '-1' );
	}

	$activity_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$activity    = new BP_Activity_Activity( $activity_id );

	if ( empty( $activity->id ) || ! bp_activity_user_can_read( $activity, bp_loggedin_user_id() ) || ! buddy_extras_user_can_see_activity( $activity ) ) {
		exit( '-1' );
	}

	return (int) $activity->id;
}

/**
 * Likes an item (AJAX "activity_mark_fav"), answering with JSON: the button
 * text, the likes line and the count.
 *
 * @since 1.0.0
 */
function buddy_extras_wall_mark_favorite() {
	$activity_id = buddy_extras_wall_verify_favorite_request();
	$liked       = bp_activity_add_user_favorite( $activity_id );

	wp_send_json(
		array(
			'but_text'   => $liked ? __( 'Unlike', 'buddy-extras' ) : __( 'Like', 'buddy-extras' ),
			'num_likes'  => buddy_extras_wall_get_likes( $activity_id ),
			'like_count' => buddy_extras_wall_has_likes( $activity_id ),
		)
	);
}

/**
 * Unlikes an item (AJAX "activity_mark_unfav"); answers like buddy_extras_wall_mark_favorite().
 *
 * @since 1.0.0
 */
function buddy_extras_wall_unmark_favorite() {
	$activity_id = buddy_extras_wall_verify_favorite_request();
	$unliked     = bp_activity_remove_user_favorite( $activity_id );

	wp_send_json(
		array(
			'but_text'   => $unliked ? __( 'Like', 'buddy-extras' ) : __( 'Unlike', 'buddy-extras' ),
			'num_likes'  => buddy_extras_wall_get_likes( $activity_id ),
			'like_count' => buddy_extras_wall_has_likes( $activity_id ),
		)
	);
}

/**
 * Replaces bp-legacy's posting handler, and with a theme that reads the JSON
 * answer (Buddy Classic), its like handlers.
 *
 * The script of bp-legacy puts the like answer into the button as text, so
 * with other themes BuddyPress keeps handling likes.
 *
 * @since 1.0.0
 */
function buddy_extras_wall_replace_ajax_handlers() {
	remove_action( 'wp_ajax_post_update', 'bp_legacy_theme_post_update' );
	add_action( 'wp_ajax_post_update', 'buddy_extras_wall_post_update' );

	if ( buddy_extras_theme_integration() ) {
		remove_action( 'wp_ajax_activity_mark_fav', 'bp_legacy_theme_mark_activity_favorite' );
		remove_action( 'wp_ajax_activity_mark_unfav', 'bp_legacy_theme_unmark_activity_favorite' );
		add_action( 'wp_ajax_activity_mark_fav', 'buddy_extras_wall_mark_favorite' );
		add_action( 'wp_ajax_activity_mark_unfav', 'buddy_extras_wall_unmark_favorite' );
	}
}
