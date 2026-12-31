<?php
/**
 * Tests for the software support check: the list of dates, the judgment, and which software the server has.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/support.php with the shipped list and made-up releases.
 */
final class SupportTest extends EsOptimizerTestCase {

	/**
	 * Midday of 1 January 2027.
	 */
	private const NOW = 1798804800;

	/**
	 * Remove the database and the object cache of the test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $GLOBALS['wp_object_cache'], $_SERVER['SERVER_SOFTWARE'] );
		parent::tearDown();
	}

	/**
	 * Only a user who may manage the options and see Site Health sees the versions.
	 *
	 * @return void
	 */
	public function test_who_may_see_the_versions(): void {
		foreach ( array(
			array( array( 'manage_options', 'view_site_health_checks' ), true ),
			array( array( 'manage_options' ), false ),
			array( array( 'view_site_health_checks' ), false ),
			array( array(), false ),
		) as [ $capabilities, $expected ] ) {
			$GLOBALS['es_optimizer_test']['capabilities'] = $capabilities;
			$this->assertSame( $expected, es_optimizer_support_available() );
		}
	}

	/**
	 * The shipped list has a date, and for each product at least one release that has dates or has ended.
	 *
	 * @return void
	 */
	public function test_the_shipped_list(): void {
		$list = es_optimizer_support_list();

		$this->assertMatchesRegularExpression( '/\A20[0-9]{2}-[0-9]{2}-[0-9]{2}\z/', $list['checked'] );
		$this->assertCount( 20, $list['products'] );

		foreach ( $list['products'] as $product => $releases ) {
			$this->assertNotEmpty( $releases, (string) $product );

			foreach ( $releases as $release => $dates ) {
				$this->assertMatchesRegularExpression( '/\A[0-9]+(\.[0-9]+){0,2}\z/', (string) $release );
				$this->assertSame( array( 'active', 'end', 'paid', 'ended' ), array_keys( $dates ) );

				foreach ( array( 'active', 'end', 'paid' ) as $field ) {
					$this->assertMatchesRegularExpression( '/\A([0-9]{4}-[0-9]{2}-[0-9]{2})?\z/', $dates[ $field ] );
				}
			}
		}

		// The end dates of these releases are past and do not change.
		$this->assertSame( '2023-11-26', $list['products']['php']['8.0']['end'] );
		$this->assertFalse( $list['products']['php']['8.0']['ended'] );
		$this->assertSame( '', $list['products']['php']['8.0']['paid'] );
	}

	/**
	 * Every field of a release is read; a field with a value of another type counts as missing.
	 *
	 * @return void
	 */
	public function test_fields_of_the_list(): void {
		$file = (string) tempnam( sys_get_temp_dir(), 'esl' );
		file_put_contents( $file, (string) json_encode( array( 'checked' => '2027-01-01', 'products' => array( 'a' => array( '2' => array( 'active' => '2028-01-01', 'end' => '2029-01-01', 'paid' => '2030-01-01' ), '1' => array( 'ended' => true ), '0' => 'text' ), 'b' => 'text' ) ) ) );
		$list = es_optimizer_support_list( $file );
		file_put_contents( $file, 'text' );
		$none = es_optimizer_support_list( $file );
		// nosemgrep: php.lang.security.unlink-use.unlink-use
		unlink( $file );

		$this->assertSame(
			array(
				'checked'  => '2027-01-01',
				'products' => array(
					'a' => array(
						2 => array( 'active' => '2028-01-01', 'end' => '2029-01-01', 'paid' => '2030-01-01', 'ended' => false ),
						1 => array( 'active' => '', 'end' => '', 'paid' => '', 'ended' => true ),
					),
				),
			),
			$list
		);
		$this->assertSame( array( 'checked' => '', 'products' => array() ), $none );
	}

