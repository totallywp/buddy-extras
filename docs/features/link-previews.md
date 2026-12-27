# Link Previews (`link_previews`)

Developer notes for roadmap rows `CMP-06` (URL preview cards with safe,
bounded server-side retrieval) and `CMP-07` (rich video embeds). Experimental,
off by default. Members' guide: [`../user-guide/link-previews.md`](../user-guide/link-previews.md).

## Files

| File | What |
| --- | --- |
| `includes/link-previews/module.php` | Registration: settings, tab, loader |
| `includes/link-previews/link-previews-http.php` | Safe retrieval: the address checks, the pin, redirects, caps |
| `includes/link-previews/link-previews-parse.php` | Reading a page (Open Graph, Twitter card, `<title>`, meta description) |
| `includes/link-previews/link-previews-functions.php` | Cache, the picture copy, storage on a post, cleanup, the card's markup. Loaded whenever BuddyPress is active (a deleted post's picture goes with it, also while the module is off) |
| `includes/link-previews/link-previews-front.php` | While the module is on: saving, printing, the compose-time endpoint, "Remove preview", the composer tool |
| `includes/link-previews/link-previews-embeds.php` | `CMP-07`: the responsive box around BuddyPress's players |
| `includes/link-previews/link-previews-settings.php` | The settings page |
| `assets/js/link-previews.js`, `assets/css/link-previews.css` | The card while writing, "Remove preview" without a reload; the cards' and players' look |

## Stored names

| Name | Kind | What |
| --- | --- | --- |
| `link_previews`, `link_previews_images` (`local`/`remote`/`none`), `link_previews_deny` (host per line), `link_previews_rate_limit` (int, per 10 minutes) | keys of `communitykit_settings` | The switch and settings |
| `communitykit_link_preview` | activity meta | The card: `url`, `title`, `description`, `site`, `image` (remote mode), `file` (local mode, relative to the uploads folder) |
| `communitykit_link_preview_file` | activity meta | The copied picture's file again, alone, so "is another post still showing it" is one indexed count |
| `communitykit_link_preview_removed` | activity meta | The URL whose card the author removed (an edit does not bring it back) |
| `communitykit_lp_<md5(url)>` | transient | The per-URL cache: a card for a day, a failure (`array( 'error' => code )`) for an hour |
| `communitykit_lp_rate_<user id>` | transient | The compose-time limit: `count`, `start` |
| `uploads/communitykit/link-previews/<md5(picture url)>.<ext>` | files | Copied pictures, at most 800 px (GIFs untouched) |

No table, no option of its own. Transients expire; the uninstall does not list
them (the registry has no place for transient prefixes).

## CMP-07: what BuddyPress already does, and the one gap

Checked in BuddyPress 14.5.7 (`bp-core/classes/class-bp-embed.php`,
`bp-activity/bp-activity-filters.php`):

- **Posts and replies**: `BP_Embed` runs WordPress's autoembed on
  `bp_get_activity_content_body` (posts) and `bp_get_activity_content`
  (replies) when `bp_use_embed_in_activity()` / `..._replies()` are true (the
  default). A URL must be alone on its line, as in WordPress posts. The
  result is cached in activity meta `_oembed_<md5>`. Same in both packs (the
  HTML is made on the server; Nouveau only loads it by AJAX). Tested:
  `test-link-previews.php` (a post and a reply in the loop) and
  `feature-link-previews.spec.js` (posted from the form, both packs).
- **The Wall's forms and Edit Activity**: Wall posts are `activity_update`
  entries rendered through the same filters; Edit Activity answers with the
  entry template, so an edited post's new URL is embedded too. Read in the
  code, not covered by a test of its own.
- **Lazy loading**: `bp_core_add_loading_lazy_attribute()` (priority 10, after
  the embed at 8) adds `loading="lazy"` to the iframe. Nothing missing.
- **Responsive sizing: the gap.** The player keeps the provider's fixed
  `width`/`height` (YouTube: 500 by 281 from `wp_embed_defaults()`), so it
  overflows a 390 px phone and stays 500 px wide in a wider column. Neither
  pack's CSS has a rule for it. Fixed: `bp_embed_oembed_html` (priority 20)
  wraps any player with a numeric width and height in
  `<div class="communitykit-embed" style="aspect-ratio: W / H">`, whose CSS
  makes the iframe fill it. WordPress's own post embeds
  (`wp-embedded-content`, which size themselves) are left alone. The cache
  stores the raw HTML, so switching the module off removes the box at once.
- Not changed: on first display BuddyPress also runs oEmbed *discovery* on
  any URL that is not a known provider (`wp_oembed_get()` with discovery,
  through `wp_safe_remote_get()`). That is BuddyPress's behaviour, outside
  this module. A link to a WordPress post that BuddyPress embeds this way
  gets no card (the card printer skips URLs BuddyPress embedded on the page).

