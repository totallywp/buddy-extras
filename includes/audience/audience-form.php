<?php
/**
 * Post Audience: what members see of it. The list "Who can see it" in the
 * post form with the lines under it, and the words after the time of a post
 * ("· My friends"). docs/features/audience.md, "In the form" and "On a post".
 *
 * The form's part is loaded only while the module is on; the words on posts
 * stay for as long as limited posts exist.
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nonce action of the question about mentioned members.
 */
const COMMUNITYKIT_AUDIENCE_NONCE = 'communitykit_audience';

/**
 * How many of a member's groups the page is told about. "Post in" lists 100
 * (Nouveau searches all of them); for a group the page does not know, the
 * form offers its members only.
 */
const COMMUNITYKIT_AUDIENCE_FORM_GROUPS = 500;

/**
 * Hooks the words on posts and, while the module is on, the form's part.
 *
 * @since 1.6.0
 *
 * @param bool $active Whether the module is on.
 */
function communitykit_audience_form_setup( $active ) {
	// After the Wall and Photos, which write the line anew (10); before the
	// "Pinned" label, which goes in front of it (20).
	add_filter( 'bp_get_activity_action', 'communitykit_audience_mark', 15, 3 );
	add_action( 'wp_enqueue_scripts', 'communitykit_audience_enqueue_style' );

	if ( ! $active ) {
		return;
	}
	// After the toolbar (10).
	add_action( 'bp_activity_post_form_options', 'communitykit_audience_print_form', 20 );
	add_action( 'wp_ajax_communitykit_audience_mentions', 'communitykit_audience_ajax_mentions' );
}

/**
 * The stylesheet, in the head of the pages with posts or a post form, so the
 * form does not jump. Visitors never see a limited post.
 *
 * @since 1.6.0
 */
function communitykit_audience_enqueue_style() {
	if ( is_user_logged_in() && communitykit_ui_is_screen() ) {
		wp_enqueue_style( 'communitykit_audience', COMMUNITYKIT_URL . 'assets/css/audience.css', array(), COMMUNITYKIT_VERSION );
	}
}

/*
 * ---------------------------------------------------------------------------
 * On a post
 * ---------------------------------------------------------------------------
 */

/**
 * Who can see a post, as a sentence without its full stop.
 *
 * @since 1.6.0
 *
 * @param string $level  Level.
 * @param string $author Name of the author; '' for the author's own eyes.
 * @param string $group  Name of the group, or ''.
 * @return string Plain text; '' for a post for everyone.
 */
function communitykit_activity_audience_explain( $level, $author = '', $group = '' ) {
	switch ( $level ) {
		case 'public':
			return '';
		case 'loggedin':
			return __( 'Only logged-in members can see this', 'communitykit-for-buddypress' );
		case 'friends':
			if ( '' === $author ) {
				return __( 'Only your friends can see this', 'communitykit-for-buddypress' );
			}
			/* translators: %s: name of a member. */
			return sprintf( __( 'Only %s\'s friends can see this', 'communitykit-for-buddypress' ), $author );
		case 'grouponly':
			if ( '' === $group ) {
				return __( 'Only members of this group can see this', 'communitykit-for-buddypress' );
			}
			/* translators: %s: name of a group. */
			return sprintf( __( 'Only members of %s can see this', 'communitykit-for-buddypress' ), $group );
		default:
			if ( '' === $author ) {
				return __( 'Only you can see this', 'communitykit-for-buddypress' );
			}
			/* translators: %s: name of a member. */
			return sprintf( __( 'Only %s can see this', 'communitykit-for-buddypress' ), $author );
	}
}

/**
 * Adds who can see a post after its time, where that is the end of the line
 * in every template pack. Nothing for a post for everyone, nor for a reply
 * (it follows its post). No query: the loop has the rows, authors and groups.
 *
 * Whoever reads this may see the post: the author, a moderator, or one of
 * the people it is for.
 *
 * @since 1.6.0
 *
 * @param string               $action   HTML of the line.
 * @param object|null          $activity Activity.
 * @param array<string, mixed> $args     Arguments of bp_get_activity_action().
 * @return string
 */
