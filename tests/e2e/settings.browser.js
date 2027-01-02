/*
 * Browser test of the settings screen itself on a disposable WordPress site, in Chromium, Firefox, and
 * WebKit: its tabs, the two forms that share one stored option, and the menu shortcuts.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const crypto = require( 'node:crypto' );
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, fillLogin, axe, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const SETTINGS = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings`;
const DOMAINS = 'https://cdn.example.com\nhttps://fonts.example.org';

// Each shortcut: its menu, its address, a text on its screen, and whether that screen is one of the Site Editor or
// the Customizer, which cover the admin menu.
const SHORTCUTS = {
	menu_patterns: [ 'menu-appearance', 'edit.php?post_type=wp_block', 'Patterns', false ],
	menu_navigation: [ 'menu-appearance', 'edit.php?post_type=wp_navigation', 'Navigation Menus', false ],
	menu_templates: [ 'menu-appearance', 'site-editor.php?p=/template', 'Templates', true ],
	menu_template_parts: [ 'menu-appearance', 'site-editor.php?p=/pattern&postType=wp_template_part', 'template parts', true ],
	menu_styles: [ 'menu-appearance', 'site-editor.php?p=/styles', 'Styles', true ],
	menu_customize: [ 'menu-appearance', 'customize.php', 'You are customizing', true ],
	menu_upload_plugin: [ 'menu-plugins', 'plugin-install.php?tab=upload', 'If you have a plugin in a .zip format', false ],
	menu_plugin_updates: [ 'menu-plugins', 'plugins.php?plugin_status=upgrade', 'Update Available', false ],
	menu_site_health_info: [ 'menu-tools', 'site-health.php?tab=debug', 'Site Health Info', false ],
	menu_wc_logs: [ 'toplevel_page_woocommerce', 'admin.php?page=wc-status&tab=logs', 'Logs', false ],
};
const THEME = wp( 'theme', 'list', '--status=active', '--field=name' ).trim();

/** Remove the stored settings, the test user, and the update that waits, and go back to the block theme. */
function reset() {
	wp( 'theme', 'activate', THEME );
	php( `
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$user = get_user_by('login', 'e2e-editor');
		if ($user) { wp_delete_user($user->ID); }
		delete_option('es_optimizer_options');
		delete_option('es_test_no_customize_settings');
		delete_option('es_test_plugin_update');
		echo wp_json_encode(true);
	` );
}

/**
 * Find the link of a shortcut in the admin menu.
 *
 * @param {import('@playwright/test').Page} page Page in the admin area.
 * @param {string}                          name Option name of the shortcut.
 * @return {import('@playwright/test').Locator} The link.
 */
function menuLink( page, name ) {
	const [ menu, address ] = SHORTCUTS[ name ];
	return page.locator( `#${ menu } .wp-submenu a[href="${ address }"]` );
}

/**
 * Name the shortcuts that the admin menu of the current page has.
 *
 * @param {import('@playwright/test').Page} page Page in the admin area.
 * @return {Promise<string[]>} Option names.
 */
