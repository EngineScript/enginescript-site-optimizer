<?php
/**
 * The check for private files that visitors could download: which files it looks for, and how it asks for them.
 *
 * It looks on the disk first, and asks only for files that are there. It works like the uploads scan and shares
 * its steps: a check goes on where it stopped, and a request names a file by the ID the check gave it, never by
 * a path. What a file contains is compared, but never shown or kept: it can hold passwords.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Network option that keeps the last check. The sites of a network share their folders, so they share the result.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_EXPOSED_SCAN_OPTION = 'es_optimizer_exposed_scan';

/**
 * Bytes of an answer that are compared with the start of the file. PHP names its page with the setup within them.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_EXPOSED_READ_BYTES = 8192;

/**
 * Get the folders that are checked, each with its address. Folders in them are not entered.
 *
 * They are the one with the plugins and themes, the one of WordPress, and the main folder of the site, which is
 * another one when WordPress has a folder of its own. The inner ones come first.
 *
 * @since 2.8.0
 * @return array<string, string> Addresses with a slash at their end, by the real path of the folder.
 */
function es_optimizer_exposed_folders(): array {
	$home    = (string) realpath( get_home_path() );
	$folders = [
		es_optimizer_core_content_folder() => content_url( '/' ),
		(string) realpath( es_optimizer_autoload_constant( 'ABSPATH' ) ) => network_site_url( '/' ),
	];

	// WordPress takes the main folder of the server for that of the site when the two addresses in its settings do not fit together.
	if ( is_file( $home . '/index.php' ) ) {
		$folders += [ $home => network_home_url( '/' ) ];
	}

	return array_diff_key( $folders, [ '' => '' ] );
}

/**
 * Find the folder in which a file stands, and the address at which a visitor would ask for it.
 *
 * @since 2.8.0
 * @param string $full Full path of the file.
 * @return array{base: string, path: string, address: string} Real path of the folder, the path of the file in it, and its address; empty texts when it stands in none of the folders.
 */
function es_optimizer_exposed_place( string $full ): array {
	$folder = (string) realpath( dirname( $full ) );

	foreach ( es_optimizer_exposed_folders() as $base => $address ) {
		if ( es_optimizer_uploads_is_inside( $folder, $base ) ) {
			$path = ltrim( str_replace( DIRECTORY_SEPARATOR, '/', substr( $folder, strlen( $base ) ) ) . '/' . basename( $full ), '/' );

			return [
				'base'    => $base,
				'path'    => $path,
				'address' => $address . implode( '/', array_map( rawurlencode( ... ), explode( '/', $path ) ) ),
			];
		}
	}

	return [
		'base'    => '',
		'path'    => '',
		'address' => '',
	];
}

/**
 * Get the file to which WordPress writes errors, when the settings of the site name one.
 *
 * @since 2.8.0
 * @return string Full path, or an empty string. The usual file in wp-content is found like every other log.
 */
function es_optimizer_exposed_debug_log(): string {
	$file   = es_optimizer_autoload_constant( 'WP_DEBUG_LOG' );
	$folder = '' === $file ? '' : (string) realpath( dirname( $file ) );

	return '' === $folder ? '' : $folder . '/' . basename( $file );
}

/**
 * Check what kind of private file a file is.
 *
 * A server runs a file with an ending for program code instead of sending it. The check of the WordPress files
 * lists those, except the ones that do nothing but print the setup of PHP.
 *
 * @since 2.8.0
 * @param string $full Full path.
 * @return string 'repository', 'setup', 'settings', 'log', 'database', 'archive', 'key', or 'copy'; an empty string for any other file.
 */
function es_optimizer_exposed_judge( string $full ): string {
	$name   = strtolower( basename( $full ) );
	$ending = es_optimizer_uploads_ending( $name );

	if ( in_array( basename( dirname( $full ) ), [ '.git', '.svn' ], true ) ) {
		return 'repository';
	}

	if ( in_array( $ending, es_optimizer_uploads_endings()['server'], true ) ) {
		return es_optimizer_exposed_prints_setup( $full ) ? 'setup' : '';
	}

	$kind = es_optimizer_exposed_judge_name( $name, $ending );

	// A link leads to another place, so only its name counts.
	if ( '' !== $kind || is_link( $full ) ) {
		return $kind;
	}

	return 'private_key' === ( es_optimizer_uploads_check_contents( $full, $ending )['reason'] ?? '' ) ? 'key' : '';
}

