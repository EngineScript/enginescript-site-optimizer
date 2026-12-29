/*
 * Browser test of the Used Coupons tab on a disposable WordPress site with WooCommerce, in
 * Chromium, Firefox, and WebKit. See tests/e2e/README.md for how to run it.
 * The environment variables are described in tests/e2e/README.md.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const SETTINGS = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings`;
const TAB = `${ SETTINGS }&tab=coupons`;

/** Remove every test coupon, the orders that used one, the job, and any scheduled batch. */
function reset() {
	php( `
		global $wpdb;
		foreach (wc_get_orders(['limit' => -1, 'status' => 'any']) as $o) {
			foreach ($o->get_items('coupon') as $item) {
				if (str_starts_with($item->get_code(), 'e2e-')) { $o->delete(true); break; }
			}
		}
		foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'shop_coupon' AND post_title LIKE 'e2e-%'") as $id) { wp_delete_post((int) $id, true); }
		if (function_exists('es_optimizer_coupons_unschedule')) { es_optimizer_coupons_unschedule(); }
		delete_option('es_optimizer_coupons_job');
		delete_option('es_optimizer_coupons_job_ids');
		delete_option('es_optimizer_coupons_lock');
		delete_option('es_test_hold_queue');
		echo wp_json_encode(true);
	` );
}

/**
 * Add coupons: each entry is [code, usage limit, usage count, status, expiry as a strtotime() text or ''].
 *
 * @param {Array<Array<string|number>>} coupons Coupons to add.
 */
function seed( coupons ) {
	php( `
		foreach (json_decode(${ JSON.stringify( JSON.stringify( coupons ) ) }, true) as $entry) {
			[$code, $limit, $count, $status] = $entry;
			$c = new WC_Coupon();
			$c->set_code($code);
			$c->set_usage_limit($limit);
			$c->set_usage_count($count);
			if (! empty($entry[4])) { $c->set_date_expires(strtotime($entry[4])); }
			$c->set_discount_type('percent');
			$c->set_amount(10);
			$id = $c->save();
			if ('trash' === $status) { wp_trash_post($id); }
		}
		echo wp_json_encode(true);
	` );
}

/**
 * Add an order that used a coupon, dated in the past.
 *
 * @param {string} code Coupon code.
 * @param {string} when Date, as strtotime() reads it, such as "-1 year".
 */
function order( code, when ) {
	php( `
		$o = wc_create_order();
		$l = new WC_Order_Item_Coupon();
		$l->set_code(${ JSON.stringify( code ) });
		$l->set_discount(1);
		$o->add_item($l);
		$o->set_date_created(strtotime(${ JSON.stringify( when ) }));
		$o->save();
		echo wp_json_encode(true);
	` );
}

/**
 * Read the status of each test coupon.
 *
 * @return {Object<string, string>} Post status by code; a deleted coupon is missing.
 */
function statuses() {
	return php( `
		global $wpdb;
		$rows = $wpdb->get_results("SELECT post_title, post_status FROM {$wpdb->posts} WHERE post_type = 'shop_coupon' AND post_title LIKE 'e2e-%'", ARRAY_A);
		echo wp_json_encode((object) array_column($rows, 'post_status', 'post_title'));
	` );
}

/**
 * Find the row of a coupon.
 *
 * @param {import('@playwright/test').Page} page Page with the list.
 * @param {string}                          code Coupon code.
 * @return {import('@playwright/test').Locator} The row.
 */
function rowOf( page, code ) {
	return page.locator( `tr:has(a.row-title:text-is(${ JSON.stringify( code ) }))` );
}

/**
 * Count the test coupons in the Trash whose code starts with a prefix.
 *
 * @param {Object<string, string>} all    Post status by code, from statuses().
 * @param {string}                 prefix Code prefix.
 * @return {number} Coupons in the Trash.
 */
function inTrash( all, prefix ) {
	return Object.entries( all ).filter( ( [ code, status ] ) => code.startsWith( prefix ) && status === 'trash' ).length;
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
 * Read the codes listed on the page.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<string[]>} Codes, in list order.
 */
async function listedCodes( page ) {
	return page.locator( 'td.column-code a.row-title' ).allInnerTexts();
}

/**
 * Open the list of codes that start with a prefix, and read them.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {string}                          prefix Code prefix.
 * @return {Promise<string[]>} Codes, sorted.
 */
async function listedWithPrefix( page, prefix ) {
	await page.goto( `${ TAB }&es_prefix=${ encodeURIComponent( prefix ) }` );
	return ( await listedCodes( page ) ).sort();
}

