# Post Audience (`includes/audience/`)

> Since 2.0.0 Photos is the plugin Buddy Media. Where this page names a file,
> function or test of Photos, look for it there. What Buddy Extras still does
> about photos is in [photos-elsewhere.md](photos-elsewhere.md).

Developer notes. Module id `audience`, label "Post Audience", off by default,
experimental, since 1.6.0, requires BuddyPress's activity component. Each
post has an audience; this module and the core layer keep it. Members choose
it in the post form, see it on posts and change it afterwards; everything is
also usable from PHP and REST.

## The rule

| Level | Who (besides the author and moderators, always) |
| --- | --- |
| `public` Everyone | everyone |
| `loggedin` Logged-in members | every member |
| `friends` My friends | confirmed friends of the author |
| `grouponly` Group members | members of the group who are not banned |
| `onlyme` Only me | nobody |

- In a group, also what the group allows: a private group stays closed.
- A value nobody knows is read as `onlyme`. A `grouponly` post outside a group too.
- A reply has the audience of its post. Its own column is a copy, never trusted.
- A limited post has `hide_sitewide = 1`, so code that knows nothing of this
  leaves it out; with the plugin off it stays out of the streams.
- A mention gives no access, no notice, no count and no email.
- Offered: public group Everyone, Logged-in members, Group members; private or
  hidden group nothing (locked); on another member's profile no Only me, and
  My friends only when the two are friends; on a members-only site no
  Logged-in members. A choice that is not offered becomes the narrowest offered one.
- Smaller is always possible. Bigger is refused once somebody else replied
  while the audience was smaller than (or just different from) the new one.
- Only a post for everyone can be shared, trend, be pinned to the site
  stream or be the member's latest update. A share is itself public.

## Files

