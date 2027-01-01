<?php
/**
 * Two columns on WordPress's list of users: the registration date, and the number of WooCommerce orders.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Add the columns that are switched on, once WordPress has started to open its list of users.
 *
 * @since 2.8.0
 */
function es_optimizer_init_user_columns(): void {
	// The list of a whole network shows the registration date already, and its users can have orders in many shops.
	if ( is_network_admin() || [] === es_optimizer_get_user_columns() ) {
		return;
	}

	add_filter( 'manage_users_columns', 'es_optimizer_add_user_columns' );
	add_filter( 'manage_users_sortable_columns', 'es_optimizer_sort_user_columns' );
	add_filter( 'manage_users_custom_column', 'es_optimizer_fill_user_column', 10, 3 );
	add_filter( 'users_list_table_query_args', 'es_optimizer_filter_user_list_args' );
	add_action( 'pre_user_query', 'es_optimizer_order_users_by_orders' );
}

/**
 * Get the columns that are switched on, and that this person may see.
 *
 * @since 2.8.0
 * @return array<string, string> Headings, keyed by column ID.
 */
function es_optimizer_get_user_columns(): array {
	$columns = [];

	if ( es_optimizer_is_option_enabled( 'show_user_registered' ) ) {
		$columns['es_optimizer_registered'] = __( 'Registered', 'enginescript-site-optimizer' );
	}

	// WooCommerce asks for the same right before it shows its list of orders.
	if ( es_optimizer_is_option_enabled( 'show_user_orders' ) && class_exists( 'WooCommerce' ) && current_user_can( 'edit_shop_orders' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce adds it.
		$columns['es_optimizer_orders'] = __( 'Orders', 'enginescript-site-optimizer' );
	}

	return $columns;
}

/**
 * Add the columns after the ones that the list has.
 *
 * @since 2.8.0
 * @param mixed $columns Headings, keyed by column ID.
 * @return mixed Headings, keyed by column ID.
 */
function es_optimizer_add_user_columns( mixed $columns ): mixed {
	return is_array( $columns ) ? array_merge( $columns, es_optimizer_get_user_columns() ) : $columns;
}

/**
 * Let a click on a heading sort the list: the newest accounts, or the ones with the most orders, come first.
 *
 * @since 2.8.0
 * @param mixed $columns Sortable columns: what each sorts by, whether the highest comes first, a short heading, and a text for screen readers.
 * @return mixed Sortable columns.
 */
function es_optimizer_sort_user_columns( mixed $columns ): mixed {
	$headings = es_optimizer_get_user_columns();
	$sortable = [
		'es_optimizer_registered' => [ 'registered', true, $headings['es_optimizer_registered'] ?? '', __( 'Table ordered by registration date.', 'enginescript-site-optimizer' ) ],
		'es_optimizer_orders'     => [ 'es_optimizer_orders', true, $headings['es_optimizer_orders'] ?? '', __( 'Table ordered by number of orders.', 'enginescript-site-optimizer' ) ],
	];

	return is_array( $columns ) ? array_merge( $columns, array_intersect_key( $sortable, $headings ) ) : $columns;
}

/**
 * Sort the list by what a click on one of the headings asks for.
 *
 * Accounts with the same date or the same number of orders follow each other by username. Without a fixed
 * order among them, the same account could be on two pages of the list, and another one on none.
 *
 * @since 2.8.0
 * @param mixed $args Arguments of the user query.
 * @return mixed Arguments of the user query.
 */
function es_optimizer_filter_user_list_args( mixed $args ): mixed {
	if ( ! is_array( $args ) ) {
		return $args;
	}

	$order   = 'DESC' === strtoupper( es_optimizer_autoload_to_string( $args['order'] ?? '' ) ) ? 'DESC' : 'ASC';
	$columns = es_optimizer_get_user_columns();

	if ( 'registered' === ( $args['orderby'] ?? '' ) && isset( $columns['es_optimizer_registered'] ) ) {
		$args['orderby'] = [
			'registered' => $order,
			'login'      => 'ASC',
		];
	}

	if ( 'es_optimizer_orders' === ( $args['orderby'] ?? '' ) && isset( $columns['es_optimizer_orders'] ) ) {
		$args['orderby']             = 'login';
		$args['order']               = 'ASC';
		$args['es_optimizer_orders'] = $order;
		// WordPress keeps the results of user queries until an account changes, and a new order changes none.
		$args['cache_results'] = false;
	}

	return $args;
}

/**
 * Add the number of orders to the query of the list, when it is sorted by it. Accounts without orders count as 0.
 *
 * @since 2.8.0
 * @param WP_User_Query $query User query.
 */
function es_optimizer_order_users_by_orders( WP_User_Query $query ): void {
	$order    = $query->get( 'es_optimizer_orders' );
	$database = es_optimizer_autoload_db();

	if ( null === $database || ! in_array( $order, [ 'ASC', 'DESC' ], true ) ) {
		return;
	}

	$orders = es_optimizer_get_user_orders_query( $database );
	$join   = $database->prepare( ' LEFT JOIN (' . $orders['sql'] . ') es_orders ON es_orders.user_id = %i.ID', [ ...$orders['args'], $database->users ] );

	$query->query_from    = es_optimizer_autoload_to_string( $query->query_from ) . es_optimizer_autoload_to_string( $join );
	$query->query_orderby = (string) $database->prepare( 'ORDER BY COALESCE(es_orders.total, 0) ' . ( 'DESC' === $order ? 'DESC' : 'ASC' ) . ', %i.user_login ASC', $database->users );
}

/**
 * Build the query that counts the orders of each customer.
 *
 * It counts what WooCommerce's list of orders shows for a customer: no refunds, nothing in the Trash, and no
 * checkout that was never finished. WooCommerce's own count, which it keeps for each customer, has those
 * checkouts too, and is missing for every customer whose count nothing has asked for.
 *
 * @since 2.8.0
 * @param wpdb            $database WordPress database.
 * @param array<int, int> $ids      User IDs to look at; none for every customer.
 * @return array{sql: literal-string, args: array<int, int|string>} Query with placeholders, built from fixed text only, and their values.
 */
function es_optimizer_get_user_orders_query( wpdb $database, array $ids = [] ): array {
	$statuses = array_intersect( array_map( es_optimizer_autoload_to_string( ... ), array_keys( wc_get_order_statuses() ) ), get_post_stati( [ 'show_in_admin_all_list' => true ] ) );
	$orders   = es_optimizer_coupons_order_source( $database )['orders'];
	$in_posts = $orders === $database->posts;

	$sql  = $in_posts
		? 'SELECT CAST(c.meta_value AS UNSIGNED) AS user_id, COUNT(*) AS total FROM %i c' . es_optimizer_get_customer_index( $database ) . ' INNER JOIN %i o ON o.ID = c.post_id WHERE c.meta_key = %s AND CAST(c.meta_value AS UNSIGNED) > 0 AND o.post_type = %s AND '
		: 'SELECT o.customer_id AS user_id, COUNT(*) AS total FROM %i o WHERE o.customer_id > 0 AND o.type = %s AND ';
	$args = $in_posts ? [ $database->postmeta, $orders, '_customer_user', 'shop_order' ] : [ $orders, 'shop_order' ];

	// Other plugins can take every status out of the list, which shows no order then.
	$sql .= [] === $statuses ? '0 = 1' : ( $in_posts ? 'o.post_status' : 'o.status' ) . ' IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
	array_push( $args, ...$statuses );

	if ( [] !== $ids ) {
		$sql .= ( $in_posts ? ' AND CAST(c.meta_value AS UNSIGNED) IN (' : ' AND o.customer_id IN (' ) . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
		array_push( $args, ...$ids );
	}

	return [
		'sql'  => $sql . ' GROUP BY user_id',
		'args' => $args,
	];
}

/**
 * Tell the database which index finds the customers of orders that are stored as posts.
 *
 * MySQL and MariaDB read the whole table of post meta otherwise, which takes several times as long in a
 * large shop. Naming an index that a site does not have would be an error.
 *
 * @since 2.8.0
 * @param wpdb $database WordPress database.
 * @return literal-string Part of a query, or nothing for a table without the index.
 */
function es_optimizer_get_customer_index( wpdb $database ): string {
	$index = $database->get_results( (string) $database->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $database->postmeta, 'meta_key' ), 'ARRAY_A' );

	return is_array( $index ) && [] !== $index ? ' FORCE INDEX (meta_key)' : '';
}

