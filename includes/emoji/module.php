<?php
/**
 * Emoji Picker's registration in the module registry.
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
	'emoji',
	array(
		'label'        => function () {
			return __( 'Emoji Picker', 'communitykit-for-buddypress' );
		},
		'description'  => function () {
			return __( 'An emoji button in the post form, in reply forms and in the edit box: categories, search, recently used, all by keyboard too.', 'communitykit-for-buddypress' );
		},
		'summary'      => function () {
			return __( 'An emoji button in the post form, in reply forms and in the edit box.', 'communitykit-for-buddypress' );
		},
		'group'        => 'posting',
		'group_order'  => 20,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return communitykit_module_bp_requirements( array( 'activity' ) );
		},
		'settings'     => array(
			'emoji_posts'    => array( 'default' => true ),
			'emoji_comments' => array( 'default' => true ),
			'emoji_edit'     => array( 'default' => true ),
		),
		'tab'          => array(
			'id'     => 'emoji',
			'order'  => 60,
			'render' => function ( $module ) {
				require_once COMMUNITYKIT_DIR . 'includes/emoji/emoji.php';
				communitykit_emoji_render_tab( $module );
			},
		),
		'load'         => function ( $active ) {
			require_once COMMUNITYKIT_DIR . 'includes/emoji/emoji.php';
			if ( $active ) {
				communitykit_emoji_setup();
			}
		},
		'load_order'   => 110,
		// Whether the activity table keeps 4-byte characters, checked once per
		// database version (communitykit_emoji_storage_ok()).
		'options'      => array( 'communitykit_emoji_storage' ),
	)
);
