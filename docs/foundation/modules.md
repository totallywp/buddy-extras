# Foundation layer 1: the module registry

> Since 2.0.0 Photos is the plugin MediaKit. Where this page names a file,
> function or test of Photos, look for it there. What CommunityKit still does
> about photos is in [photos-elsewhere.md](../features/photos-elsewhere.md).

Developer notes for `includes/core/modules/` (contract:
[`docs/foundation.md`](../foundation.md), section 1). A module is one
`communitykit_register_module()` call plus its own files. The built-in modules
(Wall, Edit Activity, Profile & Group Tabs; until 2.0.0 also Photos, now the
plugin MediaKit, and Slides, now in the Buddy Classic theme) are
registered this way, each from its own folder (`includes/<module>/module.php`),
and everything a site owner or a theme can see is unchanged.

## Files

| File | What |
| --- | --- |
| `includes/core/modules/registry.php` | The API, the built-ins' boot, the defaults builder, the load runners, the uninstall list. Uses nothing of the plugin's but its own folder and translates nothing, so `functions.php` (at file load) and `uninstall.php` (without the plugin) can load it. |
| `includes/core/modules/class-communitykit-module-registry.php` | The registry's state (static properties). Not API. |
| `includes/core/modules/load.php` | Requires `registry.php` (already loaded by `functions.php`). |
| `includes/{wall,edit-activity,tabs}/module.php` | The built-in modules' registrations. Only callables: nothing runs when the file loads but the registration. |

## API