/**
 * Count the orders of some users, with one query.
 *
 * @since 2.8.0
 * @param array<int, int> $ids User IDs.
 * @return array<int, int>|null Number of orders, keyed by user ID, or null when the query failed.
 */
function es_optimizer_count_user_orders( array $ids ): ?array {
	$database = es_optimizer_autoload_db();

	if ( null === $database || [] === $ids ) {
		return null;
	}

	$orders = es_optimizer_get_user_orders_query( $database, $ids );
	$rows   = $database->get_results( (string) $database->prepare( $orders['sql'], $orders['args'] ), 'ARRAY_A' );

	if ( ! is_array( $rows ) || '' !== $database->last_error ) {
		return null;
	}

	$counts = array_fill_keys( $ids, 0 );

	foreach ( $rows as $row ) {
		$row = es_optimizer_users_as_array( $row );

		$counts[ es_optimizer_autoload_to_int( $row['user_id'] ?? 0 ) ] = es_optimizer_autoload_to_int( $row['total'] ?? 0 );
	}

	return $counts;
}

/**
 * Print a cell of one of the columns.
 *
 * @since 2.8.0
 * @param mixed $output  Content of the cell.
 * @param mixed $column  Column ID.
 * @param mixed $user_id User ID.
 * @return mixed Content of the cell.
 */
