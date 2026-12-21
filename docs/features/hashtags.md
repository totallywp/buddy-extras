# Hashtags (`hashtags`, roadmap `CMP-04`)

> **Moved.** This module is in Buddy Extras Pro (`totallywp/buddy-extras-pro`) since the split ([`../pro.md`](../pro.md)), and
> its notes are kept up there. This copy is not.

Developer notes. The member and site-owner side is in
[`../user-guide/hashtags.md`](../user-guide/hashtags.md).

| File | What |
| --- | --- |
| `includes/hashtags/module.php` | Registration: off by default, experimental, settings `hashtags_max` (10, 1 to 50) and `hashtags_suggestions` (on), tab `hashtags`, `tables` (the dbDelta SQL), options `buddy_extras_hashtags_schema` and `buddy_extras_hashtags_backfill` |
| `includes/hashtags/hashtags-functions.php` | Table, parser, saving, linking, the feed, the settings page |
| `includes/hashtags/hashtags-backfill.php`, `assets/js/hashtags-admin.js` | "Older posts": the runner, the card on the settings page, AJAX and no-JavaScript requests; `wp buddy-extras index-hashtags` is in `includes/class-buddy-extras-cli.php` |
| `includes/hashtags/hashtags-search.php`, `assets/js/hashtags-search.js` | A search for one `#tag` goes to its feed |
| `includes/hashtags/hashtags-suggestions.php`, `assets/js/hashtags-suggestions.js` | Suggestions while typing `#`, in the list shared with Mentions (`includes/mentions/suggestions.php`, `assets/js/suggestions.js`, `assets/css/suggestions.css`; `mentions.md`) |
| `tests/integration/features/test-hashtags.php`, `tests/e2e/specs/feature-hashtags.spec.js` | Tests |

## Storage

`{bp_core_get_table_prefix()}buddy_extras_hashtags`: `id`, `activity_id`,
`tag_key` (NFC, lower case; `utf8mb4_bin` on MySQL so `#résumé` and `#resume`
stay apart), `tag` (as first written in that item), `date_recorded` (the
item's date). Keys `(tag_key, activity_id)`, `(activity_id)`,
`(date_recorded, tag_key)`. Created by `buddy_extras_hashtags_maybe_install()`
when the module loads switched on (schema number `BUDDY_EXTRAS_HASHTAGS_SCHEMA`
in `buddy_extras_hashtags_schema`); `Buddy_Extras_Migration::DB_VERSION` is not
touched. **Uninstall:** the registration declares the table through `tables`;
the integration pass must make `uninstall.php` drop declared tables.

Trending (a later row) is one query on the date index:

```sql
SELECT tag_key, COUNT(*) AS uses
FROM {prefix}buddy_extras_hashtags
WHERE date_recorded >= %s          -- now minus N days
GROUP BY tag_key ORDER BY uses DESC LIMIT 10;
```

`(date_recorded, tag_key)` is a covering index for it: a range scan over
the last N days, grouped without touching the rows. Privacy for a trending
list (tags only used in hidden groups) must be decided with that row: join
the activity table and apply `hide_sitewide = 0` there.

## Parsing (`buddy_extras_hashtags_walk()`, `_parse()`)

`#` then Unicode letters, marks, digits and `_`, at least one letter, at most
50 characters (longer runs are not tags), not after a letter, mark, digit,
`_`, `&` (entities), `/`, `=`, `@`, `-` or `#`, and not glued to the end of a
link (`@bob</a>#x`). Skipped: attributes, `a` (so @mentions, stored by
BuddyPress as links), `code`, `pre`, `script`, `style`, `textarea`, and URLs
written as text. One row per key per item, first spelling kept; the cap
counts distinct keys.

## Saving

- `bp_activity_after_save` (new items and every edit, Edit Activity's
  included) calls `buddy_extras_hashtags_index_activity()`, which replaces
  the item's rows; types `activity_update` and `activity_comment` (filter
  `buddy_extras_hashtags_activity_types`); spam is not indexed.
