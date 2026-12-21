# Link Previews

With **Link Previews** switched on, a post that shares a link shows a preview card under its text: the linked page's title, a short description, the site's name and its picture. Videos from YouTube, Vimeo and the other sites WordPress can embed still play in the post, and now fit the screen on phones too.

> **Note:** Link Previews is marked **Experimental**. It is off until a site owner switches it on under **Settings > Buddy Extras > Features**.

## Sharing a link

1. Write your post and paste or type a link.
2. The preview box appears under the text field with a loading sign, and fills with the page's picture, title and description as soon as your site has fetched them. You can keep writing, remove the preview or post without waiting for it. If the page has nothing to show, the box goes away.
3. Select **Post Update**. The card appears under your post, in the activity stream and on the post's own page.

![The post form with a link to a made-up article, and its preview card under the text field: picture, site name, title, description and Remove preview](images/link-previews-writing.png)

Once posted, the card shows under the post; its author also sees **Remove preview**:

![The published post with its preview card, as its author sees it](images/link-previews-post.png)

With BuddyPress's Nouveau template pack, the card shows the same way while writing:

![The Nouveau post form with a link and its preview card under the text field, with Remove preview](images/link-previews-nouveau.png)

Only the first link of a post gets a card. Links to videos and other content that plays in the post (YouTube, Vimeo and the like) get the player instead of a card; a video link must be on a line of its own to become a player.

On a phone, the player fits the width of the screen (the video in this picture is a drawn stand-in, not a real one):

![A post with a video player at phone width, the player as wide as the post](images/link-previews-video-phone.png)

If the linked site does not describe its page, or cannot be reached, the link stays a plain link.

## Removing a preview

- **While writing:** select **Remove preview** under the card. The post is published without one.
- **After posting:** select **Remove preview** under the card of your own post. The card goes at once; the link stays in your post.
- **By editing:** if you change the link while editing a post, the card changes with it; if you remove the link, the card goes too. A card you removed does not come back when you edit the post.

Site administrators and moderators who may delete a post may also remove its card.

## Settings for site owners

Under **Settings > Buddy Extras > Link Previews**:

- **Pictures:** keep a copy on this site (recommended), show the picture from the other site, or show no pictures. A copy keeps your members' visits private, because their browsers never ask the other site for anything. Copies are kept in the uploads folder, in `buddy-extras/link-previews`, and are deleted with the last post that shows them. They do not appear in the Media Library. The choice applies to links previewed from then on: cards made before keep the picture they have.
- **Never fetch:** domains this site never visits for a preview, one per line. A domain also covers its subdomains.
- **Previews while writing:** how many new links one member may preview in ten minutes. Links already previewed on the site do not count.

Select **Save changes** at the bottom of the page. It saves the Link Previews settings only; the other pages keep theirs.

![The Link Previews page with Pictures, Never fetch, Previews while writing and Save changes](images/settings-link-previews.png)

With **No pictures**, a card shows the site's name, the title and the description only:

![A post whose preview card has no picture, only the site's name, the title and the description](images/link-previews-no-picture.png)

## Privacy and safety

Your site, not your members' browsers, visits the linked page: once when the link is first previewed, after which the card is reused for a day. The linked site sees your site's address, not your members'. The site never visits private or local network addresses, only follows a few redirects, gives up after five seconds and reads at most half a megabyte of a page, so a link cannot be used to reach your server's private network.

Switching the module off hides every card and leaves posts as they were; switching it on again shows them again.
