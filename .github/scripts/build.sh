#!/usr/bin/env bash
# Builds a release into build/: the zip WordPress installs (also the files for
# WordPress.org), update.json for the GitHub updater of installs up to 3.0.0,
# and the release notes. Run by the Release workflow, and locally to check a
# release (see AGENTS.md).
#
#   .github/scripts/build.sh v1.0.0 [owner/repo]
#
# Fails when a version string doesn't match the tag, readme.txt has no
# changelog entry for it, the zip isn't a valid copy of the plugin, or it holds
# code of CommunityKit Pro.
# Uses `php` from PATH; set PHP=/path/to/php to use another one.

set -euo pipefail

SLUG=communitykit-for-buddypress
MAIN_FILE=communitykit-for-buddypress.php
DEFAULT_REPO=totallywp/communitykit-for-buddypress

TAG="${1:?Usage: build.sh <tag> [owner/repo]}"
REPO="${2:-$DEFAULT_REPO}"
PHP="${PHP:-php}"
META=.github/scripts/release-meta.php

cd "$(dirname "$0")/../.."

VERSION="${TAG#v}"
VERSION="${VERSION%%-*}"

"$PHP" "$META" check "$TAG"

rm -rf build
mkdir -p "build/$SLUG"
"$PHP" "$META" notes "$VERSION" > build/notes.md
"$PHP" "$META" update "$VERSION" "$REPO" "$TAG" > build/update.json

# Copy what ships (the repo minus .distignore) and zip it under the slug folder.
"$PHP" "$META" files > build/files.txt
tar -c -f - -T build/files.txt | tar -x -f - -C "build/$SLUG"
(cd build && zip -qrX "$SLUG.zip" "$SLUG")

# Sites install this zip, so make sure it really is the plugin, at this version, without dev files.
LIST=$(unzip -Z1 "build/$SLUG.zip")
grep -qx "$SLUG/$MAIN_FILE" <<< "$LIST" || { echo "::error::$SLUG.zip has no $SLUG/$MAIN_FILE"; exit 1; }
if grep -v "^$SLUG/" <<< "$LIST" | grep -q .; then echo "::error::$SLUG.zip has files outside $SLUG/"; exit 1; fi
if grep -E "^$SLUG/(\.git/|\.github/|vendor/|node_modules/|tests/|build/|composer\.json|AGENTS\.md|README\.md)" <<< "$LIST"; then
	echo "::error::$SLUG.zip contains development files (see above); check .distignore"; exit 1
fi
# The end-to-end tests' bridge (tests/e2e/lib/bridge.php) runs any PHP it is sent: no copy of it,
# under any name, may ship.
if grep -rlF 'BC_E2E_BRIDGE' "build/$SLUG"; then
	echo "::error::$SLUG.zip contains the end-to-end test bridge (see above); check .distignore"; exit 1
fi
# CommunityKit Pro is another plugin, from another repository (docs/pro.md): none of its code may ship here.
# Looked for in the zip itself, not in the folder it was made from.
rm -rf build/unzipped
unzip -q "build/$SLUG.zip" -d build/unzipped
"$PHP" .github/scripts/check-no-pro.php "build/unzipped/$SLUG"
rm -rf build/unzipped
unzip -p "build/$SLUG.zip" "$SLUG/$MAIN_FILE" | grep -qE "^[ *]*Version:[[:space:]]+$VERSION\$" || { echo "::error::The zipped $MAIN_FILE is not version $VERSION"; exit 1; }

echo "Built build/$SLUG.zip ($(wc -c < "build/$SLUG.zip" | tr -d ' ') bytes, $(wc -l < build/files.txt | tr -d ' ') files), build/update.json and build/notes.md for $TAG."
