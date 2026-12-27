# Interface layer (`includes/core/ui/`)

> Since 2.0.0 Photos is the plugin MediaKit. Where this page names a file,
> function or test of Photos, look for it there. What CommunityKit still does
> about photos is in [photos-elsewhere.md](../features/photos-elsewhere.md).

Developer notes for layer 5 of [`../foundation.md`](../foundation.md): the
buttons under activity entries ("entry actions") and the tools of the post
form ("composer tools"), registered once and printed correctly with
BuddyPress's Legacy and Nouveau template packs and with Buddy Classic.

| File | What |
| --- | --- |
| `includes/core/ui/load.php` | Requires the three files below; hooks the assets on `wp_enqueue_scripts` (1: register, 20: enqueue) |
| `includes/core/ui/ui-functions.php` | `communitykit_ui_flavour()`, `communitykit_ui_is_screen()`, `communitykit_ui_enqueue_for()`, the assets |
| `includes/core/ui/entry-actions.php` | `communitykit_register_entry_action()` and printing on `bp_activity_entry_meta` / `bp_activity_comment_options` |
| `includes/core/ui/composer-tools.php` | `communitykit_register_composer_tool()` and the toolbar |
| `assets/js/entry-actions.js` | `communityKit.entryActions` (handle `communitykit_entry_actions`) |
| `assets/js/composer.js` | `communityKit.composer` (handle `communitykit_composer`, in the footer, where a toolbar is printed or a script that needs the text field loads) |
| `assets/css/ui.css` | Default look of the layer's own buttons (handle `communitykit_ui`) |

## What each pack does, and how the layer hides it

| | bp-legacy (default theme) | Nouveau (default theme) | Buddy Classic (bp-legacy, `add_theme_support( 'communitykit' )`) |
| --- | --- | --- | --- |
| Entry buttons hook | `bp_activity_entry_meta` in `activity/entry.php`, inside `div.activity-meta` | `bp_activity_entry_meta` inside `bp_nouveau_activity_entry_buttons()` (also inside `div.activity-meta`) | the theme's `entry-default.php` / `entry-wall.php` fire `bp_activity_entry_meta` |
| Reply buttons hook | `bp_activity_comment_options` in `activity/comment.php` (`div.acomment-options`) | `bp_activity_comment_options` in `bp_nouveau_activity_comment_buttons()` | as bp-legacy |
| Button markup (layer's default) | `<a class="button bp-secondary-action …">Label</a>`; replies a plain `a.bp-secondary-action` | `<div class="generic-button"><a class="button bp-secondary-action bp-tooltip …" data-bp-tooltip><span class="dashicons …"></span><span class="bp-screen-reader-text">Label</span></a></div>`; replies `<div class="generic-button"><a class="bp-secondary-action …">Label</a></div>`, like its Reply and Delete | as bp-legacy; an action with `theme_prints` is left out |
| Stream | printed with the page; "Load more" and new posts come by AJAX | the whole stream comes by AJAX after the page | as bp-legacy |
| Assets of an action | the `enqueue` callback runs when the action is first printed; `script`/`style` load with the page | everything loads with the page (`communitykit_ui_enqueue_assets()`): nothing can wait for the first button | as bp-legacy |
| Post form | printed with the page and kept | built in the browser from `BP_Nouveau.activity` when first used, built anew after every post or when closed; `bp_activity_post_form_options` is printed into the `tmpl-activity-post-form-options` template, but only if that hook has a callback | the theme's form, with an icon area that fires `buddy_classic_activity_post_form_icons` |
| Toolbar | `div.communitykit-photo-tools` on `bp_activity_post_form_options`, the tools as links with the pack's `button` class | the same place, inside Nouveau's `#whats-new-options`, the tools as `<button>`s | the theme's `#whats-new-icons` (no wrapper), `<button>`s |
| Toolbar with the Rich Text Editor's "Tidy tools layout" | on the greeting's line, above the text (`communitykit_ui_print_toolbar_here()`), `<button>`s | the same element, as one line under the text with "Post in" and Post Update | the same element, at the end of the greeting's line |
| Sending | legacy JS posts `post_update` with chosen fields | Nouveau serialises the form's own fields into `post_update` | as bp-legacy (the theme's JS) |
| Answer | HTML, or `-1…` for a refusal | JSON, `success: false` for a refusal | as bp-legacy |

