<?php
/**
 * The module registry: what a module is (docs/foundation/modules.md).
 *
 * A module is one communitykit_register_module() call: its switch, its
 * requirements, its settings in communitykit_settings, its settings tab, its
 * loader and the options the plugin's uninstall removes. The functions that
 * existed before the registry (communitykit_modules(),
 * communitykit_default_settings(), communitykit_sanitize_setting(), ...) read
 * it and keep their results.
 *
 * Loaded by includes/functions.php before anything reads a setting, and by
 * uninstall.php, which runs without the plugin: this file
 * uses nothing of the plugin's but its own folder, and translates nothing.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-communitykit-module-registry.php';

/**
 * The modules that came with the plugin before the registry, in the order of
 * communitykit_modules(). Only these may be on for a new site (default true),
 * and they cannot be unregistered.
 *
 * @since 1.5.0
 *
 * @return string[]
 */
function communitykit_builtin_module_ids() {
	return array( 'wall', 'edit_activity', 'tabs' );
}

/**
 * Registers the plugin's own modules, once: each folder's module.php, the
 * built-in ones first in their order, then any other. Runs on
 * the first read of the registry (or the first registration, so the
 * built-ins always come first), which may be at plugin load, before init.
 *
 * @since 1.5.0
 * @access private
 */
function communitykit_modules_boot() {
	if ( CommunityKit_Module_Registry::$booted ) {
		return;
	}
	CommunityKit_Module_Registry::$booted = true;

	$includes = dirname( __DIR__, 2 );
	require_once $includes . '/wall/module.php';
	require_once $includes . '/edit-activity/module.php';
	require_once $includes . '/tabs/module.php';

	// Modules added since, each from its own folder, in folder order.
	foreach ( (array) glob( $includes . '/*/module.php' ) as $file ) {
		require_once $file;
	}
}

/**
 * Fires communitykit_register_modules, once, on plugins_loaded priority 1
 * (every plugin's main file is loaded by then, and BuddyPress has not
 * included its components yet), then runs the load_always callbacks of the
 * modules registered on it.
 *
 * @since 1.5.0
 * @access private
 */
function communitykit_modules_fire_register() {
	if ( did_action( 'communitykit_register_modules' ) ) {
		return;
	}

	communitykit_modules_boot();

	/**
	 * Fires when modules may register (communitykit_register_module()).
	 *
	 * Fired once, on plugins_loaded priority 1. The built-in modules are
	 * registered before it. A module registered here gets its load_always
	 * callback right after this action and its load callback on bp_include.
	 *
	 * @since 1.5.0
	 */
	do_action( 'communitykit_register_modules' );

	communitykit_modules_load_always();
}
add_action( 'plugins_loaded', 'communitykit_modules_fire_register', 1 );

/**
 * Reports a wrong registration to developers, without translating (this may
 * run before init).
 *
 * @since 1.5.0
 * @access private
 *
 * @param string $message Plain text.
 */
function communitykit_modules_doing_it_wrong( $message ) {
	if ( function_exists( '_doing_it_wrong' ) ) {
		_doing_it_wrong( 'communitykit_register_module', esc_html( $message ), '1.5.0' );
	}
}

