# Polls (`CMP-08`)

> **Moved.** This module is in Buddy Extras Pro (`totallywp/buddy-extras-pro`) since the split ([`../pro.md`](../pro.md)), and
> its notes are kept up there. This copy is not.

Developer notes for the Polls module (`includes/polls/`, since 1.5.0,
experimental, off by default). User guide: [`../user-guide/polls.md`](../user-guide/polls.md).

A member adds a poll to a post with a composer tool; members who can see
the post vote; everyone who can see it sees the results.

## Files

| File | What |
| --- | --- |
| `includes/polls/module.php` | Registration: settings `polls_max_options` (2–10, default 10), `polls_change_vote` (default on), `polls_show_voters` (default off); tab `polls` (order 60, with the other feature modules); load order 70. No options or tables of its own. |
| `includes/polls/polls-functions.php` | Loaded whenever BuddyPress is: the `vote` relation type, building and reading a poll, the rules, voting, closing, results, changing options. |
| `includes/polls/polls-display.php` | Loaded while active: the hooks, the markup under a post, the priming, the assets, the entry action and the composer tool. |
| `includes/polls/polls-actions.php` | Loaded while active: creating with a post, AJAX and no-JavaScript voting and closing, the Edit Activity integration. |
| `includes/polls/polls-settings.php` | Loaded always (`load_always`): the settings page. |
| `assets/js/polls.js`, `assets/css/polls.css` | Handles `buddy_extras_polls` (script, footer, jQuery) and `buddy_extras_polls` (style). |

## Stored data

- **Activity meta `buddy_extras_poll`** on the post (`activity_update`):
  `version` (1), `options` (list of `id` + `label`; ids are 8 random
  lowercase letters and digits, stable, unique in the poll), `multiple`
  (bool), `results` (`after` or `always`), `closes` (GMT timestamp, 0 =
  never), `closed` (GMT timestamp of an early close, 0 = open). The post's
  text is the question; nothing of the poll is in the content.
- **Votes**: content relations (`includes/core/relations/`) of type `vote`
  on object type `activity`, value = option id, one row per chosen option.
  The type is registered `multiple` (several values per member and post)
  with the label "Poll votes"; `buddy_extras_polls_vote()` keeps a
  single-choice poll at one row per member (adds the new choice, then
  removes the others).
- No option, no table, no capability, no notification event.

## How it works, and the decisions

**Creating.** The composer tool `poll` (order 30, after Buddy Media's photo button) opens
a form inside the post form (built by `polls.js` in `onOpen`, each time
with Nouveau). Its fields have no `name`, so neither pack sends them by
itself; `onSubmit` sends the poll as one JSON field `buddy_extras_poll`
with `post_update`. On the server `buddy_extras_polls_check_post_update()`
runs at `wp_ajax_post_update` priority 0, before BuddyPress's handler (and
the Wall's and Buddy Media's at 1), and refuses the whole post in the pack's
format (Legacy `-1<div id="message">…`, Nouveau `success: false`) when the
poll is bad. *Why*: a refused poll after the post was saved would leave a
post without its poll. The poll is stored on `bp_activity_posted_update` /
`bp_groups_posted_update` (the Wall posts through the same functions), only
in an AJAX request and only for the current member. `onReset` replaces the
panel with a fresh one, so a half-built poll never rides along with the
next post.

**Rules.** `buddy_extras_polls_vote_refusal()`: module active, post has a
poll, voter logged in, voter can see the post
(`buddy_extras_polls_user_can_see()`: BuddyPress's group rules for private
and hidden groups and bans, spam, `hide_sitewide`, moderators see all, then
`buddy_extras_member_hides( $voter, $author )`; filter
`buddy_extras_polls_user_can_see`), `buddy_extras_can_interact( $voter,
$author, 'poll' )`, poll open. The relations layer's veto filter applies
too. Closed polls refuse server-side, whatever the page shows.

