<?php
/**
 * Evidence about autoloaded options: which installed code contains each name,
 * and which options pages actually read while a recording runs.
 *
 * WordPress records no owner for an option and nothing about its use, so the
 * Autoloaded Options page gathers this evidence on request.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Transient that keeps the code search results for a day.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_AUTOLOAD_CODE_TRANSIENT = 'es_optimizer_autoload_code';

/**
 * Seconds the code search results are kept: a day.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_AUTOLOAD_CODE_SECONDS = 86400;

/**
 * Seconds the code search may take in one request.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_AUTOLOAD_SEARCH_SECONDS = 20;

/**
 * Largest file the code search reads, in bytes.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_AUTOLOAD_SEARCH_MAX_FILE = 2097152;

/**
 * Most bytes of names in one search pattern. PCRE refuses a pattern that compiles to more than 64 KB,
 * and each byte takes two or more of them.
 *
 * @since 2.7.0
 */
const ES_SITE_OPTIMIZER_AUTOLOAD_SEARCH_MAX_PATTERN = 16000;

/**
 * Most options a usage recording keeps.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_MAX_OPTIONS = 5000;

/**
 * Transient that is present while a usage recording leaves out the page loads of other people.
 *
 * @since 2.7.1
 */
const ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_WAIT_TRANSIENT = 'es_optimizer_autoload_usage_wait';

/**
 * Seconds between two page loads of other people that a usage recording keeps.
 *
 * @since 2.7.1
 */
const ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_WAIT_SECONDS = 5;

/**
 * Search the installed plugins and themes for the given option names.
 *
 * A name counts as found in a plugin or theme when one of its PHP files has the
 * name as a quoted string. Code often builds a name at runtime from a prefix and
 * a variable, as in '_wc_gla_' . $field, so a name that no file has whole counts
 * as found where a file has its longest prefix of at least two words, such as
 * '_wc_gla_', as the start of a quoted string, or where one plugin or theme has
 * both a prefix and the rest of the name as quoted strings, as for 'gla_' and
 * 'merchant_id'. When several have a name, the one with the most files that have
 * it comes first. Names under four characters are
 * skipped: they match too much. When the time budget runs out, the names found
 * so far are kept and the others are left unsearched.
 *
 * Names that code looks up in wp_load_alloptions() directly are listed as
 * checked: that code behaves differently when the option is not autoloaded.
 *
 * @since 2.5.0
 * @param array<int, string>                                                                                                $names   Option names.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 * @param float                                                                                                             $budget  Seconds the search may take.
 * @return array{results: array<string, array{found: array<int, string>, searched: bool}>, complete: bool, checked: array<int, string>} Plugin or theme keys ("plugin:slug") per name, whether every file was read, and the names code checks against the autoloaded options.
 */
function es_optimizer_autoload_find_in_code( array $names, array $sources, float $budget = ES_SITE_OPTIMIZER_AUTOLOAD_SEARCH_SECONDS ): array {
	$names = array_values( array_unique( array_filter( $names, static fn ( string $name ): bool => strlen( $name ) >= 4 ) ) );

	if ( [] === $names ) {
		return [
			'results'  => [],
			'complete' => true,
			'checked'  => [],
		];
	}

	$prefixes = es_optimizer_autoload_name_prefixes( $names );
	$parts    = es_optimizer_autoload_name_parts( $names );
	$hits     = [
		'names'    => [],
		'prefixes' => [],
		'parts'    => [],
		'checked'  => [],
	];
	$patterns = [
		'names'    => es_optimizer_autoload_alternatives( $names, '[\'"]' ),
		'prefixes' => es_optimizer_autoload_alternatives( $prefixes, '' ),
		'parts'    => es_optimizer_autoload_alternatives( $parts, '[\'"]' ),
	];
	$complete = es_optimizer_autoload_search_sources( $sources, $patterns, microtime( true ) + $budget, $hits );
	$results  = [];

	foreach ( $names as $name ) {
		$keys = es_optimizer_autoload_by_frequency( $hits['names'][ $name ] ?? [] );
		$keys = [] !== $keys ? $keys : es_optimizer_autoload_prefix_owners( $name, $hits['prefixes'] );
		$keys = [] !== $keys ? $keys : es_optimizer_autoload_part_owners( $name, $hits['parts'] );

		$results[ $name ] = [
			'found'    => $keys,
			'searched' => $complete || [] !== $keys,
		];
	}

	return [
		'results'  => $results,
		'complete' => $complete,
		'checked'  => array_values( array_unique( $hits['checked'] ) ),
	];
}