| File | What |
| --- | --- |
| `includes/core/visibility/visibility-audience.php` | Always loaded: state, get and set, the rule in PHP and in SQL. |
| `includes/core/visibility/class-buddy-extras-activity-audience-column.php` | The column: install, read (primed), write. |
| `includes/audience/module.php` | Registration, setting `audience_default`, the settings page. |
| `includes/audience/audience-levels.php` | Levels offered in a place, their words, the change rules. |
| `includes/audience/audience-change.php` | Changing the audience of a post. |
| `includes/audience/audience-save.php` | The audience of a new or saved post. |
| `includes/audience/audience-enforce.php` | `buddy_extras_audience_setup()` (every hook), LIST and READ. |
| `includes/audience/audience-copies.php` | Latest update, mentions, notices, emails, export. |
| `includes/audience/audience-rest.php` | REST field, the Activity column of wp-admin. |
| `includes/audience/audience-photos.php` | Photos of a post follow its audience (Photos' filters). |
| `includes/audience/audience-form.php` | The list in the post form, the mention warning, the words on a post. |
| `assets/js/audience.js`, `assets/css/audience.css` | The list follows "Post in", its lines, the warning. |
| `includes/audience/audience-edit.php`, `assets/js/audience-edit.js` | Changing it afterwards: Edit Activity's form, the entry action. |
| `tests/integration/features/test-audience.php`, `tests/e2e/specs/feature-audience.spec.js` | Every level x viewer x surface; the same on real pages. |
| `test-audience-photos.php`, `feature-audience-photos.spec.js`, both in Buddy Media | Photos: every level x album level x place x post or reply x viewer x surface; on real pages, per viewer. |
| `tests/integration/features/test-audience-form.php`, `tests/e2e/specs/feature-audience-form.spec.js` | The form and the words. |
| `tests/integration/features/test-audience-edit.php`, `tests/e2e/specs/feature-audience-edit.spec.js` | Changing it afterwards. |
| `tests/integration/features/test-audience-modules.php` | Every other module with one set of posts per audience, x six viewers, made smaller and bigger. |

## Data

- `privacy varchar(75) NOT NULL DEFAULT 'public'`, `KEY privacy`, in
  BuddyPress's activity table (data version 7). Added once per network, safe
  to repeat. A column of that name that is there already is used if it can
  hold the levels; empty values become `public`. Never dropped.
- Option `buddy_extras_audience` (autoloaded; per network on multisite):
  `column` (`ok`, `refused`, `wrong`, empty = not tried) and `limited`
  (limited posts exist). Written by the code that sets levels; asked again on
  the settings page and when settings change.
- `waiting` in the column is not a level (approval,
  `docs/foundation/safety.md`). A change of who can see a waiting post is kept
  for later (`buddy_extras_activity_audience_chosen()` is what its author chose); a
  change of a post leaves its waiting replies alone.
- Activity meta: `buddy_extras_audience_written` (reply: the level it was
  written under, when not public), `buddy_extras_audience_wall` (post on
  another member's profile: whose), `buddy_extras_audience_hidden` (the post
  was hidden before it was limited: it stays out of streams, and is hidden
  again when it is for everyone).

Loaded while the module is on **or** limited posts exist, and the column is
there; also while approval is on or something waits for it. Otherwise no hook, no
query and no condition is added.

## Public functions

- `buddy_extras_get_activity_audience( $id )`, `buddy_extras_set_activity_audience( $id, $level )`
  (no rules, no cleaning: use the next one).
- `buddy_extras_change_activity_audience( $id, $level, $args )`: `true` or
  `WP_Error`; `user_id`, `force` (moderators and code: skips the rules).
- `buddy_extras_activity_audience_change_rules( $id, $user_id )`: per level
  `allowed`, `reason`, `note`, `lost`, `current`.
- `buddy_extras_activity_audience_levels( $args )`: `user_id`, `group_id`,
  `wall_user_id`; gives `levels`, `default`, `locked`, `sentence`.
  `buddy_extras_activity_audience_move( $level, $place )`: the level after
  the place of a post changed, with the sentence that says so.
- `buddy_extras_user_can_see_activity( $activity, $user_id = null )`.
- `buddy_extras_activity_audience_sql( $alias, $user_id = null, $args )`: the
  same as a WHERE fragment. Use it in every query of your own on the activity table.
- `buddy_extras_activity_audience_unhidden_sql( $alias )` in place of your
  `a.hide_sitewide = 0`, only together with the fragment above.
  `buddy_extras_activity_is_hidden( $activity )`: the same question in PHP.
- `buddy_extras_prime_activity_audiences( $ids )`: before asking for many
  posts outside a BuddyPress loop (a loop primes by itself).
- Action `buddy_extras_activity_audience_changed( $id, $new, $old )`, also for
  a new limited post (old `public`). Filter `buddy_extras_audience_list_exempt`.
- A form sends `buddy_extras_audience` with BuddyPress's nonce
  `_wpnonce_post_update`. REST: field `buddy_extras_audience` on activities.

## Hooks

| Hook | Why |
| --- | --- |
| `bp_activity_before_save` 90, `bp_activity_after_save` 1 | Every way to post ends here. 90: after BuddyPress found the mentions (10), before they are sent. Only `activity_update`, by the member logged in. A saved post keeps its level and `hide_sitewide`; one that leaves its group while for its members becomes `onlyme`. |
| `bp_activity_get_where_conditions` 20 (and `bp_activity_get_sql_clauses` in BuddyPress 15) | LIST. Adds the rule and opens `a.hide_sitewide = 0` for limited posts. Text in quotes is never touched. |
| `bp_after_activity_get_specific_parse_args`, `bp_activity_get_specific` | `bp_activity_get_specific()` for one id is left to READ, so a visitor gets the login page. Several ids, or `bp_has_activities( 'include=…' )`, are a list. |
| `bp_activity_get`, `bp_activity_get_specific` 20 | Takes waiting replies out of the trees, which BuddyPress loads and caches for everybody: out of a copy, never out of the cache. |
| `bp_activity_user_can_read` 20 | READ, for the member asked about: single page, replying, favorites, REST, embeds. |
| `bp_activity_user_can_delete` 20 | A group admin can't manage (or read through a REST update) a post they may not see. Own replies can be deleted. |
| `bp_activity_permalink_redirect_url` 20 | `/activity/p/<id>/` redirected before any check, showing the author's address. |
| friendship and group hooks | Lists are cached by SQL, which doesn't change when a friendship ends. |
| `bp_activity_before_save` 95, `bp_activity_at_name_do_notifications` | No mention for who may not see the post. |
| `bp_activity_posted_update` 1, `bp_get_activity_latest_update`, `bp_get_member_latest_update`, `bp_core_get_users`, `bp_rest_members_prepare_value` | The latest update is a copy of the text in user meta: put back, and not printed should other code write it. |
| `bp_notification_after_save`, `buddy_extras_notification_allowed`, `bp_email_validate` 20 | Notices and emails about a reply to somebody who can no longer see it. |
| `rest_request_before_callbacks`, `rest_request_after_callbacks` | A refused level stops the request before anything is saved. After: no oEmbed answer about a waiting reply, for which BuddyPress asks about its post only. |
| `bp_activity_personal_data_export_item_data` | "Who can see it" in the export. |
| `bp_activity_list_table_get_columns`, `bp_activity_admin_get_custom_column` | The column on the Activity screen. |

LIST is left out for cron, WP-CLI, the spam sweeps and the personal data export.

## Photos

Photos are Buddy Media's since 2.0.0. While it runs them, a photo is seen when
Buddy Media allows it (its album, its group, its forum) **and** the post it
was posted in allows it; a reply's photo follows the reply's post. The
uploader and moderators always see it. Forum photos and photos whose post is
gone are left to Buddy Media. A tag gives no right to see. While no plugin
runs Photos, nobody but the uploader sees a community photo, whatever the
audience ([photos-library.md](photos-library.md)).

`audience-photos.php` works only through Buddy Media's filters and the
visibility layer, and calls no function of it:

| Hook | What |
| --- | --- |
| `buddy_media_photos_privacy_sql` 20 | Photo rows: `( p.activity_id = 0 OR NOT EXISTS ( its activity, AND NOT buddy_extras_activity_audience_sql() ) )`, or the uploader. Every listing, count, "Load more", All Photos, albums, groups, WordPress's media rule and the photo links of posts with Photos off use it. Albums are not changed. |
| `buddy_media_photos_viewer_can_see` 20 | The same for one photo (the grid in a post, the viewer): `buddy_extras_user_can_see_activity()`. A photo is known by its properties (`activity_id`, `user_id`), not its class, so the photos of another plugin are judged too. |
| `buddy_media_photos_tag_user_can_see` 20 | Who can be tagged, and whether a tag notice links. |
| `buddy_media_photos_display_tags` 20 | Tags of members who may not see the post are not shown; they stay stored and show again when the post widens. |
| `buddy_extras_activity_audience_changed` | Unread tag notices of members who lost the post are deleted (read ones stay; their link leads to the check). Not sent again on widening. The tagged members come through the filter `buddy_extras_audience_photos_tagged` (Buddy Media answers it). |

Where no filter can do it, Buddy Media asks the visibility layer itself:
`buddy_extras_activity_audience_unhidden_sql()` where it tested
`a.hide_sitewide = 0` in SQL, `buddy_extras_activity_is_hidden()` in PHP, and
the number and the cover of an album count only the photos the viewer may
see.

The member directory's "posted a photo" line comes from the latest update,
which only ever holds a post for everyone. The personal data export lists
a member's own photos whatever the audience. Slides show no photos of posts.

**Cost** (measured in 1.6.0, when Photos was a module here). All Photos' first page (20 photos and the total), 10,000 photos
of which 2,500 in limited posts, through WordPress on a SQLite site (median
of 7). The machine was shared and busy, so compare within a row:

| Viewer | Audiences off | Enforced |
| --- | --- | --- |
| Visitor | 41 ms (quiet) / 84 ms (busy) | 56 ms (quiet) / 115 ms (busy) |
| Member | 50 ms (quiet) / 90 ms (busy) | 76 ms (quiet) / 144 ms (busy) |

That was with an earlier form of the rule. Now a photo is left out when its
post is there and may not be seen: one lookup by key per photo, which ends at
the post's level when that is everyone. MySQL and MariaDB: see "Cost".

## In the form

- `bp_activity_post_form_options` 20 prints `select[name=buddy_extras_audience]`
  ("Who can see it:"; Nouveau "Seen by: …") with two lines under it: what the
  choice means (nothing for Everyone; "Site administrators can too" at My
  friends and Only me) and the mention warning. It starts at
  `audience_default` fitted to the place; after a post it goes back to it,
  never remembered. A refused post keeps it.
- The page carries the answers for the profile and every group of the member
  (up to 500; others count as locked), so changing "Post in" asks nothing.
  A level the new place lacks becomes the one `…_move()` gives, said in the
  second line and to screen readers. A private or hidden group hides the list
  and shows its sentence; the form then sends `grouponly`.
- Buddy Classic sends its own list of fields: the value is added through
  `buddyExtras.composer` (`onSubmit`, reset in `onPosted`). bp-legacy and
  Nouveau send the field themselves, also without JavaScript (bp-legacy).
- Mention warning: AJAX `buddy_extras_audience_mentions` (nonce
  `buddy_extras_audience`, 500 ms after typing stops, up to 20 names). It only
  answers "friend" and "in the group" for members the asker may interact with;
  unknown, blocked members and moderators are left out, so nothing is learned
  that the profile does not show. Members are named by their first name
  (`bp_get_user_firstname()`, as "What's new, Alice?"), by their display name
  when two mentioned share it.
- bp-legacy on a narrow phone: when "Who can see it:" and the list can't share
  a line, the script puts the words in the list ("Seen by: …").

## On a post

`bp_get_activity_action` 15 adds ` · My friends` (others see "Friends"),
` · Logged-in members`, ` · Group members`, ` · Only me` inside the line's last
paragraph, with the meaning for screen readers (and as `title`, except in
bp-legacy, whose `bp_activity_action()` keeps only classes). The dot and the
words never break apart. Nothing for
Everyone or for replies. Read from the primed column: no query per post.
Added while limited posts exist even with the module off.

## Changing it afterwards

`includes/audience/audience-edit.php`, `assets/js/audience-edit.js`; loaded
while the module is on. Only the author, only posts (a reply follows its
post), never a moderator for another member's post (a moderator uses
`buddy_extras_change_activity_audience( …, array( 'force' => true ) )`).

