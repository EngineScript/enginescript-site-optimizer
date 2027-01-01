<?php
/**
 * Whether WordPress.org still offers the installed plugins, and when they last had an update.
 *
 * WordPress does not say so itself: its check for updates leaves out a closed plugin without a word, as it does
 * with one that WordPress.org has never had.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Transient that keeps the result. A network shares its plugins, so its sites share the result.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_PLUGINS_TRANSIENT = 'es_optimizer_plugins_check';

/**
 * How long the result is kept: 30 days.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_PLUGINS_KEEP_SECONDS = 2592000;

/**
 * How long a plugin can be without an update before it is listed: two years.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_PLUGINS_OLD_SECONDS = 63072000;

/**
 * Address of the plugin directory's information.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_PLUGINS_URL = 'https://api.wordpress.org/plugins/info/1.2/';

/**
 * How many plugins one request asks for. The directory refuses an address that is longer than about 8 KB.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_PLUGINS_PER_REQUEST = 50;

/**
 * Get the name under which the plugin directory would have a plugin: the name of its folder.
 *
 * @since 2.8.0
 * @param string $file       Plugin file, relative to the plugins folder.
 * @param string $update_uri Where the plugin says that its updates come from, or an empty string.
 * @return string Name in the directory, or an empty string when the plugin cannot be from there.
 */
function es_optimizer_plugins_slug( string $file, string $update_uri ): string {
	$host = '' === $update_uri ? 'wordpress.org' : es_optimizer_autoload_to_string( wp_parse_url( sanitize_url( $update_uri ), PHP_URL_HOST ) );
	$slug = match ( true ) {
		// Hello Dolly comes with WordPress as a file without a folder.
		'hello.php' === $file => 'hello-dolly',
		str_contains( $file, '/' ) => strtolower( dirname( $file ) ),
		default => strtolower( basename( $file, '.php' ) ),
	};

	return in_array( strtolower( $host ), [ 'wordpress.org', 'w.org' ], true ) && 1 === preg_match( '/\A[a-z0-9-]{1,100}\z/', $slug ) ? $slug : '';
}

/**
 * List the installed plugins, also the ones that are not active, because their files are still on the server.
 *
 * @since 2.8.0
 * @return array<array-key, array{name: string, slug: string, version: string, active: bool}> Plugins by file.
 */
function es_optimizer_plugins_installed(): array {
	$plugins = [];

	foreach ( function_exists( 'get_plugins' ) ? get_plugins() : [] as $file => $data ) {
		$text = static fn ( string $field ): string => sanitize_text_field( es_optimizer_autoload_to_string( $data[ $field ] ?? '' ) );
		$file = (string) $file;

		$plugins[ $file ] = [
			'name'    => '' === $text( 'Name' ) ? $file : $text( 'Name' ),
			'slug'    => es_optimizer_plugins_slug( $file, $text( 'UpdateURI' ) ),
			'version' => $text( 'Version' ),
			'active'  => is_plugin_active( $file ),
		];
	}

	return $plugins;
}

/**
 * Ask the plugin directory of WordPress.org about plugins.
 *
 * It gets the names of their folders, and not the address of the site, which WordPress sends with its own requests.
 *
 * @since 2.8.0
 * @param array<int, string> $slugs Names in the directory.
 * @return array<array-key, mixed>|null Answers by name, or null when there is not one for each name.
 */
function es_optimizer_plugins_ask( array $slugs ): ?array {
	$unused  = array_fill_keys( [ 'sections', 'versions', 'icons', 'banners', 'ratings', 'contributors', 'tags', 'screenshots' ], 0 );
	$answers = [];

	foreach ( array_chunk( $slugs, ES_SITE_OPTIMIZER_PLUGINS_PER_REQUEST ) as $group ) {
		$query = [
			'action'  => 'plugin_information',
			'request' => [
				'slugs'  => $group,
				'fields' => $unused,
			],
		];
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get -- Its VIP replacement exists only on VIP, and the check reports a failure itself.
		$response = wp_remote_get(
			ES_SITE_OPTIMIZER_PLUGINS_URL . '?' . http_build_query( $query, '', '&' ),
			[
				// This runs only when an administrator clicks, so it may take longer than VIP's 3 seconds.
				'timeout'             => 10, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
				'redirection'         => 0,
				'limit_response_size' => 5000000,
				'user-agent'          => 'WordPress',
			]
		);
		$answer   = 200 === wp_remote_retrieve_response_code( $response ) ? es_optimizer_support_to_array( json_decode( wp_remote_retrieve_body( $response ), true ) ) : [];

		// The directory also answers for a name that it does not know. Without an answer, nothing is known.
		if ( [] !== array_diff_key( array_flip( $group ), $answer ) ) {
			return null;
		}

		$answers += $answer;
	}

	return $answers;
}

