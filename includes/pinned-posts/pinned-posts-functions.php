<?php
/**
 * Pinned Posts (roadmap ACT-07): a post kept at the top of a stream.
 *
 * Stored as content relations of type `pin` on `activity`, the value naming
 * the place: `site` (the site-wide activity directory, pinned by a
 * moderator; the row's member is the moderator) or `profile` (the author's
 * own profile stream; the row's member is the author). The type is
 * multi-valued, so one post can be pinned in both places. Group pinning
 * (GRP-02) will be a third value, `group`. Developer notes:
 * docs/features/pinned-posts.md.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const COMMUNITYKIT_PIN_TYPE = 'pin';

/**
 * Registers the `pin` content relation type and the spam cleanup.
 *
 * @since 1.5.0
 */
function communitykit_pinned_posts_register_type() {
	if ( ! function_exists( 'communitykit_register_relation_type' ) ) {
		return;
	}
	if ( ! communitykit_get_relation_type( 'content', COMMUNITYKIT_PIN_TYPE ) ) {
		communitykit_register_relation_type(
			'content',
			COMMUNITYKIT_PIN_TYPE,
			array(
				'label'          => function () {
					return __( 'Pinned posts', 'communitykit-for-buddypress' );
				},
				'object_types'   => array( 'activity' ),
				'multiple'       => true,
				'sanitize_value' => function ( $value ) {
					return in_array( $value, communitykit_pinned_posts_places(), true ) ? $value : '';
				},
			)
		);
	}

	// The relations layer removes the rows of deleted posts; spam is ours.
	add_action( 'bp_activity_mark_as_spam', 'communitykit_pinned_posts_spammed', 10, 1 );
	add_action( 'communitykit_content_relation_set', 'communitykit_pinned_posts_flush_on_change', 10, 4 );
	add_action( 'communitykit_content_relation_removed', 'communitykit_pinned_posts_flush_on_change', 10, 4 );
	add_action( 'communitykit_relations_deleted', 'communitykit_pinned_posts_flush' );
	// A post for less than everyone leaves the site stream (1.6.0); fired
	// only while audiences count on the site.
	add_action( 'communitykit_activity_audience_changed', 'communitykit_pinned_posts_audience_changed', 10, 2 );
}

/**
 * A post whose audience became smaller than everyone loses its pins to the
 * site stream. A pin to the author's profile stays: who sees it there is
 * asked when it is shown.
 *
 * @since 1.6.0
 *
 * @param int    $activity_id Post.
 * @param string $level       Its new level.
 */
function communitykit_pinned_posts_audience_changed( $activity_id, $level ) {
	if ( 'public' !== $level && function_exists( 'communitykit_content_relation_users' ) && communitykit_get_relation_type( 'content', COMMUNITYKIT_PIN_TYPE ) ) {
		communitykit_pinned_posts_remove_all( (int) $activity_id, 'site' );
	}
}

/**
 * The places a post can be pinned to.
 *
 * @since 1.5.0
 *
 * @return string[]
 */
function communitykit_pinned_posts_places() {
	return array( 'site', 'profile' );
}

/**
 * Hooks the module in (while it is active).
 *
 * @since 1.5.0
 */
