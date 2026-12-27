# Every stored name, old and new

CommunityKit for BuddyPress was **Buddy Extras** and CommunityKit Pro was **Buddy Extras
Pro** until December 2026 (the last versions with the old names are 1.0.0 and 3.x). The code
reads none of the old names and moves nothing. This page is for moving a site by hand. It is
written from the code of CommunityKit 1.1.0 and Pro 4.0.0.

- `{base}` is BuddyPress's table prefix (`wp_` on a single site), `{prefix}` the site's own.
- Photos, albums and videos are MediaKit's: its repository has the list. What this plugin
  only reads of them is under "Names of MediaKit".
- Forum features are ForumKit's: its repository has the list.
- Anything not named here has no prefix of the plugin and stays as it is: BuddyPress's
  favorites (`bp_favorite_activities`), the column `privacy`, the relation types and
  reactions, the points' actions, the reasons and events of moderation, and Buddy Classic's
  `buddy_classic_*`.

## The order to work in

1. Back up the database and `wp-content/uploads`.
2. Deactivate the old plugins, Pro first. **Do not activate CommunityKit yet**: its first
   request creates empty tables and options, and a rename then finds the new name taken.
3. Rename what is listed below, on the database, and delete what is marked so.
4. Flush the object cache (`wp cache flush`), or a persistent cache serves the old options.
5. Put the folders `communitykit-for-buddypress` (and `communitykit-pro`) in place and activate
   them, CommunityKit first.
6. Check: `wp communitykit migrate --dry-run` answers "Nothing to migrate" (or lists what is
   missing), **Settings > CommunityKit** has the switches as they were, a limited post is
   closed to others, a suspended member is still suspended.
7. Remove the old folders **by hand or with `wp plugin delete`, after step 3**. The old
   uninstall deletes data only when its option says so, and that option is then gone.

A table and its schema option go together. If a table is not renamed, delete its schema
option too: the plugin takes the number for proof that the table is there.

## Tables

| Old | New | Schema option |
| --- | --- | --- |
| `{base}buddy_extras_member_relations` | `{base}communitykit_member_relations` | `buddy_extras_relations_schema` |
| `{base}buddy_extras_content_relations` | `{base}communitykit_content_relations` | `buddy_extras_relations_schema` |
| `{base}buddy_extras_member_actions` | `{base}communitykit_member_actions` | `buddy_extras_safety_schema` |
| `{base}buddy_extras_moderation_log` | `{base}communitykit_moderation_log` | `buddy_extras_safety_schema` |
| `{base}buddy_extras_reports` (Pro) | `{base}communitykit_reports` | `buddy_extras_moderation_schema` |
| `{base}buddy_extras_hashtags` (Pro) | `{base}communitykit_hashtags` | `buddy_extras_hashtags_schema` |
| `{base}buddy_extras_points` (Pro) | `{base}communitykit_points` | `buddy_extras_points_schema` |
| `{base}buddy_extras_paid_members` (Pro) | `{base}communitykit_paid_members` | `buddy_extras_paid_groups_schema` |

```sql
RENAME TABLE wp_buddy_extras_member_relations TO wp_communitykit_member_relations;
```

Columns and indexes have no prefix and keep their names. The column `privacy` with the index
`privacy` in `{base}bp_activity` (who can see a post, and `waiting` for what waits for
approval) keeps its name and its values: change nothing there.

On SQLite (WordPress Studio) `ALTER TABLE … RENAME TO` through WordPress changes nothing.
Rename the table in the database file, and the rows of the tables whose name starts with
`_wp_sqlite_mysql_information_schema_` with it.

## Options

In `{prefix}options`. "Network" means a network option: on a multisite in `{base}sitemeta`,
on a single site in `{prefix}options`.

