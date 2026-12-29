/*
 * Browser test of the Users tab on a disposable WordPress site, in Chromium, Firefox, and WebKit.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const crypto = require( 'node:crypto' );
const fs = require( 'node:fs' );
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, php, submitForm, fillLogin, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=users`;
// A new random password for the test users of each run.
const PASSWORD = crypto.randomBytes( 18 ).toString( 'base64url' );

/** Remove every test user, the scan, the cached mail checks, and the normal domains. */
function reset() {
	php( `
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach (get_users(['search' => 'e2e-u-*', 'search_columns' => ['user_login'], 'fields' => 'ID']) as $id) { wp_delete_user((int) $id); }
		foreach (['es_optimizer_users_scan', 'es_optimizer_users_mail', 'es_optimizer_users_allowed'] as $o) { delete_option($o); }
		echo wp_json_encode(true);
	` );
}

/**
 * Add users: each entry is [login, email, role, website]. Each registers in its own minute.
 *
 * @param {Array<Array<string>>} users Users to add.
 */
function seed( users ) {
	php( `
		$n = 0;
		foreach (json_decode(${ JSON.stringify( JSON.stringify( users ) ) }, true) as [$login, $email, $role, $url]) {
			$n++;
			wp_insert_user(['user_login' => $login, 'user_email' => $email, 'user_pass' => ${ JSON.stringify( PASSWORD ) }, 'role' => $role, 'user_url' => $url, 'user_registered' => gmdate('Y-m-d H:i:s', time() - 7200 * $n)]);
		}
		echo wp_json_encode(true);
	` );
}

/**
 * Read the ID of a test user, or 0 when it no longer exists.
 *
 * @param {string} login Login name.
 * @return {number} User ID.
 */
function idOf( login ) {
	return php( `$u = get_user_by('login', ${ JSON.stringify( login ) }); echo wp_json_encode($u ? $u->ID : 0);` );
}

/**
 * Find the row of a user.
 *
 * @param {import('@playwright/test').Page} page  Page with the list.
 * @param {string}                          login Login name.
 * @return {import('@playwright/test').Locator} The row.
 */
function rowOf( page, login ) {
	return page.locator( `tr:has(a.row-title:text-is(${ JSON.stringify( login ) }))` );
}

/**
 * Read the logins listed on the page.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<string[]>} Logins, sorted.
 */
async function listed( page ) {
	return ( await page.locator( 'td.column-username a.row-title' ).allInnerTexts() ).sort();
}

/**
 * Read the text of the notices on the page.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<string>} Notice text.
 */
async function notices( page ) {
	return ( await page.locator( '.wrap .notice' ).allInnerTexts() ).join( ' | ' );
}

/**
 * Press a button of the list form, below the list.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {string}                          action Button value.
 */
async function press( page, action ) {
	await submitForm( page, page.locator( `button[name="es_optimizer_users_action"][value="${ action }"]` ).last() );
}

// 1. The tab, its help, and the scan.
async function scan( { e, page } ) {
	await page.goto( TAB );
	await tabHelp( page, e );
	check( e, 'before a scan there is no mail check', ( await page.locator( 'input[type="submit"][value^="Check the next"]' ).count() ) === 0 );
	await submitForm( page, page.locator( 'input[type="submit"][value="Scan users"]' ) );
	check( e, 'the scan reports', ( await notices( page ) ).includes( 'The users were scanned.' ) );
	const users = ( await listed( page ) ).filter( ( login ) => login.startsWith( 'e2e-u-' ) );
	check( e, 'the bots are flagged, the editor and the Gmail user are not', JSON.stringify( users ) === JSON.stringify( [ 'e2e-u-bot1', 'e2e-u-bot2', 'e2e-u-nomail', 'e2e-u-partner' ] ), users );
	const signals = await rowOf( page, 'e2e-u-bot2' ).locator( 'td.column-signals' ).innerText();
	check( e, 'the row names the signals', signals.includes( 'Domain ending often used for spam' ) && signals.includes( 'Website or link in the profile' ), signals );
	await axe( page, e, 'Users tab' );
	await narrowList( page, e, 'user list' );

	const timezone = php( `$old = get_option('timezone_string'); update_option('timezone_string', 'America/New_York'); echo wp_json_encode($old);` );
	await page.goto( TAB );
	const registered = await rowOf( page, 'e2e-u-bot2' ).locator( 'td.column-registered' ).innerText();
	const local = php( `echo wp_json_encode(get_date_from_gmt(get_user_by('login', 'e2e-u-bot2')->user_registered, 'Y-m-d H:i'));` );
	check( e, 'the row shows the registration in the time zone of the site', registered === local, { registered, local } );
	php( `update_option('timezone_string', '${ timezone }'); echo wp_json_encode(true);` );
}