/**
 * Get the prefixes a name may be built from at runtime: each start of it that ends at a "_" or "-" and has at least two words.
 *
 * A one-word prefix such as "woocommerce_" is left out: too much code has it.
 *
 * @since 2.5.0
 * @param array<int, string> $names Names.
 * @return array<int, string> Distinct prefixes.
 */
function es_optimizer_autoload_name_prefixes( array $names ): array {
	$prefixes = [];

	foreach ( $names as $name ) {
		foreach ( es_optimizer_autoload_prefixes_of( $name ) as $prefix ) {
			$prefixes[ $prefix ] = $prefix;
		}
	}

	return array_values( $prefixes );
}

/**
 * Build patterns that capture any of the given strings after a quote.
 *
 * Long lists are split over several patterns; see ES_SITE_OPTIMIZER_AUTOLOAD_SEARCH_MAX_PATTERN.
 *
 * @since 2.5.0
 * @param array<int, string> $strings Strings.
 * @param string             $after   Pattern that must follow each string: a closing quote, or nothing.
 * @return array<int, non-empty-string> Patterns, or none for no strings.
 */
function es_optimizer_autoload_alternatives( array $strings, string $after ): array {
	$groups = [];
	$group  = 0;
	$bytes  = 0;

	foreach ( $strings as $part ) {
		$quoted = preg_quote( $part, '/' );
		$bytes += strlen( $quoted ) + 1;

		if ( $bytes > ES_SITE_OPTIMIZER_AUTOLOAD_SEARCH_MAX_PATTERN && isset( $groups[ $group ] ) ) {
			++$group;
			$bytes = strlen( $quoted ) + 1;
		}

		$groups[ $group ][] = $quoted;
	}

	return array_map( static fn ( array $quoted ): string => '/[\'"](' . implode( '|', $quoted ) . ')' . $after . '/', $groups );
}

/**
 * Order plugin and theme keys by how many files had the name, most first; keys with equal counts keep their order.
 *
 * @since 2.5.0
 * @param array<int, string> $keys One key per file that had the name.
 * @return array<int, string> Distinct keys.
 */
function es_optimizer_autoload_by_frequency( array $keys ): array {
	$counts = array_count_values( $keys );
	arsort( $counts );

	return array_map( strval( ... ), array_keys( $counts ) );
}

/**
 * Get every way to split each name into a prefix ending at a "_" or "-" and a rest of at least four characters.
 *
 * Code often keeps the rest as a constant and adds the prefix when it reads the option, as in 'gla_' . 'merchant_id'.
 *
 * @since 2.5.0
 * @param array<int, string> $names Names.
 * @return array<int, string> Distinct prefixes and rests.
 */
function es_optimizer_autoload_name_parts( array $names ): array {
	$parts = [];

	foreach ( $names as $name ) {
		foreach ( es_optimizer_autoload_splits_of( $name ) as [ $prefix, $rest ] ) {
			$parts[ $prefix ] = $prefix;
			$parts[ $rest ]   = $rest;
		}
	}

	return array_values( $parts );
}

/**
 * Get one name's splits into a prefix of at least three characters ending at a "_" or "-", and a rest of at least four.
 *
 * @since 2.5.0
 * @param string $name Name.
 * @return array<int, array{0: string, 1: string}> Prefix and rest, longest prefix first.
 */
