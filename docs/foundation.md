# Foundation: the shared layers

> Since 2.0.0 Photos is the plugin MediaKit. Where this page names a file,
> function or test of Photos, look for it there. What CommunityKit still does
> about photos is in [photos-elsewhere.md](features/photos-elsewhere.md).
> Slides is the Buddy Classic theme's since the same release. The built-in
> modules are now three: Wall, Edit Activity, Profile & Group Tabs.

Developer notes. CommunityKit is growing from five modules to the seventeen
of [`ROADMAP.md`](ROADMAP.md). Before any of the new features is built, the
things nearly all of them need are built once, in `includes/core/`, and the
existing modules (Wall, Photos, Slides, Edit Activity, Profile & Group Tabs)
are moved onto them. This file is the contract between the five layers; each
layer's own notes are in `docs/foundation/<layer>.md`, with complete
examples. The five layers are built and merged (`FND-01` to `FND-05` in
`ROADMAP.md`); this file describes them as they are, and a new module is
built on them (see "Adding a module" in `AGENTS.md`). A sixth, Safety, came with
1.7.0 (section 6).

**The rule for the foundation release: nothing changes for a site.** Same
settings, same stored data, same markup, same texts, same behaviour with
Buddy Classic and with any other theme, in both template packs. The existing
test suites are the proof, and they must pass unchanged (a test may only be
edited when it asserted an implementation detail the contract replaces, and
the commit says so).

Everything in `AGENTS.md` still applies: prefixes (`communitykit_`,
`CommunityKit_`, `COMMUNITYKIT_`), stored names never renamed (the `communitykit_`
ones stay), new stored names start with `communitykit_`, PHP 7.4+, WordPress
6.4+, BuddyPress 12+, both template packs, any theme, multisite, data kept on
deactivation, `composer check` clean with an empty PHPStan baseline. New code
is `@since 1.5.0`.

## Layout

| Path | Layer | What it is |
| --- | --- | --- |
| `includes/core/load.php` | | Requires the `load.php` files of the layers below. Required first thing in `CommunityKit_Plugin::init()`, so before the settings page, the migration and the modules. This runs before BuddyPress is loaded: hook what needs BuddyPress on `bp_include` or later. The registry itself is required earlier, by `includes/functions.php` (see section 1). |
| `includes/<module>/module.php` | 1 | One module's registration. The registry loads every such file; only callables in it (it is also loaded by `uninstall.php`, without the plugin). |
| `includes/core/modules/` | 1. Module registry | What a module is: its switch, requirements, settings, settings page, loader, tables, options, capabilities, personal-data handlers. |
| `includes/core/relations/` | 2. Relations | Two tables: member-to-member (follow, block, mute) and member-to-content (like, reaction, bookmark, pin, vote). |
| `includes/core/visibility/` | 3. Visibility | Who may see or interact with what: audience levels and the block/mute/moderation gates, as PHP checks and as SQL. |
| `includes/core/notifications/` | 4. Notifications | Modules register events; one place decides whether, how and to whom an event is delivered. |
| `includes/core/ui/` | 5. Interface layer | Buttons on activity entries and tools in the post form, registered once and printed correctly in Legacy, Nouveau and Buddy Classic. |
| `includes/core/safety/` | 6. Safety (1.7.0) | Warnings, suspensions, the moderation log, and the gate that keeps a suspended member from taking part. |
| `includes/core/stored-data/` | 7. Stored data (3.0.0) | Export, erasure and cleanup of what the modules of CommunityKit Pro stored about members, with and without Pro ([`foundation/stored-data.md`](foundation/stored-data.md)). |
| `tests/integration/core/test-*.php` | | Integration tests of the layers; `tests/integration/run.sh` runs every file there. |
| `tests/integration/features/test-*.php` | | Integration tests of the feature modules; `run.sh` runs every file there after the core tests. |
| `tests/e2e/specs/core-*.spec.js` | | End-to-end tests of the layers; the desktop and phone projects pick up `core-*.spec.js` and `feature-*.spec.js`. |

