<?php
/**
 * Stored data: who has access to a paid group, with Paid Groups, a module of
 * Buddy Extras Pro.
 *
 * A member gets the groups they paid for or were given: the group, how they
 * got in, until when, and whether they still have it. Erasing removes those
 * lines; the group membership itself is BuddyPress's. A deleted account and a
 * deleted group take their lines along.
 *
 * The table is Pro's (`{bp prefix}buddy_extras_paid_members`, schema number in
 * the option `buddy_extras_paid_groups_schema`); a site that never had the
 * module has none, and then nothing here asks the database.
 *
 * @package Buddy_Extras
 * @since 3.1.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_privacy_personal_data_exporters', 'buddy_extras_stored_paid_exporters' );
add_filter( 'wp_privacy_personal_data_erasers', 'buddy_extras_stored_paid_erasers' );
add_action( 'deleted_user', 'buddy_extras_stored_paid_user_deleted' );
add_action( 'groups_delete_group', 'buddy_extras_stored_paid_group_deleted' );

/**
 * The table of paid access, or '' on a site that has none.
 *
 * @since 3.1.0
 * @access private
 *
 * @return string
 */
function buddy_extras_stored_paid_table() {
	return (int) get_option( 'buddy_extras_paid_groups_schema', 0 ) >= 1 ? bp_core_get_table_prefix() . 'buddy_extras_paid_members' : '';
}

/**
 * Adds the exporter.
 *
 * @since 3.1.0
 *
 * @param array $exporters Exporters.
 * @return array
 */
function buddy_extras_stored_paid_exporters( $exporters ) {
	$exporters['buddy-extras-paid-groups'] = array(
		'exporter_friendly_name' => __( 'Buddy Extras Paid Groups', 'buddy-extras' ),
		'callback'               => 'buddy_extras_stored_paid_export',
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
function buddy_extras_stored_paid_erasers( $erasers ) {
	$erasers['buddy-extras-paid-groups'] = array(
		'eraser_friendly_name' => __( 'Buddy Extras Paid Groups', 'buddy-extras' ),
		'callback'             => 'buddy_extras_stored_paid_erase',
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
function buddy_extras_stored_paid_source( $source ) {
	$sources = array(
		'purchase'     => __( 'Purchase', 'buddy-extras' ),
		'subscription' => __( 'Subscription', 'buddy-extras' ),
		'trial'        => __( 'Free period', 'buddy-extras' ),
		'import'       => __( 'Given by the site', 'buddy-extras' ),
		'manual'       => __( 'Given by the site', 'buddy-extras' ),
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
function buddy_extras_stored_paid_state( $state ) {
	$states = array(
		'active' => __( 'Has access', 'buddy-extras' ),
		'reader' => __( 'Access ended; can still read', 'buddy-extras' ),
		'ended'  => __( 'Access ended', 'buddy-extras' ),
		'left'   => __( 'Left the group', 'buddy-extras' ),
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
function buddy_extras_stored_paid_export( $email, $page = 1 ) {
	global $wpdb;

	$user  = get_user_by( 'email', $email );
	$table = buddy_extras_stored_paid_table();
	$rows  = array();
	$data  = array();
	if ( $user && '' !== $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A personal data export, read once.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, group_id, state, source, access_until, date_joined FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d, 100', $table, $user->ID, ( max( 1, (int) $page ) - 1 ) * 100 ) );
	}

	foreach ( $rows as $row ) {
		$group  = bp_is_active( 'groups' ) ? groups_get_group( (int) $row->group_id ) : null;
		$name   = $group && ! empty( $group->id ) ? $group->name . ' (' . bp_get_group_url( $group ) . ')' : __( 'deleted', 'buddy-extras' );
		$until  = (int) $row->access_until;
		$data[] = array(
			'group_id'    => 'buddy-extras-paid-groups',
			'group_label' => __( 'Paid groups', 'buddy-extras' ),
			'item_id'     => 'buddy-extras-paid-member-' . (int) $row->id,
			'data'        => array(
				array(
					'name'  => __( 'Group', 'buddy-extras' ),
					'value' => $name,
				),
				array(
					'name'  => __( 'How they joined', 'buddy-extras' ),
					'value' => buddy_extras_stored_paid_source( (string) $row->source ),
				),
				array(
					'name'  => __( 'Access', 'buddy-extras' ),
					'value' => buddy_extras_stored_paid_state( (string) $row->state ),
				),
				array(
					'name'  => __( 'Access until', 'buddy-extras' ),
					'value' => $until > 0 ? wp_date( get_option( 'date_format' ), $until ) : __( 'No end date', 'buddy-extras' ),
				),
				array(
					'name'  => __( 'Joined', 'buddy-extras' ),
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
function buddy_extras_stored_paid_erase( $email, $page = 1 ) {
	unset( $page );
	$user    = get_user_by( 'email', $email );
	$removed = $user ? buddy_extras_stored_paid_delete( array( 'user_id' => (int) $user->ID ) ) : 0;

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
function buddy_extras_stored_paid_user_deleted( $user_id ) {
	if ( (int) $user_id > 0 ) {
		buddy_extras_stored_paid_delete( array( 'user_id' => (int) $user_id ) );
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
function buddy_extras_stored_paid_group_deleted( $group_id ) {
	if ( (int) $group_id > 0 ) {
		buddy_extras_stored_paid_delete( array( 'group_id' => (int) $group_id ) );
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
function buddy_extras_stored_paid_delete( array $where ) {
	global $wpdb;

	$table = buddy_extras_stored_paid_table();
	if ( '' === $table ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Pro's table; Pro caches no row.
	return (int) $wpdb->delete( $table, $where, array_fill( 0, count( $where ), '%d' ) );
}
