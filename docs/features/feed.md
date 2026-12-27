# Activity Feed (module `feed`)

Developer notes. Roadmap rows `ACT-02` (infinite scrolling), `ACT-03`
(refresh) and `ACT-04` (personal feed). Since 1.5.0, experimental, off by
default, a setting per part.

## Files

| File | Loaded | What |
| --- | --- | --- |
| `includes/feed/module.php` | always (registry) | The registration: switch, requirement `activity`, seven settings, the settings page, the loaders, the personal data handlers. |
| `includes/feed/feed-common.php` | `load_always` | The settings page, `communitykit_feed_autoload_enabled()`, the preference's exporter and eraser (the privacy tools find them with the module off). |
| `includes/feed/feed-preferences.php` | `bp_include`, module on or off | The "Load more posts as I scroll" row on Settings > Email (hooked only while the module and its scrolling part are on). |
| `includes/feed/feed-scope.php` | module on | The scopes `communitykit_feed` and `communitykit_feed_top`, the Top order, the directory tabs, opening the directory on a tab. |
| `includes/feed/feed-refresh.php` | module on | The new-posts check of profiles and the Wall's feeds: which streams, Heartbeat's answer, the entries' dates; keeps BuddyPress's check out of the ranked tabs. |
| `includes/feed/feed-assets.php` | module on | `communitykit_feed_setup()`, the script's settings, enqueueing. |
| `assets/js/feed.js`, `assets/css/feed.css` | BuddyPress member, group and activity pages, module on, a part on | Scrolling, the bar, the live region. No library, `wp-i18n` for plurals; jQuery and `heartbeat` only when the bar is on. |

## Settings (`communitykit_settings`)

`feed_infinite` (true), `feed_autoload_limit` (3, 1 to 20), `feed_refresh`
(true), `feed_title_count` (true), `feed_personal` (true),
`feed_default_tab` (false), `feed_top` (false).

## Stored names

- User meta `communitykit_feed_autoload`: `no` when the member switched
  automatic loading off; no row means on. Saved by BuddyPress's own
  Settings > Email handler (the field is `notifications[communitykit_feed_autoload]`;
  BuddyPress saves every key printed on `bp_notification_settings`).
- No option, no table (`options` and `tables` are empty).
- Query argument `communitykit_scope` (`feed` or `top`) on the activity
  directory's address: opens it on that tab.

## What each pack already did (checked before changing anything)

