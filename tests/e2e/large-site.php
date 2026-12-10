<?php
/**
 * Large-site check, run with `wp eval-file` on a disposable site: 5,000 products with about
 * 60 meta rows each (300,000 rows, including ACF companions), and 5,000 extra autoloaded
 * options. Times the post meta scan with its ACF lookup, a block, the autoloaded list, and a
 * switch-off and back on, with peak memory, against limits a real site should meet. Removes
 * everything it added afterwards.
 */

global $wpdb;

$fails   = 0;
$limit   = static function ( string $label, float $value, float $max, string $unit ) use ( &$fails ): void {
	$ok = $value <= $max;
	if ( ! $ok ) {
		++$fails;
	}
	WP_CLI::log( sprintf( '%s %s: %.2f %s (limit %s %s)', $ok ? 'PASS' : 'FAIL', $label, $value, $unit, $max, $unit ) );
};
$check   = static function ( string $label, bool $ok, $detail = null ) use ( &$fails ): void {
	if ( ! $ok ) {
		++$fails;
	}
	WP_CLI::log( ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( $ok || null === $detail ? '' : ' :: ' . wp_json_encode( $detail ) ) );
};
$timed   = static function ( callable $callback ): array {
	$start  = microtime( true );
	$result = $callback();
	return [ $result, microtime( true ) - $start ];
};
$cleanup = static function () use ( $wpdb ): void {
	$wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'es_large'" );
	$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'es_large'" );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'es\\_large\\_%'" );
	es_optimizer_autoload_restore_all();
	delete_option( 'es_optimizer_meta_blocked' );
	delete_transient( 'es_optimizer_meta_scan' );
	wp_cache_flush();
};

$cleanup();
WP_CLI::log( 'Building the large site...' );

// 5,000 posts of a type registered for the run, inserted in batches.
register_post_type( 'es_large', [ 'show_ui' => true, 'label' => 'Large' ] );
$now = current_time( 'mysql' );
for ( $batch = 0; $batch < 10; $batch++ ) {
	$values = [];
	for ( $i = 0; $i < 500; $i++ ) {
		$values[] = $wpdb->prepare( '(%d, %s, %s, %s, %s, %s, %s, %s)', 1, $now, $now, '', 'Large ' . ( $batch * 500 + $i ), 'publish', 'es_large', '' );
	}
	$wpdb->query( "INSERT INTO {$wpdb->posts} (post_author, post_date, post_date_gmt, post_content, post_title, post_status, post_type, post_excerpt) VALUES " . implode( ',', $values ) );
}
$ids = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'es_large'" ) );

// 30 keys per post, 20 of them ACF values with their companions: 60 rows a post.
for ( $chunk = 0; $chunk < count( $ids ); $chunk += 200 ) {
	$values = [];
	foreach ( array_slice( $ids, $chunk, 200 ) as $id ) {
		for ( $k = 0; $k < 20; $k++ ) {
			$values[] = $wpdb->prepare( '(%d, %s, %s)', $id, "large_field_{$k}", 0 === $k % 4 ? '' : str_repeat( 'v', 40 ) );
			$values[] = $wpdb->prepare( '(%d, %s, %s)', $id, "_large_field_{$k}", "field_large{$k}" );
		}
		for ( $k = 0; $k < 20; $k++ ) {
			$values[] = $wpdb->prepare( '(%d, %s, %s)', $id, "large_plain_{$k}", str_repeat( 'p', 20 ) );
		}
	}
	$wpdb->query( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ',', $values ) );
}
$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'es_large'" );
$check( 'large site built', $rows >= 300000, $rows );