	/**
	 * The file that names the system is read up to a limit; without one, nothing is known.
	 *
	 * @return void
	 */
	public function test_system_text(): void {
		$file = (string) tempnam( sys_get_temp_dir(), 'esl' );
		$text = 'ID=debian' . str_repeat( ' ', 9991 );
		file_put_contents( $file, $text . 'more' );
		$read = es_optimizer_support_system_text( $file );
		// nosemgrep: php.lang.security.unlink-use.unlink-use
		unlink( $file );

		$this->assertSame( $text, $read );
		$this->assertSame( '', es_optimizer_support_system_text( $file ) );
	}

	/**
	 * A version belongs to the longest release name that it starts with, part by part.
	 *
	 * @return void
	 */
	public function test_find_release(): void {
		$releases = array( '8.3' => 1, '8' => 1, '10.11' => 1, '3.20' => 1, '2023' => 1 );

		foreach ( array(
			'8.3.14'    => '8.3',
			'8.3'       => '8.3',
			'8.30.1'    => '8',
			'9.1'       => '',
			'10.1.48'   => '',
			'10.11.6'   => '10.11',
			'2023'      => '2023',
			'2023.4.1'  => '2023',
			''          => '',
		) as $version => $release ) {
			$this->assertSame( $release, es_optimizer_support_find_release( $releases, (string) $version ), (string) $version );
		}
	}

	/**
	 * Versions with their state on the day of the test.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: string}> Version, whether it is packaged, and state.
	 */
	public static function states(): array {
		return array(
			'not told'                          => array( '', false, 'hidden' ),
			'not told, packaged'                => array( '', true, 'hidden' ),
			'newer than the list'               => array( '10.0.1', false, 'new' ),
			'older than the list'               => array( '1.0', false, 'unlisted' ),
			'between two releases'              => array( '6.5', false, 'unlisted' ),
			'ended yesterday'                   => array( '5.1', false, 'ended' ),
			'ended yesterday, packaged'         => array( '5.1.2', true, 'packaged' ),
			'ended on an unknown day'           => array( '4.0', false, 'ended' ),
			'ended on an unknown day, packaged' => array( '4.0', true, 'packaged' ),
			'ends today'                        => array( '5.2', false, 'soon' ),
			'ends today, packaged'              => array( '5.2', true, 'soon' ),
			'ends in 90 days'                   => array( '5.3', false, 'soon' ),
			'ends in 91 days'                   => array( '5.4', false, 'supported' ),
			'fixes since today'                 => array( '6.0', false, 'fixes' ),
			'changes until today'               => array( '6.1', false, 'supported' ),
			'no dates'                          => array( '9.0', false, 'supported' ),
			'fixes without an end'              => array( '7.0', false, 'fixes' ),
		);
	}

	/**
	 * Each version gets its state, and the dates of its release.
	 *
	 * @param string $version  Version.
	 * @param bool   $packaged Whether it comes from the system's packages.
	 * @param string $state    Expected state.
	 * @return void
	 */
	#[DataProvider( 'states' )]
	public function test_judge( string $version, bool $packaged, string $state ): void {
		$release  = static fn ( string $active, string $end, bool $ended = false ): array => array(
			'active' => $active,
			'end'    => $end,
			'paid'   => '2040-01-01',
			'ended'  => $ended,
		);
		$releases = array(
			'9.0' => $release( '', '' ),
			'7.0' => $release( '2026-01-01', '' ),
			'6.1' => $release( '2027-01-01', '2030-01-01' ),
			'6.0' => $release( '2026-12-31', '2030-01-01' ),
			'5.4' => $release( '', '2027-04-02' ),
			'5.3' => $release( '', '2027-04-01' ),
			'5.2' => $release( '', '2027-01-01' ),
			'5.1' => $release( '', '2026-12-31' ),
			'4.0' => $release( '', '', true ),
		);
		$result   = es_optimizer_support_judge( $releases, $version, $packaged, self::NOW );
		$dates    = $releases[ es_optimizer_support_find_release( $releases, $version ) ] ?? array( 'active' => '', 'end' => '', 'paid' => '' );

		$this->assertSame( array( 'state' => $state, 'active' => $dates['active'], 'end' => $dates['end'], 'paid' => $dates['paid'] ), $result );
	}

