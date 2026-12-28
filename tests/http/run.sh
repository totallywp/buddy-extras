#!/bin/sh
# HTTP tests for the Wall and likes handlers and the settings page of CommunityKit, and for the photos of a site while no plugin runs Photos: what a
# visitor gets of them from WordPress and from a post.
#
# Runs against the local site over HTTP (curl) and WP-CLI: the plugin and
# BuddyPress (activity, friends) must be active. The Wall is switched on for
# the run and the settings restored after. MediaKit is taken from the list
# of active plugins for the part about photos, and put back after. The run uses
# BuddyPress's Legacy template pack, which prints the post form and the stream
# with the page (curl runs no JavaScript): a site on Nouveau is switched to
# Legacy for the run and back after. The Playwright tests cover Nouveau.
# Works with any theme; with Buddy Classic it also covers the theme's markup.
# It creates two members (bc-sec-a, bc-sec-b) and deletes them, with
# everything they posted, at the end.
#
# Usage: WP_CLI_BIN=/path/to/wp tests/http/run.sh
#        SITE_URL overrides the site address (default: the "home" option).
set -u
WP=${WP_CLI_BIN:-wp}
URL=${SITE_URL:-$("$WP" option get home 2>/dev/null)}
[ -n "$URL" ] || { echo "WP-CLI cannot reach the site; set WP_CLI_BIN to the site's wp wrapper."; exit 1; }
TMP=$(mktemp -d)
PASS=0
FAIL=0

ok() { PASS=$((PASS + 1)); echo "  ok   $1"; }
no() { FAIL=$((FAIL + 1)); echo "  FAIL $1"; }
mark() { [ -n "${LOGMARK:-}" ] && echo "=== $1" >> "$LOGMARK"; return 0; }
check() { mark "$2"; if [ "$1" = 0 ]; then ok "$2"; else no "$2"; fi; }
wpq() { "$WP" "$@" 2>/dev/null; }
# Runs PHP code in WordPress; extra arguments are available as $args.
ev() { code=$1; shift; printf '<?php %s' "$code" | "$WP" eval-file - "$@" 2>/dev/null; }
# The stored settings of the 1.4.0 modules only, in their stored order (the
# modules added since, includes/*/module.php, add keys after them).
settings_14() { ev '$k = array( "wall", "delete_data", "edit_activity", "edit_activity_access", "edit_activity_updates", "edit_activity_comments", "edit_activity_timeout", "edit_activity_admins_unlimited", "tabs" ); echo wp_json_encode( array_intersect_key( (array) get_option( "communitykit_settings" ), array_flip( $k ) ) );'; }
# The switches of the modules added since 1.4.0 that are on (none expected after a save without them).
later_modules_on() { ev '$s = (array) get_option( "communitykit_settings" ); foreach ( array_keys( communitykit_modules() ) as $m ) { if ( ! in_array( $m, array( "wall", "edit_activity", "tabs" ), true ) && ! empty( $s[ $m ] ) ) { echo $m, " "; } }'; }

# Stored settings that no module here registered: whatever is saved, they stay as they are.
other_settings() { ev '$s = array_diff_key( (array) get_option( "communitykit_settings" ), communitykit_default_settings() ); ksort( $s ); echo wp_json_encode( $s );'; }

SETTINGS=$("$WP" option get communitykit_settings --format=json 2>/dev/null)
restore_settings() {
	if [ -n "$SETTINGS" ]; then
		printf '%s' "$SETTINGS" | wpq option update communitykit_settings --format=json > /dev/null
	else
		wpq option delete communitykit_settings > /dev/null
	fi
}

PACK=$("$WP" option get _bp_theme_package_id 2>/dev/null)
restore_pack() {
	if [ -n "$PACK" ]; then
		wpq option update _bp_theme_package_id "$PACK" > /dev/null
	else
		wpq option delete _bp_theme_package_id > /dev/null
	fi
}

PLUGINS=$("$WP" option get active_plugins --format=json 2>/dev/null)
restore_plugins() { [ -n "$PLUGINS" ] && printf '%s' "$PLUGINS" | wpq option update active_plugins --format=json > /dev/null; }

