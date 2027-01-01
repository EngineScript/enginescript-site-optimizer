<?php
/**
 * Used coupons: finds WooCommerce coupons that reached their usage limit, and moves them
 * to the Trash or deletes them, selected ones at once and all matching ones in batches.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Coupons one batch of a "delete all" job handles.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_COUPONS_BATCH = 100;

/**
 * Batches in a row whose coupons may fail to be read before no further batch is scheduled.
 *
 * @since 2.7.0
 */
const ES_SITE_OPTIMIZER_COUPONS_MAX_FAILURES = 3;

/**
 * Most coupon IDs one request may trash or delete.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_COUPONS_MAX_IDS = 500;

/**
 * Most codes the confirmation of a permanent deletion lists; it counts the others.
 *
 * @since 2.7.1
 */
const ES_SITE_OPTIMIZER_COUPONS_NAMED_IDS = 20;

/**
 * Option that holds the state of the "delete all" job. Never autoloaded.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION = 'es_optimizer_coupons_job';

/**
 * Option that holds the coupon IDs of the "delete all" job, written once when it starts. Never autoloaded.
 *
 * @since 2.7.0
 */
const ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION = 'es_optimizer_coupons_job_ids';

/**
 * Option that one batch holds while it runs, so two batches never run at once. Never autoloaded.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION = 'es_optimizer_coupons_lock';

/**
 * Action that runs the next batch, through Action Scheduler or WP-Cron.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_COUPONS_HOOK = 'es_optimizer_coupons_batch';

/**
 * Check whether WooCommerce is active, so that the coupon tool can be offered.
 *
 * @since 2.5.0
 * @return bool Whether WooCommerce's coupon class is loaded.
 */
function es_optimizer_coupons_available(): bool {
	return class_exists( 'WooCommerce' ) && class_exists( 'WC_Coupon' );
}

/**
 * Register the batch runner of the "delete all" job, when WooCommerce is active.
 *
 * @since 2.5.0
 */
function es_optimizer_coupons_init(): void {
	if ( es_optimizer_coupons_available() ) {
		add_action( ES_SITE_OPTIMIZER_COUPONS_HOOK, 'es_optimizer_coupons_run_batch' );
	}
}

/**
 * Get the choices of rows per page.
 *
 * @since 2.5.0
 * @return array<int, int> Rows per page.
 */
function es_optimizer_coupons_page_sizes(): array {
	return [ 20, 50, 100, 200, 500 ];
}

/**
 * Get the choices of months for the "expired" and "last used" filters.
 *
 * @since 2.5.0
 * @return array<int, int> Months.
 */
function es_optimizer_coupons_month_choices(): array {
	return [ 3, 6, 12, 24 ];
}

/**
 * Get the filter that lists every coupon that can no longer be used.
 *
 * @since 2.5.0
 * @return array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} Filter with nothing narrowed.
 */
function es_optimizer_coupons_no_filter(): array {
	return [
		'one_time'   => false,
		'search'     => '',
		'prefix'     => '',
		'author'     => 0,
		'expired'    => -1,
		'last_used'  => 0,
		'never_used' => false,
	];
}

/**
 * Read a filter from submitted or stored values, keeping only what is valid.
 *
 * @since 2.5.0
 * @param array<array-key, mixed> $values Values by name: es_one_time, es_search, es_prefix, es_author, es_expired, es_last_used, es_never_used.
 * @return array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} Filter.
 */
function es_optimizer_coupons_read_filter( array $values ): array {
	$months  = es_optimizer_coupons_month_choices();
	$expired = es_optimizer_autoload_to_string( $values['es_expired'] ?? '' );
	$used    = es_optimizer_autoload_to_int( $values['es_last_used'] ?? 0 );

	return [
		'one_time'   => '1' === es_optimizer_autoload_to_string( $values['es_one_time'] ?? '' ),
		'search'     => es_optimizer_coupons_read_text( $values['es_search'] ?? '' ),
		'prefix'     => es_optimizer_coupons_read_text( $values['es_prefix'] ?? '' ),
		'author'     => max( 0, es_optimizer_autoload_to_int( $values['es_author'] ?? 0 ) ),
		'expired'    => match ( true ) {
			'any' === $expired => 0,
			in_array( (int) $expired, $months, true ) => (int) $expired,
			default => -1,
		},
		'last_used'  => in_array( $used, $months, true ) ? $used : 0,
		'never_used' => '1' === es_optimizer_autoload_to_string( $values['es_never_used'] ?? '' ),
	];
}

