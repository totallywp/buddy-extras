<?php
/**
 * Following: the Following and Followers profile tabs (roadmap FOL-02), the
 * counts in their labels and in the profile header (FOL-03), and the
 * members directory's Following tab. Loaded while the module is active.
 *
 * The tabs are members loops: BuddyPress's (or the theme's)
 * `members/members-loop.php`, with an `include` of the members to list, so
 * every theme's member list markup, pagination and buttons are used. Members
 * hidden from the viewer (a block either way) are left out of the lists and
 * of the counts that viewer sees.
 *
 * Profile & Group Tabs: the tabs are ordinary BuddyPress nav items keyed
 * `following` and `followers` (their slugs), so they are listed, ordered and
 * can be the default tab there like BuddyPress's own; with "Lists only for
 * their member" on they count as private tabs (not offered as the default).
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Members per page of the tabs.
 */
const COMMUNITYKIT_FOLLOWING_PER_PAGE = 20;

/**
 * Hooks the profile parts.
 *
 * @since 1.5.0
 */
function communitykit_following_profile_setup() {
	add_action( 'bp_setup_nav', 'communitykit_following_setup_nav', 20 );
	add_action( 'bp_profile_header_meta', 'communitykit_following_header_counts', 5 );
	add_filter( 'communitykit_tabs_private_profile_keys', 'communitykit_following_private_tab_keys' );
	add_filter( 'bp_after_has_members_parse_args', 'communitykit_following_members_args' );

	// Members directory: a Following tab.
	add_action( 'bp_members_directory_member_types', 'communitykit_following_legacy_members_tab' );
	add_filter( 'bp_nouveau_get_members_directory_nav_items', 'communitykit_following_nouveau_members_tab' );
}

/**
 * The tab slugs (also their keys in Profile & Group Tabs).
 *
 * @since 1.5.0
 *
 * @return array{following: string, followers: string}
 */
function communitykit_following_slugs() {
	/**
	 * Filters the slugs of the Following and Followers tabs.
	 *
	 * @since 1.5.0
	 *
	 * @param array $slugs `following` and `followers` => slug.
	 */
	$slugs = (array) apply_filters(
		'communitykit_following_slugs',
		array(
			'following' => 'following',
			'followers' => 'followers',
		)
	);

	return array(
		'following' => sanitize_title( $slugs['following'] ?? 'following' ),
		'followers' => sanitize_title( $slugs['followers'] ?? 'followers' ),
	);
}

/**
 * The address of a member's tab.
 *
 * @since 1.5.0
 *
 * @param int    $user_id Member.
 * @param string $which   'following' or 'followers'.
 * @return string
 */
function communitykit_following_tab_url( $user_id, $which ) {
	$slugs = communitykit_following_slugs();

	return bp_members_get_user_url( (int) $user_id, bp_members_get_path_chunks( array( $slugs[ 'following' === $which ? 'following' : 'followers' ] ) ) );
}

/**
 * Whether a viewer may see a member's lists (and counts): everyone who can
 * see the profile, or with "Lists only for their member" the member and
 * moderators.
 *
 * @since 1.5.0
 *
 * @param int      $user_id   Member.
 * @param int|null $viewer_id Viewer (null: the current member).
 * @return bool
 */
function communitykit_following_lists_visible( $user_id, $viewer_id = null ) {
	$viewer_id = null === $viewer_id ? get_current_user_id() : (int) $viewer_id;
	$visible   = ! communitykit_get_setting( 'following_private_lists' )
		|| ( $viewer_id > 0 && $viewer_id === (int) $user_id )
		|| ( $viewer_id > 0 && user_can( $viewer_id, 'bp_moderate' ) );

	/**
	 * Filters whether a viewer sees a member's Following and Followers lists.
	 *
	 * @since 1.5.0
	 *
	 * @param bool $visible   Whether they do.
	 * @param int  $user_id   Member.
	 * @param int  $viewer_id Viewer.
	 */
	return (bool) apply_filters( 'communitykit_following_lists_visible', $visible, (int) $user_id, $viewer_id );
}

/**
 * A tab's name with its count, in BuddyPress's span (`count`, or `no-count`
 * for 0, as the Friends tab).
 *
 * @since 1.5.0
 *
 * @param string $which 'following' or 'followers'.
 * @param int    $count Count.
 * @return string HTML.
 */
function communitykit_following_tab_name( $which, $count ) {
	$span = '<span class="' . ( $count > 0 ? 'count' : 'no-count' ) . '">' . esc_html( number_format_i18n( $count ) ) . '</span>';

	return 'following' === $which
		? sprintf( /* translators: %s: number of members followed, in a span. */ __( 'Following %s', 'communitykit-for-buddypress' ), $span )
		: sprintf( /* translators: %s: number of followers, in a span. */ __( 'Followers %s', 'communitykit-for-buddypress' ), $span );
}