A layer or module may call another layer's **public functions listed below**
(and in the layer's notes) and nothing else of it. The layers were built in
parallel, so their calls into each other are guarded with `function_exists()`;
the guards stay, and the wiring is done (the notifications service calls the
visibility gates, the visibility layer reads blocks and mutes through the
Relations API, the registry's `communitykit_is_module_active()` answers the
other layers' `module` arguments).

## 1. Module registry (`includes/core/modules/`)

Today the module list, defaults, requirements, loader, settings tabs, the
tab's keys and the uninstall list are hard-coded in seven places
(`communitykit_modules()`, `communitykit_default_settings()`,
`communitykit_sanitize_setting()`, `communitykit_module_missing_requirements()`,
`CommunityKit_Plugin::load_buddypress_modules()`, `CommunityKit_Settings::tabs()`
/ `tab_module()` / `tab_keys()` / the `render_*_tab()` switch, `uninstall.php`).
After this layer, adding a module is one registration and its own files.

Public API:

- `communitykit_register_module( string $id, array $args ): bool` with
  - `label` (callable returning the translated name; called from `init` on),
  - `description` (callable, for the module's settings page; Features shows the shorter `summary`),
  - `default` (bool: on for a new site; a new module is always `false`),
  - `experimental` (bool: shown with an "Experimental" mark, default `false`),
  - `requires` (callable returning the missing requirement keys, the same
    untranslated keys as today: `buddypress`, `legacy`, `activity`, `friends`,
    `buddyboss-theme`, `buddyboss-media`, `buddypress-edit-activity`,
    `bp-reorder-tabs`; a module may add keys with a label through
    `requirement_labels`),
  - `settings` (key => `array( 'default' => ..., 'sanitize' => callable|null )`;
    keys live in the one option `communitykit_settings`, as today),
  - `tab` (`array( 'id' =>, 'label' => callable, 'render' => callable, 'order' => int )`
    or null for a module without its own settings page; the key is still `tab`),
  - `load` (callable run when BuddyPress modules load, on `bp_include`; receives
    whether the module is active) and `load_always` (callable run whether or
    not BuddyPress is there: at plugin load for the built-ins, of which none
    uses it since 2.0.0; right after the `communitykit_register_modules`
    action for the others),
  - `load_order` (int, default 100: the order of `load` and `load_always`
    among the modules; the built-ins keep 1.4.0's sequence: Tabs 10, Edit
    Activity 20, Wall 30),
  - `since` (the version that added the module or a setting: orders the keys
    of `communitykit_settings`, so 1.4.0's keep their places and new ones come
    last),
  - `tables` (callable returning dbDelta SQL; **declared, not created**: the
    module creates its tables itself, and the plugin's uninstall drops them
    when the site ticked `delete_data`. Only names holding `communitykit_` are
    dropped, and the callable must work with nothing loaded but `$wpdb` and the
    module's `module.php`), `options` (option names the plugin's uninstall
    removes when the site ticked `delete_data`), `capabilities`, `exporters`
    / `erasers` (personal data, in WordPress's format; added to WordPress's
    lists by the registry).
- `communitykit_get_module( $id )`, `communitykit_registered_modules()`,
  `communitykit_unregister_module( $id )` (not for the built-ins),
  `communitykit_module_label( $id )`.
- For uninstall: `communitykit_core_options()` (options of no module),
  `communitykit_uninstall_options()`, `communitykit_core_network_options()`
  (the relations layer's network options), `communitykit_module_tables()`
  and `communitykit_tables_in_sql( $sql )`.
- The existing functions stay, with the same signatures and results, and read
  the registry: `communitykit_modules()`, `communitykit_default_settings()`,
  `communitykit_sanitize_setting()`, `communitykit_is_module_enabled()`,
  `communitykit_module_missing_requirements()`, `communitykit_is_module_active()`.
- Loading: `includes/functions.php` requires `includes/core/modules/registry.php`
  when the plugin loads, because the first read of the settings happens then
  (`COMMUNITYKIT_PHOTOS_SLUG`). The built-in modules, and every other
  `includes/*/module.php`, register on the registry's first read (or first
  registration), so they always come first. Action
  `communitykit_register_modules` fires once, on `plugins_loaded` priority 1,
  for other plugins; a plugin hooking it later than that misses it.
- A module other than the built-ins that asks for `default => true` is
  registered off, with a `_doing_it_wrong()` notice (developer notices are
  English: they may fire before `init`).

The five existing modules register themselves; their order, labels, defaults,
tab order and every rendered pixel of the settings page stay as they are.
`uninstall.php` cannot rely on the plugin being loaded: it requires the
registry (which loads every `module.php`) and the relations schema class
itself. It never deletes members' posts, likes (BuddyPress favorites), photos,
Photos' tables or slides. With `delete_data` ticked it removes the options of `communitykit_uninstall_options()`, the network options of
`communitykit_core_network_options()`, the notification preferences (user
meta `communitykit_notify_%`), and drops the two relation tables and the
tables of `communitykit_module_tables()`.

Out of scope here (later roadmap items): the setup wizard, diagnostics page,
import/export of settings.

## 2. Relations (`includes/core/relations/`)

Two tables, created by a migration step (`CommunityKit_Migration::DB_VERSION`
goes from 5 to 6; **this layer is the only one that raises it**):

- `{prefix}communitykit_member_relations`: `id`, `user_id` (who), `target_id`
  (whom), `type` (varchar 20: `follow`, `block`, `mute`, later more),
  `date_recorded`. Unique (`user_id`, `target_id`, `type`); keys for "who
  follows X" and "whom does X follow".
- `{prefix}communitykit_content_relations`: `id`, `user_id`, `object_type`
  (varchar 20: `activity`, `activity_comment`, later `topic`, `reply`,
  `photo`, `message`), `object_id`, `type` (varchar 20: `like`, `reaction`,
  `bookmark`, `pin`, `vote`), `value` (varchar 64, e.g. the emoji or the poll
  option; `''` when unused), `date_recorded`. Unique (`user_id`, `object_type`,
  `object_id`, `type`, `value`): a key cannot depend on how a type is
  registered, so for a single-valued type the API keeps the one row; keys for
  counts per object and lists per member.

The tables use BuddyPress's prefix (`bp_core_get_table_prefix()`, the
network's base prefix on multisite: activity and members are network-wide),
so deleting a site never touches them. The schema flag and the likes backfill
state are network options (`communitykit_relations_schema`,
`communitykit_likes_backfill_cursor`, `communitykit_likes_backfill_done`).
The tables stay on deactivation; with `delete_data` the uninstall drops them.

Public API (all cached through `wp_cache_*`, all SQL prepared):

- `communitykit_register_relation_type( $kind, $type, $args )` (`$kind` is
  `member` or `content`; `multiple` => several values per member and object),
  `communitykit_get_relation_type()`. The layer registers `like`; the
  visibility layer registers `block` and `mute`; a feature registers its own.
- `communitykit_member_relation_add( $user_id, $target_id, $type )`, `_remove()`,
  `_exists()`, `communitykit_member_relation_ids( $user_id, $type, $direction = 'to'|'from', $args )`,
  `communitykit_member_relation_count()`.
- `communitykit_content_relation_set( $user_id, $object_type, $object_id, $type, $value = '' )`,
  `_remove()`, `_get()`, `communitykit_content_relation_counts( $object_type, $object_id, $type )`
  (per value), `communitykit_content_relation_users()`,
  `communitykit_content_relation_objects( $user_id, $object_type, $type, $args )`.
  `communitykit_content_relation_top_objects( $object_type, $type, $args )`
  (most-related objects in a time window).
- Batch priming for a page (no query per entry in the loop):
  `communitykit_content_relations_prime( $object_type, $object_ids, $user_id )`,
  `communitykit_member_relations_prime( $user_id, $member_ids, $types )`.
- Vetoes before a change: filters `communitykit_member_relation_allowed` and
  `communitykit_content_relation_allowed`. Actions after every change:
  `communitykit_member_relation_added|removed`,
  `communitykit_content_relation_set|removed`; bulk cleanups fire
  `communitykit_relations_deleted` once instead of one action per row.
- Cleanup: a deleted member's rows in both directions, a deleted activity's
  and comment's rows. Personal data exporter (only the relations the member
  made: a block is not revealed to the member blocked) and eraser, which also
  removes the member's favorites through BuddyPress, so like counts stay
  right and the mirror stays equal.

Likes, the one existing relation: BuddyPress favorites (user meta
`bp_favorite_activities`, activity meta `favorite_count`) stay the source the
Wall and Buddy Classic read; nothing about how a like looks or works changes.
The layer **mirrors** them into `content` relations of type `like` (hooks on
BuddyPress's add/remove favorite, and a resumable, idempotent backfill run by
the migration step and `wp communitykit migrate`), so Reactions can build on
the table later while deactivating the plugin loses nothing. Tests prove the
mirror and the favorites stay equal through like, unlike, deleted posts and
deleted members. `wp communitykit migrate` runs the backfill again and adds
only missing rows; `communitykit_relations_likes_differences()` reports the
rows and favorites that differ (likes changed while the plugin was inactive).

## 3. Visibility (`includes/core/visibility/`)

Generalises `includes/photos/photos-privacy.php` (which already has public,
logged-in, friends, only-me and group levels with matching SQL) into rules any
module uses, enforced on the server everywhere: feeds, single URLs, AJAX,
REST, search, notifications, media.

Public API:

- Levels: `communitykit_visibility_levels( $context )`,
  `communitykit_visibility_sanitize( $level, $context )`. The levels are
  Photos' stored values (`public`, `loggedin`, `friends`, `onlyme`,
  `grouponly`). A module restricts the set through the context: `group =>
  false` drops `grouponly`, `levels` keeps a subset, `default` is what an
  invalid value becomes (`onlyme`).
- `communitykit_visibility_allows( $level, $owner_id, $viewer_id, $args = array() )`
  (`$args`: `group_id`, `moderator_bypass`, ...). Admins and moderators
  (`bp_moderate`) see everything, as in Photos, unless the caller passes
  `moderator_bypass => false` to apply the bypass itself.
- `communitykit_visibility_sql( $level_column, $owner_column, $viewer_id, $args )`:
  the WHERE fragment for the same rule.
- The member gates, the single place blocks, mutes and suspensions plug
  into. They read member relations of the types `block` and `mute`, which
  this layer registers with the Relations layer; no screen writes such a row
  yet (the Block/Mute feature does), so today they answer "nothing is
  blocked":
  - `communitykit_members_blocked( $a, $b ): bool` (either direction: a
    block works both ways),
  - `communitykit_member_hides( $viewer_id, $author_id ): bool` (mute or
    block; a mute only hides, one way, and does not stop interaction),
  - `communitykit_can_interact( $actor_id, $target_id, $context ): bool`
    (`$context`: `mention`, `wall_post`, `tag`, `react`, `comment`,
    `follow`, `friend_request`, `message`, `group_invite`, ...; a
    logged-out actor gets true: it is a gate, not a permission check),
  - `communitykit_hidden_member_ids( $viewer_id, $args ): int[]` and
    `communitykit_hidden_members_sql( $column, $viewer_id, $args )` for
    queries; `$args['mutes'] = false` gives blocks only, for people lists,
  - each with a filter of the same name.
  Moderators are never hidden and can always see and act: a block against a
  moderator is reported by `members_blocked()` but ignored by the other gates,
  and the Block feature should not offer it. Where the Block/Mute feature
  hooks the gates is listed in `docs/foundation/visibility.md`,
  "Enforcement points".
- The storage of an activity's audience sits behind one adapter class
  (BuddyPress ticket #9327 plans native storage in 15.0). Since 1.6.0 Post
  Audience stores it, in the column `privacy`; while nothing does, the
  adapter answers "public" and is not hooked into any query. `communitykit_get_activity_audience( $activity_id )`
  and `communitykit_set_activity_audience( $activity_id, $level )` read and
  write through it.
- **What waits for approval** (1.7.0, Posting Rules) has `waiting` in that
  column. It is no level and is never offered as one: the author and the
  moderators see it. The check and the SQL of an audience include it, so a
  query that has the audience condition hides waiting rows too; a query that
  reads or counts replies also needs `communitykit_activity_not_waiting_sql()`
  (`docs/foundation/visibility.md`, "Waiting for approval").

`photos-privacy.php` keeps every function and result it has, as thin calls
into this layer where the rule is generic (the levels, friends/only-me/group
checks and their SQL); forum rules stay in Photos. The Photos integration
tests must pass unchanged.

## 4. Notifications (`includes/core/notifications/`)

Today there is one notification (a photo tag, `photos-tags.php`), written
straight against BuddyPress. Follow, reactions, mentions, moderation and
groups all need notifications, and each must respect blocks, mutes and
preferences. One service:

- `communitykit_register_notification( $event, array $args )` with
  `component` and `action` (the stored BuddyPress names; the photo tag keeps
  `mediakit_bp_photos` / `mediakit_bp_photo_tagged`, new events use the one
  component `communitykit`), `module`, `label` (callable, for the preferences
  screen), `format` (callable: text and link for one or several items),
  `group` (bool: repeated events collapse into "A, B and 3 others"),
  `email` (BuddyPress email type or null) with `email_schema` and
  `email_tokens`, `default` (per channel), and also `active` (an extra
  condition, e.g. a module setting), `item_type` (`activity` for cleanup with
  the activity), `context` (passed to `communitykit_can_interact()`; the
  event id by default) and, since 1.7.0, `required`: for what a member must
  know about their own account, so no preference or pause stops it.
- Rendering goes through BuddyPress's plugin-filter route (the registered
  components filter and `bp_notifications_get_notifications_for_user`), not a
  `BP_Component` with a `notification_callback`: the route the tag used, so
  its rows and rendering stay the same. Events that are off but share the
  `communitykit` component with an active one are left out of BuddyPress's
  queries (`bp_notifications_get_where_conditions`); their rows stay.
- `communitykit_notify( $event, $recipient_id, array $args )` with `actor_id`,
  `item_id`, `secondary_item_id`, and since 1.7.0 `date` (when it happened, if
  that was earlier). It returns whether it was delivered and
  applies, in this order: recipient is not the actor; the event's module is
  active; `communitykit_can_interact( $actor, $recipient, $context )` and
  `communitykit_member_hides( $recipient, $actor )`; the member's preference;
  then the filter `communitykit_notification_allowed`. A refusal fires
  `communitykit_notification_refused` with the reason. `secondary_item_id`
  defaults to the actor.
- `communitykit_notification_delete()`, `_mark_read()` by event and item, and
  cleanup when the item's activity is deleted.
- Preferences: per member, per event, per channel (`web`, `email`), stored in
  user meta `communitykit_notify_<event>_<channel>`
  (`communitykit_notification_enabled()`, `_set_enabled()`; saved by
  BuddyPress's own Settings > Email handler); a section on BuddyPress's
  Settings > Email screen lists the events of active modules that have an
  email (none yet, so the section does not show yet). In-app preferences
  follow BuddyPress #6712 when it lands; until then the API stores them.
- Works without BuddyPress's Notifications component (then it does nothing
  and returns false), as the tag notification does today.

Digests, push and quiet hours are later roadmap items; they will need a job
queue (Action Scheduler is not bundled; decide then), so `communitykit_notify()`
must not assume delivery is immediate: it goes through one deliverer,
`communitykit_notification_deliver_now()` unless the filter
`communitykit_notification_deliverer` returns another callable (a queue
stores the delivery array and calls `deliver_now()` later).

The photo tag notification moves onto the service: same stored component and
action, same texts, same links, same mark-as-read and delete behaviour. Its
integration and end-to-end tests pass unchanged.

## 5. Interface layer (`includes/core/ui/`)

Most of the 1.4.0 Nouveau work was in two places every new feature also
touches: the buttons under an activity entry and the tools of the post form.
`AGENTS.md` ("Template packs") lists what differs per pack. One layer hides
that:

- `communitykit_register_entry_action( $id, array $args )`: `label`,
  `label_pressed`, `icon`, `where` (`activity`, `comment` or `both`), `show`
  (callable( $activity, $user_id )), `pressed` and `count` (callables, for
  toggles), `attributes` (callable), `order` (Edit 10, Album 20, Tag 30),
  `module` (since 1.7.0 it also asks `communitykit_member_can_use()`: who may
  not use the module gets no button), `undo` (since 1.7.0; callable like
  `show`: print it all the same, because it takes back what the member did
  before), `script` / `style` / `enqueue`, `render` (callable( $activity,
  $where, $flavour ): string, for buttons whose markup themes already style:
  Edit, Album and Tag use it) and `theme_prints` (Buddy Classic prints it in
  its own templates). Printed with the markup of the pack in use (Legacy:
  `a.button`; Nouveau: `div.generic-button > a` with BuddyPress's icon
  classes), in the same place and order as before. The script side is
  `communityKit.entryActions.on( id, handler )` and `.toggle( button,
  pressed, count )`, delegated from the document so entries that arrive later
  need nothing. Also `communitykit_unregister_entry_action()`,
  `communitykit_get_entry_action()`, `communitykit_entry_actions( $where )`.
  `communitykit_ui_flavour()` answers `theme`, `nouveau` or `legacy`.
- `communitykit_register_composer_tool( $id, array $args )`: a tool in the
  post form's toolbar (`label`, `icon`, `script` handle, `show`, `order`,
  `module`). PHP prints it for Legacy (and through
  `buddy_classic_activity_post_form_icons` for the theme); for Nouveau, whose
  form is built in the browser and rebuilt after every post, a small script
  (`assets/js/composer.js`, global `communityKit.composer`) adds the tools each
  time the form opens and gives a tool `onOpen`, `onSubmit( data )` (to add
  fields to the request), `onPosted` and `onReset` in **both** packs, so a
  tool's script is written once (`communityKit.composer.register( id, {...} )`).
  The toolbar is `div.communitykit-photo-tools` (the uploader's old class,
  which themes style), or the theme's `#whats-new-icons`; one toolbar per
  form. Also `communitykit_unregister_composer_tool()`.
