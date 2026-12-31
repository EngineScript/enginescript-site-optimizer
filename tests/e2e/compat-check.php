<?php
/**
 * Check both data-changing features against a real database: the autoloaded options round
 * trip, the post meta block, and the deletion of what removed plugins left behind with the import
 * of its SQL file, with hard names, checksums of every option value and meta row, and LIKE escaping. Run with `wp eval-file` on MariaDB, MySQL, or SQLite; it cleans up after
 * itself. Prints PASS or FAIL lines and exits with an error when any check fails.
 */

global $wpdb;
$fails = 0;
$check = static function ( string $label, bool $ok, $detail = null ) use ( &$fails ): void {
	if ( ! $ok ) {
		++$fails;
	}
	WP_CLI::log( ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( $ok || null === $detail ? '' : ' :: ' . wp_json_encode( $detail ) ) );
};
$flag = static fn ( string $name ) => $wpdb->get_var( $wpdb->prepare( 'SELECT autoload FROM ' . $wpdb->options . ' WHERE option_name = %s', $name ) );
$options_checksum = static fn () => hash( 'sha256', wp_json_encode( $wpdb->get_results( 'SELECT option_name, option_value FROM ' . $wpdb->options . " WHERE option_name NOT LIKE '%transient%' AND option_name NOT LIKE 'es_optimizer_%' AND option_name <> 'cron' ORDER BY option_name", ARRAY_A ) ) );
$meta_checksum = static fn () => hash( 'sha256', wp_json_encode( $wpdb->get_results( 'SELECT meta_id, post_id, meta_key, meta_value FROM ' . $wpdb->postmeta . ' ORDER BY meta_id', ARRAY_A ) ) );

// ---------- Autoload ----------
$names = [ 'es_s_on' => 'on', 'es_s_auto' => 'auto', 'es_s_auto_on' => 'auto-on', 'es_s_yes' => 'yes', 'es_s_pct%_x' => 'on', "es_s_quote'\"" => 'on', 'es_s_ü' => 'on' ];
foreach ( $names as $name => $f ) {
	delete_option( $name );
	add_option( $name, [ 'value' => $name, 'obj' => (object) [ 'a' => 1 ] ], '', true );
	$wpdb->update( $wpdb->options, [ 'autoload' => $f ], [ 'option_name' => $name ] );
}
add_option( 'es_s_pctAx', 'decoy', '', true );
wp_cache_delete( 'alloptions', 'options' );
$before = $options_checksum();

$search = es_optimizer_autoload_get_page( 1, 'es_s_pct%_' );
$check( 'autoload search escapes LIKE wildcards', [ 'es_s_pct%_x' ] === array_column( $search['rows'], 'name' ), array_column( $search['rows'], 'name' ) );

$off = es_optimizer_autoload_switch_off( array_keys( $names ) );
$check( 'autoload switch-off changes every name', array_keys( $names ) === $off['changed'], $off );
$all = wp_load_alloptions( true );
foreach ( $names as $name => $f ) {
	$check( "off: {$name} flag", 'off' === $flag( $name ), $flag( $name ) );
	$check( "off: {$name} left alloptions", ! isset( $all[ $name ] ) );
	$check( "off: {$name} value still readable", is_array( get_option( $name ) ) );
}
$check( 'autoload: decoy untouched', 'on' === $flag( 'es_s_pctAx' ), $flag( 'es_s_pctAx' ) );
$check( 'autoload: values unchanged by switch-off', $before === $options_checksum() );

$wpdb->update( $wpdb->options, [ 'autoload' => 'auto-off' ], [ 'option_name' => 'es_s_ü' ] );
$on = es_optimizer_autoload_switch_on( array_keys( $names ) );
$check( 'autoload switch-on: other code\'s change is left alone', isset( $on['skipped']['changed_elsewhere'] ) && 1 === $on['skipped']['changed_elsewhere'], $on );
foreach ( $names as $name => $f ) {
	if ( 'es_s_ü' !== $name ) {
		$check( "on: {$name} exact flag {$f}", $f === $flag( $name ), $flag( $name ) );
	}
}
$check( 'autoload: values unchanged after round trip', $before === $options_checksum() );
$check( 'autoload: log deleted when empty', null === $flag( 'es_optimizer_autoload_changes' ) );

es_optimizer_autoload_switch_off( [ 'es_s_on' ] );
$check( 'autoload restore_all restores', [] === es_optimizer_autoload_restore_all() && 'on' === $flag( 'es_s_on' ) );
foreach ( array_keys( $names ) as $name ) {
	delete_option( $name );
}
delete_option( 'es_s_pctAx' );

// A name with an HTML entity must come back from the form as it is: WordPress's esc_attr() would not encode it again.
es_optimizer_load_admin_files();
ob_start();
es_optimizer_meta_render_checkbox_cell( '&#95;es_s_entity', 1, true );
es_optimizer_autoload_render_checkbox_cell( '&#95;es_s_entity', 1 );
$check( 'names with an HTML entity are submitted unchanged', 2 === substr_count( (string) ob_get_clean(), 'value="&amp;#95;es_s_entity"' ) );

