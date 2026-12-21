# Your privacy settings

Decide who can open your profile, who can send you friend requests and private messages, whether you are in the members list, and whether others see when you were last active.

> **Note:** Member Privacy is an experimental module and is off on a new site. A site owner switches it on under **Settings > Buddy Extras > Features**, with the **Member Privacy** switch. See [For the site owner](#for-the-site-owner) below.

## The Privacy page

On your own profile, open **Settings > Privacy**. Everything starts open, so nothing changes until you choose otherwise. Choose your answers and click **Save Changes**; the page says "Your privacy settings have been saved."

![Alice's Settings > Privacy: Who can open my profile set to My friends, the other answers open, under Profile and contact and What others can find](images/your-privacy-settings.png)

Under **Profile and contact**:

| Question | Answers | What it means |
| --- | --- | --- |
| **Who can open my profile?** | **Everyone**, **Logged-in members**, **My friends** | Others see only your name and picture. This does not change who sees your posts. |
| **Who can send me friend requests?** | **All members**, **Friends of my friends**, **Nobody** | Others get no **Add Friend** button. Friends you already have stay your friends. |
| **Who can send me private messages?** | **All members**, **My friends**, **Nobody** | Others get no **Private Message** button. Conversations you already have go on. |

Under **What others can find**:

| Question | What it means when you untick it |
| --- | --- |
| **Show me in the members list and in search** | You are left out of the members list, its search, and the suggestions when someone types a name. Your friends still see you in their own list of friends, and find you everywhere. |
| **Show when I was last active** | "Active 5 minutes ago" is gone from your profile and from the members list. You are left out of **Who's Online** and **Recently Active**, and in a list ordered by last activity you come at the end, after the members who show it. |

The site owner chooses which of these questions the site asks, so your page may have fewer. A question about friend requests or messages only shows when the site has friends or private messages.

## What a closed profile shows

Someone who may not open your profile sees your picture, your @name and one sentence: "Only Alice's friends can open this profile.", "Only logged-in members can open this profile." or "This profile is closed." The tabs, your profile fields, your friends, groups and cover image are not shown, and nobody can post on your Wall there.

![Alice's closed profile as a stranger sees it: her picture, @alice, the sentence Only Alice's friends can open this profile, and the Add Friend, Mute, Block and Report buttons](images/your-privacy-closed-profile.png)

The buttons that protect the person looking stay: **Add Friend** (when you take friend requests from them), **Block**, **Mute** and **Report**, when those features are on.

Your posts are not part of your profile's privacy: they keep their own audience (see [Who can see a post](who-can-see-a-post.md)), and each post keeps its own page.

## Who can still reach you

- **Site administrators** always see your profile and your posts, and can always contact you.
- **Your friends** stay your friends, and conversations you already have go on. A reply to a conversation always arrives.
- A mention typed in full still works, and you stay in the member lists of your groups.
- A member who tries to send you a friend request or a message you do not take gets a plain answer, such as "Alice does not take private messages from you." When you are one of several recipients, the message is not sent to anyone, and the sentence names you.

## Good to know

- Block and Mute go first: a member you blocked still finds nothing of you at all. See [Block and Mute](block-and-mute.md).
- When the site has no friends feature, "My friends" lets nobody in; the page then shows it as **Only me** (profile) or **Nobody** (messages), until friends come back.
- Your answers are part of your personal data: **Tools > Export Personal Data** lists them. They are not erased on their own, because erasing them would open a closed profile; they go when your account is deleted.

## For the site owner

Switch the module on under **Settings > Buddy Extras > Features** with the **Member Privacy** switch. It needs BuddyPress's **Account Settings** component (**Settings > BuddyPress > Components**), which gives members their Settings tab.

Its page, **Settings > Buddy Extras > Member Privacy**, has one switch per question, all on: **Members can choose who can open their profile**, **… who can send them friend requests**, **… who can send them private messages**, **… whether they are in the members list** and **… whether others see when they were last active**. A question you switch off is neither asked nor applied; the answers members gave stay stored and apply again when you switch it back on.

![The Member Privacy page of the settings with its five switches, all on, and its Good to know notes](images/settings-member-privacy.png)

Theme authors can give the closed profile their own look: copy `members/single/closed-profile.php` from the plugin's `templates/buddypress/` folder into the theme's `buddypress` folder. See [Customising Buddy Extras](customisation.md).

## Related

- [Who can see a post](who-can-see-a-post.md)
- [Block and Mute](block-and-mute.md)
- [Mentions](mentions.md)
