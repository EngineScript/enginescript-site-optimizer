<?php
/**
 * Plugin Name: ES test breaker (disposable site only)
 * Description: Stands in for code that cannot cope without a meta key: while the key
 * "es_test_breaker" is blocked for products, the product "Add New" screen fails with a
 * server error, and the dashboard while the option "es_test_break_dashboard" is set. The
 * post meta and autoload checks must then undo the change. While the option
 * "es_test_hold_queue" is set, Action Scheduler starts no background request. While the option
 * "es_test_needs_leftover" is "option" or "meta", a page fails without an option or meta key whose
 * name stands here backwards, so that the code search takes it for left behind. While the option
 * "es_test_no_customize_settings" is set, no plugin adds settings to the Customizer, so WordPress hides
 * its link with a block theme. While the option "es_test_plugin_update" is "waiting" or "none", an
 * update of WooCommerce waits, or no plugin update does, whatever WordPress.org answers.
 */

add_action(
	'admin_init',
	static function (): void {
		global $pagenow;
		$blocked = get_option( 'es_optimizer_meta_blocked', [] );

		if ( 'post-new.php' === $pagenow && isset( $_GET['post_type'] ) && 'product' === $_GET['post_type'] && in_array( 'es_test_breaker', $blocked['product'] ?? [], true ) ) {
			throw new RuntimeException( 'ES test breaker: a needed meta key is blocked.' );
		}
	}
);

add_action(
	'template_redirect',
	static function (): void {
		// The autoload check: while this option is not autoloaded, the home page fails.
		if ( false !== get_option( 'es_test_break_home', false ) && ! array_key_exists( 'es_test_break_home', wp_load_alloptions() ) ) {
			throw new RuntimeException( 'ES test breaker: an option the home page needs is not autoloaded.' );
		}
	}
);

add_action(
	'template_redirect',
	static function (): void {
		if ( 'option' === get_option( 'es_test_needs_leftover' ) && false === get_option( strrev( 'evah_tsum_e2e_se' ), false ) ) {
			throw new RuntimeException( 'ES test breaker: an option the home page needs was deleted.' );
		}
	}
);

add_action(
	'admin_init',
	static function (): void {
		global $pagenow, $wpdb;

		if ( 'post-new.php' === $pagenow && 'meta' === get_option( 'es_test_needs_leftover' ) && null === $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1", strrev( 'evah_tsum_e2e_se' ) ) ) ) {
			throw new RuntimeException( 'ES test breaker: a meta key the "Add New" screen needs was deleted.' );
		}
	}
);

add_action(
	'wp_loaded',
	static function (): void {
		global $pagenow;

		// The Customizer registers its own settings on the same action.
		if ( is_admin() && 'customize.php' !== $pagenow && ! isset( $_REQUEST['wp_customize'] ) && get_option( 'es_test_no_customize_settings' ) ) {
			remove_all_actions( 'customize_register' );
		}
	}
);

add_filter(
	'site_transient_update_plugins',
	static function ( $updates ) {
		$state = get_option( 'es_test_plugin_update' );

		if ( ! $state ) {
			return $updates;
		}

		$updates           = is_object( $updates ) ? clone $updates : new stdClass();
		$updates->response = 'none' === $state ? [] : [
			'woocommerce/woocommerce.php' => (object) [
				'id'          => 'w.org/plugins/woocommerce',
				'slug'        => 'woocommerce',
				'plugin'      => 'woocommerce/woocommerce.php',
				'new_version' => '999.0',
				'url'         => '',
				'package'     => '',
			],
		];

		return $updates;
	}
);

add_filter( 'action_scheduler_allow_async_request_runner', static fn ( $allow ) => $allow && ! get_option( 'es_test_hold_queue' ) );
