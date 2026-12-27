# Photos 2.0: parity with BuddyBoss Media

> Since 2.0.0 Photos is the plugin MediaKit. Where this page names a file,
> function or test of Photos, look for it there. What CommunityKit still does
> about photos is in [photos-elsewhere.md](features/photos-elsewhere.md).

Status: all 14 stories done on `feat/media-parity`, not released yet (1.1.0,
together with Buddy Classic 1.1.0). Every checklist item below is ticked or
marked "Not done" with its reason.

## Decisions for the owner

Gathered from the "Story N done" sections below; each points to its story for
the details. None of them is hard to change before the release.

Privacy and visibility
- Albums that have no privacy in BuddyBoss Media are copied as "Only me" (as
  Media listed them), which also hides their photos in posts, where Media
  showed them; the copy card and `--null-privacy` let the owner choose
  "Logged-in members" or "Everyone" instead (Story 13). On
  the owner's live site that is 15 of 19 albums.
- An album's privacy applies everywhere, posts included; Media's per-photo
  `privacy` column is not copied (Story 13).
- Screens a visitor may not use answer 404, not 403 (Story 6).
- The BP Activity Privacy plugin's per-post levels are no longer applied to
  the Photos tab (Story 5).
- Albums of members marked as spammers are still listed on All Albums (their
  photos are hidden); see the checklist (Story 8).

Who may do what
- Site admins may edit, delete and move in any album but not create albums
  on someone else's profile; they may always create group albums (Stories 6, 7).
- An admin deleting the last photo of someone else's post that has text keeps
  the text; an owner loses the post with its last photo (Story 4).
- Any member who may see a group album may post into it; "Who may create
  albums" limits creating only. A member who leaves a group can no longer
  move their photos there (Story 7).
- Tagging happens on the posted post, by its poster, of friends who can see
  it; a member who removes their own tag can't be tagged in that post again;
  tags stay when a friendship ends (Story 9).
- When a moderator adds photos while editing someone's forum post, the new
  photos are the moderator's (Story 10).

Features left narrow or out
- BuddyPress Edit Activity (abandoned upstream): editing the text keeps the
  photos; no adding or removing photos in its edit box (Story 11). Since
  1.2.0 Extras' own Edit Activity module replaces the plugin and adds and
  removes photos while editing (see "Edit Activity module (1.2.0)").
- Photo-only forum replies are not possible (bbPress requires text); forum
  photos can't be moved into albums, and bbPress's own activity entries show
  no photos (Story 10).
- Of a child theme's `buddyboss-media/` templates only the two global ones
  are used; a long tail of Media functions is not provided (Story 12).
- BuddyBoss 4.x settings without an equivalent (slider shortcode, featured
  image size, infinite scroll, minify) are reported, not added as settings
  (theme, Story 3).

Data
- The eraser deletes a member's images whatever "Delete files with photos"
  says (unless used elsewhere), anonymises their group albums and keeps text
  posts; a member deleted with "Attribute all content to" keeps their images
  (Story 11).
- An invalid Photos slug or "Max photos per post" keeps the current value with
  an error instead of falling back to the default (Story 11).
- Media's settings are copied once; a rerun never overwrites a later change.
  A photo deleted after the copy comes back on a rerun while Media's data
  still lists it; a deleted album does not (Story 13).
- The uploader shows in a child theme's own copy of the post form too, so a
  child theme of Buddy Classic needs no change for it (Story 14).

Defaults
- Albums, Group photos, Group albums, Friend tagging and Forum photos are on;
  "Delete files with photos" is off; 10 photos per post; the grid layout;
  new sites use `/photos/`, sites that had the tab keep `/pictures/`
  (Stories 3, 5-11).

## Goal

CommunityKit replaces the BuddyBoss Media plugin (3.2.9) completely. A site
that ran BuddyBoss 4.x with Media switches to Buddy Classic + Extras, its photos,
albums, tags and settings are copied over, and it can delete Media. Extras is the
supported product; Media is not. Everything Media offered that works is in Extras;
Media's bugs are not copied (see "Deliberate differences").

The full inventory of Media this is based on is in `docs/media-inventory.md`.

## Decisions

### Data model

Photos 1.0 (from BuddyBoss 3.x) stored one photo per activity item in activity
meta. Media needs many photos per post, albums, per-photo queries and counts, so
Photos 2.0 has two tables (per site, `$wpdb->prefix`, created with `dbDelta` by
the plugin migration, schema version in `CommunityKit_Migration::DB_VERSION`):

`{prefix}mediakit_bp_photos`: one row per photo in a post.

| column | type | |
| --- | --- | --- |
| `id` | bigint unsigned PK auto | |
| `attachment_id` | bigint unsigned | the image (post type `attachment`) |
| `user_id` | bigint unsigned | uploader |
| `activity_id` | bigint unsigned | the post (activity update, activity comment, group update or bbPress activity); 0 for a forum photo |
| `post_id` | bigint unsigned NULL | the bbPress topic or reply of a forum photo (Story 10); NULL otherwise |
| `album_id` | bigint unsigned NULL | |
| `group_id` | bigint unsigned NULL | when posted in a group |
| `position` | smallint unsigned | order within the post |
| `date_created` | datetime | |

Indexes: `attachment_id`, `activity_id`, `(user_id, date_created)`, `(album_id, date_created)`, `(group_id, date_created)`, `post_id` (Story 10).

Refinements made in Story 1 (`includes/photos/class-communitykit-photos-schema.php`):
the `activity_id` index is a UNIQUE KEY `(activity_id, attachment_id)`, so one
post can't hold the same image twice (the Media migration reads three overlapping
sources; adding an existing pair returns the existing row instead of a duplicate).
`attachment_id`, `user_id`, `activity_id` are NOT NULL DEFAULT 0, `position` is
`smallint(5) unsigned`, dates are GMT (as BuddyPress stores them) NOT NULL with
WordPress core's zero default. A photo's date defaults to its post's
`date_recorded` (a forum photo: its topic's or reply's `post_date_gmt`), else
the attachment's `post_date_gmt`, else now. Story 10 added the `post_id` column
and its index (schema version 5, `CommunityKit_Photos_Schema::POST_ID_DB_VERSION`;
dbDelta adds them to existing tables): forum photos have `activity_id` 0 and
`post_id` set, every other photo has `post_id` NULL. A row never has both. The
unique key `(activity_id, attachment_id)` therefore also means one image belongs
to at most one forum post.

`{prefix}mediakit_bp_albums`

| column | type | |
| --- | --- | --- |
| `id` | bigint unsigned PK auto | appears in URLs; migrated albums keep their Media id |
| `user_id` | bigint unsigned | creator |
| `group_id` | bigint unsigned NULL | NULL = profile album |
| `title` | varchar(255) | |
| `description` | text | |
| `privacy` | varchar(20) | see Privacy |
| `cover_attachment_id` | bigint unsigned NULL | NULL = newest photo |
| `date_created`, `date_updated` | datetime | |

Album refinements: `title` and `description` are NOT NULL (empty description =
''), `privacy` is NOT NULL DEFAULT `onlyme`; new albums default to `public` in
the API, unknown values become `onlyme`. Indexes `(user_id, date_created)` and
`(group_id, date_created)` for the album directories. `date_updated` changes
when the album is edited and when photos are added or moved into it.

Counts are computed (cached in object cache), never stored, so they can't drift.

Schema version: tables are created by `CommunityKit_Migration` step "tables" from
`DB_VERSION` 2 (`CommunityKit_Photos_Schema::SINCE_DB_VERSION`). dbDelta runs on
every migration run (it never drops anything and changes nothing when the schema
is current). On multisite each site gets its tables on its own first `init`
after the update (the runner is per site, like the version option); network
activation runs it for the current site only. The cleanup hooks wait until the
tables exist (`communitykit_photos_tables_ready()`), e.g. while a BuddyBoss 3.x
theme keeps the migration waiting.

The tables are the source of truth. Activity meta stays for compatibility only:
`buddy_classic_pics_aid` (first photo) and `buddy_classic_pics_action` keep being
written, so 1.0 code paths, child themes and the theme keep working.

Album membership is per photo (Media: per post). Posting from an album page puts
all photos of that post in the album, as before; moving can move one photo or the
whole post.

### Privacy

Album privacy, values: `public` (everyone), `loggedin` (logged-in members),
`friends` (the owner's friends; needs Friends), `onlyme`, `grouponly` (group
albums: group members). Media's `members` maps to `loggedin`, `private` to
`onlyme`, NULL/empty to `onlyme` (that is what Media effectively showed).

Enforced in one place, `communitykit_photos_viewer_can_see()` / the SQL clause
`communitykit_photos_privacy_sql()`, used by every Extras photo listing (profile
Uploads, Albums, single album, group Photos, the global page, counts, the viewer,
REST/AJAX). Photos in a private group are only visible to its members. The owner
and site admins always see everything. Activity streams show posts as BuddyPress
decides (as Media did); the photo grid inside a post hides photos the viewer may
not see in their album.

Exact rules, as built in Story 1 (`includes/photos/photos-privacy.php`):

- Site admins (`bp_moderate`) see everything. The owner of a photo (uploader) or
  album (creator) sees it. The album's creator also sees other members' photos in
  that album. Group admins/mods get no extra bypass.
- Group rule: an item with a `group_id` is visible when the group is public, or
  the viewer is a confirmed, not banned member; a private, hidden or deleted group
  hides it from everyone else. With the Groups component off, group items are
  visible to owner and admins only (membership can't be checked).
- Album rule (after the group rule): `public` everyone; `loggedin` any logged-in
  member; `friends` confirmed friends of the creator (Friends off: nobody else,
  i.e. `onlyme`); `grouponly` members of the album's group (only valid on group
  albums; on a profile album it is stored as `onlyme`); `onlyme` and anything
  unknown: nobody else.
- A photo follows its album; a photo in no album, or whose album no longer
  exists, is public apart from the group rule.
- Media values are mapped by `communitykit_photos_map_media_privacy()` (the
  migration uses it); our own input by `communitykit_photos_sanitize_privacy()`.
- Both functions take a viewer id (`null` = current user, `0` = logged out); the
  SQL fragment is filterable (`communitykit_photos_privacy_sql`, as is
  `communitykit_photos_viewer_can_see`), and the integration test checks every case
  against both. Not yet covered: photos of activity items marked as spam or
  hidden by BuddyPress (`is_spam`, `hide_sitewide` outside groups); listings
  that need that (global page, Story 8) should add it. (Story 5: the query
  argument `visible_posts` adds it; every listing built on
  `communitykit_photos_list()` uses it. Story 8: it also leaves out photos of
  replies on a post marked as spam, since BuddyPress marks only the post;
  the global page, the profile and group tabs, albums and the counts all
  go through it.)
- Forum photos (Story 10, rows with `post_id`): visible when the viewer may
  read the forum and the post is live. The topic must be published or closed;
  a reply must be published and its topic published or closed. Spam, trash,
  pending and draft posts hide their photos from everyone but the owner and
  site admins. "May read the forum" =
  `bbp_user_can_view_forum()` with `check_ancestors` (private forums for
  members with `read_private_forums`, hidden for `read_hidden_forums`), no
  password on the forum or an ancestor, and for a group's forum (the
  `_bbp_group_ids` meta on the forum or an ancestor) the group rule above.
  Filter `communitykit_photos_forum_can_read`. The SQL compares the topic's forum
  with the list of forums the viewer may read (computed once per request and
  viewer, flushed when posts, meta, roles or group memberships change). With
  bbPress inactive, forum photos are hidden from everyone but the owner and
  site admins. `visible_posts` checks the post's status for everyone. While the
  "Forum photos" setting is off it leaves forum photos out completely.
  Forum photos never go into albums.

### URLs (kept, so links and search results survive)

