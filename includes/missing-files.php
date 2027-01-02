<?php
/**
 * Missing files: entries of the Media Library whose file is no longer on the server.
 *
 * This file reads the Media Library, looks for the file of each entry and for its smaller versions, and keeps the scan.
 * Nothing here changes an entry or a file.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Option that keeps the last scan. It is not loaded on other pages.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION = 'es_optimizer_missing_scan';

/**
 * Most entries a scan keeps for each of its two lists.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_MISSING_MAX_FOUND = 1000;

/**
 * Fewest missing files that can mean that the whole uploads folder is missing.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_MISSING_MANY = 3;

/**
 * Get a scan that has read nothing yet.
 *
 * @since 2.8.0
 * @return array{time: int, seconds: float, after: int, is_done: bool, entries: int, elsewhere: int, gone: int, files: int, sizes: int, lists: array{files: array<string, int>, sizes: array<string, int>}} Scan.
 */
function es_optimizer_missing_new_scan(): array {
	return [
		'time'      => 0,
		'seconds'   => 0.0,
		'after'     => 0,
		'is_done'   => false,
		'entries'   => 0,
		'elsewhere' => 0,
		'gone'      => 0,
		'files'     => 0,
		'sizes'     => 0,
		'lists'     => [
			'files' => [],
			'sizes' => [],
		],
	];
}

/**
 * Look for entries whose file is missing, or go on with a scan that ran out of time, and keep the result.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether to go on is the user's choice, not a mode.
 * @param bool  $go_on   Whether to go on with the last scan.
 * @param float $seconds Seconds after which the request begins nothing new.
 * @return string How it went: 'scanned', 'scan_paused', or 'scan_failed'.
 */
function es_optimizer_missing_scan( bool $go_on, float $seconds = ES_SITE_OPTIMIZER_IMAGES_SCAN_SECONDS ): string {
	$start  = microtime( true );
	$folder = es_optimizer_autoload_to_string( wp_get_upload_dir()['basedir'] );
	$scan   = $go_on ? es_optimizer_missing_get_scan() : null;

	if ( null === $scan || $scan['is_done'] ) {
		$scan = es_optimizer_missing_new_scan();
	}

	do {
		$rows = es_optimizer_images_list_next( $scan['after'], [] );

		es_optimizer_missing_note_all( $scan, $rows ?? [], $folder, $start + $seconds );

		$scan['is_done'] = [] === $rows;
	} while ( null !== $rows && [] !== $rows && microtime( true ) < $start + $seconds );

	$scan['time']     = time();
	$scan['seconds'] += microtime( true ) - $start;
	$is_kept          = update_option( ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION, $scan, false );

	return match ( true ) {
		null === $rows, ! $is_kept => 'scan_failed',
		$scan['is_done'] => 'scanned',
		default => 'scan_paused',
	};
}

/**
 * Read the last scan.
 *
 * @since 2.8.0
 * @return array{time: int, seconds: float, after: int, is_done: bool, entries: int, elsewhere: int, gone: int, files: int, sizes: int, lists: array{files: array<string, int>, sizes: array<string, int>}}|null Scan, or null when none is kept.
 */
function es_optimizer_missing_get_scan(): ?array {
	$kept = get_option( ES_SITE_OPTIMIZER_MISSING_SCAN_OPTION );

	if ( ! is_array( $kept ) || ! is_array( $kept['lists'] ?? null ) ) {
		return null;
	}

	$scan = es_optimizer_missing_new_scan();

	foreach ( [ 'time', 'after', 'entries', 'elsewhere', 'gone', 'files', 'sizes' ] as $number ) {
		$scan[ $number ] = es_optimizer_autoload_to_int( $kept[ $number ] ?? 0 );
	}

	$scan['seconds'] = is_float( $kept['seconds'] ?? null ) ? $kept['seconds'] : 0.0;
	$scan['is_done'] = true === ( $kept['is_done'] ?? false );

	foreach ( [ 'files', 'sizes' ] as $list ) {
		foreach ( array_map( es_optimizer_autoload_to_int( ... ), es_optimizer_support_to_array( $kept['lists'][ $list ] ?? [] ) ) as $key => $entry_id ) {
			$scan['lists'][ $list ][ (string) $key ] = $entry_id;
		}
	}

	return $scan;
}

