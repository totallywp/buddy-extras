# Who Can Use What (`feature_roles`)

> **Moved.** This module is in Buddy Extras Pro (`totallywp/buddy-extras-pro`) since the split ([`../pro.md`](../pro.md)), and
> its notes are kept up there. This copy is not.

Since 1.7.0. The owner gives a feature to every member, or only to the roles they choose (Settings > Buddy Extras > Who Can Use What). It limits **using** eight features, never seeing what they made. A member without the right gets nothing: no button, no lock, no sentence.

Code: `includes/feature-roles/` (`module.php`, `feature-roles-settings.php` the page, `feature-roles.php` the checks), `buddy_extras_member_can_use()` in `includes/functions.php`, and the interface layer (`includes/core/ui/`).

## The function

```php
buddy_extras_member_can_use( $module, $user_id = null ): bool
```

Whether a member may use the active part of a feature. Administrators (`bp_moderate`, super admins) always may. False when the feature itself is off. It says only who may: that somebody is logged in, and the feature's own rules, are checked by the feature. Do not ask it before showing something.

The answer is kept for the request, per feature and member, until the option or the member's roles change.

## The option

`buddy_extras_feature_roles`, a list of roles per module id:

```php
array( 'gifs' => array( 'administrator', 'editor', 'author' ) )
```

- A feature that is not in it, or has an empty list, is for every member. Only administrators: `array( 'administrator' )`. The page always stores `administrator`, so "nobody else" is never an empty list.
- A member may when they have **one** of the roles.
- It counts only while the module is on. Switching the module off gives everything back and keeps the choice.
- A role that no longer exists does not count. When none of the chosen ones is left, only administrators may, and the page says so. Saving the page drops roles that are gone.
- A feature that is off is not on the page; saving keeps what was chosen for it.
- bbPress's forum roles are not on the page: each member has one next to their own role.
- Multisite: the option and the roles are those of BuddyPress's main site. Not tested on a network.

## The filter

```php
apply_filters( 'buddy_extras_member_can_use', bool $can, string $module, int $user_id )
```

Asked once per feature and member in a request, also while the module is off. `$user_id` is 0 for a visitor. Example: polls also for a BuddyPress member type.

```php
add_filter(
	'buddy_extras_member_can_use',
	function ( $can, $module, $user_id ) {
		return $can || ( 'polls' === $module && bp_has_member_type( $user_id, 'organiser' ) );
	},
	10,
	3
);
```

The filter decides last, also for administrators and for a feature that is off: start from `$can`.

## What is checked where

| Feature | Limited | Hooked on |
|---|---|---|
| `photos` | adding, albums, moving, tagging | `buddy_media_photos_user_can_upload`, `…_move_photo` |
| `polls` | making a poll | `buddy_extras_polls_request_poll()` |
| `gifs` | searching, posting one | `buddy_extras_gifs_ajax_search()`, `buddy_extras_gifs_on_add()` |
| `sharing` | sharing | `buddy_extras_sharing_cannot_share` (reason `role`) |
| `following` | following | `buddy_extras_following_can_follow` |
| `bookmarks` | saving | `buddy_extras_bookmarks_can_save` |
| `pinned_posts` | pinning | `buddy_extras_pinned_posts_can_pin` |
| `edit_activity` | editing | `buddy_extras_edit_activity_user_can`, BuddyPress's REST route |

These are the features' own permission functions, which their AJAX action, their page without JavaScript and the code behind both ask. A post, reply or forum post that carries a photo, a GIF or a poll its author may not add is refused as a whole: nothing is left out silently.

Photos are Buddy Media's since 2.0.0: no function of it is called. It applies the two filters, so the choice counts there; the row is on the settings page while a plugin runs Photos.

## Never limited, and why

- **Seeing** photos, polls, GIFs and shared posts: a conversation with holes in it helps nobody.
- **Voting**: the limit is on making a poll, not on taking part.
- **Taking back**: unfollowing, unsaving, unpinning, closing one's own poll, deleting, removing a tag of oneself. Who loses a right must not be stuck with what they did. The Saved list stays too.
- **Post Audience, reporting, Block and Mute, the Privacy page**: safety is for everyone, so these are not on the page.

## A button that takes something back

An entry action (`buddy_extras_register_entry_action()`) with a `module` is not printed for a member who may not use that module. With the argument `undo` (a callable like `show`) it is printed when that answers true. A toggle then carries `data-buddy-extras-undo="1"`, and the script removes it once it is no longer pressed: `buddyExtras.entryActions.undone( button )`, called after the request succeeded.

## A new feature

Give its tool or entry action its `module`, ask `buddy_extras_member_can_use()` in its permission function, and add it to `buddy_extras_feature_roles_features()` with what a member does with it.

Tests: `tests/integration/features/test-feature-roles.php`, `tests/e2e/specs/feature-roles.spec.js`.
