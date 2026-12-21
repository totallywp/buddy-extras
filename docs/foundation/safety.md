# Shared layer: safety (`includes/core/safety/`)

What keeps a community safe whatever is switched on: warnings and suspensions that
run, the moderation log, and posts that wait for a moderator. It is loaded on
`bp_include` (5) whenever BuddyPress is active, also with every module off and
without Buddy Extras Pro.

**Where the line is.** Reporting, the Moderation page, warning and suspending a
member, reading and cleaning the log, making posts wait and refusing them are
Buddy Extras Pro's ([`../pro.md`](../pro.md)). Here is what must go on working
when Pro is switched off, or was never there:

- a suspension keeps holding and ends by itself, the member reads why, and an
  administrator can lift it under Users;
- what waits for approval, or was refused, stays hidden from everyone but its
  author and the moderators, and an administrator can publish everything that
  waits (Tools, "Publish all"; `waiting-publish.php`, which Pro's queue uses to
  approve one post);
- the records of both are exported and erased with a member's personal data: warnings,
  suspensions and the log here, what is kept with a post that waits or was refused in
  [`stored-data.md`](stored-data.md).

Since 4.0.0 nothing here waits for Pro to be used: the code that creates a
warning or a suspension, the switches that allow it, and the queries of the
moderators' screens (`Buddy_Extras_Moderation_Records`) moved to Pro, which
answers the filters `buddy_extras_moderation_can_act`,
`buddy_extras_moderation_log_enabled` and `buddy_extras_approval_enabled`. A Pro
made for `BUDDY_EXTRAS_OPEN_CORE` 1 (3.0.0) is held back
(`buddy_extras_pro_hold_back()`): it still has the approving that is here now.
`load.php` has the table of files.

Without Pro nobody but administrators (`bp_moderate`) is a moderator: the
capability `buddy_extras_moderate`, which gives roles that right, is Pro's.

## Warnings, suspensions and the log

The functions below send nothing themselves: what the member is told hooks their
actions (`tell*.php`, "What the member is told").

### Tables

BuddyPress's prefix, dates in UTC, created at the first write
(`Buddy_Extras_Safety_Schema::ready()`; network option
`buddy_extras_safety_schema`). Uninstalling with "delete" ticked drops them
(`buddy_extras_uninstall_tables()`).

- `buddy_extras_member_actions`: a row per warning or suspension (`user_id`,
  `kind` `warning`|`suspension`, `reason` key, `message` to the member, `note`
  for moderators, `object_type`/`object_id` what it is about, `created_by`,
  `date_created`, `date_end` NULL = no end, `date_lifted`, `lifted_by`,
  `date_seen` = "I understand").
- `buddy_extras_moderation_log`: `actor_id` (0 = a rule), `event`, `user_id`,
  `object_type`, `object_id`, `related_id` (the row of the first table, or the
  first report), `note`, `date_recorded`.

The tables are the record; the state of now is in user meta, which is already
loaded for the current user: `buddy_extras_suspended`
(`array( 'id', 'until' )`, 0 = no end) and `buddy_extras_warning_open` (id of the
oldest unread warning). Read them through the functions: the meta of a
suspension that is over is still there until the first read.

### Functions

