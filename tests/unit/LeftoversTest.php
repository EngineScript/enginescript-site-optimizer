<?php
/**
 * Tests for what the deletions of both tabs share: the names no code has, the SQL file, the record of
 * a download, and the steps before a deletion.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/leftovers.php with the doubles from the bootstrap.
 */
final class LeftoversTest extends EsOptimizerTestCase {

	/**
	 * Only a finished search that found the name nowhere proves that no code has it.
	 *
	 * @return void
	 */
	public function test_only_a_finished_search_proves_that_no_code_has_a_name(): void {
		$this->assertTrue( es_optimizer_leftovers_is_unfound( array( 'found' => array(), 'searched' => true ) ) );
		$this->assertFalse( es_optimizer_leftovers_is_unfound( null ) );
		$this->assertFalse( es_optimizer_leftovers_is_unfound( array( 'found' => array(), 'searched' => false ) ) );
		$this->assertFalse( es_optimizer_leftovers_is_unfound( array( 'found' => array( 'plugin:shop' ), 'searched' => true ) ) );
	}

	/**
	 * Names without a finished search come next, in their order; names of fewer than four characters are never searched for.
	 *
	 * @return void
	 */
	public function test_names_that_were_not_searched_for(): void {
		$code = array(
			'done' => array( 'found' => array(), 'searched' => true ),
			'half' => array( 'found' => array(), 'searched' => false ),
			1234   => array( 'found' => array(), 'searched' => true ),
		);

		$this->assertSame( array( 'half', 'news', 'four' ), es_optimizer_leftovers_get_unsearched( array( 'done', 'half', 'abc', 'news', '1234', 'four' ), $code ) );
	}

	/**
	 * A record counts only for the administrator who downloaded, for the same post type, and for a day.
	 *
	 * @return void
	 */
	public function test_record_belongs_to_one_administrator_and_scope(): void {
		$none = array( 'time' => 0, 'digests' => array() );

		$this->assertSame( $none, es_optimizer_leftovers_get_record( 'es_test_export', 'product' ) );
		$this->assertTrue( es_optimizer_leftovers_save_record( 'es_test_export', 'product', array( 'old_key' => 'abc', 77 => 'def' ) ) );
		$this->assertSame( 86400, $GLOBALS['es_optimizer_test']['transient_seconds']['es_test_export'] );

		$record = es_optimizer_leftovers_get_record( 'es_test_export', 'product' );
		$this->assertSame( array( 'old_key' => 'abc', 77 => 'def' ), $record['digests'] );
		$this->assertEqualsWithDelta( time(), $record['time'], 5 );
		$this->assertTrue( es_optimizer_leftovers_are_saved( $record, array( 'old_key', '77' ) ) );
		$this->assertFalse( es_optimizer_leftovers_are_saved( $record, array( 'old_key', 'other' ) ), 'Every name must have been downloaded.' );

		$this->assertSame( $none, es_optimizer_leftovers_get_record( 'es_test_export', 'post' ), 'Another post type.' );
		$GLOBALS['es_optimizer_test']['user_id'] = 2;
		$this->assertSame( $none, es_optimizer_leftovers_get_record( 'es_test_export', 'product' ), 'Another administrator.' );
	}

	/**
	 * A stored record that is not well formed proves nothing.
	 *
	 * @return void
	 */
	public function test_record_is_read_defensively(): void {
		$none = array( 'time' => 0, 'digests' => array() );

		foreach ( array( 'text', array(), array( 'user' => 1 ), array( 'user' => 1, 'scope' => 'x' ), array( 'user' => 1, 'scope' => 'x', 'digests' => 'abc' ), array( 'scope' => 'x', 'digests' => array( 'a' => 'b' ) ) ) as $stored ) {
			$GLOBALS['es_optimizer_test']['transients']['es_test_export'] = $stored;
			$this->assertSame( $none, es_optimizer_leftovers_get_record( 'es_test_export', 'x' ) );
		}

		$GLOBALS['es_optimizer_test']['transients']['es_test_export'] = array( 'user' => 1, 'scope' => 'x', 'digests' => array( 'a' => 'b', 'c' => 5 ) );
		$this->assertSame( array( 'time' => 0, 'digests' => array( 'a' => 'b' ) ), es_optimizer_leftovers_get_record( 'es_test_export', 'x' ) );
	}

