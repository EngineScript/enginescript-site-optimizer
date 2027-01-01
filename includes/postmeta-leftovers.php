<?php
/**
 * Post meta that a removed plugin or theme left behind: finding it, saving it as an SQL file, and
 * deleting it from the posts of a type.
 *
 * Only a key that no installed code has, that nothing registers, and that belongs to no ACF field can
 * be deleted, and only after its values were downloaded.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Transient that keeps the record of the values an administrator downloaded.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_META_EXPORT_TRANSIENT = 'es_optimizer_meta_export';

/**
 * Values read or deleted by one query.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_META_BATCH_ROWS = 1000;

/**
 * Rows whose IDs and sizes are listed by one query.
 *
 * The database goes through all the values of a key for each list, however short the list is.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_META_LIST_ROWS = 20000;

/**
 * Seconds that one request may take. Half of them is for the check before a deletion, or for the search of the database for names.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_META_DELETE_SECONDS = 20.0;

/**
 * Keep the keys that a removed plugin or theme left behind.
 *
 * The code search must have read every file and found the key nowhere. A key is not left behind when
 * WordPress, WooCommerce, or an ACF field defines it, when code has registered it, when it starts like
 * an installed plugin or theme, or when WordPress itself wrote it in a recorded save.
 *
 * @since 2.8.0
 * @param array<int, string>                                                                                                                                                                                                                                                                                                                                                           $keys      Meta keys.
 * @param string                                                                                                                                                                                                                                                                                                                                                                       $post_type Post type.
 * @param array{sources: array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>, acf: array<string, array{field: string, label: string, group: string, group_id: int, status: string}>, writers: array<string, string>, code: array<array-key, array{found: array<int, string>, searched: bool}>, rest: array<int, string>} $context   Evidence for the post type.
 * @return array<int, string> Keys left behind, in their order.
 */
function es_optimizer_meta_find_leftovers( array $keys, string $post_type, array $context ): array {
	$registered = get_registered_meta_keys( 'post' ) + get_registered_meta_keys( 'post', $post_type );
	$leftovers  = [];

	foreach ( $keys as $key ) {
		if ( ! es_optimizer_leftovers_is_unfound( $context['code'][ $key ] ?? null ) || isset( $registered[ $key ] ) || 'core' === ( $context['writers'][ $key ] ?? '' ) ) {
			continue;
		}

		if ( in_array( es_optimizer_meta_describe_key( $key, $context )['type'], [ 'orphan', 'removed' ], true ) ) {
			$leftovers[] = $key;
		}
	}

	return $leftovers;
}

/**
 * Read the values of a key in the posts of a type, in batches of limited size.
 *
 * MySQL compares keys without regard to case or accents, so the bytes of the key are compared as well.
 * The drafts that WordPress creates when "Add New" is opened are left out, as in the scan.
 *
 * @since 2.8.0
 * @param wpdb   $database  WordPress database.
 * @param string $post_type Post type.
 * @param string $key       Meta key.
 * @return Generator<int, array<int, array{id: int, post: int, value: string|null}>|null> Batches of rows in the order of their IDs. After a failed read comes null, and nothing more.
 */
function es_optimizer_meta_read_values( wpdb $database, string $post_type, string $key ): Generator {
	$after = 0;

	do {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored values, not cached copies, are saved and deleted.
		$sizes = $database->get_results(
			(string) $database->prepare(
				"SELECT pm.meta_id, LENGTH(pm.meta_value) AS bytes FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND HEX(pm.meta_key) = %s AND p.post_type = %s AND p.post_status <> 'auto-draft' AND pm.meta_id > %d ORDER BY pm.meta_id LIMIT %d",
				$database->postmeta,
				$database->posts,
				$key,
				strtoupper( bin2hex( $key ) ),
				$post_type,
				$after,
				ES_SITE_OPTIMIZER_META_LIST_ROWS
			),
			'ARRAY_A'
		);
		// phpcs:enable

		if ( ! is_array( $sizes ) || '' !== $database->last_error ) {
			yield null;

			return;
		}

		$found = count( $sizes );

		foreach ( es_optimizer_meta_split_by_size( $sizes ) as $ids ) {
			$rows = es_optimizer_meta_read_rows( $database, $ids );

			yield $rows;

			if ( null === $rows ) {
				return;
			}

			$after = max( $ids );
		}
	} while ( $found >= ES_SITE_OPTIMIZER_META_LIST_ROWS );
}

