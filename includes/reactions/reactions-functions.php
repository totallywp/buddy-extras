<?php
/**
 * Reactions: what members see and do (only while the module is active).
 *
 * - Posts: the Like/Favorite button stays the one BuddyPress, the Wall or
 *   Buddy Classic prints, so one click is still a like through their own
 *   request. The module adds, through the interface layer, a small disclosure
 *   button beside it ("Choose a reaction") that shows the member's reaction
 *   and opens the picker (also on hover and long-press of the Like button,
 *   assets/js/reactions.js), and a summary line under the post.
 * - Replies: the same through the layer's `comment` place: a Like button of
 *   the module's own, the disclosure button and a compact summary.
 * - Anything but the plain like on a post goes through the module's own
 *   AJAX action (communitykit_react).
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the module in.
 *
 * @since 1.5.0
 */
function communitykit_reactions_setup() {
	if ( function_exists( 'communitykit_register_entry_action' ) ) {
		communitykit_register_entry_action(
			'reactions',
			array(
				// A callable: the module loads before init, too early to translate.
				'label'  => function () {
					return __( 'Choose a reaction', 'communitykit-for-buddypress' );
				},
				'where'  => 'both',
				'order'  => 1,
				'module' => 'reactions',
				'show'   => 'communitykit_reactions_show_for',
				'render' => 'communitykit_reactions_entry_html',
				'script' => 'communitykit_reactions',
				'style'  => 'communitykit_reactions',
			)
		);
	}

	add_action( 'wp_enqueue_scripts', 'communitykit_reactions_register_assets', 5 );
	add_filter( 'bp_has_activities', 'communitykit_reactions_prime', 10, 2 );
	add_action( 'bp_before_activity_entry_comments', 'communitykit_reactions_print_summary' );
	add_filter( 'communitykit_wall_likes_html', 'communitykit_reactions_replace_wall_line' );
	add_action( 'wp_ajax_communitykit_react', 'communitykit_reactions_ajax_react' );
	add_action( 'wp_ajax_communitykit_reactions_state', 'communitykit_reactions_ajax_state' );
	add_action( 'wp_ajax_communitykit_reactions_members', 'communitykit_reactions_ajax_members' );
}

/**
 * Loads the reactions on every post and reply of a page at once: the counts
 * and the viewer's own, two queries for the posts and two for the replies
 * instead of some for each.
 *
 * @since 1.5.0
 *
 * @param bool        $has      Whether there are entries.
 * @param object|null $template BP_Activity_Template.
 * @return bool
 */
function communitykit_reactions_prime( $has, $template = null ) {
	if ( ! $has || empty( $template->activities ) || ! is_array( $template->activities ) || ! communitykit_is_module_active( 'reactions' ) ) {
		return $has;
	}

	$ids   = array();
	$items = $template->activities;
	while ( $items ) {
		$item = array_pop( $items );
		if ( is_object( $item ) && ! empty( $item->id ) ) {
			$ids[ communitykit_reactions_object_type( $item ) ][] = (int) $item->id;
			$items = array_merge( $items, empty( $item->children ) ? array() : array_values( (array) $item->children ) );
		}
	}
	foreach ( $ids as $object_type => $object_ids ) {
		communitykit_content_relations_prime( $object_type, $object_ids, get_current_user_id() );
	}

	return $has;
}

/**
 * The Wall's "who likes this" line gives way to the reaction summary while
 * the module is active.
 *
 * @since 1.5.0
 *
 * @param string $html The Wall's line.
 * @return string
 */
function communitykit_reactions_replace_wall_line( $html ) {
	return communitykit_is_module_active( 'reactions' ) ? '' : $html;
}

/**
 * Whether a member gets the reaction controls on an item: logged in, the
 * item can be favorited (BuddyPress's own rule for posts) and read.
 *
 * @since 1.5.0
 *
 * @param object|null $activity Activity item.
 * @param int         $user_id  Viewer.
 * @return bool
 */
function communitykit_reactions_show_for( $activity, $user_id ) {
	if ( (int) $user_id <= 0 || ! is_object( $activity ) || empty( $activity->id ) || ! bp_activity_can_favorite() ) {
		return false;
	}

	/**
	 * Filters whether a member may react to an item.
	 *
	 * @since 1.5.0
	 *
	 * @param bool   $show     Whether the controls show.
	 * @param object $activity Activity item.
	 * @param int    $user_id  Viewer.
	 */
	return (bool) apply_filters( 'communitykit_reactions_show', true, $activity, (int) $user_id );
}