# Whether the site has photos, as the plugin found out once ("" when it never asked).
HAS_PHOTOS=$("$WP" option get mediakit_bp_photos_library 2>/dev/null)
restore_has_photos() {
	if [ -n "$HAS_PHOTOS" ]; then
		wpq option update mediakit_bp_photos_library "$HAS_PHOTOS" > /dev/null
	else
		wpq option delete mediakit_bp_photos_library > /dev/null
	fi
}

cleanup() {
	restore_plugins
	restore_has_photos
	[ -n "${APAGES:-}" ] && wpq option update wp_attachment_pages_enabled "$APAGES" > /dev/null
	restore_settings
	restore_pack
	# KEEP=1 leaves the test members and their posts in place, for debugging.
	[ "${KEEP:-}" = 1 ] && return
	for u in bc-sec-a bc-sec-b; do
		id=$(wpq user get "$u" --field=ID)
		# Their photo rows: this plugin never deletes one.
		[ -n "$id" ] && ev 'global $wpdb; if ( (int) $args[0] > 0 ) { $wpdb->delete( $wpdb->prefix . "mediakit_bp_photos", array( "user_id" => (int) $args[0] ) ); }' "$id"
		[ -n "$id" ] && wpq user delete "$id" --yes > /dev/null
	done
	rm -rf "$TMP"
}
trap cleanup EXIT

# Logged-in cookie header for a user id (a real session, so nonces work).
cookie() {
	ev '$id=(int)$args[0]; $m=WP_Session_Tokens::get_instance($id); $e=time()+3600; $t=$m->create($e); echo LOGGED_IN_COOKIE."=".wp_generate_auth_cookie($id,$e,"logged_in",$t)."; ".AUTH_COOKIE."=".wp_generate_auth_cookie($id,$e,"auth",$t);' "$1" | tail -1
}
get() { curl -s -m 30 -b "$1" "$2"; }
ajax() { ck=$1; ref=$2; shift 2; curl -s -m 60 -b "$ck" -e "$ref" "$URL/wp-admin/admin-ajax.php" "$@"; }
field() { sed -n "s/.*name=\"$1\" value=\"\([^\"]*\)\".*/\1/p" | head -1; }
last_activity() { ev 'global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->base_prefix}bp_activity WHERE user_id = %d ORDER BY id DESC LIMIT 1", (int) $args[0] ) );' "$1"; }
# Prints a page for grep; grep -q may stop reading early, so ignore the broken pipe.
has() { printf '%s\n' "$1" 2>/dev/null; }
ameta() { ev 'echo bp_activity_get_meta( (int) $args[0], $args[1] );' "$1" "$2"; }

echo "== Setup"
wpq plugin is-active communitykit-for-buddypress || { echo "CommunityKit must be active."; exit 1; }
cleanup 2> /dev/null
TMP=$(mktemp -d)
OTHER_SETTINGS='{"other_module":"1","other_number":77,"other_switch":true,"other_text":"Our Snaps"}'
printf '{"wall":true,"other_switch":true,"delete_data":false,"other_module":"1","other_number":77,"other_text":"Our Snaps"}' | wpq option update communitykit_settings --format=json > /dev/null
[ "$PACK" = legacy ] || wpq option update _bp_theme_package_id legacy > /dev/null
A=$(wpq user create bc-sec-a bc-sec-a@example.invalid --role=subscriber --display_name='<script>alert(1)</script>Alice' --porcelain)
B=$(wpq user create bc-sec-b bc-sec-b@example.invalid --role=subscriber --display_name='Bob' --porcelain)
[ -n "$A" ] && [ -n "$B" ] || { echo "could not create users"; exit 1; }
ev 'foreach ( $args as $id ) { xprofile_set_field_data( 1, (int) $id, get_userdata( (int) $id )->display_name ); }' "$A" "$B" > /dev/null
CA=$(cookie "$A")
CB=$(cookie "$B")
# Profile URLs without the trailing slash.
PA=$(ev 'echo untrailingslashit( bp_members_get_user_url( (int) $args[0] ) );' "$A")
PB=$(ev 'echo untrailingslashit( bp_members_get_user_url( (int) $args[0] ) );' "$B")
echo "  users $A, $B"

