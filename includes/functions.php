<?php
/**
 * Public functions: module switches, requirements and template lookup.
 *
 * Themes call these to find out whether a feature is on, always behind a
 * function_exists() check so they keep working when the plugin is not active.
 *
 * @package Buddy_Extras
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Name of the option that holds the plugin settings.
 */
const BUDDY_EXTRAS_SETTINGS_OPTION = 'bc_extras_settings';

/**
 * The longest time limit for editing a post (Edit Activity), in minutes: a
 * year.
 */
const BUDDY_EXTRAS_EDIT_ACTIVITY_MAX_TIMEOUT = 525600;

// Whether another plugin runs Photos. Before the registry: it hooks the same
// moment (plugins_loaded priority 1) and has to be first.
require_once __DIR__ . '/photos-elsewhere.php';

// The module registry: what the modules and their settings are. Loaded here,
// not only with the other shared layers, because the next lines read a
// setting while this file loads.
require_once __DIR__ . '/core/modules/registry.php';

// The names of the modules that are in Buddy Extras Pro.
require_once __DIR__ . '/pro-modules.php';

/**
 * The modules, with their (translated) names, in registration order (see
 * buddy_extras_register_module()).
 *
 * Only call this from init on: it translates strings.
 *
 * @since 1.0.0
 * @since 1.5.0 Reads the module registry.
 *
 * @return array<string, string> Module id => name.
 */
function buddy_extras_modules() {
	$modules = array();

	foreach ( buddy_extras_registered_modules() as $id => $module ) {
		$modules[ $id ] = buddy_extras_modules_text( $module['label'] );
	}

	return $modules;
}

/**
 * Default settings: every module off, keep all data on uninstall.
 *
 * Switches are booleans; the other settings have the type of their default
 * (see buddy_extras_sanitize_setting()). The settings Photos had here until
 * 1.6.0, and the switch of Slides, are still stored, but are no settings of
 * this plugin any more (buddy_extras_kept_setting_keys()).
 *
 * Edit Activity (edit_activity) and Profile & Group Tabs (tabs) are off, so
 * a site that updates gets nothing new until it switches them on. Edit
 * Activity's settings match the defaults of the BuddyPress Edit Activity
 * plugin it replaces: members edit their own posts and admins any
 * (edit_activity_access `author`, or `admin` for admins only), updates
 * (edit_activity_updates) and replies (edit_activity_comments) can be
 * edited, without a time limit (edit_activity_timeout, minutes, 0 = none),
 * and the time limit never applies to admins (edit_activity_admins_unlimited).
 * The tab order of Profile & Group Tabs is in its own option (see
 * buddy_extras_tabs_get_config()).
 *
 * @since 1.0.0
 * @since 1.2.0 Added edit_activity, edit_activity_access, edit_activity_updates,
 *              edit_activity_comments, edit_activity_timeout,
 *              edit_activity_admins_unlimited and tabs.
 * @since 1.5.0 Built from the module registry: each module's switch and
 *              settings (includes/<module>/module.php), and delete_data. The
 *              keys are ordered by the version that added them, so a new
 *              module's keys come after these.
 * @since 2.0.0 Without the settings of Photos and the switch of Slides.
 *
 * @return array<string, bool|int|string>
 */
function buddy_extras_default_settings() {
	return buddy_extras_modules_default_settings();
}

/**
 * Cleans one setting: switches become booleans, the others what their module
 * says (anything else falls back to the default).
 *
 * @since 1.1.0
 * @since 1.5.0 A registered setting's `sanitize` callback cleans it.
 *
 * @param string $key   Setting key (one of buddy_extras_default_settings()).
 * @param mixed  $value Raw value.
 * @return bool|int|string
 */
function buddy_extras_sanitize_setting( $key, $value ) {
	$defaults = buddy_extras_default_settings();
	$default  = $defaults[ $key ] ?? false;
	$owner    = buddy_extras_setting_owner( (string) $key );

	// The setting's own cleaner (Edit Activity's, say).
	if ( null !== $owner && null !== $owner['sanitize'] && is_callable( $owner['sanitize'] ) ) {
		return call_user_func( $owner['sanitize'], $value, $default, $key );
	}

	if ( is_int( $default ) ) {
		return is_scalar( $value ) && is_numeric( $value ) ? (int) $value : $default;
	}

	// A text setting of a module without a cleaner of its own (none of the
	// built-in modules has one).
	if ( is_string( $default ) ) {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $default;
	}

	return (bool) $value;
}

