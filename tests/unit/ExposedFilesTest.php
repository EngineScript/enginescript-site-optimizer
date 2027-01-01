<?php
/**
 * Tests for the check for exposed files: which files it looks for, how it asks for them, and what may be deleted.
 *
 * The samples hold plain, harmless text.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/exposed-files.php on a small site, whose web server is a function of the test.
 */
final class ExposedFilesTest extends EsOptimizerTestCase {

	/**
	 * Answers of the web server by address, for the files that it does not simply send.
	 *
	 * @var array<string, mixed>
	 */
	private array $answers = array();

	/**
	 * Create the folder of WordPress and the one with the plugins, and start the web server.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		mkdir( ABSPATH, 0777, true );
		mkdir( WP_CONTENT_DIR );
		$this->answers                        = array();
		$GLOBALS['es_optimizer_test']['http'] = fn ( string $url ): mixed => $this->answers[ $url ] ?? $this->serve( $url );
	}

	/**
	 * Remove the site.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$this->remove( dirname( ABSPATH ) );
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
	 * Write a file into the site.
	 *
	 * @param string $path     Path: 'wordpress/…', 'content/…', or a name in the main folder above both.
	 * @param string $contents Contents.
	 * @return string Full path, as the check writes it.
	 */
	private function write( string $path, string $contents = 'sample' ): string {
		$full = dirname( ABSPATH ) . '/' . $path;

		if ( ! is_dir( dirname( $full ) ) ) {
			mkdir( dirname( $full ), 0777, true );
		}

		file_put_contents( $full, $contents );
		clearstatcache();

		return realpath( dirname( $full ) ) . '/' . basename( $full );
	}

	/**
	 * Answer like a web server that sends every file, as far as it is asked to.
	 *
	 * @param string $url Address.
	 * @return array<string, mixed> Answer.
	 */
	private function serve( string $url ): array {
		if ( str_contains( $url, '/wp-includes/' ) ) {
			return self::answer( 200, 'a style sheet' );
		}

		$path = str_replace( array( 'https://site.example/wp/', 'https://site.example/content/', 'https://site.example/' ), array( 'wordpress/', 'content/', '' ), $url );
		$file = dirname( ABSPATH ) . '/' . rawurldecode( $path );

		return is_file( $file ) ? self::answer( 200, (string) file_get_contents( $file ) ) : self::answer( 404, 'not found' );
	}

	/**
	 * Build an answer.
	 *
	 * @param int                   $code    Status code.
	 * @param string                $body    Body.
	 * @param array<string, string> $headers Headers.
	 * @return array<string, mixed> Answer.
	 */
	private static function answer( int $code, string $body = '', array $headers = array() ): array {
		return array( 'response' => array( 'code' => $code ), 'body' => $body, 'headers' => $headers );
	}

	/**
	 * Check to the end, and return the listed files.
	 *
	 * @return array<string, string> Group and kind by path, which starts at the folder that holds the whole site.
	 */
	private function listed(): array {
		$this->assertSame( 'scanned', es_optimizer_exposed_scan( false ) );

		return $this->kept();
	}

	/**
	 * Get the files of the kept check.
	 *
	 * @return array<string, string> Group and kind by path, which starts at the folder that holds the whole site.
	 */
	private function kept(): array {
		$root   = strlen( (string) realpath( dirname( ABSPATH ) ) ) + 1;
		$listed = array();

		foreach ( es_optimizer_exposed_get_scan()['found'] as $file ) {
			$listed[ str_replace( '\\', '/', substr( $file['path'], $root ) ) ] = $file['group'] . ':' . $file['reason'];
		}

		ksort( $listed );

		return $listed;
	}

	/**
	 * Get the addresses that were asked for.
	 *
	 * @return array<int, string> Addresses.
	 */
	private function asked(): array {
		return array_column( $GLOBALS['es_optimizer_test']['requests'] ?? array(), 0 );
	}

