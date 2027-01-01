<?php
/**
 * Post meta: which keys the posts of a type carry, which code writes them when a
 * post is saved, and a reversible block that stops chosen keys from being added
 * to posts that do not have them yet.
 *
 * Nothing in this file changes or deletes an existing meta value. A blocked key can still be
 * updated on a post that already has it; only adding it to a post is refused.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Option that lists the blocked meta keys by post type; autoloaded while it exists, deleted when empty.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_BLOCKED_OPTION = 'es_optimizer_meta_blocked';

/**
 * Option that holds a save recording's end time and user, "time|user ID"; autoloaded while it exists.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_RECORDING_OPTION = 'es_optimizer_meta_recording';

/**
 * Option that holds the meta writes of the last save recording; never autoloaded.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_WRITES_OPTION = 'es_optimizer_meta_writes';

/**
 * Transient that keeps the last scan of each post type.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT = 'es_optimizer_meta_scan';

/**
 * Seconds a scan is kept.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_SCAN_SECONDS = 86400;

/**
 * Seconds a save recording runs.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_RECORDING_SECONDS = 900;

/**
 * Most meta keys a scan lists.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_MAX_KEYS = 5000;

/**
 * Most writes a save recording keeps.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_MAX_WRITES = 1000;

/**
 * Most keys that can be blocked for one post type.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_MAX_BLOCKED = 500;

/**
 * Keys listed on one page of the tab.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_PER_PAGE = 100;

/**
 * The form of an ACF field key, as ACF stores it in a value's "_" companion.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_ACF_KEY_PATTERN = '/^field_[A-Za-z0-9_]{1,64}\z/';

/**
 * Meta keys that WordPress itself writes and reads.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_CORE_KEYS = [
	'_edit_lock',
	'_edit_last',
	'_thumbnail_id',
	'_encloseme',
	'_pingme',
	'_trackbackme',
	'_customize_changeset_uuid',
	'_customize_draft_post_name',
	'_customize_restore_dismissed',
	'footnotes',
];

/**
 * Product meta keys that WooCommerce writes and reads.
 *
 * @since 2.5.0
 */
const ES_SITE_OPTIMIZER_META_WOOCOMMERCE_KEYS = [
	'_sku',
	'_global_unique_id',
	'_price',
	'_regular_price',
	'_sale_price',
	'_sale_price_dates_from',
	'_sale_price_dates_to',
	'total_sales',
	'_tax_status',
	'_tax_class',
	'_manage_stock',
	'_stock',
	'_stock_status',
	'_backorders',
	'_low_stock_amount',
	'_sold_individually',
	'_weight',
	'_length',
	'_width',
	'_height',
	'_upsell_ids',
	'_crosssell_ids',
	'_purchase_note',
	'_default_attributes',
	'_product_attributes',
	'_product_image_gallery',
	'_virtual',
	'_downloadable',
	'_downloadable_files',
	'_download_limit',
	'_download_expiry',
	'_wc_average_rating',
	'_wc_rating_count',
	'_wc_review_count',
	'_product_version',
	'_product_url',
	'_button_text',
	'_children',
	'_variation_description',
	'_cogs_total_value',
	'_cogs_value_is_additive',
];

/**
 * Get the post types whose meta can be inspected: those with an admin screen.
 *
 * @since 2.5.0
 * @return array<string, string> Labels by post type.
 */
function es_optimizer_meta_post_types(): array {
	return es_optimizer_meta_read_post_types( get_post_types( [ 'show_ui' => true ], 'objects' ) );
}

/**
 * Read the post type objects that get_post_types() returns into labels by post type.
 *
 * @since 2.5.0
 * @param mixed $objects Post type objects by name.
 * @return array<string, string> Labels by post type.
 */
function es_optimizer_meta_read_post_types( mixed $objects ): array {
	if ( ! is_array( $objects ) ) {
		return [];
	}

	$types = [];

	foreach ( array_map( es_optimizer_meta_type_label( ... ), $objects ) as $name => $label ) {
		if ( null !== $label ) {
			$types[ (string) $name ] = $label;
		}
	}

	return $types;
}

/**
 * Read the plural label of a post type object.
 *
 * @since 2.5.0
 * @param mixed $type Post type object from get_post_types().
 * @return string|null Label, or null when it is not a post type object.
 */
function es_optimizer_meta_type_label( mixed $type ): ?string {
	return $type instanceof WP_Post_Type ? es_optimizer_autoload_to_string( $type->labels->name ?? $type->name ) : null;
}

/**
 * Choose the post type a request asks for, or the first sensible one.
 *
 * @since 2.5.0
 * @param string                $requested Requested post type, or an empty string.
 * @param array<string, string> $types     Post types from es_optimizer_meta_post_types().
 * @return string Post type: the requested one when it exists, else products, else posts, else the first.
 */
function es_optimizer_meta_choose_post_type( string $requested, array $types ): string {
	foreach ( [ $requested, 'product', 'post' ] as $candidate ) {
		if ( isset( $types[ $candidate ] ) ) {
			return $candidate;
		}
	}

	return (string) array_key_first( $types );
}

/**
 * Check whether a meta key belongs to WordPress, WooCommerce, or this plugin, and may not be blocked.
 *
 * @since 2.5.0
 * @param string $key Meta key.
 * @return bool Whether the key is locked.
 */
function es_optimizer_meta_is_locked( string $key ): bool {
	return null !== es_optimizer_meta_known_owner( $key );
}

/**
 * Get the owner of a key that WordPress or WooCommerce defines.
 *
 * @since 2.5.0
 * @param string $key Meta key.
 * @return string|null 'core', 'woocommerce', or null.
 */