// 1. The tab, its help, and an axe-core scan of the list.
async function tabAndHelp( { e, page } ) {
	await page.goto( SETTINGS );
	check( e, 'the settings page has a Used Coupons tab', await page.locator( 'a.nav-tab', { hasText: 'Used Coupons' } ).count() === 1 );
	await page.goto( TAB );
	const help = await tabHelp( page, e );
	check( e, 'help says orders keep their coupons', help.includes( 'Orders are not changed' ), help );
	await axe( page, e, 'Used Coupons tab' );
}

// 2. Exactly the used-up coupons are listed; the filters narrow the list.
async function listAndFilters( { e, page } ) {
	await page.goto( `${ TAB }&es_search=e2e-` );
	const all = ( await listedCodes( page ) ).sort();
	check( e, 'exactly the used-up coupons outside the Trash are listed', JSON.stringify( all ) === JSON.stringify( [ 'e2e-del-1', 'e2e-multi-1', 'e2e-multi-2', 'e2e-one-1', 'e2e-one-2', 'e2e-one-3', 'e2e-sel-1', 'e2e-sel-2', 'e2e-sel-3', 'e2e-sel-4' ] ), all );
	check( e, 'the row shows usage and discount', ( await rowOf( page, 'e2e-multi-1' ).innerText() ).includes( '3 / 3' ) && ( await rowOf( page, 'e2e-multi-1' ).innerText() ).includes( 'Percentage discount: 10%' ) );
	const timezone = php( `$old = get_option('timezone_string'); update_option('timezone_string', 'America/New_York'); echo wp_json_encode($old);` );
	await page.reload();
	const created = await rowOf( page, 'e2e-multi-1' ).locator( 'td.column-created' ).innerText();
	const stored = php( `echo wp_json_encode(substr(get_post(wc_get_coupon_id_by_code('e2e-multi-1'))->post_date, 0, 16));` );
	check( e, 'the row shows the date of creation as WordPress stores it', created === stored, { created, stored } );
	php( `update_option('timezone_string', '${ timezone }'); echo wp_json_encode(true);` );
	await narrowList( page, e, 'coupon list' );

	await page.locator( '#es-optimizer-coupons-one-time' ).check();
	await page.fill( '#es-optimizer-coupons-search', 'e2e-' );
	await page.selectOption( '#es-optimizer-coupons-per-page', '20' );
	await submitForm( page, page.locator( '.es-optimizer-coupons-filter input[type="submit"]' ) );
	const oneTime = ( await listedCodes( page ) ).sort();
	check( e, 'one-time filter leaves out multi-use coupons', ! oneTime.some( ( code ) => code.startsWith( 'e2e-multi' ) ) && oneTime.includes( 'e2e-one-1' ), oneTime );
	check( e, 'the filter is kept in the address', page.url().includes( 'es_one_time=1' ) && page.url().includes( 'per_page=20' ), page.url() );

	await page.goto( `${ TAB }&es_search=e2e-one-2` );
	check( e, 'the search narrows to one code', JSON.stringify( await listedCodes( page ) ) === JSON.stringify( [ 'e2e-one-2' ] ) );
}

// 3. Select all on the page, then move the selection to the Trash.
async function selectAllAndTrash( { e, page } ) {
	await page.goto( `${ TAB }&es_search=e2e-sel-` );
	await page.locator( '#es-optimizer-coupons-select-all' ).check();
	const boxes = page.locator( 'input[name="coupon_ids[]"]' );
	const ticked = await boxes.evaluateAll( ( nodes ) => nodes.filter( ( n ) => n.checked ).length );
	check( e, 'select all ticks every row on the page', ticked === 4 && ( await boxes.count() ) === 4, ticked );
	const buttons = page.locator( 'button[name="es_optimizer_coupons_action"][value="trash"]' );
	check( e, 'the buttons stand above and below the list', await buttons.count() === 2 );
	await submitForm( page, buttons.first() );
	const text = await notices( page );
	check( e, 'the notice counts the trashed coupons', text.includes( '4 coupons were moved to the Trash.' ), text );
	const s = statuses();
	check( e, 'the selected coupons are in the Trash', inTrash( s, 'e2e-sel-' ) === 4, s );
	check( e, 'other coupons are untouched', s[ 'e2e-one-1' ] === 'publish' && s[ 'e2e-unused' ] === 'publish', s );
}

