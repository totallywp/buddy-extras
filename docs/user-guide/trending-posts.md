# Trending posts

> **Important:** This feature is part of the add-on Buddy Extras Pro, not of Buddy Extras itself. See [Buddy Extras Pro](pro.md).

Trending posts shows the community's most active posts of the moment: those that got the most likes, reactions and comments recently. Members find them under a **Trending** tab of the site's activity, and you can put a **Trending posts** block in a page or a widget area.

> **Note:** Trending Posts is an experimental module and is off on a new site. A site owner switches it on under **Settings > Buddy Extras > Features**, with the **Trending Posts** switch.

## The Trending tab

The site's activity page (**Activity**, where **All Members** is) gets a **Trending** tab after BuddyPress's own tabs, for members and visitors alike. It lists the trending posts, the most active first. The posts look and work as everywhere else: members like them, comment on them and open them as usual, and **Load More** brings the next ones.

![The Trending tab selected: Carol's post with four reactions and two replies first, then Alice's post](images/trending-tab.png)

The tab stays selected when you reload the page, as BuddyPress's own tabs do. Click **All Members** to go back to the newest posts.

![With BuddyPress's default templates: the Trending tab selected, Carol's post with four reactions and two replies first](images/trending-posts-nouveau.png)

When no post is active enough, the tab says **Nothing is trending right now. Posts show up here once members like and comment on them.** instead of showing posts nobody reacted to.

![The Trending tab with the message Nothing is trending right now. Posts show up here once members like and comment on them.](images/trending-empty.png)

## The Trending posts block

In the block editor, add the **Trending posts** block (in the **Widgets** category) to a page, or to a widget area under **Appearance > Widgets**. In the block's settings you choose its **Title** (by default **Trending posts**) and the **Number of posts** it shows (1 to 20, 5 by default).

![The block's settings in the editor: Title, empty so the default Trending posts is used, and Number of posts set to 5](images/trending-block-settings.png)

In the editor, the block shows a preview of the list as it is right now, so you see what members will see.

![The Club highlights page in the block editor: a paragraph, then the Trending posts block's preview with five numbered posts, each with its author, likes and comments](images/trending-block-editor.png)

Each post in the block is a link to the post, with its author and how many likes and comments it got in the time window. A **See all trending posts** link opens the Trending tab.

![A page with the Trending posts block: five numbered posts, each with its author, likes and comments, and a See all trending posts link](images/trending-block.png)

## How posts are ranked

A post's score is the likes and reactions it got in the time window times their weight, plus the comments it got in the time window times theirs. The highest score comes first; of two posts with the same score, the newer one comes first. A post needs at least the minimum score to be listed.

Only posts everyone may see are ranked: not posts in private or hidden groups, not posts their author made visible to fewer people ([Who can see a post](who-can-see-a-post.md)), not posts hidden from the site's activity, not spam. A member never sees a post by someone they blocked or muted, or who blocked them. The ranking itself is the same for everyone, so likes and comments by members you blocked still count towards a post's score.

The ranking is worked out again every ten minutes, so a new like can take up to ten minutes to move a post. When you change a setting, the list is worked out again at once with the new values.

## Settings

Under **Settings > Buddy Extras > Trending Posts**:

| Setting | What it does | Default |
| --- | --- | --- |
| **Time window** | Only likes, reactions and comments made in this time count: **The last 24 hours**, **The last 3 days**, **The last 7 days** or **The last 30 days**. | **The last 7 days** |
| **Weight of a like or reaction** | What a like or a reaction adds to the score (0 to 100). | 1 |
| **Weight of a comment** | What a comment adds to the score (0 to 100). | 2 |
| **Minimum score** | Posts below this score are not listed (1 to 10000). | 2 |

![The Trending Posts page: Time window, Weight of a like or reaction, Weight of a comment and Minimum score at their defaults](images/settings-trending-posts.png)
