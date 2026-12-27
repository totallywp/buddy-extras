<?php
/**
 * Stored data: who has access to a paid group, with Paid Groups, a module of
 * CommunityKit Pro.
 *
 * A member gets the groups they paid for or were given: the group, how they
 * got in, until when, and whether they still have it. Erasing removes those
 * lines; the group membership itself is BuddyPress's. A deleted account and a
 * deleted group take their lines along.
 *
 * The table is Pro's (`{bp prefix}communitykit_paid_members`, schema number in
 * the option `communitykit_paid_groups_schema`); a site that never had the
 * module has none, and then nothing here asks the database.
 *
 * @package CommunityKit
 * @since 3.1.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_privacy_personal_data_exporters', 'communitykit_stored_paid_exporters' );
add_filter( 'wp_privacy_personal_data_erasers', 'communitykit_stored_paid_erasers' );
add_action( 'deleted_user', 'communitykit_stored_paid_user_deleted' );
add_action( 'groups_delete_group', 'communitykit_stored_paid_group_deleted' );

/**
 * The table of paid access, or '' on a site that has none.
 *
 * @since 3.1.0
 * @access private
 *
 * @return string
 */
function communitykit_stored_paid_table() {
	return (int) get_option( 'communitykit_paid_groups_schema', 0 ) >= 1 ? bp_core_get_table_prefix() . 'communitykit_paid_members' : '';
}

/**
 * Adds the exporter.
 *
 * @since 3.1.0
 *
 * @param array $exporters Exporters.
 * @return array
 */
function communitykit_stored_paid_exporters( $exporters ) {
	$exporters['communitykit-paid-groups'] = array(
		'exporter_friendly_name' => __( 'CommunityKit Paid Groups', 'communitykit-for-buddypress' ),
		'callback'               => 'communitykit_stored_paid_export',
	);

	return $exporters;
}

/**
 * Adds the eraser.
 *
 * @since 3.1.0
 *
 * @param array $erasers Erasers.
 * @return array
 */
function communitykit_stored_paid_erasers( $erasers ) {
	$erasers['communitykit-paid-groups'] = array(
		'eraser_friendly_name' => __( 'CommunityKit Paid Groups', 'communitykit-for-buddypress' ),
		'callback'             => 'communitykit_stored_paid_erase',
	);

	return $erasers;
}

/**
 * How a member got into a paid group, in words.
 *
 * @since 3.1.0
 * @access private
 *
 * @param string $source purchase, subscription, trial, import or manual.
 * @return string
 */
function communitykit_stored_paid_source( $source ) {
	$sources = array(
		'purchase'     => __( 'Purchase', 'communitykit-for-buddypress' ),
		'subscription' => __( 'Subscription', 'communitykit-for-buddypress' ),
		'trial'        => __( 'Free period', 'communitykit-for-buddypress' ),
		'import'       => __( 'Given by the site', 'communitykit-for-buddypress' ),
		'manual'       => __( 'Given by the site', 'communitykit-for-buddypress' ),
	);

	return $sources[ $source ] ?? $source;
}

/**
 * Whether the member still has access, in words.
 *
 * @since 3.1.0
 * @access private
 *
 * @param string $state active, reader, ended or left.
 * @return string
 */
function communitykit_stored_paid_state( $state ) {
	$states = array(
		'active' => __( 'Has access', 'communitykit-for-buddypress' ),
		'reader' => __( 'Access ended; can still read', 'communitykit-for-buddypress' ),
		'ended'  => __( 'Access ended', 'communitykit-for-buddypress' ),
		'left'   => __( 'Left the group', 'communitykit-for-buddypress' ),
	);

	return $states[ $state ] ?? $state;
}

/**
 * Exports a member's access to paid groups.
 *
 * @since 3.1.0
 *
 * @param string $email Email address.
 * @param int    $page  Page, from 1; 100 lines each.
 * @return array
 */
