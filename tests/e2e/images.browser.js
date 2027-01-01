/*
 * Browser test of the Large Images page on a disposable WordPress site, in Chromium, Firefox, and WebKit.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, php, literal, submitForm, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const SETTINGS = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings`;
const TAB = `${ SETTINGS }&tab=images`;
const HOSTILE = '<img src=x onerror=alert(1)>';

// What is uploaded: the file, its size in pixels, and its quality. An old upload has no smaller version for the pages.
const IMAGES = [
	{ key: 'graphic', file: 'es-e2e-graphic.png', width: 1400, height: 1050 },
	{ key: 'phone', file: 'es-e2e-phone.jpg', width: 4000, height: 3000, quality: 95, title: `ES E2E phone ${ HOSTILE }`, attached: true },
	{ key: 'old', file: 'es-e2e-old.jpg', width: 3000, height: 2250, quality: 30, old: true },
	{ key: 'animation', file: 'es-e2e-animation.gif', width: 600, height: 450 },
	{ key: 'fine', file: 'es-e2e-fine.jpg', width: 800, height: 600, quality: 40 },
	{ key: 'copied', file: 'es-e2e-copied.jpg', width: 1400, height: 1050, quality: 100, copy: true },
	{ key: 'gone', file: 'es-e2e-gone.jpg', width: 400, height: 300, quality: 40, gone: true },
];
const LISTED = [ 'animation', 'graphic', 'old', 'phone' ];

/** Remove the images, the page that one belongs to, and the last result. */
function reset() {
	php( `
		global $wpdb;
		foreach ($wpdb->get_col("SELECT ID FROM $wpdb->posts WHERE post_title LIKE 'ES E2E %'") as $id) {
			'attachment' === get_post_type((int) $id) ? wp_delete_attachment((int) $id, true) : wp_delete_post((int) $id, true);
		}
		foreach (glob(wp_upload_dir()['path'] . '/es-e2e-*') as $file) { unlink($file); }
		delete_option('es_optimizer_images_scan');
		echo wp_json_encode(true);
	` );
}

/**
 * Upload the images. Each one holds noise, which compresses as badly as a photo with many details.
 *
 * @return {unknown} IDs by key, with the one of the page, or an error.
 */
