<?php
/**
 * Edit Activity: members edit their own updates and replies in place.
 * Replaces the BuddyPress Edit Activity plugin (BuddyBoss,
 * buddypress-edit-activity 1.1.1, abandoned).
 *
 * - "Edit" buttons in the activity entry's meta (bp_activity_entry_meta)
 *   and in a reply's options (bp_activity_comment_options), for the posts
 *   communitykit_edit_activity_user_can() allows: the setting "Who can edit"
 *   (members their own, admins any; or admins only), "Updates" and
 *   "Replies", a time limit after posting, which admins may skip.
 * - The button opens an edit form in place of the text (AJAX
 *   communitykit_edit_activity_form): the text as typed (mention links back
 *   to @name, entities and emoji decoded) and the fields of whatever else a
 *   post holds (see "What else a post holds" below).
 * - Saving (AJAX communitykit_edit_activity_save) checks the nonce and the
 *   permission again, saves the text through BuddyPress (its filters clean
 *   it, link @mentions, encode emoji; only newly mentioned members are
 *   notified), has what else was sent stored, records when and by whom (activity meta communitykit_edited, communitykit_edited_by)
 *   and answers the entry as the stream shows it, which the script puts in
 *   place.
 * - "Edited …" under an edited post's or reply's text.
 *
 * No edit history is kept: an edit replaces the text, as in the old plugin
 * and in BuddyPress (a member who edits something out expects it gone).
 *
 * What else a post holds. This module edits text. Anything more (a module's
 * or another plugin's pictures, files, a place, ...) takes part through
 * these hooks, each documented where it is applied:
 *
 * - the form: action communitykit_edit_activity_enqueue (scripts and
 *   styles) and filter communitykit_edit_activity_fields (the fields,
 *   between the text and the message line);
 * - the text: filter communitykit_edit_activity_html (its HTML before
 *   editing);
 * - saving, in this order: filter communitykit_edit_activity_prepare (check
 *   what was sent, or refuse), filter communitykit_edit_activity_holds_content
 *   (does the post hold anything besides text?) with
 *   communitykit_edit_activity_empty_message, then, once the text is saved,
 *   filter communitykit_edit_activity_store and action
 *   communitykit_edit_activity_stored (delete what is no longer needed).
 *
 * They run only for a member who may edit the post; nonces and permissions
 * are checked here. The form's script has DOM events for its fields, see
 * assets/js/edit-activity.js.
 *
 * @package CommunityKit
 * @since 1.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activity meta: when a post or reply was last edited (GMT, MySQL format).
 */
const COMMUNITYKIT_EDITED_META = 'communitykit_edited';

/**
 * Activity meta: who edited it last (user id).
 */
const COMMUNITYKIT_EDITED_BY_META = 'communitykit_edited_by';

/**
 * Nonce action of the edit requests.
 */
const COMMUNITYKIT_EDIT_ACTIVITY_NONCE = 'communitykit_edit_activity';

/**
 * Hooks the module. Called on bp_include while it is active.
 *
 * @since 1.2.0
 */
function communitykit_edit_activity_setup() {
	// The Edit buttons, through the interface layer (includes/core/ui/):
	// printed under posts and replies in every pack, its script loaded with
	// the page in Nouveau and with the first button in Legacy, as before.
	communitykit_register_entry_action(
		'edit',
		array(
			'where'   => 'both',
			'order'   => 10,
			'module'  => 'edit_activity',
			'show'    => 'communitykit_edit_activity_user_can',
			'render'  => 'communitykit_edit_activity_button_html',
			'enqueue' => 'communitykit_edit_activity_enqueue',
		)
	);
	add_action( 'wp_ajax_communitykit_edit_activity_form', 'communitykit_edit_activity_ajax_form' );
	add_action( 'wp_ajax_communitykit_edit_activity_save', 'communitykit_edit_activity_ajax_save' );
	add_filter( 'bp_get_activity_content_body', 'communitykit_edit_activity_content_marker', 30 );
	add_action( 'bp_activity_entry_content', 'communitykit_edit_activity_no_text_marker', 11 );
	add_filter( 'bp_activity_comment_content', 'communitykit_edit_activity_comment_marker', 30, 2 );
}

/*
 * ---------------------------------------------------------------------------
 * Who may edit
 * ---------------------------------------------------------------------------
 */

/**
 * Whether a member may edit a post or reply.
 *
 * - Only updates (activity_update, also in groups and on Walls) and replies
 *   (activity_comment), each while its setting is on; not spam; not by a
 *   member marked as a spammer.
 * - "Who can edit" `author`: members their own, admins (bp_moderate) any;
 *   `admin`: admins only.
 * - Not a post without text, unless something says it holds more (filter
 *   communitykit_edit_activity_holds_content).
 * - The time limit (minutes after posting; 0 = none) applies to admins too
 *   unless "Admins can always edit" is on.
 *
 * @since 1.2.0
 *
 * @param object|null $activity Activity item (id, user_id, type, content, date_recorded, is_spam).
 * @param int|null    $user_id  Member; null = the current user.
 * @return bool
 */