/**
 * Read a text filter: plain text without tags, trimmed, at most 100 characters.
 *
 * @since 2.5.0
 * @param mixed $value Submitted value.
 * @return string Text.
 */
function es_optimizer_coupons_read_text( mixed $value ): string {
	return is_string( $value ) ? mb_substr( trim( sanitize_text_field( $value ) ), 0, 100 ) : '';
}

/**
 * Turn a filter into the values es_optimizer_coupons_read_filter() reads, to store it with a job.
 *
 * @since 2.5.0
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter Filter.
 * @return array<string, string|int> Values by name.
 */
function es_optimizer_coupons_stored_filter( array $filter ): array {
	return [
		'es_one_time'   => $filter['one_time'] ? '1' : '',
		'es_search'     => $filter['search'],
		'es_prefix'     => $filter['prefix'],
		'es_author'     => $filter['author'],
		'es_expired'    => match ( true ) {
			0 === $filter['expired'] => 'any',
			$filter['expired'] > 0 => (string) $filter['expired'],
			default => '',
		},
		'es_last_used'  => $filter['last_used'],
		'es_never_used' => $filter['never_used'] ? '1' : '',
	];
}

/**
 * Get the moment a number of months ago.
 *
 * @since 2.5.0
 * @param int $months Months; 0 for now.
 * @return int Timestamp.
 */
function es_optimizer_coupons_months_ago( int $months ): int {
	$moment = strtotime( '-' . $months . ' months', time() );

	return false === $moment ? time() : $moment;
}

/**
 * Get where WooCommerce keeps orders: its own order tables (HPOS) or the posts table.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.StaticAccess") WooCommerce offers the order storage setting only as a static method.
 * @param wpdb $database WordPress database.
 * @return array{items: string, orders: string, id: string, date: string} Order items table, orders table, and the orders table's ID and GMT date columns.
 */
function es_optimizer_coupons_order_source( wpdb $database ): array {
	$hpos = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

	return [
		'items'  => $database->prefix . 'woocommerce_order_items',
		'orders' => $hpos ? $database->prefix . 'wc_orders' : $database->posts,
		'id'     => $hpos ? 'id' : 'ID',
		'date'   => $hpos ? 'date_created_gmt' : 'post_date_gmt',
	];
}

/**
 * Build the query parts that pick coupons that can no longer be used, narrowed by a filter.
 *
 * A coupon can no longer be used when its usage limit is above 0 and its usage count has
 * reached it, or when its expiry date has passed. Coupons in the Trash and unsaved drafts
 * are left out. The last use of each code is the date of the newest order whose coupon line
 * carries it; a code no order carries has none. Finding it reads the coupon lines of every
 * order, so it is joined only for a caller that shows it, or a filter that needs it.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Only the list shows the last use.
 * @param wpdb                                                                                                               $database WordPress database.
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter   Filter.
 * @param array<int, int>                                                                                                    $ids      Coupon IDs to look at; none for every coupon.
 * @param bool                                                                                                               $last_use Whether the caller reads lu.last_used.
 * @return array{sql: literal-string, args: array<int, int|string>} FROM and WHERE clauses with placeholders, built from fixed text only, and their values.
 */
function es_optimizer_coupons_where( wpdb $database, array $filter, array $ids = [], bool $last_use = false ): array {
	$sql  = ' FROM %i p LEFT JOIN %i lim ON lim.post_id = p.ID AND lim.meta_key = %s LEFT JOIN %i used ON used.post_id = p.ID AND used.meta_key = %s LEFT JOIN %i expiry ON expiry.post_id = p.ID AND expiry.meta_key = %s';
	$args = [ $database->posts, $database->postmeta, 'usage_limit', $database->postmeta, 'usage_count', $database->postmeta, 'date_expires' ];

	if ( $last_use || $filter['last_used'] > 0 ) {
		$orders = es_optimizer_coupons_order_source( $database );
		$sql   .= ( $filter['last_used'] > 0 ? ' INNER JOIN' : ' LEFT JOIN' )
			. ' (SELECT oi.order_item_name AS code, MAX(o.%i) AS last_used FROM %i oi INNER JOIN %i o ON o.%i = oi.order_id WHERE oi.order_item_type = %s GROUP BY oi.order_item_name) lu ON lu.code = p.post_title';
		array_push( $args, $orders['date'], $orders['items'], $orders['orders'], $orders['id'], 'coupon' );
	}

	$sql .= ' WHERE p.post_type = %s AND p.post_status NOT IN (%s, %s)'
		. ' AND ((CAST(lim.meta_value AS UNSIGNED) > 0 AND CAST(used.meta_value AS UNSIGNED) >= CAST(lim.meta_value AS UNSIGNED)) OR (CAST(expiry.meta_value AS UNSIGNED) > 0 AND CAST(expiry.meta_value AS UNSIGNED) < %d))';
	array_push( $args, 'shop_coupon', 'trash', 'auto-draft', time() );

	foreach ( es_optimizer_coupons_conditions( $database, $filter ) as [ $condition, $value ] ) {
		$sql .= $condition;

		if ( null !== $value ) {
			$args[] = $value;
		}
	}

	if ( [] !== $ids ) {
		$sql .= ' AND p.ID IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
		array_push( $args, ...$ids );
	}

	return [
		'sql'  => $sql,
		'args' => $args,
	];
}

