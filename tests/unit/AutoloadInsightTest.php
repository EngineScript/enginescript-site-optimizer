<?php
/**
 * Tests for the evidence and safety around autoloaded options: the check and
 * undo after a change, usage recording, and the code search.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/autoload-insight.php and the check in includes/autoload-page.php.
 */
final class AutoloadInsightTest extends EsOptimizerTestCase {

	/**
	 * Temporary folder for the code search.
	 *
	 * @var string
	 */
	private $folder = '';

	/**
	 * Remove the database double, request data, and the temporary folder.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $_SERVER['REQUEST_METHOD'], $_COOKIE['wordpress_logged_in_test'] );
		$_POST = array();
		$_GET  = array();

		if ( '' !== $this->folder ) {
			$this->remove( $this->folder );
		}

		delete_option( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION );
		delete_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION );
		parent::tearDown();
	}

	/**
	 * Build a database double whose flag reads return the rows and whose updates succeed.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows for get_results().
	 * @return void
	 */
	private function database( array $rows ): void {
		$database            = new wpdb();
		$database->results   = $rows;
		$database->responder = static fn ( string $sql ): int => str_starts_with( $sql, 'UPDATE' ) ? 1 : 0;
		$GLOBALS['wpdb']     = $database;
	}

	/**
	 * Post a switch-off of one option and return the redirect.
	 *
	 * @return string|null Redirect address.
	 */
	private function post_switch_off(): ?string {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'es_optimizer_autoload_action' => 'switch_off',
			'option_names'                 => array( 'plugin_cache' ),
		);