function communitykit_edit_activity_user_can( $activity, $user_id = null ) {
	$user_id = null === $user_id ? (int) get_current_user_id() : (int) $user_id;
	$can     = false;

	if ( $user_id > 0 && is_object( $activity ) && ! empty( $activity->id ) && empty( $activity->is_spam ) && ! bp_is_user_spammer( $user_id ) ) {
		$settings = communitykit_get_settings();
		$type     = isset( $activity->type ) ? (string) $activity->type : '';
		$is_admin = communitykit_edit_activity_is_admin( $user_id );
		$can      = ( 'activity_update' === $type && $settings['edit_activity_updates'] ) || ( 'activity_comment' === $type && $settings['edit_activity_comments'] );

		if ( $can && ! $is_admin ) {
			$can = 'author' === $settings['edit_activity_access'] && (int) $activity->user_id === $user_id;
		}

		if ( $can && '' === trim( (string) $activity->content ) && ! communitykit_edit_activity_holds_content( $activity ) ) {
			$can = false;
		}

		$timeout = (int) $settings['edit_activity_timeout'];
		if ( $can && $timeout > 0 && ( ! $is_admin || ! $settings['edit_activity_admins_unlimited'] ) ) {
			$posted = strtotime( (string) $activity->date_recorded . ' UTC' );
			$can    = false !== $posted && ( time() - $posted ) < $timeout * MINUTE_IN_SECONDS;
		}
	}

	/**
	 * Filters whether a member may edit a post or reply.
	 *
	 * @since 1.2.0
	 *
	 * @param bool   $can      Whether they may.
	 * @param object $activity Activity item.
	 * @param int    $user_id  Member.
	 */
	return (bool) apply_filters( 'communitykit_edit_activity_user_can', $can, $activity, $user_id );
}

/**
 * Whether a member counts as an admin for editing: may moderate BuddyPress
 * (site admins, network admins).
 *
 * @since 1.2.0
 *
 * @param int $user_id Member.
 * @return bool
 */
function communitykit_edit_activity_is_admin( $user_id ) {
	return user_can( (int) $user_id, 'bp_moderate' ) || is_super_admin( (int) $user_id );
}

/**
 * Whether a post or reply holds anything besides its text.
 *
 * @since 1.6.0
 *
 * @param object     $activity Activity item.
 * @param array|null $prepared What an edit is about to store; null = the post as it is.
 * @return bool
 */
function communitykit_edit_activity_holds_content( $activity, $prepared = null ) {
	/**
	 * Filters whether a post or reply holds anything besides its text, so it
	 * may be without text. Asked only when the text is empty: before the Edit
	 * button is shown ($prepared null: the post as it is stored) and while an
	 * edit is saved ($prepared: the post as it will be after it).
	 *
	 * Return true when it holds something of yours, else $holds unchanged.
	 *
	 * @since 1.6.0
	 *
	 * @param bool       $holds    Whether it does.
	 * @param object     $activity Activity item.
	 * @param array|null $prepared What communitykit_edit_activity_prepare returned; null outside a save.
	 */
	return (bool) apply_filters( 'communitykit_edit_activity_holds_content', false, $activity, $prepared );
}

/*
 * ---------------------------------------------------------------------------
 * Buttons and script
 * ---------------------------------------------------------------------------
 */

/**
 * The Edit button of a post or reply (the interface layer's render
 * callback; the layer checked communitykit_edit_activity_user_can()).
 *
 * - Buddy Classic (`theme`): the `<button>` since 1.2.0, which the theme
 *   styles as `.communitykit-edit-button`; in a reply the link of
 *   bp-legacy, which takes the look of the Reply and Delete beside it.
 * - bp-legacy (`legacy`): a link with `role="button"`, as the pack prints
 *   its Favorite and Delete: the pack styles `#buddypress a.button` and
 *   `div.activity-meta a`, not a `<button>`, so only a link takes their
 *   look (and a theme's rules for them). A reply's is a link like its
 *   Delete.
 * - Nouveau (`nouveau`): in a `div.generic-button`, an icon link like its
 *   Favorite and Delete (a pencil, drawn by edit-activity.css on the pack's
 *   Dashicons `::before`), with the word for screen readers and as the
 *   pack's tooltip; a reply's is a text link like its Reply and Delete. Its
 *   aria-label keeps the name "Edit" while focused (the tooltip's `::after`
 *   would add its text to the name).
 *
 * Every flavour keeps the class `communitykit-edit-button`, the data
 * attributes and `aria-expanded` that edit-activity.js uses; the script
 * gives the links the keys of a button (Space).
 *
 * @since 1.5.0
 * @since 1.5.0 Takes the pack's markup in bp-legacy and Nouveau.
 *
 * @param object $activity Post or reply.
 * @param string $where    `activity` or `comment`.
 * @param string $flavour  `theme`, `legacy` or `nouveau`; default: the
 *                         interface layer's (communitykit_ui_flavour()).
 * @return string
 */