function communitykit_pinned_posts_setup() {
	add_action( 'wp_enqueue_scripts', 'communitykit_pinned_posts_register_assets', 5 );
	add_filter( 'bp_after_has_activities_parse_args', 'communitykit_pinned_posts_parse_args', 20 );
	add_filter( 'bp_has_activities', 'communitykit_pinned_posts_prepend', 20, 3 );
	add_filter( 'bp_get_activity_action', 'communitykit_pinned_posts_label', 20, 2 );
	add_filter( 'bp_get_activity_css_class', 'communitykit_pinned_posts_css_class' );
	add_filter( 'bp_get_activity_load_more_link', 'communitykit_pinned_posts_load_more_link', 10, 3 );
	add_action( 'wp_ajax_communitykit_pin', 'communitykit_pinned_posts_ajax' );
	add_action( 'bp_actions', 'communitykit_pinned_posts_link_action' );

	if ( ! function_exists( 'communitykit_register_entry_action' ) ) {
		return;
	}

	foreach ( communitykit_pinned_posts_places() as $place ) {
		communitykit_register_entry_action(
			'pin-' . $place,
			array(
				'label'         => function ( $activity ) use ( $place ) {
					return communitykit_pinned_posts_button_label( $activity, $place, false );
				},
				'label_pressed' => function ( $activity ) use ( $place ) {
					return communitykit_pinned_posts_button_label( $activity, $place, true );
				},
				'icon'          => 'admin-post',
				'where'         => 'activity',
				// After Save (40), before Report (50+).
				'order'         => 'site' === $place ? 45 : 46,
				'module'        => 'pinned_posts',
				'show'          => function ( $activity, $user_id ) use ( $place ) {
					return communitykit_pinned_posts_can_pin( $activity, $user_id, $place );
				},
				// Who may not pin (any more) can still unpin.
				'undo'          => function ( $activity, $user_id ) use ( $place ) {
					return communitykit_pinned_posts_can_unpin( $activity, $user_id, $place ) && communitykit_pinned_posts_is_pinned( (int) $activity->id, $place );
				},
				'pressed'       => function ( $activity ) use ( $place ) {
					return communitykit_pinned_posts_is_pinned( (int) $activity->id, $place );
				},
				'attributes'    => function ( $activity ) use ( $place ) {
					$pinned = communitykit_pinned_posts_is_pinned( (int) $activity->id, $place );

					return array(
						'href'                  => communitykit_pinned_posts_link( (int) $activity->id, $place, ! $pinned ),
						'data-nonce'            => wp_create_nonce( 'communitykit_pin_' . (int) $activity->id ),
						'data-communitykit-pin' => $place,
					);
				},
				'script'        => 'communitykit_pinned_posts',
				'style'         => 'communitykit_pinned_posts',
			)
		);
	}
}

/**
 * Registers the script and style.
 *
 * @since 1.5.0
 */
function communitykit_pinned_posts_register_assets() {
	wp_register_script( 'communitykit_pinned_posts', COMMUNITYKIT_URL . 'assets/js/pinned-posts.js', array( 'communitykit_entry_actions' ), COMMUNITYKIT_VERSION, true );
	wp_localize_script(
		'communitykit_pinned_posts',
		'communityKitPinnedPosts',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'error'   => __( 'The post could not be pinned. Please try again.', 'communitykit-for-buddypress' ),
		)
	);
	wp_register_style( 'communitykit_pinned_posts', COMMUNITYKIT_URL . 'assets/css/pinned-posts.css', array( 'dashicons' ), COMMUNITYKIT_VERSION );
	// The label is printed in every stream, also for visitors.
	if ( function_exists( 'communitykit_ui_is_screen' ) && communitykit_ui_is_screen() ) {
		wp_enqueue_style( 'communitykit_pinned_posts' );
	}
}

/*
 * ---------------------------------------------------------------------------
 * Data and permissions
 * ---------------------------------------------------------------------------
 */

/**
 * Whether a place is switched on in the settings.
 *
 * @since 1.5.0
 *
 * @param string $place `site` or `profile`.
 * @return bool
 */
function communitykit_pinned_posts_place_on( $place ) {
	return in_array( $place, communitykit_pinned_posts_places(), true ) && (bool) communitykit_get_setting( 'pinned_posts_' . $place );
}

/**
 * How many posts the site stream holds.
 *
 * @since 1.5.0
 *
 * @return int 1 to 5.
 */
function communitykit_pinned_posts_site_limit() {
	return max( 1, min( 5, (int) communitykit_get_setting( 'pinned_posts_site_limit' ) ) );
}

/**
 * Whether a post is public: a post (not a reply), not spam, shown in the
 * site's streams, not in a group other than a public one, and for
 * everyone (its audience, 1.6.0). Only such a post is pinned to the site.
 *
 * @since 1.5.0
 *
 * @param object|null $activity Activity item.
 * @return bool
 */
function communitykit_pinned_posts_is_public( $activity ) {
	if ( ! communitykit_pinned_posts_is_open( $activity ) ) {
		return false;
	}

	return ! function_exists( 'communitykit_get_activity_audience' ) || 'public' === communitykit_get_activity_audience( (int) $activity->id );
}

/**
 * Whether a post may be pinned whatever its audience: a post (not a reply),
 * not spam, not hidden from the site's streams for another reason than its
 * audience, and not in a group other than a public one.
 *
 * @since 1.6.0
 * @access private
 *
 * @param object|null $activity Activity item.
 * @return bool
 */