- `bp_activity_deleted_activities` removes rows (posts, replies, a deleted
  member's items).
- Only while the module is on (nothing runs while it is off, as the module
  rules ask). Items saved, edited or deleted while it is off are not
  reindexed: deleted ones drop out of feeds anyway (the feed joins the
  activity table); edited ones keep their old tags until the next edit.
  The owner can run "Older posts" again for those.

## Older posts

Posts written before the module was switched on (or edited while it was off)
get their rows from a run the site owner starts; nothing starts by itself.

- `buddy_extras_hashtags_backfill_step( $start, $batch )` is one batch: 200
  items (`BUDDY_EXTRAS_HASHTAGS_BACKFILL_BATCH`) by id, at most about 5
  seconds. Items are those of `buddy_extras_hashtags_types()`, whatever their
  group's privacy (the feed and the suggestions apply it). An item is passed
  to `buddy_extras_hashtags_index_activity()` when it holds a `#` or has rows
  already (a hashtag edited away while the module was off); the rest cost no
  write.
- State in the option `buddy_extras_hashtags_backfill` (not autoloaded):
  `last` (highest id at the start: newer items are stored when saved),
  `cursor`, `total`, `processed`, `tagged`, `started`, `finished`. A run that
  is not finished always goes on; a finished one starts again only with
  `$start`. Running twice gives the same rows.
- A transient (`buddy_extras_hashtags_backfill_lock`, 2 minutes) keeps two
  windows from doing a batch at once; the second is told so (409).
- The card (tab Hashtags, only while the module runs) shows how many are to
  do, the button, progress and "Done". Before the first run every post and
  reply counts as to do, also those already stored since the module was
  switched on: the table cannot tell a post without hashtags from one never
  looked at.
- `manage_options` and a nonce, as the settings page.

## Linking

At display time only: `bp_get_activity_content_body` and
`bp_activity_comment_content` at priority 20 (after BuddyPress's filters).
BuddyPress also runs `bp_activity_comment_content` when it **saves** a reply
(context `new`), so replies are linked only for `get`. Output:
`<a class="buddy-extras-hashtag" href="…/activity/hashtag/<key>/">#Tag</a>`,
URL through `esc_url()` and `rawurlencode()`, text through `esc_html()`;
only letters, digits and `_` can be in a tag, so nothing around it ends up
inside the link. Cached per text in the object cache group
`buddy_extras_hashtags_html`. Switching the module off leaves plain text.

## The feed

- `/<activity root>/hashtag/<tag>/` reaches `bp_screens` through BuddyPress
  12+'s own activity rewrite rules (action `hashtag`, action variable the
  tag); no rewrite rule is added, so switching the module on or off needs
  no permalink flush. Without the module BuddyPress answers as before for an
  unknown action.
- `buddy_extras_hashtags_screen()` (on `bp_screens` 5) reads the tag, then
  clears `current_action` and `action_variables`, so BuddyPress treats the
  page as its activity directory (theme compat, both packs' templates,
  scopes, filters, RSS link). A second action variable gives a 404.
- The stream's `bp_has_activities()` is marked (`bp_after_has_activities_parse_args`,
  except for `include`/`in` single-item renders such as a new post or Edit
  Activity's re-render) and `bp_activity_get_where_conditions` adds:
  items with the tag, or posts with a reply that has it, and
  `buddy_extras_hidden_members_sql( 'a.user_id' )` (blocks and mutes of the
  visibility layer). Everything else is BuddyPress's query: hidden and
  private groups (`hide_sitewide`), spam, the Wall's rules.
- In AJAX (filters, Load More, Nouveau's stream) the tag comes from the
  referring address (`wp_get_referer()`), the same page.
- Heading `<h2 class="buddy-extras-hashtag-heading">#key</h2>` on
  `bp_before_directory_activity_content` (both packs). bp-legacy's
  no-JavaScript "Load More" link keeps the feed address.

## Search

When the whole search text is one hashtag (`buddy_extras_hashtags_in_search()`,
the parser's own opinion), the activity directory asked for with it in
`activity_search` (or `s`, unless WordPress's own search is running)
redirects to the feed, on `bp_screens` 4. Who gets there:

- Nouveau's search form without JavaScript; with it the pack answers in the
  page, so `hashtags-search.js` takes the submit first (capture phase) and
  goes to the same address. The script only looks whether it could be a
  hashtag; the server decides.
- BuddyPress's site search (`/search/`, `search-which=activity`), in any pack.
- bp-legacy and Buddy Classic print no activity search form. A child theme's
  own (`.dir-search` with `activity_search`) is taken as Nouveau's.

Only the site-wide stream (and a hashtag's page, which is the same form).
Nouveau's search inside a group or a profile stays there: the feed covers the
site and leaves out hidden groups.

## Suggestions

`buddy_extras_hashtags_suggest( $viewer_id, $term, $limit )`: hashtags that
start with the term, most used first, then by name, 8 at most, with the number
of posts. Counted: distinct posts in the public stream (`hide_sitewide = 0`,
not spam, `buddy_extras_hidden_members_sql()`: no blocked or muted member),
a reply counting for its post, and only when both pass. A hashtag used only in
hidden or private groups is suggested to nobody, not even their members: its
page would be empty. What another plugin hides from the stream with its own
query condition is not known here: filter `buddy_extras_hashtags_suggestions`.
One query on the `tag_activity` index. AJAX `buddy_extras_hashtags` (GET,
logged-in, nonce).

The script asks 200 ms after the last key, from one character on, and keeps
the answers in the page; an answer with fewer than 8 held every match and
answers longer terms too. Differences from Mentions: nothing found closes the
list silently (a new hashtag is normal), a list that no longer fits what is
typed closes at once, and no option is active until Down or Up. What is typed
is a hashtag already, perhaps a new one (`#art` next to `#artist`), so Enter
and Tab must not change it. Inserted is the key (lower case), as on the
feed's heading.

## Not done

- A feed of a tag inside one group (out of scope).
- Trending hashtags (a later row; the query is above).

## Who may see a post (1.6.0)

The tag page is BuddyPress's own query, so the audience rule (LIST) shows each
viewer the posts meant for them; a reply has its post's audience. The
suggestions' own SQL (`buddy_extras_hashtags_suggest()`) uses
`buddy_extras_activity_audience_unhidden_sql()` in place of
`hide_sitewide = 0` and `buddy_extras_activity_audience_sql()` for the
viewer, on the post and on a reply's post: still one query, and while no
audience counts the same SQL as before.
