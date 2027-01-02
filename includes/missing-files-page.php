<?php
/**
 * The Missing Files page on the Media tab of Settings > Site Optimizer.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the address of the Missing Files page, with the given query arguments.
 *
 * @since 2.8.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_missing_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'missing',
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
function es_optimizer_missing_handle_request(): void {
	$redirect = es_optimizer_missing_process_request();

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
function es_optimizer_missing_process_request(): ?string {
	$action = es_optimizer_missing_read_action();

	if ( null === $action ) {
		return null;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to look for missing files.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_missing' );

	return match ( $action ) {
		'scan', 'scan_on' => es_optimizer_missing_page_url( [ 'es_notice' => es_optimizer_missing_scan( 'scan_on' === $action ) ] ),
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
function es_optimizer_missing_read_action(): ?string {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Only reads which button it was; the caller checks the nonce before it acts.
	if ( ! isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_missing_action'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		return null;
	}

	return is_string( $_POST['es_optimizer_missing_action'] ) ? sanitize_key( wp_unslash( $_POST['es_optimizer_missing_action'] ) ) : '';
	// phpcs:enable
}

/**
 * Get the help text of the page: what it does, its effect, and its performance.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_missing_get_help(): array {
	return [
		'summary'     => __( 'Find entries in the Media Library whose file is no longer on the server, so that visitors see a broken image or a dead link.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Looks for the file of each entry in the Media Library, and for the smaller versions that WordPress has made of it, such as its thumbnail. An entry whose address is on another server is counted, but not checked: some plugins move files to outside storage. Not checked: files that the Media Library does not know, entries in its trash, and files whose contents are damaged.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'It only reports, and never changes an entry or a file. It does not look for unused files, because nothing can tell safely that a file is not used.', 'enginescript-site-optimizer' ),
		'performance' => __( 'The check runs only when you start it, and visitors do not wait for it. Most sites need a few seconds. After 15 seconds it stops, and a button continues it. The result is kept until the next check, and is not loaded on other pages.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Render the Missing Files page.
 *
 * The settings page checks the capability before it prints any page.
 *
 * @since 2.8.0
 */
function es_optimizer_missing_render_tab(): void {
	$scan = es_optimizer_missing_get_scan();

	es_optimizer_uploads_render_notice( es_optimizer_images_describe_notice( es_optimizer_autoload_query_key( 'es_notice' ) ) );
	es_optimizer_render_tab_help( __( 'Missing Files', 'enginescript-site-optimizer' ), es_optimizer_missing_get_help() );
	es_optimizer_missing_render_scan_panel( $scan );

	if ( null === $scan ) {
		return;
	}

	if ( es_optimizer_missing_is_folder_gone( $scan ) ) {
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'At least half of the files are missing.', 'enginescript-site-optimizer' ) . '</strong> ' . esc_html__( 'Then the uploads folder itself is probably the problem: it was not copied in full when the site moved, or the server cannot reach it. Put the folder back from a backup or from the old server, and do not delete these entries.', 'enginescript-site-optimizer' ) . '</p></div>';
	}

	if ( $scan['files'] + $scan['sizes'] > 0 ) {
		es_optimizer_missing_render_lists( $scan );
	}
}

/**
 * Print what was checked last, and the button that starts a check.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, entries: int, elsewhere: int, gone: int, files: int, sizes: int, lists: array{files: array<string, int>, sizes: array<string, int>}}|null $scan Last check, if any.
 */
function es_optimizer_missing_render_scan_panel( ?array $scan ): void {
	echo '<div class="es-optimizer-scan">';

	foreach ( null === $scan ? [ __( 'The files of this site have not been checked yet.', 'enginescript-site-optimizer' ) ] : es_optimizer_missing_describe_scan( $scan ) as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}

	if ( null !== $scan && ! $scan['is_done'] ) {
		es_optimizer_missing_render_scan_button( 'scan_on', __( 'Continue the check', 'enginescript-site-optimizer' ) );
	}

	es_optimizer_missing_render_scan_button( 'scan', null === $scan ? __( 'Look for missing files', 'enginescript-site-optimizer' ) : __( 'Check again from the start', 'enginescript-site-optimizer' ) );
	echo '<span class="description">' . esc_html__( 'Each click works for about 15 seconds at most.', 'enginescript-site-optimizer' ) . '</span></div>';
}

/**
 * Print a one-button form that starts or continues a check.
 *
 * @since 2.8.0
 * @param string $action 'scan' or 'scan_on'.
 * @param string $label  Button text.
 */
