# Emoji Picker (`emoji`, roadmap `CMP-02`)

Developer notes. The member and site-owner side is in
[`../user-guide/emoji-picker.md`](../user-guide/emoji-picker.md).

| File | What |
| --- | --- |
| `includes/emoji/module.php` | The registration: off by default, experimental, settings `emoji_posts`, `emoji_comments`, `emoji_edit` (all `true`), tab `emoji` (order 60), option `buddy_extras_emoji_storage` |
| `includes/emoji/emoji.php` | Setup, the composer tool, the assets, the storage check, the settings page |
| `assets/js/emoji.js` | The picker and the buttons in reply forms and the edit box (handle `buddy_extras_emoji`, depends on `buddy_extras_composer` for the text field, footer) |
| `assets/js/emoji-data.js` | The emoji, loaded by `emoji.js` with a `<script>` the first time the picker opens (not a registered handle) |
| `assets/css/emoji.css` | Handle `buddy_extras_emoji_style` |
| `tests/integration/features/test-emoji.php`, `tests/e2e/specs/feature-emoji.spec.js` | Tests |

## How it works

- **Post form.** A composer tool of the interface layer (`emoji`, order 20,
  after the 10 of Buddy Media's uploader, icon `smiley`), so it is printed in every
  pack and in Buddy Classic's icon area: a link with the pack's `button` class
  in bp-legacy, a `<button>` elsewhere. The layer loads the script and style
  where it prints the toolbar. With the Rich Text Editor's tidy layout the
  tool sits on the tools' line, with the short name "Emoji" beside its icon
  (`rich-text.md`, "The tools' layout"). In Buddy Classic the script copies the
  look of Add Photos in the theme (`mirrorThemeTool()`).
- **Reply forms and the edit box** are not toolbars. When `emoji_comments` or
  `emoji_edit` is on, the module asks the layer to load its script and style
  on every screen with entries (`buddy_extras_ui_enqueue_for()`), and the
  script adds a `.buddy-extras-emoji-button` after `form.ac-form`'s
  `.ac-textarea` and after the edit box's textarea. It is a `<button>`, but in
  bp-legacy without the Rich Text Editor a link with the pack's `button` class
  (`link` in the script's data), as that pack styles no `<button>` there;
  Space presses it too. It is added at page load, from a
  `MutationObserver` (Nouveau's stream, "Load more", Nouveau's cloned reply
  forms, the edit box arriving by AJAX) and on `focusin` as a last resort.
  The edit box only while Edit Activity is active.
- **One picker** (`div.buddy-extras-emoji[role=dialog]`) appended to the body.
  Clicks on any opener are delegated from the document, so Nouveau rebuilding
  its form after every post needs nothing. Because the picker is outside the
  form, its Escape never reaches Edit Activity's Escape handler (which would
  close the edit box) or bp-legacy's (which closes reply forms).
- **The grid**: `role=grid` labelled by the visible category title (or "Search
  results"), rows of 8, `role=gridcell` around real buttons, roving tabindex
  (one tab stop). Arrows, Home/End (Ctrl for the first/last emoji), Up from
  the first row goes back to the search field, Down from the search field
  enters the grid. Category buttons use `aria-pressed` plus an underline.
  The status region (results, "Inserted …") sits outside the picker so it is
  still announced once the picker closes.
- **Inserting** goes through the interface layer's text field
  (`buddyExtras.composer.field( textarea )`, `docs/foundation/ui.md`), so it
  works the same on a plain textarea and on the Rich Text Editor's surface:
  `field.keepCaret()` when the picker opens (before its search field takes
  the focus and, in the editor, the selection), the caret put back when it
  closes or before inserting, then `field.insertText( emoji )`: it replaces
  the selection, takes the format it is typed into (bold inside bold), the
  caret stays after it and the field has the focus. The change fires an
  `input` event on the textarea (both kinds of field do), and the script adds
  a `change` event for the packs' scripts. The script never reads or writes
  `textarea.value` itself.
- **With the Rich Text Editor** the reply form's and the edit box's button
  stays a `<button>`, in every pack. This script puts it after the editor's
  surface (an editor that attaches later puts its surface straight after the
  textarea, so before the button too); the editor then moves it into the
  field, at its end after the `?`, with a quiet look of its own, and puts it
  back when it lets go of the field (`rich-text.md`, "Help and emoji inside
  the field"). The picker is placed under its button, as without the editor.
- **Recently used**: `localStorage` key `buddy_extras_emoji_recent`, up to 24,
  per browser. Nothing is stored on the server, so there is nothing for the
  personal data exporter or eraser.

## The data file

643 emoji (8 categories) as `emoji|name|keywords`
strings joined by `;`. Single code points with default emoji presentation
(plus `❤️` and the weather and mountain characters such as `☀️`, `❄️`, `⛰️`
with U+FE0F, added by hand after "sun" found no sun), nothing newer than
Emoji 12. Names are the Unicode
character names lower-cased and tidied ("thumbs up" for THUMBS UP SIGN), some
replaced by the names people know; keywords are our own. The file was
generated from Python's `unicodedata` by a script kept outside the repository
(the orchestrator's reports folder, `tmp/feat-composer/gen-emoji.py`); no
library's data file was copied. **Out of scope:** skin-tone variants, flags,
ZWJ sequences (they are still kept when typed or pasted).

## Storage: what was checked, and the decision

- BuddyPress runs `wp_encode_emoji()` on `bp_activity_content_before_save`, so
  the text of posts, replies and edits is stored with emoji as HTML entities
  (`&#x1f600;`) on **every** database, and shown as emoji. The integration
  test checks posts, replies, edits (with skin tones, a flag and a family
  sequence, CJK and Arabic) and the stream on this site's database.
- What is not encoded: the "latest update" user meta (`bp_latest_update`,
  written from the raw text) and anything else saved through `wpdb` without
  that filter. On MySQL tables that are not `utf8mb4`, `wpdb` strips 4-byte
  characters there.
- Decision (as the brief asks): `buddy_extras_emoji_storage_ok()` checks the
  connection (`$wpdb->charset` on MySQL) and the activity table's `content`
  column (`$wpdb->get_col_charset()`, table name built from
  `bp_core_get_table_prefix()` because the component's `table_name` is not set
  on `bp_include`). Not `utf8mb4` (and not binary) means no picker and a note
  on the settings page. The answer is kept in `buddy_extras_emoji_storage` with
  WordPress's `db_version` and asked again when that changes (a database
  upgrade may convert the tables) and whenever that page is shown; an error
  (no answer) is not kept. SQLite answers `false` (no charset): emoji are kept.

## Hooks

- Filter `buddy_extras_emoji_storage_ok( bool $ok )`: whether the database
  keeps emoji; `false` hides the picker and shows the note on the settings page.
- JavaScript: `window.buddyExtras.emoji.open( openerButton, textarea )` and
  `.close( refocus )`, for a theme or module with a text field of its own.

## Notes for later

- `buddy_extras_ui_enqueue_for()` keys its list by handle alone, so a script
  and a style registered under the same handle cannot both be queued through
  it; the style therefore has its own handle.
- bbPress forms and the message composer could use `buddyExtras.emoji.open()`
  with a button of their own.
