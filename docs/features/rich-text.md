# Rich Text Editor (`rich_text`)

> **Moved.** This module is in CommunityKit Pro (`totallywp/communitykit-pro`) since the split ([`../pro.md`](../pro.md)), and
> its notes are kept up there. This copy is not.

Developer notes. The owner chose the "Quiet box" from five mockups: the post
box looks exactly as it does today; formatting appears only when it can be
used. The editor works in the post form, reply forms and Edit Activity's
edit box, as a bar above the keyboard on phones; the other tools reach the
text through the interface layer's text field (`docs/foundation/ui.md`,
"The text field"); and while the module is on, the post form's tools are
laid out anew ("The tools' layout"). The module is "the new composer" of
the owner's decision of 16 December 2026 (`docs/ROADMAP.md`, `CMP-01`).
Guide for site owners and members: `docs/user-guide/rich-text-editor.md`.

| File | What |
| --- | --- |
| `includes/rich-text/module.php` | The registration: off by default, experimental, since 1.5.0, requires the activity component, the six settings below, tab `rich_text` (order 60), `load_order` 115. No option, table or user meta of its own |
| `includes/rich-text/rich-text.php` | Setup, `communitykit_rich_text_enabled()`, `communitykit_rich_text_hint()`, `communitykit_rich_text_help()`, the assets and the script's data and strings, the link filter before kses, the edit box's stored form, the settings page |
| `includes/rich-text/rich-text-layout.php` | The post form's tools laid out anew: where the toolbar is printed, the short names, its switch on the settings page |
| `assets/js/rich-text.js` | Handle `communitykit_rich_text` (footer; depends on `jquery` and `communitykit_composer`), global `communityKit.richText`: the stored form's converters, the engine, the Quiet box controls, `attach()`, the post form, reply forms, the edit box, the phone bar |
| `assets/css/rich-text.css` | Handle `communitykit_rich_text_style`: the hidden textarea, the surface's formats, the strip and the phone bar, the hint, the help panel, the `?` button |
| `assets/css/rich-text-content.css` | Handle `communitykit_rich_text_content`: lists, quotes, code and struck text inside `.activity-inner` and `.acomment-content` in the stream (also in the edit box, reply forms and a reply's list on an entry's own page) |
| `assets/js/rich-text-layout.js`, `assets/css/rich-text-layout.css` | The tools' layout: short names, icons when tight, panels under the text, a tool on the folded bp-legacy form |
| `assets/js/composer.js` | The text-field layer (`communityKit.composer.field()`, `fieldProvider()`, `keepCaret()`), part of the interface layer |
| `tests/integration/features/test-rich-text.php`, `test-rich-text-layout.php` | Integration tests: the hint and help settings (defaults, switches, script data, filters), the stored form through BuddyPress, the link filter, the edit box's round trips; the layout byte for byte off, the toolbar's place |
| `tests/e2e/specs/feature-rich-text.spec.js`, `feature-rich-text-tools.spec.js`, `feature-rich-text-places.spec.js` (reply forms, the edit box, the phone bar, right-to-left), `feature-rich-text-layout.spec.js` (`RTL_SHOTS=<folder>` saves screenshots of the forms) | Browser tests; Emoji and Mentions in a reply form and the edit box with the editor on are in `feature-emoji.spec.js` and `feature-mentions.spec.js` |

### Settings (in `communitykit_settings`, the module's tab)

| Key | Label | Default | What |
| --- | --- | --- | --- |
| `rich_text_posts` | Post forms | on | The post form on the activity page, profiles, groups and Walls |
| `rich_text_comments` | Reply forms | on | Every `form.ac-form textarea.ac-input` |
| `rich_text_edit` | Edit box | on | Edit Activity's edit box, while Edit Activity is on |
| `rich_text_hint` | Hint under the post form | on | The line "Select text to format it. …" under the open post form, and the surface's `aria-describedby` to it. Off: no line text, nothing points at it |
| `rich_text_help` | Formatting help button | on | `Formatting help` under the post form and the `?` in reply fields and the edit box, with the panel they open. Off: none of them, no panel, nothing points at one; Alt+F10, the shortcuts and typing to format work as before |
| `rich_text_tools_layout` | Tidy tools layout | on | The post form's tools laid out anew ("The tools' layout"); off keeps the old positions |

The hint and the help work without each other ("The hint"). The script gets
both as `data.show` (`{ hint: bool, help: bool }`); a missing `show` (an
older cached data block) shows both.

`uninstall.php` needs nothing: the settings are keys of `communitykit_settings`.

### Hooks and API

| Name | Kind | What |
| --- | --- | --- |
| `communitykit_rich_text_enabled( $enabled, $context )` | filter | Switch the editor off for a kind of box on a screen (`post`, `comment`, `edit`); see "Switching it off" |
| `communitykit_rich_text_hint( $show )` | filter | Show the hint line under the post form (default: setting `rich_text_hint`) |
| `communitykit_rich_text_help( $show )` | filter | Show the formatting help: the post form's button and the `?` of reply fields and the edit box (default: setting `rich_text_help`) |
| `communitykit_rich_text_tools_layout` | filter | The layout for the current setup: `legacy`, `nouveau`, `classic` (Buddy Classic's icon area) or '' (none) |
| `communitykit_rich_text_tools_layout_labels` | filter | Short visible names of tools, by tool id (`emoji`, `gif`, `poll`) |
| `communitykit_rich_text_tab_fields` | action | More fields on the module's tab, inside its form (the layout's switch uses it) |
| `communitykit_edit_activity_text`, `communitykit_edit_activity_form` | filters of Edit Activity | Used by `communitykit_rich_text_edit_text()` and `communitykit_rich_text_edit_form()` ("The edit box") |
| `communitykit_ui_print_toolbar_here( $css_class )` | interface layer | Print the post form's toolbar somewhere else; the fallback stands down for that form |
| `communityKit.richText.attach()`, `.detach()`, `.get()`, `.createEngine()`, `.convert` | JavaScript | "The JavaScript API" |
| `communityKit.composer.field( el )`, `.fieldProvider( fn )` | JavaScript, interface layer | How every tool reads and writes the text (`docs/foundation/ui.md`) |
| `data-communitykit-rich-text="off"` | attribute | Keeps one textarea plain |