/**
 * Get the conditions a filter adds, each with the value of its placeholder.
 *
 * @since 2.5.0
 * @param wpdb                                                                                                               $database WordPress database.
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter   Filter.
 * @return array<int, array{0: literal-string, 1: int|string|null}> Conditions built from fixed text, and their values (null for none).
 */
function es_optimizer_coupons_conditions( wpdb $database, array $filter ): array {
	$conditions = [
		[ $filter['one_time'], ' AND CAST(lim.meta_value AS UNSIGNED) = 1', null ],
		[ '' !== $filter['search'], ' AND p.post_title LIKE %s', '%' . $database->esc_like( $filter['search'] ) . '%' ],
		[ '' !== $filter['prefix'], ' AND p.post_title LIKE %s', $database->esc_like( $filter['prefix'] ) . '%' ],
		[ $filter['author'] > 0, ' AND p.post_author = %d', $filter['author'] ],
		[ $filter['expired'] >= 0, ' AND CAST(expiry.meta_value AS UNSIGNED) > 0 AND CAST(expiry.meta_value AS UNSIGNED) < %d', es_optimizer_coupons_months_ago( max( 0, $filter['expired'] ) ) ],
		[ $filter['last_used'] > 0, ' AND lu.last_used < %s', gmdate( 'Y-m-d H:i:s', es_optimizer_coupons_months_ago( $filter['last_used'] ) ) ],
		[ $filter['never_used'], ' AND COALESCE(CAST(used.meta_value AS UNSIGNED), 0) = 0', null ],
	];

	return array_values(
		array_map(
			static fn ( array $condition ): array => [ $condition[1], $condition[2] ],
			array_filter( $conditions, static fn ( array $condition ): bool => $condition[0] )
		)
	);
}

/**
 * Find coupons that can no longer be used, newest first.
 *
 * WP_Query cannot compare two meta values with each other, so this is one prepared query.
 *
 * @since 2.5.0
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter  Filter.
 * @param int                                                                                                                $limit   Rows to return.
 * @param int                                                                                                                $offset  Rows to skip.
 * @return array<int, array{id: int, code: string, status: string, date: string, limit: int, count: int, expires: int, last_used: string}>|null Coupons, or null when the query failed.
 */
function es_optimizer_coupons_find( array $filter, int $limit, int $offset = 0 ): ?array {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return null;
	}

	$where = es_optimizer_coupons_where( $database, $filter, [], true );
	$query = 'SELECT DISTINCT p.ID AS id, p.post_title AS code, p.post_status AS status, p.post_date AS date, CAST(lim.meta_value AS UNSIGNED) AS usage_limit, CAST(used.meta_value AS UNSIGNED) AS usage_count, CAST(expiry.meta_value AS UNSIGNED) AS expires, lu.last_used AS last_used'
		. $where['sql'] . ' ORDER BY p.ID DESC LIMIT %d OFFSET %d';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The query is prepared here; the list must show the current state.
	$rows = $database->get_results( (string) $database->prepare( $query, array_merge( $where['args'], [ max( 1, $limit ), max( 0, $offset ) ] ) ), 'ARRAY_A' );

	// A failed query also returns no rows, so the error tells it apart from an empty list.
	return is_array( $rows ) && '' === $database->last_error ? array_values( array_filter( array_map( es_optimizer_coupons_read_row( ... ), $rows ) ) ) : null;
}

