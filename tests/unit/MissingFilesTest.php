<?php
/**
 * Tests for the check for missing files, and for its page.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/missing-files.php and includes/missing-files-page.php with the doubles from the bootstrap.
 */
final class MissingFilesTest extends EsOptimizerTestCase {

	private const ADDRESS = 'https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=missing';

	/**
	 * Database.
	 *
	 * @var Es_Optimizer_Test_Sqlite
	 */
	private $database;

	/**
	 * Uploads folder.
	 *
	 * @var string
	 */
	private $folder;

	/**
	 * Start with an empty database and an empty uploads folder.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database  = new Es_Optimizer_Test_Sqlite();
		$this->folder    = sys_get_temp_dir() . '/es-optimizer-missing-' . bin2hex( random_bytes( 6 ) );
		$GLOBALS['wpdb'] = $this->database;
		mkdir( $this->folder );

		$GLOBALS['es_optimizer_test']['uploads'] = $this->folder;
	}

	/**
	 * Remove the request, the database, the folder, and the kept scan.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		es_optimizer_test_remove_folder( $this->folder );
		unset( $_SERVER['REQUEST_METHOD'], $GLOBALS['wpdb'] );
		$_POST = array();
		delete_option( ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION );
		parent::tearDown();
	}

	/**
	 * Store an entry with its file.
	 *
	 * @param string               $file  File.
	 * @param array<int, string>   $sizes Dimensions of its smaller versions, which are written too.
	 * @param array<string, mixed> $meta  Other metadata, and fields of the post.
	 * @return int ID.
	 */
	private function add( string $file, array $sizes = array(), array $meta = array() ): int {
		foreach ( $sizes as $size ) {
			$name                   = str_replace( '-scaled', '', substr( basename( $file ), 0, -4 ) ) . "-$size.jpg";
			$meta['sizes'][ $size ] = array( 'file' => $name );
			es_optimizer_test_write_image( $this->folder . '/' . dirname( $file ) . '/' . $name, 'image/jpeg', 10, 10, 50 );
		}

		return es_optimizer_test_add_image( $this->database, $file, 1600, 1200, 1000, $meta );
	}

	/**
	 * Delete files of the uploads folder.
	 *
	 * @param string ...$files Files.
	 * @return void
	 */
	private function lose( string ...$files ): void {
		foreach ( $files as $file ) {
			// nosemgrep: php.lang.security.unlink-use.unlink-use
			unlink( $this->folder . '/' . $file );
		}
	}

	/**
	 * Judge an entry as the page does.
	 *
	 * @param int $entry_id ID.
	 * @return array{state: string, path: string, versions: int, missing: array<int, string>, original: string} What is known about its file.
	 */
	private function judge( int $entry_id ): array {
		return es_optimizer_missing_judge( $entry_id, es_optimizer_images_read_entry( get_post( $entry_id ) ), $this->folder );
	}

	/**
	 * Check the whole library, and get the result.
	 *
	 * @return array<string, mixed> Scan.
	 */
	private function scan(): array {
		$this->assertSame( 'scanned', es_optimizer_missing_scan( false ) );

		return es_optimizer_missing_get_scan() ?? array();
	}

	/**
	 * Print the page.
	 *
	 * @param array<string, string> $args Query arguments.
	 * @return string Markup.
	 */
	private function page( array $args = array() ): string {
		$_GET = $args;
		$page = $this->capture( 'es_optimizer_missing_render_tab' );
		$this->assert_elements_are_closed( $page );

		return $page;
	}

	/**
	 * Get the texts of the rows of the list on a page.
	 *
	 * @param string $page Markup.
	 * @return array<int, string> Texts, with a bar between the cells.
	 */
	private static function rows( string $page ): array {
		preg_match_all( '~<tr><td.*?</tr>~s', $page, $rows );

		return array_map( static fn ( string $row ): string => html_entity_decode( wp_strip_all_tags( str_replace( array( '<br />', '</td><td' ), array( ' / ', '</td> | <td' ), $row ) ) ), $rows[0] );
	}

	/**
	 * What counts is the file itself, and then its smaller versions.
	 *
	 * @return void
	 */
	public function test_states(): void {
		$entry_id = $this->add( '2027/01/photo.jpg', array( '150x150', '300x200' ) );
		$whole    = array( 'state' => 'there', 'path' => $this->folder . '/2027/01/photo.jpg', 'versions' => 2, 'missing' => array(), 'original' => '' );
		$this->assertSame( $whole, $this->judge( $entry_id ) );
		$this->assertArrayNotHasKey( 'asked_for_file', $GLOBALS['es_optimizer_test'], 'For a file in its place, no plugin is asked.' );

		$this->lose( '2027/01/photo-300x200.jpg' );
		$this->assertSame( array( 'state' => 'sizes', 'missing' => array( 'photo-300x200.jpg' ) ) + $whole, array_merge( array( 'state' => '', 'missing' => array() ), $this->judge( $entry_id ) ) );

		$this->lose( '2027/01/photo.jpg' );
		$this->assertSame( array( 'files', array( 'photo-300x200.jpg' ), 2 ), array( $this->judge( $entry_id )['state'], $this->judge( $entry_id )['missing'], $this->judge( $entry_id )['versions'] ) );
	}