## What members get

- **Select text** (mouse, Shift+arrows, double click): a compact strip of
  eight format buttons appears above the selection (below it when there is
  no room under the window's top or what covers it), centred on it and
  kept inside the form. What covers the top is asked of the page at the
  strip's spot (`topCover()`: `elementsFromPoint()` at the selection's
  centre, the first element's fixed or sticky ancestor, up to three
  stacked bars): the admin bar, a sticky header. Fixed elements taller
  than a third of the window do not count: Buddy Classic makes the admin
  bar and `#masthead` full-height off-canvas panels on phones, which
  covered nothing but sent the strip under the text every time (and over
  the next lines) in a narrow window without touch. It never takes focus by itself; Alt+F10 moves into
  it (a toolbar: arrow keys, mirrored in RTL, Home, End); Escape goes back
  to the text with the selection. A button pressed from the keyboard keeps
  the focus in the strip; with the mouse the text keeps it.
- **Links**: the link button or Cmd/Ctrl+K turns the strip into a link line
  (address, Apply or Change, Remove link when the caret is in a link,
  Cancel). Clicking into a link shows the link line. Enter applies, Escape
  cancels. A refused address (`javascript:` and every scheme but http,
  https, mailto) marks the field `aria-invalid` and is announced.
- **Shortcuts** (Cmd on a Mac, Ctrl elsewhere): B, I, K, Shift+X, E,
  Shift+8, Shift+7, Shift+9, Z, Shift+Z (Ctrl+Y elsewhere). Tab is never
  trapped. Cmd/Ctrl+Enter is left to the form (Nouveau posts with it).
- **Type-to-format**: `- ` or `* ` starts a bulleted list, `1. ` a numbered
  list, `> ` a quote, at the start of a plain line. Undo brings the typed
  characters back. Enter on an empty item or quote line leaves the list or
  quote; Backspace at the start of the first item turns it back into a line.
- **Paste**: rich content keeps bold, italic, links and lists and loses the
  rest (headings become plain lines, table cells are joined with a space,
  pictures, scripts and styles go); plain text keeps its lines;
  Cmd/Ctrl+Shift+V pastes plain text; a web address pasted over selected
  text links it. Dropped text goes the same way; dropped files are left to
  the photo uploader.
- **The hint** under the open post form: "Select text to format it. Type -
  for a list, > for a quote." (`span.communitykit-rt-hinttext`, the
  surface's description) and a `Formatting help` button that opens a
  panel listing the formats, their shortcuts and what to type (shortcut
  column hidden under 480 px). Escape or × closes it; focus goes back to the
  text before the panel is removed (otherwise bp-legacy folded an empty form
  when Escape closed the panel with the pointer elsewhere).
  - Settings `rich_text_hint` and `rich_text_help` (`shows( part )` in the
    script): hint alone = the line without the button; help alone = the
    line `div.communitykit-rt-hint.is-help-only` holding only the button,
    which keeps the end of the line under the field (where it sits next to
    the hint; the screenshots of the six setups chose it: under the field's
    right edge it reads as the field's own link, at the start it looked like
    a stray label); neither = no line at all, no gap.
  - The button is in the theme's link colour, read from a real link put
    into the line for a moment (`linkTone()`), never a fixed colour; the `?`
    ring is drawn in `currentColor`, so it follows. It is used only at 4.5:1
    or more against the first opaque background up the tree (white if
    none); otherwise the line's text colour stays. No underline; underlined
    on hover and keyboard focus. Only the hint's text is faded (75 %), not
    the button.
  - The line shows while the form is open (`communitykit-rt-open`) or has
    the focus. Where the form does not open (Buddy Classic; bp-legacy after
    Escape) it hangs on the focus alone, and a press below the form took
    the focus, hid the line and moved the page up under the pointer before
    the click: the click landed on something else (Reply under an entry did
    nothing). `holdHint()` keeps the line (`is-held`) from a press outside
    the form until that click has been delivered (or a second, for a
    drag).
- Announcements through one polite live region (`div.communitykit-rt-live`):
  "Format buttons shown: Alt+F10" when the strip first appears, "Bold on",
  "Link added", "Link removed".

## The stored form

What the editor hands BuddyPress, unchanged allowed tags
(`bp_activity_filter_kses()`): `<strong>`, `<em>`, `<s>`, `<code>`,
`<a href="…">`, `<ul><li>…</li></ul>`, `<ol><li>…</li></ol>`,
`<blockquote>…</blockquote>`. No `<p>`, `<br>` or `<div>`: a line break is
a newline and a paragraph break an empty line (`wpautop` rebuilds them at
display). Each `<li>` on its own line; a list or quote set apart from the
text around it by an empty line, so a notification e-mail
(`wp_strip_all_tags()`) still reads as lines. Inline formats never cross a
line (they are written per line, opened and closed in the fixed order a,
strong, em, s, code). Typed text is escaped (`<` becomes `&lt;`).

Checked with real posts (`test-rich-text.php`): what is stored is exactly
what was sent; `wpautop` puts `<p>` around text and not inside lists;
quotes come out as `<blockquote><p>…</p></blockquote>`; `make_clickable`
leaves stored links alone; the 358-character "Read more" cut inside a
list or a bold phrase leaves the tags balanced (BuddyPress balances them);
mentions inside bold text and list items are linked; an unclosed tag is
closed on save (`force_balance_tags`); `<script>`, `onerror`, `onclick` and
`javascript:` never come through.

