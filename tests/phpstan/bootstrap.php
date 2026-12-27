<?php
/**
 * PHPStan bootstrap: constants that are defined at runtime inside functions or
 * from values PHPStan cannot evaluate. Analysis only; this file is never loaded
 * by WordPress and does not ship (tests/ is in .distignore).
 *
 * Their values are declared as dynamic in phpstan.neon.dist (dynamicConstantNames),
 * so PHPStan does not assume the placeholder values below.
 *
 * @package CommunityKit
 */

// Plugin constants, defined in communitykit-for-buddypress.php and includes/functions.php.
define( 'COMMUNITYKIT_VERSION', '1.0.0' );
define( 'COMMUNITYKIT_FILE', __FILE__ );
define( 'COMMUNITYKIT_DIR', '' );
define( 'COMMUNITYKIT_URL', '' );
// CommunityKit Pro's, which the tests read while it is active.
define( 'COMMUNITYKIT_PRO_DIR', '' );

// BuddyPress constant, defined in BuddyPress::constants().
define( 'BP_PLUGIN_URL', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- BuddyPress's constant, declared for analysis only.
