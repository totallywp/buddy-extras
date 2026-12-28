# Edit Activity and Profile & Group Tabs (1.2.0)

> Since 2.0.0 Photos is the plugin MediaKit. Where this page names a file,
> function or test of Photos, look for it there. What CommunityKit still does
> about photos is in [photos-elsewhere.md](features/photos-elsewhere.md).

Two modules that replace two abandoned BuddyBoss plugins, so a site can drop them:

| Module | Replaces | Code |
| --- | --- | --- |
| Edit Activity (`edit_activity`) | BuddyPress Edit Activity 1.1.1 (`buddypress-edit-activity`, option `b_e_a_plugin_options`) | `includes/edit-activity/edit-activity.php`, `assets/js/edit-activity.js`, `assets/css/edit-activity.css` |
| Profile & Group Tabs (`tabs`) | BuddyPress Reorder Tabs 2.0.1 (`bp-reorder-tabs`, option `b_r_t_plugin_options`) | `includes/tabs/tabs-functions.php`, `assets/js/admin-tabs.js` |
| Copying the old plugins' settings | | `includes/class-communitykit-old-plugins.php`, `wp communitykit migrate --edit-activity --reorder-tabs [--switch-on]` |

Both modules are off on new installs and on update. Their functions are loaded whenever BuddyPress is active (the settings page, the copy and the tests use them); their hooks only while the module is on (`communitykit_edit_activity_setup()`, `communitykit_tabs_setup()` on `bp_include`).

## The settings page