	/**
	 * Values are quoted for the database, with their percent signs, and numbers and NULL stay what they are.
	 *
	 * @return void
	 */
	public function test_sql_statement(): void {
		$database = new Es_Optimizer_Test_Sqlite();

		$this->assertSame( "'it''s 100% off'", es_optimizer_leftovers_sql_value( $database, "it's 100% off" ) );
		$this->assertSame( "''", es_optimizer_leftovers_sql_value( $database, '' ) );
		$this->assertSame( 'NULL', es_optimizer_leftovers_sql_value( $database, null ) );
		$this->assertSame( '7', es_optimizer_leftovers_sql_value( $database, 7 ) );

		$this->assertSame(
			"INSERT INTO `wp_postmeta` (`post_id`, `meta_value`) VALUES\n(7, 'a'),\n(8, NULL);\n",
			es_optimizer_leftovers_sql_insert( $database, 'INSERT INTO', 'wp_postmeta', array( array( 'post_id' => 7, 'meta_value' => 'a' ), array( 'post_id' => 8, 'meta_value' => null ) ) )
		);
	}

	/**
	 * The file starts with what it is and how to use it, and ends with a line that a cut-short file lacks.
	 *
	 * @return void
	 */
	public function test_sql_head_and_end(): void {
		$database                              = new Es_Optimizer_Test_Sqlite();
		$GLOBALS['es_optimizer_test']['home'] = "https://site.example\nDROP TABLE x;\r";
		$head                                  = es_optimizer_leftovers_sql_head( $database, 'options', 'A note.' );
		$lines                                 = explode( "\n", $head );

		$this->assertSame( '-- EngineScript Site Optimizer: options', $lines[0] );
		$this->assertSame( '-- Site: https://site.example DROP TABLE x; /', $lines[1], 'A line break would end the comment.' );
		$this->assertMatchesRegularExpression( '/^-- Saved: \d{4}-\d\d-\d\d \d\d:\d\d:\d\d UTC$/', $lines[2] );
		$this->assertStringStartsWith( '-- To put the values back, import this file', $lines[3] );
		$this->assertSame( '-- A note.', $lines[4] );
		$this->assertStringContainsString( 'wp cache flush', $lines[5] );
		$this->assertSame( array( '', 'SET NAMES utf8mb4;', '', '' ), array_slice( $lines, 6 ) );

		$database->charset = 'latin1; DROP';
		$this->assertStringContainsString( "\nSET NAMES latin1DROP;\n", es_optimizer_leftovers_sql_head( $database, 'options', '' ) );
		$database->charset = '';
		$this->assertStringContainsString( "\nSET NAMES utf8mb4;\n", es_optimizer_leftovers_sql_head( $database, 'options', '' ) );

		$this->assertSame( "\n-- Complete: 1 value.\n", es_optimizer_leftovers_sql_end( 1 ) );
		$this->assertSame( "\n-- Complete: 0 values.\n", es_optimizer_leftovers_sql_end( 0 ) );
	}

	/**
	 * The search button names how many of the open names it takes, at most 100, and is absent when none is left.
	 *
	 * @return void
	 */
	public function test_find_form(): void {
		$form = fn ( int $unsearched ): string => $this->capture( static fn () => es_optimizer_leftovers_render_find_form( array( 'view' => 'left"over' ), $unsearched ) );

		$this->assertStringContainsString( 'value="Search installed plugins and themes for the next 1 name"', $form( 1 ) );
		$this->assertStringContainsString( '<span class="description">1 name has not been searched for yet. Each search reads', $form( 1 ) );
		$this->assertStringContainsString( 'value="Search installed plugins and themes for the next 100 names"', $form( 1234 ) );
		$this->assertStringContainsString( '1,234 names have not been searched for yet.', $form( 1234 ) );
		$this->assertStringContainsString( '<input type="hidden" name="view" value="left&quot;over" />', $form( 1 ) );
		$this->assertStringContainsString( '<form method="get" action="https://site.example/wp-admin/options-general.php">', $form( 1 ) );

		$this->assertStringStartsWith( '<p>This list shows the names that the search found in no installed code', $form( 0 ) );
		$this->assertStringContainsString( '<p>Every name has been searched for.', $form( 0 ) );
		$this->assert_elements_are_closed( $form( 0 ) );
		$this->assert_elements_are_closed( $form( 2 ) );
		$this->assertStringNotContainsString( '<form', $form( 0 ) );
	}