/**
 * The script's and style's handles (enqueued by the interface layer on the
 * screens with entries).
 *
 * @since 1.5.0
 */
function communitykit_reactions_register_assets() {
	wp_register_style( 'communitykit_reactions', COMMUNITYKIT_URL . 'assets/css/reactions.css', array(), COMMUNITYKIT_VERSION );
	wp_register_script( 'communitykit_reactions', COMMUNITYKIT_URL . 'assets/js/reactions.js', array( 'jquery' ), COMMUNITYKIT_VERSION, true );

	$types = array();
	foreach ( communitykit_reactions_types() as $key => $type ) {
		$types[] = array(
			'key'     => $key,
			'emoji'   => $type['emoji'],
			'label'   => $type['label'],
			'enabled' => $type['enabled'],
		);
	}

	wp_localize_script(
		'communitykit_reactions',
		'communityKitReactions',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => is_user_logged_in() ? wp_create_nonce( 'communitykit_reactions' ) : '',
			'types'   => $types,
			'i18n'    => array(
				'choose'  => __( 'Choose a reaction', 'communitykit-for-buddypress' ),
				/* translators: %s: the member's reaction, e.g. "Haha". */
				'yours'   => __( 'Choose a reaction (yours: %s)', 'communitykit-for-buddypress' ),
				'picker'  => __( 'Reactions', 'communitykit-for-buddypress' ),
				'dialog'  => __( 'Who reacted', 'communitykit-for-buddypress' ),
				'all'     => __( 'All', 'communitykit-for-buddypress' ),
				'close'   => __( 'Close', 'communitykit-for-buddypress' ),
				'more'    => __( 'Show more', 'communitykit-for-buddypress' ),
				'loading' => __( 'Loading…', 'communitykit-for-buddypress' ),
				'error'   => __( 'Something went wrong. Please try again.', 'communitykit-for-buddypress' ),
				'nobody'  => __( 'Nobody you can see has reacted yet.', 'communitykit-for-buddypress' ),
			),
		)
	);
}

/**
 * The text of a summary: "You", "You and 2 others" or the total.
 *
 * @since 1.5.0
 *
 * @param array $summary communitykit_reactions_summary().
 * @return string
 */
function communitykit_reactions_summary_text( array $summary ) {
	$total = (int) $summary['total'];
	if ( '' !== $summary['mine'] && $total > 0 ) {
		$others = $total - 1;

		return 0 === $others
			? __( 'You', 'communitykit-for-buddypress' )
			: sprintf( /* translators: %s: number of other members who reacted. */ _n( 'You and %s other', 'You and %s others', $others, 'communitykit-for-buddypress' ), number_format_i18n( $others ) );
	}

	return number_format_i18n( $total );
}

/**
 * The summary of an item: the top emoji and the total, a button that opens
 * the list of who reacted (for members). The element is always printed, and
 * hidden while there is nothing to show, so the script can fill it in.
 *
 * @since 1.5.0
 *
 * @param object|int $activity Activity item or id.
 * @param string     $where    `activity` (the line under a post) or `comment` (compact, in a reply's buttons).
 * @return string
 */
function communitykit_reactions_summary_html( $activity, $where = 'activity' ) {
	if ( ! is_object( $activity ) ) {
		$activity = communitykit_reactions_activity( (int) $activity );
	}
	if ( ! $activity ) {
		return '';
	}

	$summary = communitykit_reactions_summary( $activity );
	$total   = (int) $summary['total'];
	$emoji   = '';
	$names   = array();
	foreach ( array_slice( $summary['counts'], 0, 3, true ) as $key => $count ) {
		$type    = communitykit_reactions_type( $key );
		$emoji  .= '<span class="communitykit-reactions-summary__emoji" title="' . esc_attr( $type['label'] ) . '">' . esc_html( $type['emoji'] ) . '</span>';
		$names[] = sprintf( '%1$s %2$s', $type['label'], number_format_i18n( $count ) );
	}

	$classes = 'communitykit-reactions-summary communitykit-reactions-summary--' . ( 'comment' === $where ? 'comment' : 'activity' ) . ' communitykit-reactions-summary--' . communitykit_ui_flavour();
	$inner   = '<span class="communitykit-reactions-summary__icons" aria-hidden="true">' . $emoji . '</span>'
		. '<span class="communitykit-reactions-summary__text">' . esc_html( communitykit_reactions_summary_text( $summary ) ) . '</span>';

	if ( is_user_logged_in() ) {
		/* translators: 1: reactions per type, e.g. "Like 2, Haha 1"; 2: the summary, e.g. "You and 2 others". */
		$label = sprintf( __( 'Reactions: %1$s (%2$s). Show who reacted', 'communitykit-for-buddypress' ), implode( ', ', $names ), communitykit_reactions_summary_text( $summary ) );
		$inner = '<button type="button" class="communitykit-reactions-summary__open" aria-haspopup="dialog" aria-label="' . esc_attr( $label ) . '">' . $inner . '</button>';
	} else {
		/* translators: %s: reactions per type, e.g. "Like 2, Haha 1". */
		$inner .= '<span class="screen-reader-text">' . esc_html( sprintf( __( 'Reactions: %s', 'communitykit-for-buddypress' ), implode( ', ', $names ) ) ) . '</span>';
	}

	$tag = 'comment' === $where ? 'span' : 'div';

	return '<' . $tag . ' class="' . esc_attr( $classes ) . '" data-activity-id="' . (int) $activity->id . '" data-total="' . $total . '"' . ( 0 === $total ? ' hidden' : '' ) . '>' . $inner . '</' . $tag . '>';
}