function es_optimizer_autoload_splits_of( string $name ): array {
	$splits = [];

	for ( $i = strlen( $name ) - 5; $i >= 2; $i-- ) {
		if ( '_' === $name[ $i ] || '-' === $name[ $i ] ) {
			$splits[] = [ substr( $name, 0, $i + 1 ), substr( $name, $i + 1 ) ];
		}
	}

	return $splits;
}

/**
 * Get the plugins and themes that have both parts of one of a name's splits as quoted strings.
 *
 * @since 2.5.0
 * @param string                                $name  Name found neither whole nor by a prefix.
 * @param array<array-key, array<string, bool>> $parts Quoted strings found, by plugin or theme key.
 * @return array<int, string> Plugin and theme keys, or none.
 */
function es_optimizer_autoload_part_owners( string $name, array $parts ): array {
	foreach ( es_optimizer_autoload_splits_of( $name ) as [ $prefix, $rest ] ) {
		$owners = [];

		foreach ( $parts as $key => $strings ) {
			if ( isset( $strings[ $prefix ], $strings[ $rest ] ) ) {
				$owners[] = (string) $key;
			}
		}

		if ( [] !== $owners ) {
			return $owners;
		}
	}

	return [];
}

/**
 * Get one name's runtime prefixes, longest first.
 *
 * @since 2.5.0
 * @param string $name Name.
 * @return array<int, string> Prefixes of at least six characters and two words (one word when the rest is all digits, an ID), each ending at a "_" or "-" before the name's end.
 */
function es_optimizer_autoload_prefixes_of( string $name ): array {
	$prefixes = [];
	$length   = strlen( $name );

	for ( $i = $length - 2; $i >= 5; $i-- ) {
		if ( '_' !== $name[ $i ] && '-' !== $name[ $i ] ) {
			continue;
		}

		$prefix = substr( $name, 0, $i + 1 );
		$words  = array_filter( (array) preg_split( '/[_-]/', $prefix ), static fn ( mixed $word ): bool => '' !== $word );

		// One word is enough when the rest is an ID, as in Sensei's '_order_' . $course_id.
		if ( count( $words ) >= 2 || ( [] !== $words && ctype_digit( substr( $name, $i + 1 ) ) ) ) {
			$prefixes[] = $prefix;
		}
	}

	return $prefixes;
}

/**
 * Get the plugins and themes whose code has the longest of a name's prefixes.
 *
 * @since 2.5.0
 * @param string                               $name     Name no file has whole.
 * @param array<array-key, array<int, string>> $prefixes Plugin and theme keys per prefix found.
 * @return array<int, string> Plugin and theme keys, or none.
 */
function es_optimizer_autoload_prefix_owners( string $name, array $prefixes ): array {
	foreach ( es_optimizer_autoload_prefixes_of( $name ) as $prefix ) {
		if ( isset( $prefixes[ $prefix ] ) ) {
			return $prefixes[ $prefix ];
		}
	}

	return [];
}

/**
 * Check whether code looks a name up in the autoloaded options directly, as in array_key_exists( 'name', wp_load_alloptions() ).
 *
 * @since 2.5.0
 * @param string $content PHP file contents.
 * @param string $name    Name found in it.
 * @return bool Whether the name and a wp_load_alloptions() call are in the same expression: within 80 characters, with no ";", "{", or "}" between them.
 */
function es_optimizer_autoload_checks_autoload( string $content, string $name ): bool {
	if ( ! str_contains( $content, 'wp_load_alloptions' ) ) {
		return false;
	}

	$quoted = '[\'"]' . preg_quote( $name, '/' ) . '[\'"]';

	// A match that fails with an error counts as a check: the option then stays locked.
	return 0 !== preg_match( '/wp_load_alloptions\s*\([^)]*\)[^;{}]{0,80}?' . $quoted . '|' . $quoted . '[^;{}]{0,80}?wp_load_alloptions\s*\(/', $content );
}

