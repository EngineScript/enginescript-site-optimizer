<?php
/**
 * Tests for the WordPress Files page: requests, the confirmation before deletion, the notices, the lists, the repair button, and the result in Site Health.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/core-files-page.php with a small WordPress folder and the doubles from the bootstrap.
 */
final class CoreFilesPageTest extends EsOptimizerTestCase {

	/**
	 * Address of the page, as the markup holds it.
	 */
	private const ADDRESS = 'https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=corefiles';

	/**
	 * Create a WordPress folder with two official files, and let WordPress.org answer with their list.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		mkdir( ABSPATH . 'wp-admin', 0777, true );
		mkdir( ABSPATH . 'wp-includes' );
		file_put_contents( ABSPATH . 'wp-includes/version.php', 'version' );
		file_put_contents( ABSPATH . 'wp-admin/index.php', 'admin' );

		$sums                                 = array( 'wp-includes/version.php' => hash( 'md5', 'version' ), 'wp-admin/index.php' => hash( 'md5', 'admin' ) );
		$GLOBALS['es_optimizer_test']['http'] = static fn (): array => array( 'response' => array( 'code' => 200 ), 'body' => (string) json_encode( array( 'checksums' => $sums ) ) );
	}

	/**
	 * Remove the folder and the request.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( array( 'wp-admin', 'wp-includes', '.' ) as $folder ) {
			foreach ( array_filter( (array) glob( ABSPATH . $folder . '/*' ), 'is_file' ) as $file ) {
				// nosemgrep: php.lang.security.unlink-use.unlink-use
				unlink( $file );
			}

			if ( '.' !== $folder ) {
				rmdir( ABSPATH . $folder );
			}
		}

		rmdir( ABSPATH );
		rmdir( dirname( ABSPATH ) );
		unset( $_SERVER['REQUEST_METHOD'], $GLOBALS['wp_local_package'], $GLOBALS['_old_files'] );
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * Write files into wp-admin, and check the WordPress files.
	 *
	 * @param array<string, string|null> $files Contents by name; null for harmless PHP code.
	 * @return array<int, string> IDs of the files, in the order given.
	 */
	private function scan( array $files ): array {
		foreach ( $files as $name => $contents ) {
			file_put_contents( ABSPATH . 'wp-admin/' . $name, $contents ?? "<?php\necho 'sample';\n" );
		}

		clearstatcache();
		$this->assertSame( 'scanned', es_optimizer_core_scan( false ) );

		return array_map( static fn ( int|string $name ): string => es_optimizer_uploads_id( 'wp-admin/' . $name ), array_keys( $files ) );
	}

	/**
	 * Keep a result with the given files, without files on the disk.
	 *
	 * @param array<int, array<string, mixed>> $files  Parts of each file.
	 * @param array<string, mixed>             $others Other parts of the result.
	 * @return void
	 */
	private function keep( array $files, array $others = array() ): void {
		$scan = array_merge( es_optimizer_uploads_new_scan(), array( 'time' => 1700000000, 'pending' => array() ), $others );

		foreach ( $files as $file ) {
			$file                    += array( 'path' => 'wp-admin/a.php', 'group' => 'unknown', 'reason' => 'server_code', 'offset' => 0, 'size' => 10, 'modified' => 1700000000, 'changed' => 1700000000 );
			$scan['found'][ es_optimizer_uploads_id( $file['path'] ) ] = $file;
			$scan['counts'][ $file['group'] ] ??= 0;
			++$scan['counts'][ $file['group'] ];
		}

		es_optimizer_core_save_scan( $scan );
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
		$url                       = es_optimizer_core_process_request();

		if ( null === $url ) {
			return null;
		}

		$this->assertStringStartsWith( 'https://site.example/wp-admin/options-general.php?', $url );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
		$this->assertSame( array( 'es-optimizer-settings', 'corefiles' ), array( $args['page'], $args['tab'] ) );

		return array_diff_key( $args, array( 'page' => 1, 'tab' => 1 ) );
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
		$page = $this->capture( 'es_optimizer_core_render_tab' );
		$this->assert_elements_are_closed( $page );

		return $page;
	}