/**
 * Prints the summary line under the current post (bp_before_activity_entry_comments,
 * fired by both template packs and Buddy Classic's entry templates).
 *
 * @since 1.5.0
 */
function communitykit_reactions_print_summary() {
	global $activities_template;

	$activity = $activities_template->activity ?? null;
	if ( ! is_object( $activity ) || empty( $activity->id ) || ! bp_activity_can_favorite() || ! communitykit_is_module_active( 'reactions' ) ) {
		return;
	}

	echo wp_kses( communitykit_reactions_summary_html( $activity, 'activity' ), communitykit_allowed_html() );
}

/**
 * The reaction controls of an entry (the interface layer's `render`).
 *
 * Posts: the disclosure button only; the script puts it right after the
 * Like/Favorite button (the pack's or the theme's). Replies: a Like button of
 * the module's own, the disclosure button and the compact summary.
 *
 * @since 1.5.0
 *
 * @param object $activity Activity item.
 * @param string $where    `activity` or `comment`.
 * @param string $flavour  `legacy`, `nouveau` or `theme`.
 * @return string
 */
function communitykit_reactions_entry_html( $activity, $where, $flavour ) {
	$user_id = (int) get_current_user_id();
	$mine    = communitykit_reactions_get( $user_id, $activity );
	$type    = '' !== $mine ? communitykit_reactions_type( $mine ) : null;
	$choose  = $type
		? sprintf( /* translators: %s: the member's reaction, e.g. "Haha". */ __( 'Choose a reaction (yours: %s)', 'communitykit-for-buddypress' ), $type['label'] )
		: __( 'Choose a reaction', 'communitykit-for-buddypress' );
	$toggle  = '<button type="button" class="communitykit-reactions__toggle" aria-expanded="false" aria-label="' . esc_attr( $choose ) . '" title="' . esc_attr( $choose ) . '" hidden>'
		. '<span class="communitykit-reactions__mine" aria-hidden="true">' . ( $type && 'like' !== $type['key'] ? esc_html( $type['emoji'] ) : '' ) . '</span>'
		. '<span class="communitykit-reactions__caret" aria-hidden="true"></span></button>';
	$attrs   = ' data-activity-id="' . (int) $activity->id . '" data-context="' . esc_attr( 'comment' === $where ? 'comment' : 'activity' ) . '" data-mine="' . esc_attr( $mine ) . '" data-flavour="' . esc_attr( $flavour ) . '"';

	if ( 'comment' !== $where ) {
		return '<span class="communitykit-reactions"' . $attrs . '>' . $toggle . '</span>';
	}

	$like = $type ? $type['emoji'] . ' ' . $type['label'] : communitykit_reactions_type( 'like' )['label'];
	$main = '<button type="button" class="communitykit-reactions__main bp-secondary-action" aria-pressed="' . ( $type ? 'true' : 'false' ) . '" hidden>' . esc_html( $like ) . '</button>';

	return ' <span class="communitykit-reactions communitykit-reactions--comment"' . $attrs . '>' . $main . $toggle . '</span> '
		. communitykit_reactions_summary_html( $activity, 'comment' );
}

/**
 * Checks an AJAX request of the module and returns the item.
 *
 * @since 1.5.0
 *
 * @return BP_Activity_Activity Ends the request with an error otherwise.
 */
