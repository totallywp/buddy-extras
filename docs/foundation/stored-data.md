# Shared layer: stored data (`includes/core/stored-data/`)

What the modules of Buddy Extras Pro stored about members stays on a site that has Pro no
more ([`../pro.md`](../pro.md)). A member's export and erasure, and what goes with a deleted
post or account, must be right then too. So Buddy Extras does this **with and without Pro**,
and Pro does nothing of it. One place, so nothing is exported twice and nothing is missed on
the day Pro is switched off. `load.php` loads it on `bp_include` (6), whatever is on.

It only handles what is there. Nothing here reports, shares, votes or approves, and members
see nothing of it. `composer no-pro` guards that Pro's own code stays out.

## Who handles what

| Stored by Pro | Export (heading) | Erasure | A deleted account |
| --- | --- | --- | --- |
| Reports a member sent | Reports: what was reported, reason, note, date | Name and note leave the report; the report stays for the moderators | Their reports go |
| Reports about a member's things | Not exported: they are what somebody else wrote | Nothing | Open ones are closed, because the thing is gone |
| Shares | Activity data (BuddyPress), with the address of the shared post | Removed; the count of the shared post follows | Go with the account's posts; the count follows |
| Polls and GIFs | Activity data: the options, the address of the GIF | Stay with the post, as BuddyPress does with posts | Go with the post |
| Poll votes | Poll votes: the post, what was chosen, the date | Removed | Go |
| Posts that wait or were refused | Activity data: State, Reason, Message | The moderator's message is blanked. The post stays, and stays hidden | Go |
| Hashtags | In the text of the post | Go with a removed share | The index rows go with the posts |
| Warnings, suspensions | Warnings and suspensions | Name and message go; one that still runs stays until it ends ([`safety.md`](safety.md)) | Name and message go |
| The log | Not exported: it is the moderators' record | The member's name leaves it | The member's name leaves it |
| Points (3.1.0) | Points: each change (points, what for, note, date) and the total | The member's rows and totals go; their id leaves the rows of others (a like they gave) | The same |
| Access to paid groups | Paid groups: the group, how they joined, whether they still have access, until when, since when | The lines go; the group membership is BuddyPress's and stays | Their lines go; a deleted group takes its lines too |

- Votes are removed and listed by the relations layer ([`relations.md`](relations.md)); this
  layer only puts the words of the option in the place of its id
  (`buddy_extras_relations_export_item`).
- Warnings, suspensions and the log are the safety layer's.
- Nothing here says which moderator decided.
- Posting Rules' user meta (trusted, needs approval, the times of the last requests) goes
  with the account. It is not exported: it is a setting of the moderators, not data of the
  member.

## Files

`reports.php` works on the table `{bp prefix}buddy_extras_reports`, and does nothing on a
site without the option `buddy_extras_moderation_schema`; the hashtag rows in `posts.php` ask
`buddy_extras_hashtags_schema` in the same way, and `paid-groups.php` (table
`{bp prefix}buddy_extras_paid_members`) asks `buddy_extras_paid_groups_schema`. So a site that
never had Pro gets no query.

- Exporters: `buddy-extras-moderation`, `buddy-extras-points` (`points.php`, the ledger
  `{bp prefix}buddy_extras_points`, only with the option `buddy_extras_points_schema`) and
  `buddy-extras-paid-groups`. The rest is added to BuddyPress's own activity export
  (`bp_activity_personal_data_export_item_data`, 20).
- Erasers: `buddy-extras-moderation`, `buddy-extras-approval`, `buddy-extras-sharing`,
  `buddy-extras-points`, `buddy-extras-paid-groups`. The
  keys are those these modules had, so a Pro of the same names would replace them, never
  double them.
- Notifications of events that only Pro registers are deleted with
  `buddy_extras_stored_notifications_delete()`.
- `buddy_extras_share_count` follows every share that is saved or deleted
  (`buddy_extras_stored_posts_count_shares()`), so it is right when Pro comes back.

## Hooks

- f `buddy_extras_stored_reports_thing( $thing, $type, $object_id )`: the name and address
  of a reported thing of another type than post, reply, member, group or blog post. Pro
  answers it for the types other plugins add to its reports.
- `buddy_extras_moderation_thing_gone( $type, $object_id )`, a function: a plugin that added
  a reportable type calls it when it deletes such a thing, and the open reports about it are
  closed. Buddy Media does for its files.
- a `buddy_extras_moderation_thing_gone( $type, $object_id, $ids )`: a reported thing was
  deleted and its open reports are closed. Pro's event of the same name, fired here now.

## What Pro still does itself

Deleting refused posts after 30 days and clearing old lines of the log. Without Pro both
wait: switching Pro off deletes nothing.

## A new module of Pro that stores something about members

Its handling goes here, in this repository, with the module: the export, the erasure, the
deleted account and the deleted post. Add its data to
`tests/integration/core/test-stored-data.php`, which makes the same data in three states
(without Pro; Pro with its modules off; with them on), runs every exporter and eraser of the
site, and counts that each text is exported exactly once.
