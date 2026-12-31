<?php
/**
 * Tests for the search for the accounts that can change the site.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/access.php. The search runs on the SQLite double.
 */
final class AccessTest extends EsOptimizerTestCase {

	/**
	 * Database double.
	 *
	 * @var Es_Optimizer_Test_Sqlite
	 */
	private $database;

	/**
	 * Start with an administrator, and with rights that count as WordPress counts them.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database                             = new Es_Optimizer_Test_Sqlite();
		$GLOBALS['wpdb']                            = $this->database;
		$GLOBALS['es_optimizer_test']['rights_off'] = array();
		$this->database->add_test_user( 1, 'admin', array( 'administrator' => true ), '2020-01-01 00:00:00' );
	}

	/**
	 * Remove the database double.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/**
	 * Get the login names of the accounts found.
	 *
	 * @return array<int, string> Login names, in the order of the list.
	 */
	private function logins(): array {
		return array_map( static fn ( array $account ): string => $account['user']->user_login, es_optimizer_access_get_accounts() );
	}

	/**
	 * Build an account.
	 *
	 * @param array<string, bool> $caps   Roles and rights.
	 * @param bool                $hidden Whether user queries leave it out.
	 * @return array{user: WP_User, super: bool, hidden: bool} Account.
	 */
	private function account( array $caps, bool $hidden = false ): array {
		return array( 'user' => new WP_User( 'jane', 5, 'jane@site.example', '', $caps ), 'super' => false, 'hidden' => $hidden );
	}

	/**
	 * The page needs the right to change the settings, and to see the accounts: of the site, or of the network.
	 *
	 * @return void
	 */
	public function test_who_may_see_the_page(): void {
		foreach ( array(
			array( false, array( 'manage_options', 'list_users' ), true ),
			array( false, array( 'manage_options' ), false ),
			array( false, array( 'list_users', 'manage_network_users' ), false ),
			array( false, array( 'manage_options', 'manage_network_users' ), false ),
			array( true, array( 'manage_options', 'list_users' ), false ),
			array( true, array( 'manage_options', 'manage_network_users' ), true ),
		) as [ $multisite, $capabilities, $expected ] ) {
			$GLOBALS['es_optimizer_test']['multisite']    = $multisite;
			$GLOBALS['es_optimizer_test']['capabilities'] = $capabilities;
			$this->assertSame( $expected, es_optimizer_access_available(), implode( ', ', $capabilities ) );
		}
	}

	/**
	 * Every right counts, when it is given.
	 *
	 * @return void
	 */
	public function test_which_rights_count(): void {
		$rights = es_optimizer_access_rights();
		$this->assertSame(
			array(
				'code'     => array( 'install_plugins', 'update_plugins', 'edit_plugins', 'delete_plugins', 'install_themes', 'update_themes', 'edit_themes', 'delete_themes', 'edit_files', 'update_core' ),
				'switch'   => array( 'activate_plugins', 'switch_themes' ),
				'settings' => array( 'manage_options' ),
				'accounts' => array( 'create_users', 'promote_users', 'edit_users', 'delete_users', 'remove_users' ),
			),
			$rights
		);

		foreach ( array_merge( ...array_values( $rights ) ) as $right ) {
			$this->assertTrue( es_optimizer_access_holds_right( array( 'read' => true, $right => true ) ), $right );
			$this->assertFalse( es_optimizer_access_holds_right( array( 'read' => true, $right => false ) ), $right );
		}

		foreach ( array( array(), array( 'unfiltered_html' => true, 'list_users' => true, 'edit_theme_options' => true ), null, 'manage_options' ) as $other ) {
			$this->assertFalse( es_optimizer_access_holds_right( $other ) );
		}
	}

	/**
	 * The list has every account with a right, from its role or alone, and the newest first.
	 *
	 * @return void
	 */
	public function test_which_accounts_are_found(): void {
		$GLOBALS['es_optimizer_test']['roles'] = array(
			'helper' => array( 'read', 'update_core' ),
			'guest'  => array( 'read' ),
		);
		$this->database->add_test_user( 2, 'editor', array( 'editor' => true ) );
		$this->database->add_test_user( 3, 'alone', array( 'subscriber' => true, 'install_plugins' => true ), '2026-05-01 00:00:00' );
		$this->database->add_test_user( 4, 'denied', array( 'subscriber' => true, 'install_plugins' => false ) );
		$this->database->add_test_user( 5, 'helper', array( 'helper' => true ), '2026-05-02 00:00:00' );
		$this->database->add_test_user( 6, 'guest', array( 'guest' => true ) );
		$this->database->add_test_user( 7, 'shop', array( 'shop_manager' => true ) );
		$this->database->add_test_user( 8, 'twin', array( 'customer' => true, 'administrator' => true ), '2026-05-02 00:00:00' );
		$this->database->add_test_user( 9, 'nobody', array() );

		$this->assertSame( array( 'twin', 'helper', 'alone', 'admin' ), $this->logins() );
		$this->assertSame( array( array( 1, 3, 4, 5, 8 ) ), $GLOBALS['es_optimizer_test']['users_cached'], 'All are read together; the one whose right was taken is found, and then left out.' );
	}

