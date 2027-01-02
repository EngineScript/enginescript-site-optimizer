<?php
/**
 * Tests for the Overview: what it says about each tool, and how it groups the findings.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/overview.php with kept results and the doubles from the bootstrap.
 */
final class OverviewTest extends EsOptimizerTestCase {

	/**
	 * Time of the kept results, and how the page writes it.
	 */
	private const TIME = 1700000000;

	/**
	 * Give the capabilities and a database whose autoloaded options are small.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users', 'view_site_health_checks' );
		$GLOBALS['es_optimizer_test']['post_types']   = array( 'post' => 'Posts', 'page' => 'Pages', 'product' => 'Products' );
		$GLOBALS['es_optimizer_test']['uploads']      = sys_get_temp_dir();
		$GLOBALS['wpdb']                              = new wpdb();
		$GLOBALS['wpdb']->row                         = array( 'option_count' => '300', 'option_bytes' => '421888' );
	}

	/**
	 * Remove the results and the database double.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ], $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ] );
		parent::tearDown();
	}

	/**
	 * Build a scan with the given files.
	 *
	 * @param array<int, array{0: string, 1: string}> $files  Group and reason of each file.
	 * @param array<string, mixed>                    $others Other parts of the scan.
	 * @return array<string, mixed> Scan.
	 */
	private function scan( array $files, array $others = array() ): array {
		$scan = array_merge( es_optimizer_uploads_new_scan(), array( 'time' => self::TIME, 'pending' => array() ), $others );

		foreach ( $files as $number => [ $group, $reason ] ) {
			$path = 'wp-admin/' . $number . '.php';

			$scan['found'][ es_optimizer_uploads_id( $path ) ] = array( 'path' => $path, 'group' => $group, 'reason' => $reason, 'offset' => 0, 'size' => 10, 'modified' => self::TIME, 'changed' => self::TIME );
			$scan['counts'][ $group ]                          = 1 + ( $scan['counts'][ $group ] ?? 0 );
		}

		return $scan;
	}

	/**
	 * Read the findings of a tool as "state: text", and check that each has the time of the kept result.
	 *
	 * @param array<int, array{state: string, text: string, time: int}> $findings Findings.
	 * @param int                                                       $time     Time that each must have.
	 * @return array<int, string> Lines.
	 */
	private function lines( array $findings, int $time = self::TIME ): array {
		$this->assertSame( array_fill( 0, count( $findings ), $time ), array_column( $findings, 'time' ) );

		return array_map( static fn ( array $finding ): string => $finding['state'] . ': ' . $finding['text'], $findings );
	}

	/**
	 * Scans of the uploads folder, and what the Overview says about them.
	 *
	 * @return array<string, array{0: array<int, array{0: string, 1: string}>, 1: array<string, mixed>, 2: array<int, string>}> Files, other parts of the scan, and lines.
	 */
	public static function uploads_scans(): array {
		return array(
			'nothing found'               => array( array(), array(), array( 'good: No suspicious file was found in the uploads folder.' ) ),
			'one file unread'             => array( array(), array( 'unread' => 1 ), array( 'good: No suspicious file was found in the uploads folder. 1 file or folder could not be read.' ) ),
			'many files unread'           => array( array(), array( 'unread' => 1284 ), array( 'good: No suspicious file was found in the uploads folder. 1,284 files or folders could not be read.' ) ),
			'one file with code'          => array( array( array( 'server', 'server_code' ) ), array(), array( 'critical: 1 file in the uploads folder needs a look: Can run on the server (1).' ) ),
			'a disguised file'            => array( array( array( 'hidden', 'code' ) ), array(), array( 'critical: 1 file in the uploads folder needs a look: Disguised (1).' ) ),
			'files of a lower risk'       => array( array( array( 'private', 'private' ), array( 'visitors', 'page' ), array( 'private', 'private' ) ), array( 'unread' => 1 ), array( 'recommended: 3 files in the uploads folder need a look: Risky for visitors (1), Should not be public (2).' ) ),
			'not finished, nothing found' => array( array(), array( 'pending' => array( array( '', 'b' ) ) ), array( 'unchecked: The scan of the uploads folder is not finished.' ) ),
			'not finished, a file found'  => array( array( array( 'rules', 'rules' ) ), array( 'pending' => array( array( '', 'b' ) ) ), array( 'recommended: 1 file in the uploads folder needs a look: Changes server rules (1).', 'unchecked: The scan of the uploads folder is not finished.' ) ),
		);
	}

