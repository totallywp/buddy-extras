# Your Wall and News Feed

Your profile has a Wall, where you and your friends post, and a News Feed, where you read what your friends and your groups are doing. This page explains what each one shows and how to post on a friend's Wall.

> **Note:** These features exist only when the site owner has switched on the Wall. If your profile has no **News Feed** sub-tab, the Wall is off. Ask the site owner.

## What changes on your profile

The **Activity** tab of your profile becomes your Wall. Unless the site owner chose another default tab, your profile opens on it.

- With the Buddy Classic theme, and with other themes that use BuddyPress's Legacy templates, the main tab is called **Wall**.
- With BuddyPress's default (Nouveau) templates, the main tab keeps the name **Activity**. Its sub-tabs are the same.

Under it you find these sub-tabs:

| Sub-tab | What it lists | Who sees it |
| --- | --- | --- |
| **Wall** | Everything you do on the site (your posts, and items such as joining a group or a new friendship), plus posts by anyone that mention you, including what friends write on your Wall. Replies are left out. | Everyone who can see the profile |
| **News Feed** | Everything your friends do on the site, plus everything that happens in the groups you belong to. Replies are left out. | Only you |
| **My Likes** | The posts you like. See [Liking posts](liking-posts.md). | Only you |

On other members' profiles you see only **Wall**. BuddyPress's own **Mentions**, **Friends** and **Groups** sub-tabs are no longer there. The account menu in the Toolbar shows the same three items under **Wall**.

![Alice's News Feed, with the Wall, News Feed and My Likes sub-tabs above the first posts](images/wall-news-feed.png)

## Post on your own Wall

Use the post form at the top of your Wall, as you would anywhere else on the site. Wall posts are public posts. They also appear in the site's main activity page, and there is no separate privacy setting for them.

## Post on a friend's Wall

You can write on the Wall of a member who is your friend.

1. Open your friend's profile.
2. Click into the post form at the top of their Wall.
3. Write your message and post it.

Your post starts with an @mention of your friend, so they get a notification. The post reads "Alice Adams wrote on Bob Brown's Wall" and appears on both your Wall and your friend's Wall.

![Bob's profile, seen by his friend Alice, with the post form on his Wall above his latest post](images/wall-friend-profile.png)

### When you cannot post

What you see on the Wall of a member who is not your friend depends on the theme.

- **With the Buddy Classic theme:** you see "You and *Name* are not friends. Request friendship to post to their Wall." If you are logged out, you see "You need to log in to post to this user's Wall." When the site allows sign-ups, the message reads "You need to log in or create an account to post to this user's Wall."
- **With other themes:** the form does not appear, and there is no message.

Only friends can post on a member's Wall. The site refuses a post from anybody else with "You and *Name* are not friends. Only friends can write on each other's Wall." Site administrators can post on any member's Wall.

![Erin's view of Alice's profile, with the message that she must be a friend to post on the Wall](images/wall-not-friends.png)

With BuddyPress's default (Nouveau) templates, the post form opens when you click into it.

![Bob's profile with BuddyPress's default templates, showing the tabs and the open post form](images/wall-nouveau-profile.png)

## What the News Feed includes

Open **News Feed** under your own profile. It lists:

- Everything your friends do on the site: their posts, and items such as joining a group or a new friendship. Their replies are left out.
- Everything that happens in the groups you belong to: every member's posts there, yours included, and items such as a member joining. Replies are left out.

A friend's post in a private or hidden group you do not belong to stays out. Groups count only when the site uses BuddyPress's groups. If you have no friends and belong to no group yet, the News Feed is empty. Nobody else can open your News Feed.

When the site has [Activity Feed](feed.md) switched on, a button such as **3 new posts** tells you on your Wall and in your News Feed that others have posted since you opened the page.

## @mentions and notifications

A post someone writes on your Wall mentions you, so you get BuddyPress's usual @mention notification. With the Wall on, every @mention notification reads "*Name* mentioned you", or "You have *N* new mentions" when there are several. It takes you to your Wall. Opening your Wall or News Feed clears the count of new mentions.

The plugin sends no email of its own. Whether BuddyPress emails you about a mention depends on your notification settings.

When you post from your own Wall and mention one member, the post reads "Alice Adams mentioned @bob in a public message", with your name and the @name BuddyPress uses for that member. When you mention several members, it reads "Alice Adams mentioned 3 people in a public message".

## Related

- [Liking posts](liking-posts.md)
- [Editing your posts and replies](editing-posts.md)
- [Who can see a post](who-can-see-a-post.md)
