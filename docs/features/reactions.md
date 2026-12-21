# Reactions (`includes/reactions/`)

Developer notes for the Reactions module (roadmap `REA-01` to `REA-06`,
`NTF-03`). Members react to posts and replies with one of several emoji; the
author is notified. Module id `reactions`, label "Reactions", off by default,
experimental, since 1.5.0. Guide page: [`../user-guide/reactions.md`](../user-guide/reactions.md).

| File | What | Loaded |
| --- | --- | --- |
| `module.php` | The registration; the settings page's render callback | always (registry) |
| `reactions-data.php` | Types, the model, summary and list, the sync check, the unfavorite listener, My Favorites without replies | with BuddyPress, module on or off |
| `reactions-notifications.php` | The `reaction` event, sending, removing, marking replies read, the email | with BuddyPress, module on or off |
| `reactions-admin.php` | The types form and its `admin-post` handler | in wp-admin |
| `reactions-functions.php` | The entry action, the summary line, the Wall filter, AJAX, assets | module active |
| `assets/js/reactions.js`, `assets/css/reactions.css` | Picker, long press, hover, keyboard, dialog, state after BuddyPress's like request | screens with entries, for members (interface layer) |

## Data model (`REA-06`)

- **Every reaction is a BuddyPress favorite** (user meta `bp_favorite_activities`,
  activity meta `favorite_count`). `favorite_count`, My Likes / My Favorites,
  BuddyPress's screens, REST, the Wall and Buddy Classic keep working; switching
  the module off leaves plain likes.
- The kind is a content relation of type **`reaction`** (object types
  `activity` and `activity_comment`, single-valued, value = the reaction key,
  sanitised with `sanitize_key`), registered by the module.
- **A favorite without a `reaction` row is a `like`.** A like is never stored as
  a row, so existing likes need no migration.
