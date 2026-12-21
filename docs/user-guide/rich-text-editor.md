# Rich Text Editor

> **Important:** This feature is part of the add-on Buddy Extras Pro, not of Buddy Extras itself. See [Buddy Extras Pro](pro.md).

Members can make words bold or italic, add links, lists and quotes in their posts and replies. The post box looks exactly as before: there is no row of buttons. Select some text and a small strip of format buttons appears right above it. This page covers switching it on, formatting text, links, replies and editing, phones, the new place of the post form's tools, and what happens to formatted posts later.

> **Note:** The Rich Text Editor is marked **Experimental**. It is off until the site owner switches it on, also on sites that update from an older version.

## Switch it on

1. Go to **Settings > Buddy Extras > Features** and switch on **Rich Text Editor**. Save.
2. Open **Settings > Buddy Extras > Rich Text Editor** to choose where the editor works. Everything is on by default:
   - **Post forms**: the post form on the activity page, profiles, groups and Walls.
   - **Reply forms**: the reply field under each post.
   - **Edit box**: Edit Activity's edit box, while Edit Activity is on.
   - **Hint under the post form**: the line "Select text to format it. Type - for a list, > for a quote." under the open post form.
   - **Formatting help button**: **Formatting help** under the post form and the **?** in reply fields and the edit box. See [Formatting help](#formatting-help).
   - **Tidy tools layout**: puts the post form's tools (Emoji, GIF, Poll) on one line with the text box. See [The tools in the post form](#the-tools-in-the-post-form).

![The Rich Text Editor page: the switches for post forms, reply forms, the edit box, the hint, the formatting help button and the tidy tools layout, all on, and the Good to know list](images/settings-rich-text-editor.png)

The editor needs the BuddyPress Activity component. Members without JavaScript keep the plain text box.

## Format text

1. Write your post as usual.
2. Select the words you want to format: drag over them, double-click a word, or hold **Shift** and use the arrow keys.
3. A strip of buttons appears above the selection (below it when there is no room above, under the admin bar or a header that stays at the top): **Bold**, **Italic**, **Strikethrough**, **Code**, **Link**, **Bulleted list**, **Numbered list** and **Quote**.
4. Click a button. A button that is already on for the selected text looks pressed; click it again to take the format off.

![The post form with "Meet at 9:00" selected and the strip of eight format buttons above it](images/rich-text-strip.png)

The strip goes away when you click elsewhere in the text. It never takes the cursor away from your text while you type.

### Shortcuts

Use **Cmd** on a Mac and **Ctrl** on other computers.

| Format | Shortcut |
| --- | --- |
| Bold | Cmd/Ctrl + B |
| Italic | Cmd/Ctrl + I |
| Strikethrough | Cmd/Ctrl + Shift + X |
| Code | Cmd/Ctrl + E |
| Link | Cmd/Ctrl + K |
| Bulleted list | Cmd/Ctrl + Shift + 8 |
| Numbered list | Cmd/Ctrl + Shift + 7 |
| Quote | Cmd/Ctrl + Shift + 9 |
| Undo | Cmd/Ctrl + Z |
| Redo | Cmd/Ctrl + Shift + Z (or Ctrl + Y) |

### Type to format

At the start of a line, type:

- `-` or `*` and a space to start a bulleted list;
- `1.` and a space to start a numbered list;
- `>` and a space to start a quote.

Press **Enter** on an empty list item or quote line to leave the list or quote. If the list started when you did not want one, **Undo** brings back the characters you typed.

### Formatting help

Under the open post form a short line says "Select text to format it. Type - for a list, > for a quote." Next to it, **Formatting help**, in the theme's link colour, opens a panel with every format, its shortcut and what to type. Close it with the **×** or **Escape**.

The site owner can switch off the hint and the button separately, under **Settings > Buddy Extras > Rich Text Editor**:

- **Hint** off: the button stays, alone at the end of the line under the form.
- **Formatting help button** off: the hint stays without it, and reply fields and the edit box have no **?**. The shortcuts, typing to format and **Alt + F10** work as before.
- Both off: nothing under the post form; inside reply fields only the emoji button is left.

![The post form with the Formatting help panel open under it, listing the eight formats, their shortcuts and what to type](images/rich-text-help.png)

### With the keyboard

- **Alt + F10** moves from the text into the strip. Move between the buttons with the arrow keys, **Home** and **End**; press **Enter** or **Space** to use one.
- **Escape** goes back to the text, with your selection kept.
- **Tab** always leaves the text box as usual.

Screen readers hear "Format buttons shown: Alt+F10" when the strip first appears, and which format went on or off.

## Links

1. Select the words that should become a link.
2. Click **Link** in the strip, or press **Cmd/Ctrl + K**. The strip turns into a link line with an address field.
3. Type or paste the address and click **Apply** (or press **Enter**). **Cancel** or **Escape** closes the line without a link.

![The link line open over the post form, with the address example.org/coast-path typed and the Apply button](images/rich-text-link.png)

A shortcut: copy a web address, select some text and paste. The selected text becomes a link to that address.

To change or remove a link, click into it. The link line opens with its address: change the address and click **Change**, or click **Remove link** to keep the words without the link.

Addresses can start with `http://`, `https://` or `mailto:`. An address typed without one, such as `example.org`, gets `https://`; an e-mail address becomes a `mailto:` link. Other kinds of address are refused, and the field says so.

## Posting

Click **Post Update** as always. The post shows in the stream with its formats:

![A post in the stream with "Meet at 9:00" in bold, a bulleted list of what to bring, a quote and a link](images/rich-text-post.png)

When you paste text from a web page, bold, italic, links and lists are kept and the rest (headings, colours, pictures, tables) becomes plain text. **Cmd/Ctrl + Shift + V** pastes as plain text.

## Replies and editing

Reply forms work the same way: select text in a reply and the strip appears. Instead of the hint line, a small **?** button inside the reply field, at the end of its first line, opens the formatting help. When the Emoji Picker is on for replies, its face button comes right after the **?**, at the very end, inside the field too. **Tab** reaches them in the same order. What you type never runs under them.

The strip's buttons are quiet: only a format that is on for the selected text is filled. With a theme whose buttons are filled (Buddy Classic's teal ones), the strip still shows them light, in the theme's colour.

