<?php
/**
 * Profile & Group Tabs' registration in the module registry.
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
	'tabs',
	array(
		'label'       => function () {
			return __( 'Profile & Group Tabs', 'communitykit-for-buddypress' );
		},
		'description' => function () {
			return __( 'Choose the order of the tabs on member profiles and in groups (and of their sub-tabs), the tab a profile or group opens on, and the order of the Toolbar\'s account menu.', 'communitykit-for-buddypress' );
		},
		'summary'     => function () {
			return __( 'Choose the order of the tabs on profiles and in groups, and the tab each opens on.', 'communitykit-for-buddypress' );
		},
		'group'       => 'members',
		'group_order' => 50,
		'edition'     => 'free',
		'default'     => false,
		'since'       => '1.2.0',
		// Works with any template pack and component; the BuddyPress Reorder
		// Tabs plugin would set the order too.
		'requires'    => function () {
			$missing = communitykit_module_bp_requirements( array(), false );
			if ( array( 'buddypress' ) !== $missing && communitykit_reorder_tabs_plugin_active() ) {
				$missing[] = 'bp-reorder-tabs';
			}

			return $missing;
		},
		// The order is its own option (communitykit_tabs), saved by its own form.
		'tab'         => array(
			'id'     => 'tabs',
			'render' => array( 'CommunityKit_Settings', 'render_tabs_tab' ),
			'order'  => 40,
		),
		// The functions are loaded whenever BuddyPress is active (the settings
		// page, the copy from the old plugin and the tests use them); the
		// hooks only while the module is active.
		'load'        => function ( $active ) {
			require_once COMMUNITYKIT_DIR . 'includes/tabs/tabs-functions.php';
			if ( $active ) {
				communitykit_tabs_setup();
			}
		},
		'load_order'  => 10,
		'options'     => array(
			'communitykit_tabs',
			'communitykit_tabs_seen',
		),
	)
);
