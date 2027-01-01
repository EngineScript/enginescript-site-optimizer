<?php
/**
 * Left-behind shortcodes and blocks: what the names mean that the content uses and WordPress does not know.
 *
 * WordPress not knowing a name on an admin page is not enough. Some plugins register shortcodes only for visitors, and
 * some blocks exist only in the JavaScript of the editor. So the installed code is searched for each name, and for each
 * shortcode one public page is requested, to see whether its text shows up there.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Most bytes of a page that are read to look for a shortcode.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_CONTENT_PAGE_BYTES = 3145728;

/**
 * How sure it is that code provides a name: it has the name, or it registers it.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_CONTENT_NAMED      = 1;
const ES_SITE_OPTIMIZER_CONTENT_REGISTERED = 2;

/**
 * Get the installed plugins and themes. The code of WordPress is left out: WordPress knows all of its own names.
 *
 * @since 2.8.0
 * @return array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> Sources.
 */
function es_optimizer_content_get_sources(): array {
	return array_values( array_filter( es_optimizer_autoload_get_sources(), static fn ( array $source ): bool => 'core' !== $source['type'] ) );
}

/**
 * Search the next plugin or theme for the names of a scan.
 *
 * Each one is searched as a whole, so that a scan that stops between two of them has lost nothing.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, step: string, after: int, posts: int, unread: int, unsearched: int, is_full: bool, signature: string, names: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>} $scan    Scan so far; it is changed.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>                                                                                                                                                                                                              $sources Installed plugins and themes.
 * @param float                                                                                                                                                                                                                                                                                                                          $seconds Seconds after which the rest of the code of one of them is left out.
 * @return bool True: code that cannot be read is counted, and does not end the scan.
 */
function es_optimizer_content_search_source( array &$scan, array $sources, float $seconds = ES_SITE_OPTIMIZER_CONTENT_SCAN_SECONDS ): bool {
	$source = $sources[ $scan['after'] ] ?? null;

	if ( null === $source || [] === $scan['names'] ) {
		$scan['step']  = es_optimizer_content_next_step( $scan['step'] );
		$scan['after'] = 0;

		return true;
	}

	$wanted = [
		'shortcode' => es_optimizer_content_pick_names( $scan['names'], 'shortcode' ),
		'block'     => es_optimizer_content_pick_names( $scan['names'], 'block' ),
	];
	$found  = es_optimizer_content_search_code( $source['path'], $wanted, $seconds );

	foreach ( array_intersect_key( $scan['names'], $found['levels'] ) as $key => $entry ) {
		$entry['found'][ $source['type'] . ':' . $source['slug'] ] = $found['levels'][ $key ];
		$scan['names'][ $key ]                                     = $entry;
	}

	++$scan['after'];
	$scan['unsearched'] += $found['is_complete'] ? 0 : 1;

	return true;
}

/**
 * Get the names of one kind.
 *
 * @since 2.8.0
 * @param array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}> $names Entries by key.
 * @param string                                                                                                                                                                          $kind  'shortcode' or 'block'.
 * @return array<string, string> Names by key.
 */
function es_optimizer_content_pick_names( array $names, string $kind ): array {
	return array_map( static fn ( array $entry ): string => $entry['name'], array_filter( $names, static fn ( array $entry ): bool => $entry['kind'] === $kind ) );
}

/**
 * Search one plugin or theme for names.
 *
 * @since 2.8.0
 * @param string                                                                $path    Its folder or file.
 * @param array{shortcode: array<string, string>, block: array<string, string>} $wanted  Names by key.
 * @param float                                                                 $seconds Seconds after which the rest is left out.
 * @return array{levels: array<string, int>, is_complete: bool} How sure it is that this code provides each name found, by key, and whether all of it was searched.
 */
function es_optimizer_content_search_code( string $path, array $wanted, float $seconds = ES_SITE_OPTIMIZER_CONTENT_SCAN_SECONDS ): array {
	$until    = microtime( true ) + $seconds;
	$levels   = [];
	$complete = true;
	$adds     = false;
	$patterns = es_optimizer_autoload_alternatives( array_values( $wanted['shortcode'] ), '[\'"]' );
	$blocks   = [
		'registered' => [],
		'named'      => [],
	];

	// Only PHP can add a shortcode, but a block can exist in JavaScript alone.
	foreach ( es_optimizer_autoload_code_files( $path, 0, [] === $wanted['block'] ? [ 'php' ] : [ 'php', 'js', 'json' ] ) as $file ) {
		$code = microtime( true ) < $until ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- A local plugin or theme file, read to search for names.

		if ( false === $code ) {
			$complete = false;
			continue;
		}

		if ( [] !== $wanted['block'] ) {
			$names                 = es_optimizer_content_extract_blocks( $code );
			$blocks['registered'] += $names['registered'];
			$blocks['named']      += $names['named'];
		}

		if ( str_ends_with( $file, '.php' ) ) {
			$adds   = $adds || str_contains( $code, 'add_shortcode' );
			$levels = es_optimizer_content_keep_best( $levels, es_optimizer_content_match_code( $code, $wanted['shortcode'], $patterns ) );
		}
	}

	return [
		// Code that adds no shortcode at all has the word for another reason.
		'levels'      => ( $adds ? $levels : [] ) + es_optimizer_content_match_blocks( $blocks, $wanted['block'] ),
		'is_complete' => $complete,
	];
}