function communitykit_pinned_posts_is_open( $activity ) {
	if ( ! is_object( $activity ) || empty( $activity->id ) || ! empty( $activity->is_spam ) || 'activity_comment' === $activity->type ) {
		return false;
	}
	// A limited post carries hide_sitewide = 1 for its audience only.
	$hidden = function_exists( 'communitykit_activity_is_hidden' ) ? communitykit_activity_is_hidden( $activity ) : ! empty( $activity->hide_sitewide );
	if ( $hidden ) {
		return false;
	}
	if ( 'groups' === $activity->component ) {
		if ( ! bp_is_active( 'groups' ) ) {
			return false;
		}
		$group = groups_get_group( (int) $activity->item_id );

		return ! empty( $group->id ) && 'public' === $group->status;
	}

	return true;
}

/**
 * Whether a post may be pinned to a place: to the site only when it is for
 * everyone; to its author's profile also when it is for fewer (who sees it
 * there is asked when it is shown).
 *
 * @since 1.6.0
 *
 * @param object|null $activity Activity item.
 * @param string      $place    `site` or `profile`.
 * @return bool
 */
function communitykit_pinned_posts_pinnable( $activity, $place ) {
	return 'profile' === $place ? communitykit_pinned_posts_is_open( $activity ) : communitykit_pinned_posts_is_public( $activity );
}

/**
 * Whether a member may pin a post to a place: moderators any public
 * post to the site stream; a member one of their own posts to their
 * profile, also one for fewer than everyone. The place must be switched on.
 *
 * @since 1.5.0
 *
 * @param object|int $activity Activity item or id.
 * @param int        $user_id  Member.
 * @param string     $place    `site` or `profile`.
 * @return bool
 */
function communitykit_pinned_posts_can_pin( $activity, $user_id, $place ) {
	if ( ! is_object( $activity ) ) {
		$activity = new BP_Activity_Activity( (int) $activity );
	}
	$user_id = (int) $user_id;
	$can     = false;

	if ( $user_id > 0 && communitykit_pinned_posts_place_on( $place ) && communitykit_pinned_posts_pinnable( $activity, $place ) ) {
		if ( 'site' === $place ) {
			$can = bp_user_can( $user_id, 'bp_moderate' );
		} elseif ( 'profile' === $place ) {
			$can = (int) $activity->user_id === $user_id;
		}
	}

	/**
	 * Filters whether a member may pin a post to a place (and then also
	 * unpin it; see communitykit_pinned_posts_can_unpin()).
	 *
	 * @since 1.5.0
	 *
	 * @param bool   $can      Whether they may.
	 * @param object $activity Activity item.
	 * @param int    $user_id  Member.
	 * @param string $place    `site` or `profile`.
	 */
	return (bool) apply_filters( 'communitykit_pinned_posts_can_pin', $can, $activity, $user_id, $place );
}

/**
 * Whether a member may unpin a post from a place, also when they may not pin
 * it there (any more): moderators from the site stream, a member their own
 * post from their profile. The place must be switched on.
 *
 * @since 1.7.0
 *
 * @param object $activity Activity item.
 * @param int    $user_id  Member.
 * @param string $place    `site` or `profile`.
 * @return bool
 */
function communitykit_pinned_posts_can_unpin( $activity, $user_id, $place ) {
	if ( (int) $user_id <= 0 || empty( $activity->id ) || ! communitykit_pinned_posts_place_on( $place ) ) {
		return false;
	}

	return 'site' === $place ? bp_user_can( (int) $user_id, 'bp_moderate' ) : (int) $activity->user_id === (int) $user_id;
}

/**
 * The button's text: "Pin" / "Unpin", or with the place when the member may
 * pin the post to both places.
 *
 * @since 1.5.0
 *
 * @param object $activity Activity item.
 * @param string $place    `site` or `profile`.
 * @param bool   $pinned   Whether the text is for a pinned post.
 * @return string
 */