**Links and slashes.** Both packs pass `$_POST['content']` to BuddyPress
with WordPress's added slashes, and BuddyPress runs kses on that slashed
text (`bp_activity_content_before_save`, priority 1; the slashes come off
at display). kses reads `<a href=\"https://…\">` as an unquoted value and
keeps `//…\"`: every link written in the editor would lose its address.
`communitykit_rich_text_unslash_links()` (priority 0, only while the module
is active) takes the slashes off exactly those link tags (http, https or
mailto, no quote, backslash or space in the address); the rest of the text
keeps its slashes, as BuddyPress expects, and text that arrives unslashed is
left alone (running it twice changes nothing). The editor encodes `'`, `"`
and `\` in addresses (`%27`, `%22`, `%5C`) so every address it writes
matches. Replies go through the same filter (`bp_activity_new_comment()`
saves through `bp_activity_add()`).

## How it works

- **The plain textarea stays in the page** and in its form, visually hidden
  (`textarea.communitykit-rt-hidden`: absolutely positioned, `clip-path`,
  `opacity: 0`, `pointer-events: none`, `tabindex=-1`, `aria-hidden`), and
  always holds the stored form: after every change
  `textarea.value = stored` and an `input` event on it. **Not
  `display: none`**: bp-legacy and Buddy Classic animate its height to open
  and fold the form, and Nouveau sets it; the surface follows that height
  (a `ResizeObserver`), so the folded and the open box match each setup to
  the pixel without knowing its numbers. Without JavaScript the member has
  the plain box.
- **Values other scripts write** come into the editor: the editor defines
  a `value` property on that one textarea element (the prototype's getter
  and setter underneath), so BuddyPress emptying it after a post
  (`jq('#whats-new').val('')`), Nouveau's model, or a tool that still writes
  the textarea (Emoji before its move) update the surface. The composer's
  `onPosted`/`onReset` empty it too, as a second line.
- **The surface** is a `div[contenteditable][role=textbox][aria-multiline]`
  inserted right after the textarea, named from the textarea's
  `aria-label`, its `<label for>` or its placeholder, described by the hint
  (and the strip while it shows). The placeholder shows through CSS
  (`.is-empty::before`, the textarea's `::placeholder` colour). Lines are
  `<div>`s, lists `<ul>/<ol>` with `<li>`, quotes `<blockquote>` holding line
  `<div>`s. Its height is the textarea's; more text makes it taller, up to
  320 px (or the textarea's height if that is more), then it scrolls.
- **The theme's look, from the page.** Once the textarea is in the page and
  before it is hidden, the editor copies its computed font, size, weight,
  line height, colour, background, borders, radius, padding, margins, box
  sizing, outline and shadow onto the surface, and its width as a share of
  its parent's (so it stays fluid). The box takes the whole line where the
  textarea did (with Buddy Classic on a phone it sat squeezed beside the
  tools before). The focus look is read from the page's
  own `:focus` / `:focus-visible` rules that match the textarea
  (same-origin style sheets, `@media` rules that apply; border, outline,
  box-shadow, background and colour declarations), applied while the
  surface has focus. A theme this plugin has never seen works the same
  way. Limits: a percentage padding is copied as the pixels it had at
  load; a focus look drawn by a script, or in a cross-origin style sheet,
  is not seen.
- **The engine** keeps its own undo history (snapshots of content and
  selection, typing coalesced per second and per word), because it changes
  the DOM itself for lists, quotes, code and paste. Bold, italic and
  strikethrough use the browser's `execCommand`; code, lists, quotes and
  links are the engine's own. `normalize()` repairs what browsers leave
  (stray inline content, `<p>`, nested lines, unknown elements such as
  spans with styles or a dropped picture, links with refused addresses).
- **Composition** (IME, on-screen keyboards): nothing changes the DOM
  between `compositionstart` and `compositionend` (input only syncs the
  textarea; the strip hides); type-to-format runs on the `input` after it
  or right after `compositionend`.
- **Safety**: paste and drop are parsed with `DOMParser` (an inert document:
  nothing loads or runs) and rebuilt from text runs; anything put into the
  surface's `innerHTML` (the textarea's first value, `setStored()`, paste)
  goes through `sanitize()` first (only the stored form's tags, links only
  with http, https or mailto). The stored form is rebuilt from the surface's
  text, never copied from its HTML.

## Reply forms

Setting `rich_text_comments`. Every `form.ac-form textarea.ac-input` (the
reply form under a post and under each reply, in the three setups).

- **When**: on the textarea's `focusin`, one tick later (jQuery's
  `trigger( 'focus' )` breaks when focus moves on during its own handler).
  The packs hide every reply form at load and focus its textarea when they
  open it under an entry, so that is the first moment the textarea has a
  size for the surface to copy; a click or Tab into a visible form works
  the same way. Nothing is captured at page load, so Nouveau's stream
  loaded after the page and forms added later need nothing more.
- **Moving**: bp-legacy, Buddy Classic and Nouveau move the one form of a
  post under the reply it answers (`append`). The page's
  `MutationObserver` sees that as removed and added: the editor is only
  detached when its textarea is no longer in the page, so it moves along
  with its form. A textarea in a copy of a form without an editor (a
  cloned form) is turned back into a plain one before attaching.
- **Posting**: the packs read the textarea (`.val()`), disable it while
  sending (the surface follows the textarea's `disabled`: not editable,
  `aria-disabled`) and empty it after (`.val('')`), which the value hook
  turns into an empty surface. A second reply right after starts empty.
- **Keys**: the packs' Escape (folds the form) and Nouveau's Ctrl+Enter
  (posts it) are document `keydown` handlers that only act when the target
  is a `textarea.ac-input`. The surface re-sends those two keys to the
  hidden textarea through jQuery (`trigger( jQuery.Event( 'keydown', … ) )`,
  with the modifier keys copied), so the packs' own code runs, unchanged,
  as it did for the textarea. When the strip or the help panel is open,
  Escape closes that and stops there (`stopPropagation`), so a second
  Escape is needed to fold the form. A folded form keeps its text, as the
  plain textarea does.
- **Help and emoji inside the field**: no hint line; a small `?` button
  (`button.communitykit-rt-corner`, named "Formatting help",
  `aria-expanded`) and the field's Emoji Picker button
  (`.communitykit-emoji-button[data-communitykit-emoji-for]`, the Emoji
  module's own element, moved) sit in `span.communitykit-rt-inset`, right
  after the surface, positioned absolutely at the end of the field's first
  line inside its border (`insetIcons()` / `placeInset()`: on every frame
  for half a second after the editor attaches and after the surface gets
  focus, since the packs move the field while it opens without resizing
  it; whenever its height follows the textarea; on resize. The surface's
  parent gets `communitykit-rt-insetbox`, `position: relative`). Only the
  buttons take clicks. A field that would keep less than 120 px for the
  text (the default theme's reply column on a phone is about 85 px) gets
  the box under it, at its end (`is-below`), and keeps its own padding. The surface's end
  padding grows by the box's width (a content-box surface gets narrower by
  as much), so the text never runs under the icons; right to left it is
  the left side. DOM order = keyboard order = visual order: text, `?`,
  emoji, then the form's buttons (the mockup: the face at the very end).
  With the help off (`rich_text_help`) the emoji button is alone at the
  end; with neither, the box is empty, hidden (`:empty`), and the surface
  gets no extra padding. Inside the box the emoji button is restyled quiet
  (no fill, the text colour at 75 %, Dashicons' smiley instead of the
  coloured emoji); the Emoji module's click handler is delegated, so it
  keeps working. Detached, the button goes back where the Emoji module put
  it. With the editor off in a field, nothing moves. The panel opens after
  the form's field, as before.
- **Size**: the textarea's own height, growing with the text up to 200 px.
- **Lists in the stream**: `rich-text-content.css` styles `ul`/`ol`/`li`
  only inside `.acomment-content` (a reply's text); the reply thread itself
  is the `ul` of `.activity-comments` and of each reply `li`, outside
  `.acomment-content`, so it keeps the pack's thread look (checked in the
  three setups: a list in a reply has bullets, a nested reply is still a
  thread, Buddy Classic's reply arrow stays on threads). Lists in the edit
  box, in reply forms and in a posted reply on an entry's own page keep
  their bullets too (heavier selectors in `rich-text.css` and
  `rich-text-content.css`).

## The edit box

Setting `rich_text_edit` (and Edit Activity on). Edit Activity fetches its
form by AJAX (`communitykit_edit_activity_form()`) and fills the textarea
with `communitykit_edit_activity_text()`: for the plain box that is the
stored content made readable (mentions unlinked, old photo links out,
entities **decoded**, so tags show as characters). The editor cannot read
decoded text: a typed `<` would become a tag. So, while the editor works
in the edit box:

- `communitykit_rich_text_edit_text()` (filter `communitykit_edit_activity_text`,
  priority 5) gives the box the **stored form** instead:
  `communitykit_edit_activity_html()` (Edit Activity's steps before the
  decoding: unslashed, mentions back to `@name`, photo links out, outer
  paragraph off) through `communitykit_rich_text_to_stored()`, which leaves
  what the editor wrote unchanged and maps older content to the eight
  formats: `b` to `strong`, `i` to `em`, `del`/`strike` to `s`, `p` and `br`
  to empty lines and newlines, links only with an http, https or mailto
  address and only their `href`; any other tag (span, ...) goes and its
  text stays. One kind of post is not given to the editor at all: a post
  with a picture in its text (an `<img>` typed by hand, or put there by
  another plugin; CommunityKit's own photo links are already out), because
  a picture has no text to keep and saving would lose it
  (`communitykit_rich_text_can_hold()`). Its box stays plain: the decoded
  text with the tags as characters, no mark, as without the module. Numeric entities of characters past ASCII (BuddyPress stores
  emoji as `&#x1f600;`) become the characters, because an entity sent back
  would come out of kses as `&#x1F600;`, while a character is encoded again
  exactly as the first time.
