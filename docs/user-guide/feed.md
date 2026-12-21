# Activity Feed

With **Activity Feed** switched on, activity streams load more posts as members scroll, tell members clearly when new posts have arrived, and the activity page gets a **My Feed** tab with the posts that matter to each member.

> **Note:** Activity Feed is marked **Experimental**. It is off until a site owner switches it on under **Settings > Buddy Extras > Features**. Each part can then be switched off on its own on the **Activity Feed** page of the settings.

## More posts as you scroll

At the end of an activity stream BuddyPress shows a **Load More** button. When that button comes into view, it is pressed for you, and the next posts appear below the ones you were reading. This works in every activity stream: the activity page and each of its tabs, profiles, groups and the Wall's feeds.

After three automatic loads in a row the stream waits: the **Load More** button stays where it is, so you can reach the bottom of the page. Press it to load more; after that, scrolling loads more again.

![The end of the activity stream after three automatic loads: the last post, then the Load More button waiting for a click](images/feed-load-more-waiting.png)

- Keyboard users can always move to **Load More** and press Enter.
- Screen readers hear how many posts were added, for example "20 more posts loaded". The keyboard focus stays where it was.

To switch automatic loading off for yourself, go to **Settings > Email** on your profile and set **Load more posts as I scroll** to **No**. The **Load More** button then works as before.

![The Activity feed row on Settings > Email: Load more posts as I scroll, with Yes chosen](images/feed-autoload-setting.png)

## New posts while you read

While a stream is open, the site checks every so often whether others have published new posts in it. When there are some, a button such as **3 new posts** appears at the top of the stream and stays in view while you scroll. While you read further down, nothing in the stream moves; when you are at the top of the stream, the posts move down just enough to make room for the button.

The new posts only go in when you press the button. The page then takes you up to them.

![The My Feed tab with a 3 new posts button at the top of the stream, above the first post](images/feed-new-posts.png)

The button works for logged-in members in these places:

- the activity page: **All Members**, **My Feed** and BuddyPress's other tabs, and the page of a hashtag (with [Buddy Extras Pro](pro.md));
- the activity of a group;
- profiles: a member's own posts, mentions, friends, groups and **Following**, or, with the Wall on, the **Wall** and the **News Feed**.

It does not show on **Top** and **Trending**, which are not in order of date, nor on a profile's lists of favorites, likes and saved posts.

Screen readers hear how many new posts are waiting. While the page is in a background browser tab, its title starts with the number, for example **(3) Activity**.

## My Feed

Logged-in members get a **My Feed** tab on the activity page, after **All Members**. It shows, newest first:

- the posts of your friends;
- the posts of the members you follow, when [Following](following.md) is on;
- everything in your groups, also private and hidden ones;
- your own posts, and posts that mention you.

![My Feed selected: a friend's post, a post by a member Alice follows, and a post in her group Hikers](images/feed-my-feed.png)

My Feed never shows something you could not see otherwise. Posts in private and hidden groups only come from groups you belong to, also when a friend posted them or they mention you. Members you have blocked or muted, and members who have blocked you, are left out.

The Wall's **News Feed** stays as it is. My Feed is the activity page's tab and also works without the Wall.

![With BuddyPress's default templates: the My Feed tab selected, with Carol's and Erin's newest posts](images/feed-nouveau.png)

## Top posts

If the site owner switches on **Top posts tab**, a **Top** tab follows **My Feed**. It shows the same posts from the last seven days, the most commented and liked first. Newer posts count more: a post from today with one reply comes before a post from last week with one reply.

![The Top tab selected, with the most reacted-to and commented post of the week first](images/feed-top.png)

## Settings

Under **Settings > Buddy Extras > Activity Feed**:

| Setting | Default | What it does |
| --- | --- | --- |
| **Load more posts as members scroll** | On | Presses **Load More** for members when it comes into view. |
| **Automatic loads before waiting for a click** | 3 | How many pages load on their own (1 to 20) before the stream waits for a click. |
| **"New posts" bar** | On | Shows the **N new posts** button at the top of the stream. It needs BuddyPress's own **Activity auto-refresh** option (**Settings > BuddyPress > Options**), which is on unless you switched it off. |
| **Count in the browser tab** | On | Puts the number of new posts in the page title while the page is in a background tab. |
| **My Feed tab** | On | Adds the **My Feed** tab to the activity page. |
| **Open the activity page on My Feed** | Off | Logged-in members see **My Feed** first instead of **All Members**, until they pick another tab. |
| **Top posts tab** | Off | Adds the **Top** tab. |

![The Activity Feed page with its seven settings at their defaults](images/settings-activity-feed.png)

> **Note:** With the Buddy Classic theme everything above works the same way, and the theme does not need an update. One thing differs: the **N new posts** button stays in view only on profiles on a phone. Elsewhere it waits at the top of the stream.