| | bp-legacy | Nouveau | Buddy Classic (its own `js/buddypress.js`, which replaces bp-legacy's) |
| --- | --- | --- | --- |
| Load More | `li.load-more` button, AJAX `activity_get_older_updates` with `offset_lower` | `li.load-more`, delegated on `[data-bp-list="activity"]` | `li.load-more`, its own handler (no `offset_lower`) |
| Automatic loading | none | none | none |
| Heartbeat | on the directory and group activity only (`bp_activity_do_heartbeat()`); prepends `li.load-newest` "Load Newest" (no count) | same pages; "Load Newest (N)", counts in the tabs, **"(N)" in the document title** | **no Heartbeat part at all**: nothing tells a member about new posts |
| Announced to screen readers | no (the stream `div` is `aria-live`, so insertions are read, not the arrival) | no | no |

So: scrolling is new everywhere; the bar replaces the weak top-of-list
link (no count, not visible once scrolled down, not announced); the title
count is added for bp-legacy and Buddy Classic and left to Nouveau; Buddy
Classic gets the Heartbeat part from this script. Nothing BuddyPress does
is changed: the bar presses the pack's own "Load newest" entry (in Buddy
Classic, it inserts the entries itself, as bp-legacy's script would).

## How it works

### Infinite scrolling (ACT-02)

- An `IntersectionObserver` (150px early) watches the **current**
  `ul.activity-list > li.load-more` (the last one displayed: bp-legacy hides
  the old one and appends a new one). A `MutationObserver` on the body
  finds it again after every change, so tab switches, filters and searches
  (both packs replace the list) need nothing; nothing is captured at page
  load.
- When it comes into view its link is `.click()`ed: the pack's own handler
  loads the page, in all three combinations. Up to `limit` presses in a
  row; then the button waits. A press by the member (`isTrusted`, mouse or
  keyboard) starts the count again. A new list (another tab) starts it
  again too.
- When the list has grown, a polite live region says "%d more posts
  loaded" (`_n()`), and once the limit is reached "Press Load More to see
  more posts." Focus is never moved; there is no scrolling of our own.
- Every stream: directory tabs, profiles, groups, the Wall's feeds,
  filtered views. The script loads on BuddyPress pages of the activity
  component, members and groups (filter `communitykit_feed_page_has_stream`).
- Off for a member who said no (`communitykit_feed_autoload_enabled()`,
  filter of the same name); logged-out visitors get the site's setting.

### The "new posts" bar (ACT-03)

- For logged-in members, where BuddyPress runs Heartbeat for activity
  (`bp_activity_do_heartbeat()`: the directory and group activity), as
  described here, and on profiles and in the Wall's feeds, where the module
  asks and answers itself (next section).
- `heartbeat-tick` with `bp_activity_newest_activities`: the count is the
  new top-level entries (in Nouveau, the number in its own "Load Newest
  (N)" label, which already leaves out what the scope does not show).
- The bar is a `<button>` inside a zero-height `position: sticky` wrapper
  placed before the stream's `div.activity` (outside what the packs
  replace), so it stays in view while the member scrolls and showing it
  moves nothing. The pack's own `li.load-newest` is hidden while the module
  handles it (it stays in the list: the packs look for it). Nouveau takes
  the top margin off the list's first child; a rule gives the post after
  the hidden entry the same, so that post does not move down.
- Pressing the bar clicks the pack's entry (or, in Buddy Classic, inserts
  the stored entries, removing duplicates by id), scrolls the stream's top
  into view (`behavior: auto` under `prefers-reduced-motion`; the wrapper is
  `position: static` for that moment, as a stuck one counts as in view and
  nothing would scroll), focuses the
  first new entry (`tabindex=-1`, the bar being gone) and announces "%d new
  posts shown."
