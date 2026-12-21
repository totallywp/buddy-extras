# Setting up the Wall

This page is for site owners. It explains what changes on your site when you switch the Wall on, what it needs, and what stays behind when you switch it off.

## What the Wall does

When the Wall is on, member profiles become Walls:

- Friends can post on each other's profiles.
- The profile's activity sub-tabs become **Wall**, **News Feed** and **My Likes**. **News Feed** and **My Likes** show only on a member's own profile, so other visitors see only **Wall**.
- BuddyPress's **Mentions**, **Friends** and **Groups** activity sub-tabs go away.
- The **Wall** sub-tab lists the member's own posts and activity (without replies) and the posts that mention them.
- The **News Feed** lists the posts and activity of the member's friends and of the groups the member belongs to (without replies). A member with no friends and no groups has an empty News Feed.
- Posts that members have liked show a line that says who likes them.
- In the Toolbar, the account menu's Activity entry becomes **Wall**, with the items **Wall**, **News Feed** and **My Likes** in place of BuddyPress's Activity items.

Members see how this works on [Your Wall and News Feed](wall-and-news-feed.md) and [Liking posts](liking-posts.md).

## Switch the Wall on

1. Go to **Settings > Buddy Extras > Features**.
2. Find **Wall** in the group **Activity stream** and switch it on.
3. Select **Save changes**.

The Wall is off on a new install. Once it is on, **Settings > Buddy Extras > Wall** is in the menu. If that page says "Wall is switched on, but not running yet", the rest of the note says why (see below).

![The Wall page of the settings: what the Wall does, and the Good to know card](images/settings-wall.png)

## What the Wall needs

The Wall runs only when all of these are true:

- BuddyPress is active.
- The BuddyPress **Activity Streams** component is on.
- The BuddyPress **Friend Connections** component is on. Without it the Wall does not run at all.
- The site uses BuddyPress's Nouveau or Legacy template pack (**Settings > BuddyPress > Options**). With the Buddy Classic theme, only the Legacy pack counts.
- No BuddyBoss 3.x or 4.x theme is active.

If something is missing, the Wall's row on **Features** has a note that starts with "Needs", names what is missing, and ends with "Until then it stays off." See [Requirements for Buddy Extras](requirements.md) for the full list.

## The Wall has no settings

The **Wall** page says what the Wall does and has a **Good to know** card. There is nothing to configure.

The **Good to know** card says that posting on a friend's Wall needs **Friend Connections**, and that a member's News Feed shows their friends' updates and the activity of the groups they belong to (with **User Groups** on). Posts in private and hidden groups reach only that group's members.

When the Wall is off, its page is not in the menu. An old link to it opens **Features** at the Wall's row, with the note "Wall is switched off. Switch it on to see its page."

## Like or Favorite

What members see on a post depends on the theme.

- With the **Buddy Classic theme**, the buttons read **Like** and **Unlike**.
- With **any other theme**, in either template pack, Buddy Extras adds no Like buttons. Members keep BuddyPress's own **Favorite** and **Remove Favorite** buttons. The Wall still adds the line that says who likes a post.

The Wall's description on **Features** follows the theme: with Buddy Classic it says "Favorite" becomes "Like"; with other themes it says each update lists who likes it, with BuddyPress's **Favorite** button.

Likes are BuddyPress favorites. Favorites your members already have show as likes straight away, and nothing is converted.

## The profile tab name

With BuddyPress's Legacy templates (which the Buddy Classic theme uses), the main profile tab is renamed from **Activity** to **Wall**. With BuddyPress's default (Nouveau) templates, the main profile tab keeps the name **Activity**. The sub-tabs are the same in both.

## What stays when you switch the Wall off

Switching the Wall off deletes nothing. Wall posts and likes are ordinary BuddyPress activity, so they stay.

- Profiles go back to BuddyPress's own activity sub-tabs, and the News Feed goes away.
- The Toolbar account menu goes back to BuddyPress's items.
- Posts made on a friend's Wall show BuddyPress's own line again (for example "Alice Adams posted an update") instead of "wrote on … Wall". Their text still starts with the @mention of the profile owner.
- Likes stay as favorites. With Buddy Classic the button reads **Favorite** again.

Wall posts are ordinary activity updates. They appear in the site-wide activity stream like any other update. The Wall has no privacy settings of its own.

## Related

- [The settings page and switching features on](settings-overview.md)
- [Your Wall and News Feed](wall-and-news-feed.md)
- [Liking posts](liking-posts.md)
- [Requirements for Buddy Extras](requirements.md)
