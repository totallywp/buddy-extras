<?php
/**
 * The Wall component: member Walls and the News Feed.
 *
 * Moved from the Buddy Classic theme (inc/wall/class-buddy-classic-wall.php).
 *
 * @package CommunityKit
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * BuddyPress component for the Wall.
 *
 * The component id stays "wall", as in BuddyBoss 3.x.
 */
class CommunityKit_Wall extends BP_Component {

	/**
	 * The BuddyPress AJAX query string of the current request, kept for the
	 * activity filter (see get_filter_types()).
	 *
	 * @var string|false
	 */
	public static $ajax_qs = false;

	/**
	 * Tab and menu names, set in setup_globals().
	 *
	 * @var array<string, string>
	 */
	private $options = array();

	/**
	 * Activity ids whose likes line was printed. Child themes reach it through
	 * communitykit_wall()->likes_store.
	 *
	 * @var array<int, int>
	 */
	public $likes_store = array();

	/**
	 * Starts the component.
	 */
	public function __construct() {
		// The name is translated in setup_globals(): translations must not be
		// loaded this early.
		parent::start( 'wall', 'Wall', __DIR__ );
	}

	/**
	 * Sets the names and hooks the menu changes.
	 *
	 * @param array $args Component globals (unused).
	 */
	public function setup_globals( $args = array() ) {
		$this->name    = __( 'Wall', 'communitykit-for-buddypress' );
		$this->options = array(
			'PERSONAL_TAB_NAME' => __( 'Wall', 'communitykit-for-buddypress' ),
			'FEED_TAB_NAME'     => __( 'News Feed', 'communitykit-for-buddypress' ),
			'FAV_TAB_NAME'      => __( 'My Likes', 'communitykit-for-buddypress' ),
			'MENU_NAME'         => __( 'Wall', 'communitykit-for-buddypress' ),
		);

		add_action( 'wp_before_admin_bar_render', array( $this, 'update_wp_menus' ), 99 );
		add_action( 'bp_setup_nav', array( $this, 'update_bp_menus' ), 98 );
		add_action( 'bp_setup_nav', array( $this, 'remove_activity_subnav' ), 99 );
		add_filter( 'bp_get_displayed_user_nav_activity', array( $this, 'replace_activity_link' ) );
		add_filter( 'body_class', array( $this, 'add_body_class' ) );
		add_action( 'template_redirect', array( $this, 'newsfeed_logout_redirect_url' ) );

		parent::setup_globals();
	}

	/**
	 * A tab or menu name.
	 *
	 * @param string $name PERSONAL_TAB_NAME, FEED_TAB_NAME, FAV_TAB_NAME or MENU_NAME.
	 * @return string|false
	 */
	public function get_option( $name ) {
		return isset( $this->options[ $name ] ) ? $this->options[ $name ] : false;
	}

	/**
	 * Adds the wall-active body class.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public function add_body_class( $classes ) {
		$classes[] = 'wall-active';
		return $classes;
	}

	/**
	 * Calls the Activity item of the profile navigation "Wall".
	 *
	 * @param string $link Navigation item HTML.
	 * @return string
	 */
	public function replace_activity_link( $link ) {
		return str_replace( 'Activity', (string) $this->get_option( 'MENU_NAME' ), $link );
	}

	/**
	 * Removes the activity sub tabs the Wall replaces.
	 */
	public function remove_activity_subnav() {
		bp_core_remove_subnav_item( 'activity', 'friends' );
		bp_core_remove_subnav_item( 'activity', 'mentions' );
		bp_core_remove_subnav_item( 'activity', 'groups' );

		if ( ! bp_is_my_profile() ) {
			bp_core_remove_subnav_item( 'activity', 'favorites' );
		}
	}

	/**
	 * The member whose profile is shown, or the logged-in member.
	 *
	 * @return int
	 */
	protected function profile_user_id() {
		$displayed = (int) bp_displayed_user_id();

		return $displayed ? $displayed : (int) bp_loggedin_user_id();
	}