/**
 * Check whether two names can be of the same plugin.
 *
 * Another plugin can have a folder of the same name, such as one that was made for this site. Many authors write
 * a longer name into the directory than into the plugin, so the names need not be equal.
 *
 * @since 2.8.0
 * @param string $installed Name that the installed plugin gives itself.
 * @param string $listed    Name in the directory.
 * @return bool Whether one of the names contains the other, or both start with the same word of four letters or more.
 */
function es_optimizer_plugins_is_same_name( string $installed, string $listed ): bool {
	$split = static fn ( string $name ): array => array_values( array_filter( (array) preg_split( '/[^\p{L}\p{N}]+/u', strtolower( $name ) ), static fn ( mixed $word ): bool => '' !== $word && false !== $word ) );
	$one   = $split( $installed );
	$other = $split( $listed );

	if ( [] === $one || [] === $other ) {
		return false;
	}

	return ( $one[0] === $other[0] && strlen( $one[0] ) > 3 )
		|| str_contains( implode( '', $one ), implode( '', $other ) )
		|| str_contains( implode( '', $other ), implode( '', $one ) );
}

/**
 * Judge a plugin by the answer of the directory.
 *
 * @since 2.8.0
 * @param array{name: string, slug: string, version: string, active: bool} $plugin Installed plugin.
 * @param mixed                                                            $answer Answer of the directory about its folder name.
 * @param int                                                              $now    Time.
 * @return array{version: string, state: string, date: string, reason: string, tested: string, title: string} Checked version; state ('closed', 'old', 'current', or 'other' for one that is not in the directory); day of the closing or of the last update; reason of the closing; WordPress version it was last tested with; and the name in the directory when it is another one.
 */
