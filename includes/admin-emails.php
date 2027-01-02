<?php
/**
 * Emails that WordPress and WooCommerce send to the administration email address, and that can be stopped.
 *
 * Emails about an update that failed are never stopped.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Register the hooks of the settings. Each one reads its setting when it runs.
 *
 * The second parameter of the callbacks for updates is optional, because other code runs these filters without it.
 *
 * @since 2.8.0
 */
function es_optimizer_emails_init(): void {
	add_filter( 'wp_send_new_user_notification_to_admin', 'es_optimizer_emails_filter_new_user', PHP_INT_MAX );
	add_action( 'init', 'es_optimizer_emails_stop_password_change' );
	add_filter( 'woocommerce_disable_password_change_notification', 'es_optimizer_emails_filter_shop_password_change', PHP_INT_MAX );
	add_filter( 'auto_core_update_send_email', 'es_optimizer_emails_filter_core_update', PHP_INT_MAX, 2 );
	add_filter( 'auto_plugin_update_send_email', 'es_optimizer_emails_filter_updates', PHP_INT_MAX, 2 );
	add_filter( 'auto_theme_update_send_email', 'es_optimizer_emails_filter_updates', PHP_INT_MAX, 2 );
}

/**
 * Stop the email about a new account. The one to the new user has a filter of its own.
 *
 * @since 2.8.0
 * @param mixed $send Incoming value from WordPress or another plugin.
 * @return mixed False when disabled; otherwise the original value.
 */
function es_optimizer_emails_filter_new_user( mixed $send ): mixed {
	return es_optimizer_is_option_enabled( 'disable_new_user_emails' ) ? false : $send;
}

/**
 * Stop the email about a password that somebody has set with the lost-password form of WordPress.
 *
 * WordPress has no filter for it.
 *
 * @since 2.8.0
 */
function es_optimizer_emails_stop_password_change(): void {
	if ( es_optimizer_is_option_enabled( 'disable_reset_emails' ) ) {
		remove_action( 'after_password_reset', 'wp_password_change_notification' );
	}
}

/**
 * Stop the same email from the lost-password form of WooCommerce, which sends it itself.
 *
 * @since 2.8.0
 * @param mixed $disabled Incoming value from WooCommerce or another plugin.
 * @return mixed True when disabled; otherwise the original value.
 */
function es_optimizer_emails_filter_shop_password_change( mixed $disabled ): mixed {
	return es_optimizer_is_option_enabled( 'disable_reset_emails' ) ? true : $disabled;
}

/**
 * Stop the email about an automatic update of WordPress itself that went well.
 *
 * @since 2.8.0
 * @param mixed $send Incoming value from WordPress or another plugin.
 * @param mixed $type 'success', 'fail', or 'critical'.
 * @return mixed False for a success when disabled; otherwise the original value.
 */
function es_optimizer_emails_filter_core_update( mixed $send, mixed $type = '' ): mixed {
	return 'success' === $type && es_optimizer_is_option_enabled( 'disable_update_emails' ) ? false : $send;
}

/**
 * Stop the email about automatic updates of plugins, or of themes, when every one of them went well.
 *
 * @since 2.8.0
 * @param mixed $send    Incoming value from WordPress or another plugin.
 * @param mixed $updates Updates of this run, each with its result.
 * @return mixed False for successes only when disabled; otherwise the original value.
 */
function es_optimizer_emails_filter_updates( mixed $send, mixed $updates = null ): mixed {
	if ( ! is_array( $updates ) || ! es_optimizer_is_option_enabled( 'disable_update_emails' ) ) {
		return $send;
	}

	$failed = array_filter( $updates, static fn ( mixed $update ): bool => ! $update instanceof stdClass || true !== ( $update->result ?? null ) );

	return [] === $failed ? false : $send;
}
