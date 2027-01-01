# Changelog

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Unreleased

### Added

- Overview: the settings page has a new first tab that shows the last result of every tool that looks for problems: what needs attention, what has not been checked, and where nothing was found. Each entry links to its tool. It starts no scan and changes nothing. The settings that used to open first are now on the Front End tab.
- Export and import: a new tab downloads the settings as a readable file, which you can bring in on another site. The page lists what would change and saves only after you confirm; settings that are not in the file stay as they are. The WP-CLI commands `wp site-optimizer settings export` and `wp site-optimizer settings import` do the same.
- Software support: the Security tab shows the versions of PHP, the database, the web server, the object cache server, and the operating system, and until when their makers fix security problems in them. The dates ship with the plugin and come from endoflife.date. A button runs the tests of WordPress's Site Health screen and reads the status data of WooCommerce, and shows both results on the page. Site Health gets a test that warns when the support of your server software has ended, and its warning about autoloaded options links to the Autoloaded Options page.
- Closed and abandoned plugins: the Software Support page asks WordPress.org about your plugins when you click a button. It lists the plugins that were closed there, for example for a security problem, with the date and the reason, and the ones that had no update for two years. WordPress tells you about neither. Plugins that are not on WordPress.org, such as paid ones, are named as not checked. The check sends the folder names of your plugins, not the address of your site. Site Health shows the last result. On a network the check is for network administrators.
- Account privacy: the Security tab has four new settings, all off at first. "Hide Usernames" closes the places where WordPress tells visitors the usernames of your site: the list of users in the REST API, addresses such as `?author=1`, the sitemap of authors, the author of an embedded post, and the code around comments. The login and lost-password forms, WooCommerce's too, then give the same answer whether an account exists or not. "Disable Author Pages" turns off the pages and feeds with the posts of one author. "Disable XML-RPC" refuses every request to `xmlrpc.php`, pingbacks included. "Disable Application Passwords" stops apps and other sites from logging in with one, and keeps the stored ones for later. Each setting says what can stop working. On a network each site has its own.
- Who controls this site: the Security tab lists every account that can change your site: the administrators, and every other account that can change code, switch plugins or themes, change the settings, or manage accounts. Each row shows what the account can do, its role, when it was registered, and its application passwords with their last use. The page searches the database itself, so it also finds an account that something hides from the Users screen, and marks it, as it marks rights that do not fit the role. It changes nothing: each account links to WordPress's own screen. On a network it also lists the super administrators, and is for network administrators.
- WordPress files: the Security tab compares the files of WordPress with the official list that WordPress.org publishes for your version, when you click a button. It lists files that were changed, files that are not part of WordPress, and files that are missing. Each row says why the file is listed, and has a link that searches Google for its name; another link shows the contents. Files that are not part of WordPress can be deleted after a confirmation. This is permanent. When files were changed or are missing, the page shows WordPress's own button that installs the same version again. Site Health shows the last result. On a network the check is for network administrators.
- Exposed files: the Security tab looks for private files in the main folder of your site, the folder of WordPress, and `wp-content`, when you click a button: settings files such as `.env`, copies of `wp-config.php`, copies of the database, archives, logs, keys, and `.git` folders. Your site then asks itself for each one, as a visitor would, and the page shows which ones are public. What a file contains is never shown or kept. Files can be deleted after a confirmation, which is permanent; for a `.git` folder the page shows a rule that blocks it. Site Health shows the last result. On a network the check is for network administrators.
- Uploads scan: the Security tab finds files in the uploads folder that do not belong there: PHP and other program code, files that hide what they are, files that change the rules of the server, web pages and programs that can harm visitors, and backups, logs, and keys that should not be public. Each row says why the file is listed and when it was uploaded, modified, and changed on the disk, and has links that show its contents and search Google for its name. You can select files one by one or all on a page, and delete them after a confirmation. This is permanent. On a network the scan is for network administrators.
- Users list: two settings on the Admin & Services tab add columns to Users > All Users, where a click on the heading sorts the list: the registration date, and the number of WooCommerce orders, which links to the orders of that customer. Only people who can edit orders see the second one. Both are off at first.
- Menu shortcuts: the Admin & Services tab has a list of links you can add to the admin menu, one by one or all at once. They open screens that WordPress and WooCommerce have, but that have no menu item: all patterns, navigation menus, templates, template parts, styles, the Customizer, plugin upload, plugin updates, the Site Health information, and the WooCommerce logs. All are off at first, and people see only the links to screens they may open.
- Delete the options that removed plugins left behind: the Autoloaded Options page has a "Left behind" list of the options that a search of the installed code found nowhere and that no recorded page read. Before a deletion you see the values and download them as an SQL file, which puts them back when you import it. When the home page or the dashboard answers with a server error after the deletion, the options are put back at once.
- Delete the post meta that removed plugins and themes left behind: the Post Meta page has the same list for the meta keys of a post type, and deletes their values from the posts of that type. It also shows where else in the database the name of a key is stored.
- Nothing is deleted that was not downloaded first, or whose value has changed since the download. If one of the selected meta keys has changed, none of them is deleted, so the file holds exactly what was deleted. Importing it puts back only what is missing.
- Keep an option off: when a plugin lets an option you switched off load on every page again, an hourly check switches it off again. The list of switched-off options shows how often that happened.