/**
 * Divide rows into groups whose values are read together.
 *
 * @since 2.8.0
 * @param array<int, mixed> $sizes Database rows with the ID and size of each value.
 * @return array<int, non-empty-array<int, int>> Meta IDs, in groups of at most 1,000 values and 1 MB. A larger value is alone in its group.
 */
function es_optimizer_meta_split_by_size( array $sizes ): array {
	$groups = [];
	$group  = 0;
	$total  = 0;

	foreach ( array_filter( $sizes, is_array( ... ) ) as $row ) {
		$bytes  = es_optimizer_autoload_to_int( $row['bytes'] ?? 0 );
		$total += $bytes;
		$full   = $total > ES_SITE_OPTIMIZER_LEFTOVERS_BATCH_BYTES || count( $groups[ $group ] ?? [] ) >= ES_SITE_OPTIMIZER_META_BATCH_ROWS;

		if ( $full && isset( $groups[ $group ] ) ) {
			++$group;
			$total = $bytes;
		}

		$groups[ $group ][] = es_optimizer_autoload_to_int( $row['meta_id'] ?? 0 );
	}

	return $groups;
}

/**
 * Read meta rows by ID.
 *
 * @since 2.8.0
 * @param wpdb                      $database WordPress database.
 * @param non-empty-array<int, int> $ids      Meta IDs.
 * @return array<int, array{id: int, post: int, value: string|null}>|null Rows, or null when the database cannot be read.
 */
function es_optimizer_meta_read_rows( wpdb $database, array $ids ): ?array {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The stored values; the IN list holds placeholders only.
	$found = $database->get_results(
		(string) $database->prepare(
			'SELECT meta_id, post_id, meta_value FROM %i WHERE meta_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY meta_id',
			array_merge( [ $database->postmeta ], $ids )
		),
		'ARRAY_A'
	);
	// phpcs:enable

	if ( ! is_array( $found ) || '' !== $database->last_error ) {
		return null;
	}

	return array_map(
		static fn ( array $row ): array => [
			'id'    => es_optimizer_autoload_to_int( $row['meta_id'] ?? 0 ),
			'post'  => es_optimizer_autoload_to_int( $row['post_id'] ?? 0 ),
			'value' => isset( $row['meta_value'] ) ? es_optimizer_autoload_to_string( $row['meta_value'] ) : null,
		],
		$found
	);
}

/**
 * Add a row to the digest of a key's values.
 *
 * @since 2.8.0
 * @param HashContext                                   $digest Digest so far.
 * @param array{id: int, post: int, value: string|null} $row    Row.
 */
function es_optimizer_meta_digest_row( HashContext $digest, array $row ): void {
	hash_update( $digest, $row['id'] . '|' . $row['post'] . '|' . ( null === $row['value'] ? 'null' : strlen( $row['value'] ) ) . '|' . ( $row['value'] ?? '' ) );
}

/**
 * Write the SQL file with the values of some keys.
 *
 * The rows keep their meta IDs, and the import passes over an ID that the table still has. So it puts back
 * what is missing, and never adds a second copy of a value that is still there or was already put back.
 *
 * @since 2.8.0
 * @param wpdb               $database  WordPress database.
 * @param string             $post_type Post type.
 * @param array<int, string> $keys      Meta keys.
 * @return Generator<int, string, mixed, array<array-key, string>|null> Parts of the file; it returns the digest of each key's values, or null when they could not be read to the end.
 */
