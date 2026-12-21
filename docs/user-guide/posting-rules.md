# Posting Rules

> **Important:** This feature is part of the add-on Buddy Extras Pro, not of Buddy Extras itself. See [Buddy Extras Pro](pro.md).

Keep spam and floods out before they reach your members: let a moderator approve posts first, limit what new members can do in their first days, and stop members who post very fast.

> **Note:** Posting Rules is experimental and off by default. Switch it on under **Settings > Buddy Extras > Features**. Its three tools have switches of their own, and all start off too, so nothing changes until you choose what you want.

The first part of this page is for members. The settings are under [For the site owner](#for-the-site-owner).

## When your post waits for approval

On some sites a moderator looks at posts before others see them, for example the posts of new members. If yours are among them, a line under the post form says so.

You post as usual. Your post then has the mark **Waiting for approval**, and under the text it says "Only you can see this until a moderator approves it." Moderators see it too; nobody else does, and nobody is told about it.

![A post as its author sees it: the mark Waiting for approval after the time, and under the text the line Only you can see this until a moderator approves it.](images/posting-rules-waiting-post.png)

While it waits you can edit or delete the post. There is no comment, like or share button yet.

- **Approved:** the post appears on the site as new, for the people you chose. The members you mentioned are told then. You get the notification "Your post was approved."
- **Not approved:** you get a notification and an email with the reason, and a line from the moderator if they wrote one. The post then has the mark **Not approved**. Only you see it, you can delete it, and it is removed after 30 days. You cannot edit it; write a new post instead.

While your posts need approval, you cannot change a post that is already visible, and you cannot share posts. Deleting always works.

## When you are new

A site can keep a few things for later than your first days. The line under the post form tells you what, and until when, for example: "You are new here. Until 24 December you cannot yet post links, photos or GIFs."

If you try something too early, a sentence says what to do, and your text stays in the form. The limits end by themselves on that day, or earlier when a moderator decides so.

## When you go too fast

Somebody who posts, replies, sends messages or invites others very quickly is asked to wait: "You are posting very quickly. You can post again in 4 minutes." Your text stays in the form. Nothing is written down about you.

## For the site owner

The page is **Settings > Buddy Extras > Posting Rules**. Moderators and administrators are never held or limited by anything on it.

![The top of the Posting Rules page: Ask a moderator first is on, and the posts of new members wait](images/settings-posting-rules.png)

### Approval before posts appear

**Ask a moderator first** switches approval on. It needs [Reporting and Moderation](moderation.md), because moderators approve posts on its page. Then choose **Whose posts wait for a moderator**:

| Choice | Whose posts wait |
| --- | --- |
| **Nobody** | Only those of members a moderator put on **Posts need approval** |
| **New members** | Those of members in their first days. How many days is under **New members** on the same page |
| **Members with these roles** | Those of everybody with one of the roles you tick |
| **Everyone** | All, except those of moderators |

Members a moderator put on approval always wait, whatever you choose here.

- **Replies wait too** is on at the start. Off, replies appear at once.
- **Also hold posts that WordPress would hold as comments** uses the list under **Settings > Discussion > Comment Moderation**. A post with one of its words, or with too many links, waits for a moderator. Without this, BuddyPress refuses such a post. This is for every member.
- **Tell the moderators when posts wait** sends a notification and an email when the first post waits, then at most once an hour. Each moderator can switch the email off.

Forum topics, forum replies and comments on blog posts are not held. bbPress and WordPress have their own approval for those.

### Approving and refusing

Moderators find what waits under **Settings > Moderation > Waiting for approval**, with the author, the text and why it waits.

![The tab Waiting for approval with three posts, why each of them waits, and the buttons Approve and Refuse…](images/moderation-waiting.png)

- **Approve:** the post appears on the site as new, with the moment you approved it as its time.
- **Refuse…:** choose a reason, and write a line for the author if you like. They read both.
- Select several lines to approve or refuse them at once.

Moderators see waiting posts in the stream too, with **Approve** and **Refuse…** under them. When two moderators decide about the same post, the first decision counts, and the second moderator is told.

To have the posts of one member wait, use the switch **Posts need approval** on their [record](moderation.md#a-members-record).

> **Tip:** If you switch approval or Posting Rules off, what already waits stays hidden and still needs a decision. The tab stays until it is empty.

### Limits for new members

**Limits for new members** holds for members in their first days: 7, unless you change the number. Members who joined before you switched this on are never new.

Choose what is not possible yet:

- **No links in posts:** an address that starts with `https://` or `www.` counts as a link. A link to your own site does not.
- **No photos or GIFs**
- **No mentions**
- **No private messages to people who are not their friends:** they can still answer somebody who wrote to them first.
- **At most 5 friend requests a day:** the number is yours to choose.
- **Cannot create groups**

The page shows what somebody who joins today will read:

![The card New members with the number of days, a switch for each limit, and the box What somebody who joins today will read](images/settings-posting-rules-new-members.png)

A moderator can end the limits early for one member with **Trust now** on their record.

### Limits on fast posting

**Limits on fast posting** holds for every member. These are the numbers at the start; empty or 0 means no limit:

| What | At most | Per |
| --- | ---: | --- |
| Posts | 5 | 10 minutes |
| Posts | 50 | day |
| Replies | 6 | minute |
| Friend requests | 20 | day |
| Private messages | 20 | hour |
| Group invitations | 20 | day |

Shares count as posts. Reports have their own limit on the **Reporting and Moderation** page. What a limit refused is not in the moderation log.

## Related

- [Reporting and Moderation](moderation.md)
- [Who can use what](who-can-use-what.md)
- [Who can see a post](who-can-see-a-post.md)