/**
 * Adds the two tabs to the displayed member's profile.
 *
 * @since 1.5.0
 */
function communitykit_following_setup_nav() {
	$user_id = (int) bp_displayed_user_id();
	if ( ! $user_id || ! communitykit_following_lists_visible( $user_id ) ) {
		return;
	}

	$slugs = communitykit_following_slugs();
	foreach ( array(
		'following' => 72,
		'followers' => 74,
	) as $which => $position ) {
		bp_core_new_nav_item(
			array(
				'name'                    => communitykit_following_tab_name( $which, communitykit_following_count( $user_id, $which ) ),
				'slug'                    => $slugs[ $which ],
				'item_css_id'             => 'communitykit-' . $which,
				'position'                => $position,
				'screen_function'         => 'communitykit_following_screen_' . $which,
				'show_for_displayed_user' => true,
			)
		);
	}
}

/**
 * The Following tab's screen.
 *
 * @since 1.5.0
 */
function communitykit_following_screen_following() {
	communitykit_following_load_screen( 'following' );
}

/**
 * The Followers tab's screen; marks the member's follow notifications read.
 *
 * @since 1.5.0
 */
function communitykit_following_screen_followers() {
	if ( bp_is_my_profile() ) {
		communitykit_following_mark_read( bp_loggedin_user_id() );
	}
	communitykit_following_load_screen( 'followers' );
}

/**
 * Loads a tab: BuddyPress's members/single/plugins template, whose
 * bp_template_content prints the list.
 *
 * @since 1.5.0
 * @access private
 *
 * @param string $which 'following' or 'followers'.
 */
function communitykit_following_load_screen( $which ) {
	communitykit_following_current_list( $which );
	add_action( 'bp_template_content', 'communitykit_following_template_content' );
	bp_core_load_template( array( 'members/single/plugins' ) );
}

/**
 * Which list the current screen shows ('' for none).
 *
 * @since 1.5.0
 * @access private
 *
 * @param string|null $set Value to remember; null to read.
 * @return string
 */
function communitykit_following_current_list( $set = null ) {
	static $current = '';
	if ( null !== $set ) {
		$current = (string) $set;
	}

	return $current;
}

/**
 * Prints the current tab's members loop.
 *
 * @since 1.5.0
 */
function communitykit_following_template_content() {
	$which   = communitykit_following_current_list();
	$user_id = (int) bp_displayed_user_id();
	if ( '' === $which || ! $user_id ) {
		return;
	}

	$heading = 'following' === $which ? __( 'Following', 'communitykit-for-buddypress' ) : __( 'Followers', 'communitykit-for-buddypress' );

	// The loop's own query asks for these members (communitykit_following_members_args()).
	communitykit_following_loop_ids( 'following' === $which ? communitykit_following_get_following( $user_id ) : communitykit_following_get_followers( $user_id ) );

	printf( '<h2 class="bp-screen-reader-text screen-reader-text">%s</h2>', esc_html( $heading ) );
	printf( '<div id="communitykit-%1$s-list" class="members communitykit-following-list communitykit-following-list--%1$s">', esc_attr( $which ) );
	bp_get_template_part( 'members/members-loop' );
	echo '</div>';

	communitykit_following_loop_ids( false );
}

/**
 * The members the next members loop lists (null: no override; false: stop).
 *
 * @since 1.5.0
 * @access private
 *
 * @param int[]|false|null $set Ids to list, false to stop, null to read.
 * @return int[]|null
 */
function communitykit_following_loop_ids( $set = null ) {
	static $ids = null;
	if ( false === $set ) {
		$ids = null;
	} elseif ( null !== $set ) {
		$ids = array_values( array_map( 'intval', (array) $set ) );
	}

	return $ids;
}

/**
 * Sets the members loop's query: on a tab, the listed members (all of them,
 * BuddyPress paginates), not a friends list or a search; on the members
 * directory's Following tab (scope `following`), the members the viewer
 * follows.
 *
 * @since 1.5.0
 *
 * @param array $r bp_has_members() arguments.
 * @return array
 */
function communitykit_following_members_args( $r ) {
	$ids    = communitykit_following_loop_ids();
	$on_tab = null !== $ids;

	if ( ! $on_tab ) {
		if ( ! isset( $r['scope'] ) || 'following' !== $r['scope'] || bp_displayed_user_id() || ! is_user_logged_in() ) {
			return $r;
		}
		$ids = communitykit_following_get_following( get_current_user_id() );
	}

	$r['include'] = $ids ? $ids : array( 0 );
	$r['user_id'] = 0;
	$r['exclude'] = false; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Arguments of BuddyPress's member query, not WP_Query; this clears the exclusion.
	if ( $on_tab ) {
		$r['search_terms'] = false;
		$r['member_type']  = '';
		$r['per_page']     = COMMUNITYKIT_FOLLOWING_PER_PAGE;
	}

	return $r;
}

