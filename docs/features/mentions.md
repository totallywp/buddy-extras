# Mentions (`mentions`, roadmap `CMP-03`)

Developer notes. Module id `mentions`, label "Mentions", experimental, off
by default. Files: `includes/mentions/module.php` (registration, settings),
`includes/mentions/mentions-functions.php` (suggestions, AJAX, settings page),
`assets/js/mentions.js`, `assets/css/mentions.css`; the list itself is shared
with Hashtags: `includes/mentions/suggestions.php`,
`assets/js/suggestions.js`, `assets/css/suggestions.css`. Tests:
`tests/integration/features/test-mentions.php`,
`tests/e2e/specs/feature-mentions.spec.js`. User guide:
`docs/user-guide/mentions.md`.

## What BuddyPress already does (checked on BuddyPress 14.5.7, December 2026)

Measured on the test site with the module off, as a member with one friend,
in `legacy` and `nouveau` (default theme); Buddy Classic uses bp-legacy's
forms and BuddyPress's script, so it behaves as `legacy`.

| Question | Finding | Verdict |
| --- | --- | --- |
| Where does the list appear? | `bp-mentions` (At.js) is loaded for logged-in members on the activity directory, a single post, a group's home and a profile, in both packs, and bound to `#whats-new` and every `textarea.ac-input`, also Nouveau's reply fields that arrive by AJAX, and Edit Activity's edit box (`edit-activity.js` calls `bp_mentions()` on it). Not on bbPress forms (`BBP-02`, another row) or blog comments outside BuddyPress screens. | **Native, sufficient** on the screens the plugin cares about. The module still takes these fields over, so the list is the same everywhere it appears. |
| Whom? | Up to 30 friends are preloaded (`bp_friends_prime_mentions_results()`, skipped on "large installs"); At.js searches those first and asks the server (`bp_get_suggestions`, `BP_Members_Suggestions` with `only_friends => false`) **only when no friend matches**. The server's answer is every member, alphabetical. So it is "friends first" by accident, never friends *and* others, and knows nothing of follows or the group the post is in. `only_friends` is never set by the AJAX action. | **Insufficient** → pool setting, groups. |
| Hidden members | The server's list goes through `BP_User_Query`, which Block and Mute filters (enforcement point 4.1); the preloaded friends list too. | Native + Block and Mute: sufficient. The module also excludes blocks itself. |
| Matching | Client: `^term` or ` term` against "nicename display name", case-insensitive, **accent-sensitive** (a member typing `@zoe` does not find "Zoë"). Server: `BP_User_Query` `search_terms` with a right wildcard, accent-sensitive on SQLite. One character opens the list (At.js `minLen` 0). | **Insufficient for accents** → folded matching. |
| What is shown | Avatar, `@mention name`, display name. | Native, sufficient (kept). |
| Phones | The list is positioned at the caret; on narrow screens At.js scrolls the document to the caret. Usable by touch. Options are about 30 px high. | Usable; the module's options are 44 px. |
| Keyboard | Up, Down, Enter, Tab, Escape work. | Native, sufficient (kept). |
| Screen readers | At.js's list is a plain `ul` in `.atwho-view`: no `role`, nothing on the field (`aria-expanded`, `aria-activedescendant`), nothing announced. A screen-reader user does not know a list opened. | **Insufficient** → combobox and listbox of our own (At.js has no options for ARIA). |
| Notifications | BuddyPress's own (`new_at_mention`). Block and Mute removes blocked members from the mentioned users and stops the notification (`communitykit_privacy_mentioned_users()`, `communitykit_privacy_mention_notifications()`). | Native + Block and Mute: sufficient; proven by `test-mentions.php`. Left alone. |

An early commit of this branch ("Add the Mentions module …") says reply
forms loaded later and group pages get no list. The measurement above shows
that is wrong for BuddyPress 14.5.7: they do. The table is the record.

## How it works

- **Endpoint**: AJAX `communitykit_mentions` (GET, `wp_ajax_` only, nonce
  `communitykit_mentions`, the member must be active: `bp_is_user_active()`).
  Parameters `term`, `group_id`. Answers `[{ mention, name, avatar, group }]`;
  no user ids. A visitor gets WordPress's `0`.