/**
 * The saved settings, completed with the defaults.
 *
 * @since 1.0.0
 *
 * @return array<string, bool|int|string>
 */
function buddy_extras_get_settings() {
	$saved    = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() );
	$saved    = is_array( $saved ) ? $saved : array();
	$settings = array();

	foreach ( buddy_extras_default_settings() as $key => $default ) {
		if ( array_key_exists( $key, $saved ) ) {
			$settings[ $key ] = buddy_extras_sanitize_setting( $key, $saved[ $key ] );
		} else {
			$settings[ $key ] = $default;
		}
	}

	return $settings;
}

/**
 * One setting, from buddy_extras_get_settings().
 *
 * @since 1.1.0
 *
 * @param string $key Setting key.
 * @return bool|int|string|null Null for an unknown key.
 */
function buddy_extras_get_setting( $key ) {
	$settings = buddy_extras_get_settings();

	return $settings[ $key ] ?? null;
}

/**
 * One setting as it is stored, also when the module it belongs to is not
 * there (Buddy Extras Pro is switched off): what the safety layer keeps doing
 * then needs it, such as the words of a reason. A registered setting is
 * cleaned as always.
 *
 * @since 3.0.0
 *
 * @param string $key Setting key.
 * @return mixed Null when nothing is stored.
 */
function buddy_extras_stored_setting( $key ) {
	if ( null !== buddy_extras_setting_owner( $key ) ) {
		return buddy_extras_get_setting( $key );
	}
	$saved = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() );

	return is_array( $saved ) && isset( $saved[ $key ] ) && is_scalar( $saved[ $key ] ) ? $saved[ $key ] : null;
}

/**
 * Whether a module is switched on in the settings.
 *
 * A BUDDYBOSS_WALL_ENABLED / BUDDY_CLASSIC_WALL_ENABLED constant that a site
 * defined, e.g. in wp-config.php, overrides the setting, as it did in
 * BuddyBoss 3.x.
 *
 * @since 1.0.0
 *
 * @param string $module Module id: wall, edit_activity or tabs.
 * @return bool
 */
function buddy_extras_is_module_enabled( $module ) {
	$override = buddy_extras_legacy_module_override( $module );

	if ( null !== $override ) {
		return $override;
	}

	$settings = buddy_extras_get_settings();

	return ! empty( $settings[ $module ] );
}

/**
 * What a module needs that is missing on this site.
 *
 * Every module is stopped by a BuddyBoss 3.x theme; otherwise the module's
 * `requires` callback answers (buddy_extras_register_module()). An unknown
 * module misses nothing (and is never on).
 *
 * @since 1.0.0
 * @since 1.5.0 Asks the module registry.
 *
 * @param string $module Module id.
 * @return string[] Missing requirements, as untranslated keys: buddypress,
 *                  legacy (a template pack other than BuddyPress's Legacy and
 *                  Nouveau is in use), activity, friends,
 *                  buddyboss-theme, buddypress-edit-activity,
 *                  bp-reorder-tabs, and the keys of other modules
 *                  (their `requirement_labels`).
 */
function buddy_extras_module_missing_requirements( $module ) {
	// BuddyBoss 3.x runs its own Wall.
	if ( buddy_extras_buddyboss_theme_active() ) {
		return array( 'buddyboss-theme' );
	}

	$registered = buddy_extras_get_module( (string) $module );

	if ( null === $registered || null === $registered['requires'] || ! is_callable( $registered['requires'] ) ) {
		return array();
	}

	return array_values( array_map( 'strval', (array) call_user_func( $registered['requires'] ) ) );
}

/**
 * What a module that runs on BuddyPress needs and is missing: BuddyPress
 * itself (then only `buddypress`), a template pack it works with (`legacy`:
 * Legacy or Nouveau, only Legacy with Buddy Classic), then each component
 * asked for that is not active, by its id (`activity`, `friends`, ...).
 *
 * For a module's `requires` callback (buddy_extras_register_module()).
 *
 * @since 1.5.0
 *
 * @param string[] $components    BuddyPress components the module needs.
 * @param bool     $template_pack Whether it needs the markup, hooks and AJAX
 *                                actions of BuddyPress's own template packs.
 * @return string[] Missing requirement keys.
 */
