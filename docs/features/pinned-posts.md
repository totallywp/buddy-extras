# Pinned Posts (`pinned_posts`, roadmap ACT-07)

Developer notes. User guide: [`../user-guide/pinned-posts.md`](../user-guide/pinned-posts.md).
Since 1.5.0, off by default, experimental. Group pinning is `GRP-02` (not built).

## Files

| File | What |
| --- | --- |
| `includes/pinned-posts/module.php` | The registration, its settings and the settings page (`communitykit_pinned_posts_render_tab()`, tab `pinned-posts`, order 70). `load` always requires the functions and registers the relation type and the spam cleanup; display and buttons only while active. |
| `includes/pinned-posts/pinned-posts-functions.php` | Data, permissions, limits, the stream changes, the label, the buttons, the AJAX and no-JavaScript handlers. |
| `assets/js/pinned-posts.js`, `assets/css/pinned-posts.css` | Handles `communitykit_pinned_posts`. The style (with `dashicons`) loads on BuddyPress screens for visitors too (the label). |
| `tests/integration/features/test-pinned-posts.php`, `tests/e2e/specs/feature-pinned-posts.spec.js` | Tests. |

## Settings (in `communitykit_settings`)

| Key | Default | What |
| --- | --- | --- |
| `pinned_posts_site` | `true` | Moderators pin to the site stream. |
| `pinned_posts_site_limit` | `1` | Posts the site stream holds, 1 to 5. |
| `pinned_posts_profile` | `true` | Members pin one own post to their profile. |

## Storage

A **multi-valued** content relation `pin` on `activity`; the value is the
place (`site`, `profile`; `sanitize_value` refuses anything else; `group`
later for GRP-02, with the row's member being the group admin and the group
id coming from the activity's `item_id`). For `site` the row's member is the
moderator who pinned it; for `profile` the author. Multi-valued so one post
can be pinned in both places by the same member.

`communitykit_pinned_posts_site_ids()` reads every moderator's `site` rows in
one query (the relations API lists one member's rows), newest pin first,
cached in the group `communitykit_pinned_posts`, flushed on
`communitykit_content_relation_set|removed` for `pin` and on
`communitykit_relations_deleted`.

## Permissions

`communitykit_pinned_posts_can_pin( $activity, $user_id, $place )` (filter
of the same name): the place switched on, the post public
(`communitykit_pinned_posts_is_public()`: not a reply, not spam, not
`hide_sitewide`, not in a non-public group), and `bp_moderate` for `site`, the
author for `profile`. Unpinning a post that stopped being public stays
possible for the same people.

Limits: pinning to `site` when full unpins the oldest pins until there is
room (so the default of 1 replaces, like the profile); pinning to `profile`
removes the member's earlier profile pin first.

## Display

- `bp_after_has_activities_parse_args` decides the stream
  (`communitykit_pinned_posts_context()`, filter of the same name):
  - `site`: `bp_is_activity_directory()`, scope empty or `all` ("All
    Members"), no `user_id`, and no `include`, `in`, search, type/action
    filter, object or primary id. **Decision:** only "All Members"; the
    Friends/Groups/Favorites/Mentions tabs and filtered or searched streams
    are left alone, because a pinned post there would not belong to the
    tab and would confuse more than help.
  - `profile`: the member's Personal stream (`just-me` or no action,
    `user_id` = displayed member).
  The stream's pinned ids are added to `exclude` on **every** page and
  request (Load More, Nouveau's heartbeat and "Load newest"), so they never
  appear twice. With the Wall on, the profile's stream is the Wall, which
  passes its own ids as `include`
  (`communitykit_pinned_posts_is_wall()`, filter of the same name): the
  pinned id is removed from that list instead (`'0'` if nothing is left).
- `bp_has_activities` (`communitykit_pinned_posts_prepend()`): on page 1
  only, and not when the request has `since`, `offset` or `offset_lower`,
  the pinned posts are fetched with `bp_activity_get( in, show_hidden false,
  ham only )`, filtered again for the viewer (public, not by a member hidden
  from them), marked `$activity->communitykit_pinned = place` and put on top
  of the template's entries. Nothing is moved in the DOM.
- BuddyPress 11+ gives page 1's Load More link `offset_lower` = the first
  entry's id. With an old pinned post first that made page 2 skip
  everything newer than it (seen in Nouveau);
  `bp_get_activity_load_more_link` now uses the first entry that is not
  pinned.
- The label: `bp_get_activity_action` prepends
  `<span class="communitykit-pinned-label">` with an icon and the visible
  text "Pinned" (site) or "Pinned to profile"; the entry's `<li>` gets the
  class `communitykit-pinned` (`bp_get_activity_css_class`).

## Buttons

Two entry actions, `pin-site` (order 45) and `pin-profile` (46), icon
`admin-post` (a cross when pinned, in Nouveau), labels "Pin"/"Unpin", or
"Pin to site activity"/"Pin to my profile" and their "Unpin from …" when
the member may pin the post in both places. `href` is a no-JavaScript link
(`?communitykit_pin=ID&communitykit_pin_place=…&communitykit_pin_on=1|0&_wpnonce`,
handled on `bp_actions`); the script posts `communitykit_pin` to admin-ajax
(nonce `communitykit_pin_{id}`), answer `{ pinned }`. The stream is
reordered by the server on the next load, not in the page.

## Cleanup

Deleted posts: the relations layer. Spam: `bp_activity_mark_as_spam` removes
every pin of the post (hooked whenever BuddyPress is active, also with the
module off). Marking a post as not spam does not pin it again.

## Hooks added

Filters `communitykit_pinned_posts_can_pin`, `communitykit_pinned_posts_context`,
`communitykit_pinned_posts_is_wall`.

## Not built

- Group pinning (`GRP-02`): add the place `group`, its permission (group
  admins and moderators), its context (`bp_is_group()`, the group's
  activity) and limit; the storage, the exclusion and the prepend already
  take any place.
- Reordering in the page right after a click (the next load shows it).

## Who may see a post (1.6.0)

The site pin needs a post for everyone (`communitykit_pinned_posts_is_public()`
asks the audience); a post made smaller loses its site pins on
`communitykit_activity_audience_changed` (hooked with the spam cleanup, so also
while the module is off). A pin to one's own profile may be limited
(`communitykit_pinned_posts_pinnable( $activity, 'profile' )`); it is shown
only to who may see the post. There is no group pin yet (GRP-02): when it
comes, allow `public`, `loggedin` and `grouponly`, the levels every member of
the group may see.