		return es_optimizer_autoload_process_request();
	}

	/**
	 * After a switch-off the home page and the dashboard are loaded; a server error undoes the change.
	 *
	 * @return void
	 */
	public function test_server_error_after_a_change_undoes_it(): void {
		$this->database( array( array( 'option_name' => 'plugin_cache', 'autoload' => 'on', 'option_bytes' => 9 ) ) );
		$GLOBALS['es_optimizer_test']['http'] = static fn ( string $url ): int => str_contains( $url, 'wp-admin' ) ? 500 : 200;

		$url = $this->post_switch_off();

		$this->assertStringContainsString( 'es_changed=1&es_check=failed&es_undone=1', (string) $url );
		$this->assertSame( array(), es_optimizer_autoload_get_log(), 'The undo restored the option and emptied the log.' );
		$this->assertStringContainsString( "UPDATE wp_options SET autoload = on WHERE option_name = plugin_cache AND autoload = 'off'", implode( "\n", $GLOBALS['wpdb']->queries ) );
		$requests = $GLOBALS['es_optimizer_test']['requests'];
		$this->assertStringStartsWith( 'https://site.example/?es-optimizer-check=', $requests[0][0], 'The home page, past any page cache.' );
		$this->assertArrayNotHasKey( 'cookies', $requests[0][1], 'The home page loads as a visitor.' );
		$this->assertSame( 'https://site.example/wp-admin/', $requests[1][0] );
		$this->assertArrayHasKey( 'cookies', $requests[1][1], 'The dashboard loads as the administrator.' );
		$this->assertTrue( $requests[1][1]['sslverify'], 'The login cookies go only to a server with this site\'s certificate.' );
		$this->assertSame( 0, $requests[1][1]['redirection'], 'And they follow no redirect to another one.' );
		$this->assertFalse( $requests[0][1]['sslverify'], 'The home page is requested without cookies, as WordPress requests its own site.' );
		$this->assertSame( 0, $requests[0][1]['redirection'] );
	}

	/**
	 * An option whose name is a number is restored too.
	 *
	 * @return void
	 */
	public function test_an_option_with_a_numeric_name_is_undone(): void {
		$this->database( array( array( 'option_name' => '12345', 'autoload' => 'on', 'option_bytes' => 9 ) ) );
		$GLOBALS['es_optimizer_test']['http'] = static fn (): int => 500;

		$this->assertStringContainsString( 'es_check=failed&es_undone=1', es_optimizer_autoload_switch_off_and_check( array( '12345' ) ) );
		$this->assertSame( array(), es_optimizer_autoload_get_log() );
	}

	/**
	 * A check that cannot reach the site undoes nothing and says so; a passing check says the pages load.
	 *
	 * @return void
	 */
	public function test_unreachable_or_passing_checks(): void {
		$this->database( array( array( 'option_name' => 'plugin_cache', 'autoload' => 'on', 'option_bytes' => 9 ) ) );
		$GLOBALS['es_optimizer_test']['http'] = static fn (): WP_Error => new WP_Error( 'http_request_failed', 'cURL error 28' );
		$this->assertStringContainsString( 'es_check=unchecked&es_undone=0', (string) $this->post_switch_off() );
		$this->assertArrayHasKey( 'plugin_cache', es_optimizer_autoload_get_log(), 'Nothing is undone without proof of a failure.' );

		$this->assertSame( 'ok', ( static function (): string {
			$GLOBALS['es_optimizer_test']['http'] = null;
			return es_optimizer_autoload_check_site();
		} )() );

		$lines = es_optimizer_autoload_get_result_lines( array( 'action' => 'switch_off', 'changed' => 1, 'skipped' => array(), 'check' => 'failed', 'undone' => 1, 'notice' => '' ) );
		$this->assertSame( 'error', $lines['type'] );
		$this->assertSame( array( 'After the change, the home page or the dashboard answered with a server error, so the change was undone: 1 option is loaded on every page again.' ), $lines['lines'], 'No claim that the option is switched off.' );
		$lines = es_optimizer_autoload_get_result_lines( array( 'action' => 'switch_off', 'changed' => 2, 'skipped' => array(), 'check' => 'ok', 'undone' => 0, 'notice' => '' ) );
		$this->assertSame( array( '2 options are no longer loaded on every page.', 'The home page and the dashboard still load.' ), $lines['lines'] );
		$this->assertSame( 'warning', $lines['type'] );
	}

	/**
	 * Only WordPress's own login cookies are sent back to the site.
	 *
	 * @return void
	 */
	public function test_check_sends_only_login_cookies(): void {
		if ( ! defined( 'LOGGED_IN_COOKIE' ) ) {
			define( 'LOGGED_IN_COOKIE', 'wordpress_logged_in_test' );
		}
		$_COOKIE[ LOGGED_IN_COOKIE ] = "abc\n<b>";
		$_COOKIE['other_cookie']     = 'secret';

		$this->assertSame( array( LOGGED_IN_COOKIE => 'abc' ), es_optimizer_autoload_auth_cookies(), 'Tags and line breaks are removed, as from any text.' );
		unset( $_COOKIE['other_cookie'] );
	}

	/**
	 * Starting a recording stores its end time, autoloaded; stopping and clearing delete what they must.
	 *
	 * @return void
	 */
	public function test_recording_start_stop_and_clear(): void {
		update_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION, array( 'pages' => 3, 'options' => array() ), false );
		$this->assertTrue( es_optimizer_autoload_start_recording( 60 ) );
		$until = (int) get_option( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION );
		$this->assertEqualsWithDelta( time() + 3600, $until, 5 );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION ), 'A new recording replaces the last results.' );

		es_optimizer_autoload_start_recording( 7 );
		$this->assertEqualsWithDelta( time() + 600, (int) get_option( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION ), 5, 'Any other length is 10 minutes.' );

		update_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION, array( 'pages' => 3, 'options' => array() ), false );
		$this->assertTrue( es_optimizer_autoload_stop_recording() );
		$this->assertSame( 3, es_optimizer_autoload_get_usage()['pages'], 'Stopping keeps the results.' );
		$this->assertTrue( es_optimizer_autoload_clear_usage() );
		$this->assertSame( 0, es_optimizer_autoload_get_usage()['pages'] );
	}

	/**
	 * A recording hooks in only while it runs, only on page loads, and ends itself when its time is up.
	 *
	 * @return void
	 */
	public function test_recording_starts_only_while_it_runs(): void {
		es_optimizer_autoload_init_recording();
		$this->assertFalse( es_optimizer_test_hook_priority( 'pre_option', 'es_optimizer_autoload_record_read' ), 'Nothing runs, and no query is made, without a recording.' );

		$GLOBALS['es_optimizer_test']['alloptions'] = array( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION => (string) ( time() + 60 ) );
		$GLOBALS['es_optimizer_test']['ajax']       = true;
		es_optimizer_autoload_init_recording();
		$this->assertFalse( es_optimizer_test_hook_priority( 'pre_option', 'es_optimizer_autoload_record_read' ), 'AJAX requests are not pages.' );

		$GLOBALS['es_optimizer_test']['ajax'] = false;
		es_optimizer_autoload_init_recording();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'pre_option', 'es_optimizer_autoload_record_read' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'shutdown', 'es_optimizer_autoload_save_reads' ) );

		es_optimizer_test_reset();
		update_option( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION, (string) ( time() - 1 ) );
		$GLOBALS['es_optimizer_test']['alloptions'] = array( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION => (string) ( time() - 1 ) );
		es_optimizer_autoload_init_recording();
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION ), 'An expired recording ends.' );
		$this->assertFalse( es_optimizer_test_hook_priority( 'pre_option', 'es_optimizer_autoload_record_read' ) );
	}

	/**
	 * A file maps to the plugin or theme it belongs to.
	 *
	 * @return void
	 */
	public function test_reader_from_file(): void {
		$roots = array(
			'plugin' => array( '/srv/wp/wp-content/plugins/', '/srv/wp/wp-content/mu-plugins/' ),
			'theme'  => array( '/srv/wp/wp-content/themes/' ),
		);

		$this->assertSame( 'plugin:elementor', es_optimizer_autoload_reader_from_file( '/srv/wp/wp-content/plugins/elementor/core/app.php', $roots ) );
		$this->assertSame( 'plugin:hello', es_optimizer_autoload_reader_from_file( '/srv/wp/wp-content/plugins/hello.php', $roots ), 'A single-file plugin.' );
		$this->assertSame( 'plugin:loader', es_optimizer_autoload_reader_from_file( '/srv/wp/wp-content/mu-plugins/loader.php', $roots ) );
		$this->assertSame( 'theme:astra', es_optimizer_autoload_reader_from_file( '/srv/wp/wp-content/themes/astra/functions.php', $roots ) );
		$this->assertNull( es_optimizer_autoload_reader_from_file( '/srv/wp/wp-includes/option.php', $roots ) );
	}

	/**
	 * Each read option is counted once per page, with the first plugin or theme that read it.
	 *
	 * @return void
	 */
	public function test_saved_reads_count_pages_and_keep_the_reader(): void {
		update_option(
			ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION,
			array(
				'pages'   => 2,
				'options' => array(
					'seen'      => array( 'pages' => 2, 'reader' => 'core' ),
					'attributed' => array( 'pages' => 1, 'reader' => 'plugin:first' ),
				),
			),
			false
		);
		$GLOBALS['es_optimizer_test']['alloptions'] = array( 'seen' => 1, 'attributed' => 1, 'new_option' => 1 );
		es_optimizer_autoload_record_read( false, 'seen' );
		es_optimizer_autoload_record_read( false, 'seen' );
		es_optimizer_autoload_record_read( false, 'made_up_by_a_visitor' );
		es_optimizer_autoload_record_read( false, 'attributed' );
		$this->assertSame( 'kept', es_optimizer_autoload_record_read( 'kept', 'new_option' ), 'The filter passes the value on.' );

		es_optimizer_autoload_save_reads();
		$usage = es_optimizer_autoload_get_usage();

		$this->assertSame( 3, $usage['pages'] );
		$this->assertSame( 3, $usage['options']['seen']['pages'], 'Two reads on one page count once.' );
		$this->assertSame( 'plugin:first', $usage['options']['attributed']['reader'], 'The first known reader stays.' );
		$this->assertSame( 1, $usage['options']['new_option']['pages'] );
		$this->assertArrayNotHasKey( 'made_up_by_a_visitor', $usage['options'], 'Only options loaded on every page are kept.' );
		$this->assertFalse( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION ], 'The results are never autoloaded.' );
	}

	/**
	 * Other people's page loads are kept once per wait, an administrator's always.
	 *
	 * @return void
	 */
	public function test_visitors_cannot_make_every_request_save(): void {
		$GLOBALS['es_optimizer_test']['alloptions']   = array( 'seen' => 1 );
		$GLOBALS['es_optimizer_test']['capabilities'] = array();
		es_optimizer_autoload_record_read( false, 'seen' );

		es_optimizer_autoload_save_reads();
		es_optimizer_autoload_save_reads();
		$this->assertSame( 1, es_optimizer_autoload_get_usage()['pages'] );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		es_optimizer_autoload_save_reads();
		$this->assertSame( 2, es_optimizer_autoload_get_usage()['pages'] );

		$GLOBALS['es_optimizer_test']['capabilities'] = array();
		delete_transient( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_WAIT_TRANSIENT );
		es_optimizer_autoload_save_reads();
		$this->assertSame( 3, es_optimizer_autoload_get_usage()['pages'], 'After the wait a visitor counts again.' );
	}

	/**
	 * A request that ends while the plugins load counts as a visitor's: WordPress cannot tell yet whose it is.
	 *
	 * @return void
	 */
	public function test_a_request_that_ends_early_asks_for_no_user(): void {
		$GLOBALS['es_optimizer_test']['alloptions']   = array( 'seen' => 1 );
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$GLOBALS['es_optimizer_test']['not_done']     = array( 'plugins_loaded' );
		es_optimizer_autoload_record_read( false, 'seen' );

		es_optimizer_autoload_save_reads();
		es_optimizer_autoload_save_reads();
		$this->assertSame( 1, es_optimizer_autoload_get_usage()['pages'], 'Only one counts within the wait, as for a visitor.' );
	}

	/**
	 * One code search runs at a time; a database without locks does not stop the search.
	 *
	 * @return void
	 */
	public function test_one_code_search_at_a_time(): void {
		$asked             = array();
		$answer            = '0';
		$database          = new wpdb();
		$database->var_for = static function ( string $sql ) use ( &$asked, &$answer ): ?string {
			$asked[] = $sql;

			return $answer;
		};
		$GLOBALS['wpdb']   = $database;
		$search            = fn (): string => $this->capture( static fn () => es_optimizer_autoload_render_code_search( array( 'wpseo_titles' ), array() ) );

		$this->assertStringContainsString( 'Another code search is running.', $search() );
		$this->assertCount( 1, $asked );
		$this->assertMatchesRegularExpression( '/^SELECT GET_LOCK\(es_optimizer_search_[0-9a-f]{40}, 0\)$/', $asked[0] );
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['transients'] ?? array(), 'Nothing was searched.' );

		foreach ( array( '1', null ) as $answer ) {
			$asked = array();
			$this->assertStringContainsString( 'were searched', $search() );
			$this->assertSame( str_replace( array( 'GET_LOCK', ', 0)' ), array( 'RELEASE_LOCK', ')' ), $asked[0] ), $asked[1] ?? '', 'The same lock is released.' );
		}

		$name                  = es_optimizer_autoload_search_lock_name( $database );
		$database->prefix      = 'wp_5_';
		$this->assertSame( $name, es_optimizer_autoload_search_lock_name( $database ), 'Every site of a network shares the lock.' );
		$database->base_prefix = 'other_';
		$this->assertNotSame( $name, es_optimizer_autoload_search_lock_name( $database ) );
	}

	/**
	 * Only addresses on the site's own host and port are its own.
	 *
	 * @return void
	 */
	public function test_own_addresses(): void {
		foreach ( array( 'https://site.example/a', 'http://SITE.example/?p=1' ) as $url ) {
			$this->assertTrue( es_optimizer_autoload_is_own_url( $url ), $url );
		}

		foreach ( array( '', '/a', '//site.example/a', 'ftp://site.example/', 'https://site.example:8443/', 'https://site.example.evil.test/', 'https://site.example@evil.test/', 'https://user@site.example/', 'http://127.0.0.1/', 'https:///x' ) as $url ) {
			$this->assertFalse( es_optimizer_autoload_is_own_url( $url ), $url );
		}

		$GLOBALS['es_optimizer_test']['home'] = 'http://localhost:8080';
		$this->assertTrue( es_optimizer_autoload_is_own_url( 'http://localhost:8080/x' ) );
		$this->assertFalse( es_optimizer_autoload_is_own_url( 'http://localhost:3306/' ) );
	}

	/**
	 * A redirect is one of the five statuses that send a browser to another address.
	 *
	 * @return void
	 */
	public function test_five_statuses_are_redirects(): void {
		$redirects = array_filter( range( 200, 599 ), static fn ( int $status ): bool => es_optimizer_autoload_is_redirect( array( 'response' => array( 'code' => $status ) ) ) );

		$this->assertSame( array( 301, 302, 303, 307, 308 ), array_values( $redirects ) );
	}

	/**
	 * The site check follows redirects of front-end pages on the site itself, at most three, and none elsewhere.
	 *
	 * @return void
	 */
	public function test_the_site_check_stays_on_the_site(): void {
		$front   = static function ( callable $http ): array {
			$GLOBALS['es_optimizer_test']['http']     = $http;
			$GLOBALS['es_optimizer_test']['requests'] = array();
			$status                                   = es_optimizer_autoload_check_pages( array( 'https://site.example/' ), array() );

			return array( $status, array_slice( array_column( $GLOBALS['es_optimizer_test']['requests'], 0 ), 1 ) );
		};
		$is_home = static fn ( string $url ): bool => str_contains( $url, 'es-optimizer-check' );

		$this->assertSame( array( 'failed', array( 'https://site.example/en/' ) ), $front( static fn ( string $url ): string|int => $is_home( $url ) ? '/en/' : 500 ) );
		$this->assertSame( array( 'ok', array( 'https://site.example/en/' ) ), $front( static fn ( string $url ): string|int => $is_home( $url ) ? '/en/' : 200 ) );
		$this->assertSame( array( 'unchecked', array() ), $front( static fn (): string => 'http://169.254.169.254/latest/' ), 'A redirect to another address is not followed, so no page was seen.' );
		$this->assertSame( array( 'unchecked', array_fill( 0, 3, 'https://site.example/loop' ) ), $front( static fn (): string => '/loop' ), 'A loop shows no page either.' );

		foreach ( $GLOBALS['es_optimizer_test']['requests'] as $request ) {
			$this->assertSame( 0, $request[1]['redirection'], 'WordPress itself follows nothing.' );
		}

		$GLOBALS['es_optimizer_test']['requests'] = array();
		$this->assertSame( 'ok', es_optimizer_autoload_check_pages( array(), array( 'https://site.example/wp-admin/' ) ), 'A dashboard that redirects has loaded.' );
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['requests'], 'A request with login cookies follows no redirect at all.' );
	}

	/**
	 * Stored results that are malformed read as empty, and short names are not searched.
	 *
	 * @return void
	 */
	public function test_stored_evidence_is_read_defensively(): void {
		update_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION, 'not an array', false );
		$this->assertSame( array( 'pages' => 0, 'options' => array() ), es_optimizer_autoload_get_usage() );

		update_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION, array( 'pages' => '4', 'options' => array( 'good' => array( 'pages' => 2 ), 'bad' => 'x' ) ), false );
		$this->assertSame( array( 'pages' => 4, 'options' => array( 'good' => array( 'pages' => 2, 'reader' => 'core' ) ) ), es_optimizer_autoload_get_usage() );

		$this->assertNull( es_optimizer_autoload_code_entry( 'x' ) );
		$this->assertNull( es_optimizer_autoload_code_entry( array( 'found' => 'x' ) ) );
		$this->assertSame( array( 'found' => array( 'plugin:a' ), 'searched' => false ), es_optimizer_autoload_code_entry( array( 'found' => array( 'plugin:a', 3 ) ) ) );

		$this->assertSame( array( 'results' => array(), 'complete' => true, 'checked' => array() ), es_optimizer_autoload_find_in_code( array( 'abc', '' ), array() ), 'Names under four characters match too much code to mean anything.' );
	}

	/**
	 * Each check result and recording action has its own message.
	 *
	 * @return void
	 */
	public function test_check_and_notice_messages(): void {
		$this->assertSame( 'The home page and the dashboard still load.', es_optimizer_autoload_get_check_message( 'ok', 0 ) );
		$this->assertStringEndsWith( 'so the change was undone: 3 options are loaded on every page again.', es_optimizer_autoload_get_check_message( 'failed', 3 ) );
		$this->assertStringStartsWith( 'The site could not be checked', es_optimizer_autoload_get_check_message( 'unchecked', 0 ) );
		$this->assertSame( '', es_optimizer_autoload_get_check_message( 'none', 0 ) );

		$this->assertStringStartsWith( 'Recording stopped.', es_optimizer_autoload_get_notice_message( 'recording_stopped' ) );
		$this->assertSame( 'The recorded results were cleared.', es_optimizer_autoload_get_notice_message( 'results_cleared' ) );
		$this->assertStringStartsWith( 'The recording could not be changed.', es_optimizer_autoload_get_notice_message( 'anything else' ) );
	}

	/**
	 * The code search finds quoted names in PHP files, skips what it must, and stops at its time limit.
	 *
	 * @return void
	 */
	public function test_code_search(): void {
		$this->folder = sys_get_temp_dir() . '/es-optimizer-search-' . getmypid();
		$this->write( 'plugins/seo/inc/settings.php', "<?php get_option( 'wpseo_titles' ); update_option( \"wpseo_social\", 1 );" );
		$this->write( 'plugins/seo/node_modules/x.php', "<?php get_option( 'hidden_in_modules' );" );
		$this->write( 'plugins/seo/readme.txt', "'wpseo_in_text'" );
		$this->write( 'themes/astra/functions.php', "<?php \$a = get_option( 'astra-settings' ); // wpseo_titles unquoted" );
		$sources = array(
			array( 'type' => 'plugin', 'slug' => 'seo', 'name' => 'SEO', 'active' => true, 'keys' => array(), 'path' => $this->folder . '/plugins/seo' ),
			array( 'type' => 'theme', 'slug' => 'astra', 'name' => 'Astra', 'active' => true, 'keys' => array(), 'path' => $this->folder . '/themes/astra' ),
		);

		$search = es_optimizer_autoload_find_in_code( array( 'wpseo_titles', 'wpseo_social', 'astra-settings', 'hidden_in_modules', 'wpseo_in_text', 'gone_option', 'ab' ), $sources );

		$this->assertTrue( $search['complete'] );
		$this->assertSame( array( 'plugin:seo' ), $search['results']['wpseo_titles']['found'], 'An unquoted mention is not a use.' );
		$this->assertSame( array( 'plugin:seo' ), $search['results']['wpseo_social']['found'] );
		$this->assertSame( array( 'theme:astra' ), $search['results']['astra-settings']['found'] );
		$this->assertSame( array( 'found' => array(), 'searched' => true ), $search['results']['hidden_in_modules'], 'node_modules is skipped.' );
		$this->assertSame( array(), $search['results']['wpseo_in_text']['found'], 'Only PHP files are read.' );
		$this->assertSame( array( 'found' => array(), 'searched' => true ), $search['results']['gone_option'] );
		$this->assertArrayNotHasKey( 'ab', $search['results'], 'Names under four characters are not searched.' );

		$timed_out = es_optimizer_autoload_find_in_code( array( 'wpseo_titles', 'gone_option' ), $sources, -1.0 );
		$this->assertFalse( $timed_out['complete'] );
		$this->assertFalse( $timed_out['results']['gone_option']['searched'], 'An unfinished search proves nothing.' );

		$this->assertTrue( es_optimizer_autoload_search_and_keep( array( 'wpseo_titles' ), $sources ) );
		$this->assertSame( array( 'plugin:seo' ), es_optimizer_autoload_get_code_results( $sources )['wpseo_titles']['found'] );
		$this->assertSame( array(), es_optimizer_autoload_get_code_results( array_slice( $sources, 0, 1 ) ), 'Kept results end when the plugins or themes change.' );
	}

	/**
	 * The folder of a plugin can be a link, and its code is read; a link inside a plugin is not followed.
	 *
	 * Windows lets only administrators create links. There the folder itself stands in for its link; CI runs on Linux.
	 *
	 * @return void
	 */
	public function test_code_search_follows_the_link_to_a_plugin(): void {
		$this->folder = sys_get_temp_dir() . '/es-optimizer-link-' . getmypid();
		$this->write( 'work/seo/seo.php', "<?php get_option( 'linked_option' );" );
		$this->write( 'elsewhere/other.php', "<?php get_option( 'outside_option' );" );
		$path = $this->folder . '/work/seo';

		if ( 'Windows' !== PHP_OS_FAMILY ) {
			$path = $this->folder . '/linked';
			symlink( $this->folder . '/work/seo', $path );
			symlink( $this->folder . '/elsewhere', $this->folder . '/work/seo/inner' );
		}

		$source = array( 'type' => 'plugin', 'slug' => 'seo', 'name' => 'SEO', 'active' => true, 'keys' => array(), 'path' => $path );
		$search = es_optimizer_autoload_find_in_code( array( 'linked_option', 'outside_option' ), array( $source ) );

		$this->assertSame( array( 'plugin:seo' ), $search['results']['linked_option']['found'] );
		$this->assertSame( array(), $search['results']['outside_option']['found'] );
	}

	/**
	 * Adding, removing, or replacing a plugin or theme ends the kept results, also when no version tells them apart.
	 *
	 * @return void
	 */
	public function test_signature_names_every_plugin_and_theme(): void {
		$source     = static fn ( string $type, string $slug ): array => array( 'type' => $type, 'slug' => $slug, 'name' => 'Any', 'active' => true, 'keys' => array(), 'path' => '/any' );
		$signatures = array(
			es_optimizer_autoload_sources_signature( array() ),
			es_optimizer_autoload_sources_signature( array( $source( 'plugin', 'seo' ) ) ),
			es_optimizer_autoload_sources_signature( array( $source( 'theme', 'seo' ) ) ),
			es_optimizer_autoload_sources_signature( array( $source( 'plugin', 'shop' ) ) ),
			es_optimizer_autoload_sources_signature( array( $source( 'plugin', 'seo' ), $source( 'plugin', 'shop' ) ) ),
		);

		$this->assertSame( $signatures, array_unique( $signatures ) );
	}

	/**
	 * An update can bring code that uses a name, so the results of the search before it no longer count.
	 *
	 * @return void
	 */
	public function test_kept_code_results_end_with_an_update(): void {
		$installed = array(
			'plugins' => array( 'seo/seo.php' => array( 'Name' => 'SEO', 'Version' => '1.0' ), 'old/old.php' => array( 'Name' => 'Without a version' ) ),
			'themes'  => array( 'astra' => new Es_Optimizer_Test_Theme( array( 'Name' => 'Astra', 'Version' => '4.0' ), '/srv/wp/wp-content/themes/astra' ) ),
		);
		$updated   = array(
			'a plugin'  => array( 'plugins' => array_replace_recursive( $installed['plugins'], array( 'seo/seo.php' => array( 'Version' => '1.1' ) ) ) ),
			'a theme'   => array( 'themes' => array( 'astra' => new Es_Optimizer_Test_Theme( array( 'Name' => 'Astra', 'Version' => '4.1' ), '/srv/wp/wp-content/themes/astra' ) ) ),
			'WordPress' => array( 'wp_version' => '7.3' ),
		);
		$GLOBALS['es_optimizer_test'] = $installed + $GLOBALS['es_optimizer_test'];
		$this->assertTrue( es_optimizer_autoload_search_and_keep( array( 'gone_option' ), array() ) );
		$before = $GLOBALS['es_optimizer_test'];
		$this->assertArrayHasKey( 'gone_option', es_optimizer_autoload_get_code_results( array() ) );
		$this->assertSame( array( ES_SITE_OPTIMIZER_VERSION, '7.2', '1.0', '', '4.0' ), es_optimizer_autoload_get_versions(), 'An update of this plugin counts too.' );

		foreach ( $updated as $what => $change ) {
			$GLOBALS['es_optimizer_test'] = $change + $before;
			$this->assertSame( array(), es_optimizer_autoload_get_code_results( array() ), $what );
		}
	}

	/**
	 * Long names are searched in several patterns, a pattern that fails proves nothing, and numeric names keep their results.
	 *
	 * @return void
	 */
	public function test_code_search_with_long_and_numeric_names_and_failing_patterns(): void {
		$this->folder = sys_get_temp_dir() . '/es-optimizer-long-' . getmypid();
		$this->write( 'plugins/seo/a.php', "<?php get_option( 'wpseo_titles' ); get_option( '1234567' );" );
		$sources = array( array( 'type' => 'plugin', 'slug' => 'seo', 'name' => 'SEO', 'active' => true, 'keys' => array(), 'path' => $this->folder . '/plugins/seo' ) );

		// What an author could store: 60 keys of 255 four-byte characters, and 40 with a separator after every letter.
		$names = array( 'wpseo_titles' );
		foreach ( range( 100, 159 ) as $number ) {
			$names[] = $number . str_repeat( '😀', 252 );
		}
		foreach ( range( 100, 139 ) as $number ) {
			$names[] = $number . str_repeat( 'a_', 126 );
		}
		$search = es_optimizer_autoload_find_in_code( $names, $sources );
		$this->assertTrue( $search['complete'], preg_last_error_msg() );
		$this->assertSame( array( 'plugin:seo' ), $search['results']['wpseo_titles']['found'], 'Long names do not hide the others.' );

		$patterns = es_optimizer_autoload_alternatives( $names, '[\'"]' );
		$this->assertGreaterThan( 1, count( $patterns ) );
		foreach ( es_optimizer_autoload_alternatives( array_map( strval( ... ), range( 1000, 9999 ) ), '' ) as $pattern ) {
			$this->assertSame( 0, preg_match( $pattern, '' ), 'Short names, which take the most room, compile too.' );
		}

		$this->assertNull( es_optimizer_autoload_matches( array( '/(a)/', '/(?:\D+|<\d+>)*([!?])/' ), str_repeat( 'foobar ', 20000 ) ), 'A match that fails is not "no match".' );
		$hits = array( 'names' => array(), 'prefixes' => array(), 'parts' => array(), 'checked' => array() );
		$bad  = array( 'names' => array( '/(?:\D+|<\d+>)*([!?])/' ), 'prefixes' => array(), 'parts' => array() );
		$this->write( 'plugins/seo/b.php', str_repeat( 'foobar ', 20000 ) );
		$this->assertFalse( es_optimizer_autoload_search_sources( $sources, $bad, microtime( true ) + 20, $hits ), 'Such a search is not complete.' );

		$this->assertTrue( es_optimizer_autoload_search_and_keep( array( 'wpseo_titles' ), $sources ) );
		$this->assertTrue( es_optimizer_autoload_search_and_keep( array( '1234567' ), $sources ) );
		$kept = es_optimizer_autoload_get_code_results( $sources );
		$this->assertSame( array( 'plugin:seo' ), $kept['1234567']['found'] ?? null, 'A numeric name keeps its own result.' );
		$this->assertArrayHasKey( 'wpseo_titles', $kept );
	}

	/**
	 * A name built at runtime counts as found where code has its longest prefix of two or more words;
	 * active owners come first; and a name code looks up in the autoloaded options is listed as checked.
	 * Found on real sites: Google Listings & Ads builds '_wc_gla_' keys, Jetpack and Action Scheduler
	 * build option names, WP Crontrol checks wp_load_alloptions(), and several plugins bundle Action Scheduler.
	 *
	 * @return void
	 */
	public function test_code_search_finds_runtime_names_and_autoload_checks(): void {
		$this->folder = sys_get_temp_dir() . '/es-optimizer-prefix-' . getmypid();
		$this->write( 'plugins/gla/src/meta.php', "<?php update_post_meta( \$id, '_wc_gla_' . \$field, \$value ); \$lock = 'action_scheduler_lock_' . \$type;" );
		$this->write( 'plugins/lms/lesson.php', "<?php update_post_meta( \$lesson, '_order_' . \$course_id, \$position );" );
		$this->write( 'plugins/old-cache/vendor/as.php', "<?php get_option( 'as_has_wp_comment_logs' );" );
		$this->write( 'plugins/shop/vendor/as.php', "<?php get_option( 'as_has_wp_comment_logs' ); \$x = 'woocommerce_' . \$id;" );
		$this->write( 'plugins/cron/log.php', "<?php if ( ! array_key_exists( 'crontrol_log', wp_load_alloptions() ) ) { return; } \$alloptions = 1; get_option( 'far_away_option' );" );
		$sources = array(
			array( 'type' => 'plugin', 'slug' => 'gla', 'name' => 'GLA', 'active' => true, 'keys' => array(), 'path' => $this->folder . '/plugins/gla' ),
			array( 'type' => 'plugin', 'slug' => 'old-cache', 'name' => 'Old Cache', 'active' => false, 'keys' => array(), 'path' => $this->folder . '/plugins/old-cache' ),
			array( 'type' => 'plugin', 'slug' => 'shop', 'name' => 'Shop', 'active' => true, 'keys' => array(), 'path' => $this->folder . '/plugins/shop' ),
			array( 'type' => 'plugin', 'slug' => 'cron', 'name' => 'Cron', 'active' => true, 'keys' => array(), 'path' => $this->folder . '/plugins/cron' ),
		);

		$sources[] = array( 'type' => 'plugin', 'slug' => 'lms', 'name' => 'LMS', 'active' => true, 'keys' => array(), 'path' => $this->folder . '/plugins/lms' );
		$search = es_optimizer_autoload_find_in_code( array( '_order_20', '_wc_gla_sync_status', 'action_scheduler_lock_async-request-runner', 'as_has_wp_comment_logs', 'woocommerce_gone_addon_key', 'crontrol_log', 'far_away_option', 'never_anywhere_key' ), $sources );

		$this->assertSame( array( 'plugin:gla' ), $search['results']['_wc_gla_sync_status']['found'], 'Built from the prefix "_wc_gla_".' );
		$this->assertSame( array( 'plugin:lms' ), $search['results']['_order_20']['found'], 'Built from "_order_" and an ID.' );
		$this->assertSame( array( 'plugin:gla' ), $search['results']['action_scheduler_lock_async-request-runner']['found'], 'The longest matching prefix wins.' );
		$this->assertSame( array( 'plugin:old-cache', 'plugin:shop' ), $search['results']['as_has_wp_comment_logs']['found'] );
		$this->assertSame( array(), $search['results']['woocommerce_gone_addon_key']['found'], 'A one-word prefix such as "woocommerce_" proves nothing.' );
		$this->assertSame( array(), $search['results']['never_anywhere_key']['found'] );
		$this->assertSame( array( 'crontrol_log' ), $search['checked'], 'Only the name next to wp_load_alloptions() is checked.' );
		$this->assertSame( array( 'action_scheduler_lock_async-request-', 'action_scheduler_lock_async-', 'action_scheduler_lock_', 'action_scheduler_' ), es_optimizer_autoload_prefixes_of( 'action_scheduler_lock_async-request-runner' ) );
		$this->assertSame( array( '_wc_gla_sync_', '_wc_gla_' ), es_optimizer_autoload_prefixes_of( '_wc_gla_sync_status' ) );
		$this->assertSame( array(), es_optimizer_autoload_prefixes_of( 'woocommerce_x' ) );
		$this->assertSame( array( '_order_' ), es_optimizer_autoload_prefixes_of( '_order_20' ), 'One word is enough before an ID.' );
		$this->assertSame( array(), es_optimizer_autoload_prefixes_of( '_order_x20' ) );

		$shop = es_optimizer_autoload_guess_source( 'as_has_wp_comment_logs', $sources, $search['results']['as_has_wp_comment_logs'] );
		$this->assertSame( 'Shop (active plugin)', $shop['label'], 'An active plugin is preferred to an inactive one that bundles the same code.' );
		$this->assertNull( es_optimizer_autoload_found_source( array( 'plugin:missing' ), $sources ) );
		$this->assertSame( 'Old Cache', es_optimizer_autoload_found_source( array( 'plugin:old-cache' ), $sources )['name'], 'Only an inactive one: that one.' );

		$this->assertTrue( es_optimizer_autoload_search_and_keep( array( 'crontrol_log', 'far_away_option' ), $sources ) );
		$this->assertSame( array( 'crontrol_log' ), es_optimizer_autoload_get_checked_names() );
		$this->assertTrue( es_optimizer_autoload_search_and_keep( array( 'far_away_option' ), $sources ) );
		$this->assertSame( array( 'crontrol_log' ), es_optimizer_autoload_get_checked_names(), 'A later search of other names keeps the list.' );

		// A prefix in one place and the rest as a constant, as Google Listings & Ads does: 'gla_' . 'merchant_id'.
		$this->write( 'plugins/gla/src/options.php', "<?php const MERCHANT_ID = 'merchant_id'; function opt( \$n ) { return get_option( 'gla_' . \$n ); }" );
		$this->write( 'plugins/shop/vendor/constants.php', "<?php const X = 'merchant_id';" );
		// Several files of one plugin outrank one file of another: The Events Calendar against a compatibility file in Jetpack Boost.
		$this->write( 'plugins/events/a.php', "<?php get_post_meta( 1, '_EventAllDay', true );" );
		$this->write( 'plugins/events/b.php', "<?php update_post_meta( 1, '_EventAllDay', 'yes' );" );
		$this->write( 'plugins/boost/compat.php', "<?php \$skip = array( '_EventAllDay' );" );
		$more   = array(
			array( 'type' => 'plugin', 'slug' => 'boost', 'name' => 'Boost', 'active' => true, 'keys' => array(), 'path' => $this->folder . '/plugins/boost' ),
			array( 'type' => 'plugin', 'slug' => 'events', 'name' => 'Events', 'active' => true, 'keys' => array(), 'path' => $this->folder . '/plugins/events' ),
		);
		$second = es_optimizer_autoload_find_in_code( array( 'gla_merchant_id', '_EventAllDay', 'gla_unknown_setting' ), array_merge( $sources, $more ) );

		$this->assertSame( array( 'plugin:gla' ), $second['results']['gla_merchant_id']['found'], 'The prefix and the rest in the same plugin.' );
		$this->assertSame( array( 'plugin:events', 'plugin:boost' ), $second['results']['_EventAllDay']['found'], 'Most files first.' );
		$this->assertSame( array(), $second['results']['gla_unknown_setting']['found'], 'The prefix alone proves nothing.' );
		$this->assertSame( array( array( 'gla_merchant_', 'id_x' ), array( 'gla_', 'merchant_id_x' ) ), es_optimizer_autoload_splits_of( 'gla_merchant_id_x' ) );
		$this->assertSame( array( 'b', 'a' ), es_optimizer_autoload_by_frequency( array( 'a', 'b', 'b' ) ) );
		$this->assertSame( array(), es_optimizer_autoload_alternatives( array(), '' ) );

		$core = es_optimizer_autoload_get_sources();
		$this->assertSame( array( 'core', 'wp-includes', 'WordPress' ), array( $core[0]['type'], $core[0]['slug'], $core[0]['name'] ), 'WordPress\'s own code is searched too.' );
		$this->assertSame( 'wp-admin', $core[1]['slug'] );
		$this->assertSame( 'WordPress', es_optimizer_autoload_source_label( $core[0] ) );

		$GLOBALS['es_optimizer_test']['transients']['es_optimizer_autoload_code'] = array( 'checked' => array( 'x', 3 ) );
		$this->assertSame( array( 'x' ), es_optimizer_autoload_get_checked_names() );
		$GLOBALS['es_optimizer_test']['transients']['es_optimizer_autoload_code'] = 'junk';
		$this->assertSame( array(), es_optimizer_autoload_get_checked_names() );
	}

	/**
	 * The recording actions post through the checked form and come back with a notice.
	 *
	 * @return void
	 */
	public function test_recording_actions_and_notices(): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'es_optimizer_autoload_action' => 'record_start', 'minutes' => '60' );

		$this->assertStringEndsWith( '&es_notice=recording_started', (string) es_optimizer_autoload_process_request() );
		$this->assertSame( array( 'es_optimizer_autoload' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );

		$_POST = array( 'es_optimizer_autoload_action' => 'record_stop' );
		$this->assertStringEndsWith( '&es_notice=recording_stopped', (string) es_optimizer_autoload_process_request() );
		$_POST = array( 'es_optimizer_autoload_action' => 'record_clear' );
		$this->assertStringEndsWith( '&es_notice=results_cleared', (string) es_optimizer_autoload_process_request() );

		$_GET  = array( 'es_notice' => 'recording_started' );
		$lines = es_optimizer_autoload_get_result_lines( (array) es_optimizer_autoload_read_result() );
		$this->assertSame( 'success', $lines['type'] );
		$this->assertStringStartsWith( 'Recording started.', $lines['lines'][0] );
	}

	/**
	 * The list shows the recording controls, the code search button with its nonce, and the pages that read each option.
	 *
	 * @return void
	 */
	public function test_list_shows_the_evidence(): void {
		$database          = new wpdb();
		$database->var     = 2;
		$database->results = array(
			array( 'option_name' => 'seen_option', 'option_bytes' => 900, 'autoload' => 'on' ),
			array( 'option_name' => 'unseen_option', 'option_bytes' => 600, 'autoload' => 'on' ),
		);
		$GLOBALS['wpdb']   = $database;
		update_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION, array( 'pages' => 4, 'options' => array( 'seen_option' => array( 'pages' => 4, 'reader' => 'core' ) ) ), false );
		$_GET = array( 'page' => 'es-optimizer-settings', 'tab' => 'autoload' );

		$page = $this->capture( 'es_optimizer_settings_page' );

		$this->assertStringContainsString( 'value="record_start"', $page );
		$this->assertStringContainsString( 'value="record_clear"', $page );
		$this->assertStringContainsString( 'name="es_find" value="nonce-es_optimizer_autoload_find"', $page );
		$this->assertStringContainsString( '<td class="column-usage" data-colname="Read on">4 of 4 recorded pages</td>', $page );
		$this->assert_cells_name_their_columns( $page );
		$this->assertStringContainsString( '<td class="column-usage" data-colname="Read on">No recorded page</td>', $page );
		$this->assertStringNotContainsString( 'The installed plugins and themes were searched', $page, 'The search runs only from its button.' );

		$_GET['es_find'] = 'forged';
		$this->assertStringNotContainsString( 'The installed plugins and themes were searched', $this->capture( 'es_optimizer_settings_page' ), 'A wrong nonce runs nothing.' );
		$_GET['es_find'] = 'nonce-es_optimizer_autoload_find';
		$this->assertStringContainsString( 'The installed plugins and themes were searched', $this->capture( 'es_optimizer_settings_page' ) );

		$GLOBALS['es_optimizer_test']['alloptions'] = array( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION => (string) ( time() + 300 ) );
		$_GET = array( 'page' => 'es-optimizer-settings', 'tab' => 'autoload' );
		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'value="record_stop"', $page );
		$this->assertStringContainsString( '4 pages so far.', $page );
	}

	/**
	 * Write a file under the temporary folder.
	 *
	 * @param string $relative Path below the folder.
	 * @param string $content  Content.
	 * @return void
	 */
	private function write( string $relative, string $content ): void {
		$path = $this->folder . '/' . $relative;

		if ( ! is_dir( dirname( $path ) ) ) {
			mkdir( dirname( $path ), 0777, true );
		}

		file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
	}

	/**
	 * Remove a folder and everything in it.
	 *
	 * @param string $path Folder.
	 * @return void
	 */
	private function remove( string $path ): void {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $item ) {
			// The path is a folder the test created under the system temp folder.
			// nosemgrep: php.lang.security.unlink-use.unlink-use
			$item->isDir() && ! $item->isLink() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture cleanup.
		}

		rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture cleanup.
	}
}