/**
 * Registers a module.
 *
 * Call it on the communitykit_register_modules action (or earlier, from a
 * plugin's main file). Arguments (all optional; see
 * docs/foundation/modules.md for a complete example):
 *
 * - label (callable): returns the translated name. Called from init on.
 * - description (callable): returns the translated description, for the top
 *   of the module's page.
 * - summary (callable): returns one translated sentence for the module's row
 *   on Features (default: the description). Since 1.6.0.
 * - group (string): the group it stands in on Features and in the menu of the
 *   settings page: posting, stream, members, safety (since 1.7.0) or site
 *   (default: "More", after those). Since 1.6.0.
 * - group_order (int): its place in the group (default 100; then the order of
 *   registration). Since 1.6.0.
 * - note (callable): receives whether the saved switch is on, returns a
 *   translated note for the module's row on Features, or ''. Since 1.6.0.
 * - off_note (callable): the same for a note that shows only while the switch
 *   stands off, also before it is saved: what goes on without the module.
 *   Since 1.7.0.
 * - default (bool): whether the module is on for a new site. Always false
 *   for a module that is not built in.
 * - experimental (bool): shown with an "Experimental" mark on the settings page.
 * - edition (string): `free` or `pro`, shown as a "Free" or "Pro" mark on the
 *   settings page. For CommunityKit and CommunityKit Pro, which mark their own
 *   modules with it; a module of another plugin leaves it out and gets no
 *   mark. Since 3.0.0.
 * - since (string): the plugin version that added the module; orders its
 *   switch among the stored settings (see communitykit_default_settings()).
 * - requires (callable): returns the missing requirement keys (string[]), as
 *   communitykit_module_missing_requirements() gives them.
 * - requirement_labels (array): requirement key => callable returning the
 *   translated text, for keys of the module's own. The settings page prints
 *   it as "Needs %s. Until then it stays off.": a phrase such as "the X
 *   plugin" or "your own API key", without "Needs" or a closing full stop.
 * - requirement_notes (array): requirement key => callable returning the whole
 *   translated note for the module's row on Features, in place of that
 *   sentence, while it is the only thing missing; it receives whether the
 *   saved switch is on. Since 1.6.0.
 * - settings (array): key => array( 'default' => bool|int|string,
 *   'sanitize' => callable( $value, $default, $key )|null, 'since' => version ).
 *   Keys live in the option communitykit_settings, saved by the module's tab.
 * - tab (array|null): array( 'id' => string, 'label' => callable (default:
 *   the module's label), 'render' => callable, 'order' => int (default 100) ).
 *   The module's page on the settings screen (?tab=id); the menu lists it
 *   while the switch is on.
 * - load (callable): runs on bp_include (only with BuddyPress), receives
 *   whether the module is active. Loads whatever must exist even while it
 *   is off, and hooks the rest only when it is on.
 * - load_always (callable): runs when the plugin loads, with or without
 *   BuddyPress (a module registered on the action: right after it).
 * - load_order (int): order of load and load_always among the modules
 *   (default 100; the built-ins use 10 to 30).
 * - tables (callable): returns dbDelta SQL for the module's tables.
 * - options (string[]): option names the plugin's uninstall removes when the
 *   site ticked "Delete these settings".
 * - capabilities (string[]), exporters / erasers (arrays in the format of
 *   WordPress's wp_privacy_personal_data_exporters / _erasers filters).
 *
 * @since 1.5.0
 * @since 1.6.0 Added summary, group, group_order, note and requirement_notes.
 * @since 1.7.0 Added off_note and the group safety.
 * @since 3.0.0 Added edition.
 *
 * @param mixed $id   Module id (a string): lowercase letters, digits and
 *                    underscores, starting with a letter. It is also the
 *                    switch's key.
 * @param mixed $args Arguments (an array), see above.
 * @return bool Whether it was registered (false for a bad id, an id or a
 *              setting key in use, or bad arguments).
 */
