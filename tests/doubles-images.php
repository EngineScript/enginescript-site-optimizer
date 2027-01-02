<?php
/**
 * WordPress doubles and fixtures for the check for large images, loaded by the unit bootstrap.
 *
 * es_optimizer_test_add_image() stores an image in the database of the test, for get_post(), and as a file whose
 * head is real and whose rest is empty. The doubles do not establish native behavior; the end-to-end tests run
 * against real WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! function_exists( 'wp_filesize' ) ) {
	/**
	 * Get the size of a file.
	 *
	 * @param string $path Full path.
	 * @return int Bytes, 0 when it does not exist.
	 */
	function wp_filesize( string $path ): int {
		$GLOBALS['es_optimizer_test']['sizes_read'][] = $path;
		clearstatcache( true, $path );

		return is_file( $path ) ? (int) filesize( $path ) : 0;
	}
}

if ( ! function_exists( 'wp_getimagesize' ) ) {
	/**
	 * Read the dimensions of an image.
	 *
	 * @param string $path Full path.
	 * @return array<array-key, mixed>|false Width, height, and more, or false when it is no image.
	 */
	function wp_getimagesize( string $path ): array|false {
		$GLOBALS['es_optimizer_test']['heads_read'][] = $path;

		return getimagesize( $path );
	}
}

if ( ! function_exists( 'validate_file' ) ) {
	/**
	 * Check a relative path.
	 *
	 * @param string $file Path.
	 * @return int 0 when it stays in its folder.
	 */
	function validate_file( string $file ): int {
		return match ( true ) {
			1 === preg_match( '#(^|/)\.\.(/|$)#', $file ) => 1,
			':' === substr( $file, 1, 1 ) => 2,
			default => 0,
		};
	}
}

if ( ! function_exists( 'maybe_unserialize' ) ) {
	/**
	 * Read a stored value.
	 *
	 * @param string $value Value as it is stored.
	 * @return mixed Value.
	 */
	function maybe_unserialize( string $value ): mixed {
		// nosemgrep: php.lang.security.unserialize-use.unserialize-use
		return 1 === preg_match( '/^[abdis]:/', $value ) ? unserialize( $value, array( 'allowed_classes' => false ) ) : $value; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- As WordPress does it, without classes.
	}
}

if ( ! function_exists( 'wp_basename' ) ) {
	/**
	 * Get the last part of a path.
	 *
	 * @param string $path Path.
	 * @return string Name.
	 */
	function wp_basename( string $path ): string {
		return basename( $path );
	}
}

if ( ! function_exists( 'update_post_parent_caches' ) ) {
	/**
	 * Read the parents of posts together.
	 *
	 * @param array<int, WP_Post> $posts Posts.
	 * @return void
	 */
	function update_post_parent_caches( array $posts ): void {
		$GLOBALS['es_optimizer_test']['parents_read'][] = array_column( $posts, 'ID' );
	}
}

if ( ! function_exists( 'wp_get_attachment_metadata' ) ) {
	/**
	 * Get what WordPress has stored about an image.
	 *
	 * @param int  $post_id    ID.
	 * @param bool $unfiltered Whether plugins have no say.
	 * @return array<array-key, mixed>|false Metadata, or false when there is none.
	 */
	function wp_get_attachment_metadata( int $post_id, bool $unfiltered = false ): array|false {
		unset( $unfiltered );

		return get_post_meta( $post_id, '_wp_attachment_metadata', true ) ?: false;
	}
}

if ( ! function_exists( 'image_get_intermediate_size' ) ) {
	/**
	 * Get a smaller version of an image.
	 *
	 * @param int    $post_id ID.
	 * @param string $size    Name of the size.
	 * @return array<string, mixed>|false The version, or false when there is none.
	 */
	function image_get_intermediate_size( int $post_id, string $size ): array|false {
		return wp_get_attachment_metadata( $post_id )['sizes'][ $size ] ?? false;
	}
}

if ( ! function_exists( 'wp_get_attachment_image' ) ) {
	/**
	 * Get the markup of an image.
	 *
	 * @param int                   $post_id ID.
	 * @param string                $size    Name of the size.
	 * @param bool                  $icon    Whether to show an icon for other files.
	 * @param array<string, string> $attrs   Attributes.
	 * @return string Markup.
	 */
	function wp_get_attachment_image( int $post_id, string $size, bool $icon, array $attrs ): string {
		unset( $icon );

		return '<img src="https://site.example/' . $size . '-' . $post_id . '.jpg" alt="' . esc_attr( $attrs['alt'] ?? '-' ) . '" />';
	}
}

if ( ! function_exists( 'wp_get_attachment_url' ) ) {
	/**
	 * Get the address of a file in the Media Library. A test sets another one in 'attachment_urls'.
	 *
	 * @param int $post_id ID.
	 * @return string|false Address, or false when there is none.
	 */
	function wp_get_attachment_url( int $post_id ): string|false {
		$file = get_post_meta( $post_id, '_wp_attached_file', true );

		return $GLOBALS['es_optimizer_test']['attachment_urls'][ $post_id ] ?? ( '' === $file ? false : 'https://site.example/wp-content/uploads/' . $file );
	}
}

