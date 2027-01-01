/*
 * Browser test of the Shortcodes & Blocks page on a disposable WordPress site, in Chromium, Firefox, and WebKit.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, literal, submitForm, axe, tabHelp, narrowList, browse, pluginLogLines, runEngines } = require( './lib.js' );

const TAB = `${ BASE }/wp-admin/options-general.php?page=es-optimizer-settings&tab=content`;
const LISTS = [ 'text', 'missing', 'saved', 'unsure' ];
const HOSTILE = '<img src=x onerror=alert(1)>';
const WIDGET = '[es_e2e_widget id="1"]';

// The first plugin is active. It adds its shortcodes only for visitors, one of them by a name that the code does not show,
// and its block only in the JavaScript of the editor. The second plugin is installed, but not active.
const PLUGINS = {
	'es-e2e-active/es-e2e-active.php': `<?php
/* Plugin Name: ES E2E Active */
if ( ! is_admin() ) {
	add_shortcode( 'es_e2e_front', static fn (): string => 'es-e2e-front-works' );
	foreach ( array( 'es_e2e_looped' => 'es-e2e-looped-works' ) as $tag => $text ) {
		add_shortcode( $tag, static fn (): string => $text );
	}
}
`,
	'es-e2e-active/editor.js': "wp.blocks.registerBlockType('es-e2e/editor',{title:'Editor',save:()=>null});\n",
	'es-e2e-sleeping.php': `<?php
