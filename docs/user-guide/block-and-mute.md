# Block and Mute

Stop seeing a member, or stop them reaching you. **Mute** hides a member's posts from you; **Block** separates the two of you completely.

> **Note:** Block and Mute is an experimental module and is off on a new site. A site owner switches it on under **Settings > Buddy Extras > Features**, with the **Block and Mute** switch. On its own page, **Offer Mute** decides whether members can mute (on by default).

## Muting a member

On a member's profile, and next to their name in the members directory, click **Mute**. Their posts no longer show to you, in any stream. They are not told, and nothing changes for them: you can still visit their profile, and they can still see your posts. Click **Unmute** to see their posts again.

You also get no emails or notifications about what they do. Their private messages and friend requests still arrive: you find them under **Messages** and **Friends** on your profile, without an email or a notification.

![A member's profile header with Mute and Block among the buttons](images/block-and-mute-profile-buttons.png)

In the members directory, each member's buttons include **Mute** and **Block**:

![Two members in the members directory, each with Mute and Block under their friendship and follow buttons](images/block-and-mute-members-directory.png)

With BuddyPress's default look (the Nouveau template pack) the buttons are the same, in the theme's style:

![Bob and Erin in the members directory in the Nouveau template pack, each with Mute and Block after the friendship and follow buttons](images/block-and-mute-nouveau.png)

Once you muted someone, their profile offers **Unmute**:

![Erin's profile header, muted by Alice, with Unmute next to Block](images/block-and-mute-unmute.png)

## Blocking a member

Click **Block** on a member's profile or next to their name in the members directory. You are asked first, because a block does a lot:

- you no longer see each other's posts, profiles or names in lists, and neither of you can message, befriend, mention, tag or invite the other;
- your friendship ends, and pending friend requests and group invitations between you go;
- the other member is not told.

A block works both ways: the member you blocked cannot see you either. Nothing either of you posted is deleted. Unblocking does not bring back the friendship.

After a block, the other member's profile is simply not found, for both of you:

![The site's Not Found page where a blocked member's profile used to be](images/block-and-mute-blocked-profile.png)

## In the forums

When the site has bbPress forums, the topics and replies of a member you blocked or muted are left out there too: in the lists of topics and replies, in the forum search and in the lists of recent topics and replies. The address of such a topic or reply gives the "not found" page, and you get no subscription emails about it. After a block this works both ways, and neither of you can reply in the other's topics or to their replies.

- A hidden member's topic is hidden as a whole, also the replies other members wrote in it.
- The numbers of topics and replies still count hidden members, and a forum or topic in a list can still show their name, for example as the last one who posted. After a block, the link behind that name leads nowhere.

## Your lists

Under **Settings > Blocked members** and **Settings > Muted members** on your own profile you see who you blocked and muted, with an **Unblock** or **Unmute** button for each. Only you see these screens.

![Settings > Blocked members listing Gary Holt with an Unblock button](images/block-and-mute-blocked-list.png)

![Settings > Muted members listing Erin Evans with an Unmute button](images/block-and-mute-muted-list.png)

## Good to know

- Site moderators cannot be blocked or muted, and always see everyone.
- A block goes before [Your privacy settings](your-privacy-settings.md): to a member you blocked, your profile is not found, not closed.
- If the site owner switches **Offer Mute** off, the mutes already made stay in force; you can still undo them under **Settings > Muted members**.
- Switching the module off keeps every block and mute; they apply again when it is switched back on.
- Your blocks and mutes are part of your personal data: **Tools > Export Personal Data** lists them, and **Tools > Erase Personal Data** removes them. Who blocked you is never exported.

The site owner's page, **Settings > Buddy Extras > Block and Mute**, has the **Offer Mute** switch:

![The Block and Mute page with Offer Mute switched on](images/settings-block-and-mute.png)

## Related

- [Buddy Extras Pro](pro.md), with which members can also report someone
- [Mentions](mentions.md)
- [Following](following.md)
