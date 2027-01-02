/*
 * Browser test of the setting that turns off comments, on a disposable WordPress site, in Chromium, Firefox, and
 * WebKit: what visitors see with a block theme and a classic theme, the admin area, and that product reviews, order
 * notes, messages of Sensei LMS, and notes in the block editor go on working.
 * See tests/e2e/README.md for how to run it. The environment variables are described there.
 */
const { chromium, firefox, webkit } = require( '@playwright/test' );
const { BASE, check, wp, php, submitForm, axe, browse, pluginLogLines, runEngines } = require( './lib.js' );

const ADMIN = `${ BASE }/wp-admin`;
const TAB = `${ ADMIN }/options-general.php?page=es-optimizer-settings&tab=services`;
const THEME = wp( 'theme', 'list', '--status=active', '--field=name' );
const CLASSIC = 'twentytwentyone';
const HELPER = "WPMU_PLUGIN_DIR . '/es-e2e-comments.php'";
const OLD = 'ES-E2E words of an old comment';
const REVIEW = 'ES-E2E words of a review';

/** Remove the posts with their comments, the order, the helper plugin, and the settings, and go back to the theme. */
function reset() {
	wp( 'theme', 'activate', THEME );
	php( `
		if (is_file(${ HELPER })) { unlink(${ HELPER }); }
		foreach (get_posts(['post_type' => ['post', 'page', 'product', 'sensei_message'], 'post_status' => 'any', 'numberposts' => -1, 's' => 'ES-E2E comments']) as $post) { wp_delete_post($post->ID, true); }
		foreach (wc_get_orders(['billing_last_name' => 'es-e2e-comments', 'limit' => -1]) as $order) { $order->delete(true); }
		delete_option('es_optimizer_options');
		echo wp_json_encode(true);
	` );
}

/**
 * Add a post, a product, a message, and an order, each with a comment of its kind, and a helper plugin that opens
 * the classic edit screen for an address with "es-e2e-classic" and lets comments follow each other quickly.
 *
 * @return {unknown} IDs, addresses, and the site's answer to a list of its comments.
 */
function plant() {
	return php( `
		wp_mkdir_p(WPMU_PLUGIN_DIR);
		file_put_contents(${ HELPER }, '<?php add_filter("use_block_editor_for_post", fn ($use) => isset($_GET["es-e2e-classic"]) ? false : $use, 99); add_filter("comment_flood_filter", "__return_false", 99); add_action("init", fn () => remove_all_filters("check_comment_flood"), 99);');
		wp_set_current_user(1);
		$open    = ['post_title' => 'ES-E2E comments', 'post_status' => 'publish', 'comment_status' => 'open', 'ping_status' => 'open'];
		$post    = wp_insert_post($open + ['post_content' => '<!-- wp:paragraph --><p>Text of the post.</p><!-- /wp:paragraph --><!-- wp:latest-comments /-->']);
		$message = wp_insert_post($open + ['post_type' => 'sensei_message', 'post_content' => 'A question.']);
		update_post_meta($message, '_sender', 'admin');
		update_post_meta($message, '_receiver', 'admin');
		$product = new WC_Product_Simple();
		$product->set_name('ES-E2E comments');
		$product->set_regular_price('5');
		$product->set_reviews_allowed(true);
		$product->save();
		$ann    = ['comment_author' => 'Ann', 'comment_author_email' => 'ann@example.invalid', 'comment_approved' => 1];
		$old    = wp_insert_comment($ann + ['comment_post_ID' => $post, 'comment_content' => '${ OLD }']);
		$review = wp_insert_comment($ann + ['comment_post_ID' => $product->get_id(), 'comment_content' => '${ REVIEW }', 'comment_type' => 'review', 'comment_meta' => ['rating' => 5]]);
		$order  = wc_create_order();
		$order->set_billing_last_name('es-e2e-comments');
		$order->add_product($product);
		$order->save();
		echo wp_json_encode([
			'post' => $post, 'product' => $product->get_id(), 'message' => $message, 'order' => $order->get_id(), 'old' => $old, 'review' => $review,
			'postUrl' => get_permalink($post), 'productUrl' => get_permalink($product->get_id()), 'messageUrl' => get_permalink($message), 'orderUrl' => $order->get_edit_order_url(),
			'reviewsUrl' => admin_url('edit.php?post_type=product&page=product-reviews'),
			'feeds' => [get_feed_link('comments_rss2'), get_post_comments_feed_link($post), get_post_comments_feed_link($product->get_id()), get_feed_link()],
		]);
	` );
}

