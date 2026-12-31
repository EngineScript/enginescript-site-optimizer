#!/usr/bin/env bash
# Start (or remove) a disposable WordPress site with MariaDB in Docker for the browser tests.
#
#   bash tests/e2e/docker-site.sh start   # build the site and print the admin password
#   bash tests/e2e/docker-site.sh stop    # remove both containers, their volumes, and the network
#
# Environment: WP_VERSION (default 7.2), PHP_TAG (default php8.3-apache), E2E_PORT (default 8894).
# Apache listens on E2E_PORT inside the container too, so the site's requests to itself (the
# plugin's checks after a change) reach it at the same address as the browser does. PHP gets
# 512 MB, as WooCommerce needs more than the image's 128 MB under WP-CLI.
set -euo pipefail

ACTION="${1:-start}"
REPO="$(cd "$(dirname "$0")/../.." && pwd)"
# docker cp needs a Windows path on Git Bash, where path conversion is switched off below.
SRC="$(cygpath -w "$REPO" 2>/dev/null || printf '%s' "$REPO")"
WP_VERSION="${WP_VERSION:-7.2}"
PHP_TAG="${PHP_TAG:-php8.3-apache}"
PORT="${E2E_PORT:-8894}"
NET=es-e2e
DB=es-e2e-db
WP=es-e2e-wp
export MSYS_NO_PATHCONV=1

stop() {
	docker rm -f -v "$WP" "$DB" >/dev/null 2>&1 || true
	docker network rm "$NET" >/dev/null 2>&1 || true
}

if [ "$ACTION" = "stop" ]; then
	stop
	exit 0
fi

stop
docker network create "$NET" >/dev/null
docker run -d --name "$DB" --network "$NET" --memory 1g --cpus 1 \
	-e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=wp -e MARIADB_USER=wp -e MARIADB_PASSWORD=wp \
	mariadb:11.8 >/dev/null
docker run -d --name "$WP" --network "$NET" --memory 2g --cpus 2 -p "127.0.0.1:$PORT:$PORT" \
	-e WORDPRESS_DB_HOST="$DB" -e WORDPRESS_DB_USER=wp -e WORDPRESS_DB_PASSWORD=wp -e WORDPRESS_DB_NAME=wp \
	-e WORDPRESS_DEBUG=1 -e WORDPRESS_CONFIG_EXTRA="define( 'WP_DEBUG_LOG', true ); define( 'WP_DEBUG_DISPLAY', false ); define( 'DISABLE_WP_CRON', true );" \
	--entrypoint sh "wordpress:$PHP_TAG" -c \
	"echo 'memory_limit = 512M' > /usr/local/etc/php/conf.d/zz-e2e.ini && sed -i 's/^Listen 80\$/Listen $PORT/' /etc/apache2/ports.conf && sed -i 's/<VirtualHost \\*:80>/<VirtualHost *:$PORT>/' /etc/apache2/sites-available/000-default.conf && exec docker-entrypoint.sh apache2-foreground" >/dev/null

# WP-CLI in the site container.
docker exec "$WP" sh -c 'curl -sSfL --retry 5 -o /usr/local/bin/wp https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar && chmod +x /usr/local/bin/wp'

for _ in $(seq 1 60); do
	if docker exec "$WP" test -f /var/www/html/wp-config.php && docker exec "$DB" mariadb -uwp -pwp -e 'SELECT 1' wp >/dev/null 2>&1; then
		break
	fi
	sleep 2
done

cli() {
	docker exec -u www-data -w /var/www/html -e WP_CLI_CACHE_DIR=/tmp/wp-cli-cache "$WP" wp "$@"
}

docker exec "$WP" chown -R www-data:www-data /var/www/html
cli core download --version="$WP_VERSION" --force --skip-content >/dev/null
PASS="$(od -An -N12 -tx1 /dev/urandom | tr -d ' \n')"
cli core install --url="http://127.0.0.1:$PORT" --title="Disposable site" --admin_user=admin --admin_password="$PASS" --admin_email=admin@example.invalid --skip-email >/dev/null
# A classic theme, for the menu shortcuts that need a block theme. It comes before the plugins: see the
# note about Sensei below.
cli theme install twentytwentyone >/dev/null
cli plugin install woocommerce secure-custom-fields sensei-lms --activate >/dev/null
# Sensei's first activation sends the next admin screen to its setup wizard, which also ends
# WP-CLI commands that load the admin; skip the wizard.
cli option delete sensei_activation_redirect >/dev/null
cli option update sensei_suggest_setup_wizard 0 >/dev/null
# A new site's Action Scheduler runs in a transitional mode that ignores "unique" until its
# migration ends; established sites have finished it.
cli option update action_scheduler_migration_status complete >/dev/null
# WooCommerce's first activation starts background requests that save the plugin list again;
# let them finish, so they cannot drop a plugin activated after them.
sleep 10

# The plugin under test, as it would ship.
docker exec "$WP" mkdir -p /var/www/html/wp-content/plugins/enginescript-site-optimizer /var/www/html/wp-content/mu-plugins
for item in enginescript-site-optimizer.php uninstall.php includes languages; do
	docker cp "$SRC/$item" "$WP:/var/www/html/wp-content/plugins/enginescript-site-optimizer/"
done
docker cp "$SRC/tests/e2e/mu-plugins/es-test-breaker.php" "$WP:/var/www/html/wp-content/mu-plugins/"
docker cp "$SRC/tests/e2e/fixture-oldsite.php" "$WP:/tmp/fixture-oldsite.php"
docker cp "$SRC/tests/e2e/compat-check.php" "$WP:/tmp/compat-check.php"
docker exec "$WP" chown -R www-data:www-data /var/www/html/wp-content
cli plugin activate enginescript-site-optimizer >/dev/null
cli eval-file /tmp/fixture-oldsite.php

# WooCommerce's background requests can still save the plugin list without a plugin activated meanwhile:
# activate what is missing again, wait, and check, a few times.
for attempt in 1 2 3; do
	missing=""
	for plugin in enginescript-site-optimizer secure-custom-fields sensei-lms woocommerce; do
		cli plugin is-active "$plugin" || missing="$missing $plugin"
	done
	[ -z "$missing" ] && break
	if [ "$attempt" = 3 ]; then
		echo "Not active:$missing; the site is not ready." >&2
		exit 1
	fi
	# shellcheck disable=SC2086 # the list is words
	cli plugin activate $missing >/dev/null
	sleep 10
done

echo "Site: http://127.0.0.1:$PORT  WordPress $(cli core version)  $(docker exec "$WP" php -r 'echo "PHP ", PHP_VERSION;')  MariaDB $(docker exec "$DB" mariadb -V | grep -o '[0-9]*\.[0-9]*\.[0-9]*-MariaDB' | head -1)"
echo "E2E_ADMIN_PASSWORD=$PASS"
