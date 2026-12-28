<?php
/**
 * Mentions (roadmap CMP-03): better @mention suggestions in the activity
 * forms (developer notes in docs/features/mentions.md).
 *
 * - communitykit_mentions_suggest(): whom to suggest for a term, in groups
 *   (friends, followed members, the group's members, other members), never
 *   a member hidden from the viewer by a block, a spammer, an account not
 *   activated or the viewer; matched on the mention name and the display
 *   name, at the start of any word, without regard to case or accents.
 * - AJAX `communitykit_mentions` (GET, logged-in, nonce): the same as JSON
 *   for assets/js/mentions.js, which shows it in the accessible list shared
 *   with Hashtags (a combobox and listbox: includes/mentions/suggestions.php,
 *   assets/js/suggestions.js) and takes over BuddyPress's At.js list in the
 *   forms it attaches to.
 *
 * Loaded whenever BuddyPress is active (the settings tab and the tests use
 * the functions); hooks only through communitykit_mentions_setup(), called
 * while the module is active.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the module in while it is active.
 *
 * @since 1.5.0
 */
function communitykit_mentions_setup() {
	require_once COMMUNITYKIT_DIR . 'includes/mentions/suggestions.php';

	add_action( 'wp_ajax_communitykit_mentions', 'communitykit_mentions_ajax' );

	// BuddyPress lets a site switch @mentions off altogether: then so do we.
	if ( ! function_exists( 'bp_activity_do_mentions' ) || ! bp_activity_do_mentions() ) {
		return;
	}

	add_action( 'wp_enqueue_scripts', 'communitykit_mentions_register_assets', 5 );
	// Loaded by the interface layer where entries or the post form can
	// appear (BuddyPress screens, for logged-in members): the post form,
	// reply forms and the edit box are all there.
	if ( function_exists( 'communitykit_ui_enqueue_for' ) ) {
		communitykit_ui_enqueue_for( 'communitykit_mentions', 'script' );
		communitykit_ui_enqueue_for( 'communitykit_mentions_style', 'style' );
	}
}

/**
 * Registers the script and the style.
 *
 * @since 1.5.0
 */
function communitykit_mentions_register_assets() {
	communitykit_suggestions_register_assets();
	wp_register_style( 'communitykit_mentions_style', COMMUNITYKIT_URL . 'assets/css/mentions.css', array( 'communitykit_suggestions_style' ), COMMUNITYKIT_VERSION );
	wp_register_script( 'communitykit_mentions', COMMUNITYKIT_URL . 'assets/js/mentions.js', array( 'communitykit_suggestions' ), COMMUNITYKIT_VERSION, true );
	wp_localize_script( 'communitykit_mentions', 'communityKitMentions', communitykit_mentions_script_data() );
}

/**
 * What the script needs.
 *
 * @since 1.5.0
 *
 * @return array<string, mixed>
 */
function communitykit_mentions_script_data() {
	/**
	 * Filters the text fields the suggestions attach to (CSS selectors). Only
	 * textareas are taken; BuddyPress's own list stays on every other field
	 * (messages, the dashboard, bbPress).
	 *
	 * @since 1.5.0
	 *
	 * @param string[] $fields Selectors.
	 */
	$fields = (array) apply_filters( 'communitykit_mentions_fields', communitykit_suggestions_fields() );

	return array(
		'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
		'nonce'    => wp_create_nonce( 'communitykit_mentions' ),
		'fields'   => implode( ', ', array_map( 'strval', $fields ) ),
		'minChars' => (int) communitykit_get_setting( 'mentions_min_chars' ),
		'groupId'  => function_exists( 'bp_is_group' ) && bp_is_group() ? (int) bp_get_current_group_id() : 0,
		'strings'  => array(
			'list'      => __( 'Members to mention', 'communitykit-for-buddypress' ),
			'friends'   => __( 'Friends', 'communitykit-for-buddypress' ),
			'following' => __( 'Following', 'communitykit-for-buddypress' ),
			'group'     => __( 'Members of this group', 'communitykit-for-buddypress' ),
			'members'   => __( 'Other members', 'communitykit-for-buddypress' ),
			'none'      => __( 'No members found.', 'communitykit-for-buddypress' ),
			/* translators: %s: the mention inserted, e.g. "@alice". */
			'inserted'  => __( '%s inserted.', 'communitykit-for-buddypress' ),
		),
		// Plural forms of the count, worked out on the server for up to the limit.
		'counts'   => communitykit_mentions_count_strings(),
	);
}

