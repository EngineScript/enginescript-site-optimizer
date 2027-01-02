<?php
/**
 * Large images: which images of the Media Library are probably much larger than a website needs.
 *
 * This file reads the Media Library, estimates what each image could save, and keeps the scan.
 * Nothing here changes an image.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Option that keeps the last scan. It is not loaded on other pages.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_IMAGES_SCAN_OPTION = 'es_optimizer_images_scan';

/**
 * Seconds a scan works per click.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_IMAGES_SCAN_SECONDS = 15.0;

/**
 * Most entries of the Media Library read together.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_IMAGES_BATCH = 200;

/**
 * Most images a scan keeps for the list, the ones with the largest savings.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_IMAGES_MAX_FOUND = 1000;

/**
 * Names of the formats that are judged, by MIME type. SVG images have no pixels.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_IMAGES_FORMATS = [
	'image/jpeg' => 'JPEG',
	'image/png'  => 'PNG',
	'image/gif'  => 'GIF',
	'image/webp' => 'WebP',
	'image/avif' => 'AVIF',
	'image/bmp'  => 'BMP',
	'image/tiff' => 'TIFF',
	'image/heic' => 'HEIC',
	'image/heif' => 'HEIF',
];

/**
 * Pixels on the longer side that are enough for an image over the whole width of a page.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_IMAGES_SIDE = 1920.0;

/**
 * Bytes per pixel that are enough, the value that Chrome's own test of a page uses (Lighthouse, "Improve image delivery").
 *
 * An image of 1,920 by 1,080 pixels may have 338 KB then.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_IMAGES_RATE = 1.0 / 6.0;

/**
 * Part of an animated GIF file that is left as an animated WebP file: Google measured 36%.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_IMAGES_GIF_PART = 0.4;

/**
 * How many times larger than it should be an image is before it is listed.
 *
 * Tested with thirty photos that were scaled and compressed in ten ways: of the files that WordPress makes of a photo, this
 * lists the heavy ones only, and it lists photos straight from a camera, and photos saved as PNG files.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_IMAGES_TOLERANCE = 1.5;

/**
 * Smallest saving that is worth the work, in bytes. It spares small images, which need more bytes for each pixel.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_IMAGES_MIN_SAVING = 102400;

/**
 * Get a scan that has read nothing yet.
 *
 * @since 2.8.0
 * @return array{time: int, seconds: float, after: int, is_done: bool, images: int, unread: int, copies: int, originals: int, original_bytes: int, count: int, saving: int, found: array<string, array{id: int, saving: int}>} Scan.
 */
function es_optimizer_images_new_scan(): array {
	return [
		'time'           => 0,
		'seconds'        => 0.0,
		'after'          => 0,
		'is_done'        => false,
		'images'         => 0,
		'unread'         => 0,
		'copies'         => 0,
		'originals'      => 0,
		'original_bytes' => 0,
		'count'          => 0,
		'saving'         => 0,
		'found'          => [],
	];
}

/**
 * Look for images that are larger than they should be, or go on with a scan that ran out of time, and keep the result.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether to go on is the user's choice, not a mode.
 * @param bool  $go_on   Whether to go on with the last scan.
 * @param float $seconds Seconds after which the request begins nothing new.
 * @return string How it went: 'scanned', 'scan_paused', or 'scan_failed'.
 */
function es_optimizer_images_scan( bool $go_on, float $seconds = ES_SITE_OPTIMIZER_IMAGES_SCAN_SECONDS ): string {
	$start  = microtime( true );
	$folder = es_optimizer_autoload_to_string( wp_get_upload_dir()['basedir'] );
	$scan   = $go_on ? es_optimizer_images_get_scan() : null;

	if ( null === $scan || $scan['is_done'] ) {
		$scan = es_optimizer_images_new_scan();
	}

	do {
		$rows = es_optimizer_images_list_next( $scan['after'], array_keys( ES_SITE_OPTIMIZER_IMAGES_FORMATS ) );

		es_optimizer_images_note_all( $scan, $rows ?? [], $folder, $start + $seconds );

		$scan['is_done'] = [] === $rows;
	} while ( null !== $rows && [] !== $rows && microtime( true ) < $start + $seconds );

	$scan['time']     = time();
	$scan['seconds'] += microtime( true ) - $start;
	$is_kept          = es_optimizer_images_save_scan( $scan );

	return match ( true ) {
		null === $rows, ! $is_kept => 'scan_failed',
		$scan['is_done'] => 'scanned',
		default => 'scan_paused',
	};
}

