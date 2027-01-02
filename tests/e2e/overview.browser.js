/*
 * Browser test of the Overview on a disposable WordPress site, in Chromium, Firefox, and WebKit. It runs the tools
 * on their own pages and reads what the Overview then says about them.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const crypto = require( 'node:crypto' );
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, php, submitForm, axe, tabHelp, browse, pluginLogLines, runEngines } = require( './lib.js' );

const SETTINGS = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings`;
const PASSWORD = crypto.randomBytes( 18 ).toString( 'base64url' );
const SAMPLE = "wp_get_upload_dir()['basedir'] . '/es-e2e-overview.php'";

/** Remove the sample file, the sample account, and every kept result. */
function reset() {
	php( `
		require_once ABSPATH . 'wp-admin/includes/user.php';
		if (is_file(${ SAMPLE })) { unlink(${ SAMPLE }); }
		foreach (get_users(['search' => 'e2e-ov-*', 'search_columns' => ['user_login'], 'fields' => 'ID']) as $id) { wp_delete_user((int) $id); }
		foreach (['es_optimizer_uploads_scan', 'es_optimizer_support_checks', 'es_optimizer_meta_scan'] as $t) { delete_transient($t); }
		foreach (['es_optimizer_users_scan', 'es_optimizer_coupons_job', 'es_optimizer_content_scan', 'es_optimizer_images_scan', 'es_optimizer_missing_scan'] as $o) { delete_option($o); }
		foreach (['es_optimizer_core_scan', 'es_optimizer_exposed_scan'] as $o) { delete_site_option($o); }
		delete_site_transient('es_optimizer_plugins_check');
		echo wp_json_encode(true);
	` );
}

/**
 * Get a checksum of everything that the plugin has stored.
 *
 * @return {unknown} Checksum.
 */
function stored() {
	return php( `
		global $wpdb;
		echo wp_json_encode(md5(serialize($wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '%es\\_optimizer%' ORDER BY option_name", ARRAY_A))));
	` );
}

/**
 * Open the Overview, and read its findings.
 *
 * @param {import('@playwright/test').Page} page Page to use.
 * @return {Promise<Map<string, string[][]>>} For each heading without its number, the findings as [tool, text].
 */
async function findings( page ) {
	await page.goto( SETTINGS );
	const groups = await page.locator( '#wpbody-content .wrap ul.es-optimizer-overview' ).evaluateAll( ( lists ) => lists.map( ( list ) => [
		list.previousElementSibling.textContent.replace( / \(\d+\)$/, '' ),
		[ ...list.children ].map( ( item ) => [ item.querySelector( 'a' ).textContent, item.textContent.slice( item.querySelector( 'a' ).textContent.length ) ] ),
	] ) );
	return new Map( groups );
}

/**
 * Find what a group says about a tool.
 *
 * @param {Map<string, string[][]>} found Result of findings().
 * @param {string}                  group Heading of the group.
 * @param {string}                  tool  Name of the tool.
 * @return {string} Its texts, or an empty string.
 */
function about( found, group, tool ) {
	return ( found.get( group ) ?? [] ).filter( ( [ name ] ) => name === tool ).map( ( [ , text ] ) => text ).join( ' ' );
}

/**
 * Press a button of a tool, from the link on the Overview.
 *
 * @param {import('@playwright/test').Page} page   Page to use.
 * @param {string}                          tool   Name of the tool.
 * @param {RegExp}                          button Text of the button.
 */
async function press( page, tool, button ) {
	await page.goto( SETTINGS );
	await page.locator( 'ul.es-optimizer-overview a', { hasText: tool } ).first().click();
	await page.locator( '#wpbody-content .wrap h2', { hasText: tool } ).first().waitFor();
	await submitForm( page, page.getByRole( 'button', { name: button } ).first() );
}

