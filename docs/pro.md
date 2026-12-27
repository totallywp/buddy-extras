# Buddy Extras and Buddy Extras Pro

Since 20 December 2026 (the owner's decision) Buddy Extras is open core: this plugin
is free, and **Buddy Extras Pro** is a separate, paid add-on with eleven more modules: the
nine that were in this plugin until 2.0.0, and two made for Pro: Points and Levels
(`points`) and Paid Groups (`paid_groups`).

| | Buddy Extras (free) | Buddy Extras Pro |
| --- | --- | --- |
| Repository | `totallywp/buddy-extras` | `totallywp/buddy-extras-pro`, private |
| Folder | `wp-content/plugins/buddy-extras` | `wp-content/plugins/buddy-extras-pro`, next to it |
| Modules | Wall, Edit Activity, Profile & Group Tabs, Reactions, Following, Mentions, Emoji Picker, Link Previews, Bookmarks, Pinned Posts, Activity Feed, Activity Announcements, Notification Preferences, Block and Mute, Member Privacy, Post Audience | Reporting and Moderation, Posting Rules, Who Can Use What, Hashtags, Polls, GIF Picker, Rich Text Editor, Sharing, Trending Posts |
| Text domain | `buddy-extras` | `buddy-extras-pro` |
| Needs | BuddyPress | BuddyPress and Buddy Extras |

## Rules

1. **No code of Pro is here**, not in a commit and not in the zip. `composer no-pro`
   (part of `composer check`, `composer ci` and `build.sh`) fails when there is.
2. **No locked features.** What this plugin has works completely without Pro, and no
   code here waits for Pro to be used (since 4.0.0: creating warnings and suspensions,
   their switches, reading and cleaning the log are Pro's; approving what waits is here,
   with "Publish all" on Tools). Only the settings page names Pro's modules, one line
   each, without a switch. No notice about Pro anywhere else, and no price or buy link.
3. **Never call Pro without asking.** `function_exists()` of that very function, or a
   hook. PHPStan does not know Pro's functions here on purpose, so `composer phpstan`
   finds a call without it.
4. **Switching Pro off never publishes, exposes or deletes anything.** What keeps
   something hidden or somebody suspended is here, not in Pro
   ([`foundation/safety.md`](foundation/safety.md)). So is what shows a formatted post as it
   was written (`assets/css/activity-content.css`), and everything about the personal data
   Pro's modules stored ([`foundation/stored-data.md`](foundation/stored-data.md)): Pro has
   no exporter, eraser or cleanup after a deleted account of its own.
5. **Pro's settings survive.** They are in `bc_extras_settings` with everything else.
   `Buddy_Extras_Settings::sanitize()` keeps every stored key that no module registered.
6. **Stored names, module ids, functions and hooks kept the names they had** when the
   nine modules were in this plugin, so a site from 2.0.0 and other plugins go on working.
   New code of Pro keeps the prefix `buddy_extras_`; its own constants are
   `BUDDY_EXTRAS_PRO_*`.
7. **The settings page says what is free and what is Pro** (below). The front end never does.

## How they meet

- `BUDDY_EXTRAS_OPEN_CORE` (`buddy-extras.php`) says that this copy leaves the nine
  modules to Pro and has what they stand on. Pro asks for this number, never for a
  version, and does nothing but say so when it is missing or too low. Raise it when Pro
  needs something new from here, and never remove it. It is 2 since 4.0.0; a Pro whose
  `BUDDY_EXTRAS_PRO_NEEDS` is below 2 (Pro 3.0.0) registers nothing here
  (`buddy_extras_pro_hold_back()`), and the card "In Buddy Extras Pro" says to update it.
- Pro answers three questions with filters: `buddy_extras_moderation_can_act` (the
  switches for warning and suspending), `buddy_extras_moderation_log_enabled` and
  `buddy_extras_approval_enabled`. Without Pro the answers are: only administrators lift,
  the log is written, nothing new waits.
- Pro registers its modules on `buddy_extras_register_modules` (`plugins_loaded` 1), as
  any plugin can (`foundation/modules.md`). They get their usual groups and pages.
  `buddy-extras-pro/` loads before `buddy-extras/`, so Pro uses nothing of this plugin
  while its files load.
- `includes/pro-modules.php` has the names of Pro's modules, their texts for the settings page,
  and the options and tables `uninstall.php` removes when the site chose that. A new module
  of Pro needs its line there. Pro's `test-pro.php` compares both sides.
- **The marks "Free" and "Pro"** follow the name of every module on Features and the heading
  of its own page, before "Experimental"; in the menu only Pro's have one, smaller, at the
  end of the line. A module says which it is with `'edition' => 'free'` or `'pro'` in its
  registration; nothing is read from its name or text, and a module of another plugin has
  no edition and no mark. With Pro off the card "In Buddy Extras Pro" says "Pro" at each.
  Classes `buddy-extras-admin-badge-free` and `-pro`, with fixed colours so they can be read
  in every admin colour scheme. Buddy Media has the same; keep the two alike.
- The filters Pro uses besides those any plugin can: `buddy_extras_gate_community_dirs` (a
  suspended member is kept from Pro's code as from ours),
  `buddy_extras_suspended_allowed_actions` and `buddy_extras_stored_reports_thing`.

## Without Pro

| What Pro left | What happens |
| --- | --- |
| Posts and replies that wait, or were refused | Stay hidden; their author still sees the mark and can delete them. The settings page says how many wait. Nobody can approve them until Pro is back. |
| Suspensions | Hold, and end by themselves. An administrator lifts one under Users. The member still reads why; a warning or suspension about a post says "About your post" without its text. |
| Limited posts (Post Audience is free) | Nothing changes. |
| Shares, polls, GIFs, hashtags | The post stays, with its text. The card of the shared post, the poll and the GIF are not shown; a `#tag` is plain text. The number of shares stays right. |
| Formatted text | Looks the same: lists, quotes, code, struck text, in posts and replies. A member writes new posts in the plain field. |
| Personal data | Exported, erased and removed with an account as with Pro, the reports, shares and votes too. The reports of a thing that is deleted are closed. |
| Roles a feature was limited to, posting limits | Do not apply. |
| Moderators by role | Are no moderators until Pro is back; administrators are. |
| Reports, the log, votes, the hashtags index, every setting | Kept. Not done meanwhile: deleting refused posts after 30 days, and the log's cleanup. |

`tests/integration/core/test-without-pro.php` tests the first two on this plugin alone.
`test-stored-data.php` tests personal data in three states: without Pro, and with Pro and its
modules off or on. Pro's `test-pro.php` tests that everything is as it was when Pro comes back.

## Working on both

- Both folders are in the one development site. A change that touches both is a branch and
  a pull request in each, that name each other.
- Merge and release this plugin first when Pro needs something new from it. Pro says what
  is missing until then.
- The tests of this plugin pass with Pro active and without it; run what a change touches
  in both states. Pro's tests need this plugin active and use its test helpers.
- The history of the nine modules up to the split is in this repository. **It must not
  become public with its history**: publish a copy of the files, or a new repository.