echo "== Wall"
NONCE=$(get "$CA" "$PA/" | field _wpnonce_post_update)
R=$(ajax "$CA" "$PB/" -d action=post_update --data-urlencode "_wpnonce_post_update=$NONCE" --data-urlencode 'content=Not a friend yet')
POSTS=$(ev 'global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->base_prefix}bp_activity WHERE user_id = %d AND type = %s", (int) $args[0], "activity_update" ) );' "$A")
has "$R" | grep -q '^-1.*are not friends' && [ "$POSTS" = 0 ]; check $? "a non-friend's post on a Wall is refused, and nothing is stored"
ev 'friends_add_friend( (int) $args[0], (int) $args[1], true );' "$A" "$B" > /dev/null
NONCE=$(get "$CA" "$PB/" | field _wpnonce_post_update)
[ -n "$NONCE" ]; check $? "post form nonce on another member's profile"
R=$(ajax "$CA" "$PB/" -d action=post_update --data-urlencode "_wpnonce_post_update=$NONCE" --data-urlencode 'content=Hello Bob <script>alert(2)</script>')
has "$R" | grep -q 'activity-item'; check $? "posting on another member's profile returns the new item"
ACT=$(last_activity "$A")
C=$(ev 'echo bp_activity_get( array( "in" => (int) $args[0], "show_hidden" => true ) )["activities"][0]->content;' "$ACT")
has "$C" | grep -q '>@bc-sec-b</a> Hello'; check $? "the post mentions the profile owner"
has "$C" | grep -q '<script'; [ $? = 1 ]; check $? "script tags are stripped from the content"
W=$(ameta "$ACT" communitykit_wall_action)
has "$W" | grep -q 'wrote on'; check $? "the 'wrote on ... Wall' action is stored"
has "$W" | grep -q '<script'; [ $? = 1 ]; check $? "the display name is escaped in the stored action"
R=$(ajax "$CA" "$PB/" -d action=post_update -d '_wpnonce_post_update=bad' -d 'content=x' -o /dev/null -w '%{http_code}')
[ "$R" = 403 ]; check $? "posting with a bad nonce is refused ($R)"
get "$CB" "$PB/" | grep -q '&lt;script&gt;alert(1)&lt;/script&gt;Alice\|Alice'; check $? "the item shows on the profile owner's Wall"
get "$CB" "$PB/" | grep -q '<script>alert(1)'; [ $? = 1 ]; check $? "no unescaped display name on the Wall"

echo "== Activity filter (SQL)"
: > "$TMP/x"
# URL-encoded: activity_update / activity_update' OR 1=1 --  / x\' UNION SELECT user_pass FROM wp_users --
for f in "activity_update" "activity_update%27%20OR%201%3D1%20--%20" "x%5C%27%20UNION%20SELECT%20user_pass%20FROM%20wp_users%20--%20"; do
	code=$(curl -s -m 30 -o "$TMP/page" -w '%{http_code}' -b "$CB; bp-activity-filter=$f" "$PB/")
	echo "$code" >> "$TMP/x"
done
grep -vq 200 "$TMP/x"; [ $? = 1 ]; check $? "Wall pages load with hostile filter cookies"
R=$(ajax "$CB" "$PB/" -d action=activity_widget_filter -d 'filter=activity_update%27%20OR%201%3D1' -d scope=all -d page=1)
has "$R" | grep -qi 'database error'; [ $? = 1 ]; check $? "no database error from a hostile AJAX filter"

echo "== Likes"
FAV=$(get "$CB" "$PB/" | grep -o "href=\"[^\"]*favorite/$ACT/?_wpnonce=[^\"]*\"" | head -1 | sed 's/.*_wpnonce=\([^"&]*\).*/\1/')
[ -n "$FAV" ]; check $? "the Like link carries a nonce"
# A theme that places the Like buttons itself (Buddy Classic) gets the
# plugin's JSON answers; with another theme BuddyPress's own handlers answer.
INTEGRATED=$(ev 'echo communitykit_theme_integration() ? 1 : 0;')
liked() { ev 'echo in_array( (int) $args[1], array_map( "intval", (array) bp_activity_get_user_favorites( (int) $args[0] ) ), true ) ? 1 : 0;' "$B" "$ACT"; }
R=$(ajax "$CB" "$PB/" -d action=activity_mark_fav -d "id=$ACT")
if [ "$INTEGRATED" = 1 ]; then
	[ "$R" = "-1" ]; check $? "like without a nonce is refused ($R)"
else
	[ "$R" = "0" ] && [ "$(liked)" = 0 ]; check $? "like without a nonce is refused ($R)"
