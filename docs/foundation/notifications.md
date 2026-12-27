# Foundation layer 4: Notifications

> Since 2.0.0 Photos is the plugin MediaKit. Where this page names a file,
> function or test of Photos, look for it there. What CommunityKit still does
> about photos is in [photos-elsewhere.md](../features/photos-elsewhere.md).

Developer notes for `includes/core/notifications/` (contract:
[`../foundation.md`](../foundation.md), "4. Notifications"). One service
through which every module tells a member that something happened. The photo
tag is its first event; following, reactions, mentions, reports and group
announcements are the next.

| File | What |
| --- | --- |
| `notifications.php` | The event registry, `communitykit_notify()` and its checks, the deliverer, BuddyPress's format route, grouping and the actors sentence, deleting and marking read, cleanup of deleted activities |
| `preferences.php` | Members' preferences per event and channel, and the section on BuddyPress's Settings > Email screen |
| `email.php` | The email channel: installing an event's email post, sending it with `bp_send_email()` |

Nothing here needs BuddyPress to load; every function checks for the
Notifications component (`communitykit_notifications_available()`).

## A module's event, start to finish

```php
communitykit_register_notification(
	'follow',                                   // Event id: [a-z0-9_], at most 40 characters.
	array(
		'module'    => 'follow',                // Sent and shown only while this module is active.
		'label'     => function () { return __( 'A member follows you', 'communitykit-for-buddypress' ); },
		'format'    => 'communitykit_follow_notification_text',
		'group'     => true,                    // The format gets the actors: "A, B and 3 others".
		'context'   => 'follow',                // For communitykit_can_interact().
		// 'item_type' => 'activity',           // When item_id is an activity id (see below).
		// 'email'     => 'communitykit-follow',// A BuddyPress email type, with 'email_schema' and 'email_tokens'.
		// 'default'   => array( 'web' => true, 'email' => false ),
	)
);

function communitykit_follow_notification_text( array $n ) {
	return array(
		/* translators: %s: members' names. */
		'text' => sprintf( __( '%s followed you', 'communitykit-for-buddypress' ), communitykit_notification_actors_text( $n['actors'], $n['total'] ) ),
		'link' => bp_members_get_user_url( $n['actor_id'] ),     // '' for plain text.
	);
}

communitykit_notify( 'follow', $target_id, array( 'actor_id' => $follower_id, 'item_id' => $follower_id ) );
communitykit_notification_delete( 'follow', array( 'user_id' => $target_id, 'actor_id' => $follower_id ) ); // On unfollow.
```

Register when the module's files load (`bp_include` is fine, any time before a
notification is sent or listed). An event whose notifications must be cleaned
up while its module is off is registered from a file that loads whether or
not the module is on (the photo tag is registered in `photos-common.php`).

## API

### Registering