	/**
	 * The folders are the one of the plugins, the one of WordPress, and the main one when it is another and belongs to the site.
	 *
	 * @return void
	 */
	public function test_folders(): void {
		$content = array( realpath( WP_CONTENT_DIR ) => 'https://site.example/content/' );
		$both    = $content + array( realpath( ABSPATH ) => 'https://site.example/wp/' );
		$this->assertSame( $both, es_optimizer_exposed_folders() );

		$GLOBALS['es_optimizer_test']['home_path'] = dirname( ABSPATH ) . '/';
		$this->assertSame( $both, es_optimizer_exposed_folders(), 'Without an index.php the folder is not the one of a site.' );

		$this->write( 'index.php' );
		$this->assertSame( $both + array( realpath( dirname( ABSPATH ) ) => 'https://site.example/' ), es_optimizer_exposed_folders() );

		$this->write( 'wordpress/index.php' );
		$GLOBALS['es_optimizer_test']['home_path'] = ABSPATH;
		$this->assertSame( $both, es_optimizer_exposed_folders(), 'The same folder is checked once.' );

		$this->remove( WP_CONTENT_DIR );
		$this->assertSame( array( realpath( ABSPATH ) => 'https://site.example/wp/' ), es_optimizer_exposed_folders() );
	}

	/**
	 * A file belongs to the innermost of the folders, and its address is written so that every name survives.
	 *
	 * @return void
	 */
	public function test_where_a_file_stands(): void {
		$GLOBALS['es_optimizer_test']['home_path'] = dirname( ABSPATH );
		$this->write( 'index.php' );
		$place = fn ( string $path ): array => es_optimizer_exposed_place( $this->write( $path ) );

		$this->assertSame( array( 'base' => realpath( WP_CONTENT_DIR ), 'path' => 'debug.log', 'address' => 'https://site.example/content/debug.log' ), $place( 'content/debug.log' ) );
		$this->assertSame( array( 'base' => realpath( ABSPATH ), 'path' => 'a/b c/50%.sql', 'address' => 'https://site.example/wp/a/b%20c/50%25.sql' ), $place( 'wordpress/a/b c/50%.sql' ) );
		$this->assertSame( array( 'base' => realpath( dirname( ABSPATH ) ), 'path' => '.env', 'address' => 'https://site.example/.env' ), $place( '.env' ) );
		$this->assertSame( 'https://site.example/content-old/a.log', $place( 'content-old/a.log' )['address'] );

		$nowhere = array( 'base' => '', 'path' => '', 'address' => '' );
		$this->assertSame( $nowhere, es_optimizer_exposed_place( dirname( ABSPATH, 2 ) . '/other.log' ) );
		$this->assertSame( $nowhere, es_optimizer_exposed_place( ABSPATH . 'not-there/other.log' ) );
	}

	/**
	 * File names, and what kind of file each is.
	 *
	 * @return array<string, array{0: string, 1: string}> Name and kind.
	 */
	public static function nameProvider(): array {
		$kinds = array(
			'settings' => array( '.env', '.env.local', '.ENV.production', 'wp-config.php.bak', 'wp-config.php.txt', 'wp-config.php~', 'wp-config.old', '.wp-config.php.swp', 'old-wp-config.txt' ),
			'log'      => array( 'debug.log', 'error_log', 'error_log.1', 'error_log-20260101', 'access.log.2', 'access.log-20260101', 'access.log.2.gz', 'PHP.LOG' ),
			'database' => array( 'site.sql', 'site.sql.gz', 'site.sql.zip', 'data.sqlite', 'data.sqlite3', 'data.db', 'data.mdb', 'site.dump' ),
			'archive'  => array( 'site.zip', 'site.tar.gz', 'site.tgz', 'site.7z', 'site.rar', 'site.tar', 'site.bz2', 'site.xz', 'site.zst', 'site.wpress', 'site.jpa', 'site.daf' ),
			'key'      => array( 'site.p12', 'site.pfx', 'site.ppk', 'passwords.kdbx', '.htpasswd' ),
			'copy'     => array( 'index.php.bak', 'style.css.old', 'a.orig', 'a.save', 'a.swp', 'a.swo', 'index.php~' ),
			''         => array( 'wp-config.php', 'wp-config-old.php', '.env.php', 'index.php', 'deploy.sh', 'error_log.php', 'error_logger.js', 'catalog.js', 'my.logo.svg', 'thumbs.db', 'Thumbs.db', 'robots.txt', '.htaccess', '.user.ini', 'photo.php.jpg', 'mysql.txt' ),
		);
		$cases = array();

		foreach ( $kinds as $kind => $names ) {
			foreach ( $names as $name ) {
				$cases[ $name ] = array( $name, $kind );
			}
		}

		return $cases;
	}

