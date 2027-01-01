<?php
/**
 * Tests for the check of the installed plugins against the directory of WordPress.org.
 *
 * The answers have the form that the directory gave on 1 January 2027.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/plugin-support.php with plugins and answers that each test sets.
 */
final class PluginSupportTest extends EsOptimizerTestCase {

	/**
	 * Midday of 1 January 2027.
	 */
	private const NOW = 1798804800;

	/**
	 * Install plugins.
	 *
	 * @param array<string, array<string, string>> $plugins Header data by file.
	 * @param string                               ...$active Files of the active ones.
	 * @return void
	 */
	private function install( array $plugins, string ...$active ): void {
		$GLOBALS['es_optimizer_test']['plugins']        = $plugins;
		$GLOBALS['es_optimizer_test']['active_plugins'] = $active;
	}

	/**
	 * Let the directory answer. It does not know the names that are not given.
	 *
	 * @param array<string, mixed> $known Answers by name.
	 * @return void
	 */
	private function publish( array $known ): void {
		$GLOBALS['es_optimizer_test']['http'] = static function ( string $url ) use ( $known ): array {
			parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
			$slugs = $query['request']['slugs'];

			return array( 'response' => array( 'code' => 200 ), 'body' => (string) json_encode( array_replace( array_fill_keys( $slugs, array( 'error' => 'Plugin not found.' ) ), array_intersect_key( $known, array_flip( $slugs ) ) ) ) );
		};
	}

	/**
	 * Answer about a closed plugin.
	 *
	 * @param string       $name   Name.
	 * @param string|false $reason Reason.
	 * @param string|false $date   Day.
	 * @return array<string, mixed> Answer.
	 */
	private static function closed( string $name, string|false $reason = 'security-issue', string|false $date = '2021-01-30' ): array {
		return array( 'error' => 'closed', 'name' => $name, 'slug' => 'x', 'description' => 'This plugin has been closed.', 'closed' => true, 'closed_date' => $date, 'reason' => $reason, 'reason_text' => 'Security Issue' );
	}

	/**
	 * Answer about a plugin that is offered.
	 *
	 * @param string       $name    Name.
	 * @param string       $updated Last update.
	 * @param string|false $tested  WordPress version.
	 * @return array<string, mixed> Answer.
	 */
	private static function offered( string $name, string $updated = '2026-12-08 11:33am GMT', string|false $tested = '7.2' ): array {
		return array( 'name' => $name, 'slug' => 'x', 'version' => '5.0', 'last_updated' => $updated, 'tested' => $tested );
	}

	/**
	 * Judge a plugin of a name.
	 *
	 * @param string $name   Name of the installed plugin.
	 * @param mixed  $answer Answer of the directory.
	 * @return array<string, string> Judgment.
	 */
	private static function judge( string $name, mixed $answer ): array {
		return es_optimizer_plugins_judge( array( 'name' => $name, 'slug' => 'x', 'version' => '1.0', 'active' => true ), $answer, self::NOW );
	}

	/**
	 * Plugin files, where they say their updates come from, and the names to ask for.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> File, address, and name.
	 */
	public static function files(): array {
		return array(
			'folder'                  => array( 'akismet/akismet.php', '', 'akismet' ),
			'folder in capitals'      => array( 'Display-Widgets/Main.php', '', 'display-widgets' ),
			'file without a folder'   => array( 'Single-File.php', '', 'single-file' ),
			'Hello Dolly'             => array( 'hello.php', '', 'hello-dolly' ),
			'another file named so'   => array( 'hello/hello.php', '', 'hello' ),
			'updates from WordPress'  => array( 'a/a.php', 'https://wordpress.org/plugins/a/', 'a' ),
			'its short address'       => array( 'a/a.php', 'https://W.org/plugins/a', 'a' ),
			'updates from elsewhere'  => array( 'a/a.php', 'https://example.com/wordpress.org/', '' ),
			'an address like it'      => array( 'a/a.php', 'https://wordpress.org.example.com/a', '' ),
			'no updates'              => array( 'a/a.php', 'false', '' ),
			'name that cannot be one' => array( 'my plugin/a.php', '', '' ),
			'name with an underscore' => array( 'my_plugin/a.php', '', '' ),
			'new line at the end'     => array( "a\n/a.php", '', '' ),
			'longest name'            => array( str_repeat( 'a', 100 ) . '/a.php', '', str_repeat( 'a', 100 ) ),
			'longer name'             => array( str_repeat( 'a', 101 ) . '/a.php', '', '' ),
		);
	}

