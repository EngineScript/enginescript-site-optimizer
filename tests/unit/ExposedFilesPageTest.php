<?php
/**
 * Tests for the Exposed Files page: requests, the confirmation before deletion, the notices, the lists, the advice, and the result in Site Health.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/exposed-files-page.php with a small WordPress folder and the doubles from the bootstrap.
 */
final class ExposedFilesPageTest extends EsOptimizerTestCase {

	/**
	 * Address of the page, as the markup holds it.
	 */
	private const ADDRESS = 'https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=exposed';

	/**
	 * Create the folder of WordPress.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		mkdir( ABSPATH, 0777, true );
	}

	/**
	 * Remove the folder and the request.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( array_diff( (array) scandir( ABSPATH ), array( '.', '..' ) ) as $name ) {
			// The folder is one that the test created.
			// nosemgrep: php.lang.security.unlink-use.unlink-use
			unlink( ABSPATH . $name );
		}

		rmdir( ABSPATH );
		rmdir( dirname( ABSPATH ) );
		unset( $_SERVER['REQUEST_METHOD'] );
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * Get the full path of a file in the folder of WordPress, as the check writes it.
	 *
	 * @param string $name Name.
	 * @return string Path.
	 */
	private static function path( string $name ): string {
		return realpath( ABSPATH ) . '/' . $name;
	}

	/**
	 * Write files into the folder of WordPress, and check for exposed files. The web server sends each of them.
	 *
	 * @param string ...$names File names.
	 * @return array<int, string> IDs of the files, in the order given.
	 */
	private function scan( string ...$names ): array {
		foreach ( $names as $name ) {
			file_put_contents( ABSPATH . $name, 'sample' );
		}

		clearstatcache();
		$GLOBALS['es_optimizer_test']['http'] = static fn (): array => array( 'response' => array( 'code' => 200 ), 'body' => 'sample' );
		$this->assertSame( 'scanned', es_optimizer_exposed_scan( false ) );

		return array_map( static fn ( string $name ): string => es_optimizer_uploads_id( self::path( $name ) ), $names );
	}

	/**
	 * Keep a result with the given files, without files on the disk.
	 *
	 * @param array<int, array<string, mixed>> $files  Parts of each file; its path is a name in the folder of WordPress.
	 * @param array<string, mixed>             $others Other parts of the result.
	 * @return void
	 */
	private function keep( array $files, array $others = array() ): void {
		$scan = array_merge( es_optimizer_uploads_new_scan(), array( 'time' => 1700000000, 'pending' => array() ), $others );

		foreach ( $files as $file ) {
			$file        += array( 'path' => 'a.sql', 'group' => 'public', 'reason' => 'database', 'offset' => 0, 'size' => 10, 'modified' => 1700000000, 'changed' => 1700000000 );
			$file['path'] = self::path( $file['path'] );
			$scan['found'][ es_optimizer_uploads_id( $file['path'] ) ] = $file;
			$scan['counts'][ $file['group'] ] ??= 0;
			++$scan['counts'][ $file['group'] ];
		}

		es_optimizer_exposed_save_scan( $scan );
	}

	/**
	 * Post a form of the page.
	 *
	 * @param array<string, mixed>  $fields Form fields.
	 * @param array<string, string> $args   Query arguments of the address that the form posts to.
	 * @return array<string, mixed>|null Query arguments of the address that follows, or null when the page is shown.
	 */
	private function post( array $fields, array $args = array() ): ?array {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $fields;
		$_GET                      = $args;
		$url                       = es_optimizer_exposed_process_request();

		if ( null === $url ) {
			return null;
		}

		$this->assertStringStartsWith( 'https://site.example/wp-admin/options-general.php?', $url );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $found );
		$this->assertSame( array( 'es-optimizer-settings', 'exposed' ), array( $found['page'], $found['tab'] ) );

		return array_diff_key( $found, array( 'page' => 1, 'tab' => 1 ) );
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
		$page = $this->capture( 'es_optimizer_exposed_render_tab' );
		$this->assert_elements_are_closed( $page );

