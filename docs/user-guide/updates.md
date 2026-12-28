# Updating CommunityKit

CommunityKit updates from WordPress.org, like any other plugin there.

## How updates reach your site

WordPress checks for new versions twice a day. A new version appears:

- Under **Dashboard > Updates**.
- On the **Plugins** screen, in the plugin's row.

You update it there with the usual **Update now** link, or in bulk. To let WordPress install new versions by itself, choose **Enable auto-updates** in the plugin's row on the Plugins screen.

## Sites that used Buddy Extras

CommunityKit was called Buddy Extras before version 1.1.0. WordPress sees CommunityKit as another plugin, so it does not come as an update, and it does not read the settings and records Buddy Extras stored.

A small separate plugin, **Buddy Extras to CommunityKit**, moves a site of Buddy Extras 1.0.0: your settings, and what members stored, such as follows, blocks, reactions, saved posts, who can see a post, privacy choices, warnings and suspensions. It is in [the plugin's repository](https://github.com/totallywp/communitykit-for-buddypress/tree/main/tools/buddy-extras-to-communitykit). Keep using Buddy Extras until you have moved: without the move, posts that members limited to some people are no longer protected.

A developer can also move such a site by hand, with the list of every stored name, old and new, in [the plugin's repository](https://github.com/totallywp/communitykit-for-buddypress/blob/main/docs/stored-names.md). To start afresh instead, deactivate Buddy Extras, install CommunityKit and choose your features. Posts, replies and likes are BuddyPress's own and are there either way.

> **Important:** Without that move, posts that members limited to some people are no longer protected, and suspended members can take part again.

## A copy installed with git

A copy whose folder is a git checkout is a developer's copy. Update it with git, never with WordPress's **Update now**: WordPress replaces the whole folder, including the git history.

## After an update

When an update brings more to copy from older BuddyBoss 3.x and Buddy Classic setups, CommunityKit runs its data copy once by itself after the update. It only copies what is missing and deletes nothing. Your settings stay as they were, and features that were off stay off. The result is under **Settings > CommunityKit > Tools**, see [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md).

## Related

- [Installing CommunityKit](installation.md)
- [The settings page and switching features on](settings-overview.md)
- [Troubleshooting CommunityKit](troubleshooting.md)