function communitykit_edit_activity_button_html( $activity, $where = 'activity', $flavour = '' ) {
	$flavour = '' !== (string) $flavour ? (string) $flavour : communitykit_ui_flavour();
	$label   = __( 'Edit', 'communitykit-for-buddypress' );
	$data    = sprintf(
		'data-communitykit-edit-activity="%1$d"%2$s aria-expanded="false"',
		(int) $activity->id,
		'comment' === $where ? ' data-communitykit-edit-comment="1"' : ''
	);

	if ( 'nouveau' === $flavour ) {
		if ( 'comment' === $where ) {
			return '<div class="generic-button"><a href="#" role="button" class="bp-secondary-action communitykit-edit-button communitykit-edit-button--link" ' . $data . '>' . esc_html( $label ) . '</a></div>';
		}

		return '<div class="generic-button"><a href="#" role="button" class="button bp-secondary-action bp-tooltip communitykit-edit-button communitykit-edit-button--icon" data-bp-tooltip="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '" ' . $data . '><span class="bp-screen-reader-text">' . esc_html( $label ) . '</span></a></div>';
	}

	// In a reply also with Buddy Classic: its Reply and Delete are links too.
	if ( 'legacy' === $flavour || 'comment' === $where ) {
		return ' <a href="#" role="button" class="' . ( 'comment' === $where ? '' : 'button ' ) . 'bp-secondary-action communitykit-edit-button communitykit-edit-button--link" ' . $data . '>' . esc_html( $label ) . '</a>';
	}

	return sprintf(
		'<button type="button" class="button bp-secondary-action communitykit-edit-button" data-communitykit-edit-activity="%1$d" aria-expanded="false">%2$s</button>',
		(int) $activity->id,
		esc_html__( 'Edit', 'communitykit-for-buddypress' )
	);
}

/**
 * Prints the Edit button of a post (activity loop).
 *
 * @since 1.2.0
 * @since 1.5.0 No longer hooked: the interface layer prints the button
 *              (communitykit_edit_activity_button_html()). Kept for themes
 *              that call it.
 */
function communitykit_edit_activity_button() {
	global $activities_template;

	$activity = $activities_template->activity ?? null;
	if ( ! is_object( $activity ) || ! communitykit_edit_activity_user_can( $activity ) ) {
		return;
	}

	communitykit_edit_activity_enqueue();
	echo wp_kses( communitykit_edit_activity_button_html( $activity, 'activity' ), communitykit_allowed_html() );
}

/**
 * Prints the Edit button of a reply (comment loop).
 *
 * @since 1.2.0
 * @since 1.5.0 No longer hooked, see communitykit_edit_activity_button().
 */
function communitykit_edit_activity_comment_button() {
	$comment = bp_activity_current_comment();
	if ( ! is_object( $comment ) || empty( $comment->id ) ) {
		return;
	}
	if ( empty( $comment->type ) ) {
		$comment->type = 'activity_comment';
	}
	if ( ! communitykit_edit_activity_user_can( $comment ) ) {
		return;
	}

	communitykit_edit_activity_enqueue();
	echo wp_kses( communitykit_edit_activity_button_html( $comment, 'comment' ), communitykit_allowed_html() );
}

/**
 * Enqueues the edit script and style (once a button is printed), with those
 * of the form's other fields.
 *
 * @since 1.2.0
 */
function communitykit_edit_activity_enqueue() {
	if ( wp_script_is( 'communitykit_edit_activity', 'enqueued' ) ) {
		return;
	}

	/**
	 * Fires when the edit form's script and style are about to be loaded, once
	 * per page: enqueue here what your fields in the form need. The form itself
	 * comes later, in an AJAX answer, which loads no scripts.
	 *
	 * @since 1.6.0
	 */
	do_action( 'communitykit_edit_activity_enqueue' );

	wp_enqueue_style( 'communitykit_edit_activity', COMMUNITYKIT_URL . 'assets/css/edit-activity.css', array(), COMMUNITYKIT_VERSION );
	wp_enqueue_script( 'communitykit_edit_activity', COMMUNITYKIT_URL . 'assets/js/edit-activity.js', array( 'jquery' ), COMMUNITYKIT_VERSION, true );
	wp_localize_script(
		'communitykit_edit_activity',
		'CommunityKitEditActivity',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( COMMUNITYKIT_EDIT_ACTIVITY_NONCE ),
			'strings' => array(
				'loading' => __( 'Loading the edit form…', 'communitykit-for-buddypress' ),
				'saving'  => __( 'Saving…', 'communitykit-for-buddypress' ),
				'saved'   => __( 'Your changes were saved.', 'communitykit-for-buddypress' ),
				'cancel'  => __( 'Editing cancelled.', 'communitykit-for-buddypress' ),
				'error'   => __( 'Something went wrong. Please try again.', 'communitykit-for-buddypress' ),
				'wait'    => __( 'Please wait a moment, then save again.', 'communitykit-for-buddypress' ),
				'confirm' => __( 'Discard your changes?', 'communitykit-for-buddypress' ),
			),
		)
	);
}

/*
 * ---------------------------------------------------------------------------
 * The text in the edit box
 * ---------------------------------------------------------------------------
 */

/**
 * The text of a post or reply as the member typed it, for the edit box:
 *
 * @mention links back to @name, an outer paragraph removed, HTML entities
 * (also the emoji BuddyPress encodes) decoded. Multibyte text (CJK, emoji)
 * is kept as it is.
 *
 * @since 1.2.0
 *
 * @param object $activity Activity item (id, content).
 * @return string
 */