/**
 * The announced count for every possible number of results, in the site's
 * plural forms (the script cannot pick a plural form itself).
 *
 * @since 1.5.0
 *
 * @return string[] Number => text.
 */
function communitykit_mentions_count_strings() {
	$texts = array();
	$limit = max( 1, (int) communitykit_get_setting( 'mentions_limit' ) );
	for ( $n = 1; $n <= $limit; $n++ ) {
		/* translators: %s: number of members in the suggestion list. */
		$texts[ $n ] = sprintf( _n( '%s member found. Use the up and down arrow keys to choose, Enter to insert.', '%s members found. Use the up and down arrow keys to choose, Enter to insert.', $n, 'communitykit-for-buddypress' ), number_format_i18n( $n ) );
	}

	return $texts;
}

/**
 * A name or a term as the matching compares them: lowercase, without
 * accents, trimmed.
 *
 * @since 1.5.0
 *
 * @param string $text Text.
 * @return string
 */
function communitykit_mentions_fold( $text ) {
	$text = remove_accents( trim( (string) $text ) );

	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
}

/**
 * Whether a member matches a folded term: the mention name or the login
 * starts with it, or a word of the display name does.
 *
 * @since 1.5.0
 *
 * @param object $user Row with user_login, user_nicename, display_name.
 * @param string $term Folded term.
 * @return int 0 for no match, 1 for the start of a name, 2 for a later word.
 */
function communitykit_mentions_match( $user, $term ) {
	if ( '' === $term ) {
		return 1;
	}
	$display = communitykit_mentions_fold( $user->display_name );
	foreach ( array( communitykit_mentions_fold( $user->user_nicename ), communitykit_mentions_fold( $user->user_login ), $display ) as $name ) {
		if ( 0 === strpos( $name, $term ) ) {
			return 1;
		}
	}
	foreach ( preg_split( '/[\s\-_.]+/u', $display ) as $word ) {
		if ( '' !== $word && 0 === strpos( $word, $term ) ) {
			return 2;
		}
	}

	return 0;
}

/**
 * Whether a viewer may see who is in a group: a public group, a member, or
 * a moderator. Members of a private or hidden group are not suggested to
 * anyone outside it.
 *
 * @since 1.5.0
 *
 * @param int $group_id  Group.
 * @param int $viewer_id Viewer.
 * @return bool
 */
function communitykit_mentions_group_visible( $group_id, $viewer_id ) {
	if ( $group_id <= 0 || ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'groups' ) ) {
		return false;
	}
	$group = groups_get_group( $group_id );
	if ( empty( $group->id ) ) {
		return false;
	}
	if ( 'public' === $group->status || user_can( $viewer_id, 'bp_moderate' ) ) {
		return true;
	}

	return (bool) groups_is_user_member( $viewer_id, $group_id );
}

/**
 * The members to suggest to a viewer for a term.
 *
 * @since 1.5.0
 *
 * @param int    $viewer_id Who is typing.
 * @param string $term      What follows the @ (with or without it).
 * @param array  $args      `group_id` (the group the form is in), `limit`
 *                          and `pool` (default: the settings).
 * @return array<int, array{user_id: int, mention: string, name: string, avatar: string, group: string}>
 */