/**
 * The counts line for the profile header: "N followers · N following",
 * each linked to its tab. '' when the viewer may not see the lists.
 *
 * @since 1.5.0
 *
 * @param int $user_id Member.
 * @return string HTML.
 */
function communitykit_following_counts_html( $user_id ) {
	$user_id = (int) $user_id;
	if ( ! $user_id || ! communitykit_following_lists_visible( $user_id ) ) {
		return '';
	}

	$followers = communitykit_following_count( $user_id, 'followers' );
	$following = communitykit_following_count( $user_id, 'following' );

	return sprintf(
		'<p class="communitykit-following-counts" data-communitykit-counts="%1$d"><a href="%2$s" class="communitykit-followers-count">%3$s</a> <span aria-hidden="true">&middot;</span> <a href="%4$s" class="communitykit-following-count">%5$s</a></p>',
		$user_id,
		esc_url( communitykit_following_tab_url( $user_id, 'followers' ) ),
		esc_html(
			/* translators: %s: number of followers. */
			sprintf( _n( '%s follower', '%s followers', $followers, 'communitykit-for-buddypress' ), number_format_i18n( $followers ) )
		),
		esc_url( communitykit_following_tab_url( $user_id, 'following' ) ),
		esc_html(
			/* translators: %s: number of members followed. */
			sprintf( _n( '%s following', '%s following', $following, 'communitykit-for-buddypress' ), number_format_i18n( $following ) )
		)
	);
}

/**
 * The two counts as plain text, for the AJAX answer.
 *
 * @since 1.5.0
 *
 * @param int $user_id Member.
 * @return array{followers: string, following: string}
 */
function communitykit_following_counts_text( $user_id ) {
	$followers = communitykit_following_count( $user_id, 'followers' );
	$following = communitykit_following_count( $user_id, 'following' );

	return array(
		/* translators: %s: number of followers. */
		'followers' => sprintf( _n( '%s follower', '%s followers', $followers, 'communitykit-for-buddypress' ), number_format_i18n( $followers ) ),
		/* translators: %s: number of members followed. */
		'following' => sprintf( _n( '%s following', '%s following', $following, 'communitykit-for-buddypress' ), number_format_i18n( $following ) ),
	);
}

/**
 * Prints the counts in the profile header (all three combinations fire
 * bp_profile_header_meta there).
 *
 * @since 1.5.0
 */
function communitykit_following_header_counts() {
	echo wp_kses( communitykit_following_counts_html( bp_displayed_user_id() ), communitykit_allowed_html() );
}

/**
 * Profile & Group Tabs: with private lists the tabs are not offered as the
 * default profile tab (visitors would get a "page not found").
 *
 * @since 1.5.0
 *
 * @param string[] $keys Private tab keys.
 * @return string[]
 */
function communitykit_following_private_tab_keys( $keys ) {
	if ( communitykit_get_setting( 'following_private_lists' ) ) {
		$keys = array_merge( (array) $keys, array_values( communitykit_following_slugs() ) );
	}

	return $keys;
}

/**
 * The members directory's Following tab, bp-legacy (after My Friends).
 *
 * @since 1.5.0
 */
function communitykit_following_legacy_members_tab() {
	if ( ! is_user_logged_in() ) {
		return;
	}

	$count = communitykit_following_count( get_current_user_id(), 'following' );
	printf(
		'<li id="members-following"><a href="%1$s">%2$s <span>%3$s</span></a></li>',
		esc_url( communitykit_following_tab_url( get_current_user_id(), 'following' ) ),
		esc_html__( 'Following', 'communitykit-for-buddypress' ),
		esc_html( number_format_i18n( $count ) )
	);
}

/**
 * The members directory's Following tab, Nouveau (after My Friends).
 *
 * @since 1.5.0
 *
 * @param array $items Nav items.
 * @return array
 */
function communitykit_following_nouveau_members_tab( $items ) {
	if ( ! is_user_logged_in() ) {
		return $items;
	}

	$items['following'] = array(
		'component' => 'members',
		'slug'      => 'following',
		'li_class'  => array(),
		'link'      => communitykit_following_tab_url( get_current_user_id(), 'following' ),
		'text'      => __( 'Following', 'communitykit-for-buddypress' ),
		'count'     => communitykit_following_count( get_current_user_id(), 'following' ),
		'position'  => 16,
	);

	return $items;
}