// ---------- Post meta ----------
$a = wp_insert_post( [ 'post_title' => 'A', 'post_status' => 'publish', 'post_type' => 'post' ] );
$b = wp_insert_post( [ 'post_title' => 'B', 'post_status' => 'publish', 'post_type' => 'post' ] );
$group = wp_insert_post( [ 'post_type' => 'acf-field-group', 'post_status' => 'publish', 'post_title' => 'Old theme', 'post_name' => 'group_old' ] );
$field = wp_insert_post( [ 'post_type' => 'acf-field', 'post_status' => 'publish', 'post_title' => 'Subtitle', 'post_name' => 'field_abc123', 'post_parent' => $group ] );
foreach ( [ $a, $b ] as $id ) {
	add_post_meta( $id, 'es_s_sub', 'x' );
	add_post_meta( $id, '_es_s_sub', 'field_abc123' );
	add_post_meta( $id, 'es_s_pct%_x', 'odd' );
}
add_post_meta( $a, '_es_s_decoy', 'fieldXabc' );
$auto = wp_insert_post( [ 'post_title' => 'Auto', 'post_status' => 'auto-draft', 'post_type' => 'post' ] );
add_post_meta( $auto, 'es_s_auto_only', 'z' );

$check( 'meta rescan runs', es_optimizer_meta_rescan( 'post' ) );
$scan = es_optimizer_meta_get_scan( 'post' );
$keys = array_column( $scan['keys'], null, 'key' );
$check( 'meta scan counts', 2 === ( $keys['es_s_sub']['posts'] ?? 0 ), $keys['es_s_sub'] ?? null );
$check( 'meta scan leaves out auto-drafts', ! isset( $keys['es_s_auto_only'] ) );
$check( 'meta scan wildcard key exact', 2 === ( $keys['es_s_pct%_x']['posts'] ?? 0 ) );
$check( 'meta ACF lookup finds the group (LIKE escaping on SQLite)', 'Old theme' === ( $scan['acf']['es_s_sub']['group'] ?? '' ), $scan['acf'] );
$check( 'meta ACF lookup ignores a value that only looks like a field key', ! isset( $scan['acf']['es_s_decoy'] ), array_keys( $scan['acf'] ) );

$meta_before = $meta_checksum();
$block = es_optimizer_meta_block( 'post', [ 'es_s_sub', '_es_s_sub', 'es_s_pct%_x' ] );
$check( 'meta block', 3 === count( $block['changed'] ), $block );
$check( 'meta block list autoloaded', 'on' === $flag( 'es_optimizer_meta_blocked' ) || 'yes' === $flag( 'es_optimizer_meta_blocked' ), $flag( 'es_optimizer_meta_blocked' ) );
$check( 'meta block changes no existing row', $meta_before === $meta_checksum() );
wp_cache_delete( 'alloptions', 'options' );
es_optimizer_meta_init();
$c = wp_insert_post( [ 'post_title' => 'C', 'post_status' => 'publish', 'post_type' => 'post', 'meta_input' => [ 'es_s_sub' => 'new', '_es_s_sub' => 'field_abc123', 'es_s_pct%_x' => 'n', 'es_s_free' => 'y' ] ] );
$rows = static fn ( int $id, string $key ) => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->postmeta . ' WHERE post_id = %d AND meta_key = %s', $id, $key ) );
$check( 'meta blocked keys not added on SQLite', 0 === $rows( $c, 'es_s_sub' ) + $rows( $c, '_es_s_sub' ) + $rows( $c, 'es_s_pct%_x' ) );
$check( 'meta other key added', 1 === $rows( $c, 'es_s_free' ) );
$check( 'meta existing update still works', true === update_post_meta( $a, 'es_s_sub', 'changed' ) && 'changed' === get_post_meta( $a, 'es_s_sub', true ) );
$unblock = es_optimizer_meta_unblock( 'post', null );
$check( 'meta unblock deletes the list', 3 === count( $unblock['changed'] ) && null === $flag( 'es_optimizer_meta_blocked' ) );

foreach ( [ $a, $b, $c, $auto, $group, $field ] as $id ) {
	wp_delete_post( $id, true );
}
remove_filter( 'add_post_metadata', 'es_optimizer_meta_filter_add', 20 );
delete_transient( 'es_optimizer_meta_scan' );

// ---------- Left behind: export, deletion, and import ----------
wp_set_current_user( (int) ( get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] )[0] ?? 0 ) );
$run    = static function ( Generator $parts ): array {
	$sql = '';
	foreach ( $parts as $part ) {
		$sql .= $part;
	}

	return [ $sql, $parts->getReturn() ];
};
$import = static function ( string $sql ) use ( $wpdb ): string {
	$error = '';
	if ( $wpdb->dbh instanceof mysqli ) {
		// The whole file at once, as from a database client.
		$more = $wpdb->dbh->multi_query( $sql );
		while ( $more && $wpdb->dbh->more_results() ) {
			$more = $wpdb->dbh->next_result();
		}
		$error = $wpdb->dbh->error;
	} else {
		// SQLite takes one statement at a time.
		foreach ( preg_split( "/;\n(?=\n?INSERT |SET |\n--)/", $sql ) as $statement ) {
			if ( 1 === preg_match( '/^(INSERT|SET)/m', $statement ) && false === $wpdb->query( $statement ) ) {
				$error = $wpdb->last_error;
			}
		}
	}
	wp_cache_flush();

	return $error;
};
$search = static function ( array $names ): bool {
	$done = false;
	for ( $i = 0; $i < 10 && ! $done; $i++ ) {
		$done = es_optimizer_autoload_search_and_keep( $names, es_optimizer_autoload_get_sources() );
	}

	return $done;
};
$hard   = "It's \"100%\" %s \\ \\n \u{1F600};\n-- no comment\r\n\t<b>&amp;";

