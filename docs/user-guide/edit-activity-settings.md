# Edit Activity settings

This page is for site owners. It explains the settings that decide who can edit posts and replies, and for how long.

With Edit Activity on, members get an **Edit** button on their updates and replies. They change the text in place under the post. With the plugin Buddy Media, they change the photos too. Members' side of this is on [Editing your posts and replies](editing-posts.md).

## Switch it on

Edit Activity is off on a new install.

1. Go to **Settings > Buddy Extras > Features**.
2. Switch **Edit Activity** on, in the group **Posting**.
3. Select **Save changes**.

It needs BuddyPress with the **Activity Streams** component, and BuddyPress's Legacy or Nouveau template pack. Nouveau needs Buddy Extras 1.4.0 or newer. With the Buddy Classic theme, BuddyPress uses the Legacy templates. If something is missing, a note on the **Edit Activity** page says what.

## The Editing card

Open **Settings > Buddy Extras > Edit Activity**. It is in the menu while Edit Activity is on. The **Editing** card has five settings, in this order.

| Setting | What it does | Default |
| --- | --- | --- |
| **Who may edit** | **Members edit their own posts, admins any post**, or **Only admins**. | **Members edit their own posts, admins any post** |
| **Updates** | Updates can be edited (posts in the activity stream, on Walls and in groups). | On |
| **Replies** | Replies (comments on updates) can be edited. | On |
| **Time limit** | How many minutes after posting a post can still be edited. 0: no limit. | 0 |
| **No time limit for admins** | Admins can edit any post at any time, whatever the time limit. | On |

Select **Save changes** under the card. It saves only the settings of this page.

![The Editing card with its five fields](images/settings-edit-activity.png)

### Who counts as an admin

The screen says: "Admins are the site's administrators (on a multisite network, also its network administrators); they may edit any post." Group admins and group moderators get no extra right: in a group, they can edit only their own posts.

With **Only admins**, members cannot edit even their own posts.

On someone's Wall, the member who wrote the post can edit it. The owner of the Wall cannot, unless they are an admin.

A member marked as a spammer cannot edit anything.

### The time limit

Enter a whole number of minutes from 0 to 525,600 (one year). If a value outside that range reaches the server, it is refused with "The time limit must be a whole number of minutes from 0 (no limit) to 525,600. It was not changed."

The time counts from when the post was made. Editing a post does not start it again.

When the time is up, the **Edit** button no longer shows the next time the page loads. If a member had the page open already and selects **Edit** too late, they see "You can't edit this post (any more)." The same message appears if they try to save after the time ran out, and their changes are not saved.

Admins are held to the limit too, unless **No time limit for admins** is on.

## What can be edited

Only updates and replies, each while its switch is on. Posts that BuddyPress makes by itself (new members, friendships, groups joined, blog posts) and forum topics and replies cannot be edited with this feature. Posts marked as spam cannot be edited either. A post that is only photos, with no text, can be edited too.

## Good to know

The card lists these points:

- An edited post or reply shows "Edited" with the time of the last edit. Earlier versions are not kept.
- Members mentioned for the first time in an edit get a notification. Those mentioned before do not get another one.

While the plugin Buddy Media runs [Photos](photos.md), photos can be added and removed while editing.

Switching Edit Activity off hides the "Edited" markers. They return when you switch it on again.

## If you used the BuddyPress Edit Activity plugin

Edit Activity stays off while the old BuddyPress Edit Activity plugin is active, so members do not get two edit buttons. **Settings > Buddy Extras > Tools** then shows a card, **BuddyPress Edit Activity is active**, with these steps (while Edit Activity is switched on, the card is on its own page too):

1. Select **Copy the settings of BuddyPress Edit Activity**. The copy changes nothing in the old plugin's own settings.
2. Deactivate BuddyPress Edit Activity on the **Plugins** screen.
3. Switch **Edit Activity** on under **Features**.

The copy replaces the current Edit Activity settings. If the old plugin has no saved settings, its defaults are copied: members edit their own posts and replies, admins any, with no time limit. For all the steps of moving over, see [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md).

## Related

- [Editing your posts and replies](editing-posts.md)
- [Photos and the plugin Buddy Media](photos.md)
- [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md)
- [The settings page and switching features on](settings-overview.md)