- `communitykit_rich_text_edit_form()` (filter `communitykit_edit_activity_form`)
  marks the textarea `data-communitykit-rt-stored="1"`. The script takes
  over **only marked** edit boxes (`form.communitykit-edit-form
  textarea[data-communitykit-rt-stored]`), when the form is added to the
  page, with the `?` and the emoji button inside the box like the reply
  forms (at the end of its first line: in the taller box they looked
  detached from the text at the bottom, and crossed the second line in the
  middle). If it cannot attach (an opt-out
  attribute, an old browser), it decodes the value, so the member gets the
  plain text the box had before the module.
- **Saving** sends the textarea's value: the stored form, which goes
  through BuddyPress's save filters as any post (the mention is linked
  again, emoji encoded again, the link filter keeps the addresses).
- **A round trip without changes stores the same bytes** (posts and
  replies with every format, a mention, a hashtag, emoji, `<`, `&`, quotes;
  `test-rich-text.php` and the spec). An old post's hand-typed `<b>` comes
  back as `<strong>`, an old address typed as text stays text
  (BuddyPress links it at display). A hand-typed link with more than an
  address was already broken when BuddyPress first saved it (kses on
  slashed text keeps `href="//…\""`): its text stays, the broken address
  goes.
- **Cancel and Escape** are Edit Activity's own: Escape from the surface
  bubbles to the form; the editor stops it only while its strip or help is
  open. Edit Activity's "discard changes?" compares the textarea's value
  with the text the box opened with (changed photos count too), so an
  untouched box, or one changed and changed back, asks nothing. Opening the
  box does not write the textarea; only a real change does.