fi
R=$(ajax "$CB" "$PB/" -d action=activity_mark_fav -d "id=$ACT" -d "nonce=$FAV")
if [ "$INTEGRATED" = 1 ]; then
	has "$R" | grep -q '"like_count":1'; check $? "like with the nonce works"
	has "$R" | grep -q 'You like this'; check $? "the like text is returned"
else
	[ "$(liked)" = 1 ]; check $? "like with the nonce works"
	has "$(get "$CB" "$PB/")" | grep -q 'activity-like-count[^>]*>You like this'; check $? "the like text is on the page"
fi
R=$(ajax "" "$PB/" -d action=activity_mark_fav -d "id=$ACT" -d "nonce=$FAV")
[ "$R" = "0" ]; check $? "logged-out like is not handled ($R)"
R=$(ajax "$CB" "$PB/" -d action=activity_mark_unfav -d "id=$ACT" -d "nonce=$FAV")
if [ "$INTEGRATED" = 1 ]; then
	has "$R" | grep -q '"like_count":0'; check $? "unlike works"
else
	[ "$(liked)" = 0 ]; check $? "unlike works"
fi

echo "== Photos in WordPress's own lists, without a login, while no plugin runs Photos"
ev 'update_option( "active_plugins", array_values( preg_grep( "#^mediakit-for-buddypress/#", get_option( "active_plugins" ), PREG_GREP_INVERT ) ) );'
# The photo below is written without the plugin that would say so, and a new site never had one.
wpq option update mediakit_bp_photos_library 1 > /dev/null
[ "$(ev 'echo communitykit_photos_run_elsewhere() ? 1 : 0, communitykit_photos_library_active() ? 1 : 0;')" = 01 ]; check $? "no plugin runs Photos, and the site has photos"
NOPHOTOS=$(wpq option get active_plugins --format=json)
# An image with its file; "photo" makes it a community photo of an own post, "pending" an upload not posted yet.
image() {
	ev '$dir = wp_upload_dir(); $file = wp_unique_filename( $dir["path"], "bc-sec-" . $args[1] . "-" . wp_generate_password( 8, false ) . ".jpg" );
	$i = imagecreatetruecolor( 320, 240 ); imagejpeg( $i, $dir["path"] . "/" . $file );
	$id = (int) wp_insert_attachment( array( "post_author" => (int) $args[0], "post_title" => "Image", "post_name" => basename( $file, ".jpg" ), "post_mime_type" => "image/jpeg", "post_status" => "inherit" ), $dir["path"] . "/" . $file );
	if ( "pending" === $args[1] ) { update_post_meta( $id, "_mediakit_bp_pending_upload", time() ); }
	if ( "photo" === $args[1] ) {
		global $wpdb;
		$post = (int) bp_activity_post_update( array( "user_id" => (int) $args[0], "content" => "Photos gone link" ) );
		$wpdb->insert( $wpdb->prefix . "mediakit_bp_photos", array( "attachment_id" => $id, "user_id" => (int) $args[0], "activity_id" => $post, "date_created" => current_time( "mysql", true ) ) );
		$wpdb->update( buddypress()->activity->table_name, array( "content" => "Photos gone link <a class=\"buddyboss-media-photo-link\" href=\"" . wp_get_attachment_url( $id ) . "\">" . $file . "</a>" ), array( "id" => $post ) );
		echo $id, " ", $post; return;
	}
	echo $id;' "$1" "$2"
}
PLAIN=$(image "$A" plain)
set -- $(image "$A" photo)
FR=${1:-}
OACT=${2:-}
WAITING=$(image "$A" pending)
[ -n "$FR" ] && [ -n "$WAITING" ] && [ -n "$PLAIN" ] && [ -n "$OACT" ]; check $? "an ordinary image ($PLAIN), a community photo ($FR), one not posted ($WAITING)"
DIRURL=$(ev 'echo bp_get_activity_directory_permalink();')
anon() { curl -s -m 30 "$@"; }
code() { curl -s -m 30 -o /dev/null -w '%{http_code} %{redirect_url}' "$@"; }
slug() { ev 'echo get_post_field( "post_name", (int) $args[0] );' "$1"; }
total() { sed -n 's/^[Xx]-[Ww][Pp]-[Tt]otal: *\([0-9]*\).*/\1/p' "$TMP/h"; }
FILE=$(ev 'echo wp_basename( get_attached_file( (int) $args[0] ) );' "$FR")
FSLUG=$(slug "$FR")
hidden_photos() {
	R=$(anon -D "$TMP/h" "$URL/?rest_route=/wp/v2/media&include=$PLAIN,$FR,$WAITING")
	has "$R" | grep -q "\"id\":$FR,\|\"id\":$WAITING,"; [ $? = 1 ]; check $? "$1: the media list has neither the photo nor the upload"
	[ "$(total)" = "$2" ]; check $? "$1: its total is $2 ($(total))"
	R=$(anon "$URL/?rest_route=/wp/v2/media&author=$A&per_page=100")
	has "$R" | grep -q "$FILE"; [ $? = 1 ]; check $? "$1: the member's media does not hold the file's name"
	R=$(code "$URL/?rest_route=/wp/v2/media/$FR"); [ "$R" = "404 " ]; check $? "$1: the photo itself ($R)"
	for PAGES in 0 1; do
		wpq option update wp_attachment_pages_enabled "$PAGES" > /dev/null
		for Q in "attachment_id=$FR" "p=$FR" "page_id=$FR" "attachment=$FSLUG" "name=$FSLUG" "pagename=$FSLUG" "attachment_id=$WAITING" "attachment_id=$FR&embed=1"; do
			R=$(code "$URL/?$Q"); case "$R" in "404 ") R=0;; *) echo "       $Q: $R"; R=1;; esac
			check "$R" "$1: no page and no redirect for ?$Q (attachment pages $PAGES)"
		done
		R=$(code "$URL/$FSLUG/"); case "$R" in "404 ") R=0;; *) echo "       /$FSLUG/: $R"; R=1;; esac
		check "$R" "$1: no page at its address (attachment pages $PAGES)"
	done
	wpq option update wp_attachment_pages_enabled "$APAGES" > /dev/null
	# WordPress answers the feed of a post that does not exist (?p=) with an empty one. A missing
	# ?attachment_id= it sends on to /feed/ first, so that is not the one to compare with.
	R=$(anon "$URL/?attachment_id=$FR&feed=rss2" | sed "s/attachment_id=$FR/N/g"); [ -n "$R" ] && [ "$R" = "$(anon "$URL/?p=99999999&feed=rss2" | sed "s/p=99999999/N/g")" ]; check $? "$1: its feed is the empty one of a post that does not exist"
	R=$(code "$URL/wp-trackback.php/$FR"); case "$R" in *"$FSLUG"*|*"$FILE"*) no "$1: wp-trackback.php tells its name ($R)";; *) ok "$1: wp-trackback.php does not tell its name";; esac
	R=$(code "$URL/?rest_route=/oembed/1.0/embed&url=$URL/?attachment_id=$FR"); [ "$R" = "404 " ]; check $? "$1: oEmbed ($R)"
}
APAGES=$(wpq option get wp_attachment_pages_enabled)
hidden_photos "a visitor" 1
R=$(code "$URL/?rest_route=/wp/v2/media/$PLAIN"); [ "$R" = "200 " ]; check $? "a visitor gets the ordinary image ($R)"
R=$(code -b "$CB" "$URL/?attachment_id=$FR"); [ "$R" = "404 " ]; check $? "a friend gets no page of the photo ($R)"
R=$(code -b "$CA" "$URL/?attachment_id=$FR"); case "$R" in "301 "*) R=0;; *) R=1;; esac; check "$R" "its owner is sent on to the photo"
# The post keeps its text. One line takes the place of the photo, and nobody gets its address.
OPERMA=$(ev 'echo bp_activity_get_permalink( (int) $args[0] );' "$OACT")
for WHO in "" "$CB" "$CA"; do
	for WHERE in "$OPERMA" "$DIRURL" "${DIRURL}feed/" "$URL/?rest_route=/buddypress/v1/activity/$OACT"; do
		R=$(anon -L -b "$WHO" "$WHERE")
		has "$R" | grep -q "Photos gone link"; check $? "the post can be read ($WHERE)"
		has "$R" | grep -q "$FSLUG"; [ $? = 1 ]; check $? "it does not tell the address of its photo"
	done
	[ "$(anon -L -b "$WHO" "$OPERMA" | grep -c 'class="communitykit-photos-not-shown">Photos in this post are not shown at the moment.<')" = 1 ]; check $? "the line is on the post's page, once"
