<?php
/**
 * Tests for the Users tab: requests, the confirmation before deletion, the result notices,
 * the optional mail check, and the markup of the lists.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/users-page.php with the doubles from the bootstrap.
 */
final class UsersPageTest extends EsOptimizerTestCase {

	/**
	 * Start each test with no scan and the capabilities to manage users.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->forget();
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users', 'edit_user', 'delete_user' );
		$GLOBALS['es_optimizer_test']['user_id']      = 1;
		$database                                     = new wpdb();
		$database->col_for                            = static fn (): array => array();
		$GLOBALS['wpdb']                              = $database;
	}

	/**
	 * Remove request data, the database double, and the options after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $_SERVER['REQUEST_METHOD'] );
		$_POST = array();
		$_GET  = array();
		$this->forget();
		parent::tearDown();
	}

	/**
	 * Delete the Users options.
	 *
	 * @return void
	 */
	private function forget(): void {
		foreach ( array( ES_SITE_OPTIMIZER_USERS_SCAN_OPTION, ES_SITE_OPTIMIZER_USERS_MAIL_OPTION, ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ) as $option ) {
			unset( $GLOBALS['es_optimizer_test_options'][ $option ] );
		}
	}

	/**
	 * Store a scan with the given users.
	 *
	 * @param array<int, array<string, mixed>> $users Entries by user ID.
	 * @return void
	 */
	private function store_scan( array $users ): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ] = array(
			'time'    => 1700000000,
			'seconds' => 0.5,
			'scanned' => 40,
			'users'   => $users,
		);
	}

	/**
	 * Post a Users form.
	 *
	 * @param array<string, mixed> $fields Form fields.
	 * @return void
	 */
	private function post( array $fields ): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $fields;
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

	public function test_nothing_happens_without_the_form_or_on_a_network(): void {
		$this->assertNull( es_optimizer_users_process_request() );

		$this->post( array( 'es_optimizer_users_action' => 'block' ) );
		$GLOBALS['es_optimizer_test']['multisite'] = true;
		$this->assertNull( es_optimizer_users_process_request(), 'The tab does not exist on a network.' );
	}

	public function test_a_request_needs_both_capabilities_and_the_nonce(): void {
		$this->post( array( 'es_optimizer_users_action' => 'scan' ) );
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );

		$this->assertSame( 'You do not have sufficient permissions to manage users.', $this->die_message( 'es_optimizer_users_process_request' ) );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users' );
		$GLOBALS['es_optimizer_test']['nonce_ok']     = false;
		$this->assertSame( 'The link you followed has expired.', $this->die_message( 'es_optimizer_users_process_request' ) );
		$this->assertSame( array( 'es_optimizer_users' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );
	}

	public function test_an_unknown_action_stops_the_request(): void {
		$this->post( array( 'es_optimizer_users_action' => 'delete_all' ) );

		$this->assertSame( 'Unknown action.', $this->die_message( 'es_optimizer_users_process_request' ) );
	}

	public function test_deleting_needs_the_confirmation_box(): void {
		$GLOBALS['es_optimizer_test']['users']                                              = array( 7 => array( 'login' => 'bot' ) );
		$GLOBALS['es_optimizer_test']['user_meta'][7][ ES_SITE_OPTIMIZER_USERS_BLOCKED_META ] = '1';
		$this->post(
			array(
				'es_optimizer_users_action' => 'delete',
				'es_view'                   => 'blocked',
				'user_ids'                  => array( '7' ),
			)
		);

		$this->assertSame( 'confirm_delete', $this->query_of( (string) es_optimizer_users_process_request() )['es_notice'] );
		$this->assertArrayNotHasKey( 'deleted_users', $GLOBALS['es_optimizer_test'] );

		$_POST['es_confirm_delete'] = '1';
		$args                       = $this->query_of( (string) es_optimizer_users_process_request() );

		$this->assertSame( 'delete', $args['es_action'] );
		$this->assertSame( '1', $args['es_changed'] );
		$this->assertSame( 'blocked', $args['view'] );
		$this->assertSame( array( 7 ), $GLOBALS['es_optimizer_test']['deleted_users'] );
	}

	public function test_blocking_redirects_with_the_counts(): void {
		$GLOBALS['es_optimizer_test']['users'] = array(
			1 => array( 'login' => 'me' ),
			7 => array( 'login' => 'bot' ),
		);
		$this->post(
			array(
				'es_optimizer_users_action' => 'block',
				'user_ids'                  => array( '7', '1', 'x' ),
			)
		);

		$args = $this->query_of( (string) es_optimizer_users_process_request() );

		$this->assertSame( 'flagged', $args['view'] );
		$this->assertSame( '1', $args['es_changed'] );
		$this->assertSame( '1', $args['es_skipped_current_user'] );
		$this->assertSame( '1', $args['es_skipped_invalid'] );
	}

	public function test_scanning_and_saving_domains_report_their_result(): void {
		$this->post( array( 'es_optimizer_users_action' => 'scan' ) );
		$this->assertSame( 'scanned', $this->query_of( (string) es_optimizer_users_process_request() )['es_notice'] );

		$this->post(
			array(
				'es_optimizer_users_action' => 'save_domains',
				'es_allowed_domains'        => "Acme.example\nnot a domain",
			)
		);
		$this->assertSame( 'domains_saved', $this->query_of( (string) es_optimizer_users_process_request() )['es_notice'] );
		$this->assertSame( array( 'acme.example' ), $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ] );
		$this->assertFalse( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ] );
	}

	public function test_the_mail_check_needs_a_scan(): void {
		$this->post( array( 'es_optimizer_users_action' => 'check_mail' ) );

		$this->assertSame( 'no_scan', $this->query_of( (string) es_optimizer_users_process_request() )['es_notice'] );
	}

	public function test_results_are_read_back_into_notices(): void {
		$_GET = array(
			'es_action'            => 'block',
			'es_changed'           => '2',
			'es_skipped_content'   => '1',
			'es_skipped_something' => '4',
		);

		$this->assertSame(
			array(
				'lines' => array(
					'2 users were blocked and signed out. They can no longer log in, reset their passwords, or use application passwords.',
					'1 user was skipped: the account has posts, comments, orders, or course data.',
				),
				'type'  => 'warning',
			),
			es_optimizer_users_get_result_lines()
		);

		$_GET = array(
			'es_notice'  => 'mail_checked',
			'es_checked' => '12',
		);
		$this->assertSame( array( '12 mail domains were checked.' ), es_optimizer_users_get_result_lines()['lines'] ?? null );

		$_GET = array();
		$this->assertNull( es_optimizer_users_get_result_lines() );
	}

	public function test_every_skip_reason_and_action_has_a_message(): void {
		foreach ( array( 'not_user', 'current_user', 'role', 'content', 'no_permission', 'not_blocked', 'blocked', 'failed', 'invalid' ) as $reason ) {
			$this->assertNotSame( '', es_optimizer_users_get_skip_message( $reason, 2 ), $reason );
		}

		foreach ( array( 'block', 'unblock', 'real', 'unreal', 'delete' ) as $action ) {
			$this->assertStringContainsString( '3 users', es_optimizer_users_get_changed_message( $action, 3 ), $action );
		}

		$this->assertCount( count( es_optimizer_users_signal_weights() ), es_optimizer_users_signal_labels(), 'Every signal has a label.' );
	}

	public function test_before_a_scan_the_tab_offers_only_the_scan(): void {
		$html = $this->capture( 'es_optimizer_users_render_tab' );

		$this->assertStringContainsString( '<strong>What it does:</strong>', $html );
		$this->assertStringContainsString( '<strong>Effect on your site:</strong>', $html );
		$this->assertStringContainsString( '<strong>Performance:</strong>', $html );
		$this->assertStringContainsString( 'The users have not been scanned yet.', $html );
		$this->assertStringContainsString( 'value="scan"', $html );
		$this->assertStringNotContainsString( 'value="check_mail"', $html );
		$this->assertStringContainsString( 'No users to show.', $html );
		$this->assertStringContainsString( '<h2>Users</h2><p>Find accounts that are probably bots', $html );
		$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">Accounts</h2>', $html );
		$this->assertStringNotContainsString( 'value="block"', $html, 'An empty list has no buttons.' );
		$this->assertStringNotContainsString( 'value="export"', $html );
		$this->assertStringContainsString( '<input type="submit" value="Scan users" /></form><span class="description">With very many users this can take a while.</span></div>', $html );
	}

	public function test_large_numbers_have_a_separator(): void {
		$flagged = array_fill( 1, 1284, array( 'signals' => array( 'uncommon_provider' ) ) );

		foreach ( $flagged as $user_id => $entry ) {
			$flagged[ $user_id ]['domain'] = 'mail' . $user_id . '.example';
			$GLOBALS['es_optimizer_test']['users'][ $user_id ] = array( 'login' => 'bot' . $user_id );
			$GLOBALS['es_optimizer_test']['user_meta'][ $user_id ][ ES_SITE_OPTIMIZER_USERS_BLOCKED_META ] = '1';
			$GLOBALS['es_optimizer_test']['user_meta'][ $user_id ][ ES_SITE_OPTIMIZER_USERS_REAL_META ]    = '1';
		}

		$this->store_scan( $flagged );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ]['scanned'] = 1284302;
		$html = $this->capture( 'es_optimizer_users_render_tab' );

		$this->assertStringContainsString( ': 1,284,302 Subscribers and Customers without content checked, 1,284 flagged, in 0.50 seconds.', $html );
		$this->assertStringContainsString( 'the scan found 1,284 uncommon mail domains', $html );
		$this->assertStringContainsString( '1,284 users are blocked.', $html );
		$this->assertStringContainsString( 'Flagged (1,284)', $html );
		$this->assertStringContainsString( 'Blocked users (1,284)', $html );
		$this->assertStringContainsString( 'Marked as real (1,284)', $html );
		$this->assertStringContainsString( 'Page 1 of 13 (1,284 users).', $html );
		$this->assertSame( array( range( 1, 100 ) ), $GLOBALS['es_optimizer_test']['users_cached'], 'The users of the page are read in one go.' );
	}

	public function test_registration_dates_have_the_format_of_the_others(): void {
		$this->assertSame( '2026-05-01 10:00', es_optimizer_users_registered_label( '2026-05-01 10:00:59' ) );
		$this->assertSame( '–', es_optimizer_users_registered_label( '0000-00-00 00:00:00' ) );
		$this->assertSame( '–', es_optimizer_users_registered_label( '' ) );
	}

	public function test_the_flagged_list_shows_signals_and_the_optional_mail_step(): void {
		$GLOBALS['es_optimizer_test']['users'] = array(
			7 => array(
				'login'      => 'bot7',
				'email'      => 'bot@cheap.xyz',
				'registered' => '2026-05-01 10:00:00',
			),
			8 => array(
				'login' => 'jane',
				'email' => 'jane@acme.example',
			),
		);
		$this->store_scan(
			array(
				7 => array(
					'signals' => array( 'abused_tld', 'uncommon_provider' ),
					'domain'  => 'cheap.xyz',
				),
				8 => array(
					'signals' => array( 'uncommon_provider' ),
					'domain'  => 'acme.example',
				),
			)
		);

		$html = $this->capture( 'es_optimizer_users_render_tab' );

		$this->assertStringContainsString( '40 Subscribers and Customers without content checked, 2 flagged', $html );
		$this->assertStringContainsString( '<p>Optional second step: the scan found 2 uncommon mail domains that have not been checked.', $html );
		$this->assertStringContainsString( 'and flags accounts whose domain cannot.</p>', $html );
		$this->assertStringContainsString( 'value="check_mail"', $html );
		$this->assertStringContainsString( 'Flagged (2)', $html );
		$this->assertStringContainsString( 'name="user_ids[]" value="7"', $html );
		$this->assertStringContainsString( 'Select user bot7', $html );
		$this->assertStringContainsString( 'user-edit.php?user_id=7', $html );
		$this->assertStringContainsString( 'Domain ending often used for spam; Not a common mail provider', $html );
		$this->assertStringContainsString( '<td class="column-registered" data-colname="Registered">2026-05-01 10:00</td><td class="column-score" data-colname="Score">4</td>', $html );
		$this->assert_cells_name_their_columns( $html );
		$this->assertLessThan( strpos( $html, 'value="8"' ), strpos( $html, 'value="7"' ), 'Highest score first.' );
		$this->assert_button_above_and_below( 'value="block"', $html );
		$this->assert_button_above_and_below( 'value="real"', $html );
		$this->assert_button_above_and_below( 'value="export"', $html );
		$this->assertStringContainsString( '<input type="submit" value="Scan again" /></form><span class="description">With very many users this can take a while.</span><p>Optional second step', $html );
		$this->assertStringContainsString( 'value="Filter"', $html );
		$this->assertStringNotContainsString( 'value="delete"', $html, 'Only blocked users can be deleted.' );
	}

	public function test_the_filter_narrows_the_flagged_list(): void {
		$GLOBALS['es_optimizer_test']['users'] = array(
			7 => array( 'login' => 'bot7' ),
			8 => array( 'login' => 'jane' ),
		);
		$this->store_scan(
			array(
				7 => array( 'signals' => array( 'disposable', 'uncommon_provider' ) ),
				8 => array( 'signals' => array( 'uncommon_provider' ) ),
			)
		);
		$_GET = array( 'es_min_score' => '3' );

		$html = $this->capture( 'es_optimizer_users_render_tab' );
		$this->assertStringContainsString( 'value="7"', $html );
		$this->assertStringNotContainsString( 'name="user_ids[]" value="8"', $html );

		$_GET = array( 'es_signal' => 'disposable' );
		$this->assertStringNotContainsString( 'name="user_ids[]" value="8"', $this->capture( 'es_optimizer_users_render_tab' ) );

		$_GET = array( 'es_signal' => 'not_a_signal' );
		$this->assertSame( '', es_optimizer_users_read_view()['signal'] );
	}

	public function test_the_blocked_list_offers_deletion_with_a_confirmation_and_warns_about_uninstall(): void {
		$GLOBALS['es_optimizer_test']['users']                                              = array( 7 => array( 'login' => 'bot7' ) );
		$GLOBALS['es_optimizer_test']['user_meta'][7][ ES_SITE_OPTIMIZER_USERS_BLOCKED_META ] = '1';
		$_GET = array( 'view' => 'blocked' );

		$html = $this->capture( 'es_optimizer_users_render_tab' );

		$this->assertStringContainsString( '<div class="notice notice-warning inline"><p>1 user is blocked. Deleting Site Optimizer unblocks it; deactivating it lets it log in while the plugin is inactive.</p></div>', $html );
		$this->assertStringContainsString( 'tab=users&amp;view=blocked" class="current" aria-current="page">Blocked users (1)</a>', $html );
		$this->assertStringContainsString( 'tab=users&amp;view=real">Marked as real (0)</a>', $html );
		$this->assertStringContainsString( '<td class="column-status" data-colname="Status">Blocked</td>', $html );
		$this->assertStringContainsString( 'id="es-optimizer-users-confirm-delete" type="checkbox" name="es_confirm_delete" value="1"', $html );
		$this->assertStringContainsString( '<label for="es-optimizer-users-confirm-delete">', $html );
		$this->assertStringContainsString( '<input id="es-optimizer-users-confirm-delete-top" type="checkbox" name="es_confirm_delete" value="1" /> <label for="es-optimizer-users-confirm-delete-top">I understand that deleted users and their profile data cannot be restored.</label></p>', $html );
		$this->assert_button_above_and_below( 'name="es_confirm_delete"', $html );
		$this->assert_button_above_and_below( 'value="delete"', $html );
		$this->assert_button_above_and_below( 'value="unblock"', $html );
		$this->assertStringNotContainsString( 'value="block"', $html );
	}

	public function test_the_settings_page_offers_the_tab_on_single_sites_only(): void {
		$_GET = array( 'tab' => 'users' );
		$this->assertStringContainsString( 'tab=users" class="nav-tab nav-tab-active" aria-current="page">Users</a>', $this->capture( 'es_optimizer_settings_page' ) );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'name="es_optimizer_options[tab]" value="frontend"', $page, 'Without list_users, names and addresses stay hidden, as on the Users screen.' );
		$this->assertStringNotContainsString( 'tab=users', $page );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users' );
		$GLOBALS['es_optimizer_test']['multisite']    = true;
		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'name="es_optimizer_options[tab]" value="frontend"', $page );
		$this->assertStringNotContainsString( 'tab=users', $page );
	}

	public function test_the_plugins_screen_warns_while_users_are_blocked(): void {
		$this->assertSame( '', $this->capture( 'es_optimizer_users_plugin_row_notice' ) );

		$GLOBALS['es_optimizer_test']['user_meta'][7][ ES_SITE_OPTIMIZER_USERS_BLOCKED_META ] = '1';
		$this->assertStringContainsString( 'Deleting the plugin unblocks them', $this->capture( 'es_optimizer_users_plugin_row_notice' ) );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'activate_plugins' );
		$this->assertSame( '', $this->capture( 'es_optimizer_users_plugin_row_notice' ), 'Only for people who can open the settings page.' );
	}
}