function es_optimizer_meta_export_sql( wpdb $database, string $post_type, array $keys ): Generator {
	$digests = [];
	$count   = 0;

	yield es_optimizer_leftovers_sql_head( $database, 'post meta of the post type "' . $post_type . '"', 'A value that is still there, or was already put back, is left as it is.' );

	foreach ( $keys as $key ) {
		$digest = hash_init( 'sha256' );

		foreach ( es_optimizer_meta_read_values( $database, $post_type, $key ) as $batch ) {
			if ( null === $batch ) {
				yield "\n-- Not complete: the database could not be read.\n";

				return null;
			}

			$rows = [];

			foreach ( $batch as $row ) {
				es_optimizer_meta_digest_row( $digest, $row );
				$rows[] = [
					'meta_id'    => $row['id'],
					'post_id'    => $row['post'],
					'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A column of the SQL file, not a query.
					'meta_value' => $row['value'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A column of the SQL file, not a query.
				];
			}

			if ( [] !== $rows ) {
				$count += count( $rows );
				yield es_optimizer_leftovers_sql_insert( $database, 'INSERT IGNORE INTO', $database->postmeta, $rows );
			}
		}

		$digests[ $key ] = hash_final( $digest );
	}

	yield es_optimizer_leftovers_sql_end( $count );

	return $digests;
}

/**
 * Delete the values of keys that were left behind and downloaded: of all the keys, or of none.
 *
 * The downloaded file holds every one of them. If only some were deleted, the file would no longer match, and
 * importing it could put an old value beside a newer one.
 *
 * @since 2.8.0
 * @param string $post_type Post type.
 * @param mixed  $keys      Requested meta keys.
 * @param float  $seconds   Seconds after which no further key is checked.
 * @return array{changed: array<int, string>, skipped: array<string, int>, values: int} Keys deleted, the number skipped for each reason, and the number of values deleted.
 */
function es_optimizer_meta_delete_leftovers( string $post_type, mixed $keys, float $seconds = ES_SITE_OPTIMIZER_META_DELETE_SECONDS / 2.0 ): array {
	$result    = [
		'changed' => [],
		'skipped' => [],
	];
	$requested = es_optimizer_meta_normalize_keys( $keys, $result );
	$digests   = es_optimizer_leftovers_get_record( ES_SITE_OPTIMIZER_META_EXPORT_TRANSIENT, $post_type )['digests'];
	$refused   = es_optimizer_meta_check_leftovers( $post_type, $requested, $digests, $seconds );
	$values    = 0;

	if ( [] !== $refused ) {
		$result['skipped'] += $refused;
		es_optimizer_autoload_count_skipped( $result, 'held_back', count( $requested ) - array_sum( $refused ) );

		return $result + [ 'values' => 0 ];
	}

	foreach ( $requested as $key ) {
		$deleted = es_optimizer_meta_delete_key( $post_type, $key, $digests[ $key ] );

		if ( is_string( $deleted ) ) {
			es_optimizer_autoload_count_skipped( $result, $deleted, 1 );
			continue;
		}

		$result['changed'][] = $key;
		$values             += $deleted;
	}

	es_optimizer_history_add( 'postmeta_delete', $result['changed'], [ 'scope' => $post_type ] );

	return $result + [ 'values' => $values ];
}

/**
 * Check, before anything is deleted, whether every key can be.
 *
 * @since 2.8.0
 * @param string                   $post_type Post type.
 * @param array<int, string>       $keys      Meta keys.
 * @param array<array-key, string> $digests   Digests of the downloaded values by key.
 * @param float                    $seconds   Seconds after which no further key is checked.
 * @return array<string, int> Number of keys that cannot be deleted, by reason; none when all can be.
 */
function es_optimizer_meta_check_leftovers( string $post_type, array $keys, array $digests, float $seconds ): array {
	$deadline  = microtime( true ) + $seconds;
	$leftovers = es_optimizer_meta_find_leftovers( $keys, $post_type, es_optimizer_meta_context( $post_type ) );
	$reasons   = [];

	foreach ( $keys as $key ) {
		$found = match ( true ) {
			! in_array( $key, $leftovers, true ) => 'not_leftover',
			! isset( $digests[ $key ] ) => 'not_saved',
			microtime( true ) >= $deadline => 'out_of_time',
			default => es_optimizer_meta_read_downloaded( $post_type, $key, $digests[ $key ] ),
		};

		if ( is_string( $found ) ) {
			$reasons[] = $found;
		}
	}

	return array_count_values( $reasons );
}

/**
 * Read which rows hold the values of a key, when they are still the downloaded ones.
 *
 * @since 2.8.0
 * @param string $post_type Post type.
 * @param string $key       Meta key.
 * @param string $expected  Digest of the downloaded values.
 * @return array<int, int>|string Post IDs by meta ID, or the reason why the key cannot be deleted: 'changed_since' or 'delete_failed'.
 */
function es_optimizer_meta_read_downloaded( string $post_type, string $key, string $expected ): array|string {
	$database = es_optimizer_autoload_db();
	$digest   = hash_init( 'sha256' );
	$posts    = [];

	if ( null === $database ) {
		return 'delete_failed';
	}

	foreach ( es_optimizer_meta_read_values( $database, $post_type, $key ) as $batch ) {
		if ( null === $batch ) {
			return 'delete_failed';
		}

		foreach ( $batch as $row ) {
			es_optimizer_meta_digest_row( $digest, $row );
			$posts[ $row['id'] ] = $row['post'];
		}
	}

	return hash_equals( $expected, hash_final( $digest ) ) ? $posts : 'changed_since';
}

/**
 * Delete the values of one key, when they are still the downloaded ones.
 *
 * Every value is read and compared first, and exactly the rows that were read are deleted.
 *
 * @since 2.8.0
 * @param string $post_type Post type.
 * @param string $key       Meta key.
 * @param string $expected  Digest of the downloaded values.
 * @return int|string Number of values deleted, or the reason why the key was skipped: 'changed_since' or 'delete_failed'.
 */
function es_optimizer_meta_delete_key( string $post_type, string $key, string $expected ): int|string {
	$database = es_optimizer_autoload_db();
	$posts    = es_optimizer_meta_read_downloaded( $post_type, $key, $expected );
	$deleted  = 0;

	if ( null === $database || is_string( $posts ) ) {
		return is_string( $posts ) ? $posts : 'delete_failed';
	}

	foreach ( array_chunk( $posts, ES_SITE_OPTIMIZER_META_BATCH_ROWS, true ) as $chunk ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress deletes one row at a time, with two queries for each; the caches are cleared below. The IN list holds placeholders only.
		$done = $database->query(
			(string) $database->prepare(
				'DELETE FROM %i WHERE meta_id IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')',
				array_merge( [ $database->postmeta ], array_keys( $chunk ) )
			)
		);
		// phpcs:enable
		wp_cache_delete_multiple( array_values( array_unique( $chunk ) ), 'post_meta' );

		if ( ! is_int( $done ) ) {
			return 'delete_failed';
		}

		$deleted += $done;
	}

	// Queries that search by meta keep their results until this time changes.
	wp_cache_set_posts_last_changed();

	return $deleted;
}

