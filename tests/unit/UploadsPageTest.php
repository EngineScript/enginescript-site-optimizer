<?php
/**
 * Tests for the Uploads Scan page: requests, the confirmation before deletion, the result notices, the lists, and the preview.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/uploads-page.php with a real folder and the doubles from the bootstrap.
 */
final class UploadsPageTest extends EsOptimizerTestCase {

	/**
	 * Uploads folder of the test.
	 *
	 * @var string
	 */
	private string $folder = '';

	/**
	 * Create an uploads folder and the capabilities to scan it.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->folder = sys_get_temp_dir() . '/es-optimizer-uploads-page-' . getmypid();
		mkdir( $this->folder );
		$GLOBALS['es_optimizer_test']['uploads'] = $this->folder;
		$GLOBALS['wpdb']                         = new wpdb();
	}

	/**
	 * Remove the folder, the request, and the database double.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( array_diff( (array) scandir( $this->folder ), array( '.', '..' ) ) as $name ) {
			// nosemgrep: php.lang.security.unlink-use.unlink-use
			unlink( $this->folder . '/' . $name );
		}

		rmdir( $this->folder );
		unset( $GLOBALS['wpdb'], $_SERVER['REQUEST_METHOD'] );
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * Write files with harmless PHP code, or the given contents, and scan them.
	 *
	 * @param array<string, string|null> $files Contents by name; null for code.
	 * @return array<int, string> IDs of the files, in the order given.
	 */
	private function scan( array $files ): array {
		foreach ( $files as $name => $contents ) {
			file_put_contents( $this->folder . '/' . $name, $contents ?? "<?php\necho 'sample';\n" );
		}

		clearstatcache();
		$this->assertTrue( es_optimizer_uploads_scan( false ) );

		return array_map( es_optimizer_uploads_id( ... ), array_map( strval( ... ), array_keys( $files ) ) );
	}

	/**
	 * Keep a scan with the given files, without files on the disk.
	 *
	 * @param array<int, array<string, mixed>> $files  Parts of each file.
	 * @param array<string, mixed>             $others Other parts of the scan.
	 * @return void
	 */
	private function keep( array $files, array $others = array() ): void {
		$scan = array_merge( es_optimizer_uploads_new_scan(), array( 'time' => 1700000000, 'pending' => array() ), $others );

		foreach ( $files as $file ) {
			$file                    += array( 'path' => 'a.php', 'group' => 'server', 'reason' => 'server_code', 'offset' => 0, 'size' => 10, 'modified' => 1700000000, 'changed' => 1700000000 );
			$scan['found'][ es_optimizer_uploads_id( $file['path'] ) ] = $file;
			$scan['counts'][ $file['group'] ] ??= 0;
			++$scan['counts'][ $file['group'] ];
		}

		es_optimizer_uploads_save_scan( $scan );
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
		$url                       = es_optimizer_uploads_process_request();

		if ( null === $url ) {
			return null;
		}

		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );

