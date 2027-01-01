<?php
/**
 * Tests for the WP-CLI commands that copy the settings.
 *
 * The browser test runs them on a real site.
 *
 * @package EngineScript_Site_Optimizer
 */

require_once dirname( __DIR__ ) . '/doubles-wp-cli.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-es-optimizer-settings-command.php';

/**
 * Exercises includes/class-es-optimizer-settings-command.php with the WP-CLI double.
 */
final class SettingsCommandTest extends EsOptimizerTestCase {

	/**
	 * File of the test.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * Forget the recorded output, and make a file.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		WP_CLI::reset();
		$this->path = (string) tempnam( sys_get_temp_dir(), 'es-settings' );
	}

	/**
	 * Remove the file and the mail domains.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		// nosemgrep: php.lang.security.unlink-use.unlink-use
		unlink( $this->path );
		unset( $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ] );
		parent::tearDown();
	}

	/**
	 * Import a file with the given text, and return the message the command stopped with, or null when it finished.
	 *
	 * @param string                $text       Text of the file.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return string|null Error message, or null.
	 */
	private function import( string $text, array $assoc_args = array() ): ?string {
		file_put_contents( $this->path, $text );
		WP_CLI::reset();

		try {
			( new ES_Optimizer_Settings_Command() )->import( array( $this->path ), $assoc_args );
		} catch ( Es_Optimizer_Test_Cli_Error $error ) {
			return $error->getMessage();
		}

		return null;
	}

	/**
	 * The export prints a file that the import can read. Only a single site has the mail domains.
	 *
	 * @return void
	 */
	public function test_export(): void {
		$this->assertSame( 'ES_Optimizer_Settings_Command', WP_CLI::$commands['site-optimizer settings'] ?? null );
		$this->store_options( array( 'disable_emojis' => 1 ) );

		( new ES_Optimizer_Settings_Command() )->export();
		$this->assertSame( array( array( 'log', rtrim( es_optimizer_transfer_write( es_optimizer_transfer_settings( true ) ) ) ) ), WP_CLI::$output );
		$this->assertNull( $this->import( WP_CLI::$output[0][1] ) );
		$this->assertSame( array( array( 'success', 'Nothing to change: this site already has these settings.' ) ), WP_CLI::$output );
		$this->assertSame( array(), WP_CLI::$formatted );

		WP_CLI::reset();
		$GLOBALS['es_optimizer_test']['multisite'] = true;
		( new ES_Optimizer_Settings_Command() )->export();
		$this->assertStringNotContainsString( 'normal_mail_domains', WP_CLI::$output[0][1] );
	}

	/**
	 * The import shows both values, asks, and saves. A dry run stops before the question.
	 *
	 * @return void
	 */
	public function test_import(): void {
		$this->store_options( array( 'disable_xmlrpc' => 1 ) );
		$file = es_optimizer_transfer_write( array( 'disable_xmlrpc' => false, 'disable_emojis' => true, 'preconnect_domains' => array( 'https://a.com', 'https://b.com' ), 'remove_rsd_link' => false ) );
		$rows = array(
			'table',
			array(
				array( 'setting' => 'disable_emojis', 'now' => 'off', 'new' => 'on' ),
				array( 'setting' => 'disable_xmlrpc', 'now' => 'on', 'new' => 'off' ),
				array( 'setting' => 'preconnect_domains', 'now' => '', 'new' => 'https://a.com https://b.com' ),
			),
			array( 'setting', 'now', 'new' ),
		);

		$this->assertNull( $this->import( $file, array( 'dry-run' => '1' ) ) );
		$this->assertSame( array( $rows ), WP_CLI::$formatted );
		$this->assertSame( array( array( 'success', '3 would change. Nothing was saved.' ) ), WP_CLI::$output );
		$this->assertSame( 0, es_optimizer_get_options()['disable_emojis'] );

		$this->assertSame( 'Save these settings?', $this->import( $file ), 'The answer was no.' );
		$this->assertSame( 0, es_optimizer_get_options()['disable_emojis'] );

		$this->assertNull( $this->import( $file, array( 'yes' => '1' ) ) );
		$this->assertSame( array( $rows ), WP_CLI::$formatted );
		$this->assertSame( array( array( 'success', '3 changed.' ) ), WP_CLI::$output );
		$this->assertSame( array( 1, 0, "https://a.com\nhttps://b.com" ), array( es_optimizer_get_options()['disable_emojis'], es_optimizer_get_options()['disable_xmlrpc'], es_optimizer_get_options()['preconnect_domains'] ) );
	}

	/**
	 * What is skipped or left out is named, and the rest is still saved.
	 *
	 * @return void
	 */
	public function test_import_names_what_it_skips(): void {
		$file = es_optimizer_transfer_write( array( 'disable_emojis' => true, 'x' => true, 'y' => true, 'remove_rsd_link' => array(), 'normal_mail_domains' => array( 'acme.com', 'bad' ) ) );

		$this->assertNull( $this->import( $file, array( 'yes' => '1' ) ) );
		$this->assertSame(
			array(
				array( 'warning', '2 skipped, not known to this version of the plugin: x, y' ),
				array( 'warning', '1 skipped, the value cannot be used: remove_rsd_link' ),
				array( 'warning', 'normal_mail_domains: 1 entries left out, not allowed there or listed twice' ),
				array( 'success', '2 changed.' ),
			),
			WP_CLI::$output
		);
		$this->assertSame( array( 'acme.com' ), get_option( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ) );

		$GLOBALS['es_optimizer_test']['multisite'] = true;
		$this->assertNull( $this->import( $file, array( 'yes' => '1' ) ) );
		$this->assertContains( array( 'warning', '1 skipped, not a setting of this site: normal_mail_domains' ), WP_CLI::$output );
	}

	/**
	 * A file that cannot be used stops the command, and so does a failed save.
	 *
	 * @return void
	 */
	public function test_import_errors(): void {
		$this->assertSame( 'The file is empty or cannot be read.', $this->import( '' ) );
		$this->assertSame( 'This is not a settings file of Site Optimizer, or it is damaged.', $this->import( 'x' ) );
		$this->assertSame( 'The file comes from a newer version of Site Optimizer. Update the plugin on this site first.', $this->import( '{"plugin":"enginescript-site-optimizer","format":2}' ) );
		$this->assertSame( 'The file is too large for a settings file.', $this->import( str_repeat( ' ', ES_SITE_OPTIMIZER_TRANSFER_MAX_BYTES + 5 ) ) );

		foreach ( array( array( $this->path . '-missing' ), array( sys_get_temp_dir() ), array() ) as $args ) {
			try {
				( new ES_Optimizer_Settings_Command() )->import( $args, array() );
				$this->fail( 'Read a file that is not there.' );
			} catch ( Es_Optimizer_Test_Cli_Error $error ) {
				$this->assertSame( 'The file is empty or cannot be read.', $error->getMessage() );
			}
		}

		$GLOBALS['es_optimizer_test']['fail_update'] = array( 'es_optimizer_options' );
		$this->assertSame( 'The settings could not all be saved. Run the command again to see what is left to change.', $this->import( es_optimizer_transfer_write( array( 'disable_emojis' => true ) ), array( 'yes' => '1' ) ) );
	}
}