/**
 * Read each plugin's and theme's PHP files and note which names each contains.
 *
 * @since 2.5.0
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>                                                             $sources  Installed plugins and themes.
 * @param array{names: array<int, non-empty-string>, prefixes: array<int, non-empty-string>, parts: array<int, non-empty-string>}                                                       $patterns Patterns that capture a quoted name, a quoted prefix, and a quoted part.
 * @param float                                                                                                                                                                         $deadline Time at which to stop.
 * @param array{names: array<array-key, array<int, string>>, prefixes: array<array-key, array<int, string>>, parts: array<array-key, array<string, bool>>, checked: array<int, string>} $hits     Keys per name and per prefix, and names checked against the autoloaded options, updated.
 * @return bool Whether every file was read before the deadline and searched without an error.
 */
function es_optimizer_autoload_search_sources( array $sources, array $patterns, float $deadline, array &$hits ): bool {
	$complete = true;

	foreach ( $sources as $source ) {
		$key = $source['type'] . ':' . $source['slug'];

		foreach ( es_optimizer_autoload_code_files( $source['path'] ) as $file ) {
			if ( microtime( true ) > $deadline ) {
				return false;
			}

			$content = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- A local plugin or theme file, read to search for option names.

			if ( false !== $content && ! es_optimizer_autoload_note_hits( $content, $key, $patterns, $hits ) ) {
				$complete = false;
			}
		}
	}

	return $complete;
}

/**
 * Note the names and prefixes one file contains, and the names it checks against the autoloaded options.
 *
 * @since 2.5.0
 * @param string                                                                                                                                                                        $content  File contents.
 * @param string                                                                                                                                                                        $key      The plugin or theme key, "plugin:slug".
 * @param array{names: array<int, non-empty-string>, prefixes: array<int, non-empty-string>, parts: array<int, non-empty-string>}                                                       $patterns Search patterns.
 * @param array{names: array<array-key, array<int, string>>, prefixes: array<array-key, array<int, string>>, parts: array<array-key, array<string, bool>>, checked: array<int, string>} $hits     Hits so far, updated.
 * @return bool Whether every pattern could be searched for.
 */
function es_optimizer_autoload_note_hits( string $content, string $key, array $patterns, array &$hits ): bool {
	$names    = es_optimizer_autoload_matches( $patterns['names'], $content );
	$prefixes = es_optimizer_autoload_matches( $patterns['prefixes'], $content );
	$parts    = es_optimizer_autoload_matches( $patterns['parts'], $content );

	foreach ( $names ?? [] as $name ) {
		$hits['names'][ $name ][] = $key;

		if ( es_optimizer_autoload_checks_autoload( $content, $name ) ) {
			$hits['checked'][] = $name;
		}
	}

	foreach ( $prefixes ?? [] as $prefix ) {
		$hits['prefixes'][ $prefix ][] = $key;
	}

	foreach ( $parts ?? [] as $part ) {
		$hits['parts'][ $key ][ $part ] = true;
	}

	return ! in_array( null, [ $names, $prefixes, $parts ], true );
}

/**
 * List the distinct strings some search patterns capture in one file.
 *
 * @since 2.5.0
 * @param array<int, non-empty-string> $patterns Regular expressions with one capture group each.
 * @param string                       $content  File contents.
 * @return array<int, string>|null Captured strings, each once, or null when a pattern failed.
 */
function es_optimizer_autoload_matches( array $patterns, string $content ): ?array {
	$found = [];

	foreach ( $patterns as $pattern ) {
		if ( false === preg_match_all( $pattern, $content, $matches ) ) {
			return null;
		}

		array_push( $found, ...array_unique( $matches[1] ) );
	}

	return array_values( array_unique( $found ) );
}

/**
 * List the files with code of a plugin or theme: the file itself, or every such file under its folder.
 *
 * Folders named node_modules or .git, linked folders inside a plugin or theme, and files over 2 MB are
 * skipped. The folder of a plugin or theme can itself be a link; WordPress runs such a plugin like any other.
 *
 * @since 2.5.0
 * @since 2.8.0 The $endings parameter; the name was es_optimizer_autoload_php_files().
 * @param string             $path    Plugin file or folder, or theme folder.
 * @param int                $depth   Folder depth reached.
 * @param array<int, string> $endings Endings of the names of the files to list.
 * @return array<int, string> File paths.
 */
