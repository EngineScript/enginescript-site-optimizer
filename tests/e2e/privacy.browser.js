/*
 * Browser test of the Account Privacy settings on a disposable WordPress site, in Chromium, Firefox, and
 * WebKit: what a visitor without an account can find out, with each setting off and on.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const crypto = require( 'node:crypto' );
const { chromium, firefox, request, webkit } = require( '@playwright/test' );
const { BASE, check, php, submitForm, axe, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=privacy`;
const NAME = 'es-e2e-author';
const PASSWORD = crypto.randomBytes( 18 ).toString( 'base64url' );
const OPTIONS = [ 'hide_usernames', 'disable_author_pages', 'disable_xmlrpc', 'disable_app_passwords' ];
const HELPER = "WPMU_PLUGIN_DIR . '/es-e2e-privacy.php'";
const ONE_LOGIN_ERROR = 'Error: The username, the email address, or the password is not correct.';
const CONFIRMATION = 'If there is an account with this username or email address, it gets an email with a link to set a new password.';

/** Write the address rules anew, in a process of its own: a new permalink structure drops WooCommerce's rules until the next start. */
function flushRules() {
	php( 'flush_rewrite_rules(false); echo wp_json_encode(true);' );
}

/** Remove the account, its post, the helper plugin, and the settings, and put the permalinks back. */
function reset() {
	php( `
		if (is_file(${ HELPER })) { unlink(${ HELPER }); }
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$user = get_user_by('login', '${ NAME }');
		if ($user) { wp_delete_user($user->ID); }
		delete_option('es_optimizer_options');
		$old = get_option('es_e2e_permalinks');
		if (is_string($old)) {
			$GLOBALS['wp_rewrite']->set_permalink_structure($old);
			delete_option('es_e2e_permalinks');
		}
		echo wp_json_encode(true);
	` );
	flushRules();
}

/**
 * Add an account with a post, a comment, and an application password. A small must-use plugin says that every email
 * was sent, because the test server cannot send any, and offers application passwords, which WordPress does by
 * itself only on a site with HTTPS.
 *
 * @return {Object} ID, application password, and the addresses of the post and of the account area of the shop.
 */
