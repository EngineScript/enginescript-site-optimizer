<?php
/**
 * Tests for copying the settings: what the file holds, how one is read, and what is saved.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/transfer.php with the options of the bootstrap.
 */
final class TransferTest extends EsOptimizerTestCase {

	/**
	 * Remove the mail domains.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ] );
		parent::tearDown();
	}

	/**
	 * Write the text of a file.
	 *
	 * @param mixed                $settings Settings.
	 * @param array<string, mixed> $others   Other parts of the file.
	 * @return string JSON.
	 */
	private function file( mixed $settings, array $others = array() ): string {
		return (string) json_encode( array_merge( array( 'plugin' => 'enginescript-site-optimizer', 'format' => 1, 'settings' => $settings ), $others ) );
	}

	/**
	 * The file holds every setting, with its value on this site, and nothing else that the plugin stores.
	 *
	 * @return void
	 */
	public function test_the_file_holds_every_setting(): void {
		$this->store_options( array( 'disable_emojis' => 1, 'menu_wc_logs' => 1, 'preconnect_domains' => "https://fonts.example.com\nhttp://not-allowed.com\nhttps://cdn.example.com", 'unknown' => 'x' ) );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ] = array( 5 => 'acme.com', 6 => 42 );

		$settings = es_optimizer_transfer_settings( true );
		$this->assertEqualsCanonicalizing( array_merge( array_keys( es_optimizer_get_default_options() ), array( 'normal_mail_domains' ) ), array_keys( $settings ) );
		$this->assertSame( array( 'disable_emojis', 'menu_wc_logs' ), array_keys( $settings, true, true ) );
		$this->assertCount( count( es_optimizer_get_boolean_option_keys() ) - 2, array_keys( $settings, false, true ) );
		$this->assertSame( array( 'https://fonts.example.com', 'https://cdn.example.com' ), $settings['preconnect_domains'], 'A stored domain that is not allowed adds no hint, and is not copied.' );
		$this->assertSame( array(), $settings['dns_prefetch_domains'] );
		$this->assertSame( array( 'acme.com' ), $settings['normal_mail_domains'] );
		$this->assertArrayNotHasKey( 'normal_mail_domains', es_optimizer_transfer_settings( false ) );
	}

	/**
	 * The file is readable JSON that names the plugin and its format, and can be read again without a loss.
	 *
	 * @return void
	 */
	public function test_a_file_can_be_read_again(): void {
		$this->store_options( array( 'disable_xmlrpc' => 1, 'dns_prefetch_domains' => 'https://cdn.example.com:8443' ) );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ] = array( 'acme.com', 'client.com' );

		$settings = es_optimizer_transfer_settings( true );
		$text     = es_optimizer_transfer_write( $settings );
		$this->assertStringStartsWith( "{\n    \"plugin\": \"enginescript-site-optimizer\",\n    \"format\": 1,\n    \"version\": \"" . ES_SITE_OPTIMIZER_VERSION . "\",\n    \"settings\": {\n        \"disable_emojis\": false,\n", $text );
		$this->assertStringContainsString( "\"https://cdn.example.com:8443\"\n", $text );
		$this->assertStringEndsWith( "}\n", $text );
		$this->assertSame( array( 'problem' => '', 'settings' => $settings, 'skipped' => array(), 'dropped' => array() ), es_optimizer_transfer_read( $text, true ) );
		$this->assertSame( $settings, es_optimizer_transfer_read( "\xEF\xBB\xBF" . $text, true )['settings'], 'With the mark that some editors put first.' );
	}

	/**
	 * Texts that are not a settings file.
	 *
	 * @return array<string, array{0: string, 1: string}> Text and problem.
	 */
	public static function bad_files(): array {
		$file = static fn ( array $parts ): string => (string) json_encode( $parts + array( 'plugin' => 'enginescript-site-optimizer', 'format' => 1, 'settings' => array() ) );

		return array(
			'no file'               => array( '', 'no_file' ),
			'only the editor mark'  => array( "\xEF\xBB\xBF", 'no_file' ),
			'not JSON'              => array( 'disable_emojis = 1', 'no_settings' ),
			'a text'                => array( '"enginescript-site-optimizer"', 'no_settings' ),
			'an empty list'         => array( '[]', 'no_settings' ),
			'of another plugin'     => array( $file( array( 'plugin' => 'another-plugin' ) ), 'no_settings' ),
			'without a format'      => array( $file( array( 'format' => null ) ), 'no_settings' ),
			'format as text'        => array( $file( array( 'format' => '1' ) ), 'no_settings' ),
			'without settings'      => array( $file( array( 'settings' => 'x' ) ), 'no_settings' ),
			'of a later version'    => array( $file( array( 'format' => 2 ) ), 'newer' ),
			'nested too deeply'     => array( $file( array( 'settings' => array( 'a' => array( array( array( array( array( array( 1 ) ) ) ) ) ) ) ) ), 'no_settings' ),
			'one byte too large'    => array( str_pad( $file( array() ), ES_SITE_OPTIMIZER_TRANSFER_MAX_BYTES + 1 ), 'too_large' ),
			'as large as it may be' => array( str_pad( $file( array() ), ES_SITE_OPTIMIZER_TRANSFER_MAX_BYTES ), '' ),
			'no setting at all'     => array( $file( array() ), '' ),
		);
	}

	/**
	 * A text that is not a settings file is refused, with the reason.
	 *
	 * @param string $text    Text.
	 * @param string $problem Expected problem.
	 * @return void
	 */
	#[DataProvider( 'bad_files' )]
	public function test_bad_files( string $text, string $problem ): void {
		$this->assertSame( array( 'problem' => $problem, 'settings' => array(), 'skipped' => array(), 'dropped' => array() ), es_optimizer_transfer_read( $text, true ) );
	}

	/**
	 * Only true and false count for a checkbox, and only a list of texts for a list. The rest is named and skipped.
	 *
	 * @return void
	 */
	public function test_each_value_is_checked(): void {
		$read = es_optimizer_transfer_read(
			$this->file(
				array(
					'disable_emojis'       => true,
					'remove_rsd_link'      => false,
					'remove_shortlink'     => 1,
					'remove_feed_links'    => 'true',
					'heartbeat_control'    => array( 'https://a.com' ),
					'preconnect_domains'   => true,
					'dns_prefetch_domains' => array( 'https://a.com', 7 ),
					'normal_mail_domains'  => null,
					'tab'                  => 'frontend',
					'siteurl'              => array( 'https://evil.example' ),
					'<img src=x> Name'     => true,
					'???'                  => true,
					str_repeat( 'n', 70 )  => true,
				)
			),
			true
		);

		$this->assertSame( '', $read['problem'] );
		$this->assertSame( array( 'disable_emojis' => true, 'remove_rsd_link' => false ), $read['settings'] );
		$this->assertSame(
			array(
				'invalid' => array( 'remove_shortlink', 'remove_feed_links', 'heartbeat_control', 'preconnect_domains', 'dns_prefetch_domains', 'normal_mail_domains' ),
				'unknown' => array( 'tab', 'siteurl', 'imgsrcxname', '?', str_repeat( 'n', 60 ) ),
			),
			$read['skipped']
		);
		$this->assertSame( array( 'unknown' => array( '0', '1' ) ), es_optimizer_transfer_read( $this->file( array( true, false ) ), true )['skipped'], 'A list instead of names.' );
	}

	/**
	 * Domains pass the checks of their list: the ones that are not allowed or stand twice are left out and counted.
	 *
	 * @return void
	 */
	public function test_domains_are_checked(): void {
		$read = es_optimizer_transfer_read(
			$this->file(
				array(
					'preconnect_domains'   => array( 'https://A.com/', 'https://a.com', 'https://b.com:8443', "https://c.com\nhttps://d.com", 'https://user:secret@e.com', 'https://f.com', '' ),
					'dns_prefetch_domains' => array( 'https://b.com:8443' ),
					'normal_mail_domains'  => array( '@Acme.com', 'not a domain', 'client.com' ),
				)
			),
			true
		);

		$this->assertSame( array( 'preconnect_domains' => array( 'https://a.com', 'https://f.com' ), 'dns_prefetch_domains' => array( 'https://b.com:8443' ), 'normal_mail_domains' => array( 'acme.com', 'client.com' ) ), $read['settings'] );
		$this->assertSame( array( 'preconnect_domains' => 5, 'normal_mail_domains' => 1 ), $read['dropped'] );
		$this->assertSame( array(), $read['skipped'] );
	}

	/**
	 * A list over the limits of the settings form is refused as a whole.
	 *
	 * @return void
	 */
	public function test_a_list_over_the_limit(): void {
		$list = static fn ( int $count ): array => array_map( static fn ( int $number ): string => "https://a{$number}.com", range( 1, $count ) );

		$read = es_optimizer_transfer_read( $this->file( array( 'preconnect_domains' => $list( ES_SITE_OPTIMIZER_MAX_DOMAIN_LINES + 1 ), 'dns_prefetch_domains' => $list( ES_SITE_OPTIMIZER_MAX_DOMAIN_LINES ) ) ), true );
		$this->assertSame( array( 'invalid' => array( 'preconnect_domains' ) ), $read['skipped'] );
		$this->assertCount( ES_SITE_OPTIMIZER_MAX_DOMAIN_LINES, $read['settings']['dns_prefetch_domains'] );
	}

	/**
	 * The mail domains belong to single sites; elsewhere they are named and skipped, whatever their value.
	 *
	 * @return void
	 */
	public function test_mail_domains_on_a_network(): void {
		foreach ( array( array( 'acme.com' ), true ) as $value ) {
			$read = es_optimizer_transfer_read( $this->file( array( 'normal_mail_domains' => $value ) ), false );
			$this->assertSame( array(), $read['settings'] );
			$this->assertSame( array( 'elsewhere' => array( 'normal_mail_domains' ) ), $read['skipped'] );
		}
	}

	/**
	 * Only the settings with another value change, and the ones that the file does not have keep theirs.
	 *
	 * @return void
	 */
	public function test_saving(): void {
		$this->store_options( array( 'disable_emojis' => 1, 'disable_xmlrpc' => 1, 'preconnect_domains' => 'https://old.com' ) );

		$settings = array( 'normal_mail_domains' => array( 'acme.com' ), 'preconnect_domains' => array( 'https://a.com', 'https://b.com' ), 'disable_emojis' => false, 'remove_rsd_link' => true, 'remove_shortlink' => false );
		$this->assertSame(
			array(
				'disable_emojis'      => array( 'now' => true, 'new' => false ),
				'remove_rsd_link'     => array( 'now' => false, 'new' => true ),
				'preconnect_domains'  => array( 'now' => array( 'https://old.com' ), 'new' => array( 'https://a.com', 'https://b.com' ) ),
				'normal_mail_domains' => array( 'now' => array(), 'new' => array( 'acme.com' ) ),
			),
			es_optimizer_transfer_changes( $settings, true )
		);

		$this->assertTrue( es_optimizer_transfer_save( $settings, true ) );
		$this->assertSame( array_merge( es_optimizer_get_default_options(), array( 'disable_xmlrpc' => 1, 'preconnect_domains' => "https://a.com\nhttps://b.com", 'remove_rsd_link' => 1 ) ), $GLOBALS['es_optimizer_test_options']['es_optimizer_options'] );
		$this->assertSame( array( 'acme.com' ), $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ] );
		$this->assertFalse( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ], 'As the Users tab saves it.' );
		$this->assertSame( array(), es_optimizer_transfer_changes( $settings, true ) );
	}

	/**
	 * What does not change is not written, and a write that fails is noticed.
	 *
	 * @return void
	 */
	public function test_saving_writes_only_what_changes(): void {
		$this->store_options( array() );
		$GLOBALS['es_optimizer_test']['option_autoload'] = array();

		$this->assertTrue( es_optimizer_transfer_save( array( 'disable_emojis' => false, 'preconnect_domains' => array() ), true ) );
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['option_autoload'] );

		$this->assertTrue( es_optimizer_transfer_save( array( 'normal_mail_domains' => array( 'acme.com' ) ), true ) );
		$this->assertSame( array( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ), array_keys( $GLOBALS['es_optimizer_test']['option_autoload'] ) );

		$GLOBALS['es_optimizer_test']['fail_update'] = array( 'es_optimizer_options' );
		$this->assertFalse( es_optimizer_transfer_save( array( 'disable_emojis' => true ), true ) );
		$GLOBALS['es_optimizer_test']['fail_update'] = array( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION );
		$this->assertFalse( es_optimizer_transfer_save( array( 'normal_mail_domains' => array() ), true ) );
	}
}
