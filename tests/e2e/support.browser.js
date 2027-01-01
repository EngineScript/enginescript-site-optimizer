/*
 * Browser test of the Software Support page on a disposable WordPress site, in Chromium, Firefox, and WebKit,
 * and of what the plugin adds to the Site Health screen.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=support`;
const LIST = '.es-optimizer-plugins .wp-list-table';
// Plugins that only consist of a header: the folder, the name, and where the updates come from. WordPress.org
// closed the first two in 2020 and 2021, and the third had its last update in 2017.
const SAMPLES = [
	[ 'display-widgets', 'Display Widgets', '' ],
	[ 'contact-form-7-datepicker', 'Öffnungszeiten der Donaudampfschifffahrtsgesellschaft "Söhne" & <b>Töchter</b>', '' ],
	[ 'monster-widget', 'Monster Widget', '' ],
	[ 'timthumb-vulnerability-scanner', 'Paid Sample', 'https://example.com/paid-sample' ],
	[ 'es-e2e-private', 'Private Sample', '' ],
];
const STATES = new Set( [ 'Support has ended', 'Its makers no longer support it, but your system may', 'Support ends soon', 'Supported: security fixes', 'Supported', 'Newer than the list' ] );

/**
 * Write sample plugins.
 *
 * @param {string[][]} samples Folder, name, and address of the updates of each.
 */
function plant( samples ) {
	php( `
		foreach (json_decode(base64_decode('${ Buffer.from( JSON.stringify( samples ), 'utf8' ).toString( 'base64' ) }')) as [$folder, $name, $address]) {
			wp_mkdir_p(WP_PLUGIN_DIR . "/$folder");
			file_put_contents(WP_PLUGIN_DIR . "/$folder/es-e2e.php", "<?php\n/*\nPlugin Name: $name\nVersion: 1.0\nUpdate URI: $address\n*/\n");
		}
		echo wp_json_encode(true);
	` );
}

/**
 * Remove sample plugins. A folder that has other files stays.
 *
 * @param {string[]} folders Folders.
 */
function remove( folders ) {
	php( `
		foreach (${ JSON.stringify( folders ) } as $folder) {
			if (is_file(WP_PLUGIN_DIR . "/$folder/es-e2e.php")) { unlink(WP_PLUGIN_DIR . "/$folder/es-e2e.php"); rmdir(WP_PLUGIN_DIR . "/$folder"); }
		}
		echo wp_json_encode(true);
	` );
}

/** Remove the results of the last run, and the sample plugins. */
function reset() {
	php( "delete_transient('es_optimizer_support_checks'); delete_site_transient('es_optimizer_plugins_check'); echo wp_json_encode(true);" );
	remove( [ ...SAMPLES.map( ( [ folder ] ) => folder ), 'es-e2e-later' ] );
}

/**
 * Read the cells of a row of the list.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string}                          name Name of the software.
 * @return {Promise<string[]>} Version, support, and dates.
 */
async function cells( page, name ) {
	const row = page.locator( `tr:has(td.column-software strong:text-is(${ JSON.stringify( name ) }))` );
	return ( await row.count() ) === 1 ? row.locator( 'td:not(.column-primary)' ).allTextContents() : [];
}

/**
 * Read the results on the page.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<string[]>} Names of the results, each with the program that checked it.
 */
async function results( page ) {
	const texts = await page.locator( '.es-optimizer-support-checks' ).locator( 'details.es-optimizer-result > summary, li, > p' ).allTextContents();
	return texts.filter( ( text ) => /^(?:Site Health|WooCommerce): /.test( text ) );
}

