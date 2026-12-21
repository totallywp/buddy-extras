# Following

With **Following** switched on, members follow other members without asking. Following is one-way and needs no approval: the member followed does not follow back unless they choose to. Friendships stay as they are.

> **Note:** Following is marked **Experimental**. It is off until a site owner switches it on under **Settings > Buddy Extras > Features**.

## Following a member

A **Follow** button sits next to the friendship button:

- in the header of a member's profile;
- in the members directory, in friends lists and in a group's members list;
- in the **Following** and **Followers** lists of a profile.

![The members directory with Following buttons for the members Alice follows and Follow for the others](images/following-members-directory.png)

Select **Follow** and the button changes to **Following** at once, without reloading the page. To stop following, select the button again: it says **Unfollow** while the pointer is on it or it has the keyboard focus.

![A member's profile header with the Follow button next to Cancel Friendship](images/following-button.png)

After selecting it, the button says **Following** and the header counts one more follower:

![The same header with the button now saying Following and 1 follower](images/following-button-following.png)

With the pointer on it, it offers to undo:

![The same button saying Unfollow while the pointer is on it](images/following-button-unfollow.png)

With BuddyPress's default look (the Nouveau template pack) the button sits among the other profile buttons, in the theme's style, with the counts under the header:

![Dave's profile header in the Nouveau template pack, with Follow next to Cancel Friendship and 0 followers · 1 following below](images/following-nouveau.png)

Visitors who are not logged in see no Follow buttons. You cannot follow yourself, and members who have blocked each other cannot follow each other: a block also ends any follows between the two.

## The Following and Followers tabs

Every profile has two tabs:

- **Following**: the members this member follows;
- **Followers**: the members who follow this member.

Each tab shows its number in its label, and the profile header says how many, for example **12 followers · 3 following**; both numbers link to their tab.

![Alice's Followers tab, with Following 3 and Followers 3 in the profile menu and the three members who follow her](images/following-followers-tab.png)

Members who are hidden from you (because one of you blocked the other) are left out of the lists and of the numbers you see.

The tabs can be moved, or made the tab a profile opens on, under [Profile & Group Tabs](profile-and-group-tabs.md).

## The Following feed

On the activity page, logged-in members get a **Following** tab next to **My Friends**. It shows the posts of the members they follow. Posts in private and hidden groups do not show there, as in **My Friends**.

![The activity page's Following tab with posts by Carol, Bob and Erin](images/following-activity-tab.png)

Your own **Activity** tab has a **Following** sub-tab with the same posts.

While the **Wall** is on, your **News Feed** also shows the posts of the members you follow, next to those of your friends and groups. A site owner can switch that off (below).

The members directory has a **Following** tab too, listing the members you follow.

## Being told about new followers

When someone starts following you, you get a notification: "Alice started following you", or, for several, "Alice, Bob and 3 others started following you". It links to your **Followers** tab, and opening that tab marks it read. If the member stops following you before you look, the notification goes.

![A Notifications screen with the line Carol Clark and Alice Adams started following you](images/following-notification.png)

You also get an email, "Alice is now following you", with a link to their profile. To stop these emails, go to **Settings > Email** on your profile and choose **No** for **A member starts following you**.

## Settings

Under **Settings > Buddy Extras > Following**:

| Setting | Default | What it does |
| --- | --- | --- |
| **Lists only for their member** | Off | Only the member themselves (and the site's moderators) see their **Following** and **Followers** tabs and the numbers in their profile header. The Follow button stays for everyone. |
| **Followed members in the News Feed** | On | While the Wall is on, the News Feed also shows the posts of the members a member follows. The **Following** tab of the activity page shows them either way. |

![The Following page of the settings with Lists only for their member off and Followed members in the News Feed on](images/settings-following.png)

## The BuddyPress Followers plugin

While the **BuddyPress Followers** plugin is active, Following stays off, so members do not get two Follow buttons, two sets of tabs and two notifications. The settings page says so. Following does not copy that plugin's follows yet.

## When Following is switched off

The buttons, tabs, numbers, feed tabs and notifications disappear, and the pages are as before. Who follows whom is kept, and comes back when Following is switched on again.