function es_optimizer_meta_known_owner( string $key ): ?string {
	if ( in_array( $key, ES_SITE_OPTIMIZER_META_WOOCOMMERCE_KEYS, true ) || str_starts_with( $key, 'attribute_' ) ) {
		return 'woocommerce';
	}

	foreach ( [ '_wp_', '_oembed_', '_menu_item_', '_es_optimizer' ] as $prefix ) {
		if ( str_starts_with( $key, $prefix ) ) {
			return 'core';
		}
	}

	return in_array( $key, ES_SITE_OPTIMIZER_META_CORE_KEYS, true ) ? 'core' : null;
}

/**
 * Scan the meta keys of a post type: how many posts carry each, how many values are empty, and their size.
 *
 * The drafts that WordPress creates when "Add New" is opened, and that were never saved, are left out.
 *
 * @since 2.5.0
 * @param string $post_type Post type.
 * @return array{posts: int, keys: array<int, array{key: string, posts: int, empty: int, bytes: int}>, time: int, seconds: float}|null The scan, or null when the database cannot be read.
 */
function es_optimizer_meta_scan( string $post_type ): ?array {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return null;
	}

	$started = microtime( true );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An on-demand scan, kept in a transient afterwards.
	$posts = $database->get_var(
		(string) $database->prepare( "SELECT COUNT(*) FROM %i WHERE post_type = %s AND post_status <> 'auto-draft'", $database->posts, $post_type )
	);
	$found = $database->get_results(
		(string) $database->prepare(
			"SELECT pm.meta_key, COUNT(DISTINCT pm.post_id) AS posts, SUM(CASE WHEN pm.meta_value IS NULL OR pm.meta_value = '' THEN 1 ELSE 0 END) AS empty_values, COALESCE(SUM(LENGTH(pm.meta_value)), 0) AS bytes FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE p.post_type = %s AND p.post_status <> 'auto-draft' GROUP BY pm.meta_key ORDER BY posts DESC, pm.meta_key ASC LIMIT %d",
			$database->postmeta,
			$database->posts,
			$post_type,
			ES_SITE_OPTIMIZER_META_MAX_KEYS
		),
		'ARRAY_A'
	);
	// phpcs:enable

	if ( null === $posts || ! is_array( $found ) || '' !== $database->last_error ) {
		return null;
	}

	return [
		'posts'   => es_optimizer_autoload_to_int( $posts ),
		'keys'    => array_values( array_filter( array_map( es_optimizer_meta_read_scan_row( ... ), $found ) ) ),
		'time'    => time(),
		'seconds' => round( microtime( true ) - $started, 2 ),
	];
}

/**
 * Read one row of a scan, from the database or from the kept scan.
 *
 * @since 2.5.0
 * @param mixed $row Row.
 * @return array{key: string, posts: int, empty: int, bytes: int}|null The row, or null when it is not well formed.
 */
function es_optimizer_meta_read_scan_row( mixed $row ): ?array {
	if ( ! is_array( $row ) ) {
		return null;
	}

	$key = $row['meta_key'] ?? $row['key'] ?? null;

	if ( ! is_string( $key ) && ! is_int( $key ) ) {
		return null;
	}

	return [
		'key'   => (string) $key,
		'posts' => es_optimizer_autoload_to_int( $row['posts'] ?? 0 ),
		'empty' => es_optimizer_autoload_to_int( $row['empty_values'] ?? $row['empty'] ?? 0 ),
		'bytes' => es_optimizer_autoload_to_int( $row['bytes'] ?? 0 ),
	];
}

/**
 * Scan a post type again, with the ACF fields of its keys, and keep the result.
 *
 * @since 2.5.0
 * @param string $post_type Post type.
 * @return bool Whether the scan ran and was kept.
 */
function es_optimizer_meta_rescan( string $post_type ): bool {
	$scan = es_optimizer_meta_scan( $post_type );

	if ( null === $scan ) {
		return false;
	}

	$scan['acf']        = es_optimizer_meta_acf_fields( $post_type );
	$kept               = es_optimizer_meta_kept_scans();
	$kept[ $post_type ] = $scan;

	return set_transient( ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT, $kept, ES_SITE_OPTIMIZER_META_SCAN_SECONDS );
}

/**
 * Get every kept scan, as stored.
 *
 * @since 2.5.0
 * @return array<array-key, mixed> Kept scans by post type.
 */
function es_optimizer_meta_kept_scans(): array {
	$kept = get_transient( ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT );

	if ( ! is_array( $kept ) ) {
		return [];
	}

	return $kept;
}

/**
 * Get the kept scan of a post type. Showing the tab never scans; only the scan button does.
 *
 * @since 2.5.0
 * @param string $post_type Post type.
 * @return array{posts: int, keys: array<int, array{key: string, posts: int, empty: int, bytes: int}>, acf: array<string, array{field: string, label: string, group: string, group_id: int, status: string}>, time: int, seconds: float}|null The scan, with the ACF fields of its keys, or null when none is kept.
 */
function es_optimizer_meta_get_scan( string $post_type ): ?array {
	$scan = es_optimizer_meta_kept_scans()[ $post_type ] ?? null;

	if ( ! is_array( $scan ) || ! isset( $scan['keys'] ) || ! is_array( $scan['keys'] ) ) {
		return null;
	}

	return [
		'posts'   => es_optimizer_autoload_to_int( $scan['posts'] ?? 0 ),
		'keys'    => array_values( array_filter( array_map( es_optimizer_meta_read_scan_row( ... ), $scan['keys'] ) ) ),
		'acf'     => isset( $scan['acf'] ) && is_array( $scan['acf'] ) ? es_optimizer_meta_read_acf_map( $scan['acf'] ) : [],
		'time'    => es_optimizer_autoload_to_int( $scan['time'] ?? 0 ),
		'seconds' => is_numeric( $scan['seconds'] ?? null ) ? (float) $scan['seconds'] : 0.0,
	];
}