// 1. The page is on the Security tab, and shows the versions that the server really has.
async function software( { e, page } ) {
	await page.goto( `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings` );
	await page.locator( 'a.nav-tab', { hasText: 'Security' } ).click();
	await page.locator( 'nav[aria-label="Tools on this tab"] a', { hasText: 'Software Support' } ).click();
	await page.locator( '#wpbody-content .wrap h2', { hasText: 'Server software' } ).waitFor();
	check( e, 'the second row of the Security tab opens the page', page.url().includes( 'tab=support' ) );
	await tabHelp( page, e );

	const real = php( "echo wp_json_encode(['php' => PHP_VERSION, 'db' => $GLOBALS['wpdb']->db_server_info()]);" );
	const [ version, state, dates ] = await cells( page, 'PHP' );
	check( e, 'the version of PHP is right, with its support and dates', version === real.php && STATES.has( state ) && /[0-9]{4}-[0-9]{2}-[0-9]{2}/.test( dates ), [ version, state, dates ] );
	const [ databaseVersion, databaseState ] = await cells( page, 'MariaDB' );
	check( e, 'the version of the database is right', real.db.includes( `${ databaseVersion }-MariaDB` ) && STATES.has( databaseState ), [ databaseVersion, databaseState, real.db ] );
	const [ serverVersion ] = await cells( page, 'Apache HTTP Server' );
	check( e, 'the web server is recognized', /^[0-9]+\.[0-9]+\.[0-9]+$/.test( serverVersion ), serverVersion );
	const [ systemVersion, systemState ] = await cells( page, 'Debian GNU/Linux' );
	check( e, 'the operating system is recognized', /^[0-9]+$/.test( systemVersion ) && STATES.has( systemState ), [ systemVersion, systemState ] );
	check( e, 'the page says how old its list is', /Date of the list: 20[0-9]{2}-[0-9]{2}-[0-9]{2}\. Source: endoflife\.date\./.test( await page.locator( '.es-optimizer-support-notes' ).first().innerText() ) );
	check( e, 'nothing has been checked yet', ( await results( page ) ).length === 0 && ( await page.locator( '.es-optimizer-support-checks' ).innerText() ).includes( 'The checks have not been run here yet.' ) );
	await axe( page, e, 'Software Support' );
	await narrowList( page, e, 'Software Support' );
}

// 2. The button for the plugins asks WordPress.org about them, and the list names the closed and the abandoned ones.
async function plugins( { e, page } ) {
	plant( SAMPLES );
	await page.goto( TAB );
	const section = page.locator( '.es-optimizer-plugins' );
	check( e, 'the plugins have not been checked yet', ( await section.innerText() ).includes( 'The plugins have not been checked in the last 30 days.' ) && ( await page.locator( LIST ).count() ) === 0 );
	check( e, 'the page says what the button sends', ( await section.innerText() ).includes( 'This sends the folder names of your plugins to WordPress.org.' ) );
	await submitForm( page, page.locator( 'input[type="submit"][value="Check the plugins"]' ) );
	check( e, 'the page says that the plugins have been checked', ( await page.locator( '.wrap .notice-success' ).allInnerTexts() ).join( ' ' ).includes( 'The plugins have been checked.' ), await page.locator( '.wrap .notice' ).allInnerTexts() );

	const rows = await page.locator( `${ LIST } tbody tr` ).evaluateAll( ( nodes ) => nodes.map( ( row ) => [ row.querySelector( 'strong' ).textContent, ...[ ...row.querySelectorAll( '.column-standing, .column-details' ) ].map( ( cell ) => cell.textContent ) ] ) );
	const names = rows.map( ( [ name ] ) => name );
	check( e, 'the one closed for its security comes first, then the other closed one, then the old one', names.join( '|' ) === 'Display Widgets|Öffnungszeiten der Donaudampfschifffahrtsgesellschaft "Söhne" & Töchter|Monster Widget', names );
	const [ closed = [], other = [], old = [] ] = rows;
	check( e, 'the list says when and why a plugin was closed', closed[ 1 ] === 'Closed on WordPress.org' && closed[ 2 ] === 'Closed on 2021-01-30. Reason: a security problem.', closed );
	check( e, 'another plugin with the same folder name is told apart', other[ 1 ] === 'Closed on WordPress.org' && other[ 2 ]?.includes( 'WordPress.org calls it "Contact Form 7 Datepicker"' ), other );
	check( e, 'the old one has its last update and the version it was tested with', old[ 1 ] === 'No update for two years' && /^Last update on 2017-11-10[.] Tested up to WordPress 4[.]9/.test( old[ 2 ] ), old );
	const lists = new Map( await section.locator( 'details.es-optimizer-result' ).evaluateAll( ( nodes ) => nodes.map( ( node ) => [ node.querySelector( 'summary' ).textContent.replace( / [(][0-9]+[)]$/, '' ), [ ...node.querySelectorAll( 'li' ) ].map( ( item ) => item.textContent ) ] ) ) );
	check( e, 'the plugins that WordPress.org does not have are named apart', [ 'Paid Sample', 'Private Sample' ].every( ( name ) => lists.get( 'Cannot be checked' )?.includes( name ) ), [ ...lists ] );
	check( e, 'and so are the ones with updates', lists.get( 'Updated in the last two years' )?.includes( 'WooCommerce' ), [ ...lists ] );
	const addresses = await page.locator( `${ LIST } tbody tr` ).first().locator( '.column-more a' ).evaluateAll( ( nodes ) => nodes.map( ( node ) => node.href ) );
	check( e, 'its links lead to WordPress.org and to a search', addresses.join( ' ' ) === 'https://wordpress.org/plugins/display-widgets/ https://www.google.com/search?q=%22Display%20Widgets%22%20WordPress%20plugin', addresses );
	check( e, 'it has no button that removes a plugin', await section.locator( 'input[type="submit"], button:not(.toggle-row)' ).count() === 1 && await section.getByRole( 'link', { name: 'Open the Plugins page' } ).count() === 1 );
	await axe( page, e, 'the list of plugins' );
	await narrowList( page, e, 'the list of plugins', LIST );

	// The result stays when the plugins change: a removed one is gone, and a new one has no result.
	remove( [ 'display-widgets' ] );
	plant( [ [ 'es-e2e-later', 'Later Sample', '' ] ] );
	await page.goto( TAB );
	check( e, 'a deleted plugin leaves the list', ( await page.locator( `${ LIST } tbody tr` ).count() ) === 2 );
	check( e, 'a plugin that was added later is named', ( await section.innerText() ).includes( 'Added or updated after this check: Later Sample.' ) );
}

