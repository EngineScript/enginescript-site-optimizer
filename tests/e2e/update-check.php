<?php
/**
 * Check an update from the last public release: everything the old version stored still works in the new one.
 *
 * update-check.sh runs it with `wp eval-file`, one phase for each process: "before" uses the features
 * of the old version, "update" replaces the plugin through WordPress's own updater, "after" checks the
 * new version, and "removed" checks the site once the plugin is deleted. Each check prints a PASS or
 * FAIL line, and a failed one makes the phase end with an error.
 */

global $wpdb;
$phase = $args[0] ?? '';
$notes = '/tmp/es-update-check.json';
$zip   = '/tmp/enginescript-site-optimizer-new.zip';
$file  = 'enginescript-site-optimizer/enginescript-site-optimizer.php';
$fails = 0;
$check = static function ( string $label, bool $ok, $detail = null ) use ( &$fails, $phase ): void {
	if ( ! $ok ) {
		++$fails;
	}
	WP_CLI::log( ( $ok ? 'PASS ' : 'FAIL ' ) . "{$phase}: {$label}" . ( $ok || null === $detail ? '' : ' :: ' . wp_json_encode( $detail ) ) );
};
$flag  = static fn ( string $name ) => $wpdb->get_var( $wpdb->prepare( 'SELECT autoload FROM ' . $wpdb->options . ' WHERE option_name = %s', $name ) );
$flags = [ 'es_u_on' => 'on', 'es_u_auto' => 'auto', 'es_u_yes' => 'yes' ];
$rows  = static fn (): string => hash( 'sha256', wp_json_encode( [
	$wpdb->get_results( 'SELECT option_name, option_value FROM ' . $wpdb->options . " WHERE option_name LIKE 'es\\_u\\_%' ORDER BY option_name", ARRAY_A ),
	$wpdb->get_results( 'SELECT meta_id, post_id, meta_key, meta_value FROM ' . $wpdb->postmeta . ' ORDER BY meta_id', ARRAY_A ),
] ) );
// What each part of the plugin reads of its own data.
$read = static fn (): array => json_decode( wp_json_encode( [
	'the settings'            => es_optimizer_get_options(),
	'the switched-off list'   => es_optimizer_autoload_get_log(),
	'the recorded options'    => es_optimizer_autoload_get_usage(),
	'the blocked keys'        => es_optimizer_meta_get_blocked(),
	'the meta scan'           => es_optimizer_meta_get_scan( 'product' ),
	'the users scan'          => es_optimizer_users_get_scan(),
	'the normal mail domains' => es_optimizer_users_allowed_domains(),
	'the blocked users'       => es_optimizer_users_marked( ES_SITE_OPTIMIZER_USERS_BLOCKED_META ),
	'the real users'          => es_optimizer_users_marked( ES_SITE_OPTIMIZER_USERS_REAL_META ),
	'the coupon removal'      => es_optimizer_coupons_get_job(),
] ), true );
$log  = static function (): int {
	$path = WP_CONTENT_DIR . '/debug.log';

	return count( preg_grep( '/wp-cli\.phar/', preg_grep( '/enginescript-site-optimizer/', is_file( $path ) ? file( $path ) : [] ), PREG_GREP_INVERT ) );
};

