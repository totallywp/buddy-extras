#!/bin/sh
# Integration tests for the migration, the back-compat layer, what is left of
# Photos (nothing of it runs, and the photos of a site stay private while no
# plugin shows them), the settings page (saving one page keeps the others),
# Profile & Group Tabs (tab order with tabs appearing and going away) and the
# copies from BuddyPress Edit Activity and BuddyPress Reorder Tabs, Edit
# Activity (permissions, time limit, CJK and emoji, mentions), the Wall (what
# the News Feed holds and who sees it, the action of posts with mentions), the
# Updates card's memory of the last release found, and uninstall.php.
#
# Runs against a real WordPress site through WP-CLI (no Docker, no test database):
# Buddy Extras and BuddyPress (activity, groups and friends components)
# must be active. The tests of photos need the photos table, which Buddy Media
# makes; while it is active they run in processes without it. The tests seed their own data and restore everything they touch.
#
# Usage: tests/integration/run.sh            (uses `wp` from PATH)
#        WP_CLI_BIN=/path/to/wp tests/integration/run.sh
#        composer test                        (same, honours WP_CLI_BIN)
#        ONLY="test-wall features/test-following" composer test
#                                             (only those files, with the same
#                                             preparation; tests/e2e/changed.mjs uses it)
set -e
DIR=$(cd "$(dirname "$0")" && pwd)
WP=${WP_CLI_BIN:-wp}

# ONLY names the files to run, without ".php", as "test-wall", "core/test-ui"
# or "features/test-following". Empty: all of them.
want() {
	[ -z "${ONLY:-}" ] && return 0
	case " $ONLY " in *" $1 "*) return 0 ;; esac
	return 1
}

# bbPress keeps the ids of deleted private and hidden forums in two options
# and looks each up several times on every page: what earlier runs left made
# every test slower.
forget_deleted_forums() {
	"$WP" eval 'foreach ( array( "_bbp_private_forums", "_bbp_hidden_forums" ) as $k ) { $ids = array_map( "intval", (array) get_option( $k, array() ) ); $left = array_values( array_filter( $ids, function ( $id ) { return $id > 0 && get_post( $id ); } ) ); if ( count( $left ) < count( $ids ) ) { update_option( $k, $left ); } }'
}
forget_deleted_forums

# The tests start from the default module switches, whatever the site has on
# (AGENTS.md): every feature module (each registered module that is not built
# in) is switched off for the run, and the site's settings are put back at the
# end, also after a failure. Each test switches on what it needs; a module
# that is on when a test's process starts cannot be unloaded, so its "off"
# checks would be skipped.
SAVED_SETTINGS=$("$WP" option get bc_extras_settings --format=json 2>/dev/null || echo '')
restore_settings() {
	if [ -n "$SAVED_SETTINGS" ]; then
		"$WP" option update bc_extras_settings "$SAVED_SETTINGS" --format=json > /dev/null && echo "== Module switches put back as the site had them"
	fi
}
trap restore_settings EXIT
trap 'exit 1' INT TERM
"$WP" eval '$s = get_option( "bc_extras_settings", array() ); $s = is_array( $s ) ? $s : array(); foreach ( array_diff( array_keys( buddy_extras_registered_modules() ), buddy_extras_builtin_module_ids() ) as $id ) { $s[ $id ] = false; } update_option( "bc_extras_settings", $s );'

if want test-migration; then
	echo "== Migration"
	"$WP" eval-file "$DIR/test-migration.php"
fi

if want test-old-setups; then
	echo "== Old setups (what a BuddyBoss 3.x site defined is read; no old name is declared)"
	"$WP" --require="$DIR/legacy-constants-stub.php" eval-file "$DIR/test-old-setups.php"
fi

if want test-photos-gone; then
	echo "== Photos gone (nothing of it in any request, its settings kept, posts with photos)"
	"$WP" eval-file "$DIR/test-photos-gone.php"
fi

if want test-photos-library; then
	echo "== Photos in WordPress's own lists (REST API, attachment pages, oEmbed, comments; per viewer)"
	"$WP" eval-file "$DIR/test-photos-library.php"
fi

if want test-photos-library-admin; then
	echo "== Photos in wp-admin's Media Library (lists, one image, featured images, galleries, comments, XML-RPC, an export; per viewer)"
	"$WP" eval-file "$DIR/test-photos-library-admin.php"
fi

if want test-slides-gone; then
	echo "== Without Slides (nothing loaded, the stored switch, the shortcodes, the notice)"
	"$WP" eval-file "$DIR/test-slides-gone.php"
fi

if want test-settings-tabs; then
	echo "== Settings tabs, Profile & Group Tabs order, copies from the old BuddyBoss plugins (CPC fixture)"
	"$WP" eval-file "$DIR/test-settings-tabs.php"
fi

if want test-settings-menu; then
	echo "== The menu of the settings page"
	"$WP" eval-file "$DIR/test-settings-menu.php"
fi

if want test-wall; then
	echo "== Wall (News Feed: friends, groups, privacy; friendships on the Wall; mentions)"
	"$WP" eval-file "$DIR/test-wall.php"
fi

if want test-uninstall; then
	echo "== Uninstall (with and without deleting the settings; never slides, or members' posts, likes or photos)"
	"$WP" eval-file "$DIR/test-uninstall.php"
fi

if want test-edit-activity; then
	echo "== Edit Activity (permissions, time limit, text with CJK and emoji, mentions)"
	"$WP" eval-file "$DIR/test-edit-activity.php"
fi

# The shared layers (includes/core/, docs/foundation.md): every
# tests/integration/core/test-*.php, in name order.
for CORE_TEST in "$DIR"/core/test-*.php; do
	[ -e "$CORE_TEST" ] || continue
	want "core/$(basename "$CORE_TEST" .php)" || continue
	echo "== Core: $(basename "$CORE_TEST" .php)"
	"$WP" eval-file "$CORE_TEST"
done

# The feature modules built on the layers (docs/ROADMAP.md): every
# tests/integration/features/test-*.php, in name order.
for FEATURE_TEST in "$DIR"/features/test-*.php; do
	[ -e "$FEATURE_TEST" ] || continue
	want "features/$(basename "$FEATURE_TEST" .php)" || continue
	echo "== Feature: $(basename "$FEATURE_TEST" .php)"
	"$WP" eval-file "$FEATURE_TEST"
done

forget_deleted_forums
