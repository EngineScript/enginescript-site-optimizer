# Changelog

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Unreleased

### Added

- Overview: the settings page has a new first tab that shows the last result of every tool that looks for problems: what needs attention, what has not been checked, and where nothing was found. Each entry links to its tool. It starts no scan and changes nothing. The settings that used to open first are now on the Front End tab.
- History: a second page on the Overview tab lists what was done with this plugin: what was deleted, blocked, or switched, which settings changed, when, and who did it, on a page, with WP-CLI, or by a scheduled check. It has names and numbers, never the deleted contents, so nothing can be restored from it. The newest 500 entries are kept, for a year at most, on the site itself; they are not loaded on other pages, and uninstalling the plugin deletes them. WordPress's tools that export and erase personal data include them.
- Export and import: a new tab downloads the settings as a readable file, which you can bring in on another site. The page lists what would change and saves only after you confirm; settings that are not in the file stay as they are. The WP-CLI commands `wp site-optimizer settings export` and `wp site-optimizer settings import` do the same.
- Software support: the Security tab shows the versions of PHP, the database, the web server, the object cache server, and the operating system, and until when their makers fix security problems in them. The dates ship with the plugin and come from endoflife.date. A button runs the tests of WordPress's Site Health screen and reads the status data of WooCommerce, and shows both results on the page. Site Health gets a test that warns when the support of your server software has ended, and its warning about autoloaded options links to the Autoloaded Options page.
- Closed and abandoned plugins: the Software Support page asks WordPress.org about your plugins when you click a button. It lists the plugins that were closed there, for example for a security problem, with the date and the reason, and the ones that had no update for two years. WordPress tells you about neither. Plugins that are not on WordPress.org, such as paid ones, are named as not checked. The check sends the folder names of your plugins, not the address of your site. Site Health shows the last result. On a network the check is for network administrators.
- Account privacy: the Security tab has four new settings, all off at first. "Hide Usernames" closes the places where WordPress tells visitors the usernames of your site: the list of users in the REST API, addresses such as `?author=1`, the sitemap of authors, the author of an embedded post, and the code around comments. The login and lost-password forms, WooCommerce's too, then give the same answer whether an account exists or not. "Disable Author Pages" turns off the pages and feeds with the posts of one author. "Disable XML-RPC" refuses every request to `xmlrpc.php`, pingbacks included. "Disable Application Passwords" stops apps and other sites from logging in with one, and keeps the stored ones for later. Each setting says what can stop working. On a network each site has its own.
- Who controls this site: the Security tab lists every account that can change your site: the administrators, and every other account that can change code, switch plugins or themes, change the settings, or manage accounts. Each row shows what the account can do, its role, when it was registered, and its application passwords with their last use. The page searches the database itself, so it also finds an account that something hides from the Users screen, and marks it, as it marks rights that do not fit the role. It changes nothing: each account links to WordPress's own screen. On a network it also lists the super administrators, and is for network administrators.
- WordPress files: the Security tab compares the files of WordPress with the official list that WordPress.org publishes for your version, when you click a button. It lists files that were changed, files that are not part of WordPress, and files that are missing. Each row says why the file is listed, and has a link that searches Google for its name; another link shows the contents. Files that are not part of WordPress can be deleted after a confirmation. This is permanent. When files were changed or are missing, the page shows WordPress's own button that installs the same version again. Site Health shows the last result. On a network the check is for network administrators.
- Exposed files: the Security tab looks for private files in the main folder of your site, the folder of WordPress, and `wp-content`, when you click a button: settings files such as `.env`, copies of `wp-config.php`, copies of the database, archives, logs, keys, and `.git` folders. Your site then asks itself for each one, as a visitor would, and the page shows which ones are public. What a file contains is never shown or kept. Files can be deleted after a confirmation, which is permanent; for a `.git` folder the page shows a rule that blocks it. Site Health shows the last result. On a network the check is for network administrators.
- Uploads scan: the Security tab finds files in the uploads folder that do not belong there: PHP and other program code, files that hide what they are, files that change the rules of the server, web pages and programs that can harm visitors, and backups, logs, and keys that should not be public. Each row says why the file is listed and when it was uploaded, modified, and changed on the disk, and has links that show its contents and search Google for its name. You can select files one by one or all on a page, and delete them after a confirmation. This is permanent. On a network the scan is for network administrators.
- Left-behind shortcodes and blocks: a new page on the Database tab finds content that still uses a shortcode or block of a plugin or theme that is gone, when you click a button. One list has the shortcodes that visitors see as text, such as `[old_form id="4"]`, one the blocks that are missing from the page without a message, one the blocks that still show their saved contents, and one what is not certain. Each row says how many places use the name, leads to them, with links to edit and view each one, and has a link that searches Google. The check reads posts, pages, products, patterns, menus, templates, and text widgets, searches the installed code for each name, and asks your own site for public pages, as a visitor would. It never changes your content. Custom fields, where page builders often keep theirs, are not read.
- Large images: a new Media tab finds images in the Media Library that are much larger than a website needs, such as photos straight from a phone, when you click a button. An image is listed when its dimensions or its file size are more than 50% larger than they should be: 1,920 pixels on the longer side, and the file size that Google Chrome's own test of a page allows for that many pixels, which is 338 KB for 1,920 by 1,080 pixels. Each row shows the dimensions, the file size and the format, how much a smaller version could save, and why the image is listed, and links to the image and to the page it was uploaded to. The page also counts the originals that WordPress keeps beside smaller versions. The savings are estimates, and no image is changed.
- Missing files: a second page on the Media tab finds entries in the Media Library whose file is no longer on the server, so that visitors see a broken image or a dead link, when you click a button. This happens after a move to another server, or when a folder was not restored in full. One list has the entries whose file is missing, and one those whose smaller versions are missing, such as thumbnails. Each row shows where the file belongs, what is missing and what is still there, and the page it was uploaded to. Files that a plugin keeps in outside storage do not count as missing. It only reports, and never changes an entry or a file.
- Users list: two settings on the Admin & Services tab add columns to Users > All Users, where a click on the heading sorts the list: the registration date, and the number of WooCommerce orders, which links to the orders of that customer. Only people who can edit orders see the second one. Both are off at first.
- Emails to the administrator: three settings on the Admin & Services tab each stop one kind of email to the administration email address: the one about a new account, the one about a new password that somebody set with the lost-password form (WooCommerce sends it for customers too), and the one about automatic updates that went well. New users still get their own email, and WordPress still sends its emails about updates that failed. All are off at first.
- Turn off comments: a setting on the Admin & Services tab turns off comments, pingbacks, and trackbacks on the whole site. The form, the comments that are there, the comment feeds, and the places in the admin area that lead to comments are gone. Nothing is deleted: with the setting off again, every comment is back. WooCommerce's product reviews and order notes, the private messages of Sensei LMS, and the notes in the block editor keep working. It is off at first.
- Menu shortcuts: the Admin & Services tab has a list of links you can add to the admin menu, one by one or all at once. They open screens that WordPress and WooCommerce have, but that have no menu item: all patterns, navigation menus, templates, template parts, styles, the Customizer, plugin upload, plugin updates, the Site Health information, and the WooCommerce logs. All are off at first, and people see only the links to screens they may open.
- Delete the options that removed plugins left behind: the Autoloaded Options page has a "Left behind" list of the options that a search of the installed code found nowhere and that no recorded page read. Before a deletion you see the values and download them as an SQL file, which puts them back when you import it. When the home page or the dashboard answers with a server error after the deletion, the options are put back at once.
- Delete the post meta that removed plugins and themes left behind: the Post Meta page has the same list for the meta keys of a post type, and deletes their values from the posts of that type. It also shows where else in the database the name of a key is stored.
- Nothing is deleted that was not downloaded first, or whose value has changed since the download. If one of the selected meta keys has changed, none of them is deleted, so the file holds exactly what was deleted. Importing it puts back only what is missing.
- Keep an option off: when a plugin lets an option you switched off load on every page again, an hourly check switches it off again. The list of switched-off options shows how often that happened.

