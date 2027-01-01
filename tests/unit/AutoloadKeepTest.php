<?php
/**
 * Tests for keeping options off: the choice, the hourly check, and its schedule.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/autoload-keep.php.
 */
final class AutoloadKeepTest extends EsOptimizerTestCase {

	/**
	 * Database.
	 *
	 * @var Es_Optimizer_Test_Sqlite
	 */
	private $database;

	/**
	 * Start with an empty database, and the mark for kept options autoloaded while it is stored.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database                                  = new Es_Optimizer_Test_Sqlite();
		$GLOBALS['wpdb']                                 = $this->database;
		$GLOBALS['es_optimizer_test']['alloptions_from'] = array( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_OPTION );
	}

	/**
	 * Remove the database, the stored options, and request data.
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
		parent::tearDown();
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
	 * A log entry.
	 *
	 * @param int|null $again Times switched off again, or null for an option that is not kept off.
	 * @return array<string, mixed> Entry.
	 */
	private function entry( ?int $again = null ): array {
		return array( 'previous' => 'auto', 'time' => 5 ) + ( null === $again ? array() : array( 'keep' => true, 'again' => $again ) );
	}

	/**
	 * The hourly check hooks in only while an option is kept off.
	 *
	 * @return void
	 */
	public function test_start_up_costs_nothing_without_a_kept_option(): void {
		es_optimizer_autoload_init_keep();
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['hooks'] );

