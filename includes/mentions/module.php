<?php
/**
 * Mentions' registration in the module registry (roadmap CMP-03; developer
 * notes in docs/features/mentions.md).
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
	'mentions',
	array(
		'label'        => function () {
			return __( 'Mentions', 'communitykit-for-buddypress' );
		},
		'description'  => function () {
			return __( 'Better @mention suggestions in posts, replies and the edit box: friends first, then the members you follow and the group\'s members, matched on names with or without accents, and usable with the keyboard and a screen reader.', 'communitykit-for-buddypress' );
		},
		'summary'      => function () {
			return __( 'Better @mention suggestions in posts and replies, with friends first.', 'communitykit-for-buddypress' );
		},
		'group'        => 'posting',
		'group_order'  => 60,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return communitykit_module_bp_requirements( array( 'activity' ) );
		},
		'settings'     => array(
			// Whom the list offers: `grouped` (friends, followed members, the
			// group's members, then everyone else) or `friends` (only friends,
			// as BuddyPress's preloaded list).
			'mentions_pool'      => array(
				'default'  => 'grouped',
				'sanitize' => function ( $value, $default ) {
					return is_string( $value ) && in_array( $value, array( 'grouped', 'friends' ), true ) ? $value : (string) $default;
				},
			),
			// Characters after @ before the list opens.
			'mentions_min_chars' => array(
				'default'  => 1,
				'sanitize' => function ( $value, $default ) {
					$number = is_scalar( $value ) && is_numeric( $value ) ? (int) $value : 0;

					return $number >= 1 ? min( 3, $number ) : (int) $default;
				},
			),
			// Members in the list at most.
			'mentions_limit'     => array(
				'default'  => 10,
				'sanitize' => function ( $value, $default ) {
					$number = is_scalar( $value ) && is_numeric( $value ) ? (int) $value : 0;

					return $number >= 1 ? min( 20, $number ) : (int) $default;
				},
			),
		),
		'tab'          => array(
			'id'     => 'mentions',
			'order'  => 60,
			'render' => function ( $module ) {
				require_once COMMUNITYKIT_DIR . 'includes/mentions/mentions-functions.php';
				communitykit_mentions_render_tab( $module );
			},
		),
		'load'         => function ( $active ) {
			require_once COMMUNITYKIT_DIR . 'includes/mentions/mentions-functions.php';
			if ( $active ) {
				communitykit_mentions_setup();
			}
		},
		'load_order'   => 112,
	)
);