function es_optimizer_autoload_code_files( string $path, int $depth = 0, array $endings = [ 'php' ] ): array {
	if ( is_file( $path ) ) {
		return es_optimizer_autoload_is_code_file( $path, $endings ) ? [ $path ] : [];
	}

	$entries = $depth <= 25 && is_dir( $path ) && ( 0 === $depth || ! is_link( $path ) ) ? scandir( $path ) : false;

	if ( false === $entries ) {
		return [];
	}

	$files = [];

	foreach ( array_diff( $entries, [ '.', '..', 'node_modules', '.git' ] ) as $entry ) {
		array_push( $files, ...es_optimizer_autoload_code_files( $path . '/' . $entry, $depth + 1, $endings ) );
	}

	return $files;
}

/**
 * Check whether a file has one of the endings and is small enough to be searched.
 *
 * @since 2.8.0
 * @param string             $file    File path.
 * @param array<int, string> $endings Endings of the names of the files to list.
 * @return bool Whether the file is listed.
 */
function es_optimizer_autoload_is_code_file( string $file, array $endings ): bool {
	return in_array( pathinfo( $file, PATHINFO_EXTENSION ), $endings, true ) && filesize( $file ) <= ES_SITE_OPTIMIZER_AUTOLOAD_SEARCH_MAX_FILE;
}

/**
 * Get the code search results kept for the current set of plugins and themes.
 *
 * @since 2.5.0
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 * @return array<array-key, array{found: array<int, string>, searched: bool}> Results by option name.
 */
function es_optimizer_autoload_get_code_results( array $sources ): array {
	$stored = get_transient( ES_SITE_OPTIMIZER_AUTOLOAD_CODE_TRANSIENT );

	if ( ! is_array( $stored ) || ( $stored['signature'] ?? '' ) !== es_optimizer_autoload_sources_signature( $sources ) ) {
		return [];
	}

	return isset( $stored['results'] ) && is_array( $stored['results'] )
		? array_filter( array_map( es_optimizer_autoload_code_entry( ... ), $stored['results'] ) )
		: [];
}

/**
 * Read one kept code search result.
 *
 * @since 2.5.0
 * @param mixed $result Stored result.
 * @return array{found: array<int, string>, searched: bool}|null The result, or null when it is not well formed.
 */
function es_optimizer_autoload_code_entry( mixed $result ): ?array {
	if ( ! is_array( $result ) || ! isset( $result['found'] ) || ! is_array( $result['found'] ) ) {
		return null;
	}

	return [
		'found'    => array_values( array_filter( $result['found'], is_string( ... ) ) ),
		'searched' => true === ( $result['searched'] ?? false ),
	];
}

/**
 * Build the name of the code search's database lock, which every site of a network shares.
 *
 * Locks belong to the database server, so the name also tells apart other WordPress installations on it.
 *
 * @since 2.7.1
 * @param wpdb $database Database.
 * @return string Name, within MySQL's limit of 64 characters.
 */
function es_optimizer_autoload_search_lock_name( wpdb $database ): string {
	return 'es_optimizer_search_' . substr( hash( 'sha256', es_optimizer_autoload_constant( 'DB_NAME' ) . '|' . $database->base_prefix ), 0, 40 );
}

/**
 * Take the lock that lets one code search run at a time.
 *
 * The database server frees the lock when the request's connection ends, so a search that dies leaves none behind.
 *
 * @since 2.7.1
 * @return bool False when another search holds the lock. True otherwise, also when the database has no locks.
 */
function es_optimizer_autoload_lock_search(): bool {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return true;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock is taken, not data read.
	$answer = $database->get_var( (string) $database->prepare( 'SELECT GET_LOCK(%s, 0)', es_optimizer_autoload_search_lock_name( $database ) ) );

	return '0' !== es_optimizer_autoload_to_string( $answer );
}