done
# Without BuddyPress nobody's rights can be checked: no photo is listed.
ev 'update_option( "active_plugins", array_values( array_diff( get_option( "active_plugins" ), array( "buddypress/bp-loader.php" ) ) ) );'
hidden_photos "BuddyPress off" 1
printf '%s' "$NOPHOTOS" | wpq option update active_plugins --format=json > /dev/null
[ "$(ev 'echo function_exists( "bp_activity_get_user_favorites" ) ? 1 : 0;')" = 1 ]; check $? "BuddyPress is back"
restore_plugins

echo "== Settings page"
CK=$(cookie 1)
SP="$URL/wp-admin/options-general.php?page=communitykit"
S=$(get "$CK" "$SP")
has "$S" | grep -q 'name="communitykit_settings\[wall\]"'; check $? "an administrator sees the settings"
# "Favorite" becomes "Like" only where the theme places the Like buttons (Buddy Classic).
if [ "$INTEGRATED" = 1 ]; then
	has "$S" | grep -q 'becomes &quot;Like&quot;'; check $? "the Wall's description says Favorite becomes Like with Buddy Classic"
else
	has "$S" | grep -q 'becomes &quot;Like&quot;'; [ $? = 1 ]; check $? "the Wall's description keeps BuddyPress's Favorite with another theme"
