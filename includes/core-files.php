<?php
/**
 * The comparison of the installed WordPress files with the official list for their version, and the deletion of unknown files.
 *
 * It works like the uploads scan and shares its steps: a scan goes on where it stopped, and a request names a
 * file by the ID the scan gave it, never by a path. Only files that are not part of WordPress can be deleted.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Network option that keeps the last scan. A network has one WordPress, so its sites share the result.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_CORE_SCAN_OPTION = 'es_optimizer_core_scan';

/**
 * Address of the official list of files and their MD5 sums.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_CORE_LIST_URL = 'https://api.wordpress.org/core/checksums/1.0/';

/**
 * Check whether unknown files may be deleted: a site can forbid all changes to its files.
 *
 * @since 2.8.0
 * @return bool Whether they may.
 */
function es_optimizer_core_may_delete(): bool {
	return wp_is_file_mod_allowed( 'es_optimizer_delete_unknown_files' );
}

/**
 * Get the version and the language of the installed WordPress package.
 *
 * The language is the one the package was made for, not the one the site is shown in: some of its files differ.
 *
 * @since 2.8.0
 * @return array{version: string, locale: string} Version and language code.
 */
function es_optimizer_core_release(): array {
	global $wp_local_package;

	$locale = es_optimizer_autoload_to_string( $wp_local_package );

	return [
		'version' => wp_get_wp_version(),
		'locale'  => '' === $locale ? 'en_US' : $locale,
	];
}

/**
 * Download the official list of files.
 *
 * WordPress's own function for this falls back to a connection that is not encrypted, where a list could be
 * replaced on its way. It also tells WordPress.org the address of the site.
 *
 * @since 2.8.0
 * @param array{version: string, locale: string} $release Version and language.
 * @return array<string, string>|string MD5 sums by path, or why there is no list: 'unreachable' or 'no_list'.
 */
function es_optimizer_core_fetch_list( array $release ): array|string {
	// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get -- Its VIP replacement exists only on VIP, and the check reports a failure itself.
	$response = wp_remote_get(
		ES_SITE_OPTIMIZER_CORE_LIST_URL . '?' . http_build_query( $release, '', '&' ),
		[
			// The list is long, and this runs only when an administrator clicks, so it may take longer than VIP's 3 seconds.
			'timeout'             => 10, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
			'redirection'         => 0,
			'limit_response_size' => 5000000,
			'user-agent'          => 'WordPress',
		]
	);

	if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return 'unreachable';
	}

	$sums = es_optimizer_core_read_list( json_decode( wp_remote_retrieve_body( $response ), true ) );

	return isset( $sums['wp-includes/version.php'] ) ? $sums : 'no_list';
}

/**
 * Read the list from the answer of WordPress.org.
 *
 * The files in wp-content are left out: these are the plugins and themes that come with WordPress, which are
 * updated and deleted on their own.
 *
 * @since 2.8.0
 * @param mixed $answer Answer.
 * @return array<string, string> MD5 sums by path.
 */
function es_optimizer_core_read_list( mixed $answer ): array {
	$sums = [];

	foreach ( array_filter( es_optimizer_support_to_array( es_optimizer_support_to_array( $answer )['checksums'] ?? null ), is_string( ... ) ) as $path => $sum ) {
		if ( is_string( $path ) && ! str_starts_with( $path, 'wp-content/' ) && ! in_array( '..', explode( '/', $path ), true ) ) {
			$sums[ $path ] = $sum;
		}
	}

	return $sums;
}

/**
 * Compare the files, or go on with a scan that ran out of time, and keep the result.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether to go on is the user's choice, not a mode.
 * @param bool  $go_on   Whether to go on with the last scan.
 * @param float $seconds Seconds after which the request stops scanning.
 * @return string How it went: 'scanned', 'scan_paused', 'scan_failed', 'unreachable', or 'no_list'.
 */
