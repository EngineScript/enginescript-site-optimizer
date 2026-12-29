/*
 * Shared helpers for the browser tests: configuration, WP-CLI, checks, login, forms, and axe.
 * See tests/e2e/README.md for the environment variables.
 */

const AxeBuilder = require( '@axe-core/playwright' ).default;
const { spawn, spawnSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );

/**
 * Read a required environment variable, or stop with a pointer to the README.
 *
 * @param {string} name Variable name.
 * @return {string} Its value.
 */
function required( name ) {
	const value = process.env[ name ];
	if ( ! value ) {
		console.error( `Set ${ name }; see tests/e2e/README.md.` );
		process.exit( 2 );
	}
	return value;
}

const BASE = ( process.env.E2E_BASE_URL || 'http://127.0.0.1:8894' ).replace( /\/$/, '' );
const PASS = required( 'E2E_ADMIN_PASSWORD' );
const WP_CLI = JSON.parse( required( 'E2E_WP_CLI' ) );
const SERVER_ROOT = process.env.E2E_PHP_SERVER_ROOT || '';
const OUT = process.env.E2E_OUT || os.tmpdir();

const state = { checks: 0, failures: 0, results: [] };

/**
 * Record one check and print it.
 *
 * @param {string}  engine Browser engine.
 * @param {string}  label  What the check proves.
 * @param {boolean} ok     Whether it passed.
 * @param {unknown} detail What to print when it fails.
 */
function check( engine, label, ok, detail ) {
	state.checks++;
	if ( ! ok ) {
		state.failures++;
	}
	const line = `${ ok ? 'PASS' : 'FAIL' } [${ engine }] ${ label }${ ok || detail === undefined ? '' : ` :: ${ JSON.stringify( detail ).slice( 0, 400 ) }` }`;
	state.results.push( line );
	console.log( line );
}

/**
 * Run WP-CLI on the site.
 *
 * @param {...string} args WP-CLI arguments.
 * @return {string} Standard output, without PHP's deprecation lines.
 */
function wp( ...args ) {
	const run = spawnSync( WP_CLI[ 0 ], [ ...WP_CLI.slice( 1 ), ...args ], { encoding: 'utf8' } );
	return ( run.stdout || '' ).split( '\n' ).filter( ( line ) => ! /Deprecated|_load_textdomain|^Notice/.test( line ) ).join( '\n' ).trim();
}

/**
 * Evaluate PHP on the site.
 *
 * @param {string} code PHP code that prints JSON on its last line.
 * @return {unknown} The parsed JSON, or { error } with the output when it is not JSON.
 */
function php( code ) {
	const out = wp( 'eval', code );
	try {
		return JSON.parse( out.split( '\n' ).pop() );
	} catch {
		return { error: out };
	}
}

/**
 * Serve a local WordPress folder with PHP's built-in server on the site's port and the next one.
 *
 * @return {import('node:child_process').ChildProcess[]} The servers, none without E2E_PHP_SERVER_ROOT.
 */
function startServers() {
	if ( ! SERVER_ROOT ) {
		return [];
	}
	const port = Number( new URL( BASE ).port || 80 );
	return [ port, port + 1 ].map( ( each ) => spawn( 'php', [ '-d', 'error_reporting=E_ALL&~E_DEPRECATED', '-S', `127.0.0.1:${ each }`, '-t', SERVER_ROOT ], { stdio: 'ignore' } ) );
}

/**
 * Submit a form and wait until the next page has loaded: a new document, not the old one.
 *
 * @param {import('@playwright/test').Page}    page   Page with the form.
 * @param {import('@playwright/test').Locator} button Submit button.
 */
async function submitForm( page, button ) {
	const origin = await page.evaluate( () => performance.timeOrigin );
	await button.click();
	await page.waitForFunction( ( before ) => performance.timeOrigin !== before && document.readyState === 'complete', origin, { timeout: 120000, polling: 250 } );
}

/**
 * Open the login page and fill in the form.
 *
 * WordPress's login page moves the focus to the username 200 ms after it loads. When that happens
 * while the password is being typed, the text goes into the username field. It happens once per page,
 * so when a field does not hold its own value, both are filled in again.
 *
 * @param {import('@playwright/test').Page} page     Page to use.
 * @param {string}                          user     Login name.
 * @param {string}                          password Password.
 */
