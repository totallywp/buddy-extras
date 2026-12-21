# Foundation layer 3: Visibility

> Since 2.0.0 Photos is the plugin Buddy Media. Where this page names a file,
> function or test of Photos, look for it there. What Buddy Extras still does
> about photos is in [photos-elsewhere.md](../features/photos-elsewhere.md).

Developer notes for `includes/core/visibility/` (contract: `docs/foundation.md`,
section 3). Who may see an item, and whether members have blocked or muted
each other, answered once, in PHP and as SQL, for every module.

This layer hooks nothing itself: the modules do. Photos asks it for its
generic rules, Block and Mute uses the member gates
(`docs/features/privacy.md`) and Post Audience the activity audience
(`docs/features/audience.md`), which brought one option and one column.

## Files

| File | What |
| --- | --- |
| `load.php` | Requires the files below. Loaded before BuddyPress: nothing calls BuddyPress at file load. |
| `visibility-levels.php` | Levels, `_sanitize()`, `_allows()`, `_sql()`, and the helpers (moderators, friends, the group rule and its SQL). |
| `visibility-gates.php` | The member gates (block, mute), their request cache and priming. |
| `interface-buddy-extras-activity-audience-storage.php`, `class-buddy-extras-activity-audience-default.php`, `class-buddy-extras-activity-audience-column.php`, `visibility-audience.php` | Where an activity's audience is stored (the default stores nothing), and who can see an activity, in PHP and as SQL. |

## Levels

`buddy_extras_visibility_levels( $context = array() )` returns, in the order a
selector shows them: `public`, `loggedin`, `friends`, `onlyme`, `grouponly`.

These are Photos' stored values (the `privacy` column of `{prefix}bc_extras_albums`),
kept as they are, so Photos needs no mapping and the table is untouched.
**They are stored names: never rename one.** A new level gets a new name.

| Level | Who sees it, apart from the owner and moderators |
| --- | --- |
| `public` | Everyone, logged out too. |
| `loggedin` | Logged-in members. |
| `friends` | The owner's confirmed friends. With the Friends component off: nobody (as `onlyme`). |
| `onlyme` | Nobody. |
| `grouponly` | Confirmed, not banned members of the item's group. Matches nothing for an item outside a group. |
| anything else | Nobody. |