	/**
	 * The result of the uploads scan is summed up. Code that can run, and disguised files, are the serious ones.
	 *
	 * @param array<int, array{0: string, 1: string}> $files  Group and reason of each file.
	 * @param array<string, mixed>                    $others Other parts of the scan.
	 * @param array<int, string>                      $lines  Expected lines.
	 * @return void
	 */
	#[DataProvider( 'uploads_scans' )]
	public function test_uploads_scan( array $files, array $others, array $lines ): void {
		es_optimizer_uploads_save_scan( $this->scan( $files, $others ) );

		$this->assertSame( $lines, $this->lines( es_optimizer_overview_find_uploads() ) );
	}

	/**
	 * Without a scan, the page says so, or why there can be none.
	 *
	 * @return void
	 */
	public function test_uploads_without_a_scan(): void {
		$this->assertSame( array( 'unchecked: The uploads folder was not scanned in the last day.' ), $this->lines( es_optimizer_overview_find_uploads(), 0 ) );

		$GLOBALS['es_optimizer_test']['uploads'] = sys_get_temp_dir() . '/es-optimizer-not-there';
		$this->assertSame( array( 'unchecked: The uploads folder does not exist or cannot be read.' ), $this->lines( es_optimizer_overview_find_uploads(), 0 ) );
	}

	/**
	 * The result of the check of the WordPress files is summed up, as serious as Site Health shows it.
	 *
	 * @return void
	 */
	public function test_wordpress_files(): void {
		$lines = function ( array $files, array $others = array() ): array {
			es_optimizer_core_save_scan( $this->scan( $files, $others ) );

			return $this->lines( es_optimizer_overview_find_core_files() );
		};

		$this->assertSame( array( 'unchecked: The files of this version of WordPress have not been checked yet.' ), $this->lines( es_optimizer_overview_find_core_files(), 0 ) );
		$this->assertSame( array( 'good: The files of WordPress are the official ones.' ), $lines( array() ) );
		$this->assertSame( array( 'good: The files of WordPress are the official ones.' ), $lines( array( array( 'missing', 'optional' ) ) ), 'A file that nothing needs.' );
		$this->assertSame( array( 'critical: 1 file in the folders of WordPress needs a look: Changed (1).' ), $lines( array( array( 'changed', 'changed' ) ) ) );
		$this->assertSame( array( 'critical: 2 files in the folders of WordPress need a look: Not part of WordPress (1), Missing (1).' ), $lines( array( array( 'missing', 'missing' ), array( 'unknown', 'server_code' ), array( 'missing', 'optional' ) ) ) );
		$this->assertSame( array( 'recommended: 1 file in the folders of WordPress needs a look: Missing (1).' ), $lines( array( array( 'missing', 'missing' ) ) ) );
		$this->assertSame( array( 'unchecked: The check of the WordPress files is not finished.' ), $lines( array(), array( 'pending' => array( array( 'wp-admin', '' ) ) ) ) );
	}

	/**
	 * Files that are public, or that could not be tested, need attention. The ones that are not public do not, and no file is named.
	 *
	 * @return void
	 */
	public function test_exposed_files(): void {
		$lines = function ( array $files, array $others = array() ): array {
			es_optimizer_exposed_save_scan( $this->scan( $files, $others ) );

			return $this->lines( es_optimizer_overview_find_exposed() );
		};

		$this->assertSame( array( 'unchecked: This site has not been checked for exposed files yet.' ), $this->lines( es_optimizer_overview_find_exposed(), 0 ) );
		$this->assertSame( array( 'good: No private file is known to be public.' ), $lines( array() ) );
		$this->assertSame( array( 'good: No private file is known to be public.' ), $lines( array( array( 'closed', 'log' ) ) ) );
		$this->assertSame( array( 'critical: 1 private file in the folders of this site needs a look: Public (1).' ), $lines( array( array( 'public', 'log' ), array( 'closed', 'log' ) ) ) );
		$this->assertSame( array( 'critical: 3 private files in the folders of this site need a look: Public (1), Could not be tested (2).' ), $lines( array( array( 'untested', 'log' ), array( 'public', 'settings' ), array( 'untested', 'log' ) ) ) );
		$this->assertSame( array( 'recommended: 1 private file in the folders of this site needs a look: Could not be tested (1).' ), $lines( array( array( 'untested', 'log' ) ) ) );
		$this->assertSame( array( 'unchecked: The check for exposed files is not finished.' ), $lines( array(), array( 'pending' => array( array( '/a.sql', '' ) ) ) ) );
	}

