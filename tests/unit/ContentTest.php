<?php
/**
 * Tests for the check for left-behind shortcodes and blocks: what counts as one, which content is read, and how the scan is kept.
 *
 * The queries run on an SQLite database in memory.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/content.php.
 */
final class ContentTest extends EsOptimizerTestCase {

	/**
	 * Database.
	 *
	 * @var Es_Optimizer_Test_Sqlite
	 */
	private $database;

	/**
	 * Start with an empty database, and posts and pages as public types.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database  = new Es_Optimizer_Test_Sqlite();
		$GLOBALS['wpdb'] = $this->database;

		$GLOBALS['es_optimizer_test']['post_types'] = array(
			'post'       => 'Posts',
			'page'       => 'Pages',
			'attachment' => 'Media',
		);
	}

	/**
	 * Remove the database and the kept scan.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );

		foreach ( array( ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION, 'sidebars_widgets', 'widget_block', 'widget_text', 'widget_custom_html', 'widget_search' ) as $option ) {
			delete_option( $option );
		}

		parent::tearDown();
	}

	/**
	 * Write the names found in a text as "kind:name look".
	 *
	 * @param string $text Text.
	 * @return array<int, string> Names.
	 */
	private function find( string $text ): array {
		$found = es_optimizer_content_find_names( $text );
		$this->assertIsArray( $found );

		return array_map( static fn ( string $key, array $use ): string => $key . ' ' . $use['look'], array_keys( $found ), array_values( $found ) );
	}

	/**
	 * Texts with shortcodes that no plugin handles any more.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>}> Text and names.
	 */
	public static function shortcodes(): array {
		return array(
			'with settings'                  => array( 'Text [form id="4"] text', array( 'shortcode:form certain' ) ),
			'settings without quotes'        => array( 'Text [form id=4] text', array( 'shortcode:form certain' ) ),
			'settings with encoded quotes'   => array( 'Text [form id = &#8221;4&#8221;] text', array( 'shortcode:form certain' ) ),
			'settings on several lines'      => array( "Text [form\n\tid=\"4\"\n] text", array( 'shortcode:form certain' ) ),
			'capital letters and settings'   => array( 'Text [Form id="4"] text', array( 'shortcode:Form certain' ) ),
			'a digit first'                  => array( 'Text [3d-book id="4"] text', array( 'shortcode:3d-book certain' ) ),
			'a slash at the end'             => array( 'Text [form /] text', array( 'shortcode:form certain' ) ),
			'a slash right after the name'   => array( 'Text [form/] text', array( 'shortcode:form certain' ) ),
			'a slash after a quote'          => array( 'Text [form "4"/] text', array( 'shortcode:form certain' ) ),
			'with an end'                    => array( 'Text [b]bold[/b] text', array( 'shortcode:b certain' ) ),
			'with an underscore'             => array( 'Text [old_form] text', array( 'shortcode:old_form certain' ) ),
			'an underscore and a word'       => array( 'Text [old_form small] text', array( 'shortcode:old_form certain' ) ),
			'alone in a paragraph'           => array( '<p>Text</p><p class="a">[sitemap]</p><p>Text</p>', array( 'shortcode:sitemap certain' ) ),
			'alone on a line'                => array( "Text\n [sitemap]&nbsp;\nText", array( 'shortcode:sitemap certain' ) ),
			'alone at the start'             => array( "[faq]\nText", array( 'shortcode:faq certain' ) ),
			'alone at the end'               => array( "Text\n[faq]", array( 'shortcode:faq certain' ) ),
			'alone in a styled element'      => array( '<p><strong>[sitemap]</strong></p>', array( 'shortcode:sitemap certain' ) ),
			'two beside each other'          => array( '<p>[row][column]</p>', array( 'shortcode:row certain', 'shortcode:column certain' ) ),
			'in the address of a link'       => array( '<a href="[old_link]">Text</a>', array( 'shortcode:old_link certain' ) ),
			'right after a letter'           => array( 'Text[form id="4"]', array( 'shortcode:form certain' ) ),
			'one bracket too many'           => array( 'Text [[form id="4"] text', array( 'shortcode:form certain' ) ),
			'in the shortcode block'         => array( "<!-- wp:shortcode -->\nText [FAQ] text\n<!-- /wp:shortcode -->", array( 'shortcode:FAQ certain' ) ),
			'a word in the shortcode block'  => array( "<!-- wp:shortcode -->\nText [year] text\n<!-- /wp:shortcode -->", array( 'shortcode:year certain' ) ),
			'after one shown on purpose'     => array( 'Write [[old_form id="4"]], [gallery], and [form id="5"]', array( 'shortcode:form certain' ) ),
			'a space before the end'         => array( "Text\n  [sitemap ]  \nText", array( 'shortcode:sitemap certain' ) ),
			'a clear use after an unclear'   => array( 'The [form] and [form id="4"]', array( 'shortcode:form certain' ) ),
			'an unclear use after a clear'   => array( 'The [form id="4"] and [form]', array( 'shortcode:form certain' ) ),
			'a word in a sentence'           => array( 'In [year] text', array( 'shortcode:year word' ) ),
			'a word with a hyphen'           => array( 'In [current-year] text', array( 'shortcode:current-year word' ) ),
			'in the block and as a word'     => array( "<!-- wp:shortcode -->[year]<!-- /wp:shortcode -->\n<p>In [year] text</p>", array( 'shortcode:year certain' ) ),
			'a word, and the same with a tag' => array( 'In [year] text [other id="1"]', array( 'shortcode:year word', 'shortcode:other certain' ) ),
		);
	}

