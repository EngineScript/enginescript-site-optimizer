<?php
/**
 * The scan of the uploads folder for files that do not belong there, and their deletion.
 *
 * A scan goes on where it stopped when one request is not enough. A file is deleted only when the last
 * scan listed it and it has not changed since: a request names it by the ID the scan gave it, never by a path.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Transient that keeps the last scan.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_UPLOADS_SCAN_TRANSIENT = 'es_optimizer_uploads_scan';

/**
 * Seconds for which a scan is kept.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_UPLOADS_KEEP_SECONDS = 86400;

/**
 * Seconds after which a request stops scanning. The next one goes on from there.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_UPLOADS_SCAN_SECONDS = 15.0;

/**
 * Files kept at most for each group. Further ones are only counted.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_UPLOADS_MAX_FOUND = 500;

/**
 * Files that one request deletes at most: one page of the list.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_UPLOADS_MAX_DELETE = 100;

/**
 * Check whether the current user may scan the uploads folder.
 *
 * On a network, a harmful file in one site's folder is a danger to every site, so it is the network administrator's work.
 *
 * @since 2.8.0
 * @return bool Whether the user may.
 */
function es_optimizer_uploads_available(): bool {
	return is_multisite() ? current_user_can( 'manage_network_options' ) : current_user_can( 'manage_options' );
}

/**
 * Find the uploads folder.
 *
 * @since 2.8.0
 * @return array{path: string, problem: string} Real path without a slash at its end, and an empty string; or an empty path and why it cannot be scanned: 'remote', 'missing', or 'holds_site'.
 */
function es_optimizer_uploads_folder(): array {
	$folder = es_optimizer_autoload_to_string( wp_get_upload_dir()['basedir'] );
	// A filter may have emptied the path, and realpath() takes an empty one for the current folder.
	$path = '' === $folder || str_contains( $folder, '://' ) ? false : realpath( $folder );

	$problem = match ( true ) {
		str_contains( $folder, '://' ) => 'remote',
		false === $path || ! is_dir( $path ) => 'missing',
		es_optimizer_uploads_holds_any( $path, array_map( es_optimizer_autoload_constant( ... ), [ 'ABSPATH', 'WP_CONTENT_DIR', 'WP_PLUGIN_DIR' ] ) ) => 'holds_site',
		default => '',
	};

	return [
		'path'    => '' === $problem ? (string) $path : '',
		'problem' => $problem,
	];
}

/**
 * Check whether a folder holds one of the given ones, such as the folder of the plugins, whose PHP files belong there.
 *
 * @since 2.8.0
 * @param string             $path    Real path.
 * @param array<int, string> $folders Paths of the other folders.
 * @return bool Whether one of them is this folder or stands in it.
 */
function es_optimizer_uploads_holds_any( string $path, array $folders ): bool {
	return [] !== array_filter( $folders, static fn ( string $folder ): bool => es_optimizer_uploads_is_inside( (string) realpath( $folder ), $path ) );
}

/**
 * Check whether a path is a folder or stands in it.
 *
 * @since 2.8.0
 * @param string $path   Real path.
 * @param string $folder Real path of the folder.
 * @return bool Whether it is.
 */
function es_optimizer_uploads_is_inside( string $path, string $folder ): bool {
	return '' !== $folder && str_starts_with( rtrim( $path, '/\\' ) . DIRECTORY_SEPARATOR, rtrim( $folder, '/\\' ) . DIRECTORY_SEPARATOR );
}

/**
 * Scan the uploads folder, or go on with a scan that ran out of time, and keep the result.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether to go on is the user's choice, not a mode.
 * @param bool  $go_on   Whether to go on with the last scan.
 * @param float $seconds Seconds after which the request stops scanning.
 * @return bool|null Whether the scan is finished, or null when it could not start or be kept.
 */
function es_optimizer_uploads_scan( bool $go_on, float $seconds = ES_SITE_OPTIMIZER_UPLOADS_SCAN_SECONDS ): ?bool {
	$base  = es_optimizer_uploads_folder()['path'];
	$start = microtime( true );
	$scan  = $go_on ? es_optimizer_uploads_get_scan() : null;

	if ( '' === $base ) {
		return null;
	}

	$scan ??= es_optimizer_uploads_new_scan();

	while ( [] !== $scan['pending'] && microtime( true ) < $start + $seconds ) {
		[ $folder, $after ] = array_pop( $scan['pending'] );
		es_optimizer_uploads_scan_folder( $scan, $base, $folder, $after, $start + $seconds );
	}

	$scan['time']     = time();
	$scan['seconds'] += microtime( true ) - $start;

	return es_optimizer_uploads_save_scan( $scan ) ? [] === $scan['pending'] : null;
}

/**
 * Get a scan that has not started.
 *
 * @since 2.8.0
 * @return array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} Scan.
 */
