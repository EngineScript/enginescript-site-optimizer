<?php
/**
 * WordPress doubles for the check of the WordPress files, loaded by the unit bootstrap.
 *
 * A test sets 'core_updates' (what get_core_updates() answers) and 'locked' (the site forbids changes to its
 * files) in $GLOBALS['es_optimizer_test']. They do not establish native behavior; the end-to-end tests run
 * against real WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	/**
	 * Get the body of a response.
	 *
	 * @param mixed $response Response.
	 * @return string Body, or an empty string.
	 */
	function wp_remote_retrieve_body( mixed $response ): string {
		return is_array( $response ) ? $response['body'] ?? '' : '';
	}
}

if ( ! function_exists( 'wp_is_file_mod_allowed' ) ) {
	/**
	 * Check whether files may be changed, and record what for.
	 *
	 * @param string $context What asks.
	 * @return bool Whether they may.
	 */
	function wp_is_file_mod_allowed( string $context ): bool {
		$GLOBALS['es_optimizer_test']['file_mod_contexts'][] = $context;

		return empty( $GLOBALS['es_optimizer_test']['locked'] );
	}
}

if ( ! function_exists( 'get_core_updates' ) ) {
	/**
	 * Get the versions that WordPress offers, and record the choice of them.
	 *
	 * @param array<string, bool> $options Which ones.
	 * @return mixed Offers, or false when WordPress has not looked yet.
	 */
	function get_core_updates( array $options = array() ): mixed {
		$GLOBALS['es_optimizer_test']['core_updates_options'] = $options;

		return $GLOBALS['es_optimizer_test']['core_updates'] ?? false;
	}
}

if ( ! function_exists( 'network_admin_url' ) ) {
	/**
	 * Get an address in the admin area of the network, or of the site when there is no network.
	 *
	 * @param string $path Path.
	 * @return string URL.
	 */
	function network_admin_url( string $path = '' ): string {
		return is_multisite() ? 'https://site.example/wp-admin/network/' . $path : admin_url( $path );
	}
}
