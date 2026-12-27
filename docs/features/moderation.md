# Reporting and Moderation (`includes/moderation/`)

> **Moved.** This module is in CommunityKit Pro (`totallywp/communitykit-pro`) since the split ([`../pro.md`](../pro.md)), and
> its notes are kept up there. This copy is not.

Developer notes for the `moderation` module (roadmap `MOD-01` to `MOD-10` and
`MOD-14`). Members report posts, replies, members, groups and bbPress topics and
replies; moderators work under Settings > Moderation, where they also warn and
suspend members and read the log (1.7.0). The user guide pages are
[`../user-guide/moderation.md`](../user-guide/moderation.md) and, for members,
[`../user-guide/warnings-and-suspensions.md`](../user-guide/warnings-and-suspensions.md).

1. Reports: the table, the decisions, the hooks (1.5.0).
2. Warnings, suspensions and the log: the layer `includes/core/safety/`, which
   works with every module off (1.7.0).
3. The Moderation page: its views, the record, the forms (1.7.0).

Approval before posts appear and the limits are
[`posting-rules.md`](posting-rules.md); features per role are
[`feature-roles.md`](feature-roles.md).

## Files

| File | What |
| --- | --- |
| `module.php` | The registration: off by default, experimental, settings `moderation_reasons`, `moderation_roles`, `moderation_rate_limit` and the six of "Warnings, suspensions and the log", tab `moderation` (order 60), `tables`, `options` (`communitykit_moderation_schema`), `capabilities` (`communitykit_moderate`), exporter and eraser. |
| `class-communitykit-reports.php` | The table and every query on it (`CommunityKit_Reports`). |
| `moderation-types.php` | The registry of reportable types and the six built-in types. |
| `moderation-functions.php` | Reasons, the capability, sending a report, handling reports, the two notification events, cleanup, personal data. Loaded whenever BuddyPress is active. |
| `moderation-settings.php` | The settings page. |
| `moderation-front.php` | The buttons, the dialog's assets, the AJAX handler, the plain form page and its `admin-post.php` handler. Only while the module is on. |
| `moderation-admin.php` | The Moderation page: the list of views, the tabs, the bubble, the notices. It loads the files below. Only while the module is on, in wp-admin. |
| `moderation-reports-view.php`, `class-communitykit-moderation-list-table.php` | Reports: the queue, a reported thing, what is known about its author. |
| `moderation-members-view.php`, `class-communitykit-members-list-table.php` | Members: who has a record, the search, the states. |
| `moderation-record.php` | A member's record, its history, and the list of what can be done to a member. |
| `moderation-forms.php` | The forms to warn and to suspend a member. |
| `moderation-log-view.php`, `class-communitykit-log-list-table.php` | Log: the filters and the CSV. |
| `moderation-admin-parts.php` | What the views share: dates, quotes, words for log lines, tables that fold on a phone. |
| `assets/css/moderation-admin.css`, `assets/js/moderation-admin.js` | Only on the Moderation page. Without the script the forms open through the address, the preview has a button and the filters stay open. |
| `assets/js/moderation.js`, `assets/css/moderation.css` | The dialog and the plain form's look. |

## Reports: storage

`{bp_core_get_table_prefix()}communitykit_reports` (BuddyPress's prefix, like
the relations layer: members and activity are network-wide on multisite):

| Column | What |
| --- | --- |
| `id` | |
| `reporter_id` | The member; `0` after their personal data was erased. |
| `object_type`, `object_id` | The thing (`activity`, `activity_comment`, `member`, `group`, `forum_topic`, `forum_reply`, or a type another module registers; varchar 20). |
| `object_author` | Its author when reported (for "search by author" and later per-member counts). |
| `reason` | Reason key (varchar 40). |
| `note` | The reporter's note, at most 500 characters. |
| `status` | `open`, `resolved`, `dismissed`. |
| `handled_by`, `handled_action`, `handled_note`, `date_handled` | Who handled it (`0` for the automatic cleanup), what (`dismiss`, `resolve`, `delete`, `spam`, `trash`, `deleted`), the moderator's note, when. |
| `date_recorded`, `date_updated` | First report, last change by the reporter. |