Settings > CommunityKit has one page per section, in a menu at the side (a row of tabs until 1.6.0): Features (the module switches and Uninstall), the pages of the modules that are on, in their groups, Tools (the BuddyBoss Media copy, the migration status with "Run the migration again", and the old plugins' cards) and Updates. The entries are links (`&tab=wall|tabs|edit-activity|…|tools|updates`, none for Features) with `aria-current="page"`; `CommunityKit_Settings::url( $tab )` builds them, `menu()` says which modules are in it, and `tabs()` still lists every page there can be. The addresses are those of the tabs.

Each page is its own form. The forms of `communitykit_settings` post a hidden `communitykit_settings[_tab]`; `CommunityKit_Settings::sanitize()` then only changes the keys of that page (`tab_keys()`), so saving one never resets another. A post without `_tab` (the Settings API, `update_option()`, older code) is sanitised as before: a missing switch is off. Profile & Group Tabs saves its own option (`communitykit_tabs`, group `communitykit_tabs`, `sanitize_tabs()`). A module that is off has no page: its address opens Features at its row, with a note. Its settings are kept.

## Edit Activity

Settings (in `communitykit_settings`, defaults from `communitykit_default_settings()`):

| Key | Values | Default | Old plugin |
| --- | --- | --- | --- |
| `edit_activity` | bool | false | (plugin active) |
| `edit_activity_access` | `author` (members their own, admins any) or `admin` (admins only) | `author` | `user_access` |
| `edit_activity_updates` | bool, updates editable | true | `editable_types` has `activity_update` |
| `edit_activity_comments` | bool, replies editable | true | `editable_types` has `activity_comment` |
| `edit_activity_timeout` | minutes after posting, 0 = no limit, 0 to 525600 | 0 | `editable_timeout` |
| `edit_activity_admins_unlimited` | bool, the time limit never applies to admins | true | `exclude_admins` |

"Admin" is `bp_current_user_can( 'bp_moderate' )`. Stored per post: activity meta `communitykit_edited` (GMT, MySQL format) and `communitykit_edited_by` (user id), shown as "Edited …" under the text.

Front end: `.communitykit-edit-button[data-communitykit-edit-activity][aria-expanded]` (role button; the element depends on the pack, see "The buttons in each pack") in the entry meta (`bp_activity_entry_meta`) or a reply's options (`bp_activity_comment_options`, with `data-communitykit-edit-comment="1"`). The form replaces the text in place (AJAX `communitykit_edit_activity_form`), Save posts `communitykit_edit_activity_save` (`activity_id`, `nonce`, `content` and every other named field of the form; with Photos on, `photos=1`, `mediakit_bp_photo_keep[]`, `mediakit_bp_photo_ids[]`), and the answer is the entry as the stream shows it. Escape or Cancel closes it (asking first when the text or a field changed); the focus goes back to the Edit button; a polite status region says what happened.

Hooks: filters `communitykit_edit_activity_user_can`, `communitykit_edit_activity_text`, `communitykit_edit_activity_form`, `communitykit_edit_activity_marker`, `communitykit_edit_activity_plugin_active`; action `communitykit_activity_edited( $activity, $user_id, $old_content, $result )`; and the hooks of the next section.

### A field of your own in the edit form (1.6.0)

Edit Activity edits text. What else a post holds takes part through hooks: Photos does (`includes/photos/photos-edit.php` and the end of `assets/js/photo-uploader.js`), and another plugin can in the same way. They run only for a member who may edit the post; the nonce and the permission are checked before them.

| Hook, in the order of an edit | What to do there |
| --- | --- |
| action `communitykit_edit_activity_enqueue()` | Enqueue the scripts and styles of your fields (once per page; the form itself comes by AJAX) |
| filter `communitykit_edit_activity_html( string $content, object $activity ): string` | Leave markup out of the text to edit that the member did not write |
| filter `communitykit_edit_activity_fields( string $fields, BP_Activity_Activity $activity ): string` | Add the HTML of your fields, between the text and the message line. Escape it and prefix the names |
| filter `communitykit_edit_activity_field_names( string[] $names, BP_Activity_Activity $activity ): string[]` (4.0.0) | Add the name of each field you add, from PHP or from your script (an array field without its brackets). A save reads only these fields from the request; a field not named here never reaches `prepare` |
| filter `communitykit_edit_activity_prepare( array\|WP_Error $prepared, BP_Activity_Activity $activity, array $edit )` | Check what was sent (`$edit['fields']`: unslashed, each value through `sanitize_text_field()`; also `text`, `user_id`, `keep`, `uploads`) and put what you will store under a key of your own in `$prepared`; or return a `WP_Error` to refuse the edit. Nothing is saved yet. Pass on a `WP_Error` you are given |
| filter `communitykit_edit_activity_holds_content( bool $holds, object $activity, array\|null $prepared ): bool` | True when the post holds something of yours, so it needs no text. `$prepared` is null when it is asked about the post as it is stored (may it be edited?) |
| filter `communitykit_edit_activity_empty_message( string $message, BP_Activity_Activity $activity, int $user_id ): string` | The error of an edit that leaves nothing ("Write something.") |
| filter `communitykit_edit_activity_store( array $result, BP_Activity_Activity $activity, array $prepared, int $user_id ): array` | The text is saved: store yours, return `$result` (`activity`, `added`, `removed`) |
| action `communitykit_edit_activity_stored( BP_Activity_Activity $activity, array $result, array $prepared, int $user_id )` | Everybody has stored theirs: delete files that are no longer used |

In the browser, DOM events on the form element; they bubble to `document`:

| Event | |
| --- | --- |
| `communitykit-edit-form:open` | The form is in the page: set your field up. `detail`: `id`, `comment` |
| `communitykit-edit-form:save` | Save was pressed. Not ready? `event.preventDefault()` and `event.detail.message = 'Please wait …'`; the member presses Save again later |
| `communitykit-edit-form:close` | The form is about to go: clean up. `detail.saved`: true after a save, false when the changes are dropped |
| `communitykit-edit-form:change` | Dispatch it yourself (with `bubbles: true`) when your field changed, so Cancel asks first |

```php
add_filter( 'communitykit_edit_activity_fields', function ( $fields, $activity ) {
	$place = (string) bp_activity_get_meta( $activity->id, 'my_place' );
	return $fields . '<p><label>Place <input type="text" name="my_place" value="' . esc_attr( $place ) . '" /></label></p>';
}, 20, 2 );
add_filter( 'communitykit_edit_activity_field_names', function ( $names ) {
	$names[] = 'my_place';
	return $names;
} );
add_filter( 'communitykit_edit_activity_prepare', function ( $prepared, $activity, $edit ) {
	if ( ! is_wp_error( $prepared ) && isset( $edit['fields']['my_place'] ) && is_string( $edit['fields']['my_place'] ) ) {
		$prepared['my_place'] = sanitize_text_field( $edit['fields']['my_place'] );
	}
	return $prepared;
}, 20, 3 );
add_filter( 'communitykit_edit_activity_store', function ( $result, $activity, $prepared ) {
	if ( isset( $prepared['my_place'] ) ) {
		bp_activity_update_meta( $activity->id, 'my_place', $prepared['my_place'] );
	}
	return $result;
}, 20, 3 );
```

A complete example, with a field that makes Save wait and keeps a post without text alive, is the test plugin `tests/integration/fixtures/edit-field-plugin.php`. A plugin whose posts may have no text also answers `communitykit_photos_nothing_left`, or such a post goes with its last photo.

Decisions:

- **No edit history.** An edit replaces the text, as in the old plugin and in BuddyPress: a member who edits something out expects it gone.
- **Mentions.** BuddyPress turns off @mention notifications for every save of an existing activity in the request (a global `__return_false` on `bp_activity_at_name_do_notifications`). The edit save lifts that for its own save only, then puts it back, and notifies only members who were not mentioned before.
- **Photos while editing** need the Photos module on; with Photos off, editing leaves the photos alone. A post that is only photos can be edited (unlike the old plugin).
- **The buttons in each pack** (1.5.0; `communitykit_edit_activity_button_html()` gets the interface layer's flavour, `communitykit_edit_activity_form_buttons()` prints Save and Cancel). Each takes the markup the pack already styles, so the pack's rules, and a theme's rules for them, give the look; `assets/css/edit-activity.css` adds only what a pack has no rule for, with the theme's values (no fixed colours).
  - *bp-legacy* (any theme but Buddy Classic): the pack styles `#buddypress a.button`, `div.activity-meta a` and `input[type="submit"]`, never a `<button>`. Edit is `a.button.bp-secondary-action[role=button]` like Favorite and Delete; a reply's Edit a link like the reply's Delete. In the form (`.communitykit-edit-form--legacy`), Save is an `input[type="submit"]` like the reply form's Post, Cancel a link like its Cancel (no underline, as the pack has it), Add photos `a.button[role=button]` like Post (the reply form's Add photos too; `communitykit_photos_get_uploader()`). The pack greys the whole reply form's text; the edit form keeps the theme's colours.
  - *Nouveau*: Edit is `div.generic-button > a.button.bp-tooltip[role=button]` like its Favorite: the pack's Dashicons `::before` with the pencil (`dashicons-edit`, `\f464`), the word in `.bp-screen-reader-text`, as the tooltip and as `aria-label` (the tooltip's `::after` would otherwise join the name while focused). A reply's Edit is a text link in `div.generic-button` like Reply and Delete. In the form (`.communitykit-edit-form--nouveau`), Save is the pack's submit input like Post, Cancel a borderless button like `button.ac-reply-cancel`, Add photos the pack's button. Themes BuddyPress ships a stylesheet for (Twenty Twenty-Four) restyle all of it: Edit follows (a word like its neighbours); the reply form's buttons there have rules of their own that the edit form does not get.
  - *Buddy Classic*: the `<button>`s since 1.2.0, which the theme styles; no form class. A reply's Edit is the same link as in bp-legacy, as the theme styles a reply's links and not a button there.
  - *Where the form stands*: where the text was. A post's form beside the avatar; a reply's under the name, with the margins the pack or theme gives `div.acomment-content` (52px, 40px, 10%) and room at the end. bp-legacy has no look for a text field in a post (typewriter font, no padding) and clears the one in a reply form, so `--legacy` gives it the post box's. Nouveau offers a place in its reply form between Post and Cancel only: `place()` in `photo-uploader.js` moves Add photos before Post.
  - *Photos' Album, Tag friends and Remove tag* under a post follow the same rule (`communitykit_photos_entry_button_html()` in `photos-common.php`): `a.button` in bp-legacy, a Dashicon with tooltip in Nouveau (`dashicons-format-gallery`, `dashicons-tag`, `dashicons-remove`, in `photos.css`), the `<button>` of before in Buddy Classic. They keep their classes, `data-` attributes and `hidden` (shown once their script runs).
  - The links answer Space like a button (`edit-activity.js`, `photo-albums.js`, `photo-tags.js`, `photo-uploader.js`), a second press while the form loads is ignored, and saving disables the submit input. Tests: the "Edit Activity's buttons" group of `tests/e2e/specs/edit-activity.spec.js` compares computed styles with the neighbours (on Twenty Twenty-Five, `LOOK_THEME`).