if ( 'before' === $phase ) {
	es_optimizer_load_admin_files();
	wp_set_current_user( 1 );
	update_option( 'es_optimizer_options', array_merge( es_optimizer_get_default_options(), [ 'disable_emojis' => 1, 'remove_wp_version' => 1, 'enable_preconnect' => 1, 'preconnect_domains' => 'https://cdn.example.org' ] ) );
	foreach ( $flags as $name => $stored ) {
		delete_option( $name );
		add_option( $name, [ 'value' => $name ], '', true );
		$wpdb->update( $wpdb->options, [ 'autoload' => $stored ], [ 'option_name' => $name ] );
	}
	wp_cache_delete( 'alloptions', 'options' );
	$check( 'three options are switched off', 3 === count( es_optimizer_autoload_switch_off( array_keys( $flags ) )['changed'] ) );
	es_optimizer_autoload_search_and_keep( [ 'es_u_on' ], es_optimizer_autoload_get_sources() );
	$check( 'a code search result is kept', [] !== es_optimizer_autoload_get_code_results( es_optimizer_autoload_get_sources() ) );
	$check( 'a recording of read options runs', es_optimizer_autoload_start_recording( 60 ) );

	$check( 'products are scanned and a key is blocked', es_optimizer_meta_rescan( 'product' ) && [ 'es_u_key' ] === es_optimizer_meta_block( 'product', [ 'es_u_key' ] )['changed'] );

	$people = [];
	foreach ( [ 'es-u-bot' => 'es-u-bot@mailinator.com', 'es-u-real' => 'es-u-real@mailinator.com', 'es-u-open' => 'es-u-open@mailinator.com' ] as $login => $email ) {
		$people[] = wp_insert_user( [ 'user_login' => $login, 'user_email' => $email, 'user_pass' => 'es-test-pass-' . $login, 'role' => 'subscriber' ] );
	}
	es_optimizer_users_save_domains( "school.example\nwork.example" );
	$check( 'users are scanned', es_optimizer_users_scan() );
	$check( 'one user is blocked and one marked as real', [ $people[0] ] === es_optimizer_users_apply( 'block', [ $people[0] ] )['changed'] && [ $people[1] ] === es_optimizer_users_apply( 'real', [ $people[1] ] )['changed'] );

	$coupons = [];
	for ( $i = 0; $i < 3; $i++ ) {
		$coupon = new WC_Coupon();
		$coupon->set_code( 'es-u-coupon-' . $i );
		$coupon->set_usage_limit( 1 );
		$coupon->set_usage_count( 1 );
		$coupons[] = $coupon->save();
	}
	$check( 'a removal of coupons is started', 'job_started' === es_optimizer_coupons_start_job( 'delete', [ 'search' => 'es-u-coupon-' ] + es_optimizer_coupons_no_filter(), 1 ) );
	file_put_contents( $notes, wp_json_encode( [ 'version' => ES_SITE_OPTIMIZER_VERSION, 'read' => $read(), 'rows' => $rows(), 'people' => $people, 'coupons' => $coupons, 'log' => $log() ] ) );
	WP_CLI::log( 'INFO the old version is ' . ES_SITE_OPTIMIZER_VERSION );
}

if ( 'update' === $phase ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	// Offer the working copy as a plugin update, and install it as the "Update now" link does.
	add_filter(
		'site_transient_update_plugins',
		static function ( $offers ) use ( $file, $zip ) {
			$offers           = is_object( $offers ) ? $offers : new stdClass();
			$offers->response = [ $file => (object) [ 'slug' => 'enginescript-site-optimizer', 'plugin' => $file, 'new_version' => '999.0.0', 'package' => $zip ] ];

			return $offers;
		}
	);
	$done = ( new Plugin_Upgrader( new Automatic_Upgrader_Skin() ) )->bulk_upgrade( [ $file ] );
	$check( 'WordPress installs the new version', is_array( $done[ $file ] ?? null ), $done );
}

