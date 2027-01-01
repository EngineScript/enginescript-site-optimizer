<?php
/**
 * Tests for includes/users.php: the signals, the scan and what it passes over, blocking,
 * the re-check before every change, deletion, the mail-domain check, and the CSV export.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises the Users data layer with the doubles from the bootstrap.
 */
final class UsersTest extends EsOptimizerTestCase {

	/**
	 * Start each test with no scan, no marks, and the capabilities to manage users.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->forget();
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users', 'edit_user', 'delete_user' );
		$GLOBALS['es_optimizer_test']['user_id']      = 1;
	}

	/**
	 * Remove the database double and the options after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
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
	 * Build a database double: users from rows, content and bursts from columns per query.
	 *
	 * @param array<int, array<string, mixed>> $rows    User rows, as the scan reads them.
	 * @param array<int, int>                  $content Users with content.
	 * @param array<int, string>               $minutes Burst minutes.
	 * @param array<int, string>               $buckets Burst domain hours.
	 * @return wpdb The double.
	 */
	private function database( array $rows = array(), array $content = array(), array $minutes = array(), array $buckets = array() ): wpdb {
		$database              = new wpdb();
		$database->results_for = static function ( string $sql ) use ( $rows ): array {
			preg_match( '/u\.ID > (\d+) ORDER BY u\.ID ASC LIMIT (\d+)/', $sql, $page );

			return array_slice( array_values( array_filter( $rows, static fn ( array $row ): bool => (int) $row['id'] > (int) ( $page[1] ?? 0 ) ) ), 0, (int) ( $page[2] ?? 2000 ) );
		};
		$database->col_for     = static function ( string $sql ) use ( $content, $minutes, $buckets ): array {
			if ( str_contains( $sql, 'AS minute' ) ) {
				return $minutes;
			}

			if ( str_contains( $sql, 'AS bucket' ) ) {
				return $buckets;
			}

			if ( preg_match( '/ IN \(([\d,]+)\)$/', $sql, $some ) ) {
				$GLOBALS['es_optimizer_test']['look_ups'][] = $sql;

				return array_values( array_intersect( explode( ',', $some[1] ), array_map( strval( ... ), $content ) ) );
			}

			return str_contains( $sql, 'DISTINCT' ) ? array_map( strval( ... ), $content ) : array();
		};
		$GLOBALS['wpdb']       = $database;

		return $database;
	}

