<?php
/**
 * Tests for the checks of Site Health and WooCommerce that the Software Support page runs.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/support-checks.php with the doubles of Site Health, the REST API, and WooCommerce.
 */
final class SupportChecksTest extends EsOptimizerTestCase {

	/**
	 * Build a result.
	 *
	 * @param string $source Program.
	 * @param string $status Status.
	 * @param string $label  What was found.
	 * @param string $text   Explanation.
	 * @return array<string, string> Result.
	 */
	private function entry( string $source, string $status, string $label, string $text = '' ): array {
		return compact( 'source', 'status', 'label', 'text' );
	}

	/**
	 * The parts of an answer of WooCommerce for a store without problems.
	 *
	 * @return array<string, array<array-key, mixed>> Parts.
	 */
	private function good_store(): array {
		$page = array( 'page_set' => true, 'page_exists' => true, 'page_visible' => true, 'shortcode_required' => false, 'shortcode_present' => false, 'block_required' => false, 'block_present' => false );

		return array(
			'environment' => array(
				'log_directory_writable' => true,
				'wp_memory_limit'        => 67108864,
			),
			'database'    => array( 'database_tables' => array( 'woocommerce' => array( 'wp_a' => array( 'data' => '1' ), 'wp_b' => array( 'data' => '1' ) ), 'other' => array( 'wp_c' => false ) ) ),
			'security'    => array( 'secure_connection' => true ),
			'pages'       => array(
				array( 'page_name' => 'Shop base' ) + $page,
				array( 'page_name' => 'Cart', 'shortcode_required' => true, 'shortcode_present' => true ) + $page,
				array( 'page_name' => 'Terms and conditions', 'page_set' => false, 'page_exists' => false, 'page_visible' => false ) + $page,
				array( 'page_name' => 'Checkout', 'block_required' => true, 'block_present' => true ) + $page,
			),
		);
	}

	/**
	 * Run the checks of WooCommerce, and keep the ones that did not pass.
	 *
	 * @param array<string, array<array-key, mixed>> $changes Fields that differ from a store without problems, by part.
	 * @return array<string, string> Status by label.
	 */
	private function problems( array $changes ): array {
		$GLOBALS['es_optimizer_test']['rest_data'] = array_replace_recursive( $this->good_store(), $changes );

		return array_column( array_filter( es_optimizer_support_run_woocommerce(), static fn ( array $result ): bool => 'good' !== $result['status'] ), 'status', 'label' );
	}

	/**
	 * A result keeps its text without unsafe markup, and only the four known statuses.
	 *
	 * @return void
	 */
	public function test_result(): void {
		$this->assertSame(
			$this->entry( 'site_health', 'critical', 'Label', '<p>Text</p>' ),
			es_optimizer_support_result( 'site_health', 'critical', '<b>Label</b>', '<p onclick="x()">Text</p><script></script>' )
		);

		foreach ( array( 'critical' => 'critical', 'recommended' => 'recommended', 'good' => 'good', 'not_run' => 'not_run', '' => 'not_run', 'other' => 'not_run' ) as $status => $kept ) {
			$this->assertSame( $this->entry( 'woocommerce', $kept, 'A' ), es_optimizer_support_result( 'woocommerce', $status, 'A' ) );
		}
	}

