<?php
/**
 * Left-behind shortcodes and blocks: what the content of the site uses, but WordPress does not know any more.
 *
 * This file reads the content and keeps the scan. The file content-code.php then finds out what each name means.
 * Nothing here changes content.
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
const ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION = 'es_optimizer_content_scan';

/**
 * Seconds a scan works per click.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_CONTENT_SCAN_SECONDS = 15.0;

/**
 * Parts of a scan, in their order.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_CONTENT_STEPS = [ 'widgets', 'published', 'others', 'code', 'pages', 'done' ];

/**
 * Most posts read together.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_CONTENT_BATCH_ROWS = 200;

/**
 * Most bytes of content read together. A post that is larger on its own is read alone.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_CONTENT_BATCH_BYTES = 4194304;

/**
 * Largest post that is read, in bytes.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_CONTENT_MAX_BYTES = 16777216;

/**
 * Most different names a scan keeps.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_CONTENT_MAX_NAMES = 300;

/**
 * Most places a scan keeps for each name. Published posts are read first, so they have precedence.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_CONTENT_MAX_PLACES = 50;

/**
 * Get a scan that has read nothing yet.
 *
 * @since 2.8.0
 * @param string $signature Identifies the installed and active plugins and themes that the scan applies to.
 * @return array{time: int, seconds: float, step: string, after: int, posts: int, unread: int, unsearched: int, is_full: bool, signature: string, names: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>} Scan.
 */
function es_optimizer_content_new_scan( string $signature ): array {
	return [
		'time'       => 0,
		'seconds'    => 0.0,
		'step'       => ES_SITE_OPTIMIZER_CONTENT_STEPS[0],
		'after'      => 0,
		'posts'      => 0,
		'unread'     => 0,
		'unsearched' => 0,
		'is_full'    => false,
		'signature'  => $signature,
		'names'      => [],
	];
}

/**
 * Look for left-behind shortcodes and blocks, or go on with a scan that ran out of time, and keep the result.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether to go on is the user's choice, not a mode.
 * @param bool  $go_on   Whether to go on with the last scan.
 * @param float $seconds Seconds after which the request begins nothing new.
 * @return string How it went: 'scanned', 'scan_paused', 'scan_failed', or 'busy' when another search runs.
 */
function es_optimizer_content_scan( bool $go_on, float $seconds = ES_SITE_OPTIMIZER_CONTENT_SCAN_SECONDS ): string {
	if ( ! es_optimizer_autoload_lock_search() ) {
		return 'busy';
	}

	$start     = microtime( true );
	$sources   = es_optimizer_content_get_sources();
	$signature = es_optimizer_content_get_signature( $sources );
	$scan      = $go_on ? es_optimizer_content_get_scan() : null;

	// What was read with other plugins can miss names, so a scan only goes on with the same ones.
	if ( null === $scan || 'done' === $scan['step'] || $scan['signature'] !== $signature ) {
		$scan = es_optimizer_content_new_scan( $signature );
	}

	do {
		$works = match ( $scan['step'] ) {
			'widgets' => es_optimizer_content_read_widgets( $scan ),
			'published', 'others' => es_optimizer_content_read_posts( $scan ),
			'code' => es_optimizer_content_search_source( $scan, $sources ),
			default => es_optimizer_content_test_page( $scan, $sources ),
		};
	} while ( $works && 'done' !== $scan['step'] && microtime( true ) < $start + $seconds );

	$scan['time']     = time();
	$scan['seconds'] += microtime( true ) - $start;
	$is_kept          = es_optimizer_content_save_scan( $scan );

	es_optimizer_autoload_unlock_search();

	return match ( true ) {
		! $works, ! $is_kept => 'scan_failed',
		'done' === $scan['step'] => 'scanned',
		default => 'scan_paused',
	};
}

/**
 * Get the part of a scan that follows another.
 *
 * @since 2.8.0
 * @param string $step Part that is finished.
 * @return string Next part.
 */
function es_optimizer_content_next_step( string $step ): string {
	return ES_SITE_OPTIMIZER_CONTENT_STEPS[ 1 + (int) array_search( $step, ES_SITE_OPTIMIZER_CONTENT_STEPS, true ) ] ?? 'done';
}

/**
 * Keep a scan.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, step: string, after: int, posts: int, unread: int, unsearched: int, is_full: bool, signature: string, names: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>} $scan Scan.
 * @return bool Whether it was kept.
 */
function es_optimizer_content_save_scan( array $scan ): bool {
	return update_option( ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION, $scan, false );
}