	/**
	 * A user row as the scan reads it.
	 *
	 * @param int                  $id     User ID.
	 * @param string               $email  Email address.
	 * @param array<string, mixed> $values Other columns over the defaults.
	 * @return array<string, mixed> Row.
	 */
	private function row( int $id, string $email, array $values = array() ): array {
		return array_merge(
			array(
				'id'           => (string) $id,
				'login'        => 'member' . $id,
				'email'        => $email,
				'display'      => 'Member ' . $id,
				'url'          => '',
				'registered'   => '2026-05-01 10:0' . ( $id % 10 ) . ':00',
				'capabilities' => serialize( array( 'subscriber' => true ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Stored as WordPress stores it.
				'has_link'     => null,
				'marked_real'  => null,
			),
			$values
		);
	}

	/**
	 * A user to work out signals for.
	 *
	 * @param string               $email  Email address.
	 * @param array<string, mixed> $values Other fields over the defaults.
	 * @return array{id: int, login: string, email: string, display: string, url: string, registered: string, has_link: bool} User.
	 */
	private function user( string $email, array $values = array() ): array {
		return array_merge(
			array(
				'id'          => 5,
				'login'       => 'jane',
				'email'       => $email,
				'display'     => 'Jane Doe',
				'url'         => '',
				'registered'  => '2026-05-01 10:00:00',
				'has_link'    => false,
			),
			$values
		);
	}

	/**
	 * The context of the signals, with the shipped lists and no findings.
	 *
	 * @param array<string, mixed> $values Parts over the defaults.
	 * @return array{providers: array<string, true>, disposable: array<string, true>, mail: array<string, bool>, burst_minutes: array<string, true>, burst_domains: array<string, true>} Context.
	 */
	private function context( array $values = array() ): array {
		return array_merge(
			array(
				'providers'     => array_fill_keys( array_merge( es_optimizer_users_common_providers(), array( 'site.example' ) ), true ),
				'disposable'    => es_optimizer_users_disposable_domains(),
				'mail'          => array(),
				'burst_minutes' => array(),
				'burst_domains' => array(),
			),
			$values
		);
	}

	public function test_the_tab_is_offered_on_single_sites_only(): void {
		$this->assertTrue( es_optimizer_users_available() );

		$GLOBALS['es_optimizer_test']['multisite'] = true;
		$this->assertFalse( es_optimizer_users_available(), 'On a network, logins are shared by every site.' );
		es_optimizer_users_init();
		$this->assertFalse( es_optimizer_test_hook_priority( 'authenticate', 'es_optimizer_users_filter_authenticate' ) );
		$this->assertFalse( es_optimizer_test_hook_priority( 'determine_current_user', 'es_optimizer_users_filter_current_user' ) );
	}

	public function test_the_shipped_disposable_list_is_read(): void {
		$domains = es_optimizer_users_disposable_domains();

		$this->assertGreaterThan( 5000, count( $domains ) );
		$this->assertArrayHasKey( 'mailinator.com', $domains );
		$this->assertArrayNotHasKey( 'gmail.com', $domains );
		$this->assertArrayNotHasKey( 'outlook.com', $domains );
	}

	public function test_addresses_are_split_and_normalized_to_their_mailbox(): void {
		$this->assertSame(
			array(
				'local'  => 'j.doe+news',
				'domain' => 'gmail.com',
			),
			es_optimizer_users_email_parts( 'J.Doe+news@GMail.com.' )
		);
		$this->assertSame( 'jdoe@gmail.com', es_optimizer_users_mailbox( 'J.Doe+news@googlemail.com' ), 'Gmail ignores dots and anything after "+".' );
		$this->assertSame( 'j.doe@example.org', es_optimizer_users_mailbox( 'J.Doe+x@example.org' ), 'Other providers keep their dots.' );
		$this->assertSame( '', es_optimizer_users_mailbox( 'no-at-sign' ) );
	}

	public function test_a_domain_matches_its_parent_domains_but_not_a_lookalike(): void {
		$set = array( 'mailinator.com' => true );

		$this->assertTrue( es_optimizer_users_domain_in( 'mailinator.com', $set ) );
		$this->assertTrue( es_optimizer_users_domain_in( 'x.y.mailinator.com', $set ) );
		$this->assertFalse( es_optimizer_users_domain_in( 'notmailinator.com', $set ) );
		$this->assertFalse( es_optimizer_users_domain_in( 'com', $set ) );
	}

	public function test_random_looking_text_is_told_apart_from_names(): void {
		foreach ( array( 'xk7qpl3928', 'qwrtzplnbv', 'a1b2c3d4e5', 'zxcvbnmlkj' ) as $random ) {
			$this->assertTrue( es_optimizer_users_looks_random( $random ), $random );
		}

		foreach ( array( 'jane.doe', 'johnsmith1985', 'christopher', 'tschmidt', 'mary-ann', 'abc12', 'Ngozi Okonjo-Iweala' ) as $name ) {
			$this->assertFalse( es_optimizer_users_looks_random( $name ), $name );
		}
	}

	public function test_email_signals(): void {
		$context = $this->context(
			array(
				'mail'          => array( 'dead.example' => false ),
				'burst_domains' => array( 'swarm.example|2026-05-01 10' => true ),
			)
		);
		$signals = function ( string $email ) use ( &$context ): array {
			return es_optimizer_users_signals( $this->user( $email ), $context );
		};

		$this->assertSame( array(), $signals( 'jane@gmail.com' ), 'A common provider shows nothing.' );
		$this->assertSame( array(), $signals( 'jane@site.example' ), 'Nor does the site\'s own domain.' );
		$this->assertSame( array( 'uncommon_provider' ), $signals( 'jane@acme.co.uk' ), 'A work address is one weak signal; a country code is a common ending.' );
		$this->assertSame( array( 'disposable', 'uncommon_provider' ), $signals( 'jane@inbox.mailinator.com' ) );
		$this->assertSame( array( 'abused_tld', 'uncommon_provider' ), $signals( 'jane@cheap.xyz' ) );
		$this->assertSame( array( 'abused_tld', 'uncommon_provider' ), $signals( 'jane@free.tk' ), 'An abused country code counts as abused.' );
		$this->assertSame( array( 'uncommon_tld', 'uncommon_provider' ), $signals( 'jane@studio.design' ) );
		$this->assertSame( array( 'no_mail', 'uncommon_tld', 'uncommon_provider' ), $signals( 'jane@dead.example' ), 'A cached failed check.' );
		$this->assertSame( array( 'uncommon_tld', 'uncommon_provider', 'domain_burst' ), $signals( 'jane@swarm.example' ) );
		$this->assertSame( array( 'random_address' ), $signals( 'xk7qpl3928@gmail.com' ) );

		$context = $this->context(
			array(
				'disposable' => array_fill_keys( array( 'gmail.com', 'site.example', 'co.uk' ), true ),
				'mail'       => array( 'site.example' => false ),
			)
		);
		foreach ( array( 'jane@gmail.com', 'jane@site.example', 'jane@yahoo.co.uk' ) as $email ) {
			$this->assertSame( array(), $signals( $email ), $email . ': a wrong entry in the list flags nobody at a common or normal domain.' );
		}
	}

	public function test_a_burst_of_gmail_sign_ups_is_not_a_domain_burst(): void {
		$context = $this->context( array( 'burst_domains' => array( 'gmail.com|2026-05-01 10' => true ) ) );

		$this->assertSame( array(), es_optimizer_users_signals( $this->user( 'jane@gmail.com' ), $context ) );
	}

	public function test_registration_and_profile_signals(): void {
		$context = $this->context( array( 'burst_minutes' => array( '2026-05-01 10:00' => true ) ) );

		$this->assertSame( array( 'registration_burst' ), es_optimizer_users_signals( $this->user( 'jane@gmail.com' ), $context ) );
		$this->assertSame( array(), es_optimizer_users_signals( $this->user( 'jane@gmail.com', array( 'registered' => '2026-05-01 10:01:00' ) ), $context ) );

		$plain = $this->context();
		$this->assertSame( array( 'profile_link' ), es_optimizer_users_signals( $this->user( 'jane@gmail.com', array( 'url' => 'https://spam.example' ) ), $plain ) );
		$this->assertSame( array( 'profile_link' ), es_optimizer_users_signals( $this->user( 'jane@gmail.com', array( 'has_link' => true ) ), $plain ) );
		$this->assertSame( array( 'random_name' ), es_optimizer_users_signals( $this->user( 'jane@gmail.com', array( 'login' => 'qwrtzplnbv' ) ), $plain ) );
	}

	public function test_scores_add_up_the_weights(): void {
		$this->assertSame( 0, es_optimizer_users_score( array() ) );
		$this->assertSame( 1, es_optimizer_users_score( array( 'uncommon_provider' ) ) );
		$this->assertSame( 8, es_optimizer_users_score( array( 'disposable', 'abused_tld', 'uncommon_provider' ) ) );
		$this->assertSame( 0, es_optimizer_users_score( array( 'unknown' ) ) );
	}

	public function test_only_subscribers_and_customers_are_listable(): void {
		$this->assertTrue( es_optimizer_users_has_listable_role( serialize( array( 'subscriber' => true ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Stored as WordPress stores it.
		$this->assertTrue( es_optimizer_users_has_listable_role( array( 'customer' => true, 'subscriber' => true ) ) );
		$this->assertFalse( es_optimizer_users_has_listable_role( array( 'administrator' => true ) ) );
		$this->assertFalse( es_optimizer_users_has_listable_role( array( 'subscriber' => true, 'editor' => true ) ), 'Any other role protects the account.' );
		$this->assertFalse( es_optimizer_users_has_listable_role( array( 'shop_manager' => true ) ) );
		$this->assertFalse( es_optimizer_users_has_listable_role( array() ), 'No role on this site.' );
		$this->assertFalse( es_optimizer_users_has_listable_role( array( 'subscriber' => false ) ) );
		$this->assertFalse( es_optimizer_users_has_listable_role( 'not serialized' ) );
	}

	public function test_normal_domains_are_read_strictly(): void {
		$this->assertSame(
			array( 'acme.co.uk', 'client.example' ),
			es_optimizer_users_read_domain_list( "Acme.co.uk\n@client.example, bad domain\nhttp://x.example\nacme.co.uk\n-start.example" )
		);
		$this->assertCount( 200, es_optimizer_users_read_domain_list( implode( "\n", array_map( static fn ( int $n ): string => "d{$n}.example", range( 1, 250 ) ) ) ) );
	}

	public function test_the_site_domain_and_saved_domains_count_as_normal(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ] = array( 'acme.example', 42 );

		$this->assertSame( array( 'acme.example', 'site.example' ), es_optimizer_users_allowed_domains() );
	}

	public function test_blocked_users_are_kept_out(): void {
		$GLOBALS['es_optimizer_test']['user_meta'][7][ ES_SITE_OPTIMIZER_USERS_BLOCKED_META ] = '1700000000';
		$blocked = new WP_User( 'bot', 7 );
		$member  = new WP_User( 'jane', 8 );

		$error = es_optimizer_users_filter_authenticate( $blocked );
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'This account cannot log in.', $error->message );
		$this->assertSame( $member, es_optimizer_users_filter_authenticate( $member ) );
		$this->assertNull( es_optimizer_users_filter_authenticate( null ), 'Other results pass through.' );
		$this->assertFalse( es_optimizer_users_filter_password_reset( true, 7 ) );
		$this->assertTrue( es_optimizer_users_filter_password_reset( true, 8 ) );
		$this->assertFalse( es_optimizer_users_filter_app_passwords( true, $blocked ) );
		$this->assertTrue( es_optimizer_users_filter_app_passwords( true, $member ) );
	}

	public function test_a_blocked_users_session_is_refused_and_ended(): void {
		$GLOBALS['es_optimizer_test']['user_meta'][7][ ES_SITE_OPTIMIZER_USERS_BLOCKED_META ] = '1700000000';

		$this->assertFalse( es_optimizer_users_filter_current_user( 7 ), 'A session that began after the block is refused.' );
		$this->assertSame( array( 7 ), $GLOBALS['es_optimizer_test']['sessions_destroyed'] ?? array(), 'Its sessions are ended.' );

		$this->assertSame( 8, es_optimizer_users_filter_current_user( 8 ) );
		$this->assertFalse( es_optimizer_users_filter_current_user( false ), 'No user found stays no user.' );
		$this->assertSame( 0, es_optimizer_users_filter_current_user( 0 ) );
		$this->assertSame( '8', es_optimizer_users_filter_current_user( '8' ), 'An ID given as text passes through unchanged.' );
		$this->assertSame( array( 7 ), $GLOBALS['es_optimizer_test']['sessions_destroyed'] ?? array(), 'Only the blocked user is signed out.' );

		$this->assertFalse( es_optimizer_users_filter_current_user( '7' ), 'Another plugin may find the user as text, as the database returns it.' );
		$this->assertSame( array( 7, 7 ), $GLOBALS['es_optimizer_test']['sessions_destroyed'] ?? array() );
	}

	public function test_init_hooks_the_block_on_single_sites(): void {
		es_optimizer_users_init();

		$this->assertSame( 100, es_optimizer_test_hook_priority( 'authenticate', 'es_optimizer_users_filter_authenticate' ), 'After WordPress has checked the password.' );
		$this->assertSame( PHP_INT_MAX, es_optimizer_test_hook_priority( 'determine_current_user', 'es_optimizer_users_filter_current_user' ), 'After every other way to find the user.' );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'allow_password_reset', 'es_optimizer_users_filter_password_reset' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'wp_is_application_passwords_available_for_user', 'es_optimizer_users_filter_app_passwords' ) );
	}

	public function test_the_content_queries_cover_posts_comments_orders_and_sensei(): void {
		$database          = $this->database();
		$database->var_for = static fn ( string $sql ): string => str_contains( $sql, 'wp\_wc\_orders' ) ? 'wp_wc_orders' : ( str_contains( $sql, 'wp\_sensei\_lms\_progress' ) ? 'wp_sensei_lms_progress' : '' );

		$queries = array_map( static fn ( array $query ): string => $database->prepare( $query[0], $query[1] ), es_optimizer_users_content_queries( $database ) );
		$all     = implode( "\n", $queries );

		$this->assertStringContainsString( 'SELECT DISTINCT post_author AS user_id FROM wp_posts', $all );
		$this->assertStringContainsString( 'SELECT DISTINCT user_id FROM wp_comments', $all, 'Comments include Sensei\'s comment-based progress.' );
		$this->assertStringContainsString( 'WHERE meta_key = _customer_user', $all );
		$this->assertStringContainsString( 'FROM wp_usermeta WHERE meta_key LIKE sensei\_course\_enrolment\_%', $all );
		$this->assertStringContainsString( 'WHERE tt.taxonomy = sensei_learner AND t.slug LIKE user-%', $all );
		$this->assertStringContainsString( 'SELECT DISTINCT customer_id AS user_id FROM wp_wc_orders', $all );
		$this->assertStringContainsString( 'SELECT DISTINCT user_id FROM wp_sensei_lms_progress', $all );
		$this->assertCount( 7, $queries );

		$database->var_for = static fn (): string => '';
		$this->assertCount( 5, es_optimizer_users_content_queries( $database ), 'Tables that do not exist are not read.' );

		$database->prefix  = 'WP_';
		$database->var_for = static fn ( string $sql ): string => str_contains( $sql, 'orders' ) ? 'wp_wc_orders' : '';
		$this->assertCount( 6, es_optimizer_users_content_queries( $database ), 'A server may store table names in lower case.' );
	}

	public function test_a_failed_table_look_up_counts_as_content(): void {
		$database          = $this->database( array( $this->row( 2, 'bot@mailinator.com' ) ) );
		$database->var_for = static function () use ( $database ): ?string {
			$database->last_error = 'Lost connection';

			return null;
		};
		// The next query works, and WordPress then forgets the error.
		$database->col_for = static function () use ( $database ): array {
			$database->last_error = '';

			return array();
		};

		$this->assertNull( es_optimizer_users_content_queries( $database ) );
		$this->assertNull( es_optimizer_users_with_content( array( 2 ) ) );
		$this->assertFalse( es_optimizer_users_scan() );
	}

	public function test_the_scan_passes_over_other_roles_content_and_real_users(): void {
		$this->database(
			array(
				$this->row( 2, 'bot@mailinator.com' ),
				$this->row( 3, 'boss@mailinator.com', array( 'capabilities' => serialize( array( 'administrator' => true ) ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Stored as WordPress stores it.
				$this->row( 4, 'writer@mailinator.com' ),
				$this->row( 5, 'friend@mailinator.com', array( 'marked_real' => '1' ) ),
				$this->row( 6, 'jane@gmail.com' ),
			),
			array( 4 )
		);

		$this->assertTrue( es_optimizer_users_scan() );
		$scan = es_optimizer_users_get_scan();

		$this->assertNotNull( $scan );
		$this->assertSame( 2, $scan['scanned'], 'The administrator, the user with content, and the real user are passed over.' );
		$this->assertSame( array( 2 ), array_keys( $scan['users'] ), 'A user who hits no signal is not kept.' );
		$this->assertSame( array( 'disposable', 'uncommon_provider' ), $scan['users'][2]['signals'] );
		$this->assertSame( 5, $scan['users'][2]['score'] );
		$this->assertSame( 'mailinator.com', $scan['users'][2]['domain'] );
		$this->assertFalse( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ], 'The scan is never autoloaded.' );
	}

	public function test_the_scan_reads_users_in_pages_and_sorts_by_score(): void {
		$rows = array();
		foreach ( range( 1, 2003 ) as $id ) {
			$rows[] = $this->row( $id, 1 === $id % 1000 ? "x{$id}@cheap.xyz" : "member{$id}@gmail.com" );
		}
		$this->database( $rows );

		$this->assertTrue( es_optimizer_users_scan() );
		$scan = es_optimizer_users_get_scan();

		$this->assertSame( 2003, $scan['scanned'] ?? 0, 'The last page of 3 users is read too.' );
		$this->assertSame( array( 2001, 1001, 1 ), array_keys( $scan['users'] ?? array() ), 'Equal scores: newest first.' );
	}

	public function test_the_scan_flags_shared_mailboxes_and_bursts(): void {
		$this->database(
			array(
				$this->row( 2, 'jane.doe@gmail.com' ),
				$this->row( 3, 'janedoe+1@gmail.com' ),
				$this->row( 4, 'tom@gmail.com', array( 'registered' => '2026-05-01 10:04:30' ) ),
			),
			array(),
			array( '2026-05-01 10:04' )
		);

		$this->assertTrue( es_optimizer_users_scan() );
		$users = es_optimizer_users_get_scan()['users'] ?? array();

		$this->assertSame( array( 'duplicate_address' ), $users[2]['signals'] ?? null );
		$this->assertSame( array( 'duplicate_address' ), $users[3]['signals'] ?? null );
		$this->assertSame( array( 'registration_burst' ), $users[4]['signals'] ?? null );
	}

	public function test_a_failed_read_stops_the_scan_and_keeps_the_last_one(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ] = array(
			'time'  => 1,
			'users' => array( 9 => array( 'signals' => array( 'disposable' ) ) ),
		);
		$database = $this->database();
		$database->last_error = 'Table is gone';

		$this->assertFalse( es_optimizer_users_scan() );
		$this->assertSame( array( 9 ), array_keys( es_optimizer_users_get_scan()['users'] ?? array() ) );
	}

	public function test_a_stored_scan_is_read_defensively(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ] = array(
			'time'  => '5',
			'users' => array(
				3   => array(
					'score'   => 99,
					'signals' => array( 'disposable', 'made_up', 7 ),
				),
				4   => array( 'signals' => array( 'made_up' ) ),
				'x' => array( 'signals' => array( 'disposable' ) ),
				6   => 'not an entry',
			),
		);

		$scan = es_optimizer_users_get_scan();

		$this->assertSame( array( 3 ), array_keys( $scan['users'] ?? array() ) );
		$this->assertSame( 4, $scan['users'][3]['score'] ?? null, 'The score is worked out again from the known signals.' );
		$this->assertSame( 5, $scan['time'] ?? null );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ] = 'broken';
		$this->assertNull( es_optimizer_users_get_scan() );
	}

	public function test_blocking_marks_the_user_and_signs_it_out(): void {
		$this->database();
		$GLOBALS['es_optimizer_test']['users'] = array(
			7 => array(
				'login' => 'bot',
				'email' => 'bot@cheap.xyz',
			),
		);

		$result = es_optimizer_users_apply( 'block', array( '7' ) );

		$this->assertSame( array( 7 ), $result['changed'] );
		$this->assertTrue( es_optimizer_users_is_blocked( 7 ) );
		$this->assertSame( array( 7 ), $GLOBALS['es_optimizer_test']['sessions_destroyed'] );

		$this->assertSame( array( 7 ), es_optimizer_users_apply( 'unblock', array( 7 ) )['changed'] );
		$this->assertFalse( es_optimizer_users_is_blocked( 7 ) );
		$this->assertSame( array( array( 'users_block', 1, array( '7' ), '' ), array( 'users_unblock', 1, array( '7' ), '' ) ), self::history() );
	}

	public function test_every_change_is_checked_again_first(): void {
		$this->database( array(), array( 5 ) );
		$GLOBALS['es_optimizer_test']['users'] = array(
			1 => array( 'login' => 'me' ),
			3 => array(
				'login' => 'boss',
				'caps'  => array( 'administrator' => true ),
			),
			5 => array( 'login' => 'writer' ),
			6 => array( 'login' => 'member' ),
		);
		$GLOBALS['es_optimizer_test']['user_meta'][6][ ES_SITE_OPTIMIZER_USERS_BLOCKED_META ] = '1';
		$content = es_optimizer_users_with_content( array( 5, 6 ) );

		$this->assertSame( array( 5 => true ), $content );
		$this->assertSame( 'not_user', es_optimizer_users_check( 99, 'block', $content ) );
		$this->assertSame( 'current_user', es_optimizer_users_check( 1, 'block', $content ) );
		$this->assertSame( 'role', es_optimizer_users_check( 3, 'block', $content ) );
		$this->assertSame( 'content', es_optimizer_users_check( 5, 'block', $content ), 'A post, comment, order, or course written since the scan.' );
		$this->assertSame( 'blocked', es_optimizer_users_check( 6, 'real', $content ) );
		$this->assertSame( '', es_optimizer_users_check( 6, 'delete', $content ) );
		$this->assertSame( '', es_optimizer_users_check( 3, 'unblock', $content ), 'Removing a mark is always allowed.' );
		$this->assertSame( 'content', es_optimizer_users_check( 6, 'delete', null ), 'A look-up that failed counts as content.' );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users' );
		$this->assertSame( 'no_permission', es_optimizer_users_check( 6, 'delete', $content ) );
		$this->assertSame( 'no_permission', es_optimizer_users_check( 6, 'block', $content ) );
		$this->assertSame( 'no_permission', es_optimizer_users_check( 6, 'unblock', $content ) );
	}

	public function test_content_is_looked_up_for_groups_of_users_not_for_each(): void {
		$database = $this->database( array(), array( 60, 120 ) );
		$users    = array();
		foreach ( range( 2, 121 ) as $id ) {
			$users[ $id ] = array( 'login' => 'member' . $id );
		}
		$GLOBALS['es_optimizer_test']['users'] = $users;

		$result = es_optimizer_users_apply( 'block', range( 2, 121 ) );

		$this->assertCount( 118, $result['changed'] );
		$this->assertSame( array( 'content' => 2 ), $result['skipped'] );
		$this->assertFalse( es_optimizer_users_is_blocked( 60 ) );
		$this->assertFalse( es_optimizer_users_is_blocked( 120 ) );
		$look_ups = $GLOBALS['es_optimizer_test']['look_ups'];
		$this->assertCount( 15, $look_ups, 'Five queries for each of three groups of at most 50.' );
		$this->assertStringContainsString( 'FROM wp_comments WHERE user_id > 0 AND user_id IN (2,3,', $look_ups[1] );

		$GLOBALS['es_optimizer_test']['look_ups'] = array();
		$this->assertCount( 118, es_optimizer_users_apply( 'unblock', $result['changed'] )['changed'] );
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['look_ups'], 'Unblocking needs no look-up.' );

		$database->last_error = 'Table is gone';
		$this->assertSame( array( 'content' => 2 ), es_optimizer_users_apply( 'block', array( 2, 3 ) )['skipped'], 'Nobody is changed when the look-up fails.' );
	}

