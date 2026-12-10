<?php
/**
 * Plugin Name: ES test loopback (disposable site only)
 * Description: PHP's built-in server answers one request at a time, so a request from the
 * site to itself would wait for itself. Send those requests to a second built-in server
 * (port 8895) on the same files and database. Cookies are kept: they are tied to the host,
 * not the port. Nothing else changes.
 */

add_filter(
	'pre_http_request',
	static function ( $pre, array $args, string $url ) {
		if ( false !== $pre || ! str_starts_with( $url, 'http://127.0.0.1:8894/' ) ) {
			return $pre;
		}

		return wp_remote_request( 'http://127.0.0.1:8895/' . substr( $url, strlen( 'http://127.0.0.1:8894/' ) ), $args );
	},
	10,
	3
);
