# Uninstalling, your data and privacy requests

This page explains what happens to your content when you switch a feature off, deactivate the plugin or delete it, and how Buddy Extras takes part in WordPress's personal data export and erasure.

## Switch off, deactivate or delete

| What you do | What happens to your data |
| --- | --- |
| Switch a feature off under **Settings > Buddy Extras > Features** | Nothing is deleted. The feature's settings, and its posts, are kept. Switch it on again and it picks up where it was. |
| Deactivate Buddy Extras | Nothing is deleted. All features stop until you activate the plugin again, those of Buddy Extras Pro too. Suspended members can take part while the plugin is off. |
| Deactivate Buddy Extras Pro | Nothing is deleted or published. See [Buddy Extras Pro](pro.md#while-buddy-extras-pro-is-not-active). |
| Delete Buddy Extras Pro | By default, nothing is deleted. With the **Uninstall** box ticked, its settings, the reports and the index of hashtags are removed. |
| Delete Buddy Extras | By default, nothing is deleted either. With the **Uninstall** box ticked, the plugin's settings and its own records are removed, and those of Buddy Extras Pro. |

Wall posts and likes are ordinary BuddyPress activity, so they stay when the Wall is off. With the Buddy Classic theme, the buttons then read **Favorite** again instead of **Like**.

## The Uninstall checkbox

The **Uninstall** card at the end of **Settings > Buddy Extras > Features** has one checkbox: **Delete these settings when the plugin is deleted**. It is off by default. The card explains: "Off by default: deleting the plugin keeps everything, so it can be installed again without losing anything. Ticked, it also removes the plugin's own records, such as members' notification choices. It never deletes Wall posts, likes, photos or slides, even with this ticked."

![The Uninstall card with its checkbox](images/settings-uninstall.png)

1. Go to **Settings > Buddy Extras**.
2. In the **Uninstall** card, tick **Delete these settings when the plugin is deleted**.
3. Choose **Save changes**.
4. Go to **Plugins**, deactivate Buddy Extras, and choose **Delete**.

The box only has an effect when you delete the plugin. Tick it only if you do not plan to use the plugin again.

### What it removes

- The switches and settings of all features, also those of Buddy Extras Pro, and the order of your profile and group tabs and your default tabs.
- The record of the BuddyBoss 3.x data copy that **Tools** shows, the record of settings copied from the BuddyPress Edit Activity and BuddyPress Reorder Tabs plugins, and the last release the **Updates** page found.
- Your members' choices about which Buddy Extras notifications and emails they get, and their answers on the **Privacy** page ([Your privacy settings](your-privacy-settings.md)).
- The plugin's own database tables, with everything in them: its copy of your members' likes, and the records of features that keep their own data, such as reports, warnings, suspensions and the moderation log. The likes themselves stay: they are BuddyPress favorites.
- Who needs approval, who is trusted, and which roles may use which feature.

### What it does not remove

- Your slides and their images. The Buddy Classic theme shows them; see [Slides and the homepage slideshow](slides.md).
- Wall posts, likes (BuddyPress favorites), edited posts and every other BuddyPress activity.
- Members' notifications. BuddyPress keeps them, as plain text.
- Photos, albums and photo tags, the image files of photos, and the settings of Photos. The plugin Buddy Media shows them; see [Photos and the plugin Buddy Media](photos.md).
- Who can see each post ([Post Audience](who-can-see-a-post.md)). A post for fewer people than everyone stays out of the site's streams, and comes back with its audience when you install the plugin again and switch Post Audience on. Until then, anyone who has the address of such a post can open it.
- Posts and replies that wait for approval, or were not approved (Posting Rules, in [Buddy Extras Pro](pro.md)). They stay out of the site's streams, but without the plugin nobody can approve them there, and anyone who has the address of such a post can open it. Approve or refuse what waits, and delete what was refused, before you delete the plugin.
- Which BuddyBoss Media album became which album here, if an earlier version of Buddy Extras copied BuddyBoss Media's data.

## If you delete the old Buddy Classic Extras

Deleting the old plugin Buddy Classic Extras removes none of your data while Buddy Extras is active, even if its own box is ticked. See [Installing Buddy Extras](installation.md#if-your-site-used-buddy-classic-extras).

## Export and erase personal data

Buddy Extras adds its own data to WordPress's **Tools > Export Personal Data** and **Tools > Erase Personal Data**. It does this while BuddyPress is active. This includes what the features of [Buddy Extras Pro](pro.md) stored, also when the add-on is not active.

### Photos

Photos, albums and photo tags are exported and erased by the plugin Buddy Media.

> **Important:** While Buddy Media is not active, an export does not hold a member's photos, and an erasure does not remove them. Install and activate Buddy Media before you handle a privacy request of a member who may have photos.

### Moderation

- An export has the member's warnings and suspensions, with the date, reason, message and end, and with the member's posts whether one waits for approval or was not approved, and why. It never says which moderator decided, and leaves out the moderators' notes.
- An erasure removes the member's name and the moderators' messages from them. A suspension that still runs is kept, because erasing it would lift it: erase again when it is over.

- Reports a member sent are in an export, with their note. Reports others sent about them are not. An erasure removes the member's name and note from their reports; the report itself stays for the moderators.

### Shares, polls and other posts

- An export lists a member's shares with their other posts, with the address of the post they shared. It also has the options of their polls, the address of a GIF, and their votes in the polls of others under **Poll votes**.
- An erasure removes the member's shares and votes. Their other posts stay until you delete the member's account, as BuddyPress does it.

### Deleting an account

Deleting a member's account also removes their shares, votes and the reports they sent. Open reports about their posts are closed.

## Related

- [The settings page and switching features on](settings-overview.md)
- [Photos and the plugin Buddy Media](photos.md)