	/**
	 * Left-behind shortcodes are found, and a word that can be either is marked as such.
	 *
	 * @param string             $text  Text.
	 * @param array<int, string> $names Names.
	 * @return void
	 */
	#[DataProvider( 'shortcodes' )]
	public function test_shortcodes_are_found( string $text, array $names ): void {
		$this->assertSame( $names, $this->find( $text ) );
	}

	/**
	 * Texts without a left-behind shortcode.
	 *
	 * @return array<string, array{0: string}> Text.
	 */
	public static function normal_texts(): array {
		return array(
			'nothing'                       => array( '' ),
			'no brackets'                   => array( 'Text' ),
			'a shortcode that works'        => array( 'Text [gallery ids="1,2"] and [caption]a[/caption]' ),
			'a number'                      => array( 'Text [1] and [2024-01-01]' ),
			'dots'                          => array( 'Text [...] and [&hellip;]' ),
			'nothing inside'                => array( 'Text [] and [ ] and [ old_form ]' ),
			'shown on purpose'              => array( 'Write [[old_form id="4"]] or [[old_form]]' ),
			'an addition to a quotation'    => array( 'When [the] dog and [it]' ),
			'several words'                 => array( '<p>[click here]</p> and [and/or] and [note that x = 5]' ),
			'an address at the end'         => array( 'Text [see https://site.example/]' ),
			'a remark with a link'          => array( '<p>[see <a href="https://site.example">this page</a>]</p>' ),
			'capital letters'               => array( '<p>[Music]</p> and [YOUR_NAME] and [FAQ]' ),
			'a short word alone'            => array( '<p>[ok]</p>' ),
			'a link in Markdown'            => array( '[my_page](https://site.example/) and [page](x) and [my_page with words](x)' ),
			'an item in code'               => array( 'The value items[old_form] and items[year]' ),
			'a formula'                     => array( 'With \[x_1 = 2\] and \[form id="4"\]' ),
			'a setting without a name'      => array( 'Use a[id=4] and input[type="text"]' ),
			'code'                          => array( 'Use <code>[old_form]</code> or <pre class="a">[old_form id="4"]</pre>' ),
			'the code block'                => array( "<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>[old_form id=\"4\"]</code></pre>\n<!-- /wp:code -->" ),
			'a script and a style sheet'    => array( '<script>a = [old_form];</script><STYLE>a[old_form] { b: c }</STYLE>' ),
			'the settings of a known block' => array( '<!-- wp:paragraph {"text":"[old_form id=4]"} --><p>Text</p><!-- /wp:paragraph -->' ),
			'an end without a beginning'    => array( 'Text [/old_form]' ),
		);
	}

