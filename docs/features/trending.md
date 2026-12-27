# Trending Posts (`includes/trending/`, roadmap ACT-10)

> **Moved.** This module is in CommunityKit Pro (`totallywp/communitykit-pro`) since the split ([`../pro.md`](../pro.md)), and
> its notes are kept up there. This copy is not.

Developer notes. Module id `trending`, label "Trending Posts", off by
default, experimental, since 1.5.0, requires BuddyPress's activity
component (`communitykit_module_bp_requirements( array( 'activity' ) )`).

## Files

| File | What |
| --- | --- |
| `includes/trending/module.php` | Registration (settings, tab `trending` order 60, options) and the settings page. |
| `includes/trending/trending-functions.php` | Loaded whenever BuddyPress is; hooks nothing: the windows, the arguments, the ranking (`communitykit_trending_rank()`), the cache (`communitykit_trending_items()`), the viewer's list (`communitykit_trending_items_for()`, `communitykit_trending_ids()`). |
| `includes/trending/trending-screens.php` | Only while active (`communitykit_trending_setup()`): the tab in both packs, the `trending` scope and its ordering, the empty state, the no-JavaScript address, the block. |
| `assets/js/trending-block.js` | The block's editor script (plain `wp.*` globals, no build step). |
| `assets/css/trending.css` | The block's list; enqueued by the block's render (front end) and as its editor style. |
| `tests/integration/features/test-trending.php` | 38 checks. |
| `tests/e2e/specs/feature-trending.spec.js` | The tab, the block, the window, the empty state, the settings page, module off. |

## Data

No table. Settings in `communitykit_settings`: `trending_window` (`1d`, `3d`,
`7d`, `30d`; default `7d`), `trending_like_weight` (0–100, default 1),
`trending_comment_weight` (0–100, default 2), `trending_min_score`
(1–10000, default 2). The ranking is cached in one transient,
`communitykit_trending` (`{ key: md5 of the arguments, items: [...] }`),
declared in the registration's `options` as `_transient_communitykit_trending`
and `_transient_timeout_communitykit_trending` so the uninstall removes it on
a site without a persistent object cache. No personal data of its own (the
likes and comments it counts belong to the relations layer and BuddyPress,
which export and erase them).

## The ranking

`communitykit_trending_rank( $args )`, all in three to four queries:

1. Likes in the window: `SELECT object_id, COUNT(*) … FROM {bp}communitykit_content_relations WHERE type = 'like' AND date_recorded >= %s AND object_type = 'activity' GROUP BY object_id` (index `type_date`). Every BuddyPress favorite is mirrored into a `like` row with its date, and every reaction is a favorite, so this counts likes and reactions once each. Copied (backfilled) likes carry their post's date, never a later one, so old likes do not flood a window.
2. Comments in the window: `SELECT item_id, COUNT(*) FROM {bp}activity WHERE type = 'activity_comment' AND is_spam = 0 AND date_recorded >= %s GROUP BY item_id` (a reply anywhere in a thread has the post's id in `item_id`).
   Each of the two is capped at the 500 most-engaged posts.
3. The candidates' rows, keeping only top-level entries with `hide_sitewide = 0` and `is_spam = 0`.
4. For group posts, the groups that are public now (a group made private keeps its old posts' `hide_sitewide = 0`).

Then, per post: the audience must be `public` (`communitykit_get_activity_audience()`;
the default storage answers public), the type must not be switched off by
Activity Announcements (while that module is active), score = likes × like weight + comments
× comment weight, through the filter `communitykit_trending_score`, kept when
≥ the minimum, sorted by score, then the newer post, then the higher id, and
cut at `limit` (100).

The list is **site-wide** and cached ten minutes; nothing clears the cache
(it expires, or its key changes when a setting changes). Members hidden from
the viewer (`communitykit_hidden_member_ids()`: blocks both ways, mutes) are
taken out per viewer after the cache. So engagement by members the viewer
blocked still counts towards a post's score: the ranking is one for the
site, and a per-viewer ranking would need a query per viewer.

## The tab

- Legacy and Buddy Classic: `<li id="activity-trending">` on
  `bp_activity_type_tabs` (after BuddyPress's tabs, also for visitors);
  Legacy's script takes the scope from the id and keeps it in its
  `bp-activity-scope` cookie. Nouveau: nav item `trending` (position 60);
  Nouveau keeps the scope in its storage. Both remember the tab on reload.
- The scope `trending` (`bp_activity_set_trending_scope_args`): `id IN` the
  viewer's ranked ids (or `0`), `hide_sitewide = 0`, override `user_id` and
  `show_hidden`. `bp_activity_paged_activities_sql` replaces the query's
  `ORDER BY date…` with `CASE a.id WHEN … THEN rank END` while the scope is
  `trending`, so the page and every Load More page come in rank order. The
  ids are kept in a static for the request (`communitykit_trending_request_ids()`).
- Empty: BuddyPress's "Sorry, there was no activity found…" is replaced, only
  in a request whose trending scope found nothing, by "Nothing is trending
  right now…" (a `gettext` filter added there; both packs print the same
  BuddyPress string).
- Without JavaScript the tab's link is the directory with
  `?communitykit_scope=trending`, which sets the loop's scope on that page
  load (`bp_after_has_activities_parse_args`). The block's "See all" link
  uses it too.
- Other modules filtering activity queries apply here too (Activity
  Announcements' hidden types, Block and Mute's where clause).

## The block

`communitykit/trending-posts`, server-rendered (`render_callback`), attributes
`title` (string, empty = "Trending posts") and `count` (1–20, default 5),
category Widgets. Markup: `div.communitykit-trending` (with the block
wrapper's attributes) > `h2.communitykit-trending__title.widget-title`, then
`ol.communitykit-trending__list > li.communitykit-trending__item[data-activity-id]`
with the link (the start of the post's text, or its action line; a photo
post's placeholder text is dropped), `by <author>` and the counts in the
window; or `p.communitykit-trending__empty`. Registered on `init` only
while the module is active, so with the module off a saved block prints
nothing.

The plugin has no classic widgets, so there is no `WP_Widget` wrapper
(the brief asked for one only if widgets existed): block-based widget areas
(WordPress 5.8+) take the block, and Buddy Classic's sidebars are widget
areas.

## Hooks

- `communitykit_trending_args` (array): `window`, `like_weight`,
  `comment_weight`, `min_score`, `limit`.
- `communitykit_trending_score` ( `$score`, `$likes`, `$comments`, `$post`, `$args` ).
- `communitykit_trending_cache_ttl` (seconds, 600).

## Decisions

- Reactions are counted through the `like` rows only: every reaction is a
  favorite, so counting `reaction` rows too would count each twice.
- Comments by the post's author count like any other; likes are one per
  member and post (the favorite).
- The tab shows for visitors too: the ranking holds only public posts.
- Posts of any top-level type are ranked (updates, forum topics, blog
  posts), except types switched off by Activity Announcements while that
  module is active (they are hidden from every stream, so not ranked).

## Who may see a post (1.6.0)

Only posts for everyone are ranked: the candidates' query adds
`communitykit_activity_audience_sql( $table, 0 )` (a visitor's rule) while
audiences count, instead of a read per post. The kept ranking is dropped on
`communitykit_activity_audience_changed`, hooked whenever the ranking
functions load. The block skips any post that is not for everyone, whatever
an older cache holds, so it never prints a limited post's text.
