<?php
/**
 * Tests for the personal data in the history: what is exported and erased for a person.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/history-privacy.php with the doubles from the bootstrap.
 */
final class HistoryPrivacyTest extends EsOptimizerTestCase {

	/**
	 * Time of the entries.
	 *
	 * @var int
	 */
	private int $time;

	/**
	 * Store entries of, and about, two people, one of whom has an email address as username.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->time                            = time() - 60;
		$GLOBALS['es_optimizer_test']['users'] = array(
			3 => array( 'login' => 'anna', 'email' => 'anna@site.example' ),
			5 => array( 'login' => 'ben', 'email' => 'ben@site.example' ),
		);

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_HISTORY_OPTION ] = array(
			$this->entry( 3, 'uploads_delete', array( 'a.php', '3' ) ),
			$this->entry( 5, 'users_block', array( '3', '9' ) ),
			$this->entry( 5, 'users_delete', array( 'Gone@Mail.example', '3' ) ),
			$this->entry( 5, 'autoload_delete', array( 'gone@mail.example', '3' ) ),
			$this->entry( 0, 'users_block', array( '9' ) ),
			$this->entry( 3, 'future_action', array( 'x' ) ),
		);
	}

	/**
	 * Build an entry.
	 *
	 * @param int                $user   User ID.
	 * @param string             $action Action.
	 * @param array<int, string> $names  Names.
	 * @return array<string, mixed> Entry.
	 */
	private function entry( int $user, string $action, array $names ): array {
		return array( 'time' => $this->time, 'user' => $user, 'way' => 'page', 'action' => $action, 'count' => count( $names ), 'names' => $names, 'scope' => '', 'job' => 0 );
	}

	/**
	 * Both tools of WordPress get the history, beside what is there, and a broken list is left alone.
	 *
	 * @return void
	 */
	public function test_registration(): void {
		$others = array( 'other' => array( 'callback' => 'x' ) );

		$exporters = es_optimizer_history_add_exporter( $others );
		$erasers   = es_optimizer_history_add_eraser( $others );

		$this->assertSame( $others + array( 'enginescript-site-optimizer' => array( 'exporter_friendly_name' => 'Site Optimizer history', 'callback' => 'es_optimizer_history_export_person' ) ), $exporters );
		$this->assertSame( $others + array( 'enginescript-site-optimizer' => array( 'eraser_friendly_name' => 'Site Optimizer history', 'callback' => 'es_optimizer_history_erase_person' ) ), $erasers );
		$this->assertSame( 'x', es_optimizer_history_add_exporter( 'x' ) );
		$this->assertNull( es_optimizer_history_add_eraser( null ) );
	}

	/**
	 * A person gets what they did and what was done to their account, and not who else took part.
	 *
	 * @return void
	 */
	public function test_export(): void {
		$export = es_optimizer_history_export_person( 'anna@site.example' );
		$when   = array( 'name' => 'When', 'value' => gmdate( 'Y-m-d H:i', $this->time ) );

		$this->assertTrue( $export['done'] );
		$this->assertSame(
			array(
				array( $when, array( 'name' => 'What was done', 'value' => 'Blocked 2 users' ), array( 'name' => 'Part of this person', 'value' => 'It was done to their account' ) ),
				array( $when, array( 'name' => 'What was done', 'value' => 'Deleted 2 files from the uploads folder' ), array( 'name' => 'Part of this person', 'value' => 'Did it' ) ),
			),
			array_column( $export['data'], 'data' )
		);
		$this->assertSame( array( 'enginescript-site-optimizer', 'enginescript-site-optimizer' ), array_column( $export['data'], 'group_id' ) );
		$this->assertSame( array( 'Site Optimizer history', 'Site Optimizer history' ), array_column( $export['data'], 'group_label' ) );
		$ids = array_column( $export['data'], 'item_id' );
		$this->assertCount( 2, array_unique( $ids ), 'WordPress merges items with the same ID.' );
		$this->assertMatchesRegularExpression( '/^es-optimizer-history-\d+ es-optimizer-history-\d+$/', implode( ' ', $ids ) );
		$this->assertStringNotContainsString( 'ben', (string) json_encode( $export ) );
	}

	/**
	 * Someone whose account was deleted is found when their email address was the username.
	 *
	 * @return void
	 */
	public function test_export_without_an_account(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_HISTORY_OPTION ][] = $this->entry( 1, 'uploads_delete', array( 'b.php' ) );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_HISTORY_OPTION ][] = $this->entry( 0, 'users_delete', array( 'gone@mail.example' ) );
		$export = es_optimizer_history_export_person( 'gone@mail.example' );

		$this->assertSame( array( array( 'Deleted 1 user', 'It was done to their account' ), array( 'Deleted 2 users', 'It was done to their account' ) ), array_map( static fn ( array $item ): array => array_slice( array_column( $item['data'], 'value' ), 1 ), $export['data'] ) );
		$this->assertSame( array( 'data' => array(), 'done' => true ), es_optimizer_history_export_person( 'nobody@mail.example' ), 'Entries without a user are not about them.' );
	}

	/**
	 * The entries stay, without the person; what only looks like their ID stays too.
	 *
	 * @return void
	 */
	public function test_erasure(): void {
		$this->assertSame( array( 'items_removed' => 3, 'items_retained' => false, 'messages' => array(), 'done' => true ), es_optimizer_history_erase_person( 'anna@site.example' ) );

		$entries = es_optimizer_history_get();
		$this->assertSame( array( 0, 5, 5, 5, 0, 0 ), array_column( $entries, 'user' ) );
		$this->assertSame( array( array( 'a.php', '3' ), array( '9' ), array( 'Gone@Mail.example', '3' ), array( 'gone@mail.example', '3' ), array( '9' ), array( 'x' ) ), array_column( $entries, 'names' ) );
		$this->assertSame( array( 2, 2, 2, 2, 1, 1 ), array_column( $entries, 'count' ), 'The numbers stay true.' );

		$this->assertSame( 1, es_optimizer_history_erase_person( 'gone@mail.example' )['items_removed'] );
		$this->assertSame( array( '3' ), es_optimizer_history_get()[2]['names'] );
	}

	/**
	 * Nothing is written when the person is not in the history.
	 *
	 * @return void
	 */
	public function test_erasure_of_someone_else(): void {
		$GLOBALS['es_optimizer_test']['option_autoload'] = array();

		$this->assertSame( array( 'items_removed' => 0, 'items_retained' => false, 'messages' => array(), 'done' => true ), es_optimizer_history_erase_person( 'nobody@mail.example' ) );
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['option_autoload'] );
	}
}