function plant() {
	const planted = php( `
		wp_mkdir_p(WPMU_PLUGIN_DIR);
		file_put_contents(${ HELPER }, "<?php\\nadd_filter('pre_wp_mail', '__return_true');\\nadd_filter('wp_is_application_passwords_available', '__return_true');\\n");
		update_option('es_e2e_permalinks', (string) get_option('permalink_structure'));
		$GLOBALS['wp_rewrite']->set_permalink_structure('/%postname%/');
		$id = wp_insert_user(['user_login' => '${ NAME }', 'user_pass' => '${ PASSWORD }', 'user_email' => '${ NAME }@example.invalid', 'role' => 'author', 'display_name' => 'Erin Example']);
		$post = wp_insert_post(['post_title' => 'es-e2e-privacy', 'post_name' => 'es-e2e-privacy', 'post_content' => 'Text.', 'post_status' => 'publish', 'post_author' => $id, 'ping_status' => 'open', 'comment_status' => 'open']);
		wp_insert_comment(['comment_post_ID' => $post, 'comment_content' => 'A comment.', 'user_id' => $id, 'comment_author' => 'Erin Example', 'comment_author_email' => '${ NAME }@example.invalid', 'comment_approved' => 1]);
		[$secret] = WP_Application_Passwords::create_new_application_password($id, ['name' => 'Phone']);
		echo wp_json_encode(['id' => $id, 'secret' => $secret, 'post' => get_permalink($post), 'account' => wc_get_page_permalink('myaccount'), 'lost' => wc_lostpassword_url()]);
	` );
	flushRules();
	return planted;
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

/**
 * Open an address without following a redirect.
 *
 * @param {import('@playwright/test').APIRequestContext} visitor Visitor.
 * @param {string}                                       address Address.
 * @param {Object}                                       headers Request headers.
 * @return {Promise<import('@playwright/test').APIResponse>} Answer.
 */
function get( visitor, address, headers = {} ) {
	return visitor.get( address, { maxRedirects: 0, headers } );
}

/**
 * Build the header of a request with a name and a password.
 *
 * @param {string} name     Username.
 * @param {string} password Password.
 * @return {Object} Header.
 */
function basic( name, password ) {
	return { Authorization: `Basic ${ Buffer.from( `${ name }:${ password }` ).toString( 'base64' ) }` };
}

/**
 * Call an XML-RPC method.
 *
 * @param {import('@playwright/test').APIRequestContext} visitor Visitor.
 * @param {string}                                       method  Name of the method.
 * @param {...string}                                    values  Its parameters.
 * @return {Promise<import('@playwright/test').APIResponse>} Answer.
 */
function call( visitor, method, ...values ) {
	const params = values.map( ( value ) => [ '<param><value>', value, '</value></param>' ].join( '' ) );
	const data = [ '<?xml version="1.0"?><methodCall><methodName>', method, '</methodName><params>', ...params, '</params></methodCall>' ].join( '' );
	return visitor.post( `${ BASE }/xmlrpc.php`, { headers: { 'Content-Type': 'text/xml' }, data } );
}

/**
 * Collect what a visitor gets from the addresses that can show a username.
 *
 * @param {Object} planted What plant() returned.
 * @return {Promise<Object>} Answers by name.
 */
async function asVisitor( planted ) {
	const visitor = await request.newContext();
	try {
		const list = await get( visitor, `${ BASE }/?rest_route=/wp/v2/users&per_page=100` );
		const one = await get( visitor, `${ BASE }/?rest_route=/wp/v2/users/${ planted.id }` );
		const missing = await get( visitor, `${ BASE }/?rest_route=/wp/v2/users/99999999` );
		const number = await get( visitor, `${ BASE }/?author=${ planted.id }` );
		const authorPage = await get( visitor, `${ BASE }/author/${ NAME }/` );
		const authorFeed = await get( visitor, `${ BASE }/author/${ NAME }/feed/` );
		const sitemap = await get( visitor, `${ BASE }/wp-sitemap.xml` );
		const authorSitemap = await get( visitor, `${ BASE }/wp-sitemap-users-1.xml` );
		const embed = await get( visitor, `${ BASE }/?rest_route=/oembed/1.0/embed&url=${ encodeURIComponent( planted.post ) }` );
		const post = await get( visitor, planted.post );
		const html = await post.text();
		const me = await get( visitor, `${ BASE }/?rest_route=/wp/v2/users/me`, basic( NAME, planted.secret ) );
		const wrongSecret = await get( visitor, `${ BASE }/?rest_route=/wp/v2/users/me`, basic( NAME, 'wrong' ) );
		const wrongName = await get( visitor, `${ BASE }/?rest_route=/wp/v2/users/me`, basic( 'es-e2e-nobody', 'wrong' ) );
		const methods = await call( visitor, 'system.listMethods' );
		const login = await call( visitor, 'wp.getUsersBlogs', NAME, PASSWORD );
		return {
			list: [ list.status(), ( await list.text() ).includes( NAME ) ],
			one: [ one.status(), ( await one.text() ).includes( NAME ) ],
			missing: missing.status(),
			number: [ number.status(), number.headers().location || '' ],
			authorPage: authorPage.status(),
			authorFeed: authorFeed.status(),
			sitemap: [ sitemap.status(), ( await sitemap.text() ).includes( 'wp-sitemap-users-' ), authorSitemap.status() ],
			embed: await embed.json().then( ( data ) => [ data.author_name, data.author_url ] ),
			post: [ post.status(), html.includes( `comment-author-${ NAME }` ), html.includes( 'A comment.' ) ],
			pingback: [ post.headers()[ 'x-pingback' ] || '', html.includes( 'xmlrpc.php' ) ],
			me: me.status(),
			basic: [ wrongSecret.status(), await wrongSecret.text(), wrongName.status(), await wrongName.text() ],
			xmlrpc: [ methods.status(), ( await methods.text() ).includes( 'pingback.ping' ), login.status(), ( await login.text() ).includes( 'isAdmin' ) ],
		};
	} finally {
		await visitor.dispose();
	}
}

/**
 * Fill in a form as a visitor, and read where it leads.
 *
 * @param {import('@playwright/test').Browser} browser Browser.
 * @param {string}                             address Page with the form.
 * @param {Object}                             values  Value by selector.
 * @param {string}                             button  Selector of the button.
 * @param {string}                             answer  Selector of the answer.
 * @return {Promise<Object>} The address, the text of the answer, and what the first field holds then.
 */
async function sendForm( browser, address, values, button, answer ) {
	const context = await browser.newContext();
	try {
		const page = await context.newPage();
		await page.goto( address );
		// WordPress's login page moves the focus 200 ms after it loads; see fillLogin() in lib.js.
		await page.waitForTimeout( 400 );
		for ( const [ selector, value ] of Object.entries( values ) ) {
			await page.locator( selector ).fill( value );
		}
		await submitForm( page, page.locator( button ) );
		const [ first ] = Object.keys( values );
		const kept = await page.locator( first ).count() === 1 ? await page.locator( first ).inputValue() : null;
		return { address: page.url().replace( BASE, '' ), text: ( await page.locator( answer ).allInnerTexts() ).join( ' ' ).replaceAll( /\s+/g, ' ' ).trim(), kept };
	} finally {
		await context.close();
	}
}

/**
 * Send the four forms, each with a name that exists and with one that does not.
 *
 * @param {import('@playwright/test').Browser} browser Browser.
 * @param {Object}                             planted What plant() returned.
 * @return {Promise<Object>} Answers for both names by form.
 */
async function sendForms( browser, planted ) {
	const answers = [];
	const forms = {
		login: ( name ) => [ `${ BASE }/wp-login.php`, { '#user_login': name, '#user_pass': 'wrong' }, '#wp-submit', '#login_error' ],
		lost: ( name ) => [ `${ BASE }/wp-login.php?action=lostpassword`, { '#user_login': name }, '#wp-submit', '#login_error, #login-message, .message' ],
		shopLogin: ( name ) => [ planted.account, { '#username': name, '#password': 'wrong' }, 'button[name="login"]', '.woocommerce-error, .wc-block-components-notice-banner' ],
		shopLost: ( name ) => [ planted.lost, { '#user_login': name }, '.woocommerce-ResetPassword button[type="submit"]', '.woocommerce' ],
	};
	for ( const [ name, build ] of Object.entries( forms ) ) {
		answers.push( [ name, [ await sendForm( browser, ...build( NAME ) ), await sendForm( browser, ...build( 'es-e2e-nobody' ) ) ] ] );
	}
	return Object.fromEntries( answers );
}

// 1. The page is on the Security tab, has four boxes that are off, and saves them without touching other settings.
async function form( { e, page } ) {
	php( "update_option('es_optimizer_options', ['heartbeat_control' => 1]); echo wp_json_encode(true);" );
	await page.goto( `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings` );
	await page.locator( 'a.nav-tab', { hasText: 'Security' } ).click();
	await page.locator( 'nav[aria-label="Tools on this tab"] a', { hasText: 'Account Privacy' } ).click();
	await page.locator( '#wpbody-content .wrap h2', { hasText: 'Account Privacy' } ).waitFor();
	const boxes = page.locator( '#wpbody-content .wrap input[type="checkbox"]' );
	const names = await boxes.evaluateAll( ( nodes ) => nodes.map( ( node ) => node.id.replace( 'es_optimizer_field_', '' ) ) );
	check( e, 'four settings, all off', names.join() === OPTIONS.join() && await page.locator( '#wpbody-content .wrap input[type="checkbox"]:checked' ).count() === 0, names );
	await axe( page, e, 'Account Privacy' );

	await page.locator( '#es_optimizer_field_disable_xmlrpc' ).check();
	await submitForm( page, page.locator( '#submit' ) );
	const notice = await page.locator( '#setting-error-settings_updated' ).innerText();
	const stored = php( 'echo wp_json_encode(array_keys(array_filter(es_optimizer_get_options())));' );
	check( e, 'saved, the same page is shown again, and the other settings are as before', notice.includes( 'Settings saved.' ) && await page.locator( '#es_optimizer_field_disable_xmlrpc' ).isChecked() && stored.join() === 'heartbeat_control,disable_xmlrpc', stored );

	const size = page.viewportSize();
	await page.setViewportSize( { width: 320, height: 800 } );
	const overflow = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
	check( e, 'on a phone the page does not scroll sideways', overflow <= 0, overflow );
	await page.setViewportSize( size );
}

// 2. With the settings off, WordPress shows the username in each of these places: the later steps test something.
async function allOff( { e, context, state } ) {
	choose();
	state.off = await asVisitor( state.planted );
	const { off } = state;
	check( e, 'off: the REST API lists the username', off.list.join() === '200,true' && off.one.join() === '200,true' && off.missing === 404, off );
	check( e, 'off: ?author=1 leads to an address with the username', off.number.join() === `301,${ BASE }/author/${ NAME }/` && off.authorPage === 200 && off.authorFeed === 200, off );
	check( e, 'off: the sitemap and the embed name the author', off.sitemap.join() === '200,true,200' && off.embed.join() === `Erin Example,${ BASE }/author/${ NAME }/`, off );
	check( e, 'off: a comment has the username in its code', off.post.join() === '200,true,true', off );
	check( e, 'off: XML-RPC answers, also to a login', off.xmlrpc.join() === '200,true,200,true' && off.pingback[ 0 ].endsWith( '/xmlrpc.php' ), off );
	check( e, 'off: an application password works, and a wrong name is told apart', off.me === 200 && off.basic[ 0 ] === 401 && off.basic[ 1 ] !== off.basic[ 3 ], off.basic );

	state.formsOff = await sendForms( context.browser(), state.planted );
	const apart = Object.entries( state.formsOff ).filter( ( [ , [ known, unknown ] ] ) => known.text !== unknown.text ).map( ( [ name ] ) => name );
	check( e, 'off: each form tells an unknown name apart', apart.join() === 'login,lost,shopLogin,shopLost', state.formsOff );
}

// 3. Hidden usernames: none of the places shows one. Author pages stay public.
async function hidden( { e, state } ) {
	choose( 'hide_usernames' );
	const on = await asVisitor( state.planted );
	check( e, 'hidden: the REST API answers the same for every user', on.list.join() === '401,false' && on.one.join() === '401,false' && on.missing === 401, on );
	check( e, 'hidden: ?author=1 is not found, and leads nowhere', on.number.join() === '404,', on.number );
	check( e, 'hidden: author pages stay public', on.authorPage === 200 && on.authorFeed === 200, on );
	check( e, 'hidden: the sitemap has no authors, and the embed names the site', on.sitemap.join() === '200,false,404' && on.embed.join() === `Disposable site,${ BASE }`, on );
	check( e, 'hidden: a comment shows no username', on.post.join() === '200,false,true', on.post );
	check( e, 'hidden: application passwords work, and a wrong name gets the same answer as a wrong password', on.me === 200 && on.basic[ 0 ] === 401 && on.basic[ 2 ] === 401 && on.basic[ 1 ] === on.basic[ 3 ] && on.basic[ 1 ].includes( 'incorrect_password' ), on.basic );
	check( e, 'hidden: XML-RPC is a setting of its own', on.xmlrpc.join() === state.off.xmlrpc.join(), on.xmlrpc );
}

// 4. The forms give one answer for a name that exists and one that does not.
async function hiddenForms( { e, context, state } ) {
	const { login, lost, shopLogin, shopLost } = await sendForms( context.browser(), state.planted );
	check( e, 'hidden: the login form gives one answer, and keeps what was typed', login.every( ( { text } ) => text === ONE_LOGIN_ERROR ) && login[ 0 ].kept === NAME && login[ 1 ].kept === 'es-e2e-nobody', login );
	check( e, 'hidden: the lost-password form gives one answer', lost[ 0 ].text === lost[ 1 ].text && lost[ 0 ].address === lost[ 1 ].address && lost[ 0 ].address.endsWith( 'wp-login.php?checkemail=confirm' ) && lost[ 0 ].text.startsWith( CONFIRMATION ), lost );
	check( e, "hidden: WooCommerce's login form gives the same answer", shopLogin.every( ( { text } ) => text.includes( ONE_LOGIN_ERROR ) ) && shopLogin[ 0 ].text === shopLogin[ 1 ].text, shopLogin );
	check( e, "hidden: so does WooCommerce's lost-password form", shopLost[ 0 ].text === shopLost[ 1 ].text && shopLost[ 0 ].address === shopLost[ 1 ].address && shopLost[ 0 ].text.includes( CONFIRMATION ), shopLost );
}

// 5. A real login, and a mistake that has nothing to do with the name, work as before.
async function stillWorks( { e, page, context } ) {
	const browser = context.browser();
	const good = await sendForm( browser, `${ BASE }/wp-login.php`, { '#user_login': NAME, '#user_pass': PASSWORD }, '#wp-submit', '#login_error' );
	check( e, 'hidden: the right password logs in', ! good.address.includes( 'wp-login.php' ) && good.text === '', good );
	const expired = await browser.newContext();
	const other = await expired.newPage();
	await other.goto( `${ BASE }/wp-login.php?action=lostpassword&error=invalidkey` );
	check( e, 'hidden: an old link in an email is still explained', ( await other.locator( '#login_error' ).innerText() ).includes( 'Your password reset link appears to be invalid.' ) );
	await expired.close();

	await page.goto( `${ BASE }/wp-admin/post-new.php` );
	const users = await page.evaluate( () => globalThis.wp.apiFetch( { path: '/wp/v2/users?per_page=100' } ).then( ( list ) => list.map( ( user ) => user.slug ) ) );
	check( e, 'hidden: the block editor still reads the authors', users.includes( NAME ), users );
}

// 6. Author pages off: not found for everybody, the administrator too.
async function authorPages( { e, page, state } ) {
	choose( 'disable_author_pages' );
	const on = await asVisitor( state.planted );
	check( e, 'author pages off: the page, its feed, and ?author=1 are not found', on.authorPage === 404 && on.authorFeed === 404 && on.number.join() === '404,', on );
	check( e, 'author pages off: no address of one in the sitemap or an embed', on.sitemap.join() === '200,false,404' && on.embed.join() === `Erin Example,${ BASE }`, on );
	check( e, 'author pages off: the rest is as before', on.list.join() === '200,true' && on.post.join() === '200,true,true' && on.me === 200, on );
	const response = await page.goto( `${ BASE }/author/${ NAME }/` );
	check( e, 'author pages off: not found for the administrator too', response.status() === 404, response.status() );
	await page.goto( `${ BASE }/wp-admin/edit.php?author=${ state.planted.id }` );
	check( e, "author pages off: the admin area's list of posts by author works", ( await page.locator( '#the-list' ).innerText() ).includes( 'es-e2e-privacy' ) );
}

// 7. XML-RPC off: refused, and no longer named. Application passwords off: they do not work, and work again later.
async function waysIn( { e, page, state } ) {
	choose( 'disable_xmlrpc' );
	let on = await asVisitor( state.planted );
	check( e, 'XML-RPC off: every request is refused', on.xmlrpc.join() === '403,false,403,false', on.xmlrpc );
	check( e, 'XML-RPC off: pages do not name its address', on.pingback.join() === ',false', on.pingback );
	check( e, 'XML-RPC off: the REST API and application passwords work', on.me === 200 && on.list[ 0 ] === 200, on );

	choose( 'disable_app_passwords' );
	on = await asVisitor( state.planted );
	check( e, 'application passwords off: a good one is refused', on.me === 401 && on.xmlrpc.join() === state.off.xmlrpc.join(), on );
	await page.goto( `${ BASE }/wp-admin/profile.php` );
	check( e, 'application passwords off: a profile offers none', await page.locator( '#new_application_password_name' ).count() === 0 );
	await page.goto( TAB.replace( 'tab=privacy', 'tab=access' ) );
	const access = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'application passwords off: Who Controls This Site says so', access.includes( 'Application passwords are turned off on this site, so none of them can be used now.' ) );

	choose( 'disable_app_passwords', 'hide_usernames' );
	on = await asVisitor( state.planted );
	check( e, 'application passwords off, usernames hidden: a wrong name gets the same answer as a real one', on.basic[ 0 ] === 401 && on.basic[ 2 ] === 401 && on.basic[ 1 ] === on.basic[ 3 ], on.basic );

	choose();
	on = await asVisitor( state.planted );
	check( e, 'all off again: everything answers as at the start', JSON.stringify( on ) === JSON.stringify( state.off ), on );
}

const STEPS = [ form, allOff, hidden, hiddenForms, stillWorks, authorPages, waysIn ];

async function run( e, launcher ) {
	reset();
	const planted = plant();
	check( e, 'the site is prepared', Number.isInteger( planted.id ) && planted.id > 0, planted );
	await browse( 'privacy', e, launcher, STEPS, { planted } );
	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'privacy',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
