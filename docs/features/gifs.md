# GIF Picker (`gifs`)

> **Moved.** This module is in CommunityKit Pro (`totallywp/communitykit-pro`) since the split ([`../pro.md`](../pro.md)), and
> its notes are kept up there. This copy is not.

Developer notes for roadmap row `CMP-05` (GIF picker integration with an
optional provider). Experimental, off by default, and off until the site
owner enters their own API key. Members' guide: [`../user-guide/gifs.md`](../user-guide/gifs.md).

## Files

| File | What |
| --- | --- |
| `includes/gifs/module.php` | Registration: settings, the `gifs-api-key` requirement, tab, loader |
| `includes/gifs/interface-communitykit-gif-provider.php` | `CommunityKit_Gif_Provider`: `id()`, `search()`, `trending()`, `get()`, `attribution()`, `media_hosts()` |
| `includes/gifs/class-communitykit-gif-provider-giphy.php` | GIPHY's v1 API |
| `includes/gifs/gifs-functions.php` | The provider, cleaning, the cached search, the member limit, storage on a post, the markup, the privacy text (loaded whenever BuddyPress is active) |
| `includes/gifs/gifs-front.php` | While active: the composer tool `gif`, the AJAX search, saving, printing |
| `includes/gifs/gifs-settings.php` | The settings page, with the privacy note |
| `assets/js/gifs.js`, `assets/css/gifs.css` | The picker panel; the look of the panel and of a post's GIF |

## Stored names

| Name | Kind | What |
| --- | --- | --- |
| `gifs`, `gifs_api_key`, `gifs_rating` (`g`/`pg`/`pg-13`/`r`, default `g`), `gifs_rate_limit` (int, per 10 minutes, default 60) | keys of `communitykit_settings` | The switch and settings |
| `communitykit_gif` | activity meta | The post's GIF: `provider`, `id`, `title`, `url`, `still`, `preview`, `width`, `height`, `page`, `credit` |
| `communitykit_gifs_<md5>` | transient | A search or trending answer (an hour; trending ten minutes; filter `communitykit_gifs_cache_ttl`) |
| `communitykit_gifs_rate_<user id>` | transient | The member's search count |

No table, no option of its own. The key lives in `communitykit_settings` with
the other settings (deleted with them on uninstall with "delete data").

## How it works

- **Off until there is a key.** The `requires` callback adds `gifs-api-key`
  while the key is empty, so the module is not active (nothing hooked,
  nothing loaded) and the note on its settings page says why
  (`requirement_labels`). The tool's `show` also asks for a provider.
- **The provider sits behind `CommunityKit_Gif_Provider`.** GIPHY ships;
  `communitykit_gifs_provider` filters it (another implementation, or null).
  Every GIF has the same shape (see the interface's header).
- **Searches go through the site.** The picker posts to
  `admin-ajax.php?action=communitykit_gifs` (nonce `communitykit_gifs`,
  logged-in members who are not spammers, the member limit, which counts
  every search). The server calls GIPHY with the key, the words (tidied, at
  most 50 characters), `limit` 24, `offset`, the rating and the site's
  language, and nothing about the member (no `random_id`, no address). The
  answer is cleaned and cached per words, offset, rating and language.
- **Cleaning** (`communitykit_gifs_clean()`): the id to `[A-Za-z0-9_-]`, the
  title as plain text (140 characters), sizes as integers, and every picture
  address `https` on one of the provider's CDN hosts
  (`media_hosts()`, filters `communitykit_gifs_media_hosts` and
  `communitykit_gifs_media_schemes`); a GIF that fails is dropped.
- **Saving.** The form sends only `communitykit_gif_id` (composer
  `onSubmit`). On `bp_activity_add` for the member's own `activity_update`,
  `communitykit_gifs_attach()` looks the GIF up again at the provider by id
  (`/v1/gifs/{id}`), refuses it when its rating is above the site's, cleans
  it and stores it in `communitykit_gif`. Addresses from the browser are
  never stored. The meta goes with the post (BuddyPress deletes an
  activity's meta).
- **Printing.** After the entry's text (`bp_activity_entry_content` in
  Legacy and Buddy Classic, `bp_after_activity_entry_content` in Nouveau):
  `<figure><picture><source srcset="still" media="(prefers-reduced-motion:
  reduce)"><img src="animated" width height loading="lazy"
  referrerpolicy="no-referrer" alt="GIF: title"></picture><figcaption>Powered
  by GIPHY</figcaption></figure>`. The browser picks the still frame for
  members who ask for reduced motion, without a script; width and height
  reserve the space. The picker shows still frames too in that case.
- **bp-legacy's form folds away** on focusout when its text is empty and
  nothing in it is hovered; picking, removing or closing hides the element
  under the pointer, so the picker shows the form's options again after its
  own actions (`keepOpen()`, Legacy and Buddy Classic only).
- **The picker** (`gifs.js`): a region after the toolbar with a labelled
  search field (400 ms after typing stops), a grid of buttons (arrow keys,
  Home and End move, Enter or a click picks, Escape closes and returns focus
  to the tool, whose `aria-expanded` follows), a status line read by screen
  readers, "More GIFs", and GIPHY's attribution. The chosen GIF shows under
  the toolbar with "Remove GIF".

## Decisions

- **GIPHY**, not Tenor: free keys from GIPHY's developer dashboard, a plain
  v1 REST API, and an attribution rule that is simple to meet. The API was
  written against GIPHY's documented v1 endpoints (`/v1/gifs/search`,
  `/v1/gifs/trending`, `/v1/gifs/{id}`; `images.fixed_width`,
  `fixed_width_still`, `fixed_width_small`; ratings `g`, `pg`, `pg-13`,
  `r`; "Powered by GIPHY" attribution; GIFs shown from GIPHY's CDN). Its
  current documentation and terms could not be fetched from the
  environment the module was built in (web access was denied), so recheck
  them before the module leaves Experimental.
- **The key is never printed**, not even in the settings form: its field is
  empty and says a key is saved. The form sends `gifs_api_key` as
  `array( 'new' => …, 'remove' => '1' )`; the setting's cleaner keeps the
  saved key when `new` is empty, unless "Remove the saved key" is ticked. A
  plain string (from code) is cleaned as before. Never sent to members'
  browsers.
- **Replies get no GIF tool** (the interface layer has no reply toolbar yet;
  `docs/foundation/ui.md`, "Not covered yet").
- **A GIF needs text with it.** BuddyPress refuses an update without text
  before any plugin hook runs (in both packs); allowing GIF-only posts would
  need the placeholder approach Photos uses. Left out.
- **The member limit counts every search**, cached or not: it limits what a
  member can make the site do; the cache limits what the site asks GIPHY.

## Hooks added

Filters `communitykit_gifs_provider`, `communitykit_gifs_media_hosts`,
`communitykit_gifs_media_schemes`, `communitykit_gifs_cache_ttl`,
`communitykit_gifs_html`. AJAX `communitykit_gifs`.

## Privacy

`wp_add_privacy_policy_content()` on `admin_init` while the module is
switched on, with the text the settings page shows
(`communitykit_gifs_privacy_text()`): what is sent to GIPHY (search words
and the key, by the server), what is not (members' addresses and accounts
with searches), what the post stores, and that viewers' browsers load GIFs
from GIPHY's CDN.

## Tests

- `tests/integration/features/test-gifs.php` (stubbed HTTP; see its header).
- `tests/e2e/specs/feature-gifs.spec.js` (a must-use plugin answers GIPHY's
  API with pictures served by the site; see its header).