`communitykit_register_notification( $event, $args ): bool`. Arguments
(defaults in brackets): `component` (`communitykit`), `action` (the event
id), `module` (`''`: none), `active` (callable or null: an extra condition,
e.g. a module's own setting), `label` (callable, required), `format`
(callable, required), `group` (`false`), `item_type` (`''` or `activity`),
`context` (the event id), `email` (null), `email_schema`, `email_tokens`
(callables or null), `default` (`web` and `email` both true), `required`
(`false`; since 1.7.0).

**`required`** is for what a member must know about their own account, such
as a warning or a suspension; never for something other members did. Nobody
can switch such an event off: it goes to the channels of `default` whatever
the member stored, the site's defaults say or the Notification Preferences
module paused, and no preferences screen lists it. The other checks of
`communitykit_notify()` still apply, so send it without an actor, or a block
or mute drops it.

Refused with `_doing_it_wrong()` and `false`: an id that is not 1-40 of
`[a-z0-9_]` (it is part of user meta keys), a duplicate id, a component or
action that is not 1-75 of `[a-z0-9_]` (BuddyPress's columns), a component
and action pair another event has (the format lookup would be ambiguous), a
missing label or format, an empty email type, an unknown item type.

Also: `communitykit_unregister_notification()`,
`communitykit_notification_events()`, `communitykit_get_notification_event()`,
`communitykit_notification_event_by_action( $component, $action )`,
`communitykit_notification_event_active( $event )` (module active and the
`active` condition true).

### Sending

`communitykit_notify( $event, $recipient_id, array( 'actor_id', 'item_id', 'secondary_item_id' ) ): bool`
(`secondary_item_id` defaults to the actor: grouping and "delete by actor"
read the actor from it; `date`, a unix time, since 1.7.0, when it happened
earlier than now). The checks, in this order; the first that fails
ends it, and the action `communitykit_notification_refused( $reason, $event, $recipient_id, $args )`
says which:

1. `unavailable`: no Notifications component; `unknown`: no such event.
2. `self`: the recipient is the actor (or 0).
3. `inactive`: the event's module is not active, or its `active` condition says no.
4. `gate`: `communitykit_can_interact( $actor_id, $recipient_id, $context )` says no; `hidden`:
   `communitykit_member_hides( $recipient_id, $actor_id )` says yes (the recipient muted or
   blocked the actor). Each only when the Visibility layer defines it, and only with an actor.
5. `preference`: no channel left (web per the member's preference; email when the event has
   one and the member's preference allows).
6. `filter`: `communitykit_notification_allowed( true, $event, $recipient_id, $args, $channels )`.

What passes becomes a delivery array (`event`, `recipient_id`, `actor_id`,
`item_id`, `secondary_item_id`, `channels`, `date`) handed to one deliverer,
`communitykit_notification_deliver_now()` unless the filter
`communitykit_notification_deliverer` returns another callable. The default
writes the BuddyPress notification (`bp_notifications_add_notification()`,
which refuses an identical unread one, as before) and sends the email at
once. A queue (digests, quiet hours) returns a callable that stores the array
and calls `communitykit_notification_deliver_now()` later.

### What BuddyPress shows

- The components of active events are added through
  `bp_notifications_get_registered_components`, so their notifications are
  listed and counted (Notifications screen, Toolbar, Buddy Classic's header).
  Events that are off but share a component with an active one (all new
  events share `communitykit`) are left out of BuddyPress's queries through
  `bp_notifications_get_where_conditions`; their rows stay stored, as the
  tag's do while tagging is off.
- One callback on `bp_notifications_get_notifications_for_user` (the route
  BuddyPress offers components without a `notification_callback`, which is
  every plugin that is not a `BP_Component`) looks the event up by component
  and action and returns anything else untouched. BuddyPress 12 to 14 call it
  with eight arguments and the format `string` (Notifications screen, with a
  total of 1) or `object` (Toolbar); the service returns escaped HTML for
  `string` (a link, or plain text when the event gives no link) and
  `array( 'text', 'link' )` otherwise (the member's notifications when there
  is no link), as the tag did.
- `communitykit_notification_format( $event, $item_id, $secondary_item_id, $total, $format, $notification_id )`
  does that for a given event. The event's `format` callable gets `event`,
  `recipient_id` (from the notification; the logged-in member without an id),
  `item_id`, `secondary_item_id`, `actor_id`, `total`, `notification_id`,
  `format` and `actors`, and returns plain text and a URL.
- Grouping: BuddyPress groups unread notifications by component and action
  (the Toolbar shows one entry with the total). For an event with `group`,
  `actors` holds the distinct actors of the member's unread notifications of
  the event, newest first (`communitykit_notification_unread_actors()`).
  `communitykit_notification_actors_text( $actor_ids, $total )` makes "A", "A
  and B", "A, B and C", "A, B and 3 others" (or "A and 4 others" when only one
  is known), plain text, with `_n()` plurals.

### Deleting and marking read

- `communitykit_notification_delete( $event, $args )` and
  `communitykit_notification_mark_read( $event, $args, $is_new = false )`, with
  any of `user_id` (recipient), `item_id`, `secondary_item_id` or `actor_id`;
  at least one is required (no "delete everything").
- `communitykit_notification_mark_item_viewed( $item_type, $item_id, $user_id = 0 )`:
  marks a member's notifications about an item read for every event of that
  item type. Call it from the screen that shows the item.
- For events with `item_type` `activity`, the service itself marks them read
  on the activity's page (`bp_activity_screen_single_activity_permalink`) and
  deletes them when the activity is deleted (`bp_activity_deleted_activities`),
  whether or not the event's module is on.

### Preferences

User meta `communitykit_notify_<event>_<channel>` (`web`, `email`), `yes` or
`no`; anything else (or no row) is the event's default.
`communitykit_notification_enabled( $event, $user_id, $channel )` (filter of
the same name), `communitykit_notification_set_enabled()`.

The Settings > Email section lists the active events that have an email, one
table per module, with the markup BuddyPress's own components print there
(`table.notification-settings`, Yes/No radios with screen-reader labels; both
template packs style it). Its fields are named `notifications[<meta key>]`,
so BuddyPress's own form handler saves them (it saves every key printed on
`bp_notification_settings`). The section is hooked on `bp_setup_nav` only
when there is an event to list: BuddyPress shows the Settings > Email screen
as soon as anything hooks `bp_notification_settings`, and a site must not get
a new screen. No registered event has an email yet, so it does not print.
In-app (web) preferences have no screen in the service itself: the Notification
Preferences module adds it (`docs/features/notifications.md`); without that
module the API still stores them.

### Email

An event names a BuddyPress email type (`email`) and gives `email_schema`
(returns `post_title`, `post_content`, `post_excerpt` with BuddyPress's
`{{tokens}}`, and the situation's `description`) and `email_tokens` (gets the
delivery, returns the tokens; `actor.name`, `actor.url` and
`notifications.url` are given). `communitykit_notification_install_email( $event )`
installs the post and its situation term like `bp_core_install_emails()`
(on the root blog), once; `communitykit_notification_install_emails()` does
every event, and runs after BuddyPress's Tools > "Reinstall emails"; an email
missing at send time is installed first. `communitykit_notification_send_email()`
sends with `bp_send_email()` (BuddyPress adds its unsubscribe link).

## The photo tag on the service

Event `photo_tag`: component `mediakit_bp_photos`, action
`mediakit_bp_photo_tagged` (unchanged), module `photos`, active while friend
tagging is on, item type `activity`, context `tag`, no email. Registered in
`photos-common.php`, so its notifications are deleted with their posts also
while Photos or tagging is off (in 1.4.0 that hook only ran while Photos was
on). Its text moved unchanged into `communitykit_photos_tag_notification_text()`
(same strings, same filter `communitykit_photos_tag_notification`, same
links). The 1.1.0 functions in `photos-tags.php` keep their signatures as thin
calls into the service; their four hooks were removed because the service
hooks those places once. The orphan cleanup in `photos-common.php` (photo
posts whose image is gone, deleted without BuddyPress's hooks) now also
deletes their notifications.

## Decisions

- **The plugin-filter route, not a `BP_Component`.** BuddyPress only reads a
  `notification_callback` from components in its active components list, so
  that route means a `communitykit` component object registered as active
  (more surface for every BuddyPress screen that walks components). The
  filter route is the one BuddyPress documents for plugins that are not a
  `BP_Component`, and the one the tag already used, so the stored rows and
  their rendering path stay the same.
- **Preferences are saved by BuddyPress's own handler** (field names
  `notifications[<meta key>]`), so there is no form handler, nonce or
  redirect of our own to keep in step with two template packs.
- **The email post is installed lazily** (at first send and after
  "Reinstall emails") rather than on activation, so a module switched on
  later, or a site that reinstalled BuddyPress's emails, gets it without a
  migration step or an option. Not through the `bp_email_get_schema` filter:
  `bp_core_install_emails()` then reads a description that
  `bp_email_get_type_schema()` (no filter) does not have, a PHP notice.
- **A refusal says why** (`communitykit_notification_refused`): the order of
  the checks is the contract, and the tests prove it through that action.
- **Registration works without the Notifications component**; only the
  hooks into BuddyPress and the sending do nothing. The registry has to
  exist for the cleanup and for modules that register early.
- **Self-notifications are refused for every event** (the contract's first
  check). The tag could never notify the poster (only friends are taggable),
  so nothing changes for it.

## For the integration pass

- `AGENTS.md`, Layout table: a line for `includes/core/notifications/` (this
  file's table), and in the `photos-tags.php` description "the tag
  notifications (an event of the notifications service, registered in
  `photos-common.php`)". Checks: `composer test` also runs
  `tests/integration/core/test-notifications.php`; the e2e list gains
  `core-notifications.spec.js` (a test-only event through a must-use plugin
  it writes and removes).
- Stored names (new, `communitykit_`): the component `communitykit` (for new
  events) and the user meta `communitykit_notify_<event>_<channel>`. No
  option, no table.
- `uninstall.php` (registry layer): the user meta
  `communitykit_notify_%` when the site ticked `delete_data` (one
  `DELETE FROM usermeta WHERE meta_key LIKE 'buddy\_extras\_notify\_%'`), and,
  once events have emails, the email posts and situation terms of the types
  they registered. Never members' notifications themselves (BuddyPress owns
  that table; they show as plain text once the plugin is gone, as the tag's
  did).
- Strings added: "A member tags you in a photo" (the tag's label, for a
  future preferences screen), "%1$s and %2$s", "%1$s, %2$s and %3$s",
  "%1$s and %2$s other" / "others", "%1$s, %2$s and %3$s other" / "others",
  "Other notifications", "Yes", "No", "Yes, send email", "No, do not send
  email". The tag's strings moved from `photos-tags.php` to
  `photos-common.php` unchanged. Regenerate the `.pot`.
- The Visibility layer: the service calls `communitykit_can_interact( $actor, $recipient, $context )`
  and `communitykit_member_hides( $recipient, $actor )` when they exist; the
  tag passes the context `tag`. Nothing else to wire.
- Changelog for site owners: none needed; nothing visible changes. If one
  line is wanted: "Fix: a photo tag notification is removed with its post
  also while Photos is switched off."
