# End-to-end tests

These tests drive the settings screen, the six features that change data the
plugin does not own (Autoloaded Options, Post Meta, Used Coupons, Users, Uploads
Scan, and WordPress Files), and the pages that only read, such as Who Controls
This Site, Software Support, and the History. They run on a real WordPress site. The compatibility
workflow runs the browser tests and the database checks on every push and pull
request, one job per browser. Run them locally too before you push a change to
any of these features.

| File | What it does |
| --- | --- |
| `docker-site.sh` | Starts a disposable WordPress site with MariaDB in Docker, with WooCommerce, Secure Custom Fields, Sensei LMS, a classic theme that stays inactive, this plugin, and the old-site fixture |
| `fixture-oldsite.php` | Adds field groups for a theme that is gone (one active, one inactive) and 12 products that already carry their meta |
| `compat-check.php` | Checks Autoloaded Options, Post Meta, Used Coupons, and Users against the database: exact autoload flags, `LIKE` escaping, checksums of every option value and meta row, the SQL file of what removed plugins left behind (export, deletion, and import, with hard names and values), exactly which coupons each filter finds and which are trashed and deleted (skipped without WooCommerce), and which users the scan lists or passes over (other roles, posts, comments, orders, Sensei LMS students), with blocking, the login refusal, and deletion. It prints which order storage it used; CI runs it with HPOS and again with orders in the posts table |
| `update-check.sh`, `update-check.php` | Installs the last public release, uses its features, updates it to this copy with WordPress's own updater, and checks that everything it stored still works, and that deleting the plugin afterwards restores the options |
| `large-site.php` | Adds 300,000 meta rows and 5,000 autoloaded options, then times the scan, a block, the list, and switching options off and on |
| `settings.browser.js` | Opens every tab of the settings screen in Chromium, Firefox, and WebKit, saves both settings forms and checks that each keeps the settings of the other, switches the menu shortcuts on and off and opens the screen of each (with a block theme, a classic theme, and as an Editor), and opens the addresses the tools had before the tabs were regrouped |
| `autoload.browser.js` | Drives the Autoloaded Options page in Chromium, Firefox, and WebKit: switching options off and on, keeping one off (through a real WP-Cron request), deleting options left behind with the download first and the import of the file afterwards, and the WP-CLI rescue of both features |
| `postmeta.browser.js` | Drives the Post Meta page in the three browsers, with products added through the editor, the REST API, WP-CLI, and duplication, and deletes values left behind, with the download first and the import of the file afterwards |
| `content.browser.js` | Drives the Shortcodes & Blocks page in the three browsers, with sample content, a widget, one active plugin that adds its shortcodes only for visitors and its block only in the editor, and one plugin that is not active: the four lists, with no other name on them (WooCommerce and Sensei LMS are active), that the check changes no content, that a visitor sees what the lists say, the places of a name with their links to the editor and the page, a place that was dealt with, what an activated plugin changes, and a check that goes on where it stopped |
| `images.browser.js` | Drives the Large Images page in the three browsers, with images that the test makes: a PNG file full of details, a photo that WordPress scaled down, an old one that it did not, an animation, one with a smaller copy, one whose file is missing, and one that is fine. It checks which are listed and why, that the check changes no image, that the previews are small, the links, the result on the Overview, a check that goes on where it stopped, and images that were dealt with |
| `missing.browser.js` | Drives the Missing Files page in the three browsers, with files that the test uploads and then deletes: a photo whose original is still there, a file that two entries share, a document, one without some of its smaller versions, one without a size that the theme no longer has, one in the trash, and one on another server. It checks the two lists and what each row says, that the check changes no entry and no file, the links, the result on the Overview, a check that goes on where it stopped, that the WP-CLI command which the page names makes the missing versions again, files that were put back, and the warning when most files are missing |
| `users.browser.js` | Drives the Users tab in the three browsers: the scan, the optional mail-domain check, the filter and normal domains, blocking (with a real login attempt), deleting with its confirmation, marking as real, and the CSV export |
| `uploads.browser.js` | Drives the Uploads Scan page in the three browsers with harmless sample files: the scan and its five lists, the dates and the search link of a row, the preview and its delete button, the box that selects all, that a message is gone after a reload, deleting with its confirmation, what is refused (a changed file, a path in the form), a link, and a scan that goes on where it stopped |
| `corefiles.browser.js` | Drives the WordPress Files page in the three browsers, on a site with one changed, two missing, and several added files: the three lists and why each file is on its list, the search links, the preview, deleting with its confirmation, what is refused (a file of WordPress, a changed file, a path in the form, any deletion on a site that forbids it), a check that goes on where it stopped, the result in Site Health, and WordPress's own re-install, which repairs the files. The site needs access to WordPress.org |
| `exposed.browser.js` | Drives the Exposed Files page in the three browsers, on a site with private files that the web server gives away, refuses, or redirects: the three lists and why each file is on its list, that a browser without a login gets what the page says, that what a file contains is neither shown nor kept, the search links, deleting with its confirmation, what is refused (a changed file, a file of a repository, a path in the form, any deletion on a site that forbids it), the rule that blocks a repository, a site that turns its own requests away, a check that goes on where it stopped, and the result in Site Health. The web server must be Apache with `.htaccess` files |
| `access.browser.js` | Drives the page Who Controls This Site in the three browsers, on a site with accounts of several roles, one with a right of its own, and one that a small plugin hides from the Users screen: which accounts are listed and marked, their application passwords (never the password itself), that opening the page changes nothing in the database, the links, and that an account without the right to see users does not get the page |
| `privacy.browser.js` | Drives the Account Privacy settings in the three browsers: what a visitor can find out with each setting off and on, in the REST API, author addresses, the sitemap, embeds, comments, XML-RPC, and the login and lost-password forms of WordPress and WooCommerce, each with a name that exists and one that does not; that real logins, the block editor, and application passwords go on working; and that everything answers as before when the settings are off again |
| `emails.browser.js` | Drives the settings for emails to the administrator in the three browsers: who gets an email when an account is added on the Users screen, and when a new password is set with the lost-password forms of WordPress and WooCommerce, with each setting off and on. No email leaves the site |
| `comments.browser.js` | Drives the setting that turns off comments in the three browsers: what a visitor sees of a post, a product, and the feeds, with a block theme and a classic theme, and what is left in the admin area, with the setting off, on, and off again; that a post saved on the classic edit screen or with Quick Edit stays open for later; and that product reviews, order notes, messages of Sensei LMS, and notes in the block editor go on working |
| `support.browser.js` | Drives the Software Support page in the three browsers: the versions against the ones the server really has, the check of the plugins with sample plugins whose folders have the names of closed, abandoned, and unknown ones (it asks the real WordPress.org), the checks of Site Health and WooCommerce (with the number of tests on the Site Health screen), the links, what the plugin adds to Site Health, and that the page asks no other server |
| `overview.browser.js` | Drives the Overview in the three browsers: that it opens first, which tools it names as not checked, that opening it stores nothing, that each link opens its tool, and what it says after the scans of the uploads folder, the users, and the post meta have run on their own pages |
| `history.browser.js` | Drives the History page in the three browsers: that it is empty at first and that opening it stores nothing, the entries for settings, a deleted file, and a blocked account after they were changed on their own pages, for WP-CLI, and for the hourly check (through a real WP-Cron request), that nothing of what was deleted is kept, WordPress's own screens that export and erase personal data, and a history with many entries and long names |
| `transfer.browser.js` | Drives the Export & Import tab in the three browsers: the download and what is in it, the list of changes before anything is saved, saving, a file with unknown and unusable settings, files that are refused, requests without the nonce, and the two WP-CLI commands |
| `usercolumns.browser.js` | Drives the two columns on WordPress's list of users in the three browsers: the settings, the dates in the format and timezone of the site, sorting both ways with accounts that share a date or a number, the numbers of orders and their links with HPOS and with orders in the posts table (also unfinished checkouts, refunds, and orders in the Trash, which do not count), Screen Options, a phone, who sees the orders, and the list without WooCommerce |
| `coupons.browser.js` | Drives the Used Coupons page in the three browsers: the list of used-up and expired coupons and its filters (including expiry and last order, with dated orders), selected and full removal with its batches and Stop, and the tab's absence without WooCommerce. Run it last: it switches WooCommerce off and on again |
| `lib.js` | Helpers the browser tests share |
| `sqlite-site.sh` | Builds a site on SQLite with PHP's built-in server, for running `compat-check.php` on SQLite |
| `mu-plugins/es-test-breaker.php` | Breaks a page when a chosen key or option is switched off, so the tests can prove the plugin undoes the change. It can also make a plugin update wait, and keep plugins out of the Customizer, for the menu shortcuts that depend on that |
| `mu-plugins/es-test-loopback.php` | Only for PHP's built-in server: sends the site's requests to itself to a second server |