- Profile tab: slug from the setting "Photos slug" (default `photos`; migration
  copies Media's `component-slug`, e.g. `collection`). Subnavs `my-gallery`
  ("Uploads", default) and `albums`. Single album `{slug}/albums/{id}/`; create
  `?album=new`, edit `?album={id}`.
- Group tab: same slug, `uploads` and `albums` subnavs.
- Global page: the WordPress page chosen in settings; `{page}/albums/` for the
  album directory. (Story 8: also `{page}/albums/page/{n}/`; with plain
  permalinks `?page_id={id}&mediakit_bp_photos_view=albums` and
  `&mediakit_bp_albums_page={n}`.)
- Story 13: Media's own addresses are the same shape
  (`{member}/{slug}/`, `{member}/{slug}/albums/{id}/`,
  `{group}/{slug}/albums/{id}/`, the page), the copy keeps album ids and
  copies the slug and the page, so they keep working; an album copied
  with a new id redirects (301) from its old address.
- Photos 1.0 sites keep `pictures` as their slug (the setting defaults to the old
  value when 1.0 data exists), and `pictures/` redirects to the configured slug if
  it changes. (Story 5: the migration stores `pictures` once; `pictures/` and
  `photos/` both redirect, see "Story 5 done".)

### Features (parity checklist)

Upload and posting
- [x] Multi-photo upload in the activity post form (profile, sitewide, group,
      album, global page): drag and drop, captions via the post text, @mentions,
      batch limit setting ("Max files per post", default 10), allowed types
      jpg/jpeg/png/gif/webp, size limit from WordPress. Uses core Plupload
      (`wp-plupload`), no bundled copy. (Story 3: post form on the sitewide
      stream, own profile, a friend's Wall and groups; Story 6: the album page;
      the global page reuses the component in Story 8.)
- [x] Queued photos can be removed before posting (deletes the upload).
- [x] Photo grid in the activity stream: 1, 2 (side by side; tall variant), 3
      (1+2), 4+ (4 with "+N"), alt text, lazy loading.
- [x] Photos in activity comments (upload in the reply form; grid in the comment).
- [x] Activity action "X posted a photo / N photos [in the group Y]", rendered at
      display time (translatable, not frozen text).
- [x] Member directory "latest update" shows the photo action.

Viewing
- [x] Viewer (PhotoSwipe 5): swipe, zoom, fullscreen, caption, counter, keyboard,
      and buttons Favorite (BuddyPress favorite of the post), Comment (opens the
      post with the reply form), Download, Delete (owner/admin). (Story 4:
      activity posts, replies and the 1.0 Photos tab; later screens use the
      data-attribute contract in "Story 4 done".)
- [x] Profile Photos tab with count; Uploads grid or "activity posts" layout
      (setting "Photo layout"); load more; admin bar items. (Story 5; the
      settings page fields for "Photos slug" and "Photo layout" are Story 11.)
- [x] Global photos page (setting) with All Photos | All Albums tabs.
      (Story 8: setting `photos_page`; its field on the settings page is
      Story 11; Media's `buddyboss-media/global-media*.php` overrides are
      Story 12.)
- [ ] Not done: All Albums still lists the albums of members marked as
      spammers (their photos are already hidden; the card links to a 404).
      Reason: rare, harmless, and BuddyPress has no shared query for spammer
      status to join on; left for a later release (Story 8).
- [x] Group Photos tab (setting "Group photos") with Uploads and Albums.
      (Story 7; the setting's switch on the settings page is Story 11.)

Albums
- [x] Create, edit, delete (owner, admin; group admins/mods for group albums).
      Title, description, privacy; cover = chosen photo or newest. (Story 6:
      profile albums, owner and site admins; Story 7: group albums, their
      creator, the group's admins/mods and site admins.)
- [x] Album directory per member, per group, and global; pagination. (Story 6:
      per member, with the setting "Albums" (`photos_albums`, default on; its
      switch on the settings page is Story 11); per group: Story 7; global:
      Story 8, both with `communitykit_photos_albums_directory()`.)
- [x] Single album page with the post form to add photos. (Story 6: profile
      albums; Story 7: group album pages, for members who may see the album.)
- [x] Move photos (one or the whole post) between albums or out of an album.
      (Story 6: photos outside groups, from the viewer and the post's "Album"
      button; Story 7: group photos between that group's albums.)
- [x] Group setting "Who may create albums": members / mods / admins (group meta).
      (Story 7: Manage > Settings and the creation step's Settings.)
- [x] Setting "Group albums". (Story 7: `photos_group_albums`, default on;
      its switch on the settings page is Story 11.)

Tagging
- [x] Tag friends in a photo post (setting "Friend tagging"; needs Friends):
      friend picker with search; "with A, B and N others" in the action;
      notification "X tagged you in a photo"; untag. (Story 9: setting
      `photos_tagging`, default on; its switch on the settings page is
      Story 11; storage and notification names for Story 13 in "Story 9
      done".)

Forums
- [x] Photos on bbPress topics and replies (setting "Forum photos"): uploader in
      the form, grid in the post, edit/remove on edit. (Story 10: setting
      `photos_forums`, default on; its switch on the settings page is Story 11;
      the Media mapping for Story 13 is in "Story 10 done".)

Management
- [x] Delete a photo from the viewer; deleting the last photo of a post deletes the
      post (owner). Setting "Delete files with photos" (default off). (Story 4;
      the setting's switch on the settings page is Story 11.)
- [x] Deleting a post, user or group cleans up rows (and files with the setting).
      Rows: done in Story 1 (activity items and their comments, a member's photos
      and profile albums, a group's photos and albums; a member's group albums
      stay with the group). Files with the setting: Story 11 (also forum posts;
      never an image used elsewhere, see "Story 11 done").
- [x] Mobile rotation: WordPress core rotates JPEGs on upload since 5.3; nothing
      to add (documented on the settings page, Story 11).
- [x] GDPR: personal data exporter (photos and albums) and eraser. (Story 11:
      also tags; what the eraser removes, anonymises and keeps is in "Story 11
      done".)
- [x] Settings in Settings > CommunityKit > Photos. (Story 11.)
- [x] BuddyPress Edit Activity plugin: editing the text of a photo post or
      reply keeps its photos, and old photo links stay out of the edit box.
      (Story 11.)
- [ ] Not done: adding and removing photos in Edit Activity's edit box.
      Reason: the plugin is abandoned (last release 2020), has no hook for
      extra form fields and refuses posts without text; photos are removed in
      the viewer instead. See "Story 11 done".
- [x] Since 1.2.0: Extras' own Edit Activity module (off by default) edits
      the text and the photos of posts and replies, with the Story 3
      uploader; it stands down while the plugin is active. See "Edit
      Activity module (1.2.0)".

Compatibility
- [x] Template tags of Media (`buddyboss_media_has_albums()`,
      `buddyboss_media_the_album()`, `buddyboss_media_album_*()` …, see the
      inventory §4/§5) defined by Extras when Media is not active, backed by the
      new tables, so child themes' `buddyboss-media/*.php` overrides keep working.
      Extras loads `buddyboss-media/global-media.php` and
      `buddyboss-media/global-media-albums.php` from the child theme if present.
      (Story 12: the provided and not provided tags are in "Story 12 done";
      of the theme templates only the two global ones are loaded.)
- [ ] Not done: the rest of Media's functions (its classes, privacy, group
      and bbPress helpers, the legacy photo loop, tagging functions; listed
      under "Not provided" in "Story 12 done") and its other
      `buddyboss-media/*.php` templates (member and group album screens).
      Reason: none is used by the reference themes, by Media's global
      templates or by the CPC child theme (checked in the Story 14
      rehearsal); this plugin's screens have their own templates.
- [x] Media's content links (`a.buddyboss-media-photo-link`) are never shown.
- [x] While Media is active, Extras' Photos stays off and the settings page says
      to run the migration and deactivate Media.
      (Story 12: the copy button itself is Story 13, on the action
      `communitykit_media_migration_box`.)

Migration (one-way, copy, never delete, rerunnable)
- [x] From Media: union of `buddyboss_media` rows, activity meta
      `buddyboss_media_aid` (+ `buddyboss_pics_aid`, `bboss_pics_aid`) and bbPress
      `bbm_bbpress_attachment_ids`; albums with their ids, unslashed, privacy
      mapped; album membership from meta and column; tags; tag notifications
      converted; group `media_status`; settings mapped; skips missing
      attachments; batched (500 posts per step) so big sites don't time out.
      (Tags and tag notifications: the target format is in "Story 9 done".)
      (Story 13: batches of 500 items; see "Story 13 done".)
- [x] From Photos 1.0 (BuddyBoss 3.x data already in Extras' meta).
- [x] `wp communitykit migrate --media [--dry-run] [--verbose]`, and an
      admin notice with a "Copy BuddyBoss Media data" button that runs it in
      batches over AJAX.
- [x] Report: counts per kind, skipped items with reasons.

### Deliberate differences from Media

- No Fancybox, Tooltipster, FontAwesome CDN, bundled Plupload or moxie: core
  scripts and our own CSS.
- No global `bp_activity_user_can_read = true`, no rewriting of `hide_sitewide` on
  group save, no `SQL_BIG_SELECTS`, no Akismet bypass, no cookie for page state.
- Nonces and capability checks on every action (Media's delete and album edit had
  none).
- Dates from the attachment/activity, not Media's broken `upload_date`.
- The "BuddyBoss Wall" privacy sync is not reproduced (Wall is not supported).

## Stories

1. Schema + data layer (`CommunityKit_Photo`, `CommunityKit_Album`, queries, privacy SQL, counts) with integration tests.
2. Migration of Photos 1.0 data into the tables; activity rendering (grid) and action from the tables.
3. Multi-photo uploader (post form, comments), queued removal, content-link hiding.
4. Viewer (PhotoSwipe 5) with favorite/comment/download/delete.
5. Profile Photos tab: Uploads (grid/posts layout), counts, admin bar, slug setting, redirects.
6. Albums: CRUD, directory, single album, move, privacy, covers.
7. Groups: Photos tab, group albums, album-creator setting.
8. Global photos page.
9. Tagging + notifications.
10. bbPress photos.
11. Settings page section, GDPR, Edit Activity compatibility, cleanup on delete.
12. Media compatibility: template tags, template overrides, stand-down while active.
13. Migration from Media (+ CLI, admin batches, report) with tests against seeded Media data.
14. End-to-end tests for every feature in both styles and widths; docs; changelog.

### Story 1 done: data layer API

Loaded whenever BuddyPress is active (Photos on or off), from
`CommunityKit_Plugin::load_buddypress_modules()`; the schema class always. No
function checks permissions: screens/AJAX check capabilities and nonces, and
pass `viewer_id` (or call `communitykit_photos_viewer_can_see()`) for privacy.
Nothing deletes attachments or files.

- Schema: `CommunityKit_Photos_Schema::photos_table()`, `::albums_table()`,
  `::install( $execute = true )` (dbDelta, returns changes), `::tables_exist()`,
  `::SINCE_DB_VERSION`; `communitykit_photos_tables_ready()`.
- Photos (`includes/photos/photos-data.php`, wrapping `CommunityKit_Photo`):
  `communitykit_add_photo( $args )` → id|WP_Error (args `attachment_id`, `user_id`
  required; `activity_id`, `album_id`, `group_id`, `position`, `date_created`;
  an existing activity+attachment pair returns its id);
  `communitykit_get_photo( $id )` → `CommunityKit_Photo|null`;
  `communitykit_update_photo( $id, $args )` → true|WP_Error;
  `communitykit_delete_photo( $id )` → bool;
  `communitykit_get_photos( $args )` → `array{photos, total}` with `include`,
  `user_id`, `activity_id`, `album_id` (0 = none), `group_id` (0 = none),
  `attachment_id` (each int or int[]), `viewer_id` (null current user, 0 logged
  out, false no privacy), `orderby` (date_created|id|position|activity_id|user_id),
  `order`, `per_page` (0 = all), `page`, `count_total`, `fields` (all|ids);
  `communitykit_move_photo_to_album( $photo_id, $album_id )` and
  `communitykit_move_activity_photos_to_album( $activity_id, $album_id )` → count|WP_Error
  (album 0/null = out of the album).
- Albums (wrapping `CommunityKit_Album`): `communitykit_add_album( $args )` (`user_id`,
  `title` required; `group_id`, `description`, `privacy` (default public),
  `cover_attachment_id`, `date_created`, `date_updated`, `id` to keep Media's id),
  `communitykit_get_album( $id )`, `communitykit_update_album( $id, $args )` (creator and
  group never change), `communitykit_delete_album( $id )` (photos stay, in no album),
  `communitykit_get_albums( $args )` → `array{albums, total}` (`include`, `user_id`,
  `group_id` (0 = profile albums), `viewer_id`, `orderby`
  date_created|date_updated|title|id, `order`, `per_page`, `page`, `count_total`,
  `fields`), `communitykit_get_album_photo_count( $id )`,
  `communitykit_get_album_cover_id( $id )` (chosen cover while it is in the album,
  else newest photo, else 0); also `$album->get_photo_count()`,
  `$album->get_cover_attachment_id()`. Counts/covers are cached in group
  `communitykit_photos` and invalidated by every write above.
- Low level: `CommunityKit_Photo::delete_by( $column, $ids )`,
  `::move_to_album( $ids, $album_id )`, `::clean_cache()`;
  `CommunityKit_Album::delete_by( $column, $ids, $profile_only )`, `::touch()`.
- Privacy: `communitykit_photos_viewer_can_see( $photo_or_album, $viewer_id = null )`,
  `communitykit_photos_privacy_sql( $viewer_id = null, array( 'type' => 'photo'|'album', 'alias' => 'p' ) )`,
  `communitykit_photos_map_media_privacy( $value, $is_group_album )`,
  `communitykit_photos_sanitize_privacy( $value, $is_group_album )`,
  `communitykit_photos_privacy_levels()`.
- Hooks fired: `communitykit_photo_added`, `communitykit_photo_updated`,
  `communitykit_photos_deleted`, `communitykit_photos_moved`, `communitykit_album_added`,
  `communitykit_album_updated`, `communitykit_album_deleted`. Cleanup listens to
  `bp_activity_after_delete`, `deleted_user`, `groups_delete_group`.
- Tests: `tests/integration/test-photos-data.php` (part of `composer test`).

### Story 2 done: Photos 1.0 copy, grid and action

- Migration step `photos_1` (`CommunityKit_Migration::migrate_photos_1()`,
  `DB_VERSION` 3): reads `buddy_classic_pics_aid`, `buddyboss_pics_aid`,
  `bboss_pics_aid` (`photos_1_keys()`, first wins, so a dry run sees 3.x data
  before the meta copy) and adds one row per post (activity member, date, group
  for `groups` items, position 0). Skips missing attachments and posts that no
  longer exist (report rows `skipped (attachment missing)` / `skipped (activity
  missing)`, shown by the CLI without `--all`, `is_notice()`), pairs already in
  the table count as `exists`. Passes of `PHOTOS_1_BATCH` (500) posts by
  activity id; the automatic runner does one pass per request
  (`set_photos_batches( 500, 1 )`), stores the last id in
  `mediakit_bp_photos_1_cursor` and keeps `communitykit_db_version` below 3 until the
  copy is finished (then the cursor is deleted, so a later rerun starts from the
  beginning and only adds what is missing). The CLI runs every pass;
  `--batch-size=<n>` changes the pass size. The step loads the data classes
  itself when BuddyPress is off. The Media migration (Story 13) can reuse the
  same pattern (cursor option, `is_complete()`, notices).
- Posting a photo (`communitykit_photos_input_filter()`) adds a row (and still
  writes the 1.0 meta and stored action, with the old "posted a new picture"
  text, for compatibility).
- `includes/photos/photos-activity.php` (loaded with Photos on):
  `communitykit_photos_get_activity_photos( $activity_id )` (all rows of a post,
  ordered by position; in a loop the rows of every post in the loop are read in
  one query and kept per request, flushed by the photo hooks),
  `communitykit_photos_get_visible_activity_photos( $id, $viewer )`,
  `communitykit_photos_activity_display_photos( $activity )` (rows the viewer may
  see, or the 1.0 meta photo for a post without rows),
  `communitykit_photos_activity_action( $activity, $count )` (filter
  `communitykit_photos_activity_action`), `communitykit_photos_activity_grid( $photos,
  $activity )`, `communitykit_photos_alt_text()`,
  `communitykit_photos_strip_photo_links( $html, $attachment_ids )`. Story 3
  (comments) can reuse the grid and the link stripping as they are.
- Grid markup: `div.mediakit-bp-photo-grid.mediakit-bp-photo-grid--{1|2|3|4}`
  (`--4` = four or more; `--tall` when both of two photos are portrait),
  `role="group"`, `aria-label="N photos"`, `data-count`. Tiles are
  `a.photos-picture-wrap.mediakit-bp-photo-grid__item[--wide]` linking to the
  full-size image (as 1.0 did; the fallback without JavaScript), around
  `img.photos-picture[data-permalink]` from `wp_get_attachment_image()` (srcset,
  sizes, `loading="lazy"`). Photos after the fourth are in the markup with
  `hidden`, so the viewer can page to them; the fourth tile carries
  `span.mediakit-bp-photo-grid__more` ("+N", `aria-hidden`) and
  `span.communitykit-screen-reader-text` ("N more photos"). The layout is CSS grid
  in `photos.css`, with `aspect-ratio`/`object-fit` on the images so the
  themes' `height: auto` rules don't need overriding; one photo keeps its own
  shape (its width/height attributes: WordPress adds `sizes="auto"`, which
  makes Chrome apply size containment, so don't set `width:auto` or
  `aspect-ratio:auto` on it). No theme CSS was needed: checked in both Buddy
  Classic styles and twentytwentyfour at 1440 and 390 px. (Story 4: the
  viewer now opens from the data attributes, not from `photos-picture-wrap`;
  the class stays for themes' CSS.)
- Action: on `bp_get_activity_action` (priority 10, after the Wall's filter, so
  a photo post on a friend's profile reads "posted a photo", as 1.0 did), with
  BuddyPress's own time/permalink meta (`bp_insert_activity_meta()`) instead of
  1.0's link-less time. The count is the photos the viewer may see; when none
  are visible the post keeps BuddyPress's action and shows no grid. Without rows
  the stored 1.0 action is used.
- Links: removed at render time before BuddyPress's kses (priority 0 on
  `bp_get_activity_content_body`; comments: `bp_activity_comment_content` in the
  `get` context): any link with class `buddyboss-media-photo-link` or
  `photos-picture-link`, and any link whose address contains the path of one of
  the post's images (any size). The stored 1.0 links are mangled (the post form
  sends slashed content, so kses stored e.g.
  `href="8881/wp-content/uploads/2026/12/photo-501x376.jpg\&quot;"`), hence the
  "contains" match. Story 3's uploader should stop adding a link to the text.
- Not done here (later stories): the Photos tab grid, the viewer page
  (`communitykit_photos_viewer_image()`) and `communitykit_photos_count()` still read
  the 1.0 meta (Stories 4/5). (Story 4: the viewer page is gone and
  `communitykit_photos_viewer_image()` is deprecated and reads the table.) BuddyPress prints no content block (and so no
  grid) for a post whose stored text is empty; 1.0 and Media posts always carry
  their link, but Story 3's uploader (if it stops adding the link) and Story 13
  must check this. (Done in Story 3: the grid of a post without text is
  printed on `bp_activity_entry_content`.)
- Tests: `tests/integration/test-photos-migration.php` (counts, dry run, CLI,
  batches/resume through the runner, rows, idempotency, action text, privacy of
  the count, link stripping); e2e: `other-theme.spec.js` "photo grid ..." and
  the photo post test; the theme's `extras.spec.js` photo test.

### Story 3 done: the photo uploader

Files: `includes/photos/photos-uploads.php` (pending uploads, attaching,
cleanup; loaded whenever BuddyPress is active), `includes/photos/photos-uploader.php`
(the component, AJAX, posting, rendering; Photos on), `assets/js/photo-uploader.js`
(the component), `assets/js/photos.js` (binds it to BuddyPress's post and
reply requests), uploader styles in `assets/css/photos.css`, Buddy Classic's
look in the theme's `css/extras.css` and `css/styles/classic-306/extras.css`.

Component API (for Stories 6-10):

- PHP: `communitykit_photos_uploader( $args )` prints, `communitykit_photos_get_uploader( $args )`
  returns the markup (empty for visitors and members who may not upload) and
  enqueues `communitykit_photo_uploader` (deps `jquery`, core `plupload`) and the
  `communitykit_photos` style. Args: `context` (post, comment, album, ...; class
  `mediakit-bp-uploader--{context}`, `data-context`, passed to the max-files
  filter), `id`, `button_id` (the post form uses `whats-new-pic`), `label`,
  `size` (normal|small), `autostart` (default true for `post`: started on
  load; others start on the first focus/mouseover/touch/drag in their form).
  Put it inside the form that posts the photos: the queue keeps hidden fields
  `mediakit_bp_photo_ids[]` in it. Filter `communitykit_photos_uploader_html`.
- Markup: `div.mediakit-bp-uploader[data-mediakit-bp-uploader='{"context","maxFiles","autostart"}']`
  > `.mediakit-bp-uploader__bar` > `button.mediakit-bp-uploader__button`
  (described by a screen-reader hint: limit, types, size, drop), then
  `ul.mediakit-bp-uploader__queue` of `li.mediakit-bp-uploader__item.is-uploading|is-done`
  (thumbnail `img` with the file name as alt, `progress`, `button.mediakit-bp-uploader__remove`
  labelled "Remove {name}", the hidden field), `p.mediakit-bp-uploader__message`
  (`role="alert"`: limit, type, size and server errors) and a polite
  `role="status"` region (uploading / uploaded / removed / all uploaded).
  The element gets `has-photos`, `is-uploading`, `is-started`; the form
  `mediakit-bp-uploader-dragover` while files are dragged over it.
- JS: `MediaKitBpUploader.get( el )` (an uploader element, an element inside one
  or a form containing one) returns the instance; `MediaKitBpUploader.init( el )`
  also starts it; `MediaKitBpUploader.scan( context )` starts the autostart ones
  (call it after inserting markup). Instance: `ids()`, `count()`, `isBusy()`,
  `reset()` (forget the queue after posting, uploads kept), `clear()` (remove
  and delete all), `message( text )`, `start()`; event
  `mediakit-bp-uploader:change` on the element. Settings in
  `MediaKitBpUploaderSettings` (ajaxUrl, actions, nonce, field, maxFiles,
  maxFileSize = `wp_max_upload_size()`, extensions, strings).
- Posting: `photos.js` adds the ids to BuddyPress's `post_update` (post form
  uploader) and `new_activity_comment` (uploader in `#ac-form-{form_id}`) AJAX
  data, blocks the submit button while a photo uploads, keeps bp-legacy's
  form open while photos are queued, and resets the uploader after a
  successful post. A screen with its own form (album page, bbPress) sends
  `mediakit_bp_photo_ids[]` with its own request and attaches them itself with
  `communitykit_photos_attach_pending_uploads()` (or relies on the activity
  hooks below when it posts through BuddyPress).

Server:

- AJAX `mediakit_bp_photo_upload` (multipart `file`, `_wpnonce` for
  `mediakit_bp_photo_upload`, logged-in members only, `communitykit_photos_user_can_upload()`:
  active, not a spammer, filter `communitykit_photos_user_can_upload`):
  `media_handle_upload()` with `communitykit_photos_allowed_mimes()` (now with
  WebP), attachment author = current user, parent 0, marked pending; answers
  `{success, data: {id, thumb, name}}` or `{success: false, data: {message}}`
  with 400/403/405/429. At most 100 pending uploads per member (filter
  `communitykit_photos_max_pending_uploads`). Fires `communitykit_photo_uploaded`.
- AJAX `communitykit_photo_remove` (`id`, same nonce): deletes the attachment and
  its files only if it is a pending upload of the current member (else 403).
- Pending uploads (`photos-uploads.php`): attachment meta
  `_mediakit_bp_pending_upload` (= upload time); `communitykit_photos_mark_pending()`,
  `communitykit_photos_is_pending_upload( $id, $user_id )`,
  `communitykit_photos_validate_pending_uploads( $ids, $user_id, $limit )` (own
  pending images, given order, deduplicated, first `$limit`),
  `communitykit_photos_attach_pending_uploads( $activity, $ids )` (rows with
  positions 0..n, `group_id` of a group update or of the update a comment is
  on (`communitykit_photos_activity_group_id()`), clears the mark; returns the ids
  added). Daily cron `mediakit_bp_photos_cleanup_pending_uploads` →
  `communitykit_photos_cleanup_pending_uploads( $max_age = DAY_IN_SECONDS, $limit = 200 )`
  deletes pending uploads older than a day (filter
  `communitykit_photos_pending_upload_max_age`); one that is somehow in a row only
  loses its mark. Unscheduled on deactivation.
- Posting (`photos-uploader.php`): before the AJAX handlers (priority 1 on
  `wp_ajax_post_update` / `wp_ajax_new_activity_comment`, after verifying
  their nonce) and in BuddyPress's no-JS form actions
  (`bp_activity_post_update_content` / `bp_activity_post_comment_content`),
  the ids in `mediakit_bp_photo_ids[]` are validated (limit "Max files per
  post") and kept for the request. A post or comment with valid photos and no
  text gets the stand-in text `mediakit-bp-photo-post` so BuddyPress's (and the
  Wall's) "Please enter some content" checks pass; it is removed on
  `bp_activity_content_before_save` (priority 0) and from the latest update,
  and `bp_activity_type_requires_content` is false for that update. Without
  valid photos an empty post is still refused. `bp_activity_after_save`
  (`communitykit_photos_input_filter()`) attaches the photos to the first
  `activity_update` (or `activity_comment`) of the poster saved in the
  request; for updates it writes the 1.0 meta (`buddy_classic_pics_aid` =
  first photo, `buddy_classic_pics_action`) and fires `communitykit_photo_posted`
  (first photo); for both it fires `communitykit_photos_posted( $activity, $ids )`.
  No link is added to the post text any more.
- Showing: a post without text has no content block in BuddyPress, so
  `bp_activity_entry_content` prints `div.activity-inner.communitykit-photos-only`
  with the grid when `bp_activity_has_content()` is false (stream and single
  permalink). Comments: `bp_activity_comment_content` (get, priority 20, after
  BuddyPress's filters) appends `communitykit_photos_activity_grid( $photos, $comment,
  array( 'context' => 'comment' ) )` (class `mediakit-bp-photo-grid--comment`,
  max 375 px, medium images). A loop reads the rows of its posts and their
  comments in one query (`communitykit_photos_loop_item_ids()`).
- Setting: `photos_max_files` in `communitykit_settings` (default 10, 1-50;
  `communitykit_sanitize_setting()`, `communitykit_get_setting()`;
  `communitykit_photos_max_files( $context )` with filter
  `communitykit_photos_max_files`). The settings form keeps the value when it
  does not submit the field (the UI is Story 11).

Decisions:

- AJAX (admin-ajax), not REST: the rest of the module (and BuddyPress legacy)
  is admin-ajax, and it works on sites with the REST API restricted.
- Core `plupload` (the library) rather than `wp-plupload` (the media-modal
  wrapper, which pulls in `media-models`); no bundled copy.
- Comment photos get table rows but no 1.0 activity meta (1.0 never had
  comment photos, and the 1.0 Photos tab, still in use until Story 5, would
  list them as posts).
- The uploader is placed in the theme's icon row (`buddy_classic_activity_post_form_icons`)
  or, with other themes, in bp-legacy's options row (`.communitykit-photo-tools`,
  shown when the text field is focused, kept open while photos are queued).
  The old `.photos-progress` bar and `#whats-new-pic-preview` image are gone;
  `#whats-new-pic` is now a `<button>`. The 1.0 AJAX action
  `communitykit_post_picture` and the `has_pic[...]` fields are gone (only the
  1.0 script used them).
- No uploader without JavaScript (Plupload needs it); BuddyPress's no-JS
  form actions do accept `mediakit_bp_photo_ids[]` (tested over HTTP).
- Tests: `tests/integration/test-photos-uploads.php` (setting, validation,
  posting with and without text, group and comment rows, 1.0 meta, latest
  update, grid of a post without text, cleanup); e2e `other-theme.spec.js`
  (three photos, one removed with the keyboard, posted with text; photos
  without text in the stream and on the permalink; a friend's Wall and a
  group; the limit set to 2; a photo reply), the theme's `extras.spec.js`
  photo test; `tests/http/run.sh` (upload/remove security, ownership, posting,
  the no-JS form actions).

Theme (Buddy Classic 1.1.0), in parallel: migration from BuddyBoss 4.x (custom CSS
→ Additional CSS, slider shortcode, featured image size, 4.x child themes),
styles for the new screens in both styles, tests with `buddyboss-4.3.4`.

Done (theme, December 2026). Checked against `buddyboss-4.3.4`: same `boss_*`
options, menu locations, sidebar ids, login widget id_base and template
helpers as 3.1.3; 4.x adds the theme mods `buddyboss_custom_css`,
`buddyboss_slider_shortcode`, `buddyboss_post_featured_image_size`, the
options `buddyboss_activity_infinite` and `buddyboss_optimization_minify_css/js`,
a root-relative logo URL, pluggable `buddyboss_dequeue_styles()` and
`buddyboss_guard()`, the `BuddyBossOptions` JS object (`buddyboss_js_vars`
filter) and `buddyboss_post_featured_image_sizes()`. Decisions: Custom CSS is
appended to Additional CSS (once, under a comment); the slider shortcode,
featured image size, infinite scroll and minify switches have no Buddy
Classic equivalent and are reported as "no equivalent" instead of adding new
settings; 4.x child themes work the 3.x way (`Template: buddy-classic`,
activate again), with shims in the theme's `inc/deprecated.php`. This
plugin still stands down while 4.x is active (its `buddyboss-inc` folder and
own Slides); `buddyboss-theme.spec.js` covers 4.3.4.

### Story 4 done: the viewer

Files: `includes/photos/photos-viewer.php` (assets, viewer data, delete rules,
AJAX, the old photo page's redirect; loaded while Photos is on),
`assets/js/photo-viewer.js` (vanilla JS, no jQuery), section 1 of
`assets/css/photos.css` (additions to PhotoSwipe's styles), PhotoSwipe 5.4.4
in `assets/js/vendor/photoswipe/` (`photoswipe.esm.js`, `.esm.min.js`,
`photoswipe.css`, `LICENSE`; from the npm package's `dist/`). Removed:
PhotoSwipe 3.0.5, Klass, PhotoSwipe 3's CSS and images, the photo page
(`templates/single-picture.php`, `assets/js/photo-page.js`,
`assets/css/photo-page.css`) and the `single_pic_*` code of
`CommunityKit_Photos`; `assets/js/photos.js` keeps only the post form binding
(and a no-op `window.CommunityKitPhotosSwiper` for old callers).

Viewer data-attribute contract (for Stories 5-10; any markup, any screen):

- Gallery: any element with `data-communitykit-gallery` = a JSON object (may be
  `{}`) of defaults for every photo in it. When all its photos belong to one
  post, put the post's values here, and `data-communitykit-activity="{post or
  comment id}"` so the viewer can swap the grid after a delete. Build both
  with `communitykit_photos_viewer_gallery_attributes( $activity = null,
  $viewer_id = null )` (returns an escaped attribute string).
- Photo: a link `a[data-mediakit-bp-photo]` inside the gallery = a JSON object
  merged over the gallery's, plus `data-mediakit-bp-photo-id="{row id}"`; its
  `href` is the full-size image (fallback without JavaScript), and its `img`
  is the thumbnail (alt text and the zoom-from image). Links with `hidden`
  are part of the gallery (the "+N" photos). Wrap a tile in
  `[data-communitykit-item]` to have the wrapper removed with the link after a
  delete. Build it with `communitykit_photos_viewer_photo_attributes( $photo,
  $activity = null, $viewer_id = null )`; pass `$activity` when the gallery
  mixes posts (Uploads grid, albums, the global page) so each photo carries
  its own post's values.
- Keys. Photo (`communitykit_photos_viewer_photo_data()`, filter
  `communitykit_photos_viewer_photo_data`): `id`, `src`, `width`, `height`
  (full size), `srcset`, `download` (`wp_get_original_image_url()`),
  `canDelete`. Post (`communitykit_photos_viewer_post_data()`, filter
  `communitykit_photos_viewer_post_data`): `activityId`, `rootId` (the post a
  comment is on), `comment`, `caption` (the post's text as plain text, photo
  links removed), `permalink`, `canFavorite`, `favorite`, `replyUrl`,
  `deletesPost` (the confirm dialog warns that the post goes too),
  `photoCount` (since 1.4.0: the post's real number of photos, so the
  viewer knows which photo is the post's last even on a screen that shows
  only some of them, such as an album page; sent only with `deletesPost`
  and to the post's author or a site admin; without it the viewer counts
  the post's photos in the gallery). Missing
  keys hide their button (no `replyUrl` → no Comment, no `canDelete` → no
  Delete, no `activityId` → no Favorite).
- Scripts: the viewer loads on every front-end page while Photos is on (with
  `photos.js`); elsewhere call `communitykit_photos_enqueue_viewer()`. Clicks are
  caught on the document, so markup added later (load more, AJAX) needs no
  set-up. Ctrl/Cmd/Shift/middle clicks follow the link.
- After a delete the viewer removes `[data-mediakit-bp-photo-id]` links (and
  their `[data-communitykit-item]` or `#photos-grid .gallery-item`), replaces
  `[data-communitykit-activity]` grids with the server's new grid, updates the
  post's action, removes `#activity-{id}` / `#acomment-{id}` when the post
  went, and fires `communitykit-photo-deleted` on `document` (detail `photoId`,
  `activityId`, `postDeleted`, `fileDeleted`, `grid`, `action`, `photoCount`:
  the photos the post has left, which the viewer uses for the next delete). Screens with
  their own counts or layout listen to it.
- URLs: `?mediakit_bp_reply={id}` on a post's page opens and focuses its reply
  form; `?mediakit_bp_view={id}` opens its photos in the viewer. Both are
  removed from the address bar afterwards. The 1.0 photo page
  (`?mediakit_bp_photo_page=true`, `?mediakit_bp_photo=true` on a single activity)
  redirects (301) to `?mediakit_bp_view={id}`.

Server:

- AJAX `communitykit_photo_favorite` (`activity_id`, `favorite` 1|0) and
  `communitykit_photo_delete` (`photo_id`), `_wpnonce` for
  `communitykit_photo_viewer`, POST, logged in (403/405 otherwise). Favorite
  uses BuddyPress's `bp_activity_add_user_favorite()` /
  `bp_activity_remove_user_favorite()` on the root post after
  `bp_activity_can_favorite()` and `bp_activity_user_can_read()`; answers
  `{activityId, favorite, count}`. Delete answers as the event above.
- `communitykit_photos_user_can_delete( $photo, $user_id )`: the uploader or
  `bp_moderate` (filter `communitykit_photos_user_can_delete`).
  `communitykit_photos_delete_photo_as( $photo_id, $user_id )` does the delete
  for any caller (array or `WP_Error` with status 404/403/500; action
  `communitykit_photo_deleted_by_user`): the row goes; the 1.0 meta follows
  (`buddy_classic_pics_aid` moves to the next photo; BuddyBoss 3.x keys that
  point to the deleted image go; with the last photo all 1.0 keys and the
  stored action go); the last photo deletes the post (or the comment with its
  replies, via `bp_activity_delete_comment()`) when the deleter owns it or no
  text is left; the image is deleted only with `photos_delete_files` on and
  no other row using it.
- Setting `photos_delete_files` in `communitykit_settings` (default false). The
  settings form keeps it in a hidden field until Story 11 adds its switch.
- `communitykit_photos_viewer_image()` (1.0 photo page) is deprecated and reads
  the table. Template tag `communitykit_photo_viewer_attributes()` prints a
  1.0 Photos tab link's attributes inside the `pictures-loop.php` loop.

Decisions:

- Module loading: `photo-viewer.js` is a classic script that loads the
  PhotoSwipe module with `import()` on the first click (the `.esm.js` file
  under `SCRIPT_DEBUG`). That works on WordPress 6.4, which has no script
  module API, keeps the module off pages where nobody opens a photo, and
  lets the script be localized. When the import fails the link opens the
  image itself.
- Admins: they may delete any photo. The last photo of someone else's post
  that still has text leaves the text post in place (they can delete it with
  BuddyPress's Delete); a photo-only post goes. Owners lose the post with the
  last photo, as asked.
- Photos in a reply: Favorite and Comment act on the post the reply is on
  (BuddyPress favorites and reply forms belong to posts); the caption is the
  reply's text; deleting a reply's last photo deletes the reply when allowed
  as above.
- Labels: "Like"/"Unlike" when the Wall is on with Buddy Classic (its stream
  buttons say Like); otherwise "Favorite"/"Remove Favorite", as BuddyPress
  says. The stream's Like/Favorite button of the post follows the viewer;
  the "You like this" line under it updates on the next page load.
- The old photo page and its comment form are gone; its links redirect (301)
  to the post with the viewer open. The 1.0 Photos tab (Story 5 replaces it)
  got the attributes and opens the viewer with the photos of the page.
- Fullscreen uses the Fullscreen API on the page where the browser has it
  (not on iPhone Safari); the button is not shown otherwise.
- Look: one dark look for every theme and both Buddy Classic styles (the
  theme's FontAwesome toolbar icons for PhotoSwipe 3 are removed); 44 px
  buttons on phones; visible white-and-black focus outline.
- Story 13: a rerun of the Media migration could copy a deleted photo back
  if its Media data is still there; the 1.0 meta is already cleaned up here.
- Tests: `tests/integration/test-photos-viewer.php` (setting, permissions,
  viewer data, owner/admin/comment deletes, the files setting, 1.0 meta);
  `tests/http/run.sh` "Photo viewer" (nonce, POST only, visitors, another
  member's photo, favorite and unfavorite) and the photo page redirect; e2e
  `viewer.spec.js` (five photos, keyboard to photo 5, counter and caption,
  favorite persists, Comment focuses the reply form, Download is the
  original, owner delete updates the grid and the last photo deletes the
  post, a non-owner sees no Delete, an admin can delete), on desktop and
  phone; `other-theme.spec.js` and the theme's
  `extras.spec.js` check the dialog instead of PhotoSwipe 3's toolbar.

### Story 5 done: the profile Photos tab

What exists (plugin `includes/photos/photos-profile.php`,
`includes/photos/photos-list.php`, `assets/js/photo-list.js`, templates
`members/single/photos/uploads.php` and `photos/list.php`):

- Settings in `communitykit_settings`: `photos_slug` (default `photos`; a URL
  slug, BuddyPress's own tab slugs fall back to `photos`, filter
  `communitykit_photos_reserved_slugs`) and `photos_layout` (`grid`, the default,
  or `posts`; filter `communitykit_photos_layout`). The settings form keeps both
  as they are (unsent non-switch values are kept) until Story 11 adds fields.
  `COMMUNITYKIT_PHOTOS_SLUG` is defined from the setting on load; a
  `COMMUNITYKIT_PHOTOS_SLUG`, `BUDDY_CLASSIC_PICS_SLUG` or `BUDDYBOSS_PICS_SLUG`
  the site defines itself still wins. `communitykit_photos_slug()` reads it.
- Migration step `photos_slug` (schema version 4) stores `pictures` when the
  site had the 1.0 tab: an older version ran with Photos on, Photos 1.0 /
  BuddyBoss 3.x photo meta exists, or a BuddyBoss 3.x / pre-split Buddy
  Classic switch had Photos on. Other sites store nothing and get `photos`;
  until the migration ran, a site with stored version 1-3 reads `pictures`
  (`communitykit_photos_default_slug()`). The settings step no longer writes a
  slug so this step can decide.
- Nav: "Photos <span class="count">N</span>" (`no-count` at 0), CSS id
  `pictures` (`#pictures-personal-li`, `#user-pictures`, as Photos 1.0 and
  the themes' CSS expect), position 80. N is `communitykit_photos_count(
  $user_id, $viewer_id = null )`: the photos that viewer may see, replies
  included, without spam posts, posts hidden from the sitewide stream (except
  group posts, the owner and admins) and missing images.
- Subnavs come from `communitykit_photos_member_subnavs( $user_id )`: slug =>
  `name`, `position`, `screen_function`; the first is the default and Story 5
  has only `my-gallery` ("Uploads"). **Story 6 adds Albums** with the filter:

      add_filter( 'communitykit_photos_member_subnavs', function ( $subnavs ) {
          $subnavs['albums'] = array( 'name' => __( 'Albums', ... ), 'position' => 20, 'screen_function' => 'communitykit_photos_albums_screen' );
          return $subnavs;
      } );
      function communitykit_photos_albums_screen() {
          communitykit_photos_load_screen( 'members/single/photos/albums' );
      }

  The Toolbar (My Account > Photos) lists the same subnavs (ids
  `my-account-photos`, `my-account-photos-uploads`, then
  `my-account-photos-{slug}`). `communitykit_photos_load_screen( $part )` prints
  the template part (BuddyPress template stack, theme-overridable) inside
  `members/single/plugins` (filter `communitykit_photos_template`).
  `communitykit_photos_member_url( $user_id, $path = array() )` builds tab URLs.
- Listings, for reuse by albums, groups and the global page:
  `communitykit_photos_list( array( 'context' => ..., 'params' => array(...),
  'layout' => 'grid'|'posts', 'id' => 'photos-grid', 'label' => ...,
  'empty' => ..., 'count_target' => CSS selector ) )` prints
  `photos/list.php`: a `#photos-grid` gallery (tiles carry the Story 4 viewer
  attributes; the page's photos are one gallery) or BuddyPress
  `activity/entry` items in `div.activity > ul#activity-stream`, then a
  "Load more" link (`?mediakit_bp_page=N`, works without JavaScript) that
  `photo-list.js` turns into a button (AJAX action `communitykit_photo_list`,
  focus on the first new item, announced in a status line). Contexts are
  named query presets: `member` (`user_id`) is built in; Stories 6-8 add
  `album`, `group`, `global` with `communitykit_photos_list_query_args` (return
  `communitykit_get_photos()` arguments, or null when the parameters are not
  valid). Privacy (`viewer_id` of the current user), `visible_posts`, order
  and paging are always added after the filter, so an AJAX caller cannot
  widen them. Per page: 20 (filter `communitykit_photos_list_per_page`, at most
  100). Tile markup: filter `communitykit_photos_list_grid_item`. JS:
  `window.CommunityKitPhotoList.refreshAll()` reloads page 1 (called after a post
  with photos), and the count follows a `communitykit-photo-deleted` event.
- Data layer: `communitykit_get_photos()` gained `visible_posts`,
  `exclude_comments` and `fields => 'activity_ids'` (one row per post, newest
  photo first, `total` counts posts).
- On your own tab the post form (with the uploader) is above the grid; a new
  post refreshes the listing. Buddy Classic shows its post form there through
  `buddy_classic_extras_is_photos_screen()` (theme `inc/extras.php`).
- Redirects (301, on `bp_actions`): `/members/{name}/pictures/...` and
  `/members/{name}/photos/...`, whichever is not the current slug (filter
  `communitykit_photos_old_slugs`; a slug another tab uses is skipped), go to
  the same subpath under the current slug with the query string kept.
- Members directory: `bp_get_member_latest_update` puts "posted a photo" /
  "posted N photos" (linked to the post) before the text, or alone for a
  photo-only post; only the photos the viewer may see count.
- Template override contract: themes override
  `buddypress/members/single/photos/uploads.php` or `buddypress/photos/list.php`.
  A theme's `buddypress/members/single/pictures-loop.php` (the Photos 1.0
  override) still replaces the whole Uploads screen; the plugin's own copy is
  now a wrapper that loads `members/single/photos/uploads`.
  `communitykit_photos_grid_content()` (used by such copies) now reads the
  photos table, 15 per page as before.

Decisions:

- The nav's CSS id stays `pictures` whatever the slug, so theme CSS and
  child themes keep working.
- Both well-known slugs redirect, so a site that renames its tab keeps old
  links working, and so does a fresh site whose members typed `/pictures/`.
- The tab hides spam posts, posts hidden from the sitewide stream (outside
  groups) and photos whose image is gone (the privacy note above). The BP
  Activity Privacy plugin's per-post levels are no longer applied to the
  tab (Photos 1.0 did); the photo/album privacy of Story 1 is.
- Photos in replies count and show in the grid (they are the member's
  uploads); the `posts` layout lists posts only, as an activity stream does.
- The grid shows 20 per page (Photos 1.0: 15, kept for 1.0 template copies).
- Tiles are square crops (`buddy_classic_pic_med`), three or more per row on
  phones, in a CSS grid that overrides the 1.0 floats.
- With other themes the BP Legacy profile header nav shows the count with
  BuddyPress's own styles; in twentytwentyfour axe reports low contrast on
  the selected tab's count bubble (BuddyPress's CSS, as for any selected tab
  with a count).
- Tests: `tests/integration/test-photos-profile.php` (settings, migration
  detection, counts per viewer, listings, data layer, latest update, URLs);
  `tests/http/run.sh` (tab, count, redirect); e2e `photos-tab.spec.js` at
  both widths (count and grid, privacy, load more with and without JS,
  viewer, posting from your tab, `posts` layout, slug change and redirects,
  Toolbar, members directory); the theme's `extras.spec.js` checks the tab
  with Buddy Classic in both styles.

### Story 6 done: albums on member profiles

What exists (plugin `includes/photos/photos-albums.php`,
`assets/js/photo-albums.js`, section 4 of `assets/css/photos.css`, templates
`members/single/photos/albums.php`, `photos/albums.php`,
`photos/album-card.php`, `photos/album.php`, `photos/album-form.php`,
`photos/album-delete.php`):

- Setting `photos_albums` in `communitykit_settings` (default on; filter
  `communitykit_photos_albums_enabled`, read by `communitykit_photos_albums_enabled()`).
  The settings form sends it as a hidden field with its current value until
  Story 11 adds the switch. While off there is no Albums subnav, the screens
  are 404s, nobody creates or moves, and the viewer and posts get no move
  button. Album privacy still applies to the photos.
- Subnav `albums` ("Albums", position 20) through
  `communitykit_photos_member_subnavs`, screen `communitykit_photos_albums_screen()`;
  the Toolbar gets `my-account-photos-albums`. Addresses (all under
  `{member}/{photos-slug}/albums/`): the directory; `{id}/` an album;
  `?album=new` the create form; `?album={id}` the edit form; `?delete={id}`
  the delete confirmation. `communitykit_photos_member_albums_route( $user_id,
  $variables, $query )` decides, for the current user, which of `directory`,
  `album`, `create`, `edit`, `delete` or `404` an address is: an unknown,
  hidden or group album, another member's album under this member's address,
  extra path parts, or a form the visitor may not use are all 404s (BuddyPress
  `bp_do_404()`), so the forms don't reveal that an album exists.
- URLs: `communitykit_photos_member_albums_url( $user_id )`,
  `communitykit_photos_album_directory_url( $album )` (filter; `''` for group
  albums until Story 7 adds theirs), `communitykit_photos_album_url( $album )`
  (filter; `{directory}{id}/`), `..._album_edit_url()`, `..._album_delete_url()`,
  `..._album_create_url( $directory_url )`.
- Permissions, each with a filter of the same name (Story 7 adds group rules
  there): `communitykit_photos_user_can_create_album( $owner_id, $group_id = 0,
  $user_id = null )` (own profile, may upload; 0 for any group album);
  `..._user_can_edit_album( $album, $user_id )` (creator or `bp_moderate`; also
  delete); `..._user_can_post_to_album()` (a profile album's creator);
  `..._user_can_move_photo( $photo, $user_id )` (uploader or admin, photos
  without a group); `communitykit_photos_album_accepts_photo( $album, $photo )`
  (same owner outside groups, or the same group);
  `communitykit_photos_move_targets( $photo )` (filter; the uploader's profile
  albums by title, minus those that don't accept the photo). Privacy choices:
  `communitykit_photos_album_privacy_options( $is_group_album )` (filter; Friends
  only while the Friends component is active; `grouponly` only for group
  albums); labels `communitykit_photos_album_privacy_label( $album )`.
- Actions for any caller, which check rights and values and return
  `WP_Error`s with a `status`: `communitykit_photos_album_save( $input, $owner,
  $album_id = 0, $user_id = null )` (input `title`, `description`, `privacy`,
  `cover`; error codes are the field names, or `forbidden` / `missing`);
  `communitykit_photos_album_delete_as( $album_id, $user_id )` (photos stay, in no
  album; no file is touched); `communitykit_photos_move_as( $photo_id, $album_id,
  $scope = 'photo'|'post', $user_id )` (album 0 = out of any album; every
  photo must be movable and accepted, or nothing moves). Story 7's group forms
  can call these directly.
- Form handling on `bp_actions` (priority 5), field `mediakit_bp_album_action`
  = `save` | `delete`, nonces `communitykit_album_save_{id|new}` and
  `communitykit_album_delete_{id}`. A POST the user may not make, or with a bad
  nonce, is a 403 (`wp_die`); invalid values show the form again with an
  error summary (`role="alert"`, links to the fields) and `aria-invalid` /
  `aria-describedby` on each field; success sets a BuddyPress message and
  redirects (to the album after saving, to the directory after deleting).
  `communitykit_photos_albums_state()` holds the route, errors and sent values
  for the templates (`communitykit_photos_albums_template_args()`).
- Directory: `communitykit_photos_albums_directory( array( 'query' =>
  communitykit_get_albums() arguments (user_id, group_id), 'base_url',
  'per_page' => 20, 'label', 'empty', 'create_url', 'show_owner' ) )` lists
  the albums the current user may see, newest first, as cards
  (`photos/album-card.php`: cover, title, "N photos", privacy, short
  description, created date, optional owner), with `paginate_links()` pages in
  a `nav` (`?mediakit_bp_albums_page=N`; Media's `grpage` is read too), 20 per
  page (filter `communitykit_photos_albums_per_page`, at most 100). Works without
  JavaScript. Covers: `communitykit_photos_album_cover_html( $album, $size )`
  (filter; the chosen photo, else the newest, else a placeholder icon). The
  count is the data layer's album stats (all photos in the album, as Media
  showed), so it can differ from what a visitor sees inside when some posts
  are hidden.
- Album page (`photos/album.php`): "All albums" link, title, "N photos",
  "Visible to: …", created date, description, Edit / Delete for those who
  may, then for the owner the post form, then `communitykit_photos_album_photos(
  $album )` = `communitykit_photos_list()` with the context `album` (`album_id`;
  `communitykit_photos_list_query_args` returns null for an album the viewer may
  not see), the profile's layout setting, the viewer and "Load more".
  Posting: the form gets a hidden `mediakit_bp_album_id` (filter
  `communitykit_photos_album_for_post_form` lets group album pages set theirs),
  `photos.js` adds it to BuddyPress's `post_update` AJAX request, and on
  `communitykit_photos_posted` the post's photos go into the album when the
  `post_update` nonce is valid and the poster may post into it.
- Moving: `window.CommunityKitAlbumMove.open( { photoId, scope: 'photo'|'post'|
  'choose', trigger, container } )` opens a modal `<dialog>` (focus inside,
  Escape and Cancel close it and return focus to the trigger; an album list
  with "No album", and a "This photo / All N photos of this post" choice for
  `choose`) and resolves with the result. AJAX actions
  `communitykit_photo_move_targets` and `communitykit_photo_move` (nonce
  `communitykit_photo_move`, logged in only) check the same rights as
  `communitykit_photos_move_as()`. Two triggers: the viewer's "Move to
  album" button (`canMove` and `albumId` added to the viewer data through
  `communitykit_photos_viewer_photo_data`; scope `choose`) and an "Album" button
  in the post's meta (`.mediakit-bp-album-button`, scope `post`). That
  button has `hidden` and is shown by CSS only once the script runs
  (`html.communitykit-albums-js`), so it is never a dead button without
  JavaScript. After a move a `communitykit-photos-moved` event fires; the album
  page updates its count and removes moved-out tiles (the posts layout
  reloads its list).
- Template override contract: themes override any of the six templates above
  under `buddypress/`. `photos/albums.php` and `photos/album-card.php` are
  shared with Stories 7 and 8; `photos/album.php`, `album-form.php` and
  `album-delete.php` receive `album`, `errors`, `values`, `directory_url`
  and `can_*` in `$args`.

Decisions:

- 404, not 403, for screens the visitor may not use (forms, hidden albums), as
  for any hidden BuddyPress item; 403 only for forged POSTs and AJAX requests.
- Delete asks on its own page (`?delete={id}`, a POST form with a nonce), so it
  works without JavaScript and needs no `confirm()`.
- Site admins may edit, delete and move, but not create albums on another
  member's profile (the brief: "Create album" for the owner). They can't move
  photos into albums that aren't the uploader's own.
- An album is a profile album or a group album and photos never cross: a
  profile photo goes only into its uploader's profile albums, a group photo
  only into that group's albums (Story 7). Group photos have no move button
  yet.
- The viewer's move button waits for PhotoSwipe's opening animation to end
  before it opens the dialog: a modal dialog opened during the animation
  stalls it and PhotoSwipe's keyboard handling never binds. When the open
  photo leaves the page (moved out of the album), the viewer closes without
  the zoom-out animation.
- No theme CSS was needed for the screens: checked in both Buddy Classic
  styles and twentytwentyfour at 1440 and 390 px. The theme's `extras.css`
  (both styles) makes the post's "Album" button look like the other meta
  links and keeps it hidden without JavaScript in the 3.0 style's phone CSS,
  which makes every button a block. In twentytwentyfour BuddyPress's
  `#buddypress .standard-form label` rule needed overriding for the cover
  picker.
- Tests: `tests/integration/test-photos-albums.php` (setting and subnav,
  privacy options, form validation, the permission matrix for owner, admin,
  friend, other member and visitor, every route, moving in and out, posting
  into an album with and without the nonce, the album listing per viewer,
  deleting keeps photos); e2e `albums.spec.js` at both widths (creating with
  each privacy and the form errors, pages, editing title, privacy and cover,
  posting on the album page, the viewer and the Album button including a
  forged request and an admin move, delete, who sees which album, 404s, forms
  and forged POSTs per user); `photos-tab.spec.js` checks the subnav and the
  Toolbar item; the theme's `extras.spec.js` checks the Album button in both
  styles at both widths.

### Story 7 done: group photos and group albums

What exists (plugin `includes/photos/photos-groups.php`,
`includes/photos/class-communitykit-group-photos.php`, templates
`groups/single/photos.php`, `groups/single/photos/uploads.php`,
`groups/single/photos/albums.php`; the album pieces of Story 6 are reused):

- Settings `photos_groups` and `photos_group_albums` in `communitykit_settings`
  (both default on; filters `communitykit_photos_groups_enabled` and
  `communitykit_photos_group_albums_enabled`, read by the functions of the same
  name). Group albums need Group photos and Albums (`photos_albums`) on too.
  The settings form sends both as hidden fields until Story 11 adds switches.
  While Group photos is off there is no tab and every address under it is a
  404; while group albums are off there is no Albums subnav, the album screens
  are 404s, nobody creates, edits, posts into or moves into group albums, and
  "Who may create albums" is not shown. Album privacy still applies.
- The tab is a `BP_Group_Extension` (`CommunityKit_Group_Photos`), not the BP 12+
  API: it works on every BuddyPress version the plugin supports, and
  BuddyPress then adds the tab, routes `/groups/{group}/{photos-slug}/...` to
  it and guards it like the group's other tabs (everyone in public groups,
  members in private and hidden groups, `bp_moderate` everywhere). It is
  registered on `bp_init` 5, has no create step or Manage screen, slug
  `communitykit_photos_slug()`, position 105, and overrides `_register()` to
  name the tab `communitykit_photos_group_nav_name()` = "Photos
  <span class="count">N</span>" (`no-count` for 0, as on the profile tab)
  once the group is known, and `_display_hook()` to `bp_do_404()` on
  addresses it does not know. The nav item is `#nav-{slug}-groups-li`.
  `communitykit_photos_group_count( $group_id, $viewer_id )` counts the photos
  the viewer may see (album privacy, hidden and spam posts), 0 when the viewer
  may not see the group (`communitykit_photos_group_is_visible()`).
- Subnav (`communitykit_photos_group_subnav()`, from
  `communitykit_photos_group_subnavs( $group_id )`, filter of the same name):
  `uploads` ("Uploads", the default, so `{slug}/` shows it) and `albums`
  ("Albums") as a `nav` list with `aria-current` (li ids
  `photos-{subnav}-groups-li`). Addresses: `{group}/{slug}/uploads/`,
  `albums/`, `albums/{id}/`, `albums/?album=new`, `albums/?album={id}`,
  `albums/?delete={id}`. `communitykit_photos_group_route( $group_id,
  $variables, $query )` decides, for the current user, which of `uploads`,
  `directory`, `album`, `create`, `edit`, `delete` or `404` an address is (an
  unknown, hidden or other group's or profile album, extra parts, a form the
  user may not use, a group the user may not see, or the feature off are
  404s). It feeds the Story 6 form handler through the
  `communitykit_photos_albums_current_route` filter (the route now carries
  `owner` = `user_id`/`group_id` and `directory_url`), so saving and deleting
  group albums use the same code, nonces and messages; deleting a group album
  says its photos are still in the group's uploads. URLs:
  `communitykit_photos_group_url( $group, $path )`,
  `communitykit_photos_group_albums_url( $group )`;
  `communitykit_photos_album_directory_url()` returns the group's for group
  albums.
- Uploads: `communitykit_photos_group_uploads( $group_id )` =
  `communitykit_photos_list()` with the context `group` (`group_id`; null query
  for a group the viewer may not see), the profile's layout setting, the
  viewer and "Load more"; new posts update the tab's count. Members who may
  post in the group (`communitykit_photos_group_user_can_post()`, filter of the
  same name: logged in, may upload, a member and not banned) get the post form
  above the grid. Because the Legacy pack and the theme print the hidden
  `whats-new-post-object`/`whats-new-post-in` fields only on the group's
  home, the plugin prints them on `bp_activity_post_form_options` on the
  Photos screen, so photos posted there belong to the group (`group_id`).
- Group albums: the Story 6 directory, cards, album page, form and delete
  confirmation, with `show_owner`, the `grouponly` privacy and the group's
  directory URL. Rights, through the Story 6 permission filters (hooked at
  priority 5):
  - create: site admins always; else a member who may upload and is included
    by the group's "Who may create albums"; the album is the creator's;
  - edit and delete: the creator, the group's admins and mods, site admins;
  - post into an album (the album page's form): a member who may post in the
    group and may see the album;
  - move a group photo: site admins, the group's admins and mods, and its
    uploader while still a member, when they may see the photo; targets are
    the group's albums the user may see (`communitykit_photos_move_targets`),
    and the dialog's "Create an album" link (new filter
    `communitykit_photos_move_create_url`) goes to the group's create form for
    those who may create there. `communitykit_photos_move_as()` also refuses a
    group album the mover may not see; group photos never go into profile
    albums or another group's albums (`communitykit_photos_album_accepts_photo()`).
- "Who may create albums": group meta `mediakit_bp_album_creators` =
  `members` (default) | `mods` | `admins`
  (`communitykit_photos_album_creators( $group_id )`, filter of the same name;
  labels `communitykit_photos_album_creator_options()`). A fieldset "Group
  Albums" in Manage > Settings (`bp_after_group_settings_admin`) and in the
  creation step's Settings (`bp_after_group_settings_creation_step`), for
  group admins and site admins, with its own nonce
  (`communitykit_album_creators_{group_id}` in `communitykit_album_creators_nonce`);
  saved on `groups_group_settings_edited` and
  `groups_create_group_step_save_group-settings`.
- Group deletion is as Story 1 built it (the group's photos and albums rows go,
  files stay). A member who leaves keeps their photos and albums in the group.
- Template override contract: `groups/single/photos.php` (subnav, then the
  screen), `groups/single/photos/uploads.php` and
  `groups/single/photos/albums.php` (picks the Story 6 template for the
  view; arguments from `communitykit_photos_group_albums_template_args()`).

Decisions:

- A member who leaves a group can no longer move their photos there (they are
  not a member), and the group's admins and mods may move any photo of the
  group, as they may edit its albums.
- Any member who may see a group album may post into it (Media let every
  member add photos to group albums); "Who may create albums" limits only
  creating.
- Site admins may always create group albums, whatever the group's setting.
- The theme's phone carousel gives the tab the photos icon for the `photos`
  and `pictures` slugs only (both styles), like the profile tab.
- No other theme CSS was needed: checked in both Buddy Classic styles and
  twentytwentyfour at 1440 and 390 px.
- Tests: `tests/integration/test-photos-groups.php` (settings and their
  combinations, visibility and counts per viewer in public, private and
  hidden groups, every route, the permission matrix for site admin, group
  admin, mod, member, banned member, former member, non-member and visitor
  under each "Who may create albums", posting, moving within the group only,
  saving the setting with and without the nonce and right, leaving a group);
  e2e `group-photos.spec.js` at both widths (a public group's tab for a
  visitor with count, grid and viewer; a private group hidden from
  non-members including the addresses and AJAX; posting from the tab; a
  group-only album; "Who may create albums" with a forged request; the
  setting at the creation step (`@slow`); a group admin editing and deleting
  another member's album; moving within the group only; the settings
  switching the tab and Albums off). The theme's `extras.spec.js` checks the
  tab's count, subnav, posting and the phone icon in both styles.

### Story 8 done: the global photos page

What exists (plugin `includes/photos/photos-page-rewrites.php`, loaded
always; `includes/photos/photos-global.php`, loaded while Photos is on;
templates `photos/global.php`, `photos/global/photos.php`,
`photos/global/albums.php`; the listing, directory, cards and post form of
Stories 3-7 are reused):

- Setting `photos_page` in `communitykit_settings`: a page id, 0 (default) =
  no photos page (`communitykit_sanitize_setting()` keeps only ids of pages).
  The settings form keeps the stored value until Story 11 adds a page
  dropdown. `communitykit_photos_page_id()` (filter of the same name) is the
  id while the page is published and is neither the posts page nor a
  BuddyPress directory page, else 0. It does not check Photos;
  `communitykit_photos_is_global_page()` (Photos on) asks whether the current
  page is it.
- The page keeps its own content; the plugin appends to `the_content`
  (priority 100, after shortcodes, so nothing in members' posts runs as a
  shortcode) for the page itself in the main query, once per request, not
  inside `get_the_excerpt` and not before a protected page's password. It
  prints `photos/global.php` = `div#buddypress.communitykit-global-photos`
  with the tabs (`communitykit_photos_global_nav()`: BuddyPress's legacy
  second-level tab markup, `role="navigation"` labelled "Photos and
  albums", real links, `aria-current="page"` and `current selected` on the
  current one, li ids `photos-all` / `albums-personal` as in Media) and
  then `photos/global/{photos|albums}.php`. Views:
  `communitykit_photos_global_views()` (filter of the same name; All Albums
  only while Albums is on; one view = no tabs), the current one
  `communitykit_photos_global_view()` ('' off the page), addresses
  `communitykit_photos_global_url( $view, $page )`.
- All Photos: for members who may upload, BuddyPress's post form (the
  theme's or bp-legacy's `activity/post-form`; a normal profile post, or a
  group through "Post in"), then `communitykit_photos_global_photos()` =
  `communitykit_photos_list()` with the context `global` (no parameters;
  `communitykit_photos_list_query_args` returns `array()`, or
  `group_id => 0` while "Group photos" is off, and null without a photos
  page, so "Load more" answers 400 then), the "Photo layout" setting,
  "Load more", the viewer, and the refresh after posting from Story 5.
- All Albums: `communitykit_photos_global_albums()` =
  `communitykit_photos_albums_directory()` with `show_owner`, profile albums
  only while "Group albums" is off, and pages at `{page}/albums/page/{n}/`
  (new directory argument `page_format`, e.g. `page/%#%/`; page 1 is the
  directory itself). Cards link to the album's own profile or group
  address (`communitykit_photos_album_url()`).
- Addresses: `{page}/albums/` and `{page}/albums/page/{n}/` through rewrite
  rules built in `rewrite_rules_array` from the page's current path
  (`get_page_uri()`, so nested pages work) and the settings of that moment,
  put first; query vars `mediakit_bp_photos_view` (`albums`) and
  `mediakit_bp_albums_page` (the same name as every album directory's page
  argument). With plain permalinks there are no rules and the same query
  vars are query arguments (`?page_id={id}&mediakit_bp_photos_view=albums`).
  For a page that is the static front page the address keeps the page's
  path (`/{path}/albums/`), and `redirect_canonical` is stopped for the
  page's views (WordPress would send them to `/`); nothing else is changed
  about canonical redirects. Rules are dropped (`delete_option(
  'rewrite_rules' )`, rebuilt by the next request that needs them) when
  `photos_page` or `photos` changes in the settings (also when the option
  is added or deleted, e.g. by the Story 13 migration), when the page or a
  parent gets another slug or parent, when the page is published or leaves
  publication, on activation and deactivation, and when the migration
  finishes a run.
- Other: body classes `communitykit-photos-page` and
  `communitykit-photos-page-{photos|albums}`; All Albums while Albums is off
  is a 404 (`template_redirect`, without WordPress's guess redirect); on
  the page BuddyPress loads its template pack assets
  (`bp_enqueue_assets_in_bp_pages_only`) and @mention suggestions. Buddy
  Classic shows its post form there through
  `buddy_classic_extras_is_photos_screen()`, which now also asks
  `communitykit_photos_is_global_page()` (theme `inc/extras.php`).
- Privacy: `visible_posts` (see Privacy above) now also drops photos of
  replies on spam posts, centrally; the global listing, the album
  directory and the counts use the Story 1 rules with the current viewer,
  as the profile and group tabs do.
- Template override contract: themes override `buddypress/photos/global.php`,
  `buddypress/photos/global/photos.php` or `buddypress/photos/global/albums.php`
  (and the shared `photos/list.php`, `photos/albums.php`,
  `photos/album-card.php`). Story 12 can load a child theme's
  `buddyboss-media/global-media.php` / `global-media-albums.php` in place of
  the two view parts.

Decisions:

- Appended after the page's content (keeps an intro text), as Media did.
- Media's `{page}/{x}/page/{n}` pattern is covered for `albums` only; other
  `{page}/{x}/` addresses are WordPress's own (a child page or a 404).
  All Photos pages with "Load more" (`?mediakit_bp_page=N` without
  JavaScript), as everywhere else.
- While "Group photos" is off the page lists no group photos (the feature
  is off, as its tab is), and while "Group albums" is off no group albums.
- The post form keeps bp-legacy's "Post in" choice (My Profile by default),
  as the activity page and Media's page do.
- Not done: albums of members marked as spammers are still listed (their
  photos are hidden, because BuddyPress marks their posts as spam);
  BuddyPress hides such profiles, so the card's link leads to a 404.
- No theme CSS was needed: checked in both Buddy Classic styles and
  twentytwentyfour at 1440 and 390 px, as a visitor and logged in. One
  plugin rule in `photos.css` clears the view below the tabs, because
  Buddy Classic floats `div.item-list-tabs` at phone width and the post
  form otherwise covered the tabs (found by the theme's phone e2e run).
- Tests: `tests/integration/test-photos-global.php` (the setting and which
  pages qualify, rules for a nested page and their matching, query vars,
  flushing on each trigger, plain-permalink addresses, All Photos per
  viewer (visitor, member, friend in a private group, owner, admin) with
  logged-in/friends/only-me albums, public and private groups, spam,
  hidden posts and replies on spam posts, newest first, "Group photos"
  off, no photos page; All Albums per viewer, group-only albums, "Group
  albums" off, card links and page links; views, content, excerpt, body
  class, assets); e2e `global-photos.spec.js` at both widths (visitor,
  member, friend and owner see the right photos, viewer, "Load more" and
  the AJAX listing, All Albums per viewer with links to profile and group
  albums, album pages at `/albums/page/2/`, posting from the page as a
  profile post, a nested page, plain permalinks, the setting at 0, Albums
  off); the theme's `extras.spec.js` checks the page, its tabs, posting
  and All Albums in both styles at both widths.

### Story 9 done: tagging and notifications

What exists (plugin `includes/photos/photos-tags.php`, loaded while Photos
is on; `assets/js/photo-tags.js`; section 5 of `assets/css/photos.css`;
the "N others" focus helper in `assets/js/photos.js`; Buddy Classic styles
the buttons in `css/extras.css` and the 3.0 style's `extras.css`):

- Setting `photos_tagging` in `communitykit_settings`, default **on** (Media's
  `enable_tagging` defaulted to off; tagging here only ever reaches friends
  who may see the post, each post is opt-in by its poster, and the tagged
  member can remove the tag, so on is a safe default for new sites; Story
  13 maps Media's `enable_tagging` (`yes` → true, absent → false) for sites
  that move). `communitykit_photos_tagging_enabled()` (filter of the same name)
  = the setting and the Friends (and Activity) component. The settings
  form sends it as a hidden field until Story 11 adds the switch. While
  it is off: no buttons, no "with …" in actions, the notification
  component is not registered (BuddyPress then neither lists nor counts
  the notifications), the AJAX actions answer 403; tags and notifications
  stay stored.
- Which posts carry tags (`communitykit_photos_taggable_activity( $activity )`):
  `activity_update` items (profile posts, group updates, Wall posts on a
  friend's profile) with photo rows, not spam. Not replies with photos
  (Media tagged posts only, too).
- Rules, each with a filter of the same name:
  `communitykit_photos_user_can_tag( $activity, $user_id )` = the poster, while
  tagging is on and they may upload (not a spammer); site admins don't tag
  in others' posts. `communitykit_photos_member_can_be_tagged( $activity,
  $member_id )` = a confirmed friend of the poster (never the poster), an
  existing non-spammer, who did not remove their own tag from this post,
  and who may see it: `communitykit_photos_tag_user_can_see( $activity,
  $user_id )` (not spam; posts hidden from the stream outside groups only
  for their poster; private/hidden groups for members; at least one photo
  the member may see under the Story 1 album/group rules; the poster and
  site admins always). Checked on the server on every save, not only in
  the picker.
- API: `communitykit_photos_get_tags( $activity_id )` (int[], tagging order),
  `communitykit_photos_get_untagged( $activity_id )`,
  `communitykit_photos_set_tags( $activity_id, $member_ids, $user_id )` →
  `array{tags, added, removed}` | `WP_Error` (`missing` 404, `forbidden` 403,
  `too_many` / `not_taggable` 400; all or nothing; members tagged before
  stay even if they no longer qualify), `communitykit_photos_remove_tag(
  $activity_id, $member_id, $user_id )` → true | `WP_Error`,
  `communitykit_photos_tag_candidates( $activity, array( search, page, per_page ) )`
  (the poster's friends who may be tagged, `BP_User_Query` alphabetical,
  20 per page), `communitykit_photos_display_tags( $activity_id, $viewer_id )`,
  `communitykit_photos_tags_text( $tags, $viewer_id )`,
  `communitykit_photos_max_tags()` (50, filter of the same name). Action
  `communitykit_photos_tags_updated( $activity_id, $tags, $added, $removed,
  $user_id )`.
- Action text: through the Story 2 filter `communitykit_photos_activity_action`,
  so the stream, the posts layout, the 1.0 grid and the viewer's refreshed
  action all get it: "X posted a photo with A", "with A and B", "with A, B
  and C", "with A, B and N others"; the viewer, when tagged, is "you" and
  first. Names link to profiles; spammers and deleted members are left
  out. BuddyPress prints actions through `wp_kses()` with
  `bp_activity_action_allowed_html()` (span: class only; WordPress 7.2's
  kses does not filter an explicit allow-list), so "N others" is
  `span.mediakit-bp-tagged__others` holding `span.mediakit-bp-tagged__names`
  (screen-reader text: ": D and E"), shown as a tooltip under the action on
  hover and focus; `photos.js` gives the span `tabindex="0"` (also for
  posts added later, with a MutationObserver).
- UI: in the post's meta (`bp_activity_entry_meta`),
  `.mediakit-bp-tag-button[data-communitykit-tag-activity]` "Tag friends"
  for the poster (with at least one friend) and
  `button.mediakit-bp-untag-button[data-mediakit-bp-untag-activity]` "Remove tag"
  for a tagged member; both `hidden` until `photo-tags.js` adds
  `html.communitykit-tags-js` (the script is enqueued for logged-in members on
  every front-end page while tagging is on, so posts added later work).
  The dialog (`window.CommunityKitPhotoTags.open( { activityId, trigger } )`) is
  a modal `<dialog>` labelled by its title and described by its intro: the
  current tags as a list with "Remove {name}" buttons, a labelled search
  field (300 ms debounce, Enter searches at once), the friends as a
  fieldset "Friends" of labelled checkboxes with avatars, "Show more
  friends" (focus to the first new one), a `role="status"` line ("N
  friends found", "No friend matches your search.", "There is no friend
  to tag in this post.", "{name} removed.", errors as `role="alert"`), Save
  and Cancel; Escape and Cancel close it, focus returns to the button.
  It takes the move dialog's look (class `communitykit-album-dialog` too),
  44 px targets, and scrolls its list at phone width. After saving, the
  post's action is replaced with the server's and
  `mediakit-bp-photo-tags-saved` fires on `document`.
- AJAX (admin-ajax, POST, logged in, nonce `communitykit_photo_tags` in
  `_wpnonce`, tagging on, else 403/405): `communitykit_photo_tag_friends`
  (`activity_id`, `search`, `page` → `{activityId, members[{id,name,avatar}],
  total, page, hasMore, tagged (page 1)}`), `communitykit_photo_tags_save`
  (`activity_id`, `members[]` → `{activityId, tags, added, removed, action}`),
  `communitykit_photo_untag` (`activity_id`; the current member's own tag →
  `{activityId, action}`). Errors carry `code` and `message`.

**Storage (Story 13 copies Media's tags into it):**

- Activity meta `mediakit_bp_tagged_member` on the post: **one row per
  tagged member**, `meta_value` = the user id (as a string), rows in the
  order the members were tagged (meta_id). One row per member (not a
  serialized array like Media's `bboss_media_tagged_friends`) so a member's
  tags can be found by value (`deleted_user` cleanup; GDPR export in Story
  11). Write with `bp_activity_add_meta( $activity_id,
  COMMUNITYKIT_TAG_META, (string) $user_id )`, never twice for one member.
- Activity meta `mediakit_bp_untagged_member`: one row per member who removed
  their own tag (they can't be tagged in that post again). Media has no
  equivalent; the migration writes none.
- Migration recipe: for each activity with `bboss_media_tagged_friends`
  (an array of user ids; skip ids that are not existing users, the poster,
  duplicates and ids already in `mediakit_bp_tagged_member`), add one row per
  id in the array's order. Don't re-check friendship or visibility (Media
  didn't either; the display and the notification link check visibility
  when shown). Only for activities that still exist.

**Notifications (Story 13 converts Media's):**

- Ours: `component_name` = `mediakit_bp_photos` (constant
  `COMMUNITYKIT_TAG_NOTIFICATION_COMPONENT`; fixed, not the configurable tab
  slug), `component_action` = `mediakit_bp_photo_tagged`
  (`COMMUNITYKIT_TAG_NOTIFICATION_ACTION`), `user_id` = tagged member,
  `item_id` = the post's activity id, `secondary_item_id` = the poster.
- Media's: `component_name` = `photos` (`buddyboss_media_default_component_slug()`,
  always `photos` whatever its tab slug), `component_action` =
  `buddyboss_media_tagged`, same `user_id` / `item_id` / `secondary_item_id`
  meaning. Conversion: `UPDATE {bp_notifications} SET component_name =
  'mediakit_bp_photos', component_action = 'mediakit_bp_photo_tagged' WHERE
  component_name = 'photos' AND component_action = 'buddyboss_media_tagged'`
  (keeps `is_new` and dates); optionally only where the tag row exists
  after the tag copy. Rows for deleted activities can be deleted.
- Created when a member is tagged (`bp_notifications_add_notification()`,
  no duplicate while unread), deleted when the tag is removed (by anyone)
  or the post is deleted (`bp_activity_deleted_activities`), marked read
  when the member opens the post's page
  (`bp_activity_screen_single_activity_permalink`). Registered through
  `bp_notifications_get_registered_components` and formatted on
  `bp_notifications_get_notifications_for_user` (filter
  `communitykit_photos_tag_notification` for text and link): "X tagged you in a
  photo" linking to the post while the member is still tagged and may see
  it (`communitykit_photos_tag_user_can_see()` for the notification's own
  member, not the current user); otherwise plain text (object format:
  their notifications page), so a notification never leaks a post that
  became private. Several at once (the Toolbar groups them): "You were
  tagged in N photo posts" → their notifications page. No email (Media
  sent none either).
- A deleted member's tag and removal rows are deleted (`deleted_user`);
  BuddyPress deletes their notifications and their own posts.

Decisions (for the owner to review):

- Tagging happens on the posted post (the "Tag friends" button, as in
  Media), not in the post form: one flow to make accessible and test, and
  the post's visibility (group, album) is known when the friend list is
  built, so only friends who may see it are offered.
- Who may change tags: the poster adds and removes any tag (by saving the
  dialog); a tagged member removes their own tag ("Remove tag") and is then
  never offered or accepted again for that post (so a poster can't keep
  re-tagging someone who declined); site admins may remove any tag through
  `communitykit_photos_remove_tag()` but have no button and don't add tags
  (they aren't the poster's friends). A poster removing a tag does not
  block re-tagging.
- Tags stay when the friendship ends or the post later becomes private;
  the names still show to those who may see the post, and the
  notification loses its link. Re-saving the dialog keeps such tags
  unless the poster removes them.
- Default on (see the setting above).
- Tests: `tests/integration/test-photos-tags.php` (setting and Friends
  off, taggable posts, the permission matrix, who may be tagged under each
  privacy case including private groups, hidden and spam posts and
  spammers, the friend list with search and pages, saving with
  duplicates/junk/limit/all-or-nothing, the meta rows, notifications
  created/not duplicated/removed/deleted with the post, text and link per
  recipient and after the post became private, read on the post's page,
  the action for one to four tags with "you", kses keeping the markup,
  removing tags by member/poster/admin/others, deleted members);
  e2e `tags.spec.js` at both widths (the dialog by keyboard and pointer:
  search, checkboxes, the tagged list and its Remove buttons, the status
  line, focus, Escape, saving and the action; the notification link and
  "Remove tag"; no re-tagging; "N others" on focus; no buttons and 403s for
  a stranger, 400 for a stranger as the poster's choice; an only-me post;
  the setting off); the theme's `extras.spec.js` checks both buttons in
  both styles at both widths. Checked by eye in both Buddy Classic styles
  and twentytwentyfour at 1440 and 390 px.

### Story 10 done: bbPress photos

What exists (plugin `includes/photos/photos-forums.php`, loaded while Photos
is on; the forum rules in `photos-privacy.php` and `photos-data.php`; the
`post_id` column in `class-communitykit-photo.php`; existing and restored items
in `photos-uploader.php` and `assets/js/photo-uploader.js`; the shared grid
markup `communitykit_photos_grid_markup()` in `photos-activity.php`):

- Setting `photos_forums` in `communitykit_settings`, default **on** (Media's
  `bbpress_media_support` defaulted to off; here the photos follow the
  forum's own access rules everywhere they are listed, so on is a safe
  default, and a site without bbPress never sees the setting's effect).
  `communitykit_photos_forums_enabled()` (filter of the same name) = the
  setting and bbPress active. The settings form sends it as a hidden field
  until Story 11 adds the switch. While it is off: no uploader in the forms,
  no grid in the posts, forum photos left out of every listing and count
  (`visible_posts`), and the forms' photo fields are ignored. Rows stay, and
  turning it back on shows them again.
- `communitykit_photos_forum_ready()`: the `post_id` column exists (schema
  version 5); every forum function waits for it.
- Storage: one row per photo with `activity_id` 0, `post_id` = the topic or
  reply, `position` in the form's order, `group_id` = the group of a group's
  forum (`communitykit_photos_forum_group_id( $forum_id )`, from `_bbp_group_ids`
  on the forum or an ancestor), so the photos also show in that group's
  Photos tab, `album_id` NULL (forum photos never go into albums: no Move
  button, `album_accepts_photo` and the group move refuse them), `user_id` =
  the member who saved the form, date = the post's `post_date_gmt`.
  `communitykit_add_photo( array( 'post_id' => … ) )` and
  `communitykit_get_photos( array( 'post_id' => … ) )` work like `activity_id`.
  The same image added again to the same post returns the existing row; to
  another post it is the `WP_Error` `communitykit_photo_in_use`.
- Form (`bbp_theme_before_topic_form_submit_wrapper`,
  `bbp_theme_before_reply_form_submit_wrapper`, so in bbPress's own
  templates and the theme's): `div.communitykit-forum-photos` holding the
  marker field `communitykit_forum_photos` and the Story 3 uploader (context
  `forum`, button "Add Photos", limit `communitykit_photos_max_files( 'forum' )`).
  On the edit form the post's photos are in the queue as
  `li.is-existing[data-communitykit-existing]` with a hidden
  `mediakit_bp_photo_keep[]` field and a "Remove {file}" button. When bbPress
  shows the form again after an error, the kept photos and the member's
  pending uploads (`li.is-restored`) are still there. A form with an
  uploader is not sent while a photo is uploading ("Please wait until your
  photos have finished uploading.").
- Saving (`bbp_new_topic`, `bbp_new_reply`, `bbp_edit_topic`,
  `bbp_edit_reply`): only with the marker field and bbPress's own nonce for
  that form (`bbp-new-topic`, `bbp-new-reply`, `bbp-edit-topic_{id}`,
  `bbp-edit-reply_{id}`; bbPress checked the member may post or edit before
  the hook). `communitykit_photos_forum_save_photos( $post_id, $uploads, $keep,
  $user_id )` → `array{added, removed}` | `WP_Error`: on an edit, photos not
  in `$keep` are deleted (row; the file too when "Delete files with photos"
  is on and no other row uses it), the kept ones are reordered; new ids
  must be the member's own pending uploads (Story 3 rules), up to the limit
  minus the kept photos. Action `communitykit_photos_forum_saved( $post_id,
  $added, $removed, $user_id )`.
- Grid: printed on `bbp_theme_after_topic_content` and
  `bbp_theme_after_reply_content` (not the content filters, so excerpts,
  feeds, search results and bbPress's notification emails stay text only),
  in `div.communitykit-forum-photos-grid`, not behind a post password. The
  markup is the activity grid's (`communitykit_photos_grid_markup()`); only the
  photos the viewer may see are in it. `communitykit_photos_forum_grid(
  $post_id, $viewer_id )`, filter `communitykit_photos_forum_grid`.
- Viewer (Story 4 contract): the gallery carries
  `data-communitykit-forum-post`; the post data
  (`communitykit_photos_forum_viewer_post_data()`, filter of the same name)
  has `forumPostId`, `caption` (the post's text), `permalink` (the reply's
  or topic's address), `canFavorite` false (no Favorite: bbPress posts have
  no BuddyPress favorite), `replyUrl` = the topic + `#new-post` when the
  viewer may reply there (Comment), `deletesPost` false. Deleting a forum
  photo in the viewer deletes the photo, never the post, even the last
  photo; the AJAX answer has `forumPostId` and the new grid.
- Listings: forum photos are in the profile Uploads grid, the group Photos
  tab (group forums), the global page and the counts, through the privacy
  rules in "Privacy". They are not in the profile "posts" layout (it lists
  activity items) and not in the bbPress activity stream entries.
- Cleanup (rows; files by the existing `photos_delete_files` rule):
  `deleted_post` of a topic or reply deletes its rows (bbPress deletes a
  topic's replies first, so theirs go too). Trash, spam and unapproved
  posts keep their rows and hide them (privacy). A deleted member's rows go
  with the Story 1 `deleted_user` rule. A deleted group leaves its forum
  photos with `group_id` NULL instead of deleting them (the forum and its
  posts may live on). The group is re-synced when a topic moves to
  another forum (edit, `save_post_topic`, merge, split, moved reply).

**Media mapping (Story 13):**

- Media stores forum photos in post meta `bbm_bbpress_attachment_ids` on the
  topic or reply: an array of attachment ids (strings). Recipe: for each
  topic or reply with the meta, add rows with `post_id` = the post,
  `activity_id` 0, `user_id` = the post's author, `group_id` from
  `communitykit_photos_forum_group_id()` for the topic's forum, `position` in
  array order. Skip ids that aren't existing image attachments, duplicates,
  and attachments already used by another forum post's row (the add returns
  `communitykit_photo_in_use`).
- Media also appended the photos to the bbPress activity item it created
  (`_bbp_activity_id` on the post), so the same attachments may be in
  `buddyboss_media` rows and `buddyboss_media_aid` meta of that activity.
  Don't copy those as activity photos: when an activity is a bbPress topic
  or reply activity whose post has the meta, skip its attachments that are
  in the meta. Otherwise each photo would be counted twice.
- Setting: Media's `bbpress_media_support` (`yes` → `photos_forums` true,
  absent → false).

Decisions (for the owner to review):

- Default on (see the setting above).
- Rows, not post meta: forum photos are photos like any other (profile,
  group and global listings, counts, viewer), and privacy is enforced in the
  one SQL clause. The cost is the forum rules in the privacy SQL.
- A photo-only reply is not possible: bbPress still requires text.
- When a moderator edits someone's post and adds photos, the new photos are
  the moderator's (their uploads); removing works for anyone who may edit
  the post.
- One image belongs to one forum post (the unique key); posting the same
  upload twice is refused.
- Forum photos can't be moved into albums, and a deleted group keeps its
  forum's photos (unlinked).
- The bbPress activity stream entries show no photos (Media appended
  links to them). The topic and reply pages, the Photos tabs and the global
  page show them.
- Tests: `tests/integration/test-photos-forums.php` (skipped without
  bbPress: the setting; rows and `post_id` rules; saving through the
  request handler with real nonces, limits, junk, others' uploads, editing
  with keep and order, restored forms; the privacy matrix of six viewers ×
  eighteen forum and post cases against `can_see`, the SQL,
  `visible_posts` and the counts, plus a forum made private, a member
  leaving the group and the setting off; grid, viewer data, the uploader's
  existing and pending items, the viewer delete, albums refusing them;
  cleanup on trash, delete, moves, group and member deletion); e2e
  `forums.spec.js` at both widths (topic and reply with photos through
  bbPress's forms, the grid, the viewer with Comment and no Favorite, the
  form held while uploading, editing with a keyboard Remove and a new
  photo, the viewer delete, a private forum for visitors, the setting off);
  the theme's `extras.spec.js` checks the reply form and grid in both
  styles at both widths. Checked by eye in both Buddy Classic styles at
  1440 and 390 px.

### Story 11 done: settings, files, personal data, Edit Activity

**Settings page** (`includes/class-communitykit-settings.php`, `assets/css/admin.css`):

- A "Photos" card (`section#communitykit-photos-settings`) between Features and
  Uninstall with one field per `photos_*` key of `communitykit_default_settings()`:
  "Photos slug" (text, `#communitykit-photos-slug`), "Photo layout" (radio
  buttons in a fieldset), "Max photos per post" (number 1-50), switches
  "Albums", "Group photos", "Group albums", "Friend tagging", "Forum photos",
  "Delete files with photos", and "Photos page" (`wp_dropdown_pages()` of
  published pages without the posts page and BuddyPress's directory pages;
  a stored page that is no longer published stays in the list, marked with
  its status, with a note, so saving doesn't drop it; "View the photos page"
  when it is live). Field ids are `communitykit-` + the key with hyphens. Every
  field has a label (or legend) and a description tied with
  `aria-describedby`. The Photos module switch stays in Features; the card
  says when Photos is off. A "Good to know" list documents rotation
  (WordPress turns JPEGs upright on upload since 5.3, nothing to set) and
  the personal data tools. The six hidden stopgap fields are gone.
- Disabled fields: `CommunityKit_Settings::photos_field_unavailable( $key )`
  explains why a field can't be changed: "Group photos"/"Group albums"
  without the Groups component, "Friend tagging" without Friends, "Forum
  photos" without bbPress, "Photos slug" when a constant
  (`COMMUNITYKIT_PHOTOS_SLUG`, `BUDDY_CLASSIC_PICS_SLUG`, `BUDDYBOSS_PICS_SLUG`)
  sets it. The field is `disabled`, the reason is a note in its description,
  and a hidden field sends the current value so saving keeps it.
- Validation (`CommunityKit_Settings::sanitize_field()`): an empty slug, a slug
  in `communitykit_photos_reserved_slugs()` or a max outside 1-50 keeps the
  current value and adds a settings error (once per save) instead of the old
  silent fallback to the default. The browser also stops an empty slug and a
  number out of range (`required`, `min`, `max`). Other values still go
  through `communitykit_sanitize_setting()`.
- Rewrites: `communitykit_photos_page_settings_updated()` now also drops the
  rewrite rules when `photos_slug` changes (as for `photos_page` and
  `photos`). BuddyPress itself reads the slug on each request.

**Files on delete** (`includes/photos/photos-files.php`, loaded whenever
BuddyPress is active; the cleanup in `photos-data.php`):

- `communitykit_photos_attachment_in_use( $id )` (filter of the same name)
  replaces Story 4's row-only check, for every delete path (viewer, forum
  edit, cleanup, eraser). In use = a photo row uses it, it is a featured
  image (`_thumbnail_id` of any post), the site icon, `site_logo` or the
  theme's `custom_logo`, attached (`post_parent`) to a post that exists, or
  the content of any post other than revisions and attachments contains
  `wp-image-{id}` or the file's path stem (`/2026/12/photo`, which every
  size's address contains). The path test is loose on purpose: a false
  "in use" keeps a file. Not checked: activity text (photo links there are
  the posts' own and hidden), gallery shortcodes by id, other plugins'
  meta; the filter is the hook for those.
- `communitykit_photos_delete_unused_files( $ids, $force = false )` deletes the
  attachments (with their files) nothing uses, only while
  `photos_delete_files` is on unless `$force`. `communitykit_photos_delete_rows(
  $column, $values, $keep_files )` reads the rows' images, deletes the rows
  and then the unused images; `bp_activity_after_delete`, `deleted_user`,
  `groups_delete_group` and `deleted_post` (forum posts) use it. A group's
  forum photos are still unlinked, not deleted (Story 10).
- Members: when a member is deleted with "Attribute all content to"
  (`delete_user` with `$reassign`), their images are kept even while
  BuddyPress deletes their posts (`communitykit_photos_kept_authors()` for the
  request), because WordPress gives the attachments to the other user. With
  "Delete all content" WordPress deletes the member's attachments itself,
  whatever the setting; that was already so.
- `communitykit_photos_sync_legacy_meta()` moved to `photos-data.php` (the
  eraser needs it while Photos is off). Code that takes a photo out of a
  post deletes the image last, when the rows, the meta and any new photos are
  in place: an image that a post still points to counts as its photo when it is
  deleted (next point).
- An image deleted in the media library (since 1.5.0,
  `communitykit_photos_attachment_deleted()`; also in bulk, or with a member's
  content): its photo rows go, the 1.0 meta moves to the next photo, and a
  link to it in the text of an old post goes. The post or reply is deleted only
  when nothing is left in it (`communitykit_photos_nothing_left()`, filter of
  the same name: no text besides the stand-in, no other photo, no image or
  embed in the text, no poll, GIF or link preview, and not a share). Unlike in
  the viewer, a post with text stays whoever deletes the image. A forum topic
  or reply always stays. Until 1.4 (`communitykit_photos_cleanup_db()`) every
  post whose `buddy_classic_pics_aid` pointed to a missing attachment was
  deleted, with its text and its other photos.

**Personal data** (`includes/photos/photos-personal-data.php`, loaded
whenever BuddyPress is active):

- Exporters `communitykit-photos` ("Photos": image address, alt text, date,
  the post/reply/forum post it is in, album, group), `communitykit-photo-albums`
  ("Photo albums": title, description, who can see it, group, dates,
  address) and `mediakit-bp-photo-tags` ("Photo tags": the posts the member is
  tagged in, who posted them, when). 100 items per page; eraser batches of
  20 photos; filter `communitykit_photos_personal_data_per_page( $n, 'export'|'erase' )`.
- Eraser `communitykit-photos` ("Photos, albums and tags"), decisions:
  - **Removes**: the member's photo rows; their images, whatever "Delete
    files with photos" says (the member asked), unless used elsewhere; the
    member's own posts and replies left with neither photos nor text; their
    profile albums; their tags in others' posts
    (`mediakit_bp_tagged_member` rows) and the tag notifications they got.
  - **Anonymises**: albums they created in a group: kept for the group
    (they hold other members' photos) with `user_id` 0; the group's admins
    and mods and site admins still manage them.
  - **Keeps, and says so in the response**: images used elsewhere; the
    `mediakit_bp_untagged_member` rows (they only stop the member from being
    tagged in that post again). Post and reply text is BuddyPress's and
    forum posts are bbPress's: not erased here (BuddyPress has no activity
    eraser).
  - Each request handles one batch and answers `done` false while photos
    are left (also stops when a batch removes nothing, so it can't loop);
    the request that finds none left handles albums and tags.
- The tag meta keys and notification names moved from `photos-tags.php` to
  `photos-common.php` so the eraser works while Photos is off.

**BuddyPress Edit Activity** (`includes/photos/photos-edit-activity.php`,
loaded while Photos is on):

- Checked: `buddypress-edit-activity` 1.1.1 by BuddyBoss, the only release
  line on wordpress.org, last updated 2020-04-23, "tested up to" 5.4, 700
  installs. On BuddyPress 14.5.7 / PHP 8.2 it loads and edits text, but
  `strip_mention_tags()` calls `utf8_decode()` for any post with a link
  (PHP 8.2 deprecation; removed in PHP 9), which also garbles text outside
  Latin-1 (Cyrillic, CJK) in the edit box of such a post; no other notices
  on its front end or admin. It posts only fixed fields (no hook for extra
  form data; Media used a jQuery `ajaxPrefilter`),
  and it refuses posts without text. **Decision: abandoned, narrow support
  only.** No uploader in its edit box; members remove photos with the
  viewer's Delete (and add them with a new post).
- What works: editing the text of a photo post keeps its grid (the plugin
  rebuilds the post through `bp_activity_content_body()`, where the grid is
  added); after editing a reply, the grid is put back
  (`communitykit_photos_bea_comment_grid()` on `bp_activity_comment_content`
  during its save; the plugin builds the reply outside the comment loop);
  the edit box (`bea_get_activity_content`) leaves out Photos 1.0 / Media
  photo links and the stray `</p>` the plugin leaves before them, so they
  aren't saved back as visible text. Photo-only posts have no Edit button
  (the plugin's own rule, kept).

Decisions for the owner to review:

- Eraser deletes images regardless of "Delete files with photos", keeps
  "removed my tag" records, anonymises group albums, and leaves text posts
  (only empty photo posts go).
- A member deleted with "Attribute all content to" keeps their images even
  with "Delete files with photos" on.
- Invalid slug / max now keep the current value with an error (was: silent
  default). The setting label is "Max photos per post" (the key stays
  `photos_max_files`).
- Edit Activity: no add/remove of photos in its edit box (see above).
- Tests: `tests/integration/test-photos-files.php` (every "in use" case
  including revisions, deleted parents and the filter; setting off; posts,
  replies, members with and without reassignment, groups, the viewer and
  forum posts with a real file on disk), `test-photos-personal-data.php`
  (registration, the three exporters with fields, pages and other members,
  the eraser in batches with every remove/anonymise/keep case, a second run,
  unknown addresses); e2e `settings.spec.js` "the Photos section" (labels
  and descriptions for every key, save with the slug and page addresses
  working afterwards, server and browser validation, disabled and kept
  fields with Groups, Friends and bbPress off) and `edit-activity.spec.js`
  at both widths (skipped when the plugin isn't installed: editing a post
  with an old Media link and a reply keeps the grid and the viewer;
  photo-only posts have no Edit button; the test allows the plugin's own
  `utf8_decode` deprecation).

### Story 12 done: Media compatibility

What the reference themes use (checked): no theme in the dev site ships a
`buddyboss-media/` folder (`buddyboss-3.0.6`, `buddyboss-3.1.3`,
`buddyboss-3.1.3-child`, `buddyboss-4.3.4`), and BuddyBoss 4.3.4 calls no
Media function in PHP: it has only CSS for Media's markup
(`#buddyboss-media-add-photo-button`, `.buddyboss-media-*`,
`#bbmedia-grid-wrapper`, in `css/plugins.css`, `css/buddypress-main.css`
and the Customizer's color rules). Its `bbm_*` calls
(`bbm_get_user_labels()`, `bbm_draft_*()`) belong to BuddyBoss **Inbox**
(Messages), not Media, and are out of scope. So the tags a real child
theme calls are the ones of Media's own `templates/global-media.php` and
`templates/global-media-albums.php` (a child theme overrides by copying
them), plus whatever a site added; those are provided faithfully, the
long tail where cheap.

**Stand-down while Media is active** (`includes/functions.php`):

- `communitykit_media_plugin_active()` (filter of the same name): Media's
  constant `BUDDYBOSS_MEDIA_PLUGIN_VERSION` or `buddyboss_media_init()`
  exists, or a plugin file named `buddyboss-media.php` is in
  `active_plugins` / `active_sitewide_plugins` (any folder). The plugin
  list matters because this plugin's folder sorts before Media's, so its
  code runs before Media's file is loaded.
- `communitykit_module_missing_requirements( 'photos' )` adds
  `buddyboss-media`: Photos isn't loaded (no uploader, grid, Photos tabs,
  global page, tagging or forum photos of this plugin), the Wall and
  Slides are not affected. The data layer, cleanup and personal data stay
  loaded (they work on this plugin's tables only). The setting itself
  keeps its value.
- The "Photos off" filter (`communitykit_photos_off_content_filter()`, a file
  link under a photo post; since 1.4.1 only for who may see the photo) adds nothing to posts that carry Media's meta
  (`buddyboss_media_aid`, `buddyboss_pics_aid`, `bboss_pics_aid`) while
  Media is active: Media shows those itself.
- Settings page: a card `section#communitykit-media` ("BuddyBoss Media is
  active", `.communitykit-admin-card.is-warning`), above the grid and outside
  the settings form, with three steps (copy, deactivate on the Plugins
  screen, turn Photos on) and, in the Photos row of Features, "Needs the
  BuddyBoss Media plugin to be deactivated, after its photos are copied".
  **Story 13 hook:** the card fires the action
  `communitykit_media_migration_box` after the steps; Story 13 prints its
  "Copy BuddyBoss Media data" button, progress and report there (it may
  print its own `<form>`; the card is outside the settings form). Until a
  callback is hooked, the card shows a note that this version can't copy
  yet and to keep Media active. Story 13 may also want the card while
  Media is inactive but its tables still hold uncopied data: today it is
  shown only while Media is active (`render_media_section()`).
- Tested with the real Media 3.2.9 on PHP 8.2, WordPress 7.2, BuddyPress
  14.5.7: it activates (WP-CLI and wp-admin's Activate link, with this
  plugin active) and runs without a fatal; for logged-in members it prints
  `Warning: Undefined property: stdClass::$domain` from
  `includes/types/photo-class.php` (it reads `$bp->loggedin_user->domain`,
  removed in BuddyPress 12). That warning is Media's own; the e2e test
  allows it. Activating Media creates its two empty tables
  (`wp_buddyboss_media`, `wp_buddyboss_media_albums`) and the option
  `buddyboss_media_db_version`; Media has no uninstall, so they stay.

**The compatibility layer** (`includes/media/`: `media-compat.php` with
the functions, `class-communitykit-media-compat.php`,
`class-communitykit-media-compat-null.php`,
`class-communitykit-media-albums-loop.php`):

- Loaded by `communitykit_media_compat_load()` (once per request; decides
  with `communitykit_media_compat_should_load()`, filter
  `communitykit_media_compat_load`) only while BuddyPress is active, Media is
  not, and no BuddyBoss 3.x theme is; and only on the front end
  (`template_redirect`, priority 0, before BuddyPress's screens) and in
  BuddyPress's template AJAX actions
  (`communitykit_media_compat_ajax_actions()`, filter of the same name:
  `activity_get_older_updates`, `activity_widget_filter`, `post_update`,
  `new_activity_comment`, `get_single_activity_content`,
  `members_filter`, `groups_filter`, `blogs_filter`, `forums_filter`).
  Never in wp-admin screens, WP-CLI or REST: Media's main file declares
  `buddyboss_media()` without `function_exists()`, and activating Media
  includes that file in the same request, so a layer loaded there would
  make activation fail with "Cannot redeclare". Media declares its other
  functions only later (on `bp_init`, when it is active), so they can't
  collide either. Every function is also wrapped in `function_exists()`.
  It is loaded whether Photos is on or off (so `buddyboss_media()` never
  fatals); the album loop and listings are empty while Photos is off.
- Not deprecated (no `_deprecated_function()` notices): child themes are
  expected to keep using them. Not in `deprecated.php`: they are loaded
  lazily, unlike the 3.x helpers; AGENTS.md documents the file.
- Output: printing tags escape (`esc_html`, `esc_url`, attributes with
  `esc_attr`, pagination through `wp_kses_post`); `get_` tags return plain
  text as Media's did (Media's templates `esc_attr()` them), so a child
  theme that echoes a getter unescaped still gets a title as stored
  (titles are stored as plain text by this plugin).

Provided (Media's signatures and return types):

| Function / object | Backed by |
| --- | --- |
| `buddyboss_media()` and global `$buddyboss_media` | `CommunityKit_Media_Compat`: `option( $key )` (lower-cased, through Media's filters `buddyboss_media_option` and `buddyboss_media_option_{key}`), `is_group_media_enabled()`, `is_group_albums_enabled()`, `types->photo->slug`, `types->photo->hooks` (answers null), `templates_dir` ''. Any other method or property is null, as on Media's object (`__call`/`__get`) |
| `option()` keys | `component-slug` = Photos slug; `all-media-page` = `communitykit_photos_page_id()` or null; `activity-custom-template` yes/no from "Photo layout"; `files-per-batch` = max photos per post; `enable_tagging`, `delete_media_permanently`, `bbpress_media_support` = 'yes' or null; `group_media_support`, `group_albums` = 'on' or ''. Others null |
| `buddyboss_media_has_albums( $args )`, `buddyboss_media_albums()`, `buddyboss_media_the_album()`, global `$buddyboss_media_albums_template` | `CommunityKit_Media_Albums_Loop` over `communitykit_get_albums()` with the current user as viewer. Defaults as Media: the current group's albums in a group, the displayed member's elsewhere (0 = everyone's, the global page). Args `page`, `per_page` (`?num=`, capped at 100), `page_arg` (`grpage`), `user_id`, `group_id`, `include`, `orderby` (`a.date_created`/`a.title`/`a.id`), `order`. Filters `buddyboss_media_albums_loop_args`, `buddyboss_media_has_albums`. Rows are shaped like Media's (`id`, `user_id`, `group_id`, `date_created`, `title`, `description`, `total_items`, `privacy`, plus `date_updated`, `cover_attachment_id`); `->album_photos` holds the covers. Empty while Photos or Albums is off; no group albums while Group albums is off |
| `buddyboss_media_albums_pagination_links()` / `_get_` | `paginate_links()` with `?grpage=N` on the current address, as Media |
| `buddyboss_media_album_id()` / `_get_id()` | id (int) |
| `buddyboss_media_album_permalink()` / `_get_` | `communitykit_photos_album_url()` (profile or group album page), filter `buddyboss_media_album_permalink` |
| `buddyboss_media_album_avatar( $args )` / `_get_` | `<img>` of the cover (chosen cover or newest photo, thumbnail size), height/width/class args; placeholder `assets/images/album-placeholder.svg` (filter `buddyboss_media_album_default_image`) with class `fallback_image` |
| `buddyboss_media_album_title()`, `_description()`, `_short_description( $n = 100 )`, `_date()` ("created N ago"), `_photos_count()` ("N photos"), `_privacy()`, each with `_get_` | the album; short description cuts characters (multibyte safe) and adds "..", as Media; privacy in Media's words: `public`, `members` (our `loggedin`), `friends`, `grouponly`, `private` (our `onlyme` on a profile album) / `onlyme` (on a group album) |
| `buddyboss_media_default_component_slug()`, `buddyboss_media_component_slug()` | 'photos'; the Photos slug |
| `buddyboss_media_is_media_listing()`, `buddyboss_media_check_custom_activity_template_load()` | global photos page, a member's or group's Photos tab; and "Photo layout" is Grid |
| `buddyboss_media_is_single_album()`, `buddyboss_media_single_album_id()` | an album page or its edit form (`communitykit_photos_albums_current_route()`) |
| `buddyboss_media_user_can_access_album()` | `communitykit_photos_viewer_can_see()` of the loop's album (Media checked the group only) |
| `buddyboss_media_btn_delete_album( $id )`, `bbm_group_media_btn_delete_album( $id )` | a "Delete Album" link to this plugin's delete confirmation page, for members who may edit the album; Media's filters of the same names |
| `bbm_groups_user_can_create_albums( $group, $user )`, `bbm_groups_user_can_delete_albums( $album, $group, $user )` | `communitykit_photos_user_can_create_album()`, `communitykit_photos_user_can_edit_album()` |
| `bbm_activity_media_ids( $activity_id )` | attachment ids of the post's photos the current user may see, in order |
| `bbm_total_photos_count()`, `bbm_groups_media_photo_count( $group )` | `communitykit_photos_count()` of the displayed member, `communitykit_photos_group_count()` (what the current user may see) |
| `buddyboss_media_locate_template( $name )`, `buddyboss_media_load_template( $name )` | the theme's `buddyboss-media/{name}.php` (child theme first, through `locate_template()`), '' / nothing otherwise (Media's own templates are gone) |

Not provided (calling them still fatals; none is used by the reference
themes or by Media's global templates): Media's constants
(`BUDDYBOSS_MEDIA_PLUGIN_*`, on purpose: code checks them to detect
Media); its classes (`BuddyBoss_Media_*`, `BBM_*`); `buddyboss_media_btn_move_media()` and
`buddyboss_media_user_can_move_media()` (this plugin has its own "Album"
button); `buddyboss_media_query_single_album()`,
`buddyboss_media_get_accessible_albums()`; the privacy helpers
(`bbm_get_media_visibility()`, `bbm_get_groups_media_visibility()`,
`bbm_get_visibility_lists()`, `bbm_is_media_visible()`); the group helpers
`bbm_is_group_media_page()`, `bbm_is_group_media_screen()`,
`bbm_group_media_tabs()`, `bbm_group_get_media_status()`,
`bbm_group_show_media_status_setting()`; the bbPress helpers
(`bbm_is_bbpress()`, `bbm_has_bbpress()`, `bbm_is_user_admin()`,
`bbm_is_user_moderator()`); `buddyboss_media_compat()`,
`buddyboss_media_compat_get_meta()`, `bbm_update_media_table()`,
`bbm_is_media_row_exists()`, `bbm_get_activity_media()`,
`bbm_generate_media_activity_content()`,
`buddyboss_media_cookies_is_global_media_page()`,
`buddyboss_media_buffer_template_part()`; the legacy photo grid loop
(`buddyboss_has_photos()`, `buddyboss_the_photo()`,
`get_buddyboss_media_photo_*()`, `buddyboss_media_photo_caption()`,
`buddyboss_media_pagination()`, `buddyboss_media_ajax_photo()`,
`get_buddyboss_media_photo_action()`); tagging functions and classes;
Media's AJAX actions, JS globals (`BBOSS_MEDIA`, `BuddyBoss_Media_*`) and
its other filters (uploader, screens, SQL). `buddypress()->photos` exists
as on Media when the Photos slug is `photos` (the component id is the
slug for both); `$bp->media` never existed.

**Child theme templates on the global photos page**
(`communitykit_photos_global_render()`, new, used by
`communitykit_photos_global_content()`):

- `communitykit_media_global_template( $view )` (filter of the same name)
  finds `buddyboss-media/global-media.php` (All Photos) or
  `buddyboss-media/global-media-albums.php` (All Albums) with
  `locate_template()` (child theme, then parent; Media looked in the child
  theme only, its parent lookup was broken). Only Media's legacy-pack
  names; `buddyboss-media/bp-nouveau/*` is not looked for (this plugin
  needs the Legacy pack).
- When found (and the view exists: All Albums only while Albums is on),
  it prints **the whole view** in place of `photos/global.php`, because
  Media's templates print their own `div#buddypress`, tabs and post form
  (Story 8 suggested replacing the two view parts only; that would have
  doubled the tabs). The page's own content still comes first. Media's
  `{page}/albums/` link works with Story 8's rules.
- While it runs, `bp_get_template_part` swaps
  `activity/buddyboss-media-activity-loop` and `activity/activity-loop`
  for `photos/global/media-loop.php` (new template, overridable), which is
  `communitykit_photos_global_photos()`: this plugin's listing with its
  privacy, "Photo layout", "Load more" and viewer. Media filtered the
  activity stream to photo posts on its page; BuddyBoss's plain loop would
  list every post. A theme's own copy of Media's
  `activity/buddyboss-media-activity-loop.php` is therefore not used.
- Other `buddyboss-media/*.php` copies (member and group album screens,
  `group-media.php`, tagging templates) are not loaded: this plugin's
  screens have their own templates under `buddypress/`. Their tags exist,
  so `buddyboss_media_load_template()` from a site's own code still works.

Decisions for the owner to review:

- The compatibility functions are not marked deprecated and live in
  `includes/media/`, loaded lazily (front end and BuddyPress's template
  AJAX only), not in `deprecated.php`.
- No `BUDDYBOSS_MEDIA_*` constants and no Media classes are defined, so
  other code keeps recognising that Media is gone.
- A child theme's `global-media*.php` replaces the whole view (tabs
  included), its activity loop is always this plugin's photo listing.
- While Media is active only Photos stands down; the Wall and Slides run.
  The settings card says to keep Media active until the copy exists
  (Story 13 replaces that note through the action).
- The album loop ignores Media's `privacy` and `search_terms` arguments:
  who sees what follows this plugin's privacy rules only (an argument
  can't widen it).

Tests: `tests/integration/test-media-compat.php` (182 assertions: the
stand-down with Media listed in the active plugins, in any folder; the
settings card, its Plugins link, the note and the
`communitykit_media_migration_box` hook; the file link for Media's posts;
every provided function exists and comes from this plugin, no Media
constant; `buddyboss_media()` options and filters; the album loop for a
visitor, a member, a friend in a private group, the owner, an admin and
another member against `communitykit_photos_viewer_can_see()`, ordering,
user, group and include arguments, Media's `privacy` argument not
widening, Albums and Group albums off; every field tag and its escaping
with a title holding `&`, quotes and markup, multibyte short
descriptions, covers and the placeholder, privacy words, pages with
`?grpage=` and `?num=`, no loop; the helpers; a temporary child theme
`bcx-s12-child` with both templates, rendered per viewer with the Grid
and Activity Posts layouts, All Albums per viewer, Albums off, and
without the child theme; the folder is removed afterwards); e2e
`settings.spec.js` "while BuddyBoss Media is active ..." (activates the
real Media 3.2.9: the card, the Photos note, the front end without this
plugin's uploader and without errors other than Media's own warning,
then deactivates it) and `global-photos.spec.js` "a child theme's
BuddyBoss Media templates print the page" (a temporary child theme of
the other theme with both templates, activated and deleted: the photo
grid per viewer, the viewer, All Albums at Media's address, album links,
the post form with the uploader).

### Story 13 done: migration from BuddyBoss Media

**Running it.** `wp communitykit migrate --media` copies everything
(all passes in one run); `--dry-run` reports without writing, `--verbose`
also lists every skipped or changed item (step, item, reason) and implies
`--all`, `--null-privacy=onlyme|loggedin|public` chooses who sees albums
without privacy (default `onlyme`), `--batch-size` (default 500) sets the
items per pass, `--format=json` prints the report rows. It refuses to run
while the settings page's copy holds the lock, and with `--revert-slides`.
After a real, complete copy with Media still active it warns:
"BuddyBoss Media is still active, so Photos stays off. Deactivate it now:
wp plugin deactivate buddyboss-media".

On the settings page, the Media card (`section#communitykit-media`) holds the
copy tool (`CommunityKit_Media_Migration_Admin::render_box()`, hooked on
`communitykit_media_migration_box`): `div#communitykit-media-copy` with a form
(posts to `admin-post.php` without JavaScript, one pass per press), the
select `#communitykit-media-null-privacy` (only before a first copy and when
albums without privacy exist), the button `#communitykit-media-copy-button`
("Copy BuddyBoss Media data", "Continue copying" or "Copy again"), a
`progress` named "Copy progress", a `role="status"` line and a
`role="alert"` line, and the last report. `assets/js/admin-media-copy.js`
posts to `admin-ajax.php?action=communitykit_media_copy` (nonce, `manage_options`)
until `done`, one pass of `data-batch-size` items (500) per request, and
puts the report in place with the focus on its heading
(`h3#communitykit-media-report-title`, `tabindex="-1"`). The report is a table
(caption "What the copy did, per kind of data"; Data, Result, Items) and a
`<details>` list of skipped items (200 at most; the CLI lists all). The card
is shown while Media is active, while a copy is unfinished, and while Media
is inactive but its data was never copied ("BuddyBoss Media's photos are
not copied yet"); after a copy with Media inactive it is gone. A Dashboard
and Plugins-screen notice (`.communitykit-media-notice`) says what to do:
copy, continue the copy, or (copied, Media still active) deactivate Media.
Activating or deactivating Media flushes the rewrite rules (Media's own
page rules stay stored otherwise).

**API** (`includes/class-communitykit-media-migration.php`,
`CommunityKit_Media_Migration extends CommunityKit_Migration`):
`run_media()` (one run of passes; runs the parent `run()` first when the
schema is older than `DB_VERSION`), `run_step( $batch, $null_privacy )`
(one locked pass for a request: `rows`, `done`, `progress`, `details`, or a
`WP_Error` with status 409 while another runs), `set_null_privacy()`,
`set_max_details()`, `get_details()`, `get_progress()`, and the static
`has_media_data()`, `needs_copy()`, `in_progress()`, `last_copy()`,
`media_options()`, `settings_map()`, `stored_album_map()`,
`albums_without_privacy()`. Options: `mediakit_bp_media_copy_state`
(unfinished copy: phase, cursor, counts; removed when done),
`mediakit_bp_media_copied` (the last complete copy: time, report rows,
details), `mediakit_bp_media_album_map` (Media album id => album id here),
`mediakit_bp_media_settings_copied`; transient `mediakit_bp_media_copy_lock`.
Report steps: `media_settings`, `media_albums`, `media_photos`,
`media_forum_photos`, `media_tags`, `media_notifications`,
`media_group_settings`; results `copied`/`would copy`, `exists`,
`updated (album added)`, `updated (marked read)`, `kept (changed after
the first copy)`, `note (...)`, `skipped (reason)`, `not copied (reason)`.

**What is copied, in order** (each phase in passes of at most 500 items,
resumed from a cursor; Media's data is only read):

1. Settings (below).
2. Albums, by id: same id, title and description unslashed (title also
   without tags; empty title "Album N"), owner, group, creation date (a
   zero date becomes the copy's date), privacy mapped by
   `communitykit_photos_map_media_privacy()` (`members` → `loggedin`,
   `private` → `onlyme`), NULL or empty → the chosen level. Skipped: the
   member's profile album of a deleted member, an album of a deleted group.
   A group album whose creator is deleted stays in its group without
   creator (`user_id` 0). An id already taken here: a new id (note, and
   the old address redirects). An album copied before and deleted here
   since is not copied again.
3. Photos of posts and replies: per post, the union of Media's table
   (`activity_id`), `buddyboss_media_aid` and the Photos 1.0 keys
   `buddyboss_pics_aid` / `bboss_pics_aid`, in that order, each attachment
   once; a photo already copied (Photos 1.0 copy, an earlier run) is
   `exists`, and gets its Media album when it had none (`updated (album
   added)`). Positions continue after the existing photos. Group: the
   post's group, or for a reply its post's group. Album: the album meta
   `buddyboss_media_album_id`, else the row's `album_id`, when copied and
   when it belongs to the poster (profile) or the post's group (note
   otherwise; the photo is copied without album). Skipped: rows of no post
   (`activity_id` 0 or NULL), deleted posts, missing images, files that are
   not images, and the photos Media also put on a topic's or reply's
   bbPress activity entry (found through `_bbp_activity_id` and the post's
   `bbm_bbpress_attachment_ids`): they are copied once, with the topic or
   reply.
4. Forum photos: `bbm_bbpress_attachment_ids` of topics and replies, as
   forum photos (`post_id`, the post's author and date, its forum's
   group). Skipped: deleted posts or other post types, deleted authors,
   missing images, non-images, an image already in another forum post.
5. Tags: `bboss_media_tagged_friends` → one `mediakit_bp_tagged_member`
   meta row per member (Story 9 format). Skipped: deleted posts, deleted
   members, the poster.
6. Tag notifications: `photos` / `buddyboss_media_tagged` are copied (not
   converted, so Media's stay as they were; BuddyPress lists only
   registered components, so nobody sees both) to
   `communitykit_photos` / `mediakit_bp_photo_tagged`, with their date and read
   state. A copy made before is marked read when Media's was read since.
7. Group settings: `media_status` (`members`, `mods`, `admins`) →
   `mediakit_bp_album_creators`, unless the group already has one. Skipped:
   deleted groups, other values.
8. Finish: each touched album's `date_updated` = its newest photo (or its
   creation date), caches flushed, rewrite rules flushed.

**Settings map** (Media's stored value over its defaults; written on the
first copy only, so later runs report `kept (changed after the first
copy)` for a setting changed since, and `exists` when equal):

| Media key | Setting | Value |
| --- | --- | --- |
| `component-slug` | `photos_slug` | the slug (empty: `photos`); skipped when BuddyPress uses it |
| `all-media-page` | `photos_page` | the page id; skipped when that page doesn't exist |
| `files-per-batch` | `photos_max_files` | clamped to 1 to 50 (Media's default 4) |
| `activity-custom-template` | `photos_layout` | `no` → `posts`, else `grid` |
| `enable_tagging` | `photos_tagging` | on only for `yes` |
| `bbpress_media_support` | `photos_forums` | on for any non-empty value |
| `group_media_support` | `photos_groups` | on for any non-empty value (default on) |
| `group_albums` | `photos_group_albums` | on for any non-empty value (default on) |
| `delete_media_permanently` | `photos_delete_files` | on only for `yes` |
| (Media ran) | `photos` | on (it stays off while Media is active) |

Not copied, reported with the reason: `activity-photo-size` (Media used
it only for the posts layout, `activity-custom-template` = `no`; its grid,
CPC's choice, always used `thumbnail`; Photos picks the image size per
layout and screen itself), `rotation_fix` (WordPress 5.3+ turns photos upright itself on
upload), `enable_js_debug`, `show_uploadbox`, `notices_legacy` (no
equivalent). `activity-custom-template` is mapped, not dropped: it is the
grid/posts choice (`yes`, CPC's value, is the grid, the default).

**Decision: albums without privacy.** Media's table defaults `privacy` to
`public`, but its legacy album form only showed the privacy select while
BuddyBoss Wall was active, so many albums have NULL. Media then listed an
album to others only when `privacy IN (allowed levels)` (NULL never
matches) and its photo listings used `privacy NOT IN (...)` on the album
(NULL excluded too): albums and their photos were seen only by their
creator in Media's own screens, while posts in the activity stream still
showed the photos. Photos applies an album's privacy everywhere, posts
included, so the default `onlyme` keeps the album screens as they were but
hides those photos from posts for everyone else. The owner chooses: the
select on the card (Only me, Logged-in members, Everyone) or
`--null-privacy`; creators can change each album later. It applies to a new
copy only (albums already copied keep theirs).

**Other decisions.** Settings are copied once (a rerun never overwrites the
owner's later choice). Photos is switched on by the copy. A photo deleted
here after a copy (in the viewer, Story 4) is copied again by a rerun,
since Media's data still lists it; a deleted album is not. Media's per-photo
`privacy` column, `favorites` and `upload_date` are not copied: a photo
follows its album, likes are the post's (Favorite), dates come from the
post. The rows' `media_title` is not used (titles come from the media
library).

**Tests.** `tests/integration/fixtures/media-seed.php`
(`bcx_media_seed()` / `bcx_media_seed_prepare()` +
`bcx_media_seed_fill()` / `bcx_media_seed_clean()`): creates Media's tables
with Media's DDL when missing (dropped again) or sets their rows aside
(put back), and seeds a CPC-shaped dataset: 14 Media albums (public,
NULL, empty, private, members, friends, grouponly, group NULL, group
onlyme, slashed text with a zero date, a deleted member's, a deleted
group's, a group album whose creator is gone, an id taken here), 15 posts
and replies (rows and meta, meta only, rows only, a single id, a reply, a
group post and a reply to it, album by meta and by column, a deleted and a
foreign album, the bbPress entry of a topic with Media's duplicates, a
deleted post, rows of no post, Photos 1.0 and Media keys on one post, a
PDF, a missing image), 4 forum posts (one in a group's forum, a missing
image, an image used twice, a deleted post), tags with a deleted member
and the poster, 4 tag notifications, `media_status` of 5 groups, and
CPC's Media settings with a page of its own. `test-media-migration.php`
(127 assertions): exact counts per kind and result on top of a baseline
of the rest of the site, a dry run (class and CLI) that writes nothing,
the copy in passes of 3 through `run_step()` (more than 10 steps, the
lock, progress, state removed), every copied item, the settings, the
addresses (from a new request), a second run that copies nothing (a
notification marked read, a changed setting kept, a deleted album not
copied again), the card, box, report and notice. e2e `settings.spec.js`
"copies BuddyBoss Media's data in batches and shows the report" (2 items
per request: progress, status, focused report heading, the table, the
skipped items, "Logged-in members" for albums without privacy, HTTP 200
for the member, album and page addresses and 301 for a moved album, a
second copy through WP-CLI, the notice before and after), and the
Media-active test now expects the copy button and the Dashboard notice.

**On the owner's live site** (from its counts; run
`wp communitykit migrate --media --dry-run --verbose` there for the
exact numbers before copying):

- Settings: slug `collection`, photos page 74, max photos 10, grid layout,
  tagging, forum photos, group photos, group albums and "Delete files with
  photos" on, Photos on. `activity-photo-size` and `rotation_fix` are
  reported as not copied. Member, album and page 74 addresses stay the
  same.
- Albums: 19, with their ids (the albums table here is new, so no id
  conflicts): 4 public, 15 without privacy → Only me unless another level
  is chosen. Albums of deleted members or groups are skipped.
- Photos: the union of 2,069 rows and 871 posts with `buddyboss_media_aid`
  (most rows and meta describe the same photos, so expect about 2,000
  photos, not 2,900), minus rows of no post, deleted posts and missing
  images (listed). 74 posts carry an album meta; their photos go into those
  albums.
- Forum photos: those of 93 topics and replies; their duplicates on the
  bbPress activity entries are skipped (reported as "forum photo").
- Tags, tag notifications, group settings: none on CPC (0 copied).
- Needs attention: with the default, photos in the 15 albums without
  privacy are hidden from everyone but their creators and admins, in posts
  too, where Media showed them; choose Logged-in members or Everyone to
  keep the posts as they were. Deactivate Media right after the copy
  (Photos stays off until then); deactivating it flushes the rewrite rules.

### Story 14 done: end-to-end tests, accessibility, docs, a child theme rehearsal

**Tests added** (both repos run in the theme's `npm run test:release`):

- Theme `tests/e2e/specs/a11y.spec.js` "photo screens": axe on every Photos
  2.0 screen in both styles (default, classic-306) at 1440 and 390 px, as a
  visitor and as the owner: Photos tab, Albums, an album, a group's tab and
  album, the photos page and All Albums, a forum topic with photos, the album
  form, a queued upload, the open viewer and the tag dialog; as an admin the
  settings page and the Media copy card before and after a copy.
- Theme `extras.spec.js` "Photos 2.0 with Buddy Classic", in both styles at
  both widths: creating an album with the form, posting on its page and
  opening the photos; the viewer by keyboard and the tag dialog; the privacy
  matrix (`@slow`): a visitor, a member, a friend, the owner and an admin
  against public, logged-in, friends and only-me albums on the Photos tab,
  Albums, album pages and the stream.
- Theme `migration.spec.js`: a BuddyBoss 4.x child theme with its own copy of
  bp-legacy's post form gets the uploader.
- Plugin `other-theme.spec.js`: dropped files, a WebP, a refused PDF and an
  @mention in the post text (with its notification), at both widths.
- Plugin `management.spec.js` (new, `@slow`, site project): deleting a group
  and a member with "Delete files with photos" on (rows, albums and files
  gone), Tools > Export and Erase Personal Data through the admin screens,
  and a Photos 1.0 post showing on the tab after `wp communitykit
  migrate`.
- Plugin `test-photos-uploads.php` "Post form placement" (below).

**Accessibility.** The Photos 2.0 screens had no axe findings in either
style or width. Two findings elsewhere: the theme's phone account menu
button (`#user-nav`) had an `aria-label` that did not match its visible
notification count (fixed in Buddy Classic `header.php`: the name is now
screen-reader text inside the link), and wp-admin's own
`#collapse-button` (core; added to the a11y spec's known list). The
classic-306 style's low contrast stays a known, deliberate exception.

**Rehearsal with the live site's child theme** (a copy with
`Template: buddy-classic`, on the dev site with the Media fixture of Story
13, that site's Media settings, `migrate --media`, then a crawl of the stream, a
profile's Photos tab and albums, a group, the photos page and All Albums,
forums with photos, an album and the directories at 1440 and 390 px; the
site was restored afterwards):

- Found and fixed here: the child theme's own `buddypress/activity/post-form.php`
  (copied from bp-legacy) fires `bp_activity_post_form_options` but not
  Buddy Classic's `buddy_classic_activity_post_form_icons`, so no uploader
  was shown. **Decision:** `communitykit_photos_fallback_post_form_button()`
  now steps aside only for a form that fired the theme's icons action
  itself (tracked per form), so such forms get the fallback uploader and the
  theme's own form still gets exactly one.
- Worked unchanged: the child theme's `buddyboss-media/global-media.php` and
  `global-media-albums.php` through the compatibility tags (every Media
  function they call is provided), Media's photo links hidden in the stream
  and the Latest Updates widget, every crawled page 200 (404 only for albums
  a visitor may not see), nothing in `debug.log` from either plugin or theme.
- The child theme's own problems (not fixed here; for the owner):
  `functions/bb.php` hooks `no_edit_lock()` to `bbp_past_edit_lock` with 4
  arguments where bbPress 2.6 passes 3 (a fatal error on topic pages for
  members who may edit); `bbpress/loop-forums.php` reads an undefined
  `$bbp_forums_noheader` (a warning); `css/custom.css` forces dark grey nav
  counts, unreadable on Buddy Classic's dark badge; its own `header.php`
  stacks the icons on phones.
- WooCommerce, WPAdverts and myCRED were not installed: the child theme's
  code for them only adds hooks and templates for those plugins' pages, and
  caused no errors on the crawled pages.

### Edit Activity module (1.2.0)

Extras' own Edit Activity (`includes/edit-activity/edit-activity.php`,
`assets/js/edit-activity.js`, `assets/css/edit-activity.css`; setting
`edit_activity`, off by default) replaces the BuddyPress Edit Activity
plugin. `photos-edit-activity.php` (above) is now loaded only while that
plugin is active, and the module stands down then
(`communitykit_module_missing_requirements( 'edit_activity' )` lists
`buddypress-edit-activity`).

- An Edit button (`button.communitykit-edit-button`, `data-communitykit-edit-activity`)
  on posts and replies the member may edit opens a form in place of the text:
  a textarea (with BuddyPress's @mention suggestions) and, while Photos is on,
  the Story 3 uploader in context `edit` with the post's photos as
  `existing` items. Save posts `communitykit_edit_activity_save` (nonce
  `communitykit_edit_activity`); the answer has the re-rendered entry.
- Photos: the hidden `mediakit_bp_photo_keep[]` fields are the photos kept (in
  their order), `mediakit_bp_photo_ids[]` the new uploads (pending uploads of
  the editor, `communitykit_photos_validate_pending_uploads()`). Removed photos
  go through `communitykit_delete_photo()` (so "Delete files with photos"
  applies), kept ones are renumbered, new ones are added with
  `communitykit_add_photo()`; the Photos 1.0 meta is synced and
  `communitykit_photos_posted` fires for the new ones. At most "Max photos per
  post" in total. A post may end up with photos and no text, or text and no
  photos, not neither.
- Text: the edit box gets the stored text without the old photo links and
  with mention links turned back into `@name`; on save it goes through
  BuddyPress's own filters (kses, mentions), and only members mentioned for
  the first time get a notification. No `utf8_decode()`: UTF-8 (CJK, emoji)
  stays as it is.
- Stored: activity meta `communitykit_edited` (last edit, GMT) and
  `communitykit_edited_by` (user id); posts and replies show "Edited … ago" with
  the time in a `<time>`. No history of earlier versions.
- Action `communitykit_activity_edited( $activity, $user_id, $old_content, $photos )`;
  filter `communitykit_edit_activity_user_can( $can, $activity, $user_id )`.

