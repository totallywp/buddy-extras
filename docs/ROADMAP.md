# CommunityKit roadmap

This file is the plan of record for CommunityKit after 1.4.0: every row of the owner's feature backlog of 14 December 2026 (187 rows in 20 sections), each with a stable ID, its status in the plugin today, the module it belongs to and the phase it is planned for. On 15 December 2026 every status was checked against the code of 1.4.0 (`includes/`, `templates/`, `assets/`, `docs/`, `readme.txt`), not copied from the backlog, which was written from an older README. The upstream statuses (what BuddyPress and bbPress do or plan) are the backlog's, from 14 December 2026, and were not rechecked.

## How to use this file

- **Pick work from the current phase.** Each phase below lists its row IDs. Take the next rows of the phase in progress; do not start a later phase's rows without the owner.
- **One branch and one pull request per module or feature**, branched from `main` and opened against `main`. Nothing is merged, tagged or released without the owner. (Until 16 December 2026 work went to the branch `feature/backlog`; it was merged into `main` that day and no longer exists.)
- **Update a row's status in the same commit as the code** that changes it, and fill in "In the plugin today" with the file and function or the user-guide page.
- **A row is `Shipped` only** when a site owner or member can use it, and it has integration tests (`tests/integration/`) and end-to-end tests (`tests/e2e/`) that pass in both BuddyPress template packs (Legacy and Nouveau), as `AGENTS.md` describes. Until then it is `Partial` or `Not started`.
- **Free and Pro are planned here together.** A row that says **In Pro** at the start of "In the plugin today" is in CommunityKit Pro (`totallywp/communitykit-pro`): its files are there, and so are its notes and guide page. Its status means the same. A row that is not built yet says nothing about its side; the owner decides that when it is picked up.
- **IDs never change.** Never renumber, reuse or delete an ID. A row that is dropped keeps its ID and gets the status and a note saying why. A new row gets the next free number of its section.
- **The development log is `git log`**: one small commit per working step, with an imperative subject and a body that says why. Read it to see what happened since this file was last changed.
- Binding rules for the code are in `AGENTS.md` (prefixes, stored names, template packs, checks, releases) and `docs/foundation.md` (the shared layers every new module builds on).

### Status words

| Status | Meaning |
| --- | --- |
| `Shipped` | A site owner or member can use it: in 1.4.0 (phase `—`), in 1.5.0 (phases 1 and 2, experimental modules that are off by default), or in 1.6.0 (phase 3 rows that say so, experimental modules that are off by default; released on 18 December 2026), or in 1.7.0 (phase 3 rows that say so, experimental and off by default; built, not released yet). The row names the evidence. |
| `Partial` | Part of it exists. The row says what exists and what is missing. |
| `Not started` | Nothing of it is in the plugin. BuddyPress or bbPress may still do part of it; the row's notes say so. |
| `Add-on` | Belongs in a separate add-on or a third-party integration, not in the core plugin (see "Decisions"). |
| `In progress` | Being built now. Used only for the foundation rows `FND-01` to `FND-05`. |
| `Moved` | Belongs to another plugin now, which carries it under the same ID. The row stays here, in place, with its ID and feature text, and a note saying where it went. "In the plugin today" still says what CommunityKit has. |

### Phase words

| Phase | Meaning |
| --- | --- |
| `0` | Foundation: the shared layers, no new features. |
| `1`, `2`, `3` | The feature phases below, in order. |
| `Add-on` | Not in the core plugin; built as a separate add-on or integration on the public event hook, if at all. |
| `Later` | Not planned yet; evaluate again after phase 3. |
| `—` | Shipped; nothing left to plan. |
| `Moved` | Not planned here: the row moved to another plugin (see its status), which plans it. |

## Status at a glance

Counted from the rows below (the five foundation rows `FND-01` to `FND-05` are not backlog rows and are not counted). `Moved` counts the 16 forum rows that moved to ForumKit on 16 December 2026 (the 14 bbPress rows, then `NTF-05` and `NTF-13`) and the 15 rows of photos and media that moved to MediaKit on 19 December 2026; they stay in the total of 187.

| Section | Prefix | Shipped | Partial | Not started | Add-on | Moved | Rows |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 1. Activity feed | `ACT` | 10 | 0 | 0 | 0 | 0 | 10 |
| 2. Following and social connections | `FOL` | 4 | 0 | 2 | 0 | 0 | 6 |
| 3. Reactions and engagement | `REA` | 6 | 0 | 0 | 0 | 0 | 6 |
| 4. Post composer and rich content | `CMP` | 8 | 0 | 0 | 0 | 0 | 8 |
| 5. Photos, video and attachments | `MED` | 0 | 0 | 1 | 0 | 14 | 15 |
| 6. Privacy and personal controls | `PRV` | 8 | 0 | 1 | 0 | 0 | 9 |
| 7. Moderation and community safety | `MOD` | 14 | 0 | 0 | 0 | 0 | 14 |
| 8. Notifications and digests | `NTF` | 4 | 0 | 7 | 0 | 3 | 14 |
| 9. Member profiles and discovery | `PRO` | 0 | 1 | 8 | 0 | 0 | 9 |
| 10. Groups | `GRP` | 0 | 1 | 5 | 1 | 1 | 8 |
| 11. bbPress enhancements | `BBP` | 0 | 0 | 0 | 0 | 13 | 13 |
| 12. Registration and member onboarding | `ONB` | 0 | 0 | 6 | 1 | 0 | 7 |
| 13. Gamification | `GAM` | 0 | 0 | 0 | 6 | 0 | 6 |
| 14. Events | `EVT` | 0 | 0 | 0 | 5 | 0 | 5 |
| 15. Commerce and memberships | `COM` | 0 | 0 | 0 | 9 | 0 | 9 |
| 16. Setup and community administration | `ADM` | 1 | 2 | 6 | 0 | 0 | 9 |
| 17. Community analytics | `ANA` | 0 | 0 | 0 | 6 | 0 | 6 |
| 18. Mobile and PWA | `PWA` | 0 | 0 | 0 | 9 | 0 | 9 |
| 19. Messaging | `MSG` | 0 | 0 | 0 | 11 | 0 | 11 |
| 20. Future extensions | `FUT` | 0 | 2 | 0 | 11 | 0 | 13 |
| **Total** | | **55** | **6** | **36** | **59** | **31** | **187** |

By phase: shipped in 1.4.0 2; phase 1 28 and phase 2 13 (all `Shipped`); phase 3 49 (12 `Shipped`, 5 in 1.6.0 and 7 in 1.7.0); `Add-on` 48; `Later` 16; `Moved` 31, 16 to ForumKit and 15 to MediaKit (187). Rows marked `Shipped` in phases 1 and 2 were released with 1.5.0 on 17 December 2026, as experimental modules that are off by default, and keep their phase number. Most came to `main` on 16 December 2026, the Rich Text Editor (`CMP-01`) on 17 December with pull request 9, and the last parts of `ACT-03`, `CMP-04`, `PRV-03` and `PRV-04` with the preparation of the release (17 December). 1.6.0 (wave 3, privacy, built on 17 and 18 December 2026) adds two experimental modules that are off by default: Post Audience (`PRV-01`) and Member Privacy (`PRV-02`, `PRV-05`, `PRV-06`, `PRV-07`). 1.7.0 (wave 4, safety, built on 19 December 2026, not released yet) adds warnings, suspensions and the log to Reporting and Moderation (`MOD-09`, `MOD-10`, `MOD-14`) and two experimental modules that are off by default: Posting Rules (`MOD-11`, `MOD-12`, `MOD-13`) and Who Can Use What (`PRV-08`).

What 1.4.0 already had, beyond its shipped rows: likes, the Wall's News Feed, tab ordering, personal data export and the BuddyBoss migrations, each counted as `Partial` where a backlog row asks for more. The Wall itself is not a backlog row, nor was Slides, which is part of the Buddy Classic theme since 2.0.0.

## Decisions

