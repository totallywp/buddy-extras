# Sharing (module `sharing`)

> **Moved.** This module is in Buddy Extras Pro (`totallywp/buddy-extras-pro`) since the split ([`../pro.md`](../pro.md)), and
> its notes are kept up there. This copy is not.

Developer notes. Roadmap row `ACT-09` (activity sharing and reposting with
attribution). Since 1.5.0, experimental, off by default.

A member shares another member's public post to their own profile, with a few
words of their own. The original is shown inside the share as a quoted card,
live, with its author credited, and its author is told.

## Files

| File | Loaded | What |
| --- | --- | --- |
| `includes/sharing/module.php` | always (registry) | The registration: switch, requirement (`activity`), the loader, the personal data exporter and eraser (closures that answer "nothing" without BuddyPress). No settings, options or tables. |
| `includes/sharing/sharing-functions.php` | `bp_include`, module on or off | The rules (what may be shared, who may see an original), sharing, the count and its upkeep, who shared, the `share` notification and its email, personal data. |
| `includes/sharing/sharing-display.php` | module on | The activity type (filter label, action text per viewer), the Share entry action, the card of the original, the assets. |
| `includes/sharing/sharing-front.php` | module on | The dialog's AJAX actions, the plain form page and its `admin-post.php` handler. |
| `assets/js/sharing.js`, `assets/css/sharing.css` | BuddyPress pages, module on | The dialog (logged-in members, with the Share button); the card (everyone) and the dialog's and form page's layout. |

## Data

A share is an activity:

| Column | Value |
| --- | --- |
| `component` | `activity` |
| `type` | `buddy_extras_share` (`BUDDY_EXTRAS_SHARE_TYPE`) |
| `user_id` | the sharer |
| `item_id` | the original activity |
| `content` | the sharer's own text (optional, at most 1000 characters), saved through BuddyPress's own filters (`bp_activity_add()`) |
| `action` | "A shared B’s post" at the time of sharing; rebuilt for each viewer while the module is on |
| `hide_sitewide` | 0 |

Nothing of the original is copied. The count is the activity meta
`buddy_extras_share_count` on the original (no row when 0).

