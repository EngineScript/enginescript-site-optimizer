/*
 * Browser test of the settings that stop emails to the administrator, on a disposable WordPress site, in
 * Chromium, Firefox, and WebKit: which emails the site sends when an account is added and when a password is
 * reset, with the forms of WordPress and WooCommerce. The emails about updates are checked in the integration tests.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const crypto = require( 'node:crypto' );
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, php, submitForm, axe, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=services`;
const NAME = 'es-e2e-forgetful';
const ADDED = 'es-e2e-added';
const ADMIN = 'admin@example.invalid';
const OPTIONS = [ 'disable_new_user_emails', 'disable_reset_emails', 'disable_update_emails' ];
const HELPER = "WPMU_PLUGIN_DIR . '/es-e2e-emails.php'";

/** Remove the accounts, the helper plugin, its list of emails, and the settings. */
function reset() {
	php( `
		if (is_file(${ HELPER })) { unlink(${ HELPER }); }
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach (['${ NAME }', '${ ADDED }'] as $login) {
			$user = get_user_by('login', $login);
			if ($user) { wp_delete_user($user->ID); }
		}
		delete_option('es_optimizer_options');
		delete_option('es_e2e_emails');
		echo wp_json_encode(true);
	` );
}

/**
 * Add an account, and a small must-use plugin that notes who gets an email instead of sending it.
 *
 * @return {unknown} ID of the account.
 */
function plant() {
	return php( `
		wp_mkdir_p(WPMU_PLUGIN_DIR);
		file_put_contents(${ HELPER }, '<?php add_filter("pre_wp_mail", function ($sent, $mail) { update_option("es_e2e_emails", array_merge((array) get_option("es_e2e_emails", []), (array) $mail["to"])); return true; }, 10, 2);');
		echo wp_json_encode(wp_insert_user(['user_login' => '${ NAME }', 'user_pass' => wp_generate_password(24), 'user_email' => '${ NAME }@example.invalid', 'role' => 'customer']));
	` );
}

/**
 * Switch on the settings that are named, and the others off.
 *
 * @param {...string} names Option names.
 */
function choose( ...names ) {
	const values = OPTIONS.map( ( name ) => `'${ name }' => ${ names.includes( name ) ? 1 : 0 }` ).join( ', ' );
	php( `update_option('es_optimizer_options', [${ values }]); echo wp_json_encode(true);` );
}

/** Forget the emails that were noted. */
function forgetEmails() {
	php( "delete_option('es_e2e_emails'); echo wp_json_encode(true);" );
}

/**
 * Read who got an email since the last call.
 *
 * @return {string} Addresses, in order of the alphabet, with commas.
 */
function readEmails() {
	const sent = php( "$sent = get_option('es_e2e_emails', []); sort($sent); delete_option('es_e2e_emails'); echo wp_json_encode($sent);" );
	return Array.isArray( sent ) ? sent.join() : JSON.stringify( sent );
}

/**
 * Add an account on WordPress's own screen, with the email to the new user.
 *
 * @param {import('@playwright/test').Page} page Page of the administrator.
 * @return {Promise<string>} Who got an email.
 */
async function addAccount( page ) {
	php( `require_once ABSPATH . 'wp-admin/includes/user.php'; $user = get_user_by('login', '${ ADDED }'); echo wp_json_encode($user && wp_delete_user($user->ID));` );
	forgetEmails();
	await page.goto( `${ BASE }/wp-admin/user-new.php` );
	await page.locator( '#user_login' ).fill( ADDED );
	await page.locator( '#email' ).fill( `${ ADDED }@example.invalid` );
	await page.locator( '#send_user_notification' ).check();
	// WordPress fills in a password once the page has loaded, and refuses the form before that.
	await page.waitForFunction( () => document.querySelector( '#pass1' ).value !== '' );
	await submitForm( page, page.locator( '#createusersub' ) );
	return readEmails();
}

/**
 * Set a new password with the link from a lost-password email, as a visitor.
 *
 * @param {import('@playwright/test').Browser} browser Browser.
 * @param {boolean}                            shop    Whether to use WooCommerce's page instead of WordPress's.
 * @return {Promise<Object>} Who got an email, and what the page says at the end.
 */