function communitykit_register_module( $id, $args = array() ) {
	communitykit_modules_boot();

	if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_]*$/', $id ) ) {
		communitykit_modules_doing_it_wrong( 'A module id must be lowercase letters, digits and underscores, starting with a letter.' );
		return false;
	}

	if ( isset( CommunityKit_Module_Registry::$modules[ $id ] ) ) {
		communitykit_modules_doing_it_wrong( sprintf( 'The module "%s" is already registered.', $id ) );
		return false;
	}

	$args    = is_array( $args ) ? $args : array();
	$builtin = in_array( $id, communitykit_builtin_module_ids(), true );
	$taken   = array_keys( communitykit_modules_default_settings() );
	$taken[] = 'photos'; // Asked of the plugin that runs Photos (communitykit_is_module_active).

	if ( in_array( $id, $taken, true ) ) {
		communitykit_modules_doing_it_wrong( sprintf( 'The module id "%s" is already a setting key.', $id ) );
		return false;
	}

	$callables = array( 'label', 'description', 'summary', 'note', 'off_note', 'requires', 'load', 'load_always', 'tables' );
	foreach ( $callables as $name ) {
		if ( isset( $args[ $name ] ) && ! is_callable( $args[ $name ], true ) ) {
			communitykit_modules_doing_it_wrong( sprintf( 'The "%1$s" of the module "%2$s" must be a callable.', $name, $id ) );
			return false;
		}
	}

	$settings = array();
	foreach ( (array) ( $args['settings'] ?? array() ) as $key => $setting ) {
		$setting = is_array( $setting ) ? $setting : array( 'default' => $setting );
		if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_]*$/', $key ) || $key === $id || in_array( $key, $taken, true ) || ! array_key_exists( 'default', $setting ) || ! is_scalar( $setting['default'] ) ) {
			communitykit_modules_doing_it_wrong( sprintf( 'The setting "%1$s" of the module "%2$s" has a bad or taken key, or no scalar default.', (string) $key, $id ) );
			return false;
		}
		if ( isset( $setting['sanitize'] ) && ! is_callable( $setting['sanitize'], true ) ) {
			communitykit_modules_doing_it_wrong( sprintf( 'The sanitize callback of the setting "%1$s" must be a callable.', $key ) );
			return false;
		}
		$settings[ $key ] = array(
			'default'  => $setting['default'],
			'sanitize' => $setting['sanitize'] ?? null,
			'since'    => isset( $setting['since'] ) ? (string) $setting['since'] : ( isset( $args['since'] ) ? (string) $args['since'] : '' ),
		);
	}

	$tab = null;
	if ( ! empty( $args['tab'] ) ) {
		$tab = (array) $args['tab'];
		if ( empty( $tab['id'] ) || ! is_string( $tab['id'] ) || sanitize_key( $tab['id'] ) !== $tab['id'] || in_array( $tab['id'], array( 'general', 'tools', 'updates' ), true ) || ! isset( $tab['render'] ) || ! is_callable( $tab['render'], true ) || communitykit_tab_module_id( $tab['id'] ) ) {
			communitykit_modules_doing_it_wrong( sprintf( 'The tab of the module "%s" needs a free id (lowercase, dashes) and a render callable.', $id ) );
			return false;
		}
		$tab = array(
			'id'     => $tab['id'],
			'label'  => isset( $tab['label'] ) && is_callable( $tab['label'], true ) ? $tab['label'] : null,
			'render' => $tab['render'],
			'order'  => isset( $tab['order'] ) ? (int) $tab['order'] : 100,
		);
	}

	$default = ! empty( $args['default'] );
	if ( $default && ! $builtin ) {
		// New modules are off for a new site and on update (AGENTS.md).
		communitykit_modules_doing_it_wrong( sprintf( 'The module "%s" is off by default: only the built-in modules may be on for a new site.', $id ) );
		$default = false;
	}

	$labels = array();
	foreach ( (array) ( $args['requirement_labels'] ?? array() ) as $key => $label ) {
		if ( is_string( $key ) && is_callable( $label, true ) ) {
			$labels[ $key ] = $label;
		}
	}

	$notes = array();
	foreach ( (array) ( $args['requirement_notes'] ?? array() ) as $key => $note ) {
		if ( is_string( $key ) && is_callable( $note, true ) ) {
			$notes[ $key ] = $note;
		}
	}

	CommunityKit_Module_Registry::$modules[ $id ] = array(
		'id'                 => $id,
		'builtin'            => $builtin,
		'label'              => $args['label'] ?? null,
		'description'        => $args['description'] ?? null,
		'summary'            => $args['summary'] ?? null,
		'group'              => isset( $args['group'] ) && is_string( $args['group'] ) && in_array( $args['group'], communitykit_module_group_ids(), true ) ? $args['group'] : 'more',
		'group_order'        => isset( $args['group_order'] ) ? (int) $args['group_order'] : 100,
		'note'               => $args['note'] ?? null,
		'off_note'           => $args['off_note'] ?? null,
		'default'            => $default,
		'experimental'       => ! empty( $args['experimental'] ),
		'edition'            => in_array( $args['edition'] ?? '', array( 'free', 'pro' ), true ) ? $args['edition'] : '',
		'since'              => isset( $args['since'] ) ? (string) $args['since'] : '',
		'requires'           => $args['requires'] ?? null,
		'requirement_labels' => $labels,
		'requirement_notes'  => $notes,
		'settings'           => $settings,
		'tab'                => $tab,
		'load'               => $args['load'] ?? null,
		'load_always'        => $args['load_always'] ?? null,
		'load_order'         => isset( $args['load_order'] ) ? (int) $args['load_order'] : 100,
		'tables'             => $args['tables'] ?? null,
		'options'            => array_values( array_filter( array_map( 'strval', (array) ( $args['options'] ?? array() ) ) ) ),
		'capabilities'       => array_values( array_map( 'strval', (array) ( $args['capabilities'] ?? array() ) ) ),
		'exporters'          => (array) ( $args['exporters'] ?? array() ),
		'erasers'            => (array) ( $args['erasers'] ?? array() ),
	);

	CommunityKit_Module_Registry::$defaults = null;

	return true;
}