/**
 * Keep a scan.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, images: int, unread: int, copies: int, originals: int, original_bytes: int, count: int, saving: int, found: array<string, array{id: int, saving: int}>} $scan Scan.
 * @return bool Whether it was kept.
 */
function es_optimizer_images_save_scan( array $scan ): bool {
	return update_option( ES_SITE_OPTIMIZER_IMAGES_SCAN_OPTION, $scan, false );
}

/**
 * Read the last scan.
 *
 * @since 2.8.0
 * @return array{time: int, seconds: float, after: int, is_done: bool, images: int, unread: int, copies: int, originals: int, original_bytes: int, count: int, saving: int, found: array<string, array{id: int, saving: int}>}|null Scan, or null when none is kept.
 */
function es_optimizer_images_get_scan(): ?array {
	$kept = get_option( ES_SITE_OPTIMIZER_IMAGES_SCAN_OPTION );

	if ( ! is_array( $kept ) || ! is_array( $kept['found'] ?? null ) ) {
		return null;
	}

	$scan = es_optimizer_images_new_scan();

	foreach ( [ 'time', 'after', 'images', 'unread', 'copies', 'originals', 'original_bytes', 'count', 'saving' ] as $number ) {
		$scan[ $number ] = es_optimizer_autoload_to_int( $kept[ $number ] ?? 0 );
	}

	$scan['seconds'] = is_float( $kept['seconds'] ?? null ) ? $kept['seconds'] : 0.0;
	$scan['is_done'] = true === ( $kept['is_done'] ?? false );

	foreach ( es_optimizer_support_to_arrays( $kept['found'] ) as $key => $entry ) {
		$scan['found'][ (string) $key ] = [
			'id'     => es_optimizer_autoload_to_int( $entry['id'] ?? 0 ),
			'saving' => es_optimizer_autoload_to_int( $entry['saving'] ?? 0 ),
		];
	}

	return $scan;
}

/**
 * List the next images of the Media Library, or its next entries of every kind, without those in the trash.
 *
 * @since 2.8.0
 * @param int                $after List the entries after this ID.
 * @param array<int, string> $types MIME types to list; none for every kind of file.
 * @return array<int, array{file: string, mime: string, meta: array<array-key, mixed>}>|null File below the uploads folder, MIME type, and what WordPress has stored about the entry, by ID, or null when the database cannot be read.
 */
function es_optimizer_images_list_next( int $after, array $types ): ?array {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return null;
	}

	$only = [] === $types ? '' : ' AND post_mime_type IN (' . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ')';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- WordPress would keep every entry of a large library in memory; the added part holds placeholders only.
	$rows = $database->get_results(
		(string) $database->prepare(
			'SELECT ID, post_mime_type FROM %i WHERE ID > %d AND post_type = %s AND post_status <> %s' . $only . ' ORDER BY ID LIMIT %d',
			[ $database->posts, $after, 'attachment', 'trash', ...$types, ES_SITE_OPTIMIZER_IMAGES_BATCH ]
		),
		'ARRAY_A'
	);
	// phpcs:enable

	if ( ! is_array( $rows ) || '' !== $database->last_error ) {
		return null;
	}

	$images = [];

	foreach ( es_optimizer_support_to_arrays( $rows ) as $row ) {
		$images[ es_optimizer_autoload_to_int( $row['ID'] ?? 0 ) ] = [
			'file' => '',
			'mime' => es_optimizer_autoload_to_string( $row['post_mime_type'] ?? '' ),
			'meta' => [],
		];
	}

	return [] === $images ? [] : es_optimizer_images_add_meta( $database, $images );
}

/**
 * Add to a list of images what WordPress has stored about them.
 *
 * @since 2.8.0
 * @param wpdb                                                                                   $database Database.
 * @param non-empty-array<int, array{file: string, mime: string, meta: array<array-key, mixed>}> $images   Images by ID.
 * @return array<int, array{file: string, mime: string, meta: array<array-key, mixed>}>|null Images by ID, or null when the database cannot be read.
 */
