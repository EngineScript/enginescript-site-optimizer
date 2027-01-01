<?php
/**
 * The Exposed Files page on the Security tab of Settings > Site Optimizer, and its result in Site Health.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the address of the Exposed Files page, with the given query arguments.
 *
 * @since 2.8.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_exposed_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'exposed',
			],
			$args
		),
		admin_url( 'options-general.php' )
	);
}

/**
 * Handle a submitted Exposed Files action, then redirect back with its result. The confirmation is not a redirect.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect must end the request.
 */
function es_optimizer_exposed_handle_request(): void {
	$redirect = es_optimizer_exposed_process_request();

	if ( null !== $redirect ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Check and apply a submitted Exposed Files action.
 *
 * @since 2.8.0
 * @return string|null Address to redirect to with the result, or null when nothing was submitted or the page asks before it deletes.
 */
function es_optimizer_exposed_process_request(): ?string {
	if ( ! es_optimizer_exposed_is_submission() ) {
		return null;
	}

	if ( ! current_user_can( 'manage_options' ) || ! es_optimizer_uploads_available() ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to look for exposed files.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_exposed' );

	$submission = es_optimizer_exposed_read_submission();

	return match ( $submission['action'] ) {
		'scan', 'scan_on' => es_optimizer_exposed_page_url( [ 'es_notice' => es_optimizer_exposed_scan( 'scan_on' === $submission['action'] ) ] ),
		'delete' => es_optimizer_exposed_before_delete( $submission['ids'] ),
		'delete_confirmed' => es_optimizer_exposed_before_delete( $submission['ids'] ) ?? ( $submission['confirm'] ? es_optimizer_exposed_result_url( es_optimizer_exposed_delete( $submission['ids'] ) ) : null ),
		default => es_optimizer_autoload_unknown_action(),
	};
}

/**
 * Check whether the request submits an Exposed Files form.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only the request method and whether the form's action field is present.
 * @return bool Whether an Exposed Files form was posted.
 */
function es_optimizer_exposed_is_submission(): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detects the form; the caller checks the nonce before reading it.
	return isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_exposed_action'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
}

/**
 * Read the submitted action. Called only after the capability and nonce checks.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the submitted form.
 * @return array{action: string, ids: array<int, string>, confirm: bool} The action key, the IDs of the selected files, and whether the deletion was confirmed.
 */
function es_optimizer_exposed_read_submission(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller has checked the nonce.
	$action  = isset( $_POST['es_optimizer_exposed_action'] ) && is_string( $_POST['es_optimizer_exposed_action'] ) ? sanitize_key( wp_unslash( $_POST['es_optimizer_exposed_action'] ) ) : '';
	$ids     = isset( $_POST['file_ids'] ) && is_array( $_POST['file_ids'] ) ? array_map( sanitize_key( ... ), array_filter( wp_unslash( $_POST['file_ids'] ), is_string( ... ) ) ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_key() is applied to each entry.
	$confirm = isset( $_POST['confirm_delete'] ) && '1' === $_POST['confirm_delete'];
	// phpcs:enable

	return [
		'action'  => $action,
		'ids'     => array_values( $ids ),
		'confirm' => $confirm,
	];
}

/**
 * Decide what follows on the button that deletes the selected files: the page asks first.
 *
 * Nothing is deleted here. The confirmation posts the action 'delete_confirmed'.
 *
 * @since 2.8.0
 * @param array<int, string> $ids IDs of the selected files.
 * @return string|null Null to show the confirmation, or the address that says why nothing can be deleted.
 */
function es_optimizer_exposed_before_delete( array $ids ): ?string {
	if ( ! es_optimizer_core_may_delete() ) {
		return es_optimizer_exposed_page_url(
			[
				'view'      => es_optimizer_exposed_view(),
				'es_notice' => 'locked',
			]
		);
	}

	$picked = es_optimizer_uploads_pick( $ids, es_optimizer_exposed_get_deletable() );

	return [] !== $picked['files'] ? null : es_optimizer_exposed_result_url(
		[
			'changed' => 0,
			'skipped' => [ 'unlisted' => $picked['unknown'] ],
		]
	);
}

/**
 * Build the address that shows the result of a deletion.
 *
 * @since 2.8.0
 * @param array{changed: int, skipped: array<string, int>} $result Number of files deleted, and the number skipped for each reason.
 * @return string Admin URL.
 */
function es_optimizer_exposed_result_url( array $result ): string {
	$args = [
		'view'       => es_optimizer_exposed_view(),
		'es_changed' => $result['changed'],
	];

	foreach ( $result['skipped'] as $reason => $count ) {
		$args[ 'es_skipped_' . $reason ] = $count;
	}

	return es_optimizer_exposed_page_url( $args );
}

/**
 * Get the lists: their names, and what is on them.
 *
 * @since 2.8.0
 * @return non-empty-array<string, array{label: string, about: string}> Lists by group.
 */
function es_optimizer_exposed_groups(): array {
	return [
		'public'   => [
			'label' => __( 'Public', 'enginescript-site-optimizer' ),
			'about' => __( 'Anyone who knows or guesses the address of these files can read them, and many programs try such addresses on every site. Delete a file that nothing needs, move it out of the folder of the website, or block its address on the server.', 'enginescript-site-optimizer' ),
		],
		'untested' => [
			'label' => __( 'Could not be tested', 'enginescript-site-optimizer' ),
			'about' => __( 'The site gave no usable answer to its own request, so this page cannot say whether visitors can read these files. Open each address in a private window of your browser: if you see the file, or the browser downloads it, everybody can get it.', 'enginescript-site-optimizer' ),
		],
		'closed'   => [
			'label' => __( 'Not public', 'enginescript-site-optimizer' ),
			'about' => __( 'The server did not give these files away. They are safe only as long as its rules stay as they are, so delete the ones that nothing needs.', 'enginescript-site-optimizer' ),
		],
	];
}

/**
 * Get the text for the kind of a file.
 *
 * @since 2.8.0
 * @param string $reason Kind of file.
 * @return string Text.
 */
function es_optimizer_exposed_reason_label( string $reason ): string {
	return match ( $reason ) {
		'repository' => __( 'The history of the program code, as a whole folder', 'enginescript-site-optimizer' ),
		'setup' => __( 'Shows the setup of PHP and the server', 'enginescript-site-optimizer' ),
		'settings' => __( 'Settings, often with passwords', 'enginescript-site-optimizer' ),
		'log' => __( 'A log', 'enginescript-site-optimizer' ),
		'database' => __( 'A copy of a database', 'enginescript-site-optimizer' ),
		'archive' => __( 'An archive, which can hold a copy of the site', 'enginescript-site-optimizer' ),
		'key' => __( 'A key or passwords', 'enginescript-site-optimizer' ),
		default => __( 'An old copy of a file', 'enginescript-site-optimizer' ),
	};
}

/**
 * Get the advice about the passwords in a file that was public.
 *
 * @since 2.8.0
 * @return string Advice.
 */
function es_optimizer_exposed_password_advice(): string {
	return __( 'If a public file holds passwords or keys, change those too: someone may have read it already, and deleting it does not take them back. For a copy of wp-config.php these are the password of the database and the security keys.', 'enginescript-site-optimizer' );
}

/**
 * Turn the redirect's query arguments into the lines of a notice.
 *
 * @since 2.8.0
 * @return array{lines: array<int, string>, type: string}|null Lines and type, or null when the page was not reached by a redirect.
 */
function es_optimizer_exposed_get_result_lines(): ?array {
	$notice = es_optimizer_autoload_query_key( 'es_notice' );

	return match ( $notice ) {
		'' => es_optimizer_uploads_get_deletion_lines(),
		'scanned' => [
			'lines' => [ __( 'The check is finished.', 'enginescript-site-optimizer' ) ],
			'type'  => 'success',
		],
		default => es_optimizer_core_describe_notice( $notice ),
	};
}

/**
 * Get the help text of the page: what it does, its effect, and its performance.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_exposed_get_help(): array {
	return [
		'summary'     => __( 'Find private files, such as backups, logs, and copies of wp-config.php, and test whether visitors can download them.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Looks for settings files such as .env, copies of wp-config.php, copies of the database, archives, logs, keys, old copies of other files, PHP files that only show the setup of the server, and the folders .git and .svn. It looks in the main folder of the site, the folder of WordPress, and wp-content, but not in the folders inside them, and at the file that WP_DEBUG_LOG names. Then the site asks itself for the address of each file, without a login, and compares the start of the answer with the file. A firewall or a content delivery network can treat a real visitor differently, and the name of a file does not prove that it holds something secret. The Uploads Scan covers the uploads folder.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'The check changes nothing and sends nothing to other services: it only asks for addresses of this site. What a file contains is never shown or kept. Deleting a file removes it from the server for good, and only a backup can bring it back; only files from the last check can be deleted, and only while they are unchanged. The search link opens Google in a new tab and sends it the name of the file; nothing is sent before you click it.', 'enginescript-site-optimizer' ),
		'performance' => __( 'The check runs only when you start it, and visitors do not wait for it. It makes one request for each file it finds, and one to see whether the site answers itself. This takes a few seconds on most servers. After 15 seconds it stops, and a button continues it. The result is kept until the next check.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Render the Exposed Files page.
 *
 * The settings page checks the capability before it prints any page.
 *
 * @since 2.8.0
 */
function es_optimizer_exposed_render_tab(): void {
	$scan      = es_optimizer_exposed_get_scan();
	$selection = es_optimizer_exposed_read_selection();

	es_optimizer_uploads_render_notice( es_optimizer_exposed_get_result_lines() );
	es_optimizer_render_tab_help( __( 'Exposed Files', 'enginescript-site-optimizer' ), es_optimizer_exposed_get_help() );

	if ( [] !== $selection['files'] ) {
		es_optimizer_exposed_render_confirmation( $selection );

		return;
	}

	es_optimizer_exposed_render_scan_panel( $scan );

	if ( null !== $scan ) {
		es_optimizer_exposed_render_list( $scan );
	}
}

/**
 * Read the files whose deletion waits for a confirmation.
 *
 * The form that selects them posts to this page, which answers with the confirmation.
 *
 * @since 2.8.0
 * @return array{files: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>, refused: bool} The files, and whether a deletion was just refused; no files when the page was reached in another way.
 */
function es_optimizer_exposed_read_selection(): array {
	$selection = [
		'files'   => [],
		'refused' => false,
	];

	if ( ! es_optimizer_exposed_is_submission() ) {
		return $selection;
	}

	check_admin_referer( 'es_optimizer_exposed' );

	$submission = es_optimizer_exposed_read_submission();

	if ( ! in_array( $submission['action'], [ 'delete', 'delete_confirmed' ], true ) ) {
		return $selection;
	}

	return [
		'files'   => es_optimizer_uploads_pick( $submission['ids'], es_optimizer_exposed_get_deletable() )['files'],
		'refused' => 'delete_confirmed' === $submission['action'],
	];
}

/**
 * Print what was checked last, and the button that starts a check.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>}|null $scan Last check, if any.
 */
function es_optimizer_exposed_render_scan_panel( ?array $scan ): void {
	echo '<div class="es-optimizer-scan">';

	foreach ( null === $scan ? [ __( 'This site has not been checked for exposed files yet.', 'enginescript-site-optimizer' ) ] : es_optimizer_exposed_describe_scan( $scan ) as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}

	/* translators: %s: Folders on the server, separated by commas. */
	echo '<p>' . esc_html( sprintf( __( 'Folders that are checked: %s', 'enginescript-site-optimizer' ), implode( ', ', array_map( es_optimizer_uploads_show_name( ... ), array_keys( es_optimizer_exposed_folders() ) ) ) ) ) . '</p>';

	if ( null !== $scan && [] !== $scan['pending'] ) {
		es_optimizer_exposed_render_scan_button( 'scan_on', __( 'Continue the check', 'enginescript-site-optimizer' ) );
	}

	es_optimizer_exposed_render_scan_button( 'scan', null === $scan ? __( 'Look for exposed files', 'enginescript-site-optimizer' ) : __( 'Check again from the start', 'enginescript-site-optimizer' ) );
	echo '<span class="description">' . esc_html__( 'Each click works for up to 15 seconds.', 'enginescript-site-optimizer' ) . '</span></div>';
}

/**
 * Describe a check.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Check.
 * @return array<int, string> Sentences, one per paragraph.
 */
function es_optimizer_exposed_describe_scan( array $scan ): array {
	$done  = [] === $scan['pending'];
	$count = array_sum( $scan['counts'] );
	$lines = [
		sprintf(
			$done
				/* translators: 1: Date and time, 2: Number of files, 3: Number of private files among them, 4: Seconds. */
				? __( 'Checked %1$s. Files looked at: %2$s. Private files found: %3$s. Time: %4$s seconds.', 'enginescript-site-optimizer' )
				/* translators: 1: Date and time, 2: Number of files, 3: Number of private files tested, 4: Seconds, 5: Number of files that are not tested yet. */
				: __( 'Not finished yet; stopped %1$s. Files looked at: %2$s. Private files tested so far: %3$s, and %5$s are left. Time so far: %4$s seconds.', 'enginescript-site-optimizer' ),
			es_optimizer_autoload_format_time( $scan['time'] ),
			number_format_i18n( $scan['files'] ),
			number_format_i18n( $count ),
			number_format_i18n( $scan['seconds'], 2 ),
			number_format_i18n( count( $scan['pending'] ) )
		),
	];

	if ( $scan['unread'] > 0 ) {
		/* translators: %s: Number of folders. */
		$lines[] = sprintf( _n( '%s folder could not be read, so it was not checked.', '%s folders could not be read, so they were not checked.', $scan['unread'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['unread'] ) );
	}

	if ( $done && 0 === $count && 0 === $scan['unread'] ) {
		$lines[] = __( 'No private file was found in these folders.', 'enginescript-site-optimizer' );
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
function es_optimizer_exposed_render_scan_button( string $action, string $label ): void {
	echo '<form method="post" action="' . esc_url( es_optimizer_exposed_page_url() ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	wp_nonce_field( 'es_optimizer_exposed' );
	echo '<input type="hidden" name="es_optimizer_exposed_action" value="' . esc_attr( $action ) . '" />';
	submit_button( $label, 'secondary', '', false );
	echo '</form>';
}

/**
 * Get which list is shown: the one in the address, or the first one with files.
 *
 * @since 2.8.0
 * @return string Group.
 */
function es_optimizer_exposed_view(): string {
	return es_optimizer_core_read_view( es_optimizer_exposed_get_scan()['counts'] ?? [], array_keys( es_optimizer_exposed_groups() ) );
}

/**
 * Print the links between the lists, and the list shown.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Last check.
 */
function es_optimizer_exposed_render_list( array $scan ): void {
	$groups = es_optimizer_exposed_groups();
	$group  = es_optimizer_exposed_view();
	$count  = $scan['counts'][ $group ] ?? 0;
	$files  = es_optimizer_uploads_sort( array_filter( $scan['found'], static fn ( array $file ): bool => $file['group'] === $group ) );
	$pages  = max( 1, (int) ceil( count( $files ) / ES_SITE_OPTIMIZER_UPLOADS_PER_PAGE ) );
	$paged  = min( max( 1, es_optimizer_autoload_query_int( 'paged' ) ?? 1 ), $pages );
	$shown  = array_slice( $files, ( $paged - 1 ) * ES_SITE_OPTIMIZER_UPLOADS_PER_PAGE, ES_SITE_OPTIMIZER_UPLOADS_PER_PAGE );
	$links  = [];

	foreach ( $groups as $key => $texts ) {
		$links[ $key ] = [ es_optimizer_exposed_page_url( [ 'view' => $key ] ), $texts['label'] . ' (' . number_format_i18n( $scan['counts'][ $key ] ?? 0 ) . ')' ];
	}

	es_optimizer_render_list_title( __( 'Listed files', 'enginescript-site-optimizer' ) );
	es_optimizer_render_link_row( __( 'File lists', 'enginescript-site-optimizer' ), $links, $group );

	if ( [] === $files ) {
		echo '<p>' . esc_html__( 'No files of this kind were found.', 'enginescript-site-optimizer' ) . '</p>';

		return;
	}

	echo '<p>' . esc_html( $groups[ $group ]['about'] ) . '</p>';

	if ( 'public' === $group ) {
		echo '<p>' . esc_html( es_optimizer_exposed_password_advice() ) . '</p>';
	}

	if ( $count > count( $files ) ) {
		/* translators: 1: Number of files kept, 2: Number of files found. */
		echo '<p>' . esc_html( sprintf( __( 'This list keeps %1$s of the %2$s files found. After you have dealt with these, check again for the others.', 'enginescript-site-optimizer' ), number_format_i18n( count( $files ) ), number_format_i18n( $count ) ) ) . '</p>';
	}

	es_optimizer_exposed_render_files( $shown, $group );
	es_optimizer_exposed_render_notes( array_column( $shown, 'reason' ) );
	es_optimizer_render_page_links( es_optimizer_exposed_page_url( [ 'view' => $group ] ), $paged, $pages );
}

/**
 * Print a list of files, with a button that deletes the selected ones where that is possible.
 *
 * @since 2.8.0
 * @param array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> $files Files by ID, at least one.
 * @param string                                                                                                                    $group Group shown.
 */
function es_optimizer_exposed_render_files( array $files, string $group ): void {
	$label  = __( 'Delete the selected files', 'enginescript-site-optimizer' );
	$single = array_diff( array_column( $files, 'reason' ), [ 'repository' ] );

	if ( ! es_optimizer_core_may_delete() ) {
		echo '<p>' . esc_html__( 'This site does not allow changes to its files from the admin area, so the files cannot be deleted here. Delete them over SFTP or SSH, or ask your host.', 'enginescript-site-optimizer' ) . '</p>';
	}

	if ( [] === $single || ! es_optimizer_core_may_delete() ) {
		es_optimizer_core_render_table( $files, false, es_optimizer_exposed_render_row( ... ) );

		return;
	}

	echo '<form method="post" action="' . esc_url( es_optimizer_exposed_page_url( [ 'view' => $group ] ) ) . '">'; /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */
	wp_nonce_field( 'es_optimizer_exposed' );
	echo '<input type="hidden" name="es_optimizer_exposed_action" value="delete" />';
	es_optimizer_render_top_button( $label, 'secondary' );
	es_optimizer_core_render_table( $files, true, es_optimizer_exposed_render_row( ... ) );
	echo '<p>';
	submit_button( $label, 'secondary', '', false );
	echo '</p></form>';
}

/**
 * Print the row of a file.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") The confirmation shows the same rows without checkboxes.
 * @param string                                                                                                  $file_id    ID of the file.
 * @param array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int} $file       Listed file.
 * @param bool                                                                                                    $selectable Whether the row starts with a checkbox, which a repository does not get.
 */
function es_optimizer_exposed_render_row( string $file_id, array $file, bool $selectable ): void {
	$is_folder = 'repository' === $file['reason'];
	$name      = es_optimizer_uploads_show_name( basename( $is_folder ? dirname( $file['path'] ) : $file['path'] ) );
	$field_id  = 'es-optimizer-exposed-' . $file_id;

	echo '<tr>';

	if ( $selectable && $is_folder ) {
		echo '<td class="check-column"></td>';
	} elseif ( $selectable ) {
		echo '<th scope="row" class="check-column"><input id="' . esc_attr( $field_id ) . '" type="checkbox" name="file_ids[]" value="' . esc_attr( $file_id ) . '" />';
		/* translators: %s: File name. */
		echo '<label for="' . esc_attr( $field_id ) . '"><span class="screen-reader-text">' . esc_html( sprintf( __( 'Select the file %s', 'enginescript-site-optimizer' ), $name ) ) . '</span></label></th>'; /* nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string */
	}

	es_optimizer_exposed_render_name_cell( $file['path'], $name );
	es_optimizer_render_list_cells(
		es_optimizer_core_columns(),
		[
			'reason'   => es_optimizer_exposed_reason_label( $file['reason'] ),
			'size'     => $is_folder ? '–' : es_optimizer_autoload_format_bytes( $file['size'] ),
			'modified' => $is_folder ? '–' : es_optimizer_autoload_format_time( $file['modified'] ),
			'changed'  => $is_folder ? '–' : es_optimizer_autoload_format_time( $file['changed'] ),
		]
	);
	echo '</tr>';
}

/**
 * Print the cell with the name of a file, the address that was asked for, and the search for the name.
 *
 * @since 2.8.0
 * @param string $path Full path of the file.
 * @param string $name Name, ready to show.
 */
function es_optimizer_exposed_render_name_cell( string $path, string $name ): void {
	$address = es_optimizer_exposed_place( $path )['address'];

	echo '<td class="column-file column-primary"><strong>' . esc_html( $name ) . '</strong><br />';

	if ( '' !== $address ) {
		printf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text"> %3$s</span></a><br />',
			esc_url( $address ),
			esc_html( $address ),
			/* translators: Hidden accessibility text. */
			esc_html__( '(opens in a new tab)', 'enginescript-site-optimizer' )
		);
	}

	es_optimizer_uploads_render_search_link( $name );
	es_optimizer_render_row_toggle();
	echo '</td>';
}

/**
 * Print what else there is to know about the kinds of files that are shown.
 *
 * @since 2.8.0
 * @param array<int, string> $reasons Kinds of the files shown.
 */
function es_optimizer_exposed_render_notes( array $reasons ): void {
	if ( in_array( 'log', $reasons, true ) ) {
		echo '<p>' . esc_html__( 'WordPress writes errors to debug.log while WP_DEBUG_LOG is on in wp-config.php, so a deleted log comes back. Switch the setting off there, or give it the path of a file outside the folder of the website.', 'enginescript-site-optimizer' ) . '</p>';
	}

	if ( in_array( 'repository', $reasons, true ) ) {
		echo '<p>' . esc_html__( 'A folder such as .git holds the whole history of the code, and the program that publishes the site may need it, so it is not deleted here. If nothing needs it, delete the folder over SFTP or SSH. Otherwise block it on the server:', 'enginescript-site-optimizer' ) . '</p>';
		echo '<ul class="ul-disc"><li>' . esc_html__( 'Nginx, in the server block of the site, before the other locations:', 'enginescript-site-optimizer' ) . ' <code>location ~ "/\.(git|svn)(/|$)" { return 403; }</code></li>';
		echo '<li>' . esc_html__( 'Apache, in the .htaccess file of the main folder:', 'enginescript-site-optimizer' ) . ' <code>RedirectMatch 403 "/\.(git|svn)(/|$)"</code></li></ul>';
	}
}

/**
 * Print the confirmation that comes before the selected files are deleted.
 *
 * @since 2.8.0
 * @param array{files: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>, refused: bool} $selection Selection, with at least one file.
 */
function es_optimizer_exposed_render_confirmation( array $selection ): void {
	$url = es_optimizer_exposed_page_url( [ 'view' => es_optimizer_exposed_view() ] );

	es_optimizer_uploads_render_warning( count( $selection['files'] ), $selection['refused'], __( 'The files do not go to a trash: only a backup can bring them back. If a plugin, your host, or another program uses one of them, that part of the site stops working.', 'enginescript-site-optimizer' ) );
	es_optimizer_core_render_table( $selection['files'], false, es_optimizer_exposed_render_row( ... ) );
	echo '<p>' . esc_html( es_optimizer_exposed_password_advice() ) . '</p>';
	echo '<form method="post" action="' . esc_url( $url ) . '">'; /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */
	wp_nonce_field( 'es_optimizer_exposed' );
	echo '<input type="hidden" name="es_optimizer_exposed_action" value="delete_confirmed" />';
	es_optimizer_uploads_render_confirm_fields( array_keys( $selection['files'] ), $url );
	echo '</form>';
}

/**
 * Test for Site Health: show the result of the last check, without the names of the files. It checks nothing itself.
 *
 * @since 2.8.0
 * @return array{label: string, status: string, badge: array{label: string, color: string}, description: string, actions: string, test: string} Result, as Site Health expects it.
 */
function es_optimizer_exposed_test_files(): array {
	$scan   = es_optimizer_exposed_get_scan() ?? es_optimizer_uploads_new_scan();
	$status = es_optimizer_exposed_judge_scan( $scan );

	return [
		'label'       => match ( $status ) {
			'critical' => __( 'Visitors can download private files of this site', 'enginescript-site-optimizer' ),
			'recommended' => __( 'Some private files could not be tested', 'enginescript-site-optimizer' ),
			default => __( 'No private file is known to be public', 'enginescript-site-optimizer' ),
		},
		'status'      => $status,
		'badge'       => [
			'label' => __( 'Security', 'enginescript-site-optimizer' ),
			'color' => 'blue',
		],
		'description' => '<p>' . esc_html(
			sprintf(
				/* translators: 1: Date and time, 2: Number of public files, 3: Number of files that could not be tested, 4: Number of files that are not public. */
				__( 'Site Optimizer last looked for private files in the folders of this site on %1$s. Public: %2$s. Could not be tested: %3$s. Not public: %4$s.', 'enginescript-site-optimizer' ),
				es_optimizer_autoload_format_time( $scan['time'] ),
				number_format_i18n( $scan['counts']['public'] ?? 0 ),
				number_format_i18n( $scan['counts']['untested'] ?? 0 ),
				number_format_i18n( $scan['counts']['closed'] ?? 0 )
			)
		) . '</p>',
		'actions'     => sprintf( '<p><a href="%1$s">%2$s</a></p>', esc_url( es_optimizer_exposed_page_url() ), esc_html__( 'See the files, or check them again', 'enginescript-site-optimizer' ) ),
		'test'        => 'es_optimizer_exposed_files',
	];
}
