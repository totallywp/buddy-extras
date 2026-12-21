<?php
/**
 * Where an activity's audience is kept (docs/foundation/visibility.md).
 *
 * BuddyPress plans native storage of an activity's audience (ticket #9327,
 * targeted at 15.0). Until it exists nothing stores a per-post audience, and
 * the audience selector must not invent a storage BuddyPress will then
 * replace. Everything that reads or writes an activity's audience goes
 * through one object of this interface (buddy_extras_activity_audience_storage()),
 * so moving to BuddyPress's storage is one new implementation, not a change
 * in every caller.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes an activity's audience (a level of
 * buddy_extras_visibility_levels()).
 *
 * @since 1.5.0
 */
interface Buddy_Extras_Activity_Audience_Storage {

	/**
	 * The audience of an activity.
	 *
	 * @since 1.5.0
	 *
	 * @param int $activity_id Activity id.
	 * @return string A level; public when nothing is stored.
	 */
	public function get( $activity_id );

	/**
	 * Stores the audience of an activity.
	 *
	 * @since 1.5.0
	 *
	 * @param int    $activity_id Activity id.
	 * @param string $level       A sanitized level.
	 * @return bool Whether it was stored.
	 */
	public function set( $activity_id, $level );

	/**
	 * Whether this storage keeps anything (false: every activity is public
	 * and set() stores nothing, so an audience selector must not show).
	 *
	 * @since 1.5.0
	 *
	 * @return bool
	 */
	public function stores();
}
