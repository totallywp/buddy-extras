# Moving from BuddyBoss 3.x and its add-on plugins

This page is for site owners whose site ran a BuddyBoss 3.x theme, an older Buddy Classic theme, or the BuddyBoss add-on plugins BuddyPress Edit Activity and BuddyPress Reorder Tabs. It explains what Buddy Extras copies, and what you do yourself.

Buddy Extras copies your old data and never deletes it, so you can go back.

## Before you start

1. Switch the theme. A BuddyBoss 3.x or 4.x theme has its own versions of these features, so Buddy Extras stays off while one is active. The steps are in [Switching from BuddyBoss 3.x or 4.x](https://github.com/totallywp/buddy-classic/blob/main/docs/user-guide/switching-from-buddyboss.md) in the Buddy Classic guide.
2. Install and activate Buddy Extras. See [Installing Buddy Extras](installation.md).
3. Open **Settings > Buddy Extras > Tools**. Everything on this page happens there.

The **Tools** page shows the **BuddyBoss 3.x** card, and the cards of the old plugins.

Photos are not part of this. If your site has photos from a BuddyBoss 3.x theme or from the BuddyBoss Media plugin, the plugin Buddy Media copies and shows them. See [Photos and the plugin Buddy Media](photos.md).

Slides are not part of this either. The Buddy Classic theme, version 1.4.0 or later, takes over the slides of BuddyBoss 3.x and shows them on the homepage. See [Slides and the homepage slideshow](slides.md).

![The Tools page of the Buddy Extras settings, with its cards for the migration and the old plugins](images/settings-tools.png)

## Copying the data of BuddyBoss 3.x

The card **BuddyBoss 3.x** copies the Wall settings and data of BuddyBoss 3.x, and of the Buddy Classic theme from before the split.

The copy runs by itself when you activate Buddy Extras and when you switch themes. After an update it runs again if the new version brings a new copy step. It waits while a BuddyBoss 3.x or 4.x theme is active. You do not have to press anything.

The card says so too, and that old settings and data are kept.

### What the copy brings over

- Whether the Wall was switched on. The switch is copied only when Buddy Extras has no settings of its own yet. Every other setting then gets its default.
- The data of Wall posts.
- Your members' likes, into the plugin's own records. The likes themselves stay as they are.

### Reading the card

| Line | What it tells you |
| --- | --- |
| **Status** | **Up to date** or **Not run yet** |
| **Last run** | The date and time of the last run, or **Never** |
| **What the last run copied** | A list you open, with the number of changes. It shows only when the last run copied something. Each line names a step, where it copied from and to, the result and a number |

On a large site the copy of the likes goes in parts, a part for each page load. The status is **Not run yet** until it is done.

### Running the copy again

Press **Run the migration again** when you want to check or finish a copy. Running it again only copies what is missing. Afterwards you see one of two notices:

- **The migration ran; its report is below.**
- **The migration copied part of the likes; it goes on by itself on the next page loads, or press the button again.**

While a BuddyBoss 3.x or 4.x theme is active, the button is replaced by this note: "It waits while a BuddyBoss 3.x or 4.x theme is active, which still uses the old data. Switch to Buddy Classic first."

The card also shows the WP-CLI command for a full report. See [WP-CLI commands](wp-cli.md).

> **Note:** Your switches for the other features are not part of this copy. A site without Buddy Extras settings gets the defaults: every other feature is off. After the move, check **Settings > Buddy Extras > Features**. See [The settings page and switching features on](settings-overview.md).

## Moving from BuddyPress Edit Activity and BuddyPress Reorder Tabs

Each of these old plugins has a card on the **Tools** page when it is installed, when it has saved settings, or when its settings were copied before. While the plugin is active, the card is called **BuddyPress Edit Activity is active** (or **BuddyPress Reorder Tabs is active**); otherwise it is called **Settings of BuddyPress Edit Activity** (or **Settings of BuddyPress Reorder Tabs**). If you have neither plugin nor settings, you see one card, **BuddyPress Edit Activity and BuddyPress Reorder Tabs**, that says there is nothing to copy.

Buddy Extras keeps a feature off while the old plugin for it is active, so members do not get both:

| Old plugin | Buddy Extras feature that waits |
| --- | --- |
| BuddyPress Edit Activity | Edit Activity |
| BuddyPress Reorder Tabs | Profile & Group Tabs |

### Steps

1. Open **Settings > Buddy Extras > Tools**. While the old plugin is active and the feature is switched on, the same card is also at the top of the feature's own page (**Edit Activity** or **Profile & Group Tabs**).
2. Press **Copy the settings of BuddyPress Edit Activity** or **Copy the settings of BuddyPress Reorder Tabs**. The copy only reads the old plugin's settings.
3. Deactivate the old plugin on the **Plugins** screen.
4. Switch the feature on under **Settings > Buddy Extras > Features**.

The copy does not switch the feature on and does not deactivate the old plugin. You see a notice that says the settings are copied. If the feature is not running yet, the notice also reminds you to switch it on in **Features** once the plugin is deactivated. After a copy, the card says when it was copied.

> **Important:** The copy replaces the current settings of the Buddy Extras feature. You can press the button again; it gives the same result each time.

### What is copied from Edit Activity

- Who may edit: members their own posts and admins any post, or only admins.
- Whether updates and replies can be edited.
- The time limit in minutes. A limit that is not a number becomes 0, which means no limit.
- Whether admins have no time limit.

If the old plugin has no saved settings, its defaults are copied: members edit their own posts and replies, admins any post, without a time limit. The card says so. See [Edit Activity settings](edit-activity-settings.md).

### What is copied from Reorder Tabs

- The order of the profile tabs and their sub-tabs.
- The default profile tab.
- The order of the group tabs and the default group tab.
- Whether the Toolbar menu uses the same order.

If the old plugin has no saved tab order, the card says there is nothing to copy. See [Ordering profile and group tabs](profile-and-group-tabs.md).

### With WP-CLI

Both copies also run from the command line, where you can also switch the feature on in the same step. See [WP-CLI commands](wp-cli.md).

## Related

- [Photos and the plugin Buddy Media](photos.md)
- [WP-CLI commands](wp-cli.md)
- [Switching from BuddyBoss 3.x or 4.x](https://github.com/totallywp/buddy-classic/blob/main/docs/user-guide/switching-from-buddyboss.md) in the Buddy Classic guide
