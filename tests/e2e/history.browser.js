/*
 * Browser test of the History page on a disposable WordPress site, in Chromium, Firefox, and WebKit. It uses the
 * tools on their own pages, with WP-CLI, and through a scheduled check, and reads what the page then says about them.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const crypto = require( 'node:crypto' );
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const SETTINGS = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings`;
const TAB = `${ SETTINGS }&tab=history`;
const PASSWORD = crypto.randomBytes( 18 ).toString( 'base64url' );
// What the tests write into the option and the file that they delete. It must not get into the history.
const MARK = `e2e-${ crypto.randomBytes( 8 ).toString( 'hex' ) }`;
const SAMPLE = "wp_get_upload_dir()['basedir'] . '/es-e2e-history.php'";
const BOT = 'e2e-h-bot@mailinator.com';

/** Remove what the test adds, and the history. */
function reset() {
	php( `
		require_once ABSPATH . 'wp-admin/includes/user.php';
		if (is_file(${ SAMPLE })) { unlink(${ SAMPLE }); }
		foreach (get_users(['search' => 'e2e-h-*', 'search_columns' => ['user_login'], 'fields' => 'ID']) as $id) { wp_delete_user((int) $id); }
		foreach (get_posts(['post_type' => 'user_request', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids']) as $id) { wp_delete_post($id, true); }
		delete_transient('es_optimizer_uploads_scan');
		$log = (array) get_option('es_optimizer_autoload_changes', []);
		unset($log['e2e_history_option']);
		update_option('es_optimizer_autoload_changes', $log, false);
		foreach (['es_optimizer_users_scan', 'es_optimizer_history', 'e2e_history_option'] as $o) { delete_option($o); }
		echo wp_json_encode(true);
	` );
}

/**
 * Read the list on the page that is open.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<string[][]>} For each row: what was done with its details, the names, the time, and who did it.
 */
async function rows( page ) {
	return page.locator( '.wp-list-table tbody tr' ).evaluateAll( ( nodes ) => nodes.map( ( node ) => [
		[ ...node.querySelector( 'td' ).childNodes ].filter( ( part ) => ! part.matches?.( 'button, br' ) ).map( ( part ) => part.textContent ).join( '|' ),
		...[ ...node.querySelectorAll( 'td[data-colname]' ) ].map( ( cell ) => cell.textContent ),
	] ) );
}

/**
 * Open the page, and read its first rows without their times.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {number}                          count Number of rows.
 * @return {Promise<string[]>} What was done, the names, and who did it, separated by " / ".
 */
async function latest( page, count ) {
	await page.goto( TAB );
	return ( await rows( page ) ).slice( 0, count ).map( ( [ done, items, , who ] ) => [ done, items, who ].join( ' / ' ) );
}

// 1. The page stands beside the Overview. Before anything was done it says so, and looking at it stores nothing.
async function empty( { e, page } ) {
	await page.goto( SETTINGS );
	const row = page.locator( 'nav[aria-label="Tools on this tab"] a' );
	check( e, 'the Overview tab has two pages', ( await row.allInnerTexts() ).join( '|' ) === 'Overview|History', await row.allInnerTexts() );
	await row.filter( { hasText: 'History' } ).click();
	await page.locator( '#wpbody-content .wrap h2', { hasText: 'History' } ).waitFor();
	check( e, 'the link opens the page', page.url() === TAB && await row.filter( { hasText: 'History' } ).getAttribute( 'aria-current' ) === 'page', page.url() );
	const help = await tabHelp( page, e );
	check( e, 'the help says that nothing can be restored from it', help.includes( 'nothing can be restored from it' ), help );
	check( e, 'without an entry there is no list', await page.locator( '.wp-list-table' ).count() === 0 && ( await page.locator( '#wpbody-content .wrap' ).innerText() ).includes( 'Nothing is recorded yet.' ) );
	check( e, 'looking at it stores nothing', php( "echo wp_json_encode(get_option('es_optimizer_history', 'none'));" ) === 'none' );
	await axe( page, e, 'empty history' );
}

