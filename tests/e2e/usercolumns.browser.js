/*
 * Browser test of the two columns on WordPress's list of users on a disposable WordPress site, in Chromium,
 * Firefox, and WebKit: the settings, the sorting, and the numbers of orders with WooCommerce's own order tables
 * and with orders stored as posts.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const crypto = require( 'node:crypto' );
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, fillLogin, axe, browse, pluginLogLines, runEngines } = require( './lib.js' );

const USERS = `${ BASE }/wp-admin/users.php?s=es-e2e-`;
const SERVICES = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=services`;
const PASSWORD = crypto.randomBytes( 18 ).toString( 'base64url' );
const DATE = 'es_optimizer_registered';
const ORDERS = 'es_optimizer_orders';

// WooCommerce does not change the storage while one holds orders that the other does not have, which is so here.
const ANY_TIME = "add_filter('wc_allow_changing_orders_storage_while_sync_is_pending', '__return_true');";

/** Remove the accounts, the orders, and the role of the last run, and put the site's options back. */
function reset() {
	php( `
		global $wpdb;
		${ ANY_TIME }
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach (['no', 'yes'] as $own) {
			update_option('woocommerce_custom_orders_table_enabled', $own);
			$status = [...array_keys(wc_get_order_statuses()), 'wc-checkout-draft', 'trash'];
			foreach (wc_get_orders(['billing_email' => 'es-e2e@example.invalid', 'limit' => -1, 'status' => $status, 'type' => 'shop_order']) as $order) { $order->delete(true); }
		}
		foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'es-e2e-%'") as $id) { wp_delete_user((int) $id); }
		remove_role('es_e2e_lister');
		update_option('timezone_string', '');
		update_option('date_format', 'F j, Y');
		delete_option('es_optimizer_options');
		delete_user_meta(1, 'manageuserscolumnshidden');
		echo wp_json_encode(true);
	` );
}

/**
 * Add the accounts. Two were made in the same second, and the first one just before midnight in London.
 *
 * @return {unknown} True when the site is prepared.
 */
function plant() {
	return php( `
		update_option('timezone_string', 'Pacific/Auckland');
		update_option('date_format', 'Y/m/d');
		// WooCommerce keeps accounts that cannot write posts out of the admin area.
		add_role('es_e2e_lister', 'Lister', ['read' => true, 'edit_posts' => true, 'list_users' => true]);
		$accounts = ['zoe' => ['2023-05-05 08:00:00', 'customer'], 'bea' => ['2023-05-05 08:00:00', 'customer'], 'amy' => ['2024-02-29 23:59:59', 'customer'], 'max' => ['2022-01-01 08:00:00', 'customer'], 'shop' => ['2021-01-01 08:00:00', 'shop_manager'], 'lister' => ['2020-01-01 08:00:00', 'es_e2e_lister']];
		$ids = [];
		foreach ($accounts as $login => [$date, $role]) {
			$ids[] = wp_insert_user(['user_login' => 'es-e2e-' . $login, 'user_pass' => '${ PASSWORD }', 'user_email' => $login . '@example.invalid', 'role' => $role, 'user_registered' => $date]);
		}
		echo wp_json_encode([] === array_filter($ids, 'is_wp_error'));
	` );
}

/**
 * Choose where WooCommerce keeps orders, and add some there: three that count for Amy and five that do not, and one
 * each for Bea and Max.
 *
 * @param {boolean} own Whether WooCommerce keeps orders in its own tables.
 * @return {unknown} True when WooCommerce uses the storage.
 */
function addOrders( own ) {
	return php( `
		${ ANY_TIME }
		add_filter('pre_wp_mail', '__return_true');
		update_option('woocommerce_custom_orders_table_enabled', '${ own ? 'yes' : 'no' }');
		$add = static function (string $login, string $status): WC_Order {
			$order = new WC_Order();
			$order->set_customer_id($login === '' ? 0 : get_user_by('login', 'es-e2e-' . $login)->ID);
			$order->set_billing_email('es-e2e@example.invalid');
			$order->set_total(10);
			$order->set_status($status);
			$order->save();
			return $order;
		};
		foreach ([['amy', 'completed'], ['amy', 'pending'], ['amy', 'checkout-draft'], ['amy', 'checkout-draft'], ['amy', 'checkout-draft'], ['bea', 'processing'], ['max', 'cancelled'], ['', 'completed']] as [$login, $status]) { $add($login, $status); }
		$add('amy', 'completed')->delete(false);
		wc_create_refund(['order_id' => $add('amy', 'completed')->get_id(), 'amount' => 5]);
		echo wp_json_encode(\\Automattic\\WooCommerce\\Utilities\\OrderUtil::custom_orders_table_usage_is_enabled() === ${ own });
	` );
}