function plant() {
	return php( `
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$noise = imagecreatefromstring('BM' . pack('VVVVVVvvVVVVVV', 54 + 480000, 0, 54, 40, 400, 400, 1, 24, 0, 480000, 0, 0, 0, 0) . random_bytes(480000));
		$ids   = ['page' => wp_insert_post(['post_title' => 'ES E2E page with a photo', 'post_type' => 'page', 'post_status' => 'publish'])];
		foreach (${ literal( IMAGES ) } as $image) {
			$picture = imagescale($noise, $image['width'], $image['height']);
			$path    = wp_upload_dir()['path'] . '/' . $image['file'];
			match (pathinfo($path, PATHINFO_EXTENSION)) { 'png' => imagepng($picture, $path), 'gif' => imagegif($picture, $path), default => imagejpeg($picture, $path, $image['quality']) };
			$id = wp_insert_attachment(wp_slash(['post_title' => $image['title'] ?? 'ES E2E ' . $image['key'], 'post_mime_type' => wp_check_filetype($path)['type']]), $path, empty($image['attached']) ? 0 : $ids['page']);
			$no = static fn (): bool => false;
			if (!empty($image['old'])) { add_filter('big_image_size_threshold', $no); }
			wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $path));
			remove_filter('big_image_size_threshold', $no);
			if (!empty($image['copy'])) { file_put_contents($path . '.webp', 'es-e2e'); }
			if (!empty($image['gone'])) { unlink($path); $meta = wp_get_attachment_metadata($id); unset($meta['filesize']); wp_update_attachment_metadata($id, $meta); }
			$ids[$image['key']] = $id;
		}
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
 * Find the row of an image.
 *
 * @param {import('@playwright/test').Page} page Page with the list.
 * @param {string}                          key  Key of the image.
 * @return {import('@playwright/test').Locator} Row.
 */
function rowOf( page, key ) {
	return page.locator( `tr:has(td.column-image strong:text-matches("^ES E2E ${ key }"))` );
}

/**
 * Read the keys of the listed images, in the order of the list.
 *
 * @param {import('@playwright/test').Page} page Page with the list.
 * @return {Promise<string[]>} Keys.
 */
async function listed( page ) {
	return ( await page.locator( 'td.column-image strong' ).allTextContents() ).map( ( title ) => title.replace( /^ES E2E (\w+).*$/, '$1' ) );
}

// 1. The page, its help, and the first check, which lists the large images and changes nothing.
async function firstCheck( { e, page } ) {
	await page.goto( TAB );
	const help = await tabHelp( page, e );
	check( e, 'the help names the limits, and says that no image is changed', help.includes( '1,920 pixels on the longer side' ) && help.includes( 'more than 50% larger' ) && help.includes( 'never changes an image' ), help );
	check( e, 'before a check there is no list', await page.locator( '.wp-list-table' ).count() === 0 );
	await axe( page, e, 'page before a check' );

	const before = libraryState();
	const notice = await press( page, 'Check the images' );
	check( e, 'the check reports', notice.includes( 'The check is finished.' ), notice );
	check( e, 'the check changes no image and no entry', libraryState() === before );
	const found = await listed( page );
	check( e, 'the list has the large images, and no others', [ ...found ].sort().join( ' ' ) === LISTED.join( ' ' ), found );
	const said = await page.locator( '.es-optimizer-scan' ).innerText();
	check( e, 'the page counts them', said.includes( '4 images are much larger than they should be.' ), said );
	check( e, 'and the original beside the smaller version', said.includes( 'WordPress made a smaller version of 1 image when it was uploaded' ), said );
	check( e, 'and the image with a smaller copy', said.includes( '1 large image is not listed, because a smaller copy of it in a newer format is stored beside it.' ), said );
	check( e, 'and the missing file', said.includes( '1 image was not checked, because its file is missing or cannot be read.' ), said );
}

// 2. What the rows say, with the largest saving first.
async function rows( { e, page, state } ) {
	await page.goto( TAB );
	const cells = {};
	for ( const key of LISTED ) {
		cells[ key ] = await rowOf( page, key ).locator( 'td[data-colname]' ).allInnerTexts();
	}
	check( e, 'the version that pages use is listed, not the original', cells.phone[ 0 ] === '2,560 by 1,920 pixels' && ( await rowOf( page, 'phone' ).innerText() ).includes( 'es-e2e-phone-scaled.jpg' ), cells.phone );
	check( e, 'an old upload has too many pixels', cells.old[ 0 ] === '3,000 by 2,250 pixels' && cells.old[ 3 ].includes( 'More than 1,920 pixels on a side.' ), cells.old );
	check( e, 'a PNG file full of details has the wrong format', cells.graphic[ 1 ].endsWith( ' MB, PNG' ) && cells.graphic[ 3 ] === 'WebP or AVIF needs much less than PNG.' && cells.graphic[ 2 ].endsWith( 'It should have 239 KB or less.' ), cells.graphic );
	check( e, 'so has a GIF file', cells.animation[ 3 ] === 'WebP or AVIF needs much less than GIF.', cells.animation );

	const savings = await page.locator( 'td.column-saving' ).evaluateAll( ( nodes ) => nodes.map( ( node ) => Number.parseFloat( node.textContent ) * ( /^[\d.,]+ MB/.test( node.textContent ) ? 1024 : 1 ) ) );
	check( e, 'the largest saving comes first', savings.every( ( saving, index ) => index === 0 || saving <= savings[ index - 1 ] ), savings );

	check( e, 'markup in a title is not run', await page.locator( '.wrap img[src="x"]' ).count() === 0 );
	await page.waitForFunction( () => [ ...globalThis.document.querySelectorAll( '.column-image img' ) ].every( ( image ) => {
		image.loading = 'eager';
		return image.complete && image.naturalWidth > 0;
	} ) );
	const previews = await page.locator( '.column-image img' ).evaluateAll( ( images ) => images.map( ( image ) => [ image.naturalWidth, image.alt, Math.round( image.getBoundingClientRect().width ) ] ) );
	check( e, 'each row has a small preview, never the large file', previews.length === LISTED.length && previews.every( ( [ width, alt, shown ] ) => width <= 300 && alt === '' && shown === 60 ), previews );
	await axe( page, e, 'the list' );
	await narrowList( page, e, 'the list' );

	const edit = await rowOf( page, 'phone' ).locator( 'td.column-image a', { hasText: 'Edit' } ).getAttribute( 'href' );
	check( e, 'a link opens the entry in the Media Library', new URL( edit ).searchParams.get( 'post' ) === String( state.ids.phone ) && ( await page.request.get( edit ) ).status() === 200, edit );
	const file = await page.request.get( await rowOf( page, 'phone' ).locator( 'td.column-image a', { hasText: 'View the file' } ).getAttribute( 'href' ) );
	check( e, 'another one opens the file', file.status() === 200 && file.headers()[ 'content-type' ] === 'image/jpeg', file.url() );
	const parent = rowOf( page, 'phone' ).locator( 'td.column-attached a' );
	check( e, 'and another one the page it was uploaded to', await parent.innerText() === 'ES E2E page with a photo' && new URL( await parent.getAttribute( 'href' ) ).searchParams.get( 'post' ) === String( state.ids.page ) );
	check( e, 'an image without a page says so', await rowOf( page, 'old' ).locator( 'td.column-attached' ).innerText() === 'No post or page' );

	await page.goto( SETTINGS );
	const overview = await page.locator( '.es-optimizer-overview li', { hasText: 'Large Images' } ).innerText();
	check( e, 'the Overview has the result', overview.includes( '4 images are much larger than they should be. Smaller versions could save about ' ), overview );
}

// 3. A check that stopped on time goes on where it was, and comes to the same result.
async function continued( { e, page } ) {
	await page.goto( TAB );
	const whole = ( await listed( page ) ).join( ' ' );
	php( 'es_optimizer_load_admin_files(); echo wp_json_encode(es_optimizer_images_scan(false, 0.0));' );
	await page.goto( TAB );
	const said = await page.locator( '.es-optimizer-scan' ).innerText();
	check( e, 'an unfinished check says so', said.includes( 'Not finished yet' ) && said.includes( 'Images read so far: 1.' ), said );
	await axe( page, e, 'page with an unfinished check' );
	const notice = await press( page, 'Continue the check' );
	const parts = ( await listed( page ) ).join( ' ' );
	check( e, 'it goes on to the end, with the same result', notice.includes( 'The check is finished.' ) && parts === whole, [ notice, parts, whole ] );
}

// 4. Images that were dealt with leave the list at once, and the next check no longer counts them.
async function dealtWith( { e, page, state } ) {
	php( `
		$path = get_attached_file(${ Number( state.ids.graphic ) });
		imagejpeg(imagescale(imagecreatefrompng($path), 1000), $path, 50);
		wp_delete_attachment(${ Number( state.ids.animation ) }, true);
		echo wp_json_encode(true);
	` );
	await page.goto( TAB );
	const left = ( await listed( page ) ).sort().join( ' ' );
	check( e, 'a smaller file and a deleted image are no longer listed', left === 'old phone', left );
	check( e, 'the page says how many', ( await page.locator( '.wrap' ).innerText() ).includes( '2 images of this page of the list were deleted or made smaller since the check, so they are not shown.' ) );
	await press( page, 'Check again from the start' );
	const said = await page.locator( '.wrap' ).innerText();
	check( e, 'the next check counts the others', said.includes( '2 images are much larger than they should be.' ) && ! said.includes( 'since the check' ), said );
}

const STEPS = [ firstCheck, rows, continued, dealtWith ];

async function run( e, launcher ) {
	reset();
	const ids = plant();
	check( e, 'the site is prepared', Object.keys( ids ).length === IMAGES.length + 1, ids );
	await browse( 'images', e, launcher, STEPS, { ids } );

	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'images',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