	/**
	 * Nothing is said about the age of a version whose product is not on the list.
	 *
	 * @return void
	 */
	public function test_judge_without_releases(): void {
		$this->assertSame( 'unlisted', es_optimizer_support_judge( array(), '2.0', false, self::NOW )['state'] );
		$this->assertFalse( es_optimizer_support_is_newer( array( '2.0' => 1 ), '2.0' ) );
		$this->assertTrue( es_optimizer_support_is_newer( array( '2.0' => 1, '1.0' => 1 ), '2.0.1' ) );
	}

	/**
	 * What programs say about themselves, and what is read from it.
	 *
	 * @return array<string, array{0: Closure(): array<string, mixed>, 1: array{0: string, 1: string, 2: string, 3: bool}}> Reader, and the expected product, label, version, and origin.
	 */
	public static function programs(): array {
		$database = static fn ( string $info, string $engine = '' ): Closure => static fn (): array => es_optimizer_support_read_database( $info, $engine );
		$server   = static fn ( string $text ): Closure => static fn (): array => es_optimizer_support_read_server( $text );
		$system   = static fn ( string $text ): Closure => static fn (): array => es_optimizer_support_read_system( $text );
		$software = static fn ( string $text ): Closure => static fn (): array => es_optimizer_support_software( 'x', 'X', $text );

		return array(
			'PHP of a maintainer'       => array( $software( '8.3.6-1+0~20250101.1+ubuntu24.04.1~1.gbp1234+sury' ), array( 'x', 'X', '8.3.6', false ) ),
			'PHP of Ubuntu'             => array( $software( '8.3.6-0ubuntu0.24.04.5' ), array( 'x', 'X', '8.3.6', true ) ),
			'version with letters'      => array( $software( 'v8.3' ), array( 'x', 'X', '', false ) ),
			'MySQL'                     => array( $database( '8.4.3' ), array( 'mysql', 'MySQL', '8.4.3', false ) ),
			'MySQL of Ubuntu'           => array( $database( '8.0.40-0ubuntu0.24.04.1' ), array( 'mysql', 'MySQL', '8.0.40', true ) ),
			'MariaDB'                   => array( $database( '11.8.3-MariaDB-log' ), array( 'mariadb', 'MariaDB', '11.8.3', false ) ),
			'MariaDB of its makers'     => array( $database( '5.5.5-10.6.20-MariaDB-1:10.6.20+maria~ubu2204' ), array( 'mariadb', 'MariaDB', '10.6.20', false ) ),
			'MariaDB of Debian'         => array( $database( '5.5.5-10.11.6-MariaDB-0+deb12u1' ), array( 'mariadb', 'MariaDB', '10.11.6', true ) ),
			'MariaDB of Red Hat'        => array( $database( '10.5.27-MariaDB-1.el9_5' ), array( 'mariadb', 'MariaDB', '10.5.27', true ) ),
			'MySQL 5.5.5 itself'        => array( $database( '5.5.5-m3' ), array( 'mysql', 'MySQL', '5.5.5', false ) ),
			'SQLite'                    => array( $database( '8.0.38', 'SQLite' ), array( '', 'SQLite', '', false ) ),
			'no database'               => array( $database( '' ), array( 'mysql', 'MySQL', '', false ) ),
			'nginx'                     => array( $server( 'nginx/1.30.9' ), array( 'nginx', 'nginx', '1.30.9', false ) ),
			'nginx of Ubuntu'           => array( $server( 'nginx/1.24.0 (Ubuntu)' ), array( 'nginx', 'nginx', '1.24.0', true ) ),
			'nginx without a version'   => array( $server( 'nginx' ), array( 'nginx', 'nginx', '', false ) ),
			'Apache of Debian'          => array( $server( 'Apache/2.4.62 (Debian) OpenSSL/3.0.15' ), array( 'apache-http-server', 'Apache HTTP Server', '2.4.62', true ) ),
			'Apache without a version'  => array( $server( 'Apache (Debian)' ), array( 'apache-http-server', 'Apache HTTP Server', '', false ) ),
			'LiteSpeed'                 => array( $server( 'LiteSpeed' ), array( '', 'LiteSpeed', '', false ) ),
			'Caddy'                     => array( $server( 'Caddy/v2.8.4' ), array( '', 'Caddy', '2.8.4', false ) ),
			'unnamed web server'        => array( $server( '' ), array( '', 'Web server', '', false ) ),
			'Ubuntu'                    => array( $system( "PRETTY_NAME=\"Ubuntu 24.04.1 LTS\"\nNAME=\"Ubuntu\"\nVERSION_ID=\"24.04\"\nID=ubuntu\nID_LIKE=debian\n" ), array( 'ubuntu', 'Ubuntu', '24.04', false ) ),
			'Debian'                    => array( $system( "NAME=\"Debian GNU/Linux\"\r\nVERSION_ID='13'\r\nID=debian\r\n" ), array( 'debian', 'Debian GNU/Linux', '13', false ) ),
			'AlmaLinux'                 => array( $system( "NAME=AlmaLinux\nVERSION_ID=9.4\nID=almalinux" ), array( 'almalinux', 'AlmaLinux', '9.4', false ) ),
			'Rocky Linux'               => array( $system( "NAME=\"Rocky Linux\"\nVERSION_ID=\"9.4\"\nID=\"rocky\"" ), array( 'rocky-linux', 'Rocky Linux', '9.4', false ) ),
			'Red Hat'                   => array( $system( "NAME=\"Red Hat Enterprise Linux\"\nVERSION_ID=\"9.4\"\nID=\"rhel\"" ), array( 'rhel', 'Red Hat Enterprise Linux', '9.4', false ) ),
			'CentOS'                    => array( $system( "NAME=\"CentOS Linux\"\nVERSION_ID=\"7\"\nID=\"centos\"" ), array( 'centos', 'CentOS Linux', '7', false ) ),
			'CentOS Stream'             => array( $system( "NAME=\"CentOS Stream\"\nVERSION_ID=\"9\"\nID=\"centos\"" ), array( 'centos-stream', 'CentOS Stream', '9', false ) ),
			'Oracle Linux'              => array( $system( "NAME=\"Oracle Linux Server\"\nVERSION_ID=\"9.4\"\nID=\"ol\"" ), array( 'oracle-linux', 'Oracle Linux Server', '9.4', false ) ),
			'Amazon Linux'              => array( $system( "NAME=\"Amazon Linux\"\nVERSION_ID=\"2023\"\nID=\"amzn\"" ), array( 'amazon-linux', 'Amazon Linux', '2023', false ) ),
			'Fedora'                    => array( $system( "NAME=\"Fedora Linux\"\nVERSION_ID=41\nID=fedora" ), array( 'fedora', 'Fedora Linux', '41', false ) ),
			'openSUSE'                  => array( $system( "NAME=\"openSUSE Leap\"\nVERSION_ID=\"15.6\"\nID=\"opensuse-leap\"" ), array( 'opensuse', 'openSUSE Leap', '15.6', false ) ),
			'Alpine Linux'              => array( $system( "NAME=\"Alpine Linux\"\nID=alpine\nVERSION_ID=3.20.3" ), array( 'alpine-linux', 'Alpine Linux', '3.20.3', false ) ),
			'system without a version'  => array( $system( "NAME=\"Arch Linux\"\nID=arch\n" ), array( '', 'Arch Linux', '', false ) ),
			'unknown system'            => array( $system( '' ), array( '', 'Operating system', '', false ) ),
		);
	}