function buddy_extras_module_bp_requirements( $components = array(), $template_pack = true ) {
	if ( ! function_exists( 'bp_is_active' ) ) {
		return array( 'buddypress' );
	}

	$missing = array();

	if ( $template_pack && ! buddy_extras_template_pack_supported() ) {
		$missing[] = 'legacy';
	}

	foreach ( (array) $components as $component ) {
		if ( ! bp_is_active( $component ) ) {
			$missing[] = (string) $component;
		}
	}

	return $missing;
}

/**
 * The BuddyPress template pack in use: `legacy`, `nouveau` (BuddyPress's
 * default), or the id of another plugin's pack; an empty string without
 * BuddyPress.
 *
 * @since 1.4.0
 *
 * @return string
 */
function buddy_extras_template_pack() {
	return function_exists( 'bp_get_theme_package_id' ) ? (string) bp_get_theme_package_id() : '';
}

/**
 * Whether the Nouveau template pack is in use. Its activity stream and post
 * form are built in the browser, so a few things are done differently there
 * (see includes/nouveau.php).
 *
 * @since 1.4.0
 *
 * @return bool
 */
function buddy_extras_is_nouveau() {
	return 'nouveau' === buddy_extras_template_pack();
}

/**
 * Whether the Buddy Classic theme, or a child theme of it, is the active
 * theme. Its BuddyPress templates are those of the Legacy template pack.
 *
 * Asked by the theme's folder, because the modules load (bp_include, on
 * plugins_loaded) before a theme has declared anything.
 *
 * @since 1.4.0
 *
 * @return bool
 */
function buddy_extras_buddy_classic_theme_active() {
	return 'buddy-classic' === get_template();
}

/**
 * Whether the Wall and Edit Activity work with the template pack in
 * use: BuddyPress's Legacy and Nouveau packs. With Buddy Classic only Legacy,
 * the pack that theme is built on.
 *
 * @since 1.4.0
 *
 * @return bool
 */
function buddy_extras_template_pack_supported() {
	$pack      = buddy_extras_template_pack();
	$supported = in_array( $pack, array( 'legacy', 'nouveau' ), true );

	if ( 'legacy' !== $pack && buddy_extras_buddy_classic_theme_active() ) {
		$supported = false;
	}

	/**
	 * Filters whether the template pack in use is supported, for a pack that
	 * keeps the markup and hooks of Legacy or Nouveau.
	 *
	 * @since 1.4.0
	 *
	 * @param bool   $supported Whether it is supported.
	 * @param string $pack      The template pack's id.
	 */
	return (bool) apply_filters( 'buddy_extras_template_pack_supported', $supported, $pack );
}

/**
 * Whether a plugin is in the site's (or the network's) active plugins, by
 * the file name of its main file. Used for plugins whose own code loads
 * after this plugin's (their folders sort after it).
 *
 * @since 1.2.0
 * @access private
 *
 * @param string $basename Main file name, e.g. bp-reorder-tabs.php.
 * @return bool
 */