function communitykit_edit_activity_text( $activity ) {
	/**
	 * Filters the text put in the edit box.
	 *
	 * @since 1.2.0
	 *
	 * @param string $text     Text.
	 * @param object $activity Activity item.
	 */
	return (string) apply_filters( 'communitykit_edit_activity_text', trim( html_entity_decode( communitykit_edit_activity_html( $activity ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), $activity );
}

/**
 * The stored text of a post or reply made ready for editing, still as HTML
 * (entities not decoded): unslashed, @mention links back to @name, an outer
 * paragraph removed. communitykit_edit_activity_text() decodes it for the
 * plain box; the Rich Text Editor turns it into its stored form.
 *
 * @since 1.5.0
 *
 * @param object $activity Activity item (id, content).
 * @return string HTML.
 */
function communitykit_edit_activity_html( $activity ) {
	/**
	 * Filters the stored text of a post or reply before it is made ready for
	 * editing. Leave out markup here that the member did not write (a link
	 * put into the text for something the form shows as a field); mention
	 * links, empty paragraphs and the outer paragraph are handled after it.
	 *
	 * @since 1.6.0
	 *
	 * @param string $content  HTML, unslashed.
	 * @param object $activity Activity item (id, content).
	 */
	$content = (string) apply_filters( 'communitykit_edit_activity_html', stripslashes( (string) $activity->content ), $activity );

	$content = communitykit_edit_activity_unlink_mentions( $content );

	// Empty paragraphs (left by removed links) and one outer paragraph.
	$content = trim( communitykit_edit_activity_preg( '#<p>\s*</p>#i', '', $content ) );
	if ( 1 === preg_match( '#^<p>(.*)</p>$#is', $content, $outer ) && false === stripos( $outer[1], '<p' ) ) {
		$content = $outer[1];
	}

	return trim( $content );
}

/**
 * Turns @mention links (a link whose text starts with @) back into the
 * plain @name BuddyPress links again on save. Other links stay.
 *
 * @since 1.2.0
 *
 * @param string $content HTML.
 * @return string
 */
function communitykit_edit_activity_unlink_mentions( $content ) {
	return communitykit_edit_activity_preg( '#<a\b[^>]*>\s*(@[^<\s]+)\s*</a>#iu', '$1', $content );
}

/**
 * Runs preg_replace() and keeps the text when it fails (invalid UTF-8).
 *
 * @since 1.2.0
 * @access private
 *
 * @param string $pattern     Pattern.
 * @param string $replacement Replacement.
 * @param string $subject     Text.
 * @return string
 */
function communitykit_edit_activity_preg( $pattern, $replacement, $subject ) {
	$result = preg_replace( $pattern, $replacement, $subject );

	return is_string( $result ) ? $result : $subject;
}

/*
 * ---------------------------------------------------------------------------
 * Saving
 * ---------------------------------------------------------------------------
 */

/**
 * Saves an edit of a post or reply: its text, and what else the hooks of
 * communitykit_edit_activity_save_edit() store.
 *
 * The text goes through BuddyPress's own save filters (kses, balanced
 * tags, emoji, @mention links), as when it was posted; members mentioned
 * only now are notified, those mentioned before are not again.
 *
 * @since 1.2.0
 *
 * @param int        $activity_id Activity id.
 * @param string     $text        New text (unslashed).
 * @param int[]|null $keep        Row ids of the attached items that stay, in order; null keeps them all.
 * @param int[]      $uploads     Attachment ids of the editor's pending uploads to add.
 * @param int|null   $user_id     Editor; null = the current user.
 * @return array{activity: BP_Activity_Activity, added: int[], removed: int[]}|WP_Error
 */
function communitykit_edit_activity_save( $activity_id, $text, $keep = null, $uploads = array(), $user_id = null ) {
	return communitykit_edit_activity_save_edit(
		$activity_id,
		array(
			'text'    => $text,
			'user_id' => $user_id,
			'keep'    => $keep,
			'uploads' => $uploads,
		)
	);
}

/**
 * Saves an edit. communitykit_edit_activity_save() with the fields the form
 * sent.
 *
 * @since 1.6.0
 * @access private
 *
 * @param int                  $activity_id Activity id.
 * @param array<string, mixed> $edit        See the filter communitykit_edit_activity_prepare.
 * @return array{activity: BP_Activity_Activity, added: int[], removed: int[]}|WP_Error
 */
function communitykit_edit_activity_save_edit( $activity_id, $edit ) {
	$edit = array_merge(
		array(
			'text'    => '',
			'user_id' => null,
			'fields'  => array(),
			'keep'    => null,
			'uploads' => array(),
		),
		$edit
	);

	$edit['user_id'] = null === $edit['user_id'] ? (int) get_current_user_id() : (int) $edit['user_id'];
	$edit['text']    = trim( (string) $edit['text'] );

	$text     = $edit['text'];
	$user_id  = $edit['user_id'];
	$activity = new BP_Activity_Activity( (int) $activity_id );

	if ( empty( $activity->id ) ) {
		return new WP_Error( 'communitykit_edit_missing', __( 'This post no longer exists.', 'communitykit-for-buddypress' ), array( 'status' => 404 ) );
	}
	if ( ! communitykit_edit_activity_user_can( $activity, $user_id ) ) {
		return new WP_Error( 'communitykit_edit_forbidden', __( 'You can\'t edit this post (any more).', 'communitykit-for-buddypress' ), array( 'status' => 403 ) );
	}

	/**
	 * Filters what an edit is about to store besides the text. The first step
	 * of a save: the member may edit this post, nothing is saved yet.
	 *
	 * Check what was sent for your fields, and add what you need later under a
	 * key of your own ($prepared['my-plugin'] = ...): the other steps get it.
	 * Return a WP_Error to refuse the edit; its message is shown in the form
	 * (error data 'status': the HTTP status, default 400). Pass on a WP_Error
	 * you are given.
	 *
	 * @since 1.6.0
	 *
	 * @param array|WP_Error       $prepared What will be stored, by plugin or module.
	 * @param BP_Activity_Activity $activity The post or reply, as it is stored.
	 * @param array                $edit     {
	 *     The edit.
	 *
	 *     @type string     $text    New text.
	 *     @type int        $user_id Who edits.
	 *     @type array      $fields  The form's other named fields as they were sent: unslashed, not
	 *                               sanitized. Empty when the save was called from PHP.
	 *     @type int[]|null $keep    From communitykit_edit_activity_save(): row ids of the attached
	 *                               items that stay, in order; null keeps them all.
	 *     @type int[]      $uploads From communitykit_edit_activity_save(): attachment ids to add.
	 * }
	 */
	$prepared = apply_filters( 'communitykit_edit_activity_prepare', array(), $activity, $edit );
	if ( is_wp_error( $prepared ) ) {
		return $prepared;
	}
	$prepared = (array) $prepared;

	if ( '' === trim( wp_strip_all_tags( $text ) ) && ! communitykit_edit_activity_holds_content( $activity, $prepared ) ) {
		/**
		 * Filters what the member reads when an edit would leave a post or
		 * reply without any content.
		 *
		 * @since 1.6.0
		 *
		 * @param string               $message  Message.
		 * @param BP_Activity_Activity $activity The post or reply.
		 * @param int                  $user_id  Who edits.
		 */
		$message = (string) apply_filters( 'communitykit_edit_activity_empty_message', __( 'Write something.', 'communitykit-for-buddypress' ), $activity, $user_id );

		return new WP_Error( 'communitykit_edit_empty', $message, array( 'status' => 400 ) );
	}

	$old_content = (string) $activity->content;
	$mentioned   = bp_activity_do_mentions() ? bp_activity_find_mentions( stripslashes( $old_content ) ) : array();
	$mentioned   = is_array( $mentioned ) ? $mentioned : array();
	$notify      = function ( $send, $usernames = array(), $mentioned_id = 0 ) use ( $mentioned ) {
		unset( $usernames );
		return $send && ! isset( $mentioned[ (int) $mentioned_id ] );
	};
	$no_text     = '' === $text ? '__return_false' : null;

	// BuddyPress stores activity text with slashes, as its forms send it.
	$activity->content = wp_slash( $text );

	// BuddyPress turns mention notifications off for the rest of the request
	// whenever an existing item is saved (a blanket __return_false, added
	// during save()); lift it just for this save, so members mentioned for
	// the first time hear of it, and put it back afterwards as BuddyPress
	// would have.
	$lift = function () {
		remove_filter( 'bp_activity_at_name_do_notifications', '__return_false' );
	};
	add_action( 'bp_activity_after_save', $lift, 0 );
	add_filter( 'bp_activity_at_name_do_notifications', $notify, 10, 3 );
	if ( $no_text ) {
		add_filter( 'bp_activity_type_requires_content', $no_text );
	}
	$saved = $activity->save();
	remove_action( 'bp_activity_after_save', $lift, 0 );
	remove_filter( 'bp_activity_at_name_do_notifications', $notify, 10 );
	add_filter( 'bp_activity_at_name_do_notifications', '__return_false' );
	if ( $no_text ) {
		remove_filter( 'bp_activity_type_requires_content', $no_text );
	}

	if ( ! $saved || is_wp_error( $saved ) ) {
		return new WP_Error( 'communitykit_edit_not_saved', __( 'Your changes could not be saved.', 'communitykit-for-buddypress' ), array( 'status' => 500 ) );
	}

	$result = array(
		'activity' => $activity,
		'added'    => array(),
		'removed'  => array(),
	);

	/**
	 * Filters the result of an edit, right after the text was saved: store
	 * here what you prepared. Don't delete files yet, see
	 * communitykit_edit_activity_stored.
	 *
	 * @since 1.6.0
	 *
	 * @param array                $result   activity, added (attachment ids), removed (row ids): add yours and return it.
	 * @param BP_Activity_Activity $activity The saved post or reply.
	 * @param array                $prepared What communitykit_edit_activity_prepare returned.
	 * @param int                  $user_id  Who edits.
	 */
	$result = array_merge( $result, (array) apply_filters( 'communitykit_edit_activity_store', $result, $activity, $prepared, $user_id ) );

	/**
	 * Fires once everything of an edit is stored. The place to delete files
	 * the post no longer uses: by now it holds all it will hold, so it is not
	 * taken for an empty one when its last file goes.
	 *
	 * @since 1.6.0
	 *
	 * @param BP_Activity_Activity $activity The saved post or reply.
	 * @param array                $result   activity, added, removed.
	 * @param array                $prepared What communitykit_edit_activity_prepare returned.
	 * @param int                  $user_id  Who edits.
	 */
	do_action( 'communitykit_edit_activity_stored', $activity, $result, $prepared, $user_id );

	bp_activity_update_meta( (int) $activity->id, COMMUNITYKIT_EDITED_META, bp_core_current_time() );
	bp_activity_update_meta( (int) $activity->id, COMMUNITYKIT_EDITED_BY_META, $user_id );

	/**
	 * Fires after a member edited a post or reply.
	 *
	 * @since 1.2.0
	 *
	 * @param BP_Activity_Activity $activity    The saved item.
	 * @param int                  $user_id     Who edited it.
	 * @param string               $old_content The text before.
	 * @param array                $result      added (attachment ids), removed (row ids).
	 */
	do_action( 'communitykit_activity_edited', $activity, $user_id, $old_content, $result );

	return $result;
}

/*
 * ---------------------------------------------------------------------------
 * AJAX
 * ---------------------------------------------------------------------------
 */

/**
 * Checks an edit request (POST, logged in, the nonce) and returns the post
 * or reply it is about, if the member may edit it. Ends the request
 * otherwise.
 *
 * @since 1.2.0
 * @access private
 *
 * @return BP_Activity_Activity
 */
function communitykit_edit_activity_check_request() {
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_send_json_error( array( 'message' => __( 'Bad request.', 'communitykit-for-buddypress' ) ), 405 );
	}
	if ( ! is_user_logged_in() || ! check_ajax_referer( COMMUNITYKIT_EDIT_ACTIVITY_NONCE, 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page and try again.', 'communitykit-for-buddypress' ) ), 403 );
	}

	$activity_id = isset( $_POST['activity_id'] ) ? absint( wp_unslash( $_POST['activity_id'] ) ) : 0;
	$activity    = new BP_Activity_Activity( $activity_id );
	if ( empty( $activity->id ) ) {
		wp_send_json_error( array( 'message' => __( 'This post no longer exists.', 'communitykit-for-buddypress' ) ), 404 );
	}
	if ( ! communitykit_edit_activity_user_can( $activity ) ) {
		wp_send_json_error( array( 'message' => __( 'You can\'t edit this post (any more).', 'communitykit-for-buddypress' ) ), 403 );
	}

	return $activity;
}

/**
 * AJAX communitykit_edit_activity_form: the edit form of a post or reply.
 *
 * @since 1.2.0
 */
function communitykit_edit_activity_ajax_form() {
	$activity = communitykit_edit_activity_check_request();

	wp_send_json_success( array( 'html' => communitykit_edit_activity_form( $activity ) ) );
}

/**
 * The Save and Cancel buttons of the edit form, as the pack's reply form
 * prints its Post and Cancel, so they take the pack's (and the theme's) look:
 *
 * - bp-legacy: Save an `<input type="submit">` (the pack styles
 *   `input[type="submit"]`, not `<button>`), Cancel a link like the reply
 *   form's `a.ac-reply-cancel`;
 * - Nouveau: Save an `<input type="submit">`, Cancel a `<button>` (the
 *   pack's look of `button.ac-reply-cancel` comes from edit-activity.css);
 * - Buddy Classic: the two `<button>`s since 1.2.0, which the theme styles.
 *
 * The classes `communitykit-edit-form__save` and `__cancel` stay in every
 * flavour (the script and the tests use them).
 *
 * @since 1.5.0
 *
 * @param string $flavour `theme`, `legacy` or `nouveau`.
 * @return string HTML.
 */
function communitykit_edit_activity_form_buttons( $flavour ) {
	$save   = __( 'Save', 'communitykit-for-buddypress' );
	$cancel = __( 'Cancel', 'communitykit-for-buddypress' );

	if ( 'legacy' === $flavour || 'nouveau' === $flavour ) {
		$html = '<input type="submit" class="communitykit-edit-form__save" value="' . esc_attr( $save ) . '" /> ';

		return $html . ( 'legacy' === $flavour
			? '<a href="#" role="button" class="communitykit-edit-form__cancel">' . esc_html( $cancel ) . '</a>'
			: '<button type="button" class="communitykit-edit-form__cancel">' . esc_html( $cancel ) . '</button>' );
	}

	return '<button type="submit" class="button communitykit-edit-form__save">' . esc_html( $save ) . '</button> '
		. '<button type="button" class="button communitykit-edit-form__cancel">' . esc_html( $cancel ) . '</button>';
}

/**
 * The edit form of a post or reply.
 *
 * @since 1.2.0
 *
 * @param BP_Activity_Activity $activity Activity item.
 * @return string HTML.
 */
function communitykit_edit_activity_form( $activity ) {
	$id         = (int) $activity->id;
	$is_comment = 'activity_comment' === $activity->type;
	$field_id   = 'communitykit-edit-text-' . $id;

	/**
	 * Filters the fields of the edit form between the text and the message
	 * line: add the HTML of yours, escaped. Every field with a name is sent
	 * on Save and reaches communitykit_edit_activity_prepare; start the names
	 * with your own prefix. The form's script tells your fields when the form
	 * opens, saves and closes (DOM events, see assets/js/edit-activity.js).
	 *
	 * @since 1.6.0
	 *
	 * @param string               $fields   HTML.
	 * @param BP_Activity_Activity $activity The post or reply.
	 */
	$fields = (string) apply_filters( 'communitykit_edit_activity_fields', '', $activity );

	$flavour = communitykit_ui_flavour();
	// bp-legacy and Nouveau get a class of their own (edit-activity.css styles
	// what their packs leave out); Buddy Classic's form stays as the theme knows it.
	$classes = 'communitykit-edit-form' . ( $is_comment ? ' communitykit-edit-form--comment' : '' ) . ( 'theme' !== $flavour ? ' communitykit-edit-form--' . sanitize_html_class( $flavour ) : '' );

	$html  = '<form class="' . esc_attr( $classes ) . '" data-communitykit-edit-form="' . $id . '" novalidate>';
	$html .= '<label for="' . esc_attr( $field_id ) . '" class="communitykit-edit-form__label">' . esc_html( $is_comment ? __( 'Edit your reply', 'communitykit-for-buddypress' ) : __( 'Edit your update', 'communitykit-for-buddypress' ) ) . '</label>';
	$html .= '<textarea id="' . esc_attr( $field_id ) . '" class="communitykit-edit-form__text bp-suggestions" name="content" rows="' . ( $is_comment ? 3 : 4 ) . '" cols="50">' . esc_textarea( communitykit_edit_activity_text( $activity ) ) . '</textarea>';
	$html .= $fields;
	$html .= '<p class="communitykit-edit-form__message" role="alert"></p>';
	$html .= '<p class="communitykit-edit-form__actions">';
	$html .= communitykit_edit_activity_form_buttons( $flavour );
	$html .= '</p>';
	$html .= '</form>';

	/**
	 * Filters the edit form of a post or reply.
	 *
	 * @since 1.2.0
	 *
	 * @param string               $html     HTML.
	 * @param BP_Activity_Activity $activity Activity item.
	 */
	return (string) apply_filters( 'communitykit_edit_activity_form', $html, $activity );
}

/**
 * The names of the fields that other plugins add to the edit form of a post,
 * which a save reads from the request; nothing else is read.
 *
 * MediaKit's present fields count without its help, so a MediaKit from
 * before 4.0.0 keeps its photos and files in an edit.
 *
 * @since 4.0.0
 *
 * @param BP_Activity_Activity $activity The post or reply being saved.
 * @return string[]
 */
function communitykit_edit_activity_field_names( $activity ) {
	$names = array();
	if ( defined( 'MEDIAKIT_BP_PHOTO_IDS_FIELD' ) ) {
		$names[] = 'photos';
	}
	foreach ( array( 'MEDIAKIT_BP_PHOTO_IDS_FIELD', 'MEDIAKIT_BP_PHOTO_KEEP_FIELD', 'MEDIAKIT_BP_FILES_EDIT_FIELD', 'MEDIAKIT_BP_FILES_KEEP_FIELD', 'MEDIAKIT_BP_FILES_IDS_FIELD' ) as $constant ) {
		if ( defined( $constant ) ) {
			$names[] = (string) constant( $constant );
		}
	}

	/**
	 * Filters the names of the fields a plugin adds to the edit form (with
	 * communitykit_edit_activity_fields or from its script). Only fields
	 * named here reach communitykit_edit_activity_prepare, in $edit['fields'].
	 * Start the names with your plugin's prefix; an array field is named
	 * without its brackets.
	 *
	 * @since 4.0.0
	 *
	 * @param string[]             $names    Field names.
	 * @param BP_Activity_Activity $activity The post or reply being saved.
	 */
	$names = (array) apply_filters( 'communitykit_edit_activity_field_names', $names, $activity );

	$names = array_filter(
		array_map( 'strval', $names ),
		static function ( $name ) {
			return 1 === preg_match( '/^[A-Za-z0-9_-]+$/', $name );
		}
	);

	return array_values( array_diff( array_unique( $names ), array( 'action', 'nonce', 'activity_id', 'content' ) ) );
}

/**
 * AJAX communitykit_edit_activity_save: saves the edit and answers the entry
 * as the stream shows it (the post, with its replies), for the script to
 * take the edited part from.
 *
 * @since 1.2.0
 */
function communitykit_edit_activity_ajax_save() {
	$activity = communitykit_edit_activity_check_request();

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce and the member's right to edit this post were checked in communitykit_edit_activity_check_request(), above.
	$text = isset( $_POST['content'] ) && is_string( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A post's text, which may hold HTML: BuddyPress's own save filters clean it (bp_activity_filter_kses), as when it was posted.

	// Other plugins' fields of the form, by name only: plain text, each checked again by its plugin.
	$fields = array();
	foreach ( communitykit_edit_activity_field_names( $activity ) as $name ) {
		if ( isset( $_POST[ $name ] ) ) {
			$fields[ $name ] = map_deep( wp_unslash( $_POST[ $name ] ), 'sanitize_text_field' );
		}
	}
	// phpcs:enable

	$result = communitykit_edit_activity_save_edit(
		(int) $activity->id,
		array(
			'text'   => $text,
			'fields' => $fields,
		)
	);
	if ( is_wp_error( $result ) ) {
		$data = $result->get_error_data();
		wp_send_json_error( array( 'message' => $result->get_error_message() ), is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400 );
	}

	wp_send_json_success(
		array(
			'id'   => (int) $activity->id,
			'html' => communitykit_edit_activity_render_entry( $result['activity'] ),
		)
	);
}

/**
 * The stream entry of a post, or of the post a reply belongs to, with its
 * replies: the theme's activity/entry template, as in the stream.
 *
 * @since 1.2.0
 *
 * @param BP_Activity_Activity $activity Post or reply.
 * @return string HTML.
 */
function communitykit_edit_activity_render_entry( $activity ) {
	$root_id = 'activity_comment' === $activity->type ? (int) $activity->item_id : (int) $activity->id;
	$html    = '';

	if ( bp_has_activities(
		array(
			'include'          => $root_id,
			'display_comments' => 'threaded',
			'show_hidden'      => true,
			'per_page'         => 1,
		)
	) ) {
		$restore = communitykit_edit_activity_set_screen( $activity );
		ob_start();
		while ( bp_activities() ) {
			bp_the_activity();
			bp_get_template_part( 'activity/entry' );
		}
		$html = (string) ob_get_clean();
		$restore();
	}

	return $html;
}

/**
 * Nouveau names the box around an entry's actions after the current
 * component ("activity-meta", in a group "activity-meta groups-meta"), and
 * its styles for the row of icons go by that class. The answer to an AJAX
 * request has no current component, so the box came back as "-meta": while
 * the entry is rendered, the component is the one of the screen it goes to.
 *
 * @since 1.5.0
 *
 * @param BP_Activity_Activity $activity Post or reply.
 * @return callable Puts everything back.
 */
function communitykit_edit_activity_set_screen( $activity ) {
	/**
	 * BuddyPress keeps these behind __get() and __set().
	 *
	 * @var stdClass $bp
	 */
	$bp   = buddypress();
	$kept = array( $bp->current_component, $bp->current_action, $bp->is_single_item );

	if ( communitykit_is_nouveau() && ! bp_current_component() ) {
		$bp->current_component = $bp->activity->id;

		$root = 'activity_comment' === $activity->type ? new BP_Activity_Activity( (int) $activity->item_id ) : $activity;
		if ( bp_is_active( 'groups' ) && $bp->groups->id === $root->component ) {
			// A group's post also shows outside its group: the request says where it came from.
			$group = bp_get_group_url( groups_get_group( (int) $root->item_id ) );
			if ( $group && 0 === strpos( (string) wp_get_referer(), $group ) ) {
				$bp->current_component = $bp->groups->id;
				$bp->current_action    = 'activity';
				$bp->is_single_item    = true;
			}
		}
	}

	return static function () use ( $bp, $kept ) {
		list( $bp->current_component, $bp->current_action, $bp->is_single_item ) = $kept;
	};
}

/*
 * ---------------------------------------------------------------------------
 * "Edited"
 * ---------------------------------------------------------------------------
 */

/**
 * The "Edited …" note of an edited post or reply, or ''.
 *
 * @since 1.2.0
 *
 * @param int $activity_id Activity id.
 * @return string HTML.
 */
function communitykit_edit_activity_marker( $activity_id ) {
	$date = (string) bp_activity_get_meta( (int) $activity_id, COMMUNITYKIT_EDITED_META );
	if ( '' === $date ) {
		return '';
	}

	$html = sprintf(
		'<p class="communitykit-edited"><time datetime="%1$s" title="%2$s">%3$s</time></p>',
		esc_attr( bp_core_get_iso8601_date( $date ) ),
		esc_attr( (string) get_date_from_gmt( $date, (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ) ) ),
		/* translators: %s: how long ago, e.g. "5 minutes ago". */
		esc_html( sprintf( __( 'Edited %s', 'communitykit-for-buddypress' ), bp_core_time_since( $date ) ) )
	);

	/**
	 * Filters the "Edited" note of a post or reply.
	 *
	 * @since 1.2.0
	 *
	 * @param string $html        HTML.
	 * @param int    $activity_id Activity id.
	 * @param string $date        When it was edited (GMT).
	 */
	return (string) apply_filters( 'communitykit_edit_activity_marker', $html, (int) $activity_id, $date );
}

/**
 * Adds the "Edited" note to a post's text in the activity loop.
 *
 * @since 1.2.0
 *
 * @param mixed $content Activity content.
 * @return mixed
 */
function communitykit_edit_activity_content_marker( $content ) {
	global $activities_template;

	if ( ! is_string( $content ) || empty( $activities_template->activity->id ) ) {
		return $content;
	}

	return $content . communitykit_edit_activity_marker( (int) $activities_template->activity->id );
}

/**
 * Prints the "Edited" note of a post without text, after what it holds
 * instead.
 *
 * @since 1.6.0 Was communitykit_edit_activity_photos_only_marker().
 */
function communitykit_edit_activity_no_text_marker() {
	global $activities_template;

	if ( empty( $activities_template->activity->id ) || bp_activity_has_content() ) {
		return;
	}

	echo wp_kses( communitykit_edit_activity_marker( (int) $activities_template->activity->id ), communitykit_allowed_html() );
}

/**
 * Adds the "Edited" note to a reply's text in the comment loop.
 *
 * @since 1.2.0
 *
 * @param mixed  $content Reply content.
 * @param string $context 'get' when shown, 'new' when saved.
 * @return mixed
 */
function communitykit_edit_activity_comment_marker( $content, $context = 'get' ) {
	if ( 'get' !== $context || ! is_string( $content ) ) {
		return $content;
	}

	$comment = bp_activity_current_comment();
	if ( ! is_object( $comment ) || empty( $comment->id ) ) {
		return $content;
	}

	return $content . communitykit_edit_activity_marker( (int) $comment->id );
}