/**
 * Find the IDs of coupons that can no longer be used, newest first, for the "delete all" job.
 *
 * @since 2.7.0
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter Filter.
 * @param array<int, int>                                                                                                    $ids    Coupon IDs to look at; none for every coupon.
 * @return array<int, int>|null Coupon IDs, or null when the query failed.
 */
function es_optimizer_coupons_find_ids( array $filter, array $ids = [] ): ?array {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return null;
	}

	$where = es_optimizer_coupons_where( $database, $filter, $ids );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The query is prepared here from fixed text with placeholders; a batch must see the current state.
	$found = $database->get_col( (string) $database->prepare( 'SELECT DISTINCT p.ID' . $where['sql'] . ' ORDER BY p.ID DESC', $where['args'] ) );

	return '' === $database->last_error ? array_values( array_filter( array_map( es_optimizer_autoload_to_int( ... ), $found ) ) ) : null;
}

/**
 * Count coupons that can no longer be used.
 *
 * @since 2.5.0
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter Filter.
 * @return int|null Number of coupons, or null when the query failed.
 */
function es_optimizer_coupons_count( array $filter ): ?int {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return null;
	}

	$where = es_optimizer_coupons_where( $database, $filter );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The query is prepared here from fixed text with placeholders; the count must be current.
	$count = $database->get_var( (string) $database->prepare( 'SELECT COUNT(DISTINCT p.ID)' . $where['sql'], $where['args'] ) );

	return is_numeric( $count ) ? (int) $count : null;
}

/**
 * List the users who created coupons, for the "created by" filter.
 *
 * @since 2.5.0
 * @return array<int, string> Login names by user ID, at most 100; a deleted user shows as its ID.
 */
function es_optimizer_coupons_authors(): array {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return [];
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A short list for the filter, read when the tab is shown.
	$ids     = $database->get_col( (string) $database->prepare( 'SELECT DISTINCT post_author FROM %i WHERE post_type = %s AND post_author > 0 ORDER BY post_author LIMIT 100', $database->posts, 'shop_coupon' ) );
	$authors = [];

	foreach ( $ids as $value ) {
		$author_id             = es_optimizer_autoload_to_int( $value );
		$user                  = get_userdata( $author_id );
		$authors[ $author_id ] = $user instanceof WP_User ? $user->user_login : '#' . $author_id;
	}

	return $authors;
}

/**
 * Read one row of the coupon query.
 *
 * @since 2.5.0
 * @param mixed $row Row from the database.
 * @return array{id: int, code: string, status: string, date: string, limit: int, count: int, expires: int, last_used: string}|null Coupon, or null for a malformed row.
 */
function es_optimizer_coupons_read_row( mixed $row ): ?array {
	if ( ! is_array( $row ) ) {
		return null;
	}

	$coupon_id = es_optimizer_autoload_to_int( $row['id'] ?? null );

	if ( $coupon_id < 1 ) {
		return null;
	}

	return [
		'id'        => $coupon_id,
		'code'      => es_optimizer_autoload_to_string( $row['code'] ?? '' ),
		'status'    => es_optimizer_autoload_to_string( $row['status'] ?? '' ),
		'date'      => es_optimizer_autoload_to_string( $row['date'] ?? '' ),
		'limit'     => es_optimizer_autoload_to_int( $row['usage_limit'] ?? 0 ),
		'count'     => es_optimizer_autoload_to_int( $row['usage_count'] ?? 0 ),
		'expires'   => es_optimizer_autoload_to_int( $row['expires'] ?? 0 ),
		'last_used' => es_optimizer_autoload_to_string( $row['last_used'] ?? '' ),
	];
}

/**
 * Check, just before it is removed, that a coupon may still be removed.
 *
 * The list can be minutes old: a coupon may have been trashed, deleted, given a higher
 * limit, or a later expiry date since, and a "delete all" batch runs without a logged-in user.
 *
 * @since 2.5.0
 * @param int $coupon_id Coupon ID.
 * @param int $user_id   User on whose behalf it is removed.
 * @return string Empty when it may be removed, else the reason: 'not_coupon', 'trashed', 'usable', or 'no_permission'.
 */
function es_optimizer_coupons_check( int $coupon_id, int $user_id ): string {
	$post = get_post( $coupon_id );

	if ( ! $post instanceof WP_Post || 'shop_coupon' !== $post->post_type ) {
		return 'not_coupon';
	}

	if ( 'trash' === $post->post_status ) {
		return 'trashed';
	}

	if ( ! es_optimizer_coupons_is_unusable( new WC_Coupon( $coupon_id ) ) ) {
		return 'usable';
	}

	return user_can( $user_id, 'delete_post', $coupon_id ) ? '' : 'no_permission';
}