	/**
	 * The tests of Site Health are listed with their functions: the quick ones first, and without the plugin's own ones, whose results are on the same page.
	 *
	 * @return void
	 */
	public function test_site_health_tests(): void {
		$own = static fn (): array => array();
		$GLOBALS['es_optimizer_test']['site_health_tests'] = array(
			'async'  => array(
				'slow'    => array( 'label' => 'Slow', 'test' => 'https://site.example/', 'has_rest' => true, 'async_direct_test' => $own ),
				'browser' => array( 'label' => 'Browser only', 'test' => 'sample' ),
			),
			'direct' => array(
				'es_optimizer_software' => array( 'label' => 'Own', 'test' => $own ),
				'es_optimizer_plugins'  => array( 'label' => 'Own, too', 'test' => $own ),
				'sample'                => array( 'label' => 'Sample', 'test' => 'sample' ),
				'plugin'                => array( 'test' => 'strtolower' ),
				'missing'               => array( 'label' => 'Missing', 'test' => 'no_such_test' ),
				'broken'                => 'text',
				'same_1'                => array( 'label' => 'Same', 'test' => $own ),
				'same_2'                => array( 'label' => 'Same', 'test' => $own ),
			),
		);
		$tests = es_optimizer_support_site_health_tests();
		$run   = array_column( $tests, 'run', 'label' );

		$this->assertSame( array( 'Sample', 'plugin', 'Missing', 'Same', 'Same', 'Slow', 'Browser only' ), array_column( $tests, 'label' ), 'Two tests can have the same name.' );
		$this->assertSame( array( 'Missing', 'Browser only' ), array_keys( array_filter( $run, is_null( ... ) ) ) );
		$this->assertSame( 'The sample is fine', $run['Sample']()['label'] );
		$this->assertSame( 'abc', $run['plugin']( 'ABC' ) );
		$this->assertSame( array(), $run['Slow']() );

		foreach ( array( null, 'text', array(), array( 'direct' => 'text' ) ) as $broken ) {
			$GLOBALS['es_optimizer_test']['site_health_tests'] = $broken;
			$this->assertSame( array(), es_optimizer_support_site_health_tests() );
		}
	}

	/**
	 * Each test gives a result. One that fails, or answers with something else, is named as not checked.
	 *
	 * @return void
	 */
	public function test_run_site_health(): void {
		$answer = static fn ( mixed $result ): array => array( 'label' => 'Name', 'test' => static fn (): mixed => $result );
		$GLOBALS['es_optimizer_test']['site_health_tests'] = array(
			'direct' => array(
				array( 'label' => 'One', 'test' => 'sample' ),
				array( 'label' => 'Two' ) + $answer( array( 'label' => 'Bad', 'status' => 'critical', 'description' => '<p>A.</p>', 'actions' => '<p>B.</p>' ) ),
				array( 'label' => 'Three' ) + $answer( null ),
				array( 'label' => 'Four', 'test' => static fn (): mixed => throw new TypeError( 'Broken.' ) ),
				array( 'label' => 'Five' ) + $answer( array( 'status' => 'good', 'label' => array() ) ),
			),
			'async'  => array( array( 'label' => 'Six' ) ),
		);

		$this->assertSame(
			array(
				$this->entry( 'site_health', 'good', 'The sample is fine', '<p>Text.</p>' ),
				$this->entry( 'site_health', 'critical', 'Bad', '<p>A.</p><p>B.</p>' ),
				$this->entry( 'site_health', 'not_run', 'Three' ),
				$this->entry( 'site_health', 'not_run', 'Four' ),
				$this->entry( 'site_health', 'good', '' ),
				$this->entry( 'site_health', 'not_run', 'Six' ),
			),
			es_optimizer_support_run_site_health()
		);
	}

	/**
	 * When the time is up, the remaining tests are not started, and are named.
	 *
	 * @return void
	 */
	public function test_time_limit(): void {
		$ran  = 0;
		$test = static function () use ( &$ran ): array {
			++$ran;
			usleep( 20000 );

			return array( 'label' => 'Ran', 'status' => 'good' );
		};
		$GLOBALS['es_optimizer_test']['site_health_tests'] = array( 'direct' => array( array( 'label' => 'One', 'test' => $test ), array( 'label' => 'Two', 'test' => $test ) ) );

		$this->assertSame( array( 'good', 'not_run' ), array_column( es_optimizer_support_run_site_health( 0.01 ), 'status' ) );
		$this->assertSame( 1, $ran );
		$this->assertSame( array( 'not_run', 'not_run' ), array_column( es_optimizer_support_run_site_health( 0.0 ), 'status' ) );
		$this->assertSame( 1, $ran );
	}