- `communitykit_register_module( string $id, array $args ): bool`
- `communitykit_get_module( $id ): array|null`: the normalised registration (every argument present, plus `id` and `builtin`).
- `communitykit_registered_modules(): array`: id => registration, in registration order (the built-ins first).
- `communitykit_unregister_module( $id ): bool`: not for the built-ins. For tests, and a plugin that must take its module back.
- Action `communitykit_register_modules`: fired once, on `plugins_loaded` priority 1.
- Helpers for modules and for the settings page: `communitykit_module_bp_requirements( $components = array(), $template_pack = true )` (the BuddyPress part of a `requires` callback: `buddypress` alone without BuddyPress, else `legacy` for an unsupported template pack, then each missing component), `communitykit_module_label( $id )`, `communitykit_module_description( $id )`, `communitykit_setting_owner( $key )`, `communitykit_modules_with_tabs()`, `communitykit_modules_in_load_order()`, `communitykit_uninstall_options()`, and `CommunityKit_Settings::render_module_status( $id )` (public now: the title a module's page starts with, with its description, a link to its switch and why it does not run when it does not; a status card until 1.6.0).

The functions of 1.4.0 keep their signatures, filters and results and read the
registry: `communitykit_modules()`, `communitykit_default_settings()`,
`communitykit_sanitize_setting()`, `communitykit_is_module_enabled()`,
`communitykit_module_missing_requirements()`, `communitykit_is_module_active()`,
`CommunityKit_Settings::tabs()`, `tab_module()`, `tab_keys()`.
They are still defined when `functions.php` loads, as before (the Buddy
Classic theme calls them behind `function_exists()`).

### Arguments

| Argument | Type | Default | What |
| --- | --- | --- | --- |
| `label` | callable | none | Returns the translated name. Called from `init` on, never before. |
| `description` | callable | none | Returns the translated description, as long as it needs to be: under the title of the module's page, and on Features without a `summary`. |
| `summary` | callable | the description | 1.6.0. Returns one short translated sentence for the module's row on Features. |
| `group` | string | `'more'` | 1.6.0. Where the module stands on Features and in the menu: `posting`, `stream`, `members`, `safety` (1.7.0), `site`. Anything else, or nothing, is the last group, "More" (modules of other plugins). |
| `group_order` | int | `100` | 1.6.0. Order in the group (then registration order). The plugin's own count 10, 20, 30. |
| `note` | callable( `bool $enabled` ) | none | 1.6.0. Returns a translated note for the row on Features, or `''`: something the owner should know there, also while the module is off. |
| `off_note` | callable( `bool $enabled` ) | none | 1.7.0. Like `note`, for a note that shows only while the switch stands off, also before the page is saved (the stylesheet hides it, no script): what goes on without the module. Reporting and Moderation says there how many members are still suspended. |
| `requirement_notes` | array | `array()` | 1.6.0. Requirement key => callable( `bool $enabled` ) returning the whole note for the row on Features when only that requirement is missing, in place of "Needs %s. Until then it stays off." |
| `default` | bool | `false` | On for a new site. **Only the five built-in modules may be `true`**; any other module asking for `true` gets `false` and a `_doing_it_wrong()` notice ("New modules are off by default and on update", `AGENTS.md`). |
| `experimental` | bool | `false` | Features and the module's page show an "Experimental" mark after the name. |
| `edition` | string | `''` | 3.0.0. `'free'` for the modules of this plugin, `'pro'` for those of CommunityKit Pro: the mark after the name on Features and in the heading of the module's page, before "Experimental" (Pro's also in the menu). Leave it out in any other plugin: no mark. Any other value counts as none. |
| `since` | string | `''` | Plugin version that added the module; orders its switch among the stored settings (below). Leave it out for a module from another plugin: its keys then go after all the plugin's. |
| `requires` | callable | none | Returns the missing requirement keys (`string[]`). The BuddyBoss 3.x check (`buddyboss-theme`) is applied to every module before it, by `communitykit_module_missing_requirements()`. Without it a module misses nothing. |
| `requirement_labels` | array | `array()` | Requirement key => callable returning the translated text ("Needs %s."), for keys of the module's own. The 1.4.0 keys keep their texts in `CommunityKit_Settings::requirement_label()`. |
| `settings` | array | `array()` | Key => `array( 'default' => bool\|int\|string, 'sanitize' => callable( $value, $default, $key )\|null, 'since' => version )`. Keys live in `communitykit_settings`, are saved by the module's page, and must not be taken. Without `sanitize`: a bool default makes a switch, an int default a number (anything else falls back to the default), a string default goes through `sanitize_text_field()` (new; no 1.4.0 setting relies on it). A setting's `since` defaults to the module's. |
| `tab` | array\|null | `null` | `array( 'id' => 'kebab-id', 'label' => callable (default: the module's label), 'render' => callable( $module_id ), 'order' => int (default 100) )`. The tab id must be free and not `general`, `tools` or `updates`. Since 1.6.0 the page has a menu in place of tabs: it lists a module with a `tab` while its switch is on (under its `group`), and `?tab=` of a module that is off opens Features at its row. `order` still gives the order of `CommunityKit_Settings::tabs()`. Built-ins: Wall 10, Profile & Group Tabs 40, Edit Activity 50. |
| `load` | callable | none | Runs on `bp_include` (so only with BuddyPress), with `bool $active`. Load what must exist while the module is off (functions the settings page uses, data cleanup), and hook behaviour only when `$active`. |
| `load_always` | callable | none | Runs with or without BuddyPress: for the built-ins while the plugin loads (inside `CommunityKit_Plugin::init()`; none uses it since 2.0.0); for a module registered on the action, right after the action. |
| `load_order` | int | `100` | Order of `load` and `load_always` among the modules (then registration order). Built-ins: Profile & Group Tabs 10, Edit Activity 20, Wall 30. |
| `tables` | callable | none | Returns `dbDelta()` SQL. **Stored only**: nothing creates the tables yet. Creating them is a migration step (`CommunityKit_Migration`), which the relations layer owns in the foundation release. |
| `options` | string[] | `array()` | Option names the plugin's uninstall removes when the site ticked "Delete these settings". |
| `capabilities` | string[] | `array()` | Stored only, for later layers (nothing maps or grants them yet). |
| `exporters`, `erasers` | array | `array()` | Key => an exporter or eraser in WordPress's format; added to `wp_privacy_personal_data_exporters` / `_erasers` while the module is registered. Photos keeps registering its own in `photos-personal-data.php`. |

`communitykit_register_module()` returns `false` (with a `_doing_it_wrong()`
notice, untranslated because it may run before `init`) for an id that is not
lowercase letters, digits and underscores starting with a letter, an id
already registered or used as a setting key, a setting key already taken or
equal to the id, a setting without a scalar default, a tab id in use, or a
`label`, `description`, `requires`, `load`, `load_always`, `tables`, tab
`render` or `sanitize` that is not callable (checked by syntax only, because
the built-ins point at `CommunityKit_Settings` before it is loaded).

## Example: a new module