/**
 * Read kept ACF fields back into their shape.
 *
 * @since 2.5.0
 * @param array<array-key, mixed> $kept Kept fields by meta key.
 * @return array<string, array{field: string, label: string, group: string, group_id: int, status: string}> ACF fields by meta key.
 */
function es_optimizer_meta_read_acf_map( array $kept ): array {
	$fields = [];

	foreach ( array_map( es_optimizer_meta_read_acf_field( ... ), $kept ) as $key => $field ) {
		if ( null !== $field ) {
			$fields[ (string) $key ] = $field;
		}
	}

	return $fields;
}

/**
 * Read one kept ACF field.
 *
 * @since 2.5.0
 * @param mixed $field Kept field.
 * @return array{field: string, label: string, group: string, group_id: int, status: string}|null The field, or null when it is not well formed.
 */
function es_optimizer_meta_read_acf_field( mixed $field ): ?array {
	if ( ! is_array( $field ) || ! isset( $field['field'] ) || ! is_string( $field['field'] ) ) {
		return null;
	}

	$status = es_optimizer_autoload_to_string( $field['status'] ?? '' );

	return [
		'field'    => $field['field'],
		'label'    => es_optimizer_autoload_to_string( $field['label'] ?? '' ),
		'group'    => es_optimizer_autoload_to_string( $field['group'] ?? '' ),
		'group_id' => es_optimizer_autoload_to_int( $field['group_id'] ?? 0 ),
		'status'   => 'active' === $status || 'inactive' === $status ? $status : 'missing',
	];
}

/**
 * Map the meta keys of a post type to the ACF fields and field groups that define them.
 *
 * Beside each field value "name", ACF stores a hidden key "_name" whose value is
 * the field's key, such as "field_5a1b2c3d4e5f6". In the database, that field key
 * is the post name of the field's definition, whose parent is its field group
 * (or, for a sub-field, another field). A field key with no definition in the
 * database belongs to a field defined in PHP or JSON, or to a deleted group.
 *
 * @since 2.5.0
 * @param string $post_type Post type.
 * @return array<string, array{field: string, label: string, group: string, group_id: int, status: string}> ACF field by meta key, for the value key and for its "_" companion. Status: 'active', 'inactive', or 'missing'.
 */
function es_optimizer_meta_acf_fields( string $post_type ): array {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return [];
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- On-demand inspection for an administrator.
	$references = $database->get_results(
		(string) $database->prepare(
			"SELECT pm.meta_key, MAX(pm.meta_value) AS field_key FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE p.post_type = %s AND p.post_status <> 'auto-draft' AND pm.meta_key LIKE %s AND pm.meta_value LIKE %s GROUP BY pm.meta_key LIMIT %d",
			$database->postmeta,
			$database->posts,
			$post_type,
			$database->esc_like( '_' ) . '%',
			$database->esc_like( 'field_' ) . '%',
			ES_SITE_OPTIMIZER_META_MAX_KEYS
		),
		'ARRAY_A'
	);
	// phpcs:enable

	$field_keys = [];

	foreach ( is_array( $references ) ? $references : [] as $row ) {
		$reference = es_optimizer_autoload_to_string( $row['meta_key'] ?? '' );
		$field_key = es_optimizer_autoload_to_string( $row['field_key'] ?? '' );

		if ( strlen( $reference ) > 1 && 1 === preg_match( ES_SITE_OPTIMIZER_META_ACF_KEY_PATTERN, $field_key ) ) {
			$field_keys[ $reference ] = $field_key;
		}
	}

	return es_optimizer_meta_map_acf_fields( $field_keys, es_optimizer_meta_acf_posts( array_values( array_unique( $field_keys ) ) ) );
}

/**
 * Read ACF's field definitions, and their parents up to the field groups.
 *
 * @since 2.5.0
 * @param array<int, string> $field_keys ACF field keys.
 * @return array<string, array{id: int, name: string, title: string, parent: int, type: string, status: string}> Definitions by field key, and by "#ID" for every post read.
 */
function es_optimizer_meta_acf_posts( array $field_keys ): array {
	$database = es_optimizer_autoload_db();
	$posts    = [];

	if ( null === $database || [] === $field_keys ) {
		return [];
	}

	$rows = es_optimizer_meta_acf_rows( $database, 'post_name', array_slice( $field_keys, 0, ES_SITE_OPTIMIZER_META_MAX_KEYS ) );

	// Fields nest inside repeaters, groups, and flexible content: walk up at most five levels to reach each group.
	for ( $level = 0; $level < 6 && [] !== $rows; $level++ ) {
		$rows = es_optimizer_meta_acf_rows( $database, 'ID', es_optimizer_meta_note_acf_posts( $rows, 0 === $level, $posts ) );
	}

	return $posts;
}

/**
 * Keep one level of ACF posts, and list the parent fields not read yet.
 *
 * @since 2.5.0
 * @param array<int, array{id: int, name: string, title: string, parent: int, type: string, status: string}>    $rows    Posts of this level.
 * @param bool                                                                                                  $by_name Whether to keep the posts by field key as well, for the first level.
 * @param array<string, array{id: int, name: string, title: string, parent: int, type: string, status: string}> $posts   Posts kept so far, updated.
 * @return array<int, int> IDs of the parents to read next.
 */
function es_optimizer_meta_note_acf_posts( array $rows, bool $by_name, array &$posts ): array {
	$parents = [];

	foreach ( $rows as $post ) {
		$posts[ '#' . $post['id'] ] = $post;

		if ( $by_name ) {
			$posts[ $post['name'] ] = $post;
		}

		if ( 'acf-field' === $post['type'] && $post['parent'] > 0 && ! isset( $posts[ '#' . $post['parent'] ] ) ) {
			$parents[ $post['parent'] ] = $post['parent'];
		}
	}

	return array_values( $parents );
}

