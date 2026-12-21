<?php
/**
 * Bookmarks (roadmap ACT-08): members save posts to read later.
 *
 * Stored as content relations of type `bookmark` on `activity` (the
 * relations layer, docs/foundation/relations.md); private: no count, no
 * notification, and the Saved list exists only on the member's own profile.
 * Developer notes: docs/features/bookmarks.md.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The relation type, the Saved tab's slug and scope.
 */
const BUDDY_EXTRAS_BOOKMARK_TYPE  = 'bookmark';
const BUDDY_EXTRAS_BOOKMARKS_SLUG = 'saved';

/**
 * Registers the `bookmark` content relation type.
 *
 * @since 1.5.0
 */
function buddy_extras_bookmarks_register_type() {
	if ( ! function_exists( 'buddy_extras_register_relation_type' ) || buddy_extras_get_relation_type( 'content', BUDDY_EXTRAS_BOOKMARK_TYPE ) ) {
		return;
	}

	buddy_extras_register_relation_type(
		'content',
		BUDDY_EXTRAS_BOOKMARK_TYPE,
		array(
			'label'        => function () {
				return __( 'Saved posts', 'buddy-extras' );
			},
			'object_types' => array( 'activity' ),
		)
	);
}

/**
 * Hooks the module in (while it is active).
 *
 * @since 1.5.0
 */
function buddy_extras_bookmarks_setup() {
	add_action( 'wp_enqueue_scripts', 'buddy_extras_bookmarks_register_assets', 5 );
	add_action( 'bp_setup_nav', 'buddy_extras_bookmarks_setup_nav', 100 );
	add_filter( 'bp_activity_set_' . BUDDY_EXTRAS_BOOKMARKS_SLUG . '_scope_args', 'buddy_extras_bookmarks_scope_args', 10, 2 );
	add_filter( 'bp_activity_paged_activities_sql', 'buddy_extras_bookmarks_order_sql', 10, 2 );
	add_action( 'wp_ajax_buddy_extras_bookmark', 'buddy_extras_bookmarks_ajax' );
	add_action( 'bp_actions', 'buddy_extras_bookmarks_link_action' );

	if ( function_exists( 'buddy_extras_register_entry_action' ) ) {
		buddy_extras_register_entry_action(
			'bookmark',
			array(
				// Callables: this runs before init, too early to translate.
				'label'         => function () {
					return __( 'Save', 'buddy-extras' );
				},
				'label_pressed' => function () {
					return __( 'Saved', 'buddy-extras' );
				},
				'icon'          => 'book-alt',
				'where'         => 'activity',
				// The layer prints after BuddyPress's own Like and Comment;
				// its orders sort only its own buttons (Edit 10, Album 20,
				// Tag 30). 40 here, Pin 45, and room above 50 for Report.
				'order'         => 40,
				'module'        => 'bookmarks',
				'show'          => 'buddy_extras_bookmarks_can_save',
				// Who may not save (any more) can still unsave.
				'undo'          => function ( $activity, $user_id ) {
					return buddy_extras_bookmarks_has( $user_id, (int) $activity->id );
				},
				'pressed'       => function ( $activity, $user_id ) {
					return buddy_extras_bookmarks_has( $user_id, (int) $activity->id );
				},
				'attributes'    => 'buddy_extras_bookmarks_button_attributes',
				'script'        => 'buddy_extras_bookmarks',
				'style'         => 'buddy_extras_bookmarks',
			)
		);
	}
}

/**
 * Registers the script and style (enqueued by the interface layer where
 * entries can appear).
 *
 * @since 1.5.0
 */
function buddy_extras_bookmarks_register_assets() {
	wp_register_script( 'buddy_extras_bookmarks', BUDDY_EXTRAS_URL . 'assets/js/bookmarks.js', array( 'buddy_extras_entry_actions' ), BUDDY_EXTRAS_VERSION, true );
	wp_localize_script(
		'buddy_extras_bookmarks',
		'buddyExtrasBookmarks',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'error'   => __( 'The post could not be saved. Please try again.', 'buddy-extras' ),
		)
	);
	wp_register_style( 'buddy_extras_bookmarks', BUDDY_EXTRAS_URL . 'assets/css/bookmarks.css', array( 'buddy_extras_ui' ), BUDDY_EXTRAS_VERSION );
}

/*
 * ---------------------------------------------------------------------------
 * Data and permissions
 * ---------------------------------------------------------------------------
 */

