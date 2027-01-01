<?php
/**
 * Tests for the post meta that removed plugins left behind: which keys can be deleted, the SQL file,
 * the deletion, and the confirmation. The queries run on an SQLite database in memory.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/postmeta-leftovers.php.
 */
final class PostmetaLeftoversTest extends EsOptimizerTestCase {

	/**
	 * Database.
	 *
	 * @var Es_Optimizer_Test_Sqlite
	 */
	private $database;

	/**
	 * Start with two post types and an empty database.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database  = new Es_Optimizer_Test_Sqlite();
		$GLOBALS['wpdb'] = $this->database;

		$GLOBALS['es_optimizer_test']['post_types'] = array(
			'post'    => 'Posts',
			'product' => 'Products',
		);
	}

	/**
	 * Remove the database and request data.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $_SERVER['REQUEST_METHOD'], $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_WRITES_OPTION ] );
		$_POST = array();
		$_GET  = array();
		parent::tearDown();
	}

	/**
	 * Keep the result of a code search that found the names nowhere.
	 *
	 * @param array<int, string> $names Names.
	 * @return void
	 */
	private function not_in_code( array $names ): void {
		$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_AUTOLOAD_CODE_TRANSIENT ] = array(
			'signature' => es_optimizer_autoload_sources_signature( es_optimizer_autoload_get_sources() ),
			'results'   => array_fill_keys( $names, array( 'found' => array(), 'searched' => true ) ),
			'checked'   => array(),
		);
	}

	/**
	 * Post the form.
	 *
	 * @param string             $action Action.
	 * @param array<int, string> $keys   Meta keys.
	 * @param array<string, string> $more Other fields.
	 * @return void
	 */
	private function post( string $action, array $keys, array $more = array() ): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'es_optimizer_meta_action' => $action,
			'es_post_type'             => 'product',
			'meta_keys'                => $keys,
		) + $more;
	}

	/**
	 * Write the whole SQL file.
	 *
	 * @param array<int, string> $keys Meta keys.
	 * @return array{file: string, digests: array<array-key, string>|null} File and digests.
	 */
	private function export( array $keys ): array {
		$parts = es_optimizer_meta_export_sql( $this->database, 'product', $keys );
		$file  = '';

		foreach ( $parts as $part ) {
			$file .= $part;
		}

		return array( 'file' => $file, 'digests' => $parts->getReturn() );
	}

	/**
	 * Download the values, as the first step does.
	 *
	 * @param array<int, string> $keys Meta keys.
	 * @return string SQL file.
	 */
	private function download( array $keys ): string {
		$export = $this->export( $keys );
		es_optimizer_leftovers_save_record( ES_SITE_OPTIMIZER_META_EXPORT_TRANSIENT, 'product', $export['digests'] );

		return $export['file'];
	}

	/**
	 * Read all batches of a key.
	 *
	 * @param string $key Meta key.
	 * @return array<int, array<int, array{id: int, post: int, value: string|null}>|null> Batches.
	 */
	private function batches( string $key ): array {
		return iterator_to_array( es_optimizer_meta_read_values( $this->database, 'product', $key ), false );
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
	 * Only a key that no code has, that nothing registers, and that has no known owner was left behind.
	 *
	 * @return void
	 */
	public function test_which_keys_were_left_behind(): void {
		$keys = array( 'gone_key', '_price', '_edit_lock', 'subtitle', 'shop_layout', 'type_registered', 'all_registered', 'core_written', 'builder_key', 'in_code', 'unfinished', 'unsearched', '12345' );
		$this->not_in_code( array_diff( $keys, array( 'in_code', 'unfinished', 'unsearched' ) ) );

		$results = &$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_AUTOLOAD_CODE_TRANSIENT ]['results'];

		$results['in_code']    = array( 'found' => array( 'plugin:gone' ), 'searched' => true );
		$results['unfinished'] = array( 'found' => array(), 'searched' => false );
		unset( $results );

		$GLOBALS['es_optimizer_test']['registered_meta']                              = array( '' => array( 'all_registered' => array() ), 'product' => array( 'type_registered' => array() ) );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_WRITES_OPTION ] = array(
			'1|core_written' => array( 'post_id' => 1, 'post_type' => 'product', 'key' => 'core_written', 'writer' => 'core', 'added' => true, 'empty' => false ),
			'1|builder_key'  => array( 'post_id' => 1, 'post_type' => 'product', 'key' => 'builder_key', 'writer' => 'plugin:old-builder', 'added' => true, 'empty' => false ),
		);

		$context              = es_optimizer_meta_context( 'product' );
		$context['acf']       = array( 'subtitle' => array( 'field' => 'field_a', 'label' => 'Subtitle', 'group' => 'Old', 'group_id' => 5, 'status' => 'inactive' ) );
		$context['sources'][] = array( 'type' => 'plugin', 'slug' => 'shop', 'name' => 'Shop', 'active' => false, 'keys' => array( 'shop' ), 'path' => '/srv/shop' );

		$this->assertSame( array( 'gone_key', 'builder_key', '12345' ), es_optimizer_meta_find_leftovers( $keys, 'product', $context ) );
		$this->assertSame( array( 'type_registered' ), es_optimizer_meta_find_leftovers( array( 'type_registered', 'all_registered' ), 'post', $context ), 'Registered for products only.' );
	}

	/**
	 * Exactly the key's values in the posts of the type are read: no other case, type, or automatic draft.
	 *
	 * @return void
	 */
	public function test_values_are_read_exactly(): void {
		$product = $this->database->add_test_post( 'product' );
		$draft   = $this->database->add_test_post( 'product', 'draft' );
		$first   = $this->database->add_test_meta( $product, 'old_key', 'one' );
		$this->database->add_test_meta( $product, 'Old_Key', 'other case' );
		$this->database->add_test_meta( $this->database->add_test_post( 'post' ), 'old_key', 'other type' );
		$this->database->add_test_meta( $this->database->add_test_post( 'product', 'auto-draft' ), 'old_key', 'automatic draft' );
		$this->database->add_test_meta( 999, 'old_key', 'no post' );
		$second = $this->database->add_test_meta( $draft, 'old_key', null );
		$third  = $this->database->add_test_meta( $product, 'old_key', '' );

		$this->assertSame(
			array(
				array(
					array( 'id' => $first, 'post' => $product, 'value' => 'one' ),
					array( 'id' => $second, 'post' => $draft, 'value' => null ),
					array( 'id' => $third, 'post' => $product, 'value' => '' ),
				),
			),
			$this->batches( 'old_key' )
		);
		$this->assertSame( array(), $this->batches( 'none' ) );
	}

	/**
	 * More than 1,000 values are read in several queries, without a gap or a repetition.
	 *
	 * @return void
	 */
	public function test_many_values_are_read_in_batches(): void {
		$product = $this->database->add_test_post();
		$ids     = array();

		foreach ( range( 1, 2000 ) as $number ) {
			$ids[] = $this->database->add_test_meta( $product, 'old_key', (string) $number );
		}

		$this->database->queries = array();
		$batches                 = $this->batches( 'old_key' );

		$this->assertSame( array( 1000, 1000 ), array_map( 'count', $batches ) );
		$this->assertSame( $ids, array_column( array_merge( ...$batches ), 'id' ) );
		$this->assertCount( 3, $this->database->queries, 'One list of the rows, and two reads of values.' );
	}

	/**
	 * A key with very many values is listed in several queries, also without a gap or a repetition.
	 *
	 * @return void
	 */
	public function test_very_many_values_are_listed_in_steps(): void {
		$product = $this->database->add_test_post();

		$this->database->query( "INSERT INTO wp_postmeta (post_id, meta_key, meta_value) WITH RECURSIVE numbers(number) AS (SELECT 1 UNION ALL SELECT number + 1 FROM numbers WHERE number < 20001) SELECT {$product}, 'old_key', number FROM numbers" );

		$this->database->queries = array();
		$batches                 = $this->batches( 'old_key' );

		$this->assertSame( array( ...array_fill( 0, 20, 1000 ), 1 ), array_map( 'count', $batches ) );
		$this->assertSame( array_map( 'strval', range( 1, 20001 ) ), array_column( array_merge( ...$batches ), 'value' ) );
		$this->assertCount( 23, $this->database->queries, 'Two lists of rows, and 21 reads of values.' );
	}

	/**
	 * Values are read together up to 1 MB; a larger one is read alone.
	 *
	 * @return void
	 */
	public function test_values_are_split_by_size(): void {
		$row = static fn ( int $meta_id, int $bytes ): array => array( 'meta_id' => (string) $meta_id, 'bytes' => (string) $bytes );

		$this->assertSame( array(), es_optimizer_meta_split_by_size( array() ) );
		$this->assertSame( array( array( 1, 2 ), array( 3 ) ), es_optimizer_meta_split_by_size( array( $row( 1, 524288 ), $row( 2, 524288 ), $row( 3, 1 ) ) ), 'Exactly 1 MB still fits.' );
		$this->assertSame( array( array( 1 ), array( 2 ), array( 3, 4 ) ), es_optimizer_meta_split_by_size( array( $row( 1, 5 ), $row( 2, 2000000 ), $row( 3, 5 ), $row( 4, 1048571 ) ) ) );
		$this->assertSame( array( array( 1 ), array( 2 ) ), es_optimizer_meta_split_by_size( array( $row( 1, 1048576 ), array( 'meta_id' => '2', 'bytes' => '1' ) ) ) );
		$this->assertSame( array( array( 7, 0 ) ), es_optimizer_meta_split_by_size( array( array( 'meta_id' => '7', 'bytes' => null ), 'bad', array() ) ), 'A NULL value has no size.' );

		$product = $this->database->add_test_post();
		$this->database->add_test_meta( $product, 'old_key', str_repeat( 'é', 400000 ) );
		$this->database->add_test_meta( $product, 'old_key', str_repeat( 'é', 400000 ) );
		$this->assertCount( 2, $this->batches( 'old_key' ), 'Sizes are bytes, not characters.' );
	}

	/**
	 * A read that fails ends with null and reads no more.
	 *
	 * @return void
	 */
	public function test_a_failed_read_is_no_empty_result(): void {
		$product = $this->database->add_test_post();
		$this->database->add_test_meta( $product, 'old_key', str_repeat( 'a', 800000 ) );
		$this->database->add_test_meta( $product, 'old_key', str_repeat( 'b', 800000 ) );
		$this->assertCount( 2, $this->batches( 'old_key' ) );

		$this->database->failing = array( 'LENGTH(' );
		$this->assertSame( array( null ), $this->batches( 'old_key' ) );

		$this->database->failing = array( 'meta_id IN' );
		$this->assertSame( array( null ), $this->batches( 'old_key' ), 'The second group is not read after the first one failed.' );
	}

	/**
	 * The file puts back exactly the values that were there.
	 *
	 * @return void
	 */
	public function test_file_restores_every_value(): void {
		$product = $this->database->add_test_post();
		$other   = $this->database->add_test_post();
		$values  = array( "it's 100% \"quoted\"\n-- not a comment; DROP TABLE x;", null, '', 'a:1:{s:3:"a%s";s:2:"é";}', '0' );

		foreach ( $values as $index => $value ) {
			$this->database->add_test_meta( 0 === $index % 2 ? $product : $other, 'old_key', $value );
		}

		$this->database->add_test_meta( $product, "odd'key%", 'x' );
		$this->database->add_test_meta( $product, 'kept', 'not exported' );
		$export = $this->export( array( 'old_key', "odd'key%", 'empty_key' ) );

		$this->assertStringStartsWith( '-- EngineScript Site Optimizer: post meta of the post type "product"' . "\n", $export['file'] );
		$this->assertStringContainsString( '-- A value that is still there, or was already put back, is left as it is.', $export['file'] );
		$this->assertStringContainsString( 'INSERT IGNORE INTO `wp_postmeta` (`meta_id`, `post_id`, `meta_key`, `meta_value`) VALUES', $export['file'] );
		$this->assertStringEndsWith( "\n-- Complete: 6 values.\n", $export['file'] );
		$this->assertSame( array( 'old_key', "odd'key%", 'empty_key' ), array_keys( $export['digests'] ) );
		$this->assertSame( hash( 'sha256', '' ), $export['digests']['empty_key'] );

		$copy = new Es_Optimizer_Test_Sqlite();
		$copy->import( $export['file'] );
		$exported = array_values( array_filter( $this->database->meta_lines(), static fn ( string $line ): bool => ! str_contains( $line, '|kept|' ) ) );
		$this->assertSame( $exported, $copy->meta_lines() );
		$copy->import( $export['file'] );
		$this->assertSame( $exported, $copy->meta_lines(), 'A second import adds nothing.' );
	}

	/**
	 * A file that could not be read to the end says so, and gives no digests to delete by.
	 *
	 * @return void
	 */
	public function test_file_that_is_not_complete(): void {
		$this->database->add_test_meta( $this->database->add_test_post(), 'old_key', 'one' );
		$this->database->failing = array( 'meta_id IN' );
		$export                  = $this->export( array( 'old_key' ) );

		$this->assertNull( $export['digests'] );
		$this->assertStringEndsWith( "\n-- Not complete: the database could not be read.\n", $export['file'] );
		$this->assertStringNotContainsString( '-- Complete', $export['file'] );
	}

	/**
	 * The digest changes with every part of a row, and does not take one row for another.
	 *
	 * @return void
	 */
	public function test_digest_covers_the_whole_row(): void {
		$digest  = static function ( array ...$rows ): string {
			$context = hash_init( 'sha256' );
			foreach ( $rows as $row ) {
				es_optimizer_meta_digest_row( $context, $row );
			}
			return hash_final( $context );
		};
		$row     = array( 'id' => 1, 'post' => 2, 'value' => 'ab' );
		$digests = array(
			$digest( $row ),
			$digest( array( 'id' => 12 ) + $row ),
			$digest( array( 'post' => 3 ) + $row ),
			$digest( array( 'value' => 'ac' ) + $row ),
			$digest( array( 'value' => '' ) + $row ),
			$digest( array( 'value' => null ) + $row ),
			$digest( $row, $row ),
			$digest( array( 'value' => 'ab1|2|2|ab' ) + $row ),
		);

		$this->assertSame( $digests, array_values( array_unique( $digests ) ) );
		$this->assertSame( hash( 'sha256', '1|2|2|ab1|2|null|' ), $digest( $row, array( 'value' => null ) + $row ) );
	}

	/**
	 * Exactly the downloaded values are deleted, and the caches that hold them are cleared.
	 *
	 * @return void
	 */
	public function test_downloaded_values_are_deleted(): void {
		$product = $this->database->add_test_post();
		$second  = $this->database->add_test_post();
		$article = $this->database->add_test_post( 'post' );
		$this->database->add_test_meta( $product, 'old_key', 'one' );
		$this->database->add_test_meta( $product, 'old_key', 'two' );
		$this->database->add_test_meta( $second, 'old_key', 'three' );
		$this->database->add_test_meta( $second, 'gone_key', 'four' );
		$this->database->add_test_meta( $second, 'OLD_KEY', 'other case' );
		$this->database->add_test_meta( $article, 'old_key', 'other type' );
		$this->database->add_test_meta( $product, 'kept', 'not selected' );
		$this->not_in_code( array( 'old_key', 'gone_key', 'kept' ) );
		$before = $this->database->meta_lines();
		$file   = $this->download( array( 'old_key', 'gone_key' ) );

		$this->assertSame( array( 'changed' => array( 'old_key', 'gone_key' ), 'skipped' => array(), 'values' => 4 ), es_optimizer_meta_delete_leftovers( 'product', array( 'old_key', 'gone_key' ) ) );
		$left = array( "{$second}|OLD_KEY|other case", "{$article}|old_key|other type", "{$product}|kept|not selected" );
		$this->assertSame( $left, $this->database->meta_lines() );
		$this->assertSame( array( "post_meta:{$product}", "post_meta:{$second}", "post_meta:{$second}", 'options:es_optimizer_history' ), $GLOBALS['es_optimizer_test']['cache_deleted'] );
		$this->assertSame( array( array( 'postmeta_delete', 2, array( 'old_key', 'gone_key' ), 'product' ) ), self::history() );
		$this->assertSame( 2, $GLOBALS['es_optimizer_test']['posts_changed'] );

		$this->database->import( $file );
		$this->assertSame( $before, $this->database->meta_lines(), 'The file puts everything back, in its old place.' );
	}

	/**
	 * A key with more than 1,000 values is deleted completely.
	 *
	 * @return void
	 */
	public function test_many_values_are_deleted(): void {
		$product = $this->database->add_test_post();
		foreach ( range( 1, 1500 ) as $number ) {
			$this->database->add_test_meta( $product, 'old_key', (string) $number );
		}
		$this->not_in_code( array( 'old_key' ) );
		$this->download( array( 'old_key' ) );

		$this->assertSame( 1500, es_optimizer_meta_delete_leftovers( 'product', array( 'old_key' ) )['values'] );
		$this->assertSame( array(), $this->database->meta_lines() );
	}

	/**
	 * When one key has changed since the download, none is deleted.
	 *
	 * @param callable(Es_Optimizer_Test_Sqlite, int, int): void $change What happens after the download: receives the database, the post, and the ID of its value.
	 * @return void
	 */
	#[DataProvider( 'changeProvider' )]
	public function test_one_changed_key_holds_back_all( callable $change ): void {
		$product = $this->database->add_test_post();
		$second  = $this->database->add_test_post();
		$meta    = $this->database->add_test_meta( $product, 'old_key', 'one' );
		$this->database->add_test_meta( $second, 'old_key', 'two' );
		$this->database->add_test_meta( $product, 'gone_key', 'three' );
		$this->database->add_test_meta( $second, 'last_key', 'four' );
		$this->not_in_code( array( 'old_key', 'gone_key', 'last_key' ) );
		$this->download( array( 'gone_key', 'old_key', 'last_key' ) );
		$change( $this->database, $product, $meta );
		$before = $this->database->meta_lines();

		$this->assertSame(
			array( 'changed' => array(), 'skipped' => array( 'changed_since' => 1, 'held_back' => 2 ), 'values' => 0 ),
			es_optimizer_meta_delete_leftovers( 'product', array( 'gone_key', 'old_key', 'last_key' ) )
		);
		$this->assertSame( $before, $this->database->meta_lines() );
	}

	/**
	 * Provide the ways in which a value can change after the download.
	 *
	 * @return array<string, array{0: callable(Es_Optimizer_Test_Sqlite, int, int): void}>
	 */
	public static function changeProvider(): array {
		return array(
			'updated'                   => array(
				static function ( Es_Optimizer_Test_Sqlite $database, int $post, int $meta ): void {
					unset( $post );
					$database->query( "UPDATE wp_postmeta SET meta_value = 'newer' WHERE meta_id = {$meta}" );
				},
			),
			'removed and added again'   => array(
				static function ( Es_Optimizer_Test_Sqlite $database, int $post, int $meta ): void {
					$database->query( "DELETE FROM wp_postmeta WHERE meta_id = {$meta}" );
					$database->add_test_meta( $post, 'old_key', 'newer' );
				},
			),
			'one more value'            => array(
				static function ( Es_Optimizer_Test_Sqlite $database, int $post, int $meta ): void {
					unset( $meta );
					$database->add_test_meta( $post, 'old_key', 'newer' );
				},
			),
		);
	}

	/**
	 * The file never adds a second copy: not of a value that has a newer one by now, and not of a value that is still there.
	 *
	 * @return void
	 */
	public function test_import_leaves_values_that_are_there(): void {
		$product = $this->database->add_test_post();
		$second  = $this->database->add_test_post();
		$meta    = $this->database->add_test_meta( $product, 'old_key', 'one' );
		$this->database->add_test_meta( $second, 'old_key', 'two' );
		$this->database->add_test_meta( $product, 'gone_key', 'three' );
		$file = $this->export( array( 'old_key', 'gone_key' ) )['file'];

		$this->database->query( "UPDATE wp_postmeta SET meta_value = 'newer' WHERE meta_id = {$meta}" );
		$before = $this->database->meta_lines();
		$this->database->import( $file );
		$this->assertSame( $before, $this->database->meta_lines(), 'Nothing was deleted, so nothing is put back.' );

		$this->database->query( "DELETE FROM wp_postmeta WHERE meta_value IN ('two', 'three')" );
		$this->assertSame( array( "{$product}|old_key|newer" ), $this->database->meta_lines() );
		$this->database->import( $file );
		$this->assertSame( $before, $this->database->meta_lines(), 'Only the deleted values are put back.' );
	}

	/**
	 * A value that changes between the check and the deletion stays, and the file does not put the old one beside it.
	 *
	 * @return void
	 */
	public function test_a_change_after_the_check_is_kept(): void {
		$product = $this->database->add_test_post();
		$this->database->add_test_meta( $product, 'old_key', 'one' );
		$this->database->add_test_meta( $product, 'gone_key', 'two' );
		$this->not_in_code( array( 'old_key', 'gone_key' ) );
		$file                   = $this->download( array( 'old_key', 'gone_key' ) );
		$this->database->before = function ( string $query ): void {
			if ( str_starts_with( $query, 'DELETE' ) ) {
				$this->database->before = null;
				$this->database->query( "UPDATE wp_postmeta SET meta_value = 'newer' WHERE meta_key = 'gone_key'" );
			}
		};

		$this->assertSame( array( 'changed' => array( 'old_key' ), 'skipped' => array( 'changed_since' => 1 ), 'values' => 1 ), es_optimizer_meta_delete_leftovers( 'product', array( 'old_key', 'gone_key' ) ) );
		$this->assertSame( array( "{$product}|gone_key|newer" ), $this->database->meta_lines() );
		$this->database->import( $file );
		$this->assertSame( array( "{$product}|old_key|one", "{$product}|gone_key|newer" ), $this->database->meta_lines() );
	}

	/**
	 * Nothing is deleted that code has, that was not downloaded, or that has changed since.
	 *
	 * @return void
	 */
	public function test_other_values_are_not_deleted(): void {
		$product = $this->database->add_test_post();
		foreach ( array( 'changed_key', 'more_key', 'fewer_key', 'unsaved_key', 'used_key', '_price' ) as $key ) {
			$this->database->add_test_meta( $product, $key, 'one' );
		}
		$this->not_in_code( array( 'changed_key', 'more_key', 'fewer_key', 'unsaved_key', '_price' ) );
		$this->download( array( 'changed_key', 'more_key', 'fewer_key', 'used_key', '_price' ) );
		$this->database->query( "UPDATE wp_postmeta SET meta_value = 'two' WHERE meta_key = 'changed_key'" );
		$this->database->query( "DELETE FROM wp_postmeta WHERE meta_key = 'fewer_key'" );
		$this->database->add_test_meta( $product, 'more_key', 'two' );
		$before = $this->database->meta_lines();

		$this->assertSame(
			array( 'changed' => array(), 'skipped' => array( 'invalid' => 1, 'changed_since' => 3, 'not_saved' => 1, 'not_leftover' => 2 ), 'values' => 0 ),
			es_optimizer_meta_delete_leftovers( 'product', array( 'changed_key', 'more_key', 'fewer_key', 'unsaved_key', 'used_key', '_price', 7 ) )
		);
		$this->assertSame( $before, $this->database->meta_lines() );
		$this->assertArrayNotHasKey( 'posts_changed', $GLOBALS['es_optimizer_test'] );
	}

	/**
	 * A value that is added while the key is being deleted stays.
	 *
	 * @return void
	 */
	public function test_a_value_added_meanwhile_stays(): void {
		$product = $this->database->add_test_post();
		$this->database->add_test_meta( $product, 'old_key', 'one' );
		$this->not_in_code( array( 'old_key' ) );
		$this->download( array( 'old_key' ) );
		$this->database->before = function ( string $query ) use ( $product ): void {
			if ( str_starts_with( $query, 'DELETE' ) ) {
				$this->database->before = null;
				$this->database->add_test_meta( $product, 'old_key', 'meanwhile' );
			}
		};

		$this->assertSame( 1, es_optimizer_meta_delete_leftovers( 'product', array( 'old_key' ) )['values'] );
		$this->assertSame( array( "{$product}|old_key|meanwhile" ), $this->database->meta_lines() );
	}

	/**
	 * When the time is over before every key was checked, none is deleted.
	 *
	 * @return void
	 */
	public function test_check_stops_at_its_time_limit(): void {
		$product = $this->database->add_test_post();
		$this->database->add_test_meta( $product, 'old_key', 'one' );
		$this->database->add_test_meta( $product, 'gone_key', 'two' );
		$this->not_in_code( array( 'old_key', 'gone_key' ) );
		$this->download( array( 'old_key', 'gone_key' ) );

		$this->assertSame( array( 'changed' => array(), 'skipped' => array( 'out_of_time' => 2 ), 'values' => 0 ), es_optimizer_meta_delete_leftovers( 'product', array( 'old_key', 'gone_key' ), -1.0 ) );
		$this->assertCount( 2, $this->database->meta_lines() );

		$reads                  = 0;
		$this->database->before = static function ( string $query ) use ( &$reads ): void {
			if ( str_starts_with( $query, 'SELECT pm.meta_id' ) && 1 === ++$reads ) {
				usleep( 120000 );
			}
		};
		$this->assertSame( array( 'changed' => array(), 'skipped' => array( 'out_of_time' => 1, 'held_back' => 1 ), 'values' => 0 ), es_optimizer_meta_delete_leftovers( 'product', array( 'old_key', 'gone_key' ), 0.1 ), 'The first key was checked in time.' );
		$this->assertCount( 2, $this->database->meta_lines() );
		$this->database->before = null;
		$this->assertSame( 2, es_optimizer_meta_delete_leftovers( 'product', array( 'old_key', 'gone_key' ) )['values'] );
	}

	/**
	 * A database that refuses the read or the deletion is reported, not taken for success.
	 *
	 * @return void
	 */
	public function test_a_refused_deletion_is_reported(): void {
		$this->database->add_test_meta( $this->database->add_test_post(), 'old_key', 'one' );
		$this->not_in_code( array( 'old_key' ) );
		$this->download( array( 'old_key' ) );

		foreach ( array( 'SELECT pm.meta_id', 'DELETE' ) as $failing ) {
			$this->database->failing = array( $failing );
			$this->assertSame( array( 'changed' => array(), 'skipped' => array( 'delete_failed' => 1 ), 'values' => 0 ), es_optimizer_meta_delete_leftovers( 'product', array( 'old_key' ) ), $failing );
		}

		$this->database->failing = array();
		$this->assertCount( 1, $this->database->meta_lines() );
		unset( $GLOBALS['wpdb'] );
		$this->assertSame( 'delete_failed', es_optimizer_meta_delete_key( 'product', 'old_key', '' ) );
	}

	/**
	 * The confirmation shows how many values a key has, their size, and the start of the newest one.
	 *
	 * @return void
	 */
	public function test_details_of_a_key(): void {
		$product = $this->database->add_test_post();
		$this->database->add_test_meta( $product, 'old_key', 'é' );
		$this->database->add_test_meta( $product, 'old_key', str_repeat( 'y', 150 ) );
		$this->database->add_test_meta( $product, 'OLD_KEY', 'other case' );
		$this->database->add_test_meta( $this->database->add_test_post( 'product', 'auto-draft' ), 'old_key', 'draft' );
		$this->database->add_test_meta( $product, 'empty_key', '' );

		$this->assertSame( array( 'values' => 2, 'bytes' => 152, 'newest' => str_repeat( 'y', 100 ) . " (post {$product})" ), es_optimizer_meta_get_key_details( $this->database, 'product', 'old_key' ) );
		$this->assertSame( array( 'values' => 1, 'bytes' => 0, 'newest' => "Empty (post {$product})" ), es_optimizer_meta_get_key_details( $this->database, 'product', 'empty_key' ) );
		$this->assertSame( array( 'values' => 0, 'bytes' => 0, 'newest' => 'Empty (post 0)' ), es_optimizer_meta_get_key_details( $this->database, 'product', 'none' ) );
	}

	/**
	 * A quoted name in a setting, in content, or in other meta is a hint that the key is in use; a word in a text is not.
	 *
	 * @return void
	 */
	public function test_mentions_elsewhere_in_the_database(): void {
		$product = $this->database->add_test_post( 'product', 'publish', 'The old_key is a word here.' );
		$this->database->add_test_meta( $product, 'old_key', '"old_key"' );
		$this->database->add_test_post( 'revision', 'inherit', '"old_key"', 'old_key' );
		$this->database->add_test_option( '_transient_x', '"old_key"' );
		$this->database->add_test_option( '_site_transient_x', '"old_key"' );
		$this->database->add_test_option( 'es_optimizer_meta_writes', '"old_key"' );
		$this->database->add_test_option( 'similar', '"oldXkey"' );
		foreach ( array( '"old_keys', 'very_old_key"', "'old_keys", "very_old_key'", 'very_old_key\\"' ) as $number => $longer ) {
			$this->database->add_test_option( 'longer_' . $number, $longer );
		}
		$this->assertSame( '', es_optimizer_meta_find_mention( $this->database, 'old_key' ), 'Its own values, revisions, caches, longer names, and this plugin do not count, and "_" is no wildcard.' );

		$meta = $this->database->add_test_meta( $product, '_builder', '[{\"field\":\"old_key\"}]' );
		$this->assertSame( "The meta key _builder of post {$product}", es_optimizer_meta_find_mention( $this->database, 'old_key' ) );
		$this->database->query( "DELETE FROM wp_postmeta WHERE meta_id = {$meta}" );

		foreach ( array( '<!-- wp:x {"key":"old_key"} -->', "[show field='old_key']" ) as $content ) {
			$post = $this->database->add_test_post( 'page', 'publish', $content );
			$this->assertSame( "The content of post {$post}", es_optimizer_meta_find_mention( $this->database, 'old_key' ) );
			$this->database->query( "DELETE FROM wp_posts WHERE ID = {$post}" );
		}

		$field = $this->database->add_test_post( 'custom-field', 'publish', '', 'old_key' );
		$this->assertSame( "The content of post {$field}", es_optimizer_meta_find_mention( $this->database, 'old_key' ), 'Field plugins name a post after the key.' );

		$this->database->add_test_option( 'grid_settings', 'a:1:{i:0;s:7:"old_key";}' );
		$this->assertSame( 'The option grid_settings', es_optimizer_meta_find_mention( $this->database, 'old_key' ) );
	}

	/**
	 * The delete button deletes nothing: it leads to the confirmation, or says why no key can be deleted.
	 *
	 * @return void
	 */
	public function test_delete_button_asks_first(): void {
		$this->database->add_test_meta( $this->database->add_test_post(), 'old_key', 'one' );
		$this->not_in_code( array( 'old_key' ) );
		$this->post( 'delete', array( 'old_key', '_price' ) );
		$this->assertNull( es_optimizer_meta_process_request() );
		$this->assertCount( 1, $this->database->meta_lines() );
		$this->assertSame( array( 'post_type' => 'product', 'keys' => array( 'old_key' ), 'refused' => false ), es_optimizer_meta_read_selection() );

		foreach ( array( 'delete', 'delete_export', 'delete_confirmed' ) as $action ) {
			$this->post( $action, array( '_price', 'unsearched', 7 ) );
			$this->assertSame(
				array( 'page' => 'es-optimizer-settings', 'tab' => 'postmeta', 'es_post_type' => 'product', 'view' => 'leftover', 'es_action' => 'delete', 'es_changed' => '0', 'es_skipped_invalid' => '1', 'es_skipped_not_leftover' => '2' ),
				$this->query_of( es_optimizer_meta_process_request() ),
				$action
			);
		}

		$this->post( 'delete', array( 'old_key' ), array() );
		$_POST['es_post_type'] = 'gone';
		$this->assertSame( 'unknown_type', $this->query_of( es_optimizer_meta_process_request() )['es_notice'] );
	}

	/**
	 * Without the box, or without a download of every key, the page asks again and nothing is deleted.
	 *
	 * @return void
	 */
	public function test_deletion_needs_the_download_and_the_box(): void {
		$product = $this->database->add_test_post();
		$this->database->add_test_meta( $product, 'old_key', 'one' );
		$this->database->add_test_meta( $product, 'gone_key', 'two' );
		$this->not_in_code( array( 'old_key', 'gone_key' ) );

		$this->post( 'delete_confirmed', array( 'old_key' ), array( 'confirm_saved' => '1' ) );
		$this->assertNull( es_optimizer_meta_process_request(), 'Not downloaded.' );
		$this->assertTrue( es_optimizer_meta_read_selection()['refused'] );

		$this->download( array( 'old_key' ) );
		$this->post( 'delete_confirmed', array( 'old_key' ) );
		$this->assertNull( es_optimizer_meta_process_request(), 'The box is not ticked.' );
		$this->post( 'delete_confirmed', array( 'old_key' ), array( 'confirm_saved' => 'yes' ) );
		$this->assertNull( es_optimizer_meta_process_request(), 'Only "1" is the box.' );
		$this->post( 'delete_confirmed', array( 'old_key', 'gone_key' ), array( 'confirm_saved' => '1' ) );
		$this->assertNull( es_optimizer_meta_process_request(), 'One key was not downloaded.' );
		$this->download( array( 'old_key', 'gone_key' ) );
		$this->post( 'delete_confirmed', array( 'old_key' ), array( 'confirm_saved' => '1' ) );
		$this->assertNull( es_optimizer_meta_process_request(), 'The file holds a key that would not be deleted.' );
		$this->assertCount( 2, $this->database->meta_lines() );
		$this->assertArrayNotHasKey( 'requests', $GLOBALS['es_optimizer_test'] );
	}

	/**
	 * After a refused deletion the download no longer counts, and the result says what to do.
	 *
	 * @return void
	 */
	public function test_refused_deletion_needs_a_new_download(): void {
		$product = $this->database->add_test_post();
		$this->database->add_test_meta( $product, 'old_key', 'one' );
		$this->database->add_test_meta( $product, 'gone_key', 'two' );
		$this->not_in_code( array( 'old_key', 'gone_key' ) );
		$this->download( array( 'old_key', 'gone_key' ) );
		$this->database->query( "UPDATE wp_postmeta SET meta_value = 'newer' WHERE meta_key = 'old_key'" );
		$this->post( 'delete_confirmed', array( 'old_key', 'gone_key' ), array( 'confirm_saved' => '1' ) );

		$args = $this->query_of( es_optimizer_meta_process_request() );
		$this->assertSame( array( '0', 'none', '0', '1', '1' ), array( $args['es_changed'], $args['es_check'], $args['es_values'], $args['es_skipped_changed_since'], $args['es_skipped_held_back'] ) );
		$this->assertCount( 2, $this->database->meta_lines() );
		$this->assertArrayNotHasKey( 'requests', $GLOBALS['es_optimizer_test'], 'Nothing changed, so there is nothing to check.' );
		$this->assertSame( array(), es_optimizer_leftovers_get_record( ES_SITE_OPTIMIZER_META_EXPORT_TRANSIENT, 'product' )['digests'] );

		$_GET = $args;
		$this->assertSame(
			array(
				'lines' => array( '1 key was not deleted: its values have changed since you downloaded them. Download them again.', '1 other key was not deleted either: the file you downloaded has to hold exactly what is deleted. Select it again to download and delete it.' ),
				'type'  => 'warning',
			),
			es_optimizer_meta_get_result_lines( (array) es_optimizer_meta_read_result() )
		);

		$this->assertNull( es_optimizer_meta_process_request(), 'It asks for a new download first.' );
		$this->download( array( 'old_key', 'gone_key' ) );
		$this->assertSame( '2', $this->query_of( es_optimizer_meta_process_request() )['es_changed'] );
		$this->assertSame( array(), $this->database->meta_lines() );
		$this->assertSame( array( 'old_key', 'gone_key' ), array_keys( es_optimizer_leftovers_get_record( ES_SITE_OPTIMIZER_META_EXPORT_TRANSIENT, 'product' )['digests'] ), 'After a deletion the record is kept.' );
	}

	/**
	 * A confirmed deletion scans the post type again, checks the site, and reports the number of values.
	 *
	 * @return void
	 */
	public function test_confirmed_deletion(): void {
		$product = $this->database->add_test_post();
		$this->database->add_test_meta( $product, 'old_key', 'one' );
		$this->database->add_test_meta( $product, 'old_key', 'two' );
		$this->not_in_code( array( 'old_key', 'gone_key' ) );
		$this->download( array( 'old_key' ) );
		$GLOBALS['es_optimizer_test']['http'] = static fn (): int => 500;
		$this->post( 'delete_confirmed', array( 'old_key' ), array( 'confirm_saved' => '1' ) );

		$args = $this->query_of( es_optimizer_meta_process_request() );
		$this->assertSame( array( 'page' => 'es-optimizer-settings', 'tab' => 'postmeta', 'es_post_type' => 'product', 'view' => 'leftover', 'es_action' => 'delete', 'es_changed' => '1', 'es_check' => 'failed', 'es_values' => '2' ), $args );
		$this->assertSame( array(), $this->database->meta_lines() );
		$this->assertSame( array(), es_optimizer_meta_get_scan( 'product' )['keys'], 'Scanned again.' );

		$_GET = $args;
		$this->assertSame(
			array(
				'lines' => array( '1 meta key was deleted from the posts of this type. Values deleted: 2.', 'After the deletion, a page answered with a server error. If it loaded before, import the file you downloaded to put the values back.' ),
				'type'  => 'error',
			),
			es_optimizer_meta_get_result_lines( (array) es_optimizer_meta_read_result() )
		);

		$requests = count( $GLOBALS['es_optimizer_test']['requests'] );
		$this->download( array( 'gone_key' ) );
		$this->post( 'delete_confirmed', array( 'gone_key' ), array( 'confirm_saved' => '1' ) );
		$args = $this->query_of( es_optimizer_meta_process_request() );
		$this->assertSame( array( '1', 'none', '0' ), array( $args['es_changed'], $args['es_check'], $args['es_values'] ), 'No value was left to delete.' );
		$this->assertCount( $requests, $GLOBALS['es_optimizer_test']['requests'] );
	}

	/**
	 * The page is a confirmation only after its own form, with a valid nonce.
	 *
	 * @return void
	 */
	public function test_selection_is_read_from_the_form_only(): void {
		$none = array( 'post_type' => '', 'keys' => array(), 'refused' => false );
		$this->not_in_code( array( 'old_key' ) );

		$this->assertSame( $none, es_optimizer_meta_read_selection() );
		$this->assertArrayNotHasKey( 'nonce_checked', $GLOBALS['es_optimizer_test'], 'Opening the page needs no nonce.' );
		$this->post( 'block', array( 'old_key' ) );
		$this->assertSame( $none, es_optimizer_meta_read_selection() );

		$this->post( 'delete', array( 'old_key' ) );
		$GLOBALS['es_optimizer_test']['nonce_ok'] = false;
		$this->expectException( Es_Optimizer_Test_Die::class );
		es_optimizer_meta_read_selection();
	}

	/**
	 * The confirmation takes the place of the lists, and shows each key with its values and mentions.
	 *
	 * @return void
	 */
	public function test_confirmation_page(): void {
		$product = $this->database->add_test_post();
		$this->database->add_test_meta( $product, 'old_key', '<b>one</b>' );
		$this->database->add_test_meta( $product, 'a&amp;b', 'two' );
		$this->database->add_test_option( 'grid_settings', '"old_key"' );
		$this->not_in_code( array( 'old_key', 'a&amp;b' ) );
		$this->post( 'delete', array( 'old_key', 'a&amp;b' ) );
		$_GET = array( 'page' => 'es-optimizer-settings', 'tab' => 'postmeta', 'es_post_type' => 'product', 'view' => 'leftover' );
		$page = $this->capture( 'es_optimizer_settings_page' );

		$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">Delete 2 meta keys from Products?</h2>', $page );
		$this->assertStringContainsString( '<td class="column-key column-primary"><code>a&amp;amp;b</code>', $page );
		$this->assertStringContainsString( '<td class="column-newest" data-colname="Newest value">&lt;b&gt;one&lt;/b&gt; (post ' . $product . ')</td><td class="column-mention" data-colname="Name also stored in">The option grid_settings</td>', $page );
		$this->assertStringContainsString( '<td class="column-mention" data-colname="Name also stored in">–</td>', $page );
		$this->assertStringContainsString( '<td class="column-posts" data-colname="Values">1</td><td class="column-size" data-colname="Size">10 B</td>', $page );
		$this->assert_cells_name_their_columns( $page );
		$this->assertStringContainsString( 'name="es_optimizer_meta_action" value="delete_export"', $page );
		$this->assertStringContainsString( 'name="meta_keys[]" value="a&amp;amp;b"', $page );
		$this->assertSame( 2, substr_count( $page, 'name="es_post_type" value="product"' ), 'Both steps say which post type it is.' );
		$this->assertStringContainsString( '<p>A name that is also stored elsewhere may still be in use: look there before you delete its values.</p>', $page );
		$this->assertMatchesRegularExpression( '/<form method="post" action="[^"]*es_post_type=product&amp;view=leftover"/', $page );
		$this->assertStringNotContainsString( 'You downloaded these values', $page );
		$this->assertStringNotContainsString( 'Meta key lists', $page, 'The lists are not shown.' );

		$this->download( array( 'old_key', 'a&amp;b' ) );
		$this->post( 'delete_confirmed', array( 'old_key', 'a&amp;b' ) );
		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'You downloaded these values on ', $page );
		$this->assertStringContainsString( 'Nothing was deleted. Download the values first', $page );
	}

	/**
	 * The "Left behind" list shows the keys with a delete button, and searches for the next ones without leaving the list.
	 *
	 * @return void
	 */
	public function test_left_behind_list(): void {
		$product = $this->database->add_test_post();
		foreach ( array( 'old_key', 'used_key', '_price', 'open_key' ) as $key ) {
			$this->database->add_test_meta( $product, $key, 'one' );
		}
		es_optimizer_meta_rescan( 'product' );
		$this->not_in_code( array( 'old_key' ) );
		$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_AUTOLOAD_CODE_TRANSIENT ]['results']['used_key'] = array( 'found' => array( 'core:wp-admin' ), 'searched' => true );

		$_GET = array( 'page' => 'es-optimizer-settings', 'tab' => 'postmeta', 'es_post_type' => 'product', 'view' => 'leftover' );
		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'class="current" aria-current="page">Left behind (1)</a></li>' . "\n" . '</ul>', $page );
		$this->assertSame( 1, substr_count( $page, 'name="meta_keys[]"' ) );
		$this->assertStringContainsString( 'name="meta_keys[]" value="old_key"', $page );
		$this->assertStringContainsString( 'name="es_optimizer_meta_action" value="delete"', $page );
		$this->assert_button_above_and_below( 'value="Delete the values of the selected keys"', $page );
		$this->assertStringContainsString( 'for the next 1 name"', $page, 'open_key: a locked key and a found one need no search.' );
		$this->assertStringNotContainsString( 'confirm_active', $page );
		$this->assertStringNotContainsString( 'for the keys on this page', $page );

		$_GET['es_find'] = 'nonce-es_optimizer_meta_find';
		$page            = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'were searched for these names.', $page );
		$this->assertStringContainsString( 'aria-current="page">Left behind (2)</a>', $page );
		$this->assertStringContainsString( 'name="meta_keys[]" value="open_key"', $page );
		$this->assertStringContainsString( 'Every name has been searched for.', $page );

		$_GET = array( 'page' => 'es-optimizer-settings', 'tab' => 'postmeta', 'es_post_type' => 'post', 'view' => 'leftover' );
		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'No key is known to be left behind.', $page );
		$this->assertStringContainsString( 'Page 1 of 1 (0 keys).', $page );
		$this->assertStringNotContainsString( 'Delete the values of the selected keys', $page, 'An empty list has no button.' );
		$this->assertSame( array( 'secondary' ), array_values( array_unique( $GLOBALS['es_optimizer_test']['buttons']['Delete the values of the selected keys'] ) ), 'It only leads to the confirmation.' );
	}

	/**
	 * One request searches for at most 100 names, the rest wait for the next one, and a long list is paged.
	 *
	 * @return void
	 */
	public function test_one_search_takes_the_next_names(): void {
		$product = $this->database->add_test_post();
		foreach ( range( 1, ES_SITE_OPTIMIZER_AUTOLOAD_MAX_CHANGES + 1 ) as $number ) {
			$this->database->add_test_meta( $product, sprintf( 'open_%03d', $number ), 'x' );
		}
		es_optimizer_meta_rescan( 'product' );

		$_GET = array( 'page' => 'es-optimizer-settings', 'tab' => 'postmeta', 'es_post_type' => 'product', 'view' => 'leftover', 'es_find' => 'nonce-es_optimizer_meta_find' );
		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'aria-current="page">Left behind (100)</a>', $page );
		$this->assertStringContainsString( 'for the next 1 name"', $page );
		$this->assertStringContainsString( 'name="paged" value="1"', $page, 'The next search shows the first page.' );
		$this->assertSame( 3, substr_count( $page, 'name="page" value="es-optimizer-settings"' ), 'The choice of post type, the key search, and the code search come back to this page.' );
		$this->assertStringContainsString( 'id="es-optimizer-meta-search"', $page );
		$this->assertStringContainsString( 'Page 1 of 1 (100 keys).', $page );

		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'aria-current="page">Left behind (101)</a>', $page );
		$this->assertStringContainsString( 'Page 1 of 2 (101 keys).', $page );
	}
}
