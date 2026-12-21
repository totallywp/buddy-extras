# Pinned posts

A pinned post stays at the top of a stream. Moderators pin posts to the top of the site's activity, and members pin one of their own posts to the top of their profile.

> **Note:** Pinned Posts is an experimental module and is off on a new site. A site owner switches it on under **Settings > Buddy Extras > Features**, with the **Pinned Posts** switch.

## Pinning a post to the site's activity

Site administrators and other members who can moderate the community see a **Pin** button under every public post: a post that is not in a private or hidden group and not hidden from the site's streams. Click it, and the button changes to **Unpin**.

![A member's post as an administrator sees it, with a Pin button after Share](images/pinned-posts-pin-button.png)

The post then comes first in the site-wide activity stream, under **All Members**, for everyone who may see it, with a **Pinned** label in front of its header. It is not repeated lower down, and **Load More** does not bring it again. It does not move to the top of the **Friends**, **Groups**, **Favorites** or **Mentions** tabs, nor when the stream is filtered or searched: there it stays where it was.

![The site's activity with Bob's group post first, marked Pinned, above the newest post](images/pinned-posts-site.png)

The site holds one pinned post at a time unless the site owner chose more (up to five). Pinning one more post unpins the one that was pinned longest ago.

## Pinning a post to your profile

You see a **Pin** button under your own public posts. Click it, and the post comes first on your profile's activity stream (**Personal**, or your **Wall** when the Wall is on), with a **Pinned to profile** label, for everyone who visits your profile and may see the post.

![Alice's Wall as Bob sees it: her post from 14 hours ago first, marked Pinned to profile](images/pinned-posts-profile.png)

You can pin one post to your profile. Pinning another one replaces it.

When you can pin a post in both places (an administrator's own post), the buttons say where: **Pin to site activity** and **Pin to my profile**, and **Unpin from site activity** and **Unpin from my profile** once pinned.

With BuddyPress's default (Nouveau) templates the button is a pin icon, and its tooltip says what it does. Once the post is pinned, the icon becomes a cross.

![With BuddyPress's default templates: Bob's group post first under All Members, marked Pinned](images/pinned-posts-nouveau.png)

The stream shows the new order the next time it is loaded.

## Who sees a pinned post

Only those who could see the post anyway. A member who is blocked by the author does not see it on top, and a post whose group became private is no longer shown on top of the site's activity.

With [Post Audience](who-can-see-a-post.md) on, only a post for everyone can be pinned to the site's activity, and a pinned post that becomes visible to fewer people is unpinned from it. You can pin a post for fewer people to your own profile: only the people who may see it see it there.

A post is unpinned on its own when it is deleted or marked as spam.

## Settings

**Settings > Buddy Extras > Pinned Posts** has three settings:

| Setting | What it does | Default |
| --- | --- | --- |
| **Site activity** | Moderators can pin public posts to the top of the site-wide activity stream. | On |
| **Pinned posts on site activity** | How many posts the site stream holds at once, from 1 to 5. | 1 |
| **Profiles** | Members can pin one of their own posts to the top of their profile. | On |

![The Pinned Posts page: Site activity, Pinned posts on site activity and Profiles](images/settings-pinned-posts.png)

Switching a place off hides its pinned posts and its buttons; the pins are kept and come back when it is switched on again.

## Related

- [Saving posts (Bookmarks)](bookmarks.md)
- [The Wall and the News Feed](wall-and-news-feed.md)