	/**
	 * Renames the activity sub tabs: Wall, News Feed (own profile), My Likes.
	 */
	public function update_bp_menus() {
		$slug         = bp_get_activity_slug();
		$profile_link = trailingslashit( communitykit_wall_url( $this->profile_user_id() ) );

		bp_core_new_subnav_item(
			array(
				'name'            => $this->get_option( 'PERSONAL_TAB_NAME' ),
				'slug'            => 'just-me',
				'parent_url'      => $profile_link,
				'parent_slug'     => $slug,
				'screen_function' => 'bp_activity_screen_my_activity',
				'position'        => 10,
			)
		);

		if ( bp_is_my_profile() ) {
			bp_core_new_subnav_item(
				array(
					'name'            => $this->get_option( 'FEED_TAB_NAME' ),
					'slug'            => 'news-feed',
					'parent_url'      => $profile_link,
					'parent_slug'     => $slug,
					'screen_function' => 'bp_activity_screen_my_activity',
					'position'        => 11,
				)
			);
		}

		bp_core_new_subnav_item(
			array(
				'name'            => $this->get_option( 'FAV_TAB_NAME' ),
				'slug'            => 'favorites',
				'parent_url'      => $profile_link,
				'parent_slug'     => $slug,
				'screen_function' => 'bp_activity_screen_favorites',
				'position'        => 12,
			)
		);
	}

	/**
	 * On the News Feed, logging out returns to the member's Wall.
	 */
	public function newsfeed_logout_redirect_url() {
		if ( bp_is_current_action( 'news-feed' ) ) {
			add_filter( 'logout_url', array( $this, 'set_newsfeed_logout_url' ) );
		}
	}

	/**
	 * Points the logout redirect at the member's Wall.
	 *
	 * @param string $logout_url Logout URL.
	 * @return string
	 */
	public function set_newsfeed_logout_url( $logout_url ) {
		$parts = explode( 'redirect_to', $logout_url );

		if ( count( $parts ) > 1 ) {
			$logout_url = $parts[0] . '&redirect_to=' . rawurlencode( trailingslashit( communitykit_wall_url( $this->profile_user_id() ) ) );
		}

		return $logout_url;
	}

	/**
	 * Points the Toolbar's account menu at the member's Wall, with Wall,
	 * News Feed and My Likes items.
	 */
	public function update_wp_menus() {
		global $wp_admin_bar;

		if ( ! is_user_logged_in() || ! $wp_admin_bar instanceof WP_Admin_Bar ) {
			return;
		}

		$user_id       = (int) bp_loggedin_user_id();
		$activity_id   = buddypress()->activity->id;
		$activity_link = trailingslashit( communitykit_wall_url( $user_id ) );

		foreach ( array( 'mentions', 'personal', 'favorites', 'friends', 'groups' ) as $item ) {
			$wp_admin_bar->remove_menu( 'my-account-activity-' . $item );
		}

		foreach ( array( 'user-info', 'my-account' ) as $node_id ) {
			$node = $wp_admin_bar->get_node( $node_id );
			if ( $node ) {
				$wp_admin_bar->add_node(
					array(
						'id'   => $node_id,
						'href' => $activity_link,
					)
				);
			}
		}

		$wp_admin_bar->add_menu(
			array(
				'parent' => 'my-account-buddypress',
				'id'     => 'my-account-' . $activity_id,
				'title'  => $this->get_option( 'PERSONAL_TAB_NAME' ),
				'href'   => $activity_link,
			)
		);
		$wp_admin_bar->add_menu(
			array(
				'parent' => 'my-account-' . $activity_id,
				'id'     => 'my-account-' . $activity_id . '-wall',
				'title'  => $this->get_option( 'PERSONAL_TAB_NAME' ),
				'href'   => $activity_link,
			)
		);
		$wp_admin_bar->add_menu(
			array(
				'parent' => 'my-account-' . $activity_id,
				'id'     => 'my-account-' . $activity_id . '-feed',
				'title'  => $this->get_option( 'FEED_TAB_NAME' ),
				'href'   => trailingslashit( communitykit_wall_url( $user_id, 'news-feed' ) ),
			)
		);
		$wp_admin_bar->add_menu(
			array(
				'parent' => 'my-account-' . $activity_id,
				'id'     => 'my-account-' . $activity_id . '-favorites',
				'title'  => $this->get_option( 'FAV_TAB_NAME' ),
				'href'   => trailingslashit( communitykit_wall_url( $user_id, 'favorites' ) ),
			)
		);
	}