function communitykit_audience_mark( $action, $activity = null, $args = array() ) {
	if ( ! is_object( $activity ) || empty( $activity->id ) || 'activity_comment' === $activity->type || ! empty( $args['no_timestamp'] ) || '' === trim( (string) $action ) ) {
		return $action;
	}
	$mark = communitykit_audience_mark_html( $activity );
	if ( '' === $mark ) {
		return $action;
	}

	// BuddyPress puts the line in a paragraph (wpautop, 10): inside it.
	if ( preg_match( '#</p>\s*$#', $action, $end, PREG_OFFSET_CAPTURE ) ) {
		return substr( $action, 0, $end[0][1] ) . $mark . substr( $action, $end[0][1] );
	}

	return $action . $mark;
}

/**
 * The words after the time of a post: ` · My friends`, with the meaning for
 * screen readers. '' for a post for everyone, and for one that waits for a
 * moderator.
 *
 * @since 1.6.0
 *
 * @param object $activity Post (id, user_id, component, item_id).
 * @return string HTML.
 */
function communitykit_audience_mark_html( $activity ) {
	if ( communitykit_activity_is_waiting( $activity ) ) {
		// Not for "only me": for its author and the moderators, for now.
		return '';
	}

	$level = communitykit_get_activity_audience( (int) $activity->id );
	if ( 'public' === $level ) {
		return '';
	}

	$own    = get_current_user_id() === (int) $activity->user_id;
	$author = $own ? '' : (string) bp_core_get_user_displayname( (int) $activity->user_id );
	$group  = 'groups' === $activity->component && bp_is_active( 'groups' ) ? (string) groups_get_group( (int) $activity->item_id )->name : '';
	$words  = communitykit_activity_audience_words();
	$name   = 'friends' === $level && ! $own ? __( 'Friends', 'communitykit-for-buddypress' ) : $words[ $level ]['name'];
	$means  = communitykit_activity_audience_explain( $level, $author, $group );

	return '<span class="communitykit-audience-mark" data-communitykit-audience-level="' . esc_attr( $level ) . '" title="' . esc_attr( $means ) . '">'
		// bp_activity_action() (bp-legacy) keeps only classes: the dot stays
		// with the words, which never break, by text alone.
		. ' <span class="communitykit-audience-mark__words">·&nbsp;' . esc_html( $name ) . '</span>'
		. '<span class="bp-screen-reader-text">. ' . esc_html( $means ) . '.</span></span>';
}

/*
 * ---------------------------------------------------------------------------
 * In the form
 * ---------------------------------------------------------------------------
 */

/**
 * The place the post form of this page posts to before anything is chosen in
 * "Post in", in the form of communitykit_activity_audience_levels().
 *
 * @since 1.6.0
 *
 * @return array{group_id: int, wall_user_id: int}
 */
function communitykit_audience_form_place() {
	$group     = bp_is_active( 'groups' ) && bp_is_group() ? (int) bp_get_current_group_id() : 0;
	$displayed = $group ? 0 : (int) bp_displayed_user_id();

	return array(
		'group_id'     => $group,
		'wall_user_id' => get_current_user_id() === $displayed ? 0 : $displayed,
	);
}

/**
 * What the script needs to know of one place: the choices in order, the one
 * to start with, and what each level becomes when a post moves here.
 *
 * @since 1.6.0
 * @access private
 *
 * @param array<string, int> $place Place.
 * @return array{levels: string[], start: string, move: array<string, string>}
 */
function communitykit_audience_form_answer( $place ) {
	$offered = communitykit_activity_audience_levels( $place );
	$move    = array();
	foreach ( array_keys( communitykit_activity_audience_words() ) as $level ) {
		$move[ $level ] = communitykit_activity_audience_move( $level, $place )['level'];
	}

	return array(
		'levels' => array_keys( $offered['levels'] ),
		'start'  => $offered['start'],
		'move'   => $move,
	);
}

