<?php
/**
 * Tests for the Account Privacy settings.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * What each setting closes, for whom, and what it leaves alone.
 */
final class PrivacyTest extends EsOptimizerTestCase {

	/**
	 * Start as a visitor.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['es_optimizer_test']['user_id']      = 0;
		$GLOBALS['es_optimizer_test']['capabilities'] = array();
		update_option( 'permalink_structure', '/%postname%/' );
	}

	/**
	 * Remove what the tests sent.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$_POST = array();
		delete_option( 'permalink_structure' );
		parent::tearDown();
	}

	/**
	 * Get the address that a callback redirects to.
	 *
	 * @param callable(): void $callback Callback.
	 * @return string|null Address, or null without a redirect.
	 */
	private function redirect_address( callable $callback ): ?string {
		try {
			$callback();
		} catch ( Es_Optimizer_Test_Redirect $redirect ) {
			return $redirect->getMessage();
		}

		return null;
	}

	/**
	 * With everything off, each callback gives back what it got; also what is not of the expected kind.
	 *
	 * @return void
	 */
	public function test_everything_off_changes_nothing(): void {
		$error   = new WP_Error( 'invalid_username', 'No such user.' );
		$confirm = new WP_Error( 'confirm', 'Check your email.', 'message' );
		$request = new WP_REST_Request( 'GET', '/wp/v2/users' );
		$data    = array( 'author_name' => 'Erin', 'author_url' => 'https://site.example/author/erin/' );

		$this->assertTrue( es_optimizer_privacy_filter_app_passwords( true ) );
		$this->assertTrue( es_optimizer_privacy_filter_xmlrpc( true ) );
		$this->assertSame( 'wp_xmlrpc_server', es_optimizer_privacy_refuse_xmlrpc( 'wp_xmlrpc_server' ) );
		$this->assertSame( array( 'X-Pingback' => 'x' ), es_optimizer_privacy_filter_headers( array( 'X-Pingback' => 'x' ) ) );
		es_optimizer_privacy_remove_rsd_link();
		$this->assertSame( array(), $this->removals() );
		$this->assertSame( array( 'author' => '1' ), es_optimizer_privacy_filter_request( array( 'author' => '1' ) ) );
		$this->assertSame( array( 'author_name' => 'erin' ), es_optimizer_privacy_filter_request( array( 'author_name' => 'erin' ) ) );
		$this->assertSame( 'provider', es_optimizer_privacy_filter_sitemap( 'provider', 'users' ) );
		$this->assertSame( $data, es_optimizer_privacy_filter_embed( $data ) );
		$this->assertNull( es_optimizer_privacy_filter_rest_users( null, array(), $request ) );
		$this->assertSame( array( 'comment-author-erin' ), es_optimizer_privacy_filter_comment_class( array( 'comment-author-erin' ) ) );
		$this->assertSame( $error, es_optimizer_privacy_filter_login_error( $error ) );
		$this->assertNull( $this->redirect_address( static fn () => es_optimizer_privacy_answer_lost_password( new WP_Error( 'invalidcombo', 'No.' ) ) ) );
		$this->assertSame( 'Check your email.', es_optimizer_privacy_filter_confirmation( $confirm )->get_error_message() );
		$_POST = array( 'wc_reset_password' => 'true' );
		$this->assertNull( $this->redirect_address( static fn () => es_optimizer_privacy_answer_shop_lost_password( new WP_Error(), false ) ) );
		$this->assertSame( 'Sent.', es_optimizer_privacy_filter_shop_confirmation( 'Sent.' ) );
	}