$left  = [ "es_l_quote'\"" => $hard, 'es_l_pct%_x' => [ 'a' => $hard, 'o' => (object) [ 'b' => 1.5 ] ], 'es_l_ü' => '', 'es_l_big' => str_repeat( "a%b'c\\", 250000 ) ];
$names = array_keys( $left );
foreach ( $left as $name => $value ) {
	delete_option( $name );
	add_option( $name, $value, '', true );
}
add_option( 'es_l_pctAx', 'decoy', '', true );
$rows   = static fn (): array => $wpdb->get_results( 'SELECT option_name, option_value, autoload FROM ' . $wpdb->options . " WHERE option_name LIKE 'es\\_l\\_%' ORDER BY option_name", ARRAY_A );
$before = $rows();
$check( 'left behind: the test options are stored', 5 === count( $before ), count( $before ) );
$check( 'left behind: the code search ends', $search( $names ) );
$found = array_column( es_optimizer_autoload_get_leftovers( es_optimizer_autoload_get_sources() ), 'name' );
$check( 'left behind: options in no installed code are found, largest first', 'es_l_big' === $found[0] && [] === array_diff( $names, $found ) && ! in_array( 'es_l_pctAx', $found, true ), $found );
[ $sql, $digests ] = $run( es_optimizer_autoload_export_sql( $wpdb, $names ) );
es_optimizer_leftovers_save_record( ES_SITE_OPTIMIZER_AUTOLOAD_EXPORT_TRANSIENT, 'options', $digests );
$deleted = es_optimizer_autoload_delete_leftovers( $names );
$check( 'left behind: options are deleted, a similar name is not', $names === $deleted['changed'] && [ 'es_l_pctAx' ] === array_column( $rows(), 'option_name' ), $deleted['skipped'] );
$check( 'left behind: the undo puts back every value and flag', 4 === es_optimizer_autoload_undelete( $deleted['rows'], $deleted['log'] ) && $before === $rows() );
es_optimizer_autoload_delete_leftovers( $names );
$error = $import( $sql );
$check( 'left behind: the SQL file puts back every value and flag', '' === $error && $before === $rows(), $error );
foreach ( $left as $name => $value ) {
	$check( "left behind: {$name} reads as before", get_option( $name ) == $value );
}
foreach ( [ ...$names, 'es_l_pctAx' ] as $name ) {
	delete_option( $name );
}

$post = wp_insert_post( [ 'post_title' => 'L', 'post_status' => 'publish', 'post_type' => 'post' ] );
$page = wp_insert_post( [ 'post_title' => 'L', 'post_status' => 'publish', 'post_type' => 'page' ] );
$keys = [ 'es_l_key', "es_l_k%_'\"y", 'es_l_many' ];
add_post_meta( $post, 'es_l_key', wp_slash( $hard ) );
add_post_meta( $post, 'es_l_key', wp_slash( [ 'a' => $hard ] ) );
add_post_meta( $post, 'es_l_key', '' );
$wpdb->insert( $wpdb->postmeta, [ 'post_id' => $post, 'meta_key' => 'es_l_key', 'meta_value' => null ] );
// Together more than one read holds.
foreach ( [ 'x', 'y', 'z' ] as $letter ) {
	add_post_meta( $post, "es_l_k%_'\"y", str_repeat( $letter, 700000 ) );
}
// More rows than one query reads.
foreach ( array_chunk( range( 1, 2300 ), 500 ) as $chunk ) {
	$wpdb->query( 'INSERT INTO ' . $wpdb->postmeta . ' (post_id, meta_key, meta_value) VALUES ' . implode( ',', array_map( static fn ( int $n ): string => "({$post}, 'es_l_many', 'v{$n}')", $chunk ) ) );
}
// These stay: the key in other letters, and the same key on another post type.
foreach ( [ 'ES_L_Key', 'es_l_kéy', 'es_l_key ' ] as $other ) {
	$wpdb->insert( $wpdb->postmeta, [ 'post_id' => $post, 'meta_key' => $other, 'meta_value' => 'other key' ] );
}
add_post_meta( $page, 'es_l_key', 'other type' );
$rows   = static function () use ( $wpdb, $post, $page ): array {
	$lines = array_map( 'wp_json_encode', $wpdb->get_results( 'SELECT post_id, meta_key, meta_value FROM ' . $wpdb->postmeta . " WHERE post_id IN ({$post}, {$page}) AND meta_key NOT IN ('_edit_lock', '_edit_last', '_pingme', '_encloseme')", ARRAY_A ) );
	sort( $lines );

	return $lines;
};
$before = $rows();
$check( 'left behind: the test values are stored', 2311 === count( $before ), count( $before ) );
$check( 'left behind: the code search ends for the keys', $search( $keys ) );
$check( 'left behind: the keys are found', $keys === es_optimizer_meta_find_leftovers( $keys, 'post', es_optimizer_meta_context( 'post' ) ) );
$details = es_optimizer_meta_get_key_details( $wpdb, 'post', "es_l_k%_'\"y" );
$check( 'left behind: the confirmation counts the values and shows the newest', 3 === $details['values'] && 2100000 === $details['bytes'] && str_repeat( 'z', 100 ) . " (post {$post})" === $details['newest'], $details );
$check( 'left behind: a name that is stored nowhere else', '' === es_optimizer_meta_find_mention( $wpdb, 'es_l_key' ), es_optimizer_meta_find_mention( $wpdb, 'es_l_key' ) );
update_option( 'es_l_builder', [ 'field' => 'es_l_key', 'other' => 'es_l_manyX' ], false );
$check( 'left behind: a name that an option stores', 'The option es_l_builder' === es_optimizer_meta_find_mention( $wpdb, 'es_l_key' ), es_optimizer_meta_find_mention( $wpdb, 'es_l_key' ) );
$check( 'left behind: part of a longer name is not the name', '' === es_optimizer_meta_find_mention( $wpdb, 'es_l_many' ), es_optimizer_meta_find_mention( $wpdb, 'es_l_many' ) );
delete_option( 'es_l_builder' );
wp_update_post( [ 'ID' => $page, 'post_content' => wp_slash( '<!-- wp:es/field {"key":"es_l_many"} /-->' ) ] );
$check( 'left behind: a name in the content of a post', "The content of post {$page}" === es_optimizer_meta_find_mention( $wpdb, 'es_l_many' ), es_optimizer_meta_find_mention( $wpdb, 'es_l_many' ) );
$before = $rows();

