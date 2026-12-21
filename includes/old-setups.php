<?php
/**
 * What the plugin reads of setups made for BuddyBoss 3.x and the Buddy Classic
 * theme before the Wall moved into this plugin.
 *
 * It declares none of their names (since 4.0.0 the plugin no longer defines
 * the old constants, globals or template helpers). It only reads:
 *
 * - whether a BuddyBoss theme is active, so the plugin stands down for it;
 * - a Wall switch or a Photos slug that a site defined itself as a constant
 *   in wp-config.php under its old name, which still switches the Wall on or
 *   off and names the Photos tab.
 *
 * Loaded first, before the plugin defines anything.
 *
 * @package Buddy_Extras
 * @since 4.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the active (parent) theme is BuddyBoss 3.x.
 *
 * BuddyBoss 3.x has its own Wall, Photos and Slides under names the plugin
 * once shared. While it is active the plugin runs no module and migrates
 * nothing: it waits for the switch to Buddy Classic. Recognised by the
 * buddyboss-inc folder that every BuddyBoss 3.x version has. BuddyBoss 4.x
 * has that folder too, and still its own Slides (its Wall and Photos are
 * separate plugins), so the plugin stands down for it as well.
 *
 * @since 1.0.0
 *
 * @return bool
 */
function buddy_extras_buddyboss_theme_active() {
	return is_dir( get_template_directory() . '/buddyboss-inc' );
}

/**
 * The value of a module constant the site defined itself, or null.
 *
 * The first call, at the end of this file, records the values.
 *
 * @since 1.0.0
 *
 * @param string $module Module id: wall.
 * @return bool|null
 */
function buddy_extras_legacy_module_override( $module ) {
	static $overrides = null;

	if ( null === $overrides ) {
		$names     = array(
			'wall' => array( 'BUDDY_CLASSIC_WALL_ENABLED', 'BUDDYBOSS_WALL_ENABLED' ),
		);
		$overrides = array();

		foreach ( $names as $id => $constants ) {
			foreach ( $constants as $constant ) {
				if ( defined( $constant ) ) {
					$overrides[ $id ] = (bool) constant( $constant );
					break;
				}
			}
		}
	}

	return array_key_exists( $module, $overrides ) ? $overrides[ $module ] : null;
}

/**
 * The Photos tab slug a site defined itself with BUDDY_CLASSIC_PICS_SLUG or
 * BUDDYBOSS_PICS_SLUG (in wp-config.php, say), or ''. The first call, at
 * the end of this file, is remembered, so a plugin that defines these names
 * later is not taken for the site.
 *
 * @since 1.1.0
 *
 * @return string
 */
function buddy_extras_legacy_defined_photos_slug() {
	static $defined = null;

	if ( null === $defined ) {
		$defined = '';
		foreach ( array( 'BUDDY_CLASSIC_PICS_SLUG', 'BUDDYBOSS_PICS_SLUG' ) as $constant ) {
			$slug = defined( $constant ) ? constant( $constant ) : null;
			if ( is_string( $slug ) && '' !== sanitize_title( $slug ) ) {
				$defined = sanitize_title( $slug );
				break;
			}
		}
	}

	return $defined;
}

// Record what the site defined before anything else can define these names.
buddy_extras_legacy_module_override( 'wall' );
buddy_extras_legacy_defined_photos_slug();
