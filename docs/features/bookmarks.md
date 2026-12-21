# Bookmarks (`bookmarks`, roadmap ACT-08)

Developer notes. Members save posts to read later, privately. User guide:
[`../user-guide/bookmarks.md`](../user-guide/bookmarks.md). Since 1.5.0, off by
default, experimental.

## Files

| File | What |
| --- | --- |
| `includes/bookmarks/module.php` | The registration. `load` always requires the functions and registers the relation type (so the export names bookmarks while the module is off); hooks only while active. No settings, no tab, no options, no table. |
| `includes/bookmarks/bookmarks-functions.php` | Data, permissions, the Saved tab and scope, the button, the AJAX and no-JavaScript handlers. |
| `assets/js/bookmarks.js` | Handle `buddy_extras_bookmarks` (depends on `buddy_extras_entry_actions`): the toggle through admin-ajax. |
| `assets/css/bookmarks.css` | Handle `buddy_extras_bookmarks`: Nouveau's icon becomes a tick when saved. |
| `tests/integration/features/test-bookmarks.php`, `tests/e2e/specs/feature-bookmarks.spec.js` | Tests. |

## Storage

A content relation of type `bookmark` (single-valued, value `''`) on object
type `activity`, through the relations layer. Nothing else is stored. The
relations layer removes the rows of deleted posts and members, exports them
(group "Saved posts", `buddy-extras-relations-content-bookmark`) and erases
them.

## How it works, and the decisions

- **Who may save.** `buddy_extras_bookmarks_can_save( $activity, $user_id )`
  (filter `buddy_extras_bookmarks_can_save`): logged in, a post (not
  `activity_comment`), not spam, and visible to them by
  `buddy_extras_bookmarks_user_can_see()`: their own post; moderators
  anything; nobody's post hidden from them (`buddy_extras_member_hides()`);
  a group post when `buddy_extras_visibility_group_allows()`; otherwise not
  `hide_sitewide`. Unsaving is always allowed.
- **The Saved tab** is a subnav `saved` under Activity, registered on
  `bp_setup_nav` only when `bp_is_my_profile()`, so it does not exist on
  anyone else's profile (moderators included). Its screen loads
  `members/single/home`, whose loop asks BuddyPress for the scope `saved`
  (the scope comes from the current action, also in AJAX requests, which
  BuddyPress sets up from the referer). Both packs' loaders, Load More and
  pagination are BuddyPress's own.
- **Scope `saved`** (`bp_activity_set_saved_scope_args`): the member's
  bookmarked ids are resolved first to the posts they may still see
  (`buddy_extras_bookmarks_visible_ids()`, one query for the rows, filter
  `buddy_extras_bookmarks_visible_ids`), then passed as `id IN (...)` with
  `show_hidden` (as BuddyPress's favorites scope does). So a post that
  became invisible (left a hidden group, blocked, spam, deleted) is not in
  the query at all: no gap on a page, totals right. Anyone but the
  profile's owner gets `IN (0)`.
- **Order: newest saved first.** `bp_activity_paged_activities_sql` swaps
  BuddyPress's `ORDER BY a.date_recorded, a.id` for a `CASE a.id WHEN …`
  over the saved order (portable: `FIELD()` is MySQL only, the local sites
  run SQLite). The SQL is part of BuddyPress's query cache key, so the
  cache follows.
- **Empty state.** Both packs print BuddyPress's "Sorry, there was no
  activity found. Please try a different filter."; after the Saved query a
  `gettext` filter swaps that one string for the module's own.
- **The button** is an entry action `bookmark` (order 40: after Edit 10,
  Album 20, Tag 30; Pin is 45 and 46; Report can take 50+), label
  Save/Saved, icon `book-alt`, `aria-pressed`. Its `href` is a working
  no-JavaScript link (`?buddy_extras_bookmark=ID&buddy_extras_save=1|0&_wpnonce`
  on the activity directory, handled on `bp_actions`, then back to the
  referer with a message). The script posts `buddy_extras_bookmark` to
  admin-ajax (nonce `buddy_extras_bookmark_{id}`), answer `{ saved }`, and
  puts the state back on a refusal. On the Saved tab an unsaved entry stays
  until the next load, with its button back on **Save** (so a mistaken
  click can be undone and focus is not lost).
- **Private.** No notification, no count, no public trace. The relations
  layer's `like` mirror is untouched.

## Hooks added

- Filters `buddy_extras_bookmarks_can_save`, `buddy_extras_bookmarks_visible_ids`.
- Action `buddy_extras_bookmarks_screen` (the Saved screen loads).

## Not built

- Collections (named lists of saved posts) and saving replies, topics or
  photos. The relation's object types allow them later.
- A Saved item in the Toolbar's account menu.

## Who may see a post (1.6.0)

Saving asks `buddy_extras_user_can_see_activity()` and, for `hide_sitewide`,
`buddy_extras_activity_is_hidden()` (a limited post carries `hide_sitewide = 1`
for its audience only). The Saved list primes the audiences of the whole list
in one query and leaves out a post the member may no longer see; the bookmark
itself stays in the relations table, so the post is back when it opens.