function es_optimizer_uploads_new_scan(): array {
	return [
		'time'    => 0,
		'seconds' => 0.0,
		'files'   => 0,
		'folders' => 0,
		'links'   => 0,
		'unread'  => 0,
		'pending' => [ [ '', '' ] ],
		'counts'  => [],
		'found'   => [],
	];
}

/**
 * Scan the files of one folder, and note its subfolders for later.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan so far; it is changed.
 * @param string                                                                                                                                                                                                                                                                                              $base     Real path of the uploads folder.
 * @param string                                                                                                                                                                                                                                                                                              $folder   Path of the folder in it; an empty string for the uploads folder itself.
 * @param string                                                                                                                                                                                                                                                                                              $after    Name after which to go on, or an empty string to start.
 * @param float                                                                                                                                                                                                                                                                                               $deadline Time at which to stop.
 */
function es_optimizer_uploads_scan_folder( array &$scan, string $base, string $folder, string $after, float $deadline ): void {
	$names = es_optimizer_uploads_list_names( $base, $folder, $after );

	if ( null === $names ) {
		++$scan['unread'];

		return;
	}

	$scan['folders'] += '' === $after ? 1 : 0;

	foreach ( $names as $name ) {
		es_optimizer_uploads_scan_entry( $scan, $base, '' === $folder ? $name : $folder . '/' . $name, $name );

		if ( microtime( true ) >= $deadline ) {
			$scan['pending'][] = [ $folder, $name ];

			return;
		}
	}
}

/**
 * List the names in a folder that have not been checked yet, in their order.
 *
 * @since 2.8.0
 * @param string $base   Real path of the uploads folder.
 * @param string $folder Path of the folder in it; an empty string for the uploads folder itself.
 * @param string $after  Name after which to go on, or an empty string for all.
 * @return array<int, string>|null Names, or null when the folder cannot be read.
 */
function es_optimizer_uploads_list_names( string $base, string $folder, string $after ): ?array {
	$path  = '' === $folder ? $base : $base . '/' . $folder;
	$names = is_dir( $path ) && is_readable( $path ) ? scandir( $path ) : false;
	// A network keeps the uploads of its other sites in this folder. Each site has its own page.
	$skipped = '' === $folder && is_multisite() ? [ '.', '..', 'sites' ] : [ '.', '..' ];

	return false === $names ? null : array_values( array_filter( $names, static fn ( string $name ): bool => ! in_array( $name, $skipped, true ) && strcmp( $name, $after ) > 0 ) );
}

/**
 * Check one entry of a folder.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan so far; it is changed.
 * @param string                                                                                                                                                                                                                                                                                              $base Real path of the uploads folder.
 * @param string                                                                                                                                                                                                                                                                                              $path Path of the entry in it.
 * @param string                                                                                                                                                                                                                                                                                              $name Name of the entry.
 */
function es_optimizer_uploads_scan_entry( array &$scan, string $base, string $path, string $name ): void {
	$full = $base . '/' . $path;

	if ( is_dir( $full ) ) {
		// A linked folder is not scanned: it may lead to the rest of the site, or back to itself.
		if ( is_link( $full ) ) {
			++$scan['links'];

			return;
		}

		$scan['pending'][] = [ $path, '' ];

		return;
	}

	$state = es_optimizer_uploads_read_state( $full );

	if ( null === $state || ( ! is_link( $full ) && ! is_readable( $full ) ) ) {
		++$scan['unread'];
	}

	++$scan['files'];
	$found = es_optimizer_uploads_check_file( $full, $name );

	if ( null !== $found && null !== $state ) {
		es_optimizer_uploads_add_found( $scan, $path, $found, $state );
	}
}

/**
 * Put a file on the list of its group, or only count it when the list is full.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan so far; it is changed.
 * @param string                                                                                                                                                                                                                                                                                              $path  Path of the file.
 * @param array{group: string, reason: string, offset: int}                                                                                                                                                                                                                                                   $found Group of the list, why the file is on it, and where in the file the reason stands.
 * @param array{size: int, modified: int, changed: int}                                                                                                                                                                                                                                                       $state Size and dates of the file.
 */
function es_optimizer_uploads_add_found( array &$scan, string $path, array $found, array $state ): void {
	$group                    = $found['group'];
	$scan['counts'][ $group ] = ( $scan['counts'][ $group ] ?? 0 ) + 1;

	if ( $scan['counts'][ $group ] <= ES_SITE_OPTIMIZER_UPLOADS_MAX_FOUND ) {
		$scan['found'][ es_optimizer_uploads_id( $path ) ] = [ 'path' => $path ] + $found + $state;
	}
}

