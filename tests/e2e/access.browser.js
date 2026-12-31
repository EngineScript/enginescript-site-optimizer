/*
 * Browser test of the page Who Controls This Site on a disposable WordPress site, in Chromium, Firefox, and
 * WebKit. It adds accounts, one of which a small must-use plugin hides from WordPress's own user queries.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const crypto = require( 'node:crypto' );
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, php, submitForm, fillLogin, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=access`;
const LONG = 'es-e2e-bartholomew.fitzgerald-of-the-northwind-holdings-team';
const PASSWORD = crypto.randomBytes( 18 ).toString( 'base64url' );
const HIDER = "WPMU_PLUGIN_DIR . '/es-e2e-hide-account.php'";

/** Remove the accounts, the role, and the plugin of the last run. */
function reset() {
	php( `
		if (is_file(${ HIDER })) { unlink(${ HIDER }); }
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ($GLOBALS['wpdb']->get_col("SELECT ID FROM {$GLOBALS['wpdb']->users} WHERE user_login LIKE 'es-e2e-%'") as $id) { wp_delete_user((int) $id); }
		remove_role('es_e2e_settings');
		echo wp_json_encode(true);
	` );
}

/**
 * Add the accounts.
 *
 * @return {unknown} True when the site is prepared.
 */
function plant() {
	return php( `
		// WooCommerce keeps accounts that cannot write posts out of the admin area.
		add_role('es_e2e_settings', 'Settings helper', ['read' => true, 'edit_posts' => true, 'manage_options' => true]);
		$accounts = ['es-e2e-ghost' => 'administrator', 'es-e2e-alone' => 'subscriber', 'es-e2e-editor' => 'editor', 'es-e2e-shop' => 'shop_manager', 'es-e2e-settings' => 'es_e2e_settings', '${ LONG }' => 'administrator'];
		$day = 1;
		$ids = [];
		foreach ($accounts as $login => $role) {
			$ids[$login] = wp_insert_user(['user_login' => $login, 'user_pass' => '${ PASSWORD }', 'user_email' => $login . '@example.invalid', 'role' => $role, 'user_registered' => '2030-01-0' . $day++ . ' 10:00:00']);
		}
		(new WP_User($ids['es-e2e-alone']))->add_cap('install_plugins');
		[, $used] = WP_Application_Passwords::create_new_application_password($ids['es-e2e-alone'], ['name' => 'Phone of Zoë & <b>co</b>']);
		$_SERVER['REMOTE_ADDR'] = '192.0.2.7';
		WP_Application_Passwords::record_application_password_usage($ids['es-e2e-alone'], $used['uuid']);
		WP_Application_Passwords::create_new_application_password($ids['es-e2e-alone'], ['name' => 'Never used']);
		file_put_contents(${ HIDER }, "<?php\\nadd_action('pre_user_query', static function (\\$query) { \\$query->query_where .= \\" AND {\\$GLOBALS['wpdb']->users}.user_login != 'es-e2e-ghost'\\"; });\\n");
		echo wp_json_encode([] === array_filter($ids, 'is_wp_error') && is_file(${ HIDER }));
	` );
}

/**
 * Get a checksum of what is stored about the accounts, and of the plugin's own options.
 *
 * @return {unknown} Checksum.
 */
function stored() {
	return php( `
		global $wpdb;
		$rows = $wpdb->get_results("SELECT umeta_id, user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key NOT IN ('session_tokens', 'wc_last_active') ORDER BY umeta_id", ARRAY_A);
		$users = $wpdb->get_results("SELECT * FROM {$wpdb->users} ORDER BY ID", ARRAY_A);
		$options = $wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '%es\\_optimizer%' ORDER BY option_name", ARRAY_A);
		echo wp_json_encode(md5(serialize([$rows, $users, $options])));
	` );
}

/**
 * Find the row of an account.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {string}                          login Login name.
 * @return {import('@playwright/test').Locator} The row.
 */
function rowOf( page, login ) {
	return page.locator( '.wp-list-table tbody tr' ).filter( { has: page.getByRole( 'link', { name: login, exact: true } ) } );
}

/**
 * Read a cell of an account.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {string}                          login  Login name.
 * @param {string}                          column Column ID.
 * @return {Promise<string>} Its text.
 */
function cell( page, login, column ) {
	return rowOf( page, login ).locator( `td.column-${ column }` ).innerText();
}

// 1. The page is on the Security tab, and lists the accounts that can change the site, and no others.
async function list( { e, page } ) {
	await page.goto( `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings` );
	await page.locator( 'a.nav-tab', { hasText: 'Security' } ).click();
	await page.locator( 'nav[aria-label="Tools on this tab"] a', { hasText: 'Who Controls This Site' } ).click();
	await page.locator( '#es-optimizer-list-title' ).waitFor();
	check( e, 'the second row of the Security tab opens the page', page.url().includes( 'tab=access' ) );
	await tabHelp( page, e );

	const logins = await page.locator( 'td.column-account a.row-title' ).allTextContents();
	check( e, 'these accounts are listed, the newest first', JSON.stringify( logins ) === JSON.stringify( [ LONG, 'es-e2e-settings', 'es-e2e-alone', 'es-e2e-ghost', 'admin' ] ), logins );
	check( e, 'the page says how many', ( await page.locator( '#wpbody-content .wrap' ).innerText() ).includes( '5 accounts, the newest first.' ) );
	check( e, 'the page has no form', await page.locator( '#wpbody-content .wrap form' ).count() === 0 );
	await axe( page, e, 'Who Controls This Site' );
	await narrowList( page, e, 'accounts' );
}

