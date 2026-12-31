/*
 * Browser test of the Post Meta tab on a disposable WordPress site with Secure Custom Fields and
 * WooCommerce, in Chromium, Firefox, and WebKit. See tests/e2e/README.md for how to run it.
 * The environment variables are described in tests/e2e/README.md.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, axe, tabHelp, narrowList, rowOf, searchEveryName, downloadBeforeDeletion, confirmDeletion, importSql, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=postmeta&es_post_type=product`;
const LEFT_BEHIND = `${ TAB }&view=leftover`;
const HOSTILE = '<img src=x onerror=alert(1)>';

/**
 * Read the meta of a post.
 *
 * @param {number} id Post ID.
 * @return {Object<string, string>} The first value of each meta key, by key.
 */
function metaOf( id ) {
	return php( `echo wp_json_encode(array_map(fn($v) => $v[0], get_post_meta(${ Number( id ) })));` );
}

/** Put the site back to its fixture state. */
function reset() {
	php( `
		foreach (['es_optimizer_meta_blocked','es_optimizer_meta_recording','es_optimizer_meta_writes','es_test_break_home','es_test_needs_leftover','es_e2e_builder'] as $o) { delete_option($o); }
		foreach (['es_optimizer_meta_scan','es_optimizer_meta_export','es_optimizer_autoload_code'] as $t) { delete_transient($t); }
		foreach (get_posts(['post_type'=>['product','post'],'post_status'=>'any','numberposts'=>-1,'s'=>'E2E']) as $p) { wp_delete_post($p->ID, true); }
		$g = acf_get_field_group('group_es_old_theme'); $g['active'] = true; acf_update_field_group($g);
		$first = get_posts(['post_type'=>'product','title'=>'Existing product 1','fields'=>'ids'])[0];
		update_post_meta($first, 'old_subtitle', 'Old subtitle 1');
		update_post_meta($first, 'es_test_breaker', 'needed');
		update_post_meta($first, '<img src=x onerror=alert(1)>', 'hostile key');
		echo wp_json_encode(true);
	` );
}

/** A checksum of every meta row of the existing products, except the edited one and the edit locks. */
function existingChecksum() {
	return php( `
		global $wpdb;
		$ids = get_posts(['post_type'=>'product','numberposts'=>-1,'fields'=>'ids','s'=>'Existing product','orderby'=>'ID','order'=>'ASC']);
		$first = get_posts(['post_type'=>'product','title'=>'Existing product 1','fields'=>'ids'])[0];
		$ids = array_values(array_diff($ids, [$first]));
		$rows = $wpdb->get_results("SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN (" . implode(',', array_map('intval', $ids)) . ") AND meta_key NOT IN ('_edit_lock','_edit_last') ORDER BY meta_id", ARRAY_A);
		echo wp_json_encode(['count' => count($rows), 'sha256' => hash('sha256', wp_json_encode($rows))]);
	` );
}

/**
 * Close a WooCommerce tour or notice that would cover the product form.
 *
 * @param {import('@playwright/test').Page} page Page with the product form.
 */
async function clearOverlays( page ) {
	for ( const selector of [ '.woocommerce-tour-kit-step__dismiss', 'button[aria-label="Close Tour"]', '.components-modal__header button[aria-label="Close"]' ] ) {
		const button = page.locator( selector ).first();
		if ( await button.isVisible().catch( () => false ) ) {
			await button.click().catch( () => undefined );
		}
	}
}

/**
 * Add a product through the classic product editor.
 *
 * @param {import('@playwright/test').Page} page  Page to use.
 * @param {string}                          title Product title.
 * @param {number}                          price Regular price.
 * @return {Promise<{id: number, published: string}>} Product ID, and the notices after publishing.
 */
async function addProduct( page, title, price ) {
	await page.goto( `${ BASE }/wp-admin/post-new.php?post_type=product` );
	await clearOverlays( page );
	await page.fill( '#title', title );
	await page.fill( '#_regular_price', String( price ) );
	await clearOverlays( page );
	// A title on a new post starts an autosave that fetches the permalink, and WordPress ignores
	// Publish (the button has the "disabled" class) until it ends. Wait for both, or a fast click
	// is lost.
	await page.locator( '#sample-permalink' ).waitFor();
	await page.locator( '#publish:not(.disabled)' ).waitFor();
	// WordPress posts the form, then redirects to the edit screen with message=6 ("published").
	await submitForm( page, page.locator( '#publish' ) );
	const published = ( await page.locator( '.notice' ).allInnerTexts() ).join( ' | ' );
	const id = Number( new URL( page.url() ).searchParams.get( 'post' ) );
	return { id, published };
}