/**
 * Get the ID by which a request names a file.
 *
 * @since 2.8.0
 * @param string $path Path in the uploads folder.
 * @return string ID of 21 characters; its first one is a letter, so that PHP keeps it as text in an array.
 */
function es_optimizer_uploads_id( string $path ): string {
	return 'f' . substr( hash( 'sha256', $path ), 0, 20 );
}

/**
 * Read the size and dates of a file, or of a link itself.
 *
 * @since 2.8.0
 * @param string $full Full path.
 * @return array{size: int, modified: int, changed: int}|null Size, time of the last change to its contents, and time of the last change to its entry on the disk; null when there is no such file.
 */
function es_optimizer_uploads_read_state( string $full ): ?array {
	$state = is_link( $full ) || is_file( $full ) ? lstat( $full ) : false;

	return false === $state ? null : [
		'size'     => $state['size'],
		'modified' => $state['mtime'],
		'changed'  => $state['ctime'],
	];
}

/**
 * Keep a scan.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan.
 * @return bool Whether it was kept.
 */
function es_optimizer_uploads_save_scan( array $scan ): bool {
	return set_transient( ES_SITE_OPTIMIZER_UPLOADS_SCAN_TRANSIENT, es_optimizer_uploads_pack_scan( $scan ), ES_SITE_OPTIMIZER_UPLOADS_KEEP_SECONDS );
}

/**
 * Prepare a scan for the database.
 *
 * File names can hold bytes that are not UTF-8, which the database refuses, so paths are kept encoded.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan.
 * @return array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} Scan with encoded paths.
 */
function es_optimizer_uploads_pack_scan( array $scan ): array {
	$scan['pending'] = array_map( static fn ( array $entry ): array => array_map( rawurlencode( ... ), $entry ), $scan['pending'] );
	$scan['found']   = array_map( static fn ( array $file ): array => [ 'path' => rawurlencode( $file['path'] ) ] + $file, $scan['found'] );

	return $scan;
}

/**
 * Read the last scan.
 *
 * @since 2.8.0
 * @return array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>}|null Scan, or null when none is kept.
 */
function es_optimizer_uploads_get_scan(): ?array {
	return es_optimizer_uploads_unpack_scan( get_transient( ES_SITE_OPTIMIZER_UPLOADS_SCAN_TRANSIENT ) );
}

/**
 * Read a scan as it came from the database.
 *
 * @since 2.8.0
 * @param mixed $kept Scan as it was kept.
 * @return array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>}|null Scan, or null when it is none.
 */
function es_optimizer_uploads_unpack_scan( mixed $kept ): ?array {
	if ( ! is_array( $kept ) || ! is_array( $kept['found'] ?? null ) || ! is_array( $kept['pending'] ?? null ) || ! is_array( $kept['counts'] ?? null ) ) {
		return null;
	}

	$scan = es_optimizer_uploads_new_scan();

	foreach ( [ 'time', 'files', 'folders', 'links', 'unread' ] as $number ) {
		$scan[ $number ] = es_optimizer_autoload_to_int( $kept[ $number ] ?? 0 );
	}

	$scan['seconds'] = is_float( $kept['seconds'] ?? null ) ? $kept['seconds'] : 0.0;
	$scan['pending'] = [];

	foreach ( array_map( es_optimizer_autoload_to_int( ... ), $kept['counts'] ) as $group => $count ) {
		$scan['counts'][ (string) $group ] = $count;
	}

	foreach ( array_filter( $kept['pending'], is_array( ... ) ) as $entry ) {
		$scan['pending'][] = [ rawurldecode( es_optimizer_autoload_to_string( $entry[0] ?? '' ) ), rawurldecode( es_optimizer_autoload_to_string( $entry[1] ?? '' ) ) ];
	}

	$scan['found'] = es_optimizer_uploads_read_found( $kept['found'] );

	return $scan;
}

/**
 * Read the files of a scan that was kept.
 *
 * @since 2.8.0
 * @param array<array-key, mixed> $kept Files as they were kept.
 * @return array<string, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> Files by ID.
 */
function es_optimizer_uploads_read_found( array $kept ): array {
	$found = [];

	foreach ( array_filter( $kept, is_array( ... ) ) as $file ) {
		$path = rawurldecode( es_optimizer_autoload_to_string( $file['path'] ?? '' ) );

		$found[ es_optimizer_uploads_id( $path ) ] = [
			'path'     => $path,
			'group'    => es_optimizer_autoload_to_string( $file['group'] ?? '' ),
			'reason'   => es_optimizer_autoload_to_string( $file['reason'] ?? '' ),
			'offset'   => es_optimizer_autoload_to_int( $file['offset'] ?? 0 ),
			'size'     => es_optimizer_autoload_to_int( $file['size'] ?? 0 ),
			'modified' => es_optimizer_autoload_to_int( $file['modified'] ?? 0 ),
			'changed'  => es_optimizer_autoload_to_int( $file['changed'] ?? 0 ),
		];
	}

	return $found;
}

