<?php
/**
 * Member Privacy: the questions, the members' answers and the rules. Every
 * check of the module asks here, and so may other code:
 *
 * - buddy_extras_member_can_open_profile( $member_id, $viewer_id )
 * - buddy_extras_member_can_be_befriended( $member_id, $viewer_id )
 * - buddy_extras_member_can_be_messaged( $member_id, $viewer_id )
 * - buddy_extras_member_is_listed( $member_id, $viewer_id )
 * - buddy_extras_member_shows_last_active( $member_id, $viewer_id )
 * - the same rules for lists, as SQL: buddy_extras_member_closed_sql(),
 *   buddy_extras_member_unlisted_sql(), buddy_extras_member_inactive_sql().
 *
 * Loaded whenever BuddyPress is active; with the module off, or a question
 * the site does not ask, everything is open. Notes and the list of places
 * that ask: docs/features/member-privacy.md.
 *
 * @package Buddy_Extras
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * User meta key of an answer: this and the question's id. Only answers other
 * than the first (open) one are stored, so a list only meets the members who
 * chose something.
 */
const BUDDY_EXTRAS_MEMBER_PRIVACY_META = 'buddy_extras_member_privacy_';

/**
 * The questions with their possible answers, the open one first.
 *
 * @since 1.6.0
 *
 * @return array<string, string[]>
 */
function buddy_extras_member_privacy_answers() {
	return array(
		'profile'  => array( 'all', 'loggedin', 'friends' ),
		'requests' => array( 'all', 'fof', 'nobody' ),
		'messages' => array( 'all', 'friends', 'nobody' ),
		'listed'   => array( 'yes', 'no' ),
		'active'   => array( 'yes', 'no' ),
	);
}

/**
 * Whether members are asked a question: the module is active, the site
 * offers it, and the BuddyPress component it is about is active.
 *
 * @since 1.6.0
 *
 * @param string $question Question id.
 * @return bool
 */
function buddy_extras_member_privacy_asks( $question ) {
	if ( ! buddy_extras_is_module_active( 'member_privacy' ) || ! buddy_extras_get_setting( 'member_privacy_' . $question ) ) {
		return false;
	}

	return ( 'requests' !== $question || bp_is_active( 'friends' ) ) && ( 'messages' !== $question || bp_is_active( 'messages' ) );
}

/**
 * A member's stored answer, whether or not the question is asked now.
 *
 * @since 1.6.0
 *
 * @param int    $member_id Member.
 * @param string $question  Question id.
 * @return string
 */
function buddy_extras_member_privacy_stored( $member_id, $question ) {
	$answers = buddy_extras_member_privacy_answers();
	$stored  = (string) get_user_meta( (int) $member_id, BUDDY_EXTRAS_MEMBER_PRIVACY_META . $question, true );

	return in_array( $stored, $answers[ $question ], true ) ? $stored : $answers[ $question ][0];
}

/**
 * The answer that counts: the stored one, or the open one while the question
 * is not asked. Without the Friends component nobody is a friend, so an
 * answer that names friends lets nobody in.
 *
 * @since 1.6.0
 *
 * @param int    $member_id Member.
 * @param string $question  Question id.
 * @return string
 */
function buddy_extras_member_privacy_answer( $member_id, $question ) {
	if ( ! buddy_extras_member_privacy_asks( $question ) ) {
		$answers = buddy_extras_member_privacy_answers();

		return $answers[ $question ][0];
	}

	return buddy_extras_member_privacy_stored( $member_id, $question );
}

/**
 * Stores a member's answer.
 *
 * @since 1.6.0
 *
 * @param int    $member_id Member.
 * @param string $question  Question id.
 * @param string $answer    Answer.
 * @return bool Whether the question and the answer exist.
 */
function buddy_extras_member_privacy_set( $member_id, $question, $answer ) {
	$answers = buddy_extras_member_privacy_answers();
	if ( (int) $member_id < 1 || ! isset( $answers[ $question ] ) || ! in_array( $answer, $answers[ $question ], true ) ) {
		return false;
	}

	if ( $answers[ $question ][0] === $answer ) {
		delete_user_meta( (int) $member_id, BUDDY_EXTRAS_MEMBER_PRIVACY_META . $question );
	} else {
		update_user_meta( (int) $member_id, BUDDY_EXTRAS_MEMBER_PRIVACY_META . $question, $answer );
	}

	return true;
}

