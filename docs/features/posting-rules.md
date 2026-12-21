# Posting Rules (`includes/posting-rules/`)

> **Moved.** This module is in Buddy Extras Pro (`totallywp/buddy-extras-pro`) since the split ([`../pro.md`](../pro.md)), and
> its notes are kept up there. This copy is not.

Developer notes (roadmap `MOD-11`, `MOD-12`, `MOD-13`). Three tools on one settings
page, each with its own switch, all off: limits for new members, limits on fast
posting, and approval before posts appear. Module id `posting_rules`, group Safety,
off by default, experimental, since 1.7.0. The limits come first here, then
"Approval", which also works while the module is off for what already waits. The
user guide page is [`../user-guide/posting-rules.md`](../user-guide/posting-rules.md).

## Files

| File | What |
| --- | --- |
| `module.php` | Registration and settings. |
| `posting-rules-functions.php` | Loaded whenever BuddyPress is: who is new, which limits hold, links and mentions, counting. |
| `posting-rules-text.php` | Loaded whenever BuddyPress is: every sentence a member reads, and the dates in them. |
| `posting-rules-settings.php` | The page, its two previews, the AJAX answer that refreshes them. |
| `posting-rules-answers.php` | Only while active: `buddy_extras_posting_rules_setup()` adds the hooks of the limits that are on; how a refusal is told. |
| `posting-rules-posts.php` | Only while active: posts, replies, edits, photos, GIFs, the line under the form. |
| `posting-rules-contact.php` | Only while active: friend requests, messages, groups, invitations. |
| `approval.php` | Loaded whenever BuddyPress is, also while the module is off: whose posts wait, holding at save, what cannot be done to what waits. |
| `approval-release.php` | As above: the queue, approving, refusing, the cleanup, telling the moderators. |
| `approval-front.php` | Loaded whenever BuddyPress is: marks and lines under what waits, which buttons stay. |
| `approval-decide.php` | As above: Approve and Refuse on the site, the refuse page, the link and the state on a profile. |
| `approval-tell.php` | As above: the author's notifications and the refusal email. |
| `approval-personal-data.php` | As above: what an export says about a post that waits or was refused, and the eraser of the moderator's line. |
| `approval-queue.php`, `class-buddy-extras-waiting-list-table.php` | In wp-admin: the view Waiting for approval. |
| `approval-record.php` | In wp-admin: the switch and Trust now on a record, the lists of Members, words in the Log, BuddyPress's Activity screen. |
| `assets/{css,js}/approval.*` | On BuddyPress screens while something can wait. |
| `assets/css/approval-admin.css` | On the Moderation page. |
| `assets/{css,js}/posting-rules.*` | On BuddyPress screens, for members a limit can hold for. |
| `assets/{css,js}/admin-posting-rules.*` | On the settings page. |
| `tests/integration/features/test-posting-rules.php` | Edges, REST, sentences, "off adds nothing". |
| `tests/e2e/specs/feature-posting-rules.spec.js` | The screens, desktop and phone. |
| `tests/integration/features/test-approval.php` | Approval: every viewer x every surface while something waits and again after it was approved, then everything below. |
| `tests/e2e/specs/feature-approval.spec.js` | The same on real pages, with Post Audience off. |
| `tests/integration/features/test-approval-ui.php`, `tests/e2e/specs/feature-approval-ui.spec.js` | What people see of approval. |

## Settings

| Key | Default | |
| --- | --- | --- |
| `approval_enabled`, `approval_who` (`nobody`, `new`, `roles`, `everyone`), `approval_roles` (comma-separated), `approval_replies`, `approval_hold_keywords`, `approval_notify` | off, `nobody`, none, on, off, on | See "Approval". |
| `new_members_enabled`, `new_member_days` | off, 7 | 0 days: nobody is new. |
| `new_member_no_links`, `_no_photos` (and GIFs), `_no_mentions`, `_no_messages`, `_no_groups` | off | |
| `new_member_requests` | 0 | Friend requests a day, 0 = no limit. The page sends `[on]` and `[number]`. |
| `fast_posting_enabled` | off | |
| `limit_posts_10min`, `limit_posts_day`, `limit_replies_minute`, `limit_requests_day`, `limit_messages_hour`, `limit_invites_day` | 5, 50, 6, 20, 20, 20 | 0 = no limit. |

Stored besides, for the limits: option `buddy_extras_posting_rules_since`; user meta
`buddy_extras_trusted` and `buddy_extras_request_times`. What approval stores is under
"How it is kept".

## Who is new

```php
buddy_extras_is_new_member( $user_id = null );         // bool
buddy_extras_new_member_until( $user_id );              // unix time, 0 = not new
buddy_extras_trust_member( $user_id, $by = null );      // true or WP_Error
```

