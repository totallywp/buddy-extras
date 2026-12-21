<?php
/**
 * Notification Preferences' registration in the module registry (roadmap
 * NTF-07, NTF-08; developer notes in docs/features/notifications.md).
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

buddy_extras_register_module(
	'notifications',
	array(
		'label'              => function () {
			return __( 'Notification Preferences', 'buddy-extras' );
		},
		'description'        => function () {
			return __( 'Members choose, on one Notifications screen under their Settings, which notifications they get on this site and by email, and can pause them all. Repeated notifications of one kind are shown as one line ("A, B and 3 others").', 'buddy-extras' );
		},
		'summary'            => function () {
			return __( 'Members choose which notifications they get on the site and by email, and can pause them all.', 'buddy-extras' );
		},
		'group'              => 'members',
		'group_order'        => 40,
		'edition'            => 'free',
		'default'            => false,
		'experimental'       => true,
		'since'              => '1.5.0',
		'requires'           => function () {
			return buddy_extras_module_bp_requirements( array( 'notifications', 'settings' ) );
		},
		'settings'           => array(
			// The site's defaults and locks per event and channel, as JSON
			// (see buddy_extras_notification_prefs_policy()). '' = the events' own defaults.
			'notifications_policy' => array(
				'default'  => '',
				'sanitize' => 'buddy_extras_notification_prefs_sanitize_policy',
			),
		),
		'tab'                => array(
			'id'     => 'notifications',
			'order'  => 60,
			'render' => 'buddy_extras_notification_prefs_render_tab',
		),
		// The functions (preferences, personal data, the settings tab's
		// cleaner) are loaded whenever BuddyPress is active; the screen, the
		// vetoes, the pause and the grouping only while the module is active.
		// While it is off, the service still applies the members' stored
		// choices for the Buddy Extras events (its own user meta).
		'load'               => function ( $active ) {
			require_once BUDDY_EXTRAS_DIR . 'includes/notifications/notifications-functions.php';
			if ( $active ) {
				require_once BUDDY_EXTRAS_DIR . 'includes/notifications/notifications-screen.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/notifications/notifications-grouping.php';
				buddy_extras_notification_prefs_setup();
			}
		},
		'load_order'         => 60,
		'exporters'          => array(
			'buddy-extras-notification-preferences' => array(
				'exporter_friendly_name' => 'Buddy Extras Notification preferences',
				'callback'               => 'buddy_extras_notification_prefs_export',
			),
		),
		'erasers'            => array(
			'buddy-extras-notification-preferences' => array(
				'eraser_friendly_name' => 'Buddy Extras Notification preferences',
				'callback'             => 'buddy_extras_notification_prefs_erase',
			),
		),
	)
);

/**
 * Cleans the site's defaults and locks from the settings tab.
 *
 * The form posts bc_extras_settings[notifications_policy][<row>][shown|web|email|locked];
 * rows not on the form (an event of a module that is off) keep what was
 * stored. Stored as JSON: { "<row>": { "web": 0|1, "email": 0|1, "locked": 0|1 } }.
 *
 * @since 1.5.0
 *
 * @param mixed $value   Submitted value.
 * @param mixed $default Default ('').
 * @return string
 */
function buddy_extras_notification_prefs_sanitize_policy( $value, $default = '' ) {
	if ( is_string( $value ) ) {
		// A stored or copied value: keep what reads. Never read the settings
		// here: buddy_extras_get_settings() runs this cleaner on the stored
		// value, so reading them would recurse without end.
		$decoded = '' !== $value ? json_decode( $value, true ) : array();
		$value   = array();
		$current = array();
		foreach ( is_array( $decoded ) ? $decoded : array() as $row => $fields ) {
			if ( is_array( $fields ) ) {
				$value[ $row ] = array_merge( $fields, array( 'shown' => 1 ) );
			}
		}
	} elseif ( is_array( $value ) ) {
		// The form: rows not on it keep what is stored.
		$current = function_exists( 'buddy_extras_notification_prefs_policy' ) ? buddy_extras_notification_prefs_policy() : array();
	} else {
		return is_string( $default ) ? $default : '';
	}

	foreach ( $value as $row => $fields ) {
		$row = is_string( $row ) ? $row : '';
		if ( ! preg_match( '/^[a-z0-9_-]{1,60}$/', $row ) || ! is_array( $fields ) || empty( $fields['shown'] ) ) {
			continue;
		}

		$current[ $row ] = array(
			'web'    => empty( $fields['web'] ) ? 0 : 1,
			'email'  => empty( $fields['email'] ) ? 0 : 1,
			'locked' => empty( $fields['locked'] ) ? 0 : 1,
		);
	}

	ksort( $current );

	return array() === $current ? '' : (string) wp_json_encode( $current );
}

/**
 * The Notification Preferences tab of the settings page.
 *
 * @since 1.5.0
 *
 * @param string $module Module id.
 */
function buddy_extras_notification_prefs_render_tab( $module ) {
	echo '<div class="buddy-extras-admin-stack">';
	Buddy_Extras_Settings::render_module_status( $module );
	if ( function_exists( 'buddy_extras_notification_prefs_render_policy_form' ) ) {
		buddy_extras_notification_prefs_render_policy_form();
	}
	echo '</div>';
}