Keys: `status_date` (`status`, `date_updated`) for the queue, `object`
(`object_type`, `object_id`, `status`) for grouping and a thing's reports,
`author_status` (`object_author`, `status`) for search, `reporter_object` for
"has this member reported this".

The table is created with `dbDelta()` by the module's `load` when it is on
(`CommunityKit_Reports::maybe_install()`), checked against the schema number in
the option `communitykit_moderation_schema`. `CommunityKit_Migration::DB_VERSION`
is not touched. The same SQL is the registration's `tables`.

## Reports: decisions

- **One report per member and thing.** Reporting again updates the reason,
  note and date and opens the report again if it was handled. It is not a
  unique key, because erased reporters all become `0`; `save()` looks the row
  up first.
- **Grouping is a query, not a table.** The queue groups rows by thing with
  `GROUP BY object_type, object_id`; a second query counts the reasons of the
  page's things. Moderators are told once per thing: when it gets its first
  open report (event `moderation_report`, `item_id` = that report's id).
- **Reasons keep their keys.** The setting is lines of `key` (a default reason,
  shown translated) or `key|Label`; `''` means the defaults. The tab shows one
  field per reason, named by key, so editing a label keeps the key; new
  reasons get a key from their label. Unchanged defaults store `''`, so they
  stay translated.
- **The capability is mapped, never stored.** `user_has_cap` grants
  `communitykit_moderate` to users with `bp_moderate` (and super admins) and to
  the roles the setting names, only while the module is active. Nothing is
  written to the roles table, so switching the module off, changing the
  setting or uninstalling leaves nothing behind.
- **Native actions are checked as the moderator.** Each type's `actions`
  callback offers only what BuddyPress, bbPress or WordPress would let that
  user do: activity delete for `bp_moderate` or `bp_activity_user_can_delete()`,
  spam for `bp_moderate`; bbPress trash with `delete_topic`/`delete_reply` and
  spam with `moderate`; member and group actions are links to the native
  screens (`user-edit.php`, BuddyPress's Extended Profile with "Mark as
  spammer", the group's admin or manage screen). A community moderator with
  none of these can dismiss and resolve, and the detail view says an
  administrator must do the rest.
- **"Hide pending review" is not built.** It belongs with automatic hiding, see
  "Not built".
- **Who sees a Report button.** Logged-in members, not on their own things.
  Under entries the layer's `show` callback is cheap (not the author, not
  spam, an update, a reply or an entry with content); the handler checks
  everything again (`communitykit_moderation_cannot_report()`: logged out,
  module off, unknown type, gone, own, unseen, then the filter
  `communitykit_moderation_cannot_report`). Headers and bbPress links run the
  full check before printing. "Unseen" uses BuddyPress's
  `bp_activity_user_can_read()` (a reply: its post), hidden groups'
  membership, bbPress's `bbp_user_can_view_forum()` and `read_topic`/`read_reply`,
  and `communitykit_member_hides()` (blocks and mutes). The answer for gone,
  unseen and unknown is the same ("This cannot be reported.", a 404 on the
  plain form), so nobody learns about content they cannot see.
- **Rate limit.** `moderation_rate_limit` reports (new or updated) per member
  per rolling hour, default 10, `0` = none; moderators are exempt.
- **Notifications.** `moderation_report` (moderators; web and email, email
  type `communitykit-moderation-report`, installed lazily by the service) and
  `moderation_reviewed` (the reporter; web only; plain text "Thanks, we
  reviewed your report." with no actor and no link, so it never says what was
  done or by whom). Handled reports delete the moderators' notifications of
  them.
- **Cleanup.** A deleted reporter's reports are deleted, with what the
  moderators were told about them (since 1.7.0) (the member is gone,
  and the queue then shows the remaining reporters). A deleted thing
  (activity, group, forum post emptied from the Trash) resolves its open
  reports with action `deleted` by `0`; reporters are not told, because no
  moderator reviewed it. Reports about a deleted member stay, the thing
  shown as deleted. While the queue itself deletes a thing, the cleanup
  stands aside (global flag) so the moderator is recorded.
- **Personal data.** The exporter lists a member's own reports (thing and its
  link or "deleted", reason, note, date). The eraser blanks the notes and sets
  `reporter_id` to `0`, keeping the reports for the moderators (retained and
  removed are both reported to WordPress). Reports about a member are the
  moderators' record and not that member's data.
