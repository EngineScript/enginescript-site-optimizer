<?php
/**
 * The Large Images page on the Media tab of Settings > Site Optimizer.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Images per page of the list.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_IMAGES_PER_PAGE = 50;

/**
 * Get the address of the Large Images page, with the given query arguments.
 *
 * @since 2.8.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_images_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'images',
			],
			$args
		),
		admin_url( 'options-general.php' )
	);
}

/**
 * Handle the button that starts or continues a check, then redirect back with its result.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect must end the request.
 */
function es_optimizer_images_handle_request(): void {
	$redirect = es_optimizer_images_process_request();

	if ( null !== $redirect ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Check and run a submitted action of the page. It has no other than the check.
 *
 * @since 2.8.0
 * @return string|null Address to redirect to with the result, or null when nothing was submitted.
 */
function es_optimizer_images_process_request(): ?string {
	$action = es_optimizer_images_read_action();

	if ( null === $action ) {
		return null;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to check the images.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_images' );

	return match ( $action ) {
		'scan', 'scan_on' => es_optimizer_images_page_url( [ 'es_notice' => es_optimizer_images_scan( 'scan_on' === $action ) ] ),
		default => es_optimizer_autoload_unknown_action(),
	};
}

/**
 * Read the submitted action, which the caller must check the nonce of.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the submitted form.
 * @return string|null Action key, or null when no form of this page was posted.
 */
function es_optimizer_images_read_action(): ?string {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Only reads which button it was; the caller checks the nonce before it acts.
	if ( ! isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_images_action'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		return null;
	}

	return is_string( $_POST['es_optimizer_images_action'] ) ? sanitize_key( wp_unslash( $_POST['es_optimizer_images_action'] ) ) : '';
	// phpcs:enable
}

/**
 * Describe what became of a check, from the redirect's query argument.
 *
 * @since 2.8.0
 * @param string $notice What became of it, or an empty string when the page was not reached by a redirect.
 * @return array{lines: array<int, string>, type: string}|null Lines and type of the notice, or null for none.
 */
function es_optimizer_images_describe_notice( string $notice ): ?array {
	$text = match ( $notice ) {
		'' => '',
		'scanned' => __( 'The check is finished.', 'enginescript-site-optimizer' ),
		'scan_paused' => __( 'The check is not finished: it stopped to keep the request short. Continue it below.', 'enginescript-site-optimizer' ),
		default => __( 'The check could not read the database, or could not keep its result. Try again.', 'enginescript-site-optimizer' ),
	};

	return '' === $text ? null : [
		'lines' => [ $text ],
		'type'  => match ( $notice ) {
			'scanned' => 'success',
			'scan_paused' => 'info',
			default => 'error',
		},
	];
}

/**
 * Get the help text of the page: what it does, its effect, and its performance.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_images_get_help(): array {
	$sample = [
		'mime'     => 'image/webp',
		'width'    => 1920,
		'height'   => 1080,
		'bytes'    => PHP_INT_MAX,
		'is_large' => false,
		'has_copy' => false,
	];

	return [
		'summary'     => __( 'Find images in the Media Library that are much larger than a website needs, such as photos straight from a phone.', 'enginescript-site-optimizer' ),
		'what'        => sprintf(
			/* translators: 1: Number of pixels, 2: File size, 3: Number of pixels. */
			__( 'Compares the dimensions and the file size of each image in the Media Library with what is enough for the web: %1$s pixels on the longer side, and one byte for every six pixels, which is %2$s for %1$s by %3$s pixels. The second limit is the one that Google Chrome uses in its own test of a page. An image is listed when it is more than 50%% larger than that, so images that are only a little heavy are left out. For a tall image, such as a long screenshot, only the width counts. A smaller WebP or AVIF copy beside an image counts in its place. Not checked: SVG images, images of themes and plugins, and files in the uploads folder that are not in the Media Library.', 'enginescript-site-optimizer' ),
			number_format_i18n( $sample['width'] ),
			es_optimizer_images_format_target( es_optimizer_images_get_target( $sample ) ),
			number_format_i18n( $sample['height'] )
		),
		'effect'      => __( 'It only reports, and never changes an image. The savings are estimates, and an image can be large on purpose.', 'enginescript-site-optimizer' ),
		'performance' => __( 'The check runs only when you start it, and visitors do not wait for it. Most sites need a few seconds. After 15 seconds it stops, and a button continues it. The result is kept until the next check, and is not loaded on other pages.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Render the Large Images page.
 *
 * The settings page checks the capability before it prints any page.
 *
 * @since 2.8.0
 */
function es_optimizer_images_render_tab(): void {
	$scan = es_optimizer_images_get_scan();

	es_optimizer_uploads_render_notice( es_optimizer_images_describe_notice( es_optimizer_autoload_query_key( 'es_notice' ) ) );
	es_optimizer_render_tab_help( __( 'Large Images', 'enginescript-site-optimizer' ), es_optimizer_images_get_help() );
	es_optimizer_images_render_scan_panel( $scan );

	if ( null !== $scan && [] !== $scan['found'] ) {
		es_optimizer_images_render_list( $scan['found'], $scan['count'] );
	}
}

/**
 * Print what was checked last, and the button that starts a check.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, images: int, unread: int, copies: int, originals: int, original_bytes: int, count: int, saving: int, found: array<string, array{id: int, saving: int}>}|null $scan Last check, if any.
 */
function es_optimizer_images_render_scan_panel( ?array $scan ): void {
	echo '<div class="es-optimizer-scan">';

	foreach ( null === $scan ? [ __( 'The images of this site have not been checked yet.', 'enginescript-site-optimizer' ) ] : es_optimizer_images_describe_scan( $scan ) as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}

	if ( null !== $scan && ! $scan['is_done'] ) {
		es_optimizer_images_render_scan_button( 'scan_on', __( 'Continue the check', 'enginescript-site-optimizer' ) );
	}

	es_optimizer_images_render_scan_button( 'scan', null === $scan ? __( 'Check the images', 'enginescript-site-optimizer' ) : __( 'Check again from the start', 'enginescript-site-optimizer' ) );
	echo '<span class="description">' . esc_html__( 'Each click works for about 15 seconds at most.', 'enginescript-site-optimizer' ) . '</span></div>';
}

/**
 * Describe a check.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, images: int, unread: int, copies: int, originals: int, original_bytes: int, count: int, saving: int, found: array<string, array{id: int, saving: int}>} $scan Check.
 * @return array<int, string> Sentences, one per paragraph.
 */
function es_optimizer_images_describe_scan( array $scan ): array {
	$lines = [
		sprintf(
			$scan['is_done']
				/* translators: 1: Date and time, 2: Number of images, 3: Seconds. */
				? __( 'Checked %1$s. Images read: %2$s. Time: %3$s seconds.', 'enginescript-site-optimizer' )
				/* translators: 1: Date and time, 2: Number of images, 3: Seconds. */
				: __( 'Not finished yet; stopped %1$s. Images read so far: %2$s. Time so far: %3$s seconds.', 'enginescript-site-optimizer' ),
			es_optimizer_autoload_format_time( $scan['time'] ),
			number_format_i18n( $scan['images'] ),
			number_format_i18n( $scan['seconds'], 2 )
		),
		0 === $scan['count']
			? __( 'None of these images is much larger than it should be.', 'enginescript-site-optimizer' )
			/* translators: 1: Number of images, 2: Size such as "4.2 MB". */
			: sprintf( _n( '%1$s image is much larger than it should be. A smaller version could save about %2$s.', '%1$s images are much larger than they should be. Smaller versions could save about %2$s in all.', $scan['count'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['count'] ), es_optimizer_autoload_format_bytes( $scan['saving'] ) ),
	];

	if ( $scan['copies'] > 0 ) {
		/* translators: %s: Number of images. */
		$lines[] = sprintf( _n( '%s large image is not listed, because a smaller copy of it in a newer format is stored beside it. Visitors get that copy only if a plugin or the server sends it in place of the image.', '%s large images are not listed, because smaller copies of them in a newer format are stored beside them. Visitors get those copies only if a plugin or the server sends them in place of the images.', $scan['copies'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['copies'] ) );
	}

	if ( $scan['originals'] > 0 ) {
		/* translators: 1: Number of images, 2: Size such as "4.2 MB". */
		$lines[] = sprintf( _n( 'WordPress made a smaller version of %1$s image when it was uploaded, and keeps the original beside it: %2$s. Pages do not use the original, so it only takes up space on the server.', 'WordPress made smaller versions of %1$s images when they were uploaded, and keeps the originals beside them: %2$s. Pages do not use the originals, so they only take up space on the server.', $scan['originals'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['originals'] ), es_optimizer_autoload_format_bytes( $scan['original_bytes'] ) );
	}

	if ( $scan['unread'] > 0 ) {
		/* translators: %s: Number of images. */
		$lines[] = sprintf( _n( '%s image was not checked, because its file is missing or cannot be read.', '%s images were not checked, because their files are missing or cannot be read.', $scan['unread'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['unread'] ) );
	}

	return $lines;
}

/**
 * Print a one-button form that starts or continues a check.
 *
 * @since 2.8.0
 * @param string $action 'scan' or 'scan_on'.
 * @param string $label  Button text.
 */
function es_optimizer_images_render_scan_button( string $action, string $label ): void {
	echo '<form method="post" action="' . esc_url( es_optimizer_images_page_url() ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	wp_nonce_field( 'es_optimizer_images' );
	echo '<input type="hidden" name="es_optimizer_images_action" value="' . esc_attr( $action ) . '" />';
	submit_button( $label, 'secondary', '', false );
	echo '</form>';
}

/**
 * Print the list of large images, and what can be done about them.
 *
 * @since 2.8.0
 * @param array<string, array{id: int, saving: int}> $found Images that the check has kept, the ones with the largest savings first; at least one.
 * @param int                                        $count Number of images that it has found.
 */
function es_optimizer_images_render_list( array $found, int $count ): void {
	$pages   = (int) ceil( count( $found ) / ES_SITE_OPTIMIZER_IMAGES_PER_PAGE );
	$paged   = min( max( 1, es_optimizer_autoload_query_int( 'paged' ) ?? 1 ), $pages );
	$ids     = array_slice( array_column( $found, 'id' ), ( $paged - 1 ) * ES_SITE_OPTIMIZER_IMAGES_PER_PAGE, ES_SITE_OPTIMIZER_IMAGES_PER_PAGE );
	$images  = es_optimizer_images_read_again( $ids );
	$gone    = count( $ids ) - count( $images );
	$columns = es_optimizer_images_columns();

	es_optimizer_render_list_title( __( 'Images that are much larger than they should be', 'enginescript-site-optimizer' ) );
	echo '<p>' . esc_html__( 'An image can be large on purpose, such as a picture in a portfolio, or a product photo that visitors zoom in on. For the others, an image optimizer plugin can make them all smaller, and the pages usually need no change. Or make a smaller version on your computer, upload it, and choose it on the page in place of the old one. Keep a copy of the original in either case.', 'enginescript-site-optimizer' ) . '</p>';

	if ( $count > count( $found ) ) {
		/* translators: 1: Number of images kept, 2: Number of images found. */
		echo '<p>' . esc_html( sprintf( __( 'This list keeps %1$s of the %2$s images found, the ones with the largest savings. After you have dealt with these, check again for the others.', 'enginescript-site-optimizer' ), number_format_i18n( count( $found ) ), number_format_i18n( $count ) ) ) . '</p>';
	}

	if ( $gone > 0 ) {
		/* translators: %s: Number of images. */
		echo '<p>' . esc_html( sprintf( _n( '%s image of this page of the list was deleted or made smaller since the check, so it is not shown.', '%s images of this page of the list were deleted or made smaller since the check, so they are not shown.', $gone, 'enginescript-site-optimizer' ), number_format_i18n( $gone ) ) ) . '</p>';
	}

	if ( [] !== $images ) {
		echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';
		es_optimizer_render_list_headings( $columns );
		echo '</tr></thead><tbody>';
		array_map( static fn ( array $image ) => es_optimizer_images_render_row( $image['post'], $image['judged'], $columns ), $images );
		echo '</tbody></table>';
		echo '<p>' . esc_html__( 'The list shows the full version of each image. WordPress also makes smaller versions, and sends them where a page shows the image smaller. The full version is sent when a page uses it at full size, often as a background or in a page builder. "Uploaded to" names the post or page in which the image was added; the check does not know where else it is used.', 'enginescript-site-optimizer' ) . '</p>';
	}

	es_optimizer_render_page_links( es_optimizer_images_page_url(), $paged, $pages );
}

/**
 * Get the column headings of the list.
 *
 * @since 2.8.0
 * @return array<string, string> Headings by column ID.
 */
function es_optimizer_images_columns(): array {
	return [
		'image'      => __( 'Image', 'enginescript-site-optimizer' ),
		'dimensions' => __( 'Dimensions', 'enginescript-site-optimizer' ),
		'filesize'   => __( 'File size', 'enginescript-site-optimizer' ),
		'saving'     => __( 'Possible saving', 'enginescript-site-optimizer' ),
		'reason'     => __( 'Why it is listed', 'enginescript-site-optimizer' ),
		'attached'   => __( 'Uploaded to', 'enginescript-site-optimizer' ),
	];
}

/**
 * Read listed entries of the Media Library, and the posts that they belong to, with a few queries.
 *
 * @since 2.8.0
 * @param array<int, int> $ids IDs of the entries, not more than one page of the list has.
 * @return array<int, WP_Post> Entries that still exist, in the same order.
 */
function es_optimizer_images_read_posts( array $ids ): array {
	// A plugin for several languages must not hide any.
	$posts = get_posts( // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts -- As said above.
		[
			'post_type'   => 'attachment',
			'post_status' => 'any',
			'post__in'    => $ids,
			'orderby'     => 'post__in',
			'numberposts' => ES_SITE_OPTIMIZER_IMAGES_PER_PAGE,
		]
	);

	update_post_parent_caches( $posts );

	return $posts;
}

/**
 * Read what WordPress has stored about an entry, as es_optimizer_images_list_next() gives it.
 *
 * @since 2.8.0
 * @param WP_Post $post Entry.
 * @return array{file: string, mime: string, meta: array<array-key, mixed>} File below the uploads folder, MIME type, and metadata.
 */
function es_optimizer_images_read_entry( WP_Post $post ): array {
	return [
		'file' => es_optimizer_autoload_to_string( get_post_meta( $post->ID, '_wp_attached_file', true ) ),
		'mime' => $post->post_mime_type,
		'meta' => es_optimizer_support_to_array( wp_get_attachment_metadata( $post->ID, true ) ),
	];
}

/**
 * Judge listed images again, so the ones that were dealt with since the check are not shown.
 *
 * @since 2.8.0
 * @param array<int, int> $ids IDs of the images.
 * @return array<int, array{post: WP_Post, judged: array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool}}> Images that are still too large, in the same order.
 */
function es_optimizer_images_read_again( array $ids ): array {
	$folder = es_optimizer_autoload_to_string( wp_get_upload_dir()['basedir'] );
	$images = [];

	foreach ( es_optimizer_images_read_posts( $ids ) as $post ) {
		$judged = es_optimizer_images_judge( es_optimizer_images_read_entry( $post ), $folder );

		if ( $judged['is_large'] ?? false ) {
			$images[] = [
				'post'   => $post,
				'judged' => $judged,
			];
		}
	}

	return $images;
}

/**
 * Print the row of an image.
 *
 * @since 2.8.0
 * @param WP_Post                                                                                  $post    Entry in the Media Library.
 * @param array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool} $image   What is known about the image.
 * @param array<string, string>                                                                    $columns Column headings by ID.
 */
function es_optimizer_images_render_row( WP_Post $post, array $image, array $columns ): void {
	$title = es_optimizer_images_get_title( $post );
	$file  = wp_basename( es_optimizer_autoload_to_string( get_post_meta( $post->ID, '_wp_attached_file', true ) ) );

	echo '<tr><td class="column-image column-primary">';

	// Without this size, WordPress would put the large image itself here.
	if ( is_array( image_get_intermediate_size( $post->ID, 'thumbnail' ) ) ) {
		echo wp_kses_post( wp_get_attachment_image( $post->ID, 'thumbnail', false, [ 'alt' => '' ] ) );
	}

	echo '<strong>' . esc_html( $title ) . '</strong><br />' . esc_html( $file ) . '<br />';
	es_optimizer_images_render_links( $post->ID, $title, es_optimizer_autoload_to_string( wp_get_attachment_url( $post->ID ) ) );
	es_optimizer_render_row_toggle();
	echo '</td>';
	es_optimizer_render_list_cells(
		$columns,
		[
			/* translators: 1: Width, 2: Height. */
			'dimensions' => sprintf( __( '%1$s by %2$s pixels', 'enginescript-site-optimizer' ), number_format_i18n( $image['width'] ), number_format_i18n( $image['height'] ) ),
			'filesize'   => es_optimizer_autoload_format_bytes( $image['bytes'] ) . ', ' . es_optimizer_images_name_format( $image['mime'] ),
			'saving'     => es_optimizer_images_describe_saving( $image ),
			'reason'     => es_optimizer_images_describe_reasons( $image ),
		]
	);
	es_optimizer_images_render_parent( $post, $columns['attached'] ?? '' );
	echo '</tr>';
}

/**
 * Get the title of an entry, for the list.
 *
 * @since 2.8.0
 * @param WP_Post $post Entry.
 * @return string Text, never empty.
 */
function es_optimizer_images_get_title( WP_Post $post ): string {
	$title = wp_strip_all_tags( $post->post_title );

	/* translators: %d: Post ID. */
	return '' !== $title ? $title : sprintf( __( 'Without a title (ID %d)', 'enginescript-site-optimizer' ), $post->ID );
}

/**
 * Print the links to the entry of an image in the Media Library, and to its file.
 *
 * @since 2.8.0
 * @param int    $image_id ID of the image.
 * @param string $title    Its title.
 * @param string $file_url Address of its file, or an empty string for no link to it.
 */
function es_optimizer_images_render_links( int $image_id, string $title, string $file_url ): void {
	$links = [
		[ es_optimizer_autoload_to_string( get_edit_post_link( $image_id, 'raw' ) ), __( 'Edit', 'enginescript-site-optimizer' ) ],
		[ $file_url, __( 'View the file', 'enginescript-site-optimizer' ) ],
	];
	$texts = [];

	foreach ( $links as [ $url, $text ] ) {
		if ( '' !== $url ) {
			$texts[] = sprintf( '<a href="%1$s">%2$s<span class="screen-reader-text"> %3$s</span></a>', esc_url( $url ), esc_html( $text ), esc_html( $title ) );
		}
	}

	echo wp_kses_post( implode( ' | ', $texts ) );
}

/**
 * Print the cell with the post or page that an image was uploaded to.
 *
 * @since 2.8.0
 * @param WP_Post $post    Entry of the image.
 * @param string  $heading Column heading.
 */
function es_optimizer_images_render_parent( WP_Post $post, string $heading ): void {
	$parent = $post->post_parent > 0 ? get_post( $post->post_parent ) : null;
	$url    = $parent instanceof WP_Post ? es_optimizer_autoload_to_string( get_edit_post_link( $parent->ID, 'raw' ) ) : '';
	$text   = $parent instanceof WP_Post ? es_optimizer_images_get_title( $parent ) : __( 'No post or page', 'enginescript-site-optimizer' );

	printf( '<td class="column-attached" data-colname="%s">', esc_attr( $heading ) );

	if ( '' === $url ) {
		echo esc_html( $text ) . '</td>';

		return;
	}

	printf( '<a href="%1$s">%2$s</a></td>', esc_url( $url ), esc_html( $text ) );
}

/**
 * Get the name of an image format.
 *
 * @since 2.8.0
 * @param string $mime MIME type.
 * @return string Name.
 */
function es_optimizer_images_name_format( string $mime ): string {
	return ES_SITE_OPTIMIZER_IMAGES_FORMATS[ $mime ] ?? $mime;
}

/**
 * Format the file size that an image should have at most. It is an estimate, so it gets no decimals.
 *
 * @since 2.8.0
 * @param int $bytes Size in bytes.
 * @return string Size such as "337 KB".
 */
function es_optimizer_images_format_target( int $bytes ): string {
	return es_optimizer_autoload_to_string( size_format( $bytes, $bytes < 1048576 ? 0 : 1 ) );
}

/**
 * Describe how much smaller an image could be.
 *
 * @since 2.8.0
 * @param array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool} $image Image.
 * @return string Text.
 */
function es_optimizer_images_describe_saving( array $image ): string {
	$target = es_optimizer_images_get_target( $image );
	$saving = $image['bytes'] - $target;

	if ( $saving < 1024 ) {
		return __( 'Hardly any in file size', 'enginescript-site-optimizer' );
	}

	return sprintf(
		/* translators: 1: Size such as "4.2 MB", 2: Percentage, 3: Size such as "337 KB". */
		__( '%1$s (%2$s%%). It should have %3$s or less.', 'enginescript-site-optimizer' ),
		es_optimizer_autoload_format_bytes( $saving ),
		number_format_i18n( intdiv( 100 * $saving, max( 1, $image['bytes'] ) ) ),
		es_optimizer_images_format_target( $target )
	);
}

/**
 * Describe why an image is larger than it should be.
 *
 * @since 2.8.0
 * @param array{mime: string, width: int, height: int, bytes: int, is_large: bool, has_copy: bool} $image Image.
 * @return string Sentences.
 */
function es_optimizer_images_describe_reasons( array $image ): string {
	$texts = [
		/* translators: %s: Number of pixels. */
		'pixels'      => sprintf( __( 'More than %s pixels on a side.', 'enginescript-site-optimizer' ), number_format_i18n( ES_SITE_OPTIMIZER_IMAGES_SIDE ) ),
		/* translators: %s: Name of an image format, such as PNG. */
		'format'      => sprintf( __( 'WebP or AVIF needs much less than %s.', 'enginescript-site-optimizer' ), es_optimizer_images_name_format( $image['mime'] ) ),
		'compression' => __( 'It could be compressed more.', 'enginescript-site-optimizer' ),
	];

	return implode( ' ', array_intersect_key( $texts, array_flip( es_optimizer_images_get_reasons( $image ) ) ) );
}
