# Member Privacy (`includes/member-privacy/`)

Developer notes. Members answer five questions on Settings > Privacy: who can
open their profile, who can send them friend requests and private messages,
whether they are in the members list, and whether others see when they were
last active. Module id `member_privacy`, off by default, experimental, since
1.6.0. Everything starts open.

## Files

| File | What |
| --- | --- |
| `includes/member-privacy/module.php` | Registration, the five settings (`member_privacy_profile`, `_requests`, `_messages`, `_listed`, `_active`, all on), the settings page. |
| `includes/member-privacy/member-privacy-functions.php` | Loaded whenever BuddyPress is: questions, answers, the checks other code may ask, the same rules as SQL, the exporter. |
| `includes/member-privacy/member-privacy-lists.php` | Only while active: members lists, search, suggestions, last active. |
| `includes/member-privacy/member-privacy-profile.php` | Only while active: the closed profile, REST. |
| `includes/member-privacy/member-privacy-contact.php` | Only while active: friend requests, private messages. |
| `includes/member-privacy/member-privacy-screen.php` | Only while active: Settings > Privacy. |
| `templates/buddypress/members/single/closed-profile.php` | The closed profile; a theme can override it in its `buddypress` folder. |
| `assets/css/member-privacy.css` | On the page and on a closed profile only. No script. |
| `tests/integration/features/test-member-privacy.php` | Question × answer × viewer × way in, with real requests; either pack. |
| `tests/e2e/specs/feature-member-privacy.spec.js` | The page and what a friend, a stranger and a visitor get, desktop and phone. |

## For other code

```php
buddy_extras_member_can_open_profile( $member_id, $viewer_id );
buddy_extras_member_can_be_befriended( $member_id, $viewer_id );
buddy_extras_member_can_be_messaged( $member_id, $viewer_id );
buddy_extras_member_is_listed( $member_id, $viewer_id );
buddy_extras_member_shows_last_active( $member_id, $viewer_id );
```

Each has a filter of its own name ( `$can`, `$member_id`, `$viewer_id` ).
Viewer `null` is the current member, `0` a visitor. The first three also say
no across a block. With the module off, or a question the site does not ask,
they answer "open" (the block still counts).

Lists do it in SQL: `buddy_extras_member_closed_sql()`, `_unlisted_sql()` and
`_inactive_sql()` ( `$column`, `$viewer_id` ) return `''` or a condition that
is **true for the members to leave out**; put `NOT ` before it. `''` also when
no member on the site gave such an answer (or only friends of the viewer did):
then a list is exactly BuddyPress's own query. Ask
`buddy_extras_member_privacy_viewer()` who the list is for: `null` means leave
nobody out (a moderator, wp-admin, cron). A filter on one of the five checks
does not change the lists: use the SQL filter of the same rule too.

Action `buddy_extras_member_privacy_saved` ( `$member_id` ).

## Storage

User meta `buddy_extras_member_privacy_<question>`, only for an answer other
than the open one. So a list only looks at members who chose something, by the
index on `meta_key`. No option, no table. Uninstall with "delete data" removes
it (every user meta that starts with `buddy_extras_`); it goes with a deleted
member; it is in the personal data export. There is no eraser on purpose:
erasing the answers would open a closed profile.

## Rules

- The member and moderators (`bp_moderate`) are never refused or left out.
- Blocked stays blocked: the Block and Mute module answers first, in its own
  words ("not found"), and this module does not say a block is its doing.
- Friends component off: no question about requests, no answer "My friends".
  A stored "My friends" then lets nobody in (nobody is a friend). The page
  shows it as "Nobody" (messages) or "Only me" (profile), and saving without
  changing it keeps what is stored, so it counts again when friends are back.
- Messages component off: that question is not asked.
- A question the site switches off is neither asked nor enforced; the answers
  stay stored.

## Where it is enforced

### The profile

