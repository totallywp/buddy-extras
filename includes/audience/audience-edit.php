<?php
/**
 * Post Audience: the author changes who can see a post that exists
 * (docs/features/audience.md, "Changing it afterwards").
 *
 * - In Edit Activity's form, through its hooks only: the list before Save
 *   and Cancel, saved with the text. A smaller audience is in force before
 *   the text is saved (saving the text tells newly mentioned members); a
 *   bigger one after it.
 * - Without Edit Activity for the post (module off, time limit passed, an
 *   empty post): the entry action "Change who can see this", which opens the
 *   same list under the post, with its own AJAX actions.
 *
 * Loaded while the module is on.
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the change. Called while the module is on.
 *
 * @since 1.6.0
 */
function communitykit_audience_edit_setup() {
	// Late, so the list stands after the other fields (Add photos, a poll),
	// right before the message line and Save.
	add_filter( 'communitykit_edit_activity_fields', 'communitykit_audience_edit_fields', 90, 2 );
	add_filter( 'communitykit_edit_activity_prepare', 'communitykit_audience_edit_prepare', 90, 3 );
	add_filter( 'communitykit_edit_activity_field_names', 'communitykit_audience_edit_field_name' );
	add_filter( 'communitykit_edit_activity_store', 'communitykit_audience_edit_store', 5, 4 );
	add_action( 'communitykit_edit_activity_enqueue', 'communitykit_audience_edit_enqueue' );

	communitykit_register_entry_action(
		'audience',
		array(
			'label'   => function () {
				return __( 'Change who can see this', 'communitykit-for-buddypress' );
			},
			'icon'    => 'visibility',
			'where'   => 'activity',
			// After Edit (10), Album (20) and Tag (30).
			'order'   => 35,
			'module'  => 'audience',
			'show'    => 'communitykit_audience_edit_action_shown',
			'enqueue' => 'communitykit_audience_edit_enqueue',
		)
	);

	add_action( 'wp_ajax_communitykit_audience_box', 'communitykit_audience_edit_ajax_box' );
	add_action( 'wp_ajax_communitykit_audience_change', 'communitykit_audience_edit_ajax_change' );
}

/**
 * Loads the scripts of the list (the post form's, which has the lines and
 * the warning, and this one) and the style.
 *
 * @since 1.6.0
 */
