# Ordering profile and group tabs

This page is for site owners. It shows how to choose the order of the tabs on member profiles and in groups, which tab opens first, and the order of the Toolbar's account menu.

The feature is called **Profile & Group Tabs**. It is off on a new install. Switch it on under **Settings > Buddy Extras > Features**. It needs BuddyPress and works with any template pack and any set of components. The tab lists are on its own page, which is in the menu while the feature is on. The order you saved is kept when you switch the feature off.

## Reorder the profile tabs

1. Go to **Settings > Buddy Extras > Profile & Group Tabs**.
2. In the **Profile tabs** card, change the order. Drag a tab by its handle, or select the up or down arrow button next to it. Each row shows the tab's name and its slug.
3. Select **Save changes**.

Members see the tabs they may see, in this order. A tab that a plugin adds later keeps its place next to the tab it follows in BuddyPress's own order.

A tab with more than one sub-tab has a **Sub-tabs of …** disclosure under it, for example **Sub-tabs of Activity (6)**. Open it to reorder the sub-tabs of that tab in the same way. The number in brackets is how many sub-tabs there are.

The arrow buttons also work with the keyboard. They need JavaScript: without it, the buttons are hidden and the lists cannot be changed.

**Save changes** stores the lists as they are shown, even if you moved nothing.

![The Profile tabs card with the sub-tabs of Activity opened, the default profile tab and the Toolbar switch](images/settings-tabs-profile.png)

### Default profile tab

**Default profile tab** sets the tab a profile opens on when the address has no tab, such as `/members/alice/`. The first choice, **BuddyPress's choice**, is the default.

### Toolbar menu in the same order

The switch **Toolbar menu in the same order** makes the account menu in the Toolbar, under the member's name, list its items in the order of the profile tabs. It is on by default, and takes effect once you have saved a profile order.

## Reorder the group tabs

The **Group tabs** card shows only when the BuddyPress User Groups component is on.

1. Reorder the tabs the same way as above.
2. Under **Default group tab**, choose the tab a group opens on. The first choice, **BuddyPress's choice (Home)**, is the default.
3. Select **Save changes**.

If a group has no such tab (no forum, say), or a visitor may not see it, the visitor gets the group's Home.

![The Group tabs card with the default group tab and the Save changes and Reset buttons](images/settings-tabs-group.png)

## Reset the order

Select **Reset to BuddyPress's order** to forget the order of the tabs and sub-tabs. The default tabs and the Toolbar choice stay.

## Why a tab is missing from the list

- The profile list is built from your own profile, as the admin who opens the settings, plus the tabs the site has seen before. A tab that other members have but you do not (for example one a plugin shows only to some members) appears once that member opens their own profile, or an admin opens it, while the feature is on.
- Group tabs from other plugins appear once a logged-in member has opened a group page that has them while the feature is on.
- The Photos tab of the plugin Buddy Media keeps its place even if you change its address there, also while Buddy Media is switched off for a time.

## Why a tab cannot be chosen as the default

Tabs that only their member sees (Messages, Notifications, Settings) cannot be the default profile tab. For groups, the choices leave out the tabs not every visitor has: **Home** (it is already BuddyPress's choice), **Manage**, **Request Membership**, **Send Invites**, and the invitation and notification tabs some plugins add.

## Settings in wp-config.php that win

If your site's `wp-config.php` sets the default profile tab or the default group tab itself, that setting wins over your choice. The screen then says "Set to … by BP_DEFAULT_COMPONENT in wp-config.php, which wins over this choice." (or BP_GROUPS_DEFAULT_EXTENSION for groups). Remove the line from `wp-config.php` to choose here.

## With BuddyPress's default (Nouveau) templates

While this feature is on, the tab order set in Nouveau's own Customizer settings is ignored, so the order you set here applies.

## If you used the BuddyPress Reorder Tabs plugin

Profile & Group Tabs stays off while the old BuddyPress Reorder Tabs plugin is active. **Settings > Buddy Extras > Tools** then shows a card, **BuddyPress Reorder Tabs is active**, with these steps (while Profile & Group Tabs is switched on, the card is on its own page too):

1. Select **Copy the settings of BuddyPress Reorder Tabs**. The copy changes nothing in the old plugin's own settings.
2. Deactivate BuddyPress Reorder Tabs on the **Plugins** screen.
3. Switch **Profile & Group Tabs** on under **Features**.

The copy brings over the tab and sub-tab orders, the default tabs and the Toolbar choice, and replaces what is set here. If the old plugin has no saved tab order, the card says there is nothing to copy. See [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md).

## Related

- [The settings page and switching features on](settings-overview.md)
- [Moving from BuddyBoss 3.x and its add-on plugins](moving-from-buddyboss.md)
- [Photos and the plugin Buddy Media](photos.md)
