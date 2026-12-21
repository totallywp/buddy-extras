# BuddyBoss Media 3.2.9: inventory

> Since 2.0.0 Photos is the plugin Buddy Media. Where this page names a file,
> function or test of Photos, look for it there. What Buddy Extras still does
> about photos is in [photos-elsewhere.md](features/photos-elsewhere.md).

Read-only analysis of the plugin as shipped (paths relative to the buddyboss-media plugin folder). The parity plan built on it is docs/media-parity.md.

# BuddyBoss Media 3.2.9: feature and data inventory

Paths are relative to `wp-content/plugins/buddyboss-media/`. I read every PHP file, every template and both front-end JS files. I didn't modify anything. I couldn't query the database: WP-CLI can't reach the Local MySQL socket (`/tmp/mysql.sock`), so the site is probably not running. Everything below comes from the code, not from live data.

**Key findings for the migration:**

- **Three overlapping sources of "which attachments are photos".** The `wp_buddyboss_media` table, activity meta `buddyboss_media_aid` (plus the legacy keys `buddyboss_pics_aid` and `bboss_pics_aid`), and bbPress post meta `bbm_bbpress_attachment_ids`. A lossless migration has to take the union of all three.
- **The per-photo `privacy` column is effectively always `public`.** The JS never sends `media_visibility`. Real per-upload privacy is BuddyBoss Wall's activity meta `bbwall-activity-privacy`.
- **Album membership is stored per activity, in two places that disagree after deletes.** Activity meta `buddyboss_media_album_id` and the column `buddyboss_media.album_id`.
- **Several stored values are unreliable:** `upload_date` (wrong `%d` format), `total_items`, album `privacy` (can be NULL), and album title/description (stored with backslashes).
- **Child-theme overrides only work under the legacy template pack.** Under Nouveau the loader looks for `buddyboss-media/bp-nouveau/global-media.php`, not `buddyboss-media/global-media.php`.

---

## 1. Data model

### 1.1 Custom tables
Both tables are created on activation by `buddyboss_media_setup_db_tables()` / `buddyboss_media_create_db_tables()` (buddyboss-media.php:114-187) using `dbDelta`. They use the per-site prefix `$wpdb->prefix`. The BuddyPress activity and group tables they join against use `base_prefix`.

**`{prefix}buddyboss_media_albums`** (buddyboss-media.php:151-161)

| column | type | meaning |
|---|---|---|
| `id` | bigint(20) NOT NULL AUTO_INCREMENT, PK | album ID; appears in URLs |
| `user_id` | bigint(20) NOT NULL | creator (for group albums: the member who created it) |
| `group_id` | bigint(20) NULL | NULL = profile album; otherwise the BP group ID |
| `date_created` | datetime NULL DEFAULT '0000-00-00' | `bp_core_current_time()` at creation |
| `title` | text NOT NULL | stored from slashed `$_POST`, run through `wp_strip_all_tags`; output uses `stripcslashes` (album-template.php:474) |
| `description` | text NULL | same handling |
| `total_items` | mediumint(9) NULL DEFAULT 0 | denormalised photo count, unreliable (see §7) |
| `privacy` | varchar(50) NULL DEFAULT 'public' | see §3 |

Indexes: PRIMARY KEY (id) only.

**`{prefix}buddyboss_media`** (buddyboss-media.php:163-180): one row per (activity, attachment).

| column | type | meaning |
|---|---|---|
| `id` | bigint(20) AUTO_INCREMENT PK | row ID |
| `blog_id` | bigint(20) NULL | `get_current_blog_id()` |
| `media_id` | bigint(20) NOT NULL | attachment post ID |
| `media_author` | bigint(20) NOT NULL | uploader (`get_current_user_id()`; the migration uses `post_author`) |
| `media_title` | text | `esc_attr()`'d attachment title sent by JS (photo-hooks.php:128, 635) |
| `album_id` | bigint(20) | album, or NULL |
| `activity_id` | bigint(20) NULL | owning BP activity. Can be an `activity_update`, an `activity_comment`, a group activity, or a bbPress `bbp_*` activity |
| `privacy` | varchar(50) DEFAULT 'public' | from `$_POST['media_visibility']`, which is never sent (see §3) |
| `favorites` | bigint(20) DEFAULT 0 | **never read or written** anywhere |
| `upload_date` | datetime DEFAULT '0000-00-00 00:00:00' | written with format `%d` (media-functions.php:174; bbm-migrate.php:71, 104), so the date string is integer-cast and the stored value is garbage or a zero date |

Indexes: `media_id`, `media_author`, `album_id`, `media_author_id (album_id, media_author)`, `activity_id`.

Rows are written by `bbm_update_media_table()` (media-functions.php:153-177), but only if `bbm_is_media_row_exists()` returns false (185-197).

### 1.2 Options
- **`buddyboss_media_plugin_options`** (array): a site option when network-activated, otherwise a normal option (main-class.php:355). It is merged over defaults (main-class.php:107-128). `option()` **lowercases the key** (main-class.php:839), so the upper-case defaults are unreachable dead entries: `UPDATE_MENUS`, `INJECT_MARKUP`, `ADD_TPL_HOOKS`, `LOAD_CSS`, `LOAD_JS`, `USE_WP_CACHE`, `TYPES`, `ACTIVE_TYPES`.

| key | stored values | default | where it's used |
|---|---|---|---|
| `component-slug` | text | unset → `'photos'` (media-functions.php:50) | profile/group tab slug (photo-class.php:72-76) |
| `all-media-page` | page ID | unset | Global Photos page |
| `activity-photo-size` | `medium` \| `buddyboss_media_photo_wide` | unset → `'large'` (photo-hooks.php:19-28) | computed but **never used**: the renderer hardcodes `'large'` (photo-hooks.php:283-288, 437) |
| `activity-custom-template` | `yes` (Grid) \| `no` (Activity Posts) | unset → `yes` | grid vs normal entries on media pages (media-template.php:210-217) |
| `enable_tagging` | `yes` or absent | unset (off) | friend tagging |
| `files-per-batch` | int ≥1 | 4 | Plupload max files; also raises `comment_max_links` |
| `rotation_fix` | `'on'` or absent | false | EXIF fix; checked with `=== 'on'` (image-rotation-fixer.php:22) |
| `delete_media_permanently` | `yes` or absent | unset | `wp_delete_attachment` on removal |
| `enable_js_debug` | `yes` or absent | unset | unminified JS, but only if `SCRIPT_DEBUG` is also defined (photo-class.php:266) |
| `show_uploadbox` | `yes` or absent | unset | yes = native file picker, no Fancybox upload modal |
| `bbpress_media_support` | `yes` or absent | unset | bbPress attachments |
| `group_media_support` | `'on'` / `''` | true | group photos (validate: admin.php:431) |
| `group_albums` | `'on'` / `''` | true | group albums (admin.php:432) |
| `notices_legacy` | bool | true | set false via `?disable_media_legacy_notice` (main-class.php:874-878) |