/**
 * Removes a module that is not built in (for tests, and for a plugin that
 * registered one by mistake).
 *
 * @since 1.5.0
 *
 * @param mixed $id Module id (a string).
 * @return bool Whether it was removed.
 */
function communitykit_unregister_module( $id ) {
	communitykit_modules_boot();

	if ( ! is_string( $id ) || ! isset( CommunityKit_Module_Registry::$modules[ $id ] ) || CommunityKit_Module_Registry::$modules[ $id ]['builtin'] ) {
		return false;
	}

	unset( CommunityKit_Module_Registry::$modules[ $id ], CommunityKit_Module_Registry::$loaded_always[ $id ] );
	CommunityKit_Module_Registry::$defaults = null;

	return true;
}

/**
 * One module's registration (normalised: every argument is there).
 *
 * @since 1.5.0
 *
 * @param mixed $id Module id (a string).
 * @return array<string, mixed>|null Null for an unknown id.
 */
function communitykit_get_module( $id ) {
	communitykit_modules_boot();

	return is_string( $id ) && isset( CommunityKit_Module_Registry::$modules[ $id ] ) ? CommunityKit_Module_Registry::$modules[ $id ] : null;
}

/**
 * Every registered module, id => registration, in registration order (the
 * built-ins first: wall, edit_activity, tabs).
 *
 * @since 1.5.0
 *
 * @return array<string, array<string, mixed>>
 */
function communitykit_registered_modules() {
	communitykit_modules_boot();

	return CommunityKit_Module_Registry::$modules;
}

/**
 * The settings that belong to no module: delete_data (the uninstall choice,
 * Features page).
 *
 * @since 1.5.0
 * @access private
 *
 * @return array<string, array<string, mixed>>
 */
function communitykit_core_settings() {
	return array(
		'delete_data' => array(
			'default'  => false,
			'sanitize' => null,
			'since'    => '1.0.0',
		),
	);
}

/**
 * Builds the default settings and who owns each key, once per change of the
 * registry.
 *
 * Order: by the version that added the key (a module's `since` for its
 * switch, a setting's own `since`), then the order of registration (a
 * module's switch, then its settings; the core settings after the modules).
 * That is the order communitykit_settings has grown in, so the keys of 1.4.0
 * keep their places and a new module's keys come after them.
 *
 * @since 1.5.0
 * @access private
 */
function communitykit_modules_build_defaults() {
	if ( null !== CommunityKit_Module_Registry::$defaults ) {
		return;
	}

	$entries = array();
	$push    = function ( $key, $default_value, $since, $module, $sanitize ) use ( &$entries ) {
		$entries[] = array(
			'key'      => $key,
			'default'  => $default_value,
			'since'    => $since,
			'module'   => $module,
			'sanitize' => $sanitize,
			'seq'      => count( $entries ),
		);
	};

	foreach ( CommunityKit_Module_Registry::$modules as $id => $module ) {
		$push( $id, (bool) $module['default'], $module['since'], $id, null );
		foreach ( $module['settings'] as $key => $setting ) {
			$push( $key, $setting['default'], $setting['since'], $id, $setting['sanitize'] );
		}
	}
	foreach ( communitykit_core_settings() as $key => $setting ) {
		$push( $key, $setting['default'], $setting['since'], '', $setting['sanitize'] );
	}

	usort(
		$entries,
		function ( $a, $b ) {
			// A key without a version goes after every key with one.
			if ( $a['since'] !== $b['since'] ) {
				if ( '' === $a['since'] ) {
					return 1;
				}
				if ( '' === $b['since'] ) {
					return -1;
				}
				return version_compare( $a['since'], $b['since'] );
			}

			return $a['seq'] - $b['seq'];
		}
	);

	$defaults = array();
	$owners   = array();
	foreach ( $entries as $entry ) {
		$defaults[ $entry['key'] ] = $entry['default'];
		$owners[ $entry['key'] ]   = array(
			'module'   => $entry['module'],
			'sanitize' => $entry['sanitize'],
		);
	}

	CommunityKit_Module_Registry::$defaults       = $defaults;
	CommunityKit_Module_Registry::$setting_owners = $owners;
}