/**
 * Read the last scan.
 *
 * @since 2.8.0
 * @return array{time: int, seconds: float, step: string, after: int, posts: int, unread: int, unsearched: int, is_full: bool, signature: string, names: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>}|null Scan, or null when none is kept.
 */
function es_optimizer_content_get_scan(): ?array {
	$kept = get_option( ES_SITE_OPTIMIZER_CONTENT_SCAN_OPTION );

	if ( ! is_array( $kept ) || ! is_array( $kept['names'] ?? null ) || ! in_array( $kept['step'] ?? '', ES_SITE_OPTIMIZER_CONTENT_STEPS, true ) ) {
		return null;
	}

	$scan = es_optimizer_content_new_scan( es_optimizer_autoload_to_string( $kept['signature'] ?? '' ) );

	foreach ( [ 'time', 'after', 'posts', 'unread', 'unsearched' ] as $number ) {
		$scan[ $number ] = es_optimizer_autoload_to_int( $kept[ $number ] ?? 0 );
	}

	$scan['seconds'] = is_float( $kept['seconds'] ?? null ) ? $kept['seconds'] : 0.0;
	$scan['step']    = es_optimizer_autoload_to_string( $kept['step'] );
	$scan['is_full'] = true === ( $kept['is_full'] ?? false );

	foreach ( array_filter( $kept['names'], is_array( ... ) ) as $entry ) {
		$entry = es_optimizer_content_unpack_entry( $entry );

		$scan['names'][ $entry['kind'] . ':' . $entry['name'] ] = $entry;
	}

	return $scan;
}

/**
 * Read the entry of a name as it came from the database.
 *
 * @since 2.8.0
 * @param array<array-key, mixed> $kept Entry as it was kept.
 * @return array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string} Entry.
 */
function es_optimizer_content_unpack_entry( array $kept ): array {
	$entry = [
		'kind'      => es_optimizer_autoload_to_string( $kept['kind'] ?? '' ),
		'name'      => es_optimizer_autoload_to_string( $kept['name'] ?? '' ),
		'look'      => es_optimizer_autoload_to_string( $kept['look'] ?? '' ),
		'sample'    => es_optimizer_autoload_to_string( $kept['sample'] ?? '' ),
		'count'     => es_optimizer_autoload_to_int( $kept['count'] ?? 0 ),
		'published' => es_optimizer_autoload_to_int( $kept['published'] ?? 0 ),
		'places'    => array_values( array_map( es_optimizer_autoload_to_string( ... ), is_array( $kept['places'] ?? null ) ? $kept['places'] : [] ) ),
		'found'     => [],
		'seen'      => es_optimizer_autoload_to_string( $kept['seen'] ?? '' ),
	];

	foreach ( array_map( es_optimizer_autoload_to_int( ... ), is_array( $kept['found'] ?? null ) ? $kept['found'] : [] ) as $source => $level ) {
		$entry['found'][ (string) $source ] = $level;
	}

	return $entry;
}

/**
 * Read the widgets that the site shows, and note the unknown names in them.
 *
 * Only the widgets of WordPress that hold free text can have shortcodes or blocks.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, step: string, after: int, posts: int, unread: int, unsearched: int, is_full: bool, signature: string, names: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>} $scan Scan so far; it is changed.
 * @return bool True: widgets are options, which WordPress reads for every page.
 */
function es_optimizer_content_read_widgets( array &$scan ): bool {
	foreach ( es_optimizer_content_get_widgets() as $widget ) {
		es_optimizer_content_note( $scan, es_optimizer_content_find_names( es_optimizer_content_widget_text( $widget ) ), $widget, true );
	}

	$scan['step'] = es_optimizer_content_next_step( $scan['step'] );

	return true;
}

/**
 * List the widgets in the widget areas of the active theme.
 *
 * @since 2.8.0
 * @return array<int, string> Widget IDs, such as "block-3".
 */
function es_optimizer_content_get_widgets(): array {
	$found = [];

	foreach ( array_filter( (array) get_option( 'sidebars_widgets', [] ), is_array( ... ) ) as $area => $widgets ) {
		if ( 'wp_inactive_widgets' !== $area && ! str_starts_with( (string) $area, 'orphaned_widgets' ) ) {
			array_push( $found, ...array_values( array_filter( $widgets, is_string( ... ) ) ) );
		}
	}

	return $found;
}

/**
 * Get the free text of a widget.
 *
 * @since 2.8.0
 * @param string $widget Widget ID.
 * @return string Text, or an empty string for a widget of another kind.
 */