/**
 * Count the values of a key, and read the newest one, so that an administrator can recognize them.
 *
 * @since 2.8.0
 * @param wpdb   $database  WordPress database.
 * @param string $post_type Post type.
 * @param string $key       Meta key.
 * @return array{values: int, bytes: int, newest: string} Number of values, their size, and the start of the newest one with its post.
 */
function es_optimizer_meta_get_key_details( wpdb $database, string $post_type, string $key ): array {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- What is about to be deleted, read once for the confirmation.
	$totals = $database->get_row(
		(string) $database->prepare(
			"SELECT COUNT(*) AS found, COALESCE(SUM(LENGTH(pm.meta_value)), 0) AS bytes, MAX(pm.meta_id) AS newest FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND HEX(pm.meta_key) = %s AND p.post_type = %s AND p.post_status <> 'auto-draft'",
			$database->postmeta,
			$database->posts,
			$key,
			strtoupper( bin2hex( $key ) ),
			$post_type
		),
		'ARRAY_A'
	);
	$totals = is_array( $totals ) ? $totals : [];
	$newest = $database->get_row(
		(string) $database->prepare( 'SELECT post_id, SUBSTR(meta_value, 1, 100) AS start FROM %i WHERE meta_id = %d', $database->postmeta, es_optimizer_autoload_to_int( $totals['newest'] ?? 0 ) ),
		'ARRAY_A'
	);
	// phpcs:enable
	$text = is_array( $newest ) ? es_optimizer_autoload_to_string( $newest['start'] ?? '' ) : '';

	return [
		'values' => es_optimizer_autoload_to_int( $totals['found'] ?? 0 ),
		'bytes'  => es_optimizer_autoload_to_int( $totals['bytes'] ?? 0 ),
		'newest' => sprintf(
			/* translators: 1: Start of a stored value, 2: Post ID. */
			__( '%1$s (post %2$d)', 'enginescript-site-optimizer' ),
			'' !== $text ? $text : __( 'Empty', 'enginescript-site-optimizer' ),
			is_array( $newest ) ? es_optimizer_autoload_to_int( $newest['post_id'] ?? 0 ) : 0
		),
	];
}

