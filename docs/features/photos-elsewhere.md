# Photos, run by Buddy Media

Developer notes. Photos was a module of this plugin until 1.6.0. Since 2.0.0
it is the plugin **Buddy Media**, which shows and keeps the same photos in the
same tables (`bc_extras_photos`, `bc_extras_albums`), with the same names.
Buddy Extras has no photo code of its own any more. It asks once per request
whether a plugin runs Photos:

- **Yes:** the other features work together with the photos through that
  plugin's hooks.
- **No:** nobody shows the photos. [photo-safety](photos-library.md) keeps them
  private, posts say that their photos are not shown, and wp-admin says what to
  install.

## Files

| File | What |
| --- | --- |
| `includes/photos-elsewhere.php` | The question, the tab's slug, the stored settings of Photos, leaving Photos once per site. Loaded by `functions.php`, before the module registry, because both use `plugins_loaded` priority 1 |
| `includes/class-buddy-extras-plugin.php` | `load_photo_safety()`: asks, and loads `includes/photo-safety/` only with a no |
| `includes/photo-safety/photos-posts.php` | The line in the place of a post's photos, and the links to photos left out of texts |
| `includes/photo-safety/photos-notice.php` | The notice in wp-admin |
| `tests/integration/test-photos-gone.php` | What is loaded with a yes and with a no, in every kind of request (the lists are in `fixtures/photos-elsewhere/`), the stored settings, the line, the notice |
| `tests/integration/without-photos.php` | Starts a test again without the plugin that runs Photos |

## For the plugin that runs Photos

Ask for the constant, never for a version:
`defined( 'BUDDY_EXTRAS_PHOTOS_STEPS_ASIDE' )`. It is defined when the main
file of Buddy Extras loads, since 1.6.0, and stays for ever. Its value is 2
since 4.0.0: the rules of Buddy Extras for photos hang on Buddy Media's own
hook names (`buddy_media_photos_*`). A copy below 2 hangs them on the old
`buddy_extras_photos_*` names, which Buddy Media 0.4.0 no longer fires.

Add the filters while your plugin's main file loads. The question comes on
`plugins_loaded` priority 1, so it does not matter which plugin loads first.

| Name | Kind | What |
| --- | --- | --- |
| `buddy_extras_photos_run_elsewhere` | filter, bool, default `false` | Whether a plugin runs Photos in this request. Asked once |
| `buddy_extras_photos_run_elsewhere()` | function, bool | The answer, fixed for the request. Before `plugins_loaded` priority 1: `false`, with a `_doing_it_wrong()` notice |
| `buddy_extras_is_module_active` | filter, bool, module | Answer for `photos` whether photos are on. The value passed in is `false` |
| `buddy_extras_photos_component` | filter, object or null, default `null` | What `buddy_extras_photos()` returns; themes ask for it |
| `buddy_extras_photos_tab_slug` | filter, string | The slug of the Photos tab on profiles and in groups, so Profile & Group Tabs keeps its place. Default: the stored "Photos slug" |
| `buddy_extras_photos_elsewhere_settings` | filter, `array( 'plugin' => name, 'url' => settings page )` | Where the settings page sends people. Empty: the sentence without a link |

`buddy_extras_get_module( 'photos' )` is `null`: the module does not exist.
Code that calls a photo function asks `function_exists()` for every one.

While you run Photos, all of it is yours, also what protects photos from
WordPress itself ([photos-library.md](photos-library.md)), also while your
photos are switched off or BuddyPress is not active. Write the mark
`_buddy_extras_photo` on every image that becomes a photo and set the option
`buddy_extras_photos_library` to `1` with the first: Buddy Extras knows the
photos by them when your plugin is gone. **Never answer yes before your plugin
does all that: nobody else does.**

Other features count for your photos when you apply these filters:

| Feature | Filters |
| --- | --- |
| Block and Mute | `buddy_media_photos_privacy_sql`, `buddy_media_photos_viewer_can_see`, `buddy_media_photos_display_tags`, `buddy_media_photos_member_can_be_tagged` |
| Post Audience | The first three and `buddy_media_photos_tag_user_can_see`; answer `buddy_extras_audience_photos_tagged` with the tagged members of a post |
| Who Can Use What | `buddy_media_photos_user_can_upload` (`$can`, `$user_id`), `buddy_media_photos_user_can_move_photo` (`$can`, `$photo`, `$user_id`) |
| Suspensions, Posting Rules | The `buddy_extras_photos_user_can_…` filters. An AJAX action that starts with `buddy_media_` and is refused gets an answer in JSON |

## What an older site keeps

Nothing of photos is deleted, changed or renamed here, by an update, a save or
an uninstall.

- **The eleven settings** (`buddy_extras_photos_setting_keys()`) stay in
  `bc_extras_settings` exactly as stored, whatever page is saved. No module may
  register one of these names.
- **`buddy_extras_photos_settings_return`** is Buddy Media's option, for a site
  that goes back to 1.6.0. Never read, never deleted.
- **`buddy_extras_photos_elsewhere`** (autoloaded, `1`): this plugin has left
  Photos. Written once, with the daily clean-up of 1.6.0 taken off the schedule
  and the rewrite rules built again. 1.6.0 reads it when a site goes back, and
  then looks at every photo again before it shows one.
- **Photo steps that never ran.** A site that updates from before 1.4.1 has no
  `done` in `buddy_extras_photos_library_step`, and may have posts of Photos
  1.0 without a row in the photos table. 2.0.0 runs none of those steps and
  never writes `done`, though `bc_extras_db_version` goes up with the Wall's
  steps. Read the step and the posts, never the version, to know what is still
  to be copied.

## A post with photos that nobody shows

The text stays. One line, the same for every viewer, takes the place of the
photos: "Photos in this post are not shown at the moment." Links to the photo
that Photos 1.0 and BuddyBoss Media wrote into the text are left out when it is
shown; the stored text is never changed. A post without text can still be
edited and saved. Posts of bbPress get no line. While BuddyBoss Media is active
it shows its own photos, and those posts get no line either.

## The notice

On every screen of a site's wp-admin, for who may activate plugins, while no
plugin runs Photos and the site has photos (the option
`buddy_extras_photos_library`, or a row in the photos table) or had Photos
switched on. It cannot be dismissed. With Buddy Media installed (found by its
text domain) it has a button that activates it. Without it there is no link:
the filter `buddy_extras_photos_moved_url` can give an address. Not with a
BuddyBoss 3.x theme, which shows its photos itself.