function communitykit_pinned_posts_button_label( $activity, $place, $pinned ) {
	$user_id = get_current_user_id();
	$both    = communitykit_pinned_posts_can_pin( $activity, $user_id, 'site' ) && communitykit_pinned_posts_can_pin( $activity, $user_id, 'profile' );

	if ( ! $both ) {
		return $pinned ? __( 'Unpin', 'communitykit-for-buddypress' ) : __( 'Pin', 'communitykit-for-buddypress' );
	}
	if ( 'site' === $place ) {
		return $pinned ? __( 'Unpin from site activity', 'communitykit-for-buddypress' ) : __( 'Pin to site activity', 'communitykit-for-buddypress' );
	}

	return $pinned ? __( 'Unpin from my profile', 'communitykit-for-buddypress' ) : __( 'Pin to my profile', 'communitykit-for-buddypress' );
}

/**
 * The cache group of the pinned ids.
 *
 * @since 1.5.0
 */
const COMMUNITYKIT_PIN_CACHE = 'communitykit_pinned_posts';

/**
 * Forgets the cached pins.
 *
 * @since 1.5.0
 */
function communitykit_pinned_posts_flush() {
	wp_cache_delete( 'site', COMMUNITYKIT_PIN_CACHE );
	wp_cache_set( 'salt', microtime(), COMMUNITYKIT_PIN_CACHE );
}

/**
 * Forgets the cached pins when a pin changes.
 *
 * @since 1.5.0
 *
 * @param int    $user_id     Member.
 * @param string $object_type Object type.
 * @param int    $object_id   Object id.
 * @param string $type        Relation type.
 */
function communitykit_pinned_posts_flush_on_change( $user_id, $object_type, $object_id, $type ) {
	if ( COMMUNITYKIT_PIN_TYPE === $type ) {
		communitykit_pinned_posts_flush();
	}
}

/**
 * The posts pinned to the site stream, newest pin first (each once, even
 * if two moderators pinned it).
 *
 * @since 1.5.0
 *
 * @return int[]
 */
function communitykit_pinned_posts_site_ids() {
	global $wpdb;

	if ( ! function_exists( 'communitykit_relations_ready' ) || ! communitykit_relations_ready() ) {
		return array();
	}

	$ids = wp_cache_get( 'site', COMMUNITYKIT_PIN_CACHE );
	if ( false === $ids ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Cached above; the relations API lists one member's rows, this is every moderator's.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT object_id FROM %i WHERE object_type = %s AND type = %s AND value = %s GROUP BY object_id ORDER BY MAX(date_recorded) DESC, MAX(id) DESC', CommunityKit_Relations_Schema::content_table(), 'activity', COMMUNITYKIT_PIN_TYPE, 'site' ) );
		$ids = array_map( 'intval', (array) $ids );
		wp_cache_set( 'site', $ids, COMMUNITYKIT_PIN_CACHE );
	}

	return $ids;
}

/**
 * The post a member pinned to their profile, or 0.
 *
 * @since 1.5.0
 *
 * @param int $user_id Member.
 * @return int
 */
function communitykit_pinned_posts_profile_id( $user_id ) {
	if ( (int) $user_id <= 0 || ! function_exists( 'communitykit_content_relation_objects' ) ) {
		return 0;
	}
	$ids = communitykit_content_relation_objects(
		(int) $user_id,
		'activity',
		COMMUNITYKIT_PIN_TYPE,
		array(
			'value'    => 'profile',
			'per_page' => 1,
		)
	);

	return $ids ? (int) $ids[0] : 0;
}

/**
 * Whether a post is pinned to a place (`profile`: by its author).
 *
 * @since 1.5.0
 *
 * @param int    $activity_id Activity id.
 * @param string $place       `site` or `profile`.
 * @return bool
 */
function communitykit_pinned_posts_is_pinned( $activity_id, $place ) {
	$activity_id = (int) $activity_id;
	if ( 'site' === $place ) {
		return in_array( $activity_id, communitykit_pinned_posts_site_ids(), true );
	}
	if ( 'profile' === $place && function_exists( 'communitykit_content_relation_get' ) ) {
		$activity = new BP_Activity_Activity( $activity_id );

		return ! empty( $activity->id ) && in_array( 'profile', (array) communitykit_content_relation_get( (int) $activity->user_id, 'activity', $activity_id, COMMUNITYKIT_PIN_TYPE ), true );
	}

	return false;
}