async function setPassword( browser, shop ) {
	const link = php( `
		$user = get_user_by('login', '${ NAME }');
		$code = get_password_reset_key($user);
		echo wp_json_encode(${ shop ? "add_query_arg(['key' => $code, 'id' => $user->ID], wc_lostpassword_url())" : "add_query_arg(['action' => 'rp', 'key' => $code, 'login' => $user->user_login], wp_login_url())" });
	` );
	forgetEmails();
	const typed = crypto.randomBytes( 18 ).toString( 'base64url' );
	const context = await browser.newContext();
	try {
		const page = await context.newPage();
		await page.goto( link );
		for ( const field of shop ? [ '#password_1', '#password_2' ] : [ '#pass1' ] ) {
			await page.locator( field ).fill( typed );
		}
		await submitForm( page, page.locator( shop ? '.woocommerce-ResetPassword button[type="submit"]' : '#wp-submit' ) );
		const text = await page.locator( 'body' ).innerText();
		return { emails: readEmails(), done: /password has been reset/i.test( text ) };
	} finally {
		await context.close();
	}
}

// 1. The three boxes are on the Admin & Services tab, off at first, and say what still arrives.
async function form( { e, page } ) {
	php( "update_option('es_optimizer_options', ['heartbeat_control' => 1]); echo wp_json_encode(true);" );
	await page.goto( TAB );
	await page.locator( '#wpbody-content .wrap h2', { hasText: 'Emails to the Administrator' } ).waitFor();
	const boxes = OPTIONS.map( ( name ) => page.locator( `#es_optimizer_field_${ name }` ) );
	const ticked = await Promise.all( boxes.map( ( box ) => box.isChecked() ) );
	check( e, 'three settings, all off', ticked.join() === 'false,false,false', ticked );
	const text = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'the help says which emails stay', [ 'New users still get their own email.', 'WordPress still sends its emails about updates that failed.' ].every( ( part ) => text.includes( part ) ) );
	await axe( page, e, 'Admin & Services' );

	await boxes[ 1 ].check();
	await submitForm( page, page.locator( '#submit' ) );
	const stored = php( 'echo wp_json_encode(array_keys(array_filter(es_optimizer_get_options())));' );
	check( e, 'saved, and the other settings are as before', await boxes[ 1 ].isChecked() && stored.join() === 'heartbeat_control,disable_reset_emails', stored );
}

// 2. With the settings off, the administrator gets each of these emails: the later steps test something.
async function allOff( { e, page, context } ) {
	choose();
	const added = await addAccount( page );
	check( e, 'off: a new account sends an email to the administrator and one to the user', added === `${ ADMIN },${ ADDED }@example.invalid`, added );
	const plain = await setPassword( context.browser(), false );
	check( e, "off: a new password on WordPress's page sends an email to the administrator", plain.done && plain.emails === ADMIN, plain );
	const shop = await setPassword( context.browser(), true );
	check( e, "off: so does one on WooCommerce's page", shop.done && shop.emails === ADMIN, shop );
}

// 3. Each setting stops its own email, and the forms work as before.
async function eachOn( { e, page, context } ) {
	choose( 'disable_new_user_emails' );
	const added = await addAccount( page );
	check( e, 'new accounts: only the new user gets an email', added === `${ ADDED }@example.invalid`, added );
	const other = await setPassword( context.browser(), false );
	check( e, 'new accounts: the email about a new password is a setting of its own', other.done && other.emails === ADMIN, other );

	choose( 'disable_reset_emails' );
	const plain = await setPassword( context.browser(), false );
	check( e, "new passwords: WordPress's page sets the password without an email", plain.done && plain.emails === '', plain );
	const shop = await setPassword( context.browser(), true );
	check( e, "new passwords: so does WooCommerce's page", shop.done && shop.emails === '', shop );
	const still = await addAccount( page );
	check( e, 'new passwords: the emails about a new account are still sent', still === `${ ADMIN },${ ADDED }@example.invalid`, still );
}

const STEPS = [ form, allOff, eachOn ];

async function run( e, launcher ) {
	reset();
	const planted = plant();
	check( e, 'the site is prepared', Number.isInteger( planted ) && planted > 0, planted );
	await browse( 'emails', e, launcher, STEPS );
	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'emails',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