	/**
	 * Whether the logged-in member and another member are friends; for child
	 * themes, through communitykit_wall()->is_friend().
	 *
	 * @param int $id Member id.
	 * @return bool
	 */
	public function is_friend( $id ) {
		return communitykit_wall_is_friend( $id );
	}

	/**
	 * Number of likes of an item; for child themes, through communitykit_wall()->has_likes().
	 *
	 * @param int|null $actid Activity id; the current loop item if null.
	 * @return int
	 */
	public function has_likes( $actid = null ) {
		return communitykit_wall_has_likes( $actid );
	}

	/**
	 * Activity types from the activity filter in the BuddyPress AJAX query string.
	 *
	 * The query string comes from the visitor's filter cookie and POST data, so
	 * every type is reduced to a sanitize_key() value and only ever used as a
	 * prepared-statement argument.
	 *
	 * @return string[]|false The types, or false when no filter is set.
	 */
	public function get_filter_types() {
		$ajax_qs = ! empty( self::$ajax_qs ) ? wp_parse_args( self::$ajax_qs ) : false;

		if ( ! is_array( $ajax_qs ) || ! isset( $ajax_qs['action'] ) || ! is_string( $ajax_qs['action'] ) ) {
			return false;
		}

		$types = array_filter( array_map( 'sanitize_key', explode( ',', $ajax_qs['action'] ) ) );

		return empty( $types ) ? false : array_values( array_unique( $types ) );
	}

	/**
	 * An extra WHERE fragment for the Wall's and News Feed's id queries,
	 * through the filter communitykit_wall_ids_where (Block and Mute leaves
	 * out the members hidden from the viewer there, so pages stay full).
	 *
	 * @since 1.5.0
	 *
	 * @return string
	 */
	private function ids_where() {
		/**
		 * Filters an extra WHERE fragment of the Wall's and News Feed's id
		 * queries (activity table, no alias). Return complete, prepared SQL.
		 *
		 * @since 1.5.0
		 *
		 * @param string $sql    WHERE fragment, "( 1 = 1 )" by default.
		 * @param string $column The author column.
		 */
		$sql = (string) apply_filters( 'communitykit_wall_ids_where', '( 1 = 1 )', 'user_id' );

		return '' === trim( $sql ) ? '( 1 = 1 )' : $sql;
	}

	/**
	 * Who may see a post, for the id queries (docs/features/audience.md):
	 * the audience rule for the viewer, and a limited post's hide_sitewide
	 * opened for those it lets in. Both are '' while no audience counts on
	 * the site, so the queries are what they were.
	 *
	 * @since 1.6.0
	 *
	 * @param string $table   The activity table (the queries have no alias).
	 * @param bool   $replies Whether the query can hold replies.
	 * @return array{0: string, 1: string} " AND <rule>" and the test that replaces "hide_sitewide = 0".
	 */
	private function audience_where( $table, $replies ) {
		if ( ! function_exists( 'communitykit_activity_audience_enforced' ) || ! communitykit_activity_audience_enforced() ) {
			return array( '', 'hide_sitewide = 0' );
		}

		return array(
			' AND ' . communitykit_activity_audience_sql( $table, null, array( 'replies' => $replies ) ),
			communitykit_activity_audience_unhidden_sql( $table ),
		);
	}