// 3. The button runs the checks of Site Health and WooCommerce, and shows each result once.
async function checks( { e, page } ) {
	await page.goto( TAB );
	await submitForm( page, page.locator( 'input[type="submit"][value="Run the checks"]' ) );
	check( e, 'the page says that the checks have run', ( await page.locator( '.wrap .notice-success' ).allInnerTexts() ).join( ' ' ).includes( 'The checks have run.' ) );

	const found = await results( page );
	check( e, 'Site Health says what it says on its own screen', found.some( ( text ) => /Your version of WordPress \([^)]+\) is up to date|WordPress update available/.test( text ) ), found.slice( 0, 5 ) );
	check( e, 'WooCommerce has results', [ 'can write its logs', 'data of WooCommerce is up to date', 'page "Checkout" is set up' ].every( ( part ) => found.some( ( text ) => text.startsWith( 'WooCommerce: ' ) && text.includes( part ) ) ), found.filter( ( text ) => text.startsWith( 'WooCommerce: ' ) ) );
	check( e, 'the page for the terms, which a store may do without, is not reported', ! found.some( ( text ) => text.includes( 'Terms' ) ) );
	const https = found.filter( ( text ) => /secure connection|not use HTTPS/.test( text ) && text.includes( 'tore' ) );
	check( e, 'the missing HTTPS of the store is reported once', https.length === 1, https );

	const first = page.locator( 'h3 + details.es-optimizer-result' ).first();
	check( e, 'an explanation is closed at first', ! ( await first.locator( '.description' ).isVisible() ) );
	await first.locator( 'summary' ).click();
	check( e, 'and opens on a click', await first.locator( '.description' ).isVisible() );
	await axe( page, e, 'the results' );

	const size = page.viewportSize();
	await page.setViewportSize( { width: 320, height: 800 } );
	const overflow = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
	check( e, 'the results do not scroll sideways on a phone', overflow <= 0, overflow );
	await page.setViewportSize( size );

	// The screen of Site Health also has the plugin's own two tests, which this page shows as its lists.
	await page.goto( `${ BASE }/wp-admin/site-health.php` );
	const screen = await page.evaluate( () => globalThis.SiteHealth.site_status.direct.length + globalThis.SiteHealth.site_status.async.length );
	const count = found.filter( ( text ) => text.startsWith( 'Site Health: ' ) ).length;
	check( e, 'every test on the screen of Site Health has a result', count === screen - 2, [ count, screen ] );

	await page.goto( TAB );
	check( e, 'the results are kept', ( await results( page ) ).length === found.length && ( await page.locator( '.es-optimizer-support-checks' ).innerText() ).includes( 'Last run: ' ) );
}

