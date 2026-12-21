# Emoji picker

Members can add emoji to their posts, replies and edits from a picker, instead of copying them from somewhere else. This page covers switching it on, where the button shows, and using it with the mouse or the keyboard.

> **Note:** The Emoji Picker is marked **Experimental**. It is off until the site owner switches it on.

## Switch it on

1. Go to **Settings > Buddy Extras > Features** and switch on **Emoji Picker**. Save.
2. Open **Settings > Buddy Extras > Emoji Picker** to choose where the button shows. All three places are on by default:
   - **Post forms**: the post form of the activity page, of profiles, of groups and of Walls.
   - **Reply forms**: next to the reply field under each post.
   - **Edit box**: in the box that opens when a member edits a post or reply (only while Edit Activity is on).

![The Emoji Picker page with the switches for post forms, reply forms and the edit box, all on](images/settings-emoji-picker.png)

> **Important:** If the page says your database cannot store emoji, the picker stays hidden. Your database tables use an older character set than utf8mb4, and WordPress would remove emoji from some of what members write. Ask your host to convert the tables to utf8mb4; the picker appears by itself afterwards.

## Add an emoji

1. Click where the emoji should go in your text.
2. Click **Add an emoji** (a smiley in the post form's toolbar, or the small smiley next to a reply field or the edit box).
3. Pick a category along the top, or type in **Search emoji** (for example "heart" or "party").
4. Click an emoji. It goes in where your cursor was, and the cursor stays right after it, so you can keep typing.

![The post form with the emoji picker open under Add an emoji, and "sun" typed in the search field](images/emoji-picker-post-form.png)

The reply form under a post has a smaller smiley button next to **Post**; the picker opens from it the same way.

![A reply being written under a post, with the emoji picker open below the reply form's smiley button](images/emoji-picker-reply.png)

In the edit box, the button sits under the text field:

![A post open in the edit box, with the emoji picker open and "mountain" typed in the search field](images/emoji-picker-edit.png)

Once posted, emoji show in the stream like the rest of the text:

![A post and a reply in the activity stream with emoji in their text](images/emoji-picker-post.png)

With BuddyPress's Nouveau template pack, **Add an emoji** is the smiley among the post form's tools:

![The Nouveau post form with the emoji picker open from the smiley tool, and "sun" typed in the search field](images/emoji-picker-nouveau.png)

The emoji you used last come first next time, under **Recently used**. They are remembered by your browser, so another browser or device starts with its own list.

## With the keyboard

- From the text field, press **Tab** until you reach **Add an emoji**, then press **Enter**. The search field has the focus.
- Type to search, or press the **Down arrow** to go into the emoji.
- Move with the **arrow keys**; **Home** and **End** go to the start and end of a row.
- **Enter** or **Space** adds the emoji and puts you back in the text field.
- **Escape** closes the picker without adding anything, also back in the text field.

Screen readers read each emoji by its name ("red heart"), and announce what was added.

## Good to know

- 643 common emoji in eight categories. They look the way your device draws emoji, so they may look a little different for other members.
- There are no skin-tone choices and no country flags in the picker yet. Emoji you type or paste yourself, those included, are kept as they are.
- The picker needs JavaScript. Without it there is no button, and members can still type or paste emoji.
