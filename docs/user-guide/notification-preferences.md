# Notification Preferences

With **Notification Preferences** switched on, every member has a **Notifications** screen under **Settings** on their profile. There they choose which notifications they get on the site (the list in the menu bar and on their **Notifications** tab) and which by email, and can pause them all. Repeated notifications of one kind are also shown as one line, such as "Ann, Ben and 3 others started following you".

> **Note:** Notification Preferences is marked **Experimental**. It is off until a site owner switches it on under **Settings > Buddy Extras > Features**. It needs BuddyPress's **Notifications** and **Account Settings** components.

## Choosing your notifications

Open your profile, then **Settings > Notifications**. The screen has a table for each feature that sends notifications, and one called **Community** for BuddyPress's own notifications (mentions, replies, friendship requests, messages, group invitations and requests). Each row has two columns:

- **On this site**: the notification shows in the menu bar and on your **Notifications** tab.
- **Email**: you also get an email. This column only has a box for notifications that come with an email.

![The Notifications screen with tables for Photos, Following, Reporting and Moderation, Reactions, Sharing and Community, each row with On this site and Email boxes](images/notification-preferences-screen.png)

Tick or untick the boxes and select **Save Changes**. For example, you can untick **On this site** for **A member starts following you** and keep **Email** ticked: you are then told by email only.

Only the notifications you can actually receive are listed: those of features the site has switched on, and, for example, the moderators' "something was reported" notice only for moderators.

With BuddyPress's default look (the Nouveau template pack) the screen looks like this:

![The Notifications screen in the Nouveau template pack: the introduction, the pause box and the Photos and Following tables](images/notification-preferences-nouveau.png)

On a phone, the two choices of each notification are shown under its name.

![The same screen on a phone: each notification's boxes stacked under its name](images/notification-preferences-phone.png)

> **Tip:** Emails for the **Community** notifications are still set on BuddyPress's **Settings > Email** screen; the line under the tables links to it. The emails of the Buddy Extras features (such as a new follower) are set on the **Notifications** screen, and **Settings > Email** links there.

![Settings > Email with BuddyPress's email tables and, under them, the line linking to Settings > Notifications](images/notification-preferences-email-link.png)

## Pausing everything

At the top of the screen, **Pause all notifications from this site** has two boxes:

- **Pause notifications on this site**: nothing new appears in your notifications, whatever is ticked below.
- **Pause notification emails**: no notification emails, including BuddyPress's own. Emails about your account, such as a password reset or the activation email, still come.

![The pause box with Pause notification emails ticked and Pause notifications on this site unticked](images/notification-preferences-pause.png)

Untick the box and save to get notifications again. Notifications that arrived while paused are not delivered later.

## Notifications the site has set for you

A site owner can decide a notification for everyone. Its boxes are then greyed out, with **Set by the site: you cannot change this one.** under its name.

![The Reactions row with greyed-out boxes and the line Set by the site: you cannot change this one.](images/notification-preferences-locked.png)

## Repeated notifications

When several members do the same thing, such as three members following you, your unread notifications show one line for them: "Ann, Ben and Cyd started following you", or "Ann, Ben and 3 others ..." when there are more. Each one is still counted, and once read they show one by one under **Read**.

![The unread Notifications screen with one line: Dave Diaz, Carol Clark and Bob Brown started following you](images/notification-preferences-grouped.png)

## For site owners: defaults and locks

Under **Settings > Buddy Extras > Notification Preferences** a table lists every notification of the switched-on features and of BuddyPress, with three boxes:

- **On this site** and **Email**: what members get until they choose otherwise. A member's own choice wins, unless the notification is locked.
- **Locked**: members may not change the notification. Everyone gets what you ticked, and the member's boxes are greyed out.

Select **Save changes**. A member who never changed a notification follows your default, also when you change it later.

![The Notification Preferences page of the settings with On this site, Email and Locked for every notification, the reactions row locked](images/settings-notification-preferences.png)

## Switching it off

Switching the module off removes the **Notifications** screen. Every choice is kept. Members' choices for the Buddy Extras notifications still apply, and their email choices are back on **Settings > Email**. Your defaults and locks, the pauses and the choices for BuddyPress's own notifications apply again when the module is switched back on.

Under **Tools > Export Personal Data** a member's choices are exported as **Notification preferences**; **Tools > Erase Personal Data** removes them.