	/**
	 * A folder with the name of the file is not the file.
	 *
	 * @return void
	 */
	public function test_a_folder_is_no_file(): void {
		$entry_id = $this->add( 'photo.jpg', array( '150x150' ) );
		$this->lose( 'photo.jpg', 'photo-150x150.jpg' );
		mkdir( $this->folder . '/photo.jpg' );
		$this->assertSame( 'files', $this->judge( $entry_id )['state'] );

		rmdir( $this->folder . '/photo.jpg' );
		es_optimizer_test_write_image( $this->folder . '/photo.jpg', 'image/jpeg', 10, 10, 50 );
		mkdir( $this->folder . '/photo-150x150.jpg' );
		$this->assertSame( 'sizes', $this->judge( $entry_id )['state'] );
	}

	/**
	 * The original that WordPress keeps beside a large upload can bring the file back.
	 *
	 * @return void
	 */
	public function test_the_original(): void {
		$entry_id = $this->add( '2027/big-scaled.jpg', array(), array( 'original_image' => 'big.jpg' ) );
		$this->assertSame( array( 'there', '' ), array( $this->judge( $entry_id )['state'], $this->judge( $entry_id )['original'] ), 'Many people delete the original on purpose.' );

		$this->lose( '2027/big-scaled.jpg' );
		es_optimizer_test_write_image( $this->folder . '/2027/big.jpg', 'image/jpeg', 10, 10, 50 );
		$this->assertSame( array( 'files', 'big.jpg' ), array( $this->judge( $entry_id )['state'], $this->judge( $entry_id )['original'] ) );
	}

	/**
	 * Broken metadata, and names that lead out of the folder, are passed over.
	 *
	 * @return void
	 */
	public function test_broken_metadata(): void {
		$sizes    = array( 'a' => 'text', 'b' => array(), 'c' => array( 'file' => '' ), 'd' => array( 'file' => array( 'x.jpg' ) ), 'e' => array( 'file' => '../secret.txt' ), 'f' => array( 'file' => 'photo-1x1.jpg' ), 'g' => array( 'file' => 'photo-1x1.jpg' ) );
		$entry_id = $this->add( 'photo.jpg', array(), array( 'sizes' => $sizes, 'original_image' => array( 'x' ) ) );
		$this->assertSame( array( 1, array( 'photo-1x1.jpg' ) ), array( $this->judge( $entry_id )['versions'], $this->judge( $entry_id )['missing'] ), 'Two sizes can have the same file.' );

		$entry_id = $this->add( 'other.jpg', array(), array( 'sizes' => 'text' ) );
		$this->assertSame( array( 'there', 0 ), array( $this->judge( $entry_id )['state'], $this->judge( $entry_id )['versions'] ) );
	}

	/**
	 * Where WordPress or a plugin says that the file is, and its address.
	 *
	 * @return array<string, array{0: string|false|null, 1: string|false|null, 2: string}> Path, address, and state; null for the answer of WordPress itself.
	 */
	public static function places(): array {
		return array(
			'nobody has moved it'               => array( null, null, 'files' ),
			'a stream of a storage service'     => array( 's3://bucket/photo.jpg', null, 'elsewhere' ),
			'the address of a storage service'  => array( null, 'https://bucket.storage.example/photo.jpg', 'elsewhere' ),
			'an address without a protocol'     => array( null, '//cdn.example/photo.jpg', 'elsewhere' ),
			'the address of the uploads folder' => array( null, 'https://Files.Site.example/photo.jpg', 'files' ),
			'the address of the site'           => array( null, 'http://site.example/photo.jpg', 'files' ),
			'the address of WordPress'          => array( null, 'https://core.site.example/photo.jpg', 'files' ),
			'an address without a host'         => array( null, '/uploads/photo.jpg', 'files' ),
			'no address'                        => array( null, false, 'files' ),
			'no path'                           => array( false, null, 'files' ),
		);
	}