/**
 * The post form's part of the script's data: the answers for every place
 * this form can post to (one for the profile, one for all public groups, and
 * the sentence for the others), so choosing a group asks the server nothing.
 *
 * @since 1.6.0
 *
 * @return array<string, mixed>
 */
function communitykit_audience_form_data() {
	$place  = communitykit_audience_form_place();
	$groups = array();
	if ( $place['group_id'] > 0 ) {
		$found = array( groups_get_group( $place['group_id'] ) );
	} elseif ( bp_is_active( 'groups' ) && ! bp_is_my_profile() ) {
		$found = groups_get_groups(
			array(
				'user_id'           => get_current_user_id(),
				'show_hidden'       => true,
				'orderby'           => 'name',
				'order'             => 'ASC',
				'per_page'          => COMMUNITYKIT_AUDIENCE_FORM_GROUPS,
				'page'              => 1,
				'update_meta_cache' => false,
			)
		)['groups'];
	} else {
		$found = array();
	}
	$public = 0;
	foreach ( $found as $group ) {
		$open = 'public' === $group->status;
		if ( $open && ! $public ) {
			$public = (int) $group->id;
		}
		// A string key keeps it an object in JSON.
		$groups[ 'g' . (int) $group->id ] = array(
			'name' => html_entity_decode( wp_strip_all_tags( stripslashes( (string) $group->name ) ), ENT_QUOTES, 'UTF-8' ),
			'open' => $open,
		);
	}

	$here = array( 'wall_user_id' => $place['wall_user_id'] );

	return array(
		'group'   => $place['group_id'],
		'profile' => communitykit_audience_form_answer( $here ),
		'open'    => $public ? communitykit_audience_form_answer( array( 'group_id' => $public ) ) : null,
		'groups'  => (object) $groups,
		'where'   => $place['wall_user_id'] ? (string) bp_core_get_user_displayname( $place['wall_user_id'] ) : __( 'My Profile', 'communitykit-for-buddypress' ),
	);
}

/**
 * The script's data every list needs, in the post form and on a post that
 * exists: the words, the lines and the question about mentions.
 *
 * @since 1.6.0
 *
 * @return array<string, mixed>
 */