// 1. The Overview opens first, from the menu and from the Plugins screen, and names the tools without a result.
async function first( { e, page } ) {
	await page.goto( `${ BASE }/wp-admin/plugins.php` );
	await page.locator( 'tr[data-plugin^="enginescript-site-optimizer/"] .row-actions a', { hasText: 'Settings' } ).click();
	await page.locator( 'a.nav-tab-active', { hasText: 'Overview' } ).waitFor();
	check( e, 'the Settings link of the plugin opens the Overview', await page.locator( 'a.nav-tab-active' ).getAttribute( 'aria-current' ) === 'page', page.url() );
	await page.locator( '#menu-settings .wp-submenu a', { hasText: 'Site Optimizer' } ).click();
	await page.locator( 'a.nav-tab-active', { hasText: 'Overview' } ).waitFor();
	check( e, 'so does the menu', page.url() === SETTINGS, page.url() );
	await tabHelp( page, e );

	const before = stored();
	const found = await findings( page );
	const unchecked = ( found.get( 'Not checked' ) ?? [] ).map( ( [ tool ] ) => tool );
	check( e, 'the tools without a result are named, and both checks of the Software Support page', unchecked.join( '|' ) === 'WordPress Files|Uploads Scan|Exposed Files|Software Support|Software Support|Users|Post Meta|Shortcodes & Blocks|Large Images|Missing Files', unchecked );
	check( e, 'the size of the autoloaded options is judged', /^The options that load on every page (?:take|are large:) \d.*B\. Site Health warns from 781\.3 KB\.$/.test( about( found, 'No problems found', 'Autoloaded Options' ) + about( found, 'Needs attention', 'Autoloaded Options' ) ), [ ...found ] );
	check( e, 'nothing else is there', [ ...found.keys() ].every( ( group ) => [ 'Needs attention', 'Not checked', 'No problems found' ].includes( group ) ), [ ...found.keys() ] );
	check( e, 'the page has no form', await page.locator( '#wpbody-content .wrap form' ).count() === 0 );
	const after = stored();
	check( e, 'opening it stores nothing and starts no scan', typeof before === 'string' && before === after, [ before, after ] );
	await axe( page, e, 'Overview without results' );
}

// 2. Each link opens the page of its tool.
async function links( { e, page } ) {
	await page.goto( SETTINGS );
	const entries = await page.locator( 'ul.es-optimizer-overview a' ).evaluateAll( ( nodes ) => nodes.map( ( node ) => [ node.textContent, node.href ] ) );
	const wrong = [];
	for ( const [ tool, address ] of entries ) {
		await page.goto( address );
		// A tab with one page has no second row; its heading names the tool.
		const current = await page.locator( 'nav[aria-label="Tools on this tab"] a[aria-current="page"], #wpbody-content .wrap h2' ).first().innerText();
		if ( current !== tool ) {
			wrong.push( [ tool, address, current ] );
		}
	}
	check( e, 'each link opens the page of its tool', entries.length >= 7 && wrong.length === 0, [ entries.length, wrong ] );
}