### Changed

- The settings page has new tabs, grouped by what they are about: Overview (also with the History), Front End, Admin & Services, Database (Autoloaded Options, Post Meta, and Shortcodes & Blocks), Media (Large Images and Missing Files), WooCommerce (Used Coupons), Users, Security, and Export & Import. Bookmarks to the tools still work.
- The settings are on two tabs, Front End and Admin & Services, and on the Account Privacy page of the Security tab. Saving one of these pages does not change the settings on the others.
- The Users page opens faster with a long list, and so does the CSV export: the accounts are read together, not one by one.
- The buttons that start a scan of the users say that it can take a while on a site with very many users.

### Fixed

- The code search now also reads plugins and themes whose folder is a link, the folders beside the must-use plugins, and drop-ins such as `object-cache.php`. Before, a name that only such code uses was marked as probably left behind.
- Kept results of the code search end when WordPress, a plugin, or a theme is updated, not only when one is added or removed.
- The sign-up burst check on the Users tab works on sites that use SQLite.
- The message about the result of an action no longer comes back when you reload the page.
- On a phone, long coupon codes and usernames wrap, so the page no longer scrolls sideways, and each label of the coupon filter stays with its field.
- A list without entries no longer has buttons for the selected entries below it.
- Sizes below 1 KB have no decimal, as in "46 B".