| Old | New | |
| --- | --- | --- |
| `bc_extras_settings` | `communitykit_settings` | Every switch and setting; see "Inside values" |
| `bc_extras_tabs` | `communitykit_tabs` | Order of the tabs |
| `bc_extras_tabs_seen` | `communitykit_tabs_seen` | May be deleted: filled again as pages are opened |
| `bc_extras_db_version` | `communitykit_db_version` | Rename, or delete: without it every copy step runs once more and changes only what is missing |
| `bc_extras_migration_log` | `communitykit_migration_log` | May be deleted: only the report on Tools |
| `bc_extras_old_plugins_copied` | `communitykit_old_plugins_copied` | May be deleted: only the date on Tools |
| `buddy_extras_reactions_types` | `communitykit_reactions_types` | |
| `buddy_extras_activity_types_off` | `communitykit_activity_types_off` | See "Inside values" |
| `buddy_extras_emoji_storage` | `communitykit_emoji_storage` | May be deleted: tested again |
| `buddy_extras_relations_schema` | `communitykit_relations_schema` | Network. With the tables |
| `buddy_extras_safety_schema` | `communitykit_safety_schema` | Network. With the tables |
| `buddy_extras_likes_backfill_done` | `communitykit_likes_backfill_done` | Network. With the tables |
| `buddy_extras_likes_backfill_cursor` | `communitykit_likes_backfill_cursor` | Network. Only while likes are being copied |
| `buddy_extras_audience` | `communitykit_audience` | Network. **Never leave it behind**: it says that limited posts exist, so they stay closed while Post Audience is off |
| `buddy_extras_moderation_schema` | `communitykit_moderation_schema` | Pro. With the table |
| `buddy_extras_hashtags_schema` | `communitykit_hashtags_schema` | Pro. With the table |
| `buddy_extras_hashtags_backfill` | `communitykit_hashtags_backfill` | Pro. With the table |
| `buddy_extras_points_schema` | `communitykit_points_schema` | Pro. With the table |
| `buddy_extras_points_page` | `communitykit_points_page` | Pro |
| `buddy_extras_paid_groups_schema` | `communitykit_paid_groups_schema` | Pro. With the table |
| `buddy_extras_paid_groups_last_check` | `communitykit_paid_groups_last_check` | Pro |
| `buddy_extras_posting_rules_since` | `communitykit_posting_rules_since` | Pro. Without it everybody who is a member counts from today |
| `buddy_extras_waiting_told` | `communitykit_waiting_told` | Pro |
| `buddy_extras_feature_roles` | `communitykit_feature_roles` | Pro. See "Inside values" |

## User meta

In `{base}usermeta`. Every key that starts with `buddy_extras_` gets `communitykit_` instead:

| Old | New |
| --- | --- |
| `buddy_extras_suspended`, `buddy_extras_warning_open` | `communitykit_suspended`, `communitykit_warning_open` |
| `buddy_extras_member_privacy_<question>` | `communitykit_member_privacy_<question>` |
| `buddy_extras_notify_<event>_web`, `…_email` | `communitykit_notify_<event>_web`, `…_email` |
| `buddy_extras_notify_paused-<channel>` | `communitykit_notify_paused-<channel>` |
| `buddy_extras_notify_bb_extras_<event>_<channel>` | `communitykit_notify_forumkit_<event>_<channel>` |
| `buddy_extras_notify_bc_extras_photo_tagged_<channel>` | `communitykit_notify_mediakit_bp_photo_tagged_<channel>` |
| `buddy_extras_feed_autoload` | `communitykit_feed_autoload` |
| `buddy_extras_following_count`, `buddy_extras_followers_count` | `communitykit_following_count`, `communitykit_followers_count` |
| `buddy_extras_trusted`, `buddy_extras_needs_approval`, `buddy_extras_request_times` (Pro) | `communitykit_trusted`, `communitykit_needs_approval`, `communitykit_request_times` |
| `buddy_extras_points_total`, `buddy_extras_points_level` (Pro) | `communitykit_points_total`, `communitykit_points_level` |

## Group meta (Pro)

In `{base}bp_groups_groupmeta`:

| Old | New |
| --- | --- |
| `buddy_extras_paid_product` | `communitykit_paid_product` |
| `buddy_extras_paid_on_end` | `communitykit_paid_on_end` |
| `buddy_extras_paid_trial_until` | `communitykit_paid_trial_until` |
| `buddy_extras_paid_perks` | `communitykit_paid_perks` |

