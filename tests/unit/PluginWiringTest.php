<?php
/**
 * Tests for what the plugin registers with WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Hooks, priorities, and the absence of lifecycle callbacks.
 */
final class PluginWiringTest extends EsOptimizerTestCase {

	/**
	 * Loading the plugin file registers the start-up hook, the filters for blocked users and account privacy, and Jetpack's three filters, and nothing else.
	 *
	 * Jetpack reads its filters during plugins_loaded, before init, so they must exist when the plugin loads (CR-API-003).
	 * Another plugin may ask who the user is during plugins_loaded too, and WordPress keeps the answer.
	 *
	 * @return void
	 */
	public function test_loading_the_plugin_registers_the_start_up_hook_and_the_jetpack_filters(): void {
		$loaded  = $GLOBALS['es_optimizer_test_load_time'];
		$jetpack = array( 'jetpack_just_in_time_msgs', 'jetpack_show_promotions', 'jetpack_blaze_enabled' );
		$blocked = array(
			'authenticate'                                 => array( 100 => array( array( 'callback' => 'es_optimizer_users_filter_authenticate', 'args' => 1 ) ) ),
			'determine_current_user'                       => array( PHP_INT_MAX => array( array( 'callback' => 'es_optimizer_users_filter_current_user', 'args' => 1 ) ) ),
			'allow_password_reset'                         => array( 10 => array( array( 'callback' => 'es_optimizer_users_filter_password_reset', 'args' => 2 ) ) ),
			'wp_is_application_passwords_available_for_user' => array( 10 => array( array( 'callback' => 'es_optimizer_users_filter_app_passwords', 'args' => 2 ) ) ),
		);

		$privacy = array();
		foreach (
			array(
				'wp_is_application_passwords_available' => array( PHP_INT_MAX, 'filter_app_passwords', 1 ),
				'xmlrpc_enabled'                        => array( PHP_INT_MAX, 'filter_xmlrpc', 1 ),
				'wp_xmlrpc_server_class'                => array( PHP_INT_MAX, 'refuse_xmlrpc', 1 ),
				'wp_headers'                            => array( PHP_INT_MAX, 'filter_headers', 1 ),
				'init'                                  => array( 10, 'remove_rsd_link', 1 ),
				'request'                               => array( PHP_INT_MAX, 'filter_request', 1 ),
				'wp_sitemaps_add_provider'              => array( PHP_INT_MAX, 'filter_sitemap', 2 ),
				'oembed_response_data'                  => array( PHP_INT_MAX, 'filter_embed', 1 ),
				'rest_request_before_callbacks'         => array( PHP_INT_MAX, 'filter_rest_users', 3 ),
				'comment_class'                         => array( PHP_INT_MAX, 'filter_comment_class', 1 ),
				'authenticate'                          => array( PHP_INT_MAX, 'filter_login_error', 1 ),
				'rest_authentication_errors'            => array( PHP_INT_MAX, 'filter_login_error', 1 ),
				'lost_password'                         => array( PHP_INT_MAX, 'answer_lost_password', 1 ),
				'wp_login_errors'                       => array( 10, 'filter_confirmation', 1 ),
				'lostpassword_post'                     => array( PHP_INT_MAX, 'answer_shop_lost_password', 2 ),
				'woocommerce_lost_password_confirmation_message' => array( 10, 'filter_shop_confirmation', 1 ),
			) as $hook => list( $priority, $name, $args )
		) {
			$privacy[ $hook ][ $priority ] = array( array( 'callback' => 'es_optimizer_privacy_' . $name, 'args' => $args ) );
		}

		$expected                  = array_merge( $blocked, $privacy );
		$expected['authenticate'] = $blocked['authenticate'] + $privacy['authenticate'];
		$this->assertSame( array_merge( array( 'plugins_loaded' ), array_keys( $expected ), $jetpack ), array_keys( $loaded['hooks'] ) );
		$this->assertSame( $expected, array_intersect_key( $loaded['hooks'], $expected ), 'On a single site, blocked users are kept out of logins, sessions, password resets, and application passwords. The privacy settings are read when each hook runs.' );
		$this->assertSame( array( 10 => array( array( 'callback' => 'es_optimizer_init_plugin', 'args' => 1 ) ) ), $loaded['hooks']['plugins_loaded'] );
		foreach ( $jetpack as $hook ) {
			$this->assertSame( array( PHP_INT_MAX => array( array( 'callback' => 'es_optimizer_filter_jetpack_ads', 'args' => 1 ) ) ), $loaded['hooks'][ $hook ], $hook );
		}
		$this->assertSame( array(), $loaded['removed'] );
		foreach ( array( 'es_optimizer_init_settings', 'es_optimizer_autoload_render_tab', 'es_optimizer_meta_render_tab', 'es_optimizer_coupons_render_tab', 'es_optimizer_users_render_tab', 'es_optimizer_uploads_render_tab', 'es_optimizer_access_render_tab', 'es_optimizer_support_render_tab', 'es_optimizer_transfer_render_tab' ) as $function ) {
			$this->assertTrue( function_exists( $function ), $function );
			$this->assertNotContains( $function, $GLOBALS['es_optimizer_test_load_time_functions'], 'Admin page code is loaded only in the admin area.' );
		}
		$this->assertEmpty( $GLOBALS['es_optimizer_test_activation_hooks'] ?? array(), 'Activation needs no callback: settings stay virtual until a save.' );
		$this->assertSame( array( ES_SITE_OPTIMIZER_FILE => array( 'es_optimizer_autoload_unschedule_keep' ) ), $GLOBALS['es_optimizer_test_deactivation_hooks'], 'Deactivation ends the hourly check, and keeps the settings.' );
		$this->assertSame( dirname( __DIR__, 2 ) . DIRECTORY_SEPARATOR . 'enginescript-site-optimizer.php', ES_SITE_OPTIMIZER_FILE );
	}