/**
 * Read ACF field or field group posts by post name or by ID.
 *
 * @since 2.5.0
 * @param wpdb                   $database WordPress database.
 * @param string                 $column   'post_name' or 'ID'.
 * @param array<int, int|string> $values   Post names or IDs.
 * @return array<int, array{id: int, name: string, title: string, parent: int, type: string, status: string}> Posts.
 */
function es_optimizer_meta_acf_rows( wpdb $database, string $column, array $values ): array {
	if ( [] === $values ) {
		return [];
	}

	$column      = 'ID' === $column ? 'ID' : 'post_name';
	$placeholder = 'ID' === $column ? '%d' : '%s';

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- ACF's definitions; the column is one of two fixed names and the IN list holds placeholders only.
	$rows = $database->get_results(
		(string) $database->prepare(
			"SELECT ID, post_name, post_title, post_parent, post_type, post_status FROM %i WHERE post_type IN ('acf-field', 'acf-field-group') AND {$column} IN (" . implode( ',', array_fill( 0, count( $values ), $placeholder ) ) . ')',
			array_merge( [ $database->posts ], $values )
		),
		'ARRAY_A'
	);
	// phpcs:enable

	return is_array( $rows ) ? array_map( es_optimizer_meta_read_acf_post( ... ), $rows ) : [];
}

/**
 * Read one ACF definition row.
 *
 * @since 2.5.0
 * @param array<array-key, mixed> $row Database row.
 * @return array{id: int, name: string, title: string, parent: int, type: string, status: string} Definition.
 */
function es_optimizer_meta_read_acf_post( array $row ): array {
	return [
		'id'     => es_optimizer_autoload_to_int( $row['ID'] ?? 0 ),
		'name'   => es_optimizer_autoload_to_string( $row['post_name'] ?? '' ),
		'title'  => es_optimizer_autoload_to_string( $row['post_title'] ?? '' ),
		'parent' => es_optimizer_autoload_to_int( $row['post_parent'] ?? 0 ),
		'type'   => es_optimizer_autoload_to_string( $row['post_type'] ?? '' ),
		'status' => es_optimizer_autoload_to_string( $row['post_status'] ?? '' ),
	];
}

/**
 * Join the meta keys to their ACF fields and field groups.
 *
 * @since 2.5.0
 * @param array<string, string>                                                                                 $field_keys Field key by "_name" meta key.
 * @param array<string, array{id: int, name: string, title: string, parent: int, type: string, status: string}> $posts      Definitions from es_optimizer_meta_acf_posts().
 * @return array<string, array{field: string, label: string, group: string, group_id: int, status: string}> ACF field by meta key, for the value key and for its "_" companion.
 */
function es_optimizer_meta_map_acf_fields( array $field_keys, array $posts ): array {
	$fields = [];

	foreach ( $field_keys as $reference => $field_key ) {
		$entry = es_optimizer_meta_acf_entry( $field_key, $posts );

		$fields[ $reference ]              = $entry;
		$fields[ substr( $reference, 1 ) ] = $entry;
	}

	return $fields;
}

/**
 * Describe one ACF field and its field group.
 *
 * @since 2.5.0
 * @param string                                                                                                $field_key ACF field key.
 * @param array<string, array{id: int, name: string, title: string, parent: int, type: string, status: string}> $posts     Definitions from es_optimizer_meta_acf_posts().
 * @return array{field: string, label: string, group: string, group_id: int, status: string} Field and group; status 'missing' when no group in the database defines it.
 */
function es_optimizer_meta_acf_entry( string $field_key, array $posts ): array {
	$field = $posts[ $field_key ] ?? null;
	$group = $field;

	for ( $level = 0; null !== $group && 'acf-field-group' !== $group['type'] && $level < 6; $level++ ) {
		$group = $posts[ '#' . $group['parent'] ] ?? null;
	}

	if ( null === $field || null === $group || 'acf-field-group' !== $group['type'] ) {
		return [
			'field'    => $field_key,
			'label'    => null === $field ? '' : $field['title'],
			'group'    => '',
			'group_id' => 0,
			'status'   => 'missing',
		];
	}

	return [
		'field'    => $field_key,
		'label'    => $field['title'],
		'group'    => $group['title'],
		'group_id' => $group['id'],
		'status'   => 'publish' === $group['status'] ? 'active' : 'inactive',
	];
}

/**
 * Describe who probably writes a meta key, from the strongest evidence available.
 *
 * In order: WordPress or WooCommerce; an ACF field group; the code a recorded
 * save saw write it; a plugin or theme whose code contains the key; a plugin or
 * theme whose name the key starts with; no installed code at all.
 *
 * @since 2.5.0
 * @param string                                                                                                                                                                                                                                                                                                                                                                       $key     Meta key.
 * @param array{sources: array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>, acf: array<string, array{field: string, label: string, group: string, group_id: int, status: string}>, writers: array<string, string>, code: array<array-key, array{found: array<int, string>, searched: bool}>, rest: array<int, string>} $context Evidence for the post type.
 * @return array{type: string, label: string, active: bool, group_id: int} Owner type, label, whether active code is known to write it, and the ACF field group ID, if any.
 */
