<?php
/**
 * The default activity audience storage: stores nothing, every activity is
 * public (docs/foundation/visibility.md).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every activity's audience is public and nothing is stored, which is what
 * BuddyPress does today. Replaced through the
 * buddy_extras_activity_audience_storage filter (by the audience feature,
 * or by an adapter for BuddyPress's own storage once #9327 lands).
 *
 * @since 1.5.0
 */
class Buddy_Extras_Activity_Audience_Default implements Buddy_Extras_Activity_Audience_Storage {

	/**
	 * The audience of an activity: always public.
	 *
	 * @since 1.5.0
	 *
	 * @param int $activity_id Activity id.
	 * @return string
	 */
	public function get( $activity_id ) {
		return 'public';
	}

	/**
	 * Stores nothing.
	 *
	 * @since 1.5.0
	 *
	 * @param int    $activity_id Activity id.
	 * @param string $level       Level.
	 * @return bool Always false.
	 */
	public function set( $activity_id, $level ) {
		return false;
	}

	/**
	 * Whether this storage keeps anything: no.
	 *
	 * @since 1.5.0
	 *
	 * @return bool
	 */
	public function stores() {
		return false;
	}
}