// 4. Delete one coupon permanently, after a question; Space on a focused checkbox toggles it.
async function deleteSelectedAndKeyboard( { e, page } ) {
	await page.goto( `${ TAB }&es_search=e2e-del-` );
	const box = page.locator( 'input[name="coupon_ids[]"]' ).first();
	await box.focus();
	await page.keyboard.press( 'Space' );
	check( e, 'keyboard: Space toggles a row checkbox', await box.isChecked() );
	const button = page.locator( 'button[name="es_optimizer_coupons_action"][value="delete"]' ).last();
	await submitForm( page, button );
	const heading = await page.locator( '.wrap h2' ).last().innerText();
	check( e, 'deleting a selection asks first', heading === 'Delete the 1 selected coupon permanently?', heading );
	check( e, 'the question names the coupon', ( await page.locator( '.wrap ul.ul-disc' ).innerText() ).trim() === 'e2e-del-1' );
	check( e, 'nothing is deleted before the answer', statuses()[ 'e2e-del-1' ] === 'publish' );
	await axe( page, e, 'confirmation of a selection' );
	await submitForm( page, page.locator( 'a.button', { hasText: 'Cancel' } ) );
	check( e, 'Cancel leads back to the filtered list and deletes nothing', JSON.stringify( await listedCodes( page ) ) === JSON.stringify( [ 'e2e-del-1' ] ) && statuses()[ 'e2e-del-1' ] === 'publish', page.url() );

	await submitForm( page, button );
	const none = await notices( page );
	check( e, 'without a selection there is nothing to confirm', none.includes( 'Nothing was selected, so nothing was removed.' ), none );

	await box.check();
	await submitForm( page, button );
	await submitForm( page, page.locator( 'input[type="submit"][value="Yes, delete them permanently"]' ) );
	const text = await notices( page );
	check( e, 'the notice counts the deleted coupon', text.includes( '1 coupon was deleted permanently.' ), text );
	check( e, 'the coupon is gone', ! ( 'e2e-del-1' in statuses() ) );
}

// 5. Removing all matching coupons asks first, and Cancel changes nothing.
async function confirmationAndCancel( { e, page } ) {
	const before = JSON.stringify( statuses() );
	await page.goto( `${ TAB }&es_search=e2e-` );
	await submitForm( page, page.locator( 'a.button', { hasText: 'Delete all 5 matching coupons permanently…' } ) );
	const heading = await page.locator( '.wrap h2' ).last().innerText();
	check( e, 'the confirmation names the mode', heading === 'Delete all matching coupons permanently?', heading );
	const body = await page.locator( '.wrap' ).innerText();
	check( e, 'the confirmation states the count and the search', body.includes( '5 coupons that can no longer be used match.' ) && body.includes( 'Only codes that contain "e2e-".' ), body );
	await axe( page, e, 'confirmation' );
	await submitForm( page, page.locator( 'a.button', { hasText: 'Cancel' } ) );
	check( e, 'Cancel leads back to the list', page.url().includes( 'tab=coupons' ) && ! page.url().includes( 'es_confirm' ), page.url() );
	check( e, 'Cancel changes nothing', JSON.stringify( statuses() ) === before );
}

// 6. Move all matching coupons to the Trash in the background; the panel shows the progress.
async function trashAll( { e, page } ) {
	await page.goto( `${ TAB }&es_search=e2e-one-&es_confirm=trash` );
	await submitForm( page, page.locator( 'input[type="submit"][value="Yes, move them to the Trash"]' ) );
	const started = await notices( page );
	check( e, 'the removal starts', started.includes( 'Removal of all matching coupons started.' ), started );
	check( e, 'a batch is scheduled with Action Scheduler', php( `echo wp_json_encode(false !== as_next_scheduled_action('es_optimizer_coupons_batch'));` ) === true || php( `echo wp_json_encode(get_option('es_optimizer_coupons_job')['state'] ?? '');` ) === 'finished' );

	// Action Scheduler may already have run the batch; otherwise run it from the panel.
	for ( let i = 0; i < 3 && ( await page.locator( 'input[type="submit"][value="Run the next batch now"]' ).count() ) > 0; i++ ) {
		await submitForm( page, page.locator( 'input[type="submit"][value="Run the next batch now"]' ) );
	}
	await page.goto( `${ TAB }&es_search=e2e-` );
	const panel = await page.locator( '.es-optimizer-coupons-job' ).innerText();
	check( e, 'the panel reports the finished removal', panel.includes( 'The removal finished: 3 of 3 coupons were moved to the Trash, 0 skipped.' ), panel );
	const s = statuses();
	check( e, 'every matching coupon is in the Trash', inTrash( s, 'e2e-one-' ) === 3, s );
	check( e, 'coupons outside the search are untouched', s[ 'e2e-multi-1' ] === 'publish' && s[ 'e2e-multi-2' ] === 'publish', s );
	await axe( page, e, 'job panel' );
	await submitForm( page, page.locator( 'input[type="submit"][value="Clear this message"]' ) );
	check( e, 'the finished removal can be cleared', ( await page.locator( '.es-optimizer-coupons-job' ).count() ) === 0 );
}