`communitykit_ui_flavour()` (filter `communitykit_ui_flavour`) answers
`theme`, `nouveau` or `legacy`. The layer adds its four hooks only when the
first action or tool registers, so a site without any keeps exactly the
hooks BuddyPress has (Nouveau decides from `has_action()` whether its form
gets an options area at all).

**One toolbar per form.** The fallback toolbar on
`bp_activity_post_form_options` stands down for a form that fired
`buddy_classic_activity_post_form_icons`, while the theme integrates
CommunityKit: the rule the photo uploader had since 1.1.0, now for every
tool. A child theme's copy of bp-legacy's or BuddyBoss 4.x's form (no
icon action) still gets the fallback.

**Printing the toolbar somewhere else.** A module that lays the form out
anew calls `communitykit_ui_print_toolbar_here( $css_class )` inside the
`<form id="whats-new-form">`, before its `bp_activity_post_form_options`
(the Rich Text Editor does on bp-legacy's `bp_before_activity_post_form`,
`includes/rich-text/rich-text-layout.php`). It prints the same
`div.communitykit-photo-tools` with the same tools and assets, plus the
given classes, and the fallback on `bp_activity_post_form_options` then
stands down for that form: still one toolbar per form, and a form whose
template never fires the early hook (a child theme's copy) keeps the
toolbar in the old place. It returns false and marks nothing when the
member gets no tool. Call it only where the fallback would print: not with
Buddy Classic's icon area, never into Nouveau's form templates. The tools
printed this way are `<button>`s, also in bp-legacy: the module that places
them gives them their look.

**The tidy line.** With the Rich Text Editor on and its "Tidy tools layout"
setting on (the default), the tools sit on one line as links with an icon and
a name, in each pack in the place the table above gives. The layer's markup
and events stay the same; a script moves what a tool puts right after the
toolbar (a panel, the photo queue) under the text. So a tool must not count on
where its button is: open a panel from `ctx.tool`, and give the tool an icon
and, when its label is a sentence, a short name (filter
`communitykit_rich_text_tools_layout_labels`). Details:
`docs/features/rich-text.md` of CommunityKit Pro, "The tools' layout".

**The toolbar's class.** The fallback toolbar keeps the class
`communitykit-photo-tools` it had when the uploader was its only content:
Buddy Classic's `css/extras.css` and child themes style it (AGENTS.md,
"CSS classes and ids are shared with the theme").

## Adding an entry action: a Bookmark toggle

PHP, in the module's loader (`bp_include` or later; the module's
`communitykit_bookmarks_*` functions are imaginary):

```php
communitykit_register_entry_action(
	'bookmark',
	array(
		'label'         => __( 'Bookmark', 'communitykit-for-buddypress' ),
		'label_pressed' => __( 'Bookmarked', 'communitykit-for-buddypress' ),
		'icon'          => 'star-empty',        // Nouveau shows the icon, the text for screen readers
		'where'         => 'activity',           // or 'comment', 'both'
		'order'         => 40,                   // Edit 10, Album 20, Tag 30
		'module'        => 'bookmarks',          // printed only while it is active
		'show'          => function ( $activity, $user_id ) {
			return $user_id > 0 && 'activity_update' === $activity->type;
		},
		'pressed'       => function ( $activity, $user_id ) {
			return communitykit_bookmarks_has( $user_id, (int) $activity->id );
		},
		'count'         => null,                 // or callable( $activity ): int
		'attributes'    => function ( $activity ) {
			return array( 'data-nonce' => wp_create_nonce( 'communitykit_bookmark_' . $activity->id ) );
		},
		'script'        => 'communitykit_bookmarks', // registered by then; loaded where entries can appear
	)
);
```