// 4. The links lead to the pages on which WordPress and WooCommerce show the checks themselves.
async function links( { e, page } ) {
	for ( const [ link, heading ] of [ [ 'Open Site Health', 'Site Health' ], [ 'Open the status page of WooCommerce', 'WordPress environment' ] ] ) {
		await page.goto( TAB );
		await page.getByRole( 'link', { name: link } ).click();
		await page.locator( 'h1, h2', { hasText: heading } ).first().waitFor( { state: 'attached' } );
		check( e, `"${ link }" opens that page`, ! page.url().includes( 'es-optimizer-settings' ), page.url() );
	}
}

// 5. Site Health has the plugin's tests, on its screen and in its weekly run, and links to the Autoloaded Options page.
async function siteHealth( { e, page } ) {
	await page.goto( `${ BASE }/wp-admin/site-health.php` );
	const own = page.locator( '#wpbody-content' ).getByText( /No server software is known to be without support|Some server software gets no more security fixes/ );
	await own.first().waitFor( { state: 'attached' } );
	check( e, 'the Site Health screen shows the test once', await own.count() === 1 );
	check( e, 'and the one of the plugins, with their names', await page.locator( '#wpbody-content' ).getByText( 'Some plugins are closed or abandoned' ).count() === 1 && await page.locator( '#wpbody-content' ).getByText( 'Monster Widget' ).count() === 1 );

	const later = php( "echo wp_json_encode(WP_Site_Health::get_tests()['direct']['es_optimizer_software']['test'](strtotime('2040-01-01')));" );
	check( e, 'outside the admin area it answers too, and warns when support has ended', later.status === 'critical' && /PHP [0-9.]+, MariaDB [0-9.]+/.test( later.description ), later );
	const actions = php( "add_filter('site_status_autoloaded_options_size_limit', static fn (): int => 1); echo wp_json_encode(WP_Site_Health::get_instance()->get_test_autoloaded_options());" );
	check( e, 'its warning about autoloaded options links to the page', actions.status === 'critical' && actions.actions.includes( 'tab=autoload' ), actions );

	php( "delete_transient('health-check-site-status-result'); echo wp_json_encode(true);" );
	wp( 'cron', 'event', 'run', 'wp_site_health_scheduled_check' );
	const counts = php( "echo wp_json_encode(json_decode((string) get_transient('health-check-site-status-result'), true));" );
	check( e, 'the weekly run of Site Health finishes', counts && counts.good > 0, counts );
}

// 6. Opening the page asks no other server, and neither do the checks of WooCommerce.
async function requests( { e } ) {
	const asked = php( `
		wp_set_current_user(1);
		es_optimizer_load_admin_files();
		$asked = [];
		add_filter('pre_http_request', static function (mixed $answer, array $args, string $url) use (&$asked): array {
			$asked[] = $url;
			return ['headers' => [], 'body' => '', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
		}, 10, 3);
		ob_start();
		es_optimizer_support_render_tab();
		$page = ob_get_clean();
		$results = es_optimizer_support_run_woocommerce();
		echo wp_json_encode(['asked' => $asked, 'page' => strlen($page), 'results' => count($results)]);
	` );
	check( e, 'no other server is asked', asked.asked.length === 0 && asked.page > 1000 && asked.results > 3, asked );
}

const STEPS = [ software, plugins, checks, links, siteHealth, requests ];

async function run( e, launcher ) {
	reset();
	await browse( 'support', e, launcher, STEPS );
	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'support',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
