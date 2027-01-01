<?php
/**
 * Tests for the Used Coupons tab: requests, result notices, the confirmation before
 * every matching coupon is removed, the job panel, and the markup of the list.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/coupons-page.php with the doubles from the bootstrap.
 */
final class CouponsPageTest extends EsOptimizerTestCase {

	/**
	 * Start each test with no job and an empty coupon list.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->forget_job();
		$this->database( array(), 0 );
	}

	/**
	 * Remove request data, the database double, and the job after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $_SERVER['REQUEST_METHOD'] );
		$_POST = array();
		$_GET  = array();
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
	 * Build a database double that answers the list query with rows and the count query with a number.
	 *
	 * @param array<int, array<string, mixed>>|null $rows  Rows, or null for a failed read.
	 * @param mixed                                 $count Count.
	 * @return wpdb The double.
	 */
	private function database( ?array $rows, mixed $count ): wpdb {
		$database          = new wpdb();
		$database->results = $rows;
		$database->var     = $count;
		$GLOBALS['wpdb']   = $database;

		return $database;
	}

	/**
	 * A row of the coupon query.
	 *
	 * @param int    $id     Coupon ID.
	 * @param string $code   Code.
	 * @param string $status Post status.
	 * @return array<string, string> Row.
	 */
	private function row( int $id, string $code, string $status = 'publish' ): array {
		return array(
			'id'          => (string) $id,
			'code'        => $code,
			'status'      => $status,
			'date'        => '2026-03-01 09:30:00',
			'usage_limit' => '1',
			'usage_count' => '1',
			'expires'     => '',
			'last_used'   => null,
		);
	}

