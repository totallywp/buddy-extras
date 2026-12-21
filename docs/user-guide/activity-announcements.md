# Activity announcements

BuddyPress announces many events in the activity stream on its own: a new member, a new profile photo, an updated profile, two members who became friends, someone who joined or created a group, a new forum topic or reply, a new blog post or comment. Activity Announcements lets you choose which of these are published.

> **Note:** Activity Announcements is an experimental module and is off on a new site. A site owner switches it on under **Settings > Buddy Extras > Features**, with the **Activity Announcements** switch.

## Choosing the announcements

Under **Settings > Buddy Extras > Activity Announcements**, the table lists every kind of announcement the site's components and plugins have registered, with where it comes from. Everything is ticked at first, which is how BuddyPress behaves anyway.

1. Untick the announcements you do not want, for example **New Members** or **Group Memberships**.
2. Click **Save changes**.

![The Activity Announcements page: New Members, Profile Updates and both Friendships rows unticked, Updates, Activity Comments and Shares marked Always published](images/settings-activity-announcements.png)

From then on, those events are no longer recorded in the activity stream. The events themselves still happen: two members still become friends, a member still joins the group. Only the announcement is left out.

> **Tip:** BuddyPress lists "became friends" twice, as two **Friendships** rows (`friendship_created` and the older `friendship_accepted`). Untick both to stop the announcements and to remove **Friendships** from the **Show** filter.

## Announcements recorded before

Announcements recorded before you unticked their kind are hidden from every activity stream and their kind leaves the **Show** filter. They are not deleted: tick the kind again and they are back. A link that points straight at one of them still opens it.

## Always published

Posts and replies members write (**Updates**, in profiles and groups, and **Activity Comments**, including posts with photos) are never switched off, nor are **Shares** while Sharing, of the add-on [Buddy Extras Pro](pro.md), is on. They are marked **Always published** in the table.

## When the module is off

With the module off, every announcement is recorded and shown as before, whatever the table says. Your choices are kept for when you switch it on again.