if ( 'after' === $phase ) {
	es_optimizer_load_admin_files();
	wp_set_current_user( 1 );
	$old = json_decode( (string) file_get_contents( $notes ), true );
	WP_CLI::log( 'INFO the new version is ' . ES_SITE_OPTIMIZER_VERSION );
	$check( 'the plugin is active', is_plugin_active( $file ) );
	$check( 'the new files are in place', function_exists( 'es_optimizer_autoload_get_leftovers' ) );
	foreach ( $read() as $what => $value ) {
		if ( 'the settings' === $what ) {
			// Settings that the old version did not have start switched off.
			$new   = array_diff_key( $value, $old['read'][ $what ] );
			$value = array_diff_key( $value, $new );
			$check( 'new settings are off', [] === array_filter( $new ), $new );
		}

		$check( "{$what}: read as before", $old['read'][ $what ] === $value, [ 'before' => $old['read'][ $what ], 'after' => $value ] );
	}
	$check( 'no option value and no meta row has changed', $old['rows'] === $rows() );
	$home = wp_remote_retrieve_body( wp_remote_get( home_url( '/' ) ) );
	$check( 'the settings still act on the home page', str_contains( $home, "rel='preconnect'" ) && str_contains( $home, 'https://cdn.example.org' ) && ! str_contains( $home, 'wp-emoji' ) && ! str_contains( $home, 'content="WordPress ' ), substr( $home, 0, 300 ) );
	$check( 'the home page and the dashboard answer', 'ok' === es_optimizer_autoload_check_site(), es_optimizer_autoload_check_site() );
	$check( 'code search results of the old version no longer count', [] === es_optimizer_autoload_get_code_results( es_optimizer_autoload_get_sources() ) );
	foreach ( [ 'autoload' => 'es_optimizer_autoload_render_tab', 'postmeta' => 'es_optimizer_meta_render_tab', 'users' => 'es_optimizer_users_render_tab', 'coupons' => 'es_optimizer_coupons_render_tab' ] as $tab => $render ) {
		ob_start();
		$render();
		$check( "the {$tab} tab is shown", strlen( (string) ob_get_clean() ) > 2000 );
	}

	$product = wp_insert_post( [ 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'es-u product', 'meta_input' => [ 'es_u_key' => 'x', 'es_u_free' => 'y' ] ] );
	$check( 'the blocked key is still not added', '' === get_post_meta( $product, 'es_u_key', true ) && 'y' === get_post_meta( $product, 'es_u_free', true ) );
	wp_delete_post( $product, true );
	$check( 'the blocked user still cannot log in', is_wp_error( wp_authenticate( 'es-u-bot', 'es-test-pass-es-u-bot' ) ) );
	$check( 'the other users still can', wp_authenticate( 'es-u-open', 'es-test-pass-es-u-open' ) instanceof WP_User );
	$check( 'the user can be unblocked', [ $old['people'][0] ] === es_optimizer_users_apply( 'unblock', [ $old['people'][0] ] )['changed'] && wp_authenticate( 'es-u-bot', 'es-test-pass-es-u-bot' ) instanceof WP_User );
	es_optimizer_coupons_run_batch();
	$job = es_optimizer_coupons_get_job();
	$check( 'the removal of coupons goes on to its end', 'finished' === ( $job['state'] ?? '' ) && 3 === ( $job['done'] ?? 0 ) && [] === array_filter( array_map( 'get_post_status', $old['coupons'] ) ), $job );

	$check( 'an option switched off by the old version can be kept off', [ 'es_u_on' ] === es_optimizer_autoload_set_keep( [ 'es_u_on' ], true )['changed'] );
	update_option( 'es_u_on', [ 'value' => 'saved by its plugin' ], true );
	es_optimizer_autoload_run_keep();
	$check( 'and is switched off again', 'off' === $flag( 'es_u_on' ), $flag( 'es_u_on' ) );
	$check( 'an option can be switched on with its exact earlier flag', [ 'es_u_auto' ] === es_optimizer_autoload_switch_on( [ 'es_u_auto' ] )['changed'] && 'auto' === $flag( 'es_u_auto' ), $flag( 'es_u_auto' ) );
	$check( 'no PHP message from the plugin', $old['log'] === $log(), $log() );
	foreach ( $old['people'] as $id ) {
		wp_delete_user( $id );
	}
}

if ( 'removed' === $phase ) {
	$check( 'the plugin is gone', ! is_dir( WP_PLUGIN_DIR . '/enginescript-site-optimizer' ) );
	foreach ( $flags as $name => $stored ) {
		$check( "{$name} has the flag from before the old version changed it", $stored === $flag( $name ), $flag( $name ) );
	}
	$own = $wpdb->get_col( 'SELECT option_name FROM ' . $wpdb->options . " WHERE option_name LIKE '%es\\_optimizer\\_%'" );
	$check( 'none of its options is left', [] === $own, $own );
	$check( 'nothing it scheduled is left', false === wp_next_scheduled( 'es_optimizer_autoload_keep_off' ) );
	foreach ( array_keys( $flags ) as $name ) {
		delete_option( $name );
	}
	unlink( $notes );
}

if ( ! in_array( $phase, [ 'before', 'update', 'after', 'removed' ], true ) || 0 !== $fails ) {
	WP_CLI::error( "{$fails} checks failed in the phase \"{$phase}\"." );
}
