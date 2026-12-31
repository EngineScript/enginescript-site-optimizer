<?php
/**
 * Which server software the site runs on, and whether its makers still support it.
 *
 * The dates come from a list that ships with the plugin, so nothing is asked from another server.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * How long before the end of support the page says that it ends soon: 90 days.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_SUPPORT_SOON_SECONDS = 7776000;

/**
 * Check whether the current user may see the versions of the server software.
 *
 * These are the users who may see WordPress's Site Health screen: on a network, its administrators.
 *
 * @since 2.8.0
 * @return bool Whether the user may.
 */
function es_optimizer_support_available(): bool {
	return current_user_can( 'manage_options' ) && current_user_can( 'view_site_health_checks' );
}

/**
 * Read a value of unknown type, such as the answer of another plugin, as an array.
 *
 * @since 2.8.0
 * @param mixed $value Value.
 * @return array<array-key, mixed> The array, or an empty one when it is something else.
 */
function es_optimizer_support_to_array( mixed $value ): array {
	return is_array( $value ) ? $value : [];
}

/**
 * Keep the arrays of a value of unknown type.
 *
 * @since 2.8.0
 * @param mixed $value Value.
 * @return array<array-key, array<array-key, mixed>> Its arrays, with their keys.
 */
function es_optimizer_support_to_arrays( mixed $value ): array {
	return array_filter( es_optimizer_support_to_array( $value ), is_array( ... ) );
}

/**
 * Read the list of releases and the dates on which their support ends.
 *
 * @since 2.8.0
 * @param string $file Path of the list.
 * @return array{checked: string, products: array<array-key, array<array-key, array{active: string, end: string, paid: string, ended: bool}>>} Date of the list, and by product and release: the last days with changes, with fixes, and with paid fixes, and whether the support has ended on an unknown day.
 */
function es_optimizer_support_list( string $file = __DIR__ . '/data/software-support.json' ): array {
	$list = es_optimizer_support_to_array( wp_json_file_decode( $file, [ 'associative' => true ] ) );
	$read = static fn ( array $dates ): array => [
		'active' => es_optimizer_autoload_to_string( $dates['active'] ?? '' ),
		'end'    => es_optimizer_autoload_to_string( $dates['end'] ?? '' ),
		'paid'   => es_optimizer_autoload_to_string( $dates['paid'] ?? '' ),
		'ended'  => true === ( $dates['ended'] ?? false ),
	];

	return [
		'checked'  => es_optimizer_autoload_to_string( $list['checked'] ?? '' ),
		'products' => array_map( static fn ( array $releases ): array => array_map( $read, es_optimizer_support_to_arrays( $releases ) ), es_optimizer_support_to_arrays( $list['products'] ?? [] ) ),
	];
}

/**
 * Find the release that a version belongs to: 8.3.14 belongs to 8.3, and 9.4 of some systems to 9.
 *
 * @since 2.8.0
 * @param array<array-key, mixed> $releases Releases by name.
 * @param string                  $version  Version.
 * @return string Name of the release, or an empty string.
 */
function es_optimizer_support_find_release( array $releases, string $version ): string {
	$parts = explode( '.', $version );

	while ( [] !== $parts ) {
		$release = implode( '.', $parts );

		if ( isset( $releases[ $release ] ) ) {
			return $release;
		}

		array_pop( $parts );
	}

	return '';
}

/**
 * Judge the support of a version.
 *
 * @since 2.8.0
 * @param array<array-key, array{active: string, end: string, paid: string, ended: bool}> $releases Releases of the product.
 * @param string                                                                          $version  Version, or an empty string when the server does not tell it.
 * @param bool                                                                            $packaged Whether the version comes from the packages of the server's system.
 * @param int                                                                             $now      Time.
 * @return array{state: string, active: string, end: string, paid: string} State ('hidden', 'new', 'unlisted', 'ended', 'packaged', 'soon', 'fixes', or 'supported') and the last days of support.
 */