	/**
	 * A file that a plugin keeps on another server is not missing.
	 *
	 * @param string|false|null $path  Path.
	 * @param string|false|null $url   Address.
	 * @param string            $state State.
	 * @return void
	 */
	#[DataProvider( 'places' )]
	public function test_files_on_another_server( string|false|null $path, string|false|null $url, string $state ): void {
		$GLOBALS['es_optimizer_test']['uploads_url'] = 'https://files.site.example/uploads';
		$GLOBALS['es_optimizer_test']['site_url']    = 'https://CORE.site.example';
		$entry_id                                    = $this->add( 'photo.jpg', array( '150x150' ) );
		$this->lose( 'photo.jpg', 'photo-150x150.jpg' );

		if ( null !== $path ) {
			$GLOBALS['es_optimizer_test']['attached_files'][ $entry_id ] = $path;
		}

		if ( null !== $url ) {
			$GLOBALS['es_optimizer_test']['attachment_urls'][ $entry_id ] = $url;
		}

		$judged = $this->judge( $entry_id );
		$this->assertSame( $state, $judged['state'] );
		$this->assertSame( 'files' === $state ? 1 : 0, $judged['versions'] );
		$this->assertSame( is_string( $path ) ? $path : $this->folder . '/photo.jpg', $judged['path'] );
	}

	/**
	 * A plugin can keep files in another folder of this server.
	 *
	 * @return void
	 */
	public function test_files_in_another_folder(): void {
		$entry_id = $this->add( 'photo.jpg', array( '150x150' ) );
		mkdir( $this->folder . '/private' );
		rename( $this->folder . '/photo.jpg', $this->folder . '/private/photo.jpg' );
		$GLOBALS['es_optimizer_test']['attached_files'][ $entry_id ] = $this->folder . '/private/photo.jpg';

		$judged = $this->judge( $entry_id );
		$this->assertSame( array( 'sizes', array( 'photo-150x150.jpg' ) ), array( $judged['state'], $judged['missing'] ), 'The smaller versions belong beside it.' );

		rename( $this->folder . '/photo-150x150.jpg', $this->folder . '/private/photo-150x150.jpg' );
		$this->assertSame( 'there', $this->judge( $entry_id )['state'] );
	}