async function tickKeys( page, keys ) {
	for ( const key of keys ) {
		await page.locator( `input[name="meta_keys[]"][value="${ key }"]` ).check();
	}
}

async function submitList( page, button = '#submit' ) {
	await submitForm( page, page.locator( button ) );
	return page.locator( '.notice' ).first().innerText();
}

async function pressButton( page, value ) {
	await submitForm( page, page.locator( `input[type="submit"][value="${ value }"]` ) );
	return page.locator( '.notice' ).first().innerText();
}

function blocked() {
	return php( `echo wp_json_encode(get_option('es_optimizer_meta_blocked', []));` );
}

// 1. The problem: a brand-new product gets the old theme's fields.
async function reproduce( { e, page } ) {
	const baseline = await addProduct( page, `E2E baseline ${ e }`, 5 );
	check( e, 'Add New publishes a product', /Product published/.test( baseline.published ), baseline.published );
	const baselineMeta = metaOf( baseline.id );
	check( e, 'problem reproduced: a new product gets old_subtitle and its companion', 'old_subtitle' in baselineMeta && baselineMeta._old_subtitle === 'field_es_old_subtitle', Object.keys( baselineMeta ) );
}

// 2. Scan.
async function scan( { e, page, state } ) {
	await page.goto( TAB );
	check( e, 'tab starts unscanned', ( await page.content() ).includes( 'Products have not been scanned yet.' ) );
	await tabHelp( page, e );
	check( e, 'scan notice', ( await pressButton( page, 'Scan Products' ) ).includes( 'The meta keys were scanned.' ) );
	const subtitleRow = rowOf( page, 'old_subtitle' );
	const owner = await subtitleRow.locator( '.column-owner' ).innerText();
	check( e, 'owner: ACF field in the active old theme group', owner.includes( 'ACF field "Subtitle" in the active field group "Old theme product fields"' ), owner );
	state.groupLink = await subtitleRow.locator( '.column-owner a' ).getAttribute( 'href' );
	const groupId = php( `echo wp_json_encode(acf_get_field_group('group_es_old_theme')['ID']);` );
	check( e, 'owner links to the field group', state.groupLink === `${ BASE }/wp-admin/post.php?post=${ groupId }&action=edit`, state.groupLink );
	check( e, 'a group sub-field maps to its field group', ( await rowOf( page, 'old_box_title' ).locator( '.column-owner' ).innerText() ).includes( 'Old theme product fields' ) );
	const priceRow = rowOf( page, '_price' );
	check( e, 'WooCommerce keys are locked, without a checkbox', ( await priceRow.locator( '.column-owner' ).innerText() ).includes( 'WooCommerce (locked)' ) && ( await priceRow.locator( 'input[type="checkbox"]' ).count() ) === 0 );
	check( e, 'hostile key is shown as text', ( await page.locator( 'img[src="x"]' ).count() ) === 0 && ( await page.content() ).includes( '&lt;img src=x onerror=alert(1)&gt;' ) );
	await axe( page, e, 'All keys after a scan' );
	await narrowList( page, e, 'key list' );
}

// 3. Record a real save.
async function recordSave( { e, page, context } ) {
	check( e, 'recording started', ( await pressButton( page, 'Record my saves for 15 minutes' ) ).includes( 'Recording started.' ) );
	const recordedPage = await context.newPage();
	const recorded = await addProduct( recordedPage, `E2E recorded ${ e }`, 7 );
	await recordedPage.close();
	check( e, 'recorded product published', /Product published/.test( recorded.published ) );
	await page.goto( `${ TAB }&view=recorded` );
	const recordedSubtitle = await rowOf( page, 'old_subtitle' ).locator( '.column-recorded' ).innerText();
	check( e, 'recording names the writer of old_subtitle', /Added by Secure Custom Fields \(active plugin\)/.test( recordedSubtitle ), recordedSubtitle );
	const recordedPrice = await rowOf( page, '_price' ).locator( '.column-recorded' ).innerText();
	check( e, 'recording names WooCommerce for _price', /WooCommerce \(active plugin\)/.test( recordedPrice ), recordedPrice );
	check( e, 'recorded list leaves out keys nothing wrote', ( await page.locator( 'code', { hasText: /^es_test_breaker$/ } ).count() ) === 0 );
	await axe( page, e, 'Written by the recorded saves' );
	check( e, 'recording stopped', ( await pressButton( page, 'Stop recording' ) ).includes( 'Recording stopped.' ) );
}