The button carries `data-communitykit-action="bookmark"`, `data-activity-id`,
`data-communitykit-context` (`activity` or `comment`), `role="button"`,
`aria-pressed`, and the labels as `data-label` / `data-label-pressed`.

Script (`communitykit_bookmarks`, depending on `communitykit_entry_actions`):

```js
communityKit.entryActions.on( 'bookmark', function ( button, activityId ) {
	var pressed = 'true' !== button.getAttribute( 'aria-pressed' );
	communityKit.entryActions.toggle( button, pressed ); // label, aria-pressed, is-pressed, tooltip
	fetch( ajaxurl, { method: 'POST', body: new URLSearchParams( {
		action: 'communitykit_bookmark', activity_id: activityId,
		nonce: button.getAttribute( 'data-nonce' ), on: pressed ? '1' : '0'
	} ) } ).then( function ( r ) { return r.json(); } ).then( function ( json ) {
		if ( ! json.success ) {
			communityKit.entryActions.toggle( button, ! pressed ); // put it back
		}
	} );
} );
```

The handler is delegated from the document, so entries that arrive later
(Nouveau's stream, "Load more", a new post) need nothing more.
`toggle( button, pressed?, count? )` flips the state when `pressed` is not
a boolean and sets the count when it is a number.

Buttons whose markup themes already style use `render`
(callable( `$activity`, `$where`, `$flavour` ): string) instead: the layer
still decides where, when, in which order and for which module, and the
callback prints the exact markup. Edit, Album and Tag do this. An action
Buddy Classic prints in its own templates sets `theme_prints => true`.

### Who may use it, and taking back

Since 1.7.0 an action or a tool with a `module` also asks
`communitykit_member_can_use( $module )` (Who Can Use What,
in CommunityKit Pro): a member whose role may not use the module
gets no button. Photos' items are the exception: they ask Photos' own permission
function, because one of them also holds "Remove tag". The handler behind a button
asks again.

A button that also takes something back (Unfollow, Unsave, Unpin) has the argument
`undo`, a callable like `show`: the member keeps the button while it answers true.
It then carries `data-communitykit-undo="1"`. After the request succeeded the script
calls `communityKit.entryActions.undone( button )`, which removes the button once it is
no longer pressed, and leaves every other button alone.

On a post that waits for approval every entry action is hidden, except the ids in the
filter `communitykit_waiting_entry_actions`; for a suspended member, except those in
`communitykit_suspended_entry_actions`.

## Adding a composer tool: an Emoji picker

```php
communitykit_register_composer_tool(
	'emoji',
	array(
		'label'  => __( 'Add an emoji', 'communitykit-for-buddypress' ), // screen-reader text when there is an icon
		'icon'   => 'smiley',
		'order'  => 20,                                   // the photo uploader is 10
		'module' => 'emoji',
		'show'   => function ( $context ) {               // 'post'
			return is_user_logged_in();
		},
		'script' => 'communitykit_emoji',                 // depends on communitykit_composer
	)
);
```

The layer prints `<button type="button" class="communitykit-composer-tool
communitykit-composer-tool--emoji" data-communitykit-tool="emoji"
aria-expanded="false">` with the icon and label in the toolbar of every
post form.

In bp-legacy's own place for the tools it prints `<a href="#" role="button"
class="button communitykit-composer-tool …">` instead, because that pack
styles links and submit inputs as buttons in its forms, never a `<button>`.
`composer.js` stops the link's `#` and lets Space press it. So find a tool by
`[data-communitykit-tool="emoji"]` or `ctx.tool`, never by `button`. A tool
with its own `render` gets this as its third argument, `$links`
(callable( `$context`, `$flavour`, `$links` ): string), and prints the same
kind of link when it is true (the photo uploader does).

```js
var picked = '';
communityKit.composer.register( 'emoji', {
	onOpen: function ( ctx ) {           // the toolbar is in the form (each time with Nouveau)
		if ( ctx.tool ) {
			ctx.tool.addEventListener( 'click', function () { /* open the picker, then communityKit.composer.field( ctx.form ).insertText() */ } );
		}
	},
	onSubmit: function ( data, ctx ) {   // the update is being sent
		data.communitykit_emoji_used = picked;   // added unless the request has it already
		ctx.state.picked = picked;               // kept until onPosted/onReset of this post
	},
	onPosted: function ( response, ctx ) {}, // response: Nouveau's JSON or Legacy's HTML
	onReset: function ( ctx ) { picked = ''; } // after a post, or Nouveau closed the form
} );
```

When the events fire:

- `onOpen( ctx )`: Legacy and Buddy Classic when the page is ready and again
  after each post; Nouveau each time it builds the form (first use, after
  each post). A tool registered after its toolbar appeared gets it at once.
- `onSubmit( data, ctx )`: before every `post_update` request from a page
  with the post form (also when the member gets no toolbar). Keys of `data`
  are added to the request unless it has them (Nouveau already sends every
  field inside the form); an array value adds one field per item (name it
  `field[]`).
- `onPosted( response, ctx )` then `onReset( ctx )`: after a successful
  answer; not after a refusal.
- `onReset( ctx )` also when Nouveau removes an open toolbar without a post.

`ctx` is `{ id, form, toolbar, tool, pack, state }`; `state` is the same
object from `onSubmit` to `onPosted`/`onReset` of one post, which matters for
Nouveau, whose form (and toolbar) is already gone when the answer arrives.

## The text field

A tool that reads or writes what the member types (Emoji, Mentions, Link
Previews, anything new) goes through the text field, never the textarea:
the Rich Text Editor (in CommunityKit Pro) puts its own surface
over the textarea, which then stays hidden and only holds what is sent.

```js
var field = communityKit.composer.field( textareaOrElementInsideItsForm );
```

returns one object per textarea (the same object every time, also for an
element inside the same form or the editor's surface). Without an editor
it is an adapter over the plain textarea, always available (in
`composer.js`, also with the Rich Text Editor off); where an editor took the
textarea over, every call goes to the editor. It asks again on each call,
so a tool may keep the object.

| | |
| --- | --- |
| `el` | The focusable text element: the textarea, or the editor's surface. Position things against it, listen for `keydown` on it |
| `textarea` | The plain text box that holds what is sent |
| `rich` | `true` while an editor has it |
| `getText()` | The text as typed, without tags; lines separated by newlines |
| `getStored()` | What is sent (with an editor: the stored form, e.g. `<strong>`) |
| `isEmpty()` | Nothing but white space |
| `focus()` | Focus, keeping the caret (or at the end) |
| `insertText( text )` | At the caret, replacing a selection; the caret ends after it; fires the change |
| `textBeforeCaret( maxChars )` | The text before the caret on the caret's line (at most `maxChars`) |
| `replaceBeforeCaret( chars, text )` | Replaces the `chars` characters before the caret with `text` (a mention) |
| `caretRect()` | Viewport rectangle of the caret (`left`, `top`, `bottom`, `height`), inside the field |
| `onChange( fn )` | Several listeners; `fn( field )` after every change (typing, a tool, a reset); returns a function that removes it |
| `links()` | The web addresses in the text: typed ones and the addresses of links, without duplicates |
| `keepCaret()` | Remembers the caret (or selection) now and returns a function that focuses the field and puts it back: for a tool that takes the focus (the emoji picker's search field) and writes afterwards |

**A tool must never any more**: read or write `textarea.value`, read
`selectionStart`/`selectionEnd` or call `setRangeText()`, or listen for
`input`, `keyup` or `focus` on the textarea to follow the text (with an
editor the textarea never has focus and its caret is meaningless). Listen
with `field.onChange()`, and for keys on `field.el`.

A module that replaces a textarea registers a provider, called with the
textarea, returning its field (an object with the methods above) or null:

```js
communityKit.composer.fieldProvider( function ( textarea ) {
	return myEditors.get( textarea ) || null;
} );
```

Example, a mention list:

```js
communityKit.composer.register( 'mentions', {
	onOpen: function ( ctx ) {
		var field = communityKit.composer.field( ctx.form );
		field.onChange( function () {
			var m = /@(\w*)$/.exec( field.textBeforeCaret( 40 ) );
			if ( m ) {
				showList( m[ 1 ], field.caretRect() );   // viewport coordinates
			}
		} );
		pick = function ( name ) {
			field.replaceBeforeCaret( m[ 0 ].length, '@' + name + ' ' );
		};
	}
} );
```

How the plain adapter works: `insertText()` and `replaceBeforeCaret()` use
`setRangeText()` and fire `input` on the textarea; `caretRect()` measures a
hidden copy of the text with the textarea's font and padding; `onChange()`
listens for `input` on the textarea, which the editor also fires after each
of its changes, so a listener added before an editor attached keeps
working. Tested in `tests/e2e/specs/feature-rich-text.spec.js` ("the text
field layer").

## What is printed

The layer prints the markup of entry actions and composer tools (from `communitykit_ui_entry_action_markup()` or a `render` callback) through `wp_kses()` with `communitykit_allowed_html()`, at the moment it echoes it (since 4.0.0). That list is what a post may hold plus the parts of an interface: `button`, `input`, `select`, `textarea`, `label`, `form`, `details`, `dialog`, small inline SVG icons, and on every tag `class`, `id`, `style`, `title`, `role`, `hidden`, `tabindex`, `data-*` and the `aria-*` attributes. A `render` callback that needs another tag or attribute adds it with the filter `communitykit_allowed_html`; anything else is taken out. A `<script>` never passes: a tool's script is an enqueued file.

## Assets

The rule: a script loads only on pages that need it, which is where 1.4.0
loaded the moved buttons' scripts.

- **Composer tools** load when their toolbar is printed
  (`communitykit_ui_composer_tools_html()`): `composer.js` (footer), and
  each printed tool's `script`, `style` and `enqueue` callback. bp-legacy
  prints the form in the page and Nouveau prints its form templates on
  `wp_footer` 10, both before the footer scripts are printed at 20, so
  this works in every pack. A page without a post form, or a visitor,
  loads none of it.
- **Entry actions**: the layer registers its handles on `wp_enqueue_scripts`
  priority 1 and, at 20, for logged-in members on the screens where entries
  can appear (`communitykit_ui_is_screen()`: BuddyPress pages and the Photos
  screens; filter `communitykit_ui_is_screen`), enqueues `entry-actions.js`
  and `ui.css` when an action without `render` is active, and every active
  action's `script`/`style`. Entries come by AJAX ("Load More", a new post,
  all of Nouveau's stream), so these cannot wait for the first button.
- `communitykit_ui_enqueue_for( $handle, 'script'|'style' )` adds any other
  handle to the entry screens. Emoji (reply forms, the edit box), Mentions,
  Hashtags' suggestions and Link Previews load this way and depend on
  `communitykit_composer`, so with one of them on `composer.js` is there for
  members on every screen with entries, also without a post form.

Measured with both packs, as an admin and as a visitor, with the new modules
off: `composer.js` loads
on the activity directory, a profile, the Photos tab and a group, and not
on a profile's Friends tab, a page, the front page, or for visitors.
`photos.js` loads exactly as in 1.4.0.

## What moved onto the layer

| Button | Registration | Markup |
| --- | --- | --- |
| Edit (posts and replies) | entry action `edit`, `where` both, order 10, module `edit_activity`, `show` = `communitykit_edit_activity_user_can()`, `enqueue` = `communitykit_edit_activity_enqueue()` | `communitykit_edit_activity_button_html()`: the pack's link in bp-legacy and Nouveau (there a pencil icon under a post), the 1.2.0 `<button>` in Buddy Classic |
| Album | entry action `photos-album`, order 20, module `photos` | `communitykit_photos_album_move_button()` |
| Tag friends / Remove tag | entry action `photos-tag`, order 30, module `photos` | `communitykit_photos_tag_buttons()` |
| "Add Photos" in the post form | composer tool `photos`, order 10, no module (its file only loads while Photos is active, and the uploader always printed when it was) | `communitykit_photos_post_form_button_html()` (`#whats-new-pic`, a link in bp-legacy's own place, else a `<button>`) |

Registered on the layer since, next to these (1.6.0):

| Button | Registration | Markup |
| --- | --- | --- |
| Change who can see this (Post Audience) | entry action `audience`, `where` `activity`, order 35 (after Edit, Album and Tag), module `audience`, icon `visibility`, `show` = `communitykit_audience_edit_action_shown()` (the author's own post in the profile or a public group, only when Edit Activity's form is not available for it; no query), `enqueue` = `communitykit_audience_edit_enqueue()` | the layer's own: the pack's link in bp-legacy and Buddy Classic, an eye icon with a tooltip in Nouveau; `assets/js/audience-edit.js` opens the list under the post's text (`docs/features/audience.md`, "Changing it afterwards") |

The orders reproduce the order the hooks had (Edit Activity was set up
before the Photos files loaded, then albums, then tags). The old print
functions stay, unhooked, for themes that call them;
`communitykit_nouveau_edit_activity_assets()` too (the layer now loads
every action's assets with the page in Nouveau). `photos.js` sends the post
form's photo ids and the album field from the composer's `onSubmit` and
empties the uploader in `onPosted`. It is enqueued exactly as in 1.4.0 (no
dependency on `communitykit_composer`) and registers with the composer on
DOM ready, once the footer's `composer.js` is there; a page without a post
form has no composer and needs none.

## Not covered yet

- **The reply form's tools.** The reply forms' small uploaders
  (`bp_activity_entry_comments`) are not a toolbar and keep their own path
  in `photos.js` (`new_activity_comment`). There is no `comment` context for
  composer tools: Emoji adds its own button to reply forms and the edit box
  (`docs/features/emoji.md`), and the lists of Mentions and Hashtags need none
  (`assets/js/suggestions.js`). All of them write through the text field.
- **bbPress forms** (topics and replies) and the in-place edit form of Edit
  Activity: no toolbar.
- **A known 1.4.0 race, not fixed here.** On Nouveau's activity directory,
  `photos.js` moves each reply form's small uploader next to its text field
  on every jQuery `ajaxSuccess`, but Nouveau injects the stream after the
  `activity_filter` request's `ajaxSuccess` has fired. The uploaders are
  placed only if another AJAX answer (a heartbeat, say) arrives later, so
  where they end up depends on timing. 1.4.0's code behaves the same way;
  placing them from a MutationObserver would fix it.

## Tests

- `tests/integration/core/test-ui.php`: registration, order, `show`,
  inactive modules, the markup per flavour, toggles, `theme_prints`, the
  one-toolbar rule, the assets. The toolbar printed elsewhere
  (`communitykit_ui_print_toolbar_here()`):
  `tests/integration/features/test-rich-text-layout.php`.
- `tests/e2e/specs/core-ui.spec.js`, with a test-only entry action and
  composer tool (`tests/e2e/fixtures/core-ui-items.php` and `.js`, which
  the spec copies into `mu-plugins` for its run and removes; inert unless
  the option `bc_e2e_core_ui` holds a time in the future). It covers the
  action on posts and replies (aria-pressed, label, stored, after Edit,
  Load More, a new post, not for visitors); the tool in the toolbar each
  time the form opens, its field on the server, `onPosted`/`onReset`, a
  second post, phone width; the moved Edit, Album, Tag and Add Photos
  buttons working end to end; and Buddy Classic's icon area (Legacy only).
- `tests/e2e/snapshots/` (own config, not in the suite): the before/after
  markup and screenshots of the moved buttons.