- **Stand-down.** While the old plugin is active the module reports the requirement `buddypress-edit-activity` and stays off (two Edit buttons otherwise). `includes/photos/photos-edit-activity.php` keeps the old plugin working with Photos meanwhile.

## Profile & Group Tabs

Option `communitykit_tabs` (`communitykit_tabs_get_config()`, cleaned by `communitykit_tabs_sanitize_config()`):

```
{
  "profile": {
    "order":   ["friends", "activity", "xprofile", ...],   // top-level tab keys
    "subnavs": { "friends": ["requests", "my-friends"] },  // parent key => sub-tab slugs
    "default": "friends"                                    // '' = BuddyPress's choice
  },
  "groups": { "order": ["members", "home", ...], "default": "members" },
  "toolbar": true                                           // the Toolbar's account menu follows the profile order
}
```

Keys: a profile tab is keyed by its BuddyPress component id (`xprofile` for "Profile", `forums` for bbPress), falling back to its slug; Extras' Photos tab is `photos` whatever its slug. Group tabs and sub-tabs are keyed by slug (group tab slugs are fixed in BuddyPress). A stored slug instead of a key (the old plugin stored slugs) still matches. So changing the Photos slug, or a renamed BuddyPress address, keeps the order.

Option `communitykit_tabs_seen` (not autoloaded): the tabs seen on the site, with labels and sub-tabs, and their natural order (`profile_natural`, `groups_natural`), for the settings page. Written only when something is new or renamed, for logged-in members, not in AJAX.

