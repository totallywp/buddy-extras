# Photos in WordPress's own lists

Developer notes. A community photo is an attachment without a parent, which
WordPress treats as published: until 1.4.0 `/wp-json/wp/v2/media` gave anyone
every photo with its file's address, also from an album for friends only.
Since 1.4.1 what WordPress itself offers about a photo follows a rule, since
1.7.0 also in wp-admin, where everyone who may upload files saw every photo.

Since 2.0.0 Photos is the plugin Buddy Media, which has its own copy of these
rules and knows who may see which photo. The files here work only while no
plugin runs Photos ([photos-elsewhere.md](photos-elsewhere.md)). Then nobody can
say who may see a photo, so it is hidden from everyone but its uploader and who
may edit every image.

## Files

| File | What |
| --- | --- |
| `includes/photo-safety/photos-library.php` | The rule and every hook on WordPress. Loaded always, also without BuddyPress, but not while another plugin runs Photos, which then does the same |
| `includes/photo-safety/photos-library-admin.php` | The same rule in wp-admin, over XML-RPC, and for what a post shows by an image's number (1.7.0). Loaded with the file above, always |
| `tests/integration/test-photos-library.php` | Every viewer against every kind of photo, through `rest_do_request()` |
| `tests/integration/test-photos-library-admin.php` | Authors (a stranger, a friend, a group member, the owner), an editor and an administrator in wp-admin |
| `includes/photo-safety/photos-posts.php` | What a post shows in the place of its photos |
| `tests/integration/test-photos-gone.php` | The same for posts |
| `tests/http/run.sh` | The same without a login over HTTP, also with BuddyPress off |

## The rule

`buddy_extras_photos_library_sql( $column, $viewer_id )` is the one place:
a condition on a column with post ids. `buddy_extras_photos_library_can_see()`
asks it for one image. An image that was ever a community photo is shown when

- the viewer uploaded it, may edit every image (`edit_others_posts` and
  `edit_published_posts`) or moderates the community;
- or anyone can see it outside Photos already: the featured image of, in the
  content of, or attached to a published post without a password, or the
  site's icon or logo.

Otherwise the answer is the one WordPress gives for an id that does not
exist. Images that were never a community photo are not touched.

Here a wrong "yes" shows a private photo. So drafts and
pages with a password do not count, nor do bbPress topics (published in a
private forum too), and the class `wp-image-{id}` does not count without the
file's address: anyone can type a number. Filter
`buddy_extras_photos_library_public_types` for the post types.

A list gets the rule in its query, never a check per image. For a new list in
wp-admin, set the query variable `BUDDY_EXTRAS_PHOTO_LIBRARY_VAR` (as
`buddy_extras_photos_library_rest_query()` does), or add the SQL.

## Stored names

| Name | Kind | What |
| --- | --- | --- |
| `_buddy_extras_photo` | attachment meta | The image is, or once was, a community photo. Written by the plugin that runs Photos, only read here. Never removed |
| `_buddy_extras_photo_used` | post meta of a post or page | The id of a community photo its content shows, one row each; kept on `save_post`, for a photo who saves the post may see (1.7.0). Whether the post is public is asked when listing |
| `buddy_extras_photos_library` | option (autoloaded) | `1` once the site has had a photo, `0` when none was found (asked once on a site that has no answer yet): then nothing is added to any request. Shared with Buddy Media, which sets it to `1` with the first photo |
| `buddy_extras_photos_library_step` | option (autoloaded) | How far 1.4.1 to 1.6.0, or Buddy Media, got with marking older photos: the last post searched, or `done`. Not read or written here; an image of a Photos 1.0 post that was never copied is hidden too |

The options and the meta stay on uninstall, like the photos and their tables.

## What was checked

| Where | Before | Now |
| --- | --- | --- |
| `/wp/v2/media` (also `include`, `author`, `search`, `parent`, `slug`), totals and pages | Showed every photo | The rule is in the query (`rest_attachment_query`, `posts_where`) |
| `/wp/v2/media/{id}`, embedded media | Showed it | 404 `rest_post_invalid_id` (`rest_request_before_callbacks`) |
| Attachment pages, `?attachment_id=`, their embeds | Page, or a redirect to the file | 404 (`posts_results`, main query only), no redirect |
| `?p=`, `?page_id=` with the image's number | Redirect to its address, which holds the file's name | 404, no redirect (`redirect_canonical`) |
| `wp-trackback.php/{id}` | The same redirect | Redirect to `?attachment_id=`, a 404 |
| oEmbed | Title, author and thumbnail | Only what everyone may see, whoever asks: the answer is kept by others |
| `/wp/v2/comments`, the feed of all comments | Comments on an image, with the address of its page | The rule is in the query |
| Commenting, trackbacks and pingbacks on an image | Answered with its page's address | Closed for who may not see it |
| `/wp/v2/search`, search, archives and their feeds | Never hold attachments | Not changed |
| XML sitemaps | Leave attachments out | Not changed |
| The abilities API (WordPress 7.2) | Leaves attachments out | Not changed |

## wp-admin, for who may upload files (1.7.0)

As an author who may not see the photo: in an "Only me" album, an album for
friends, a hidden group, or left in the media library after the photo was
deleted. Each row was seen before and after in
`tests/integration/test-photos-library-admin.php`, which calls WordPress's own
functions (WordPress 7.2) without and with the hooks.

