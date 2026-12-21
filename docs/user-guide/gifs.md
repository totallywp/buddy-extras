# GIF Picker

> **Important:** This feature is part of the add-on Buddy Extras Pro, not of Buddy Extras itself. See [Buddy Extras Pro](pro.md).

With the **GIF Picker** switched on, the post form has an **Add a GIF** button. Members search GIPHY's library of GIFs, pick one, and it appears under their post with GIPHY's attribution.

> **Note:** the GIF Picker is marked **Experimental**. It is off until a site owner switches it on under **Settings > Buddy Extras > Features** *and* then enters their own GIPHY API key in its settings. No key comes with the plugin.

## Adding a GIF to a post

1. Write your post.
2. Select **Add a GIF** (the picture icon in the post form's toolbar). A panel opens with trending GIFs.
3. Type in **Search GIFs** to find others. Select **More GIFs** to see more results.
4. Select a GIF. It is shown under the toolbar with a **Remove GIF** button.
5. Select **Post Update**.

The pictures in the panel below are drawn stand-ins for this guide, not GIFs from GIPHY; on your site the panel shows GIPHY's results in the same grid.

![The post form with the GIF panel open, "well done" typed in the search field, six results and Powered by GIPHY under them](images/gifs-panel.png)

Once chosen, the GIF waits under the toolbar until you post:

![The post form with a chosen picture (a stand-in for a GIF) and the Remove GIF button under it](images/gifs-chosen.png)

With BuddyPress's Nouveau template pack, **Add a GIF** is the picture icon among the post form's tools, and the panel opens under them:

![The Nouveau post form with the GIF panel open, "well done" searched and six stand-in pictures](images/gifs-nouveau.png)

The GIF appears under your post's text, in the activity stream and on the post's own page, with "Powered by GIPHY" under it. A post needs some text as well as a GIF.

![A published post with its picture (a stand-in for a GIF) and Powered by GIPHY under it](images/gifs-post.png)

**With a keyboard:** in the search field, press the Down arrow to move into the GIFs; the arrow keys move through the grid, **Enter** picks a GIF, and **Escape** closes the panel.

**Reduced motion:** if your device is set to reduce motion, GIFs show a still picture instead of playing.

## Settings for site owners

Under **Settings > Buddy Extras > GIF Picker**:

- **GIPHY API key:** create a free key for your site on developers.giphy.com and paste it here. Until there is a key, the **Add a GIF** button does not appear, even with the module switched on. The key stays on your server; members' browsers never see it.
  Once a key is saved, the field stays empty and says **A key is saved**, and the description under the heading says so too; the saved key is never shown again. Leave the field empty to keep the saved key, type a new key to replace it, or tick **Remove the saved key** to delete it (the **Add a GIF** button then disappears).
- **Content rating:** the most mature GIFs members may find and post, from **G** (the default and the strictest) to **R**. Your site also checks the rating again when a post is saved.
- **Searches per member:** how many searches one member may make in ten minutes.

Select **Save changes** at the bottom of the page. It saves the GIF Picker settings only; the other pages keep theirs.

![The GIF Picker page with an empty GIPHY API key field saying a key is saved, the Remove the saved key box, Content rating, Searches per member, the privacy note and Save changes](images/settings-gif-picker.png)

## Privacy

- When a member searches, **your website** sends the search words to GIPHY with your API key. The member's IP address and account are not sent with searches. Answers are kept on your site for up to an hour, so the same search is not sent again.
- A post stores which GIF it shows.
- Anyone who views a post with a GIF loads the GIF from GIPHY's servers in their browser. GIPHY's terms require GIFs to be shown from its servers, so GIPHY sees that visitor's IP address and browser, as with any picture from another website.

While the GIF Picker is on, suggested text for your privacy policy is offered under **Settings > Privacy**.