// 4. Keys an active field group writes are held back until confirmed.
async function blockWithConfirmation( { e, page } ) {
	await page.goto( TAB );
	await tickKeys( page, [ 'old_subtitle', 'old_badge' ] );
	const held = await submitList( page );
	check( e, 'without confirmation, active keys are held back', held.includes( 'were not blocked because active plugins, themes, or ACF field groups write them' ), held );
	check( e, 'nothing blocked yet', JSON.stringify( blocked() ) === '[]', blocked() );

	await tickKeys( page, [ 'old_subtitle', 'old_badge' ] );
	// The box and the button above the list do the same as those below it, which the other steps use.
	await page.locator( '#es-optimizer-confirm-active-top' ).check();
	const done = await submitList( page, '#es-optimizer-submit-top' );
	check( e, 'confirmed: 4 keys blocked, with their companions', done.includes( '4 keys are blocked' ), done );
	check( e, 'the site check passed through the second server', done.includes( 'still load.' ), done );
	check( e, 'block list holds the keys and their companions', JSON.stringify( [ ...( blocked().product || [] ) ].sort() ) === JSON.stringify( [ '_old_badge', '_old_subtitle', 'old_badge', 'old_subtitle' ] ), blocked() );
}

// 5. New products made every way leave out the blocked keys and keep the rest.
async function newProductsLeaveOutBlockedKeys( { e, page } ) {
	const after = await addProduct( page, `E2E after block ${ e }`, 9 );
	check( e, 'Add New still publishes', /Product published/.test( after.published ), after.published );
	const afterMeta = metaOf( after.id );
	check( e, 'classic editor: blocked keys absent', [ 'old_subtitle', '_old_subtitle', 'old_badge', '_old_badge' ].every( ( key ) => ! ( key in afterMeta ) ), Object.keys( afterMeta ) );
	check( e, 'classic editor: other keys kept', afterMeta._price === '9' && 'old_specs' in afterMeta && 'old_box_title' in afterMeta, afterMeta );

	const restOut = wp( 'wc', 'product', 'create', '--user=admin', `--name=E2E rest ${ e }`, '--regular_price=3', '--meta_data=[{"key":"old_subtitle","value":"via REST"},{"key":"es_e2e_free","value":"kept"}]', '--porcelain' );
	const restId = Number( restOut.split( '\n' ).pop() );
	const restMeta = metaOf( restId );
	check( e, 'WooCommerce REST (wp wc product create) succeeds', restId > 0, restOut );
	check( e, 'REST: blocked key absent, other meta kept', ! ( 'old_subtitle' in restMeta ) && restMeta.es_e2e_free === 'kept', restMeta );

	const source = php( `echo wp_json_encode(get_posts(['post_type'=>'product','title'=>'Existing product 2','fields'=>'ids'])[0]);` );
	const duplicate = php( `$d = (new WC_Admin_Duplicate_Product())->product_duplicate(wc_get_product(${ source })); wp_update_post(['ID'=>$d->get_id(),'post_title'=>'E2E duplicate ${ e }']); echo wp_json_encode($d->get_id());` );
	const duplicateMeta = metaOf( duplicate );
	check( e, 'duplicate: blocked keys are not copied, others are', ! ( 'old_subtitle' in duplicateMeta ) && duplicateMeta.old_specs_0_spec === 'Spec 2', duplicateMeta );
}

// 6. An existing product still updates a blocked key it already has.
async function existingProductUpdates( { e, page } ) {
	const first = php( `echo wp_json_encode(get_posts(['post_type'=>'product','title'=>'Existing product 1','fields'=>'ids'])[0]);` );
	await page.goto( `${ BASE }/wp-admin/post.php?post=${ first }&action=edit` );
	await clearOverlays( page );
	await page.fill( '#acf-field_es_old_subtitle', `Edited in ${ e }` );
	await submitForm( page, page.locator( '#publish' ) );
	check( e, 'existing product: blocked key still updates', metaOf( first ).old_subtitle === `Edited in ${ e }`, metaOf( first ).old_subtitle );
}

