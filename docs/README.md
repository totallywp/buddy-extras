# docs

Nothing in this folder ships in the release zip (`/docs` is in `.distignore`), so the screenshots here do not add to the download.

| Path | What |
| --- | --- |
| `user-guide/` | The user guide for site owners and members: one page per topic, screenshots in `user-guide/images/`. Start at [user-guide/README.md](user-guide/README.md). Published at [totallywp.com/docs/product/buddy-extras/](https://totallywp.com/docs/product/buddy-extras/) |
| `media-inventory.md`, `media-parity.md` | Developer notes: what BuddyBoss Media did, and how Photos matched it before it became Buddy Media (history) |
| `edit-activity-and-tabs.md` | Developer notes: Edit Activity and Profile & Group Tabs, and the settings copied from the plugins they replace |
| `foundation.md`, `foundation/` | Developer notes: the contract of the shared layers (modules, relations, visibility, notifications, interface, safety) and one page per layer |
| `features/` | Developer notes: one page per feature module (how it works, decisions, stored names), among them `audience.md` (Post Audience, 1.6.0), `member-privacy.md` (Member Privacy, 1.6.0), `photos-elsewhere.md` (what is left here of Photos, which Buddy Media runs) and `photos-library.md` (photos stay private while no plugin shows them). Nine pages say "Moved": those modules, and the notes that are kept up, are in Buddy Extras Pro |
| `pro.md` | Developer notes: what is free and what is in Buddy Extras Pro, how the two plugins meet, and what happens without Pro |
| `ROADMAP.md` | The plan of record: every backlog row with its status, phase and module |

## Writing the user guide

The pages in `user-guide/` are also published on totallywp.com, where a strict converter turns each one into WordPress blocks and stops at anything it does not know. Keep to this subset of Markdown:

- One `# Title` on the first line, then `##` and `###` headings. Nothing deeper.
- Paragraphs, bullet lists and numbered lists (one level of nesting at most), tables, fenced code blocks.
- Notes as block quotes that start with a bold label: `> **Note:**`, `> **Tip:**` or `> **Important:**`.
- Inline: bold, italic, code and links. No raw HTML, no horizontal rules, no footnotes.
- A screenshot stands on its own line between two paragraphs: `![What it shows](images/name.png)`. Each picture is used on one page only, and every file in `user-guide/images/` is used by a page.
- Link to a page of this guide by its file name (`[Reactions](reactions.md)`, with `#heading-anchor` if needed), and to a page of the other guide by its full GitHub address.

The guide is written for site owners and members, not for developers: on-screen labels in bold and spelled as on screen, no function names or file paths, except on the pages meant for developers. Check every label, default and behaviour against the code before you write it down.

Screenshots are PNG files, at most 1600 pixels wide, taken on a demo site with made-up members. When a change alters a screen or a behaviour the guide describes, update the page and its picture in the same pull request. A new page also needs a line in `user-guide/README.md`.