- **The dialog.** One native `<dialog>` built by `moderation.js` from the
  localized reasons, opened with `showModal()` (the page behind is inert,
  Escape closes), Tab kept inside, focus returned to the button, a status
  line with a fixed height (no layout shift). The button's `href` is the plain
  form page (`?communitykit_report=<type>&report_id=<id>`), printed by the
  plugin without the theme, posting to `admin-post.php?action=communitykit_report`
  and redirecting back with BuddyPress's message. Ctrl/Cmd-click opens the
  form in a new tab.
- **Header button order.** `bp_member_header_actions` and
  `bp_group_header_actions` at priority 20, after Block and Mute (default
  priority). Markup `div.generic-button > a#communitykit-report-member|group`,
  which both packs and Buddy Classic style as their own buttons.
- **The page lives under Settings.** `add_submenu_page( 'options-general.php', ... )`
  with `communitykit_moderate`: WordPress shows the Settings menu to a user who
  can open any of its pages, so a community moderator sees Settings >
  Moderation and nothing else there. The number in the menu is the things with
  open reports (cached in the object cache group `communitykit_reports`) and what
  other views add, see "The views".

## Reports: hooks

- `communitykit_moderation_types` (action): register more types with
  `communitykit_register_reportable_type( $type, $args )` (`label`, `load`,
  `author`, `can_see` required; `link`, `excerpt`, `actions`, `available`,
  `order`). Also `communitykit_unregister_reportable_type()`,
  `communitykit_reportable_types()`, `communitykit_get_reportable_type()`.
  A Photos type, for example, loads the photo row, gives its uploader as
  author, uses `mediakit_bp_photos_viewer_can_see()` for `can_see` and offers
  "Delete photo" where the moderator may delete it.
- `communitykit_moderation_reasons` (filter): the reasons.
- `communitykit_moderation_cannot_report` (filter): refuse a report
  (`$reason`, `$user_id`, `$type`, `$object_id`).
- `communitykit_moderation_moderator_ids` (filter): who is told of new reports.
- `communitykit_moderation_reported` (action, after a report is saved) and
  `communitykit_moderation_handled` (action, after a thing's reports are
  handled).
- `communitykit_moderation_thing_gone` (action, 1.7.0: `$type`, `$object_id`,
  `$ids`): a thing was deleted outside the queue, so its open reports were
  closed.

## Warnings, suspensions and the log (`includes/core/safety/`, 1.7.0)

A shared layer: loaded on `bp_include` (5) whenever BuddyPress is active, also
with every module off. `load.php` has the table of files. The functions below
send nothing themselves: what the member is told hooks their actions (`tell*.php`,
"What the member is told").

### Tables

BuddyPress's prefix, dates in UTC, created at the first write
(`CommunityKit_Safety_Schema::ready()`; network option
`communitykit_safety_schema`). The `moderation` module declares them in its
`tables`, so uninstalling with "delete" ticked drops them.

- `communitykit_member_actions`: a row per warning or suspension (`user_id`,
  `kind` `warning`|`suspension`, `reason` key, `message` to the member, `note`
  for moderators, `object_type`/`object_id` what it is about, `created_by`,
  `date_created`, `date_end` NULL = no end, `date_lifted`, `lifted_by`,
  `date_seen` = "I understand").
