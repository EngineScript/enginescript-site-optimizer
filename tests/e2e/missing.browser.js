/*
 * Browser test of the Missing Files page on a disposable WordPress site, in Chromium, Firefox, and WebKit.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, literal, submitForm, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const SETTINGS = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings`;
const TAB = `${ SETTINGS }&tab=missing`;
const HOSTILE = '<img src=x onerror=alert(1)>';

// What is uploaded, and which of its files are deleted afterwards, as the end of their names.
const ENTRIES = [
	{ key: 'photo', width: 3000, height: 2000, title: `ES E2E photo ${ HOSTILE }`, attached: true, lost: [ '-scaled', '-300x200' ] },
	{ key: 'gone', width: 1400, height: 1050, lost: [ '', '-150x150', '-300x225', '-768x576', '-1024x768' ] },
	{ key: 'twin', same: 'gone' },
	{ key: 'versions', width: 1400, height: 1050, lost: [ '-150x150', '-300x225' ] },
	{ key: 'theme', width: 1400, height: 1050, former: '-999x749' },
	{ key: 'trash', width: 400, height: 300, lost: [ '' ], status: 'trash' },
	{ key: 'fine', width: 400, height: 300, lost: [] },
	{ key: 'good', width: 400, height: 300, lost: [] },
	{ key: 'sound', width: 400, height: 300, lost: [] },
];

/** Remove the entries, their files, the page that one belongs to, and the last result. */
function reset() {
	php( `
		global $wpdb;
		foreach ($wpdb->get_col("SELECT ID FROM $wpdb->posts WHERE post_title LIKE 'ES E2E %'") as $id) {
			'attachment' === get_post_type((int) $id) ? wp_delete_attachment((int) $id, true) : wp_delete_post((int) $id, true);
		}
		foreach (glob(wp_upload_dir()['path'] . '/es-e2e-*') as $file) { unlink($file); }
		delete_option('es_optimizer_missing_scan');
		echo wp_json_encode(true);
	` );
}

/**
 * Upload the entries, and delete some of their files. One more is a document without its file, and one is on another server.
 *
 * @return {unknown} IDs by key, with the one of the page, or an error.
 */
function plant() {
	return php( `
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$dir = wp_upload_dir()['path'] . '/';
		$ids = ['page' => wp_insert_post(['post_title' => 'ES E2E page with a photo', 'post_type' => 'page', 'post_status' => 'publish'])];
		foreach (${ literal( ENTRIES ) } as $entry) {
			$path = $dir . 'es-e2e-' . ($entry['same'] ?? $entry['key']) . '.jpg';
			if (isset($entry['width'])) { imagejpeg(imagecreatetruecolor($entry['width'], $entry['height']), $path, 50); }
			$id = wp_insert_attachment(wp_slash(['post_title' => $entry['title'] ?? 'ES E2E ' . $entry['key'], 'post_mime_type' => 'image/jpeg', 'post_status' => $entry['status'] ?? 'inherit']), $path, empty($entry['attached']) ? 0 : $ids['page']);
			wp_update_attachment_metadata($id, isset($entry['same']) ? wp_get_attachment_metadata($ids[$entry['same']]) : wp_generate_attachment_metadata($id, $path));
			if (isset($entry['former'])) {
				$meta = wp_get_attachment_metadata($id);
				$meta['sizes']['es-e2e-former'] = ['file' => 'es-e2e-' . $entry['key'] . $entry['former'] . '.jpg', 'width' => 999, 'height' => 749, 'mime-type' => 'image/jpeg'];
				wp_update_attachment_metadata($id, $meta);
			}
			$ids[$entry['key']] = $id;
		}
		foreach (${ literal( ENTRIES ) } as $entry) {
			foreach ($entry['lost'] ?? [] as $end) { unlink($dir . 'es-e2e-' . $entry['key'] . $end . '.jpg'); }
		}
		$ids['document'] = wp_insert_attachment(['post_title' => 'ES E2E document', 'post_mime_type' => 'application/pdf'], $dir . 'es-e2e-document.pdf');
		$ids['storage']  = wp_insert_attachment(['post_title' => 'ES E2E storage', 'post_mime_type' => 'image/jpeg', 'guid' => 'https://storage.example/photo.jpg']);
		echo wp_json_encode($ids);
	` );
}

/**
 * Get a value that changes when an entry of the Media Library or a file in the uploads folder changes.
 *
 * @return {string} Checksum.
 */
function libraryState() {
	return String( php( "global $wpdb; $files = []; foreach (glob(wp_upload_dir()['path'] . '/*') as $file) { $files[$file] = is_file($file) ? md5_file($file) : ''; } echo wp_json_encode(md5(serialize([$files, $wpdb->get_results(\"SELECT * FROM $wpdb->posts ORDER BY ID\"), $wpdb->get_results(\"SELECT * FROM $wpdb->postmeta ORDER BY meta_id\")])));" ) );
}