- **`buddyboss_media_support_options`**: a registered setting (Support tab) with no fields (admin.php:215-220).
- **`buddyboss_media_db_version`**: `'3.1.7'` (`BUDDYBOSS_MEDIA_PLUGIN_DB_VERSION`, buddyboss-media.php:27, 186).
- Migration state options (bbm-migrate.php):
  - `buddyboss_media_migration` (bool flag)
  - `bbm_db_album_migrate_ids` (array of activity IDs)
  - `bbm_db_migrate_progress` (int)
  - `bbm_db_migrate` (`'success'`)
  - `bbm_db_album_migrate` (`'success'`)
- Transient `bblicenses_switch__show_admin_notices` (buddyboss-plugin-updater.php:57-82).
- Cookie `bp-bboss-is-media-page=yes`, set in PHP (album-functions.php:708-716) and in JS (buddyboss-media.js `setMediaPageCookie`). It tells AJAX requests they come from the global page.

### 1.3 Meta keys

**Activity meta (`bp_activity_meta`)**

| key | value | written | read |
|---|---|---|---|
| `buddyboss_media_aid` | array of attachment IDs (single int on very old data) | photo-hooks.php:137; media-edit-activity.php:44; photo-class.php:706 | everywhere via compat |
| `buddyboss_pics_aid`, `bboss_pics_aid` | legacy single attachment ID (BuddyBoss theme 3.x "pics") | not written | media-compat.php:19; querystring meta_query; migration |
| `buddyboss_media_action` | action string `'%USER% posted a photo'` / `'%USER% posted N photos'` [+ `' in the group <a…>'`] | photo-hooks.php:89-106, 136 | photo-hooks.php:162, 547 |
| `buddyboss_pics_action`, `bboss_pics_action` | legacy action text | not written | compat (media-compat.php:30) |
| `buddyboss_media_album_id` | album ID | album-functions.php:201, 627; deleted at 660 and in delete_album 110-117 | listing filters, move button, Wall override |
| `bboss_media_tagged_friends` | array of user IDs | tagging class:265 | tagging |
| `bbwall-activity-privacy` | `onlyme` / `loggedin` / album privacy | main-class.php:990-996 (Wall only, written **while rendering**) | BuddyBoss Wall |
| `favorite_count` | BP core | — | read only |

**Post meta**
- `bbm_bbpress_attachment_ids`: array of attachment IDs (strings from `$_REQUEST`) on bbPress topic/reply posts (class-bbm-bbpress-media.php:228, 230).
- Read only: `_bbp_activity_id`, `_bbp_reply_count`.

**User meta**: read only. `bp_latest_update` (media-functions.php:469) and `bp_favorite_activities` (class-bbm-bbpress-media.php:338).

**Group meta**: `media_status` = `members` | `mods` | `admins`. It controls who can create group albums (class-bbm-group-media.php:83-86; functions:116). Default fallback is `members`.

**Comment meta**: none. "Comments" means BP activity comments.

**Post types / taxonomies / REST routes / shortcodes**: none.

### 1.4 Attachments
- Upload goes through AJAX `buddyboss_media_post_photo`, which calls `media_handle_upload('file', 0)` (photo-hooks.php:585-643). The attachment gets **post_parent 0** and the uploader as author, in the standard uploads directory.
- The `upload_dir` filter `buddyboss_media_upload_dir()` is a pass-through to the filter `buddyboss_media_upload_dir` (photo-hooks.php:607-611, 679-681). Nothing in the plugin changes the path.
- Nonce `bbm-media-upload` in field `_wpnonce_post_update`. The response is JSON `{status, attachment_id, url (150px tn), name}`.
- Image sizes (photo-class.php:195-200):
  - `buddyboss_media_photo_tn` 150×150, cropped
  - `buddyboss_media_photo_wide` 750×9999
  - `buddyboss_media_photo_large` 2048×2048
- The plugin adds no attachment meta. Attachments uploaded but never posted are orphans with no marker.
- Allowed types `jpg,jpeg,gif,png,bmp`, max `15mb`. Both are filterable (photo-class.php:246-247).

### 1.5 DB version and the upgrade in bbm-migrate.php
- **Trigger.** On `bp_init` priority 5 (main-class.php:611-621): if `buddyboss_media_db_version` exists and is not `'3.1.7'`, it re-runs dbDelta and sets `buddyboss_media_migration=true`.
  - Fresh activations set the version directly, so the migration never triggers on a fresh install, even if older theme "pics" data exists.
- **Runner.** `bbm_table_migrate()` runs on `bp_init` priority 10, skipped during AJAX (bbm-migrate.php:262-297). It creates `BBMediaMigration`, which:
  1. On construction, collects every activity ID that has meta `buddyboss_media_aid`, `buddyboss_pics_aid` or `bboss_pics_aid` into option `bbm_db_album_migrate_ids` (162-175).
  2. Shows an admin notice linking to Settings → **BBM Migration** (`options-general.php?page=bbm-migration`) (193-205). The admin clicks "Migrate Changes" repeatedly.
  3. On each POST: `bbm_updating_media_table()` processes 500 activities per click. It reads the compat meta and inserts one `buddyboss_media` row per attachment, with `media_author=post_author`, `media_title=post_title`, `upload_date=post_date` (broken by the `%d` format). Deleted attachments are skipped. Progress is saved in `bbm_db_migrate_progress`, and `bbm_db_migrate='success'` is set when finished (21-123).
  4. `bbm_update_album_id()` copies activity meta `buddyboss_media_album_id` into `buddyboss_media.album_id` (126-159).
  5. Multisite super admins loop over all sites (279-288). Afterwards `buddyboss_media_migration` is deleted.