	/**
	 * Front-end start-up registers each callback with its priority and argument count, and nothing more.
	 *
	 * @return void
	 */
	public function test_front_end_start_up_registers_every_callback(): void {
		es_optimizer_init_plugin();

		$expected = array(
			array( 'init', 'es_optimizer_disable_emojis', 10, 1 ),
			array( 'init', 'es_optimizer_remove_header_items', 10, 1 ),
			array( 'init', 'es_optimizer_remove_recent_comments_style', 10, 1 ),
			array( 'init', 'es_optimizer_disable_post_via_email', 10, 1 ),
			array( 'wp_default_scripts', 'es_optimizer_remove_jquery_migrate', 10, 1 ),
			array( 'wp_enqueue_scripts', 'es_optimizer_disable_classic_theme_styles', 100, 1 ),
			array( 'template_redirect', 'es_optimizer_remove_feed_generator', 10, 1 ),
			array( 'wp_resource_hints', 'es_optimizer_add_preconnect_resource_hints', 10, 2 ),
			array( 'wp_resource_hints', 'es_optimizer_add_dns_prefetch_resource_hints', 10, 2 ),
			array( 'tiny_mce_plugins', 'es_optimizer_disable_emojis_tinymce', 10, 1 ),
			array( 'should_load_remote_block_patterns', 'es_optimizer_filter_remote_patterns', PHP_INT_MAX, 1 ),
			array( 'wp_supports_ai', 'es_optimizer_filter_ai_support', PHP_INT_MAX, 1 ),
			array( 'wp_enqueue_scripts', 'es_optimizer_disable_frontend_heartbeat', 100, 1 ),
			array( 'heartbeat_settings', 'es_optimizer_filter_heartbeat_settings', PHP_INT_MAX, 1 ),
			// With WooCommerce active, Action Scheduler runs the coupon batches from any request, cron included.
			array( 'es_optimizer_coupons_batch', 'es_optimizer_coupons_run_batch', 10, 1 ),
			// Site Health runs its tests from cron too.
			array( 'site_status_tests', 'es_optimizer_add_site_health_test', 10, 1 ),
			array( 'site_status_autoloaded_options_action_to_perform', 'es_optimizer_add_site_health_link', 10, 1 ),
			// Settings can be saved with WP-CLI too.
			array( 'add_option_es_optimizer_options', 'es_optimizer_history_note_first_save', 10, 2 ),
			array( 'update_option_es_optimizer_options', 'es_optimizer_history_note_settings', 10, 2 ),
			array( 'add_option_es_optimizer_users_allowed', 'es_optimizer_history_note_first_save', 10, 2 ),
			array( 'update_option_es_optimizer_users_allowed', 'es_optimizer_history_note_mail_domains', 10, 2 ),
			// WordPress can update itself from cron.
			array( '_core_updated_successfully', 'es_optimizer_forget_core_scan', 10, 0 ),
			// Emails are sent from every kind of request.
			array( 'wp_send_new_user_notification_to_admin', 'es_optimizer_emails_filter_new_user', PHP_INT_MAX, 1 ),
			array( 'init', 'es_optimizer_emails_stop_password_change', 10, 1 ),
			array( 'woocommerce_disable_password_change_notification', 'es_optimizer_emails_filter_shop_password_change', PHP_INT_MAX, 1 ),
			array( 'auto_core_update_send_email', 'es_optimizer_emails_filter_core_update', PHP_INT_MAX, 2 ),
			array( 'auto_plugin_update_send_email', 'es_optimizer_emails_filter_updates', PHP_INT_MAX, 2 ),
			array( 'auto_theme_update_send_email', 'es_optimizer_emails_filter_updates', PHP_INT_MAX, 2 ),
			// Comments are asked for by pages, feeds, the REST API, and XML-RPC, and the toolbar is on pages too.
			array( 'comments_open', 'es_optimizer_comments_filter_open', PHP_INT_MAX, 2 ),
			array( 'pings_open', 'es_optimizer_comments_filter_open', PHP_INT_MAX, 2 ),
			array( 'get_comments_number', 'es_optimizer_comments_filter_number', PHP_INT_MAX, 2 ),
			array( 'comments_template', 'es_optimizer_comments_filter_template', PHP_INT_MAX, 1 ),
			array( 'widget_display_callback', 'es_optimizer_comments_filter_widget', PHP_INT_MAX, 2 ),
			array( 'render_block_core/latest-comments', 'es_optimizer_comments_filter_block', PHP_INT_MAX, 3 ),
			array( 'render_block_core/post-comments-count', 'es_optimizer_comments_filter_block', PHP_INT_MAX, 3 ),
			array( 'render_block_core/group', 'es_optimizer_comments_filter_group', PHP_INT_MAX, 2 ),
			array( 'feed_links_show_comments_feed', 'es_optimizer_comments_filter_feed_link', PHP_INT_MAX, 1 ),
			array( 'feed_links_extra_show_post_comments_feed', 'es_optimizer_comments_filter_post_feed_link', 10, 1 ),
			array( 'template_redirect', 'es_optimizer_comments_refuse_feed', 11, 1 ),
			array( 'rest_comment_query', 'es_optimizer_comments_filter_rest_list', PHP_INT_MAX, 1 ),
			array( 'rest_request_before_callbacks', 'es_optimizer_comments_filter_rest_item', PHP_INT_MAX, 3 ),
			array( 'admin_bar_menu', 'es_optimizer_comments_remove_toolbar_item', PHP_INT_MAX, 1 ),
		);

		$registered = array();
		foreach ( $GLOBALS['es_optimizer_test']['hooks'] as $hook => $by_priority ) {
			foreach ( $by_priority as $priority => $entries ) {
				foreach ( $entries as $entry ) {
					$registered[] = array( $hook, $entry['callback'], $priority, $entry['args'] );
				}
			}
		}

		$this->assertEqualsCanonicalizing( $expected, $registered, 'Exactly these callbacks, no admin hook on the front end.' );
		foreach ( $expected as $row ) {
			$this->assertTrue( function_exists( $row[1] ), $row[1] . ' exists.' );
		}
	}