function es_optimizer_plugins_judge( array $plugin, mixed $answer, int $now ): array {
	$answer  = es_optimizer_support_to_array( $answer );
	$text    = static fn ( string $field ): string => sanitize_text_field( html_entity_decode( es_optimizer_autoload_to_string( $answer[ $field ] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	$closed  = true === ( $answer['closed'] ?? false );
	$updated = (int) strtotime( $closed ? $text( 'closed_date' ) : $text( 'last_updated' ) );
	$state   = match ( true ) {
		$closed => 'closed',
		$updated <= 0 => 'other',
		$updated < $now - ES_SITE_OPTIMIZER_PLUGINS_OLD_SECONDS => 'old',
		default => 'current',
	};

	return [
		'version' => $plugin['version'],
		'state'   => $state,
		'date'    => $updated > 0 ? gmdate( 'Y-m-d', $updated ) : '',
		'reason'  => $closed ? $text( 'reason' ) : '',
		'tested'  => $text( 'tested' ),
		'title'   => es_optimizer_plugins_is_same_name( $plugin['name'], $text( 'name' ) ) ? '' : $text( 'name' ),
	];
}

/**
 * Check all installed plugins, and keep the result.
 *
 * @since 2.8.0
 * @param int|null $now Time, or null for the current one.
 * @return string How it went: 'plugins_checked', 'plugins_unreachable', or 'check_failed' when the result could not be kept.
 */
function es_optimizer_plugins_check( ?int $now = null ): string {
	$now     ??= time();
	$installed = es_optimizer_plugins_installed();
	$answers   = es_optimizer_plugins_ask( array_unique( array_filter( array_column( $installed, 'slug' ), static fn ( string $slug ): bool => '' !== $slug ) ) );

	if ( null === $answers ) {
		return 'plugins_unreachable';
	}

	$result = [
		'time'    => $now,
		'plugins' => array_map( static fn ( array $plugin ): array => es_optimizer_plugins_judge( $plugin, $answers[ $plugin['slug'] ] ?? null, $now ), $installed ),
	];

	// After a double click, the second request can find the same result, which WordPress does not save again.
	return set_site_transient( ES_SITE_OPTIMIZER_PLUGINS_TRANSIENT, $result, ES_SITE_OPTIMIZER_PLUGINS_KEEP_SECONDS ) || get_site_transient( ES_SITE_OPTIMIZER_PLUGINS_TRANSIENT ) === $result ? 'plugins_checked' : 'check_failed';
}

/**
 * Read the last result, for the plugins that are installed now.
 *
 * A plugin that was added or updated after the check has the state 'new'. A closed one stays closed.
 *
 * @since 2.8.0
 * @return array{time: int, plugins: array<array-key, array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string}>}|null Time and plugins by file, or null when nothing was checked in the last 30 days.
 */
function es_optimizer_plugins_get_result(): ?array {
	$kept = es_optimizer_support_to_array( get_site_transient( ES_SITE_OPTIMIZER_PLUGINS_TRANSIENT ) );

	if ( ! is_array( $kept['plugins'] ?? null ) ) {
		return null;
	}

	$known   = es_optimizer_support_to_arrays( $kept['plugins'] );
	$plugins = [];

	foreach ( es_optimizer_plugins_installed() as $file => $plugin ) {
		$text  = static fn ( string $field ): string => es_optimizer_autoload_to_string( $known[ $file ][ $field ] ?? '' );
		$valid = 'closed' === $text( 'state' ) || ( $plugin['version'] === $text( 'version' ) && in_array( $text( 'state' ), [ 'old', 'current', 'other' ], true ) );

		$plugins[ $file ] = [
			'name'    => $plugin['name'],
			'slug'    => $plugin['slug'],
			'active'  => $plugin['active'],
			'version' => $plugin['version'],
			'state'   => $valid ? $text( 'state' ) : 'new',
			'date'    => $text( 'date' ),
			'reason'  => $text( 'reason' ),
			'tested'  => $text( 'tested' ),
			'title'   => $text( 'title' ),
		];
	}

	return [
		'time'    => es_optimizer_autoload_to_int( $kept['time'] ?? 0 ),
		'plugins' => $plugins,
	];
}

/**
 * Pick the plugins that have one of some states.
 *
 * @since 2.8.0
 * @param array<array-key, array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string}> $plugins Plugins by file.
 * @param string                                                                                                                                                         ...$states States.
 * @return array<array-key, array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string}> Plugins by file.
 */
function es_optimizer_plugins_pick( array $plugins, string ...$states ): array {
	return array_filter( $plugins, static fn ( array $plugin ): bool => in_array( $plugin['state'], $states, true ) );
}

/**
 * Say how much a plugin matters.
 *
 * @since 2.8.0
 * @param array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string} $plugin Plugin.
 * @return string 'critical' when it was closed for a security problem, unless the directory has another name for it; 'recommended' when it was closed for something else, or had no update for two years; or 'good'.
 */
function es_optimizer_plugins_status( array $plugin ): string {
	return match ( true ) {
		'closed' === $plugin['state'] && 'security-issue' === $plugin['reason'] && '' === $plugin['title'] => 'critical',
		in_array( $plugin['state'], [ 'closed', 'old' ], true ) => 'recommended',
		default => 'good',
	};
}

/**
 * Get the plugins that need attention, the serious ones first, then the closed ones, and the oldest dates first among equals.
 *
 * @since 2.8.0
 * @param array<array-key, array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string}> $plugins Plugins by file.
 * @return array<int, array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string}> Plugins.
 */
function es_optimizer_plugins_get_listed( array $plugins ): array {
	$listed = es_optimizer_plugins_pick( $plugins, 'closed', 'old' );
	$ranks  = array_map( static fn ( array $plugin ): array => [ 'critical' !== es_optimizer_plugins_status( $plugin ), 'closed' !== $plugin['state'], $plugin['date'], $plugin['name'] ], $listed );

	asort( $ranks );

	return array_map( static fn ( int|string $file ): array => $listed[ $file ], array_keys( $ranks ) );
}