## Activity meta

In `{base}bp_activity_meta`:

| Old | New | |
| --- | --- | --- |
| `buddy_classic_wall_action` | `communitykit_wall_action` | Needs nothing: the copy of old data still reads this name (and `buddyboss_wall_action`) and leaves it where it is, but only when the stored data version is below 7 or `wp communitykit migrate` runs |
| `bc_extras_edited`, `bc_extras_edited_by` | `communitykit_edited`, `communitykit_edited_by` | |
| `buddy_extras_audience_hidden`, `_written`, `_wall` | `communitykit_audience_hidden`, `_written`, `_wall` | |
| `buddy_extras_waiting`, `buddy_extras_written`, `buddy_extras_held_why`, `buddy_extras_refused` | `communitykit_waiting`, `communitykit_written`, `communitykit_held_why`, `communitykit_refused` | **Never leave them behind**: a refused post would count as waiting |
| `buddy_extras_link_preview`, `_file`, `_removed` | `communitykit_link_preview`, `_file`, `_removed` | See "Upload folder" |
| `buddy_extras_poll`, `buddy_extras_gif`, `buddy_extras_share_count` | `communitykit_poll`, `communitykit_gif`, `communitykit_share_count` | |

## Activity type, notifications and emails

| Where | Old | New |
| --- | --- | --- |
| `{base}bp_activity.type` | `buddy_extras_share` (Pro) | `communitykit_share` |
| `{base}bp_notifications.component_name` | `buddy_extras` | `communitykit` |
| Terms of `bp-email-type` (`{prefix}terms.slug` and `.name`) | `buddy-extras-follow`, `-reaction`, `-member-warned`, `-member-suspended`, `-suspension-lifted`; Pro: `-share`, `-moderation-report`, `-posts-waiting`, `-post-refused` | `communitykit-` with the same ending |

`{base}bp_activity.component` is BuddyPress's own and stays. The `component_action` of a
notification is the event with its numbers (`reaction`, `reaction_12`) and has no prefix.
Emails whose terms are not renamed are left unused, and new ones are made with the standard
text when the first is sent: rename them if somebody changed the texts, delete them otherwise.
The unsubscribe link in an email sent before the move no longer works.

## Blocks and shortcodes (Pro)

In `post_content` of posts, pages and templates, and in the option `widget_block`:

| Old | New |
| --- | --- |
| `<!-- wp:buddy-extras/trending-posts` | `<!-- wp:communitykit/trending-posts` |
| `<!-- wp:buddy-extras/leaderboard` | `<!-- wp:communitykit/leaderboard` |
| `<!-- wp:buddy-extras/level` | `<!-- wp:communitykit/level` |
| `[buddy_extras_leaderboard]`, `[buddy_extras_paid_group]` | `[communitykit_leaderboard]`, `[communitykit_paid_group]` |

The option `widget_block` is serialized and the names differ in length: use
`wp search-replace`, never a plain `UPDATE … REPLACE`. `[buddy_extras_slides]` and
`[bc_extras_slides]` are now the theme's `[buddy_classic_slides]`.

## Upload folder

`uploads/buddy-extras/link-previews/` becomes `uploads/communitykit/link-previews/`. The meta
`…link_preview` and `…link_preview_file` hold the path or address of the picture: change
`buddy-extras/link-previews` in them too, with `wp search-replace` because they are
serialized.

## Inside values

| Where | What to change |
| --- | --- |
| `communitykit_settings` | Its keys have no prefix. **Delete** the keys `photos`, `slides` and every `photos_…`: nothing reads them. MediaKit has its own settings; look at the values first when you set those |
| `communitykit_settings`, key `notifications_policy` (JSON in a string) | Row ids: `bb_extras_…` becomes `forumkit_…`, `bc_extras_photo_tagged` becomes `mediakit_bp_photo_tagged` |
| `communitykit_activity_types_off` | Names of activity types: only one with an old prefix, if there is any |
| `communitykit_feature_roles` | Module ids: they have no prefix, nothing to change |
| `{base}communitykit_reports.object_type`, `{base}communitykit_moderation_log.object_type`, `{base}communitykit_member_actions.object_type` | `buddy_media_file` becomes `mediakit_bp_file` |
| `active_plugins` (network: `active_sitewide_plugins`) | Nothing by hand: deactivate the old, activate the new |