- With the module or the setting off nothing changes: the box shows the
  stored tags as characters, as it always did.

## Phones

- **When**: `matchMedia( '(pointer: coarse)' )`, checked each time the
  strip shows. A touch screen as the main pointer is the signal for an
  on-screen keyboard and the system's own selection menu (copy, paste)
  floating at the selection, exactly where the strip would go. A laptop
  with a touch screen reports a fine pointer and keeps the floating strip;
  a tablet with a keyboard case gets the bar (harmless).
- **The bar**: the strip gets `is-docked` and `position: fixed`, as wide as
  `window.visualViewport`, its bottom on the visual viewport's bottom
  (`offsetTop + height`), i.e. right above the keyboard. It is re-placed on
  the visual viewport's `resize` and `scroll` (the keyboard coming up and
  going, iOS Safari scrolling the visual viewport, Android Chrome resizing
  it). Fixed positioning is measured once at 0,0 and corrected, so a theme
  wrapper with a transform (the containing block of fixed children) does
  not shift it; it does not depend on what scrolls (Buddy Classic scrolls
  `#inner-wrap` on phones).
- **Never over the field**: the bar is over the page, so a field low on the
  screen (a reply field) was under it, the selection too. When it shows,
  `clearDock()` scrolls the field's bottom 8 px above the bar, or, for a
  field too tall for that, at least the selection, never past the bars at
  the top. It scrolls the nearest scrolling ancestor of the field (Buddy
  Classic's `#inner-wrap`), else the window.
- **On top of the page**: a z-index only counts inside the layer its box
  belongs to. Where `#buddypress` / `.buddypress-wrap` or an ancestor is
  stacked as a layer of its own (a transform, a positioned box with a
  z-index, opacity, a filter; Buddy Classic's `#page` and `#main-wrap` on
  phones), what the page paints after that layer (the theme's footer on a
  short page) showed through the bar and took its taps. `dockHost()` puts
  the docked bar in `<body>` there; without such an ancestor it stays where
  the floating strip is.
- **Look**: one line that scrolls sideways, buttons at least 40 × 40 px,
  the theme's button style (the strip stays in `#buddypress` /
  `.buddypress-wrap`, or goes to `<body>` as above, where `quietLook()`
  reads the theme's button again); the link line replaces the buttons in the same bar,
  its address field takes the rest of the line (16 px text, so iOS does
  not zoom), Apply and Remove link show their icons only under 400 px
  (their words stay their accessible names).
- **When it goes**: as the floating strip, when the selection collapses
  (outside a link) or the text loses focus.
- **Without `visualViewport`** (old browsers): the same bar under the field,
  across its width (`is-fieldbar`, absolutely positioned).
- **Tested in Chromium's phone emulation** (390 px, `isMobile`, `hasTouch`):
  the bar's bottom on the visual viewport's bottom and its width, 40 px
  buttons on one line, a stubbed keyboard (visual viewport `height` 400 and
  a `resize` event) moving it, the link line in it. A real keyboard was not
  available; the checks to make by hand are listed in the pull request that added the module.

## Right to left and the keyboard

- Each line, item and quote line of the surface has `unicode-bidi:
  plaintext`: it takes its direction from its own text, like `dir="auto"`
  per line (an Arabic line in an English reply reads right to left, and the
  reverse), and aligns to its start.
- The strip's arrow keys follow the strip's direction (Right moves to the
  previous button in RTL); Home and End; Alt+F10 in, Escape back to the
  text with the selection; Tab is never trapped. The `?` button has a
  visible focus ring (`:focus-visible` outline).

## How each setup's form is opened and folded

The packs' scripts are never patched or replaced. What each does with its
textarea, and what the editor does instead:

| | Opens on | Editor | Folds on | Editor |
| --- | --- | --- | --- | --- |
| bp-legacy | `focus` of `#whats-new` (jQuery, bound on the element): options slide down, height 3.8em, button enabled | on focus of the surface from outside its controls: `jQuery( textarea ).triggerHandler( 'focus' )`, which runs those handlers without moving focus | `focusout` of `#whats-new-form` with an empty textarea and nothing hovered | leaving the editor reaches the form as before; moving between the text and its strip, hint or help does not. bp-legacy listens with jQuery, which does not use the browser's `focusout`: it hears every `blur` in a capturing listener on the document and walks its own handlers up from the element. So the editor stops jQuery's event at its own elements (`quietFocus()`: a jQuery `focusout` handler on the surface, strip, hint or `?` and help panel that stops propagation when focus stays inside the editor), and stops the native event at the form too (a capture listener) for scripts that listen natively. Without the first, Escape in the help panel with the pointer away from an empty form folded it and disabled Post Update |
| Buddy Classic | the same `focus` handler (75 px) | the same `triggerHandler( 'focus' )` | a document click outside the textarea, its options and preview; any Escape keyup; its own textarea `focusout` shrinks it to 20 px | clicks on the surface, strip, hint and help do not reach the document (only with Buddy Classic); the strip and help use `communityKit.composer.ownEscape()`; on leaving the surface the textarea's own `focusout` handler is run with `triggerHandler( 'focusout' )` |
| Nouveau | `focus #whats-new`, a delegated Backbone event (jQuery maps it to `focusin`) running `displayFull` | `jQuery( textarea ).trigger( 'focusin' )`: the delegated handler runs with the textarea as target, nothing native happens | Cancel (`reset`); after a post the form is **built anew** with a new `textarea#whats-new` | the editor's `MutationObserver` takes over the new textarea and drops the old editor when its textarea leaves the page; Ctrl+Enter bubbles from the surface to the form's `keydown` (`postUpdate`), which reads the textarea. Nouveau replaces a post sent before the stream's first load has answered (with the plain textarea too), so the Ctrl+Enter test waits for that load |

Buddy Classic matches its own textarea also where that is odd: an outside
click shrinks the box but leaves Post Update enabled, and at phone width
the box does not fold at all.

## The JavaScript API (`communityKit.richText`)

- `attach( textarea, options )` → the attached editor's record `d`
  (`d.editor`, `d.field`, `d.textarea`, `d.strip`, `d.hint`, …) or `null`
  (not a connected textarea, the textarea has
  `data-communitykit-rich-text="off"`, or the browser lacks
  `getSelection`/`execCommand`). Attaching twice returns the same record.
  Options:
  - `kind`: `'post'`, `'reply'`, `'edit'` or your own (class
    `communitykit-rt-surface--<kind>` on the surface);
  - `hint`: `true` puts the hint line with `Formatting help` under the box
    (each part as the site's `rich_text_hint` / `rich_text_help` say);
  - `helpButton`: instead of the hint, an element (your small `?` button)
    that opens and closes the help panel (`aria-expanded` is set for you);
  - `root`: the element whose `focusout` must not see moves between the text
    and its controls, and which gets `communitykit-rt-form` and
    `communitykit-rt-open` (default: the textarea's form);
  - `maxHeight`: px (default 320);
  - `onFocus( d )` / `onBlur( d )`: the surface gained focus from, or lost it
    to, somewhere outside the editor's own controls (the post form runs the
    pack's handlers here).
- `detach( textarea )`: the plain box comes back, with the stored form in it.
- `get( textarea )` → the record or `null`.
- `createEngine( host, options )`: a bare surface without controls
  (`exec( cmd, arg )`, `state()`, `onState()`, `onChange()`,
  `onLinkRequest()`, `selectionRect()`, `saveSelection()`,
  `restoreSelection()`, `linkAtCaret()`, `insertStored()`, `undo()`,
  `redo()`, `getStored()`, `setStored( stored, { silent, noHistory } )`,
  `clear()`, and the field API). Commands: `bold`, `italic`, `strike`,
  `code`, `bullets`, `numbers`, `quote`, `link` (with the address; returns
  `false` when refused), `unlink`.
- `convert`: `domToStored()`, `storedToDom()`, `cleanPaste()`,
  `textToStored()`, `storedToText()`, `sanitize()`, `safeUrl()`, `esc()`.
- For controls: `formats()` (id, label, key, icon, with separators),
  `icon( name )` (inline SVG: the formats, `unlink`, `close`, `check`,
  `help`), `shortcutLabel( 'Shift+X' )` (⌘⇧X / Ctrl+Shift+X),
  `toolbar( el )` (role, roving tab stop, arrows mirrored in RTL),
  `announce( text )`, `toggleHelp( textarea, opener )`, `isMac`.
- The record's strip is `d.strip` (`div.communitykit-rt-strip`, with
  `data-mode` `buttons` or `link`), appended to the closest `#buddypress` /
  `.buddypress-wrap` (so the theme's button styles apply) or the body, and
  placed with `position: absolute` against its offset parent; on a phone
  it is the fixed bar above the keyboard (see "Phones"): `show()` decides
  (`d.docked`), `place()` positions either way.

### How to attach the editor to another text box

This is how the reply forms are attached (`attachReply()` in
`rich-text.js`); the same works for another plugin's text box. The textarea
stays the form's field; the editor keeps it up to date, so the form's own
posting code works.

```js
// After rich-text.js (depend on 'communitykit_rich_text'). Reply forms
// arrive by AJAX and Nouveau clones them: attach when one shows up.
function attachReply( textarea ) {
	if ( ! window.communityKitRichText.where.comments ) {
		return;
	}
	var help = document.createElement( 'button' );
	help.type = 'button';
	help.className = 'communitykit-rt-corner';   // your class and look
	help.setAttribute( 'aria-label', 'Formatting help' );
	help.innerHTML = communityKit.richText.icon( 'help' );
	textarea.parentNode.appendChild( help );

	var d = communityKit.richText.attach( textarea, {
		kind: 'reply',
		helpButton: help,
		root: textarea.form,
		maxHeight: 200
	} );
	// d.field is what communityKit.composer.field( textarea ) now returns.
}
```

Then:

- Empty the editor after the reply is posted: the packs empty
  `textarea.value` themselves, which the value hook already turns into an
  empty editor; if a pack replaces the textarea instead, `detach()` the old
  one (`communityKit.richText.get()` tells whether it had one).
- Opening and folding: copy the post form's way (`onFocus`/`onBlur` with
  `triggerHandler`) only if the pack has handlers on that textarea;
  bp-legacy's reply form has its own Escape (it closes the form):
  `communityKit.composer.ownEscape()` is already used by the strip.
- `options.owned`: elements you created for the editor (your `?` button);
  `detach()` removes them.

### Switching it off

- For a kind of box on a screen: the PHP filter
  `communitykit_rich_text_enabled( $enabled, $context )`, `$context`
  `post`, `comment` or `edit` (the script is told through
  `communityKitRichText.where`, and is not loaded when all three are off).
- For one textarea: give it `data-communitykit-rich-text="off"`.

## Assets

- `rich-text-content.css` loads for everyone (visitors too) on the screens
  where entries can appear (`communitykit_ui_is_screen()`), while the module
  is on: the stream's look of formatted posts.
- `rich-text.js` and `rich-text.css` load for logged-in members on the same
  screens when one of the three places is on (`communitykit_rich_text_enabled()`).
  The script depends on `communitykit_composer`, so `composer.js` loads there
  too (also where no toolbar is printed: a member without tools still gets
  the editor and the composer's posting events).
- Module off: no hook is added, nothing is printed or loaded, no query.

## Decisions (and why)

- **Quiet strip buttons where the theme's buttons are filled**: the strip
  uses the theme's own `button` style (so it fits any theme), but Buddy
  Classic's is a filled teal button, which made the strip a heavy block and
  "on" hard to see. When the strip goes into the page the script reads a
  format button's computed background (`quietLook()`): opaque and darker
  than mid-grey (relative luminance under 0.5) gives the strip `is-quiet`
  and `--communitykit-rt-accent` (that background), `--communitykit-rt-accent-text`
  (the button's text colour) and `--communitykit-rt-quiet-icon` (the accent
  when it has 3:1 on the strip, else the strip's text colour). Then the
  buttons have no fill and the icon in that colour, "on" is filled with
  the accent, the focus ring is the accent; the link line's Apply
  (`.communitykit-rt-apply`) keeps the theme's primary button. `!important`,
  because the themes' button rules carry ids with `:hover` and `:focus`
  variants. A light theme button (the default themes) keeps the theme's
  look; "on" there is a ring in the text colour over a slightly darker
  shade of the button (the mockup's pressed grey).
- **Hidden textarea, not `display: none`**: see "How it works"; the packs
  measure and animate it.
- **A `value` property on the textarea element** rather than polling or the
  composer's events alone: the packs empty it without an event and at
  different moments (bp-legacy in its success handler, Buddy Classic in its
  own copy); the property sees every write at once, also from tools not yet
  ported. It is defined on that element only, removed by `detach()`.
- **The pack's focus handlers run through jQuery without moving focus**
  (`triggerHandler( 'focus' )`, Nouveau's `focusin`), rather than focusing
  the hidden textarea for a moment: moving focus would fire `focusout` on
  the form (bp-legacy folds on it), scroll on phones and confuse screen
  readers.
- **The strip lives in `#buddypress` / `.buddypress-wrap`**, not in the
  form or the body: inside the theme's wrapper its buttons get the theme's
  own button look (`button` styles of bp-legacy, Nouveau and Buddy
  Classic; the class `button` too), while a form with `overflow: hidden`
  cannot clip it. Its own CSS only makes the buttons compact.
- **Keyboard activation keeps focus in the strip** (the mockup returned to
  the text on every click): a keyboard user can apply two formats without
  pressing Alt+F10 again; Escape goes back.
- **"No room above"** means the strip would go under the window's top or
  the fixed WordPress toolbar.
- **The link filter before kses** (see "The stored form"): without it the
  owner's decision "the allowed tags are not changed" could not hold for
  links.
- **Ctrl/Cmd+Enter** is never handled by the engine, so Nouveau's form
  posts with it as before.
- **Look values the module adds itself** (the strip's border and shadow,
  the help panel, the quote line and code background in the stream) are
  neutral greys with transparency, so they sit on any theme's colours.

## Other tools and the editor

Every tool that reads or writes the text goes through the interface
layer's text field (`communityKit.composer.field()`, `docs/foundation/ui.md`),
so the same code works on a plain textarea (editor off, or a field the
editor has not taken over) and on the editor's surface. With the editor off
the tools behave as before: their existing specs pass unchanged.

| Tool | With the editor |
| --- | --- |
| Emoji Picker (`emoji.js`) | `keepCaret()` when the picker opens (its search field takes the focus, and in a surface the selection with it), caret put back, `insertText()`: the emoji lands at the caret, in the format around it (bold inside bold), the caret after it, the focus back in the surface. Reply forms' and the edit box's buttons find their field through the layer and sit after the surface. No more stopgap through the textarea's `value` hook |
| Mentions (`mentions.js`) | `@term` from `textBeforeCaret()` on `onChange()`, the list under `caretRect()`, the choice written with `replaceBeforeCaret()` as plain `@name ` text. Arrows, Enter, Tab and Escape are taken in a capture-phase `keydown` on the document before the editor's handler, so Enter does not also break the line or add a list item; Escape through `ownEscape()`. Combobox attributes on the surface, also in reply forms and the edit box: the editor publishes its text field before it takes the focus, and Mentions dress the field's current element on every update (tested in `feature-mentions.spec.js`, as Emoji in `feature-emoji.spec.js`) |
| BuddyPress's At.js (our Mentions off) | Stays on the hidden textarea, which never gets keys: it does not open on the surface. A typed `@name` is still linked and notified on save (BuddyPress's own filter). Not attached to the surface: At.js inserts its own `<span>` markup, which would need translating into plain text in the stored form; not reliable in both packs in the time (`docs/features/mentions.md`) |
| Link Previews (`link-previews.js`, `link-previews-functions.php`) | `onChange()`; `links()` tells whether there is any address (a link made with the link line has it only in its `href`); the server is sent `getStored()`, so it picks the same first address while writing as on save. On save the content is still slashed (`href=\"…\"`): the address search now ends an address at a backslash (it was "…\" and the fetch failed) |
| Add Photos, GIF Picker, Polls | Unchanged: they read the form's state and their own fields, not the text (`feature-rich-text-tools.spec.js`) |
| Hashtags | Linked at display inside `<strong>`, `<em>`, `<s>`, list items and quotes (the walker is HTML-aware); not inside `<code>` or links, by design |
| Sharing | Its dialog has its own text box, which the editor never takes over |
| The Wall on a friend's profile | The `@name` the Wall puts in front (Legacy handler; Nouveau `communitykit_nouveau_wall_mention()`) goes before the stored form: `@bob <strong>…</strong>`. A post that starts with a list or quote gets `@bob <ul>…` on one line; `wpautop` still shows the list as a list, but a notification e-mail reads `@bob` straight before the first item. Not changed here (the Wall's and the Nouveau layer's files) |
| Edit Activity's "text or photo required" | Reads the edit box's textarea, which always holds the stored form; the server checks `wp_strip_all_tags()` of it, so a post of only tags is refused as before |

The layer got one method for this: `field.keepCaret()` (`composer.js`),
documented in `docs/foundation/ui.md`. With the editor it uses the editor's
own `saveSelection()` / `restoreSelection()`.

## The tools' layout

While the module is on, the post form's tools (Add Photos, Emoji, GIF,
Poll and any other composer tool) are laid out anew: the owner's decision
of 16 December 2026 ("the new composer"). Setting `rich_text_tools_layout`
("Tidy tools layout" on the module's tab, on by default) keeps the old
positions when off. Add Photos and its uploader (`photo-uploader.js`) are the
plugin MediaKit's since 2.0.0: they take their place in the line while it
runs Photos, and the line has one tool less without it.

| Setup | Where the tools are | How |
| --- | --- | --- |
| Module off or setting off | As before, byte for byte | Nothing of this prints or loads |
| Buddy Classic (the interface layer's `theme` flavour; layout `classic`) | On the greeting's line, at its end, every tool with its full name ("Add Photos", "Add an emoji", "Add a GIF", "Add a poll"); short names, then icons only, when the line is too narrow; at the theme's phone width (720 px) under the greeting, at its end, wrapping, full names, 40 px targets | No markup moves: the theme prints the tools in its icon area (`#whats-new-icons`, after the greeting). CSS makes the form a grid while it holds that area (`:has()`; columns `auto / 1fr`, the greeting `nowrap` in the first, the icon area a flex line in the second), and restyles the tools with selectors carrying `#buddypress form#whats-new-form` (the theme's rules for `#whats-new-pic` carry ids). The emoji tool copies the photo button's computed look into its `style` attribute (`emoji.js`, `mirrorThemeTool()`, also on resize): the line's look is set with `!important` on that tool only. The script treats `#whats-new-icons` as the toolbar above the text (panels under the text, a link put into the greeting for a moment gives the link colour) and tries the classes `is-full`, then none (short names), then `is-icons`. Buddy Classic never folds "Post in" and Post Update, so there is nothing to open |
| bp-legacy, any other theme | On the greeting's line, at its end, folded or open; on a phone on their own line under the greeting | Printed on `bp_before_activity_post_form` (priority 5) with the interface layer's `communitykit_ui_print_toolbar_here( 'communitykit-tools-line' )`, so the fallback on `bp_activity_post_form_options` stands down for that form. CSS makes the form a grid while it holds that toolbar (`:has()`): columns `0 / 1fr / auto`, the avatar in the zero-wide column overflowing into the margins the theme gives the greeting and the text, so both keep their places. Without `:has()` the toolbar floats to the line's end |
| Nouveau | Once the form is open, one line under the text: the tools at its start, "Post in", "Cancel" and "Post Update" at its end; panels on lines of their own above it; on a phone tools / Post in / full-width buttons | Nothing moves in PHP: CSS makes `#whats-new-options` a wrapping flex line (`order`); a group search in "Post in" takes its own line (`:has()`) |

- **One family of links.** `#whats-new-pic` (the uploader's own markup)
  and the layer's `button.communitykit-composer-tool` are restyled inside
  the two toolbars only: no border or background, the theme's link colour
  (the script copies the computed colour of the avatar's link into
  `--communitykit-tools-link`; the text colour without the script), a
  Dashicon (`format-gallery` for Add Photos, on its `::before`), a label.
  The tools' own CSS files are untouched. Open (`aria-expanded="true"`): a
  2 px underline under the label, or under the icon in icon mode.
- **Short names.** The layer's labels are screen-reader sentences ("Add an
  emoji"). The script adds a short name beside the icon (`Emoji`, `GIF`,
  `Poll`; `communitykit_rich_text_layout_short_labels()`, filter
  `communitykit_rich_text_tools_layout_labels`, by tool id) with
  `aria-hidden`, so the buttons keep their names. A tool without a short
  name shows its label.
- **Icons only when tight** (class `is-icons`, 40 px targets, the label as
  `title`): the script measures with the labels on, on every size change of
  the form (ResizeObserver, one frame later): the toolbar overflows, or (bp-legacy) the
  greeting would wrap beside it, or (Nouveau) "Post in" or the buttons
  wrapped off the tools' line. CSS alone cannot know how wide the theme's
  font makes the labels. At ipsum's 565 px column Nouveau shows icons;
  bp-legacy keeps the labels.
- **Panels under the text.** The photo queue lives inside the uploader's
  element (in the toolbar): the script builds the uploader first
  (`MediaKitBpUploader.get()`; it keeps references to its queue) and moves
  the queue and its message into `div.communitykit-tools-panels`, under
  the text (bp-legacy: before `#whats-new-options`; Nouveau: first in the
  options area, its own line). Anything a tool inserts right after the
  toolbar (the GIF panel and chosen GIF) is moved there too, by a
  MutationObserver. The box is hidden while nothing in it shows. Panels
  that already go under the text (the poll form, the link preview) stay.
  A restored photo's Remove button (`is-restored`, found by
  `photo-uploader.js` from the button's ancestors) is handled by the
  script.
- **A tool on the folded bp-legacy form** opens it first: a capture click
  listener runs bp-legacy's own focus handler on `#whats-new`
  (`triggerHandler( 'focus' )`, the same call the editor makes), so focus
  stays on the tool and its own click handler then works as before.
- Nothing moves when the form opens (bp-legacy): the tools' line is the
  greeting's, whose height does not change.

Decisions: labels for Nouveau too (the owner's decision: "links with an icon and a
label"), in the theme's link colour rather than the mockup's grey; Cancel
before Post Update on a desktop line, Post Update first on a phone (as
Nouveau); on a bp-legacy phone the tools line starts where the form starts
(the greeting's indent is the theme's margin, unknown to the CSS).

## Not covered

- Tests run in Chromium only (desktop and its phone emulation); Firefox and
  Safari selection behaviour (`execCommand`, `caretRangeFromPoint`) and
  `:has()` support for the tools' layout are untested.
- Real phones are untested: the bar above the keyboard was checked with a
  stubbed `visualViewport`; the checks to make by hand on an iPhone and an
  Android phone are listed in the pull request that added the module.