fi
NONCE=$(has "$S" | field _wpnonce)
BEFORE=$(wpq option get communitykit_settings --format=json)
curl -s -m 30 -o /dev/null -b "$CK" -e "$SP" -d option_page=communitykit -d action=update -d 'communitykit_settings[tabs]=1' "$URL/wp-admin/options.php"
[ "$(wpq option get communitykit_settings --format=json)" = "$BEFORE" ]; check $? "settings are not changed without a nonce"
curl -s -m 30 -o /dev/null -b "$CK" -e "$SP" -d option_page=communitykit -d action=update -d "_wpnonce=$NONCE" -d "_wp_http_referer=/wp-admin/options-general.php?page=communitykit" -d 'communitykit_settings[other_module]=0' -d 'communitykit_settings[other_switch]=0' -d 'communitykit_settings[photos_slug]=x' -d 'communitykit_settings[slides]=1' -d 'communitykit_settings[bogus]=1' "$URL/wp-admin/options.php"
SAVED_14='{"wall":false,"delete_data":false,"edit_activity":false,"edit_activity_access":"author","edit_activity_updates":false,"edit_activity_comments":false,"edit_activity_timeout":0,"edit_activity_admins_unlimited":false,"tabs":false}'
[ "$(settings_14)" = "$SAVED_14" ] && [ "$(later_modules_on)" = "" ]; check $? "settings are saved with the nonce, unknown keys dropped ($(wpq option get communitykit_settings --format=json))"
[ "$(other_settings)" = "$OTHER_SETTINGS" ]; check $? "stored settings nobody registered stay as they were, and none is added ($(other_settings))"
# A tab's form (1.2.0) posts its tab: only that tab's settings change.
curl -s -m 30 -o /dev/null -b "$CK" -e "$SP&tab=wall" -d option_page=communitykit -d action=update -d "_wpnonce=$NONCE" -d "_wp_http_referer=/wp-admin/options-general.php?page=communitykit&tab=wall" -d 'communitykit_settings[_tab]=wall' "$URL/wp-admin/options.php"
[ "$(settings_14)" = "$SAVED_14" ] && [ "$(other_settings)" = "$OTHER_SETTINGS" ]; check $? "a tab's form changes only that tab's settings"
CS=$(cookie "$A")
get "$CS" "$SP" | grep -q 'communitykit_settings\[wall\]'; [ $? = 1 ]; check $? "a subscriber cannot open the settings page"
CSN=$(get "$CK" "$SP" | field _wpnonce)
curl -s -m 30 -o /dev/null -b "$CS" -e "$SP" -d option_page=communitykit -d action=update -d "_wpnonce=$CSN" -d 'communitykit_settings[wall]=1' "$URL/wp-admin/options.php"
[ "$(settings_14)" = "$SAVED_14" ] && [ "$(later_modules_on)" = "" ]; check $? "a subscriber cannot save the settings"

# Put the plugins back now, and one request for a plugin that does something when it is back.
restore_plugins
curl -s -m 30 -o /dev/null "$URL/wp-cron.php"

echo
echo "passed: $PASS, failed: $FAIL"
[ "$FAIL" = 0 ]
