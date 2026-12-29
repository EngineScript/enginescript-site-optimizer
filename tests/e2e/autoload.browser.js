/*
 * Browser test of the Autoloaded Options tab on a disposable WordPress site, in Chromium,
 * Firefox, and WebKit, with the WP-CLI rescue of both data-changing features at the end.
 * The environment variables are described in tests/e2e/README.md.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, axe, narrowList, rowOf, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=autoload`;
const FLAGGED = { es_e2e_big: 'auto', es_e2e_on: 'on', es_e2e_yes: 'yes', es_e2e_auto_on: 'auto-on' };

/** Put the fixture options back: each with its value and stored flag, and nothing switched off. */
function reset() {
	php( `
		global $wpdb;
		es_optimizer_autoload_restore_all();
		foreach (['es_optimizer_autoload_changes','es_optimizer_autoload_recording','es_optimizer_autoload_usage','es_optimizer_meta_blocked'] as $o) { delete_option($o); }
		delete_transient('es_optimizer_autoload_code');
		$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'es\\\\_e2e\\\\_%' OR option_name = '<img src=x onerror=alert(2)>' OR option_name = 'es_test_break_home'");
		$set = function ($name, $value, $flag) use ($wpdb) {
			$wpdb->insert($wpdb->options, ['option_name' => $name, 'option_value' => maybe_serialize($value), 'autoload' => $flag]);
		};
		$set('es_e2e_big', str_repeat('b', 200000), 'auto');
		foreach (['es_e2e_on' => 'on', 'es_e2e_yes' => 'yes', 'es_e2e_auto_on' => 'auto-on'] as $name => $flag) { $set($name, ['value' => $name, 'pad' => str_repeat('p', 2000)], $flag); }
		$set('es_e2e_pct%_x', str_repeat('w', 1500), 'on');
		$set('es_e2e_pctAx', 'decoy', 'on');
		$set('es_e2e_orphan_value', str_repeat('o', 1200), 'on');
		$set('<img src=x onerror=alert(2)>', str_repeat('h', 1100), 'on');
		$set('es_test_break_home', 'needed by the home page', 'on');
		for ($i = 1; $i <= 120; $i++) { $set(sprintf('es_e2e_page_%03d', $i), 'x', 'on'); }
		wp_cache_flush();
		echo wp_json_encode(true);
	` );
}

/**
 * Read the stored flag of an option, past every cache.
 *
 * @param {string} name Option name.
 * @return {string|null} Its autoload value, or null when the option does not exist.
 */
function flag( name ) {
	return php( `global $wpdb; echo wp_json_encode($wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", ${ JSON.stringify( name ) })));` );
}

/** A checksum of the fixture option values, except es_e2e_on, which the test changes as another plugin would. */
function valuesChecksum() {
	return php( `
		global $wpdb;
		$rows = $wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE (option_name LIKE 'es\\\\_e2e\\\\_%' AND option_name <> 'es_e2e_on') OR option_name IN ('<img src=x onerror=alert(2)>','es_test_break_home') ORDER BY option_name", ARRAY_A);
		echo wp_json_encode(['count' => count($rows), 'sha256' => hash('sha256', wp_json_encode($rows))]);
	` );
}

async function noticeText( page ) {
	return ( await page.locator( '.notice' ).allInnerTexts() ).join( ' | ' );
}

async function tick( page, names ) {
	for ( const name of names ) {
		await page.locator( `input[name="option_names[]"][value="${ name }"]` ).check();
	}
}

async function submitChange( page ) {
	await submitForm( page, page.locator( 'form:has(input[name="es_optimizer_autoload_action"]) input[type="submit"][name="submit"]' ) );
	return noticeText( page );
}

async function press( page, value ) {
	await submitForm( page, page.locator( `input[type="submit"][value="${ value }"]` ).first() );
	return noticeText( page );
}