function es_optimizer_missing_render_scan_button( string $action, string $label ): void {
	echo '<form method="post" action="' . esc_url( es_optimizer_missing_page_url() ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	wp_nonce_field( 'es_optimizer_missing' );
	echo '<input type="hidden" name="es_optimizer_missing_action" value="' . esc_attr( $action ) . '" />';
	submit_button( $label, 'secondary', '', false );
	echo '</form>';
}

/**
 * Describe a check.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, entries: int, elsewhere: int, gone: int, files: int, sizes: int, lists: array{files: array<string, int>, sizes: array<string, int>}} $scan Check.
 * @return array<int, string> Sentences, one per paragraph.
 */
function es_optimizer_missing_describe_scan( array $scan ): array {
	$lines = [
		sprintf(
			$scan['is_done']
				/* translators: 1: Date and time, 2: Number of Media Library entries, 3: Seconds. */
				? __( 'Checked %1$s. Media Library entries read: %2$s. Time: %3$s seconds.', 'enginescript-site-optimizer' )
				/* translators: 1: Date and time, 2: Number of Media Library entries, 3: Seconds. */
				: __( 'Not finished yet; stopped %1$s. Media Library entries read so far: %2$s. Time so far: %3$s seconds.', 'enginescript-site-optimizer' ),
			es_optimizer_autoload_format_time( $scan['time'] ),
			number_format_i18n( $scan['entries'] ),
			number_format_i18n( $scan['seconds'], 2 )
		),
		es_optimizer_missing_describe_counts( $scan ),
	];

	if ( $scan['elsewhere'] > 0 ) {
		/* translators: %s: Number of Media Library entries. */
		$lines[] = sprintf( _n( '%s entry has no file on this server, but an address on another one, such as outside storage or a CDN. It does not count as missing, and was not checked there.', '%s entries have no file on this server, but an address on another one, such as outside storage or a CDN. They do not count as missing, and were not checked there.', $scan['elsewhere'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['elsewhere'] ) );
	}

	return $lines;
}

/**
 * Describe how much a check found. The Overview says the same.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, entries: int, elsewhere: int, gone: int, files: int, sizes: int, lists: array{files: array<string, int>, sizes: array<string, int>}} $scan Check.
 * @return string Sentences.
 */
function es_optimizer_missing_describe_counts( array $scan ): string {
	$texts = [];

	if ( $scan['files'] > 0 ) {
		/* translators: %s: Number of files. */
		$texts[] = sprintf( _n( '%s file of the Media Library is missing.', '%s files of the Media Library are missing.', $scan['files'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['files'] ) );
	}

	if ( $scan['sizes'] > 0 ) {
		/* translators: %s: Number of files. */
		$texts[] = sprintf( _n( '%s file is there, but not all of its smaller versions.', '%s files are there, but not all of their smaller versions.', $scan['sizes'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['sizes'] ) );
	}

	return [] === $texts ? __( 'No file of the Media Library is missing.', 'enginescript-site-optimizer' ) : implode( ' ', $texts );
}

/**
 * Get the two lists of the page: their names, and what can be done about the entries on them.
 *
 * @since 2.8.0
 * @return array{files: array{label: string, about: string}, sizes: array{label: string, about: string}} Texts by list.
 */
function es_optimizer_missing_groups(): array {
	return [
		'files' => [
			'label' => __( 'File is missing', 'enginescript-site-optimizer' ),
			'about' => __( 'Where a page uses one of these, visitors see a broken image or a dead link. Put the file back in its place from a backup or from the old server. Without a copy of it, upload another file, choose it on the page, and then delete the old entry in the Media Library.', 'enginescript-site-optimizer' ),
		],
		'sizes' => [
			'label' => __( 'Smaller versions are missing', 'enginescript-site-optimizer' ),
			'about' => __( 'The file itself is there, but a browser that asks for one of the missing versions gets nothing, so some visitors see a broken image. WordPress can make these versions again from the file: with a plugin that regenerates thumbnails, or with the WP-CLI command "wp media regenerate --only-missing".', 'enginescript-site-optimizer' ),
		],
	];
}

/**
 * Print the links between the two lists, and the chosen one.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, after: int, is_done: bool, entries: int, elsewhere: int, gone: int, files: int, sizes: int, lists: array{files: array<string, int>, sizes: array<string, int>}} $scan Check that has found something.
 */
function es_optimizer_missing_render_lists( array $scan ): void {
	$groups = es_optimizer_missing_groups();
	$counts = [
		'files' => $scan['files'],
		'sizes' => $scan['sizes'],
	];
	$view   = 'sizes' === es_optimizer_core_read_view( $counts, array_keys( $counts ) ) ? 'sizes' : 'files';
	$links  = [];

	foreach ( $groups as $key => $texts ) {
		$links[ $key ] = [ es_optimizer_missing_page_url( [ 'view' => $key ] ), $texts['label'] . ' (' . number_format_i18n( $counts[ $key ] ) . ')' ];
	}

	es_optimizer_render_list_title( __( 'Media Library entries with missing files', 'enginescript-site-optimizer' ) );
	es_optimizer_render_link_row( __( 'Lists of entries', 'enginescript-site-optimizer' ), $links, $view );

	if ( 0 === $counts[ $view ] ) {
		echo '<p>' . esc_html__( 'Nothing of this kind was found.', 'enginescript-site-optimizer' ) . '</p>';

		return;
	}

	echo '<p>' . esc_html( $groups[ $view ]['about'] ) . '</p>';
	es_optimizer_missing_render_list( $view, array_values( $scan['lists'][ $view ] ), $counts[ $view ] );
}

/**
 * Print a page of a list.
 *
 * @since 2.8.0
 * @param string          $view  Key of the list.
 * @param array<int, int> $ids   IDs of the entries that the check has kept for it.
 * @param int             $count Number of entries that it has found.
 */
function es_optimizer_missing_render_list( string $view, array $ids, int $count ): void {
	$pages   = (int) ceil( count( $ids ) / ES_SITE_OPTIMIZER_IMAGES_PER_PAGE );
	$paged   = max( 1, min( es_optimizer_autoload_query_int( 'paged' ) ?? 1, $pages ) );
	$shown   = array_slice( $ids, ( $paged - 1 ) * ES_SITE_OPTIMIZER_IMAGES_PER_PAGE, ES_SITE_OPTIMIZER_IMAGES_PER_PAGE );
	$entries = es_optimizer_missing_read_again( $shown, $view );
	$solved  = count( $shown ) - count( $entries );
	$columns = es_optimizer_missing_columns();

	if ( $count > count( $ids ) ) {
		/* translators: 1: Number of entries kept, 2: Number of entries found. */
		echo '<p>' . esc_html( sprintf( __( 'This list keeps the first %1$s of the %2$s entries found. After you have dealt with these, check again for the others.', 'enginescript-site-optimizer' ), number_format_i18n( count( $ids ) ), number_format_i18n( $count ) ) ) . '</p>';
	}

	if ( $solved > 0 ) {
		/* translators: %s: Number of entries. */
		echo '<p>' . esc_html( sprintf( _n( '%s entry of this page of the list was deleted or put right since the check, so it is not shown.', '%s entries of this page of the list were deleted or put right since the check, so they are not shown.', $solved, 'enginescript-site-optimizer' ), number_format_i18n( $solved ) ) ) . '</p>';
	}

	if ( [] !== $entries ) {
		echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';
		es_optimizer_render_list_headings( $columns );
		echo '</tr></thead><tbody>';
		array_map( static fn ( array $entry ) => es_optimizer_missing_render_row( $entry['post'], $entry['judged'], $columns ), $entries );
		echo '</tbody></table>';
		echo '<p>' . esc_html__( '"Uploaded to" names the post or page in which the file was added; the check does not know where else it is used.', 'enginescript-site-optimizer' ) . '</p>';
	}

	es_optimizer_render_page_links( es_optimizer_missing_page_url( [ 'view' => $view ] ), $paged, $pages );
}

/**
 * Get the column headings of the lists.
 *
 * @since 2.8.0
 * @return array<string, string> Headings by column ID.
 */
function es_optimizer_missing_columns(): array {
	return [
		'file'     => __( 'Entry', 'enginescript-site-optimizer' ),
		'place'    => __( 'Where it belongs', 'enginescript-site-optimizer' ),
		'missing'  => __( 'What is missing', 'enginescript-site-optimizer' ),
		'uploaded' => __( 'Uploaded on', 'enginescript-site-optimizer' ),
		'attached' => __( 'Uploaded to', 'enginescript-site-optimizer' ),
	];
}

/**
 * Look for the files of listed entries again, so the ones that were dealt with since the check are not shown.
 *
 * @since 2.8.0
 * @param array<int, int> $ids  IDs of the entries.
 * @param string          $view Key of the list.
 * @return array<int, array{post: WP_Post, judged: array{state: string, path: string, versions: int, missing: array<int, string>, original: string}}> Entries that still belong to the list, in the same order.
 */
function es_optimizer_missing_read_again( array $ids, string $view ): array {
	$folder  = es_optimizer_autoload_to_string( wp_get_upload_dir()['basedir'] );
	$entries = [];

	foreach ( es_optimizer_images_read_posts( $ids ) as $post ) {
		$judged = es_optimizer_missing_judge( $post->ID, es_optimizer_images_read_entry( $post ), $folder );

		if ( $view === $judged['state'] ) {
			$entries[] = [
				'post'   => $post,
				'judged' => $judged,
			];
		}
	}

	return $entries;
}

/**
 * Print the row of an entry.
 *
 * @since 2.8.0
 * @param WP_Post                                                                                          $post    Entry in the Media Library.
 * @param array{state: string, path: string, versions: int, missing: array<int, string>, original: string} $judged  What the check knows about its file.
 * @param array<string, string>                                                                            $columns Column headings by ID.
 */
function es_optimizer_missing_render_row( WP_Post $post, array $judged, array $columns ): void {
	$title = es_optimizer_images_get_title( $post );

	echo '<tr><td class="column-file column-primary"><strong>' . esc_html( $title ) . '</strong><br />';
	es_optimizer_images_render_links( $post->ID, $title, 'files' === $judged['state'] ? '' : es_optimizer_autoload_to_string( wp_get_attachment_url( $post->ID ) ) );
	es_optimizer_render_row_toggle();
	echo '</td>';
	es_optimizer_render_list_cells(
		$columns,
		[
			'place'    => es_optimizer_missing_get_place( $judged['path'], es_optimizer_autoload_to_string( get_post_meta( $post->ID, '_wp_attached_file', true ) ) ),
			'missing'  => es_optimizer_missing_describe_entry( $judged ),
			'uploaded' => substr( $post->post_date, 0, 10 ),
		]
	);
	es_optimizer_images_render_parent( $post, $columns['attached'] ?? '' );
	echo '</tr>';
}

/**
 * Get the place where the file of an entry should be, as somebody who puts it back needs it.
 *
 * @since 2.8.0
 * @param string $path Full path, or an empty string.
 * @param string $file File below the uploads folder, as WordPress has stored it.
 * @return string Path below WordPress's own folder, or below the uploads folder when that one is somewhere else.
 */
function es_optimizer_missing_get_place( string $path, string $file ): string {
	$base = es_optimizer_autoload_constant( 'ABSPATH' );

	return match ( true ) {
		'' === $file => __( 'Unknown: WordPress has no file name for this entry.', 'enginescript-site-optimizer' ),
		str_starts_with( $path, $base ) => substr( $path, strlen( $base ) ),
		default => $file,
	};
}

/**
 * Describe what is missing of an entry, and what is still there.
 *
 * @since 2.8.0
 * @param array{state: string, path: string, versions: int, missing: array<int, string>, original: string} $judged What the check knows about its file.
 * @return string Sentences.
 */
function es_optimizer_missing_describe_entry( array $judged ): string {
	$missing = count( $judged['missing'] );

	if ( 'sizes' === $judged['state'] ) {
		return sprintf(
			/* translators: 1: Number of missing versions, 2: Number of all versions, 3: List of sizes such as "300x200, 768x512". */
			_n( '%1$s of %2$s smaller version: %3$s', '%1$s of %2$s smaller versions: %3$s', $judged['versions'], 'enginescript-site-optimizer' ),
			number_format_i18n( $missing ),
			number_format_i18n( $judged['versions'] ),
			implode( ', ', array_map( es_optimizer_missing_get_size( ... ), $judged['missing'] ) )
		);
	}

	$texts = [ __( 'The file itself.', 'enginescript-site-optimizer' ) ];
	$left  = $judged['versions'] - $missing;

	if ( '' !== $judged['original'] ) {
		/* translators: %s: File name. */
		$texts[] = sprintf( __( 'The original upload is still there: %s.', 'enginescript-site-optimizer' ), $judged['original'] );
	}

	if ( $left > 0 ) {
		/* translators: %s: Number of smaller versions. */
		$texts[] = sprintf( _n( '%s smaller version is still there.', '%s smaller versions are still there.', $left, 'enginescript-site-optimizer' ), number_format_i18n( $left ) );
	}

	return implode( ' ', $texts );
}

/**
 * Get the size of a smaller version from its file name.
 *
 * @since 2.8.0
 * @param string $name File name, such as "photo-300x200.jpg".
 * @return string Size such as "300x200", or the whole name when it holds none.
 */
function es_optimizer_missing_get_size( string $name ): string {
	return 1 === preg_match( '/-(\d+x\d+)\.\w+$/', $name, $matches ) ? $matches[1] : $name;
}