// 2. What is done on the pages of the tools is listed, the latest first.
async function pages( { e, page } ) {
	php( `
		add_option('e2e_history_option', '${ MARK }', '', true);
		file_put_contents(${ SAMPLE }, "<?php\\necho '${ MARK }';\\n");
		wp_insert_user(['user_login' => '${ BOT }', 'user_email' => '${ BOT }', 'user_pass' => '${ PASSWORD }', 'role' => 'subscriber']);
		echo wp_json_encode(true);
	` );

	await page.goto( `${ SETTINGS }&tab=services` );
	const box = page.locator( '[name="es_optimizer_options[menu_patterns]"][type="checkbox"]' );
	const before = await box.isChecked();
	await box.setChecked( ! before );
	await submitForm( page, page.locator( '#submit' ) );
	await page.locator( '[name="es_optimizer_options[menu_patterns]"][type="checkbox"]' ).setChecked( before );
	await submitForm( page, page.locator( '#submit' ) );
	await submitForm( page, page.locator( '#submit' ) );
	const settings = await latest( page, 5 );
	const texts = [ 'Switched on 1 setting / Menu Shortcuts: All Patterns / admin', 'Switched off 1 setting / Menu Shortcuts: All Patterns / admin' ];
	check( e, 'a setting that was switched and switched back has two entries, and saving the same settings again has none', settings.join( '\n' ) === ( before ? texts : texts.toReversed() ).join( '\n' ), settings );

	await page.goto( `${ SETTINGS }&tab=uploads` );
	await submitForm( page, page.getByRole( 'button', { name: /^Scan/ } ).first() );
	await page.locator( 'tr', { hasText: 'es-e2e-history.php' } ).locator( 'input[type="checkbox"]' ).check();
	await submitForm( page, page.locator( '#es-optimizer-submit-top' ) );
	await page.locator( '#es-optimizer-confirm-delete' ).check();
	await submitForm( page, page.getByRole( 'button', { name: /permanently/ } ) );
	const files = await latest( page, 1 );
	check( e, 'a deleted file is named, with its tool', files[ 0 ] === 'Deleted 1 file from the uploads folder|Uploads Scan / es-e2e-history.php / admin', files );

	const id = String( php( `echo wp_json_encode(get_user_by('login', '${ BOT }')->ID);` ) );
	await page.goto( `${ SETTINGS }&tab=users` );
	await submitForm( page, page.getByRole( 'button', { name: /^Scan users/ } ).first() );
	await page.locator( `input[type="checkbox"][value="${ id }"]` ).check();
	await submitForm( page, page.getByRole( 'button', { name: /^Block/ } ).first() );
	const blocked = await latest( page, 1 );
	check( e, 'a blocked user is named', blocked[ 0 ] === `Blocked 1 user|Users / ${ BOT } / admin`, blocked );
}

// 3. What is done with WP-CLI and by a scheduled check is listed too, and only the names of what was changed are kept.
async function commandAndCron( { e, page } ) {
	php( "echo wp_json_encode(es_optimizer_autoload_switch_off(['e2e_history_option']));" );
	wp( 'site-optimizer', 'autoload', 'restore', 'e2e_history_option' );
	const command = await latest( page, 2 );
	check( e, 'an option that was switched off and on again with WP-CLI', command.join( '\n' ) === 'Let 1 option load on every page again|Autoloaded Options / e2e_history_option / WP-CLI\nStopped 1 option from loading on every page|Autoloaded Options / e2e_history_option / WP-CLI', command );

	// The event becomes due, and a request to wp-cron.php runs it. It has the login of the browser, as with WordPress's
	// alternative cron, and the check is still nobody's work.
	php( `
		es_optimizer_autoload_switch_off(['e2e_history_option']);
		es_optimizer_autoload_set_keep(['e2e_history_option'], true);
		wp_set_option_autoload('e2e_history_option', true);
		$h = 'es_optimizer_autoload_keep_off';
		wp_unschedule_event(wp_next_scheduled($h), $h);
		wp_schedule_event(time() - 5, 'hourly', $h);
		delete_transient('doing_cron');
		echo wp_json_encode(true);
	` );
	await page.request.get( `${ BASE }/wp-cron.php?doing_wp_cron`, { timeout: 120000 } );
	const cron = await latest( page, 2 );
	check( e, 'an option that the hourly check has switched off again', cron[ 0 ] === 'Switched off 1 option again that other code had let load on every page|Autoloaded Options / e2e_history_option / A scheduled check' && cron[ 1 ].startsWith( 'Chose to keep 1 option off|' ), cron );

	const kept = php( "global $wpdb; echo wp_json_encode($wpdb->get_row(\"SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = 'es_optimizer_history'\", ARRAY_A));" );
	check( e, 'the history is not loaded on other pages', kept.autoload === 'off', kept.autoload );
	check( e, 'it has no contents of what was deleted or changed', kept.option_value.includes( 'e2e_history_option' ) && ! kept.option_value.includes( MARK ), kept.option_value );

	const shown = ( await rows( page ) ).map( ( [ , , time ] ) => time );
	check( e, 'each row has its time, the latest first', shown.length === 9 && shown.every( ( time ) => /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/.test( time ) ) && shown.join() === shown.toSorted().toReversed().join(), shown );
	check( e, 'nothing can be changed on the page', await page.locator( '#wpbody-content .wrap form, #wpbody-content .wrap input' ).count() === 0 );
	await axe( page, e, 'history' );
	await narrowList( page, e, 'history' );
	await page.goto( TAB );
	await page.locator( '.wp-list-table a', { hasText: 'Autoloaded Options' } ).first().click();
	await page.locator( '#wpbody-content .wrap h2', { hasText: 'Autoloaded Options' } ).first().waitFor();
	check( e, 'the name of the tool opens its page', page.url().endsWith( 'tab=autoload' ), page.url() );
}

