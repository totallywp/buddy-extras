# Block and Mute (`includes/privacy/`, roadmap PRV-03, PRV-04)

Developer notes. Members block and mute other members; both are enforced
everywhere a member meets another member, through the gates of the
Visibility layer (`docs/foundation/visibility.md`). Module id `privacy`,
label "Block and Mute", off by default, experimental.

## Files

| File | What |
| --- | --- |
| `includes/privacy/module.php` | Registration (setting `privacy_mute`, tab `privacy`, order 60) and the settings page. |
| `includes/privacy/privacy-functions.php` | Loaded whenever BuddyPress is: who may block or mute whom (`communitykit_privacy_can()`), `_add()`, `_remove()`, `_has()`, `_list()`, what a block ends (`communitykit_privacy_after_block()`), the "module off" filter. |
| `includes/privacy/privacy-enforce.php` | Only while active: every enforcement point below. |
| `includes/privacy/privacy-screens.php` | Only while active: the buttons, the Settings screens, the handlers, the assets. |
| `assets/js/privacy.js`, `assets/css/privacy.css` | Only on member profiles and the members directory, for logged-in members. |
| `tests/integration/features/test-privacy.php` | 222 checks, emails, REST and bbPress included. |
| `tests/e2e/specs/feature-privacy.spec.js` | The flows in the browser, desktop and phone. |

## Data