- **`communitykit_mentions_suggest( $viewer, $term, $args )`**: the sources
  in order: `friends` (Friends component), `following` (Following module
  active), `group` (the form's group, only if public, or the viewer is a
  member, or a moderator: a hidden group's members are never revealed),
  `members` (everyone). Setting `mentions_pool = friends`: friends only (or
  everyone without the Friends component, as BuddyPress). The limit is
  shared: friends fill it first. Excluded always: the viewer, members
  hidden by a block either way (`communitykit_hidden_member_ids( $viewer,
  array( 'mutes' => false ) )`), `user_status <> 0` (spammers, accounts not
  activated; also `spam`/`deleted` on multisite), deleted members.
- **Matching**: the term folded (`remove_accents()`, lowercase) against the
  folded mention name, login and display name (start), or any later word
  of the display name. A start match ranks before a word match, then by
  name. Sets (friends, follows, a group) are read by primary key and matched
  in PHP, so accents never matter there. "Everyone" is SQL: `LIKE 'term%'`
  on `user_nicename` and `user_login` (indexed) and on `display_name`
  (start, or after a space; not indexed, as BuddyPress's own search), with
  the term as typed and folded. **Limitation**: on SQLite, a member who is
  not a friend, not followed and not in the group, whose display name has an
  accent, is found by an unaccented term only through the mention name;
  MySQL's usual collations ignore accents, so there it works.
- **Script** (no library). `assets/js/suggestions.js` is the list for
  whoever registers a source (`communityKit.suggestions.register()`, described
  at the top of the file); `assets/js/mentions.js` is Mentions' source (the
  `@term`, the request, the groups, the pictures, removing At.js) and
  `assets/js/hashtags-suggestions.js` Hashtags'. Each source has its own
  listbox (`communitykit-<id>-list`); one is open at a time, and the field's
  `aria-controls` names it. Delegated `focusin`,
  `input` and a capture-phase `keydown` on the document, so fields that
  arrive later and Nouveau's rebuilt post form need nothing. A field is set
  up when it first gets the focus: At.js is removed from it
  (`$( field ).atwho( 'destroy' )`, also on each key in case Edit Activity
  binds it again), and it gets `role="combobox"`, `aria-autocomplete="list"`,
  `aria-haspopup="listbox"`, `aria-expanded`, `aria-controls`, and
  `aria-activedescendant` while an option is active. One `role="listbox"`
  per page under the field, with `role="group"` per source labelled by its
  heading; a `role="status"` region announces "N members found …" (plural
  forms from PHP, `counts`), "No members found." and "@name inserted.".
  Up/Down move, Enter or Tab insert "@name ", Escape closes only the list
  (stops the event reaching the packs' handlers that would close a reply
  form or the edit box). A pause of 150 ms before a request; answers cached
  per group and term; stale answers ignored. Right-to-left the list ends at
  the caret instead of starting there.
- **The text field.** Every field of the module's list (`communityKitMentions.fields`, filter `communitykit_mentions_fields`) is read
  and written through the interface layer's text field
  (`communityKit.composer.field()`, `docs/foundation/ui.md`): the textarea
  itself, or the Rich Text Editor's surface over it (an event on the
  surface is mapped to its textarea through `data-communitykit-field`). The
  `@term` is looked for in `field.textBeforeCaret( 64 )` on the field's
  change (`field.onChange()`, set up with the field); the list is placed
  under the caret (`field.caretRect()`, kept inside the window), not under
  the whole box; the choice is written with `field.replaceBeforeCaret()` as
  plain `@name ` text, which BuddyPress links when it saves the post. The
  combobox attributes go on `field.el` (the surface with the editor). The
  capture-phase `keydown` on the document runs before the editor's own
  handler on its surface, so Enter picks a member without also breaking the
  line (or adding a list item), and Tab and the arrows stay the list's.
  One difference from before: a space right after the caret is no longer
  swallowed when a name is inserted (the field has no "text after the
  caret"); the display collapses the double space.
- **BuddyPress's own list with the Rich Text Editor** (our module off): At.js
  stays bound to the hidden textarea, which never receives keys, so it does
  not open on the editor's surface. Attaching At.js to the surface (it
  supports editable elements) was not done: it inserts its own
  `<span class="atwho-inserted">` markup, which the editor would have to
  translate into plain `@name` text in the stored form, and it could not be
  made reliable in both packs in the time. A typed `@name` still becomes a
  mention (link and notification) when BuddyPress saves the post. Tested in
  `feature-mentions.spec.js`, "with the Rich Text Editor on".
- **Loading**: `communitykit_ui_enqueue_for()`, the interface layer's
  screens (BuddyPress screens, logged-in members). Nothing with the module
  off or when BuddyPress's `bp_activity_do_mentions()` is false.
- No stored data: no option of its own, no table, no meta, so no exporter,
  eraser or uninstall entry. Settings in `communitykit_settings`:
  `mentions_pool` (`grouped`|`friends`, default `grouped`),
  `mentions_min_chars` (1–3, default 1), `mentions_limit` (1–20, default 10).

## Hooks

- Filter `communitykit_mentions_suggestions( $results, $viewer_id, $term, $args )`.
- Filter `communitykit_mentions_fields( $selectors )`: the textareas taken over.

## Decisions

- **Own script, not At.js options**: At.js renders its own `ul` and handles
  keys itself; making it a listbox would mean patching its view. Our list is
  ~400 lines and applies only to the fields we attach to; BuddyPress's list
  stays on every other field (messages, wp-admin, bbPress).
- **Mutes do not hide from the list**: a mute hides posts, one way, and does
  not stop interaction (`docs/foundation.md`, gates). Blocks do.
- **The limit is shared across groups**, so the list never grows beyond it.
- **Default pool `grouped`**: the module is off by default; once a site
  switches it on it wants the improvement. `friends` keeps the narrow list.
- **Group and role mentions** (`@group`, `@moderators`) are out of scope:
  possible later rows.

## Not done

- bbPress forms (`BBP-02`).
- Caret-anchored placement: the list sits under the field, which is
  simpler and works with virtual keyboards; on a long post it is further
  from the caret.