## CMP-06: how a card is made

1. **While writing** (`link-previews.js`, registered as the composer tool
   `link-preview` of the interface layer, with a `render` that prints a hidden
   marker instead of a button, so the toolbar, `composer.js` and the script
   load only where a post form is): 700 ms after typing stops (50 ms after a
   paste) the text goes to `admin-ajax.php?action=communitykit_link_preview`
   (POST, nonce `communitykit_link_preview`, logged-in members who are not
   spammers). The server picks the first URL that is not an embed and answers
   with the card's markup, which the script shows under `#whats-new-textarea`
   with a "Remove preview" button. Removing it sends
   `communitykit_link_preview_off=1` with the post (composer `onSubmit`),
   only while the removed link is still the one that would get the card.
   **While the site fetches**, `showLoading()` puts a card with
   `is-loading` in the same box as the request starts: the site's name from
   the address, a spinner, "Loading the link preview…" (read out: the box is
   `aria-live="polite"`), room for the picture unless pictures are off, and
   "Remove preview", which also stops the fetch. The card replaces it at
   about the same height; with no card, an error or no answer in 30 seconds
   the box goes. It opens once per link (`current.asked`): not for more text
   after the same link, whose fetch goes on, not for a removed link, not for
   a half-typed address. `firstUrl()` reads the link as the server does and
   skips links that become players with the server's own patterns
   (`communitykit_link_previews_embed_patterns()`, in the script's data as
   `embeds`), so a video link shows no box. Which link gets the card stays
   the server's answer. The animation stops with
   `prefers-reduced-motion: reduce`.
   The text is read through the interface layer's text field
   (`communityKit.composer.field()`, `docs/foundation/ui.md`): changes come
   from `field.onChange()`, whether there is an address at all from
   `field.links()` (typed ones and the addresses of links, so a link made
   with the Rich Text Editor's link line, whose address is only in its
   `href`, counts), and what is sent is `field.getStored()`: the text as
   typed without the editor, the stored form (`<a href="…">`) with it. The
   server then finds the same first address while writing as on save (it
   reads the stored form in document order; `links()` lists links before
   typed addresses). Without `#whats-new-textarea` the card goes after the
   visible element (`field.el`).
2. **Finding the address** (`communitykit_link_previews_urls()`): a regular
   expression over the text that stops at white space, quotes, back-ticks,
   `<`, `>` and backslashes, and drops trailing punctuation. Backslashes
   matter because at `bp_activity_add` the content is still slashed, as
   both packs send it: an editor link reaches it as `href=\"https://…\"`.
   The stored post is never changed. Tested in `test-link-previews.php`
   ("The Rich Text Editor's stored form").
3. **On save**: `bp_activity_add` for an `activity_update` whose author is
   the current user (filter `communitykit_link_previews_fetch_on_save`; an
   import or another plugin's activity fetches nothing) calls
   `communitykit_link_previews_attach()`. The card comes from the cache the
   compose request filled, so posting does not wait. After an Edit Activity
   edit (`communitykit_activity_edited`), the same function: a new first link
   gets its card, a link that went takes its card along, a removed card stays
   removed for that URL.
4. **Printing**: after the entry's text (`bp_activity_entry_content` in
   Legacy and Buddy Classic, `bp_after_activity_entry_content` in Nouveau),
   from meta only. **Nothing is ever fetched while a page is shown.**

"Remove preview" under a posted card is shown to its author (and to who may
delete the post): a link to `admin-post.php?action=communitykit_link_preview_remove`
with a per-post nonce, which works without JavaScript and comes back; the
script sends it by AJAX instead and removes the card without a reload.

The card is one link (`rel="nofollow ugc noopener"`) holding the picture
(decorative, `alt=""`, lazy, no referrer), the site name, the title and the
description; the picture box has a fixed 1.91:1 ratio, so nothing moves when
the picture arrives.

## Safe retrieval (`link-previews-http.php`)

`communitykit_link_previews_validate_url()` runs before **every** request,
including each redirect hop:

- `http` or `https` only (the scheme is checked before anything else, so
  `file:`, `gopher:`, `dict:`, `javascript:` are refused as schemes);
- no user or password in the URL; port 80, 443 or what WordPress's
  `http_allowed_safe_ports` filter allows (8080 by default);
- a host written as an address is checked as it is; a host name must be
  letters, digits and hyphens with a dot, and its last label must not be a
  number (`2130706433`, `0177.0.0.1`, `0x7f.1`, `127.1` are addresses in
  disguise that resolvers accept); `localhost`, `.local`, `.internal`,
  `.localdomain`, `.home.arpa` are refused by name;