/* Plugin Name: ES E2E Sleeping */
add_shortcode( 'es_e2e_sleeping', static fn (): string => 'es-e2e-sleeping-works' );
add_action( 'init', static function (): void {
	register_block_type( 'es-e2e/sleeping', array( 'render_callback' => static fn (): string => 'es-e2e-block-works' ) );
} );
`,
};

const PAGES = [
	{ title: 'ES E2E shortcodes', text: `Text [es_e2e_gone id="4" title='"><b>x'] and [es_e2e_sleeping] and [es_e2e_front] and [es_e2e_looped].` },
	{ title: `ES E2E draft ${ HOSTILE }`, status: 'draft', text: '[es_e2e_gone id="5"]' },
	{ title: 'ES E2E blocks', text: '<!-- wp:paragraph -->\n<p>es-e2e-before</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:es-e2e/gone {"zoom":4} /-->\n\n<!-- wp:es-e2e/sleeping /-->\n\n<!-- wp:es-e2e/editor /-->\n\n<!-- wp:es-e2e/saved -->\n<div class="wp-block-es-e2e-saved"><p>es-e2e-saved-text</p></div>\n<!-- /wp:es-e2e/saved -->' },
	{ title: 'ES E2E normal', text: 'A note [1], an omission [...], [sic], a word [esword], an example [[es_e2e_example id="1"]], and <code>[es_e2e_code id="1"]</code>.' },
	{ title: 'ES E2E trash', status: 'trash', text: '[es_e2e_trash id="6"]' },
	{ title: 'ES E2E pattern', type: 'wp_block', text: '<!-- wp:es-e2e/pattern /-->' },
];

// What belongs on each list: the name, where its code is, and how many places use it.
const EXPECTED = new Map( [
	[ 'text', [
		'[es_e2e_gone] | No installed plugin or theme | Visitors see its text | 2 places, published: 1',
		'[es_e2e_sleeping] | ES E2E Sleeping (not active) | Visitors see its text | 1 place, published: 1',
		'[es_e2e_widget] | No installed plugin or theme | Not tested: it is on no public page, or the site did not answer | 1 place, published: 1',
	] ],
	[ 'missing', [
		'es-e2e/gone | No installed plugin or theme | 1 place, published: 1',
		'es-e2e/pattern | No installed plugin or theme | 1 place, published: 1',
		'es-e2e/sleeping | ES E2E Sleeping (not active) | 1 place, published: 1',
	] ],
	[ 'saved', [ 'es-e2e/saved | No installed plugin or theme | 1 place, published: 1' ] ],
	[ 'unsure', [
		'[es_e2e_looped] | ES E2E Active | Its text was not on the page that was tested | 1 place, published: 1',
		'[esword] | No installed plugin or theme | A single word in brackets, perhaps normal text | 1 place, published: 1',
	] ],
] );

/** Remove the sample content, the widget, the two plugins, and the last result. */
function reset() {
	php( `
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		deactivate_plugins(['es-e2e-active/es-e2e-active.php', 'es-e2e-sleeping.php']);
		foreach (${ literal( Object.keys( PLUGINS ) ) } as $file) { if (is_file(WP_PLUGIN_DIR . '/' . $file)) { unlink(WP_PLUGIN_DIR . '/' . $file); } }
		if (is_dir(WP_PLUGIN_DIR . '/es-e2e-active')) { rmdir(WP_PLUGIN_DIR . '/es-e2e-active'); }
		global $wpdb;
		foreach ($wpdb->get_col("SELECT ID FROM $wpdb->posts WHERE post_title LIKE 'ES E2E %'") as $id) { wp_delete_post((int) $id, true); }
		$widgets = (array) get_option('widget_block', []);
		unset($widgets[77]);
		update_option('widget_block', $widgets);
		$areas = array_map(static fn (mixed $ids): mixed => is_array($ids) ? array_values(array_diff($ids, ['block-77'])) : $ids, (array) get_option('sidebars_widgets', []));
		update_option('sidebars_widgets', $areas);
		delete_option('es_optimizer_content_scan');
		echo wp_json_encode(true);
	` );
}

/**
 * Add the two plugins, the sample content, and a widget.
 *
 * @return {unknown} IDs of the posts, or an error.
 */
function plant() {
	return php( `
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		kses_remove_filters();
		foreach (${ literal( PLUGINS ) } as $file => $code) { wp_mkdir_p(dirname(WP_PLUGIN_DIR . '/' . $file)); file_put_contents(WP_PLUGIN_DIR . '/' . $file, $code); }
		wp_cache_delete('plugins', 'plugins');
		activate_plugin('es-e2e-active/es-e2e-active.php');
		$ids = [];
		foreach (${ literal( PAGES ) } as $page) {
			$ids[] = wp_insert_post(wp_slash(['post_title' => $page['title'], 'post_content' => $page['text'], 'post_status' => $page['status'] ?? 'publish', 'post_type' => $page['type'] ?? 'page']));
		}
		$widgets = (array) get_option('widget_block', []);
		$widgets[77] = ['content' => ${ literal( WIDGET ) }];
		update_option('widget_block', $widgets);
		$areas = (array) get_option('sidebars_widgets', []);
		$areas['sidebar-1'] = [...($areas['sidebar-1'] ?? []), 'block-77'];
		update_option('sidebars_widgets', $areas);
		echo wp_json_encode($ids);
	` );
}

/**
 * Get a value that changes when any post, widget, or comment changes.
 *
 * @return {string} Checksum.
 */
function contentState() {
	return String( php( "global $wpdb; echo wp_json_encode(md5(wp_json_encode([$wpdb->get_results(\"SELECT * FROM $wpdb->posts ORDER BY ID\"), $wpdb->get_results(\"SELECT * FROM $wpdb->postmeta ORDER BY meta_id\"), get_option('widget_block'), get_option('sidebars_widgets')])));" ) );
}

/**
 * Read the rows of a list.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string}                          list List.
 * @return {Promise<string[]>} Rows in order, as they are written in EXPECTED.
 */
async function rows( page, list ) {
	await page.goto( `${ TAB }&view=${ list }` );
	return page.locator( '.wp-list-table tbody tr' ).evaluateAll( ( nodes ) => nodes.map( ( row ) => {
		const places = row.querySelector( '.column-places' );
		return [
			row.querySelector( '.column-used strong' ).textContent,
			...[ ...row.querySelectorAll( '.column-provider, .column-tested' ) ].map( ( cell ) => cell.textContent ),
			`${ places.querySelector( 'a' ).firstChild.textContent }, ${ places.lastChild.textContent.toLowerCase() }`,
		].join( ' | ' );
	} ) );
}

/**
 * Read the names on all lists.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<string>} Names, separated by spaces.
 */
async function names( page ) {
	const all = [];
	for ( const list of LISTS ) {
		all.push( ...( await rows( page, list ) ).map( ( row ) => row.split( ' | ' )[ 0 ] ) );
	}
	return all.join( ' ' );
}

/**
 * Open the places of a name.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string}                          list List that the name is on.
 * @param {string}                          name Name as the page shows it.
 */
async function openPlaces( page, list, name ) {
	await page.goto( `${ TAB }&view=${ list }` );
	await page.locator( `tr:has(td.column-used strong:text-is(${ JSON.stringify( name ) })) td.column-places a` ).click();
	await page.locator( 'h2', { hasText: `Places with ${ name }` } ).waitFor();
}

/**
 * Read a page of the site as a visitor.
 *
 * @param {import('@playwright/test').BrowserContext} visitor Browser without a login.
 * @param {number}                                    id      ID of the page.
 * @return {Promise<string>} Its text.
 */
async function readPage( visitor, id ) {
	const view = await visitor.newPage();
	await view.goto( `${ BASE }/?page_id=${ id }` );
	const text = await view.locator( 'body' ).innerText();
	await view.close();
	return text;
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

// 1. The page, its help, and the first check, which puts each name on its own list and changes nothing.
async function firstCheck( { e, page } ) {
	await page.goto( TAB );
	const help = await tabHelp( page, e );
	check( e, 'the help says that the content stays as it is', help.includes( 'It never changes your content' ) && help.includes( 'Not searched: revisions, the trash' ), help );
	check( e, 'before a check there is no list', await page.locator( '.wp-list-table' ).count() === 0 );
	await axe( page, e, 'page before a check' );

	const before = contentState();
	const notice = await press( page, 'Check the content' );
	check( e, 'the check reports', notice.includes( 'The check is finished.' ), notice );
	check( e, 'the check changes no content', contentState() === before );
	check( e, 'the list of what visitors see comes first', await page.locator( 'nav[aria-label="Lists of shortcodes and blocks"] a[aria-current="page"]' ).innerText() === 'Shown as text (3)' );

	for ( const list of LISTS ) {
		const found = await rows( page, list );
		check( e, `${ list }: the list has these names, and no others`, found.sort().join( '\n' ) === EXPECTED.get( list ).join( '\n' ), found );
		check( e, `${ list }: every name has a search link`, await page.locator( '.column-used a[href^="https://www.google.com/search?q="]' ).count() === found.length );
		await axe( page, e, `the list "${ list }"` );
		await narrowList( page, e, `the list "${ list }"` );
	}
}

// 2. What the lists say is true for a browser without a login.
async function visitors( { e, page, state } ) {
	const visitor = await page.context().browser().newContext();
	const [ shortcodes, , blocks ] = state.ids;
	const first = await readPage( visitor, shortcodes );
	check( e, 'visitors see the left-behind shortcodes as text', first.includes( '[es_e2e_gone id=' ) && first.includes( '[es_e2e_sleeping]' ), first.slice( 0, 2000 ) );
	check( e, 'and the others at work', first.includes( 'es-e2e-front-works' ) && first.includes( 'es-e2e-looped-works' ) );
	const second = await readPage( visitor, blocks );
	check( e, 'the missing blocks leave nothing, and the saved one its text', second.includes( 'es-e2e-before' ) && second.includes( 'es-e2e-saved-text' ) && ! second.includes( 'es-e2e/' ) && ! second.includes( 'es-e2e-block-works' ), second.slice( 0, 2000 ) );
	await visitor.close();
}

// 3. The places of a name lead to the editor and to the page. One that was dealt with is no longer listed.
async function usedIn( { e, page, state } ) {
	await openPlaces( page, 'text', '[es_e2e_gone]' );
	const titles = await page.locator( 'td.column-place strong' ).allTextContents();
	check( e, 'the published place comes first, and markup in a title is not run', JSON.stringify( titles ) === '["ES E2E shortcodes","ES E2E draft"]' && await page.locator( '.wrap img' ).count() === 0, titles );
	check( e, 'only the published one can be viewed', await page.locator( 'td.column-place a', { hasText: 'View' } ).count() === 1 );
	await axe( page, e, 'the places' );
	await narrowList( page, e, 'the places' );

	const edit = await page.locator( 'td.column-place a', { hasText: 'Edit' } ).last().getAttribute( 'href' );
	check( e, 'the link opens the editor of that page', new URL( edit ).searchParams.get( 'post' ) === String( state.ids[ 1 ] ) && ( await page.request.get( edit ) ).status() === 200, edit );
	await page.locator( 'td.column-place a', { hasText: 'View' } ).click();
	check( e, 'the other link opens the page', ( await page.locator( 'body' ).innerText() ).includes( '[es_e2e_gone id=' ), page.url() );

	wp( 'post', 'update', String( state.ids[ 1 ] ), '--post_content=Dealt with.' );
	await openPlaces( page, 'text', '[es_e2e_gone]' );
	check( e, 'a place without the shortcode is no longer listed', await page.locator( 'td.column-place' ).count() === 1 && ( await page.locator( '.wrap' ).innerText() ).includes( '1 place does not use [es_e2e_gone] any more, so it is not listed.' ) );

	await openPlaces( page, 'text', '[es_e2e_widget]' );
	check( e, 'a widget leads to the widgets', await page.locator( 'td.column-place strong' ).innerText() === 'block-77' && await page.locator( 'td.column-place a[href$="/wp-admin/widgets.php"]' ).count() === 1 );
}

// 4. When its plugin is back, a name leaves the lists at once, and the page asks for a new check.
async function pluginReturns( { e, page } ) {
	wp( 'plugin', 'activate', 'es-e2e-sleeping' );
	const back = await names( page );
	check( e, 'the names of an activated plugin are gone without a new check', ! back.includes( 'sleeping' ) && back.includes( '[es_e2e_gone]' ) && back.includes( 'es-e2e/gone' ), back );
	check( e, 'the page says that the plugins have changed', ( await page.locator( '.es-optimizer-scan' ).innerText() ).includes( 'A plugin or theme was added, removed, activated, or deactivated since then.' ) );
	wp( 'plugin', 'deactivate', 'es-e2e-active' );
	await press( page, 'Check again from the start' );
	const after = await names( page );
	check( e, 'a new check finds what the other plugin left behind', after.includes( '[es_e2e_front]' ) && after.includes( '[es_e2e_looped]' ) && after.includes( 'es-e2e/editor' ), after );
	check( e, 'and there is nothing more to say about changes', ! ( await page.locator( '.es-optimizer-scan' ).innerText() ).includes( 'since then' ) );
	wp( 'plugin', 'deactivate', 'es-e2e-sleeping' );
	wp( 'plugin', 'activate', 'es-e2e-active' );
}

// 5. A check that stopped on time goes on where it was, and comes to the same result.
async function continued( { e, page } ) {
	await page.goto( TAB );
	await press( page, 'Check again from the start' );
	const whole = JSON.stringify( [ await rows( page, 'text' ), await rows( page, 'missing' ), await rows( page, 'unsure' ) ] );
	// As a check looks that stopped after the content and before the installed code.
	php( `
		$scan = get_option('es_optimizer_content_scan');
		foreach ($scan['names'] as &$entry) { $entry['found'] = []; $entry['seen'] = ''; }
		unset($entry);
		update_option('es_optimizer_content_scan', ['step' => 'code', 'posts' => 7654] + $scan);
		echo wp_json_encode(true);
	` );
	await page.goto( TAB );
	check( e, 'an unfinished check says so, and shows no list', ( await page.locator( '.es-optimizer-scan' ).innerText() ).includes( 'Not finished yet' ) && await page.locator( '.wp-list-table' ).count() === 0 );
	await axe( page, e, 'page with an unfinished check' );
	const notice = await press( page, 'Continue the check' );
	const parts = JSON.stringify( [ await rows( page, 'text' ), await rows( page, 'missing' ), await rows( page, 'unsure' ) ] );
	check( e, 'it goes on to the end, with the same result', notice.includes( 'The check is finished.' ) && parts === whole, [ notice, parts, whole ] );
	check( e, 'and does not read the content again', ( await page.locator( '.es-optimizer-scan' ).innerText() ).includes( 'content read: 7,654.' ) );
}

const STEPS = [ firstCheck, visitors, usedIn, pluginReturns, continued ];

async function run( e, launcher ) {
	reset();
	const ids = plant();
	check( e, 'the site is prepared', Array.isArray( ids ) && ids.length === PAGES.length, ids );
	await browse( 'content', e, launcher, STEPS, { ids } );

	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'content',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
