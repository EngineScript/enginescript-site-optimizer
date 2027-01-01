<?php
/**
 * Tests for includes/coupons.php: the query that finds used-up coupons, the check before
 * each removal, the removal itself, and the "delete all" job with its batches and lock.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises the Used Coupons data layer with the doubles from the bootstrap.
 */
final class CouponsTest extends EsOptimizerTestCase {

	/**
	 * Start each test with no coupons, no job, and no lock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->forget_job();
	}

	/**
	 * Remove the database double and the job after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		$this->forget_job();
		parent::tearDown();
	}

	/**
	 * Delete the job and lock options.
	 *
	 * @return void
	 */
	private function forget_job(): void {
		unset( $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ], $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION ], $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION ] );
	}

	/**
	 * Build a database double whose coupon query answers with the given rows and count.
	 *
	 * @param array<int, array<string, mixed>>|null $rows  Rows of the list query, or null for a failed read.
	 * @param mixed                                 $count Value of the count query.
	 * @return wpdb The double.
	 */
	private function database( ?array $rows = array(), mixed $count = 0 ): wpdb {
		$database          = new wpdb();
		$database->results = $rows;
		$database->var     = $count;
		$GLOBALS['wpdb']   = $database;

		return $database;
	}

	/**
	 * Build a database double that answers the list query from the coupon records, as MariaDB would:
	 * used-up or expired coupons not in the Trash, among the IDs in the query if it names any, newest first.
	 *
	 * @return wpdb The double.
	 */
	private function live_database(): wpdb {
		$database              = $this->database();
		$database->results_for = static function ( string $sql ): array {
			preg_match( '/p\.ID IN \(([\d,]+)\)/', $sql, $among );
			preg_match( '/LIMIT (\d+)(?: OFFSET (\d+))?$/', $sql, $page );
			$rows = array();

			foreach ( $GLOBALS['es_optimizer_test']['coupons'] ?? array() as $id => $coupon ) {
				$used_up = ( $coupon['limit'] ?? 0 ) > 0 && ( $coupon['count'] ?? 0 ) >= $coupon['limit'];
				$expired = isset( $coupon['expires'] ) && $coupon['expires'] < time();

				if ( ( $used_up || $expired ) && 'trash' !== ( $coupon['status'] ?? 'publish' ) && ( ! $among || in_array( (string) $id, explode( ',', $among[1] ), true ) ) ) {
					$rows[ $id ] = array(
						'id'          => (string) $id,
						'code'        => 'code' . $id,
						'status'      => 'publish',
						'date'        => '2026-01-01 10:00:00',
						'usage_limit' => (string) ( $coupon['limit'] ?? 0 ),
						'usage_count' => (string) ( $coupon['count'] ?? 0 ),
						'expires'     => (string) ( $coupon['expires'] ?? '' ),
						'last_used'   => null,
					);
				}
			}

			krsort( $rows );

			return array_slice( array_values( $rows ), (int) ( $page[2] ?? 0 ), $page ? (int) $page[1] : null );
		};
		$database->col_for     = static function ( string $sql ) use ( $database ): array {
			$database->queries[] = $sql;

			return array_column( ( $database->results_for )( $sql ), 'id' );
		};

		return $database;
	}

	/**
	 * Add coupons to the record.
	 *
	 * @param array<int, array<string, mixed>> $coupons Coupons by ID.
	 * @return void
	 */
	private function coupons( array $coupons ): void {
		$GLOBALS['es_optimizer_test']['coupons'] = $coupons;
	}

	/**
	 * Store a job, starting from a running trash job, and the coupons that matched when it started.
	 *
	 * @param array<string, mixed>  $values Values over the defaults.
	 * @param array<int, int>|null $ids    Coupon IDs, highest first; null for every coupon in the record.
	 * @return void
	 */
	private function store_job( array $values = array(), ?array $ids = null ): void {
		if ( null === $ids ) {
			$ids = array_keys( $GLOBALS['es_optimizer_test']['coupons'] ?? array() );
			rsort( $ids );
		}

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION ] = array(
			'started' => $values['started'] ?? 1700000000,
			'ids'     => implode( ',', $ids ),
		);
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ] = array_merge(
			array(
				'mode'     => 'trash',
				'filter'   => array(),
				'ceiling'  => 1000,
				'user'     => 1,
				'total'    => 3,
				'done'     => 0,
				'skipped'  => 0,
				'state'    => 'running',
				'started'  => 1700000000,
				'updated'  => 1700000000,
			),
			$values
		);
	}

	/**
	 * The filter with nothing narrowed, or with the given values.
	 *
	 * @param array<string, mixed> $values Values over the defaults.
	 * @return array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} Filter.
	 */
	private function filter( array $values = array() ): array {
		return array_merge( es_optimizer_coupons_no_filter(), $values );
	}

	public function test_the_tool_is_offered_while_woocommerce_is_loaded(): void {
		$this->assertTrue( es_optimizer_coupons_available() );
	}

	public function test_init_registers_the_batch_runner(): void {
		es_optimizer_coupons_init();

		$this->assertSame( 10, es_optimizer_test_hook_priority( ES_SITE_OPTIMIZER_COUPONS_HOOK, 'es_optimizer_coupons_run_batch' ) );
	}

	public function test_the_query_finds_used_up_or_expired_coupons_outside_the_trash_newest_first(): void {
		$database = $this->database();

		es_optimizer_coupons_find( $this->filter(), 50, 100 );
		$sql = $database->queries[0];

		$this->assertStringContainsString( 'FROM wp_posts p LEFT JOIN wp_postmeta lim ON lim.post_id = p.ID AND lim.meta_key = usage_limit LEFT JOIN wp_postmeta used ON used.post_id = p.ID AND used.meta_key = usage_count LEFT JOIN wp_postmeta expiry ON expiry.post_id = p.ID AND expiry.meta_key = date_expires', $sql );
		$this->assertStringContainsString( 'WHERE p.post_type = shop_coupon AND p.post_status NOT IN (trash, auto-draft)', $sql );
		$this->assertMatchesRegularExpression( '/AND \(\(CAST\(lim\.meta_value AS UNSIGNED\) > 0 AND CAST\(used\.meta_value AS UNSIGNED\) >= CAST\(lim\.meta_value AS UNSIGNED\)\) OR \(CAST\(expiry\.meta_value AS UNSIGNED\) > 0 AND CAST\(expiry\.meta_value AS UNSIGNED\) < (\d+)\)\)/', $sql, 'A limit of 0 means unlimited, and an expiry of 0 means none.' );
		preg_match( '/expiry\.meta_value AS UNSIGNED\) < (\d+)\)\)/', $sql, $now );
		$this->assertEqualsWithDelta( time(), (int) $now[1], 5, 'Expired means before now.' );
		$this->assertStringEndsWith( 'ORDER BY p.ID DESC LIMIT 50 OFFSET 100', $sql );
		$this->assertStringNotContainsString( '= 1', $sql );
		$this->assertStringNotContainsString( 'LIKE', $sql );
		$this->assertStringNotContainsString( 'p.ID IN', $sql );
		$this->assertStringNotContainsString( 'INNER JOIN (SELECT', $sql, 'Without the last-order filter, coupons with no order are listed too.' );
	}

	public function test_batches_and_counts_read_the_orders_only_for_the_last_order_filter(): void {
		$database          = $this->database();
		$queries           = array();
		$database->col_for = static function ( string $sql ) use ( &$queries ): array {
			$queries[] = $sql;

			return array( '9', '4', '0' );
		};
		$database->var_for = static function ( string $sql ) use ( &$queries ): string {
			$queries[] = $sql;

			return '2';
		};

		$this->assertSame( array( 9, 4 ), es_optimizer_coupons_find_ids( $this->filter(), array( 9, 7, 4 ) ) );
		$this->assertSame( 2, es_optimizer_coupons_count( $this->filter() ) );
		$this->assertStringStartsWith( 'SELECT DISTINCT p.ID FROM wp_posts p', $queries[0] );
		$this->assertStringEndsWith( 'AND p.ID IN (9,7,4) ORDER BY p.ID DESC', $queries[0] );
		$this->assertStringNotContainsString( 'woocommerce_order_items', $queries[0] );
		$this->assertStringNotContainsString( 'woocommerce_order_items', $queries[1] );

		es_optimizer_coupons_find_ids( $this->filter( array( 'last_used' => 6 ) ) );
		es_optimizer_coupons_count( $this->filter( array( 'last_used' => 6 ) ) );
		foreach ( array( $queries[2], $queries[3] ) as $sql ) {
			$this->assertStringContainsString( ' INNER JOIN (SELECT oi.order_item_name AS code, MAX(o.post_date_gmt) AS last_used FROM wp_woocommerce_order_items oi', $sql );
			$this->assertMatchesRegularExpression( '/WHERE p\.post_type = shop_coupon .* AND lu\.last_used < \d{4}-/', $sql );
		}
	}

	public function test_the_last_order_comes_from_the_posts_table_or_the_order_tables(): void {
		$database = $this->database();

		es_optimizer_coupons_find( $this->filter(), 10 );
		$this->assertStringContainsString( 'LEFT JOIN (SELECT oi.order_item_name AS code, MAX(o.post_date_gmt) AS last_used FROM wp_woocommerce_order_items oi INNER JOIN wp_posts o ON o.ID = oi.order_id WHERE oi.order_item_type = coupon GROUP BY oi.order_item_name) lu ON lu.code = p.post_title', $database->queries[0] );

		$GLOBALS['es_optimizer_test']['hpos'] = true;
		es_optimizer_coupons_find( $this->filter(), 10 );
		$this->assertStringContainsString( 'MAX(o.date_created_gmt) AS last_used FROM wp_woocommerce_order_items oi INNER JOIN wp_wc_orders o ON o.id = oi.order_id', $database->queries[1], 'With HPOS, order dates are read from WooCommerce\'s own tables.' );
	}

	public function test_the_filters_narrow_the_query_and_escape_the_search(): void {
		$database = $this->database();

		// The list, the count, and the batches share these conditions; the double records only the list query.
		es_optimizer_coupons_find(
			$this->filter(
				array(
					'one_time'   => true,
					'search'     => '50%_off',
					'prefix'     => 'gift_',
					'author'     => 9,
					'never_used' => true,
				)
			),
			20
		);
		$sql = $database->queries[0];

		$this->assertStringContainsString( 'AND CAST(lim.meta_value AS UNSIGNED) = 1', $sql );
		$this->assertStringContainsString( 'AND p.post_title LIKE %50\%\_off%', $sql, 'Wildcards in the search match only themselves.' );
		$this->assertStringContainsString( 'AND p.post_title LIKE gift\_%', $sql, 'A prefix matches the start of the code only.' );
		$this->assertStringContainsString( 'AND p.post_author = 9', $sql );
		$this->assertStringContainsString( 'AND COALESCE(CAST(used.meta_value AS UNSIGNED), 0) = 0', $sql );
	}

	public function test_the_month_filters_compare_with_that_many_months_ago(): void {
		$database = $this->database();

		es_optimizer_coupons_find(
			$this->filter(
				array(
					'expired'   => 12,
					'last_used' => 6,
				)
			),
			20
		);
		$sql = $database->queries[0];

		preg_match( '/AND CAST\(expiry\.meta_value AS UNSIGNED\) > 0 AND CAST\(expiry\.meta_value AS UNSIGNED\) < (\d+) AND/', $sql, $expired );
		$this->assertNotEmpty( $expired, $sql );
		$this->assertEqualsWithDelta( (int) strtotime( '-12 months' ), (int) $expired[1], 5 );
		preg_match( '/AND lu\.last_used < (\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})/', $sql, $used );
		$this->assertNotEmpty( $used, $sql );
		$this->assertEqualsWithDelta( (int) strtotime( '-6 months' ), (int) strtotime( $used[1] . ' UTC' ), 5, 'Order dates are compared in GMT.' );
		$this->assertStringContainsString( 'INNER JOIN (SELECT oi.order_item_name', $sql, 'A coupon with no order to date its use is left out.' );

		es_optimizer_coupons_find( $this->filter( array( 'expired' => 0 ) ), 20 );
		preg_match( '/AND CAST\(expiry\.meta_value AS UNSIGNED\) > 0 AND CAST\(expiry\.meta_value AS UNSIGNED\) < (\d+)$/', str_replace( ' ORDER BY p.ID DESC LIMIT 20 OFFSET 0', '', $database->queries[1] ), $any );
		$this->assertEqualsWithDelta( time(), (int) ( $any[1] ?? 0 ), 5, '"Expired at any time" means before now.' );
	}

	public function test_a_filter_is_read_from_form_fields_keeping_only_valid_values(): void {
		$this->assertSame(
			array(
				'one_time'   => true,
				'search'     => 'spring',
				'prefix'     => 'GIFT',
				'author'     => 4,
				'expired'    => 0,
				'last_used'  => 6,
				'never_used' => true,
			),
			es_optimizer_coupons_read_filter(
				array(
					'es_one_time'   => '1',
					'es_search'     => ' <b>spring</b> ',
					'es_prefix'     => 'GIFT',
					'es_author'     => '4',
					'es_expired'    => 'any',
					'es_last_used'  => '6',
					'es_never_used' => '1',
				)
			)
		);
		$this->assertSame(
			es_optimizer_coupons_no_filter(),
			es_optimizer_coupons_read_filter(
				array(
					'es_one_time'   => 'yes',
					'es_search'     => array( 'x' ),
					'es_author'     => '-3',
					'es_expired'    => '5',
					'es_last_used'  => '7',
					'es_never_used' => 'on',
				)
			),
			'Unknown months, negative users, and anything but "1" for a box are dropped.'
		);
		$this->assertSame( 100, mb_strlen( es_optimizer_coupons_read_filter( array( 'es_search' => str_repeat( 'é', 150 ) ) )['search'] ) );
	}

	public function test_a_filter_survives_being_stored_and_read_back(): void {
		foreach ( array( -1, 0, 3, 24 ) as $expired ) {
			$filter = $this->filter(
				array(
					'one_time'   => true,
					'search'     => 'a%b',
					'prefix'     => 'x',
					'author'     => 2,
					'expired'    => $expired,
					'last_used'  => 12,
					'never_used' => true,
				)
			);

			$this->assertSame( $filter, es_optimizer_coupons_read_filter( es_optimizer_coupons_stored_filter( $filter ) ), (string) $expired );
		}
	}

	public function test_the_authors_of_coupons_are_listed_by_login(): void {
		$database      = $this->database();
		$database->col = array( '3', '8' );
		$GLOBALS['es_optimizer_test']['users'] = array( 3 => 'generator' );

		$this->assertSame(
			array(
				3 => 'generator',
				8 => '#8',
			),
			es_optimizer_coupons_authors()
		);
	}

	public function test_the_query_never_asks_for_fewer_than_one_row_or_a_negative_offset(): void {
		$database = $this->database();

		es_optimizer_coupons_find( $this->filter(), 0, -5 );

		$this->assertStringEndsWith( 'LIMIT 1 OFFSET 0', $database->queries[0] );
	}

	public function test_rows_are_read_as_coupons_and_malformed_rows_are_dropped(): void {
		$this->database(
			array(
				array(
					'id'          => '12',
					'code'        => 'welcome',
					'status'      => 'publish',
					'date'        => '2026-01-01 10:00:00',
					'usage_limit' => '1',
					'usage_count' => '1',
					'expires'     => '1700000000',
					'last_used'   => '2025-02-03 04:05:06',
				),
				array( 'id' => '0' ),
				'not a row',
			)
		);

		$this->assertSame(
			array(
				array(
					'id'        => 12,
					'code'      => 'welcome',
					'status'    => 'publish',
					'date'      => '2026-01-01 10:00:00',
					'limit'     => 1,
					'count'     => 1,
					'expires'   => 1700000000,
					'last_used' => '2025-02-03 04:05:06',
				),
			),
			es_optimizer_coupons_find( $this->filter(), 50 )
		);
	}

	public function test_failed_reads_return_null(): void {
		$this->database( null, null );

		$this->assertNull( es_optimizer_coupons_find( $this->filter(), 50 ) );
		$this->assertNull( es_optimizer_coupons_count( $this->filter() ) );

		// WordPress returns an empty list for a failed query; only the error tells.
		$this->database()->last_error = 'Lost connection';
		$this->assertNull( es_optimizer_coupons_find( $this->filter(), 50 ) );
		$this->assertNull( es_optimizer_coupons_find_ids( $this->filter() ) );
	}

	public function test_without_a_database_nothing_is_read(): void {
		$GLOBALS['wpdb'] = 'not a database';

		$this->assertNull( es_optimizer_coupons_find( $this->filter(), 50 ) );
		$this->assertNull( es_optimizer_coupons_find_ids( $this->filter() ) );
		$this->assertNull( es_optimizer_coupons_count( $this->filter() ) );
	}

	public function test_the_count_is_read_as_a_number(): void {
		$this->database( array(), '42' );

		$this->assertSame( 42, es_optimizer_coupons_count( $this->filter() ) );
	}

	public function test_the_check_refuses_anything_but_a_used_up_coupon_the_user_may_delete(): void {
		$this->coupons(
			array(
				1 => array(
					'limit' => 1,
					'count' => 1,
				),
				2 => array(
					'type'  => 'post',
					'limit' => 1,
					'count' => 1,
				),
				3 => array(
					'status' => 'trash',
					'limit'  => 1,
					'count'  => 1,
				),
				4 => array(
					'limit' => 5,
					'count' => 4,
				),
				5 => array(
					'limit' => 0,
					'count' => 9,
				),
				6 => array(
					'limit' => 2,
					'count' => 3,
				),
				7 => array(
					'limit'   => 0,
					'count'   => 0,
					'expires' => time() - 60,
				),
				8 => array(
					'limit'   => 5,
					'count'   => 1,
					'expires' => time() + 3600,
				),
			)
		);
		$GLOBALS['es_optimizer_test']['cannot_delete'] = array( 6 );

		$this->assertSame( '', es_optimizer_coupons_check( 1, 1 ) );
		$this->assertSame( 'not_coupon', es_optimizer_coupons_check( 2, 1 ) );
		$this->assertSame( 'not_coupon', es_optimizer_coupons_check( 99, 1 ), 'A coupon deleted since the list was shown.' );
		$this->assertSame( 'trashed', es_optimizer_coupons_check( 3, 1 ) );
		$this->assertSame( 'usable', es_optimizer_coupons_check( 4, 1 ), 'A limit raised since the list was shown.' );
		$this->assertSame( 'usable', es_optimizer_coupons_check( 5, 1 ), 'No limit and no expiry means it can always be used.' );
		$this->assertSame( '', es_optimizer_coupons_check( 7, 1 ), 'An expired coupon can no longer be used.' );
		$this->assertSame( 'usable', es_optimizer_coupons_check( 8, 1 ), 'An expiry date moved into the future makes it usable again.' );
		$this->assertSame( 'no_permission', es_optimizer_coupons_check( 6, 1 ) );
		$this->assertSame( 'no_permission', es_optimizer_coupons_check( 1, 0 ), 'Without a user, nothing may be removed.' );
		$this->assertContains( array( 1, 'delete_post', 1 ), $GLOBALS['es_optimizer_test']['user_can'] );
	}

	public function test_selected_coupons_are_moved_to_the_trash_through_woocommerce(): void {
		$this->coupons(
			array(
				1 => array(
					'limit' => 1,
					'count' => 1,
				),
				2 => array(
					'limit' => 3,
					'count' => 3,
				),
			)
		);

		$result = es_optimizer_coupons_remove( array( '1', '2' ), false, 1 );

		$this->assertSame( array( 1, 2 ), $result['changed'] );
		$this->assertSame( array(), $result['skipped'] );
		$this->assertSame( 'trash', $GLOBALS['es_optimizer_test']['coupons'][1]['status'] );
		$this->assertSame( array( array( 1, false ), array( 2, false ) ), $GLOBALS['es_optimizer_test']['coupon_deletes'] );
		$this->assertSame( array( 1, 2 ), $GLOBALS['es_optimizer_test']['cleaned'], 'The status is read back past the post cache.' );
	}

	public function test_selected_coupons_can_be_deleted_permanently(): void {
		$this->coupons(
			array(
				7 => array(
					'limit' => 1,
					'count' => 1,
				),
			)
		);

		$this->assertSame( array( 7 ), es_optimizer_coupons_remove( array( 7 ), true, 1 )['changed'] );
		$this->assertArrayNotHasKey( 7, $GLOBALS['es_optimizer_test']['coupons'] );
		$this->assertSame( array( array( 7, true ) ), $GLOBALS['es_optimizer_test']['coupon_deletes'] );
	}

	public function test_a_removal_that_did_not_happen_is_reported_as_failed(): void {
		$this->coupons(
			array(
				1 => array(
					'limit' => 1,
					'count' => 1,
				),
				2 => array(
					'limit' => 1,
					'count' => 1,
				),
			)
		);
		$GLOBALS['es_optimizer_test']['refuse_delete'] = array( 1, 2 );

		$this->assertSame( array( 'failed' => 1 ), es_optimizer_coupons_remove( array( 1 ), false, 1 )['skipped'], 'WooCommerce reported success, but the coupon is not in the Trash.' );
		$this->assertSame( array( 'failed' => 1 ), es_optimizer_coupons_remove( array( 2 ), true, 1 )['skipped'], 'WooCommerce reported success, but the coupon still exists.' );
	}

	public function test_coupons_that_fail_the_check_are_skipped_and_counted_by_reason(): void {
		$this->coupons(
			array(
				1 => array(
					'limit' => 1,
					'count' => 1,
				),
				2 => array(
					'limit' => 4,
					'count' => 1,
				),
				3 => array(
					'status' => 'trash',
					'limit'  => 1,
					'count'  => 1,
				),
			)
		);

		$result = es_optimizer_coupons_remove( array( 1, 2, 3, 404 ), false, 1 );

		$this->assertSame( array( 1 ), $result['changed'] );
		$this->assertSame(
			array(
				'usable'     => 1,
				'trashed'    => 1,
				'not_coupon' => 1,
			),
			$result['skipped']
		);
		$this->assertSame( array( array( 1, false ) ), $GLOBALS['es_optimizer_test']['coupon_deletes'], 'Only the coupon that passed the check reached WooCommerce.' );
	}

	public function test_submitted_ids_are_read_strictly_once_each_and_at_most_500(): void {
		$result = array(
			'changed' => array(),
			'skipped' => array(),
		);

		$ids = es_optimizer_coupons_normalize_ids( array( '5', 5, '5', '0', '-3', '7 ', '1e3', 'abc', array( 9 ), 4.0, '8' ), $result );

		$this->assertSame( array( 5, 8 ), $ids );
		$this->assertSame( array( 'invalid' => 9 ), $result['skipped'], 'Duplicates and every entry that is not a plain positive ID count as invalid.' );

		$many   = array_map( strval( ... ), range( 1, 503 ) );
		$result = array(
			'changed' => array(),
			'skipped' => array(),
		);

		$this->assertCount( 500, es_optimizer_coupons_normalize_ids( $many, $result ) );
		$this->assertSame( array( 'invalid' => 3 ), $result['skipped'] );
	}

	public function test_a_submission_that_is_not_a_list_removes_nothing(): void {
		$this->assertSame(
			array(
				'changed' => array(),
				'skipped' => array(),
			),
			es_optimizer_coupons_remove( '1,2,3', false, 1 )
		);
	}

	public function test_starting_a_job_stores_it_below_the_newest_match_and_schedules_one_batch(): void {
		$this->coupons(
			array(
				30 => array(
					'limit' => 1,
					'count' => 1,
				),
				20 => array(
					'limit' => 1,
					'count' => 1,
				),
			)
		);
		$this->live_database()->var = 2;

		$this->assertSame(
			'job_started',
			es_optimizer_coupons_start_job(
				'delete',
				$this->filter(
					array(
						'one_time'  => true,
						'search'    => 'gift',
						'last_used' => 6,
					)
				),
				4
			)
		);

		$job = es_optimizer_coupons_get_job();
		$this->assertNotNull( $job );
		$this->assertSame( 'delete', $job['mode'] );
		$this->assertTrue( $job['filter']['one_time'] );
		$this->assertSame( 'gift', $job['filter']['search'] );
		$this->assertSame( 6, $job['filter']['last_used'], 'The whole filter is kept for the batches.' );
		$this->assertSame( '6', (string) $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ]['filter']['es_last_used'], 'It is stored as the form fields it came from.' );
		$this->assertSame( 30, $job['ceiling'] );
		$this->assertSame( array( 30, 20 ), es_optimizer_coupons_get_job_ids( $job ), 'The coupons that match now are stored.' );
		$this->assertFalse( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION ], 'The list is never autoloaded.' );
		$this->assertSame( 4, $job['user'] );
		$this->assertSame( 2, $job['total'] );
		$this->assertSame( 'running', $job['state'] );
		$this->assertFalse( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ], 'The job is never autoloaded.' );
		$this->assertSame( array( array( 'as', ES_SITE_OPTIMIZER_COUPONS_HOOK, 'enginescript-site-optimizer', false ) ), $GLOBALS['es_optimizer_test']['scheduled'] );
	}

	public function test_a_job_does_not_start_while_another_runs_or_when_nothing_matches(): void {
		$this->live_database();
		$this->store_job();
		$filter = $this->filter();

		$this->assertSame( 'job_running', es_optimizer_coupons_start_job( 'trash', $filter, 1 ) );

		$this->forget_job();
		$this->assertSame( 'nothing_matches', es_optimizer_coupons_start_job( 'trash', $filter, 1 ) );
		$this->assertNull( es_optimizer_coupons_get_job() );
		$this->assertArrayNotHasKey( 'scheduled', $GLOBALS['es_optimizer_test'] );
	}

	public function test_a_job_that_cannot_be_read_saved_or_scheduled_fails(): void {
		$filter = $this->filter();
		unset( $GLOBALS['wpdb'] );
		$this->assertSame( 'job_failed', es_optimizer_coupons_start_job( 'trash', $filter, 1 ) );
		$this->database( array(), 5 )->last_error = 'Lost connection';
		$this->assertSame( 'job_failed', es_optimizer_coupons_start_job( 'trash', $filter, 1 ), 'A failed read is not "nothing matches".' );

		$this->coupons(
			array(
				3 => array(
					'limit' => 1,
					'count' => 1,
				),
			)
		);
		$this->live_database()->var                       = 1;
		$GLOBALS['es_optimizer_test']['as_result'] = 0;
		$this->assertSame( 'job_failed', es_optimizer_coupons_start_job( 'trash', $filter, 1 ) );

		$GLOBALS['es_optimizer_test']['as_pending'] = array( 12 );
		$this->forget_job();
		$this->assertSame( 'job_started', es_optimizer_coupons_start_job( 'trash', $filter, 1 ), 'A batch already pending runs the new job too.' );

		foreach ( array( ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION, ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION ) as $option ) {
			$this->forget_job();
			$GLOBALS['es_optimizer_test']['fail_update'] = array( $option );
			$this->assertSame( 'job_failed', es_optimizer_coupons_start_job( 'trash', $filter, 1 ), $option );
			$this->assertNull( es_optimizer_coupons_get_job() );
		}
	}

	public function test_a_stored_job_is_read_defensively(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ] = array( 'mode' => 'drop' );
		$this->assertNull( es_optimizer_coupons_get_job() );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ] = array(
			'mode'   => 'delete',
			'filter' => array( 'es_one_time' => 'yes' ),
			'state'  => 'exploded',
			'done'   => '7',
		);
		$job = es_optimizer_coupons_get_job();

		$this->assertNotNull( $job );
		$this->assertFalse( $job['filter']['one_time'], 'Only "1" means one-time coupons only.' );
		$this->assertSame( 'finished', $job['state'], 'An unknown state never counts as running.' );
		$this->assertSame( 7, $job['done'] );
	}

	public function test_a_batch_removes_the_next_coupons_of_the_list_and_moves_the_ceiling_down(): void {
		$coupons = array();
		foreach ( range( 1, 150 ) as $id ) {
			$coupons[ $id ] = array(
				'limit' => 1,
				'count' => 1,
			);
		}
		$coupons[160]                   = array(
			'limit' => 1,
			'count' => 1,
		);
		$coupons[140]['limit']          = 9;
		$GLOBALS['es_optimizer_test']['cannot_delete'] = array( 120 );
		$this->coupons( $coupons );
		$this->live_database();
		$this->store_job(
			array(
				'ceiling' => 150,
				'total'   => 150,
			),
			range( 150, 1 )
		);

		$job = es_optimizer_coupons_process_batch();

		$this->assertNotNull( $job );
		$this->assertSame( 98, $job['done'], 'One hundred coupons were taken; the one without permission and the one usable again were skipped.' );
		$this->assertSame( 2, $job['skipped'] );
		$this->assertSame( 50, $job['ceiling'], 'Coupons 150 to 51 were taken, so the next batch starts at 50.' );
		$this->assertSame( 'running', $job['state'] );
		$this->assertSame( 'publish', $GLOBALS['es_optimizer_test']['coupons'][160]['status'] ?? 'publish', 'A coupon that was not in the list is never touched.' );
		$this->assertSame( array( array( 'coupons_trash', 98, array(), '' ) ), self::history() );
		$this->assertSame( 'publish', $GLOBALS['es_optimizer_test']['coupons'][120]['status'] ?? 'publish' );
		$this->assertSame( 'publish', $GLOBALS['es_optimizer_test']['coupons'][140]['status'] ?? 'publish' );
		$this->assertArrayNotHasKey( ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION, $GLOBALS['es_optimizer_test_options'], 'The lock is released.' );

		$job = es_optimizer_coupons_process_batch();

		$this->assertNotNull( $job );
		$this->assertSame( 148, $job['done'] );
		$this->assertSame( array( array( 'coupons_trash', 148, array(), '' ) ), self::history(), 'One entry for the whole removal.' );
		$entry = es_optimizer_history_get()[0];
		$this->assertSame( array( $job['user'], 'background', $job['started'] ), array( $entry['user'], $entry['way'], $entry['job'] ), 'Whoever has started it.' );
		$this->assertSame( 'finished', $job['state'], 'The last batch reached the end of the list.' );
		$this->assertSame( $job['total'], $job['done'] + $job['skipped'], 'Every coupon of the list is accounted for.' );
		$this->assertArrayNotHasKey( ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION, $GLOBALS['es_optimizer_test_options'], 'A finished job keeps no list.' );
		$left = array_keys( array_filter( $GLOBALS['es_optimizer_test']['coupons'], static fn ( array $coupon ): bool => 'trash' !== ( $coupon['status'] ?? 'publish' ) ) );
		sort( $left );
		$this->assertSame( array( 120, 140, 160 ), $left, 'Only the coupon without permission, the one not used up, and the one not in the list are left.' );
	}

	public function test_a_coupon_used_up_after_the_start_is_left_alone(): void {
		$used = array(
			'limit' => 1,
			'count' => 1,
		);
		$this->coupons(
			array(
				10 => array(
					'limit' => 1,
					'count' => 0,
				),
				20 => $used,
				30 => $used,
			)
		);
		$this->live_database();
		$this->assertSame( 'job_started', es_optimizer_coupons_start_job( 'delete', $this->filter(), 1 ) );

		// A customer uses the coupon with the lowest ID before the batch runs.
		$GLOBALS['es_optimizer_test']['coupons'][10] = $used;
		$job = es_optimizer_coupons_process_batch();

		$this->assertSame( 2, $job['done'] ?? null );
		$this->assertSame( 'finished', $job['state'] ?? null );
		$this->assertSame( array( 10 ), array_keys( $GLOBALS['es_optimizer_test']['coupons'] ), 'The administrator never confirmed this one.' );
	}

	public function test_a_job_without_its_list_stops_and_removes_nothing(): void {
		$used = array(
			'limit' => 1,
			'count' => 1,
		);
		$this->coupons( array( 20 => $used ) );
		$this->live_database();

		$this->store_job();
		unset( $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION ] );
		$this->assertSame( 'cancelled', es_optimizer_coupons_continue_job()['state'] ?? null );

		$this->store_job();
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION ]['started'] = 1600000000;
		$this->assertSame( 'cancelled', es_optimizer_coupons_continue_job()['state'] ?? null, 'The list of another job is never used.' );

		$this->assertSame( 'publish', $GLOBALS['es_optimizer_test']['coupons'][20]['status'] ?? 'publish' );
		$this->assertArrayNotHasKey( 'scheduled', $GLOBALS['es_optimizer_test'] );
	}

	public function test_a_full_batch_schedules_the_next_one_and_a_last_batch_does_not(): void {
		$coupons = array();
		foreach ( range( 1, 101 ) as $id ) {
			$coupons[ $id ] = array(
				'limit' => 1,
				'count' => 1,
			);
		}
		$this->coupons( $coupons );
		$this->live_database();
		$this->store_job( array( 'ceiling' => 101 ) );

		// Action Scheduler calls the batch while its action is marked as running.
		$GLOBALS['es_optimizer_test']['as_running'] = true;
		es_optimizer_coupons_run_batch();
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['scheduled'] ?? array() );

		es_optimizer_coupons_run_batch();
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['scheduled'], 'The second batch read one coupon and finished the job.' );
		$this->assertSame( 'finished', es_optimizer_coupons_get_job()['state'] ?? null );
		$this->assertSame( 101, es_optimizer_coupons_get_job()['done'] ?? null );
	}

	public function test_a_batch_on_the_lowest_ids_finishes_the_job(): void {
		$coupons = array();
		foreach ( range( 1, 100 ) as $id ) {
			$coupons[ $id ] = array(
				'limit' => 1,
				'count' => 1,
			);
		}
		$this->coupons( $coupons );
		$this->live_database();
		$this->store_job( array( 'ceiling' => 100 ) );

		$job = es_optimizer_coupons_process_batch();

		$this->assertSame( 'finished', $job['state'] ?? null, 'A full batch that reached ID 1 leaves nothing below it.' );
	}

	public function test_a_batch_whose_query_fails_is_tried_again_but_not_forever(): void {
		$this->database()->last_error = 'Lost connection';
		$this->store_job( array( 'done' => 5 ), range( 101, 1 ) );

		foreach ( array( 1, 2, 2, 2 ) as $run => $scheduled ) {
			es_optimizer_coupons_run_batch();
			$job = es_optimizer_coupons_get_job();

			$this->assertSame( $run + 1, $job['failures'] ?? null );
			$this->assertSame( 'running', $job['state'] ?? null, 'A failed read never counts as the end of the list.' );
			$this->assertSame( 5, $job['done'] ?? null );
			$this->assertSame( 1000, $job['ceiling'] ?? null );
			$this->assertCount( $scheduled, $GLOBALS['es_optimizer_test']['scheduled'], 'After three failures in a row no further batch is scheduled.' );
		}

		$coupons = array();
		foreach ( range( 1, 101 ) as $id ) {
			$coupons[ $id ] = array(
				'limit' => 1,
				'count' => 1,
			);
		}
		$this->coupons( $coupons );
		$this->live_database();
		es_optimizer_coupons_continue_job();
		$this->assertSame( 0, es_optimizer_coupons_get_job()['failures'] ?? null, 'A batch that works starts the count again.' );
		$this->assertCount( 3, $GLOBALS['es_optimizer_test']['scheduled'], 'And the removal continues in the background.' );
	}

	public function test_stopping_or_replacing_a_removal_during_a_batch_is_kept(): void {
		$coupons = array();
		foreach ( range( 1, 150 ) as $id ) {
			$coupons[ $id ] = array(
				'limit' => 1,
				'count' => 1,
			);
		}
		$this->coupons( $coupons );
		$database = $this->live_database();
		$read     = $database->col_for;
		$meanwhile = array( 'state' => 'cancelled' );

		// The other request acts while the batch reads its coupons.
		$database->col_for = function ( string $sql ) use ( $read, &$meanwhile ): array {
			$ids = $read( $sql );
			$this->store_job( $meanwhile );

			return $ids;
		};
		$this->store_job();
		es_optimizer_coupons_run_batch();
		$job = es_optimizer_coupons_get_job();
		$this->assertSame( 'cancelled', $job['state'] ?? null );
		$this->assertSame( 100, $job['done'] ?? null, 'The coupons this batch removed are counted.' );
		$this->assertArrayNotHasKey( 'scheduled', $GLOBALS['es_optimizer_test'] );

		$meanwhile = array(
			'started' => 1700009999,
			'mode'    => 'delete',
		);
		$this->store_job();
		$this->assertNull( es_optimizer_coupons_process_batch() );
		$this->assertSame( 'delete', es_optimizer_coupons_get_job()['mode'] ?? null, 'A new removal is not overwritten.' );
		$this->assertSame( 0, es_optimizer_coupons_get_job()['done'] ?? null );
	}

	public function test_a_batch_goes_on_from_where_another_one_ended_just_before(): void {
		$this->coupons( array_fill_keys( array( 5, 300 ), array( 'limit' => 1, 'count' => 1 ) ) );
		$this->live_database();
		$this->store_job( array( 'ceiling' => 900 ) );
		$GLOBALS['es_optimizer_test']['on_add_option'] = function (): void {
			$this->store_job( array( 'ceiling' => 40, 'done' => 100 ) );
		};

		$job = es_optimizer_coupons_process_batch();

		$this->assertStringContainsString( 'p.ID IN (5)', $GLOBALS['wpdb']->queries[0] );
		$this->assertSame( 101, $job['done'] ?? null );
	}

	public function test_no_batch_runs_without_a_running_job_or_while_another_holds_the_lock(): void {
		$this->live_database();
		$this->assertNull( es_optimizer_coupons_process_batch() );

		$this->store_job( array( 'state' => 'cancelled' ) );
		$this->assertNull( es_optimizer_coupons_process_batch() );

		$this->store_job();
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION ] = time() - 60;
		$this->assertNull( es_optimizer_coupons_process_batch() );
		$this->assertSame( array(), $GLOBALS['wpdb']->queries, 'Nothing was read while another batch runs.' );

		es_optimizer_coupons_run_batch();
		$this->assertArrayNotHasKey( 'scheduled', $GLOBALS['es_optimizer_test'], 'The batch holding the lock schedules the next one.' );
	}

	public function test_a_lock_left_by_a_batch_that_died_is_taken_over(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION ] = time() - 601;

		$this->assertTrue( es_optimizer_coupons_lock() );
		$this->assertGreaterThan( time() - 5, $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION ] );
		$this->assertFalse( es_optimizer_coupons_lock(), 'A fresh lock is not taken twice.' );
	}

	public function test_cancelling_stops_the_job_and_removes_scheduled_batches(): void {
		$this->assertFalse( es_optimizer_coupons_cancel_job(), 'Nothing to cancel.' );

		$this->store_job( array( 'done' => 40 ) );

		$this->assertTrue( es_optimizer_coupons_cancel_job() );
		$this->assertSame( 'cancelled', es_optimizer_coupons_get_job()['state'] ?? null );
		$this->assertSame( 40, es_optimizer_coupons_get_job()['done'] ?? null, 'Coupons already removed stay counted.' );
		$this->assertSame(
			array( array( 'as', ES_SITE_OPTIMIZER_COUPONS_HOOK ), array( 'cron', ES_SITE_OPTIMIZER_COUPONS_HOOK ) ),
			$GLOBALS['es_optimizer_test']['unscheduled']
		);
		$this->assertFalse( es_optimizer_coupons_cancel_job(), 'A cancelled job is not cancelled twice.' );
	}

	public function test_only_an_ended_job_can_be_dismissed(): void {
		$this->store_job();
		$this->assertFalse( es_optimizer_coupons_dismiss_job() );
		$this->assertNotNull( es_optimizer_coupons_get_job() );

		$this->store_job( array( 'state' => 'finished' ) );
		$this->assertTrue( es_optimizer_coupons_dismiss_job() );
		$this->assertNull( es_optimizer_coupons_get_job() );
		$this->assertTrue( es_optimizer_coupons_dismiss_job(), 'Nothing left to dismiss.' );
	}
}