/**
 * Look for a key's name in the settings and content that the database holds.
 *
 * Page builders and field plugins store the names of the fields they show there, where the code search
 * cannot see them. A name counts only between quotes, or as the name of a post, so a word in a text does not.
 *
 * @since 2.8.0
 * @param wpdb   $database WordPress database.
 * @param string $key      Meta key.
 * @return string Where the name is, or an empty string.
 */
function es_optimizer_meta_find_mention( wpdb $database, string $key ): string {
	$likes = [];

	foreach ( [ '"' . $key . '"', "'" . $key . "'", '"' . $key . '\\"' ] as $quoted ) {
		$likes[] = '%' . $database->esc_like( $quoted ) . '%';
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read once for the confirmation, within a time limit.
	$option = $database->get_var(
		(string) $database->prepare(
			'SELECT option_name FROM %i WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND (option_value LIKE %s OR option_value LIKE %s OR option_value LIKE %s) LIMIT 1',
			$database->options,
			$database->esc_like( '_transient_' ) . '%',
			$database->esc_like( '_site_transient_' ) . '%',
			$database->esc_like( 'es_optimizer_' ) . '%',
			...$likes
		)
	);

	if ( null !== $option ) {
		/* translators: %s: Option name. */
		return sprintf( __( 'The option %s', 'enginescript-site-optimizer' ), es_optimizer_autoload_to_string( $option ) );
	}

	$post = $database->get_var(
		(string) $database->prepare( "SELECT ID FROM %i WHERE post_type <> 'revision' AND (post_name = %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s) LIMIT 1", $database->posts, $key, ...$likes )
	);

	if ( null !== $post ) {
		/* translators: %d: Post ID. */
		return sprintf( __( 'The content of post %d', 'enginescript-site-optimizer' ), es_optimizer_autoload_to_int( $post ) );
	}

	$meta = $database->get_row(
		(string) $database->prepare( 'SELECT post_id, meta_key FROM %i WHERE meta_key <> %s AND (meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s) LIMIT 1', $database->postmeta, $key, ...$likes ),
		'ARRAY_A'
	);
	// phpcs:enable

	/* translators: 1: Meta key, 2: Post ID. */
	return is_array( $meta ) ? sprintf( __( 'The meta key %1$s of post %2$d', 'enginescript-site-optimizer' ), es_optimizer_autoload_to_string( $meta['meta_key'] ?? '' ), es_optimizer_autoload_to_int( $meta['post_id'] ?? 0 ) ) : '';
}

/**
 * Decide what follows on the button that deletes the selected keys: the page asks first.
 *
 * Nothing is deleted here. The confirmation posts the action 'delete_confirmed'.
 *
 * @since 2.8.0
 * @param array{action: string, post_type: string, keys: mixed, confirm: bool, saved: bool} $submission Submitted form.
 * @return string|null Null to show the confirmation, or the address that says why no key can be deleted.
 */
function es_optimizer_meta_before_delete( array $submission ): ?string {
	$result    = [
		'changed' => [],
		'skipped' => [],
	];
	$post_type = $submission['post_type'];

	if ( ! post_type_exists( $post_type ) ) {
		return es_optimizer_meta_notice_url( $post_type, 'unknown_type' );
	}

	$requested = es_optimizer_meta_normalize_keys( $submission['keys'], $result );

	if ( [] !== es_optimizer_meta_find_leftovers( $requested, $post_type, es_optimizer_meta_context( $post_type ) ) ) {
		return null;
	}

	es_optimizer_autoload_count_skipped( $result, 'not_leftover', count( $requested ) );

	return es_optimizer_meta_result_url( 'delete', $post_type, $result );
}

/**
 * Send the values of the selected keys as an SQL file, note what was sent, and end the request.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.ExitExpression") The download must end the request.
 * @param array{action: string, post_type: string, keys: mixed, confirm: bool, saved: bool} $submission Submitted form.
 */
function es_optimizer_meta_export( array $submission ): never {
	$database  = es_optimizer_autoload_db();
	$post_type = $submission['post_type'];
	$result    = [
		'changed' => [],
		'skipped' => [],
	];
	$keys      = es_optimizer_meta_find_leftovers( es_optimizer_meta_normalize_keys( $submission['keys'], $result ), $post_type, es_optimizer_meta_context( $post_type ) );

	if ( null !== $database ) {
		$digests = es_optimizer_leftovers_send( 'site-optimizer-post-meta-' . $post_type . '-' . gmdate( 'Y-m-d-His' ) . '.sql', es_optimizer_meta_export_sql( $database, $post_type, $keys ) );

		if ( null !== $digests ) {
			es_optimizer_leftovers_save_record( ES_SITE_OPTIMIZER_META_EXPORT_TRANSIENT, $post_type, $digests );
		}
	}

	exit;
}

/**
 * Check whether the last download holds the values of exactly these keys.
 *
 * With more keys in it, the file would also hold values that are not deleted.
 *
 * @since 2.8.0
 * @param array{time: int, digests: array<array-key, string>} $record Record of the download.
 * @param array<int, string>                                  $keys   Meta keys.
 * @return bool Whether it does.
 */
function es_optimizer_meta_file_matches( array $record, array $keys ): bool {
	return count( $record['digests'] ) === count( $keys ) && es_optimizer_leftovers_are_saved( $record, $keys );
}

/**
 * Delete the selected keys, scan the post type again, and check that the site still loads.
 *
 * When nothing could be deleted, the download no longer counts, so that the next attempt starts with a new one.
 *
 * @since 2.8.0
 * @param array{action: string, post_type: string, keys: mixed, confirm: bool, saved: bool} $submission Submitted form.
 * @return string|null Address that shows the result, or null to ask again, when the box is not ticked or the download holds other keys.
 */
function es_optimizer_meta_delete_and_check( array $submission ): ?string {
	$post_type = $submission['post_type'];
	$request   = [
		'changed' => [],
		'skipped' => [],
	];
	$keys      = es_optimizer_meta_normalize_keys( $submission['keys'], $request );
	$record    = es_optimizer_leftovers_get_record( ES_SITE_OPTIMIZER_META_EXPORT_TRANSIENT, $post_type );

	if ( ! $submission['saved'] || ! es_optimizer_meta_file_matches( $record, $keys ) ) {
		return null;
	}

	$result = es_optimizer_meta_delete_leftovers( $post_type, $keys );

	if ( [] === $result['changed'] ) {
		delete_transient( ES_SITE_OPTIMIZER_META_EXPORT_TRANSIENT );
	}

	if ( $result['values'] > 0 ) {
		es_optimizer_meta_rescan( $post_type );
	}

	return es_optimizer_meta_result_url(
		'delete',
		$post_type,
		$result,
		[
			'es_check'  => $result['values'] > 0 ? es_optimizer_meta_check_site( $post_type ) : 'none',
			'es_values' => $result['values'],
		]
	);
}

/**
 * Read the keys whose deletion waits for a confirmation.
 *
 * The form that selects them posts to this page, which answers with the confirmation.
 *
 * @since 2.8.0
 * @return array{post_type: string, keys: array<int, string>, refused: bool} Post type, the keys that can be deleted, and whether a deletion was just refused; no keys when the page was reached in another way.
 */
function es_optimizer_meta_read_selection(): array {
	$selection = [
		'post_type' => '',
		'keys'      => [],
		'refused'   => false,
	];

	if ( ! es_optimizer_meta_is_submission() ) {
		return $selection;
	}

	check_admin_referer( 'es_optimizer_meta' );

	$submission = es_optimizer_meta_read_submission();
	$result     = [
		'changed' => [],
		'skipped' => [],
	];

	if ( ! in_array( $submission['action'], [ 'delete', 'delete_confirmed' ], true ) ) {
		return $selection;
	}

	return [
		'post_type' => $submission['post_type'],
		'keys'      => es_optimizer_meta_find_leftovers( es_optimizer_meta_normalize_keys( $submission['keys'], $result ), $submission['post_type'], es_optimizer_meta_context( $submission['post_type'] ) ),
		'refused'   => 'delete_confirmed' === $submission['action'],
	];
}

/**
 * Print the confirmation that comes before the values of the selected keys are deleted.
 *
 * @since 2.8.0
 * @param array{post_type: string, keys: array<int, string>, refused: bool} $selection Selection, with at least one key.
 * @param string                                                            $label     Plural label of the post type.
 */
function es_optimizer_meta_render_delete_confirmation( array $selection, string $label ): void {
	$keys     = $selection['keys'];
	$record   = es_optimizer_leftovers_get_record( ES_SITE_OPTIMIZER_META_EXPORT_TRANSIENT, $selection['post_type'] );
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return;
	}

	es_optimizer_render_list_title(
		sprintf(
			/* translators: 1: Number of keys, 2: Post type label, such as "Products". */
			_n( 'Delete %1$s meta key from %2$s?', 'Delete %1$s meta keys from %2$s?', count( $keys ), 'enginescript-site-optimizer' ),
			number_format_i18n( count( $keys ) ),
			$label
		)
	);
	es_optimizer_meta_render_details_table( $database, $selection['post_type'], $keys );
	es_optimizer_leftovers_render_steps(
		[
			'url'    => es_optimizer_meta_page_url(
				[
					'es_post_type' => $selection['post_type'],
					'view'         => 'leftover',
				]
			),
			'nonce'  => 'es_optimizer_meta',
			'action' => 'es_optimizer_meta_action',
			'hidden' => [ 'es_post_type' => $selection['post_type'] ],
			'list'   => 'meta_keys',
			'names'  => $keys,
		],
		es_optimizer_meta_file_matches( $record, $keys ) ? $record['time'] : 0,
		$selection['refused']
	);
}