	/**
	 * Post a Used Coupons form.
	 *
	 * @param array<string, mixed> $fields Form fields.
	 * @return void
	 */
	private function post( array $fields ): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $fields;
	}

	/**
	 * Store a job, starting from a running trash job.
	 *
	 * @param array<string, mixed> $values Values over the defaults.
	 * @return void
	 */
	private function store_job( array $values = array() ): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION ] = array(
			'started' => 1700000000,
			'ids'     => implode( ',', range( 250, 1 ) ),
		);
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ] = array_merge(
			array(
				'mode'     => 'trash',
				'filter'   => array(),
				'ceiling'  => 1000,
				'user'     => 1,
				'total'    => 250,
				'done'     => 100,
				'skipped'  => 2,
				'state'    => 'running',
				'started'  => 1700000000,
				'updated'  => 1700000600,
			),
			$values
		);
	}

	/**
	 * Read the query arguments of an address.
	 *
	 * @param string $url Address.
	 * @return array<string, mixed> Query arguments.
	 */
	private function query_of( string $url ): array {
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $args );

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

	public function test_a_request_without_the_form_is_left_alone(): void {
		$this->assertNull( es_optimizer_coupons_process_request() );

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST['es_optimizer_coupons_action'] = 'trash';
		$this->assertNull( es_optimizer_coupons_process_request(), 'Only a POST changes anything.' );
		$this->assertArrayNotHasKey( 'nonce_checked', $GLOBALS['es_optimizer_test'] );
	}

	public function test_a_request_needs_the_capability_and_the_nonce(): void {
		$this->post( array( 'es_optimizer_coupons_action' => 'trash' ) );
		$GLOBALS['es_optimizer_test']['capabilities'] = array();

		$this->assertSame( 'You do not have sufficient permissions to remove coupons.', $this->die_message( 'es_optimizer_coupons_process_request' ) );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$GLOBALS['es_optimizer_test']['nonce_ok']     = false;

		$this->assertSame( 'The link you followed has expired.', $this->die_message( 'es_optimizer_coupons_process_request' ) );
		$this->assertSame( array( 'es_optimizer_coupons' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );
	}

	public function test_an_unknown_action_stops_the_request(): void {
		$this->post( array( 'es_optimizer_coupons_action' => 'empty_trash' ) );

		$this->assertSame( 'Unknown action.', $this->die_message( 'es_optimizer_coupons_process_request' ) );
	}

	public function test_trashing_the_selection_redirects_with_the_counts_and_the_filter(): void {
		$GLOBALS['es_optimizer_test']['coupons'] = array(
			5 => array(
				'code'  => 'code-5',
				'limit' => 1,
				'count' => 1,
			),
			6 => array(
				'limit' => 2,
				'count' => 1,
			),
		);
		$this->post(
			array(
				'es_optimizer_coupons_action' => 'trash',
				'coupon_ids'                  => array( '5', '6', 'x' ),
				'es_one_time'                 => '1',
				'es_search'                   => ' gift ',
				'es_last_used'                => '6',
				'es_unknown'                  => 'x',
			)
		);

		$args = $this->query_of( (string) es_optimizer_coupons_process_request() );

		$this->assertSame( 'coupons', $args['tab'] );
		$this->assertSame( 'trash', $args['es_action'] );
		$this->assertSame( '1', $args['es_changed'] );
		$this->assertSame( '1', $args['es_skipped_usable'] );
		$this->assertSame( '1', $args['es_skipped_invalid'] );
		$this->assertSame( '1', $args['es_one_time'], 'The filter is kept.' );
		$this->assertSame( 'gift', $args['es_search'] );
		$this->assertSame( '6', $args['es_last_used'] );
		$this->assertArrayNotHasKey( 'es_expired', $args, 'An unset filter adds nothing to the address.' );
		$this->assertSame( array( array( 'coupons_trash', 1, array( 'code-5' ), '' ) ), self::history(), 'Not the one that can still be used.' );
		$this->assertSame( 'trash', $GLOBALS['es_optimizer_test']['coupons'][5]['status'] );
	}

	public function test_the_delete_button_asks_first_and_deletes_nothing(): void {
		$GLOBALS['es_optimizer_test']['coupons'] = array(
			8 => array(
				'limit' => 1,
				'count' => 1,
				'code'  => '<b>spring</b>',
			),
			9 => array( 'type' => 'post' ),
		);
		$_GET = array(
			'per_page'  => '20',
			'paged'     => '3',
			'es_search' => 'spring',
		);
		$this->post(
			array(
				'es_optimizer_coupons_action' => 'delete',
				'coupon_ids'                  => array( '8', '9', 'x' ),
				'es_search'                   => 'spring',
			)
		);

		$this->assertNull( es_optimizer_coupons_process_request(), 'No redirect: the page answers with the confirmation.' );
		$html = $this->capture( 'es_optimizer_coupons_render_tab' );

		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['coupon_deletes'] ?? array() );
		$this->assertArrayHasKey( 8, $GLOBALS['es_optimizer_test']['coupons'] );
		$this->assertStringContainsString( '<h2>Delete the 2 selected coupons permanently?</h2>', $html );
		$this->assertStringContainsString( '<ul class="ul-disc es-optimizer-selected"><li>&lt;b&gt;spring&lt;/b&gt;</li><li>#9</li></ul>', $html, 'A post that is not a coupon is named by its ID.' );
		$this->assertStringContainsString( '<p>Deleted coupons cannot be restored. Orders keep the codes and discounts they used.</p>', $html );
		$this->assertStringContainsString( 'name="es_optimizer_coupons_action" value="delete_confirmed"', $html );
		$this->assertStringContainsString( '<input type="hidden" name="coupon_ids[]" value="8" /><input type="hidden" name="coupon_ids[]" value="9" />', $html );
		$this->assertStringContainsString( 'name="es_search" value="spring"', $html, 'The filter is posted with the confirmation.' );
		$this->assertMatchesRegularExpression( '/<a href="[^"]*tab=coupons&amp;es_search=spring&amp;per_page=20&amp;paged=3" class="button">Cancel<\/a>/', $html, 'Cancel leads back to the same page of the list.' );
		$this->assertStringNotContainsString( 'wp-list-table', $html, 'The confirmation replaces the list.' );
	}

	public function test_the_confirmation_of_a_long_selection_counts_the_codes_it_leaves_out(): void {
		foreach ( array( 1, 20, 21 ) as $count ) {
			$this->post(
				array(
					'es_optimizer_coupons_action' => 'delete',
					'coupon_ids'                  => array_map( 'strval', range( 101, 100 + $count ) ),
				)
			);
			$html = $this->capture( 'es_optimizer_coupons_render_tab' );

			$this->assertStringContainsString( 1 === $count ? 'Delete the 1 selected coupon permanently?' : "Delete the {$count} selected coupons permanently?", $html );
			$this->assertSame( min( $count, 20 ), substr_count( $html, '<li>#' ) );
			$this->assertSame( 21 === $count, str_contains( $html, '<li>and 1 more</li>' ) );
			$this->assertSame( 21 === $count ? 1 : 0, substr_count( $html, ' more</li>' ) );
			$this->assertSame( $count, substr_count( $html, 'name="coupon_ids[]"' ), 'Every selected coupon is posted, also those not listed.' );
		}
	}

	public function test_the_delete_button_without_a_selection_says_so(): void {
		foreach ( array( null, array(), 'text', array( 'x', '0' ) ) as $ids ) {
			$this->post(
				array(
					'es_optimizer_coupons_action' => 'delete',
					'coupon_ids'                  => $ids,
					'es_search'                   => 'spring',
				)
			);

			$args = $this->query_of( (string) es_optimizer_coupons_process_request() );

			$this->assertSame( 'delete', $args['es_action'] );
			$this->assertSame( '0', $args['es_changed'] );
			$this->assertSame( 'spring', $args['es_search'] );
			$this->assertSame( is_array( $ids ) && 2 === count( $ids ) ? '2' : null, $args['es_skipped_invalid'] ?? null );
			$this->assertStringContainsString( 'wp-list-table', $this->capture( 'es_optimizer_coupons_render_tab' ), 'Nothing to confirm.' );
		}
	}

	public function test_the_list_address_leaves_out_default_values(): void {
		$view = static fn ( int $per_page ): array => array( 'per_page' => $per_page ) + es_optimizer_coupons_read_view();

		$this->assertSame( array(), es_optimizer_coupons_list_args( $view( 50 ), 1 ) );
		$this->assertSame( array( 'paged' => 2 ), es_optimizer_coupons_list_args( $view( 50 ), 2 ) );
		$this->assertSame( array( 'per_page' => 20 ), es_optimizer_coupons_list_args( $view( 20 ), 1 ) );
	}

	public function test_only_the_delete_button_leads_to_the_confirmation_of_a_selection(): void {
		$fields = array(
			'es_optimizer_coupons_action' => 'trash',
			'coupon_ids'                  => array( '8' ),
		);
		$this->post( $fields );
		$this->assertSame( array(), es_optimizer_coupons_read_selection() );

		$this->post( array( 'es_optimizer_coupons_action' => 'delete' ) + $fields );
		$this->assertSame( array( 8 ), es_optimizer_coupons_read_selection() );

		$GLOBALS['es_optimizer_test']['nonce_ok'] = false;
		$this->assertNotSame( '', $this->die_message( 'es_optimizer_coupons_read_selection' ) );

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertSame( array(), es_optimizer_coupons_read_selection(), 'Opening the page needs no nonce.' );
	}

	public function test_a_coupon_without_a_limit_or_dates_says_so(): void {
		$row = array(
			'id'        => 8,
			'code'      => 'spring',
			'status'    => 'publish',
			'date'      => '',
			'limit'     => 0,
			'count'     => 3,
			'expires'   => 0,
			'last_used' => '',
		);
		$dated = array(
			'date'    => '2026-03-01 09:30:00',
			'limit'   => 1,
			'expires' => 1,
		) + $row;
		$GLOBALS['es_optimizer_test']['coupons'] = array( 8 => array() );

		$html = $this->capture( static fn () => es_optimizer_coupons_render_row( $row, array() ) );
		$this->assertStringContainsString( 'data-colname="Usage / limit">3 / ∞</td>', $html );
		$this->assertStringContainsString( 'data-colname="Created">–</td>', $html );
		$this->assertStringContainsString( 'data-colname="Expires">–</td>', $html );

		$html = $this->capture( static fn () => es_optimizer_coupons_render_row( $dated, array() ) );
		$this->assertStringContainsString( 'data-colname="Usage / limit">3 / 1</td>', $html );
		$this->assertStringContainsString( 'data-colname="Created">2026-03-01 09:30</td>', $html );
		$this->assertStringContainsString( 'data-colname="Expires">1970-01-01 00:00</td>', $html );
	}

	public function test_a_creation_date_stays_as_wordpress_stores_it(): void {
		$this->assertSame( '2026-03-01 09:30', es_optimizer_coupons_created_label( '2026-03-01 09:30:59' ), 'It is in the time zone of the site already.' );
		$this->assertSame( '–', es_optimizer_coupons_created_label( '0000-00-00 00:00:00' ) );
		$this->assertSame( '–', es_optimizer_coupons_created_label( '' ) );
	}

	public function test_an_amount_has_its_unit(): void {
		$this->assertSame( '10%', es_optimizer_coupons_amount_label( 'percent', '10' ) );
		$this->assertSame( '2.5%', es_optimizer_coupons_amount_label( 'recurring_percent', '2.5' ) );
		$this->assertSame( '€12,345,678.90', es_optimizer_coupons_amount_label( 'fixed_cart', '12345678.9' ), 'Text, without the markup of a price.' );
		$this->assertSame( '€5.00', es_optimizer_coupons_amount_label( 'fixed_product', '5' ) );
		$this->assertSame( '5', es_optimizer_coupons_amount_label( 'free_gift', '5' ), 'Another plugin\'s type can count anything.' );
		$this->assertSame( '', es_optimizer_coupons_amount_label( 'percent', '' ) );
		$this->assertSame( 'ten', es_optimizer_coupons_amount_label( 'fixed_cart', 'ten' ) );
	}

	public function test_large_numbers_have_a_separator(): void {
		$this->database( array( $this->row( 12, 'welcome' ) ), 12845 );
		$html = $this->capture( 'es_optimizer_coupons_render_tab' );
		$this->assertStringContainsString( 'Move all 12,845 matching coupons to the Trash…', $html );
		$this->assertStringContainsString( 'Delete all 12,845 matching coupons permanently…', $html );
		$this->assertStringContainsString( 'Page 1 of 257 (12,845 coupons).', $html );

		$_GET = array(
			'per_page' => '20',
			'paged'    => '1002',
		);
		$this->database( array( $this->row( 12, 'welcome' ) ), 25681 );
		$this->assertStringContainsString( 'Page 1,002 of 1,285 (25,681 coupons).', $this->capture( 'es_optimizer_coupons_render_tab' ) );

		$_GET = array( 'es_confirm' => 'trash' );
		$this->assertStringContainsString( '25,681 coupons that can no longer be used match.', $this->capture( 'es_optimizer_coupons_render_tab' ) );

		$this->store_job(
			array(
				'total'   => 25681,
				'done'    => 12000,
				'skipped' => 1500,
			)
		);
		$this->assertStringContainsString( 'Removing all matching coupons: 12,000 of 25,681 moved to the Trash so far, 1,500 skipped.', $this->capture( 'es_optimizer_coupons_render_tab' ) );
	}

	public function test_deleting_the_selection_deletes_permanently_for_the_current_user(): void {
		$GLOBALS['es_optimizer_test']['coupons'] = array(
			8 => array(
				'code'  => 'code-8',
				'limit' => 1,
				'count' => 1,
			),
			9 => array(
				'code'  => 'code-9',
				'limit' => 1,
				'count' => 1,
			),
		);
		$GLOBALS['es_optimizer_test']['user_id'] = 3;
		$this->post(
			array(
				'es_optimizer_coupons_action' => 'delete_confirmed',
				'coupon_ids'                  => array( '8', '9' ),
			)
		);

		$args = $this->query_of( (string) es_optimizer_coupons_process_request() );

		$this->assertSame( 'delete', $args['es_action'] );
		$this->assertSame( array( array( 8, true ), array( 9, true ) ), $GLOBALS['es_optimizer_test']['coupon_deletes'] );
		$this->assertSame( array( array( 'coupons_delete', 2, array( 'code-8', 'code-9' ), '' ) ), self::history(), 'The codes are read before the coupons are gone.' );
		$this->assertContains( array( 3, 'delete_post', 8 ), $GLOBALS['es_optimizer_test']['user_can'] );
	}

	public function test_job_actions_redirect_with_their_notice(): void {
		$cases = array(
			'start_trash'  => 'nothing_matches',
			'continue'     => 'job_busy',
			'cancel'       => 'job_not_running',
			'dismiss'      => 'job_dismissed',
		);

		foreach ( $cases as $action => $notice ) {
			$this->post( array( 'es_optimizer_coupons_action' => $action ) );
			$this->assertSame( $notice, $this->query_of( (string) es_optimizer_coupons_process_request() )['es_notice'], $action );
		}

		$this->store_job();
		$this->post( array( 'es_optimizer_coupons_action' => 'continue' ) );
		$GLOBALS['wpdb']->col = array_map( strval( ... ), range( 200, 101 ) );
		$this->assertSame( 'job_advanced', $this->query_of( (string) es_optimizer_coupons_process_request() )['es_notice'] );
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['scheduled'] ?? array(), 'The rest continues in the background.' );
		$GLOBALS['wpdb']->last_error = 'Lost connection';
		$this->assertSame( 'job_unread', $this->query_of( (string) es_optimizer_coupons_process_request() )['es_notice'] );
		$GLOBALS['wpdb']->last_error = '';

		$this->post( array( 'es_optimizer_coupons_action' => 'cancel' ) );
		$this->assertSame( 'job_cancelled', $this->query_of( (string) es_optimizer_coupons_process_request() )['es_notice'] );
	}

	public function test_starting_from_the_confirmation_passes_the_mode_and_the_filter(): void {
		$GLOBALS['es_optimizer_test']['coupons'] = array(
			44 => array(
				'limit' => 1,
				'count' => 1,
			),
		);
		$this->database( array(), 1 )->col       = array( '44' );
		$GLOBALS['es_optimizer_test']['user_id'] = 2;
		$this->post(
			array(
				'es_optimizer_coupons_action' => 'start_delete',
				'es_one_time'                 => '1',
				'es_search'                   => 'gift',
				'es_expired'                  => '12',
			)
		);

		$this->assertSame( 'job_started', $this->query_of( (string) es_optimizer_coupons_process_request() )['es_notice'] );

		$job = es_optimizer_coupons_get_job();
		$this->assertSame( 'delete', $job['mode'] ?? null );
		$this->assertTrue( $job['filter']['one_time'] ?? null );
		$this->assertSame( 'gift', $job['filter']['search'] ?? null );
		$this->assertSame( 12, $job['filter']['expired'] ?? null );
		$this->assertSame( 2, $job['user'] ?? null );
		$this->assertSame( 44, $job['ceiling'] ?? null );
		$this->assertSame( 1, $job['total'] ?? null );
	}

	public function test_results_are_read_back_into_notices(): void {
		$_GET = array(
			'es_action'               => 'delete',
			'es_changed'              => '3',
			'es_skipped_trashed'      => '2',
			'es_skipped_unknown_code' => '9',
		);

		$result = es_optimizer_coupons_read_result();
		$this->assertSame(
			array(
				'action'  => 'delete',
				'changed' => 3,
				'skipped' => array( 'trashed' => 2 ),
				'notice'  => '',
			),
			$result
		);
		$this->assertSame(
			array(
				'lines' => array( '3 coupons were deleted permanently.', '2 coupons were skipped: they are already in the Trash.' ),
				'type'  => 'warning',
			),
			es_optimizer_coupons_get_result_lines( $result )
		);

		$_GET = array();
		$this->assertNull( es_optimizer_coupons_read_result(), 'No notice without a redirect.' );
	}

	public function test_result_notices_have_the_right_type(): void {
		$base = array(
			'action'  => 'trash',
			'changed' => 1,
			'skipped' => array(),
			'notice'  => '',
		);

		$this->assertSame( array( '1 coupon was moved to the Trash.' ), es_optimizer_coupons_get_result_lines( $base )['lines'] );
		$this->assertSame( 'success', es_optimizer_coupons_get_result_lines( $base )['type'] );
		$this->assertSame( array( 'Nothing was selected, so nothing was removed.' ), es_optimizer_coupons_get_result_lines( array( 'changed' => 0 ) + $base )['lines'] );
		$this->assertSame( 'success', es_optimizer_coupons_get_result_lines( array( 'notice' => 'job_started' ) + $base )['type'] );
		$this->assertSame( 'error', es_optimizer_coupons_get_result_lines( array( 'notice' => 'job_failed' ) + $base )['type'] );
		$this->assertSame( 'warning', es_optimizer_coupons_get_result_lines( array( 'notice' => 'job_running' ) + $base )['type'] );
	}

	public function test_every_skip_reason_has_a_message(): void {
		foreach ( es_optimizer_coupons_skip_reasons() as $reason ) {
			$this->assertNotSame( '', es_optimizer_coupons_get_skip_message( $reason, 2 ), $reason );
		}

		$this->assertSame( '', es_optimizer_coupons_get_skip_message( 'nope', 1 ) );
	}

	public function test_the_view_accepts_only_known_page_sizes_and_confirmations(): void {
		$_GET = array(
			'per_page'    => '37',
			'es_confirm'  => 'drop',
			'paged'       => '0',
			'es_one_time' => '1',
			'es_search'   => ' <b>gift</b> ',
		);

		$this->assertSame(
			array(
				'filter'   => array( 'one_time' => true, 'search' => 'gift' ) + es_optimizer_coupons_no_filter(),
				'paged'    => 1,
				'per_page' => 50,
				'confirm'  => '',
			),
			es_optimizer_coupons_read_view()
		);

		$_GET = array(
			'per_page'   => '500',
			'es_confirm' => 'delete',
		);
		$view = es_optimizer_coupons_read_view();

		$this->assertSame( 500, $view['per_page'] );
		$this->assertSame( 'delete', $view['confirm'] );
	}

	public function test_the_tab_lists_coupons_with_labelled_checkboxes_and_details(): void {
		$this->database( array( $this->row( 12, 'welcome' ), $this->row( 13, 'draft-code', 'draft' ) ), 2 );
		$GLOBALS['es_optimizer_test']['coupons'] = array(
			12 => array(
				'meta' => array(
					'discount_type' => array( 'percent' ),
					'coupon_amount' => array( '10' ),
					'date_expires'  => array( '1767225600' ),
					'_used_by'      => array( '7', 'buyer@example.com' ),
				),
			),
		);
		$GLOBALS['es_optimizer_test']['users'] = array( 7 => 'janedoe' );

		$html = $this->capture( 'es_optimizer_coupons_render_tab' );

		$this->assertStringContainsString( '<strong>What it does:</strong>', $html );
		$this->assertStringContainsString( '<strong>Effect on your site:</strong>', $html );
		$this->assertStringContainsString( '<strong>Performance:</strong>', $html );
		$this->assertStringContainsString( 'name="coupon_ids[]" value="12"', $html );
		$this->assertStringContainsString( '<label for="es-optimizer-coupon-12"><span class="screen-reader-text">', $html );
		$this->assertStringContainsString( 'Select coupon welcome', $html );
		$this->assertStringContainsString( 'class="row-title" href="https://site.example/wp-admin/post.php?post=12&amp;action=edit">welcome</a>', $html );
		$this->assertStringContainsString( 'post.php?post=12&amp;action=edit', $html );
		$this->assertStringContainsString( '(draft)', $html, 'A coupon that is not published says so.' );
		$this->assertStringContainsString( 'data-colname="Discount">Percentage discount: 10%</td>', $html );
		$this->assertStringContainsString( '<h2>Used Coupons</h2><p>Find the WooCommerce coupons', $html );
		$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">Coupons</h2>', $html );
		$this->assertStringContainsString( 'value="Filter"', $html );
		$this->assertStringContainsString( '<td class="column-why" data-colname="Why">Limit reached</td>', $html );
		$this->assertStringContainsString( '1 / 1', $html );
		$this->assertStringContainsString( '<td class="column-last_used" data-colname="Last order">Unknown</td>', $html, 'Used, but no order is left to date it.' );
		$this->assertStringContainsString( 'janedoe, buyer@example.com', $html );
		$this->assertStringContainsString( 'id="es-optimizer-coupons-select-all"', $html );
		$this->assert_cells_name_their_columns( $html );
		$this->assert_button_above_and_below( 'value="trash"', $html );
		$this->assert_button_above_and_below( 'value="delete"', $html );
		$this->assertStringContainsString( 'Move all 2 matching coupons to the Trash…', $html );
		$this->assertStringContainsString( 'es_confirm=trash', $html );
		$this->assertStringContainsString( 'es_confirm=delete', $html );
		$this->assertStringContainsString( 'Page 1 of 1 (2 coupons).', $html );
		$this->assertStringContainsString( 'edit.php?post_status=trash&amp;post_type=shop_coupon', $html );
		$this->assertSame( array( array( 'post', array( 12, 13 ) ) ), $GLOBALS['es_optimizer_test']['meta_cache'], 'The meta of the page is read in one go.' );
	}

	public function test_each_field_of_the_filter_stays_with_its_label(): void {
		$GLOBALS['es_optimizer_test']['users'] = array( 7 => 'janedoe' );
		$this->database( array( $this->row( 12, 'welcome' ) ), 1 )->col = array( '7' );
		$form = explode( '</form>', explode( 'class="es-optimizer-coupons-filter">', $this->capture( 'es_optimizer_coupons_render_tab' ) )[1] )[0];

		preg_match_all( '#<span class="es-optimizer-pair">(.*?)</span>#s', $form, $pairs );
		$this->assertGreaterThanOrEqual( 7, count( $pairs[1] ) );

		foreach ( $pairs[1] as $pair ) {
			$this->assertSame( 1, preg_match_all( '#<label for="([^"]+)">#', $pair, $labels ), $pair );
			$this->assertSame( 1, preg_match_all( '#<(?:input|select)\b[^>]* id="([^"]+)"|<(?:input|select) id="([^"]+)"#', $pair ), $pair );
			$this->assertStringContainsString( ' id="' . $labels[1][0] . '"', $pair );
		}

		$this->assertSame( substr_count( $form, '<label' ), count( $pairs[1] ), 'No label stands alone.' );
		preg_match_all( '#<label for="[^"]+">([^<]+)</label>#', $form, $labels );
		$this->assertSame( array( 'Code contains', 'Code starts with', 'Created by', 'Expired', 'Last order', 'One-time coupons only', 'Never used', 'Coupons per page' ), $labels[1] );
	}

	public function test_an_empty_list_says_so_and_offers_no_removal_of_all(): void {
		$html = $this->capture( 'es_optimizer_coupons_render_tab' );

		$this->assertStringContainsString( '<tr class="no-items"><td class="colspanchange" colspan="9">No coupon matches: every coupon can still be used, or the filter leaves none.</td></tr>', $html );
		$this->assertStringNotContainsString( 'value="trash"', $html, 'An empty list has no buttons.' );
		$this->assertStringNotContainsString( 'value="delete"', $html );
		$this->assertStringNotContainsString( 'es_confirm=', $html );
	}

	public function test_a_failed_read_shows_an_error_instead_of_the_list(): void {
		$this->database( null, null );

		$html = $this->capture( 'es_optimizer_coupons_render_tab' );

		$this->assertStringContainsString( 'The coupons could not be read from the database.', $html );
		$this->assertStringNotContainsString( 'coupon_ids[]', $html );
	}

	public function test_paging_keeps_the_filter_and_the_page_size(): void {
		$_GET = array(
			'per_page'    => '20',
			'paged'       => '2',
			'es_one_time' => '1',
		);
		$database = $this->database( array( $this->row( 1, 'a' ) ), 45 );

		$html = $this->capture( 'es_optimizer_coupons_render_tab' );

		$this->assertStringEndsWith( 'LIMIT 20 OFFSET 20', $database->queries[0] );
		$this->assertStringContainsString( 'Page 2 of 3 (45 coupons).', $html );
		$this->assertStringContainsString( 'es_one_time=1&amp;per_page=20&amp;paged=1', $html );
		$this->assertStringContainsString( 'es_one_time=1&amp;per_page=20&amp;paged=3', $html );
	}

	public function test_the_confirmation_states_the_count_mode_and_filter(): void {
		$_GET = array(
			'es_confirm'   => 'delete',
			'es_one_time'  => '1',
			'es_search'    => 'gift',
			'es_prefix'    => 'spring',
			'es_author'    => '3',
			'es_expired'   => '12',
			'es_last_used' => '6',
		);
		$this->database( array(), 120 )->col = array( '3' );
		$GLOBALS['es_optimizer_test']['users'] = array( 3 => 'generator' );

		$html = $this->capture( 'es_optimizer_coupons_render_tab' );

		$this->assertStringContainsString( 'Delete all matching coupons permanently?', $html );
		$this->assertStringContainsString( '<p>120 coupons that can no longer be used match.</p>', $html );
		$this->assertStringContainsString( 'Only codes that contain &quot;gift&quot;.', $html );
		$this->assertStringContainsString( 'Only codes that start with &quot;spring&quot;.', $html );
		$this->assertStringContainsString( 'Only coupons created by generator.', $html );
		$this->assertStringContainsString( 'Only coupons limited to one use.', $html );
		$this->assertStringContainsString( 'Only coupons that expired more than 12 months ago. Only coupons whose last order is more than 6 months old.', $html );
		$this->assertStringContainsString( 'name="es_prefix" value="spring"', $html );
		$this->assertStringContainsString( 'name="es_last_used" value="6"', $html );
		$this->assertStringContainsString( 'Deleted coupons cannot be restored.', $html );
		$this->assertStringContainsString( 'name="es_optimizer_coupons_action" value="start_delete"', $html );
		$this->assertStringContainsString( 'name="es_one_time" value="1"', $html, 'The confirmed filter is posted with the start.' );
		$this->assertStringContainsString( 'name="es_search" value="gift"', $html );
		$this->assertStringContainsString( 'name="es_expired" value="12"', $html );
		$this->assertStringNotContainsString( 'coupon_ids[]', $html, 'The confirmation replaces the list.' );
	}

	public function test_the_confirmation_offers_no_start_when_nothing_matches(): void {
		$_GET = array( 'es_confirm' => 'trash' );

		$html = $this->capture( 'es_optimizer_coupons_render_tab' );

		$this->assertStringContainsString( '0 coupons that can no longer be used match.', $html );
		$this->assertStringNotContainsString( 'value="start_trash"', $html );
		$this->assertStringContainsString( '>Cancel</a>', $html );
	}

	public function test_a_running_job_shows_its_progress_and_hides_new_removals_of_all(): void {
		$this->store_job();
		$this->database( array( $this->row( 1, 'a' ) ), 150 );
		$_GET = array( 'es_confirm' => 'trash' );

		$html = $this->capture( 'es_optimizer_coupons_render_tab' );

		$this->assertStringContainsString( 'Removing all matching coupons: 100 of 250 moved to the Trash so far, 2 skipped.', $html );
		$this->assertStringContainsString( 'value="continue"', $html );
		$this->assertStringContainsString( 'value="cancel"', $html );
		$this->assertStringNotContainsString( 'value="dismiss"', $html );
		$this->assertStringNotContainsString( 'value="start_trash"', $html, 'No second confirmation while one runs.' );
		$this->assertStringNotContainsString( 'es_confirm=trash', $html );
		$this->assertStringContainsString( 'coupon_ids[]', $html, 'Selected coupons can still be removed.' );
	}

	public function test_a_removal_that_cannot_read_the_coupons_says_so(): void {
		$text = 'so no further batch is scheduled. Run the next batch to continue.';
		$this->store_job( array( 'failures' => 2 ) );
		$this->assertStringNotContainsString( $text, $this->capture( 'es_optimizer_coupons_render_tab' ) );

		$this->store_job( array( 'failures' => 3 ) );
		$html = $this->capture( 'es_optimizer_coupons_render_tab' );
		$this->assertStringContainsString( $text, $html );
		$this->assertStringContainsString( 'value="continue"', $html );
	}

	public function test_an_ended_job_can_be_cleared(): void {
		$this->store_job(
			array(
				'state' => 'finished',
				'mode'  => 'delete',
			)
		);

		$html = $this->capture( 'es_optimizer_coupons_render_tab' );

		$this->assertStringContainsString( 'The removal finished: 100 of 250 coupons were deleted permanently, 2 skipped.', $html );
		$this->assertStringContainsString( 'value="dismiss"', $html );
		$this->assertStringNotContainsString( 'value="cancel"', $html );
	}

	public function test_used_by_names_users_and_addresses_and_counts_the_rest(): void {
		$GLOBALS['es_optimizer_test']['users'] = array( 3 => 'sam' );

		$this->assertSame( '–', es_optimizer_coupons_used_by_label( array() ) );
		$this->assertSame( '–', es_optimizer_coupons_used_by_label( 'not a list' ) );
		$this->assertSame( 'sam, 99', es_optimizer_coupons_used_by_label( array( '3', '3', '99', '' ) ), 'A deleted user shows its ID; repeats count once.' );
		$this->assertSame( 'a@x.test, b@x.test, c@x.test', es_optimizer_coupons_used_by_label( array( 'a@x.test', 'b@x.test', 'c@x.test' ) ) );
		$this->assertSame( 'a@x.test, b@x.test, c@x.test and 2 others', es_optimizer_coupons_used_by_label( array( 'a@x.test', 'b@x.test', 'c@x.test', 'd@x.test', 'e@x.test' ) ) );

		$GLOBALS['es_optimizer_test']['users_read'] = array();
		$this->assertSame( 'sam, 4, 5 and 1,997 others', es_optimizer_coupons_used_by_label( array_map( strval( ... ), range( 3, 2002 ) ) ) );
		$this->assertSame( array( 3, 4, 5 ), $GLOBALS['es_optimizer_test']['users_read'], 'Only the users shown are looked up.' );
	}

	public function test_the_settings_page_offers_the_tab_while_woocommerce_is_active(): void {
		$_GET = array( 'tab' => 'coupons' );
		$html = $this->capture( 'es_optimizer_settings_page' );

		$this->assertStringContainsString( 'tab=coupons" class="nav-tab nav-tab-active" aria-current="page">WooCommerce</a>', $html );
		$this->assertStringContainsString( '<h2>Used Coupons</h2>', $html );
	}

	public function test_the_filter_form_offers_every_filter_with_labels(): void {
		$_GET = array(
			'es_expired'    => 'any',
			'es_last_used'  => '24',
			'es_never_used' => '1',
			'es_one_time'   => '1',
			'es_author'     => '3',
			'per_page'      => '100',
		);
		$this->database( array(), 0 )->col = array( '3' );
		$GLOBALS['es_optimizer_test']['users'] = array( 3 => 'generator' );

		$html = $this->capture( 'es_optimizer_coupons_render_tab' );

		foreach ( array( 'search', 'prefix', 'author', 'expired', 'last-used', 'one-time', 'never-used', 'per-page' ) as $field ) {
			$this->assertStringContainsString( '<label for="es-optimizer-coupons-' . $field . '">', $html, $field );
		}
		$this->assertStringContainsString( '<option value="any" selected=\'selected\'>At any time</option>', $html );
		$this->assertStringContainsString( '<option value="24" selected=\'selected\'>More than 24 months ago</option>', $html );
		$this->assertStringContainsString( '<option value="3" selected=\'selected\'>generator</option>', $html );
		$this->assertStringContainsString( 'id="es-optimizer-coupons-never-used" type="checkbox" name="es_never_used" value="1" checked=\'checked\'', $html );
		$this->assertStringContainsString( 'id="es-optimizer-coupons-one-time" type="checkbox" name="es_one_time" value="1" checked=\'checked\'', $html );
		$this->assertSame( 1, preg_match( '#<select id="es-optimizer-coupons-per-page" name="per_page">(.*?)</select>#s', $html, $sizes ) );
		$this->assertSame( array( '20', '50', '100', '200', '500' ), preg_match_all( '#<option value="(\d+)"#', $sizes[1], $values ) ? $values[1] : array() );
		$this->assertStringContainsString( '<option value="100" selected=\'selected\'>100</option>', $sizes[1] );
		$this->assertSame( 1, substr_count( $html, '<option value="any"' ), 'Only the expiry filter offers "at any time".' );
	}

	public function test_without_coupon_authors_there_is_no_creator_filter(): void {
		$html = $this->capture( 'es_optimizer_coupons_render_tab' );

		$this->assertStringNotContainsString( 'es-optimizer-coupons-author', $html );
	}

	public function test_why_and_last_order_describe_each_coupon(): void {
		$base = array(
			'id'        => 1,
			'code'      => 'x',
			'status'    => 'publish',
			'date'      => '',
			'limit'     => 1,
			'count'     => 1,
			'expires'   => 0,
			'last_used' => '',
		);

		$this->assertSame( 'Limit reached', es_optimizer_coupons_why_label( $base ) );
		$this->assertSame( 'Expired', es_optimizer_coupons_why_label( array( 'limit' => 0, 'expires' => time() - 10 ) + $base ) );
		$this->assertSame( 'Limit reached, expired', es_optimizer_coupons_why_label( array( 'expires' => time() - 10 ) + $base ) );
		$this->assertSame( 'Never', es_optimizer_coupons_last_used_label( array( 'count' => 0 ) + $base ) );
		$this->assertSame( 'Unknown', es_optimizer_coupons_last_used_label( $base ) );
		$this->assertSame( es_optimizer_autoload_format_time( 1735689600 ), es_optimizer_coupons_last_used_label( array( 'last_used' => '2025-01-01 00:00:00' ) + $base ), 'The order date is read as GMT.' );
	}
}