### Changed

- The settings page has new tabs, grouped by what they are about: Overview, Front End, Admin & Services, Database (Autoloaded Options and Post Meta), WooCommerce (Used Coupons), Users, Security, and Export & Import. Bookmarks to the tools still work.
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

### Fixed

- Correct native CI notice assertions, multisite bootstrap timing and post-by-email filter expectations.
- Use system executable paths in automation helpers and add regression checks for executable substitution through PATH.
- Document three resource-hint URL false positives for Plugin Check with line-specific exceptions; resource-hint behavior is unchanged.
- Correct optimizer packaging and isolate unit/native CI discovery, retaining the existing quality gates and dependency lanes.
- Limit domain-list work and retain previous values for oversize submissions; skip oversize saved lists without changing their stored text.
- Report rejected-line totals with at most three safe samples and avoid duplicate plugin warnings during repeated validation.
- Build exact resource-hint membership once per callback, preserving foreign entries without unsafe value conversions.
- Reject unsupported preconnect ports and skip legacy custom-port hints while preserving their saved text until an explicit save.
- Correct admin and embed emoji hooks, safely match equivalent DNS hint hosts, and apply reversible filters using the current site's settings.
- Use the core settings notice display, escape plain-text section and field titles, and associate textarea instructions with their controls.
- Read current-site options through WordPress caching and retain virtual defaults until a changed save.
- Preserve previous domain lists for malformed submissions and validate original URL text before normalization.
- Omit submitted URLs and credentials from localized rejection messages, with safe line-specific feedback.
- Remove the plugin option across multisite networks during uninstall, verify physical row deletion, restore site context, and stop file removal when cleanup fails.

### Changed

- Split package validation and automation tests into focused functions while retaining all invalid-package cases.
- Align the WordPress Tested up to metadata at 7.1.
- Document per-site settings, domain-list limits and uninstall requirements; align contributor guidance and quality-check claims with the repository.
- Clarify settings help and Jetpack promotion labels without changing feature behavior or validation rules.
- Refresh the translation template from all production PHP, including uninstall messages, and declare the bundled language directory.
- Explain domain-list byte and line limits and show associated guidance for oversize saved lists.
- Retire the obsolete Windows Live Writer manifest setting; ignore its old key on reads and omit it on a normal save.
- Clarify HTTPS port requirements, hostname-only DNS prefetch behavior, and invalid-list save behavior in settings help.
- Restore optimizer package, analyzer and contributor-guidance targets while preserving locked dependency versions.
- **Code Quality**: Replaced PHP-native IP validation with WordPress native IP validation for resource hint host checks

## [2.1.0] - 2026-06-10

### Fixed