function es_optimizer_core_scan( bool $go_on, float $seconds = ES_SITE_OPTIMIZER_UPLOADS_SCAN_SECONDS ): string {
	$sums  = es_optimizer_core_fetch_list( es_optimizer_core_release() );
	$base  = (string) realpath( es_optimizer_autoload_constant( 'ABSPATH' ) );
	$start = microtime( true );
	$scan  = $go_on ? es_optimizer_core_get_scan() : null;

	if ( is_string( $sums ) ) {
		return $sums;
	}

	if ( null === $scan || [] === $scan['pending'] ) {
		$scan = [ 'pending' => [ [ 'wp-includes', '' ], [ 'wp-admin', '' ] ] ] + es_optimizer_uploads_new_scan();
	}

	while ( [] !== $scan['pending'] && microtime( true ) < $start + $seconds ) {
		[ $folder, $after ] = array_pop( $scan['pending'] );
		es_optimizer_core_scan_folder( $scan, $sums, $base, $folder, $after, $start + $seconds );
	}

	if ( [] === $scan['pending'] ) {
		es_optimizer_core_scan_root( $scan, $sums, $base );
		es_optimizer_core_scan_index_files( $scan );
		es_optimizer_core_find_missing( $scan, $sums, $base );
	}

	$scan['time']     = time();
	$scan['seconds'] += microtime( true ) - $start;

	return match ( true ) {
		! es_optimizer_core_save_scan( $scan ) => 'scan_failed',
		[] === $scan['pending'] => 'scanned',
		default => 'scan_paused',
	};
}

/**
 * Compare the files of one folder, and note its subfolders for later.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan     Scan so far; it is changed.
 * @param array<string, string>                                                                                                                                                                                                                                                                               $sums     MD5 sums by path.
 * @param string                                                                                                                                                                                                                                                                                              $base     Real path of the WordPress folder.
 * @param string                                                                                                                                                                                                                                                                                              $folder   Path of the folder in it.
 * @param string                                                                                                                                                                                                                                                                                              $after    Name after which to go on, or an empty string to start.
 * @param float                                                                                                                                                                                                                                                                                               $deadline Time at which to stop.
 */
function es_optimizer_core_scan_folder( array &$scan, array $sums, string $base, string $folder, string $after, float $deadline ): void {
	$names = es_optimizer_uploads_list_names( $base, $folder, $after );

	if ( null === $names ) {
		++$scan['unread'];

		return;
	}

	foreach ( $names as $name ) {
		$path = $folder . '/' . $name;

		// A linked folder is entered only where WordPress has one, as on servers whose sites share one WordPress. Any other link is listed.
		if ( is_dir( $base . '/' . $path ) && ( ! is_link( $base . '/' . $path ) || es_optimizer_core_has_folder( $sums, $path ) ) ) {
			$scan['pending'][] = [ $path, '' ];
			continue;
		}

		es_optimizer_core_check_file( $scan, $sums, $base, $path );

		if ( microtime( true ) >= $deadline ) {
			$scan['pending'][] = [ $folder, $name ];

			return;
		}
	}
}

/**
 * Check whether WordPress has a folder of this path.
 *
 * @since 2.8.0
 * @param array<string, string> $sums   MD5 sums by path.
 * @param string                $folder Path of the folder.
 * @return bool Whether a file of the list stands in it.
 */
function es_optimizer_core_has_folder( array $sums, string $folder ): bool {
	return [] !== array_filter( array_keys( $sums ), static fn ( string $path ): bool => str_starts_with( $path, $folder . '/' ) );
}

/**
 * Compare one file with the list, and note it when it differs or is not on the list.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan so far; it is changed.
 * @param array<string, string>                                                                                                                                                                                                                                                                               $sums MD5 sums by path.
 * @param string                                                                                                                                                                                                                                                                                              $base Real path of the WordPress folder.
 * @param string                                                                                                                                                                                                                                                                                              $path Path of the file in it.
 */
function es_optimizer_core_check_file( array &$scan, array $sums, string $base, string $path ): void {
	$full  = $base . '/' . $path;
	$state = es_optimizer_uploads_read_state( $full );

	++$scan['files'];

	if ( null === $state || ( ! is_link( $full ) && ! is_readable( $full ) ) ) {
		++$scan['unread'];

		return;
	}

	$found = isset( $sums[ $path ] )
		? es_optimizer_core_compare( $full, $sums[ $path ] )
		: es_optimizer_core_judge_unknown( $full, $path, $sums );

	if ( null !== $found ) {
		es_optimizer_uploads_add_found( $scan, $path, $found, $state );
	}
}

/**
 * Compare a file of WordPress with its official MD5 sum.
 *
 * @since 2.8.0
 * @psalm-suppress WeakHash WordPress.org publishes only MD5 sums. Nobody can yet make another file with the MD5 sum of a given one.
 * @param string $full Full path. It may be a link; what counts is what WordPress reads through it.
 * @param string $sum  Official MD5 sum.
 * @return array{group: string, reason: string, offset: int}|null Finding, or null when the file is the official one.
 */
