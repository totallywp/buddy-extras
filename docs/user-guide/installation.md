# Installing CommunityKit

This page shows you how to install and activate CommunityKit and what happens then.

## Before you start

Check the [requirements](requirements.md). In particular, BuddyPress must be installed and active first. For the Wall, switch on the **Friend Connections** component under **Settings > BuddyPress > Components**.

## Install and activate

1. In wp-admin, go to **Plugins > Add Plugin**. Older WordPress versions call it **Add New Plugin** or **Add New**.
2. Search for **CommunityKit**.
3. Choose **Install Now**, then **Activate**.
4. Go to **Settings > CommunityKit** and choose your features.

You can also download the zip from the plugin's page on WordPress.org and upload it under **Plugins > Add Plugin > Upload Plugin**.

## What activation does

After activation:

- On a new site, every feature is off until you switch it on. See [The settings page and switching features on](settings-overview.md).
- The plugin copies over settings and data from BuddyBoss 3.x or an older Buddy Classic setup, if your site has any. It deletes nothing and never overwrites a setting or value that already exists. The settings page shows no notice for this; you can see the result under **Settings > CommunityKit > Tools**. See [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md).

If a BuddyBoss 3.x or 4.x theme is active, the copy waits. It runs once you switch to another theme.

## Links on the Plugins screen

While CommunityKit is active, its row in the plugin list has a **Settings** link, which opens **Settings > CommunityKit**, next to WordPress's own links. See [Updating CommunityKit](updates.md) for updates.

## If your site used Buddy Extras

CommunityKit is the new name of Buddy Extras, and does not take over what Buddy Extras stored by itself. See [Updating CommunityKit](updates.md#sites-that-used-buddy-extras).

## Related

- [Requirements for CommunityKit](requirements.md)
- [The settings page and switching features on](settings-overview.md)
- [Updating CommunityKit](updates.md)
