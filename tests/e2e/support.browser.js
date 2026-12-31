/*
 * Browser test of the Software Support page on a disposable WordPress site, in Chromium, Firefox, and WebKit,
 * and of what the plugin adds to the Site Health screen.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=support`;
const STATES = new Set( [ 'Support has ended', 'Its makers no longer support it, but your system may', 'Support ends soon', 'Supported: security fixes', 'Supported', 'Newer than the list' ] );

/** Remove the results of the last run. */
function reset() {
	php( "delete_transient('es_optimizer_support_checks'); echo wp_json_encode(true);" );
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
	check( e, 'the page says how old its list is', /Date of the list: 20[0-9]{2}-[0-9]{2}-[0-9]{2}\. Source: endoflife\.date\./.test( await page.locator( '.es-optimizer-support-notes' ).innerText() ) );
	check( e, 'nothing has been checked yet', ( await results( page ) ).length === 0 && ( await page.locator( '.es-optimizer-support-checks' ).innerText() ).includes( 'The checks have not been run here yet.' ) );
	await axe( page, e, 'Software Support' );
	await narrowList( page, e, 'Software Support' );
}

// 2. The button runs the checks of Site Health and WooCommerce, and shows each result once.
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

	// The screen of Site Health also has the plugin's own test, which this page shows as its list of software.
	await page.goto( `${ BASE }/wp-admin/site-health.php` );
	const screen = await page.evaluate( () => globalThis.SiteHealth.site_status.direct.length + globalThis.SiteHealth.site_status.async.length );
	const count = found.filter( ( text ) => text.startsWith( 'Site Health: ' ) ).length;
	check( e, 'every test on the screen of Site Health has a result', count === screen - 1, [ count, screen ] );

	await page.goto( TAB );
	check( e, 'the results are kept', ( await results( page ) ).length === found.length && ( await page.locator( '.es-optimizer-support-checks' ).innerText() ).includes( 'Last run: ' ) );
}

// 3. The links lead to the pages on which WordPress and WooCommerce show the checks themselves.
async function links( { e, page } ) {
	for ( const [ link, heading ] of [ [ 'Open Site Health', 'Site Health' ], [ 'Open the status page of WooCommerce', 'WordPress environment' ] ] ) {
		await page.goto( TAB );
		await page.getByRole( 'link', { name: link } ).click();
		await page.locator( 'h1, h2', { hasText: heading } ).first().waitFor( { state: 'attached' } );
		check( e, `"${ link }" opens that page`, ! page.url().includes( 'es-optimizer-settings' ), page.url() );
	}
}

// 4. Site Health has the plugin's test, on its screen and in its weekly run, and links to the Autoloaded Options page.
async function siteHealth( { e, page } ) {
	await page.goto( `${ BASE }/wp-admin/site-health.php` );
	const own = page.locator( '#wpbody-content' ).getByText( /No server software is known to be without support|Some server software gets no more security fixes/ );
	await own.first().waitFor( { state: 'attached' } );
	check( e, 'the Site Health screen shows the test once', await own.count() === 1 );

	const later = php( "echo wp_json_encode(WP_Site_Health::get_tests()['direct']['es_optimizer_software']['test'](strtotime('2040-01-01')));" );
	check( e, 'outside the admin area it answers too, and warns when support has ended', later.status === 'critical' && /PHP [0-9.]+, MariaDB [0-9.]+/.test( later.description ), later );
	const actions = php( "add_filter('site_status_autoloaded_options_size_limit', static fn (): int => 1); echo wp_json_encode(WP_Site_Health::get_instance()->get_test_autoloaded_options());" );
	check( e, 'its warning about autoloaded options links to the page', actions.status === 'critical' && actions.actions.includes( 'tab=autoload' ), actions );

	php( "delete_transient('health-check-site-status-result'); echo wp_json_encode(true);" );
	wp( 'cron', 'event', 'run', 'wp_site_health_scheduled_check' );
	const counts = php( "echo wp_json_encode(json_decode((string) get_transient('health-check-site-status-result'), true));" );
	check( e, 'the weekly run of Site Health finishes', counts && counts.good > 0, counts );
}

// 5. Opening the page asks no other server, and neither do the checks of WooCommerce.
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

const STEPS = [ software, checks, links, siteHealth, requests ];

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