	/**
	 * Values of another kind, which another plugin can pass on, come back as they are.
	 *
	 * @return void
	 */
	public function test_values_of_another_kind_pass_through(): void {
		$this->store_options( array_fill_keys( array( 'hide_usernames', 'disable_author_pages', 'disable_xmlrpc', 'disable_app_passwords' ), 1 ) );

		foreach ( array( null, false, 'text', 7 ) as $value ) {
			$this->assertSame( $value, es_optimizer_privacy_filter_headers( $value ) );
			$this->assertSame( $value, es_optimizer_privacy_filter_request( $value ) );
			$this->assertSame( $value, es_optimizer_privacy_filter_embed( $value ) );
			$this->assertSame( $value, es_optimizer_privacy_filter_comment_class( $value ) );
			$this->assertSame( $value, es_optimizer_privacy_filter_login_error( $value ) );
			$this->assertSame( $value, es_optimizer_privacy_filter_confirmation( $value ) );
			$this->assertSame( $value, es_optimizer_privacy_filter_rest_users( $value, array(), 'no request' ) );
			$this->assertNull( $this->redirect_address( static fn () => es_optimizer_privacy_answer_lost_password( $value ) ) );
		}
	}

	/**
	 * Application passwords are off for WordPress, whatever another plugin says.
	 *
	 * @return void
	 */
	public function test_application_passwords(): void {
		$this->store_options( array( 'disable_app_passwords' => 1 ) );
		$this->assertFalse( es_optimizer_privacy_filter_app_passwords( true ) );
	}

	/**
	 * XML-RPC is refused with status 403, and pages do not name its address.
	 *
	 * @return void
	 */
	public function test_xmlrpc(): void {
		$this->store_options( array( 'disable_xmlrpc' => 1 ) );
		$this->assertFalse( es_optimizer_privacy_filter_xmlrpc( true ) );
		$this->assertSame( array( 'Link' => 'x' ), es_optimizer_privacy_filter_headers( array( 'X-Pingback' => 'https://site.example/xmlrpc.php', 'Link' => 'x' ) ) );
		es_optimizer_privacy_remove_rsd_link();
		$this->assertSame( array( 'wp_head rsd_link 10' ), $this->removals() );

		try {
			es_optimizer_privacy_refuse_xmlrpc( 'wp_xmlrpc_server' );
			$this->fail( 'The request went on.' );
		} catch ( Es_Optimizer_Test_Die $stop ) {
			$this->assertSame( 'XML-RPC is turned off on this site.', $stop->getMessage() );
			$this->assertSame( array( 403, 403 ), array( $GLOBALS['es_optimizer_test']['status'], $stop->getCode() ) );
		}
	}

	/**
	 * An address with the number of an author is not found for a visitor; the page itself stays public.
	 *
	 * @return void
	 */
	public function test_hidden_usernames_and_author_addresses(): void {
		$this->store_options( array( 'hide_usernames' => 1 ) );
		$not_found = array( 'error' => '404' );

		foreach ( array( '1', '1,2', '-1', array( '1' ) ) as $number ) {
			$this->assertSame( $not_found, es_optimizer_privacy_filter_request( array( 'author' => $number, 'feed' => 'rss2' ) ) );
		}

		foreach ( array( array( 'author_name' => 'erin' ), array( 'author' => '' ), array( 'author' => '0' ), array( 'p' => '1' ), array() ) as $other ) {
			$this->assertSame( $other, es_optimizer_privacy_filter_request( $other ) );
		}

		// With plain permalinks, this is the address of the author page.
		foreach ( array( '', false ) as $plain ) {
			update_option( 'permalink_structure', $plain );
			$this->assertSame( array( 'author' => '1' ), es_optimizer_privacy_filter_request( array( 'author' => '1' ) ) );
		}
		update_option( 'permalink_structure', '/%postname%/' );

		$GLOBALS['es_optimizer_test']['is_admin'] = true;
		$this->assertSame( array( 'author' => '1' ), es_optimizer_privacy_filter_request( array( 'author' => '1' ) ), 'The list of posts in the admin area.' );
		$GLOBALS['es_optimizer_test']['is_admin'] = false;

		foreach ( array( 'edit_posts', 'list_users' ) as $right ) {
			$GLOBALS['es_optimizer_test']['capabilities'] = array( $right );
			$this->assertSame( array( 'author' => '1' ), es_optimizer_privacy_filter_request( array( 'author' => '1' ) ), $right );
		}
	}

