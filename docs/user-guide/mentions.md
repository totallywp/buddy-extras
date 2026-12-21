# Mentions

Mentions makes the list of members that opens when you type **@** in a post
easier to use. It is an experimental module: switch it on under
**Settings > Buddy Extras > Features**, then choose its settings under
**Settings > Buddy Extras > Mentions**.

## What members see

Type **@** and the first letter of a name in a post, a reply or the box for
editing a post. A list of members opens under the text field, in groups:

1. your friends,
2. members you follow (when Following is on),
3. members of the group you are posting in,
4. everyone else.

![The post form with "@ma" typed and the list of members open under it, grouped under Friends, Following and Other members](images/mentions-post-form.png)

Each member shows their picture, their name and their mention name
(`@name`). Names match with or without accents ("zoe" finds "Zoë"), on any
word of the name.

![The list after typing "@zoe", offering Zoë Müller](images/mentions-accent.png)

- Use the **up and down arrow keys** to move through the list, **Enter** or
  **Tab** to insert the mention, **Escape** to close the list.
- On a phone or with a mouse, tap or click a member.
- Screen readers announce how many members were found.

In a group's post form, the group's members have their own heading:

![The post form of the Hikers group with "@ma" typed, and a list with Friends, Following and Members of this group](images/mentions-group.png)

The same list opens in the reply form under a post:

![A reply being written under a post, with "@ma" typed and the list of members open under the reply field](images/mentions-reply.png)

With BuddyPress's Nouveau template pack, the list looks the same:

![The Nouveau post form with "@ma" typed and the list grouped under Friends, Following and Other members](images/mentions-nouveau.png)

When you post, the mention becomes a link to the member's profile and they
get a notification, as before.

## Settings

| Setting | What it does |
| --- | --- |
| Whom the list suggests | "Friends first, then members you follow, …" (the groups above), or "Only friends". |
| Letters before the list opens | 1 to 3 letters after @. |
| Members in the list | At most 1 to 20 members. |

![The Mentions page with Whom the list suggests, Letters before the list opens and Members in the list](images/settings-mentions.png)

## Good to know

- Members who blocked each other (with Block and Mute on) are never
  suggested, and a mention between them sends no notification.
- Spammers and accounts that are not activated are never suggested.
- Members who chose to stay out of the members list ([Your privacy settings](your-privacy-settings.md)) are only suggested to their friends. A mention typed in full still works.
- A mention never lets someone see a post. When a post is for fewer people ([Who can see a post](who-can-see-a-post.md)), a mentioned member who may not see it gets no notification and no email, and the post form warns you while you type.
- Members of a private or hidden group are only grouped as "Members of this
  group" for people who may see that group.
- Switching Mentions off brings back BuddyPress's own list. Nothing is
  stored, so nothing is lost.
- Forums (bbPress) keep BuddyPress's own list.