	/**
	 * The kind of a file follows from its name. Program code is left to the check of the WordPress files.
	 *
	 * @param string $name Name.
	 * @param string $kind Kind.
	 * @return void
	 */
	#[DataProvider( 'nameProvider' )]
	public function test_names( string $name, string $kind ): void {
		$this->assertSame( $kind, es_optimizer_exposed_judge( $this->write( 'wordpress/' . $name ) ) );
	}

	/**
	 * A private key is found by its contents, and a file in a folder of a version control program stands for the folder.
	 *
	 * @return void
	 */
	public function test_keys_and_repositories(): void {
		$key = '-----BEGIN ' . 'RSA PRIVATE KEY-----';
		$this->assertSame( 'key', es_optimizer_exposed_judge( $this->write( 'wordpress/server.pem', $key ) ) );
		$this->assertSame( '', es_optimizer_exposed_judge( $this->write( 'wordpress/code.txt', '<?php echo 1;' ) ), 'The check of the WordPress files lists hidden code.' );
		$this->assertSame( 'repository', es_optimizer_exposed_judge( $this->write( 'wordpress/.git/HEAD' ) ) );
		$this->assertSame( 'repository', es_optimizer_exposed_judge( $this->write( 'wordpress/.svn/wc.db' ) ) );
		$this->assertSame( '', es_optimizer_exposed_judge( $this->write( 'wordpress/git/HEAD' ) ) );

		if ( 'Windows' !== PHP_OS_FAMILY ) {
			symlink( ABSPATH . 'server.pem', ABSPATH . 'linked.pem' );
			symlink( ABSPATH . 'server.pem', ABSPATH . '.env' );
			$this->assertSame( '', es_optimizer_exposed_judge( ABSPATH . 'linked.pem' ), 'A link is judged by its name alone.' );
			$this->assertSame( 'settings', es_optimizer_exposed_judge( ABSPATH . '.env' ) );
		}
	}

	/**
	 * PHP files, and whether each does nothing but print the setup.
	 *
	 * @return array<string, array{0: string, 1: bool}> Code, and the answer.
	 */
	public static function setupProvider(): array {
		return array(
			'the usual one'             => array( '<?php phpinfo();', true ),
			'with an end'               => array( "<?php\nphpinfo();\n?>\n", true ),
			'without a semicolon'       => array( '<?php phpinfo() ?>', true ),
			'without anything after it' => array( '<?php phpinfo()', true ),
			'the short form'            => array( '<?= phpinfo() ?>', true ),
			'printed'                   => array( '<?php echo phpinfo(); print phpinfo();', true ),
			'silenced'                  => array( '<?PHP @PhpInfo ( INFO_ALL );', true ),
			'with a choice'             => array( '<?php phpinfo( INFO_GENERAL | INFO_MODULES ); phpinfo(-1); ', true ),
			'with comments'             => array( "\xEF\xBB\xBF<?php\n/** Shows\n * all ?> */\n// the setup\n# of PHP\nphpinfo(); // end", true ),
			'another function'          => array( '<?php phpversion();', false ),
			'no code'                   => array( '<?php // phpinfo();', false ),
			'text only'                 => array( 'phpinfo();', false ),
			'text before it'            => array( 'x <?php phpinfo();', false ),
			'text after it'             => array( '<?php phpinfo(); ?> x', false ),
			'more code after it'        => array( '<?php phpinfo(); echo 1;', false ),
			'more code before it'       => array( '<?php echo 1; phpinfo();', false ),
			'code in the brackets'      => array( '<?php phpinfo( intval( 1 ) );', false ),
			'code after a hidden end'   => array( "<?php // ?><?php echo 1; //\nphpinfo();", false ),
			'code in an attribute'      => array( "<?php #[A( 1 )]\nphpinfo();", false ),
			'part of another name'      => array( '<?php myphpinfo();', false ),
			'joined with echo'          => array( '<?php echophpinfo();', false ),
			'a long file'               => array( '<?php phpinfo();' . str_repeat( ' ', 4096 ), false ),
			'as long as it may be'      => array( str_pad( '<?php phpinfo();', 4095 ), true ),
			'one space too long'        => array( str_pad( '<?php phpinfo();', 4096 ), false ),
			'an empty file'             => array( '', false ),
		);
	}

