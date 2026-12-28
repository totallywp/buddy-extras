<?php
/**
 * Safety: "Lift the suspension" on a member's edit screen in wp-admin >
 * Users, for administrators. It works with every module off, when nobody
 * could lift a suspension otherwise.
 *
 * @package CommunityKit
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Action of the form, and the start of its nonce.
 */
const COMMUNITYKIT_LIFT_ACTION = 'communitykit_lift_suspension';

add_action( 'edit_user_profile', 'communitykit_safety_user_section', 5 );
add_action( 'admin_footer-user-edit.php', 'communitykit_safety_user_form' );
add_action( 'admin_post_' . COMMUNITYKIT_LIFT_ACTION, 'communitykit_safety_user_lift' );
add_action( 'admin_notices', 'communitykit_safety_user_notice' );

/**
 * The suspension of the member whose screen this is, for an administrator.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int $user_id Member.
 * @return array|null
 */
function communitykit_safety_user_suspension( $user_id ) {
	return communitykit_member_is_administrator( get_current_user_id() ) ? communitykit_suspension_row( (int) $user_id ) : null;
}

/**
 * Prints the section: until when, why, by whom, and the button. The button
 * belongs to a form in the footer, because this screen is one form already.
 *
 * @since 1.7.0
 *
 * @param WP_User $user Member.
 */
function communitykit_safety_user_section( $user ) {
	$row = communitykit_safety_user_suspension( $user->ID );
	if ( null === $row ) {
		return;
	}

	$until = $row['until'] > 0
		/* translators: %s: date and time. */
		? sprintf( __( 'Suspended until %s.', 'communitykit-for-buddypress' ), communitykit_safety_date( $row['until'], true ) )
		: __( 'Suspended until a moderator lifts it.', 'communitykit-for-buddypress' );
	?>
	<h2><?php esc_html_e( 'Suspension', 'communitykit-for-buddypress' ); ?></h2>
	<p id="communitykit-user-suspension">
		<strong><?php echo esc_html( $until ); ?></strong>
		<?php
		if ( '' !== $row['reason'] ) {
			/* translators: %s: the reason of a suspension, e.g. "Spam". */
			echo esc_html( sprintf( __( 'Reason: %s.', 'communitykit-for-buddypress' ), communitykit_safety_reason_label( $row['reason'] ) ) ) . ' ';
			/* translators: %s: name of the moderator. */
			echo esc_html( sprintf( __( 'By %s.', 'communitykit-for-buddypress' ), communitykit_safety_actor_name( $row['created_by'] ) ) );
		}
		?>
	</p>
	<p><button type="submit" class="button" form="communitykit-lift-suspension" aria-describedby="communitykit-user-suspension"><?php esc_html_e( 'Lift the suspension', 'communitykit-for-buddypress' ); ?></button></p>
	<?php
}

/**
 * Prints the button's form.
 *
 * @since 1.7.0
 */
function communitykit_safety_user_form() {
	$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says whose screen this is.
	if ( null === communitykit_safety_user_suspension( $user_id ) ) {
		return;
	}
	?>
	<form id="communitykit-lift-suspension" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
		<input type="hidden" name="action" value="<?php echo esc_attr( COMMUNITYKIT_LIFT_ACTION ); ?>" />
		<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>" />
		<?php wp_nonce_field( COMMUNITYKIT_LIFT_ACTION . '_' . $user_id, '_wpnonce', false ); ?>
	</form>
	<?php
}

/**
 * Lifts the suspension and goes back to the member's screen.
 *
 * @since 1.7.0
 */
function communitykit_safety_user_lift() {
	$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
	check_admin_referer( COMMUNITYKIT_LIFT_ACTION . '_' . $user_id );
	if ( ! communitykit_member_is_administrator( get_current_user_id() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to moderate.', 'communitykit-for-buddypress' ), 403 );
	}

	$lifted = communitykit_lift_suspension( $user_id );
	if ( is_wp_error( $lifted ) ) {
		wp_die(
			esc_html( $lifted->get_error_message() ),
			'',
			array(
				'response'  => 400,
				'back_link' => true,
			)
		);
	}

	wp_safe_redirect( add_query_arg( 'communitykit_lifted', 1, admin_url( 'user-edit.php?user_id=' . $user_id ) ) );
	exit;
}

/**
 * Says on the member's screen that it was lifted.
 *
 * @since 1.7.0
 */
function communitykit_safety_user_notice() {
	global $pagenow;

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only shows a message.
	if ( 'user-edit.php' !== $pagenow || empty( $_GET['communitykit_lifted'] ) || empty( $_GET['user_id'] ) || ! communitykit_member_is_administrator( get_current_user_id() ) ) {
		return;
	}
	$user_id = absint( $_GET['user_id'] );
	// phpcs:enable

	$name = communitykit_safety_member_name( $user_id );
	$text = communitykit_notifications_available()
		/* translators: %s: name of a member. */
		? sprintf( __( 'The suspension is lifted. %s can take part again, and was told.', 'communitykit-for-buddypress' ), $name )
		/* translators: %s: name of a member. */
		: sprintf( __( 'The suspension is lifted. %s can take part again.', 'communitykit-for-buddypress' ), $name );
	echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
}
