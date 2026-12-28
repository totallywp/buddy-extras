// Warnings and suspensions for the tests of what a member sees of them.
//
// Moderators warn and suspend with CommunityKit Pro. What they did stays in
// force without it (docs/foundation/safety.md), and that is what this plugin
// tests: without Pro the row is written as Pro left it, and the member is told
// as they were told then.

import { php } from './wp.js';

const act = (kind, id, args) =>
	php(
		`list( $kind, $user, $args ) = $args;
		$suspend = 'suspension' === $kind;
		$args   += array( 'reason' => 'spam', 'message' => '', 'note' => '', 'object_type' => '', 'object_id' => 0, 'until' => 0, 'by' => 1 );
		if ( ! communitykit_pro_modules_missing() ) {
			$id = $suspend ? communitykit_suspend_member( $user, $args ) : communitykit_warn_member( $user, $args );
			if ( is_wp_error( $id ) ) { throw new Exception( $id->get_error_message() ); }
			return $id;
		}
		CommunityKit_Safety_Schema::maybe_install();
		global $wpdb;
		$wpdb->insert( CommunityKit_Safety_Schema::actions_table(), array( 'date_created' => gmdate( 'Y-m-d H:i:s' ), 'user_id' => $user, 'kind' => $kind, 'reason' => $args['reason'], 'message' => $args['message'], 'object_type' => $args['object_type'], 'object_id' => $args['object_id'], 'created_by' => $args['by'], 'date_end' => $suspend && $args['until'] ? gmdate( 'Y-m-d H:i:s', (int) $args['until'] ) : null ) );
		$id = (int) $wpdb->insert_id;
		if ( $suspend ) {
			communitykit_sync_suspension( $user, $args['by'] );
			do_action( 'communitykit_member_suspended', $user, $id, $args + array( 'replaced' => 0 ) );
		} else {
			communitykit_sync_open_warning( $user );
			do_action( 'communitykit_member_warned', $user, $id, $args );
		}
		return $id;`,
		[kind, id, args]
	);

/** Warns a member (reason, message, object_type, object_id); returns the row. */
export const warnMember = (id, args = {}) => act('warning', id, args);

/** Suspends a member (reason, message, until as a Unix time, 0 = no end); returns the row. */
export const suspendMember = (id, args = {}) => act('suspension', id, args);
