<?php
/**
 * Tests for the Shortcodes & Blocks page: requests, notices, what is said about a check, the lists, and the places.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/content-page.php with the doubles from the bootstrap.
 */
final class ContentPageTest extends EsOptimizerTestCase {

	/**
	 * Address of the page, as the markup holds it.
	 */
	private const ADDRESS = 'https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=content';

	/**
	 * Two installed plugins, of which one is active, and posts and pages as post types.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['es_optimizer_test']['viewable']   = array( 'page', 'post' );
		$GLOBALS['es_optimizer_test']['post_types'] = array(
			'post' => 'Posts',
			'page' => 'Pages',
		);
	}

	/**
	 * Remove the request and the kept scan.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $_SERVER['REQUEST_METHOD'], $GLOBALS['wpdb'] );
		$_POST = array();
		delete_option( ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION );
		delete_option( 'widget_text' );
		delete_option( 'sidebars_widgets' );
		parent::tearDown();
	}

	/**
	 * Installed plugins: one that is active, one that is not.
	 *
	 * @return array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> Sources.
	 */
	private static function sources(): array {
		return array(
			array( 'type' => 'plugin', 'slug' => 'active', 'name' => 'Active & Co', 'active' => true, 'keys' => array(), 'path' => '/a' ),
			array( 'type' => 'plugin', 'slug' => 'sleeping', 'name' => 'Sleeping', 'active' => false, 'keys' => array(), 'path' => '/b' ),
		);
	}

	/**
	 * Build the entry of a name.
	 *
	 * @param string               $name Shortcode, or block with its first part.
	 * @param array<string, mixed> $more Other values.
	 * @return array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string} Entry.
	 */
	private static function entry( string $name, array $more = array() ): array {
		$is_block = str_contains( $name, '/' );

		return $more + array( 'kind' => $is_block ? 'block' : 'shortcode', 'name' => $name, 'look' => $is_block ? 'missing' : 'certain', 'sample' => '', 'count' => 1, 'published' => 1, 'places' => array( '4' ), 'found' => array(), 'seen' => '' );
	}

	/**
	 * Keep a finished scan.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries.
	 * @param array<string, mixed>             $others  Other parts of the scan.
	 * @return void
	 */
	private static function keep( array $entries = array(), array $others = array() ): void {
		$names = array();

		foreach ( $entries as $entry ) {
			$names[ $entry['kind'] . ':' . $entry['name'] ] = $entry;
		}

		$signature = es_optimizer_content_get_signature( es_optimizer_content_get_sources() );
		es_optimizer_content_save_scan( $others + array( 'step' => 'done', 'time' => 1700000000, 'posts' => 1234, 'seconds' => 2.345, 'names' => $names ) + es_optimizer_content_new_scan( $signature ) );
	}

	/**
	 * Post a form of the page.
	 *
	 * @param array<string, mixed> $fields Form fields.
	 * @return array<string, mixed>|null Query arguments of the address that follows, or null when the page is shown.
	 */
	private function post( array $fields ): ?array {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $fields;
		$url                       = es_optimizer_content_process_request();

		if ( null === $url ) {
			return null;
		}

		$this->assertStringStartsWith( 'https://site.example/wp-admin/options-general.php?', $url );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $found );

