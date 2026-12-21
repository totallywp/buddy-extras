# Troubleshooting Buddy Extras

This page is for site owners. It is grouped by what you see, and gives the message, the usual cause and what to do. Members who meet a problem can show their site owner the exact message.

## A feature says "Switched on, but not running"

Open **Settings > Buddy Extras**. Under the feature, the settings page says "Needs … Until then it stays off." The words after "Needs" name what is missing. Several missing things are listed one after the other.

| It says it needs | What to do |
| --- | --- |
| the BuddyPress plugin | Install and activate BuddyPress. |
| the BuddyPress Nouveau or Legacy template pack | Choose a pack under **Settings > BuddyPress > Options**. |
| the BuddyPress Legacy template pack, which the Buddy Classic theme is built on | With the Buddy Classic theme, choose the Legacy pack under **Settings > BuddyPress > Options**. |
| the BuddyPress Activity Streams component | Switch it on under **Settings > BuddyPress > Components**. |
| the BuddyPress Friend Connections component | Switch it on in the same place. The Wall needs it. |
| a theme other than BuddyBoss 3.x or 4.x | Switch to another theme, such as Buddy Classic. See [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md). |
| the BuddyPress Edit Activity plugin to be deactivated | Copy its settings, then deactivate it. See [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md#moving-from-buddypress-edit-activity-and-buddypress-reorder-tabs). |
| the BuddyPress Reorder Tabs plugin to be deactivated | The same, for Reorder Tabs. |

The feature starts by itself once the missing piece is there. Your settings are kept in the meantime.

### "Turned on by a constant in wp-config.php; this switch has no effect."

A line in `wp-config.php` (or in another file of the site) fixes the Wall on or off. The message also comes as "Turned off by a constant in wp-config.php; this switch has no effect." Ask whoever manages the site files to remove that line, and the switch works again.

### The settings you changed did not change

Each page saves only itself. Press **Save changes** on the page you edited, before you open another one.

### A feature's settings are not in the menu

The menu of **Settings > Buddy Extras** lists only the features that are switched on. Switch the feature on under **Features** and save. Its settings are as you left them.

## Buttons say Favorite, not Like

Only the Buddy Classic theme prints **Like** and **Unlike** buttons, and only while the Wall is switched on. With any other theme, members keep BuddyPress's **Favorite** and **Remove Favorite** buttons, whichever template pack you use. The Wall still adds the line that says who likes a post, and the **My Likes** sub-tab. This is not a fault. See [Setting up the Wall](wall-settings.md).

With BuddyPress's default (Nouveau) templates, the profile's main tab also keeps the name **Activity**. With the Legacy templates it is **Wall**.

## A member cannot post on a friend's Wall

- Posting on another member's Wall is for friends and for site admins. The Wall needs the Friend Connections component.
- With the Buddy Classic theme, a member who is not a friend sees "You and [name] are not friends. Request friendship to post to their Wall." A visitor who is logged out is asked to log in.
- With other themes, the post form does not show for people who may not post.
- A member's **News Feed** sub-tab shows only on their own profile. It lists the activity of their friends and of the groups they belong to (without replies). With no friends and no groups it is empty.

## Photos are gone

After the update to Buddy Extras 2.0, a site that had photos no longer shows them. Posts say "Photos in this post are not shown at the moment.", the **Photos** tab gives a 404, and wp-admin says "Your photos are safe, but not shown. Install Buddy Media to show them."

Nothing was deleted. Photos is a plugin of its own now: install and activate Buddy Media, and the photos are back at the same addresses. See [Photos and the plugin Buddy Media](photos.md).

If Buddy Media is active and photos are still not shown, open its settings page. It says what is missing.

## Edit is missing

- Edit Activity must be on. See [Edit Activity settings](edit-activity-settings.md).
- With **Who may edit** set to **Only admins**, members do not see **Edit**.
- **Updates** and **Replies** are separate switches.
- A **Time limit** hides **Edit** once it has passed. A member who presses **Edit** or saves on a page that was opened before the limit passed sees "You can't edit this post (any more)." Admins have no limit while **No time limit for admins** is on.
- The BuddyPress Edit Activity plugin keeps the feature off while it is active.
- Saving an empty post gives "Write something." or, where members can add photos, "Write something or add a photo."

## The slideshow does not show

- The slideshow is part of the Buddy Classic theme, from its version 1.4.0. Update the theme, and the slideshow is back with the slides you had. See [Slides and the homepage slideshow](slides.md).
- With any other theme the slideshow does not show. A page with the shortcode `[buddy_extras_slides]` shows nothing in its place.
- Your slides are kept. While nothing shows them, administrators see this notice on the Dashboard, the Plugins screen and **Settings > Buddy Extras**: "Slides are no longer part of Buddy Extras. Your slides are kept. The Buddy Classic theme, version 1.4.0 or newer, shows them." Each administrator can dismiss it.

## Updates are not offered

- Updates come from WordPress.org. Choose **Check again** under **Dashboard > Updates** to ask at once.
- A version that needs a newer WordPress or PHP than the site has is not offered.
- A site that ran a build from before the release on WordPress.org installs 1.0.0 once by hand, see [Updating Buddy Extras](updates.md).

## Related

- [The settings page and switching features on](settings-overview.md)
- [Photos and the plugin Buddy Media](photos.md)
- [WP-CLI commands](wp-cli.md)