	/**
	 * Only a plugin that can be from the directory is asked for, by the name of its folder.
	 *
	 * @param string $file       Plugin file.
	 * @param string $update_uri Where its updates come from.
	 * @param string $slug       Expected name.
	 * @return void
	 */
	#[DataProvider( 'files' )]
	public function test_name_in_the_directory( string $file, string $update_uri, string $slug ): void {
		$this->assertSame( $slug, es_optimizer_plugins_slug( $file, $update_uri ) );
	}

	/**
	 * The list has every plugin, also an inactive one and one without a name.
	 *
	 * @return void
	 */
	public function test_installed_plugins(): void {
		$this->assertSame( array(), es_optimizer_plugins_installed() );

		$this->install(
			array(
				'one/one.php' => array( 'Name' => 'One <b>1</b>', 'Version' => '1.2', 'UpdateURI' => '' ),
				'two/two.php' => array( 'Name' => '', 'UpdateURI' => 'https://example.com/' ),
			),
			'one/one.php'
		);
		$this->assertSame(
			array(
				'one/one.php' => array( 'name' => 'One 1', 'slug' => 'one', 'version' => '1.2', 'active' => true ),
				'two/two.php' => array( 'name' => 'two/two.php', 'slug' => '', 'version' => '', 'active' => false ),
			),
			es_optimizer_plugins_installed()
		);
	}

