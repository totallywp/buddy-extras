# Photos and the plugin Buddy Media

Photos and albums used to be part of Buddy Extras. Since Buddy Extras 2.0 they are a plugin of their own, **Buddy Media**. This page explains what happens on your site until Buddy Media is installed, who can still see a photo in the meantime, and what to do.

> **Note:** If your site never used Photos, you have nothing to do. You see no notice, and nothing changes.

## Nothing is deleted

Every photo, album and photo tag, and every setting of Photos, is still on your site. Buddy Extras 2.0 does not show them, but it does not remove them either. That also holds when you switch features off, deactivate Buddy Extras or delete it, even with the **Uninstall** box ticked.

## What to do

1. Install the plugin Buddy Media under **Plugins > Add Plugin > Upload Plugin**.
2. Activate it. If it is installed already, the notice in wp-admin has the button **Activate Buddy Media**.
3. Open one of your profiles and check that the **Photos** tab is back.

Your photos, albums and tags are then shown again, at the same addresses and with the same settings. You find the settings of Photos in Buddy Media. The row **Photos** under **Settings > Buddy Extras > Features** links to them.

### If your photos are from BuddyBoss Media

Buddy Media copies the photos, albums and friend tags of the old BuddyBoss Media plugin. Buddy Extras no longer does. Keep BuddyBoss Media installed until Buddy Media has copied everything.

## What you see until then

### In wp-admin

Everyone who may activate plugins sees this notice on every screen: "Your photos are safe, but not shown. Install Buddy Media to show them." It cannot be dismissed. It goes away by itself when Buddy Media shows your photos.

![The Plugins screen with the notice that your photos are safe but not shown, and its button Activate Buddy Media](images/photos-not-shown-notice.png)

If Buddy Media is active and the notice is still there, it says that Buddy Media does not show photos yet. The settings page of Buddy Media tells you why.

### On your community's pages

- A post or reply that has photos keeps its text, its likes and its replies. Where the photos were, one line says: "Photos in this post are not shown at the moment." Everyone sees the same line, also the member who posted the photos.
- The **Photos** tab on profiles and in groups, the albums and the site's photos page are not there.
- Photos in forum topics and replies are not shown. Forum posts get no line about it.
- Members cannot add photos. The **Add Photos** button is not in the post form.

## Who can still see a photo

Without Buddy Media, nobody can tell who may see which photo. So Buddy Extras hides every community photo in WordPress's own lists, the photos of open albums too.

| Who | What they see |
| --- | --- |
| Visitors and most members | No photo |
| The member who uploaded a photo | Their own photos, in the Media Library, when they have access to it |
| Editors, administrators and BuddyPress's moderators | Every photo, in the Media Library |

Two things stay as they were:

- An image that a published post or page of your site shows is public, as any image there is.
- A photo is a file on your site. Anyone who already has the address of that file can still open it. No page gives the address any more.

> **Important:** Buddy Extras can only hide the photos while it is active. If you deactivate both Buddy Extras and Buddy Media, WordPress treats community photos like any other image and lists them.

## Photos and the other features

With Buddy Media active, the features of Buddy Extras keep to the photos too:

- With [Post Audience](who-can-see-a-post.md), a photo is seen only by the people who may see its post.
- With [Block and Mute](block-and-mute.md), members who blocked each other do not see each other's photos.
- With **Who Can Use What**, in the add-on [Buddy Extras Pro](pro.md), you choose which roles may add photos.
- With **Posting Rules**, in the same add-on, new members can be kept from adding photos in their first days.
- With [Edit Activity](editing-posts.md), members change the photos of a post when they edit it.

## Related

- [Requirements for Buddy Extras](requirements.md)
- [Uninstalling, your data and privacy requests](uninstalling-and-data.md)
- [Troubleshooting Buddy Extras](troubleshooting.md)