		return $page;
	}

	/**
	 * Nothing happens without the page's own form.
	 *
	 * @return void
	 */
	public function test_nothing_happens_without_the_form(): void {
		$this->assertNull( es_optimizer_exposed_process_request() );
		$this->assertNull( $this->post( array( 'es_optimizer_core_action' => 'scan' ) ) );

		$_POST                     = array( 'es_optimizer_exposed_action' => 'scan' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertNull( es_optimizer_exposed_process_request() );
		$this->assertNull( es_optimizer_exposed_get_scan() );

		file_put_contents( ABSPATH . '.env', 'sample' );
		$this->page();
		$this->assertArrayNotHasKey( 'requests', $GLOBALS['es_optimizer_test'], 'Opening the page asks for nothing.' );

		es_optimizer_add_settings_page();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-settings_page_es-optimizer-settings', 'es_optimizer_exposed_handle_request' ) );
	}

	/**
	 * A request needs the capability, and the nonce of this page.
	 *
	 * @return void
	 */
	public function test_a_request_needs_the_capability_and_the_nonce(): void {
		$ids     = $this->scan( '.env' );
		$request = fn (): ?array => $this->post( array( 'es_optimizer_exposed_action' => 'delete_confirmed', 'file_ids' => $ids, 'confirm_delete' => '1' ) );
		$refused = 'You do not have sufficient permissions to look for exposed files.';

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
		$this->assertSame( array( 'es_optimizer_exposed' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );
		$this->assertFileExists( ABSPATH . '.env' );
	}

	/**
	 * An unknown action stops the request.
	 *
	 * @return void
	 */
	public function test_an_unknown_action_stops_the_request(): void {
		foreach ( array( 'delete_all', array( 'scan' ), '' ) as $action ) {
			$this->assertSame( 'Unknown action.', $this->die_message( fn () => $this->post( array( 'es_optimizer_exposed_action' => $action ) ) ) );
		}
	}

	/**
	 * What the form sends is reduced to keys, and anything that is no text is dropped.
	 *
	 * @return void
	 */
	public function test_what_is_read_from_the_form(): void {
		$_POST = array( 'es_optimizer_exposed_action' => 'Delete<b>', 'file_ids' => array( 5, array( 'x' ), 'F0<a/>-../1' ), 'confirm_delete' => '1' );
		$this->assertSame( array( 'action' => 'deleteb', 'ids' => array( 'f0a-1' ), 'confirm' => true ), es_optimizer_exposed_read_submission() );

		$_POST = array();
		$this->assertSame( array( 'action' => '', 'ids' => array(), 'confirm' => false ), es_optimizer_exposed_read_submission() );
	}

	/**
	 * A check leads back to the page, which says how it went.
	 *
	 * @return void
	 */
	public function test_check_action(): void {
		file_put_contents( ABSPATH . '.env', 'sample' );
		$pending = array( 'pending' => array( array( self::path( '.env' ), '' ) ), 'files' => 100 );

		$this->assertSame( array( 'es_notice' => 'scanned' ), $this->post( array( 'es_optimizer_exposed_action' => 'scan' ) ) );
		$this->assertSame( 1, es_optimizer_exposed_get_scan()['files'] );

		// Only going on keeps what was counted before.
		$this->keep( array(), $pending );
		$this->assertSame( array( 'es_notice' => 'scanned' ), $this->post( array( 'es_optimizer_exposed_action' => 'scan_on' ) ) );
		$this->assertSame( 100, es_optimizer_exposed_get_scan()['files'] );
		$this->keep( array(), $pending );
		$this->post( array( 'es_optimizer_exposed_action' => 'scan' ) );
		$this->assertSame( 1, es_optimizer_exposed_get_scan()['files'] );

		$GLOBALS['es_optimizer_test']['fail_site_option'] = true;
		$this->assertSame( array( 'es_notice' => 'scan_failed' ), $this->post( array( 'es_optimizer_exposed_action' => 'scan' ) ) );
	}

	/**
	 * Notices, with their type.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> Notice code, type, and the start of the text.
	 */
	public static function noticeProvider(): array {
		return array(
			'finished'       => array( 'scanned', 'success', 'The check is finished.' ),
			'stopped'        => array( 'scan_paused', 'info', 'The check is not finished: it stopped to keep the request short.' ),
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
	 * The page says how many files were deleted.
	 *
	 * @return void
	 */
	public function test_deletion_notices(): void {
		$this->assertStringStartsWith( '<h2>Exposed Files</h2>', $this->page(), 'No notice without a result.' );
		$this->assertStringStartsWith( '<div class="notice notice-success"><p>2 files were deleted permanently.</p></div>', $this->page( array( 'es_changed' => '2' ) ) );
	}

	/**
	 * Deleting takes two steps: the page asks, and the box must be ticked. It leads back to the list that was open.
	 *
	 * @return void
	 */
	public function test_deleting_needs_the_confirmation(): void {
		$ids  = $this->scan( '.env', 'b.sql' );
		$form = array( 'file_ids' => array( $ids[0], 'f00000000000000000000' ) );
		$view = array( 'view' => 'closed' );

		$this->assertNull( $this->post( array( 'es_optimizer_exposed_action' => 'delete' ) + $form ) );
		$page = $this->page( $view );
		$this->assert_cells_name_their_columns( $page );
		$this->assertStringContainsString(
			'<h2 id="es-optimizer-list-title">Delete 1 file permanently?</h2><div class="notice notice-warning inline"><p><strong>This cannot be undone.</strong> The files do not go to a trash: only a backup can bring them back. '
			. 'If a plugin, your host, or another program uses one of them, that part of the site stops working.</p></div><table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr><th scope="col" class="manage-column column-file column-primary">File</th>',
			$page
		);
		$this->assertStringContainsString( '</tr></thead><tbody><tr>' . $this->name_cell( '.env' ) . '<td class="column-reason"', $page );
		$this->assertStringContainsString( '</tbody></table><p>If a public file holds passwords or keys, change those too:', $page );
		$this->assertStringContainsString(
			'</p><form method="post" action="' . self::ADDRESS . '&amp;view=closed"><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_exposed" /><input type="hidden" name="es_optimizer_exposed_action" value="delete_confirmed" />'
			. '<input type="hidden" name="file_ids[]" value="' . $ids[0] . '" /><p><input id="es-optimizer-confirm-delete" type="checkbox" name="confirm_delete" value="1" required />',
			$page
		);
		$this->assertStringEndsWith( '<p><input type="submit" value="Delete the files permanently" /> <a href="' . self::ADDRESS . '&amp;view=closed" class="button">Cancel</a></p></form>', $page );

		foreach ( array( $ids[1], 'f00000000000000000000', 'Tick the box first.', 'class="check-column"', 'Check again' ) as $other ) {
			$this->assertStringNotContainsString( $other, $page );
		}

		foreach ( array( array(), array( 'confirm_delete' => 'yes' ), array( 'confirm_delete' => array( '1' ) ) ) as $box ) {
			$this->assertNull( $this->post( array( 'es_optimizer_exposed_action' => 'delete_confirmed' ) + $form + $box ) );
			$this->assertStringContainsString( 'Nothing was deleted. Tick the box first.', $this->page() );
		}

		$this->assertFileExists( ABSPATH . '.env' );
		$this->assertSame( $view + array( 'es_changed' => '1', 'es_skipped_unlisted' => '1' ), $this->post( array( 'es_optimizer_exposed_action' => 'delete_confirmed', 'confirm_delete' => '1' ) + $form, $view ) );
		$this->assertFileDoesNotExist( ABSPATH . '.env' );
		$this->assertFileExists( ABSPATH . 'b.sql' );
	}

	/**
	 * A repository cannot be selected for deletion, and neither can a file that is not listed.
	 *
	 * @return void
	 */
	public function test_nothing_to_delete(): void {
		$nothing = static fn ( int $count ): array => array( 'view' => 'public', 'es_changed' => '0', 'es_skipped_unlisted' => (string) $count );
		$this->assertSame( $nothing( 1 ), $this->post( array( 'es_optimizer_exposed_action' => 'delete', 'file_ids' => array( 'x' ) ) ), 'Without a check.' );
		$this->keep( array( array( 'path' => '.git/HEAD', 'reason' => 'repository' ) ) );

		foreach ( array( 'delete', 'delete_confirmed' ) as $action ) {
			$this->assertSame( $nothing( 2 ), $this->post( array( 'es_optimizer_exposed_action' => $action, 'file_ids' => array( es_optimizer_uploads_id( self::path( '.git/HEAD' ) ), 'x', array( 'y' ) ), 'confirm_delete' => '1' ) ) );
			$this->assertStringNotContainsString( 'permanently?', $this->page() );
		}

		$this->assertSame( $nothing( 0 ), $this->post( array( 'es_optimizer_exposed_action' => 'delete', 'file_ids' => 'all' ) ) );
	}

	/**
	 * A site that forbids changes to its files offers no deletion, and refuses one.
	 *
	 * @return void
	 */
	public function test_a_site_that_forbids_changes(): void {
		$ids                                    = $this->scan( '.env' );
		$GLOBALS['es_optimizer_test']['locked'] = true;

		foreach ( array( 'delete', 'delete_confirmed' ) as $action ) {
			$this->assertSame( array( 'view' => 'public', 'es_notice' => 'locked' ), $this->post( array( 'es_optimizer_exposed_action' => $action, 'file_ids' => $ids, 'confirm_delete' => '1' ) ) );
		}

		$this->assertFileExists( ABSPATH . '.env' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$page                      = $this->page();
		$this->assertStringContainsString( '<p>This site does not allow changes to its files from the admin area, so the files cannot be deleted here. Delete them over SFTP or SSH, or ask your host.</p><table ', $page );
		$this->assertStringContainsString( $this->name_cell( '.env' ), $page );
		$this->assertStringNotContainsString( 'type="checkbox"', $page );
		$this->assertStringNotContainsString( 'Delete the selected files', $page );
	}

	/**
	 * Get the first cell of the row of a file in the folder of WordPress: its name, its address, and the search.
	 *
	 * @param string $name File name.
	 * @return string Markup.
	 */
	private function name_cell( string $name ): string {
		return '<td class="column-file column-primary"><strong>' . $name . '</strong><br /><a href="https://site.example/wp/' . $name . '" target="_blank" rel="noopener noreferrer">https://site.example/wp/' . $name
			. '<span class="screen-reader-text"> (opens in a new tab)</span></a><br /><a href="https://www.google.com/search?q=%22' . $name . '%22" target="_blank" rel="noopener noreferrer">Search on Google<span class="screen-reader-text"> ' . $name . ' (opens in a new tab)</span></a>'
			. '<button type="button" class="toggle-row"><span class="screen-reader-text">Show more details</span></button></td>';
	}

	/**
	 * Before the first check the page has one button and no list. It names the folders, and says whom the check asks.
	 *
	 * @return void
	 */
	public function test_page_before_a_check(): void {
		$page = $this->page();

		$this->assertStringContainsString( '<h2>Exposed Files</h2><p>Find private files, such as backups, logs, and copies of wp-config.php, and test whether visitors can download them.</p>', $page );
		$this->assertStringContainsString( 'The check changes nothing and sends nothing to other services: it only asks for addresses of this site.', $page );
		$this->assertStringContainsString( 'A firewall or a content delivery network can treat a real visitor differently,', $page );
		$this->assertStringEndsWith(
			'<div class="es-optimizer-scan"><p>This site has not been checked for exposed files yet.</p>' . $this->folders() . $this->form( 'scan', 'Look for exposed files' ) . '<span class="description">Each click works for up to 15 seconds.</span></div>',
			$page
		);
	}

	/**
	 * Get the line with the folders that are checked.
	 *
	 * @return string Markup.
	 */
	private function folders(): string {
		return '<p>Folders that are checked: ' . realpath( ABSPATH ) . '</p>';
	}

	/**
	 * Get the form of a button that checks.
	 *
	 * @param string $action Action.
	 * @param string $label  Button text.
	 * @return string Markup.
	 */
	private function form( string $action, string $label ): string {
		return '<form method="post" action="' . self::ADDRESS . '" style="display:inline-block;margin:0 8px 8px 0"><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_exposed" />'
			. '<input type="hidden" name="es_optimizer_exposed_action" value="' . $action . '" /><input type="submit" value="' . $label . '" /></form>';
	}

	/**
	 * The page describes the last check, and offers to continue one that has not finished.
	 *
	 * @return void
	 */
	public function test_check_panel(): void {
		$again = $this->folders() . $this->form( 'scan', 'Check again from the start' ) . '<span class="description">';
		$fine  = 'No private file was found in these folders.';

		$this->keep( array(), array( 'files' => 1234, 'seconds' => 2.345 ) );
		$this->assertStringContainsString( '<div class="es-optimizer-scan"><p>Checked 2023-11-14 22:13. Files looked at: 1,234. Private files found: 0. Time: 2.35 seconds.</p><p>' . $fine . '</p>' . $again, $this->page() );

		$this->keep( array( array(), array( 'path' => 'b.sql', 'group' => 'closed' ) ) );
		$this->assertStringContainsString( 'Private files found: 2. Time: 0.00 seconds.</p>' . $again, $this->page() );

		$this->keep( array( array() ), array( 'pending' => array( array( 'x', '' ), array( 'y', '' ) ), 'files' => 30 ) );
		$this->assertStringContainsString(
			'<div class="es-optimizer-scan"><p>Not finished yet; stopped 2023-11-14 22:13. Files looked at: 30. Private files tested so far: 1, and 2 are left. Time so far: 0.00 seconds.</p>'
			. $this->folders() . $this->form( 'scan_on', 'Continue the check' ) . $this->form( 'scan', 'Check again from the start' ),
			$this->page()
		);
		$this->keep( array(), array( 'pending' => array( array( 'x', '' ) ) ) );
		$this->assertStringNotContainsString( $fine, $this->page() );

		$this->keep( array(), array( 'unread' => 1 ) );
		$this->assertStringContainsString( ' seconds.</p><p>1 folder could not be read, so it was not checked.</p>' . $again, $this->page(), 'It may hold private files.' );
		$this->keep( array(), array( 'unread' => 2 ) );
		$this->assertStringContainsString( '<p>2 folders could not be read, so they were not checked.</p>', $this->page() );
	}

	/**
	 * Each list shows its own files with advice, and the public ones are shown first.
	 *
	 * @return void
	 */
	public function test_lists(): void {
		$this->keep(
			array(
				array( 'path' => 'older.sql' ),
				array( 'path' => 'new.zip', 'reason' => 'archive', 'changed' => 1700000600, 'modified' => 1600000000, 'size' => 2048 ),
				array( 'path' => 'a.log', 'group' => 'closed', 'reason' => 'log' ),
			)
		);

		$page = $this->page();
		$this->assert_cells_name_their_columns( $page );
		$this->assert_button_above_and_below( 'value="Delete the selected files"', $page );
		$this->assertStringContainsString( 'class="current" aria-current="page">Public (2)</a>', $page );
		$this->assertStringContainsString( 'href="' . self::ADDRESS . '&amp;view=untested">Could not be tested (0)</a>', $page );
		$this->assertStringContainsString( 'href="' . self::ADDRESS . '&amp;view=closed">Not public (1)</a>', $page );
		$this->assertStringContainsString( '<p>Anyone who knows or guesses the address of these files can read them,', $page );
		$this->assertStringContainsString( ' or block its address on the server.</p><p>If a public file holds passwords or keys, change those too:', $page );
		$this->assertStringContainsString(
			$this->name_cell( 'new.zip' ) . '<td class="column-reason" data-colname="Why it is listed">An archive, which can hold a copy of the site</td><td class="column-size" data-colname="Size">2.0 KB</td>'
			. '<td class="column-modified" data-colname="Modified">2020-09-13 12:26</td><td class="column-changed" data-colname="Changed on disk">2023-11-14 22:23</td></tr>',
			$page
		);
		$this->assertLessThan( strpos( $page, 'older.sql' ), strpos( $page, 'new.zip' ), 'The file that changed last comes first.' );
		$this->assertSame( 2, substr_count( $page, 'name="file_ids[]"' ) );
		$this->assertStringNotContainsString( 'a.log', $page );
		$file_id = es_optimizer_uploads_id( self::path( 'new.zip' ) );
		$this->assertStringContainsString(
			'<tr><th scope="row" class="check-column"><input id="es-optimizer-exposed-' . $file_id . '" type="checkbox" name="file_ids[]" value="' . $file_id . '" /><label for="es-optimizer-exposed-' . $file_id . '"><span class="screen-reader-text">Select the file new.zip</span></label></th>',
			$page
		);
		$this->assertStringContainsString(
			'<form method="post" action="' . self::ADDRESS . '&amp;view=public"><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_exposed" /><input type="hidden" name="es_optimizer_exposed_action" value="delete" />',
			$page
		);
		$this->assertStringEndsWith( '</table><p><input type="submit" value="Delete the selected files" /></p></form>', $page );
		$this->assertSame( array( 'secondary', 'secondary' ), $GLOBALS['es_optimizer_test']['buttons']['Delete the selected files'], 'They only lead to the confirmation.' );

		$page = $this->page( array( 'view' => 'closed' ) );
		$this->assertStringContainsString( '<p>The server did not give these files away.', $page );
		$this->assertStringContainsString( $this->name_cell( 'a.log' ), $page );
		$this->assertStringNotContainsString( 'If a public file holds passwords', $page );
		$this->assertStringNotContainsString( 'new.zip', $page );

		$page = $this->page( array( 'view' => 'untested' ) );
		$this->assertStringEndsWith( '<div class="clear"></div><p>No files of this kind were found.</p>', $page );

		// Without public files, the first list with files is shown.
		$this->keep( array( array( 'group' => 'closed' ), array( 'path' => 'b.sql', 'group' => 'untested' ) ) );
		$this->assertStringContainsString( '<p>The site gave no usable answer to its own request,', $this->page() );
		$this->keep( array() );
		$this->assertStringContainsString( 'class="current" aria-current="page">Public (0)</a>', $this->page() );
	}

	/**
	 * A repository has no checkbox. The page says how to remove or block it, and how to keep a log from coming back.
	 *
	 * @return void
	 */
	public function test_advice(): void {
		$log        = '<p>WordPress writes errors to debug.log while WP_DEBUG_LOG is on in wp-config.php, so a deleted log comes back.';
		$repository = '<p>A folder such as .git holds the whole history of the code,';
		$row        = '<strong>.git</strong><br /><a href="https://site.example/wp/.git/HEAD" target="_blank" rel="noopener noreferrer">https://site.example/wp/.git/HEAD<span';
		$dashes     = '<td class="column-reason" data-colname="Why it is listed">The history of the program code, as a whole folder</td><td class="column-size" data-colname="Size">–</td><td class="column-modified" data-colname="Modified">–</td><td class="column-changed" data-colname="Changed on disk">–</td>';
		$folder     = array( 'path' => '.git/HEAD', 'reason' => 'repository' );
		mkdir( ABSPATH . '.git' );

		$this->keep( array( $folder, array( 'path' => 'a.log', 'reason' => 'log' ) ) );
		$page = $this->page();
		$this->assert_cells_name_their_columns( $page );
		$this->assertStringContainsString( '<tr><td class="check-column"></td><td class="column-file column-primary">' . $row, $page );
		$this->assertStringContainsString( $dashes, $page );
		$this->assertSame( 1, substr_count( $page, 'name="file_ids[]"' ) );
		$this->assertStringContainsString( '</form>' . $log, $page );
		$this->assertStringContainsString( ' outside the folder of the website.</p>' . $repository, $page );
		$this->assertStringEndsWith(
			' Otherwise block it on the server:</p><ul class="ul-disc"><li>Nginx, in the server block of the site, before the other locations: <code>location ~ "/\.(git|svn)(/|$)" { return 403; }</code></li>'
			. '<li>Apache, in the .htaccess file of the main folder: <code>RedirectMatch 403 "/\.(git|svn)(/|$)"</code></li></ul>',
			$page
		);

		// With nothing to select there is no form.
		$this->keep( array( $folder ) );
		$page = $this->page();
		$this->assertStringContainsString( '<tbody><tr><td class="column-file column-primary">' . $row, $page );
		$this->assertStringContainsString( '</table>' . $repository, $page );
		$this->assertStringNotContainsString( $log, $page );
		$this->assertStringNotContainsString( 'type="checkbox"', $page );
		$this->assertStringNotContainsString( 'Delete the selected files', $page );
		rmdir( ABSPATH . '.git' );

		// A file whose folder is gone has no address anymore.
		$this->keep( array( array( 'path' => 'gone/a.sql' ) ) );
		$this->assertStringContainsString( '<strong>a.sql</strong><br /><a href="https://www.google.com/', $this->page() );
	}

	/**
	 * Every kind of file has its own text.
	 *
	 * @return void
	 */
	public function test_kinds_of_files(): void {
		$texts = array_map( es_optimizer_exposed_reason_label( ... ), array( 'repository', 'setup', 'settings', 'log', 'database', 'archive', 'key', 'copy' ) );

		$this->assertSame(
			array( 'The history of the program code, as a whole folder', 'Shows the setup of PHP and the server', 'Settings, often with passwords', 'A log', 'A copy of a database', 'An archive, which can hold a copy of the site', 'A key or passwords', 'An old copy of a file' ),
			$texts
		);
	}

	/**
	 * A long list has pages, and says when it does not keep every file.
	 *
	 * @return void
	 */
	public function test_pages_of_a_list(): void {
		$this->keep( array_map( static fn ( int $number ): array => array( 'path' => sprintf( '%03d.sql', $number ) ), range( 1, 101 ) ) );
		$page = $this->page();
		$this->assertStringContainsString( '<strong>100.sql</strong>', $page );
		$this->assertStringNotContainsString( '<strong>101.sql</strong>', $page );
		$this->assertStringContainsString( '<p>Page 1 of 2. <a href="' . self::ADDRESS . '&amp;view=public&amp;paged=2">Next page</a></p>', $page );
		$this->assertStringNotContainsString( 'This list keeps', $page );

		foreach ( array( '2', '9' ) as $paged ) {
			$page = $this->page( array( 'paged' => $paged ) );
			$this->assertStringContainsString( '<strong>101.sql</strong>', $page );
			$this->assertStringNotContainsString( '<strong>100.sql</strong>', $page );
		}

		$this->assertStringContainsString( '<strong>001.sql</strong>', $this->page( array( 'paged' => '0' ) ) );

		$this->keep( array( array() ), array( 'counts' => array( 'public' => 1499 ) ) );
		$this->assertStringContainsString( '<p>This list keeps 1 of the 1,500 files found. After you have dealt with these, check again for the others.</p><form', $this->page() );
	}

	/**
	 * Names that someone else chose, and translations, print as text.
	 *
	 * @return void
	 */
	public function test_hostile_names(): void {
		$this->keep( array( array( 'path' => '<img src=x onerror=alert(1)>.sql' ), array( 'path' => "turned\u{202E}gpj.sql" ) ) );
		$page = $this->page();
		$this->assertStringNotContainsString( '<img', $page );
		$this->assertStringContainsString( '<strong>&lt;img src=x onerror=alert(1)&gt;.sql</strong>', $page );
		$this->assertStringContainsString( 'href="https://site.example/wp/%3Cimg%20src%3Dx%20onerror%3Dalert%281%29%3E.sql"', $page );
		$this->assertStringContainsString( '<strong>turned\xE2\x80\xAEgpj.sql</strong>', $page );

		$texts = array( 'Public', 'A copy of a database', 'Check again from the start', 'Folders that are checked: %s', '(opens in a new tab)', 'Exposed Files', 'Select the file %s' );

		$GLOBALS['es_optimizer_test']['translations'] = array_fill_keys( $texts, '<u>"x"</u>' );
		$this->keep( array( array() ) );
		$_GET = array();
		$page = $this->capture( 'es_optimizer_exposed_render_tab' );
		$this->assertStringNotContainsString( '<u>', $page );
		$this->assertGreaterThanOrEqual( count( $texts ), substr_count( $page, '&lt;u&gt;' ) );
	}

	/**
	 * The page checks the nonce again before it shows a selection, and only when a form was posted.
	 *
	 * @return void
	 */
	public function test_the_selection_needs_the_nonce(): void {
		$this->keep( array( array() ) );
		$file_id = es_optimizer_uploads_id( self::path( 'a.sql' ) );
		$nothing = array( 'files' => array(), 'refused' => false );

		$GLOBALS['es_optimizer_test']['nonce_ok']      = false;
		$GLOBALS['es_optimizer_test']['nonce_checked'] = array();
		$_POST                                         = array( 'file_ids' => array( $file_id ) );
		$this->assertSame( $nothing, es_optimizer_exposed_read_selection() );
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['nonce_checked'] );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'es_optimizer_exposed_action' => 'delete', 'file_ids' => array( $file_id ) );
		$this->assertSame( 'The link you followed has expired.', $this->die_message( es_optimizer_exposed_read_selection( ... ) ) );
		$this->assertSame( array( 'es_optimizer_exposed' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );

		$GLOBALS['es_optimizer_test']['nonce_ok'] = true;
		$this->assertSame( array( array( $file_id ), false ), array( array_keys( es_optimizer_exposed_read_selection()['files'] ), es_optimizer_exposed_read_selection()['refused'] ) );

		// Another action of the same form selects nothing.
		$_POST['es_optimizer_exposed_action'] = 'scan';
		$this->assertSame( $nothing, es_optimizer_exposed_read_selection() );
	}

	/**
	 * Site Health shows the result of a finished check without naming a file, and has nothing to show without one.
	 *
	 * @return void
	 */
	public function test_site_health(): void {
		$tests = static fn (): array => array_keys( es_optimizer_add_site_health_test( array( 'direct' => array() ) )['direct'] );
		$this->assertSame( array( 'es_optimizer_software' ), $tests() );
		$this->keep( array(), array( 'pending' => array( array( 'x', '' ) ) ) );
		$this->assertSame( array( 'es_optimizer_software' ), $tests(), 'A check that has not finished says nothing.' );

		$this->keep( array( array( 'group' => 'closed' ) ) );
		$this->assertSame( array( 'es_optimizer_software', 'es_optimizer_exposed_files' ), $tests() );
		$test = es_optimizer_add_site_health_test( array( 'direct' => array() ) )['direct']['es_optimizer_exposed_files'];
		$this->assertSame( 'Exposed files', $test['label'] );
		$this->assertSame(
			array(
				'label'       => 'No private file is known to be public',
				'status'      => 'good',
				'badge'       => array( 'label' => 'Security', 'color' => 'blue' ),
				'description' => '<p>Site Optimizer last looked for private files in the folders of this site on 2023-11-14 22:13. Public: 0. Could not be tested: 0. Not public: 1.</p>',
				'actions'     => '<p><a href="' . self::ADDRESS . '">See the files, or check them again</a></p>',
				'test'        => 'es_optimizer_exposed_files',
			),
			$test['test']()
		);

		$this->keep( array( array(), array( 'path' => 'b.sql', 'group' => 'untested' ) ), array( 'counts' => array( 'closed' => 1234 ) ) );
		$result = es_optimizer_exposed_test_files();
		$this->assertSame( array( 'Visitors can download private files of this site', 'critical' ), array( $result['label'], $result['status'] ) );
		$this->assertStringContainsString( 'Public: 1. Could not be tested: 1. Not public: 1,234.', $result['description'] );
		$this->assertStringNotContainsString( '.sql', implode( '', array( $result['label'], $result['description'], $result['actions'] ) ) );

		$this->keep( array( array( 'group' => 'untested' ) ) );
		$result = es_optimizer_exposed_test_files();
		$this->assertSame( array( 'Some private files could not be tested', 'recommended' ), array( $result['label'], $result['status'] ) );
		$this->assertStringContainsString( 'Public: 0. Could not be tested: 1. Not public: 0.', $result['description'] );
		$this->assertArrayNotHasKey( 'requests', $GLOBALS['es_optimizer_test'], 'Site Health checks nothing itself.' );
	}
}
