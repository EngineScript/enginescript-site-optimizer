<?php
/**
 * Plugin bootstrap and WordPress hook registration.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Initialize the EngineScript Site Optimizer plugin.
 *
 * @since 1.6.0
 */
function es_optimizer_init_plugin(): void {
	es_optimizer_history_init();
	es_optimizer_meta_init();
	es_optimizer_autoload_init_keep();
	es_optimizer_coupons_init();
	es_optimizer_init_site_health();
	add_action( '_core_updated_successfully', 'es_optimizer_forget_core_scan', 10, 0 );
	es_optimizer_emails_init();
	es_optimizer_comments_init();
	es_optimizer_init_admin();
	es_optimizer_init_frontend_optimizations();
}

/**
 * Load the code of the settings page, the Plugins screen, and the admin menu, which no other request needs.
 *
 * @since 2.7.0
 */
function es_optimizer_load_admin_files(): void {
	require_once __DIR__ . '/leftovers.php';
	require_once __DIR__ . '/autoload-page.php';
	require_once __DIR__ . '/autoload-leftovers.php';
	require_once __DIR__ . '/postmeta-page.php';
	require_once __DIR__ . '/postmeta-leftovers.php';
	require_once __DIR__ . '/content.php';
	require_once __DIR__ . '/content-code.php';
	require_once __DIR__ . '/content-page.php';
	require_once __DIR__ . '/images.php';
	require_once __DIR__ . '/images-page.php';
	require_once __DIR__ . '/missing-files.php';
	require_once __DIR__ . '/missing-files-page.php';
	require_once __DIR__ . '/coupons-page.php';
	require_once __DIR__ . '/users-page.php';
	require_once __DIR__ . '/uploads-rules.php';
	require_once __DIR__ . '/uploads.php';
	require_once __DIR__ . '/uploads-page.php';
	require_once __DIR__ . '/core-files.php';
	require_once __DIR__ . '/core-files-page.php';
	require_once __DIR__ . '/exposed-files.php';
	require_once __DIR__ . '/exposed-files-page.php';
	require_once __DIR__ . '/support.php';
	require_once __DIR__ . '/support-checks.php';
	require_once __DIR__ . '/support-page.php';
	require_once __DIR__ . '/plugin-support.php';
	require_once __DIR__ . '/plugin-support-page.php';
	require_once __DIR__ . '/access.php';
	require_once __DIR__ . '/access-page.php';
	require_once __DIR__ . '/menu-shortcuts.php';
	require_once __DIR__ . '/user-columns.php';
	require_once __DIR__ . '/overview.php';
	require_once __DIR__ . '/history-page.php';
	require_once __DIR__ . '/history-privacy.php';
	require_once __DIR__ . '/transfer.php';
	require_once __DIR__ . '/transfer-page.php';
	require_once __DIR__ . '/admin.php';
}

/**
 * Initialize admin-related functionality.
 *
 * @since 1.6.0
 */
function es_optimizer_init_admin(): void {
	if ( ! is_admin() ) {
		return;
	}

	es_optimizer_load_admin_files();
	es_optimizer_init_plugin_links();
	add_action( 'admin_init', 'es_optimizer_init_settings' );
	add_action( 'admin_init', 'es_optimizer_disable_admin_emojis' );
	add_action( 'admin_menu', 'es_optimizer_add_settings_page' );
	// After WordPress, WooCommerce, and other plugins, so that a link they have is not added again.
	add_action( 'admin_menu', 'es_optimizer_add_menu_shortcuts', 999 );
	add_filter( 'submenu_file', 'es_optimizer_filter_submenu_file' );
	add_action( 'load-users.php', 'es_optimizer_init_user_columns' );
	es_optimizer_comments_init_admin();
	add_filter( 'wp_privacy_personal_data_exporters', 'es_optimizer_history_add_exporter' );
	add_filter( 'wp_privacy_personal_data_erasers', 'es_optimizer_history_add_eraser' );
}

/**
 * Add the plugin's tests and link to WordPress's Site Health, which also runs its tests once a week in the background.
 *
 * @since 2.8.0
 */
function es_optimizer_init_site_health(): void {
	add_filter( 'site_status_tests', 'es_optimizer_add_site_health_test' );
	add_filter( 'site_status_autoloaded_options_action_to_perform', 'es_optimizer_add_site_health_link' );
}

/**
 * Delete the last scan of the WordPress files once WordPress has replaced them, by an update or by installing its version again.
 *
 * @since 2.8.0
 */
function es_optimizer_forget_core_scan(): void {
	delete_site_option( 'es_optimizer_core_scan' );
}

/**
 * Add the plugin's tests to the tests of Site Health: the server software, and the WordPress files, the exposed files, and the plugins once they were checked.
 *
 * @since 2.8.0
 * @param mixed $tests Tests by group.
 * @return mixed Tests by group.
 */