if ( ! function_exists( '_prime_post_caches' ) ) {
	/**
	 * Note which entries are read together.
	 *
	 * @param array<int, int> $ids          IDs.
	 * @param bool            $update_terms Whether their terms are read too.
	 * @return void
	 */
	function _prime_post_caches( array $ids, bool $update_terms = true ): void {
		$GLOBALS['es_optimizer_test']['primed'][] = array( $ids, $update_terms );
	}
}

if ( ! function_exists( 'get_attached_file' ) ) {
	/**
	 * Get the path of a file in the Media Library, as a plugin may have changed it in 'attached_files'.
	 *
	 * @param int $post_id ID.
	 * @return string|false Full path, or false when there is none.
	 */
	function get_attached_file( int $post_id ): string|false {
		$file = get_post_meta( $post_id, '_wp_attached_file', true );

		$GLOBALS['es_optimizer_test']['asked_for_file'][] = $post_id;

		return $GLOBALS['es_optimizer_test']['attached_files'][ $post_id ] ?? ( '' === $file ? false : $GLOBALS['es_optimizer_test']['uploads'] . '/' . $file );
	}
}

if ( ! function_exists( 'site_url' ) ) {
	/**
	 * Get the address of WordPress itself.
	 *
	 * @return string URL.
	 */
	function site_url(): string {
		return $GLOBALS['es_optimizer_test']['site_url'] ?? 'https://site.example';
	}
}

/**
 * Write a file that starts like an image of the given dimensions.
 *
 * @param string $path   Full path; its folder is made when it is missing.
 * @param string $mime   MIME type.
 * @param int    $width  Width in pixels.
 * @param int    $height Height in pixels.
 * @param int    $bytes  Size of the file.
 * @return void
 */
function es_optimizer_test_write_image( string $path, string $mime, int $width, int $height, int $bytes ): void {
	$head = match ( $mime ) {
		'image/jpeg' => "\xFF\xD8\xFF\xC0" . pack( 'nCnnC', 17, 8, $height, $width, 3 ) . "\x01\x22\x00\x02\x11\x01\x03\x11\x01",
		'image/png' => "\x89PNG\r\n\x1A\n" . pack( 'N', 13 ) . 'IHDR' . pack( 'NN', $width, $height ) . "\x08\x02\x00\x00\x00",
		'image/gif' => 'GIF89a' . pack( 'vv', $width, $height ) . "\x00\x00\x00",
		'image/webp' => 'RIFF' . pack( 'V', $bytes - 8 ) . 'WEBPVP8X' . pack( 'VV', 10, 0 ) . substr( pack( 'V', $width - 1 ), 0, 3 ) . substr( pack( 'V', $height - 1 ), 0, 3 ),
		default => '',
	};

	if ( ! is_dir( dirname( $path ) ) ) {
		mkdir( dirname( $path ), 0755, true );
	}

	$file = fopen( $path, 'wb' );
	fwrite( $file, $head );
	ftruncate( $file, $bytes );
	fclose( $file );
}

/**
 * Store an image as an upload does.
 *
 * @param Es_Optimizer_Test_Sqlite $database Database.
 * @param string                   $file     File below the uploads folder; its ending names the format.
 * @param int                      $width    Width in pixels.
 * @param int                      $height   Height in pixels.
 * @param int                      $bytes    Size of the file.
 * @param array<string, mixed>     $meta     Other metadata, and with the key 'post' other fields of the post.
 * @return int ID.
 */
function es_optimizer_test_add_image( Es_Optimizer_Test_Sqlite $database, string $file, int $width, int $height, int $bytes, array $meta = array() ): int {
	$mime    = array( 'jpg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml' )[ pathinfo( $file, PATHINFO_EXTENSION ) ];
	$fields  = ( $meta['post'] ?? array() ) + array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => pathinfo( $file, PATHINFO_FILENAME ), 'post_mime_type' => $mime, 'post_parent' => 0 );
	$post_id = $database->add_test_post( $fields['post_type'], $fields['post_status'] );
	$data    = array_diff_key( $meta, array( 'post' => 0 ) ) + array( 'width' => $width, 'height' => $height, 'file' => $file, 'filesize' => $bytes );

	$database->query( $database->prepare( 'UPDATE wp_posts SET post_mime_type = %s WHERE ID = %d', $fields['post_mime_type'], $post_id ) );
	$database->add_test_meta( $post_id, '_wp_attached_file', $file );
	$database->add_test_meta( $post_id, '_wp_attachment_metadata', serialize( $data ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- As WordPress stores it.
	es_optimizer_test_write_image( $GLOBALS['es_optimizer_test']['uploads'] . '/' . $file, $mime, $width, $height, $bytes );

	$GLOBALS['es_optimizer_test']['content_posts'][ $post_id ] = $fields;
	$GLOBALS['es_optimizer_test']['post_meta'][ $post_id ]     = array( '_wp_attached_file' => array( $file ), '_wp_attachment_metadata' => array( $data ) );

	return $post_id;
}

/**
 * Delete a folder that a test has made.
 *
 * @param string $folder Folder.
 * @return void
 */
function es_optimizer_test_remove_folder( string $folder ): void {
	foreach ( array_diff( (array) scandir( $folder ), array( '.', '..' ) ) as $name ) {
		// nosemgrep: php.lang.security.unlink-use.unlink-use
		is_dir( $folder . '/' . $name ) ? es_optimizer_test_remove_folder( $folder . '/' . $name ) : unlink( $folder . '/' . $name );
	}

	rmdir( $folder );
}