- **In Edit Activity's form**, through its hooks only
  (`docs/edit-activity-and-tabs.md`, "A field of your own"):
  `buddy_extras_edit_activity_fields` 90 prints the list after the other
  fields, before the message line and Save. The server sends what is
  allowed: a refused choice is a disabled option, and the line under the
  list says "You can’t choose Everyone or Logged-in members: Bob replied
  when only your friends could see this." (`…_edit_refusals()`). The data
  attribute carries the `note` of each smaller choice ("Bob replied and will
  no longer see this post."), shown with the meaning and the administrators'
  line once the choice differs from the present one. The mention warning
  follows the text (also the Rich Text Editor's surface) and the choice.
  A private group prints its sentence and no field.
- **Save**: `buddy_extras_edit_activity_prepare` 90 checks the choice again
  (`buddy_extras_activity_audience_check_change()`; somebody may have
  replied meanwhile). A refusal refuses the edit: the text is not saved
  either, and the script asks for the list again (AJAX
  `buddy_extras_audience_box`), so the present choice is selected and the
  new reason shown.
- **The order.** Smaller: made on `bp_activity_before_save` 1 for the very
  object Edit Activity saves (`…_edit_before()` keeps it with the object),
  after every check that can refuse the edit and before BuddyPress finds the
  mentions (10) and this module filters them (90, 95): a newly mentioned
  member who may not see the post gets no notice, count or email. If the
  change fails, the save is stopped. Bigger: made in
  `buddy_extras_edit_activity_store` 5, after the text; members mentioned
  for the first time who could not see the post before and can now are then
  told through BuddyPress (`bp_activity_at_message_notification()`, which
  never sends twice), asking BuddyPress's own filter as it would.
- **Without Edit Activity for the post** (module off, its time limit passed,
  a post it would not edit): the entry action `audience` ("Change who can
  see this", order 35, icon `visibility`). Its `show` asks no query (author,
  public group or profile, and `buddy_extras_edit_activity_user_can()` is
  false). It opens the list with Save and Cancel under the post's text
  (`buddy_extras_audience_box` with `form=1`), focus to the list and back to
  the button, Escape closes. `buddy_extras_audience_change` saves and gives
  the words for after the time (`buddy_extras_audience_mark_html()`), which
  replace the old ones without a reload; a refusal gives its reason and the
  list as it is now.
- Both AJAX actions: POST, logged in, nonce `buddy_extras_audience`, the
  member's own post; everything else is decided by
  `buddy_extras_change_activity_audience()`.
- The list fits its column with the post form's measure
  (`buddyExtras.audience.wantsList()`, `.overflows()`): the words go in the
  list ("Seen by: …") in Nouveau, on a Buddy Classic phone (the post form's
  full-width look) and wherever the label and the list can't share a line
  (bp-legacy phones, the single post page); then the list may shrink and is
  never wider than its column. Measured again on resize.
- The post form's script shares its lines through `buddyExtras.audience`
  (`meaning()`, `warningText()`, `lookup()`, `mentioned()`); its data is
  `window.buddyExtrasAudience` (every list) and
  `window.buddyExtrasAudienceForm` (only with a post form,
  `buddy_extras_audience_enqueue_script( true )`).
- Members are named as in the post form's warning (first name; display
  name when two share one), by `buddy_extras_activity_audience_names()`,
  which the REST errors use too.
- Tests: `test-audience-edit.php`, `feature-audience-edit.spec.js`.

## Other modules

Each keeps to the rule through the public functions above; its own note has
a section "Who may see a post (1.6.0)" (`bookmarks.md`, `pinned-posts.md`,
`polls.md`, `trending.md`, `sharing.md`, `hashtags.md`, `feed.md`).

- The Wall and the News Feed: both id queries add the fragment, and the News
  Feed uses the unhidden fragment in place of `hide_sitewide = 0`, so friends
  see their friends' limited posts there. While no audience counts the SQL is
  what it was.
- Bookmarks, Polls: saving, the Saved list, the poll, its results and voting
  ask `buddy_extras_user_can_see_activity()`. A bookmark of a post closed
  later stays stored but is not shown or counted until the post opens again.
- Pinned Posts: only a post for everyone is pinned to the site stream; a
  post made smaller loses its site pins. A pin to one's own profile may be
  limited and is shown only to those who may see the post.
- Trending: only posts for everyone are ranked; the ranking is dropped on
  `buddy_extras_activity_audience_changed`.
- Hashtags: `buddy_extras_hashtags_suggest()` counts only what the viewer may
  see (one query); the tag page is BuddyPress's own query.
- Sharing: only a post for everyone can be shared; a share is public; the
  card of an original limited later is closed.
- Following, the Activity Feed, Reactions and Moderation use BuddyPress's own
  queries or READ, and needed nothing.

## What can't be closed

- An email, push message or feed reader's copy that went out before the
  audience became smaller. Read notices stay; their link leads to the check.
- Queries on the activity table by other plugins that use neither
  BuddyPress's functions nor `hide_sitewide`.
- With Buddy Extras off, limited posts are only hidden from streams: whoever
  has the address can read them, and the author's friends can't find them.
- Photo files have addresses of their own: whoever has a file's address can
  open it. Every page, listing and API leaves the photo out (see "Photos").
- BuddyPress's `bp_activity_add_user_favorite()` has no hook to refuse; its
  handlers all ask READ first.
- Posts made on a member's profile before 1.6.0 carry no mark of it, so
  "Only me" is offered when changing them.

## Cost

The rule is one condition, checked only for rows that are not for everyone.
The viewer's friends and groups are sets the database works out once per
query (`IN ( SELECT … )`), and so are the few posts that were hidden before
they were limited. They are sub-selects and not lists of ids, so a statement
does not grow with the friends (tested with 5,000) and there is no limit to
their number. Whether a group is public is looked up by key per group post,
and so is the post of a reply: as one value, not as an `EXISTS`, which MariaDB
turns into a set of the whole activity table. A list without replies leaves
the part about replies out. BuddyPress reads every row that passes to count
and sort them, with or without the rule. When other code filters
`buddy_extras_visibility_sql`, the layer's own fragment is used instead.

Measured on MySQL 8.4 and MariaDB 11.8 (512 MB buffer pool): 20,000 members,
300,000 posts and replies, 20,000 photos, a member with 300 friends and 20
groups. Time in the database per list; "before" is the rule as it was first
written.

| 30 % limited | MySQL: 1.5.0 | before | now | MariaDB: before | now |
| --- | --- | --- | --- | --- | --- |
| Member: stream, page and total | 1,550 ms | 2,390 ms | 2,060 ms | 490 ms | 390 ms |
| Member: All Photos, page and total | 5,390 ms | 5,990 ms | 1,000 ms | 1,040 ms | 510 ms |
| Member: albums | 1,450 ms | 1,450 ms | 20 ms | 300 ms | 100 ms |
| Visitor: stream, page and total | 1,510 ms | 1,610 ms | 1,580 ms | 310 ms | 120 ms |
| Visitor: All Photos, page and total | 570 ms | 890 ms | 710 ms | 550 ms | 250 ms |

The machine was very busy, so compare within a row and a server. MySQL is
processor time of the server for the statements, asked in turn. MariaDB is
time waited for all queries of the list, the two versions right after each
other.

The statement of the first page alone takes a few milliseconds on both servers. What takes
time on a big site is the total, which BuddyPress counts over the whole
table; the rule adds to it because it is asked of every limited post. The
query counts are up to six higher once limited posts exist, whatever the
number of posts shown.

Adding the column and its index to 1,000,000 posts took under half a second and
about 2 seconds on MySQL 8.4, under half a second and about 3 on MariaDB 11.8.
Both run without locking: a visitor who read or wrote meanwhile waited 0.3
seconds at most.

Measured on 20,000 rows, 5,000 limited, in SQLite itself: the directory's
first page took 9 to 12 ms without the rule, and about 13 to 25 ms with it,
also for a member with 50 friends. Through WordPress the SQLite drop-in adds
the time it takes to translate the longer SQL; MySQL and MariaDB have no such
step.