/**
 * Removes every pin of a post to a place (to `site`: whichever moderator
 * pinned it).
 *
 * @since 1.5.0
 * @access private
 *
 * @param int    $activity_id Activity id.
 * @param string $place       Place, or '' for all.
 */
function communitykit_pinned_posts_remove_all( $activity_id, $place = '' ) {
	$args  = '' === $place ? array() : array( 'value' => $place );
	$users = communitykit_content_relation_users( 'activity', (int) $activity_id, COMMUNITYKIT_PIN_TYPE, $args );
	foreach ( $users as $user_id ) {
		communitykit_content_relation_remove( (int) $user_id, 'activity', (int) $activity_id, COMMUNITYKIT_PIN_TYPE, '' === $place ? null : $place );
	}
	communitykit_pinned_posts_flush();
}

/**
 * Pins or unpins a post. Pinning to `site` beyond the limit unpins the
 * posts pinned longest ago; pinning to `profile` replaces the member's
 * earlier profile pin.
 *
 * @since 1.5.0
 *
 * @param int    $user_id     Member doing it.
 * @param int    $activity_id Activity id.
 * @param string $place       `site` or `profile`.
 * @param bool   $pin         True to pin, false to unpin.
 * @return bool|WP_Error Whether the post is pinned there afterwards, or an error.
 */
function communitykit_pinned_posts_set( $user_id, $activity_id, $place, $pin ) {
	$user_id     = (int) $user_id;
	$activity_id = (int) $activity_id;
	$activity    = new BP_Activity_Activity( $activity_id );

	// Unpinning also when it could not be pinned now: the post is no longer
	// public (made spam, its group made private), or the member may not pin.
	$may = communitykit_pinned_posts_can_pin( $activity, $user_id, $place ) || ( ! $pin && communitykit_pinned_posts_can_unpin( $activity, $user_id, $place ) );
	if ( ! $may ) {
		$waiting = communitykit_activity_waiting_refusal( $activity, $user_id );

		return new WP_Error( 'communitykit_pin_forbidden', '' !== $waiting ? $waiting : __( 'You cannot pin this post there.', 'communitykit-for-buddypress' ) );
	}

	if ( ! $pin ) {
		communitykit_pinned_posts_remove_all( $activity_id, $place );

		return communitykit_pinned_posts_is_pinned( $activity_id, $place );
	}

	if ( communitykit_pinned_posts_is_pinned( $activity_id, $place ) ) {
		return true;
	}

	if ( 'site' === $place ) {
		$pinned = communitykit_pinned_posts_site_ids();
		$limit  = communitykit_pinned_posts_site_limit();
		// Newest first: the oldest pins go until there is room for one.
		foreach ( array_slice( $pinned, max( 0, $limit - 1 ) ) as $old ) {
			communitykit_pinned_posts_remove_all( (int) $old, 'site' );
		}
	} else {
		$old = communitykit_pinned_posts_profile_id( $user_id );
		if ( $old ) {
			communitykit_content_relation_remove( $user_id, 'activity', $old, COMMUNITYKIT_PIN_TYPE, 'profile' );
		}
	}

	communitykit_content_relation_set( $user_id, 'activity', $activity_id, COMMUNITYKIT_PIN_TYPE, $place );
	communitykit_pinned_posts_flush();

	return communitykit_pinned_posts_is_pinned( $activity_id, $place );
}

/**
 * A post marked as spam loses its pins.
 *
 * @since 1.5.0
 *
 * @param object|null $activity Activity item.
 */
function communitykit_pinned_posts_spammed( $activity ) {
	if ( is_object( $activity ) && ! empty( $activity->id ) && function_exists( 'communitykit_content_relation_users' ) && communitykit_get_relation_type( 'content', COMMUNITYKIT_PIN_TYPE ) ) {
		communitykit_pinned_posts_remove_all( (int) $activity->id );
	}
}

/*
 * ---------------------------------------------------------------------------
 * Display: pinned posts first on page 1 of their stream
 * ---------------------------------------------------------------------------
 */

/**
 * Which pinned stream a query is, or ''. `site`: the activity directory's
 * "All Members" scope, unfiltered (no member, group, type, search or list
 * of ids). `profile`: a member's own posts ("Personal"), unfiltered.
 *
 * In AJAX requests (Nouveau's stream, "Load more" in both packs, the
 * heartbeat) BuddyPress sets up the page from the referer, so the same
 * checks apply.
 *
 * @since 1.5.0
 *
 * @param array $r bp_has_activities() arguments.
 * @return string
 */
