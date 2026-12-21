<?php
/**
 * Activity Announcements: the types form of the module's settings tab.
 *
 * The switched-off types are a list, which the scalar settings of
 * bc_extras_settings cannot hold, so they live in their own option, saved by
 * an admin-post handler of their own (as Reactions' types).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_buddy_extras_activity_types_save', 'buddy_extras_activity_types_handle_save' );

/**
 * A component's name for the table's headings.
 *
 * @since 1.5.0
 *
 * @param string $component Component id.
 * @return string
 */
function buddy_extras_activity_types_component_name( $component ) {
	$bp = buddypress();
	if ( isset( $bp->{$component} ) && is_object( $bp->{$component} ) && ! empty( $bp->{$component}->name ) ) {
		return (string) $bp->{$component}->name;
	}
	if ( 'bbpress' === $component ) {
		return __( 'Forums', 'buddy-extras' );
	}

	return ucwords( str_replace( array( '_', '-' ), ' ', (string) $component ) );
}

/**
 * Prints the types form.
 *
 * @since 1.5.0
 */
function buddy_extras_activity_types_render_form() {
	$types = buddy_extras_activity_types_registered();
	$off   = buddy_extras_activity_types_off();
	$saved = isset( $_GET['buddy_extras_activity_types_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a notice.

	echo '<form class="buddy-extras-admin-main buddy-extras-activity-types-admin" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
	if ( $saved ) {
		echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Activity announcements saved.', 'buddy-extras' ) . '</p></div>';
	}
	echo '<input type="hidden" name="action" value="buddy_extras_activity_types_save" />';
	wp_nonce_field( 'buddy_extras_activity_types_save' );

	echo '<section class="buddy-extras-admin-card" id="buddy-extras-activity-types-settings" aria-labelledby="buddy-extras-admin-activity-types-title">';
	echo '<h2 id="buddy-extras-admin-activity-types-title">' . esc_html__( 'Announcements in the activity stream', 'buddy-extras' ) . '</h2>';
	echo '<p class="buddy-extras-admin-muted" id="buddy-extras-activity-types-help">' . esc_html__( 'Untick an announcement to stop recording it. Entries recorded before are hidden from the streams and the "Show" filter, not deleted: tick it again and they are back. Posts and replies members write are always published.', 'buddy-extras' ) . '</p>';

	if ( ! $types ) {
		echo '<p>' . esc_html__( 'No activity types are registered: is the activity component on?', 'buddy-extras' ) . '</p></section></form>';
		return;
	}

	echo '<table class="widefat striped buddy-extras-activity-types" aria-describedby="buddy-extras-activity-types-help"><thead><tr>';
	echo '<th scope="col">' . esc_html__( 'Published', 'buddy-extras' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Announcement', 'buddy-extras' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'From', 'buddy-extras' ) . '</th>';
	echo '</tr></thead><tbody>';

	// A type can be registered by several components (groups also register
	// activity_update): one row per type, naming each component.
	$rows = array();
	foreach ( $types as $component => $component_types ) {
		foreach ( $component_types as $type => $data ) {
			if ( ! isset( $rows[ $type ] ) ) {
				$rows[ $type ] = $data + array( 'from' => array() );
			}
			$rows[ $type ]['from'][] = buddy_extras_activity_types_component_name( $component );
		}
	}

	foreach ( $rows as $type => $data ) {
		$type = (string) $type;
		$id   = 'buddy-extras-activity-type-' . sanitize_html_class( $type );
		echo '<tr data-type="' . esc_attr( $type ) . '"><td>';
		if ( $data['protected'] ) {
			echo '<input type="checkbox" id="' . esc_attr( $id ) . '" checked disabled aria-describedby="' . esc_attr( $id . '-always' ) . '" />';
			echo ' <span class="description" id="' . esc_attr( $id . '-always' ) . '">' . esc_html__( 'Always published', 'buddy-extras' ) . '</span>';
		} else {
			echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="buddy_extras_activity_types[]" value="' . esc_attr( $type ) . '"' . checked( ! in_array( $type, $off, true ), true, false ) . ' />';
		}
		echo '</td><td><label for="' . esc_attr( $id ) . '">' . esc_html( $data['label'] ) . '</label> <code>' . esc_html( $type ) . '</code></td>';
		echo '<td>' . esc_html( implode( ', ', array_unique( $data['from'] ) ) ) . '</td></tr>';
	}

	echo '</tbody></table>';
	echo '</section>';
	Buddy_Extras_Settings::savebar( __( 'Saves the announcements. The other pages keep their settings.', 'buddy-extras' ) );
	echo '</form>';
}

/**
 * Saves the types form (admin-post). Protected types cannot be switched off
 * whatever the request holds (buddy_extras_activity_types_save() drops them).
 *
 * @since 1.5.0
 */
function buddy_extras_activity_types_handle_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to manage these settings.', 'buddy-extras' ), 403 );
	}
	check_admin_referer( 'buddy_extras_activity_types_save' );

	$published = array();
	if ( isset( $_POST['buddy_extras_activity_types'] ) && is_array( $_POST['buddy_extras_activity_types'] ) ) {
		$published = array_map( 'sanitize_text_field', wp_unslash( $_POST['buddy_extras_activity_types'] ) );
	}
	buddy_extras_activity_types_save( $published );

	wp_safe_redirect( add_query_arg( 'buddy_extras_activity_types_saved', '1', Buddy_Extras_Settings::url( 'activity-types' ) ) );
	exit;
}