Hooks: filters `communitykit_tabs_private_profile_keys` (default messages, notifications, settings) and `communitykit_tabs_private_group_keys` (admin, send-invites, request-membership, invite-anyone, notifications): tabs that are left out of the "default tab" choices, because not every visitor has them; `communitykit_reorder_tabs_plugin_active`.

Decisions:

- **Natural order from what was seen.** Tabs at the same position (bbPress's Forums and Photos are both at 80) come out in a different order from request to request; the order the settings page shows, and the order unknown tabs are merged into, is the recorded natural order, so the page, the profile and the Toolbar agree.
- **Unknown tabs** (a plugin activated later) keep their place relative to the known ones (`communitykit_tabs_merge_order()`); stored tabs that are gone are skipped and come back in their place.
- **Reset** ("Reset to BuddyPress's order") empties the orders and keeps the default tabs and the Toolbar choice.
- **Default tabs.** The profile default works for any tab (BuddyPress's `BP_DEFAULT_COMPONENT` only takes components) and gives way to `BP_DEFAULT_COMPONENT` when wp-config.php sets it. A group without the chosen default tab opens on Home instead of "page not found".
- **Settings page.** `bp_setup_nav` doesn't fire in wp-admin; the Profile & Group Tabs tab fires it for the current user so every plugin's tab is listed. Group tabs added by plugins are only known once they were seen on a group page while the module was on.
- **Nouveau.** The Nouveau template pack's own order (Customizer) is set aside while the module is on.
- **Stand-down.** While the old plugin is active the module reports the requirement `bp-reorder-tabs` and stays off.

## Copying the old plugins' settings

Tools > the plugin's card > "Copy the settings of …" (admin-post `communitykit_copy_old_plugin`, nonce per plugin, `manage_options`), or `wp communitykit migrate --edit-activity --reorder-tabs [--switch-on] [--dry-run] [--format=json]`. A copy reads the old option (on multisite also the network option), never changes it, and records the time in `communitykit_old_plugins_copied` (`plugin => time`). It can be run again. `--switch-on` switches the module on; it still stands down until the old plugin is deactivated, and the command warns while it is active.

- Edit Activity: the settings map in the table above; the old plugin's defaults (author, updates and replies, no limit, admins excluded) fill in missing values.
- Reorder Tabs: profile tabs by position (items without one last), slugs mapped to keys (`profile` → `xprofile`, a component's slug → its id, every Photos slug seen (photos, pictures, the setting, `COMMUNITYKIT_PHOTOS_SLUG`, Media's `component-slug`) → `photos`), sub-tabs by position, the default tabs, and `toolbar` unless `rd_adminbar_nav` was "no".

Report rows: `step`, `from`, `to`, `result` (`copied`, `would copy`, `nothing to copy`, `needs BuddyPress`), `count`.