```php
<?php
// includes/bookmarks/module.php (a module of this plugin), or in another
// plugin: the same call inside add_action( 'communitykit_register_modules', ... ).

defined( 'ABSPATH' ) || exit;

communitykit_register_module(
	'bookmarks',
	array(
		'label'              => function () {
			return __( 'Bookmarks', 'communitykit-for-buddypress' );
		},
		'description'        => function () {
			return __( 'Members keep posts to read later, on a Bookmarks tab of their profile.', 'communitykit-for-buddypress' );
		},
		'experimental'       => true,
		'since'              => '1.6.0',
		'requires'           => function () {
			return communitykit_module_bp_requirements( array( 'activity' ) );
		},
		'settings'           => array(
			'bookmarks_limit' => array(
				'default'  => 100,
				'sanitize' => function ( $value, $default ) {
					$number = is_scalar( $value ) && is_numeric( $value ) ? (int) $value : 0;
					return $number >= 1 ? min( 1000, $number ) : (int) $default;
				},
			),
			'bookmarks_public' => array( 'default' => false ),
		),
		'tab'                => array(
			'id'     => 'bookmarks',
			'order'  => 60,
			'render' => 'communitykit_bookmarks_render_tab',
		),
		'load'               => function ( $active ) {
			// Loaded always: the cleanup when a post is deleted.
			require_once COMMUNITYKIT_DIR . 'includes/bookmarks/bookmarks-data.php';
			if ( $active ) {
				require_once COMMUNITYKIT_DIR . 'includes/bookmarks/bookmarks-functions.php';
				communitykit_bookmarks_setup();
			}
		},
		'options'            => array( 'communitykit_bookmarks_db_version' ),
		'exporters'          => array(
			'communitykit-bookmarks' => array(
				'exporter_friendly_name' => 'CommunityKit Bookmarks',
				'callback'               => 'communitykit_bookmarks_export',
			),
		),
	)
);

/**
 * The Bookmarks page of the settings.
 *
 * @param string $module Module id.
 */
function communitykit_bookmarks_render_tab( $module ) {
	$settings = communitykit_get_settings();
	echo '<div class="communitykit-admin-stack">';
	CommunityKit_Settings::render_module_status( $module );
	echo '<form class="communitykit-admin-main" action="options.php" method="post">';
	settings_fields( CommunityKit_Settings::GROUP );
	// The tab's id: the sanitiser then saves only this page's settings.
	printf( '<input type="hidden" name="%s" value="bookmarks" />', esc_attr( COMMUNITYKIT_SETTINGS_OPTION . '[_tab]' ) );
	// ... the fields: name="communitykit_settings[bookmarks_limit]" etc.
	submit_button();
	echo '</form></div>';
}
```

A module inside this plugin needs nothing else: `communitykit_modules_boot()`
requires the built-in `module.php` files in their order, then every
other `includes/*/module.php` in folder order (also in `uninstall.php`).
Features then shows the switch (off) and the "Experimental" mark; once it
is switched on, the row has a link "Settings" and the menu an entry, both
under "More" unless the module names a `group`; saving Features saves
`bookmarks`, saving the module's page saves `bookmarks_limit` and `bookmarks_public` and nothing
else; deleting the plugin with "Delete these settings" ticked
removes `communitykit_bookmarks_db_version`.

## How it works, and the decisions

**When modules register.** `functions.php` defines `COMMUNITYKIT_PHOTOS_SLUG`
from the "Photos slug" setting while it loads, which is before
`CommunityKit_Plugin::init()` loads `includes/core/`, and long before
`plugins_loaded`. So `functions.php` requires `registry.php` itself, and the
built-in modules are registered by the registry's first read (or by the first
registration, so they always come first): `communitykit_modules_boot()`
requires their `module.php` files. The contract asks for the action "on
`plugins_loaded` priority 1 at the latest and before the first read"; both
cannot hold, because the first read is at this plugin's file load, when the
plugins that sort after it are not loaded and could not have hooked in yet.
The decision: the built-ins register on the first read; the action fires once
on `plugins_loaded` priority 1 for everyone else, so every active plugin's
main file has had the chance to hook it, and BuddyPress has not loaded its
components yet. Reads before that (only the Photos slug) see the built-ins,
which is all there was before. A plugin may also call
`communitykit_register_module()` directly from its main file. A module
registered after `plugins_loaded` priority 1 misses its `load_always`; after
`bp_include`, its `load`.

**Nothing translates before `init`.** Labels, descriptions, tab labels and
requirement labels are callables, called only by `communitykit_modules()`, the
settings page and the like. Developer notices are English, untranslated.

**Order of the stored settings.** `communitykit_default_settings()` lists the
keys ordered by the version that added them (`since`), then by registration
(a module's switch, then its settings; the settings of no module,
`delete_data`, after the modules of the same version). That is how
`communitykit_settings` grew (1.0.0: `wall`, `photos`, `slides`, `delete_data`;
1.1.0: `photos_*`; 1.2.0: `edit_activity`, `edit_activity_*`, `tabs`), so the
1.4.0 order is kept exactly without a hard-coded list, and a new module's
keys come after. The keys of Photos and the switch `slides` are no module's
since 2.0.0: `communitykit_kept_setting_keys()` names them, every save and the
uninstall keep them as stored, and no module can take one.
`CommunityKit_Settings::sanitize()` iterates this order, so
the stored option's order stays too. The defaults are cached until the next
registration or unregistration.

