<?php
/**
 * Tests for the check of the WordPress files: the official list, which files are listed, and what may be deleted.
 *
 * The samples hold plain, harmless code.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/core-files.php on a small WordPress folder and a list that belongs to it.
 */
final class CoreFilesTest extends EsOptimizerTestCase {

	/**
	 * PHP code that does something, as far as the check can tell.
	 */
	private const CODE = "<?php\necho 'sample';\n";

	/**
	 * Files of the small WordPress.
	 */
	private const FILES = array(
		'index.php',
		'license.txt',
		'readme.html',
		'wp-admin/includes/file.php',
		'wp-admin/index.php',
		'wp-config-sample.php',
		'wp-includes/js/a.js',
		'wp-includes/version.php',
		'wp-login.php',
	);

	/**
	 * Install the small WordPress, and let WordPress.org answer with its list.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		foreach ( self::FILES as $path ) {
			$this->write( $path, 'official ' . $path );
		}

		$this->publish( self::list_files() );
	}

	/**
	 * Remove the site, and what WordPress keeps in global variables.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$this->remove( dirname( ABSPATH ) );
		unset( $GLOBALS['_old_files'], $GLOBALS['wp_local_package'] );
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
	 * Write a file into the WordPress folder, or into the content folder, which stands beside it here.
	 *
	 * @param string $path     Path as the list shows it.
	 * @param string $contents Contents.
	 * @return string Full path.
	 */
	private function write( string $path, string $contents = self::CODE ): string {
		$full = str_starts_with( $path, 'wp-content/' ) ? WP_CONTENT_DIR . substr( $path, strlen( 'wp-content' ) ) : ABSPATH . $path;

		if ( ! is_dir( dirname( $full ) ) ) {
			mkdir( dirname( $full ), 0777, true );
		}

		file_put_contents( $full, $contents );
		clearstatcache();

		return $full;
	}

	/**
	 * Delete a file of the site.
	 *
	 * @param string $path Path in the WordPress folder.
	 * @return void
	 */
	private function lose( string $path ): void {
		// nosemgrep: php.lang.security.unlink-use.unlink-use
		unlink( ABSPATH . $path );
		clearstatcache();
	}

	/**
	 * Get the list of the small WordPress.
	 *
	 * @return array<string, string> MD5 sums by path.
	 */
	private static function list_files(): array {
		return array_combine( self::FILES, array_map( static fn ( string $path ): string => self::sum( 'official ' . $path ), self::FILES ) );
	}

	/**
	 * Get the sum of a text as WordPress.org publishes it for a file.
	 *
	 * @param string $contents Contents of the file.
	 * @return string MD5 sum.
	 */
	private static function sum( string $contents ): string {
		return hash( 'md5', $contents );
	}

	/**
	 * Set what WordPress.org answers.
	 *
	 * @param mixed $sums MD5 sums by path, or something else.
	 * @param int   $code Status code.
	 * @return void
	 */
	private function publish( mixed $sums, int $code = 200 ): void {
		$GLOBALS['es_optimizer_test']['http'] = static fn (): array => array( 'response' => array( 'code' => $code ), 'body' => (string) json_encode( array( 'checksums' => $sums ) ) );
	}

	/**
	 * Check to the end, and return the listed files.
	 *
	 * @return array<string, string> Group and reason by path.
	 */
	private function listed(): array {
		$this->assertSame( 'scanned', es_optimizer_core_scan( false ) );
		$listed = array();

		foreach ( es_optimizer_core_get_scan()['found'] as $file ) {
			$listed[ $file['path'] ] = $file['group'] . ':' . $file['reason'];
		}

		ksort( $listed );

		return $listed;
	}

	/**
	 * The language is the one of the installed package, which WordPress keeps only when it is not English.
	 *
	 * @return void
	 */
	public function test_release(): void {
		$this->assertSame( array( 'version' => '7.2', 'locale' => 'en_US' ), es_optimizer_core_release() );

		$GLOBALS['wp_local_package']                = 'de_DE';
		$GLOBALS['es_optimizer_test']['wp_version'] = '7.1.3';
		$this->assertSame( array( 'version' => '7.1.3', 'locale' => 'de_DE' ), es_optimizer_core_release() );

		$GLOBALS['wp_local_package'] = array( 'de_DE' );
		$this->assertSame( 'en_US', es_optimizer_core_release()['locale'] );
	}

