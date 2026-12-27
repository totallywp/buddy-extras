# Customising CommunityKit (for developers)

This page is for the developer of a site that runs CommunityKit. It is the only page of the guide that names code. It covers template overrides, constants, theme support, a short list of filters and the CSS hooks. The plugin's code has the full list of hooks.

## Overriding templates

Put a copy of a template in your theme (or child theme) and edit it there. Updates of the plugin then leave your copy alone.

- **The closed profile** of [Member Privacy](your-privacy-settings.md). Copy `templates/buddypress/members/single/closed-profile.php` to `buddypress/members/single/closed-profile.php` in your theme. The theme's copy wins over the plugin's. Keep the sentence and the buttons: members rely on them to tell why the profile is closed.

## Constants

Set these in `wp-config.php` or a must-use plugin, not in a theme.

| Constant | Effect |
| --- | --- |
| `BUDDY_CLASSIC_WALL_ENABLED` or `BUDDYBOSS_WALL_ENABLED` | Switches the Wall on (a true value) or off (a false value), whatever the switch on the settings page says. The Wall still needs its requirements. |
| `BP_DEFAULT_COMPONENT` | BuddyPress's own constant for the tab a profile opens on. It wins over **Default profile tab**. |
| `BP_GROUPS_DEFAULT_EXTENSION` | BuddyPress's own constant for the tab a group opens on. It wins over **Default group tab**. |

## Templates written for BuddyBoss 3.x or Buddy Classic Extras

The plugin no longer has the old names that copies of BuddyBoss 3.x templates, and code written for Buddy Classic Extras, used. A child theme that still calls one of them stops with an error or loses the Wall's likes. Change the call as follows:

| Old name | Use instead |
| --- | --- |
| `wall_add_likes_comments()` | `communitykit_wall_likes()` |
| `$buddyboss_wall`, `$buddy_classic_wall` | `communitykit_wall()`, which returns the Wall, or `null` while it is off |
| `BUDDYBOSS_WALL_ENABLED`, `BUDDY_CLASSIC_WALL_ENABLED` read in a template | `communitykit_is_module_active( 'wall' )` |
| `communitykit_wall()`, `communitykit_modules()`, `communitykit_is_module_active()` | `communitykit_wall()`, `communitykit_modules()`, `communitykit_is_module_active()` |
| `communitykit_wall_likes()`, `communitykit_wall_has_likes()`, `communitykit_wall_is_friend()` | `communitykit_wall_likes()`, `communitykit_wall_has_likes()`, `communitykit_wall_is_friend()` |
| `mediakit_bp_photos()`, `BUDDYBOSS_PICS_*`, `BUDDY_CLASSIC_PICS_*` | The functions of MediaKit, see [Photos and the plugin MediaKit](photos.md) |
| The shortcode `[communitykit_slides]` | `[communitykit_slides]`, which the Buddy Classic theme shows |

Wrap a call in `function_exists()` when the theme must also work without CommunityKit. The current Buddy Classic theme already uses the new names.

A Wall switch that you defined in `wp-config.php` as `BUDDYBOSS_WALL_ENABLED` or `BUDDY_CLASSIC_WALL_ENABLED` still works, see [Constants](#constants).

## Theme support

A theme that calls `add_theme_support( 'communitykit' )` tells the plugin that its templates print the Like buttons and the likes, and the tools of the post form, in their own places, and that its JavaScript reads the Wall's like answers. The Buddy Classic theme does this. Without it, the plugin adds its own markup through BuddyPress hooks, and BuddyPress keeps its Favorite buttons. The older name `buddy-classic-extras` still counts. Declare it only if your theme does all of this itself.

## Filters

All hooks use the prefix `communitykit_`. These are the ones most sites need.

| Filter | Arguments | What it changes |
| --- | --- | --- |
| `communitykit_template_pack_supported` | `$supported`, `$pack` | Declares that another template pack works with the plugin. |
| `communitykit_is_module_active` | `$active`, `$module` | Whether a feature runs. |
| `communitykit_member_can_open_profile` | `$can`, `$member_id`, `$viewer_id` | Whether someone may open a member's profile ([Member Privacy](your-privacy-settings.md)). The same filter exists for `…_can_be_befriended`, `…_can_be_messaged`, `…_is_listed` and `…_shows_last_active`; a list of members needs the SQL filter of the same rule too (`communitykit_member_closed_sql`, `…_unlisted_sql`, `…_inactive_sql`). |

The largest time limit for editing, 525,600 minutes, cannot be changed.

The templates, constants, filters and CSS classes of photos and albums belong to the plugin MediaKit. See [Photos and the plugin MediaKit](photos.md). Only one photo filter is this plugin's own: `communitykit_photos_moved_url` gives an address to the notice that says photos are not shown, and the notice then has a button that goes there.

The template and the filter of the slideshow belong to the Buddy Classic theme, which still uses a copy at `communitykit-for-buddypress/slides.php` in a child theme and the filter `communitykit_slides_options`. See [Slides and the homepage slideshow](slides.md).

Code of your own that reads posts straight from the activity table must ask who may see them ([Who can see a post](who-can-see-a-post.md)): add `communitykit_activity_audience_sql( $alias, $viewer_id )` to the query, use `communitykit_activity_audience_unhidden_sql( $alias )` in place of `hide_sitewide = 0`, and in PHP ask `communitykit_user_can_see_activity( $activity, $user_id )`. Code that uses BuddyPress's own activity functions needs nothing. The action `communitykit_activity_audience_changed` (`$activity_id`, `$new`, `$old`) runs when a post's audience changes.

## CSS hooks

- The body class `wall-active` is on every page while the Wall runs.
- Without theme support, the tools of the post form (such as the emoji picker) sit in an element with the class `communitykit-photo-tools`. The name is from when photos were the only tool.
- The line in a post whose photos are not shown has the class `communitykit-photos-not-shown`.
- Without theme support, the line that says who likes a post, on a post without comments, is in an element with the classes `activity-like-count` and `communitykit-like-count`.

## Related

- [Troubleshooting CommunityKit](troubleshooting.md)
- [Photos and the plugin MediaKit](photos.md)
