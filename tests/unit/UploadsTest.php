<?php
/**
 * Tests for the uploads scan: which files are listed, how a scan goes on, and what may be deleted.
 *
 * The samples hold plain, harmless code.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/uploads-rules.php and includes/uploads.php on a real folder.
 */
final class UploadsTest extends EsOptimizerTestCase {

	/**
	 * PHP code that does something, as far as the scan can tell.
	 */
	private const CODE = "<?php\necho 'sample';\n";

	/**
	 * Uploads folder of the test.
	 *
	 * @var string
	 */
	private string $folder = '';

	/**
	 * Create an empty uploads folder.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->folder = sys_get_temp_dir() . '/es-optimizer-uploads-' . getmypid() . '/files';
		mkdir( $this->folder, 0777, true );
		$GLOBALS['es_optimizer_test']['uploads'] = $this->folder;
	}

	/**
	 * Remove the folder.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$this->remove( dirname( $this->folder ) );
		parent::tearDown();
	}

	/**
	 * Remove a folder with everything in it. A link is removed, not followed.
	 *
	 * @param string $path Folder.
	 * @return void
	 */
	private function remove( string $path ): void {
		foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $name ) {
			$inner = $path . '/' . $name;
			// The folder is one that the test created.
			// nosemgrep: php.lang.security.unlink-use.unlink-use
			is_dir( $inner ) && ! is_link( $inner ) ? $this->remove( $inner ) : unlink( $inner );
		}