/**
 * Check a file by its name alone.
 *
 * The names are those of the uploads scan, and some more: in these folders every archive is worth a look.
 *
 * @since 2.8.0
 * @param string $name   Lowercase file name.
 * @param string $ending Its ending, which is none for program code.
 * @return string 'settings', 'log', 'database', 'archive', 'key', or 'copy'; an empty string for any other name.
 */
function es_optimizer_exposed_judge_name( string $name, string $ending ): string {
	$packed = [ 'zip', 'tar', 'gz', 'tgz', 'bz2', 'xz', 'zst', '7z', 'rar' ];

	return match ( true ) {
		str_starts_with( $name, '.env' ), str_contains( $name, 'wp-config' ) => 'settings',
		1 === preg_match( '/\Aerror_log\b|\.log(?:\z|[.-][0-9])/', $name ) => 'log',
		// Windows keeps small copies of a folder's images in a file with an ending for databases.
		'thumbs.db' === $name => '',
		in_array( $ending, [ 'sql', 'sqlite', 'sqlite3', 'db', 'mdb', 'dump' ], true ), in_array( $ending, $packed, true ) && str_contains( $name, '.sql.' ) => 'database',
		in_array( $ending, [ ...$packed, 'wpress', 'jpa', 'daf' ], true ) => 'archive',
		in_array( $ending, [ 'p12', 'pfx', 'ppk', 'kdbx', 'htpasswd' ], true ) => 'key',
		'private' === ( es_optimizer_uploads_check_name( $name )['group'] ?? '' ) => 'copy',
		default => '',
	};
}

/**
 * Check whether a file of program code does nothing but print the setup of PHP, as people write it to look something up.
 *
 * One that holds other code too is not such a file, and the check of the WordPress files lists it.
 *
 * @since 2.8.0
 * @param string $full Full path.
 * @return bool Whether it does.
 */
function es_optimizer_exposed_prints_setup( string $full ): bool {
	$code = es_optimizer_uploads_read( $full, 0, 4096 ) ?? '';
	// A question mark in a comment could end the PHP part, and code after it would not be seen.
	$gap  = '(?:\s|/\*(?:[^*]|\*(?!/))*+\*/|(?://|\#(?!\[))[^\r\n?]*+(?:[\r\n]|\z))*+';
	$call = '(?:(?:echo|print)\b' . $gap . '|@)?phpinfo' . $gap . '\([\w\s|,-]*\)' . $gap . '(?:;|(?=\?>)|\z)' . $gap;

	return strlen( $code ) < 4096 && 1 === preg_match( '~\A(?:\xEF\xBB\xBF)?\s*<\?(?:php(?=\s)|=)' . $gap . '(?:' . $call . ')+(?:\?>\s*)?\z~i', $code );
}

/**
 * Look for private files, or go on with a check that ran out of time, and keep the result.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether to go on is the user's choice, not a mode.
 * @param bool  $go_on   Whether to go on with the last check.
 * @param float $seconds Seconds after which the request stops asking.
 * @return string How it went: 'scanned', 'scan_paused', or 'scan_failed'.
 */
function es_optimizer_exposed_scan( bool $go_on, float $seconds = ES_SITE_OPTIMIZER_UPLOADS_SCAN_SECONDS ): string {
	$start = microtime( true );
	$scan  = $go_on ? es_optimizer_exposed_get_scan() : null;

	if ( null === $scan || [] === $scan['pending'] ) {
		$scan = es_optimizer_exposed_look();
	}

	$answers = [] !== $scan['pending'] && es_optimizer_exposed_site_answers();

	while ( [] !== $scan['pending'] && microtime( true ) < $start + $seconds ) {
		[ $full ] = array_shift( $scan['pending'] );
		es_optimizer_exposed_check_file( $scan, $full, $answers );
	}

	$scan['time']     = time();
	$scan['seconds'] += microtime( true ) - $start;

	return match ( true ) {
		! es_optimizer_exposed_save_scan( $scan ) => 'scan_failed',
		[] === $scan['pending'] => 'scanned',
		default => 'scan_paused',
	};
}

/**
 * Look in the folders for private files, and note them, so that the addresses of these can be asked for.
 *
 * @since 2.8.0
 * @return array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} Check that has asked for nothing yet.
 */