- `communitykit_moderation_log`: `actor_id` (0 = a rule), `event`, `user_id`,
  `object_type`, `object_id`, `related_id` (the row of the first table, or the
  first report), `note`, `date_recorded`.

The tables are the record; the state of now is in user meta, which is already
loaded for the current user: `communitykit_suspended`
(`array( 'id', 'until' )`, 0 = no end) and `communitykit_warning_open` (id of the
oldest unread warning). Read them through the functions: the meta of a
suspension that is over is still there until the first read.

### Functions

| Function | What |
| --- | --- |
| `communitykit_is_suspended( $user_id = null )`, `communitykit_get_suspension( $user_id = null )` | In effect now; `false` and `null` for moderators and administrators. No query for a member who is not suspended. |
| `communitykit_suspension_row( $user_id )` | The running suspension whoever the member is (for a screen that lifts it). |
| `communitykit_suspend_member( $user_id, $args )` | `reason`, `message`, `note`, `until` (Unix time, 0 = no end; required), `object_type`, `object_id`, `by`. Replaces a running one. Row id or `WP_Error` with the sentence for the moderator. |
| `communitykit_lift_suspension( $user_id, $by = null )` | |
| `communitykit_warn_member( $user_id, $args )`, `communitykit_acknowledge_warning( $user_id )` | The second answers the oldest unread one: compare the id the form showed with the meta first. |
| `communitykit_moderation_can_act_on( $member_id, $moderator_id = null, $what = 'warn' )` | `warn`, `suspend` or `lift`: `true` or the `WP_Error` to show. Every rule is here. |
| `communitykit_safety_notice_lines( $row )` | What the member reads about a row of the first table (object or array, also what `communitykit_get_suspension()` returns): `title`, `reason`, `message`, `about`, `still`, `contact`, in this order, plain texts (escape them; `message` can have line breaks). A line with nothing to say is not there. The only place for these sentences. |
| `communitykit_safety_about_line( $type, $id )` | "About your post of 16 December: “…”", "About your profile", "About your post" when it is deleted. |
| `communitykit_moderation_log_enabled()` | Warnings, suspensions or Posting Rules on. The one place that decides. |
| `communitykit_moderation_log( $event, $args )` | `actor_id`, `user_id`, `object_type`, `object_id`, `related_id`, `note`, `date`. 0 when the log is off or the event unknown. |
| `communitykit_moderation_log_query( $args )` | `event`, `actor_id` (0 = rules; `''` = all), `user_id`, `from`, `to`, `per_page` (0 = all), `page`; returns `items` and `total`. |
| `communitykit_moderation_log_csv_rows( $args )` | A generator, headings first; cells a spreadsheet would run as a formula start with `'`. |

`by` and the moderator: `null` is the current user (nobody when logged out), `0`
is a rule, which may do everything a switch allows.

Events: `warned`, `suspended`, `suspension_lifted`, `suspension_ended`,
`post_approved`, `post_refused`, `approval_on`, `approval_off`, `trusted`,
`reports_resolved`, `reports_dismissed`, `reports_closed`, `post_deleted`,
`post_spammed`, `post_held`. A new one needs its label in
`communitykit_moderation_log_events()`, or it is not written.

Actions: `communitykit_member_warned` (`$user_id`, `$id`, `$args`),
`communitykit_member_suspended` (the same; `$args['replaced']` is the id of the one
it replaced, or 0), `communitykit_suspension_lifted` (`$user_id`, `$id`, `$by`),
`communitykit_suspension_ended` (`$user_id`, `$id`, `$ended`).

### Decisions of the layer

- **It ends by itself on the first read after the end**, not by cron. Who
  deletes the meta by its value first writes the line (dated at the end) and
  fires the action; a second request at the same moment gets nothing.
