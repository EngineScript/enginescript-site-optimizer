/*
 * Browser test of the WordPress Files page on a disposable WordPress site, in Chromium, Firefox, and WebKit.
 * The site must reach api.wordpress.org for the list, and downloads.wordpress.org for the re-install.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=corefiles`;
// WordPress runs the file in mu-plugins on every request, so its code does nothing that shows.
const CODE = "<?php\n$es_e2e = 'es-e2e sample';\n";
const HOSTILE = '"><img src=x onerror=alert(1)>.php';
const CHANGED = 'license.txt';
const LOST = 'wp-admin/images/align-center-2x.png';
const OPTIONAL = 'readme.html';
const OLD = 'wp-admin/css/upload.css';

// Files that are not part of WordPress, and whether the page lists them.
const SAMPLES = [
	{ listed: true, path: 'es-e2e.php', text: CODE },
	{ listed: true, path: 'wp-includes/es-e2e/shell.php', text: CODE },
	{ listed: true, path: 'wp-includes/es-e2e/late.php', text: CODE },
	{ listed: true, path: `wp-admin/es-e2e/${ HOSTILE }`, text: CODE },
	{ listed: true, path: 'wp-admin/es-e2e/notes.txt', text: 'Sample' },
	{ listed: true, path: 'wp-content/mu-plugins/index.php', text: CODE },
	{ listed: true, path: OLD, text: '/* Sample */' },
	{ listed: true, path: 'wp-config-es-e2e.php', text: "<?php\n$es_e2e = 'es-e2e password';\n" },
	{ listed: false, path: 'es-e2e.txt', text: 'Sample' },
	{ listed: false, path: 'es-e2e/other-program.php', text: CODE },
	{ listed: false, path: 'wp-admin/es-e2e/index.php', text: '<?php\n// Silence is golden.\n' },
];

/**
 * Write a value as PHP code.
 *
 * @param {unknown} value Value that JSON can hold.
 * @return {string} PHP expression.
 */
function literal( value ) {
	return `json_decode(base64_decode('${ Buffer.from( JSON.stringify( value ), 'utf8' ).toString( 'base64' ) }'), true)`;
}

/** Put the files of WordPress back, and remove the samples, the last result, and the prepared offer. */
function reset() {
	wp( 'config', 'delete', 'DISALLOW_FILE_MODS' );
	php( `
		$kept = sys_get_temp_dir() . '/es-e2e-core';
		foreach (is_dir($kept) ? array_diff(scandir($kept), ['.', '..']) : [] as $name) { copy("$kept/$name", ABSPATH . rawurldecode($name)); unlink("$kept/$name"); }
		foreach (${ literal( SAMPLES ) } as $sample) { if (is_file(ABSPATH . $sample['path'])) { unlink(ABSPATH . $sample['path']); } }
		foreach (['es-e2e', 'wp-admin/es-e2e', 'wp-includes/es-e2e'] as $folder) { if (is_dir(ABSPATH . $folder)) { rmdir(ABSPATH . $folder); } }
		delete_site_option('es_optimizer_core_scan');
		delete_site_transient('update_core');
		echo wp_json_encode(true);
	` );
}

/**
 * Change one file of WordPress, delete two, and add the samples. The originals are kept beside the site.
 *
 * WordPress offers only its newest version again. Here its answer is prepared, so that the test does not
 * depend on which version is the newest one today; the download is the real one.
 *
 * @return {unknown} True, or an error.
 */
