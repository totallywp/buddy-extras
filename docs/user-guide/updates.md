# Updating Buddy Extras

Buddy Extras updates from WordPress.org, like any other plugin there.

## How updates reach your site

WordPress checks for new versions twice a day. A new version appears:

- Under **Dashboard > Updates**.
- On the **Plugins** screen, in the plugin's row.

You update it there with the usual **Update now** link, or in bulk. To let WordPress install new versions by itself, choose **Enable auto-updates** in the plugin's row on the Plugins screen.

## Sites that ran an earlier build

Before its release on WordPress.org, Buddy Extras was installed from private builds that had their own updater, with an **Updates** page under **Settings > Buddy Extras** and **Check for updates** and **Releases on GitHub** links on the Plugins screen. Such a site installs 1.0.0 once by hand: download the zip from the plugin's page on WordPress.org, go to **Plugins > Add Plugin > Upload Plugin**, upload it, and choose **Replace current with uploaded**. WordPress may say that the uploaded version is older; replace it anyway. From then on its updates come from WordPress.org, and the Updates page and those links are gone. Nothing else changes: your settings and content stay as they are.

## A copy installed with git

A copy whose folder is a git checkout is a developer's copy. Update it with git, never with WordPress's **Update now**: WordPress replaces the whole folder, including the git history.

## After an update

When an update brings more to copy from older BuddyBoss 3.x and Buddy Classic setups, Buddy Extras runs its data copy once by itself after the update. It only copies what is missing and deletes nothing. Your settings stay as they were, and features that were off stay off. The result is under **Settings > Buddy Extras > Tools**, see [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md).

## Related

- [Installing Buddy Extras](installation.md)
- [The settings page and switching features on](settings-overview.md)
- [Troubleshooting Buddy Extras](troubleshooting.md)