All the test data is invented. The fixture stands in for a site whose new
products get meta from field groups made for a theme that is no longer used.

## Requirements

- Docker, for the MariaDB site.
- Node.js, with the project's packages (`npm ci`, which installs
  `@playwright/test` and `@axe-core/playwright`) and Playwright's browsers
  (`npx playwright install`).
- Git Bash on Windows, or any POSIX shell.

## MariaDB site

```bash
bash tests/e2e/docker-site.sh start
```

The script prints the site address and `E2E_ADMIN_PASSWORD=...`. It accepts
`WP_VERSION` (default `7.2`), `PHP_TAG` (default `php8.3-apache`), and
`E2E_PORT` (default `8894`).

Run the database checks and the large-site check inside the container:

```bash
docker exec -u www-data -w /var/www/html es-e2e-wp wp eval-file /tmp/compat-check.php
docker cp tests/e2e/large-site.php es-e2e-wp:/tmp/large-site.php
docker exec -u www-data -w /var/www/html es-e2e-wp wp eval-file /tmp/large-site.php
```

The site keeps orders in WooCommerce's own tables (HPOS). To run the coupon
checks with orders in the posts table too, as CI does, switch the storage while
the site has no orders, run the checks, and switch back:

```bash
docker exec -u www-data -w /var/www/html es-e2e-wp wp option update woocommerce_custom_orders_table_enabled no
docker exec -u www-data -w /var/www/html es-e2e-wp wp eval-file /tmp/compat-check.php
docker exec -u www-data -w /var/www/html es-e2e-wp wp option update woocommerce_custom_orders_table_enabled yes
```

