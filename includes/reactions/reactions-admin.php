<?php
/**
 * Reactions: the types form of the module's settings tab (REA-04).
 *
 * The types are an array (order, offered types, labels), which the scalar
 * settings of communitykit_settings cannot hold, so they live in their own
 * option, communitykit_reactions_types, saved by an admin-post handler of
 * their own (adding the option to the settings group would make options.php
 * empty it whenever another tab is saved).
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_communitykit_reactions_save', 'communitykit_reactions_save_types' );

/**
 * Prints the types form.
 *
 * @since 1.5.0
 */
function communitykit_reactions_render_types_form() {
	$types = communitykit_reactions_types();
	$known = communitykit_reactions_known_types();
	$saved = isset( $_GET['communitykit_reactions_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a notice.
	$i     = 0;

	echo '<form class="communitykit-admin-main communitykit-reactions-admin" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
	if ( $saved ) {
		echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Reaction types saved.', 'communitykit-for-buddypress' ) . '</p></div>';
	}
	echo '<input type="hidden" name="action" value="communitykit_reactions_save" />';
	wp_nonce_field( 'communitykit_reactions_save' );

	echo '<section class="communitykit-admin-card" id="communitykit-reactions-settings" aria-labelledby="communitykit-admin-reactions-title">';
	echo '<h2 id="communitykit-admin-reactions-title">' . esc_html__( 'Reaction types', 'communitykit-for-buddypress' ) . '</h2>';
	echo '<p class="communitykit-admin-muted" id="communitykit-reactions-types-help">' . esc_html__( 'Choose which reactions members can pick, in which order they appear, and what each is called. Like is the Like/Favorite button itself and is always offered. A reaction you stop offering still shows on the posts that have it.', 'communitykit-for-buddypress' ) . '</p>';
	echo '<table class="widefat striped communitykit-reactions-types" aria-describedby="communitykit-reactions-types-help"><thead><tr>';
	echo '<th scope="col">' . esc_html__( 'Offered', 'communitykit-for-buddypress' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Emoji', 'communitykit-for-buddypress' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Label', 'communitykit-for-buddypress' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Position', 'communitykit-for-buddypress' ) . '</th>';
	echo '</tr></thead><tbody>';

	foreach ( $types as $key => $type ) {
		++$i;
		$id      = 'communitykit-reaction-' . $key;
		$default = $known[ $key ]['label'];
		echo '<tr>';
		echo '<td>';
		if ( 'like' === $key ) {
			echo '<input type="checkbox" id="' . esc_attr( $id . '-on' ) . '" checked disabled aria-describedby="' . esc_attr( $id . '-like' ) . '" />';
			echo '<input type="hidden" name="communitykit_reactions[enabled][]" value="like" />';
			echo ' <span class="description" id="' . esc_attr( $id . '-like' ) . '">' . esc_html__( 'Always', 'communitykit-for-buddypress' ) . '</span>';
		} else {
			echo '<input type="checkbox" id="' . esc_attr( $id . '-on' ) . '" name="communitykit_reactions[enabled][]" value="' . esc_attr( $key ) . '"' . checked( $type['enabled'], true, false ) . ' />';
		}
		/* translators: %s: reaction label, e.g. "Haha". */
		echo '<label class="screen-reader-text" for="' . esc_attr( $id . '-on' ) . '">' . esc_html( sprintf( __( 'Offer %s', 'communitykit-for-buddypress' ), $type['label'] ) ) . '</label>';
		echo '</td>';
		echo '<td class="communitykit-reactions-types__emoji" aria-hidden="true" style="font-size:1.5em">' . esc_html( $type['emoji'] ) . '</td>';
		/* translators: %s: default reaction label, e.g. "Haha". */
		echo '<td><label class="screen-reader-text" for="' . esc_attr( $id . '-label' ) . '">' . esc_html( sprintf( __( 'Label of %s', 'communitykit-for-buddypress' ), $default ) ) . '</label>';
		echo '<input type="text" class="regular-text" maxlength="40" id="' . esc_attr( $id . '-label' ) . '" name="communitykit_reactions[labels][' . esc_attr( $key ) . ']" value="' . esc_attr( $type['label'] ) . '" placeholder="' . esc_attr( $default ) . '" /></td>';
		/* translators: %s: reaction label, e.g. "Haha". */
		echo '<td><label class="screen-reader-text" for="' . esc_attr( $id . '-position' ) . '">' . esc_html( sprintf( __( 'Position of %s', 'communitykit-for-buddypress' ), $type['label'] ) ) . '</label>';
		echo '<input type="number" class="small-text" min="1" max="' . (int) count( $types ) . '" id="' . esc_attr( $id . '-position' ) . '" name="communitykit_reactions[position][' . esc_attr( $key ) . ']" value="' . (int) $i . '" /></td>';
		echo '</tr>';
	}

	echo '</tbody></table>';
	echo '</section>';
	CommunityKit_Settings::savebar( __( 'Saves the reaction types. The other pages keep their settings.', 'communitykit-for-buddypress' ) );
	echo '</form>';
}

/**
 * Saves the types form (admin-post).
 *
 * @since 1.5.0
 */
function communitykit_reactions_save_types() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to manage these settings.', 'communitykit-for-buddypress' ), 403 );
	}
	check_admin_referer( 'communitykit_reactions_save' );

	$posted    = isset( $_POST['communitykit_reactions'] ) && is_array( $_POST['communitykit_reactions'] ) ? map_deep( wp_unslash( $_POST['communitykit_reactions'] ), 'sanitize_text_field' ) : array();
	$positions = isset( $posted['position'] ) && is_array( $posted['position'] ) ? $posted['position'] : array();
	$order     = array_keys( communitykit_reactions_types() );
	$index     = array_flip( $order );

	// By the position asked for. On a tie the type whose number was changed
	// goes first (giving Sad "1" puts it before the Like that kept its 1),
	// then the current order.
	$key = function ( $type ) use ( $positions, $index ) {
		$current = $index[ $type ] + 1;
		$asked   = isset( $positions[ $type ] ) && is_numeric( $positions[ $type ] ) ? (int) $positions[ $type ] : $current;

		return array( $asked, $asked === $current ? 1 : 0, $index[ $type ] );
	};
	usort(
		$order,
		function ( $a, $b ) use ( $key ) {
			return $key( $a ) <=> $key( $b );
		}
	);

	$value = communitykit_reactions_sanitize_types(
		array(
			'order'   => $order,
			'enabled' => isset( $posted['enabled'] ) ? (array) $posted['enabled'] : array(),
			'labels'  => isset( $posted['labels'] ) ? (array) $posted['labels'] : array(),
		)
	);
	update_option( COMMUNITYKIT_REACTIONS_OPTION, $value, false );

	wp_safe_redirect( add_query_arg( 'communitykit_reactions_saved', '1', CommunityKit_Settings::url( 'reactions' ) ) );
	exit;
}