| Where | Hook |
| --- | --- |
| Every address under the profile: all tabs, also other plugins', and the feeds | `bp_template_redirect` 3: after BuddyPress's canonical address (2), before its actions (4, the feeds) and screens (6). The current component is emptied and all screens are taken off; the page is the plugin's template. Status 200, `noindex` (`wp_robots` and a header). |
| Cover image | `bp_attachments_pre_get_attachment` |
| Latest update (header, lists) | `bp_get_activity_latest_update`, `bp_core_get_users` |
| Profile fields elsewhere | `bp_xprofile_get_hidden_fields_for_user` (all but the name); `xprofile_query` in a member query does not match closed members; a search finds them by name only |
| Their friends, their groups | `bp_user_query_uid_clauses` (`user_id`), `bp_after_has_groups_parse_args` |
| Following's lists | `buddy_extras_following_lists_visible` |
| REST member, alone, in a list, in a group | `bp_rest_members_prepare_value`, `bp_rest_group_members_prepare_value`: no login, fields, latest update, friend count, member type, registration date, last activity |
| REST cover, fields, friends, groups by `user_id` | `bp_rest_{route}_permissions_check`: 401 or 403 |

A closed profile (`members/single/closed-profile.php`) shows the picture, the
@name, one sentence ("Only Alice's friends can open this profile.", "Only
logged-in members can open this profile." or "This profile is closed.") and the
buttons Add Friend, Block, Mute and Report: the last three protect the person
looking (the owner's decision; the mockup shows only Add Friend). No cover
image, no tabs, no Follow (Follow stays in the members list, as posts stay
visible). A tab that does not exist shows the closed profile too, not "not
found", so the answers do not tell which tabs a member has.

A **single post** keeps its page, also where its address is under the profile.
Who sees posts is not this module's business. No posting form is shown on a
closed profile.

WordPress counts a BuddyPress feed as "not found" until BuddyPress prints it:
never let `is_404()` decide whether a profile is closed (the integration test
asks for the feed).

### Friend requests

| Where | Hook |
| --- | --- |
| Button (profile, lists, groups) | `bp_get_add_friend_button`, only for the state "not friends" |
| AJAX, Nouveau and Legacy | `wp_ajax_friends_add_friend`, `wp_ajax_addremove_friend`, 1 |
| The link without JavaScript | `bp_actions` 1 |
| REST | `bp_rest_friends_create_item_permissions_check`; the link in a member's data: `bp_rest_member_prepare_links` |
| Any other code | `friends_friendship_requested` 1: `friends_add_friend()` has no hook to refuse, so the request is deleted at once, before its notification and email |

A request that exists is not a new one: it can be withdrawn, accepted or
rejected. The member can always ask others.

### Private messages

| Where | Hook |
| --- | --- |
| Button | `bp_get_send_message_button_args` |
| `…/messages/compose/?r=name` | `bp_actions` 4: goes to the same address without the name, with a notice (Nouveau's script reads the address itself) |
| Nouveau's composer | `bp_messages_recipients` (right before it sends): the error goes back and the form stays as it is |
| The form (Legacy, and without JavaScript) | `bp_actions` 4: BuddyPress's handler is taken off and the form shows again with the text from the request; BuddyPress would keep it in cookies, which a long text does not fit in |
| REST | `bp_rest_messages_create_item_permissions_check`, new conversations only |
| "Send to" suggestions | `bp_members_suggestions_query_args`: BuddyPress asks for them as for @mentions, so the page the request comes from tells them apart |
| Any other code | `messages_message_before_save` 5: no recipients, so not stored |

One refused recipient refuses the message, and the sentence names them. A
reply always goes on; site notices are not touched.

### Members list, search, suggestions

| Where | Hook |
| --- | --- |
| Directory, its search, blocks and widgets, REST list, BuddyPress's suggestions | `bp_user_query_uid_clauses` 20, in SQL: totals and pages agree |
| Mentions' suggestions | `buddy_extras_mentions_where` |
| "All Members" count | `bp_core_get_total_member_count`, `bp_core_get_active_member_count` |
| Somebody else's friends by REST | `bp_rest_friends_get_items` (rows taken out; a page can come back short) |

Friends find the member everywhere. A group's member list is not narrowed, nor
are members named by id on the viewer's own profile (requests, whom they
follow). A mention typed in full keeps working.

### Last active

| Where | Hook |
| --- | --- |
| Header, lists, invitations | `bp_get_user_last_activity`, `bp_get_last_activity`, `bp_member_last_active`, `bp_get_group_invite_user_last_active`, `bp_core_get_users` |
| Order "Last Active" | the hidden ones come last, by id, so their place says nothing. `bp_pre_user_query` 1000 (all clauses are there): the page is looked up without them, by the index BuddyPress uses; when it is full BuddyPress's query fetches just those rows, and `bp_found_user_query` 1 keeps the total of the whole list. Only the pages at the end, where the two meet, sort the list. Not when another plugin changed the list's `SELECT`: then it sorts. |
| Who's Online, Recently Active (block and widget) | left out |
| REST | the two filters above |
| Rows of type `last_activity` in a stream limited to the component `members` | `bp_activity_get_where_conditions` |

Who cannot open the profile does not see it either. Posts are dated as usual.

## Speed

20,000 members, 2,000 of whom closed everything (the worst case: the same
2,000 in every set); the member has 300 friends. Middle of 7 runs (SQLite,
whole query through BuddyPress) or 9 (MariaDB 11.8, the same statements,
added up). The machine was very busy with other work (load 90 to 150), so
compare the columns rather than read them as absolute times.

| List | SQLite without | with | 300 friends: without | with | MariaDB without | with | 300 friends: with |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Last active, page 1 | 35 ms | 151 ms | 31 ms | 280 ms | 14 ms | 75 ms | 99 ms |
| Last active, page 800 | 81 ms | 167 ms | 60 ms | 281 ms | 39 ms | 166 ms | 175 ms |
| Last active, last page | 109 ms | 206 ms | 67 ms | 237 ms | 41 ms | 192 ms | 149 ms |
| Newest | 44 ms | 88 ms | 37 ms | 227 ms | 16 ms | 59 ms | 63 ms |
| Alphabetical | 46 ms | 108 ms | 70 ms | 280 ms | 118 ms | 147 ms | 151 ms |
| Search | 138 ms | 250 ms | 128 ms | 261 ms | 94 ms | 99 ms | 128 ms |
| Who's online | 187 ms | 151 ms | 78 ms | 224 ms | 1 ms | 4 ms | 21 ms |

On MariaDB the statement for page 1 went from 140–220 ms (the whole list
sorted) to 28–42 ms; BuddyPress's own is 0.3 ms. What is left is building the
set of hidden members once per statement (EXPLAIN: `MATERIALIZED`, not per
row; the page reads 20 rows of the `date_recorded` index): the answers are user
meta, and `meta_value` has no index. `NOT EXISTS` is turned into the same plan.
The count of the list (BuddyPress counts it too) reads every row either way.
The friends' answers are read in one query per request, and only friends who
gave such an answer go into the statements.

Later (1.6.0, measured on MySQL 8.4 too) the hidden members became one set per
question. As one set with an OR over two `meta_key`s MySQL read the whole user
meta table (102,594 rows); now each set is read by the index on `meta_key`.
Members list of a visitor, 20,000 members: 136 ms as it was, 76
ms now, 81 ms without the rule.

One query per request finds out whether anybody answered at all. Until then it
is the only thing a list costs: 10 queries on the members list where
BuddyPress has 9 (it was 16 for a member).

## Known limits

- The number on somebody's Friends tab counts friends who are not listed.
- WordPress's own `/wp/v2/users` and its sitemap of authors are not touched:
  they are about who wrote posts on the site. BuddyPress has no sitemap and no
  oEmbed of profiles.
- BuddyPress's block "Members" that loads in the browser prints "Active" and
  nothing after it for a member who hides it.
- "Public Message" stays on an open profile when private messages are refused.
- WP-CLI without `--user` asks as a visitor.
