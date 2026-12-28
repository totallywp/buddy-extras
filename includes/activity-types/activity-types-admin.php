<?php
/**
 * Activity Announcements: the types form of the module's settings tab.
 *
 * The switched-off types are a list, which the scalar settings of
 * communitykit_settings cannot hold, so they live in their own option, saved by
 * an admin-post handler of their own (as Reactions' types).
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_communitykit_activity_types_save', 'communitykit_activity_types_handle_save' );

/**
 * A component's name for the table's headings.
 *
 * @since 1.5.0
 *
 * @param string $component Component id.
 * @return string
 */
function communitykit_activity_types_component_name( $component ) {
	$bp = buddypress();
	if ( isset( $bp->{$component} ) && is_object( $bp->{$component} ) && ! empty( $bp->{$component}->name ) ) {
		return (string) $bp->{$component}->name;
	}
	if ( 'bbpress' === $component ) {
		return __( 'Forums', 'communitykit-for-buddypress' );
	}

	return ucwords( str_replace( array( '_', '-' ), ' ', (string) $component ) );
}

/**
 * Prints the types form.
 *
 * @since 1.5.0
 */
function communitykit_activity_types_render_form() {
	$types = communitykit_activity_types_registered();
	$off   = communitykit_activity_types_off();
	$saved = isset( $_GET['communitykit_activity_types_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a notice.

	echo '<form class="communitykit-admin-main communitykit-activity-types-admin" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
	if ( $saved ) {
		echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Activity announcements saved.', 'communitykit-for-buddypress' ) . '</p></div>';
	}
	echo '<input type="hidden" name="action" value="communitykit_activity_types_save" />';
	wp_nonce_field( 'communitykit_activity_types_save' );

	echo '<section class="communitykit-admin-card" id="communitykit-activity-types-settings" aria-labelledby="communitykit-admin-activity-types-title">';
	echo '<h2 id="communitykit-admin-activity-types-title">' . esc_html__( 'Announcements in the activity stream', 'communitykit-for-buddypress' ) . '</h2>';
	echo '<p class="communitykit-admin-muted" id="communitykit-activity-types-help">' . esc_html__( 'Untick an announcement to stop recording it. Entries recorded before are hidden from the streams and the "Show" filter, not deleted: tick it again and they are back. Posts and replies members write are always published.', 'communitykit-for-buddypress' ) . '</p>';

	if ( ! $types ) {
		echo '<p>' . esc_html__( 'No activity types are registered: is the activity component on?', 'communitykit-for-buddypress' ) . '</p></section></form>';
		return;
	}

	echo '<table class="widefat striped communitykit-activity-types" aria-describedby="communitykit-activity-types-help"><thead><tr>';
	echo '<th scope="col">' . esc_html__( 'Published', 'communitykit-for-buddypress' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Announcement', 'communitykit-for-buddypress' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'From', 'communitykit-for-buddypress' ) . '</th>';
	echo '</tr></thead><tbody>';

	// A type can be registered by several components (groups also register
	// activity_update): one row per type, naming each component.
	$rows = array();
	foreach ( $types as $component => $component_types ) {
		foreach ( $component_types as $type => $data ) {
			if ( ! isset( $rows[ $type ] ) ) {
				$rows[ $type ] = $data + array( 'from' => array() );
			}
			$rows[ $type ]['from'][] = communitykit_activity_types_component_name( $component );
		}
	}

	foreach ( $rows as $type => $data ) {
		$type = (string) $type;
		$id   = 'communitykit-activity-type-' . sanitize_html_class( $type );
		echo '<tr data-type="' . esc_attr( $type ) . '"><td>';
		if ( $data['protected'] ) {
			echo '<input type="checkbox" id="' . esc_attr( $id ) . '" checked disabled aria-describedby="' . esc_attr( $id . '-always' ) . '" />';
			echo ' <span class="description" id="' . esc_attr( $id . '-always' ) . '">' . esc_html__( 'Always published', 'communitykit-for-buddypress' ) . '</span>';
		} else {
			echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="communitykit_activity_types[]" value="' . esc_attr( $type ) . '"' . checked( ! in_array( $type, $off, true ), true, false ) . ' />';
		}
		echo '</td><td><label for="' . esc_attr( $id ) . '">' . esc_html( $data['label'] ) . '</label> <code>' . esc_html( $type ) . '</code></td>';
		echo '<td>' . esc_html( implode( ', ', array_unique( $data['from'] ) ) ) . '</td></tr>';
	}

	echo '</tbody></table>';
	echo '</section>';
	CommunityKit_Settings::savebar( __( 'Saves the announcements. The other pages keep their settings.', 'communitykit-for-buddypress' ) );
	echo '</form>';
}

/**
 * Saves the types form (admin-post). Protected types cannot be switched off
 * whatever the request holds (communitykit_activity_types_save() drops them).
 *
 * @since 1.5.0
 */
function communitykit_activity_types_handle_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to manage these settings.', 'communitykit-for-buddypress' ), 403 );
	}
	check_admin_referer( 'communitykit_activity_types_save' );

	$published = array();
	if ( isset( $_POST['communitykit_activity_types'] ) && is_array( $_POST['communitykit_activity_types'] ) ) {
		$published = array_map( 'sanitize_text_field', wp_unslash( $_POST['communitykit_activity_types'] ) );
	}
	communitykit_activity_types_save( $published );

	wp_safe_redirect( add_query_arg( 'communitykit_activity_types_saved', '1', CommunityKit_Settings::url( 'activity-types' ) ) );
	exit;
}