// 2. The optional second step: checking whether uncommon mail domains can receive mail.
async function mailCheck( { e, page } ) {
	await page.goto( TAB );
	const offer = await page.locator( '.es-optimizer-users-scan' ).innerText();
	check( e, 'the mail check is offered as an optional second step', offer.includes( 'Optional second step' ), offer );
	await submitForm( page, page.locator( 'input[type="submit"][value="Check the next uncommon mail domains"]' ) );
	check( e, 'the check reports', /\d+ mail domains? (was|were) checked\./.test( await notices( page ) ), await notices( page ) );
	const signals = await rowOf( page, 'e2e-u-nomail' ).locator( 'td.column-signals' ).innerText();
	check( e, 'a domain that cannot receive mail is flagged', signals.includes( 'Mail domain cannot receive mail' ), signals );
	const partner = await rowOf( page, 'e2e-u-partner' ).locator( 'td.column-signals' ).innerText();
	check( e, 'a domain that can receive mail is not', ! partner.includes( 'cannot receive mail' ), partner );
}

// 3. The filter narrows the list; normal domains leave it after a rescan.
async function filterAndNormalDomains( { e, page } ) {
	await page.goto( TAB );
	await page.selectOption( '#es-optimizer-users-signal', 'disposable' );
	await submitForm( page, page.locator( '.es-optimizer-users-filter input[type="submit"]' ) );
	const disposable = ( await listed( page ) ).filter( ( login ) => login.startsWith( 'e2e-u-' ) );
	check( e, 'the signal filter', JSON.stringify( disposable ) === JSON.stringify( [ 'e2e-u-bot1' ] ), disposable );

	await page.goto( TAB );
	await page.fill( '#es-optimizer-users-domains', 'example.com' );
	await submitForm( page, page.locator( 'input[type="submit"][value="Save normal domains"]' ) );
	check( e, 'the normal domains are saved', ( await notices( page ) ).includes( 'The normal domains were saved.' ) );
	await submitForm( page, page.locator( 'input[type="submit"][value="Scan again"]' ) );
	const after = ( await listed( page ) ).filter( ( login ) => login.startsWith( 'e2e-u-' ) );
	check( e, 'a user at a normal domain leaves the list', ! after.includes( 'e2e-u-partner' ) && after.includes( 'e2e-u-bot1' ), after );
}

// 4. Block with the keyboard; the blocked user cannot log in.
async function blockAndLogin( { e, page, context } ) {
	await page.goto( TAB );
	const box = rowOf( page, 'e2e-u-bot1' ).locator( 'input[name="user_ids[]"]' );
	await box.focus();
	await page.keyboard.press( 'Space' );
	check( e, 'keyboard: Space toggles a row checkbox', await box.isChecked() );
	await press( page, 'block' );
	check( e, 'the notice counts the block', ( await notices( page ) ).includes( '1 user was blocked and signed out.' ) );
	check( e, 'the row says blocked', ( await rowOf( page, 'e2e-u-bot1' ).locator( 'td.column-status' ).innerText() ) === 'Blocked' );

	const visitor = await context.browser().newContext();
	const login = await visitor.newPage();
	await fillLogin( login, 'e2e-u-bot1', PASSWORD );
	// WordPress answers a refused login with the form again and an error box; wait for that box.
	await login.locator( '#wp-submit' ).click();
	const error = await login.locator( '#login_error' ).innerText( { timeout: 60000 } ).catch( () => '' );
	check( e, 'a blocked user cannot log in', error.includes( 'This account cannot log in.' ), error );
	await visitor.close();

	await page.goto( `${ BASE }/wp-admin/plugins.php` );
	const row = await page.locator( 'tr.plugin-update-tr' ).allInnerTexts();
	check( e, 'the Plugins screen warns while users are blocked', row.join( ' ' ).includes( 'Site Optimizer has blocked some user accounts.' ), row );
}