async function fillLogin( page, user, password ) {
	await page.goto( `${ BASE }/wp-login.php` );
	const fields = [ [ page.locator( '#user_login' ), user ], [ page.locator( '#user_pass' ), password ] ];
	for ( let attempt = 0; attempt < 3; attempt++ ) {
		for ( const [ field, value ] of fields ) {
			await field.fill( value );
		}
		const values = await Promise.all( fields.map( ( [ field ] ) => field.inputValue() ) );
		if ( values[ 0 ] === user && values[ 1 ] === password ) {
			return;
		}
	}
	throw new Error( 'The login form did not keep the values that were filled in.' );
}

/**
 * Log in as the site's administrator.
 *
 * @param {import('@playwright/test').Page} page Page to log in with.
 */
async function login( page ) {
	await fillLogin( page, 'admin', PASS );
	await submitForm( page, page.locator( '#wp-submit' ) );
}

/**
 * Check a screen of the plugin with axe-core, limited to the plugin's own markup: the screen's
 * .wrap, or the first element a Playwright selector finds (such as a row on the Plugins screen).
 *
 * @param {import('@playwright/test').Page} page     Page to check.
 * @param {string}                          engine   Browser engine.
 * @param {string}                          label    Name of the screen in the results.
 * @param {string}                          selector Playwright selector, or empty for the .wrap.
 */
