# Threat model: EngineScript Site Optimizer
<!-- threat-model-format: 1 -->

## System

A WordPress plugin (minimums WordPress 7.0, PHP 8.3) that turns off optional
WordPress features, adds resource hints, and gives administrators twelve
tools under Settings > Site Optimizer: Autoloaded Options, Post Meta, Shortcodes &
Blocks, Large Images, Missing Files, Used Coupons (WooCommerce only), Users (single
sites only), Uploads Scan, WordPress Files, Exposed Files, Who Controls This Site, and
Software Support (the last five on a network for network administrators only). A
history lists what was done with them, when, and by whom. Its settings can also hide usernames from
visitors, turn off comments, and close author pages, XML-RPC, and application
passwords. It runs inside every WordPress request of the site that activates it, on
single sites and multisite.
Site owners install it from release archives; `.distignore` decides what ships.
`tests/`, `stubs/`, `.github/`, and the lint and analysis configuration do not
ship. The site is reachable from the internet, with public registration
possibly on (assumed). Other active plugins and themes run in the same PHP
process (assumed: trusted code).

## Principals

- P1 Visitor: anyone on the internet. Controls: front-end requests, the login,
  password-reset, and registration forms, XML-RPC and REST requests. Through
  registration (when on) the login, email address, and display name of a new
  account. Trusted for: nothing.
- P2 Registered low-privilege user (Subscriber, Customer): Controls: their own
  profile fields (display name, nickname, first and last name, website URL,
  description, email), comments, WooCommerce orders and the coupon codes they
  enter, application passwords for their own account. Trusted for: their own
  account only.
- P3 Logged-in user with some admin access but without `manage_options`
  (Author, Editor, Shop Manager). Controls: posts and post meta they can edit,
  coupons (Shop Manager), names and contents of files they upload. Trusted
  for: their role's capabilities, not for any
  Site Optimizer tab or setting.
- P4 Administrator (`manage_options`; for the Users tab also `list_users`).
  Controls: the settings, every tab form, CSV export. Trusted for: changing the
  site, within WordPress's per-object capability checks (`edit_user`,
  `delete_user`, coupon deletion).
- P5 Operator: server and WP-CLI access, `wp-config.php` constants, the plugin
  files. Trusted for: everything.
- P6 Other plugins and themes on the site: their option names, meta keys, file
  paths, and plugin headers are shown in the tabs. Trusted code (assumed), but
  option names and meta keys they write can carry values from P1 or P2.

## Assets

- A1 User accounts: blocking or deleting a real account, or failing to keep a
  blocked bot account out.
- A2 Coupons: deletion of a coupon that is still usable or that a non-admin
  chose.
- A3 Site availability: autoload flags and blocked meta keys change what every
  request loads and writes.
- A4 The administrator's session and browser: script in the admin tabs, or a
  forged request, acts with `manage_options`.
- A5 The administrator's login cookies, sent by the autoload self-check.
- A6 Personal data of users (emails, names, registration dates) in the Users
  tab and its CSV export, and of the accounts that can change the site, with
  the names and last addresses of their application passwords.
- A7 Front-end markup: resource hints printed on every public page.
- A8 Option and post meta values that something still uses: once deleted, they
  come back only from the file the administrator downloaded.
- A9 Files on the server: a deleted file comes back only from a backup, and
  the contents of `wp-config.php` or of another site must not be shown.
- A10 The exact versions of the server's software, and what the tests of Site
  Health say about its settings: they tell an attacker which known defects to
  try.

## Wanted

- W1 A principal without `manage_options` (P1, P2, P3), or a forged
  cross-site request, triggers a tab action: block, unblock, or delete users,
  export the user list, remove coupons, switch autoload flags, block meta keys,
  download or delete left-behind options and meta, scan the uploads folder,
  check the WordPress files, look for exposed files, check the content for
  left-behind shortcodes and blocks, check the Media Library for large images
  or missing files, show or delete a file, start a recording, or change settings. Where: S1, S3.
  Why: these actions
  delete data and change every request. (assumed)
- W2 Stored script in an admin tab or the CSV export from data that P1, P2,
  P3, or P6 control: user login, email, display name, profile URL, meta keys,
  option names, coupon codes, recorded reader paths. Where: S3, S5. Why: it
  runs with the administrator's session. (assumed)
- W3 A blocked account still gets in: a login path, cookie session, password
  reset, or application password that the blocking hooks do not cover. Where:
  S4. Why: blocking is the safety step before deletion. (assumed)
- W4 Deletion or blocking of an account the tab must not touch: an account
  with content, a role outside Subscriber and Customer, the acting
  administrator, an account that was not blocked, or one changed between the
  list and the action. Where: S3, S4. Why: deletion cannot be undone. (assumed)
- W5 SQL injection or an unbounded query from filter text, search text, post
  types, or meta keys. Where: S3, S4, S5, S6. (assumed)
- W6 The self-check sends the administrator's login cookies, or the coupon job
  acts with a stored user ID, outside the intended target or user. Where: S6,
  S7. (assumed)
- W7 A saved resource-hint entry injects markup or a non-HTTPS origin into
  public pages. Where: S1, S2. (assumed)
- W8 A visitor makes the recording hooks store unbounded data in options that
  load on every request. Where: S5. (assumed)
- W9 An option or meta value is deleted that installed code names, that was
  not downloaded, or that changed after the download. Where: S10. Why: the
  plugin cannot put meta values back itself. (assumed)
- W10 A stored value from P1, P2, P3, or P6 leaves its quotes in the SQL file,
  and runs as SQL when the administrator imports it. Where: S10. (assumed)
- W11 A request shows or deletes a file outside the uploads folder, one that
  the scan did not list, or one that has changed since: through a path in the
  form, a link, or a folder replaced by a link. Where: S11. (assumed)
- W12 The name or the contents of an uploaded file run as script in the page
  that lists the file or shows its contents. Where: S11. (assumed)
- W13 A file with an ending that common servers run as PHP is on none of the
  lists after a finished scan, and is not one of the harmless files that the
  scan leaves out (I34). Where: S11. (assumed)