- **Bug**: Removed a redundant `is_array()` check in `es_optimizer_disable_emojis_tinymce()` after adding a strict `array` parameter type, resolving a PHPStan always-true warning on PHP 8.3
- **Critical**: Fixed License URI in plugin header and readme.txt pointing to GPL 2.0 instead of GPL 3.0
- **Critical**: Fixed release workflow producing incomplete zip files missing `languages/` directory and `readme.txt`
- **Bug**: Fixed changelog parser in release workflow that could not match `## [VERSION]` heading format in CHANGELOG.md, resulting in empty release bodies
- **Bug**: Consolidated duplicate `msgid` entries in POT translation file and corrected license header
- **Bug**: Fixed CI lint step that never ran because it checked for `.phpcs.xml` or `phpcs.xml.dist` but the actual file is `phpcs.xml`
- **Bug**: Fixed README.md license text incorrectly stating GPL-2.0+ instead of GPL-3.0-or-later

### Added

- Added `uninstall.php` to properly clean up plugin options from the database when the plugin is deleted
- Added section headers ("Performance Optimizations", "Header Cleanup", "Additional Features") to the settings page for better UX
- Split the monolithic plugin file into focused files under `includes/`

### Code Quality

- Added `phpcompatibility/phpcompatibility-wp` to `composer.json` `require-dev` (required by `phpcs.xml` ruleset)
- Added `scripts` section to `composer.json` with `lint:php` and `analyze` commands for CI integration

### Changed

- **Modernization**: Added modern PHP type declarations (parameter types and return types) to all functions
- **Modernization**: Replaced `isset()` ternaries with null coalescing operator (`??`) in render helpers
- **Code Quality**: Standardized all option-checking to use `empty()` with early-return pattern
- **Code Quality**: Consolidated duplicate domain validation, rejection notice, and output functions into shared helpers (`es_optimizer_validate_domain_list()`, `es_optimizer_show_rejection_notice()`, `es_optimizer_get_validated_domains()`)
- **Code Quality**: Replaced hand-written resource hint output with the native WordPress `wp_resource_hints` filter
- **Code Quality**: Replaced deprecated HTML `valign="top"` attribute with standard `<tr>` (WordPress `form-table` CSS already handles alignment)
- **CI**: Updated Node.js from EOL version 16 to LTS version 20 in continuous integration workflow
- **Docs**: Corrected `GEMINI.md` and `readme.txt` feature lists to only include actually implemented features (removed references to XML-RPC, REST API restriction, auto-embeds, and Gutenberg CSS)
- **Docs**: Raised the documented WordPress baseline to 6.8+ across plugin metadata and contributor guidance
- **Docs**: Updated POT translation file with correct line references and added new translatable section header strings
- **Tooling**: Expanded `.gitignore` coverage for local instruction files, IDE settings, caches, logs, temporary files, dependencies, and distribution artifacts
- **Security**: Removed `phpcs:ignore` suppression on resource hint output by using the native WordPress resource hint API
- **Security**: Replaced fragile substring crossorigin detection (`fonts.g`, `gstatic`) with exact hostname matching against `fonts.googleapis.com` and `fonts.gstatic.com`

## [2.0.0] - 2026-02-28

### Changed

- **BREAKING**: Renamed plugin from "Simple WP Optimizer" to "EngineScript Site Optimizer" to comply with WordPress.org plugin directory naming restrictions (the term "wp" is not allowed in plugin names or slugs)
- Plugin slug changed from `simple-wp-optimizer` to `enginescript-site-optimizer`
- Text domain changed from `simple-wp-optimizer` to `enginescript-site-optimizer`
- Version constant renamed from `ES_WP_OPTIMIZER_VERSION` to `ES_SITE_OPTIMIZER_VERSION`
- Package name changed from `Simple_WP_Optimizer` to `EngineScript_Site_Optimizer`
- Admin menu label changed from "WP Optimizer" to "Site Optimizer"

## [1.8.1] - 2026-02-28

### Changed