/**
 * The default settings from the registry (communitykit_default_settings()
 * returns these).
 *
 * @since 1.5.0
 * @access private
 *
 * @return array<string, bool|int|string>
 */
function communitykit_modules_default_settings() {
	communitykit_modules_boot();
	communitykit_modules_build_defaults();

	return (array) CommunityKit_Module_Registry::$defaults;
}

/**
 * Who owns a setting key and how it is cleaned.
 *
 * @since 1.5.0
 *
 * @param string $key Setting key.
 * @return array<string, mixed>|null array( 'module' => module id ('' for a
 *                                    core setting; the id itself for a
 *                                    switch), 'sanitize' => callable|null ),
 *                                    or null for an unknown key.
 */
function communitykit_setting_owner( $key ) {
	communitykit_modules_default_settings();

	return CommunityKit_Module_Registry::$setting_owners[ $key ] ?? null;
}

/**
 * The module whose settings tab has this id, or ''.
 *
 * @since 1.5.0
 *
 * @param string $tab Tab id.
 * @return string Module id.
 */
function communitykit_tab_module_id( $tab ) {
	foreach ( CommunityKit_Module_Registry::$modules as $id => $module ) {
		if ( null !== $module['tab'] && $module['tab']['id'] === $tab ) {
			return $id;
		}
	}

	return '';
}

/**
 * The modules with a settings tab, id => registration, in tab order (then
 * registration order).
 *
 * @since 1.5.0
 *
 * @return array<string, array<string, mixed>>
 */
function communitykit_modules_with_tabs() {
	$modules = array_filter(
		communitykit_registered_modules(),
		function ( $module ) {
			return null !== $module['tab'];
		}
	);

	return communitykit_modules_sort( $modules, 'tab' );
}

/**
 * The modules in the order their load and load_always callbacks run.
 *
 * @since 1.5.0
 *
 * @return array<string, array<string, mixed>>
 */
function communitykit_modules_in_load_order() {
	return communitykit_modules_sort( communitykit_registered_modules(), 'load' );
}

/**
 * The groups modules stand in on the settings page, in their order. The last
 * one is for modules without a group (another plugin's).
 *
 * @since 1.6.0
 * @since 1.7.0 Added safety.
 *
 * @return string[]
 */
function communitykit_module_group_ids() {
	return array( 'posting', 'stream', 'members', 'safety', 'site', 'more' );
}

/**
 * The registered modules by group, each group by group_order, then in the
 * order of registration. A group without modules is left out.
 *
 * @since 1.6.0
 *
 * @return array<string, array<string, array<string, mixed>>> Group => id => registration.
 */
function communitykit_modules_by_group() {
	$modules = communitykit_modules_sort( communitykit_registered_modules(), 'group' );
	$groups  = array_fill_keys( communitykit_module_group_ids(), array() );

	foreach ( $modules as $id => $module ) {
		$groups[ $module['group'] ][ $id ] = $module;
	}

	return array_filter( $groups );
}

/**
 * Sorts modules by their tab order, load order or place in their group, keeping the registration
 * order for equal values.
 *
 * @since 1.5.0
 * @access private
 *
 * @param array<string, array<string, mixed>> $modules Modules.
 * @param string                              $by      tab, load or group.
 * @return array<string, array<string, mixed>>
 */
