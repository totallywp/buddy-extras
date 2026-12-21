<?php
/**
 * Integration test of changing who can see a post afterwards
 * (includes/audience/audience-edit.php, docs/features/audience.md,
 * "Changing it afterwards"):
 * - the list in Edit Activity's form: for the author's posts only, what is
 *   not available and why, the note of a smaller choice, a private group's
 *   sentence;
 * - saving with the text: smaller in force before the text (a newly
 *   mentioned stranger hears nothing), bigger after it (and is then told),
 *   bigger refused after replies, a reply arriving between opening and
 *   saving (refused, the text not saved either);
 * - the entry action: when it is shown (Edit Activity off, its time limit
 *   passed; not for moderators on others' posts), its AJAX actions with
 *   nonce and permission, a refusal giving the old choice back.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride, WordPress.DB.DirectDatabaseQuery, WordPress.Security.NonceVerification -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $wpdb, $tae_failures, $tae_passes, $tae_created, $tae_settings, $tae_state, $tae_mails;

$tae_failures = array();
$tae_passes   = 0;
$tae_mails    = array();
$tae_created  = array(
	'users'      => array(),
	'activities' => array(),
	'groups'     => array(),
);
$tae_settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, null );
$tae_state    = get_option( BUDDY_EXTRAS_AUDIENCE_OPTION, null );

if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'activity' ) || ! bp_is_active( 'groups' ) || ! bp_is_active( 'friends' ) || ! bp_is_active( 'notifications' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress and its activity, groups, friends and notifications components.' );
}

/**
 * Records a check.
 *
 * @param bool   $condition Passed.
 * @param string $message   What.
 */
function tae_assert( $condition, $message ) {
	global $tae_failures, $tae_passes;
	if ( $condition ) {
		++$tae_passes;
	} else {
		$tae_failures[] = $message;
		WP_CLI::warning( 'FAIL: ' . $message );
	}
}

/**
 * Records an equality check.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What.
 */
function tae_equals( $expected, $actual, $message ) {
	tae_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Name (one word).
 * @return int
 */
function tae_user( $name ) {
	global $tae_created;
	$login = 'bxaude' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name,
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create ' . $login . ': ' . $id->get_error_message() );
	}
	bp_update_user_last_activity( $id );
	$tae_created['users'][] = (int) $id;

	return (int) $id;
}

/**
 * Acts as a member.
 *
 * @param int $user_id Member, 0 for a visitor.
 */
function tae_as( $user_id ) {
	wp_set_current_user( $user_id );
}

/**
 * A post of a member, with an audience.
 *
 * @param int    $user_id  Author.
 * @param string $content  Text.
 * @param string $level    Level.
 * @param int    $group_id Group, or 0.
 * @return int
 */
function tae_post( $user_id, $content, $level = 'public', $group_id = 0 ) {
	global $tae_created;
	$id = $group_id
		? (int) groups_post_update(
			array(
				'user_id'  => $user_id,
				'group_id' => $group_id,
				'content'  => $content,
			)
		)
		: (int) bp_activity_post_update(
			array(
				'user_id' => $user_id,
				'content' => $content,
			)
		);
	if ( 'public' !== $level ) {
		buddy_extras_change_activity_audience( $id, $level, array( 'force' => true ) );
	}
	$tae_created['activities'][] = $id;

	return $id;
}

/**
 * A reply.
 *
 * @param int    $post_id Post.
 * @param int    $user_id Author of the reply.
 * @param string $content Text.
 * @return int
 */
function tae_reply( $post_id, $user_id, $content = 'A reply' ) {
	return (int) bp_activity_new_comment(
		array(
			'activity_id' => $post_id,
			'user_id'     => $user_id,
			'content'     => $content,
		)
	);
}

/**
 * Saves an edit as the form sends it.
 *
 * @param int    $id      Post.
 * @param int    $user_id Who edits.
 * @param string $text    New text.
 * @param string $level   Choice sent, '' for none.
 * @return array|WP_Error
 */
function tae_edit( $id, $user_id, $text, $level = '' ) {
	tae_as( $user_id );
	// Every save of an existing item turns BuddyPress's mention notices off
	// for the rest of the request; an edit lifts it for itself.
	remove_filter( 'bp_activity_at_name_do_notifications', '__return_false' );

	return buddy_extras_edit_activity_save_edit(
		$id,
		array(
			'text'    => $text,
			'user_id' => $user_id,
			'fields'  => '' === $level ? array() : array( 'buddy_extras_audience' => $level ),
		)
	);
}