## [2.7.1] - 2026-12-29

### Changed

- The Autoloaded Options, Post Meta, Used Coupons, and Users tabs open with a heading and one sentence that says what they are for. The long help text is closed until you open it, so the list is no longer far down the page.
- The buttons for the selected rows are also above the list, not only below it, where a list of 500 coupons put them far away.
- The columns of the lists are as wide as their content needs. Before, all were equally wide, and long names broke in the middle of words.
- The button of the filters on the Used Coupons and Users tabs is called "Filter", and the one beside the post types "Show this post type". Before, each was called "Show".

### Fixed

- The usage recording on the Autoloaded Options tab keeps only options that WordPress loads on every page, and page loads by other people at most once every 5 seconds, so visitors cannot slow the site down while it runs. Your own page loads are all counted.
- Only one code search runs at a time, on a network across all its sites. A second one says that another search is running.
- The site check after a change requests only pages of the site itself: it leaves out a post whose address is on another site, and does not follow a redirect to one. When the home page or a post only redirects, to another site or in a loop, the tab says that the site could not be checked.
- The Used Coupons tab looks up only the three users it names for a used coupon, not everyone who used it.
- The user scan no longer reads the text of profiles, only whether it contains a link, so very long texts cannot use up its memory.
- The mail-domain check stops after about 15 seconds and keeps every answer it has, also when a mail domain's name server does not answer; such a domain is tried last the next time.
- "Delete the selected coupons permanently" on the Used Coupons tab now asks first, and names the coupons. Before, one click deleted them, and they cannot be restored.
- On a narrow screen, the lists on the Autoloaded Options, Post Meta, Used Coupons, and Users tabs show the first column with a button that opens the others, each with its name, as WordPress's own lists do. Before, each row was a stack of values without names.
- The Autoloaded Options, Post Meta, Used Coupons, and Users tabs no longer scroll sideways on a phone: long buttons wrap, and fields stay within the screen.
- Large counts have a thousands separator everywhere on the tabs, such as "Move all 12,845 matching coupons to the Trash".
- The "Registered" date on the Users tab is in the site's time zone and has the format of the other dates. The "Created" date on the Used Coupons tab is right on sites that are not in UTC; before, the time difference was applied twice.
- The discount of a coupon has its unit, as in "Percentage discount: 10%", or the shop's currency.

## [2.7.0] - 2026-12-26

### Added

- An Autoloaded Options tab on the Site Optimizer settings page:
  - lists the options WordPress loads on every page, largest first, with each option's size, its autoload setting, and the plugin or theme it probably belongs to;
  - stops loading the selected options on every page, and loads them again later with the exact setting each had before;
  - changes only the autoload setting, never a value, and keeps options that WordPress and Site Optimizer need locked;
  - shows when other code has loaded a switched-off option again or deleted it.
- Evidence of who owns an option, which WordPress does not record:
  - the guess matches installed plugins and themes by folder name and text domain;
  - on request, a search of the installed plugins' and themes' PHP files shows which one uses each name on the page, and marks names found nowhere as probably left behind by a removed plugin. A name that code builds from a prefix, such as `'_wc_gla_' . $field`, counts as used, and when several plugins have a name, an active one is named first;
  - an option that the code search finds inside a check of the autoloaded options, as in `array_key_exists( 'name', wp_load_alloptions() )`, is locked: switching it off would change what that code does;
  - an optional recording, for 10 minutes or an hour, counts which options the pages loaded meanwhile read, from the moment Site Optimizer loads, and which plugin or theme read each one.