- **Replacing** lifts the old row without a "lifted" line or action. When two
  moderators suspend at once, the newest row runs.
- **Moderators and administrators are never suspended in effect**, also when
  they became one later; the row stays and holds again if they stop being one.
- **Cleanup**: daily `communitykit_log_cleanup`, also while the log is off, at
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

**What can be done** (`communitykit_gate_rules()`, one list per kind of request):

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
`data.message`, `data.code` `communitykit_suspended`) and Nouveau (200), `-1`
and a notice or plain text for bp-legacy, `bbp_ajax_response()`, a `WP_Error`
`communitykit_suspended` (403) for REST, and for a link or form BuddyPress's
notice on the page they came from. It always says
`communitykit_suspension_sentence()`.

**For another plugin:**

- *May this member take part?* `communitykit_is_suspended( $user_id = null )`;
  it costs no query. The words: `communitykit_suspension_sentence()`.
- *Let an action of this plugin, BuddyPress or bbPress through:*

  ```php
  add_filter(
  	'communitykit_suspended_allowed_actions',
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

- *Keep a button under posts:* `communitykit_suspended_entry_actions` (ids).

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
sentences come from `communitykit_safety_notice_lines()`.

| | Notice on every page | Notification | Email |
| --- | --- | --- | --- |
| Warned (`member_warned`) | until "I understand" | yes | `communitykit-member-warned` |
| Suspended (`member_suspended`) | while it runs | yes | `communitykit-member-suspended` |
| Lifted (`suspension_lifted`) | goes | yes | `communitykit-suspension-lifted` |
| Ended by itself (`suspension_ended`) | goes | yes, dated at the end | no |

- **The notice is the delivery**, the rest is extra: without BuddyPress's
  Notifications component there is no notification, email or page, and the
  notice still shows.
- **Nobody sent it** (actor 0), so blocking a moderator does not drop it, and
  the events are `required` (`docs/foundation/notifications.md`), so no
  preference and no pause does.
- **No query for anybody else**: user meta that WordPress has loaded says
  whether there is something (`communitykit_safety_has_notice()`). The
  stylesheet and the script load only then.
- **Warnings come one at a time**, the oldest first. The form carries the id of
  the warning it stands under and a nonce for that id: a second press, or an
  old tab, never answers the next warning unread.
- **A suspension folds** to its first sentence from the second page on. The
  cookie `communitykit_suspension_seen` holds its id, set by the server, so it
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
add_theme_support( 'communitykit-safety-notice' ); // In after_setup_theme.
do_action( 'communitykit_safety_notice' );         // In the template.
```

It is printed once: after the theme's place the automatic ones print nothing.
The theme support keeps the places before the template's empty; a page that has
no such action still gets it at `wp_footer`. Never in wp-admin, AJAX, REST,
feeds or embeds.

**Its look** is each pack's "warning" notice, copied in
`assets/css/safety-notice.css`, because BuddyPress styles its notices inside
its own pages only. A theme changes `.communitykit-safety-notice`; the box
around it has `communitykit-safety-notices--legacy`, `--nouveau` or `--theme`.

| Function | |
| --- | --- |
| `communitykit_safety_has_notice( $user_id = null )` | Whether a member has something to read. |
| `communitykit_safety_notices_html( $user_id )` | The notices, `''` for nothing. |
| `communitykit_safety_page_url( $user_id, $id )` | The page of a row; `''` without the Notifications component. |

### With the module off

A suspension keeps running and ending; the export, erasure and cleanup work.
Nobody can warn or suspend, moderators cannot lift, and nothing is logged
unless Posting Rules is on. An administrator lifts a suspension on the
member's page in Users (`user-screen.php`), and Features says how many members
are suspended (`note` and `off_note` of the registration). The same holds with
only "Members can be suspended" off.

## The Moderation page (1.7.0)

