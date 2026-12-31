/*
 * Browser test of the Uploads Scan page on a disposable WordPress site, in Chromium, Firefox, and WebKit.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, php, submitForm, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=uploads`;
const CODE = "<?php\necho 'es-e2e sample';\n";
const HOSTILE = '"><img src=x onerror=alert(1)>.php';
const MARKUP = '</pre><script>alert(1)</script>';

// Every sample is harmless: its code prints one line at most. The list is where each one belongs; '' is none.
const SAMPLES = [
	{ list: 'server', name: 'shell.php', text: CODE },
	{ list: 'server', name: 'deep/er/other.phtml', text: CODE },
	{ list: 'server', name: 'third.php', text: CODE },
	{ list: 'server', name: HOSTILE, text: CODE },
	{ list: 'hidden', name: 'image.jpg', text: [ 'x'.repeat( 1000 ), CODE, MARKUP ].join( '' ) },
	{ list: 'hidden', name: 'photo.php.jpg', text: 'x' },
	{ list: 'rules', name: 'deep/.htaccess', text: 'AddType application/x-httpd-php .jpg\n' },
	{ list: 'visitors', name: 'uploaded.svg', text: '<svg xmlns="http://www.w3.org/2000/svg" onload="x()"/>' },
	{ list: 'visitors', name: 'page.html', text: '<p>Sample</p>' },
	{ list: 'private', name: 'dump.sql', text: 'SELECT 1' },
	{ list: '', name: 'index.php', text: '<?php\n// Silence is golden.\n' },
	{ list: '', name: '.htaccess', text: 'Deny from all\n' },
	{ list: '', name: 'clean.txt', text: 'Sample' },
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

/** Remove the samples and the result of the last scan. */
function reset() {
	php( `
		$clear = static function (string $dir) use (&$clear): void {
			foreach (array_diff(scandir($dir), ['.', '..']) as $name) { is_dir("$dir/$name") && !is_link("$dir/$name") ? $clear("$dir/$name") : unlink("$dir/$name"); }
			rmdir($dir);
		};
		foreach (get_posts(['post_type' => 'attachment', 'title' => 'es-e2e', 'post_status' => 'any', 'fields' => 'ids']) as $id) { wp_delete_post($id, true); }
		$dir = wp_get_upload_dir()['basedir'] . '/es-e2e';
		if (is_dir($dir)) { $clear($dir); }
		delete_transient('es_optimizer_uploads_scan');
		echo wp_json_encode(true);
	` );
}

/**
 * Write the samples. One has an old date that its writer chose, one is in the Media Library, and one is a link.
 *
 * @return {unknown} True, or an error.
 */
function plant() {
	return php( `
		$dir = wp_get_upload_dir()['basedir'] . '/es-e2e';
		wp_mkdir_p("$dir/deep/er");
		foreach (${ literal( SAMPLES ) } as $sample) { file_put_contents($dir . '/' . $sample['name'], $sample['text']); }
		touch("$dir/shell.php", strtotime('2020-02-03 12:00:00 UTC'));
		symlink("$dir/clean.txt", "$dir/link.txt");
		wp_insert_attachment(['post_title' => 'es-e2e', 'post_mime_type' => 'image/svg+xml', 'post_author' => 1, 'post_date' => '2026-05-01 10:20:30'], "$dir/uploaded.svg");
		echo wp_json_encode(true);
	` );
}

/**
 * Read which samples are on the disk.
 *
 * @param {...string} names Names of samples.
 * @return {boolean[]} For each name, whether it is there.
 */
function onDisk( ...names ) {
	return php( `
		$dir = wp_get_upload_dir()['basedir'] . '/es-e2e/';
		echo wp_json_encode(array_map(static fn (string $name): bool => is_link($dir . $name) || file_exists($dir . $name), ${ literal( names ) }));
	` );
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
 * Read the samples listed on the page. The site has other files in its uploads folder.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<string[]>} Folders and names, sorted.
 */