		return $args;
	}

	/**
	 * Run a callback and return the message of the wp_die() it raises.
	 *
	 * @param callable $callback Callback expected to die.
	 * @return string Message.
	 */
	private function die_message( callable $callback ): string {
		try {
			$callback();
		} catch ( Es_Optimizer_Test_Die $error ) {
			return $error->getMessage();
		}

		$this->fail( 'The callback did not die.' );
	}

	/**
	 * Print the page.
	 *
	 * @param array<string, string> $args Query arguments.
	 * @return string Markup.
	 */
	private function page( array $args = array() ): string {
		$_GET = $args;

		return $this->capture( 'es_optimizer_uploads_render_tab' );
	}

	/**
	 * Nothing happens without the page's own form.
	 *
	 * @return void
	 */
	public function test_nothing_happens_without_the_form(): void {
		$this->assertNull( es_optimizer_uploads_process_request() );
		$this->assertNull( $this->post( array( 'es_optimizer_users_action' => 'delete' ) ) );

		$_POST                     = array( 'es_optimizer_uploads_action' => 'scan' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertNull( es_optimizer_uploads_process_request() );
		$this->assertNull( es_optimizer_uploads_get_scan() );

		es_optimizer_add_settings_page();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-settings_page_es-optimizer-settings', 'es_optimizer_uploads_handle_request' ) );
	}

	/**
	 * A request needs the capability, and the nonce of this page.
	 *
	 * @return void
	 */
	public function test_a_request_needs_the_capability_and_the_nonce(): void {
		$ids     = $this->scan( array( 'a.php' => null ) );
		$request = fn (): ?array => $this->post( array( 'es_optimizer_uploads_action' => 'delete_confirmed', 'file_ids' => $ids, 'confirm_delete' => '1' ) );
		$refused = 'You do not have sufficient permissions to scan the uploads folder.';

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'upload_files' );
		$this->assertSame( $refused, $this->die_message( $request ) );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$GLOBALS['es_optimizer_test']['multisite']    = true;
		$this->assertSame( $refused, $this->die_message( $request ), 'The administrator of one site of a network.' );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_network_options' );
		$this->assertSame( $refused, $this->die_message( $request ) );

		$GLOBALS['es_optimizer_test']['multisite']    = false;
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$GLOBALS['es_optimizer_test']['nonce_ok']     = false;
		$this->assertSame( 'The link you followed has expired.', $this->die_message( $request ) );
		$this->assertSame( array( 'es_optimizer_uploads' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );
		$this->assertFileExists( $this->folder . '/a.php' );
	}

	/**
	 * An unknown action stops the request.
	 *
	 * @return void
	 */
	public function test_an_unknown_action_stops_the_request(): void {
		$this->assertSame( 'Unknown action.', $this->die_message( fn () => $this->post( array( 'es_optimizer_uploads_action' => 'delete_all' ) ) ) );
		$this->assertSame( 'Unknown action.', $this->die_message( fn () => $this->post( array( 'es_optimizer_uploads_action' => array( 'scan' ) ) ) ) );
	}

	/**
	 * A scan leads back to the list that was shown, and says how far it got.
	 *
	 * @return void
	 */
	public function test_scan_action(): void {
		file_put_contents( $this->folder . '/a.php', 'x' );
		$address = array( 'page' => 'es-optimizer-settings', 'tab' => 'uploads' );

		$this->assertSame( $address + array( 'view' => 'private', 'es_notice' => 'scanned' ), $this->post( array( 'es_optimizer_uploads_action' => 'scan', 'es_view' => 'private' ) ) );
		$this->assertSame( 'server', $this->post( array( 'es_optimizer_uploads_action' => 'scan', 'es_view' => 'other' ) )['view'] ?? null );
		$this->assertSame( 'server', $this->post( array( 'es_optimizer_uploads_action' => 'scan', 'es_view' => array( 'private' ) ) )['view'] ?? null );
		$this->assertSame( 1, es_optimizer_uploads_get_scan()['files'] );

		// The kept scan has finished, so going on finds nothing more to do; a new one finds the new file.
		file_put_contents( $this->folder . '/b.php', 'x' );
		$this->assertSame( 'scanned', $this->post( array( 'es_optimizer_uploads_action' => 'scan_on' ) )['es_notice'] ?? null );
		$this->assertSame( 1, es_optimizer_uploads_get_scan()['files'] );
		$this->post( array( 'es_optimizer_uploads_action' => 'scan' ) );
		$this->assertSame( 2, es_optimizer_uploads_get_scan()['files'] );

		$GLOBALS['es_optimizer_test']['uploads'] = $this->folder . '/missing';
		$this->assertSame( 'scan_failed', $this->post( array( 'es_optimizer_uploads_action' => 'scan' ) )['es_notice'] ?? null );
	}

	/**
	 * Deleting takes two steps: the page asks, and the box must be ticked.
	 *
	 * @return void
	 */
	public function test_deleting_needs_the_confirmation(): void {
		$ids  = $this->scan( array( 'a.php' => null, 'b.php' => null ) );
		$form = array( 'es_view' => 'server', 'file_ids' => array( $ids[0], 'f00000000000000000000' ) );

		$this->assertNull( $this->post( array( 'es_optimizer_uploads_action' => 'delete' ) + $form ) );
		$page = $this->page();
		$this->assertStringContainsString( 'Delete 1 file permanently?</h2>', $page );
		$this->assertStringContainsString( '<strong>This cannot be undone.</strong>', $page );
		$this->assertStringContainsString( 'name="es_optimizer_uploads_action" value="delete_confirmed"', $page );
		$this->assertStringContainsString( 'name="file_ids[]" value="' . $ids[0] . '"', $page );
		$this->assertStringNotContainsString( $ids[1], $page );
		$this->assertStringNotContainsString( 'f00000000000000000000', $page );
		$this->assertStringContainsString( 'name="confirm_delete" value="1" required', $page );
		$this->assertStringContainsString( 'someone has probably got into this site', $page );
		$this->assertStringNotContainsString( 'Tick the box first.', $page );
		$this->assertStringNotContainsString( 'class="check-column"', $page );
		$this->assertStringNotContainsString( 'Scan again', $page );
		$this->assert_cells_name_their_columns( $page );

		foreach ( array( array(), array( 'confirm_delete' => 'yes' ), array( 'confirm_delete' => array( '1' ) ) ) as $box ) {
			$this->assertNull( $this->post( array( 'es_optimizer_uploads_action' => 'delete_confirmed' ) + $form + $box ) );
			$this->assertStringContainsString( 'Nothing was deleted. Tick the box first.', $this->page() );
		}

		$this->assertFileExists( $this->folder . '/a.php' );

		$args = $this->post( array( 'es_optimizer_uploads_action' => 'delete_confirmed', 'confirm_delete' => '1' ) + $form );
		$this->assertSame( array( 'server', '1', '1' ), array( $args['view'], $args['es_changed'], $args['es_skipped_unlisted'] ) );
		$this->assertFileDoesNotExist( $this->folder . '/a.php' );
		$this->assertFileExists( $this->folder . '/b.php' );
	}

	/**
	 * Without a listed file there is nothing to confirm.
	 *
	 * @return void
	 */
	public function test_nothing_selected(): void {
		$this->assertSame( '0', $this->post( array( 'es_optimizer_uploads_action' => 'delete', 'file_ids' => array( 'x' ) ) )['es_changed'] ?? null, 'Without a scan.' );
		$this->scan( array( 'a.php' => null, 'photo.jpg' => 'x' ) );

		foreach ( array( 'delete', 'delete_confirmed' ) as $action ) {
			$args = $this->post( array( 'es_optimizer_uploads_action' => $action, 'file_ids' => array( es_optimizer_uploads_id( 'photo.jpg' ), 'x', array( 'y' ) ), 'es_view' => 'hidden', 'confirm_delete' => '1' ) );
			$this->assertSame( array( 'hidden', '0', '2' ), array( $args['view'], $args['es_changed'], $args['es_skipped_unlisted'] ), $action );
		}

		$args = $this->post( array( 'es_optimizer_uploads_action' => 'delete' ) );
		$this->assertSame( '0', $args['es_skipped_unlisted'] );
		$this->assertFileExists( $this->folder . '/photo.jpg' );
	}

	/**
	 * The advice after a break-in stands only where files point to one, and the Media Library note only when it applies.
	 *
	 * @return void
	 */
	public function test_confirmation_notes(): void {
		$ids = $this->scan( array( 'dump.sql' => 'x', 'a.php' => null ) );

		$this->post( array( 'es_optimizer_uploads_action' => 'delete', 'file_ids' => $ids, 'es_view' => 'private' ) );
		$page = $this->page();
		$this->assertStringContainsString( 'Delete 2 files permanently?', $page );
		$this->assertStringNotContainsString( 'someone has probably got into this site', $page );
		$this->assertStringNotContainsString( 'is in the Media Library', $page );

		$GLOBALS['wpdb']->results = array( array( 'path' => 'dump.sql', 'uploaded' => '2026-05-01 10:20:30', 'author' => '0' ) );
		$this->assertStringContainsString( 'A file with a date under "Uploaded" is in the Media Library.', html_entity_decode( $this->page() ) );
	}

	/**
	 * Before the first scan the page has one button and no list.
	 *
	 * @return void
	 */
	public function test_page_before_a_scan(): void {
		$page = $this->page();

		$this->assertStringContainsString( '<h2>Uploads Scan</h2><p>Find files in the uploads folder', $page );
		$this->assertStringContainsString( 'The uploads folder has not been scanned yet.', $page );
		$this->assertSame( 1, substr_count( $page, '<form' ) );
		$this->assertStringContainsString( 'name="es_optimizer_uploads_action" value="scan"', $page );
		$this->assertStringNotContainsString( '<table', $page );
	}

	/**
	 * A folder that cannot be scanned has a reason and no button.
	 *
	 * @return void
	 */
	public function test_page_without_a_folder(): void {
		foreach ( array( 's3://bucket' => 'keeps its uploads on another service', $this->folder . '/missing' => 'does not exist or cannot be read' ) as $folder => $reason ) {
			$GLOBALS['es_optimizer_test']['uploads'] = $folder;
			$page                                    = $this->page();
			$this->assertStringContainsString( $reason, $page );
			$this->assertStringNotContainsString( '<form', $page );
		}

		$this->assertStringContainsString( 'also holds WordPress or its plugins', es_optimizer_uploads_problem_message( 'holds_site' ) );
		$this->assertSame( '', es_optimizer_uploads_problem_message( '' ) );
	}

	/**
	 * The page describes the last scan, and offers to continue one that has not finished.
	 *
	 * @return void
	 */
	public function test_scan_panel(): void {
		$this->keep( array( array() ), array( 'files' => 12345, 'folders' => 1200, 'seconds' => 2.345 ) );
		$page = $this->page();
		$this->assertStringContainsString( '<p>Scanned 2023-11-14 22:13. Files checked: 12,345, in 1,200 folders. Files listed: 1. Time: 2.35 seconds.</p>', $page );
		$this->assertStringNotContainsString( 'value="scan_on"', $page );
		$this->assertStringNotContainsString( 'could not be read', $page );
		$this->assertStringNotContainsString( 'linked folder', $page );
		$this->assertStringNotContainsString( 'Each site of the network', $page );

		$GLOBALS['es_optimizer_test']['multisite'] = true;
		$this->keep( array( array() ), array( 'pending' => array( array( '2026', '' ) ), 'unread' => 1, 'links' => 2 ) );
		$page = $this->page( array( 'view' => 'rules' ) );
		$this->assertStringContainsString( '<p>Not finished yet; stopped 2023-11-14 22:13. Files checked so far: 0, in 0 folders.', $page );
		$this->assertStringContainsString( 'value="scan_on"', $page );
		$this->assertStringContainsString( '1 file or folder could not be read', $page );
		$this->assertStringContainsString( '2 linked folders were not scanned', $page );
		$this->assertStringContainsString( 'Each site of the network has its own page.', $page );
		$this->assertSame( 3, substr_count( $page, 'name="es_view" value="rules"' ), 'Every form leads back to the list shown.' );
	}

	/**
	 * Each list shows its own files, the one that changed last first, with what is known about them.
	 *
	 * @return void
	 */
	public function test_lists(): void {
		$this->keep(
			array(
				array( 'path' => '2026/05/old.php', 'changed' => 1700000000 ),
				array( 'path' => 'new.php', 'changed' => 1700000600, 'modified' => 1600000000, 'size' => 2048 ),
				array( 'path' => 'also-old.php', 'changed' => 1700000000 ),
				array( 'path' => 'dump.sql', 'group' => 'private', 'reason' => 'private' ),
			)
		);
		$GLOBALS['wpdb']->results = array( array( 'path' => 'new.php', 'uploaded' => '2026-05-01 10:20:30', 'author' => '7' ) );
		$GLOBALS['es_optimizer_test']['users'] = array( 7 => array( 'login' => 'anna' ) );
		$page                                  = $this->page();

		preg_match_all( '#column-primary"><strong>([^<]*)</strong><br /><code>([^<]*)</code>#', $page, $names, PREG_SET_ORDER );
		$this->assertSame( array( 'new.php /', 'old.php /2026/05/', 'also-old.php /' ), array_map( static fn ( array $name ): string => $name[1] . ' ' . $name[2], $names ) );
		$this->assertStringContainsString( 'data-colname="Why it is listed">Program code for the server</td><td class="column-size" data-colname="Size">2.0 KB</td><td class="column-uploaded" data-colname="Uploaded">2026-05-01 10:20 by anna</td><td class="column-modified" data-colname="Modified">2020-09-13 12:26</td><td class="column-changed" data-colname="Changed on disk">2023-11-14 22:23</td>', $page );
		$this->assertSame( 2, substr_count( $page, 'data-colname="Uploaded">–</td>' ) );
		$this->assertStringContainsString( 'class="current" aria-current="page">Can run on the server (3)</a>', $page );
		$this->assertStringContainsString( '&#038;view=private">Should not be public (1)</a>', str_replace( '&amp;', '&#038;', $page ) );
		$this->assertStringContainsString( 'Files with program code for the server', $page );
		$this->assert_button_above_and_below( 'value="Delete the selected files"', $page );
		$this->assert_cells_name_their_columns( $page );
		$this->assertStringNotContainsString( 'This list keeps', $page );
		$this->assertStringNotContainsString( 'Page 1 of', $page );

		$page = $this->page( array( 'view' => 'private' ) );
		$this->assertStringContainsString( '<strong>dump.sql</strong>', $page );
		$this->assertStringNotContainsString( 'new.php', $page );

		$page = $this->page( array( 'view' => 'rules' ) );
		$this->assertStringContainsString( 'No files of this kind were found.', $page );
		$this->assertStringContainsString( '>Changes server rules (0)</a>', $page );
		$this->assertStringNotContainsString( 'This list keeps', $page );
		$this->assertStringNotContainsString( 'Delete the selected files', $page );
	}

	/**
	 * Every group has a text, and every reason a label of its own.
	 *
	 * @return void
	 */
	public function test_texts(): void {
		$this->assertSame( array( 'server', 'hidden', 'rules', 'visitors', 'private' ), array_keys( es_optimizer_uploads_groups() ) );

		$labels = array_map( es_optimizer_uploads_reason_label( ... ), array( 'server_code', 'link', 'odd_name', 'double_ending', 'code', 'rules', 'svg_script', 'private_key', 'private', 'visitors' ) );
		$this->assertCount( 10, array_unique( $labels ) );
		$this->assertStringContainsString( '64 KB', es_optimizer_uploads_get_help()['what'] );
	}

	/**
	 * A list has pages of 100 files, and says when it holds only a part of what was found.
	 *
	 * @return void
	 */
	public function test_pages_of_a_list(): void {
		$files = array_map( static fn ( int $number ): array => array( 'path' => sprintf( '%03d.php', $number ) ), range( 1, 230 ) );
		$this->keep( $files );
		$scan                     = es_optimizer_uploads_get_scan();
		$scan['counts']['server'] = 1250;
		es_optimizer_uploads_save_scan( $scan );

		$page = $this->page();
		$this->assertSame( 100, substr_count( $page, 'name="file_ids[]"' ) );
		$this->assertStringContainsString( 'This list keeps 230 of the 1,250 files found.', $page );
		$this->assertStringContainsString( '<p>Page 1 of 3. <a href=', $page );
		$this->assertStringContainsString( 'paged=2">Next page</a></p>', $page );
		$this->assertStringNotContainsString( 'Previous page', $page );

		$page = $this->page( array( 'paged' => '2' ) );
		$this->assertStringContainsString( 'paged=1">Previous page</a>', $page );
		$this->assertStringContainsString( 'paged=3">Next page</a>', $page );
		$this->assertStringContainsString( '<strong>101.php</strong>', $page );
		$this->assertStringNotContainsString( '<strong>100.php</strong>', $page );

		$page = $this->page( array( 'paged' => '99' ) );
		$this->assertStringContainsString( 'Page 3 of 3.', $page );
		$this->assertSame( 30, substr_count( $page, 'name="file_ids[]"' ) );
		$this->assertStringNotContainsString( 'Next page', $page );

		$this->keep( array_slice( $files, 0, 101 ) );
		$this->assertStringContainsString( '<p>Page 1 of 2. <a href="https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=uploads&amp;view=server&amp;paged=2">Next page</a></p>', $this->page() );
	}

	/**
	 * A hostile file name prints as text, in every place that shows it.
	 *
	 * @return void
	 */
	public function test_hostile_names(): void {
		$name = "\"><img src=x onerror=alert(1)>\u{202E}&amp;.php";
		$this->keep( array( array( 'path' => 'a/' . $name ), array( 'path' => "M\xFCnchen.php" ) ) );
		$page = $this->page();

		$this->assertStringNotContainsString( '<img', $page );
		$this->assertStringNotContainsString( "\u{202E}", $page );
		$this->assertStringContainsString( '&lt;img src=x onerror=alert(1)&gt;\xE2\x80\xAE', $page );
		$this->assertStringContainsString( '<strong>M\xFCnchen.php</strong>', $page );
		$this->assertStringContainsString( 'https://www.google.com/search?q=' . rawurlencode( '"M\xFCnchen.php"' ) . '" target="_blank" rel="noopener noreferrer">Search on Google', $page );

		$this->post( array( 'es_optimizer_uploads_action' => 'delete', 'file_ids' => array( es_optimizer_uploads_id( 'a/' . $name ) ) ) );
		$this->assertStringNotContainsString( '<img', $this->page() );
		$_POST = array();
		$this->assertStringNotContainsString( '<img', $this->page( array( 'es_file' => es_optimizer_uploads_id( 'a/' . $name ) ) ) );
	}

	/**
	 * Names are shown with codes for what cannot be seen.
	 *
	 * @return void
	 */
	public function test_names_that_cannot_be_read(): void {
		$this->assertSame( 'Фото 写真.jpg', es_optimizer_uploads_show_name( 'Фото 写真.jpg' ) );
		$this->assertSame( 'a.php\x20\x20', es_optimizer_uploads_show_name( 'a.php  ' ) );
		$this->assertSame( 'a\x0A.jpg', es_optimizer_uploads_show_name( "a\n.jpg" ) );
		$this->assertSame( 'M\xFCnchen 1.php\x20', es_optimizer_uploads_show_name( "M\xFCnchen 1.php " ) );
	}

	/**
	 * The preview shows a file as text, from shortly before the reason why it is listed.
	 *
	 * @return void
	 */
	public function test_preview(): void {
		[ $code, $image ] = $this->scan( array( 'a.php' => "<?php\n\$a = '&amp;</pre><script>1</script>';\n", 'b.jpg' => "\xFF\xD8" . str_repeat( 'x', 1000 ) . "\x00<?php echo 'sample';" ) );

		$page = $this->page( array( 'es_file' => $code ) );
		$this->assertStringContainsString( 'Contents of a.php</h2>', $page );
		$this->assertStringContainsString( '&amp;view=server">Back to the list</a>', str_replace( '&#038;', '&amp;', $page ) );
		$this->assertStringContainsString( 'Bytes 1 to 44 of 44, shown as text.', $page );
		$this->assertStringContainsString( "&lt;?php\n\$a = &#039;&amp;amp;&lt;/pre&gt;&lt;script&gt;1&lt;/script&gt;&#039;;\n</pre>", $page );
		$this->assertStringNotContainsString( '<script', $page );
		$this->assertSame( 1, substr_count( $page, '<form' ), 'The one that leads to the confirmation.' );

		$page = $this->page( array( 'es_file' => $image ) );
		$this->assertStringContainsString( 'Bytes 804 to 1,023 of 1,023, shown as text.', $page );
		$this->assertStringContainsString( '>' . str_repeat( 'x', 199 ) . "·&lt;?php echo &#039;sample&#039;;</pre>", $page );
		$this->assertStringContainsString( 'PHP code in a file of another type', $page );

		$this->assertStringNotContainsString( 'Contents of', $this->page( array( 'es_file' => 'f00000000000000000000' ) ), 'Only listed files have a preview.' );

		file_put_contents( $this->folder . '/a.php', 'secret' );
		$page = $this->page( array( 'es_file' => $code ) );
		$this->assertStringContainsString( 'has changed since the scan. Scan again.', $page );
		$this->assertStringNotContainsString( '<pre', $page );
	}

	/**
	 * A long file is shown in part.
	 *
	 * @return void
	 */
	public function test_preview_of_a_long_file(): void {
		[ $long ] = $this->scan( array( 'a.php' => '<?php echo 1;' . str_repeat( 'x', 30000 ) ) );

		$this->assertStringContainsString( 'Bytes 1 to 20,000 of 30,013, shown as text.', $this->page( array( 'es_file' => $long ) ) );
	}

	/**
	 * Text stays as it is, whatever the part starts or ends with; everything else becomes dots.
	 *
	 * @return void
	 */
	public function test_contents_as_text(): void {
		$this->assertSame( "Фото\t写真\n", es_optimizer_uploads_show_text( "Фото\t写真\n" ) );
		$this->assertSame( 'a·b·c', es_optimizer_uploads_show_text( "a\u{202E}b\x00c" ) );
		$this->assertSame( 'ото写', es_optimizer_uploads_show_text( substr( 'Фото写真', 1, -1 ) ), 'Cut in the middle of the first and the last character.' );
		$this->assertSame( "a··b\r\n", es_optimizer_uploads_show_text( "a\xE9\xFFb\r\n" ) );
		$this->assertSame( '', es_optimizer_uploads_show_text( '' ) );
	}

	/**
	 * What an action did is read back from the address.
	 *
	 * @return void
	 */
	public function test_result_notices(): void {
		$read = static function ( array $args ): ?array {
			$_GET = $args;

			return es_optimizer_uploads_get_result_lines();
		};

		$this->assertNull( $read( array() ) );
		$this->assertSame( array( 'lines' => array( 'The uploads folder was scanned.' ), 'type' => 'success' ), $read( array( 'es_notice' => 'scanned' ) ) );
		$this->assertSame( 'info', $read( array( 'es_notice' => 'scan_paused' ) )['type'] ?? null );
		$this->assertSame( 'error', $read( array( 'es_notice' => 'scan_failed' ) )['type'] ?? null );
		$this->assertSame( array( 'lines' => array( '1 file was deleted permanently.' ), 'type' => 'success' ), $read( array( 'es_changed' => '1' ) ) );
		$this->assertSame( array( 'lines' => array( 'Nothing was selected, so nothing was deleted.' ), 'type' => 'warning' ), $read( array( 'es_changed' => '0' ) ) );

		$result = $read( array( 'es_changed' => '3', 'es_skipped_unlisted' => '1', 'es_skipped_changed_since' => '2', 'es_skipped_failed' => '1', 'es_skipped_other' => '4' ) );
		$this->assertSame( 'warning', $result['type'] );
		$this->assertCount( 4, $result['lines'] );
		$this->assertStringStartsWith( '3 files were deleted', $result['lines'][0] );
		$this->assertStringStartsWith( '1 entry was skipped: ', $result['lines'][1] );
		$this->assertStringStartsWith( '2 files were not deleted: they are gone or have changed', $result['lines'][2] );
		$this->assertStringStartsWith( '1 file could not be deleted: ', $result['lines'][3] );

		$this->assertStringContainsString( '<div class="notice notice-success"><p>The uploads folder was scanned.</p></div>', $this->page( array( 'es_notice' => 'scanned' ) ) );
	}

	/**
	 * The Media Library is asked once for the files shown, and not for names that the database would refuse.
	 *
	 * @return void
	 */
	public function test_media_library(): void {
		$queries                      = array();
		$GLOBALS['wpdb']->results_for = static function ( string $query ) use ( &$queries ): array {
			$queries[] = $query;

			return array( array( 'path' => 'a.svg', 'uploaded' => '2026-05-01 10:20:30', 'author' => '7' ), array( 'path' => 'b.svg', 'uploaded' => '2026-05-02 10:20:30', 'author' => '8' ) );
		};
		$GLOBALS['es_optimizer_test']['users'] = array( 7 => array( 'login' => 'anna' ) );

		$this->assertSame( array( 'a.svg' => '2026-05-01 10:20 by anna', 'b.svg' => '2026-05-02 10:20' ), es_optimizer_uploads_get_library( array( 'a.svg', "M\xFCnchen.svg", 'b.svg' ) ), 'The author of the second one is gone.' );
		$this->assertCount( 1, $queries );
		$this->assertStringEndsWith( "WHERE pm.meta_key = '_wp_attached_file' AND pm.meta_value IN (a.svg,b.svg)", $queries[0], 'The double prints the values without quotes.' );
		$this->assertSame( array(), es_optimizer_uploads_get_library( array( "M\xFCnchen.svg" ) ) );
		$this->assertCount( 1, $queries );

		$GLOBALS['wpdb']->results_for = static fn (): ?array => null;
		$this->assertSame( array(), es_optimizer_uploads_get_library( array( 'a.svg' ) ) );
		unset( $GLOBALS['wpdb'] );
		$this->assertSame( array(), es_optimizer_uploads_get_library( array( 'a.svg' ) ) );
	}

	/**
	 * Print a listed file on a page whose times are always the same.
	 *
	 * @return string ID of the file.
	 */
	private function keep_one_file(): string {
		$this->scan( array( 'a.php' => '<?php echo 1;' ) );
		$this->keep( array( array( 'size' => 13 ) ) );

		return es_optimizer_uploads_id( 'a.php' );
	}

	/**
	 * The cell with a file's name has its folder, both links, and the button that opens the row on a small screen.
	 *
	 * @param string $file_id ID of a.php.
	 * @return string Markup.
	 */
	private function name_cell( string $file_id ): string {
		return '<td class="column-file column-primary"><strong>a.php</strong><br /><code>/</code><br />'
			. '<a href="https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=uploads&amp;es_file=' . $file_id . '">View contents<span class="screen-reader-text"> a.php</span></a> | '
			. '<a href="https://www.google.com/search?q=%22a.php%22" target="_blank" rel="noopener noreferrer">Search on Google<span class="screen-reader-text"> a.php (opens in a new tab)</span></a>'
			. '<button type="button" class="toggle-row"><span class="screen-reader-text">Show more details</span></button></td>';
	}

	/**
	 * The list: the buttons that scan, and a row for each file.
	 *
	 * @return void
	 */
	public function test_markup_of_the_list(): void {
		$file_id = $this->keep_one_file();
		$page    = $this->page();
		$form    = static fn ( string $action, string $label ): string => '<form method="post" action="https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=uploads" style="display:inline-block;margin:0 8px 8px 0">'
			. '<input type="hidden" name="_wpnonce" value="nonce-es_optimizer_uploads" /><input type="hidden" name="es_optimizer_uploads_action" value="' . $action . '" /><input type="hidden" name="es_view" value="server" />'
			. '<input type="submit" value="' . $label . '" /></form>';
		$note    = '<span class="description">Each click scans for up to 15 seconds.</span></div>';

		$this->assertStringContainsString( ' seconds.</p>' . $form( 'scan', 'Scan again from the start' ) . $note . '<h2 id="es-optimizer-list-title">Listed files</h2>', $page );
		$this->assertStringContainsString(
			'<tr><th scope="row" class="check-column"><input id="es-optimizer-upload-' . $file_id . '" type="checkbox" name="file_ids[]" value="' . $file_id . '" />'
			. '<label for="es-optimizer-upload-' . $file_id . '"><span class="screen-reader-text">Select the file a.php</span></label></th>'
			. $this->name_cell( $file_id ) . '<td class="column-reason" data-colname="Why it is listed">',
			$page
		);
		$this->assertStringContainsString( '<p>Files with program code for the server, such as PHP.', $page );
		$this->assertStringContainsString( '<p>"Uploaded" comes from the Media Library;', html_entity_decode( $page ) );
		$this->assertStringContainsString( 'Servers do not tell PHP when a file was created.</p>', $page );
		$this->assertMatchesRegularExpression(
			'#<form method="post" action="https://site\.example/wp-admin/options-general\.php\?page=es-optimizer-settings&amp;tab=uploads&amp;view=server">\s*<input type="hidden" name="_wpnonce" value="nonce-es_optimizer_uploads" />\s*<input type="hidden" name="es_optimizer_uploads_action" value="delete" />#',
			$page
		);
		$this->assertMatchesRegularExpression( '#</table>\s*<p><input type="submit" value="Delete the selected files" /></p>\s*</form>#', $page );
		$this->assertSame( array( 'secondary', 'secondary' ), $GLOBALS['es_optimizer_test']['buttons']['Delete the selected files'], 'They only lead to the confirmation.' );
		$this->assert_elements_are_closed( $page );

		$this->keep( array( array() ), array( 'pending' => array( array( '', '' ) ) ) );
		$this->assertStringContainsString( $form( 'scan_on', 'Continue the scan' ) . $form( 'scan', 'Scan again from the start' ) . $note, $this->page() );

		$this->keep( array( array() ), array( 'counts' => array( 'server' => 7 ) ) );
		$page = $this->page();
		$this->assertStringContainsString( '<p>This list keeps 1 of the 8 files found. After you have dealt with these, scan again for the others.</p>', $page );
		$this->assert_elements_are_closed( $page );

		$this->keep( array() );
		$this->assert_elements_are_closed( $this->page() );
		delete_transient( ES_SITE_OPTIMIZER_UPLOADS_SCAN_TRANSIENT );
		$page = $this->page();
		$this->assertStringContainsString( '<div class="es-optimizer-scan"><p>The uploads folder has not been scanned yet.</p>' . $form( 'scan', 'Scan the uploads folder' ) . $note, $page );
		$this->assert_elements_are_closed( $page );

		$GLOBALS['es_optimizer_test']['uploads'] = $this->folder . '/missing';
		$page                                    = $this->page();
		$this->assertStringContainsString( '<div class="es-optimizer-scan"><p>The uploads folder does not exist or cannot be read.</p></div>', $page );
		$this->assert_elements_are_closed( $page );
	}

	/**
	 * The confirmation: the warning, the files, and a form that deletes only with a ticked box.
	 *
	 * @return void
	 */
	public function test_markup_of_the_confirmation(): void {
		$file_id                  = $this->keep_one_file();
		$address                  = 'https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&tab=uploads&view=server';
		$GLOBALS['wpdb']->results = array( array( 'path' => 'a.php', 'uploaded' => '2026-05-01 10:20:30', 'author' => '0' ) );
		$this->post( array( 'es_optimizer_uploads_action' => 'delete', 'file_ids' => array( $file_id ) ) );
		$this->assert_elements_are_closed( $this->page() );
		$page = html_entity_decode( $this->page() );

		$this->assertStringContainsString(
			'<h2 id="es-optimizer-list-title">Delete 1 file permanently?</h2><div class="notice notice-warning inline"><p><strong>This cannot be undone.</strong> The files do not go to a trash: only a backup can bring them back. '
			. 'If a plugin or a page uses one of them, that part of the site stops working.</p></div><table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr><th scope="col" class="manage-column column-file column-primary">File</th>',
			$page
		);
		$this->assertStringContainsString( '</tr></thead><tbody><tr>' . html_entity_decode( $this->name_cell( $file_id ) ) . '<td class="column-reason"', $page );
		$this->assertStringContainsString( '</td></tr></tbody></table><p>A file with a date under "Uploaded" is in the Media Library.', $page );
		$this->assertStringContainsString( 'delete it in the Media Library to remove both.</p><p>If one of these files is harmful,', $page );
		$this->assertStringContainsString(
			'from before the break-in.</p><form method="post" action="' . $address . '"><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_uploads" /><input type="hidden" name="es_optimizer_uploads_action" value="delete_confirmed" />'
			. '<input type="hidden" name="es_view" value="server" /><input type="hidden" name="file_ids[]" value="' . $file_id . '" />'
			. '<p><input id="es-optimizer-confirm-delete" type="checkbox" name="confirm_delete" value="1" required /> <label for="es-optimizer-confirm-delete">I understand that these files are deleted permanently.</label></p>'
			. '<p><input type="submit" value="Delete the files permanently" /> <a href="' . $address . '" class="button">Cancel</a></p></form>',
			$page
		);
		$this->assertSame( array( 'primary' ), array_values( array_unique( $GLOBALS['es_optimizer_test']['buttons']['Delete the files permanently'] ) ) );

		$this->post( array( 'es_optimizer_uploads_action' => 'delete_confirmed', 'file_ids' => array( $file_id ) ) );
		$this->assertStringContainsString( '</h2><div class="notice notice-error inline"><p>Nothing was deleted. Tick the box first.</p></div><div class="notice notice-warning inline">', $this->page() );
	}

	/**
	 * The preview: a way back, the search, the reason, the contents in a box that the keyboard can scroll, and the button that leads to the confirmation.
	 *
	 * @return void
	 */
	public function test_markup_of_the_preview(): void {
		[ $file_id ] = $this->scan( array( 'a.php' => '<?php echo 1;' ) );
		$start       = '<h2 id="es-optimizer-list-title">Contents of a.php</h2><p><a href="https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=uploads&amp;view=server">Back to the list</a> | '
			. '<a href="https://www.google.com/search?q=%22a.php%22" target="_blank" rel="noopener noreferrer">Search on Google<span class="screen-reader-text"> a.php (opens in a new tab)</span></a></p><p><code>/a.php</code>: Program code for the server</p>';
		$delete      = static fn ( string $id ): string => '<form method="post" action="https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=uploads&amp;view=' . ( $id === $file_id ? 'server' : 'hidden' ) . '"><p><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_uploads" />'
			. '<input type="hidden" name="es_optimizer_uploads_action" value="delete" /><input type="hidden" name="es_view" value="' . ( $id === $file_id ? 'server' : 'hidden' ) . '" /><input type="hidden" name="file_ids[]" value="' . $id . '" /><input type="submit" value="Delete this file" /></p></form>';

		$this->assertStringEndsWith(
			$start . '<p>Bytes 1 to 13 of 13, shown as text. Nothing in it runs. Dots stand for what is not text.</p><pre class="es-optimizer-preview" tabindex="0" role="region" aria-labelledby="es-optimizer-list-title">&lt;?php echo 1;</pre>' . $delete( $file_id ),
			$this->page( array( 'es_file' => $file_id ) )
		);
		$this->assertSame( array( 'secondary' ), $GLOBALS['es_optimizer_test']['buttons']['Delete this file'] );

		// nosemgrep: php.lang.security.unlink-use.unlink-use
		unlink( $this->folder . '/a.php' );
		$this->assertStringEndsWith( $start . '<p>The file is gone, cannot be read, or has changed since the scan. Scan again.</p>', $this->page( array( 'es_file' => $file_id ) ), 'What is not there anymore cannot be deleted.' );

		// A link shows where it leads, and nothing of what stands there. Windows lets only administrators create links.
		if ( 'Windows' !== PHP_OS_FAMILY ) {
			file_put_contents( $this->folder . '/secret.txt', 'secret' );
			symlink( $this->folder . '/secret.txt', $this->folder . '/link.txt' );
			$this->scan( array() );
			$this->assertStringEndsWith( '<p>This is a link, so its contents are not shown. It leads to: ' . $this->folder . '/secret.txt</p>' . $delete( es_optimizer_uploads_id( 'link.txt' ) ), $this->page( array( 'es_file' => es_optimizer_uploads_id( 'link.txt' ) ) ) );
		}
	}

	/**
	 * A scan can finish, stop on time, or fail, and each has its own notice.
	 *
	 * @return void
	 */
	public function test_scan_notices(): void {
		$this->assertSame( array( 'scanned', 'scan_paused', 'scan_failed' ), array_map( es_optimizer_uploads_scan_notice( ... ), array( true, false, null ) ) );

		$page = $this->page( array( 'es_notice' => 'scan_paused' ) );
		$this->assertStringStartsWith( '<div class="notice notice-info"><p>The scan is not finished: it stopped to keep the request short. Continue it below.</p></div>', $page );
		$this->assertStringStartsWith( '<div class="notice notice-error"><p>The uploads folder could not be scanned, or the result could not be kept. Try again.</p></div>', $this->page( array( 'es_notice' => 'scan_failed' ) ) );
	}

	/**
	 * The page checks the nonce again before it shows a selection, and only when a form was posted.
	 *
	 * @return void
	 */
	public function test_the_selection_needs_the_nonce(): void {
		$file_id = $this->keep_one_file();

		$GLOBALS['es_optimizer_test']['nonce_ok']      = false;
		$GLOBALS['es_optimizer_test']['nonce_checked'] = array();
		$this->assertStringNotContainsString( 'permanently?', $this->page() );
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['nonce_checked'] );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'es_optimizer_uploads_action' => 'delete', 'file_ids' => array( $file_id ) );
		$this->assertSame( 'The link you followed has expired.', $this->die_message( fn () => es_optimizer_uploads_read_selection( es_optimizer_uploads_get_scan()['found'] ) ) );
		$this->assertSame( array( 'es_optimizer_uploads' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );

		// Another action of the same form selects nothing.
		$GLOBALS['es_optimizer_test']['nonce_ok'] = true;
		$_POST['es_optimizer_uploads_action']     = 'scan';
		$this->assertSame( array(), es_optimizer_uploads_read_selection( es_optimizer_uploads_get_scan()['found'] )['files'] );
	}
}