function es_optimizer_meta_describe_key( string $key, array $context ): array {
	$known = es_optimizer_meta_known_owner( $key );

	if ( null !== $known ) {
		return [
			'type'     => $known,
			'label'    => 'woocommerce' === $known ? __( 'WooCommerce (locked)', 'enginescript-site-optimizer' ) : __( 'WordPress (locked)', 'enginescript-site-optimizer' ),
			'active'   => true,
			'group_id' => 0,
		];
	}

	if ( isset( $context['acf'][ $key ] ) ) {
		return es_optimizer_meta_describe_acf( $context['acf'][ $key ] );
	}

	$writer = $context['writers'][ $key ] ?? 'core';
	$code   = $context['code'][ $key ] ?? null;
	$owner  = es_optimizer_autoload_source_by_key( 'core' === $writer ? null : $writer, $context['sources'] )
		?? es_optimizer_autoload_found_source( $code['found'] ?? [], $context['sources'] )
		?? es_optimizer_autoload_match_source( strtolower( ltrim( $key, '_' ) ), $context['sources'] );

	if ( null !== $owner ) {
		return [
			'type'     => $owner['type'],
			'label'    => es_optimizer_autoload_source_label( $owner ),
			'active'   => $owner['active'],
			'group_id' => 0,
		];
	}

	return es_optimizer_meta_describe_unknown( $writer, $code );
}

/**
 * Describe a key that belongs to an ACF field.
 *
 * @since 2.5.0
 * @param array{field: string, label: string, group: string, group_id: int, status: string} $field ACF field and group.
 * @return array{type: string, label: string, active: bool, group_id: int} Owner description.
 */
function es_optimizer_meta_describe_acf( array $field ): array {
	$label = '' !== $field['label'] ? $field['label'] : $field['field'];

	$text = match ( $field['status'] ) {
		/* translators: 1: Field label, 2: Field group title. */
		'active' => sprintf( __( 'ACF field "%1$s" in the active field group "%2$s"', 'enginescript-site-optimizer' ), $label, $field['group'] ),
		/* translators: 1: Field label, 2: Field group title. */
		'inactive' => sprintf( __( 'ACF field "%1$s" in the inactive field group "%2$s"', 'enginescript-site-optimizer' ), $label, $field['group'] ),
		/* translators: %s: Field label or key. */
		default => sprintf( __( 'ACF field "%s", defined in code or in a deleted field group', 'enginescript-site-optimizer' ), $label ),
	};

	return [
		'type'     => 'acf',
		'label'    => $text,
		'active'   => 'inactive' !== $field['status'],
		'group_id' => $field['group_id'],
	];
}

/**
 * Describe a key that no plugin or theme claims.
 *
 * @since 2.5.0
 * @param string                                                $writer Writer a recorded save saw, or 'core'.
 * @param array{found: array<int, string>, searched: bool}|null $code   Code search result, if any.
 * @return array{type: string, label: string, active: bool, group_id: int} Owner description.
 */
function es_optimizer_meta_describe_unknown( string $writer, ?array $code ): array {
	if ( 'core' !== $writer ) {
		return [
			'type'     => 'removed',
			/* translators: %s: Plugin or theme folder, such as "plugin:old-builder". */
			'label'    => sprintf( __( 'Code in %s, which is no longer installed', 'enginescript-site-optimizer' ), $writer ),
			'active'   => true,
			'group_id' => 0,
		];
	}

	if ( null !== $code && $code['searched'] ) {
		return [
			'type'     => 'orphan',
			'label'    => __( 'Not found in any installed plugin or theme: probably left behind by one that was removed', 'enginescript-site-optimizer' ),
			'active'   => false,
			'group_id' => 0,
		];
	}

	return [
		'type'     => 'unknown',
		'label'    => __( 'Unknown, possibly a removed plugin or theme', 'enginescript-site-optimizer' ),
		'active'   => false,
		'group_id' => 0,
	];
}

/**
 * Get the blocked meta keys by post type, without a database query when there are none.
 *
 * @since 2.5.0
 * @return array<string, array<int, string>> Blocked keys by post type.
 */
function es_optimizer_meta_get_blocked(): array {
	$all = wp_load_alloptions();

	if ( ! isset( $all[ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] ) ) {
		return [];
	}

	$stored = get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION, [] );

	if ( ! is_array( $stored ) ) {
		return [];
	}

	$blocked = [];

	foreach ( array_map( es_optimizer_meta_read_key_list( ... ), $stored ) as $post_type => $keys ) {
		if ( is_string( $post_type ) && '' !== $post_type && [] !== $keys ) {
			$blocked[ $post_type ] = $keys;
		}
	}

	return $blocked;
}

/**
 * Read a stored list of keys.
 *
 * @since 2.5.0
 * @param mixed $keys Stored list.
 * @return array<int, string> Valid keys.
 */
function es_optimizer_meta_read_key_list( mixed $keys ): array {
	return is_array( $keys ) ? array_values( array_filter( $keys, es_optimizer_meta_is_valid_key( ... ) ) ) : [];
}

/**
 * Get the meta keys of a post type that are registered for the REST API.
 *
 * The REST API fails the whole save of a post when one of these keys cannot be
 * written, as the block editor's saves would if such a key were blocked. They
 * belong to active code by definition, so they are locked.
 *
 * @since 2.5.0
 * @param string $post_type Post type.
 * @return array<int, string> Keys registered for every post type or for this one, with show_in_rest.
 */
function es_optimizer_meta_rest_keys( string $post_type ): array {
	return array_values( array_unique( array_merge( es_optimizer_meta_read_rest_keys( get_registered_meta_keys( 'post' ) ), es_optimizer_meta_read_rest_keys( get_registered_meta_keys( 'post', $post_type ) ) ) ) );
}

/**
 * Read the keys shown in the REST API from registered meta.
 *
 * @since 2.5.0
 * @param mixed $registered Registered meta: arguments by key.
 * @return array<int, string> Keys with show_in_rest.
 */
function es_optimizer_meta_read_rest_keys( mixed $registered ): array {
	$keys = [];

	foreach ( is_array( $registered ) ? array_keys( array_filter( $registered, static fn ( mixed $args ): bool => is_array( $args ) && ! empty( $args['show_in_rest'] ) ) ) : [] as $key ) {
		$keys[] = (string) $key;
	}

	return $keys;
}