[ $sql, $digests ] = $run( es_optimizer_meta_export_sql( $wpdb, 'post', $keys ) );
$check( 'left behind: the file has every value', str_ends_with( $sql, "\n-- Complete: 2307 values.\n" ), substr( $sql, -60 ) );
es_optimizer_leftovers_save_record( ES_SITE_OPTIMIZER_META_EXPORT_TRANSIENT, 'post', $digests );
$check( 'left behind: the values are in the object cache', 4 === count( get_post_meta( $post, 'es_l_key' ) ) );
// One value changes in each of the ways it can: none of the keys is deleted.
$first = (int) $wpdb->get_var( "SELECT MIN(meta_id) FROM {$wpdb->postmeta} WHERE meta_key = 'es_l_many'" );
$wpdb->update( $wpdb->postmeta, [ 'meta_value' => 'newer' ], [ 'meta_id' => $first ] );
$newer   = $rows();
$refused = es_optimizer_meta_delete_leftovers( 'post', $keys );
$check( 'left behind: a value that changed since holds back every key', [] === $refused['changed'] && [ 'changed_since' => 1, 'held_back' => 2 ] === $refused['skipped'] && $newer === $rows(), $refused );
$check( 'left behind: the file does not put the old value beside the newer one', '' === $import( $sql ) && $newer === $rows() );
$wpdb->update( $wpdb->postmeta, [ 'meta_value' => 'v1' ], [ 'meta_id' => $first ] );
$check( 'left behind: the values are the downloaded ones again', $before === $rows() );
$check( 'left behind: none is deleted when the time is over', [ 'out_of_time' => 3 ] === es_optimizer_meta_delete_leftovers( 'post', $keys, 0.0 )['skipped'] && $before === $rows() );
$deleted = es_optimizer_meta_delete_leftovers( 'post', $keys );
$check( 'left behind: every value of the keys is deleted', $keys === $deleted['changed'] && 2307 === $deleted['values'] && [] === $deleted['skipped'], $deleted );
$check( 'left behind: the object cache has none of them', [] === get_post_meta( $post, 'es_l_key' ) );
$check( 'left behind: other keys and other post types are not touched', 4 === count( $rows() ) && [] === array_diff( $rows(), $before ), $rows() );
$error = $import( $sql );
$check( 'left behind: the SQL file puts back every meta value', '' === $error && $before === $rows(), $error );
$check( 'left behind: a second import of the file adds nothing', '' === $import( $sql ) && $before === $rows() );
$check( 'left behind: a restored value reads as before', get_post_meta( $post, 'es_l_key', true ) === $hard && [ 'a' => $hard ] === get_post_meta( $post, 'es_l_key' )[1] );
foreach ( [ $post, $page ] as $id ) {
	wp_delete_post( $id, true );
}
foreach ( [ ES_SITE_OPTIMIZER_AUTOLOAD_EXPORT_TRANSIENT, ES_SITE_OPTIMIZER_META_EXPORT_TRANSIENT, 'es_optimizer_autoload_code' ] as $transient ) {
	delete_transient( $transient );
}
wp_set_current_user( 0 );