New is a member in the first `new_member_days` days after registration, to the
second, while a rule for new members is on: `new_members_enabled`, or approval
with `approval_who` = `new`. The option `buddy_extras_posting_rules_since` is
set by the first save that switches such a rule on, and never moved; who
registered before it is never new. Nor are trusted members, moderators and
administrators. Asking costs no query.

`buddy_extras_trust_member()` writes the line "trusted" in the moderation log.
Trusting twice writes one; a member who is not new gives
`buddy_extras_trust_not_new`. The limits themselves write nothing in the log.

## When a limit holds

`buddy_extras_posting_rules_apply( $user_id )`: not for moderators, cron,
WP-CLI or imports. Filter of the same name ( `$apply`, `$user_id` ). The save
hooks also pass everything the current user does to somebody else's content.

A limit counts only where the site has the thing: no plugin that runs Photos, no word of
photos (`buddy_extras_posting_rules_new_member_limits()`).

**A link** is what BuddyPress shows as one: an `<a>` or an address
`make_clickable()` links (`https://…`, `www.…`). Not: `example.com` alone, an
email address, an @mention, a #tag, a link to this site (same host and port,
`www.` ignored). An address with a user name or a backslash before the host
counts as foreign. **A mention** is an @name of another member that exists.
The @name the Wall puts before a post on somebody's profile is not counted.

**An edit** is refused only for links and mentions that were not there before.

**A day** is the calendar day of the site, so "tomorrow" is true. Minutes and
hours are rolling. Shares count as posts. Friend requests that were taken back
count, which is why they have a list of their own. Both limits on requests on:
the lower one.

## Hooks, and why there

Each is added only while its limit is on. Every way in is checked before
BuddyPress does anything, in the caller's format, so the packs keep the text in
the form; then once more where BuddyPress saves.

| Hook | Why |
| --- | --- |
| `wp_ajax_post_update`, `wp_ajax_new_activity_comment` at -1 | Before Polls (0) and Buddy Media's photos (1) prepare anything. |
| `bp_activity_post_update_content`, `bp_activity_post_comment_content` at 0 | The forms without JavaScript: a notice after a redirect. |
| `bp_rest_activity_create_item_permissions_check`, `…_update_…` | REST: 403 with the sentence. |
| `bp_activity_before_save` at 0 | Last line. Before BuddyPress turns mentions into links (10), which would make every mention a link. |
| `buddy_extras_edit_activity_prepare` at 1 | The edit box. |
| `buddy_media_photos_user_can_upload`, `wp_ajax_buddy_extras_photo_upload` at 1 | Buddy Media's (2.0.0): no photo tool anywhere; an upload sent anyway is refused before it is stored. |
| `bp_init` at 20 | Takes the GIF tool out of the form; the line "Photos and GIFs: from …" is a composer tool, `posting_rules_media`. |
| `bp_after_activity_post_form` at 20 | "You are new here. Until …". |
| `wp_ajax_addremove_friend`, `wp_ajax_friends_add_friend`, `bp_actions` at 0, REST at 9 | Friend requests, just before Member Privacy. |
| `friends_friendship_requested` at 0 and 5 | `friends_add_friend()` cannot be refused: a request by other code is taken back before anybody is told (10). At 5 it is counted. |
| `bp_messages_recipients` at 9, `bp_actions` at 3, REST at 9, `messages_message_before_save` at 4, `buddy_extras_member_can_be_messaged` | Messages to strangers and too many messages. Own hooks, because Member Privacy can be off. Replies in a conversation that exists go through. |
| `bp_user_can_create_groups`, `bp_actions` at 1, REST | No Create a Group; the address goes to the groups list with our sentence. |
| `wp_ajax_groups_send_group_invites`, `bp_before_group_send_invites_list`, REST, `bp_after_add_invitation_parse_args` | Invitations: Nouveau all or none; Legacy makes one per tick. |

`assets/js/posting-rules.js` does two things the packs do not: a second refusal
in a reply form replaces the first, and a refused friend request is told under
the row of buttons. Nouveau shows nothing there on a profile by itself.

## Cannot be closed

- Two requests in the same instant can both pass a fast limit.
- Without JavaScript the sentence shows after the reload and the text is lost.
- `example.com` as plain text: it is no link when shown either.
- Friends-only holds for new conversations; a stranger who writes first gets
  an answer.
- Forum topics and replies and comments on blog posts are not limited, apart
  from a comment that BuddyPress also stores as a reply.
- Legacy's invitation list ticks a member over the limit until it reloads; the
  invitation is not made and the sentence is above the list.

## Approval

A post or reply that waits for a moderator is seen by its author and by
moderators (`bp_moderate` or `buddy_extras_moderate`), by nobody else and
nowhere, and nobody is told that it exists.