	/**
	 * The request goes to WordPress.org over HTTPS, and holds the version and the language, not the address of the site.
	 *
	 * @return void
	 */
	public function test_request_for_the_list(): void {
		$GLOBALS['wp_local_package'] = 'de_DE';

		$this->assertSame( self::list_files(), es_optimizer_core_fetch_list( es_optimizer_core_release() ) );
		$this->assertSame(
			array( array( 'https://api.wordpress.org/core/checksums/1.0/?version=7.2&locale=de_DE', array( 'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 5000000, 'user-agent' => 'WordPress' ) ) ),
			$GLOBALS['es_optimizer_test']['requests']
		);

		es_optimizer_core_fetch_list( array( 'version' => '7.2 & more', 'locale' => 'x' ) );
		$this->assertStringEndsWith( '?version=7.2+%26+more&locale=x', $GLOBALS['es_optimizer_test']['requests'][1][0] );
	}

	/**
	 * Without a list nothing is checked, an earlier result stays, and the answer says why.
	 *
	 * @return void
	 */
	public function test_without_a_list(): void {
		$this->listed();
		$kept = es_optimizer_core_get_scan();
		$this->write( 'wp-admin/extra.php' );

		foreach ( array( 301, 404, 500 ) as $code ) {
			$this->publish( self::list_files(), $code );
			$this->assertSame( 'unreachable', es_optimizer_core_scan( false ) );
		}

		$GLOBALS['es_optimizer_test']['http'] = static fn (): WP_Error => new WP_Error( 'http_request_failed', 'No connection.' );
		$this->assertSame( 'unreachable', es_optimizer_core_scan( false ) );

		// WordPress.org answers like this for a test version. A list without the file that names the version is not one.
		foreach ( array( false, null, 'text', array(), array( 'index.php' => 'x' ) ) as $sums ) {
			$this->publish( $sums );
			$this->assertSame( 'no_list', es_optimizer_core_scan( false ) );
		}

		$GLOBALS['es_optimizer_test']['http'] = static fn (): array => array( 'response' => array( 'code' => 200 ), 'body' => '<html>' );
		$this->assertSame( 'no_list', es_optimizer_core_scan( false ) );
		$this->assertSame( $kept, es_optimizer_core_get_scan() );
	}

	/**
	 * The plugins and themes that come with WordPress are not on the list, and neither is a path that leads out of the folder.
	 *
	 * @return void
	 */
	public function test_what_is_read_from_the_list(): void {
		$sums = array(
			'wp-includes/version.php'       => 'a',
			'wp-content/index.php'          => 'b',
			'wp-content/plugins/hello.php'  => 'c',
			'../outside.php'                => 'd',
			'wp-admin/../../outside.php'    => 'e',
			'wp-admin/css/dots..min.css'    => 'f',
			'wp-contents.php'               => 'g',
			'number'                        => 5,
			7                               => 'h',
		);

		$this->assertSame( array( 'wp-includes/version.php' => 'a', 'wp-admin/css/dots..min.css' => 'f', 'wp-contents.php' => 'g' ), es_optimizer_core_read_list( array( 'checksums' => $sums ) ) );
		$this->assertSame( array(), es_optimizer_core_read_list( null ) );
		$this->assertSame( array(), es_optimizer_core_read_list( array( 'other' => $sums ) ) );
	}

	/**
	 * A site with only official files has nothing listed, and the result belongs to its version.
	 *
	 * @return void
	 */
	public function test_an_unchanged_wordpress(): void {
		$this->write( 'wp-config.php', "<?php\ndefine( 'DB_NAME', 'site' );\n" );
		$this->write( 'wp-content/plugins/a/a.php' );

		$this->assertSame( array(), $this->listed() );
		$scan = es_optimizer_core_get_scan();
		$this->assertSame( array( 10, 0, array(), array() ), array( $scan['files'], $scan['unread'], $scan['pending'], $scan['counts'] ) );
		$this->assertGreaterThan( time() - 60, $scan['time'] );
		$this->assertGreaterThan( 0.0, $scan['seconds'] );
		$this->assertLessThan( 60.0, $scan['seconds'] );
		$this->assertSame( array( 'version' => '7.2', 'locale' => 'en_US' ), $GLOBALS['es_optimizer_test']['site_options'][ ES_SITE_OPTIMIZER_CORE_SCAN_OPTION ]['release'] );

		// After an update the old result says nothing about the new files.
		$GLOBALS['es_optimizer_test']['wp_version'] = '7.2.1';
		$this->assertNull( es_optimizer_core_get_scan() );

		$GLOBALS['es_optimizer_test']['wp_version'] = '7.2';
		$this->assertNotNull( es_optimizer_core_get_scan() );
		es_optimizer_forget_core_scan();
		$this->assertNull( es_optimizer_core_get_scan() );

		$GLOBALS['es_optimizer_test']['site_options'][ ES_SITE_OPTIMIZER_CORE_SCAN_OPTION ] = 'text';
		$this->assertNull( es_optimizer_core_get_scan() );
	}

	/**
	 * A changed file, a file that WordPress does not have, and a missing file are listed in the whole of wp-admin and wp-includes.
	 *
	 * @return void
	 */
	public function test_what_is_listed(): void {
		$this->write( 'wp-includes/js/a.js', 'official wp-includes/js/a.js ' );
		$this->write( 'index.php', self::CODE );
		$this->write( 'wp-admin/includes/new.php' );
		$this->write( 'wp-includes/deep/er/photo.php.jpg', 'x' );
		$this->write( 'wp-includes/deep/notes.txt', 'x' );
		$this->write( 'wp-includes/deep/dump.sql', 'x' );
		$this->write( 'wp-admin/.htaccess', "AddType application/x-httpd-php .jpg\n" );
		$this->write( 'wp-admin/js/.htaccess', "Require all denied\n" );
		$this->write( 'wp-admin/js/index.php', "<?php\n// Silence is golden.\n" );
		$this->write( 'wp-admin/js/index.html', '' );
		$this->lose( 'wp-admin/includes/file.php' );
		$this->lose( 'wp-login.php' );
		$this->lose( 'readme.html' );
		$this->lose( 'license.txt' );
		$this->lose( 'wp-config-sample.php' );

		$this->assertSame(
			array(
				'index.php'                         => 'changed:changed',
				'license.txt'                       => 'missing:optional',
				'readme.html'                       => 'missing:optional',
				'wp-admin/.htaccess'                => 'unknown:rules',
				'wp-admin/includes/file.php'        => 'missing:missing',
				'wp-admin/includes/new.php'         => 'unknown:server_code',
				'wp-config-sample.php'              => 'missing:optional',
				'wp-includes/deep/dump.sql'         => 'unknown:private',
				'wp-includes/deep/er/photo.php.jpg' => 'unknown:double_ending',
				'wp-includes/deep/notes.txt'        => 'unknown:unknown',
				'wp-includes/js/a.js'               => 'changed:changed',
				'wp-login.php'                      => 'missing:missing',
			),
			$this->listed()
		);

		$scan = es_optimizer_core_get_scan();
		$this->assertSame( array( 'changed' => 2, 'missing' => 5, 'unknown' => 5 ), array( 'changed' => $scan['counts']['changed'], 'missing' => $scan['counts']['missing'], 'unknown' => $scan['counts']['unknown'] ) );
		$this->assertSame( array( 'changed' => 2, 'unknown' => 5, 'missing' => 2 ), es_optimizer_core_count_wrong( $scan ), 'The readme, the license, and the sample settings file are not needed.' );
		$this->assertSame( 12, $scan['files'] );

		$state = stat( ABSPATH . 'index.php' );
		$this->assertSame( array( 'path' => 'index.php', 'group' => 'changed', 'reason' => 'changed', 'offset' => 0, 'size' => strlen( self::CODE ), 'modified' => $state['mtime'], 'changed' => $state['ctime'] ), $scan['found'][ es_optimizer_uploads_id( 'index.php' ) ] );
		$this->assertSame( array( 'path' => 'wp-login.php', 'group' => 'missing', 'reason' => 'missing', 'offset' => 0, 'size' => 0, 'modified' => 0, 'changed' => 0 ), $scan['found'][ es_optimizer_uploads_id( 'wp-login.php' ) ] );
	}

	/**
	 * Files beside WordPress in the main folder, and whether they are listed there.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> Name, contents, and the expected group and reason.
	 */
	public static function rootProvider(): array {
		return array(
			'program code'           => array( 'new.php', self::CODE, 'unknown:server_code' ),
			'code with two endings'  => array( 'photo.php.jpg', 'x', 'unknown:double_ending' ),
			'code in a picture'      => array( 'photo.jpg', self::CODE, 'unknown:code' ),
			'the settings file'      => array( 'wp-config.php', self::CODE, '' ),
			'a copy of the settings' => array( 'wp-config.php.bak', self::CODE, '' ),
			'rules of the server'    => array( '.htaccess', "AddType application/x-httpd-php .jpg\n", '' ),
			'PHP settings'           => array( '.user.ini', 'auto_prepend_file = wordfence-waf.php', '' ),
			'text'                   => array( 'robots.txt', 'User-agent: *', '' ),
			'a page of a verifier'   => array( 'google123.html', 'google-site-verification', '' ),
			'code that does nothing' => array( 'quiet.php', "<?php\n// Silence is golden.\n", '' ),
		);
	}

	/**
	 * The main folder has files of its own, so only program code is listed there.
	 *
	 * @param string $name     File name.
	 * @param string $contents Contents.
	 * @param string $expected Expected group and reason, or an empty string for a file that is not listed.
	 * @return void
	 */
	#[DataProvider( 'rootProvider' )]
	public function test_main_folder( string $name, string $contents, string $expected ): void {
		$this->write( $name, $contents );

		$this->assertSame( '' === $expected ? array() : array( $name => $expected ), $this->listed() );
	}

	/**
	 * Other folders beside WordPress's own are not entered: another program may live there.
	 *
	 * @return void
	 */
	public function test_other_folders_are_left_out(): void {
		$this->write( 'shop/index.php' );
		$this->write( 'wp-admin-old/index.php' );
		mkdir( ABSPATH . 'folder.php' );

		$this->assertSame( array(), $this->listed() );
		$this->assertSame( 9, es_optimizer_core_get_scan()['files'] );
	}

	/**
	 * A file that an earlier WordPress had is named as such. The list of these files is WordPress's own, and is run only when it is official.
	 *
	 * @return void
	 */
	public function test_files_of_earlier_versions(): void {
		$file = 'wp-admin/includes/update-core.php';
		$code = "<?php\nglobal \$_old_files;\n\$_old_files = array( 'wp-admin/old.php', 'wp-includes/old', 5, 'wp-admin/oldest/' );\n";
		$this->write( 'wp-admin/old.php' );
		$this->write( 'wp-admin/older.php' );
		$this->write( 'wp-admin/oldest/a.php' );
		$this->write( 'wp-includes/old/deep/b.txt', 'x' );
		$this->write( 'wp-includes/older/c.txt', 'x' );
		$this->write( $file, $code );

		$unknown = array(
			'wp-admin/old.php'           => 'unknown:server_code',
			'wp-admin/older.php'         => 'unknown:server_code',
			'wp-admin/oldest/a.php'      => 'unknown:server_code',
			'wp-includes/old/deep/b.txt' => 'unknown:unknown',
			'wp-includes/older/c.txt'    => 'unknown:unknown',
		);

		$this->assertSame( array( $file => 'unknown:server_code' ) + $unknown, $this->listed_sorted_with( $file ), 'Not on the list, so it is not run.' );
		$this->publish( array( $file => self::sum( 'other' ) ) + self::list_files() );
		$this->assertSame( array( $file => 'changed:changed' ) + $unknown, $this->listed_sorted_with( $file ), 'Changed, so it is not run.' );
		$this->assertNull( $GLOBALS['_old_files'] ?? null );

		$this->publish( array( $file => self::sum( $code ) ) + self::list_files() );
		$old = array( 'wp-admin/old.php' => 'unknown:old', 'wp-admin/oldest/a.php' => 'unknown:old', 'wp-includes/old/deep/b.txt' => 'unknown:old' );
		$this->assertSame( array_merge( $unknown, $old ), $this->listed() );

		// WordPress has loaded its list already.
		$GLOBALS['_old_files'] = array( 'wp-admin/older.php' );
		$this->assertSame( array_merge( $unknown, array( 'wp-admin/older.php' => 'unknown:old' ) ), $this->listed() );
	}

	/**
	 * Check to the end, and return the listed files with one of them first.
	 *
	 * @param string $first Path of that file.
	 * @return array<string, string> Group and reason by path.
	 */
	private function listed_sorted_with( string $first ): array {
		$listed = $this->listed();

		return array( $first => $listed[ $first ] ) + $listed;
	}

	/**
	 * An index.php with code is listed in wp-content and in the folders directly in it, not deeper, and not in the uploads folder.
	 *
	 * @return void
	 */
	public function test_index_files(): void {
		$quiet = "<?php\n// Silence is golden.\n";
		$this->write( 'wp-content/index.php', $quiet );
		$this->write( 'wp-content/plugins/index.php', $quiet );
		$this->write( 'wp-content/themes/index.php' );
		$this->write( 'wp-content/mu-plugins/index.php' );
		$this->write( 'wp-content/mu-plugins/loader.php' );
		$this->write( 'wp-content/plugins/a/index.php' );
		$this->write( 'wp-content/uploads/index.php' );
		$this->write( 'wp-content/empty/other.php' );
		$GLOBALS['es_optimizer_test']['uploads'] = WP_CONTENT_DIR . '/uploads';

		$this->assertSame( array( 'wp-content/mu-plugins/index.php' => 'unknown:index', 'wp-content/themes/index.php' => 'unknown:index' ), $this->listed() );
		$this->assertSame( 13, es_optimizer_core_get_scan()['files'], 'Four of them were looked at.' );

		$this->write( 'wp-content/index.php' );
		$this->assertSame( 'unknown:index', $this->listed()['wp-content/index.php'] ?? null );
	}

	/**
	 * A check that runs out of time goes on where it stopped, without a gap or a repetition.
	 *
	 * @return void
	 */
	public function test_a_check_goes_on_where_it_stopped(): void {
		$this->write( 'wp-admin/new.php' );
		$this->write( 'wp-includes/js/new.php' );
		$this->write( 'new.php' );
		$this->lose( 'wp-login.php' );
		$list = self::list_files();
		$base = (string) realpath( ABSPATH );

		$this->assertSame( 'scan_paused', es_optimizer_core_scan( false, 0.0 ) );
		$scan = es_optimizer_core_get_scan();
		$this->assertSame( array( array( 'wp-includes', '' ), array( 'wp-admin', '' ) ), $scan['pending'] );
		$this->assertSame( array( 0, array() ), array( $scan['files'], $scan['found'] ), 'The main folder comes last.' );
		$rounds = 0;

		// Each round has no time, so it checks one file.
		while ( array() !== $scan['pending'] && $rounds < 50 ) {
			++$rounds;
			[ $folder, $after ] = array_pop( $scan['pending'] );
			es_optimizer_core_scan_folder( $scan, $list, $base, $folder, $after, 0.0 );
		}

		$this->assertSame( array( 6, array( 'unknown' => 2 ) ), array( $scan['files'], $scan['counts'] ) );
		$this->assertSame( 10, $rounds, 'Six files, and one look at the end of each folder.' );

		$scan['pending'] = array( array( 'wp-includes', '' ) );
		$scan['seconds'] = 100.0;
		es_optimizer_core_save_scan( $scan );
		$this->assertSame( 'scanned', es_optimizer_core_scan( true ) );
		$done = es_optimizer_core_get_scan();
		$this->assertSame( array( 'unknown' => 4, 'missing' => 1 ), $done['counts'], 'Each file was counted again only in the folder that was left.' );
		$this->assertGreaterThan( 100.0, $done['seconds'] );

		$this->assertSame( 'scanned', es_optimizer_core_scan( true ) );
		$this->assertSame( array( 'unknown' => 3, 'missing' => 1 ), es_optimizer_core_get_scan()['counts'], 'Nothing was left, so it started again.' );
		$this->assertLessThan( 100.0, es_optimizer_core_get_scan()['seconds'] );
	}

	/**
	 * Going on after an update of WordPress starts a new check.
	 *
	 * @return void
	 */
	public function test_going_on_after_an_update(): void {
		$this->assertSame( 'scan_paused', es_optimizer_core_scan( false, 0.0 ) );
		$GLOBALS['es_optimizer_test']['wp_version'] = '7.2.1';

		$this->assertSame( 'scanned', es_optimizer_core_scan( true ) );
		$this->assertSame( 9, es_optimizer_core_get_scan()['files'] );
	}

	/**
	 * A result that cannot be stored is reported.
	 *
	 * @return void
	 */
	public function test_a_result_that_cannot_be_kept(): void {
		$GLOBALS['es_optimizer_test']['fail_site_option'] = true;

		$this->assertSame( 'scan_failed', es_optimizer_core_scan( false ) );
		$this->assertSame( 'scan_failed', es_optimizer_core_scan( false, 0.0 ) );
	}

	/**
	 * A folder that is not there is counted, and its files are missing.
	 *
	 * @return void
	 */
	public function test_a_missing_folder(): void {
		$this->remove( ABSPATH . 'wp-admin' );

		$this->assertSame( array( 'wp-admin/includes/file.php' => 'missing:missing', 'wp-admin/index.php' => 'missing:missing' ), $this->listed() );
		$this->assertSame( 1, es_optimizer_core_get_scan()['unread'] );
	}

	/**
	 * A linked folder is entered only where WordPress has one, and every other link is listed. Windows lets only administrators create links; CI runs on Linux.
	 *
	 * @return void
	 */
	public function test_links(): void {
		$outside = dirname( ABSPATH ) . '/shared';
		mkdir( $outside );
		file_put_contents( $outside . '/a.js', 'official wp-includes/js/a.js' );
		file_put_contents( $outside . '/index.php', 'other' );
		$this->assertTrue( es_optimizer_core_has_folder( self::list_files(), 'wp-includes/js' ) );
		$this->assertTrue( es_optimizer_core_has_folder( self::list_files(), 'wp-includes' ) );
		$this->assertFalse( es_optimizer_core_has_folder( self::list_files(), 'wp-includes/j' ) );
		$this->assertFalse( es_optimizer_core_has_folder( self::list_files(), 'includes' ) );

		if ( 'Windows' === PHP_OS_FAMILY ) {
			return;
		}

		$this->remove( ABSPATH . 'wp-includes/js' );
		$this->lose( 'wp-admin/index.php' );
		$this->lose( 'wp-login.php' );
		symlink( $outside, ABSPATH . 'wp-includes/js' );
		symlink( $outside, ABSPATH . 'wp-includes/other' );
		symlink( $outside . '/index.php', ABSPATH . 'wp-admin/index.php' );
		symlink( $outside . '/gone', ABSPATH . 'wp-login.php' );
		symlink( $outside, WP_CONTENT_DIR );

		$this->assertSame(
			array(
				'wp-admin/index.php'       => 'changed:changed',
				'wp-content/index.php'     => 'unknown:index',
				'wp-includes/js/index.php' => 'unknown:server_code',
				'wp-includes/other'        => 'unknown:link',
				'wp-login.php'             => 'changed:changed',
			),
			$this->listed()
		);
		$this->assertSame( 0, es_optimizer_core_get_scan()['unread'] );

		// Deleting a link leaves what it leads to. A file behind a link to another place is not touched.
		$ids = array_map( es_optimizer_uploads_id( ... ), array( 'wp-includes/other', 'wp-includes/js/index.php' ) );
		$this->assertSame( array( 'changed' => 1, 'skipped' => array( 'changed_since' => 1 ) ), es_optimizer_core_delete( $ids ) );
		$this->assertFalse( is_link( ABSPATH . 'wp-includes/other' ) );
		$this->assertFileExists( $outside . '/index.php' );
	}

	/**
	 * A file that cannot be read is counted, not listed.
	 *
	 * @return void
	 */
	public function test_a_file_that_cannot_be_read(): void {
		$scan = es_optimizer_uploads_new_scan();
		es_optimizer_core_check_file( $scan, self::list_files(), (string) realpath( ABSPATH ), 'wp-admin/gone.php' );
		$this->assertSame( array( 1, 1, array() ), array( $scan['files'], $scan['unread'], $scan['found'] ) );

		$file = $this->write( 'wp-admin/secret.php' );
		chmod( $file, 0000 );

		// Windows has no such permission, and an administrator reads every file.
		if ( ! is_readable( $file ) ) {
			$this->assertSame( array(), $this->listed() );
			$this->assertSame( 1, es_optimizer_core_get_scan()['unread'] );
		}

		chmod( $file, 0600 );
	}

	/**
	 * How bad a result is: changed files and unknown code are critical, other findings are not.
	 *
	 * @return void
	 */
	public function test_how_bad_a_result_is(): void {
		$judge = static function ( array $counts, array $files ): string {
			$scan           = es_optimizer_uploads_new_scan();
			$scan['counts'] = $counts;

			foreach ( $files as $path => [ $group, $reason ] ) {
				$scan['found'][ es_optimizer_uploads_id( $path ) ] = array( 'path' => $path, 'group' => $group, 'reason' => $reason, 'offset' => 0, 'size' => 0, 'modified' => 0, 'changed' => 0 );
			}

			return es_optimizer_core_judge_scan( $scan );
		};

		$this->assertSame( 'good', $judge( array(), array() ) );
		$this->assertSame( 'good', $judge( array( 'missing' => 1 ), array( 'readme.html' => array( 'missing', 'optional' ) ) ) );
		$this->assertSame( 'recommended', $judge( array( 'missing' => 2 ), array( 'readme.html' => array( 'missing', 'optional' ), 'wp-login.php' => array( 'missing', 'missing' ) ) ) );
		$this->assertSame( 'critical', $judge( array( 'changed' => 1 ), array( 'index.php' => array( 'changed', 'changed' ) ) ) );

		foreach ( array( 'old', 'private', 'unknown' ) as $reason ) {
			$this->assertSame( 'recommended', $judge( array( 'unknown' => 1 ), array( 'a' => array( 'unknown', $reason ) ) ), $reason );
		}

		foreach ( array( 'server_code', 'double_ending', 'rules', 'link', 'index' ) as $reason ) {
			$this->assertSame( 'critical', $judge( array( 'unknown' => 2 ), array( 'a' => array( 'unknown', $reason ), 'b' => array( 'unknown', 'old' ) ) ), $reason );
		}

		$this->assertSame( 'critical', $judge( array( 'unknown' => 2 ), array( 'a' => array( 'unknown', 'old' ) ) ), 'A file that was only counted may be code.' );
		$this->assertSame( array( 'changed' => 0, 'unknown' => 0, 'missing' => 0 ), es_optimizer_core_count_wrong( array( 'found' => array( 'x' => array( 'reason' => 'optional' ) ), 'counts' => array() ) + es_optimizer_uploads_new_scan() ) );
	}

	/**
	 * Only files that are not part of WordPress can be deleted. The others stay, whatever a request names.
	 *
	 * @return void
	 */
	public function test_delete(): void {
		$this->write( 'index.php', self::CODE );
		$this->write( 'new.php' );
		$this->write( 'wp-admin/new.php' );
		$this->write( 'wp-admin/keep.php' );
		$this->write( 'wp-content/mu-plugins/index.php' );
		$this->write( 'wp-config.php' );
		$this->listed();
		$ids = array_map( es_optimizer_uploads_id( ... ), array( 'index.php', 'new.php', 'wp-admin/new.php', 'wp-content/mu-plugins/index.php', 'wp-config.php', 'wp-login.php' ) );

		$this->assertSame( array( 'changed' => 3, 'skipped' => array( 'unlisted' => 3 ) ), es_optimizer_core_delete( $ids ) );
		$this->assertFileDoesNotExist( ABSPATH . 'new.php' );
		$this->assertFileDoesNotExist( ABSPATH . 'wp-admin/new.php' );
		$this->assertFileDoesNotExist( WP_CONTENT_DIR . '/mu-plugins/index.php' );

		foreach ( array( 'index.php', 'wp-config.php', 'wp-login.php', 'wp-admin/keep.php' ) as $path ) {
			$this->assertFileExists( ABSPATH . $path );
		}

		$scan = es_optimizer_core_get_scan();
		$this->assertSame( array( 'wp-admin/keep.php', 'index.php' ), array_column( $scan['found'], 'path' ) );
		$this->assertSame( array( 1, 1 ), array( $scan['counts']['unknown'], $scan['counts']['changed'] ) );
		$this->assertSame( array( 'changed' => 0, 'skipped' => array( 'unlisted' => 3 ) ), es_optimizer_core_delete( array_slice( $ids, 1, 3 ) ) );
		$this->assertSame( array( array( 'corefiles_delete', 3, array( 'wp-admin/new.php', 'new.php', 'wp-content/mu-plugins/index.php' ), '' ) ), self::history() );
	}

	/**
	 * A file that changed since the check is not deleted, and without a check nothing is.
	 *
	 * @return void
	 */
	public function test_what_is_not_deleted(): void {
		$file = $this->write( 'wp-admin/new.php' );
		$ids  = array( es_optimizer_uploads_id( 'wp-admin/new.php' ) );
		$this->assertSame( array( 'changed' => 0, 'skipped' => array( 'unlisted' => 1 ) ), es_optimizer_core_delete( $ids ) );

		$this->listed();
		$kept = $GLOBALS['es_optimizer_test']['site_options'];
		file_put_contents( $file, self::CODE . ' ' );
		$this->assertSame( array( 'changed' => 0, 'skipped' => array( 'changed_since' => 1 ) ), es_optimizer_core_delete( $ids ) );
		$this->assertFileExists( $file );
		$this->assertSame( $kept, $GLOBALS['es_optimizer_test']['site_options'] );

		// The result of another version names nothing.
		$this->listed();
		$GLOBALS['es_optimizer_test']['wp_version'] = '7.2.1';
		$this->assertSame( array( 'changed' => 0, 'skipped' => array( 'unlisted' => 1 ) ), es_optimizer_core_delete( $ids ) );
		$this->assertFileExists( $file );
	}

	/**
	 * A path that starts with wp-content stands in the content folder, wherever that is.
	 *
	 * @return void
	 */
	public function test_where_a_file_stands(): void {
		$place = static fn ( string $path ): array => es_optimizer_core_place( array( 'path' => $path, 'group' => 'unknown', 'reason' => 'x', 'offset' => 0, 'size' => 0, 'modified' => 0, 'changed' => 0 ) );
		$this->write( 'wp-content/index.php' );

		$found = $place( 'wp-content/themes/index.php' );
		$this->assertSame( array( realpath( WP_CONTENT_DIR ), 'themes/index.php', 'unknown' ), array( $found[0], $found[1]['path'], $found[1]['group'] ) );
		$found = $place( 'wp-admin/wp-content/a.php' );
		$this->assertSame( array( realpath( ABSPATH ), 'wp-admin/wp-content/a.php' ), array( $found[0], $found[1]['path'] ) );

		$this->remove( WP_CONTENT_DIR );
		$this->assertSame( '', es_optimizer_core_content_folder() );
		$this->assertSame( '', $place( 'wp-content/index.php' )[0], 'Without the folder nothing can be deleted in it.' );
	}

	/**
	 * A site that forbids changes to its files forbids the deletion too.
	 *
	 * @return void
	 */
	public function test_a_site_that_forbids_changes(): void {
		$this->assertTrue( es_optimizer_core_may_delete() );
		$GLOBALS['es_optimizer_test']['locked'] = true;
		$this->assertFalse( es_optimizer_core_may_delete() );
		$this->assertSame( array( 'es_optimizer_delete_unknown_files', 'es_optimizer_delete_unknown_files' ), $GLOBALS['es_optimizer_test']['file_mod_contexts'] );
	}

	/**
	 * The installed version can be installed again only while WordPress offers it, in its language when there is a choice.
	 *
	 * @return void
	 */
	public function test_what_wordpress_offers(): void {
		$offer = static fn ( string $locale, string $response = 'latest', string $current = '7.2' ): object => (object) array( 'response' => $response, 'current' => $current, 'locale' => $locale );
		$find  = static function ( mixed $offers ): ?array {
			$GLOBALS['es_optimizer_test']['core_updates'] = $offers;

			return es_optimizer_core_find_offer();
		};

		$this->assertNull( $find( false ), 'WordPress has not looked for updates yet.' );
		$this->assertSame( array( 'dismissed' => true ), $GLOBALS['es_optimizer_test']['core_updates_options'] );
		$this->assertNull( $find( array( 'text', new stdClass() ) ) );
		$this->assertNull( $find( array( $offer( 'en_US', 'upgrade', '7.3' ), $offer( 'en_US', 'latest', '7.1' ), $offer( 'en_US', 'development' ) ) ) );
		$this->assertSame( array( 'version' => '7.2', 'locale' => 'en_US' ), $find( array( $offer( 'de_DE' ), $offer( 'en_US' ) ) ) );
		$this->assertSame( array( 'version' => '7.2', 'locale' => 'de_DE' ), $find( array( $offer( 'de_DE' ), $offer( 'fr_FR' ) ) ), 'The first one, when none is in the language of the package.' );

		$GLOBALS['wp_local_package'] = 'fr_FR';
		$this->assertSame( array( 'version' => '7.2', 'locale' => 'fr_FR' ), $find( array( $offer( 'de_DE' ), $offer( 'fr_FR' ) ) ) );
	}
}
