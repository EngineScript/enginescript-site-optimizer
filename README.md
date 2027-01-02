# EngineScript Site Optimizer

[![Codacy Badge](https://app.codacy.com/project/badge/Grade/cf82cdb35973466abe7895e6d37666ed)](https://app.codacy.com/gh/EngineScript/enginescript-site-optimizer/dashboard?utm_source=gh&utm_medium=referral&utm_content=&utm_campaign=Badge_grade)
[![GitHub License](https://img.shields.io/badge/License-GPL%20v3-green.svg?logo=gnu)](https://www.gnu.org/licenses/gpl-3.0.html)
[![WordPress Compatible](https://img.shields.io/badge/WordPress-7.0%2B-blue.svg?logo=wordpress)](https://wordpress.org/)
[![PHP Compatible](https://img.shields.io/badge/PHP-8.3%2B-purple.svg?logo=php)](https://www.php.net/)

## Current Version

[![Version](https://img.shields.io/badge/Version-2.7.1-orange.svg?logo=github)](https://github.com/EngineScript/enginescript-site-optimizer/releases/latest/download/enginescript-site-optimizer-2.7.1.zip)

## Description

EngineScript Site Optimizer turns off WordPress features that you do not need and sets resource hints. Its tools find and remove what a site collects over time: options and post meta that removed plugins left behind, used coupons, bot accounts, and files that do not belong in the uploads folder. It also finds content that uses the shortcodes and blocks of a removed plugin, finds images that are much larger than a website needs, compares the files of WordPress with the official ones, lists the accounts that can change the site, can hide usernames from visitors, and shows until when the software of your server gets security fixes.

Every setting starts turned off, and no tool changes anything until you tell it to. Choose what suits your site and check the effects on your theme and plugins.

## Features

- **Overview:** The first tab shows the last result of every tool that looks for problems: what needs attention, what has not been checked, and where nothing was found, each with a link to its tool; it starts no scan and changes nothing
- **History:** The second page of the Overview tab lists what was done with this plugin: what was deleted, blocked, or switched, and which settings changed, with the time and who did it, on a page, with WP-CLI, or by a scheduled check; it has names and numbers, never the deleted contents, keeps the newest 500 entries for a year at most, and is part of what WordPress's tools for personal data export and erase
- **Header Cleanup:** Remove generator output from the page head and feeds, RSD links from the page head, shortlinks and the REST API link from the page head and the HTTP response header, and oEmbed discovery and feed links from the page head
- **Script Optimization:** Disable WordPress emojis, remove jQuery Migrate, and limit the Heartbeat (off on the front end, every 120 seconds on admin screens outside the editors)
- **Style Optimization:** Remove inline styles from recent comments widget and disable classic theme styles
- **Editor and Admin:** Stop loading patterns from the WordPress.org Pattern Directory, and turn off WordPress's AI support
- **Resource Hints:** Configure DNS prefetch and preconnect for HTTPS domains used by your site
- **Jetpack Promotions:** Disable Jetpack promotional messages and Blaze promotions
- **Menu Shortcuts:** Add links to the admin menu, one by one or all at once, for screens that WordPress and WooCommerce have but give no menu item: all patterns, navigation menus, templates, template parts, styles, the Customizer, plugin upload, plugin updates, the Site Health information, and the WooCommerce logs
- **Users List:** Add two columns to Users > All Users, each with its own setting: the registration date, and the number of WooCommerce orders with a link to them; a click on a heading sorts the list by it
- **Emails to the Administrator:** Stop three kinds of email to the administration email address, each with its own setting: about a new account, about a new password set with the lost-password form of WordPress or WooCommerce, and about automatic updates that went well; emails to the users, and about updates that failed, are still sent
- **Comments:** Turn off comments, pingbacks, and trackbacks on the whole site with one setting: the form, the comments that are there, their feeds, and the places in the admin area that lead to them are gone; nothing is deleted, and product reviews, order notes, the private messages of Sensei LMS, and the notes in the block editor keep working
- **Autoloaded Options:** A page on the Database tab that lists the options WordPress loads on every page, largest first, with the plugin or theme each probably belongs to (from folder names, a search of the installed code, or a recording of which options pages read); stop loading the ones you select, with an automatic check that undoes a change that breaks the home page or the dashboard, and WP-CLI commands to restore everything; keep an option off when a plugin switches it on again; delete the options a removed plugin left behind, after downloading them as an SQL file
- **Post Meta:** A page on the Database tab that lists the meta keys the posts of a type carry and who probably writes each one (WordPress, WooCommerce, an ACF field group, a plugin or theme, or no installed code), records which keys a save writes and which code wrote them, and blocks leftover keys on new posts, with an automatic check that undoes a block that breaks a page, and WP-CLI commands to lift every block; deletes the values a removed plugin or theme left on the posts of a type, after downloading them as an SQL file
- **Shortcodes & Blocks:** A page on the Database tab that finds content which still uses a shortcode or block of a plugin or theme that is gone: shortcodes that visitors see as plain text, blocks that are missing from the page without a message, and blocks that still show their saved contents, each on a list of its own, with one more for what is not certain; it reads posts, pages, products, patterns, menus, templates, and text widgets, searches the code of the installed plugins and themes for each name, and asks the site for public pages as a visitor would, so that a shortcode which a plugin adds only for visitors is not listed; each name leads to the places that use it, with links to edit and view them; it never changes content, and does not read custom fields, where page builders often keep theirs
- **Large Images:** A page on the Media tab that finds images in the Media Library which are much larger than a website needs: more than 50% over 1,920 pixels on the longer side, or over the file size that Google Chrome's own test of a page allows for the dimensions; each row shows the dimensions, the file size and the format, the possible saving, why the image is listed, and the page it was uploaded to; a smaller WebP or AVIF copy beside an image counts in its place, and the originals that WordPress keeps are counted apart; it only reports, and never changes an image
- **Missing Files:** A page on the Media tab that finds entries in the Media Library whose file is no longer on the server, or whose smaller versions are missing, such as thumbnails; each row shows where the file belongs, what is missing, what is still there, and the page it was uploaded to; files that a plugin keeps in outside storage do not count as missing; it only reports, and never changes an entry or a file
- **Used Coupons:** With WooCommerce active, a page on the WooCommerce tab that lists the coupons that can no longer be used (usage limit reached, or expired), with filters for codes that contain or start with some text, the user who created them, one-time coupons, coupons never used, coupons that expired or were last ordered more than 3 to 24 months ago; it moves the selected ones, or all that match, to the Trash or deletes them permanently; each coupon is checked again just before it is removed, removing all of them runs in the background in batches, and orders keep the codes and discounts they used
- **Users:** On single sites, a tab that scans Subscribers and Customers with no posts, comments, orders, or Sensei LMS course data for signs of bot accounts (disposable or uncommon mail domains, domain endings often used for spam, sign-up bursts, links in the profile, random-looking names), with an optional check of whether uncommon mail domains can receive mail; it blocks the selected accounts, which can be undone, deletes only blocked ones after a confirmation, and exports the list as CSV
- **Uploads Scan:** A page on the Security tab that scans the uploads folder for files that do not belong there: program code for the server such as PHP, files that hide what they are (code in an image, two endings, invisible characters in the name, links), files that change the rules of the server, files that can harm visitors, and files that should not be public, such as backups, logs, and keys; each row says why the file is listed, shows its dates, and has links that show its contents as text and search Google for its name; it deletes the selected files permanently after a confirmation, and only while they are unchanged since the scan; on a network it is for network administrators
- **WordPress Files:** A page on the Security tab that compares the files of WordPress with the official list that WordPress.org publishes for the installed version and language; it lists files that were changed, files that are not part of WordPress, and files that are missing, says why each one is listed, and has links that show its contents as text and search Google for its name; it deletes the selected files that are not part of WordPress permanently after a confirmation, and only while they are unchanged since the check; when files were changed or are missing, it shows WordPress's own button that installs the same version again; Site Health shows the last result; on a network it is for network administrators
- **Exposed Files:** A page on the Security tab that looks for private files in the main folder of the site, the folder of WordPress, and `wp-content`: settings files such as `.env`, copies of `wp-config.php`, database dumps, archives, logs, keys, old copies of files, PHP files that only print the setup of the server, and `.git` and `.svn` folders; the site then asks itself for each one as a visitor would, and the page says which are public; it never shows or keeps what a file contains; it deletes the selected files permanently after a confirmation, and says how to block a `.git` folder; Site Health shows the last result; on a network it is for network administrators
- **Who Controls This Site:** A page on the Security tab that lists every account that can change the site: the administrators, and every other account that can change code, switch plugins or themes, change the settings, or manage accounts; each row shows what the account can do, its role, when it was registered, and its application passwords with their creation, last use, and last address; it searches the database itself, so it also finds an account that something hides from the Users screen, and marks it, as well as rights that do not fit the role; it changes nothing and links to WordPress's own screens; on a network it also lists the super administrators, and is for network administrators
- **Account Privacy:** A page on the Security tab with four settings: hide usernames from visitors (in the REST API, addresses such as `?author=1`, the sitemap, embeds, and comments, and in the answers of the login and lost-password forms of WordPress and WooCommerce), turn off author pages, turn off XML-RPC with its pingbacks, and turn off application passwords; each one says what can stop working
- **Software Support:** A page on the Security tab that shows the versions of PHP, the database, the web server, the object cache server, and the operating system, and until when their makers fix security problems in them. The dates come from a list that ships with the plugin, so opening the page contacts no other server; a button runs the tests of WordPress's Site Health screen and reads the status data of WooCommerce, and shows both results on the page; the plugin also adds a test of the software to Site Health, which warns when support has ended
- **Closed and Abandoned Plugins:** A list on the Software Support page of the installed plugins that WordPress.org has closed, with the date and the reason, and of those without an update for two years, because WordPress tells you about neither; a button asks WordPress.org, which gets the folder names of the plugins, not the address of the site; plugins that are not on WordPress.org are named as not checked, and Site Health shows the last result
- **Export & Import:** A tab that downloads the settings as a readable JSON file and brings them in on another site: it lists what would change, with the value now and the value in the file, and saves only after you confirm; WP-CLI commands do the same. The file holds settings only, no scan results, accounts, passwords, or address of the site
- **Explained Settings:** Every setting says what it does, its effect on the site, and its performance gain or cost

## Installation

### Manual Installation

1. Download the latest release from the [releases page](https://github.com/EngineScript/enginescript-site-optimizer/releases)
2. Upload the plugin files to the `/wp-content/plugins/enginescript-site-optimizer` directory
3. Activate the plugin from the Plugins menu in WordPress
4. Configure the plugin under **Settings > Site Optimizer**

## Usage

1. Navigate to the Site Optimizer menu in your WordPress admin dashboard (under Settings)
2. Enable the optimization features you want to use, on the Front End tab, the Admin & Services tab, and the Account Privacy page of the Security tab
3. Configure resource hint domains if needed, on the Front End tab
4. Save your changes; each of these pages is saved on its own
5. Open the other tabs for the tools: Database, WooCommerce, Users, and Security. The Overview, the first tab, shows what they found, and its second page, the History, what was done with them
6. To use the same settings on another site, download them on the Export & Import tab and bring the file in there

All feature toggles start disabled. On multisite, configure each site's settings
separately; network activation does not create shared network settings.

### Resource Hint Lists

Preconnect and DNS Prefetch lists start empty. Optional domain suggestions appear
as selectable text below each field. Copy only the domains your site uses, enable
the setting and save. Existing saved lists are preserved.

Enter one HTTPS domain per line, such as `https://cdn.example.com`. Paths other
than a trailing slash, query strings, fragments and credentials are rejected.
Preconnect accepts an omitted port or port 443. DNS prefetch uses only the
domain name, even if an accepted entry includes a port. Each entry must be valid
as written: a malformed port, for example, is rejected and not corrected.

Each list allows 32,768 bytes in total, 100 nonblank lines and 512 bytes per
nonblank line. These limits apply before trimming or removing duplicate and
invalid entries. Empty or ASCII-space-only lines are blank.

Saving a blank list clears it. Within the limits, invalid entries are omitted;
an entirely invalid list is saved empty. A malformed or oversized submission
retains the previous list. An oversized saved list produces no plugin hints
until corrected. Legacy custom-port preconnect entries are skipped without
rewriting their saved text until you explicitly save the settings.

Use hints for domains your pages actually need and measure their effect on your
site. Browsers decide whether to use them; adding a hint does not establish a
performance improvement. The plugin adds its hints to front-end pages only, not
to the admin area or the login screen.

## Settings Protection

Settings submissions use WordPress Settings API nonce and capability checks.
The plugin checks the input type and the original text of each domain, escapes
settings output for its context, and reports rejected lines without repeating
submitted domains or credentials.

Domain validation rejects IP literals, localhost and configured reserved domain
name suffixes. It checks domain name syntax without resolving DNS. An accepted
domain can still resolve to a private address in a visitor's environment; the
plugin does not verify its DNS destination or connect to the domain from the
server.

## Quality Checks

The repository configures coding standards, static analysis, dependency checks,
unit tests, native WordPress tests and WordPress Plugin Check in GitHub Actions.
Passing results must be checked against the exact commit and resolved tool
versions. [Plugin Check](https://wordpress.org/plugins/plugin-check/) provides
automated checks; passing them does not guarantee WordPress.org approval or
replace manual review.

## Frequently Asked Questions

### Will this plugin work with my theme?

Compatibility depends on which features your theme and plugins use. Enable
options one at a time and check the affected pages, editor and admin screens.

### What does "Remove jQuery Migrate" do?

jQuery Migrate supports older jQuery APIs. Removing it can affect scripts that
depend on those APIs. Check your theme and plugins before enabling this option.

### What does "Disable WordPress Emojis" do?

This option disables selected WordPress emoji scripts, styles and conversion
filters. Check emoji rendering in the site, editor, feeds and email if you use
those features.

### Will removing the WordPress version improve security?

The option removes WordPress's generator output from the page head and from
feeds. Other version indicators, such as version arguments on asset URLs, can
remain. It does not fix vulnerabilities or replace WordPress, theme and plugin
updates.

### How do I copy my settings to another site?

Open the Export & Import tab, download the settings, and choose the file on the
same tab of the other site. It lists what would change and saves nothing before
you confirm. Settings that are not in the file stay as they are. With WP-CLI:

```bash
wp site-optimizer settings export > site-optimizer-settings.json
wp site-optimizer settings import site-optimizer-settings.json --dry-run
wp site-optimizer settings import site-optimizer-settings.json
```

On a network each site has settings of its own, so add `--url` to name the site.
The file also holds the mail domains that count as normal on the Users tab; they
can name a company or a client.

### What happens when I deactivate or delete the plugin?

Deactivation retains settings. Deleting the plugin through WordPress runs its
uninstall cleanup, including separate site settings across multisite networks.
Pause site creation and settings changes during removal. Large installations
may need an operator-run uninstall with sufficient time and memory. If cleanup
fails, the plugin files stay in place and the message gives the reason and, on
a network, the IDs of the sites that could not be cleaned. Resolve the reported
problem and retry removal.

Options you stopped from loading on every page on the Autoloaded Options page
are loaded on every page again before anything is deleted, with the exact
autoload setting each one had, on every site of a network. An option whose
setting other code has changed since is left alone. If an option cannot be
restored, nothing on that site is deleted and the uninstall stops.
Deactivation changes no option, but an option you keep off is not switched off
again while the plugin is inactive. While any option is switched off, the
Autoloaded Options page and the plugin's row on the Plugins screen say so.

### What if switching an autoloaded option off breaks my site?

It rarely does, because code that needs the option still gets it. After each
change the plugin loads the home page and the dashboard, and undoes the change
if either answers with a server error. To undo every change from the command
line, run `wp site-optimizer autoload restore --all`. If a plugin keeps WP-CLI
from starting, skip every plugin and theme and load only the command:

```bash
wp --skip-plugins --skip-themes \
  --require=wp-content/plugins/enginescript-site-optimizer/includes/class-es-optimizer-autoload-command.php \
  site-optimizer autoload restore --all
```

### What if a plugin switches an option on again?

Some plugins set the autoload setting of an option each time they save it.
Select the option in the "Switched off by Site Optimizer" list and have it
kept off. An hourly task then switches it off again when it finds it loading
on every page, and the list shows how often that happened. The task runs only
while an option is kept off, and not while the plugin is inactive.

### Why do my new posts get meta from a plugin or theme I no longer use?

Usually because its field definitions are still stored in the database: field
groups made with Advanced Custom Fields stay active after the theme they were
made for is gone, and their fields are saved on every new post. The Post Meta
page lists the keys the posts of a type carry and who probably writes each one.
Record your saves, add a new post, and save it to see exactly which keys a save
writes and which code wrote them. For an ACF field, deactivate its field group
in ACF; for any other key, block it on new posts. Blocking changes no stored
value.

### What if blocking a meta key breaks something?

After each block the plugin loads the home page, the newest post of the type,
the dashboard, and the "Add New" screen, and undoes the block if any answers
with a server error. Keys that WordPress or WooCommerce needs, and keys
registered for the REST API, cannot be blocked. To lift every block from the
command line, run `wp site-optimizer meta unblock --all`. If a plugin keeps
WP-CLI from starting, skip every plugin and theme and load only the command:

```bash
wp --skip-plugins --skip-themes \
  --require=wp-content/plugins/enginescript-site-optimizer/includes/class-es-optimizer-meta-command.php \
  site-optimizer meta unblock --all
```

### How do I delete what a removed plugin left behind?

Open the "Left behind" list on the Autoloaded Options page or the Post Meta page
and search the installed code. The list then shows the names that the search
found in no plugin, no theme, and not in WordPress. Select the ones to delete.
The next page shows their values, and for a meta key also where else its name
is stored. Download the values as an SQL file, confirm that you saved it, and
delete them. Nothing is deleted that you did not download first, or whose
value has changed since. If one of the selected meta keys has changed, none of
them is deleted, so the file always holds exactly what was deleted.

The search reads PHP files. It cannot see a name that only the settings of a
page builder, a script, or another system that reads the database uses, and it
skips PHP files over 2 MB, folders named `node_modules`, and linked folders
inside a plugin or theme. Names that start like an installed plugin or theme,
keys of ACF fields, and registered settings and meta keys are never listed. So
look at the values before you delete them, and make a backup of the database.

### How do I put deleted options or meta back?

Import the SQL file you downloaded into the database of the same site, for
example with `wp db import <file>`, and then run `wp cache flush`. An option
that exists again by then keeps its current value. Post meta values that are
still there, or were already put back, are left as they are too, so importing
a file twice does no harm. After options are deleted, the plugin loads the
home page and the dashboard, and puts the options back at once if either
answers with a server error. After meta values are deleted, it loads the home
page, the newest post of the type, the dashboard, and the "Add New" screen,
and tells you to import the file if one fails.

### What do I do with the names on the Shortcodes & Blocks page?

Open the places of a name and edit each one: take the shortcode or block out,
or put something else there. If you still need it, activate the plugin or theme
that had it, or install it again; "Search on Google" helps to find out which one
that was. Start with the lists "Shown as text" and "Missing from the page",
because visitors notice those. A block under "Still shown" has kept its
contents, so it can wait.

The page does not change your content. It reads the content and the text
widgets, but no custom fields, where page builders often keep theirs, and it
leaves out the trash and old revisions. The search of the installed code skips
files over 2 MB. So open a page as a visitor before you take something out of it
that is on the list "Not certain".

### What do I do with the images on the Large Images page?

An image can be large on purpose, such as a picture in a portfolio, or a product
photo that visitors zoom in on. Leave those as they are. For the others there
are two ways:

- An image optimizer plugin or service can make all of them smaller. The
  addresses of the images usually stay the same, so the pages need no change.
- Or make a smaller version on your computer, 1,920 pixels wide or less and
  saved as WebP, upload it, and choose it on the page in place of the old image.

Keep a copy of the original in either case. The possible saving is an estimate:
a photo with many fine details can need a larger file. It is about the full
version of an image. WordPress also makes smaller versions, and sends them where
a page shows the image smaller, so the saving for one visitor can be less.
Images of themes and plugins, SVG images, and files that are not in the Media
Library are not checked.

### What do I do with the entries on the Missing Files page?

- **Most files are missing:** the uploads folder itself is the problem. It was
  not copied in full when the site moved, or the server cannot reach it. Put the
  folder back from a backup or from the old server, and do not delete the
  entries.
- **A single file is missing:** put the file back in the place that the row
  shows. Without a copy of it, upload another file, choose it on the page, and
  then delete the old entry in the Media Library.
- **Smaller versions are missing:** WordPress can make them again from the file,
  with a plugin that regenerates thumbnails or with
  `wp media regenerate --only-missing`.

Files that a plugin has moved to outside storage are counted, but not checked
there. The page does not look for unused files, because nothing can tell safely
that a file is not used.

## Development

### Requirements

- Plugin runtime: PHP 8.3 or higher and WordPress 7.0 or higher
- Development tools: Composer and a PHP version that satisfies `composer.json`

### Set Up the Development Environment

1. Clone this repository: `git clone https://github.com/EngineScript/enginescript-site-optimizer.git`
2. Install the development tools: `composer install --no-interaction --prefer-dist`, then `npm ci`.
   Both lock files are tracked, so your machine and CI install the same versions of the tools. These
   tools are separate from the plugin's PHP 8.3 runtime minimum.
3. Run the static checks and the unit tests with `composer check-all`.
4. Submit changes for the [WordPress Compatibility workflow](.github/workflows/wp-compatibility-test.yml).

`composer test` runs the unit suite on any machine. The workflow runs it as well,
before selecting PHPUnit 9.6 for the native WordPress tests. Those tests run in the
workflow only: it generates its installer, native bootstrap, tests and config on the
runner, and there is no checked-in local WordPress installer.

### PHP Compatibility

The declared plugin minimum is PHP 8.3. The workflow covers PHP 8.3–8.5 with
WordPress 7.0, latest and nightly, plus a lowest-dependency lane. A compatibility
claim requires a successful run for the exact reviewed commit and resolved
versions. Static analysis and a Composer installation alone do not establish it.

## Development & Maintenance

### Automated WordPress Compatibility

This repository uses GitHub Actions to test the plugin against supported PHP and WordPress versions. The compatibility workflow runs WordPress Plugin Check, PHPCS, PHPMD, Psalm, PHPStan, dependency security checks, and generated WordPress integration tests.

### Automated Testing

The GitHub workflow defines isolated unit and generated native WordPress tests. Its configured matrix includes:

- PHP versions: 8.3, 8.4, 8.5
- WordPress versions: 7.0, latest, nightly

Compatibility acceptance requires a successful run for the exact source commit;
the configured matrix alone does not establish a passing result.

### End-to-End Tests

The Autoloaded Options, Post Meta, Used Coupons, and Users pages change data
that other plugins own, so they also have end-to-end tests in `tests/e2e/`: browser
tests in Chromium, Firefox, and WebKit on a disposable WordPress site with
MariaDB, WooCommerce, and field groups like those a removed theme leaves
behind; database checks for MariaDB, MySQL, and SQLite; an update from the
latest release; and a large-site timing check. The compatibility workflow runs
the browser tests in all three browsers, the MariaDB database checks, and the
update check on every push and pull request; see
[tests/e2e/README.md](tests/e2e/README.md) to run them locally.

## Contributing

Contributions are welcome. Please feel free to submit a pull request.

1. Fork the project
2. Create your feature branch: `git checkout -b feature/new-optimization`
3. Commit your changes: `git commit -m 'Add some new optimization'`
4. Push to the branch: `git push origin feature/new-optimization`
5. Open a Pull Request

## License

This project is licensed under the GPL-3.0-or-later license. See the [LICENSE](LICENSE) file for details.

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for a list of changes in each release.

## Credits

- Developed by [EngineScript](https://github.com/EngineScript)
- Special thanks to all contributors

## Support

For support, please open an issue in the GitHub repository or contact us at [support@enginescript.com](mailto:support@enginescript.com).

Report suspected vulnerabilities privately using [SECURITY.md](SECURITY.md).
