#!/bin/bash
# Build a disposable WordPress site on SQLite, with the plugin under test copied in, for the SQLite
# compatibility check (compat-check.php). Rebuilds from scratch every time.
# Usage: WORK=<short folder> bash tests/e2e/sqlite-site.sh
set -euo pipefail

# WORK holds the site and the downloads; keep its path short, as WordPress and plugin trees are deep.
S="${WORK:?Set WORK to a short folder for the site}"
REPO="$(cd "$(dirname "$0")/../.." && pwd)"
SITE="$S/s"
DL="$S/dl"
WP=(php -d "error_reporting=E_ALL&~E_DEPRECATED" "${WP_CLI_PHAR:-$HOME/.local/share/wp-cli/wp-cli.phar}" --path="$SITE")

mkdir -p "$DL"
[ -f "$DL/wordpress.zip" ] || curl -sSfL -o "$DL/wordpress.zip" https://wordpress.org/latest.zip
[ -f "$DL/sqlite.zip" ] || curl -sSfL -o "$DL/sqlite.zip" https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip

rm -rf "$SITE" "$S/wptmp"
mkdir -p "$S/wptmp"
unzip -q "$DL/wordpress.zip" -d "$S/wptmp"
mv "$S/wptmp/wordpress" "$SITE"
rmdir "$S/wptmp"
unzip -q "$DL/sqlite.zip" -d "$SITE/wp-content/plugins"

# The SQLite drop-in, pointed at the plugin folder.
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$SITE/wp-content/plugins/sqlite-database-integration#" \
	-e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	"$SITE/wp-content/plugins/sqlite-database-integration/db.copy" >"$SITE/wp-content/db.php"

"${WP[@]}" config create --dbname=wp --dbuser=wp --dbpass=wp --skip-check --extra-php <<'PHP'
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
PHP

PASS="$(php -r 'echo bin2hex(random_bytes(12));')"
printf '%s' "$PASS" >"$S/s-admin-pass.txt"
echo "E2E_ADMIN_PASSWORD=$PASS"
"${WP[@]}" core install --url=http://127.0.0.1:8894 --title="Disposable site" --admin_user=admin --admin_password="$PASS" --admin_email=admin@example.invalid --skip-email

mkdir -p "$SITE/wp-content/plugins/enginescript-site-optimizer"
cp -r "$REPO/enginescript-site-optimizer.php" "$REPO/uninstall.php" "$REPO/includes" "$REPO/languages" "$SITE/wp-content/plugins/enginescript-site-optimizer/"
"${WP[@]}" plugin activate enginescript-site-optimizer
"${WP[@]}" core version