/**
 * Press a button of the page, and read the notice that follows.
 *
 * @param {import('@playwright/test').Page} page  Page.
 * @param {string}                          label Text of the button.
 * @return {Promise<string>} Text of the notices.
 */
async function press( page, label ) {
	await submitForm( page, page.locator( `input[type="submit"][value="${ label }"]` ) );
	return ( await page.locator( '.wrap .notice' ).allInnerTexts() ).join( ' | ' );
}

/**
 * Open one of the two lists, and read the keys of its entries.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string}                          view Key of the list.
 * @return {Promise<string>} Keys in the order of the list.
 */
async function listed( page, view ) {
	await page.goto( `${ TAB }&view=${ view }` );
	return ( await page.locator( 'td.column-file strong' ).allTextContents() ).map( ( title ) => title.replace( /^ES E2E (\w+).*$/, '$1' ) ).join( ' ' );
}

/**
 * Read the cells of an entry.
 *
 * @param {import('@playwright/test').Page} page Page with the list.
 * @param {string}                          key  Key of the entry.
 * @return {Promise<string[]>} Texts of the cells after the first one.
 */
async function cellsOf( page, key ) {
	return page.locator( `tr:has(td.column-file strong:text-matches("^ES E2E ${ key }")) td[data-colname]` ).allInnerTexts();
}

// 1. The page, its help, and the first check, which lists what is missing and changes nothing.
async function firstCheck( { e, page } ) {
	await page.goto( TAB );
	const help = await tabHelp( page, e );
	check( e, 'the help says that nothing is changed', help.includes( 'It only reports, and never changes an entry or a file.' ), help );
	check( e, 'before a check there is no list', await page.locator( '.wp-list-table' ).count() === 0 );
	await axe( page, e, 'page before a check' );

	const before = libraryState();
	const notice = await press( page, 'Look for missing files' );
	check( e, 'the check reports', notice === 'The check is finished.', notice );
	check( e, 'the check changes no entry and no file', libraryState() === before );
	const said = await page.locator( '.es-optimizer-scan' ).innerText();
	check( e, 'the page counts what is missing, and the same file once', said.includes( '3 files of the Media Library are missing. 2 files are there, but not all of their smaller versions.' ), said );
	check( e, 'and the entry on another server apart', said.includes( '1 entry has no file on this server, but an address on another one' ), said );
	const lists = [ await listed( page, 'files' ), await listed( page, 'sizes' ) ];
	check( e, 'the lists have these entries, and no others', lists.join( ' | ' ) === 'photo gone document | versions theme', lists );
}

// 2. What the rows say, and where their links lead.
async function rows( { e, page, state } ) {
	await page.goto( TAB );
	check( e, 'the list of missing files opens first', await page.locator( 'nav[aria-label="Lists of entries"] a.current' ).innerText() === 'File is missing (3)' );
	const folder = String( php( "echo wp_json_encode(substr(wp_get_upload_dir()['path'], strlen(ABSPATH)) . '/');" ) );
	const photo = await cellsOf( page, 'photo' );
	const today = String( php( "echo wp_json_encode(substr(current_time('mysql'), 0, 8));" ) );
	check( e, 'a row says where the file belongs', photo[ 0 ] === `${ folder }es-e2e-photo-scaled.jpg` && ( await page.request.get( `${ BASE }/${ photo[ 0 ] }` ) ).status() === 404, photo );
	check( e, 'and what is missing and what is left', photo[ 1 ].startsWith( 'The file itself. The original upload is still there: es-e2e-photo.jpg. ' ) && photo[ 1 ].endsWith( ' smaller versions are still there.' ), photo );
	check( e, 'and when it was uploaded', photo[ 2 ].startsWith( today ), photo );
	check( e, 'a document says the same', ( await cellsOf( page, 'document' ) ).slice( 0, 2 ).join( ' | ' ) === `${ folder }es-e2e-document.pdf | The file itself.` );
	check( e, 'markup in a title is not run', await page.locator( '.wrap img[src="x"]' ).count() === 0 );
	check( e, 'there is no link to a file that is missing', await page.locator( 'td.column-file a', { hasText: 'View the file' } ).count() === 0 );
	const parent = page.locator( 'td.column-attached a' );
	check( e, 'a link opens the page it was uploaded to', await parent.innerText() === 'ES E2E page with a photo' && new URL( await parent.getAttribute( 'href' ) ).searchParams.get( 'post' ) === String( state.ids.page ) );
	const edit = await page.locator( 'td.column-file a', { hasText: 'Edit' } ).first().getAttribute( 'href' );
	check( e, 'another one the entry in the Media Library', new URL( edit ).searchParams.get( 'post' ) === String( state.ids.photo ) && ( await page.request.get( edit ) ).status() === 200, edit );
	await axe( page, e, 'the list of missing files' );
	await narrowList( page, e, 'the list of missing files' );

	await page.locator( 'nav[aria-label="Lists of entries"] a', { hasText: 'Smaller versions are missing (2)' } ).click();
	await page.locator( 'nav[aria-label="Lists of entries"] a.current', { hasText: 'Smaller versions' } ).waitFor();
	const versions = await cellsOf( page, 'versions' );
	check( e, 'the other list names the missing sizes', /^2 of \d+ smaller versions: (?:150x150, 300x225|300x225, 150x150)$/.test( versions[ 1 ] ), versions );
	check( e, 'also one that the theme no longer has', /^1 of \d+ smaller versions: 999x749$/.test( ( await cellsOf( page, 'theme' ) )[ 1 ] ), await cellsOf( page, 'theme' ) );
	const file = await page.request.get( await page.locator( 'td.column-file a', { hasText: 'View the file' } ).first().getAttribute( 'href' ) );
	check( e, 'its files can be viewed', file.status() === 200 && file.headers()[ 'content-type' ] === 'image/jpeg', file.url() );
	await axe( page, e, 'the list of missing versions' );

	await page.goto( SETTINGS );
	const overview = await page.locator( '.es-optimizer-overview li', { hasText: 'Missing Files' } ).innerText();
	check( e, 'the Overview has the result', overview.includes( '3 files of the Media Library are missing. 2 files are there, but not all of their smaller versions.' ), overview );
}

