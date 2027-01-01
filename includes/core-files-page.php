<?php
/**
 * The WordPress Files page on the Security tab of Settings > Site Optimizer, and its result in Site Health.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the address of the WordPress Files page, with the given query arguments.
 *
 * @since 2.8.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_core_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'corefiles',
			],
			$args
		),
		admin_url( 'options-general.php' )
	);
}

/**
 * Handle a submitted WordPress Files action, then redirect back with its result. The confirmation is not a redirect.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect must end the request.
 */
function es_optimizer_core_handle_request(): void {
	$redirect = es_optimizer_core_process_request();

	if ( null !== $redirect ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Check and apply a submitted WordPress Files action.
 *
 * @since 2.8.0
 * @return string|null Address to redirect to with the result, or null when nothing was submitted or the page asks before it deletes.
 */
function es_optimizer_core_process_request(): ?string {
	if ( ! es_optimizer_core_is_submission() ) {
		return null;
	}

	if ( ! current_user_can( 'manage_options' ) || ! es_optimizer_uploads_available() ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to check the WordPress files.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_core' );

	$submission = es_optimizer_core_read_submission();

	return match ( $submission['action'] ) {
		'scan', 'scan_on' => es_optimizer_core_page_url( [ 'es_notice' => es_optimizer_core_scan( 'scan_on' === $submission['action'] ) ] ),
		'delete' => es_optimizer_core_before_delete( $submission['ids'] ),
		'delete_confirmed' => es_optimizer_core_before_delete( $submission['ids'] ) ?? ( $submission['confirm'] ? es_optimizer_core_result_url( es_optimizer_core_delete( $submission['ids'] ) ) : null ),
		default => es_optimizer_autoload_unknown_action(),
	};
}

/**
 * Check whether the request submits a WordPress Files form.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only the request method and whether the form's action field is present.
 * @return bool Whether a WordPress Files form was posted.
 */
function es_optimizer_core_is_submission(): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detects the form; the caller checks the nonce before reading it.
	return isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_core_action'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
}

/**
 * Read the submitted action. Called only after the capability and nonce checks.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the submitted form.
 * @return array{action: string, ids: array<int, string>, confirm: bool} The action key, the IDs of the selected files, and whether the deletion was confirmed.
 */
function es_optimizer_core_read_submission(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller has checked the nonce.
	$action  = isset( $_POST['es_optimizer_core_action'] ) && is_string( $_POST['es_optimizer_core_action'] ) ? sanitize_key( wp_unslash( $_POST['es_optimizer_core_action'] ) ) : '';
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
function es_optimizer_core_before_delete( array $ids ): ?string {
	if ( ! es_optimizer_core_may_delete() ) {
		return es_optimizer_core_page_url(
			[
				'view'      => 'unknown',
				'es_notice' => 'locked',
			]
		);
	}

	$picked = es_optimizer_uploads_pick( $ids, es_optimizer_core_get_deletable() );

	return [] !== $picked['files'] ? null : es_optimizer_core_result_url(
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
function es_optimizer_core_result_url( array $result ): string {
	$args = [
		'view'       => 'unknown',
		'es_changed' => $result['changed'],
	];

	foreach ( $result['skipped'] as $reason => $count ) {
		$args[ 'es_skipped_' . $reason ] = $count;
	}

	return es_optimizer_core_page_url( $args );
}

/**
 * Get the lists: their names, and what is on them.
 *
 * @since 2.8.0
 * @return non-empty-array<string, array{label: string, about: string}> Lists by group.
 */
function es_optimizer_core_groups(): array {
	return [
		'changed' => [
			'label' => __( 'Changed', 'enginescript-site-optimizer' ),
			'about' => __( 'Files of WordPress that are not as WordPress.org published them. A plugin never needs to change them, so this is a common sign of a break-in. An update that stopped halfway, or a change made by hand or by your host, also causes it. Installing the same version again repairs them.', 'enginescript-site-optimizer' ),
		],
		'unknown' => [
			'label' => __( 'Not part of WordPress', 'enginescript-site-optimizer' ),
			'about' => __( 'Files in the folders of WordPress that do not belong to this version, program code beside them in the main folder of the site, and index.php files with code in wp-content. Backups, logs, and copies of wp-config.php in the main folder are on the Exposed Files page. Look at each one before you delete it: security plugins, hosts, and other programs also put files there. Installing the same version again removes only what an earlier version left behind.', 'enginescript-site-optimizer' ),
		],
		'missing' => [
			'label' => __( 'Missing', 'enginescript-site-optimizer' ),
			'about' => __( 'Files of WordPress that are not there. Installing the same version again brings them back. The readme, the license, and the sample settings file are not needed, and many people delete them on purpose.', 'enginescript-site-optimizer' ),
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
function es_optimizer_core_reason_label( string $reason ): string {
	return match ( $reason ) {
		'changed' => __( 'Differs from the official file', 'enginescript-site-optimizer' ),
		'missing' => __( 'Missing', 'enginescript-site-optimizer' ),
		'optional' => __( 'Missing, but not needed', 'enginescript-site-optimizer' ),
		'old' => __( 'An earlier WordPress had a file here, which updates normally delete', 'enginescript-site-optimizer' ),
		'index' => __( 'Holds code, but this file is normally empty', 'enginescript-site-optimizer' ),
		'unknown' => __( 'Not part of WordPress', 'enginescript-site-optimizer' ),
		default => es_optimizer_uploads_reason_label( $reason ),
	};
}

/**
 * Get the message for how a scan went, or why nothing was deleted.
 *
 * @since 2.8.0
 * @param string $notice Notice code.
 * @return array{lines: array<int, string>, type: string} Lines and type.
 */
function es_optimizer_core_describe_notice( string $notice ): array {
	return [
		'lines' => [
			match ( $notice ) {
				'scanned' => __( 'The WordPress files were checked.', 'enginescript-site-optimizer' ),
				'scan_paused' => __( 'The check is not finished: it stopped to keep the request short. Continue it below.', 'enginescript-site-optimizer' ),
				'unreachable' => __( 'The official list could not be downloaded from WordPress.org, so nothing was checked. Try again later. If it keeps failing, ask your host whether the server may contact api.wordpress.org.', 'enginescript-site-optimizer' ),
				'no_list' => __( 'WordPress.org has no list for the installed version in its language, so nothing could be checked. Test versions of WordPress have none.', 'enginescript-site-optimizer' ),
				'locked' => __( 'Nothing was deleted: this site does not allow changes to its files from the admin area.', 'enginescript-site-optimizer' ),
				default => __( 'The result could not be kept. Try again.', 'enginescript-site-optimizer' ),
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
 * Turn the redirect's query arguments into the lines of a notice.
 *
 * @since 2.8.0
 * @return array{lines: array<int, string>, type: string}|null Lines and type, or null when the page was not reached by a redirect.
 */
function es_optimizer_core_get_result_lines(): ?array {
	$notice = es_optimizer_autoload_query_key( 'es_notice' );

	return '' === $notice ? es_optimizer_uploads_get_deletion_lines() : es_optimizer_core_describe_notice( $notice );
}

/**
 * Get the help text of the page: what it does, its effect, and its performance.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_core_get_help(): array {
	return [
		'summary'     => __( 'Compare the files of WordPress with the official ones, to find files that were changed, added, or lost.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Downloads the list of files that WordPress.org publishes for your version, and compares every file in wp-admin, wp-includes, and the main folder with it. It also lists files that are not part of WordPress. Not checked: plugins, themes, the uploads folder, wp-config.php, and the database. A listed file is not proven to be harmful, and an empty list does not prove that the site is clean. Someone who can change the files of a site can also change this plugin, so after a break-in also run "wp core verify-checksums" on the server, or ask your host to.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'The check changes nothing. It sends WordPress.org the version and the language of your WordPress, not the address of your site. Deleting a file removes it from the server for good, and only a backup can bring it back; only files that are not part of WordPress can be deleted, and only while they are unchanged since the check. The search link opens Google in a new tab and sends it the name of the file; nothing is sent before you click it.', 'enginescript-site-optimizer' ),
		'performance' => __( 'The check runs only when you start it, and visitors do not wait for it. It reads about 3,500 files, which takes a few seconds on most servers. After 15 seconds it stops, and a button continues it. The result is kept until the next check or the next update of WordPress.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Render the WordPress Files page.
 *
 * The settings page checks the capability before it prints any page.
 *
 * @since 2.8.0
 */
function es_optimizer_core_render_tab(): void {
	$scan      = es_optimizer_core_get_scan();
	$selection = es_optimizer_core_read_selection();
	$preview   = $scan['found'][ es_optimizer_autoload_query_key( 'es_file' ) ] ?? null;

	es_optimizer_uploads_render_notice( es_optimizer_core_get_result_lines() );
	es_optimizer_render_tab_help( __( 'WordPress Files', 'enginescript-site-optimizer' ), es_optimizer_core_get_help() );

	if ( [] !== $selection['files'] ) {
		es_optimizer_core_render_confirmation( $selection );

		return;
	}

	if ( null !== $preview && 'missing' !== $preview['group'] && ! es_optimizer_core_holds_password( $preview ) ) {
		es_optimizer_core_render_preview( $preview );

		return;
	}

	es_optimizer_core_render_scan_panel( $scan );

	if ( null !== $scan ) {
		es_optimizer_core_render_repair( $scan );
		es_optimizer_core_render_list( $scan );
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
function es_optimizer_core_read_selection(): array {
	$selection = [
		'files'   => [],
		'refused' => false,
	];

	if ( ! es_optimizer_core_is_submission() ) {
		return $selection;
	}

	check_admin_referer( 'es_optimizer_core' );

	$submission = es_optimizer_core_read_submission();

	if ( ! in_array( $submission['action'], [ 'delete', 'delete_confirmed' ], true ) ) {
		return $selection;
	}

	return [
		'files'   => es_optimizer_uploads_pick( $submission['ids'], es_optimizer_core_get_deletable() )['files'],
		'refused' => 'delete_confirmed' === $submission['action'],
	];
}

/**
 * Print what was checked last, and the button that starts a check.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>}|null $scan Last scan, if any.
 */
function es_optimizer_core_render_scan_panel( ?array $scan ): void {
	echo '<div class="es-optimizer-scan">';

	if ( null === $scan ) {
		echo '<p>' . esc_html__( 'The files of the installed WordPress have not been checked yet.', 'enginescript-site-optimizer' ) . '</p>';
		es_optimizer_core_render_scan_button( 'scan', __( 'Check the WordPress files', 'enginescript-site-optimizer' ) );
	}

	foreach ( null === $scan ? [] : es_optimizer_core_describe_scan( $scan ) as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}

	if ( null !== $scan && [] !== $scan['pending'] ) {
		es_optimizer_core_render_scan_button( 'scan_on', __( 'Continue the check', 'enginescript-site-optimizer' ) );
	}

	if ( null !== $scan ) {
		es_optimizer_core_render_scan_button( 'scan', __( 'Check again from the start', 'enginescript-site-optimizer' ) );
	}

	echo '<span class="description">' . esc_html__( 'Each click works for up to 15 seconds.', 'enginescript-site-optimizer' ) . '</span></div>';
}

/**
 * Describe a scan.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan.
 * @return array<int, string> Sentences, one per paragraph.
 */
function es_optimizer_core_describe_scan( array $scan ): array {
	$done  = [] === $scan['pending'];
	$lines = [
		sprintf(
			$done
				/* translators: 1: Date and time, 2: WordPress version, with its language if it is not English, 3: Number of files, 4: Seconds. */
				? __( 'Checked %1$s against the official list of WordPress %2$s. Files checked: %3$s. Time: %4$s seconds.', 'enginescript-site-optimizer' )
				/* translators: 1: Date and time, 2: WordPress version, with its language if it is not English, 3: Number of files, 4: Seconds. */
				: __( 'Not finished yet; stopped %1$s. Compared with the official list of WordPress %2$s. Files checked so far: %3$s. Time so far: %4$s seconds.', 'enginescript-site-optimizer' ),
			es_optimizer_autoload_format_time( $scan['time'] ),
			es_optimizer_core_name_release( es_optimizer_core_release() ),
			number_format_i18n( $scan['files'] ),
			number_format_i18n( $scan['seconds'], 2 )
		),
	];

	if ( $scan['unread'] > 0 ) {
		/* translators: %s: Number of files and folders. */
		$lines[] = sprintf( _n( '%s file or folder could not be read, so it was not checked.', '%s files or folders could not be read, so they were not checked.', $scan['unread'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['unread'] ) );
	}

	if ( $done && 0 === array_sum( es_optimizer_core_count_wrong( $scan ) ) && 0 === $scan['unread'] ) {
		$lines[] = __( 'Nothing is wrong: every file that WordPress needs is the official one, and no unknown file was found.', 'enginescript-site-optimizer' );
	}

	return $lines;
}

/**
 * Name a version as WordPress's Updates screen does, with its language when that is not English.
 *
 * @since 2.8.0
 * @param array{version: string, locale: string} $release Version and language.
 * @return string Name.
 */
function es_optimizer_core_name_release( array $release ): string {
	return 'en_US' === $release['locale'] ? $release['version'] : $release['version'] . '–' . $release['locale'];
}

/**
 * Print a one-button form that starts or continues a check.
 *
 * @since 2.8.0
 * @param string $action 'scan' or 'scan_on'.
 * @param string $label  Button text.
 */
function es_optimizer_core_render_scan_button( string $action, string $label ): void {
	echo '<form method="post" action="' . esc_url( es_optimizer_core_page_url() ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	wp_nonce_field( 'es_optimizer_core' );
	echo '<input type="hidden" name="es_optimizer_core_action" value="' . esc_attr( $action ) . '" />';
	submit_button( $label, 'secondary', '', false );
	echo '</form>';
}

/**
 * Print WordPress's own button that installs the same version again, when files were changed or are missing.
 *
 * The form is the one of the Updates screen, so WordPress itself checks the right to update, asks for access
 * to the files where it needs to, and does the work.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Scan.
 */
function es_optimizer_core_render_repair( array $scan ): void {
	$wrong = es_optimizer_core_count_wrong( $scan );

	if ( 0 === $wrong['changed'] + $wrong['missing'] ) {
		return;
	}

	echo '<div class="es-optimizer-scan"><h2>' . esc_html__( 'Repair WordPress', 'enginescript-site-optimizer' ) . '</h2>';

	if ( ! current_user_can( 'update_core' ) ) {
		echo '<p>' . esc_html__( 'This site does not allow updates from the admin area. To replace the files of WordPress, ask your host, or run "wp core download --force --skip-content" with your version on the server.', 'enginescript-site-optimizer' ) . '</p></div>';

		return;
	}

	$offer = es_optimizer_core_find_offer();

	if ( null === $offer ) {
		echo '<p>' . esc_html__( 'WordPress installs only its newest version again, and this site runs another one. Updating WordPress also replaces all its files.', 'enginescript-site-optimizer' ) . '</p>';
		printf( '<p><a href="%1$s" class="button">%2$s</a></p></div>', esc_url( network_admin_url( 'update-core.php' ) ), esc_html__( 'Go to the Updates screen', 'enginescript-site-optimizer' ) );

		return;
	}

	echo '<p>' . esc_html__( 'WordPress can download its version again and replace all its files. This repairs the changed files and brings back the missing ones. Your plugins, themes, uploads, wp-config.php, and the database are not touched. Files that are not part of WordPress stay, except those that an earlier version left behind. Changes that someone made to the files of WordPress on purpose are lost. Visitors may see a maintenance message for a moment. Make a backup first.', 'enginescript-site-optimizer' ) . '</p>';
	echo '<form method="post" action="' . esc_url( network_admin_url( 'update-core.php?action=do-core-reinstall' ) ) . '"><p>';
	wp_nonce_field( 'upgrade-core' );
	echo '<input type="hidden" name="version" value="' . esc_attr( $offer['version'] ) . '" />';
	echo '<input type="hidden" name="locale" value="' . esc_attr( $offer['locale'] ) . '" />';
	/* translators: %s: WordPress version. */
	submit_button( sprintf( __( 'Re-install version %s', 'enginescript-site-optimizer' ), es_optimizer_core_name_release( $offer ) ), 'secondary', 'upgrade', false );
	echo '</p></form></div>';
}

/**
 * Get the columns of a list, after its checkbox column.
 *
 * @since 2.8.0
 * @return array<string, string> Column headings, keyed by column ID.
 */
function es_optimizer_core_columns(): array {
	return array_diff_key( es_optimizer_uploads_columns(), [ 'uploaded' => '' ] );
}

/**
 * Read which list is shown: the one in the address, or the first one with files.
 *
 * @since 2.8.0
 * @param array<string, int>           $counts Number of files by group.
 * @param non-empty-array<int, string> $groups Groups in their order.
 * @return string Group.
 */
function es_optimizer_core_read_view( array $counts, array $groups ): string {
	$view = es_optimizer_autoload_query_key( 'view' );

	if ( in_array( $view, $groups, true ) ) {
		return $view;
	}

	foreach ( $groups as $group ) {
		if ( ( $counts[ $group ] ?? 0 ) > 0 ) {
			return $group;
		}
	}

	return $groups[0];
}

/**
 * Print the links between the lists, and the list shown.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan Last scan.
 */
function es_optimizer_core_render_list( array $scan ): void {
	$groups = es_optimizer_core_groups();
	$group  = es_optimizer_core_read_view( $scan['counts'], array_keys( $groups ) );
	$count  = $scan['counts'][ $group ] ?? 0;
	$files  = es_optimizer_uploads_sort( array_filter( $scan['found'], static fn ( array $file ): bool => $file['group'] === $group ) );
	$pages  = max( 1, (int) ceil( count( $files ) / ES_SITE_OPTIMIZER_UPLOADS_PER_PAGE ) );
	$paged  = min( max( 1, es_optimizer_autoload_query_int( 'paged' ) ?? 1 ), $pages );
	$shown  = array_slice( $files, ( $paged - 1 ) * ES_SITE_OPTIMIZER_UPLOADS_PER_PAGE, ES_SITE_OPTIMIZER_UPLOADS_PER_PAGE );
	$links  = [];

	foreach ( $groups as $key => $texts ) {
		$links[ $key ] = [ es_optimizer_core_page_url( [ 'view' => $key ] ), $texts['label'] . ' (' . number_format_i18n( $scan['counts'][ $key ] ?? 0 ) . ')' ];
	}

	es_optimizer_render_list_title( __( 'Listed files', 'enginescript-site-optimizer' ) );
	es_optimizer_render_link_row( __( 'File lists', 'enginescript-site-optimizer' ), $links, $group );
	echo '<p>' . esc_html( $groups[ $group ]['about'] ) . '</p>';

	if ( $count > count( $files ) ) {
		/* translators: 1: Number of files kept, 2: Number of files found. */
		echo '<p>' . esc_html( sprintf( __( 'This list keeps %1$s of the %2$s files found. After you have dealt with these, check again for the others.', 'enginescript-site-optimizer' ), number_format_i18n( count( $files ) ), number_format_i18n( $count ) ) ) . '</p>';
	}

	if ( [] === $files ) {
		echo '<p>' . esc_html__( 'No files of this kind were found.', 'enginescript-site-optimizer' ) . '</p>';

		return;
	}

	es_optimizer_core_render_files( $shown, $group );

	if ( 'missing' !== $group && [] !== array_filter( $shown, es_optimizer_core_holds_password( ... ) ) ) {
		echo '<p>' . esc_html__( 'The contents of a file named like wp-config.php are not shown, because it probably holds the password of the database. If it is an old copy, delete it.', 'enginescript-site-optimizer' ) . '</p>';
	}

	if ( 'missing' !== $group ) {
		echo '<p>' . esc_html__( '"Modified" is stored with the file, and whoever writes a file can set it to any date. "Changed on disk" is set by the server when the file is written, renamed, or moved here, so it is harder to fake.', 'enginescript-site-optimizer' ) . '</p>';
	}

	es_optimizer_render_page_links( es_optimizer_core_page_url( [ 'view' => $group ] ), $paged, $pages );
}

/**
 * Print a list of files. The files that are not part of WordPress can be selected and deleted.
 *
 * @since 2.8.0
 * @param array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> $files Files by ID, at least one.
 * @param string                                                                                                                    $group Group shown.
 */
function es_optimizer_core_render_files( array $files, string $group ): void {
	$label = __( 'Delete the selected files', 'enginescript-site-optimizer' );

	if ( 'unknown' !== $group ) {
		es_optimizer_core_render_table( $files, false );

		return;
	}

	if ( ! es_optimizer_core_may_delete() ) {
		echo '<p>' . esc_html__( 'This site does not allow changes to its files from the admin area, so the files cannot be deleted here. Delete them over SFTP or SSH, or ask your host.', 'enginescript-site-optimizer' ) . '</p>';
		es_optimizer_core_render_table( $files, false );

		return;
	}

	echo '<form method="post" action="' . esc_url( es_optimizer_core_page_url( [ 'view' => $group ] ) ) . '">'; /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */
	wp_nonce_field( 'es_optimizer_core' );
	echo '<input type="hidden" name="es_optimizer_core_action" value="delete" />';
	es_optimizer_render_top_button( $label, 'secondary' );
	es_optimizer_core_render_table( $files, true );
	echo '<p>';
	submit_button( $label, 'secondary', '', false );
	echo '</p></form>';
}

/**
 * Print the table of a list of files.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") The confirmation and two of the lists show the same rows without checkboxes.
 * @param array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}> $files      Files by ID.
 * @param bool                                                                                                                      $selectable Whether each row starts with a checkbox.
 * @param Closure|null                                                                                                              $render_row Prints the row of a file, when another page shows the table.
 * @phpstan-param (Closure(string, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}, bool): void)|null $render_row
 */
function es_optimizer_core_render_table( array $files, bool $selectable, ?Closure $render_row = null ): void {
	$render_row ??= es_optimizer_core_render_row( ... );

	echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';

	if ( $selectable ) {
		echo '<td class="manage-column column-cb check-column"><input id="es-optimizer-core-select-all" type="checkbox" />';
		echo '<label for="es-optimizer-core-select-all"><span class="screen-reader-text">' . esc_html__( 'Select all files on this page', 'enginescript-site-optimizer' ) . '</span></label></td>';
	}

	es_optimizer_render_list_headings( es_optimizer_core_columns() );
	echo '</tr></thead><tbody>';

	foreach ( $files as $file_id => $file ) {
		$render_row( (string) $file_id, $file, $selectable );
	}

	echo '</tbody></table>';
}

/**
 * Print the row of a file.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") The confirmation and two of the lists show the same rows without checkboxes.
 * @param string                                                                                                  $file_id    ID of the file.
 * @param array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int} $file       Listed file.
 * @param bool                                                                                                    $selectable Whether the row starts with a checkbox.
 */
function es_optimizer_core_render_row( string $file_id, array $file, bool $selectable ): void {
	$name     = es_optimizer_uploads_show_name( basename( $file['path'] ) );
	$field_id = 'es-optimizer-core-' . $file_id;
	$there    = 'missing' !== $file['group'];

	echo '<tr>';

	if ( $selectable ) {
		echo '<th scope="row" class="check-column"><input id="' . esc_attr( $field_id ) . '" type="checkbox" name="file_ids[]" value="' . esc_attr( $file_id ) . '" />';
		/* translators: %s: File name. */
		echo '<label for="' . esc_attr( $field_id ) . '"><span class="screen-reader-text">' . esc_html( sprintf( __( 'Select the file %s', 'enginescript-site-optimizer' ), $name ) ) . '</span></label></th>'; /* nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string */
	}

	es_optimizer_uploads_render_name_cell( $file['path'], $name, $there && ! es_optimizer_core_holds_password( $file ) ? es_optimizer_core_page_url( [ 'es_file' => $file_id ] ) : '' );
	es_optimizer_render_list_cells(
		es_optimizer_core_columns(),
		[
			'reason'   => es_optimizer_core_reason_label( $file['reason'] ),
			'size'     => $there ? es_optimizer_autoload_format_bytes( $file['size'] ) : '–',
			'modified' => $there ? es_optimizer_autoload_format_time( $file['modified'] ) : '–',
			'changed'  => $there ? es_optimizer_autoload_format_time( $file['changed'] ) : '–',
		]
	);
	echo '</tr>';
}

/**
 * Print a listed file: what it contains, as plain text, the search for its name, and the button that deletes it when it is not part of WordPress.
 *
 * @since 2.8.0
 * @param array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int} $file Listed file.
 */
function es_optimizer_core_render_preview( array $file ): void {
	es_optimizer_uploads_render_preview_head( $file['path'], es_optimizer_core_page_url( [ 'view' => $file['group'] ] ), es_optimizer_core_reason_label( $file['reason'] ) );

	// A file that is gone or has changed cannot be deleted before the next check.
	if ( es_optimizer_uploads_render_file( ...es_optimizer_core_place( $file ) ) && 'unknown' === $file['group'] && es_optimizer_core_may_delete() ) {
		echo '<form method="post" action="' . esc_url( es_optimizer_core_page_url( [ 'view' => 'unknown' ] ) ) . '"><p>';
		wp_nonce_field( 'es_optimizer_core' );
		echo '<input type="hidden" name="es_optimizer_core_action" value="delete" />';
		echo '<input type="hidden" name="file_ids[]" value="' . esc_attr( es_optimizer_uploads_id( $file['path'] ) ) . '" />';
		submit_button( __( 'Delete this file', 'enginescript-site-optimizer' ), 'secondary', '', false );
		echo '</p></form>';
	}
}

/**
 * Print the confirmation that comes before the selected files are deleted.
 *
 * @since 2.8.0
 * @param array{files: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>, refused: bool} $selection Selection, with at least one file.
 */
function es_optimizer_core_render_confirmation( array $selection ): void {
	$url = es_optimizer_core_page_url( [ 'view' => 'unknown' ] );

	es_optimizer_uploads_render_warning( count( $selection['files'] ), $selection['refused'], __( 'The files do not go to a trash: only a backup can bring them back. If a plugin, your host, or another program uses one of them, that part of the site stops working.', 'enginescript-site-optimizer' ) );
	es_optimizer_core_render_table( $selection['files'], false );
	echo '<p>' . esc_html( es_optimizer_uploads_break_in_advice() ) . '</p>';
	echo '<form method="post" action="' . esc_url( $url ) . '">'; /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */
	wp_nonce_field( 'es_optimizer_core' );
	echo '<input type="hidden" name="es_optimizer_core_action" value="delete_confirmed" />';
	es_optimizer_uploads_render_confirm_fields( array_keys( $selection['files'] ), $url );
	echo '</form>';
}

/**
 * Test for Site Health: show the result of the last check. It checks nothing itself.
 *
 * @since 2.8.0
 * @return array{label: string, status: string, badge: array{label: string, color: string}, description: string, actions: string, test: string} Result, as Site Health expects it.
 */
function es_optimizer_core_test_files(): array {
	$scan   = es_optimizer_core_get_scan() ?? es_optimizer_uploads_new_scan();
	$status = es_optimizer_core_judge_scan( $scan );
	$wrong  = es_optimizer_core_count_wrong( $scan );

	return [
		'label'       => 'good' === $status
			? __( 'The WordPress files are the official ones', 'enginescript-site-optimizer' )
			: __( 'Some WordPress files are not as they should be', 'enginescript-site-optimizer' ),
		'status'      => $status,
		'badge'       => [
			'label' => __( 'Security', 'enginescript-site-optimizer' ),
			'color' => 'blue',
		],
		'description' => '<p>' . esc_html(
			sprintf(
				/* translators: 1: Date and time, 2: Number of changed files, 3: Number of files that are not part of WordPress, 4: Number of missing files. */
				__( 'Site Optimizer last compared the files of WordPress with the official list on %1$s. Changed files: %2$s. Files that are not part of WordPress: %3$s. Missing files: %4$s.', 'enginescript-site-optimizer' ),
				es_optimizer_autoload_format_time( $scan['time'] ),
				number_format_i18n( $wrong['changed'] ),
				number_format_i18n( $wrong['unknown'] ),
				number_format_i18n( $wrong['missing'] )
			)
		) . '</p>',
		'actions'     => sprintf( '<p><a href="%1$s">%2$s</a></p>', esc_url( es_optimizer_core_page_url() ), esc_html__( 'See the files, or check them again', 'enginescript-site-optimizer' ) ),
		'test'        => 'es_optimizer_core_files',
	];
}
