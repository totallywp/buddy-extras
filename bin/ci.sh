#!/usr/bin/env bash
# bin/ci.sh     Local CI for CommunityKit (composer ci).
#
# Replaces the GitHub CI workflow, which now runs only when started by hand
# (gh workflow run CI), because Actions minutes cost money (the owner's
# decision, 2026-12-10). Run it before you push and before every release.
#
# It checks the COMMITTED state (HEAD), never your working tree: HEAD is cloned
# into a scratch folder laid out like wp-content/plugins/ (BuddyPress beside the
# plugin, as phpstan.neon.dist expects), so a dirty tree neither breaks nor
# fakes a run. The same jobs as .github/workflows/ci.yml:
#
#   lint     php -l over every PHP file, on each supported PHP version found on
#            this machine (Local's PHP builds and PATH's php; 7.4 and 8.1-8.4
#            here, 8.0 is not installed and is covered by PHPCompatibilityWP)
#   no-pro   no code of CommunityKit Pro is here (compared with its checkout in
#            ../communitykit-pro, when there is one)
#   phpcs    PHPCS with phpcs.xml.dist
#   phpstan  PHPStan against the BuddyPress next to this checkout
#
# Every run appends one line to .git/ci-results.log (not tracked):
#   <date> <commit> PASS|FAIL <seconds>s <job results>
# Exit status 0 when every job passes.
set -uo pipefail

ROOT=$(cd "$(dirname "$0")/.." && pwd -P)
SHA=$(git -C "$ROOT" rev-parse --short HEAD) || exit 2
BP=$(cd "$ROOT/../buddypress" 2> /dev/null && pwd -P) || { echo "BuddyPress not found at ../buddypress"; exit 2; }
START=$SECONDS

W=$(mktemp -d "${TMPDIR:-/tmp}/bce-ci.XXXXXX")
mkdir -p "$W/plugins"
C=$W/plugins/communitykit-for-buddypress
git clone -q --no-hardlinks "$ROOT" "$C" || exit 2
ln -s "$BP" "$W/plugins/buddypress"
ln -s "$ROOT/vendor" "$C/vendor"
[ -f "$ROOT/../communitykit-pro/communitykit-pro.php" ] && ln -s "$(cd "$ROOT/../communitykit-pro" && pwd -P)" "$W/plugins/communitykit-pro"
echo "CI for communitykit-for-buddypress at $SHA in $W"

# PHP binaries for the lint job: one per minor version, the newest build of each.
PHPS=()
LS="$HOME/Library/Application Support/Local/lightning-services"
for v in 7.4 8.0 8.1 8.2 8.3 8.4; do
	f=$(ls -d "$LS"/php-"$v".*/bin/darwin/bin/php 2> /dev/null | sort -V | tail -1)
	[ -z "$f" ] && command -v php > /dev/null && [ "$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')" = "$v" ] && f=$(command -v php)
	[ -n "$f" ] && PHPS+=("$v|$f")
done

RESULTS=""; FAILED=0
job() { # <name> <command...>
	local name=$1 t0=$SECONDS out; shift
	out=$W/$name.log
	printf '%-10s ' "$name"
	if ( cd "$C" && "$@" ) > "$out" 2>&1; then
		echo "ok    $((SECONDS - t0))s"; RESULTS="$RESULTS $name=ok"
	else
		echo "FAIL  $((SECONDS - t0))s   (log: $out)"; tail -25 "$out" | sed 's/^/           | /'
		RESULTS="$RESULTS $name=FAIL"; FAILED=1
	fi
}
lint_with() { # <php binary>
	find . -name '*.php' -not -path './vendor/*' -not -path './node_modules/*' -not -path './.git/*' -not -path './.phpstan-cache/*' -print0 \
		| xargs -0 -n1 -P4 "$1" -l -n 2>&1 | (! grep -v '^No syntax errors detected')
}

for p in "${PHPS[@]}"; do job "lint-${p%%|*}" lint_with "${p#*|}"; done
job no-pro php .github/scripts/check-no-pro.php
job phpcs vendor/bin/phpcs -q --no-colors
job phpstan vendor/bin/phpstan analyse --memory-limit=2G --no-progress

[ $FAILED -eq 0 ] && R=PASS || R=FAIL
LINE="$(date '+%Y-%m-%d %H:%M') $SHA $R $((SECONDS - START))s$RESULTS"
echo "$LINE" | tee -a "$(git -C "$ROOT" rev-parse --git-common-dir | sed "s|^\([^/]\)|$ROOT/\1|")/ci-results.log"
exit $FAILED