- W14 A principal without the right to see the Site Health screen (P1, P2, P3,
  and on a network a site's administrator) sees the versions of the server's
  software, the kept results of the tests, or the plugins that are closed or
  abandoned. Where: S12, S19. (assumed)
- W15 The text of a test result, which P6 writes and which can carry values from
  P1 or P2, runs as script in the page. Where: S12. (assumed)
- W16 A changed or faulty source ships dates that call unsupported software
  supported. Where: S9. (assumed)
- W17 A request deletes a file of WordPress, of a plugin, or of a theme,
  `wp-config.php`, or a file that has changed since the check of the WordPress
  files. Where: S13, S20. (assumed)
- W18 A changed or added file in `wp-admin` or `wp-includes` is on none of the
  lists after a finished check, and is not one of the harmless files that the
  check leaves out (I34), for example because the official list was replaced on
  its way. Someone who can write files can also change this plugin; that is
  known, and the page says so. Where: S13. (assumed)
- W19 The page shows the contents of `wp-config.php`, or of a copy that is named
  like it. Where: S13. (assumed)
- W20 An account with one of the listed rights in the database is missing from
  the list of accounts that can change the site, or a hidden one has no mark,
  for example because of how its rights are written or because P6 filters
  WordPress's user queries. Code on the site can also change this plugin; that
  is known. Where: S14. (assumed)
- W21 A principal without the right to see the accounts (P1, P2, P3, and on a
  network a site's administrator) sees that list, or the page shows the hash of
  an application password. Where: S14. (assumed)
- W22 While usernames are hidden, a request of P1 or P2 gets a username from
  WordPress itself, or an answer that depends on whether an account exists,
  through a place that the setting names. Known, and not in this entry: the time
  an answer takes, the message about an email that could not be sent,
  registration forms, links that a theme prints, author pages that are not
  closed (also `?author=1` with plain permalinks), and what P6 prints.
  Where: S15. (assumed)
- W23 While XML-RPC or application passwords are off, a request still uses
  them. Where: S15. (assumed)
- W24 The one login error hides a refusal that has another reason, or lets a
  login through that WordPress or P6 has refused. Where: S15. (assumed)
- W25 The Overview shows a result to a principal who may not open the page of
  its tool, such as a network site's administrator, or it names a file, a
  plugin, or an account. Where: S16. (assumed)
- W26 A settings file changes something that is not a setting of this plugin,
  or saves a value that the settings form refuses. Where: S17. (assumed)
- W27 A settings file is saved before the administrator has seen what it
  changes, or by a forged request. Where: S17. (assumed)
- W28 The exported file holds something that is not a setting: an account, a
  password, the address of the site, or a credential in a stored domain entry.
  Where: S17. (assumed)
- W29 A principal who may not edit orders learns from the list of users how many
  orders an account has, from the column or from the order of the accounts.
  Where: S18. (assumed)
- W30 Through the columns, the address of the list of users changes more of its
  query than the sorting. Where: S18. (assumed)
- W31 The check of the plugins sends more to WordPress.org than the folder names
  of plugins that can be from there, such as the address of the site or the name
  of a plugin that gets its updates from somewhere else, or it is started by a
  forged request. Where: S19. (assumed)
- W32 After a finished check, a plugin that WordPress.org has closed is named
  among the ones without a problem or on no list. Where: S19. (assumed)
- W33 The page, the kept result, the Overview, or Site Health shows what a
  private file contains, or a principal who may not open the page learns the
  name or the address of one. Where: S20. (assumed)
- W34 After a finished check, a file of the listed kinds that a visitor can
  download is named as not public, or is on no list. Known, and not in this
  entry: what a firewall or a content delivery network answers to a visitor but
  not to the site itself, files in other folders, and names that the check does
  not know. Where: S20. (assumed)
- W35 The check asks for an address that is not one of this site, or sends a
  cookie or a login with its request. Where: S20. (assumed)
- W36 The check for left-behind shortcodes and blocks changes content, or asks for
  a page that a visitor may not open, one of another site, or any page with a
  cookie or a login. Where: S21. (assumed)
- W37 A name, a sample, or the title of a post, which P3 and P6 write, runs as
  script on the Shortcodes & Blocks page, or content makes the check use up the
  memory of the server or keep a list without a limit. Where: S21. (assumed)
- W38 The check for large images changes an image or its entry, or reads a file
  outside the uploads folder, or one on another server, because an entry of the
  Media Library names it. Where: S22. (assumed)
- W39 The title or file name of an image, or the title of the post that it belongs
  to, which P3 and P6 write, runs as script on the Large Images page. Where: S22.
  (assumed)
- W40 The history keeps the contents of something that was deleted or changed, such
  as an option value or a line of a file, or it grows without a limit. Where: S23.
  (assumed)
- W41 Somebody who may not open the page of a tool learns from the history the name
  of a file that was deleted there, or of an account. Where: S23. (assumed)
- W42 Something is deleted, blocked, or switched with this plugin, and the history
  has no entry for it. Known, and not in this entry: a request that the server ends
  in the middle of its work, an entry that the database refuses, and P5 and P6, who
  can change the stored history. Where: S23. (assumed)
- W43 The administrator does not hear that an automatic update has failed, or a user
  gets no email about their own account, because an email to the administrator was
  switched off. Known, and not in this entry: with the emails about new accounts or
  new passwords off, one sign of an account in other hands is gone; the help text
  says so. Where: S24. (assumed)
- W44 A visitor still reads or adds a comment although comments are turned off, or
  the setting loses something: a comment, a product review, a private message of
  Sensei LMS, or the choice of a post to be open for comments. Known, and not in
  this entry: code of P6 that reads or adds comments without asking WordPress whether
  they are open. Where: S25. (assumed)
- W45 The check for missing files changes an entry or a file, or an administrator
  deletes entries because of it although their files are not lost: they are on another
  server, or the whole folder was out of reach. Where: S26. (assumed)
- W46 The title or file name of an entry, which P3 and P6 write, runs as script on the
  Missing Files page, makes the check look outside the uploads folder, or shows the
  path of the site's folder on the server. Where: S26. (assumed)

## Not wanted

(No entries yet: the owners have not stated any.)

## Validation

- V1 A finding names the principal (P1 to P6), the request that principal
  sends (page, form, fields), and the path from that request to the sink with
  file and line.
- V2 A finding against a tab names the capability or nonce check (S3) that
  is missing or bypassed on that path.
- V3 Local checks: `composer test` and the browser tests in `tests/e2e/`
  (`tests/e2e/README.md`). The compatibility workflow generates the
  integration tests; `tests/integration/` is only a placeholder.

## Surfaces

### S1 Settings page and option validation

- paths: `includes/admin.php`, `includes/options.php`
- reached by: P4; P1 to P3 by forged requests
- input: the `es_optimizer_options` array posted to `options.php`, including
  the preconnect and DNS-prefetch domain lists
- invariants:
  - I1 The setting is registered with a sanitize callback that rebuilds the
    whole array. Enforced: `includes/admin.php` `register_setting`,
    `includes/options.php` `es_optimizer_validate_options`.
  - I2 Every domain entry is an HTTPS origin with no path, query, fragment, or
    credentials, and not an IP literal or reserved name. Enforced:
    `includes/options.php` `es_optimizer_validate_single_domain`.
  - I3 The settings page renders only for `manage_options`. Enforced:
    `includes/admin.php` `es_optimizer_settings_page`.
- sinks: the stored option, rendered back into the form and into front-end
  hints

### S2 Front-end feature hooks

- paths: `includes/frontend.php`, `includes/bootstrap.php`,
  `enginescript-site-optimizer.php`
- reached by: P1, P2
- input: the request itself; the saved options decide which hooks run
- invariants:
  - I4 A resource hint is printed only from a saved entry that passes
    validation again at output. Enforced: `includes/frontend.php`
    `es_optimizer_get_resource_hint_href`.
- sinks: `wp_resource_hints` output on every public page

### S3 Admin tab handlers

- paths: `includes/autoload-page.php`, `includes/postmeta-page.php`,
  `includes/coupons-page.php`, `includes/users-page.php`,
  `includes/uploads-page.php`, `includes/core-files-page.php`,
  `includes/exposed-files-page.php`, `includes/support-page.php`,
  `includes/content-page.php`, `includes/images-page.php`,
  `includes/missing-files-page.php`;
  `includes/access-page.php` has no form and takes only a page number
- reached by: P4; P1 to P3 by forged requests or direct `load-` requests
- input: POST fields of each tab form, GET view and paging fields, the
  `es_find` nonce
- invariants:
  - I5 Each tab checks `current_user_can( 'manage_options' )` and then
    `check_admin_referer` before it reads the submission. Enforced:
    `es_optimizer_autoload_process_request`,
    `es_optimizer_meta_process_request`,
    `es_optimizer_coupons_process_request`,
    `es_optimizer_users_process_request`,
    `es_optimizer_uploads_process_request`,
    `es_optimizer_core_process_request`,
    `es_optimizer_exposed_process_request`,
    `es_optimizer_content_process_request`,
    `es_optimizer_images_process_request`,
    `es_optimizer_missing_process_request`,
    `es_optimizer_support_process_request`,
    `es_optimizer_transfer_process_request`.
  - I6 The Users tab also requires `list_users`, to show it as well as to act
    in it, and each user action checks `edit_user` or `delete_user` for that
    user. Enforced: `includes/admin.php` `es_optimizer_get_settings_pages`,
    `includes/users-page.php` `es_optimizer_users_process_request`,
    `includes/users.php` `es_optimizer_users_check`.
  - I7 The code search runs only with a valid `es_find` nonce, and one at a
    time: a database lock covers every site of a network. A database without
    locks does not stop the search. Enforced: `includes/autoload-page.php`
    (`wp_verify_nonce` on `es_find`), `es_optimizer_autoload_lock_search`.
  - I8 CSV cells that a spreadsheet would read as a formula are neutralised.
    Enforced: `includes/users.php` `es_optimizer_users_csv_cell`.
- sinks: user deletion, coupon trashing and deletion, file deletion, option
  autoload flags, the blocked-keys option, HTML of each tab, the CSV download

### S4 Users: blocking and scan

- paths: `includes/users.php`, `includes/data/disposable-domains.txt`
- reached by: P1 and P2 (login, password reset, application passwords,
  account fields that the scan reads); P4 (scan, mail check, actions)
- input: login credentials, user ID of a reset or app-password request, user
  emails and names read by the scan, mail domains looked up in DNS
- invariants:
  - I9 A blocked user's login fails after every other authenticate filter.
    Enforced: `es_optimizer_users_filter_authenticate` (priority 100).
  - I10 A blocked user cannot reset a password or use application passwords.
    Enforced: `es_optimizer_users_filter_password_reset`,
    `es_optimizer_users_filter_app_passwords`.
  - I11 The tab and the blocking hooks run only on single sites. Enforced:
    `es_optimizer_users_available`.
  - I12 Only blocked Subscriber or Customer accounts without content, other
    than the acting user, are deleted, each checked again just before. Content
    is looked up for groups of at most 50 accounts, and a failed look-up,
    also of whether a table exists, counts as content. Enforced: `es_optimizer_users_check`,
    `es_optimizer_users_with_content`, `es_optimizer_users_apply_one`.
  - I21 Blocking signs the user out everywhere, and any later request that
    identifies a blocked user, by a number or by text, is refused and its
    sessions ended. The filters are added when the plugin loads, before
    `plugins_loaded`. Enforced: `es_optimizer_users_apply_one`,
    `es_optimizer_users_filter_current_user` (`determine_current_user`,
    priority `PHP_INT_MAX`), `includes/bootstrap.php`.
- sinks: `wp_delete_user`, user meta, `checkdnsrr` on user-supplied domains

### S5 Recording and blocking hooks on every request

- paths: `includes/autoload-insight.php`, `includes/postmeta.php`
- reached by: P1, P2, P3 (any page load or meta write while a recording
  runs); P6 (option and meta names)
- input: option names read, meta keys written, file paths in the call stack
- invariants:
  - I13 Option reads are recorded only on page loads, not AJAX, cron, or
    WP-CLI, and only while a recording runs. Only options that load on every
    page are kept, and page loads of people who are not administrators are
    kept at most once every 5 seconds. Enforced:
    `es_optimizer_autoload_init_recording`, `es_optimizer_autoload_save_reads`,
    `es_optimizer_autoload_may_save_reads`.
  - I14 Meta writes are recorded only for the user who started the
    recording. Enforced: `es_optimizer_meta_record_write`.
  - I15 A blocked meta key is refused only when it would add a new row to a
    post of the blocked type. Enforced: `es_optimizer_meta_filter_add`.
- sinks: the usage and writes options, later rendered in the tabs

### S6 Coupon removal job

- paths: `includes/coupons.php`
- reached by: P4 (starts the job, and can run a batch); Action Scheduler or
  WP-Cron runs the batches
- input: the stored filter and the ID of the user who started it
- invariants:
  - I16 Each coupon is checked again (unusable, and removable by the stored
    user) just before removal. Enforced: `es_optimizer_coupons_check`.
  - I22 A removal that was stopped or replaced while a batch ran stays so: the
    batch does not save over it or schedule another. Enforced:
    `es_optimizer_coupons_store_progress`.
  - I23 A removal takes only coupons that matched when it started: their IDs
    are stored then, and a job without its own list stops. Enforced:
    `es_optimizer_coupons_start_job`, `es_optimizer_coupons_get_job_ids`.
- sinks: `WC_Coupon::delete` (Trash or permanent) in
  `es_optimizer_coupons_remove_one`

### S7 Autoload changes and self-check

- paths: `includes/autoload.php`, `includes/autoload-page.php`
- reached by: P4; P5 through WP-CLI
- input: option names to switch, the site's own home and admin URLs
- invariants:
  - I17 Core options that WordPress needs are locked and never switched off.
    Enforced: `es_optimizer_autoload_is_locked`.
  - I18 The administrator's login cookies go only to dashboard addresses of
    this site: a request that carries them verifies the certificate, unless
    the owner's `https_local_ssl_verify` filter turns that off, and follows no
    redirect. The front-end check sends none. Enforced:
    `es_optimizer_autoload_check_pages`.
  - I24 The front-end check requests only addresses with the home page's host
    and port: a post address elsewhere is left out, and a redirect elsewhere
    is not followed. Enforced: `es_optimizer_autoload_is_own_url`,
    `es_optimizer_autoload_request_page`, `es_optimizer_meta_check_site`.
- sinks: the `autoload` column of `wp_options`, loopback HTTP requests

### S8 WP-CLI commands and uninstall

- paths: `includes/class-es-optimizer-autoload-command.php`,
  `includes/class-es-optimizer-meta-command.php`,
  `includes/class-es-optimizer-settings-command.php`, `uninstall.php`
- reached by: P5; uninstall by P4 deleting the plugin
- input: command arguments; on multisite, every site's settings
- invariants:
  - I19 Uninstall runs only through WordPress's uninstall path. Enforced:
    `uninstall.php` (`WP_UNINSTALL_PLUGIN` check).
- sinks: option and meta deletion across sites

### S9 Release and data-update pipeline

- paths: `.github/workflows/**`, `.github/scripts/**`
- reached by: contributors through pull requests; the external disposable
  domain list and the support dates of endoflife.date, fetched by the monthly
  workflows
- input: pull request content, the downloaded domain list, the downloaded dates
- invariants:
  - I20 The fetched list is checked before it replaces
    `includes/data/disposable-domains.txt`: it may name no common mail
    provider and no domain one belongs to. The change lands only through a
    pull request. Enforced: `.github/scripts/check-disposable-domains.py`,
    `.github/workflows/disposable-domains.yml`.
  - I25 A CI job that may write installs PHP and Python packages only at the
    versions in `composer.lock` and, with checksums, in
    `tools/lint-requirements.txt` and `tools/lint-build-requirements.txt`.
    The job that tests other package versions has only read access. Enforced:
    `.github/workflows/wp-compatibility-test.yml`.
  - I40 The fetched dates are rebuilt from checked values: version numbers,
    dates, and a flag. An answer in another format, or one that lost more than a
    tenth of the releases of a product, is refused. The change lands only through
    a pull request that names each changed date. Enforced:
    `.github/scripts/update-software-support.py`,
    `.github/workflows/software-support.yml`.
- sinks: the shipped domain list, the shipped support dates, release archives

### S10 Left-behind options and post meta: download, deletion, and keeping off

- paths: `includes/leftovers.php`, `includes/autoload-leftovers.php`,
  `includes/postmeta-leftovers.php`, `includes/autoload-keep.php`
- reached by: P4; the hourly task by WP-Cron, so by any visitor's request
- input: selected option names or meta keys, the post type, the box that says
  the file is saved; stored values, which P1, P2, P3, and P6 can have written
- invariants:
  - I26 A name can be downloaded or deleted only when a code search that read
    every file found it nowhere, and kept results end when a plugin, a theme,
    or WordPress is added, removed, or updated. Names of WordPress,
    WooCommerce, this plugin, ACF fields, and registered settings and meta are
    never offered. It is checked again just before the deletion. Enforced:
    `es_optimizer_leftovers_is_unfound`, `es_optimizer_autoload_is_leftover`,
    `es_optimizer_meta_find_leftovers`,
    `es_optimizer_autoload_sources_signature`.
  - I27 Nothing is deleted without a complete download by the same
    administrator in the last day, and only when a digest shows that the
    values are the same. Meta rows are deleted by the IDs that were compared.
    Meta keys are deleted together or not at all: the download must hold
    exactly the selected keys, and all are compared before the first is
    deleted. Enforced: `es_optimizer_leftovers_get_record`,
    `es_optimizer_autoload_delete_option`, `es_optimizer_meta_file_matches`,
    `es_optimizer_meta_check_leftovers`, `es_optimizer_meta_delete_key`.
  - I28 Every value in the SQL file is quoted by the database connection, and
    text in its comments holds no line break. Enforced:
    `es_optimizer_leftovers_sql_value`, `es_optimizer_leftovers_sql_head`.
  - I29 The hourly task takes no input. It switches off only options that the
    administrator chose to keep off, and none that is locked. Enforced:
    `es_optimizer_autoload_run_keep`,
    `es_optimizer_autoload_switch_off_again`.
- sinks: `delete_option`, `DELETE` on `wp_postmeta`, the SQL download, the
  `autoload` column of `wp_options`

### S11 Uploads scan: reading, showing, and deleting files

- paths: `includes/uploads.php`, `includes/uploads-rules.php`,
  `includes/uploads-page.php` (S13 and S20 use these functions too)
- reached by: P4, on a network only with `manage_network_options`
- input: the IDs of the selected files, the ID of the file to show, the box
  that confirms a deletion; names and contents of files in the uploads folder,
  which P1 (through forms of other plugins), P2, P3, and P6 can have written
- invariants:
  - I30 A request names a file by the ID that the last scan gave it, never by
    a path. An ID that is not on the list is skipped. Enforced:
    `es_optimizer_uploads_pick`, `es_optimizer_uploads_render_tab`.
  - I31 A file is shown or deleted only when the real path of its folder is in
    the uploads folder, and its size and both its times are the same as at the
    scan. Enforced: `es_optimizer_uploads_locate`.
  - I32 A link is listed, but the file it leads to is neither read nor
    deleted, and a linked folder is not scanned. Enforced:
    `es_optimizer_uploads_check_file`, `es_optimizer_uploads_scan_entry`,
    `es_optimizer_uploads_render_preview`.
  - I33 The page is offered, and a request is accepted, only for
    `manage_options`, on a network for `manage_network_options`, and the scan
    leaves out the folders of the other sites. A folder that also holds
    WordPress or its plugins is not scanned. Enforced:
    `es_optimizer_uploads_available`, `es_optimizer_uploads_list_names`,
    `es_optimizer_uploads_folder`.
  - I34 A PHP file is left out only when it is empty, has nothing but comments,
    or stops at once, and an `.htaccess` file only when it does nothing but
    deny access. Enforced: `es_optimizer_uploads_is_harmless`,
    `es_optimizer_uploads_is_idle_php`, `es_optimizer_uploads_only_denies`.
  - I35 The contents of a file are only ever printed as escaped text, and a
    name's invisible characters are printed as codes. Enforced:
    `es_optimizer_uploads_render_preview`, `es_optimizer_uploads_show_text`,
    `es_optimizer_uploads_show_name`.
- sinks: `wp_delete_file`, `file_get_contents` of listed files, HTML of the
  tab, the file name in a link to a Google search

### S12 Software support: versions, and the tests of Site Health and WooCommerce

- paths: `includes/support.php`, `includes/support-checks.php`,
  `includes/support-page.php`, `includes/data/software-support.json`,
  `includes/bootstrap.php`
- reached by: P4 with `view_site_health_checks`, on a network only its
  administrators; WordPress's weekly run of Site Health by WP-Cron, so by any
  visitor's request, for the plugin's own test alone
- input: what the database, the web server, the object cache server, and
  `/etc/os-release` say about themselves; results of tests, which P6 can write;
  the answer of WooCommerce's status route; the kept results
- invariants:
  - I36 The page is offered, and a request is accepted, only for users with both
    `manage_options` and `view_site_health_checks`, as WordPress asks for its own
    screen. Enforced: `es_optimizer_support_available`,
    `es_optimizer_support_process_request`.
  - I37 The text of a result passes `wp_kses_post` before it is kept and again
    when it is printed; its name is printed as escaped text. Enforced:
    `es_optimizer_support_result`, `es_optimizer_support_render_result`.
  - I38 The page itself asks no other server. WooCommerce is asked only for the
    fields that need none, with the rights of the current user. Enforced:
    `es_optimizer_support_list`, `es_optimizer_support_run_woocommerce`.
  - I39 The tests run only when an administrator presses the button. No further
    test starts after 20 seconds, and one that fails does not stop the others.
    Enforced: `es_optimizer_support_run_site_health`,
    `es_optimizer_support_run_test`.
- sinks: HTML of the tab, the transient with the results, the result that Site
  Health shows and keeps

### S13 WordPress files: comparison, showing, and deleting files

- paths: `includes/core-files.php`, `includes/core-files-page.php`,
  `includes/bootstrap.php`
- reached by: P4, on a network only with `manage_network_options`; Site Health,
  also by WP-Cron, reads the kept result
- input: the answer of `api.wordpress.org`; the IDs of the selected files, the
  ID of the file to show, the box that confirms a deletion; names and contents
  of files in the WordPress folder, which P6 or an intruder can have written
- invariants:
  - I41 The official list comes over HTTPS alone, with the certificate checked
    and no redirect followed, and the request holds only the version and the
    language. A path with `..` or in `wp-content` is dropped, and the list
    decides only what is compared. Without a complete list nothing is checked.
    Enforced: `es_optimizer_core_fetch_list`, `es_optimizer_core_read_list`.
  - I42 Only a file that is not on the official list can be deleted, never one
    of WordPress, nor `wp-config.php`. In `wp-content`, only an `index.php`
    with code there or directly in one of its folders is offered. I30 to I32
    apply to these folders too, except that a linked folder is entered where
    WordPress has one.
    Enforced: `es_optimizer_core_judge_unknown`,
    `es_optimizer_core_scan_index_files`, `es_optimizer_core_get_deletable`,
    `es_optimizer_core_delete`.
  - I43 A site that forbids changes to its files (`DISALLOW_FILE_MODS`) refuses
    the deletion. Enforced: `es_optimizer_core_may_delete`,
    `es_optimizer_core_before_delete`.
  - I44 The contents of a file whose name holds `wp-config` are not shown.
    Enforced: `es_optimizer_core_holds_password`,
    `es_optimizer_core_render_tab`.
  - I45 The check runs `wp-admin/includes/update-core.php`, for WordPress's own
    list of old files, only when that file is the official one. Enforced:
    `es_optimizer_core_is_old`.
  - I46 The page is offered, and a request is accepted, only for
    `manage_options`, on a network for `manage_network_options`. Enforced:
    `es_optimizer_uploads_available`, `es_optimizer_core_process_request`.
  - I47 The plugin itself downloads and replaces no file of WordPress. Its
    button posts to WordPress's Updates screen, which checks the right to
    update and the nonce. Enforced: `es_optimizer_core_render_repair`.
- sinks: `wp_delete_file`, `file_get_contents` of listed files, `require_once`
  of one WordPress file, HTML of the tab, the file name in a link to a Google
  search, the network option with the result

### S14 Who controls this site: the list of accounts

- paths: `includes/access.php`, `includes/access-page.php`
- reached by: P4 with `list_users`, on a network only with
  `manage_network_users`
- input: the stored roles and rights of all accounts; usernames and emails,
  which P1 and P2 choose; names of application passwords; names of roles, which
  P6 can write; the page number in the address
- invariants:
  - I48 The page is offered only for `manage_options` together with
    `list_users`, on a network with `manage_network_users`. Enforced:
    `es_optimizer_access_available`, `includes/admin.php`
    `es_optimizer_get_settings_pages`.
  - I49 The accounts are found by a query of the plugin's own, not by
    WordPress's user queries, which can be filtered. The query finds every
    stored text that names one of the rights or a role that has one, and every
    text with a backslash, in which PHP can read names that are written in
    codes. Enforced: `es_optimizer_access_find_ids`.
  - I50 The page writes nothing. Enforced: `es_optimizer_access_get_app_passwords`
    reads the stored entries itself, because WordPress's own function can
    complete and save them.
  - I51 Of an application password only its name, creation, last use, and last
    address leave the function that reads it, and they are printed only for
    accounts whose application passwords WordPress lets the user list. Enforced:
    `es_optimizer_access_get_app_passwords`, `es_optimizer_access_render_passwords`.
- sinks: HTML of the tab, links to WordPress's user screens

### S15 Account privacy: usernames, author pages, XML-RPC, application passwords

- paths: `includes/privacy.php`
- reached by: P1, P2
- input: the address of a request, REST routes, the login and lost-password
  forms of WordPress and WooCommerce, Basic authentication, requests to
  `xmlrpc.php`; the saved options decide what each hook does
- invariants:
  - I52 The hooks are registered when the plugin loads, last in their order, and
    read their option each time, so a user who is looked up early is covered.
    Enforced: `es_optimizer_privacy_init`.
  - I53 The REST routes below `/wp/v2/users` are refused before the user is
    looked up, except for the account itself and for users with `edit_posts` or
    `list_users`. Enforced: `es_optimizer_privacy_filter_rest_users`.
  - I54 Only errors that depend on whether an account exists are replaced, always
    by another error. A user or any other error passes unchanged. Enforced:
    `es_optimizer_privacy_filter_login_error`,
    `es_optimizer_privacy_answer_lost_password`,
    `es_optimizer_privacy_answer_shop_lost_password`.
  - I55 The address after the lost-password form comes from the request, as in
    WordPress, and is only used with `wp_safe_redirect`. Enforced:
    `es_optimizer_privacy_answer_lost_password`.
  - I56 A request to `xmlrpc.php` ends before WordPress creates the server, so no
    method runs. Enforced: `es_optimizer_privacy_refuse_xmlrpc`.
- sinks: redirects, REST errors, the login form, page headers, embed data

### S16 Overview: the results of the other tools

- paths: `includes/overview.php`
- reached by: P4
- input: the kept results of S4 to S7, S11 to S13, and S19 to S22; the size of the
  autoloaded options; the versions of the server's software; names of post
  types, which P6 can write
- invariants:
  - I57 A tool is asked only when its page is offered to this user on this site,
    so the rules of its page count here too. Enforced:
    `es_optimizer_overview_get_findings`, with the pages from
    `includes/admin.php` `es_optimizer_get_settings_pages`.
  - I58 The page starts no scan, writes nothing, and has no form. It shows
    numbers, names of tools, software, and post types, and no file, plugin, or
    account.
    Enforced: `includes/overview.php`, whose functions call only functions that
    read.
- sinks: HTML of the tab

### S17 Export and import of the settings

- paths: `includes/transfer.php`, `includes/transfer-page.php`,
  `includes/class-es-optimizer-settings-command.php`
- reached by: P4; P5 through WP-CLI; P1 to P3 by forged requests. The file can
  come from anyone who gives it to P4
- input: the uploaded file, and the settings that the confirmation carries back
- invariants:
  - I59 Only names from the plugin's own lists are saved, a checkbox only as true
    or false, and a domain only after the checks of its form. Enforced:
    `es_optimizer_transfer_read`, `es_optimizer_transfer_read_value`.
  - I60 Uploading a file saves nothing. The confirmation is a request of its own,
    with capability and nonce, and its settings are checked again. Enforced:
    `es_optimizer_transfer_process_request`.
  - I61 The file is read where PHP has put it, up to a fixed size, and never
    copied or kept. Enforced: `es_optimizer_transfer_uploaded_text`.
  - I62 The export is built from the settings alone, with the domains that pass
    their checks now. Enforced: `es_optimizer_transfer_settings`.
  - I63 The mail domains of the Users tab are read and saved only for a user who
    may open that tab. Enforced: `es_optimizer_transfer_with_mail`.
- sinks: the options `es_optimizer_options` and `es_optimizer_users_allowed`; HTML
  of the tab; the JSON download

### S18 Columns on WordPress's list of users

- paths: `includes/user-columns.php`
- reached by: P4, and P3 with `list_users`, who open the list
- input: the column and the direction of the sorting in the address; the
  registration dates; the orders of WooCommerce; the names of order statuses,
  which P6 can add
- invariants:
  - I64 The number of orders, and the sorting by it, exist only for a user with
    `edit_shop_orders`. Everybody who may open the list can see the registration
    dates when that setting is on. Enforced: `es_optimizer_get_user_columns`,
    which the columns, the headings, and the sorting all ask.
  - I65 Of the address only a known column and one of two directions reach the
    query, whose text is fixed; names of statuses, tables, and IDs are values of
    `$wpdb->prepare`. Enforced: `es_optimizer_filter_user_list_args`,
    `es_optimizer_order_users_by_orders`, `es_optimizer_get_user_orders_query`.
  - I66 Nothing is written or kept. Enforced: `includes/user-columns.php`, whose
    functions call only functions that read.
- sinks: the query of the list, HTML of its cells, links to WooCommerce's list of
  orders

### S19 Software support: closed and abandoned plugins

- paths: `includes/plugin-support.php`, `includes/plugin-support-page.php`,
  `includes/support-page.php`, `includes/bootstrap.php`
- reached by: P4 with the rights of I36; P1 to P3 by forged requests; Site
  Health, also by WP-Cron, reads the kept result
- input: the answer of `api.wordpress.org`; folders, names, versions, and update
  addresses of the installed plugins, which P6 writes; the kept result
- invariants:
  - I67 The request is made only when an administrator presses the button, with
    the capabilities of I36 and the nonce. Opening a page and the test of Site
    Health read the kept result. Enforced: `es_optimizer_support_process_request`,
    `es_optimizer_plugins_get_result`.
  - I68 The request goes over HTTPS alone, with the certificate checked and no
    redirect followed. It holds only folder names, of letters, digits, and
    hyphens, and a user agent without the address of the site. A plugin whose
    updates come from another server is left out. Enforced:
    `es_optimizer_plugins_ask`, `es_optimizer_plugins_slug`.
  - I69 Without an answer for every plugin, nothing is saved and the last result
    stays. A plugin that was added or updated after the check is named as not
    checked, and a closed one stays closed. Enforced: `es_optimizer_plugins_ask`,
    `es_optimizer_plugins_check`, `es_optimizer_plugins_get_result`.
  - I70 A different name in the directory lowers the weight of a closed plugin,
    and the list shows that name, but it hides no plugin. Enforced:
    `es_optimizer_plugins_status`, `es_optimizer_plugins_describe`.
  - I71 The answer and the plugin headers are data: they are reduced to text when
    they are read and printed as escaped text, and a link to WordPress.org is
    made from the checked folder name alone. Enforced:
    `es_optimizer_plugins_judge`, `es_optimizer_plugins_installed`,
    `es_optimizer_plugins_render_row`.
- sinks: the address of the request, the site transient with the result, HTML of
  the tab and of Site Health, the plugin name in a link to a Google search

### S20 Exposed files: finding, asking for, and deleting private files

- paths: `includes/exposed-files.php`, `includes/exposed-files-page.php`,
  `includes/bootstrap.php`
- reached by: P4, on a network only with `manage_network_options`; P1 to P3 by
  forged requests; Site Health, also by WP-Cron, reads the kept result
- input: names and contents of files in the main folder of the site, the folder
  of WordPress, and `wp-content`, which P6 or an intruder can have written; the
  path in `WP_DEBUG_LOG`; the answers of the site to its own requests; the IDs
  of the selected files, and the box that confirms a deletion
- invariants:
  - I72 The page is offered, and a request is accepted, only for
    `manage_options`, on a network for `manage_network_options`. The requests to
    the site are made only when an administrator presses the button. Enforced:
    `es_optimizer_uploads_available`, `es_optimizer_exposed_process_request`.
  - I73 Only files that are on the disk are asked for, at an address made of this
    site's own address and the encoded path. The request has no cookies and no
    login, reads 8 KB, and follows no redirect to another site. Because it
    carries nothing secret, it does not insist on a valid certificate. Enforced:
    `es_optimizer_exposed_look`, `es_optimizer_exposed_place`,
    `es_optimizer_exposed_ask`, `es_optimizer_autoload_request_page`.
  - I74 What a file or an answer contains is only compared. The kept result has
    the path, the kind, the size, and the times of a file. Enforced:
    `es_optimizer_exposed_test`, `es_optimizer_uploads_add_found`.
  - I75 A file is named as not public only after an answer that says so, and only
    when the site also gave away a file that everybody may load. Everything else
    is named as not tested. Enforced: `es_optimizer_exposed_site_answers`,
    `es_optimizer_exposed_test`.
  - I76 Only a listed file can be deleted, by its ID, while it is unchanged (I30
    to I32), never a `.git` or `.svn` folder or a file in one, and not on a site
    that forbids changes to its files (I43). Enforced:
    `es_optimizer_exposed_get_deletable`, `es_optimizer_exposed_before_delete`,
    `es_optimizer_exposed_delete`.
  - I77 Site Health and the Overview get numbers, no names. Enforced:
    `es_optimizer_exposed_test_files`, `es_optimizer_overview_find_exposed`.
- sinks: `wp_delete_file`, HTTP requests to the site itself, HTML of the tab, a
  link to each address, the file name in a link to a Google search, the network
  option with the result

### S21 Shortcodes & Blocks: what removed plugins left in the content

- paths: `includes/content.php`, `includes/content-code.php`,
  `includes/content-page.php`, `includes/bootstrap.php`
- reached by: P4, on a network the administrator of each site for that site; P1
  to P3 by forged requests
- input: the contents, excerpts, and titles of posts of all kinds, and the text of
  widgets, which P3 and P6 write; the code of the installed plugins and themes;
  the answers of the site to its own requests; the ID of a name in the address
- invariants:
  - I78 The check runs only when an administrator presses the button, with the
    capability and the nonce of I5, and never beside another search of the
    installed code (I7). Enforced: `es_optimizer_content_process_request`,
    `es_optimizer_content_scan`.
  - I79 The check reads content and code, and writes nothing but its own result,
    which does not load on every page. Enforced: `es_optimizer_content_save_scan`,
    the one function of these files that writes.
  - I80 Content is read in parts of a limited size, and a post over the limit is
    counted, not read. The result keeps a limited number of names, of places for
    each, and of letters of a sample. Enforced: `es_optimizer_content_read_posts`,
    `es_optimizer_content_split_first`, `es_optimizer_content_note`,
    `es_optimizer_content_shorten`.
  - I81 Only a published page without a password is asked for, at this site's own
    address, without cookies and without a login. No redirect is followed, a
    limited part of the answer is read, and only whether a name is in it is kept.
    Enforced: `es_optimizer_content_get_test_place`, `es_optimizer_content_ask`,
    `es_optimizer_content_is_seen`.
  - I82 Names, samples, and titles are printed as escaped text. The address has an
    ID that is only compared with the names of the kept result. A link to the
    editor is the one that WordPress gives to somebody who may edit the post.
    Enforced: `es_optimizer_content_render_tab`, `es_optimizer_content_render_row`,
    `es_optimizer_content_render_place`, `es_optimizer_content_describe_place`.
  - I83 The code of plugins and themes is read as text and never run. Enforced:
    `es_optimizer_content_search_code`.
- sinks: HTTP requests to the site itself, HTML of the tab, the name in a link to a
  Google search, the option with the result

### S22 Large Images: images that are larger than they should be

- paths: `includes/images.php`, `includes/images-page.php`,
  `includes/bootstrap.php`
- reached by: P4, on a network the administrator of each site for that site; P1
  to P3 by forged requests
- input: the entries of the Media Library with their titles, file names, and
  metadata, which P3 and P6 write; the size and the head of their files; the page
  number in the address
- invariants:
  - I84 The check runs only when an administrator presses the button, with the
    capability and the nonce of I5. Enforced: `es_optimizer_images_process_request`.
  - I85 The check changes no file and no entry. It writes nothing but its own
    result, which keeps a limited number of images and does not load on every
    page. Enforced: `es_optimizer_images_save_scan`, the one function of these files
    that writes, and `es_optimizer_images_note_all`.
  - I86 A file is measured or opened only below the uploads folder on this server.
    A name with an address, a full path, or a step to a parent folder is not
    used. Of a file, only its size and its dimensions are kept. Enforced:
    `es_optimizer_images_locate`, `es_optimizer_images_read_file`.
  - I87 Titles and file names are printed as escaped text. A preview is a small
    version that WordPress has made, never the listed file. A link to an editor is
    the one that WordPress gives to somebody who may edit the entry. Enforced:
    `es_optimizer_images_render_row`, `es_optimizer_images_render_links`,
    `es_optimizer_images_render_parent`.
- sinks: HTML of the tab, the option with the result

### S23 History: what was done with the plugin

- paths: `includes/history.php`, `includes/history-page.php`,
  `includes/history-privacy.php`, and each tool that changes something
- reached by: P4, on a network the administrator of each site for that site; the
  tools for personal data by the accounts that may use them on WordPress's own
  screens
- input: names of options, meta keys, files, coupons, and deleted accounts, which P1
  to P3 and P6 can choose; the IDs of accounts; the page number in the address; the
  email address in a request for personal data
- invariants:
  - I88 An entry has names, numbers, a time, and the ID of whoever did it, and no
    contents. At most 25 names of at most 100 characters, 500 entries, and a year are
    kept, in an option that does not load on every page. Enforced:
    `es_optimizer_history_add`, `es_optimizer_history_save`,
    `es_optimizer_history_get`.
  - I89 Every function that deletes, blocks, or switches something adds its entry
    itself, so an entry does not depend on the page, the command, or the scheduled
    check that has called it. Enforced: the functions that call
    `es_optimizer_history_add`; the unit tests of each tool check its entry.
  - I90 The page only reads, and has no form. Names are printed as escaped text. On a
    network, only network administrators see the names of files. Names of other
    accounts are for those who may see the list of users. Enforced:
    `es_optimizer_history_render_tab`, `es_optimizer_history_may_see_names`,
    `es_optimizer_history_name_user`.
  - I91 A person gets what they did and what was done to their account, without the
    names of others. An erasure takes the person out and keeps the entry. Enforced:
    `es_optimizer_history_export_person`, `es_optimizer_history_erase_person`.
- sinks: HTML of the tab, the option with the entries, WordPress's export file of
  personal data

### S24 Emails to the administrator

- paths: `includes/admin-emails.php`
- reached by: P1 and P2, who register or set a new password; WordPress's own
  automatic updates
- input: what WordPress and WooCommerce pass to their filters: whether to send the
  email, the kind of email, and the result of each update; the saved options decide
  what each hook does
- invariants:
  - I92 An email about updates is stopped only when every update in it has the
    result `true`, and for WordPress itself only when its kind is `success`.
    Anything else, also a result of an unknown kind, leaves it as it was. Enforced:
    `es_optimizer_emails_filter_updates`, `es_optimizer_emails_filter_core_update`.
  - I93 The hooks change only whether an email to the administrator is sent. They
    never switch one on that other code has stopped, and never touch an email to a
    user. Enforced: `es_optimizer_emails_init`.
- sinks: none of its own; WordPress and WooCommerce send the emails

### S25 Turned-off comments

- paths: `includes/comments.php`, `includes/comments-template.php`
- reached by: P1 and P2, who open pages and feeds, send the comment form, and call
  the REST API and XML-RPC; P3 and P4 in the admin area
- input: the ID of a post or a comment, and the arguments of a list in the REST API;
  the saved options decide what each hook does
- invariants:
  - I94 Nothing is written. No comment, post, or option changes, and no post type
    loses its support for comments, because WordPress would then save each edited
    post as closed. Enforced: no function of the file writes; the browser test saves
    a post in both ways.
  - I95 P1 and P2 cannot add a comment, pingback, or trackback, and do not get one
    from a page, a feed, or the REST API. Enforced:
    `es_optimizer_comments_filter_open`, `es_optimizer_comments_filter_number`,
    `es_optimizer_comments_refuse_feed`, `es_optimizer_comments_filter_rest_list`,
    `es_optimizer_comments_filter_rest_item`.
  - I96 The comments of products and of messages of Sensei LMS, and the notes of the
    block editor, are left to the checks of WordPress and these plugins. The hooks
    never open a post that is closed. Enforced: `es_optimizer_comments_are_off_on`,
    `ES_SITE_OPTIMIZER_COMMENT_POST_TYPES`, `ES_SITE_OPTIMIZER_NOTE_TYPES`.
- sinks: none of its own, except a fixed text in the answer to a feed

### S26 Missing Files: entries whose file is not on the server

- paths: `includes/missing-files.php`, `includes/missing-files-page.php`, and the
  functions of `includes/images.php` and `includes/images-page.php` that read and
  print entries
- reached by: P4, on a network the administrator of each site for that site; P1
  to P3 by forged requests
- input: the entries of the Media Library with their titles, file names, and
  metadata, which P3 and P6 write; the path and the address that P6 gives for an
  entry; the name of the list and the page number in the address
- invariants:
  - I97 The check runs only when an administrator presses the button, with the
    capability and the nonce of I5. Enforced:
    `es_optimizer_missing_process_request`.
  - I98 The check changes no file and no entry. It writes nothing but its own
    result, which keeps a limited number of entries and does not load on every page.
    Enforced: `es_optimizer_missing_scan`, the one function of these files that
    writes, and `es_optimizer_missing_note`.
  - I99 No file is opened; the check only asks whether it is there. A name with an
    address, a full path, or a step to a parent folder is not used. Only a path that
    WordPress or P6 gives for the whole entry can be outside the uploads folder.
    Enforced: `es_optimizer_images_locate`, `es_optimizer_missing_find`.
  - I100 An entry whose path or address is on another server is not listed as
    missing. When at least half of the files are missing, the page says that the
    folder is the problem and that the entries must stay. Enforced:
    `es_optimizer_missing_find`, `es_optimizer_missing_is_folder_gone`.
  - I101 Titles and file names are printed as escaped text, and a place only below
    WordPress's folder or the uploads folder. Enforced:
    `es_optimizer_missing_render_row`, `es_optimizer_missing_get_place`.
- sinks: HTML of the tab, the option with the result

## Global invariants

- G1 Every admin output escapes for its context (`esc_html`, `esc_attr`,
  `esc_url`; `esc_textarea` for option names and meta keys, whose entities
  must stay as they are). Enforced: each `*-page.php` render function.
- G2 Database queries with variable parts use `$wpdb->prepare`. Enforced:
  `includes/coupons.php` `es_optimizer_coupons_where`, `includes/users.php`,
  `includes/postmeta.php`, `includes/autoload.php`,
  `includes/autoload-leftovers.php`, `includes/postmeta-leftovers.php`,
  `includes/uploads-page.php`, `includes/access.php`,
  `includes/user-columns.php`, `includes/content.php`, `includes/images.php`.