/**
 * Whether a member saved a post.
 *
 * @since 1.5.0
 *
 * @param int $user_id     Member.
 * @param int $activity_id Activity id.
 * @return bool
 */
function buddy_extras_bookmarks_has( $user_id, $activity_id ) {
	if ( (int) $user_id <= 0 || (int) $activity_id <= 0 || ! function_exists( 'buddy_extras_content_relation_get' ) ) {
		return false;
	}

	return null !== buddy_extras_content_relation_get( (int) $user_id, 'activity', (int) $activity_id, BUDDY_EXTRAS_BOOKMARK_TYPE );
}

/**
 * Whether a member may see an activity post, as BuddyPress's streams decide
 * for them: not spam, not a reply; a post in a group only for those who may
 * see the group's posts; a post hidden from the site's streams
 * (hide_sitewide, outside a group, for another reason than its audience)
 * only for its author; a post for less than everyone only for those its
 * audience lets in (buddy_extras_user_can_see_activity()); and nothing by a
 * member hidden from them (block or mute). Moderators see everything but
 * spam.
 *
 * @since 1.5.0
 *
 * @param object|int $activity Activity item or id.
 * @param int        $user_id  Member (0 = logged out).
 * @return bool
 */
function buddy_extras_bookmarks_user_can_see( $activity, $user_id ) {
	if ( ! is_object( $activity ) ) {
		$activity = new BP_Activity_Activity( (int) $activity );
	}
	if ( empty( $activity->id ) || ! empty( $activity->is_spam ) || 'activity_comment' === $activity->type ) {
		return false;
	}

	$user_id   = (int) $user_id;
	$author_id = (int) $activity->user_id;

	if ( $user_id > 0 && $user_id === $author_id ) {
		return true;
	}
	if ( function_exists( 'buddy_extras_visibility_is_moderator' ) && buddy_extras_visibility_is_moderator( $user_id ) ) {
		return true;
	}
	if ( function_exists( 'buddy_extras_member_hides' ) && $user_id > 0 && buddy_extras_member_hides( $user_id, $author_id ) ) {
		return false;
	}
	// Who the author chose (1.6.0); answers yes while no audience counts.
	if ( function_exists( 'buddy_extras_user_can_see_activity' ) && ! buddy_extras_user_can_see_activity( $activity, $user_id ) ) {
		return false;
	}
	if ( 'groups' === $activity->component ) {
		return function_exists( 'buddy_extras_visibility_group_allows' )
			? buddy_extras_visibility_group_allows( $user_id, (int) $activity->item_id )
			: empty( $activity->hide_sitewide );
	}

	// A limited post carries hide_sitewide = 1 for its audience only.
	return function_exists( 'buddy_extras_activity_is_hidden' ) ? ! buddy_extras_activity_is_hidden( $activity ) : empty( $activity->hide_sitewide );
}

/**
 * Whether the Save button shows on an entry: members, posts (not replies)
 * they can see.
 *
 * @since 1.5.0
 *
 * @param object|null $activity Activity item.
 * @param int    $user_id  Viewer.
 * @return bool
 */
function buddy_extras_bookmarks_can_save( $activity, $user_id ) {
	$can = (int) $user_id > 0 && is_object( $activity ) && buddy_extras_bookmarks_user_can_see( $activity, (int) $user_id );

	/**
	 * Filters whether a member may save a post.
	 *
	 * @since 1.5.0
	 *
	 * @param bool   $can      Whether they may.
	 * @param object $activity Activity item.
	 * @param int    $user_id  Member.
	 */
	return (bool) apply_filters( 'buddy_extras_bookmarks_can_save', $can, $activity, (int) $user_id );
}

/**
 * Saves or unsaves a post for a member. Unsaving is always allowed (a post
 * the member can no longer see can still leave their list).
 *
 * @since 1.5.0
 *
 * @param int  $user_id     Member.
 * @param int  $activity_id Activity id.
 * @param bool $save        True to save, false to unsave.
 * @return bool|WP_Error Whether the post is saved afterwards, or an error.
 */