	/**
	 * Nothing happens without the page's own form.
	 *
	 * @return void
	 */
	public function test_nothing_happens_without_the_form(): void {
		$this->assertNull( es_optimizer_core_process_request() );
		$this->assertNull( $this->post( array( 'es_optimizer_uploads_action' => 'scan' ) ) );

		$_POST                     = array( 'es_optimizer_core_action' => 'scan' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertNull( es_optimizer_core_process_request() );
		$this->assertNull( es_optimizer_core_get_scan() );
		$this->assertArrayNotHasKey( 'requests', $GLOBALS['es_optimizer_test'], 'Opening the page contacts nobody.' );

		es_optimizer_add_settings_page();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-settings_page_es-optimizer-settings', 'es_optimizer_core_handle_request' ) );
	}

	/**
	 * A request needs the capability, and the nonce of this page.
	 *
	 * @return void
	 */
	public function test_a_request_needs_the_capability_and_the_nonce(): void {
		$ids     = $this->scan( array( 'a.php' => null ) );
		$request = fn (): ?array => $this->post( array( 'es_optimizer_core_action' => 'delete_confirmed', 'file_ids' => $ids, 'confirm_delete' => '1' ) );
		$refused = 'You do not have sufficient permissions to check the WordPress files.';

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'update_core' );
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
		$this->assertSame( array( 'es_optimizer_core' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );
		$this->assertFileExists( ABSPATH . 'wp-admin/a.php' );
	}

	/**
	 * An unknown action stops the request.
	 *
	 * @return void
	 */
	public function test_an_unknown_action_stops_the_request(): void {
		foreach ( array( 'delete_all', array( 'scan' ), '' ) as $action ) {
			$this->assertSame( 'Unknown action.', $this->die_message( fn () => $this->post( array( 'es_optimizer_core_action' => $action ) ) ) );
		}
	}

	/**
	 * What the form sends is reduced to keys, and anything that is no text is dropped.
	 *
	 * @return void
	 */
	public function test_what_is_read_from_the_form(): void {
		$_POST = array( 'es_optimizer_core_action' => 'Delete<b>', 'file_ids' => array( 5, array( 'x' ), 'F0<a/>-../1' ), 'confirm_delete' => '1' );
		$this->assertSame( array( 'action' => 'deleteb', 'ids' => array( 'f0a-1' ), 'confirm' => true ), es_optimizer_core_read_submission() );

		$_POST = array();
		$this->assertSame( array( 'action' => '', 'ids' => array(), 'confirm' => false ), es_optimizer_core_read_submission() );
	}

	/**
	 * A check leads back to the page, which says how it went.
	 *
	 * @return void
	 */
	public function test_check_action(): void {
		$this->assertSame( array( 'es_notice' => 'scanned' ), $this->post( array( 'es_optimizer_core_action' => 'scan' ) ) );
		$this->assertSame( 2, es_optimizer_core_get_scan()['files'] );

		// Only going on keeps what was counted before.
		$this->keep( array( array() ), array( 'pending' => array( array( 'wp-admin', '' ) ), 'files' => 100 ) );
		$this->assertSame( array( 'es_notice' => 'scanned' ), $this->post( array( 'es_optimizer_core_action' => 'scan_on' ) ) );
		$this->assertSame( 101, es_optimizer_core_get_scan()['files'] );
		$this->keep( array( array() ), array( 'pending' => array( array( 'wp-admin', '' ) ), 'files' => 100 ) );
		$this->post( array( 'es_optimizer_core_action' => 'scan' ) );
		$this->assertSame( 2, es_optimizer_core_get_scan()['files'] );

		$GLOBALS['es_optimizer_test']['http'] = static fn (): int => 503;
		$this->assertSame( array( 'es_notice' => 'unreachable' ), $this->post( array( 'es_optimizer_core_action' => 'scan' ) ) );
	}

	/**
	 * Notices of a check, with their type.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> Notice code, type, and the start of the text.
	 */
	public static function noticeProvider(): array {
		return array(
			'finished'       => array( 'scanned', 'success', 'The WordPress files were checked.' ),
			'stopped'        => array( 'scan_paused', 'info', 'The check is not finished: it stopped to keep the request short.' ),
			'no connection'  => array( 'unreachable', 'error', 'The official list could not be downloaded from WordPress.org, so nothing was checked.' ),
			'no list'        => array( 'no_list', 'error', 'WordPress.org has no list for the installed version in its language,' ),
			'locked'         => array( 'locked', 'error', 'Nothing was deleted: this site does not allow changes to its files' ),
			'not kept'       => array( 'scan_failed', 'error', 'The result could not be kept. Try again.' ),
			'made-up notice' => array( 'other', 'error', 'The result could not be kept. Try again.' ),
		);
	}

	/**
	 * Each result of a check has its own notice.
	 *
	 * @param string $notice Notice code.
	 * @param string $type   Type.
	 * @param string $text   Start of the text.
	 * @return void
	 */
	#[DataProvider( 'noticeProvider' )]
	public function test_check_notices( string $notice, string $type, string $text ): void {
		$this->assertStringStartsWith( '<div class="notice notice-' . $type . '"><p>' . $text, $this->page( array( 'es_notice' => $notice ) ) );
	}

	/**
	 * The page says how many files were deleted, and why others were not.
	 *
	 * @return void
	 */
	public function test_deletion_notices(): void {
		$this->assertStringStartsWith( '<h2>WordPress Files</h2>', $this->page(), 'No notice without a result.' );

		$page = $this->page( array( 'es_changed' => '2', 'es_skipped_changed_since' => '1' ) );
		$this->assertStringStartsWith( '<div class="notice notice-', $page );
		$this->assertStringContainsString( '2 files', substr( $page, 0, 300 ) );
	}

	/**
	 * Deleting takes two steps: the page asks, and the box must be ticked.
	 *
	 * @return void
	 */
	public function test_deleting_needs_the_confirmation(): void {
		$ids  = $this->scan( array( 'a.php' => null, 'b.php' => null ) );
		$form = array( 'file_ids' => array( $ids[0], 'f00000000000000000000' ) );
		$row  = $this->name_cell( $ids[0] );

		$this->assertNull( $this->post( array( 'es_optimizer_core_action' => 'delete' ) + $form ) );
		$page = $this->page();
		$this->assert_cells_name_their_columns( $page );
		$this->assertStringContainsString(
			'<h2 id="es-optimizer-list-title">Delete 1 file permanently?</h2><div class="notice notice-warning inline"><p><strong>This cannot be undone.</strong> The files do not go to a trash: only a backup can bring them back. '
			. 'If a plugin, your host, or another program uses one of them, that part of the site stops working.</p></div><table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr><th scope="col" class="manage-column column-file column-primary">File</th>',
			$page
		);
		$this->assertStringContainsString( '</tr></thead><tbody><tr>' . $row . '<td class="column-reason"', $page );
		$this->assertStringContainsString( '</tbody></table><p>If one of these files is harmful,', $page );
		$this->assertStringContainsString(
			'</p><form method="post" action="' . self::ADDRESS . '&amp;view=unknown"><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_core" /><input type="hidden" name="es_optimizer_core_action" value="delete_confirmed" />'
			. '<input type="hidden" name="file_ids[]" value="' . $ids[0] . '" /><p><input id="es-optimizer-confirm-delete" type="checkbox" name="confirm_delete" value="1" required />',
			$page
		);
		$this->assertStringEndsWith( '<p><input type="submit" value="Delete the files permanently" /> <a href="' . self::ADDRESS . '&amp;view=unknown" class="button">Cancel</a></p></form>', $page );

		foreach ( array( $ids[1], 'f00000000000000000000', 'Tick the box first.', 'class="check-column"', 'Check again' ) as $other ) {
			$this->assertStringNotContainsString( $other, $page );
		}

		foreach ( array( array(), array( 'confirm_delete' => 'yes' ), array( 'confirm_delete' => array( '1' ) ) ) as $box ) {
			$this->assertNull( $this->post( array( 'es_optimizer_core_action' => 'delete_confirmed' ) + $form + $box ) );
			$this->assertStringContainsString( 'Nothing was deleted. Tick the box first.', $this->page() );
		}

		$this->assertFileExists( ABSPATH . 'wp-admin/a.php' );
		$this->assertSame( array( 'view' => 'unknown', 'es_changed' => '1', 'es_skipped_unlisted' => '1' ), $this->post( array( 'es_optimizer_core_action' => 'delete_confirmed', 'confirm_delete' => '1' ) + $form ) );
		$this->assertFileDoesNotExist( ABSPATH . 'wp-admin/a.php' );
		$this->assertFileExists( ABSPATH . 'wp-admin/b.php' );
	}

	/**
	 * A changed or missing file of WordPress cannot be selected for deletion.
	 *
	 * @return void
	 */
	public function test_nothing_to_delete(): void {
		$nothing = static fn ( int $count ): array => array( 'view' => 'unknown', 'es_changed' => '0', 'es_skipped_unlisted' => (string) $count );
		$this->assertSame( $nothing( 1 ), $this->post( array( 'es_optimizer_core_action' => 'delete', 'file_ids' => array( 'x' ) ) ), 'Without a check.' );
		$ids = $this->scan( array( 'index.php' => 'changed' ) );
		$this->assertSame( 'changed', es_optimizer_core_get_scan()['found'][ $ids[0] ]['group'] );

		foreach ( array( 'delete', 'delete_confirmed' ) as $action ) {
			$this->assertSame( $nothing( 2 ), $this->post( array( 'es_optimizer_core_action' => $action, 'file_ids' => array( $ids[0], 'x', array( 'y' ) ), 'confirm_delete' => '1' ) ) );
			$this->assertStringNotContainsString( 'permanently?', $this->page() );
		}

		$this->assertSame( $nothing( 0 ), $this->post( array( 'es_optimizer_core_action' => 'delete', 'file_ids' => 'all' ) ) );
		$this->assertFileExists( ABSPATH . 'wp-admin/index.php' );
	}

	/**
	 * A site that forbids changes to its files offers no deletion, and refuses one.
	 *
	 * @return void
	 */
	public function test_a_site_that_forbids_changes(): void {
		$ids                                    = $this->scan( array( 'a.php' => null ) );
		$GLOBALS['es_optimizer_test']['locked'] = true;

		foreach ( array( 'delete', 'delete_confirmed' ) as $action ) {
			$this->assertSame( array( 'view' => 'unknown', 'es_notice' => 'locked' ), $this->post( array( 'es_optimizer_core_action' => $action, 'file_ids' => $ids, 'confirm_delete' => '1' ) ) );
		}

		$this->assertFileExists( ABSPATH . 'wp-admin/a.php' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$page                      = $this->page();
		$this->assertStringContainsString( '<p>This site does not allow changes to its files from the admin area, so the files cannot be deleted here. Delete them over SFTP or SSH, or ask your host.</p><table ', $page );
		$this->assertStringContainsString( $this->name_cell( $ids[0] ), $page );
		$this->assertStringNotContainsString( 'type="checkbox"', $page );
		$this->assertStringNotContainsString( 'Delete the selected files', $page );
		$page = $this->page( array( 'es_file' => $ids[0] ) );
		$this->assertStringContainsString( '&lt;?php', $page );
		$this->assertStringNotContainsString( '<form', $page );
	}

	/**
	 * Get the first cell of the row of wp-admin/a.php: the name, the contents, and the search.
	 *
	 * @param string $file_id ID of the file.
	 * @return string Markup.
	 */
	private function name_cell( string $file_id ): string {
		$row = $this->capture( static fn () => es_optimizer_uploads_render_name_cell( 'wp-admin/a.php', 'a.php', es_optimizer_core_page_url( array( 'es_file' => $file_id ) ) ) );
		$this->assertStringContainsString( 'href="' . self::ADDRESS . '&amp;es_file=' . $file_id . '"', $row );
		$this->assertStringContainsString( 'href="https://www.google.com/search?q=%22a.php%22" target="_blank" rel="noopener noreferrer"', $row );

		return $row;
	}

	/**
	 * Before the first check the page has one button and no list, and it names what the check sends.
	 *
	 * @return void
	 */
	public function test_page_before_a_check(): void {
		$page = $this->page();

		$this->assertStringContainsString( '<h2>WordPress Files</h2><p>Compare the files of WordPress with the official ones,', $page );
		$this->assertStringContainsString( 'It sends WordPress.org the version and the language of your WordPress, not the address of your site.', $page );
		$this->assertStringEndsWith(
			'<div class="es-optimizer-scan"><p>The files of the installed WordPress have not been checked yet.</p>' . $this->form( 'scan', 'Check the WordPress files' ) . '<span class="description">Each click works for up to 15 seconds.</span></div>',
			$page
		);
	}

	/**
	 * Get the form of a button that checks.
	 *
	 * @param string $action Action.
	 * @param string $label  Button text.
	 * @return string Markup.
	 */
	private function form( string $action, string $label ): string {
		return '<form method="post" action="' . self::ADDRESS . '" style="display:inline-block;margin:0 8px 8px 0"><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_core" />'
			. '<input type="hidden" name="es_optimizer_core_action" value="' . $action . '" /><input type="submit" value="' . $label . '" /></form>';
	}

	/**
	 * The page describes the last check, and offers to continue one that has not finished.
	 *
	 * @return void
	 */
	public function test_check_panel(): void {
		$again = $this->form( 'scan', 'Check again from the start' ) . '<span class="description">';
		$fine  = 'Nothing is wrong: every file that WordPress needs is the official one, and no unknown file was found.';

		$this->keep( array( array( 'path' => 'readme.html', 'group' => 'missing', 'reason' => 'optional' ) ), array( 'files' => 3538, 'seconds' => 2.345 ) );
		$this->assertStringContainsString( '<div class="es-optimizer-scan"><p>Checked 2023-11-14 22:13 against the official list of WordPress 7.2. Files checked: 3,538. Time: 2.35 seconds.</p><p>' . $fine . '</p>' . $again, $this->page() );

		$GLOBALS['wp_local_package'] = 'de_DE';
		$this->keep( array(), array( 'pending' => array( array( 'wp-admin', '' ) ), 'files' => 1200 ) );
		$this->assertStringContainsString(
			'<div class="es-optimizer-scan"><p>Not finished yet; stopped 2023-11-14 22:13. Compared with the official list of WordPress 7.2–de_DE. Files checked so far: 1,200. Time so far: 0.00 seconds.</p>' . $this->form( 'scan_on', 'Continue the check' ) . $again,
			$this->page()
		);

		$this->keep( array(), array( 'unread' => 1 ) );
		$this->assertStringContainsString( ' seconds.</p><p>1 file or folder could not be read, so it was not checked.</p>' . $again, $this->page(), 'A file that was not checked may be wrong.' );
		$this->keep( array(), array( 'unread' => 2 ) );
		$this->assertStringContainsString( '<p>2 files or folders could not be read, so they were not checked.</p>', $this->page() );

		$this->keep( array( array() ) );
		$this->assertStringNotContainsString( $fine, $this->page() );
	}

	/**
	 * Each list shows its own files, and the first one with files is shown first. Every file has a search link.
	 *
	 * @return void
	 */
	public function test_lists(): void {
		$files = array(
			array( 'path' => 'wp-admin/new.php', 'changed' => 1700000600, 'modified' => 1600000000, 'size' => 2048 ),
			array( 'path' => 'wp-admin/older.php', 'reason' => 'old' ),
			array( 'path' => 'wp-content/mu-plugins/index.php', 'reason' => 'index' ),
			array( 'path' => 'wp-login.php', 'group' => 'missing', 'reason' => 'missing', 'size' => 0, 'modified' => 0, 'changed' => 0 ),
			array( 'path' => 'readme.html', 'group' => 'missing', 'reason' => 'optional', 'size' => 0, 'modified' => 0, 'changed' => 0 ),
		);
		$this->keep( $files );
		$cells = static fn ( string $reason, string $size, string $modified, string $changed ): string => '<td class="column-reason" data-colname="Why it is listed">' . $reason . '</td><td class="column-size" data-colname="Size">' . $size . '</td><td class="column-modified" data-colname="Modified">' . $modified . '</td><td class="column-changed" data-colname="Changed on disk">' . $changed . '</td></tr>';

		$page = $this->page();
		$this->assert_cells_name_their_columns( $page );
		$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">Listed files</h2>', $page );
		$this->assertStringContainsString( 'href="' . self::ADDRESS . '&amp;view=changed">Changed (0)</a>', $page );
		$this->assertStringContainsString( 'class="current" aria-current="page">Not part of WordPress (3)</a>', $page );
		$this->assertStringContainsString( 'href="' . self::ADDRESS . '&amp;view=missing">Missing (2)</a>', $page );
		$this->assertStringContainsString( '<label for="es-optimizer-core-select-all"><span class="screen-reader-text">Select all files on this page</span></label></td>', $page );
		$this->assertStringContainsString( '<p>Files in the folders of WordPress that do not belong to this version,', $page );
		$this->assertStringContainsString( $cells( 'Program code for the server', '2.0 KB', '2020-09-13 12:26', '2023-11-14 22:23' ), $page );
		$this->assertStringContainsString( '<td class="column-reason" data-colname="Why it is listed">An earlier WordPress had a file here, which updates normally delete</td>', $page );
		$this->assertStringContainsString( '<td class="column-reason" data-colname="Why it is listed">Holds code, but this file is normally empty</td>', $page );
		$this->assertLessThan( strpos( $page, 'older.php' ), strpos( $page, 'new.php' ), 'The file that changed last comes first.' );
		$this->assertSame( 3, substr_count( $page, 'https://www.google.com/search?q=' ) );
		$this->assertSame( 3, substr_count( $page, 'name="file_ids[]"' ) );
		$this->assertStringContainsString( '</form><p>"Modified" is stored with the file, and whoever writes a file can set it to any date. "Changed on disk" is set by the server', html_entity_decode( $page ) );
		$this->assertStringEndsWith( ' so it is harder to fake.</p>', $page );
		$this->assertStringNotContainsString( 'wp-login.php', $page );
		$file_id = es_optimizer_uploads_id( 'wp-admin/new.php' );
		$this->assertStringContainsString(
			'<tr><th scope="row" class="check-column"><input id="es-optimizer-core-' . $file_id . '" type="checkbox" name="file_ids[]" value="' . $file_id . '" /><label for="es-optimizer-core-' . $file_id . '"><span class="screen-reader-text">Select the file new.php</span></label></th>',
			$page
		);
		$this->assertStringContainsString(
			'<form method="post" action="' . self::ADDRESS . '&amp;view=unknown"><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_core" /><input type="hidden" name="es_optimizer_core_action" value="delete" />',
			$page
		);
		$this->assertStringContainsString( '</table><p><input type="submit" value="Delete the selected files" /></p></form>', $page );
		$this->assertSame( array( 'secondary', 'secondary' ), $GLOBALS['es_optimizer_test']['buttons']['Delete the selected files'], 'They only lead to the confirmation.' );

		$page = $this->page( array( 'view' => 'missing' ) );
		$this->assert_cells_name_their_columns( $page );
		$this->assertStringContainsString( $cells( 'Missing', '–', '–', '–' ), $page );
		$this->assertStringContainsString( $cells( 'Missing, but not needed', '–', '–', '–' ), $page );
		$this->assertSame( 2, substr_count( $page, 'https://www.google.com/search?q=' ) );
		$this->assertStringNotContainsString( 'es_file=', $page, 'There are no contents to show.' );
		$this->assertStringNotContainsString( 'type="checkbox"', $page );
		$this->assertStringNotContainsString( 'Changed on disk" is set', html_entity_decode( $page ) );

		$page = $this->page( array( 'view' => 'changed' ) );
		$this->assertStringEndsWith( '<p>No files of this kind were found.</p>', $page );
		$this->assertStringNotContainsString( 'This list keeps', $page );
		$this->assertStringContainsString( 'class="current" aria-current="page">Not part of WordPress (3)</a>', $this->page( array( 'view' => 'other' ) ) );

		$this->keep( array( array( 'path' => 'index.php', 'group' => 'changed', 'reason' => 'changed' ), array() ) );
		$page = $this->page();
		$this->assertStringContainsString( 'class="current" aria-current="page">Changed (1)</a>', $page );
		$this->assertStringContainsString( 'data-colname="Why it is listed">Differs from the official file</td>', $page );
		$this->assertStringContainsString( 'https://www.google.com/search?q=%22index.php%22', $page );
		$this->assertStringNotContainsString( 'type="checkbox"', $page );
		$this->assertStringContainsString( '"Changed on disk" is set by the server', html_entity_decode( $page ) );

		$this->keep( array( array( 'path' => 'wp-includes/notes.txt', 'reason' => 'unknown' ) ) );
		$this->assertStringContainsString( 'data-colname="Why it is listed">Not part of WordPress</td>', $this->page() );

		$this->keep( array() );
		$this->assertStringContainsString( 'class="current" aria-current="page">Changed (0)</a>', $this->page() );
	}

	/**
	 * A long list has pages, and says when it does not hold every file.
	 *
	 * @return void
	 */
	public function test_pages_of_a_list(): void {
		$files = array();

		foreach ( range( 101, 301 ) as $number ) {
			$files[] = array( 'path' => "wp-admin/file-{$number}.php" );
		}

		$this->keep( $files, array( 'counts' => array( 'unknown' => 400 ) ) );
		$page = $this->page( array( 'paged' => '2' ) );
		$this->assertStringContainsString( '<p>This list keeps 201 of the 601 files found. After you have dealt with these, check again for the others.</p>', $page );
		$this->assertSame( 100, substr_count( $page, 'name="file_ids[]"' ) );
		$this->assertStringContainsString( 'file-201.php', $page );
		$this->assertStringEndsWith( '<p>Page 2 of 3. <a href="' . self::ADDRESS . '&amp;view=unknown&amp;paged=1">Previous page</a> <a href="' . self::ADDRESS . '&amp;view=unknown&amp;paged=3">Next page</a></p>', $page );

		$page = $this->page( array( 'paged' => '9' ) );
		$this->assertSame( 1, substr_count( $page, 'name="file_ids[]"' ) );
		$this->assertStringEndsWith( '<p>Page 3 of 3. <a href="' . self::ADDRESS . '&amp;view=unknown&amp;paged=2">Previous page</a></p>', $page );
		$this->assertStringContainsString( '<p>Page 1 of 3. <a href=', $this->page( array( 'paged' => '0' ) ) );
		$this->assertStringContainsString( '<p>Page 1 of 3. <a href=', $this->page() );

		$this->keep( array_slice( $files, 0, 100 ) );
		$page = $this->page();
		$this->assertStringNotContainsString( 'Page 1 of', $page );
		$this->assertStringNotContainsString( 'This list keeps', $page );
	}

	/**
	 * A hostile file name prints as text.
	 *
	 * @return void
	 */
	public function test_hostile_names(): void {
		$name = '"><script>alert(1)</script>.php';
		$this->keep( array( array( 'path' => 'wp-admin/' . $name ), array( 'path' => $name, 'group' => 'changed', 'reason' => 'changed' ) ) );

		foreach ( array( $this->page( array( 'view' => 'unknown' ) ), $this->page( array( 'view' => 'changed' ) ), $this->page( array( 'es_file' => es_optimizer_uploads_id( $name ) ) ) ) as $page ) {
			$this->assertStringNotContainsString( '<script', $page );
			$this->assertStringContainsString( '&lt;script&gt;', $page );
		}
	}

	/**
	 * The preview shows a listed file as text. Only one that is not part of WordPress has the button that leads to the confirmation.
	 *
	 * @return void
	 */
	public function test_preview(): void {
		$ids  = $this->scan( array( 'a.php' => '<?php echo 1;', 'index.php' => '<b>changed</b>' ) );
		$head = static fn ( string $name, string $view, string $reason ): string => '<h2 id="es-optimizer-list-title">Contents of ' . $name . '</h2><p><a href="' . self::ADDRESS . '&amp;view=' . $view . '">Back to the list</a> | '
			. '<a href="https://www.google.com/search?q=%22' . $name . '%22" target="_blank" rel="noopener noreferrer">Search on Google<span class="screen-reader-text"> ' . $name . ' (opens in a new tab)</span></a></p><p><code>/wp-admin/' . $name . '</code>: ' . $reason . '</p>';

		$page = $this->page( array( 'es_file' => $ids[0] ) );
		$this->assertStringContainsString( $head( 'a.php', 'unknown', 'Program code for the server' ), $page );
		$this->assertStringEndsWith(
			'&lt;?php echo 1;</pre><form method="post" action="' . self::ADDRESS . '&amp;view=unknown"><p><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_core" /><input type="hidden" name="es_optimizer_core_action" value="delete" />'
			. '<input type="hidden" name="file_ids[]" value="' . $ids[0] . '" /><input type="submit" value="Delete this file" /></p></form>',
			$page
		);
		$this->assertStringNotContainsString( 'es-optimizer-scan', $page );

		$page = $this->page( array( 'es_file' => $ids[1] ) );
		$this->assertStringContainsString( $head( 'index.php', 'changed', 'Differs from the official file' ), $page );
		$this->assertStringEndsWith( '&lt;b&gt;changed&lt;/b&gt;</pre>', $page );

		// What is not there anymore cannot be shown or deleted.
		// nosemgrep: php.lang.security.unlink-use.unlink-use
		unlink( ABSPATH . 'wp-admin/a.php' );
		$this->assertStringNotContainsString( '<form', $this->page( array( 'es_file' => $ids[0] ) ) );

		$this->keep( array( array( 'path' => 'wp-login.php', 'group' => 'missing', 'reason' => 'missing' ) ) );

		foreach ( array( es_optimizer_uploads_id( 'wp-login.php' ), 'other' ) as $file_id ) {
			$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">Listed files</h2>', $this->page( array( 'es_file' => $file_id ) ) );
		}
	}

	/**
	 * The contents of a copy of the settings file are not shown, because it holds the password of the database. It can be deleted.
	 *
	 * @return void
	 */
	public function test_copies_of_the_settings_file(): void {
		$note = 'The contents of a file named like wp-config.php are not shown,';
		$ids  = $this->scan( array( 'my-WP-Config.old.php' => "<?php\ndefine( 'DB_PASSWORD', 'secret' );\n", 'other-config.php' => null ) );
		$page = $this->page();

		$this->assertStringContainsString( '</form><p>' . $note, $page );
		$this->assertStringContainsString( ' If it is an old copy, delete it.</p><p>', $page );
		$this->assertStringContainsString( 'name="file_ids[]" value="' . $ids[0] . '"', $page );
		$this->assertStringNotContainsString( 'es_file=' . $ids[0], $page );
		$this->assertStringContainsString( 'es_file=' . $ids[1], $page );

		$page = $this->page( array( 'es_file' => $ids[0] ) );
		$this->assertStringNotContainsString( 'secret', $page );
		$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">Listed files</h2>', $page );

		$this->keep( array( array( 'path' => 'wp-config-sample.php', 'group' => 'missing', 'reason' => 'optional' ), array( 'path' => 'wp-config/a.php' ) ) );
		$this->assertStringNotContainsString( $note, $this->page( array( 'view' => 'missing' ) ), 'There are no contents.' );
		$this->assertStringNotContainsString( $note, $this->page( array( 'view' => 'unknown' ) ), 'The name counts, not the folder.' );
	}

	/**
	 * WordPress's own button that installs its version again is there only when files were changed or are missing.
	 *
	 * @return void
	 */
	public function test_repair(): void {
		$changed  = array( 'path' => 'index.php', 'group' => 'changed', 'reason' => 'changed' );
		$missing  = array( 'path' => 'wp-login.php', 'group' => 'missing', 'reason' => 'missing' );
		$optional = array( 'path' => 'readme.html', 'group' => 'missing', 'reason' => 'optional' );
		$heading  = '<div class="es-optimizer-scan"><h2>Repair WordPress</h2>';
		$offer    = array( 'response' => 'latest', 'current' => '7.2', 'locale' => 'en_US' );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'update_core' );
		$GLOBALS['es_optimizer_test']['core_updates'] = array( (object) $offer );

		foreach ( array( array(), array( array() ), array( $optional ) ) as $files ) {
			$this->keep( $files );
			$this->assertStringNotContainsString( 'Repair WordPress', $this->page() );
		}

		foreach ( array( array( $changed ), array( $missing ), array( $changed, $missing, $optional ) ) as $files ) {
			$this->keep( $files );
			$page = $this->page();
			$this->assertStringContainsString( $heading . '<p>WordPress can download its version again and replace all its files.', $page );
			$this->assertStringContainsString(
				' Make a backup first.</p><form method="post" action="https://site.example/wp-admin/update-core.php?action=do-core-reinstall"><p><input type="hidden" name="_wpnonce" value="nonce-upgrade-core" />'
				. '<input type="hidden" name="version" value="7.2" /><input type="hidden" name="locale" value="en_US" /><input type="submit" name="upgrade" id="upgrade" value="Re-install version 7.2" /></p></form></div><h2 id="es-optimizer-list-title">',
				$page
			);
		}

		$this->assertSame( array( 'secondary' ), array_values( array_unique( $GLOBALS['es_optimizer_test']['buttons']['Re-install version 7.2'] ) ) );

		$GLOBALS['wp_local_package']                  = 'de_DE';
		$GLOBALS['es_optimizer_test']['core_updates'] = array( (object) $offer, (object) array_merge( $offer, array( 'locale' => 'de_DE' ) ) );
		$this->keep( array( $changed ) );
		$page = $this->page();
		$this->assertStringContainsString( 'name="locale" value="de_DE" /><input type="submit" name="upgrade" id="upgrade" value="Re-install version 7.2–de_DE" />', $page );
		unset( $GLOBALS['wp_local_package'] );

		// WordPress offers only its newest version.
		$GLOBALS['es_optimizer_test']['core_updates'] = array( (object) array_merge( $offer, array( 'response' => 'upgrade', 'current' => '7.3' ) ) );
		$GLOBALS['es_optimizer_test']['multisite']    = true;
		$this->keep( array( $changed ) );
		$this->assertStringContainsString(
			$heading . '<p>WordPress installs only its newest version again, and this site runs another one. Updating WordPress also replaces all its files.</p><p><a href="https://site.example/wp-admin/network/update-core.php" class="button">Go to the Updates screen</a></p></div><h2 ',
			$this->page()
		);

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$GLOBALS['es_optimizer_test']['core_updates'] = array( (object) $offer );
		$page = $this->page();
		$this->assertStringContainsString( $heading . '<p>This site does not allow updates from the admin area.', $page );
		$this->assertStringContainsString( 'wp core download --force --skip-content', $page );
		$this->assertStringContainsString( ' on the server.</p></div><h2 ', $page );
		$this->assertStringNotContainsString( 'update-core.php', $page );
	}

	/**
	 * The page checks the nonce again before it shows a selection, and only when a form was posted.
	 *
	 * @return void
	 */
	public function test_the_selection_needs_the_nonce(): void {
		$this->keep( array( array() ) );
		$file_id = es_optimizer_uploads_id( 'wp-admin/a.php' );
		$nothing = array( 'files' => array(), 'refused' => false );

		$GLOBALS['es_optimizer_test']['nonce_ok']      = false;
		$GLOBALS['es_optimizer_test']['nonce_checked'] = array();
		$_POST                                         = array( 'file_ids' => array( $file_id ) );
		$this->assertSame( $nothing, es_optimizer_core_read_selection() );
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['nonce_checked'] );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'es_optimizer_core_action' => 'delete', 'file_ids' => array( $file_id ) );
		$this->assertSame( 'The link you followed has expired.', $this->die_message( es_optimizer_core_read_selection( ... ) ) );
		$this->assertSame( array( 'es_optimizer_core' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );

		$GLOBALS['es_optimizer_test']['nonce_ok'] = true;
		$this->assertSame( array( array( $file_id ), false ), array( array_keys( es_optimizer_core_read_selection()['files'] ), es_optimizer_core_read_selection()['refused'] ) );

		// Another action of the same form selects nothing.
		$_POST['es_optimizer_core_action'] = 'scan';
		$this->assertSame( $nothing, es_optimizer_core_read_selection() );
	}

