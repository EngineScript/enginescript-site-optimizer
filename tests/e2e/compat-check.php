<?php
/**
 * Check both data-changing features against a real database: the autoloaded options round
 * trip and the post meta block, with hard names, checksums of every option value and meta row,
 * and LIKE escaping. Run with `wp eval-file` on MariaDB, MySQL, or SQLite; it cleans up after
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

if ( 0 !== $fails ) {
	WP_CLI::error( "{$fails} checks failed." );
}

WP_CLI::success( 'All checks passed.' );