- **What it migrates from.** Activity-meta-only storage. That covers the BuddyBoss theme 3.x built-in "BuddyBoss Pics" (`themes/buddyboss-3.1.3/buddyboss-inc/buddyboss-pics/buddyboss-pics-loader.php:727-728` writes `buddyboss_pics_action`/`buddyboss_pics_aid`) and pre-3.1.7 Media data. The legacy meta keys are not rewritten.
- **Legacy bail-out.** If the theme contains `buddyboss-inc/buddyboss-wall/buddyboss-wall-loader.php`, the plugin loads nothing and shows an "update theme to 4.0" notice (main-class.php:870-892, 590-600).

---

## 2. Features

**Load conditions.** BuddyPress must be active (buddyboss-media.php:73-76). The Activity component must be active (main-class.php:603-608). Not running on a legacy theme.

### Upload and display
- **Photo upload in the activity post form** (profile, sitewide, group, Global Photos page). The "Add Photos" button is injected before `#whats-new-content`.
  - It opens a Fancybox modal with a drop zone, a caption textarea (with `bp-suggestions` @mentions), a Wall privacy select (only if BuddyBoss Wall privacy is enabled) and a Post button.
  - Plupload does a bulk upload, capped at `files-per-batch`.
  - With `show_uploadbox=yes`, the native file picker is used instead of the modal.
  - On `post_update`, a JS prefilter appends `<a class="buddyboss-media-photo-link" href="{url}" title="{name}">{name}</a>` per photo to the content and posts `pics_uploaded[]`.
  - Server: `bp_activity_after_save` writes the aid/action meta and the table rows, then fires `buddyboss_media_photo_posted`.
  - Files: photo-class.php:389-564 (templates); photo-hooks.php:72-150; buddyboss-media.js `BuddyBoss_Media_Uploader`.
  - Removing a queued photo deletes the attachment through core REST (`wp.api.models.Media`, force). The legacy JS does this; the Nouveau JS doesn't (buddyboss-media.js:937-940).
- **Activity rendering.** The `bp_get_activity_content_body` filter adds a `.bbmedia-grid-wrapper` collage (photo-hooks.php:204-514):
  - 1 photo full width; 2 side by side (a "tall" variant if both are portrait); 3 as 1+2; 4 or more show 4 with a "+N" overlay and the rest hidden.
  - Images use size `large`. The lightbox uses `buddyboss_media_photo_large`, or `large` on mobile.
  - CSS hides the raw photo links (buddyboss-media.css:445-446).
  - When group media is disabled, `off_bp_get_activity_content_body` outputs a plain file link instead (photo-hooks.php:517-536).
- **Custom activity action.** "{User} posted a photo / posted N photos [in the group X]" plus time-since and permalink (photo-hooks.php:153-201).
  - bbPress-component activities are skipped.
  - With BuddyBoss Wall active, this only applies when Wall's `activity-posted-text`=yes (photo-class.php:135-147).
- **Member directory "latest update".** Shows the photo action text, and a "new photo" text is linkified if present (photo-hooks.php:538-573). Separately, the photo link is stripped from the latest update, falling back to the previous update (media-functions.php:445-475).
- **Activity comments with photos.** A comment uploader is added to `.ac-reply-content`. A prefilter on `new_activity_comment` stores meta and rows on the comment activity. Grids render in comments via the `bp_activity_comment_content` filter (class-bbm-comment-media.php:55-58; photo-hooks.php:242-254). `activity_comment` items are included in media listings (class-bbm-comment-media.php:150-158).

### Viewing
- **Lightbox: PhotoSwipe 4.1.3.** The markup is printed in `wp_footer` (main-class.php:468-540). It has caption, counter, share, fullscreen, zoom, and:
  - Favorite: AJAX `bbm_activity_mark_fav`/`unfav`, using BP activity favorites at activity level.
  - Comment: redirects to the activity permalink with `?mcomment={id}`, which auto-opens the comment form (legacy JS only).
  - Delete: owner only, AJAX `buddyboss_delete_media`.
  - There is **no viewer-choice setting.** Fancybox 3.5.7 is used only for the upload modals.
- **Profile Photos tab.** Nav item "Photos <span>N</span>" with slug from `component-slug` (default `photos`), position 80 (photo-class.php:572-619). Subnavs:
  - "Uploads" `my-gallery` (default, position 10)
  - "Albums" `albums` (position 11)
  - The count comes from `bbm_total_photos_count()`: table rows for the user, excluding spam and hidden-sitewide activities (photo-functions.php:13-26). It is refreshed by AJAX `bbm_photo_counts` after posting.
  - Admin bar: My Account → Photos → Uploads/Albums (photo-class.php:621-649).
  - On your own profile, the post form is reduced to a drop zone by inline CSS (photo-class.php:441-480).
- **Uploads listing.** BP activity loop filtered by `bp_ajax_querystring` (media-template.php:58-138): activities with an aid key, for the displayed user. With the Grid setting, each photo is a thumbnail tile via `activity/buddyboss-media-entry.php` and `buddyboss-media-activity-loop.php`. The loop uses BP "Load More" — **no infinite scroll**. Album privacy is applied through SQL (§3).
- **Global Photos page.** The admin picks a WP page. `the_content` appends either the photos template or, when `mediatype=albums`, the albums template (media-template.php:11-51).
  - Rewrites: `{slug}/([^/]*)/page/([0-9]+)` and `{slug}/([^/]*)` set `mediatype` (main-class.php:631-646). Permalinks must be flushed manually.
  - Adds body class `buddyboss-media-all-media`, disables canonical redirects (album-functions.php:690-700), removes `wp_trim_excerpt` as a Jetpack fix, and runs `SET SQL_BIG_SELECTS=1`.
- **Group Photos tab.** `BBM_Group_Media extends BP_Group_Extension`: slug = component slug, name "Photos <span>N</span>", position 105 (class-bbm-group-media.php).
  - `/photos/` redirects to `/photos/uploads/`. "Albums" subnav appears if `group_albums` is on.
  - Group admin settings screen: "Which members of this group are allowed to create album?" (`media_status`).
  - Count from `bbm_groups_media_photo_count()`.
  - Posting requires group membership.

