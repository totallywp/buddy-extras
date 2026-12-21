# The settings page and switching features on

This page shows you where the Buddy Extras settings are, how the menu works, and how to switch features on and off.

## Open the settings

Go to **Settings > Buddy Extras**. You can also use the **Settings** link in the plugin's row on the Plugins screen. You need to be an administrator.

Every page shows the heading **Buddy Extras**, a version badge, and the links **Documentation** and **Report a problem**. They open in a new tab: **Documentation** opens this guide at totallywp.com, **Report a problem** the support forum of Buddy Extras on WordPress.org.

![The settings page of a site with about ten features on: the menu at the side with Features, the groups Posting, Activity stream, Members and Safety, then Tools, and the Features page next to it](images/settings-menu.png)

## The menu

The menu is at the side of the page. It starts with **Features**, where you switch everything on and off. Under it are the pages of the features you use, in four groups. **Tools** comes last.

| In the menu | What it holds |
| --- | --- |
| **Features** | The switch of every feature, and the Uninstall choice |
| **Posting** | What members use while they write: the Emoji Picker, Mentions, Link Previews and more |
| **Activity stream** | What the stream shows: the Wall, the Activity Feed, Reactions and more |
| **Members** | What is about members: Following, Member Privacy, Notification Preferences, Profile & Group Tabs |
| **Safety** | What keeps the community safe: Block and Mute, and the safety tools of [Buddy Extras Pro](pro.md) |
| **Tools** | Copying data from older plugins and themes, see [Tools](#tools) |

If another plugin adds features of its own to Buddy Extras, they are in a group of their own, **More**.

### Only what is on

The menu lists only the features that are switched on. A new site starts with a short menu: **Features** and **Tools**. Each feature you switch on adds its page to the menu. Switch it off, and its page leaves the menu again. A group without any page is not shown.

**Bookmarks** has nothing to set, so it has no page. You find it on **Features** only. The **Wall** has a page with information, but no settings.

### On a phone

On a narrow screen the menu is behind a button at the top that names the page you are on, for example **Menu: Features**. Select it to open the menu, and choose a page. **Escape** closes the menu.

![The settings page on a phone with the menu open under the button Menu: Features](images/settings-menu-phone.png)

## Switch features on and off

1. Go to **Settings > Buddy Extras**. The **Features** page opens.
2. Move the switch of a feature to **On**. You can change several at once.
3. Select **Save changes**.
4. The message at the top links to the settings of what you switched on, for example "Reactions is on. Open its settings." The feature's page is now in the menu too.

Next to **Save changes** you see how many switches you changed and did not save yet.

Each row shows the feature's name, a short sentence about it, and the switch. After the name, **Free** stands for a feature of Buddy Extras itself and **Pro** for one of the add-on [Buddy Extras Pro](pro.md). The page of a feature says the same after its heading, and the menu marks the features of the add-on with **Pro**. While a feature is on, its row also has the link **Settings**, or **Details** for the Wall.

![The top of the Features page on a new site: a short menu with Features and Tools, and the switches of the group Posting, all off](images/settings-general.png)

Switching a feature off deletes nothing. Its settings are kept, and apply again when you switch it back on. To see or change them, switch the feature on first.

These three features have been in Buddy Extras the longest:

| Feature | What the screen says | Default |
| --- | --- | --- |
| **Wall** | Friends post on each other's profiles, members get a News Feed, and "Favorite" becomes "Like". With themes other than Buddy Classic the last part reads: each update lists who likes it. | Off |
| **Edit Activity** | Members edit their own updates and replies, and edited posts say so. | Off |
| **Profile & Group Tabs** | Choose the order of the tabs on profiles and in groups, and the tab each opens on. | Off |

Their guide pages are [Setting up the Wall](wall-settings.md), [Edit Activity settings](edit-activity-settings.md) and [Ordering profile and group tabs](profile-and-group-tabs.md).

The group **Site**, at the end of **Features**, has two rows without a switch. The row **Photos** is one. Photos is a plugin of its own, Buddy Media, and the row says so. While Buddy Media shows your photos, the row links to its settings. See [Photos and the plugin Buddy Media](photos.md). The other is **Slides**: the slideshow is now part of the Buddy Classic theme. See [Slides and the homepage slideshow](slides.md).

> **Note:** Only the Buddy Classic theme turns "Favorite" into "Like". With any other theme, members keep BuddyPress's own **Favorite** button, and the Wall adds the line that says who likes a post. See [Setting up the Wall](wall-settings.md).

Features that are new in an update start off. On a site that comes from BuddyBoss 3.x or from the Buddy Classic theme before Buddy Extras existed, the first activation copies the old Wall switch, so the Wall can already be on.

## Experimental features

All other features have an **Experimental** mark after **Free** or **Pro**. They are off until you switch them on.

![The Features page continued: the groups Activity stream and Members, most rows marked Experimental and all switched off](images/settings-general-modules.png)

In the group **Posting**:

- [Emoji Picker](emoji-picker.md)
- [Link Previews](link-previews.md)
- [Mentions](mentions.md)
- [Post Audience](who-can-see-a-post.md): who can see each post (1.6)

In the group **Activity stream**:

- [Activity Feed](feed.md)
- [Pinned Posts](pinned-posts.md)
- [Reactions](reactions.md)
- [Activity Announcements](activity-announcements.md)
- [Bookmarks](bookmarks.md) (nothing to set)

In the group **Members**:

- [Following](following.md)
- [Member Privacy](your-privacy-settings.md): the members' Privacy page (1.6)
- [Notification Preferences](notification-preferences.md)

In the group **Safety**:

- [Block and Mute](block-and-mute.md)

![The end of the Features page: the group Safety with everything off, the group Site with a row for Photos and one for Slides, the card In Buddy Extras Pro, then the Uninstall card and the Save changes button](images/settings-general-modules-more.png)

## The features of Buddy Extras Pro

Nine more features are in an add-on. While it is active, they are in the groups above, like the others. While it is not, the card **In Buddy Extras Pro** names them. If your site used some of them before, the top of **Features** says so. See [Buddy Extras Pro](pro.md).

## The page of a feature

Choose a feature in the menu to open its page. At the top are its name, what it does, and the link **Switch off in Features**. Its settings are under that. Many pages end with a **Good to know** list of short notes on how the feature behaves.

Each page has its own **Save changes** button and saves only itself. The line next to the button says so, for example "Saves the Reactions settings. The other pages keep their settings." Save a page before you open the next one.

## Status and requirement notes

A feature that is switched on runs, unless something it needs is missing. Then you see a note:

- **On Features**, the feature's row says what is missing, whether the feature is switched on or not. The wording is "Needs … Until then it stays off." For example, "Needs the BuddyPress Friend Connections component. Until then it stays off."
- **On the feature's own page**, the note says, for example, "Wall is switched on, but not running yet: it needs the BuddyPress Friend Connections component."

The feature starts by itself once the missing piece is there. The full list of needs is on [Requirements for Buddy Extras](requirements.md).

If your developer has switched the Wall on or off in `wp-config.php`, its row says "Turned on by a constant in wp-config.php; this switch has no effect." or "Turned off by a constant in wp-config.php; this switch has no effect."

## Tools

**Tools** copies data from BuddyBoss 3.x and the BuddyPress Edit Activity and BuddyPress Reorder Tabs plugins. See [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md). The photos of BuddyBoss Media are copied by the plugin Buddy Media, not here.

While posts wait for approval and [Buddy Extras Pro](pro.md) is not active, **Tools** also has the card **Posts waiting for approval**. It says how many wait. **Publish all** publishes them, oldest first: each appears for the people its author chose, with the present moment as its date, and the members it mentions are told. Posts a moderator refused stay with their authors. Many posts take more than one go: the message says how many are left, and you select **Publish all** again. Only an administrator can use it.

## Updates

The settings page has no Updates page: Buddy Extras updates from WordPress.org, through WordPress's own update screens. See [Updating Buddy Extras](updates.md).

## The Uninstall card

The **Uninstall** card at the end of **Features** has one checkbox. It decides whether deleting the plugin removes its settings and records. See [Uninstalling, your data and privacy requests](uninstalling-and-data.md).

## Links and bookmarks from before 1.6

Before version 1.6 the settings page had rows of tabs. The addresses of those tabs still work, so a link or bookmark you saved opens the same settings. What was the **General** tab is now **Features**. The address of the former **Updates** page opens **Features**.

If the feature of an old link is switched off, the link opens **Features** at that feature's row, with a note such as "Reactions is switched off. Switch it on to see its settings."

## Related

- [Requirements for Buddy Extras](requirements.md)
- [Setting up the Wall](wall-settings.md)
- [Photos and the plugin Buddy Media](photos.md)
- [Updating Buddy Extras](updates.md)
