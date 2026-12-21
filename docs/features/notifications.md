# Notification Preferences (`notifications`)

Roadmap `NTF-07` (preferences per event and channel) and `NTF-08` (grouped
notifications). Built on the notifications service
([`../foundation/notifications.md`](../foundation/notifications.md)). Off by
default, experimental, needs BuddyPress's Notifications and Settings
components.

| File | What |
| --- | --- |
| `includes/notifications/module.php` | Registration, the policy setting's cleaner, the settings page |
| `includes/notifications/notifications-functions.php` | Loaded whenever BuddyPress is: the rows, the site policy, members' choices and the pause, the vetoes, personal data, the settings page's form |
| `includes/notifications/notifications-screen.php` | Loaded while active: Settings > Notifications, its save handler, the link on Settings > Email |
| `includes/notifications/notifications-grouping.php` | Loaded while active: one line per grouped event on the unread Notifications screen |
| `assets/css/notifications.css` | Only on the screen |

## Stored names

- User meta, all under the service's prefix `buddy_extras_notify_`, so the
  plugin's uninstall (`buddy_extras_notify_%`) already removes them:
  - `buddy_extras_notify_<event>_<channel>`: the service's own key for a
    Buddy Extras event (`yes` / `no`).
  - `buddy_extras_notify_bp-<type>_web`: a BuddyPress type (row ids such as
    `bp-mention`, `bp-friendship-request`; list in
    `buddy_extras_notification_prefs_bp_types()`).
  - `buddy_extras_notify_paused-web`, `buddy_extras_notify_paused-email`:
    the pause (`yes`).
  Event ids cannot contain a hyphen, so these cannot collide with an event's
  key.
- Setting `notifications_policy` in `bc_extras_settings`: JSON,
  `{ "<row>": { "web": 0|1, "email": 0|1, "locked": 0|1 } }`; `''` means the
  events' own defaults. No option, no table.

## How it works

- **Effective preference** (`buddy_extras_notification_prefs_wanted()`): the
  site's value when the row is locked; else the member's choice; else the
  site's default (the policy, or the event's `default`, or "on" for a
  BuddyPress type). The service asks through its existing filter
  `buddy_extras_notification_enabled` (priority 5); the pause returns
  `false` there first. No new hook in the service was needed for this.
- **A choice equal to the site default is not stored**, so a later change of
  the default reaches members who never chose.
- **BuddyPress's types.** BuddyPress 14.5.7 has no veto before it stores a
  notification: `bp_notifications_add_notification()` only parses its
  arguments, and `BP_Notifications_Notification::save()` fires
  `bp_notification_before_save` with no way to stop. The module hooks that
  action and, when the member does not want the type (or paused the site
  channel), adds a one-shot `query` filter that blanks the INSERT into the
  notifications table (wpdb and the SQLite drop-in both skip an empty
  query). `bp_notification_after_save` removes the filter and deletes the
  row should a database layer run the insert anyway. Covered: mentions,
  replies to posts and to comments, friendship requests and acceptances,
  private messages, group invitations, membership requests (to group
  admins), answers to a member's request, promotions. Anything stored
  through `bp_notifications_add_notification()` can be added through the
  filter `buddy_extras_notification_prefs_bp_types`. The pause vetoes every
  new row of any component.
- **Email pause.** `bp_email_validate` returns a `WP_Error` for a paused
  member when the type is one of BuddyPress's unsubscribable types
  (`bp_email_get_unsubscribe_type_schema()`) or a `buddy-extras-*` type.
  Account emails (activation, password, email change) always go.
- **Settings > Email.** While the module is on, the service's per-event email
  table there is removed (`remove_action` of
  `buddy_extras_notification_settings_hook`) and a line links to the new
  screen. Decision: both screens would write the same meta, but only the new
  one shows the locks and the pause; two places to change one value, one of
  which ignores a lock, would surprise. BuddyPress's own email rows stay
  there, and the new screen links to them.
- **Screen slug** `notification-preferences` under Settings (BuddyPress's
  "Email" screen already has the slug `notifications`), labelled
  "Notifications", position 21 (after Email).
- **Rows** only for active events the member can receive
  (`buddy_extras_notification_prefs_can_receive()`, filter of the same name:
  `moderation_report` only for moderators) and BuddyPress types whose
  component is active (mentions only when BuddyPress does mentions).
- **No JavaScript.** The screen is a plain form like BuddyPress's own
  settings screens, saved on `bp_actions` with a nonce and redirected back
  with BuddyPress's notice. Nothing would be gained from saving it in the
  background, and none of BuddyPress's settings screens do.

## Grouping (NTF-08)

BuddyPress groups unread notifications by component and action in the
Toolbar (Buddy Classic's header is the Toolbar), and the service gives a
`group` event's format the actors. The Notifications screen lists each row.
While the module is on, the unread list shows one line per grouped event
(per item for `item_type` `activity` events): `bp_after_has_notifications_parse_args`
arms a WHERE condition for the loop's two queries (rows and count) that
keeps only the newest unread row, and the service's new filter
`buddy_extras_notification_format_data` gives that line every actor and the
real total. The other rows stay unread, so counts do not change; read, they
list one by one.

Audit of the merged events (Toolbar, Notifications screen in both packs,
Buddy Classic):

| Event | Several unread | Change |
| --- | --- | --- |
| `follow` (Following) | "A, B and 3 others started following you" | none; one line on the screen through the module |
| `moderation_report` | "3 new reports to review" | none |
| `moderation_reviewed` | was "Thanks, we reviewed your report." | now "Thanks, we reviewed 3 of your reports." (callback only) |
| `photo_tag` | "You were tagged in 3 photo posts" | none |

BuddyPress's own grouped lines: "You have 3 new mentions", "You have 3 new
replies", "You have 3 new comment replies", "3 friends accepted your
friendship requests", "You have 3 pending friendship requests", "You have 3
new private messages". They read well in English; their only weakness is
that BuddyPress uses `__()` instead of `_n()` for some, which only matters
for languages with other plural rules and is BuddyPress's to fix. Not
changed.

Not built: email grouping (several emails in a short time sent as one)
needs a queue (the service's `buddy_extras_notification_deliverer` filter
is the place); it is another row. Push is `NTF-09`.

## Hooks added

- Filter `buddy_extras_notification_format_data( $data, $event_args )` in the
  service (its own commit).
- Filters `buddy_extras_notification_prefs_bp_types`,
  `buddy_extras_notification_prefs_can_receive`,
  `buddy_extras_notification_prefs_veto`,
  `buddy_extras_notification_prefs_grouped_events`; action
  `buddy_extras_notification_prefs_saved( $user_id )`.

## With the module off

Nothing is hooked: no screen, no style, no veto, no pause, no grouping, and
the service's table is back on Settings > Email. The service still applies
members' stored choices for Buddy Extras events (its own meta).

## Tests

`tests/integration/features/test-notifications.php` and
`tests/e2e/specs/feature-notification-prefs.spec.js`.
