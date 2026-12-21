<?php
/**
 * Notifications: the email channel. An event names a BuddyPress email type
 * (`email`) and supplies its subject, body and tokens (`email_schema`,
 * `email_tokens`); the service installs the email's post and situation the
 * way BuddyPress installs its own (bp_core_install_emails()), and sends it
 * with bp_send_email() when the member's preference allows.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// BuddyPress's Tools > "Reinstall emails" deletes every email and installs
// its own again: install ours after it.
add_action( 'bp_core_install_emails', 'buddy_extras_notification_install_emails' );

/**
 * Installs the email (a post of BuddyPress's email post type with its
 * situation term) of an event, unless one exists for its type.
 *
 * @since 1.5.0
 *
 * @param string $event Event id.
 * @return int The email's post id, 0 when the event has no email or schema
 *             or BuddyPress's emails are not there.
 */
function buddy_extras_notification_install_email( $event ) {
	$args = buddy_extras_get_notification_event( $event );
	if ( null === $args || null === $args['email'] || ! is_callable( $args['email_schema'] ) || ! function_exists( 'bp_get_email_post_type' ) ) {
		return 0;
	}

	$switched = ! bp_is_root_blog();
	if ( $switched ) {
		switch_to_blog( bp_get_root_blog_id() );
	}

	$post_id = buddy_extras_notification_email_post_id( $args['email'] );

	if ( ! $post_id ) {
		$schema = wp_parse_args(
			(array) call_user_func( $args['email_schema'] ),
			array(
				'post_title'   => '',
				'post_content' => '',
				'post_excerpt' => '',
				'description'  => '',
			)
		);

		$post_id = (int) wp_insert_post(
			array(
				'post_status'  => 'publish',
				'post_type'    => bp_get_email_post_type(),
				'post_title'   => (string) $schema['post_title'],
				'post_content' => (string) $schema['post_content'],
				'post_excerpt' => (string) $schema['post_excerpt'],
			)
		);

		if ( $post_id ) {
			$tt_ids = wp_set_object_terms( $post_id, $args['email'], bp_get_email_tax_type() );
			foreach ( is_array( $tt_ids ) ? $tt_ids : array() as $tt_id ) {
				$term = get_term_by( 'term_taxonomy_id', (int) $tt_id, bp_get_email_tax_type() );
				if ( $term instanceof WP_Term ) {
					wp_update_term( (int) $term->term_id, bp_get_email_tax_type(), array( 'description' => (string) $schema['description'] ) );
				}
			}
		}
	}

	if ( $switched ) {
		restore_current_blog();
	}

	return $post_id;
}

/**
 * Installs the missing emails of every registered event.
 *
 * @since 1.5.0
 */
function buddy_extras_notification_install_emails() {
	foreach ( array_keys( buddy_extras_notification_events() ) as $event ) {
		buddy_extras_notification_install_email( $event );
	}
}

/**
 * The published email post of a BuddyPress email type (on the current blog).
 *
 * @since 1.5.0
 * @access private
 *
 * @param string $type Email type.
 * @return int Post id, or 0.
 */
function buddy_extras_notification_email_post_id( $type ) {
	$posts = get_posts(
		array(
			'post_type'        => bp_get_email_post_type(),
			'post_status'      => 'publish',
			'numberposts'      => 1,
			'fields'           => 'ids',
			'suppress_filters' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One email type, as bp_get_email() looks it up.
			'tax_query'        => array(
				array(
					'taxonomy' => bp_get_email_tax_type(),
					'field'    => 'slug',
					'terms'    => $type,
				),
			),
		)
	);

	return $posts ? (int) $posts[0] : 0;
}

/**
 * Sends an event's email for a delivery (the deliverer calls it; the
 * preference was checked before). Installs the email first when it is
 * missing.
 *
 * Tokens: the event's `email_tokens` callback's, over the defaults
 * `actor.name`, `actor.url` and `notifications.url`.
 *
 * @since 1.5.0
 *
 * @param array $delivery See buddy_extras_notification_deliver().
 * @return bool Whether BuddyPress accepted the email.
 */
function buddy_extras_notification_send_email( array $delivery ) {
	$args = buddy_extras_get_notification_event( isset( $delivery['event'] ) ? $delivery['event'] : '' );
	if ( null === $args || null === $args['email'] || ! function_exists( 'bp_send_email' ) || empty( $delivery['recipient_id'] ) ) {
		return false;
	}

	if ( is_wp_error( bp_get_email( $args['email'] ) ) && ! buddy_extras_notification_install_email( $args['id'] ) ) {
		return false;
	}

	$recipient = (int) $delivery['recipient_id'];
	$actor     = isset( $delivery['actor_id'] ) ? (int) $delivery['actor_id'] : 0;

	$tokens = array(
		'actor.name'        => $actor ? html_entity_decode( (string) bp_core_get_user_displayname( $actor ), ENT_QUOTES, 'UTF-8' ) : '',
		'actor.url'         => $actor ? bp_members_get_user_url( $actor ) : '',
		'notifications.url' => bp_get_notifications_permalink( $recipient ),
	);

	if ( is_callable( $args['email_tokens'] ) ) {
		$tokens = array_merge( $tokens, (array) call_user_func( $args['email_tokens'], $delivery ) );
	}

	$sent = bp_send_email( $args['email'], $recipient, array( 'tokens' => $tokens ) );

	return true === $sent;
}