/**
 * Release the lock of es_optimizer_autoload_lock_search().
 *
 * @since 2.7.1
 */
function es_optimizer_autoload_unlock_search(): void {
	$database = es_optimizer_autoload_db();

	if ( null !== $database ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock is released, not data read.
		$database->get_var( (string) $database->prepare( 'SELECT RELEASE_LOCK(%s)', es_optimizer_autoload_search_lock_name( $database ) ) );
	}
}

/**
 * Search the code for some names and keep the results with the earlier ones.
 *
 * @since 2.5.0
 * @param array<int, string>                                                                                                $names   Option names.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 * @return bool Whether the search read every file.
 */
function es_optimizer_autoload_search_and_keep( array $names, array $sources ): bool {
	$search = es_optimizer_autoload_find_in_code( $names, $sources );
	// Not array_merge(), which gives numeric names new keys.
	$results = $search['results'] + es_optimizer_autoload_get_code_results( $sources );
	$checked = array_merge( array_diff( es_optimizer_autoload_get_checked_names(), $names ), $search['checked'] );

	set_transient(
		ES_SITE_OPTIMIZER_AUTOLOAD_CODE_TRANSIENT,
		[
			'signature' => es_optimizer_autoload_sources_signature( $sources ),
			'results'   => $results,
			'checked'   => array_values( array_unique( $checked ) ),
		],
		ES_SITE_OPTIMIZER_AUTOLOAD_CODE_SECONDS
	);

	return $search['complete'];
}

/**
 * Identify the current set of plugins and themes with their versions, so that kept results end when it changes.
 *
 * @since 2.5.0
 * @since 2.8.0 Includes the versions: an update can bring code that uses a name found nowhere before.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 * @return string Signature.
 */
function es_optimizer_autoload_sources_signature( array $sources ): string {
	$parts = array_map( static fn ( array $source ): string => $source['type'] . ':' . $source['slug'], $sources );

	return hash( 'sha256', implode( '|', array_merge( $parts, es_optimizer_autoload_get_versions() ) ) );
}

/**
 * Get the versions of this plugin, of WordPress, and of every installed plugin and theme.
 *
 * @since 2.8.0
 * @return array<int, string> Versions.
 */
function es_optimizer_autoload_get_versions(): array {
	$versions = [ ES_SITE_OPTIMIZER_VERSION, wp_get_wp_version() ];

	foreach ( function_exists( 'get_plugins' ) ? get_plugins() : [] as $plugin ) {
		$versions[] = es_optimizer_autoload_to_string( $plugin['Version'] ?? '' );
	}

	foreach ( wp_get_themes() as $theme ) {
		$versions[] = es_optimizer_autoload_to_string( $theme->get( 'Version' ) );
	}

	return $versions;
}

/**
 * Get the time a usage recording ends, without a database query.
 *
 * The recording option is autoloaded while it exists, so WordPress has already
 * loaded it with every other autoloaded option.
 *
 * @since 2.5.0
 * @return int Unix time the recording ends, or 0 when none runs.
 */
function es_optimizer_autoload_recording_until(): int {
	$all = wp_load_alloptions();

	return isset( $all[ ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION ] ) ? es_optimizer_autoload_to_int( $all[ ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION ] ) : 0;
}

/**
 * Start recording which options pages read, replacing the last results.
 *
 * @since 2.5.0
 * @param int $minutes Minutes to record: 10 or 60.
 * @return bool Whether the recording started.
 */
function es_optimizer_autoload_start_recording( int $minutes ): bool {
	$minutes = 60 === $minutes ? 60 : 10;

	delete_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION );
	delete_option( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION );

	return add_option( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION, (string) ( time() + $minutes * 60 ), '', true );
}

/**
 * Stop a usage recording; its results are kept.
 *
 * @since 2.5.0
 * @return bool Whether no recording runs now.
 */