// 5,000 small autoloaded options.
for ( $batch = 0; $batch < 10; $batch++ ) {
	$values = [];
	for ( $i = 0; $i < 500; $i++ ) {
		$values[] = $wpdb->prepare( '(%s, %s, %s)', 'es_large_opt_' . ( $batch * 500 + $i ), str_repeat( 'o', 100 ), 'on' );
	}
	$wpdb->query( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES " . implode( ',', $values ) );
}
wp_cache_flush();

try {
	// The post meta scan, with its ACF lookup.
	$memory = memory_get_usage();
	[ $scanned, $seconds ] = $timed( static fn () => es_optimizer_meta_rescan( 'es_large' ) );
	$scan = es_optimizer_meta_get_scan( 'es_large' );
	$check( 'scan ran', $scanned && null !== $scan );
	$check( 'scan counts every post', 5000 === ( $scan['posts'] ?? 0 ), $scan['posts'] ?? null );
	$check( 'scan lists every key', 60 === count( $scan['keys'] ?? [] ), count( $scan['keys'] ?? [] ) );
	$check( 'ACF lookup maps every companion', 40 === count( $scan['acf'] ?? [] ), count( $scan['acf'] ?? [] ) );
	$limit( 'scan of 300,000 meta rows', $seconds, 20.0, 's' );
	$limit( 'memory added by the scan', ( memory_get_peak_usage() - $memory ) / 1048576, 64.0, 'MB' );

	// A block, and the cost of the filter on a new post.
	[ , $seconds ] = $timed( static fn () => es_optimizer_meta_block( 'es_large', [ 'large_plain_1', 'large_plain_2' ] ) );
	$limit( 'block of two keys', $seconds, 1.0, 's' );
	wp_cache_delete( 'alloptions', 'options' );
	es_optimizer_meta_init();
	$post = wp_insert_post( [ 'post_type' => 'es_large', 'post_status' => 'publish', 'post_title' => 'New large' ] );
	[ , $seconds ] = $timed(
		static function () use ( $post ): void {
			for ( $k = 0; $k < 20; $k++ ) {
				add_post_meta( $post, "large_plain_{$k}", 'x' );
			}
		}
	);
	$check( 'blocked keys refused on the new post', ! metadata_exists( 'post', $post, 'large_plain_1' ) && metadata_exists( 'post', $post, 'large_plain_3' ) );
	$limit( 'twenty meta writes with keys blocked', $seconds * 1000, 250.0, 'ms' );
	remove_filter( 'add_post_metadata', 'es_optimizer_meta_filter_add', 20 );

	// The autoloaded list and summary with 5,000 extra options.
	[ $summary, $seconds ] = $timed( static fn () => es_optimizer_autoload_get_summary() );
	$check( 'summary counts the extra options', ( $summary['count'] ?? 0 ) >= 5000, $summary );
	$limit( 'autoload summary', $seconds, 2.0, 's' );
	[ $page, $seconds ] = $timed( static fn () => es_optimizer_autoload_get_page( 1, 'es_large_opt_' ) );
	$check( 'a page of the list holds 100 options', 100 === count( $page['rows'] ?? [] ) && 5000 === ( $page['total'] ?? 0 ), [ count( $page['rows'] ?? [] ), $page['total'] ?? null ] );
	$limit( 'autoload page with a search', $seconds, 2.0, 's' );

	// A full switch-off of 100 options and back on.
	$names = array_column( $page['rows'], 'name' );
	[ $off, $seconds ] = $timed( static fn () => es_optimizer_autoload_switch_off( $names ) );
	$check( 'switch-off of 100 options', 100 === count( $off['changed'] ), $off['skipped'] );
	$limit( 'switch-off of 100 options', $seconds, 5.0, 's' );
	[ $on, $seconds ] = $timed( static fn () => es_optimizer_autoload_switch_on( $names ) );
	$check( 'switch-on of 100 options', 100 === count( $on['changed'] ), $on['skipped'] );
	$limit( 'switch-on of 100 options', $seconds, 5.0, 's' );
	$check( 'every flag back to on', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'es\\_large\\_opt\\_%' AND autoload <> 'on'" ) );
} finally {
	$cleanup();
}

if ( 0 !== $fails ) {
	WP_CLI::error( "{$fails} checks failed." );
}

WP_CLI::success( 'All large-site checks passed.' );