function es_optimizer_exposed_look(): array {
	$scan  = es_optimizer_uploads_new_scan();
	$files = [];
	$log   = es_optimizer_exposed_debug_log();

	foreach ( array_keys( es_optimizer_exposed_folders() ) as $base ) {
		$names = es_optimizer_uploads_list_names( $base, '', '' );

		++$scan[ null === $names ? 'unread' : 'folders' ];

		// A repository is a folder, and one of its files stands for all of them.
		foreach ( [ ...( $names ?? [] ), '.git/HEAD', '.svn/wc.db' ] as $name ) {
			$full = $base . '/' . $name;

			// A file without contents tells nobody anything.
			if ( ! is_file( $full ) || 0 === filesize( $full ) ) {
				continue;
			}

			++$scan['files'];

			if ( '' !== es_optimizer_exposed_judge( $full ) ) {
				$files[] = $full;
			}
		}
	}

	if ( is_file( $log ) && filesize( $log ) > 0 ) {
		$files[] = $log;
	}

	$scan['pending'] = array_map( static fn ( string $full ): array => [ $full, '' ], array_values( array_unique( $files ) ) );

	return $scan;
}

/**
 * Check whether the site answers its own requests: ask for a file of WordPress that every browser may load.
 *
 * Without this, a firewall that turns away the server itself would make every private file look safe.
 *
 * @since 2.8.0
 * @return bool Whether the file came.
 */
function es_optimizer_exposed_site_answers(): bool {
	return in_array( es_optimizer_exposed_ask( includes_url( 'css/buttons.min.css' ) )['code'], [ 200, 206 ], true );
}

/**
 * Ask for an address of this site as a visitor would, without a login, and read the start of the answer.
 *
 * @since 2.8.0
 * @param string $address Address.
 * @return array{code: int, start: string, packed: bool} Status code, or 0 without an answer; the first bytes of what came; and whether the server calls it compressed.
 */
function es_optimizer_exposed_ask( string $address ): array {
	$response = es_optimizer_autoload_request_page(
		$address,
		[
			// A busy server can take longer than VIP's 3 seconds; this runs only when an administrator clicks.
			'timeout'             => 5.0, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
			'redirection'         => 0,
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's filter for requests to the site itself.
			'sslverify'           => (bool) apply_filters( 'https_local_ssl_verify', false ),
			'limit_response_size' => ES_SITE_OPTIMIZER_EXPOSED_READ_BYTES,
			'headers'             => [
				// Only the start is needed, also of a large archive, and not compressed.
				'Range'           => 'bytes=0-' . ( ES_SITE_OPTIMIZER_EXPOSED_READ_BYTES - 1 ),
				'Accept-Encoding' => 'identity',
				'Cache-Control'   => 'no-cache',
			],
		],
		3
	);

	return [
		'code'   => (int) wp_remote_retrieve_response_code( $response ),
		'start'  => substr( wp_remote_retrieve_body( $response ), 0, ES_SITE_OPTIMIZER_EXPOSED_READ_BYTES ),
		'packed' => '' !== wp_remote_retrieve_header( $response, 'content-encoding' ),
	];
}

/**
 * Ask for one of the noted files, and put it on the list of its result.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan    Check so far; it is changed.
 * @param string                                                                                                                                                                                                                                                                                              $full    Full path of the file.
 * @param bool                                                                                                                                                                                                                                                                                                $answers Whether the site answers its own requests.
 */
function es_optimizer_exposed_check_file( array &$scan, string $full, bool $answers ): void {
	$state  = es_optimizer_uploads_read_state( $full );
	$reason = es_optimizer_exposed_judge( $full );
	$place  = es_optimizer_exposed_place( $full );

	// The list waited in the database since the last request, so a file must still qualify.
	if ( '' === $reason && es_optimizer_exposed_debug_log() === $full ) {
		$reason = 'log';
	}

	if ( null === $state || '' === $reason || '' === $place['base'] ) {
		return;
	}

	es_optimizer_uploads_add_found( $scan, $full, es_optimizer_uploads_finding( $answers ? es_optimizer_exposed_test( $full, $place['address'], $reason ) : 'untested', $reason ), $state );
}