// 7. A block editor save (REST) succeeds with a key blocked for posts.
async function blockEditorSave( { e, page } ) {
	php( `es_optimizer_meta_block('post', ['es_e2e_post_key']); echo wp_json_encode(true);` );
	await page.goto( `${ BASE }/wp-admin/post-new.php` );
	await page.waitForFunction( () => globalThis.wp?.data?.select( 'core/editor' ), null, { timeout: 60000 } );
	await page.evaluate( () => {
		globalThis.wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
		globalThis.wp.data.dispatch( 'core/editor' ).editPost( { title: 'E2E block editor post', meta: {} } );
	} );
	const saved = await page.evaluate( async () => {
		try {
			await globalThis.wp.data.dispatch( 'core/editor' ).editPost( { status: 'publish' } );
			await globalThis.wp.data.dispatch( 'core/editor' ).savePost();
			const errors = globalThis.wp.data.select( 'core/notices' ).getNotices().filter( ( n ) => n.status === 'error' ).map( ( n ) => n.content );
			return { id: globalThis.wp.data.select( 'core/editor' ).getCurrentPostId(), status: globalThis.wp.data.select( 'core/editor' ).getEditedPostAttribute( 'status' ), errors };
		} catch ( error ) {
			return { error: String( error ) };
		}
	} );
	check( e, 'block editor publishes without an error', saved.status === 'publish' && saved.errors?.length === 0, saved );
}

// 8. The check undoes a block that breaks a page. 9. Keyboard: Space on a focused checkbox toggles it.
async function breakingBlockAndKeyboard( { e, page } ) {
	await page.goto( TAB );
	// The breaker must-use plugin is named after the key, so the key counts as written by active code.
	await tickKeys( page, [ 'es_test_breaker' ] );
	await page.locator( '#es-optimizer-confirm-active' ).check();
	const undone = await submitList( page );
	check( e, 'a failing "Add New" screen undoes the block', undone.includes( 'a page answered with a server error, so the change was undone: 1 key can be added again.' ), undone );
	check( e, 'the breaker key is not blocked afterwards', ! ( blocked().product || [] ).includes( 'es_test_breaker' ), blocked() );

	const box = page.locator( 'input[name="meta_keys[]"]' ).first();
	await box.focus();
	await page.keyboard.press( 'Space' );
	check( e, 'keyboard: Space toggles a row checkbox', await box.isChecked() );
}

// 10. Unblock everything from the Blocked list, with the select-all box.
async function unblockAll( { e, page } ) {
	await page.goto( `${ TAB }&view=blocked` );
	await axe( page, e, 'Blocked' );
	const boxes = page.locator( 'input[name="meta_keys[]"]' );
	const blockedCount = await boxes.count();
	await page.locator( '#es-optimizer-meta-select-all' ).check();
	if ( ( await page.locator( 'input[name="meta_keys[]"]:checked' ).count() ) !== blockedCount ) {
		// Without core's list-table script on this screen, tick each box.
		for ( const each of await boxes.all() ) {
			await each.check();
		}
	}
	const lifted = await submitList( page );
	check( e, 'unblock lifts all 4 keys', lifted.includes( '4 keys can be added to new posts again.' ), lifted );
	check( e, 'block list for products is empty', ! blocked().product, blocked() );
	const again = await addProduct( page, `E2E after unblock ${ e }`, 11 );
	check( e, 'after unblock, new products get the keys again', 'old_subtitle' in metaOf( again.id ) );
}

// 11. The recommended fix: deactivating the field group stops its fields on new products.
async function deactivateFieldGroup( { e, page, state } ) {
	await page.goto( state.groupLink );
	check( e, 'the link opens the field group editor', ( await page.content() ).includes( 'Old theme product fields' ) );
	php( `$g = acf_get_field_group('group_es_old_theme'); $g['active'] = false; acf_update_field_group($g); echo wp_json_encode(true);` );
	const inactive = await addProduct( page, `E2E group off ${ e }`, 12 );
	const inactiveMeta = metaOf( inactive.id );
	check( e, 'with the group inactive, a new product gets none of its fields', ! Object.keys( inactiveMeta ).some( ( key ) => /^_?old_/.test( key ) ), Object.keys( inactiveMeta ) );
}

/**
 * Read every meta row of some posts, without the meta IDs, which an import does not keep.
 *
 * @param {number[]} ids Post IDs.
 * @return {string[]} One line per row, sorted.
 */
function metaLines( ids ) {
	const lines = php( `
		global $wpdb;
		$rows = $wpdb->get_results("SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN (${ ids.map( Number ).join( ',' ) }) AND meta_key NOT IN ('_edit_lock','_edit_last')", ARRAY_A);
		echo wp_json_encode(array_map(fn($row) => implode('|', $row), $rows));
	` );
	return lines.sort();
}