**Which page saves which key.** `tab_keys()` used to pick the Photos and Edit
Activity settings by their prefixes `photos_` and `edit_activity_`. It now
asks who registered the setting (`communitykit_setting_owner()`); same
result for the built-ins, and a new module's settings need no prefix rule.
Features (id `general`) saves every module switch (registration order) and the settings of
no module.

**Loading.** `CommunityKit_Plugin::load_buddypress_modules()` keeps, before the
modules, the Photos data layer (`photos-common.php`, the photo and album
classes, `photos-data.php`, `photos-files.php`, `photos-personal-data.php`,
`photos-privacy.php`, `photos-uploads.php`): it is loaded whether or not
Photos is on, and must be in place before any module hooks in, as before.
Then each module's `load` in `load_order` (Profile & Group Tabs, Edit Activity,
the Wall, Photos), then `nouveau.php`, then `former-names.php`. Profile & Group
Tabs and Edit Activity now require their function files inside their own
`load`, just before their setup; those files hook nothing when they load,
so the hooks are added in the same order as before. What Photos needs
without BuddyPress (the photos page's rewrite rules, its rules for WordPress's
own lists) was `load_always` too until 1.6.0; now
`CommunityKit_Plugin::load_photos_base()` loads it on `plugins_loaded`
priority 1, once it is known that no other plugin runs Photos
([photos-elsewhere.md](../features/photos-elsewhere.md)).

**Requirements.** `communitykit_module_missing_requirements()` answers
`buddyboss-theme` for every module while a BuddyBoss 3.x theme is active
(as before), else calls the module's `requires`. An unknown module id now
misses nothing (before: whatever a generic BuddyPress module would miss); it
was never on, and still is not (it has no switch).

**Settings page.** Written for 1.5.0, when the page had tabs; since 1.6.0 it has
a menu (`CommunityKit_Settings::menu()`), a module's page starts with a title in
place of a status card, and a module that is off has no page (see the `tab`
argument above). `tabs()`, `tab_module()`, `tab_keys()`, the descriptions,
the tab rendering and the "%s tab" links read the registry; General (now Features) and Tools
stay the settings class's own. The built-in tabs' `render` callbacks are the
settings class's `render_*_tab()` methods, now public (their markup did not
move). The "off" note of a module's status card spoke of "these settings"
when the module has settings or options (Photos, Edit Activity, Profile &
Group Tabs), and said "Switch it on" plainly otherwise (the Wall). The Wall's description asks
`CommunityKit_Settings::wall_says_like()` (now public).

**Uninstall.** `uninstall.php` requires `registry.php` and deletes
`communitykit_uninstall_options()`: the core options (`communitykit_settings`,
`communitykit_db_version`, `communitykit_migration_log`,
`communitykit_old_plugins_copied`, `communitykit_last_release`), then each
module's (Profile & Group Tabs: `communitykit_tabs`, `communitykit_tabs_seen`). The
options of Photos and `communitykit_migrated_slide_ids` are not on it since
2.0.0: they are never deleted. The plugin is not loaded there, so only the
built-ins (and whatever registered in that request) count: another plugin's module
should clean up after itself in its own uninstall.

## Proof that nothing changed

- (1.5.0.) A snapshot of every settings tab (`general`, `wall`, `photos`, `slides`,
  `tabs`, `edit-activity`, `tools`) as the admin, in `classic`, `legacy` and
  `nouveau` mode, nonces and times normalised, and of
  `communitykit_default_settings()`, `communitykit_modules()`, the
  requirements, the tabs and their keys and a set of sanitised values, is
  byte-identical before and after (script and files in the orchestrator's
  reports folder, `core-modules-snapshot.sh`).
- `tests/integration/core/test-modules.php` pins the 1.4.0 results and tests a
  module from elsewhere; `tests/e2e/specs/core-modules.spec.js` tests one on
  the settings page.

## For the integration pass

- `AGENTS.md`, "Fixed decisions", Settings: "a new setting must be added to its
  tab's keys too" becomes "a new setting is registered in its module's
  `settings` (`communitykit_register_module()`, `docs/foundation/modules.md`);
  the module's tab saves it". Layout table: add `includes/core/modules/` and
  the `module.php` of each module folder.
- New string: `Experimental` (the mark on Features, then called General). No other new string.
- No changelog line: nothing a site owner sees changes.
- `uninstall.php`: other layers' options go into their module's `options`, or,
  for options of no module, into `communitykit_core_options()` in
  `registry.php`.
- Other layers: `communitykit_is_module_active( $module )` for the
  notifications layer's "the event's module is active" check;
  `module` arguments of the UI layer can be validated with
  `communitykit_get_module()`.