// 7. A removal of 150 coupons runs in batches of 100 and can be stopped between them.
async function stopBetweenBatches( { e, page } ) {
	seed( Array.from( { length: 150 }, ( _, i ) => [ `e2e-bulk-${ i }`, 1, 1, 'publish' ] ) );
	const start = php( `
		update_option('es_test_hold_queue', 1); // Only the button advances the job in this step.
		$admin = (int) get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0];
		$r = es_optimizer_coupons_start_job('delete', ['one_time' => true, 'search' => 'e2e-bulk-'] + es_optimizer_coupons_no_filter(), $admin);
		es_optimizer_coupons_unschedule();
		echo wp_json_encode($r);
	` );
	check( e, 'a 150-coupon removal starts', start === 'job_started', start );
	await page.goto( TAB );
	await submitForm( page, page.locator( 'input[type="submit"][value="Run the next batch now"]' ) );
	const panel = await page.locator( '.es-optimizer-coupons-job' ).innerText();
	check( e, 'one batch handles 100 coupons', panel.includes( '100 of 150 deleted permanently so far' ), panel );
	check( e, 'the button also schedules the next batch', php( `echo wp_json_encode(count(as_get_scheduled_actions(['hook' => 'es_optimizer_coupons_batch', 'status' => 'pending'], 'ids')));` ) === 1 );
	await submitForm( page, page.locator( 'input[type="submit"][value="Stop the removal"]' ) );
	const text = await notices( page );
	check( e, 'Stop ends the removal', text.includes( 'The removal was stopped.' ), text );
	const left = Object.keys( statuses() ).filter( ( code ) => code.startsWith( 'e2e-bulk-' ) ).length;
	check( e, 'the 50 coupons of the next batch are kept', left === 50, left );
	check( e, 'nothing is scheduled after Stop', php( `echo wp_json_encode(as_next_scheduled_action('es_optimizer_coupons_batch'));` ) === false );
	php( `delete_option('es_test_hold_queue'); echo wp_json_encode(true);` );
}