### Albums, tagging, editing
- **Albums**: see §4.
- **Move photo to album.** An "Album" button in the activity meta for the activity author, or group members in a group, opens a form (AJAX `buddyboss_media_move_media`). Outside a group, group activities fetch the user's albums in that group with AJAX `buddyboss_get_group_albums` (legacy JS only). Files: album-template.php:557-577; album-functions.php:550-683.
- **Friend tagging** (needs `enable_tagging=yes` and the Friends component):
  - The author of a photo activity gets a "Tag Photo" button. A modal lists friends with checkboxes, 20 per page, with search when there are more than 20 (AJAX `buddyboss_media_get_tags`).
  - Each checkbox toggles a tag (AJAX `buddyboss_media_tag_friends`). "Done Tagging" (AJAX `buddyboss_media_tag_complete`) rebuilds BP notifications and returns the updated action and tooltip.
  - The action gets " - with You, A, B and N others"; the overflow names go in a Tooltipster tooltip.
  - Files: tagging/*.php; templates `tag-friends.php`, `loop-tagged-friends.php`.
- **Tag notification.** Component `photos`, action `buddyboss_media_tagged`, text "{tagger} tagged you in a photo", linking to the activity permalink. Removed when the activity is deleted; marked read on the single-activity permalink.
- **Delete photo.** From the lightbox (photo-class.php:675-726):
  - Removes the table row, decrements the album count, and removes the ID from `buddyboss_media_aid`.
  - If it was the last photo, the whole activity is deleted (author only).
  - Attachment deleted only if `delete_media_permanently=yes`.
  - **No nonce, and no owner check on the multi-photo branch.**
- **Activity deletion.** `bp_activity_deleted_activities` removes the rows. With delete-permanently on, it also deletes the attachments, unless the activity is a bbPress activity whose post still exists (media-functions.php:203-250). `bp_before_activity_delete` adjusts album counts (album-functions.php:226-285).
- **Admin deletes an attachment** (`delete_post`, **JPEG only**): deletes **all** table rows for that activity, and deletes the activity if it held exactly one photo (media-template.php:294-318).
- **User deletion.** Deletes the user's album rows only (media-functions.php:435-443).
- **bbPress attachments** (`bbpress_media_support=yes` and bbPress active):
  - An uploader in the topic/reply form (`bbp_theme_before_*_form_submit_wrapper`) adds hidden `bbm_bbpress_attachments[]` inputs. Saved to post meta on new topic, new reply, and any `edit_post` (nonce `bbm_bbpress_attachments_update`).
  - A grid is appended to topic/reply content (front end only).
  - The bbPress activity content gets the photo links plus `pics_uploaded`, so it is **also** recorded in the activity meta and the table (class-bbm-bbpress-media.php:426-449).
  - The edit screen shows existing attachments with remove buttons.
- **BuddyPress Edit Activity compatibility** (`bea_*` hooks; media-edit-activity.php): shows and lets you remove or add photos while editing. It rewrites `buddyboss_media_aid` but does not delete table rows.
- **Mobile rotation fix.** For JPEGs, reads the EXIF Orientation and rewrites the original file with GD at quality 100, then regenerates the metadata (image-rotation-fixer.php). Orientations 2 and 4 reference an undefined `$dimg`. There is an admin notice if EXIF is missing.
- **Spam and link limits.** Akismet is disabled when `pics_uploaded` is posted (media-functions.php:421-433). `comment_max_links` is raised by files-per-batch while saving (photo-hooks.php:38-69). `a[class]` is allowed in activity KSES (photo-class.php:187-193).
- **Global side effects:**
  - `bp_activity_user_can_read` is set to `__return_true` for **all** activities (photo-class.php:172).
  - `groups_group_after_save` sets `hide_sitewide` on **all** activities of a group from its status (bbm-group-media-functions.php:282-292).
  - Body class `buddyboss-media-has-photos-type` everywhere.
  - FontAwesome 5.0.13 is loaded from a CDN.
- **GDPR.**
  - Exporter `buddyboss-media`: albums only (author, email, title, description, date, privacy, URL).
  - Eraser `buddyboss-media-albums`: deletes the user's albums, their photos (force), the activities and the rows.
  - Eraser `buddyboss-media-photos`: deletes the user's photos (`wp_delete_post` without force), activities and rows.
  - File: buddyboss-media-wp-user-export-gdpr.php. It loads even without BuddyPress. The `done` flags have bugs.

### Admin
- Top-level menu **BuddyBoss** (`buddyboss-settings`, position 3), created if missing. Submenu **Media** (`admin.php?page=bb-buddyboss-media`), with tabs General and Support (video/FAQ).
- Capability: `manage_options`, or `manage_network_options` plus a custom save handler when network-activated (admin.php:113-157, 370-392).
- Fields (admin.php:184-213), keys and defaults as in §1.2:
  - General: User Photos Slug (text); Global Photos Page (page dropdown plus New/View buttons); Activity Photo Size (select); Photo Layout (radio Grid/Activity Posts); Friend Tagging (checkbox); Max Files per Batch (number, min 1); Mobile Rotation Fix (checkbox, shows the PHP memory limit); Media Management "delete permanently" (checkbox); Enable Unminified JS (checkbox); Disable Upload Box (checkbox).
  - Forums section, shown only if bbPress is active: bbPress Media.
  - Groups: Group Media, Group Albums. JS disables Albums when Media is unchecked.
- Admin notices: BuddyPress missing, Activity component disabled, legacy theme, EXIF missing, BuddyBoss Updater missing (with a remote check), migration needed.

---

## 3. Privacy model

There are two independent mechanisms.

### A. Album privacy (`buddyboss_media_albums.privacy`)

**Values by form**
- **Profile albums** (members templates): `public` (Everyone), `private` (Only Me), `members` (Logged In Users), `friends` (My Friends, if Friends is active).
  - The legacy template shows the select **only if BuddyBoss Wall is active** (members/single/buddyboss-media-album-create.php:33-56).
  - The Nouveau template always shows it.
- **Group albums**: options from `bbm_get_visibility_lists(true)` (media-privacy.php:68-97) with `loggedin` renamed to `members`. That gives `public` (unless Wall's `disable_everyone_option`), `members`, `onlyme`, `friends`, `grouponly`.
  - That function **returns `[]` if Wall is inactive**.
  - Group albums can therefore hold `onlyme`/`grouponly`, values profile albums never have.

**NULL and empty privacy.** If no select is submitted, or it is empty, then `filter_input(INPUT_POST,'album_privacy')` returns null. That null overrides the `'public'` default in `wp_parse_args`, so the column is stored as **NULL** (album-screens.php:88; album-functions.php:14-24). Editing works the same way.

**Album listing.** `buddyboss_media_has_albums()` (album-template.php:338-383) builds an allowed list:
- `public`
- plus `members` if logged in
- on your own profile: `'all'`, meaning no privacy filter
- plus `friends` if the viewer is a friend of the displayed user
- plus `grouponly` if the viewer is a member of the current group

`fetch_albums()` (154-227) then applies `privacy IN (list) OR user_id = me`.

When no `group_id` argument is given, albums of non-public groups are excluded unless the viewer is a member (172-186). The Global Albums page uses `user_id=0`, so it lists all users. The member albums template also calls `buddyboss_media_user_can_access_album()`, which checks group status and membership (album-functions.php:521-548).

So NULL-privacy and `onlyme` albums are visible only to their creator.

**Photos on listing pages** (Uploads, Global, group Uploads; not single-album pages). The `bp_activity_paged_activities_sql` filter `buddyboss_media_activity_filter_accessible_albums_only` (album-functions.php:306-350) LEFT JOINs the album meta and allows:
- activities with no album, or
- activities whose album is in `buddyboss_media_get_accessible_albums()` (362-395):
  - `privacy NOT IN ('private','friends'[,'members' if logged out])`
  - OR (`private` AND own album)
  - OR (`friends` AND the owner is my friend)

Consequences:
- NULL privacy is excluded by `NOT IN` (SQL NULL semantics).
- `onlyme`/`grouponly` group albums pass as if public.
- The owner's **own** `friends` albums are excluded from their own Uploads listing (bug).

**Single album page.** The activity stream is `include=` the activity IDs from `buddyboss_media.album_id` (media-template.php:102-119). Falling back to the meta when there are none. The page only renders if the album row passes the `has_albums` privacy check.

**Not enforced:** normal activity streams (sitewide, profile activity, group activity, single activity) ignore album privacy. Exception: with BuddyBoss Wall active, every render of an album activity writes `bbwall-activity-privacy` (private→`onlyme`, members→`loggedin`, otherwise the same value) and hides Wall's privacy button (main-class.php:964-997).

### B. Per-photo / per-upload privacy
- The modal select `#bbm-media-privacy` (values `public`, `loggedin`, `onlyme`, `friends`, `grouponly`) is **only mirrored into BuddyBoss Wall's `#bbwall-activity-privacy`** (buddyboss-media.js:614-626). Wall stores it as activity meta `bbwall-activity-privacy` and enforces it.
- `$_POST['media_visibility']` (photo-hooks.php:119-123) is never sent by either JS file. **So the `privacy` column is always `'public'`.**
- `bbm_is_media_visible()` (media-privacy.php:99-151) reads that column, but its only caller is commented out (photo-hooks.php:301-310). Its `grouponly` branch also passes `activity_id` as the group ID.
- The dead legacy grid (photo-screens.php:100-122) honours a `privacy` column from the third-party "BP Activity Privacy" plugin, if that plugin is present.

---

## 4. Albums

### Lifecycle
- **URLs**
  - Profile albums: `{user_domain}{slug}/albums/`; single album `{user_domain}{slug}/albums/{id}/` (`bp_action_variable(0)`).
  - Group albums: `{group_permalink}{slug}/albums/`; single `…/albums/{id}/` (`bp_action_variable(1)`, album-functions.php:146-160).
  - Create: `?album=new`. Edit: `?album={id}`. Delete: `?delete={id}&nonce=` (nonce `bboss_media_delete_album`).
  - All handled on `template_redirect` by `buddyboss_media_albums_process_update()` (album-screens.php:70-145).
- **Create/edit form fields**: `album_title` (required), `album_description`, `album_privacy`, `btn_submit`, nonce `buddyboss_media_edit_album`.
  - On create, redirects to the new album.
  - There is **no ownership check on edit**, and no server-side `bbm_groups_user_can_create_albums()` check on create. The UI gates it via template checks.
  - Data function: `buddyboss_media_update_album($args)`. Defaults: id, title, description, group_id NULL, privacy `'public'`, `user_id` = logged-in user, `date_created` (album-functions.php:11-67). Edit updates only title, description and privacy.
- **Delete**: `buddyboss_media_delete_album($album_id)` (77-120).
  - Allowed for the author or `manage_options`. In a group: `bbm_groups_user_can_delete_albums()`, which allows group admins, mods, or the member who created it.
  - Deletes the album row and every `buddyboss_media_album_id` meta row. The photos go back to "uploads".
  - `buddyboss_media.album_id` is **not** cleared.
- **Adding photos**: post from the single-album page. The `buddyboss_media_photo_posted` hook `buddyboss_media_activity_add_album_id()` (198-218) sets the meta, `total_items += count`, and the column. There is no per-photo album membership; an album is assigned per activity.
- **Moving**: `buddyboss_media_ajax_move_media` (550-683):
  - Profile context: the activity author must also be the album author.
  - Group context: any group member.
  - Old album −1 (always one, regardless of photo count); new album + row count.
  - Updates the meta and column; "[None]" removes them.
  - The dropdown lists `user_id=me AND group_id IS NULL` in a profile, and all of the group's albums in a group (photo-class.php:502-506).
- **Cover / avatar**: no stored cover. It is the thumbnail of `MAX(media_id)` per album from the table, using the default `thumbnail` size, or a placeholder (filter `buddyboss_media_album_default_image`) (album-template.php:289-332, 444-466).
- **Count**: `total_items`. If 0, recomputed from the table and saved (518-546).
- **Group albums**: need `group_media_support` and `group_albums`. Create permission is groupmeta `media_status` (`bbm_groups_user_can_create_albums()`, functions:141-193). The edit and post form on a single group album require delete permission (groups/single/buddyboss-media-album.php:18, 32).

### Album loop class
`BuddyBoss_Media_Albums` (album-template.php:12-334):
- Constructor args: `page` 1, `per_page` 20, `page_arg` `'grpage'`, `user_id` 0, `group_id`, `search_terms`, `include`, `privacy` (a quoted CSV string, or `"'all'"`), `orderby` `a.date_created`, `order` DESC.
- `?grpage=`/`?num=` override page and per-page; pagination is built with `paginate_links`.
- Methods: `has_albums`, `next_album`, `rewind_albums`, `albums`, `the_album`, `album_avatar($album='')`.
- Global: `$buddyboss_media_albums_template`.

### Public template tags (signatures)
- Loop:
  - `buddyboss_media_has_albums( $args = '' )`
  - `buddyboss_media_albums()`
  - `buddyboss_media_the_album()`
  - `buddyboss_media_albums_pagination_links()` / `buddyboss_media_albums_get_pagination_links()`
- Album fields:
  - `buddyboss_media_album_id()` / `buddyboss_media_album_get_id()`
  - `buddyboss_media_album_permalink()` / `buddyboss_media_album_get_permalink()`
  - `buddyboss_media_album_avatar( $args = '' )` / `buddyboss_media_album_get_avatar( $args = '' )`. Defaults: height 50, width 50, class `buddyboss_media_album_avatar avatar`.
  - `buddyboss_media_album_title()` / `buddyboss_media_album_get_title()`
  - `buddyboss_media_album_description()` / `buddyboss_media_album_get_description()`
  - `buddyboss_media_album_short_description( $characters_count = 100 )` / `buddyboss_media_album_get_short_description( $characters_count = 100 )`
  - `buddyboss_media_album_date()` / `buddyboss_media_album_get_date()`, output "created %s ago"
  - `buddyboss_media_album_photos_count()` / `buddyboss_media_album_get_photos_count()`, output "%s photo(s)"
  - `buddyboss_media_album_privacy()` / `buddyboss_media_album_get_privacy()`
- Buttons and permissions:
  - `buddyboss_media_btn_move_media()` (auto-hooked on `bp_activity_entry_meta`)
  - `buddyboss_media_btn_delete_album( $album_id = false )`
  - `bbm_group_media_btn_delete_album( $album_id = false )`
  - `buddyboss_media_user_can_move_media( $activity = false )`
  - `buddyboss_media_user_can_access_album()`
- Album context:
  - `buddyboss_media_is_single_album()`
  - `buddyboss_media_single_album_id()`
  - `buddyboss_media_query_single_album( $args )`
  - `buddyboss_media_get_accessible_albums( $user_id = '' )`

Unhooked or dead functions: `buddyboss_media_activity_filter_album`, `buddyboss_media_activity_filter_sql_non_album_only`, `buddyboss_media_activity_media_non_album_only`, `buddyboss_media_activity_media_public_only_unfinished`.

---

## 5. Public API surface

**Constants**: `BUDDYBOSS_MEDIA_PLUGIN_VERSION` ('3.2.9'), `BUDDYBOSS_MEDIA_PLUGIN_DB_VERSION` ('3.1.7'), `BUDDYBOSS_MEDIA_PLUGIN_DIR`, `BUDDYBOSS_MEDIA_PLUGIN_URL`, `BUDDYBOSS_MEDIA_PLUGIN_FILE`. `BUDDYBOSS_DEBUG` is referenced but never defined (photo-template.php:189).

**Globals and objects**
- `buddyboss_media()` returns `$buddyboss_media`, a `BuddyBoss_Media_Plugin` singleton. It offers `option($key)`, `is_group_media_enabled()`, `is_group_albums_enabled()`, `->types->photo`, and `->templates_dir`, `->assets_url` etc.
- `buddypress()->photos` is the `BuddyBoss_Media_Type_Photo` (a `BP_Component`; ID = configured slug; `active_components['photos']`).
- `->types->photo->hooks` is `BuddyBoss_Media_Photo_Hooks`.
- Other globals: `$buddyboss_media_albums_template`, `$bb_load_media_template`.
- Other classes: `BuddyBoss_Media_Admin`, `BuddyBoss_Media_Paginated`, `BuddyBoss_Media_Tagging[_Hooks|_Notifications]`, `BBM_BBPress_Media`, `BBM_Comment_Media`, `BBM_Group_Media`, `BBMediaMigration`, `Media_WP_User_Export_GDPR`.

**Other public functions**
- Core:
  - `buddyboss_media_default_component_slug()`
  - `buddyboss_media_component_slug()`
  - `buddyboss_media_is_media_listing()`
  - `buddyboss_media_cookies_is_global_media_page()`
  - `buddyboss_media_compat($key)`
  - `buddyboss_media_compat_get_meta($activity_id,$type)`
  - `bbm_update_media_table($attachment_id,$media_title,$activity_id,$media_privacy)`
  - `bbm_is_media_row_exists($activity_id,$media_id)`
  - `bbm_get_activity_media($act_id)`
  - `bbm_activity_media_ids($activity_id)`
  - `bbm_total_photos_count()`
  - `bbm_generate_media_activity_content($ids)`
- Privacy: `bbm_get_media_visibility()`, `bbm_get_groups_media_visibility()`, `bbm_get_visibility_lists($is_group_media=false)`, `bbm_is_media_visible($media_id,$uid,$is_super_admin)`.
- Groups: `bbm_is_group_media_page()`, `bbm_is_group_media_screen($slug)`, `bbm_group_media_tabs($group=false)`, `bbm_group_get_media_status($group_id=false)`, `bbm_group_show_media_status_setting($setting,$group=false)`, `bbm_groups_user_can_create_albums($group_id=0,$user_id=0)`, `bbm_groups_user_can_delete_albums($album_id,$group_id=0,$user_id=0)`, `bbm_groups_media_photo_count($group_id)`.
- bbPress: `bbm_is_bbpress()`, `bbm_has_bbpress()`, `bbm_is_user_admin()`, `bbm_is_user_moderator()`.
- Templates: `buddyboss_media_load_template($t)`, `buddyboss_media_locate_template($t)`, `buddyboss_media_buffer_template_part($t,$echo=true)`, `buddyboss_media_check_custom_activity_template_load()`.
- Legacy photo grid loop, unused by the shipped templates: `buddyboss_has_photos()`, `buddyboss_the_photo()`, `get_buddyboss_media_photo_{attachment_id|image|tn|permalink|ajaxlink|link|caption}()`, `buddyboss_media_photo_caption()`, `buddyboss_media_pagination()`, `buddyboss_media_ajax_photo($activity_id)`, `get_buddyboss_media_photo_action()`.

**Actions fired**
- `buddyboss_media_photo_posted` ($activity, $attachment_ids, $action)
- `buddyboss_media_add_attachment` ($aid)
- Templates also fire the standard BP hooks.

**Filters fired** (arguments: value unless noted)
- Options: `buddyboss_media_option`, `buddyboss_media_option_{key}`, `buddyboss_media_is_legacy`, `buddyboss_media_type_photo_slug`, `buddyboss_media_upload_dir`.
- Uploader: `buddyboss-media-uploader-{filesize|filetypes|runtimes|multiselect|swf-url|xap-url|embed-panel|temp-image}`.
- JS data: `buddyboss_media_js_translations`, `buddyboss_media_js_app_state`, `buddyboss_media_js_vars`.
- Display: `buddyboss_media_activity_action`, `buddyboss_media_photos_body_class`, `buddyboss_media_load_custom_activity_template`, `buddyboss_media_load_template_filter`.
- Screens: `buddyboss_media_screen_photo_grid`, `buddyboss_media_screen_albums`, `buddyboss_media_screen_content_pages_sql`, `buddyboss_media_screen_content_sql`.
- Albums:
  - `buddyboss_media_albums_loop_args`
  - `buddyboss_media_has_albums` ($has, $template, $args)
  - `buddyboss_media_album_permalink`, `buddyboss_media_album_default_image`
  - `buddyboss_media_btn_delete_album` ($html, $album_id)
  - `bbm_group_media_btn_delete_album` ($html, $album_id)
  - `buddyboss_media_user_can_move_media` ($can, $activity)
- Tagging: `buddyboss_media_user_can_tag_in_activity` ($can, $activity), `buddyboss_media_tag_friends_list`, `bboss_media_tagged_friends`.
- Group permissions: `bbm_groups_user_can_create_albums` ($can, $group_id, $status, $user_id), `bbm_groups_user_can_delete_albums`, `bbm_group_get_media_status` ($status, $group_id), `bbm_group_media_status_fallback`.
- Privacy: `bbm_get_media_visibility_filter`, `bbm_get_groups_media_visibility`, `bbm_media_visibility_filter` ($visible, $visibility, $media_id).
- Misc: `bbm_get_media_is_favorite`, `bbm_generate_media_activity_content`, `bbm_get_activity_media`, `bbm_is_bbpress`, `bbm_bbpress_embed_image_size`.
- In comments only, not live: `buddyboss_media_grid_pics_per_page`, `bbm_activity_photo_wrap_size`.

**AJAX actions** (all `wp_ajax_*`, logged-in only)
- `buddyboss_media_post_photo`
- `buddyboss_delete_media`
- `bbm_activity_mark_fav`, `bbm_activity_mark_unfav`
- `bbm_photo_counts`
- `buddyboss_media_move_media`
- `buddyboss_get_group_albums`
- `buddyboss_media_get_tags`, `buddyboss_media_tag_friends`, `buddyboss_media_tag_complete`
- `buddypress_edit_activity_media_content`

There are no REST routes and no shortcodes. The JS uses core `wp/v2/media` DELETE through `wp-api`.

**JS globals**
- Localized data: `BBOSS_MEDIA` {photo_component_slug, is_media_page, is_photo_page, media_upload_nonce, fetchingL10n}; `BuddyBoss_Media_Appstate` (translations, app state, `enable_tagging`, `activity_header_selector`); `bbpress_media`.
- Objects: `window.BuddyBoss_Media_Uploader`, `BuddyBoss_Edit_Media_Uploader`, `BuddyBoss_Comment_Media_Uploader`, `BuddyBoss_bbPress_Media_Uploader`, `BuddyBoss_Media_Util`, `BBMediaTooltips`.
- Global functions: `buddyboss_media_initiate_media_move`, `buddyboss_media_submit_media_move`, `buddyboss_media_initiate_tagging`, `buddyboss_media_tag_friends_complete`, among others.

**Template overrides: the loader.** `buddyboss_media_load_template($name)` (media-template.php:146-154) uses `include_once`, so each template loads at most once per request. It checks, in order:
1. `STYLESHEETPATH/buddyboss-media/{name}.php`
2. `TEMPLATEPATH.'buddyboss-media/'…`. A slash is missing, so the parent-theme check effectively never matches: **only child-theme or active-theme overrides work**.
3. The plugin's `templates/`.

`buddyboss_media_locate_template()` (165-175) works the same way. The template name depends on the BP template pack:
- **Legacy**: `global-media`, `global-media-albums`, `group-media`, `members/single/buddyboss-media-{photos|albums|album|album-create|album-edit}`, `groups/single/…` (same set), `tag-friends`, `loop-tagged-friends`.
- **Nouveau**: the same names prefixed with `bp-nouveau/` (media-template.php:15-25; album-screens.php:27-40; photo-screens.php:207-212; class-bbm-group-media.php:52-62).

So a child theme's `buddyboss-media/global-media.php` and `global-media-albums.php` override the **legacy-pack** Global Photos page:
- `global-media.php`: "All Photos | All Albums" tabs, the post form, and the activity loop. It uses `activity/buddyboss-media-activity-loop` in Grid mode.
- `global-media-albums.php`: tabs plus the album directory loop with pagination, cover, title, count/date and short description.

Under Nouveau the overrides must live at `buddyboss-media/bp-nouveau/global-media.php` and `…/global-media-albums.php`.

**Second override mechanism.** Activity entry and loop templates go through BuddyPress's template stack:
- The `bp_get_template_part` filter prepends `activity/buddyboss-media-entry.php` (Nouveau: `bp-nouveau/activity/buddyboss-media-entry.php`) for `activity/entry`.
- The plugin's `templates/` directory is registered as a stack location at priority 13 (media-template.php:221-258, 279-281).
- Under Nouveau, `bp_nouveau_object_template_path` swaps `activity/activity-loop.php` for `bp-nouveau/activity/buddyboss-media-activity-loop` via the loader above (260-277).
- `bp_located_template` adds plugin and theme fallbacks when the current component is the Photos component (photo-hooks.php:646-677).

---

## 6. Integrations
- **BuddyPress components**
  - Activity: required; the core storage.
  - Members: profile nav, admin bar, latest update.
  - Groups: group extension, group albums, groupmeta, `hide_sitewide` side effect.
  - Friends: tagging, friends-only albums, privacy option.
  - Notifications: tag notifications.
  - Messages is not touched. Favorites are BP activity favorites.
- **bbPress (>2.2)**: topic/reply photo attachments, a grid in content, and also activity meta plus table rows for bbPress activities. bbPress-component activities keep their own action text.
- **Legacy vs Nouveau template packs**:
  - Separate template trees.
  - Different JS file: `buddyboss-media.js` (depends on `wp-api`) vs `buddyboss-media-nouveau.js`.
  - Nouveau JS lacks: REST delete of removed queued uploads, the `?mcomment` comment-open, and the cross-context group-album fetch for moving. It submits `#whats-new-form` instead of clicking the button. It also handles `activity_filter`.
  - Nouveau pages load the activity stream via BP AJAX (`data-bp-list="activity"`). The nouveau photos template uses `bp_nouveau_groups_activity_post_form()`.
  - Localized `bp_core_get_js_strings` activity params are rebuilt on media pages (media-functions.php:295-419).
  - Nouveau user album forms always show privacy; legacy ones only show it with Wall.
- **BuddyBoss theme**: the plugin bails if a legacy theme (≤3.x with the bundled Wall) is detected. Theme 4.3.4 has only CSS for `#buddyboss-media-add-photo-button` (`buddyboss-customizer-loader.php:983`). It reads `BuddyBossSwiper.reset()` if the theme defines it. **No `buddyboss-media/` overrides exist in any theme in this install.**
- **BuddyBoss Wall** (not installed here):
  - Privacy select and sync.
  - `bbwall-activity-privacy` overwrite.
  - `activity-posted-text` gate.
  - Like-icon CSS (main-class.php:935-961).
  - Greeting filter `buddyboss_wall_greeting_template` (photo-hooks.php:683-696).
- **Others**: BuddyPress Edit Activity (`bea_*`), Akismet, Jetpack fix, "BP Activity Privacy" (dead grid path), BuddyBoss Updater licensing (product ID 116).

---

## 7. Migration notes

1. **Photo set = union of three sources.**
   - (a) `buddyboss_media` rows (activity_id, media_id).
   - (b) Activity meta `buddyboss_media_aid` (array, or a single int on old data) and legacy `buddyboss_pics_aid`/`bboss_pics_aid` (single int).
   - (c) Post meta `bbm_bbpress_attachment_ids`.
   - Rows are missing when the BBM migration was never completed (`bbm_db_migrate != 'success'`), or when the plugin was freshly activated over existing theme "pics" data.
   - Meta and rows diverge after Edit Activity, after an admin deletes a JPEG (all rows of the activity removed, meta kept), and after user deletion.
   - Skip attachment IDs whose post no longer exists. The plugin's own queries `INNER JOIN posts WHERE post_type='attachment'`.
2. **Don't double-count bbPress.** Topic/reply post meta and the bbPress activity's aid meta and rows refer to the same attachments.
3. **Activity comments carry photos.** `activity_comment` activities can hold aid meta and rows. Keep the parent-thread context (`item_id`/`secondary_item_id`).
4. **Album membership.**
   - Meta `buddyboss_media_album_id` is authoritative for listings and the move button. The column `album_id` is authoritative for single-album pages and covers.
   - After an album is deleted, the meta is removed but the column stays: treat albums that don't exist as "no album".
   - The meta can also exist without the column if `bbm_update_album_id` never ran.
   - Membership is per activity: all photos of one post share an album.
5. **Albums.**
   - Run `stripslashes` on title and description; they were stored slashed.
   - `privacy` may be NULL or `''`. Today that means owner-only in listings, and it is excluded by the accessible-albums SQL.
   - Map the group values `onlyme`, `grouponly`, `members`, `friends`.
   - `date_created` may be the zero date.
   - Recompute `total_items` from the migrated photos rather than copying it (album-functions.php:608-645 adjusts asymmetrically).
   - No stored cover; the de facto cover is the highest attachment ID in the album.
   - `user_id` may point to a deleted user, since only albums are removed on user deletion.
6. **Per-photo privacy.** The `privacy` column is effectively always `'public'`. Carry over `bbwall-activity-privacy` from activity meta if Wall was ever used. It may have been rewritten from album privacy by the render-time override.
7. **Dates and titles.** `upload_date` is unreliable; use the attachment's `post_date` or the activity's `date_recorded`. `media_title` is HTML-escaped; use the attachment's `post_title`. `favorites` is always 0; use BP activity `favorite_count` and `bp_favorite_activities`, which are per activity, not per photo.
8. **Action text.** `buddyboss_media_action` holds a localized string with a `%USER%` placeholder, frozen in the site's language at posting time. The activity's own `action` column holds BP's default text. Once Media is gone, `%USER%` text is no longer substituted unless Extras handles it.
9. **Activity content.** It contains `<a class="buddyboss-media-photo-link" href="{full-size URL}" title="…">filename</a>` per photo (also in bbPress activities and Edit Activity). Extras must hide or strip these (Media used CSS) or they will show as filename links. Full-size URLs embedded in content won't change, because the attachments stay in place.
10. **Tagging.**
    - Meta `bboss_media_tagged_friends` (array of user IDs) per activity.
    - Notifications: `component_name='photos'`, `component_action='buddyboss_media_tagged'`, `item_id`=activity, `secondary_item_id`=tagger. They render empty or vanish unless Extras registers component `photos` with a formatter for that action. The alternative is converting the rows.
11. **Group data.** Groupmeta `media_status`. Group activities use `component='groups'` with `item_id`=group. Group album `group_id`. Also note that Media forced `hide_sitewide` on all group activities of non-public groups whenever a group was saved.
12. **Attachments.**
    - Files stay where they are: standard uploads, `post_parent=0`, author = uploader.
    - The extra size files (`buddyboss_media_photo_tn`/`_wide`/`_large`) exist on disk and in the attachment metadata. Keep or register equivalents if Extras templates reference them.
    - Attachments uploaded but never posted have no Media marker and can't be identified reliably.
13. **URLs to preserve.**
    - `component-slug` (default `photos`): `/members/{u}/{slug}/`, `/{slug}/my-gallery/`, `/{slug}/albums/{id}/`, `?album=new|{id}`, `?delete=`.
    - Groups: `/groups/{g}/{slug}/uploads/`, `/{slug}/albums/{id}/`.
    - The Global Photos page and `/{page}/albums/`, `/{page}/{x}/page/{n}`.
    - Album IDs appear in URLs, so keep them or redirect.
14. **Multisite.** Media tables and options are per site (`$wpdb->prefix`, migration options per blog). Activity tables are network-wide. Options may be in `get_site_option` when Media was network-activated.
15. **Template overrides.** Child-theme `buddyboss-media/*.php` files call the template tags in §4. Extras needs compatible function shims, or the overrides need rewriting. Watch the legacy vs Nouveau path difference.
16. **Cleanup after migration.**
    - Tables `wp_buddyboss_media`, `wp_buddyboss_media_albums`.
    - Options `buddyboss_media_plugin_options`, `buddyboss_media_support_options`, `buddyboss_media_db_version`, `buddyboss_media_migration`, `bbm_db_*`, and transient `bblicenses_switch__show_admin_notices`.
    - The cookie `bp-bboss-is-media-page`.
    - Media has **no uninstall routine**, so nothing is removed automatically.