// ---------- Used coupons (only with WooCommerce) ----------
if ( ! es_optimizer_coupons_available() ) {
	WP_CLI::log( 'SKIP used coupons: WooCommerce is not active' );
} else {
	$admin = (int) ( get_users(
		[
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ID',
		]
	)[0] ?? 0 );
	wp_set_current_user( $admin );
	$made   = [];
	$coupon = static function ( string $code, int $limit, int $count, string $status = 'publish', array $used_by = [], int $expires = 0 ) use ( &$made ): int {
		$c = new WC_Coupon();
		$c->set_code( $code );
		$c->set_usage_limit( $limit );
		$c->set_usage_count( $count );
		$c->set_status( $status );
		$c->set_used_by( $used_by );
		if ( $expires > 0 ) {
			$c->set_date_expires( $expires );
		}
		$id     = $c->save();
		$made[] = $id;

		return $id;
	};
	$filter = static fn ( array $over = [] ): array => $over + es_optimizer_coupons_no_filter();
	$ids    = static fn ( ?array $rows ): array => null === $rows ? [ 'failed' ] : array_column( $rows, 'id' );
	$status = static function ( int $id ): string|false {
		clean_post_cache( $id );

		return get_post_status( $id );
	};

	$unused    = $coupon( 'es-s-unused', 1, 0 );
	$one_used  = $coupon( 'es-s-one-used', 1, 1, 'publish', [ 'a@example.com' ] );
	$part      = $coupon( 'es-s-part', 5, 2 );
	$full      = $coupon( 'es-s-full', 3, 3, 'publish', [ 'a@example.com', 'b@example.com', 'a@example.com' ] );
	$over      = $coupon( 'es-s-over', 2, 3 );
	$unlimited = $coupon( 'es-s-unlimited', 0, 9 );
	$trashed   = $coupon( 'es-s-trashed', 1, 1 );
	wp_trash_post( $trashed );
	$raised = $coupon( 'es-s-raised', 1, 1 );
	update_post_meta( $raised, 'usage_limit', 2 );
	$draft = $coupon( 'es-s-draft', 1, 1, 'draft' );
	$wild  = $coupon( 'es-s-50%_wild', 1, 1 );
	$decoy = $coupon( 'es-s-50xxwild', 1, 1 );
	$used  = [ $decoy, $wild, $draft, $over, $full, $one_used ];
	$mine  = static fn ( array $found ): array => array_values( array_intersect( $found, $made ) );

	$check( 'coupons: exactly the used-up coupons outside the Trash, newest first', $used === $mine( $ids( es_optimizer_coupons_find( $filter(), 500 ) ) ), $mine( $ids( es_optimizer_coupons_find( $filter(), 500 ) ) ) );
	$check( 'coupons: a coupon used by several customers is listed once', 1 === count( array_keys( $ids( es_optimizer_coupons_find( $filter(), 500 ) ), $full, true ) ) );
	$check( 'coupons: one-time filter', [ $decoy, $wild, $draft, $one_used ] === $mine( $ids( es_optimizer_coupons_find( $filter( [ 'one_time' => true ] ), 500 ) ) ) );
	$check( 'coupons: search escapes LIKE wildcards', [ $wild ] === $ids( es_optimizer_coupons_find( $filter( [ 'search' => '50%_' ] ), 500 ) ) );
	$check( 'coupons: only among the given IDs', [ $one_used ] === es_optimizer_coupons_find_ids( $filter(), [ $one_used ] ) );
	$check( 'coupons: the batches find the same coupons as the list', $ids( es_optimizer_coupons_find( $filter(), 500 ) ) === es_optimizer_coupons_find_ids( $filter() ) );
	$check( 'coupons: count matches the list', count( $ids( es_optimizer_coupons_find( $filter(), 500 ) ) ) === es_optimizer_coupons_count( $filter() ) );

	// Expired coupons are listed too, and the filters narrow by expiry, by the newest order, by code, and by creator.
	$orders     = [];
	$dated      = static function ( string $code, int $time ) use ( &$orders ): void {
		$o = wc_create_order();
		$l = new WC_Order_Item_Coupon();
		$l->set_code( $code );
		$l->set_discount( 1 );
		$o->add_item( $l );
		$o->set_date_created( $time );
		$o->save();
		$orders[] = $o;
	};
	$exp_old    = $coupon( 'es-t-exp-old', 0, 0, 'publish', [], strtotime( '-2 years' ) );
	$exp_recent = $coupon( 'es-t-exp-recent', 5, 1, 'publish', [], strtotime( '-1 month' ) );
	$future     = $coupon( 'es-t-future', 5, 1, 'publish', [], strtotime( '+1 month' ) );
	$old_order  = $coupon( 'es-t-old-order', 1, 1 );
	$new_order  = $coupon( 'es-t-new-order', 1, 1 );
	$undated    = $coupon( 'es-t-undated', 1, 1 );
	$dated( 'es-t-old-order', strtotime( '-2 years' ) );
	$dated( 'es-t-old-order', strtotime( '-1 year' ) );
	$dated( 'es-t-new-order', strtotime( '-2 years' ) );
	$dated( 'es-t-new-order', strtotime( '-1 week' ) );
	$generator = wp_insert_user(
		[
			'user_login' => 'es-t-generator',
			'user_pass'  => wp_generate_password(),
			'role'       => 'shop_manager',
		]
	);
	wp_update_post(
		[
			'ID'          => $undated,
			'post_author' => $generator,
		]
	);
	$t = static fn ( array $over = [] ): array => $ids( es_optimizer_coupons_find( $filter( $over + [ 'search' => 'es-t-' ] ), 500 ) );
	WP_CLI::log( 'INFO orders are stored in ' . ( Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'the HPOS order tables' : 'the posts table' ) );

	$check( 'coupons: expired coupons are listed, a future expiry is not', [ $undated, $new_order, $old_order, $exp_recent, $exp_old ] === $t(), $t() );
	$check( 'coupons: expired at any time', [ $exp_recent, $exp_old ] === $t( [ 'expired' => 0 ] ), $t( [ 'expired' => 0 ] ) );
	$check( 'coupons: expired more than 12 months ago', [ $exp_old ] === $t( [ 'expired' => 12 ] ), $t( [ 'expired' => 12 ] ) );
	$check( 'coupons: never used', [ $exp_old ] === $t( [ 'never_used' => true ] ), $t( [ 'never_used' => true ] ) );
	$check( 'coupons: last order over 6 months ago counts the newest order and leaves out undated use', [ $old_order ] === $t( [ 'last_used' => 6 ] ), $t( [ 'last_used' => 6 ] ) );
	$check( 'coupons: the batches apply the last order filter too', [ $old_order ] === es_optimizer_coupons_find_ids( $filter( [ 'last_used' => 6, 'search' => 'es-t-' ] ) ) );
	$check( 'coupons: last order over 24 months ago finds none', [] === $t( [ 'last_used' => 24 ] ), $t( [ 'last_used' => 24 ] ) );
	$check( 'coupons: code prefix', [ $exp_recent, $exp_old ] === $t( [ 'prefix' => 'es-t-exp' ] ) && [] === $ids( es_optimizer_coupons_find( $filter( [ 'prefix' => 't-exp' ] ), 500 ) ) );
	$check( 'coupons: created by', [ $undated ] === $ids( es_optimizer_coupons_find( $filter( [ 'author' => $generator ] ), 500 ) ) && 'es-t-generator' === ( es_optimizer_coupons_authors()[ $generator ] ?? '' ) );
	$check( 'coupons: count with month filters matches the list', 1 === es_optimizer_coupons_count( $filter( [ 'last_used' => 6, 'search' => 'es-t-' ] ) ) );
	$rows = array_column( es_optimizer_coupons_find( $filter( [ 'search' => 'es-t-' ] ), 500 ) ?? [], null, 'id' );
	$last = strtotime( ( $rows[ $new_order ]['last_used'] ?? '' ) . ' UTC' );
	$check( 'coupons: the last order date is the newest order, in GMT', false !== $last && abs( $last - strtotime( '-1 week' ) ) < 120, $rows[ $new_order ] ?? null );
	$check( 'coupons: undated and never-used coupons have no last order', '' === ( $rows[ $undated ]['last_used'] ?? 'x' ) && '' === ( $rows[ $exp_old ]['last_used'] ?? 'x' ) );
	$check( 'coupons: the re-check accepts an expired coupon and refuses a future expiry', '' === es_optimizer_coupons_check( $exp_old, $admin ) && 'usable' === es_optimizer_coupons_check( $future, $admin ) );
	foreach ( $orders as $o ) {
		$o->delete( true );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $generator );

	// An order that used a coupon keeps its code and discount after the coupon is deleted.
	$order = wc_create_order();
	$line  = new WC_Order_Item_Coupon();
	$line->set_code( 'es-s-full' );
	$line->set_discount( 4.5 );
	$order->add_item( $line );
	$order->save();
	$posts_before = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->posts . ' WHERE post_type = %s AND ID NOT IN (' . implode( ',', array_map( 'intval', $made ) ) . ')', 'shop_coupon' ) );

	$result = es_optimizer_coupons_remove( [ (string) $one_used, (string) $unused, (string) $trashed, (string) $raised ], false, $admin );
	$check( 'coupons: trash moves only the used-up coupon', [ $one_used ] === $result['changed'] && 'trash' === $status( $one_used ), $result );
	$check(
		'coupons: trash skips the unused, trashed, and raised coupons',
		[
			'usable'  => 2,
			'trashed' => 1,
		] == $result['skipped'] && 'publish' === $status( $unused ) && 'publish' === $status( $raised ),
		$result
	);
	$check( 'coupons: a trashed coupon keeps its meta', '1' === (string) get_post_meta( $one_used, 'usage_count', true ) );

	$result = es_optimizer_coupons_remove( [ $full ], true, $admin );
	$check( 'coupons: delete removes the coupon and its meta', [ $full ] === $result['changed'] && false === $status( $full ) && 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->postmeta . ' WHERE post_id = %d', $full ) ), $result );
	$reloaded = wc_get_order( $order->get_id() );
	$codes    = $reloaded ? array_map( static fn ( $item ) => $item->get_code() . ':' . $item->get_discount(), array_values( $reloaded->get_items( 'coupon' ) ) ) : [];
	$check( 'coupons: the order keeps the deleted coupon\'s code and discount', [ 'es-s-full:4.5' ] === $codes, $codes );
	$check( 'coupons: no other coupon was touched', $posts_before === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->posts . ' WHERE post_type = %s AND ID NOT IN (' . implode( ',', array_map( 'intval', $made ) ) . ')', 'shop_coupon' ) ) );

	$check(
		'coupons: a user who may not delete coupons removes nothing',
		[ 'no_permission' => 1 ] === es_optimizer_coupons_remove( [ $over ], false, 0 )['skipped'] && 'publish' === $status( $over )
	);

	// Delete all: the job takes the coupons that match at its start, and nothing used up later.
	$start = es_optimizer_coupons_start_job( 'trash', $filter( [ 'search' => 'es-s-' ] ), $admin );
	$late  = $coupon( 'es-s-late', 1, 1 );
	// An older coupon is used up after the start as well.
	update_post_meta( $unused, 'usage_count', 1 );
	$check( 'coupons job: starts', 'job_started' === $start, $start );
	$check( 'coupons job: the list is not autoloaded', in_array( $flag( ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION ), [ 'off', 'no' ], true ), $flag( ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION ) );
	$check( 'coupons job: not autoloaded', in_array( $flag( ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ), [ 'off', 'no' ], true ), $flag( ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION ) );
	$check( 'coupons job: scheduled through Action Scheduler', false !== as_next_scheduled_action( ES_SITE_OPTIMIZER_COUPONS_HOOK ) );
	$job = null;
	for ( $i = 0; $i < 5 && 'running' === ( es_optimizer_coupons_get_job()['state'] ?? '' ); $i++ ) {
		$job = es_optimizer_coupons_process_batch();
	}
	$check( 'coupons job: finished', 'finished' === ( $job['state'] ?? '' ), $job );
	$check( 'coupons job: trashed every match', 4 === ( $job['done'] ?? 0 ) && 'trash' === $status( $over ) && 'trash' === $status( $draft ) && 'trash' === $status( $wild ) && 'trash' === $status( $decoy ), $job );
	$check( 'coupons job: coupons used up after the start are left alone, newer or older', 'publish' === $status( $late ) && 'publish' === $status( $unused ) );
	$check( 'coupons job: the list is deleted at the end', null === $flag( ES_SITE_OPTIMIZER_COUPONS_IDS_OPTION ) );
	$check( 'coupons job: coupons that are not used up are left alone', 'publish' === $status( $unused ) && 'publish' === $status( $part ) && 'publish' === $status( $unlimited ) && 'publish' === $status( $raised ) );
	$check( 'coupons job: lock released', null === $flag( ES_SITE_OPTIMIZER_COUPONS_LOCK_OPTION ) );

	es_optimizer_coupons_unschedule();
	$check( 'coupons job: unscheduled', false === as_next_scheduled_action( ES_SITE_OPTIMIZER_COUPONS_HOOK ) );
	delete_option( ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION );

	// The batches follow one another through the real Action Scheduler, which marks each as running while it runs.
	$many = [];
	for ( $i = 0; $i < 250; $i++ ) {
		$many[] = $coupon( 'es-q-' . $i, 1, 1 );
	}
	$pending = static fn (): array => as_get_scheduled_actions(
		[
			'hook'   => ES_SITE_OPTIMIZER_COUPONS_HOOK,
			'status' => 'pending',
		],
		'ids'
	);
	$check( 'coupons queue: Action Scheduler has finished its migration (wp option update action_scheduler_migration_status complete)', 'ActionScheduler_DBStore' === get_class( ActionScheduler::store() ), get_class( ActionScheduler::store() ) );
	$check( 'coupons queue: starts', 'job_started' === es_optimizer_coupons_start_job( 'delete', $filter( [ 'search' => 'es-q-' ] ), $admin ) );
	$runs = [];
	while ( count( $runs ) < 10 && [] !== $pending() ) {
		$runs[] = count( $pending() );
		ActionScheduler::runner()->process_action( (int) current( $pending() ) );
	}
	$job = es_optimizer_coupons_get_job();
	$check( 'coupons queue: three batches, one pending at a time', [ 1, 1, 1 ] === $runs, $runs );
	$check( 'coupons queue: every coupon is removed without a click', 'finished' === ( $job['state'] ?? '' ) && 250 === ( $job['done'] ?? 0 ) && [] === array_filter( array_map( $status, $many ) ), $job );
	delete_option( ES_SITE_OPTIMIZER_COUPONS_JOB_OPTION );
	foreach ( $made as $id ) {
		wp_delete_post( $id, true );
	}
	$order->delete( true );
	wp_set_current_user( 0 );
}