function communitykit_audience_edit_enqueue() {
	communitykit_audience_enqueue_script();
	if ( ! wp_script_is( 'communitykit_audience_edit', 'enqueued' ) ) {
		wp_enqueue_style( 'communitykit_audience', COMMUNITYKIT_URL . 'assets/css/audience.css', array(), COMMUNITYKIT_VERSION );
		wp_enqueue_script( 'communitykit_audience_edit', COMMUNITYKIT_URL . 'assets/js/audience-edit.js', array( 'jquery', 'wp-a11y', 'communitykit_audience', 'communitykit_entry_actions' ), COMMUNITYKIT_VERSION, true );
		wp_add_inline_script(
			'communitykit_audience_edit',
			'window.communityKitAudienceEdit = ' . wp_json_encode(
				array(
					'strings' => array(
						'loading' => __( 'Loading…', 'communitykit-for-buddypress' ),
						'saving'  => __( 'Saving…', 'communitykit-for-buddypress' ),
						'saved'   => __( 'Saved.', 'communitykit-for-buddypress' ),
						'cancel'  => __( 'Nothing was changed.', 'communitykit-for-buddypress' ),
						'error'   => __( 'Your change could not be saved. Please try again.', 'communitykit-for-buddypress' ),
					),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}
}

/*
 * ---------------------------------------------------------------------------
 * The list
 * ---------------------------------------------------------------------------
 */

/**
 * The post a member may change the audience of: their own update, whatever
 * its place. Null otherwise (a reply, another member's post, other kinds).
 *
 * @since 1.6.0
 *
 * @param int $activity_id Post.
 * @param int $user_id     Member.
 * @return object|null Row.
 */
function communitykit_audience_edit_own_post( $activity_id, $user_id ) {
	$row = CommunityKit_Activity_Audience_Column::row( (int) $activity_id );
	if ( ! $row || 'activity_update' !== $row->type || (int) $user_id <= 0 || (int) $row->user_id !== (int) $user_id || ! empty( $row->is_spam ) ) {
		return null;
	}

	return $row;
}

/**
 * "You can’t choose Everyone or Logged-in members: Bob replied when only
 * your friends could see this." One sentence per reason.
 *
 * @since 1.6.0
 *
 * @param array<string, array<string, mixed>> $rules Result of communitykit_activity_audience_change_rules().
 * @return string Plain text, '' when every choice is open.
 */
function communitykit_audience_edit_refusals( $rules ) {
	$by_reason = array();
	foreach ( $rules as $rule ) {
		if ( ! $rule['allowed'] ) {
			$by_reason[ $rule['reason'] ][] = $rule['name'];
		}
	}

	$lines = array();
	foreach ( $by_reason as $reason => $names ) {
		$last = array_pop( $names );
		if ( $names ) {
			/* translators: 1: one choice, or several with commas between them, e.g. Everyone. 2: the last choice, e.g. Logged-in members. */
			$last = sprintf( __( '%1$s or %2$s', 'communitykit-for-buddypress' ), implode( _x( ', ', 'between names', 'communitykit-for-buddypress' ), $names ), $last );
		}
		$names = $last;
		/* translators: 1: one or more choices, e.g. "Everyone or Logged-in members". 2: why, e.g. "Bob replied when only your friends could see this." */
		$lines[] = sprintf( __( 'You can’t choose %1$s: %2$s', 'communitykit-for-buddypress' ), $names, $reason );
	}

	return implode( ' ', $lines );
}

/**
 * The list of a post that exists, with its three lines: what the new choice
 * means (filled by the script, only once it differs from the present one),
 * the mention warning, and which choices are not available and why. In a
 * private group only its sentence. '' when the member has nothing to
 * change here.
 *
 * @since 1.6.0
 *
 * @param int $activity_id Post.
 * @param int $user_id     Member.
 * @return string HTML.
 */
function communitykit_audience_edit_box( $activity_id, $user_id ) {
	$row = communitykit_audience_edit_own_post( $activity_id, $user_id );
	if ( ! $row ) {
		return '';
	}

	$flavour = communitykit_ui_flavour();
	$place   = communitykit_activity_audience_place( $row );
	$id      = 'communitykit-audience-' . (int) $row->id;
	$rules   = communitykit_activity_audience_change_rules( (int) $row->id, $user_id );
	if ( ! $rules ) {
		if ( $place['group_id'] <= 0 ) {
			return '';
		}
		$offered = communitykit_activity_audience_levels( $place );

		return $offered['locked'] ? '<div class="communitykit-audience-edit"><p class="communitykit-audience-note">' . esc_html( $offered['sentence'] ) . '</p></div>' : '';
	}

	$current = communitykit_activity_audience_chosen( $row );
	$group   = $place['group_id'] > 0 && bp_is_active( 'groups' ) ? html_entity_decode( wp_strip_all_tags( stripslashes( (string) groups_get_group( $place['group_id'] )->name ) ), ENT_QUOTES, 'UTF-8' ) : '';
	$nouveau = 'nouveau' === $flavour;
	$prefix  = $nouveau ? /* translators: %s: who can see the post, e.g. Everyone. */ __( 'Seen by: %s', 'communitykit-for-buddypress' ) : '%s';
	$notes   = array();
	foreach ( $rules as $level => $rule ) {
		$notes[ $level ] = $rule['note'];
	}
	$data    = array(
		'id'       => (int) $row->id,
		'current'  => $current,
		'group'    => $place['group_id'],
		'name'     => $group,
		'notes'    => (object) $notes,
		'mentions' => bp_activity_do_mentions() ? array_values( array_map( 'strval', (array) bp_activity_find_mentions( (string) $row->content ) ) ) : array(),
	);
	$refused = communitykit_audience_edit_refusals( $rules );

	$html  = '<div class="communitykit-audience-edit" data-communitykit-audience-edit="' . esc_attr( (string) wp_json_encode( $data ) ) . '">';
	$html .= '<div class="communitykit-audience communitykit-audience--' . esc_attr( $flavour ) . '">';
	$html .= '<label for="' . esc_attr( $id ) . '"' . ( $nouveau ? ' class="bp-screen-reader-text"' : '' ) . '>' . esc_html__( 'Who can see it:', 'communitykit-for-buddypress' ) . '</label> ';
	$html .= '<select id="' . esc_attr( $id ) . '" name="communitykit_audience" autocomplete="off" aria-describedby="' . esc_attr( $id . '-means ' . $id . '-warning ' . $id . '-refused' ) . '">';
	foreach ( $rules as $level => $rule ) {
		$html .= '<option value="' . esc_attr( $level ) . '"' . selected( $rule['current'], true, false ) . disabled( $rule['allowed'], false, false ) . '>' . esc_html( sprintf( $prefix, $rule['name'] ) ) . '</option>';
	}
	$html .= '</select></div>';
	$html .= '<p class="communitykit-audience-note" id="' . esc_attr( $id ) . '-means" hidden></p>';
	$html .= '<p class="communitykit-audience-note communitykit-audience-note--warning" id="' . esc_attr( $id ) . '-warning" hidden></p>';
	$html .= '<p class="communitykit-audience-note communitykit-audience-note__small communitykit-audience-edit__refused" id="' . esc_attr( $id ) . '-refused"' . ( '' === $refused ? ' hidden' : '' ) . '>' . esc_html( $refused ) . '</p>';
	$html .= '</div>';

	return $html;
}

/*
 * ---------------------------------------------------------------------------
 * In Edit Activity's form
 * ---------------------------------------------------------------------------
 */

/**
 * The list in the edit form of a post (not of a reply: it follows its post).
 *
 * @since 1.6.0
 *
 * @param string      $fields   HTML of the fields so far.
 * @param object|null $activity Post or reply (other code may pass anything).
 * @return string
 */
function communitykit_audience_edit_fields( $fields, $activity ) {
	if ( ! is_object( $activity ) || 'activity_update' !== $activity->type ) {
		return $fields;
	}

	return $fields . communitykit_audience_edit_box( (int) $activity->id, get_current_user_id() );
}

/**
 * Checks the choice sent with an edit, again: somebody may have replied
 * since the form opened. A refused choice refuses the edit, so the text is
 * not saved either. A smaller audience is put in force right before
 * BuddyPress writes the text (bp_activity_before_save, 1), when nothing can
 * refuse the edit any more and before the mentions are found (10) and
 * filtered by the audience (90, 95).
 *
 * @since 1.6.0
 *
 * @param array|WP_Error       $prepared What will be stored.
 * @param BP_Activity_Activity $activity The post as it is stored.
 * @param array                $edit     The edit; `fields`, `user_id`.
 * @return array|WP_Error
 */
function communitykit_audience_edit_prepare( $prepared, $activity, $edit ) {
	if ( is_wp_error( $prepared ) || 'activity_update' !== $activity->type || ! isset( $edit['fields']['communitykit_audience'] ) ) {
		return $prepared;
	}
	$user_id = (int) $edit['user_id'];
	$row     = communitykit_audience_edit_own_post( (int) $activity->id, $user_id );
	if ( ! $row ) {
		// A moderator's edit of another member's post: the list was not there.
		return $prepared;
	}

	$level = is_string( $edit['fields']['communitykit_audience'] ) ? sanitize_key( $edit['fields']['communitykit_audience'] ) : '';
	$old   = communitykit_activity_audience_chosen( $row );
	if ( $level === $old ) {
		return $prepared;
	}
	$checked = communitykit_activity_audience_check_change( (int) $activity->id, $level, $user_id );
	if ( is_wp_error( $checked ) ) {
		return $checked;
	}

	$smaller                           = communitykit_activity_audience_size( $level ) < communitykit_activity_audience_size( $old );
	$prepared['communitykit_audience'] = array(
		'level'     => $level,
		'old'       => $old,
		'smaller'   => $smaller,
		'mentioned' => bp_activity_do_mentions() ? array_map( 'intval', array_keys( (array) bp_activity_find_mentions( stripslashes( (string) $activity->content ) ) ) ) : array(),
	);
	if ( $smaller ) {
		communitykit_audience_edit_before(
			$activity,
			array(
				'level'   => $level,
				'user_id' => $user_id,
			)
		);
	}

	return $prepared;
}

/**
 * Holds a smaller audience for the next save of this very object, and gives
 * what was done. Keyed by the object: the edit saves the object it prepared.
 *
 * @since 1.6.0
 * @access private
 *
 * @param object                         $activity Post being edited.
 * @param array<string, mixed>|bool|null $set      To hold: level, user_id; true: it was made; null to forget; omitted to read.
 * @return array<string, mixed>|null level, user_id, done (false while waiting).
 */
function communitykit_audience_edit_before( $activity, $set = false ) {
	static $held = array();

	// The object is kept with it, so its key is never another object's.
	$key = spl_object_hash( $activity );
	if ( isset( $held[ $key ] ) && $held[ $key ]['object'] !== $activity ) {
		unset( $held[ $key ] );
	}
	if ( null === $set ) {
		unset( $held[ $key ] );
	} elseif ( true === $set ) {
		if ( isset( $held[ $key ] ) ) {
			$held[ $key ]['done'] = true;
		}
	} elseif ( is_array( $set ) ) {
		$held[ $key ] = array_merge(
			$set,
			array(
				'object' => $activity,
				'done'   => false,
			)
		);
		if ( ! has_action( 'bp_activity_before_save', 'communitykit_audience_edit_before_save' ) ) {
			add_action( 'bp_activity_before_save', 'communitykit_audience_edit_before_save', 1 );
		}
	}

	return isset( $held[ $key ] ) ? $held[ $key ] : null;
}

/**
 * Makes the held smaller audience before BuddyPress writes the text. When it
 * fails the save is stopped: the text, with its new mentions, waits.
 *
 * @since 1.6.0
 * @access private
 *
 * @param BP_Activity_Activity $activity Activity about to be saved.
 */
function communitykit_audience_edit_before_save( $activity ) {
	$held = empty( $activity->id ) ? null : communitykit_audience_edit_before( $activity );
	if ( ! $held || $held['done'] ) {
		return;
	}

	$done = communitykit_change_activity_audience( (int) $activity->id, $held['level'], array( 'user_id' => $held['user_id'] ) );
	if ( is_wp_error( $done ) ) {
		// The way to stop BuddyPress's save() without an error object.
		$activity->component = '';
		communitykit_audience_edit_before( $activity, null );
		return;
	}
	communitykit_audience_edit_before( $activity, true );
}

/**
 * After the text was saved: a bigger audience now, and the members the new
 * text mentions who could not see the post before and can now are told, as
 * they would have been with the post for everyone (the save told nobody who
 * could not see it then).
 *
 * @since 1.6.0
 *
 * @param array                $result   activity, added, removed.
 * @param BP_Activity_Activity $activity The saved post.
 * @param array                $prepared What the prepare step gave.
 * @param int                  $user_id  Who edits.
 * @return array
 */
function communitykit_audience_edit_store( $result, $activity, $prepared, $user_id ) {
	if ( empty( $prepared['communitykit_audience'] ) ) {
		return $result;
	}
	$change = $prepared['communitykit_audience'];
	$held   = communitykit_audience_edit_before( $activity );
	communitykit_audience_edit_before( $activity, null );
	if ( $change['smaller'] && $held && true === $held['done'] ) {
		return $result;
	}

	// Bigger (or a smaller one that was not made before: it is never left out).
	$done = communitykit_change_activity_audience( (int) $activity->id, $change['level'], array( 'user_id' => (int) $user_id ) );
	if ( true === $done && ! $change['smaller'] ) {
		communitykit_audience_edit_tell_mentions( $activity, $change['old'], $change['mentioned'] );
	}

	return $result;
}

/**
 * Tells members mentioned for the first time in an edit that also made the
 * post bigger, when they could not see it under the old audience and can
 * now: a notice, the mention count and the email, through BuddyPress.
 *
 * @since 1.6.0
 * @access private
 *
 * @param BP_Activity_Activity $activity  The saved post.
 * @param string               $old       Its audience before.
 * @param int[]                $mentioned Members its text mentioned before the edit.
 */
function communitykit_audience_edit_tell_mentions( $activity, $old, $mentioned ) {
	if ( ! bp_activity_do_mentions() ) {
		return;
	}
	$found = (array) bp_activity_find_mentions( stripslashes( (string) $activity->content ) );
	$row   = CommunityKit_Activity_Audience_Column::row( (int) $activity->id );
	if ( ! $found || ! $row ) {
		return;
	}

	// BuddyPress keeps mention notices off for saves of existing items in
	// the request (a blanket filter Edit Activity puts back after its save).
	$off = remove_filter( 'bp_activity_at_name_do_notifications', '__return_false' );
	foreach ( $found as $mentioned_id => $username ) {
		$mentioned_id = (int) $mentioned_id;
		if ( in_array( $mentioned_id, $mentioned, true ) || $mentioned_id === (int) $activity->user_id ) {
			continue;
		}
		if ( communitykit_activity_audience_allows( $old, $row, $mentioned_id ) || ! communitykit_user_can_see_activity( $row, $mentioned_id ) ) {
			// Told by the save already, or still not for them.
			continue;
		}
		/** This filter is documented in bp-activity/bp-activity-functions.php */
		if ( ! apply_filters( 'bp_activity_at_name_do_notifications', true, array( $username ), $mentioned_id, $activity ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's own filter, asked as BuddyPress asks it.
			continue;
		}
		bp_activity_at_message_notification( (int) $activity->id, $mentioned_id );
		bp_activity_update_mention_count_for_user( $mentioned_id, (int) $activity->id );
	}
	if ( $off ) {
		add_filter( 'bp_activity_at_name_do_notifications', '__return_false' );
	}
}

/*
 * ---------------------------------------------------------------------------
 * The entry action, without Edit Activity
 * ---------------------------------------------------------------------------
 */

/**
 * Whether a post gets "Change who can see this": the author's own update,
 * in a place with a choice, when Edit Activity's form (with the list in it)
 * is not available for it. Moderators don't get it for others' posts. No
 * query: the replies are only asked when the list opens.
 *
 * @since 1.6.0
 *
 * @param object|null $activity Post (the layer passes what the loop has).
 * @param int         $user_id  Member.
 * @return bool
 */
function communitykit_audience_edit_action_shown( $activity, $user_id ) {
	if ( ! is_object( $activity ) || 'activity_update' !== $activity->type || (int) $user_id <= 0 || (int) $activity->user_id !== (int) $user_id || ! empty( $activity->is_spam ) ) {
		return false;
	}
	if ( 'groups' === $activity->component ) {
		if ( ! bp_is_active( 'groups' ) ) {
			return false;
		}
		$group = groups_get_group( (int) $activity->item_id );
		if ( empty( $group->id ) || 'public' !== $group->status ) {
			return false;
		}
	} elseif ( 'activity' !== $activity->component ) {
		return false;
	}

	return ! ( communitykit_is_module_active( 'edit_activity' ) && function_exists( 'communitykit_edit_activity_user_can' ) && communitykit_edit_activity_user_can( $activity, (int) $user_id ) );
}

/**
 * Checks a request of the entry action (POST, logged in, the nonce, the
 * member's own post) and gives the post's id. Ends the request otherwise.
 *
 * @since 1.6.0
 * @access private
 *
 * @return int
 */
function communitykit_audience_edit_check_request() {
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_send_json_error( array( 'message' => __( 'Bad request.', 'communitykit-for-buddypress' ) ), 405 );
	}
	if ( ! is_user_logged_in() || ! check_ajax_referer( COMMUNITYKIT_AUDIENCE_NONCE, 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page and try again.', 'communitykit-for-buddypress' ) ), 403 );
	}
	$activity_id = isset( $_POST['activity_id'] ) ? absint( wp_unslash( $_POST['activity_id'] ) ) : 0;
	if ( ! communitykit_audience_edit_own_post( $activity_id, get_current_user_id() ) ) {
		wp_send_json_error( array( 'message' => __( 'Only the author can change who can see a post.', 'communitykit-for-buddypress' ) ), 403 );
	}

	return $activity_id;
}

/**
 * The Save and Cancel of the entry action's list, as Edit Activity's form
 * has them in each pack (so they take the pack's look), with classes of
 * their own.
 *
 * @since 1.6.0
 * @access private
 *
 * @return string HTML.
 */
function communitykit_audience_edit_buttons() {
	$flavour = communitykit_ui_flavour();
	$save    = __( 'Save', 'communitykit-for-buddypress' );
	$cancel  = __( 'Cancel', 'communitykit-for-buddypress' );

	if ( 'legacy' === $flavour || 'nouveau' === $flavour ) {
		$html = '<input type="submit" class="communitykit-audience-change__save" value="' . esc_attr( $save ) . '" /> ';

		return $html . ( 'legacy' === $flavour
			? '<a href="#" role="button" class="communitykit-audience-change__cancel">' . esc_html( $cancel ) . '</a>'
			: '<button type="button" class="communitykit-audience-change__cancel">' . esc_html( $cancel ) . '</button>' );
	}

	return '<button type="submit" class="button communitykit-audience-change__save">' . esc_html( $save ) . '</button> '
		. '<button type="button" class="button communitykit-audience-change__cancel">' . esc_html( $cancel ) . '</button>';
}

/**
 * AJAX communitykit_audience_box: the list of a post as it is now, with
 * Save and Cancel when `form` is 1 (the entry action), or alone (a fresh
 * list for the edit form after a refusal).
 *
 * @since 1.6.0
 */
function communitykit_audience_edit_ajax_box() {
	$activity_id = communitykit_audience_edit_check_request();
	$box         = communitykit_audience_edit_box( $activity_id, get_current_user_id() );
	if ( '' === $box ) {
		wp_send_json_error( array( 'message' => __( 'You cannot change who can see this post.', 'communitykit-for-buddypress' ) ), 403 );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in communitykit_audience_edit_check_request().
	if ( ! empty( $_POST['form'] ) ) {
		$flavour = communitykit_ui_flavour();
		$box     = '<form class="communitykit-audience-change' . ( 'theme' !== $flavour ? ' communitykit-audience-change--' . sanitize_html_class( $flavour ) : '' ) . '" data-communitykit-audience-change="' . (int) $activity_id . '" novalidate>'
			. $box
			. '<p class="communitykit-audience-change__message" role="alert"></p>'
			. '<p class="communitykit-audience-change__actions">' . communitykit_audience_edit_buttons() . '</p>'
			. '</form>';
	}

	wp_send_json_success( array( 'html' => $box ) );
}

/**
 * AJAX communitykit_audience_change: saves the entry action's choice. Gives
 * the words for after the time of the post; a refusal gives its reason and
 * the list as it is now.
 *
 * @since 1.6.0
 */
function communitykit_audience_edit_ajax_change() {
	$activity_id = communitykit_audience_edit_check_request();
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in communitykit_audience_edit_check_request().
	$level = isset( $_POST['level'] ) && is_string( $_POST['level'] ) ? sanitize_key( wp_unslash( $_POST['level'] ) ) : '';
	$done  = communitykit_change_activity_audience( $activity_id, $level, array( 'user_id' => get_current_user_id() ) );
	if ( is_wp_error( $done ) ) {
		$data = $done->get_error_data();
		wp_send_json_error(
			array(
				'message' => $done->get_error_message(),
				'html'    => communitykit_audience_edit_box( $activity_id, get_current_user_id() ),
			),
			is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400
		);
	}

	$activity = new BP_Activity_Activity( $activity_id );
	wp_send_json_success(
		array(
			'level' => communitykit_activity_audience_chosen( CommunityKit_Activity_Audience_Column::row( $activity_id ) ),
			'mark'  => communitykit_audience_mark_html( $activity ),
		)
	);
}

/**
 * The name of the audience field in the edit form, for the save to read.
 *
 * @since 4.0.0
 * @access private
 *
 * @param string[] $names Field names.
 * @return string[]
 */
function communitykit_audience_edit_field_name( $names ) {
	$names[] = 'communitykit_audience';
	return $names;
}