- After options are switched off, the plugin loads the home page and the dashboard, and undoes the change at once if either answers with a server error.
- WP-CLI commands `wp site-optimizer autoload list` and `wp site-optimizer autoload restore [<option>...] [--all]`. The restore also works on a site a plugin breaks, with every plugin and theme skipped (see the FAQ).
- Deleting the plugin first restores every option it switched off, on every site of a network. Deactivating changes nothing. While changes exist, the Autoloaded Options tab and the plugin's row on the Plugins screen say so.
- A Post Meta tab on the Site Optimizer settings page, for meta that new posts get from plugins, themes, or field groups that are no longer used:
  - lists the meta keys the posts of a type carry, with how many posts have each key, how many of the values are empty, and their size;
  - shows who probably writes each key: WordPress, WooCommerce, an ACF field group (active or inactive, with a link to edit or deactivate it), a plugin or theme, or no installed code at all;
  - an optional 15-minute recording of your own saves shows which keys a new post gets, and which plugin or theme wrote each one;
  - blocks the selected keys on posts that do not have them yet, so they are no longer added to new posts, and lifts the block again; an ACF field is blocked together with its hidden "_" companion;
  - never changes or deletes a stored value: a post that has a blocked key keeps it and can still update it;
  - keeps keys locked that WordPress or WooCommerce needs, and keys registered for the REST API, whose saves would fail without them; keys that active plugins, themes, or ACF field groups write need a confirmation;
  - after a block, loads the home page, the newest post of the type, the dashboard, and the "Add New" screen, and undoes the block at once if any of them answers with a server error.
- A Used Coupons tab on the Site Optimizer settings page, shown while WooCommerce is active:
  - lists the coupons that can no longer be used, whatever created them: their usage count has reached their usage limit, or their expiry date has passed; each row shows the code, discount, why it can no longer be used, its usage, who used it, its last order, and when it was created and expires;
  - filters narrow the list to codes that contain or start with some text, coupons created by one user, one-time coupons, coupons never used, coupons that expired more than 3, 6, 12, or 24 months ago, and coupons whose last order is more than 3, 6, 12, or 24 months old, with 20 to 500 coupons per page. WooCommerce does not record when a coupon was last used, so the last order is read from the orders, in either order storage; a coupon whose orders were deleted shows "Unknown" and is left out of that filter;
  - moves the selected coupons to the Trash, or deletes them permanently, through WooCommerce, so its own hooks run; each coupon is checked again just before, so one that was given a higher limit or a later expiry date, trashed, or deleted meanwhile is skipped and counted;
  - after a confirmation that states the count and the filter, removes every matching coupon in the background, in batches of 100 through Action Scheduler; only coupons that matched when it started are removed, the tab shows the progress, and buttons run the next batch at once or stop the removal;
  - leaves orders unchanged: an order keeps the code and discount of each coupon it used.