// 2. Each account shows what it can do, and what is unusual about it.
async function rows( { e, page } ) {
	await page.goto( TAB );
	const admin = [ await cell( page, 'admin', 'account' ), await cell( page, 'admin', 'powers' ), await cell( page, 'admin', 'role' ), await cell( page, 'admin', 'passwords' ) ];
	check( e, 'the administrator can do everything, and is you', /^admin \(you\)\s+admin@example\.invalid\s*$/.test( admin[ 0 ] ) && admin.slice( 1 ).join( '|' ) === 'Everything|Administrator|–', admin );
	const alone = [ await cell( page, 'es-e2e-alone', 'account' ), await cell( page, 'es-e2e-alone', 'powers' ), await cell( page, 'es-e2e-alone', 'role' ), await cell( page, 'es-e2e-alone', 'registered' ) ];
	check( e, 'a subscriber with a right of its own is marked', alone[ 0 ].includes( 'It has rights of its own, beside its role.' ) && alone.slice( 1 ).join( '|' ) === 'Install, change, and delete code|Subscriber|2030-01-02 10:00', alone );
	const helper = [ await cell( page, 'es-e2e-settings', 'account' ), await cell( page, 'es-e2e-settings', 'powers' ), await cell( page, 'es-e2e-settings', 'role' ) ];
	check( e, 'an account with a role of this site shows what it can do', ! helper[ 0 ].includes( 'rights' ) && helper.slice( 1 ).join( '|' ) === 'Change the settings|Settings helper', helper );
}

// 3. An account that something hides from WordPress's Users screen is listed, and marked.
async function hidden( { e, page } ) {
	await page.goto( `${ BASE }/wp-admin/users.php?s=es-e2e-` );
	const shown = await page.locator( '.wp-list-table tbody .column-username' ).allInnerTexts();
	check( e, 'the Users screen does not show the hidden account', shown.some( ( text ) => text.includes( 'es-e2e-alone' ) ) && ! shown.some( ( text ) => text.includes( 'es-e2e-ghost' ) ), shown );
	await page.goto( TAB );
	check( e, 'this page shows and marks it', ( await cell( page, 'es-e2e-ghost', 'account' ) ).includes( 'Something hides this account from the Users screen.' ) );
	check( e, 'and marks no other', await page.locator( 'td.column-account', { hasText: 'Something hides' } ).count() === 1 );
}

// 4. The application passwords are shown with their use, and the links lead to WordPress's own screens.
async function passwords( { e, page } ) {
	const before = stored();
	await page.goto( TAB );
	const entries = await rowOf( page, 'es-e2e-alone' ).locator( 'td.column-passwords li' ).allInnerTexts();
	check(
		e,
		'each application password has its name, its creation, and its last use',
		entries.length === 2 &&
			/^Phone of Zoë & (?:<b>)?co(?:<\/b>)?\s+Created \d{4}-\d{2}-\d{2} \d{2}:\d{2}\. Last used \d{4}-\d{2}-\d{2} \d{2}:\d{2} from 192\.0\.2\.7\.$/.test( entries[ 0 ].trim() ) &&
			/^Never used\s+Created [^.]+\. Never used\.$/.test( entries[ 1 ].trim() ),
		entries,
	);
	const hashes = php( "echo wp_json_encode(array_column(get_user_meta(get_user_by('login', 'es-e2e-alone')->ID, '_application_passwords', true), 'password'));" );
	const html = await page.content();
	check( e, 'the page does not hold the passwords, not even encrypted', hashes.length === 2 && hashes.every( ( hash ) => hash.length > 20 && ! html.includes( hash ) ) );
	const after = stored();
	check( e, 'opening the page changes nothing that is stored', typeof before === 'string' && before === after, [ before, after ] );

	await rowOf( page, 'es-e2e-alone' ).locator( 'a.row-title' ).click();
	await page.locator( '#user_login' ).waitFor();
	check( e, "an account leads to WordPress's own screen", page.url().includes( 'user-edit.php' ) && await page.locator( '#user_login' ).inputValue() === 'es-e2e-alone', page.url() );
	await page.goto( TAB );
	await page.locator( '.es-optimizer-access-notes a' ).click();
	await page.waitForURL( /\/wp-admin\/users\.php$/ );
	check( e, 'the link below the list leads to the Users screen', await page.locator( '.wp-list-table.users' ).count() === 1 );
}

// 5. Who may change the settings but not see the accounts does not get the page.
async function rights( { e, page } ) {
	const context = await page.context().browser().newContext();
	const other = await context.newPage();
	await fillLogin( other, 'es-e2e-settings', PASSWORD );
	await submitForm( other, other.locator( '#wp-submit' ) );
	await other.goto( TAB );
	const text = await other.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'without the right to see the accounts, the address opens the first tab', text.includes( 'Site Optimizer Settings' ) && ! text.includes( 'Who Controls This Site' ) && ! text.includes( 'es-e2e-ghost' ), text.slice( 0, 300 ) );
	await context.close();
}

const STEPS = [ list, rows, hidden, passwords, rights ];

async function run( e, launcher ) {
	reset();
	const planted = plant();
	check( e, 'the site is prepared', planted === true, planted );
	await browse( 'access', e, launcher, STEPS );

	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'access',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