/**
 * Add what one file says to what the files before it said, and keep the surest for each name.
 *
 * @since 2.8.0
 * @param array<string, int> $levels How sure it is by key.
 * @param array<string, int> $others The same of the next file.
 * @return array<string, int> How sure it is by key.
 */
function es_optimizer_content_keep_best( array $levels, array $others ): array {
	foreach ( $others as $key => $level ) {
		$levels[ $key ] = max( $level, $levels[ $key ] ?? 0 );
	}

	return $levels;
}

/**
 * Find the wanted shortcodes in the code of one PHP file.
 *
 * @since 2.8.0
 * @param string                       $code     Code.
 * @param array<string, string>        $wanted   Names by key.
 * @param array<int, non-empty-string> $patterns Patterns that capture a quoted name.
 * @return array<string, int> How sure it is that this code provides each name found, by key.
 */
function es_optimizer_content_match_code( string $code, array $wanted, array $patterns ): array {
	preg_match_all( '~\badd_shortcode\s*\(\s*[\'"]([^\'"]+)[\'"]~', $code, $added );

	$named = array_intersect( $wanted, es_optimizer_autoload_matches( $patterns, $code ) ?? [] );
	$added = array_intersect( $wanted, $added[1] );

	return array_fill_keys( array_keys( $added ), ES_SITE_OPTIMIZER_CONTENT_REGISTERED ) + array_fill_keys( array_keys( $named ), ES_SITE_OPTIMIZER_CONTENT_NAMED );
}

/**
 * Get the names of blocks in the code of one PHP, JavaScript, or JSON file.
 *
 * @since 2.8.0
 * @param string $code Code.
 * @return array{registered: array<array-key, int>, named: array<array-key, int>} As keys: the names that the code registers, and all quoted texts that look like a name, or like its first part with the slash.
 */
function es_optimizer_content_extract_blocks( string $code ): array {
	// As an argument of register_block_type() or registerBlockType(), also in shortened JavaScript, or as the name in a block.json file.
	preg_match_all( '~(?:register_?block_?type\W{1,12}|"name"\s*:\s*)[\'"]([a-z][a-z0-9_-]*\\\\?/[a-z][a-z0-9_-]*)[\'"]~i', $code, $registered );
	// Other code can add the second part while it runs, as in 'old/' . $name.
	preg_match_all( '~[\'"`]([a-z][a-z0-9_-]*\\\\?/[a-z0-9_-]*)(?=[\'"`]|\{?\$)~', $code, $named );

	return [
		'registered' => array_flip( str_replace( '\\', '', $registered[1] ) ),
		'named'      => array_flip( str_replace( '\\', '', $named[1] ) ),
	];
}

/**
 * Find the wanted blocks among the names in the code of a plugin or theme.
 *
 * @since 2.8.0
 * @param array{registered: array<array-key, int>, named: array<array-key, int>} $blocks Names of blocks as keys.
 * @param array<string, string>                                                  $wanted Wanted names by key.
 * @return array<string, int> How sure it is that this code provides each name found, by key.
 */
function es_optimizer_content_match_blocks( array $blocks, array $wanted ): array {
	$own   = array_flip( array_map( static fn ( int|string $name ): string => dirname( (string) $name ), array_keys( $blocks['registered'] ) ) );
	$found = [];

	foreach ( $wanted as $key => $name ) {
		$prefix   = dirname( $name );
		$is_named = isset( $blocks['named'][ $name ] );

		// Code that registers other blocks with this first part, and has this name too, adds the block in a way that is not seen here.
		if ( isset( $blocks['registered'][ $name ] ) || ( $is_named && isset( $own[ $prefix ] ) ) ) {
			$found[ $key ] = ES_SITE_OPTIMIZER_CONTENT_REGISTERED;
		} elseif ( $is_named || isset( $blocks['named'][ $prefix . '/' ] ) ) {
			$found[ $key ] = ES_SITE_OPTIMIZER_CONTENT_NAMED;
		}
	}

	return $found;
}