- Renamed 11 globally-scoped functions to use the `es_optimizer_` prefix to prevent naming collisions with other plugins (`disable_emojis`, `remove_jquery_migrate`, `disable_classic_theme_styles`, `remove_header_items`, `remove_recent_comments_style`, `add_preconnect`, `add_dns_prefetch`, `disable_jetpack_ads`, `disable_post_via_email`, `disable_emojis_tinymce`, `disable_emojis_remove_dns_prefetch`)
- `es_optimizer_get_options()` now accepts an optional `$force_refresh` parameter so the static cache can be properly invalidated
- `es_optimizer_add_settings_page()` page title and menu title are now wrapped in `__()` for correct translation
- Settings page heading, description, and submit button value are now translatable
- All functions that previously called `get_option( 'es_optimizer_options' )` directly now use the `es_optimizer_get_options()` caching wrapper for consistency
- Render function callers now pass `__()` instead of `esc_html__()` to avoid double-escaping; the render functions themselves handle escaping at output
- Removed redundant custom `wp_nonce_field()` and its bypassable verification from the settings form; CSRF protection is already handled by WordPress Settings API via `settings_fields()`

### Fixed

- **Security**: Moved `esc_textarea()` escaping to the point of output for textarea values, preventing a potential XSS vector
- **Code Quality**: Refactored textarea rendering to place PHP open/close tags on their own lines, resolving Codacy best-practice warnings
- **Critical**: Fixed whitespace embedded inside form field `name` attributes (checkbox and textarea) that prevented settings from ever being saved; `$_POST['es_optimizer_options']` was never set because browsers sent the literal newlines/tabs as part of the field name
- **Critical**: Fixed inverted IP-validation logic in `es_optimizer_validate_single_domain()` that caused every domain name (e.g. `fonts.googleapis.com`) to be incorrectly rejected when saving preconnect/DNS-prefetch settings
- **Critical**: Fixed `es_optimizer_clear_options_cache()` which created an independent closure-scoped static variable and therefore never cleared the cache inside `es_optimizer_get_options()`
- Fixed textarea content containing leading whitespace (newlines/tabs between `<textarea>` tag and PHP output)
- Fixed missing `esc_url()` and `esc_html__()` escaping on the Settings link rendered in the Plugins list
- Removed unreachable dead code (`if ( ! is_admin() ) { return; }`) inside `es_optimizer_add_settings_page()`, which is only ever called from the `admin_menu` hook

## [1.8.0] - 2025-10-23

### Added

- Added new option to remove RSD (Really Simple Discovery) link from WordPress header
- **NEW FEATURE**: Added separate DNS Prefetch option alongside Preconnect for better resource hint control
  - DNS-prefetch performs lighter-weight DNS-only lookups for less critical domains
  - Preconnect performs full connection setup (DNS + TCP + TLS) for critical domains
  - Clear UI explanations help users understand when to use each option
- Added preconnect domains: `https://s.w.org`, `https://wordpress.com`, `https://cdnjs.cloudflare.com`, and `https://www.googletagmanager.com`
- Added DNS prefetch domain: `https://adservice.google.com`

### Changed

- **PERFORMANCE UPGRADE**: Changed from DNS-prefetch to Preconnect for better performance
  - Preconnect establishes full connection (DNS + TCP + TLS) vs dns-prefetch which only does DNS lookup
  - Adds `crossorigin` attribute for font domains (required for CORS requests)
  - Improves Largest Contentful Paint (LCP) and First Contentful Paint (FCP) metrics
- Updated default preconnect domains to remove deprecated Google CDN URLs (`ajax.googleapis.com` and `apis.google.com`)
- All optimization options are now disabled by default for better user control
- Improved preconnect textarea display to eliminate extra whitespace on first line

### Fixed

- Fixed WordPress coding standards compliance: PHP opening and closing tags now on separate lines
- Fixed indentation in textarea rendering function (3 tabs instead of 4)

## [1.7.0] - 2025-01-27

### Changed

- **Major Plugin Architecture Refactor**: Completely restructured plugin initialization to use the WordPress `plugins_loaded` hook
- Improved plugin load order by removing immediate global scope execution
- Consolidated plugin initialization into proper WordPress lifecycle management
- Moved all `add_action` and `add_filter` calls into structured initialization functions
- Enhanced plugin activation, deactivation, and uninstall lifecycle management

### Removed

- Removed unused `es_optimizer_enqueue_admin_scripts()` function (dead code removal)
- Cleaned up scattered global scope function calls

