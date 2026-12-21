# Hashtags

> **Important:** This feature is part of the add-on Buddy Extras Pro, not of Buddy Extras itself. See [Buddy Extras Pro](pro.md).

Members can tag their posts and replies with words like #gardening. Each hashtag becomes a link to a page with every post that has it. This page covers switching it on, adding the hashtags of older posts, and how hashtags work.

> **Note:** Hashtags is marked **Experimental**. It is off until the site owner switches it on.

## Switch it on

1. Go to **Settings > Buddy Extras > Features** and switch on **Hashtags**. Save.
2. Under **Settings > Buddy Extras > Hashtags**, **Hashtags per post** sets how many different hashtags of one post or reply become links (10 unless you change it). Any more stay plain text.
3. **Suggest hashtags** is on: members see hashtags already used while they type one. Switch it off if you do not want the list.

![The Hashtags page with Hashtags per post set to 10, Suggest hashtags switched on, and the Older posts card with the button Add hashtags from older posts](images/settings-hashtags.png)

## Add the hashtags of older posts

Posts and replies written before you switched Hashtags on are not on the hashtags' pages yet. The **Older posts** card at the end of the **Hashtags** page adds them. It shows while Hashtags is running.

1. Choose **Add hashtags from older posts**. A bar shows how far it is.
2. Keep the page open until it says **Done.** On a big site this takes a while. If you leave or it stops, come back later and choose **Continue**; it goes on where it was.

The card then says when it was done, how many posts and replies were checked and how many have hashtags. The posts themselves are not changed, and nothing starts by itself. Choose **Run again** if posts were edited while Hashtags was off.

If you use WP-CLI, `wp buddy-extras index-hashtags` does the same. See [WP-CLI commands](wp-cli.md).

## Write a hashtag

Type # and a word, with no space: #gardening, #Café, #日本語 or #summer_2026. Letters of any language, digits and the underscore count; a hashtag needs at least one letter, so #2026 alone is not one.

- Capitals do not matter: #Gardening and #gardening go to the same page. Your post shows the hashtag the way you wrote it.
- A hashtag ends at the first space or punctuation mark: in "#rain, again" the hashtag is #rain.
- A # inside a web address or a word (like page#top) is not a hashtag.

### Pick one that is already used

Type # and at least one letter in a post, a reply or the box for editing a post. A list opens with up to eight hashtags that start that way, the most used first, each with its number of posts.

- Click or tap a hashtag to take it, or go to it with the **up and down arrow keys** and press **Enter** or **Tab**.
- To use a new hashtag, just type on. Until you choose one from the list, **Enter** and **Tab** leave what you typed as it is.
- **Escape** closes the list.

The list only counts posts everyone may see in the activity stream. A hashtag used only in private or hidden groups is never suggested, also not to the members of those groups. Posts by members you blocked or muted do not count either.

### In the stream

In the activity stream, each hashtag of a post is a link:

![A post in the activity stream with the hashtags #WinterWalks and #Edale shown as links](images/hashtags-post.png)

## A hashtag's page

Click a hashtag to open its page, headed with the hashtag. It lists the posts that have it, and posts with a reply that has it, newest first, with **Load More** as in the activity stream.

![The page of #peakdistrict, listing three posts that have the hashtag, one with a reply](images/hashtags-page.png)

With BuddyPress's Nouveau template pack, the page looks like this:

![The page of #peakdistrict with the Nouveau template pack, its heading above the post form and the first post](images/hashtags-nouveau.png)

The page shows only what you could see in the activity stream anyway: posts in hidden or private groups you are not in, and posts by members you have blocked, are left out.

## Good to know

- Hashtags in posts written before Hashtags was switched on are found on a hashtag's page once the site owner has added them (see [Add the hashtags of older posts](#add-the-hashtags-of-older-posts)), or once the post is edited.
- Editing a post updates its hashtags; deleting a post takes it off every hashtag's page.
- Switching Hashtags off turns the links back into plain text. Nothing in the posts is changed.
- A post for fewer people than everyone ([Who can see a post](who-can-see-a-post.md)) is on a hashtag's page, in the suggestions and in their counts only for the people who may see it.
- Searching the site's activity for one hashtag, such as #gardening, opens its page. Any other search works as before, and so does a search inside a group or a profile.