- Assets: an entry action's `script` and `style` load with the page wherever
  entries can appear, in both packs ("Load more" adds entries by AJAX); its
  `enqueue` callback runs on first print in Legacy and with the page in
  Nouveau. `composer.js` and a tool's assets are enqueued when a toolbar is
  printed (in the footer), so pages without a post form do not load them.
  The layer adds its hooks only once something registers.

Moved onto it, looking and behaving exactly as now in the five supported
combinations (Legacy and Nouveau with a default theme, at 1440 and 390 px,
and Legacy with Buddy Classic): the Edit button of Edit Activity, the photo
tools' Album and Tag buttons, and the "Add Photos" uploader button of the post
form (including the fallback rule: every form gets exactly one uploader).
The Like button is BuddyPress's Favorite button and Buddy Classic's own; it
stays where it is.

## 6. Safety (`includes/core/safety/`, 1.7.0)

Warnings, suspensions and the moderation log, loaded whenever BuddyPress is
active, also with every module off: a suspension keeps running, and ending,
when Reporting and Moderation is switched off.

- Ask `communitykit_is_suspended()` before a member takes part (it costs no
  query), `communitykit_moderation_can_act_on()` before a moderator acts on a
  member, and write with `communitykit_moderation_log()`.
- **The gate** refuses the requests of a suspended member before the code that
  would do the work. An AJAX, admin-post or REST action or a page of this
  plugin, BuddyPress or bbPress that is on no list of
  `communitykit_gate_rules()` is refused. A new one is therefore refused until
  somebody decides about it, and `tests/integration/core/test-safety-gate.php`
  fails until then. A new way to write without a request of its own needs a
  check in `gate-writes.php`.