Settings > Moderation (`options-general.php?page=communitykit-moderation`) has a
view per tab: Reports (no `view`, as in the emails of 1.5.0), `&view=members`,
`&view=members&member=ID` (a record) and `&view=log`. Everything checks
`communitykit_moderate`; every action has a nonce of its own. Addresses:
`communitykit_moderation_view_url( $view, $args )`,
`communitykit_moderation_record_url( $user_id )` and
`communitykit_moderation_queue_url( $type, $id )`.

### The views

Filter `communitykit_moderation_views`: id => `label`, `order` (Reports 10,
Members 30, Log 40), `capability` (default `communitykit_moderate`), `count`,
`load` (before the page prints: check the nonce, act, redirect), `single`
(prints a page without the tabs and returns true) and `render`.

Posting Rules adds `waiting` (order 20,
`includes/posting-rules/approval-queue.php`) while it is on or something waits.

```php
add_filter( 'communitykit_moderation_views', function ( $views ) {
	$views['appeals'] = array(
		'label'  => __( 'Appeals', 'my-plugin' ),
		'order'  => 25,
		'count'  => 'my_appeals_count',
		'load'   => 'my_appeals_load',
		'render' => 'my_appeals_render',
	);
	return $views;
} );
```

The number in the menu is the sum of `communitykit_moderation_menu_counts`:

```php
add_filter( 'communitykit_moderation_menu_counts', function ( $counts ) {
	$n                 = my_appeals_count();
	$counts['appeals'] = array( 'count' => $n, 'text' => sprintf( '%d appeals', $n ) );
	return $counts;
} );
```

`communitykit_moderation_flash( $html, $type )` keeps a notice for the page after
the redirect. It is HTML: escape names.

### Members

Two filters, which the page uses for its own lists and states too.
`communitykit_moderation_member_lists`: who is in the view. One query for all
ids; with a `label` the list is also a link with its number.

```php
add_filter( 'communitykit_moderation_member_lists', function ( $lists ) {
	$lists['approval'] = array(
		'label' => __( 'On approval', 'communitykit-for-buddypress' ),
		'order' => 20,
		'ids'   => 'my_ids_on_approval',
	);
	return $lists;
} );
```

`communitykit_moderation_member_states`: what is true of a member now, in the
column State, on the record and under a report. It runs for every row: no query
unless `$details` is true (the record).

```php
add_filter( 'communitykit_moderation_member_states', function ( $states, $user_id, $details ) {
	if ( my_member_is_new( $user_id ) ) {
		$states['new'] = array(
			'text'  => __( 'New member, day 2 of 7', 'communitykit-for-buddypress' ),
			'title' => __( 'New member, day 2 of 7.', 'communitykit-for-buddypress' ),
			'more'  => $details ? my_sentence( $user_id ) : '',
		);
	}
	return $states;
}, 10, 3 );
```

Posting Rules adds the states `approval` ("Posts need approval", since when and by
whom) and `new`, and the lists of both
(`includes/posting-rules/approval-record.php`).

### What can be done to a member

Filter `communitykit_moderation_member_actions`: the buttons on the record
(`where` `record`) and under "About the author" on a report (`report`). "Lift
the suspension" (order 20) is the example in `moderation-record.php`.

```php
add_filter( 'communitykit_moderation_member_actions', function ( $actions, $context ) {
	$actions['warn'] = array(
		'label'  => __( 'Warn...', 'communitykit-for-buddypress' ),
		'order'  => 10,
		'where'  => array( 'record', 'report' ),
		'show'   => fn( $context ) => true === communitykit_moderation_can_act_on( $context['member_id'], null, 'warn' ),
		'form'   => 'my_warn_fields', // ( $context, $values, $error ): h2 with tabindex="-1", then the fields.
		'submit' => __( 'Send the warning', 'communitykit-for-buddypress' ),
		'handle' => 'my_warn_handle', // ( $context, $values ): the notice as HTML, or a WP_Error.
	);
	return $actions;
}, 10, 2 );
```