	/**
	 * In the admin area start-up also registers the settings, the admin emoji removal, and the menu.
	 *
	 * @return void
	 */
	public function test_admin_start_up_adds_the_settings_hooks(): void {
		$GLOBALS['es_optimizer_test']['is_admin'] = true;
		es_optimizer_init_plugin();

		$this->assertSame( 10, es_optimizer_test_hook_priority( 'admin_init', 'es_optimizer_init_settings' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'admin_init', 'es_optimizer_disable_admin_emojis' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'admin_menu', 'es_optimizer_add_settings_page' ) );
		$this->assertSame( 999, es_optimizer_test_hook_priority( 'admin_menu', 'es_optimizer_add_menu_shortcuts' ), 'After the menus and links that other plugins add.' );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'submenu_file', 'es_optimizer_filter_submenu_file' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-users.php', 'es_optimizer_init_user_columns' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-index.php', 'es_optimizer_comments_init_dashboard' ) );
		foreach ( array( 'admin_menu' => array( 'remove_menu', 1 ), 'add_meta_boxes' => array( 'remove_meta_box', 1 ), 'manage_posts_columns' => array( 'filter_columns', 2 ), 'manage_pages_columns' => array( 'filter_columns', 1 ), 'manage_media_columns' => array( 'filter_columns', 1 ) ) as $hook => $callback ) {
			$this->assertSame( array( array( 'callback' => 'es_optimizer_comments_' . $callback[0], 'args' => $callback[1] ) ), $GLOBALS['es_optimizer_test']['hooks'][ $hook ][ PHP_INT_MAX ], 'After other plugins: ' . $hook );
		}
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'wp_privacy_personal_data_exporters', 'es_optimizer_history_add_exporter' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'wp_privacy_personal_data_erasers', 'es_optimizer_history_add_eraser' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'plugin_action_links_enginescript-site-optimizer.php', 'es_optimizer_add_settings_link' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'after_plugin_row_enginescript-site-optimizer.php', 'es_optimizer_autoload_plugin_row_notice' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'after_plugin_row_enginescript-site-optimizer.php', 'es_optimizer_users_plugin_row_notice' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'init', 'es_optimizer_disable_emojis' ), 'Front-end hooks are registered in the admin area too.' );
	}

	/**
	 * The late filters run last, so that the plugin's answer is the one WordPress sees.
	 *
	 * @return void
	 */
	public function test_late_filters_are_registered_at_the_highest_priority(): void {
		es_optimizer_remove_recent_comments_style();
		es_optimizer_disable_jetpack_ads();
		es_optimizer_disable_post_via_email();

		$this->assertSame( PHP_INT_MAX, es_optimizer_test_hook_priority( 'show_recent_comments_widget_style', 'es_optimizer_filter_recent_comments_style' ) );
		foreach ( array( 'jetpack_just_in_time_msgs', 'jetpack_show_promotions', 'jetpack_blaze_enabled' ) as $hook ) {
			$this->assertSame( PHP_INT_MAX, es_optimizer_test_hook_priority( $hook, 'es_optimizer_filter_jetpack_ads' ), $hook );
		}
		$this->assertSame( PHP_INT_MAX, es_optimizer_test_hook_priority( 'enable_post_by_email_configuration', 'es_optimizer_filter_post_via_email' ) );
	}

	/**
	 * The removed code stays removed (batch 15-L).
	 *
	 * @return void
	 */
	public function test_obsolete_callbacks_no_longer_exist(): void {
		foreach ( array( 'es_optimizer_disable_emojis_remove_dns_prefetch', 'es_optimizer_get_resource_hint_host', 'es_optimizer_activate_plugin', 'es_optimizer_deactivate_plugin', 'es_optimizer_resource_hint_exists' ) as $function ) {
			$this->assertFalse( function_exists( $function ), $function );
		}
		$this->assertFalse( defined( 'ES_SITE_OPTIMIZER_PATH' ) );
	}
}