### Fixed

- Fixed inline comment punctuation to comply with WordPress coding standards
- Improved code organization and readability
- Enhanced plugin stability and compatibility with other WordPress plugins

## [1.6.0] - 2025-08-10

### Added

- **Performance Optimization**: Implemented conditional admin asset loading - admin scripts and styles now only load on the plugin settings page
- **Option Caching System**: Added `es_optimizer_get_options()` function with static caching to reduce database queries throughout the plugin
- **DNS Prefetch Security Enhancement**: Enhanced DNS prefetch validation to reject file paths, query parameters, and fragments - only clean domains are now accepted
- **Documentation Enhancement**: Added @since version tags to all PHPDoc blocks for better change tracking
- **Developer Guidelines**: Created comprehensive CONTRIBUTING.md file with development standards, security requirements, and contribution workflow

### Enhanced

- **DNS Prefetch Optimization**: Improved DNS prefetch function with static caching, duplicate removal, AJAX detection, and enhanced domain validation
- **Security Validation**: Strengthened DNS prefetch domain validation to prevent file path injection (e.g., `https://google.com/file.php` is now rejected)
- **User Experience**: Updated DNS prefetch textarea description to clearly explain that only clean domains are allowed
- **Code Quality**: Enhanced function documentation and maintained WordPress coding standards compliance
- **Testing Infrastructure**: Complete test suite with fixtures, helpers, and comprehensive coverage reporting

### Security

- **Domain Validation**: Enhanced DNS prefetch security to block file paths, query parameters, and URL fragments
- **Input Sanitization**: Maintained comprehensive input validation and output escaping throughout all changes
- **Clean Domain Output**: DNS prefetch now automatically strips paths and returns only clean domain URLs for security
- **Security Testing**: Comprehensive security validation tests including XSS prevention and malicious input handling

### Performance

- **Reduced Database Queries**: Option caching system minimizes repeated database calls
- **Conditional Loading**: Admin assets only load when needed, reducing unnecessary resource usage
- **Optimized DNS Prefetch**: Enhanced processing efficiency with static caching and validation improvements

### Developer Experience

- **Testing Framework**: PHPUnit with WP_Mock for WordPress-specific testing
- **Code Coverage**: 80% minimum coverage requirement with detailed reporting
- **Quality Assurance**: PHPCS, PHPMD, and PHPStan integration for code quality
- **Development Workflow**: Automated testing with GitHub Actions CI/CD pipeline

## [1.5.12] - 2025-08-02

### Added

- **Disable Post via Email**: New option to disable the post-via-email feature for enhanced security and performance.

### Security

- **Hardened Disabling Filters**: Updated all feature-disabling filters to use `PHP_INT_MAX` priority, ensuring they cannot be overridden by other plugins or themes.

## [1.5.11] - 2025-07-11

### Code Quality

- **WordPress Coding Standards**: Converted all code to use spaces instead of tabs for indentation
- **Code Style**: Fixed file comment header to use "/**" style instead of "/*" style
- **Code Style**: Added proper spacing around operators (e.g., `! defined` instead of `!defined`)
- **Code Style**: Added proper full stops to inline comments for consistency
- **Code Style**: Removed trailing whitespace from documentation blocks
- **Variable Naming**: Converted variable names to use snake_case instead of camelCase for WordPress compliance
- **Function Formatting**: Improved function parameter spacing and alignment
- **Array Formatting**: Enhanced array formatting with proper alignment and trailing commas

## [1.5.10] - 2025-07-07

### Maintenance

- Updated changelog and version references across documentation files for new release

### Documentation

- Synced CHANGELOG.md and readme.txt as per project standards

### Note

- No code changes in this release; documentation and changelog only

## [1.5.9] - 2025-06-26

### Updated

- **Requirements**: Updated minimum WordPress version requirement to 6.5+ across all files for modern WordPress compatibility
- **Internationalization**: Created languages/simple-wp-optimizer.pot file for translation support
- **Documentation**: Updated all version references to reflect new WordPress 6.5+ minimum requirement
- **Workflow**: Updated GitHub Actions workflow compatibility testing from WordPress 6.0 to 6.5
- **Compliance**: Enhanced project structure compliance with copilot coding standards and documentation guidelines

