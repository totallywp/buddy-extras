# Reporting and Moderation

> **Important:** This feature is part of the add-on Buddy Extras Pro, not of Buddy Extras itself. See [Buddy Extras Pro](pro.md).

Members can report a post, a reply, a member, a group or a forum post they think breaks the rules. Moderators see every report on one page in the dashboard, and can warn or suspend a member. The first part of this page is for members, the rest for moderators and the site owner.

> **Note:** Reporting and Moderation is experimental and off by default. Switch it on under **Settings > Buddy Extras > Features**.

## Reporting something

When the module is on, logged-in members see a **Report** button:

- under posts and replies in the activity stream;
- in a member's profile header, next to the other buttons;
- in a group's header;
- among the links of forum topics and replies, when bbPress is active.

![A post in the activity stream with the Report button next to Like and Comment](images/moderation-report-button.png)

In a member's profile header, **Report** sits with the other buttons:

![A member's profile header with Report next to Mute and Block](images/moderation-report-member.png)

On a group, it sits next to **Join Group**:

![A group's header with Report next to Join Group](images/moderation-report-group.png)

Clicking **Report** opens a small window. Choose a reason, add a note for the moderators if you like (up to 500 characters), and press **Send report**. The window confirms that the report was sent, and the button then says **Reported**.

![The Report this post window with Spam chosen and a note for the moderators](images/moderation-report-dialog.png)

After sending, the window thanks you:

![The window after sending: Thanks for your report. The moderators will review it.](images/moderation-report-sent.png)

- You cannot report your own posts, your own profile, or things you cannot see.
- You can report each thing once. Reporting it again opens the window with the reason and note you sent, and sending changes your earlier report.
- The member you reported is not told who reported them.
- When a moderator has handled your report, you get a notification: "Thanks, we reviewed your report." It does not say what was done.

Opening the window again on something you reported says so, with your earlier choice filled in:

![The window opened again on a post already reported: You already reported this. Sending again updates your report., with Spam and the earlier note filled in](images/moderation-report-again.png)

The "reviewed" notification is on your **Notifications** tab:

![A member's Notifications screen with the line Thanks, we reviewed your report.](images/moderation-notification-reporter.png)

With BuddyPress's default look (the Nouveau template pack) the window is the same, in the theme's style:

![The Report this post window in the Nouveau template pack, with Spam chosen and a note](images/moderation-nouveau.png)

Without JavaScript, **Report** opens a simple page with the same form, and you go back to where you were after sending it.

## The Moderation page

Moderators work under **Settings > Moderation**. The number in the menu is what waits for a decision: reported things, and posts that wait for approval.

The page has up to four tabs:

| Tab | What it shows |
| --- | --- |
| **Reports** | What members reported, see [Reports](#reports) |
| **Waiting for approval** | Posts and replies a moderator has to approve first. It is there while [Posting Rules](posting-rules.md) is on, or while something still waits |
| **Members** | The members with a record, see [A member's record](#a-members-record) |
| **Log** | What moderators did and when, see [The log](#the-log) |

## Reports

**Reports** has one line per reported thing, however many members reported it, with:

- what it is (post, reply, member, group, forum topic or reply) and a short excerpt;
- its author;
- the number of reports and their reasons;
- the date of the newest report.

![The Moderation page with its tabs, and four reported things under Reports: a member, a group, a reply, and a post with four reports](images/moderation-queue.png)

Use **Open**, **Resolved** and **Dismissed** at the top to see the reports in each state, the type list to show one kind of thing, and **Search by author** to find the things a member wrote.

Click a line (or **Review**) to see every report on it: who reported it, the reason, the note and the date, and a link to the thing on the site. A thing deleted since then shows as deleted. Under **Actions**, one line says what is known about the member who wrote it, for example "1 warning, 4 reports in the last 30 days", with the link **See the record**.

![A reported post opened from the list: the post, its reports with reasons and notes, what is known about its author, and the moderator's actions](images/moderation-review.png)

### What you can do with a report

- **Dismiss (nothing wrong):** closes the reports without doing anything.
- **Resolve:** closes the reports, for example after you dealt with the member another way. You can add a note for the record; reporters do not see it.
- For posts and replies: **Delete and resolve**, or **Mark as spam and resolve** (BuddyPress's own spam).
- For forum topics and replies: **Move to Trash and resolve**, or **Mark as spam and resolve** (bbPress's own actions).
- For members and groups: links to WordPress's and BuddyPress's own screens (edit the member, mark them as a spammer, edit or delete the group). Resolve the reports afterwards.
- Under **About the author**, warn or suspend the member who wrote it, see [Warn a member](#warn-a-member) and [Suspend a member](#suspend-a-member).

Select several lines in the list to dismiss or resolve them at once.

Every action is recorded on the reports: who did it, what, and when. Each reporter gets one "reviewed" notification. When a post is deleted some other way, its open reports are closed by themselves.

Moderators get a notification, and an email, when something is reported that had no open report. Each moderator can switch the email off under their profile's **Settings > Email**.

![A moderator's Notifications screen with one New report to review line per reported thing](images/moderation-notification-moderator.png)

## A member's record

**Members** lists everybody with a warning, a suspension, a report or posts on approval, and who is new. The search finds every member by name. Select a name to open the member's record.

The record shows what holds for the member now, such as "Suspended until Thursday 24 December 2026, 10:49." or "Posts need approval since 16 December 2026.", and under that the **History**: every warning, suspension, report and approval, the newest first, with who did it and the note for moderators.

Moderators also reach a record from a report, and from the member's profile on the site with the link **Moderation record**. Only moderators see a record.

![The record of a member with the form to suspend them open: the reason, the message, for how long, and what the member will see](images/moderation-record-suspend.png)

The buttons on a record:

- **Warn…** and **Suspend…**;
- **Lift the suspension**, while one runs;
- the switch **Posts need approval**: from then on the member's posts wait for a moderator ([Posting Rules](posting-rules.md#approval-before-posts-appear));
- **Trust now**, for a new member: ends the limits for new members for this member today ([Posting Rules](posting-rules.md#limits-for-new-members)).

## Warn a member

A warning tells a member what is wrong and takes nothing away. They can go on as usual.

1. Open the member's record, or a report about something they wrote, and select **Warn…**.
2. Choose a **Reason**. The list is the same as the one members choose from when they report.
3. Write your message, up to 500 characters. The member reads it: say what happened and what you expect.
4. Under **About** you can choose the post or the profile the warning is about.
5. From a report, **Also resolve these reports** closes the open reports at the same time. The note for the record is only for moderators.
6. Check the preview, **What … will see**, and select **Send the warning**.

The member gets a notice at the top of every page until they press **I understand**, with a notification and an email. Their record shows whether they pressed it. Other members see nothing of it.

## Suspend a member

A suspended member can read but not take part. Use it when a warning did not help, or when something has to stop now.

1. Open the member's record, or a report, and select **Suspend…**.
2. Choose a **Reason**.
3. Choose for how long: 1, 3, 7 or 30 days, **Until a date**, or **Until I lift it**. The site owner sets the longest time a moderator may choose, 30 days at the start. Longer than that, and **Until I lift it**, is then only for administrators.
4. Write your message, and choose what it is **About** if you like.
5. Check the preview, **What … will see**, and confirm with the button **Suspend …**.

If the member is the only admin of a group, the form says so: nobody handles that group's requests while they are suspended.

| A suspended member can still | A suspended member cannot |
| --- | --- |
| Log in and read everything they could read before | Post, reply, like or react, vote or share |
| Delete their own posts and replies | Edit posts, upload photos, save or pin posts |
| Report, block and mute | Send messages or friend requests, or follow |
| Leave a group or end a friendship | Join or create groups, or invite others |
| Read and delete their messages and notifications | Post in the forums or comment on blog posts |
| Change their account settings, or delete their account | Change their profile, its picture or cover image |

Other members see nothing special on the profile of a suspended member, and the old posts stay. What the member reads is on [Warnings and suspensions](warnings-and-suspensions.md).

### How a suspension ends

- **By itself** on the day you chose. The member gets a notification, and the log says "Suspension ended".
- **When a moderator lifts it** with **Lift the suspension** on the record. The member gets a notification and an email.

A member can have one suspension at a time. To change one, lift it and give a new one.

### Who can be warned and suspended

- Nobody can warn or suspend an administrator, or themselves.
- Only an administrator can warn or suspend a moderator.
- A suspended member who becomes a moderator is no longer held by the suspension.

> **Important:** A suspension keeps running when you switch Reporting and Moderation off. The **Features** page then says how many members are suspended. An administrator can lift a suspension on the member's page under **Users** in the dashboard.

## The log

**Log** shows every action of a moderator, every post a rule held, and every suspension that ended by itself: when, who, what, the member, what it was about, and the note. "A rule" under **Who** means that the plugin did it, not a person.

You can filter by moderator, action, member and period. **Export as CSV** downloads the lines you see with those filters, for a spreadsheet.

![The Log tab with its filters, Export as CSV and the newest lines: a suspension, a post a rule held, a member put on approval and a warning](images/moderation-log.png)

The log keeps its lines for 12 months, unless the site owner chose otherwise. Older lines are deleted, also from the members' records. Posts that a limit refused are not in the log.

## Settings

Under **Settings > Buddy Extras > Reporting and Moderation**:

- **Reasons:** the reasons members choose from when they report, and moderators when they warn, suspend or refuse. The defaults are Spam, Harassment or bullying, Hate speech, Nudity or sexual content, Violence or threats, False information, and Something else. Change a reason's text in its field, empty a field to remove that reason, or type a new one in an empty field. Reports already sent keep their reason when you change its text. Empty every field to get the defaults back.
- **Community moderators:** the user roles that may work on the Moderation page besides administrators. They can do everything on this page, except what **Who may suspend** keeps for administrators. They delete posts or mark them as spam only where BuddyPress or bbPress already lets them do that; otherwise the page tells them an administrator must do it. They get no other new power in the dashboard.
- **Reports per hour:** how many reports one member can send in an hour (default 10; 0 for no limit). Moderators have no limit.
- **Moderators can warn members** and **Members can be suspended:** the two tools, each with its own switch. Both start off.
- **Who may suspend:** moderators and administrators, or administrators only.
- **The longest a moderator may suspend:** 7 days, 30 days or no limit.
- **A line under every warning and suspension:** for example how to reach the moderators. The member reads it on the site and in the email.
- **Keep the log for:** 12 months, 24 months or forever.

Select **Save changes** at the bottom of the page to keep your changes.

![The lower half of the Reporting and Moderation page: warnings and suspensions with their switches, who may suspend, the longest time, the line for the member, and how long the log is kept](images/settings-moderation.png)

## Your data

- **Tools > Export Personal Data** includes the reports a member sent (what they reported, the reason, the note and the date) and the warnings and suspensions they got (the date, the reason, the message and the end). Reports about a member, the moderators' notes and the names of moderators are not part of it.
- **Tools > Erase Personal Data** removes the member's name and notes from the reports they sent, and their name and the moderators' messages from their warnings and suspensions. The lines themselves stay, without a name. A suspension that still runs is kept, because erasing it would lift it.
- When a member is deleted, the reports they sent are deleted too. Reports about them stay, with the member shown as deleted.
- Switching the module off keeps everything. Deleting the plugin with **Delete these settings** ticked removes the reports, warnings, suspensions and the log, so a suspended member can take part again. See [Uninstalling, your data and privacy requests](uninstalling-and-data.md).

## Related

- [Warnings and suspensions](warnings-and-suspensions.md)
- [Posting Rules](posting-rules.md)
- [Block and Mute](block-and-mute.md)