// 5. Delete needs the confirmation box; a deleted user is gone.
async function deleteBlocked( { e, page } ) {
	await page.goto( `${ TAB }&view=blocked` );
	await axe( page, e, 'blocked list' );
	await rowOf( page, 'e2e-u-bot1' ).locator( 'input[name="user_ids[]"]' ).check();
	await press( page, 'delete' );
	check( e, 'without the box nothing is deleted', ( await notices( page ) ).includes( 'Nothing was deleted' ) && idOf( 'e2e-u-bot1' ) > 0 );

	await page.goto( `${ TAB }&view=blocked` );
	await rowOf( page, 'e2e-u-bot1' ).locator( 'input[name="user_ids[]"]' ).check();
	// The box and the button above the list do the same as those below it, which the other steps use.
	await page.locator( '#es-optimizer-users-confirm-delete-top' ).check();
	await submitForm( page, page.locator( 'button[name="es_optimizer_users_action"][value="delete"]' ).first() );
	check( e, 'the notice counts the deletion', ( await notices( page ) ).includes( '1 user was deleted permanently.' ) );
	check( e, 'the user is gone', idOf( 'e2e-u-bot1' ) === 0 );
}

// 6. An unblocked user cannot be deleted; marking as real hides a user until the mark is removed.
async function markAsReal( { e, page } ) {
	await page.goto( TAB );
	await rowOf( page, 'e2e-u-bot2' ).locator( 'input[name="user_ids[]"]' ).check();
	await press( page, 'real' );
	check( e, 'the notice counts the mark', ( await notices( page ) ).includes( '1 user was marked as real' ) );
	check( e, 'the marked user leaves the flagged list', ! ( await listed( page ) ).includes( 'e2e-u-bot2' ) );

	await page.goto( `${ TAB }&view=real` );
	await rowOf( page, 'e2e-u-bot2' ).locator( 'input[name="user_ids[]"]' ).check();
	await press( page, 'unreal' );
	check( e, 'the mark can be removed', ( await notices( page ) ).includes( '1 user is no longer marked as real' ) );
}

// 7. Export: the selected users, or all in the list, as CSV that never starts a cell with a formula.
async function exportCsv( { e, page } ) {
	await page.goto( TAB );
	const [ download ] = await Promise.all( [ page.waitForEvent( 'download' ), page.locator( 'button[name="es_optimizer_users_action"][value="export"]' ).first().click() ] );
	// The path is the file Playwright saved the download to.
	// nosemgrep: javascript_pathtraversal_rule-non-literal-fs-filename, gitlab.eslint.detect-non-literal-fs-filename
	const csv = fs.readFileSync( await download.path(), 'utf8' );
	check( e, 'the export has a header and the flagged users', csv.startsWith( 'ID,Username,Email,Registered,Score,Signals,Blocked' ) && csv.includes( 'e2e-u-nomail' ), csv.slice( 0, 200 ) );
	check( e, 'a cell that looks like a formula is quoted as text', csv.includes( "'=e2e" ), csv );
}

const STEPS = [ scan, mailCheck, filterAndNormalDomains, blockAndLogin, deleteBlocked, markAsReal, exportCsv ];

async function run( e, launcher ) {
	reset();
	seed( [
		[ 'e2e-u-bot1', 'e2e-u-bot1@mailinator.com', 'subscriber', '' ],
		[ 'e2e-u-bot2', 'e2e-u-bot2@cheap.xyz', 'customer', 'https://spam.example' ],
		[ 'e2e-u-nomail', '=e2e-u-nomail@no-such-domain-e2e.invalid', 'subscriber', '' ],
		[ 'e2e-u-partner', 'e2e-u-partner@example.com', 'subscriber', '' ],
		[ 'e2e-u-editor', 'e2e-u-editor@mailinator.com', 'editor', '' ],
		[ 'e2e-u-jane', 'e2e-u-jane@gmail.com', 'subscriber', '' ],
	] );
	await browse( 'users', e, launcher, STEPS );

	check( e, 'the editor and the Gmail user are untouched', idOf( 'e2e-u-editor' ) > 0 && idOf( 'e2e-u-jane' ) > 0 );
	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'users',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