	/**
	 * A check reads entries of every kind, but not the trash, and counts each file once.
	 *
	 * @return void
	 */
	public function test_a_check(): void {
		$this->add( 'there.jpg', array( '150x150' ) );
		$gone = $this->add( 'gone.jpg' );
		$this->add( 'gone.jpg' );
		$sizes = $this->add( 'sizes.jpg', array( '150x150' ) );
		$this->add( 'sizes.jpg', array( '150x150' ) );
		$video = $this->add( 'drawing.svg', array(), array( 'post' => array( 'post_mime_type' => 'video/mp4' ) ) );
		$moved = $this->add( 'moved.jpg' );
		$trash = $this->add( 'trash.jpg', array(), array( 'post' => array( 'post_status' => 'trash' ) ) );
		$other = $this->add( 'other.jpg', array(), array( 'post' => array( 'post_type' => 'page' ) ) );
		$none  = array( $this->add( 'a.jpg' ), $this->add( 'b.jpg' ) );
		$this->lose( 'gone.jpg', 'sizes-150x150.jpg', 'drawing.svg', 'moved.jpg', 'trash.jpg', 'other.jpg' );
		$this->database->query( 'DELETE FROM wp_postmeta WHERE post_id IN (' . implode( ',', $none ) . ')' );
		$GLOBALS['es_optimizer_test']['attachment_urls'][ $moved ] = 'https://cdn.example/moved.jpg';

		foreach ( $none as $entry_id ) {
			$GLOBALS['es_optimizer_test']['post_meta'][ $entry_id ] = array();
		}

		$scan = $this->scan();

		$this->assertSame( array( $gone, $video, ...$none ), array_values( $scan['lists']['files'] ), 'Entries without a file name are not the same file.' );
		$this->assertSame( array( $sizes ), array_values( $scan['lists']['sizes'] ) );
		$this->assertNotContains( $trash, $scan['lists']['files'] );
		$this->assertNotContains( $other, $scan['lists']['files'] );
		$this->assertSame( array( 'entries' => 9, 'elsewhere' => 1, 'gone' => 5, 'files' => 4, 'sizes' => 1 ), array_intersect_key( $scan, array_flip( array( 'entries', 'elsewhere', 'gone', 'files', 'sizes' ) ) ) );
		$this->assertEqualsWithDelta( time(), $scan['time'], 2 );
		$this->assertGreaterThan( 0.0, $scan['seconds'] );
		$this->assertLessThan( 60.0, $scan['seconds'] );
		$this->assertTrue( $scan['is_done'] );
		$this->assertFalse( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION ], 'It does not load on every page.' );
	}

	/**
	 * A check that runs out of time goes on where it stopped, with at least one entry per click.
	 *
	 * @return void
	 */
	public function test_a_check_in_parts(): void {
		$ids = array( $this->add( 'a.jpg' ), $this->add( 'b.jpg' ), $this->add( 'c.jpg' ) );
		$this->lose( 'a.jpg', 'c.jpg' );

		foreach ( $ids as $number => $entry_id ) {
			$this->assertSame( 'scan_paused', es_optimizer_missing_scan( 0 !== $number, 0.0 ) );
			$scan = es_optimizer_missing_get_scan();
			$this->assertSame( array( $number + 1, $entry_id, false ), array( $scan['entries'] ?? 0, $scan['after'] ?? 0, $scan['is_done'] ?? null ) );
		}

		$seconds = $scan['seconds'] ?? 0.0;
		$this->assertSame( 'scanned', es_optimizer_missing_scan( true, 0.0 ) );
		$scan = es_optimizer_missing_get_scan();
		$this->assertSame( array( 3, 2, true ), array( $scan['entries'] ?? 0, $scan['files'] ?? 0, $scan['is_done'] ?? null ) );
		$this->assertGreaterThan( $seconds, $scan['seconds'] ?? 0.0, 'The time of all parts.' );

		$this->assertSame( 'scan_paused', es_optimizer_missing_scan( true, 0.0 ), 'A finished check starts again.' );
		$this->assertSame( 1, es_optimizer_missing_get_scan()['entries'] ?? 0 );
		$this->assertSame( 'scan_paused', es_optimizer_missing_scan( false, 0.0 ), 'So does one that is not to go on.' );
		$this->assertSame( 1, es_optimizer_missing_get_scan()['entries'] ?? 0 );
	}

	/**
	 * A library is read in parts, and all of them in one click when there is time.
	 *
	 * @return void
	 */
	public function test_more_entries_than_one_query_reads(): void {
		for ( $number = 0; $number <= ES_SITE_OPTIMIZER_IMAGES_BATCH; $number++ ) {
			$this->add( $number . '.jpg' );
		}

		$this->assertSame( ES_SITE_OPTIMIZER_IMAGES_BATCH + 1, $this->scan()['entries'] );
	}

	/**
	 * Entries whose file is not in the uploads folder are read together, and WordPress does not keep them.
	 *
	 * @return void
	 */
	public function test_many_missing_files(): void {
		$this->add( 'there.jpg' );
		$GLOBALS['es_optimizer_test']['flushes'] = 0;
		$this->scan();
		$this->assertSame( array( 0, false ), array( $GLOBALS['es_optimizer_test']['flushes'], isset( $GLOBALS['es_optimizer_test']['primed'] ) ), 'Nothing is missing.' );

		$lost = array( $this->add( 'a.jpg' ), $this->add( 'b.jpg' ) );
		$this->lose( 'a.jpg', 'b.jpg' );
		$this->scan();
		$this->assertSame( array( 1, array( array( $lost, false ) ) ), array( $GLOBALS['es_optimizer_test']['flushes'], $GLOBALS['es_optimizer_test']['primed'] ) );

		$GLOBALS['es_optimizer_test']['cache_keeps_all'] = true;
		$this->assertSame( 2, $this->scan()['files'] );
		$this->assertSame( 1, $GLOBALS['es_optimizer_test']['flushes'], 'Only a cache that can forget is asked to.' );
	}

	/**
	 * A check that cannot read the database, or cannot keep its result, says so.
	 *
	 * @return void
	 */
	public function test_a_check_that_fails(): void {
		$this->add( 'a.jpg' );
		$GLOBALS['es_optimizer_test']['fail_update'] = array( ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION );
		$kept                                        = es_optimizer_missing_scan( false );
		unset( $GLOBALS['es_optimizer_test']['fail_update'] );
		es_optimizer_missing_scan( false, 0.0 );
		unset( $GLOBALS['wpdb'] );

		$this->assertSame( array( 'scan_failed', 'scan_failed' ), array( $kept, es_optimizer_missing_scan( true ) ) );
		$this->assertFalse( es_optimizer_missing_get_scan()['is_done'] ?? null );
	}

	/**
	 * Each list keeps a limited number of entries, and the numbers still count all of them.
	 *
	 * @return void
	 */
	public function test_the_longest_list(): void {
		$scan = es_optimizer_missing_new_scan();

		for ( $number = 1; $number <= ES_SITE_OPTIMIZER_MISSING_MAX_FOUND + 1; $number++ ) {
			es_optimizer_missing_note( $scan, $number, $number . '.jpg', 'files' );
		}

		$this->assertSame( array( 1001, 1001, 0 ), array( $scan['files'], $scan['gone'], $scan['sizes'] ) );
		$this->assertSame( range( 1, 1000 ), array_values( $scan['lists']['files'] ) );
		update_option( ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION, $scan );
		$page = $this->page();
		$this->assertStringContainsString( '<p>This list keeps the first 1,000 of the 1,001 entries found. After you have dealt with these, check again for the others.</p>', $page );
		$this->assertStringContainsString( 'Page 1 of 20.', $page );
	}

	/**
	 * A kept scan that somebody has changed does no harm.
	 *
	 * @return void
	 */
	public function test_broken_scans(): void {
		foreach ( array( 'text', array(), array( 'lists' => 'text' ) ) as $broken ) {
			update_option( ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION, $broken );
			$this->assertNull( es_optimizer_missing_get_scan() );
		}

		foreach ( array( array( 'seconds' => '5', 'is_done' => 1 ), array() ) as $broken ) {
			update_option( ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION, array( 'lists' => array() ) + $broken );
			$this->assertSame( es_optimizer_missing_new_scan(), es_optimizer_missing_get_scan() );
		}

		update_option( ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION, array( 'lists' => array( 'files' => 'text', 'sizes' => array( 'a' => '7', 'b' => array() ), 'more' => array( 1 ) ), 'files' => '3', 'entries' => array(), 'seconds' => 1.5, 'is_done' => true ) );
		$this->assertSame( array( 'seconds' => 1.5, 'is_done' => true, 'files' => 3, 'lists' => array( 'files' => array(), 'sizes' => array( 'a' => 7, 'b' => 0 ) ) ), array_intersect_key( es_optimizer_missing_get_scan() ?? array(), array_flip( array( 'seconds', 'is_done', 'files', 'lists' ) ) ) );
	}

	/**
	 * When half of the files or more are missing, the folder is the problem.
	 *
	 * @return void
	 */
	public function test_a_missing_folder(): void {
		$is_gone = static fn ( int $gone, int $entries, int $elsewhere = 0 ): bool => es_optimizer_missing_is_folder_gone( array( 'gone' => $gone, 'entries' => $entries, 'elsewhere' => $elsewhere ) + es_optimizer_missing_new_scan() );

		$this->assertSame( array( false, true, true, false, true, false ), array( $is_gone( 2, 2 ), $is_gone( 3, 3 ), $is_gone( 50, 100 ), $is_gone( 49, 100 ), $is_gone( 5, 20, 10 ), $is_gone( 0, 0 ) ) );

		foreach ( array( 'a', 'b', 'c' ) as $name ) {
			$this->add( $name . '.jpg' );
			$this->lose( $name . '.jpg' );
		}

		$this->scan();
		$this->assertMatchesRegularExpression( '~<div class="notice notice-warning inline"><p><strong>At least half of the files are missing\.</strong> Then the uploads folder itself [^<]+ do not delete these entries\.</p></div>~', $this->page() );

		foreach ( range( 1, 4 ) as $number ) {
			$this->add( $number . '.jpg' );
		}

		$this->scan();
		$this->assertStringNotContainsString( 'notice-warning', $this->page() );
	}

	/**
	 * A request needs the form of this page, the capability, and the nonce.
	 *
	 * @return void
	 */
	public function test_who_may_start_a_check(): void {
		$this->assertNull( es_optimizer_missing_process_request() );
		$_POST                     = array( 'es_optimizer_missing_action' => 'scan' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertNull( es_optimizer_missing_process_request() );
		$_SERVER['REQUEST_METHOD'] = 'POST';

		$stopped = function ( mixed $action, int $status ): string {
			$_POST = array( 'es_optimizer_missing_action' => $action );

			try {
				es_optimizer_missing_process_request();
			} catch ( Es_Optimizer_Test_Die $error ) {
				$this->assertSame( $status, $error->getCode() );

				return $error->getMessage();
			}

			$this->fail( 'The request was not stopped.' );
		};

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'upload_files' );
		$this->assertSame( 'You do not have sufficient permissions to look for missing files.', $stopped( 'scan', 403 ) );
		$this->assertArrayNotHasKey( 'nonce_checked', array_filter( $GLOBALS['es_optimizer_test'] ) );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$this->assertSame( array( 'Unknown action.', 'Unknown action.', 'Unknown action.' ), array( $stopped( 'delete', 400 ), $stopped( array( 'scan' ), 400 ), $stopped( '', 400 ) ) );

		$GLOBALS['es_optimizer_test']['nonce_ok'] = false;
		$this->assertSame( 'The link you followed has expired.', $stopped( 'scan', 0 ), 'The stand-in for the check of WordPress gives no status.' );
		$this->assertSame( array( 'es_optimizer_missing' ), array_unique( $GLOBALS['es_optimizer_test']['nonce_checked'] ) );
		$this->assertNull( es_optimizer_missing_get_scan() );

		es_optimizer_add_settings_page();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-settings_page_es-optimizer-settings', 'es_optimizer_missing_handle_request' ) );
	}

	/**
	 * A check leads back to the page. Only the button to go on keeps what was read before.
	 *
	 * @return void
	 */
	public function test_check_action(): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';

		foreach ( array( 'scan_on' => 1234, 'scan' => 0 ) as $action => $entries ) {
			update_option( ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION, array( 'entries' => 1234 ) + es_optimizer_missing_new_scan() );
			$_POST = array( 'es_optimizer_missing_action' => $action );
			$this->assertSame( html_entity_decode( self::ADDRESS ) . '&es_notice=scanned', es_optimizer_missing_process_request() );
			$this->assertSame( $entries, es_optimizer_missing_get_scan()['entries'] ?? null );
		}
	}

	/**
	 * Before a check the page has its help and one button. Opening it checks nothing.
	 *
	 * @return void
	 */
	public function test_page_before_a_check(): void {
		$page = $this->page( array( 'es_notice' => 'scan_failed' ) );

		$this->assertStringContainsString( '<h2>Missing Files</h2>', $page );
		$this->assertStringContainsString( 'It only reports, and never changes an entry or a file.', $page );
		$this->assertStringContainsString( '<div class="es-optimizer-scan"><p>The files of this site have not been checked yet.</p><form method="post" action="' . self::ADDRESS . '"', $page );
		$this->assertStringContainsString( 'The check could not read the database', $page );
		$this->assertSame( 1, substr_count( $page, '<form' ) );
		$this->assertStringContainsString( '<input type="hidden" name="_wpnonce" value="nonce-es_optimizer_missing" /><input type="hidden" name="es_optimizer_missing_action" value="scan" /><input type="submit"', $page );
		$this->assertStringContainsString( 'value="Look for missing files"', $page );
		$this->assertStringContainsString( '</form><span class="description">Each click works for about 15 seconds at most.</span></div>', $page );
		$this->assertStringNotContainsString( 'es-optimizer-list-title', $page );
		$this->assertNull( es_optimizer_missing_get_scan() );
	}

	/**
	 * A check that stopped has a button to go on, and its lists so far.
	 *
	 * @return void
	 */
	public function test_page_of_a_check_that_stopped(): void {
		$this->add( 'a.jpg' );
		$this->add( 'b.jpg' );
		$this->lose( 'a.jpg' );
		es_optimizer_missing_scan( false, 0.0 );
		$page = $this->page();

		$this->assertStringContainsString( '<p>Not finished yet; stopped ', $page );
		$this->assertStringContainsString( 'name="es_optimizer_missing_action" value="scan_on"', $page );
		$this->assertStringContainsString( 'value="Continue the check"', $page );
		$this->assertStringContainsString( 'value="Check again from the start"', $page );
		$this->assertCount( 1, self::rows( $page ) );

		es_optimizer_missing_scan( true );
		$this->assertStringNotContainsString( 'Continue the check', $this->page() );
	}

	/**
	 * What the page says about a check.
	 *
	 * @return void
	 */
	public function test_description_of_a_check(): void {
		$scan     = array( 'is_done' => true, 'time' => 1700000000, 'entries' => 1234, 'seconds' => 2.345 ) + es_optimizer_missing_new_scan();
		$describe = static fn ( array $values ): array => array_slice( es_optimizer_missing_describe_scan( $values + $scan ), 1 );

		$this->assertSame( array( 'Checked ' . es_optimizer_autoload_format_time( 1700000000 ) . '. Media Library entries read: 1,234. Time: 2.35 seconds.', 'No file of the Media Library is missing.' ), es_optimizer_missing_describe_scan( $scan ) );
		$this->assertSame( 'Not finished yet; stopped ' . es_optimizer_autoload_format_time( 1700000000 ) . '. Media Library entries read so far: 1,234. Time so far: 2.35 seconds.', es_optimizer_missing_describe_scan( array( 'is_done' => false ) + $scan )[0] );
		$this->assertSame( array( '1 file of the Media Library is missing.' ), $describe( array( 'files' => 1 ) ) );
		$this->assertSame( array( '1,200 files of the Media Library are missing. 1 file is there, but not all of its smaller versions.' ), $describe( array( 'files' => 1200, 'sizes' => 1 ) ) );
		$this->assertSame( array( '1,200 files are there, but not all of their smaller versions.' ), $describe( array( 'sizes' => 1200 ) ) );
		$this->assertStringStartsWith( '1 entry has no file on this server, but an address on another one', $describe( array( 'elsewhere' => 1 ) )[1] );
		$this->assertStringStartsWith( '1,200 entries have no file on this server, but an address on another one', $describe( array( 'elsewhere' => 1200 ) )[1] );
	}

	/**
	 * Without a missing file there is no list.
	 *
	 * @return void
	 */
	public function test_page_without_missing_files(): void {
		$this->add( 'a.jpg' );
		$this->scan();
		$page = $this->page();

		$this->assertStringContainsString( 'No file of the Media Library is missing.', $page );
		$this->assertStringNotContainsString( 'es-optimizer-list-title', $page );
	}

	/**
	 * The lists say what is missing, where it belongs, and what is still there.
	 *
	 * @return void
	 */
	public function test_lists(): void {
		$GLOBALS['es_optimizer_test']['content_posts'][900] = array( 'post_title' => 'Home & <b>garden</b>' );

		$photo = $this->add( '2027/01/photo-scaled.jpg', array( '150x150', '300x200', '1024x768' ), array( 'original_image' => 'photo.jpg', 'post' => array( 'post_parent' => 900, 'post_title' => ' A "photo" <i>x</i> ', 'post_date' => '2027-01-02 03:04:05' ) ) );
		es_optimizer_test_write_image( $this->folder . '/2027/01/photo.jpg', 'image/jpeg', 10, 10, 50 );
		$this->add( 'plain.jpg', array( '150x150' ) );
		$sizes = $this->add( 'sizes.jpg', array( '150x150', '300x200', '768x512' ), array( 'post' => array( 'post_date' => '2026-12-31 23:59:59' ) ) );
		$this->add( 'one.jpg', array(), array( 'sizes' => array( 'odd' => array( 'file' => 'odd name.jpg' ) ) ) );
		$this->add( 'fine.jpg' );
		$this->lose( '2027/01/photo-scaled.jpg', '2027/01/photo-300x200.jpg', 'plain.jpg', 'plain-150x150.jpg', 'sizes-150x150.jpg', 'sizes-768x512.jpg' );
		$this->scan();

		$page = $this->page();
		$this->assertStringContainsString( '<a href="' . self::ADDRESS . '&amp;view=files" class="current" aria-current="page">File is missing (2)</a> |', $page );
		$this->assertStringContainsString( '<a href="' . self::ADDRESS . '&amp;view=sizes">Smaller versions are missing (2)</a>', $page );
		$this->assertSame(
			array(
				'A "photo" x / Edit A "photo" xShow more details | 2027/01/photo-scaled.jpg | The file itself. The original upload is still there: photo.jpg. 2 smaller versions are still there. | 2027-01-02 | Home & garden',
				'plain / Edit plainShow more details | plain.jpg | The file itself. |  | No post or page',
			),
			self::rows( $page )
		);
		$this->assert_cells_name_their_columns( $page );
		$this->assertStringNotContainsString( 'View the file', $page, 'It leads nowhere.' );
		$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">Media Library entries with missing files</h2><nav aria-label="Lists of entries">', $page );
		$this->assertMatchesRegularExpression( '~</div><p>Where a page uses one of these, [^<]+</p><table~', $page );
		$this->assertStringContainsString( '</table><p>&quot;Uploaded to&quot; names the post or page in which the file was added; the check does not know where else it is used.</p>', $page );

		$page = $this->page( array( 'view' => 'sizes' ) );
		$this->assertSame(
			array(
				'sizes / Edit sizes | View the file sizesShow more details | sizes.jpg | 2 of 3 smaller versions: 150x150, 768x512 | 2026-12-31 | No post or page',
				'one / Edit one | View the file oneShow more details | one.jpg | 1 of 1 smaller version: odd name.jpg |  | No post or page',
			),
			self::rows( $page )
		);
		$this->assertStringContainsString( 'wp media regenerate --only-missing', $page );
		$this->assertSame( array( $photo, $sizes ), array( array_values( es_optimizer_missing_get_scan()['lists']['files'] ?? array() )[0] ?? 0, array_values( es_optimizer_missing_get_scan()['lists']['sizes'] ?? array() )[0] ?? 0 ) );
	}

	/**
	 * The list with something on it opens first, and the other one says that it is empty.
	 *
	 * @return void
	 */
	public function test_which_list_opens_first(): void {
		$this->add( 'a.jpg', array( '150x150' ) );
		$this->lose( 'a-150x150.jpg' );
		$this->scan();

		$this->assertStringContainsString( 'class="current" aria-current="page">Smaller versions are missing (1)</a>', $this->page() );
		$this->assertStringContainsString( 'class="current" aria-current="page">Smaller versions are missing (1)</a>', $this->page( array( 'view' => 'other' ) ) );
		$page = $this->page( array( 'view' => 'files' ) );
		$this->assertStringContainsString( '<p>Nothing of this kind was found.</p>', $page );
		$this->assertStringNotContainsString( 'Where a page uses one of these', $page );
		$this->assertStringNotContainsString( '<table', $page );
	}

	/**
	 * Entries that were deleted or put right since the check are not shown.
	 *
	 * @return void
	 */
	public function test_entries_that_were_dealt_with(): void {
		$deleted = $this->add( 'deleted.jpg' );
		$this->add( 'back.jpg' );
		$this->add( 'partly.jpg', array( '150x150' ) );
		$this->add( 'still.jpg' );
		$this->lose( 'deleted.jpg', 'back.jpg', 'partly.jpg', 'partly-150x150.jpg', 'still.jpg' );
		$this->scan();

		unset( $GLOBALS['es_optimizer_test']['content_posts'][ $deleted ] );
		es_optimizer_test_write_image( $this->folder . '/back.jpg', 'image/jpeg', 10, 10, 50 );
		$this->assertStringContainsString( '<p>2 entries of this page of the list were deleted or put right since the check, so they are not shown.</p>', $this->page() );

		es_optimizer_test_write_image( $this->folder . '/partly.jpg', 'image/jpeg', 10, 10, 50 );
		$this->assertCount( 1, self::rows( $this->page() ), 'This one belongs to the other list now.' );

		es_optimizer_test_write_image( $this->folder . '/still.jpg', 'image/jpeg', 10, 10, 50 );
		$page = $this->page();
		$this->assertStringContainsString( '<p>4 entries of this page', $page );
		$this->assertStringNotContainsString( '<table', $page );
		$this->assertStringNotContainsString( 'this page of the list', str_replace( '4 entries of this page of the list', '', $page ) );
	}

	/**
	 * A long list has pages, which stay within the same list.
	 *
	 * @return void
	 */
	public function test_pages_of_the_list(): void {
		for ( $number = 1; $number <= ES_SITE_OPTIMIZER_IMAGES_PER_PAGE + 1; $number++ ) {
			$this->add( $number . '.jpg' );
			$this->lose( $number . '.jpg' );
		}

		$this->scan();
		$first = $this->page();
		$this->assertCount( 50, self::rows( $first ) );
		$this->assertStringContainsString( 'Page 1 of 2. <a href="' . self::ADDRESS . '&amp;view=files&amp;paged=2">Next page</a>', $first );
		$this->assertStringNotContainsString( 'of this page of the list', $first );

		$second = $this->page( array( 'paged' => '9' ) );
		$this->assertStringStartsWith( '51 /', self::rows( $second )[0] ?? '' );
		$this->assertStringContainsString( 'Page 2 of 2.', $second );
		$this->assertSame( $first, $this->page( array( 'paged' => '0' ) ) );

		$this->add( 'sizes.jpg', array( '150x150' ) );
		$this->lose( 'sizes-150x150.jpg' );
		$this->scan();
		$this->assertStringNotContainsString( 'Page 1', $this->page( array( 'view' => 'sizes' ) ) );
	}

	/**
	 * The place is named below the folder of WordPress, and no path of the server is shown.
	 *
	 * @return void
	 */
	public function test_places_and_sizes(): void {
		$this->assertSame( 'wp-content/uploads/a.jpg', es_optimizer_missing_get_place( ABSPATH . 'wp-content/uploads/a.jpg', 'a.jpg' ) );
		$this->assertSame( '2027/a.jpg', es_optimizer_missing_get_place( '/srv/files/2027/a.jpg', '2027/a.jpg' ) );
		$this->assertSame( 'Unknown: WordPress has no file name for this entry.', es_optimizer_missing_get_place( ABSPATH . 'wp-content/uploads', '' ) );
		$this->assertSame( array( '300x200', '300x200', 'a-300.jpg', 'a-300x200', 'x300x200.jpg' ), array_map( es_optimizer_missing_get_size( ... ), array( 'a-300x200.jpg', 'a-1x1.b-300x200.webp', 'a-300.jpg', 'a-300x200', 'x300x200.jpg' ) ) );
		$this->assertSame( 'The file itself. 1 smaller version is still there.', es_optimizer_missing_describe_entry( array( 'state' => 'files', 'path' => '', 'versions' => 3, 'missing' => array( 'a', 'b' ), 'original' => '' ) ) );
	}

	/**
	 * The Overview names what was found.
	 *
	 * @return void
	 */
	public function test_overview(): void {
		$found = static function ( array $values ): array {
			update_option( ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION, $values + array( 'time' => 1700000000, 'is_done' => true ) + es_optimizer_missing_new_scan() );

			return es_optimizer_overview_find_missing();
		};

		$this->assertSame( array( array( 'state' => 'unchecked', 'text' => 'The Media Library has not been checked for missing files yet.', 'time' => 0 ) ), es_optimizer_overview_find_missing() );
		$this->assertSame( array( array( 'state' => 'unchecked', 'text' => 'The check for missing files is not finished.', 'time' => 1700000000 ) ), $found( array( 'is_done' => false, 'files' => 1 ) ) );
		$this->assertSame( array( array( 'state' => 'good', 'text' => 'No file of the Media Library is missing.', 'time' => 1700000000 ) ), $found( array( 'elsewhere' => 5 ) ) );
		$this->assertSame( array( array( 'state' => 'recommended', 'text' => '2 files of the Media Library are missing.', 'time' => 1700000000 ) ), $found( array( 'files' => 2 ) ) );
		$this->assertSame( array( array( 'state' => 'recommended', 'text' => '1 file is there, but not all of its smaller versions.', 'time' => 1700000000 ) ), $found( array( 'sizes' => 1 ) ) );
	}
}
