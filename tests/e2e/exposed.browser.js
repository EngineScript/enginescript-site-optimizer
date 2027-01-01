/*
 * Browser test of the Exposed Files page on a disposable WordPress site, in Chromium, Firefox, and WebKit.
 * The web server must be Apache with .htaccess files, which decide here what a visitor gets.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=exposed`;
// Every sample holds this text, which must never be on the page.
const CONTENTS = 'es-e2e-contents';
const HOSTILE = '"><img src=x onerror=alert(1)> 50%.sql';
const SETUP = '<?php phpinfo();\n';

// Private files: the list each belongs on, and why it is listed. The large one holds its text many times.
const SAMPLES = [
	{ list: 'public', path: '.env', why: 'Settings, often with passwords' },
	{ list: 'public', path: '.git/HEAD', why: 'The history of the program code, as a whole folder' },
	{ list: 'public', path: HOSTILE, why: 'A copy of a database' },
	{ list: 'public', path: 'es-e2e-info.php', text: SETUP, why: 'Shows the setup of PHP and the server' },
	{ list: 'public', path: 'es-e2e.zip', times: 20000, why: 'An archive, which can hold a copy of the site' },
	{ list: 'public', path: 'wp-config-es-e2e.txt', why: 'Settings, often with passwords' },
	{ list: 'public', path: 'wp-content/es-e2e.log', why: 'A log' },
	{ list: 'closed', path: 'wp-content/es-e2e-refused.sql', why: 'A copy of a database' },
	{ list: 'closed', path: 'wp-content/es-e2e-page.bak', why: 'An old copy of a file' },
	{ list: 'untested', path: 'wp-content/es-e2e-away.log', why: 'A log' },
	{ list: '', path: 'es-e2e-empty.log', text: '' },
	{ list: '', path: 'es-e2e-more.php', text: '<?php\necho 1;\nphpinfo();\n' },
	{ list: '', path: 'es-e2e/inner.sql' },
];

// The first is refused, the second leads to the home page, and the third to another site.
const RULES = [
	'<Files "es-e2e-refused.sql">',
	'Require all denied',
	'</Files>',
	`RedirectMatch 302 "/es-e2e-page[.]bak$" "${ BASE }/"`,
	'RedirectMatch 302 "/es-e2e-away[.]log$" "http://example.invalid/"',
	'',
].join( '\n' );

/**
 * Write a value as PHP code.
 *
 * @param {unknown} value Value that JSON can hold.
 * @return {string} PHP expression.
 */
function literal( value ) {
	return `json_decode(base64_decode('${ Buffer.from( JSON.stringify( value ), 'utf8' ).toString( 'base64' ) }'), true)`;
}

/**
 * Add a rule at the end of the .htaccess file in the main folder, in place of an earlier one.
 *
 * @param {string} text Rule, or an empty string for none.
 */
