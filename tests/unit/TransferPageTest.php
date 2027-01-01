<?php
/**
 * Tests for the Export & Import tab: requests, the question before saving, and the result notices.
 *
 * The browser test uploads a real file; PHP offers no way to do that here.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/transfer-page.php with the doubles from the bootstrap.
 */
final class TransferPageTest extends EsOptimizerTestCase {

	/**
	 * Address of the tab.
	 */
	private const ADDRESS = 'https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&tab=transfer';

	/**
	 * Give the capabilities of an administrator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users' );
	}

	/**
	 * Remove the request and the mail domains.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $_SERVER['REQUEST_METHOD'], $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ] );
		$_POST  = array();
		$_FILES = array();
		parent::tearDown();
	}

	/**
	 * Submit a form.
	 *
	 * @param mixed                $action Action.
	 * @param array<string, mixed> $fields Other fields.
	 * @return string|null Address of the redirect.
	 */
	private function submit( mixed $action, array $fields = array() ): ?string {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'es_optimizer_transfer_action' => $action ) + $fields;

		return es_optimizer_transfer_process_request();
	}

	/**
	 * Read settings as they come from a file.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed> Result of es_optimizer_transfer_read().
	 */
	private function read( array $settings ): array {
		return es_optimizer_transfer_read( (string) json_encode( array( 'plugin' => 'enginescript-site-optimizer', 'format' => 1, 'settings' => $settings ) ), es_optimizer_transfer_with_mail() );
	}

	/**
	 * The tab's forms post to this screen, and only a posted form is a request.
	 *
	 * @return void
	 */
	public function test_requests_are_told_apart(): void {
		es_optimizer_add_settings_page();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-settings_page_es-optimizer-settings', 'es_optimizer_transfer_handle_request' ) );

		$this->assertNull( es_optimizer_transfer_process_request() );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST                     = array( 'es_optimizer_transfer_action' => 'import' );
		$this->assertNull( es_optimizer_transfer_process_request() );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'es_optimizer_users_action' => 'scan' );
		$this->assertNull( es_optimizer_transfer_process_request() );
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['nonce_checked'] ?? array() );
	}

	/**
	 * A request needs the capability, and the nonce of this tab. Nothing is saved before both are checked.
	 *
	 * @return void
	 */
	public function test_a_request_needs_the_capability_and_the_nonce(): void {
		$file = es_optimizer_transfer_write( array( 'disable_emojis' => true ) );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'list_users' );
		try {
			$this->submit( 'import', array( 'es_settings' => $file ) );
			$this->fail( 'Saved without the capability.' );
		} catch ( Es_Optimizer_Test_Die $died ) {
			$this->assertSame( array( 'You do not have sufficient permissions to copy the settings.', 403 ), array( $died->getMessage(), $died->getCode() ) );
		}

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users' );
		$GLOBALS['es_optimizer_test']['nonce_ok']     = false;
		try {
			$this->submit( 'import', array( 'es_settings' => $file ) );
			$this->fail( 'Saved without the nonce.' );
		} catch ( Es_Optimizer_Test_Die ) {
			$this->assertSame( array( 'es_optimizer_transfer' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );
		}

		try {
			$this->capture( 'es_optimizer_transfer_render_tab' );
			$this->fail( 'Read a file without the nonce.' );
		} catch ( Es_Optimizer_Test_Die ) {
			$this->assertSame( 0, es_optimizer_get_options()['disable_emojis'] );
		}
	}

	/**
	 * An action that the tab does not have is refused.
	 *
	 * @return void
	 */
	public function test_unknown_actions(): void {
		foreach ( array( 'delete', '', array( 'import' ) ) as $action ) {
			try {
				$this->submit( $action );
				$this->fail( 'Accepted an unknown action.' );
			} catch ( Es_Optimizer_Test_Die $died ) {
				$this->assertSame( 400, $died->getCode() );
			}
		}
	}

	/**
	 * A file that did not arrive through an upload is not read, whatever its path says.
	 *
	 * @return void
	 */
	public function test_only_an_uploaded_file_is_read(): void {
		$path = (string) tempnam( sys_get_temp_dir(), 'es-settings' );
		file_put_contents( $path, es_optimizer_transfer_write( array( 'disable_emojis' => true ) ) );

		try {
			foreach ( array( array(), array( 'es_settings_file' => array( 'tmp_name' => $path ) ), array( 'es_settings_file' => array( 'tmp_name' => array( $path ) ) ), array( 'es_settings_file' => 'x' ) ) as $files ) {
				$_FILES = $files;
				$this->assertSame( self::ADDRESS . '&es_notice=no_file', $this->submit( 'check' ) );
			}
		} finally {
			// nosemgrep: php.lang.security.unlink-use.unlink-use
			unlink( $path );
		}
	}

	/**
	 * A usable file leads to the question, and another one to a notice.
	 *
	 * @return void
	 */
	public function test_what_follows_on_a_checked_file(): void {
		$this->assertNull( es_optimizer_transfer_problem_url( '' ) );
		$this->assertSame( self::ADDRESS . '&es_notice=newer', es_optimizer_transfer_problem_url( 'newer' ) );
	}

	/**
	 * The confirmed settings are checked again, saved, and counted.
	 *
	 * @return void
	 */
	public function test_saving_the_confirmed_settings(): void {
		$file = es_optimizer_transfer_write( array( 'disable_emojis' => true, 'remove_rsd_link' => false, 'preconnect_domains' => array( 'https://a.com', 'http://b.com' ), 'normal_mail_domains' => array( 'acme.com' ) ) );

		$this->assertSame( self::ADDRESS . '&es_changed=3', $this->submit( 'import', array( 'es_settings' => addslashes( $file ) ) ) );
		$this->assertSame( array( 1, 'https://a.com' ), array( es_optimizer_get_options()['disable_emojis'], es_optimizer_get_options()['preconnect_domains'] ) );
		$this->assertSame( array( 'acme.com' ), get_option( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ) );
		$this->assertSame( self::ADDRESS . '&es_changed=0', $this->submit( 'import', array( 'es_settings' => addslashes( $file ) ) ) );

		$this->assertSame( self::ADDRESS . '&es_notice=no_settings', $this->submit( 'import', array( 'es_settings' => 'damaged' ) ) );
		$this->assertSame( self::ADDRESS . '&es_notice=no_file', $this->submit( 'import', array( 'es_settings' => array( $file ) ) ) );
		$this->assertSame( self::ADDRESS . '&es_notice=no_file', $this->submit( 'import' ) );

		$GLOBALS['es_optimizer_test']['fail_update'] = array( 'es_optimizer_options' );
		$this->assertSame( self::ADDRESS . '&es_notice=import_failed', $this->submit( 'import', array( 'es_settings' => addslashes( es_optimizer_transfer_write( array( 'disable_xmlrpc' => true ) ) ) ) ) );
	}

	/**
	 * The mail domains are for single sites, and for people who may see the accounts.
	 *
	 * @return void
	 */
	public function test_who_may_copy_the_mail_domains(): void {
		$this->assertTrue( es_optimizer_transfer_with_mail() );

		$GLOBALS['es_optimizer_test']['multisite'] = true;
		$this->assertFalse( es_optimizer_transfer_with_mail() );

		$GLOBALS['es_optimizer_test']['multisite']    = false;
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$this->assertFalse( es_optimizer_transfer_with_mail() );
		$this->assertSame( self::ADDRESS . '&es_changed=1', $this->submit( 'import', array( 'es_settings' => addslashes( es_optimizer_transfer_write( array( 'disable_emojis' => true, 'normal_mail_domains' => array( 'acme.com' ) ) ) ) ) ) );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ) );
	}

	/**
	 * Addresses with a result, and the notice of each.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string, 2: string}> Arguments, type, and text.
	 */
	public static function results(): array {
		return array(
			'nothing had to change' => array( array( 'es_changed' => '0' ), 'success', '0 settings were changed.' ),
			'one changed'           => array( array( 'es_changed' => '1' ), 'success', '1 setting was changed.' ),
			'many changed'          => array( array( 'es_changed' => '1200' ), 'success', '1,200 settings were changed.' ),
			'no file'               => array( array( 'es_notice' => 'no_file' ), 'error', 'No file arrived. Choose the file and try again.' ),
			'too large'             => array( array( 'es_notice' => 'too_large' ), 'error', 'This file is too large for a settings file.' ),
			'newer'                 => array( array( 'es_notice' => 'newer' ), 'error', 'This file comes from a newer version of Site Optimizer. Update the plugin on this site first.' ),
			'failed'                => array( array( 'es_notice' => 'import_failed' ), 'error', 'The settings could not all be saved. Check the file again to see what is left to change.' ),
			'another file'          => array( array( 'es_notice' => 'no_settings', 'es_changed' => '3' ), 'error', 'This is not a settings file of Site Optimizer, or it is damaged.' ),
		);
	}

	/**
	 * The page says how the last action went.
	 *
	 * @param array<string, string> $args Arguments of the address.
	 * @param string                $type Type of the notice.
	 * @param string                $text Text.
	 * @return void
	 */
	#[DataProvider( 'results' )]
	public function test_result_notices( array $args, string $type, string $text ): void {
		$_GET = $args;

		$this->assertStringStartsWith( '<div class="notice notice-' . $type . '"><p>' . $text . '</p></div><h2>Export &amp; Import</h2>', $this->capture( 'es_optimizer_transfer_render_tab' ) );
	}

	/**
	 * The tab has one form that downloads, and one that takes a file. Opening it saves nothing.
	 *
	 * @return void
	 */
	public function test_the_forms(): void {
		$_GET   = array( 'tab' => 'transfer' );
		$before = $GLOBALS['es_optimizer_test_options'] ?? array();
		$page   = $this->capture( 'es_optimizer_settings_page' );
		$form   = '<form method="post" action="' . str_replace( '&', '&amp;', self::ADDRESS ) . '"';

		$this->assertStringContainsString( 'class="nav-tab nav-tab-active" aria-current="page">Export &amp; Import</a></nav><h2>Export &amp; Import</h2>', $page );
		$this->assertStringNotContainsString( 'class="notice', $page );
		$this->assertSame( 2, substr_count( $page, '<form' ) );
		$this->assertMatchesRegularExpression( '#' . preg_quote( $form, '#' ) . '>\s*<input type="hidden" name="_wpnonce" value="nonce-es_optimizer_transfer" />\s*<input type="hidden" name="es_optimizer_transfer_action" value="export" />#', $page );
		$this->assertMatchesRegularExpression( '#' . preg_quote( $form, '#' ) . ' enctype="multipart/form-data">\s*<input type="hidden" name="_wpnonce" value="nonce-es_optimizer_transfer" />\s*<input type="hidden" name="es_optimizer_transfer_action" value="check" />#', $page );
		$this->assertStringContainsString( '<input type="file" id="es-optimizer-settings-file" name="es_settings_file" accept=".json,application/json" required />', $page );
		$this->assertMatchesRegularExpression( '#</p>\s*<input type="submit"[^>]* value="Download the settings" />\s*</form>#', $page );
		$this->assertMatchesRegularExpression( '#</p>\s*<input type="submit"[^>]* value="Check the file" />\s*</form>#', $page );
		$this->assertSame( $before, $GLOBALS['es_optimizer_test_options'] ?? array() );
		$this->assertArrayNotHasKey( 'nonce_checked', $GLOBALS['es_optimizer_test'], 'A link to the tab carries no nonce, and needs none.' );

		// Another form of this screen that comes back here is not a file.
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'es_optimizer_transfer_action' => 'import' );
		$this->assertStringContainsString( 'type="file"', $this->capture( 'es_optimizer_transfer_render_tab' ) );

		$_POST = array( 'es_optimizer_transfer_action' => 'check' );
		$page  = $this->capture( 'es_optimizer_transfer_render_tab' );
		$this->assertStringNotContainsString( 'type="file"', $page );
		$this->assertStringContainsString( '>What would change</h2>', $page, 'The answer to a checked file.' );
	}

	/**
	 * The question lists each change with both values, and carries only checked settings.
	 *
	 * @return void
	 */
	public function test_the_question(): void {
		$this->store_options( array( 'disable_emojis' => 1, 'preconnect_domains' => "https://a.com\nhttps://b.com" ) );
		$read = $this->read( array( 'disable_emojis' => false, 'remove_rsd_link' => false, 'menu_patterns' => true, 'preconnect_domains' => array(), 'dns_prefetch_domains' => array( 'https://c.com', 'ftp://d.com' ), 'normal_mail_domains' => array( 'acme.com' ), 'more' => '"><script>' ) );
		$page = $this->capture( static fn () => es_optimizer_transfer_render_question( $read ) );

		$this->assertStringStartsWith( '<h2 id="es-optimizer-list-title">What would change</h2><p>5 settings would change. Nothing has been saved yet. ' . ( count( es_optimizer_transfer_settings( true ) ) - 6 ) . ' settings have no usable value in the file and stay as they are.</p><p>1 setting in the file is skipped, because this version of the plugin does not know it: more.</p><p>DNS Prefetch Domains: 1 entry is left out, because it is not allowed there or is listed twice.</p><table ', $page );
		$this->assert_cells_name_their_columns( $page );

		preg_match_all( '#<strong>([^<]*)</strong><button.*?<td class="column-value_now" data-colname="Now">([^<]*)</td><td class="column-value_new" data-colname="In the file">([^<]*)</td></tr>#', str_replace( "\n", '|', $page ), $rows, PREG_SET_ORDER );
		$this->assertSame(
			array(
				array( 'Disable WordPress Emojis', 'On', 'Off' ),
				array( 'Menu Shortcuts: ' . es_optimizer_get_field_title( 'menu_patterns' ), 'Off', 'On' ),
				array( 'Preconnect Domains', 'https://a.com|https://b.com', 'Empty list' ),
				array( 'DNS Prefetch Domains', 'Empty list', 'https://c.com' ),
				array( 'Mail domains that count as normal', 'Empty list', 'acme.com' ),
			),
			array_map( static fn ( array $row ): array => array_slice( $row, 1 ), $rows )
		);

		$this->assertStringContainsString( '</tbody></table><form method="post" action="' . str_replace( '&', '&amp;', self::ADDRESS ) . '"><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_transfer" /><input type="hidden" name="es_optimizer_transfer_action" value="import" /><input type="hidden" name="es_settings" value="', $page );
		$this->assertSame( 1, preg_match( '/name="es_settings" value="([^"]*)"/', $page, $carried ) );
		$this->assertSame( array( 'problem' => '', 'settings' => $read['settings'], 'skipped' => array(), 'dropped' => array() ), es_optimizer_transfer_read( html_entity_decode( $carried[1] ), true ) );
		$this->assertMatchesRegularExpression( '#<p><input type="submit"[^>]* value="Save these settings" /></p></form>#', $page );
		$this->assertStringEndsWith( '</p></form><p><a href="' . str_replace( '&', '&amp;', self::ADDRESS ) . '">Go back without saving</a></p>', $page );
		$this->assertStringNotContainsString( '<script', $page );
	}

	/**
	 * When a file has nothing new, there is nothing to confirm.
	 *
	 * @return void
	 */
	public function test_nothing_would_change(): void {
		$page = $this->capture( fn () => es_optimizer_transfer_render_question( $this->read( es_optimizer_transfer_settings( true ) ) ) );

		$this->assertSame( '<h2 id="es-optimizer-list-title">What would change</h2><p>Nothing would change: this site already has the settings of this file.</p><p><a href="' . str_replace( '&', '&amp;', self::ADDRESS ) . '">Go back without saving</a></p>', $page );
	}

	/**
	 * The counts read well for one and for many.
	 *
	 * @return void
	 */
	public function test_counts(): void {
		$this->assertSame( '1 setting would change. Nothing has been saved yet.', es_optimizer_transfer_describe( 1, 0 ) );
		$this->assertSame( 'Nothing would change: this site already has the settings of this file. 1 setting has no usable value in the file and stays as it is.', es_optimizer_transfer_describe( 0, 1 ) );
	}

	/**
	 * What is skipped is named with its reason, at most twenty names of each kind.
	 *
	 * @return void
	 */
	public function test_what_is_skipped(): void {
		$names = array_map( static fn ( int $number ): string => 'n' . $number, range( 1, 21 ) );
		$read  = array( 'problem' => '', 'settings' => array(), 'skipped' => array( 'elsewhere' => array( 'normal_mail_domains' ), 'invalid' => array( 'a', 'b' ), 'unknown' => $names ), 'dropped' => array( 'normal_mail_domains' => 2 ) );

		$this->assertSame(
			array(
				'1 setting in the file is skipped, because this site does not have it, or you may not change it: normal_mail_domains.',
				'2 settings in the file are skipped, because their values cannot be used: a, b.',
				'21 settings in the file are skipped, because this version of the plugin does not know them: ' . implode( ', ', array_slice( $names, 0, 20 ) ) . ', ….',
				'Mail domains that count as normal: 2 entries are left out, because they are not allowed there or are listed twice.',
			),
			es_optimizer_transfer_describe_rest( $read )
		);

		$read['skipped'] = array( 'unknown' => array_slice( $names, 0, 20 ) );
		$this->assertStringEndsWith( ', n20.', es_optimizer_transfer_describe_rest( $read )[0] );
	}

	/**
	 * A hostile translation prints as text.
	 *
	 * @return void
	 */
	public function test_texts_are_escaped(): void {
		$payload                                      = '<img src=x onerror=alert(1)>';
		$texts                                        = array_merge( array_values( es_optimizer_transfer_get_help() ), array_values( es_optimizer_transfer_columns() ), array( 'Export & Import', 'Download the settings', 'The file is plain text in the JSON format, so you can read it before you use it.', 'Use the settings from a file', 'File that was downloaded here or on another site:', 'The next page shows what would change, and asks before it saves.', 'Check the file', 'What would change', 'Disable WordPress Emojis', 'On', 'Off', 'Save these settings', 'Go back without saving' ) );
		$GLOBALS['es_optimizer_test']['translations'] = array_fill_keys( $texts, $payload );

		$page = $this->capture( 'es_optimizer_transfer_render_tab' ) . $this->capture( fn () => es_optimizer_transfer_render_question( $this->read( array( 'disable_emojis' => true ) ) ) );
		$this->assertStringNotContainsString( '<img', $page );
		$this->assertStringNotContainsString( 'Download the settings', $page );
		$this->assertStringNotContainsString( 'Go back without saving', $page );
	}
}