	/**
	 * A PHP file is listed only when it prints the setup and does nothing else, because the check of the WordPress files leaves it out then.
	 *
	 * @param string $code   Code.
	 * @param bool   $prints Whether it is such a file.
	 * @return void
	 */
	#[DataProvider( 'setupProvider' )]
	public function test_files_that_print_the_setup( string $code, bool $prints ): void {
		$file = $this->write( 'wordpress/info.php', $code );

		$this->assertSame( $prints ? 'setup' : '', es_optimizer_exposed_judge( $file ) );
		$this->assertFalse( es_optimizer_exposed_prints_setup( ABSPATH . 'not-there.php' ) );
	}

	/**
	 * The names in the folders are checked, not what stands deeper, and files without contents are left out.
	 *
	 * @return void
	 */
	public function test_what_is_listed(): void {
		$GLOBALS['es_optimizer_test']['home_path'] = dirname( ABSPATH );
		$this->write( 'index.php' );
		$this->write( '.env' );
		$this->write( '.svn/wc.db' );
		$this->write( 'wordpress/wp-config.php' );
		$this->write( 'wordpress/wp-config.php.bak' );
		$this->write( 'wordpress/empty.log', '' );
		$this->write( 'wordpress/one.log', '1' );
		$this->write( 'wordpress/.git/HEAD', "ref: refs/heads/main\n" );
		$this->write( 'wordpress/.git/old.log' );
		$this->write( 'wordpress/shop/dump.sql' );
		$this->write( 'content/debug.log' );
		$this->write( 'content/uploads/old.sql' );
		mkdir( ABSPATH . 'folder.sql' );

		$this->assertSame(
			array(
				'.env'                        => 'public:settings',
				'.svn/wc.db'                  => 'public:repository',
				'content/debug.log'           => 'public:log',
				'wordpress/.git/HEAD'         => 'public:repository',
				'wordpress/one.log'           => 'public:log',
				'wordpress/wp-config.php.bak' => 'public:settings',
			),
			$this->listed()
		);

		$scan = es_optimizer_exposed_get_scan();
		$this->assertSame( array( 8, 3, 0, array(), array( 'public' => 6 ) ), array( $scan['files'], $scan['folders'], $scan['unread'], $scan['pending'], $scan['counts'] ) );
		$this->assertGreaterThan( time() - 60, $scan['time'] );
		$this->assertGreaterThan( 0.0, $scan['seconds'] );
		$this->assertLessThan( 60.0, $scan['seconds'] );

		$file  = realpath( WP_CONTENT_DIR ) . '/debug.log';
		$state = stat( $file );
		$this->assertSame( array( 'path' => $file, 'group' => 'public', 'reason' => 'log', 'offset' => 0, 'size' => 6, 'modified' => $state['mtime'], 'changed' => $state['ctime'] ), $scan['found'][ es_optimizer_uploads_id( $file ) ] );
		$this->assertStringNotContainsString( 'sample', serialize( $GLOBALS['es_optimizer_test']['site_options'] ), 'What a file contains is not kept.' );
	}

	/**
	 * A folder that cannot be read is counted. Here a file has its place.
	 *
	 * @return void
	 */
	public function test_a_folder_that_cannot_be_read(): void {
		rmdir( WP_CONTENT_DIR );
		file_put_contents( WP_CONTENT_DIR, 'x' );
		$this->write( 'wordpress/.env' );

		$this->assertSame( array( 'wordpress/.env' => 'public:settings' ), $this->listed() );
		$scan = es_optimizer_exposed_get_scan();
		$this->assertSame( array( 1, 1 ), array( $scan['unread'], $scan['folders'] ) );
	}