/**
 * Whether the answers do not apply to a viewer: the member themself and
 * moderators.
 *
 * @since 1.6.0
 *
 * @param int $member_id Member.
 * @param int $viewer_id Viewer.
 * @return bool
 */
function buddy_extras_member_privacy_exempt( $member_id, $viewer_id ) {
	return $viewer_id > 0 && ( (int) $member_id === $viewer_id || buddy_extras_visibility_is_moderator( $viewer_id ) );
}

/**
 * Whether a viewer can open a member's profile.
 *
 * @since 1.6.0
 *
 * @param int      $member_id Member.
 * @param int|null $viewer_id Viewer (null: the current one; 0: a visitor).
 * @return bool
 */
function buddy_extras_member_can_open_profile( $member_id, $viewer_id = null ) {
	$viewer_id = buddy_extras_visibility_resolve_viewer( $viewer_id );
	$can       = true;
	if ( ! buddy_extras_member_privacy_exempt( $member_id, $viewer_id ) ) {
		$answer = buddy_extras_member_privacy_answer( $member_id, 'profile' );
		if ( 'loggedin' === $answer ) {
			$can = $viewer_id > 0;
		} elseif ( 'friends' === $answer ) {
			$can = buddy_extras_visibility_are_friends( $member_id, $viewer_id );
		}
		$can = $can && buddy_extras_can_interact( $viewer_id, (int) $member_id, 'profile' );
	}

	/**
	 * Filters whether a viewer can open a member's profile. The lists that
	 * leave such members out do so in SQL (buddy_extras_member_closed_sql).
	 *
	 * @since 1.6.0
	 *
	 * @param bool $can       Whether they can.
	 * @param int  $member_id Member.
	 * @param int  $viewer_id Viewer, 0 for a visitor.
	 */
	return (bool) apply_filters( 'buddy_extras_member_can_open_profile', $can, (int) $member_id, $viewer_id );
}

/**
 * Whether a viewer can ask a member to be friends (a new request: accepting
 * one, or one sent earlier, is not asked here).
 *
 * @since 1.6.0
 *
 * @param int      $member_id Member who would be asked.
 * @param int|null $viewer_id Who asks (null: the current member).
 * @return bool
 */
function buddy_extras_member_can_be_befriended( $member_id, $viewer_id = null ) {
	$viewer_id = buddy_extras_visibility_resolve_viewer( $viewer_id );
	$can       = $viewer_id > 0;
	if ( $can && ! buddy_extras_member_privacy_exempt( $member_id, $viewer_id ) ) {
		$answer = buddy_extras_member_privacy_answer( $member_id, 'requests' );
		if ( 'nobody' === $answer ) {
			$can = false;
		} elseif ( 'fof' === $answer ) {
			$can = (bool) array_intersect( buddy_extras_member_privacy_friend_ids( $member_id ), buddy_extras_member_privacy_friend_ids( $viewer_id ) );
		}
		$can = $can && buddy_extras_can_interact( $viewer_id, (int) $member_id, 'friend_request' );
	}

	/**
	 * Filters whether a viewer can send a member a friend request.
	 *
	 * @since 1.6.0
	 *
	 * @param bool $can       Whether they can.
	 * @param int  $member_id Member.
	 * @param int  $viewer_id Viewer, 0 for a visitor.
	 */
	return (bool) apply_filters( 'buddy_extras_member_can_be_befriended', $can, (int) $member_id, $viewer_id );
}

/**
 * Whether a viewer can start a private conversation with a member (one that
 * exists goes on).
 *
 * @since 1.6.0
 *
 * @param int      $member_id Member who would get the message.
 * @param int|null $viewer_id Who writes (null: the current member).
 * @return bool
 */
function buddy_extras_member_can_be_messaged( $member_id, $viewer_id = null ) {
	$viewer_id = buddy_extras_visibility_resolve_viewer( $viewer_id );
	$can       = $viewer_id > 0;
	if ( $can && ! buddy_extras_member_privacy_exempt( $member_id, $viewer_id ) ) {
		$answer = buddy_extras_member_privacy_answer( $member_id, 'messages' );
		if ( 'nobody' === $answer ) {
			$can = false;
		} elseif ( 'friends' === $answer ) {
			$can = buddy_extras_visibility_are_friends( $member_id, $viewer_id );
		}
		$can = $can && buddy_extras_can_interact( $viewer_id, (int) $member_id, 'message' );
	}

	/**
	 * Filters whether a viewer can start a private conversation with a member.
	 *
	 * @since 1.6.0
	 *
	 * @param bool $can       Whether they can.
	 * @param int  $member_id Member.
	 * @param int  $viewer_id Viewer, 0 for a visitor.
	 */
	return (bool) apply_filters( 'buddy_extras_member_can_be_messaged', $can, (int) $member_id, $viewer_id );
}

