<?php
/**
 * The module registry's state (includes/core/modules/registry.php).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The registry's state. Not part of the API: use the functions below.
 *
 * @since 1.5.0
 * @access private
 */
final class Buddy_Extras_Module_Registry {

	/**
	 * Registered modules, id => normalised arguments, in registration order.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public static $modules = array();

	/**
	 * Default settings built from the modules, or null when a registration
	 * changed them.
	 *
	 * @var array<string, mixed>|null
	 */
	public static $defaults = null;

	/**
	 * Setting key => array( 'module' => id or '', 'sanitize' => callable|null ),
	 * built with $defaults.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public static $setting_owners = array();

	/**
	 * Whether the built-in modules are registered (or being registered).
	 *
	 * @var bool
	 */
	public static $booted = false;

	/**
	 * Ids of the modules whose load_always callback ran.
	 *
	 * @var array<string, bool>
	 */
	public static $loaded_always = array();
}
