<?php
/**
 * Tests for what the left-behind names mean: the search of the installed code, the test on a public page, and the lists.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/content-code.php on small plugins in a temporary folder.
 */
final class ContentCodeTest extends EsOptimizerTestCase {

	/**
	 * Folder with the plugins.
	 *
	 * @var string
	 */
	private $folder;

	/**
	 * Create the folder.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->folder = sys_get_temp_dir() . '/es-optimizer-content-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->folder );
		$GLOBALS['es_optimizer_test']['viewable'] = array( 'page', 'post' );
	}

	/**
	 * Remove the folder.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$this->remove( $this->folder );
		parent::tearDown();
	}

	/**
	 * Remove a folder with everything in it.
	 *
	 * @param string $path Folder.
	 * @return void
	 */
	private function remove( string $path ): void {
		foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $name ) {
			// The folder is one that the test created.
			// nosemgrep: php.lang.security.unlink-use.unlink-use
			is_dir( "$path/$name" ) && ! is_link( "$path/$name" ) ? $this->remove( "$path/$name" ) : unlink( "$path/$name" );
		}

		rmdir( $path );
	}

	/**
	 * Write a plugin, and describe it as a source.
	 *
	 * @param string                $slug      Folder.
	 * @param array<string, string> $files     Contents by path.
	 * @param bool                  $is_active Whether it is active.
	 * @return array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string} Source.
	 */
	private function plugin( string $slug, array $files, bool $is_active = true ): array {
		foreach ( $files as $file => $code ) {
			$full = "{$this->folder}/$slug/$file";
			is_dir( dirname( $full ) ) || mkdir( dirname( $full ), 0777, true );
			file_put_contents( $full, $code );
		}

		return array( 'type' => 'plugin', 'slug' => $slug, 'name' => ucfirst( $slug ), 'active' => $is_active, 'keys' => array(), 'path' => "{$this->folder}/$slug" );
	}

	/**
	 * Build the entry of a name.
	 *
	 * @param string               $name  Shortcode, or block with its first part.
	 * @param array<string, mixed> $more  Other values.
	 * @return array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string} Entry.
	 */
	private static function entry( string $name, array $more = array() ): array {
		$is_block = str_contains( $name, '/' );

		return $more + array( 'kind' => $is_block ? 'block' : 'shortcode', 'name' => $name, 'look' => $is_block ? 'missing' : 'certain', 'sample' => '', 'count' => 1, 'published' => 1, 'places' => array( '4' ), 'found' => array(), 'seen' => '' );
	}

	/**
	 * Build a scan that has read the content.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries.
	 * @param string                           $step    Next step.
	 * @return array<string, mixed> Scan.
	 */
	private static function scan( array $entries, string $step = 'code' ): array {
		$keys = array_map( static fn ( array $entry ): string => $entry['kind'] . ':' . $entry['name'], $entries );

		return array( 'step' => $step, 'names' => array_combine( $keys, $entries ) ) + es_optimizer_content_new_scan( 'a' );
	}

	/**
	 * Search one plugin for one name.
	 *
	 * @param string $name Name.
	 * @param string $file File name.
	 * @param string $code Code.
	 * @return int How sure it is that the code provides the name.
	 */
	private function level( string $name, string $file, string $code ): int {
		$source = $this->plugin( 'sample', array( $file => $code ) );
		$wanted = array( 'shortcode' => array(), 'block' => array() );
		$wanted[ str_contains( $name, '/' ) ? 'block' : 'shortcode' ]['key'] = $name;
		$found = es_optimizer_content_search_code( $source['path'], $wanted );
		$this->remove( $source['path'] );
		$this->assertTrue( $found['is_complete'] );

		return $found['levels']['key'] ?? 0;
	}

	/**
	 * Code with a shortcode.
	 *
	 * @return array<string, array{0: int, 1: string}> How sure it is that the code provides old_form, and the code.
	 */
	public static function shortcode_code(): array {
		return array(
			'registered'                 => array( 2, "<?php add_shortcode( 'old_form', 'a' );" ),
			'registered on two lines'    => array( 2, "<?php \\add_shortcode(\n\t\"old_form\",\n\t'a' );" ),
			'registered and named'       => array( 2, "<?php \$a = 'old_form'; add_shortcode('old_form','a');" ),
			'named, with a loop'         => array( 1, "<?php foreach ( array( 'old_form' => 'a' ) as \$b => \$c ) { add_shortcode( \$b, \$c ); }" ),
			'named, and another is added' => array( 1, "<?php \$a = \"old_form\"; add_shortcode( 'new_form', 'a' );" ),
			'named, and none is added'   => array( 0, "<?php \$a = 'old_form';" ),
			'part of another name'       => array( 0, "<?php add_shortcode( 'old_form_2', 'a' ); add_shortcode( 'my_old_form', 'a' );" ),
			'not quoted'                 => array( 0, "<?php add_shortcode( 'a', 'b' ); // The old_form is gone." ),
			'taken away'                 => array( 1, "<?php remove_shortcode( 'old_form' ); add_shortcode( 'a', 'b' );" ),
		);
	}

	/**
	 * The code says how sure it is that a plugin provides a shortcode.
	 *
	 * @param int    $level Level.
	 * @param string $code  Code.
	 * @return void
	 */
	#[DataProvider( 'shortcode_code' )]
	public function test_shortcodes_in_code( int $level, string $code ): void {
		$this->assertSame( $level, $this->level( 'old_form', 'inc/a.php', $code ) );
		$this->assertSame( 0, $this->level( 'old_form', 'a.js', $code ), 'JavaScript cannot add a shortcode.' );
	}

	/**
	 * Code with a block.
	 *
	 * @return array<string, array{0: int, 1: string, 2: string}> How sure it is that the code provides old/form, the file, and the code.
	 */
	public static function block_code(): array {
		return array(
			'registered in PHP'            => array( 2, 'a.php', "<?php register_block_type( 'old/form', array() );" ),
			'registered from a folder'     => array( 2, 'build/block.json', "{\n\t\"apiVersion\": 3,\n\t\"name\": \"old/form\"\n}" ),
			'registered in JavaScript'     => array( 2, 'a.js', "registerBlockType( 'old/form', {} );" ),
			'in shortened JavaScript'      => array( 2, 'a.js', '(0,e.registerBlockType)("old/form",{title:"a"})' ),
			'data within JavaScript'       => array( 2, 'a.js', "const e=JSON.parse('{\"name\":\"old/form\",\"title\":\"a\"}');" ),
			'with an escaped slash'        => array( 2, 'a.json', '{"name":"old\/form"}' ),
			'named beside others'          => array( 2, 'a.js', 'registerBlockType("old/card",{});const a={name:"old/form"}' ),
			'named in PHP'                 => array( 1, 'a.php', "<?php \$a = 'old/form';" ),
			'named with an escaped slash'  => array( 1, 'a.js', '{"parent":"old\/form"}' ),
			'named in a template text'     => array( 1, 'a.js', 'x(`old/form`)' ),
			'the first part in PHP'        => array( 1, 'a.php', "<?php register_block_type( 'old/' . \$name );" ),
			'the first part and a name'    => array( 1, 'a.js', 'registerBlockType(`old/${name}`)' ),
			'the first part, PHP variable' => array( 1, 'a.php', '<?php register_block_type( "old/{$name}" ); register_block_type( "old/$name" );' ),
			'the first part beside others' => array( 1, 'a.js', 'registerBlockType("old/card",{});b("old/"+c)' ),
			'another name'                 => array( 0, 'a.js', 'registerBlockType("old/form-2",{});registerBlockType("my-old/form",{})' ),
			'without quotes'               => array( 0, 'a.js', '// See old/form.' ),
			'in a file of another kind'    => array( 0, 'a.txt', "registerBlockType( 'old/form' )" ),
		);
	}

	/**
	 * The code says how sure it is that a plugin provides a block.
	 *
	 * @param int    $level Level.
	 * @param string $file  File name.
	 * @param string $code  Code.
	 * @return void
	 */
	#[DataProvider( 'block_code' )]
	public function test_blocks_in_code( int $level, string $file, string $code ): void {
		$this->assertSame( $level, $this->level( 'old/form', $file, $code ) );
	}

	/**
	 * The best evidence of all files counts, and code that could not be searched in time is reported.
	 *
	 * @return void
	 */
	public function test_evidence_of_several_files(): void {
		$source = $this->plugin( 'sample', array(
			'a.php'             => "<?php \$a = 'old_form';",
			'b.php'             => "<?php add_shortcode( 'old_form', 'a' );",
			'c.php'             => "<?php \$a = array( 'old_form', 'year' );",
			'd.js'              => 'x="old/form"',
			'node_modules/e.js' => 'registerBlockType("gone/map",{})',
			'f.js'              => 'registerBlockType("old/card",{})',
		) );
		$wanted = array(
			'shortcode' => array( 'shortcode:old_form' => 'old_form', 'shortcode:year' => 'year', 'shortcode:other' => 'other' ),
			'block'     => array( 'block:old/form' => 'old/form', 'block:gone/map' => 'gone/map' ),
		);

		$this->assertEquals( array( 'levels' => array( 'shortcode:old_form' => 2, 'shortcode:year' => 1, 'block:old/form' => 2 ), 'is_complete' => true ), es_optimizer_content_search_code( $source['path'], $wanted ) );
		$this->assertSame( array( 'levels' => array(), 'is_complete' => false ), es_optimizer_content_search_code( $source['path'], $wanted, 0.0 ) );
		$this->assertSame( array( 'levels' => array(), 'is_complete' => true ), es_optimizer_content_search_code( $source['path'] . '/none', $wanted ) );
	}

	/**
	 * A block that one file registers and others that other files name belong to the same plugin.
	 *
	 * @return void
	 */
	public function test_blocks_of_several_files(): void {
		$source = $this->plugin( 'sample', array( 'a.js' => 'registerBlockType("old/form",{})', 'b.js' => 'registerBlockType("new/card",{})', 'c.js' => 'x="old/map"' ) );
		$wanted = array( 'shortcode' => array(), 'block' => array( 'a' => 'old/form', 'b' => 'old/map', 'c' => 'gone/map' ) );

		$this->assertSame( array( 'a' => 2, 'b' => 2 ), es_optimizer_content_search_code( $source['path'], $wanted )['levels'] );

		$names = array( 'a' => self::entry( 'old_form' ), 'b' => self::entry( 'old/form' ) );
		$this->assertSame( array( 'a' => 'old_form' ), es_optimizer_content_pick_names( $names, 'shortcode' ) );
		$this->assertSame( array( 'b' => 'old/form' ), es_optimizer_content_pick_names( $names, 'block' ) );
	}

	/**
	 * A plugin whose folder is a link is searched like any other.
	 *
	 * Windows lets only administrators create links. There the folder itself stands in for its link; CI runs on Linux.
	 *
	 * @return void
	 */
	public function test_linked_plugin(): void {
		$path = $this->plugin( 'sample', array( 'a.php' => "<?php add_shortcode( 'old_form', 'a' );" ) )['path'];

		if ( 'Windows' !== PHP_OS_FAMILY ) {
			symlink( $path, $this->folder . '/linked' );
			$path = $this->folder . '/linked';
		}

		$this->assertSame( array( 'a' => 2 ), es_optimizer_content_search_code( $path, array( 'shortcode' => array( 'a' => 'old_form' ), 'block' => array() ) )['levels'] );
	}

	/**
	 * Each step searches one plugin, and the last one leads to the public pages.
	 *
	 * @return void
	 */
	public function test_search_steps(): void {
		$sources = array(
			$this->plugin( 'forms', array( 'a.php' => "<?php add_shortcode( 'old_form', 'a' );" ), false ),
			$this->plugin( 'others', array( 'a.php' => "<?php \$a = 'old_form'; add_shortcode( \$b, 'a' );", 'a.js' => '"old/"' ) ),
		);
		$scan    = self::scan( array( self::entry( 'old_form' ), self::entry( 'old/form' ), self::entry( 'gone_form' ) ) );

		$this->assertTrue( es_optimizer_content_search_source( $scan, $sources ) );
		$this->assertSame( array( 'code', 1 ), array( $scan['step'], $scan['after'] ) );
		$this->assertSame( array( array( 'plugin:forms' => 2 ), array(), array() ), array_column( $scan['names'], 'found' ) );

		$this->assertTrue( es_optimizer_content_search_source( $scan, $sources ) );
		$this->assertSame( array( array( 'plugin:forms' => 2, 'plugin:others' => 1 ), array( 'plugin:others' => 1 ), array() ), array_column( $scan['names'], 'found' ) );
		$this->assertSame( array( 'code', 2, 0 ), array( $scan['step'], $scan['after'], $scan['unsearched'] ) );

		$this->assertTrue( es_optimizer_content_search_source( $scan, $sources ) );
		$this->assertSame( array( 'pages', 0 ), array( $scan['step'], $scan['after'] ) );

		$late = self::scan( array( self::entry( 'old_form' ) ) );
		es_optimizer_content_search_source( $late, $sources, 0.0 );
		es_optimizer_content_search_source( $late, $sources, 0.0 );
		$this->assertSame( array( 2, 2, array() ), array( $late['after'], $late['unsearched'], $late['names']['shortcode:old_form']['found'] ) );

		$empty = self::scan( array() );
		es_optimizer_content_search_source( $empty, $sources );
		$this->assertSame( array( 'pages', 0 ), array( $empty['step'], $empty['after'] ), 'Without a name, no code is read.' );
	}

	/**
	 * WordPress itself is not searched: it knows its own names.
	 *
	 * @return void
	 */
	public function test_sources(): void {
		$GLOBALS['es_optimizer_test']['plugins'] = array( 'forms/forms.php' => array( 'Name' => 'Forms' ) );
		$this->assertSame( array( 'forms' ), array_column( es_optimizer_content_get_sources(), 'slug' ) );
		$this->assertSame( array( 0 ), array_keys( es_optimizer_content_get_sources() ) );
	}

	/**
	 * A plugin that goes, comes, or changes its state changes the signature; its name does not.
	 *
	 * @return void
	 */
	public function test_signature(): void {
		$one   = array( 'type' => 'plugin', 'slug' => 'a', 'name' => 'A', 'active' => true, 'keys' => array(), 'path' => '/a' );
		$two   = array( 'slug' => 'b' ) + $one;
		$first = es_optimizer_content_get_signature( array( $one, $two ) );

		$this->assertSame( $first, es_optimizer_content_get_signature( array( array( 'name' => 'New' ) + $one, $two ) ) );

		foreach ( array( array( $one ), array( array( 'active' => false ) + $one, $two ), array( array( 'type' => 'theme' ) + $one, $two ), array( array( 'slug' => 'c' ) + $one, $two ) ) as $sources ) {
			$this->assertNotSame( $first, es_optimizer_content_get_signature( $sources ) );
		}
	}

	/**
	 * What each name means, by what it looks like, where the code has it, and whether its text was on a page.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>}> List, and the entry; 'sleeping' is not active.
	 */
	public static function meanings(): array {
		return array(
			'nowhere in the code'                   => array( 'text', self::entry( 'form' ) ),
			'nowhere, and seen'                     => array( 'text', self::entry( 'form', array( 'seen' => 'yes' ) ) ),
			'nowhere, and not seen'                 => array( 'unsure', self::entry( 'form', array( 'seen' => 'no' ) ) ),
			'registered by active code'             => array( '', self::entry( 'form', array( 'found' => array( 'plugin:active' => 2 ) ) ) ),
			'registered by active code, and seen'   => array( '', self::entry( 'form', array( 'found' => array( 'plugin:active' => 2 ), 'seen' => 'yes' ) ) ),
			'named by active code'                  => array( 'unsure', self::entry( 'form', array( 'found' => array( 'plugin:active' => 1, 'plugin:sleeping' => 2 ) ) ) ),
			'named by active code, and seen'        => array( 'text', self::entry( 'form', array( 'found' => array( 'plugin:active' => 1 ), 'seen' => 'yes' ) ) ),
			'registered by code that is not active' => array( 'text', self::entry( 'form', array( 'found' => array( 'plugin:sleeping' => 2 ) ) ) ),
			'a word'                                => array( 'unsure', self::entry( 'form', array( 'look' => 'word' ) ) ),
			'a word that sleeping code names'       => array( 'unsure', self::entry( 'form', array( 'look' => 'word', 'found' => array( 'plugin:sleeping' => 1 ) ) ) ),
			'a word that sleeping code registers'   => array( 'text', self::entry( 'form', array( 'look' => 'word', 'found' => array( 'plugin:sleeping' => 2 ) ) ) ),
			'a word that active code registers'     => array( '', self::entry( 'form', array( 'look' => 'word', 'found' => array( 'plugin:active' => 2 ) ) ) ),
			'a block drawn by the server'           => array( 'missing', self::entry( 'old/form', array( 'found' => array( 'plugin:sleeping' => 2 ) ) ) ),
			'a block with its contents'             => array( 'saved', self::entry( 'old/form', array( 'look' => 'saved' ) ) ),
			'a block that active code names'        => array( 'unsure', self::entry( 'old/form', array( 'found' => array( 'plugin:active' => 1 ) ) ) ),
			'a block that active code registers'    => array( '', self::entry( 'old/form', array( 'found' => array( 'plugin:active' => 2 ) ) ) ),
		);
	}

	/**
	 * Each name goes on the list it belongs on.
	 *
	 * @param string               $list  List.
	 * @param array<string, mixed> $entry Entry.
	 * @return void
	 */
	#[DataProvider( 'meanings' )]
	public function test_lists( string $list, array $entry ): void {
		$this->assertSame( $list, es_optimizer_content_judge( $entry, array( 'plugin:active', 'theme:active' ) ) );

		$sources = array(
			array( 'type' => 'plugin', 'slug' => 'active', 'name' => 'Active', 'active' => true, 'keys' => array(), 'path' => '/a' ),
			array( 'type' => 'plugin', 'slug' => 'sleeping', 'name' => 'Sleeping', 'active' => false, 'keys' => array(), 'path' => '/b' ),
		);
		$this->assertSame( array( 'plugin:active' ), es_optimizer_content_get_active( $sources ) );
		$this->assertSame( 1, es_optimizer_content_get_level( array( 'plugin:active' => 2, 'plugin:sleeping' => 1 ), array( 'plugin:active' ), false ), 'Only what the others say.' );
		$lists = es_optimizer_content_get_lists( array( 'key' => $entry ), $sources );
		$this->assertSame( array( 'text', 'missing', 'saved', 'unsure' ), array_keys( $lists ) );
		$this->assertSame( '' === $list ? array() : array( $list => array( 'key' => $entry ) ), array_filter( $lists ) );

		$GLOBALS['es_optimizer_test']['shortcodes'] = array( 'form' );
		$GLOBALS['es_optimizer_test']['blocks']     = array( 'old/form' );
		$this->assertSame( array(), array_filter( es_optimizer_content_get_lists( array( 'key' => $entry ), $sources ) ), 'Its plugin is back.' );
	}

	/**
	 * The names in the most published places come first.
	 *
	 * @return void
	 */
	public function test_order(): void {
		$names = array(
			'a' => self::entry( 'form_b' ),
			'b' => self::entry( 'form_a' ),
			'c' => self::entry( 'form_c', array( 'count' => 9 ) ),
			'd' => self::entry( 'form_d', array( 'published' => 3 ) ),
			'e' => self::entry( 'form_e', array( 'published' => 0, 'count' => 99 ) ),
		);

		$this->assertSame( array( 'd', 'c', 'b', 'a', 'e' ), array_keys( es_optimizer_content_get_lists( $names, array() )['text'] ) );
	}

	/**
	 * Answer requests for pages.
	 *
	 * @param array<int, mixed> $pages Body, or whole answer, by post ID.
	 * @return void
	 */
	private static function answer( array $pages ): void {
		$GLOBALS['es_optimizer_test']['http'] = static function ( string $url ) use ( $pages ): mixed {
			$answer = $pages[ (int) substr( $url, strlen( 'https://site.example/?p=' ) ) ] ?? 404;

			return is_string( $answer ) ? array( 'response' => array( 'code' => 200 ), 'body' => $answer ) : $answer;
		};
	}

	/**
	 * Test the pages of a scan to the end.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries.
	 * @return array<string, string> What was seen, by name.
	 */
	private static function test_pages( array $entries ): array {
		$scan = self::scan( $entries, 'pages' );

		for ( $i = 0; 'pages' === $scan['step'] && $i < 50; $i++ ) {
			self::assertTrue( es_optimizer_content_test_page( $scan, array() ) );
		}

		self::assertSame( array( 'done', 0 ), array( $scan['step'], $scan['after'] ) );

		return array_column( $scan['names'], 'seen', 'name' );
	}

	/**
	 * One request tests every shortcode of a page; blocks and words are not tested.
	 *
	 * @return void
	 */
	public function test_shortcodes_on_a_page(): void {
		// WordPress reads the number 0 in place of a widget ID as the post shown at the moment.
		$GLOBALS['es_optimizer_test']['content_posts'] = array( 0 => array(), 4 => array(), 5 => array(), 6 => array() );
		self::answer( array( 4 => '<head><meta content="[hidden_form]"></head><body>A [old_form id="4"] and [other_form_2] and <!-- [hidden_form] --><script>["[hidden_form]"]</script></body>', 5 => '<body>[third_form]</body>' ) );

		$this->assertSame(
			array( 'old_form' => 'yes', 'other_form' => 'no', 'hidden_form' => 'no', 'old/form' => '', 'year' => '', 'third_form' => 'yes', 'widget_form' => '' ),
			self::test_pages(
				array(
					self::entry( 'old_form', array( 'places' => array( 'block-2', '4', '5' ) ) ),
					self::entry( 'other_form' ),
					self::entry( 'hidden_form' ),
					self::entry( 'old/form', array( 'found' => array( 'plugin:sleeping' => 2 ), 'places' => array( '6' ) ) ),
					self::entry( 'year', array( 'look' => 'word' ) ),
					self::entry( 'third_form', array( 'places' => array( '5' ) ) ),
					self::entry( 'widget_form', array( 'places' => array( 'block-2' ) ) ),
				)
			)
		);
		$this->assertSame( array( 'https://site.example/?p=4', 'https://site.example/?p=5' ), array_column( $GLOBALS['es_optimizer_test']['requests'], 0 ) );
		$this->assertSame(
			array( 'timeout' => 10.0, 'redirection' => 0, 'sslverify' => false, 'limit_response_size' => ES_SITE_OPTIMIZER_CONTENT_PAGE_BYTES, 'headers' => array( 'Cache-Control' => 'no-cache' ) ),
			$GLOBALS['es_optimizer_test']['requests'][0][1],
			'Like a visitor, without a login.'
		);
	}

	/**
	 * A page that visitors cannot open is not requested.
	 *
	 * @return void
	 */
	public function test_pages_that_are_not_public(): void {
		$GLOBALS['es_optimizer_test']['content_posts'] = array(
			1 => array( 'post_status' => 'draft' ),
			2 => array( 'post_password' => bin2hex( random_bytes( 4 ) ) ),
			3 => array( 'post_type' => 'wp_block' ),
			7 => array(),
		);
		self::answer( array( 7 => '<body>[old_form]</body>' ) );

		$this->assertSame( array( 'old_form' => 'yes' ), self::test_pages( array( self::entry( 'old_form', array( 'places' => array( '1', '2', '3', '99', '7' ) ) ) ) ) );
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['requests'] );
		$this->assertSame( array( 'old_form' => '' ), self::test_pages( array( self::entry( 'old_form', array( 'places' => array( '1', '2', '3' ) ) ) ) ) );

		$GLOBALS['es_optimizer_test']['permalink'] = 'https://other.example/page/';
		$this->assertSame( array( 'old_form' => '' ), self::test_pages( array( self::entry( 'old_form', array( 'places' => array( '7' ) ) ) ) ) );
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['requests'], 'Another site is not asked.' );
	}

	/**
	 * An answer that is no page proves nothing, and no answer at all ends the test.
	 *
	 * @return void
	 */
	public function test_answers_that_cannot_be_judged(): void {
		$GLOBALS['es_optimizer_test']['content_posts'] = array( 4 => array(), 5 => array() );
		$entries = array( self::entry( 'old_form' ), self::entry( 'new_form', array( 'places' => array( '5' ) ) ) );
		$large   = str_repeat( 'a', ES_SITE_OPTIMIZER_CONTENT_PAGE_BYTES );

		foreach ( array( 'not found' => 404, 'error' => 500, 'elsewhere' => array( 'response' => array( 'code' => 302 ), 'headers' => array( 'location' => 'https://site.example/login' ), 'body' => '[old_form]' ), 'too long' => $large, 'empty' => '', 'only a head' => '<head><title>[old_form]</title></head>' ) as $case => $answer ) {
			$GLOBALS['es_optimizer_test']['requests'] = array();
			self::answer( array( 4 => $answer, 5 => '<body>[new_form]</body>' ) );
			$this->assertSame( array( 'old_form' => '', 'new_form' => 'yes' ), self::test_pages( $entries ), $case );
			$this->assertCount( 2, $GLOBALS['es_optimizer_test']['requests'], $case );
		}

		$GLOBALS['es_optimizer_test']['requests'] = array();
		self::answer( array( 4 => new WP_Error( 'http_request_failed', 'No answer' ) ) );
		$this->assertSame( array( 'old_form' => '', 'new_form' => '' ), self::test_pages( $entries ) );
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['requests'] );
		$this->assertNull( es_optimizer_content_ask( 'https://site.example/?p=4' ) );
	}
}
