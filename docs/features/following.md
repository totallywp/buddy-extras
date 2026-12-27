# Following (module `following`)

Developer notes. Roadmap rows `FOL-01` (follow and unfollow), `FOL-02`
(profile tabs), `FOL-03` (counts), `FOL-06` / `NTF-04` (notifications) and
`ACT-05` (the following-only feed). Since 1.5.0, experimental, off by default.

A member follows another without asking: one-way, no approval. Friendships
stay as they are.

## Files

| File | Loaded | What |
| --- | --- | --- |
| `includes/following/module.php` | always (registry) | The registration: switch, requirement `buddypress-followers`, settings `following_private_lists` and `following_news_feed`, the settings page, the loaders. |
| `includes/following/following-common.php` | `load_always` | `communitykit_following_followers_plugin_active()` (asked by the requirements before BuddyPress loads) and the settings page. |
| `includes/following/following-functions.php` | `bp_include`, module on or off | The relation type, the public API, the gate, the block side effect, the stored totals. |
| `includes/following/following-notifications.php` | `bp_include`, module on or off | The `follow` event and its email. |
| `includes/following/following-buttons.php` | module on | The button in every place, the AJAX action, the no-JavaScript link, the assets. |
| `includes/following/following-profile.php` | module on | The profile tabs, the header counts, the members directory tab, Profile & Group Tabs. |
| `includes/following/following-activity.php` | module on | The `following` activity scope, the activity directory tab, the member's Following sub-tab, the News Feed. |
| `assets/js/following.js`, `assets/css/following.css` | BuddyPress pages, module on | The button without reload; the button's steady width and the counts line. |

## Public API (for other modules)

All in `following-functions.php`, `@since 1.5.0`. None checks capabilities or
nonces; the writes refuse while the module is not active.

- `communitykit_following_is_following( $follower_id, $followed_id ): bool`
- `communitykit_following_follow( $follower_id, $followed_id ): bool`: whether
  the follower follows afterwards. Refused for oneself, a member who does not
  exist, a spammer, across a block (`communitykit_can_interact( …, 'follow' )`),
  and by the filter `communitykit_following_can_follow`. A repeat is `true` and
  changes nothing.
- `communitykit_following_unfollow( $follower_id, $followed_id ): bool`
- `communitykit_following_get_following( $user_id, $args )` and
  `communitykit_following_get_followers( $user_id, $args )`: ids, newest
  follow first; `viewer_id` (default the current member; `false` for the
  plain list), `per_page` (0 = all), `page`.
- `communitykit_following_count( $user_id, 'followers'|'following', $viewer_id = null )`.
- Also: `communitykit_following_can_follow()`, `_lists_visible( $user_id, $viewer_id )`,
  `_tab_url( $user_id, 'followers'|'following' )`, `_get_button( $user_id )`,
  `_counts_html( $user_id )`.

Filters: `communitykit_following_can_follow`, `communitykit_following_button_args`
(the BP_Button arguments, `null` for none), `communitykit_following_lists_visible`,
`communitykit_following_slugs`, `communitykit_following_notification`,
`communitykit_following_followers_plugin_active`. Added to the Wall:
`communitykit_wall_feed_member_ids` (in `CommunityKit_Wall::get_feed_activities()`).

## Data

- A follow is a member relation of type `follow` (relations layer):
  `user_id` = the follower, `target_id` = the member followed. The relations
  layer's unique key stops duplicates, its cleanup removes a deleted member's
  rows, its exporter exports the follows a member made (as "Members you
  follow") and not who follows them, its eraser removes both.
- **Stored totals**: user meta `communitykit_following_count` and
  `communitykit_followers_count`, as BuddyPress's `total_friend_count`.
  BuddyPress loads a displayed member's meta with the member, so the counts in
  the tab labels and the header cost no query. They are a cache: recounted on
  every follow and unfollow of the two members, counted when missing; after a
  bulk delete of a member's relations (`communitykit_relations_deleted`: a
  deleted member, an erasure) the affected members are unknown, so every
  stored total is deleted (one query) and counted again when next shown.