function es_optimizer_images_add_meta( wpdb $database, array $images ): ?array {
	// The last of several values comes first, and the first one, which WordPress uses, overwrites it.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- As above; the added part holds placeholders only.
	$rows = $database->get_results(
		(string) $database->prepare(
			'SELECT post_id, meta_key, meta_value FROM %i WHERE post_id IN (' . implode( ', ', array_fill( 0, count( $images ), '%d' ) ) . ') AND meta_key IN (%s, %s) ORDER BY meta_id DESC',
			[ $database->postmeta, ...array_keys( $images ), '_wp_attached_file', '_wp_attachment_metadata' ]
		),
		'ARRAY_A'
	);
	// phpcs:enable

	if ( ! is_array( $rows ) || '' !== $database->last_error ) {
		return null;
	}

	foreach ( es_optimizer_support_to_arrays( $rows ) as $row ) {
		$image_id = es_optimizer_autoload_to_int( $row['post_id'] ?? 0 );
		$value    = es_optimizer_autoload_to_string( $row['meta_value'] ?? '' );

		if ( ! isset( $images[ $image_id ] ) ) {
			continue;
		}

		if ( '_wp_attached_file' === ( $row['meta_key'] ?? '' ) ) {
			$images[ $image_id ]['file'] = $value;
			continue;
		}

		$images[ $image_id ]['meta'] = es_optimizer_support_to_array( maybe_unserialize( $value ) );
	}

	return $images;
}

/**
 * Judge images one after the other, and note the result in the scan.
 *
 * At least one is judged, however little time is left, so each click gets further.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, images: int, unread: int, copies: int, originals: int, original_bytes: int, count: int, saving: int, found: array<string, array{id: int, saving: int}>} $scan     Scan so far; it is changed.
 * @param array<int, array{file: string, mime: string, meta: array<array-key, mixed>}>                                                                                                                                        $images   Images by ID.
 * @param string                                                                                                                                                                                                              $folder   Uploads folder.
 * @param float                                                                                                                                                                                                               $deadline Time at which to stop.
 */
function es_optimizer_images_note_all( array &$scan, array $images, string $folder, float $deadline ): void {
	foreach ( $images as $image_id => $image ) {
		es_optimizer_images_note( $scan, $image_id, $image, $folder );

		$scan['after'] = $image_id;

		if ( microtime( true ) >= $deadline ) {
			break;
		}
	}

	uasort( $scan['found'], static fn ( array $one, array $two ): int => [ $two['saving'], $one['id'] ] <=> [ $one['saving'], $two['id'] ] );

	$scan['found'] = array_slice( $scan['found'], 0, ES_SITE_OPTIMIZER_IMAGES_MAX_FOUND, true );
}

/**
 * Judge an image, and note the result in the scan.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, images: int, unread: int, copies: int, originals: int, original_bytes: int, count: int, saving: int, found: array<string, array{id: int, saving: int}>} $scan   Scan so far; it is changed.
 * @param int                                                                                                                                                                                                                 $image_id     ID of the image.
 * @param array{file: string, mime: string, meta: array<array-key, mixed>}                                                                                                                                                    $image  Image.
 * @param string                                                                                                                                                                                                              $folder Uploads folder.
 */
function es_optimizer_images_note( array &$scan, int $image_id, array $image, string $folder ): void {
	$judged   = es_optimizer_images_judge( $image, $folder );
	$original = es_optimizer_images_measure_original( $image, $folder );
	$is_large = $judged['is_large'] ?? false;
	// Plugins for several languages have an entry of the same file for each language.
	$key = substr( hash( 'sha256', $image['file'] ), 0, 16 );

	++$scan['images'];
	$scan['originals']      += $original > 0 ? 1 : 0;
	$scan['original_bytes'] += $original;
	$scan['unread']         += null === $judged ? 1 : 0;
	$scan['copies']         += ! $is_large && ( $judged['has_copy'] ?? false ) ? 1 : 0;

	if ( null === $judged || ! $is_large || isset( $scan['found'][ $key ] ) ) {
		return;
	}

	$saving = $judged['bytes'] - es_optimizer_images_get_target( $judged );

	++$scan['count'];
	$scan['saving']       += $saving;
	$scan['found'][ $key ] = [
		'id'     => $image_id,
		'saving' => $saving,
	];
}

/**
 * Find out how large an image is, and what it could save.
 *
 * The file has the last word: a plugin that shrinks images does not always correct what WordPress has stored.
 *
 * @since 2.8.0
 * @param array{file: string, mime: string, meta: array<array-key, mixed>} $image  Image.
 * @param string                                                           $folder Uploads folder.
 * @return array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool}|null What visitors get, or null when nothing tells the size.
 */
