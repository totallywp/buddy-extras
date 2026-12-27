<?php
/**
 * Link Previews: the cards under posts, the preview while writing (a composer
 * tool of the interface layer), saving, and "Remove preview". Loaded only
 * while the module is on.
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
function communitykit_link_previews_setup() {
	add_action( 'bp_activity_add', 'communitykit_link_previews_on_add', 20, 2 );
	add_action( 'communitykit_activity_edited', 'communitykit_link_previews_on_edit', 10, 1 );
	add_action( communitykit_is_nouveau() ? 'bp_after_activity_entry_content' : 'bp_activity_entry_content', 'communitykit_link_previews_print_card' );
	add_filter( 'bp_embed_oembed_html', 'communitykit_link_previews_note_embed', 99, 2 );
	add_action( 'wp_ajax_communitykit_link_preview', 'communitykit_link_previews_ajax_preview' );
	add_action( 'wp_ajax_communitykit_link_preview_remove', 'communitykit_link_previews_ajax_remove' );
	add_action( 'admin_post_communitykit_link_preview_remove', 'communitykit_link_previews_admin_post_remove' );
	add_action( 'wp_enqueue_scripts', 'communitykit_link_previews_register_assets', 5 );
	add_action( 'wp_enqueue_scripts', 'communitykit_link_previews_enqueue_style', 20 );

	communitykit_register_composer_tool(
		'link-preview',
		array(
			'label'  => function () {
				return __( 'Link preview', 'communitykit-for-buddypress' );
			},
			'order'  => 30,
			'module' => 'link_previews',
			// No button: the card appears under the text field by itself.
			'render' => function () {
				return '<span class="communitykit-composer-tool--link-preview" data-communitykit-tool="link-preview" hidden></span>';
			},
			'script' => 'communitykit_link_previews',
			'style'  => 'communitykit_link_previews',
		)
	);
	// "Remove preview" under posts, wherever entries appear (logged-in members).
	communitykit_ui_enqueue_for( 'communitykit_link_previews', 'script' );
}

/**
 * Registers the script and style.
 *
 * @since 1.5.0
 */
function communitykit_link_previews_register_assets() {
	wp_register_style( 'communitykit_link_previews', COMMUNITYKIT_URL . 'assets/css/link-previews.css', array(), COMMUNITYKIT_VERSION );
	// The interface layer's composer script: the text field (communityKit.composer.field()).
	wp_register_script( 'communitykit_link_previews', COMMUNITYKIT_URL . 'assets/js/link-previews.js', array( 'jquery', 'communitykit_composer' ), COMMUNITYKIT_VERSION, true );
	wp_localize_script(
		'communitykit_link_previews',
		'communityKitLinkPreviews',
		array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => is_user_logged_in() ? wp_create_nonce( 'communitykit_link_preview' ) : '',
			// For the loading box: room for a picture, and no box for a link that becomes a player.
			'pictures' => 'none' !== communitykit_get_setting( 'link_previews_images' ),
			'embeds'   => is_user_logged_in() ? communitykit_link_previews_embed_patterns() : array(),
			'strings'  => array(
				'remove'  => __( 'Remove preview', 'communitykit-for-buddypress' ),
				'removed' => __( 'Preview removed.', 'communitykit-for-buddypress' ),
				'loading' => __( 'Loading the link preview…', 'communitykit-for-buddypress' ),
				'error'   => __( 'The preview could not be removed. Please try again.', 'communitykit-for-buddypress' ),
			),
		)
	);
}

/**
 * The cards' style, for everyone, on the pages where posts appear.
 *
 * @since 1.5.0
 */
function communitykit_link_previews_enqueue_style() {
	if ( communitykit_ui_is_screen() ) {
		wp_enqueue_style( 'communitykit_link_previews' );
	}
}

/**
 * Whether the current request should fetch a preview for a new post: a member
 * posting their own update (not an import or another plugin's activity).
 *
 * @since 1.5.0
 *
 * @param array $args bp_activity_add() arguments.
 * @return bool
 */
function communitykit_link_previews_fetch_on_save( array $args ) {
	$fetch = isset( $args['type'] ) && 'activity_update' === $args['type']
		&& ! empty( $args['user_id'] ) && get_current_user_id() === (int) $args['user_id'];

	/**
	 * Whether a new activity gets a preview of its first link.
	 *
	 * @since 1.5.0
	 *
	 * @param bool  $fetch Updates a member posts themselves.
	 * @param array $args  bp_activity_add() arguments.
	 */
	return (bool) apply_filters( 'communitykit_link_previews_fetch_on_save', $fetch, $args );
}