// 1. The tab, its summary, and its help.
async function tabAndHelp( { e, page } ) {
	await page.goto( TAB );
	const html = await page.content();
	check( e, 'summary of the autoloaded total', /options are loaded on every page, .* in total\. WordPress's Site Health check warns above/.test( await page.locator( '#wpbody-content .wrap' ).innerText() ) );
	check( e, 'help in three parts', html.includes( '<strong>What it does:</strong>' ) && html.includes( '<strong>Effect on your site:</strong>' ) && html.includes( '<strong>Performance:</strong>' ) );
	check( e, 'uninstall notice absent while nothing is switched off', ! html.includes( 'When you delete Site Optimizer' ) );
	await axe( page, e, 'Loaded on every page' );
	await narrowList( page, e, 'option list' );
}

// 2. Search treats % and _ as text. 3. Locked rows and hostile names.
async function searchAndLocks( { e, page } ) {
	await page.goto( `${ TAB }&s=${ encodeURIComponent( 'es_e2e_pct%_' ) }` );
	const found = await page.locator( 'td.column-name code' ).allInnerTexts();
	check( e, 'search escapes LIKE wildcards', JSON.stringify( found ) === JSON.stringify( [ 'es_e2e_pct%_x' ] ), found );

	await page.goto( `${ TAB }&s=siteurl` );
	const siteurl = rowOf( page, 'siteurl' );
	check( e, 'siteurl is locked, without a checkbox', ( await siteurl.innerText() ).includes( '(locked)' ) && ( await siteurl.locator( 'input[type="checkbox"]' ).count() ) === 0 && ( await siteurl.locator( 'td.check-column' ).count() ) === 1 );
	await page.goto( `${ TAB }&s=onerror` );
	check( e, 'a hostile option name is shown as text', ( await page.locator( 'img[src="x"]' ).count() ) === 0 && ( await page.content() ).includes( '&lt;img src=x onerror=alert(2)&gt;' ) );
}

// 4. Paging.
async function paging( { e, page } ) {
	await page.goto( `${ TAB }&s=es_e2e_page_` );
	check( e, 'paging: page 1 of 2', ( await page.locator( '#wpbody-content .wrap' ).innerText() ).includes( 'Page 1 of 2 (120 options).' ) );
	await page.locator( 'a', { hasText: 'Next page' } ).click();
	await page.waitForURL( /paged=2/ );
	check( e, 'paging: the next page keeps the search', ( await page.locator( '#wpbody-content .wrap' ).innerText() ).includes( 'Page 2 of 2 (120 options).' ) );
}

// 5. Switch off four options with four different flags.
async function switchOff( { e, page, state } ) {
	await page.goto( `${ TAB }&s=es_e2e_` );
	await tick( page, Object.keys( FLAGGED ) );
	const off = await submitChange( page );
	check( e, 'switch-off notice', off.includes( '4 options are no longer loaded on every page.' ), off );
	check( e, 'the site check passed', off.includes( 'The home page and the dashboard still load.' ), off );
	for ( const name of Object.keys( FLAGGED ) ) {
		check( e, `${ name } is stored as off`, flag( name ) === 'off', flag( name ) );
	}
	check( e, 'the decoy beside the wildcard name is untouched', flag( 'es_e2e_pctAx' ) === 'on' );
	check( e, 'option values unchanged after switch-off', JSON.stringify( valuesChecksum() ) === JSON.stringify( state.before ) );
	check( e, 'values still readable on demand', php( `echo wp_json_encode(strlen(get_option('es_e2e_big')));` ) === 200000 );
}

// 6. The second list, and a change made by other code.
async function changedList( { e, page } ) {
	await page.goto( `${ TAB }&view=changed` );
	const changedText = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'list of switched-off options', changedText.includes( 'Switched off by Site Optimizer (4)' ) && changedText.includes( 'When you delete Site Optimizer' ) );
	for ( const [ name, previous ] of Object.entries( FLAGGED ) ) {
		check( e, `${ name } shows its earlier setting ${ previous }`, ( await rowOf( page, name ).locator( '.column-previous' ).innerText() ) === previous );
	}
	await axe( page, e, 'Switched off by Site Optimizer' );
	php( `update_option('es_e2e_on', get_option('es_e2e_on') + ['touched' => 1], true); echo wp_json_encode(true);` );
	await page.reload();
	check( e, 'a plugin that loads its option again is reported', ( await rowOf( page, 'es_e2e_on' ).locator( '.column-state' ).innerText() ) === 'Loaded on every page again by other code' );
}

// 7. Switch back on: exact flags, and other code's change wins.
async function switchOn( { e, page } ) {
	await page.locator( '#es-optimizer-select-all' ).check();
	for ( const box of await page.locator( 'input[name="option_names[]"]' ).all() ) {
		await box.check();
	}
	const on = await submitChange( page );
	check( e, 'switch-on notice', on.includes( '3 options are loaded on every page again' ) && on.includes( 'had already been changed or deleted by other code' ), on );
	check( e, 'exact flags restored', flag( 'es_e2e_big' ) === 'auto' && flag( 'es_e2e_yes' ) === 'yes' && flag( 'es_e2e_auto_on' ) === 'auto-on', [ flag( 'es_e2e_big' ), flag( 'es_e2e_yes' ), flag( 'es_e2e_auto_on' ) ] );
	check( e, 'other code\'s flag left alone', flag( 'es_e2e_on' ) === 'on' );
	check( e, 'the log is deleted when empty', flag( 'es_optimizer_autoload_changes' ) === null );
}

// 8. A switch-off that breaks the home page is undone.
async function breakingSwitchOff( { e, page } ) {
	await page.goto( `${ TAB }&s=es_test_break_home` );
	await tick( page, [ 'es_test_break_home' ] );
	const undone = await submitChange( page );
	check( e, 'a failing home page undoes the switch-off', undone.includes( 'answered with a server error, so the change was undone: 1 option is loaded on every page again.' ), undone );
	check( e, 'its flag is back', flag( 'es_test_break_home' ) === 'on' );
}

