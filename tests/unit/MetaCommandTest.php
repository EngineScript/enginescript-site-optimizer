<?php
/**
 * Tests for the WP-CLI commands that list and lift post meta blocks.
 *
 * Running the command on a real site, including with every plugin skipped, is
 * covered by the EngineScript server suite.
 *
 * @package EngineScript_Site_Optimizer
 */

require_once dirname( __DIR__ ) . '/doubles-wp-cli.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-es-optimizer-meta-command.php';

/**
 * Exercises includes/class-es-optimizer-meta-command.php with the WP-CLI double.
 */
final class MetaCommandTest extends EsOptimizerTestCase {

	/**
	 * Forget the recorded output and the block list before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		WP_CLI::reset();
		unset( $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] );
		$GLOBALS['es_optimizer_test']['alloptions_from'] = array( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION );
	}

	/**
	 * Forget the block list after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] );
		parent::tearDown();
	}

	/**
	 * Store a block list.
	 *
	 * @param array<string, array<int, string>> $blocked Blocked keys by post type.
	 * @return void
	 */
	private function block( array $blocked ): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = $blocked;
	}

	/**
	 * Run a command method and return the message it stopped with, or null when it finished.
	 *
	 * @param string                $method     Method name.
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return string|null Error message, or null.
	 */
	private function run_command( string $method, array $args = array(), array $assoc_args = array() ): ?string {
		try {
			( new ES_Optimizer_Meta_Command() )->$method( $args, $assoc_args );
		} catch ( Es_Optimizer_Test_Cli_Error $error ) {
			return $error->getMessage();
		}

		return null;
	}

	/**
	 * Loading the file registers the command group.
	 *
	 * @return void
	 */
	public function test_command_is_registered(): void {
		$this->assertSame( 'ES_Optimizer_Meta_Command', WP_CLI::$commands['site-optimizer meta'] ?? null );
	}

	/**
	 * The list shows each blocked key with its post type, as a table by default.
	 *
	 * @return void
	 */
	public function test_list_shows_the_blocked_keys(): void {
		$this->assertNull( $this->run_command( 'list_blocked' ) );
		$this->assertSame( array( 'table', array(), array( 'post_type', 'meta_key' ) ), WP_CLI::$formatted[0] );

		$this->block( array( 'product' => array( 'old_key', '_old_key' ), 'page' => array( 'x' ) ) );
		$this->assertNull( $this->run_command( 'list_blocked', array(), array( 'format' => 'json' ) ) );
		$this->assertSame(
			array(
				array( 'post_type' => 'product', 'meta_key' => 'old_key' ),
				array( 'post_type' => 'product', 'meta_key' => '_old_key' ),
				array( 'post_type' => 'page', 'meta_key' => 'x' ),
			),
			WP_CLI::$formatted[1][1]
		);
		$this->assertSame( 'json', WP_CLI::$formatted[1][0] );
	}

	/**
	 * --all lifts every block; --post-type limits it to one type.
	 *
	 * @return void
	 */
	public function test_unblock_all(): void {
		$this->block( array( 'product' => array( 'a', 'b' ), 'page' => array( 'c' ) ) );

		$this->assertNull( $this->run_command( 'unblock', array(), array( 'all' => '1', 'post-type' => 'page' ) ) );
		$this->assertSame( array( array( 'success', '1 unblocked.' ) ), WP_CLI::$output );
		$this->assertSame( array( 'product' => array( 'a', 'b' ) ), get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) );

		WP_CLI::reset();
		$this->assertNull( $this->run_command( 'unblock', array(), array( 'all' => '1' ) ) );
		$this->assertSame( array( array( 'success', '2 unblocked.' ) ), WP_CLI::$output );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) );
	}

	/**
	 * Named keys are lifted on every post type unless one is given, with a warning for each skip.
	 *
	 * @return void
	 */
	public function test_unblock_named_keys(): void {
		$this->block( array( 'product' => array( 'a', 'b' ), 'page' => array( 'a' ) ) );

		$this->assertNull( $this->run_command( 'unblock', array( 'a', 'zz', '' ) ) );
		$this->assertSame(
			array(
				array( 'warning', '1 skipped: not a valid meta key' ),
				array( 'warning', '1 skipped: not blocked' ),
				array( 'success', '2 unblocked.' ),
			),
			WP_CLI::$output
		);
		$this->assertSame( array( 'product' => array( 'b' ) ), get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) );
	}

	/**
	 * Without keys or --all the command stops; a failed save is an error.
	 *
	 * @return void
	 */
	public function test_unblock_errors(): void {
		$this->assertSame( 'Name the keys to unblock, or use --all.', $this->run_command( 'unblock' ) );

		WP_CLI::reset();
		$this->block( array( 'product' => array( 'a', 'b' ) ) );
		$GLOBALS['es_optimizer_test']['fail_update'] = array( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION );
		$this->assertSame( 'The list of blocked keys could not be saved; nothing was unblocked.', $this->run_command( 'unblock', array( 'a' ) ) );
		$this->assertSame( array( 'warning', '1 skipped: the list of blocked keys could not be saved' ), WP_CLI::$output[0] );
	}
}