- Deleting the plugin stops a coupon removal that is still running. Coupons it already removed stay removed.
- A Users tab on the Site Optimizer settings page, on single sites (on a network, an account's login is shared by every site):
  - scans Subscribers and Customers who have no posts, comments, WooCommerce orders, or Sensei LMS course enrolment or progress, and lists the ones that look like bots, highest score first, with the signals each hit: a disposable mail domain (from a shipped list of about 11,700), a domain ending often used for spam or an uncommon one, a mail domain that is not a common provider, the same mailbox behind several accounts (Gmail dots and "+tags"), ten or more sign-ups in one minute, five or more from one uncommon domain in one hour, a website or link in the profile, and a random-looking address or name;
  - an optional second step asks DNS whether the uncommon mail domains the scan found can receive mail, 50 per click, and keeps each answer for a week;
  - blocks the selected accounts: they are signed out and can no longer log in, reset their password, or use application passwords, and a session that begins anyway, for example through another plugin's login, is refused and ended on its next request; blocking can be undone;
  - deletes only blocked accounts, after a confirmation box, through `wp_delete_user()`; every account is checked again just before it is changed, so one that has gained a role, a post, a comment, an order, or course data since the scan is skipped;
  - marks accounts as real, which leaves them out of later scans, and exports the selected accounts, or the whole list, as CSV, with cells that start like a formula quoted as text;
  - treats the site's own domain, and the domains the administrator lists, as normal.
- Deleting the plugin unblocks every blocked account and removes the "real" marks. While accounts are blocked, the Users tab and the plugin's row on the Plugins screen say so.
- WP-CLI commands `wp site-optimizer meta list` and `wp site-optimizer meta unblock [<key>...] [--post-type=<type>] [--all]`. The unblock also works on a site a plugin breaks, with every plugin and theme skipped (see the FAQ). Deleting the plugin deletes the block list; no meta needs restoring.
- "Remove REST API Link": remove the REST API address from the page head and the Link response header. The REST API keeps working.
- "Remove oEmbed Discovery Links": remove the links other sites read to embed your posts, at both priorities WordPress adds them.
- "Remove Feed Links": remove the RSS feed links from the page head. The feeds keep working.
- "Limit Heartbeat": stop the Heartbeat script on the front end, and send it every 120 seconds instead of 60 on admin screens other than the post editor, the site editor, and the Customizer. A slower interval set by another plugin is kept.
- "Disable Pattern Directory Patterns": stop the block editor from loading patterns from the WordPress.org Pattern Directory.
- "Disable WordPress AI Support": answer `false` to WordPress 7's `wp_supports_ai` filter.

### Fixed

- On the settings page, only the checkbox now turns a setting on or off. A click on the setting's title or its description, or a drag across it to select the text, no longer changes the setting.

### Changed

- Explain every setting below its control: what it does, its effect on the site, and its performance gain or cost. The explanations replace the one-line descriptions.
- Name each checkbox for screen readers by its title alone, with the explanation read as its description.
- Load the code of the settings page and the Plugins screen only in the admin area, not on every request.

## [2.3.0] - 2026-11-26

### Fixed

- Let `wp plugin uninstall` remove every site's settings on multisite: treat the site-switch state as empty when WordPress has not set it yet, as under WP-CLI.
- Say why an uninstall failed, with the site ID where one applies. A failure raised by other code keeps its own message and is not shown.
- During a network uninstall, pass over a site whose settings cannot be removed, clean the remaining sites, then fail with the affected site IDs. The plugin files are still retained.
- Return a non-array value from another plugin's filter callback unchanged in the resource-hint, TinyMCE and plugin-action-link callbacks, instead of stopping the page with a type error.
- Reject a domain with a malformed port, a colon without a port, or a bracketed domain name, instead of rewriting it.
- Stop three domain name patterns from matching text that ends in a line break.
- Mark only the `fonts.gstatic.com` preconnect hint with `crossorigin`. The hint for `fonts.googleapis.com` no longer carries it, so the stylesheet request can use the connection.
- Confirm a save with "Settings saved." when the same save also reports rejected lines.
- Tell screen-reader users that the EngineScript link on the settings page opens in a new tab.
- Escape the translated menu and page titles of the settings page, so that a translation file cannot put markup into the admin menu.
- Let "Disable Jetpack Promotions" turn off Jetpack's Just-in-Time Messages: the plugin now adds its Jetpack filters when it loads, before Jetpack reads them.
- Reject a domain whose last label is a hexadecimal number, such as `cdn.0x1f`, which browsers treat as an IP address.
- Keep a network uninstall's memory use flat: clear WordPress's in-memory cache after each site, when the object cache supports it.
- Show WordPress's own translation of "Settings saved." beside a rejected-lines warning.

### Changed

- Start Preconnect and DNS Prefetch lists empty and show optional, copyable domain suggestions below each field; preserve existing saved lists.
- Read on/off settings the way WordPress reads booleans: a stored or submitted string `false` now means off.
- Let `es_optimizer_normalize_stored_options()` accept a stored value that is not an array and treat it as empty, instead of failing with a type error.
- Reject the special-use names `alt` and `onion` in domain lists.
- Raise the minimum WordPress version to 7.0, the version Jetpack requires.
- Raise the minimum PHP version from 8.2 to 8.3. PHP 8.2 reaches end of life on December 31, 2026, and EngineScript servers no longer support it. A site on PHP 8.2 keeps its current version of the plugin until it moves to PHP 8.3 or newer. The tests cover PHP 8.3 to 8.5.
- Declare "Tested up to" only in `readme.txt`, not in the plugin header. Plugin Check refuses the field in the plugin header, because two copies can drift apart; the scheduled WordPress version check now updates `readme.txt` only. Static analysis runs on Psalm 7.
- Use one term, "domain", for an entry of the Preconnect and DNS Prefetch lists in the settings, the rejection reasons, and the documentation. The reasons now read "Invalid domain entry.", "No domain name found.", "Invalid domain name.", and "IP addresses and private, local, or reserved domain names are not allowed."
- "Remove WordPress Version" now also removes the generator tag from feeds, and "Remove Shortlink" also removes the shortlink HTTP response header.
- Stop adding the plugin's resource hints to the login screen.
- Write the reasons in a rejected-lines notice as separate sentences, say in words when further rejected lines are not listed, and drop the time-and-memory advice from the uninstall failure message, which now gives its reason.
- Name the GitHub issue tracker as the translation template's bug report address, in place of a WordPress.org support forum the plugin does not have.
- Deprecate `es_optimizer_clear_options_cache()`. It has done nothing since WordPress took over the plugin's option caching; calling it now triggers WordPress's deprecation notice, and a later version removes it.
- Write the plugin's PHP in PHP 8 forms: short arrays, an arrow function, and first-class callables. The uninstall builds its failures in one helper. Behavior is unchanged.
- Add a Rector check to CI that fails on PHP a current idiom would replace, require the short array syntax in PHPCS, override `smol-toml`, `katex`, and `re2js` (used by the Markdown linter) for their npm advisories, and remove three issue templates that no workflow used.

### Removed

- Remove the unused function `es_optimizer_resource_hint_exists()`, the unused constant `ES_SITE_OPTIMIZER_PATH`, and the unused `$force_refresh` parameter of `es_optimizer_get_options()`. A call that passes that parameter by name now fails; a positional argument is ignored.
- Remove the filter that took the emoji domain out of DNS prefetch hints, with its parser: WordPress 6.8 and later print no such hint. Remove the two activation and deactivation callbacks, which did nothing. The functions `es_optimizer_disable_emojis_remove_dns_prefetch()`, `es_optimizer_get_resource_hint_host()`, `es_optimizer_activate_plugin()`, and `es_optimizer_deactivate_plugin()` no longer exist.
- Remove the Update Translation File workflow. Generate the translation template locally with `composer make-pot` and commit it with each change.

## [2.2.0] - 2026-09-27

- Limit the size of the domain lists, and keep the saved list when a new one cannot be used.
- Say which lines of a list were rejected, without repeating the addresses in them.
- Remove the settings of every site of a network when the plugin is deleted.
- Fix Disable Emojis in the admin area and in embedded posts.
- Remove the setting for the Windows Live Writer manifest, which WordPress no longer prints.

## [2.1.0] - 2026-06-10

- Delete the plugin's settings when the plugin is deleted.
- Group the settings under headings.
- Raise the minimum WordPress version to 6.8.

## [2.0.0] - 2026-02-28

- Rename the plugin from "Simple WP Optimizer" to "EngineScript Site Optimizer", with a new slug and text domain.

## 1.0.0 to 1.8.1 - 2023-06-01 to 2026-02-28

- **1.8.1:** Fix settings that could not be saved, and domain lists that rejected every domain.
- **1.8.0:** Add Preconnect and Remove RSD Link. Turn all options off by default.
- **1.6.0 and 1.7.0:** Accept only plain domains for DNS Prefetch, and read the settings from the database less often.
- **1.5.12:** Add Disable Post via Email.
- **1.5.3 to 1.5.11:** Accept only public HTTPS domains for DNS Prefetch, allow translations, and raise the minimum WordPress version to 6.5.
- **1.5.0 to 1.5.2:** Add the options that turn off Jetpack's promotions and Jetpack Blaze.
- **1.4.0 and 1.4.1:** Add DNS Prefetch with domains of your choice.
- **1.3.0:** Add the option that removes the classic theme styles.
- **1.2.0:** Add the options that remove the shortlink and the styles of the Recent Comments widget.
- **1.1.0:** Add the option that removes the WordPress version.
- **1.0.0:** First release, with the options for emojis and jQuery Migrate.
