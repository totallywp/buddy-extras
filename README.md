# CommunityKit for BuddyPress

Social features for BuddyPress communities: member Walls with likes, reactions, post editing, following and privacy tools. Each one can be switched on or off.

CommunityKit works with any theme, and with both of BuddyPress's template packs. The [Buddy Classic](https://github.com/totallywp/buddy-classic) theme has its own styling for it. Parts of the code come from the BuddyBoss 3.x theme, under the GPL. Not affiliated with or endorsed by BuddyBoss.

## Documentation

The [user guide](docs/user-guide/README.md) covers installation, every setting, and what members can do with the Wall, editing and the other features. It is also published at [totallywp.com/docs/product/communitykit/](https://totallywp.com/docs/product/communitykit/).

## Requirements

- PHP 7.4 or later, WordPress 6.4 or later
- BuddyPress 12 or later, installed and active: WordPress does not activate the plugin without it. Both of BuddyPress's template packs work: "BuddyPress Nouveau", which a new BuddyPress site uses, and "BuddyPress Legacy" (the Buddy Classic theme needs Legacy)

## Installation and updates

1. Download **`communitykit-for-buddypress.zip`** from the [latest release](https://github.com/totallywp/communitykit-for-buddypress/releases/latest) and upload it under Plugins > Add New > Upload Plugin. Don't use GitHub's "Source code" zip: it contains the development files and unpacks to the wrong folder name.
2. Activate it and choose the features under Settings > CommunityKit.

Updates come from WordPress.org, like any other plugin there. Every release is also published on GitHub with `communitykit-for-buddypress.zip`. A git checkout of the plugin must be updated with git, never with WordPress's Update button, which replaces the folder, `.git` included.

## Features

Switch each one on or off under **Settings > CommunityKit**.

- **Wall**: members post on their friends' profiles, get a News Feed of what their friends and groups do, and see who likes a post. Needs the BuddyPress components Activity Streams and Friend Connections.
- **Edit Activity**: members edit their own posts and replies in place; administrators may edit any. You choose who may edit, what, and for how long after posting.
- **Profile & Group Tabs**: put the tabs of member profiles, of groups and of the Toolbar's account menu in your own order, and choose the tab a profile or a group opens on.
- **Writing posts**: an emoji picker, link previews, and suggestions while somebody types a mention.
- **Reading and taking part**: reactions, saved posts, pinned posts, following members, a feed that loads more as you scroll, and your choice of what the activity stream announces.
- **Notifications**: members choose what they are told about and how, and several of the same kind become one.
- **Privacy**: with Post Audience, members choose who can see each post (everyone, logged-in members, their friends, the members of a group, or only themselves), and replies, notifications and every other feature keep to it. With Member Privacy, members choose who can open their profile, who can send them friend requests and private messages, whether they are in the members list, and whether others see when they were last active.
- **Safety**: members block or mute others. A block works both ways and holds in every feature.

The Wall, Edit Activity and Profile & Group Tabs are ready for every site; the others are marked Experimental. The [user guide](docs/user-guide/README.md) has a page for each.

Eleven more features are in the separate add-on CommunityKit Pro: reporting and moderation, posting rules, features per role, hashtags, polls, GIFs, a rich text editor, sharing, trending posts, points and levels, and paid groups. Nothing in this plugin needs it ([docs/pro.md](docs/pro.md) says how the two fit together).

For photos and albums, add the plugin MediaKit for BuddyPress; the two work together. While a site has photos and no plugin shows them, CommunityKit keeps them private and says so in wp-admin. The homepage slideshow is part of the Buddy Classic theme.

With Buddy Classic, the theme places the Like buttons and the tools of the post form. With another theme, the plugin adds its own Wall post form through BuddyPress hooks. On a new site: activate BuddyPress, switch on Friend Connections under Settings > BuddyPress > Components if you want the Wall, then switch the features on under Settings > CommunityKit. The settings page says what a feature still needs.

## Coming from BuddyBoss 3.x or 4.x, or an older Buddy Classic

On activation the plugin copies the Wall switch and the Wall data of existing activity posts. It never deletes or overwrites anything. Photos are copied by MediaKit for BuddyPress, slides by the Buddy Classic theme (`wp buddy-classic migrate`).

While a BuddyBoss 3.x or 4.x theme is active the plugin stays out of its way (only its settings page works, and says why). Switch to Buddy Classic first: its [README](https://github.com/totallywp/buddy-classic#switching-from-buddyboss-3x-or-4x) explains how the theme settings and a BuddyBoss child theme move along.

```sh
wp communitykit migrate --dry-run       # show what would be copied
wp communitykit migrate                 # copy
```

The plugin declares none of the old names of BuddyBoss 3.x and of its own former names: no `BUDDYBOSS_*` or `BUDDY_CLASSIC_*` constants, no `$buddyboss_wall` global and no `wall_add_likes_comments()`. A child theme calls the `communitykit_*` functions instead (see the user guide, "Customising CommunityKit"). A Wall switch that a site defined in `wp-config.php` as `BUDDYBOSS_WALL_ENABLED` or `BUDDY_CLASSIC_WALL_ENABLED` is still read; define it in `wp-config.php` or a must-use plugin, since the plugin loads before themes.

## Moving from Buddy Extras

CommunityKit is the new name of Buddy Extras. The code reads none of the old names. A site that has data of Buddy Extras is moved by hand: [docs/stored-names.md](docs/stored-names.md) lists every stored name, old and new.

## Moving from BuddyBoss Media

MediaKit copies BuddyBoss Media's photos, albums, friend tags and settings. Keep BuddyBoss Media installed until everything is copied; its data is never changed.

## Uninstalling

Deleting the plugin removes nothing, unless "Delete these settings when the plugin is deleted" is ticked in its settings. Activity posts, likes, photos and slides are always kept. Without the plugin nothing enforces who may see a post with a limited audience: BuddyPress only keeps it out of the streams.

## Development

See `AGENTS.md` for the checks (`composer check`), the tests (`composer test`, `composer test-http`) and the release process.

Releases are built by `.github/workflows/release.yml` when a `vX.Y.Z` tag is pushed: it checks the version numbers and the changelog, builds `communitykit-for-buddypress.zip` (the repository minus `.distignore`) and `update.json` with `.github/scripts/build.sh`, and publishes the release. Run `.github/scripts/build.sh vX.Y.Z` locally to see exactly what would ship (`build/files.txt`).

## License

GPL-3.0-or-later; see `license.txt`. Bundled third-party files are listed in `LICENSES.txt`.