	/**
	 * WooCommerce is asked for the fields of its page's rules only, because the others make it contact other servers.
	 *
	 * @return void
	 */
	public function test_woocommerce_request(): void {
		$GLOBALS['es_optimizer_test']['rest_data'] = $this->good_store();
		$results = es_optimizer_support_run_woocommerce();
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['rest_requests'] );
		$request = $GLOBALS['es_optimizer_test']['rest_requests'][0];
		$this->assertSame( array( 'GET', '/wc/v3/system_status', array( '_fields' ) ), array( $request->method, $request->route, array_keys( $request->params ) ) );
		$fields = explode( ',', $request->params['_fields'] );
		$this->assertSame( array( 'database', 'security', 'pages' ), array_values( array_filter( $fields, static fn ( string $field ): bool => ! str_starts_with( $field, 'environment.' ) ) ) );
		$this->assertSame( array(), preg_grep( '/remote|theme|plugin|\Aenvironment\z/', $fields ) );

		// Every field that is judged is asked for.
		foreach ( array_keys( $this->good_store()['environment'] ) as $field ) {
			$this->assertContains( 'environment.' . $field, $fields );
		}

		$this->assertSame( array( 'good' ), array_values( array_unique( array_column( $results, 'status' ) ) ) );
		$this->assertSame( array( 'woocommerce' ), array_values( array_unique( array_column( $results, 'source' ) ) ) );
		$this->assertSame(
			array(
				'The store uses HTTPS',
				'WooCommerce can write its logs',
				'PHP may use 64 MB of memory or more',
				'The data of WooCommerce is up to date',
				'WooCommerce has all its database tables',
				'The page "Shop base" is set up',
				'The page "Cart" is set up',
				'The page "Checkout" is set up',
			),
			array_column( $results, 'label' )
		);
	}

	/**
	 * A refused or empty answer is one result: not checked.
	 *
	 * @return void
	 */
	public function test_woocommerce_without_an_answer(): void {
		$expected = array( $this->entry( 'woocommerce', 'not_run', 'The status data of WooCommerce' ) );
		$this->assertSame( $expected, es_optimizer_support_run_woocommerce() );

		$GLOBALS['es_optimizer_test']['rest_data']  = $this->good_store();
		$GLOBALS['es_optimizer_test']['rest_error'] = true;
		$this->assertSame( $expected, es_optimizer_support_run_woocommerce() );
	}

	/**
	 * Each problem is found, with how serious it is.
	 *
	 * @return void
	 */
	public function test_woocommerce_problems(): void {
		$this->assertSame( array(), $this->problems( array() ) );

		foreach ( array(
			array( array( 'security' => array( 'secure_connection' => false ) ), 'The store does not use HTTPS', 'critical' ),
			array( array( 'environment' => array( 'log_directory_writable' => false ) ), 'WooCommerce cannot write its logs', 'recommended' ),
			array( array( 'environment' => array( 'wp_memory_limit' => 67108863 ) ), 'PHP may use less than 64 MB of memory, which WooCommerce recommends', 'recommended' ),
			array( array( 'database' => array( 'database_tables' => array( 'woocommerce' => array( 'wp_a' => false, 'wp_b' => false ) ) ) ), 'WooCommerce lacks these database tables: wp_a, wp_b', 'critical' ),
			array( array( 'pages' => array( 0 => array( 'page_set' => false, 'page_exists' => false, 'page_visible' => false ) ) ), 'The page "Shop base" is not chosen, not published, or lacks its WooCommerce block or shortcode', 'recommended' ),
			array( array( 'pages' => array( 1 => array( 'shortcode_present' => false ) ) ), 'The page "Cart" is not chosen, not published, or lacks its WooCommerce block or shortcode', 'recommended' ),
			array( array( 'pages' => array( 1 => array( 'page_set' => false, 'page_exists' => false ) ) ), 'The page "Cart" is not chosen, not published, or lacks its WooCommerce block or shortcode', 'recommended' ),
			array( array( 'pages' => array( 3 => array( 'page_visible' => false ) ) ), 'The page "Checkout" is not chosen, not published, or lacks its WooCommerce block or shortcode', 'recommended' ),
			array( array( 'pages' => array( 2 => array( 'page_set' => true ) ) ), 'The page "Terms and conditions" is not chosen, not published, or lacks its WooCommerce block or shortcode', 'recommended' ),
		) as [ $changes, $label, $status ] ) {
			$this->assertSame( array( $label => $status ), $this->problems( $changes ) );
		}

		// What WooCommerce itself adds to Site Health is not repeated.
		$both = array( 'security' => array( 'secure_connection' => false ), 'database' => array( 'database_tables' => array( 'woocommerce' => array( 'wp_a' => false ) ) ) );
		$this->assertCount( 2, $this->problems( $both ) );
		$GLOBALS['es_optimizer_test']['site_health_tests'] = array( 'direct' => array( 'woocommerce_secure_connection' => array() ) );
		$this->assertSame( array( 'WooCommerce lacks these database tables: wp_a' ), array_keys( $this->problems( $both ) ) );
		$GLOBALS['es_optimizer_test']['site_health_tests'] = array( 'direct' => array( 'woocommerce_database_tables' => array() ) );
		$this->assertSame( array( 'The store does not use HTTPS' ), array_keys( $this->problems( $both ) ) );

		// Either a shortcode or a block will do.
		$this->assertSame( array(), $this->problems( array( 'pages' => array( 1 => array( 'shortcode_present' => false, 'block_present' => true ) ) ) ) );

		$GLOBALS['es_optimizer_test']['wc_outdated'] = true;
		$this->assertSame( array( 'The data of WooCommerce needs its database update' => 'critical' ), $this->problems( array() ) );
	}

	/**
	 * What another version of WooCommerce leaves out, or gives in another form, is not judged.
	 *
	 * @return void
	 */
	public function test_unknown_fields_are_not_judged(): void {
		$GLOBALS['es_optimizer_test']['rest_data'] = array( 'environment' => 'text', 'security' => array( 'secure_connection' => 'yes' ), 'database' => array( 'database_tables' => array( 'woocommerce' => array() ) ), 'pages' => array( 'text' ) );
		$this->assertSame( array( 'The data of WooCommerce is up to date' ), array_column( es_optimizer_support_run_woocommerce(), 'label' ) );
	}

	/**
	 * The results of both programs are kept for a day, and read back.
	 *
	 * @return void
	 */
	public function test_results_are_kept(): void {
		$this->assertNull( es_optimizer_support_get_checks() );

		$GLOBALS['es_optimizer_test']['site_health_tests'] = array( 'direct' => array( array( 'label' => 'One', 'test' => 'sample' ) ) );
		$before = time();
		$this->assertTrue( es_optimizer_support_run_checks() );
		$this->assertSame( 86400, $GLOBALS['es_optimizer_test']['transient_seconds']['es_optimizer_support_checks'] );

		$checks = es_optimizer_support_get_checks();
		$this->assertGreaterThanOrEqual( $before, $checks['time'] );
		$this->assertSame(
			array(
				$this->entry( 'site_health', 'good', 'The sample is fine', '<p>Text.</p>' ),
				$this->entry( 'woocommerce', 'not_run', 'The status data of WooCommerce' ),
			),
			$checks['results']
		);
	}

	/**
	 * Damaged results are read as far as they go, and made safe again.
	 *
	 * @return void
	 */
	public function test_damaged_results(): void {
		foreach ( array( 'text', array(), array( 'results' => 'text' ) ) as $kept ) {
			$GLOBALS['es_optimizer_test']['transients']['es_optimizer_support_checks'] = $kept;
			$this->assertNull( es_optimizer_support_get_checks() );
		}

		$GLOBALS['es_optimizer_test']['transients']['es_optimizer_support_checks'] = array( 'results' => array( 3 => 'text', 5 => array( 'status' => 'bad', 'label' => array(), 'text' => '<script>x' ) ) );
		$this->assertSame( array( 'time' => 0, 'results' => array( $this->entry( '', 'not_run', '', 'x' ) ) ), es_optimizer_support_get_checks() );
	}
}
