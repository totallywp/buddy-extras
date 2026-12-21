=== Buddy Extras ===
Contributors: totallywp
Tags: buddypress, wall, privacy, reactions, activity
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: buddypress
Stable tag: 1.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Social features for BuddyPress communities: member Walls with likes, reactions, post editing, following and privacy tools.

== Description ==

Buddy Extras adds social features to a BuddyPress community. You switch each one on or off under Settings > Buddy Extras, so your site only gets what you choose. All of them start switched off.

* **Wall**: members post on their friends' profiles, get a News Feed of what their friends and groups do, and see who likes a post. Needs the BuddyPress components Activity Streams and Friend Connections.
* **Edit Activity**: members edit their own posts and replies in place; administrators may edit any. You choose who may edit, what, and for how long after posting.
* **Profile & Group Tabs**: put the tabs of member profiles, of groups and of the Toolbar's account menu in your own order, and choose the tab a profile or a group opens on.
* **Writing posts**: an emoji picker, link previews, and suggestions while somebody types a mention.
* **Reading and taking part**: reactions, saved posts, pinned posts, following members, a feed that loads more as you scroll, and your choice of what the activity stream announces.
* **Notifications**: members choose what they are told about and how, and several of the same kind become one.
* **Privacy**: with Post Audience, members choose who can see each post (everyone, logged-in members, their friends, the members of a group, or only themselves), and replies, notifications and every other feature keep to it. With Member Privacy, members choose who can open their profile, who can send them friend requests and private messages, whether they are in the members list, and whether others see when they were last active.
* **Safety**: members block or mute others. A block works both ways and holds in every feature.

The Wall, Edit Activity and Profile & Group Tabs are ready for every site. The other features are marked Experimental on the settings page.

Buddy Extras works with any theme, and with both of BuddyPress's template packs: "BuddyPress Nouveau", which a new BuddyPress site uses, and "BuddyPress Legacy" (Settings > BuddyPress > Options). The Buddy Classic theme has its own styling for it, with Like buttons in place of BuddyPress's Favorite, and uses the Legacy pack.

The separate add-on Buddy Extras Pro has nine more features: reporting and moderation, posting rules, features per role, hashtags, polls, GIFs, a rich text editor, sharing and trending posts. Everything listed above works without it.

For photos and albums, add the plugin Buddy Media. The two work together: who may see a post, blocked members and the other features keep to the photos too.

Parts of Buddy Extras come from the BuddyBoss 3.x theme, under the GPL. It is not affiliated with or endorsed by BuddyBoss.

= External services =

Buddy Extras talks to other sites in one feature only, **Link Previews**, which is switched off until you switch it on under Settings > Buddy Extras.

* **What it does:** when a member writes a post or reply with a link, your site fetches that page to build a preview card (title, description and picture). With the setting "Keep a copy on this site" (the default) it also fetches the page's picture once and stores a copy in your uploads folder.
* **When:** while a member types a post with a link (limited per member; you set how many new links in ten minutes), when the post is saved, and when a preview is shown that is not in the cache yet. Answers are cached.
* **What is sent:** an ordinary request for the address the member posted, from your server, with a User-Agent that names the plugin and your site's address. No member data, cookies or passwords are sent. Addresses on your own network (private and reserved IP addresses) are never fetched.
* **To whom:** the site the member linked to, whichever that is. Its own terms of use and privacy policy apply.
* **In the browser:** with the setting "Show the picture from the other site", visitors' browsers load a preview's picture from the other site directly (without telling it which page they are on). With "Keep a copy on this site" they never contact the other site.