- Buddy Classic: this script adds what bp-legacy's script sends on
  `heartbeat-send` (`bp_activity_last_recorded` from the first entry's
  `date-recorded-*` class, the newest one's, `bp_heartbeat` from the `bp-*` cookies), so
  bp-legacy's server side (still active under the theme) answers.
- Title count: while `document.hidden`, "(N) " before the title; restored
  when the tab is shown again (not in Nouveau, which does it itself).
- A pinned post (Pinned Posts) is first in the list and old. The packs take
  the first entry's time as "newest shown", so every post newer than the pin
  counted as new. While a pinned entry is in the list the script sends the
  newest entry's time instead, after the packs' own handlers.
- **Ranked tabs have no bar**: in Top and Trending (filter
  `communitykit_feed_ranked_scopes`) "newer than the first post" means
  nothing. `communitykit_feed_heartbeat()` keeps BuddyPress's answer out
  there. My Feed and a hashtag's page are ordered by date and BuddyPress
  answers with their own query, so their count is right as it is.
- Limits that were there before: a check answers with at most 20 posts (one
  page), and in Buddy Classic the bar does not stay in view at desktop width
  (nor on the directory on a phone), because the theme's wrapper
  `#inner-wrap` hides its overflow, so nothing sticks inside it.

### The bar on profiles and in the Wall's feeds

BuddyPress runs no check there. `feed-refresh.php` answers for `just-me`
(Personal, or the Wall), `news-feed`, `mentions`, `friends`, `groups` and
`following` (filter `communitykit_feed_profile_streams`). Favorites and
Saved are left out: a post gets there because the member picks it, not by
being new.

- **The page asks** with `communitykit_feed`: `user`, `stream`, `since` (the
  newest entry's time) and `search`, next to the pack's own `bp_heartbeat`
  (its filter). In every pack the script asks and inserts itself; the packs'
  Heartbeat parts are not used.
- **The server takes nothing on trust.** BuddyPress (12+) sets up the page
  of an AJAX request from its referer; `user` and `stream` must be that
  page's, and the sub-tab must be one the viewer may open. Then it calls
  `bp_ajax_querystring( 'activity' )` and `bp_has_activities()` as the
  template does, plus `since`. Hidden groups, friends, blocks, mutes and the
  Wall's rules apply because it is the page's own query. No referer, logged
  out, no `bp_view`: no answer. A heartbeat with this key never gets
  BuddyPress's own answer, which would be the directory's posts, or all of
  the Wall's (a list of ids ignores `since`).
- **The Wall** picks its ids itself; its existing filter
  `communitykit_wall_ids_where` narrows that query to newer posts.
- **Cost**: one activity query when nothing is new. The pace is
  BuddyPress's (`bp_activity_heartbeat_pulse`, 15 seconds); WordPress slows
  down and pauses Heartbeat in a background tab, and no page without the bar
  loads it.
- **The member's own posts are left out in SQL**, also those made in another
  tab. `since` is taken when the stream appears and then only moves with the
  answers: a post of their own, put on top by the pack, must not hide what
  another member posted just before it.
- Entries carry `communitykit-feed-date-<time>`, a class of our own:
  bp-legacy's post form acts on BuddyPress's `date-recorded-` class.
- An answer that arrives after the list was replaced (another filter) is
  dropped, and a post already in the list is never added again.
- An empty stream gets no bar (as on the directory): there is no list to add
  to, and no time to compare with.

### My Feed (ACT-04)

- Scope `communitykit_feed` (`bp_activity_set_communitykit_feed_scope_args`):
  the clauses of BuddyPress's own scopes `friends`, `groups`, `mentions`,
  `just-me`, and Following's `following` while Following is active
  (filter `communitykit_feed_parts`), each from its own filter, joined with
  `OR`, then `AND user_id NOT IN (hidden members)`
  (`communitykit_hidden_member_ids()`: blocks both ways and mutes). Each
  part keeps its rule: friends and followed members only as shown
  site-wide (`hide_sitewide = 0`), all of the member's own groups (also
  private and hidden), own posts. **Mentions are limited to
  `hide_sitewide = 0`** (BuddyPress's Mentions tab is not): a mention in a
  group the member is not in must not reach them; mentions in their own
  groups come in through the groups part. The whole is filtered by
  `communitykit_feed_scope_clauses`.
- The member is the query's `filter.user_id`, else the logged-in member;
  logged out, nothing.
- Tabs: bp-legacy and Buddy Classic `<li id="activity-communitykit_feed">`
  on `bp_before_activity_type_tab_friends` (after All Members; bp-legacy's
  script reads the scope from the id); Nouveau
  `bp_nouveau_get_activity_directory_nav_items`, positions 6 and 7 (All
  Members is 5). Only for logged-in members. Their link is the directory
  with `?communitykit_scope=feed`, which opens it on the tab, also without
  JavaScript in bp-legacy (its first page is printed with the page).
- Opening on a tab: bp-legacy keeps the tab in the cookie
  `bp-activity-scope`, so `bp_actions` sets it (for this page and the
  script) when the address asks or when `feed_default_tab` is on and the
  member has no cookie yet; Nouveau keeps it in session storage
  `bp-activity`, so a line before `bp-nouveau` sets `scope` (always for the
  address, only when empty for the default).
- **Relation to the Wall's News Feed**: unchanged, and no tab is added to
  profiles. The News Feed is the Wall's profile sub-tab, built from its own
  id list (`CommunityKit_Wall::get_feed_activities()`); My Feed is the
  directory's tab and works without the Wall. The two show the same
  friends, groups and followed members (both use the hidden-group rule
  above); My Feed adds own posts and mentions. Moving the News Feed onto
  the scope would change the Wall's paging and its "Show:" filter, which
  is the Wall's business; it is a candidate for a later step.

### Top

- Scope `communitykit_feed_top` (setting `feed_top`): My Feed's clauses plus
  BuddyPress's own `date_query` (`after` = now − 7 days, filter
  `communitykit_feed_top_days`, 1 to 30) through the scope's `override`.
- Order: `bp_activity_paged_activities_sql` replaces BuddyPress's `ORDER BY`
  for that scope only with
  `score DESC, a.date_recorded DESC, a.id DESC`, where

  ```
  score = ( 1 + 2 × replies + likes ) × floor( 100 / ( 1 + age in whole days ) )
  ```

  replies = the post's non-spam `activity_comment` rows (`item_id` = the
  post, indexed), likes = its `favorite_count` meta. The age bucket is a
  `CASE` on `a.date_recorded >= '<time>'` with the times worked out in PHP,
  so the SQL needs no date functions (MySQL and SQLite alike). Ranking
  happens over the window's rows only (the date condition comes first).