/**
 * Read the list: the name of each account, and its two cells.
 *
 * @param {import('@playwright/test').Page} page Page with the list of users.
 * @return {Promise<string[]>} "name|date|orders" by row; a column that is missing is empty.
 */
function rows( page ) {
	return page.locator( '.wp-list-table.users tbody tr' ).evaluateAll( ( nodes, columns ) => nodes.map( ( row ) => [
		row.querySelector( '.column-username strong' ).innerText.trim().replace( 'es-e2e-', '' ),
		...columns.map( ( column ) => row.querySelector( `td.column-${ column }` )?.querySelector( '[aria-hidden]' )?.textContent ?? row.querySelector( `td.column-${ column }` )?.textContent ?? '' ),
	].join( '|' ) ), [ DATE, ORDERS ] );
}

/**
 * Click a heading, and wait for the sorted list.
 *
 * @param {import('@playwright/test').Page} page   Page with the list of users.
 * @param {string}                          column Column ID.
 * @return {Promise<string[]>} The rows.
 */
async function sortBy( page, column ) {
	await submitForm( page, page.locator( `thead #${ column } a` ) );
	return rows( page );
}

/**
 * Compare two lists.
 *
 * @param {string[]} one   List.
 * @param {string[]} other List.
 * @return {boolean} Whether they are the same.
 */
function same( one, other ) {
	return JSON.stringify( one ) === JSON.stringify( other );
}

// 1. The columns are there once the settings are on, and the list stays as WordPress has it before.
async function settings( { e, page } ) {
	await page.goto( USERS );
	const headings = await page.locator( '.wp-list-table.users thead th' ).count();
	check( e, 'without the settings the list has neither column', await page.locator( `thead #${ DATE }, thead #${ ORDERS }` ).count() === 0 );

	await page.goto( SERVICES );
	for ( const option of [ 'show_user_registered', 'show_user_orders' ] ) {
		const box = page.locator( `#es_optimizer_field_${ option }` );
		check( e, `${ option } is off at first`, ! await box.isChecked() );
		await box.check();
	}
	await submitForm( page, page.locator( '#submit' ) );
	const saved = php( "echo wp_json_encode(array_keys(array_filter(get_option('es_optimizer_options'))));" );
	check( e, 'both settings are saved, alone', same( [ ...saved ].sort(), [ 'show_user_orders', 'show_user_registered' ] ), saved );

	await page.goto( USERS );
	check( e, 'the list has two columns more', await page.locator( '.wp-list-table.users thead th' ).count() === headings + 2 );
}

// 2. Sorted by date, with the accounts of the same second by username. The date is in the site's timezone and format.
async function dates( { e, page } ) {
	await page.goto( USERS );
	const newest = ( await sortBy( page, DATE ) ).map( ( row ) => row.split( '|' ).slice( 0, 2 ).join( '|' ) );
	const expected = [ 'amy|2024/03/01', 'bea|2023/05/05', 'zoe|2023/05/05', 'max|2022/01/01', 'shop|2021/01/01', 'lister|2020/01/01' ];
	check( e, 'the first click shows the newest accounts first', same( newest, expected ), newest );
	check( e, 'the heading says how the list is sorted', await page.locator( `thead #${ DATE }` ).getAttribute( 'aria-sort' ) === 'descending' );
	const oldest = ( await sortBy( page, DATE ) ).map( ( row ) => row.split( '|' )[ 0 ] );
	check( e, 'the second click shows the oldest first', same( oldest, [ 'lister', 'shop', 'max', 'bea', 'zoe', 'amy' ] ), oldest );
}

/**
 * Check the numbers of orders, their sorting, and their links with one order storage.
 *
 * @param {Object}                          context      Engine and page.
 * @param {string}                          context.e    Browser engine.
 * @param {import('@playwright/test').Page} context.page Page.
 * @param {boolean}                         own          Whether WooCommerce keeps orders in its own tables.
 */