	/**
	 * Software without support comes first, with its dates. Software that only its own system supports is not named.
	 *
	 * @return void
	 */
	public function test_server_software(): void {
		$software = static fn ( string $label, string $version, string $state, string $end = '' ): array => array( 'product' => '', 'label' => $label, 'version' => $version, 'packaged' => false, 'state' => $state, 'active' => '', 'end' => $end, 'paid' => '' );
		$good     = array( 'good: No server software is known to be without support, or to lose it soon.' );

		$this->assertSame( $good, $this->lines( es_optimizer_overview_judge_software( array() ), 0 ) );
		$this->assertSame( $good, $this->lines( es_optimizer_overview_judge_software( array( 'php' => $software( 'PHP', '8.5.1', 'supported', '2029-12-31' ), 'server' => $software( 'nginx', '', 'hidden' ), 'database' => $software( 'MySQL', '8.0.1', 'packaged', '2026-04-30' ) ) ), 0 ) );
		$this->assertSame(
			array(
				'critical: The makers of this server software have ended its support: PHP 8.1.2 (2025-12-31), Redis 5.0.',
				'recommended: The support of this server software ends soon: MariaDB 10.6.1 (2027-07-06).',
			),
			$this->lines( es_optimizer_overview_judge_software( array( 'database' => $software( 'MariaDB', '10.6.1', 'soon', '2027-07-06' ), 'php' => $software( 'PHP', '8.1.2', 'ended', '2025-12-31' ), 'cache' => $software( 'Redis', '5.0', 'ended' ) ) ), 0 )
		);
	}

	/**
	 * The tests of Site Health and WooCommerce are counted, and the ones that passed or did not run are not named.
	 *
	 * @return void
	 */
	public function test_checks_of_site_health(): void {
		$lines = function ( array $statuses ): array {
			$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_SUPPORT_CHECKS_TRANSIENT ] = array(
				'time'    => self::TIME,
				'results' => array_map( static fn ( string $status ): array => es_optimizer_support_result( 'site_health', $status, 'Test' ), $statuses ),
			);

			return $this->lines( es_optimizer_overview_find_checks() );
		};