/**
 * Look for the files of entries one after the other, and note the result in the scan.
 *
 * At least one entry is read, however little time is left, so each click gets further.
 *
 * WordPress is asked about each file that is not in the uploads folder, and reads and keeps the whole entry for it. For a
 * site whose files are all missing or all in outside storage, the entries are therefore read together, and not kept.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, entries: int, elsewhere: int, gone: int, files: int, sizes: int, lists: array{files: array<string, int>, sizes: array<string, int>}} $scan     Scan so far; it is changed.
 * @param array<int, array{file: string, mime: string, meta: array<array-key, mixed>}>                                                                                                                     $entries  Entries by ID.
 * @param string                                                                                                                                                                                           $folder   Uploads folder.
 * @param float                                                                                                                                                                                            $deadline Time at which to stop.
 */
function es_optimizer_missing_note_all( array &$scan, array $entries, string $folder, float $deadline ): void {
	$away = array_filter( $entries, static fn ( array $entry ): bool => ! is_file( es_optimizer_images_locate( $folder, $entry['file'] ) ) );

	if ( [] !== $away ) {
		_prime_post_caches( array_keys( $away ), false );
	}

	foreach ( $entries as $entry_id => $entry ) {
		es_optimizer_missing_note( $scan, $entry_id, $entry['file'], es_optimizer_missing_judge( $entry_id, $entry, $folder )['state'] );

		$scan['after'] = $entry_id;

		if ( microtime( true ) >= $deadline ) {
			break;
		}
	}

	if ( [] !== $away && wp_cache_supports( 'flush_runtime' ) ) {
		wp_cache_flush_runtime();
	}
}

/**
 * Note the state of an entry in the scan.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, entries: int, elsewhere: int, gone: int, files: int, sizes: int, lists: array{files: array<string, int>, sizes: array<string, int>}} $scan     Scan so far; it is changed.
 * @param int                                                                                                                                                                                              $entry_id ID of the entry.
 * @param string                                                                                                                                                                                           $file     Its file below the uploads folder.
 * @param string                                                                                                                                                                                           $state    Its state.
 */
function es_optimizer_missing_note( array &$scan, int $entry_id, string $file, string $state ): void {
	// Plugins for several languages have an entry of the same file for each language.
	$key = '' === $file ? 'entry-' . $entry_id : substr( hash( 'sha256', $file ), 0, 16 );

	++$scan['entries'];
	$scan['elsewhere'] += 'elsewhere' === $state ? 1 : 0;
	$scan['gone']      += 'files' === $state ? 1 : 0;

	if ( ! in_array( $state, [ 'files', 'sizes' ], true ) || isset( $scan['lists'][ $state ][ $key ] ) ) {
		return;
	}

	++$scan[ $state ];

	if ( count( $scan['lists'][ $state ] ) < ES_SITE_OPTIMIZER_MISSING_MAX_FOUND ) {
		$scan['lists'][ $state ][ $key ] = $entry_id;
	}
}

/**
 * Find out whether the file of an entry is there, and its smaller versions.
 *
 * @since 2.8.0
 * @param int                                                              $entry_id ID of the entry.
 * @param array{file: string, mime: string, meta: array<array-key, mixed>} $entry    Entry.
 * @param string                                                           $folder   Uploads folder.
 * @return array{state: string, path: string, versions: int, missing: array<int, string>, original: string} State: 'there', 'files' when the file itself is missing, 'sizes' when only smaller versions are, or 'elsewhere' for a file on another server. Then where the file should be, how many smaller versions it should have, the names of the missing ones, and the name of the original when it is there.
 */