function linesOf( lines, key ) {
	return lines.filter( ( line ) => line.split( '|' )[ 1 ] === key );
}

// 12. Values left behind: found in no installed code, downloaded, deleted from this post type alone, and put back from the file.
async function leftBehind( { e, page } ) {
	const keys = [ 'es_e2e_gone_badge', 'es_e2e_gone_note', '_es_e2e_gone_hidden', HOSTILE ];
	const made = php( `
		$first = get_posts(['post_type'=>'product','title'=>'Existing product 1','fields'=>'ids'])[0];
		$ids = [];
		foreach (['product','product','product','post'] as $i => $type) { $ids[] = wp_insert_post(['post_type' => $type, 'post_status' => 'publish', 'post_title' => "E2E leftover $i"]); }
		add_post_meta($ids[0], 'es_e2e_gone_badge', wp_slash("It's " . '"100%" ' . chr(92) . " done;\\n-- no comment \\u{1F600}"));
		add_post_meta($ids[1], 'es_e2e_gone_badge', ['label' => "O'Neil", 'sizes' => [1, 2.5]]);
		add_post_meta($ids[2], 'es_e2e_gone_badge', '');
		add_post_meta($ids[3], 'es_e2e_gone_badge', 'on a post, not a product');
		add_post_meta($ids[0], 'es_e2e_gone_note', 'x');
		add_post_meta($ids[1], '_es_e2e_gone_hidden', 'h');
		update_option('es_e2e_builder', ['shows' => 'es_e2e_gone_note'], false);
		echo wp_json_encode(array_merge($ids, [$first]));
	` );
	const before = metaLines( made );
	function same() {
		return JSON.stringify( metaLines( made ) ) === JSON.stringify( before );
	}

	await page.goto( TAB );
	await pressButton( page, 'Scan again' );
	check( e, 'left behind: every key was searched for', ( await searchEveryName( page, LEFT_BEHIND ) ).includes( 'Every name has been searched for.' ) );
	const listed = await page.locator( 'td.column-key code' ).allInnerTexts();
	check( e, 'left behind: keys in no installed code are listed', keys.every( ( key ) => listed.includes( key ) ), listed );
	check( e, 'left behind: no key of WordPress, WooCommerce, an installed plugin, or an ACF field is listed', listed.every( ( key ) => /^_?es_e2e_/.test( key ) || key === HOSTILE ), listed );
	await axe( page, e, 'Keys left behind' );
	await narrowList( page, e, 'keys left behind' );

	await tickKeys( page, keys );
	await submitForm( page, page.locator( '#es-optimizer-submit-top' ) );
	const asked = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'left behind: the page asks first', asked.includes( 'Delete 4 meta keys from Products?' ) && same(), asked.slice( 0, 300 ) );
	check( e, 'left behind: it counts the values of this post type alone', ( await rowOf( page, 'es_e2e_gone_badge' ).locator( '.column-posts' ).innerText() ) === '3' );
	check( e, 'left behind: it shows the newest value and its post', ( await rowOf( page, 'es_e2e_gone_note' ).locator( '.column-newest' ).innerText() ) === `x (post ${ made[ 0 ] })` );
	const mentions = await Promise.all( [ 'es_e2e_gone_note', 'es_e2e_gone_badge' ].map( ( key ) => rowOf( page, key ).locator( '.column-mention' ).innerText() ) );
	check( e, 'left behind: it says where else a name is stored', JSON.stringify( mentions ) === JSON.stringify( [ 'The option es_e2e_builder', '–' ] ), mentions );
	await axe( page, e, 'Before values are deleted' );
	await narrowList( page, e, 'keys about to be deleted' );

	// A value that changes after the download holds back every key: the file would not match what is deleted.
	const old = await downloadBeforeDeletion( page, e, 'values', same );
	php( `update_post_meta(${ made[ 0 ] }, 'es_e2e_gone_note', 'changed since'); echo wp_json_encode(true);` );
	const newer = metaLines( made );
	const refused = await confirmDeletion( page );
	check( e, 'left behind: a value that changed after the download holds back every key', refused.includes( '1 key was not deleted: its values have changed since you downloaded them.' ) && refused.includes( '3 other keys were not deleted either' ) && JSON.stringify( metaLines( made ) ) === JSON.stringify( newer ), refused );
	check( e, 'left behind: importing the old file leaves the newer value alone and adds nothing', importSql( old ) === true && JSON.stringify( metaLines( made ) ) === JSON.stringify( newer ), metaLines( made ).filter( ( line ) => ! newer.includes( line ) ) );

	await tickKeys( page, keys );
	await submitForm( page, page.locator( '#es-optimizer-submit-top' ) );
	const again = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'left behind: the page asks for a new download', again.includes( 'Delete 4 meta keys from Products?' ) && ! again.includes( 'You downloaded these values on ' ), again.slice( 0, 300 ) );
	const sql = await downloadBeforeDeletion( page, e, 'values again', () => JSON.stringify( metaLines( made ) ) === JSON.stringify( newer ) );
	const deleted = await confirmDeletion( page );
	check( e, 'left behind: deleted, and the site checked', deleted.includes( '4 meta keys were deleted from the posts of this type. Values deleted: 6.' ) && deleted.includes( 'the "Add New" screen still load.' ), deleted );
	const after = metaLines( made );
	check( e, 'left behind: the values are gone, and those of another post type are not', linesOf( after, 'es_e2e_gone_badge' ).join() === `${ made[ 3 ] }|es_e2e_gone_badge|on a post, not a product` && linesOf( after, HOSTILE ).length === 0 && linesOf( after, 'es_e2e_gone_note' ).length === 0, after );
	check( e, 'left behind: every other meta row is as it was', before.filter( ( line ) => ! keys.includes( line.split( '|' )[ 1 ] ) ).join() === after.filter( ( line ) => ! keys.includes( line.split( '|' )[ 1 ] ) ).join() );
	check( e, 'left behind: the list was scanned again', ( await rowOf( page, 'es_e2e_gone_badge' ).count() ) === 0 && ( await rowOf( page, 'es_e2e_gone_note' ).count() ) === 0 );

	check( e, 'left behind: the file can be imported', importSql( sql ) === true );
	check( e, 'left behind: the import puts back every value', JSON.stringify( metaLines( made ) ) === JSON.stringify( newer ), metaLines( made ).filter( ( line ) => ! newer.includes( line ) ) );
	check( e, 'left behind: a second import adds nothing', importSql( sql ) === true && JSON.stringify( metaLines( made ) ) === JSON.stringify( newer ), metaLines( made ) );
}