	/**
	 * Normal text, code examples, and shortcodes that work are no finds.
	 *
	 * @param string $text Text.
	 * @return void
	 */
	#[DataProvider( 'normal_texts' )]
	public function test_normal_text_is_left_out( string $text ): void {
		$this->assertSame( array(), $this->find( $text ) );
	}

	/**
	 * Texts with blocks.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>}> Text and names.
	 */
	public static function blocks(): array {
		return array(
			'drawn by the server'             => array( '<!-- wp:old/form /-->', array( 'block:old/form missing' ) ),
			'with settings'                   => array( '<!-- wp:old/form {"id":4,"a":{"b":"/"}} /-->', array( 'block:old/form missing' ) ),
			'with hyphens in the settings'    => array( '<!-- wp:old/form {"a":"b - c-d \u002d\u002d"} /-->', array( 'block:old/form missing' ) ),
			'empty, with a beginning and end' => array( "<!-- wp:old/form -->\n<!-- /wp:old/form -->", array( 'block:old/form missing' ) ),
			'with saved contents'             => array( "<!-- wp:old/card {\"a\":1} -->\n<div>Text</div>\n<!-- /wp:old/card -->", array( 'block:old/card saved' ) ),
			'around other blocks'             => array( '<!-- wp:old/card --><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --><!-- /wp:old/card -->', array( 'block:old/card saved' ) ),
			'inside another'                  => array( '<!-- wp:old/card --><!-- wp:old/form /--><!-- /wp:old/card -->', array( 'block:old/card saved', 'block:old/form missing' ) ),
			'followed by an end of another'   => array( '<!-- wp:old/card --><!-- /wp:old/cards -->', array( 'block:old/card saved' ) ),
			'once with and once without'      => array( '<!-- wp:old/card --><p>Text</p><!-- /wp:old/card --><!-- wp:old/card /-->', array( 'block:old/card missing' ) ),
			'once without and once with'      => array( '<!-- wp:old/card /--><!-- wp:old/card --><p>Text</p><!-- /wp:old/card -->', array( 'block:old/card missing' ) ),
			'of WordPress, but gone'          => array( '<!-- wp:table-of-contents /-->', array( 'block:core/table-of-contents missing' ) ),
			'of WordPress'                    => array( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --><!-- wp:group /-->', array() ),
			'another comment'                 => array( '<!-- wp:old/form-><!-- old/form /--><!--more-->', array() ),
			'beside a shortcode'              => array( '<!-- wp:old/form /--><p>[old_form]</p>', array( 'block:old/form missing', 'shortcode:old_form certain' ) ),
		);
	}

	/**
	 * Left-behind blocks are found, with what becomes of them on the page.
	 *
	 * @param string             $text  Text.
	 * @param array<int, string> $names Names.
	 * @return void
	 */
	#[DataProvider( 'blocks' )]
	public function test_blocks_are_found( string $text, array $names ): void {
		$this->assertSame( $names, $this->find( $text ) );
	}

	/**
	 * A find has the text that visitors see, shortened.
	 *
	 * @return void
	 */
	public function test_sample(): void {
		$this->assertSame(
			array(
				'kind'   => 'shortcode',
				'name'   => 'form',
				'look'   => 'certain',
				'sample' => '[form id="4" title="a b"]',
			),
			es_optimizer_content_find_names( "Text [[form id=\"4\"\n\ttitle=\"<b>a</b>  b\"] text" )['shortcode:form'] ?? null
		);
		$this->assertSame( '', es_optimizer_content_find_names( '<!-- wp:old/form /-->' )['block:old/form']['sample'] ?? null );
		$this->assertSame( '[' . str_repeat( 'é', 98 ) . ']', es_optimizer_content_shorten( '[' . str_repeat( 'é', 98 ) . ']' ) );
		$this->assertSame( '[' . str_repeat( 'é', 98 ) . '…', es_optimizer_content_shorten( '[' . str_repeat( 'é', 99 ) . ']' ) );
		$this->assertSame( '[a b="&#128512;"]', es_optimizer_content_shorten( '[a b="😀"]' ) );
	}

	/**
	 * A text that the patterns cannot handle is no proof of anything.
	 *
	 * @return void
	 */
	public function test_text_that_cannot_be_searched(): void {
		$limit = (string) ini_get( 'pcre.backtrack_limit' );
		ini_set( 'pcre.backtrack_limit', '1' );
		$blocks     = es_optimizer_content_find_names( '<!-- wp:old/form {"a":1} --> text' );
		$shortcodes = es_optimizer_content_find_names( '<p>A [form id="4"] text</p>' );
		ini_set( 'pcre.backtrack_limit', $limit );

		$this->assertNull( $blocks );
		$this->assertNull( $shortcodes );
	}

	/**
	 * Read posts until the step is over.
	 *
	 * @param string $step Step: 'published' or 'others'.
	 * @return array<string, mixed> Scan.
	 */
	private function read( string $step ): array {
		$scan         = es_optimizer_content_new_scan( 'a' );
		$scan['step'] = $step;

		while ( $step === $scan['step'] ) {
			$this->assertTrue( es_optimizer_content_read_posts( $scan ) );
		}

		$this->assertSame( 0, $scan['after'], 'The next step starts at its beginning.' );

		return $scan;
	}

	/**
	 * Published content is read first, and the trash, revisions, and uploads never.
	 *
	 * @return void
	 */
	public function test_which_posts_are_read(): void {
		$wanted = array();

		foreach ( array( 'post', 'page', 'wp_block', 'wp_navigation', 'attachment', 'revision', 'shop_order' ) as $type ) {
			foreach ( array( 'publish', 'draft', 'private', 'future', 'pending', 'trash', 'auto-draft', 'inherit' ) as $status ) {
				$wanted[ "$type $status" ] = $this->database->add_test_post( $type, $status, '[old_form id="1"]' );
			}
		}

		$ids = static fn ( array $types, array $statuses ): array => array_map( static fn ( string $key ): string => (string) $wanted[ $key ], array_merge( ...array_map( static fn ( string $type ): array => array_map( static fn ( string $status ): string => "$type $status", $statuses ), $types ) ) );

		$scan = $this->read( 'published' );
		$this->assertSame( 'others', $scan['step'] );
		$this->assertSame( 4, $scan['posts'] );
		$this->assertSame( $ids( array( 'post', 'page', 'wp_block', 'wp_navigation' ), array( 'publish' ) ), $scan['names']['shortcode:old_form']['places'] );
		$this->assertSame( array( 4, 4 ), array( $scan['names']['shortcode:old_form']['count'], $scan['names']['shortcode:old_form']['published'] ) );
		$this->assertSame( array( array( 'public' => true ), 'names' ), $GLOBALS['es_optimizer_test']['post_type_query'] );

		$scan = $this->read( 'others' );
		$this->assertSame( 'code', $scan['step'] );
		$this->assertSame( $ids( array( 'post', 'page', 'wp_block', 'wp_navigation' ), array( 'draft', 'private', 'future', 'pending' ) ), $scan['names']['shortcode:old_form']['places'] );
		$this->assertSame( array( 16, 0 ), array( $scan['names']['shortcode:old_form']['count'], $scan['names']['shortcode:old_form']['published'] ) );
	}

	/**
	 * The excerpt is searched too: shops show it as the short description.
	 *
	 * @return void
	 */
	public function test_excerpts_are_read(): void {
		$this->database->insert( 'wp_posts', array( 'post_type' => 'post', 'post_status' => 'publish', 'post_content' => 'Text', 'post_excerpt' => '[old_form]' ) );
		$this->assertSame( array( 'shortcode:old_form' ), array_keys( $this->read( 'published' )['names'] ) );
	}

	/**
	 * Only the templates of the active theme are in use.
	 *
	 * @return void
	 */
	public function test_templates_of_other_themes_are_left_out(): void {
		$own   = $this->database->add_test_post( 'wp_template', 'publish', '<!-- wp:old/form /-->' );
		$other = $this->database->add_test_post( 'wp_template_part', 'publish', '<!-- wp:old/form /-->' );
		$GLOBALS['es_optimizer_test']['template_themes'] = array( $own => 'child', $other => 'parent' );

		$scan = $this->read( 'published' );
		$this->assertSame( array( (string) $own ), $scan['names']['block:old/form']['places'] );
		$this->assertSame( 2, $scan['posts'] );
	}

	/**
	 * Posts are read in parts: as many as fit together, and a large one alone.
	 *
	 * @return void
	 */
	public function test_posts_are_read_in_parts(): void {
		$limit = ES_SITE_OPTIMIZER_CONTENT_BATCH_BYTES;
		$this->assertSame( array( 7 ), es_optimizer_content_split_first( array( 7 => 2 * $limit, 9 => 1 ) ) );
		$this->assertSame( array( 7, 9 ), es_optimizer_content_split_first( array( 7 => $limit - 1, 9 => 1, 12 => 1, 13 => 0 ) ) );
		$this->assertSame( array( 7 ), es_optimizer_content_split_first( array( 7 => 0 ) ) );

		for ( $i = 0; $i < ES_SITE_OPTIMIZER_CONTENT_BATCH_ROWS + 1; $i++ ) {
			$this->database->add_test_post( 'post', 'publish', '[old_form]' );
		}

		$this->assertSame( ES_SITE_OPTIMIZER_CONTENT_BATCH_ROWS + 1, $this->read( 'published' )['names']['shortcode:old_form']['count'] );
	}

	/**
	 * A post beyond the limit is counted, and not read.
	 *
	 * @return void
	 */
	public function test_post_that_is_too_large(): void {
		$this->database->add_test_post( 'post', 'publish', str_repeat( ' ', ES_SITE_OPTIMIZER_CONTENT_MAX_BYTES + 1 ) );
		$this->database->add_test_post( 'post', 'publish', '[old_form]' );

		$scan = $this->read( 'published' );
		$this->assertSame( array( 2, 1, 1 ), array( $scan['posts'], $scan['unread'], count( $scan['names'] ) ) );
		$this->assertCount( 1, array_filter( $this->database->queries, static fn ( string $query ): bool => str_contains( $query, 'post_content, post_excerpt' ) ), 'The large post is not fetched.' );
	}

	/**
	 * The lists keep so many names and places, and say that there are more.
	 *
	 * @return void
	 */
	public function test_limits_of_the_lists(): void {
		$scan = es_optimizer_content_new_scan( 'a' );
		$use  = static fn ( int $number ): array => (array) es_optimizer_content_find_names( "[form_$number]" );

		for ( $i = 1; $i <= ES_SITE_OPTIMIZER_CONTENT_MAX_NAMES; $i++ ) {
			es_optimizer_content_note( $scan, $use( $i ), '1', true );
		}

		$this->assertFalse( $scan['is_full'] );
		es_optimizer_content_note( $scan, $use( $i ), '1', true );
		$this->assertTrue( $scan['is_full'] );
		$this->assertCount( ES_SITE_OPTIMIZER_CONTENT_MAX_NAMES, $scan['names'] );
		es_optimizer_content_note( $scan, $use( $i ) + $use( 2 ), '2', true );
		$this->assertSame( 2, $scan['names']['shortcode:form_2']['count'], 'A name that is kept already is counted after one that has no room.' );

		for ( $i = 1; $i <= ES_SITE_OPTIMIZER_CONTENT_MAX_PLACES; $i++ ) {
			es_optimizer_content_note( $scan, $use( 1 ), (string) ( 100 + $i ), false );
		}

		$entry = $scan['names']['shortcode:form_1'];
		$this->assertCount( ES_SITE_OPTIMIZER_CONTENT_MAX_PLACES, $entry['places'] );
		$this->assertSame( array( '1', '101' ), array_slice( $entry['places'], 0, 2 ) );
		$this->assertSame( array( ES_SITE_OPTIMIZER_CONTENT_MAX_PLACES + 1, 1 ), array( $entry['count'], $entry['published'] ) );
	}

	/**
	 * One clear use settles what a name is, and gives the sample.
	 *
	 * @return void
	 */
	public function test_clear_use_wins(): void {
		$scan = es_optimizer_content_new_scan( 'a' );
		$note = static function ( string $text ) use ( &$scan ): array {
			es_optimizer_content_note( $scan, es_optimizer_content_find_names( $text ), '1', true );

			return array( $scan['names']['shortcode:year']['look'] ?? '', $scan['names']['shortcode:year']['sample'] ?? '', $scan['names']['block:old/card']['look'] ?? '' );
		};

		$this->assertSame( array( 'word', '[year]', '' ), $note( 'In [year] text' ) );
		$this->assertSame( array( 'certain', '[year a="1"]', 'saved' ), $note( '<!-- wp:old/card --><p>In [year a="1"] text</p><!-- /wp:old/card -->' ) );
		$this->assertSame( array( 'certain', '[year a="1"]', 'missing' ), $note( '<!-- wp:old/card /-->In [year a="2"] text' ) );
		$this->assertSame( array( 'certain', '[year a="1"]', 'missing' ), $note( '<!-- wp:old/card --><p>In [year] text</p><!-- /wp:old/card -->' ) );
		$this->assertSame( 0, $scan['unread'] );
		es_optimizer_content_note( $scan, null, '2', true );
		$this->assertSame( array( 1, 2 ), array( $scan['unread'], count( $scan['names'] ) ) );
	}

	/**
	 * Only the widgets that the site shows are read, and only those with free text.
	 *
	 * @return void
	 */
	public function test_widgets_are_read(): void {
		$areas = array(
			'wp_inactive_widgets' => array( 'block-9' ),
			'orphaned_widgets_1'  => array( 'block-9' ),
			'sidebar-1'           => array( 'block-2', 'text-3', 'search-2', 'block-77', 7 ),
			'footer'              => array( 'custom_html-4', 'my-text-3' ),
			'array_version'       => 3,
		);
		$this->assertSame( array(), es_optimizer_content_get_widgets(), 'A site without widget areas.' );
		update_option( 'sidebars_widgets', 'text' );
		$this->assertSame( array(), es_optimizer_content_get_widgets(), 'Something else in the option.' );
		update_option( 'sidebars_widgets', $areas );
		$this->assertSame( array( 'block-2', 'text-3', 'search-2', 'block-77', 'custom_html-4', 'my-text-3' ), es_optimizer_content_get_widgets() );
		update_option( 'widget_block', array( 2 => array( 'content' => '<!-- wp:old/form /-->' ), 9 => array( 'content' => '[unused_form]' ), '_multiwidget' => 1 ) );
		update_option( 'widget_text', array( 3 => array( 'title' => '[title_form]', 'text' => '[text_form]' ) ) );
		update_option( 'widget_custom_html', array( 4 => array( 'content' => '[html_form]' ) ) );
		update_option( 'widget_search', array( 2 => array( 'content' => '[search_form]', 'text' => '[search_form]' ) ) );

		$scan = es_optimizer_content_new_scan( 'a' );
		$this->assertSame( 'widgets', $scan['step'] );
		$this->assertTrue( es_optimizer_content_read_widgets( $scan ) );
		$this->assertSame( 'published', $scan['step'] );
		$this->assertSame(
			array(
				'block:old/form'      => array( 'block-2' ),
				'shortcode:text_form' => array( 'text-3' ),
				'shortcode:html_form' => array( 'custom_html-4' ),
			),
			array_map( static fn ( array $entry ): array => $entry['places'], $scan['names'] )
		);
		$this->assertSame( array( 1, 1, 1 ), array_column( $scan['names'], 'published' ) );
		$this->assertSame( array( 0, 0 ), array( $scan['posts'], $scan['unread'] ) );
		$this->assertSame( '', es_optimizer_content_widget_text( '12' ) );
	}

	/**
	 * A database that cannot be read ends the scan, which keeps what it has.
	 *
	 * @return void
	 */
	public function test_database_that_cannot_be_read(): void {
		$this->database->add_test_post( 'post', 'publish', '[old_form]' );
		$scan         = es_optimizer_content_new_scan( 'a' );
		$scan['step'] = 'published';

		foreach ( array( 'LENGTH(post_content)', 'post_content, post_excerpt' ) as $part ) {
			$this->database->failing = array( $part );
			$before                  = $scan;
			$this->assertFalse( es_optimizer_content_read_posts( $scan ) );
			$this->assertSame( $before, $scan );
			$this->assertSame( 'scan_failed', es_optimizer_content_scan( false ) );
			$this->assertSame( 'published', es_optimizer_content_get_scan()['step'] ?? '' );
		}

		$this->database->failing = array();
		unset( $GLOBALS['wpdb'] );
		$this->assertNull( es_optimizer_content_list_posts( true, 0 ) );
		$this->assertNull( es_optimizer_content_get_posts( array( 1 ) ) );
	}

	/**
	 * A scan that runs out of time goes on where it stopped, and finds the same as one without a stop.
	 *
	 * @return void
	 */
	public function test_scan_goes_on(): void {
		for ( $i = 0; $i < 3; $i++ ) {
			$this->database->add_test_post( 'post', 'draft', '[old_form]' );
			$this->database->add_test_post( 'page', 'publish', '<!-- wp:old/form /-->' );
		}

		$steps = array();
		$go_on = false;

		do {
			$how     = es_optimizer_content_scan( $go_on, 0.0 );
			$steps[] = es_optimizer_content_get_scan()['step'] ?? '';
			$go_on   = true;
		} while ( 'scan_paused' === $how && count( $steps ) < 20 );

		$this->assertSame( 'scanned', $how );
		$this->assertSame( array( 'published', 'published', 'others', 'others', 'code', 'pages', 'pages', 'pages', 'done' ), $steps );

		$parts = es_optimizer_content_get_scan();
		$this->assertSame( 'scanned', es_optimizer_content_scan( false ) );
		$whole = es_optimizer_content_get_scan();
		$this->assertNotNull( $whole );
		$this->assertSame( $whole['names'], $parts['names'] ?? null );
		$this->assertSame( array( 6, 0, 0, 0, false ), array( $whole['posts'], $whole['after'], $whole['unread'], $whole['unsearched'], $whole['is_full'] ) );
		$this->assertGreaterThan( time() - 60, $whole['time'] );
		$this->assertGreaterThan( 0.0, $whole['seconds'] );
		$this->assertLessThan( 60.0, $whole['seconds'] );

		$GLOBALS['es_optimizer_test']['fail_update'] = array( ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION );
		$this->assertSame( 'scan_failed', es_optimizer_content_scan( false ), 'The result could not be kept.' );
	}

	/**
	 * A finished scan, or one with other plugins, is not continued but begun again.
	 *
	 * @return void
	 */
	public function test_scan_that_cannot_go_on(): void {
		$signature = es_optimizer_content_get_signature( es_optimizer_content_get_sources() );
		$keep      = static function ( array $values ) use ( $signature ): void {
			es_optimizer_content_save_scan( $values + array( 'signature' => $signature, 'posts' => 70, 'seconds' => 50.0 ) + es_optimizer_content_new_scan( $signature ) );
		};
		$posts     = static fn (): int => es_optimizer_content_get_scan()['posts'] ?? -1;

		$keep( array( 'step' => 'others' ) );
		es_optimizer_content_scan( true );
		$this->assertSame( 70, $posts() );
		$this->assertGreaterThan( 50.0, es_optimizer_content_get_scan()['seconds'] ?? 0.0 );

		$keep( array( 'step' => 'done' ) );
		es_optimizer_content_scan( true );
		$this->assertSame( 0, $posts() );

		$keep( array( 'step' => 'others', 'signature' => 'other' ) );
		es_optimizer_content_scan( true );
		$this->assertSame( 0, $posts() );

		$keep( array( 'step' => 'others' ) );
		es_optimizer_content_scan( false );
		$this->assertSame( 0, $posts() );
	}

	/**
	 * Only one search runs at a time, and the lock is released.
	 *
	 * @return void
	 */
	public function test_one_scan_at_a_time(): void {
		es_optimizer_content_scan( false );
		$this->assertCount( 1, array_filter( $this->database->queries, static fn ( string $query ): bool => str_contains( $query, 'GET_LOCK' ) ) );
		$this->assertStringContainsString( 'RELEASE_LOCK', (string) end( $this->database->queries ) );

		delete_option( ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION );
		$database        = new wpdb();
		$database->var   = '0';
		$GLOBALS['wpdb'] = $database;
		$this->assertSame( 'busy', es_optimizer_content_scan( false ) );
		$this->assertNull( es_optimizer_content_get_scan() );
	}

	/**
	 * What is kept is read back as it was, and something else is no scan.
	 *
	 * @return void
	 */
	public function test_kept_scan(): void {
		$scan          = es_optimizer_content_new_scan( 'abc' );
		$scan['names'] = array(
			'shortcode:form' => array(
				'kind'      => 'shortcode',
				'name'      => 'form',
				'look'      => 'certain',
				'sample'    => '[form a="1"]',
				'count'     => 3,
				'published' => 2,
				'places'    => array( '4', 'block-2' ),
				'found'     => array( 'plugin:old' => 2 ),
				'seen'      => 'yes',
			),
		);
		$scan          = array( 'time' => 5, 'seconds' => 1.5, 'step' => 'pages', 'after' => 6, 'posts' => 7, 'unread' => 8, 'unsearched' => 9, 'is_full' => true ) + $scan;

		$this->assertTrue( es_optimizer_content_save_scan( $scan ) );
		$this->assertEquals( $scan, es_optimizer_content_get_scan() );
		$this->assertFalse( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION ] );

		foreach ( array( 'text', array(), array( 'names' => 'a', 'step' => 'done' ), array( 'names' => array(), 'step' => 'other' ), array( 'names' => array() ) ) as $other ) {
			update_option( ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION, $other );
			$this->assertNull( es_optimizer_content_get_scan() );
		}

		update_option( ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION, array( 'names' => array( 'text', array( 'kind' => 'block', 'name' => 'a/b', 'places' => 'x', 'found' => 'x', 'count' => array() ) ), 'step' => 'done', 'seconds' => 'x', 'is_full' => 1 ) );
		$kept = es_optimizer_content_get_scan();
		$this->assertSame( array( 'block:a/b' ), array_keys( $kept['names'] ?? array() ) );
		$this->assertSame( array( 'kind' => 'block', 'name' => 'a/b', 'look' => '', 'sample' => '', 'count' => 0, 'published' => 0, 'places' => array(), 'found' => array(), 'seen' => '' ), $kept['names']['block:a/b'] ?? null );
		$this->assertSame( array( 0.0, false, '' ), array( $kept['seconds'] ?? null, $kept['is_full'] ?? null, $kept['signature'] ?? null ) );

		update_option( ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION, array( 'names' => array( array( 'kind' => 'block', 'name' => 'a/b', 'places' => array( 3 => 7, 'x' => 'block-2' ), 'found' => array( 'plugin:a' => '2' ) ) ), 'step' => 'done' ) );
		$kept = es_optimizer_content_get_scan();
		$this->assertSame( array( '7', 'block-2' ), $kept['names']['block:a/b']['places'] ?? null );
		$this->assertSame( array( 'plugin:a' => 2 ), $kept['names']['block:a/b']['found'] ?? null );
		$this->assertSame( array( 0, 0, false ), array( $kept['time'] ?? null, $kept['posts'] ?? null, $kept['is_full'] ?? null ) );
	}
}