- bp-legacy's "Load More" asks for ids below the first one shown
  (`offset_lower`), which fits a stream by date only: the Top scope drops it
  (`bp_legacy_theme_ajax_querystring`) and pages by number.
- Why a tab and not a sort switch: it works in both packs and without
  JavaScript, with the packs' own scope storage, and needs no new control.

## Performance

The SQL for a member with 3 friends and 2 groups (6 members on the test
site), as BuddyPress builds it:

```sql
SELECT DISTINCT a.id FROM wp_bp_activity a WHERE (
  ( ( a.user_id IN ( 1914,1915,1053 ) AND a.hide_sitewide = 0 )
  OR ( a.component = 'groups' AND a.item_id IN ( 304,458 ) )
  OR ( a.content LIKE '%@alice<%' AND a.hide_sitewide = 0 )
  OR ( a.user_id = '1052' OR ( a.component = 'friends' AND a.secondary_item_id = '1052' ) ) )
) AND a.is_spam = 0 AND a.type NOT IN ('activity_comment', 'last_activity')
ORDER BY a.date_recorded DESC, a.id DESC LIMIT 0, 21
```

(plus `AND a.user_id NOT IN (...)` when the member hides someone). One
query, no id list worked out in PHP, paginated by BuddyPress. With 10,000
friends and follows the `IN` list has 10,000 ids: the same shape as
BuddyPress's own friends scope (and the Following scope), which MySQL
handles as a range over the `user_id` index, but the query grows to
~60 KB, the friends and follows lists are read in PHP first (cached), and
the `OR` with the `content LIKE` part (BuddyPress's mentions scope) means
MySQL cannot use one index for the whole condition and may scan by
`date_recorded` until it has a page. For very large networks a site can
drop mentions with `communitykit_feed_parts`. Top adds two correlated
subqueries per row in the 7-day window (indexed: `item_id`,
`activity_id` + `meta_key`).

## Hooks

Filters: `communitykit_feed_parts`, `communitykit_feed_scope_clauses`,
`communitykit_feed_top_days`, `communitykit_feed_autoload_enabled`,
`communitykit_feed_page_has_stream`, `communitykit_feed_profile_streams`,
`communitykit_feed_ranked_scopes`. Script global `window.communityKitFeed`
(`infinite`, `limit`, `refresh`, `titleCount`, `flavour`, `heartbeat`,
`topScope`, `stream`: `name`, `user` and `pulse` on a profile, else null).

## Who may see a post (1.6.0)

The scopes (`communitykit_feed`, `following`) and the new-posts check go
through `bp_has_activities()`, where the audience rule applies: nothing of
their own. The Wall's two id queries (`includes/wall/class-communitykit-wall.php`,
which the News Feed and the Wall's new-posts check use) add the rule and the
unhidden test themselves, so a friend's post for friends is in the News Feed
and pages stay full.
