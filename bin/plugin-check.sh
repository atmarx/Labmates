#!/usr/bin/env bash
# Runs WordPress.org's Plugin Check against the release build, the files a
# site would get, not the repository with its tests and tooling.
set -euo pipefail
cd "$(dirname "$0")/.."
# The zip is only a step to release/; a stale one left in the root misleads.
trap 'rm -f labmates.zip' EXIT

npm run --silent build
rm -rf release labmates.zip
npm run --silent plugin-zip
mkdir -p release
unzip -q labmates.zip -d release

# The repository is mounted in the container at wp-content/plugins/labmates.
# Copied out as its own plugin folder, inactive, and checked under its real slug.
npx wp-env run cli bash -c '
	set -e
	rm -rf /tmp/labmates-release
	cp -r wp-content/plugins/labmates/release/labmates /tmp/labmates-release
	rm -rf wp-content/plugins/labmates-release
	mv /tmp/labmates-release wp-content/plugins/labmates-release
	wp plugin check labmates-release --slug=labmates --format=strict-table --include-low-severity-errors --include-low-severity-warnings > /tmp/labmates-check.txt 2>&1 || true
	rm -rf wp-content/plugins/labmates-release
	cat /tmp/labmates-check.txt
	! grep -qE "ERROR|WARNING" /tmp/labmates-check.txt
'