/**
 * Whether a viewer finds a member in the members list, in search and in
 * suggestions.
 *
 * @since 1.6.0
 *
 * @param int      $member_id Member.
 * @param int|null $viewer_id Viewer (null: the current one; 0: a visitor).
 * @return bool
 */
function buddy_extras_member_is_listed( $member_id, $viewer_id = null ) {
	$viewer_id = buddy_extras_visibility_resolve_viewer( $viewer_id );
	$listed    = 'no' !== buddy_extras_member_privacy_answer( $member_id, 'listed' )
		|| buddy_extras_member_privacy_exempt( $member_id, $viewer_id )
		|| buddy_extras_visibility_are_friends( $member_id, $viewer_id );

	/**
	 * Filters whether a viewer finds a member in lists. The lists themselves
	 * do it in SQL (buddy_extras_member_unlisted_sql).
	 *
	 * @since 1.6.0
	 *
	 * @param bool $listed    Whether they do.
	 * @param int  $member_id Member.
	 * @param int  $viewer_id Viewer, 0 for a visitor.
	 */
	return (bool) apply_filters( 'buddy_extras_member_is_listed', $listed, (int) $member_id, $viewer_id );
}

/**
 * Whether a viewer sees when a member was last active: never to who may not
 * open the profile.
 *
 * @since 1.6.0
 *
 * @param int      $member_id Member.
 * @param int|null $viewer_id Viewer (null: the current one; 0: a visitor).
 * @return bool
 */
function buddy_extras_member_shows_last_active( $member_id, $viewer_id = null ) {
	$viewer_id = buddy_extras_visibility_resolve_viewer( $viewer_id );
	$shows     = buddy_extras_member_privacy_exempt( $member_id, $viewer_id )
		|| ( 'no' !== buddy_extras_member_privacy_answer( $member_id, 'active' ) && buddy_extras_member_can_open_profile( $member_id, $viewer_id ) );

	/**
	 * Filters whether a viewer sees when a member was last active. Lists
	 * ordered by it use SQL (buddy_extras_member_inactive_sql).
	 *
	 * @since 1.6.0
	 *
	 * @param bool $shows     Whether they do.
	 * @param int  $member_id Member.
	 * @param int  $viewer_id Viewer, 0 for a visitor.
	 */
	return (bool) apply_filters( 'buddy_extras_member_shows_last_active', $shows, (int) $member_id, $viewer_id );
}

/**
 * A member's friends (none with the Friends component off).
 *
 * @since 1.6.0
 *
 * @param int $member_id Member.
 * @return int[]
 */
function buddy_extras_member_privacy_friend_ids( $member_id ) {
	return $member_id > 0 && bp_is_active( 'friends' ) ? array_values( array_filter( array_map( 'intval', (array) friends_get_friend_user_ids( (int) $member_id ) ) ) ) : array();
}

/**
 * Who a list is for, or null when nothing is left out: moderators, wp-admin
 * screens outside AJAX, and scheduled jobs (nobody is looking).
 *
 * @since 1.6.0
 *
 * @return int|null Member, 0 for a visitor.
 */
function buddy_extras_member_privacy_viewer() {
	$viewer_id = (int) bp_loggedin_user_id();
	$filtered  = ! ( is_admin() && ! wp_doing_ajax() ) && ! wp_doing_cron() && ! buddy_extras_visibility_is_moderator( $viewer_id );

	/**
	 * Filters who member lists are drawn for.
	 *
	 * @since 1.6.0
	 *
	 * @param int|null $viewer_id Member, 0 for a visitor, null to leave nobody out.
	 */
	$viewer_id = apply_filters( 'buddy_extras_member_privacy_viewer', $filtered ? $viewer_id : null );

	return null === $viewer_id ? null : (int) $viewer_id;
}

