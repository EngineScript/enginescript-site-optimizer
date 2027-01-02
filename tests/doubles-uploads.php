<?php
/**
 * WordPress doubles for the uploads scan, loaded by the unit bootstrap.
 *
 * The uploads folder is the one a test sets in $GLOBALS['es_optimizer_test']['uploads']. They do not
 * establish native behavior; the end-to-end tests run against real WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! function_exists( 'wp_get_upload_dir' ) ) {
	/**
	 * Get the uploads folder.
	 *
	 * @return array<string, mixed> Paths and addresses.
	 */
	function wp_get_upload_dir(): array {
		return array(
			'basedir' => $GLOBALS['es_optimizer_test']['uploads'] ?? '',
			'baseurl' => $GLOBALS['es_optimizer_test']['uploads_url'] ?? 'https://site.example/wp-content/uploads',
		);
	}
}

if ( ! function_exists( 'wp_delete_file' ) ) {
	/**
	 * Delete a file, unless a test makes it fail.
	 *
	 * @param string $file Full path.
	 * @return bool Whether the file is gone.
	 */
	function wp_delete_file( string $file ): bool {
		$GLOBALS['es_optimizer_test']['deleted_files'][] = $file;

		// nosemgrep: php.lang.security.unlink-use.unlink-use
		return empty( $GLOBALS['es_optimizer_test']['fail_delete_file'] ) && unlink( $file );
	}
}
