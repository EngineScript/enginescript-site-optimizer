<?php
/**
 * Tests for the Software Support page, its form, and what the plugin adds to Site Health.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/support-page.php with the doubles from the bootstrap.
 */
final class SupportPageTest extends EsOptimizerTestCase {

	/**
	 * Midday of 1 January 2027.
	 */
	private const NOW = 1798804800;

	/**
	 * Give the capabilities, a database, and a web server that tells its version.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'view_site_health_checks' );
		$GLOBALS['wpdb']                              = new wpdb();
		$_SERVER['SERVER_SOFTWARE']                   = 'nginx/99.1';
	}

	/**
	 * Remove the request and the database double.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $_SERVER['REQUEST_METHOD'], $_SERVER['SERVER_SOFTWARE'] );
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * Post a form.
	 *
	 * @param array<string, mixed> $fields Form fields.
	 * @return string|null Address that follows, or null when the page is shown.
	 */
	private function post( array $fields ): ?string {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $fields;

		return es_optimizer_support_process_request();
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

	/**
	 * Build a piece of software with the judgment of its version.
	 *
	 * @param array<string, string|bool> $parts Parts that differ.
	 * @return array{product: string, label: string, version: string, packaged: bool, state: string, active: string, end: string, paid: string} Software.
	 */
	private function software( array $parts ): array {
		return $parts + array( 'product' => 'php', 'label' => 'PHP', 'version' => '8.3.1', 'packaged' => false, 'state' => 'supported', 'active' => '', 'end' => '', 'paid' => '' );
	}

	/**
	 * Only the page's own form runs the checks, and the page handles it when it loads.
	 *
	 * @return void
	 */
	public function test_nothing_happens_without_the_form(): void {
		$this->assertNull( es_optimizer_support_process_request() );
		$this->assertNull( $this->post( array( 'es_optimizer_uploads_action' => 'run' ) ) );

		$_POST                     = array( 'es_optimizer_support_action' => 'run' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertNull( es_optimizer_support_process_request() );
		es_optimizer_support_handle_request();
		$this->assertNull( es_optimizer_support_get_checks() );

		es_optimizer_add_settings_page();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-settings_page_es-optimizer-settings', 'es_optimizer_support_handle_request' ) );
	}

	/**
	 * The form needs the capabilities, the nonce of this page, and a known action.
	 *
	 * @return void
	 */
	public function test_who_may_run_the_checks(): void {
		$run = fn (): ?string => $this->post( array( 'es_optimizer_support_action' => 'run' ) );

		foreach ( array( array( 'manage_options' ), array( 'view_site_health_checks' ) ) as $capabilities ) {
			$GLOBALS['es_optimizer_test']['capabilities'] = $capabilities;
			$this->assertSame( 'You do not have sufficient permissions to run these checks.', $this->die_message( $run ) );
		}

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'view_site_health_checks' );
		$GLOBALS['es_optimizer_test']['nonce_ok']     = false;
		$this->assertSame( 'The link you followed has expired.', $this->die_message( $run ) );
		$this->assertSame( array( 'es_optimizer_support' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );

		$this->assertSame( 'The link you followed has expired.', $this->die_message( fn () => $this->post( array( 'es_optimizer_support_action' => 'plugins' ) ) ) );
		$this->assertArrayNotHasKey( 'requests', $GLOBALS['es_optimizer_test'] );

		$GLOBALS['es_optimizer_test']['nonce_ok'] = true;
		$this->assertSame( 'Unknown action.', $this->die_message( fn () => $this->post( array( 'es_optimizer_support_action' => 'other' ) ) ) );
		$this->assertNull( es_optimizer_support_get_checks() );
	}

	/**
	 * The button runs the checks and leads back to the page.
	 *
	 * @return void
	 */
	public function test_the_button(): void {
		$GLOBALS['es_optimizer_test']['site_health_tests'] = array( 'direct' => array( array( 'label' => 'One', 'test' => 'sample' ) ) );
		$url = $this->post( array( 'es_optimizer_support_action' => 'run' ) );
		$this->assertStringEndsWith( 'options-general.php?page=es-optimizer-settings&tab=support&es_notice=checked', (string) $url );
		$this->assertCount( 2, es_optimizer_support_get_checks()['results'] );

		$notice = fn ( string $code ): string => $this->capture( static fn () => es_optimizer_support_render_notice( $code ) );
		$this->assertSame( '', $notice( '' ) );
		$this->assertSame( '<div class="notice notice-success"><p>The checks have run. Their results are below.</p></div>', $notice( 'checked' ) );
		$this->assertSame( '<div class="notice notice-error"><p>The results could not be kept. Try again.</p></div>', $notice( 'check_failed' ) );
	}

	/**
	 * The button for the plugins asks WordPress.org, leads back to the page, and says how it went. It does not run the other checks.
	 *
	 * @return void
	 */
	public function test_the_button_for_the_plugins(): void {
		$press  = function (): string {
			return (string) strrchr( (string) $this->post( array( 'es_optimizer_support_action' => 'plugins' ) ), '&' );
		};
		$notice = fn ( string $code ): string => $this->capture( static fn () => es_optimizer_support_render_notice( $code ) );

		$GLOBALS['es_optimizer_test']['plugins'] = array( 'one/one.php' => array( 'Name' => 'One', 'Version' => '1' ) );
		$GLOBALS['es_optimizer_test']['http']    = static fn (): WP_Error => new WP_Error( 'http_request_failed', 'No connection.' );
		$this->assertSame( '&es_notice=plugins_unreachable', $press() );
		$this->assertNull( es_optimizer_plugins_get_result() );
		$this->assertSame( '<div class="notice notice-error"><p>The plugins could not be checked, because WordPress.org did not answer. The last result, if there is one, was kept. Try again later.</p></div>', $notice( 'plugins_unreachable' ) );

		$GLOBALS['es_optimizer_test']['http'] = static fn (): array => array( 'response' => array( 'code' => 200 ), 'body' => '{"one":{"error":"Plugin not found."}}' );
		$this->assertSame( '&es_notice=plugins_checked', $press() );
		$this->assertSame( array( 'other' ), array_column( es_optimizer_plugins_get_result()['plugins'], 'state' ) );
		$this->assertNull( es_optimizer_support_get_checks() );
		$this->assertSame( '<div class="notice notice-success"><p>The plugins have been checked. The result is below.</p></div>', $notice( 'plugins_checked' ) );
	}

	/**
	 * The whole page: help, the software, the plugins, and the buttons.
	 *
	 * @return void
	 */
	public function test_page(): void {
		$_GET = array( 'tab' => 'support', 'es_notice' => 'checked' );
		$page = $this->capture( 'es_optimizer_settings_page' );

		$this->assertStringContainsString( 'class="nav-tab nav-tab-active" aria-current="true">Security</a>', $page );
		$this->assertStringContainsString( 'tab=support" class="current" aria-current="page">Software Support</a></li>' . "\n" . '</ul></nav>', $page );
		$this->assertStringContainsString( '<h2>Software Support</h2><p>See whether the makers of your server software and of your plugins still look after them.</p><details class="es-optimizer-help">', $page );
		$this->assertStringContainsString( '<strong>PHP</strong>', $page );
		$this->assertStringContainsString( '<strong>nginx</strong><button type="button" class="toggle-row"><span class="screen-reader-text">Show more details</span></button></td><td class="column-version" data-colname="Version">99.1</td><td class="column-support" data-colname="Support">Newer than the list</td><td class="column-dates" data-colname="Dates">–</td></tr>', $page );
		$this->assertStringContainsString( 'Source: endoflife.date.</p></div><div class="es-optimizer-plugins"><h2 id="es-optimizer-plugins-title">Plugins</h2>', $page );
		$this->assertStringContainsString( '<p>The plugins have not been checked in the last 30 days.</p>', $page );
		$this->assertStringContainsString( '<p>The checks have not been run here yet.</p>', $page );
		$this->assertStringContainsString( '<input type="submit" value="Run the checks" /></form><span class="description">This can take up to half a minute.</span>', $page );

		$tab = $this->capture( 'es_optimizer_support_render_tab' );
		$this->assertStringContainsString( $tab, $page );
		$this->assertStringStartsWith( '<div class="notice notice-success"><p>The checks have run.', $tab );
		$this->assert_elements_are_closed( $tab );
		$this->assert_cells_name_their_columns( $tab );
	}

	/**
	 * The table of software, with its notes and the date of the list.
	 *
	 * @return void
	 */
	public function test_table(): void {
		$check = array(
			'checked'  => '2026-12-31',
			'software' => array(
				'php'    => $this->software( array( 'end' => '2027-12-31' ) ),
				'server' => $this->software( array( 'label' => '<b>Web</b>', 'version' => '', 'state' => 'hidden' ) ),
			),
		);
		$html  = $this->capture( static fn () => es_optimizer_support_render_software( $check ) );
		$row   = '</strong><button type="button" class="toggle-row"><span class="screen-reader-text">Show more details</span></button></td><td class="column-version" data-colname="Version">';

		$this->assertStringStartsWith(
			'<h2 id="es-optimizer-list-title">Server software</h2><table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>'
			. '<th scope="col" class="manage-column column-software column-primary">Software</th><th scope="col" class="manage-column column-version">Version</th><th scope="col" class="manage-column column-support">Support</th><th scope="col" class="manage-column column-dates">Dates</th>'
			. '</tr></thead><tbody><tr><td class="column-software column-primary"><strong>PHP' . $row . '8.3.1</td><td class="column-support" data-colname="Support">Supported</td><td class="column-dates" data-colname="Dates">Security fixes until 2027-12-31.</td></tr>'
			. '<tr><td class="column-software column-primary"><strong>&lt;b&gt;Web&lt;/b&gt;' . $row . '–</td><td class="column-support" data-colname="Support">Not known: the server does not tell the version</td><td class="column-dates" data-colname="Dates">–</td></tr>'
			. '</tbody></table><div class="es-optimizer-support-notes"><p>These are the dates of the makers. ',
			$html
		);
		$this->assertStringEndsWith( '</p><p>Date of the list: 2026-12-31. Source: endoflife.date.</p></div>', $html );
	}

	/**
	 * Only software without support, or soon without it, stands out.
	 *
	 * @return void
	 */
	public function test_what_stands_out(): void {
		$bold = array();

		foreach ( array( 'ended', 'packaged', 'soon', 'fixes', 'supported', 'new', 'hidden', 'unlisted' ) as $state ) {
			$html = $this->capture( fn () => es_optimizer_support_render_software( array( 'checked' => '2026-12-31', 'software' => array( 'php' => $this->software( array( 'state' => $state ) ) ) ) ) );

			if ( str_contains( $html, 'data-colname="Support"><strong>' . es_optimizer_support_state_label( $state ) . '</strong></td>' ) ) {
				$bold[] = $state;
			}
		}

		$this->assertSame( array( 'ended', 'soon' ), $bold );
	}

	/**
	 * An explanation that can be too wide scrolls in a box that the keyboard reaches; others add no stop.
	 *
	 * @return void
	 */
	public function test_wide_explanations(): void {
		$print = fn ( string $text ): string => $this->capture( static fn () => es_optimizer_support_render_result( array( 'source' => 'site_health', 'status' => 'critical', 'label' => 'A "wide" one', 'text' => $text ) ) );
		$start = '<details class="es-optimizer-result"><summary>Site Health: A &quot;wide&quot; one</summary><div class="description"';

		foreach ( array( '<table><tr><td>1</td></tr></table>', '<p>x</p><PRE class="a">1</PRE>' ) as $text ) {
			$this->assertSame( $start . ' tabindex="0" role="group" aria-label="Site Health: A &quot;wide&quot; one">' . $text . '</div></details>', $print( $text ) );
		}

		foreach ( array( '<p>pre table</p>', '<p>&lt;pre&gt;</p>', '<present>' ) as $text ) {
			$this->assertStringStartsWith( $start . '>', $print( $text ) );
		}
	}

	/**
	 * Each state has its own words.
	 *
	 * @return void
	 */
	public function test_state_labels(): void {
		$this->assertSame(
			array( 'Support has ended', 'Its makers no longer support it, but your system may', 'Support ends soon', 'Supported: security fixes', 'Supported', 'Newer than the list', 'Not known: the server does not tell the version', 'Not on the list', 'Not on the list' ),
			array_map( es_optimizer_support_state_label( ... ), array( 'ended', 'packaged', 'soon', 'fixes', 'supported', 'new', 'hidden', 'unlisted', 'other' ) )
		);
	}

	/**
	 * Judgments with the words about their dates.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string}> Judgment, and words.
	 */
	public static function dates(): array {
		return array(
			'nothing known'       => array( array( 'state' => 'hidden' ), '–' ),
			'not on the list'     => array( array( 'state' => 'new' ), '–' ),
			'no end announced'    => array( array( 'state' => 'supported' ), 'No end date is announced.' ),
			'fixes without an end' => array( array( 'state' => 'fixes', 'active' => '2025-01-31' ), 'No end date is announced.' ),
			'both ends'           => array( array( 'state' => 'supported', 'active' => '2027-01-31', 'end' => '2029-01-31' ), 'Full support until 2027-01-31. Security fixes until 2029-01-31.' ),
			'one end'             => array( array( 'state' => 'supported', 'active' => '2029-01-31', 'end' => '2029-01-31' ), 'Security fixes until 2029-01-31.' ),
			'only changes'        => array( array( 'state' => 'supported', 'active' => '2027-01-31' ), 'Full support until 2027-01-31. No end date is announced.' ),
			'fixes only'          => array( array( 'state' => 'fixes', 'active' => '2025-01-31', 'end' => '2029-01-31' ), 'Security fixes until 2029-01-31.' ),
			'soon'                => array( array( 'state' => 'soon', 'active' => '2026-01-31', 'end' => '2027-01-31' ), 'Security fixes until 2027-01-31.' ),
			'ended'               => array( array( 'state' => 'ended', 'active' => '2024-01-31', 'end' => '2026-01-31' ), 'Ended on 2026-01-31.' ),
			'ended, but packaged' => array( array( 'state' => 'packaged', 'active' => '2024-01-31', 'end' => '2026-01-31' ), 'Ended on 2026-01-31.' ),
			'ended some day'      => array( array( 'state' => 'ended' ), '–' ),
			'paid support'        => array( array( 'state' => 'ended', 'end' => '2026-01-31', 'paid' => '2031-01-31' ), 'Ended on 2026-01-31. Paid support until 2031-01-31.' ),
			'paid support first'  => array( array( 'state' => 'supported', 'end' => '2029-01-31', 'paid' => '2029-01-31' ), 'Security fixes until 2029-01-31.' ),
		);
	}

	/**
	 * The dates are said in words that fit the state.
	 *
	 * @param array<string, string> $parts    Judgment.
	 * @param string                $expected Words.
	 * @return void
	 */
	#[DataProvider( 'dates' )]
	public function test_dates( array $parts, string $expected ): void {
		$this->assertSame( $expected, es_optimizer_support_describe_dates( $this->software( $parts ) ) );
	}

	/**
	 * The results: serious ones first and open to read, the ones that passed in one closed list.
	 *
	 * @return void
	 */
	public function test_results(): void {
		$result = static fn ( string $source, string $status, string $label, string $text = '' ): array => compact( 'source', 'status', 'label', 'text' );
		$checks = array(
			'time'    => 1700000000,
			'results' => array(
				$result( 'site_health', 'good', 'Good <1>', '<p>Not shown.</p>' ),
				$result( 'woocommerce', 'critical', 'Bad', " \n" ),
				$result( 'site_health', 'not_run', 'Slow' ),
				$result( 'site_health', 'recommended', 'Could be <better>', '<p>Why. <a href="https://site.example/">How</a></p><script>x</script>' ),
				$result( 'woocommerce', 'good', 'Good 2' ),
			),
		);
		$html   = $this->capture( static fn () => es_optimizer_support_render_checks( $checks ) );

		$this->assertStringStartsWith( '<div class="es-optimizer-support-checks"><h2>Checks of WordPress and WooCommerce</h2><p>Last run: 2023-11-14 22:13.</p><form method="post" action="', $html );
		$this->assertStringContainsString( 'tab=support" style="display:inline-block;margin:0 8px 8px 0"><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_support" /><input type="hidden" name="es_optimizer_support_action" value="run" /><input type="submit" value="Run the checks" /></form><span class="description">This can take up to half a minute.</span><p><a href="', $html );
		$this->assertStringEndsWith(
			'site-health.php" style="margin-inline-end:16px">Open Site Health</a></p>'
			. '<h3>Critical issues (1)</h3><p>WooCommerce: Bad</p>'
			. '<h3>Recommended improvements (1)</h3><details class="es-optimizer-result"><summary>Site Health: Could be &lt;better&gt;</summary><div class="description"><p>Why. <a href="https://site.example/">How</a></p>x</div></details>'
			. '<h3>Not checked (1)</h3><p>These checks took too long, failed, or run only on their own page.</p><p>Site Health: Slow</p>'
			. '<details class="es-optimizer-result"><summary>Passed (2)</summary><ul class="ul-disc"><li>Site Health: Good &lt;1&gt;</li><li>WooCommerce: Good 2</li></ul></details></div>',
			$html
		);

		$checks['results'] = array();
		$this->assertStringEndsWith( 'Open Site Health</a></p></div>', $this->capture( static fn () => es_optimizer_support_render_checks( $checks ) ) );
	}

	/**
	 * The link to WooCommerce's page is there for the people who may open it.
	 *
	 * @return void
	 */
	public function test_links(): void {
		$this->assertStringNotContainsString( 'wc-status', $this->capture( 'es_optimizer_support_render_links' ) );

		$GLOBALS['es_optimizer_test']['capabilities'][] = 'manage_woocommerce';
		$this->assertStringEndsWith( 'admin.php?page=wc-status" style="margin-inline-end:16px">Open the status page of WooCommerce</a></p>', $this->capture( 'es_optimizer_support_render_links' ) );
	}

	/**
	 * Site Health gets a test of the software: good, recommended in the first year after the end, and critical later.
	 *
	 * @return void
	 */
	public function test_site_health_test(): void {
		$end = static fn ( string $version ): string => es_optimizer_support_list()['products']['mariadb'][ $version ]['end'];
		$run = static function ( string $version, string $day ): array {
			$GLOBALS['wpdb']->server_info = $version . '.1-MariaDB';

			return es_optimizer_support_test_software( (int) strtotime( $day . ' UTC' ) );
		};
		$this->assertSame( '2023-05-25', $end( '10.3' ) );

		// PHP is newer than these days, so only the database is out of support.
		$good = $run( '10.3', '2023-05-25' );
		$this->assertSame( array( 'label', 'status', 'badge', 'description', 'actions', 'test' ), array_keys( $good ) );
		$this->assertSame( array( 'No server software is known to be without support', 'good', 'es_optimizer_software' ), array( $good['label'], $good['status'], $good['test'] ) );
		$this->assertSame( array( 'label' => 'Security', 'color' => 'blue' ), $good['badge'] );
		$this->assertSame( '<p>Site Optimizer compared the versions of the server software that it could read with the dates on which their support ends.</p>', $good['description'] );
		$this->assertStringEndsWith( 'tab=support">See the dates of the server software</a></p>', $good['actions'] );

		$ended = $run( '10.3', '2023-05-26' );
		$this->assertSame( array( 'Some server software gets no more security fixes', 'recommended' ), array( $ended['label'], $ended['status'] ) );
		$this->assertSame( '<p>The makers of this software have ended its support: MariaDB 10.3.1. Ask your host for a newer version, or update it yourself if you run the server.</p>', $ended['description'] );

		$this->assertSame( 'recommended', $run( '10.3', '2024-05-24' )['status'] );
		$this->assertSame( 'critical', $run( '10.3', '2024-05-25' )['status'] );

		// Without a time, it is today, on which PHP or the database can be out of support.
		$GLOBALS['wpdb']->server_info = '10.3.1-MariaDB';
		$this->assertSame( 'critical', es_optimizer_support_test_software()['status'] );
	}

	/**
	 * The test and the link are added to what Site Health has; anything that is not a list of tests is left alone.
	 *
	 * @return void
	 */
	public function test_what_site_health_gets(): void {
		es_optimizer_init_site_health();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'site_status_tests', 'es_optimizer_add_site_health_test' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'site_status_autoloaded_options_action_to_perform', 'es_optimizer_add_site_health_link' ) );

		$tests = es_optimizer_add_site_health_test( array( 'direct' => array( 'other' => array( 'label' => 'Other' ) ), 'async' => array() ) );
		$this->assertSame( array( 'direct', 'async' ), array_keys( $tests ) );
		$this->assertSame( array( 'other', 'es_optimizer_software' ), array_keys( $tests['direct'] ) );
		$this->assertSame( 'Support of the server software', $tests['direct']['es_optimizer_software']['label'] );
		$this->assertSame( 'es_optimizer_software', $tests['direct']['es_optimizer_software']['test']()['test'] );

		// The plugins are there once they were checked.
		es_optimizer_plugins_check( self::NOW );
		$tests = es_optimizer_add_site_health_test( array( 'direct' => array() ) );
		$this->assertSame( array( 'es_optimizer_software', 'es_optimizer_plugins' ), array_keys( $tests['direct'] ) );
		$this->assertSame( 'Closed and abandoned plugins', $tests['direct']['es_optimizer_plugins']['label'] );
		$this->assertSame( 'es_optimizer_plugins', $tests['direct']['es_optimizer_plugins']['test']()['test'] );

		foreach ( array( null, 'text', array(), array( 'direct' => 'text' ) ) as $other ) {
			$this->assertSame( $other, es_optimizer_add_site_health_test( $other ) );
		}

		$link = '<p><a href="' . es_optimizer_autoload_page_url() . '">See which options load on every page, and switch off the ones you do not need</a></p>';
		$this->assertSame( '<p>Before.</p>' . $link, html_entity_decode( es_optimizer_add_site_health_link( '<p>Before.</p>' ) ) );
		$this->assertSame( $link, html_entity_decode( es_optimizer_add_site_health_link( null ) ) );
	}
}