Run the browser tests, all three browsers or one (`chromium`, `firefox`, or
`webkit`) named after the script:

```bash
export E2E_ADMIN_PASSWORD=...   # printed by docker-site.sh
export E2E_WP_CLI='["docker","exec","-u","www-data","-w","/var/www/html","es-e2e-wp","wp"]'
node tests/e2e/settings.browser.js
node tests/e2e/autoload.browser.js
node tests/e2e/postmeta.browser.js chromium
node tests/e2e/content.browser.js
node tests/e2e/images.browser.js
node tests/e2e/missing.browser.js
node tests/e2e/users.browser.js
node tests/e2e/uploads.browser.js
node tests/e2e/corefiles.browser.js
node tests/e2e/exposed.browser.js
node tests/e2e/access.browser.js
node tests/e2e/privacy.browser.js
node tests/e2e/emails.browser.js
node tests/e2e/comments.browser.js
node tests/e2e/support.browser.js
node tests/e2e/overview.browser.js
node tests/e2e/history.browser.js
node tests/e2e/transfer.browser.js
node tests/e2e/usercolumns.browser.js
node tests/e2e/coupons.browser.js
```

Each test resets the site before each browser, so they can run again on the
same site. They print one line per check and write
`<name>-browser-results.txt` and any failure screenshot to `E2E_OUT` (default:
the temporary folder).

On Windows, Playwright's WebKit can crash at a page that answers a form; the run
then ends with "Target page, context or browser has been closed". Run that test
again. The build for Linux, which CI uses, does not have this problem.

Check the update from the last public release. It installs and deletes the
plugin on the site, so run it last. A version as argument picks another release,
2.7.0 or later:

```bash
bash tests/e2e/update-check.sh
```

Remove the site, its volumes, and its network when done, and then the images:

```bash
bash tests/e2e/docker-site.sh stop
docker image rm wordpress:php8.3-apache mariadb:11.8
```

## SQLite site

```bash
WORK=/c/wpt bash tests/e2e/sqlite-site.sh
php "$HOME/.local/share/wp-cli/wp-cli.phar" --path=/c/wpt/s eval-file tests/e2e/compat-check.php
```

`WORK` must be a short folder: WordPress and plugin trees are deep, and some
Windows tools skip paths over 260 characters.

To run the browser tests on this site too, install WooCommerce and Secure
Custom Fields, copy both files from `mu-plugins/` into the site, run
`fixture-oldsite.php`, and set `E2E_PHP_SERVER_ROOT` to the site folder, so the
tests start PHP's built-in server on the site's port and the next one.
