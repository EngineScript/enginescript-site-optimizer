#!/usr/bin/env bash
# Check an update from the last public release to this working copy, on the site that docker-site.sh
# started: the old version is installed and used, WordPress updates it, and what it stored must still work.
#
#   bash tests/e2e/update-check.sh           # from the latest release on GitHub
#   bash tests/e2e/update-check.sh 2.7.0     # from this release (2.7.0 or later)
#
# Run it last: it ends by deleting the plugin from the site, to check that too.
set -euo pipefail

REPO="$(cd "$(dirname "$0")/../.." && pwd)"
# docker cp needs a Windows path on Git Bash, where path conversion is switched off below.
SRC="$(cygpath -w "$REPO" 2>/dev/null || printf '%s' "$REPO")"
WP="${E2E_CONTAINER:-es-e2e-wp}"
URL=https://github.com/EngineScript/enginescript-site-optimizer/releases
SLUG=enginescript-site-optimizer
export MSYS_NO_PATHCONV=1

cli() {
	docker exec -u www-data -w /var/www/html "$WP" wp "$@"
}

phase() {
	cli eval-file /tmp/update-check.php "$1"
}

# GitHub answers "latest" with a redirect to the page of the newest release.
VERSION="${1:-$(curl -sSfI --retry 5 "$URL/latest" | tr -d '\r' | sed -n 's#^[Ll]ocation: .*/v##p')}"
[[ $VERSION =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || {
	echo "No release found: $VERSION" >&2
	exit 1
}

# The working copy as it would ship, zipped as WordPress expects an update.
docker exec "$WP" rm -rf /tmp/es-new
docker exec -u www-data "$WP" mkdir -p "/tmp/es-new/$SLUG"
for item in enginescript-site-optimizer.php uninstall.php readme.txt includes languages; do
	docker cp "$SRC/$item" "$WP:/tmp/es-new/$SLUG/"
done
docker cp "$SRC/tests/e2e/update-check.php" "$WP:/tmp/update-check.php"
docker exec -w /tmp/es-new "$WP" php -r '
	$zip = new ZipArchive();
	$zip->open( "/tmp/enginescript-site-optimizer-new.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE );
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ".", FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$zip->addFile( $file->getPathname(), substr( $file->getPathname(), 2 ) );
	}
	$zip->close();
	chmod( "/tmp/enginescript-site-optimizer-new.zip", 0644 );
'

# The old version, on a site that has nothing of the plugin.
cli option update es_test_hold_queue 1 >/dev/null
docker exec "$WP" chown -R www-data:www-data /var/www/html/wp-content/plugins
# Files that docker cp brought from Windows can be read-only.
docker exec "$WP" chmod -R u+rwX /var/www/html/wp-content/plugins
if cli plugin is-installed "$SLUG"; then
	cli plugin uninstall "$SLUG" --deactivate >/dev/null
fi
cli plugin install "$URL/download/v$VERSION/$SLUG-$VERSION.zip" --force --activate >/dev/null
[ "$(cli plugin get "$SLUG" --field=version)" = "$VERSION" ]

phase before
phase update
phase after
cli plugin uninstall "$SLUG" --deactivate >/dev/null
phase removed
cli option delete es_test_hold_queue >/dev/null
docker exec "$WP" rm -rf /tmp/es-new /tmp/enginescript-site-optimizer-new.zip
echo "Success: the update from $VERSION works."
