<?php
/**
 * Tests for the page Who Controls This Site.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/access-page.php with the doubles from the bootstrap.
 */
final class AccessPageTest extends EsOptimizerTestCase {

	/**
	 * Database double.
	 *
	 * @var Es_Optimizer_Test_Sqlite
	 */
	private $database;

	/**
	 * Start with an administrator who looks at the page.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database                               = new Es_Optimizer_Test_Sqlite();
		$GLOBALS['wpdb']                              = $this->database;
		$GLOBALS['es_optimizer_test']['rights_off']   = array();
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users', 'list_app_passwords' );
		$this->database->add_test_user( 1, 'admin', array( 'administrator' => true ), '2020-01-02 03:04:05' );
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
	 * Print the page.
	 *
	 * @return string HTML.
	 */
	private function page(): string {
		return $this->capture( 'es_optimizer_access_render_tab' );
	}

	/**
	 * Build an account.
	 *
	 * @param array<string, bool> $caps  Roles and rights.
	 * @param bool                $super Whether it is a super administrator.
	 * @return array{user: WP_User, super: bool, hidden: bool} Account.
	 */
	private function account( array $caps, bool $super = false ): array {
		$GLOBALS['es_optimizer_test']['users'][5] = array( 'login' => 'jane', 'caps' => $caps );

		return array( 'user' => get_userdata( 5 ), 'super' => $super, 'hidden' => false );
	}

	/**
	 * The page is on the Security tab, for whoever may see the accounts.
	 *
	 * @return void
	 */
	public function test_the_page_is_on_the_security_tab(): void {
		$_GET = array( 'tab' => 'access' );
		$page = $this->capture( 'es_optimizer_settings_page' );

		$this->assertStringContainsString( 'aria-current="true">Security</a>', $page );
		$this->assertStringContainsString( 'tab=access" class="current" aria-current="page">Who Controls This Site</a>', $page );
		$this->assertStringContainsString( '<h2>Who Controls This Site</h2><p>See every account that can change this site, ', $page );
		$this->assertStringContainsString( 'page=es-optimizer-settings&tab=access', es_optimizer_access_page_url() );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$this->assertStringNotContainsString( 'Who Controls This Site', $this->capture( 'es_optimizer_settings_page' ), 'The page has email addresses.' );
	}

	/**
	 * A row has the account with a link to its own screen, what it can do, its role, and when it was registered.
	 *
	 * @return void
	 */
	public function test_a_row(): void {
		$page = $this->page();

		$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">Accounts that can change this site</h2><p>1 account.</p><table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr><th scope="col" class="manage-column column-account column-primary">Account</th>', $page );
		$this->assertStringContainsString( '">Application passwords</th></tr></thead><tbody><tr><td class="column-account column-primary"><strong><a class="row-title" href="https://site.example/wp-admin/user-edit.php?user_id=1">admin</a></strong> (you)<br />admin@site.example<button type="button" class="toggle-row">', $page );
		$this->assertStringContainsString( '<td class="column-powers" data-colname="What it can do">Everything</td><td class="column-role" data-colname="Role">Administrator</td><td class="column-registered" data-colname="Registered">2020-01-02 03:04</td><td class="column-passwords" data-colname="Application passwords">–</td></tr></tbody></table>', $page );
		$this->assertStringNotContainsString( '<form', $page );
		$this->assertStringNotContainsString( '<button type="submit"', $page );
	}

	/**
	 * What is unusual about an account stands below it, and the one who looks is the only "you".
	 *
	 * @return void
	 */
	public function test_unusual_accounts(): void {
		$GLOBALS['es_optimizer_test']['roles']        = array( 'author' => array( 'read', 'manage_options' ) );
		$GLOBALS['es_optimizer_test']['hidden_users'] = array( 2 );
		$GLOBALS['es_optimizer_test']['no_edit_link'] = array( 2 );
		$this->database->add_test_user( 2, 'ghost', array( 'author' => true, 'edit_users' => true ) );
		$page = $this->page();

		$this->assertStringContainsString( '<p>2 accounts, the newest first.</p>', $page );
		$this->assertStringContainsString(
			'<strong>ghost</strong><br />ghost@site.example'
			. '<br /><strong>Something hides this account from the Users screen.</strong>'
			. '<br /><strong>Its role normally has no such rights.</strong>'
			. '<br /><strong>It has rights of its own, beside its role.</strong><button',
			$page
		);
		$this->assertStringContainsString( '>Change the settings; Manage accounts</td><td class="column-role" data-colname="Role">Author</td>', $page );
		$this->assertSame( 1, substr_count( $page, '(you)' ) );
	}