function buddy_extras_bookmarks_set( $user_id, $activity_id, $save ) {
	$user_id     = (int) $user_id;
	$activity_id = (int) $activity_id;

	if ( $user_id <= 0 || $activity_id <= 0 ) {
		return new WP_Error( 'buddy_extras_bookmark_invalid', __( 'The post could not be saved.', 'buddy-extras' ) );
	}

	if ( ! $save ) {
		buddy_extras_content_relation_remove( $user_id, 'activity', $activity_id, BUDDY_EXTRAS_BOOKMARK_TYPE );

		return buddy_extras_bookmarks_has( $user_id, $activity_id );
	}

	$activity = new BP_Activity_Activity( $activity_id );
	if ( ! buddy_extras_bookmarks_can_save( $activity, $user_id ) ) {
		$waiting = buddy_extras_activity_waiting_refusal( $activity, $user_id );

		return new WP_Error( 'buddy_extras_bookmark_forbidden', '' !== $waiting ? $waiting : __( 'This post cannot be saved.', 'buddy-extras' ) );
	}

	buddy_extras_content_relation_set( $user_id, 'activity', $activity_id, BUDDY_EXTRAS_BOOKMARK_TYPE );

	return buddy_extras_bookmarks_has( $user_id, $activity_id );
}

/**
 * Loads what buddy_extras_bookmarks_user_can_see() asks about each post of a
 * list at once: the authors (moderators are never hidden), the groups, and
 * the meta of hidden posts (a limited post that was hidden before).
 *
 * @since 1.6.0
 * @access private
 *
 * @param object[] $rows Activity rows.
 */
function buddy_extras_bookmarks_prime( $rows ) {
	$authors = array();
	$groups  = array();
	$hidden  = array();
	foreach ( $rows as $row ) {
		$authors[] = (int) $row->user_id;
		if ( 'groups' === $row->component ) {
			$groups[] = (int) $row->item_id;
		} elseif ( (int) $row->hide_sitewide ) {
			$hidden[] = (int) $row->id;
		}
	}

	cache_users( array_unique( $authors ) );
	if ( $hidden ) {
		bp_activity_update_meta_cache( $hidden );
	}
	$groups = array_unique( array_filter( $groups ) );
	if ( count( $groups ) > 3 && bp_is_active( 'groups' ) ) {
		// Keeps them for groups_get_group(); three queries whatever the number.
		BP_Groups_Group::get(
			array(
				'include'           => $groups,
				'per_page'          => null,
				'page'              => null,
				'show_hidden'       => true,
				'update_meta_cache' => false,
			)
		);
	}
}

/**
 * The ids of the posts a member saved and can still see, newest saved
 * first. Posts that were deleted, became invisible to them (a group became
 * hidden and they left, the author blocked them, the author limited who may
 * see it) or are spam are left out, so the list has no gaps and its pages
 * are right. The bookmark itself stays: the post is back when it opens.
 *
 * @since 1.5.0
 *
 * @param int $user_id Member.
 * @return int[]
 */
function buddy_extras_bookmarks_visible_ids( $user_id ) {
	global $wpdb;

	$user_id = (int) $user_id;
	if ( $user_id <= 0 || ! function_exists( 'buddy_extras_content_relation_objects' ) ) {
		return array();
	}

	$ids = array_map( 'intval', buddy_extras_content_relation_objects( $user_id, 'activity', BUDDY_EXTRAS_BOOKMARK_TYPE, array( 'per_page' => 0 ) ) );
	if ( ! $ids ) {
		return array();
	}

	$table = buddypress()->activity->table_name;
	$rows  = array();
	foreach ( array_chunk( $ids, 500 ) as $chunk ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One query for the whole list; BuddyPress's own cache is per item.
		$found = $wpdb->get_results( $wpdb->prepare( 'SELECT id, user_id, component, type, item_id, hide_sitewide, is_spam FROM %i WHERE id IN (' . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ')', array_merge( array( $table ), $chunk ) ) );
		foreach ( (array) $found as $row ) {
			$rows[ (int) $row->id ] = $row;
		}
	}

	// One query for the audiences of the whole list, not one per post.
	if ( function_exists( 'buddy_extras_prime_activity_audiences' ) ) {
		buddy_extras_prime_activity_audiences( array_keys( $rows ) );
	}
	buddy_extras_bookmarks_prime( $rows );

	$visible = array();
	foreach ( $ids as $id ) {
		if ( isset( $rows[ $id ] ) && buddy_extras_bookmarks_user_can_see( $rows[ $id ], $user_id ) ) {
			$visible[] = $id;
		}
	}

	/**
	 * Filters the saved posts a member's Saved list shows, newest saved first.
	 *
	 * @since 1.5.0
	 *
	 * @param int[] $visible Activity ids.
	 * @param int   $user_id Member.
	 */
	return array_values( array_map( 'intval', (array) apply_filters( 'buddy_extras_bookmarks_visible_ids', $visible, $user_id ) ) );
}

/*
 * ---------------------------------------------------------------------------
 * The Saved tab
 * ---------------------------------------------------------------------------
 */