	/**
	 * The log that the settings name is checked wherever it stands in the site, whatever its name is.
	 *
	 * @return void
	 */
	public function test_log_of_the_settings(): void {
		$this->assertSame( '', es_optimizer_exposed_debug_log(), 'Its folder is not there.' );
		$this->assertSame( array(), $this->listed() );

		$file = $this->write( 'content/deep er/site-errors.txt', '' );
		$this->assertSame( $file, es_optimizer_exposed_debug_log() );
		$this->assertSame( array(), $this->listed(), 'It is empty.' );

		$this->write( 'content/deep er/site-errors.txt', 'x' );
		$this->write( 'content/deep er/other.log' );
		$this->assertSame( array( 'content/deep er/site-errors.txt' => 'public:log' ), $this->listed() );
		$this->assertContains( 'https://site.example/content/deep%20er/site-errors.txt', $this->asked() );
	}

	/**
	 * The log that the settings name is listed once, also when its folder is checked and it counts as private for another reason.
	 *
	 * @return void
	 */
	public function test_log_that_is_found_twice(): void {
		$GLOBALS['es_optimizer_test']['home_path'] = dirname( WP_DEBUG_LOG );
		$this->write( 'content/deep er/index.php' );
		$this->write( 'content/deep er/site-errors.txt', '-----BEGIN ' . 'RSA PRIVATE KEY-----' );

		$this->assertSame( array( 'content/deep er/site-errors.txt' => 'public:key' ), $this->listed() );
		$this->assertSame( array( 'public' => 1 ), es_optimizer_exposed_get_scan()['counts'] );
		$this->assertCount( 2, $this->asked() );
	}

	/**
	 * The requests are those of a visitor: without cookies, for the start of the file only, and as it stands on the disk.
	 *
	 * @return void
	 */
	public function test_requests(): void {
		$this->assertSame( array(), $this->listed() );
		$this->assertSame( array(), $this->asked(), 'Without a private file nothing is asked for.' );

		$this->write( 'wordpress/.env' );
		$this->write( 'wordpress/b.sql' );
		$this->listed();
		$this->assertSame( array( 'https://site.example/wp/wp-includes/css/buttons.min.css', 'https://site.example/wp/.env', 'https://site.example/wp/b.sql' ), $this->asked() );

		foreach ( $GLOBALS['es_optimizer_test']['requests'] as [ , $args ] ) {
			$this->assertSame(
				array(
					'timeout'             => 5.0,
					'redirection'         => 0,
					'sslverify'           => false,
					'limit_response_size' => 8192,
					'headers'             => array( 'Range' => 'bytes=0-8191', 'Accept-Encoding' => 'identity', 'Cache-Control' => 'no-cache' ),
				),
				$args
			);
		}
	}

	/**
	 * Answers to the request for a file that holds "sample", and what follows from each.
	 *
	 * @return array<string, array{0: mixed, 1: string}> Answer, and the list.
	 */
	public static function answerProvider(): array {
		return array(
			'the file'              => array( self::answer( 200, 'sample' ), 'public' ),
			'a part of it'          => array( self::answer( 206, 'sample' ), 'public' ),
			'packed, but the same'  => array( self::answer( 200, 'sample', array( 'content-encoding' => 'gzip' ) ), 'public' ),
			'another page'          => array( self::answer( 200, '<html>' ), 'closed' ),
			'a page that starts so' => array( self::answer( 200, 'sample page' ), 'closed' ),
			'a shorter answer'      => array( self::answer( 200, 'samp' ), 'closed' ),
			'nothing'               => array( self::answer( 200 ), 'closed' ),
			'refused'               => array( self::answer( 403, 'sample' ), 'closed' ),
			'not found'             => array( 404, 'closed' ),
			'the first refusal'     => array( 400, 'closed' ),
			'the last refusal'      => array( 499, 'closed' ),
			'too many requests'     => array( 429, 'untested' ),
			'an error'              => array( 500, 'untested' ),
			'maintenance'           => array( self::answer( 503, 'sample' ), 'untested' ),
			'packed on its way'     => array( self::answer( 200, '<html>', array( 'content-encoding' => 'gzip' ) ), 'untested' ),
			'an odd answer'         => array( self::answer( 204 ), 'untested' ),
			'to another site'       => array( 'https://www.site.example/.env', 'untested' ),
			'to a page'             => array( 'https://site.example/wp/login', 'closed' ),
			'to the file'           => array( 'https://site.example/wp/moved', 'public' ),
			'no answer'             => array( new WP_Error( 'http_request_failed', 'No connection.' ), 'untested' ),
		);
	}