- No option, no table of its own (`options` and `tables` are empty in the
  registration).

## Decisions

- **The gate is enforced twice**: in `communitykit_following_follow()` and in
  the relations layer's veto filter `communitykit_member_relation_allowed`, so
  a module writing the relation directly cannot follow across a block either.
- **A block removes follows both ways**, on `communitykit_member_relation_added`
  for type `block`, also while the module is off (the hook is in the file
  loaded either way): switching Following on later must not revive them.
- **Who sees the lists**: whoever can see the profile, logged-out visitors
  included (as friends lists). Members hidden from the viewer are left out of
  the lists and of the counts that viewer sees: people lists use the
  visibility layer's block-only list (`hidden_member_ids( $viewer, array( 'mutes' => false ) )`),
  as its notes prescribe. The count is the stored total minus the hidden
  members who are in the list, checked one by one (the hidden list is
  usually empty, then nothing is asked). Moderators see everything.
- **"Lists only for their member"** (`following_private_lists`): the tabs and
  the header counts are shown only to the member and moderators; for anyone
  else the tab addresses are "page not found" (the nav items are not
  registered). The Follow button stays.
- **The Following stream leaves out muted members too** (content, not a
  people list), and takes only what the site-wide stream shows
  (`hide_sitewide = 0`), as BuddyPress's friends scope: no post of a private
  or hidden group comes in through a follow.
- **Buttons logged out**: none, as BuddyPress's friendship button.
- **The button is a link** (`a[role=button]` with `aria-pressed`), as
  BuddyPress's friendship button in both packs, so the same markup works
  without JavaScript (a nonce link to the profile, handled on `bp_actions`,
  then back to the referring page with BuddyPress's message). The visible
  label is Follow / Following, "Unfollow" while a followed member's button is
  hovered or focused; `aria-pressed` carries the state for screen readers.
  The script listens in the capture phase, so the packs' own button scripts
  never see the click.
- **Lists are members loops** with an `include` of every visible id; BuddyPress
  paginates (20 per page). Fine for thousands of follows; a member with very
  many followers would want paging in SQL (the relations API supports it, but
  BuddyPress's loop needs the total).
- **Profile & Group Tabs** has an order and a default tab (no hiding or
  renaming of tabs exists in it). The tabs are keyed by their slugs
  (`following`, `followers`) like other component-less tabs, so stored orders
  survive; the label it records is the name without the count. With private
  lists they join `communitykit_tabs_private_profile_keys` (not offered as the
  default tab).
- **Notifications**: item and secondary item are the follower. Unfollowing
  deletes the notification; following again notifies again (and emails again,
  if the member wants emails). Viewing one's Followers tab marks them read.
- **The BuddyPress Followers plugin**: while it is active (its functions or
  class, `BP_FOLLOW_DIR`, or `buddypress-followers/…` in the active plugins,
  because it may load after this plugin) the module reports the requirement
  `buddypress-followers` and stays off; its row on Features says why. No importer
  yet (see the roadmap row).

## Where things are printed

| | bp-legacy / Buddy Classic | Nouveau |
| --- | --- | --- |
| Profile header button | `bp_member_header_actions`, priority 6 (friendship is 5) | `bp_nouveau_get_members_buttons` type `profile`, position 6 |
| Members loops (directory, friends, the tabs) | `bp_directory_members_actions`, priority 11 | same filter, type `loop` |
| Group members | `bp_group_members_list_item_action`, priority 5 | same filter, type `group_member` |
| Header counts | `bp_profile_header_meta` | same hook (Nouveau prints it in the member meta) |
| Activity directory tab | `<li id="activity-following">` on `bp_before_activity_type_tab_groups` (after My Friends); Legacy's script reads the scope from the id and remembers it in its cookie | `bp_nouveau_get_activity_directory_nav_items`, position 16 |
| Members directory tab | `<li id="members-following">` on `bp_members_directory_member_types`; the scope `following` sets the loop's `include` | `bp_nouveau_get_members_directory_nav_items`, position 16 |
