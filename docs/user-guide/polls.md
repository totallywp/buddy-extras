# Polls

> **Important:** This feature is part of the add-on Buddy Extras Pro, not of Buddy Extras itself. See [Buddy Extras Pro](pro.md).

With **Polls** switched on, members add a poll to a post. Members who can see the post vote in it, and everyone who can see it sees how many votes each option has.

> **Note:** Polls is marked **Experimental**. It is off until a site owner switches it on under **Settings > Buddy Extras > Features**.

## Adding a poll to a post

If you do not see **Add a poll**, the site owner may have kept making polls for some [user roles](who-can-use-what.md). You can still vote.

1. Write your question in the post form, as the text of your post. A poll needs text: it is the question.
2. Select the **Add a poll** button (a bar chart icon) in the form's toolbar.
3. Fill in the options. A poll starts with two; **Add an option** adds more, up to the site's maximum (10 unless the site owner chose fewer). The **×** next to an option removes it.
4. Choose how the poll works:
   - **Members can choose several options**: members may tick more than one option. Off, each member chooses one.
   - **Closes**: **In 1 day**, **In 3 days**, **In 1 week**, **In 2 weeks**, **Never** (the default) or **On a day I choose**, which shows a date field. The poll closes at the end of that day.
   - **Show the results before members vote**: off by default, so members see the results only once they have voted or the poll has closed. The author of the poll always sees them.
5. Post your update as usual.

![The post form with a question, the poll's three options, Members can choose several options ticked and a closing day chosen](images/polls-form.png)

**Remove the poll** empties the poll and closes it, so the post goes without one. The poll works in every post form: the activity page, your profile, a friend's profile (with the **Wall**), and groups. With the plugin Buddy Media, a poll can go together with photos in the same post.

If something is missing (fewer than two options, two options that are the same, a closing day in the past, or no question), the post is not made and the form says what to change.

## Voting

Under the post's text, the options show with round buttons (one choice) or tick boxes (several choices) and a **Vote** button. Voting saves at once, without reloading the page, and the results appear:

- each option's share of the votes as a percentage, and its number of votes;
- a bar per option;
- your own choice marked **Your vote**;
- the total number of votes (for a poll with several choices, also from how many members), and the time left, or **Closed**.

Before you vote, the poll shows only the options:

![A post with a poll of three options, one chosen, a Vote button and the note that the results show once you have voted](images/polls-before-vote.png)

After you vote, the results appear, with your choice marked:

![The same poll after voting: bars and percentages for each option, Your vote next to The Lake District, 4 votes and Closes in 3 days](images/polls-results.png)

With BuddyPress's Nouveau template pack, a poll after voting looks like this:

![A poll after voting with the Nouveau template pack: bars, percentages, Your vote and Change vote](images/polls-nouveau.png)

While the poll is open you can change your vote: choose again and select **Change vote**. A site owner can switch that off; then your first vote counts.

The percentages are whole numbers that add up to 100.

## Who can vote

- Logged-in members who can see the post. A poll in a private or hidden group is only for the group's members.
- Not members who blocked the poll's author or whom the author blocked.
- Visitors who are not logged in see the options, but not the voting buttons, and are asked to log in.

Who voted for what is never shown to other members: they see only the numbers. A site owner can let the author of a poll see who voted for each option (see "Settings"); members are told so above the **Vote** button before they vote.

## Closing a poll

A poll closes by itself at its closing time. Its author can also close it early with the **Close poll** button under the post. Once a poll is closed, nobody can vote and everyone who can see the post sees the results.

![The author's view of an open poll, with Close poll among the buttons under the post](images/polls-close-poll.png)

After closing, the poll shows its final results to everyone who can see the post:

![A closed poll with its results, the member's own vote marked and 5 votes, Closed under it](images/polls-closed.png)

## Editing and deleting

With **Edit Activity** switched on, the author can edit the question (the post's text). The options can be edited too, until the first vote: after that they stay as they are, so nobody's vote changes meaning. A poll cannot lose its question.

![A post with a poll open in the edit box: its question and, under Poll options, the three options to edit](images/polls-edit.png)

Deleting the post deletes the poll and its votes.

## Settings

Under **Settings > Buddy Extras > Polls**:

| Setting | Default | What it does |
| --- | --- | --- |
| **Most options in a poll** | 10 | From 2 to 10. Polls made before a change keep their options. |
| **Members can change their vote** | On | While a poll is open, a member who voted can choose again. |
| **Authors see who voted for what** | Off | The author of a poll sees the names under each option, and members are told so before they vote. |

![The Polls page with Most options in a poll, Members can change their vote and Authors see who voted for what](images/settings-polls.png)

## When Polls is switched off

Posts with a poll show as normal posts, with their text. The polls and their votes are kept, and come back when Polls is switched on again.

## Your data

Votes are part of a member's personal data. **Tools > Export Personal Data** lists them under **Poll votes**, and **Tools > Erase Personal Data** removes them.