function communitykit_modules_sort( $modules, $by ) {
	$position = array_flip( array_keys( $modules ) );

	uksort(
		$modules,
		function ( $a, $b ) use ( $modules, $position, $by ) {
			$order = function ( $module ) use ( $by ) {
				if ( 'tab' === $by ) {
					return $module['tab']['order'];
				}

				return 'group' === $by ? $module['group_order'] : $module['load_order'];
			};

			$order_a = $order( $modules[ $a ] );
			$order_b = $order( $modules[ $b ] );

			return $order_a !== $order_b ? $order_a - $order_b : $position[ $a ] - $position[ $b ];
		}
	);

	return $modules;
}

/**
 * Runs the load_always callbacks of the modules registered so far, once
 * each, in load order. Called when the plugin loads and after
 * communitykit_register_modules.
 *
 * @since 1.5.0
 * @access private
 */
function communitykit_modules_load_always() {
	foreach ( communitykit_modules_in_load_order() as $id => $module ) {
		if ( isset( CommunityKit_Module_Registry::$loaded_always[ $id ] ) ) {
			continue;
		}
		CommunityKit_Module_Registry::$loaded_always[ $id ] = true;

		if ( null !== $module['load_always'] && is_callable( $module['load_always'] ) ) {
			call_user_func( $module['load_always'] );
		}
	}
}

/**
 * Calls a module's label, description or requirement-label callable.
 *
 * @since 1.5.0
 * @access private
 *
 * @param mixed $callback A callable, or null.
 * @return string '' for null.
 */
function communitykit_modules_text( $callback ) {
	return null !== $callback && is_callable( $callback ) ? (string) call_user_func( $callback ) : '';
}

/**
 * The translated name of a module, '' for an unknown id. From init on.
 *
 * @since 1.5.0
 *
 * @param string $id Module id.
 * @return string
 */
function communitykit_module_label( $id ) {
	$module = communitykit_get_module( $id );

	return null !== $module ? communitykit_modules_text( $module['label'] ) : '';
}

/**
 * The translated description of a module, '' for an unknown id. From init on.
 *
 * @since 1.5.0
 *
 * @param string $id Module id.
 * @return string
 */
function communitykit_module_description( $id ) {
	$module = communitykit_get_module( $id );

	return null !== $module ? communitykit_modules_text( $module['description'] ) : '';
}

/**
 * The options that belong to no module and that the uninstall removes.
 *
 * @since 1.5.0
 * @access private
 *
 * @return string[]
 */
function communitykit_core_options() {
	return array(
		'communitykit_settings',
		'communitykit_db_version',
		'communitykit_migration_log',
		'communitykit_old_plugins_copied',
	);
}

/**
 * Every option the plugin's uninstall removes when the site ticked "Delete
 * these settings": the core options, then each registered
 * module's. Nothing of Photos is listed, ever: its options belong to the
 * plugin that runs Photos.
 *
 * What the modules of CommunityKit Pro store is on the list without Pro too:
 * they were part of this plugin until 2.0.0, and nobody else would remove it.
 *
 * @since 1.5.0
 * @since 3.0.0 With the options of the Pro modules.
 *
 * @return string[]
 */
function communitykit_uninstall_options() {
	$options = array_merge( communitykit_core_options(), ...array_column( communitykit_pro_modules(), 'options' ) );

	foreach ( communitykit_registered_modules() as $module ) {
		$options = array_merge( $options, $module['options'] );
	}

	return array_values( array_unique( $options ) );
}

/**
 * The network options (site options) of no module the plugin's uninstall
 * removes when the site ticked "Delete these settings": the
 * relations layer's schema flag and likes backfill state
 * (CommunityKit_Relations_Schema::SCHEMA_OPTION,
 * CommunityKit_Likes_Backfill::CURSOR_OPTION and ::DONE_OPTION) and the
 * safety layer's (CommunityKit_Safety_Schema::SCHEMA_OPTION); literals
 * here because uninstall.php does not load those classes). Without them a
 * new install creates the tables and copies the likes again.
 *
 * @since 1.5.0
 *
 * @return string[]
 */