function communitykit_reactions_ajax_item() {
	if ( ! is_user_logged_in() || ! check_ajax_referer( 'communitykit_reactions', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page.', 'communitykit-for-buddypress' ) ), 403 );
	}
	$activity = communitykit_reactions_activity( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 );
	if ( ! $activity || ! bp_activity_user_can_read( $activity, get_current_user_id() ) || ! communitykit_user_can_see_activity( $activity ) ) {
		wp_send_json_error( array( 'message' => __( 'This post does not exist any more.', 'communitykit-for-buddypress' ) ), 404 );
	}

	return $activity;
}

/**
 * The state the script needs after a change: the member's reaction and both
 * summaries.
 *
 * @since 1.5.0
 *
 * @param BP_Activity_Activity $activity Item.
 * @return array
 */
function communitykit_reactions_state( $activity ) {
	$mine  = communitykit_reactions_get( (int) get_current_user_id(), $activity );
	$type  = '' !== $mine ? communitykit_reactions_type( $mine ) : null;
	$where = communitykit_reactions_object_type( $activity );

	return array(
		'id'      => (int) $activity->id,
		'mine'    => $mine,
		'emoji'   => $type ? $type['emoji'] : '',
		'label'   => $type ? $type['label'] : '',
		'summary' => communitykit_reactions_summary_html( $activity, 'activity_comment' === $where ? 'comment' : 'activity' ),
	);
}

/**
 * AJAX: set, change or remove the member's reaction (POST id, reaction
 * ('' to remove), nonce).
 *
 * @since 1.5.0
 */
function communitykit_reactions_ajax_react() {
	$activity = communitykit_reactions_ajax_item();
	$reaction = isset( $_POST['reaction'] ) ? sanitize_key( wp_unslash( $_POST['reaction'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in communitykit_reactions_ajax_item().
	$user_id  = (int) get_current_user_id();

	if ( '' !== $reaction && function_exists( 'communitykit_can_interact' ) && ! communitykit_can_interact( $user_id, (int) $activity->user_id, 'react' ) ) {
		wp_send_json_error( array( 'message' => __( 'You cannot react to this post.', 'communitykit-for-buddypress' ) ), 403 );
	}

	$result = communitykit_reactions_react( $user_id, $activity, $reaction );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
	}

	wp_send_json_success( communitykit_reactions_state( $activity ) );
}

/**
 * AJAX: the state of an item (after BuddyPress's own like/unlike request).
 *
 * @since 1.5.0
 */
function communitykit_reactions_ajax_state() {
	wp_send_json_success( communitykit_reactions_state( communitykit_reactions_ajax_item() ) );
}

/**
 * AJAX: who reacted to an item, per type, 20 a page (POST id, type, page).
 * Members hidden from the viewer are neither listed nor counted.
 *
 * @since 1.5.0
 */
function communitykit_reactions_ajax_members() {
	$activity = communitykit_reactions_ajax_item();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in communitykit_reactions_ajax_item().
	$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
	$page = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	$summary = communitykit_reactions_summary( $activity );
	$list    = communitykit_reactions_members(
		$activity,
		null,
		array(
			'type' => $type,
			'page' => $page,
		)
	);

	$tabs = array();
	foreach ( $summary['counts'] as $key => $count ) {
		$info   = communitykit_reactions_type( $key );
		$tabs[] = array(
			'key'   => $key,
			'emoji' => $info['emoji'],
			'label' => $info['label'],
			'count' => (int) $count,
		);
	}

	$members = array();
	foreach ( $list['members'] as $member ) {
		$info      = communitykit_reactions_type( $member['reaction'] );
		$members[] = array(
			'name'   => html_entity_decode( (string) bp_core_get_user_displayname( $member['id'] ), ENT_QUOTES, 'UTF-8' ),
			'url'    => bp_members_get_user_url( $member['id'] ),
			'avatar' => bp_core_fetch_avatar(
				array(
					'item_id' => $member['id'],
					'type'    => 'thumb',
					'width'   => 32,
					'height'  => 32,
					'html'    => false,
				)
			),
			'emoji'  => $info['emoji'],
			'label'  => $info['label'],
		);
	}

	wp_send_json_success(
		array(
			'total'   => (int) $summary['total'],
			'tabs'    => $tabs,
			'type'    => $type,
			'page'    => $page,
			'more'    => $list['more'],
			'members' => $members,
		)
	);
}