async function listed( page ) {
	const files = await page.locator( 'td.column-file' ).evaluateAll( ( cells ) => cells.map( ( cell ) => cell.querySelector( 'code' ).textContent + cell.querySelector( 'strong' ).textContent ) );
	return files.filter( ( file ) => file.startsWith( '/es-e2e/' ) ).map( ( file ) => file.slice( '/es-e2e/'.length ) ).sort();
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
 * Select files on a list, and open the confirmation.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {string}                          list  List with the files.
 * @param {...string}                       names File names.
 */
async function select( page, list, ...names ) {
	await page.goto( `${ TAB }&view=${ list }` );
	for ( const name of names ) {
		await rowOf( page, name ).locator( 'input[name="file_ids[]"]' ).check();
	}
	await press( page, 'Delete the selected files' );
}

/**
 * Count the boxes that are ticked.
 *
 * @param {import('@playwright/test').Locator} boxes Checkboxes.
 * @return {Promise<number>} How many of them are.
 */
function countChecked( boxes ) {
	return boxes.evaluateAll( ( nodes ) => nodes.filter( ( node ) => node.checked ).length );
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

// 1. The page, its help, and the first scan, which puts each sample on its own list.
async function scan( { e, page } ) {
	await page.goto( TAB );
	const help = await tabHelp( page, e );
	check( e, 'the help says that a listed file is not proven to be harmful', help.includes( 'A listed file is not proven to be harmful' ) );
	check( e, 'before a scan there is no list', await page.locator( '.wp-list-table' ).count() === 0 );
	await press( page, 'Scan the uploads folder' );
	check( e, 'the scan reports', ( await notices( page ) ).includes( 'The uploads folder was scanned.' ), await notices( page ) );

	for ( const list of [ 'server', 'hidden', 'rules', 'visitors', 'private' ] ) {
		await page.goto( `${ TAB }&view=${ list }` );
		const names = SAMPLES.filter( ( sample ) => sample.list === list ).map( ( sample ) => sample.name );
		const expected = ( list === 'hidden' ? [ ...names, 'link.txt' ] : names ).sort();
		const found = await listed( page );
		check( e, `${ list }: the list has its samples and no others`, JSON.stringify( found ) === JSON.stringify( expected ), { found, expected } );
		await axe( page, e, `the list "${ list }"` );
	}
	check( e, 'a file with markup in its name is shown as text', await page.locator( '.wrap img' ).count() === 0 );
}

// 2. What a row says about a file, and its search link.
async function rows( { e, page } ) {
	await page.goto( TAB );
	const row = rowOf( page, 'shell.php' );
	const today = php( "echo wp_json_encode(wp_date('Y-m-d'));" );
	const modified = await row.locator( 'td.column-modified' ).innerText();
	const changed = await row.locator( 'td.column-changed' ).innerText();
	check( e, 'an old date that the writer chose does not hide when the file came', modified.startsWith( '2020-02-03' ) && changed.startsWith( today ), { modified, changed, today } );

	const link = row.locator( 'a', { hasText: 'Search on Google' } );
	const address = new URL( await link.getAttribute( 'href' ) );
	check( e, 'the search link asks Google for the file name', address.origin === 'https://www.google.com' && address.searchParams.get( 'q' ) === '"shell.php"', address.href );
	check( e, 'the search opens in a new tab, which learns nothing about this one', await link.getAttribute( 'target' ) === '_blank' && await link.getAttribute( 'rel' ) === 'noopener noreferrer' );
	await narrowList( page, e, 'file list' );

	await page.goto( `${ TAB }&view=visitors` );
	const uploaded = await rowOf( page, 'uploaded.svg' ).locator( 'td.column-uploaded' ).innerText();
	check( e, 'a file in the Media Library shows when and by whom it was uploaded', uploaded === '2026-05-01 10:20 by admin', uploaded );
	check( e, 'any other file shows a dash', await rowOf( page, 'page.html' ).locator( 'td.column-uploaded' ).innerText() === '–' );
}

// 3. The contents of a file are shown as text, from shortly before the code, and the file can be deleted from there.
async function preview( { e, page } ) {
	await page.goto( `${ TAB }&view=hidden` );
	await rowOf( page, 'image.jpg' ).locator( 'a', { hasText: 'View contents' } ).click();
	await page.locator( 'h2', { hasText: 'Contents of image.jpg' } ).waitFor();
	const text = await page.locator( '.es-optimizer-preview' ).innerText();
	check( e, 'the preview shows the code, and markup as text', text.includes( "echo 'es-e2e sample';" ) && text.includes( '</pre><script>alert(1)</script>' ), text.slice( -200 ) );
	await axe( page, e, 'preview' );
	await page.setViewportSize( { width: 320, height: 800 } );
	const overflow = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
	check( e, 'preview: a phone does not scroll sideways', overflow <= 0, overflow );
	await page.setViewportSize( { width: 1280, height: 720 } );

	await page.locator( 'a', { hasText: 'Back to the list' } ).click();
	await rowOf( page, 'link.txt' ).locator( 'a', { hasText: 'View contents' } ).click();
	await page.locator( 'h2', { hasText: 'Contents of link.txt' } ).waitFor();
	const link = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'the way back leads to the same list, and a link shows where it leads instead of the contents', link.includes( '/es-e2e/clean.txt' ) && await page.locator( '.es-optimizer-preview' ).count() === 0, link.slice( -300 ) );

	await press( page, 'Delete this file' );
	const question = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'the preview\'s delete button asks first, about that file alone', question.includes( 'Delete 1 file permanently?' ) && ( await listed( page ) ).join( '|' ) === 'link.txt' && onDisk( 'link.txt' ).every( Boolean ), question.slice( 0, 400 ) );
}