	/**
	 * The steps offer the download first, and a deletion that needs the box; each form carries the names unchanged.
	 *
	 * @return void
	 */
	public function test_steps(): void {
		$form  = array(
			'url'    => 'https://site.example/wp-admin/options-general.php?tab=postmeta',
			'nonce'  => 'es_test',
			'action' => 'es_test_action',
			'hidden' => array( 'es_post_type' => 'product' ),
			'list'   => 'meta_keys',
			'names'  => array( 'old_key', 'a"b<c>&amp;d' ),
		);
		$steps = fn ( int $saved, bool $refused ): string => $this->capture( static fn () => es_optimizer_leftovers_render_steps( $form, $saved, $refused ) );
		$first = $steps( 0, false );

		$this->assertSame( 2, substr_count( $first, '<form method="post"' ) );
		$this->assertSame( 2, substr_count( $first, 'name="_wpnonce" value="nonce-es_test"' ) );
		$this->assertSame( 2, substr_count( $first, 'name="es_post_type" value="product"' ) );
		$this->assertSame( 2, substr_count( $first, 'name="meta_keys[]" value="old_key"' ) );
		$this->assertSame( 2, substr_count( $first, 'name="meta_keys[]" value="a&quot;b&lt;c&gt;&amp;amp;d"' ), 'An entity in a name stays as it is.' );
		$this->assertLessThan( strpos( $first, 'name="es_test_action" value="delete_confirmed"' ), strpos( $first, 'name="es_test_action" value="delete_export"' ), 'The download comes first.' );
		$this->assertStringContainsString( 'type="checkbox" name="confirm_saved" value="1" required', $first );
		$this->assertStringContainsString( '<label for="es-optimizer-confirm-saved">I have saved the downloaded file.</label>', $first );
		$this->assertStringStartsWith( '<p>The search reads the PHP files of WordPress, the plugins, and the themes.', $first );
		$this->assertStringContainsString( '<h3>1. Download the values</h3><p>The download is an SQL file.', $first );
		$this->assertStringContainsString( '<h3>2. Delete them</h3>', $first );
		$this->assert_elements_are_closed( $first );
		$this->assert_elements_are_closed( $steps( 1700000000, true ) );
		$this->assertStringContainsString( 'value="Download the values"', $first );
		$this->assertSame( array( 'Download the values' => array( 'secondary' ), 'Delete the values permanently' => array( 'primary' ) ), array_map( array_unique( ... ), $GLOBALS['es_optimizer_test']['buttons'] ), 'The last step is the one that stands out.' );
		$this->assertStringContainsString( 'value="Delete the values permanently"', $first );
		$this->assertStringNotContainsString( '<p class="submit">', $first, 'No paragraph inside a paragraph.' );
		$this->assertStringContainsString( '<a href="https://site.example/wp-admin/options-general.php?tab=postmeta" class="button">Cancel</a>', $first );
		$this->assertStringNotContainsString( 'You downloaded these values', $first );
		$this->assertStringNotContainsString( 'Nothing was deleted', $first );

		$this->assertStringContainsString( '<strong>You downloaded these values on 2023-11-14 22:13.</strong>', $steps( 1700000000, false ) );
		$this->assertStringStartsWith( '<div class="notice notice-error inline"><p>Nothing was deleted. Download the values first', $steps( 0, true ) );
	}
}