Member relations `block` and `mute` (registered by the Visibility layer, rows
in the Relations layer's `{bp prefix}communitykit_member_relations`). The
module adds **no table and no option**; its one setting is the key
`privacy_mute` in `communitykit_settings` (default on). Personal data: the
Relations layer exports a member's own rows (`user_id` = them) only, so
"blocked by" someone is never exported (checked in the test); its eraser
removes the member's rows.

## Rules (from the gates, unchanged)

- A block works both ways; a mute only hides, one way; moderators
  (`bp_moderate`) are never hidden and always reach everyone.
- `communitykit_privacy_can()` refuses blocking or muting oneself, a member
  who does not exist, a moderator, and anything by a moderator (their block
  would not be enforced); Mute only while `privacy_mute` is on. Mutes made
  before the setting went off stay in force (they are the member's choice;
  they review them on their Muted members screen, which stays while they
  have any).
- **Module off:** the rows are kept, and `communitykit_privacy_relations_off()`
  (filter `communitykit_visibility_member_relations`, priority 1) empties the
  block and mute lists the gates read, so nothing is enforced anywhere, also
  not by the notifications service or other modules. Switching it back on
  enforces them again. Other sources plugged into the same filter later (a
  suspension) are left alone.

## What a block ends

`communitykit_privacy_after_block()`, both ways: the friendship (a pending
request too, `friends_remove_friend()`), `follow` relations when that type
is registered, pending group invitations (`groups_get_invites()` +
`groups_uninvite_user()`), and the BuddyPress notifications each got from
the other (they would keep showing the name). Nothing either member posted
is deleted; photo tags stay stored and are hidden (2.2). Unblocking restores
nothing. Action `communitykit_privacy_blocked` ( `$user_id`, `$target_id` ).

## Interface

- **Buttons** "Mute"/"Unmute" (`aria-pressed`) and "Block", after
  BuddyPress's own buttons in the profile header and the members directory
  row: Legacy and Buddy Classic on `bp_member_header_actions` /
  `bp_directory_members_actions` (priority 100), as `div.generic-button > a`;
  Nouveau through `bp_nouveau_get_members_buttons` (types `profile`, `loop`,
  positions 200+). The Reporting module's button should use the same places
  so the two sit together. Not on one's own profile, not towards
  moderators, not for visitors.
- **Block** asks first with a text that says what it does
  (`communitykit_privacy_block_text()`). With JavaScript: `confirm()`, then
  AJAX (`communitykit_privacy`), then the Blocked members screen (the
  profile is gone for the blocker); in the directory the row is removed
  instead. Without JavaScript the link opens the same confirmation as a form
  on the Blocked members screen (`?block=<id>`).
- **Mute** toggles in place with JavaScript; without, a nonced link that
  redirects back (as BuddyPress's friend links).
- **Settings > Blocked members / Muted members** (`blocked-members`,
  `muted-members`, positions 60, 61; only the member themself; not for
  moderators): the list with Unblock/Unmute forms (AJAX removes the row).
  Muted members shows while Mute is offered or the member has mutes.
- Every action checks the nonce `communitykit_privacy_<member id>` and the
  rules above; messages are BuddyPress template notices.

## Decisions

- **Profile: "not found", not a notice.** For a blocked pair the member slug
  is answered as matching nobody (`bp_core_set_uri_globals_member_slug`), so
  BuddyPress takes its own path for a member who does not exist. The page is
  identical to a missing member's (checked with a diff; only the logout
  link's `redirect_to` differs, which is the requested address). A first
  version with `bp_do_404()` on `bp_screens` still printed profile body
  classes and assets, which would tell "hidden" from "missing". Both members
  get it; the blocker undoes the block from Settings.
- **Mutes do not hide people** (directory, suggestions, profiles): only their
  content, as the gates' `mutes => false` for people lists says.
- **Wall posts (1.8)** need no hook of their own: a blocked profile cannot
  be opened (4.5), Nouveau has no Wall form on others' profiles, and the
  `@mention` the Legacy handler adds is dropped by 1.7.
- **Friend requests (3.1)**: refused in the Nouveau and Legacy AJAX
  handlers (before BuddyPress's, with a generic "could not be requested"),
  the no-JS link, REST; any other path is undone on
  `friends_friendship_requested` (priority 1), its notification and email
  stopped by 3.5 and 3.6.
- **Notifications** are deleted with `BP_Notifications_Notification::delete()`:
  `bp_notifications_delete_notification()` only deletes for the logged-in
  owner (the test caught it).
- **Photos (2.1 to 2.4)** are MediaKit's since 2.0.0: it applies the filters
  below. While no plugin runs Photos, nobody but the uploader sees a community
  photo ([photos-library.md](photos-library.md)).
- **Photo listings (2.3)** hide hidden members everywhere, also the muted
  member's own Photos tab when the muter opens it (the profile itself is
  not hidden by a mute). Simpler and consistent with the stream.
- **A muted member's private message arrives, its email does not.** A mute
  does not stop messages (the sender would notice), but an email that names
  somebody the member muted is what the mute is for.
- **A mute also closes a topic's or reply's own forum page**, like 1.3 for a
  single post. A forum *profile* is closed by a block only, like 4.5. A reply
  by anybody in a hidden member's topic is closed at its own address too,
  since that page shows the topic.

## Enforcement points (docs/foundation/visibility.md)

| Point | Hook | Test |
| --- | --- | --- |
| 1.1 Activity loops | `bp_activity_get_where_conditions` + display flag `bp_before_has_activities_parse_args` / `bp_has_activities` | integration "1.1 …", pagination "page 2 … full", "outside the display loop still finds"; e2e stream checks |
| 1.2 Wall / News Feed id queries | new filter `communitykit_wall_ids_where` (`CommunityKit_Wall::ids_where()`) | integration "1.2" |
| 1.3 Single item, favorite, read more, REST | `bp_activity_user_can_read` | integration "1.3 …" |
| 1.4 Comment trees | `bp_activity_get` (display only), `bp_activity_get_specific` (priority 20, after the cache) | integration "1.4 …" (pruned for bob, untouched for uma) |
| 1.5 Posting a reply; Reply buttons | `bp_activity_before_save`; `bp_activity_can_comment`, `bp_activity_can_comment_reply` | integration "1.5 …" |
| 1.6 Favorites | 1.3; button `bp_activity_can_favorite` | via 1.3 |
| 1.7 Mentions | `bp_activity_mentioned_users`; `bp_activity_at_name_do_notifications` | integration "1.7 …" |
| 1.8 Wall post | covered by 4.5 + 1.7 (see Decisions) | e2e profile 404 |
| 2.1 Tagging | `mediakit_bp_photos_member_can_be_tagged` | integration "2.1" |
| 2.2 Tag names | filter `mediakit_bp_photos_display_tags` | integration "2.2" |
| 2.3 Photo listings | `mediakit_bp_photos_privacy_sql` | integration "2.3" |
| 2.4 Viewer | `mediakit_bp_photos_viewer_can_see` (+1.3, 1.4 for its post) | integration "2.4" |
| 3.1 Friend request | `wp_ajax_friends_add_friend`, `wp_ajax_addremove_friend` (1), `bp_actions` (1), `bp_rest_friends_create_item_permissions_check`, `friends_friendship_requested` (1); button `bp_get_add_friend_button` | integration "3.1" |
| 3.2 Messages | `messages_message_before_save`; buttons `bp_get_send_message_button_args`, `bp_get_send_public_message_button` | integration "3.2 …" |
| 3.3 Recipient autocomplete | 4.1 | integration "4.2" |
| 3.4 Inbox | nothing (as listed) | – |
| 3.5 Notifications | `bp_notification_after_save`. The actor: `secondary_item_id` for BuddyPress's kinds (a reply's notification stores the commenter there); the reply's author for bbPress's `bbp_new_reply*`; for a group invitation everyone who invited (`communitykit_privacy_invitation_hidden()`) | integration "3.5 …" |
| 3.6 Emails | `bp_email_validate`, actor per kind of email in `communitykit_privacy_email_actor()` | integration "3.6 …" (every email is caught: mention, reply, friend request and its acceptance, message, group invitation, join request) |
| 4.1 Member lists | `bp_user_query_uid_clauses` (not on group Manage screens, not in wp-admin) | integration "4.1 …" incl. paged total; e2e directory |
| 4.2 Suggestions | 4.1 | integration "4.2" |
| 4.3 Group members, invite lists | 4.1 | via 4.1 |
| 4.4 Group directory | nothing (as listed) | – |
| 4.5 Profile | `bp_core_set_uri_globals_member_slug`; REST `bp_rest_members_get_item_permissions_check` | integration "4.5 …"; e2e |
| 4.6 Group invitations | `bp_after_add_invitation_parse_args` | integration "4.6 …" |
| 5.1–5.5 REST | as 1.x, 3.1, 4.5 (`bp_rest_activity_get_items_query_args` / `bp_rest_activity_get_items` for the flag); profile fields, avatar, cover, friends and groups of one member: `bp_rest_<route>_permissions_check`, answered 404; friends lists: `bp_rest_friends_get_items` | integration "5. …" |
| 6.1 bbPress loops | `bbp_after_has_topics_parse_args`, `bbp_after_has_replies_parse_args`, `bbp_after_has_search_results_parse_args`, `bbp_after_add_sticky_topics_parse_args`, `bbp_has_replies` (threads), the Recent Topics and Recent Replies widgets | integration "6. …" |
| 6.1 bbPress pages | `bbp_template_redirect` (1): a hidden member's topic or reply, and a blocked member's forum profile, are "not found"; so are the topic's or reply's feed (`bbp_request` 9, before bbPress prints it) and its oEmbed answer (`oembed_request_post_id`), which would still give the title | integration "6. …"; e2e |
| 6.1 bbPress emails | `bbp_topic_subscription_user_ids`, `bbp_forum_subscription_user_ids` | integration "6. …" |
| 6.1 bbPress reply | `bbp_new_reply_pre_extras` + `bbp_add_error()`: in a blocked member's topic, or as an answer to their reply | integration "6. …" |

### The three UNVERIFIED points

- **1.7, the author of a post not made by the logged-in member** (WP-CLI,
  imports, REST on someone's behalf): `bp_activity_mentioned_users` gets no
  author, so the first line only filters for the logged-in member; the
  second line, `bp_activity_at_name_do_notifications`, receives the
  activity and checks its real author, so no notification or email reaches
  a blocked member in any case. The link in the text stays for such posts.
  No cleaner hook exists in BuddyPress 14.5.7.
- **3.6, who is behind an email**: `messages-unread` carries `sender.name`
  but no id, so the sender is remembered from `messages_message_sent`
  (priority 1, forgotten at 100) while BuddyPress sends its emails. Mentions
  (`activity-at-message`, `groups-at-message`) carry the post itself in the
  `activity` token; in `friends-request-accepted` the actor is `friend.id`,
  in all others `commenter.id`, `initiator.id`, `inviter.id` or
  `requesting-user.id`. Account emails have no actor and always go out.
- **6.1, refusing a bbPress reply**: bbPress fires `bbp_new_reply_pre_extras`
  right before `if ( bbp_has_errors() ) return;`
  (`includes/replies/functions.php`), so an error added there refuses the
  reply cleanly with bbPress's own form error. No hack needed.

## Hooks added

- Filters `communitykit_privacy_can` ( `$can`, `$user_id`, `$target_id`, `$type` ),
  `communitykit_wall_ids_where` ( `$sql`, `$column` ),
  `mediakit_bp_photos_display_tags` ( `$tags`, `$activity_id`, `$viewer_id` ).
- Action `communitykit_privacy_blocked` ( `$user_id`, `$target_id` ).

## Performance

The gates read one record per viewer per request (primed once, cached by the
Relations layer); a member with no blocks or mutes gets `( 1 = 1 )` and no
clause is added. Lists filter in SQL (activity, Wall ids, member queries,
photo listings), so pages stay full and totals right. Comment trees are
pruned on the result, after BuddyPress's shared per-activity cache, and the
activity query cache is keyed by the SQL (which includes the clause), so no
member's filtered result is served to another.

## Not done

- **bbPress's counts and "last post" columns**: the number of topics, replies
  and voices, and the "started by" and "last post by" name with avatar in a
  forum or topic row, are stored once per forum or topic for everybody, so
  they still count and can still name a hidden member. Recounting per viewer
  would cost a query per row.
- With bbPress's threaded replies off, an answer to a hidden member's reply
  stays in the topic (it is an ordinary reply in the list there).
- A page of `/buddypress/v1/friends` can hold fewer rows than asked for:
  BuddyPress has no filter on the query itself.
- `/wp/v2/users` is WordPress's own list of authors and is left alone.
- The optional "Mute <name>" entry action under posts.
- Notifications created **before** a block are removed only between the two
  members at block time; mute does not remove old notifications.
- A user-guide page.