/**
 * A new post: the preview of its first link (from the cache when it was
 * shown while writing), unless the author removed it.
 *
 * @since 1.5.0
 *
 * @param array $args        bp_activity_add() arguments.
 * @param int   $activity_id New post.
 */
function communitykit_link_previews_on_add( $args, $activity_id ) {
	if ( ! $activity_id || ! communitykit_link_previews_fetch_on_save( (array) $args ) ) {
		return;
	}
	// Inside BuddyPress's post_update request, whose nonce it checked.
	$off = ! empty( $_POST['communitykit_link_preview_off'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- BuddyPress checked the post form's nonce; a flag only.
	communitykit_link_previews_attach( (int) $activity_id, isset( $args['content'] ) ? (string) $args['content'] : '', $off );
}

/**
 * An edited post (Edit Activity): a new first link gets its card, a link
 * that went takes its card along.
 *
 * @since 1.5.0
 *
 * @param BP_Activity_Activity $activity Post.
 */
function communitykit_link_previews_on_edit( $activity ) {
	if ( ! empty( $activity->id ) && 'activity_update' === $activity->type ) {
		communitykit_link_previews_attach( (int) $activity->id, (string) $activity->content );
	}
}

/**
 * The URLs BuddyPress turned into an embed on this page: they get no card.
 *
 * @since 1.5.0
 *
 * @param string|null $url Set to note one.
 * @return string[]
 */
function communitykit_link_previews_embedded( $url = null ) {
	static $urls = array();
	if ( null !== $url ) {
		$urls[ $url ] = true;
	}
	return array_keys( $urls );
}

/**
 * Notes an embed BuddyPress made.
 *
 * @since 1.5.0
 *
 * @param string $html Embed.
 * @param string $url  URL.
 * @return string
 */
function communitykit_link_previews_note_embed( $html, $url ) {
	if ( '' !== trim( (string) $html ) ) {
		communitykit_link_previews_embedded( (string) $url );
	}
	return $html;
}

/**
 * Whether a member may remove a post's preview: its author, or who may
 * delete it.
 *
 * @since 1.5.0
 *
 * @param BP_Activity_Activity|object|null $activity Post.
 * @param int                              $user_id  Member.
 * @return bool
 */
function communitykit_link_previews_user_can_remove( $activity, $user_id ) {
	if ( ! $user_id || ! is_object( $activity ) || empty( $activity->id ) ) {
		return false;
	}
	if ( (int) $activity->user_id === (int) $user_id ) {
		return true;
	}
	return function_exists( 'bp_activity_user_can_delete' ) && get_current_user_id() === (int) $user_id && bp_activity_user_can_delete( $activity );
}

/**
 * Prints the card of the current entry, after its text.
 *
 * @since 1.5.0
 */
function communitykit_link_previews_print_card() {
	global $activities_template;
	$activity = isset( $activities_template->activity ) ? $activities_template->activity : null;
	if ( ! is_object( $activity ) || empty( $activity->id ) ) {
		return;
	}
	$preview = communitykit_link_previews_for_activity( (int) $activity->id );
	if ( ! $preview || in_array( $preview['url'], communitykit_link_previews_embedded(), true ) ) {
		return;
	}

	$extra = '';
	if ( communitykit_link_previews_user_can_remove( $activity, get_current_user_id() ) ) {
		$url    = wp_nonce_url(
			add_query_arg(
				array(
					'action'      => 'communitykit_link_preview_remove',
					'activity_id' => (int) $activity->id,
				),
				admin_url( 'admin-post.php' )
			),
			'communitykit_link_preview_remove_' . (int) $activity->id
		);
		$extra .= '<a class="communitykit-link-preview__remove" href="' . esc_url( $url ) . '" role="button" data-activity-id="' . esc_attr( (string) $activity->id ) . '">' . esc_html__( 'Remove preview', 'communitykit-for-buddypress' ) . '</a>';
	}
	wp_enqueue_style( 'communitykit_link_previews' );

		echo wp_kses( communitykit_link_previews_card_html( $preview, $extra ), communitykit_allowed_html() );
}

/**
 * Counts a fetch against a member's limit; false when the limit is reached.
 *
 * @since 1.5.0
 *
 * @param int $user_id Member.
 * @return bool
 */
function communitykit_link_previews_rate_ok( $user_id ) {
	$key   = 'communitykit_lp_rate_' . (int) $user_id;
	$limit = max( 1, (int) communitykit_get_setting( 'link_previews_rate_limit' ) );
	$state = get_transient( $key );
	$state = is_array( $state ) && isset( $state['count'], $state['start'] ) ? $state : array(
		'count' => 0,
		'start' => time(),
	);
	if ( $state['count'] >= $limit ) {
		return false;
	}
	++$state['count'];
	set_transient( $key, $state, max( 1, 600 - ( time() - (int) $state['start'] ) ) );
	return true;
}

/**
 * AJAX, while writing: the card of the text's first link.
 *
 * @since 1.5.0
 */
function communitykit_link_previews_ajax_preview() {
	if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
		wp_send_json_error( array( 'message' => __( 'Bad request.', 'communitykit-for-buddypress' ) ), 405 );
	}
	if ( ! check_ajax_referer( 'communitykit_link_preview', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page and try again.', 'communitykit-for-buddypress' ) ), 403 );
	}
	$user_id = get_current_user_id();
	if ( ! $user_id || ! bp_is_active( 'activity' ) || ( function_exists( 'bp_is_user_spammer' ) && bp_is_user_spammer( $user_id ) ) ) {
		wp_send_json_error( array( 'message' => __( 'You can\'t do that.', 'communitykit-for-buddypress' ) ), 403 );
	}

	$text = isset( $_POST['text'] ) && is_string( $_POST['text'] ) ? wp_unslash( $_POST['text'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only searched for URLs, which are checked before any use.
	$text = substr( $text, 0, 10000 );
	$url  = communitykit_link_previews_first_url( $text );
	if ( '' === $url ) {
		wp_send_json_success( array( 'url' => '' ) );
	}

	if ( ! communitykit_link_previews_is_cached( $url ) && ! communitykit_link_previews_rate_ok( $user_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Too many link previews for now. Please try again in a few minutes.', 'communitykit-for-buddypress' ) ), 429 );
	}

	$preview = communitykit_link_previews_get( $url );
	if ( is_wp_error( $preview ) ) {
		wp_send_json_success( array( 'url' => '' ) );
	}

	wp_send_json_success(
		array(
			'url'  => $url,
			'html' => communitykit_link_previews_card_html( $preview ),
		)
	);
}

/**
 * Checks a removal request; ends it when refused.
 *
 * @since 1.5.0
 *
 * @param bool $json Answer JSON (AJAX) or a page.
 * @return int The post.
 */
function communitykit_link_previews_check_remove( $json ) {
	$id       = isset( $_REQUEST['activity_id'] ) ? absint( $_REQUEST['activity_id'] ) : 0;
	$nonce    = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
	$activity = new BP_Activity_Activity( $id );
	$error    = '';
	if ( ! $id || ! wp_verify_nonce( $nonce, 'communitykit_link_preview_remove_' . $id ) ) {
		$error = __( 'Your session has expired. Please reload the page and try again.', 'communitykit-for-buddypress' );
	} elseif ( empty( $activity->id ) || ! communitykit_link_previews_user_can_remove( $activity, get_current_user_id() ) ) {
		$error = __( 'You can\'t do that.', 'communitykit-for-buddypress' );
	}
	if ( '' !== $error ) {
		if ( $json ) {
			wp_send_json_error( array( 'message' => $error ), 403 );
		}
		wp_die( esc_html( $error ), '', array( 'response' => 403 ) );
	}
	return $id;
}

/**
 * AJAX: removes a post's preview.
 *
 * @since 1.5.0
 */
function communitykit_link_previews_ajax_remove() {
	$id      = communitykit_link_previews_check_remove( true );
	$preview = communitykit_link_previews_for_activity( $id );
	communitykit_link_previews_remove( $id, $preview ? $preview['url'] : '' );
	wp_send_json_success( array( 'id' => $id ) );
}

/**
 * Without JavaScript: the link removes the preview and comes back.
 *
 * @since 1.5.0
 */
function communitykit_link_previews_admin_post_remove() {
	$id      = communitykit_link_previews_check_remove( false );
	$preview = communitykit_link_previews_for_activity( $id );
	communitykit_link_previews_remove( $id, $preview ? $preview['url'] : '' );
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : bp_activity_get_permalink( $id ) );
	exit;
}