// 4. WordPress's own tools export and erase a person's part in it.
async function personalData( { e, page } ) {
	// WooCommerce keeps its download permissions, and WordPress then says that not everything was erased.
	const screens = [
		[ 'export-personal-data.php', 'Download personal data', /personal data export file was downloaded/ ],
		[ 'erase-personal-data.php', 'Erase personal data', /^(?:All of the personal data found|Personal data was found) for this user/ ],
	];
	for ( const [ screen, button, expected ] of screens ) {
		await page.goto( `${ BASE }/wp-admin/${ screen }` );
		await page.locator( '#username_or_email_for_privacy_request' ).fill( BOT );
		await page.locator( '#send_confirmation_email' ).uncheck();
		await submitForm( page, page.locator( '#submit' ) );
		const row = page.locator( '.wp-list-table tbody tr', { hasText: BOT } ).first();
		await row.hover();
		await row.getByRole( 'button', { name: button } ).first().click();
		// WordPress prints its answer in a row of its own below.
		const answer = page.locator( '.wp-list-table .request-results .notice' );
		await answer.waitFor( { timeout: 60000 } );
		const text = await answer.innerText();
		check( e, `${ screen }: the request worked`, expected.test( text ), text );
		if ( screen.startsWith( 'export' ) ) {
			const file = php( `
				$folder = wp_privacy_exports_dir();
				$archives = glob($folder . '*.zip');
				usort($archives, static fn ($a, $b) => filemtime($b) <=> filemtime($a));
				$zip = new ZipArchive();
				$zip->open($archives[0] ?? '');
				$data = (array) json_decode((string) $zip->getFromName('export.json'), true);
				array_map('unlink', $archives);
				echo wp_json_encode(((array) reset($data))['enginescript-site-optimizer'] ?? $data);
			` );
			const data = JSON.stringify( file );
			check( e, 'the exported file says what was done to the account, and not who did it', data.includes( 'Site Optimizer history' ) && data.includes( 'Blocked 1 user' ) && data.includes( 'It was done to their account' ) && ! data.includes( 'admin' ), file );
		}
	}
	const after = ( await latest( page, 20 ) ).filter( ( line ) => line.startsWith( 'Blocked ' ) );
	check( e, 'after the erasure the entry stays, without the account', after.join() === 'Blocked 1 user|Users / Names are not shown / admin', after );
}

// 5. A long history has several pages, and the longest names wrap.
async function longHistory( { e, page } ) {
	php( `
		$long = str_repeat('wp-content/plugins/a-plugin-with-a-long-name/', 3);
		$entry = ['time' => time(), 'user' => 1, 'way' => 'background', 'action' => 'corefiles_delete', 'count' => 1284, 'names' => array_map(static fn (int $n): string => es_optimizer_history_shorten($long . $n . '.php'), range(1, 25)), 'scope' => '', 'job' => 0];
		es_optimizer_history_save(array_map(static fn (int $n): array => ['time' => time() - 60 * (700 - $n), 'job' => $n] + $entry, range(1, 700)));
		echo wp_json_encode(true);
	` );
	await page.goto( TAB );
	const size = php( "echo wp_json_encode(count(get_option('es_optimizer_history')));" );
	check( e, 'the newest 500 entries are kept, 50 on a page', size === 500 && ( await rows( page ) ).length === 50 && ( await page.locator( '#wpbody-content .wrap' ).innerText() ).includes( 'Page 1 of 10.' ), size );
	await submitForm( page, page.locator( 'a', { hasText: 'Next page' } ) );
	check( e, 'the link below the list opens the next page', ( await page.locator( '#wpbody-content .wrap' ).innerText() ).includes( 'Page 2 of 10.' ), page.url() );
	const [ [ done, items ] ] = await rows( page );
	check( e, 'an entry with many names says how many more there were', done.startsWith( 'Deleted 1,284 files that are not part of WordPress' ) && items.endsWith( '/25.php, and 1,259 more' ), items.slice( -80 ) );
	await narrowList( page, e, 'long names' );
}

const STEPS = [ empty, pages, commandAndCron, personalData, longHistory ];

async function run( e, launcher ) {
	reset();
	await browse( 'history', e, launcher, STEPS );
	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'history',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