		return $found;
	}

	/**
	 * Post a form that stops the request, and get the message.
	 *
	 * @param mixed $action Action.
	 * @return string Message.
	 */
	private function die_message( mixed $action ): string {
		try {
			$this->post( array( 'es_optimizer_content_action' => $action ) );
		} catch ( Es_Optimizer_Test_Die $error ) {
			return $error->getMessage();
		}

		$this->fail( 'The request was not stopped.' );
	}

	/**
	 * Print the page.
	 *
	 * @param array<string, string> $args Query arguments.
	 * @return string Markup.
	 */
	private function page( array $args = array() ): string {
		$_GET = $args;
		$page = $this->capture( 'es_optimizer_content_render_tab' );
		$this->assert_elements_are_closed( $page );

		return $page;
	}

	/**
	 * Get the texts of the cells of the one list on a page.
	 *
	 * @param string $page Markup.
	 * @return array<int, array<int, string>> Texts by row.
	 */
	private static function cells( string $page ): array {
		$document = new DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="UTF-8">' . str_replace( '<br />', ' / ', $page ) );
		libxml_clear_errors();
		$rows = array();

		foreach ( $document->getElementsByTagName( 'tr' ) as $row ) {
			$cells = array_map( static fn ( DOMNode $cell ): string => trim( $cell->textContent ), iterator_to_array( $row->getElementsByTagName( 'td' ) ) );
			$rows  = array() === $cells ? $rows : array( ...$rows, array_values( $cells ) );
		}

		return $rows;
	}

	/**
	 * Nothing happens without the page's own form.
	 *
	 * @return void
	 */
	public function test_nothing_happens_without_the_form(): void {
		$this->assertNull( es_optimizer_content_process_request() );
		$this->assertNull( $this->post( array( 'es_optimizer_core_action' => 'scan' ) ) );

		$_POST                     = array( 'es_optimizer_content_action' => 'scan' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertNull( es_optimizer_content_process_request() );

		$this->page();
		$this->assertNull( es_optimizer_content_get_scan(), 'Opening the page starts no check.' );

		es_optimizer_add_settings_page();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-settings_page_es-optimizer-settings', 'es_optimizer_content_handle_request' ) );
	}

	/**
	 * A request needs the capability and the nonce, and an action of this page.
	 *
	 * @return void
	 */
	public function test_who_may_start_a_check(): void {
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'edit_others_posts' );
		$this->assertSame( 'You do not have sufficient permissions to check the content.', $this->die_message( 'scan' ) );
		$this->assertArrayNotHasKey( 'nonce_checked', array_filter( $GLOBALS['es_optimizer_test'] ) );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );

		foreach ( array( 'delete', array( 'scan' ), '' ) as $action ) {
			$this->assertSame( 'Unknown action.', $this->die_message( $action ) );
		}

		$GLOBALS['es_optimizer_test']['nonce_ok'] = false;
		$this->assertSame( 'The link you followed has expired.', $this->die_message( 'scan' ) );
		$this->assertSame( array( 'es_optimizer_content' ), array_unique( $GLOBALS['es_optimizer_test']['nonce_checked'] ) );
		$this->assertNull( es_optimizer_content_get_scan() );
	}

	/**
	 * A check leads back to the page. Only the button to go on keeps what was read before.
	 *
	 * @return void
	 */
	public function test_check_action(): void {
		$GLOBALS['wpdb'] = new Es_Optimizer_Test_Sqlite();
		$back            = array( 'page' => 'es-optimizer-settings', 'tab' => 'content', 'es_notice' => 'scanned' );

		$this->assertSame( $back, $this->post( array( 'es_optimizer_content_action' => 'scan' ) ) );
		$this->assertSame( 0, es_optimizer_content_get_scan()['posts'] ?? null );

		foreach ( array( 'scan_on' => 1234, 'scan' => 0 ) as $action => $posts ) {
			self::keep( array(), array( 'step' => 'others' ) );
			$this->assertSame( $back, $this->post( array( 'es_optimizer_content_action' => $action ) ) );
			$this->assertSame( $posts, es_optimizer_content_get_scan()['posts'] ?? null );
		}

		unset( $GLOBALS['wpdb'] );
		$this->assertSame( array_merge( $back, array( 'es_notice' => 'scan_failed' ) ), $this->post( array( 'es_optimizer_content_action' => 'scan' ) ) );
	}

	/**
	 * Notices, with their type.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> Code, type, and start of the text.
	 */
	public static function notices(): array {
		return array(
			'finished' => array( 'scanned', 'success', 'The check is finished.' ),
			'stopped'  => array( 'scan_paused', 'info', 'The check is not finished: it stopped to keep the request short. Continue it below.' ),
			'busy'     => array( 'busy', 'warning', 'Nothing was checked: another search of the installed code is running.' ),
			'failed'   => array( 'scan_failed', 'error', 'The check could not read the database, or could not keep its result.' ),
			'unknown'  => array( 'other', 'error', 'The check could not read the database, or could not keep its result.' ),
		);
	}

	/**
	 * The page says what became of a check.
	 *
	 * @param string $code Code.
	 * @param string $type Type.
	 * @param string $text Start of the text.
	 * @return void
	 */
	#[DataProvider( 'notices' )]
	public function test_notices( string $code, string $type, string $text ): void {
		$page = $this->page( array( 'es_notice' => $code ) );
		$this->assertMatchesRegularExpression( '~<div[^>]*class="[^"]*notice-' . $type . '\b[^>]*><p>' . preg_quote( $text, '~' ) . '~', $page );
		$this->assertStringNotContainsString( $text, $this->page() );
	}

	/**
	 * Before the first check, the page has one button and no list.
	 *
	 * @return void
	 */
	public function test_page_before_a_check(): void {
		$page = $this->page();

		$this->assertStringContainsString( '<p>The content of this site has not been checked yet.</p>', $page );
		$this->assertSame( 1, substr_count( $page, '<form method="post" action="' . self::ADDRESS . '"' ) );
		$this->assertStringContainsString( '<input type="hidden" name="_wpnonce" value="nonce-es_optimizer_content" /><input type="hidden" name="es_optimizer_content_action" value="scan"', $page );
		$this->assertStringContainsString( '</form><span class="description">Each click works for about 15 seconds at most.</span></div>', $page );
		$this->assertStringContainsString( 'value="Check the content"', $page );
		$this->assertStringNotContainsString( '<table', $page );
		$this->assertStringNotContainsString( 'Left-behind', $page );
		$this->assertStringContainsString( es_optimizer_content_get_help()['what'], $page );
		$this->assertStringContainsString( es_optimizer_content_get_help()['effect'], $page );
	}

	/**
	 * A check that stopped can go on, and shows no list before it is finished.
	 *
	 * @return void
	 */
	public function test_page_of_a_check_that_stopped(): void {
		self::keep( array( self::entry( 'old_form' ) ), array( 'step' => 'code' ) );
		$page = $this->page();

		$this->assertStringContainsString( 'Not finished yet; stopped ', $page );
		$this->assertStringContainsString( 'Posts, pages, and other content read so far: 1,234. Time so far: 2.35 seconds.', $page );
		$this->assertSame( 1, preg_match_all( '~name="es_optimizer_content_action" value="scan_on" />\s*<input[^>]*value="Continue the check"~', $page ) );
		$this->assertSame( 1, preg_match_all( '~name="es_optimizer_content_action" value="scan" />\s*<input[^>]*value="Check again from the start"~', $page ) );
		$this->assertStringNotContainsString( 'old_form', $page );
	}

	/**
	 * What is said about a finished check.
	 *
	 * @return void
	 */
	public function test_description_of_a_check(): void {
		$scan     = array( 'step' => 'done', 'time' => 1700000000, 'posts' => 1234, 'seconds' => 2.345 ) + es_optimizer_content_new_scan( 'a' );
		$describe = static fn ( array $values, bool $is_current = true ): array => array_slice( es_optimizer_content_describe_scan( $values + $scan, $is_current ), 1 );

		$this->assertSame( array( 'Checked ' . es_optimizer_autoload_format_time( 1700000000 ) . '. Posts, pages, and other content read: 1,234. Time: 2.35 seconds.' ), es_optimizer_content_describe_scan( $scan, true ) );
		$this->assertStringStartsWith( 'A plugin or theme was added, removed, activated, or deactivated since then.', $describe( array(), false )[0] );
		$this->assertSame( array( '1 post is too large to be read, so it was not checked.' ), $describe( array( 'unread' => 1 ) ) );
		$this->assertSame( array( '2 posts are too large to be read, so they were not checked.' ), $describe( array( 'unread' => 2 ) ) );
		$this->assertSame( array( 'The code of 1 plugin or theme could not be searched in full, so a name on the lists can still belong to it.' ), $describe( array( 'unsearched' => 1 ) ) );
		$this->assertSame( array( 'The check keeps 300 different names, and there are more. After you have dealt with these, check again for the others.' ), $describe( array( 'is_full' => true ) ) );
		$this->assertCount( 4, $describe( array( 'unread' => 3, 'unsearched' => 2, 'is_full' => true ), false ) );

		self::keep();
		$this->assertStringNotContainsString( 'since then', $this->page() );
		self::keep( array(), array( 'signature' => 'other' ) );
		$this->assertStringContainsString( 'since then', $this->page() );
		$this->assertStringNotContainsString( 'scan_on', $this->page() );
	}

	/**
	 * The first list with an entry opens, and each list says what its names mean.
	 *
	 * @return void
	 */
	public function test_lists_on_the_page(): void {
		self::keep( array( self::entry( 'old/form' ), self::entry( 'old/card', array( 'look' => 'saved' ) ), self::entry( 'form', array( 'look' => 'word' ) ) ) );
		$page = $this->page();

		foreach ( array( 'text' => 'Shown as text (0)', 'missing' => 'Missing from the page (1)', 'saved' => 'Still shown (1)', 'unsure' => 'Not certain (1)' ) as $view => $label ) {
			$this->assertStringContainsString( '<a href="' . self::ADDRESS . '&amp;view=' . $view . '"', $page );
			$this->assertStringContainsString( $label, $page );
		}

		foreach ( array( '' => 'old/form', 'missing' => 'old/form', 'saved' => 'old/card', 'unsure' => '[form]', 'other' => 'old/form' ) as $view => $name ) {
			$page = $this->page( array( 'view' => $view ) );
			$this->assertSame( array( $name ), array_map( static fn ( array $row ): string => explode( ' / ', $row[0] )[0], self::cells( $page ) ), $view );
			$this->assert_cells_name_their_columns( $page );
		}

		$this->assertStringContainsString( '<p>' . es_optimizer_content_groups()['saved']['about'] . '</p>', $this->page( array( 'view' => 'saved' ) ) );

		$page = $this->page( array( 'view' => 'text' ) );
		$this->assertStringContainsString( '<p>Nothing of this kind was found.</p>', $page );
		$this->assertStringNotContainsString( '<table', $page );
	}

	/**
	 * A row names the shortcode, shows one use of it, searches for it, and leads to its places.
	 *
	 * @return void
	 */
	public function test_row(): void {
		$this->assertSame( array( 'used', 'provider', 'tested', 'places' ), array_keys( es_optimizer_content_columns( 'text' ) ) );
		$this->assertSame( array( 'used', 'provider', 'places' ), array_keys( es_optimizer_content_columns( 'missing' ) ) );
		$this->assertSame( array( 'used', 'provider', 'places' ), array_keys( es_optimizer_content_columns( 'saved' ) ) );
		$this->assertSame( 'Reason', es_optimizer_content_columns( 'unsure' )['tested'] );

		$row  = fn ( array $entry, string $view ): string => $this->capture( static fn () => es_optimizer_content_render_row( $entry['kind'] . ':' . $entry['name'], $entry, es_optimizer_content_columns( $view ), self::sources() ) );
		$text = $row( self::entry( 'old_form', array( 'sample' => '[old_form id="<b>"]', 'count' => 1234, 'published' => 1100, 'found' => array( 'plugin:sleeping' => 2 ), 'seen' => 'yes' ) ), 'text' );

		$this->assertStringContainsString( '<strong>[old_form]</strong><br /><code>[old_form id=&quot;&lt;b&gt;&quot;]</code><br />', $text );
		$this->assertStringContainsString( 'https://www.google.com/search?q=' . rawurlencode( '"[old_form]" WordPress shortcode' ), str_replace( '+', '%20', $text ) );
		$this->assertStringContainsString( '<a href="' . self::ADDRESS . '&amp;item=' . es_optimizer_content_get_id( 'shortcode:old_form' ) . '">1,234 places<span class="screen-reader-text"> with [old_form]</span></a><br />Published: 1,100</td></tr>', $text );
		$this->assertStringContainsString( '>Sleeping (not active)</td>', $text );
		$this->assertStringContainsString( '>Visitors see its text</td>', $text );

		$block = $row( self::entry( 'old/form', array( 'sample' => 'old/form' ) ), 'missing' );
		$this->assertStringNotContainsString( '<code>', $block, 'A sample that is only the name says nothing more.' );
		$this->assertStringContainsString( rawurlencode( '"old/form" WordPress block' ), str_replace( '+', '%20', $block ) );
		$this->assertStringContainsString( '>1 place<', $block );
		$this->assertStringContainsString( '>No installed plugin or theme</td>', $block );
		$this->assertStringNotContainsString( 'Not tested', $block );
	}

	/**
	 * Each name has an address of its own.
	 *
	 * @return void
	 */
	public function test_id(): void {
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}$/', es_optimizer_content_get_id( 'shortcode:a' ) );
		$this->assertNotSame( es_optimizer_content_get_id( 'shortcode:a' ), es_optimizer_content_get_id( 'block:a' ) );
	}

	/**
	 * The plugins that register a name are listed; without one, those that have it in another way.
	 *
	 * @return void
	 */
	public function test_providers(): void {
		$sources = self::sources();
		$list    = static fn ( array $found ): string => es_optimizer_content_list_providers( $found, $sources );

		$this->assertSame( 'No installed plugin or theme', $list( array() ) );
		$this->assertSame( 'No installed plugin or theme', $list( array( 'plugin:removed' => 2 ) ) );
		$this->assertSame( 'Sleeping (not active)', $list( array( 'plugin:active' => 1, 'plugin:sleeping' => 2 ) ) );
		$this->assertSame( 'Active & Co, Sleeping (not active)', $list( array( 'plugin:sleeping' => 1, 'plugin:active' => 1 ) ) );

		foreach ( array( 'c', 'd', 'e', 'e2' ) as $slug ) {
			$sources[] = array( 'slug' => $slug, 'name' => strtoupper( $slug[0] ) ) + $sources[0];
		}

		$this->assertSame( 'C, D, E', es_optimizer_content_list_providers( array( 'plugin:c' => 1, 'plugin:d' => 1, 'plugin:e' => 1, 'plugin:e2' => 1 ), $sources ) );
		$this->assertSame( 'Active & Co, C, D, …', es_optimizer_content_list_providers( array( 'plugin:active' => 1, 'plugin:c' => 1, 'plugin:d' => 1, 'plugin:e' => 1 ), $sources ) );
	}

	/**
	 * The reason for a doubt is the one that applies.
	 *
	 * @return void
	 */
	public function test_doubts(): void {
		$doubt = static fn ( string $name, array $more ): string => es_optimizer_content_get_doubt( self::entry( $name, $more ), self::sources() );

		$this->assertSame( 'Its text was not on the page that was tested', $doubt( 'form', array( 'seen' => 'no', 'look' => 'word' ) ) );
		$this->assertSame( 'A single word in brackets, perhaps normal text', $doubt( 'form', array( 'look' => 'word', 'found' => array( 'plugin:active' => 1 ) ) ) );
		$this->assertSame( 'Not tested: it is on no public page, or the site did not answer', $doubt( 'form', array( 'found' => array( 'plugin:sleeping' => 1 ) ) ) );
		$this->assertSame( 'Active code has this name, and may add the shortcode only for visitors', $doubt( 'form', array( 'found' => array( 'plugin:active' => 1 ) ) ) );
		$this->assertSame( 'Active code has this name, and may add the block only in the editor', $doubt( 'old/form', array( 'found' => array( 'plugin:active' => 1 ) ) ) );
	}

	/**
	 * The places of a name are read again, with links to edit and to see them.
	 *
	 * @return void
	 */
	public function test_places(): void {
		$GLOBALS['es_optimizer_test']['not_editable']  = array( 6 );
		$GLOBALS['es_optimizer_test']['content_posts'] = array(
			4 => array( 'post_title' => 'Contact <em>us</em> & more', 'post_content' => 'Text [old_form id="4"]' ),
			5 => array( 'post_title' => ' <br> ', 'post_type' => 'post', 'post_status' => 'draft', 'post_excerpt' => '[old_form id="4"]' ),
			6 => array( 'post_type' => 'other', 'post_status' => 'custom', 'post_title' => 'Six', 'post_content' => '[old_form id="4"]' ),
			7 => array( 'post_title' => 'Seven', 'post_content' => 'Dealt with. [[old_form id="4"]]' ),
			8 => array( 'post_status' => 'trash', 'post_title' => 'Eight', 'post_content' => '[old_form id="4"]' ),
		);
		update_option( 'sidebars_widgets', array( 'sidebar-1' => array( 'text-3' ) ) );
		update_option( 'widget_text', array( 3 => array( 'title' => 'Form', 'text' => '[old_form id="4"]' ) ) );
		self::keep( array( self::entry( 'old_form', array( 'places' => array( '4', '5', '6', '7', '8', '99', 'text-3', 'text-9' ), 'count' => 8 ) ) ) );

		$page = $this->page( array( 'item' => es_optimizer_content_get_id( 'shortcode:old_form' ) ) );

		$this->assertStringContainsString( '<a href="' . self::ADDRESS . '">Back to the lists</a>', $page );
		$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">Places with [old_form]</h2>', $page );
		$this->assertStringContainsString( '<p>4 places do not use [old_form] any more, so they are not listed.</p>', $page );
		$this->assertStringNotContainsString( 'This list keeps', $page );
		$this->assertStringNotContainsString( 'es_optimizer_content_action', $page );
		$this->assert_cells_name_their_columns( $page );

		$edit = static fn ( int $id, string $title ): string => '<a href="https://site.example/wp-admin/post.php?post=' . $id . '&amp;action=edit">Edit<span class="screen-reader-text"> ' . $title . '</span></a>';
		$this->assertStringContainsString( '<strong>Contact us &amp; more</strong><br />' . $edit( 4, 'Contact us &amp; more' ) . ' | <a href="https://site.example/?p=4">View<span class="screen-reader-text"> Contact us &amp; more</span></a>', $page );
		$this->assertStringContainsString( '<strong>Without a title (ID 5)</strong><br />' . $edit( 5, 'Without a title (ID 5)' ) . '<button', $page );
		$this->assertStringContainsString( '<strong>Six</strong><br /><button', $page );
		$this->assertStringContainsString( '<strong>text-3</strong><br /><a href="https://site.example/wp-admin/widgets.php">Edit<span class="screen-reader-text"> text-3</span></a><button', $page );
		$this->assertSame( array( array( 'Page', 'Published' ), array( 'Post', 'Draft' ), array( 'other', 'custom' ), array( 'Widget', 'Shown' ) ), array_map( static fn ( array $row ): array => array_slice( $row, 1 ), self::cells( $page ) ) );
	}

	/**
	 * The page says when it does not list every place, and when none is left.
	 *
	 * @return void
	 */
	public function test_places_that_are_not_listed(): void {
		$GLOBALS['es_optimizer_test']['content_posts'] = array( 4 => array( 'post_content' => '<!-- wp:old/form /-->' ) );
		$item = array( 'item' => es_optimizer_content_get_id( 'block:old/form' ) );

		self::keep( array( self::entry( 'old/form', array( 'count' => 1200 ) ) ) );
		$page = $this->page( $item );
		$this->assertStringContainsString( '<p>This list keeps 1 of the 1,200 places found, the published ones first. After you have dealt with these, check again for the others.</p>', $page );
		$this->assertStringNotContainsString( 'any more', $page );

		$GLOBALS['es_optimizer_test']['content_posts'] = array( 4 => array( 'post_content' => '<!-- wp:paragraph -->' ) );
		self::keep( array( self::entry( 'old/form' ) ) );
		$page = $this->page( $item );
		$this->assertStringContainsString( '<p>1 place does not use old/form any more, so it is not listed.</p>', $page );
		$this->assertStringNotContainsString( '<table', $page );

		// A name that is not in the result leads to the lists.
		$this->assertStringContainsString( 'Left-behind shortcodes and blocks', $this->page( array( 'item' => 'ffffffffffffffff' ) ) );
	}
}