function communitykit_mentions_suggest( $viewer_id, $term, $args = array() ) {
	$args      = wp_parse_args(
		$args,
		array(
			'group_id' => 0,
			'limit'    => (int) communitykit_get_setting( 'mentions_limit' ),
			'pool'     => (string) communitykit_get_setting( 'mentions_pool' ),
		)
	);
	$viewer_id = (int) $viewer_id;
	$raw       = trim( ltrim( trim( (string) $term ), '@' ) );
	$raw       = function_exists( 'mb_strtolower' ) ? mb_strtolower( $raw, 'UTF-8' ) : strtolower( $raw );
	$term      = communitykit_mentions_fold( $raw );
	$limit     = max( 1, min( 20, (int) $args['limit'] ) );
	$min       = max( 1, (int) communitykit_get_setting( 'mentions_min_chars' ) );

	if ( $viewer_id <= 0 || ( function_exists( 'mb_strlen' ) ? mb_strlen( $term, 'UTF-8' ) : strlen( $term ) ) < $min || strlen( $term ) > 60 ) {
		return array();
	}

	// Never the viewer, nor anyone a block hides either way (a mute only
	// hides posts: a muted member can still be mentioned, as the gate says).
	$exclude = array( $viewer_id );
	if ( function_exists( 'communitykit_hidden_member_ids' ) ) {
		$exclude = array_merge( $exclude, communitykit_hidden_member_ids( $viewer_id, array( 'mutes' => false ) ) );
	}

	// The sources, in the order they are shown. null = every member.
	$sources = array();
	$friends = function_exists( 'bp_is_active' ) && bp_is_active( 'friends' );
	if ( $friends ) {
		$sources['friends'] = array_map( 'intval', (array) friends_get_friend_user_ids( $viewer_id ) );
	}
	if ( 'friends' !== $args['pool'] || ! $friends ) {
		if ( 'friends' !== $args['pool'] && function_exists( 'communitykit_following_active' ) && communitykit_following_active() ) {
			$sources['following'] = array_map( 'intval', communitykit_following_get_following( $viewer_id, array( 'viewer_id' => $viewer_id ) ) );
		}
		$group_id = (int) $args['group_id'];
		if ( 'friends' !== $args['pool'] && communitykit_mentions_group_visible( $group_id, $viewer_id ) ) {
			$sources['group'] = array_map( 'intval', (array) BP_Groups_Member::get_group_member_ids( $group_id ) );
		}
		$sources['members'] = null;
	}

	$results = array();
	foreach ( $sources as $source => $ids ) {
		$room = $limit - count( $results );
		if ( $room <= 0 ) {
			break;
		}
		foreach ( communitykit_mentions_find( $ids, $term, $room, $exclude, $raw, $viewer_id ) as $user ) {
			$exclude[] = (int) $user->ID;
			$results[] = array(
				'user_id' => (int) $user->ID,
				'mention' => bp_is_username_compatibility_mode() ? (string) $user->user_login : (string) $user->user_nicename,
				'name'    => (string) $user->display_name,
				'avatar'  => esc_url_raw(
					(string) bp_core_fetch_avatar(
						array(
							'item_id' => (int) $user->ID,
							'html'    => false,
							'type'    => 'thumb',
						)
					)
				),
				'group'   => $source,
			);
		}
	}

	/**
	 * Filters the suggestions for a term.
	 *
	 * @since 1.5.0
	 *
	 * @param array  $results   The suggestions (user_id, mention, name, avatar, group).
	 * @param int    $viewer_id Who is typing.
	 * @param string $term      The folded term.
	 * @param array  $args      The arguments.
	 */
	return (array) apply_filters( 'communitykit_mentions_suggestions', $results, $viewer_id, $term, $args );
}

/**
 * Members of a set (or of the site) matching a folded term, best first.
 *
 * A set (friends, followed members, a group's members) is bounded: its
 * names are read by id (the primary key) and matched in PHP, so accents
 * never matter. The site's members are found in SQL: the mention name and
 * the login on their indexes (`LIKE 'term%'`), the display name at the
 * start or after a space. With the term both as typed and without accents,
 * so "zoe" finds "Zoë" wherever the database's collation ignores accents
 * (MySQL's usual ones) and "zoë" finds it everywhere.
 *
 * @since 1.5.0
 * @access private
 *
 * @param int[]|null $ids     The set, or null for every member.
 * @param string     $term    Folded term.
 * @param int        $limit   How many at most.
 * @param int[]      $exclude Never these.
 * @param string     $raw     The term as typed, in lowercase (with its accents).
 * @param int        $viewer_id Who is typing.
 * @return object[] Rows with ID, user_login, user_nicename, display_name.
 */