		update_option( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_OPTION, '1', true );
		es_optimizer_init_plugin();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'es_optimizer_autoload_keep_off', 'es_optimizer_autoload_run_keep' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'init', 'es_optimizer_autoload_schedule_keep' ) );
		$this->assertSame( array(), $this->database->queries );
	}

	/**
	 * The event is scheduled once, an hour ahead, and stops with the plugin.
	 *
	 * @return void
	 */
	public function test_schedule(): void {
		es_optimizer_autoload_schedule_keep();
		es_optimizer_autoload_schedule_keep();

		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['scheduled'] );
		[ $recurrence, $hook, $time ] = $GLOBALS['es_optimizer_test']['scheduled'][0];
		$this->assertSame( array( 'hourly', 'es_optimizer_autoload_keep_off' ), array( $recurrence, $hook ) );
		$this->assertEqualsWithDelta( time() + 3600, $time, 5 );

		es_optimizer_autoload_unschedule_keep( true );
		$this->assertSame( array( array( 'cron', 'es_optimizer_autoload_keep_off' ) ), $GLOBALS['es_optimizer_test']['unscheduled'] );
	}

	/**
	 * The check switches off only the kept options that load on every page again, and counts each time.
	 *
	 * @return void
	 */
	public function test_hourly_check(): void {
		$this->database->add_test_option( 'back_on', 'x', 'auto' );
		$this->database->add_test_option( 'back_twice', 'x', 'yes' );
		$this->database->add_test_option( '12345', 'x', 'on' );
		$this->database->add_test_option( 'still_off', 'x', 'off' );
		$this->database->add_test_option( 'not_kept', 'x', 'on' );
		$this->store_log( array( 'back_on' => $this->entry( 0 ), 'back_twice' => $this->entry( 1 ), 12345 => $this->entry( 0 ), 'still_off' => $this->entry( 4 ), 'not_kept' => $this->entry(), 'deleted' => $this->entry( 0 ) ) );

		es_optimizer_autoload_run_keep();

		$this->assertSame( array( '12345|x|off', 'back_on|x|off', 'back_twice|x|off', 'not_kept|x|on', 'still_off|x|off' ), $this->database->option_lines() );
		$log = es_optimizer_autoload_get_log();
		$this->assertSame( array( 'back_on' => 1, 'back_twice' => 2, 12345 => 1, 'still_off' => 4, 'not_kept' => null, 'deleted' => 0 ), array_map( static fn ( array $entry ): ?int => $entry['again'] ?? null, $log ) );
		$this->assertSame( 'auto', $log['back_on']['previous'], 'Loading it again still gives it the setting it had at first.' );

		$GLOBALS['es_optimizer_test']['option_autoload'] = array();
		es_optimizer_autoload_run_keep();
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['option_autoload'], 'Nothing to do: nothing is written.' );
		$this->assertSame( array( array( 'autoload_again', 3, array( 'back_on', 'back_twice', '12345' ), '' ) ), self::history(), 'One entry, for the check that did something.' );
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['autoload_set'] );
	}

	/**
	 * An option that installed code checks, one the database refuses to change, and an unreadable table are left alone.
	 *
	 * @return void
	 */
	public function test_hourly_check_leaves_alone_what_it_must(): void {
		$this->database->add_test_option( 'checked_option', 'x' );
		$this->database->add_test_option( 'refused_option', 'x' );
		$this->store_log( array( 'checked_option' => $this->entry( 0 ), 'refused_option' => $this->entry( 0 ) ) );
		$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_AUTOLOAD_CODE_TRANSIENT ] = array( 'checked' => array( 'checked_option' ) );
		$GLOBALS['es_optimizer_test']['autoload_results'] = array( 'refused_option' => false );

		$this->assertSame( array(), es_optimizer_autoload_switch_off_again( array( 'checked_option', 'refused_option' ) ) );
		$this->assertSame( array( array( 'refused_option' => false ) ), $GLOBALS['es_optimizer_test']['autoload_set'] );
		$this->assertSame( 0, es_optimizer_autoload_get_log()['refused_option']['again'] );

		$this->database->failing = array( 'SELECT' );
		$this->assertSame( array(), es_optimizer_autoload_switch_off_again( array( 'refused_option' ) ) );
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['autoload_set'] );
	}

	/**
	 * A change that an administrator makes to the log while the check runs is not lost.
	 *
	 * @return void
	 */
	public function test_hourly_check_keeps_changes_made_meanwhile(): void {
		$this->database->add_test_option( 'back_on', 'x' );
		$this->database->add_test_option( 'stopped', 'x' );
		$this->store_log( array( 'back_on' => $this->entry( 0 ), 'stopped' => $this->entry( 0 ) ) );
		$this->database->before = function ( string $query ): void {
			if ( str_starts_with( $query, 'UPDATE' ) ) {
				$this->database->before = null;
				$this->store_log( array( 'back_on' => $this->entry( 0 ), 'stopped' => $this->entry(), 'new_option' => $this->entry() ) );
			}
		};

		es_optimizer_autoload_run_keep();

		$this->assertSame( array( 'back_on' => $this->entry( 1 ), 'stopped' => $this->entry(), 'new_option' => $this->entry() ), es_optimizer_autoload_get_log() );
		$this->assertContains( 'options:' . ES_SITE_OPTIMIZER_AUTOLOAD_LOG_OPTION, $GLOBALS['es_optimizer_test']['cache_deleted'], 'The stored log, not a cached one, is changed.' );
	}

	/**
	 * Keeping options off marks that there are some, and switches off at once those that load again.
	 *
	 * @return void
	 */
	public function test_choice_to_keep_off(): void {
		$this->database->add_test_option( 'back_on', 'x', 'on' );
		$this->database->add_test_option( 'still_off', 'x', 'off' );
		$this->database->add_test_option( '12345', 'x', 'on' );
		$this->store_log( array( 'back_on' => $this->entry(), 'still_off' => $this->entry(), 'kept' => $this->entry( 3 ), 'other' => $this->entry(), 12345 => $this->entry() ) );

		$this->assertSame(
			array( 'changed' => array( 'back_on', 'still_off', '12345' ), 'skipped' => array( 'invalid' => 1, 'not_logged' => 1, 'already_kept' => 1 ), 'again' => array( 'back_on', '12345' ) ),
			es_optimizer_autoload_set_keep( array( 'unknown', 'kept', 'back_on', 'still_off', '12345', '' ), true )
		);
		$this->assertSame( array( 'back_on' => $this->entry( 1 ), 'still_off' => $this->entry( 0 ), 'kept' => $this->entry( 3 ), 'other' => $this->entry(), 12345 => $this->entry( 1 ) ), es_optimizer_autoload_get_log() );
		$this->assertSame( '1', get_option( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_OPTION ) );
		$this->assertTrue( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_OPTION ], 'Autoloaded, so that no request needs a query for it.' );
		$this->assertSame( array( array( 'autoload_keep_off', 3, array( 'back_on', 'still_off', '12345' ), '' ), array( 'autoload_again', 2, array( 'back_on', '12345' ), '' ) ), self::history() );
	}

	/**
	 * When the last option is no longer kept off, the mark and the event go.
	 *
	 * @return void
	 */
	public function test_choice_to_stop(): void {
		update_option( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_OPTION, '1', true );
		$GLOBALS['es_optimizer_test']['next_scheduled'] = array( 'es_optimizer_autoload_keep_off' => 5 );
		$this->database->add_test_option( 'first', 'x', 'on' );
		$this->store_log( array( 'first' => $this->entry( 2 ), 'second' => $this->entry( 0 ), 'third' => $this->entry() ) );

		$this->assertSame( array( 'changed' => array( 'first' ), 'skipped' => array( 'not_kept' => 1 ), 'again' => array() ), es_optimizer_autoload_set_keep( array( 'first', 'third' ), false ) );
		$this->assertSame( $this->entry(), es_optimizer_autoload_get_log()['first'] );
		$this->assertSame( '1', get_option( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_OPTION ), 'The second is still kept off.' );
		$this->assertSame( array( 'first|x|on' ), $this->database->option_lines(), 'Stopping changes no setting.' );

		es_optimizer_autoload_set_keep( array( 'second' ), false );
		$this->assertSame( array( array( 'autoload_keep_stop', 1, array( 'first' ), '' ), array( 'autoload_keep_stop', 1, array( 'second' ), '' ) ), self::history() );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_OPTION ) );
		$this->assertFalse( wp_next_scheduled( 'es_optimizer_autoload_keep_off' ) );
	}

	/**
	 * A choice that cannot be stored is reported, and nothing is switched off for it.
	 *
	 * @return void
	 */
	public function test_choice_that_cannot_be_stored(): void {
		$this->database->add_test_option( 'back_on', 'x', 'on' );
		$this->store_log( array( 'back_on' => $this->entry() ) );
		$GLOBALS['es_optimizer_test']['fail_update'] = array( ES_SITE_OPTIMIZER_AUTOLOAD_LOG_OPTION );

		$this->assertSame( array( 'changed' => array(), 'skipped' => array( 'log_failed' => 1 ), 'again' => array() ), es_optimizer_autoload_set_keep( array( 'back_on' ), true ) );
		$this->assertArrayNotHasKey( 'autoload_set', $GLOBALS['es_optimizer_test'] );
	}

	/**
	 * Loading an option on every page again, or restoring all, also ends keeping it off.
	 *
	 * @return void
	 */
	public function test_loading_again_ends_the_choice(): void {
		$this->database->add_test_option( 'first', 'x', 'off' );
		$this->database->add_test_option( 'second', 'x', 'off' );
		$this->store_log( array( 'first' => $this->entry( 0 ), 'second' => $this->entry( 0 ) ) );
		update_option( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_OPTION, '1', true );

		es_optimizer_autoload_switch_on( array( 'first' ) );
		$this->assertSame( array( 'second' ), array_keys( es_optimizer_autoload_get_log() ) );
		$this->assertSame( '1', get_option( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_OPTION ) );

		$this->assertSame( array(), es_optimizer_autoload_restore_all() );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_OPTION ) );
	}

	/**
	 * The buttons report what they did; a page that fails undoes the switch-off, and with it the choice.
	 *
	 * @return void
	 */
	public function test_requests(): void {
		$this->database->add_test_option( 'back_on', 'x', 'on' );
		$this->store_log( array( 'back_on' => $this->entry() ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'es_optimizer_autoload_action' => 'keep_off', 'option_names' => array( 'back_on' ) );
		$address                   = 'https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&tab=autoload&view=changed';
		$this->assertSame( $address . '&es_action=keep_off&es_changed=1&es_check=ok&es_undone=0', es_optimizer_autoload_process_request() );
		$this->assertSame( array( 'back_on|x|off' ), $this->database->option_lines() );

		$requests = count( $GLOBALS['es_optimizer_test']['requests'] );
		$_POST['es_optimizer_autoload_action'] = 'keep_stop';
		$this->assertSame( $address . '&es_action=keep_stop&es_changed=1', es_optimizer_autoload_process_request() );
		$_POST['es_optimizer_autoload_action'] = 'keep_off';
		$this->assertSame( $address . '&es_action=keep_off&es_changed=1&es_check=none&es_undone=0', es_optimizer_autoload_process_request() );
		$this->assertCount( $requests, $GLOBALS['es_optimizer_test']['requests'], 'No setting changed, so no page is checked.' );

		$this->database->set_flags( array( 'back_on' => true ) );
		$this->store_log( array( 'back_on' => $this->entry() ) );
		$GLOBALS['es_optimizer_test']['http'] = static fn (): int => 500;
		$this->assertSame( $address . '&es_action=keep_off&es_changed=1&es_check=failed&es_undone=1', es_optimizer_autoload_process_request() );
		$this->assertSame( array(), es_optimizer_autoload_get_log() );
	}

	/**
	 * The list names which options are kept off, and how often that was needed.
	 *
	 * @return void
	 */
	public function test_list_and_messages(): void {
		foreach ( array( 'plain', 'fresh', 'once', 'often' ) as $name ) {
			$this->database->add_test_option( $name, 'x', 'off' );
		}
		$this->store_log( array( 'plain' => $this->entry(), 'fresh' => $this->entry( 0 ), 'once' => $this->entry( 1 ), 'often' => $this->entry( 1234 ) ) );
		$_GET = array( 'page' => 'es-optimizer-settings', 'tab' => 'autoload', 'view' => 'changed' );
		$page = $this->capture( 'es_optimizer_settings_page' );

		$this->assertEquals( array( 'plain' => 0, 'fresh' => 0, 'once' => 1, 'often' => 1234 ), array_column( (array) es_optimizer_autoload_get_logged_rows(), 'again', 'name' ) );
		$this->assertStringContainsString( '<p>Some plugins switch their options on again when they save them. An option that you keep off is then switched off again within about an hour.</p>', $page );

		foreach ( array( '', ' (kept off)', ' (kept off; switched off again 1 time)', ' (kept off; switched off again 1,234 times)' ) as $label ) {
			$this->assertStringContainsString( 'data-colname="Now">Not loaded on every page' . $label . '</td>', $page );
		}

		$this->assertSame( '1 option is kept off: when other code lets it load on every page again, it is switched off again within about an hour.', es_optimizer_autoload_get_changed_message( 'keep_off', 1 ) );
		$this->assertSame( '2 options are no longer kept off. Their current settings were not changed.', es_optimizer_autoload_get_changed_message( 'keep_stop', 2 ) );
		$this->assertSame( '3 options were deleted.', es_optimizer_autoload_get_changed_message( 'delete', 3 ) );
		$this->assertSame( '1 option is loaded on every page again, with the setting it had before.', es_optimizer_autoload_get_changed_message( 'switch_on', 1 ) );
	}

	/**
	 * A stored entry without a count, or with one that is no number, counts from zero.
	 *
	 * @return void
	 */
	public function test_log_is_read_defensively(): void {
		$this->store_log( array( 'no_count' => array( 'previous' => 'auto', 'time' => 5, 'keep' => true ), 'bad_flag' => array( 'previous' => 'auto', 'time' => 5, 'keep' => 'yes', 'again' => 7 ) ) );

		$this->assertSame(
			array( 'no_count' => array( 'previous' => 'auto', 'time' => 5, 'keep' => true, 'again' => 0 ), 'bad_flag' => array( 'previous' => 'auto', 'time' => 5 ) ),
			es_optimizer_autoload_get_log()
		);
	}
}