/**
 * Pick the listed files that a request names.
 *
 * @since 2.8.0
 * @param mixed                                                                                                                     $ids   Requested IDs.
 * @param array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> $found Files that the last scan listed.
 * @return array{files: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>, unknown: int} The files by ID, at most 100, and how many entries were not listed or over that limit.
 */
function es_optimizer_uploads_pick( mixed $ids, array $found ): array {
	$ids   = is_array( $ids ) ? array_unique( array_filter( $ids, is_string( ... ) ) ) : [];
	$files = array_slice( array_intersect_key( $found, array_flip( $ids ) ), 0, ES_SITE_OPTIMIZER_UPLOADS_MAX_DELETE );

	return [
		'files'   => $files,
		'unknown' => count( $ids ) - count( $files ),
	];
}

/**
 * Delete listed files, and take them off the list.
 *
 * @since 2.8.0
 * @param mixed $ids Requested IDs.
 * @return array{changed: int, skipped: array<string, int>} Number of files deleted, and how many were skipped for each reason: 'unlisted', 'changed_since', or 'failed'.
 */
function es_optimizer_uploads_delete( mixed $ids ): array {
	$base   = es_optimizer_uploads_folder()['path'];
	$scan   = es_optimizer_uploads_get_scan() ?? es_optimizer_uploads_new_scan();
	$result = es_optimizer_uploads_delete_picked( 'uploads_delete', $scan, es_optimizer_uploads_pick( $ids, $scan['found'] ), static fn ( array $file ): string => es_optimizer_uploads_delete_file( $base, $file ) );

	if ( $result['changed'] > 0 ) {
		es_optimizer_uploads_save_scan( $scan );
	}

	return $result;
}

/**
 * Delete the picked files of a scan, take them off its list, and note them in the history.
 *
 * @since 2.8.0
 * @param string                                                                                                                                                                                                                                                                                              $action What the history calls it.
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan   Scan; it is changed.
 * @param array{files: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>, unknown: int}                                                                                                                                               $picked Files by ID, and how many entries were not listed.
 * @param Closure                                                                                                                                                                                                                                                                                             $delete Deletes one file, and returns an empty string or why it was skipped.
 * @phpstan-param Closure(array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}): string $delete
 * @return array{changed: int, skipped: array<string, int>} Number of files deleted, and how many were skipped for each reason: 'unlisted', 'changed_since', or 'failed'.
 */
function es_optimizer_uploads_delete_picked( string $action, array &$scan, array $picked, Closure $delete ): array {
	$reasons = array_fill( 0, $picked['unknown'], 'unlisted' );
	$deleted = [];

	foreach ( $picked['files'] as $id => $file ) {
		$reason = $delete( $file );

		if ( '' !== $reason ) {
			$reasons[] = $reason;
			continue;
		}

		$deleted[]                        = $file['path'];
		$scan['counts'][ $file['group'] ] = max( 0, ( $scan['counts'][ $file['group'] ] ?? 0 ) - 1 );
		unset( $scan['found'][ $id ] );
	}

	es_optimizer_history_add( $action, $deleted );

	return [
		'changed' => count( $deleted ),
		'skipped' => array_count_values( $reasons ),
	];
}

/**
 * Delete one listed file, when it is still the one that the scan saw.
 *
 * @since 2.8.0
 * @param string                                                                                                  $base Real path of the folder that was scanned.
 * @param array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int} $file Listed file.
 * @return string Empty when the file is gone, or why it was skipped: 'changed_since' or 'failed'.
 */
function es_optimizer_uploads_delete_file( string $base, array $file ): string {
	$full = es_optimizer_uploads_locate( $base, $file );

	if ( null === $full ) {
		return 'changed_since';
	}

	wp_delete_file( $full );
	clearstatcache( true, $full );

	return is_link( $full ) || file_exists( $full ) ? 'failed' : '';
}

/**
 * Find a listed file on the disk, when it is still the one that the scan saw.
 *
 * @since 2.8.0
 * @param string                                                                                                  $base Real path of the folder that was scanned.
 * @param array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int} $file Listed file.
 * @return string|null Full path, or null when the file is gone, has changed, or no longer stands in that folder.
 */
function es_optimizer_uploads_locate( string $base, array $file ): ?string {
	$full = $base . '/' . $file['path'];

	clearstatcache( true, $full );

	// A folder on the way may have become a link to another place since the scan.
	if ( '' === $base || ! es_optimizer_uploads_is_inside( (string) realpath( dirname( $full ) ), $base ) ) {
		return null;
	}

	$state = es_optimizer_uploads_read_state( $full );

	return array_intersect_key( $file, $state ?? [] ) === $state ? $full : null;
}