function communitykit_mentions_find( $ids, $term, $limit, $exclude, $raw = '', $viewer_id = 0 ) {
	global $wpdb;

	$exclude = array_values( array_unique( array_map( 'intval', $exclude ) ) );
	$active  = 'user_status = 0' . ( is_multisite() ? ' AND spam = 0 AND deleted = 0' : '' );

	/**
	 * Filters a further condition on the members to suggest, in SQL so that
	 * a full list of them stays full.
	 *
	 * @since 1.6.0
	 *
	 * @param string $where     Condition on the users table (column `ID`), '' for none.
	 * @param int    $viewer_id Who is typing.
	 */
	$where   = (string) apply_filters( 'communitykit_mentions_where', '', (int) $viewer_id );
	$active .= '' === $where ? '' : ' AND ' . $where;

	if ( is_array( $ids ) ) {
		$ids = array_values( array_diff( array_unique( array_map( 'intval', $ids ) ), $exclude ) );
		if ( ! $ids ) {
			return array();
		}
		$rows = array();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$in = implode( ',', array_map( 'absint', $chunk ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integers only (absint); a suggestion list is per keystroke and not worth caching.
			$rows = array_merge( $rows, (array) $wpdb->get_results( "SELECT ID, user_login, user_nicename, display_name FROM {$wpdb->users} WHERE ID IN ({$in}) AND {$active}" ) );
		}
	} else {
		$like  = array();
		$terms = array_unique(
			array_filter(
				array( $term, (string) $raw ),
				static function ( $t ) {
					return '' !== $t;
				}
			)
		);
		$args  = array();
		foreach ( $terms as $t ) {
			$start  = $wpdb->esc_like( $t ) . '%';
			$word   = '% ' . $wpdb->esc_like( $t ) . '%';
			$like[] = 'user_nicename LIKE %s OR user_login LIKE %s OR display_name LIKE %s OR display_name LIKE %s';
			array_push( $args, $start, $start, $start, $word );
		}
		$not    = $exclude ? ' AND ID NOT IN (' . implode( ',', array_map( 'absint', $exclude ) ) . ')' : '';
		$sql    = "SELECT ID, user_login, user_nicename, display_name FROM {$wpdb->users} WHERE " . str_replace( '%', '%%', $active ) . "{$not} AND (" . implode( ' OR ', $like ) . ') ORDER BY display_name ASC LIMIT %d';
		$args[] = $limit * 3;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared here; the clauses above hold only placeholders and integers.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) );
	}

	$found = array();
	foreach ( $rows as $row ) {
		if ( in_array( (int) $row->ID, $exclude, true ) ) {
			continue;
		}
		$rank = communitykit_mentions_match( $row, $term );
		if ( $rank > 0 ) {
			$found[] = array( $rank, communitykit_mentions_fold( $row->display_name ), $row );
		}
	}
	usort(
		$found,
		static function ( $a, $b ) {
			return $a[0] === $b[0] ? strcmp( $a[1], $b[1] ) : $a[0] - $b[0];
		}
	);

	return array_slice( array_column( $found, 2 ), 0, $limit );
}

/**
 * AJAX `communitykit_mentions`: the suggestions for `term` as JSON, for
 * the logged-in member. `group_id` is the group the form is in.
 *
 * @since 1.5.0
 */
function communitykit_mentions_ajax() {
	if ( ! check_ajax_referer( 'communitykit_mentions', '_wpnonce', false ) ) {
		wp_send_json_error( 'nonce', 403 );
	}
	if ( ! is_user_logged_in() || ( function_exists( 'bp_is_user_active' ) && ! bp_is_user_active( get_current_user_id() ) ) ) {
		wp_send_json_error( 'login', 403 );
	}

	$term     = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
	$group_id = isset( $_GET['group_id'] ) ? absint( $_GET['group_id'] ) : 0;

	$items = array();
	foreach ( communitykit_mentions_suggest( get_current_user_id(), $term, array( 'group_id' => $group_id ) ) as $item ) {
		$items[] = array(
			'mention' => $item['mention'],
			'name'    => $item['name'],
			'avatar'  => $item['avatar'],
			'group'   => $item['group'],
		);
	}

	wp_send_json_success( $items );
}

/**
 * The Mentions tab of the settings page.
 *
 * @since 1.5.0
 *
 * @param string $module Module id.
 */