	/**
	 * Items on the displayed member's Wall: their own, and those that mention them.
	 *
	 * @param int $page     Page number.
	 * @param int $per_page Items per page (used for the offset; 40 rows are fetched).
	 * @return string|null Comma-separated activity ids, or null when there are none.
	 */
	public function get_wall_activities( $page = 0, $per_page = 20 ) {
		global $wpdb;

		$page     = (int) $page;
		$per_page = (int) $per_page;
		$min      = ( $page > 0 ) ? ( $page - 1 ) * $per_page : 0;
		$user_id  = (int) bp_displayed_user_id();
		$table    = bp_core_get_table_prefix() . 'bp_activity';
		$types    = $this->get_filter_types();
		$extra    = $this->ids_where();

		// Only the posts the viewer may see, so the pages are full: the
		// second query (bp_has_activities) asks the same rule again.
		list( $audience ) = $this->audience_where( $table, (bool) $types );
		$extra           .= $audience;

		if ( $types ) {
			// A filter is set: only the displayed user's items of those types.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- No BuddyPress API selects these items; the query is prepared.
			$activities = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT id FROM %i WHERE user_id = %d AND type IN (' . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ') AND ' . $extra . ' ORDER BY date_recorded DESC LIMIT %d, 40', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $extra is complete SQL from ids_where() (the communitykit_wall_ids_where filter), without placeholders.
					array_merge( array( $table, $user_id ), $types, array( $min ) )
				)
			);
		} else {
			// The displayed user's own items, plus items that mention them (link to
			// their profile). Their friendships ("A and B are now friends") are part
			// of the Wall.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- See above.
			$activities = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT id FROM %i WHERE ( ( user_id = %d AND type != 'activity_comment' ) OR ( content LIKE %s AND type != 'activity_comment' ) ) AND {$extra} ORDER BY date_recorded DESC LIMIT %d, 40", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $extra is complete SQL from ids_where() (the communitykit_wall_ids_where filter), without placeholders.
					$table,
					$user_id,
					'%' . $wpdb->esc_like( (string) bp_members_get_user_url( $user_id ) ) . '%',
					$min
				)
			);
		}

		if ( empty( $activities ) ) {
			return null;
		}

		return implode( ',', array_map( 'intval', $activities ) );
	}

	/**
	 * Items in the displayed member's News Feed: their friends' items, and the
	 * activity of the groups they belong to (when the Groups component is
	 * active). Only a member's own profile has a News Feed tab.
	 *
	 * Privacy follows BuddyPress's own "My Groups" stream: items hidden from
	 * the site-wide stream (those of private and hidden groups) are only ever
	 * included for the member themselves, and then only from their own groups;
	 * for anyone else they are left out (see feed_shows_hidden()). Spam is left
	 * out for everyone.
	 *
	 * @param int $page     Page number.
	 * @param int $per_page Items per page (used for the offset; 40 rows are fetched).
	 * @return string|null Comma-separated activity ids, or null when there are none.
	 */
	public function get_feed_activities( $page = 0, $per_page = 20 ) {
		global $wpdb;

		$page      = (int) $page;
		$per_page  = (int) $per_page;
		$min       = ( $page > 0 ) ? ( $page - 1 ) * $per_page : 0;
		$user_id   = (int) bp_displayed_user_id();
		$friend_id = bp_is_active( 'friends' ) ? array_values( array_filter( array_map( 'intval', (array) friends_get_friend_user_ids( $user_id, false, false ) ) ) ) : array();
		$group_ids = array();

		/**
		 * Filters the members whose posts the News Feed shows besides the
		 * groups' (the member's friends; Following adds the members followed).
		 * Only their items shown in the site-wide stream are included.
		 *
		 * @since 1.5.0
		 *
		 * @param int[] $member_ids Member ids.
		 * @param int   $user_id    Member whose News Feed it is.
		 */
		$friend_id = array_values( array_filter( array_map( 'intval', (array) apply_filters( 'communitykit_wall_feed_member_ids', $friend_id, $user_id ) ) ) );

		if ( bp_is_active( 'groups' ) ) {
			$groups    = groups_get_user_groups( $user_id );
			$group_ids = array_values( array_filter( array_map( 'intval', isset( $groups['groups'] ) ? (array) $groups['groups'] : array() ) ) );
		}

		// Without friends and groups there is nothing in the feed.
		if ( empty( $friend_id ) && empty( $group_ids ) ) {
			return null;
		}

		// The friends' items that show in the site-wide stream (their items in a
		// private or hidden group come in with the member's groups, if they belong
		// to it), and everything in the member's groups, with hidden items only
		// for the member. An empty list matches nothing (ids start at 1).
		$friend_id  = $friend_id ? $friend_id : array( 0 );
		$group_ids  = $group_ids ? $group_ids : array( 0 );
		$max_hidden = $this->feed_shows_hidden() ? 1 : 0;
		$table      = bp_core_get_table_prefix() . 'bp_activity';
		$types      = $this->get_filter_types();
		$extra      = $this->ids_where();

		// A limited post the viewer may see is in, though it carries
		// hide_sitewide = 1; one they may not see is out, so pages are full.
		list( $audience, $unhidden ) = $this->audience_where( $table, (bool) $types );
		$extra                      .= $audience;
		$group_hidden                = 'hide_sitewide = 0' === $unhidden ? 'hide_sitewide <= %d' : "( hide_sitewide <= %d OR {$unhidden} )";

		if ( $types ) {
			// A filter is set ("Show:"): only the items of those types.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- No BuddyPress API selects these items; the query is prepared.
			$activities = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT id FROM %i WHERE ( ( user_id IN (' . implode( ', ', array_fill( 0, count( $friend_id ), '%d' ) ) . ') AND ' . $unhidden . ' ) OR ( component = %s AND item_id IN (' . implode( ', ', array_fill( 0, count( $group_ids ), '%d' ) ) . ') AND ' . $group_hidden . ' ) ) AND type IN (' . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ') AND is_spam = 0 AND ' . $extra . ' ORDER BY date_recorded DESC LIMIT %d, 40', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $extra is complete SQL from ids_where() (the communitykit_wall_ids_where filter) and the audience rule; $unhidden is prepared by the visibility layer and $group_hidden built from it with the %d of $max_hidden.
					array_merge( array( $table ), $friend_id, array( 'groups' ), $group_ids, array( $max_hidden ), $types, array( $min ) )
				)
			);
		} else {
			// Replies show under their post.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- See above.
			$activities = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT id FROM %i WHERE ( ( user_id IN (' . implode( ', ', array_fill( 0, count( $friend_id ), '%d' ) ) . ') AND ' . $unhidden . ' ) OR ( component = %s AND item_id IN (' . implode( ', ', array_fill( 0, count( $group_ids ), '%d' ) ) . ') AND ' . $group_hidden . " ) ) AND type != 'activity_comment' AND is_spam = 0 AND {$extra} ORDER BY date_recorded DESC LIMIT %d, 40", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $extra is complete SQL from ids_where() (the communitykit_wall_ids_where filter) and the audience rule; $unhidden is prepared by the visibility layer and $group_hidden built from it with the %d of $max_hidden.
					array_merge( array( $table ), $friend_id, array( 'groups' ), $group_ids, array( $max_hidden, $min ) )
				)
			);
		}

		if ( empty( $activities ) ) {
			return null;
		}

		return implode( ',', array_map( 'intval', $activities ) );
	}

	/**
	 * Whether the News Feed may include items hidden from the site-wide stream:
	 * only when the logged-in member looks at their own feed, as in
	 * BuddyPress's "My Groups" stream.
	 *
	 * @since 1.4.0
	 *
	 * @return bool
	 */
	public function feed_shows_hidden() {
		$user_id = (int) bp_displayed_user_id();

		return $user_id > 0 && (int) bp_loggedin_user_id() === $user_id;
	}
}