// 8. Expired coupons are listed too; the month filters, "Never used", and "starts with" narrow the list.
async function monthFilters( { e, page } ) {
	seed( [
		[ 'e2e-exp-old', 0, 0, 'publish', '-2 years' ],
		[ 'e2e-exp-new', 5, 1, 'publish', '-1 month' ],
		[ 'e2e-future', 5, 1, 'publish', '+1 month' ],
		[ 'e2e-ord-old', 1, 1, 'publish' ],
		[ 'e2e-ord-new', 1, 1, 'publish' ],
	] );
	order( 'e2e-ord-old', '-1 year' );
	order( 'e2e-ord-new', '-2 years' );
	order( 'e2e-ord-new', '-1 week' );

	const all = await listedWithPrefix( page, 'e2e-e' );
	check( e, 'expired coupons are listed and a future expiry is not', JSON.stringify( all ) === JSON.stringify( [ 'e2e-exp-new', 'e2e-exp-old' ] ), all );
	check( e, 'the Why column says expired', ( await rowOf( page, 'e2e-exp-old' ).locator( 'td.column-why' ).innerText() ) === 'Expired' );
	check( e, 'an unused coupon was never ordered', ( await rowOf( page, 'e2e-exp-old' ).locator( 'td.column-last_used' ).innerText() ) === 'Never' );

	await page.goto( `${ TAB }&es_prefix=e2e-` );
	await page.selectOption( '#es-optimizer-coupons-expired', '12' );
	await submitForm( page, page.locator( '.es-optimizer-coupons-filter input[type="submit"]' ) );
	const expired = ( await listedCodes( page ) ).sort();
	check( e, 'expired more than 12 months ago', JSON.stringify( expired ) === JSON.stringify( [ 'e2e-exp-old' ] ), expired );

	await page.goto( `${ TAB }&es_prefix=e2e-ord-` );
	await page.selectOption( '#es-optimizer-coupons-last-used', '6' );
	await submitForm( page, page.locator( '.es-optimizer-coupons-filter input[type="submit"]' ) );
	const old = ( await listedCodes( page ) ).sort();
	check( e, 'last order more than 6 months ago counts the newest order', JSON.stringify( old ) === JSON.stringify( [ 'e2e-ord-old' ] ), old );
	check( e, 'the filter is kept in the address', page.url().includes( 'es_last_used=6' ) && page.url().includes( 'es_prefix=e2e-ord-' ), page.url() );
	await axe( page, e, 'filtered list' );

	await page.goto( `${ TAB }&es_prefix=e2e-` );
	await page.locator( '#es-optimizer-coupons-never-used' ).check();
	await submitForm( page, page.locator( '.es-optimizer-coupons-filter input[type="submit"]' ) );
	const never = ( await listedCodes( page ) ).sort();
	check( e, 'never used', JSON.stringify( never ) === JSON.stringify( [ 'e2e-exp-old' ] ), never );

	await page.goto( `${ TAB }&es_prefix=e2e-ord-&es_last_used=6&es_confirm=delete` );
	const body = await page.locator( '.wrap' ).innerText();
	check( e, 'the confirmation names the month filter', body.includes( '1 coupon that can no longer be used matches.' ) && body.includes( 'whose last order is more than 6 months old' ), body );
	await submitForm( page, page.locator( 'input[type="submit"][value="Yes, delete them permanently"]' ) );
	for ( let i = 0; i < 3 && ( await page.locator( 'input[type="submit"][value="Run the next batch now"]' ).count() ) > 0; i++ ) {
		await submitForm( page, page.locator( 'input[type="submit"][value="Run the next batch now"]' ) );
	}
	const s = statuses();
	check( e, 'removing all with the month filter deletes only the old one', ! ( 'e2e-ord-old' in s ) && s[ 'e2e-ord-new' ] === 'publish' && s[ 'e2e-future' ] === 'publish', s );
	php( `delete_option('es_optimizer_coupons_job'); delete_option('es_optimizer_coupons_job_ids'); es_optimizer_coupons_unschedule(); echo wp_json_encode(true);` );
}

// 9. Without WooCommerce there is no tab, and its address shows the settings.
async function hiddenWithoutWooCommerce( { e, page } ) {
	wp( 'plugin', 'deactivate', 'woocommerce' );
	try {
		await page.goto( SETTINGS );
		check( e, 'no Used Coupons tab without WooCommerce', await page.locator( 'a.nav-tab', { hasText: 'Used Coupons' } ).count() === 0 );
		await page.goto( TAB );
		check( e, 'the tab address falls back to the settings', await page.locator( 'form[action="options.php"]' ).count() === 1 );
	} finally {
		wp( 'plugin', 'activate', 'woocommerce' );
		// Switching WooCommerce off also resets its Action Scheduler to the transitional mode of a new site;
		// finish the migration again, as docker-site.sh does, for the checks that use this site next.
		wp( 'option', 'update', 'action_scheduler_migration_status', 'complete' );
	}
}

const STEPS = [ tabAndHelp, listAndFilters, selectAllAndTrash, deleteSelectedAndKeyboard, confirmationAndCancel, trashAll, stopBetweenBatches, monthFilters, hiddenWithoutWooCommerce ];

async function run( e, launcher ) {
	reset();
	seed( [
		[ 'e2e-one-1', 1, 1, 'publish' ],
		[ 'e2e-one-2', 1, 1, 'publish' ],
		[ 'e2e-one-3', 1, 1, 'publish' ],
		[ 'e2e-multi-1', 3, 3, 'publish' ],
		[ 'e2e-multi-2', 3, 3, 'publish' ],
		[ 'e2e-unused', 1, 0, 'publish' ],
		[ 'e2e-part', 5, 2, 'publish' ],
		[ 'e2e-trashed', 1, 1, 'trash' ],
		[ 'e2e-sel-1', 1, 1, 'publish' ],
		[ 'e2e-sel-2', 1, 1, 'publish' ],
		[ 'e2e-sel-3', 1, 1, 'publish' ],
		[ 'e2e-sel-4', 1, 1, 'publish' ],
		[ 'e2e-del-1', 2, 2, 'publish' ],
	] );
	await browse( 'coupons', e, launcher, STEPS );

	const s = statuses();
	check( e, 'coupons that are not used up survive the whole test', s[ 'e2e-unused' ] === 'publish' && s[ 'e2e-part' ] === 'publish', s );
	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'coupons',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