	/**
	 * Each program is recognized by what it says about itself.
	 *
	 * @param Closure                                         $read     Reader.
	 * @param array{0: string, 1: string, 2: string, 3: bool} $expected Expected product, label, version, and origin.
	 * @return void
	 */
	#[DataProvider( 'programs' )]
	public function test_programs( Closure $read, array $expected ): void {
		$this->assertSame( array_combine( array( 'product', 'label', 'version', 'packaged' ), $expected ), $read() );
	}

	/**
	 * Build a client of Redis.
	 *
	 * @param mixed $info What the server says about itself, or 'down'.
	 * @return object Client.
	 */
	private static function redis_client( mixed $info ): object {
		return new class( $info ) {
			/**
			 * Keep the answer.
			 *
			 * @param mixed $info Answer.
			 */
			public function __construct( private mixed $info ) {
			}

			/**
			 * Answer as a client of Redis does.
			 *
			 * @param string $section Section.
			 * @return mixed Answer.
			 * @throws RuntimeException When there is no connection.
			 */
			public function info( string $section ): mixed {
				if ( 'server' !== $section || 'down' === $this->info ) {
					throw new RuntimeException( 'No connection.' );
				}

				return $this->info;
			}
		};
	}

	/**
	 * Build a client of Memcached.
	 *
	 * @param mixed $version What it answers when it is asked for the version.
	 * @return object Client.
	 */
	private static function memcached_client( mixed $version ): object {
		return new class( $version ) {
			/**
			 * Keep the answer.
			 *
			 * @param mixed $version Answer.
			 */
			public function __construct( private mixed $version ) {
			}

			/**
			 * Answer as a client of Memcached does.
			 *
			 * @return mixed Answer.
			 */
			public function getVersion(): mixed { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- The name that the PHP extensions use.
				return $this->version;
			}
		};
	}