/**
 * Check whether a submitted value can be a meta key.
 *
 * @since 2.5.0
 * @param mixed $key Submitted value.
 * @return bool Whether it is a non-empty string within the 255-byte column.
 * @psalm-assert-if-true non-empty-string $key
 * @phpstan-assert-if-true non-empty-string $key
 */
function es_optimizer_meta_is_valid_key( mixed $key ): bool {
	return is_string( $key ) && '' !== $key && strlen( $key ) <= 255;
}

/**
 * Store the blocked keys: autoloaded while there are any, deleted when there are none.
 *
 * @since 2.5.0
 * @param array<string, array<int, string>> $blocked Blocked keys by post type.
 * @return bool Whether the list is stored as given.
 */
function es_optimizer_meta_save_blocked( array $blocked ): bool {
	$blocked = array_filter( $blocked );

	if ( [] === $blocked ) {
		delete_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION );

		return false === get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION, false );
	}

	update_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION, $blocked, true );

	return get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) === $blocked;
}

/**
 * Stop the given keys from being added to posts of a type that do not have them yet.
 *
 * @since 2.5.0
 * @param string $post_type Post type.
 * @param mixed  $keys      Requested meta keys.
 * @return array{changed: array<int, string>, skipped: array<string, int>} Keys blocked, and the number skipped for each reason.
 */
function es_optimizer_meta_block( string $post_type, mixed $keys ): array {
	$result  = [
		'changed' => [],
		'skipped' => [],
	];
	$blocked = es_optimizer_meta_get_blocked();
	$current = $blocked[ $post_type ] ?? [];
	$rest    = es_optimizer_meta_rest_keys( $post_type );

	foreach ( es_optimizer_meta_normalize_keys( $keys, $result ) as $key ) {
		$reason = match ( true ) {
			es_optimizer_meta_is_locked( $key ) => 'locked',
			in_array( $key, $rest, true ) => 'rest',
			in_array( $key, $current, true ) => 'already_blocked',
			count( $current ) >= ES_SITE_OPTIMIZER_META_MAX_BLOCKED => 'over_limit',
			default => '',
		};

		if ( '' !== $reason ) {
			es_optimizer_autoload_count_skipped( $result, $reason, 1 );
			continue;
		}

		$current[]           = $key;
		$result['changed'][] = $key;
	}

	$blocked[ $post_type ] = $current;
	$result                = es_optimizer_meta_finish_change( $blocked, $result );
	es_optimizer_history_add( 'postmeta_block', $result['changed'], [ 'scope' => $post_type ] );

	return $result;
}

/**
 * Let the given keys be added to posts of a type again.
 *
 * @since 2.5.0
 * @param string $post_type Post type, or an empty string for every type.
 * @param mixed  $keys      Requested meta keys, or null for every blocked key.
 * @return array{changed: array<int, string>, skipped: array<string, int>} Keys unblocked, and the number skipped for each reason.
 */
function es_optimizer_meta_unblock( string $post_type, mixed $keys ): array {
	$result  = [
		'changed' => [],
		'skipped' => [],
	];
	$blocked = es_optimizer_meta_get_blocked();
	$wanted  = null === $keys ? null : es_optimizer_meta_normalize_keys( $keys, $result );

	foreach ( '' === $post_type ? array_keys( $blocked ) : [ $post_type ] as $type ) {
		$keep = [];

		foreach ( $blocked[ $type ] ?? [] as $key ) {
			if ( null === $wanted || in_array( $key, $wanted, true ) ) {
				$result['changed'][] = $key;
				continue;
			}

			$keep[] = $key;
		}

		$blocked[ $type ] = $keep;
	}

	if ( null !== $wanted ) {
		es_optimizer_autoload_count_skipped( $result, 'not_blocked', count( array_diff( $wanted, $result['changed'] ) ) );
	}

	$result = es_optimizer_meta_finish_change( $blocked, $result );
	es_optimizer_history_add( 'postmeta_unblock', $result['changed'], [ 'scope' => $post_type ] );

	return $result;
}

/**
 * Store a changed block list, or report every change as failed when it cannot be stored.
 *
 * @since 2.5.0
 * @param array<string, array<int, string>>                               $blocked Blocked keys by post type.
 * @param array{changed: array<int, string>, skipped: array<string, int>} $result  Result so far.
 * @return array{changed: array<int, string>, skipped: array<string, int>} Final result.
 */
function es_optimizer_meta_finish_change( array $blocked, array $result ): array {
	if ( [] !== $result['changed'] && ! es_optimizer_meta_save_blocked( $blocked ) ) {
		es_optimizer_autoload_count_skipped( $result, 'failed', count( $result['changed'] ) );
		$result['changed'] = [];
	}

	return $result;
}

/**
 * Turn requested keys into a bounded list of distinct keys.
 *
 * @since 2.5.0
 * @param mixed                                                           $keys   Submitted keys.
 * @param array{changed: array<int, string>, skipped: array<string, int>} $result Result, updated with invalid entries.
 * @return array<int, string> Keys, at most 100.
 */
function es_optimizer_meta_normalize_keys( mixed $keys, array &$result ): array {
	$valid = [];

	foreach ( is_array( $keys ) ? $keys : [] as $key ) {
		if ( ! es_optimizer_meta_is_valid_key( $key ) ) {
			es_optimizer_autoload_count_skipped( $result, 'invalid', 1 );
			continue;
		}

		$valid[ $key ] = $key;
	}

	es_optimizer_autoload_count_skipped( $result, 'invalid', max( 0, count( $valid ) - ES_SITE_OPTIMIZER_AUTOLOAD_MAX_CHANGES ) );

	return array_slice( array_values( $valid ), 0, ES_SITE_OPTIMIZER_AUTOLOAD_MAX_CHANGES );
}