## Scheduled events

Delete the old ones; the new are scheduled by the plugins themselves.

| Old | New |
| --- | --- |
| `buddy_extras_log_cleanup` | `communitykit_log_cleanup` |
| `buddy_extras_paid_groups_nightly` | `communitykit_paid_groups_nightly` |
| `buddy_extras_paid_groups_check_group` | `communitykit_paid_groups_check_group` |

`wp cron event delete buddy_extras_log_cleanup`, and the same for the others.

## Transients

Delete them all; they are made again:
`bc_extras_migration_lock`, `buddy_extras_trending`, `buddy_extras_points_levels_share`,
`buddy_extras_hashtags_backfill_lock`, `buddy_extras_lp_…`, `buddy_extras_gifs_…`,
`buddy_extras_moderation_notice_…`, `buddy_extras_media_…`. In the options table each has the
prefix `_transient_` and `_transient_timeout_`, or `_site_transient_` for the network.

## In the browser

The cookie `buddy_extras_suspension_seen` (now `communitykit_suspension_seen`) and the recent
emoji in the local storage under `buddy_extras_emoji_recent` (now `communitykit_emoji_recent`)
are not moved. A suspended member sees the notice once more, and the emoji list starts empty.

## Names of MediaKit this plugin reads

Moved with MediaKit's list, before either plugin is activated:

| Old | New |
| --- | --- |
| `{base}bc_extras_photos`, `{base}bc_extras_albums` | `{base}mediakit_bp_photos`, `{base}mediakit_bp_albums` |
| Option `buddy_extras_photos_library` | `mediakit_bp_photos_library` |
| Post meta `_buddy_extras_photo`, `_buddy_extras_photo_used` | `_mediakit_bp_photo`, `_mediakit_bp_photo_used` |
| Activity meta `buddy_classic_pics_aid` | `mediakit_bp_photo_id` |
| Notification `bc_extras_photos` / `bc_extras_photo_tagged` | `mediakit_bp_photos` / `mediakit_bp_photo_tagged` |

> `mediakit_bp_photos_library` must come over as it was (`1` on a site with photos) or not
> at all. A `0` on a site with photos says there are none, and private photos would be listed.

## What can be deleted

| Name | Why |
| --- | --- |
| Option `buddy_extras_last_release`, site transients `buddy_extras_github_release`, `buddy_extras_update_check_…` | The updater of the private releases |
| Option `buddy_extras_photos_elsewhere`, option `buddy_extras_photos_settings_return` | Notes for going back to an old version |
| Option `bc_extras_media_settings_copied`, `bc_extras_media_copied`, `bc_extras_media_copy_state` | The report of an old copy from BuddyBoss Media. Keep them until MediaKit has the photos |
| Option `bc_extras_migrated_slide_ids` | The slides are the theme's, and no version of it reads this |
| Cron `bc_extras_photos_cleanup_pending_uploads` | MediaKit schedules its own |

## The same as SQL

For a single site with the prefix `wp_`. Run it on the backup first. Every statement can run
again without harm. Tables that the site does not have: leave out their line.