## [1.5.8] - 2025-06-15

### Added

- Enhanced code organization with single responsibility principle implementation
- Dedicated DNS domain validation functions for improved maintainability
- Proper translator comments for all internationalization strings with placeholders
- Additional sanitization layer for nonce verification using sanitize_text_field()

### Fixed

- **WordPress Plugin Check Compliance**: Resolved all WordPress.org compatibility issues
- **Variable Naming**: Implemented camelCase convention for all variables (nonceValue, domainsInput, etc.)
- **Function Complexity**: Reduced cyclomatic complexity by extracting validation logic into separate functions
- **Code Standards**: Fixed $_POST data handling with proper WordPress sanitization practices
- **i18n Compliance**: Added missing translator comments for sprintf() placeholders
- **Documentation**: Updated upgrade notice character limits to meet WordPress.org requirements

### Enhanced

- Improved code architecture with es_optimizer_validate_single_domain() function
- Better error handling with es_optimizer_show_domain_rejection_notice() function
- Enhanced maintainability through function separation and reduced complexity
- Cleaner code structure following WordPress coding standards
- Optimized function organization for better testing and debugging

### Security

- **Enhanced Nonce Handling**: Additional sanitization layer for CSRF protection
- **Improved Input Validation**: Strengthened domain validation with dedicated functions
- **WordPress Standards**: Full compliance with WordPress security best practices

## [1.5.7] - 2025-06-15

### Added

- WordPress nonce protection for CSRF security in settings forms
- Enhanced DNS prefetch security with HTTPS-only domain enforcement
- Private IP and localhost blocking for DNS prefetch domains to prevent SSRF attacks
- Comprehensive domain validation with multi-layer security checks
- User-friendly error messages for rejected domains with proper HTML escaping
- Security event notifications for administrators when domains are rejected

### Enhanced

- Strengthened form security with wp_nonce_field() and wp_verify_nonce() implementation
- Improved DNS prefetch domain validation with parse_url() and enhanced filtering
- Enhanced error handling with proper WordPress admin notices and escaping
- Updated help text to clearly indicate HTTPS requirement for DNS prefetch domains
- Better user experience with informative security-related error messages
- Comprehensive input validation preventing malicious domain submissions

### Security

- **CSRF Protection**: Added WordPress nonce verification for all form submissions
- **HTTPS Enforcement**: DNS prefetch domains now require HTTPS protocol for security
- **SSRF Prevention**: Blocked private IP ranges and localhost addresses in DNS prefetch
- **Input Validation**: Enhanced multi-layer validation for all user-submitted domains
- **Output Escaping**: Improved HTML escaping for all error messages and user feedback
- **Attack Surface Reduction**: Eliminated potential vectors for security exploitation

### Fixed

- Resolved potential XSS vulnerability in error message display by adding proper HTML escaping
- Fixed domain validation to prevent bypass of security checks
- Improved error message construction to prevent information disclosure

## [1.5.6] - 2025-05-31

### Added

- Enhanced GitHub Actions workflows for comprehensive plugin testing and security analysis
- PHPStan WordPress static analysis with proper WordPress stubs configuration
- WordPress Vulnerability Scanner integration for security testing
- Comprehensive WordPress security scanning using pattern analysis
- Composer support with WordPress stubs for better development experience
- PHPStan WordPress extension (szepeviktor/phpstan-wordpress) for enhanced analysis
- Comprehensive security implementation documentation following OWASP guidelines
- Detailed security implementation notes in plugin header
- Enhanced input validation with strict type checking for all user inputs
- Improved output escaping with context-appropriate WordPress functions (esc_html, esc_attr, esc_url, esc_textarea)
- Proper capability checks for all admin functions using current_user_can('manage_options')
- Secure coding patterns throughout the plugin codebase
- Multi-layer domain validation for DNS prefetch functionality
- Comprehensive code documentation with security explanations

### Fixed

