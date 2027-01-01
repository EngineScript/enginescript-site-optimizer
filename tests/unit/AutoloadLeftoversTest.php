<?php
/**
 * Tests for the options that removed plugins left behind: which ones can be deleted, the SQL file, the
 * deletion and its undo, and the confirmation. The queries run on an SQLite database in memory.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/autoload-leftovers.php.
 */
final class AutoloadLeftoversTest extends EsOptimizerTestCase {

	/**
	 * Database.
	 *
	 * @var Es_Optimizer_Test_Sqlite
	 */
	private $database;

	/**
	 * Folder with a must-use plugins fixture, or an empty string.
	 *
	 * @var string
	 */
	private $folder = '';

	/**
	 * Start with an empty database.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database  = new Es_Optimizer_Test_Sqlite();
		$GLOBALS['wpdb'] = $this->database;
	}

	/**
	 * Remove the database, the stored options, request data, and the fixture.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( array_keys( $GLOBALS['es_optimizer_test_options'] ?? array() ) as $name ) {
			unset( $GLOBALS['es_optimizer_test_options'][ $name ] );
		}

		unset( $GLOBALS['wpdb'], $_SERVER['REQUEST_METHOD'] );
		$_POST = array();
		$_GET  = array();

		if ( '' !== $this->folder ) {
			unlink( $this->folder . '/loader.php' ); /* nosemgrep: php.lang.security.unlink-use.unlink-use */
			rmdir( $this->folder . '/loader' );
			rmdir( $this->folder );
		}

		parent::tearDown();
	}

	/**
	 * Keep the result of a code search that found the names nowhere.
	 *
	 * @param array<int, string> $names   Names.
	 * @param array<int, string> $checked Names that code checks against the autoloaded options.
	 * @return void
	 */
	private function not_in_code( array $names, array $checked = array() ): void {
		$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_AUTOLOAD_CODE_TRANSIENT ] = array(
			'signature' => es_optimizer_autoload_sources_signature( es_optimizer_autoload_get_sources() ),
			'results'   => array_fill_keys( $names, array( 'found' => array(), 'searched' => true ) ),
			'checked'   => $checked,
		);
	}

	/**
	 * Store the log of switched-off options.
	 *
	 * @param array<array-key, array<string, mixed>> $log Log.
	 * @return void
	 */
	private function store_log( array $log ): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_AUTOLOAD_LOG_OPTION ] = $log;
	}

	/**
	 * Post the form.
	 *
	 * @param string                $action Action.
	 * @param array<int, mixed>     $names  Option names.
	 * @param array<string, string> $more   Other fields.
	 * @return void
	 */
	private function post( string $action, array $names, array $more = array() ): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'es_optimizer_autoload_action' => $action,
			'option_names'                 => $names,
		) + $more;
	}

	/**
	 * Write the whole SQL file.
	 *
	 * @param array<int, string> $names Option names.
	 * @return array{file: string, digests: array<array-key, string>|null} File and digests.
	 */
	private function export( array $names ): array {
		$parts = es_optimizer_autoload_export_sql( $this->database, $names );
		$file  = '';

		foreach ( $parts as $part ) {
			$file .= $part;
		}

		return array( 'file' => $file, 'digests' => $parts->getReturn() );
	}

	/**
	 * Download the options, as the first step does.
	 *
	 * @param array<int, string> $names Option names.
	 * @return string SQL file.
	 */
	private function download( array $names ): string {
		$export = $this->export( $names );
		es_optimizer_leftovers_save_record( ES_SITE_OPTIMIZER_AUTOLOAD_EXPORT_TRANSIENT, 'options', $export['digests'] );

		return $export['file'];
	}

	/**
	 * Parse the query arguments of an address.
	 *
	 * @param string|null $url Address.
	 * @return array<string, string> Arguments.
	 */
	private function query_of( ?string $url ): array {
		parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $args );

		return $args;
	}

	/**
	 * Only an option that no code has, that no recorded page read, that is no setting, and that has no known owner was left behind.
	 *
	 * @return void
	 */
	public function test_which_options_were_left_behind(): void {
		$sources = array( array( 'type' => 'plugin', 'slug' => 'shop', 'name' => 'Shop', 'active' => false, 'keys' => array( 'shop' ), 'path' => '/srv/shop' ) );
		$unfound = array( 'found' => array(), 'searched' => true );
		$check   = static fn ( string $name, ?array $code ): bool => es_optimizer_autoload_is_leftover( $name, $sources, $code );
		$this->not_in_code( array(), array( 'checked_option' ) );
		$GLOBALS['es_optimizer_test']['registered_settings'] = array( 'registered_option' => array() );
		update_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION, array( 'pages' => 2, 'options' => array( 'read_option' => array( 'pages' => 1, 'reader' => 'core' ) ) ), false );

		$this->assertTrue( $check( 'gone_option', $unfound ) );
		$this->assertTrue( $check( '12345', $unfound ) );
		$this->assertFalse( $check( 'gone_option', null ) );
		$this->assertFalse( $check( 'gone_option', array( 'found' => array(), 'searched' => false ) ) );
		$this->assertFalse( $check( 'gone_option', array( 'found' => array( 'plugin:gone' ), 'searched' => true ) ) );

		foreach ( array( 'es_optimizer_future', 'es_optimizer_options', 'siteurl', 'widget_text', '_transient_x', '_site_transient_x', 'shop_settings', 'checked_option', 'registered_option', 'read_option' ) as $name ) {
			$this->assertFalse( $check( $name, $unfound ), $name );
		}
	}

	/**
	 * The list holds options that load on every page or that the plugin switched off, largest first, with exactly the searched name.
	 *
	 * @return void
	 */
	public function test_which_options_are_listed(): void {
		$this->database->add_test_option( 'small', 'x' );
		$this->database->add_test_option( 'large_b', 'xxx', 'yes' );
		$this->database->add_test_option( 'large_a', 'xxx', 'auto' );
		$this->database->add_test_option( 'switched_off', 'xx', 'off' );
		$this->database->add_test_option( 'never_loaded', 'xxxx', 'off' );
		$this->database->add_test_option( 'Other_Case', 'xxxx' );
		$this->store_log( array( 'switched_off' => array( 'previous' => 'on', 'time' => 1 ), 'deleted' => array( 'previous' => 'on', 'time' => 1 ) ) );
		$this->not_in_code( array( 'small', 'large_a', 'large_b', 'switched_off', 'never_loaded', 'other_case', 'deleted' ) );

		$this->assertSame(
			array(
				array( 'name' => 'large_a', 'autoload' => 'auto', 'bytes' => 3 ),
				array( 'name' => 'large_b', 'autoload' => 'yes', 'bytes' => 3 ),
				array( 'name' => 'switched_off', 'autoload' => 'off', 'bytes' => 2 ),
				array( 'name' => 'small', 'autoload' => 'on', 'bytes' => 1 ),
			),
			es_optimizer_autoload_get_leftovers( es_optimizer_autoload_get_sources() )
		);

		$this->database->failing = array( 'SELECT' );
		$this->assertSame( array(), es_optimizer_autoload_get_leftovers( es_optimizer_autoload_get_sources() ) );
	}

	/**
	 * The search looks for every option that needs a guess, largest first, then for the switched-off ones.
	 *
	 * @return void
	 */
	public function test_names_to_search_for(): void {
		$this->database->add_test_option( 'small', 'x' );
		$this->database->add_test_option( 'large', 'xxx', 'yes' );
		$this->database->add_test_option( 'same_b', 'xx' );
		$this->database->add_test_option( 'same_a', 'xx' );
		$this->database->add_test_option( 'siteurl', 'xxxxxxx' );
		$this->database->add_test_option( '_transient_x', 'xxxxxxx' );
		$this->database->add_test_option( 'never_loaded', 'xxxx', 'off' );
		$this->store_log( array( 'switched_off' => array( 'previous' => 'on', 'time' => 1 ), 'large' => array( 'previous' => 'on', 'time' => 1 ), 123 => array( 'previous' => 'on', 'time' => 1 ) ) );

		$this->assertSame( array( 'large', 'same_a', 'same_b', 'small', 'switched_off', '123' ), es_optimizer_autoload_get_names_to_search() );

		unset( $GLOBALS['wpdb'] );
		$this->assertSame( array(), es_optimizer_autoload_get_names_to_search() );
	}

	/**
	 * The file puts deleted options back as they were, and leaves alone one that exists again.
	 *
	 * @return void
	 */
	public function test_file_restores_every_option(): void {
		$this->database->add_test_option( 'gone_option', "it's 100%;\n-- a:0:{}", 'auto' );
		$this->database->add_test_option( 'empty_option', '', 'off' );
		$before = $this->database->option_lines();
		$export = $this->export( array( 'gone_option', 'empty_option' ) );

		$this->assertStringStartsWith( "-- EngineScript Site Optimizer: options\n", $export['file'] );
		$this->assertStringContainsString( '-- An option that exists again by then is left as it is.', $export['file'] );
		$this->assertStringEndsWith( "\n-- Complete: 2 values.\n", $export['file'] );
		$this->assertSame( array( 'gone_option' => hash( 'sha256', "it's 100%;\n-- a:0:{}" ), 'empty_option' => hash( 'sha256', '' ) ), $export['digests'] );

		$copy = new Es_Optimizer_Test_Sqlite();
		$copy->import( $export['file'] );
		$this->assertSame( $before, $copy->option_lines() );

		$this->database->query( "UPDATE wp_options SET option_value = 'new' WHERE option_name = 'gone_option'" );
		$this->database->import( $export['file'] );
		$this->assertSame( array( 'empty_option||off', 'gone_option|new|auto' ), $this->database->option_lines() );
	}

	/**
	 * A file with an option that cannot be read, or that has another case, is not complete.
	 *
	 * @return void
	 */
	public function test_file_that_is_not_complete(): void {
		$this->database->add_test_option( 'gone_option', 'x' );

		foreach ( array( 'missing_option', 'GONE_option' ) as $name ) {
			$export = $this->export( array( 'gone_option', $name ) );
			$this->assertNull( $export['digests'] );
			$this->assertStringEndsWith( "\n-- Not complete: an option could not be read.\n", $export['file'] );
			$this->assertStringNotContainsString( '-- Complete', $export['file'] );
		}
	}

	/**
	 * Downloaded options are deleted and leave the list of switched-off options.
	 *
	 * @return void
	 */
	public function test_downloaded_options_are_deleted(): void {
		$this->database->add_test_option( 'gone_option', 'one' );
		$this->database->add_test_option( 'logged_option', 'two', 'off' );
		$this->database->add_test_option( '12345', 'three' );
		$this->database->add_test_option( 'kept_option', 'four' );
		$logged = array( 'previous' => 'auto', 'time' => 5, 'keep' => true, 'again' => 2 );
		$other  = array( 'previous' => 'on', 'time' => 6 );
		$this->store_log( array( 'logged_option' => $logged, 'other_option' => $other ) );
		$this->not_in_code( array( 'gone_option', 'logged_option', '12345', 'kept_option' ) );
		$this->download( array( 'gone_option', 'logged_option', '12345' ) );

		$result = es_optimizer_autoload_delete_leftovers( array( 'gone_option', 'logged_option', '12345' ) );

		$this->assertSame( array( 'gone_option', 'logged_option', '12345' ), $result['changed'] );
		$this->assertSame( array(), $result['skipped'] );
		$this->assertSame( array( 'logged_option' => $logged ), $result['log'] );
		$this->assertSame( array( array( 'autoload_delete', 3, array( 'gone_option', 'logged_option', '12345' ), '' ) ), self::history() );
		$this->assertSame( array( 'option_name' => 'logged_option', 'option_value' => 'two', 'autoload' => 'off' ), $result['rows'][1] );
		$this->assertSame( array( 'kept_option|four|on' ), $this->database->option_lines() );
		$this->assertSame( array( 'other_option' => $other ), es_optimizer_autoload_get_log() );
	}

	/**
	 * Nothing is deleted that code has, that was not downloaded, that has changed since, or that the database refuses.
	 *
	 * @return void
	 */
	public function test_other_options_are_not_deleted(): void {
		foreach ( array( 'changed_option', 'unsaved_option', 'refused_option', 'used_option', 'never_loaded' ) as $name ) {
			$this->database->add_test_option( $name, 'one', 'never_loaded' === $name ? 'off' : 'on' );
		}
		$this->not_in_code( array( 'changed_option', 'unsaved_option', 'refused_option', 'never_loaded' ) );
		$this->download( array( 'changed_option', 'refused_option', 'used_option', 'never_loaded' ) );
		$this->database->query( "UPDATE wp_options SET option_value = 'two' WHERE option_name = 'changed_option'" );
		$GLOBALS['es_optimizer_test']['refuse_delete'] = array( 'refused_option' );
		$log = array( 'changed_option' => array( 'previous' => 'on', 'time' => 1 ) );
		$this->store_log( $log );
		$before = $this->database->option_lines();

		$this->assertSame(
			array( 'changed' => array(), 'skipped' => array( 'invalid' => 1, 'changed_since' => 1, 'not_saved' => 1, 'failed' => 1, 'not_leftover' => 2 ), 'rows' => array(), 'log' => array() ),
			es_optimizer_autoload_delete_leftovers( array( 'changed_option', 'unsaved_option', 'refused_option', 'used_option', 'never_loaded', '' ) )
		);
		$this->assertSame( $before, $this->database->option_lines() );
		$this->assertSame( $log, es_optimizer_autoload_get_log() );

		$this->assertSame( 'failed', es_optimizer_autoload_delete_option( 'missing_option', '' ) );
		unset( $GLOBALS['wpdb'] );
		$this->assertSame( 'failed', es_optimizer_autoload_delete_option( 'changed_option', '' ) );
	}

	/**
	 * When a page fails after the deletion, the rows and their log entries come back as they were.
	 *
	 * @return void
	 */
	public function test_deletion_is_undone_when_a_page_fails(): void {
		$this->database->add_test_option( 'gone_option', "it's 100%", 'auto' );
		$this->database->add_test_option( 'logged_option', '', 'off' );
		$this->database->add_test_option( 'second_logged', 'x', 'off' );
		$log = array(
			'logged_option' => array( 'previous' => 'auto', 'time' => 5, 'keep' => true, 'again' => 2 ),
			'second_logged' => array( 'previous' => 'on', 'time' => 6 ),
		);
		$this->store_log( $log );
		$this->not_in_code( array( 'gone_option', 'logged_option', 'second_logged' ) );
		$this->download( array( 'gone_option', 'logged_option', 'second_logged' ) );
		$before                               = $this->database->option_lines();
		$GLOBALS['es_optimizer_test']['http'] = static fn (): int => 500;
		$this->post( 'delete_confirmed', array( 'gone_option', 'logged_option', 'second_logged' ), array( 'confirm_saved' => '1' ) );

		$args = $this->query_of( es_optimizer_autoload_process_request() );

		$this->assertSame( array( 'page' => 'es-optimizer-settings', 'tab' => 'autoload', 'view' => 'leftover', 'es_action' => 'delete', 'es_changed' => '3', 'es_check' => 'failed', 'es_undone' => '3' ), $args );
		$this->assertSame( $before, $this->database->option_lines() );
		$this->assertSame( $log, es_optimizer_autoload_get_log() );
		$this->assertSame( array( 'options:gone_option', 'options:logged_option', 'options:second_logged', 'options:alloptions', 'options:notoptions', 'options:es_optimizer_history' ), array_slice( $GLOBALS['es_optimizer_test']['cache_deleted'], -6 ) );
		$names = array( 'gone_option', 'logged_option', 'second_logged' );
		$this->assertSame( array( array( 'autoload_delete', 3, $names, '' ), array( 'autoload_undelete', 3, $names, '' ) ), self::history() );

		$_GET = $args;
		$this->assertSame(
			array( 'lines' => array( 'After the deletion, the home page or the dashboard answered with a server error, so the deletion was undone: 3 options are back.' ), 'type' => 'error' ),
			es_optimizer_autoload_get_result_lines( (array) es_optimizer_autoload_read_result() )
		);
	}

	/**
	 * Undoing counts only the rows that came back, and changes no log when none had an entry.
	 *
	 * @return void
	 */
	public function test_undo_counts_what_came_back(): void {
		$row = static fn ( string $name ): array => array( 'option_name' => $name, 'option_value' => 'x', 'autoload' => 'on' );
		$this->database->failing = array( 'refused_option' );

		$this->assertSame( 1, es_optimizer_autoload_undelete( array( $row( 'refused_option' ), $row( 'gone_option' ) ), array() ) );
		$this->assertSame( array( 'gone_option|x|on' ), $this->database->option_lines() );
		$this->assertArrayNotHasKey( ES_SITE_OPTIMIZER_AUTOLOAD_LOG_OPTION, $GLOBALS['es_optimizer_test']['option_autoload'] ?? array() );

		unset( $GLOBALS['wpdb'] );
		$this->assertSame( 0, es_optimizer_autoload_undelete( array( $row( 'other_option' ) ), array() ) );
		$this->assertSame( array( array( 'autoload_undelete', 1, array( 'gone_option' ), '' ) ), self::history(), 'Only what is back.' );
	}

	/**
	 * A deletion after which the site loads stays, and is reported; when nothing was deleted, no page is requested.
	 *
	 * @return void
	 */
	public function test_confirmed_deletion(): void {
		$this->database->add_test_option( 'gone_option', 'one' );
		$this->database->add_test_option( 'changed_option', 'one' );
		$this->not_in_code( array( 'gone_option', 'changed_option' ) );
		$this->download( array( 'gone_option', 'changed_option' ) );
		$this->database->query( "UPDATE wp_options SET option_value = 'two' WHERE option_name = 'changed_option'" );

		$this->post( 'delete_confirmed', array( 'changed_option' ), array( 'confirm_saved' => '1' ) );
		$args = $this->query_of( es_optimizer_autoload_process_request() );
		$this->assertSame( array( '0', 'none', '0', '1' ), array( $args['es_changed'], $args['es_check'], $args['es_undone'], $args['es_skipped_changed_since'] ) );
		$this->assertArrayNotHasKey( 'requests', $GLOBALS['es_optimizer_test'] );

		$this->post( 'delete_confirmed', array( 'gone_option' ), array( 'confirm_saved' => '1' ) );
		$args = $this->query_of( es_optimizer_autoload_process_request() );
		$this->assertSame( array( '1', 'ok', '0' ), array( $args['es_changed'], $args['es_check'], $args['es_undone'] ) );
		$this->assertSame( array( 'changed_option|two|on' ), $this->database->option_lines() );

		$_GET = $args;
		$this->assertSame( array( '1 option was deleted.', 'The home page and the dashboard still load.' ), es_optimizer_autoload_get_result_lines( (array) es_optimizer_autoload_read_result() )['lines'] );
	}

	/**
	 * The delete button deletes nothing: it leads to the confirmation, or says why no option can be deleted.
	 *
	 * @return void
	 */
	public function test_delete_button_asks_first(): void {
		$this->database->add_test_option( 'gone_option', 'one' );
		$this->database->add_test_option( 'siteurl', 'https://site.example' );
		$this->not_in_code( array( 'gone_option', 'siteurl' ) );
		$this->post( 'delete', array( 'gone_option', 'siteurl' ) );
		$this->assertNull( es_optimizer_autoload_process_request() );
		$this->assertCount( 2, $this->database->option_lines() );
		$this->assertSame( array( 'rows' => array( array( 'name' => 'gone_option', 'autoload' => 'on', 'bytes' => 3 ) ), 'refused' => false ), es_optimizer_autoload_read_selection() );

		foreach ( array( 'delete', 'delete_export', 'delete_confirmed' ) as $action ) {
			$this->post( $action, array( 'siteurl', 'missing_option', 7 ), array( 'confirm_saved' => '1' ) );
			$this->assertSame(
				array( 'page' => 'es-optimizer-settings', 'tab' => 'autoload', 'view' => 'leftover', 'es_action' => 'delete', 'es_changed' => '0', 'es_skipped_invalid' => '1', 'es_skipped_not_leftover' => '2' ),
				$this->query_of( es_optimizer_autoload_process_request() ),
				$action
			);
		}
	}

	/**
	 * Without the box, or without a download of every option, the page asks again and nothing is deleted.
	 *
	 * @return void
	 */
	public function test_deletion_needs_the_download_and_the_box(): void {
		$this->database->add_test_option( 'gone_option', 'one' );
		$this->database->add_test_option( 'other_option', 'two' );
		$this->not_in_code( array( 'gone_option', 'other_option' ) );

		$this->post( 'delete_confirmed', array( 'gone_option' ), array( 'confirm_saved' => '1' ) );
		$this->assertNull( es_optimizer_autoload_process_request(), 'Not downloaded.' );
		$this->assertTrue( es_optimizer_autoload_read_selection()['refused'] );

		$this->download( array( 'gone_option' ) );
		$this->post( 'delete_confirmed', array( 'gone_option' ) );
		$this->assertNull( es_optimizer_autoload_process_request(), 'The box is not ticked.' );
		$this->post( 'delete_confirmed', array( 'gone_option' ), array( 'confirm_saved' => 'yes' ) );
		$this->assertNull( es_optimizer_autoload_process_request(), 'Only "1" is the box.' );
		$this->post( 'delete_confirmed', array( 'gone_option', 'other_option' ), array( 'confirm_saved' => '1' ) );
		$this->assertNull( es_optimizer_autoload_process_request(), 'One option was not downloaded.' );
		$this->assertCount( 2, $this->database->option_lines() );
	}

	/**
	 * The page is a confirmation only after its own form, with a valid nonce.
	 *
	 * @return void
	 */
	public function test_selection_is_read_from_the_form_only(): void {
		$none = array( 'rows' => array(), 'refused' => false );
		$this->database->add_test_option( 'gone_option', 'one' );
		$this->not_in_code( array( 'gone_option' ) );

		$this->assertSame( $none, es_optimizer_autoload_read_selection() );
		$this->assertArrayNotHasKey( 'nonce_checked', $GLOBALS['es_optimizer_test'], 'Opening the page needs no nonce.' );
		$this->post( 'switch_off', array( 'gone_option' ) );
		$this->assertSame( $none, es_optimizer_autoload_read_selection() );

		$this->post( 'delete', array( 'gone_option' ) );
		$GLOBALS['es_optimizer_test']['nonce_ok'] = false;
		$this->expectException( Es_Optimizer_Test_Die::class );
		es_optimizer_autoload_read_selection();
	}

	/**
	 * The confirmation takes the place of the lists, and shows each option with the start of its value.
	 *
	 * @return void
	 */
	public function test_confirmation_page(): void {
		$this->database->add_test_option( 'gone_option', '<b>' . str_repeat( 'é', 150 ) );
		$this->not_in_code( array( 'gone_option' ) );
		$this->post( 'delete', array( 'gone_option' ) );
		$_GET = array( 'page' => 'es-optimizer-settings', 'tab' => 'autoload', 'view' => 'leftover' );
		$page = $this->capture( 'es_optimizer_settings_page' );

		$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">Delete 1 option?</h2>', $page );
		$this->assertStringContainsString( '<td class="column-newest" data-colname="Value">&lt;b&gt;' . str_repeat( 'é', 97 ) . '</td>', $page );
		$this->assertStringContainsString( '<td class="column-usage" data-colname="Read on">Not recorded</td>', $page );
		$this->assert_cells_name_their_columns( $page );
		$this->assertStringContainsString( 'name="es_optimizer_autoload_action" value="delete_export"', $page );
		$this->assertStringContainsString( 'name="option_names[]" value="gone_option"', $page );
		$this->assertMatchesRegularExpression( '/<a href="[^"]*tab=autoload&amp;view=leftover" class="button">Cancel</', $page );
		$this->assertStringNotContainsString( 'You downloaded these values', $page );
		$this->assertStringNotContainsString( 'Autoloaded option lists', $page, 'The lists are not shown.' );

		update_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION, array( 'pages' => 2, 'options' => array() ), false );
		$this->download( array( 'gone_option' ) );
		$this->post( 'delete_confirmed', array( 'gone_option' ) );
		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'data-colname="Read on">No recorded page</td>', $page );
		$this->assertStringContainsString( 'You downloaded these values on ', $page );
		$this->assertStringContainsString( 'Nothing was deleted. Download the values first', $page );
	}

	/**
	 * The "Left behind" list shows the options with a delete button, and searches for the next ones without leaving the list.
	 *
	 * @return void
	 */
	public function test_left_behind_list(): void {
		$this->database->add_test_option( 'gone_option', 'one' );
		$this->database->add_test_option( 'open_option', 'two' );
		$this->database->add_test_option( 'siteurl', 'https://site.example' );
		$this->not_in_code( array( 'gone_option' ) );
		$_GET = array( 'page' => 'es-optimizer-settings', 'tab' => 'autoload', 'view' => 'leftover' );
		$page = $this->capture( 'es_optimizer_settings_page' );

		$this->assertStringContainsString( 'class="current" aria-current="page">Left behind (1)</a></li>' . "\n" . '</ul>', $page );
		$this->assertSame( 1, substr_count( $page, 'name="option_names[]"' ) );
		$this->assertStringContainsString( 'name="es_optimizer_autoload_action" value="delete"', $page );
		$this->assert_button_above_and_below( 'value="Delete the selected options"', $page );
		$this->assertStringContainsString( 'for the next 1 name"', $page );
		$this->assertStringContainsString( 'Page 1 of 1 (1 options).', $page );
		$this->assertMatchesRegularExpression( '/<a href="[^"]*tab=autoload&amp;view=leftover" class="current"/', $page );
		$this->assertMatchesRegularExpression( '/<form method="post" action="[^"]*tab=autoload&amp;view=leftover"/', $page );
		$this->assertMatchesRegularExpression( '/<form method="get"[^>]*><input type="hidden" name="page" value="es-optimizer-settings"/', $page );

		$_GET['es_find'] = 'nonce-es_optimizer_autoload_find';
		$page            = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'were searched for these names.', $page );
		$this->assertStringContainsString( 'aria-current="page">Left behind (2)</a>', $page );
		$this->assertStringContainsString( 'Every name has been searched for.', $page );
		unset( $_GET['es_find'] );

		$this->database->query( 'DELETE FROM wp_options' );
		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'No option is known to be left behind.', $page );
		$this->assertStringContainsString( 'Page 1 of 1 (0 options).', $page );
		$this->assertStringNotContainsString( 'Delete the selected options', $page, 'An empty list has no button.' );
		$this->assertSame( array( 'secondary' ), array_values( array_unique( $GLOBALS['es_optimizer_test']['buttons']['Delete the selected options'] ) ), 'It only leads to the confirmation.' );
	}

	/**
	 * A long list is paged, with links that stay in it.
	 *
	 * @return void
	 */
	public function test_left_behind_pages(): void {
		$names = array_map( static fn ( int $number ): string => sprintf( 'gone_%03d', $number ), range( 1, ES_SITE_OPTIMIZER_AUTOLOAD_PER_PAGE + 1 ) );
		array_map( fn ( string $name ) => $this->database->add_test_option( $name, 'x' ), $names );
		$this->not_in_code( $names );

		$_GET  = array( 'page' => 'es-optimizer-settings', 'tab' => 'autoload', 'view' => 'leftover' );
		$first = $this->capture( 'es_optimizer_settings_page' );
		$this->assertSame( ES_SITE_OPTIMIZER_AUTOLOAD_PER_PAGE, substr_count( $first, 'name="option_names[]"' ) );
		$this->assertMatchesRegularExpression( '/view=leftover&amp;paged=2">Next page/', $first );

		$_GET['paged'] = '9';
		$last          = $this->capture( 'es_optimizer_settings_page' );
		$this->assertSame( 1, substr_count( $last, 'name="option_names[]"' ) );
		$this->assertStringContainsString( 'value="' . end( $names ) . '"', $last );
		$this->assertMatchesRegularExpression( '/view=leftover&amp;paged=1">Previous page/', $last );
	}

	/**
	 * One request searches for at most 100 names, the largest options first; the rest wait for the next one.
	 *
	 * @return void
	 */
	public function test_one_search_takes_the_next_names(): void {
		foreach ( range( 1, ES_SITE_OPTIMIZER_AUTOLOAD_MAX_CHANGES + 1 ) as $number ) {
			$this->database->add_test_option( sprintf( 'open_%03d', $number ), str_repeat( 'x', $number ) );
		}

		$_GET = array( 'page' => 'es-optimizer-settings', 'tab' => 'autoload', 'view' => 'leftover', 'es_find' => 'nonce-es_optimizer_autoload_find' );
		$this->assertStringContainsString( 'for the next 1 name"', $this->capture( 'es_optimizer_settings_page' ) );

		$results = es_optimizer_autoload_get_code_results( es_optimizer_autoload_get_sources() );
		$this->assertCount( ES_SITE_OPTIMIZER_AUTOLOAD_MAX_CHANGES, $results );
		$this->assertArrayNotHasKey( 'open_001', $results );
	}

	/**
	 * The list of options that load on every page keeps its search from page to page, and no empty argument.
	 *
	 * @return void
	 */
	public function test_loaded_list_pages(): void {
		foreach ( range( 1, ES_SITE_OPTIMIZER_AUTOLOAD_PER_PAGE + 1 ) as $number ) {
			$this->database->add_test_option( sprintf( 'open_%03d', $number ), 'x' );
		}

		$tab = 'https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=autoload';

		$_GET = array( 'page' => 'es-optimizer-settings', 'tab' => 'autoload' );
		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( '<form method="post" action="' . $tab . '"', $page );
		$this->assertStringContainsString( '<a href="' . $tab . '&amp;paged=2">Next page</a>', $page );

		$_GET['s'] = 'open';
		$page      = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( '<form method="post" action="' . $tab . '&amp;s=open"', $page );
		$this->assertStringContainsString( '<a href="' . $tab . '&amp;s=open&amp;paged=2">Next page</a>', $page );

		$_GET['s'] = 'none';
		$this->assertStringContainsString( 'Page 1 of 1 (0 options).', $this->capture( 'es_optimizer_settings_page' ) );
	}

	/**
	 * Folders beside the must-use plugins and drop-ins are searched as well: WordPress runs their code but lists them nowhere.
	 *
	 * @return void
	 */
	public function test_code_that_wordpress_does_not_list(): void {
		$this->folder = sys_get_temp_dir() . '/es-optimizer-mu-' . getmypid();
		mkdir( $this->folder . '/loader', 0777, true );
		file_put_contents( $this->folder . '/loader.php', '<?php' );
		$GLOBALS['es_optimizer_test']['dropins'] = array( 'object-cache.php' => array( 'Name' => 'Redis Object Cache' ) );

		$sources = es_optimizer_autoload_get_unlisted_sources( $this->folder );
		$this->assertSame( array( $this->folder . '/loader', WP_CONTENT_DIR . '/object-cache.php' ), array_column( $sources, 'path' ) );
		$this->assertSame( array( true, true ), array_column( $sources, 'active' ) );
		$this->assertSame( array( 'loader', 'Redis Object Cache' ), array_column( $sources, 'name' ) );

		$this->assertSame( array( WP_CONTENT_DIR . '/object-cache.php' ), array_column( es_optimizer_autoload_get_unlisted_sources( $this->folder . '/none' ), 'path' ) );
		$this->assertContains( WP_CONTENT_DIR . '/object-cache.php', array_column( es_optimizer_autoload_get_sources(), 'path' ) );
	}
}