Who may not see it and tries something with its number (reply, like, share, save,
pin, report, edit, REST) gets the very answer of a number that does not exist;
`test-approval.php` compares the two. A new action has to keep to that: ask
`buddy_extras_activity_waiting_refusal()` for the sentence, and when it is '' answer
as for something missing.

### How it is kept

- `privacy = 'waiting'` in BuddyPress's activity table, with
  `hide_sitewide = 1`. No level: it is never offered or accepted as a choice,
  and `buddy_extras_get_activity_audience()` answers `onlyme`. The rule lives in
  the core layer (`docs/foundation/visibility.md`), which is active as soon as
  approval is on and for as long as something waits, whatever is switched off
  (approval, Posting Rules, Post Audience, Reporting and Moderation).
- Activity meta `buddy_extras_waiting`: `audience` (the level it gets),
  `written` (time), `why` (`member`, `new`, `role`, `everyone`, `keywords`),
  `hidden` (was `hide_sitewide` anyway), `edited` (time), `poll` (open for a
  number of days, not until a date).
- Activity meta `buddy_extras_refused`: `reason`, `message`, `by`, `time`. The row
  stays `waiting`; having this meta is what takes it out of the queue.
- Activity meta `buddy_extras_held_why`: why it was held, for the Log. It stays when
  the rest of what is kept about the waiting goes with the decision.
- Activity meta `buddy_extras_written`: when an approved post was written. Its
  date is the moment of approval; the limits on fast posting count this one.
- User meta `buddy_extras_needs_approval`: a moderator put the member on approval.
- Option `buddy_extras_waiting_told`: when the moderators were last told.

### Whose posts wait

With approval on (it needs Reporting and Moderation too: without it nobody
could approve): members a moderator put on approval, and those of
`approval_who`. Never moderators and administrators, never what WP-CLI, cron or
an import makes (`buddy_extras_posting_rules_apply()`), nor what a moderator
makes for a member. `activity_update` always, `activity_comment` with
`approval_replies`; the copy of a blog comment does not (it is public already).
With `approval_hold_keywords` also what WordPress's Comment Moderation list
would stop, for every member; the Disallowed list stays a refusal. Spam is
spam and does not wait.

### Functions

```php
buddy_extras_posting_rules_approval_ready();               // the database can keep what waits
buddy_extras_activity_is_waiting( $activity );             // the question to ask; also true when refused
buddy_extras_member_needs_approval( $user_id = null );
buddy_extras_set_member_approval( $user_id, $on, $by );    // true or WP_Error; logs approval_on / approval_off
buddy_extras_approve_activity( $id, $by = null );          // true or WP_Error; logs post_approved
buddy_extras_approve_activities( $ids, $by = null );       // id => answer; every post tells its own mentions
buddy_extras_refuse_activity( $id, array( 'reason' => '…', 'message' => '', 'by' => null ) ); // logs post_refused
buddy_extras_waiting_count();                              // cached
buddy_extras_waiting_query( array( 'page' => 1, 'per_page' => 20, 'user_id' => 0 ) );  // items (with `waiting`), total
buddy_extras_refused_query( $user_id, $args );             // a member's own, items also with `refused`
buddy_extras_waiting_details( $id );
buddy_extras_refused_details( $id );                       // null when not refused
```

Approving and refusing check that `$by` is a moderator, not a nonce: that is for
the caller. The lists do not check the viewer. The second of two decisions gets
the error `buddy_extras_approval_decided`. A reply cannot be approved before its
post, and gets the audience its post has now.

### Actions

| Action | When |
| --- | --- |
| `buddy_extras_post_held( $activity_id, $why )` | A post or reply was saved and waits. `$why` is one of the five of `buddy_extras_waiting`. |
| `buddy_extras_post_approved( $activity_id, $by )` | It was approved: the row is visible for its audience by then, and the members BuddyPress tells about it were told. `$by` is the moderator's id, 0 for code that acts for nobody. |
| `buddy_extras_post_refused( $activity_id, $args )` | It was refused. `$args`: `reason`, `message`, `by`. |

**Other plugins rely on `buddy_extras_post_approved`**: one that runs Photos elsewhere
tells the tagged members from it. Its name, its two arguments and its moment (after
the row is visible) do not change. `approval-tell.php` tells the author on the last
two, so a second notification from there would be one too many.

### Hooks, and why there