| Where | Before | Now |
| --- | --- | --- |
| Media Library, list: rows, search, total, "Unattached", a month | Showed it and counted it | Not there, not counted (`pre_get_posts`, main query only) |
| The months and types over the list | Told of it | The viewer's (`pre_months_dropdown_query`, `pre_get_available_post_mime_types`) |
| Grid and media modals: `query-attachments`, the months | Showed it | Not there (`ajax_query_attachments_args`, `media_library_months_with_files`) |
| `get-attachment`, `send-attachment-to-editor` | Name, address, sizes; the `<img>` | `{"success":false}`, as for a missing id (`admin_init`) |
| `media-create-image-subsizes` | Name, address, sizes: WordPress does not ask whose image it is | Refused |
| `post.php?post=…`, `edit-comments.php?p=…` | Found the image | Ask for a number nothing has, so WordPress says it does not exist |
| `async-upload.php?fetch=…` | Let through | "Invalid post type.", as for a missing id |
| The old upload window (`media-upload.php`): lists, months, counts, "Insert into Post" | Showed it and counted it | Not there, not counted; nothing is put into the post (`pre_get_posts`, `query`, `wp_count_attachments`, `media_send_to_editor`) |
| A featured image, however it is stored (the editors, REST) | Taken; on a published post the photo then counted as public, for everyone | Not stored (`add_post_metadata`, `update_post_metadata`). One an editor chose stays when an author saves the post |
| The "Featured image" box, and the `_thumbnail_id` in a preview's address | Gave the picture | As for a missing id. The box keeps the number, so saving keeps an editor's choice (`admin_post_thumbnail_html`, `init`) |
| `[gallery ids="…"]`, an Image block that enlarges | Gave its address to every visitor | Only images the post's author may see; in wp-admin and REST also who asks (`shortcode_atts_gallery`, `render_block_data`) |
| The address of a photo in a published post | Made the photo public, also when it was guessed | Only when who saves the post (or its author, when WordPress publishes it) may see the photo |
| Comments lists in wp-admin and their counts | Held a comment on it | Not there, not counted (`pre_get_comments`, `wp_count_comments`) |
| XML-RPC `wp.getMediaLibrary`, `wp.getMediaItem`, the featured image in `wp.getPost` | Showed it | Not in the list; 404; empty (`xmlrpc_call`, `xmlrpc_prepare_media_item`) |
| The content of an export, for a role that was given `export` but not others' images | Every photo | What it may see (`query`) |

Editors, administrators and BuddyPress's moderators see everything, as before
(`buddy_extras_photos_library_sees_all()`). For them, and on a site without
photos, these hooks add no condition and no query. What was never a community
photo is never left out.

Two queries have no hook in WordPress: the months of the old upload window and
the content of an export. `buddy_extras_photos_library_admin_sql()` knows them
by their text and leaves any other query alone. If WordPress rewords them the
rule is not added there; the test reads them from the installed WordPress and
fails then.

## Limits

- The file itself opens for whoever has its address.
- An image whose photo was deleted before the update to 1.4.1, with "Delete
  files with photos" off, has no trace left that tells it from another
  upload, and WordPress still lists it. A site owner can delete such images
  in the media library.
- While the whole plugin is inactive, WordPress lists the photos again, and
  wp-admin shows authors every photo.
- A photo in a published post is public, also when an author who could see it
  put it there.
- A gallery or enlarging image outside a post (in a widget) is judged by the
  author of the post on the page, as WordPress gives no other.
- A post saved while the plugin was inactive is searched for photos when it is
  saved again. Until then a photo it shows counts as private.
- A plugin or theme that makes its own query for attachments is not
  filtered; it can add `buddy_extras_photos_library_sql()`.

## Speed

The media list stays one query, without a query per image. It is not kept in
a persistent object cache: WordPress renews that when a post changes, not when
an album, a friendship or a group does. Comments are always kept by WordPress,
so their key holds the viewer and the minute.

The parts of the rule that do not depend on the image are sub-selects that the
database reads once per list. Only the uploader and the parent are looked up
per image, last. With `EXISTS` for each image, as first written, the same list
took twice as long on MySQL.

Measured in 1.4.1, with the longer rule that also asked who may see each photo,
on a busy laptop with 50,000 attachments, 20,000 of them photos in
2,000 albums and 100 groups, 10,000 featured images, 2,000 members and 20,000
friendships. The query for the first 100 images with the total, best of three:

| | Without the rule | Visitor | Member |
| --- | --- | --- | --- |
| MySQL 8.0 | 0.02 s | 0.31 s | 0.51 s |
| MySQL 5.7 | 0.04 s | 0.27 s | 0.39 s |
| MariaDB 11.8 | 0.03 s | 0.16 s | 0.31 s |

**File names have no index.** Finding which photos a post shows reads the
names of all attachments (about 0.1 s there). It happens once per post, when
the post is saved. A step over many posts must keep its place often and stop
after a few seconds: one lookup per post took 40 seconds for 500 posts, and a
request that PHP cuts off before it has kept its place starts over for ever.
SQLite does not show this: try such a step on MySQL.