function communitykit_audience_script_data() {
	$names = array();
	foreach ( communitykit_activity_audience_words() as $level => $word ) {
		$names[ $level ] = $word['name'];
	}

	return array(
		'ajax'    => admin_url( 'admin-ajax.php', 'relative' ),
		'nonce'   => wp_create_nonce( COMMUNITYKIT_AUDIENCE_NONCE ),
		'names'   => $names,
		'strings' => array(
			/* translators: %s: a choice of who can see the post, e.g. My friends. Shown in a list without a label. */
			'seenBy'     => __( 'Seen by: %s', 'communitykit-for-buddypress' ),
			'loggedin'   => __( 'Only logged-in members can see this post.', 'communitykit-for-buddypress' ),
			'friends'    => __( 'Only your friends can see this post.', 'communitykit-for-buddypress' ),
			'onlyme'     => __( 'Only you can see this post.', 'communitykit-for-buddypress' ),
			/* translators: %s: name of a group. */
			'grouponly'  => __( 'Only members of %s can see this post.', 'communitykit-for-buddypress' ),
			/* translators: After "Only your friends can see this post." */
			'adminFew'   => __( 'Site administrators can too.', 'communitykit-for-buddypress' ),
			/* translators: After "Only you can see this post." */
			'adminMe'    => __( 'Site administrators can too, to keep the community safe.', 'communitykit-for-buddypress' ),
			/* translators: %s: name of a group. */
			'private'    => __( '%s is a private group: only its members can see this post.', 'communitykit-for-buddypress' ),
			'anyGroup'   => __( 'Only the members of this group can see this post.', 'communitykit-for-buddypress' ),
			/* translators: 1: a choice of who can see the post, e.g. Only me. 2: where the post goes, e.g. the name of a group. 3: the new choice. */
			'moved'      => __( '“%1$s” does not exist in %2$s. This post is now for %3$s.', 'communitykit-for-buddypress' ),
			/* translators: 1: a member's name, or several names joined by the list separator, 2: the last name. */
			'and'        => __( '%1$s and %2$s', 'communitykit-for-buddypress' ),
			'comma'      => _x( ', ', 'between names', 'communitykit-for-buddypress' ),
			/* translators: %s: one or more names of members. */
			'wontSee'    => __( '%s won\'t see this post or hear about it.', 'communitykit-for-buddypress' ),
			/* translators: %1$s: name of a member (twice). */
			'notFriend'  => __( '%1$s is not your friend, so %1$s won\'t see this post or hear about it.', 'communitykit-for-buddypress' ),
			/* translators: %s: names of two or more members. */
			'notFriends' => __( '%s are not your friends, so they won\'t see this post or hear about it.', 'communitykit-for-buddypress' ),
			/* translators: 1: name of a member (twice). 2: name of a group. */
			'notIn'      => __( '%1$s is not in %2$s, so %1$s won\'t see this post or hear about it.', 'communitykit-for-buddypress' ),
			/* translators: 1: names of two or more members. 2: name of a group. */
			'notInMany'  => __( '%1$s are not in %2$s, so they won\'t see this post or hear about it.', 'communitykit-for-buddypress' ),
			'thisGroup'  => __( 'this group', 'communitykit-for-buddypress' ),
		),
	);
}

/**
 * Prints the list and its two lines in a post form. Everything works without
 * the script too, apart from answering to "Post in" while writing (the
 * server fits the choice to the group) and the warning about mentions.
 *
 * bp-legacy's and Buddy Classic's templates have the hook after the button;
 * the script puts the list beside "Post in" and the lines before the button.
 *
 * @since 1.6.0
 */
function communitykit_audience_print_form() {
	if ( ! is_user_logged_in() ) {
		return;
	}

	$flavour = communitykit_ui_flavour();
	$nouveau = 'nouveau' === $flavour;
	$offered = communitykit_activity_audience_levels( communitykit_audience_form_place() );
	$levels  = $offered['locked'] ? array( 'grouponly' => communitykit_activity_audience_words()['grouponly'] ) : $offered['levels'];
	$prefix  = $nouveau ? /* translators: %s: who can see the post, e.g. Everyone. */ __( 'Seen by: %s', 'communitykit-for-buddypress' ) : '%s';
	?>
	<div class="communitykit-audience communitykit-audience--<?php echo esc_attr( $flavour ); ?>"<?php echo $offered['locked'] ? ' hidden' : ''; ?>>
		<label for="communitykit-audience"<?php echo $nouveau ? ' class="bp-screen-reader-text"' : ''; ?>><?php esc_html_e( 'Who can see it:', 'communitykit-for-buddypress' ); ?></label>
		<select id="communitykit-audience" name="communitykit_audience" autocomplete="off" aria-describedby="communitykit-audience-means communitykit-audience-warning">
			<?php foreach ( $levels as $id => $level ) : ?>
				<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $offered['start'], $id ); ?>><?php echo esc_html( sprintf( $prefix, $level['name'] ) ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<p class="communitykit-audience-note" id="communitykit-audience-means"<?php echo $offered['locked'] ? '' : ' hidden'; ?>><?php echo esc_html( $offered['sentence'] ); ?></p>
	<p class="communitykit-audience-note communitykit-audience-note--warning" id="communitykit-audience-warning" hidden></p>
	<?php
	communitykit_audience_enqueue_script( true );
}

/**
 * Loads the list's script with its data once per page; with the post form's
 * data too when a post form is printed.
 *
 * @since 1.6.0
 *
 * @param bool $form Whether a post form is printed.
 */