		rmdir( $path );
	}

	/**
	 * Write a file into the uploads folder.
	 *
	 * @param string $path     Path in the folder.
	 * @param string $contents Contents.
	 * @return string Full path.
	 */
	private function write( string $path, string $contents ): string {
		$full = $this->folder . '/' . $path;

		if ( ! is_dir( dirname( $full ) ) ) {
			mkdir( dirname( $full ), 0777, true );
		}

		file_put_contents( $full, $contents );
		clearstatcache();

		return $full;
	}

	/**
	 * Check a file the way the scan does.
	 *
	 * @param string $name     File name.
	 * @param string $contents Contents.
	 * @return string Group and reason, or an empty string for a file that is not listed.
	 */
	private function check( string $name, string $contents ): string {
		$found = es_optimizer_uploads_check_file( $this->write( $name, $contents ), $name );

		return null === $found ? '' : $found['group'] . ':' . $found['reason'];
	}

	/**
	 * Scan to the end, and return the listed paths with their groups.
	 *
	 * @return array<string, string> Group by path.
	 */
	private function listed(): array {
		$this->assertTrue( es_optimizer_uploads_scan( false ) );
		$listed = array_column( es_optimizer_uploads_get_scan()['found'], 'group', 'path' );
		ksort( $listed );

		return $listed;
	}

	/**
	 * Names and what they say about a file.
	 *
	 * @return array<string, array{0: string, 1: string}> Name, and the expected group and reason.
	 */
	public static function nameProvider(): array {
		return array(
			'PHP'                       => array( 'a.php', 'server:server_code' ),
			'PHP in capitals'           => array( 'A.PHP', 'server:server_code' ),
			'old PHP ending'            => array( 'a.php5', 'server:server_code' ),
			'PHP archive'               => array( 'a.phar', 'server:server_code' ),
			'shell script'              => array( 'run.sh', 'server:server_code' ),
			'only an ending'            => array( '.php', 'server:server_code' ),
			'two endings'               => array( 'photo.php.jpg', 'hidden:double_ending' ),
			'two endings, numbered'     => array( 'photo.PHP7.jpg', 'hidden:double_ending' ),
			'php inside a word'         => array( 'photo.phpbb.jpg', '' ),
			'php without a dot'         => array( 'php.jpg', '' ),
			'language code'             => array( 'messages.pl.json', '' ),
			'dot at the end'            => array( 'a.jpg.', 'hidden:odd_name' ),
			'space at the end'          => array( 'a.php ', 'hidden:odd_name' ),
			'new line'                  => array( "a\n.jpg", 'hidden:odd_name' ),
			'reversed text'             => array( "photo\u{202E}gpj.exe", 'hidden:odd_name' ),
			'zero-width character'      => array( "a\u{200B}.jpg", 'hidden:odd_name' ),
			'other alphabets'           => array( 'Фото-写真.jpg', '' ),
			'name that is not UTF-8'    => array( "M\xFCnchen.jpg", '' ),
			'Apache rules'              => array( '.htaccess', 'rules:rules' ),
			'PHP rules'                 => array( '.User.ini', 'rules:rules' ),
			'other settings file'       => array( 'settings.ini', '' ),
			'web page'                  => array( 'page.html', 'visitors:visitors' ),
			'program'                   => array( 'setup.exe', 'visitors:visitors' ),
			'database copy'             => array( 'dump.sql', 'private:private' ),
			'image list of Windows'     => array( 'Thumbs.db', '' ),
			'other database'            => array( 'shop.db', 'private:private' ),
			'environment file'          => array( '.env', 'private:private' ),
			'environment file, variant' => array( '.env.production', 'private:private' ),
			'copy of the settings'      => array( 'wp-config.txt', 'private:private' ),
			'editor copy'               => array( 'notes.txt~', 'private:private' ),
			'error log'                 => array( 'error_log', 'private:private' ),
			'backup archive'            => array( 'site-backup-2026.zip', 'private:private' ),
			'compressed database copy'  => array( 'shop.sql.gz', 'private:private' ),
			'archive to download'       => array( 'theme.zip', '' ),
			'archive of the site'       => array( 'WordPress-2026-05-01.tar.gz', 'private:private' ),
			'archive of a plugin'       => array( 'wordpress-importer.zip', '' ),
			'word that contains backup' => array( 'mybackupplan.zip', '' ),
			'picture of a backup'       => array( 'backup.jpg', '' ),
			'image'                     => array( 'photo.jpg', '' ),
			'no ending'                 => array( 'LICENSE', '' ),
		);
	}

	/**
	 * The name alone says whether a file is worth a look.
	 *
	 * @param string $name     File name.
	 * @param string $expected Group and reason, or an empty string.
	 * @return void
	 */
	#[DataProvider( 'nameProvider' )]
	public function test_names( string $name, string $expected ): void {
		$found = es_optimizer_uploads_check_name( $name );

		$this->assertSame( $expected, null === $found ? '' : $found['group'] . ':' . $found['reason'] );
	}

	/**
	 * PHP files, and whether they do something.
	 *
	 * @return array<string, array{0: string, 1: bool}> Contents, and whether the file is listed.
	 */
	public static function phpProvider(): array {
		return array(
			'code'                              => array( self::CODE, true ),
			'empty'                             => array( '', false ),
			'spaces only'                       => array( " \n", false ),
			'silence is golden'                 => array( "<?php\n// Silence is golden.\n", false ),
			'byte order mark'                   => array( "\xEF\xBB\xBF<?php\n# Quiet", false ),
			'block comment and closing tag'     => array( "<?php\n/* Two\n * lines */\n?>\n", false ),
			'comment only, no line end'         => array( '<?php // Quiet', false ),
			'opening tag only'                  => array( '<?php', false ),
			'closing tag in a comment'          => array( "<?php // Quiet ?><b>shown</b><?php\necho 1;", true ),
			'code after a block comment'        => array( '<?php /* Quiet */ echo 1;', true ),
			'attribute, not a comment'          => array( "<?php\n#[Example]\nfunction a() {}", true ),
			'guard only'                        => array( "<?php\ndefined( 'ABSPATH' ) || exit;\n", false ),
			'guard, then code'                  => array( "<?php\ndefined( 'ABSPATH' ) || exit;\necho 1;", true ),
			'guard with mixed quotes'           => array( "<?php\ndefined( 'ABSPATH\" ) || exit;\n", true ),
			'ends at once, then data'           => array( "<?php exit(0); ?>\n{\"a\":1}", false ),
			'ends with a message'               => array( "<?php die( 'No access' );\necho 1;", false ),
			'ends with a message that runs'     => array( '<?php die( "{$_GET[1]}" );', true ),
			'ends with a call'                  => array( '<?php die( phpinfo() );', true ),
			'ends only sometimes'               => array( '<?php exit or phpinfo();', true ),
			'ends with a closing tag'           => array( "<?php\nexit ?>data", false ),
			'function named like it'            => array( '<?php exit_now();', true ),
			'text without PHP'                  => array( 'Hello', true ),
			'text before PHP'                   => array( 'Hello <?php exit;', true ),
		);
	}

	/**
	 * A PHP file that does nothing is left out: it protects its folder, or keeps data behind an exit.
	 *
	 * @param string $contents Contents.
	 * @param bool   $listed   Whether the file is listed.
	 * @return void
	 */
	#[DataProvider( 'phpProvider' )]
	public function test_php_that_does_nothing_is_left_out( string $contents, bool $listed ): void {
		$this->assertSame( $listed ? 'server:server_code' : '', $this->check( 'index.php', $contents ) );
	}

	/**
	 * Only the start of a PHP file is read, so a long one that starts quietly is listed all the same.
	 *
	 * @return void
	 */
	public function test_long_quiet_php_is_listed(): void {
		$this->assertSame( '', $this->check( 'fits.php', '<?php /*' . str_repeat( 'x', 4096 - 10 ) . '*/' ) );
		$this->assertSame( 'server:server_code', $this->check( 'spaces.php', '<?php ' . str_repeat( ' ', 5000 ) . 'echo 1;' ) );
		$this->assertSame( 'server:server_code', $this->check( 'blank.php', str_repeat( ' ', 5000 ) . '<?php echo 1;' ) );
		$this->assertSame( 'server:server_code', $this->check( 'quiet.phar', '<?php exit;' ), 'A PHP archive holds more than its first lines.' );
		$this->assertSame( 'server:server_code', $this->check( 'quiet.sh', '' ), 'Only PHP is read this way.' );
	}

	/**
	 * Rules for Apache, and whether the file is listed.
	 *
	 * @return array<string, array{0: string, 1: bool}> Contents, and whether the file is listed.
	 */
	public static function rulesProvider(): array {
		return array(
			'empty'                 => array( '', false ),
			'deny, old and new'     => array( "# No access\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\r\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n", false ),
			'PHP off'               => array( "php_flag engine off\nOptions -Indexes -ExecCGI\nRemoveHandler .php\nSetHandler none", false ),
			'no access to PHP'      => array( "RewriteEngine On\nRewriteRule \\.php$ - [F,L]", false ),
			'PHP on for images'     => array( "Deny from all\nAddType application/x-httpd-php .jpg", true ),
			'PHP by handler'        => array( 'SetHandler application/x-httpd-php', true ),
			'PHP on'                => array( 'php_flag engine on', true ),
			'sends visitors away'   => array( "RewriteEngine On\nRewriteRule .* https://example.com/ [R,L]", true ),
			'runs programs'         => array( 'Options +ExecCGI', true ),
			'loads a file'          => array( 'php_value auto_prepend_file photo.jpg', true ),
			'rule after a comment'  => array( "# Deny from all \\\nAddHandler php .jpg", false ),
			'rule on two lines'     => array( "Add\\\nHandler php .jpg", true ),
		);
	}

	/**
	 * An .htaccess file is left out when it only denies access or switches something off.
	 *
	 * @param string $contents Contents.
	 * @param bool   $listed   Whether the file is listed.
	 * @return void
	 */
	#[DataProvider( 'rulesProvider' )]
	public function test_rules_that_only_deny_are_left_out( string $contents, bool $listed ): void {
		$this->assertSame( $listed ? 'rules:rules' : '', $this->check( '.htaccess', $contents ) );
		$this->assertSame( 'rules:rules', $this->check( '.user.ini', $contents ), 'Every rule file for PHP is listed.' );
	}

	/**
	 * A blank index page keeps a server from listing the folder; any other page is listed.
	 *
	 * @return void
	 */
	public function test_blank_index_pages_are_left_out(): void {
		$this->assertSame( '', $this->check( 'index.html', '' ) );
		$this->assertSame( '', $this->check( 'Index.HTM', '<!DOCTYPE html><html><head><title></title></head><body bgcolor="#fff"><!-- Quiet --></body></html>' ) );
		$this->assertSame( 'visitors:visitors', $this->check( 'other.html', '' ) );
		$this->assertSame( '', $this->check( 'index.html', str_repeat( 'x', 512 ) ) );
		$this->assertSame( 'visitors:visitors', $this->check( 'index.html', str_repeat( 'x', 513 ) ) );

		foreach ( array( '<script>1</script>', '<body onload = "a()">', '<a href="/">x</a>', '<META http-equiv="refresh">', '<head2>' ) as $page ) {
			$this->assertSame( 'visitors:visitors', $this->check( 'index.html', $page ) );
		}

		$this->assertSame( 'hidden:code', $this->check( 'index.html', '<?php echo 1;' ), 'PHP code in a page is the more important reason.' );
	}

	/**
	 * Contents of files, and what they say.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> Name, contents, and the expected group and reason.
	 */
	public static function contentsProvider(): array {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg"%s';

		return array(
			'image'                       => array( 'a.jpg', "\xFF\xD8\xFF\xE0 photo", '' ),
			'code in an image'            => array( 'a.jpg', "\xFF\xD8\xFF\xE0" . self::CODE, 'hidden:code' ),
			'code in capitals'            => array( 'a.gif', 'GIF89a<?PHP echo 1;', 'hidden:code' ),
			'short tag with code'         => array( 'a.png', 'PNG<?=$abcdefg;', 'hidden:code' ),
			'short tag by chance'         => array( 'a.png', "PNG<?=\$\x01\x02\x03\x04\x05\x06", '' ),
			'PHP archive as an image'     => array( 'a.png', 'PNG __HALT_COMPILER (); ?>', 'hidden:code' ),
			'code in a file without type' => array( 'cache', self::CODE, 'hidden:code' ),
			'XML is not PHP'              => array( 'feed.xml', '<?xml version="1.0"?><a/>', '' ),
			'name of the tag'             => array( 'notes.txt', 'Start with <?phpx', '' ),
			'code in an archive'          => array( 'theme.zip', 'PK' . self::CODE, '' ),
			'private key'                 => array( 'server.pem', "-----BEGIN RSA PRIVATE KEY-----\nabc", 'private:private_key' ),
			'public certificate'          => array( 'server.pem', "-----BEGIN CERTIFICATE-----\nabc", '' ),
			'plain SVG'                   => array( 'a.svg', sprintf( $svg, '><path d="M0 0"/></svg>' ), '' ),
			'SVG with a script'           => array( 'a.svg', sprintf( $svg, '><script>1</script></svg>' ), 'visitors:svg_script' ),
			'SVG with a named script'     => array( 'A.SVG', sprintf( $svg, '><svg:script>1</svg:script></svg>' ), 'visitors:svg_script' ),
			'SVG with an event'           => array( 'a.svg', sprintf( $svg, " \nonLoad='a()'/>" ), 'visitors:svg_script' ),
			'SVG with a script address'   => array( 'a.svg', sprintf( $svg, '><a href="JavaScript:a()"/></svg>' ), 'visitors:svg_script' ),
			'SVG with an entity'          => array( 'a.svg', '<!DOCTYPE svg [<!ENTITY a "b">]>', 'visitors:svg_script' ),
			'script tag in another image' => array( 'a.jpg', '<script>1</script>', '' ),
			'empty file'                  => array( 'a.jpg', '', '' ),
		);
	}

	/**
	 * The contents say what the name does not.
	 *
	 * @param string $name     File name.
	 * @param string $contents Contents.
	 * @param string $expected Group and reason, or an empty string.
	 * @return void
	 */
	#[DataProvider( 'contentsProvider' )]
	public function test_contents( string $name, string $contents, string $expected ): void {
		$this->assertSame( $expected, $this->check( $name, $contents ) );
	}

	/**
	 * Code is found at the start and at the end of a large file, also across the border of what is read.
	 *
	 * @return void
	 */
	public function test_both_ends_of_a_large_file_are_read(): void {
		$at = function ( int $before, int $after ): ?int {
			$path = $this->write( 'large.jpg', str_repeat( 'x', $before ) . '<?php echo 1;' . str_repeat( 'x', $after ) );

			return es_optimizer_uploads_check_contents( $path, 'jpg' )['offset'] ?? null;
		};

		$this->assertSame( 0, $at( 0, 300000 ) );
		$this->assertSame( 65000, $at( 65000, 300000 ) );
		$this->assertNull( $at( 150000, 150000 ), 'The middle of a large file is not read.' );
		$this->assertSame( 300000, $at( 300000, 0 ) );
		$this->assertSame( 65533, $at( 65533, 10 ), 'Across the border of the two parts.' );
		$this->assertSame( 300000 - 65523, $at( 300000 - 65523, 65523 ), 'The last 64 KB start exactly here.' );
		$this->assertNull( $at( 300000 - 65523, 65524 ) );
	}

	/**
	 * An SVG image is read as a whole.
	 *
	 * @return void
	 */
	public function test_a_whole_svg_is_read(): void {
		$path = $this->write( 'map.svg', '<svg>' . str_repeat( ' ', 200000 ) . '<script>' . str_repeat( ' ', 200000 ) );

		$this->assertSame( 200005, es_optimizer_uploads_check_contents( $path, 'svg' )['offset'] ?? null );
	}

	/**
	 * What cannot be read is not listed for its contents, and never as harmless.
	 *
	 * @return void
	 */
	public function test_unreadable_contents(): void {
		$this->assertNull( es_optimizer_uploads_read( $this->folder . '/missing', 0, 10 ) );
		$this->assertNull( es_optimizer_uploads_read( $this->folder, 0, 10 ), 'A folder is not a file.' );
		$this->assertNull( es_optimizer_uploads_check_contents( $this->folder . '/missing', 'jpg' ) );
		$this->assertFalse( es_optimizer_uploads_is_idle_php( null, 0 ) );
		$this->assertFalse( es_optimizer_uploads_only_denies( null ) );
		$this->assertFalse( es_optimizer_uploads_is_blank_page( null, 0 ) );
		$this->assertFalse( es_optimizer_uploads_only_denies( str_repeat( '#', 1048576 ) ), 'The file may go on.' );
		$this->assertTrue( es_optimizer_uploads_only_denies( str_repeat( '#', 1048575 ) ) );
	}

	/**
	 * A scan lists the files of all folders, and counts what it saw.
	 *
	 * @return void
	 */
	public function test_scan(): void {
		$this->write( 'a.php', self::CODE );
		$this->write( '2026/05/photo.jpg', 'photo' );
		$this->write( '2026/05/deep/b.phtml', self::CODE );
		$this->write( '2026/dump.sql', 'x' );
		$this->write( '2026/index.php', "<?php\n// Quiet.\n" );
		$this->write( 'sites/2/c.php', self::CODE );

		$this->assertSame(
			array(
				'2026/05/deep/b.phtml' => 'server',
				'2026/dump.sql'        => 'private',
				'a.php'                => 'server',
				'sites/2/c.php'        => 'server',
			),
			$this->listed()
		);

		$scan = es_optimizer_uploads_get_scan();
		$this->assertSame( array( 6, 6, 0, 0 ), array( $scan['files'], $scan['folders'], $scan['links'], $scan['unread'] ) );
		$this->assertSame( array( 'server' => 3, 'private' => 1 ), array_intersect_key( $scan['counts'], array( 'server' => 1, 'private' => 1 ) ) );
		$this->assertSame( array(), $scan['pending'] );
		$this->assertGreaterThan( time() - 60, $scan['time'] );
		$this->assertGreaterThan( 0.0, $scan['seconds'] );
		$this->assertLessThan( 60.0, $scan['seconds'] );
		$this->assertSame( 86400, $GLOBALS['es_optimizer_test']['transient_seconds'][ ES_SITE_OPTIMIZER_UPLOADS_SCAN_TRANSIENT ] );

		$file  = $scan['found'][ es_optimizer_uploads_id( 'a.php' ) ];
		$state = stat( $this->folder . '/a.php' );
		$this->assertSame( array( 'path' => 'a.php', 'group' => 'server', 'reason' => 'server_code', 'offset' => 0, 'size' => strlen( self::CODE ), 'modified' => $state['mtime'], 'changed' => $state['ctime'] ), $file );
	}

	/**
	 * On a network, the folder with the uploads of the other sites is left out, but only at the top.
	 *
	 * @return void
	 */
	public function test_other_sites_of_a_network_are_left_out(): void {
		$this->write( 'sites/2/c.php', self::CODE );
		$this->write( '2026/sites/d.php', self::CODE );
		$GLOBALS['es_optimizer_test']['multisite'] = true;

		$this->assertSame( array( '2026/sites/d.php' => 'server' ), $this->listed() );
	}

	/**
	 * Only a network administrator scans on a network.
	 *
	 * @return void
	 */
	public function test_who_may_scan(): void {
		$this->assertTrue( es_optimizer_uploads_available() );

		$GLOBALS['es_optimizer_test']['multisite'] = true;
		$this->assertFalse( es_optimizer_uploads_available() );

		$GLOBALS['es_optimizer_test']['capabilities'][] = 'manage_network_options';
		$this->assertTrue( es_optimizer_uploads_available() );

		$GLOBALS['es_optimizer_test']['multisite']    = false;
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_network_options' );
		$this->assertFalse( es_optimizer_uploads_available() );
	}

	/**
	 * A scan that runs out of time goes on where it stopped, without a gap or a repetition.
	 *
	 * @return void
	 */
	public function test_a_scan_goes_on_where_it_stopped(): void {
		foreach ( array( 'a.php', 'b.php', 'c/d.php', 'c/e.php', 'c/f/g.php', 'h.php' ) as $path ) {
			$this->write( $path, self::CODE );
		}

		$base   = es_optimizer_uploads_folder()['path'];
		$scan   = es_optimizer_uploads_new_scan();
		$rounds = 0;

		// Each round has no time, so it checks one entry of one folder.
		while ( array() !== $scan['pending'] && $rounds < 50 ) {
			++$rounds;
			[ $folder, $after ] = array_pop( $scan['pending'] );
			es_optimizer_uploads_scan_folder( $scan, $base, $folder, $after, 0.0 );
			es_optimizer_uploads_save_scan( $scan );
			$scan = es_optimizer_uploads_get_scan();
		}

		$paths = array_column( $scan['found'], 'path' );
		sort( $paths );
		$this->assertSame( array( 'a.php', 'b.php', 'c/d.php', 'c/e.php', 'c/f/g.php', 'h.php' ), $paths );
		$this->assertSame( array( 6, 3, 6 ), array( $scan['files'], $scan['folders'], $scan['counts']['server'] ) );
		$this->assertSame( 11, $rounds, 'Eight entries, and one look at the end of each folder.' );
	}

	/**
	 * Without time a request does nothing, keeps the scan, and says that it is not finished.
	 *
	 * @return void
	 */
	public function test_scan_without_time(): void {
		$this->write( 'a.php', self::CODE );

		$this->assertFalse( es_optimizer_uploads_scan( false, 0.0 ) );
		$this->assertSame( array( array( '', '' ) ), es_optimizer_uploads_get_scan()['pending'] );

		$this->assertTrue( es_optimizer_uploads_scan( true ) );
		$this->assertSame( 1, es_optimizer_uploads_get_scan()['files'] );
		$this->assertTrue( es_optimizer_uploads_scan( true ), 'There is nothing left to do.' );
		$this->assertSame( 1, es_optimizer_uploads_get_scan()['files'] );
		$this->assertTrue( es_optimizer_uploads_scan( false ) );
		$this->assertSame( 1, es_optimizer_uploads_get_scan()['files'], 'A new scan counts from the start.' );
	}

	/**
	 * Going on without an earlier scan starts one.
	 *
	 * @return void
	 */
	public function test_going_on_without_a_scan_starts_one(): void {
		$this->write( 'a.php', self::CODE );

		$this->assertTrue( es_optimizer_uploads_scan( true ) );
		$this->assertSame( 1, es_optimizer_uploads_get_scan()['files'] );
	}

	/**
	 * Each group keeps at most 500 files and counts the others.
	 *
	 * @return void
	 */
	public function test_a_group_keeps_a_limited_number_of_files(): void {
		foreach ( range( 1, 501 ) as $number ) {
			touch( $this->folder . "/{$number}.log" );
		}

		$this->write( 'a.php', self::CODE );
		$this->assertCount( 501, $this->listed(), '500 logs, and the PHP file of another group.' );
		$this->assertSame( array( 'private' => 501, 'server' => 1 ), array_intersect_key( es_optimizer_uploads_get_scan()['counts'], array( 'private' => 1, 'server' => 1 ) ) );
	}

	/**
	 * A linked folder is not scanned, and a linked file is listed without being read. Windows lets only administrators create links; CI runs on Linux.
	 *
	 * @return void
	 */
	public function test_links_are_not_followed(): void {
		$outside = dirname( $this->folder ) . '/outside';
		mkdir( $outside );
		file_put_contents( $outside . '/secret.php', self::CODE );
		$expected = array( 'a.php' => 'server' );
		$this->write( 'a.php', self::CODE );

		if ( 'Windows' !== PHP_OS_FAMILY ) {
			symlink( $outside, $this->folder . '/linked' );
			symlink( $outside . '/secret.php', $this->folder . '/photo.jpg' );
			symlink( $outside . '/gone', $this->folder . '/broken.jpg' );
			$expected = array( 'a.php' => 'server', 'broken.jpg' => 'hidden', 'photo.jpg' => 'hidden' );
		}

		$this->assertSame( $expected, $this->listed() );
		$scan = es_optimizer_uploads_get_scan();
		$this->assertSame( count( $expected ) > 1 ? 1 : 0, $scan['links'] );
		$this->assertSame( 0, $scan['unread'] );

		if ( count( $expected ) > 1 ) {
			$ids = array( es_optimizer_uploads_id( 'photo.jpg' ), es_optimizer_uploads_id( 'broken.jpg' ) );
			$this->assertSame( 'link', $scan['found'][ $ids[0] ]['reason'] );
			$this->assertSame( array( 'changed' => 2, 'skipped' => array() ), es_optimizer_uploads_delete( $ids ) );
			$this->assertFalse( is_link( $this->folder . '/photo.jpg' ) );
		}

		$this->assertFileExists( $outside . '/secret.php', 'Deleting a link leaves the file it leads to.' );
	}

	/**
	 * Folders that cannot be scanned, and why.
	 *
	 * @return void
	 */
	public function test_folders_that_cannot_be_scanned(): void {
		$problem = static function ( string $folder ): string {
			$GLOBALS['es_optimizer_test']['uploads'] = $folder;
			$found                                   = es_optimizer_uploads_folder();
			self::assertSame( '' === $found['problem'], '' !== $found['path'] );

			return $found['problem'];
		};

		$this->assertSame( '', $problem( $this->folder ) );
		$this->assertSame( 'remote', $problem( 's3://bucket/uploads' ) );
		$this->assertSame( 'missing', $problem( $this->folder . '/missing' ) );
		$this->assertSame( 'missing', $problem( '' ), 'An empty path is not the current folder.' );
		$this->assertSame( 'missing', $problem( $this->write( 'file.txt', 'x' ) ) );
		$this->assertNull( es_optimizer_uploads_scan( false ) );
		$this->assertNull( es_optimizer_uploads_get_scan() );
	}

	/**
	 * A folder that holds the plugins or all of WordPress is refused: their PHP files belong there.
	 *
	 * @return void
	 */
	public function test_folder_that_holds_the_site(): void {
		$base = (string) realpath( $this->folder );
		mkdir( $this->folder . '/plugins' );
		mkdir( dirname( $this->folder ) . '/files-2' );

		$this->assertTrue( es_optimizer_uploads_holds_any( $base, array( $this->folder . '/plugins' ) ) );
		$this->assertTrue( es_optimizer_uploads_holds_any( $base, array( $this->folder . '/missing', $this->folder ) ), 'The folder itself.' );
		$this->assertFalse( es_optimizer_uploads_holds_any( $base, array( dirname( $this->folder ), dirname( $this->folder ) . '/files-2', $this->folder . '/missing' ) ) );
		$this->assertFalse( es_optimizer_uploads_is_inside( $base, '' ) );
		$this->assertTrue( es_optimizer_uploads_is_inside( $base, DIRECTORY_SEPARATOR === '/' ? '/' : substr( $base, 0, 3 ) ), 'The root of the disk holds everything.' );
	}

	/**
	 * Paths with bytes that are not UTF-8 are kept encoded, because the database refuses them.
	 *
	 * @return void
	 */
	public function test_paths_are_kept_encoded(): void {
		$path                                   = "M\xFCnchen/100%.php";
		$scan                                   = es_optimizer_uploads_new_scan();
		$scan['pending']                        = array( array( "\xE9", "b\xE9" ) );
		$scan['counts']                         = array( 'server' => 1 );
		$scan['seconds']                        = 1.5;
		$file                                   = array( 'path' => $path, 'group' => 'server', 'reason' => 'server_code', 'offset' => 3, 'size' => 4, 'modified' => 5, 'changed' => 6 );
		$scan['found'][ es_optimizer_uploads_id( $path ) ] = $file;

		$this->assertTrue( es_optimizer_uploads_save_scan( $scan ) );
		$this->assertMatchesRegularExpression( '//u', serialize( $GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_UPLOADS_SCAN_TRANSIENT ] ) );
		$this->assertSame( $scan, es_optimizer_uploads_get_scan() );
	}

	/**
	 * A kept scan of another shape counts as none, and bad values in it do no harm.
	 *
	 * @return void
	 */
	public function test_a_damaged_scan(): void {
		$keep = static function ( mixed $value ): ?array {
			$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_UPLOADS_SCAN_TRANSIENT ] = $value;

			return es_optimizer_uploads_get_scan();
		};
		$parts = array( 'found' => array(), 'pending' => array(), 'counts' => array() );

		$this->assertNull( $keep( 'x' ) );

		foreach ( array_keys( $parts ) as $missing ) {
			$this->assertNull( $keep( array_diff_key( $parts, array( $missing => 1 ) ) ) );
			$this->assertNull( $keep( array( $missing => 'x' ) + $parts ) );
		}

		$scan = $keep( array( 'found' => array( 'x', array() ), 'pending' => array( 'x', array() ), 'counts' => array( 'server' => '2' ), 'seconds' => 'x', 'files' => '7' ) );
		$this->assertSame( array( array( '', '' ) ), $scan['pending'] );
		$this->assertSame( array( 'server' => 2 ), $scan['counts'] );
		$this->assertSame( array( 7, 0.0, 0 ), array( $scan['files'], $scan['seconds'], $scan['time'] ) );
		$this->assertSame( array( array( 'path' => '', 'group' => '', 'reason' => '', 'offset' => 0, 'size' => 0, 'modified' => 0, 'changed' => 0 ) ), array_values( $scan['found'] ) );
		$this->assertSame( array( 'changed' => 0, 'skipped' => array( 'changed_since' => 1 ) ), es_optimizer_uploads_delete( array( es_optimizer_uploads_id( '' ) ) ), 'An empty path is the folder itself, and it stays.' );
		$this->assertDirectoryExists( $this->folder );
	}

	/**
	 * Selected files are deleted and leave the list; the others stay.
	 *
	 * @return void
	 */
	public function test_delete(): void {
		$this->write( 'a.php', self::CODE );
		$this->write( 'b/c.php', self::CODE );
		$this->write( 'd.php', self::CODE );
		$this->write( 'photo.jpg', 'x' );
		$this->listed();

		$result = es_optimizer_uploads_delete( array( es_optimizer_uploads_id( 'a.php' ), es_optimizer_uploads_id( 'b/c.php' ), es_optimizer_uploads_id( 'a.php' ), es_optimizer_uploads_id( 'photo.jpg' ), '../../etc/passwd', array( 'x' ), 5 ) );

		$this->assertSame( array( 'changed' => 2, 'skipped' => array( 'unlisted' => 2 ) ), $result );
		$this->assertFileDoesNotExist( $this->folder . '/a.php' );
		$this->assertFileDoesNotExist( $this->folder . '/b/c.php' );
		$this->assertFileExists( $this->folder . '/d.php' );
		$this->assertFileExists( $this->folder . '/photo.jpg', 'Only listed files can be deleted.' );

		$scan = es_optimizer_uploads_get_scan();
		$this->assertSame( array( 'd.php' ), array_column( $scan['found'], 'path' ) );
		$this->assertSame( 1, $scan['counts']['server'] );
		$this->assertSame( array( 'changed' => 0, 'skipped' => array( 'unlisted' => 1 ) ), es_optimizer_uploads_delete( array( es_optimizer_uploads_id( 'a.php' ) ) ) );
		$this->assertSame( array( 'changed' => 0, 'skipped' => array() ), es_optimizer_uploads_delete( 'all' ) );
		$this->assertSame( array( array( 'uploads_delete', 2, array( 'a.php', 'b/c.php' ), '' ) ), self::history() );
	}

	/**
	 * A file that changed after the scan is not deleted: nobody has looked at it.
	 *
	 * @return void
	 */
	public function test_a_changed_file_is_not_deleted(): void {
		$longer = $this->write( 'longer.php', self::CODE );
		$newer  = $this->write( 'newer.php', self::CODE );
		$gone   = $this->write( 'gone.php', self::CODE );
		$folder = $this->write( 'folder.php', self::CODE );
		$this->listed();

		file_put_contents( $longer, self::CODE . ' ' );
		touch( $newer, time() - 1000 );
		// nosemgrep: php.lang.security.unlink-use.unlink-use
		unlink( $gone );
		// nosemgrep: php.lang.security.unlink-use.unlink-use
		unlink( $folder );
		mkdir( $folder );

		$ids = array_map( es_optimizer_uploads_id( ... ), array( 'longer.php', 'newer.php', 'gone.php', 'folder.php' ) );
		$this->assertSame( array( 'changed' => 0, 'skipped' => array( 'changed_since' => 4 ) ), es_optimizer_uploads_delete( $ids ) );
		$this->assertFileExists( $longer );
		$this->assertFileExists( $newer );
		$this->assertArrayNotHasKey( 'deleted_files', $GLOBALS['es_optimizer_test'] );
	}

	/**
	 * Every part of what the scan saw counts, the date of the entry on the disk included, which a script cannot set.
	 *
	 * @return void
	 */
	public function test_what_makes_a_file_the_same(): void {
		$this->write( 'a.php', self::CODE );
		$this->listed();
		$base = es_optimizer_uploads_folder()['path'];
		$file = es_optimizer_uploads_get_scan()['found'][ es_optimizer_uploads_id( 'a.php' ) ];

		$this->assertSame( $base . '/a.php', es_optimizer_uploads_locate( $base, $file ) );

		foreach ( array( 'size', 'modified', 'changed' ) as $part ) {
			$this->assertNull( es_optimizer_uploads_locate( $base, array( $part => $file[ $part ] + 1 ) + $file ), $part );
		}

		$this->assertNull( es_optimizer_uploads_locate( '', $file ), 'Without a folder there is nothing to delete.' );
		$this->assertNull( es_optimizer_uploads_locate( $base . '/2026', array( 'path' => '../a.php' ) + $file ), 'A path that leads out of the folder.' );
	}

	/**
	 * A file that the server does not let go is reported and stays on the list.
	 *
	 * @return void
	 */
	public function test_a_file_that_cannot_be_deleted(): void {
		$this->write( 'a.php', self::CODE );
		$this->listed();
		$GLOBALS['es_optimizer_test']['fail_delete_file'] = true;

		$this->assertSame( array( 'changed' => 0, 'skipped' => array( 'failed' => 1 ) ), es_optimizer_uploads_delete( array( es_optimizer_uploads_id( 'a.php' ) ) ) );
		$this->assertCount( 1, es_optimizer_uploads_get_scan()['found'] );
	}

	/**
	 * One request deletes at most one page of files.
	 *
	 * @return void
	 */
	public function test_limit_of_one_request(): void {
		$found = array();

		foreach ( range( 1, 101 ) as $number ) {
			$found[ es_optimizer_uploads_id( "{$number}.php" ) ] = array( 'path' => "{$number}.php", 'group' => 'server', 'reason' => 'server_code', 'offset' => 0, 'size' => 0, 'modified' => 0, 'changed' => 0 );
		}

		$picked = es_optimizer_uploads_pick( array_keys( $found ), $found );
		$this->assertCount( 100, $picked['files'] );
		$this->assertSame( 1, $picked['unknown'] );
		$this->assertSame( array_slice( $found, 0, 100, true ), $picked['files'], 'The IDs stay with their files.' );
	}

	/**
	 * An ID is text also as an array key, and differs for each path.
	 *
	 * @return void
	 */
	public function test_ids(): void {
		$this->assertMatchesRegularExpression( '/\Af[0-9a-f]{20}\z/', es_optimizer_uploads_id( 'a.php' ) );
		$this->assertNotSame( es_optimizer_uploads_id( 'a.php' ), es_optimizer_uploads_id( 'b.php' ) );
	}
}