function es_optimizer_autoload_stop_recording(): bool {
	delete_option( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION );

	return false === get_option( ES_SITE_OPTIMIZER_AUTOLOAD_RECORDING_OPTION, false );
}

/**
 * Delete the results of the last usage recording.
 *
 * @since 2.5.0
 * @return bool Whether no results are stored now.
 */
function es_optimizer_autoload_clear_usage(): bool {
	delete_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION );

	return false === get_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION, false );
}

/**
 * Start recording on this request when a recording runs; end a recording whose time is up.
 *
 * Only page loads count: AJAX, cron, WP-CLI, and REST requests are not recorded.
 *
 * @since 2.5.0
 */
function es_optimizer_autoload_init_recording(): void {
	$until = es_optimizer_autoload_recording_until();

	if ( 0 === $until ) {
		return;
	}

	if ( time() > $until ) {
		es_optimizer_autoload_stop_recording();

		return;
	}

	if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}

	add_filter( 'pre_option', 'es_optimizer_autoload_record_read', 10, 2 );
	add_action( 'shutdown', 'es_optimizer_autoload_save_reads' );
}

/**
 * Note an option read on this request, and the plugin or theme that first read it.
 *
 * @since 2.5.0
 * @param mixed  $pre    Value another filter returned early; passed on unchanged.
 * @param string $option Option name.
 * @return mixed The incoming value.
 */
function es_optimizer_autoload_record_read( mixed $pre, string $option ): mixed {
	es_optimizer_autoload_reads( $option );

	return $pre;
}

/**
 * Keep the options read on this request, with their first reader.
 *
 * @since 2.5.0
 * @param string|null $option Option to add, or null to read the list.
 * @return array<string, string> First reader per option name: "plugin:slug", "theme:slug", or "core".
 */
function es_optimizer_autoload_reads( ?string $option = null ): array {
	/**
	 * Options read on this request, with their first reader.
	 *
	 * @var array<string, string> $reads
	 */
	static $reads = [];
	static $busy  = false;

	// Finding the reader can read options itself; those reads are the plugin's own.
	if ( null !== $option && ! $busy && ! isset( $reads[ $option ] ) ) {
		$busy             = true;
		$reads[ $option ] = es_optimizer_autoload_find_reader();
		$busy             = false;
	}

	return $reads;
}

/**
 * Find the plugin or theme whose code is reading an option, from the call stack.
 *
 * @since 2.5.0
 * @return string "plugin:slug", "theme:slug", or "core" when no plugin or theme code is on the stack.
 */
function es_optimizer_autoload_find_reader(): string {
	$own   = wp_normalize_path( dirname( ES_SITE_OPTIMIZER_FILE ) ) . '/';
	$roots = [
		'plugin' => [ wp_normalize_path( es_optimizer_autoload_constant( 'WP_PLUGIN_DIR' ) ) . '/', wp_normalize_path( es_optimizer_autoload_constant( 'WPMU_PLUGIN_DIR' ) ) . '/' ],
		'theme'  => [ wp_normalize_path( get_theme_root() ) . '/' ],
	];

	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Attributes an option read to its plugin or theme while the administrator records usage.
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 20 ) as $frame ) {
		$file = isset( $frame['file'] ) ? wp_normalize_path( $frame['file'] ) : '';

		if ( '' === $file || str_starts_with( $file, $own ) ) {
			continue;
		}

		$reader = es_optimizer_autoload_reader_from_file( $file, $roots );

		if ( null !== $reader ) {
			return $reader;
		}
	}

	return 'core';
}

/**
 * Map a file to the plugin or theme it belongs to.
 *
 * @since 2.5.0
 * @param string                            $file  Normalized file path.
 * @param array<string, array<int, string>> $roots Normalized plugin and theme folders, with a trailing slash, by type.
 * @return string|null "plugin:slug" or "theme:slug", or null when the file is in neither.
 */