**Results** are whole percentages of all votes (choices), rounded with the
largest-remainder method so they add up to exactly 100 (ties to the
earlier option). A multiple-choice poll shows "N votes from M members"
(M from `buddy_extras_content_relation_users()`). *Decision*: share of
votes rather than share of voters, so the bars always add up.

**Who sees results**: after voting, once closed, with "results before
voting", and always the poll's author (*decision*: the author needs to
see how it goes to decide on closing early). Names of voters are never
shown, except to the author with `polls_show_voters` on; voters are told
above the Vote button while that setting is on.

**Display** is printed from the meta on `bp_activity_entry_content`
(priority 9), in every entry template (both packs, Buddy Classic, single
post, group, the Wall, Edit Activity's re-rendered entry). Counts and the
viewer's votes are primed per page on `bp_has_activities` (two queries for
the page). The markup is a `form` with a `fieldset`/`legend` and real
radio buttons or checkboxes while the viewer can vote, a `div` otherwise;
a `role="status"` live region outside the replaced part is told the
results after a vote. Numbers use tabular figures in a fixed-width column
(own line below 600px) so changing counts do not move the layout; the
chosen option is marked by text ("Your vote") and a thicker border, not
colour alone.

**Voting** without a reload: `admin-ajax.php?action=buddy_extras_poll_vote`
answers the poll's new inside and the announcement; focus moves to the
poll. Without JavaScript the same form posts to `admin-post.php` and
redirects back to the page (`#buddy-extras-poll-ID`) with a BuddyPress
message. Nonce: `buddy_extras_poll_{activity_id}`. *Decision*: no
JavaScript fallback for creating a poll (Legacy's no-JS form posts without
it; Nouveau's form needs JavaScript anyway).

**Closing early**: entry action `poll-close` ("Close poll", order 50,
module `polls`, shown to the author and moderators while open); its
`href` is a nonce'd `admin-post.php` link for no-JavaScript use.

**Editing** (Edit Activity): `buddy_extras_edit_activity_form` gets the
option fields before the first vote and a note after it; Edit Activity
sends them with every other named field of its form (no script of Polls
takes part); `wp_ajax_buddy_extras_edit_activity_save`
priority 1 refuses an empty text or changed options once there is a vote;
`buddy_extras_activity_edited` saves changed options (ids kept for options
that stay).

**Module off**: the data files still load (relation type, personal data,
cleanup); nothing is printed or loaded, votes are refused, the meta and
the votes stay. The post reads as a normal post.

## Hooks

- Actions: `buddy_extras_poll_created( $activity_id, $poll )`,
  `buddy_extras_poll_voted( $activity_id, $user_id, $choices, $before )`,
  `buddy_extras_poll_closed( $activity_id, $user_id )`.
- Filters: `buddy_extras_polls_user_can_see( $can, $activity, $user_id )`,
  `buddy_extras_polls_body_html( $html, $activity, $user_id, $poll )`.

## Left out

- The notification "your poll closed" (optional in the brief): not built.
  A poll that closes by time has no event to hang it on without a
  scheduled job; closing early is the author's own act.
- Changing the closing date, "several choices" or "results before voting"
  after posting (only the options, before the first vote).
- Creating a poll without JavaScript.
- Polls in replies and in bbPress (the composer layer has no toolbar
  there).

## Tests

- `tests/integration/features/test-polls.php`: registration, bad input,
  the real post_update path, voting rules (visitor, hidden group, a block
  both ways, the `poll` gate, closed, expired, change of vote and its
  setting, several choices, unknown options), percentages, closing rights,
  markup per viewer, editing, cleanup (deleted post and member), personal
  data, module off.
- `tests/e2e/specs/feature-polls.spec.js`: the flows in the brief in
  classic, legacy and nouveau, desktop and (main flow) phone.

## Who may see a post (1.6.0)

`buddy_extras_polls_user_can_see()` asks `buddy_extras_user_can_see_activity()`
and `buddy_extras_activity_is_hidden()`: the poll, its results, voting and
the AJAX answers follow who may see the post.