function communitykit_audience_enqueue_script( $form = false ) {
	static $with_form = false;

	if ( ! wp_script_is( 'communitykit_audience', 'enqueued' ) ) {
		wp_enqueue_script( 'communitykit_audience', COMMUNITYKIT_URL . 'assets/js/audience.js', array( 'jquery', 'wp-a11y', 'communitykit_composer' ), COMMUNITYKIT_VERSION, true );
		wp_add_inline_script( 'communitykit_audience', 'window.communityKitAudience = ' . wp_json_encode( communitykit_audience_script_data(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}
	if ( $form && ! $with_form ) {
		$with_form = true;
		wp_add_inline_script( 'communitykit_audience', 'window.communityKitAudienceForm = ' . wp_json_encode( communitykit_audience_form_data(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}
}

/**
 * For the members mentioned in a post being written: their name, and whether
 * they are a friend of the writer or in the group it goes to. Nothing else
 * is told: not who is no member, who is left out because the two may not
 * interact, or who is a moderator (they see every post, so no warning would
 * be true); all of these are simply missing from the answer.
 *
 * @since 1.6.0
 *
 * @param string[] $names    Mention names, without the @. At most 20 count.
 * @param int      $group_id Group, or 0.
 * @return array<string, array{name: string, first: string, friend: bool, member: bool}> By mention name.
 */
function communitykit_audience_mentioned( $names, $group_id = 0 ) {
	$me    = get_current_user_id();
	$names = array_filter( array_slice( array_map( 'strval', $names ), 0, 20 ) );
	$found = array();
	if ( ! $me || ! $names ) {
		return $found;
	}

	foreach ( (array) bp_activity_find_mentions( '@' . implode( ' @', $names ) . ' ' ) as $user_id => $name ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || $user_id === $me || communitykit_visibility_is_moderator( $user_id ) || ! communitykit_can_interact( $me, $user_id, 'mention' ) ) {
			continue;
		}
		$full                    = html_entity_decode( (string) bp_core_get_user_displayname( $user_id ), ENT_QUOTES, 'UTF-8' );
		$found[ (string) $name ] = array(
			'name'   => $full,
			// As BuddyPress greets: "What's new, Alice?".
			'first'  => (string) bp_get_user_firstname( $full ),
			'friend' => communitykit_visibility_are_friends( $me, $user_id ),
			'member' => $group_id > 0 && (bool) groups_is_user_member( $user_id, $group_id ),
		);
	}

	return $found;
}

/**
 * AJAX: communitykit_audience_mentioned(). For a group only for who can look
 * up its members: anyone in a public group, else its own members.
 *
 * @since 1.6.0
 */
function communitykit_audience_ajax_mentions() {
	if ( ! check_ajax_referer( COMMUNITYKIT_AUDIENCE_NONCE, 'nonce', false ) || ! is_user_logged_in() ) {
		wp_send_json_error( null, 403 );
	}

	$group_id = isset( $_POST['group'] ) ? absint( wp_unslash( $_POST['group'] ) ) : 0;
	if ( $group_id ) {
		$group = bp_is_active( 'groups' ) ? groups_get_group( $group_id ) : null;
		if ( ! $group || empty( $group->id ) || ( 'public' !== $group->status && ! groups_is_user_member( get_current_user_id(), $group_id ) && ! bp_current_user_can( 'bp_moderate' ) ) ) {
			wp_send_json_error( null, 403 );
		}
	}
	$names = isset( $_POST['names'] ) && is_string( $_POST['names'] ) ? preg_split( '/[^A-Za-z0-9_.@-]+/', sanitize_text_field( wp_unslash( $_POST['names'] ) ), -1, PREG_SPLIT_NO_EMPTY ) : array();

	wp_send_json_success( (object) communitykit_audience_mentioned( (array) $names, $group_id ) );
}