/**
 * Print what is about to be deleted: each key with its values, and where else its name is stored.
 *
 * @since 2.8.0
 * @param wpdb               $database  WordPress database.
 * @param string             $post_type Post type.
 * @param array<int, string> $keys      Meta keys.
 */
function es_optimizer_meta_render_details_table( wpdb $database, string $post_type, array $keys ): void {
	$deadline = microtime( true ) + ES_SITE_OPTIMIZER_META_DELETE_SECONDS / 2.0;
	$columns  = [
		'key'     => __( 'Meta key', 'enginescript-site-optimizer' ),
		'posts'   => __( 'Values', 'enginescript-site-optimizer' ),
		'size'    => __( 'Size', 'enginescript-site-optimizer' ),
		'newest'  => __( 'Newest value', 'enginescript-site-optimizer' ),
		'mention' => __( 'Name also stored in', 'enginescript-site-optimizer' ),
	];

	echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';
	es_optimizer_render_list_headings( $columns );
	echo '</tr></thead><tbody>';

	foreach ( $keys as $key ) {
		$details = es_optimizer_meta_get_key_details( $database, $post_type, $key );
		$mention = microtime( true ) < $deadline ? es_optimizer_meta_find_mention( $database, $key ) : __( 'Not checked: it took too long', 'enginescript-site-optimizer' );

		echo '<tr><td class="column-key column-primary"><code>' . esc_textarea( $key ) . '</code>';
		es_optimizer_render_row_toggle();
		echo '</td>';
		es_optimizer_render_list_cells(
			$columns,
			[
				'posts'   => number_format_i18n( $details['values'] ),
				'size'    => es_optimizer_autoload_format_bytes( $details['bytes'] ),
				'newest'  => $details['newest'],
				'mention' => '' !== $mention ? $mention : '–',
			]
		);
		echo '</tr>';
	}

	echo '</tbody></table>';
	echo '<p>' . esc_html__( 'A name that is also stored elsewhere may still be in use: look there before you delete its values.', 'enginescript-site-optimizer' ) . '</p>';
}