function communitykit_pinned_posts_context( $r ) {
	$scope = isset( $r['scope'] ) ? $r['scope'] : '';
	$scope = is_array( $scope ) ? implode( ',', $scope ) : (string) $scope;

	if ( ( ! empty( $r['include'] ) && ! communitykit_pinned_posts_is_wall( $r ) ) || ! empty( $r['in'] ) || ! empty( $r['search_terms'] ) || ! empty( $r['action'] ) || ! empty( $r['type'] ) || ! empty( $r['object'] ) || ! empty( $r['primary_id'] ) || ! empty( $r['secondary_id'] ) ) {
		$context = '';
	} elseif ( bp_is_activity_directory() && empty( $r['user_id'] ) && in_array( $scope, array( '', 'all' ), true ) ) {
		$context = 'site';
	} elseif ( bp_is_user() && bp_is_activity_component() && ( '' === bp_current_action() || bp_is_current_action( 'just-me' ) ) && (int) bp_displayed_user_id() === (int) $r['user_id'] && in_array( $scope, array( '', 'just-me', 'personal' ), true ) ) {
		$context = 'profile';
	} else {
		$context = '';
	}

	if ( '' !== $context && ! communitykit_pinned_posts_place_on( $context ) ) {
		$context = '';
	}

	/**
	 * Filters which pinned stream an activity query is ('' for none).
	 *
	 * @since 1.5.0
	 *
	 * @param string $context `site`, `profile` or ''.
	 * @param array  $r       bp_has_activities() arguments.
	 */
	return (string) apply_filters( 'communitykit_pinned_posts_context', $context, $r );
}

/**
 * Whether a query is the Wall's profile stream: with the Wall module on, a
 * member's "Personal" tab is the Wall, whose items the Wall picks itself and
 * passes as `include` (communitykit_wall_qs_filter()).
 *
 * @since 1.5.0
 *
 * @param array $r bp_has_activities() arguments.
 * @return bool
 */
function communitykit_pinned_posts_is_wall( $r ) {
	$is = ! empty( $r['include'] ) && function_exists( 'communitykit_wall' ) && null !== communitykit_wall() && bp_is_user() && bp_is_current_action( 'just-me' );

	/**
	 * Filters whether an activity query is a profile stream that passes its
	 * own list of ids (the Wall's, or a theme's), so the profile's pinned
	 * post is taken out of that list instead of excluded.
	 *
	 * @since 1.5.0
	 *
	 * @param bool  $is Whether it is.
	 * @param array $r  bp_has_activities() arguments.
	 */
	return (bool) apply_filters( 'communitykit_pinned_posts_is_wall', $is, $r );
}

/**
 * The pinned posts of a stream, as ids, which the viewer may see.
 *
 * @since 1.5.0
 *
 * @param string $context `site` or `profile`.
 * @return int[]
 */
function communitykit_pinned_posts_ids_for( $context ) {
	if ( 'site' === $context ) {
		return communitykit_pinned_posts_site_ids();
	}
	if ( 'profile' === $context ) {
		$id = communitykit_pinned_posts_profile_id( (int) bp_displayed_user_id() );

		return $id ? array( $id ) : array();
	}

	return array();
}

/**
 * The pinned posts of the stream being queried (set on parse, read when
 * the loop is built).
 *
 * @since 1.5.0
 * @access private
 *
 * @param array|null $set `array( 'context' => , 'ids' => )` to keep, null to read.
 * @return array
 */
function communitykit_pinned_posts_current( $set = null ) {
	static $current = array();
	if ( null !== $set ) {
		$current = $set;
	}

	return $current;
}

/**
 * Leaves the pinned posts out of every page of their stream (page 1 gets
 * them on top instead, communitykit_pinned_posts_prepend()), so they are
 * never repeated lower down, by "Load more" or by "Load newest".
 *
 * @since 1.5.0
 *
 * @param array $r bp_has_activities() arguments.
 * @return array
 */