	/**
	 * Closed author pages are not found by name or number, with any permalinks, for everybody. The admin area works.
	 *
	 * @return void
	 */
	public function test_closed_author_pages(): void {
		$this->store_options( array( 'disable_author_pages' => 1 ) );
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'edit_posts', 'list_users', 'manage_options' );

		foreach ( array( '/%postname%/', '' ) as $structure ) {
			update_option( 'permalink_structure', $structure );
			$this->assertSame( array( 'error' => '404' ), es_optimizer_privacy_filter_request( array( 'author' => '1' ) ) );
			$this->assertSame( array( 'error' => '404' ), es_optimizer_privacy_filter_request( array( 'author_name' => 'erin', 'paged' => '2' ) ) );
		}
		$this->assertSame( array( 'p' => '1', 'author_name' => '' ), es_optimizer_privacy_filter_request( array( 'p' => '1', 'author_name' => '' ) ) );

		$this->store_options( array( 'disable_author_pages' => 1, 'hide_usernames' => 1 ) );
		update_option( 'permalink_structure', '/%postname%/' );
		$this->assertSame( array( 'error' => '404' ), es_optimizer_privacy_filter_request( array( 'author' => '1' ) ), 'Both settings: also for people who may see the users.' );

		$GLOBALS['es_optimizer_test']['is_admin'] = true;
		$this->assertSame( array( 'author' => '1' ), es_optimizer_privacy_filter_request( array( 'author' => '1' ) ) );
	}

	/**
	 * Either setting takes the authors out of the sitemap and their address out of an embed; only one hides the name.
	 *
	 * @return void
	 */
	public function test_sitemap_and_embed(): void {
		$data = array( 'title' => 'A post', 'author_name' => 'erin', 'author_url' => 'https://site.example/author/erin/' );

		foreach ( array( 'hide_usernames' => 'Test site', 'disable_author_pages' => 'erin' ) as $option => $name ) {
			$this->store_options( array( $option => 1 ) );
			$this->assertFalse( es_optimizer_privacy_filter_sitemap( 'provider', 'users' ), $option );
			$this->assertSame( 'provider', es_optimizer_privacy_filter_sitemap( 'provider', 'posts' ), $option );
			$this->assertSame( array( 'title' => 'A post', 'author_name' => $name, 'author_url' => 'https://site.example' ), es_optimizer_privacy_filter_embed( $data ), $option );
		}
	}

	/**
	 * The REST API shows no user to a visitor or a customer, except their own account. Other routes are not touched.
	 *
	 * @return void
	 */
	public function test_users_in_the_rest_api(): void {
		$this->store_options( array( 'hide_usernames' => 1 ) );
		$ask = static fn ( string $route ): mixed => es_optimizer_privacy_filter_rest_users( null, array(), new WP_REST_Request( 'GET', $route ) );

		foreach ( array( '/wp/v2/users', '/wp/v2/users/', '/WP/v2/Users', '/wp/v2/users/1', '/wp/v2/users/1/application-passwords' ) as $route ) {
			$error = $ask( $route );
			$this->assertInstanceOf( WP_Error::class, $error, $route );
			$this->assertSame( array( 'rest_user_cannot_view', 'Sorry, you are not allowed to list users.', array( 'status' => 401 ) ), array( $error->get_error_code(), $error->get_error_message(), $error->get_error_data() ) );
		}

		foreach ( array( '/wp/v2/users/me', '/wp/v2/usersx', '/wp/v2/posts', '/my/wp/v2/users', '/wp/v2/users2/1' ) as $route ) {
			$this->assertNull( $ask( $route ), $route );
		}

		// A customer.
		$GLOBALS['es_optimizer_test']['user_id'] = 7;
		foreach ( array( '/wp/v2/users/7', '/wp/v2/users/7/application-passwords', '/wp/v2/users/ME/application-passwords' ) as $route ) {
			$this->assertNull( $ask( $route ), $route );
		}
		foreach ( array( '/wp/v2/users', '/wp/v2/users/8', '/wp/v2/users/77' ) as $route ) {
			$this->assertSame( array( 'status' => 403 ), $ask( $route )->get_error_data(), $route );
		}

		foreach ( array( 'edit_posts', 'list_users' ) as $right ) {
			$GLOBALS['es_optimizer_test']['capabilities'] = array( $right );
			$this->assertNull( $ask( '/wp/v2/users' ), $right );
		}
	}

	/**
	 * The classes of a comment lose the one with the username, and nothing else.
	 *
	 * @return void
	 */
	public function test_comment_classes(): void {
		$this->store_options( array( 'hide_usernames' => 1 ) );
		$this->assertSame(
			array( 'comment', 'byuser', 'bypostauthor', 'my-comment-author-box', 5 ),
			es_optimizer_privacy_filter_comment_class( array( 'comment', 'byuser', 'comment-author-erin', 'bypostauthor', 'my-comment-author-box', 5 ) )
		);
	}

	/**
	 * Every error that depends on whether an account exists becomes the same one. Others are kept.
	 *
	 * @return void
	 */
	public function test_login_errors(): void {
		$this->store_options( array( 'hide_usernames' => 1 ) );

		foreach ( array( 'invalid_username', 'invalid_email', 'incorrect_password', 'application_passwords_disabled', 'application_passwords_disabled_for_user' ) as $code ) {
			$error = es_optimizer_privacy_filter_login_error( new WP_Error( $code, 'The password for the user erin.' ) );
			$this->assertSame(
				array( 'incorrect_password', '<strong>Error:</strong> The username, the email address, or the password is not correct.', array( 'status' => 401 ) ),
				array( $error->get_error_code(), $error->get_error_message(), $error->get_error_data() ),
				$code
			);
		}

		foreach ( array( new WP_Error( 'empty_password', 'Empty.' ), new WP_Error( 'es_optimizer_blocked', 'Blocked.' ), new WP_User( 'erin', 3 ) ) as $other ) {
			$this->assertSame( $other, es_optimizer_privacy_filter_login_error( $other ) );
		}
	}

	/**
	 * The lost-password form leads an unknown name to the page of a known one. Other errors are shown.
	 *
	 * @return void
	 */
	public function test_lost_password(): void {
		$this->store_options( array( 'hide_usernames' => 1 ) );
		$answer = fn ( WP_Error $errors ): ?string => $this->redirect_address( static fn () => es_optimizer_privacy_answer_lost_password( $errors ) );

		foreach ( array( 'invalid_email', 'invalidcombo', 'no_password_reset' ) as $code ) {
			$this->assertSame( 'wp-login.php?checkemail=confirm', $answer( new WP_Error( $code, 'No.' ) ), $code );
		}

		foreach ( array( new WP_Error(), new WP_Error( 'empty_username', 'Empty.' ), new WP_Error( 'invalidkey', 'Old link.' ), new WP_Error( 'retrieve_password_email_failure', 'Not sent.' ) ) as $other ) {
			$this->assertNull( $answer( $other ), $other->get_error_code() );
		}

		$both = new WP_Error( 'invalid_email', 'No.' );
		$both->add( 'captcha', 'Try again.' );
		$this->assertNull( $answer( $both ), 'The error of another plugin is shown.' );

		// WordPress reads the address from the form, then from the address of the page.
		$unknown = new WP_Error( 'invalidcombo', 'No.' );
		$_GET    = array( 'redirect_to' => 'https://site.example/from-address/' );
		$this->assertSame( 'https://site.example/from-address/', $answer( $unknown ) );
		$_POST = array( 'redirect_to' => 'https://site.example/from-form/' );
		$this->assertSame( 'https://site.example/from-form/', $answer( $unknown ) );
		foreach ( array( '', '0', array( 'x' ) ) as $empty ) {
			$_POST = array( 'redirect_to' => $empty );
			$this->assertSame( 'wp-login.php?checkemail=confirm', $answer( $unknown ) );
		}
	}

	/**
	 * The login screen says that an email was sent only if the account exists, and keeps other messages.
	 *
	 * @return void
	 */
	public function test_confirmation(): void {
		$this->store_options( array( 'hide_usernames' => 1 ) );
		$GLOBALS['es_optimizer_test']['translations'] = array( 'If there is an account with this username or email address, it gets an email with a link to set a new password. If no email arrives, check the spelling and your spam folder.' => 'An <b>email</b>.' );

		$errors = new WP_Error( 'confirm', 'Check your email.', 'message' );
		$errors->add( 'other', 'Kept.' );
		$shown = es_optimizer_privacy_filter_confirmation( $errors );
		$this->assertSame( array( 'other', 'confirm' ), $shown->get_error_codes() );
		$this->assertSame( 'An &lt;b&gt;email&lt;/b&gt;.', $shown->get_error_message( 'confirm' ) );
		$this->assertSame( 'message', $shown->get_error_data( 'confirm' ), 'Shown as a message, not as an error.' );
		$this->assertSame( 'An <b>email</b>.', es_optimizer_privacy_filter_shop_confirmation( 'Sent.' ), 'WooCommerce escapes it.' );

		$registered = es_optimizer_privacy_filter_confirmation( new WP_Error( 'registered', 'Registration complete.', 'message' ) );
		$this->assertSame( 'Registration complete.', $registered->get_error_message() );
	}

	/**
	 * WooCommerce's form leads an unknown name to the page of a known one, unless another plugin has an error.
	 *
	 * @return void
	 */
	public function test_lost_password_in_the_shop(): void {
		$this->store_options( array( 'hide_usernames' => 1 ) );
		$answer = fn ( mixed $errors, mixed $user ): ?string => $this->redirect_address( static fn () => es_optimizer_privacy_answer_shop_lost_password( $errors, $user ) );

		$this->assertNull( $answer( new WP_Error(), false ), "WordPress's own form has an answer of its own." );
		$_POST = array( 'wc_reset_password' => 'true' );
		$this->assertSame( 'https://site.example/my-account/lost-password/?reset-link-sent=true', $answer( new WP_Error(), false ) );
		$this->assertNull( $answer( new WP_Error(), new WP_User( 'erin', 3 ) ) );
		$this->assertNull( $answer( new WP_Error( 'captcha', 'Try again.' ), false ) );
		$this->assertNull( $answer( null, false ) );
	}

	/**
	 * The page is on the Security tab for everybody who may change the settings, also on a network, and has the four settings.
	 *
	 * @return void
	 */
	public function test_the_page(): void {
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$GLOBALS['es_optimizer_test']['multisite']    = true;
		$_GET = array( 'tab' => 'privacy' );
		es_optimizer_init_settings();
		$page = $this->capture( 'es_optimizer_settings_page' );

		$this->assertStringContainsString( 'tab=privacy" class="nav-tab nav-tab-active" aria-current="page">Security</a>', $page );
		$this->assertStringContainsString( '<h2>Account Privacy</h2>', $page );
		$this->assertStringContainsString( '<p>Choose what visitors can learn about the accounts of this site, and which ways to log in from outside stay open.</p>', $page );
		$this->assertStringContainsString( '<input type="hidden" name="es_optimizer_options[tab]" value="privacy" />', $page );
		$this->assertSame( array( 'hide_usernames', 'disable_author_pages', 'disable_xmlrpc', 'disable_app_passwords' ), es_optimizer_get_tab_options( 'privacy' ) );

		$GLOBALS['es_optimizer_test']['translations'] = array( 'Account Privacy' => '<i>Privacy</i>' );
		$this->assertStringContainsString( '<h2>&lt;i&gt;Privacy&lt;/i&gt;</h2>', $this->capture( 'es_optimizer_render_privacy_page' ) );
	}
}
