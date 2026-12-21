<?php
/**
 * Test-only entry action and composer tool for tests/e2e/specs/core-ui.spec.js.
 *
 * The spec copies this file to wp-content/mu-plugins/bc-e2e-core-ui.php
 * (with core-ui-items.js beside it as bc-e2e-core-ui.js) and removes both
 * afterwards. It does nothing unless the site is `local` and the option
 * bc_e2e_core_ui holds a time in the future (the spec sets it an hour ahead
 * and deletes it), so a copy a killed run left behind goes inert. Never shipped: tests/ is in .distignore.
 *
 * - Entry action `e2e-toggle` (posts and replies, order 90): a toggle whose
 *   state is stored in the member's user meta bc_e2e_core_ui_saved through
 *   the AJAX action bc_e2e_core_ui_toggle.
 * - Composer tool `e2e-tool` (order 20, after the photo uploader of a plugin that runs Photos): its
 *   script adds the field bc_e2e_core_ui_field to the update; the posted
 *   value is stored in the activity meta bc_e2e_core_ui.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test fixture, not plugin code.

defined( 'ABSPATH' ) || exit;

/**
 * Whether the fixture is switched on.
 *
 * @return bool
 */
function bc_e2e_core_ui_on() {
	return function_exists( 'wp_get_environment_type' ) && 'local' === wp_get_environment_type() && (int) get_option( 'bc_e2e_core_ui' ) > time() && function_exists( 'buddy_extras_register_entry_action' );
}

/**
 * The activity ids a member saved with the test toggle.
 *
 * @param int $user_id Member.
 * @return int[]
 */
function bc_e2e_core_ui_saved( $user_id ) {
	return array_values( array_filter( array_map( 'intval', (array) get_user_meta( (int) $user_id, 'bc_e2e_core_ui_saved', true ) ) ) );
}

add_action(
	'bp_init',
	function () {
		if ( ! bc_e2e_core_ui_on() ) {
			return;
		}

		buddy_extras_register_entry_action(
			'e2e-toggle',
			array(
				'label'         => 'E2E Save',
				'label_pressed' => 'E2E Saved',
				'icon'          => 'star-empty',
				'where'         => 'both',
				'order'         => 90,
				'pressed'       => function ( $activity, $user_id ) {
					return in_array( (int) $activity->id, bc_e2e_core_ui_saved( $user_id ), true );
				},
				'attributes'    => function () {
					return array( 'data-nonce' => wp_create_nonce( 'bc_e2e_core_ui' ) );
				},
				'script'        => 'bc-e2e-core-ui',
			)
		);

		buddy_extras_register_composer_tool(
			'e2e-tool',
			array(
				'label'  => 'E2E Tool',
				'icon'   => 'smiley',
				'order'  => 20,
				'script' => 'bc-e2e-core-ui',
			)
		);
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! bc_e2e_core_ui_on() ) {
			return;
		}
		wp_register_script( 'bc-e2e-core-ui', plugins_url( 'bc-e2e-core-ui.js', __FILE__ ), array( 'buddy_extras_composer', 'buddy_extras_entry_actions' ), (string) filemtime( __DIR__ . '/bc-e2e-core-ui.js' ), true );
		wp_add_inline_script( 'bc-e2e-core-ui', 'window.bcE2ECoreUiAjax = ' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ';', 'before' );
	},
	5
);

add_action(
	'wp_ajax_bc_e2e_core_ui_toggle',
	function () {
		check_ajax_referer( 'bc_e2e_core_ui', 'nonce' );
		$user_id = get_current_user_id();
		$id      = isset( $_POST['activity_id'] ) ? absint( wp_unslash( $_POST['activity_id'] ) ) : 0;
		$saved   = bc_e2e_core_ui_saved( $user_id );
		$pressed = ! in_array( $id, $saved, true );
		$saved   = $pressed ? array_merge( $saved, array( $id ) ) : array_values( array_diff( $saved, array( $id ) ) );
		update_user_meta( $user_id, 'bc_e2e_core_ui_saved', $saved );
		wp_send_json_success( array( 'pressed' => $pressed ) );
	}
);

$bc_e2e_core_ui_store = function ( $activity_id ) {
	// BuddyPress checked the post_update nonce before posting.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( bc_e2e_core_ui_on() && isset( $_POST['bc_e2e_core_ui_field'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		bp_activity_update_meta( (int) $activity_id, 'bc_e2e_core_ui', sanitize_text_field( wp_unslash( $_POST['bc_e2e_core_ui_field'] ) ) );
	}
};
add_action(
	'bp_activity_posted_update',
	function ( $content, $user_id, $activity_id ) use ( $bc_e2e_core_ui_store ) {
		$bc_e2e_core_ui_store( $activity_id );
	},
	10,
	3
);
add_action(
	'bp_groups_posted_update',
	function ( $content, $user_id, $group_id, $activity_id ) use ( $bc_e2e_core_ui_store ) {
		$bc_e2e_core_ui_store( $activity_id );
	},
	10,
	4
);