/**
 * Add the "_" companion of each ACF value key, and the value key of each companion, so ACF fields are blocked whole.
 *
 * @since 2.5.0
 * @param array<int, string>                                                                               $keys Keys.
 * @param array<string, array{field: string, label: string, group: string, group_id: int, status: string}> $acf  ACF fields by meta key.
 * @return array<int, string> Keys with their ACF partners, without duplicates.
 */
function es_optimizer_meta_with_partners( array $keys, array $acf ): array {
	$all = [];

	foreach ( $keys as $key ) {
		$all[ $key ] = $key;

		if ( ! isset( $acf[ $key ] ) ) {
			continue;
		}

		$partner = isset( $acf[ '_' . $key ] ) ? '_' . $key : substr( $key, 1 );

		$all[ $partner ] = $partner;
	}

	return array_values( $all );
}

/**
 * Hook in the block list and a running save recording; neither costs a query when unused.
 *
 * @since 2.5.0
 */
function es_optimizer_meta_init(): void {
	if ( [] !== es_optimizer_meta_get_blocked() ) {
		add_filter( 'add_post_metadata', 'es_optimizer_meta_filter_add', 20, 3 );
	}

	if ( es_optimizer_meta_recording_until() > 0 ) {
		add_filter( 'add_post_metadata', 'es_optimizer_meta_record_add', 1, 4 );
		add_filter( 'update_post_metadata', 'es_optimizer_meta_record_update', 1, 4 );
		add_action( 'shutdown', 'es_optimizer_meta_save_writes' );
	}
}

/**
 * Stop a blocked key from being added to a post of its type.
 *
 * Returning false tells WordPress that no row was added. A post that already has
 * the key is unaffected, because updating an existing key adds no row.
 *
 * @since 2.5.0
 * @param mixed  $check     Value an earlier filter returned; passed on unless the key is blocked.
 * @param int    $object_id Post ID.
 * @param string $meta_key  Meta key.
 * @return mixed False for a blocked key; otherwise the incoming value.
 */
function es_optimizer_meta_filter_add( mixed $check, int $object_id, string $meta_key ): mixed {
	if ( null !== $check ) {
		return $check;
	}

	$post_type = get_post_type( $object_id );
	$blocked   = es_optimizer_meta_get_blocked();

	return is_string( $post_type ) && in_array( $meta_key, $blocked[ $post_type ] ?? [], true ) ? false : null;
}

/**
 * Get when the save recording ends, without a query when none runs; an expired recording is deleted.
 *
 * @since 2.5.0
 * @return int Unix time the recording ends, or 0 when none runs.
 */
function es_optimizer_meta_recording_until(): int {
	return es_optimizer_meta_read_recording()['until'];
}

/**
 * Read the running save recording.
 *
 * @since 2.5.0
 * @return array{until: int, user: int} End time and user, or zeros when none runs.
 */
function es_optimizer_meta_read_recording(): array {
	$all = wp_load_alloptions();

	if ( ! isset( $all[ ES_SITE_OPTIMIZER_META_RECORDING_OPTION ] ) ) {
		return [
			'until' => 0,
			'user'  => 0,
		];
	}

	$parts = explode( '|', es_optimizer_autoload_to_string( $all[ ES_SITE_OPTIMIZER_META_RECORDING_OPTION ] ) );
	$until = es_optimizer_autoload_to_int( $parts[0] );
	$user  = es_optimizer_autoload_to_int( $parts[1] ?? 0 );

	if ( $until <= time() || $user < 1 ) {
		delete_option( ES_SITE_OPTIMIZER_META_RECORDING_OPTION );
		$until = 0;
		$user  = 0;
	}

	return [
		'until' => $until,
		'user'  => $user,
	];
}

/**
 * Start recording which meta keys the current administrator's saves write, for 15 minutes.
 *
 * The results of an earlier recording are deleted first.
 *
 * @since 2.5.0
 * @return bool Whether the recording started.
 */
function es_optimizer_meta_start_recording(): bool {
	$user = get_current_user_id();

	if ( $user < 1 ) {
		return false;
	}

	delete_option( ES_SITE_OPTIMIZER_META_WRITES_OPTION );
	delete_option( ES_SITE_OPTIMIZER_META_RECORDING_OPTION );

	return add_option( ES_SITE_OPTIMIZER_META_RECORDING_OPTION, ( time() + ES_SITE_OPTIMIZER_META_RECORDING_SECONDS ) . '|' . $user, '', true );
}

/**
 * Stop the save recording; its results are kept.
 *
 * @since 2.5.0
 * @return bool Whether no recording runs now.
 */
function es_optimizer_meta_stop_recording(): bool {
	delete_option( ES_SITE_OPTIMIZER_META_RECORDING_OPTION );

	return false === get_option( ES_SITE_OPTIMIZER_META_RECORDING_OPTION, false );
}

/**
 * Delete the results of the last save recording.
 *
 * @since 2.5.0
 * @return bool Whether no results are stored now.
 */
function es_optimizer_meta_clear_writes(): bool {
	delete_option( ES_SITE_OPTIMIZER_META_WRITES_OPTION );

	return false === get_option( ES_SITE_OPTIMIZER_META_WRITES_OPTION, false );
}

/**
 * Note that a key is being added to a post.
 *
 * @since 2.5.0
 * @param mixed  $check      Value an earlier filter returned; passed on unchanged.
 * @param int    $object_id  Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value Value being written.
 * @return mixed The incoming value.
 */
function es_optimizer_meta_record_add( mixed $check, int $object_id, string $meta_key, mixed $meta_value ): mixed {
	es_optimizer_meta_record_write( $object_id, $meta_key, $meta_value, true );

	return $check;
}