	/**
	 * The request names the folders and nothing of the site, over an encrypted connection.
	 *
	 * @return void
	 */
	public function test_request(): void {
		$this->publish( array( 'one' => self::offered( 'One' ) ) );
		$this->assertSame( array( 'one' => self::offered( 'One' ), 'two' => array( 'error' => 'Plugin not found.' ) ), es_optimizer_plugins_ask( array( 'one', 'two' ) ) );

		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['requests'] );
		[ $url, $args ] = $GLOBALS['es_optimizer_test']['requests'][0];
		$this->assertSame(
			'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request[slugs][0]=one&request[slugs][1]=two&request[fields][sections]=0&request[fields][versions]=0&request[fields][icons]=0&request[fields][banners]=0&request[fields][ratings]=0&request[fields][contributors]=0&request[fields][tags]=0&request[fields][screenshots]=0',
			urldecode( $url )
		);
		$this->assertSame( array( 'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 5000000, 'user-agent' => 'WordPress' ), $args );
	}

	/**
	 * A long list is asked for in parts, because the directory refuses a long address. Without plugins nothing is asked.
	 *
	 * @return void
	 */
	public function test_long_list(): void {
		$this->publish( array() );
		$this->assertSame( array(), es_optimizer_plugins_ask( array() ) );
		$this->assertArrayNotHasKey( 'requests', $GLOBALS['es_optimizer_test'] );

		$slugs = array_map( static fn ( int $number ): string => 'plugin-' . $number, range( 1, 101 ) );
		$this->assertSame( $slugs, array_keys( (array) es_optimizer_plugins_ask( $slugs ) ) );
		$this->assertSame( array( 50, 50, 1 ), array_map( static fn ( array $request ): int => substr_count( $request[0], '%5Bslugs%5D' ), $GLOBALS['es_optimizer_test']['requests'] ) );
	}

	/**
	 * Answers that say nothing about the plugins.
	 *
	 * @return array<string, array{0: mixed}> Responses.
	 */
	public static function failures(): array {
		$body = static fn ( int $code, string $text ): array => array( 'response' => array( 'code' => $code ), 'body' => $text );

		return array(
			'no connection'   => array( new WP_Error( 'http_request_failed', 'No connection.' ) ),
			'error page'      => array( $body( 503, '{"one":{"error":"Plugin not found."},"two":{"error":"Plugin not found."}}' ) ),
			'no JSON'         => array( $body( 200, '<html>' ) ),
			'one error'       => array( $body( 200, '{"error":"Too many requests."}' ) ),
			'only one answer' => array( $body( 200, '{"one":{"error":"Plugin not found."}}' ) ),
		);
	}

	/**
	 * Without an answer for each plugin nothing is claimed, and the last result stays.
	 *
	 * @param mixed $response Response.
	 * @return void
	 */
	#[DataProvider( 'failures' )]
	public function test_failed_request( mixed $response ): void {
		$this->install( array( 'one/one.php' => array( 'Name' => 'One' ), 'two/two.php' => array( 'Name' => 'Two' ) ) );
		$this->publish( array() );
		$this->assertSame( 'plugins_checked', es_optimizer_plugins_check( self::NOW ) );
		$before = es_optimizer_plugins_get_result();

		$GLOBALS['es_optimizer_test']['http'] = static fn (): mixed => $response;
		$this->assertNull( es_optimizer_plugins_ask( array( 'one', 'two' ) ) );
		$this->assertSame( 'plugins_unreachable', es_optimizer_plugins_check( self::NOW + 60 ) );
		$this->assertSame( $before, es_optimizer_plugins_get_result() );
	}

	/**
	 * Names of an installed plugin and of one in the directory. Most pairs are real ones.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}> Names, and whether they can be of one plugin.
	 */
	public static function names(): array {
		return array(
			'equal'                       => array( 'Hello Dolly', 'Hello Dolly', true ),
			'other signs and capitals'    => array( 'Contact-form 7: Datepicker', 'Contact Form 7 Datepicker', true ),
			'longer in the directory'     => array( 'Easy WP SMTP', 'Easy WP SMTP – WordPress SMTP and Email Logs', true ),
			'contained at the end'        => array( 'Social Warfare', 'Sharing Buttons – Social Warfare', true ),
			'longer in the plugin'        => array( 'The Mailer for Shops', 'Mailer', true ),
			'sign at the start'           => array( '*Mega* Menu', 'Mega Navigation', true ),
			'same first word'             => array( 'UpdraftPlus - Backup/Restore', 'UpdraftPlus: WP Backup & Migration Plugin', true ),
			'same first word of four'     => array( 'Ally Access', 'ally usability', true ),
			'same first word of three'    => array( 'Eko Video', 'Eko Player', false ),
			'another plugin'              => array( 'Opening Hours of Our Shop', 'Display Widgets', false ),
			'same word, not at the start' => array( 'Our Widgets', 'Display Widgets', false ),
			'letters that are not Latin'  => array( 'Календарь', 'Календарь событий', true ),
			'no name in the directory'    => array( 'One', '', false ),
			'a name of signs'             => array( '***', 'One', false ),
		);
	}

	/**
	 * Names that differ in length or marketing words are of one plugin; quite different names are not.
	 *
	 * @param string $installed Name of the installed plugin.
	 * @param string $listed    Name in the directory.
	 * @param bool   $expected  Whether they can be of one plugin.
	 * @return void
	 */
	#[DataProvider( 'names' )]
	public function test_names( string $installed, string $listed, bool $expected ): void {
		$this->assertSame( $expected, es_optimizer_plugins_is_same_name( $installed, $listed ) );
	}

	/**
	 * Each answer leads to a state, with what the list shows about it.
	 *
	 * @return void
	 */
	public function test_judge(): void {
		$expect = static fn ( array $parts ): array => array_replace( array( 'version' => '1.0', 'state' => 'other', 'date' => '', 'reason' => '', 'tested' => '', 'title' => '' ), $parts );

		$this->assertSame( $expect( array( 'state' => 'closed', 'date' => '2021-01-30', 'reason' => 'security-issue' ) ), self::judge( 'One', self::closed( 'One' ) ) );
		// A plugin that still waits for its review has no reason yet.
		$this->assertSame( $expect( array( 'state' => 'closed' ) ), self::judge( 'One', self::closed( 'One', false, false ) ) );
		$this->assertSame( $expect( array( 'state' => 'current', 'date' => '2026-12-08', 'tested' => '7.2' ) ), self::judge( 'One', self::offered( 'One' ) ) );
		$this->assertSame( $expect( array( 'state' => 'current', 'date' => '2026-12-08' ) ), self::judge( 'One', self::offered( 'One', tested: false ) ) );
		$this->assertSame( $expect( array( 'state' => 'closed', 'date' => '2021-01-30', 'reason' => 'unused', 'title' => "Tom's & Jerry's – Two" ) ), self::judge( 'One', self::closed( 'Tom&#039;s &amp; Jerry&apos;s &#8211; <b>Two</b>', 'unused' ) ) );

		foreach ( array( null, 'text', array( 'error' => 'Plugin not found.' ), array( 'error' => 'Invalid plugin slug.' ), array( 'last_updated' => array( 'x' ) ), array( 'closed' => 'no' ), array( 'last_updated' => 'some day' ) ) as $answer ) {
			$this->assertSame( $expect( array() ), self::judge( 'One', $answer ) );
		}
	}

	/**
	 * The two years end at the same time of the day.
	 *
	 * @return void
	 */
	public function test_two_years(): void {
		$this->assertSame( '2025-01-01 12:00', gmdate( 'Y-m-d H:i', self::NOW - ES_SITE_OPTIMIZER_PLUGINS_OLD_SECONDS ) );
		$this->assertSame( 'current', self::judge( 'One', self::offered( 'One', '2025-01-01 12:00pm GMT' ) )['state'] );
		$this->assertSame( 'old', self::judge( 'One', self::offered( 'One', '2025-01-01 11:59am GMT' ) )['state'] );
	}

	/**
	 * A check asks once for each name, and keeps a result for every plugin for 30 days.
	 *
	 * @return void
	 */
	public function test_check(): void {
		$this->assertNull( es_optimizer_plugins_get_result() );
		$this->install(
			array(
				'display-widgets/display-widgets.php' => array( 'Name' => 'Display Widgets', 'Version' => '2.0' ),
				'display-widgets/extra.php'           => array( 'Name' => 'Our Opening Hours', 'Version' => '1' ),
				'paid/paid.php'                       => array( 'Name' => 'Paid', 'Version' => '3', 'UpdateURI' => 'https://example.com/paid' ),
				'404/404.php'                         => array( 'Name' => 'Not Found', 'Version' => '4' ),
			),
			'paid/paid.php'
		);
		$this->publish( array( 'display-widgets' => self::closed( 'Display Widgets' ), '404' => self::offered( 'Not Found' ) ) );

		$this->assertSame( 'plugins_checked', es_optimizer_plugins_check( self::NOW ) );
		$this->assertSame( 2, substr_count( $GLOBALS['es_optimizer_test']['requests'][0][0], '%5Bslugs%5D' ) );
		$this->assertStringNotContainsString( 'paid', $GLOBALS['es_optimizer_test']['requests'][0][0] );
		$this->assertSame( array( 'es_optimizer_plugins_check' => 2592000 ), $GLOBALS['es_optimizer_test']['site_transient_seconds'] );

		$result = es_optimizer_plugins_get_result();
		$this->assertSame( self::NOW, $result['time'] );
		$this->assertSame( array( 'closed', 'closed', 'other', 'current' ), array_column( $result['plugins'], 'state' ) );
		$this->assertSame( array( '', 'Display Widgets', '', '' ), array_column( $result['plugins'], 'title' ) );
		$this->assertSame( array( 'name' => 'Display Widgets', 'slug' => 'display-widgets', 'active' => false, 'version' => '2.0', 'state' => 'closed', 'date' => '2021-01-30', 'reason' => 'security-issue', 'tested' => '', 'title' => '' ), $result['plugins']['display-widgets/display-widgets.php'] );
		$this->assertSame( array( 'name' => 'Not Found', 'slug' => '404', 'active' => false, 'version' => '4', 'state' => 'current', 'date' => '2026-12-08', 'reason' => '', 'tested' => '7.2', 'title' => '' ), $result['plugins']['404/404.php'] );

		// The second request of a double click finds the same, which is no failure.
		$this->assertSame( 'plugins_checked', es_optimizer_plugins_check( self::NOW ) );

		$GLOBALS['es_optimizer_test']['fail_site_transient'] = true;
		$this->assertSame( 'check_failed', es_optimizer_plugins_check( self::NOW + 1 ) );
	}

	/**
	 * Without a time, a check happens now.
	 *
	 * @return void
	 */
	public function test_check_now(): void {
		$start = time();
		$this->assertSame( 'plugins_checked', es_optimizer_plugins_check() );
		$result = es_optimizer_plugins_get_result();
		$this->assertGreaterThanOrEqual( $start, $result['time'] );
		$this->assertLessThanOrEqual( time(), $result['time'] );
		$this->assertSame( array(), $result['plugins'] );
	}

	/**
	 * What changed after the check: a plugin that was updated or added has no result, and a deleted one is gone. A closed one stays closed.
	 *
	 * @return void
	 */
	public function test_plugins_that_changed_since(): void {
		$plugin = static fn ( string $name, string $version = '1' ): array => array( 'Name' => $name, 'Version' => $version );
		$before = array( 'gone/a.php' => $plugin( 'Gone' ), 'old/a.php' => $plugin( 'Old' ), 'old2/a.php' => $plugin( 'Old 2' ), 'shut/a.php' => $plugin( 'Shut' ), 'paid/a.php' => $plugin( 'Paid' ), 'good/a.php' => $plugin( 'Good' ) );
		$this->install( $before );
		$this->publish( array( 'gone' => self::closed( 'Gone' ), 'old' => self::offered( 'Old', '2020-01-01' ), 'old2' => self::offered( 'Old 2', '2020-01-01' ), 'shut' => self::closed( 'Shut' ), 'good' => self::offered( 'Good' ) ) );
		es_optimizer_plugins_check( self::NOW );

		unset( $before['gone/a.php'] );
		$this->install( array_replace( $before, array( 'old/a.php' => $plugin( 'Old', '2' ), 'shut/a.php' => $plugin( 'Shut', '2' ), 'added/a.php' => $plugin( 'Added' ) ) ) );
		$this->assertSame(
			array( 'old/a.php' => 'new', 'old2/a.php' => 'old', 'shut/a.php' => 'closed', 'paid/a.php' => 'other', 'good/a.php' => 'current', 'added/a.php' => 'new' ),
			array_map( static fn ( array $entry ): string => $entry['state'], es_optimizer_plugins_get_result()['plugins'] )
		);
		$this->assertSame( '2', es_optimizer_plugins_get_result()['plugins']['shut/a.php']['version'] );
	}

	/**
	 * A stored value that other code has changed breaks nothing.
	 *
	 * @return void
	 */
	public function test_broken_result(): void {
		$this->install( array( 'one/one.php' => array( 'Name' => 'One', 'Version' => '1' ) ) );

		foreach ( array( false, 'text', array(), array( 'plugins' => 'text' ) ) as $kept ) {
			$GLOBALS['es_optimizer_test']['site_transients']['es_optimizer_plugins_check'] = $kept;
			$this->assertNull( es_optimizer_plugins_get_result() );
		}

		foreach ( array( 'text', array( 'version' => '1' ), array( 'version' => '1', 'state' => 'broken' ), array( 'version' => '1', 'state' => array( 'old' ) ) ) as $entry ) {
			$GLOBALS['es_optimizer_test']['site_transients']['es_optimizer_plugins_check'] = array( 'plugins' => array( 'one/one.php' => $entry ) );
			$result = es_optimizer_plugins_get_result();
			$this->assertSame( array( 0, 'new' ), array( $result['time'], $result['plugins']['one/one.php']['state'] ) );
		}
	}

	/**
	 * The list starts with the plugins that were closed for a security problem. One with another name in the directory is not that serious.
	 *
	 * @return void
	 */
	public function test_order_and_weight(): void {
		$plugin = static fn ( string $name, string $state, string $date = '', string $reason = '', string $title = '' ): array => array( 'name' => $name, 'slug' => 'x', 'active' => true, 'version' => '1', 'state' => $state, 'date' => $date, 'reason' => $reason, 'tested' => '', 'title' => $title );
		$all    = array(
			'a' => $plugin( 'Old', 'old', '2019-01-01' ),
			'b' => $plugin( 'Good', 'current', '2026-01-01' ),
			'c' => $plugin( 'Shut later', 'closed', '2024-01-01', 'unused' ),
			'd' => $plugin( 'Another', 'closed', '2023-01-01', 'security-issue', 'Else' ),
			'e' => $plugin( 'Older', 'old', '2018-01-01' ),
			'f' => $plugin( 'Unsafe B', 'closed', '2025-01-01', 'security-issue' ),
			'g' => $plugin( 'Unsafe A', 'closed', '2025-01-01', 'security-issue' ),
			'h' => $plugin( 'Paid', 'other' ),
			'i' => $plugin( 'Added', 'new' ),
		);
		$listed = es_optimizer_plugins_get_listed( $all );

		$this->assertSame( array( 'Unsafe A', 'Unsafe B', 'Another', 'Shut later', 'Older', 'Old' ), array_column( $listed, 'name' ) );
		$this->assertSame( array( 'critical', 'critical', 'recommended', 'recommended', 'recommended', 'recommended' ), array_map( es_optimizer_plugins_status( ... ), $listed ) );
		$this->assertSame( array( 'good', 'good', 'good' ), array_map( es_optimizer_plugins_status( ... ), array( $all['b'], $all['h'], $all['i'] ) ) );
		$this->assertSame( array( 'critical', 'recommended', 'good' ), array( es_optimizer_plugins_judge_listed( $listed ), es_optimizer_plugins_judge_listed( array_slice( $listed, 2 ) ), es_optimizer_plugins_judge_listed( array() ) ) );
		$this->assertSame( array( 'b', 'h' ), array_keys( es_optimizer_plugins_pick( $all, 'current', 'other' ) ) );
	}

	/**
	 * Build a plugin as the page gets it.
	 *
	 * @param array<string, string|bool> $parts Parts that differ.
	 * @return array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string} Plugin.
	 */
	private static function entry( array $parts ): array {
		return array_replace( array( 'name' => 'One', 'slug' => 'one', 'active' => true, 'version' => '1.0', 'state' => 'closed', 'date' => '2021-01-30', 'reason' => 'security-issue', 'tested' => '', 'title' => '' ), $parts );
	}

	/**
	 * What the directory says is told in words.
	 *
	 * @return void
	 */
	public function test_details(): void {
		$tell = static fn ( array $parts ): string => es_optimizer_plugins_describe( self::entry( $parts ) );

		$this->assertSame( 'Closed on 2021-01-30. Reason: a security problem.', $tell( array( 'tested' => '5.0' ) ) );
		$this->assertSame( 'WordPress.org has not reviewed it yet, and gives no reason.', $tell( array( 'date' => '', 'reason' => '' ) ) );
		$this->assertSame( 'Last update on 2017-11-10. Tested up to WordPress 4.9.36.', $tell( array( 'state' => 'old', 'date' => '2017-11-10', 'reason' => '', 'tested' => '4.9.36' ) ) );
		$this->assertSame( 'Last update on 2017-11-10. WordPress.org calls it "Two". If yours is another plugin with the same folder name, this does not concern it.', $tell( array( 'state' => 'old', 'date' => '2017-11-10', 'reason' => '', 'title' => 'Two' ) ) );
		$this->assertSame(
			array(
				'Reason: its author asked for it.',
				'Reason: it broke the rules of the directory.',
				'Reason: a problem with its license or its name.',
				'Reason: WordPress now has this feature itself.',
				'Reason: it was not used.',
				'WordPress.org gives no reason.',
				'WordPress.org gives no reason.',
			),
			array_map( es_optimizer_plugins_describe_reason( ... ), array( 'author-request', 'guideline-violation', 'licensing-trademark-violation', 'merged-into-core', 'unused', 'unknown', 'some-new-reason' ) )
		);
	}

	/**
	 * Before the first check there is the button, what it sends, and no list.
	 *
	 * @return void
	 */
	public function test_section_without_a_result(): void {
		$html = $this->capture( static fn () => es_optimizer_plugins_render( null ) );

		$this->assertStringStartsWith( '<div class="es-optimizer-plugins"><h2 id="es-optimizer-plugins-title">Plugins</h2><div class="es-optimizer-support-notes"><p>WordPress.org closes plugins, ', $html );
		$this->assertStringContainsString( '<p>The plugins have not been checked in the last 30 days.</p><form method="post" action="', $html );
		$this->assertStringEndsWith( 'tab=support" style="display:inline-block;margin:0 8px 8px 0"><input type="hidden" name="_wpnonce" value="nonce-es_optimizer_support" /><input type="hidden" name="es_optimizer_support_action" value="plugins" /><input type="submit" value="Check the plugins" /></form><span class="description">This sends the folder names of your plugins to WordPress.org.</span></div>', $html );
	}

	/**
	 * The list names each plugin with its state, and the other plugins follow in closed lists.
	 *
	 * @return void
	 */
	public function test_section_with_a_list(): void {
		$plugins = array(
			'a/a.php' => self::entry( array( 'name' => 'Good', 'state' => 'current' ) ),
			'b/b.php' => self::entry( array( 'name' => 'Old <i>', 'slug' => 'old', 'state' => 'old', 'date' => '2017-11-10', 'reason' => '', 'active' => false, 'version' => '' ) ),
			'c/c.php' => self::entry( array( 'name' => 'Paid & Co', 'state' => 'other' ) ),
			'd/d.php' => self::entry( array( 'name' => 'Display Widgets', 'slug' => 'display-widgets', 'version' => '2.0<' ) ),
			'e/e.php' => self::entry( array( 'name' => 'New 1', 'state' => 'new' ) ),
			'f/f.php' => self::entry( array( 'name' => 'New 2', 'state' => 'new' ) ),
		);
		$html    = $this->capture( static fn () => es_optimizer_plugins_render( array( 'time' => 1700000000, 'plugins' => $plugins ) ) );
		$toggle  = '<button type="button" class="toggle-row"><span class="screen-reader-text">Show more details</span></button>';

		$this->assertStringContainsString( '<p>Last check: 2023-11-14 22:13.</p><form ', $html );
		$this->assertStringContainsString(
			'</span><p><strong>Added or updated after this check: New 1, New 2.</strong></p>'
			. '<p>Closed on WordPress.org: 1. Without an update for two years: 1.</p><table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-plugins-title"><thead><tr><th scope="col" class="manage-column column-plugin column-primary">Plugin</th><th scope="col" class="manage-column column-standing">State</th><th scope="col" class="manage-column column-details">Details</th><th scope="col" class="manage-column column-more">More about it</th></tr></thead><tbody>'
			. '<tr><td class="column-plugin column-primary"><strong>Display Widgets</strong><br />Version 2.0&lt;' . $toggle . '</td><td class="column-standing" data-colname="State"><strong>Closed on WordPress.org</strong></td><td class="column-details" data-colname="Details">Closed on 2021-01-30. Reason: a security problem.</td>'
			. '<td class="column-more" data-colname="More about it"><a href="https://wordpress.org/plugins/display-widgets/" target="_blank" rel="noopener noreferrer">Page on WordPress.org<span class="screen-reader-text"> Display Widgets (opens in a new tab)</span></a><br /><a href="https://www.google.com/search?q=',
			$html
		);
		$this->assertStringContainsString( '<tr><td class="column-plugin column-primary"><strong>Old &lt;i&gt;</strong><br />Version –, not active on this site' . $toggle . '</td><td class="column-standing" data-colname="State"><strong>No update for two years</strong></td>', $html );
		$this->assertMatchesRegularExpression( '/search[?]q=%22Display%20Widgets%22%20WordPress%20plugin"/', $html );
		$this->assertStringContainsString( '</tbody></table><div class="es-optimizer-support-notes"><p>If a problem is found in one of these plugins now, ', $html );
		$this->assertStringContainsString( '<p><a href="https://site.example/wp-admin/plugins.php">Open the Plugins page</a></p></div><details class="es-optimizer-result"><summary>Cannot be checked (1)</summary><p class="description">These plugins are not in the directory of WordPress.org, ', $html );
		$this->assertStringEndsWith( '</p><ul class="ul-disc"><li>Paid &amp; Co</li></ul></details><details class="es-optimizer-result"><summary>Updated in the last two years (1)</summary><ul class="ul-disc"><li>Good</li></ul></details></div>', $html );
		$this->assertStringNotContainsString( 'is closed, or had no update for two years.', $html );
		$this->assert_elements_are_closed( $html );
		$this->assert_cells_name_their_columns( $html );
	}

	/**
	 * Without a closed or abandoned plugin, one sentence takes the place of the list.
	 *
	 * @return void
	 */
	public function test_section_without_a_list(): void {
		$html = $this->capture( static fn () => es_optimizer_plugins_render( array( 'time' => 1700000000, 'plugins' => array( 'a/a.php' => self::entry( array( 'state' => 'current' ) ) ) ) ) );

		$this->assertStringEndsWith( '</span><p>None of the plugins that could be checked is closed, or had no update for two years.</p><details class="es-optimizer-result"><summary>Updated in the last two years (1)</summary><ul class="ul-disc"><li>One</li></ul></details></div>', $html );
		$this->assertStringNotContainsString( 'Added or updated', $html );
		$this->assertStringNotContainsString( '<table', $html );
	}

	/**
	 * Site Health shows the kept result, and asks nobody.
	 *
	 * @return void
	 */
	public function test_site_health_test(): void {
		$keep = function ( string $state ): void {
			$this->install( array( 'a/a.php' => array( 'Name' => 'A & <b>Co</b>', 'Version' => '1' ), 'b/b.php' => array( 'Name' => 'B', 'Version' => '1' ) ) );
			$GLOBALS['es_optimizer_test']['site_transients']['es_optimizer_plugins_check'] = array(
				'time'    => 1700000000,
				'plugins' => array_fill_keys( array( 'a/a.php', 'b/b.php' ), array( 'version' => '1', 'state' => $state, 'date' => '2021-01-30', 'reason' => 'security-issue', 'tested' => '', 'title' => '' ) ),
			);
		};

		$keep( 'current' );
		$this->assertSame(
			array(
				'label'       => 'No plugin is known to be closed or abandoned',
				'status'      => 'good',
				'badge'       => array( 'label' => 'Security', 'color' => 'blue' ),
				'description' => '<p>Site Optimizer last asked WordPress.org about your plugins on 2023-11-14 22:13. Closed on WordPress.org: 0. Without an update for two years: 0.</p>',
				'actions'     => '<p><a href="https://site.example/wp-admin/options-general.php?page=es-optimizer-settings&amp;tab=support">See the plugins, or check them again</a></p>',
				'test'        => 'es_optimizer_plugins',
			),
			es_optimizer_plugins_test()
		);

		$keep( 'closed' );
		$test = es_optimizer_plugins_test();
		$this->assertSame( array( 'Some plugins are closed or abandoned', 'critical' ), array( $test['label'], $test['status'] ) );
		$this->assertStringEndsWith( ' Closed on WordPress.org: 2. Without an update for two years: 0.</p><p>A &amp; Co, B</p>', $test['description'] );

		$keep( 'old' );
		$this->assertSame( 'recommended', es_optimizer_plugins_test()['status'] );
		$this->assertArrayNotHasKey( 'requests', $GLOBALS['es_optimizer_test'] );
	}
}