// 13. After a deletion that breaks a page, the notice names the file, and importing it repairs the page.
async function breakingDeletion( { e, page } ) {
	async function addNew() {
		return ( await page.goto( `${ BASE }/wp-admin/post-new.php?post_type=product` ) ).status();
	}
	function count() {
		return php( `global $wpdb; echo wp_json_encode((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = 'es_e2e_must_have'"));` );
	}
	php( `add_post_meta(get_posts(['post_type'=>'product','title'=>'E2E leftover 0','fields'=>'ids'])[0], 'es_e2e_must_have', 'needed'); update_option('es_test_needs_leftover', 'meta', false); echo wp_json_encode(true);` );
	check( e, 'left behind: the page loads with the value', await addNew() === 200 );
	await page.goto( TAB );
	await pressButton( page, 'Scan again' );
	await searchEveryName( page, LEFT_BEHIND );
	await tickKeys( page, [ 'es_e2e_must_have' ] );
	await submitForm( page, page.locator( '#submit' ) );
	const sql = await downloadBeforeDeletion( page, e, 'a value in use', () => count() === 1 );
	const failed = await confirmDeletion( page );
	check( e, 'left behind: a failing page is reported, with what to do', failed.includes( 'a page answered with a server error. If it loaded before, import the file you downloaded' ) && await addNew() === 500, failed );
	check( e, 'left behind: the import repairs the page', importSql( sql ) === true && count() === 1 && await addNew() === 200 );
	php( `delete_option('es_test_needs_leftover'); echo wp_json_encode(true);` );
}

const STEPS = [ reproduce, scan, recordSave, blockWithConfirmation, newProductsLeaveOutBlockedKeys, existingProductUpdates, blockEditorSave, breakingBlockAndKeyboard, unblockAll, deactivateFieldGroup, leftBehind, breakingDeletion ];

async function run( e, launcher ) {
	reset();
	const before = existingChecksum();
	await browse( 'postmeta', e, launcher, STEPS );

	const afterChecksum = existingChecksum();
	check( e, 'existing products\' meta unchanged (checksum)', before.sha256 === afterChecksum.sha256 && before.count === afterChecksum.count, { before, after: afterChecksum } );
	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
}

runEngines(
	'postmeta',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
