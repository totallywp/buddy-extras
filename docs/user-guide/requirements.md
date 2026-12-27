# Requirements for CommunityKit

This page lists what your site needs before CommunityKit can run, and what each feature needs on top of that.

## What CommunityKit is

CommunityKit is a plugin for BuddyPress. You switch each of its features on or off on its own. These three have been in it the longest:

- **Wall**: member profiles become Walls where friends can post, with a News Feed of friends' updates and a list of who likes an update.
- **Edit Activity**: members edit their own posts and replies.
- **Profile & Group Tabs**: you choose the order of the tabs on profiles and in groups, and the tab each one opens on.

The others are listed on [The settings page and switching features on](settings-overview.md#experimental-features). Photos and albums are a plugin of their own; see [Photos and the plugin MediaKit](photos.md). The homepage slideshow is part of the Buddy Classic theme; see [Slides and the homepage slideshow](slides.md).

## Versions

| Software | What you need |
| --- | --- |
| PHP | 7.4 or later |
| WordPress | 6.4 or later |
| BuddyPress | 12 or later |

WordPress checks the PHP and WordPress versions when you activate the plugin. Nothing checks the BuddyPress version, so make sure yours is 12 or later before you switch on the Wall, Edit Activity or Profile & Group Tabs.

You install CommunityKit from WordPress.org (see [Installing CommunityKit](installation.md)).

## BuddyPress must be active

On WordPress 6.5 or later, WordPress refuses to activate CommunityKit until BuddyPress is installed and active. While CommunityKit is active, WordPress also stops you deactivating BuddyPress from the Plugins screen. On WordPress 6.4 this check does not exist, so install BuddyPress first anyway.

All features need BuddyPress. Some also need one of its components (see below).

## What each feature needs

| Feature | What it needs |
| --- | --- |
| Wall | BuddyPress, the **Activity Streams** component, the **Friend Connections** component, and a supported template pack |
| Edit Activity | BuddyPress, the **Activity Streams** component, a supported template pack, and no BuddyPress Edit Activity plugin active |
| Profile & Group Tabs | BuddyPress, and no BuddyPress Reorder Tabs plugin active. Any template pack and any component works. |

You switch BuddyPress components on under **Settings > BuddyPress > Components**.

When something a feature needs is missing, the settings page says what, in the feature's row on **Settings > CommunityKit > Features**. The wording is "Needs … Until then it stays off." For example: "Needs the BuddyPress Friend Connections component. Until then it stays off." While the feature is switched on, its own page says what it needs too. See [The settings page and switching features on](settings-overview.md#status-and-requirement-notes).

## Template packs and themes

BuddyPress has two template packs, **Legacy** and **Nouveau**. You choose one under **Settings > BuddyPress > Options**. CommunityKit supports both, with two conditions:

- The **Buddy Classic** theme is built on the Legacy pack. With Buddy Classic, Wall and Edit Activity need Legacy, and stay off on Nouveau.

Any other theme works with either pack. The look of the features depends on your theme:

- **With the Buddy Classic theme**, the theme places the Like buttons and the tools of the post form.
- **With any other theme**, the plugin adds the tools of the post form and the post form on a friend's Wall itself. It adds no Like buttons: members keep BuddyPress's own **Favorite** button.

A template pack from another plugin is not supported. Wall and Edit Activity stay off with one.

## Other plugins and themes that affect it

- **BuddyBoss 3.x or 4.x theme.** While one is your active theme, every CommunityKit feature stays off. The settings page says: "Needs a theme other than BuddyBoss 3.x or 4.x, which have their own versions of these features (switch to Buddy Classic). Until then it stays off." Switch theme first. See [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md).
- **BuddyBoss Media plugin.** It does not affect CommunityKit. Its photos are copied by the plugin MediaKit. See [Photos and the plugin MediaKit](photos.md).
- **BuddyPress Edit Activity plugin.** While it is active, Edit Activity stays off. The settings page says: "Needs the BuddyPress Edit Activity plugin to be deactivated, after its settings are copied (see Tools). Until then it stays off." See [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md).
- **BuddyPress Reorder Tabs plugin.** While it is active, Profile & Group Tabs stays off. The settings page says: "Needs the BuddyPress Reorder Tabs plugin to be deactivated, after its settings are copied (see Tools). Until then it stays off." The same page explains how to move over.
- **bbPress.** Optional. With it and the add-on [CommunityKit Pro](pro.md), members can report forum topics and replies.

## Related

- [Installing CommunityKit](installation.md)
- [The settings page and switching features on](settings-overview.md)
- [Troubleshooting CommunityKit](troubleshooting.md)