| Hook | Why |
| --- | --- |
| `bp_activity_before_save` 1 | No reply to what waits; no share by a member on approval. |
| `bp_activity_before_save` 1 and 3, `bp_bypass_check_for_moderation` | Around BuddyPress's keyword check (2): notes what it would stop. |
| `bp_activity_before_save` 92 | Holding, whatever form, pack or API it came from. After Akismet (4), mentions (10) and the audience (90), whose choice is kept; before mentions are sent. The row is written as spam, so nothing finds it in between. |
| `bp_activity_after_save` 0 | One statement makes it wait and takes the spam mark off. Before everything else that reads the new row. |
| `bp_activity_comment_posted` 0 | Takes out the reply notice and the copy to the blog's comments (both at 10) for this reply, and puts them back. |
| `buddy_extras_poll_created` | Whether the poll's end moves along. |
| `bp_rest_activity_{create,update,update_favorite}_…_permissions_check` 30 | REST answers 403 with the sentence. Creating other activity types is refused to members on approval: it would go around the holding. |
| `update_user_metadata` 99, `update_activity_metadata` | BuddyPress's favorites have no hook to refuse them. |
| `buddy_extras_content_relation_allowed`, `…_sharing_cannot_share`, `…_bookmarks_can_save`, `…_pinned_posts_can_pin`, `…_edit_activity_user_can`, `…_moderation_cannot_report` | The other things that could be done to it. Only its author edits it, not after it was refused. A member on approval cannot edit what is visible. |
| `bp_activity_after_delete` | The number in the queue. |
| `buddy_extras_log_cleanup` (daily) | Deletes what was refused 30 days ago, through BuddyPress. |

Approving is one `UPDATE … WHERE privacy = 'waiting'`, then, once each and as from
the author: the poll's end, latest update, the group's last activity, photo
tags, mentions, who is answered, and last the blog's comments (BuddyPress saves
the reply again there and switches mention notices off for the request; they are
put back).

`posts_waiting` (a notification and an email) goes to every moderator when the
queue stops being empty, then at most once an hour, with `approval_notify`.

### What people see

`buddy_extras_approval_state( $id )` answers `waiting`, `refused` or ''. The mark
goes after the time, through `bp_get_activity_action` for a post; a reply has no
filter there in Legacy, so its mark is put in by the one translated sentence of
the reply's line, for that reply only. The lines stand under the text: where it
is, why it was refused, and until when it is kept.

Every button of `buddy_extras_register_entry_action()` is hidden on what waits,
except the ids in the filter `buddy_extras_waiting_entry_actions` (`edit`,
`approve`, `refuse`; `edit` on a post only). BuddyPress's own buttons go through
`bp_activity_can_comment` and the packs' lists of buttons.

Nothing filters `bp_get_activity_delete_link` in Nouveau: any filter there makes
the pack print PHP warnings.

On the site, what somebody else wrote and was refused leaves a moderator's
lists. Its own address still answers them.

| Request | What |
| --- | --- |
| `wp_ajax_buddy_extras_decide` | `id`, `decide` (`approve`, `refuse`), `reason`, `message`, `nonce`. |
| `admin_post_buddy_extras_approve`, `admin_post_buddy_extras_refuse` | The same without JavaScript. |
| `?buddy_extras_refuse=ID&redirect_to=` | The form on a page of its own. |
| Moderation, `view=waiting` | `decide` (`approve`, `refuse`, `bulk`), `items[]`, `reason`, `message`, `_wpnonce`. |

All are refused to a suspended member by the gate, and ask for
`buddy_extras_moderate`.

The author is told by `post_approved` (notification) and `post_refused`
(notification and the email type `buddy-extras-post-refused`). Members can
switch both off; what was decided also stands at the post. They are sent by
nobody, so a member who blocked the moderator is told too.

### Personal data

- **Export**: BuddyPress exports the member's activity; what waits or was refused gets
  its State, Reason and Message there (`bp_activity_personal_data_export_item_data`).
  Never who decided. The export is an administrator's AJAX request, where a
  moderator's lists leave out what others wrote and was refused, so
  `buddy_extras_approval_judge_reads()` is false there.
- **Erasure**: the eraser `buddy-extras-approval` blanks the moderator's line and keeps
  the post and the reason. The text of a post belongs to BuddyPress.
- **Uninstalling** with "delete" ticked takes the options and user meta. What waits or
  was refused stays as it is in BuddyPress's table (`waiting`, `hide_sitewide = 1`, its
  meta): out of the streams, but BuddyPress alone shows it to who has the address.

### Cannot be closed

- A plugin that sends a new post elsewhere on `bp_activity_posted_update` or
  `bp_activity_after_save` (a chat, a newsletter) does so when it is written.
- A photo's file can be opened by who has its address, as everywhere.
- The group a waiting post was written in shows as active at that moment.
- A community moderator who is not in a private group reads its waiting posts in
  the queue only: BuddyPress refuses the post's own page.
- BuddyPress's REST API writes PHP warnings about an item it does not find. A
  waiting item is "not found" for others, so it does here as for any other number.
- Friends can be tagged in a photo only after its post was approved: before that
  they could not see it.
- Forum topics and replies and blog comments are not covered.