	/**
	 * The search reads only the rights on this site, and each account once.
	 *
	 * @return void
	 */
	public function test_the_search_reads_the_rights_on_this_site(): void {
		$this->database->insert( 'wp_usermeta', array( 'user_id' => '1', 'meta_key' => 'wp_capabilities', 'meta_value' => 'a:1:{s:13:"administrator";b:1;}' ) );
		$this->database->insert( 'wp_usermeta', array( 'user_id' => '20', 'meta_key' => 'wp_2_capabilities', 'meta_value' => 'a:1:{s:13:"administrator";b:1;}' ) );
		$this->database->insert( 'wp_usermeta', array( 'user_id' => '21', 'meta_key' => 'description', 'meta_value' => '"administrator" and "manage_options"' ) );
		$this->database->insert( 'wp_usermeta', array( 'user_id' => '22', 'meta_key' => 'wp_capabilities', 'meta_value' => 'a:1:{s:14:"administrators";b:1;}' ) );

		$this->assertSame( array( 1 ), es_optimizer_access_find_ids() );
	}

	/**
	 * A name whose letters are written as codes is found too: PHP reads it as the name.
	 *
	 * @return void
	 */
	public function test_a_name_written_in_codes_is_found(): void {
		$this->database->insert( 'wp_usermeta', array( 'user_id' => '30', 'meta_key' => 'wp_capabilities', 'meta_value' => 'a:1:{S:13:"\61dministrator";b:1;}' ) );

		$this->assertSame( array( 1, 30 ), es_optimizer_access_find_ids() );
	}

	/**
	 * A sign in the name of a role that LIKE reads as "any letter" stands for itself.
	 *
	 * @return void
	 */
	public function test_signs_in_the_name_of_a_role(): void {
		$GLOBALS['es_optimizer_test']['roles'] = array( 'site_lead' => array( 'manage_options' ) );
		$this->database->add_test_user( 40, 'lead', array( 'site_lead' => true ) );
		$this->database->add_test_user( 41, 'other', array( 'site-lead' => true ) );

		$this->assertSame( array( 1, 40 ), es_optimizer_access_find_ids() );
	}

	/**
	 * Without an answer of the database there is no list, which is not the same as an empty one.
	 *
	 * @return void
	 */
	public function test_a_failed_search(): void {
		$this->database->failing = array( 'wp_usermeta' );
		$this->assertNull( es_optimizer_access_find_ids() );
		$this->assertNull( es_optimizer_access_get_accounts() );

		unset( $GLOBALS['wpdb'] );
		$this->assertNull( es_optimizer_access_find_ids() );
	}

	/**
	 * Rights that outlived their account are not listed, and without any account nobody is looked up.
	 *
	 * @return void
	 */
	public function test_rights_without_an_account(): void {
		unset( $GLOBALS['es_optimizer_test']['users'][1] );

		$this->assertSame( array(), es_optimizer_access_get_accounts() );
		$this->assertArrayNotHasKey( 'get_users', $GLOBALS['es_optimizer_test'], 'WordPress would answer with every account.' );
	}

	/**
	 * An account that WordPress's own query leaves out is listed, with a mark.
	 *
	 * @return void
	 */
	public function test_a_hidden_account(): void {
		$this->database->add_test_user( 2, 'ghost', array( 'administrator' => true ) );
		$GLOBALS['es_optimizer_test']['hidden_users'] = array( 2 );

		$accounts = es_optimizer_access_get_accounts();
		$this->assertSame( array( 'ghost', 'admin' ), $this->logins() );
		$this->assertSame( array( true, false ), array_column( $accounts, 'hidden' ) );
		$this->assertSame( array( false, false ), array_column( $accounts, 'super' ) );
		$this->assertSame( array( 'include' => array( 2, 1 ), 'fields' => 'ID', 'blog_id' => 0 ), $GLOBALS['es_optimizer_test']['get_users'] );
	}

	/**
	 * On a network the super administrators are listed, also without a role on this site, and once each.
	 *
	 * @return void
	 */
	public function test_super_administrators(): void {
		$GLOBALS['es_optimizer_test']['super_admins'] = array( 'gone', array( 'damaged' ), 'admin', 'boss' );
		$GLOBALS['es_optimizer_test']['users'][50]    = array( 'login' => 'boss', 'registered' => '2019-01-01 00:00:00', 'caps' => array() );
		$this->assertSame( array(), es_optimizer_access_super_ids(), 'A single site has none.' );
		$this->assertSame( array( 'admin' ), $this->logins() );

		$GLOBALS['es_optimizer_test']['multisite'] = true;
		$this->database->add_test_user( 2, 'local', array( 'administrator' => true ), '2026-02-02 00:00:00' );
		$this->assertSame( array( 1, 50 ), es_optimizer_access_super_ids() );
		$this->assertSame( array( 'local', 'admin', 'boss' ), $this->logins() );
		$this->assertSame( array( false, true, true ), array_column( es_optimizer_access_get_accounts(), 'super' ) );

		$GLOBALS['es_optimizer_test']['super_admins'] = '';
		$this->assertSame( array(), es_optimizer_access_super_ids(), 'A damaged setting names nobody.' );
	}