	/**
	 * Object caches of other plugins, with the cache server that is found through them.
	 *
	 * @return array<string, array{0: mixed, 1: array{0: string, 1: string, 2: string}}> Object cache, and the expected product, label, and version.
	 */
	public static function caches(): array {
		$client  = self::redis_client( ... );
		$memory  = self::memcached_client( ... );
		$method  = static fn ( object $client ): object => new class( $client ) {
			/**
			 * Keep the client.
			 *
			 * @param object $client Client.
			 */
			public function __construct( private object $client ) {
			}

			/**
			 * Give access to the client.
			 *
			 * @return object Client.
			 */
			public function redis_instance(): object {
				return $this->client;
			}
		};
		$bucket  = static fn ( object $client ): object => new class( $client ) {
			/**
			 * Keep the client.
			 *
			 * @param object $client Client.
			 */
			public function __construct( private object $client ) {
			}

			/**
			 * Give access to the client of a group.
			 *
			 * @param string $group Group.
			 * @return object|null Client.
			 */
			public function get_mc( string $group ): ?object {
				return 'default' === $group ? $this->client : null;
			}
		};
		$hidden  = new class() {
			/**
			 * Not public, so not asked.
			 *
			 * @var int
			 */
			protected int $redis = 1;

			/**
			 * Not public either.
			 *
			 * @return object Client.
			 */
			private function connection(): object {
				throw new LogicException( 'Called.' );
			}
		};
		$both    = new class( $client( array( 'redis_version' => '7.4.1' ) ) ) {
			/**
			 * Keep the client.
			 *
			 * @param object $redis Client.
			 */
			public function __construct( public object $redis ) {
			}

			/**
			 * Not public, so not asked, although the field is.
			 *
			 * @return object Client.
			 */
			private function connection(): object {
				throw new LogicException( 'Called.' );
			}
		};
		$unknown = array( '', 'Object cache server', '' );

		return array(
			'Redis in a public field'      => array( (object) array( 'redis' => $client( array( 'redis_version' => '7.4.1' ) ) ), array( 'redis', 'Redis', '7.4.1' ) ),
			'answer with sections'         => array( (object) array( 'redis' => $client( array( 'Server' => array( 'redis_version' => '7.2.0' ) ) ) ), array( 'redis', 'Redis', '7.2.0' ) ),
			'Valkey'                       => array( $method( $client( array( 'redis_version' => '7.2.4', 'valkey_version' => '8.0.1' ) ) ), array( 'valkey', 'Valkey', '8.0.1' ) ),
			'answer that is not a list'    => array( $method( $client( false ) ), array( 'redis', 'Redis', '' ) ),
			'no connection'                => array( $method( $client( 'down' ) ), $unknown ),
			'Memcached in a public field'  => array( (object) array( 'm' => $memory( array( 'a:11211' => '1.6.31', 'b:11211' => '1.5.0' ) ) ), array( 'memcached', 'Memcached', '1.6.31' ) ),
			'Memcached by its group'       => array( $bucket( $memory( '1.6.9' ) ), array( 'memcached', 'Memcached', '1.6.9' ) ),
			'Memcached without a version'  => array( $bucket( $memory( array() ) ), array( 'memcached', 'Memcached', '' ) ),
			'client that cannot be asked'  => array( (object) array( 'redis' => new stdClass() ), $unknown ),
			'second client answers'        => array( (object) array( 'redis' => new stdClass(), 'm' => $memory( '1.6.9' ) ), array( 'memcached', 'Memcached', '1.6.9' ) ),
			'field that is no client'      => array( (object) array( 'redis' => 'text' ), $unknown ),
			'nothing public'               => array( $hidden, $unknown ),
			'field public, method not'     => array( $both, array( 'redis', 'Redis', '7.4.1' ) ),
			'no object cache'              => array( null, $unknown ),
		);
	}

