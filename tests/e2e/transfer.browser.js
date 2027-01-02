/*
 * Browser test of the Export & Import tab on a disposable WordPress site, in Chromium, Firefox, and WebKit:
 * the download, what the page says about a file before it saves, and the WP-CLI commands.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const fs = require( 'node:fs' );
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=transfer`;
const CHECK = 'input[type="submit"][value="Check the file"]';
const SAVE = 'input[type="submit"][value="Save these settings"]';
const LONG = `https://${ 'long-name-'.repeat( 6 ) }a.${ 'long-name-'.repeat( 6 ) }b.example.com`;

/** Store settings that are easy to tell from the defaults. */
function plant() {
	php( `
		update_option('es_optimizer_options', ['disable_emojis' => 1, 'disable_xmlrpc' => 1, 'preconnect_domains' => "https://fonts.example.com\\nhttps://cdn.example.com"]);
		update_option('es_optimizer_users_allowed', ['acme.com'], false);
		echo wp_json_encode(true);
	` );
}

/**
 * Read the settings as they are stored.
 *
 * @return {Object} The settings that are not at their default, and the mail domains.
 */
function stored() {
	return php( `
		echo wp_json_encode([
			'options' => (object) array_filter(es_optimizer_get_options()),
			'mail' => get_option('es_optimizer_users_allowed'),
		]);
	` );
}

/** Remove the settings. */
function reset() {
	php( "delete_option('es_optimizer_options'); delete_option('es_optimizer_users_allowed'); @unlink('/tmp/es-e2e-settings.json'); echo wp_json_encode(true);" );
}

/**
 * Write a settings file.
 *
 * @param {Object} settings Settings.
 * @param {Object} others   Other parts of the file.
 * @return {string} Its text.
 */
function fileWith( settings, others = {} ) {
	return JSON.stringify( { plugin: 'enginescript-site-optimizer', format: 1, settings, ...others } );
}

/**
 * Choose a file and have it checked.
 *
 * @param {import('@playwright/test').Page} page Page to use.
 * @param {string}                          text Text of the file.
 * @return {Promise<string>} Text of the page that answers.
 */
async function checkFile( page, text ) {
	await page.goto( TAB );
	await page.locator( '#es-optimizer-settings-file' ).setInputFiles( { name: 'settings.json', mimeType: 'application/json', buffer: Buffer.from( text, 'utf8' ) } );
	await submitForm( page, page.locator( CHECK ) );
	return page.locator( '#wpbody-content .wrap' ).innerText();
}

/**
 * Read the list of changes.
 *
 * @param {import('@playwright/test').Page} page Page with the list.
 * @return {Promise<string[][]>} Name, value now, and value in the file, by row.
 */
function changes( page ) {
	return page.locator( '.wp-list-table tbody tr' ).evaluateAll( ( rows ) => rows.map( ( row ) => [ row.querySelector( 'strong' ).innerText, ...[ ...row.querySelectorAll( 'td[data-colname]' ) ].map( ( cell ) => cell.innerText ) ] ) );
}

// 1. The tab, its help, and its two forms.
async function tabAndHelp( { e, page } ) {
	plant();
	await page.goto( TAB );
	check( e, 'the tab is the last one, and is shown', await page.locator( 'a.nav-tab' ).last().innerText() === 'Export & Import' && await page.locator( '.nav-tab-active' ).innerText() === 'Export & Import' );
	const help = await tabHelp( page, e );
	check( e, 'the help says what the file leaves out', help.includes( 'It names no account, password, or address of this site.' ), help );
	await axe( page, e, 'Export & Import tab' );
	await page.locator( CHECK ).click();
	check( e, 'the browser asks for a file first', await page.locator( '#es-optimizer-settings-file' ).evaluate( ( node ) => node.matches( ':invalid' ) ) && page.url() === TAB );
}

