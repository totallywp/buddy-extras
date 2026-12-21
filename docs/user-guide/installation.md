# Installing Buddy Extras

This page shows you how to install and activate Buddy Extras, and what to do if your site ran the plugin under its old name, Buddy Classic Extras.

## Before you start

Check the [requirements](requirements.md). In particular, BuddyPress must be installed and active first. For the Wall, switch on the **Friend Connections** component under **Settings > BuddyPress > Components**.

## Install and activate

1. In wp-admin, go to **Plugins > Add Plugin**. Older WordPress versions call it **Add New Plugin** or **Add New**.
2. Search for **Buddy Extras**.
3. Choose **Install Now**, then **Activate**.
4. Go to **Settings > Buddy Extras** and choose your features.

You can also download the zip from the plugin's page on WordPress.org and upload it under **Plugins > Add Plugin > Upload Plugin**.

## What activation does

After activation:

- On a new site, every feature is off until you switch it on. See [The settings page and switching features on](settings-overview.md).
- The plugin copies over settings and data from BuddyBoss 3.x or an older Buddy Classic setup, if your site has any. It deletes nothing and never overwrites a setting or value that already exists. The settings page shows no notice for this; you can see the result under **Settings > Buddy Extras > Tools**. See [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md).

If a BuddyBoss 3.x or 4.x theme is active, the copy waits. It runs once you switch to another theme.

## Links on the Plugins screen

While Buddy Extras is active, its row in the plugin list has a **Settings** link, which opens **Settings > Buddy Extras**, next to WordPress's own links. See [Updating Buddy Extras](updates.md) for updates.

## If your site used Buddy Classic Extras

Buddy Extras is the new name of Buddy Classic Extras. They are two separate plugin folders, so WordPress does not update the old one into the new one. You install Buddy Extras from its zip, as above.

1. Install and activate Buddy Extras.
2. While Buddy Classic Extras is still active, Buddy Extras does nothing and a notice at the top of wp-admin says so. Deactivate Buddy Classic Extras on the Plugins screen. Buddy Extras then takes over.
3. Delete Buddy Classic Extras.

Nothing needs copying. Your settings, slides, Wall posts, likes and edited posts carry over, and links keep working. Photos, albums and tags are kept too. The plugin Buddy Media shows them; see [Photos and the plugin Buddy Media](photos.md). The settings page is now at **Settings > Buddy Extras**.

While Buddy Extras is active, deleting the old copy removes none of your data, even with its "Delete the slides and these settings when the plugin is deleted" box ticked. Delete the old copy while Buddy Extras is still active.

If you use the Buddy Classic theme, update it first, to version 1.4.0 or later. The slideshow on your homepage is part of the theme from that version. See [Slides and the homepage slideshow](slides.md).

## Related

- [Requirements for Buddy Extras](requirements.md)
- [The settings page and switching features on](settings-overview.md)
- [Updating Buddy Extras](updates.md)