/**
 * The answers of a member's friends: who of them gave which answer. A list
 * lets friends through, and this keeps its SQL to the few friends that it
 * would leave out, whatever the number of friends.
 *
 * Kept for the request; any change of an answer forgets it
 * (buddy_extras_member_privacy_forget()).
 *
 * @since 1.6.0
 * @access private
 *
 * @param int $viewer_id Member.
 * @return array<string, int[]> "question=answer" => friends.
 */
function buddy_extras_member_privacy_friend_answers( $viewer_id ) {
	global $wpdb;

	$friends = buddy_extras_member_privacy_given() ? buddy_extras_member_privacy_friend_ids( $viewer_id ) : array();
	if ( ! $friends ) {
		return array();
	}

	$key   = 'friends:' . implode( ',', $friends );
	$known = buddy_extras_member_privacy_memory( $key );
	if ( is_array( $known ) ) {
		return $known;
	}

	$keys = array();
	foreach ( array_keys( buddy_extras_member_privacy_answers() ) as $question ) {
		$keys[] = BUDDY_EXTRAS_MEMBER_PRIVACY_META . $question;
	}
	$known = array();
	foreach ( array_chunk( $friends, 1000 ) as $chunk ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Kept for the request.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, meta_key AS question, meta_value AS answer FROM %i WHERE user_id IN ( ' . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ' ) AND meta_key IN ( ' . implode( ', ', array_fill( 0, count( $keys ), '%s' ) ) . ' )', array_merge( array( $wpdb->usermeta ), array_map( 'intval', $chunk ), $keys ) ) );
		foreach ( $rows as $row ) {
			$known[ substr( $row->question, strlen( BUDDY_EXTRAS_MEMBER_PRIVACY_META ) ) . '=' . $row->answer ][] = (int) $row->user_id;
		}
	}
	buddy_extras_member_privacy_memory( $key, $known );

	return $known;
}

/**
 * Whether anybody gave any answer. Until somebody does, this one query is all
 * a list costs. Kept for the request.
 *
 * @since 1.6.0
 * @access private
 *
 * @return bool
 */
