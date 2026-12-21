<?php
/**
 * Reactions: the types form of the module's settings tab (REA-04).
 *
 * The types are an array (order, offered types, labels), which the scalar
 * settings of bc_extras_settings cannot hold, so they live in their own
 * option, buddy_extras_reactions_types, saved by an admin-post handler of
 * their own (adding the option to the settings group would make options.php
 * empty it whenever another tab is saved).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_buddy_extras_reactions_save', 'buddy_extras_reactions_save_types' );

/**
 * Prints the types form.
 *
 * @since 1.5.0
 */
function buddy_extras_reactions_render_types_form() {
	$types = buddy_extras_reactions_types();
	$known = buddy_extras_reactions_known_types();
	$saved = isset( $_GET['buddy_extras_reactions_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a notice.
	$i     = 0;

	echo '<form class="buddy-extras-admin-main buddy-extras-reactions-admin" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
	if ( $saved ) {
		echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Reaction types saved.', 'buddy-extras' ) . '</p></div>';
	}
	echo '<input type="hidden" name="action" value="buddy_extras_reactions_save" />';
	wp_nonce_field( 'buddy_extras_reactions_save' );

	echo '<section class="buddy-extras-admin-card" id="buddy-extras-reactions-settings" aria-labelledby="buddy-extras-admin-reactions-title">';
	echo '<h2 id="buddy-extras-admin-reactions-title">' . esc_html__( 'Reaction types', 'buddy-extras' ) . '</h2>';
	echo '<p class="buddy-extras-admin-muted" id="buddy-extras-reactions-types-help">' . esc_html__( 'Choose which reactions members can pick, in which order they appear, and what each is called. Like is the Like/Favorite button itself and is always offered. A reaction you stop offering still shows on the posts that have it.', 'buddy-extras' ) . '</p>';
	echo '<table class="widefat striped buddy-extras-reactions-types" aria-describedby="buddy-extras-reactions-types-help"><thead><tr>';
	echo '<th scope="col">' . esc_html__( 'Offered', 'buddy-extras' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Emoji', 'buddy-extras' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Label', 'buddy-extras' ) . '</th>';
	echo '<th scope="col">' . esc_html__( 'Position', 'buddy-extras' ) . '</th>';
	echo '</tr></thead><tbody>';

	foreach ( $types as $key => $type ) {
		++$i;
		$id      = 'buddy-extras-reaction-' . $key;
		$default = $known[ $key ]['label'];
		echo '<tr>';
		echo '<td>';
		if ( 'like' === $key ) {
			echo '<input type="checkbox" id="' . esc_attr( $id . '-on' ) . '" checked disabled aria-describedby="' . esc_attr( $id . '-like' ) . '" />';
			echo '<input type="hidden" name="buddy_extras_reactions[enabled][]" value="like" />';
			echo ' <span class="description" id="' . esc_attr( $id . '-like' ) . '">' . esc_html__( 'Always', 'buddy-extras' ) . '</span>';
		} else {
			echo '<input type="checkbox" id="' . esc_attr( $id . '-on' ) . '" name="buddy_extras_reactions[enabled][]" value="' . esc_attr( $key ) . '"' . checked( $type['enabled'], true, false ) . ' />';
		}
		/* translators: %s: reaction label, e.g. "Haha". */
		echo '<label class="screen-reader-text" for="' . esc_attr( $id . '-on' ) . '">' . esc_html( sprintf( __( 'Offer %s', 'buddy-extras' ), $type['label'] ) ) . '</label>';
		echo '</td>';
		echo '<td class="buddy-extras-reactions-types__emoji" aria-hidden="true" style="font-size:1.5em">' . esc_html( $type['emoji'] ) . '</td>';
		/* translators: %s: default reaction label, e.g. "Haha". */
		echo '<td><label class="screen-reader-text" for="' . esc_attr( $id . '-label' ) . '">' . esc_html( sprintf( __( 'Label of %s', 'buddy-extras' ), $default ) ) . '</label>';
		echo '<input type="text" class="regular-text" maxlength="40" id="' . esc_attr( $id . '-label' ) . '" name="buddy_extras_reactions[labels][' . esc_attr( $key ) . ']" value="' . esc_attr( $type['label'] ) . '" placeholder="' . esc_attr( $default ) . '" /></td>';
		/* translators: %s: reaction label, e.g. "Haha". */
		echo '<td><label class="screen-reader-text" for="' . esc_attr( $id . '-position' ) . '">' . esc_html( sprintf( __( 'Position of %s', 'buddy-extras' ), $type['label'] ) ) . '</label>';
		echo '<input type="number" class="small-text" min="1" max="' . (int) count( $types ) . '" id="' . esc_attr( $id . '-position' ) . '" name="buddy_extras_reactions[position][' . esc_attr( $key ) . ']" value="' . (int) $i . '" /></td>';
		echo '</tr>';
	}

	echo '</tbody></table>';
	echo '</section>';
	Buddy_Extras_Settings::savebar( __( 'Saves the reaction types. The other pages keep their settings.', 'buddy-extras' ) );
	echo '</form>';
}

/**
 * Saves the types form (admin-post).
 *
 * @since 1.5.0
 */
function buddy_extras_reactions_save_types() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to manage these settings.', 'buddy-extras' ), 403 );
	}
	check_admin_referer( 'buddy_extras_reactions_save' );

	$posted    = isset( $_POST['buddy_extras_reactions'] ) && is_array( $_POST['buddy_extras_reactions'] ) ? map_deep( wp_unslash( $_POST['buddy_extras_reactions'] ), 'sanitize_text_field' ) : array();
	$positions = isset( $posted['position'] ) && is_array( $posted['position'] ) ? $posted['position'] : array();
	$order     = array_keys( buddy_extras_reactions_types() );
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

	$value = buddy_extras_reactions_sanitize_types(
		array(
			'order'   => $order,
			'enabled' => isset( $posted['enabled'] ) ? (array) $posted['enabled'] : array(),
			'labels'  => isset( $posted['labels'] ) ? (array) $posted['labels'] : array(),
		)
	);
	update_option( BUDDY_EXTRAS_REACTIONS_OPTION, $value, false );

	wp_safe_redirect( add_query_arg( 'buddy_extras_reactions_saved', '1', Buddy_Extras_Settings::url( 'reactions' ) ) );
	exit;
}
