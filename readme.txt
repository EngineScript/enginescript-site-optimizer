=== EngineScript Site Optimizer ===
Contributors: enginescript
Tags: optimization, performance, cleanup
Requires at least: 7.0
Tested up to: 7.2
Stable tag: 2.7.1
Requires PHP: 8.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Turn off WordPress features you do not need, set resource hints, and remove leftover data, used coupons, bot accounts, and suspicious files.

== Description ==

EngineScript Site Optimizer turns off WordPress features that you do not need and sets resource hints. Its tools find and remove what a site collects over time: options and post meta that removed plugins left behind, used coupons, bot accounts, and files that do not belong in the uploads folder. It also finds content that uses the shortcodes and blocks of a removed plugin, finds images that are much larger than a website needs, compares the files of WordPress with the official ones, lists the accounts that can change the site, can hide usernames from visitors, and shows until when the software of your server gets security fixes.

Every setting starts turned off, and no tool changes anything until you tell it to. Choose what suits your site and check the effects on your theme and plugins.

Key features:
* Disable WordPress emojis
* Remove jQuery Migrate
* Disable classic theme styles
* Remove selected header output (version, RSD, shortlinks, REST API link, oEmbed discovery links, feed links, recent comments style)
* Limit the Heartbeat: off on the front end, every 120 seconds on admin screens outside the editors
* Stop loading patterns from the WordPress.org Pattern Directory
* Turn off WordPress's AI support
* DNS prefetch and preconnect management
* Disable Jetpack promotional messages and Blaze promotions
* Disable post via email
* Overview: see in one place what the tools found, and which ones have not looked yet
* History: see what was deleted, blocked, or changed with this plugin, when, and who did it
* Every setting explains what it does, its effect on your site, and its performance gain or cost
* Menu Shortcuts: add links to the admin menu for screens that have none, such as all patterns, templates, plugin upload, the Site Health information, and the WooCommerce logs
* Users List: add columns to Users > All Users that show and sort by the registration date and the number of WooCommerce orders
* Emails to the Administrator: stop the emails about new accounts, new passwords, and automatic updates that went well
* Comments: turn off comments on the whole site without deleting any; product reviews keep working
* Autoloaded Options: see and reduce the options WordPress loads on every page, keep them off, and delete the ones a removed plugin left behind
* Post Meta: find the meta keys new posts get, and who writes them, stop leftover keys from being added, and delete the values a removed plugin or theme left behind
* Shortcodes & Blocks: find the pages that still use a shortcode or block of a removed plugin or theme, which visitors see as plain text or not at all
* Large Images: find the images in the Media Library that are much larger than a website needs, and see how much smaller versions could save
* Missing Files: find the entries in the Media Library whose file, or whose thumbnails, are no longer on the server
* Used Coupons (with WooCommerce): find the coupons that can no longer be used, narrow them down by code, creator, expiry, and last order, and move them to the Trash or delete them
* Users (single sites): find accounts that are probably bots, block them, and delete blocked ones
* Uploads Scan: find files in the uploads folder that do not belong there, such as PHP files, disguised files, and backups, look at them, and delete them
* WordPress Files: compare the files of WordPress with the official ones, to find files that were changed, added, or lost, and repair WordPress with its own button
* Exposed Files: find private files, such as backups, logs, and copies of wp-config.php, and test whether visitors can download them
* Who Controls This Site: see every account that can change the site, also one that is hidden or whose role looks harmless, with its application passwords
* Account Privacy: hide usernames from visitors, turn off author pages, turn off XML-RPC, and turn off application passwords
* Software Support: see until when the makers of your PHP, database, web server, object cache server, and operating system fix security problems, and run the checks of Site Health and WooCommerce in one place
* Closed and Abandoned Plugins: find the plugins that WordPress.org has closed, for example for a security problem, or that had no update for two years
* Export & Import: copy the settings to another site as a file, and see what would change before anything is saved

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/enginescript-site-optimizer` directory.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Configure the plugin under Settings > Site Optimizer. The Overview shows what the tools have found, and its second page, the History, what was done with them. The Front End tab, the Admin & Services tab, and the Account Privacy page on the Security tab have the settings, and each is saved on its own; the other pages have the tools.

== Frequently Asked Questions ==

= Will this plugin break my site? =

Compatibility depends on the features your theme and plugins use. All feature toggles start disabled. Enable options one at a time and check the affected pages, editor and admin screens.

The tools change nothing until you use them, but some of them delete permanently. Options and post meta can be put back from the file that you download first. Files, users, and coupons that you delete permanently can only come back from a backup, so make one first.

= Do I need technical knowledge to use this plugin? =

Not for the settings: each one says what it does and what it changes on your site, and you can turn it off again.

The tools on the other tabs explain what they list and why. Delete something only when you know what it is. If you are not sure, leave it, or ask someone who knows your site.

= Are settings shared across multisite? =

Each site has separate settings. Network activation does not create shared network settings.

= How do I copy my settings to another site? =

Open the Export & Import tab, download the settings, and choose the file on the same tab of the other site. It lists what would change and saves nothing before you confirm. Settings that are not in the file stay as they are. With WP-CLI, use `wp site-optimizer settings export > settings.json` and `wp site-optimizer settings import settings.json`; `--dry-run` only shows the changes.

The file holds settings only: no scan results, accounts, passwords, or address of the site. It does hold the mail domains that count as normal on the Users tab, which can name a company or a client, so look at it before you give it to somebody else.

= What can I enter in a resource hint list? =

Preconnect and DNS Prefetch lists start empty. Optional domain suggestions appear as selectable text below each field; copy only the domains your site uses, enable the setting and save. Existing saved lists are preserved.

Enter one HTTPS domain per line, such as https://cdn.example.com. Paths other than a trailing slash, query strings, fragments and credentials are rejected. Preconnect accepts an omitted port or port 443. DNS prefetch uses only the domain name, even if an accepted entry includes a port. Each entry must be valid as written: a malformed port, for example, is rejected and not corrected.

Each list allows 32,768 bytes in total, 100 nonblank lines and 512 bytes per nonblank line, before trimming or removing duplicates and invalid entries. Empty or ASCII-space-only lines are blank.

Saving a blank list clears it. Within the limits, invalid entries are omitted; an entirely invalid list is saved empty. A malformed or oversized submission retains the previous list. Oversized saved lists produce no plugin hints until corrected. Legacy custom-port preconnect entries are skipped without rewriting their saved text until an explicit save.

Validation rejects IP literals, localhost and configured reserved domain name suffixes. It does not resolve DNS or verify that a domain name resolves to a public address. Use hints for domains your pages need and measure their effect; browsers decide whether to use them. The plugin adds its hints to front-end pages only, not to the admin area or the login screen.

= What happens when I deactivate or delete the plugin? =

Deactivation retains settings. Deleting the plugin through WordPress runs uninstall cleanup, including separate site settings across multisite networks. Pause site creation and settings changes during removal. Large installations may need an operator-run uninstall with sufficient time and memory. If cleanup fails, the plugin files stay in place and the message gives the reason and, on a network, the IDs of the sites that could not be cleaned. Resolve the reported problem and retry removal.

= What happens to options I stopped from loading on every page when I delete the plugin? =

Deleting the plugin loads them on every page again first, with the exact autoload setting each one had before, on every site of a network. An option whose setting other code has changed since is left as that code set it. If an option cannot be restored, nothing on that site is deleted and the uninstall stops, so you can retry. Deactivating the plugin changes no option, but an option you keep off is not switched off again while the plugin is inactive. While any option is switched off, the Autoloaded Options page and the plugin's row on the Plugins screen say so. To keep an option switched off for good after removing the plugin, switch it off again with another tool or WP-CLI (`wp option set-autoload <name> off`).

= How do I find out which plugin an autoloaded option belongs to? =

WordPress does not record it. The Autoloaded Options page, on the Database tab, guesses from the name, matching installed plugins' and themes' folder names and text domains. For firmer answers, search the installed code for the options on a page: it names the plugin or theme whose PHP files use each name, and marks a name found nowhere as probably left behind by a removed plugin. You can also record, for 10 minutes or an hour, which options the pages you load actually read, and which plugin or theme reads each one. Options that no recorded page reads and no installed code uses are the safest to switch off.

= What if switching an option off breaks my site? =

It rarely does, because code that needs the option still gets it. After each change the plugin loads your home page and the dashboard, and undoes the change at once if either answers with a server error. If a problem still appears, restore every change with WP-CLI: `wp site-optimizer autoload restore --all`. If a plugin keeps WP-CLI from starting too, skip every plugin and theme and load only the restore command:

`wp --skip-plugins --skip-themes --require=wp-content/plugins/enginescript-site-optimizer/includes/class-es-optimizer-autoload-command.php site-optimizer autoload restore --all`

If the plugin's files are gone, list the changes with `wp option get es_optimizer_autoload_changes --format=json --skip-plugins --skip-themes`, and switch each option back on with `wp option set-autoload <name> on --skip-plugins --skip-themes`.

= What if a plugin switches an option on again? =

Some plugins set the autoload setting of an option each time they save it. Select the option in the "Switched off by Site Optimizer" list and have it kept off. An hourly task then switches it off again when it finds it loading on every page, and the list shows how often that happened. The task runs only while an option is kept off, and not while the plugin is inactive.

= Why do my new posts get meta from a plugin or theme I no longer use? =

Usually because its field definitions are still stored in the database. Field groups made with Advanced Custom Fields (or a plugin that stores fields the same way) stay active after the theme they were made for is gone, and their fields are saved on every new post. The Post Meta page, on the Database tab, lists the keys the posts of a type carry and who probably writes each one. To be sure, record your saves for 15 minutes, add a new post, and save it: the page then lists each key that save wrote, and the plugin or theme that wrote it. For an ACF field, the best fix is to deactivate its field group in ACF, using the link in the list. For any other key, block it: it is then no longer added to new posts. Blocking changes no stored value.

= What if blocking a meta key breaks something? =

After each block the plugin loads your home page, the newest post of the type, the dashboard, and the "Add New" screen, and undoes the block at once if any answers with a server error. Keys that WordPress or WooCommerce needs, and keys registered for the REST API, cannot be blocked, and keys that active code writes need a confirmation. Code that reads a blocked key on a new post finds nothing, so test a save after blocking. To lift every block with WP-CLI, run `wp site-optimizer meta unblock --all`. If a plugin keeps WP-CLI from starting too, skip every plugin and theme and load only that command:

`wp --skip-plugins --skip-themes --require=wp-content/plugins/enginescript-site-optimizer/includes/class-es-optimizer-meta-command.php site-optimizer meta unblock --all`

If the plugin's files are gone, delete the block list with `wp option delete es_optimizer_meta_blocked --skip-plugins --skip-themes`.

= How do I delete what a removed plugin left behind? =

Open the "Left behind" list on the Autoloaded Options page or the Post Meta page, both on the Database tab, and search the installed code. The list then shows the names that the search found in no plugin, no theme, and not in WordPress. Select the ones to delete. The next page shows their values, and for a meta key also where else its name is stored. Download the values as an SQL file, confirm that you saved it, and delete them. Nothing is deleted that you did not download first, or whose value has changed since. If one of the selected meta keys has changed, none of them is deleted, so the file always holds exactly what was deleted.

The search reads PHP files. It cannot see a name that only the settings of a page builder, a script, or another system that reads the database uses, and it skips PHP files over 2 MB, folders named `node_modules`, and linked folders inside a plugin or theme. Names that start like an installed plugin or theme, keys of ACF fields, and registered settings and meta keys are never listed. So look at the values before you delete them, and make a backup of the database.

= How do I put deleted options or meta back? =

Import the SQL file you downloaded into the database of the same site, for example with `wp db import <file>`, and then run `wp cache flush`. An option that exists again by then keeps its current value. Post meta values that are still there, or were already put back, are left as they are too, so importing a file twice does no harm. After options are deleted, the plugin loads the home page and the dashboard, and puts the options back at once if either answers with a server error. After meta values are deleted, it loads the home page, the newest post of the type, the dashboard, and the "Add New" screen, and tells you to import the file if one fails.

= What do I do with the names on the Shortcodes & Blocks page? =

Open the places of a name and edit each one: take the shortcode or block out, or put something else there. If you still need it, activate the plugin or theme that had it, or install it again; "Search on Google" helps to find out which one that was. Start with the lists "Shown as text" and "Missing from the page", because visitors notice those. A block under "Still shown" has kept its contents, so it can wait.

The page does not change your content. It reads the content and the text widgets, but no custom fields, where page builders often keep theirs, and it leaves out the trash and old revisions. The search of the installed code skips files over 2 MB. So open a page as a visitor before you take something out of it that is on the list "Not certain".

= What do I do with the images on the Large Images page? =

An image can be large on purpose, such as a picture in a portfolio, or a product photo that visitors zoom in on. Leave those as they are. For the others there are two ways:

* An image optimizer plugin or service can make all of them smaller. The addresses of the images usually stay the same, so the pages need no change.
* Or make a smaller version on your computer, 1,920 pixels wide or less and saved as WebP, upload it, and choose it on the page in place of the old image.

Keep a copy of the original in either case. The possible saving is an estimate: a photo with many fine details can need a larger file. It is about the full version of an image. WordPress also makes smaller versions, and sends them where a page shows the image smaller, so the saving for one visitor can be less. Images of themes and plugins, SVG images, and files that are not in the Media Library are not checked.

= What do I do with the entries on the Missing Files page? =

* Most files are missing: the uploads folder itself is the problem. It was not copied in full when the site moved, or the server cannot reach it. Put the folder back from a backup or from the old server, and do not delete the entries.
* A single file is missing: put the file back in the place that the row shows. Without a copy of it, upload another file, choose it on the page, and then delete the old entry in the Media Library.
* Smaller versions are missing: WordPress can make them again from the file, with a plugin that regenerates thumbnails or with `wp media regenerate --only-missing`.

Files that a plugin has moved to outside storage are counted, but not checked there. The page does not look for unused files, because nothing can tell safely that a file is not used.

= Does removing used coupons change my orders? =

No. An order keeps the code and the discount of each coupon it used, so order screens, invoices, and refunds still show them. WooCommerce Analytics keeps counting a removed coupon's orders and discounts, and lists a permanently deleted coupon as "(Deleted)". The Used Coupons page, on the WooCommerce tab, lists only coupons that can no longer be used: their usage count has reached a usage limit above zero, or their expiry date has passed. It checks each one again just before it is removed, so a coupon that was given a higher limit or a later expiry date in the meantime is left alone.

= How does the plugin know when a coupon was last used? =

WooCommerce does not record it on the coupon, so the plugin reads the date of the newest order whose coupon line carries the code, from whichever order storage WooCommerce uses. Orders of every status count. A coupon that was used but whose orders have since been deleted shows "Unknown", and the "Last order" filter leaves it out. Coupons moved to the Trash can be restored from the Trash on the Coupons screen until it is emptied.

= Which accounts does the Users tab look at, and what does blocking do? =

Only Subscribers and Customers who have no posts, comments, WooCommerce orders, or Sensei LMS course enrolment or progress. Accounts with any other role, and accounts with content, are never listed, and every account is checked again just before it is changed. Each listed account shows the signals it hit and a score; a single weak signal, such as a work address at an uncommon domain, is normal for real people. Blocking signs the account out and stops it from logging in, resetting its password, or using application passwords; a session that begins anyway, for example through another plugin's login, is refused and ended on its next request. Blocking can be undone. Only blocked accounts can be deleted, after a confirmation. Checking whether mail domains can receive mail is an optional second step that asks DNS about the uncommon domains the scan found. The tab is offered on single sites only, because on a network an account's login is shared by every site.

= What happens to blocked users when I delete the plugin? =

They are unblocked, and the "real" marks are removed. Deactivating the plugin lets blocked users log in while it is inactive. While users are blocked, the Users tab and the plugin's row on the Plugins screen say so.

= Are the files on the Uploads Scan page harmful? =

Not all of them. The page, on the Security tab, lists files that do not belong in an uploads folder, and says why. A PHP file there is a common sign of a break-in, but some plugins keep templates, caches, or backups there too. Look at the contents, at the plugin that the folder belongs to, and at the date under "Changed on disk", which is harder to fake than the date a file says it was modified. "Search on Google" opens a search for the name of the file in a new tab; Google gets that name only when you click the link. The page has no creation date, because servers do not tell it to PHP.

An empty list does not prove that a site is clean. The scan looks at the uploads folder alone, and reads the first and last 64 KB of large files. If you find a harmful file, someone has probably got into the site, and deleting the file does not close the way in.

= Can I get a file back that I deleted on the Uploads Scan page? =

Only from a backup. Deleting is permanent, and the page asks before it does it. It deletes only files that the last scan listed and that have not changed since then. When a file is in the Media Library, delete it there instead, so that its entry goes too.

= What do I do when the WordPress Files page lists files? =

The page, on the Security tab, has three lists. For changed or missing files, make a backup and use the button that installs the same version of WordPress again. It is WordPress's own, and replaces only the files of WordPress. It can install only the newest version; on an older one, update WordPress instead, which also replaces its files. For files that are not part of WordPress, look at the contents and search for the name before you delete them, because security plugins, hosts, and other programs also put files there. A missing readme, license, or sample settings file does no harm.

A changed file or unknown program code can mean that someone has got into the site. Repairing the files does not close the way in, so also update everything, change all passwords, and ask your host for help. An empty list does not prove that a site is clean: the page does not look into plugins, themes, `wp-config.php`, or the database, and someone who can change the files of a site can also change this plugin. On the server, `wp core verify-checksums` does the same check without it.

= What do I do when the Exposed Files page lists files? =

The page, on the Security tab, tests whether visitors can download the private files it finds. Start with the list "Public". Delete what nothing needs, such as an old backup or a copy of `wp-config.php`; the page asks before it does that, and it is permanent. Move what you want to keep out of the folder of the website, or ask your host to block its address. If a public file held passwords or keys, change those too, because someone may have read it already.

"Not public" means that your server refused the file when the site asked for it. A firewall or a content delivery network can treat a real visitor differently, so open the address in a private window of your browser when you want to be sure. The page does not look into the folders of plugins and themes, and the Uploads Scan covers the uploads folder.

= What do I do when the page Who Controls This Site lists an account I do not know? =

First ask the people who work on the site, and your host, because hosts and agencies often add an account for support. If nobody knows it, someone has probably got in: delete the account on the Users screen, change the passwords of the other accounts in the list, revoke the application passwords that nobody needs, update everything, and check the files with the Uploads Scan and WordPress Files pages.

The page marks what is unusual: an account that WordPress's own list of users leaves out, a role such as Subscriber or Editor that has been given more rights, and rights that belong to one account alone. A mark is a reason to look, not a proof, because some plugins and hosts do this on purpose. WordPress keeps no history of logins, so the page cannot show when somebody last logged in.

= Does hiding usernames protect my site? =

It helps against programs that collect usernames to guess passwords, but a username is not a secret. Your theme can still show one where it links an author, a registration form has to say that a name is taken, and a display name that is the same as the username stays visible. Someone who measures how long the site takes to answer can also find out whether an account exists. Strong passwords and a login with a second factor protect an account; this setting only makes the search for one harder.

= What can stop working when I turn off XML-RPC or application passwords? =

Programs that connect to your site. The Jetpack plugin can need XML-RPC; mobile apps, automation services, and remote management tools often use an application password. The page Who Controls This Site lists the application passwords and when each was last used. Turn the setting off again, and everything works as before: stored application passwords are kept. The REST API and WooCommerce's REST API keys are not affected.

= What happens to my comments when I turn off comments? =

They stay in the database, and are back when you turn the setting off again. Your posts also keep their own choice under Discussion, so a post that was open for comments is open again.

The Comments menu is gone, but its page still works. To delete old comments, open `/wp-admin/edit-comments.php` on your site, or turn the setting on after you have cleaned up.

Product reviews, order notes, the private messages of Sensei LMS, and the notes in the block editor are stored as comments too. They keep working. Another plugin that uses comments for something of its own, such as support tickets, can stop working, so look at its pages after you turn comments off.

= Which other servers does the plugin contact? =

None on its own. Some buttons and links do, when an administrator uses them:

* The check of the WordPress files downloads the official list from WordPress.org (api.wordpress.org). It sends the version and the language of your WordPress, not the address of your site. Like every server that you contact, WordPress.org sees the IP address of yours. See its [privacy policy](https://wordpress.org/about/privacy/).
* The check of the plugins on the Software Support page asks WordPress.org (api.wordpress.org) about the plugins. It sends the names of their folders, not the address of your site. The same privacy policy applies.
* Some of the checks on the Software Support page contact WordPress.org, as they do on the Site Health screen.
* The check of mail domains on the Users tab asks the DNS server of your host about these domains.
* "Search on Google" opens Google in a new tab, with the name of the file, the plugin, the shortcode, or the block.

= Where do the dates on the Software Support page come from? =

From [endoflife.date](https://endoflife.date/), a community project that collects the dates of the makers (MIT License). The list ships with the plugin, so the page asks no other server, and an update of the plugin brings a newer list. The page says how old the list is.

The dates are those of the makers. A Linux distribution, such as Debian or Ubuntu, often fixes security problems in its own packages for longer. When a version comes from such packages, the page says that your system may still support it. Some servers do not tell their version; nothing is known about those.

= What do I do with a plugin that is closed or had no update for two years? =

A closed plugin goes on working, but it gets no more updates, so a security problem in it stays open. Look for a replacement, or delete the plugin if you do not need it. Switching it off is not enough, because its files stay on your server. WordPress.org gives the reason; a plugin that was closed at the request of its author is not harmful in itself, but nobody looks after it any more.

Two years without an update are only a reason to look. Some small plugins are finished and still work well. The page of the plugin on WordPress.org shows whether its author answers questions.

The check knows a plugin by the name of its folder. When WordPress.org uses another name for it, the list says so, because yours can be a different plugin in a folder of the same name. Plugins that are not on WordPress.org, such as paid ones, cannot be checked, and neither are themes and must-use plugins.

= Why does the page run the checks of Site Health and WooCommerce again? =

To show both in one place, next to the versions. WordPress keeps only how many of its tests passed, not what they found, so the button runs them again and keeps the results for a day. Some of these tests contact WordPress.org and your own site, as they do on the Site Health screen. Of the status report of WooCommerce, the page judges only what Site Health does not test. The button changes nothing on your site.

= Does hiding the WordPress version fix security issues? =

No. The option removes WordPress's generator output from the page head and from feeds; other version indicators, such as version arguments on asset URLs, can remain. Keep WordPress, themes and plugins updated.


== Changelog ==

= Unreleased =
* The settings page has new tabs, grouped by what they are about: Overview (also with the History), Front End, Admin & Services, Database (Autoloaded Options, Post Meta, and Shortcodes & Blocks), Media (Large Images and Missing Files), WooCommerce (Used Coupons), Users, Security, and Export & Import. Bookmarks to the tools still work.
* The settings are on two tabs, Front End and Admin & Services, and on the Account Privacy page of the Security tab. Saving one of these pages does not change the settings on the others.
* Overview: the settings page has a new first tab that shows the last result of every tool that looks for problems: what needs attention, what has not been checked, and where nothing was found. Each entry links to its tool. It starts no scan and changes nothing. The settings that used to open first are now on the Front End tab.
* History: a second page on the Overview tab lists what was done with this plugin: what was deleted, blocked, or switched, which settings changed, when, and who did it, on a page, with WP-CLI, or by a scheduled check. It has names and numbers, never the deleted contents, so nothing can be restored from it. The newest 500 entries are kept, for a year at most, on the site itself; they are not loaded on other pages, and uninstalling the plugin deletes them. WordPress's tools that export and erase personal data include them.
* Export and import: a new tab downloads the settings as a readable file, which you can bring in on another site. The page lists what would change and saves only after you confirm; settings that are not in the file stay as they are. The WP-CLI commands `wp site-optimizer settings export` and `wp site-optimizer settings import` do the same.
* Software support: the Security tab shows the versions of PHP, the database, the web server, the object cache server, and the operating system, and until when their makers fix security problems in them. The dates ship with the plugin and come from endoflife.date. A button runs the tests of WordPress's Site Health screen and reads the status data of WooCommerce, and shows both results on the page. Site Health gets a test that warns when the support of your server software has ended, and its warning about autoloaded options links to the Autoloaded Options page.
* Closed and abandoned plugins: the Software Support page asks WordPress.org about your plugins when you click a button. It lists the plugins that were closed there, for example for a security problem, with the date and the reason, and the ones that had no update for two years. WordPress tells you about neither. Plugins that are not on WordPress.org, such as paid ones, are named as not checked. The check sends the folder names of your plugins, not the address of your site. Site Health shows the last result. On a network the check is for network administrators.
* Account privacy: the Security tab has four new settings, all off at first. "Hide Usernames" closes the places where WordPress tells visitors the usernames of your site: the list of users in the REST API, addresses such as `?author=1`, the sitemap of authors, the author of an embedded post, and the code around comments. The login and lost-password forms, WooCommerce's too, then give the same answer whether an account exists or not. "Disable Author Pages" turns off the pages and feeds with the posts of one author. "Disable XML-RPC" refuses every request to `xmlrpc.php`, pingbacks included. "Disable Application Passwords" stops apps and other sites from logging in with one, and keeps the stored ones for later. Each setting says what can stop working. On a network each site has its own.
* Who controls this site: the Security tab lists every account that can change your site: the administrators, and every other account that can change code, switch plugins or themes, change the settings, or manage accounts. Each row shows what the account can do, its role, when it was registered, and its application passwords with their last use. The page searches the database itself, so it also finds an account that something hides from the Users screen, and marks it, as it marks rights that do not fit the role. It changes nothing: each account links to WordPress's own screen. On a network it also lists the super administrators, and is for network administrators.
* WordPress files: the Security tab compares the files of WordPress with the official list that WordPress.org publishes for your version, when you click a button. It lists files that were changed, files that are not part of WordPress, and files that are missing. Each row says why the file is listed, and has a link that searches Google for its name; another link shows the contents. Files that are not part of WordPress can be deleted after a confirmation. This is permanent. When files were changed or are missing, the page shows WordPress's own button that installs the same version again. Site Health shows the last result. On a network the check is for network administrators.
* Exposed files: the Security tab looks for private files in the main folder of your site, the folder of WordPress, and `wp-content`, when you click a button: settings files such as `.env`, copies of `wp-config.php`, copies of the database, archives, logs, keys, and `.git` folders. Your site then asks itself for each one, as a visitor would, and the page shows which ones are public. What a file contains is never shown or kept. Files can be deleted after a confirmation, which is permanent; for a `.git` folder the page shows a rule that blocks it. Site Health shows the last result. On a network the check is for network administrators.
* Uploads scan: the Security tab finds files in the uploads folder that do not belong there: PHP and other program code, files that hide what they are, files that change the rules of the server, web pages and programs that can harm visitors, and backups, logs, and keys that should not be public. Each row says why the file is listed and when it was uploaded, modified, and changed on the disk, and has links that show its contents and search Google for its name. You can select files one by one or all on a page, and delete them after a confirmation. This is permanent. On a network the scan is for network administrators.
* Left-behind shortcodes and blocks: a new page on the Database tab finds content that still uses a shortcode or block of a plugin or theme that is gone, when you click a button. One list has the shortcodes that visitors see as text, such as `[old_form id="4"]`, one the blocks that are missing from the page without a message, one the blocks that still show their saved contents, and one what is not certain. Each row says how many places use the name, leads to them, with links to edit and view each one, and has a link that searches Google. The check reads posts, pages, products, patterns, menus, templates, and text widgets, searches the installed code for each name, and asks your own site for public pages, as a visitor would. It never changes your content. Custom fields, where page builders often keep theirs, are not read.
* Large images: a new Media tab finds images in the Media Library that are much larger than a website needs, such as photos straight from a phone, when you click a button. An image is listed when its dimensions or its file size are more than 50% larger than they should be: 1,920 pixels on the longer side, and the file size that Google Chrome's own test of a page allows for that many pixels, which is 338 KB for 1,920 by 1,080 pixels. Each row shows the dimensions, the file size and the format, how much a smaller version could save, and why the image is listed, and links to the image and to the page it was uploaded to. The page also counts the originals that WordPress keeps beside smaller versions. The savings are estimates, and no image is changed.
* Missing files: a second page on the Media tab finds entries in the Media Library whose file is no longer on the server, so that visitors see a broken image or a dead link, when you click a button. This happens after a move to another server, or when a folder was not restored in full. One list has the entries whose file is missing, and one those whose smaller versions are missing, such as thumbnails. Each row shows where the file belongs, what is missing and what is still there, and the page it was uploaded to. Files that a plugin keeps in outside storage do not count as missing. It only reports, and never changes an entry or a file.
* Users list: two settings on the Admin & Services tab add columns to Users > All Users, where a click on the heading sorts the list: the registration date, and the number of WooCommerce orders, which links to the orders of that customer. Only people who can edit orders see the second one. Both are off at first.
* Emails to the administrator: three settings on the Admin & Services tab each stop one kind of email to the administration email address: the one about a new account, the one about a new password that somebody set with the lost-password form (WooCommerce sends it for customers too), and the one about automatic updates that went well. New users still get their own email, and WordPress still sends its emails about updates that failed. All are off at first.
* Turn off comments: a setting on the Admin & Services tab turns off comments, pingbacks, and trackbacks on the whole site. The form, the comments that are there, the comment feeds, and the places in the admin area that lead to comments are gone. Nothing is deleted: with the setting off again, every comment is back. WooCommerce's product reviews and order notes, the private messages of Sensei LMS, and the notes in the block editor keep working. It is off at first.
* Menu shortcuts: the Admin & Services tab has a list of links you can add to the admin menu, one by one or all at once. They open screens that WordPress and WooCommerce have, but that have no menu item: all patterns, navigation menus, templates, template parts, styles, the Customizer, plugin upload, plugin updates, the Site Health information, and the WooCommerce logs. All are off at first, and people see only the links to screens they may open.
* Delete the options that removed plugins left behind: the Autoloaded Options page has a "Left behind" list of the options that a search of the installed code found nowhere and that no recorded page read. Before a deletion you see the values and download them as an SQL file, which puts them back when you import it. When the home page or the dashboard answers with a server error after the deletion, the options are put back at once.
* Delete the post meta that removed plugins and themes left behind: the Post Meta page has the same list for the meta keys of a post type, and deletes their values from the posts of that type. It also shows where else in the database the name of a key is stored.
* Nothing is deleted that was not downloaded first, or whose value has changed since the download. If one of the selected meta keys has changed, none of them is deleted, so the file holds exactly what was deleted. Importing it puts back only what is missing.
* Keep an option off: when a plugin lets an option you switched off load on every page again, an hourly check switches it off again. The list of switched-off options shows how often that happened.
* The Users page opens faster with a long list, and so does the CSV export: the accounts are read together, not one by one.
* The buttons that start a scan of the users say that it can take a while on a site with very many users.
* The code search now also reads plugins and themes whose folder is a link, the folders beside the must-use plugins, and drop-ins such as `object-cache.php`. Before, a name that only such code uses was marked as probably left behind.
* Kept results of the code search end when WordPress, a plugin, or a theme is updated, not only when one is added or removed.
* The sign-up burst check on the Users tab works on sites that use SQLite.
* The message about the result of an action no longer comes back when you reload the page.
* On a phone, long coupon codes and usernames wrap, so the page no longer scrolls sideways, and each label of the coupon filter stays with its field.
* A list without entries no longer has buttons for the selected entries below it.
* Sizes below 1 KB have no decimal, as in "46 B".

= 2.7.1 - 2026-12-29 =
* The Autoloaded Options, Post Meta, Used Coupons, and Users tabs open with a heading and one sentence that says what they are for. The long help text is closed until you open it, so the list is no longer far down the page.
* The buttons for the selected rows are also above the list, not only below it, where a list of 500 coupons put them far away.
* The columns of the lists are as wide as their content needs. Before, all were equally wide, and long names broke in the middle of words.
* The button of the filters on the Used Coupons and Users tabs is called "Filter", and the one beside the post types "Show this post type". Before, each was called "Show".
* The usage recording on the Autoloaded Options tab keeps only options that WordPress loads on every page, and page loads by other people at most once every 5 seconds, so visitors cannot slow the site down while it runs. Your own page loads are all counted.
* Only one code search runs at a time, on a network across all its sites. A second one says that another search is running.
* The site check after a change requests only pages of the site itself: it leaves out a post whose address is on another site, and does not follow a redirect to one. When the home page or a post only redirects, to another site or in a loop, the tab says that the site could not be checked.
* The Used Coupons tab looks up only the three users it names for a used coupon, not everyone who used it.
* The user scan no longer reads the text of profiles, only whether it contains a link, so very long texts cannot use up its memory.
* The mail-domain check stops after about 15 seconds and keeps every answer it has, also when a mail domain's name server does not answer; such a domain is tried last the next time.
* "Delete the selected coupons permanently" on the Used Coupons tab now asks first, and names the coupons. Before, one click deleted them, and they cannot be restored.
* On a narrow screen, the lists on the Autoloaded Options, Post Meta, Used Coupons, and Users tabs show the first column with a button that opens the others, each with its name, as WordPress's own lists do. Before, each row was a stack of values without names.
* The Autoloaded Options, Post Meta, Used Coupons, and Users tabs no longer scroll sideways on a phone: long buttons wrap, and fields stay within the screen.
* Large counts have a thousands separator everywhere on the tabs, such as "Move all 12,845 matching coupons to the Trash".
* The "Registered" date on the Users tab is in the site's time zone and has the format of the other dates. The "Created" date on the Used Coupons tab is right on sites that are not in UTC; before, the time difference was applied twice.
* The discount of a coupon has its unit, as in "Percentage discount: 10%", or the shop's currency.

= 2.7.0 - 2026-12-26 =
* Add an Autoloaded Options tab to the Site Optimizer settings page:
  * it lists the options WordPress loads on every page, largest first, with each option's size, its autoload setting, and the plugin or theme it probably belongs to;
  * it stops loading the selected options on every page, and loads them again later with the exact setting each had before;
  * it changes only the autoload setting, never a value, and keeps options that WordPress and Site Optimizer need locked.
* Show who owns an option, which WordPress does not record: a guess from plugin and theme folder names and text domains; on request, a search of the installed code, which also marks names found nowhere as probably left behind, counts names code builds from a prefix as used, and locks options that code checks against the autoloaded options; and an optional recording of which options pages read, and which plugin or theme reads each one.
* After options are switched off, load the home page and the dashboard, and undo the change at once if either answers with a server error.
* Add WP-CLI commands `wp site-optimizer autoload list` and `wp site-optimizer autoload restore`, which also work with every plugin and theme skipped.
* Deleting the plugin first restores every option it switched off, on every site of a network. Deactivating changes nothing. While changes exist, the Autoloaded Options tab and the plugin's row on the Plugins screen say so.
* Add a Post Meta tab to the Site Optimizer settings page, for meta that new posts get from plugins, themes, or field groups that are no longer used:
  * it lists the meta keys the posts of a type carry, with how many posts have each key, how many values are empty, and their size, and who probably writes each one: WordPress, WooCommerce, an ACF field group (with a link to edit or deactivate it), a plugin or theme, or no installed code;
  * an optional 15-minute recording of your own saves shows which keys a new post gets, and which plugin or theme wrote each one;
  * it blocks the selected keys on posts that do not have them yet, so they are no longer added to new posts; an ACF field is blocked with its hidden "_" companion. Stored values are never changed or deleted;
  * keys that WordPress or WooCommerce needs, and keys registered for the REST API, are locked; keys that active code writes need a confirmation;
  * after a block it loads the home page, the newest post of the type, the dashboard, and the "Add New" screen, and undoes the block at once if any answers with a server error.
* Add WP-CLI commands `wp site-optimizer meta list` and `wp site-optimizer meta unblock`, which also work with every plugin and theme skipped. Deleting the plugin deletes the block list.
* Add a Used Coupons tab to the Site Optimizer settings page, shown while WooCommerce is active:
  * it lists the coupons that can no longer be used, whatever created them: their usage count has reached their usage limit, or their expiry date has passed;
  * filters narrow the list to codes that contain or start with some text, coupons created by one user, one-time coupons, coupons never used, coupons that expired more than 3 to 24 months ago, and coupons whose last order is more than 3 to 24 months old, with 20 to 500 coupons per page;
  * it moves the selected coupons to the Trash or deletes them permanently through WooCommerce, after checking each one again; orders keep the codes and discounts they used;
  * after a confirmation, it removes all matching coupons in the background in batches of 100 through Action Scheduler, only those that matched when it started, and shows the progress, with a button to run the next batch at once and one to stop. Deleting the plugin stops a removal that is still running.
* Add "Remove REST API Link": remove the REST API address from the page head and the Link response header. The REST API keeps working.
* Add "Remove oEmbed Discovery Links": remove the links other sites read to embed your posts, at both priorities WordPress adds them.
* Add "Remove Feed Links": remove the RSS feed links from the page head. The feeds keep working.
* Add "Limit Heartbeat": stop the Heartbeat script on the front end, and send it every 120 seconds instead of 60 on admin screens other than the post editor, the site editor, and the Customizer. A slower interval set by another plugin is kept.
* Add "Disable Pattern Directory Patterns": stop the block editor from loading patterns from the WordPress.org Pattern Directory.
* Add "Disable WordPress AI Support": answer `false` to WordPress 7's `wp_supports_ai` filter.
* On the settings page, only the checkbox now turns a setting on or off. A click on the setting's title or its description, or a drag across it to select the text, no longer changes the setting.
* Explain every setting below its control: what it does, its effect on the site, and its performance gain or cost. The explanations replace the one-line descriptions.
* Name each checkbox for screen readers by its title alone, with the explanation read as its description.
* Load the code of the settings page and the Plugins screen only in the admin area, not on every request.
* Add a Users tab to the Site Optimizer settings page, on single sites:
  * it scans Subscribers and Customers who have no posts, comments, WooCommerce orders, or Sensei LMS course data, and lists the ones that look like bots, with the signals each hit and a score: disposable or uncommon mail domains, domain endings often used for spam, the same mailbox behind several accounts, many sign-ups in one minute or from one domain in one hour, links in the profile, and random-looking addresses or names;
  * an optional second step checks whether the uncommon mail domains the scan found can receive mail;
  * it blocks the selected accounts, which signs them out and stops logins, sessions, password resets, and application passwords; blocking can be undone, and only blocked accounts can be deleted, after a confirmation;
  * accounts can be marked as real, which leaves them out of later scans, and the list can be exported as CSV;
  * domains the administrator lists, and the site's own domain, count as normal. Deleting the plugin unblocks every blocked account.
* Ship the disposable-domain list from the disposable-email-domains project, which is dedicated to the public domain (CC0).

= 2.3.0 - 2026-11-26 =
* Deprecate `es_optimizer_clear_options_cache()`, which has done nothing since WordPress took over option caching; calling it triggers WordPress's deprecation notice.
* Write the plugin's PHP in PHP 8 forms (short arrays, an arrow function, first-class callables); behavior is unchanged.
* Start Preconnect and DNS Prefetch lists empty and show optional, copyable domain suggestions below each field; preserve existing saved lists.
* Let `wp plugin uninstall` remove every site's settings on multisite: treat the site-switch state as empty when WordPress has not set it yet, as under WP-CLI.
* Say why an uninstall failed, with the site ID where one applies. A failure raised by other code keeps its own message and is not shown.
* During a network uninstall, pass over a site whose settings cannot be removed, clean the remaining sites, then fail with the affected site IDs. The plugin files are still retained.
* Return a non-array value from another plugin's filter callback unchanged in the resource-hint, TinyMCE and plugin-action-link callbacks, instead of stopping the page with a type error.
* Reject a domain with a malformed port, a colon without a port, or a bracketed domain name, instead of rewriting it.
* Stop three domain name patterns from matching text that ends in a line break.
* Read on/off settings the way WordPress reads booleans: a stored or submitted string `false` now means off.
* Reject the special-use names `alt` and `onion` in domain lists.
* Raise the minimum WordPress version to 7.0, the version Jetpack requires, and the minimum PHP version to 8.3 (PHP 8.2 reaches end of life on December 31, 2026).
* Declare "Tested up to" only in `readme.txt`, not in the plugin header, as Plugin Check requires
* Use one term, "domain", for an entry of the Preconnect and DNS Prefetch lists in the settings, the rejection reasons, and the documentation. The reasons now read "Invalid domain entry.", "No domain name found.", "Invalid domain name.", and "IP addresses and private, local, or reserved domain names are not allowed."
* Let `es_optimizer_normalize_stored_options()` accept a stored value that is not an array and treat it as empty, instead of failing with a type error.
* Mark only the `fonts.gstatic.com` preconnect hint with `crossorigin`. The hint for `fonts.googleapis.com` no longer carries it, so the stylesheet request can use the connection.
* Confirm a save with "Settings saved." when the same save also reports rejected lines.
* Tell screen-reader users that the EngineScript link on the settings page opens in a new tab.
* Escape the translated menu and page titles of the settings page, so that a translation file cannot put markup into the admin menu.
* Let "Disable Jetpack Promotions" turn off Jetpack's Just-in-Time Messages: the plugin now adds its Jetpack filters when it loads, before Jetpack reads them.
* Reject a domain whose last label is a hexadecimal number, such as `cdn.0x1f`, which browsers treat as an IP address.
* Keep a network uninstall's memory use flat: clear WordPress's in-memory cache after each site, when the object cache supports it.
* Show WordPress's own translation of "Settings saved." beside a rejected-lines warning.
* "Remove WordPress Version" now also removes the generator tag from feeds, and "Remove Shortlink" also removes the shortlink HTTP response header.
* Stop adding the plugin's resource hints to the login screen.
* Write the reasons in a rejected-lines notice as separate sentences, say in words when further rejected lines are not listed, and drop the time-and-memory advice from the uninstall failure message, which now gives its reason.
* Remove the unused function `es_optimizer_resource_hint_exists()`, the unused constant `ES_SITE_OPTIMIZER_PATH`, and the unused `$force_refresh` parameter of `es_optimizer_get_options()`. A call that passes that parameter by name now fails; a positional argument is ignored.
* Remove the filter that took the emoji domain out of DNS prefetch hints, with its parser: WordPress 6.8 and later print no such hint. Remove the two activation and deactivation callbacks, which did nothing. The functions `es_optimizer_disable_emojis_remove_dns_prefetch()`, `es_optimizer_get_resource_hint_host()`, `es_optimizer_activate_plugin()`, and `es_optimizer_deactivate_plugin()` no longer exist.

= 2.2.0 - 2026-09-27 =
* Limit the size of the domain lists, and say which lines were rejected.
* Remove the settings of every site of a network when the plugin is deleted.
* Fix Disable Emojis in the admin area and in embedded posts.

= 2.1.0 - 2026-06-10 =
* Delete the plugin's settings when the plugin is deleted.

= 2.0.0 - 2026-02-28 =
* Rename the plugin from "Simple WP Optimizer" to "EngineScript Site Optimizer".

= Older versions =
A short list is in [CHANGELOG.md](https://github.com/EngineScript/enginescript-site-optimizer/blob/main/CHANGELOG.md).

== Upgrade Notice ==

= 2.7.0 =
Adds tabs to find and reduce autoloaded options, leftover post meta, used coupons (WooCommerce), and bot accounts (single sites), plus six new settings, all off by default. Deleting the plugin restores switched-off options and unblocks accounts; removed coupons and deleted accounts stay removed.

= 2.3.0 =
Requires WordPress 7.0 and PHP 8.3. Fixes multisite uninstall under WP-CLI and Jetpack promotion filters, and tightens domain validation. Saved resource hint lists are kept. Removes several unused functions; code that calls them directly must be updated.

= 2.2.0 =
Improves per-site settings, validation and multisite uninstall. Domain lists now have size limits; preconnect accepts HTTPS port 443 or no port. Oversized saved lists and legacy custom-port hints are skipped until corrected. Removes the obsolete Windows Live Writer setting.