/**
 * Read all comments of a post from the database, whatever their type.
 *
 * @param {number} id Post ID.
 * @return {string[]} Type and text of each comment.
 */
function stored( id ) {
	return php( `global $wpdb; echo wp_json_encode(array_map(fn ($row) => $row->comment_type . ': ' . $row->comment_content, $wpdb->get_results($wpdb->prepare("SELECT comment_type, comment_content FROM {$wpdb->comments} WHERE comment_post_ID = %d ORDER BY comment_ID", ${ id }))));` );
}

/**
 * Switch the setting with its box on the settings page.
 *
 * @param {import('@playwright/test').Page} page Page of the administrator.
 * @param {boolean}                         on   Whether comments are to be off.
 */
async function turnOff( page, on ) {
	await page.goto( TAB );
	await page.locator( '#es_optimizer_field_disable_comments' ).setChecked( on );
	await submitForm( page, page.locator( '#submit' ) );
}

/**
 * Look at the post, the product, and the feeds as a visitor without a login.
 *
 * @param {import('@playwright/test').Browser} browser Browser.
 * @param {Object}                             site    What was planted.
 * @return {Promise<Object>} What the visitor sees.
 */
async function visit( browser, site ) {
	const context = await browser.newContext();
	try {
		const page = await context.newPage();
		await page.goto( site.postUrl );
		const post = await page.locator( 'body' ).innerText();
		const seen = {
			text: post.includes( 'Text of the post.' ),
			comment: post.includes( OLD ),
			form: await page.locator( '#commentform' ).count() > 0,
			word: /comment(?!s$)/i.test( post.replaceAll( 'ES-E2E comments', '' ) ),
		};
		await page.goto( site.productUrl );
		const product = await page.locator( 'body' ).evaluate( ( node ) => node.textContent );
		const feeds = await Promise.all( site.feeds.map( async ( address ) => ( await context.request.get( address ) ).status() ) );
		return { ...seen, review: product.includes( REVIEW ), feeds: feeds.join() };
	} finally {
		await context.close();
	}
}

/**
 * Look for comments in the admin area.
 *
 * @param {import('@playwright/test').Page} page Page of the administrator.
 * @param {number}                          id   ID of the post.
 * @return {Promise<Object>} What the administrator sees.
 */
async function lookAround( page, id ) {
	await page.goto( `${ ADMIN }/index.php` );
	await page.locator( '#dashboard_activity' ).waitFor( { state: 'attached' } );
	const seen = {
		menu: await page.locator( '#menu-comments' ).count() > 0,
		toolbar: await page.locator( '#wp-admin-bar-comments' ).count() > 0,
		latest: await page.locator( '#latest-comments' ).count() > 0,
		number: await page.locator( '#dashboard_right_now .comment-count' ).count() > 0,
	};
	await page.goto( `${ ADMIN }/edit.php` );
	seen.column = await page.locator( 'thead .column-comments' ).count() > 0;
	await page.goto( `${ ADMIN }/post.php?post=${ id }&action=edit&es-e2e-classic=1` );
	seen.box = await page.locator( '#commentsdiv' ).count() > 0;
	seen.discussion = await page.locator( '#comment_status' ).isChecked();
	return seen;
}