function es_optimizer_images_judge( array $image, string $folder ): ?array {
	$path   = es_optimizer_images_locate( $folder, $image['file'] );
	$judged = es_optimizer_images_get_stored( $image, $path );

	// Most images end here, and only their file size was asked for.
	if ( es_optimizer_images_is_known( $judged ) && ! es_optimizer_images_is_large( $judged ) ) {
		return $judged;
	}

	$judged = es_optimizer_images_read_file( $path ) + $judged;

	if ( ! es_optimizer_images_is_known( $judged ) ) {
		return null;
	}

	// The block editor offers this video in place of an animated GIF file.
	$has_video          = is_string( $image['meta']['animated_video'] ?? null );
	$copy               = es_optimizer_images_find_copy( $path, $judged['bytes'] );
	$judged             = $copy + $judged;
	$judged['has_copy'] = $has_video || [] !== $copy;
	$judged['is_large'] = ! $has_video && es_optimizer_images_is_large( $judged );

	return $judged;
}

/**
 * Get the size of a file, and the dimensions that WordPress has stored about it.
 *
 * @since 2.8.0
 * @param array{file: string, mime: string, meta: array<array-key, mixed>} $image Image.
 * @param string                                                           $path  Full path of its file, or an empty string.
 * @return array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool} What is known; 0 for what is not.
 */
function es_optimizer_images_get_stored( array $image, string $path ): array {
	$bytes = '' === $path ? 0 : wp_filesize( $path );

	return [
		'mime'     => $image['mime'],
		'width'    => es_optimizer_autoload_to_int( $image['meta']['width'] ?? 0 ),
		'height'   => es_optimizer_autoload_to_int( $image['meta']['height'] ?? 0 ),
		'bytes'    => $bytes > 0 ? $bytes : es_optimizer_autoload_to_int( $image['meta']['filesize'] ?? 0 ),
		'is_large' => false,
		'has_copy' => false,
	];
}

/**
 * Check whether the dimensions and the file size of an image are known.
 *
 * @since 2.8.0
 * @param array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool} $image Image.
 * @return bool Whether they are.
 */
function es_optimizer_images_is_known( array $image ): bool {
	return min( $image['width'], $image['height'], $image['bytes'] ) > 0;
}

/**
 * Get the full path of an image on this server.
 *
 * @since 2.8.0
 * @param string $folder Uploads folder.
 * @param string $file   File below it, as WordPress has stored it.
 * @return string Path, or an empty string for a folder on another server, and for a file outside the folder.
 */
function es_optimizer_images_locate( string $folder, string $file ): string {
	$is_usable = '' !== $folder && '' !== $file && ! str_contains( $folder, '://' ) && ! str_contains( $file, '://' ) && ! str_starts_with( $file, '/' );

	return $is_usable && 0 === validate_file( $file ) ? $folder . '/' . $file : '';
}

/**
 * Read the width, height, and format of an image from the head of its file.
 *
 * @since 2.8.0
 * @param string $path Full path, or an empty string.
 * @return array{}|array{mime: string, width: int, height: int} What the file says; nothing when it cannot be read.
 */
function es_optimizer_images_read_file( string $path ): array {
	$size = '' !== $path && is_file( $path ) ? wp_getimagesize( $path ) : false;

	if ( ! is_array( $size ) || $size[0] < 1 || $size[1] < 1 ) {
		return [];
	}

	return [
		'mime'   => $size['mime'],
		'width'  => $size[0],
		'height' => $size[1],
	];
}

/**
 * Look for a smaller copy of an image in a newer format, which a plugin has put beside it to send it to visitors instead.
 *
 * @since 2.8.0
 * @param string $path  Full path of the image, or an empty string.
 * @param int    $bytes Its size.
 * @return array{}|array{mime: string, bytes: int} The smallest copy; nothing when there is none that is smaller.
 */
function es_optimizer_images_find_copy( string $path, int $bytes ): array {
	$ending = pathinfo( $path, PATHINFO_EXTENSION );
	$copy   = [];

	if ( '' === $ending ) {
		return [];
	}

	$stem = substr( $path, 0, -1 - strlen( $ending ) );

	foreach ( [
		'image/webp' => '.webp',
		'image/avif' => '.avif',
	] as $mime => $new ) {
		// Named photo.jpg.webp, photo.webp, or photo-jpg.webp.
		foreach ( [ $path . $new, $stem . $new, $stem . '-' . $ending . $new ] as $candidate ) {
			$size = $candidate === $path ? 0 : wp_filesize( $candidate );

			if ( $size > 0 && $size < $bytes ) {
				$bytes = $size;
				$copy  = [
					'mime'  => $mime,
					'bytes' => $size,
				];
			}
		}
	}

	return $copy;
}

