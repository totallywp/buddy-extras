# Buddy Extras to CommunityKit

A small plugin that moves a site of Buddy Extras 1.0.0 (public release of 21 December 2026) to CommunityKit for BuddyPress, once. CommunityKit itself reads none of the old names, so the move is a plugin of its own. The names come from [`docs/stored-names.md`](../../docs/stored-names.md).

For the site owner:

1. Make a backup of the database and the uploads folder.
2. Install CommunityKit 1.1.0 or newer, without activating it. Leave Buddy Extras active.
3. Install and activate this plugin and open **Tools > Move to CommunityKit**.
4. Delete Buddy Extras and this plugin afterwards.

While it runs, everyone but administrators gets a "Back soon" page (503): between the two plugins nothing would protect limited posts. The site opens again only when nothing has an old name any more. A move that stopped goes on where it was.

It refuses a multisite network, records of Buddy Extras Pro, records older than 1.0.0, and a site where members have used CommunityKit already.

Make the zip, from this folder's parent: `zip -r buddy-extras-to-communitykit.zip buddy-extras-to-communitykit -x '*/README.md'`.

Tried on 28 December 2026: with the public Buddy Extras 1.0.0 on WordPress with SQLite (through the page, with a failure halfway, and with what every member may see compared before and after), and its table, meta and option steps on MariaDB 10.11 with about a million rows (under two seconds). Not tried on a whole site with MySQL, or with a persistent object cache.