// 3. What the tools find on their own pages is on the Overview afterwards.
async function results( { e, page } ) {
	php( `
		file_put_contents(${ SAMPLE }, "<?php\\necho 'es-e2e sample';\\n");
		wp_insert_user(['user_login' => 'e2e-ov-bot', 'user_email' => 'e2e-ov-bot@mailinator.com', 'user_pass' => '${ PASSWORD }', 'role' => 'subscriber']);
		echo wp_json_encode(true);
	` );
	await press( page, 'Uploads Scan', /^Scan/ );
	await press( page, 'Users', /^Scan users$/ );
	await press( page, 'Post Meta', /^Scan / );
	const found = await findings( page );
	const time = / Checked \d{4}-\d{2}-\d{2} \d{2}:\d{2}\.$/;
	const uploads = about( found, 'Needs attention', 'Uploads Scan' );
	check( e, 'a PHP file in the uploads folder needs attention', uploads.includes( 'Can run on the server (1)' ) && time.test( uploads ), [ ...found ] );
	check( e, 'and is named first', /^(?:Uploads Scan|Software SupportThe makers)/.test( ( found.get( 'Needs attention' ) ?? [ [] ] )[ 0 ].join( '' ) ), found.get( 'Needs attention' ) );
	const users = about( found, 'Needs attention', 'Users' );
	check( e, 'so do accounts with signs of a bot, and none is named', /^\d+ accounts? (?:has|have) signs of a bot\./.test( users ) && time.test( users ) && ! ( await page.content() ).includes( 'e2e-ov-bot' ), users );
	const meta = about( found, 'Other results', 'Post Meta' );
	check( e, 'a scan of post meta is only named', meta.startsWith( 'The meta of these post types was scanned: ' ) && time.test( meta ), meta );
	check( e, 'these tools are no longer among the unchecked ones', ( found.get( 'Not checked' ) ?? [] ).map( ( [ tool ] ) => tool ).join( '|' ) === 'WordPress Files|Exposed Files|Software Support|Software Support|Shortcodes & Blocks|Large Images|Missing Files', found.get( 'Not checked' ) );
	await axe( page, e, 'Overview with results' );

	php( `unlink(${ SAMPLE }); echo wp_json_encode(true);` );
	await press( page, 'Uploads Scan', /^Scan again/ );
	const clean = await findings( page );
	check( e, 'after the file is gone and the folder is scanned again, no code is named', ! about( clean, 'Needs attention', 'Uploads Scan' ).includes( 'Can run on the server' ) && about( clean, 'Not checked', 'Uploads Scan' ) === '', [ ...clean ] );
}

// 4. On a phone, the longest texts wrap.
async function narrowScreen( { e, page } ) {
	php( `
		es_optimizer_load_admin_files();
		$scan = ['time' => time(), 'pending' => [['wp-admin', '']], 'counts' => ['changed' => 1284, 'unknown' => 1284, 'missing' => 1284]] + es_optimizer_uploads_new_scan();
		$plugins = array_map(static fn (array $plugin): array => ['version' => $plugin['version'], 'state' => 'closed', 'date' => '2026-01-01', 'reason' => 'security-issue', 'tested' => '', 'title' => ''], es_optimizer_plugins_installed());
		array_pop($plugins);
		set_site_transient('es_optimizer_plugins_check', ['time' => time(), 'plugins' => $plugins], 600);
		echo wp_json_encode(es_optimizer_core_save_scan($scan) && set_transient('es_optimizer_support_checks', ['time' => time(), 'results' => [es_optimizer_support_result('site_health', 'critical', 'A'), es_optimizer_support_result('woocommerce', 'recommended', 'B')]], 600));
	` );
	const found = await findings( page );
	check( e, 'an unfinished check is in both groups', about( found, 'Needs attention', 'WordPress Files' ).includes( '3,852 files in the folders of WordPress need a look: Changed (1,284), Not part of WordPress (1,284), Missing (1,284).' ) && about( found, 'Not checked', 'WordPress Files' ).startsWith( 'The check of the WordPress files is not finished.' ), [ ...found ] );
	check( e, 'so are the closed plugins, and one that was added later is not checked', /Closed on WordPress[.]org: [1-9][0-9]*[.] Without an update for two years: 0[.]/.test( about( found, 'Needs attention', 'Software Support' ) ) && about( found, 'Not checked', 'Software Support' ).startsWith( '1 plugin was added or updated after the last check of the plugins.' ), [ ...found ] );
	check( e, 'the kept tests of Site Health are counted', about( found, 'Needs attention', 'Software Support' ).includes( 'Critical issues (1), Recommended improvements (1)' ), [ ...found ] );

	const size = page.viewportSize();
	for ( const width of [ 320, 600 ] ) {
		await page.setViewportSize( { width, height: 800 } );
		const overflow = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
		check( e, `at ${ width } pixels, the page does not scroll sideways`, overflow <= 0, overflow );
	}
	await page.setViewportSize( size );
}

const STEPS = [ first, links, results, narrowScreen ];

async function run( e, launcher ) {
	reset();
	await browse( 'overview', e, launcher, STEPS );
	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'overview',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