function rule( text ) {
	php( `
		$file = ABSPATH . '.htaccess';
		$own = is_file($file) ? explode("\\n# es-e2e\\n", file_get_contents($file))[0] : '';
		file_put_contents($file, $own . ${ literal( text ? `\n# es-e2e\n${ text }\n` : '' ) });
		echo wp_json_encode(true);
	` );
}

/** Remove the samples, the rules of the web server, and the last result. */
function reset() {
	wp( 'config', 'delete', 'DISALLOW_FILE_MODS' );
	php( `
		foreach (${ literal( SAMPLES ) } as $sample) { if (is_file(ABSPATH . $sample['path'])) { unlink(ABSPATH . $sample['path']); } }
		foreach (['.git', 'es-e2e'] as $folder) { if (is_dir(ABSPATH . $folder)) { rmdir(ABSPATH . $folder); } }
		if (is_file(WP_CONTENT_DIR . '/.htaccess')) { unlink(WP_CONTENT_DIR . '/.htaccess'); }
		delete_site_option('es_optimizer_exposed_scan');
		echo wp_json_encode(true);
	` );
	rule( '' );
}

/**
 * Write the samples and the rules of the web server.
 *
 * @return {unknown} True, or an error.
 */
function plant() {
	return php( `
		foreach (${ literal( SAMPLES ) } as $sample) { wp_mkdir_p(dirname(ABSPATH . $sample['path'])); file_put_contents(ABSPATH . $sample['path'], str_repeat($sample['text'] ?? '${ CONTENTS }', $sample['times'] ?? 1)); }
		file_put_contents(WP_CONTENT_DIR . '/.htaccess', ${ literal( RULES ) });
		echo wp_json_encode(true);
	` );
}

/**
 * Read which files are on the disk.
 *
 * @param {...string} paths Paths in the WordPress folder.
 * @return {string} For each path, whether it is there, as JSON.
 */
function onDisk( ...paths ) {
	return JSON.stringify( php( `echo wp_json_encode(array_map(static fn (string $path): bool => file_exists(ABSPATH . $path), ${ literal( paths ) }));` ) );
}

/**
 * Get the name that the page shows for a sample: that of the folder for a file in a repository.
 *
 * @param {string} path Path of the sample.
 * @return {string} Name.
 */
function nameOf( path ) {
	return path.startsWith( '.git/' ) ? '.git' : path.split( '/' ).pop();
}

/**
 * Find the row of a file.
 *
 * @param {import('@playwright/test').Page} page Page with a list.
 * @param {string}                          name Name that the page shows.
 * @return {import('@playwright/test').Locator} The row.
 */
function rowOf( page, name ) {
	return page.locator( `tr:has(td.column-file strong:text-is(${ JSON.stringify( name ) }))` );
}

/**
 * Read the files on the page, with the reason of each. WordPress's own log is left out: it exists only after an error.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<string>} Names and reasons, sorted, as JSON.
 */
async function listed( page ) {
	const files = await page.locator( '.wp-list-table tbody tr' ).evaluateAll( ( rows ) => rows.map( ( row ) => `${ row.querySelector( 'td.column-file strong' ).textContent }: ${ row.querySelector( 'td.column-reason' ).textContent }` ) );
	return JSON.stringify( files.filter( ( file ) => file !== 'debug.log: A log' ).sort() );
}

/**
 * Read the notices at the top of the page.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<string>} Their text.
 */
async function notices( page ) {
	return ( await page.locator( '.wrap .notice' ).allInnerTexts() ).join( ' | ' );
}

/**
 * Press a button by its text.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {string}                          label Text of the button.
 */
async function press( page, label ) {
	await submitForm( page, page.locator( `input[type="submit"][value="${ label }"]` ).last() );
}

/**
 * Select files on the list of the public ones, and open the confirmation.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {...string}                       names Names that the page shows.
 */
async function select( page, ...names ) {
	await page.goto( `${ TAB }&view=public` );
	for ( const name of names ) {
		await rowOf( page, name ).locator( 'input[name="file_ids[]"]' ).check();
	}
	await press( page, 'Delete the selected files' );
}

/**
 * Tick the box of the confirmation, and delete.
 *
 * @param {import('@playwright/test').Page} page Page with the confirmation.
 * @return {Promise<string>} The notices that follow.
 */
async function confirm( page ) {
	await page.locator( '#es-optimizer-confirm-delete' ).check();
	await press( page, 'Delete the files permanently' );
	return notices( page );
}

// 1. The page, its help, and the first check, which puts each file on its own list.
async function firstCheck( { e, page } ) {
	await page.goto( TAB );
	const help = await tabHelp( page, e );
	check( e, 'the help says what happens to the contents of a file', help.includes( 'What a file contains is never shown or kept.' ) );
	check( e, 'before a check there is no list', await page.locator( '.wp-list-table' ).count() === 0 );
	await axe( page, e, 'page before a check' );
	await press( page, 'Look for exposed files' );
	check( e, 'the check reports', ( await notices( page ) ).includes( 'The check is finished.' ), await notices( page ) );

	for ( const list of [ 'public', 'untested', 'closed' ] ) {
		await page.goto( `${ TAB }&view=${ list }` );
		const found = await listed( page );
		const expected = SAMPLES.filter( ( sample ) => sample.list === list ).map( ( sample ) => `${ nameOf( sample.path ) }: ${ sample.why }` );
		check( e, `${ list }: the list has these files for these reasons, and no others`, found === JSON.stringify( expected.sort() ), found );
		check( e, `${ list }: every file has a search link`, await page.locator( 'td.column-file a[href^="https://www.google.com/search?q="]' ).count() === await page.locator( 'td.column-file' ).count() );
		check( e, `${ list }: the page does not show what the files contain`, ! ( await page.content() ).includes( CONTENTS ) );
		await axe( page, e, `the list "${ list }"` );
		await narrowList( page, e, `the list "${ list }"` );
	}
	const kept = php( `echo wp_json_encode(str_contains(serialize(get_site_option('es_optimizer_exposed_scan')), '${ CONTENTS }'));` );
	check( e, 'nor is it kept', kept === false, kept );
	await page.goto( TAB );
	check( e, 'the public files come first', /^Public \([0-9]+\)$/.test( await page.locator( 'nav[aria-label="File lists"] a[aria-current="page"]' ).innerText() ) );
	check( e, 'a file with markup in its name is shown as text', await page.locator( '.wrap img' ).count() === 0 );
}

// 2. What the page says is true: a browser without a login gets the public files at their addresses, and not the others.
async function addresses( { e, page } ) {
	const visitor = await page.context().browser().newContext();
	for ( const list of [ 'public', 'closed' ] ) {
		await page.goto( `${ TAB }&view=${ list }` );
		const links = await page.locator( 'td.column-file a[target="_blank"]:not([href*="google.com"])' ).evaluateAll( ( nodes ) => nodes.map( ( node ) => node.href ) );
		const wrong = [];
		for ( const link of links.filter( ( address ) => ! address.endsWith( '/debug.log' ) ) ) {
			const text = await ( await visitor.request.get( link ) ).text();
			if ( ( text.includes( CONTENTS ) || text.includes( 'phpinfo()' ) ) !== ( list === 'public' ) ) {
				wrong.push( link );
			}
		}
		check( e, `${ list }: a visitor gets what the page says`, links.length >= 2 && wrong.length === 0, [ links, wrong ] );
	}
	await visitor.close();
}

// 3. Deleting asks first, and deletes only listed files that have not changed.
async function deletion( { e, page } ) {
	await select( page, '.env', HOSTILE );
	const text = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'the confirmation says that it cannot be undone', text.includes( 'Delete 2 files permanently?' ) && text.includes( 'This cannot be undone.' ) && text.includes( 'If a public file holds passwords or keys, change those too' ), text.slice( 0, 400 ) );
	await axe( page, e, 'confirmation' );
	const box = page.locator( '#es-optimizer-confirm-delete' );
	await box.evaluate( ( node ) => node.removeAttribute( 'required' ) );
	await press( page, 'Delete the files permanently' );
	check( e, 'the server asks for the box', ( await notices( page ) ).includes( 'Nothing was deleted. Tick the box first.' ) && onDisk( '.env' ) === '[true]', await notices( page ) );
	const result = await confirm( page );
	check( e, 'the notice counts the files', result.includes( '2 files were deleted permanently.' ), result );
	check( e, 'they are gone, and the others are not', onDisk( '.env', HOSTILE, 'es-e2e.zip', 'wp-content/es-e2e.log' ) === '[false,false,true,true]' );

	await select( page, 'es-e2e.log' );
	php( "file_put_contents(WP_CONTENT_DIR . '/es-e2e.log', 'more', FILE_APPEND); echo wp_json_encode(true);" );
	const changed = await confirm( page );
	check( e, 'a file that has changed since the check stays', changed.includes( '1 file was not deleted: it is gone or has changed since the scan.' ) && onDisk( 'wp-content/es-e2e.log' ) === '[true]', changed );

	const repository = php( "echo wp_json_encode(es_optimizer_uploads_id(realpath(ABSPATH) . '/.git/HEAD'));" );
	for ( const [ label, value ] of [ [ 'a file of a repository', repository ], [ 'a path', '../wp-config.php' ] ] ) {
		await page.goto( `${ TAB }&view=public` );
		const file = rowOf( page, 'es-e2e.zip' ).locator( 'input[name="file_ids[]"]' );
		await file.evaluate( ( node, id ) => {
			node.value = id;
		}, value );
		await file.check();
		await press( page, 'Delete the selected files' );
		check( e, `${ label } in the form is refused`, ( await notices( page ) ).includes( '1 entry was skipped: it is not on the list of the last scan' ) && onDisk( '.git/HEAD', 'wp-config.php' ) === '[true,true]', await notices( page ) );
	}
}

// 4. A repository has no box. The rule that the page shows for Apache blocks it.
async function repositories( { e, page } ) {
	await page.goto( `${ TAB }&view=public` );
	check( e, 'a repository has no box', await rowOf( page, '.git' ).locator( 'input' ).count() === 0 && await rowOf( page, '.git' ).count() === 1 );
	const advice = await page.locator( '#wpbody-content .wrap li code', { hasText: 'RedirectMatch' } ).innerText();
	rule( advice );
	await press( page, 'Check again from the start' );
	await page.goto( `${ TAB }&view=closed` );
	check( e, 'with the rule from the page, the repository is no longer public', await rowOf( page, '.git' ).count() === 1, advice );
	check( e, 'and the rule is no longer shown with the public files', await page.goto( `${ TAB }&view=public` ) && await rowOf( page, '.git' ).count() === 0 && await page.locator( '.wrap li code', { hasText: 'RedirectMatch' } ).count() === 0 );
}

// 5. A site that turns its own requests away says nothing about its visitors, so no file counts as safe.
async function unanswered( { e, page } ) {
	rule( 'RewriteEngine On\nRewriteCond %{HTTP:Range} ^bytes=0-8191$\nRewriteRule ^ - [F]' );
	await page.goto( TAB );
	await press( page, 'Check again from the start' );
	const text = await page.locator( 'nav[aria-label="File lists"]' ).innerText();
	check( e, 'without answers every file is on the list of those that could not be tested', text.includes( 'Public (0)' ) && text.includes( 'Not public (0)' ) && ! text.includes( 'Could not be tested (0)' ), text );
	rule( '' );
	await press( page, 'Check again from the start' );
}

// 6. A site that forbids changes to its files does not offer the deletion, and refuses a form that was open.
async function locked( { e, page } ) {
	await page.goto( `${ TAB }&view=public` );
	await rowOf( page, 'es-e2e.zip' ).locator( 'input[name="file_ids[]"]' ).check();
	// PHP keeps the compiled wp-config.php for 2 seconds before it looks at the file again.
	wp( 'config', 'set', 'DISALLOW_FILE_MODS', 'true', '--raw' );
	await page.waitForTimeout( 3000 );
	await press( page, 'Delete the selected files' );
	check( e, 'locked site: a deletion is refused', ( await notices( page ) ).includes( 'Nothing was deleted: this site does not allow changes to its files' ) && onDisk( 'es-e2e.zip' ) === '[true]', await notices( page ) );
	const text = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'locked site: the page says what to do instead, and has no box', text.includes( 'Delete them over SFTP or SSH' ) && await page.locator( '.wp-list-table input, input[value="Delete the selected files"]' ).count() === 0, text.slice( 0, 1500 ) );
	wp( 'config', 'delete', 'DISALLOW_FILE_MODS' );
	await page.waitForTimeout( 3000 );
}

// 7. A check that stopped on time goes on where it was.
async function continued( { e, page } ) {
	php( `
		$scan = get_site_option('es_optimizer_exposed_scan');
		$scan['pending'] = [[realpath(ABSPATH) . '/.env', '']];
		update_site_option('es_optimizer_exposed_scan', $scan);
		file_put_contents(ABSPATH . '.env', '${ CONTENTS }');
		echo wp_json_encode(true);
	` );
	await page.goto( TAB );
	check( e, 'an unfinished check says so', ( await page.locator( '.es-optimizer-scan' ).innerText() ).includes( 'Not finished yet' ) );
	await press( page, 'Continue the check' );
	check( e, 'it goes on to the end', ( await notices( page ) ).includes( 'The check is finished.' ) && await rowOf( page, '.env' ).count() === 1, await listed( page ) );
}

// 8. Site Health shows the result.
async function siteHealth( { e, page } ) {
	await page.goto( `${ BASE }/wp-admin/site-health.php` );
	const title = page.locator( '.site-health-issues-wrapper button', { hasText: 'Visitors can download private files of this site' } );
	await title.waitFor( { timeout: 60000 } );
	await title.click();
	const text = await page.locator( '.health-check-accordion-panel:visible' ).first().innerText();
	check( e, 'Site Health shows the result, with a link to the page, and names no file', /Public: [1-9]/.test( text ) && ! text.includes( 'es-e2e' ) && await page.locator( '.health-check-accordion-panel:visible a[href*="tab=exposed"]' ).count() === 1, text );
}

const STEPS = [ firstCheck, addresses, deletion, repositories, unanswered, locked, continued, siteHealth ];

async function run( e, launcher ) {
	reset();
	const planted = plant();
	check( e, 'the site is prepared', planted === true, planted );
	await browse( 'exposed', e, launcher, STEPS );

	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'exposed',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