function es_optimizer_fill_user_column( mixed $output, mixed $column, mixed $user_id ): mixed {
	return match ( $column ) {
		'es_optimizer_registered' => es_optimizer_get_user_registered_cell( es_optimizer_autoload_to_int( $user_id ) ),
		'es_optimizer_orders'     => es_optimizer_get_user_orders_cell( es_optimizer_autoload_to_int( $user_id ) ),
		default                   => $output,
	};
}

/**
 * Get the date on which an account was made, in the date format and the timezone of the site.
 *
 * @since 2.8.0
 * @param int $user_id User ID.
 * @return string Content of the cell.
 */
function es_optimizer_get_user_registered_cell( int $user_id ): string {
	$user = get_userdata( $user_id );
	// An account that another program has added can have no date, or one of zeros. PHP reads no date as today.
	$time = false === $user || '' === $user->user_registered ? 0 : (int) strtotime( $user->user_registered . ' UTC' );

	return $time > 0 ? esc_html( (string) wp_date( es_optimizer_autoload_to_string( get_option( 'date_format' ) ), $time ) ) : es_optimizer_get_unknown_cell();
}

/**
 * Get the number of orders of a user, with a link to them.
 *
 * @since 2.8.0
 * @param int $user_id User ID.
 * @return string Content of the cell.
 */
function es_optimizer_get_user_orders_cell( int $user_id ): string {
	$count    = es_optimizer_get_listed_user_orders( $user_id );
	$database = es_optimizer_autoload_db();

	if ( null === $count || null === $database ) {
		return es_optimizer_get_unknown_cell();
	}

	if ( 0 === $count ) {
		return '0';
	}

	$in_posts = es_optimizer_coupons_order_source( $database )['orders'] === $database->posts;
	$number   = number_format_i18n( $count );

	return sprintf(
		'<a href="%1$s"><span aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></a>',
		esc_url( admin_url( ( $in_posts ? 'edit.php?post_type=shop_order' : 'admin.php?page=wc-orders' ) . '&_customer_user=' . $user_id ) ),
		esc_html( $number ),
		/* translators: %s: Number of orders. */
		esc_html( sprintf( _n( '%s order of this customer', '%s orders of this customer', $count, 'enginescript-site-optimizer' ), $number ) )
	);
}

/**
 * Get what stands in a cell whose value is not known.
 *
 * @since 2.8.0
 * @return string Content of the cell.
 */
function es_optimizer_get_unknown_cell(): string {
	return '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'Unknown', 'enginescript-site-optimizer' ) . '</span>';
}

/**
 * Get the number of orders of a user. The first user of a page reads the numbers of all of them.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") WordPress keeps the list that it shows in a global.
 * @param int $user_id User ID.
 * @return int|null Number of orders, or null when it could not be read.
 */
function es_optimizer_get_listed_user_orders( int $user_id ): ?int {
	/**
	 * Number of orders, keyed by user ID.
	 *
	 * @var array<int, int|null> $counts
	 */
	static $counts = [];

	if ( ! array_key_exists( $user_id, $counts ) ) {
		$ids    = array_unique( [ $user_id, ...es_optimizer_get_listed_user_ids( $GLOBALS['wp_list_table'] ?? null ) ] );
		$counts = ( es_optimizer_count_user_orders( $ids ) ?? array_fill_keys( $ids, null ) ) + $counts;
	}

	return $counts[ $user_id ];
}

/**
 * Get the users on the page of the list that is shown.
 *
 * @since 2.8.0
 * @param mixed $table WordPress's list.
 * @return array<int, int> User IDs.
 */
function es_optimizer_get_listed_user_ids( mixed $table ): array {
	$users = $table instanceof WP_List_Table ? es_optimizer_users_as_array( $table->items ) : [];

	return array_values( array_map( static fn ( mixed $user ): int => $user instanceof WP_User ? $user->ID : 0, $users ) );
}