function communitykit_core_network_options() {
	return array(
		'communitykit_relations_schema',
		'communitykit_likes_backfill_cursor',
		'communitykit_likes_backfill_done',
		'communitykit_safety_schema',
	);
}

/**
 * The names of the tables in dbDelta SQL: every CREATE TABLE in a string or
 * an array of strings, keeping only the plugin's own tables, whose name
 * holds communitykit_ (a stored name of 1.5.0 or later, AGENTS.md). Photos'
 * {prefix}mediakit_bp_photos and mediakit_bp_albums, or any table of WordPress
 * or BuddyPress, can therefore never come out of it.
 *
 * @since 1.5.0
 *
 * @param mixed $sql A CREATE TABLE statement, several in one string, or an
 *                   array of them.
 * @return string[] Table names, each once, in the order of the SQL.
 */
function communitykit_tables_in_sql( $sql ) {
	$names = array();

	foreach ( (array) $sql as $statement ) {
		if ( ! is_string( $statement ) ) {
			continue;
		}
		if ( preg_match_all( '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_$]+)`?/i', $statement, $matches ) ) {
			foreach ( $matches[1] as $name ) {
				if ( false !== strpos( $name, 'communitykit_' ) ) {
					$names[] = $name;
				}
			}
		}
	}

	return array_values( array_unique( $names ) );
}

/**
 * The tables the registered modules declare (their `tables` callable, which
 * returns dbDelta SQL), by name. Used by uninstall.php, which drops them
 * when the site ticked "Delete these settings".
 *
 * The callable runs here as it is, also from uninstall.php without the
 * plugin loaded: it must need nothing but $wpdb and the module's own
 * module.php. One that is not callable then, or throws, is skipped (its
 * tables stay), so an uninstall never stops half-way.
 *
 * @since 1.5.0
 *
 * @return string[] Table names (only names holding communitykit_, see
 *                  communitykit_tables_in_sql()).
 */
function communitykit_module_tables() {
	$tables = array();

	foreach ( communitykit_registered_modules() as $module ) {
		if ( empty( $module['tables'] ) || ! is_callable( $module['tables'] ) ) {
			continue;
		}
		try {
			$sql = call_user_func( $module['tables'] );
		} catch ( Throwable $e ) {
			continue;
		}
		$tables = array_merge( $tables, communitykit_tables_in_sql( $sql ) );
	}

	return array_values( array_unique( $tables ) );
}

/**
 * Every table the plugin's uninstall drops when the site ticked "Delete these
 * settings": the two of the relations, the two of the safety layer, the
 * modules' and those of the Pro modules, also without Pro
 * (communitykit_uninstall_options() says why).
 *
 * @since 3.0.0
 *
 * @return string[] Table names.
 */
function communitykit_uninstall_tables() {
	return array_values(
		array_unique(
			array_merge(
				array(
					CommunityKit_Relations_Schema::member_table(),
					CommunityKit_Relations_Schema::content_table(),
					CommunityKit_Safety_Schema::actions_table(),
					CommunityKit_Safety_Schema::log_table(),
				),
				communitykit_module_tables(),
				array_map( array( 'CommunityKit_Relations_Schema', 'prefixed' ), array_merge( ...array_column( communitykit_pro_modules(), 'tables' ) ) )
			)
		)
	);
}

/**
 * Adds the personal data exporters and erasers of the registered modules
 * (their `exporters` and `erasers`) to WordPress's lists.
 *
 * @since 1.5.0
 * @access private
 *
 * @param array $handlers Exporters or erasers.
 * @return array
 */
function communitykit_modules_privacy_handlers( $handlers ) {
	$which = 'wp_privacy_personal_data_erasers' === current_filter() ? 'erasers' : 'exporters';

	foreach ( communitykit_registered_modules() as $module ) {
		foreach ( $module[ $which ] as $key => $handler ) {
			if ( is_array( $handler ) ) {
				$handlers[ $key ] = $handler;
			}
		}
	}

	return $handlers;
}
add_filter( 'wp_privacy_personal_data_exporters', 'communitykit_modules_privacy_handlers' );
add_filter( 'wp_privacy_personal_data_erasers', 'communitykit_modules_privacy_handlers' );