function es_optimizer_support_judge( array $releases, string $version, bool $packaged, int $now ): array {
	$release = es_optimizer_support_find_release( $releases, $version );
	$dates   = $releases[ $release ] ?? [
		'active' => '',
		'end'    => '',
		'paid'   => '',
		'ended'  => false,
	];
	// Without a date, no end is known.
	$end   = '' === $dates['end'] ? '9999-12-31' : $dates['end'];
	$today = gmdate( 'Y-m-d', $now );
	$soon  = gmdate( 'Y-m-d', $now + ES_SITE_OPTIMIZER_SUPPORT_SOON_SECONDS );
	$ended = $dates['ended'] || $end < $today;
	$state = match ( true ) {
		'' === $version => 'hidden',
		'' === $release => es_optimizer_support_is_newer( $releases, $version ) ? 'new' : 'unlisted',
		$ended && $packaged => 'packaged',
		$ended => 'ended',
		$end <= $soon => 'soon',
		'' !== $dates['active'] && $dates['active'] < $today => 'fixes',
		default => 'supported',
	};

	return [
		'state'  => $state,
		'active' => $dates['active'],
		'end'    => $dates['end'],
		'paid'   => $dates['paid'],
	];
}

/**
 * Check whether a version is newer than every release on the list.
 *
 * @since 2.8.0
 * @param array<array-key, mixed> $releases Releases by name.
 * @param string                  $version  Version.
 * @return bool Whether it is; false when the list has no release of the product.
 */
function es_optimizer_support_is_newer( array $releases, string $version ): bool {
	return [] !== $releases && [] === array_filter( array_map( strval( ... ), array_keys( $releases ) ), static fn ( string $release ): bool => version_compare( $release, $version, '>=' ) );
}

/**
 * Read which software the site runs on.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") WordPress keeps its object cache there.
 * @return array<string, array{product: string, label: string, version: string, packaged: bool}> Software by its part ('php', 'database', 'server', 'cache', 'system'): its name on the list or an empty string, its name to show, its version or an empty string, and whether it comes from the packages of the server's system.
 */
function es_optimizer_support_read_software(): array {
	$database = es_optimizer_autoload_db();
	$cache    = wp_using_ext_object_cache() ? es_optimizer_support_read_cache( $GLOBALS['wp_object_cache'] ?? null ) : null;

	return array_filter(
		[
			'php'      => es_optimizer_support_software( 'php', 'PHP', PHP_VERSION ),
			'database' => es_optimizer_support_read_database( null === $database ? '' : $database->db_server_info(), es_optimizer_autoload_constant( 'DB_ENGINE' ) ),
			'server'   => es_optimizer_support_read_server( es_optimizer_support_server_text() ),
			'cache'    => $cache,
			'system'   => es_optimizer_support_read_system( es_optimizer_support_system_text() ),
		],
		static fn ( ?array $software ): bool => null !== $software
	);
}

/**
 * Describe a piece of software by the text in which it tells its version.
 *
 * @since 2.8.0
 * @param string $product Name on the list, or an empty string.
 * @param string $label   Name to show.
 * @param string $text    Text that starts with the version.
 * @return array{product: string, label: string, version: string, packaged: bool} Software.
 */
function es_optimizer_support_software( string $product, string $label, string $text ): array {
	return [
		'product'  => $product,
		'label'    => $label,
		'version'  => 1 === preg_match( '/\A[0-9]+(?:\.[0-9]+)*/', $text, $match ) ? $match[0] : '',
		// The package archives of MariaDB and of PHP's own maintainer name the system too, but follow the makers' dates.
		'packaged' => 1 === preg_match( '/ubuntu|deb[0-9]|\.el[0-9]|\((?:debian|red hat|centos|almalinux|rocky)/i', $text ) && 1 !== preg_match( '/maria~|sury/i', $text ),
	];
}