// 4. The box in the heading selects every file, and the keyboard one; without any, nothing happens.
async function selection( { e, page } ) {
	await page.goto( TAB );
	const boxes = page.locator( 'input[name="file_ids[]"]' );
	await page.locator( '#es-optimizer-uploads-select-all' ).check();
	check( e, 'the box in the heading selects every file', await countChecked( boxes ) === await boxes.count() && await boxes.count() >= 4, await countChecked( boxes ) );
	await page.locator( '#es-optimizer-uploads-select-all' ).uncheck();
	check( e, 'and clears them again', await countChecked( boxes ) === 0 );
	await boxes.first().focus();
	await page.keyboard.press( 'Space' );
	check( e, 'keyboard: Space selects a file', await countChecked( boxes ) === 1 );
	await page.keyboard.press( 'Space' );
	await press( page, 'Delete the selected files' );
	check( e, 'without a selection nothing is deleted', ( await notices( page ) ).includes( 'Nothing was selected, so nothing was deleted.' ), await notices( page ) );
	check( e, 'the message leaves the address', ! page.url().includes( 'es_notice' ), page.url() );
	await page.reload();
	check( e, 'so loading the page again does not repeat it', ! ( await notices( page ) ).includes( 'Nothing was selected' ), await notices( page ) );
}