	/**
	 * The cache server is asked through the object cache, and a failure of it stops nothing.
	 *
	 * @param mixed                                  $cache    Object cache.
	 * @param array{0: string, 1: string, 2: string} $expected Expected product, label, and version.
	 * @return void
	 */
	#[DataProvider( 'caches' )]
	public function test_caches( mixed $cache, array $expected ): void {
		$this->assertSame( array_combine( array( 'product', 'label', 'version', 'packaged' ), array( ...$expected, false ) ), es_optimizer_support_read_cache( $cache ) );
	}

	/**
	 * The software of the site is read in order; an object cache is listed only when the site has a persistent one.
	 *
	 * @return void
	 */
	public function test_read_software(): void {
		$GLOBALS['wpdb']              = new wpdb();
		$GLOBALS['wpdb']->server_info = '11.4.4-MariaDB';
		$_SERVER['SERVER_SOFTWARE']   = "<b>nginx</b>/1.27.3\n";
		$software                     = es_optimizer_support_read_software();

		$this->assertSame( array( 'php', 'database', 'server', 'system' ), array_keys( $software ) );
		$this->assertSame( array( 'php', 'PHP' ), array( $software['php']['product'], $software['php']['label'] ) );
		$this->assertStringStartsWith( $software['php']['version'], PHP_VERSION );
		$this->assertSame( PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION, $software['php']['version'] );
		$this->assertSame( array( 'mariadb', '11.4.4' ), array( $software['database']['product'], $software['database']['version'] ) );
		$this->assertSame( array( 'nginx', '1.27.3' ), array( $software['server']['product'], $software['server']['version'] ) );

		$GLOBALS['es_optimizer_test']['object_cache'] = true;
		$this->assertSame( array( 'php', 'database', 'server', 'cache', 'system' ), array_keys( es_optimizer_support_read_software() ) );

		unset( $GLOBALS['wpdb'], $_SERVER['SERVER_SOFTWARE'] );
		$software = es_optimizer_support_read_software();
		$this->assertSame( '', $software['database']['version'] );
		$this->assertSame( 'Web server', $software['server']['label'] );
	}

	/**
	 * The check joins each program with the judgment of its version by the shipped list.
	 *
	 * @return void
	 */
	public function test_check(): void {
		$GLOBALS['wpdb']              = new wpdb();
		$GLOBALS['wpdb']->server_info = '10.3.39-MariaDB';
		$check                        = es_optimizer_support_check( self::NOW );

		$this->assertSame( es_optimizer_support_list()['checked'], $check['checked'] );
		$this->assertSame( array( 'product', 'label', 'version', 'packaged', 'state', 'active', 'end', 'paid' ), array_keys( $check['software']['database'] ) );
		$this->assertSame( array( 'ended', '2023-05-25' ), array( $check['software']['database']['state'], $check['software']['database']['end'] ) );
		$this->assertSame( 'hidden', $check['software']['server']['state'] );
		$this->assertContains( $check['software']['php']['state'], array( 'supported', 'fixes', 'soon', 'ended', 'packaged', 'new' ) );
	}
}