	/**
	 * Only an answer with the contents of the file makes it public, and only a refusal or another page means that it is not.
	 *
	 * @param mixed  $answer Answer of the server.
	 * @param string $group  Expected list.
	 * @return void
	 */
	#[DataProvider( 'answerProvider' )]
	public function test_answers( mixed $answer, string $group ): void {
		$this->write( 'wordpress/.env' );
		$this->answers['https://site.example/wp/.env']  = $answer;
		$this->answers['https://site.example/wp/moved'] = self::answer( 200, 'sample' );
		$this->answers['https://site.example/wp/login'] = self::answer( 200, '<html>' );

		$this->assertSame( array( 'wordpress/.env' => $group . ':settings' ), $this->listed() );
	}

	/**
	 * Of a long file, the first 8 KB are compared, whether the server sends that part or the whole.
	 *
	 * @return void
	 */
	public function test_long_files(): void {
		$start = str_repeat( '0123456789abcdef', 512 );
		$this->write( 'wordpress/site.zip', $start . 'the rest' );
		$listed = function ( array $answer ): string {
			$this->answers['https://site.example/wp/site.zip'] = $answer;

			return $this->listed()['wordpress/site.zip'];
		};

		$this->assertSame( 'public:archive', $listed( self::answer( 206, $start ) ) );
		$this->assertSame( 'public:archive', $listed( self::answer( 200, $start . 'the rest' ) ) );
		$this->assertSame( 'closed:archive', $listed( self::answer( 200, substr( $start, 0, -1 ) . 'x' ) ) );
		$this->assertSame( 'closed:archive', $listed( self::answer( 200, substr( $start, 0, -1 ) ) ) );
	}

	/**
	 * A log may have grown between the two looks. A PHP file is run, so its page is looked at, not its code.
	 *
	 * @return void
	 */
	public function test_answers_that_differ_from_the_file(): void {
		$this->write( 'wordpress/a.log', "one\n" );
		$this->write( 'wordpress/info.php', '<?php phpinfo();' );
		$this->answers['https://site.example/wp/a.log']    = self::answer( 200, "one\ntwo\n" );
		$this->answers['https://site.example/wp/info.php'] = self::answer( 200, '<title>PHP 8.5.1 - phpinfo()</title>' );
		$this->assertSame( array( 'wordpress/a.log' => 'public:log', 'wordpress/info.php' => 'public:setup' ), $this->listed() );

		$this->answers['https://site.example/wp/a.log']    = self::answer( 200, "two\none\n" );
		$this->answers['https://site.example/wp/info.php'] = self::answer( 200, '<title>Home</title>' );
		$this->assertSame( array( 'wordpress/a.log' => 'closed:log', 'wordpress/info.php' => 'closed:setup' ), $this->listed() );
	}

	/**
	 * When the site does not even give away a file that every browser may load, a refusal says nothing, and nothing else is asked for.
	 *
	 * @return void
	 */
	public function test_a_site_that_does_not_answer_itself(): void {
		$this->write( 'wordpress/.env' );
		$this->write( 'wordpress/b.sql' );

		foreach ( array( 401, 403, 500, 'https://elsewhere.example/', new WP_Error( 'http_request_failed', 'No connection.' ) ) as $answer ) {
			$this->answers['https://site.example/wp/wp-includes/css/buttons.min.css'] = $answer;
			$GLOBALS['es_optimizer_test']['requests']                                 = array();
			$this->assertSame( array( 'wordpress/.env' => 'untested:settings', 'wordpress/b.sql' => 'untested:database' ), $this->listed() );
			$this->assertCount( 1, $this->asked() );
		}

		$this->answers['https://site.example/wp/wp-includes/css/buttons.min.css'] = self::answer( 206, 'a style' );
		$this->assertSame( array( 'wordpress/.env' => 'public:settings', 'wordpress/b.sql' => 'public:database' ), $this->listed() );
	}

