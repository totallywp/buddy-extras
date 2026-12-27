# WP-CLI commands

This page is for site owners who use WP-CLI. CommunityKit adds one command: `wp communitykit migrate` copies data from BuddyBoss and its add-on plugins and gives a full report. The add-on [CommunityKit Pro](pro.md) adds `wp communitykit index-hashtags`, for the hashtags of older posts.

The copies are also available as buttons on **Settings > CommunityKit > Tools**. The `migrate` command adds a dry run, a full report, a choice of output format, and a way to switch a feature on in the same step. Its messages are in English only.

## What the migrate command does

Without flags, `wp communitykit migrate` copies the Wall settings and data of BuddyBoss 3.x and of the Buddy Classic theme before the split, and your members' likes into the plugin's own records. It never deletes old data and never overwrites a value that is already set. See [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md).

Photos are copied by the plugin MediaKit, with `wp mediakit-bp migrate`. See [Photos and the plugin MediaKit](photos.md). Slides are the Buddy Classic theme's, with `wp buddy-classic migrate`. See [Slides and the homepage slideshow](slides.md).

> **Important:** Like the automatic copy, the command waits while a BuddyBoss 3.x or 4.x theme is active, because such a theme still uses the old data. It then stops with "Nothing was migrated: the active theme, … is a BuddyBoss 3.x or 4.x theme, which still uses the old data. Switch to another theme first; the migration then runs by itself." A dry run still reports, with a warning. When the copy is already running in another request, the command stops with "Nothing was migrated: the migration is running in another request. Try again in a few minutes."

The command prints a table with the columns step, from, to, result and count. By default it lists only changes and notices. With the default table format, it ends with one line:

- `Dry run: %d change(s) would be made (%d item(s)). Nothing was changed.`
- `Nothing to migrate.`
- `Migrated: %d change(s) (%d item(s)).`

The `%d` marks are numbers.

## Flags of the migrate command

| Flag | What it does |
| --- | --- |
| `--dry-run` | Reports what would be copied without changing anything. |
| `--media` | Copies nothing any more. It says that MediaKit copies photos now. |
| `--edit-activity` | Copies the settings of BuddyPress Edit Activity instead. |
| `--reorder-tabs` | Copies the settings of BuddyPress Reorder Tabs instead. |
| `--switch-on` | With `--edit-activity` or `--reorder-tabs`, also switches the feature on. It still stays off while the old plugin is active. |
| `--verbose` | Lists every report row. |
| `--revert-slides` | Changes nothing any more. It names the command that does this now: `wp buddy-classic migrate --revert-slides`, of the Buddy Classic theme. |
| `--all` | Also lists keys that were missing or already set. Skipped items are always listed. |
| `--batch-size=<number>` | How many members one pass of the likes copy reads. The default is `500`. |
| `--format=<format>` | The output format: `table` (the default), `json`, `csv` or `yaml`. |

You can use `--edit-activity` and `--reorder-tabs` together.

## Examples

Show what a copy of the BuddyBoss 3.x data would do:

```
wp communitykit migrate --dry-run
```

Copy the BuddyBoss 3.x data:

```
wp communitykit migrate
```

Copy the settings of both old plugins and switch both features on:

```
wp communitykit migrate --edit-activity --reorder-tabs --switch-on
```

## Things to know about the migrate command

- The copy of the likes runs in one go from the command line. Without the command it goes in parts, one part for each page load.
- After `--edit-activity` or `--reorder-tabs`, the command prints `Dry run: nothing was changed.` or `Copied.` After a real copy, for each old plugin that is still active, it says that the feature stays off and shows the command to deactivate it: `wp plugin deactivate buddypress-edit-activity` or `wp plugin deactivate bp-reorder-tabs`.
- A preview is available only here. The settings page has no dry-run button.

## Related

- [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md)
- [Photos and the plugin MediaKit](photos.md)
- [Troubleshooting CommunityKit](troubleshooting.md)