/**
 * Check whether a coupon can no longer be used: its usage limit is reached, or it has expired.
 *
 * @since 2.5.0
 * @param WC_Coupon $coupon Coupon.
 * @return bool Whether it can no longer be used.
 */
function es_optimizer_coupons_is_unusable( WC_Coupon $coupon ): bool {
	$limit   = $coupon->get_usage_limit();
	$expires = $coupon->get_date_expires();

	return ( $limit > 0 && $coupon->get_usage_count() >= $limit ) || ( null !== $expires && $expires->getTimestamp() < time() );
}

/**
 * Move coupons to the Trash, or delete them permanently, through WooCommerce, so its hooks run.
 *
 * Each coupon is checked again first; see es_optimizer_coupons_check().
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Trash or delete is the one choice the administrator makes.
 * @param mixed $ids     Coupon IDs as submitted.
 * @param bool  $force   True to delete permanently, false to move to the Trash.
 * @param int   $user_id User on whose behalf they are removed.
 * @return array{changed: array<int, int>, skipped: array<string, int>} IDs removed, and the number skipped for each reason.
 */
function es_optimizer_coupons_remove( mixed $ids, bool $force, int $user_id ): array {
	$result = [
		'changed' => [],
		'skipped' => [],
	];

	foreach ( es_optimizer_coupons_normalize_ids( $ids, $result ) as $coupon_id ) {
		$reason = es_optimizer_coupons_check( $coupon_id, $user_id );

		if ( '' === $reason && ! es_optimizer_coupons_remove_one( $coupon_id, $force ) ) {
			$reason = 'failed';
		}

		if ( '' !== $reason ) {
			es_optimizer_coupons_count_skipped( $result, $reason, 1 );
			continue;
		}

		$result['changed'][] = $coupon_id;
	}

	return $result;
}

/**
 * Reduce submitted coupon IDs to distinct positive integers, at most ES_SITE_OPTIMIZER_COUPONS_MAX_IDS.
 *
 * @since 2.5.0
 * @param mixed                                                        $ids    Coupon IDs as submitted.
 * @param array{changed: array<int, int>, skipped: array<string, int>} $result Result, updated with the number of invalid entries and entries over the limit.
 * @return array<int, int> Coupon IDs.
 */
function es_optimizer_coupons_normalize_ids( mixed $ids, array &$result ): array {
	$entries = is_array( $ids ) ? array_values( $ids ) : [];
	$valid   = array_values( array_unique( array_filter( array_map( es_optimizer_coupons_read_id( ... ), $entries ) ) ) );
	$kept    = array_slice( $valid, 0, ES_SITE_OPTIMIZER_COUPONS_MAX_IDS );

	es_optimizer_coupons_count_skipped( $result, 'invalid', count( $entries ) - count( $kept ) );

	return $kept;
}

/**
 * Add to the count of coupons skipped for a reason.
 *
 * @since 2.5.0
 * @param array{changed: array<int, int>, skipped: array<string, int>} $result Result to update.
 * @param string                                                       $reason Reason code.
 * @param int                                                          $count  Number of coupons.
 */
function es_optimizer_coupons_count_skipped( array &$result, string $reason, int $count ): void {
	if ( $count > 0 ) {
		$result['skipped'][ $reason ] = ( $result['skipped'][ $reason ] ?? 0 ) + $count;
	}
}

/**
 * Read one submitted coupon ID.
 *
 * @since 2.5.0
 * @param mixed $entry Submitted entry.
 * @return int Positive ID, or 0 when the entry is not one.
 */
function es_optimizer_coupons_read_id( mixed $entry ): int {
	return ( is_string( $entry ) && ctype_digit( $entry ) ) || is_int( $entry ) ? max( 0, (int) $entry ) : 0;
}

/**
 * Move one coupon to the Trash or delete it, and confirm that it is gone from the list.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Trash or delete is the one choice the administrator makes.
 * @param int  $coupon_id Coupon ID.
 * @param bool $force     True to delete permanently, false to move to the Trash.
 * @return bool Whether the coupon is now in the Trash, or deleted.
 */