```sql
RENAME TABLE wp_buddy_extras_member_relations  TO wp_communitykit_member_relations;
RENAME TABLE wp_buddy_extras_content_relations TO wp_communitykit_content_relations;
RENAME TABLE wp_buddy_extras_member_actions    TO wp_communitykit_member_actions;
RENAME TABLE wp_buddy_extras_moderation_log    TO wp_communitykit_moderation_log;
RENAME TABLE wp_buddy_extras_reports           TO wp_communitykit_reports;
RENAME TABLE wp_buddy_extras_hashtags          TO wp_communitykit_hashtags;
RENAME TABLE wp_buddy_extras_points            TO wp_communitykit_points;
RENAME TABLE wp_buddy_extras_paid_members      TO wp_communitykit_paid_members;

-- Transients and what nothing reads any more.
DELETE FROM wp_options WHERE option_name LIKE '\_transient%buddy\_extras\_%' OR option_name LIKE '\_transient%bc\_extras\_%'
  OR option_name LIKE '\_site\_transient%buddy\_extras\_%'
  OR option_name IN ( 'buddy_extras_last_release', 'buddy_extras_photos_elsewhere', 'buddy_extras_photos_settings_return' );

-- Options. The photo options are MediaKit's.
UPDATE wp_options SET option_name = CONCAT( 'communitykit_', SUBSTRING( option_name, 14 ) )
  WHERE option_name LIKE 'buddy\_extras\_%' AND option_name NOT LIKE 'buddy\_extras\_photos\_%';
UPDATE wp_options SET option_name = CONCAT( 'communitykit_', SUBSTRING( option_name, 11 ) )
  WHERE option_name IN ( 'bc_extras_settings', 'bc_extras_tabs', 'bc_extras_tabs_seen', 'bc_extras_db_version', 'bc_extras_migration_log', 'bc_extras_old_plugins_copied' );

-- User meta. The special cases first.
UPDATE wp_usermeta SET meta_key = REPLACE( meta_key, 'buddy_extras_notify_bb_extras_', 'communitykit_notify_forumkit_' )
  WHERE meta_key LIKE 'buddy\_extras\_notify\_bb\_extras\_%';
UPDATE wp_usermeta SET meta_key = REPLACE( meta_key, 'buddy_extras_notify_bc_extras_', 'communitykit_notify_mediakit_bp_' )
  WHERE meta_key LIKE 'buddy\_extras\_notify\_bc\_extras\_%';
UPDATE wp_usermeta SET meta_key = CONCAT( 'communitykit_', SUBSTRING( meta_key, 14 ) ) WHERE meta_key LIKE 'buddy\_extras\_%';

-- Activity and group meta.
UPDATE wp_bp_activity_meta SET meta_key = CONCAT( 'communitykit_', SUBSTRING( meta_key, 14 ) ) WHERE meta_key LIKE 'buddy\_extras\_%';
UPDATE wp_bp_activity_meta SET meta_key = CONCAT( 'communitykit_', SUBSTRING( meta_key, 11 ) ) WHERE meta_key IN ( 'bc_extras_edited', 'bc_extras_edited_by' );
UPDATE wp_bp_activity_meta SET meta_key = 'communitykit_wall_action' WHERE meta_key = 'buddy_classic_wall_action';
UPDATE wp_bp_groups_groupmeta SET meta_key = CONCAT( 'communitykit_', SUBSTRING( meta_key, 14 ) ) WHERE meta_key LIKE 'buddy\_extras\_%';

-- Activity type, notifications, reported files, email types.
UPDATE wp_bp_activity SET type = 'communitykit_share' WHERE type = 'buddy_extras_share';
UPDATE wp_bp_notifications SET component_name = 'communitykit' WHERE component_name = 'buddy_extras';
UPDATE wp_communitykit_reports SET object_type = 'mediakit_bp_file' WHERE object_type = 'buddy_media_file';
UPDATE wp_communitykit_moderation_log SET object_type = 'mediakit_bp_file' WHERE object_type = 'buddy_media_file';
UPDATE wp_communitykit_member_actions SET object_type = 'mediakit_bp_file' WHERE object_type = 'buddy_media_file';
UPDATE wp_terms SET slug = REPLACE( slug, 'buddy-extras-', 'communitykit-' ), name = REPLACE( name, 'buddy-extras-', 'communitykit-' ) WHERE slug LIKE 'buddy-extras-%';

-- Shortcodes in posts (this column is plain text).
UPDATE wp_posts SET post_content = REPLACE( post_content, '[buddy_extras_leaderboard', '[communitykit_leaderboard' ) WHERE post_content LIKE '%[buddy\_extras\_leaderboard%';
UPDATE wp_posts SET post_content = REPLACE( post_content, '[buddy_extras_paid_group', '[communitykit_paid_group' ) WHERE post_content LIKE '%[buddy\_extras\_paid\_group%';
```