/**
 * Adds "Saved" under Activity, on the member's own profile only (not even
 * a moderator sees another member's list).
 *
 * @since 1.5.0
 */
function buddy_extras_bookmarks_setup_nav() {
	if ( ! is_user_logged_in() || ! bp_is_my_profile() || ! bp_is_active( 'activity' ) ) {
		return;
	}

	bp_core_new_subnav_item(
		array(
			'name'            => __( 'Saved', 'buddy-extras' ),
			'slug'            => BUDDY_EXTRAS_BOOKMARKS_SLUG,
			'parent_url'      => trailingslashit( bp_members_get_user_url( bp_loggedin_user_id(), bp_members_get_path_chunks( array( bp_get_activity_slug() ) ) ) ),
			'parent_slug'     => bp_get_activity_slug(),
			'screen_function' => 'buddy_extras_bookmarks_screen',
			'position'        => 45,
			'user_has_access' => bp_is_my_profile(),
		),
		'members'
	);
}

/**
 * The Saved screen: the profile's activity template, whose loop asks for the
 * scope `saved` (BuddyPress takes the scope from the current action).
 *
 * @since 1.5.0
 */
function buddy_extras_bookmarks_screen() {
	/**
	 * Fires when the Saved screen loads.
	 *
	 * @since 1.5.0
	 */
	do_action( 'buddy_extras_bookmarks_screen' );

	bp_core_load_template( array( 'members/single/home' ) );
}

/**
 * Whether the request shows the current member's Saved list (the page, or
 * an AJAX request from it: BuddyPress sets the current action from the
 * referer).
 *
 * @since 1.5.0
 *
 * @return bool
 */
function buddy_extras_bookmarks_is_saved_screen() {
	return is_user_logged_in() && bp_is_my_profile() && bp_is_activity_component() && bp_is_current_action( BUDDY_EXTRAS_BOOKMARKS_SLUG );
}

/**
 * The ids the current query orders by (newest saved first); set by the
 * scope, read by the ORDER BY filter.
 *
 * @since 1.5.0
 * @access private
 *
 * @param int[]|null $set Ids to keep, or null to read.
 * @return int[]
 */
function buddy_extras_bookmarks_order( $set = null ) {
	static $ids = array();
	if ( null !== $set ) {
		$ids = array_map( 'intval', $set );
	}

	return $ids;
}

/**
 * The activity query of the scope `saved`: the member's visible saved posts,
 * whoever wrote them, hidden ones included when they may see them (like
 * BuddyPress's favorites scope). Anyone but the profile's owner gets
 * nothing.
 *
 * @since 1.5.0
 *
 * @param array $retval Scope arguments.
 * @param array $filter The query's filter.
 * @return array
 */
function buddy_extras_bookmarks_scope_args( $retval = array(), $filter = array() ) {
	$viewer = (int) bp_loggedin_user_id();
	$owner  = ! empty( $filter['user_id'] ) ? (int) $filter['user_id'] : (int) bp_displayed_user_id();
	$ids    = $viewer > 0 && $owner === $viewer ? buddy_extras_bookmarks_visible_ids( $viewer ) : array();

	buddy_extras_bookmarks_order( $ids );

	// The empty state speaks of saved posts (both packs print BuddyPress's
	// "no activity found" text after this query).
	if ( ! has_filter( 'gettext', 'buddy_extras_bookmarks_empty_text' ) ) {
		add_filter( 'gettext', 'buddy_extras_bookmarks_empty_text', 10, 3 );
	}

	return array(
		'relation' => 'AND',
		array(
			'column'  => 'id',
			'compare' => 'IN',
			'value'   => $ids ? $ids : array( 0 ),
		),
		'override' => array(
			'display_comments' => true,
			'filter'           => array( 'user_id' => 0 ),
			'show_hidden'      => true,
		),
	);
}

/**
 * The Saved list's empty state, instead of BuddyPress's "Sorry, there was no
 * activity found. Please try a different filter." (Legacy's activity loop and
 * Nouveau's feedback message use the same text).
 *
 * @since 1.5.0
 *
 * @param string $translation Translated text.
 * @param string $text        Original text.
 * @param string $domain      Text domain.
 * @return string
 */
function buddy_extras_bookmarks_empty_text( $translation, $text, $domain ) {
	if ( 'buddypress' === $domain && 'Sorry, there was no activity found. Please try a different filter.' === $text ) {
		return __( 'You have not saved any posts yet. Choose "Save" under a post to keep it here; only you can see this list.', 'buddy-extras' );
	}

	return $translation;
}