| Function | What |
| --- | --- |
| `buddy_extras_is_suspended( $user_id = null )`, `buddy_extras_get_suspension( $user_id = null )` | In effect now; `false` and `null` for moderators and administrators. No query for a member who is not suspended. |
| `buddy_extras_suspension_row( $user_id )` | The running suspension whoever the member is (for a screen that lifts it). |
| `buddy_extras_suspend_member( $user_id, $args )` | **Buddy Extras Pro** (3.1.0; `function_exists()` first). `reason`, `message`, `note`, `until` (Unix time, 0 = no end; required), `object_type`, `object_id`, `by`. Replaces a running one. Row id or `WP_Error` with the sentence for the moderator. |
| `buddy_extras_lift_suspension( $user_id, $by = null )` | |
| `buddy_extras_warn_member( $user_id, $args )`, `buddy_extras_acknowledge_warning( $user_id )` | The first is **Buddy Extras Pro**'s (3.1.0). The second answers the oldest unread one: compare the id the form showed with the meta first. |
| `buddy_extras_moderation_can_act_on( $member_id, $moderator_id = null, $what = 'warn' )` | `warn`, `suspend` or `lift`: `true` or the `WP_Error` to show. Who may act on whom is here; the switches (warnings, suspensions, who may suspend) come from Pro through the filter `buddy_extras_moderation_can_act` (4.0.0). Without Pro only an administrator lifts. |
| `buddy_extras_safety_notice_lines( $row )` | What the member reads about a row of the first table (object or array, also what `buddy_extras_get_suspension()` returns): `title`, `reason`, `message`, `about`, `still`, `contact`, in this order, plain texts (escape them; `message` can have line breaks). A line with nothing to say is not there. The only place for these sentences. |
| `buddy_extras_safety_about_line( $type, $id )` | "About your post of 16 December: “…”", "About your profile", "About your post" when it is deleted. |
| `buddy_extras_moderation_log_enabled()` | The one place that decides; filter `buddy_extras_moderation_log_enabled` (4.0.0). On without Pro (only lifts, ends and published posts are then written); with Pro while warnings, suspensions or Posting Rules are on. |
| `buddy_extras_moderation_log( $event, $args )` | `actor_id`, `user_id`, `object_type`, `object_id`, `related_id`, `note`, `date`. 0 when the log is off or the event unknown. |
| `buddy_extras_moderation_log_query( $args )` | **Buddy Extras Pro** (3.1.0). `event`, `actor_id` (0 = rules; `''` = all), `user_id`, `from`, `to`, `per_page` (0 = all), `page`; returns `items` and `total`. |
| `buddy_extras_moderation_log_csv_rows( $args )` | **Buddy Extras Pro** (3.1.0). A generator, headings first; cells a spreadsheet would run as a formula start with `'`. |
| `buddy_extras_approve_activity( $activity_id, $by = null )` | Approves a post or reply that waits (here since 4.0.0; it was Pro's). Fires `buddy_extras_post_approved`. |
| `buddy_extras_publish_waiting( $by = null, $seconds = 10 )` | Approves everything that waits and was not refused, oldest first, for a few seconds; `published`, `failed`, `left`. "Publish all" on Tools while nothing holds new posts (4.0.0). |

`by` and the moderator: `null` is the current user (nobody when logged out), `0`
is a rule, which may do everything a switch allows.

Events: `warned`, `suspended`, `suspension_lifted`, `suspension_ended`,
`post_approved`, `post_refused`, `approval_on`, `approval_off`, `trusted`,
`reports_resolved`, `reports_dismissed`, `reports_closed`, `post_deleted`,
`post_spammed`, `post_held`. A new one needs its label in
`buddy_extras_moderation_log_events()`, or it is not written.

Actions: `buddy_extras_member_warned` (`$user_id`, `$id`, `$args`),
`buddy_extras_member_suspended` (the same; `$args['replaced']` is the id of the one
it replaced, or 0), `buddy_extras_suspension_lifted` (`$user_id`, `$id`, `$by`),
`buddy_extras_suspension_ended` (`$user_id`, `$id`, `$ended`).

### Decisions of the layer

- **It ends by itself on the first read after the end**, not by cron. Who
  deletes the meta by its value first writes the line (dated at the end) and
  fires the action; a second request at the same moment gets nothing.
- **Replacing** lifts the old row without a "lifted" line or action. When two
  moderators suspend at once, the newest row runs.
- **Moderators and administrators are never suspended in effect**, also when
  they became one later; the row stays and holds again if they stop being one.
- **Cleanup** (Buddy Extras Pro since 3.1.0, by its setting; nothing is deleted without Pro): daily `buddy_extras_log_cleanup`, also while the log is off, at
  most 1,000 lines and rows a run, older than `log_retention`. It keeps the
  lines and the row of a suspension that runs, and unread warnings. A
  suspension's age counts from its end. Deactivation unschedules it.
- **Personal data**: the export has date, reason, message and end, not the
  moderator or the note. Erasing sets the member to 0 and blanks message and
  note, except for a suspension that runs (kept, with a message). A deleted
  account has no such exception. An erased moderator becomes actor 0, so the
  log then says "A rule".

### What a suspension stops

A suspended member reads everything they could read before and takes part in
nothing. Three files, all without effect for anybody else:

| File | What |
| --- | --- |
| `gate.php` | Refuses the request, before the code that would do the work. |
| `gate-writes.php` | Refuses in the functions that write, for what comes another way. Only when the author is the logged-in member, so WP-CLI, cron, imports and a moderator at work on their posts are not stopped. |
| `gate-ui.php`, `assets/css/suspended.css` | Leaves out the buttons and forms, with a line for a form. |

**What can be done** (`buddy_extras_gate_rules()`, one list per kind of request):

- reading: every GET, the lists and "load more", suggestions, who reacted;
- reporting, blocking, muting, removing an own photo tag, "I understand";
- deleting an own post or reply, an own comment over REST, an own topic or
  forum reply into the Trash (where the role may);
- leaving a group, ending a friendship, withdrawing an own request;
- the own mailbox: read, unread, star, delete, leave a conversation;
- notifications, and every Settings screen (email, password, email choices,
  who sees the fields, Privacy, export, deleting the account). Email and
  password also in wp-admin, bbPress and REST; the names and the biography on
  those screens silently stay as they were.

**What is refused**: everything else of BuddyPress, bbPress and this plugin,
so an action that is on no list is refused. Posting, replying, commenting on
blog posts, reacting (also taking a like back), voting, sharing, saving,
pinning, editing, following and unfollowing, messages, friend requests and
the answer to one, joining, creating and managing groups, invitations,
photos and albums, the profile and its pictures, topics, forum replies,
subscriptions.

A request of **another plugin** is never refused: the owner is known by the
prefix of the callback's name or by the plugin folder of its file. A page of
BuddyPress counts as a write when it carries a field or argument with "nonce"
in its name; a tab another plugin added to a profile or group passes.

The answer has the format its caller reads: JSON for this plugin (403,
`data.message`, `data.code` `buddy_extras_suspended`) and Nouveau (200), `-1`
and a notice or plain text for bp-legacy, `bbp_ajax_response()`, a `WP_Error`
`buddy_extras_suspended` (403) for REST, and for a link or form BuddyPress's
notice on the page they came from. It always says
`buddy_extras_suspension_sentence()`.

**For another plugin:**

- *May this member take part?* `buddy_extras_is_suspended( $user_id = null )`;
  it costs no query. The words: `buddy_extras_suspension_sentence()`.
- *Let an action of this plugin, BuddyPress or bbPress through:*

  ```php
  add_filter(
  	'buddy_extras_suspended_allowed_actions',
  	function ( $rules, $kind ) {
  		if ( 'ajax' === $kind ) { // Or 'rest', 'page', 'bbpress'.
  			$rules['my_action'] = true; // Or a callable that looks at the request.
  		}
  		return $rules;
  	},
  	10,
  	2
  );
  ```

- *Keep a button under posts:* `buddy_extras_suspended_entry_actions` (ids).

**A new action in this plugin** fails `tests/integration/core/test-safety-gate.php`
until it is on one of the lists there: decide whether it takes part.

**What cannot be closed**: a plugin that writes with its own queries or a
direct `$wpdb` call; WordPress's own posts, for a member whose role may write
them; `delete()` methods called directly (they only take away); a theme that
prints a button without asking BuddyPress (the button shows, the request is
refused). A form of another plugin with a nonce that posts to a BuddyPress
page itself, such as one in a sidebar, is refused too: it needs an entry
under `page`. In Nouveau a button in a profile's header shows no answer when
it is refused, as with any other error of BuddyPress there; this only meets
somebody whose page was open before the suspension.

### What the member is told

Three files: `tell.php` (notifications and emails), `tell-notice.php` (the
notice and "I understand") and `tell-page.php` (the page of one warning or
suspension). They work with every module off, as the suspension does. The
sentences come from `buddy_extras_safety_notice_lines()`.

| | Notice on every page | Notification | Email |
| --- | --- | --- | --- |
| Warned (`member_warned`) | until "I understand" | yes | `buddy-extras-member-warned` |
| Suspended (`member_suspended`) | while it runs | yes | `buddy-extras-member-suspended` |
| Lifted (`suspension_lifted`) | goes | yes | `buddy-extras-suspension-lifted` |
| Ended by itself (`suspension_ended`) | goes | yes, dated at the end | no |

- **The notice is the delivery**, the rest is extra: without BuddyPress's
  Notifications component there is no notification, email or page, and the
  notice still shows.
- **Nobody sent it** (actor 0), so blocking a moderator does not drop it, and
  the events are `required` (`docs/foundation/notifications.md`), so no
  preference and no pause does.
- **No query for anybody else**: user meta that WordPress has loaded says
  whether there is something (`buddy_extras_safety_has_notice()`). The
  stylesheet and the script load only then.
- **Warnings come one at a time**, the oldest first. The form carries the id of
  the warning it stands under and a nonce for that id: a second press, or an
  old tab, never answers the next warning unread.
- **A suspension folds** to its first sentence from the second page on. The
  cookie `buddy_extras_suspension_seen` holds its id, set by the server, so it
  needs no script and writes nothing to the database. It is a functional
  cookie and only a suspended member gets it.
- **The page** is `{member}/notifications/from-moderators/{id}/`, for that
  member alone. It stays when the notification is deleted, as long as the
  warning is kept. Opening it reads the notification.
- **A suspension that replaces another** deletes the notification of the old
  one, and the old page leads to the new one.

**Where the notice stands**: in Buddy Classic under its header
(`buddy_classic_inside_wrapper`), in a block theme after the header template
part, else at `wp_body_open`; in a theme without that, `wp_footer` prints it and
a script moves it up. A theme can place it itself:

```php
add_theme_support( 'buddy-extras-safety-notice' ); // In after_setup_theme.
do_action( 'buddy_extras_safety_notice' );         // In the template.
```

It is printed once: after the theme's place the automatic ones print nothing.
The theme support keeps the places before the template's empty; a page that has
no such action still gets it at `wp_footer`. Never in wp-admin, AJAX, REST,
feeds or embeds.

**Its look** is each pack's "warning" notice, copied in
`assets/css/safety-notice.css`, because BuddyPress styles its notices inside
its own pages only. A theme changes `.buddy-extras-safety-notice`; the box
around it has `buddy-extras-safety-notices--legacy`, `--nouveau` or `--theme`.

| Function | |
| --- | --- |
| `buddy_extras_safety_has_notice( $user_id = null )` | Whether a member has something to read. |
| `buddy_extras_safety_notices_html( $user_id )` | The notices, `''` for nothing. |
| `buddy_extras_safety_page_url( $user_id, $id )` | The page of a row; `''` without the Notifications component. |

### Without Pro, or with its module off

A suspension keeps running and ending; the export and erasure work. Nobody can
warn or suspend, moderators cannot lift, and nothing is logged unless Posting
Rules is on. An administrator lifts a suspension on the member's page in Users
(`user-screen.php`), and the settings page says how many members are suspended: with
Pro in the row of Reporting and Moderation, without it at the list of Pro's
modules (`includes/pro-modules.php`). The same holds with only "Members can be
suspended" off. The daily cleanup of the log runs while Pro is active.

## What waits for approval

`waiting.php` and `waiting-front.php`. Pro's Posting Rules decides whose posts wait
and lets moderators approve and refuse them; how it does that is in its own notes.
Here is what keeps a post closed until then.

- `privacy = 'waiting'` in BuddyPress's activity table, with
  `hide_sitewide = 1`. No level: it is never offered or accepted as a choice,
  and `buddy_extras_get_activity_audience()` answers `onlyme`. The rule itself is in
  [`visibility.md`](visibility.md), and is active for as long as something waits,
  whatever is switched off.
- Activity meta `buddy_extras_waiting` (the level it gets, when it was written, why
  it waits), `buddy_extras_refused` (`reason`, `message`, `by`, `time`; the row stays
  `waiting`), `buddy_extras_held_why` and `buddy_extras_written`.
- `buddy_extras_waiting_setup()` adds the hooks on `bp_include` (9), only when
  something waits. Posting Rules calls it too, before something does; calling it
  twice adds nothing twice.

| Function | What |
| --- | --- |
| `buddy_extras_activity_is_waiting( $activity )` | The question to ask; also true when refused. |
| `buddy_extras_approval_state( $id )` | `waiting`, `refused` or ''. |
| `buddy_extras_waiting_details( $id )`, `buddy_extras_refused_details( $id )` | What is kept; `null` when it is not. |
| `buddy_extras_activity_waiting_refusal()` | The sentence for who tries something with it; '' means: answer as for something that is not there. |

Who may not see it and tries something with its number (reply, like, share, save,
pin, report, edit, REST) gets the very answer of a number that does not exist. Its
author sees the mark "Waiting for approval" and a line that says where it is, can
edit and delete it, and nothing else: every button of
`buddy_extras_register_entry_action()` is hidden on it, except the ids in the filter
`buddy_extras_waiting_entry_actions`.

Saving the post again, by an edit or by another plugin, never opens it:
`buddy_extras_approval_before_save_existing()` and `_after_save_existing()` put back
what makes it wait.

## Tests

`tests/integration/core/test-safety-gate.php` (what a suspended member can do, and
that a new action is classified), `test-without-pro.php` (a suspension and posts that
wait, left by Pro), `tests/e2e/specs/feature-suspension.spec.js` and
`feature-safety-notices.spec.js`. Warning, suspending, lifting and the log are tested in
Buddy Extras Pro (`test-safety.php`, `test-safety-tell.php`), with its moderation.