// 5. Deleting asks first, warns that it is permanent, and needs the box.
async function deletion( { e, page } ) {
	await select( page, 'server', 'shell.php', 'other.phtml', HOSTILE );
	const text = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'the confirmation says that it cannot be undone', text.includes( 'Delete 3 files permanently?' ) && text.includes( 'This cannot be undone.' ), text.slice( 0, 400 ) );
	check( e, 'it lists the selected files alone', ( await listed( page ) ).join( '|' ) === [ HOSTILE, 'deep/er/other.phtml', 'shell.php' ].sort().join( '|' ), await listed( page ) );
	await axe( page, e, 'confirmation' );
	await narrowList( page, e, 'confirmation' );

	const box = page.locator( '#es-optimizer-confirm-delete' );
	await page.locator( 'input[type="submit"][value="Delete the files permanently"]' ).click();
	check( e, 'the browser asks for the box', await box.evaluate( ( node ) => node.matches( ':invalid' ) ) );
	// Ticking the box closes Firefox's message about it, which would take the next click.
	await box.check();
	await box.evaluate( ( node ) => node.removeAttribute( 'required' ) );
	await box.uncheck();
	await press( page, 'Delete the files permanently' );
	check( e, 'the server asks for it too', ( await notices( page ) ).includes( 'Nothing was deleted. Tick the box first.' ) && onDisk( 'shell.php', HOSTILE ).every( Boolean ), await notices( page ) );

	const result = await confirm( page );
	check( e, 'the notice counts the files', result.includes( '3 files were deleted permanently.' ), result );
	check( e, 'they are gone, and the others are not', JSON.stringify( onDisk( 'shell.php', 'deep/er/other.phtml', HOSTILE, 'third.php', 'index.php' ) ) === '[false,false,false,true,true]' );
	check( e, 'the list is up to date without a new scan', ( await listed( page ) ).join( '|' ) === 'third.php', await listed( page ) );

	await select( page, 'visitors', 'uploaded.svg' );
	check( e, 'the confirmation says when a file is in the Media Library', ( await page.locator( '#wpbody-content .wrap' ).innerText() ).includes( 'Deleting it here leaves its entry there without a file' ) );
	await page.locator( 'a.button', { hasText: 'Cancel' } ).click();
	await page.locator( 'a[aria-current="page"]', { hasText: 'Risky for visitors' } ).waitFor();
	check( e, 'Cancel leads back to the list, and deletes nothing', onDisk( 'uploaded.svg' ).every( Boolean ) );
}

// 6. Only what the scan listed can be deleted, and only while it is unchanged. A link goes; the file it leads to stays.
async function refusals( { e, page } ) {
	await select( page, 'server', 'third.php' );
	php( "file_put_contents(wp_get_upload_dir()['basedir'] . '/es-e2e/third.php', 'changed'); echo wp_json_encode(true);" );
	const changed = await confirm( page );
	check( e, 'a file that has changed since the scan stays', changed.includes( '1 file was not deleted: it is gone or has changed since the scan.' ) && onDisk( 'third.php' ).every( Boolean ), changed );

	await page.goto( `${ TAB }&view=private` );
	const box = rowOf( page, 'dump.sql' ).locator( 'input[name="file_ids[]"]' );
	await box.evaluate( ( node ) => {
		node.value = '../../../wp-config.php';
	} );
	await box.check();
	await press( page, 'Delete the selected files' );
	check( e, 'a path in the form names no file', ( await notices( page ) ).includes( '1 entry was skipped: it is not on the list of the last scan' ), await notices( page ) );

	await select( page, 'hidden', 'link.txt' );
	const link = await confirm( page );
	check( e, 'a link is deleted without the file it leads to', link.includes( '1 file was deleted permanently.' ) && JSON.stringify( onDisk( 'link.txt', 'clean.txt' ) ) === '[false,true]', link );
}

// 7. A scan that stopped on time goes on where it was.
async function continued( { e, page } ) {
	php( `
		$scan = get_transient('es_optimizer_uploads_scan');
		$scan['pending'] = [['es-e2e', 'page.html']];
		set_transient('es_optimizer_uploads_scan', $scan, 600);
		file_put_contents(wp_get_upload_dir()['basedir'] . '/es-e2e/zz-late.php', '<?php echo 1;');
		echo wp_json_encode(true);
	` );
	await page.goto( TAB );
	check( e, 'an unfinished scan says so', ( await page.locator( '.es-optimizer-scan' ).innerText() ).includes( 'Not finished yet' ) );
	await press( page, 'Continue the scan' );
	check( e, 'it goes on to the end', ( await notices( page ) ).includes( 'The uploads folder was scanned.' ) && ( await listed( page ) ).includes( 'zz-late.php' ), await listed( page ) );
}

const STEPS = [ scan, rows, preview, selection, deletion, refusals, continued ];

async function run( e, launcher ) {
	reset();
	const planted = plant();
	check( e, 'the samples are in the uploads folder', planted === true, planted );
	await browse( 'uploads', e, launcher, STEPS );

	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'uploads',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