/**
 * Get how sure it is that installed code provides a name.
 *
 * @since 2.8.0
 * @param array<string, int> $found     How sure it is for each plugin or theme, by key.
 * @param array<int, string> $active    Keys of the active plugins and themes.
 * @param bool               $is_active Whether to ask about the active ones, or about the others.
 * @return int ES_SITE_OPTIMIZER_CONTENT_REGISTERED, ES_SITE_OPTIMIZER_CONTENT_NAMED, or 0.
 */
function es_optimizer_content_get_level( array $found, array $active, bool $is_active ): int {
	$active = array_flip( $active );

	return max( [ 0, ...array_values( $is_active ? array_intersect_key( $found, $active ) : array_diff_key( $found, $active ) ) ] );
}

/**
 * Get the keys of the active plugins and themes, the must-use plugins, and the drop-ins.
 *
 * @since 2.8.0
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 * @return array<int, string> Keys such as "plugin:old-forms".
 */
function es_optimizer_content_get_active( array $sources ): array {
	return array_values( array_map( static fn ( array $source ): string => $source['type'] . ':' . $source['slug'], array_filter( $sources, static fn ( array $source ): bool => $source['active'] ) ) );
}

/**
 * Judge what a name means for visitors.
 *
 * @since 2.8.0
 * @param array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string} $entry  Entry of the name.
 * @param array<int, string>                                                                                                                                               $active Keys of the active plugins and themes.
 * @return string The list it belongs on: 'text', 'missing', 'saved', or 'unsure'; or an empty string when active code registers the name.
 */
function es_optimizer_content_judge( array $entry, array $active ): string {
	$level = es_optimizer_content_get_level( $entry['found'], $active, true );

	return match ( true ) {
		ES_SITE_OPTIMIZER_CONTENT_REGISTERED === $level => '',
		! es_optimizer_content_is_testable( $entry, $active ) && 'shortcode' === $entry['kind'], 'no' === $entry['seen'] => 'unsure',
		'yes' === $entry['seen'] => 'text',
		ES_SITE_OPTIMIZER_CONTENT_NAMED === $level => 'unsure',
		'shortcode' === $entry['kind'] => 'text',
		default => $entry['look'],
	};
}

/**
 * Check whether a page can show that a name is left behind: normal words in brackets are on the page too.
 *
 * @since 2.8.0
 * @param array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string} $entry  Entry of the name.
 * @param array<int, string>                                                                                                                                               $active Keys of the active plugins and themes.
 * @return bool Whether it is a shortcode without doubt that no active code registers.
 */
function es_optimizer_content_is_testable( array $entry, array $active ): bool {
	return 'shortcode' === $entry['kind']
		&& ES_SITE_OPTIMIZER_CONTENT_REGISTERED !== es_optimizer_content_get_level( $entry['found'], $active, true )
		&& ( 'certain' === $entry['look'] || ES_SITE_OPTIMIZER_CONTENT_REGISTERED === es_optimizer_content_get_level( $entry['found'], $active, false ) );
}

/**
 * Request a public page with the next shortcode, and note every shortcode of that page whose text shows up.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, step: string, after: int, posts: int, unread: int, unsearched: int, is_full: bool, signature: string, names: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>} $scan    Scan so far; it is changed.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>                                                                                                                                                                                                              $sources Installed plugins and themes.
 * @return bool True: a page that does not answer leaves its shortcodes untested, and does not end the scan.
 */
function es_optimizer_content_test_page( array &$scan, array $sources ): bool {
	$active = es_optimizer_content_get_active( $sources );
	$entry  = array_values( $scan['names'] )[ $scan['after'] ] ?? null;

	if ( null === $entry ) {
		$scan['step']  = 'done';
		$scan['after'] = 0;

		return true;
	}

	++$scan['after'];

	$place = '' === $entry['seen'] && es_optimizer_content_is_testable( $entry, $active ) ? es_optimizer_content_get_test_place( $entry['places'] ) : null;

	if ( null === $place ) {
		return true;
	}

	$page = es_optimizer_content_ask( $place['address'] );

	if ( null === $page ) {
		// The site does not answer itself, and each further request would only wait for the same.
		$scan['step']  = 'done';
		$scan['after'] = 0;

		return true;
	}

	es_optimizer_content_note_page( $scan, $page, $place['id'], $active );

	return true;
}

/**
 * Note for every shortcode of a page whether the page shows its text.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, step: string, after: int, posts: int, unread: int, unsearched: int, is_full: bool, signature: string, names: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>} $scan   Scan so far; it is changed.
 * @param string                                                                                                                                                                                                                                                                                                                         $page   What the page shows.
 * @param string                                                                                                                                                                                                                                                                                                                         $place  Post ID of the page.
 * @param array<int, string>                                                                                                                                                                                                                                                                                                             $active Keys of the active plugins and themes.
 */