function buddy_extras_member_privacy_given() {
	global $wpdb;

	$given = buddy_extras_member_privacy_memory( 'given' );
	if ( null === $given ) {
		$keys = array();
		foreach ( array_keys( buddy_extras_member_privacy_answers() ) as $question ) {
			$keys[] = BUDDY_EXTRAS_MEMBER_PRIVACY_META . $question;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Kept for the request.
		$given = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM %i WHERE meta_key IN ( ' . implode( ', ', array_fill( 0, count( $keys ), '%s' ) ) . ' ) LIMIT 1', array_merge( array( $wpdb->usermeta ), $keys ) ) );
		buddy_extras_member_privacy_memory( 'given', $given );
	}

	return $given > 0;
}

/**
 * What lists found out about the answers, for the request.
 *
 * @since 1.6.0
 * @access private
 *
 * @param string|null $key   What, or null to forget everything.
 * @param mixed       $value Value to keep (null: read only).
 * @return mixed Null when not known.
 */
function buddy_extras_member_privacy_memory( $key, $value = null ) {
	static $memory = array();

	if ( null === $key ) {
		$memory = array();

		return null;
	}
	if ( null !== $value ) {
		$memory[ $key ] = $value;
	}

	return $memory[ $key ] ?? null;
}

/**
 * Forgets it when an answer changes, by whatever code.
 *
 * @since 1.6.0
 *
 * @param int|int[] $meta_id  Row or rows.
 * @param int       $user_id  Member.
 * @param string    $meta_key Key.
 */
function buddy_extras_member_privacy_forget( $meta_id, $user_id, $meta_key ) {
	if ( 0 === strpos( (string) $meta_key, BUDDY_EXTRAS_MEMBER_PRIVACY_META ) ) {
		buddy_extras_member_privacy_memory( null );
	}
}

/**
 * A condition that is true for the members who gave one of some answers,
 * the viewer left out, and friends too where an answer says so.
 *
 * One set of members per question, each read by the index on meta_key; not a
 * look at every member. Not one set for all questions: with an OR over two
 * keys MySQL 8 read the whole user meta table. And '' when no member is
 * meant, so that a site where nobody chose anything runs BuddyPress's own
 * queries.
 *
 * @since 1.6.0
 * @access private
 *
 * @param string                         $column    Member id column.
 * @param array<int, array<int, string>> $answers   Question, answer, and 'friends' when friends are let through.
 * @param int                            $viewer_id Viewer.
 * @return string '' when no answer can matter.
 */
function buddy_extras_member_privacy_answers_sql( $column, $answers, $viewer_id ) {
	global $wpdb;

	if ( ! buddy_extras_visibility_valid_column( $column ) || ! buddy_extras_member_privacy_given() ) {
		return '';
	}

	$questions = array();
	foreach ( $answers as $answer ) {
		if ( ! buddy_extras_member_privacy_asks( $answer[0] ) ) {
			continue;
		}
		$one = $wpdb->prepare( 'bxmp.meta_value = %s', $answer[1] );
		if ( isset( $answer[2] ) ) {
			$friends = buddy_extras_member_privacy_friend_answers( $viewer_id )[ $answer[0] . '=' . $answer[1] ] ?? array();
			$one    .= $friends ? ' AND bxmp.user_id NOT IN ( ' . implode( ', ', $friends ) . ' )' : '';
		}
		$questions[ $answer[0] ][] = '( ' . $one . ' )';
	}

	$sets = array();
	foreach ( $questions as $question => $any ) {
		$members = $wpdb->prepare( "SELECT bxmp.user_id FROM {$wpdb->usermeta} bxmp WHERE bxmp.meta_key = %s", BUDDY_EXTRAS_MEMBER_PRIVACY_META . $question ) . ' AND ( ' . implode( ' OR ', $any ) . ' )' . ( $viewer_id > 0 ? ' AND bxmp.user_id <> ' . (int) $viewer_id : '' );
		$found   = buddy_extras_member_privacy_memory( $members );
		if ( null === $found ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Kept for the request; prepared above.
			$found = (int) $wpdb->get_var( $members . ' LIMIT 1' );
			buddy_extras_member_privacy_memory( $members, $found );
		}
		if ( $found ) {
			$sets[] = "{$column} IN ( {$members} )";
		}
	}

	return $sets ? '( ' . implode( ' OR ', $sets ) . ' )' : '';
}

/**
 * SQL that is true for the members whose profile the viewer cannot open.
 * For all three: '' when there is nobody to leave out. The caller leaves
 * moderators out (buddy_extras_member_privacy_viewer()), and puts NOT before
 * it to keep the others. A block is not in it
 * (buddy_extras_hidden_members_sql()).
 *
 * @since 1.6.0
 *
 * @param string $column    Member id column (`u.ID`).
 * @param int    $viewer_id Viewer, 0 for a visitor.
 * @return string
 */
function buddy_extras_member_closed_sql( $column, $viewer_id ) {
	$answers = array( array( 'profile', 'friends', 'friends' ) );
	if ( (int) $viewer_id < 1 ) {
		$answers[] = array( 'profile', 'loggedin' );
	}

	/**
	 * Filters the SQL condition that is true for members whose profile the
	 * viewer cannot open.
	 *
	 * @since 1.6.0
	 *
	 * @param string $sql       Condition, '' for none.
	 * @param string $column    Member id column.
	 * @param int    $viewer_id Viewer.
	 */
	return (string) apply_filters( 'buddy_extras_member_closed_sql', buddy_extras_member_privacy_answers_sql( $column, $answers, (int) $viewer_id ), $column, (int) $viewer_id );
}

/**
 * SQL that is true for the members the viewer does not find in lists.
 *
 * @since 1.6.0
 *
 * @param string $column    Member id column.
 * @param int    $viewer_id Viewer, 0 for a visitor.
 * @return string
 */
function buddy_extras_member_unlisted_sql( $column, $viewer_id ) {
	$sql = buddy_extras_member_privacy_answers_sql( $column, array( array( 'listed', 'no', 'friends' ) ), (int) $viewer_id );

	/**
	 * Filters the SQL condition that is true for members the viewer does not
	 * find in lists.
	 *
	 * @since 1.6.0
	 *
	 * @param string $sql       Condition, '' for none.
	 * @param string $column    Member id column.
	 * @param int    $viewer_id Viewer.
	 */
	return (string) apply_filters( 'buddy_extras_member_unlisted_sql', $sql, $column, (int) $viewer_id );
}

/**
 * SQL that is true for the members whose last activity the viewer does not
 * see.
 *
 * @since 1.6.0
 *
 * @param string $column    Member id column.
 * @param int    $viewer_id Viewer, 0 for a visitor.
 * @return string
 */
function buddy_extras_member_inactive_sql( $column, $viewer_id ) {
	$answers = array( array( 'active', 'no' ), array( 'profile', 'friends', 'friends' ) );
	if ( (int) $viewer_id < 1 ) {
		$answers[] = array( 'profile', 'loggedin' );
	}

	/**
	 * Filters the SQL condition that is true for members whose last activity
	 * the viewer does not see.
	 *
	 * @since 1.6.0
	 *
	 * @param string $sql       Condition, '' for none.
	 * @param string $column    Member id column.
	 * @param int    $viewer_id Viewer.
	 */
	return (string) apply_filters( 'buddy_extras_member_inactive_sql', buddy_extras_member_privacy_answers_sql( $column, $answers, (int) $viewer_id ), $column, (int) $viewer_id );
}

/**
 * The questions and answers in words, as the page shows them.
 *
 * @since 1.6.0
 *
 * @return array<string, array<string, mixed>> Question => label, explain, options (none for a checkbox).
 */
function buddy_extras_member_privacy_questions() {
	return array(
		'profile'  => array(
			'label'   => __( 'Who can open my profile?', 'buddy-extras' ),
			'explain' => __( 'Others see only your name and picture. This does not change who sees your posts.', 'buddy-extras' ),
			'options' => array(
				'all'      => __( 'Everyone', 'buddy-extras' ),
				'loggedin' => __( 'Logged-in members', 'buddy-extras' ),
				'friends'  => __( 'My friends', 'buddy-extras' ),
			),
		),
		'requests' => array(
			'label'   => __( 'Who can send me friend requests?', 'buddy-extras' ),
			'explain' => __( 'Others get no Add Friend button. Friends you already have stay your friends.', 'buddy-extras' ),
			'options' => array(
				'all'    => __( 'All members', 'buddy-extras' ),
				'fof'    => __( 'Friends of my friends', 'buddy-extras' ),
				'nobody' => __( 'Nobody', 'buddy-extras' ),
			),
		),
		'messages' => array(
			'label'   => __( 'Who can send me private messages?', 'buddy-extras' ),
			'explain' => __( 'Others get no Private Message button. Conversations you already have go on.', 'buddy-extras' ),
			'options' => array(
				'all'     => __( 'All members', 'buddy-extras' ),
				'friends' => __( 'My friends', 'buddy-extras' ),
				'nobody'  => __( 'Nobody', 'buddy-extras' ),
			),
		),
		'listed'   => array(
			'label'   => __( 'Show me in the members list and in search', 'buddy-extras' ),
			'explain' => __( 'If not, your friends still see you in their own list of friends.', 'buddy-extras' ),
		),
		'active'   => array(
			'label'   => __( 'Show when I was last active', 'buddy-extras' ),
			'explain' => __( 'If not, “Active 5 minutes ago” is gone from your profile and from the members list.', 'buddy-extras' ),
		),
	);
}

/**
 * Personal data exporter: the answers a member gave.
 *
 * No eraser on purpose: removing the answers would open the profile of a
 * member who closed it. They go with the account.
 *
 * @since 1.6.0
 *
 * @param string $email_address Member's email.
 * @return array<string, mixed>
 */
function buddy_extras_member_privacy_export( $email_address ) {
	$user = get_user_by( 'email', $email_address );
	$data = array();
	if ( $user ) {
		foreach ( buddy_extras_member_privacy_questions() as $question => $text ) {
			if ( '' === (string) get_user_meta( $user->ID, BUDDY_EXTRAS_MEMBER_PRIVACY_META . $question, true ) ) {
				continue;
			}
			$answer = buddy_extras_member_privacy_stored( $user->ID, $question );
			$data[] = array(
				'name'  => $text['label'],
				'value' => isset( $text['options'] ) ? $text['options'][ $answer ] : ( 'no' === $answer ? __( 'No', 'buddy-extras' ) : __( 'Yes', 'buddy-extras' ) ),
			);
		}
	}

	return array(
		'data' => $data ? array(
			array(
				'group_id'    => 'buddy-extras-member-privacy',
				'group_label' => __( 'Privacy settings', 'buddy-extras' ),
				'item_id'     => 'buddy-extras-member-privacy-' . $user->ID,
				'data'        => $data,
			),
		) : array(),
		'done' => true,
	);
}