function es_optimizer_add_site_health_test( mixed $tests ): mixed {
	es_optimizer_load_admin_files();

	if ( ! is_array( $tests ) || ! is_array( $tests['direct'] ?? null ) ) {
		return $tests;
	}

	$tests['direct']['es_optimizer_software'] = [
		'label' => __( 'Support of the server software', 'enginescript-site-optimizer' ),
		'test'  => es_optimizer_support_test_software( ... ),
	];

	// Site Health only shows the result: a scan takes too long to run each time the screen opens.
	if ( [] === ( es_optimizer_core_get_scan()['pending'] ?? null ) ) {
		$tests['direct']['es_optimizer_core_files'] = [
			'label' => __( 'WordPress files', 'enginescript-site-optimizer' ),
			'test'  => es_optimizer_core_test_files( ... ),
		];
	}

	if ( [] === ( es_optimizer_exposed_get_scan()['pending'] ?? null ) ) {
		$tests['direct']['es_optimizer_exposed_files'] = [
			'label' => __( 'Exposed files', 'enginescript-site-optimizer' ),
			'test'  => es_optimizer_exposed_test_files( ... ),
		];
	}

	// The same goes for this one: it would ask WordPress.org each time.
	if ( null !== es_optimizer_plugins_get_result() ) {
		$tests['direct']['es_optimizer_plugins'] = [
			'label' => __( 'Closed and abandoned plugins', 'enginescript-site-optimizer' ),
			'test'  => es_optimizer_plugins_test( ... ),
		];
	}

	return $tests;
}

/**
 * Add a link to the Autoloaded Options page where Site Health warns about these options.
 *
 * @since 2.8.0
 * @param mixed $actions Links that Site Health shows under its warning.
 * @return string Links.
 */
function es_optimizer_add_site_health_link( mixed $actions ): string {
	es_optimizer_load_admin_files();

	return es_optimizer_support_link_autoload( $actions );
}

/**
 * Initialize frontend optimization functionality.
 *
 * @since 1.6.0
 */
function es_optimizer_init_frontend_optimizations(): void {
	add_action( 'init', 'es_optimizer_disable_emojis' );
	add_action( 'wp_default_scripts', 'es_optimizer_remove_jquery_migrate' );
	add_action( 'wp_enqueue_scripts', 'es_optimizer_disable_classic_theme_styles', 100 );
	add_action( 'init', 'es_optimizer_remove_header_items' );
	add_action( 'template_redirect', 'es_optimizer_remove_feed_generator' );
	add_action( 'init', 'es_optimizer_remove_recent_comments_style' );
	add_filter( 'wp_resource_hints', 'es_optimizer_add_preconnect_resource_hints', 10, 2 );
	add_filter( 'wp_resource_hints', 'es_optimizer_add_dns_prefetch_resource_hints', 10, 2 );
	add_filter( 'tiny_mce_plugins', 'es_optimizer_disable_emojis_tinymce' );
	add_action( 'init', 'es_optimizer_disable_post_via_email' );
	add_filter( 'should_load_remote_block_patterns', 'es_optimizer_filter_remote_patterns', PHP_INT_MAX );
	add_filter( 'wp_supports_ai', 'es_optimizer_filter_ai_support', PHP_INT_MAX );
	add_action( 'wp_enqueue_scripts', 'es_optimizer_disable_frontend_heartbeat', 100 );
	add_filter( 'heartbeat_settings', 'es_optimizer_filter_heartbeat_settings', PHP_INT_MAX );
}

/**
 * Initialize plugin action links.
 *
 * @since 1.6.0
 */
function es_optimizer_init_plugin_links(): void {
	$plugin_basename = plugin_basename( ES_SITE_OPTIMIZER_FILE );
	add_filter( "plugin_action_links_{$plugin_basename}", 'es_optimizer_add_settings_link' );
	add_action( "after_plugin_row_{$plugin_basename}", 'es_optimizer_autoload_plugin_row_notice', 10, 0 );
	add_action( "after_plugin_row_{$plugin_basename}", 'es_optimizer_users_plugin_row_notice', 10, 0 );
}

add_action( 'plugins_loaded', 'es_optimizer_init_plugin' );
register_deactivation_hook( ES_SITE_OPTIMIZER_FILE, 'es_optimizer_autoload_unschedule_keep' );

// A usage recording starts as soon as this file loads, not on plugins_loaded: plugins read options
// while they load and early in plugins_loaded, and those reads count too.
es_optimizer_autoload_init_recording();

// Another plugin may ask who the current user is early in plugins_loaded, and WordPress keeps the
// answer for the request, so the hooks that refuse blocked users are added when the plugin loads.
es_optimizer_users_init();

// The same goes for application passwords, which WordPress checks when it is asked who the user is.
es_optimizer_privacy_init();

// Jetpack reads its promotion filters during plugins_loaded, before init, so they are added when the plugin loads.
es_optimizer_disable_jetpack_ads();
