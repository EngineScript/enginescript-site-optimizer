<?php
/**
 * WordPress doubles for the check for exposed files, loaded by the unit bootstrap.
 *
 * A test sets 'home_path' (the main folder of the site) in $GLOBALS['es_optimizer_test']. They do not
 * establish native behavior; the end-to-end tests run against real WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

// A file with a name that says nothing, in a folder that no other test uses.
if ( ! defined( 'WP_DEBUG_LOG' ) ) {
	define( 'WP_DEBUG_LOG', dirname( ABSPATH ) . '/content/deep er/site-errors.txt' );
}

if ( ! function_exists( 'get_home_path' ) ) {
	/**
	 * Get the main folder of the site.
	 *
	 * @return string Path with a slash at its end.
	 */
	function get_home_path(): string {
		return $GLOBALS['es_optimizer_test']['home_path'] ?? ABSPATH;
	}
}

if ( ! function_exists( 'network_home_url' ) ) {
	/**
	 * Get an address below the home page of the network, or of the site when there is no network.
	 *
	 * @param string $path Path.
	 * @return string URL.
	 */
	function network_home_url( string $path = '' ): string {
		return home_url( $path );
	}
}

if ( ! function_exists( 'network_site_url' ) ) {
	/**
	 * Get an address in the folder of WordPress, which has one of its own here.
	 *
	 * @param string $path Path.
	 * @return string URL.
	 */
	function network_site_url( string $path = '' ): string {
		return home_url( '/wp' . $path );
	}
}

if ( ! function_exists( 'includes_url' ) ) {
	/**
	 * Get an address in wp-includes.
	 *
	 * @param string $path Path.
	 * @return string URL.
	 */
	function includes_url( string $path = '' ): string {
		return network_site_url( '/wp-includes/' . $path );
	}
}

if ( ! function_exists( 'content_url' ) ) {
	/**
	 * Get an address in the folder with the plugins and themes.
	 *
	 * @param string $path Path.
	 * @return string URL.
	 */
	function content_url( string $path = '' ): string {
		return home_url( '/content' . $path );
	}
}