- the name's A and AAAA records (`gethostbynamel()`, `dns_get_record()`; the
  filter `communitykit_link_previews_resolve` can answer instead, for tests)
  must **all** be public: `communitykit_link_previews_ip_is_public()` refuses
  private, loopback, link-local (169.254.169.254, cloud metadata), shared
  (100.64/10), documentation, benchmarking, multicast and reserved ranges in
  IPv4 and IPv6 (`::1`, `fc00::/7`, `fe80::/10`, `ff00::/8`, `2001::/23`,
  ...), and judges IPv4-mapped (`::ffff:a.b.c.d`), NAT64 (`64:ff9b::/96`)
  and 6to4 (`2002::/16`) addresses by the IPv4 address they carry;
- the site owner's deny list (a domain covers its subdomains) and the filter
  `communitykit_link_previews_url_allowed`.

What `wp_http_validate_url()` (WordPress's `reject_unsafe_urls`, which still
runs too) does not cover, and this does: IPv6 at all, link-local and shared
ranges, every A record instead of the first, decimal/octal/hex hosts, and
what happens between the check and the connection.

**DNS rebinding.** The request is pinned to the address that was checked:
with cURL (WordPress's usual transport), `http_api_curl` sets
`CURLOPT_RESOLVE host:port:address`, so cURL never asks DNS again, and turns
off cURL's own redirects and every protocol but HTTP(S). With the socket
transport (no cURL), `requests-fsockopen.remote_socket` connects plain http
to the checked address; for https (where the certificate is checked against
the name and the socket hook cannot pass it) the name is resolved again right
before the connection and refused unless every address is still public: a
much smaller window, not none. Recorded as a known limit.

`communitykit_link_previews_request()`: `wp_safe_remote_get()` with
`redirection => 0`, `timeout => 5`, `limit_response_size` 512 KB for a page,
2 MB for a picture (the transport stops reading; a stub or transport that
ignores it is cut afterwards), at most 3 redirects followed by hand, each
target checked again; status 200 only; content type `text/html` or
`application/xhtml+xml` for a page, `image/jpeg|png|gif|webp` for a picture
(no SVG), and the picture's bytes must agree (`getimagesizefromstring()`).

**Parsing**: only the `<head>` (or what comes before `<body>`);
`WP_HTML_Tag_Processor` reads the `<meta>` tags; `<title>` by a bounded
regular expression (the tag processor of WordPress 6.4 cannot read text).
Every value is decoded, stripped of tags (with the content of `<script>` and
`<style>`), whitespace-collapsed, checked for valid UTF-8 and cut (title 200,
description 300, site 80 characters); a picture URL is made absolute and must
be http(s). No title, no card. The card's markup escapes everything again.

**Limits**: a per-URL cache (a transient, a day; a failure for an hour,
filters `communitykit_link_previews_cache_ttl` / `_failure_ttl`), so a link
posted many times is fetched once; and per member, while writing, the
setting "Previews while writing" (30 new URLs per 10 minutes by default;
cached URLs do not count).

## Pictures: copied by default (the decision)

The brief left two ways open; both were cheap, so both are a setting:

- **Copy (default)**: the picture is fetched under the same rules and saved
  as `uploads/communitykit/link-previews/<md5>.<ext>` through
  `WP_Filesystem`, shrunk to 800 px by the image editor (GIFs kept as they
  are). It is not an attachment, so it never shows in the Media Library and
  needs no hiding. Why the default: members' browsers never contact the other
  site (no IP address or page leaks to it), a picture that changes or
  disappears there does not change the post, and a tracking pixel tracks
  nothing. Posts of the same URL share the file; `bp_activity_after_delete`
  (run whether or not the module is on, while the meta still exists) deletes
  it when no other post's `communitykit_link_preview_file` names it. A
  cached card whose file went is fetched again.
- **Show from the other site**: the URL is stored and printed with
  `referrerpolicy="no-referrer"` and `loading="lazy"`.
- **None**.

## Hooks added

- Filters: `communitykit_link_previews_resolve`, `communitykit_link_previews_url_allowed`,
  `communitykit_link_previews_is_embed`, `communitykit_link_previews_parsed`,
  `communitykit_link_previews_cache_ttl`, `communitykit_link_previews_failure_ttl`,
  `communitykit_link_previews_fetch_on_save`, `communitykit_link_previews_card_html`,
  `communitykit_link_previews_responsive_embed`.
- AJAX: `communitykit_link_preview`, `communitykit_link_preview_remove`;
  admin-post: `communitykit_link_preview_remove`.

## Privacy and personal data

The card holds what another site says about its own page, not personal data;
it lives and dies with the post (BuddyPress's own exporter and eraser handle
the post; deleting it deletes the copied picture). The site's server, not
the member's browser, contacts the linked site; its address and the site's
home URL (in the user agent) are what that site sees.

## Tests

- `tests/integration/features/test-link-previews.php` (161 assertions, no
  network): see its header.
- `tests/e2e/specs/feature-link-previews.spec.js`: see its header; legacy,
  nouveau (desktop and phone) and classic (desktop).