/**
 * Test whether a visitor gets a file.
 *
 * @since 2.8.0
 * @param string $full    Full path of the file.
 * @param string $address Its address.
 * @param string $reason  Kind of file.
 * @return string 'public', 'closed', or 'untested' when the answer says nothing.
 */
function es_optimizer_exposed_test( string $full, string $address, string $reason ): string {
	$start = es_optimizer_uploads_read( $full, 0, ES_SITE_OPTIMIZER_EXPOSED_READ_BYTES );

	if ( null === $start ) {
		return 'untested';
	}

	$answer = es_optimizer_exposed_ask( $address );
	$came   = in_array( $answer['code'], [ 200, 206 ], true );

	return match ( true ) {
		$came && es_optimizer_exposed_shows( $answer['start'], $start, $reason ) => 'public',
		// An answer that was packed on its way is not the file as it stands on the disk.
		$came => $answer['packed'] ? 'untested' : 'closed',
		// Refused or not found, but not "you ask too often".
		$answer['code'] >= 400 && $answer['code'] < 500 && 429 !== $answer['code'] => 'closed',
		// No answer, a redirect to another site, or an error of the server.
		default => 'untested',
	};
}

/**
 * Check whether an answer shows a file. Some sites answer every address with a page, so that an answer came says nothing.
 *
 * @since 2.8.0
 * @param string $answer First bytes of the answer.
 * @param string $start  First bytes of the file.
 * @param string $reason Kind of file.
 * @return bool Whether it does.
 */
function es_optimizer_exposed_shows( string $answer, string $start, string $reason ): bool {
	return match ( $reason ) {
		// The server runs this file, so its answer is what PHP prints.
		'setup' => str_contains( $answer, 'phpinfo()' ),
		// A log can have grown in the meantime.
		'log' => str_starts_with( $answer, $start ),
		default => $answer === $start,
	};
}

/**
 * Keep a check.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Check.
 * @return bool Whether it was kept.
 */
function es_optimizer_exposed_save_scan( array $scan ): bool {
	return update_site_option( ES_SITE_OPTIMIZER_EXPOSED_SCAN_OPTION, es_optimizer_uploads_pack_scan( $scan ) );
}

/**
 * Read the last check.
 *
 * @since 2.8.0
 * @return array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>}|null Check, or null when none is kept.
 */
function es_optimizer_exposed_get_scan(): ?array {
	return es_optimizer_uploads_unpack_scan( get_site_option( ES_SITE_OPTIMIZER_EXPOSED_SCAN_OPTION ) );
}

/**
 * Judge a check for Site Health and the Overview.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Check.
 * @return string 'critical' when a file is public, 'recommended' when one could not be tested, or 'good'.
 */
function es_optimizer_exposed_judge_scan( array $scan ): string {
	return match ( true ) {
		( $scan['counts']['public'] ?? 0 ) > 0 => 'critical',
		( $scan['counts']['untested'] ?? 0 ) > 0 => 'recommended',
		default => 'good',
	};
}

/**
 * Get the files of a check that may be deleted: all but the repositories, which are folders that another program needs.
 *
 * @since 2.8.0
 * @return array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> Files by ID.
 */
function es_optimizer_exposed_get_deletable(): array {
	return array_filter( es_optimizer_exposed_get_scan()['found'] ?? [], static fn ( array $file ): bool => 'repository' !== $file['reason'] );
}

/**
 * Delete listed files, and take them off the list.
 *
 * @since 2.8.0
 * @param mixed $ids Requested IDs.
 * @return array{changed: int, skipped: array<string, int>} Number of files deleted, and how many were skipped for each reason: 'unlisted', 'changed_since', or 'failed'.
 */
function es_optimizer_exposed_delete( mixed $ids ): array {
	$scan   = es_optimizer_exposed_get_scan() ?? es_optimizer_uploads_new_scan();
	$result = es_optimizer_uploads_delete_picked(
		'exposed_delete',
		$scan,
		es_optimizer_uploads_pick( $ids, es_optimizer_exposed_get_deletable() ),
		static function ( array $file ): string {
			$place        = es_optimizer_exposed_place( $file['path'] );
			$file['path'] = $place['path'];

			return es_optimizer_uploads_delete_file( $place['base'], $file );
		}
	);

	if ( $result['changed'] > 0 ) {
		es_optimizer_exposed_save_scan( $scan );
	}

	return $result;
}
