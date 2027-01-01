<?php
/**
 * Tests for the history: what an entry holds, how long it is kept, and the entries for changed settings.
 *
 * What each tool notes is checked in the tests of that tool.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Exercises includes/history.php with the doubles from the bootstrap.
 */
final class HistoryTest extends EsOptimizerTestCase {

	/**
	 * Store entries as they are.
	 *
	 * @param mixed $entries Entries.
	 * @return void
	 */
	private function store( mixed $entries ): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_HISTORY_OPTION ] = $entries;
	}

	/**
	 * An entry says what was done, to what, when, and by whom, and the option is not loaded on other pages.
	 *
	 * @return void
	 */
	public function test_an_entry(): void {
		$GLOBALS['es_optimizer_test']['user_id'] = 7;
		$before                                  = time();

		es_optimizer_history_add( 'uploads_delete', array( 4 => 'a.php', 9 => 'b.php' ) );

		$entries = es_optimizer_history_get();
		$this->assertCount( 1, $entries );
		$this->assertGreaterThanOrEqual( $before, $entries[0]['time'] );
		$this->assertLessThanOrEqual( time(), $entries[0]['time'] );
		$this->assertSame(
			array( 'user' => 7, 'way' => 'page', 'action' => 'uploads_delete', 'count' => 2, 'names' => array( 'a.php', 'b.php' ), 'scope' => '', 'job' => 0 ),
			array_diff_key( $entries[0], array( 'time' => 0 ) )
		);
		$this->assertFalse( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_HISTORY_OPTION ] );
		$this->assertSame( array( 'options:es_optimizer_history' ), $GLOBALS['es_optimizer_test']['cache_deleted'], 'Another request may have added one meanwhile.' );
	}

	/**
	 * A tool that has done nothing leaves no entry, and writes nothing.
	 *
	 * @return void
	 */
	public function test_nothing_done(): void {
		es_optimizer_history_add( 'uploads_delete', array() );
		es_optimizer_history_add( 'coupons_trash', array(), array( 'count' => 0, 'job' => 5 ) );

		$this->assertSame( array(), es_optimizer_history_get() );
		$this->assertArrayNotHasKey( ES_SITE_OPTIMIZER_HISTORY_OPTION, $GLOBALS['es_optimizer_test_options'] );
	}

	/**
	 * At most 25 names are kept, but all are counted.
	 *
	 * @return void
	 */
	public function test_many_names(): void {
		$names = array_map( static fn ( int $number ): string => 'name-' . $number, range( 1, 26 ) );

		es_optimizer_history_add( 'autoload_delete', array_slice( $names, 0, 25 ) );
		es_optimizer_history_add( 'autoload_delete', $names );

		$this->assertSame( array( array( 'autoload_delete', 25, array_slice( $names, 0, 25 ), '' ), array( 'autoload_delete', 26, array_slice( $names, 0, 25 ), '' ) ), self::history() );
	}

	/**
	 * Names, and how they are kept.
	 *
	 * @return array<string, array{0: string, 1: string}> Name, and what is kept.
	 */
	public static function names(): array {
		return array(
			'short'                     => array( 'wp-content/debug.log', 'wp-content/debug.log' ),
			'as long as it may be'      => array( str_repeat( 'ü', 100 ), str_repeat( 'ü', 100 ) ),
			'one character too long'    => array( str_repeat( 'ü', 50 ) . 'x' . str_repeat( 'é', 50 ), str_repeat( 'ü', 50 ) . '…' . str_repeat( 'é', 49 ) ),
			'bytes that are not a text' => array( "old\xFF_key", "old\u{FFFD}_key" ),
		);
	}

	/**
	 * A long name keeps its start and its end, and what the database would refuse is replaced.
	 *
	 * @param string $name     Name.
	 * @param string $expected What is kept.
	 * @return void
	 */
	#[DataProvider( 'names' )]
	public function test_name( string $name, string $expected ): void {
		es_optimizer_history_add( 'postmeta_block', array( $name ), array( 'scope' => 'product' ) );

		$this->assertSame( array( array( 'postmeta_block', 1, array( $expected ), 'product' ) ), self::history() );
		$this->assertLessThanOrEqual( 100, mb_strlen( $expected ) );
	}

	/**
	 * The newest 500 entries are kept.
	 *
	 * @return void
	 */
	public function test_number_of_entries(): void {
		$entry = array( 'time' => time(), 'user' => 1, 'way' => 'page', 'action' => 'uploads_delete', 'count' => 1, 'scope' => '', 'job' => 0 );
		$this->store( array_map( static fn ( int $number ): array => $entry + array( 'names' => array( 'file-' . $number ) ), range( 1, 500 ) ) );

		es_optimizer_history_add( 'uploads_delete', array( 'newest' ) );

		$names = array_merge( ...array_column( es_optimizer_history_get(), 'names' ) );
		$this->assertCount( 500, $names );
		$this->assertSame( array( 'file-2', 'newest' ), array( $names[0], $names[499] ) );
	}

	/**
	 * An entry goes after a year: it is no longer shown, and the next entry removes it from the database.
	 *
	 * @return void
	 */
	public function test_age_of_entries(): void {
		$entry = array( 'user' => 1, 'way' => 'page', 'action' => 'uploads_delete', 'count' => 1, 'scope' => '', 'job' => 0 );
		$this->store(
			array(
				$entry + array( 'time' => time() - 31536000, 'names' => array( 'old' ) ),
				$entry + array( 'time' => time() - 31535900, 'names' => array( 'kept' ) ),
			)
		);

		$this->assertSame( array( array( 'kept' ) ), array_column( es_optimizer_history_get(), 'names' ) );

		es_optimizer_history_add( 'uploads_delete', array( 'new' ) );
		$this->assertSame( array( array( 'kept' ), array( 'new' ) ), array_column( get_option( ES_SITE_OPTIMIZER_HISTORY_OPTION ), 'names' ) );
	}

	/**
	 * A removal that runs in several parts has one entry with the latest number; another removal has its own.
	 *
	 * @return void
	 */
	public function test_entry_of_a_job(): void {
		es_optimizer_history_add( 'coupons_trash', array(), array( 'count' => 100, 'user' => 3, 'way' => 'background', 'job' => 50 ) );
		es_optimizer_history_add( 'uploads_delete', array( 'a.php' ) );
		es_optimizer_history_add( 'uploads_delete', array( 'b.php' ) );
		es_optimizer_history_add( 'coupons_trash', array(), array( 'count' => 180, 'user' => 3, 'way' => 'background', 'job' => 50 ) );
		es_optimizer_history_add( 'coupons_delete', array(), array( 'count' => 20, 'user' => 3, 'way' => 'background', 'job' => 60 ) );

		$this->assertSame(
			array( array( 'uploads_delete', 1, array( 'a.php' ), '' ), array( 'uploads_delete', 1, array( 'b.php' ), '' ), array( 'coupons_trash', 180, array(), '' ), array( 'coupons_delete', 20, array(), '' ) ),
			self::history()
		);
		$this->assertSame( array( 0, 0, 50, 60 ), array_column( es_optimizer_history_get(), 'job' ) );
		$this->assertSame( array( 'page', 'page', 'background', 'background' ), array_column( es_optimizer_history_get(), 'way' ) );
		$this->assertSame( array( 1, 1, 3, 3 ), array_column( es_optimizer_history_get(), 'user' ) );
	}

	/**
	 * A stored option that is damaged is read as far as possible.
	 *
	 * @return void
	 */
	public function test_damaged_history(): void {
		$this->store( 'broken' );
		$this->assertSame( array(), es_optimizer_history_get() );

		$now = time();
		$this->store(
			array(
				'x',
				array(),
				array( 'time' => $now ),
				array( 'time' => (string) $now, 'user' => '4', 'way' => array(), 'action' => 'uploads_delete', 'count' => '2', 'names' => array( 'k' => 'a', 5, 'l' => 'b' ), 'scope' => 7, 'job' => array() ),
				array( 'time' => $now, 'names' => 'a', 'other' => 1 ),
			)
		);

		$empty = array( 'time' => $now, 'user' => 0, 'way' => '', 'action' => '', 'count' => 0, 'names' => array(), 'scope' => '', 'job' => 0 );
		$this->assertSame(
			array( $empty, array( 'time' => $now, 'user' => 4, 'way' => '', 'action' => 'uploads_delete', 'count' => 2, 'names' => array( 'a', 'b' ), 'scope' => '7', 'job' => 0 ), $empty ),
			es_optimizer_history_get()
		);
	}

	/**
	 * A scheduled task is told apart from a page, and is nobody's work.
	 *
	 * @return void
	 */
	public function test_way_of_a_scheduled_task(): void {
		$this->assertSame( 'page', es_optimizer_history_get_way() );

		$GLOBALS['es_optimizer_test']['cron']    = true;
		$GLOBALS['es_optimizer_test']['user_id'] = 7;
		es_optimizer_history_add( 'autoload_again', array( 'a' ) );
		es_optimizer_history_add( 'coupons_trash', array( 'b' ), array( 'user' => 3, 'way' => 'background' ) );

		$this->assertSame( array( 'cron', 'background' ), array_column( es_optimizer_history_get(), 'way' ) );
		$this->assertSame( array( 0, 3 ), array_column( es_optimizer_history_get(), 'user' ), 'Not the visitor in whose request WordPress runs the task, but whoever has started the removal.' );
	}

	/**
	 * WP-CLI is named, also when it runs the scheduled tasks.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_way_of_a_command(): void {
		define( 'WP_CLI', true );
		$this->assertSame( 'cli', es_optimizer_history_get_way() );

		$GLOBALS['es_optimizer_test']['cron'] = true;
		$this->assertSame( 'cli', es_optimizer_history_get_way() );
	}

	/**
	 * Settings that were switched on, switched off, and changed have an entry each; the same settings have none.
	 *
	 * @return void
	 */
	public function test_changed_settings(): void {
		$defaults = es_optimizer_get_default_options();
		$old      = array( 'disable_emojis' => 1, 'remove_feed_links' => 1, 'preconnect_domains' => 'https://a.example' ) + $defaults;
		$new      = array( 'disable_emojis' => 0, 'heartbeat_control' => 1, 'hide_usernames' => 1, 'preconnect_domains' => "https://a.example\nhttps://b.example", 'dns_prefetch_domains' => '' ) + $old;

		es_optimizer_history_note_settings( $old, $new );

		$this->assertSame(
			array(
				array( 'settings_on', 2, array( 'heartbeat_control', 'hide_usernames' ), '' ),
				array( 'settings_off', 1, array( 'disable_emojis' ), '' ),
				array( 'settings_lists', 1 + (int) ( '' !== $defaults['dns_prefetch_domains'] ), array_merge( array( 'preconnect_domains' ), '' === $defaults['dns_prefetch_domains'] ? array() : array( 'dns_prefetch_domains' ) ), '' ),
			),
			self::history()
		);

		delete_option( ES_SITE_OPTIMIZER_HISTORY_OPTION );
		es_optimizer_history_note_settings( $new, $new );
		es_optimizer_history_note_settings( array( 'disable_emojis' => '1' ) + $old, array( 'disable_emojis' => true, 'unknown' => 5 ) + $old );
		$this->assertSame( array(), self::history(), 'The same settings, written in another way.' );
	}

	/**
	 * When settings are stored for the first time, those that differ from the defaults are noted.
	 *
	 * @return void
	 */
	public function test_first_save(): void {
		$defaults = es_optimizer_get_default_options();
		$this->assertSame( 0, $defaults['hide_usernames'] );

		es_optimizer_history_note_first_save( 'es_optimizer_options', $defaults );
		$this->assertSame( array(), self::history() );

		es_optimizer_history_note_first_save( 'es_optimizer_options', array( 'hide_usernames' => 1 ) + $defaults );
		es_optimizer_history_note_first_save( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION, array( 'a.example' ) );
		$this->assertSame( array( array( 'settings_on', 1, array( 'hide_usernames' ), '' ), array( 'settings_lists', 1, array( 'normal_mail_domains' ), '' ) ), self::history() );
	}

	/**
	 * A changed list of mail domains is noted under the name that it has in an exported file.
	 *
	 * @return void
	 */
	public function test_mail_domains(): void {
		es_optimizer_history_note_mail_domains( array( 'a.example' ), array( 'a.example' ) );
		$this->assertSame( array(), self::history() );

		es_optimizer_history_note_mail_domains( array( 'a.example' ), array() );
		$this->assertSame( array( array( 'settings_lists', 1, array( ES_SITE_OPTIMIZER_TRANSFER_MAIL_KEY ), '' ) ), self::history() );
	}
}