	/**
	 * What an account can do, in words.
	 *
	 * @return void
	 */
	public function test_powers_in_words(): void {
		$this->assertSame( 'Everything', es_optimizer_access_describe_powers( $this->account( array( 'administrator' => true ) ) ) );
		$this->assertSame( 'Everything, on every site of the network', es_optimizer_access_describe_powers( $this->account( array(), true ) ) );
		$this->assertSame( 'Install, change, and delete code; Switch plugins or themes', es_optimizer_access_describe_powers( $this->account( array( 'switch_themes' => true, 'edit_files' => true ) ) ) );

		$GLOBALS['es_optimizer_test']['rights_off'] = array( 'edit_files' );
		$this->assertSame( 'Nothing now, because this site switches its rights off', es_optimizer_access_describe_powers( $this->account( array( 'edit_files' => true ) ) ) );
	}

	/**
	 * The roles, in words: translated names, and the network's own one first.
	 *
	 * @return void
	 */
	public function test_roles_in_words(): void {
		$GLOBALS['es_optimizer_test']['translations'] = array( 'Editor' => 'Redakteur' );

		$this->assertSame( 'Redakteur, Shop manager', es_optimizer_access_describe_roles( $this->account( array( 'editor' => true, 'shop_manager' => true ) ) ) );
		$this->assertSame( 'No role', es_optimizer_access_describe_roles( $this->account( array( 'edit_files' => true ) ) ) );
		$this->assertSame( 'Super administrator', es_optimizer_access_describe_roles( $this->account( array(), true ) ) );
		$this->assertSame( 'Super administrator, Administrator', es_optimizer_access_describe_roles( $this->account( array( 'administrator' => true ), true ) ) );
	}

	/**
	 * Each application password has its name, its creation, and its last use, and never its hash.
	 *
	 * @return void
	 */
	public function test_application_passwords(): void {
		$GLOBALS['es_optimizer_test']['user_meta'][1]['_application_passwords'] = array(
			array( 'name' => 'Phone <b>', 'password' => 'secret-hash', 'created' => 1700000000, 'last_used' => 1700086400, 'last_ip' => '192.0.2.7' ),
			array( 'name' => 'Backup', 'created' => 1700000000, 'last_used' => 1700086400, 'last_ip' => null ),
			array( 'name' => 'Unused', 'created' => 1700000000, 'last_used' => null, 'last_ip' => null ),
		);
		$page = $this->page();

		$this->assertStringContainsString(
			'<ul><li><strong>Phone &lt;b&gt;</strong><br />Created 2023-11-14 22:13. Last used 2023-11-15 22:13 from 192.0.2.7.</li>'
			. '<li><strong>Backup</strong><br />Created 2023-11-14 22:13. Last used 2023-11-15 22:13.</li>'
			. '<li><strong>Unused</strong><br />Created 2023-11-14 22:13. Never used.</li></ul></td></tr>',
			$page
		);
		$this->assertStringNotContainsString( 'secret-hash', $page );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users' );
		$page = $this->page();
		$this->assertStringContainsString( 'data-colname="Application passwords">You may not see them</td>', $page );
		$this->assertStringNotContainsString( 'Phone', $page );
	}

	/**
	 * Names and addresses from the accounts are shown as text.
	 *
	 * @return void
	 */
	public function test_the_accounts_are_shown_as_text(): void {
		$GLOBALS['es_optimizer_test']['roles'] = array( '<i>role</i>' => array( 'manage_options' ) );
		$this->database->add_test_user( 2, '<img src=x>', array( '<i>role</i>' => true ) );
		$page = $this->page();

		$this->assertStringNotContainsString( '<img', $page );
		$this->assertStringNotContainsString( '<i>', $page );
		$this->assertStringContainsString( '&lt;img src=x&gt;</a></strong><br />&lt;img src=x&gt;@site.example', $page );
	}

	/**
	 * A failed search is an error and shows no list. An empty list says so.
	 *
	 * @return void
	 */
	public function test_no_accounts(): void {
		unset( $GLOBALS['es_optimizer_test']['users'][1] );
		$page = $this->page();
		$this->assertStringContainsString( '<p>0 accounts, the newest first.</p>', $page );
		$this->assertStringContainsString( 'No accounts were found.</td></tr></tbody></table>', $page );

		$this->database->failing = array( 'wp_usermeta' );
		$page                    = $this->page();
		$this->assertStringEndsWith( '<div class="notice notice-error inline"><p>The accounts could not be read from the database. Try again.</p></div>', $page );
		$this->assertStringNotContainsString( '<table', $page );
	}

