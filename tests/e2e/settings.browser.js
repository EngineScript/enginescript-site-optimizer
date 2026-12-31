/*
 * Browser test of the settings screen itself on a disposable WordPress site, in Chromium, Firefox, and
 * WebKit: its tabs, and the two forms that share one stored option.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, php, submitForm, axe, browse, pluginLogLines, runEngines } = require( './lib.js' );

const SETTINGS = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings`;
const DOMAINS = 'https://cdn.example.com\nhttps://fonts.example.org';

/** Remove the stored settings, as on a new site. */
function reset() {
	php( `delete_option('es_optimizer_options'); echo wp_json_encode(true);` );
}

/**
 * Read the settings in use.
 *
 * @return {Object} Value by option name.
 */
function settings() {
	return php( `wp_cache_flush(); echo wp_json_encode(es_optimizer_get_options());` );
}

/**
 * Name the settings that differ.
 *
 * @param {Object} before Settings.
 * @param {Object} after  Later settings.
 * @return {string[]} Option names, sorted.
 */
function changed( before, after ) {
	return Object.keys( after ).filter( ( name ) => before[ name ] !== after[ name ] ).sort();
}

/**
 * Find the box or the text field of a setting.
 *
 * @param {import('@playwright/test').Page} page Page with a settings form.
 * @param {string}                          name Option name.
 * @return {import('@playwright/test').Locator} The field.
 */
function field( page, name ) {
	return page.locator( `#es_optimizer_field_${ name }` );
}

/**
 * Save the form that is shown, and check that WordPress confirms it and returns to the same tab.
 *
 * @param {import('@playwright/test').Page} page   Page with a settings form.
 * @param {string}                          engine Browser engine.
 * @param {string}                          tab    Label of the tab.
 */
async function save( page, engine, tab ) {
	await submitForm( page, page.locator( '#submit' ) );
	const notice = await page.locator( '#setting-error-settings_updated' ).innerText();
	const active = await page.locator( 'a.nav-tab-active' ).innerText();
	check( engine, `${ tab }: saved, and the same tab is shown again`, notice.includes( 'Settings saved.' ) && active === tab, { notice, active } );
}

// 1. Six tabs, each of which opens the page it names.
async function tabs( { e, page } ) {
	await page.goto( SETTINGS );
	const labels = await page.locator( 'a.nav-tab' ).allInnerTexts();
	check( e, 'the tabs are in order', labels.join( '|' ) === 'Front End|Admin & Services|Database|WooCommerce|Users|Security', labels );

	const headings = {
		'Front End': 'Scripts and Styles|Page Head|Resource Hints',
		'Admin & Services': 'Admin Area|Services',
		Database: 'Autoloaded Options',
		WooCommerce: 'Used Coupons',
		Users: 'Users',
		Security: 'Security',
	};
	for ( const [ label, expected ] of Object.entries( headings ) ) {
		await page.locator( 'a.nav-tab', { hasText: label } ).click();
		await page.locator( 'a.nav-tab-active', { hasText: label } ).waitFor();
		const found = ( await page.locator( '#wpbody-content .wrap h2' ).allInnerTexts() ).join( '|' );
		check( e, `${ label }: the tab opens its page`, found.startsWith( expected ), found );
		check( e, `${ label }: one current tab`, await page.locator( 'a.nav-tab[aria-current]' ).count() === 1 );
		await axe( page, e, `${ label } tab` );
	}
}

// 2. The Database tab has a second row with both tools, and every address from before the new tabs still works.
async function secondRowAndAddresses( { e, page } ) {
	const row = page.locator( 'nav[aria-label="Tools on this tab"] a' );
	await page.goto( SETTINGS );
	await page.locator( 'a.nav-tab', { hasText: 'Database' } ).click();
	await row.filter( { hasText: 'Post Meta' } ).click();
	await page.locator( '#wpbody-content .wrap h2', { hasText: 'Post Meta' } ).first().waitFor();
	check( e, 'the second row opens the other tool', await row.filter( { hasText: 'Post Meta' } ).getAttribute( 'aria-current' ) === 'page' && await row.count() === 2 );
	check( e, 'the tab stays the current one', await page.locator( 'a.nav-tab-active' ).innerText() === 'Database' && await page.locator( 'a.nav-tab-active' ).getAttribute( 'aria-current' ) === 'true' );

	const addresses = { autoload: 'Database', postmeta: 'Database', coupons: 'WooCommerce', users: 'Users', unknown: 'Front End' };
	for ( const [ key, label ] of Object.entries( addresses ) ) {
		await page.goto( `${ SETTINGS }&tab=${ key }` );
		const active = await page.locator( 'a.nav-tab-active' ).innerText();
		check( e, `the address of "${ key }" shows the ${ label } tab`, active === label, active );
	}
}

// 3. Saving one form keeps the settings of the other, both when boxes are ticked and when they are cleared.
async function saveEachForm( { e, page } ) {
	const start = settings();
	await page.goto( SETTINGS );
	await field( page, 'remove_rsd_link' ).check();
	await field( page, 'enable_preconnect' ).check();
	await field( page, 'preconnect_domains' ).fill( DOMAINS );
	await save( page, e, 'Front End' );
	const frontend = settings();
	check( e, 'the first form stores its settings', changed( start, frontend ).join() === 'enable_preconnect,preconnect_domains,remove_rsd_link' && frontend.preconnect_domains === DOMAINS, frontend );

	await page.goto( `${ SETTINGS }&tab=services` );
	await field( page, 'heartbeat_control' ).check();
	await field( page, 'disable_post_via_email' ).check();
	await save( page, e, 'Admin & Services' );
	const both = settings();
	check( e, 'the second form changes nothing of the first', changed( frontend, both ).join() === 'disable_post_via_email,heartbeat_control', both );

	await field( page, 'heartbeat_control' ).uncheck();
	await save( page, e, 'Admin & Services' );
	const cleared = settings();
	check( e, 'a cleared box is switched off, alone', changed( both, cleared ).join() === 'heartbeat_control' && cleared.heartbeat_control === 0, cleared );

	await page.goto( SETTINGS );
	check( e, 'the first form still shows its settings', await field( page, 'remove_rsd_link' ).isChecked() && await field( page, 'preconnect_domains' ).inputValue() === DOMAINS );
	await field( page, 'remove_rsd_link' ).uncheck();
	await save( page, e, 'Front End' );
	const last = settings();
	check( e, 'a cleared box on the first form leaves the second alone', changed( cleared, last ).join() === 'remove_rsd_link' && last.disable_post_via_email === 1, last );
}

// 4. On a phone, no tab scrolls sideways.
async function narrowScreen( { e, page } ) {
	const size = page.viewportSize();
	await page.setViewportSize( { width: 320, height: 800 } );
	for ( const tab of [ 'frontend', 'services', 'autoload', 'security' ] ) {
		await page.goto( `${ SETTINGS }&tab=${ tab }` );
		const overflow = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
		check( e, `${ tab }: the page does not scroll sideways`, overflow <= 0, overflow );
	}
	await axe( page, e, 'Security tab on a narrow screen' );
	await page.setViewportSize( size );
}

const STEPS = [ tabs, secondRowAndAddresses, saveEachForm, narrowScreen ];

async function run( e, launcher ) {
	reset();
	await browse( 'settings', e, launcher, STEPS );
	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'settings',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