	/**
	 * Site Health shows the result of a finished check, and has nothing to show without one.
	 *
	 * @return void
	 */
	public function test_site_health(): void {
		$tests = static fn (): array => array_keys( es_optimizer_add_site_health_test( array( 'direct' => array() ) )['direct'] );
		$this->assertSame( array( 'es_optimizer_software' ), $tests() );
		$this->keep( array(), array( 'pending' => array( array( 'wp-admin', '' ) ) ) );
		$this->assertSame( array( 'es_optimizer_software' ), $tests(), 'A check that has not finished says nothing.' );

		$this->keep( array( array( 'path' => 'readme.html', 'group' => 'missing', 'reason' => 'optional' ) ) );
		$this->assertSame( array( 'es_optimizer_software', 'es_optimizer_core_files' ), $tests() );
		$test = es_optimizer_add_site_health_test( array( 'direct' => array() ) )['direct']['es_optimizer_core_files'];
		$this->assertSame( 'WordPress files', $test['label'] );
		$this->assertSame(
			array(
				'label'       => 'The WordPress files are the official ones',
				'status'      => 'good',
				'badge'       => array( 'label' => 'Security', 'color' => 'blue' ),
				'description' => '<p>Site Optimizer last compared the files of WordPress with the official list on 2023-11-14 22:13. Changed files: 0. Files that are not part of WordPress: 0. Missing files: 0.</p>',
				'actions'     => '<p><a href="' . self::ADDRESS . '">See the files, or check them again</a></p>',
				'test'        => 'es_optimizer_core_files',
			),
			$test['test']()
		);

		$this->keep( array( array( 'path' => 'index.php', 'group' => 'changed', 'reason' => 'changed' ), array(), array( 'path' => 'b.php' ) ), array( 'counts' => array( 'missing' => 1234 ) ) );
		$result = es_optimizer_core_test_files();
		$this->assertSame( array( 'Some WordPress files are not as they should be', 'critical' ), array( $result['label'], $result['status'] ) );
		$this->assertStringContainsString( 'Changed files: 1. Files that are not part of WordPress: 2. Missing files: 1,234.', $result['description'] );
		$this->assertArrayNotHasKey( 'requests', $GLOBALS['es_optimizer_test'], 'Site Health checks nothing itself.' );
	}
}