async function shortcutsShown( page ) {
	const shown = [];
	for ( const name of Object.keys( SHORTCUTS ) ) {
		if ( await menuLink( page, name ).count() === 1 ) {
			shown.push( name );
		}
	}
	return shown;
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

// 1. Nine tabs, each of which opens the page it names.
async function tabs( { e, page } ) {
	await page.goto( SETTINGS );
	const labels = await page.locator( 'a.nav-tab' ).allInnerTexts();
	check( e, 'the tabs are in order', labels.join( '|' ) === 'Overview|Front End|Admin & Services|Database|Media|WooCommerce|Users|Security|Export & Import', labels );

	const headings = {
		Overview: 'Overview',
		'Front End': 'Scripts and Styles|Page Head|Resource Hints',
		'Admin & Services': 'Admin Area|Users List|Services|Comments|Emails to the Administrator|Menu Shortcuts',
		Database: 'Autoloaded Options',
		Media: 'Large Images',
		WooCommerce: 'Used Coupons',
		Users: 'Users',
		Security: 'Uploads Scan',
		'Export & Import': 'Export & Import',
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

// 2. The Database tab has a second row with its tools, and every address from before the new tabs still works.
async function secondRowAndAddresses( { e, page } ) {
	const row = page.locator( 'nav[aria-label="Tools on this tab"] a' );
	await page.goto( SETTINGS );
	await page.locator( 'a.nav-tab', { hasText: 'Database' } ).click();
	await row.filter( { hasText: 'Post Meta' } ).click();
	await page.locator( '#wpbody-content .wrap h2', { hasText: 'Post Meta' } ).first().waitFor();
	check( e, 'the second row opens the other tool', await row.filter( { hasText: 'Post Meta' } ).getAttribute( 'aria-current' ) === 'page' && await row.count() === 3 );
	check( e, 'the tab stays the current one', await page.locator( 'a.nav-tab-active' ).innerText() === 'Database' && await page.locator( 'a.nav-tab-active' ).getAttribute( 'aria-current' ) === 'true' );

	const addresses = { overview: 'Overview', history: 'Overview', frontend: 'Front End', autoload: 'Database', postmeta: 'Database', content: 'Database', images: 'Media', coupons: 'WooCommerce', users: 'Users', uploads: 'Security', privacy: 'Security', support: 'Security', transfer: 'Export & Import', unknown: 'Overview' };
	for ( const [ key, label ] of Object.entries( addresses ) ) {
		await page.goto( `${ SETTINGS }&tab=${ key }` );
		const active = await page.locator( 'a.nav-tab-active' ).innerText();
		check( e, `the address of "${ key }" shows the ${ label } tab`, active === label, active );
	}
}

// 3. Saving one form keeps the settings of the other, both when boxes are ticked and when they are cleared.
async function saveEachForm( { e, page } ) {
	const start = settings();
	await page.goto( `${ SETTINGS }&tab=frontend` );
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

	await page.goto( `${ SETTINGS }&tab=frontend` );
	check( e, 'the first form still shows its settings', await field( page, 'remove_rsd_link' ).isChecked() && await field( page, 'preconnect_domains' ).inputValue() === DOMAINS );
	await field( page, 'remove_rsd_link' ).uncheck();
	await save( page, e, 'Front End' );
	const last = settings();
	check( e, 'a cleared box on the first form leaves the second alone', changed( cleared, last ).join() === 'remove_rsd_link' && last.disable_post_via_email === 1, last );
}

// 4. One box ticks every menu shortcut, each link is in its menu and opens its screen, and one can be switched off alone.
async function menuShortcuts( { e, page } ) {
	// Let an update of a plugin wait, and let nothing add settings to the Customizer, so that every condition is met.
	php( `update_option('es_test_plugin_update', 'waiting'); update_option('es_test_no_customize_settings', 1); echo wp_json_encode(true);` );
	const before = settings();
	await page.goto( `${ SETTINGS }&tab=services` );
	check( e, 'shortcuts: none is in the menu at first', ( await shortcutsShown( page ) ).length === 0, await shortcutsShown( page ) );
	await narrowList( page, e, 'menu shortcuts' );
	await page.locator( '#es-optimizer-select-all' ).check();
	await save( page, e, 'Admin & Services' );
	check( e, 'shortcuts: the box in the heading ticks them all', changed( before, settings() ).join() === Object.keys( SHORTCUTS ).sort().join() && await page.locator( '#es-optimizer-select-all' ).isChecked(), changed( before, settings() ) );
	const shown = await shortcutsShown( page );
	check( e, 'shortcuts: each link is in its menu once', shown.length === Object.keys( SHORTCUTS ).length, shown );

	for ( const [ name, [ , address, text, covers ] ] of Object.entries( SHORTCUTS ) ) {
		await page.goto( `${ SETTINGS }&tab=services` );
		const answer = await page.goto( new URL( await menuLink( page, name ).getAttribute( 'href' ), `${ BASE }/wp-admin/` ).href );
		const opened = await page.getByText( text ).first().waitFor( { state: 'attached', timeout: 60000 } ).then( () => true, () => false );
		check( e, `shortcuts: ${ address } opens its screen`, answer.status() === 200 && opened, { status: answer.status(), title: await page.title() } );
		if ( ! covers ) {
			const current = await page.locator( '#adminmenu .wp-submenu a[aria-current="page"]' ).evaluateAll( ( links ) => links.map( ( link ) => link.getAttribute( 'href' ) ) );
			check( e, `shortcuts: ${ address } is the current item of its open menu`, current.join() === address && await page.locator( `#${ SHORTCUTS[ name ][ 0 ] }.wp-menu-open` ).count() === 1, current );
		}
	}

	await page.goto( `${ SETTINGS }&tab=services` );
	await field( page, 'menu_wc_logs' ).uncheck();
	await save( page, e, 'Admin & Services' );
	check( e, 'shortcuts: one can be switched off alone', ( await shortcutsShown( page ) ).join() === Object.keys( SHORTCUTS ).filter( ( name ) => name !== 'menu_wc_logs' ).join(), await shortcutsShown( page ) );
}

// 5. Without a block theme or a waiting update, those links are gone; an Editor gets no new menu.
async function whoSeesShortcuts( { e, page, context } ) {
	php( `update_option('es_test_plugin_update', 'none'); delete_option('es_test_no_customize_settings'); echo wp_json_encode(true);` );
	wp( 'theme', 'activate', 'twentytwentyone' );
	check( e, 'shortcuts: the site has a classic theme now', wp( 'theme', 'list', '--status=active', '--field=name' ) === 'twentytwentyone' );
	await page.goto( `${ SETTINGS }&tab=services` );
	const shown = await shortcutsShown( page );
	check( e, 'shortcuts: a classic theme has only the links that work with it', shown.join() === 'menu_patterns,menu_upload_plugin,menu_site_health_info', shown );
	check( e, 'shortcuts: Customize is in the menu once', await page.locator( '#menu-appearance .wp-submenu a[href^="customize.php"]:not([href*="autofocus"])' ).count() === 1 );
	const row = await page.locator( 'tr', { has: field( page, 'menu_templates' ) } ).innerText();
	check( e, 'shortcuts: the list says when a link is not shown', row.includes( 'With a block theme (not the case now)' ), row );
	wp( 'theme', 'activate', THEME );

	const password = crypto.randomBytes( 18 ).toString( 'base64url' );
	php( `echo wp_json_encode(wp_insert_user(['user_login' => 'e2e-editor', 'user_email' => 'e2e-editor@example.com', 'user_pass' => ${ JSON.stringify( password ) }, 'role' => 'editor']));` );
	const other = await context.browser().newContext();
	try {
		const editor = await other.newPage();
		await fillLogin( editor, 'e2e-editor', password );
		await submitForm( editor, editor.locator( '#wp-submit' ) );
		await editor.goto( `${ BASE }/wp-admin/edit.php` );
		check( e, 'shortcuts: an Editor gets no Appearance menu for them', await editor.locator( '#adminmenu' ).count() === 1 && await editor.locator( '#menu-appearance' ).count() === 0 && ( await shortcutsShown( editor ) ).length === 0 );
	} finally {
		await other.close();
	}
}

// 6. On a phone, no tab scrolls sideways.
async function narrowScreen( { e, page } ) {
	const size = page.viewportSize();
	await page.setViewportSize( { width: 320, height: 800 } );
	for ( const tab of [ 'overview', 'frontend', 'services', 'autoload', 'uploads', 'privacy', 'support' ] ) {
		await page.goto( `${ SETTINGS }&tab=${ tab }` );
		const overflow = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
		check( e, `${ tab }: the page does not scroll sideways`, overflow <= 0, overflow );
	}
	await axe( page, e, 'Security tab on a narrow screen' );
	await page.setViewportSize( size );
}

const STEPS = [ tabs, secondRowAndAddresses, saveEachForm, menuShortcuts, whoSeesShortcuts, narrowScreen ];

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