function es_optimizer_content_note_page( array &$scan, string $page, string $place, array $active ): void {
	foreach ( $scan['names'] as $key => $entry ) {
		if ( '' === $entry['seen'] && in_array( $place, $entry['places'], true ) && es_optimizer_content_is_testable( $entry, $active ) ) {
			$scan['names'][ $key ]['seen'] = es_optimizer_content_is_seen( $page, $entry['name'] );
		}
	}
}

/**
 * Get the first place that has a page of its own which every visitor can open.
 *
 * @since 2.8.0
 * @param array<int, string> $places Post IDs and widget IDs.
 * @return array{id: string, address: string}|null Post ID and address, or null when there is none.
 */
function es_optimizer_content_get_test_place( array $places ): ?array {
	foreach ( array_filter( $places, ctype_digit( ... ) ) as $place ) {
		$post    = get_post( (int) $place );
		$address = $post instanceof WP_Post && '' === $post->post_password && is_post_publicly_viewable( $post ) ? get_permalink( $post->ID ) : false;

		if ( is_string( $address ) && es_optimizer_autoload_is_own_url( $address ) ) {
			return [
				'id'      => $place,
				'address' => $address,
			];
		}
	}

	return null;
}

/**
 * Request a page of this site as a visitor would, without a login.
 *
 * @since 2.8.0
 * @param string $address Address.
 * @return string|null What the page shows; an empty string when it cannot be judged, because it is an error, a redirect, or too long; or null when there was no answer.
 */
function es_optimizer_content_ask( string $address ): ?string {
	$response = es_optimizer_autoload_request_page(
		$address,
		[
			// A busy server can take longer than VIP's 3 seconds; this runs only when an administrator clicks.
			'timeout'             => 10.0, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
			'redirection'         => 0,
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's filter for requests to the site itself.
			'sslverify'           => (bool) apply_filters( 'https_local_ssl_verify', false ),
			'limit_response_size' => ES_SITE_OPTIMIZER_CONTENT_PAGE_BYTES,
			'headers'             => [ 'Cache-Control' => 'no-cache' ],
		],
		0
	);

	if ( is_wp_error( $response ) ) {
		return null;
	}

	$page = wp_remote_retrieve_body( $response );

	if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || strlen( $page ) >= ES_SITE_OPTIMIZER_CONTENT_PAGE_BYTES ) {
		return '';
	}

	// Descriptions for search engines and data for scripts repeat the content, but nobody sees them on the page.
	return trim( (string) preg_replace( '~<head\b.*?</head>|<!--.*?-->|<(script|style|template)\b.*?</\1\s*>~is', ' ', $page ) );
}

/**
 * Check whether a page shows a shortcode as text.
 *
 * @since 2.8.0
 * @param string $page What the page shows.
 * @param string $name Shortcode.
 * @return string 'yes', 'no', or an empty string when the page cannot be judged.
 */
function es_optimizer_content_is_seen( string $page, string $name ): string {
	if ( '' === $page ) {
		return '';
	}

	return 1 === preg_match( '~\[' . preg_quote( $name, '~' ) . '(?![\w-])~', $page ) ? 'yes' : 'no';
}

/**
 * Get the lists of a scan: the names on them, those in the most published places first.
 *
 * What WordPress knows by now, because its plugin is back, is left out.
 *
 * @since 2.8.0
 * @param array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}> $names   Entries of the scan by key.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>                                                               $sources Installed plugins and themes.
 * @return array{text: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>, missing: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>, saved: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>, unsure: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>} Entries by list and key.
 */
function es_optimizer_content_get_lists( array $names, array $sources ): array {
	$active = es_optimizer_content_get_active( $sources );
	$lists  = [
		'text'    => [],
		'missing' => [],
		'saved'   => [],
		'unsure'  => [],
	];

	uasort( $names, static fn ( array $one, array $other ): int => [ $other['published'], $other['count'], $one['name'] ] <=> [ $one['published'], $one['count'], $other['name'] ] );

	foreach ( $names as $key => $entry ) {
		$list = es_optimizer_content_is_known( $entry['kind'], $entry['name'] ) ? '' : es_optimizer_content_judge( $entry, $active );

		if ( isset( $lists[ $list ] ) ) {
			$lists[ $list ][ $key ] = $entry;
		}
	}

	return $lists;
}

/**
 * Identify the installed plugins and themes, and which of them are active. When one goes, its shortcodes and blocks go too.
 *
 * Versions are left out: an update hardly ever takes a shortcode or block away.
 *
 * @since 2.8.0
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 * @return string Signature.
 */
function es_optimizer_content_get_signature( array $sources ): string {
	return hash( 'sha256', implode( '|', array_map( static fn ( array $source ): string => $source['type'] . ':' . $source['slug'] . ( $source['active'] ? ':active' : '' ), $sources ) ) );
}
