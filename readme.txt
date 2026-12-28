=== CommunityKit for BuddyPress ===
Contributors: totallywp
Tags: buddypress, wall, privacy, reactions, activity
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: buddypress
Stable tag: 1.1.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Social features for BuddyPress communities: member Walls with likes, reactions, post editing, following and privacy tools.

== Description ==

CommunityKit adds social features to a BuddyPress community. You switch each one on or off under Settings > CommunityKit, so your site only gets what you choose. All of them start switched off.

* **Wall**: members post on their friends' profiles, get a News Feed of what their friends and groups do, and see who likes a post. Needs the BuddyPress components Activity Streams and Friend Connections.
* **Edit Activity**: members edit their own posts and replies in place; administrators may edit any. You choose who may edit, what, and for how long after posting.
* **Profile & Group Tabs**: put the tabs of member profiles, of groups and of the Toolbar's account menu in your own order, and choose the tab a profile or a group opens on.
* **Writing posts**: an emoji picker, link previews, and suggestions while somebody types a mention.
* **Reading and taking part**: reactions, saved posts, pinned posts, following members, a feed that loads more as you scroll, and your choice of what the activity stream announces.
* **Notifications**: members choose what they are told about and how, and several of the same kind become one.
* **Privacy**: with Post Audience, members choose who can see each post (everyone, logged-in members, their friends, the members of a group, or only themselves), and replies, notifications and every other feature keep to it. With Member Privacy, members choose who can open their profile, who can send them friend requests and private messages, whether they are in the members list, and whether others see when they were last active.
* **Safety**: members block or mute others. A block works both ways and holds in every feature.

The Wall, Edit Activity and Profile & Group Tabs are ready for every site. The other features are marked Experimental on the settings page.

CommunityKit works with any theme, and with both of BuddyPress's template packs: "BuddyPress Nouveau", which a new BuddyPress site uses, and "BuddyPress Legacy" (Settings > BuddyPress > Options). The Buddy Classic theme has its own styling for it, with Like buttons in place of BuddyPress's Favorite, and uses the Legacy pack.

A separate add-on, CommunityKit Pro, adds moderation tools, posting rules, hashtags, polls and more.

For photos and albums, add the plugin MediaKit for BuddyPress. The two work together: who may see a post, blocked members and the other features keep to the photos too.

= External services =

CommunityKit talks to other sites in one feature only, **Link Previews**, which is switched off until you switch it on under Settings > CommunityKit.

* **What it does:** when a member writes a post or reply with a link, your site fetches that page to build a preview card (title, description and picture). With the setting "Keep a copy on this site" (the default) it also fetches the page's picture once and stores a copy in your uploads folder.
* **When:** while a member types a post with a link (limited per member; you set how many new links in ten minutes), when the post is saved, and when a preview is shown that is not in the cache yet. Answers are cached.
* **What is sent:** an ordinary request for the address the member posted, from your server, with a User-Agent that names the plugin and your site's address. No member data, cookies or passwords are sent. Addresses on your own network (private and reserved IP addresses) are never fetched.
* **To whom:** the site the member linked to, whichever that is. Its own terms of use and privacy policy apply.
* **In the browser:** with the setting "Show the picture from the other site", visitors' browsers load a preview's picture from the other site directly (without telling it which page they are on). With "Keep a copy on this site" they never contact the other site.