- React: the row (unless `like`), then the favorite through
  `bp_activity_add_user_favorite()` if missing (the row comes first so the
  favorite's notification and email read it; on failure the row is removed).
  Change: the row only. Remove: `bp_activity_remove_user_favorite()`.
- A favorite removed by any path takes its row (`bp_activity_remove_user_favorite`,
  hooked whenever BuddyPress loads, so also while the module is off).
- `buddy_extras_reactions_orphans()` / `buddy_extras_reactions_in_sync()`: no
  reaction row without its favorite, and the likes mirror in sync
  (`buddy_extras_relations_likes_in_sync()`).

### Replies

Reacting to a reply favorites the reply's id. BuddyPress's favorites scope
forces `display_comments`, so My Favorites would list a reply as a post, and
`bp_get_total_favorite_count_for_user()` would count it.
`buddy_extras_reactions_favorites_scope_without_replies()` (on
`bp_activity_set_favorites_scope_args`, priority 20) removes reply ids from the
`id IN (…)` clause wherever it is nested (another filter nests the clauses for
logged-in viewers), and the count filter subtracts them. Both load with the
data file, so they also apply while the module is off.

## Types (`REA-01`, `REA-04`)

`buddy_extras_reactions_known_types()` (filter `buddy_extras_reactions_known_types`):
`like` 👍, `love` ❤️, `haha` 😂, `wow` 😮, `sad` 😢, `angry` 😡, plain Unicode.
The site's choice is the option **`buddy_extras_reactions_types`**
(`order`, `enabled`, `labels`; not autoloaded), saved by its own
`admin-post` handler (`buddy_extras_reactions_save`, `manage_options` + nonce),
not through `options.php`: the settings group would then empty the option
whenever another tab is saved. `like` is always offered. A type that is not
offered is refused by `buddy_extras_reactions_react()` (unless it is already
the member's reaction) but still shown wherever it was used. On a position
tie, the type whose number the owner changed goes first.

## Interface (`REA-01`, `REA-02`, `REA-03`)

- **Posts.** The Like/Favorite button stays the pack's (Legacy `a.fav`/`a.unfav`,
  Nouveau's icon button) or Buddy Classic's (Wall's "Like"/"Unlike"); one
  click is one like through their own request, untouched. The module registers
  the entry action `reactions` (order 1, `where` both, `render`), which prints a
  `span.buddy-extras-reactions` with a hidden disclosure button
  (`.buddy-extras-reactions__toggle`, `aria-expanded`, labelled "Choose a
  reaction (yours: …)", showing the member's emoji). The script shows it and
  moves it right after the Like button (after Nouveau's `.generic-button`).
  The picker opens from it (click, Enter/Space), on hover of the Like button
  (500 ms) and on a long press (450 ms, the following click is swallowed).
  Arrow keys, Home/End, Escape (focus back to the button).
- A member's **first** reaction other than a like on a post is sent as a click
  on the pack's Like button, then the reaction is set when that request
  completes (`ajaxComplete` on `activity_mark_fav`), so the pack's button
  changes exactly as it always does. Everything else goes through
  `wp_ajax_buddy_extras_react`. After any `activity_mark_fav`/`unfav` request
  the script asks `buddy_extras_reactions_state` and updates the button and the
  summary.
- **Replies** (no favorite button in BuddyPress): the module's own
  `button.buddy-extras-reactions__main` ("Like", or "😮 Wow", `aria-pressed`),
  the disclosure button and a compact summary.
- **Summary**: printed on `bp_before_activity_entry_comments` (both packs and
  Buddy Classic's templates), always (hidden while empty, for the script), the
  top three emoji and "N" / "You" / "You and N others" (`_n`), a button that
  opens a native `<dialog>` with the list per type, 20 a page
  (`buddy_extras_reactions_members`). Logged-out visitors see the counts as text.
  The line has a fixed min-height and tabular figures; with bp-legacy and a
  default theme it is indented like the Wall's line, with Buddy Classic it
  takes the margin of the theme's `.activity-meta` (the script copies it).
- **The Wall's line**: new filter `buddy_extras_wall_likes_html` in
  `buddy_extras_wall_get_likes()` (its own commit); the module returns `''`
  while it is active, so its summary takes the line's place (also in the
  Wall's like/unlike JSON that Buddy Classic's script inserts). With the
  module off the line is unchanged.
- **Photo viewer**: out of scope. Its heart button toggles the favorite as
  before, i.e. a like (or, on a post with a reaction, takes the reaction back).

## Gates

- AJAX: logged in, nonce `buddy_extras_reactions`, the item exists and
  `bp_activity_user_can_read()`; setting a reaction also needs
  `buddy_extras_can_interact( $member, $author, 'react' )`. The plain like
  through the pack's button is BuddyPress's (not gated here; the block layer
  decides whether to filter it).
- **Counts and lists** leave out `buddy_extras_hidden_member_ids( $viewer )`
  (blocks either way and mutes). Decision: the total a viewer sees is the
  number of reactions they could list, so a hidden member is never revealed
  by "3" next to a list of two. Two viewers can see different totals.
  `favorite_count` itself is BuddyPress's and unchanged.
- Notifications go through the service (self, module active, gates, member
  preference).

## Reading a page at once

`buddy_extras_reactions_prime()` (on `bp_has_activities`, while the module is
active) collects the posts of the loop and all their replies and passes them to
the relations layer's `buddy_extras_content_relations_prime()`: the counts and
the viewer's own reactions come in two queries for the posts and two for the
replies, however many there are. Without it every button and summary asked for
itself. Code that prints reactions outside an activity loop calls
`buddy_extras_content_relations_prime( $object_type, $ids, $user_id )` first.

## Notifications (`REA-05`, `NTF-03`)

Event `reaction` (component `buddy_extras`, action `reaction`, item type
`activity`, context `react`, grouped, email type `buddy-extras-reaction`, web
on and email off by default). Sent on `bp_activity_add_user_favorite` (every
path: a plain like with the module on notifies too) to the item's author,
`item_id` = the post or reply, `secondary_item_id` = the member. Not sent
again when the reaction changes: the text is built when shown from the
member's current reaction ("Bob reacted 😂 to your post" / "… to your reply").
Grouped: "Bob, Carol and 3 others reacted to your post" (linking to the item
when all unread ones are about one item, else "… reacted to your posts" and
the notifications screen). Deleted on `bp_activity_remove_user_favorite` and
with the item (the service). Marked read on the post's page, also for its
replies (`buddy_extras_reactions_mark_comments_read`).

## Hooks added

- Filter `buddy_extras_reactions_known_types` (types).
- Filter `buddy_extras_reactions_show( $show, $activity, $user_id )`.
- Action `buddy_extras_reaction_set( $user_id, $activity_id, $reaction, $previous )`.
- Filter `buddy_extras_wall_likes_html( $html, $activity_id, $count )` (in the Wall).

## Not built

- Reactions in the photo viewer (its heart stays a like).
- A no-JavaScript way to choose a reaction other than a like (the plain like
  still works without JavaScript through BuddyPress's link; the disclosure
  button is hidden without JavaScript).
- Reactions on bbPress topics and replies, and in REST responses.