function es_optimizer_coupons_remove_one( int $coupon_id, bool $force ): bool {
	$coupon = new WC_Coupon( $coupon_id );
	$coupon->delete( $force );

	// WooCommerce reports success even when WordPress refused the change, so the result is read back.
	clean_post_cache( $coupon_id );
	$status = get_post_status( $coupon_id );

	return $force ? false === $status : 'trash' === $status;
}

/**
 * Get the state of the "delete all" job.
 *
 * @since 2.5.0
 * @return array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int}|null The job, or null when there is none.
 */
function es_optimizer_coupons_get_job(): ?array {
	$job = get_option( ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION, null );

	if ( ! is_array( $job ) || ! in_array( $job['mode'] ?? '', [ 'trash', 'delete' ], true ) ) {
		return null;
	}

	return [
		'mode'     => 'delete' === $job['mode'] ? 'delete' : 'trash',
		'filter'   => es_optimizer_coupons_read_filter( is_array( $job['filter'] ?? null ) ? $job['filter'] : [] ),
		'ceiling'  => es_optimizer_autoload_to_int( $job['ceiling'] ?? 0 ),
		'user'     => es_optimizer_autoload_to_int( $job['user'] ?? 0 ),
		'total'    => es_optimizer_autoload_to_int( $job['total'] ?? 0 ),
		'done'     => es_optimizer_autoload_to_int( $job['done'] ?? 0 ),
		'skipped'  => es_optimizer_autoload_to_int( $job['skipped'] ?? 0 ),
		'state'    => in_array( $job['state'] ?? '', [ 'running', 'cancelled', 'finished' ], true ) ? es_optimizer_autoload_to_string( $job['state'] ) : 'finished',
		'started'  => es_optimizer_autoload_to_int( $job['started'] ?? 0 ),
		'updated'  => es_optimizer_autoload_to_int( $job['updated'] ?? 0 ),
		'failures' => es_optimizer_autoload_to_int( $job['failures'] ?? 0 ),
	];
}

/**
 * Get the state of the "delete all" job as another request may have changed it meanwhile.
 *
 * @since 2.7.0
 * @return array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int}|null The job, or null when there is none.
 */
function es_optimizer_coupons_reread_job(): ?array {
	es_optimizer_coupons_forget_cached( ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION );

	return es_optimizer_coupons_get_job();
}

/**
 * Make the next read of an option see what another request stored since this one began.
 *
 * @since 2.7.0
 * @param string $name Option name.
 */
function es_optimizer_coupons_forget_cached( string $name ): void {
	wp_cache_delete( $name, 'options' );
	// WordPress also remembers which options do not exist.
	wp_cache_delete( 'notoptions', 'options' );
}

/**
 * Store the coupons of a new "delete all" job.
 *
 * @since 2.7.0
 * @param array<int, int> $ids     Coupon IDs, highest first.
 * @param int             $started Start time of the job they belong to.
 * @return bool Whether they are stored.
 */
function es_optimizer_coupons_save_job_ids( array $ids, int $started ): bool {
	$stored = [
		'started' => $started,
		'ids'     => implode( ',', $ids ),
	];

	return update_option( ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION, $stored, false ) || get_option( ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION ) === $stored;
}

/**
 * Get the coupons a job has not handled yet, highest ID first.
 *
 * @since 2.7.0
 * @param array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int} $job Job.
 * @return array<int, int>|null Coupon IDs, or null when the list of this job is not stored.
 */
function es_optimizer_coupons_get_job_ids( array $job ): ?array {
	es_optimizer_coupons_forget_cached( ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION );
	$stored = get_option( ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION, null );

	if ( ! is_array( $stored ) || es_optimizer_autoload_to_int( $stored['started'] ?? 0 ) !== $job['started'] ) {
		return null;
	}

	$ids = array_map( es_optimizer_autoload_to_int( ... ), explode( ',', es_optimizer_autoload_to_string( $stored['ids'] ?? '' ) ) );

	return array_values( array_filter( $ids, static fn ( int $coupon_id ): bool => $coupon_id > 0 && $coupon_id <= $job['ceiling'] ) );
}

/**
 * Save the state of the "delete all" job.
 *
 * @since 2.5.0
 * @param array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int} $job Job.
 * @return bool Whether the state is stored.
 */
function es_optimizer_coupons_save_job( array $job ): bool {
	// The filter is stored as the form fields it came from, which es_optimizer_coupons_get_job() reads back.
	$stored = [
		'filter'  => es_optimizer_coupons_stored_filter( $job['filter'] ),
		'updated' => time(),
	] + $job;

	if ( 'running' !== $job['state'] ) {
		delete_option( ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION );
	}

	return update_option( ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION, $stored, false ) || get_option( ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ) === $stored;
}