function communitykit_mentions_render_tab( $module ) {
	$settings = communitykit_get_settings();
	$option   = COMMUNITYKIT_SETTINGS_OPTION;
	$pools    = array(
		'grouped' => __( 'Friends first, then members you follow, members of the group the post is in, and everyone else', 'communitykit-for-buddypress' ),
		'friends' => __( 'Only friends (as BuddyPress suggests them)', 'communitykit-for-buddypress' ),
	);
	?>
	<div class="communitykit-admin-stack">
		<?php
		if ( class_exists( 'CommunityKit_Settings' ) ) {
			CommunityKit_Settings::render_module_status( $module );
		}
		?>
		<form class="communitykit-admin-main" action="options.php" method="post">
			<?php
			settings_fields( CommunityKit_Settings::GROUP );
			printf( '<input type="hidden" name="%s" value="mentions" />', esc_attr( $option . '[' . CommunityKit_Settings::TAB_FIELD . ']' ) );
			?>
			<section class="communitykit-admin-card" id="communitykit-mentions-settings" aria-labelledby="communitykit-admin-mentions-title">
				<h2 id="communitykit-admin-mentions-title"><?php esc_html_e( 'Settings', 'communitykit-for-buddypress' ); ?></h2>
				<p class="communitykit-admin-muted"><?php esc_html_e( 'When a member types @ and the start of a name in a post, a reply or the edit box, a list of members to mention opens.', 'communitykit-for-buddypress' ); ?></p>
				<fieldset class="communitykit-admin-feature communitykit-admin-photos-field is-stacked" aria-describedby="communitykit-mentions-pool-description">
					<?php // The legend must be the fieldset's first child to name it (inside a div it took the browser's legend padding). ?>
					<?php CommunityKit_Settings::photos_field_intro( 'mentions_pool', __( 'Whom the list suggests', 'communitykit-for-buddypress' ), __( 'Members who blocked each other, spammers and accounts that are not activated are never suggested. Without the Friends component, "Only friends" suggests every member.', 'communitykit-for-buddypress' ), '', true ); ?>
					<p class="communitykit-admin-control communitykit-admin-radios">
						<?php foreach ( $pools as $value => $label ) : ?>
							<label><input type="radio" name="<?php echo esc_attr( $option . '[mentions_pool]' ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['mentions_pool'], $value ); ?> /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</p>
				</fieldset>
				<div class="communitykit-admin-feature communitykit-admin-photos-field is-stacked">
					<div>
						<h3><label for="communitykit-mentions-min"><?php esc_html_e( 'Letters before the list opens', 'communitykit-for-buddypress' ); ?></label></h3>
						<p class="communitykit-admin-muted" id="communitykit-mentions-min-description"><?php esc_html_e( 'How many letters after @ open the list. From 1 to 3.', 'communitykit-for-buddypress' ); ?></p>
					</div>
					<p class="communitykit-admin-control">
						<input type="number" class="small-text" id="communitykit-mentions-min" name="<?php echo esc_attr( $option . '[mentions_min_chars]' ); ?>" value="<?php echo esc_attr( (string) $settings['mentions_min_chars'] ); ?>" min="1" max="3" step="1" required aria-describedby="communitykit-mentions-min-description" />
					</p>
				</div>
				<div class="communitykit-admin-feature communitykit-admin-photos-field is-stacked">
					<div>
						<h3><label for="communitykit-mentions-limit"><?php esc_html_e( 'Members in the list', 'communitykit-for-buddypress' ); ?></label></h3>
						<p class="communitykit-admin-muted" id="communitykit-mentions-limit-description"><?php esc_html_e( 'How many members the list shows at most. From 1 to 20.', 'communitykit-for-buddypress' ); ?></p>
					</div>
					<p class="communitykit-admin-control">
						<input type="number" class="small-text" id="communitykit-mentions-limit" name="<?php echo esc_attr( $option . '[mentions_limit]' ); ?>" value="<?php echo esc_attr( (string) $settings['mentions_limit'] ); ?>" min="1" max="20" step="1" required aria-describedby="communitykit-mentions-limit-description" />
					</p>
				</div>
				<div class="communitykit-admin-section">
					<h3><?php esc_html_e( 'Good to know', 'communitykit-for-buddypress' ); ?></h3>
					<ul class="communitykit-admin-facts">
						<li><?php esc_html_e( 'Names match with or without accents, on the mention name and on any word of the display name.', 'communitykit-for-buddypress' ); ?></li>
						<li><?php esc_html_e( 'The list works with the arrow keys, Enter and Escape, and screen readers announce it.', 'communitykit-for-buddypress' ); ?></li>
						<li><?php esc_html_e( 'Mention notifications are BuddyPress\'s own; with Block and Mute on, members who blocked each other are neither suggested nor notified.', 'communitykit-for-buddypress' ); ?></li>
					</ul>
				</div>
			</section>
			<div class="communitykit-admin-savebar">
				<?php submit_button( __( 'Save changes', 'communitykit-for-buddypress' ), 'primary', 'submit', false ); ?>
				<p class="communitykit-admin-muted"><?php esc_html_e( 'Saves the mention settings. The other pages keep their settings.', 'communitykit-for-buddypress' ); ?></p>
			</div>
		</form>
	</div>
	<?php
}