function plant() {
	return php( `
		$kept = sys_get_temp_dir() . '/es-e2e-core';
		wp_mkdir_p($kept);
		foreach (${ literal( [ CHANGED, LOST, OPTIONAL ] ) } as $path) { copy(ABSPATH . $path, $kept . '/' . rawurlencode($path)); }
		file_put_contents(ABSPATH . '${ CHANGED }', "\\nes-e2e <b>sample</b>\\n", FILE_APPEND);
		unlink(ABSPATH . '${ LOST }');
		unlink(ABSPATH . '${ OPTIONAL }');
		foreach (${ literal( SAMPLES ) } as $sample) { wp_mkdir_p(dirname(ABSPATH . $sample['path'])); file_put_contents(ABSPATH . $sample['path'], $sample['text']); }
		$version = wp_get_wp_version();
		$url = "https://downloads.wordpress.org/release/wordpress-$version";
		$packages = (object) ['full' => "$url.zip", 'no_content' => "$url-no-content.zip", 'new_bundled' => false, 'partial' => false, 'rollback' => false];
		$offer = (object) ['response' => 'latest', 'download' => "$url.zip", 'locale' => 'en_US', 'packages' => $packages, 'current' => $version, 'version' => $version, 'php_version' => '7.4', 'mysql_version' => '5.5.5', 'new_bundled' => '6.7', 'partial_version' => ''];
		set_site_transient('update_core', (object) ['updates' => [$offer], 'last_checked' => time(), 'version_checked' => $version, 'translations' => []]);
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
 * Find the row of a file.
 *
 * @param {import('@playwright/test').Page} page Page with a list.
 * @param {string}                          name File name.
 * @return {import('@playwright/test').Locator} The row.
 */
function rowOf( page, name ) {
	return page.locator( `tr:has(td.column-file strong:text-is(${ JSON.stringify( name ) }))` );
}

/**
 * Read why a file is listed.
 *
 * @param {import('@playwright/test').Page} page Page with a list.
 * @param {string}                          name File name.
 * @return {Promise<string>} The reason in its row.
 */
function reasonOf( page, name ) {
	return rowOf( page, name ).locator( 'td.column-reason' ).innerText();
}

/**
 * Read the files on the page. The Docker image has a file of its own in the main folder, which is left out.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<string>} Paths, sorted, as JSON.
 */
async function listed( page ) {
	const files = await page.locator( 'td.column-file' ).evaluateAll( ( cells ) => cells.map( ( cell ) => cell.querySelector( 'code' ).textContent + cell.querySelector( 'strong' ).textContent ) );
	return JSON.stringify( files.map( ( file ) => file.slice( 1 ) ).filter( ( file ) => file !== 'wp-config-docker.php' ).sort() );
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
 * Select files that are not part of WordPress, and open the confirmation.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {...string}                       names File names.
 */
async function select( page, ...names ) {
	await page.goto( `${ TAB }&view=unknown` );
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

/**
 * Forbid changes to the files of the site, or allow them again.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {boolean}                         value Whether to forbid them.
 */
async function lock( page, value ) {
	if ( value ) {
		wp( 'config', 'set', 'DISALLOW_FILE_MODS', 'true', '--raw' );
	} else {
		wp( 'config', 'delete', 'DISALLOW_FILE_MODS' );
	}
	// PHP keeps the compiled wp-config.php for 2 seconds before it looks at the file again.
	await page.waitForTimeout( 3000 );
}

// 1. The page, its help, and the first check, which puts each file on its own list.
async function firstCheck( { e, page } ) {
	await page.goto( TAB );
	const help = await tabHelp( page, e );
	check( e, 'the help names what is sent to WordPress.org', help.includes( 'It sends WordPress.org the version and the language of your WordPress, not the address of your site.' ) );
	check( e, 'before a check there is no list', await page.locator( '.wp-list-table' ).count() === 0 );
	await axe( page, e, 'page before a check' );
	await press( page, 'Check the WordPress files' );
	check( e, 'the check reports', ( await notices( page ) ).includes( 'The WordPress files were checked.' ), await notices( page ) );

	const lists = {
		changed: [ CHANGED ],
		unknown: SAMPLES.filter( ( sample ) => sample.listed ).map( ( sample ) => sample.path ),
		missing: [ LOST, OPTIONAL ],
	};
	for ( const [ list, paths ] of Object.entries( lists ) ) {
		await page.goto( `${ TAB }&view=${ list }` );
		const found = await listed( page );
		check( e, `${ list }: the list has these files and no others`, found === JSON.stringify( paths.sort() ), found );
		check( e, `${ list }: every file has a search link`, await page.locator( 'td.column-file a[href^="https://www.google.com/search?q="]' ).count() === await page.locator( 'td.column-file' ).count() );
		await axe( page, e, `the list "${ list }"` );
		await narrowList( page, e, `the list "${ list }"` );
	}
	check( e, 'a file with markup in its name is shown as text', await page.locator( '.wrap img' ).count() === 0 );
}

// 2. Why a file is listed, and what can be done with it there.
async function rows( { e, page } ) {
	await page.goto( `${ TAB }&view=unknown` );
	const reasons = [ await reasonOf( page, 'shell.php' ), await reasonOf( page, 'upload.css' ), await reasonOf( page, 'index.php' ), await reasonOf( page, 'notes.txt' ) ];
	check(
		e,
		'each file says why it is listed',
		JSON.stringify( reasons ) === JSON.stringify( [ 'Program code for the server', 'An earlier WordPress had a file here, which updates normally delete', 'Holds code, but this file is normally empty', 'Not part of WordPress' ] ),
		reasons,
	);

	const copy = rowOf( page, 'wp-config-es-e2e.php' );
	const id = await copy.locator( 'input[name="file_ids[]"]' ).inputValue();
	check( e, 'a copy of the settings file has no link to its contents', await copy.locator( 'a', { hasText: 'View contents' } ).count() === 0 );
	await page.goto( `${ TAB }&es_file=${ id }` );
	check( e, 'nor does its address show them', ! ( await page.content() ).includes( 'es-e2e password' ) && await page.locator( '.wp-list-table' ).count() === 1 );

	await page.goto( `${ TAB }&view=missing` );
	check( e, 'a missing file that nothing needs says so', await reasonOf( page, OPTIONAL ) === 'Missing, but not needed' );
	check( e, 'a missing file has no contents to view and no box', await page.locator( 'a', { hasText: 'View contents' } ).count() === 0 && await page.locator( '.wp-list-table input' ).count() === 0 );

	await page.goto( TAB );
	check( e, 'the changed files come first', await page.locator( 'nav[aria-label="File lists"] a[aria-current="page"]' ).innerText() === 'Changed (1)' );
	check( e, 'a changed file has no box, because WordPress needs it', await page.locator( '.wp-list-table input' ).count() === 0 );
	await rowOf( page, CHANGED ).locator( 'a', { hasText: 'View contents' } ).click();
	await page.locator( 'h2', { hasText: `Contents of ${ CHANGED }` } ).waitFor();
	const text = await page.locator( '.es-optimizer-preview' ).innerText();
	check( e, 'its contents are shown as text', text.includes( 'WordPress - Web publishing software' ), text.slice( 0, 200 ) );
	check( e, 'and it cannot be deleted from there', await page.locator( 'input[value="Delete this file"]' ).count() === 0 );
	await axe( page, e, 'preview' );
}

// 3. Deleting asks first, and deletes only what is not part of WordPress and has not changed.
async function deletion( { e, page } ) {
	await select( page, 'shell.php', HOSTILE );
	const text = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'the confirmation says that it cannot be undone', text.includes( 'Delete 2 files permanently?' ) && text.includes( 'This cannot be undone.' ), text.slice( 0, 400 ) );
	await axe( page, e, 'confirmation' );
	const box = page.locator( '#es-optimizer-confirm-delete' );
	await box.evaluate( ( node ) => node.removeAttribute( 'required' ) );
	await press( page, 'Delete the files permanently' );
	check( e, 'the server asks for the box', ( await notices( page ) ).includes( 'Nothing was deleted. Tick the box first.' ) && onDisk( 'wp-includes/es-e2e/shell.php' ) === '[true]', await notices( page ) );
	const result = await confirm( page );
	check( e, 'the notice counts the files', result.includes( '2 files were deleted permanently.' ), result );
	check( e, 'they are gone, and the others are not', onDisk( 'wp-includes/es-e2e/shell.php', `wp-admin/es-e2e/${ HOSTILE }`, 'wp-includes/es-e2e/late.php', 'es-e2e.php' ) === '[false,false,true,true]' );

	await select( page, 'index.php' );
	const index = await confirm( page );
	check( e, 'a file in wp-content is deleted too', index.includes( '1 file was deleted permanently.' ) && onDisk( 'wp-content/mu-plugins/index.php' ) === '[false]', index );

	await select( page, 'late.php' );
	php( "file_put_contents(ABSPATH . 'wp-includes/es-e2e/late.php', 'changed'); echo wp_json_encode(true);" );
	const changed = await confirm( page );
	check( e, 'a file that has changed since the check stays', changed.includes( '1 file was not deleted: it is gone or has changed since the scan.' ) && onDisk( 'wp-includes/es-e2e/late.php' ) === '[true]', changed );

	// The ID of a changed file of WordPress is right, but only the files of the other list can be deleted.
	for ( const [ label, value ] of [ [ 'a file of WordPress', php( `echo wp_json_encode(es_optimizer_uploads_id('${ CHANGED }'));` ) ], [ 'a path', '../wp-config.php' ] ] ) {
		await page.goto( `${ TAB }&view=unknown` );
		const file = rowOf( page, 'es-e2e.php' ).locator( 'input[name="file_ids[]"]' );
		await file.evaluate( ( node, id ) => {
			node.value = id;
		}, value );
		await file.check();
		await press( page, 'Delete the selected files' );
		check( e, `${ label } in the form is refused`, ( await notices( page ) ).includes( '1 entry was skipped: it is not on the list of the last scan' ) && onDisk( CHANGED ) === '[true]', await notices( page ) );
	}
}

// 4. A site that forbids changes to its files offers neither the deletion nor the re-install, and refuses a form that was open.
async function locked( { e, page } ) {
	await page.goto( `${ TAB }&view=unknown` );
	await rowOf( page, 'es-e2e.php' ).locator( 'input[name="file_ids[]"]' ).check();
	await lock( page, true );
	await press( page, 'Delete the selected files' );
	check( e, 'locked site: a deletion is refused', ( await notices( page ) ).includes( 'Nothing was deleted: this site does not allow changes to its files' ) && onDisk( 'es-e2e.php' ) === '[true]', await notices( page ) );
	const text = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'locked site: the page says what to do instead', text.includes( 'Delete them over SFTP or SSH' ) && text.includes( 'wp core download --force --skip-content' ), text.slice( 0, 1500 ) );
	check( e, 'locked site: there is no box and no button for it', await page.locator( '.wp-list-table input' ).count() === 0 && await page.locator( 'input[value^="Re-install"], input[value="Delete the selected files"]' ).count() === 0 );
	await lock( page, false );
}

// 5. A check that stopped on time goes on where it was.
async function continued( { e, page } ) {
	php( `
		$scan = get_site_option('es_optimizer_core_scan');
		$scan['pending'] = [['wp-admin', 'zz']];
		update_site_option('es_optimizer_core_scan', $scan);
		file_put_contents(ABSPATH . 'wp-admin/zz-es-e2e.php', '<?php echo 1;');
		echo wp_json_encode(true);
	` );
	await page.goto( TAB );
	check( e, 'an unfinished check says so', ( await page.locator( '.es-optimizer-scan' ).first().innerText() ).includes( 'Not finished yet' ) );
	await press( page, 'Continue the check' );
	await page.goto( `${ TAB }&view=unknown` );
	check( e, 'it goes on to the end', ( await listed( page ) ).includes( 'wp-admin/zz-es-e2e.php' ), await listed( page ) );
	await select( page, 'zz-es-e2e.php' );
	check( e, 'the late file is deleted', ( await confirm( page ) ).includes( '1 file was deleted permanently.' ) && onDisk( 'wp-admin/zz-es-e2e.php' ) === '[false]' );
	await page.goto( TAB );
	await press( page, 'Check again from the start' );
}

// 6. Site Health shows the result.
async function siteHealth( { e, page } ) {
	await page.goto( `${ BASE }/wp-admin/site-health.php` );
	const title = page.locator( '.site-health-issues-wrapper button', { hasText: 'Some WordPress files are not as they should be' } );
	await title.waitFor( { timeout: 60000 } );
	await title.click();
	const text = await page.locator( '.health-check-accordion-panel:visible' ).first().innerText();
	check( e, 'Site Health shows the result, with a link to the page', text.includes( 'Changed files: 1.' ) && await page.locator( '.health-check-accordion-panel:visible a[href*="tab=corefiles"]' ).count() === 1, text );
}

// 7. WordPress's own button installs the same version again. It repairs the files, and the old result goes.
async function repair( { e, page } ) {
	await page.goto( TAB );
	const version = php( 'echo wp_json_encode(wp_get_wp_version());' );
	const button = page.locator( `input[type="submit"][value="Re-install version ${ version }"]` );
	check( e, 'the button to install the same version again is there', await button.count() === 1 && await page.locator( 'h2', { hasText: 'Repair WordPress' } ).count() === 1 );
	const before = php( "echo wp_json_encode([md5_file(WP_CONTENT_DIR . '/plugins/enginescript-site-optimizer/uninstall.php'), md5_file(ABSPATH . 'wp-config.php')]);" );
	// WordPress prints its progress, then its page sends the browser to its About screen.
	await Promise.all( [ page.waitForURL( /about[.]php[?]updated/, { timeout: 240000 } ), button.click() ] );
	check( e, 'WordPress reports that it was installed', ( await page.locator( '#wpbody-content' ).innerText() ).includes( String( version ) ) );
	check( e, 'the changed file is the official one again, and the lost ones are back', onDisk( LOST, OPTIONAL ) === '[true,true]' && php( `echo wp_json_encode(str_contains(file_get_contents(ABSPATH . '${ CHANGED }'), 'es-e2e'));` ) === false );
	check( e, 'what an earlier version left behind is gone, and other files stay', onDisk( OLD, 'es-e2e.php', 'wp-admin/es-e2e/notes.txt' ) === '[false,true,true]', onDisk( OLD, 'es-e2e.php', 'wp-admin/es-e2e/notes.txt' ) );
	check( e, 'plugins and the settings file are not touched', JSON.stringify( before ) === JSON.stringify( php( "echo wp_json_encode([md5_file(WP_CONTENT_DIR . '/plugins/enginescript-site-optimizer/uninstall.php'), md5_file(ABSPATH . 'wp-config.php')]);" ) ) );

	await page.goto( TAB );
	check( e, 'the old result is gone', ( await page.locator( '.es-optimizer-scan' ).innerText() ).includes( 'have not been checked yet' ) );
	await press( page, 'Check the WordPress files' );
	const text = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'a new check finds no changed and no missing file', text.includes( 'Changed (0)' ) && text.includes( 'Missing (0)' ), text.slice( -1500 ) );
	check( e, 'and the button is gone', await page.locator( 'input[value^="Re-install"]' ).count() === 0 && ! text.includes( 'Repair WordPress' ) );
}

const STEPS = [ firstCheck, rows, deletion, locked, continued, siteHealth, repair ];

async function run( e, launcher ) {
	reset();
	const planted = plant();
	check( e, 'the site is prepared', planted === true, planted );
	await browse( 'corefiles', e, launcher, STEPS );

	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'corefiles',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