// 2. The download holds the settings of this site, and can be used again.
async function download( { e, page, state } ) {
	await page.goto( TAB );
	const [ file ] = await Promise.all( [ page.waitForEvent( 'download' ), page.locator( 'input[type="submit"][value="Download the settings"]' ).click() ] );
	check( e, 'the download has a name with its date', /^site-optimizer-settings-[0-9]{4}-[0-9]{2}-[0-9]{2}[.]json$/.test( file.suggestedFilename() ), file.suggestedFilename() );
	// Playwright chose the path.
	// nosemgrep: javascript_pathtraversal_rule-non-literal-fs-filename, gitlab.eslint.detect-non-literal-fs-filename
	state.file = fs.readFileSync( await file.path(), 'utf8' );
	const data = JSON.parse( state.file );
	const on = Object.entries( data.settings ).filter( ( [ , value ] ) => value === true ).map( ( [ name ] ) => name );
	check( e, 'the file has the settings of this site', on.join() === 'disable_emojis,disable_xmlrpc' && data.settings.preconnect_domains.join() === 'https://fonts.example.com,https://cdn.example.com' && data.settings.normal_mail_domains.join() === 'acme.com', data );
	check( e, 'the file names no address or account of this site', ! state.file.includes( new URL( BASE ).host ) && ! state.file.includes( 'admin' ), state.file );

	const text = await checkFile( page, state.file );
	check( e, 'nothing would change on the same site', text.includes( 'Nothing would change' ) && await page.locator( SAVE ).count() === 0, text );
}

// 3. On a site with other settings the page lists the changes, and saves them only when it is told to.
async function question( { e, page, state } ) {
	php( "update_option('es_optimizer_options', ['remove_rsd_link' => 1]); delete_option('es_optimizer_users_allowed'); echo wp_json_encode(true);" );
	const before = JSON.stringify( stored() );
	const text = await checkFile( page, state.file );
	check( e, 'the page counts the changes', text.includes( '5 settings would change. Nothing has been saved yet.' ), text );
	const rows = await changes( page );
	check( e, 'each change is listed with both values', JSON.stringify( rows ) === JSON.stringify( [
		[ 'Disable WordPress Emojis', 'Off', 'On' ],
		[ 'Remove RSD Link', 'On', 'Off' ],
		[ 'Disable XML-RPC', 'Off', 'On' ],
		[ 'Preconnect Domains', 'Empty list', 'https://fonts.example.com\nhttps://cdn.example.com' ],
		[ 'Mail domains that count as normal', 'Empty list', 'acme.com' ],
	] ), rows );
	check( e, 'nothing is saved yet', JSON.stringify( stored() ) === before, stored() );
	await axe( page, e, 'What would change' );
	await narrowList( page, e, 'What would change' );

	await submitForm( page, page.locator( SAVE ) );
	check( e, 'the page says how many were changed', await page.locator( '.notice-success' ).innerText() === '5 settings were changed.' );
	const after = stored();
	check( e, 'the settings are the ones of the file', JSON.stringify( after ) === JSON.stringify( { options: { disable_emojis: 1, preconnect_domains: 'https://fonts.example.com\nhttps://cdn.example.com', disable_xmlrpc: 1 }, mail: [ 'acme.com' ] } ), after );
	await page.reload();
	check( e, 'the notice is gone after a reload', await page.locator( '.notice-success' ).count() === 0 );
}

// 4. Settings that the file does not have stay, and what cannot be used is named.
async function partOfTheSettings( { e, page } ) {
	const text = await checkFile( page, fileWith( {
		remove_shortlink: true,
		disable_xmlrpc: 'no',
		dns_prefetch_domains: [ LONG, 'http://plain.example.com', 'https://user:secret@example.com' ],
		'<img src=x onerror=alert(1)>': true,
	} ) );
	check( e, 'the rest is named with its reason', text.includes( '1 setting in the file is skipped, because its value cannot be used: disable_xmlrpc.' ) && text.includes( 'because this version of the plugin does not know it: imgsrcxonerroralert1.' ) && text.includes( 'DNS Prefetch Domains: 2 entries are left out' ), text );
	check( e, 'the page does not repeat a refused entry', ! text.includes( 'secret' ) && ! ( await page.content() ).includes( 'secret' ) );
	// The crash that submitForm() describes comes here although two frames are drawn.
	await page.waitForLoadState( 'networkidle' );
	await page.setViewportSize( { width: 320, height: 800 } );
	await page.locator( '.wp-list-table tbody tr', { hasText: 'DNS Prefetch Domains' } ).locator( '.toggle-row' ).click();
	const overflow = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
	check( e, 'a long domain does not make a phone scroll sideways', overflow <= 0, overflow );
	await page.setViewportSize( { width: 1280, height: 720 } );
	await submitForm( page, page.locator( SAVE ) );
	const { options } = stored();
	check( e, 'the other settings are as before', options.remove_shortlink === 1 && options.disable_xmlrpc === 1 && options.disable_emojis === 1 && options.dns_prefetch_domains === LONG, options );
}

