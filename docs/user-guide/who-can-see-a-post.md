# Who can see a post

Choose, for each post, who can see it: everyone, logged-in members, your friends, the members of a group, or only you. Replies, photos, notifications and every other feature keep to that choice.

> **Note:** Post Audience is an experimental module and is off on a new site. A site owner switches it on under **Settings > Buddy Extras > Features**, with the **Post Audience** switch. See [For the site owner](#for-the-site-owner) below.

## The choices

| Choice | Who can see the post |
| --- | --- |
| **Everyone** | Anyone, also people who are not logged in. On a site that only members can visit, anyone who is logged in. |
| **Logged-in members** | Anyone who is logged in. Not offered on a site that only members can visit, where it would be the same as Everyone. |
| **My friends** | Only your friends. |
| **Group members** | Only the members of the group the post is in. Offered in groups. |
| **Only me** | Nobody else. |

You always see your own posts, and so do the site's administrators: they look after the community.

## Choosing it in the post form

The list **Who can see it:** sits in the post form beside **Post in**. It starts at the choice the site owner made for new posts (**Everyone** unless they changed it). Under the list, a short line says what your choice means; at **My friends** and **Only me** it adds that site administrators can see the post too. For **Everyone** there is no line.

![Alice's post form with the Who can see it list open beside Post in (Everyone, Logged-in members, My friends, Only me), My friends chosen, and the line Only your friends can see this post. Site administrators can too.](images/who-can-see-post-form.png)

With BuddyPress's default look (the Nouveau template pack) the list shows its choice as **Seen by: Everyone**. On a narrow phone the list does the same in the other looks when there is no room for its label.

After you post, the list goes back to the site's starting choice: your choice is for that one post. If the post is refused (for example because it is empty), your choice stays.

### In groups

- In a **public group** you choose between **Everyone**, **Logged-in members** and **Group members**.
- In a **private or hidden group** there is nothing to choose. The list is replaced by a sentence such as "Hiking Club is a private group: only its members can see this post."

When you change **Post in** to a place that does not have your choice, the post form picks the nearest smaller one and says so, for example "“My friends” does not exist in Hiking Club. This post is now for Group members." Screen readers hear the same sentence.

### On a friend's Wall

When you post on a friend's profile, **Only me** is not offered: the post is written for your friend too.

### Mentioning members who will not see it

When you mention someone who will not be able to see the post, a warning under the list says so while you type, for example "Sam is not your friend, so Sam won't see this post or hear about it." A mention never lets someone see a post: a member who may not see it gets no notification and no email about it.

## On a post

After the time of a post, a few words say who can see it: **· My friends** (other members see **· Friends**), **· Logged-in members**, **· Group members** or **· Only me**. Posts for everyone show nothing extra, and neither do replies. Screen readers read what the words mean, such as "Only your friends can see this."

![Alice's post in the stream with · My friends after its time](images/who-can-see-post-words.png)

## Replies

A reply is seen by exactly the people who can see the post it belongs to. When the post becomes visible to fewer people, so do its replies.

## Changing it afterwards

You can change who can see a post you already posted (not a reply).

- With [Edit Activity](editing-posts.md) on, click **Edit** under your post. The edit form has the same **Who can see it:** list, under the text and its tools and before **Save**. **Save** stores the text and the new choice together; **Cancel** drops both.
- When the post cannot be edited (Edit Activity is off, or the time for editing has passed), click **Change who can see this** under the post (with BuddyPress's default look, the Nouveau template pack, an eye icon whose tooltip says so). The same list opens under the post's text, with **Save** and **Cancel**. This button is there for your own posts on your profile and in public groups.

As in the post form, the list reads **Seen by: …** with BuddyPress's default look, and also wherever its label does not fit beside it, such as on a narrow phone.

![Alice editing her post for My friends, which Bob replied to: the Who can see it list open at Only me, with the lines Only you can see this post. Site administrators can too, to keep the community safe. Bob replied and will no longer see this post. and You can’t choose Everyone or Logged-in members: Bob replied when only your friends could see this.](images/who-can-see-post-edit.png)

**Fewer people** is always possible. When people who replied will lose the post, the form tells you, for example "Bob replied and will no longer see this post."

**More people** is not possible once somebody else replied while the post was for fewer people than your new choice: they wrote their reply for that smaller circle. Such choices are greyed out in the list, with the reason under it, for example "You can’t choose Everyone or Logged-in members: Bob replied when only your friends could see this."

Members you mention for the first time in an edit are only told about the post if they can see it.

Posts in private and hidden groups cannot be changed: they stay with the group. Moving a post to another place never makes it visible to more people.

## What only a post for everyone can do

- Only a post for **Everyone** can be shared (with [Buddy Extras Pro](pro.md)). A share is always for everyone, so a post for fewer people has no **Share** button.
- Only a post for **Everyone** can be among the trending posts of Buddy Extras Pro, or be [pinned](pinned-posts.md) to the top of the site's activity. You can pin a post for fewer people to your own profile; only the people who may see it see it there.
- Your latest update, shown under your name in the members list and on your profile, is always your newest post for **Everyone**.

[Saved posts](bookmarks.md), and the hashtag pages and polls of Buddy Extras Pro, only show a post to the people who may see it. A saved post that becomes visible to fewer people disappears from the Saved list of those who lost it, and comes back if it opens again.

## Photos in a post

Photos are shown by the plugin Buddy Media. A photo in a post is seen only by the people who may see the post, and only when its album allows it too. That holds everywhere photos show. Without Buddy Media, nobody sees them; see [Photos and the plugin Buddy Media](photos.md).

Friends tagged in a photo who may not see the post are not shown as tagged, and get no notification.

## What cannot be taken back

- **The address of a photo file.** A photo is a file on the site. Anyone who already has the address of that file can still open it.
- **What was already sent.** An email, or a notification someone already read, that went out while the post was for more people. The link in it leads to the post, which then checks who is looking.

## For the site owner

Switch the module on under **Settings > Buddy Extras > Features** with the **Post Audience** switch. Its page, **Settings > Buddy Extras > Post Audience**, has one setting:

| Setting | What it does | Default |
| --- | --- | --- |
| **A new post starts with** | The choice the list starts at in every post form: **Everyone**, **Logged-in members** or **My friends**. Members can choose something else for each post. In a group, "My friends" becomes the members of the group. | Everyone |

![The Post Audience page of the settings with A new post starts with set to Everyone](images/settings-post-audience.png)

- Administrators see every post. The **Activity** screen in wp-admin has a column **Who can see it**.
- A member's personal data export lists who could see each post.
- **Switching it off again:** members can no longer choose, but the posts they limited before stay limited, for the same people. The tab then says so. New posts are for everyone.
- **Deactivating or deleting Buddy Extras:** posts for fewer people stay out of every stream and list, but BuddyPress itself does not know who may see them: anyone who has the address of such a post can open it. Deleting the plugin with **Delete data** ticked keeps who can see each post, so switching Post Audience on again later restores it. See [Uninstalling, your data and privacy requests](uninstalling-and-data.md).

## Related

- [Photos and the plugin Buddy Media](photos.md)
- [Editing your posts and replies](editing-posts.md)
- [Your privacy settings](your-privacy-settings.md)
- [Mentions](mentions.md)