/**
 * Start a job that moves every matching coupon to the Trash, or deletes it.
 *
 * Only coupons that match now are included: their IDs are stored, so a coupon that is used up
 * or expires later is not swept in.
 *
 * @since 2.5.0
 * @param string                                                                                                             $mode    'trash' or 'delete'.
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter  Filter the administrator confirmed.
 * @param int                                                                                                                $user_id User who started it.
 * @return string Notice code: 'job_started', 'job_running', 'nothing_matches', or 'job_failed'.
 */
function es_optimizer_coupons_start_job( string $mode, array $filter, int $user_id ): string {
	$current = es_optimizer_coupons_get_job();

	if ( null !== $current && 'running' === $current['state'] ) {
		return 'job_running';
	}

	$ids = es_optimizer_coupons_find_ids( $filter );

	if ( null === $ids ) {
		return 'job_failed';
	}

	if ( [] === $ids ) {
		return 'nothing_matches';
	}

	$started = time();
	$job     = [
		'mode'     => 'delete' === $mode ? 'delete' : 'trash',
		'filter'   => $filter,
		'ceiling'  => $ids[0],
		'user'     => $user_id,
		'total'    => count( $ids ),
		'done'     => 0,
		'skipped'  => 0,
		'state'    => 'running',
		'started'  => $started,
		'updated'  => $started,
		'failures' => 0,
	];

	return es_optimizer_coupons_save_job_ids( $ids, $started ) && es_optimizer_coupons_save_job( $job ) && es_optimizer_coupons_schedule() ? 'job_started' : 'job_failed';
}

/**
 * Schedule the next batch: through Action Scheduler, which WooCommerce ships, or else WP-Cron.
 *
 * A batch that is already pending, such as one left from a removal that the "Run the next batch
 * now" button finished, runs the job as well. Only a pending one counts: a batch schedules the
 * next one while it runs itself, and Action Scheduler's "unique" option and
 * as_next_scheduled_action() both take the running one for the next. Should two requests each
 * add a batch at the same moment, the lock keeps them apart, and only one adds the next.
 *
 * @since 2.5.0
 * @return bool Whether a batch is scheduled.
 */
function es_optimizer_coupons_schedule(): bool {
	if ( function_exists( 'as_enqueue_async_action' ) ) {
		$pending = as_get_scheduled_actions(
			[
				'hook'     => ES_SITE_OPTIMIZER_COUPONS_HOOK,
				'status'   => 'pending',
				'per_page' => 1,
			],
			'ids'
		);

		return [] !== $pending || as_enqueue_async_action( ES_SITE_OPTIMIZER_COUPONS_HOOK, [], 'enginescript-site-optimizer' ) > 0;
	}

	return true === wp_schedule_single_event( time(), ES_SITE_OPTIMIZER_COUPONS_HOOK );
}

/**
 * Remove every scheduled batch.
 *
 * @since 2.5.0
 */
function es_optimizer_coupons_unschedule(): void {
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( ES_SITE_OPTIMIZER_COUPONS_HOOK );
	}

	wp_clear_scheduled_hook( ES_SITE_OPTIMIZER_COUPONS_HOOK );
}

/**
 * Run one batch of the job, from Action Scheduler or WP-Cron.
 *
 * @since 2.5.0
 */
function es_optimizer_coupons_run_batch(): void {
	es_optimizer_coupons_continue_job();
}

/**
 * Run one batch of the job, and schedule the next if more remain.
 *
 * After several batches in a row that could not read the coupons, none is scheduled, so that a
 * query that always fails is not repeated forever. The tab then offers to run a batch.
 *
 * @since 2.7.0
 * @return array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int}|null The job afterwards, or null when there is no running job or another batch holds the lock.
 */
function es_optimizer_coupons_continue_job(): ?array {
	$job = es_optimizer_coupons_process_batch();

	if ( null !== $job && 'running' === $job['state'] && $job['failures'] < ES_SITE_OPTIMIZER_COUPONS_MAX_FAILURES ) {
		es_optimizer_coupons_schedule();
	}

	return $job;
}

/**
 * Process one batch of the job, unless another batch is running.
 *
 * @since 2.5.0
 * @return array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int}|null The job afterwards, or null when there is no running job or another batch holds the lock.
 */