// ---------- Users (single sites only) ----------
if ( ! es_optimizer_users_available() ) {
	WP_CLI::log( 'SKIP users: the Users tab is for single sites' );
} else {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$admin = (int) ( get_users(
		[
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ID',
		]
	)[0] ?? 0 );
	wp_set_current_user( $admin );
	$people  = [];
	$cleanup = [];
	// Each test user registers in its own minute, so the ten of them are not a sign-up burst. All of them
	// register in the last hour that is over, so the domain burst does not depend on when the checks run.
	$registered = intdiv( time(), HOUR_IN_SECONDS ) * HOUR_IN_SECONDS - 10 * MINUTE_IN_SECONDS;
	$person     = static function ( string $login, string $email, string $role = 'subscriber', array $extra = [] ) use ( &$people, $registered ): int {
		$id = wp_insert_user(
			[
				'user_login'      => $login,
				'user_email'      => $email,
				'user_pass'       => 'es-test-pass-' . $login,
				'role'            => $role,
				'user_registered' => gmdate( 'Y-m-d H:i:s', $registered - 120 * count( $people ) ),
			] + $extra
		);

		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $login . ': ' . $id->get_error_message() );
		}

		$people[] = $id;

		return $id;
	};

	$bot_disposable = $person( 'es-u-bot1', 'es-u-bot1@mailinator.com' );
	$bot_link       = $person( 'es-u-bot2', 'es-u-bot2@cheap.xyz', 'customer', [ 'user_url' => 'https://spam.example' ] );
	$editor         = $person( 'es-u-editor', 'es-u-editor@mailinator.com', 'editor' );
	$author         = $person( 'es-u-author', 'es-u-author@mailinator.com' );
	$commenter      = $person( 'es-u-commenter', 'es-u-commenter@mailinator.com' );
	$buyer          = $person( 'es-u-buyer', 'es-u-buyer@mailinator.com', 'customer' );
	$student        = $person( 'es-u-student', 'es-u-student@mailinator.com' );
	$learner        = $person( 'es-u-learner', 'es-u-learner@mailinator.com' );
	$real           = $person( 'es-u-real', 'es-u-real@mailinator.com' );
	$normal         = $person( 'es-u-normal', 'es-u-normal@gmail.com' );
	update_user_meta( $real, ES_SITE_OPTIMIZER_USERS_REAL_META, '1' );

	$cleanup[] = wp_insert_post(
		[
			'post_title'  => 'es-u post',
			'post_status' => 'draft',
			'post_author' => $author,
		]
	);
	$commented = wp_insert_post(
		[
			'post_title'  => 'es-u commented',
			'post_status' => 'publish',
			'post_author' => $admin,
		]
	);
	$cleanup[] = $commented;
	wp_insert_comment(
		[
			'comment_post_ID' => $commented,
			'user_id'         => $commenter,
			'comment_content' => 'es-u comment',
		]
	);
	$orders = [];
	if ( function_exists( 'wc_create_order' ) ) {
		$orders[] = wc_create_order( [ 'customer_id' => $buyer ] );
	}
	$sensei = class_exists( 'Sensei_Course_Enrolment' );
	if ( $sensei ) {
		$course    = wp_insert_post(
			[
				'post_title'  => 'es-u course',
				'post_type'   => 'course',
				'post_status' => 'publish',
			]
		);
		$cleanup[] = $course;
		Sensei_Course_Enrolment::get_course_instance( $course )->enrol( $student );
		Sensei_Utils::user_start_course( $learner, $course );
	}
	WP_CLI::log( 'INFO Sensei LMS is ' . ( $sensei ? 'active' : 'not active: its checks are skipped' ) );

	$check( 'users: the scan runs', es_optimizer_users_scan() );
	$flagged = array_keys( es_optimizer_users_get_scan()['users'] ?? [] );
	$mine    = array_values( array_intersect( $flagged, $people ) );
	sort( $mine );
	// Without WooCommerce nothing tells the customer with an order from the bots, and without Sensei LMS its student and learner.
	$bots = [ $bot_disposable, $bot_link, ...( [] === $orders ? [ $buyer ] : [] ), ...( $sensei ? [] : [ $student, $learner ] ) ];
	$check( 'users: exactly the bots are flagged', $bots === $mine, $mine );
	$check( 'users: an editor is never listed', ! in_array( $editor, $flagged, true ) );
	$check( 'users: an author, a commenter, and a customer with an order are never listed', [] === array_intersect( [ $author, $commenter, ...( [] === $orders ? [] : [ $buyer ] ) ], $flagged ) );
	$check( 'users: a user marked as real and a normal Gmail user are not listed', [] === array_intersect( [ $real, $normal ], $flagged ) );
	if ( $sensei ) {
		$check( 'users: a Sensei student (enrolled) and learner (course progress) are never listed', [] === array_intersect( [ $student, $learner ], $flagged ) );
	}
	$scan = es_optimizer_users_get_scan();
	// Nine of the test accounts use mailinator.com and register within the hour: a domain burst.
	$check( 'users: the disposable bot\'s signals, with the domain burst', [ 'disposable', 'uncommon_provider', 'domain_burst' ] === ( $scan['users'][ $bot_disposable ]['signals'] ?? [] ), $scan['users'][ $bot_disposable ] ?? null );
	$check( 'users: the other bot\'s signals', [ 'abused_tld', 'uncommon_provider', 'profile_link' ] === ( $scan['users'][ $bot_link ]['signals'] ?? [] ), $scan['users'][ $bot_link ] ?? null );
	$check( 'users: sign-ups spread over the hour are no burst of one minute', [] === es_optimizer_users_bursts()['burst_minutes'], es_optimizer_users_bursts() );
	$wpdb->query( 'UPDATE ' . $wpdb->users . " SET user_registered = '2026-05-01 10:04:30' WHERE ID IN (" . implode( ',', $people ) . ')' );
	$check( 'users: ten sign-ups in one minute, and nine from one domain in one hour, are bursts', [ 'burst_minutes' => [ '2026-05-01 10:04' => true ], 'burst_domains' => [ 'mailinator.com|2026-05-01 10' => true ] ] === es_optimizer_users_bursts(), es_optimizer_users_bursts() );
	$check( 'users: the scan is not autoloaded', in_array( $flag( ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ), [ 'off', 'no' ], true ) );

	// Blocking signs the user out and keeps it out; unblocking lets it back in.
	$sessions = WP_Session_Tokens::get_instance( $bot_disposable );
	$sessions->create( time() + 3600 );
	$check( 'users: block', [ $bot_disposable ] === es_optimizer_users_apply( 'block', [ $bot_disposable ] )['changed'] );
	$check( 'users: blocking ends the user\'s sessions', [] === WP_Session_Tokens::get_instance( $bot_disposable )->get_all() );
	$check( 'users: a blocked user cannot log in', is_wp_error( wp_authenticate( 'es-u-bot1', 'es-test-pass-es-u-bot1' ) ) );
	$check( 'users: a blocked user is refused when a plugin finds it by its ID, as a number or as text', false === apply_filters( 'determine_current_user', $bot_disposable ) && false === apply_filters( 'determine_current_user', (string) $bot_disposable ) );
	$check( 'users: a blocked user cannot reset its password', false === apply_filters( 'allow_password_reset', true, $bot_disposable ) );
	$check( 'users: a blocked user cannot use application passwords', false === wp_is_application_passwords_available_for_user( get_userdata( $bot_disposable ) ) );
	$check( 'users: unblock', [ $bot_disposable ] === es_optimizer_users_apply( 'unblock', [ $bot_disposable ] )['changed'] && get_userdata( $bot_disposable )->ID === wp_authenticate( 'es-u-bot1', 'es-test-pass-es-u-bot1' )->ID );

	// The re-check refuses accounts that changed since the scan, and deletion needs a block first.
	$check( 'users: a user with content is refused', [ 'content' => 1 ] === es_optimizer_users_apply( 'block', [ $author ] )['skipped'] );
	$check( 'users: an editor is refused', [ 'role' => 1 ] === es_optimizer_users_apply( 'block', [ $editor ] )['skipped'] );
	$check( 'users: your own account is refused', [ 'current_user' => 1 ] === es_optimizer_users_apply( 'block', [ $admin ] )['skipped'] );
	$check( 'users: an unblocked user is not deleted', [ 'not_blocked' => 1 ] === es_optimizer_users_apply( 'delete', [ $bot_link ] )['skipped'] && false !== get_userdata( $bot_link ) );
	es_optimizer_users_apply( 'block', [ $bot_link ] );
	$check( 'users: a blocked user is deleted', [ $bot_link ] === es_optimizer_users_apply( 'delete', [ $bot_link ] )['changed'] && false === get_userdata( $bot_link ) );
	$check( 'users: the deleted user leaves the scan', ! isset( es_optimizer_users_get_scan()['users'][ $bot_link ] ) );
	$check( 'users: the deleted user\'s marks are gone', 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->usermeta . ' WHERE user_id = %d', $bot_link ) ) );

	foreach ( $orders as $o ) {
		$o->delete( true );
	}
	foreach ( $cleanup as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $people as $id ) {
		if ( false !== get_userdata( $id ) ) {
			wp_delete_user( $id );
		}
	}
	foreach ( [ ES_SITE_OPTIMIZER_USERS_SCAN_OPTION, ES_SITE_OPTIMIZER_USERS_MAIL_OPTION, ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ] as $option ) {
		delete_option( $option );
	}
	wp_set_current_user( 0 );
}

if ( 0 !== $fails ) {
	WP_CLI::error( "{$fails} checks failed." );
}

WP_CLI::success( 'All checks passed.' );