/**
 * Mention notices of a member about an item.
 *
 * @param int $user_id Member.
 * @param int $item_id Activity.
 * @return int
 */
function tae_mentions( $user_id, $item_id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND item_id = %d AND component_action = %s', buddypress()->notifications->table_name, $user_id, $item_id, 'new_at_mention' ) );
}

/**
 * Emails BuddyPress would send to a member (recorded after every check).
 *
 * @param int $user_id Member.
 * @return int
 */
function tae_mails( $user_id ) {
	global $tae_mails;
	return count( array_keys( $tae_mails, (int) $user_id, true ) );
}

/**
 * The text of a post as stored.
 *
 * @param int $id Post.
 * @return string
 */
function tae_text( $id ) {
	return trim( wp_strip_all_tags( stripslashes( (string) ( new BP_Activity_Activity( $id ) )->content ) ) );
}

/**
 * Calls an AJAX handler; returns its JSON answer.
 *
 * @param string               $handler Function.
 * @param array<string, mixed> $post    The request.
 * @return array<string, mixed>
 */
function tae_ajax( $handler, $post ) {
	$_POST                     = $post;
	$_REQUEST                  = $post;
	$_SERVER['REQUEST_METHOD'] = 'POST';
	add_filter( 'wp_doing_ajax', '__return_true' );
	$die = static function () {
		return static function () {
			throw new RuntimeException( 'die' );
		};
	};
	add_filter( 'wp_die_ajax_handler', $die );
	ob_start();
	try {
		call_user_func( $handler );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	$out = (string) ob_get_clean();
	remove_filter( 'wp_die_ajax_handler', $die );
	remove_filter( 'wp_doing_ajax', '__return_true' );
	$_POST    = array();
	$_REQUEST = array();

	return (array) json_decode( $out, true );
}

/**
 * Changes settings (merged).
 *
 * @param array<string, mixed> $values Values.
 */
function tae_settings( $values ) {
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, array_merge( (array) get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() ), $values ) );
}

/**
 * Deletes what the test made and puts the options back.
 */