/**
 * Note that a key is being updated on a post. WordPress adds the key instead when the post does not have it.
 *
 * @since 2.5.0
 * @param mixed  $check      Value an earlier filter returned; passed on unchanged.
 * @param int    $object_id  Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value Value being written.
 * @return mixed The incoming value.
 */
function es_optimizer_meta_record_update( mixed $check, int $object_id, string $meta_key, mixed $meta_value ): mixed {
	es_optimizer_meta_record_write( $object_id, $meta_key, $meta_value, false );

	return $check;
}

/**
 * Note a meta write by the recording user, with the plugin or theme whose code made it.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Tells an add from an update; both share this record.
 * @param int    $object_id  Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value Value being written.
 * @param bool   $added      Whether the key is being added rather than updated.
 */
function es_optimizer_meta_record_write( int $object_id, string $meta_key, mixed $meta_value, bool $added ): void {
	$recording = es_optimizer_meta_read_recording();

	if ( 0 === $recording['until'] || get_current_user_id() !== $recording['user'] ) {
		return;
	}

	$post_type = get_post_type( $object_id );

	es_optimizer_meta_writes(
		[
			'post_id'   => $object_id,
			'post_type' => is_string( $post_type ) ? $post_type : '',
			'key'       => $meta_key,
			'writer'    => es_optimizer_autoload_find_reader(),
			'added'     => $added,
			'empty'     => null === $meta_value || '' === $meta_value || [] === $meta_value,
		]
	);
}

/**
 * Keep this request's meta writes: one per post and key, marked as added if any write added the key.
 *
 * @since 2.5.0
 * @param array{post_id: int, post_type: string, key: string, writer: string, added: bool, empty: bool}|null $write Write to add, or null to read the list.
 * @return array<string, array{post_id: int, post_type: string, key: string, writer: string, added: bool, empty: bool}> Writes by "post ID|key".
 */
function es_optimizer_meta_writes( ?array $write = null ): array {
	/**
	 * Meta writes made on this request.
	 *
	 * @var array<string, array{post_id: int, post_type: string, key: string, writer: string, added: bool, empty: bool}> $writes
	 */
	static $writes = [];

	if ( null === $write ) {
		return $writes;
	}

	$write_id = $write['post_id'] . '|' . $write['key'];

	$writes[ $write_id ] ??= $write;

	$writes[ $write_id ]['added'] = $writes[ $write_id ]['added'] || $write['added'];

	return $writes;
}

/**
 * Add this request's meta writes to the recording's results.
 *
 * Two requests that save at the same moment can each miss the other's writes.
 *
 * @since 2.5.0
 */
function es_optimizer_meta_save_writes(): void {
	$writes = es_optimizer_meta_writes();

	if ( [] === $writes ) {
		return;
	}

	$stored = es_optimizer_meta_get_writes();

	foreach ( $writes as $write_id => $write ) {
		if ( isset( $stored[ $write_id ] ) ) {
			$write['added'] = $write['added'] || $stored[ $write_id ]['added'];
		}

		$stored[ $write_id ] = $write;
	}

	update_option( ES_SITE_OPTIMIZER_META_WRITES_OPTION, array_slice( $stored, -ES_SITE_OPTIMIZER_META_MAX_WRITES, null, true ), false );
}

/**
 * Get the meta writes of the last save recording.
 *
 * @since 2.5.0
 * @return array<string, array{post_id: int, post_type: string, key: string, writer: string, added: bool, empty: bool}> Writes by "post ID|key".
 */
function es_optimizer_meta_get_writes(): array {
	$stored = get_option( ES_SITE_OPTIMIZER_META_WRITES_OPTION, [] );

	if ( ! is_array( $stored ) ) {
		return [];
	}

	$writes = [];

	foreach ( array_map( es_optimizer_meta_read_write( ... ), $stored ) as $write_id => $write ) {
		if ( null !== $write ) {
			$writes[ (string) $write_id ] = $write;
		}
	}

	return $writes;
}

/**
 * Read one stored write.
 *
 * @since 2.5.0
 * @param mixed $write Stored write.
 * @return array{post_id: int, post_type: string, key: string, writer: string, added: bool, empty: bool}|null The write, or null when it is not well formed.
 */
function es_optimizer_meta_read_write( mixed $write ): ?array {
	if ( ! is_array( $write ) || ! isset( $write['key'] ) || ! es_optimizer_meta_is_valid_key( $write['key'] ) ) {
		return null;
	}

	return [
		'post_id'   => es_optimizer_autoload_to_int( $write['post_id'] ?? 0 ),
		'post_type' => es_optimizer_autoload_to_string( $write['post_type'] ?? '' ),
		'key'       => $write['key'],
		'writer'    => es_optimizer_autoload_to_string( $write['writer'] ?? 'core' ),
		'added'     => true === ( $write['added'] ?? false ),
		'empty'     => true === ( $write['empty'] ?? false ),
	];
}

/**
 * Get, for one post type, which code the recorded saves saw write each key.
 *
 * @since 2.5.0
 * @param array<string, array{post_id: int, post_type: string, key: string, writer: string, added: bool, empty: bool}> $writes    Recorded writes.
 * @param string                                                                                                       $post_type Post type.
 * @return array<string, string> Writer by key: the first plugin or theme seen, else 'core'.
 */
function es_optimizer_meta_writers( array $writes, string $post_type ): array {
	$writers = [];

	foreach ( $writes as $write ) {
		if ( $write['post_type'] !== $post_type ) {
			continue;
		}

		$current = $writers[ $write['key'] ] ?? 'core';

		$writers[ $write['key'] ] = 'core' === $current ? $write['writer'] : $current;
	}

	return $writers;
}