New stored names: the activity type `buddy_extras_share`, the activity meta
`buddy_extras_share_count`, the notification event `share` (component
`buddy_extras`, action `share`), its email type `buddy-extras-share`, and the
preferences `buddy_extras_notify_share_web` / `_email` (user meta, the
service's). No option, no table, no capability.

## Rules

### What may be shared

`buddy_extras_sharing_cannot_share( $user_id, $activity )` returns the reason,
or `''` (filter `buddy_extras_sharing_cannot_share`):

| Reason | When |
| --- | --- |
| `inactive` | the module is off |
| `login` | a visitor |
| `missing` | no such post (replies are not found either), or a share whose original is gone |
| `private` | the post is not public, or the member may not see it (below) |
| `own` | the member's own post |
| `blocked` | `buddy_extras_can_interact( $sharer, $author, 'share' )` says no |
| `shared` | the member has shared it already |

"Public" (`buddy_extras_sharing_is_public()`, filter of the same name): of a
type in `buddy_extras_sharing_types()` (filter `buddy_extras_sharing_types`;
default `activity_update` and `new_blog_post`; replies and shares are always
left out), not spam, not `hide_sitewide`, not in a group that is not public,
and audience `public` in the visibility layer's storage
(`buddy_extras_get_activity_audience()`; everything is public until an
audience feature stores something).

A share of a share shares the original (`buddy_extras_sharing_resolve()`).

### Who sees the original inside a share

`buddy_extras_sharing_original_visible( $original, $viewer_id )` (filter of
the same name), asked for **every viewer at display**: the original is still
public (the rule above), `bp_activity_user_can_read( $original, $viewer )`
(BuddyPress's check, which other features filter), and the author is not
hidden from the viewer (`buddy_extras_member_hides()`: blocks and mutes). A
share therefore never widens the original's audience: a post that becomes
hidden, moves into a group that turns private, is deleted or marked spam, or
whose author the viewer blocked, shows "This post is no longer available"
to that viewer, the same note in every case, so nothing is learnt about a post
one may not see. The action text then says "A shared a post", without the
author's name.

Moderators get no exception here: a hidden original is not shown inside a
share to anyone; they can open the original itself.

## Display

- **The card** is printed on `bp_activity_entry_content`, after the sharer's
  text, in Legacy, Nouveau and Buddy Classic (all fire it for the entry). It
  is the author's avatar and name (linked to the profile), "Posted <time
  ago>" linking to the original, the original's text through BuddyPress's
  own `bp_get_activity_content_body` filters (mentions, embeds, the
  excerpt with BuddyPress's "Read more", Edit Activity's "Edited" marker,
  the photo grid of Buddy Media), and whatever modules print on `bp_activity_entry_content`
  for the original (the grid of a photo post without text; polls and link
  cards will come through the same hooks, with no special case here).
  While it renders, the loop's current activity is the original (so the
  filters that read the loop see it), then the share again. The card prints
  no entry actions: no nested Like, Edit or Share buttons, no duplicate ids.
- **"Read more"** inside the card keeps BuddyPress's excerpt and words but its
  class is changed (filter `bp_activity_truncate_entry` while the card
  renders), so it is a plain link to the original's page: both packs'
  scripts would otherwise load the full text into the share's own entry
  (Nouveau) or into nothing (Legacy, which looks the entry up by id).
- **The Share button** is the interface layer's entry action `share`
  (order 40, icon `share`), with the count, `aria-pressed` and "Shared"
  once the viewer has shared, `aria-haspopup="dialog"`, and as `href` the
  plain form page. It shows for members who may share the post, who shared
  it already, or for the author when it has shares (to open the list). On a
  share it acts on the original (count, state and dialog are the
  original's). Not for visitors.
- **The dialog** (`sharing.js`, native `<dialog>`, focus kept inside and
  returned to the button) asks the server what to show (`buddy_extras_share_info`),
  offers the text field and "Share to: My profile", shares
  (`buddy_extras_share`) and updates every Share button of the same
  original without a reload; it lists "Shared by" (at most 50, newest first,
  without members hidden from the viewer). It does not insert the new share
  into the stream: it links to it ("See your share").
- **Without JavaScript** the button opens `?buddy_extras_share=<id>`: the
  original, the same form and list, posting to `admin-post.php`
  (`buddy_extras_share`, nonce), then back to the page with BuddyPress's
  message "Shared to your profile.". With Nouveau the stream itself needs
  JavaScript, as for BuddyPress's own buttons.
- Likes, replies and other entry actions on a share work as on any post.

## Counts

`buddy_extras_sharing_recount( $original_id )` counts the shares that are not
spam and stores the number. It runs on `bp_activity_after_save` for a share
(new, edited, marked spam or not) and on `bp_activity_after_delete` for
deleted shares (one, the member's when a member is deleted, the personal
data eraser), whether or not the module is on. The count is the same for
every viewer (as BuddyPress's favorite count); the list of names leaves out
members hidden from the viewer.

## Notifications

Event `share` on the service: `module` `sharing`, `item_type` `activity`,
item = **the share**, secondary item = the sharer, `group` true ("A, B and 3
others shared your posts"), `context` `share`, web on and email off by
default (a Yes/No on Settings > Email while the module is on). Because the
item is the share, the service deletes the notification with the share and
marks it read when the author opens the share (the notification's link). The
gate and the author's mutes apply as for every event.

## Decisions

- **One's own post cannot be shared**: it is on one's profile already, and
  a self-share would inflate the count. The author still gets the button
  when the post has shares, to see who shared.
- **One share per member and post.** A second share would only repeat the
  first in followers' streams; the button turns into "Shared".
- **Deleting the original keeps the shares** with the "no longer available"
  card: deleting them would destroy the sharers' own text and the replies
  and likes on their shares.
- **Sharing to a group is left out.** BuddyPress's group streams need
  `component` `groups` with the group in `item_id`, which conflicts with
  `item_id` = the original; doing it right means a second storage shape.
  The dialog shows "Share to: My profile" so a later group option fits.
- **Profile only, not "followers and friends" lists**: a share is an
  ordinary activity, so it reaches whoever sees the member's activity
  (friends, followers through Following's scope, the site-wide stream).
- **Module off**: existing shares stay in the stream as plain entries:
  their stored action ("A shared B’s post", linking the names) and the
  sharer's text, without the card; the post's own page checks access as
  usual. No card code runs, no script or style loads, no query is added.
- **Feeds and REST** carry the share's own text only (the card is not part
  of `bp_get_activity_content_body` for the share), so nothing of the
  original leaks there; the integration test checks both.
- **No settings page**: the only choice so far, the list of types, is a filter.
- **External sharing** (to other sites or networks) is out of scope.

## Hooks

Filters: `buddy_extras_sharing_types`, `buddy_extras_sharing_is_public`,
`buddy_extras_sharing_original_visible`, `buddy_extras_sharing_cannot_share`,
`buddy_extras_sharing_card_html`, `buddy_extras_sharing_notification`.
Action: `buddy_extras_sharing_shared( $share_id, $original, $user_id )`.

## Tests

- `tests/integration/features/test-sharing.php`: registration, module off,
  each rule, the block gate, sharing, a share of a share, notifications
  (single, grouped, removed with the share, email off by default), the card
  and action text per viewer (blocked, visitor, edited original, hidden after
  sharing, a group turned private, deleted original), the list without
  hidden members, feed and REST content, counts through deletion of a share
  and of a member, export and erasure.
- `tests/e2e/specs/feature-sharing.spec.js`: the flows in the browser (see
  the file's header), in `legacy`, `nouveau` and `classic`, desktop and phone.

## Who may see a post (1.6.0)

Only a post for everyone can be shared (`buddy_extras_sharing_is_public()`
asks the audience), so a friend can not share a post for friends either. A
share is itself for everyone: the audience module sets levels only on
`activity_update`, and there is no choice for a share. Once the original is
limited, every share's card says it is no longer available, to everybody
(also the author's friends): the card asks `buddy_extras_sharing_is_public()`
first.