// 3. A check that stopped on time goes on where it was, and comes to the same result.
async function continued( { e, page } ) {
	php( 'es_optimizer_load_admin_files(); echo wp_json_encode(es_optimizer_missing_scan(false, 0.0));' );
	await page.goto( TAB );
	const said = await page.locator( '.es-optimizer-scan' ).innerText();
	check( e, 'an unfinished check says so', said.includes( 'Not finished yet' ) && said.includes( 'Media Library entries read so far: 1.' ), said );
	await axe( page, e, 'page with an unfinished check' );
	const notice = await press( page, 'Continue the check' );
	const lists = [ await listed( page, 'files' ), await listed( page, 'sizes' ) ];
	check( e, 'it goes on to the end, with the same result', notice === 'The check is finished.' && lists.join( ' | ' ) === 'photo gone document | versions theme', [ notice, lists ] );
}

// 4. The command that the page names makes the missing versions again, also for a size that the theme no longer has.
async function regenerated( { e, page, state } ) {
	const command = /"wp (media regenerate [^"]+)"/.exec( await page.locator( '.wrap' ).innerText() )?.[ 1 ] ?? '';
	check( e, 'the page names a command', command === 'media regenerate --only-missing', command );
	const answer = wp( ...command.split( ' ' ), String( state.ids.versions ), String( state.ids.theme ) );
	const left = await listed( page, 'sizes' );
	check( e, 'after it the entries are no longer listed', left === '' && ( await page.locator( '.wrap' ).innerText() ).includes( '2 entries of this page of the list were deleted or put right since the check, so they are not shown.' ), [ answer, left ] );
	await press( page, 'Check again from the start' );
	const links = await page.locator( 'nav[aria-label="Lists of entries"] a' ).allInnerTexts();
	check( e, 'the next check finds no missing version', links.join( ' | ' ) === 'File is missing (3) | Smaller versions are missing (0)', links );
}

// 5. Files that were put back and entries that were deleted leave the list at once.
async function dealtWith( { e, page, state } ) {
	php( `
		$dir = wp_upload_dir()['path'] . '/es-e2e-';
		foreach (['', '-150x150', '-300x225', '-768x576', '-1024x768'] as $end) { copy($dir . 'versions' . $end . '.jpg', $dir . 'gone' . $end . '.jpg'); }
		wp_delete_attachment(${ Number( state.ids.document ) }, true);
		echo wp_json_encode(true);
	` );
	const left = await listed( page, 'files' );
	check( e, 'the other entry is still listed', left === 'photo', left );
	await press( page, 'Check again from the start' );
	const said = await page.locator( '.wrap' ).innerText();
	check( e, 'the next check counts it alone', said.includes( '1 file of the Media Library is missing.' ) && ! said.includes( 'since the check' ), said );
	check( e, 'there is no warning about the folder', ! said.includes( 'At least half of the files are missing.' ) );
}

// 6. When most files are missing, the page says that the folder is the problem, and that the entries must stay.
async function folderLost( { e, page } ) {
	php( "foreach (glob(wp_upload_dir()['path'] . '/es-e2e-*') as $file) { unlink($file); } echo wp_json_encode(true);" );
	await page.goto( TAB );
	await press( page, 'Check again from the start' );
	const warning = await page.locator( '.wrap .notice-warning' ).innerText();
	check( e, 'a warning names the folder as the problem', warning.startsWith( 'At least half of the files are missing.' ) && warning.includes( 'do not delete these entries' ), warning );
	await axe( page, e, 'page with the warning' );
}

const STEPS = [ firstCheck, rows, continued, regenerated, dealtWith, folderLost ];

async function run( e, launcher ) {
	reset();
	const ids = plant();
	check( e, 'the site is prepared', Object.keys( ids ).length === ENTRIES.length + 3, ids );
	await browse( 'missing', e, launcher, STEPS, { ids } );

	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'missing',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