function es_optimizer_autoload_reader_from_file( string $file, array $roots ): ?string {
	foreach ( $roots as $type => $folders ) {
		foreach ( $folders as $folder ) {
			if ( ! str_starts_with( $file, $folder ) ) {
				continue;
			}

			$relative = substr( $file, strlen( $folder ) );
			$slug     = str_contains( $relative, '/' ) ? explode( '/', $relative, 2 )[0] : basename( $relative, '.php' );

			return $type . ':' . $slug;
		}
	}

	return null;
}

/**
 * Check whether this page load may be added to a usage recording's results.
 *
 * Adding one rewrites the whole result. An administrator's own page loads always count; those of
 * other people count at most once every few seconds, so visitors cannot turn each request into that work.
 * A request that ends while the plugins still load, such as one that a firewall plugin answers, counts
 * as another person's: WordPress has not loaded its user functions yet, and asking for them is a fatal error.
 *
 * @since 2.7.1
 * @return bool Whether it may.
 */
function es_optimizer_autoload_may_save_reads(): bool {
	if ( did_action( 'plugins_loaded' ) > 0 && current_user_can( 'manage_options' ) ) {
		return true;
	}

	return false === get_transient( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_WAIT_TRANSIENT )
		&& set_transient( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_WAIT_TRANSIENT, 1, ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_WAIT_SECONDS );
}

/**
 * Add this request's reads to the recording's results.
 *
 * REST requests are left out; concurrent page loads can each miss the other's
 * count, so the counts are close, not exact. Only options that are loaded on
 * every page are kept: the tab lists no others, and a visitor's request can
 * make other code read any number of made-up names.
 *
 * @since 2.5.0
 */
function es_optimizer_autoload_save_reads(): void {
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	$reads = array_intersect_key( es_optimizer_autoload_reads(), wp_load_alloptions() );

	if ( [] === $reads || ! es_optimizer_autoload_may_save_reads() ) {
		return;
	}

	$usage = es_optimizer_autoload_get_usage();
	++$usage['pages'];

	foreach ( $reads as $name => $reader ) {
		if ( ! isset( $usage['options'][ $name ] ) && count( $usage['options'] ) >= ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_MAX_OPTIONS ) {
			continue;
		}

		$entry                     = $usage['options'][ $name ] ?? [
			'pages'  => 0,
			'reader' => $reader,
		];
		$entry['pages']           += 1;
		$entry['reader']           = 'core' === $entry['reader'] ? $reader : $entry['reader'];
		$usage['options'][ $name ] = $entry;
	}

	update_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION, $usage, false );
}

/**
 * Get the results of the last usage recording.
 *
 * @since 2.5.0
 * @return array{pages: int, options: array<array-key, array{pages: int, reader: string}>} Pages recorded, and for each option how many of them read it and its first reader.
 */
function es_optimizer_autoload_get_usage(): array {
	$stored = get_option( ES_SITE_OPTIMIZER_AUTOLOAD_USAGE_OPTION, [] );
	$usage  = [
		'pages'   => 0,
		'options' => [],
	];

	if ( ! is_array( $stored ) ) {
		return $usage;
	}

	$usage['pages'] = es_optimizer_autoload_to_int( $stored['pages'] ?? 0 );

	if ( isset( $stored['options'] ) && is_array( $stored['options'] ) ) {
		$usage['options'] = array_filter( array_map( es_optimizer_autoload_usage_entry( ... ), $stored['options'] ) );
	}

	return $usage;
}

/**
 * Read one option's recorded usage.
 *
 * @since 2.5.0
 * @param mixed $entry Stored entry.
 * @return array{pages: int, reader: string}|null The entry, or null when it is not well formed.
 */
function es_optimizer_autoload_usage_entry( mixed $entry ): ?array {
	if ( ! is_array( $entry ) ) {
		return null;
	}

	return [
		'pages'  => es_optimizer_autoload_to_int( $entry['pages'] ?? 0 ),
		'reader' => es_optimizer_autoload_to_string( $entry['reader'] ?? 'core' ),
	];
}