function es_optimizer_content_widget_text( string $widget ): string {
	$parts = explode( '-', $widget );
	$field = match ( $parts[0] ) {
		'block', 'custom_html' => 'content',
		'text' => 'text',
		default => '',
	};

	if ( '' === $field || 2 !== count( $parts ) ) {
		return '';
	}

	$kept = es_optimizer_support_to_arrays( get_option( 'widget_' . $parts[0] ) );

	return es_optimizer_autoload_to_string( $kept[ (int) $parts[1] ][ $field ] ?? '' );
}

/**
 * List the types of posts whose content visitors can see: pages, posts, products, synced patterns, menus, and templates.
 *
 * @since 2.8.0
 * @return non-empty-array<int, string> Post types.
 */
function es_optimizer_content_get_post_types(): array {
	$types = array_diff( array_values( get_post_types( [ 'public' => true ] ) ), [ 'attachment' ] );

	return array_values( array_unique( [ 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', ...$types ] ) );
}

/**
 * Read the next posts, and note the unknown names in them.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, step: string, after: int, posts: int, unread: int, unsearched: int, is_full: bool, signature: string, names: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>} $scan Scan so far; it is changed.
 * @return bool Whether the database could be read.
 */
function es_optimizer_content_read_posts( array &$scan ): bool {
	$is_published = 'published' === $scan['step'];
	$sizes        = es_optimizer_content_list_posts( $is_published, $scan['after'] );

	if ( null === $sizes ) {
		return false;
	}

	if ( [] === $sizes ) {
		$scan['step']  = es_optimizer_content_next_step( $scan['step'] );
		$scan['after'] = 0;

		return true;
	}

	$ids      = es_optimizer_content_split_first( $sizes );
	$is_large = $sizes[ $ids[0] ] > ES_SITE_OPTIMIZER_CONTENT_MAX_BYTES;
	$posts    = $is_large ? [] : es_optimizer_content_get_posts( $ids );

	if ( null === $posts ) {
		return false;
	}

	foreach ( $posts as $post ) {
		$uses = es_optimizer_content_find_names( $post['text'] );

		if ( [] !== $uses && es_optimizer_content_is_in_use( $post['id'], $post['type'] ) ) {
			es_optimizer_content_note( $scan, $uses, (string) $post['id'], $is_published );
		}
	}

	$scan['after']   = max( $ids );
	$scan['posts']  += count( $ids );
	$scan['unread'] += (int) $is_large;

	return true;
}

/**
 * List the next posts with the size of their content.
 *
 * @since 2.8.0
 * @param bool $is_published Whether to list the published posts, or the others: drafts, scheduled, private, and pending ones.
 * @param int  $after        List the posts after this ID.
 * @return array<int, int>|null Sizes in bytes by post ID, or null when the database cannot be read.
 */
function es_optimizer_content_list_posts( bool $is_published, int $after ): ?array {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return null;
	}

	$types  = es_optimizer_content_get_post_types();
	$status = $is_published ? 'post_status = %s' : 'post_status NOT IN (%s, %s, %s, %s)';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The content as it is stored; the added parts hold placeholders only.
	$rows = $database->get_results(
		(string) $database->prepare(
			'SELECT ID, LENGTH(post_content) + LENGTH(post_excerpt) AS bytes FROM %i WHERE ID > %d AND ' . $status . ' AND post_type IN (' . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ') ORDER BY ID LIMIT %d',
			[ $database->posts, $after, ...( $is_published ? [ 'publish' ] : [ 'publish', 'trash', 'auto-draft', 'inherit' ] ), ...$types, ES_SITE_OPTIMIZER_CONTENT_BATCH_ROWS ]
		),
		'ARRAY_A'
	);
	// phpcs:enable

	if ( ! is_array( $rows ) || '' !== $database->last_error ) {
		return null;
	}

	$sizes = [];

	foreach ( es_optimizer_support_to_arrays( $rows ) as $row ) {
		$sizes[ es_optimizer_autoload_to_int( $row['ID'] ?? 0 ) ] = es_optimizer_autoload_to_int( $row['bytes'] ?? 0 );
	}

	return $sizes;
}

/**
 * Get the first posts of a list that are read together.
 *
 * @since 2.8.0
 * @param non-empty-array<int, int> $sizes Sizes in bytes by post ID.
 * @return non-empty-array<int, int> Post IDs, at least one.
 */
function es_optimizer_content_split_first( array $sizes ): array {
	$ids   = [ array_key_first( $sizes ) ];
	$total = $sizes[ $ids[0] ];

	foreach ( array_slice( $sizes, 1, null, true ) as $id => $bytes ) {
		$total += $bytes;

		if ( $total > ES_SITE_OPTIMIZER_CONTENT_BATCH_BYTES ) {
			break;
		}

		$ids[] = $id;
	}

	return $ids;
}

/**
 * Read the content of posts.
 *
 * @since 2.8.0
 * @param non-empty-array<int, int> $ids Post IDs.
 * @return array<int, array{id: int, type: string, text: string}>|null Posts, or null when the database cannot be read.
 */
function es_optimizer_content_get_posts( array $ids ): ?array {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return null;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The content as it is stored; the added part holds placeholders only.
	$rows = $database->get_results(
		(string) $database->prepare(
			'SELECT ID, post_type, post_content, post_excerpt FROM %i WHERE ID IN (' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY ID',
			[ $database->posts, ...$ids ]
		),
		'ARRAY_A'
	);
	// phpcs:enable

	if ( ! is_array( $rows ) || '' !== $database->last_error ) {
		return null;
	}

	return array_map(
		static fn ( array $row ): array => [
			'id'   => es_optimizer_autoload_to_int( $row['ID'] ?? 0 ),
			'type' => es_optimizer_autoload_to_string( $row['post_type'] ?? '' ),
			'text' => es_optimizer_autoload_to_string( $row['post_content'] ?? '' ) . "\n" . es_optimizer_autoload_to_string( $row['post_excerpt'] ?? '' ),
		],
		array_values( es_optimizer_support_to_arrays( $rows ) )
	);
}

/**
 * Check whether the site uses a post: a template belongs to one theme, and only those of the active theme count.
 *
 * @since 2.8.0
 * @param int    $post_id Post ID.
 * @param string $type    Post type.
 * @return bool Whether it does.
 */
function es_optimizer_content_is_in_use( int $post_id, string $type ): bool {
	return ! in_array( $type, [ 'wp_template', 'wp_template_part' ], true ) || true === has_term( get_stylesheet(), 'wp_theme', $post_id );
}

/**
 * Note where names are used.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, step: string, after: int, posts: int, unread: int, unsearched: int, is_full: bool, signature: string, names: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>} $scan         Scan so far; it is changed.
 * @param array<string, array{kind: string, name: string, look: string, sample: string}>|null                                                                                                                                                                                                                                            $uses         Names found there, or null when the text could not be read.
 * @param string                                                                                                                                                                                                                                                                                                                         $place        Post ID or widget ID.
 * @param bool                                                                                                                                                                                                                                                                                                                           $is_published Whether visitors can see the place.
 */
function es_optimizer_content_note( array &$scan, ?array $uses, string $place, bool $is_published ): void {
	$scan['unread'] += null === $uses ? 1 : 0;

	foreach ( $uses ?? [] as $key => $use ) {
		if ( ! isset( $scan['names'][ $key ] ) && count( $scan['names'] ) >= ES_SITE_OPTIMIZER_CONTENT_MAX_NAMES ) {
			$scan['is_full'] = true;
			continue;
		}

		$entry = $scan['names'][ $key ] ?? [
			'count'     => 0,
			'published' => 0,
			'places'    => [],
			'found'     => [],
			'seen'      => '',
		] + $use;

		// One clear use settles what the name is.
		if ( in_array( $use['look'], [ 'certain', 'missing' ], true ) && $entry['look'] !== $use['look'] ) {
			$entry['look']   = $use['look'];
			$entry['sample'] = $use['sample'];
		}

		if ( count( $entry['places'] ) < ES_SITE_OPTIMIZER_CONTENT_MAX_PLACES ) {
			$entry['places'][] = $place;
		}

		++$entry['count'];
		$entry['published']   += $is_published ? 1 : 0;
		$scan['names'][ $key ] = $entry;
	}
}

/**
 * Check whether WordPress knows a shortcode or block at this moment.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.StaticAccess") WordPress gives access to its registry only in this way.
 * @param string $kind 'shortcode' or 'block'.
 * @param string $name Name.
 * @return bool Whether it does.
 */
function es_optimizer_content_is_known( string $kind, string $name ): bool {
	return 'block' === $kind ? WP_Block_Type_Registry::get_instance()->is_registered( $name ) : shortcode_exists( $name );
}

/**
 * Find the shortcodes and blocks in a text that WordPress does not know.
 *
 * @since 2.8.0
 * @param string $text Content.
 * @return array<string, array{kind: string, name: string, look: string, sample: string}>|null Names by key, such as "shortcode:old_form", or null when the text could not be searched.
 */
function es_optimizer_content_find_names( string $text ): ?array {
	$blocks     = str_contains( $text, '<!-- wp:' ) ? es_optimizer_content_find_blocks( $text ) : [];
	$shortcodes = str_contains( $text, '[' ) ? es_optimizer_content_find_shortcodes( $text ) : [];

	return null === $blocks || null === $shortcodes ? null : $blocks + $shortcodes;
}

/**
 * Find the blocks in a text that WordPress does not know.
 *
 * WordPress prints what such a block has saved. One that saves nothing, because the server draws it, leaves nothing on the page.
 *
 * @since 2.8.0
 * @param string $text Content.
 * @return array<string, array{kind: string, name: string, look: string, sample: string}>|null Blocks by key, each with the look 'missing' or 'saved', or null when the text could not be searched.
 */
function es_optimizer_content_find_blocks( string $text ): ?array {
	// The last part is there when the block ends right after its beginning. WordPress never saves "--" in the settings of a block.
	if ( false === preg_match_all( '~<!--\s+wp:([a-z][a-z0-9_-]*(?:/[a-z][a-z0-9_-]*)?)\s((?:[^-]++|-(?!->))*+)-->(\s*+<!--\s+/wp:\1\s)?~', $text, $matches, PREG_SET_ORDER ) ) {
		return null;
	}

	$found = [];

	foreach ( $matches as $match ) {
		$name = str_contains( $match[1], '/' ) ? $match[1] : 'core/' . $match[1];

		$found[ 'block:' . $name ] ??= [
			'kind'   => 'block',
			'name'   => $name,
			'look'   => 'saved',
			'sample' => '',
		];

		// One use that leaves nothing on the page is enough.
		if ( str_ends_with( $match[2], '/' ) || isset( $match[3] ) ) {
			$found[ 'block:' . $name ]['look'] = 'missing';
		}
	}

	return array_filter( $found, static fn ( array $entry ): bool => ! es_optimizer_content_is_known( 'block', $entry['name'] ) );
}

/**
 * Find the shortcodes in a text that WordPress does not know.
 *
 * Text in the block for shortcodes is always meant as one. Code examples are left out.
 *
 * @since 2.8.0
 * @param string $text Content.
 * @return array<string, array{kind: string, name: string, look: string, sample: string}>|null Shortcodes by key, each with the look 'certain' or 'word', or null when the text could not be searched.
 */
function es_optimizer_content_find_shortcodes( string $text ): ?array {
	if ( false === preg_match_all( '~<!--\s+wp:shortcode\s+-->(.*?)<!--\s+/wp:shortcode\s+-->~s', $text, $blocks ) ) {
		return null;
	}

	$text = preg_replace( '~<!--.*?-->|<(script|style|pre|code)\b[^>]*+>.*?</\1\s*+>~is', ' ', $text );
	$text = preg_replace( '~</?(?:p|div|h[1-6]|li|ul|ol|dl|dt|dd|table|thead|tbody|tr|td|th|br|hr|blockquote|center|figure|figcaption|section|article|aside|header|footer|main)\b[^>]*+>~i', "\n", $text ?? '' );

	if ( null === $text || '' === $text ) {
		return null;
	}

	$found = es_optimizer_content_match_shortcodes( implode( "\n", $blocks[1] ), true );

	foreach ( es_optimizer_content_match_shortcodes( $text, false ) as $key => $use ) {
		$found[ $key ] = 'certain' === ( $found[ $key ]['look'] ?? '' ) ? $found[ $key ] : $use;
	}

	return $found;
}

/**
 * Get the unknown shortcodes of a text without comments and code examples.
 *
 * @since 2.8.0
 * @param string $text       Text.
 * @param bool   $is_certain Whether the text is known to hold shortcodes, and no normal words in brackets.
 * @return array<string, array{kind: string, name: string, look: string, sample: string}> Shortcodes by key.
 */
function es_optimizer_content_match_shortcodes( string $text, bool $is_certain ): array {
	preg_match_all( '~\[/([\w-]{1,100})\]~', $text, $ends );
	preg_match_all( '~(\[?)\[(?=[\w-]*[a-z])([a-z0-9][\w-]{0,99})(?=[\s/\]])([^\[\]]*+)\](\]?)~i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

	$found = [];
	$ends  = array_fill_keys( $ends[1], true );

	foreach ( $matches as $match ) {
		$name = $match[2][0];
		$key  = 'shortcode:' . $name;

		// Two brackets on both sides show a shortcode on purpose.
		if ( ( '[' === $match[1][0] && ']' === $match[4][0] ) || 'certain' === ( $found[ $key ]['look'] ?? '' ) || es_optimizer_content_is_known( 'shortcode', $name ) ) {
			continue;
		}

		$offset = $match[0][1] + strlen( $match[1][0] );
		$tag    = '[' . $name . $match[3][0] . ']';
		$look   = $is_certain || isset( $ends[ $name ] ) ? 'certain' : es_optimizer_content_judge_tag( $text, $offset, $name, $match[3][0] );

		if ( '' !== $look ) {
			$found[ $key ] = [
				'kind'   => 'shortcode',
				'name'   => $name,
				'look'   => $look,
				'sample' => es_optimizer_content_shorten( $tag ),
			];
		}
	}

	return $found;
}

/**
 * Judge whether something in brackets is a shortcode or normal text.
 *
 * @since 2.8.0
 * @param string $text     Text.
 * @param int    $offset   Where the first bracket is.
 * @param string $name     First word in the brackets.
 * @param string $settings What follows the word in the brackets.
 * @return string 'certain' for a shortcode, 'word' for a single word that can be either, or an empty string for normal text.
 */
function es_optimizer_content_judge_tag( string $text, int $offset, string $name, string $settings ): string {
	$before = $offset > 0 ? $text[ $offset - 1 ] : ' ';
	$next   = $text[ $offset + strlen( $name . $settings ) + 2 ] ?? ' ';

	// A backslash before the bracket starts a formula.
	if ( '\\' === $before ) {
		return '';
	}

	// Settings such as id="4", or a slash at the end. The settings of a link within the brackets do not count.
	if ( 1 === preg_match( '~(?:^|\s)[\w-]+=\S|=\s*["\'&]|(?:^|[\s"\'])/$~', wp_strip_all_tags( $settings ) ) ) {
		return 'certain';
	}

	// An item of a list in code, such as items[old_form], or a link in Markdown.
	return '(' === $next || 1 === preg_match( '~\w~', $before ) ? '' : es_optimizer_content_judge_word( $text, $offset, $name, trim( $settings ) );
}

/**
 * Judge words in brackets that nothing else marks as a shortcode.
 *
 * @since 2.8.0
 * @param string $text   Text.
 * @param int    $offset Where the first bracket is.
 * @param string $name   First word.
 * @param string $more   The other words, if any.
 * @return string 'certain', 'word', or an empty string, as es_optimizer_content_judge_tag().
 */
function es_optimizer_content_judge_word( string $text, int $offset, string $name, string $more ): string {
	$length = strlen( $name );

	return match ( true ) {
		// Few shortcodes have a capital letter, but many remarks in brackets do.
		strtolower( $name ) !== $name => '',
		str_contains( $name, '_' ) => 'certain',
		'' !== $more => '',
		$length > 2 && es_optimizer_content_is_alone( $text, $offset ) => 'certain',
		// Shorter ones are mostly added to quotations, as in "[the]".
		$length > 3 => 'word',
		default => '',
	};
}

/**
 * Check whether a line of a text holds nothing but things in brackets.
 *
 * @since 2.8.0
 * @param string $text   Text.
 * @param int    $offset Position in the line.
 * @return bool Whether it does.
 */
function es_optimizer_content_is_alone( string $text, int $offset ): bool {
	$start = strrpos( $text, "\n", $offset - strlen( $text ) );
	$end   = strpos( $text, "\n", $offset );
	$start = false === $start ? 0 : $start;
	$line  = substr( $text, $start, ( false === $end ? strlen( $text ) : $end ) - $start );
	$rest  = preg_replace( '~\[[^\[\]]*+\]|&nbsp;|&#160;|\xC2\xA0~', '', $line ) ?? $line;

	return '' === wp_strip_all_tags( $rest );
}

/**
 * Shorten a shortcode for the list.
 *
 * @since 2.8.0
 * @param string $tag Shortcode with its settings.
 * @return string Text of at most 100 characters, which every database can keep.
 */
function es_optimizer_content_shorten( string $tag ): string {
	$tag = wp_strip_all_tags( $tag, true );

	return wp_encode_emoji( mb_strlen( $tag ) > 100 ? mb_substr( $tag, 0, 99 ) . '…' : $tag );
}