// 1. The box is on the Admin & Services tab, off at first, and says what stays.
async function form( { e, page } ) {
	php( "update_option('es_optimizer_options', ['heartbeat_control' => 1]); echo wp_json_encode(true);" );
	await page.goto( TAB );
	await page.locator( '#wpbody-content .wrap h2', { hasText: /^Comments$/ } ).waitFor();
	check( e, 'the setting is off at first', ! await page.locator( '#es_optimizer_field_disable_comments' ).isChecked() );
	const text = await page.locator( '#wpbody-content .wrap' ).innerText();
	check( e, 'the help says that nothing is deleted, and what goes on working', [ 'Nothing is deleted', 'Product reviews and order notes of WooCommerce' ].every( ( part ) => text.includes( part ) ) );
	await axe( page, e, 'Admin & Services' );
}

// 2. With the setting off, comments are everywhere: the later steps test something.
async function commentsOn( { e, page, context, state } ) {
	const seen = await visit( context.browser(), state );
	check( e, 'off: a visitor sees the comment, the form, the review, and the feeds', JSON.stringify( seen ) === JSON.stringify( { text: true, comment: true, form: true, word: true, review: true, feeds: '200,200,200,200' } ), seen );
	const admin = await lookAround( page, state.post );
	check( e, 'off: comments are in the menu, the toolbar, the dashboard, the list of posts, and the edit screen', Object.values( admin ).every( Boolean ), admin );
}

// 3. With the setting on, nothing of it is left for visitors, with a block theme and with a classic one.
async function visitorsSeeNone( { e, page, context, state } ) {
	await turnOff( page, true );
	const kept = php( 'echo wp_json_encode(array_keys(array_filter(es_optimizer_get_options())));' );
	check( e, 'saved, and the other settings are as before', kept.join() === 'heartbeat_control,disable_comments', kept );

	const expected = JSON.stringify( { text: true, comment: false, form: false, word: false, review: true, feeds: '404,404,200,200' } );
	const block = await visit( context.browser(), state );
	check( e, `on: a visitor sees the post without a word about comments (${ THEME })`, JSON.stringify( block ) === expected, block );
	wp( 'theme', 'activate', CLASSIC );
	const classic = await visit( context.browser(), state );
	check( e, `on: so does a visitor with a classic theme (${ CLASSIC })`, JSON.stringify( classic ) === expected, classic );
	wp( 'theme', 'activate', THEME );

	const sent = await context.request.post( `${ BASE }/wp-comments-post.php`, { form: { comment_post_ID: String( state.post ), comment: 'ES-E2E words of a new comment' } } );
	check( e, 'on: a comment that is sent anyway is refused', sent.status() === 403 && stored( state.post ).length === 1, sent.status() );
}

// Whether a post is open for comments and for pingbacks, as it is stored.
function status( id ) {
	return php( `$post = get_post(${ id }); echo wp_json_encode($post->comment_status . ',' . $post->ping_status);` );
}

// 4. The admin area has no comments either, and editing a post does not close it for comments for good.
async function adminSeesNone( { e, page, state } ) {
	const admin = await lookAround( page, state.post );
	check( e, 'on: the admin area shows no comments, and the Discussion box stays', JSON.stringify( admin ) === JSON.stringify( { menu: false, toolbar: false, latest: false, number: false, column: false, box: false, discussion: true } ), admin );

	await submitForm( page, page.locator( '#publish' ) );
	check( e, 'on: a post saved on the classic edit screen stays open for later', status( state.post ) === 'open,open', status( state.post ) );
	await page.goto( `${ ADMIN }/edit.php?s=ES-E2E` );
	const row = page.locator( `#post-${ state.post }` );
	await row.hover();
	await row.locator( 'button.editinline' ).click();
	await Promise.all( [ page.waitForResponse( ( response ) => response.url().includes( 'admin-ajax.php' ) && ( response.request().postData() || '' ).includes( 'inline-save' ) ), page.locator( `#edit-${ state.post } .save` ).click() ] );
	check( e, 'on: so does one saved with Quick Edit', status( state.post ) === 'open,open', status( state.post ) );

	await page.goto( `${ ADMIN }/edit-comments.php` );
	check( e, 'on: the old comments can still be opened by their address', ( await page.locator( '#the-comment-list' ).innerText() ).includes( OLD ) );
}