	/**
	 * A check that runs out of time goes on where it stopped.
	 *
	 * @return void
	 */
	public function test_a_check_in_parts(): void {
		$first  = $this->write( 'wordpress/a.sql' );
		$second = $this->write( 'wordpress/b.sql' );
		$gone   = $this->write( 'wordpress/c.sql' );

		$this->assertSame( 'scan_paused', es_optimizer_exposed_scan( false, 0.0 ) );
		$scan = es_optimizer_exposed_get_scan();
		$this->assertSame( array( array( $first, '' ), array( $second, '' ), array( $gone, '' ) ), $scan['pending'] );
		$this->assertSame( array( array(), 3 ), array( $scan['found'], $scan['files'] ) );

		// Only going on keeps what was tested before. A file that is gone by then is left out, and a new one is not looked for.
		$scan['pending'] = array( array( $second, '' ), array( $gone, '' ), array( ABSPATH . 'wp-config.php', '' ) );
		$scan['seconds'] = 100.0;
		es_optimizer_uploads_add_found( $scan, $first, es_optimizer_uploads_finding( 'closed', 'database' ), (array) es_optimizer_uploads_read_state( $first ) );
		es_optimizer_exposed_save_scan( $scan );
		$this->write( 'wordpress/wp-config.php' );
		$this->write( 'wordpress/new.sql' );
		// nosemgrep: php.lang.security.unlink-use.unlink-use
		unlink( $gone );
		clearstatcache();

		$this->assertSame( 'scanned', es_optimizer_exposed_scan( true ) );
		$this->assertSame( array( 'wordpress/a.sql' => 'closed:database', 'wordpress/b.sql' => 'public:database' ), $this->kept() );
		$this->assertSame( array( 'closed' => 1, 'public' => 1 ), es_optimizer_exposed_get_scan()['counts'] );
		$this->assertGreaterThan( 100.0, es_optimizer_exposed_get_scan()['seconds'] );

		// A finished check has nothing to go on with, so a new one starts.
		$this->assertSame( 'scanned', es_optimizer_exposed_scan( true ) );
		$this->assertSame( array( 'wordpress/a.sql' => 'public:database', 'wordpress/b.sql' => 'public:database', 'wordpress/new.sql' => 'public:database' ), $this->kept() );
		$this->assertLessThan( 100.0, es_optimizer_exposed_get_scan()['seconds'] );
	}

	/**
	 * A noted file that no longer stands in the site is not asked for.
	 *
	 * @return void
	 */
	public function test_a_noted_file_outside_the_site(): void {
		$file = $this->write( 'backup.sql' );
		es_optimizer_exposed_save_scan( array( 'pending' => array( array( $file, '' ) ) ) + es_optimizer_uploads_new_scan() );

		$this->assertSame( 'scanned', es_optimizer_exposed_scan( true ) );
		$this->assertSame( array(), $this->kept() );
		$this->assertCount( 1, $this->asked() );
	}

	/**
	 * A result that cannot be kept is reported, and a damaged one counts as none.
	 *
	 * @return void
	 */
	public function test_keeping_the_result(): void {
		$this->assertNull( es_optimizer_exposed_get_scan() );
		$GLOBALS['es_optimizer_test']['fail_site_option'] = true;
		$this->assertSame( 'scan_failed', es_optimizer_exposed_scan( false ) );

		unset( $GLOBALS['es_optimizer_test']['fail_site_option'] );
		$GLOBALS['es_optimizer_test']['site_options'][ ES_SITE_OPTIMIZER_EXPOSED_SCAN_OPTION ] = 'text';
		$this->assertNull( es_optimizer_exposed_get_scan() );
	}

	/**
	 * A public file is critical, and one that could not be tested is worth a look.
	 *
	 * @return void
	 */
	public function test_judgement(): void {
		$judge = static fn ( array $counts ): string => es_optimizer_exposed_judge_scan( array( 'counts' => $counts ) + es_optimizer_uploads_new_scan() );

		$this->assertSame( 'good', $judge( array() ) );
		$this->assertSame( 'good', $judge( array( 'closed' => 5, 'public' => 0, 'untested' => 0 ) ) );
		$this->assertSame( 'recommended', $judge( array( 'closed' => 5, 'untested' => 1 ) ) );
		$this->assertSame( 'critical', $judge( array( 'public' => 1, 'untested' => 1 ) ) );
	}