/**
 * Orders the Saved list by when the posts were saved, newest first (the
 * scope's ids are in that order). A CASE expression, which MySQL and SQLite
 * both understand (FIELD() is MySQL's only).
 *
 * @since 1.5.0
 *
 * @param string $sql Paged ids query.
 * @param array  $r   Query arguments.
 * @return string
 */
function buddy_extras_bookmarks_order_sql( $sql, $r ) {
	$scope = isset( $r['scope'] ) ? $r['scope'] : '';
	if ( is_array( $scope ) ) {
		$scope = implode( ',', $scope );
	}
	$ids = buddy_extras_bookmarks_order();
	if ( BUDDY_EXTRAS_BOOKMARKS_SLUG !== $scope || ! $ids ) {
		return $sql;
	}

	$case = 'CASE a.id';
	foreach ( $ids as $position => $id ) {
		$case .= ' WHEN ' . (int) $id . ' THEN ' . (int) $position;
	}
	$case .= ' ELSE ' . count( $ids ) . ' END';

	return (string) preg_replace( '/ORDER BY a\.date_recorded (ASC|DESC), a\.id (ASC|DESC)/', 'ORDER BY ' . $case . ' ASC, a.id DESC', $sql, 1 );
}

/*
 * ---------------------------------------------------------------------------
 * The Save button
 * ---------------------------------------------------------------------------
 */

/**
 * The plain link that saves or unsaves without JavaScript, then returns to
 * the page.
 *
 * @since 1.5.0
 *
 * @param int  $activity_id Activity id.
 * @param bool $save        Whether the link saves (true) or unsaves.
 * @return string
 */
function buddy_extras_bookmarks_link( $activity_id, $save ) {
	return add_query_arg(
		array(
			'buddy_extras_bookmark' => (int) $activity_id,
			'buddy_extras_save'     => $save ? 1 : 0,
			'_wpnonce'              => wp_create_nonce( 'buddy_extras_bookmark_' . (int) $activity_id ),
		),
		bp_get_activity_directory_permalink()
	);
}

/**
 * The Save button's attributes: the no-JavaScript link and the nonce.
 *
 * @since 1.5.0
 *
 * @param object $activity Activity item.
 * @param int    $user_id  Viewer.
 * @return array<string, string>
 */
function buddy_extras_bookmarks_button_attributes( $activity, $user_id ) {
	$saved = buddy_extras_bookmarks_has( $user_id, (int) $activity->id );

	return array(
		'href'       => buddy_extras_bookmarks_link( (int) $activity->id, ! $saved ),
		'data-nonce' => wp_create_nonce( 'buddy_extras_bookmark_' . (int) $activity->id ),
	);
}

/**
 * AJAX: saves or unsaves (`save` 1 or 0). Answers `{ saved: bool }`.
 *
 * @since 1.5.0
 */
function buddy_extras_bookmarks_ajax() {
	$activity_id = isset( $_POST['activity_id'] ) ? absint( $_POST['activity_id'] ) : 0;
	if ( ! $activity_id || ! check_ajax_referer( 'buddy_extras_bookmark_' . $activity_id, 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'The link has expired. Reload the page and try again.', 'buddy-extras' ) ), 403 );
	}

	$result = buddy_extras_bookmarks_set( get_current_user_id(), $activity_id, ! empty( $_POST['save'] ) );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 403 );
	}

	wp_send_json_success( array( 'saved' => (bool) $result ) );
}

/**
 * The no-JavaScript link: saves or unsaves, then back to the page.
 *
 * @since 1.5.0
 */
function buddy_extras_bookmarks_link_action() {
	if ( ! isset( $_GET['buddy_extras_bookmark'] ) || ! is_user_logged_in() ) {
		return;
	}

	$activity_id = absint( $_GET['buddy_extras_bookmark'] );
	check_admin_referer( 'buddy_extras_bookmark_' . $activity_id );

	$result = buddy_extras_bookmarks_set( get_current_user_id(), $activity_id, ! empty( $_GET['buddy_extras_save'] ) );
	if ( is_wp_error( $result ) ) {
		bp_core_add_message( $result->get_error_message(), 'error' );
	} else {
		bp_core_add_message( $result ? __( 'Post saved.', 'buddy-extras' ) : __( 'Post removed from your saved posts.', 'buddy-extras' ) );
	}

	$back = wp_get_referer();
	bp_core_redirect( $back ? $back : bp_get_activity_directory_permalink() );
}