![A reply being written under a post, with "Count me in!" in bold and the strip above the selected word "flask"; the ? and emoji buttons sit inside the field at its end](images/rich-text-reply.png)

When you edit a post or reply with Edit Activity, the edit box shows the formats as they look in the stream, and you change them the same way. It has the same **?** and emoji buttons inside the box, at the end of its first line, the emoji last.

![A formatted post open in the edit box, with its bold text, list, quote and link, the ? and emoji buttons at the end of its first line, and the Save and Cancel buttons](images/rich-text-edit.png)

Older posts that were written with HTML tags by hand open with those tags turned into the editor's formats (for example `<b>` becomes bold). Other tags the editor does not have are left out when you save the edit; their text stays. A post with a picture typed into its text opens in the plain edit box instead, so the picture is not lost.

## On a phone

On a phone the system's own copy and paste menu sits next to the selection, so the strip does not float there. While text is selected, the same buttons appear as a bar directly above the on-screen keyboard. The link line opens in that bar too. When the field you are writing in is low on the screen (a reply field), the page scrolls it up so the bar never covers it.

![The post form at phone width with "happy legs" selected and the bar of format buttons along the bottom of the screen](images/rich-text-phone.png)

The bar slides sideways if the buttons do not fit. It goes away when nothing is selected.

## The tools in the post form

While the Rich Text Editor is on, the post form's tools (**Emoji**, **GIF**, **Poll** and the tools of other plugins, such as **Add Photos** of Buddy Media) get a new, tidier place:

- **Buddy Classic theme**: the greeting starts the line and all the tools sit at its end, on that one line above the text: **Add an emoji**, **Add a GIF**, **Add a poll** and, with Buddy Media, **Add Photos**, as links with an icon and their full names in the theme's link colour (before, they were spread over three lines, the poll as a filled button). When the line is too narrow they show short names, then only their icons. On a phone they sit under the greeting, at its end, on one or two lines. A tool's panel (a GIF search, a poll, the photos you picked) opens under the text.
- **BuddyPress Legacy with any other theme**: the same arrangement as Buddy Classic, in your theme's style. The tools sit at the end of the greeting's line as links with an icon and a short name, whether the form is open or not. Clicking a tool while the form is folded opens the form. Under the text only **Post in** and **Post Update** remain. On a phone the tools take their own line under the greeting, and show only their icons when the names do not fit.

![The post form with BuddyPress Legacy and a default theme: Add Photos, Emoji and Poll at the end of the "What's new, Alice?" line, the text below](images/rich-text-legacy.png)

- **BuddyPress Nouveau**: when the form is open, one line under the text holds the tools at its start and **Post in**, **Cancel** and **Post Update** at its end. Panels that tools open (the photo queue, the GIF search) appear between the text and that line. When the line is too narrow for the names, the tools show only their icons; their names show when you point at them. On a phone the tools, **Post in** and the buttons each take a line of their own.

![The open Nouveau post form: the text, then one line with the Add Photos, Emoji and Poll icons at its start and Post in, Cancel and Post Update at its end](images/rich-text-nouveau.png)

To keep the tools where they were, switch off **Tidy tools layout** under **Settings > Buddy Extras > Rich Text Editor**. Switching the module off also puts every form back exactly as it was.

## When the module is switched off

Formatted posts and replies stay formatted: they are stored as ordinary HTML that BuddyPress already allows in posts. They look the same, with their bullets and quote lines. The post box is the plain text box again, and the tools are back in their old place.

## Notification e-mails

E-mails about a post (a mention, a reply) are plain text, so they show the words without the formats. Lists and quotes are kept on lines of their own, so the text still reads well. A link shows its words, not its address.

## Good to know

- The editor has eight formats. There is no underline, no headings, no colours or text sizes, no lists inside lists, and no pictures inside the text (members add pictures to a post with the plugin Buddy Media).
- The editor takes its look from your theme's own text box: font, colours, border and focus ring.
- The [Emoji picker](emoji-picker.md), [Mentions](mentions.md) and [Link Previews](link-previews.md) work in the editor: an emoji goes in where your cursor is, the mention list opens at the cursor, and a link made with the link line gets its preview card.
- With the Mentions module off, BuddyPress's own list of names does not open in the editor. A typed `@name` is still linked and the member is still notified when the post is saved.
- Text written right to left works: each line takes its direction from its own text.
- The editor has been tested in Chrome and Chromium-based browsers. Safari, Firefox and real phones have not been tested yet.