- Fixed register_setting() function to use proper array parameters instead of string callback
- Corrected remove_action() function calls to use proper parameter count (removed invalid 4th parameter)
- Replaced non-existent wp_print_link_tag() function with proper HTML output using esc_url()
- Fixed "unreachable statement" in disable_emojis_tinymce() function by restructuring logic
- Resolved all PHPStan static analysis errors at level 5
- Fixed WordPress Plugin Check compatibility issues
- Fixed potential security vulnerabilities with proper WordPress best practices

### Enhanced

- Updated plugin to pass PHPStan level 5 analysis with zero errors
- Improved workflow reliability by removing problematic external dependencies
- Enhanced security scanning with WordPress-specific vulnerability patterns
- Better WordPress API compliance and coding standards
- Improved code quality and maintainability
- Security headers and implementation comments for better code understanding
- DNS prefetch domain validation with enhanced security measures
- Settings validation and sanitization functions
- Code structure and organization for better maintainability
- Direct script access prevention with proper WordPress checks

### Security

- Enhanced all user input validation and output escaping
- Added security-focused code comments explaining safety measures
- Implemented OWASP-compliant security patterns throughout the codebase

## [1.5.5] - 2025-05-21

### Added

- WordPress 6.8 compatibility
- WordPress Plugin Check workflow for code quality verification
- Automated GitHub issue creation for test failures

### Fixed

- Changed text domain from 'simple-wp-optimizer-enginescript' to 'simple-wp-optimizer' to comply with WordPress.org standards
- Updated all internationalization function calls with the correct text domain
- Added missing text domain parameter in translation functions
- Fixed issue template formatting for automated GitHub issue creation

### Improved

- Made the plugin fully compatible with the WordPress Plugin Check tool
- Enhanced plugin repo compatibility
- Improved documentation and code comments

## [1.5.4] - 2025-05-04

### Changed

- Updated plugin name to "EngineScript: Simple WP Optimization"
- Improved code documentation and security notes
- Aligned version numbers in plugin header and constant definition

## [1.5.3] - 2025-03-15

### Added

- Enhanced security implementation with detailed documentation
- Added PHPCS ignore comments with security explanations
- Improved validation for DNS prefetch domains

### Fixed

- Fixed potential security issues with escaped outputs
- Fixed DNS prefetch implementation for better performance

## [1.5.2] - 2025-01-20

### Added

- Added Jetpack Blaze disabling feature

### Changed

- Improved function documentation with security notes
- Enhanced settings page with better organization

## [1.5.1] - 2024-11-05

### Changed

- Updated WordPress compatibility to 6.5
- Improved code organization
- Enhanced settings validation

## [1.5.0] - 2024-09-10

### Added

- Added option to disable Jetpack advertisements and promotions
- Implemented settings link in plugins page

### Changed

- Refactored settings page rendering for better security
- Updated text domain for better translation support

## [1.4.1] - 2024-07-25

### Added

- Enhanced DNS prefetching with better security measures
- Added proper input validation for domain entries

### Fixed

- Fixed escaping in DNS prefetch output
- Improved error handling for invalid domains

## [1.4.0] - 2024-05-30

### Added

- Added DNS prefetching for common external domains
- Added textarea input for custom DNS prefetch domains
- Implemented domain validation and sanitization

### Changed

- Improved settings organization with grouped options
- Enhanced option descriptions

## [1.3.0] - 2024-03-15

### Added

- Option to disable classic theme styles (added in WordPress 6.1+)
- Improved header cleanup options

### Changed

- Enhanced security for settings page
- Better user capability checks

## [1.2.0] - 2023-12-10

### Added

- Option to remove recent comments widget inline CSS
- Option to remove shortlinks from WordPress header

### Changed

- Improved settings validation
- Better code organization

## [1.1.0] - 2023-09-05

### Added

- Option to remove WLW manifest
- Option to remove WordPress version from header
- Comprehensive settings page with checkboxes

### Changed

- Switched to WordPress Settings API
- Better organization of options

## [1.0.0] - 2023-06-01

### Added

- Initial release
- Option to disable WordPress emojis
- Option to remove jQuery Migrate
- Basic settings page
- Default options
