# Relations (foundation layer 2)

Developer notes for `includes/core/relations/`. The contract is
[`../foundation.md`](../foundation.md), section "2. Relations". Since 1.5.0.

## Files

| File | What |
| --- | --- |
| `load.php` | Requires the files below (from `includes/core/load.php`, before BuddyPress loads). |
| `class-buddy-extras-relations-schema.php` | Table names, dbDelta SQL, `install()`, `tables_exist()` (asks the database) and `ready()` (cheap). |
| `class-buddy-extras-relations.php` | The store: type registry, reads, writes, priming, cache, bulk deletes. |
| `relations-functions.php` | The public API (below). |
| `relations-cleanup.php` | Deleted members, activity items and comments. |
| `relations-likes.php` | The `like` type, the favorites mirror, `buddy_extras_relations_likes_in_sync()`. |
| `class-buddy-extras-likes-backfill.php` | The resumable, idempotent copy of existing favorites. |
| `relations-personal-data.php` | Exporters and eraser. |

## Tables

Prefix: **BuddyPress's** (`bp_core_get_table_prefix()`, which is the
network's base prefix on multisite; `$wpdb->base_prefix` if BuddyPress is not
loaded). Members, activity items and comments are network-wide in
BuddyPress, so relations between them are too: one pair of tables per
network, like `bp_activity`. A consequence: deleting a site never touches
them (WordPress drops only that site's own tables), and the backfill state is
kept in network options. The photos tables (Buddy Media's) are per site (`$wpdb->prefix`);
that is right for them (attachments are per site) and stays.

`{prefix}buddy_extras_member_relations`

| Column | Type |
| --- | --- |
| `id` | bigint(20) unsigned, auto increment, primary key |
| `user_id` | bigint(20) unsigned: who |
| `target_id` | bigint(20) unsigned: whom |
| `type` | varchar(20) |
| `date_recorded` | datetime, GMT |

Keys: `UNIQUE user_target_type (user_id, target_id, type)` (also "does X …
Y" and the page-of-members check), `user_type_date (user_id, type,
date_recorded)` (whom X follows, newest first, count), `target_type_date
(target_id, type, date_recorded)` (X's followers, newest first, count).

`{prefix}buddy_extras_content_relations`

| Column | Type |
| --- | --- |
| `id` | bigint(20) unsigned, auto increment, primary key |
| `user_id` | bigint(20) unsigned |
| `object_type` | varchar(20): `activity`, `activity_comment`, later `topic`, `reply`, `photo`, `message` |
| `object_id` | bigint(20) unsigned |
| `type` | varchar(20) |
| `value` | varchar(64), `''` when unused |
| `date_recorded` | datetime, GMT |

Keys: `UNIQUE user_object_value (user_id, object_type, object_id, type,
value)`, `object_type_value (object_type, object_id, type, value)` (counts
per object and value, members of an object, cleanup), `user_type_date
(user_id, type, date_recorded)` (a member's bookmarks newest first),
`type_date (type, date_recorded)` (Trending).

**Why the unique key includes `value`:** the contract wants one row per
member, object and type unless the type is multi-valued. A database key can
not depend on a registration, so the key allows one row per value, and the
API keeps single-valued types at one row: `set()` updates the row there is,
and after an insert deletes any other row of the same member, object and
type (two requests racing with different values end with the newest).
The key is 432 bytes in utf8mb4, under the 767-byte limit of old MySQL.

Only dbDelta-friendly SQL; nothing engine-specific. Tested on SQLite (the
local sites); the same statements as the Photos tables, which run on MySQL.

### "Tables exist" on every request

`Buddy_Extras_Relations_Schema::ready()` reads two options and never asks the
database: this site's `bc_extras_db_version` ≥ 6 (autoloaded), else the
network option `buddy_extras_relations_schema` that `install()` writes once
the tables exist. The second covers the time between creating the tables and
the end of the backfill, when the data version is still 5 but the mirror
must already write. Every API function returns false or an empty result
until `ready()`.

## Migration (data version 6)

`Buddy_Extras_Migration::DB_VERSION` is 6. Two steps after the existing ones:

- `relations` (`install_relations_tables()`): dbDelta on every run, like the
  Photos tables; report `created`, `upgraded` or `exists`.
- `likes` (`backfill_likes()`): `Buddy_Extras_Likes_Backfill::run()`.
  - Automatic runs (activation, theme switch, `init` while the version is
    older): one pass of 500 members per request, from the cursor; while not
    finished the report says `paused` and the data version is **not**
    raised, so the next request goes on (as the Photos 1.0 copy does). Once
    finished it is not run again by the automatic runs (`exists`).
  - `wp buddy-extras migrate`: from the first member, until finished, adding
    only missing rows (`--batch-size` also sets the members per pass;
    `--dry-run` counts).
  - Without BuddyPress's activity component it reports `skipped (the
    activity component is off)` and does not hold the version back; run
    `wp buddy-extras migrate` after switching the component on.

## Public API

All in `relations-functions.php`, all `@since 1.5.0`. None checks
capabilities or nonces.

- `buddy_extras_register_relation_type( $kind, $type, $args )`: `$kind`
  `member` or `content`; `$type` lowercase letters, digits, `-`, `_`, 1–20
  characters. `$args`: `label` (callable, for the export), `multiple`
  (content), `self` (member: may relate to oneself; default false),
  `object_types` (content, required), `sanitize_value` (content, callable).
  Returns false for anything invalid. Register before use (on load or
  `init`); unknown types are refused everywhere.
- `buddy_extras_get_relation_type()`, `buddy_extras_relations_ready()`.
- Member: `buddy_extras_member_relation_add|remove|exists( $user_id, $target_id, $type )`,
  `buddy_extras_member_relation_ids( $user_id, $type, $direction = 'to', $args )`
  (`'to'`: the members `$user_id` has it to, whom X follows; `'from'`: those
  who have it to `$user_id`, X's followers; newest first; `per_page`
  (0 = all), `page`), `buddy_extras_member_relation_count( $user_id, $type, $direction )`,
  `buddy_extras_member_relations_prime( $user_id, $member_ids, $types = array() )`
  (both directions in one query: mutual checks for a page of members).
- Content: `buddy_extras_content_relation_set( $user_id, $object_type, $object_id, $type, $value = '' )`,
  `buddy_extras_content_relation_remove( …, $value = null )` (null: every value),
  `buddy_extras_content_relation_get()` (single-valued: the value, `''` or
  null for none; multi-valued: the values array),
  `buddy_extras_content_relation_counts( $object_type, $object_id, $type )`
  (value ⇒ count, largest first; sum for the total),
  `buddy_extras_content_relation_users( $object_type, $object_id, $type, $args )`
  (`value`, `per_page`, `page`; newest first),
  `buddy_extras_content_relation_objects( $user_id, $object_type, $type, $args )`
  (`value`, `per_page`, `page`, `order`; newest first),
  `buddy_extras_content_relation_top_objects( $object_type, $type, $args )`
  (`since`, `limit`; Trending, cached five minutes and not invalidated),
  `buddy_extras_content_relations_prime( $object_type, $object_ids, $user_id = 0 )`
  (counts of every type plus the member's own rows, two queries; for an
  activity page call it for `activity` with the entries and for
  `activity_comment` with their comments).
- Values: text-sanitised (`sanitize_text_field`, emoji kept), at most 64
  characters; longer is refused, not cut.
- Writes return whether the relation is (or is no longer) there afterwards;
  false when refused. Actions fire only on a real change.

### Actions and filters

- `buddy_extras_member_relation_added|removed( $user_id, $target_id, $type )`.
- `buddy_extras_content_relation_set( $user_id, $object_type, $object_id, $type, $value, $old_value )`
  (`$old_value` null for a new row).
- `buddy_extras_content_relation_removed( $user_id, $object_type, $object_id, $type, $value )`, once per value.
- `buddy_extras_relations_deleted( $what, $ids, $deleted )`: bulk deletes
  (cleanup, erasure), which fire no per-row actions.
- `buddy_extras_member_relation_allowed( true, $user_id, $target_id, $type, $action )`
  and `buddy_extras_content_relation_allowed( true, $user_id, $object_type, $object_id, $type, $value, $action )`
  (`$action` `add`/`set` or `remove`): return false to veto. The visibility
  layer's block gates belong here.
- `buddy_extras_relations_personal_data_per_page` (100).

### Cache

Group `buddy_extras_relations`. A change deletes exactly the keys it
affects: the pair's "exists", both members' counts, and a salt for each
member's lists (member relations); the member's rows on the object, the
object's counts, a salt for the object's member lists and one for the
member's object lists (content relations). The key list is in
`Buddy_Extras_Relations::cache_key()`. Bulk deletes (a deleted member,
deleted items, erasure, the backfill) bump one group-wide salt instead.

## Cleanup

- `deleted_user`: every row of the member, both tables, and member rows
  pointing at them. On multisite only when the account is gone from the
  network (`wp_delete_user()` there removes from one site and fires the same
  hook; the code checks the users table).
- `bp_activity_deleted_activities`: rows of the ids with object type
  `activity` or `activity_comment` (BuddyPress lists comments deleted with a
  post, and a comment's replies).
- Site deletion: nothing (network tables).

## Personal data

- Exporter `buddy-extras-member-relations` ("Member relations"): the
  relations the member made, grouped by type (`buddy-extras-relations-member-<type>`),
  with the other member's name and the date. Relations others made to them
  are **not** exported: they are the other member's data, and a block must
  not be revealed to the blocked member.
- Exporter `buddy-extras-content-relations` ("Likes, reactions and other
  relations to posts"): the member's rows, grouped by type
  (`buddy-extras-relations-content-<type>`), with the item's address, the
  value if any, the date. Filter `buddy_extras_relations_export_item( $item, $row )`
  (3.0.0) changes one item: the stored-data layer says what a poll vote chose.
- Eraser `buddy-extras-relations` ("Relations"): removes the member's
  favorites through `bp_activity_remove_user_favorite()` (100 per request,
  so BuddyPress's like counts drop and the mirror follows; favorites of
  deleted items are cleared at the end), then every row of the member and
  every member row pointing at them.

## Likes

Favorites stay the source of truth: nothing in the plugin reads the table
yet. `bp_activity_add_user_favorite` / `bp_activity_remove_user_favorite`
(fired by every path: the Wall's and Buddy Classic's AJAX handlers, both
template packs, the REST API) set or remove a `like` row (value `''`;
object type `activity_comment` for a comment, else `activity`). The mirror
bypasses the veto filters (the favorite is already stored).
`buddy_extras_relations_likes_differences( $user_ids = null )` and
`buddy_extras_relations_likes_in_sync( $user_ids = null )` compare the two,
ignoring favorites of deleted items (BuddyPress leaves those in user meta).

Backfill (`Buddy_Extras_Likes_Backfill`): walks the `bp_favorite_activities`
rows of the user meta table by `user_id`, 500 members per pass, four
queries a pass (meta, the items' types and dates, existing rows, one
multi-row insert in chunks of 200; on a unique-key clash it falls back to
one row at a time). Cursor in the network option
`buddy_extras_likes_backfill_cursor` after each finished pass, so an
interrupted run redoes at most one pass, and existing rows are skipped.
Finished: `buddy_extras_likes_backfill_done` (a timestamp). A copied like's
date is the item's date (the real one is unknown; the item's is never later,
so Trending is not flooded by old likes). It never deletes a row.

## For the integration pass

- `AGENTS.md`: add the layer to the Layout table and "Fixed decisions"
  (tables with BuddyPress's prefix, network options, data version 6, likes
  mirrored but favorites the source), and `test-relations.php` /
  `core-relations.spec.js` to Checks.
- `uninstall.php` (registry layer): the tables and the rows stay always
  (members' data). With "delete data" it may remove the options
  `buddy_extras_relations_schema`, `buddy_extras_likes_backfill_cursor`,
  `buddy_extras_likes_backfill_done` (network options: `delete_site_option()`);
  if it removes them, a later reinstall runs the backfill again, which is
  harmless. I left `uninstall.php` alone.
- Module registry: the layer is not a module (always on with the plugin,
  like the Photos data layer); register nothing.
- New strings: "Likes", "Member relations", "Likes, reactions and other
  relations to posts", "Relations", "Member", "Since", "Item", "Value",
  "Date". Regenerate the `.pot`.
- Changelog for site owners: none needed (nothing visible). If one is
  wanted: "Changed: likes are also recorded in a new table, ready for
  reactions; nothing changes in how they look or work."
- Visibility layer: plug the block gates into the two `_allowed` filters,
  and read blocks and mutes with `buddy_extras_member_relation_exists()` /
  `_ids()` once those types are registered (`block`, `mute`; not registered
  here).

## Risks

- Likes made or removed while the plugin is inactive are not mirrored.
  `wp buddy-extras migrate` adds the missing ones; rows whose favorite was
  removed meanwhile stay until something prunes them (not built: the
  migration only adds). `buddy_extras_relations_likes_differences()` shows
  both.
- The eraser changes BuddyPress data (removes the member's favorites). That
  is deliberate (otherwise the erased member's likes would stay visible and
  the mirror would be out of sync) but is a behaviour BuddyPress's own
  eraser does not have.
- Not measured on MySQL here (no MySQL site); the SQL is plain and the
  multi-row insert and `%i` are used elsewhere in the plugin already.