function buddy_extras_plugin_file_active( $basename ) {
	$plugins = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	foreach ( $plugins as $plugin ) {
		if ( is_string( $plugin ) && wp_basename( $plugin ) === $basename ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether the BuddyPress Edit Activity plugin (BuddyBoss,
 * buddypress-edit-activity) is active.
 *
 * While it is, the Edit Activity module stands down (two Edit buttons would
 * show) and its settings tab says to copy its settings and deactivate it.
 *
 * @since 1.2.0
 *
 * @return bool
 */
function buddy_extras_edit_activity_plugin_active() {
	$active = defined( 'BUDDYBOSS_EDIT_ACTIVITY_PLUGIN_VERSION' ) || function_exists( 'buddyboss_edit_activity_init' ) || buddy_extras_plugin_file_active( 'buddypress-edit-activity.php' );

	/**
	 * Filters whether the BuddyPress Edit Activity plugin counts as active.
	 *
	 * @since 1.2.0
	 *
	 * @param bool $active Whether it is active.
	 */
	return (bool) apply_filters( 'buddy_extras_edit_activity_plugin_active', $active );
}

/**
 * Whether the BuddyPress Reorder Tabs plugin (BuddyBoss, bp-reorder-tabs)
 * is active.
 *
 * While it is, the Profile & Group Tabs module stands down (both would set
 * the order) and its settings tab says to copy its settings and deactivate
 * it.
 *
 * @since 1.2.0
 *
 * @return bool
 */
function buddy_extras_reorder_tabs_plugin_active() {
	$active = defined( 'BUDDYBOSS_REORDER_TABS_PLUGIN_VERSION' ) || function_exists( 'buddypress_reorder_tabs_init' ) || buddy_extras_plugin_file_active( 'bp-reorder-tabs.php' );

	/**
	 * Filters whether the BuddyPress Reorder Tabs plugin counts as active.
	 *
	 * @since 1.2.0
	 *
	 * @param bool $active Whether it is active.
	 */
	return (bool) apply_filters( 'buddy_extras_reorder_tabs_plugin_active', $active );
}

/**
 * Whether a module is on and everything it needs is available.
 *
 * Themes call this (behind function_exists()) to decide what to show.
 *
 * @since 1.0.0
 *
 * @param string $module Module id: wall, edit_activity or tabs.
 * @return bool
 */
function buddy_extras_is_module_active( $module ) {
	$active = buddy_extras_is_module_enabled( $module ) && array() === buddy_extras_module_missing_requirements( $module );

	/**
	 * Filters whether a module is active.
	 *
	 * `photos` is no module of this plugin any more: the plugin that runs
	 * Photos (buddy_extras_photos_run_elsewhere()) answers for it here.
	 *
	 * @since 1.0.0
	 *
	 * @param bool   $active Whether the module is on and its requirements are met.
	 * @param string $module Module id: wall, edit_activity or tabs, or photos.
	 */
	return (bool) apply_filters( 'buddy_extras_is_module_active', $active, $module );
}

/**
 * Whether a member is an administrator for the community: has bp_moderate,
 * or is a super admin.
 *
 * @since 1.7.0
 *
 * @param int $user_id Member.
 * @return bool
 */
function buddy_extras_member_is_administrator( $user_id ) {
	$user_id = (int) $user_id;

	return $user_id > 0 && ( user_can( $user_id, 'bp_moderate' ) || is_super_admin( $user_id ) );
}

/**
 * Whether a member may use the active part of a feature: add photos, make a
 * poll, share, follow, save, pin, edit ("Who Can Use What"). Seeing what
 * others made is never limited, so do not ask this before showing something.
 *
 * The option buddy_extras_feature_roles holds the roles per module
 * (array( 'photos' => array( 'author', 'editor' ) )). It counts only while
 * the module feature_roles ("Who Can Use What") is on. A module that is not
 * in it, or has no role chosen, is for everyone. Administrators always may,
 * so a feature for them alone is stored as array( 'administrator' ). Roles
 * that no longer exist do not count; when none of the chosen ones is left,
 * only administrators may. On multisite the option and the roles are those
 * of BuddyPress's main site.
 *
 * Only says who may, not that somebody is logged in or may do it here: the
 * module's own checks stay.
 *
 * The answer, the filter's included, is kept for the rest of the request,
 * until the choice or the member's roles change.
 *
 * @since 1.7.0
 *
 * @param string   $module  Module id.
 * @param int|null $user_id Member; null = the current user.
 * @return bool
 */
function buddy_extras_member_can_use( $module, $user_id = null ) {
	static $answers = array();
	static $basis   = null;

	$module   = (string) $module;
	$user_id  = null === $user_id ? get_current_user_id() : (int) $user_id;
	$can      = buddy_extras_is_module_active( $module );
	$chosen   = array();
	$switched = false;

	if ( buddy_extras_is_module_active( 'feature_roles' ) ) {
		if ( is_multisite() && function_exists( 'bp_get_root_blog_id' ) && (int) bp_get_root_blog_id() !== get_current_blog_id() ) {
			$switched = switch_to_blog( (int) bp_get_root_blog_id() );
		}
		$chosen = get_option( 'buddy_extras_feature_roles', array() );
	}
	if ( $chosen !== $basis ) {
		$answers = array();
		$basis   = $chosen;
	}

	$roles = is_array( $chosen ) && isset( $chosen[ $module ] ) ? array_filter( (array) $chosen[ $module ] ) : array();
	$user  = $roles && $user_id > 0 ? get_userdata( $user_id ) : false;
	$has   = $user ? array_values( (array) $user->roles ) : array();
	$key   = $module . '|' . $user_id . '|' . (int) $can . '|' . implode( ',', $has );

	if ( ! isset( $answers[ $key ] ) ) {
		if ( $can && $roles && ! buddy_extras_member_is_administrator( $user_id ) ) {
			$can = (bool) array_intersect( $roles, $has, array_keys( wp_roles()->roles ) );
		}

		/**
		 * Filters whether a member may use the active part of a feature.
		 * Asked once per feature and member in a request.
		 *
		 * @since 1.7.0
		 *
		 * @param bool   $can     Whether they may.
		 * @param string $module  Module id.
		 * @param int    $user_id Member, 0 for a visitor.
		 */
		$answers[ $key ] = (bool) apply_filters( 'buddy_extras_member_can_use', $can, $module, $user_id );
	}
	if ( $switched ) {
		restore_current_blog();
	}

	return $answers[ $key ];
}

/**
 * The Wall component object, or null when the Wall is not loaded (off, or
 * its requirements are missing).
 *
 * @since 1.0.0
 *
 * @return Buddy_Extras_Wall|null
 */
function buddy_extras_wall() {
	return isset( $GLOBALS['buddy_extras_wall'] ) && $GLOBALS['buddy_extras_wall'] instanceof Buddy_Extras_Wall ? $GLOBALS['buddy_extras_wall'] : null;
}

/**
 * The Photos component of the plugin that runs Photos, or null. Themes ask
 * for it to find out whether photos are on.
 *
 * @since 1.0.0
 * @since 1.6.0 Another plugin's component.
 * @since 2.0.0 Only that.
 *
 * @return object|null
 */
function buddy_extras_photos() {
	if ( true !== buddy_extras_photos_elsewhere_answer() ) {
		return null;
	}

	/**
	 * Filters the Photos component while another plugin runs Photos.
	 *
	 * @since 1.6.0
	 *
	 * @param object|null $component The component, null while photos are off.
	 */
	$component = apply_filters( 'buddy_extras_photos_component', null );

	return is_object( $component ) ? $component : null;
}

/**
 * Whether the active theme prints the plugin's markup itself.
 *
 * Buddy Classic declares add_theme_support( 'buddy-extras' ): its
 * templates show the Like buttons in their own places, and its JavaScript reads the Wall's JSON like responses.
 * With other themes the plugin adds its own markup through BuddyPress hooks.
 * Buddy Classic before 1.3.0 declares the plugin's former name,
 * 'buddy-classic-extras', which counts too.
 *
 * @since 1.0.0
 * @since 1.3.0 Also the former name's theme support.
 *
 * @return bool
 */
function buddy_extras_theme_integration() {
	return current_theme_supports( 'buddy-extras' ) || current_theme_supports( 'buddy-classic-extras' );
}

/**
 * Id of the activity item in the current activity loop, or 0 outside the loop.
 *
 * @since 1.0.0
 *
 * @return int
 */
function buddy_extras_get_loop_activity_id() {
	global $activities_template;

	if ( ! isset( $activities_template->current_activity, $activities_template->activities ) ) {
		return 0;
	}

	$current = $activities_template->activities[ $activities_template->current_activity ] ?? null;

	return isset( $current->id ) ? (int) $current->id : 0;
}

/**
 * Whether the current user is a site administrator (can manage options).
 *
 * @since 1.0.0
 *
 * @return bool
 */
function buddy_extras_current_user_is_admin() {
	return is_user_logged_in() && ( current_user_can( 'manage_options' ) || is_super_admin() );
}

/**
 * The HTML the plugin prints: what a post may hold, and the parts of its
 * interface (buttons, form fields, small SVG icons) with their ARIA, data-*
 * and state attributes. Printed as wp_kses( $html, buddy_extras_allowed_html() ),
 * escaped at the moment it is printed.
 *
 * @since 4.0.0
 *
 * @return array<string, array<string, bool>>
 */
function buddy_extras_allowed_html() {
	static $base = null;
	if ( null !== $base ) {
		/** This filter is documented below. */
		return (array) apply_filters( 'buddy_extras_allowed_html', $base );
	}

	$common = array(
		'class'    => true,
		'id'       => true,
		'style'    => true,
		'title'    => true,
		'role'     => true,
		'hidden'   => true,
		'tabindex' => true,
		'lang'     => true,
		'dir'      => true,
		'data-*'   => true,
	);
	foreach ( array( 'activedescendant', 'atomic', 'autocomplete', 'busy', 'checked', 'controls', 'current', 'describedby', 'description', 'details', 'disabled', 'errormessage', 'expanded', 'haspopup', 'hidden', 'invalid', 'keyshortcuts', 'label', 'labelledby', 'level', 'live', 'modal', 'multiline', 'multiselectable', 'orientation', 'owns', 'placeholder', 'posinset', 'pressed', 'readonly', 'relevant', 'required', 'roledescription', 'selected', 'setsize', 'sort', 'valuemax', 'valuemin', 'valuenow', 'valuetext' ) as $aria ) {
		$common[ 'aria-' . $aria ] = true;
	}

	$fields = array(
		'name'         => true,
		'value'        => true,
		'disabled'     => true,
		'form'         => true,
		'autocomplete' => true,
		'required'     => true,
		'readonly'     => true,
		'placeholder'  => true,
		'maxlength'    => true,
		'minlength'    => true,
		'size'         => true,
		'autofocus'    => true,
		'inputmode'    => true,
		'spellcheck'   => true,
	);
	$svg    = array(
		'xmlns'               => true,
		'viewbox'             => true,
		'width'               => true,
		'height'              => true,
		'fill'                => true,
		'fill-rule'           => true,
		'clip-rule'           => true,
		'stroke'              => true,
		'stroke-width'        => true,
		'stroke-linecap'      => true,
		'stroke-linejoin'     => true,
		'focusable'           => true,
		'preserveaspectratio' => true,
		'd'                   => true,
		'cx'                  => true,
		'cy'                  => true,
		'r'                   => true,
		'x'                   => true,
		'y'                   => true,
		'x1'                  => true,
		'x2'                  => true,
		'y1'                  => true,
		'y2'                  => true,
		'rx'                  => true,
		'ry'                  => true,
		'points'              => true,
		'transform'           => true,
		'opacity'             => true,
		'href'                => true,
	);

	$extra = array(
		'button'   => $fields + array(
			'type'          => true,
			'formaction'    => true,
			'popovertarget' => true,
		),
		'input'    => $fields + array(
			'type'     => true,
			'checked'  => true,
			'min'      => true,
			'max'      => true,
			'step'     => true,
			'pattern'  => true,
			'list'     => true,
			'accept'   => true,
			'multiple' => true,
		),
		'select'   => $fields + array( 'multiple' => true ),
		'option'   => array(
			'value'    => true,
			'selected' => true,
			'disabled' => true,
			'label'    => true,
		),
		'optgroup' => array(
			'label'    => true,
			'disabled' => true,
		),
		'textarea' => $fields + array(
			'rows' => true,
			'cols' => true,
			'wrap' => true,
		),
		'label'    => array( 'for' => true ),
		'form'     => array(
			'action'     => true,
			'method'     => true,
			'novalidate' => true,
			'enctype'    => true,
			'name'       => true,
			'target'     => true,
		),
		'fieldset' => array(
			'disabled' => true,
			'name'     => true,
		),
		'legend'   => array(),
		'output'   => array(
			'for'  => true,
			'name' => true,
		),
		'progress' => array(
			'value' => true,
			'max'   => true,
		),
		'meter'    => array(
			'value' => true,
			'min'   => true,
			'max'   => true,
		),
		'details'  => array( 'open' => true ),
		'summary'  => array(),
		'dialog'   => array( 'open' => true ),
		'time'     => array( 'datetime' => true ),
		'svg'      => $svg,
		'g'        => $svg,
		'path'     => $svg,
		'circle'   => $svg,
		'rect'     => $svg,
		'line'     => $svg,
		'polyline' => $svg,
		'polygon'  => $svg,
		'use'      => $svg,
		'img'      => array(
			'srcset'         => true,
			'sizes'          => true,
			'loading'        => true,
			'decoding'       => true,
			'fetchpriority'  => true,
			'referrerpolicy' => true,
			'crossorigin'    => true,
		),
	);

	$allowed = wp_kses_allowed_html( 'post' );
	foreach ( $extra as $tag => $attributes ) {
		$allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? array(), $attributes );
	}
	foreach ( $allowed as $tag => $attributes ) {
		$allowed[ $tag ] = array_merge( is_array( $attributes ) ? $attributes : array(), $common );
	}

	/**
	 * Filters the HTML the plugin keeps when it prints its interface, for a
	 * plugin whose part of it (an entry action, a post-form tool) needs more.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, array<string, bool>> $allowed Tags and their attributes.
	 */
	$base = $allowed;

	return (array) apply_filters( 'buddy_extras_allowed_html', $base );
}