function es_optimizer_core_compare( string $full, string $sum ): ?array {
	// A link may lead to nothing, or to a pipe, whose reading would wait for ever.
	return is_file( $full ) && is_readable( $full ) && hash_equals( $sum, (string) md5_file( $full ) ) ? null : es_optimizer_uploads_finding( 'changed', 'changed' ); /* nosemgrep: php.lang.security.weak-crypto.weak-crypto, php_crypto_rule-weak-crypto, gitlab.phpcs_security_audit.PHPCS_SecurityAudit.BadFunctions.CryptoFunctions.WarnCryptoFunc-WeakCrypto */
}

/**
 * Judge a file that is not part of WordPress.
 *
 * The folders wp-admin and wp-includes hold nothing but WordPress, so every other file in them is listed, unless
 * it only protects its folder. The site's main folder has files of its own, so only program code is listed there,
 * and not what the check for exposed files takes: copies of wp-config.php, and files that only print the setup of PHP.
 *
 * @since 2.8.0
 * @param string                $full Full path.
 * @param string                $path Path in the WordPress folder.
 * @param array<string, string> $sums MD5 sums by path.
 * @return array{group: string, reason: string, offset: int}|null Finding, or null when the file is not listed.
 */
function es_optimizer_core_judge_unknown( string $full, string $path, array $sums ): ?array {
	$name     = basename( $path );
	$found    = es_optimizer_uploads_check_file( $full, $name );
	$is_code  = in_array( $found['group'] ?? '', [ 'server', 'hidden' ], true );
	$protects = null === $found && null !== es_optimizer_uploads_check_name( $name );
	$left_out = ! str_contains( $path, '/' ) && ( ! $is_code || '' !== es_optimizer_exposed_judge( $full ) );

	if ( $protects || $left_out || 'wp-config.php' === $path ) {
		return null;
	}

	$reason = match ( true ) {
		es_optimizer_core_is_old( $path, $sums ) => 'old',
		$is_code, in_array( $found['group'] ?? '', [ 'rules', 'private' ], true ) => $found['reason'] ?? 'unknown',
		default => 'unknown',
	};

	return es_optimizer_uploads_finding( 'unknown', $reason, $found['offset'] ?? 0 );
}

/**
 * Check whether an earlier WordPress had a file at this place.
 *
 * WordPress keeps a list of such files, which its updates delete. An update that was done by hand leaves them.
 *
 * @since 2.8.0
 * @psalm-suppress UnresolvableInclude The path starts with a constant of the site.
 * @param string                $path Path in the WordPress folder.
 * @param array<string, string> $sums MD5 sums by path.
 * @return bool Whether it is on that list.
 */
