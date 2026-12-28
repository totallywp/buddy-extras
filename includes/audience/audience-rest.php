<?php
/**
 * Post Audience: the field `communitykit_audience` of BuddyPress's REST
 * activity endpoint, and the column of wp-admin's Activity screen
 * (docs/features/audience.md, "REST").
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the field: readable for whoever can read the activity, writable
 * by the author of a post.
 *
 * @since 1.6.0
 */
function communitykit_audience_rest_field() {
	bp_rest_register_field(
		'activity',
		'communitykit_audience',
		array(
			'get_callback'    => 'communitykit_audience_rest_get',
			'update_callback' => 'communitykit_audience_rest_update',
			'schema'          => array(
				'context'     => array( 'view', 'edit' ),
				'description' => __( 'Who can see the post. A reply has the audience of its post.', 'communitykit-for-buddypress' ),
				'type'        => 'string',
				'enum'        => communitykit_visibility_levels( 'activity' ),
			),
		)
	);
}

/**
 * The level of an activity in a response. Of a post that waits for a
 * moderator it is the level its author chose for later: who reads a post and
 * sends it back must not change it.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed> $item Response data.
 * @return string
 */
function communitykit_audience_rest_get( $item ) {
	$row = CommunityKit_Activity_Audience_Column::row( isset( $item['id'] ) ? (int) $item['id'] : 0 );
	if ( $row && 'activity_comment' !== $row->type && CommunityKit_Activity_Audience_Column::is_waiting( $row ) ) {
		return communitykit_activity_audience_chosen( $row );
	}

	return communitykit_get_activity_audience( isset( $item['id'] ) ? (int) $item['id'] : 0 );
}

/**
 * Writes the level of an existing post. A new post has it already: it was
 * saved with it, narrowed to what its place offers.
 *
 * @since 1.6.0
 *
 * @param mixed           $value    Level.
 * @param object          $activity Activity.
 * @param string          $field    Field name.
 * @param WP_REST_Request $request  Request.
 * @return true|WP_Error
 */
function communitykit_audience_rest_update( $value, $activity, $field, $request ) {
	unset( $field );
	if ( ! $request->get_param( 'id' ) ) {
		return true;
	}

	return communitykit_change_activity_audience( (int) $activity->id, $value );
}

/**
 * Before BuddyPress handles a request with the field: refuses a change the
 * rules don't allow, so that nothing else of the request is saved either,
 * and keeps the choice for a new post until it is saved (fields are only
 * written after that, when mentions have been told).
 *
 * @since 1.6.0
 *
 * @param mixed           $response Response so far.
 * @param mixed           $handler  Handler.
 * @param WP_REST_Request $request  Request.
 * @return mixed
 */
function communitykit_audience_rest_before( $response, $handler, $request ) {
	unset( $handler );
	communitykit_audience_rest_choice( null );

	$level = $request->get_param( 'communitykit_audience' );
	if ( is_wp_error( $response ) || null === $level || ! in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH' ), true ) ) {
		return $response;
	}
	if ( ! preg_match( '#^/' . preg_quote( bp_rest_namespace() . '/' . bp_rest_version(), '#' ) . '/activity(?:/(\d+))?/?$#', $request->get_route(), $match ) ) {
		return $response;
	}

	if ( empty( $match[1] ) ) {
		if ( ! communitykit_is_module_active( 'audience' ) ) {
			return new WP_Error( 'communitykit_audience_off', __( 'You cannot change who can see a post on this site.', 'communitykit-for-buddypress' ), array( 'status' => 403 ) );
		}
		$type = $request->get_param( 'type' );
		if ( $type && 'activity_update' !== $type ) {
			return new WP_Error( 'communitykit_audience_not_here', __( 'This choice does not exist for this post.', 'communitykit-for-buddypress' ), array( 'status' => 400 ) );
		}
		communitykit_audience_rest_choice( is_string( $level ) ? $level : 'onlyme' );

		return $response;
	}

	// Only for who may update the post at all; the endpoint refuses the others.
	$activity = new BP_Activity_Activity( (int) $match[1] );
	if ( empty( $activity->id ) || ! is_user_logged_in() || ! bp_activity_user_can_delete( $activity ) ) {
		return $response;
	}
	$checked = communitykit_activity_audience_check_change( (int) $activity->id, $level, (int) get_current_user_id() );

	return is_wp_error( $checked ) ? $checked : $response;
}

/**
 * Forgets the choice after the request (others can follow in the same run).
 *
 * @since 1.6.0
 *
 * @param mixed $response Response.
 * @return mixed
 */
function communitykit_audience_rest_after( $response ) {
	communitykit_audience_rest_choice( null );

	return $response;
}

/**
 * A reply to a post the member may not see is refused before it is made,
 * with the answer BuddyPress gives for a post in a group they are not in.
 *
 * @since 1.6.0
 *
 * @param true|WP_Error   $retval  Permission.
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function communitykit_audience_rest_can_create( $retval, $request ) {
	if ( is_wp_error( $retval ) || 'activity_comment' !== $request->get_param( 'type' ) || communitykit_user_can_see_activity( (int) $request->get_param( 'primary_item_id' ) ) ) {
		return $retval;
	}

	return new WP_Error( 'bp_rest_authorization_required', __( 'Sorry, you are not allowed to create activities.', 'communitykit-for-buddypress' ), array( 'status' => rest_authorization_required_code() ) );
}

/**
 * The Activity screen of wp-admin: a column with the audience.
 *
 * @since 1.6.0
 *
 * @param array<string, string> $columns Columns.
 * @return array<string, string>
 */
function communitykit_audience_admin_columns( $columns ) {
	$columns['communitykit_audience'] = __( 'Who can see it', 'communitykit-for-buddypress' );

	return $columns;
}

/**
 * The column's text. Reached through its filter's default column, which
 * prints it as it is.
 *
 * @since 1.6.0
 *
 * @param string               $value  Text so far.
 * @param string               $column Column.
 * @param array<string, mixed> $item   Activity.
 * @return string
 */
function communitykit_audience_admin_column( $value, $column, $item ) {
	if ( 'communitykit_audience' !== $column ) {
		return $value;
	}

	$level = communitykit_get_activity_audience( (int) $item['id'] );
	if ( 'friends' === $level ) {
		// Not "My friends": they are the author's.
		return esc_html__( 'Friends', 'communitykit-for-buddypress' );
	}
	if ( 'onlyme' === $level ) {
		return esc_html__( 'Only the author', 'communitykit-for-buddypress' );
	}
	$words = communitykit_activity_audience_words();

	return esc_html( isset( $words[ $level ] ) ? $words[ $level ]['name'] : $level );
}