	public function test_only_blocked_users_are_deleted_and_they_leave_the_scan(): void {
		$this->database();
		$GLOBALS['es_optimizer_test']['users'] = array(
			7 => array( 'login' => 'bot' ),
			8 => array( 'login' => 'member' ),
		);
		$GLOBALS['es_optimizer_test']['user_meta'][7][ ES_SITE_OPTIMIZER_USERS_BLOCKED_META ] = '1';
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ]           = array(
			'time'  => 1,
			'users' => array(
				7 => array( 'signals' => array( 'disposable' ) ),
				8 => array( 'signals' => array( 'disposable' ) ),
			),
		);

		$result = es_optimizer_users_apply( 'delete', array( 7, 8 ) );

		$this->assertSame( array( 7 ), $result['changed'] );
		$this->assertSame( array( 'not_blocked' => 1 ), $result['skipped'] );
		$this->assertSame( array( 7 ), $GLOBALS['es_optimizer_test']['deleted_users'] );
		$this->assertSame( array( array( 'users_delete', 1, array( 'bot' ), '' ) ), self::history(), 'The name of an account that is gone says more than its ID.' );
		$this->assertSame( array( 8 ), array_keys( es_optimizer_users_get_scan()['users'] ?? array() ) );
	}

	public function test_a_deletion_that_did_not_happen_is_reported_as_failed(): void {
		$this->database();
		$GLOBALS['es_optimizer_test']['users']                                              = array( 7 => array( 'login' => 'bot' ) );
		$GLOBALS['es_optimizer_test']['user_meta'][7][ ES_SITE_OPTIMIZER_USERS_BLOCKED_META ] = '1';
		$GLOBALS['es_optimizer_test']['refuse_user_delete']                                 = array( 7 );

		$this->assertSame( array( 'failed' => 1 ), es_optimizer_users_apply( 'delete', array( 7 ) )['skipped'] );
		$this->assertSame( array(), self::history() );
	}

	public function test_marking_as_real_leaves_the_scan_and_can_be_undone(): void {
		$this->database();
		$GLOBALS['es_optimizer_test']['users']                                     = array( 8 => array( 'login' => 'member' ) );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ] = array(
			'time'  => 1,
			'users' => array( 8 => array( 'signals' => array( 'uncommon_provider' ) ) ),
		);

		$this->assertSame( array( 8 ), es_optimizer_users_apply( 'real', array( 8 ) )['changed'] );
		$this->assertSame( array(), es_optimizer_users_get_scan()['users'] ?? null );
		$this->assertSame( array( 8 ), es_optimizer_users_marked( ES_SITE_OPTIMIZER_USERS_REAL_META ) );

		$this->assertSame( array( 8 ), es_optimizer_users_apply( 'unreal', array( 8 ) )['changed'] );
		$this->assertSame( array( array( 'users_real', 1, array( '8' ), '' ), array( 'users_unreal', 1, array( '8' ), '' ) ), self::history() );
		$this->assertSame( array(), es_optimizer_users_marked( ES_SITE_OPTIMIZER_USERS_REAL_META ) );
	}

	public function test_submitted_ids_are_read_strictly_and_at_most_200(): void {
		$result = array(
			'changed' => array(),
			'skipped' => array(),
		);

		$this->assertSame( array( 4, 9 ), es_optimizer_users_normalize_ids( array( '4', 4, '0', '-1', 'x', '9' ), $result ) );
		$this->assertSame( array( 'invalid' => 4 ), $result['skipped'] );
		$this->assertCount( 200, es_optimizer_users_normalize_ids( range( 1, 250 ), $result ) );
	}

	public function test_mail_domains_are_checked_on_request_and_flag_the_scan(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ] = array( 'ours.example' );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ]  = array(
			'time'  => 1,
			'users' => array(
				2 => array(
					'signals' => array( 'uncommon_provider' ),
					'domain'  => 'dead.example',
				),
				3 => array(
					'signals' => array( 'uncommon_provider' ),
					'domain'  => 'alive.example',
				),
				4 => array(
					'signals' => array( 'random_address' ),
					'domain'  => 'gmail.com',
				),
				5 => array(
					'signals' => array( 'random_address' ),
					'domain'  => 'ours.example',
				),
			),
		);
		$asked = array();

		$this->assertSame( array( 'dead.example', 'alive.example' ), es_optimizer_users_unchecked_domains( es_optimizer_users_get_scan()['users'] ?? array() ), 'Common providers and normal domains are never checked.' );
		$this->assertSame(
			2,
			es_optimizer_users_check_next_domains(
				static function ( string $domain ) use ( &$asked ): bool {
					$asked[] = $domain;

					return 'alive.example' === $domain;
				}
			)
		);

		$users = es_optimizer_users_get_scan()['users'] ?? array();
		$this->assertSame( array( 'dead.example', 'alive.example' ), $asked );
		$this->assertSame( array( 'uncommon_provider', 'no_mail' ), $users[2]['signals'] ?? null );
		$this->assertSame( 5, $users[2]['score'] ?? null );
		$this->assertSame( array( 'uncommon_provider' ), $users[3]['signals'] ?? null );
		$this->assertSame( array(), es_optimizer_users_unchecked_domains( $users ), 'Both answers are cached.' );
		$this->assertSame( array( 'dead.example' => false, 'alive.example' => true ), es_optimizer_users_mail_results() );
	}

	/**
	 * The scan asks the database whether a profile text has a link; it never reads the text.
	 *
	 * @return void
	 */
	public function test_the_scan_reads_only_whether_a_profile_has_a_link(): void {
		$database        = new wpdb();
		$GLOBALS['wpdb'] = $database;
		es_optimizer_users_read_page( 0, 10 );

		$this->assertStringContainsString( '(des.meta_value LIKE %http://% OR des.meta_value LIKE %https://% OR des.meta_value LIKE %www.%) AS has_link', $database->queries[0] );
		$this->assertStringNotContainsString( 'des.meta_value AS', $database->queries[0] );

		foreach ( array( '1' => true, '0' => false, '' => false ) as $answer => $expected ) {
			$this->assertSame( $expected, es_optimizer_users_read_candidate( $this->row( 9, 'jane@gmail.com', array( 'has_link' => '' === $answer ? null : (string) $answer ) ), array() )['has_link'] ?? null );
		}
	}

	/**
	 * Mail checks end at the time limit, and a click that dies in a look-up keeps the earlier answers and moves on next time.
	 *
	 * @return void
	 */
	public function test_mail_checks_stop_in_time_and_survive_a_dead_click(): void {
		$domains = array( 'a.example', 'slow.example', 'c.example' );
		$users   = array_map( static fn ( string $domain ): array => array( 'signals' => array(), 'domain' => $domain ), $domains );

		$this->assertSame( 1, es_optimizer_users_check_mail_domains( $domains, static fn (): bool => true, 0.0 ), 'One domain is always checked, so every click gets further.' );
		$this->assertSame( array( 'slow.example', 'c.example' ), es_optimizer_users_unchecked_domains( $users ) );

		try {
			es_optimizer_users_check_mail_domains( array( 'slow.example', 'c.example' ), static fn () => throw new RuntimeException( 'The web server ended the request.' ) );
			$this->fail( 'The look-up ends the click.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( array( 'a.example' => true ), es_optimizer_users_mail_results(), 'The earlier answer is kept, and a look-up without an answer is none.' );
		}

		$this->assertSame( array( 'c.example', 'slow.example' ), es_optimizer_users_unchecked_domains( $users ), 'The domain that did not answer goes last.' );
	}

	public function test_mail_checks_older_than_a_week_are_ignored_and_at_most_50_run(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_MAIL_OPTION ] = array(
			'old.example'   => array(
				'ok'   => false,
				'time' => time() - 8 * 86400,
			),
			'fresh.example' => array(
				'ok'   => false,
				'time' => time() - 86400,
			),
		);

		$this->assertSame( array( 'fresh.example' => false ), es_optimizer_users_mail_results() );
		$this->assertSame( 50, es_optimizer_users_check_mail_domains( array_map( static fn ( int $n ): string => "d{$n}.example", range( 1, 60 ) ), static fn (): bool => true ) );
		$this->assertArrayNotHasKey( 'old.example', get_option( ES_SITE_OPTIMIZER_USERS_MAIL_OPTION ), 'Old answers are dropped.' );
		$this->assertNull( es_optimizer_users_check_next_domains( static fn (): bool => true ), 'Nothing to check without a scan.' );
	}

	public function test_the_csv_export_reads_the_users_in_groups(): void {
		$ids = range( 11, 1111 );

		foreach ( $ids as $user_id ) {
			$GLOBALS['es_optimizer_test']['users'][ $user_id ] = array( 'login' => 'user' . $user_id );
		}

		$rows = es_optimizer_users_csv_rows( $ids, array() );
		$this->assertSame( array_map( strval( ... ), $ids ), array_column( array_slice( $rows, 1 ), 0 ), 'Every user is in the file once.' );
		$this->assertSame( array( range( 11, 510 ), range( 511, 1010 ), range( 1011, 1111 ) ), $GLOBALS['es_optimizer_test']['users_cached'] );
	}

	public function test_the_csv_export_never_starts_a_cell_with_a_formula(): void {
		$GLOBALS['es_optimizer_test']['users'] = array(
			7 => array(
				'login'      => '=HYPERLINK("x")',
				'email'      => '@bot@cheap.xyz',
				'registered' => '2026-05-01 10:00:00',
			),
			8 => array(
				'login'      => 'jane',
				'email'      => 'jane@example.com',
				'registered' => '2026-05-02 10:00:00',
			),
		);

		$rows = es_optimizer_users_csv_rows(
			array( 7, 99, 8 ),
			array(
				7 => array(
					'score'   => 5,
					'signals' => array( 'disposable', 'uncommon_provider' ),
					'domain'  => 'cheap.xyz',
				),
			)
		);

		$this->assertSame( array( 'ID', 'Username', 'Email', 'Registered', 'Score', 'Signals', 'Blocked' ), $rows[0] );
		$this->assertSame( array( '7', '\'=HYPERLINK("x")', '\'@bot@cheap.xyz', '2026-05-01 10:00:00', '5', 'disposable uncommon_provider', 'no' ), $rows[1] );
		$this->assertSame( array( '8', 'jane', 'jane@example.com', '2026-05-02 10:00:00', '0', '', 'no' ), $rows[2], 'A user whom the last scan did not flag has no score.' );
		$this->assertCount( 3, $rows, 'A user who no longer exists is left out.' );
		$this->assertSame( "'-1", es_optimizer_users_csv_cell( '-1' ) );
		$this->assertSame( 'plain', es_optimizer_users_csv_cell( 'plain' ) );
	}
}
