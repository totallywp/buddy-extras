<?php
/**
 * Activity Announcements (roadmap ACT-06): which automatic activity types are
 * published. Loaded whenever BuddyPress is; hooks only through
 * buddy_extras_activity_types_setup(), while the module is active.
 *
 * A switched-off type is not recorded from then on (its new entries are
 * refused on `bp_activity_before_save`, the one place every component, bbPress
 * and other plugins pass through), and the entries recorded before are left
 * out of every stream and of the "Show:" filter, not deleted: switching the
 * type on again shows them. Single-entry pages (asked for by id) still show
 * an entry a link points to.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The option holding the switched-off types (a list of type names; also in
 * the registration's `options`).
 */
const BUDDY_EXTRAS_ACTIVITY_TYPES_OPTION = 'buddy_extras_activity_types_off';

/**
 * Hooks the filters (module active).
 *
 * @since 1.5.0
 */
function buddy_extras_activity_types_setup() {
	add_action( 'bp_activity_before_save', 'buddy_extras_activity_types_before_save', 1 );
	add_filter( 'bp_activity_get_where_conditions', 'buddy_extras_activity_types_where', 10, 2 );
	add_filter( 'bp_get_activity_show_filters_options', 'buddy_extras_activity_types_show_filters' );
	add_filter( 'buddy_extras_wall_ids_where', 'buddy_extras_activity_types_wall_where' );
}

/**
 * The types that are never switched off: what members write. Modules whose
 * posts carry member content (shares, polls) add their types here.
 *
 * @since 1.5.0
 *
 * @return string[]
 */
function buddy_extras_activity_types_protected() {
	/**
	 * Filters the activity types that are always published. Photo posts are
	 * `activity_update` entries, so they are covered.
	 *
	 * @since 1.5.0
	 *
	 * @param string[] $types Type names.
	 */
	$types = (array) apply_filters( 'buddy_extras_activity_types_protected', array( 'activity_update', 'activity_comment' ) );

	return array_values( array_unique( array_merge( array( 'activity_update', 'activity_comment' ), array_map( 'strval', $types ) ) ) );
}

/**
 * Every registered activity type, by component, read at call time (bbPress
 * and other plugins register theirs late).
 *
 * @since 1.5.0
 *
 * @return array<string, array<string, array{label: string, protected: bool}>> Component => type => data.
 */
function buddy_extras_activity_types_registered() {
	$protected = buddy_extras_activity_types_protected();
	$list      = array();
	if ( ! function_exists( 'bp_activity_get_actions' ) ) {
		return $list;
	}

	foreach ( (array) bp_activity_get_actions() as $component => $types ) {
		foreach ( (array) $types as $type => $action ) {
			// BuddyPress's Friends component registers its activity actions
			// in a function named friends_register_activity_actions() and,
			// by a slip there, also passes that function's name as a type
			// ("friends_register_activity_action", "New friendship
			// created"). Nothing ever records it, so its row in the table
			// only showed a third friendships switch that did nothing.
			if ( 'friends_register_activity_action' === (string) $type ) {
				continue;
			}
			$action = (array) $action;
			$label  = ! empty( $action['label'] ) ? (string) $action['label'] : ( ! empty( $action['value'] ) ? (string) $action['value'] : (string) $type );

			$list[ (string) $component ][ (string) $type ] = array(
				'label'     => $label,
				'protected' => in_array( (string) $type, $protected, true ),
			);
		}
	}

	return $list;
}

/**
 * The switched-off types (never a protected one, even if the option was
 * written by hand).
 *
 * @since 1.5.0
 *
 * @return string[]
 */
function buddy_extras_activity_types_off() {
	$off = get_option( BUDDY_EXTRAS_ACTIVITY_TYPES_OPTION, array() );
	$off = is_array( $off ) ? array_map( 'strval', $off ) : array();

	return array_values( array_diff( array_filter( $off, 'buddy_extras_activity_types_valid_name' ), buddy_extras_activity_types_protected() ) );
}

/**
 * Whether a string can be an activity type name.
 *
 * @since 1.5.0
 *
 * @param mixed $type Type.
 * @return bool
 */
function buddy_extras_activity_types_valid_name( $type ) {
	return is_string( $type ) && (bool) preg_match( '/^[A-Za-z0-9_\-]{1,75}$/', $type );
}

