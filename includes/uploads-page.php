<?php
/**
 * The Uploads Scan page on the Security tab of Settings > Site Optimizer.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Files on one page of a list.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_UPLOADS_PER_PAGE = 100;

/**
 * Bytes of a file that its preview shows.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_UPLOADS_PREVIEW_BYTES = 20000;

/**
 * Get the address of the Uploads Scan page, with the given query arguments.
 *
 * @since 2.8.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_uploads_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'uploads',
			],
			$args
		),
		admin_url( 'options-general.php' )
	);
}

/**
 * Handle a submitted Uploads Scan action, then redirect back with its result. The confirmation is not a redirect.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect must end the request.
 */
function es_optimizer_uploads_handle_request(): void {
	$redirect = es_optimizer_uploads_process_request();

	if ( null !== $redirect ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Check and apply a submitted Uploads Scan action.
 *
 * @since 2.8.0
 * @return string|null Address to redirect to with the result, or null when nothing was submitted or the page asks before it deletes.
 */
function es_optimizer_uploads_process_request(): ?string {
	if ( ! es_optimizer_uploads_is_submission() ) {
		return null;
	}

	if ( ! current_user_can( 'manage_options' ) || ! es_optimizer_uploads_available() ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to scan the uploads folder.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_uploads' );

	$submission = es_optimizer_uploads_read_submission();

	return match ( $submission['action'] ) {
		'scan', 'scan_on' => es_optimizer_uploads_scan_url( 'scan_on' === $submission['action'], $submission['view'] ),
		'delete' => es_optimizer_uploads_before_delete( $submission ),
		'delete_confirmed' => es_optimizer_uploads_before_delete( $submission ) ?? ( $submission['confirm'] ? es_optimizer_uploads_delete_url( $submission ) : null ),
		default => es_optimizer_autoload_unknown_action(),
	};
}

/**
 * Check whether the request submits an Uploads Scan form.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only the request method and whether the form's action field is present.
 * @return bool Whether an Uploads Scan form was posted.
 */
function es_optimizer_uploads_is_submission(): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detects the form; the caller checks the nonce before reading it.
	return isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_uploads_action'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
}

/**
 * Read the submitted action. Called only after the capability and nonce checks.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the submitted form.
 * @return array{action: string, ids: array<int, string>, view: string, confirm: bool} The action key, the IDs of the selected files, the list shown, and whether the deletion was confirmed.
 */
function es_optimizer_uploads_read_submission(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller has checked the nonce.
	$action  = isset( $_POST['es_optimizer_uploads_action'] ) && is_string( $_POST['es_optimizer_uploads_action'] ) ? sanitize_key( wp_unslash( $_POST['es_optimizer_uploads_action'] ) ) : '';
	$view    = isset( $_POST['es_view'] ) && is_string( $_POST['es_view'] ) ? sanitize_key( wp_unslash( $_POST['es_view'] ) ) : '';
	$ids     = isset( $_POST['file_ids'] ) && is_array( $_POST['file_ids'] ) ? array_map( sanitize_key( ... ), array_filter( wp_unslash( $_POST['file_ids'] ), is_string( ... ) ) ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_key() is applied to each entry.
	$confirm = isset( $_POST['confirm_delete'] ) && '1' === $_POST['confirm_delete'];
	// phpcs:enable

	return [
		'action'  => $action,
		'ids'     => array_values( $ids ),
		'view'    => array_key_exists( $view, es_optimizer_uploads_groups() ) ? $view : 'server',
		'confirm' => $confirm,
	];
}

/**
 * Scan, and build the address that shows how far it got.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether to go on is the user's choice, not a mode.
 * @param bool   $go_on Whether to go on with the last scan.
 * @param string $view  List shown.
 * @return string Admin URL.
 */
function es_optimizer_uploads_scan_url( bool $go_on, string $view ): string {
	return es_optimizer_uploads_page_url(
		[
			'view'      => $view,
			'es_notice' => es_optimizer_uploads_scan_notice( es_optimizer_uploads_scan( $go_on ) ),
		]
	);
}

/**
 * Get the notice for how far a scan got.
 *
 * @since 2.8.0
 * @param bool|null $finished Whether the scan is finished, or null when it failed.
 * @return string Notice code.
 */
function es_optimizer_uploads_scan_notice( ?bool $finished ): string {
	return match ( $finished ) {
		true => 'scanned',
		false => 'scan_paused',
		null => 'scan_failed',
	};
}

/**
 * Decide what follows on the button that deletes the selected files: the page asks first.
 *
 * Nothing is deleted here. The confirmation posts the action 'delete_confirmed'.
 *
 * @since 2.8.0
 * @param array{action: string, ids: array<int, string>, view: string, confirm: bool} $submission Submitted form.
 * @return string|null Null to show the confirmation, or the address that says that no listed file was selected.
 */
function es_optimizer_uploads_before_delete( array $submission ): ?string {
	$picked = es_optimizer_uploads_pick( $submission['ids'], es_optimizer_uploads_get_scan()['found'] ?? [] );

	return [] !== $picked['files'] ? null : es_optimizer_uploads_result_url(
		$submission['view'],
		[
			'changed' => 0,
			'skipped' => [ 'unlisted' => $picked['unknown'] ],
		]
	);
}

/**
 * Delete the selected files, and build the address that shows the result.
 *
 * @since 2.8.0
 * @param array{action: string, ids: array<int, string>, view: string, confirm: bool} $submission Submitted form.
 * @return string Admin URL.
 */
function es_optimizer_uploads_delete_url( array $submission ): string {
	return es_optimizer_uploads_result_url( $submission['view'], es_optimizer_uploads_delete( $submission['ids'] ) );
}

/**
 * Build the address that shows the result of a deletion.
 *
 * @since 2.8.0
 * @param string                                           $view   List shown.
 * @param array{changed: int, skipped: array<string, int>} $result Number of files deleted, and the number skipped for each reason.
 * @return string Admin URL.
 */
function es_optimizer_uploads_result_url( string $view, array $result ): string {
	$args = [
		'view'       => $view,
		'es_changed' => $result['changed'],
	];

	foreach ( $result['skipped'] as $reason => $count ) {
		$args[ 'es_skipped_' . $reason ] = $count;
	}

	return es_optimizer_uploads_page_url( $args );
}

/**
 * Get the lists: their names, and what is on them.
 *
 * @since 2.8.0
 * @return array<string, array{label: string, about: string}> Lists by group.
 */
function es_optimizer_uploads_groups(): array {
	return [
		'server'   => [
			'label' => __( 'Can run on the server', 'enginescript-site-optimizer' ),
			'about' => __( 'Files with program code for the server, such as PHP. WordPress puts none into the uploads folder, so look at each one. A few plugins do keep PHP files there, such as templates and cached pages.', 'enginescript-site-optimizer' ),
		],
		'hidden'   => [
			'label' => __( 'Disguised', 'enginescript-site-optimizer' ),
			'about' => __( 'Files that are not what they look like: PHP code in an image or a text file, a name with two endings such as photo.php.jpg, a name with invisible characters, or a link to another place on the server. Text files with examples of PHP code are listed too.', 'enginescript-site-optimizer' ),
		],
		'rules'    => [
			'label' => __( 'Changes server rules', 'enginescript-site-optimizer' ),
			'about' => __( 'Files that change how the web server or PHP treats a folder. Cache, image, and security plugins add some. A harmful one can make the server run images as code. An .htaccess file that only denies access is not listed.', 'enginescript-site-optimizer' ),
		],
		'visitors' => [
			'label' => __( 'Risky for visitors', 'enginescript-site-optimizer' ),
			'about' => __( 'Web pages, scripts, SVG images with scripts, and programs. Someone who gets such a file into your site can use your address to deceive visitors. They are normal when you offer them as downloads, or when a page builder, a course, or a cache plugin made them.', 'enginescript-site-optimizer' ),
		],
		'private'  => [
			'label' => __( 'Should not be public', 'enginescript-site-optimizer' ),
			'about' => __( 'Copies of the database, backups, logs, settings, and keys. Anyone who knows or guesses the address may be able to download them. Move the ones you need out of the uploads folder, and delete the others.', 'enginescript-site-optimizer' ),
		],
	];
}

/**
 * Get the text for the reason why a file is listed.
 *
 * @since 2.8.0
 * @param string $reason Reason.
 * @return string Text.
 */
function es_optimizer_uploads_reason_label( string $reason ): string {
	return match ( $reason ) {
		'server_code' => __( 'Program code for the server', 'enginescript-site-optimizer' ),
		'link' => __( 'A link to another place on the server', 'enginescript-site-optimizer' ),
		'odd_name' => __( 'The name hides its ending or has invisible characters', 'enginescript-site-optimizer' ),
		'double_ending' => __( 'Two endings, one of them for program code', 'enginescript-site-optimizer' ),
		'code' => __( 'PHP code in a file of another type', 'enginescript-site-optimizer' ),
		'rules' => __( 'Rules for the server', 'enginescript-site-optimizer' ),
		'svg_script' => __( 'An SVG image with a script', 'enginescript-site-optimizer' ),
		'private_key' => __( 'A private key', 'enginescript-site-optimizer' ),
		'private' => __( 'A backup, database copy, log, or settings file', 'enginescript-site-optimizer' ),
		default => __( 'A web page, script, or program', 'enginescript-site-optimizer' ),
	};
}

/**
 * Get the message for a reason a file was skipped.
 *
 * @since 2.8.0
 * @param string $reason Reason code.
 * @param int    $count  Number of files.
 * @return string Message.
 */
function es_optimizer_uploads_get_skip_message( string $reason, int $count ): string {
	$message = match ( $reason ) {
		/* translators: %d: Number of files. */
		'changed_since' => _n( '%d file was not deleted: it is gone or has changed since the scan. Scan again and look at it first.', '%d files were not deleted: they are gone or have changed since the scan. Scan again and look at them first.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of files. */
		'failed' => _n( '%d file could not be deleted: the server does not let WordPress remove it. Delete it over SFTP or SSH, or ask your host.', '%d files could not be deleted: the server does not let WordPress remove them. Delete them over SFTP or SSH, or ask your host.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of entries. */
		default => _n( '%d entry was skipped: it is not on the list of the last scan, or it was over the limit of 100 files.', '%d entries were skipped: they are not on the list of the last scan, or they were over the limit of 100 files.', $count, 'enginescript-site-optimizer' ),
	};

	return sprintf( $message, $count );
}

/**
 * Turn the redirect's query arguments into the lines of a notice.
 *
 * @since 2.8.0
 * @return array{lines: array<int, string>, type: string}|null Lines and type, or null when the page was not reached by a redirect.
 */
function es_optimizer_uploads_get_result_lines(): ?array {
	$notice = es_optimizer_autoload_query_key( 'es_notice' );

	return '' === $notice ? es_optimizer_uploads_get_deletion_lines() : [
		'lines' => [
			match ( $notice ) {
				'scanned' => __( 'The uploads folder was scanned.', 'enginescript-site-optimizer' ),
				'scan_paused' => __( 'The scan is not finished: it stopped to keep the request short. Continue it below.', 'enginescript-site-optimizer' ),
				default => __( 'The uploads folder could not be scanned, or the result could not be kept. Try again.', 'enginescript-site-optimizer' ),
			},
		],
		'type'  => match ( $notice ) {
			'scanned' => 'success',
			'scan_paused' => 'info',
			default => 'error',
		},
	];
}

/**
 * Turn the query arguments with the result of a deletion into the lines of a notice.
 *
 * @since 2.8.0
 * @return array{lines: array<int, string>, type: string}|null Lines and type, or null when the address has no result.
 */
function es_optimizer_uploads_get_deletion_lines(): ?array {
	$changed = es_optimizer_autoload_query_int( 'es_changed' );

	if ( null === $changed ) {
		return null;
	}

	/* translators: %d: Number of files. */
	$lines = $changed > 0 ? [ sprintf( _n( '%d file was deleted permanently.', '%d files were deleted permanently.', $changed, 'enginescript-site-optimizer' ), $changed ) ] : [];

	foreach ( [ 'unlisted', 'changed_since', 'failed' ] as $reason ) {
		$count = es_optimizer_autoload_query_int( 'es_skipped_' . $reason ) ?? 0;

		if ( $count > 0 ) {
			$lines[] = es_optimizer_uploads_get_skip_message( $reason, $count );
		}
	}

	return [
		'lines' => [] === $lines ? [ __( 'Nothing was selected, so nothing was deleted.', 'enginescript-site-optimizer' ) ] : $lines,
		'type'  => 0 === $changed || count( $lines ) > 1 ? 'warning' : 'success',
	];
}

/**
 * Get the help text of the page: what it does, its effect, and its performance.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_uploads_get_help(): array {
	return [
		'summary'     => __( 'Find files in the uploads folder that do not belong there, look at them, and delete them.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Looks for files that can run on the server, files that hide what they are, files that change how the server works, files that can harm visitors, and files that should not be public. It checks every name, and reads the first and last 64 KB of most files to find PHP code in images and scripts in SVG files. A listed file is not proven to be harmful: some plugins keep such files there. An empty list does not prove that the site is clean: only the uploads folder is scanned, and code in the middle of a large file is not seen. Files that only protect a folder, such as an index.php without code, are left out.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'Scanning changes nothing. Deleting a file removes it from the server for good: it does not go to a trash, and only a backup can bring it back. Only files from the last scan can be deleted, and only while they are unchanged. When you delete a link, the file it leads to stays. The search link opens Google in a new tab and sends it the name of the file; nothing is sent before you click it.', 'enginescript-site-optimizer' ),
		'performance' => __( 'The scan runs only when you start it, and visitors do not wait for it. Each click scans for up to 15 seconds; with very many files the scan then stops, and a button continues it. The result is kept for a day.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Render the Uploads Scan page.
 *
 * The settings page checks the capability before it prints any page.
 *
 * @since 2.8.0
 */
function es_optimizer_uploads_render_tab(): void {
	$scan      = es_optimizer_uploads_get_scan();
	$found     = $scan['found'] ?? [];
	$selection = es_optimizer_uploads_read_selection( $found );
	$preview   = $found[ es_optimizer_autoload_query_key( 'es_file' ) ] ?? null;
	$view      = es_optimizer_uploads_read_view();

	es_optimizer_uploads_render_notice( es_optimizer_uploads_get_result_lines() );
	es_optimizer_render_tab_help( __( 'Uploads Scan', 'enginescript-site-optimizer' ), es_optimizer_uploads_get_help() );

	if ( [] !== $selection['files'] ) {
		es_optimizer_uploads_render_confirmation( $selection );

		return;
	}

	if ( null !== $preview ) {
		es_optimizer_uploads_render_preview( $preview );

		return;
	}

	es_optimizer_uploads_render_scan_panel( $scan, $view['view'] );

	if ( null !== $scan ) {
		es_optimizer_uploads_render_list( $scan, $view );
	}
}

/**
 * Print the result of the last action.
 *
 * @since 2.8.0
 * @param array{lines: array<int, string>, type: string}|null $result Lines and type, or null when there is no result.
 */
function es_optimizer_uploads_render_notice( ?array $result ): void {
	if ( null === $result ) {
		return;
	}

	echo '<div class="notice notice-' . esc_attr( $result['type'] ) . '">';

	foreach ( $result['lines'] as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}

	echo '</div>';
}

/**
 * Read which list and which page of it is shown.
 *
 * @since 2.8.0
 * @return array{view: string, paged: int} View parameters.
 */
function es_optimizer_uploads_read_view(): array {
	$view = es_optimizer_autoload_query_key( 'view' );

	return [
		'view'  => array_key_exists( $view, es_optimizer_uploads_groups() ) ? $view : 'server',
		'paged' => max( 1, es_optimizer_autoload_query_int( 'paged' ) ?? 1 ),
	];
}

/**
 * Read the files whose deletion waits for a confirmation.
 *
 * The form that selects them posts to this page, which answers with the confirmation.
 *
 * @since 2.8.0
 * @param array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> $found Files that the last scan listed.
 * @return array{files: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>, view: string, refused: bool} The files, the list they are on, and whether a deletion was just refused; no files when the page was reached in another way.
 */
function es_optimizer_uploads_read_selection( array $found ): array {
	$selection = [
		'files'   => [],
		'view'    => 'server',
		'refused' => false,
	];

	if ( ! es_optimizer_uploads_is_submission() ) {
		return $selection;
	}

	check_admin_referer( 'es_optimizer_uploads' );

	$submission = es_optimizer_uploads_read_submission();

	if ( ! in_array( $submission['action'], [ 'delete', 'delete_confirmed' ], true ) ) {
		return $selection;
	}

	return [
		'files'   => es_optimizer_uploads_pick( $submission['ids'], $found )['files'],
		'view'    => $submission['view'],
		'refused' => 'delete_confirmed' === $submission['action'],
	];
}

/**
 * Print what was scanned last, and the button that scans.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>}|null $scan Last scan, if any.
 * @param string                                                                                                                                                                                                                                                                                                   $view List shown.
 */
function es_optimizer_uploads_render_scan_panel( ?array $scan, string $view ): void {
	$problem = es_optimizer_uploads_problem_message( es_optimizer_uploads_folder()['problem'] );

	echo '<div class="es-optimizer-scan">';

	if ( '' !== $problem ) {
		echo '<p>' . esc_html( $problem ) . '</p></div>';

		return;
	}

	if ( null === $scan ) {
		echo '<p>' . esc_html__( 'The uploads folder has not been scanned yet.', 'enginescript-site-optimizer' ) . '</p>';
		es_optimizer_uploads_render_scan_button( 'scan', __( 'Scan the uploads folder', 'enginescript-site-optimizer' ), $view );
		es_optimizer_uploads_render_scan_note();
		echo '</div>';

		return;
	}

	foreach ( es_optimizer_uploads_describe_scan( $scan ) as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}

	if ( [] !== $scan['pending'] ) {
		es_optimizer_uploads_render_scan_button( 'scan_on', __( 'Continue the scan', 'enginescript-site-optimizer' ), $view );
	}

	es_optimizer_uploads_render_scan_button( 'scan', __( 'Scan again from the start', 'enginescript-site-optimizer' ), $view );
	es_optimizer_uploads_render_scan_note();
	echo '</div>';
}

/**
 * Print the note beside the scan buttons that says how long a click takes.
 *
 * @since 2.8.0
 */
function es_optimizer_uploads_render_scan_note(): void {
	echo '<span class="description">' . esc_html__( 'Each click scans for up to 15 seconds.', 'enginescript-site-optimizer' ) . '</span>';
}

/**
 * Say why the uploads folder cannot be scanned.
 *
 * @since 2.8.0
 * @param string $problem Problem, or an empty string.
 * @return string Message, or an empty string when there is no problem.
 */
function es_optimizer_uploads_problem_message( string $problem ): string {
	return match ( $problem ) {
		'' => '',
		'remote' => __( 'This site keeps its uploads on another service, not on this server, so they cannot be scanned here.', 'enginescript-site-optimizer' ),
		'holds_site' => __( 'The uploads folder of this site also holds WordPress or its plugins, whose PHP files belong there. It cannot be scanned.', 'enginescript-site-optimizer' ),
		default => __( 'The uploads folder does not exist or cannot be read.', 'enginescript-site-optimizer' ),
	};
}

/**
 * Describe a scan.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan.
 * @return array<int, string> Sentences, one per paragraph.
 */
function es_optimizer_uploads_describe_scan( array $scan ): array {
	$lines = [
		sprintf(
			[] === $scan['pending']
				/* translators: 1: Date and time, 2: Number of files, 3: Number of folders, 4: Number of files listed, 5: Seconds. */
				? __( 'Scanned %1$s. Files checked: %2$s, in %3$s folders. Files listed: %4$s. Time: %5$s seconds.', 'enginescript-site-optimizer' )
				/* translators: 1: Date and time, 2: Number of files, 3: Number of folders, 4: Number of files listed, 5: Seconds. */
				: __( 'Not finished yet; stopped %1$s. Files checked so far: %2$s, in %3$s folders. Files listed so far: %4$s. Time so far: %5$s seconds.', 'enginescript-site-optimizer' ),
			es_optimizer_autoload_format_time( $scan['time'] ),
			number_format_i18n( $scan['files'] ),
			number_format_i18n( $scan['folders'] ),
			number_format_i18n( array_sum( $scan['counts'] ) ),
			number_format_i18n( $scan['seconds'], 2 )
		),
	];

	if ( $scan['unread'] > 0 ) {
		/* translators: %s: Number of files and folders. */
		$lines[] = sprintf( _n( '%s file or folder could not be read, so it was not checked, or only by its name.', '%s files or folders could not be read, so they were not checked, or only by their names.', $scan['unread'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['unread'] ) );
	}

	if ( $scan['links'] > 0 ) {
		/* translators: %s: Number of linked folders. */
		$lines[] = sprintf( _n( '%s linked folder was not scanned, because it leads to another place on the server.', '%s linked folders were not scanned, because they lead to other places on the server.', $scan['links'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['links'] ) );
	}

	if ( is_multisite() ) {
		$lines[] = __( 'The scan covers the uploads of this site only. Each site of the network has its own page.', 'enginescript-site-optimizer' );
	}

	return $lines;
}

/**
 * Print a one-button form that starts or continues a scan.
 *
 * @since 2.8.0
 * @param string $action 'scan' or 'scan_on'.
 * @param string $label  Button text.
 * @param string $view   List shown.
 */
function es_optimizer_uploads_render_scan_button( string $action, string $label, string $view ): void {
	echo '<form method="post" action="' . esc_url( es_optimizer_uploads_page_url() ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	wp_nonce_field( 'es_optimizer_uploads' );
	echo '<input type="hidden" name="es_optimizer_uploads_action" value="' . esc_attr( $action ) . '" />';
	echo '<input type="hidden" name="es_view" value="' . esc_attr( $view ) . '" />';
	submit_button( $label, 'secondary', '', false );
	echo '</form>';
}

/**
 * Get the columns of a list, after its checkbox column.
 *
 * @since 2.8.0
 * @return array<string, string> Column headings, keyed by column ID.
 */
function es_optimizer_uploads_columns(): array {
	return [
		'file'     => __( 'File', 'enginescript-site-optimizer' ),
		'reason'   => __( 'Why it is listed', 'enginescript-site-optimizer' ),
		'size'     => __( 'Size', 'enginescript-site-optimizer' ),
		'uploaded' => __( 'Uploaded', 'enginescript-site-optimizer' ),
		'modified' => __( 'Modified', 'enginescript-site-optimizer' ),
		'changed'  => __( 'Changed on disk', 'enginescript-site-optimizer' ),
	];
}

/**
 * Print the links between the lists, and the list shown.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Last scan.
 * @param array{view: string, paged: int}                                                                                                                                                                                                                                                                     $view View parameters.
 */
function es_optimizer_uploads_render_list( array $scan, array $view ): void {
	$groups = es_optimizer_uploads_groups();
	$group  = $view['view'];
	$count  = $scan['counts'][ $group ] ?? 0;
	$files  = es_optimizer_uploads_sort( array_filter( $scan['found'], static fn ( array $file ): bool => $file['group'] === $group ) );
	$pages  = max( 1, (int) ceil( count( $files ) / ES_SITE_OPTIMIZER_UPLOADS_PER_PAGE ) );
	$paged  = min( $view['paged'], $pages );
	$shown  = array_slice( $files, ( $paged - 1 ) * ES_SITE_OPTIMIZER_UPLOADS_PER_PAGE, ES_SITE_OPTIMIZER_UPLOADS_PER_PAGE );
	$links  = [];

	foreach ( $groups as $key => $texts ) {
		$links[ $key ] = [ es_optimizer_uploads_page_url( [ 'view' => $key ] ), $texts['label'] . ' (' . number_format_i18n( $scan['counts'][ $key ] ?? 0 ) . ')' ];
	}

	es_optimizer_render_list_title( __( 'Listed files', 'enginescript-site-optimizer' ) );
	es_optimizer_render_link_row( __( 'File lists', 'enginescript-site-optimizer' ), $links, $group );
	echo '<p>' . esc_html( $groups[ $group ]['about'] ) . '</p>';

	if ( $count > count( $files ) ) {
		/* translators: 1: Number of files kept, 2: Number of files found. */
		echo '<p>' . esc_html( sprintf( __( 'This list keeps %1$s of the %2$s files found. After you have dealt with these, scan again for the others.', 'enginescript-site-optimizer' ), number_format_i18n( count( $files ) ), number_format_i18n( $count ) ) ) . '</p>';
	}

	es_optimizer_uploads_render_list_form( $shown, $group );
	echo '<p>' . esc_html__( '"Uploaded" comes from the Media Library; a dash means that the file is not in it. "Modified" is stored with the file, and whoever writes a file can set it to any date. "Changed on disk" is set by the server when the file is written, renamed, or moved here, so it is harder to fake. Servers do not tell PHP when a file was created.', 'enginescript-site-optimizer' ) . '</p>';
	es_optimizer_render_page_links( es_optimizer_uploads_page_url( [ 'view' => $group ] ), $paged, $pages );
}

/**
 * Sort files: the ones that changed on the disk last come first.
 *
 * @since 2.8.0
 * @param array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> $files Files by ID.
 * @return array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> Files by ID, in their new order.
 */
function es_optimizer_uploads_sort( array $files ): array {
	uasort( $files, static fn ( array $first, array $second ): int => [ $second['changed'], $first['path'] ] <=> [ $first['changed'], $second['path'] ] );

	return $files;
}

/**
 * Print the form with a list of files and its buttons.
 *
 * @since 2.8.0
 * @param array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> $files Files by ID.
 * @param string                                                                                                                    $group Group shown.
 */
function es_optimizer_uploads_render_list_form( array $files, string $group ): void {
	$label = __( 'Delete the selected files', 'enginescript-site-optimizer' );
	?>
	<form method="post" action="<?php echo esc_url( es_optimizer_uploads_page_url( [ 'view' => $group ] ) ); /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */ ?>">
		<?php wp_nonce_field( 'es_optimizer_uploads' ); ?>
		<input type="hidden" name="es_optimizer_uploads_action" value="delete" />
		<input type="hidden" name="es_view" value="<?php echo esc_attr( $group ); ?>" />
		<?php
		if ( [] !== $files ) {
			es_optimizer_render_top_button( $label, 'secondary' );
		}
		?>
		<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title">
			<thead>
				<tr>
					<td class="manage-column column-cb check-column">
						<input id="es-optimizer-uploads-select-all" type="checkbox" />
						<label for="es-optimizer-uploads-select-all"><span class="screen-reader-text"><?php esc_html_e( 'Select all files on this page', 'enginescript-site-optimizer' ); ?></span></label>
					</td>
					<?php es_optimizer_render_list_headings( es_optimizer_uploads_columns() ); ?>
				</tr>
			</thead>
			<tbody>
				<?php
				if ( [] === $files ) {
					es_optimizer_render_empty_row( es_optimizer_uploads_columns(), __( 'No files of this kind were found.', 'enginescript-site-optimizer' ) );
				}

				es_optimizer_uploads_render_rows( $files, true );
				?>
			</tbody>
		</table>
		<?php
		if ( [] !== $files ) {
			echo '<p>';
			submit_button( $label, 'secondary', '', false );
			echo '</p>';
		}
		?>
	</form>
	<?php
}

/**
 * Print the rows of a list of files.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") The confirmation shows the same rows without checkboxes.
 * @param array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> $files      Files by ID.
 * @param bool                                                                                                                      $selectable Whether each row starts with a checkbox.
 */
function es_optimizer_uploads_render_rows( array $files, bool $selectable ): void {
	$library = es_optimizer_uploads_get_library( array_column( $files, 'path' ) );

	foreach ( $files as $file_id => $file ) {
		$name     = es_optimizer_uploads_show_name( basename( $file['path'] ) );
		$field_id = 'es-optimizer-upload-' . $file_id;

		echo '<tr>';

		if ( $selectable ) {
			echo '<th scope="row" class="check-column"><input id="' . esc_attr( $field_id ) . '" type="checkbox" name="file_ids[]" value="' . esc_attr( (string) $file_id ) . '" />';
			/* translators: %s: File name. */
			echo '<label for="' . esc_attr( $field_id ) . '"><span class="screen-reader-text">' . esc_html( sprintf( __( 'Select the file %s', 'enginescript-site-optimizer' ), $name ) ) . '</span></label></th>'; /* nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string */
		}

		es_optimizer_uploads_render_name_cell( $file['path'], $name, es_optimizer_uploads_page_url( [ 'es_file' => $file_id ] ) );
		es_optimizer_render_list_cells(
			es_optimizer_uploads_columns(),
			[
				'reason'   => es_optimizer_uploads_reason_label( $file['reason'] ),
				'size'     => es_optimizer_autoload_format_bytes( $file['size'] ),
				'uploaded' => $library[ $file['path'] ] ?? '–',
				'modified' => es_optimizer_autoload_format_time( $file['modified'] ),
				'changed'  => es_optimizer_autoload_format_time( $file['changed'] ),
			]
		);
		echo '</tr>';
	}
}

/**
 * Print the cell with the name of a file, its folder, and its links.
 *
 * @since 2.8.0
 * @param string $path Path in the folder that was scanned.
 * @param string $name File name, ready to show.
 * @param string $url  Address that shows the contents, or an empty string when there are none.
 */
function es_optimizer_uploads_render_name_cell( string $path, string $name, string $url ): void {
	$folder = dirname( $path );

	echo '<td class="column-file column-primary"><strong>' . esc_html( $name ) . '</strong>';
	echo '<br /><code>' . esc_html( '.' === $folder ? '/' : '/' . es_optimizer_uploads_show_name( $folder ) . '/' ) . '</code><br />';

	if ( '' !== $url ) {
		printf(
			'<a href="%1$s">%2$s<span class="screen-reader-text"> %3$s</span></a> | ',
			esc_url( $url ),
			esc_html__( 'View contents', 'enginescript-site-optimizer' ),
			esc_html( $name )
		);
	}

	es_optimizer_uploads_render_search_link( $name );
	es_optimizer_render_row_toggle();
	echo '</td>';
}

/**
 * Print the link that searches the web for the name of a file or a plugin.
 *
 * @since 2.8.0
 * @param string $name Name, ready to show.
 * @param string $more Words to search for beside the name, after a space.
 */
function es_optimizer_uploads_render_search_link( string $name, string $more = '' ): void {
	printf(
		'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text"> %3$s %4$s</span></a>',
		esc_url( 'https://www.google.com/search?q=' . rawurlencode( '"' . $name . '"' . $more ) ),
		esc_html__( 'Search on Google', 'enginescript-site-optimizer' ),
		esc_html( $name ),
		/* translators: Hidden accessibility text. */
		esc_html__( '(opens in a new tab)', 'enginescript-site-optimizer' )
	);
}

/**
 * Make a file name safe to read: characters that cannot be seen, or that turn the text around, are written as codes.
 *
 * @since 2.8.0
 * @param string $name File name or path.
 * @return string Name in UTF-8.
 */
function es_optimizer_uploads_show_name( string $name ): string {
	$to_codes = static fn ( array $found ): string => '\\x' . implode( '\\x', str_split( strtoupper( bin2hex( es_optimizer_autoload_to_string( $found[0] ?? '' ) ) ), 2 ) );
	$pattern  = 1 === preg_match( '//u', $name ) ? '/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]| (?= *\z)/u' : '/[^\x20-\x7E]| (?= *\z)/';

	return (string) preg_replace_callback( $pattern, $to_codes, $name );
}

/**
 * Look up which files are in the Media Library.
 *
 * @since 2.8.0
 * @param array<int, string> $paths Paths in the uploads folder.
 * @return array<string, string> When and by whom each of them was uploaded, by path.
 */
function es_optimizer_uploads_get_library( array $paths ): array {
	$database = es_optimizer_autoload_db();
	$paths    = array_values( array_filter( $paths, static fn ( string $path ): bool => 1 === preg_match( '//u', $path ) ) );
	$library  = [];

	if ( null === $database || [] === $paths ) {
		return [];
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One read for the page shown; the IN list holds placeholders only.
	$rows = $database->get_results(
		(string) $database->prepare(
			"SELECT pm.meta_value AS path, p.post_date AS uploaded, p.post_author AS author FROM %i pm INNER JOIN %i p ON p.ID = pm.post_id WHERE pm.meta_key = '_wp_attached_file' AND pm.meta_value IN (" . implode( ',', array_fill( 0, count( $paths ), '%s' ) ) . ')', /* nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string */
			array_merge( [ $database->postmeta, $database->posts ], $paths )
		),
		'ARRAY_A'
	);
	// phpcs:enable

	foreach ( is_array( $rows ) ? $rows : [] as $row ) {
		$user = get_userdata( es_optimizer_autoload_to_int( $row['author'] ?? 0 ) );
		$date = substr( es_optimizer_autoload_to_string( $row['uploaded'] ?? '' ), 0, 16 );

		/* translators: 1: Date and time, 2: Username. */
		$library[ es_optimizer_autoload_to_string( $row['path'] ?? '' ) ] = $user instanceof WP_User ? sprintf( __( '%1$s by %2$s', 'enginescript-site-optimizer' ), $date, $user->user_login ) : $date;
	}

	return $library;
}

/**
 * Print a listed file: what it contains, as plain text, the search for its name, and the button that deletes it.
 *
 * @since 2.8.0
 * @param array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int} $file Listed file.
 */
function es_optimizer_uploads_render_preview( array $file ): void {
	es_optimizer_uploads_render_preview_head( $file['path'], es_optimizer_uploads_page_url( [ 'view' => $file['group'] ] ), es_optimizer_uploads_reason_label( $file['reason'] ) );

	// A file that is gone or has changed cannot be deleted before the next scan.
	if ( es_optimizer_uploads_render_file( es_optimizer_uploads_folder()['path'], $file ) ) {
		es_optimizer_uploads_render_delete_button( $file );
	}
}

/**
 * Print the start of a preview: the name of the file, the way back, the search, and why the file is listed.
 *
 * @since 2.8.0
 * @param string $path   Path in the folder that was scanned.
 * @param string $back   Address of the list.
 * @param string $reason Why the file is listed.
 */
function es_optimizer_uploads_render_preview_head( string $path, string $back, string $reason ): void {
	$name = es_optimizer_uploads_show_name( basename( $path ) );

	/* translators: %s: File name. */
	es_optimizer_render_list_title( sprintf( __( 'Contents of %s', 'enginescript-site-optimizer' ), $name ) );
	printf( '<p><a href="%1$s">%2$s</a> | ', esc_url( $back ), esc_html__( 'Back to the list', 'enginescript-site-optimizer' ) );
	es_optimizer_uploads_render_search_link( $name );
	echo '</p><p><code>/' . esc_html( es_optimizer_uploads_show_name( $path ) ) . '</code>: ' . esc_html( $reason ) . '</p>';
}

/**
 * Print what a listed file contains, or why that is not shown.
 *
 * @since 2.8.0
 * @param string                                                                                                  $base Real path of the folder that was scanned.
 * @param array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int} $file Listed file, with its path in that folder.
 * @return bool Whether the file is still the one that the scan saw.
 */
function es_optimizer_uploads_render_file( string $base, array $file ): bool {
	$full = es_optimizer_uploads_locate( $base, $file );
	$from = max( 0, $file['offset'] - 200 );
	$text = null === $full || is_link( $full ) ? null : es_optimizer_uploads_read( $full, $from, ES_SITE_OPTIMIZER_UPLOADS_PREVIEW_BYTES );

	if ( null !== $text ) {
		es_optimizer_uploads_render_contents( $text, $from, $file['size'] );

		return true;
	}

	echo '<p>' . esc_html(
		null !== $full && is_link( $full )
			/* translators: %s: Path on the server. */
			? sprintf( __( 'This is a link, so its contents are not shown. It leads to: %s', 'enginescript-site-optimizer' ), es_optimizer_uploads_show_name( (string) readlink( $full ) ) )
			: __( 'The file is gone, cannot be read, or has changed since the scan. Scan again.', 'enginescript-site-optimizer' )
	) . '</p>';

	return null !== $full;
}

/**
 * Print the form that leads from the preview of a file to the confirmation of its deletion.
 *
 * @since 2.8.0
 * @param array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int} $file Listed file.
 */
function es_optimizer_uploads_render_delete_button( array $file ): void {
	echo '<form method="post" action="' . esc_url( es_optimizer_uploads_page_url( [ 'view' => $file['group'] ] ) ) . '"><p>';
	wp_nonce_field( 'es_optimizer_uploads' );
	echo '<input type="hidden" name="es_optimizer_uploads_action" value="delete" />';
	echo '<input type="hidden" name="es_view" value="' . esc_attr( $file['group'] ) . '" />';
	echo '<input type="hidden" name="file_ids[]" value="' . esc_attr( es_optimizer_uploads_id( $file['path'] ) ) . '" />';
	submit_button( __( 'Delete this file', 'enginescript-site-optimizer' ), 'secondary', '', false );
	echo '</p></form>';
}

/**
 * Print a part of a file's contents, and which part it is.
 *
 * @since 2.8.0
 * @param string $text Part of the contents.
 * @param int    $from Byte at which it starts.
 * @param int    $size Size of the file in bytes.
 */
function es_optimizer_uploads_render_contents( string $text, int $from, int $size ): void {
	echo '<p>' . esc_html(
		sprintf(
			/* translators: 1: First byte shown, 2: Last byte shown, 3: Size of the file in bytes. */
			__( 'Bytes %1$s to %2$s of %3$s, shown as text. Nothing in it runs. Dots stand for what is not text.', 'enginescript-site-optimizer' ),
			number_format_i18n( min( $from + 1, $from + strlen( $text ) ) ),
			number_format_i18n( $from + strlen( $text ) ),
			number_format_i18n( $size )
		)
	) . '</p>';
	// A long text scrolls in its box, which must then be reachable by keyboard.
	echo '<pre class="es-optimizer-preview" tabindex="0" role="region" aria-labelledby="es-optimizer-list-title">' . esc_textarea( es_optimizer_uploads_show_text( $text ) ) . '</pre>'; /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */
}

/**
 * Make the contents of a file safe to read: whatever is not text, cannot be seen, or turns the text around becomes a dot.
 *
 * @since 2.8.0
 * @param string $text Contents.
 * @return string Text in UTF-8.
 */
function es_optimizer_uploads_show_text( string $text ): string {
	// The part may start or end in the middle of a character.
	$whole = (string) preg_replace( '/\A[\x80-\xBF]{1,3}|[\xC2-\xF4][\x80-\xBF]{0,2}\z/', '', $text );

	if ( 1 === preg_match( '//u', $text ) || 1 === preg_match( '//u', $whole ) ) {
		return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', '·', 1 === preg_match( '//u', $text ) ? $text : $whole );
	}

	return (string) preg_replace( '/[^\x09\x0A\x0D\x20-\x7E]/', '·', $text );
}

/**
 * Print the confirmation that comes before the selected files are deleted.
 *
 * @since 2.8.0
 * @param array{files: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>, view: string, refused: bool} $selection Selection, with at least one file.
 */
function es_optimizer_uploads_render_confirmation( array $selection ): void {
	$files = $selection['files'];
	$url   = es_optimizer_uploads_page_url( [ 'view' => $selection['view'] ] );

	es_optimizer_uploads_render_warning( count( $files ), $selection['refused'], __( 'The files do not go to a trash: only a backup can bring them back. If a plugin or a page uses one of them, that part of the site stops working.', 'enginescript-site-optimizer' ) );
	echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';
	es_optimizer_render_list_headings( es_optimizer_uploads_columns() );
	echo '</tr></thead><tbody>';
	es_optimizer_uploads_render_rows( $files, false );
	echo '</tbody></table>';

	if ( [] !== es_optimizer_uploads_get_library( array_column( $files, 'path' ) ) ) {
		echo '<p>' . esc_html__( 'A file with a date under "Uploaded" is in the Media Library. Deleting it here leaves its entry there without a file; delete it in the Media Library to remove both.', 'enginescript-site-optimizer' ) . '</p>';
	}

	if ( in_array( $selection['view'], [ 'server', 'hidden', 'rules' ], true ) ) {
		echo '<p>' . esc_html( es_optimizer_uploads_break_in_advice() ) . '</p>';
	}

	echo '<form method="post" action="' . esc_url( $url ) . '">'; /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */
	wp_nonce_field( 'es_optimizer_uploads' );
	echo '<input type="hidden" name="es_optimizer_uploads_action" value="delete_confirmed" />';
	echo '<input type="hidden" name="es_view" value="' . esc_attr( $selection['view'] ) . '" />';
	es_optimizer_uploads_render_confirm_fields( array_keys( $files ), $url );
	echo '</form>';
}

/**
 * Print the question whether to delete files, and the warning that this is permanent.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") The page shows the same warning again when the box was not ticked.
 * @param int    $count   Number of files.
 * @param bool   $refused Whether a deletion was just refused, because the box was not ticked.
 * @param string $text    What the deletion can cause.
 */
function es_optimizer_uploads_render_warning( int $count, bool $refused, string $text ): void {
	/* translators: %s: Number of files. */
	es_optimizer_render_list_title( sprintf( _n( 'Delete %s file permanently?', 'Delete %s files permanently?', $count, 'enginescript-site-optimizer' ), number_format_i18n( $count ) ) ); /* nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string */

	if ( $refused ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Nothing was deleted. Tick the box first.', 'enginescript-site-optimizer' ) . '</p></div>';
	}

	echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'This cannot be undone.', 'enginescript-site-optimizer' ) . '</strong> ' . esc_html( $text ) . '</p></div>';
}

/**
 * Get the advice for a site on which a harmful file was found.
 *
 * @since 2.8.0
 * @return string Advice.
 */
function es_optimizer_uploads_break_in_advice(): string {
	return __( 'If one of these files is harmful, someone has probably got into this site, and deleting the file does not close the way in. Also update WordPress, the plugins, and the themes, check the administrators on the Users screen, change the passwords, and ask your host for help or restore a backup from before the break-in.', 'enginescript-site-optimizer' );
}

/**
 * Print the fields and buttons of a confirmation: the selected files, the box to tick, and the way back.
 *
 * @since 2.8.0
 * @param array<int, int|string> $ids    IDs of the selected files.
 * @param string                 $cancel Address of the list.
 */
function es_optimizer_uploads_render_confirm_fields( array $ids, string $cancel ): void {
	foreach ( $ids as $file_id ) {
		echo '<input type="hidden" name="file_ids[]" value="' . esc_attr( (string) $file_id ) . '" />';
	}

	echo '<p><input id="es-optimizer-confirm-delete" type="checkbox" name="confirm_delete" value="1" required /> ';
	echo '<label for="es-optimizer-confirm-delete">' . esc_html__( 'I understand that these files are deleted permanently.', 'enginescript-site-optimizer' ) . '</label></p><p>';
	submit_button( __( 'Delete the files permanently', 'enginescript-site-optimizer' ), 'primary', '', false );
	printf( ' <a href="%1$s" class="button">%2$s</a></p>', esc_url( $cancel ), esc_html__( 'Cancel', 'enginescript-site-optimizer' ) ); /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */
}