function es_optimizer_core_is_old( string $path, array $sums ): bool {
	global $_old_files;

	$file = es_optimizer_autoload_constant( 'ABSPATH' ) . 'wp-admin/includes/update-core.php';

	// This runs the file, so it must be the official one.
	if ( ! is_array( $_old_files ) && isset( $sums['wp-admin/includes/update-core.php'] ) && null === es_optimizer_core_compare( $file, $sums['wp-admin/includes/update-core.php'] ) ) {
		require_once $file; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable -- A file of WordPress at a fixed path, compared with its official MD5 sum just before.
	}

	foreach ( array_filter( es_optimizer_support_to_array( $_old_files ), is_string( ... ) ) as $old ) {
		// Some entries are folders.
		if ( $path === $old || str_starts_with( $path, rtrim( $old, '/' ) . '/' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Compare the files that stand directly in the WordPress folder. Other folders beside WordPress's own are not entered.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan so far; it is changed.
 * @param array<string, string>                                                                                                                                                                                                                                                                               $sums MD5 sums by path.
 * @param string                                                                                                                                                                                                                                                                                              $base Real path of the WordPress folder.
 */
function es_optimizer_core_scan_root( array &$scan, array $sums, string $base ): void {
	foreach ( es_optimizer_uploads_list_names( $base, '', '' ) ?? [] as $name ) {
		if ( ! is_dir( $base . '/' . $name ) ) {
			es_optimizer_core_check_file( $scan, $sums, $base, $name );
		}
	}
}

/**
 * Look at the index.php files of wp-content and of the folders directly in it.
 *
 * They are normally empty and only keep a server from listing the folder, so one that holds code is listed. In
 * mu-plugins, WordPress runs it on every request. The inside of a plugin or theme is not looked at, because an
 * index.php can hold real code there, and the uploads scan covers the uploads folder.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan so far; it is changed.
 */
function es_optimizer_core_scan_index_files( array &$scan ): void {
	$content = es_optimizer_core_content_folder();
	$uploads = es_optimizer_uploads_folder()['path'];

	foreach ( '' === $content ? [] : array_merge( [ '' ], es_optimizer_uploads_list_names( $content, '', '' ) ?? [] ) as $folder ) {
		$path  = ( '' === $folder ? '' : $folder . '/' ) . 'index.php';
		$full  = $content . '/' . $path;
		$state = es_optimizer_uploads_read_state( $full );

		if ( null === $state || is_link( dirname( $full ) ) || realpath( dirname( $full ) ) === $uploads ) {
			continue;
		}

		++$scan['files'];

		if ( null !== es_optimizer_uploads_check_file( $full, 'index.php' ) ) {
			es_optimizer_uploads_add_found( $scan, 'wp-content/' . $path, es_optimizer_uploads_finding( 'unknown', 'index' ), $state );
		}
	}
}

/**
 * Find the folder with the plugins and themes. A site can keep it in another place than WordPress.
 *
 * @since 2.8.0
 * @return string Real path, or an empty string when there is none.
 */
function es_optimizer_core_content_folder(): string {
	$folder = es_optimizer_autoload_constant( 'WP_CONTENT_DIR' );

	// realpath() takes an empty path for the current folder.
	return '' === $folder ? '' : (string) realpath( $folder );
}

/**
 * Find the files of WordPress that are not there.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan so far; it is changed.
 * @param array<string, string>                                                                                                                                                                                                                                                                               $sums MD5 sums by path.
 * @param string                                                                                                                                                                                                                                                                                              $base Real path of the WordPress folder.
 */
function es_optimizer_core_find_missing( array &$scan, array $sums, string $base ): void {
	$state = [
		'size'     => 0,
		'modified' => 0,
		'changed'  => 0,
	];

	foreach ( array_keys( $sums ) as $path ) {
		// A link that leads to nothing is already listed as changed.
		if ( ! file_exists( $base . '/' . $path ) && ! is_link( $base . '/' . $path ) ) {
			es_optimizer_uploads_add_found( $scan, $path, es_optimizer_uploads_finding( 'missing', es_optimizer_core_is_optional( $path ) ? 'optional' : 'missing' ), $state );
		}
	}
}

/**
 * Check whether WordPress works without a file, so that many people delete it.
 *
 * @since 2.8.0
 * @param string $path Path in the WordPress folder.
 * @return bool Whether it is the sample of the settings file, or the license or readme in any language.
 */
function es_optimizer_core_is_optional( string $path ): bool {
	return 'wp-config-sample.php' === $path || 1 === preg_match( '~\A[^/]+\.(?:html|txt)\z~', $path );
}

/**
 * Keep a scan, with the version it belongs to.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan.
 * @return bool Whether it was kept.
 */
function es_optimizer_core_save_scan( array $scan ): bool {
	return update_site_option( ES_SITE_OPTIMIZER_CORE_SCAN_OPTION, [ 'release' => es_optimizer_core_release() ] + es_optimizer_uploads_pack_scan( $scan ) );
}

/**
 * Read the last scan of the installed version.
 *
 * @since 2.8.0
 * @return array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>}|null Scan, or null when there is none, or WordPress has been updated since.
 */
function es_optimizer_core_get_scan(): ?array {
	$kept = es_optimizer_support_to_array( get_site_option( ES_SITE_OPTIMIZER_CORE_SCAN_OPTION ) );

	return ( $kept['release'] ?? null ) === es_optimizer_core_release() ? es_optimizer_uploads_unpack_scan( $kept ) : null;
}

/**
 * Count what is wrong. A missing file that nothing needs is not.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan.
 * @return array{changed: int, unknown: int, missing: int} Number of files of each kind.
 */
function es_optimizer_core_count_wrong( array $scan ): array {
	$optional = count( array_filter( $scan['found'], static fn ( array $file ): bool => 'optional' === $file['reason'] ) );

	return [
		'changed' => $scan['counts']['changed'] ?? 0,
		'unknown' => $scan['counts']['unknown'] ?? 0,
		'missing' => max( 0, ( $scan['counts']['missing'] ?? 0 ) - $optional ),
	];
}

/**
 * Judge a finished scan for Site Health.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan.
 * @return string 'critical' when a file was changed or unknown code was added, 'recommended' for other findings, or 'good'.
 */
function es_optimizer_core_judge_scan( array $scan ): string {
	$wrong   = es_optimizer_core_count_wrong( $scan );
	$unknown = array_filter( $scan['found'], static fn ( array $file ): bool => 'unknown' === $file['group'] );
	$code    = array_filter( $unknown, static fn ( array $file ): bool => ! in_array( $file['reason'], [ 'old', 'private', 'unknown' ], true ) );

	return match ( true ) {
		// When the list is full, the files that were only counted may be code too.
		$wrong['changed'] > 0, [] !== $code, $wrong['unknown'] > count( $unknown ) => 'critical',
		array_sum( $wrong ) > 0 => 'recommended',
		default => 'good',
	};
}

/**
 * Get the files of a scan that may be deleted: only those that are not part of WordPress.
 *
 * @since 2.8.0
 * @return array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> Files by ID.
 */
function es_optimizer_core_get_deletable(): array {
	return array_filter( es_optimizer_core_get_scan()['found'] ?? [], static fn ( array $file ): bool => 'unknown' === $file['group'] );
}

/**
 * Delete unknown files, and take them off the list.
 *
 * @since 2.8.0
 * @param mixed $ids Requested IDs.
 * @return array{changed: int, skipped: array<string, int>} Number of files deleted, and how many were skipped for each reason: 'unlisted', 'changed_since', or 'failed'.
 */
function es_optimizer_core_delete( mixed $ids ): array {
	$scan   = es_optimizer_core_get_scan() ?? es_optimizer_uploads_new_scan();
	$result = es_optimizer_uploads_delete_picked(
		'corefiles_delete',
		$scan,
		es_optimizer_uploads_pick( $ids, es_optimizer_core_get_deletable() ),
		static fn ( array $file ): string => es_optimizer_uploads_delete_file( ...es_optimizer_core_place( $file ) )
	);

	if ( $result['changed'] > 0 ) {
		es_optimizer_core_save_scan( $scan );
	}

	return $result;
}

/**
 * Find the folder in which a listed file stands, and its path from there.
 *
 * @since 2.8.0
 * @param array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int} $file Listed file.
 * @return array{0: string, 1: array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}} Real path of the folder, and the file with its path in it.
 */
function es_optimizer_core_place( array $file ): array {
	if ( ! str_starts_with( $file['path'], 'wp-content/' ) ) {
		return [ (string) realpath( es_optimizer_autoload_constant( 'ABSPATH' ) ), $file ];
	}

	$file['path'] = substr( $file['path'], strlen( 'wp-content/' ) );

	return [ es_optimizer_core_content_folder(), $file ];
}

/**
 * Check whether a file is named like the settings file, so that it probably holds the password of the database.
 *
 * @since 2.8.0
 * @param array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int} $file Listed file.
 * @return bool Whether it is. Its contents are not shown then.
 */
function es_optimizer_core_holds_password( array $file ): bool {
	return false !== stripos( basename( $file['path'] ), 'wp-config' );
}

/**
 * Find the installed version among the versions that WordPress offers, as its Updates screen does.
 *
 * WordPress offers only its newest version, so an older one cannot be installed again from there.
 *
 * @since 2.8.0
 * @return array{version: string, locale: string}|null Version and language to install again, or null when it is not offered.
 */
function es_optimizer_core_find_offer(): ?array {
	$release = es_optimizer_core_release();
	$offers  = [];

	foreach ( array_filter( es_optimizer_support_to_array( get_core_updates( [ 'dismissed' => true ] ) ), is_object( ... ) ) as $update ) {
		$update = get_object_vars( $update );

		if ( 'latest' === ( $update['response'] ?? '' ) && ( $update['current'] ?? '' ) === $release['version'] ) {
			$offers[] = es_optimizer_autoload_to_string( $update['locale'] ?? '' );
		}
	}

	if ( [] === $offers ) {
		return null;
	}

	return [
		'version' => $release['version'],
		'locale'  => in_array( $release['locale'], $offers, true ) ? $release['locale'] : $offers[0],
	];
}