// 5. Reviews, order notes, messages of Sensei LMS, and notes in the block editor go on working.
async function othersGoOn( { e, page, state } ) {
	await page.goto( state.productUrl );
	const sent = await page.request.post( `${ BASE }/wp-comments-post.php`, { form: { comment_post_ID: String( state.product ), comment: 'ES-E2E words of a new review', rating: '4' } } );
	check( e, 'on: a product takes a new review', sent.ok() && stored( state.product ).join() === `review: ${ REVIEW },review: ES-E2E words of a new review`, stored( state.product ) );

	await page.goto( state.reviewsUrl );
	const reviews = page.locator( '#the-comment-list' );
	check( e, "on: WooCommerce's page lists the reviews", ( await reviews.innerText() ).includes( REVIEW ) );
	await page.locator( `#cb-select-${ state.review }` ).check();
	await page.locator( '#bulk-action-selector-top' ).selectOption( 'unapprove' );
	await submitForm( page, page.locator( '#doaction' ) );
	const waits = php( `echo wp_json_encode(get_comment(${ state.review })->comment_approved);` );
	check( e, 'on: a review can be held back there', waits === '0', waits );
	php( `echo wp_json_encode(wp_set_comment_status(${ state.review }, 'approve'));` );

	await page.goto( state.orderUrl );
	await page.locator( '#add_order_note' ).fill( 'ES-E2E words of an order note' );
	await page.locator( 'button.add_note' ).click();
	await page.locator( '#woocommerce-order-notes .note_content', { hasText: 'ES-E2E words of an order note' } ).waitFor();
	check( e, 'on: an order takes a note', stored( state.order ).includes( 'order_note: ES-E2E words of an order note' ), stored( state.order ) );

	await page.goto( state.messageUrl );
	await page.locator( '#commentform #comment' ).fill( 'ES-E2E words of an answer' );
	await submitForm( page, page.locator( '#commentform [type="submit"]' ) );
	check( e, 'on: a message of Sensei LMS takes an answer, and shows it', ( await page.locator( 'body' ).innerText() ).includes( 'ES-E2E words of an answer' ) && stored( state.message ).length === 1, stored( state.message ) );

	await page.goto( `${ ADMIN }/post.php?post=${ state.post }&action=edit` );
	await page.waitForFunction( () => typeof globalThis.wp?.apiFetch === 'function' );
	const notes = await page.evaluate( async ( post ) => {
		await globalThis.wp.apiFetch( { path: '/wp/v2/comments', method: 'POST', data: { post, content: 'ES-E2E words of a note', type: 'note', status: 'hold' } } );
		return globalThis.wp.apiFetch( { path: `/wp/v2/comments?post=${ post }&type=note&status=all&context=edit` } );
	}, state.post );
	check( e, 'on: the block editor saves a note and lists it', notes.length === 1 && notes[ 0 ].content.raw === 'ES-E2E words of a note', notes );
}

// 6. With the setting off again, everything is back as it was.
async function allBack( { e, page, context, state } ) {
	await turnOff( page, false );
	const seen = await visit( context.browser(), state );
	check( e, 'off again: the old comment, the form, and the feeds are back', JSON.stringify( seen ) === JSON.stringify( { text: true, comment: true, form: true, word: true, review: true, feeds: '200,200,200,200' } ), seen );
	const admin = await lookAround( page, state.post );
	check( e, 'off again: so are the places in the admin area', Object.values( admin ).every( Boolean ), admin );
}

const STEPS = [ form, commentsOn, visitorsSeeNone, adminSeesNone, othersGoOn, allBack ];

async function run( e, launcher ) {
	reset();
	const planted = plant();
	check( e, 'the site is prepared', planted.post > 0 && planted.old > 0 && planted.review > 0 && planted.order > 0, planted );
	await browse( 'comments', e, launcher, STEPS, planted );
	const pluginLines = pluginLogLines();
	check( e, 'no PHP notice from the plugin in debug.log', pluginLines.length === 0, pluginLines.slice( 0, 3 ) );
	reset();
}

runEngines(
	'comments',
	[
		[ 'chromium', chromium ],
		[ 'firefox', firefox ],
		[ 'webkit', webkit ],
	],
	run,
	reset,
);