function es_optimizer_coupons_process_batch(): ?array {
	$job = es_optimizer_coupons_get_job();

	if ( null === $job || 'running' !== $job['state'] || ! es_optimizer_coupons_lock() ) {
		return null;
	}

	try {
		// Another batch may have moved the job on just before this one took the lock.
		$job = es_optimizer_coupons_reread_job();

		return null !== $job && 'running' === $job['state'] ? es_optimizer_coupons_store_progress( es_optimizer_coupons_advance( $job ) ) : null;
	} finally {
		delete_option( ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION );
	}
}

/**
 * Save the job after a batch, unless the administrator stopped or replaced it while the batch ran.
 *
 * @since 2.7.0
 * @param array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int} $job Job after the batch.
 * @return array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int}|null The job as stored, or null when it is no longer the current one.
 */
function es_optimizer_coupons_store_progress( array $job ): ?array {
	// One entry for the whole job, whose number grows with each batch.
	es_optimizer_history_add(
		'coupons_' . $job['mode'],
		[],
		[
			'count' => $job['done'],
			'user'  => $job['user'],
			'way'   => 'background',
			'job'   => $job['started'],
		]
	);

	$current = es_optimizer_coupons_reread_job();

	if ( null === $current || $current['started'] !== $job['started'] ) {
		return null;
	}

	if ( 'cancelled' === $current['state'] && 'running' === $job['state'] ) {
		$job['state'] = 'cancelled';
	}

	es_optimizer_coupons_save_job( $job );

	return $job;
}

/**
 * Take the batch lock. A lock older than 10 minutes belongs to a batch that died and is taken over.
 *
 * @since 2.5.0
 * @return bool Whether this request holds the lock.
 */
function es_optimizer_coupons_lock(): bool {
	if ( add_option( ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION, time(), '', false ) ) {
		return true;
	}

	$taken = es_optimizer_autoload_to_int( get_option( ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION, 0 ) );

	if ( $taken > time() - 600 ) {
		return false;
	}

	delete_option( ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION );

	return add_option( ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION, time(), '', false );
}

/**
 * Remove the next coupons of the job.
 *
 * The coupons are taken from the list stored at the start, newest first, up to the job's ceiling,
 * which then moves below the lowest ID handled; a coupon that is skipped is therefore never read
 * again. Those that no longer match the filter are skipped. Without its list, a job stops.
 *
 * @since 2.5.0
 * @param array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int} $job Running job.
 * @return array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int} The job afterwards.
 */
function es_optimizer_coupons_advance( array $job ): array {
	$left = es_optimizer_coupons_get_job_ids( $job );

	if ( null === $left ) {
		$job['state'] = 'cancelled';

		return $job;
	}

	$batch = array_slice( $left, 0, ES_SITE_OPTIMIZER_COUPONS_BATCH );
	$ids   = [] === $batch ? [] : es_optimizer_coupons_find_ids( $job['filter'], $batch );

	if ( null === $ids ) {
		++$job['failures'];

		return $job;
	}

	$result = es_optimizer_coupons_remove( $ids, 'delete' === $job['mode'], $job['user'] );

	$job['failures'] = 0;
	$job['done']    += count( $result['changed'] );
	$job['skipped'] += array_sum( $result['skipped'] ) + count( $batch ) - count( $ids );
	$job['ceiling']  = [] === $batch ? 0 : min( $batch ) - 1;

	if ( count( $left ) === count( $batch ) ) {
		$job['state'] = 'finished';
	}

	return $job;
}

/**
 * Cancel the running job. Coupons already removed stay removed.
 *
 * @since 2.5.0
 * @return bool Whether a running job was cancelled.
 */
function es_optimizer_coupons_cancel_job(): bool {
	$job = es_optimizer_coupons_get_job();

	if ( null === $job || 'running' !== $job['state'] ) {
		return false;
	}

	es_optimizer_coupons_unschedule();
	$job['state'] = 'cancelled';

	return es_optimizer_coupons_save_job( $job );
}

/**
 * Forget a finished or cancelled job.
 *
 * @since 2.5.0
 * @return bool Whether no job is left, or a running one is kept.
 */
function es_optimizer_coupons_dismiss_job(): bool {
	$job = es_optimizer_coupons_get_job();

	if ( null !== $job && 'running' === $job['state'] ) {
		return false;
	}

	delete_option( ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION );
	delete_option( ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION );

	return null === es_optimizer_coupons_get_job();
}