async function axe( page, engine, label, selector = '' ) {
	let target = '#wpbody-content .wrap';
	if ( selector ) {
		await page.locator( selector ).first().evaluate( ( node ) => node.setAttribute( 'data-e2e-axe', '1' ) );
		target = '[data-e2e-axe="1"]';
	}
	const result = await new AxeBuilder( { page } ).include( target ).analyze();
	check( engine, `axe: ${ label }`, result.violations.length === 0, result.violations.map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).join( ', ' ) }` ) );
}

/**
 * Count the elements that can be seen.
 *
 * @param {import('@playwright/test').Locator} elements Elements.
 * @return {Promise<number>} How many of them are shown.
 */
async function countVisible( elements ) {
	return elements.evaluateAll( ( nodes ) => nodes.filter( ( node ) => node.checkVisibility() ).length );
}

/**
 * Check that a tab's help text is closed at first and opens with a click.
 *
 * @param {import('@playwright/test').Page} page   Page with a data tab.
 * @param {string}                          engine Browser engine.
 * @return {Promise<string>} Help text.
 */
async function tabHelp( page, engine ) {
	const text = page.locator( '.es-optimizer-help .description' );
	check( engine, 'the help is closed at first', ! await text.isVisible() );
	await page.locator( '.es-optimizer-help summary' ).click();
	const opened = await text.innerText();
	check( engine, 'help explains what, effect, and performance', [ 'What it does:', 'Effect on your site:', 'Performance:' ].every( ( part ) => opened.includes( part ) ), opened );
	return opened;
}

/**
 * Change the window's width, and wait until the page's styles go by it: WebKit applies them with its next frame.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {number}                          width Width in pixels.
 */
async function setWidth( page, width ) {
	await page.setViewportSize( { width, height: 800 } );
	await page.waitForFunction( ( wanted ) => globalThis.matchMedia( `(width: ${ wanted }px)` ).matches, width );
	await page.evaluate( () => new Promise( ( resolve ) => {
		requestAnimationFrame( () => requestAnimationFrame( resolve ) );
	} ) );
}

/**
 * Check a list on the narrowest screen that shows all its columns, where the first one keeps enough room,
 * and on a phone: its rows show the first column alone, the button of a row opens the other columns with
 * their names, and the page does not scroll sideways.
 *
 * @param {import('@playwright/test').Page} page   Page with a list that has rows.
 * @param {string}                          engine Browser engine.
 * @param {string}                          label  Name of the list in the results.
 */
async function narrowList( page, engine, label ) {
	const size = page.viewportSize();
	const headings = await page.locator( '.wp-list-table thead th' ).allInnerTexts();
	await setWidth( page, 783 );
	const widths = await page.locator( '.wp-list-table thead th' ).evaluateAll( ( nodes ) => nodes.map( ( node ) => Math.round( node.getBoundingClientRect().width ) ) );
	check( engine, `${ label }: the first column has room beside all the others`, widths[ 0 ] >= 100, widths );
	await setWidth( page, 320 );

	const row = page.locator( '.wp-list-table tbody tr' ).first();
	const cells = row.locator( 'td[data-colname]' );
	const closed = await countVisible( cells );
	check( engine, `${ label }: a narrow screen shows the first column alone`, await row.locator( 'td.column-primary' ).isVisible() && closed === 0, closed );
	await row.locator( '.toggle-row' ).click();
	const names = await cells.evaluateAll( ( nodes ) => nodes.map( ( node ) => globalThis.getComputedStyle( node, '::before' ).content ) );
	check(
		engine,
		`${ label }: its button opens the other columns, with their names`,
		await countVisible( cells ) === headings.length - 1 && JSON.stringify( names ) === JSON.stringify( headings.slice( 1 ).map( ( heading ) => `"${ heading }"` ) ),
		{ names, headings },
	);
	const overflow = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
	check( engine, `${ label }: the page does not scroll sideways`, overflow <= 0, overflow );
	await axe( page, engine, `${ label } on a narrow screen` );
	await page.setViewportSize( size );
}

/**
 * Find the table row whose code cell reads exactly this text.
 *
 * @param {import('@playwright/test').Page} page Page with the table.
 * @param {string}                          text Option name or meta key.
 * @return {import('@playwright/test').Locator} The row.
 */
function rowOf( page, text ) {
	return page.locator( `tr:has(code:text-is(${ JSON.stringify( text ) }))` );
}

/**
 * Open a browser, log in, and run each step in turn with { e, page, context, state }. A step that
 * throws ends the run as one failed check, with a screenshot; a script dialog counts as a failure.
 *
 * @param {string}                                 name     Test name, for the screenshot file.
 * @param {string}                                 e        Browser engine.
 * @param {import('@playwright/test').BrowserType} launcher Playwright launcher for the engine.
 * @param {Array<function(Object): Promise<void>>} steps    Steps, in order.
 * @param {Object}                                 shared   Values the steps pass on to later steps.
 */
async function browse( name, e, launcher, steps, shared = {} ) {
	const browser = await launcher.launch();
	const context = await browser.newContext();
	const page = await context.newPage();
	let dialogs = 0;
	page.on( 'dialog', async ( dialog ) => {
		dialogs++;
		await dialog.dismiss();
	} );

	try {
		await login( page );
		for ( const step of steps ) {
			await step( { e, page, context, state: shared } );
		}
		check( e, 'no script dialog ever opened', dialogs === 0, dialogs );
	} catch ( error ) {
		check( e, 'run completed', false, String( error?.stack || error ) );
		await page.screenshot( { path: path.join( OUT, `${ name }-${ e }-failure.png` ), fullPage: true } ).catch( () => undefined );
	} finally {
		await browser.close();
	}
}

/**
 * Read the plugin's lines in the site's debug.log.
 *
 * @return {string[]} Lines that name the plugin, apart from WP-CLI's own.
 */
function pluginLogLines() {
	const log = wp( 'eval', "$f = WP_CONTENT_DIR . '/debug.log'; echo file_exists($f) ? file_get_contents($f) : '';" );
	return log.split( '\n' ).filter( ( line ) => /enginescript-site-optimizer/.test( line ) && ! /wp-cli\.phar/.test( line ) );
}

/**
 * Run each engine (or the one named on the command line), then report and exit.
 *
 * @param {string}                                                                  name    Test name, for the results file.
 * @param {Array<[string, import('@playwright/test').BrowserType]>}                 engines Engines and their launchers.
 * @param {function(string, import('@playwright/test').BrowserType): Promise<void>} run     Runs the test in one engine.
 * @param {function(): void}                                                        after   Puts the site back at the end.
 */
async function runEngines( name, engines, run, after ) {
	const servers = startServers();
	await new Promise( ( resolve ) => setTimeout( resolve, servers.length > 0 ? 1500 : 0 ) );
	try {
		const only = process.argv[ 2 ];
		for ( const [ engine, launcher ] of engines ) {
			if ( ! only || only === engine ) {
				await run( engine, launcher );
			}
		}
	} finally {
		for ( const server of servers ) {
			server.kill();
		}
		after();
	}
	console.log( `\n${ state.checks - state.failures } of ${ state.checks } checks passed.` );
	// The folder is E2E_OUT, set by whoever runs the test, and the name is one of the test names.
	// nosemgrep: javascript_pathtraversal_rule-non-literal-fs-filename, gitlab.eslint.detect-non-literal-fs-filename
	fs.writeFileSync( path.join( OUT, `${ name }-browser-results.txt` ), `${ state.results.join( '\n' ) }\n` );
	process.exit( state.failures === 0 ? 0 : 1 );
}

module.exports = { BASE, check, wp, php, submitForm, fillLogin, axe, tabHelp, narrowList, rowOf, browse, pluginLogLines, runEngines };