Then with WP-CLI, with `--skip-plugins --skip-themes`, for what is inside texts and serialized
values. On SQLite `wp search-replace` finds nothing with an underscore in it:

```
wp search-replace 'buddy-extras/link-previews' 'communitykit/link-previews' wp_bp_activity_meta --all-tables-with-prefix
wp search-replace 'wp:buddy-extras/' 'wp:communitykit/' wp_posts wp_options
wp search-replace '[buddy_extras_leaderboard' '[communitykit_leaderboard' wp_options
wp search-replace '[buddy_extras_paid_group' '[communitykit_paid_group' wp_options
wp option patch delete communitykit_settings photos        (and slides, and each photos_… key)
wp cron event delete buddy_extras_log_cleanup              (and the others above)
mv wp-content/uploads/buddy-extras wp-content/uploads/communitykit   (merge the folders when the new one exists)
wp cache flush
```

To see what is left:

```sql
SELECT option_name FROM wp_options WHERE option_name LIKE '%c\_extras%' OR option_name LIKE '%y\_extras%' OR option_value LIKE '%c\_extras\_%' OR option_value LIKE '%buddy_extras%';
SELECT DISTINCT meta_key FROM wp_usermeta WHERE meta_key LIKE '%\_extras\_%';
SELECT DISTINCT meta_key FROM wp_bp_activity_meta WHERE meta_key LIKE '%\_extras\_%';
```

## From Buddy Extras 1.4.0 by hand

1.4.0 was the last combined version: Photos and Slides in the same plugin, data version 5, no
tables but those of photos, no column `privacy`, nothing in user or group meta. CommunityKit's
own copy steps bring such a site to today's data, as on any older site. Only three options are
worth keeping:

| Option | What to do |
| --- | --- |
| `bc_extras_settings` | Rename to `communitykit_settings`, then delete the keys `photos`, `slides` and every `photos_…`. Keep `wall`, `edit_activity`, every `edit_activity_…`, `tabs` and `delete_data`. New features are not in it and count as off |
| `bc_extras_tabs` | Rename to `communitykit_tabs` |
| `bc_extras_old_plugins_copied` | Rename to `communitykit_old_plugins_copied`, or delete: only a date on Tools |
| `bc_extras_db_version` | Rename to `communitykit_db_version` with its value 5, or delete. **Never set it to 7**: then nothing creates the tables and the column |
| `bc_extras_tabs_seen`, `bc_extras_migration_log`, `buddy_extras_last_release` | Delete |
| `bc_extras_media_…`, the tables `bc_extras_photos` and `bc_extras_albums`, the photo settings | MediaKit's list. Note the photo settings before you delete them |
| Cron `bc_extras_photos_cleanup_pending_uploads` | Delete |

And the activity meta `bc_extras_edited` and `bc_extras_edited_by`, if there is any, as above.
`buddy_classic_wall_action` needs nothing here: the copy reads it.

1. Back up. Deactivate Buddy Extras.
2. Do the above, and what MediaKit's list says. Flush the object cache.
3. Activate CommunityKit for BuddyPress. On activation, and until it is done on the next page
   loads, it creates the two tables of relations, copies the likes into them, adds the column
   `privacy` to BuddyPress's activity table and raises `communitykit_db_version` to 7. The two
   tables of the safety tools are made when the first of them is needed.
4. Check **Settings > CommunityKit > Tools**: the card BuddyBoss 3.x says "Up to date".
5. Activate MediaKit for BuddyPress, then delete the folder `buddy-extras`.

**A fresh activation instead** loses the order of the tabs and the "Edited" marks of old posts,
and the Edit Activity settings have to be set again. Posts, replies, likes and Wall data are
kept either way. When the tab order is still the standard one, it is the simpler way: delete
every option above, activate, and switch on Edit Activity and Profile & Group Tabs.