- The member is told from here too (`tell*.php`): a notice on every page, a
  notification, an email and a page. Another module that wants to do something
  hooks the actions `communitykit_member_warned`, `communitykit_member_suspended`,
  `communitykit_suspension_lifted` and `communitykit_suspension_ended`.

Functions, tables, decisions and what cannot be closed:
`docs/foundation/safety.md`, "Warnings, suspensions and the log".

## History: working rules while the layers were built in parallel

These rules applied while the five layers were built in parallel, before the
integration pass (December 2026). They are kept as a record; they no longer
apply. Work now follows `AGENTS.md`.

- Work only in your layer's folder, the existing files your layer's section
  names, and your tests. If you must touch something else, keep it to the
  lines you need and say so in your report.
- **Do not edit** `AGENTS.md`, `README.md`, `readme.txt`, `docs/ROADMAP.md`,
  `docs/foundation.md`, `docs/user-guide/`, `languages/`, the version numbers
  or `.github/`. Write what belongs there into `docs/foundation/<layer>.md`
  (how it works, decisions and why, what a new module must do, the changelog
  lines for site owners if any, the strings added). The integration pass
  moves it.
- `uninstall.php` belongs to the registry layer; other layers list the
  options and tables they add in their notes.
- Commit after every working step with an imperative subject and a body that
  says why; `composer check` passes at every commit. Never push, tag, release
  or change `main`.