	/**
	 * What an account can do is what WordPress allows it now.
	 *
	 * @return void
	 */
	public function test_powers(): void {
		$this->database->add_test_user( 2, 'alone', array( 'subscriber' => true, 'install_plugins' => true ) );
		$this->assertSame( array( 'code', 'switch', 'settings', 'accounts' ), es_optimizer_access_get_powers( get_userdata( 1 ) ) );
		$this->assertSame( array( 'code' ), es_optimizer_access_get_powers( get_userdata( 2 ) ) );

		$GLOBALS['es_optimizer_test']['rights_off'] = array( 'install_plugins' );
		$this->assertSame( array( 'switch', 'settings', 'accounts' ), es_optimizer_access_get_powers( get_userdata( 1 ) ) );
		$this->assertSame( array(), es_optimizer_access_get_powers( get_userdata( 2 ) ) );
	}

	/**
	 * Accounts, and what is unusual about each.
	 *
	 * @return array<string, array{array<string, bool>, bool, array<int, string>}> Roles and rights, whether it is hidden, and the signs.
	 */
	public static function signs(): array {
		return array(
			'an administrator'            => array( array( 'administrator' => true ), false, array() ),
			'a hidden administrator'      => array( array( 'administrator' => true ), true, array( 'hidden' ) ),
			'a role with changed rights'  => array( array( 'editor' => true ), false, array( 'role' ) ),
			'a role made for this site'   => array( array( 'helper' => true ), false, array() ),
			'rights beside the role'      => array( array( 'author' => true, 'edit_users' => true ), false, array( 'alone' ) ),
			'a right taken from the role' => array( array( 'administrator' => true, 'edit_users' => false ), false, array() ),
			'all of them'                 => array( array( 'editor' => true, 'edit_users' => true ), true, array( 'hidden', 'role', 'alone' ) ),
		);
	}

	/**
	 * Only what is unusual gets a sign.
	 *
	 * @param array<string, bool> $caps     Roles and rights.
	 * @param bool                $hidden   Whether user queries leave the account out.
	 * @param array<int, string>  $expected Signs.
	 * @return void
	 */
	#[DataProvider( 'signs' )]
	public function test_signs( array $caps, bool $hidden, array $expected ): void {
		$GLOBALS['es_optimizer_test']['roles'] = array(
			'editor' => array( 'read', 'manage_options' ),
			'helper' => array( 'read', 'manage_options' ),
		);

		$this->assertSame( $expected, es_optimizer_access_get_signs( $this->account( $caps, $hidden ) ) );
	}

	/**
	 * Each role of WordPress and WooCommerce that has no such rights by itself is known.
	 *
	 * @return void
	 */
	public function test_roles_that_normally_have_no_such_rights(): void {
		foreach ( array( 'editor', 'author', 'contributor', 'subscriber', 'customer' ) as $role ) {
			$this->assertSame( array(), es_optimizer_access_get_signs( $this->account( array( $role => true ) ) ), $role );
			$GLOBALS['es_optimizer_test']['roles'] = array( $role => array( 'read', 'edit_plugins' ) );
			$this->assertSame( array( 'role' ), es_optimizer_access_get_signs( $this->account( array( $role => true ) ) ), $role );
		}
	}

	/**
	 * Application passwords are read without the password itself, and a damaged entry stops nothing.
	 *
	 * @return void
	 */
	public function test_application_passwords(): void {
		$this->assertSame( array(), es_optimizer_access_get_app_passwords( 1 ) );

		$GLOBALS['es_optimizer_test']['user_meta'][1]['_application_passwords'] = array(
			3 => array( 'uuid' => 'a', 'name' => 'Phone', 'password' => 'secret-hash', 'created' => 1700000000, 'last_used' => 1700086400, 'last_ip' => '192.0.2.7' ),
			4 => 'damaged',
			5 => array( 'name' => 'New', 'created' => '1700000001', 'last_used' => null, 'last_ip' => null ),
			6 => array(),
		);
		$this->assertSame(
			array(
				array( 'name' => 'Phone', 'created' => 1700000000, 'last_used' => 1700086400, 'last_ip' => '192.0.2.7' ),
				array( 'name' => 'New', 'created' => 1700000001, 'last_used' => 0, 'last_ip' => '' ),
				array( 'name' => '', 'created' => 0, 'last_used' => 0, 'last_ip' => '' ),
			),
			es_optimizer_access_get_app_passwords( 1 )
		);

		$GLOBALS['es_optimizer_test']['user_meta'][1]['_application_passwords'] = 'damaged';
		$this->assertSame( array(), es_optimizer_access_get_app_passwords( 1 ) );
	}
}