	/**
	 * A long list is shown in pages of a hundred.
	 *
	 * @return void
	 */
	public function test_pages(): void {
		for ( $user_id = 2; $user_id <= 101; $user_id++ ) {
			$this->database->add_test_user( $user_id, 'user-' . $user_id, array( 'administrator' => true ) );
		}

		$page = $this->page();
		$this->assertSame( 100, substr_count( $page, 'class="row-title"' ) );
		$this->assertStringContainsString( '<p>101 accounts, the newest first.</p>', $page );
		$this->assertStringContainsString( '<p>Page 1 of 2. <a href="', $page );
		$this->assertStringContainsString( 'tab=access&amp;paged=2">Next page</a>', $page );
		$this->assertStringNotContainsString( '>admin</a>', $page );

		foreach ( array( '2', '9' ) as $paged ) {
			$_GET = array( 'paged' => $paged );
			$page = $this->page();
			$this->assertSame( 1, substr_count( $page, 'class="row-title"' ) );
			$this->assertStringContainsString( '>admin</a>', $page );
			$this->assertStringContainsString( '<p>Page 2 of 2. <a href="', $page );
		}

		$_GET = array( 'paged' => '0' );
		$this->assertStringContainsString( '<p>Page 1 of 2. ', $this->page() );
	}

	/**
	 * The notes say what WordPress does not record, and lead to its screen for changes.
	 *
	 * @return void
	 */
	public function test_notes(): void {
		$page = $this->page();
		$this->assertStringEndsWith(
			'</table><div class="es-optimizer-access-notes"><p>WordPress keeps no history of logins, so this page cannot say when somebody last logged in. The use of an application password is recorded, at most once a day.</p>'
			. '<p>With an application password, an app or another site can act as the account, without its normal password. Open the account to revoke one.</p>'
			. '<h2>If you do not know an account</h2>'
			. '<p>Ask the people who work on this site, and your host. If nobody knows it, someone has probably got in. Delete the account on the Users screen, change the passwords of the other accounts in this list, update WordPress, the plugins, and the themes, and check the files with the other tools on this tab.</p>'
			. '<p><a href="' . admin_url( 'users.php' ) . '">Open the Users screen</a></p></div>',
			$page
		);

		$GLOBALS['es_optimizer_test']['app_passwords_off'] = true;
		$this->assertStringContainsString( 'Open the account to revoke one.</p><p>Application passwords are turned off on this site, so none of them can be used now.</p><h2>', $this->page() );

		$GLOBALS['es_optimizer_test']['multisite'] = true;
		$this->assertStringEndsWith( '<p><a href="https://site.example/wp-admin/network/users.php">Open the Users screen of the network</a></p></div>', $this->page() );
	}

	/**
	 * A hostile translation of any text on the page prints as text.
	 *
	 * @return void
	 */
	public function test_translations_are_escaped(): void {
		$GLOBALS['es_optimizer_test']['roles']        = array( 'editor' => array( 'manage_options' ) );
		$GLOBALS['es_optimizer_test']['hidden_users'] = array( 2 );
		$this->database->add_test_user( 2, 'ghost', array( 'editor' => true, 'edit_users' => true ) );
		$GLOBALS['es_optimizer_test']['user_meta'][1]['_application_passwords'] = array( array( 'name' => 'Phone', 'created' => 1, 'last_used' => 0 ) );
		$texts = array( 'Who Controls This Site', 'Accounts that can change this site', '%s accounts, the newest first.', 'Account', 'What it can do', 'Role', 'Registered', 'Application passwords', '(you)', 'Everything', 'Change the settings', 'Editor', 'Something hides this account from the Users screen.', 'Its role normally has no such rights.', 'It has rights of its own, beside its role.', 'Never used.', 'Created %s.', 'If you do not know an account', 'Open the Users screen', 'Application passwords are turned off on this site, so none of them can be used now.' );
		$GLOBALS['es_optimizer_test']['app_passwords_off'] = true;
		$GLOBALS['es_optimizer_test']['translations'] = array_fill_keys( $texts, '<img src=x onerror=alert(1)>' );

		$page = $this->page();
		$this->assertStringNotContainsString( '<img', $page );
		$this->assertGreaterThanOrEqual( count( $texts ), substr_count( $page, '&lt;img src=x' ) );
	}
}
