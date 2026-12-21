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

Everything listed above is in this plugin, free, with no locked settings, trials or licence keys. A separate add-on, Buddy Extras Pro, offers other features (moderation tools, posting rules, hashtags, polls and more) for sites that want them.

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

= Is Buddy Extras free? Is anything locked? =

Yes, it is free, and nothing is locked. Every feature in this plugin works fully, on any number of sites, with no licence key, no trial period, no usage limits and no settings held back. A separate add-on, Buddy Extras Pro, has other features of its own; you never need it for anything described on this page.

= Does it work with my theme? =

Yes. Buddy Extras works with any theme that works with BuddyPress, including block themes, and with both of BuddyPress's template packs, Nouveau and Legacy. The Buddy Classic theme has its own styling for it.

= Which BuddyPress components does it need? =

BuddyPress itself, version 12 or newer, with Activity Streams for most features. The Wall also needs Friend Connections. For any feature that cannot run yet, the settings page says what is missing.

= Are the features switched on when I activate the plugin? =

No. Every feature starts switched off, so activating the plugin changes nothing on your site. Switch on what you want under Settings > Buddy Extras. Features marked Experimental work, but may still change in how they look or what they offer.

= Can members choose who sees their posts? =

Yes, with Post Audience: everyone, logged-in members, their friends, the members of a group, or only themselves. Replies, notifications, emails, mentions and the other features keep to that choice.

= If I switch Post Audience off, or remove the plugin, do limited posts become public? =

No. With Post Audience switched off, members can no longer choose, but posts they limited stay limited, for the same people. Without the plugin, those posts stay out of every activity stream and list; only someone who already has the address of such a post can open it. The plugin never removes who can see a post, also not when you delete it with "Delete these settings when the plugin is deleted" ticked.

= What do Block and Mute do? =

A member who blocks another no longer sees them, and is not seen by them: their posts, replies, profiles, messages and friend requests stay apart, in every feature. A block works both ways. Muting is one way and quieter: the muted member's posts no longer show up for you, and they are not told. Administrators and moderators cannot be blocked or muted.

= Does Buddy Extras contact other sites? =

Only Link Previews does, and it is switched off until you switch it on. The section "External services" above says what it sends, when and to whom.

= I used the Wall of BuddyBoss 3.x or Buddy Classic. Do I keep my posts? =

Yes. On activation the plugin copies the Wall switch and the Wall data of existing activity posts to its own names. It never deletes or overwrites anything, so you can switch back. With WP-CLI, `wp buddy-extras migrate --dry-run` shows what would be copied. Photos and albums are the plugin Buddy Media's, and the slideshow is part of the Buddy Classic theme from its version 1.4.0.

= I use BuddyPress Edit Activity or BuddyPress Reorder Tabs. How do I switch? =

On Settings > Buddy Extras > Tools, click "Copy the settings of …" for the plugin (or run `wp buddy-extras migrate --edit-activity --reorder-tabs --switch-on`), switch the feature on under Features, then deactivate the old plugin. While the old plugin is active, the feature stays off, so the two never run together. The old plugin's settings are never changed, so you can switch back.

= My child theme calls functions of BuddyBoss 3.x. Does that still work? =

A Wall switch defined in `wp-config.php` under its BuddyBoss 3.x name still works. Functions, constants and globals of BuddyBoss 3.x are not declared by this plugin: a child theme calls the `buddy_extras_*` functions instead, which the "Customising" page of the documentation lists. The Buddy Classic theme needs no change.

= What happens to my data when I delete the plugin? =

Nothing, unless you tick "Delete these settings when the plugin is deleted" in its settings. Even then, activity posts, likes, uploaded photos and slides are kept, and posts with a limited audience stay limited.

= Where do I report a problem? =

In the plugin's support forum on WordPress.org: https://wordpress.org/support/plugin/buddy-extras/

== Changelog ==

= 1.0.0 =
* New: the first release on WordPress.org. The Wall with likes, Edit Activity, Profile & Group Tabs, Following, Block and Mute, Bookmarks, Pinned Posts, the Emoji Picker, Mentions, Reactions, Link Previews, the Activity Feed, Notification Preferences, Activity Announcements, Post Audience and Member Privacy, each switched on or off under Settings > Buddy Extras.

== Upgrade Notice ==

= 1.0.0 =
The first release on WordPress.org.

== Copyright ==

Buddy Extras, Copyright Buddy Classic contributors.
Based on the BuddyBoss 3.x theme, Copyright BuddyBoss.com.
Buddy Extras is distributed under the terms of the GNU GPL, version 3 or later (see `license.txt`).

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

== Resources ==

Buddy Extras bundles no third-party libraries and loads no scripts, styles or fonts from other sites. `LICENSES.txt` lists where its files come from and what Link Previews loads.