function communitykit_pinned_posts_parse_args( $r ) {
	$context = communitykit_pinned_posts_context( $r );
	$ids     = '' === $context ? array() : communitykit_pinned_posts_ids_for( $context );

	communitykit_pinned_posts_current(
		array(
			'context' => $context,
			'ids'     => $ids,
		)
	);

	if ( $ids && 'profile' === $context && communitykit_pinned_posts_is_wall( $r ) ) {
		// The Wall's own list of the page: leave the pinned post out of it
		// ('0' when nothing is left, which matches no post).
		$include      = array_diff( wp_parse_id_list( $r['include'] ), $ids );
		$r['include'] = $include ? implode( ',', $include ) : '0';
	} elseif ( $ids ) {
		$exclude      = empty( $r['exclude'] ) ? array() : wp_parse_id_list( $r['exclude'] );
		$r['exclude'] = implode( ',', array_unique( array_merge( $exclude, $ids ) ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Arguments of bp_has_activities(), not WP_Query: the few pinned posts shown above the stream.
	}

	return $r;
}

/**
 * Puts the pinned posts the viewer may see on top of page 1 of their
 * stream, marked as pinned.
 *
 * @since 1.5.0
 *
 * @param bool        $has      Whether there are entries.
 * @param object|null $template BP_Activity_Template.
 * @param array       $r        Arguments.
 * @return bool
 */
function communitykit_pinned_posts_prepend( $has, $template, $r ) {
	$current = communitykit_pinned_posts_current();
	communitykit_pinned_posts_current( array() );

	if ( empty( $current['ids'] ) || ! is_object( $template ) ) {
		return $has;
	}

	// Page 1 only, and not the heartbeat's or "Load newest"'s requests.
	$page = isset( $template->pag_page ) ? (int) $template->pag_page : 1;
	if ( $page > 1 || ! empty( $r['since'] ) || ! empty( $r['offset'] ) || ! empty( $r['offset_lower'] ) ) {
		return $has;
	}

	$found = bp_activity_get(
		array(
			'in'               => $current['ids'],
			'per_page'         => 0,
			'display_comments' => isset( $r['display_comments'] ) ? $r['display_comments'] : 'threaded',
			'show_hidden'      => false,
			'spam'             => 'ham_only',
		)
	);

	$viewer = (int) get_current_user_id();
	$by_id  = array();
	foreach ( (array) $found['activities'] as $item ) {
		if ( 'activity_comment' === $item->type || ! communitykit_pinned_posts_pinnable( $item, $current['context'] ) ) {
			continue;
		}
		// A profile's pin may be limited: only for those it is meant for.
		if ( function_exists( 'communitykit_user_can_see_activity' ) && ! communitykit_user_can_see_activity( $item, $viewer ) ) {
			continue;
		}
		if ( function_exists( 'communitykit_member_hides' ) && $viewer > 0 && communitykit_member_hides( $viewer, (int) $item->user_id ) ) {
			continue;
		}
		$item->communitykit_pinned = $current['context'];
		$by_id[ (int) $item->id ]  = $item;
	}

	$pinned = array();
	foreach ( $current['ids'] as $id ) {
		if ( isset( $by_id[ $id ] ) ) {
			$pinned[] = $by_id[ $id ];
		}
	}
	if ( ! $pinned ) {
		return $has;
	}

	$template->activities     = array_merge( $pinned, (array) $template->activities );
	$template->activity_count = count( $template->activities );

	return true;
}

/**
 * BuddyPress (11.0+) gives page 1's "Load More" link `offset_lower`, the id
 * of the first entry shown, so later pages hold only older posts. With
 * pinned posts on top that would be an old pinned post: use the first entry
 * that is not pinned.
 *
 * @since 1.5.0
 *
 * @param string      $link     The link.
 * @param string      $url      The page's address.
 * @param object|null $template BP_Activity_Template.
 * @return string
 */
function communitykit_pinned_posts_load_more_link( $link, $url = '', $template = null ) {
	if ( ! is_object( $template ) || empty( $template->activities ) || empty( reset( $template->activities )->communitykit_pinned ) ) {
		return $link;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read only, as BuddyPress does.
	if ( ! empty( $_POST['offset_lower'] ) ) {
		return $link;
	}

	foreach ( $template->activities as $item ) {
		if ( empty( $item->communitykit_pinned ) ) {
			return add_query_arg( 'offset_lower', (int) $item->id, $link );
		}
	}

	return remove_query_arg( 'offset_lower', $link );
}

/**
 * The "Pinned" label at the start of a pinned entry's header (visible text,
 * not only an icon).
 *
 * @since 1.5.0
 *
 * @param string $action   The entry's header.
 * @param object $activity Activity item.
 * @return string
 */
function communitykit_pinned_posts_label( $action, $activity = null ) {
	if ( ! is_object( $activity ) || empty( $activity->communitykit_pinned ) ) {
		return $action;
	}

	$text = 'site' === $activity->communitykit_pinned ? __( 'Pinned', 'communitykit-for-buddypress' ) : __( 'Pinned to profile', 'communitykit-for-buddypress' );

	return '<span class="communitykit-pinned-label"><span class="dashicons dashicons-admin-post" aria-hidden="true"></span>' . esc_html( $text ) . '</span> ' . $action;
}

/**
 * The class `communitykit-pinned` on a pinned entry.
 *
 * @since 1.5.0
 *
 * @param string $classes Classes.
 * @return string
 */
function communitykit_pinned_posts_css_class( $classes ) {
	global $activities_template;

	if ( ! empty( $activities_template->activity->communitykit_pinned ) ) {
		$classes .= ' communitykit-pinned';
	}

	return $classes;
}

/*
 * ---------------------------------------------------------------------------
 * The Pin button
 * ---------------------------------------------------------------------------
 */

/**
 * The no-JavaScript link that pins or unpins, then returns to the page.
 *
 * @since 1.5.0
 *
 * @param int    $activity_id Activity id.
 * @param string $place       `site` or `profile`.
 * @param bool   $pin         Whether the link pins.
 * @return string
 */
function communitykit_pinned_posts_link( $activity_id, $place, $pin ) {
	return add_query_arg(
		array(
			'communitykit_pin'       => (int) $activity_id,
			'communitykit_pin_place' => $place,
			'communitykit_pin_on'    => $pin ? 1 : 0,
			'_wpnonce'               => wp_create_nonce( 'communitykit_pin_' . (int) $activity_id ),
		),
		bp_get_activity_directory_permalink()
	);
}

/**
 * AJAX: pins or unpins (`place`, `pin` 1 or 0). Answers `{ pinned: bool }`.
 *
 * @since 1.5.0
 */
function communitykit_pinned_posts_ajax() {
	$activity_id = isset( $_POST['activity_id'] ) ? absint( $_POST['activity_id'] ) : 0;
	if ( ! $activity_id || ! check_ajax_referer( 'communitykit_pin_' . $activity_id, 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'The link has expired. Reload the page and try again.', 'communitykit-for-buddypress' ) ), 403 );
	}
	$place = isset( $_POST['place'] ) ? sanitize_key( wp_unslash( $_POST['place'] ) ) : '';

	$result = communitykit_pinned_posts_set( get_current_user_id(), $activity_id, $place, ! empty( $_POST['pin'] ) );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 403 );
	}

	wp_send_json_success( array( 'pinned' => (bool) $result ) );
}

/**
 * The no-JavaScript link: pins or unpins, then back to the page.
 *
 * @since 1.5.0
 */
function communitykit_pinned_posts_link_action() {
	if ( ! isset( $_GET['communitykit_pin'] ) || ! is_user_logged_in() ) {
		return;
	}

	$activity_id = absint( $_GET['communitykit_pin'] );
	$place       = isset( $_GET['communitykit_pin_place'] ) ? sanitize_key( wp_unslash( $_GET['communitykit_pin_place'] ) ) : '';
	$pin         = ! empty( $_GET['communitykit_pin_on'] );
	check_admin_referer( 'communitykit_pin_' . $activity_id );

	$result = communitykit_pinned_posts_set( get_current_user_id(), $activity_id, $place, $pin );
	if ( is_wp_error( $result ) ) {
		bp_core_add_message( $result->get_error_message(), 'error' );
	} else {
		bp_core_add_message( $result ? __( 'Post pinned.', 'communitykit-for-buddypress' ) : __( 'Post unpinned.', 'communitykit-for-buddypress' ) );
	}

	$back = wp_get_referer();
	bp_core_redirect( $back ? $back : bp_get_activity_directory_permalink() );
}