/**
 * Read which database the site uses.
 *
 * @since 2.8.0
 * @param string $info   What the database server says about itself, such as "10.11.6-MariaDB-0+deb12u1".
 * @param string $engine Value of DB_ENGINE, by which a site says that it uses SQLite.
 * @return array{product: string, label: string, version: string, packaged: bool} Database.
 */
function es_optimizer_support_read_database( string $info, string $engine ): array {
	if ( 'sqlite' === strtolower( $engine ) ) {
		return es_optimizer_support_software( '', 'SQLite', '' );
	}

	// MariaDB 10 puts "5.5.5-" before its version for old clients.
	return false === stripos( $info, 'mariadb' )
		? es_optimizer_support_software( 'mysql', 'MySQL', $info )
		: es_optimizer_support_software( 'mariadb', 'MariaDB', (string) preg_replace( '/\A5\.5\.5-/', '', $info ) );
}

/**
 * Read what the web server says about itself.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") The web server hands its name to PHP this way.
 * @return string Text such as "nginx/1.30.9", or an empty string.
 */
function es_optimizer_support_server_text(): string {
	return isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( es_optimizer_autoload_to_string( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by sanitize_text_field() after the conversion to text.
}

/**
 * Read which web server hands the requests to PHP.
 *
 * @since 2.8.0
 * @param string $text Its name, with its version when it tells it.
 * @return array{product: string, label: string, version: string, packaged: bool} Web server.
 */
function es_optimizer_support_read_server( string $text ): array {
	[ $name, $version ] = array_pad( explode( '/', $text, 2 ), 2, '' );
	// Without a version, "Apache (Debian)" is possible too.
	$name = (string) preg_replace( '/\s*\(.*/', '', $name );

	return match ( strtolower( $name ) ) {
		'nginx' => es_optimizer_support_software( 'nginx', 'nginx', $version ),
		'apache' => es_optimizer_support_software( 'apache-http-server', 'Apache HTTP Server', $version ),
		'' => es_optimizer_support_software( '', __( 'Web server', 'enginescript-site-optimizer' ), '' ),
		default => es_optimizer_support_software( '', $name, ltrim( $version, 'v' ) ),
	};
}

/**
 * Read what the server's operating system says about itself.
 *
 * @since 2.8.0
 * @param string $file Path of its release file.
 * @return string Contents of the file, or an empty string when there is none or PHP may not read it.
 */
function es_optimizer_support_system_text( string $file = '/etc/os-release' ): string {
	// With this setting, PHP may read only the folders it names, and even asking for another file gives a warning.
	if ( '' !== (string) ini_get( 'open_basedir' ) || ! is_readable( $file ) ) {
		return '';
	}

	return (string) file_get_contents( $file, false, null, 0, 10000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- A small local file.
}

/**
 * Read which operating system the server has.
 *
 * @since 2.8.0
 * @param string $text Contents of its release file: lines such as ID=debian and VERSION_ID="13".
 * @return array{product: string, label: string, version: string, packaged: bool} System.
 */
function es_optimizer_support_read_system( string $text ): array {
	preg_match_all( '/^(ID|NAME|VERSION_ID)=["\']?([^"\'\r\n]*)/m', $text, $lines, PREG_SET_ORDER );
	$parts = array_column( $lines, 2, 1 ) + [
		'ID'         => '',
		'NAME'       => '',
		'VERSION_ID' => '',
	];

	$product = match ( $parts['ID'] ) {
		'ubuntu', 'debian', 'almalinux', 'rhel', 'fedora' => $parts['ID'],
		'centos' => str_contains( $parts['NAME'], 'Stream' ) ? 'centos-stream' : 'centos',
		'rocky' => 'rocky-linux',
		'ol' => 'oracle-linux',
		'amzn' => 'amazon-linux',
		'opensuse-leap' => 'opensuse',
		'alpine' => 'alpine-linux',
		default => '',
	};

	return es_optimizer_support_software( $product, '' === $parts['NAME'] ? __( 'Operating system', 'enginescript-site-optimizer' ) : $parts['NAME'], $parts['VERSION_ID'] );
}

/**
 * Read which cache server the site's object cache uses.
 *
 * @since 2.8.0
 * @param mixed $object_cache The object cache of WordPress, as another plugin replaced it.
 * @return array{product: string, label: string, version: string, packaged: bool} Cache server; without a version when the object cache does not give access to it.
 */
function es_optimizer_support_read_cache( mixed $object_cache ): array {
	$unknown = es_optimizer_support_software( '', __( 'Object cache server', 'enginescript-site-optimizer' ), '' );

	try {
		foreach ( es_optimizer_support_cache_clients( $object_cache ) as $client ) {
			$found = es_optimizer_support_ask_cache( $client );

			if ( null !== $found ) {
				return $found;
			}
		}
	} catch ( Throwable ) {
		// The connection failed, or the client works in another way.
		return $unknown;
	}

	return $unknown;
}

/**
 * Get the connections that the object cache gives access to.
 *
 * The plugins that replace the object cache of WordPress offer them under these names.
 *
 * @since 2.8.0
 * @param mixed $object_cache Object cache.
 * @return array<int, object> Clients of a cache server.
 */
function es_optimizer_support_cache_clients( mixed $object_cache ): array {
	if ( ! is_object( $object_cache ) ) {
		return [];
	}

	$public  = get_object_vars( $object_cache );
	$clients = [ $public['redis'] ?? null, $public['m'] ?? null ];

	$ask = static function ( string $method ) use ( $object_cache ): mixed {
		$callback = [ $object_cache, $method ];

		// Only the last of the three takes an argument: the name of the group of keys.
		return method_exists( $object_cache, $method ) && is_callable( $callback ) ? $callback( 'default' ) : null;
	};

	return array_values( array_filter( array_merge( $clients, array_map( $ask, [ 'redis_instance', 'connection', 'get_mc' ] ) ), is_object( ... ) ) );
}

/**
 * Ask a cache server for its version.
 *
 * @since 2.8.0
 * @param object $client Client that is connected to it.
 * @return array{product: string, label: string, version: string, packaged: bool}|null Cache server, or null when the client cannot ask.
 */
function es_optimizer_support_ask_cache( object $client ): ?array {
	if ( is_callable( [ $client, 'info' ] ) ) {
		$info = es_optimizer_support_to_array( $client->info( 'server' ) );
		// One of the two common clients answers with sections.
		$info   = is_array( $info['Server'] ?? null ) ? $info['Server'] : $info;
		$valkey = es_optimizer_autoload_to_string( $info['valkey_version'] ?? '' );

		// Valkey also names the version of Redis it stands in for.
		return '' === $valkey
			? es_optimizer_support_software( 'redis', 'Redis', es_optimizer_autoload_to_string( $info['redis_version'] ?? '' ) )
			: es_optimizer_support_software( 'valkey', 'Valkey', $valkey );
	}

	if ( is_callable( [ $client, 'getVersion' ] ) ) {
		// One of the two common clients answers with the version of each server.
		$versions = array_map( es_optimizer_autoload_to_string( ... ), array_values( (array) $client->getVersion() ) );

		return es_optimizer_support_software( 'memcached', 'Memcached', $versions[0] ?? '' );
	}

	return null;
}

/**
 * Check the software of this site against the list.
 *
 * @since 2.8.0
 * @param int $now Time.
 * @return array{checked: string, software: array<string, array{product: string, label: string, version: string, packaged: bool, state: string, active: string, end: string, paid: string}>} Date of the list, and the software by its part.
 */
function es_optimizer_support_check( int $now ): array {
	$list = es_optimizer_support_list();

	return [
		'checked'  => $list['checked'],
		'software' => array_map(
			static fn ( array $software ): array => $software + es_optimizer_support_judge( $list['products'][ $software['product'] ] ?? [], $software['version'], $software['packaged'], $now ),
			es_optimizer_support_read_software()
		),
	];
}