async function orders( { e, page }, own ) {
	const label = own ? 'own tables' : 'posts';
	const uses = addOrders( own );
	check( e, `${ label }: WooCommerce uses this storage`, uses === true, uses );
	await page.goto( USERS );
	const most = ( await sortBy( page, ORDERS ) ).map( ( row ) => row.replace( /\|.*\|/, '|' ) );
	check( e, `${ label }: the first click shows the most orders first, and accounts without orders too`, same( most, [ 'amy|3', 'bea|1', 'max|1', 'lister|0', 'shop|0', 'zoe|0' ] ), most );
	const least = ( await sortBy( page, ORDERS ) ).map( ( row ) => row.split( '|' )[ 0 ] );
	check( e, `${ label }: the second click shows the fewest first`, same( least, [ 'lister', 'shop', 'zoe', 'bea', 'max', 'amy' ] ), least );
	check( e, `${ label }: an account without orders has no link`, await page.locator( 'tr', { has: page.locator( 'strong', { hasText: 'es-e2e-zoe' } ) } ).locator( `td.column-${ ORDERS } a` ).count() === 0 );

	const link = page.locator( 'tr', { has: page.locator( 'strong', { hasText: 'es-e2e-amy' } ) } ).locator( `td.column-${ ORDERS } a` );
	check( e, `${ label }: the link says what it leads to`, await link.locator( '.screen-reader-text' ).textContent() === '3 orders of this customer' );
	await submitForm( page, link );
	const listed = await page.locator( '.wp-list-table tbody tr:not(.no-items)' ).count();
	check( e, `${ label }: the link opens as many orders as the number says`, page.url().includes( own ? 'page=wc-orders' : 'edit.php' ) && listed === 3, [ page.url(), listed ] );
}

// 3. Orders in WooCommerce's own tables.
async function ordersInTables( context ) {
	await orders( context, true );
}

// 4. Orders stored as posts.
async function ordersInPosts( context ) {
	await orders( context, false );
}

// 5. Each person can hide a column. On a phone a row shows its first cell, and a button opens the others.
async function screens( { e, page } ) {
	await page.goto( USERS );
	await axe( page, e, 'the list of users', '.wp-list-table' );
	await page.locator( '#show-settings-link' ).click();
	await page.locator( `#${ DATE }-hide` ).uncheck();
	await page.locator( `thead #${ DATE }` ).waitFor( { state: 'hidden' } );
	check( e, 'Screen Options hide one column and leave the other', await page.locator( `thead #${ ORDERS }` ).isVisible() );
	await page.locator( `#${ DATE }-hide` ).check();

	await page.setViewportSize( { width: 320, height: 800 } );
	const row = page.locator( '.wp-list-table.users tbody tr' ).first();
	const cell = row.locator( `td.column-${ ORDERS }` );
	check( e, 'a phone shows the first cell alone', ! await cell.isVisible() );
	await row.locator( '.toggle-row' ).click();
	const name = await cell.evaluate( ( node ) => globalThis.getComputedStyle( node, '::before' ).content );
	check( e, 'its button opens the cells, with their names', await cell.isVisible() && name === '"Orders"', name );
	const overflow = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
	check( e, 'the page does not scroll sideways', overflow <= 0, overflow );
	await page.setViewportSize( { width: 1280, height: 720 } );
}

// 6. The number of orders is for people who may edit orders, and its sorting too.
async function rights( { e, page } ) {
	for ( const [ login, sees ] of [ [ 'es-e2e-shop', true ], [ 'es-e2e-lister', false ] ] ) {
		const context = await page.context().browser().newContext();
		const other = await context.newPage();
		await fillLogin( other, login, PASSWORD );
		await submitForm( other, other.locator( '#wp-submit' ) );
		await other.goto( `${ USERS }&orderby=${ ORDERS }&order=desc` );
		const list = await rows( other );
		const first = list[ 0 ]?.split( '|' );
		check( e, `${ login }: the column and its sorting are ${ sees ? 'there' : 'not there' }`, list.length === 6 && first[ 1 ] !== '' && ( sees ? first[ 0 ] === 'amy' && first[ 2 ] === '3' : first[ 0 ] !== 'bea' && first[ 2 ] === '' ), list );
		await context.close();
	}
}

// 7. Without WooCommerce the column of orders goes, and an old bookmark still opens the list.
async function withoutWooCommerce( { e, page } ) {
	wp( 'plugin', 'deactivate', 'woocommerce' );
	try {
		await page.goto( `${ USERS }&orderby=${ ORDERS }&order=desc` );
		const list = await rows( page );
		check( e, 'without WooCommerce only the date is left', list.length === 6 && list.every( ( row ) => /\|\d{4}\/\d{2}\/\d{2}\|$/.test( row ) ), list );
	} finally {
		wp( 'plugin', 'activate', 'woocommerce' );
	}
}

const STEPS = [ settings, dates, ordersInTables, ordersInPosts, screens, rights, withoutWooCommerce ];

async function run( e, launcher ) {
	reset();
	const planted = plant();
	check( e, 'the site is prepared', planted === true, planted );
	await browse( 'usercolumns', e, launcher, STEPS );

	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'usercolumns',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