// 5. Files that cannot be used.
async function badFiles( { e, page } ) {
	const before = JSON.stringify( stored() );
	const files = [
		[ 'a picture', 'GIF89a', 'This is not a settings file of Site Optimizer, or it is damaged.' ],
		[ 'a file of another plugin', fileWith( {}, { plugin: 'other' } ), 'This is not a settings file of Site Optimizer, or it is damaged.' ],
		[ 'a file of a later version', fileWith( {}, { format: 2 } ), 'This file comes from a newer version of Site Optimizer.' ],
		[ 'a very large file', fileWith( { disable_emojis: false } ) + ' '.repeat( 300000 ), 'This file is too large for a settings file.' ],
		[ 'an empty file', '', 'No file arrived.' ],
	];
	for ( const [ label, text, message ] of files ) {
		await checkFile( page, text );
		const notice = await page.locator( '.notice-error' ).innerText();
		check( e, `${ label } is refused with its reason`, notice.includes( message ), notice );
	}
	check( e, 'nothing was saved', JSON.stringify( stored() ) === before );
}

// 6. Without the nonce nothing is sent or saved.
async function forgedRequests( { e, page, context } ) {
	const before = JSON.stringify( stored() );
	const answers = [];
	for ( const action of [ 'export', 'check', 'import' ] ) {
		const answer = await context.request.post( TAB, { form: { es_optimizer_transfer_action: action, es_settings: fileWith( { disable_emojis: false } ), _wpnonce: 'forged' } } );
		answers.push( `${ answer.status() } ${ ( await answer.text() ).includes( '"plugin"' ) }` );
	}
	check( e, 'a request without the nonce is refused', answers.join() === '403 false,403 false,403 false', answers );
	check( e, 'a forged request saves nothing', JSON.stringify( stored() ) === before );
	await page.goto( TAB );
}

// 7. The commands write and read the same file.
async function commands( { e, page, state } ) {
	plant();
	const text = wp( 'site-optimizer', 'settings', 'export' );
	check( e, 'the command writes the same file as the button', JSON.stringify( JSON.parse( text ) ) === JSON.stringify( JSON.parse( state.file ) ), text );
	reset();
	php( `file_put_contents('/tmp/es-e2e-settings.json', base64_decode('${ Buffer.from( text, 'utf8' ).toString( 'base64' ) }')); echo wp_json_encode(true);` );
	const dry = wp( 'site-optimizer', 'settings', 'import', '/tmp/es-e2e-settings.json', '--dry-run' );
	check( e, 'a dry run shows the changes and saves nothing', dry.includes( 'disable_xmlrpc' ) && dry.includes( '4 would change. Nothing was saved.' ) && Object.keys( stored().options ).length === 0, dry );
	const saved = wp( 'site-optimizer', 'settings', 'import', '/tmp/es-e2e-settings.json', '--yes' );
	check( e, 'the command saves the settings', saved.includes( 'Success: 4 changed.' ) && wp( 'site-optimizer', 'settings', 'export' ) === text, saved );
	await page.goto( TAB );
	const log = pluginLogLines();
	check( e, 'no PHP message names the plugin', log.length === 0, log );
}

const STEPS = [ tabAndHelp, download, question, partOfTheSettings, badFiles, forgedRequests, commands ];

runEngines( 'transfer', [ [ 'chromium', chromium ], [ 'firefox', firefox ], [ 'webkit', webkit ] ], ( engine, launcher ) => browse( 'transfer', engine, launcher, STEPS ), reset );