Videos and other embeds in posts (YouTube, Vimeo and so on) are WordPress's and BuddyPress's own embeds, not a service of this plugin. Everything else CommunityKit does stays on your site. The links to the documentation (https://totallywp.com/docs/product/communitykit/) and to the plugin's support forum in wp-admin are plain links.

== Installation ==

1. Install and activate BuddyPress. For the Wall, switch on Friend Connections under Settings > BuddyPress > Components.
2. Under Plugins > Add New, search for "CommunityKit for BuddyPress", then install and activate it.
3. Choose the features under Settings > CommunityKit. All of them start switched off.

== Frequently Asked Questions ==

= Does it work with my theme? =

Yes. CommunityKit works with any theme that works with BuddyPress, including block themes, and with both of BuddyPress's template packs, Nouveau and Legacy. The Buddy Classic theme has its own styling for it.

= Which BuddyPress components does it need? =

BuddyPress itself, version 12 or newer, with Activity Streams for most features. The Wall also needs Friend Connections. For any feature that cannot run yet, the settings page says what is missing.

= Are the features switched on when I activate the plugin? =

No. Every feature starts switched off, so activating the plugin changes nothing on your site. Switch on what you want under Settings > CommunityKit. Features marked Experimental work, but may still change in how they look or what they offer.

= Can members choose who sees their posts? =

Yes, with Post Audience: everyone, logged-in members, their friends, the members of a group, or only themselves. Replies, notifications, emails, mentions and the other features keep to that choice.

= If I switch Post Audience off, or remove the plugin, do limited posts become public? =

With Post Audience switched off and CommunityKit active: no. Members can no longer choose, but posts they limited stay limited, for the same people.

Without CommunityKit, deactivated or deleted, **nothing enforces the choice any more**. BuddyPress does not know it. Those posts stay marked as hidden, so BuddyPress keeps them out of the activity streams, but anyone who has the address of such a post can open it, and other plugins may show it. If they have to stay private, keep CommunityKit active, or delete those posts before you remove it.

The choice itself stays stored, also when you delete the plugin with "Delete these settings when the plugin is deleted" ticked, so it holds again once CommunityKit is back.

= What do Block and Mute do? =

A member who blocks another no longer sees them, and is not seen by them: their posts, replies, profiles, messages and friend requests stay apart, in every feature. A block works both ways. Muting is one way and quieter: the muted member's posts no longer show up for you, and they are not told. Administrators and moderators cannot be blocked or muted.

= Does CommunityKit contact other sites? =

Only Link Previews does, and it is switched off until you switch it on. The section "External services" above says what it sends, when and to whom.

= I used the Wall of the Buddy Classic theme. Do I keep my posts? =

Yes. On activation the plugin copies the Wall switch and the Wall data of existing activity posts to its own names. It never deletes or overwrites anything, so you can switch back. With WP-CLI, `wp communitykit migrate --dry-run` shows what would be copied. Photos and albums are copied by the plugin MediaKit for BuddyPress, and the slideshow is part of the Buddy Classic theme.

= I use BuddyPress Edit Activity or BuddyPress Reorder Tabs. How do I switch? =

On Settings > CommunityKit > Tools, click "Copy the settings of …" for the plugin (or run `wp communitykit migrate --edit-activity --reorder-tabs --switch-on`), switch the feature on under Features, then deactivate the old plugin. While the old plugin is active, the feature stays off, so the two never run together. The old plugin's settings are never changed, so you can switch back.

= What happens to my data when I delete the plugin? =

Nothing, unless you tick "Delete these settings when the plugin is deleted" in its settings. Even then, activity posts, likes and uploaded photos are kept. Without the plugin nothing enforces who can see a limited post; see the question about Post Audience above.

= Where do I report a problem? =

In the plugin's support forum on WordPress.org: https://wordpress.org/support/plugin/communitykit-for-buddypress/

== Changelog ==

= 1.1.0 =
* Changed: the plugin is now called CommunityKit for BuddyPress. It was Buddy Extras. Its folder, its settings and everything it stores have new names, and it does not read the old ones: a site that used Buddy Extras has to be moved by hand.
* Changed: the notice that a site's photos are safe but not shown shows only on the Dashboard, the Plugins screen and the settings page, and can be dismissed on the first two.
* Fix: when the database did not create the plugin's tables and BuddyPress's Activity Streams were off, the plugin took them for created. It now tries again.
* Fix: Block and Mute: the feed of a forum topic by a member you blocked or muted, and what other sites embed of it, still gave its title.
* Fix: the settings page of Reactions fits a phone.
* Security: the text of a post is cleaned as soon as it arrives, not only when it is saved.
* Removed: what was kept for older versions and for features that moved to other plugins: the notice about slides, and the commands to copy photos and slides.
* New: exporting and erasing a member's personal data, and deleting an account, also covers what two new features of CommunityKit Pro store: the points of Points and Levels, and access to paid groups (Paid Groups).

= 1.0.0 =
* New: the first public release, as Buddy Extras. The Wall with likes, Edit Activity, Profile & Group Tabs, Following, Block and Mute, Bookmarks, Pinned Posts, the Emoji Picker, Mentions, Reactions, Link Previews, the Activity Feed, Notification Preferences, Activity Announcements, Post Audience and Member Privacy, each switched on or off under Settings > CommunityKit.

== Upgrade Notice ==

= 1.1.0 =
The new name of Buddy Extras. A site that used Buddy Extras has to be moved by hand.