function communitykit_stored_paid_export( $email, $page = 1 ) {
	global $wpdb;

	$user  = get_user_by( 'email', $email );
	$table = communitykit_stored_paid_table();
	$rows  = array();
	$data  = array();
	if ( $user && '' !== $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A personal data export, read once.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, group_id, state, source, access_until, date_joined FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d, 100', $table, $user->ID, ( max( 1, (int) $page ) - 1 ) * 100 ) );
	}

	foreach ( $rows as $row ) {
		$group  = bp_is_active( 'groups' ) ? groups_get_group( (int) $row->group_id ) : null;
		$name   = $group && ! empty( $group->id ) ? $group->name . ' (' . bp_get_group_url( $group ) . ')' : __( 'deleted', 'communitykit-for-buddypress' );
		$until  = (int) $row->access_until;
		$data[] = array(
			'group_id'    => 'communitykit-paid-groups',
			'group_label' => __( 'Paid groups', 'communitykit-for-buddypress' ),
			'item_id'     => 'communitykit-paid-member-' . (int) $row->id,
			'data'        => array(
				array(
					'name'  => __( 'Group', 'communitykit-for-buddypress' ),
					'value' => $name,
				),
				array(
					'name'  => __( 'How they joined', 'communitykit-for-buddypress' ),
					'value' => communitykit_stored_paid_source( (string) $row->source ),
				),
				array(
					'name'  => __( 'Access', 'communitykit-for-buddypress' ),
					'value' => communitykit_stored_paid_state( (string) $row->state ),
				),
				array(
					'name'  => __( 'Access until', 'communitykit-for-buddypress' ),
					'value' => $until > 0 ? wp_date( get_option( 'date_format' ), $until ) : __( 'No end date', 'communitykit-for-buddypress' ),
				),
				array(
					'name'  => __( 'Joined', 'communitykit-for-buddypress' ),
					'value' => mysql2date( get_option( 'date_format' ), (string) $row->date_joined ),
				),
			),
		);
	}

	return array(
		'data' => $data,
		'done' => count( $rows ) < 100,
	);
}

/**
 * Removes a member's lines of paid access. Their group membership stays:
 * that is BuddyPress's, and leaving a group is the member's own step.
 *
 * @since 3.1.0
 *
 * @param string $email Email address.
 * @param int    $page  Page (all at once).
 * @return array
 */
function communitykit_stored_paid_erase( $email, $page = 1 ) {
	unset( $page );
	$user    = get_user_by( 'email', $email );
	$removed = $user ? communitykit_stored_paid_delete( array( 'user_id' => (int) $user->ID ) ) : 0;

	return array(
		'items_removed'  => $removed > 0,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}

/**
 * A deleted account: its lines go.
 *
 * @since 3.1.0
 *
 * @param int $user_id User id.
 */
function communitykit_stored_paid_user_deleted( $user_id ) {
	if ( (int) $user_id > 0 ) {
		communitykit_stored_paid_delete( array( 'user_id' => (int) $user_id ) );
	}
}

/**
 * A deleted group: its lines go. Its products and settings are group meta,
 * which BuddyPress deletes with it.
 *
 * @since 3.1.0
 *
 * @param int $group_id Group id.
 */
function communitykit_stored_paid_group_deleted( $group_id ) {
	if ( (int) $group_id > 0 ) {
		communitykit_stored_paid_delete( array( 'group_id' => (int) $group_id ) );
	}
}

/**
 * Deletes lines of the table.
 *
 * @since 3.1.0
 * @access private
 *
 * @param array<string, int> $where user_id or group_id.
 * @return int How many.
 */
function communitykit_stored_paid_delete( array $where ) {
	global $wpdb;

	$table = communitykit_stored_paid_table();
	if ( '' === $table ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Pro's table; Pro caches no row.
	return (int) $wpdb->delete( $table, $where, array_fill( 0, count( $where ), '%d' ) );
}