// 9. Recording which options pages read, and which code reads them.
async function recording( { e, page, context } ) {
	await page.goto( TAB );
	check( e, 'recording started', ( await press( page, 'Record for 10 minutes' ) ).includes( 'Recording started.' ) );
	const visitor = await context.newPage();
	await visitor.goto( `${ BASE }/` );
	await visitor.goto( `${ BASE }/?post_type=product` );
	await visitor.close();
	await page.goto( `${ TAB }&s=es_test_break_home` );
	const recorded = rowOf( page, 'es_test_break_home' );
	const readOn = await recorded.locator( '.column-usage' ).innerText().catch( () => '' );
	check( e, 'the recording counts pages that read the option', /of \d+ recorded page/.test( readOn ) && ! readOn.startsWith( 'No recorded page' ), readOn );
	const reader = await recorded.locator( '.column-source' ).innerText();
	check( e, 'the recording names the reader', reader.toLowerCase().includes( 'breaker' ), reader );
	check( e, 'recording stopped', ( await press( page, 'Stop recording' ) ).includes( 'Recording stopped.' ) );
	check( e, 'results cleared', ( await press( page, 'Clear the recorded results' ) ).includes( 'The recorded results were cleared.' ) );
}

// 10. The code search marks an option no installed code contains.
async function codeSearch( { e, page } ) {
	await page.goto( `${ TAB }&s=es_e2e_orphan` );
	const searched = await press( page, 'Search installed plugins and themes for the options on this page' );
	check( e, 'code search ran', searched.includes( 'were searched' ) || searched.includes( 'stopped after 20 seconds' ), searched );
	const orphan = await rowOf( page, 'es_e2e_orphan_value' ).locator( '.column-source' ).innerText();
	check( e, 'an option found in no installed code is marked as left behind', orphan.startsWith( 'Not found in any installed plugin or theme' ), orphan );
}

// 11. The Plugins screen warns while changes exist. 12. WP-CLI, including the rescue with every plugin and theme skipped.
async function pluginsScreenAndRescue( { e, page } ) {
	php( `es_optimizer_autoload_switch_off(['es_e2e_big']); echo wp_json_encode(true);` );
	await page.goto( `${ BASE }/wp-admin/plugins.php` );
	check( e, 'Plugins screen warns before deletion', ( await page.content() ).includes( 'Deleting the plugin loads them on every page again' ) );
	await axe( page, e, 'Plugins screen row notice', 'tr.plugin-update-tr:has-text("Deleting the plugin loads them")' );

	const listed = JSON.parse( wp( 'site-optimizer', 'autoload', 'list', '--format=json' ) || '[]' );
	check( e, 'wp site-optimizer autoload list', listed.length === 1 && listed[ 0 ].option === 'es_e2e_big' && listed[ 0 ].setting === 'auto', listed );
	const rescue = wp( '--skip-plugins', '--skip-themes', '--require=wp-content/plugins/enginescript-site-optimizer/includes/class-es-optimizer-autoload-command.php', 'site-optimizer', 'autoload', 'restore', '--all' );
	check( e, 'rescue with every plugin skipped restores the flag', /1 restored/.test( rescue ) && flag( 'es_e2e_big' ) === 'auto', rescue );
	php( `es_optimizer_meta_block('product', ['es_e2e_rescue_key']); echo wp_json_encode(true);` );
	const metaRescue = wp( '--skip-plugins', '--skip-themes', '--require=wp-content/plugins/enginescript-site-optimizer/includes/class-es-optimizer-meta-command.php', 'site-optimizer', 'meta', 'unblock', '--all' );
	check( e, 'post meta rescue with every plugin skipped lifts the block', /1 unblocked/.test( metaRescue ) && flag( 'es_optimizer_meta_blocked' ) === null, metaRescue );
	await page.goto( `${ BASE }/wp-admin/plugins.php` );
	check( e, 'Plugins screen warning gone after the restore', ! ( await page.content() ).includes( 'Deleting the plugin loads them on every page again' ) );
}

// 13. Keyboard.
async function keyboard( { e, page } ) {
	await page.goto( `${ TAB }&s=es_e2e_` );
	const box = page.locator( 'input[name="option_names[]"]' ).first();
	await box.focus();
	await page.keyboard.press( 'Space' );
	check( e, 'keyboard: Space toggles a row checkbox', await box.isChecked() );
}

const STEPS = [ tabAndHelp, searchAndLocks, paging, switchOff, changedList, switchOn, breakingSwitchOff, recording, codeSearch, pluginsScreenAndRescue, keyboard ];

async function run( e, launcher ) {
	reset();
	const before = valuesChecksum();
	await browse( 'autoload', e, launcher, STEPS, { before } );

	const after = valuesChecksum();
	check( e, 'every fixture option value unchanged (checksum)', JSON.stringify( after ) === JSON.stringify( before ), { before, after } );
	for ( const [ name, previous ] of Object.entries( FLAGGED ) ) {
		if ( name !== 'es_e2e_on' ) {
			check( e, `${ name } ends with its own flag ${ previous }`, flag( name ) === previous, flag( name ) );
		}
	}
	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
}

runEngines(
	'autoload',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