function es_optimizer_missing_judge( int $entry_id, array $entry, string $folder ): array {
	[ $state, $path ] = es_optimizer_missing_find( $entry_id, $entry['file'], $folder );

	$parent   = dirname( $path );
	$versions = 'elsewhere' === $state ? [] : es_optimizer_missing_list_versions( $entry['meta'], $parent );
	$missing  = array_keys( array_filter( $versions, static fn ( string $version ): bool => ! is_file( $version ) ) );
	$original = es_optimizer_autoload_to_string( $entry['meta']['original_image'] ?? '' );

	return [
		'state'    => 'there' === $state && [] !== $missing ? 'sizes' : $state,
		'path'     => $path,
		'versions' => count( $versions ),
		'missing'  => $missing,
		'original' => '' !== $original && is_file( es_optimizer_images_locate( $parent, $original ) ) ? $original : '',
	];
}

/**
 * Look for the file of an entry.
 *
 * Most files are in the uploads folder. Only for the others is WordPress asked, and with it the plugins that keep files in
 * another place.
 *
 * @since 2.8.0
 * @param int    $entry_id ID of the entry.
 * @param string $file     Its file below the uploads folder, as WordPress has stored it.
 * @param string $folder   Uploads folder.
 * @return array{0: string, 1: string} State: 'there', 'files', or 'elsewhere'. Then the full path, or an empty string.
 */
function es_optimizer_missing_find( int $entry_id, string $file, string $folder ): array {
	$path = es_optimizer_images_locate( $folder, $file );

	if ( '' !== $path && is_file( $path ) ) {
		return [ 'there', $path ];
	}

	$named = es_optimizer_autoload_to_string( get_attached_file( $entry_id ) );

	return match ( true ) {
		// A path such as s3://bucket/photo.jpg, or the address of a file that was never on this server.
		str_contains( $named, '://' ) => [ 'elsewhere', $named ],
		'' !== $named && is_file( $named ) => [ 'there', $named ],
		es_optimizer_missing_is_own_address( es_optimizer_autoload_to_string( wp_get_attachment_url( $entry_id ) ) ) => [ 'files', '' === $named ? $path : $named ],
		default => [ 'elsewhere', $named ],
	};
}

/**
 * Check whether an address is on this site, and not on the server of a storage service.
 *
 * @since 2.8.0
 * @param string $url Address, or an empty string.
 * @return bool Whether it is; an address without a host is.
 */
function es_optimizer_missing_is_own_address( string $url ): bool {
	$get_host = static fn ( string $address ): string => strtolower( es_optimizer_autoload_to_string( wp_parse_url( $address, PHP_URL_HOST ) ) );
	$uploads  = es_optimizer_autoload_to_string( wp_get_upload_dir()['baseurl'] );

	return in_array( $get_host( $url ), [ '', $get_host( $uploads ), $get_host( home_url() ), $get_host( site_url() ) ], true );
}

/**
 * List the smaller versions that WordPress has made of a file, such as its thumbnail.
 *
 * @since 2.8.0
 * @param array<array-key, mixed> $meta   What WordPress has stored about the entry.
 * @param string                  $folder Folder of the file.
 * @return array<string, string> Full paths by name. Several sizes can have the same file.
 */
function es_optimizer_missing_list_versions( array $meta, string $folder ): array {
	$versions = [];

	foreach ( es_optimizer_support_to_arrays( $meta['sizes'] ?? [] ) as $size ) {
		$name              = es_optimizer_autoload_to_string( $size['file'] ?? '' );
		$versions[ $name ] = es_optimizer_images_locate( $folder, $name );
	}

	return array_filter( $versions, static fn ( string $path ): bool => '' !== $path );
}

/**
 * Check whether so many files are missing that the uploads folder itself is probably the problem.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, entries: int, elsewhere: int, gone: int, files: int, sizes: int, lists: array{files: array<string, int>, sizes: array<string, int>}} $scan Scan.
 * @return bool Whether at least half of the files that should be on this server are missing.
 */
function es_optimizer_missing_is_folder_gone( array $scan ): bool {
	return $scan['gone'] >= ES_SITE_OPTIMIZER_MISSING_MANY && 2 * $scan['gone'] >= $scan['entries'] - $scan['elsewhere'];
}
