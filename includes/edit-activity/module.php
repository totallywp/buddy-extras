<?php
/**
 * Edit Activity's registration in the module registry.
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

communitykit_register_module(
	'edit_activity',
	array(
		'label'       => function () {
			return __( 'Edit Activity', 'communitykit-for-buddypress' );
		},
		'description' => function () {
			return __( 'Members can edit their own updates and replies. Edited posts say so.', 'communitykit-for-buddypress' );
		},
		'summary'     => function () {
			return __( 'Members edit their own updates and replies, and edited posts say so.', 'communitykit-for-buddypress' );
		},
		'group'       => 'posting',
		'group_order' => 90,
		'edition'     => 'free',
		'default'     => false,
		'since'       => '1.2.0',
		// The BuddyPress Edit Activity plugin adds its own Edit buttons.
		'requires'    => function () {
			$missing = communitykit_module_bp_requirements( array( 'activity' ) );
			if ( array( 'buddypress' ) !== $missing && communitykit_edit_activity_plugin_active() ) {
				$missing[] = 'buddypress-edit-activity';
			}

			return $missing;
		},
		// See communitykit_default_settings() for what each one does.
		'settings'    => array(
			'edit_activity_access'           => array(
				'default'  => 'author',
				'since'    => '1.2.0',
				'sanitize' => function ( $value, $default ) {
					return in_array( $value, array( 'author', 'admin' ), true ) ? $value : (string) $default;
				},
			),
			'edit_activity_updates'          => array(
				'default' => true,
				'since'   => '1.2.0',
			),
			'edit_activity_comments'         => array(
				'default' => true,
				'since'   => '1.2.0',
			),
			'edit_activity_timeout'          => array(
				'default'  => 0,
				'since'    => '1.2.0',
				'sanitize' => function ( $value ) {
					$minutes = is_scalar( $value ) && is_numeric( $value ) ? (int) $value : 0;

					return max( 0, min( COMMUNITYKIT_EDIT_ACTIVITY_MAX_TIMEOUT, $minutes ) );
				},
			),
			'edit_activity_admins_unlimited' => array(
				'default' => true,
				'since'   => '1.2.0',
			),
		),
		'tab'         => array(
			'id'     => 'edit-activity',
			'render' => array( 'CommunityKit_Settings', 'render_edit_activity_tab' ),
			'order'  => 50,
		),
		// The functions are loaded whenever BuddyPress is active (the settings
		// page, the copy from the old plugin and the tests use them); the
		// hooks only while the module is active.
		'load'        => function ( $active ) {
			require_once COMMUNITYKIT_DIR . 'includes/edit-activity/edit-activity.php';
			if ( $active ) {
				communitykit_edit_activity_setup();
			}
		},
		'load_order'  => 20,
	)
);