		$this->assertSame( array( 'unchecked: The health checks have not run in the last day.' ), $this->lines( es_optimizer_overview_find_checks(), 0 ) );
		$this->assertSame( array( 'good: The health checks found no problem.' ), $lines( array( 'good', 'not_run' ) ) );
		$this->assertSame( array( 'recommended: The health checks found: Recommended improvements (2).' ), $lines( array( 'recommended', 'good', 'recommended' ) ) );
		$this->assertSame( array( 'critical: The health checks found: Critical issues (1), Recommended improvements (1).' ), $lines( array( 'recommended', 'critical' ) ) );
	}

	/**
	 * Closed and abandoned plugins are counted and not named, and so are the plugins that changed after the check.
	 *
	 * @return void
	 */
	public function test_plugins(): void {
		$entry = static fn ( string $state, string $reason = '' ): array => array( 'version' => '1', 'state' => $state, 'date' => '2020-01-01', 'reason' => $reason, 'tested' => '', 'title' => '' );
		$lines = function ( array $kept, string ...$added ) use ( $entry ): array {
			$files = array_merge( array_keys( $kept ), $added );

			$GLOBALS['es_optimizer_test']['plugins'] = array_combine( $files, array_map( static fn ( string $file ): array => array( 'Name' => $file, 'Version' => '1' ), $files ) );
			$GLOBALS['es_optimizer_test']['site_transients'][ ES_SITE_OPTIMIZER_PLUGINS_TRANSIENT ] = array( 'time' => self::TIME, 'plugins' => $kept );

			return $this->lines( es_optimizer_overview_find_plugins() );
		};

		$this->assertSame( array( 'unchecked: The plugins were not checked in the last 30 days.' ), $this->lines( es_optimizer_overview_find_plugins(), 0 ) );
		$this->assertSame( array( 'good: No plugin is known to be closed or abandoned.' ), $lines( array( 'a/a.php' => $entry( 'current' ), 'b/b.php' => $entry( 'other' ) ) ) );
		$this->assertSame( array( 'recommended: Some plugins are closed or abandoned. Closed on WordPress.org: 1. Without an update for two years: 2.' ), $lines( array( 'a/a.php' => $entry( 'old' ), 'b/b.php' => $entry( 'closed', 'unused' ), 'c/c.php' => $entry( 'old' ) ) ) );
		$this->assertSame(
			array( 'critical: Some plugins are closed or abandoned. Closed on WordPress.org: 1. Without an update for two years: 0.', 'unchecked: 1 plugin was added or updated after the last check of the plugins.' ),
			$lines( array( 'a/a.php' => $entry( 'closed', 'security-issue' ) ), 'b/b.php' )
		);
		$this->assertSame( array( 'good: No plugin is known to be closed or abandoned.', 'unchecked: 2 plugins were added or updated after the last check of the plugins.' ), $lines( array(), 'a/a.php', 'b/b.php' ) );
	}

	/**
	 * Accounts with signs of a bot need attention, and no account is named.
	 *
	 * @return void
	 */
	public function test_users(): void {
		$lines = function ( array $users ): array {
			$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ] = array( 'time' => self::TIME, 'seconds' => 0.5, 'scanned' => 40, 'users' => $users );

			return $this->lines( es_optimizer_overview_find_users() );
		};
		$entry = array( 'score' => 3, 'signals' => array( 'disposable' ), 'domain' => 'mail.example' );

		$this->assertSame( array( 'unchecked: The users have not been scanned yet.' ), $this->lines( es_optimizer_overview_find_users(), 0 ) );
		$this->assertSame( array( 'good: No account looks like a bot.' ), $lines( array() ) );
		$this->assertSame( array( 'recommended: 1 account has signs of a bot.' ), $lines( array( 5 => $entry ) ) );
		$this->assertSame( array( 'recommended: 1,001 accounts have signs of a bot.' ), $lines( array_fill( 5, 1001, $entry ) ) );
	}

	/**
	 * The size of the autoloaded options is judged as Site Health judges it: from its limit on they are large.
	 *
	 * @return void
	 */
	public function test_autoloaded_options(): void {
		$lines = function ( int $count, int $bytes ): array {
			$GLOBALS['wpdb']->row = array( 'option_count' => (string) $count, 'option_bytes' => (string) $bytes );

			return $this->lines( es_optimizer_overview_find_autoload(), 0 );
		};

		$this->assertSame( array( 'good: The options that load on every page take 412.0 KB. Site Health warns from 781.3 KB.' ), $lines( 300, 421888 ) );
		$this->assertStringStartsWith( 'good: ', $lines( 300, ES_SITE_OPTIMIZER_AUTOLOAD_HEALTH_LIMIT - 1 )[0] );
		$this->assertSame( array( 'recommended: The options that load on every page are large: 781.3 KB. Site Health warns from 781.3 KB.' ), $lines( 300, ES_SITE_OPTIMIZER_AUTOLOAD_HEALTH_LIMIT ) );
		$this->assertSame( array( 'unchecked: The size of the autoloaded options could not be read.' ), $lines( 0, 0 ) );
	}

	/**
	 * A scan of post meta judges nothing, so the page only names the post types and the time of the newest scan.
	 *
	 * @return void
	 */
	public function test_post_meta(): void {
		$lines = function ( mixed $kept ): array {
			$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT ] = $kept;
			$findings = es_optimizer_overview_find_post_meta();

			return $this->lines( $findings, 'other' === $findings[0]['state'] ? self::TIME : 0 );
		};
		$none  = array( 'unchecked: No post type was scanned in the last day.' );

		$this->assertSame( $none, $lines( array() ) );
		$this->assertSame( $none, $lines( array( 'gone' => array( 'time' => self::TIME ), 'post' => 'damaged' ) ), 'A post type that is gone, and a damaged scan.' );
		$this->assertSame( array( 'other: The meta of these post types was scanned: Posts, Products.' ), $lines( array( 'product' => array( 'time' => self::TIME ), 'post' => array( 'time' => self::TIME - 50 ), 'gone' => array( 'time' => self::TIME + 50 ) ) ) );
		$this->assertSame( array( 'other: The meta of these post types was scanned: Posts.' ), $lines( array( 'post' => array( 'time' => (string) self::TIME ) ) ), 'A time that came back as text.' );
	}

	/**
	 * A kept scan of post meta whose time is lost or damaged does not break the page, which then names no time.
	 *
	 * @return void
	 */
	public function test_post_meta_without_a_time(): void {
		foreach ( array( array(), array( 'time' => 'damaged' ), array( 'time' => array( self::TIME ) ) ) as $scan ) {
			$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT ] = array( 'post' => $scan );

			$this->assertSame( array( 'other: The meta of these post types was scanned: Posts.' ), $this->lines( es_optimizer_overview_find_post_meta(), 0 ) );
		}
	}

	/**
	 * The removal of coupons is named while it runs and when it is over. One that is stuck needs attention.
	 *
	 * @return void
	 */
	public function test_coupons(): void {
		$lines = function ( string $state, int $failures = 0 ): array {
			$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ] = array( 'mode' => 'trash', 'total' => 2500, 'done' => 1100, 'state' => $state, 'failures' => $failures, 'updated' => self::TIME );

			return $this->lines( es_optimizer_overview_find_coupons(), 0 );
		};

		$this->assertSame( array(), es_optimizer_overview_find_coupons() );
		$this->assertSame( array( 'other: Coupons are being removed: 1,100 of 2,500 so far.' ), $lines( 'running', ES_SITE_OPTIMIZER_COUPONS_MAX_FAILURES - 1 ) );
		$this->assertSame( array( 'recommended: The removal of coupons stopped after 1,100 of 2,500, because the database could not be read.' ), $lines( 'running', ES_SITE_OPTIMIZER_COUPONS_MAX_FAILURES ) );
		$this->assertSame( array( 'other: The last removal of coupons is over: 1,100 of 2,500 were removed.' ), $lines( 'finished', ES_SITE_OPTIMIZER_COUPONS_MAX_FAILURES ) );
		$this->assertSame( array( 'other: The last removal of coupons is over: 1,100 of 2,500 were removed.' ), $lines( 'cancelled' ) );
	}

	/**
	 * Left-behind shortcodes and blocks need attention when visitors see them as text, or miss them.
	 *
	 * @return void
	 */
	public function test_left_behind_content(): void {
		$entry = static fn ( string $kind, string $name, string $look ): array => array( 'kind' => $kind, 'name' => $name, 'look' => $look, 'sample' => '', 'count' => 1, 'published' => 1, 'places' => array( '4' ), 'found' => array(), 'seen' => '' );
		$lines = function ( array $names, string $step = 'done', bool $is_current = true ): array {
			es_optimizer_content_save_scan( array( 'time' => self::TIME, 'step' => $step, 'names' => $names ) + es_optimizer_content_new_scan( $is_current ? es_optimizer_content_get_signature( es_optimizer_content_get_sources() ) : 'other' ) );
			$found = $this->lines( es_optimizer_overview_find_content() );
			delete_option( ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION );

			return $found;
		};

		$text    = $entry( 'shortcode', 'old_form', 'certain' );
		$missing = $entry( 'block', 'old/form', 'missing' );
		$others  = array( $entry( 'block', 'old/card', 'saved' ), $entry( 'shortcode', 'year', 'word' ) );
		$wrong   = 'recommended: 1 left-behind shortcode or block needs a look: Shown as text (1).';

		$this->assertSame( array( 'unchecked: The content has not been checked for left-behind shortcodes and blocks yet.' ), $this->lines( es_optimizer_overview_find_content(), 0 ) );
		$this->assertSame( array( 'unchecked: The check for left-behind shortcodes and blocks is not finished.' ), $lines( array( $text ), 'code' ) );
		$this->assertSame( array( 'good: No left-behind shortcode or block needs attention.' ), $lines( array() ) );
		$this->assertSame( array( 'good: No left-behind shortcode or block needs attention.' ), $lines( $others ) );
		$this->assertSame( array( $wrong ), $lines( array( $text, ...$others ) ) );
		$this->assertSame( array( 'recommended: 2 left-behind shortcodes or blocks need a look: Shown as text (1), Missing from the page (1).' ), $lines( array( $text, $missing ) ) );
		$this->assertSame( array( $wrong, 'unchecked: Plugins or themes have changed since the content was checked.' ), $lines( array( $text ), 'done', false ) );
		$this->assertSame( array( 'unchecked: Plugins or themes have changed since the content was checked.' ), $lines( array(), 'done', false ) );
	}

	/**
	 * Large images need attention, with their number and what they could save.
	 *
	 * @return void
	 */
	public function test_large_images(): void {
		$lines = function ( array $values ): array {
			es_optimizer_images_save_scan( $values + array( 'time' => self::TIME, 'is_done' => true, 'images' => 9 ) + es_optimizer_images_new_scan() );
			$found = $this->lines( es_optimizer_overview_find_images() );
			delete_option( ES_SITE_OPTIMIZER_IMAGES_SCAN_OPTION );

			return $found;
		};

		$this->assertSame( array( 'unchecked: The Media Library has not been checked for large images yet.' ), $this->lines( es_optimizer_overview_find_images(), 0 ) );
		$this->assertSame( array( 'unchecked: The check for large images is not finished.' ), $lines( array( 'is_done' => false, 'count' => 1 ) ) );
		$this->assertSame( array( 'good: No image is much larger than it should be.' ), $lines( array( 'copies' => 2, 'unread' => 1, 'originals' => 3 ) ) );
		$this->assertSame( array( 'recommended: 1 image is much larger than it should be. A smaller version could save about 200.0 KB.' ), $lines( array( 'count' => 1, 'saving' => 204800 ) ) );
		$this->assertSame( array( 'recommended: 1,200 images are much larger than they should be. Smaller versions could save about 400.0 KB in all.' ), $lines( array( 'count' => 1200, 'saving' => 409600 ) ) );
	}

	/**
	 * Only the tools that this person has on this site are asked.
	 *
	 * @return void
	 */
	public function test_only_tools_with_a_page_are_asked(): void {
		$asked = static fn (): array => array_column( es_optimizer_overview_get_findings( es_optimizer_get_settings_pages() ), 'page' );

		$this->assertSame( array( 'corefiles', 'uploads', 'exposed', 'support', 'support', 'support', 'users', 'autoload', 'postmeta', 'content', 'images', 'missing' ), $asked() );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ] = array( 'mode' => 'trash', 'total' => 5, 'done' => 5, 'state' => 'finished', 'failures' => 0, 'updated' => self::TIME );
		$this->assertSame( array( 'coupons' ), array_column( es_optimizer_overview_get_findings( array( 'coupons' => array() ) ), 'page' ), 'A removal of coupons.' );
		unset( $GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ] );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$this->assertNotContains( 'users', $asked(), 'The Users page needs the right to see the accounts.' );

		$GLOBALS['es_optimizer_test']['multisite'] = true;
		$this->assertSame( array( 'autoload', 'postmeta', 'content', 'images', 'missing' ), $asked(), 'The administrator of a site on a network.' );
		$this->assertSame( array(), es_optimizer_overview_get_findings( array() ) );
	}

	/**
	 * The Overview opens first, and groups the findings by what there is to do, the serious ones first.
	 *
	 * @return void
	 */
	public function test_the_page(): void {
		es_optimizer_uploads_save_scan( $this->scan( array( array( 'server', 'server_code' ) ) ) );
		es_optimizer_core_save_scan( $this->scan( array( array( 'missing', 'missing' ) ) ) );
		$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT ] = array( 'post' => array( 'time' => self::TIME ) );
		unset( $GLOBALS['es_optimizer_test']['capabilities'][2] );

		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'class="nav-tab nav-tab-active" aria-current="page">Overview</a>', $page );
		$this->assertStringNotContainsString( '<form', $page, 'It has nothing to submit.' );
		$this->assertStringNotContainsString( 'found nothing that needs attention', $page );

		$address = '<a href="https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=';
		$list    = '</h3><ul class="ul-disc es-optimizer-overview">';
		$checked = ' Checked ' . es_optimizer_autoload_format_time( self::TIME ) . '.</li>';
		$this->assertStringContainsString(
			'<h3>Needs attention (2)' . $list
				. '<li>' . $address . 'uploads"><strong>Uploads Scan</strong></a><br>1 file in the uploads folder needs a look: Can run on the server (1).' . $checked
				. '<li>' . $address . 'corefiles"><strong>WordPress Files</strong></a><br>1 file in the folders of WordPress needs a look: Missing (1).' . $checked . '</ul>'
				. '<h3>Not checked (5)' . $list . '<li>' . $address . 'exposed"><strong>Exposed Files</strong></a><br>This site has not been checked for exposed files yet.</li>'
				. '<li>' . $address . 'users"><strong>Users</strong></a><br>The users have not been scanned yet.</li>'
				. '<li>' . $address . 'content"><strong>Shortcodes &amp; Blocks</strong></a><br>The content has not been checked for left-behind shortcodes and blocks yet.</li>'
				. '<li>' . $address . 'images"><strong>Large Images</strong></a><br>The Media Library has not been checked for large images yet.</li>'
				. '<li>' . $address . 'missing"><strong>Missing Files</strong></a><br>The Media Library has not been checked for missing files yet.</li></ul>'
				. '<h3>No problems found (1)' . $list . '<li>' . $address . 'autoload"><strong>Autoloaded Options</strong></a><br>The options that load on every page take 412.0 KB. Site Health warns from 781.3 KB.</li></ul>'
				. '<h3>Other results (1)' . $list . '<li>' . $address . 'postmeta"><strong>Post Meta</strong></a><br>The meta of these post types was scanned: Posts.' . $checked . '</ul>',
			$page
		);
	}

	/**
	 * When nothing needs attention, the page says so. Opening it stores nothing.
	 *
	 * @return void
	 */
	public function test_nothing_needs_attention(): void {
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$before                                       = array( $GLOBALS['es_optimizer_test_options'] ?? array(), $GLOBALS['es_optimizer_test']['transients'] ?? array() );

		$page = $this->capture( 'es_optimizer_overview_render_tab' );
		$this->assertStringContainsString( '<p>The tools that have a result found nothing that needs attention.</p><h3>Not checked (7)</h3>', $page );
		$this->assertStringNotContainsString( 'Needs attention', $page );
		$this->assertStringNotContainsString( 'Other results', $page );
		$this->assertSame( $before, array( $GLOBALS['es_optimizer_test_options'] ?? array(), $GLOBALS['es_optimizer_test']['transients'] ?? array() ) );
	}

	/**
	 * One serious finding is enough for the page not to say that nothing needs attention.
	 *
	 * @return void
	 */
	public function test_only_a_serious_finding(): void {
		es_optimizer_uploads_save_scan( $this->scan( array( array( 'server', 'server_code' ) ) ) );

		$page = $this->capture( 'es_optimizer_overview_render_tab' );
		$this->assertStringContainsString( 'Needs attention (1)', $page );
		$this->assertStringNotContainsString( 'found nothing that needs attention', $page );
	}

	/**
	 * A name that another plugin gives its post type prints as text, and so does a hostile translation.
	 *
	 * @return void
	 */
	public function test_names_are_escaped(): void {
		$payload                                      = '<img src=x onerror=alert(1)>';
		$GLOBALS['es_optimizer_test']['translations'] = array_fill_keys( array( 'Overview', 'Not checked', 'Users', 'The users have not been scanned yet.', 'The tools that have a result found nothing that needs attention.' ), $payload );
		$GLOBALS['es_optimizer_test']['post_types'] = array( 'post' => 'Posts <b>& more</b>' );
		$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT ] = array( 'post' => array( 'time' => self::TIME ) );

		$page = $this->capture( 'es_optimizer_overview_render_tab' );
		$this->assertStringContainsString( 'was scanned: Posts &lt;b&gt;&amp; more&lt;/b&gt;.', $page );
		$this->assertStringNotContainsString( '<b>', $page );
		$this->assertStringNotContainsString( '<img', $page );
		$this->assertSame( 5, substr_count( $page, '&lt;img src=x onerror=alert(1)&gt;' ) );
	}
}