On top of the level, the **group rule**: an item posted in a group that is not
public (private, hidden), or in a group that no longer exists, is seen only by
the group's confirmed, not banned members, whatever its level. With the Groups
component off nobody sees a group item (membership can't be checked).

**Moderators** are members with `bp_moderate` (`buddy_extras_visibility_is_moderator()`):
site admins, super admins on multisite, and on single sites anyone given that
capability. They see everything, as in Photos since 1.1.0. A caller that
applies the bypass itself passes `moderator_bypass => false` (Photos'
`album_allows()` and `album_sql()` do).

**The owner** sees their own item at every level (also in a group they left).

**Logged-out viewers** are user id 0: only `public` items outside non-public
groups.

### Contexts: how a module restricts the set

`$context` is a name (`'activity'`) or an array:

- `name`: who asks (`photos_album`, `activity`, ...); passed to the filters,
- `group`: `false` for an item outside a group drops `grouponly` (this is how
  Photos offers "Group members" for group albums only); `true` or absent keeps it,
- `levels`: the only levels this module offers (kept in the layer's order),
- `default`: what an invalid value becomes in `_sanitize()` (`onlyme`, the
  safe choice, unless the module says otherwise; an invalid default is `onlyme`).

`buddy_extras_visibility_sanitize( $level, $context )` trims and lower-cases,
and returns the level if the context offers it, else the default.

The filter `buddy_extras_visibility_levels` ( `$levels`, `$context` ) adds or
removes levels per context. A level added there must also be answered through
`buddy_extras_visibility_allows` and `buddy_extras_visibility_sql`, or only
the owner and moderators see it.

### Checks

- `buddy_extras_visibility_allows( $level, $owner_id, $viewer_id = null, $args )`:
  `$args` `group_id` (the item's group, 0 for none), `moderator_bypass`
  (default true), `context`. `$viewer_id` null is the current user. Filter
  `buddy_extras_visibility_allows` ( `$allowed`, `$level`, `$owner_id`, `$viewer_id`, `$args` ).
- `buddy_extras_visibility_sql( $level_column, $owner_column, $viewer_id = null, $args )`:
  the same rule as a WHERE fragment, complete (values prepared), in
  parentheses. `$args`: `group_column` (the group id column, NULL for no
  group; without it there is no group rule and `grouponly` matches nothing),
  `moderator_bypass`, `context`. Columns must be `column` or `alias.column`;
  anything else gives `( 1 = 0 )`. Moderators get `( 1 = 1 )`. It uses the
  subquery aliases `bcx_g`, `bcx_m`, `bcx_f` (do not reuse them in the outer
  query). Filter `buddy_extras_visibility_sql` ( `$sql`, `$level_column`, `$owner_column`, `$viewer_id`, `$args` ).
- Helpers, public: `buddy_extras_visibility_resolve_viewer()`,
  `_is_moderator()`, `_are_friends()`, `_in_group()`, `_group_allows()`,
  `_group_sql()`, `_group_member_sql()`.

`tests/integration/core/test-visibility.php` proves PHP and SQL agree: six
levels in five places (no group, public, private, hidden, gone) against eight
viewers (logged out, owner, friend, stranger, group member, banned member,
moderator, admin), also with Friends off, Groups off and without the bypass.

### Photos on the layer

`includes/photos/photos-privacy.php` keeps every function, signature and
result. Thin calls now: `buddy_extras_photos_privacy_levels()` (context
`photos_album`), `_sanitize_privacy()` (context `photos_album`, `group` from
`$is_group_album`), `_resolve_viewer()`, `_viewer_is_admin()`,
`_viewer_in_group()`, `_group_allows()`, `_album_allows()`, `_group_sql()`,
`_member_sql()`, `_album_sql()`. Photos' own and unchanged: a photo follows
its album (a photo in no album, or in an album that is gone, is public apart
from the group rule), `_viewer_can_see()`, `_privacy_sql()` (one WHERE for
mixed rows), the forum rules, `_map_media_privacy()` (BuddyBoss Media's
values). The SQL is built from the same pieces in the same order, and the
equivalence test compares its text and its answers. Since 1.6.0 the friends
and group-member parts ask for a set (`column IN ( SELECT … )`) instead of a
lookup per row, which MySQL and MariaDB work out once per statement: the text
of the listing queries changed there, the answers did not (the fixture was
recorded again for the text).

`tests/integration/core/test-visibility-photos.php` replays every answer of
the Photos privacy functions, recorded on the code before the move, in
`tests/integration/fixtures/visibility-photos.json`. To re-record after an
intended change to Photos privacy: `BX_RECORD=1 $WP_CLI_BIN eval-file
"$PWD/tests/integration/core/test-visibility-photos.php"`, and say why in the
commit.

## Member gates

The single place blocks, mutes and later suspensions plug into. Not hooked
anywhere yet: see "Enforcement points" below.

| Function | Answers | Filter |
| --- | --- | --- |
| `buddy_extras_members_blocked( $a, $b )` | One of the two blocked the other. The plain fact: moderators are not special here. | `buddy_extras_members_blocked` ( `$blocked`, `$a`, `$b` ) |
| `buddy_extras_member_hides( $viewer_id, $author_id )` | The viewer does not get to see the author's content: the viewer muted or blocked the author, or the author blocked the viewer. | `buddy_extras_member_hides` ( `$hides`, `$viewer_id`, `$author_id` ) |
| `buddy_extras_can_interact( $actor_id, $target_id, $context )` | The actor may act towards the target: not blocked either way. Contexts: `mention`, `wall_post`, `tag`, `react`, `comment`, `follow`, `friend_request`, `message`, `group_invite`, ... | `buddy_extras_can_interact` ( `$can`, `$actor_id`, `$target_id`, `$context` ) |
| `buddy_extras_hidden_member_ids( $viewer_id, $args )` | The members `member_hides()` is true for, sorted. `$args['mutes'] = false`: blocks only (people lists). | `buddy_extras_hidden_member_ids` ( `$ids`, `$viewer_id`, `$args` ) |
| `buddy_extras_hidden_members_sql( $column, $viewer_id, $args )` | `( col NOT IN ( ... ) )`, or `( 1 = 1 )` when nobody is hidden; `( 1 = 0 )` for a bad column. The column must not be NULL (wrap it yourself). | `buddy_extras_hidden_members_sql` ( `$sql`, `$column`, `$viewer_id`, `$args` ) |

Decisions (the contract left these open):

- **A block works both ways.** Neither member sees the other's content or can
  reach the other. A blocked member can't tell whether they were blocked or
  the other member is gone; the feature should keep it that way (404s, not
  "you are blocked").
- **A mute only hides, one way.** The muter stops seeing the muted member's
  content; `can_interact()` ignores mutes (the muted member may still
  comment, mention, message; the Notifications layer should use
  `member_hides( recipient, actor )` to drop the muted member's
  notifications).
- **Moderators are never hidden and always see and act.** A block or mute
  against or by a moderator is stored (so `members_blocked()` reports it) but
  `member_hides()`, `can_interact()` and `hidden_member_ids()` ignore it:
  moderators must reach members (moderation, warnings) and members must see
  moderators' notices. The Block/Mute feature should not offer "Block" or
  "Mute" on a moderator's profile, and should say so in its notes.
- **Logged-out visitors** have no relations: nothing is hidden from them, and
  `can_interact()` with actor 0 is true (it is a gate, not a permission: the
  caller still checks logged in, friends, group member, ...).
- **Deleted members** are left out of `hidden_member_ids()`.
- **One data source.** Every gate reads one per-member record,
  `buddy_extras_visibility_member_relations( $user_id )`:
  `blocks` (whom they block), `blocked_by` (who blocks them), `mutes` (whom
  they mute). It comes from the Relations layer (`buddy_extras_member_relation_ids( $user_id, 'block'|'mute', 'to'|'from', array( 'per_page' => 0 ) )`)
  when that function exists, else empty, and goes through the filter
  `buddy_extras_visibility_member_relations` ( `$relations`, `$user_id` ).
  A suspension or another source plugs in there, so all gates agree.
- **Cache.** The record and the hidden lists are kept for the request (a
  static array, not the object cache: a block must take effect on the next
  request, and the Relations layer caches its own rows). They are cleared on
  `buddy_extras_member_relation_added|removed` and `deleted_user`, and by
  `buddy_extras_visibility_flush_members()`.
- **Priming.** `buddy_extras_visibility_prime_members( $viewer_id, $author_ids )`
  loads the viewer's record and the authors' users (for the moderator check)
  at once; after it, gates for that page ask no query (the test counts
  queries). Every gate involves the viewer, so one record per viewer is all a
  loop needs.

## Activity audience storage

Since 1.6.0 an activity's audience is stored (Post Audience,
`docs/features/audience.md`). BuddyPress ticket #9327 plans the same column for
15.0; every read and write still goes through one object, so that change stays
in one place:

- `interface Buddy_Extras_Activity_Audience_Storage`: `get( $activity_id )`,
  `set( $activity_id, $level )` (whether it was stored), `stores()` (whether
  this storage keeps anything).
- `Buddy_Extras_Activity_Audience_Column`: the column `privacy` of
  BuddyPress's activity table. In use while the module is on or limited posts
  exist, and the column could be added.
- `Buddy_Extras_Activity_Audience_Default`: everything `public`, `set()` false,
  `stores()` false. In use otherwise: no query is added.
- `buddy_extras_activity_audience_storage()`: the storage in use; filter
  `buddy_extras_activity_audience_storage` to supply another (anything that
  is not a storage is ignored).
- `buddy_extras_get_activity_audience( $activity_id )` (an invalid stored
  value reads as `onlyme`: when in doubt, closed) and
  `buddy_extras_set_activity_audience( $activity_id, $level )` (an invalid
  level is stored as `onlyme`), both through context `activity`.
- The rule: `buddy_extras_user_can_see_activity()` in PHP and
  `buddy_extras_activity_audience_sql()` in SQL; `test-audience.php` checks
  that they agree. Both build on this layer's own check and fragment.

Show a selector only while `stores()` is true.

### Waiting for approval

Since 1.7.0 the column can also say `waiting` (Posting Rules,
`docs/foundation/safety.md`, "What waits for approval"): seen by its author and moderators
only. It is no level: `get()` answers `onlyme`, sanitizing never returns it.

- `buddy_extras_activity_is_waiting( $activity )`: the question to ask.
- `buddy_extras_user_can_see_activity()` and `buddy_extras_activity_audience_sql()`
  include it. Unlike a level it is asked of a **reply's own row** too: a waiting
  reply can stand under a post for everyone.
- `buddy_extras_activity_not_waiting_sql( $alias )`: for SQL of its own that counts
  or matches replies (trending, Top, hashtags): `" AND c.privacy <> 'waiting'"`, or
  '' while nothing can wait. **Every new query that reads replies needs it**, and
  an action on a reply checks `buddy_extras_user_can_see_activity()` for the reply:
  `bp_activity_user_can_read()` answers for its post.
- `buddy_extras_activity_waiting_refusal( $activity, $user_id )`: the sentence for
  who tries something with it, '' for who may not know of it.
- `buddy_extras_activity_audience_enforced()` is also true while approval is on.

## What a new module does

- Store the level names above as they are; sanitize with a context
  (`buddy_extras_visibility_sanitize( $value, array( 'name' => 'mymodule', 'group' => $in_group ) )`).
- One item: `buddy_extras_visibility_allows( $level, $owner, null, array( 'group_id' => $group ) )`.
- Listings and counts: `buddy_extras_visibility_sql( 'x.privacy', 'x.user_id', null, array( 'group_column' => 'x.group_id' ) )`, never a PHP loop over rows.
- Content by members: also `buddy_extras_hidden_members_sql( 'x.user_id' )`
  once Block/Mute exists (it is `( 1 = 1 )` until then, cheap to add now).
- Anything towards another member: `buddy_extras_can_interact( $actor, $target, 'context' )`.

## For the integration pass

- `AGENTS.md`: a line under Layout for `includes/core/visibility/` ("audience
  levels, the visibility check and its SQL, the member gates, the activity
  audience storage; notes in `docs/foundation/visibility.md`"), and in
  "Checks"/`composer test` the two core tests. The Photos privacy rule in
  `AGENTS.md` and `docs/media-parity.md` ("Privacy") stays true; mention
  that the generic part lives in the layer.
- `docs/foundation.md`, section 3: add `group_invite` to the contexts, and the
  `$args` of `hidden_member_ids()` / `hidden_members_sql()` (`mutes`).
- **Relations layer:** check that `buddy_extras_member_relation_ids( $user_id, $type, 'to' )`
  lists the targets of `$user_id`'s rows (whom they block) and `'from'` the
  members whose rows target `$user_id` (who blocks them), and that
  `per_page => 0` means "all" (`buddy_extras_visibility_relation_ids()` in
  `visibility-gates.php` is the one place to adjust). Then run
  `tests/integration/core/test-visibility.php`: with the Relations layer
  loaded it seeds rows through its API instead of the filter.
- **Notifications layer:** call `buddy_extras_can_interact( $actor, $recipient, $event )`
  and `buddy_extras_member_hides( $recipient, $actor )` (the contract's order).
- `uninstall.php`: the option `buddy_extras_audience`; the column stays, with the posts.
- New strings: none. Changelog: nothing a site owner notices.

## Enforcement points

The list for the Block/Mute feature follows.

Where the Block/Mute feature calls the gates. **None of these is hooked
yet** (the foundation release changes no behaviour); the next session builds
from this list. Every BuddyPress hook was found literally in BuddyPress
14.5.7 (`../buddypress/`), at the `apply_filters` / `do_action` line given;
bbPress lines are from 2.6.23; plugin functions are on this branch. Paths are
relative to each plugin's folder.

Short names: `member_hides()` = `buddy_extras_member_hides()`, `blocked()` =
`buddy_extras_members_blocked()`, `can_interact()` =
`buddy_extras_can_interact()`, `hidden_sql()` =
`buddy_extras_hidden_members_sql()`, `hidden_ids()` =
`buddy_extras_hidden_member_ids()`.

For every point: a viewer always sees their own items; moderators and
logged-out viewers are never filtered (the gates already answer that, but a
callback should return early for them and not build SQL); people lists use
the block-only list (`array( 'mutes' => false )`), content lists the full one.

**Activity queries that are not display queries.** `BP_Activity_Activity::get()`
also serves internal work (`bp_activity_get()` marking a spammer's items at
`bp-activity/bp-activity-functions.php:1471`, the existence check at line
2282). A WHERE clause on every activity query would break those, so the
activity clause (1.1) applies only while a display query runs: set a flag in
`bp_before_has_activities_parse_args` and clear it in the `bp_has_activities`
filter; for REST set it in `bp_rest_activity_get_items_query_args` and clear
it in `bp_rest_activity_get_items` (5.1).

### 1. Activity

**1.1 Activity loops: directory, profile, group, favorites/mentions scopes, Wall, News Feed, Nouveau and Legacy AJAX loading, RSS**

- **What:** filter with SQL. Add `hidden_sql( 'a.user_id', $viewer )` to the conditions.
- **Hook:** filter `bp_activity_get_where_conditions`, `bp-activity/classes/class-bp-activity-activity.php:666`.
- **Args:** `$where_conditions` (array), `$r`, `$select_sql`, `$from_sql`, `$join_sql`.
- **Gate:** `hidden_sql( 'a.user_id', $viewer )` (mutes count).
- **Notes:**
  - All of these paths end in `bp_has_activities()` → `BP_Activity_Template` → `bp_activity_get()` / `bp_activity_get_specific()` → `BP_Activity_Activity::get()`:
    - Nouveau AJAX `bp_nouveau_ajax_object_template_loader`, `bp-templates/bp-nouveau/includes/ajax.php:19`.
    - Legacy AJAX `bp_legacy_theme_activity_template_loader`, `bp-templates/bp-legacy/buddypress-functions.php:929`.
    - RSS `BP_Activity_Feed`, `bp-activity/classes/class-bp-activity-feed.php:461`.
  - In "stream" mode, comments are rows of this same query, so the same clause hides them.
  - Apply it only while the display flag is on (see the intro).
- **Flag hooks:**
  - Set the flag in `bp_before_has_activities_parse_args`. It comes from `bp_parse_args()`, `bp-core/bp-core-functions.php:381`; the key `has_activities` is at `bp-activity/bp-activity-template.php:291`. Arg: `$r`.
  - Clear it in `bp_has_activities`, `bp-activity/bp-activity-template.php:371`. Args: `$has`, `$activities_template`, `$r`.

**1.2 Wall and News Feed id pre-queries (plugin)**

- **What:** filter with SQL.
- **Where:** `Buddy_Extras_Wall::get_wall_activities()` (`includes/wall/class-buddy-extras-wall.php:316`, raw SQL at lines 331 and 342) and `get_feed_activities()` (line 373, raw SQL at lines 408 and 417).
- **Gate:** add `AND user_id NOT IN (...)` from `hidden_sql( 'user_id', bp_loggedin_user_id() )` to these queries.
- **Notes:** these queries choose 40 ids per page and pass them to `bp_has_activities( 'include=...' )` through `buddy_extras_wall_qs_filter` (`includes/wall/wall-functions.php:373`). Point 1.1 already removes hidden items from the result. Without this pre-filter, though, pages come back short or empty. Both template packs and Buddy Classic are affected.

**1.3 Single activity permalink, Nouveau "read more", REST single item**

- **What:** refuse. Return false.
- **Hook:** filter `bp_activity_user_can_read`, `bp-activity/bp-activity-functions.php:3404`.
- **Args:** `$retval`, `$user_id`, `$activity`.
- **Gate:** `member_hides( $user_id, $activity->user_id )`.
- **Notes:** this filter runs after BuddyPress's own `bp_moderate` override, so check moderators again in the callback. The function is the single check for all of these:
  - The permalink screen, `bp-activity/screens/permalink.php` (`$has_access`). The action `bp_activity_screen_single_activity_permalink` at line 149 passes `$activity`, `$has_access`.
  - Nouveau `bp_nouveau_ajax_get_single_activity_content`, `bp-templates/bp-nouveau/includes/activity/ajax.php:289`.
  - REST `BP_REST_Activity_Endpoint::can_see()`, `bp-activity/classes/class-bp-rest-activity-endpoint.php:1223`.
  - Favorites and replies (1.6, 1.7).
  - The loop query in 1.1 also drops the item from the permalink loop.

**1.4 Activity comments, display in threaded mode**

- **What:** hide. Recursively remove `->children` entries whose `user_id` the viewer hides.
- **Hooks:**
  - `bp_activity_get` (`apply_filters_ref_array`), `bp-activity/bp-activity-functions.php:1955`. Args: `&$activity` (array with `activities`), `&$r`.
  - `bp_activity_get_specific`, same file, line 2015. Args: `$activity`, `$args`, `$get_args`.
- **Gate:** `member_hides( $viewer, $comment->user_id )`. Remove the whole branch under a hidden comment.
- **Notes:**
  - Comment trees are cached per activity, for all viewers. The cache is `wp_cache_set( $activity_id, …, 'bp_activity_comments' )` at `class-bp-activity-activity.php:1775`. So prune after the cache, never inside the comment query.
  - Do not use `bp_activity_comments_user_join_filter` (line 1699). It only runs on the legacy query, and its result would be cached for everyone.
  - Use the same display flag as 1.1.
  - Comment counts in templates follow automatically, because `bp_activity_get_comment_count` (`bp-activity/bp-activity-template.php:2554`) counts `children`.
  - The same pruning covers both packs, the REST `comments` field (`prepare_activity_comments()` reads `$activity->children`), and the plugin's photo viewer replies.

**1.5 Activity comments, posting a reply**

- **What:** refuse.
- **Hook:** action `bp_activity_before_save` (`do_action_ref_array`), `bp-activity/classes/class-bp-activity-activity.php:265`.
- **Args:** `&$activity`.
- **Gate:** for `type === 'activity_comment'`, check `can_interact( $activity->user_id, $author, 'comment' )`. `$author` is the root item's author (`item_id`) and the parent comment's author (`secondary_item_id`).
- **How to refuse:**
  - If `'wp_error' === $activity->error_type`, call `$activity->errors->add()`; line 267 then returns the errors.
  - Otherwise set `$activity->component = ''`; line 271 then returns false.
- **Notes:**
  - The root check is already done by 1.3 in every handler that calls `bp_activity_user_can_read()` before `bp_activity_new_comment()`:
    - Nouveau `bp_nouveau_ajax_new_activity_comment`, `bp-templates/bp-nouveau/includes/activity/ajax.php:358` (check at line 396).
    - Legacy `bp_legacy_theme_new_activity_comment`, `bp-templates/bp-legacy/buddypress-functions.php:1087` (check at line 1113).
    - The non-JS path, `bp-activity/actions/reply.php:59`.
  - The check on the parent comment exists only at this hook. It also covers REST (`create_item` → `bp_activity_new_comment`, `class-bp-rest-activity-endpoint.php:414`).
- **Buttons:**
  - Reply button: filter `bp_activity_can_comment`, `bp-activity/bp-activity-template.php:3368`. Args: `$can_comment`, `$activity_type`. Use `bp_get_activity_user_id()` for the author.
  - Reply under a comment: filter `bp_activity_can_comment_reply`, same file, line 3415. Args: `$can_comment`, `$comment`.

**1.6 Favorites / likes (marking a favorite)**

- **What:** refuse.
- **Where:** covered by 1.3. Every handler calls `bp_activity_user_can_read()` before `bp_activity_add_user_favorite()`:
  - Nouveau `bp_nouveau_ajax_mark_activity_favorite`, `bp-templates/bp-nouveau/includes/activity/ajax.php:94`.
  - Legacy `bp_legacy_theme_mark_activity_favorite`, `buddypress-functions.php:1291`.
  - `bp-activity/actions/favorite.php:25`.
  - REST `update_favorite_permissions_check` via `can_see()`; the filter `bp_rest_activity_update_favorite_permissions_check` is at `class-bp-rest-activity-endpoint.php:863`.
  - Plugin `buddy_extras_wall_verify_favorite_request` (`includes/wall/wall-functions.php:538`).
  - Plugin `buddy_extras_photos_ajax_favorite` (`includes/photos/photos-viewer.php:573`).
- **Gate:** `member_hides` through 1.3. For block-only "react" rules, also call `can_interact( $user, $activity->user_id, 'react' )` in the same callback.
- **Notes:** `bp_activity_add_user_favorite()` (`bp-activity/bp-activity-functions.php:1086`) has no hook that can refuse. Its action `bp_activity_add_user_favorite` (line 1136) fires after the save.
- **Button:** filter `bp_activity_can_favorite`, `bp-activity-template.php:3436`. It passes no args; read `bp_get_activity_user_id()`.

**1.7 @mentions in a new post or comment (links, notifications, mention count)**

- **What:** refuse. Drop the blocked ids.
- **Hook:** filter `bp_activity_mentioned_users`, `bp-activity/bp-activity-functions.php:126`.
- **Args:** `$mentioned_users` (user_id ⇒ username).
- **Gate:** `can_interact( bp_loggedin_user_id(), $user_id, 'mention' )`.
- **Notes:**
  - Callers:
    - `bp_activity_at_name_filter_updates` (`bp-activity-filters.php:303`, on `bp_activity_before_save`). Removing a member here means no link, no notification and no mention count.
    - The display filter `bp_activity_at_name_filter` (line 244).
    - `bp_activity_adjust_mention_count` on delete (`bp-activity-functions.php:175`).
    - `BP_Media_Extractor` (`bp-core/classes/class-bp-media-extractor.php:282`).
  - The filter does not receive the author. The logged-in user is the author for front-end posting. **UNVERIFIED** for CLI, imports and REST posting on behalf of someone else.
  - Plugin: `buddy_extras_wall_input_filter` (`includes/wall/wall-functions.php:296`) also calls `bp_activity_find_mentions()`, so the "mentioned @name" text follows.
- **Second line:** filter `bp_activity_at_name_do_notifications`, `bp-activity/bp-activity-filters.php:359`.
  - Args: `true`, `$usernames`, `$user_id`, `$activity`.
  - Gate: `can_interact( $activity->user_id, $user_id, 'mention' )`.
  - It stops the notification and email only; the mention count still updates at line 362.

**1.8 Wall post on another member's profile (plugin)**

- **What:** refuse, and hide the form.
- **Where:**
  - The handler is `buddy_extras_wall_post_update()`, `includes/wall/wall-functions.php:454`. It is the Legacy `wp_ajax_post_update` replacement, registered at line 608; it prefixes `@username` when `! bp_is_my_profile() && bp_is_user()`.
  - The form is printed by `buddy_extras_wall_fallback_post_form()` (line 432) and by Buddy Classic `themes/buddy-classic/buddypress/activity/post-form.php:34`, which uses `buddy_extras_wall_is_friend()`.
  - The "wrote on X's Wall" label comes from `buddy_extras_wall_input_filter()` (line 296).
- **Gate:** `can_interact( bp_loggedin_user_id(), bp_displayed_user_id(), 'wall_post' )`.
- **Notes:**
  - Add one helper, e.g. `buddy_extras_wall_can_post( $target )`, and use it in the handler, the fallback form and the theme template. Do not change `buddy_extras_wall_is_friend()`, which also decides other things.
  - With Nouveau the plugin's handler steps aside (line 460). Nouveau's `bp_nouveau_ajax_post_update` (`bp-templates/bp-nouveau/includes/activity/ajax.php:511`) has no wall target, and Nouveau shows no post form on other members' profiles.
  - The mention that Legacy adds is also caught by 1.7.

### 2. Plugin photos

**2.1 Who may be tagged**

- **What:** refuse.
- **Where:** `buddy_media_photos_member_can_be_tagged( $activity, $member_id )`, `includes/photos/photos-tags.php:282`. Its own filter `buddy_media_photos_member_can_be_tagged` is at line 302.
- **Gate:** `can_interact( (int) $activity->user_id, $member_id, 'tag' )`.
- **Notes:** this one function is used for the tag candidates (`buddy_extras_photos_tag_candidates`, line 447, whose AJAX is `buddy_extras_photos_ajax_tag_friends`, line 1006) and for saving (`buddy_extras_photos_set_tags`, line 326). `buddy_media_photos_user_can_tag()` (line 249) decides whether the poster may tag at all. It has no target, so it is not the place for this gate. Tags made before a block stay, because `set_tags` keeps earlier tags; the Block feature should call `buddy_extras_photos_remove_tag()` (line 410) when a block is created.

**2.2 Tag names shown to a viewer**

- **What:** hide.
- **Where:** `buddy_media_photos_display_tags( $activity_id, $viewer_id )`, `includes/photos/photos-tags.php:748`. Its result feeds `buddy_extras_photos_tags_text()` (line 772).
- **Gate:** drop ids where `member_hides( $viewer_id, $tag_id )`.

**2.3 Photo listings: global All Photos / All Albums, member Photos tab, group photos**

- **What:** filter with SQL.
- **Where:**
  - Add an `exclude_user_ids` argument (or a `hidden_for` viewer argument) to `Buddy_Extras_Photo::query()` (`includes/photos/class-buddy-extras-photo.php:427`). The WHERE clause is built from line 456; the privacy fragment is at line 474.
  - Do the same in `Buddy_Extras_Album::query()` (`includes/photos/class-buddy-extras-album.php:358`, privacy fragment at line 388).
  - Alternatively, add the clause inside `buddy_media_photos_privacy_sql()` (`includes/photos/photos-privacy.php:364`, filter `buddy_media_photos_privacy_sql` at line 406, args `$sql`, `$viewer_id`, `array( type, alias )`). One place covers both queries, with column `{$alias}.user_id`.
- **Gate:** `hidden_sql( "{$alias}.user_id", $viewer_id )`.
- **Notes:**
  - Entry points:
    - Listing reads: `buddy_extras_photos_list_fetch()` (`includes/photos/photos-list.php:207`).
    - Query args per context: filter `buddy_extras_photos_list_query_args` at line 193. Global context: `buddy_extras_photos_global_list_query()` (`includes/photos/photos-global.php:249`).
    - All Albums: `buddy_extras_photos_global_albums()` (line 284).
    - Tab counts: `buddy_extras_photos_count()` (`includes/photos/photos-profile.php:105`).
  - The "posts" layout goes through `bp_has_activities()` (`buddy_extras_photos_list_post_entries`, `photos-list.php:421`), so 1.1 already covers it.
  - On a member's own Photos tab, a mute probably should not hide that member's photos. Block is already handled by 4.5 (profile 404). Only the global and group listings need the clause. This is a product decision.

**2.4 Photo viewer (single photo, its post, favorite and reply buttons)**

- **What:** hide and refuse.
- **Where:**
  - `buddy_media_photos_viewer_can_see( $item, $viewer_id )`, `includes/photos/photos-privacy.php:221`. Its filter `buddy_media_photos_viewer_can_see` (line 251) passes `$can_see`, `$item`, `$viewer_id`.
  - `buddy_extras_photos_viewer_get_activity()` (`includes/photos/photos-viewer.php:161`) reads with `bp_activity_get_specific()` outside `bp_has_activities()`, so 1.1's display flag does not cover it.
  - `buddy_media_photos_viewer_post_data()` (line 273) builds `replyUrl` and `favorite`.
- **Gates:**
  - `member_hides( $viewer_id, $item->user_id )` in `viewer_can_see`.
  - `can_interact( $viewer, $root->user_id, 'react' / 'comment' )` for the buttons in `viewer_post_data`.
- **Notes:** the favorite AJAX is covered by 1.3/1.6. Keep `buddy_media_photos_privacy_sql` and `viewer_can_see` in step, as their docblocks say.

### 3. Friends, messages, notifications, emails

**3.1 Friend request (sending)**

- **What:** refuse.
- **Notes:** `friends_add_friend()` (`bp-friends/bp-friends-functions.php:33`) has no hook that can refuse. `friends_friendship_before_save` (`bp-friends/classes/class-bp-friends-friendship.php:201`, arg `&$friendship`) cannot cancel the INSERT. So each entry point needs its own check, at a priority before BuddyPress's handler:
  - Nouveau: action `wp_ajax_friends_add_friend`, registered at `bp-templates/bp-nouveau/includes/friends/ajax.php:20-24` (closure, `add_action( 'wp_ajax_' . $action, … )` at line 49). The handler is `bp_nouveau_ajax_addremove_friend`, which calls `friends_add_friend` at line 192. Read `$_POST['item_id']`.
  - Legacy: action `wp_ajax_addremove_friend` (map at `bp-templates/bp-legacy/buddypress-functions.php:145`, `add_action` at line 187). The handler is `bp_legacy_theme_ajax_addremove_friend` (line 1506). Read `$_POST['fid']`.
  - No-JS path: `friends_action_add_friend` on `bp_actions` (`bp-friends/actions/add-friend.php:52`). Hook `bp_actions` at priority < 10.
  - REST: filter `bp_rest_friends_create_item_permissions_check`, `bp-friends/classes/class-bp-rest-friends-endpoint.php:415`. Args: `$retval`, `$request`. Return a `WP_Error`.
  - Last resort: action `friends_friendship_requested` (`bp-friends/bp-friends-functions.php:85`, variable hook `'friends_friendship_' . $action`). Args: `$id`, `$initiator`, `$friend`, `$friendship`. Delete the request after the fact.
- **Gate:** `can_interact( $initiator, $friend, 'friend_request' )`.
- **Buttons:**
  - Filter `bp_get_add_friend_button`, `bp-friends/bp-friends-template.php:318`. Return an empty array; `BP_Button` prints nothing without an `id` (`bp-core/classes/class-bp-button.php:277`).
  - Nouveau: filter `bp_nouveau_get_members_buttons`, `bp-templates/bp-nouveau/includes/members/template-tags.php:426`. Args: `$buttons`, `$user_id`, `$type`, `$args`.

**3.2 Private messages: new thread and reply**

- **What:** refuse.
- **Hook:** action `messages_message_before_save` (`do_action_ref_array`), `bp-messages/classes/class-bp-messages-message.php:131`.
- **Args:** `&$message`. It has `sender_id`, `thread_id` (empty for a new thread) and `recipients` (objects with `user_id`).
- **Gate:** `can_interact( $message->sender_id, $recipient->user_id, 'message' )` for each recipient.
- **How to refuse:** empty `$message->recipients`; line 134 then returns false, and `messages_new_message()` returns its "could not send" error.
- **Notes:**
  - Refuse the whole message rather than dropping recipients silently. The reply case uses the thread's recipients (`bp-messages/bp-messages-functions.php:89-97`), so one block in a group thread stops replies.
  - Every path goes through `messages_new_message()` (`bp-messages/bp-messages-functions.php:42`):
    - Nouveau `bp_nouveau_ajax_messages_send_message` and `bp_nouveau_ajax_messages_send_reply` (`bp-templates/bp-nouveau/includes/messages/ajax.php:102`, 170).
    - Legacy compose and reply screens.
    - REST `create_item` (filter `bp_rest_messages_create_item_permissions_check` at `bp-messages/classes/class-bp-rest-messages-endpoint.php:460`, if an earlier, clearer error is wanted).
- **Buttons:**
  - Filter `bp_get_send_message_button_args`, `bp-messages/bp-messages-template.php:1625`.
  - Public message button: filter `bp_get_send_public_message_button`, `bp-activity/bp-activity-template.php:3705`.
  - Nouveau: `bp_nouveau_get_members_buttons` (above).

**3.3 Message recipient autocomplete**

- **What:** filter. Covered by 4.1/4.3.
- **Notes:**
  - Legacy `bp_legacy_theme_ajax_messages_autocomplete_results` (`bp-templates/bp-legacy/buddypress-functions.php:1857`) calls `bp_core_get_suggestions()`.
  - Nouveau's "send to" field uses `bp_mentions` (`bp-templates/bp-nouveau/js/buddypress-messages.js:556`) → AJAX `bp_get_suggestions` → `bp_ajax_get_suggestions()` (`bp-core/bp-core-functions.php:3197`) → `BP_Members_Suggestions` → `BP_User_Query`.

**3.4 Existing message threads (inbox list)**

- **What:** nothing at query level. Keep the threads; replies are refused by 3.2.
- **Notes:** `BP_Messages_Thread::get_current_threads_for_user()` (`bp-messages/classes/class-bp-messages-thread.php:688`) calls `bp_parse_args()` without a filter key and has no WHERE filter, so there is no hook to hide threads. `bp_messages_thread_get_messages` (line 433, args `$messages`, `$thread_id`, `$r`) could hide single messages from a muted sender inside a thread if that is wanted.

**3.5 Notifications (adding one)**

- **What:** refuse, by deleting right after the save.
- **Notes:**
  - Neither `bp_notifications_add_notification()` (`bp-notifications/bp-notifications-functions.php:34`) nor `BP_Notifications_Notification::save()` can abort:
    - `bp_after_notifications_add_notification_parse_args` (from `bp-core-functions.php:401`, key at `bp-notifications-functions.php:48`) cannot stop the insert.
    - `bp_notification_before_save` (`bp-notifications/classes/class-bp-notifications-notification.php:144`) cannot cancel either.
  - Use action `bp_notification_after_save` (same file, line 182). Arg: `&$notification`. If the actor hides the recipient, call `bp_notifications_delete_notification( $notification->id )` (`bp-notifications-functions.php:103`).
- **Actor per action (from the `bp_notifications_add_notification` calls):**
  - activity `new_at_mention`, `update_reply`, `comment_reply`: `secondary_item_id` (`bp-activity/bp-activity-notifications.php:167`, 189, 211, 349, 366).
  - friends `friendship_request`: `item_id` (`bp-friends/bp-friends-notifications.php:167`). `friendship_accepted`: `item_id` (line 206).
  - messages `new_message`: `secondary_item_id` (`bp-messages/bp-messages-notifications.php:199`).
  - groups `new_membership_request`: `secondary_item_id` (`bp-groups/bp-groups-notifications.php:130`).
- **Gate:** `member_hides( $notification->user_id, $actor )`. A muted actor does not notify.
- **Notes:** most cases are already stopped upstream by 1.5, 1.7, 3.1 and 3.2. This point catches comments from muted members, which are allowed to post. The plugin's own notifications go through `buddy_extras_notify()`, which per `docs/foundation.md` §4 applies the gates itself.
- **Display:** filter `bp_notifications_get_where_conditions`, `class-bp-notifications-notification.php:406`. Args: `$where_conditions`, `$args`, `$select_sql`, `$from_sql`, `$join_sql`, `$meta_query_sql`. Use it only if notifications created before a block should disappear. The actor column differs per action (see above), so this is not one simple clause.

**3.6 Emails**

- **What:** refuse.
- **Hooks:**
  - Action `bp_send_email` (`do_action_ref_array`), `bp-core/bp-core-functions.php:3860`. Args: `&$email`, `$email_type`, `$to`, `$args` (tokens).
  - Then filter `bp_email_validate`, `bp-core/classes/class-bp-email.php:1034`. Args: `$retval`, `$email`. Return a `WP_Error` to stop the send.
- **Gate:** `member_hides( $recipient, $actor )`.
- **Notes:**
  - The actor tokens checked are `commenter.id` (`activity-comment`, `activity-comment-author`; `bp-activity-functions.php:3969`, 4018), `initiator.id` (`friends-request`; `bp-friends-functions.php:888`) and `inviter.id` (`groups-invitation`; `bp-groups/bp-groups-notifications.php:367`).
  - Mention emails are already stopped by 1.7.
  - **UNVERIFIED:** actor tokens for the other email types (e.g. `messages-unread`, `groups-at-message`). Messages are stopped upstream by 3.2.

### 4. Members, groups, search

**4.1 Member directory, member search, site-wide search, friends lists, Nouveau and Legacy AJAX**

- **What:** filter with SQL.
- **Hook:** filter `bp_user_query_uid_clauses` (`apply_filters_ref_array`), `bp-core/classes/class-bp-user-query.php:516`.
- **Args:** `$sql` (array with `where`), `&$query`. Add `hidden_sql( "u.{$query->uid_name}", $viewer )`. `uid_name` is `ID` or `user_id` depending on the query type (line 287).
- **Alternative:** action `bp_pre_user_query_construct` (line 203, arg `&$query`). Merge ids into `$query->query_vars['exclude']`; line 411 turns them into `NOT IN`.
- **Gate:** `hidden_sql` / `hidden_ids` with `array( 'mutes' => false )` (blocks only).
- **Notes:**
  - Every member list goes through `BP_User_Query`:
    - The directory, via `bp_has_members`.
    - Nouveau `bp_nouveau_ajax_object_template_loader` and Legacy `bp_legacy_theme_object_template_loader` (`buddypress-functions.php:843`).
    - Friends lists and friend requests.
    - The @mention friends preload `bp_friends_prime_mentions_results` (`bp-friends/bp-friends-functions.php:804`).
    - REST members `get_items` (through `bp_core_get_users`).
    - The plugin's tag candidates (`photos-tags.php:447`).
  - Site-wide search `bp_core_action_search_site()` (`bp-core/bp-core-functions.php:2644`) only redirects to the directory with `s=`. Its filter `bp_core_search_site` (line 2726) is the URL only; the directory query enforces.
  - Skip in wp-admin (`is_admin() && ! wp_doing_ajax()`).
- **Counts:** the total member count `bp_get_total_member_count` (`bp-core/bp-core-template.php:1011`) is a cached site-wide count and is fine as-is. The directory's "Viewing x of N" uses the query's own `total_users`, which follows the clause.

**4.2 @mention autocomplete (Legacy, Nouveau, TinyMCE, message "send to")**

- **What:** filter. Already covered by 4.1, because `BP_Members_Suggestions::get_suggestions()` runs a `BP_User_Query`.
- **Explicit points if wanted:**
  - Filter `bp_members_suggestions_query_args`, `bp-core/classes/class-bp-members-suggestions.php:109`. Args: `$user_query`, `$suggestions`. Add `exclude`.
  - Filter `bp_members_suggestions_get_suggestions`, line 140. Args: `$results` (objects with `user_id`), `$suggestions`.
  - Group suggestions: filter `bp_groups_member_suggestions_query_args`, `bp-groups/classes/class-bp-groups-member-suggestions.php:139`. It already sets `exclude` (line 125): merge into it, do not overwrite.
  - Final filter `bp_core_get_suggestions`, `bp-core/bp-core-functions.php:3155`. Args: `$retval`, `$args`.
- **Gate:** `can_interact( $viewer, $id, 'mention' )` or `hidden_ids`.
- **Notes:** the JS calls AJAX `bp_get_suggestions` (`bp-activity/js/mentions.js:179`) in both packs. BuddyPress 14.5.7 has no REST suggestions endpoint: grep finds no suggestions route among the bundled `class-bp-rest-*` files.

**4.3 Group members list (and group invite candidates)**

- **What:** filter. Covered by 4.1: `BP_Group_Member_Query extends BP_User_Query` (`bp-groups/classes/class-bp-group-member-query.php:42`), and Nouveau's invite list uses `BP_Nouveau_Group_Invite_Query extends BP_User_Query` (`bp-templates/bp-nouveau/includes/groups/classes.php:18`, used at `includes/groups/functions.php:319`).
- **Notes:**
  - Make an exception for the group admin "Manage Members" screens (`bp_is_group_admin_page()`) and wp-admin, so group admins can still see and ban everyone.
  - `bp_group_member_query_group_member_ids` (`class-bp-group-member-query.php:372`) is not needed.

**4.4 Group directory**

- **What:** nothing. Groups are not authored content in the directory, and group member counts (group meta `total_member_count`) are fine as-is. A group created by a blocked member stays listed.

**4.5 Member profile page**

- **What:** refuse with a 404, for block only (not mute).
- **Hook:** action `bp_screens`, `bp-core/bp-core-dependency.php:412`. No args. Run at a priority before 10 and call `bp_do_404()` when `bp_is_user() && ! bp_is_my_profile()` and `blocked( bp_loggedin_user_id(), bp_displayed_user_id() )`.
- **Alternative:** `bp_template_redirect` (line 469).
- **Notes:** BuddyPress's own spammer 404 is hard-coded in `BP_Members_Component::parse_query()` (`bp-members/classes/class-bp-members-component.php:843-847`) with no filter, so a parallel check is needed. This also covers the member's Photos tab, Wall, friends and activity subpages and their RSS feed. Skip for moderators.
- **REST:** filter `bp_rest_members_get_item_permissions_check`, `bp-members/classes/class-bp-rest-members-endpoint.php:308`. Args: `$retval`, `$request`.

**4.6 Group invites (sending)**

- **What:** refuse.
- **Hook:** filter `bp_after_add_invitation_parse_args`. It is dynamic, from `bp-core/bp-core-functions.php:401`; the key `add_invitation` is at `bp-core/classes/class-bp-invitation-manager.php:94`. Arg: `$r`.
- **How to refuse:** set `$r['inviter_id'] = 0` when `$r['type'] === 'invite'` and `! can_interact( $r['inviter_id'], $r['user_id'], 'group_invite' )`. `add_invitation()` then returns false at line 97.
- **Notes:**
  - This covers `groups_invite_user()` (`bp-groups/bp-groups-functions.php`, add at line 1665), Nouveau `bp_nouveau_ajax_send_group_invites`, Legacy and REST group invites.
  - It also runs for membership requests and site invitations (`BP_Members_Invitation_Manager`), so check `type` and `user_id`.
  - Context `group_invite` (listed in `buddy_extras_can_interact()`'s docblock; add it to the contract's list in `docs/foundation.md`).

### 5. REST API

BuddyPress 14.5.7 bundles the REST API in core: `bp_rest_in_buddypress()` (`bp-core/bp-core-rest-api.php:35`), namespace `buddypress/v1` (lines 108 and 127). The bundled endpoints include `BP_REST_Activity_Endpoint`, `BP_REST_Members_Endpoint`, `BP_REST_Messages_Endpoint`, `BP_REST_Friends_Endpoint` and `BP_REST_Notifications_Endpoint`.

**5.1 Activity**

- **Listing:** `get_items` calls `bp_activity_get()` (`class-bp-rest-activity-endpoint.php:228`), so 1.1 and 1.4 apply.
  - Set the display flag in filter `bp_rest_activity_get_items_query_args` (line 225, args `$args`, `$request`).
  - Clear it in action `bp_rest_activity_get_items` (line 249, args `$activities`, `$response`, `$request`).
- **Single item, favorite:** 1.3 through `can_see()`.
- **Comment create:** 1.5.

**5.2 Members**

- `get_items`: 4.1. The query args are also filterable at `bp_rest_members_get_items_query_args`, `class-bp-rest-members-endpoint.php:165`.
- `get_item`: 4.5.

**5.3 Messages**

- Create: 3.2.
- Listing threads: 3.4 (nothing).

**5.4 Friends**

- Create: 3.1, filter `bp_rest_friends_create_item_permissions_check`, line 415.

**5.5 Notifications**

- Creation through REST uses the same permission check as listing (`bp_rest_notifications_create_item_permissions_check`, `bp-notifications/classes/class-bp-rest-notifications-endpoint.php:351`, args `$retval`, `$request`). A notification created this way is still caught by 3.5 (`bp_notification_after_save`). The listing follows 3.5 "Display" if that is implemented.

### 6. Forums (bbPress 2.6.23, optional)

**6.1 Topic and reply loops**

- **What:** filter.
- **Hooks:** filters `bbp_after_has_topics_parse_args` and `bbp_after_has_replies_parse_args`. Both come from `bbp_parse_args()`, `bbpress/includes/common/functions.php:2707`; the keys are at `includes/topics/template.php:219` and `includes/replies/template.php:194`.
- **Args:** `$r` (WP_Query args), `$args`, `$defaults`.
- **Gate:** add `author__not_in => hidden_ids( $viewer )`.
- **Notes:** this hides whole replies; with threaded replies, the children of a hidden reply can be orphaned. Posting into a blocked member's topic: filter `bbp_new_reply_pre_insert` (`includes/replies/functions.php:412`). **UNVERIFIED** whether bbPress offers a clean refusal path there. This was not checked further because forums are outside the listed scope.

### What was checked

- Points listed: 30 (1.1–1.8, 2.1–2.4, 3.1–3.6, 4.1–4.6, 5.1–5.5, 6.1).
- Fully verified: 27. Points with an UNVERIFIED part: 3.
- Hooks verified literally in source: every BuddyPress, bbPress and plugin hook and function named above. Dynamic `bp_parse_args` / `bbp_parse_args` hooks were verified through the line that builds the name plus the line that passes the key.
- UNVERIFIED: 3.
  - 1.7: the actor when a post is made by anyone other than the logged-in user (CLI, import, REST on behalf of someone else).
  - 3.6: actor tokens of the remaining email types.
  - 6.1: a clean refusal path in bbPress when posting a reply.