The page prints the button, the form, the nonce and Cancel, and checks
capability and nonce. `show` is not asked again when the form is sent: `handle`
has to refuse by itself, as the functions of the safety layer do. After a
`WP_Error` the form opens again with `$values` and `$error`; mark the wrong field
with `aria-invalid="true"` and it gets the focus. With `keep => true` that also
happens when `show` says no by then, so a long text is not lost. A button of the
form named `preview` prints the form again with `$values` and calls nothing. Without `form` the button acts
at once; `control` then prints something else than a button, such as a switch.

### Warn and suspend

"Warn…" (order 10) and "Suspend…" (20) in `moderation-forms.php`, on the record
and on a report with open reports. Fields: `reason`, `message`, `about`
(`type:id`), `resolve_reports`, `moderation_note`, and for a suspension
`duration` (`1`, `3`, `7`, `30`, `date`, `lift`) with `until_date`.

- **Who may** is asked of `communitykit_moderation_can_act_on()`, by `show` and
  again by the functions that warn and suspend. A refusal stands at its field
  (`communitykit_moderation_mistakes()` maps the error codes), others at the top
  of the form.
- **The preview** is printed with `communitykit_safety_notice_lines()`. The
  script fills the sentences of `communitykit_safety_notice_sentences()`, which
  are in `data-communitykit-sanction` as JSON, and writes dates with `wp.date`.
  A new line in the notice needs a place in `communitykit_moderation_preview()`
  and, when it depends on a field, in `follow()` of the script.
- **Without JavaScript** it cannot follow, so it is hidden until "Preview" is
  pressed.
- **About** offers the member's 20 newest reported things and the profile. It
  starts at nothing on the record: "About your profile" unasked could be untrue.
  Something that is neither the member's nor reported is not accepted.
- **Until a date** ends at 23:59 in the site's time zone. Days keep the time of
  the clock when it changes for summer.
- **Already suspended** is refused by the form; only code replaces a suspension.
- **The note above the buttons** of a report goes to the warning or suspension
  and to the reports that are resolved with it. The record has no note field.
- **Hidden groups** are left out of "is the only admin of" unless the moderator
  is in them or has `bp_moderate`.

### Words in the log

`communitykit_moderation_log_what` (`$what`, `$line`) changes the words for a line,
for "Held a post: new member". The CSV has the event's own label.

### Decisions of the page

- **One history.** Warnings, suspensions, reported things and the rest of the
  log are one table, newest first, 20 a page. Who sent a report is only on the
  report's page.
- **Names are looked up, never stored**, so a deleted account is "Deleted
  member" everywhere at once.
- **Search reads names, not email addresses**: a community moderator may not
  see those.
- **The report's counts are things, not reports**, as in the queue: five
  reports of one post are one.

## Not built

- **Automatic hiding after N reports:** a setting and a `hidden` flag (or a
  status `pending`) per thing. The `object` key already serves "count open
  reports of this thing"; hiding plugs into the visibility layer's
  enforcement points (activity loops through `bp_activity_get_where_conditions`)
  with a list of hidden `(type, id)` pairs.
- **Word filters:** a reportable "automatic" reporter (`reporter_id` 0 with a
  reason such as `filter`) fits the table as is.
- **Appeals:** a new status (`appealed`) and the reporter/author notification
  events; the statuses are a constant list in `CommunityKit_Reports::STATUSES`.

## Tests

`tests/integration/features/test-moderation.php` (reports),
`test-moderation-page.php`, `test-moderation-forms.php`; of the layer
`tests/integration/core/test-safety.php`, `test-safety-gate.php`,
`test-safety-tell.php`. In the browser `feature-moderation.spec.js`,
`feature-moderation-page.spec.js`, `feature-moderation-forms.spec.js`,
`feature-suspension.spec.js` and `feature-safety-notices.spec.js`.