	/**
	 * Listed files can be deleted wherever they stand, but not a repository, and nothing that is not listed.
	 *
	 * @return void
	 */
	public function test_deletion(): void {
		$GLOBALS['es_optimizer_test']['home_path'] = dirname( ABSPATH );
		$this->write( 'index.php' );
		$deleted = array( $this->write( '.env' ), $this->write( 'wordpress/a.sql' ), $this->write( 'content/debug.log' ), $this->write( 'content/deep er/site-errors.txt' ) );
		$others  = array( $this->write( 'wordpress/.git/HEAD' ), $this->write( 'wordpress/wp-config.php' ), $this->write( 'wordpress/keep.sql' ) );
		$ids     = array_map( es_optimizer_uploads_id( ... ), array_merge( $deleted, array_slice( $others, 0, 2 ) ) );

		$this->assertSame( array( 'changed' => 0, 'skipped' => array( 'unlisted' => 6 ) ), es_optimizer_exposed_delete( $ids ), 'Without a check.' );
		$this->assertArrayNotHasKey( ES_SITE_OPTIMIZER_EXPOSED_SCAN_OPTION, $GLOBALS['es_optimizer_test']['site_options'] ?? array() );

		$this->listed();
		$this->assertSame( array( 'changed' => 4, 'skipped' => array( 'unlisted' => 2 ) ), es_optimizer_exposed_delete( $ids ) );

		foreach ( $deleted as $file ) {
			$this->assertFileDoesNotExist( $file );
		}

		foreach ( $others as $file ) {
			$this->assertFileExists( $file );
		}

		$this->assertSame( array( 'wordpress/.git/HEAD' => 'public:repository', 'wordpress/keep.sql' => 'public:database' ), $this->kept() );
		$this->assertSame( array( 'public' => 2 ), es_optimizer_exposed_get_scan()['counts'] );
		[ $entry ] = self::history();
		$plain     = static fn ( array $paths ): array => str_replace( DIRECTORY_SEPARATOR, '/', $paths );
		$this->assertSame( array( 'exposed_delete', 4 ), array_slice( $entry, 0, 2 ) );
		$this->assertEqualsCanonicalizing( $plain( $deleted ), $plain( $entry[2] ), 'Full paths, because these files stand in different folders.' );
	}

	/**
	 * A file that has changed since the check is not deleted.
	 *
	 * @return void
	 */
	public function test_what_is_not_deleted(): void {
		$file = $this->write( 'wordpress/a.sql' );
		$this->listed();
		$this->write( 'wordpress/a.sql', 'something else' );

		$this->assertSame( array( 'changed' => 0, 'skipped' => array( 'changed_since' => 1 ) ), es_optimizer_exposed_delete( array( es_optimizer_uploads_id( $file ) ) ) );
		$this->assertFileExists( $file );
		$this->assertSame( array( 'wordpress/a.sql' => 'public:database' ), $this->kept() );
	}

	/**
	 * The check of the WordPress files leaves out what this one takes in the main folder, and nothing else.
	 *
	 * @return void
	 */
	public function test_no_file_is_on_both_pages(): void {
		$core = static fn ( string $full, string $path ): ?array => es_optimizer_core_judge_unknown( $full, $path, array() );
		$code = "<?php\necho 'sample';\n";

		foreach ( array( 'wp-config.php.txt' => $code, 'info.php' => '<?php phpinfo();', 'debug.log' => $code ) as $name => $contents ) {
			$file = $this->write( 'wordpress/' . $name, $contents );
			$this->assertNotSame( '', es_optimizer_exposed_judge( $file ) );
			$this->assertNull( $core( $file, $name ), $name );
			$this->assertNotNull( $core( $this->write( 'wordpress/wp-admin/' . $name, $contents ), 'wp-admin/' . $name ), 'The other check does not enter wp-admin.' );
		}

		foreach ( array( 'wp-config-old.php' => $code, 'info2.php' => '<?php phpinfo(); echo 1;', 'photo.php.jpg' => 'x' ) as $name => $contents ) {
			$file = $this->write( 'wordpress/' . $name, $contents );
			$this->assertSame( '', es_optimizer_exposed_judge( $file ) );
			$this->assertSame( 'unknown', $core( $file, $name )['group'] ?? '', $name );
		}
	}
}