Videos and other embeds in posts (YouTube, Vimeo and so on) are WordPress's and BuddyPress's own embeds, not a service of this plugin. Everything else Buddy Extras does stays on your site. The links to the documentation (https://totallywp.com/docs/product/buddy-extras/) and to the issue tracker on GitHub in wp-admin are plain links.

= Coming from BuddyBoss 3.x or an older Buddy Classic =

On activation the plugin copies the Wall switch and the Wall data of existing activity posts to its own names. It never deletes or overwrites anything, so you can switch back. Photos are copied by the plugin Buddy Media, and slides by the Buddy Classic theme. `wp buddy-extras migrate --dry-run` shows what would be copied.

= Moving from BuddyBoss Media =

Buddy Media copies the photos, albums, friend tags and settings of BuddyBoss Media. Buddy Extras no longer does. Keep BuddyBoss Media installed until Buddy Media has copied everything. Its data is never changed.

== Installation ==

1. Install and activate BuddyPress. For the Wall, switch on Friend Connections under Settings > BuddyPress > Components.
2. Under Plugins > Add New, search for "Buddy Extras", then install and activate it.
3. Choose the features under Settings > Buddy Extras. All of them start switched off.

== Frequently Asked Questions ==

= Where did polls, hashtags, moderation and the other features go? =

Nine features are in the add-on Buddy Extras Pro: Reporting and Moderation, Posting Rules, Who Can Use What, Hashtags, Polls, GIF Picker, Rich Text Editor, Sharing and Trending Posts. With it active, they work as before, with the settings and data you had.

Nothing was deleted or made public. Without the add-on, posts that wait for approval stay hidden, suspensions stay in force until they end, and an administrator can lift one under Users. Posts with a poll, a GIF or a shared post show their text only.

= Where did Photos go? =

Photos is a plugin of its own: Buddy Media. Install and activate it, and the photos, albums and tags are back, at the same addresses and with the same settings. Nothing was deleted.

Until then, posts keep their text, and one line says that their photos are not shown. Buddy Extras also keeps the photos private in the meantime: WordPress itself shows them only to the member who uploaded them, and to administrators. If your site never used Photos, there is nothing to do.

= Where did the slideshow go? =

The slideshow and its slides are part of the Buddy Classic theme, from its version 1.4.0. Update the theme before you update Buddy Extras, and your homepage stays as it is. With any other theme the slideshow does not show, and a page with the shortcode `[buddy_extras_slides]` shows nothing in its place. Your slides are kept, and Buddy Extras never deletes them.

= I used the Wall, photos or slides of BuddyBoss 3.x. Do I keep them? =

Yes. On activation the plugin copies the Wall switch and the Wall data of existing activity posts to its own names. It never deletes or overwrites anything. With WP-CLI, `wp buddy-extras migrate --dry-run` shows what would be copied. For the photos you need Buddy Media, and for the slides the Buddy Classic theme, version 1.4.0 or newer.

= I use the BuddyBoss Media plugin. Do I keep my photos and albums? =

Yes, with Buddy Media, which copies them. See "Moving from BuddyBoss Media" above.

= I use BuddyPress Edit Activity or BuddyPress Reorder Tabs. How do I switch? =

On Settings > Buddy Extras > Tools, click "Copy the settings of …" for the plugin (or run `wp buddy-extras migrate --edit-activity --reorder-tabs --switch-on`), switch the module on under Features, then deactivate the old plugin. While the old plugin is active, its module stays off, so the two never run together. The old plugin's settings are never changed, so you can switch back.

= My child theme uses BUDDYBOSS_WALL_ENABLED or a bc_extras_ function. Does that still work? =

A Wall switch defined in `wp-config.php` or a must-use plugin under its old name still works. The other old names of BuddyBoss 3.x and Buddy Classic Extras are gone: the BUDDYBOSS_* and BUDDY_CLASSIC_* constants, the $buddyboss_wall global, wall_add_likes_comments(), the bc_extras_*() functions and the [bc_extras_slides] shortcode. A child theme calls the buddy_extras_* functions instead; the "Customising" page of the documentation lists each one. The Buddy Classic theme needs no change.

= How do updates work? =

Like any other plugin from WordPress.org: new versions show up under Dashboard > Updates, and you can switch on automatic updates on the Plugins screen. Did you run a build of Buddy Extras from before its release on WordPress.org? Install this version over it once by hand (Plugins > Add Plugin > Upload Plugin, and replace the current version); your settings and content stay as they are, and from then on WordPress.org updates it.

= Which versions of Buddy Classic and Buddy Extras go together? =

Buddy Extras works with every version of Buddy Classic. For the slideshow you need Buddy Classic 1.4.0 or newer, and for photos Buddy Media. If a release of one needs a newer version of the other, its changelog says so.

= If I switch Post Audience off, or remove the plugin, do posts for friends become public? =

No. With Post Audience switched off, members can no longer choose, but posts they limited stay limited, for the same people. Without the plugin, those posts stay out of every activity stream and list; only someone who already has the address of such a post can open it. The plugin never removes who can see a post, also not when you delete it with "Delete these settings when the plugin is deleted" ticked, so it applies again when you install the plugin and switch Post Audience on.

= What can a suspended member still do? =

Read everything they could read before, report, block and mute, delete their own posts, leave a group, read and delete their messages, change their account settings, and delete their account. They cannot post, reply, like, share, vote, edit, send messages or friend requests, follow, join or create groups, or change their profile. A notice on every page says why and until when. Other members see nothing special. The suspension ends by itself on the day the moderator chose, or when a moderator lifts it. It keeps running when you switch Reporting and Moderation off.

= What happens to my data when I delete the plugin? =

Nothing, unless you tick "Delete these settings when the plugin is deleted" in its settings. Even then, activity posts, likes, uploaded photos and slides are kept. If posts still wait for approval, approve them first, or publish them all under Settings > Buddy Extras > Tools: without the plugin they stay out of the streams.

= Where do I report a problem? =

In the plugin's support forum on WordPress.org: https://wordpress.org/support/plugin/buddy-extras/

== Changelog ==

= 1.0.0 =
* New: the first release on WordPress.org. The Wall with likes, Edit Activity, Profile & Group Tabs, Following, Block and Mute, Bookmarks, Pinned Posts, the Emoji Picker, Mentions, Reactions, Link Previews, the Activity Feed, Notification Preferences, Activity Announcements, Post Audience and Member Privacy, each switched on or off under Settings > Buddy Extras.
* Requires: Buddy Media 0.4.0 or newer for photos, and Buddy Extras Pro 3.1.0 or newer, if you use them.

== Upgrade Notice ==

= 1.0.0 =
The first release on WordPress.org. Coming from an earlier build? Install this version over it by hand once; your settings and content stay as they are. If you use Buddy Extras Pro, update it to 3.1.0 too.

== Copyright ==

Buddy Extras, Copyright Buddy Classic contributors.
Based on the BuddyBoss 3.x theme, Copyright BuddyBoss.com.
Buddy Extras is distributed under the terms of the GNU GPL, version 3 or later (see `license.txt`).

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

== Resources ==

Buddy Extras bundles no third-party libraries and loads no scripts, styles or fonts from other sites. `LICENSES.txt` lists where its files come from and what Link Previews loads.