/**
 * Whether a type is published (recorded and shown).
 *
 * @since 1.5.0
 *
 * @param string $type Type.
 * @return bool
 */
function buddy_extras_activity_type_published( $type ) {
	return ! in_array( (string) $type, buddy_extras_activity_types_off(), true );
}

/**
 * Stores which types are published: every registered type that is not
 * protected and not in `$published` is switched off. Switched-off types that
 * are not registered now (their plugin is inactive) keep their choice.
 *
 * @since 1.5.0
 *
 * @param string[] $published Types to publish.
 * @return string[] The switched-off types stored.
 */
function buddy_extras_activity_types_save( $published ) {
	$published  = array_map( 'strval', (array) $published );
	$registered = array();
	foreach ( buddy_extras_activity_types_registered() as $types ) {
		foreach ( $types as $type => $data ) {
			if ( ! $data['protected'] ) {
				$registered[] = (string) $type;
			}
		}
	}

	$off = array_diff( $registered, $published );
	$off = array_merge( $off, array_diff( buddy_extras_activity_types_off(), $registered ) );
	$off = array_values( array_unique( array_diff( array_filter( $off, 'buddy_extras_activity_types_valid_name' ), buddy_extras_activity_types_protected() ) ) );
	sort( $off );
	update_option( BUDDY_EXTRAS_ACTIVITY_TYPES_OPTION, $off, true );

	return $off;
}

/**
 * Refuses a new entry of a switched-off type: an empty type makes
 * BP_Activity_Activity::save() return false (or its WP_Error), as for any
 * entry it cannot record. Changes to entries already recorded go through.
 *
 * @since 1.5.0
 *
 * @param BP_Activity_Activity $activity The entry about to be saved.
 */
function buddy_extras_activity_types_before_save( $activity ) {
	if ( ! empty( $activity->id ) || empty( $activity->type ) ) {
		return;
	}
	if ( buddy_extras_activity_type_published( (string) $activity->type ) ) {
		return;
	}

	/**
	 * Fires when an automatic entry is not recorded because its type is off.
	 *
	 * @since 1.5.0
	 *
	 * @param string               $type     The type.
	 * @param BP_Activity_Activity $activity The entry (not saved).
	 */
	do_action( 'buddy_extras_activity_type_not_recorded', (string) $activity->type, $activity );

	$activity->type = '';
}

/**
 * Leaves the switched-off types out of activity queries, except those asking
 * for given entries by id (a single entry's page, Trending's ranked list
 * goes through a scope and so is filtered). One `NOT IN` on the indexed
 * type column, only while a type is off.
 *
 * @since 1.5.0
 *
 * @param array $where Where conditions.
 * @param array $r     The query's arguments.
 * @return array
 */
function buddy_extras_activity_types_where( $where, $r = array() ) {
	$off = buddy_extras_activity_types_off();
	if ( ! $off || ! empty( $r['in'] ) ) {
		return $where;
	}

	$where['buddy_extras_activity_types'] = "a.type NOT IN ('" . implode( "','", array_map( 'esc_sql', $off ) ) . "')";

	return $where;
}

/**
 * The same for the Wall's and News Feed's id pre-queries (Legacy profiles
 * with the Wall on), which then load their entries by id.
 *
 * @since 1.5.0
 *
 * @param string $sql WHERE fragment (unaliased columns).
 * @return string
 */
function buddy_extras_activity_types_wall_where( $sql ) {
	$off = buddy_extras_activity_types_off();
	if ( ! $off ) {
		return $sql;
	}

	return '( ' . $sql . " AND type NOT IN ('" . implode( "','", array_map( 'esc_sql', $off ) ) . "') )";
}

/**
 * Takes the switched-off types out of the "Show:" filter (an option for
 * several types stays while one of them is published).
 *
 * @since 1.5.0
 *
 * @param array $filters Option value (one type or several, comma-separated) => label.
 * @return array
 */
function buddy_extras_activity_types_show_filters( $filters ) {
	$off = buddy_extras_activity_types_off();
	if ( ! $off ) {
		return $filters;
	}

	foreach ( (array) $filters as $value => $label ) {
		$types = array_filter( array_map( 'trim', explode( ',', (string) $value ) ) );
		if ( $types && ! array_diff( $types, $off ) ) {
			unset( $filters[ $value ] );
		}
	}

	return $filters;
}