/**
 * Get the size of the original that WordPress keeps when it has made a smaller version of an upload for the pages.
 *
 * @since 2.8.0
 * @param array{file: string, mime: string, meta: array<array-key, mixed>} $image  Image.
 * @param string                                                           $folder Uploads folder.
 * @return int Bytes; 0 when there is no such file.
 */
function es_optimizer_images_measure_original( array $image, string $folder ): int {
	$parent = dirname( $image['file'] );
	$total  = 0;

	// The second one is the file of a camera in a format that browsers do not show.
	foreach ( [ 'original_image', 'source_image' ] as $key ) {
		$name   = es_optimizer_autoload_to_string( $image['meta'][ $key ] ?? '' );
		$path   = '' === $name ? '' : es_optimizer_images_locate( $folder, ( '.' === $parent ? '' : $parent . '/' ) . $name );
		$total += '' === $path ? 0 : wp_filesize( $path );
	}

	return $total;
}

/**
 * Get the side of an image that decides whether it has too many pixels.
 *
 * For an image that is more than twice as high as it is wide, such as a long screenshot, only the width counts.
 *
 * @since 2.8.0
 * @param int $width  Width in pixels.
 * @param int $height Height in pixels.
 * @return float Pixels, at least 1.
 */
function es_optimizer_images_get_side( int $width, int $height ): float {
	return (float) max( 1, $height > 2 * $width ? $width : max( $width, $height ) );
}

/**
 * Get the largest file size that an image should have.
 *
 * @since 2.8.0
 * @param array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool} $image Image.
 * @return int Bytes, never more than the image has now.
 */
function es_optimizer_images_get_target( array $image ): int {
	$scale  = min( 1.0, ES_SITE_OPTIMIZER_IMAGES_SIDE / es_optimizer_images_get_side( $image['width'], $image['height'] ) );
	$bytes  = (float) $image['bytes'];
	$enough = ES_SITE_OPTIMIZER_IMAGES_RATE * (float) $image['width'] * $scale * (float) $image['height'] * $scale;
	$left   = match ( $image['mime'] ) {
		'image/gif' => ES_SITE_OPTIMIZER_IMAGES_GIF_PART * $bytes,
		// A drawing or screenshot that is scaled down can need more bytes than before, so its pixels alone say nothing.
		'image/png' => $enough,
		// The smaller a photo, the more bytes each of its pixels needs: half as wide means half the bytes, not a quarter.
		default => min( $enough, $bytes * $scale ),
	};

	return (int) round( min( $left, $bytes ) );
}

/**
 * Check whether an image is much larger than it should be, in pixels or in bytes.
 *
 * @since 2.8.0
 * @param array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool} $image Image.
 * @return bool Whether it is.
 */
function es_optimizer_images_is_large( array $image ): bool {
	$target   = es_optimizer_images_get_target( $image );
	$is_heavy = (float) $image['bytes'] > ES_SITE_OPTIMIZER_IMAGES_TOLERANCE * (float) $target && $image['bytes'] - $target >= ES_SITE_OPTIMIZER_IMAGES_MIN_SAVING;

	return $is_heavy || es_optimizer_images_get_side( $image['width'], $image['height'] ) > ES_SITE_OPTIMIZER_IMAGES_TOLERANCE * ES_SITE_OPTIMIZER_IMAGES_SIDE;
}

/**
 * Say why an image is larger than it should be.
 *
 * @since 2.8.0
 * @param array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool} $image Image.
 * @return array<int, string> Reasons: 'pixels', 'format', and 'compression'.
 */
function es_optimizer_images_get_reasons( array $image ): array {
	$is_dense = (float) $image['bytes'] > ES_SITE_OPTIMIZER_IMAGES_TOLERANCE * ES_SITE_OPTIMIZER_IMAGES_RATE * (float) $image['width'] * (float) $image['height'];
	$is_web   = in_array( $image['mime'], [ 'image/jpeg', 'image/webp', 'image/avif' ], true );

	return array_keys(
		array_filter(
			[
				'pixels'      => es_optimizer_images_get_side( $image['width'], $image['height'] ) > ES_SITE_OPTIMIZER_IMAGES_SIDE,
				'format'      => ! $is_web && ( $is_dense || 'image/png' !== $image['mime'] ),
				'compression' => $is_web && $is_dense,
			]
		)
	);
}