| Date | Who | Decision | Status |
| --- | --- | --- | --- |
| 14 Dec 2026 | Owner | Everything goes into the one CommunityKit plugin, as the 17 modules below, each of which can be switched on or off, because they share infrastructure (notifications, privacy, moderation). | **Replaced** by the owner's decision of 20 Dec 2026 (open core, below) |
| 15 Dec 2026 | Owner | Build order: (1) this check of the backlog against the code, (2) the shared foundation with no new features, (3) the first feature batch. All work happens on the branch `feature/backlog`, in small commits, and every feature is tested end to end as it is built. Nothing is merged to `main` or released without the owner. | Decided |
| 15 Dec 2026 | Owner | The roadmap lives in this file. GitHub issues may be generated from it later. | Decided |
| 15 Dec 2026 | Owner | No messaging in CommunityKit (`MSG-01` to `MSG-11`): the separate plugin BuddyChat (`totallywp/buddychat`) already does it. | Decided |
| 15 Dec 2026 | Owner | Mobile and PWA (`PWA-01` to `PWA-09`) is a separate project, not part of CommunityKit. | Decided |
| 15 Dec 2026 | Owner | After the phase 1 batch, build one more wave (phase 2, and `CMP-03` left over from phase 1), then stop: the rest of the roadmap is too big to build in one go. | Decided |
| 14 Dec 2026 | Planning session | Media beyond photos (video, documents, permission-aware file delivery, storage quotas) is its own project, planned separately inside the Media module. | Settled: it is the plugin MediaKit (19 Dec 2026, below) |
| 14 Dec 2026 | Planning session | No rich-text editor while BuddyPress [#8319](https://buddypress.trac.wordpress.org/ticket/8319) (block activity composer) is open; add tools to the existing text field instead (emoji, GIFs, mentions, polls). | Replaced by the owner's decision of 16 Dec 2026 (our own rich-text editor, below) |
| 14 Dec 2026 | Planning session | Following ships with an importer from, and a stand-down for, the BuddyPress Followers plugin, and keeps its data in a shape that can move to BuddyPress [#7133](https://buddypress.trac.wordpress.org/ticket/7133) if that lands. | **Proposed, not yet confirmed by the owner** |
| 14 Dec 2026 | Planning session | Email digests and temporary suspensions need a job queue first (Action Scheduler is not bundled; decide when they are built). | **Proposed, not yet confirmed by the owner** Temporary suspensions did without one in 1.7.0: they end at the first read after their end. |
| 14 Dec 2026 | Planning session | Gamification, events, commerce and memberships, analytics, PWA and messaging are separate add-ons, built on a public event hook that CommunityKit provides. | **Proposed, not yet confirmed by the owner** |
| 14 Dec 2026 | Planning session | Every new module starts behind an "Experimental" mark on the settings page and is off by default (and on update). | **Proposed, not yet confirmed by the owner** |
| 15 Dec 2026 | Roadmap session | Rows the owner's phase list does not name were placed by their section and module: the rest of Activity (`ACT-02`, `ACT-03`, `ACT-04`, `ACT-06`) and grouped notifications (`NTF-08`) in phase 2 next to the related phase 2 work; the rest of Privacy, Moderation, Notifications, Media, Discovery and section 12 in phase 3; push notifications, private-message attachments, the rich-text composer and branded login in `Later`. The owner may move any of them. | **Proposed, not yet confirmed by the owner** |
| 15 Dec 2026 | Roadmap session | Rows that repeat another row (for example `FOL-06` and `NTF-04`, both "Follower notifications") are kept, because each source row appears exactly once; the notes link the pair, and one piece of work closes both. | **Proposed, not yet confirmed by the owner** |
| 15 Dec 2026 | Roadmap session | The existing module Profile & Group Tabs is filed under the Profiles module (profile tabs) and the Groups module (group tabs); Slides and the Wall are not backlog rows and keep their own module switches. | **Proposed, not yet confirmed by the owner** |
| 15 Dec 2026 | Build session (`FND-02`) | The relation tables use BuddyPress's table prefix (the network's base prefix on multisite), because members and activity are network-wide; deleting a site never touches them, and their state is kept in network options. | **Made by the build session, open to change** |
| 15 Dec 2026 | Build session (`FND-02`) | The personal-data eraser removes a member's likes (their BuddyPress favorites, so like counts stay right) as well as their relation rows. BuddyPress's own eraser leaves favorites alone. | **Made by the build session, open to change** |
| 15 Dec 2026 | Build session (`FND-03`) | A block works both ways (neither member sees or reaches the other); a mute only hides, one way. Moderators cannot be blocked or muted: the gates ignore such a row, and the Block feature should not offer it. | **Made by the build session, open to change** |
| 15 Dec 2026 | Build session (integration) | With "Delete the slides and these settings" ticked, deleting the plugin drops the two relation tables (and the tables modules declare) and the members' notification preferences. Likes stay as BuddyPress favorites; follows, blocks, bookmarks and reactions mean nothing without the plugin. Without the tick nothing is removed. | **Made by the build session, open to change** |
| 16 Dec 2026 | Owner | `feature/backlog` was merged into `main` with pull requests 5 and 6, and the branch deleted. Not released: no tag, version still 1.4.0; it ships with 1.5.0 when the owner releases it. This replaces the branch rule of the 15 Dec build-order row: work now happens on a branch from `main` and goes up as a pull request to `main`; nothing is merged, tagged or released without the owner. | Decided |
| 16 Dec 2026 | Owner | The bbPress enhancements (`BBP-01` to `BBP-13`, `NTF-06`) move to a new plugin, ForumKit (`totallywp/forumkit-for-bbpress`), which must work without BuddyPress and CommunityKit ("requiring both seems bad ux for a bbpress site that has no buddypress at all"). The rows stay here as `Moved`; the bbPress module leaves the 17 modules of the 14 Dec row. Forum photos (`MED-15`) and forum reporting (`MOD-05`) stay in CommunityKit. | Decided |
| 16 Dec 2026 | Owner | `NTF-05` and `NTF-13` move to ForumKit as well, under the same IDs: they are the same work as `BBP-05` and `BBP-13`, so ForumKit is the only plugin that builds them (16 rows moved in all). ForumKit builds its own forum attachments and reporting, and stands down where CommunityKit does the job ("i dont want bbpress users to have to install buddypress to make this work"). Forum photos (`MED-15`) and forum reporting (`MOD-05`) stay in CommunityKit. | Decided |
| 16 Dec 2026 | Owner | Build our own rich-text editor (`CMP-01`) as a module now instead of waiting for BuddyPress [#8319](https://buddypress.trac.wordpress.org/ticket/8319): "what BP is building has been stalled for 2 years … I want our own one that should work like users expect but does not copy any existing social network's design and follows BuddyPress Legacy and Nouveau styling". From five mockups the owner chose the "Quiet box" (no button row; format buttons at a selection). The post form's tools move with it: Buddy Classic's position (greeting and tools on one line above the text) in bp-legacy with any theme, one line under the text in Nouveau. All of it is one module a site must switch on: "the new composer should be a module, and new sites need to turn it on for it to take effect". This replaces the planning session's 14 Dec row on #8319. | Decided |
| 17 Dec 2026 | Owner | 1.5.0 is released: the shared layers, phases 1 and 2, and the Rich Text Editor, every new module experimental and off by default. | Decided |
| 18 Dec 2026 | Owner | 1.6.0 is released: Post Audience and Member Privacy (experimental, off by default), and the settings page with a menu that lists only what is switched on. | Decided |
| 19 Dec 2026 | Owner | Photos and albums are MediaKit's (`totallywp/mediakit-for-buddypress`) from 2.0.0 on: the photo code is out of this plugin at once, with both repositories private and no release that announces it first. `MED-01` to `MED-13`, `MED-15` and `GRP-08` keep their IDs here with the status `Moved`; MediaKit's roadmap plans them under the same IDs. This replaces "Forum photos (`MED-15`) stay in CommunityKit" in the two rows of 16 Dec, and settles the proposal of 14 Dec about media beyond photos. Nothing a site stored is deleted, and while no plugin shows the photos CommunityKit keeps them private (`docs/features/photos-elsewhere.md`). | Decided |
| 19 Dec 2026 | Owner | 1.7.0 is not released under that number: the safety tools and the removal of Photos ship together as 2.0.0. "1.7.0" in this file and in `@since` means that release. | Decided |
| 19 Dec 2026 | Owner | The slideshow and its slides are part of the Buddy Classic theme from its 1.4.0, and CommunityKit has none from 2.0.0 on. No slide and no stored name is touched; with another theme a notice says where they went. CommunityKit is described as what it is, a plugin for BuddyPress that works with any theme. | Decided |
| 20 Dec 2026 | Owner | CommunityKit is open core. The free plugin keeps sixteen modules: Wall, Edit Activity, Profile & Group Tabs, Reactions, Following, Mentions, Emoji Picker, Link Previews, Bookmarks, Pinned Posts, Activity Feed, Activity Announcements, Notification Preferences, Block and Mute, Member Privacy and Post Audience. Nine are in the paid add-on CommunityKit Pro: Reporting and Moderation, Posting Rules, Who Can Use What, Hashtags, Polls, GIF Picker, Rich Text Editor, Sharing and Trending Posts. The free plugin has no locked features and names the Pro modules on its settings page only. Switching Pro off never publishes, exposes or deletes anything. This replaces "everything goes into the one CommunityKit plugin" (14 Dec 2026). How the two fit together: `docs/pro.md`. | Decided |
| 20 Dec 2026 | Owner | CommunityKit Pro has its own private repository, `totallywp/communitykit-pro`, and its own folder next to this one. Pro code is never in the free package or in a public repository, its history included. | Decided |

## Phases

### Phase 0: Foundation (built 15 December 2026, released with 1.5.0 on 17 December 2026)

The five shared layers of [`foundation.md`](foundation.md), and the modules of then (Wall, Photos, Slides, Edit Activity, Profile & Group Tabs) moved onto them. No new features and no change for a site: same settings, stored data, markup, texts and behaviour; the existing test suites pass unchanged. All five are built, on `main` (they were built on `feature/backlog`, merged into `main` on 16 December 2026) and tested end to end with the Legacy and Nouveau packs and with Buddy Classic, and were released with 1.5.0. The contract describes them as built; each layer's notes are in `docs/foundation/`.

| ID | Layer | Status | Folder | What it gives the modules |
| --- | --- | --- | --- | --- |
| FND-01 | Module registry | Built (1.5.0) | `includes/core/modules/`, each module's `includes/<module>/module.php`; tests `tests/integration/core/test-modules.php`, `tests/e2e/specs/core-modules.spec.js`; notes `docs/foundation/modules.md` | One registration per module: switch, requirements, settings, settings tab, loader, tables, options, capabilities, personal data handlers, the "Experimental" mark. |
| FND-02 | Relations | Built (1.5.0) | `includes/core/relations/` (data version 6); tests `tests/integration/core/test-relations.php`, `tests/e2e/specs/core-relations.spec.js`; notes `docs/foundation/relations.md` | Two tables: member to member (`follow`, `block`, `mute`) and member to content (`like`, `reaction`, `bookmark`, `pin`, `vote`); likes mirrored from BuddyPress favorites. |
| FND-03 | Visibility | Built (1.5.0) | `includes/core/visibility/`; tests `tests/integration/core/test-visibility.php`, `tests/e2e/specs/core-visibility.spec.js` (with the photos of the plugin that runs Photos); notes and the Block/Mute enforcement list `docs/foundation/visibility.md` | Audience levels as PHP checks and SQL (generalised from Photos), the block and mute gates, and the adapter for per-post audience storage (BuddyPress #9327). |
| FND-04 | Notifications | Built (1.5.0) | `includes/core/notifications/` (MediaKit's photo tag runs on it); tests `tests/integration/core/test-notifications.php`, `tests/e2e/specs/core-notifications.spec.js`; notes `docs/foundation/notifications.md` | Modules register events; one service applies the gates and member preferences and delivers through one step a job queue can replace later. |
| FND-05 | Interface layer | Built (1.5.0) | `includes/core/ui/` (Edit and the tools of the post form run on it, and MediaKit's Album, Tag and uploader); tests `tests/integration/core/test-ui.php`, `tests/e2e/specs/core-ui.spec.js` and the editing specs; notes `docs/foundation/ui.md` | Buttons on activity entries and tools in the post form, registered once and printed correctly in Legacy, Nouveau and Buddy Classic. |

Since 1.7.0 there is a sixth shared layer without a row of its own, Safety (`includes/core/safety/`): warnings, suspensions, the gate for suspended members and the moderation log (`MOD-09`, `MOD-10`, `MOD-14`; `foundation.md`, section 6).

### Phase 1: engagement, with the safety gate

Reactions, Following, Bookmarks, Pinned posts, the Emoji picker, Mentions and Hashtags. **Block, Mute and Reporting ship in the same release**, so that no new way to interact reaches members without a way to stop it.

- Reactions: `REA-01`, `REA-02`, `REA-03`, `REA-04`, `REA-05`, `REA-06`, `NTF-03`
- Following: `FOL-01`, `FOL-02`, `FOL-03`, `FOL-06`, `NTF-04`, `ACT-05`
- Bookmarks: `ACT-08`
- Pinned posts: `ACT-07`
- Emoji picker: `CMP-02`
- Mentions: `CMP-03`
- Hashtags: `CMP-04`
- Block and Mute: `PRV-03`, `PRV-04`
- Reporting: `MOD-01`, `MOD-02`, `MOD-03`, `MOD-04`, `MOD-05`, `MOD-06`, `MOD-07`, `MOD-08`

28 rows, all `Shipped` (built December 2026, released with 1.5.0).

### Phase 2: sharing and richer posts

Polls, Sharing and reposting, Trending, URL preview cards, the GIF picker and notification preferences; and the rich-text editor, which the owner added on 16 December 2026 (see "Decisions").

- Polls: `CMP-08`
- Sharing and reposting: `ACT-09`
- Trending: `ACT-10`
- URL preview cards and embeds: `CMP-06`, `CMP-07`
- GIF picker: `CMP-05`
- Rich-text editor (the "new composer", with the post form's tools in their new place): `CMP-01`
- Notification preferences: `NTF-07`, `NTF-08`
- The rest of the Activity feed (placed here by the roadmap session, see "Decisions"): `ACT-02`, `ACT-03`, `ACT-04`, `ACT-06`

13 rows, all `Shipped` (built December 2026, released with 1.5.0).

### Phase 3: audiences, digests and the remaining modules

- Per-post audience and the rest of Privacy: `PRV-01`, `PRV-02`, `PRV-05`, `PRV-06`, `PRV-07`, `PRV-08`
- Digests and the rest of Notifications (job queue first): `NTF-01`, `NTF-02`, `NTF-10`, `NTF-12`, `NTF-14`
- The rest of Moderation: `MOD-09`, `MOD-10`, `MOD-11`, `MOD-12`, `MOD-13`, `MOD-14`
- Profiles: `PRO-04`, `PRO-05`, `PRO-07`, `PRO-09`
- Discovery: `FOL-04`, `FOL-05`, `PRO-01`, `PRO-02`, `PRO-03`, `PRO-06`, `PRO-08`, `GRP-05`
- Groups: `PRV-09`, `NTF-11`, `GRP-01`, `GRP-02`, `GRP-03`, `GRP-06`
- Onboarding: `GRP-04`, `ONB-01`, `ONB-02`, `ONB-03`, `ONB-04`, `ONB-05`
- Setup wizard and administration tools: `ADM-02`, `ADM-03`, `ADM-04`, `ADM-05`, `ADM-06`, `ADM-07`, `ADM-08`, `ADM-09`

49 rows. (76 until 16 December 2026, when the 14 bbPress rows and then `NTF-05` and `NTF-13` moved to ForumKit; 60 until 19 December 2026, when video, documents and the rest of Media moved to MediaKit.)

### Add-ons

Proposed as separate add-ons on a public event hook (see "Decisions"); not built in the core plugin.

- Gamification: `GAM-01` to `GAM-06`
- Events: `EVT-01` to `EVT-05`, `GRP-07`
- Commerce and memberships: `COM-01` to `COM-09`
- Analytics: `ANA-01` to `ANA-06`
- Mobile and PWA: `PWA-01` to `PWA-09`. **A separate project** (owner, 15 December 2026); nothing of it is built in CommunityKit.
- Messaging: `MSG-01` to `MSG-11`. **Not built**: the separate plugin BuddyChat (`totallywp/buddychat`) does this (owner, 15 December 2026).
- Social login (third-party): `ONB-06`

48 rows.

### Later

Not planned; evaluate again after phase 3.

- The backlog's section 20: `FUT-01` to `FUT-13` (`FUT-10` and `FUT-12` are partly there already)
- Private-message attachments: `MED-14` (BuddyChat has attachments in chats; see the messaging decision)
- Browser push, with the PWA add-on: `NTF-09`
- Branded front-end login, mostly theme work: `ONB-07`

16 rows. (17 until 16 December 2026, when the owner moved the rich-text composer to phase 2.)

### Moved to ForumKit

The bbPress enhancements are the plugin ForumKit (`totallywp/forumkit-for-bbpress`) since 16 December 2026 (see "Decisions"). ForumKit carries these rows under the same IDs and plans them in its own `docs/ROADMAP.md`; they are not planned here. The 14 bbPress rows moved first; `NTF-05` and `NTF-13`, the same work as `BBP-05` and `BBP-13`, followed the same day. Forum reporting (`MOD-05`) stays in CommunityKit, and forum photos (`MED-15`) are MediaKit's since 2.0.0; ForumKit builds its own for sites without BuddyPress and stands down where they do the job.

- `NTF-05`, `NTF-06`, `NTF-13`, `BBP-01`, `BBP-02`, `BBP-03`, `BBP-04`, `BBP-05`, `BBP-06`, `BBP-07`, `BBP-08`, `BBP-09`, `BBP-10`, `BBP-11`, `BBP-12`, `BBP-13`

16 rows.

### Moved to MediaKit

Photos and albums are the plugin MediaKit (`totallywp/mediakit-for-buddypress`) since 2.0.0, 19 December 2026 (see "Decisions").

- `MED-01` to `MED-13`, `MED-15`, `GRP-08`

15 rows.

### Shipped in 1.4.0

`ACT-01`, `ADM-01` (2 rows). `MED-01`, `MED-02`, `MED-03` and `MED-08` shipped then too and are MediaKit's now.

## The 16 modules

These are the modules of the plan, not the switches on the settings page. Since 20 December 2026 Hashtags, Polls and Moderation are in CommunityKit Pro as a whole; of Activity the rows `ACT-09` and `ACT-10`, of Composer `CMP-01` and `CMP-05`, and of Privacy `PRV-08`.

The owner's modules. Each can be switched on and off on its own. The owner named 17; the 17th, bbPress (reactions, mentions, attachments and solved topics in forums, rows `NTF-06` and `BBP-01` to `BBP-13`, later joined by `NTF-05` and `NTF-13`), became the plugin ForumKit on 16 December 2026 and is no longer a module here. "Rows" lists every row whose Module column names it; "Layers" the foundation layers it builds on. The existing modules map onto them: the Wall and its likes to Activity and Reactions, Photos to Media (MediaKit since 2.0.0), Edit Activity to Activity, Profile & Group Tabs to Profiles and Groups; Slides stays a module of its own outside this list.

| Module | Included functionality | Rows | Layers |
| --- | --- | --- | --- |
| Activity | Editing, pinning, sharing, trending posts | `ACT-01` to `ACT-07`, `ACT-09`, `ACT-10` | `FND-01`, `FND-02`, `FND-03`, `FND-05` |
| Following | Follow and unfollow, following feeds | `FOL-01`, `FOL-02`, `FOL-03`, `FOL-06` | `FND-01` to `FND-05` |
| Reactions | Likes, emoji reactions, comment reactions | `REA-01` to `REA-06` | `FND-01` to `FND-05` |
| Composer | Emoji picker, GIFs, rich text, mentions | `CMP-01`, `CMP-02`, `CMP-03`, `CMP-05`, `CMP-06`, `CMP-07` | `FND-01`, `FND-03` (mentions), `FND-04` (mentions), `FND-05` |
| Hashtags | Hashtag pages, filtering, trending hashtags | `CMP-04` | `FND-01`, `FND-03`, `FND-05` |
| Polls | Activity polls, voting, results | `CMP-08` | `FND-01`, `FND-02`, `FND-03`, `FND-05` |
| Bookmarks | Saved posts, private collections | `ACT-08` | `FND-01`, `FND-02`, `FND-05` |
| Media (the plugin MediaKit since 2.0.0) | Photos, videos, documents, galleries | `MED-01` to `MED-13`, `MED-15`, `GRP-08` | Uses `FND-03`, `FND-04` (tags) and `FND-05` of this plugin when it is active |
| Discovery | Suggested connections, members and groups | `FOL-04`, `FOL-05`, `PRO-01`, `PRO-02`, `PRO-03`, `PRO-06`, `PRO-08`, `GRP-05` | `FND-01`, `FND-02`, `FND-03` |
| Privacy | Audience selection, blocking, muting | `PRV-01` to `PRV-08` | `FND-01`, `FND-02`, `FND-03`, `FND-05` |
| Moderation | Reporting, moderation queues, suspensions | `MOD-01` to `MOD-14` | `FND-01` to `FND-05` |
| Notifications | Additional events, preferences, digests | `NTF-01` to `NTF-04`, `NTF-07` to `NTF-10`, `NTF-12`, `NTF-14` | `FND-01`, `FND-03`, `FND-04` |
| Profiles | Verification badges, profile completion | `PRO-04`, `PRO-05`, `PRO-07`, `PRO-09` | `FND-01`, `FND-05` |
| Groups | Categories, announcements, rules | `PRV-09`, `NTF-11`, `GRP-01`, `GRP-02`, `GRP-03`, `GRP-06` | `FND-01`, `FND-02` (pinning), `FND-03`, `FND-04` |
| Onboarding | Welcome messages, automatic group enrollment | `GRP-04`, `ONB-01` to `ONB-05`, `ONB-07` | `FND-01`, `FND-04` |
| Administration | Module management, diagnostics, setup wizard | `ADM-01` to `ADM-09`, `FUT-10`, `FUT-12` | `FND-01` |

The add-on rows (`GAM`, `EVT`, `COM`, `ANA`, `PWA`, `MSG`, `GRP-07`, `ONB-06`) and the other `FUT` rows belong to no module.

## The rows

Columns: **ID**, never changes. **Feature**, as worded in the backlog. **Status** and **Phase**, see "How to use this file". **Module**, one of the 16 modules (or the add-on it belongs to; `— (ForumKit)` for the rows that moved). **In the plugin today**, what 1.4.0 has, with evidence. **Upstream**, the backlog's status word (14 Dec 2026, not rechecked) and its tickets. **Notes**, what is missing, what BuddyPress or bbPress already does, and doubts.

BP = BuddyPress, bbP = bbPress. Links to tickets: `#1234` is BuddyPress Trac, `bbP #1234` is bbPress Trac.

### 1. Activity feed

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| ACT-01 | Member editing of published activity posts | Shipped | — | Activity | Edit Activity module: `includes/edit-activity/edit-activity.php`, members edit their posts and replies in place, with an "Edited" marker (and their photos, through hooks, with MediaKit); guide `editing-posts.md`, `edit-activity-settings.md`. Replaces the BuddyPress Edit Activity plugin and copies its settings. | PROPOSED [#8319](https://buddypress.trac.wordpress.org/ticket/8319) | BP lets admins edit in wp-admin only. Earlier versions of a post are not kept. |
| ACT-02 | Infinite scrolling with a load-more fallback | Shipped | 2 | Activity | Activity Feed module (`includes/feed/`, `assets/js/feed.js`, notes `docs/features/feed.md`, guide `feed.md`): when the pack's own **Load More** comes into view it is pressed for the member, in every stream (directory tabs, profiles, groups, the Wall's feeds, filtered views), in bp-legacy, Nouveau and Buddy Classic; after N automatic loads (setting, default 3) it waits for a click; new posts are announced in a polite live region, focus does not move; members can switch it off on Settings > Email. | PARTIAL | BP's activity stream has its own "Load More" button; build on it. The button stays as the fallback and for keyboard users. |
| ACT-03 | Automatic feed refresh improvements using native Heartbeat where appropriate | Shipped | 2 | Activity | Activity Feed module: where BuddyPress runs Heartbeat (the activity directory and group activity) an accessible, sticky **N new posts** bar replaces the pack's top-of-list link without moving the stream, announced to screen readers, with the count in the title while the tab is in the background (bp-legacy, Buddy Classic; Nouveau already did); Buddy Classic, whose script has no Heartbeat part, gets it from the module. On profiles, the Wall and the News Feed, where BuddyPress runs no Heartbeat, the module asks and answers itself with the page's own query (`includes/feed/feed-refresh.php`). Pressing the bar goes up to the new posts; a pinned post on top no longer spoils the count. Guide `feed.md`. | PARTIAL [#8954](https://buddypress.trac.wordpress.org/ticket/8954) | BP already checks for new activity through Heartbeat; only the refresh experience is ours. No bar on Top and Trending (not in order of date) nor on Favorites and Saved. Known limits: at most 20 posts per check; with Buddy Classic the bar stays in view only on profiles on a phone. What each pack did before: `docs/features/feed.md`. |
| ACT-04 | Personalized activity feed | Shipped | 2 | Activity | Activity Feed module: a **My Feed** tab on the activity directory in both packs (scope `communitykit_feed`: friends, followed members with Following on, the member's groups, own posts and mentions, without blocked or muted members; optionally the default tab) and an optional **Top** tab (scope `communitykit_feed_top`: the last 7 days ranked in SQL by replies, likes and age). The Wall's **News Feed** stays as it is (`includes/wall/`, guide `wall-and-news-feed.md`). | PARTIAL | Built from BuddyPress's own scope clauses in one indexed query. The News Feed and My Feed coexist (profile sub-tab vs directory tab); moving the News Feed onto the scope is left to the Wall. |
| ACT-05 | Friends-only and following-only feed filters | Shipped | 1 | Activity | The Wall's News Feed (friends and groups, and with Following on the members followed). BP's own "Friends" filter is core, not ours. Following adds the `following` activity scope: a Following tab on the activity directory and a Following sub-tab of the member's own activity (`includes/following/following-activity.php`). | PARTIAL [#7133](https://buddypress.trac.wordpress.org/ticket/7133) | The following-only feed is the Following module's (`FOL-01`); with it off, the friends-only part is what remains. |
| ACT-06 | Configurable automated activity announcements (new members, avatar changes, profile changes, etc.) | Shipped | 2 | Activity | Activity Announcements module (experimental, off by default): `includes/activity-types/`, a settings table of every registered activity type (read at render time, so bbPress's and other plugins' types too) with a switch each, all on by default. A switched-off type is not recorded (refused on `bp_activity_before_save`) and its existing entries are hidden from every stream, the Wall and the "Show:" filter, not deleted. Updates and comments are always published (`communitykit_activity_types_protected` for other modules' member content). Guide `activity-announcements.md`, notes `docs/features/activity-types.md`. | PARTIAL [#9305](https://buddypress.trac.wordpress.org/ticket/9305) | BP can filter activity types on display; choosing which events are published is the work. Grouping repeated events into one entry ("5 new members joined") is not built: a possible later row. |
| ACT-07 | Pinned activity posts | Shipped | 1 | Activity | Pinned Posts module (experimental, off by default): `includes/pinned-posts/`, moderators pin public posts to the top of the site activity stream ("All Members"; 1 to 5, setting), members pin one of their own posts to the top of their profile; a visible "Pinned" label, page 1 only, never repeated by Load More or Load newest, never shown to someone who could not see the post; unpinned on spam and deletion. Guide `pinned-posts.md`, notes `docs/features/pinned-posts.md`. | UNVERIFIED | Stored as a multi-valued `pin` content relation (`FND-02`), value `site` or `profile`. Group pinning is `GRP-02` (a third value, `group`; see the notes). |
| ACT-08 | Private activity bookmarks / saved posts (extend native Favorites where appropriate) | Shipped | 1 | Bookmarks | Bookmarks module (experimental, off by default): `includes/bookmarks/`, a Save / Saved button on every post a member can see and a private **Activity > Saved** sub-tab on their own profile (newest saved first, Load More, posts they can no longer see drop out). Guide `bookmarks.md`, notes `docs/features/bookmarks.md`. | PARTIAL | Favorites are likes in this plugin, so bookmarks have their own `bookmark` content relation (`FND-02`), not favorites. Not built: named collections, saving replies, topics or photos. |
| ACT-09 | Activity sharing and reposting with attribution | Shipped | 2 | Activity | **In Pro.** Sharing module (experimental, off by default): `includes/sharing/`, a Share entry action with the count opening a dialog (own text, "Share to: My profile", who shared) and a no-JavaScript form; a share is an activity `communitykit_share` with `item_id` = the original, which is rendered live inside it as a card and checked for each viewer at display; the `share` notification (web on, email off); guide `sharing.md`, notes `docs/features/sharing.md`. | PROPOSED [#8319](https://buddypress.trac.wordpress.org/ticket/8319) | Respects the original's audience (`FND-03`): public posts only, never across a block, and a share never widens the audience ("This post is no longer available"). Not built: sharing into a group (needs a second storage shape), sharing to other sites. |
| ACT-10 | Trending posts, with configurable time window | Shipped | 2 | Activity | **In Pro.** Trending Posts module (experimental, off by default): `includes/trending/`, a Trending tab on the activity directory (both packs, also for visitors; a normal loop in rank order, Load More works) and a server-rendered "Trending posts" block. Public posts ranked by likes/reactions and comments made in the window (24 hours, 3, 7 or 30 days; default 7), with weights and a minimum score (honest empty state); site-wide ranking cached ten minutes; hidden members' posts left out per viewer. Guide `trending-posts.md`, notes `docs/features/trending.md`. | UNVERIFIED | Counts the relations layer's dated `like` rows (`FND-02`; every reaction is a favorite) and BuddyPress's dated comments. No classic widget (the plugin has none; block widget areas take the block). |

### 2. Following and social connections

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| FOL-01 | Follow and unfollow members independently of friendships | Shipped | 1 | Following | Following module (experimental, off by default): `includes/following/`, a Follow / Following button after the friendship button on profiles and in member lists, AJAX and a no-JavaScript link; `follow` member relations; blocks end and prevent follows; stands down while the BuddyPress Followers plugin is active (guide `following.md`, notes `docs/features/following.md`). | PROPOSED [#7133](https://buddypress.trac.wordpress.org/ticket/7133), [BuddyPress Followers](https://github.com/r-a-y/buddypress-followers) | Stored as `follow` member relations (`FND-02`). Stand-down done; importer not built (the decision is not confirmed): it would read the Followers plugin's table `{bp prefix}bp_follow` (`id`, `leader_id` = followed, `follower_id`, `follow_type` '' for members, `date_recorded`) and add `follow` relations in batches, skipping blocked pairs, then recount the user meta totals. |
| FOL-02 | Followers and following profile tabs | Shipped | 1 | Following | Following and Followers profile tabs (`includes/following/following-profile.php`): the theme's members loop, paginated, without members hidden from the viewer; ordered by Profile & Group Tabs; a setting keeps the lists for their member. | PROPOSED [#7133](https://buddypress.trac.wordpress.org/ticket/7133) | The tabs must take part in Profile & Group Tabs ordering. |
| FOL-03 | Follower and following counts | Shipped | 1 | Following | Counts in the tab labels and "N followers · N following" in the profile header, from totals stored in user meta (`communitykit_following_count()`). | PROPOSED [#7133](https://buddypress.trac.wordpress.org/ticket/7133) | |
| FOL-04 | Suggested connections based on permitted shared interests, mutual connections and group memberships | Not started | 3 | Discovery | Nothing. | PROPOSED | Must leave out blocked and hidden members (`FND-03`). |
| FOL-05 | Suggested groups | Not started | 3 | Discovery | Nothing. | PROPOSED | Overlaps `GRP-05`. |
| FOL-06 | Follower notifications | Shipped | 1 | Following | Event `follow` on the notifications service (`includes/following/following-notifications.php`): grouped web notification linking to the Followers tab, removed on unfollow, read on the tab; email on by default with a choice on Settings > Email. | PARTIAL [#7133](https://buddypress.trac.wordpress.org/ticket/7133) | Same work as `NTF-04`; ship together, on the notifications service (`FND-04`). |

### 3. Reactions and engagement

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| REA-01 | Multiple emoji reaction types on activity posts (extend existing Likes) | Shipped | 1 | Reactions | The Reactions module (`includes/reactions/`, experimental, off by default): 👍 ❤️ 😂 😮 😢 😡 on posts. The Like/Favorite button (the pack's, the Wall's or Buddy Classic's) still likes with one click; a disclosure button beside it (also hover, long press, keyboard) opens the picker and shows the member's reaction. Guide `reactions.md`. | PROPOSED | Every reaction is a BP favorite; the kind is a `reaction` content relation. Not in the photo viewer (its heart stays a like). |
| REA-02 | Emoji reactions on activity comments | Shipped | 1 | Reactions | Replies get their own Like button, the picker and a compact summary (interface layer, `where` comment); My Likes / My Favorites keep listing and counting posts only. | UNVERIFIED | |
| REA-03 | Reaction counts and member lists | Shipped | 1 | Reactions | A summary under each post (top emoji, "You and 2 others") replaces the Wall's line (filter `communitykit_wall_likes_html`) or prints on its own; it opens a dialog listing who reacted, per type, 20 a page. | UNVERIFIED | Members hidden from the viewer (block, mute) are neither listed nor counted: the total is what the viewer could list. |
| REA-04 | Administrator-configurable reaction types | Shipped | 1 | Reactions | The Reactions tab: which types are offered, their order and labels (option `communitykit_reactions_types`); Like cannot be removed; a type switched off still shows where it was used. | UNVERIFIED | |
| REA-05 | Reaction notifications | Shipped | 1 | Reactions | Event `reaction` of the notifications service: "Bob reacted 😂 to your post", grouped "Bob, Carol and 3 others reacted to your post"; removed with the reaction or the item; web on, email off by default (Settings > Email). | PARTIAL | Same work as `NTF-03`. |
| REA-06 | Compatibility with existing Likes and activity Favorites data | Shipped | 1 | Reactions | Reactions are BP favorites plus a `reaction` relation row; a favorite without a row is a like, so existing likes need no migration; a favorite removed anywhere takes its row; `communitykit_reactions_in_sync()` checks both ways. Switching the module off leaves plain likes. | PARTIAL | |

### 4. Post composer and rich content

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| CMP-01 | Rich-text activity composer using supported WordPress/BuddyPress editor APIs | Shipped | 2 | Composer | **In Pro.** Rich Text Editor module (experimental, off by default): `includes/rich-text/`, the "Quiet box": the post box looks as before and a strip of eight format buttons (bold, italic, strikethrough, code, link, bulleted and numbered list, quote) appears at a selection, with shortcuts, typing `-`, `1.` or `>`, a link line, a hint and a help panel, in the post form, reply forms and Edit Activity's edit box, and as a bar above the keyboard on phones; while it is on, the post form's tools sit on the greeting's line in bp-legacy and Buddy Classic and on one line under the text in Nouveau (setting "Tidy tools layout"); the hint line and the formatting help have a switch each ("Hint under the post form", "Formatting help button"). Tested in the three setups (Buddy Classic, bp-legacy and Nouveau with a default theme). Guide `rich-text-editor.md`, notes `docs/features/rich-text.md`. | PROTOTYPE [#8319](https://buddypress.trac.wordpress.org/ticket/8319), [feature plugin](https://github.com/buddypress/bp-activity-block-editor) | Our own small editor, no library (owner, 16 Dec 2026, see "Decisions"). The plain textarea stays in the form and holds the stored form: HTML within BuddyPress's allowed activity tags (`bp_activity_filter_kses()` unchanged), so posts stay formatted with the module off. Not built: underline, headings, colours, nested lists, pictures in the text, a bundled editor library; tested in Chromium only. #8319 stays on the watchlist. |
| CMP-02 | Emoji picker for posts and comments | Shipped | 1 | Composer | Module Emoji Picker (`emoji`, experimental, off by default): `includes/emoji/`, `assets/js/emoji.js`, `assets/js/emoji-data.js`; a composer tool in the post form and a button in reply forms and Edit Activity's edit box; user guide `docs/user-guide/emoji-picker.md`, notes `docs/features/emoji.md`. | UNVERIFIED | 600 plain Unicode emoji, categories, search, recently used (per browser), keyboard grid. Hidden with a note when the database is not utf8mb4. No skin tones or flags yet. |
| CMP-03 | Improved member mention autocomplete where native support is insufficient | Shipped | 1 | Composer | Module Mentions (`mentions`, experimental, off by default): `includes/mentions/`, AJAX `communitykit_mentions`, `assets/js/mentions.js` (a combobox/listbox of its own in the post form, reply forms and Edit Activity's edit box; At.js stays elsewhere); user guide `docs/user-guide/mentions.md`, notes `docs/features/mentions.md`. Native, sufficient: where the list appears, keyboard, what is shown, notifications (with Block and Mute). | PARTIAL [#9289](https://buddypress.trac.wordpress.org/ticket/9289) | Fixed: whom (friends, followed, the group's members, then others, or friends only), accent-insensitive matching on any word of the name, screen readers. Left: group and role mentions (possible later rows). Mentions in bbPress forms are ForumKit's now (`BBP-02`, moved on 16 December 2026), which plans to ask this module for its suggestions when both are active. |
| CMP-04 | Hashtags with clickable, searchable hashtag feeds | Shipped | 1 | Hashtags | **In Pro.** Module Hashtags (`hashtags`, experimental, off by default): `includes/hashtags/`, table `{prefix}communitykit_hashtags`; links at display time, feed at `/<activity root>/hashtag/<tag>/` on BuddyPress's directory query; the hashtags of older posts, added when the site owner asks (the Hashtags tab or `wp communitykit index-hashtags`); a search for one `#tag` opens its feed; suggestions while typing `#` (setting "Suggest hashtags"); user guide `docs/user-guide/hashtags.md`, notes `docs/features/hashtags.md`. | PROPOSED | Not built: trending hashtags, a hashtag's feed inside one group (both possible later rows). |
| CMP-05 | GIF picker integration with an optional provider | Shipped | 2 | Composer | **In Pro.** GIF Picker module (experimental, off by default, and off until the site owner enters their own GIPHY API key): `includes/gifs/`, an "Add a GIF" composer tool with search, trending and a keyboard-usable grid; searches go through the site (cached, per-member limit, content rating G by default); the chosen GIF is looked up again by id on save and stored in activity meta `communitykit_gif`, shown from GIPHY's CDN with its attribution and a still frame under reduced motion; provider behind `CommunityKit_Gif_Provider`; privacy note and suggested policy text (guide `gifs.md`, notes `docs/features/gifs.md`). | UNVERIFIED | Not in reply forms (no reply toolbar in the interface layer yet); a GIF needs text with it. GIPHY's v1 API used as documented; its current docs and terms could not be fetched from the build environment: recheck before leaving Experimental. |
| CMP-06 | URL preview cards with safe, bounded server-side retrieval | Shipped | 2 | Composer | Link Previews module (experimental, off by default): `includes/link-previews/`, a card (title, description, site, picture) for the first non-oEmbed link of a post, shown while writing (composer tool, "Remove preview"; its box opens at once with a loading sign while the site fetches the page) and stored on save in activity meta `communitykit_link_preview`; the author removes it later; pictures copied to `uploads/communitykit/link-previews` (or shown with no referrer, or none) and deleted with the last post; a deny list (guide `link-previews.md`, notes `docs/features/link-previews.md`). | PROPOSED [#9209](https://buddypress.trac.wordpress.org/ticket/9209) | SSRF limits: http/https on standard ports, no credentials, no disguised IPs, every DNS address public (v4 and v6), the connection pinned to the checked address, redirects checked again (3), 5 s, 512 KB / 2 MB, content types; per-URL cache, negative cache, per-member limit. |
| CMP-07 | Rich video embeds using supported WordPress oEmbed providers | Shipped | 2 | Composer | BP embeds oEmbed URLs (on their own line) in posts and replies in both packs (tested), renders Wall posts and Edit Activity's updated entry through the same filters (read in the code, not tested), and lazy-loads them. The one gap, fixed in the Link Previews module: players kept the provider's fixed size (500 by 281), overflowing phones; they now get a responsive box of their ratio (`docs/features/link-previews.md`, "CMP-07"). | PARTIAL [#8319](https://buddypress.trac.wordpress.org/ticket/8319) | Not changed: BP also runs oEmbed discovery on any URL at first display (its behaviour, through `wp_safe_remote_get()`). |
| CMP-08 | Activity polls with voting, results and configurable closing dates | Shipped | 2 | Polls | **In Pro.** Module Polls (`includes/polls/`, experimental, off by default): an "Add a poll" composer tool (2 to 10 options, one or several choices, closing presets or a day, results before or after voting), voting without a reload and without JavaScript (Legacy), bars with counts and percentages, "Close poll", options editable with Edit Activity until the first vote (`docs/features/polls.md`, `polls.md`). | UNVERIFIED | Votes are `vote` content relations (`FND-02`); the poll is activity meta `communitykit_poll`. Not built: the optional "your poll closed" notification, polls in replies and bbPress. |

### 5. Photos, video and attachments

**These rows moved to MediaKit on 19 December 2026** (`totallywp/mediakit-for-buddypress`, the owner's decision; see "Decisions"). Photos and albums are out of CommunityKit since 2.0.0. MediaKit carries the rows under the same IDs and plans them in its own roadmap; here they keep their place, ID and feature text. `MED-14` is BuddyChat's. What CommunityKit still does about photos is in `docs/features/photos-elsewhere.md`.

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| MED-01 | Multiple images per activity post | Moved | Moved | — (MediaKit) | Nothing since 2.0.0. Until 1.6.0: several photos per post and reply. | ARCHIVED [BP Attachments](https://github.com/buddypress/bp-attachments) | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-02 | Drag-and-drop media uploads | Moved | Moved | — (MediaKit) | Nothing since 2.0.0. Until 1.6.0: files dropped on the post form or a reply form. | UNVERIFIED | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-03 | Improved upload progress indicators | Moved | Moved | — (MediaKit) | Nothing since 2.0.0. Until 1.6.0: a progress bar on each thumbnail. | PROPOSED [BP Attachments](https://github.com/buddypress/bp-attachments) | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-04 | Automatic image resizing and compression using WordPress media APIs | Moved | Moved | — (MediaKit) | Nothing since 2.0.0. Until 1.6.0: four picture sizes made by WordPress. | UNVERIFIED | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-05 | Video uploads and playback | Moved | Moved | — (MediaKit) | Nothing. | ARCHIVED [BP Attachments](https://github.com/buddypress/bp-attachments) | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-06 | Document attachments | Moved | Moved | — (MediaKit) | Nothing. | ARCHIVED [BP Attachments](https://github.com/buddypress/bp-attachments) | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-07 | Extend the existing PhotoSwipe viewer to handle multiple media items and galleries | Moved | Moved | — (MediaKit) | Nothing since 2.0.0. Until 1.6.0: the PhotoSwipe viewer for the photos of a post. | PARTIAL | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-08 | Extend existing member photo galleries with albums and organization | Moved | Moved | — (MediaKit) | Nothing since 2.0.0. Until 1.6.0: albums on profiles with a privacy of their own. | PARTIAL | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-09 | Group photo and media galleries | Moved | Moved | — (MediaKit) | Nothing since 2.0.0. Until 1.6.0: a Photos tab and albums in groups. | ARCHIVED [BP Attachments](https://github.com/buddypress/bp-attachments) | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-10 | Group document libraries | Moved | Moved | — (MediaKit) | Nothing. | ARCHIVED [BP Attachments](https://github.com/buddypress/bp-attachments) | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-11 | Image captions and alternative text | Moved | Moved | — (MediaKit) | Nothing. | UNVERIFIED | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-12 | Configurable upload types, size limits and member storage quotas | Moved | Moved | — (MediaKit) | Nothing since 2.0.0. Until 1.6.0: a limit of photos per post. | UNVERIFIED | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-13 | Permission-aware media delivery for private content, groups and messages | Moved | Moved | — (MediaKit) | Nothing since 2.0.0. Until 1.6.0: photo privacy on every page, not for the file itself. Post Audience and Block and Mute keep to the photos through MediaKit's filters (`includes/audience/audience-photos.php`). | UNVERIFIED [#9327](https://buddypress.trac.wordpress.org/ticket/9327) | Moved to MediaKit on 19 December 2026, under the same ID. |
| MED-14 | Private-message attachments (if not supplied by the messaging integration) | Not started | Later | — (BuddyChat) | Nothing. | ARCHIVED [BP Attachments](https://github.com/buddypress/bp-attachments) | Messaging is BuddyChat's (owner, 15 Dec 2026), which has file and image attachments in chats; nothing is planned here. |
| MED-15 | Forum topic and reply attachments | Moved | Moved | — (MediaKit) | Nothing since 2.0.0. Until 1.6.0: photos in bbPress topics and replies. | PROPOSED | Moved to MediaKit on 19 December 2026, under the same ID. ForumKit builds its own forum attachments for sites without BuddyPress. |

### 6. Privacy and personal controls

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| PRV-01 | Per-post audience selector: public, members, friends and only me, subject to site and group visibility rules | Shipped | 3 | Privacy | 1.6.0, module `audience` (Post Audience, experimental, off by default): `includes/audience/`, "Who can see it" beside "Post in" in the post form (Everyone, Logged-in members, My friends, Only me, Group members; what a group, a friend's Wall and a members-only site allow), the words after a post's time, the mention warning; the column `privacy` of BuddyPress's activity table with the rule in `includes/core/visibility/`, kept in every stream, page, feed, REST answer, notification, email, photo and other module. Guide `who-can-see-a-post.md`, notes `docs/features/audience.md`. | PLANNED [#9327](https://buddypress.trac.wordpress.org/ticket/9327) | Stored exactly as #9327 proposes (column `privacy`, `KEY privacy`), with `hide_sitewide = 1` on limited posts; if BuddyPress brings the property itself, the plugin stops writing it a second time. Cannot be closed: a photo file's own address, a copy already emailed. |
| PRV-02 | Independent profile and directory visibility controls beyond native members-only mode | Shipped | 3 | Privacy | 1.6.0, module `member_privacy` (Member Privacy, experimental, off by default): Settings > Privacy, "Who can open my profile?" (Everyone, Logged-in members, My friends: others see a closed profile with the name and picture) and "Show me in the members list and in search" (`includes/member-privacy/`). Guide `your-privacy-settings.md`, notes `docs/features/member-privacy.md`. | PARTIAL | BP 12 has members-only mode. The site owner chooses which questions members get. The count on somebody's Friends tab still counts friends who are not listed. |
| PRV-03 | Block members | Shipped | 1 | Privacy | Module `privacy` (Block and Mute, experimental, off by default): Block from profiles and the members directory, Settings > Blocked members, enforced at every point of the visibility list, emails, the REST API and bbPress included (`docs/features/privacy.md`). Guide `block-and-mute.md`. | UNVERIFIED | Ships in the same release as reporting (`MOD-01` to `MOD-08`). `block` member relations (`FND-02`), gates in `FND-03`. Integration test (222 checks, emails, REST and bbPress included) and `feature-privacy.spec.js`. Known limits: bbPress's stored counts and "last post by" names still include hidden members. |
| PRV-04 | Mute members and their activity | Shipped | 1 | Privacy | Same module: Mute/Unmute on profiles and the directory, Settings > Muted members, setting "Offer Mute"; hides the muted member's content one way, and stops emails and notifications about what they do. | UNVERIFIED | As `PRV-03`. A muted member's private message arrives, without its email. The optional "Mute <name>" under posts is not built. |
| PRV-05 | Configurable rules for who can send private messages | Shipped | 3 | Privacy | 1.6.0, Member Privacy: "Who can send me private messages?" (All members, My friends, Nobody), refused at the button, the compose form, Nouveau's composer, REST and any other code (`member-privacy-contact.php`). | UNVERIFIED | Conversations a member already has go on; site notices are not touched. |
| PRV-06 | Configurable rules for who can send friend requests | Shipped | 3 | Privacy | 1.6.0, Member Privacy: "Who can send me friend requests?" (All members, Friends of my friends, Nobody), refused at the button, AJAX, the no-JavaScript link, REST and any other code (`member-privacy-contact.php`). | UNVERIFIED | Related: the Wall already lets only friends (and admins) post on a member's Wall. |
| PRV-07 | Hide online status | Shipped | 3 | Privacy | 1.6.0, Member Privacy: "Show when I was last active": "Active …" is gone from the profile, lists and REST; the member is left out of Who's Online and Recently Active and comes last in a list ordered by last activity (`member-privacy-lists.php`). | UNVERIFIED | |
| PRV-08 | Role-based access to optional community functionality | Shipped | 3 | Privacy | **In Pro.** 1.7.0, module `feature_roles` (Who Can Use What, experimental, off by default): photos, polls, GIFs, sharing, following, bookmarks, pinning and editing for every member or only the roles the owner chooses (`includes/feature-roles/`, `communitykit_member_can_use()`). Guide `who-can-use-what.md`, notes `docs/features/feature-roles.md`. | PARTIAL | BP component switches and capabilities exist. Using is limited, never seeing or taking back; safety and privacy are for everyone. Tests: `test-feature-roles.php`, `feature-roles.spec.js`. |
| PRV-09 | Granular group-specific permissions beyond native group roles | Not started | 3 | Groups | Nothing. MediaKit has one narrow case: each group chooses "Who may create albums". | PARTIAL [#6095](https://buddypress.trac.wordpress.org/ticket/6095) |  |

Use upstream privacy infrastructure when available; the backlog's audit identified [#9327](https://buddypress.trac.wordpress.org/ticket/9327) as planned storage and query work, not a complete audience interface and authorization system. Do not duplicate its storage schema unnecessarily. Enforce access on the server, including feeds, direct URLs, REST, search, notifications and media.

### 7. Moderation and community safety

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| MOD-01 | Report activity posts | Shipped | 1 | Moderation | **In Pro.** Module `moderation` (experimental, off by default): Report entry action under posts, type `activity` (`includes/moderation/moderation-types.php`, `moderation-front.php`); user guide `moderation.md`. | UNVERIFIED | Phase 1 safety gate, with Block and Mute (`PRV-03`, `PRV-04`). Tests: `tests/integration/features/test-moderation.php`, `tests/e2e/specs/feature-moderation.spec.js`. |
| MOD-02 | Report activity comments | Shipped | 1 | Moderation | **In Pro.** Report under replies, type `activity_comment` (`includes/moderation/`). | UNVERIFIED | As `MOD-01`. |
| MOD-03 | Report member profiles | Shipped | 1 | Moderation | **In Pro.** Report in the member header (`bp_member_header_actions`, after Block/Mute), type `member` (`includes/moderation/moderation-front.php`). | UNVERIFIED | As `MOD-01`. |
| MOD-04 | Report groups | Shipped | 1 | Moderation | **In Pro.** Report in the group header (`bp_group_header_actions`), type `group`; hidden groups only for members (`includes/moderation/`). | UNVERIFIED | As `MOD-01`. |
| MOD-05 | Report forum topics and replies | Shipped | 1 | Moderation | **In Pro.** Report among bbPress's topic and reply links, types `forum_topic`, `forum_reply`, registered only with bbPress; queue uses bbPress's trash and spam (`includes/moderation/moderation-types.php`). | UNVERIFIED (bbP) | As `MOD-01`; needs bbPress only when on. Stays here: `BBP-12`, which overlapped with it, moved to ForumKit on 16 December 2026; ForumKit builds its own forum reporting for sites without BuddyPress and stands down where this plugin's Moderation module does the job (owner, 16 December 2026). |
| MOD-06 | Configurable reporting reasons | Shipped | 1 | Moderation | **In Pro.** Setting `moderation_reasons` on the module's tab: seven translatable defaults, labels editable with stable keys (`communitykit_moderation_reasons()`, `includes/moderation/moderation-functions.php`). | UNVERIFIED |  |
| MOD-07 | Central moderation queue across supported components | Shipped | 1 | Moderation | **In Pro.** Settings > Moderation with an open-reports bubble: `WP_List_Table` grouped by thing, status/type filters, search by author, bulk dismiss/resolve, detail view, native actions recorded on the reports (`includes/moderation/moderation-admin.php`); reportable-type registry for other modules. | PARTIAL | BP's activity admin screen marks spam and deletes; reports need somewhere to go, so the queue ships with them. Since 1.7.0 the page has views: Reports, Waiting for approval, Members, Log. Not built: hiding a reported thing until it is reviewed. |
| MOD-08 | Community moderator capabilities extending native roles | Shipped | 1 | Moderation | **In Pro.** Capability `communitykit_moderate` (mapped through `user_has_cap`, never stored): `bp_moderate` always, plus the roles in setting `moderation_roles`; they dismiss/resolve and get native actions only where BuddyPress/bbPress allow them. | PARTIAL | Someone other than an admin must be able to work the queue. |
| MOD-09 | Member warnings | Shipped | 3 | Moderation | **In Pro.** 1.7.0, module `moderation` (experimental, off by default), switch "Moderators can warn members": Warn… on a member's record and on a report, the notice until "I understand", a notification and an email (`includes/core/safety/`, `includes/moderation/moderation-forms.php`). Guide `moderation.md`, `warnings-and-suspensions.md`, notes `docs/features/moderation.md`. | PARTIAL | BP has group bans and member spam marking. Tests: `test-safety.php`, `test-safety-tell.php`, `test-moderation-forms.php`, `feature-moderation-forms.spec.js`, `feature-safety-notices.spec.js`. |
| MOD-10 | Temporary member suspensions | Shipped | 3 | Moderation | **In Pro.** 1.7.0, same module, switch "Members can be suspended": for a number of days, until a date or until lifted; a suspended member reads but takes part in nothing (`includes/core/safety/gate*.php`), and the suspension keeps running with the module off. Guide as `MOD-09`. | PARTIAL | No job queue was needed: it ends by itself at the first read after its end. Cannot be closed: what another plugin writes with queries of its own. Tests: `test-safety-gate.php`, `feature-suspension.spec.js`. |
| MOD-11 | Content approval workflows | Shipped | 3 | Moderation | **In Pro.** 1.7.0, module `posting_rules` (Posting Rules, experimental, off by default): posts and replies wait for a moderator (of new members, roles, everyone, members put on approval, or Comment Moderation's words), seen by the author and moderators only; approving and refusing on the site and under Settings > Moderation > Waiting for approval (`includes/posting-rules/approval*.php`). Guide and notes `posting-rules.md`. | UNVERIFIED | Needs Reporting and Moderation. Not for forum posts and blog comments, which bbPress and WordPress can hold themselves. Tests: `test-approval.php`, `test-approval-ui.php`, `feature-approval.spec.js`, `feature-approval-ui.spec.js`. |
| MOD-12 | New-member posting restrictions | Shipped | 3 | Moderation | **In Pro.** 1.7.0, Posting Rules, "Limits for new members": no links, photos and GIFs, mentions, messages to strangers or new groups, and fewer friend requests, in the first days; Trust now ends it for one member (`includes/posting-rules/posting-rules-*.php`). | UNVERIFIED | Who registered before the switch is never new. Tests: `test-posting-rules.php`, `feature-posting-rules.spec.js`. |
| MOD-13 | Configurable interaction and posting rate limits | Shipped | 3 | Moderation | **In Pro.** 1.7.0, Posting Rules, "Limits on fast posting": posts, replies, friend requests, private messages and group invitations per minute, hour or day. Reports have their own limit, and so do the uploads of MediaKit. | PARTIAL | Two requests in the same instant can both pass. Tests as `MOD-12`. |
| MOD-14 | Moderation audit logs | Shipped | 3 | Moderation | **In Pro.** 1.7.0, Settings > Moderation > Log: what moderators did, what a rule held and suspensions that ended, with filters and CSV, kept for 12 or 24 months or forever (table `communitykit_moderation_log`, `includes/core/safety/log.php`, `includes/moderation/moderation-log-view.php`); each member's record shows theirs. | UNVERIFIED | Posts that a limit refused are not in it. Tests: `test-safety.php`, `test-moderation-page.php`, `feature-moderation-page.spec.js`. |

Reuse native spam management, bans and membership approval. Do not replace the core registration approval system.

### 8. Notifications and digests

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| NTF-01 | Unified BuddyPress and bbPress notification experience using native notification storage | Not started | 3 | Notifications | Nothing unified. The plugin's modules send their notifications through the service (`FND-04`), and the Wall rewrites the text of BP's @mention notifications with the Wall on (`includes/wall/wall-functions.php`). | PARTIAL | The notifications service (`FND-04`) is the base. |
| NTF-02 | Live unread notification counters where not already supplied | Not started | 3 | Notifications | Nothing. | PARTIAL [#6179](https://buddypress.trac.wordpress.org/ticket/6179) | BP's Toolbar shows the count. |
| NTF-03 | Activity and comment reaction notifications | Shipped | 1 | Notifications | The `reaction` notification of the Reactions module (see `REA-05`), also for a plain like made while the module is on. | PARTIAL [#7133](https://buddypress.trac.wordpress.org/ticket/7133) | Same work as `REA-05`. |
| NTF-04 | Follower notifications | Shipped | 1 | Notifications | See `FOL-06` (the same event `follow`). | PARTIAL [#7133](https://buddypress.trac.wordpress.org/ticket/7133) | Same work as `FOL-06`. |
| NTF-05 | In-app notifications for bbPress topic and reply interactions, without duplicating subscription emails | Moved | Moved | — (ForumKit) | Nothing. | PARTIAL | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. The same work as `BBP-05`, which moved too; ForumKit plans to send these notifications through this plugin's notifications service when both are active. |
| NTF-06 | Forum mention notifications | Moved | Moved | — (ForumKit) | Nothing. | UNVERIFIED (bbP) | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. Goes with `BBP-02`. |
| NTF-07 | Granular in-app, email and push notification preferences | Shipped | 2 | Notifications | Notification Preferences module (`includes/notifications/`, guide `notification-preferences.md`): Settings > Notifications per member, a row per event of the active modules and per BuddyPress type, "On this site" and "Email" columns, a pause per channel; site defaults and locks on the module's tab; BuddyPress types vetoed before they are stored. | PROPOSED [#6712](https://buddypress.trac.wordpress.org/ticket/6712) | Push is `NTF-09`. BuddyPress's own emails stay on Settings > Email. |
| NTF-08 | Grouped notifications for repeated interactions | Shipped | 2 | Notifications | The service groups `group` events in the Toolbar ("A, B and 3 others"); with Notification Preferences on, the unread Notifications screen shows one line per grouped event too. Every merged event checked (`docs/features/notifications.md`). | UNVERIFIED | Email grouping (several emails as one) needs a queue: not built. |
| NTF-09 | Browser push notifications | Not started | Later | Notifications | Nothing. | UNVERIFIED | Goes with the PWA add-on (`PWA-04`). |
| NTF-10 | Daily and weekly community email digests | Not started | 3 | Notifications | Nothing. | UNVERIFIED | Proposed: needs a job queue first (see "Decisions"). |
| NTF-11 | Group-specific announcements and notification delivery | Not started | 3 | Groups | Nothing. | PARTIAL [#9098](https://buddypress.trac.wordpress.org/ticket/9098) | Goes with `GRP-02`. |
| NTF-12 | Group email digests | Not started | 3 | Notifications | Nothing. | UNVERIFIED | Needs `NTF-10`. |
| NTF-13 | Forum email digests | Moved | Moved | — (ForumKit) | Nothing. | PARTIAL | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. The same work as `BBP-13`, which moved too. bbPress sends immediate subscription emails. With this plugin active the digest choice is planned to show on the Settings > Notifications screen, and a community digest here (`NTF-10`) would take its forum part from ForumKit. |
| NTF-14 | Quiet hours and do-not-disturb settings | Not started | 3 | Notifications | Nothing. | UNVERIFIED | Needs the job queue of `NTF-10`. |

### 9. Member profiles and discovery

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| PRO-01 | Unified community search across permitted members, groups, activity and forums | Not started | 3 | Discovery | Nothing. | UNVERIFIED | Must apply visibility, blocks and forum access (`FND-03`). |
| PRO-02 | Enhanced activity search and filtering | Not started | 3 | Discovery | Nothing. | PARTIAL | BP has activity search. |
| PRO-03 | Advanced member directory filters using native member types and profile data | Not started | 3 | Discovery | Nothing. | PARTIAL [#8618](https://buddypress.trac.wordpress.org/ticket/8618) | |
| PRO-04 | Member verification badges (manual administrator verification) | Not started | 3 | Profiles | Nothing. | UNVERIFIED | |
| PRO-05 | Profile completion indicator | Not started | 3 | Profiles | Nothing. | UNVERIFIED | |
| PRO-06 | Featured members | Not started | 3 | Discovery | Nothing. | UNVERIFIED | |
| PRO-07 | Administrator controls for visibility and ordering of profile tabs | Partial | 3 | Profiles | Profile & Group Tabs: the order of profile tabs and sub-tabs, the default profile tab and the Toolbar menu in the same order (`includes/tabs/tabs-functions.php`; guide `profile-and-group-tabs.md`). Replaces the BuddyPress Reorder Tabs plugin and copies its settings. | PARTIAL | Ordering is shipped; missing: hiding tabs. |
| PRO-08 | Online/recently active member filters with privacy controls | Not started | 3 | Discovery | Nothing. | PARTIAL | BP has "Who's Online" and recently active members. Needs `PRV-07` (shipped in 1.6.0). |
| PRO-09 | Additional profile field types not already supported by xProfile or an integration | Not started | 3 | Profiles | Nothing. | PARTIAL [#8618](https://buddypress.trac.wordpress.org/ticket/8618) | |

### 10. Groups

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| GRP-01 | Group category filters using existing group types where suitable | Not started | 3 | Groups | Nothing. | PROPOSED [#4017](https://buddypress.trac.wordpress.org/ticket/4017) | BP has group types; use them. |
| GRP-02 | Group announcements and pinned group activity | Not started | 3 | Groups | Nothing. | PARTIAL [#9098](https://buddypress.trac.wordpress.org/ticket/9098) | Pinning builds on `ACT-07`; delivery is `NTF-11`. |
| GRP-03 | Group rules | Not started | 3 | Groups | Nothing. | UNVERIFIED | |
| GRP-04 | Group welcome messages for new members | Not started | 3 | Onboarding | Nothing. | UNVERIFIED | |
| GRP-05 | Featured groups and discovery recommendations | Not started | 3 | Discovery | Nothing. | PROPOSED | Overlaps `FOL-05`. |
| GRP-06 | Configurable group tab visibility and ordering | Partial | 3 | Groups | Profile & Group Tabs: the order of group tabs and the default group tab (`includes/tabs/tabs-functions.php`; guide `profile-and-group-tabs.md`). | PARTIAL | Ordering is shipped; missing: hiding tabs. |
| GRP-07 | Group events integration | Add-on | Add-on | — (Events add-on) | Nothing. | INTEGRATION | With section 14. |
| GRP-08 | Group-specific media galleries and document libraries (shared Media module) | Moved | Moved | — (MediaKit) | Nothing since 2.0.0. Until 1.6.0: photos and albums in groups. | ARCHIVED [BP Attachments](https://github.com/buddypress/bp-attachments) | Moved to MediaKit on 19 December 2026, under the same ID. Same as `MED-09` and `MED-10`. |

### 11. bbPress enhancements

All bbPress-specific features should be optional and require bbPress only when enabled.

**These rows moved to ForumKit on 16 December 2026.** The owner decided that the bbPress enhancements become a plugin of their own, ForumKit (`totallywp/forumkit-for-bbpress`), which needs only WordPress and bbPress and does not require BuddyPress or CommunityKit. It carries `BBP-01` to `BBP-13` (and `NTF-05`, `NTF-06` and `NTF-13` from section 8; `NTF-05` and `NTF-13` are the same work as `BBP-05` and `BBP-13` and followed the same day) under the same IDs and plans them in its own roadmap; here they keep their place, ID and feature text, with the status and phase `Moved`. What stays in CommunityKit: reporting forum topics and replies (Moderation module, row `MOD-05`). Photos in topics and replies (row `MED-15`) are MediaKit's since 2.0.0. For sites without BuddyPress, ForumKit builds its own forum attachments and reporting and stands down where these two do the job (owner, 16 December 2026). "In the plugin today" below still says what CommunityKit has.

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| BBP-01 | Enhanced topic and reply editor with media and emoji support, extending the existing editor | Moved | Moved | — (ForumKit) | Nothing since 2.0.0: the photo uploader in bbPress's forms is MediaKit's. | PARTIAL | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. Photos in forums are MediaKit's (`MED-15`); emoji is ForumKit's to build; ForumKit builds its own forum attachments for sites without BuddyPress and stands down where those forum photos do the job (owner, 16 December 2026). |
| BBP-02 | Member mentions in topics and replies | Moved | Moved | — (ForumKit) | Nothing. | UNVERIFIED (bbP) | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. What bbPress's own BuddyPress integration already links and notifies is checked in ForumKit's roadmap. |
| BBP-03 | Emoji reactions on topics and replies (shared Reactions module) | Moved | Moved | — (ForumKit) | Nothing. | PROPOSED | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. Before the move it needed `REA-01`; ForumKit plans reactions of its own that use this plugin's reaction types when both are active. |
| BBP-04 | Forum media attachments (shared Media module) | Moved | Moved | — (ForumKit) | Nothing since 2.0.0: photos in topics and replies are MediaKit's. | PROPOSED | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. The forum photos are MediaKit's, as `MED-15`. |
| BBP-05 | Unified in-app forum notifications (shared Notifications module) | Moved | Moved | — (ForumKit) | Nothing. | PARTIAL | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. Was the same as `NTF-05`, which moved to ForumKit too. |
| BBP-06 | Advanced forum search and filters | Moved | Moved | — (ForumKit) | Nothing. | PARTIAL | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. bbPress has search. |
| BBP-07 | Question-and-answer forum mode | Moved | Moved | — (ForumKit) | Nothing. | UNVERIFIED (bbP) | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. |
| BBP-08 | Accepted answers | Moved | Moved | — (ForumKit) | Nothing. | UNVERIFIED (bbP) | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. |
| BBP-09 | Solved/unsolved topic indicators | Moved | Moved | — (ForumKit) | Nothing. | UNVERIFIED (bbP) | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. |
| BBP-10 | Topic content previews | Moved | Moved | — (ForumKit) | Nothing. | PROPOSED | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. |
| BBP-11 | Automatic topic and reply draft saving | Moved | Moved | — (ForumKit) | Nothing. | UNVERIFIED (bbP) | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. |
| BBP-12 | Forum reporting and moderation (shared Moderation module) | Moved | Moved | — (ForumKit) | Nothing. | PARTIAL [bbP #1988](https://bbpress.trac.wordpress.org/ticket/1988), [bbP #3349](https://bbpress.trac.wordpress.org/ticket/3349) | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. Reporting itself is `MOD-05` (phase 1), which stays here; this row is the forum side of moderation beyond it. |
| BBP-13 | Forum email digests (shared Notifications module) | Moved | Moved | — (ForumKit) | Nothing. | PARTIAL | Moved to ForumKit (`totallywp/forumkit-for-bbpress`) on 16 December 2026, under the same ID. Was the same as `NTF-13`, which moved to ForumKit too. |

### 12. Registration and member onboarding

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| ONB-01 | Configurable login and logout redirects | Not started | 3 | Onboarding | Nothing. | UNVERIFIED | |
| ONB-02 | Conditional registration fields and member-type-specific registration using native xProfile | Not started | 3 | Onboarding | Nothing. | PARTIAL [#8618](https://buddypress.trac.wordpress.org/ticket/8618) | |
| ONB-03 | Customizable welcome emails using the native email system where possible | Not started | 3 | Onboarding | Nothing. | UNVERIFIED | |
| ONB-04 | New-member onboarding checklist | Not started | 3 | Onboarding | Nothing. | UNVERIFIED | Overlaps `PRO-05`. |
| ONB-05 | Automatic enrollment in selected groups, respecting permissions | Not started | 3 | Onboarding | Nothing. | UNVERIFIED | |
| ONB-06 | Social login integration | Add-on | Add-on | — (third-party integration) | Nothing. | INTEGRATION | Authentication providers stay third-party ("Keep out of CommunityKit"). |
| ONB-07 | Branded frontend authentication integration (reuse WordPress authentication; theme owns layout) | Not started | Later | Onboarding | Nothing. | PARTIAL | The layout belongs to the theme; what is left for the plugin is small. Evaluate after phase 3. |

### 13. Gamification

Proposed as a separate add-on (see "Decisions"). Start with simple badges and integrations; do not build a parallel general-purpose points engine unless existing providers demonstrably fail the requirements.

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| GAM-01 | Simple administrator-awarded member badges and achievements | Add-on | Add-on | — (Gamification add-on) | Nothing. | UNVERIFIED | Verification badges (`PRO-04`) are in the core plugin; achievement badges are not. |
| GAM-02 | Participation streaks | Add-on | Add-on | — (Gamification add-on) | Nothing. | UNVERIFIED | |
| GAM-03 | Community leaderboards with configurable scoring and opt-out controls | Add-on | Add-on | — (Gamification add-on) | Nothing. | UNVERIFIED | |
| GAM-04 | Display member points and ranks from a supported gamification provider | Add-on | Add-on | — (Gamification add-on) | Nothing. | INTEGRATION [GamiPress](https://wordpress.org/plugins/gamipress/), [myCRED](https://wordpress.org/plugins/mycred/) | |
| GAM-05 | GamiPress integration | Add-on | Add-on | — (Gamification add-on) | Nothing. | INTEGRATION [GamiPress](https://wordpress.org/plugins/gamipress/) | |
| GAM-06 | myCRED integration | Add-on | Add-on | — (Gamification add-on) | Nothing. | INTEGRATION [myCRED](https://wordpress.org/plugins/mycred/) | |

### 14. Events

Integration-first; use an existing event provider for event records, ticketing and recurrence. Proposed as a separate add-on.

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| EVT-01 | Community event calendar integration | Add-on | Add-on | — (Events add-on) | Nothing. | INTEGRATION | |
| EVT-02 | Group-specific events and event discovery | Add-on | Add-on | — (Events add-on) | Nothing. | INTEGRATION | Overlaps `GRP-07`. |
| EVT-03 | RSVP and attendee information integration | Add-on | Add-on | — (Events add-on) | Nothing. | INTEGRATION | |
| EVT-04 | Event reminders through community notifications | Add-on | Add-on | — (Events add-on) | Nothing. | INTEGRATION | Would register its events with the notifications service (`FND-04`). |
| EVT-05 | Recurring event support through the event provider | Add-on | Add-on | — (Events add-on) | Nothing. | INTEGRATION | |

### 15. Commerce and memberships

Integration-first; the payment, billing and membership providers remain authoritative. Proposed as a separate add-on.

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| COM-01 | WooCommerce My Account integration with BuddyPress profiles | Add-on | Add-on | — (Commerce add-on) | Nothing. | PROPOSED | |
| COM-02 | WooCommerce Subscriptions membership-status integration | Add-on | Add-on | — (Commerce add-on) | Nothing. | INTEGRATION | |
| COM-03 | Membership-level access rules through existing membership plugins | Add-on | Add-on | — (Commerce add-on) | Nothing. | INTEGRATION | |
| COM-04 | Paid group access tied to verified active memberships | Add-on | Add-on | — (Commerce add-on) | Nothing. | INTEGRATION | |
| COM-05 | Premium member badges linked to membership status | Add-on | Add-on | — (Commerce add-on) | Nothing. | INTEGRATION | |
| COM-06 | Paid content access integration | Add-on | Add-on | — (Commerce add-on) | Nothing. | INTEGRATION | |
| COM-07 | Clearly labelled community advertising placements | Add-on | Add-on | — (Commerce add-on) | Nothing. | INTEGRATION | |
| COM-08 | LearnDash community and group integration | Add-on | Add-on | — (Commerce add-on) | Nothing. | INTEGRATION | |
| COM-09 | LifterLMS community and group integration | Add-on | Add-on | — (Commerce add-on) | Nothing. | INTEGRATION | |

### 16. Setup and community administration

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| ADM-01 | CommunityKit module settings and individual feature toggles | Shipped | — | Administration | Settings > CommunityKit: a switch per module on the General tab, a tab per module with its settings, and a status card that says what a module needs when it cannot run (`includes/class-communitykit-settings.php`, `communitykit_is_module_active()`; guide `settings-overview.md`). | PARTIAL | For the five existing modules. The module registry (`FND-01`) makes every new module register its switch and tab the same way. |
| ADM-02 | Dependency-aware community setup wizard that configures native components and Extras modules | Not started | 3 | Administration | Nothing. | UNVERIFIED | |
| ADM-03 | Optional demo community content, with clear removal options | Not started | 3 | Administration | Nothing. | UNVERIFIED | |
| ADM-04 | Community health checks and diagnostic reports | Partial | 3 | Administration | The settings page names, per module, what it needs and is missing ("Needs the BuddyPress Friend Connections component. Until then it stays off."; guide `settings-overview.md`, `requirements.md`). | UNVERIFIED | Missing: a diagnostics report or Site Health tests. Counted as partial only for the requirement messages. |
| ADM-05 | Bulk management of Extras-specific settings and member actions | Not started | 3 | Administration | Nothing. `wp communitykit migrate` copies data; it does not manage settings or members. | PARTIAL | |
| ADM-06 | Export and import of CommunityKit configuration | Not started | 3 | Administration | Nothing. | UNVERIFIED | |
| ADM-07 | Export and import of Extras-owned data, interoperating with upstream portability tools | Partial | 3 | Administration | Personal data export and erasure for what the modules keep, in Tools > Export / Erase Personal Data (each module's `exporters` and `erasers`; guide `uninstalling-and-data.md`); photos, albums and tags are MediaKit's. Imports of the settings of BuddyPress Edit Activity and BuddyPress Reorder Tabs (`class-communitykit-old-plugins.php`). | IN PROGRESS [#1058](https://buddypress.trac.wordpress.org/ticket/1058), [prototype](https://github.com/vapvarun/bp-impex/) | Missing: a general export and import of the plugin's own data between sites. |
| ADM-08 | Scheduled administrator reports | Not started | 3 | Administration | Nothing. | UNVERIFIED | Needs the job queue of `NTF-10`. |
| ADM-09 | Community automation triggers for Extras events | Not started | 3 | Administration | Nothing beyond ordinary WordPress actions and filters (guide `customisation.md`). | UNVERIFIED | The proposed add-ons need a public event hook; it may have to come before phase 3. |

### 17. Community analytics

Proposed as a separate add-on. Use aggregated metrics by default and respect member privacy; avoid unnecessary tracking.

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| ANA-01 | Community growth dashboard | Add-on | Add-on | — (Analytics add-on) | Nothing. | UNVERIFIED | |
| ANA-02 | Member engagement analytics | Add-on | Add-on | — (Analytics add-on) | Nothing. | UNVERIFIED | |
| ANA-03 | Activity and reaction analytics | Add-on | Add-on | — (Analytics add-on) | Nothing. | UNVERIFIED | |
| ANA-04 | Member retention analytics | Add-on | Add-on | — (Analytics add-on) | Nothing. | UNVERIFIED | |
| ANA-05 | Group engagement analytics | Add-on | Add-on | — (Analytics add-on) | Nothing. | UNVERIFIED | |
| ANA-06 | Forum participation analytics | Add-on | Add-on | — (Analytics add-on) | Nothing. | UNVERIFIED | |

### 18. Mobile and PWA

A separate project, by the owner's decision of 15 December 2026: nothing of it is built in CommunityKit. The rows stay for reference.

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| PWA-01 | Installable community PWA | Add-on | Add-on | — (separate PWA project) | Nothing. | UNVERIFIED | |
| PWA-02 | Configurable application name and icons | Add-on | Add-on | — (separate PWA project) | Nothing. | UNVERIFIED | |
| PWA-03 | Standalone application mode | Add-on | Add-on | — (separate PWA project) | Nothing. | UNVERIFIED | |
| PWA-04 | Mobile push notification integration (reuse Notifications module) | Add-on | Add-on | — (separate PWA project) | Nothing. | UNVERIFIED | Goes with `NTF-09`. |
| PWA-05 | Deep links to community content | Add-on | Add-on | — (separate PWA project) | Nothing. | UNVERIFIED | |
| PWA-06 | Device sharing integration | Add-on | Add-on | — (separate PWA project) | Nothing. | UNVERIFIED | |
| PWA-07 | Offline post drafts | Add-on | Add-on | — (separate PWA project) | Nothing. | UNVERIFIED | |
| PWA-08 | Offline-safe application shell (do not cache private community content indiscriminately) | Add-on | Add-on | — (separate PWA project) | Nothing. | UNVERIFIED | |
| PWA-09 | Device camera integration for media uploads | Add-on | Add-on | — (separate PWA project) | Nothing. MediaKit's photo uploader uses the browser's file picker, which on phones also offers the camera. | UNVERIFIED | Not checked on a device in this pass. |

### 19. Messaging

Not built in CommunityKit, by the owner's decision of 15 December 2026: the separate plugin BuddyChat (`totallywp/buddychat`: one-to-one and group chats, rooms, attachments, reactions, typing, presence, read receipts, its own blocking, reporting and moderation) does this. The rows stay for reference. Worth a look later, as a possible new row: BuddyChat keeps its own blocks and reports, and CommunityKit now has Block and Mute (`PRV-03`, `PRV-04`) and a moderation queue (`MOD-07`); one place for each would be better for members and moderators.

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| MSG-01 | Modern conversation interface integration | Add-on | Add-on | — (BuddyChat) | Nothing. | PROPOSED | |
| MSG-02 | Near-real-time message delivery | Add-on | Add-on | — (BuddyChat) | Nothing. | UNVERIFIED | |
| MSG-03 | Continuous one-to-one conversation experience | Add-on | Add-on | — (BuddyChat) | Nothing. | PARTIAL | BP has private message threads. |
| MSG-04 | Group conversations and group chat integration | Add-on | Add-on | — (BuddyChat) | Nothing. | PARTIAL | BP threads can have several recipients. |
| MSG-05 | Message attachments | Add-on | Add-on | — (BuddyChat) | Nothing. | ARCHIVED [BP Attachments](https://github.com/buddypress/bp-attachments) | Overlaps `MED-14`. |
| MSG-06 | Unread counters and conversation search enhancements | Add-on | Add-on | — (BuddyChat) | Nothing. | PARTIAL [#9156](https://buddypress.trac.wordpress.org/ticket/9156) | |
| MSG-07 | Typing indicators | Add-on | Add-on | — (BuddyChat) | Nothing. | UNVERIFIED | |
| MSG-08 | Read receipts | Add-on | Add-on | — (BuddyChat) | Nothing. | UNVERIFIED | |
| MSG-09 | Privacy-aware online presence | Add-on | Add-on | — (BuddyChat) | Nothing. | PARTIAL | Shares the "hide online status" rule of `PRV-07`. |
| MSG-10 | Message reactions | Add-on | Add-on | — (BuddyChat) | Nothing. | UNVERIFIED | |
| MSG-11 | Mute and archive conversations | Add-on | Add-on | — (BuddyChat) | Nothing. | UNVERIFIED | |

### 20. Future extensions

From the 2028+ backlog: candidates for later add-ons or integrations, not essential launch scope. Evaluate each separately.

| ID | Feature | Status | Phase | Module | In the plugin today | Upstream | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| FUT-01 | Organization and business profiles, multiple administrators and directories | Add-on | Later | — | Nothing. | UNVERIFIED | |
| FUT-02 | Classifieds, service listings and member storefront integrations | Add-on | Later | — | Nothing. | INTEGRATION | |
| FUT-03 | S3-compatible media offloading, including Cloudflare R2 | Add-on | Later | — | Nothing. | INTEGRATION | MediaKit's since 2.0.0 (its roadmap has this row). Its photos are ordinary media library attachments, so a general offloading plugin may already cover them; untested. |
| FUT-04 | Video transcoding and media editing integrations | Add-on | Later | — | Nothing. | INTEGRATION | Needs `MED-05`. |
| FUT-05 | Voice messages, voice/video calls and advanced messaging transport integrations | Add-on | Later | — | Nothing. | INTEGRATION | |
| FUT-06 | Branded mobile application integration | Add-on | Later | — | Nothing. | INTEGRATION | |
| FUT-07 | ActivityPub integration where supported | Add-on | Later | — | Nothing. | INTEGRATION | |
| FUT-08 | Community automation workflows, triggers, conditions and actions | Add-on | Later | — | Nothing. | UNVERIFIED | Builds on `ADM-09`. |
| FUT-09 | AI-assisted moderation, semantic search and discussion summaries (opt-in) | Add-on | Later | — | Nothing. | UNVERIFIED | |
| FUT-10 | Migration from BuddyBoss, PeepSo and other platforms | Partial | Later | Administration | From BuddyBoss: the BuddyBoss 3.x theme's Wall data (`class-communitykit-migration.php`) and the settings of BuddyPress Edit Activity and BuddyPress Reorder Tabs (`class-communitykit-old-plugins.php`); guide `moving-from-buddyboss.md`, `wp-cli.md`. Photos and albums, of the theme and of BuddyBoss Media, are copied by MediaKit, and the theme's slides by Buddy Classic. | UNVERIFIED [#1058](https://buddypress.trac.wordpress.org/ticket/1058) | Missing: BuddyBoss Platform, PeepSo and other platforms. |
| FUT-11 | Creator subscriptions, tipping and premium content integrations | Add-on | Later | — | Nothing. | INTEGRATION | |
| FUT-12 | Developer webhooks and extension APIs | Partial | Later | Administration | WordPress actions and filters, template overrides and theme support (guide `customisation.md`). | PARTIAL [#9145](https://buddypress.trac.wordpress.org/ticket/9145) | Missing: webhooks and REST endpoints. Counted as partial only for the hooks. |
| FUT-13 | Enterprise SSO and advanced membership access integrations | Add-on | Later | — | Nothing. | INTEGRATION | |

## Keep out of CommunityKit

Core work and theme work, which CommunityKit does not take on.

| Area | Who owns it |
| --- | --- |
| Core REST API changes, routing, foundational permissions, query improvements, core database schema and test suite | BuddyPress and bbPress upstream; adapt and contribute fixes. |
| Generic activity and comment query correctness, native thread behaviour and template compatibility defects | Upstream fixes, with only the temporary compatibility adapters that are needed. |
| Native members-only mode, registration approval, invitations, account settings, group roles and base notifications | Reuse core; add only missing controls or interface. |
| General community import and export | Coordinate with upstream [#1058](https://buddypress.trac.wordpress.org/ticket/1058); build only Extras-specific portability and platform adapters. |
| Native group taxonomy and hierarchical groups | Watch and contribute upstream ([#4017](https://buddypress.trac.wordpress.org/ticket/4017)); use native group types until more is justified. |
| A general-purpose block editor | Watch and contribute to [#8319](https://buddypress.trac.wordpress.org/ticket/8319); build optional composer tools on supported APIs. |
| Layouts, navigation, sidebars, mobile navigation, headers, footers, grid and list layouts, dark mode, fonts, colours, starter designs, WooCommerce and forum styling | TotallyWP themes and child themes. |
| Payment systems, learning management, event engines, authentication providers and general-purpose gamification engines | Third-party integrations. |
| Core performance, security and accessibility defects | Fix upstream where relevant; hold Extras' own code to the same standards. |

## Upstream watchlist

Statuses as of the backlog's audit (14 December 2026); recheck before building.

| Area | Upstream status and what it means for CommunityKit |
| --- | --- |
| Following | [#7133](https://buddypress.trac.wordpress.org/ticket/7133) was Awaiting Contributions. Build Following, but keep a migration path to a native implementation. |
| Activity editing and composer | [#8319](https://buddypress.trac.wordpress.org/ticket/8319) had a prototype and was Awaiting Contributions; link previews [#9209](https://buddypress.trac.wordpress.org/ticket/9209) were under consideration. Build optional tools, not replacements for core internals. We no longer wait for #8319: the Rich Text Editor (`CMP-01`, owner, 16 Dec 2026) is our own, and stores plain BuddyPress HTML, so a later core composer can take over. Keep watching #8319: if it lands, check how its posts and ours live side by side. |
| Privacy | [#9327](https://buddypress.trac.wordpress.org/ticket/9327) was targeted at BuddyPress 15.0. Check its real scope and release before storing or querying post audiences (`FND-03` keeps storage behind one adapter for this). |
| Notification preferences | [#6712](https://buddypress.trac.wordpress.org/ticket/6712) was under consideration. Extend native settings and notification APIs rather than add a second, incompatible system. |
| REST | [#9145](https://buddypress.trac.wordpress.org/ticket/9145) was in progress for 15.0. Test against the stable and the upcoming API versions. |
| Media | [BP Attachments](https://github.com/buddypress/bp-attachments) is archived. Review any reused code and assets for security, licence and compatibility. |
| CommunityKit itself | Wall, likes, Slides, Edit Activity and Profile & Group Tabs existed in 1.4.0 (checked in this file). Extend them and keep their data. Photos 2.0, also there then, is the plugin MediaKit since 2.0.0, and Slides is part of the Buddy Classic theme. |

## Acceptance criteria for every module

Engineering criteria, not features. Every module and every row marked `Shipped`:

- uses native BuddyPress, bbPress and WordPress APIs where they exist;
- works with Legacy and Nouveau, with Buddy Classic and with any other theme (a blank install with a default block theme must work);
- authorizes on the server and uses granular capabilities;
- works on multisite;
- is translatable and accessible;
- is tested together with the other active modules;
- keeps its data when it is switched off or the plugin is deactivated;
- has integration tests and end-to-end tests in both template packs.

## Sources

- The owner's feature backlog, "CommunityKit — Feature Backlog" (14 December 2026), which drew on `TotallyWP-BuddyPress-Roadmap-2027.md` and `TotallyWP-BuddyPress-Roadmap-2027-Tracker-Audit.md` (14 December 2026).
- [CommunityKit repository](https://github.com/totallywp/communitykit-for-buddypress) at 1.4.0 (the code checked for the "Status" and "In the plugin today" columns, 15 December 2026).
- [BuddyPress Trac](https://buddypress.trac.wordpress.org/), [bbPress Trac](https://bbpress.trac.wordpress.org/), [BuddyPress 2023 feature direction](https://buddypress.org/2023/05/what-new-features-will-be-coming-to-buddypress/), [BuddyPress 2023 interface feedback](https://buddypress.org/2023/06/how-should-back-end-front-end-buddypress-interfaces-evolve/), [bbPress feature plugins](https://codex.bbpress.org/feature-plugins-tracking/).

The upstream statuses in this file are inherited from the backlog's audit of 14 December 2026, which rechecked only #7133, #8319, #9327, #9209, #6712 and the May 2023 direction. They were not rechecked here. Recheck the tickets of a row before building it. The backlog's generic "BP Trac search" links and its documentation links were left out of the rows; an `UNVERIFIED` row without a link had no ticket in the backlog.