function tae_restore() {
	global $tae_created, $tae_settings, $tae_state;
	tae_as( 0 );
	foreach ( $tae_created['activities'] as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
		bp_activity_delete( array( 'item_id' => $id, 'type' => 'activity_comment' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test call.
	}
	foreach ( $tae_created['groups'] as $id ) {
		groups_delete_group( $id );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $tae_created['users'] as $id ) {
		if ( get_userdata( $id ) ) {
			wp_delete_user( $id );
		}
	}
	$tae_created = array(
		'users'      => array(),
		'activities' => array(),
		'groups'     => array(),
	);
	if ( null === $tae_settings ) {
		delete_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	} else {
		update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $tae_settings );
	}
	if ( null !== $tae_state ) {
		update_option( BUDDY_EXTRAS_AUDIENCE_OPTION, $tae_state );
	}
}
register_shutdown_function( 'tae_restore' );

$_SERVER['HTTP_HOST'] = (string) wp_parse_url( home_url(), PHP_URL_HOST );
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
add_filter( 'buddy_extras_audience_list_exempt', '__return_false' );
// No mail leaves; what BuddyPress would send is recorded.
add_filter( 'pre_wp_mail', '__return_true' );
add_filter(
	'bp_email_validate',
	static function ( $retval, $email ) {
		global $tae_mails;
		if ( true === $retval ) {
			foreach ( $email->get_to() as $recipient ) {
				$user        = $recipient->get_user();
				$tae_mails[] = $user ? (int) $user->ID : 0;
			}
		}
		return $retval;
	},
	99,
	2
);

try {
	tae_settings(
		array(
			'audience'                       => true,
			'audience_default'               => 'public',
			'privacy'                        => false,
			'edit_activity'                  => true,
			'edit_activity_access'           => 'author',
			'edit_activity_updates'          => true,
			'edit_activity_comments'         => true,
			'edit_activity_timeout'          => 0,
			'edit_activity_admins_unlimited' => true,
		)
	);
	call_user_func( buddy_extras_get_module( 'audience' )['load'], true );
	tae_assert( function_exists( 'buddy_extras_audience_edit_setup' ), 'on: the change is loaded' );
	tae_equals( 90, has_filter( 'buddy_extras_edit_activity_fields', 'buddy_extras_audience_edit_fields' ), 'the list in Edit Activity\'s form, after the other fields' );
	tae_assert( null !== buddy_extras_get_entry_action( 'audience' ), 'the entry action is registered' );

	$ann  = tae_user( 'Ann' );
	$bea  = tae_user( 'Bea' );
	$cas  = tae_user( 'Cas' );
	$dan  = tae_user( 'Dan' );
	$gus  = tae_user( 'Gus' );
	$nice = static function ( $id ) {
		return get_userdata( $id )->user_nicename;
	};
	( new WP_User( $gus ) )->add_cap( 'bp_moderate' );
	clean_user_cache( $gus );
	friends_add_friend( $ann, $bea, true );
	friends_add_friend( $ann, $dan, true );
	$shut                  = (int) groups_create_group(
		array(
			'creator_id' => $ann,
			'name'       => 'Book Club',
			'slug'       => 'bxaude-shut',
			'status'     => 'private',
		)
	);
	$tae_created['groups'] = array( $shut );

	/*
	 * -----------------------------------------------------------------------
	 * 1. The list in the edit form.
	 * -----------------------------------------------------------------------
	 */
	$lake  = tae_post( $ann, 'Two pictures from our weekend at the lake.', 'friends' );
	$reply = tae_reply( $lake, $bea, 'Best weekend of the year.' );
	tae_as( $ann );
	$form = buddy_extras_edit_activity_form( new BP_Activity_Activity( $lake ) );
	preg_match_all( '#<option value="([a-z]+)"( selected=\'selected\')?( disabled=\'disabled\')?#', $form, $m );
	tae_equals( array( 'public', 'loggedin', 'friends', 'onlyme' ), $m[1], 'the author\'s own profile: four choices' );
	tae_equals( array( ' disabled=\'disabled\'', ' disabled=\'disabled\'', '', '' ), $m[3], 'bigger than the audience Bea replied under: not available' );
	tae_equals( " selected='selected'", $m[2][2], 'the present choice is selected' );
	tae_assert( false !== strpos( $form, 'You can’t choose Everyone or Logged-in members: Bea replied when only your friends could see this.' ), 'the line says who replied' );
	tae_assert( false !== strpos( html_entity_decode( $form, ENT_QUOTES ), '"onlyme":"Bea replied and will no longer see this post."' ), 'a smaller choice says who will no longer see it' );
	tae_assert( strpos( $form, 'buddy-extras-audience-edit' ) < strpos( $form, 'buddy-extras-edit-form__actions' ), 'before Save and Cancel' );
	tae_assert( false === strpos( buddy_extras_edit_activity_form( new BP_Activity_Activity( $reply ) ), 'buddy_extras_audience' ), 'a reply follows its post: no list' );
	tae_as( $gus );
	tae_assert( false === strpos( buddy_extras_edit_activity_form( new BP_Activity_Activity( $lake ) ), 'buddy_extras_audience' ), 'a moderator editing another member\'s post: no list' );
	tae_as( $ann );
	$club = tae_post( $ann, 'Chapter nine next time.', 'grouponly', $shut );
	$form = buddy_extras_edit_activity_form( new BP_Activity_Activity( $club ) );
	tae_assert( false === strpos( $form, '<select' ) && false !== strpos( $form, 'Book Club is a private group: only its members can see this post.' ), 'a private group: its sentence, no list' );
	tae_assert( is_wp_error( tae_edit( $club, $ann, 'Chapter ten.', 'public' ) ), 'a private group: a forged choice is refused' );
	tae_equals( array( 'Chapter nine next time.', 'grouponly' ), array( tae_text( $club ), buddy_extras_get_activity_audience( $club ) ), 'a private group: neither text nor choice changed' );

	/*
	 * -----------------------------------------------------------------------
	 * 2. Smaller: in force before the text, so a new mention of a stranger
	 *    tells nobody.
	 * -----------------------------------------------------------------------
	 */
	$seen  = array();
	$watch = static function ( $activity ) use ( &$seen ) {
		if ( 'activity_update' === $activity->type && ! empty( $activity->id ) ) {
			$seen[] = buddy_extras_get_activity_audience( (int) $activity->id );
		}
	};
	add_action( 'bp_activity_after_save', $watch, 0 );

	$walk = tae_post( $ann, 'A walk along the river.' );
	tae_reply( $walk, $bea, 'Lovely.' );
	$seen   = array();
	$result = tae_edit( $walk, $ann, 'A walk along the river with @' . $nice( $cas ) . ' and @' . $nice( $bea ) . '.', 'friends' );
	tae_assert( ! is_wp_error( $result ), 'smaller: saved' );
	tae_equals( array( 'friends' ), $seen, 'smaller: the audience was in force when the text was written' );
	tae_equals( 'friends', buddy_extras_get_activity_audience( $walk ), 'smaller: stored' );
	tae_assert( false !== strpos( tae_text( $walk ), 'with @' . $nice( $cas ) ), 'smaller: and the text with it' );
	tae_equals( array( 0, 0 ), array( tae_mentions( $cas, $walk ), tae_mails( $cas ) ), 'smaller: the newly mentioned stranger gets no notice and no email' );
	tae_equals( array( 1, 1 ), array( tae_mentions( $bea, $walk ), tae_mails( $bea ) ), 'smaller: a newly mentioned friend does' );
	tae_equals( '1', (string) ( new BP_Activity_Activity( $walk ) )->hide_sitewide, 'smaller: out of the streams of code that knows nothing of it' );

	/*
	 * -----------------------------------------------------------------------
	 * 3. Bigger: after the text, and then the stranger is told.
	 * -----------------------------------------------------------------------
	 */
	$hut    = tae_post( $ann, 'The key to the hut.', 'friends' );
	$seen   = array();
	$result = tae_edit( $hut, $ann, 'The key to the hut, @' . $nice( $cas ) . '.', 'public' );
	tae_assert( ! is_wp_error( $result ), 'bigger without replies: saved' );
	tae_equals( array( 'friends' ), $seen, 'bigger: the text was written while the audience was still small' );
	tae_equals( array( 'public', '0' ), array( buddy_extras_get_activity_audience( $hut ), (string) ( new BP_Activity_Activity( $hut ) )->hide_sitewide ), 'bigger: stored, back in the streams' );
	tae_equals( array( 1, 1 ), array( tae_mentions( $cas, $hut ), tae_mails( $cas ) ), 'bigger: the newly mentioned member who can see it now is told once' );
	remove_action( 'bp_activity_after_save', $watch, 0 );

	/*
	 * -----------------------------------------------------------------------
	 * 4. Bigger with replies, and a reply between opening and saving.
	 * -----------------------------------------------------------------------
	 */
	$result = tae_edit( $lake, $ann, 'Changed text.', 'public' );
	tae_assert( is_wp_error( $result ) && 'Bea replied when only your friends could see this.' === $result->get_error_message(), 'bigger after a reply: refused with the reason' );
	tae_equals( array( 'Two pictures from our weekend at the lake.', 'friends' ), array( tae_text( $lake ), buddy_extras_get_activity_audience( $lake ) ), 'refused: the text is not saved either' );
	tae_equals( true, is_array( tae_edit( $lake, $ann, 'Two pictures from our weekend.', 'onlyme' ) ), 'smaller after a reply: allowed' );
	tae_equals( false, buddy_extras_user_can_see_activity( Buddy_Extras_Activity_Audience_Column::row( $lake ), $bea ), 'smaller: Bea no longer sees it' );

	$news = tae_post( $ann, 'New signs are up.', 'friends' );
	tae_as( $ann );
	$form = buddy_extras_edit_activity_form( new BP_Activity_Activity( $news ) );
	tae_assert( false !== strpos( $form, '<option value="public"' ) && false === strpos( $form, 'disabled' ), 'nobody replied yet: every choice open' );
	tae_reply( $news, $dan, 'Great!' );
	$result = tae_edit( $news, $ann, 'New signs are up along the path.', 'public' );
	tae_assert( is_wp_error( $result ) && false !== strpos( $result->get_error_message(), 'Dan replied' ), 'a reply arrived meanwhile: checked again at Save, refused' );
	tae_equals( 'New signs are up.', tae_text( $news ), 'and the text is not saved' );
	tae_assert( ! is_wp_error( tae_edit( $news, $ann, 'New signs are up!', '' ) ), 'without the field the text alone is saved' );
	tae_equals( 'friends', buddy_extras_get_activity_audience( $news ), 'and the audience stays' );

	/*
	 * -----------------------------------------------------------------------
	 * 5. The entry action.
	 * -----------------------------------------------------------------------
	 */
	$cabin = tae_post( $ann, 'Book the cabin.', 'onlyme' );
	$row   = new BP_Activity_Activity( $cabin );
	tae_equals( false, buddy_extras_audience_edit_action_shown( $row, $ann ), 'with Edit Activity for the post: not shown (the list is in its form)' );
	tae_settings( array( 'edit_activity_timeout' => 1 ) );
	$wpdb->update( buddypress()->activity->table_name, array( 'date_recorded' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ), array( 'id' => $cabin ) );
	wp_cache_delete( $cabin, 'bp_activity' );
	$row = new BP_Activity_Activity( $cabin );
	tae_equals( true, buddy_extras_audience_edit_action_shown( $row, $ann ), 'Edit Activity\'s time limit passed: shown' );
	tae_settings(
		array(
			'edit_activity_timeout' => 0,
			'edit_activity'         => false,
		)
	);
	tae_equals( true, buddy_extras_audience_edit_action_shown( $row, $ann ), 'Edit Activity off: shown' );
	tae_equals( false, buddy_extras_audience_edit_action_shown( $row, $gus ), 'a moderator: not for another member\'s post' );
	tae_equals( false, buddy_extras_audience_edit_action_shown( new BP_Activity_Activity( $club ), $ann ), 'a private group: not shown' );

	$nonce = wp_create_nonce( BUDDY_EXTRAS_AUDIENCE_NONCE );
	tae_as( $ann );
	$box = tae_ajax(
		'buddy_extras_audience_edit_ajax_box',
		array(
			'nonce'       => $nonce,
			'activity_id' => (string) $cabin,
			'form'        => '1',
		)
	);
	tae_assert( ! empty( $box['success'] ) && false !== strpos( (string) $box['data']['html'], 'buddy-extras-audience-change__save' ), 'the list opens with Save and Cancel' );
	$bigger = tae_ajax(
		'buddy_extras_audience_edit_ajax_change',
		array(
			'nonce'       => $nonce,
			'activity_id' => (string) $cabin,
			'level'       => 'friends',
		)
	);
	tae_equals( true, $bigger['success'] ?? null, 'the action makes it bigger (nobody replied)' );
	tae_assert( false !== strpos( (string) ( $bigger['data']['mark'] ?? '' ), 'My friends' ), 'and gives the words for after the time' );
	tae_reply( $cabin, $bea, 'Count me in.' );
	$refused = tae_ajax(
		'buddy_extras_audience_edit_ajax_change',
		array(
			'nonce'       => $nonce,
			'activity_id' => (string) $cabin,
			'level'       => 'public',
		)
	);
	tae_equals( false, $refused['success'] ?? null, 'bigger after a reply: refused' );
	tae_assert( false !== strpos( (string) ( $refused['data']['message'] ?? '' ), 'Bea replied' ) && (bool) preg_match( '#value="friends" selected#', (string) ( $refused['data']['html'] ?? '' ) ), 'with the reason, and the old choice selected again' );
	$smaller = tae_ajax(
		'buddy_extras_audience_edit_ajax_change',
		array(
			'nonce'       => $nonce,
			'activity_id' => (string) $cabin,
			'level'       => 'onlyme',
		)
	);
	tae_assert( ! empty( $smaller['success'] ) && 'onlyme' === buddy_extras_get_activity_audience( $cabin ), 'smaller: always' );
	tae_equals(
		false,
		tae_ajax(
			'buddy_extras_audience_edit_ajax_change',
			array(
				'activity_id' => (string) $cabin,
				'level'       => 'friends',
			)
		)['success'] ?? null,
		'refused without the nonce'
	);
	tae_as( $bea );
	tae_equals(
		false,
		tae_ajax(
			'buddy_extras_audience_edit_ajax_change',
			array(
				'nonce'       => wp_create_nonce( BUDDY_EXTRAS_AUDIENCE_NONCE ),
				'activity_id' => (string) $cabin,
				'level'       => 'public',
			)
		)['success'] ?? null,
		'refused for somebody else\'s post'
	);
	tae_as( $gus );
	tae_equals(
		false,
		tae_ajax(
			'buddy_extras_audience_edit_ajax_box',
			array(
				'nonce'       => wp_create_nonce( BUDDY_EXTRAS_AUDIENCE_NONCE ),
				'activity_id' => (string) $cabin,
			)
		)['success'] ?? null,
		'a moderator gets no list for another member\'s post'
	);
	tae_equals( 'onlyme', buddy_extras_get_activity_audience( $cabin ), 'nothing changed by the refused requests' );
} catch ( Throwable $e ) {
	tae_assert( false, 'uncaught ' . get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

tae_restore();

$tae_failed = count( (array) $GLOBALS['tae_failures'] );
if ( $tae_failed > 0 ) {
	WP_CLI::error( sprintf( 'Post Audience edit: %d failed, %d passed.', $tae_failed, $tae_passes ) );
}
WP_CLI::success( sprintf( 'Post Audience edit: all %d checks passed.', $tae_passes ) );
