<?php
/**
 * The Export & Import tab of Settings > Site Optimizer: the settings as a file, and the settings from one.
 *
 * A file is never kept. The page that asks before it saves carries the checked settings in its own form, and
 * they are checked again when it comes back.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the address of the Export & Import tab, with the given query arguments.
 *
 * @since 2.8.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_transfer_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'transfer',
			],
			$args
		),
		admin_url( 'options-general.php' )
	);
}

/**
 * Check whether the mail domains that count as normal belong to the settings this person may copy.
 *
 * They are set on the Users tab, which is for single sites and for people who may see the accounts.
 *
 * @since 2.8.0
 * @return bool Whether they do.
 */
function es_optimizer_transfer_with_mail(): bool {
	return es_optimizer_users_available() && current_user_can( 'list_users' );
}

/**
 * Handle a submitted form of the tab: send the file, or redirect back with a result. The question before saving is not a redirect.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect must end the request.
 */
function es_optimizer_transfer_handle_request(): void {
	$redirect = es_optimizer_transfer_process_request();

	if ( null !== $redirect ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Check and apply a submitted form of the tab.
 *
 * @since 2.8.0
 * @return string|null Address to redirect to with the result, or null when nothing was submitted or the page asks before it saves.
 */
function es_optimizer_transfer_process_request(): ?string {
	if ( ! es_optimizer_transfer_is_submission() ) {
		return null;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to copy the settings.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_transfer' );

	return match ( es_optimizer_transfer_posted_action() ) {
		'export' => es_optimizer_transfer_send(),
		'check' => es_optimizer_transfer_problem_url( es_optimizer_transfer_read( es_optimizer_transfer_uploaded_text(), es_optimizer_transfer_with_mail() )['problem'] ),
		'import' => es_optimizer_transfer_import( es_optimizer_transfer_read( es_optimizer_transfer_posted_text(), es_optimizer_transfer_with_mail() ) ),
		default => es_optimizer_autoload_unknown_action(),
	};
}

/**
 * Check whether the request submits a form of the tab.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only the request method and whether the form's action field is present.
 * @return bool Whether one was posted.
 */
function es_optimizer_transfer_is_submission(): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detects the form; the caller checks the nonce before reading it.
	return isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_transfer_action'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
}

/**
 * Read the submitted action. Called only after the capability and nonce checks.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads one field of the submitted form.
 * @return string Action key.
 */
function es_optimizer_transfer_posted_action(): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller has checked the nonce.
	return isset( $_POST['es_optimizer_transfer_action'] ) && is_string( $_POST['es_optimizer_transfer_action'] ) ? sanitize_key( wp_unslash( $_POST['es_optimizer_transfer_action'] ) ) : '';
}

/**
 * Read the settings that the question before saving carried. Called only after the capability and nonce checks.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads one field of the submitted form.
 * @return string Text of a settings file, not checked yet.
 */
function es_optimizer_transfer_posted_text(): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The caller has checked the nonce, and es_optimizer_transfer_read() checks each value.
	return isset( $_POST['es_settings'] ) && is_string( $_POST['es_settings'] ) ? wp_unslash( $_POST['es_settings'] ) : '';
}

/**
 * Read the uploaded file where PHP has put it. Called only after the capability and nonce checks.
 *
 * PHP deletes the file at the end of the request, and the plugin makes no copy.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads the path of the uploaded file.
 * @return string Text of the file, not checked yet; empty when no file arrived.
 */
function es_optimizer_transfer_uploaded_text(): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The caller has checked the nonce, and the path must be that of an uploaded file.
	$file = es_optimizer_users_as_array( $_FILES['es_settings_file'] ?? [] );
	$path = es_optimizer_autoload_to_string( $file['tmp_name'] ?? '' );

	if ( ! is_uploaded_file( $path ) ) {
		return '';
	}

	// One byte more than allowed is enough to see that a file is too large.
	return (string) file_get_contents( $path, false, null, 0, ES_SITE_OPTIMIZER_TRANSFER_MAX_BYTES + 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- The file that was just uploaded, on this server.
}

/**
 * Send the settings as a download, and end the request.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.ExitExpression") The download must end the request.
 */
function es_optimizer_transfer_send(): never {
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="site-optimizer-settings-' . gmdate( 'Y-m-d' ) . '.json"' );

	echo es_optimizer_transfer_write( es_optimizer_transfer_settings( es_optimizer_transfer_with_mail() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A JSON download, not a page.

	exit;
}

/**
 * Decide what follows on the button that checks a file: the page shows what would change, or what is wrong with the file.
 *
 * @since 2.8.0
 * @param string $problem Why the file cannot be used, or an empty string.
 * @return string|null Null to show what would change, or the address that names the problem.
 */
function es_optimizer_transfer_problem_url( string $problem ): ?string {
	return '' === $problem ? null : es_optimizer_transfer_page_url( [ 'es_notice' => $problem ] );
}

/**
 * Save the settings that were confirmed, and build the address that shows the result.
 *
 * @since 2.8.0
 * @param array{problem: string, settings: array<string, bool|array<int, string>>, skipped: array<string, array<int, string>>, dropped: array<string, int>} $read Settings from es_optimizer_transfer_read().
 * @return string Admin URL.
 */
function es_optimizer_transfer_import( array $read ): string {
	if ( '' !== $read['problem'] ) {
		return es_optimizer_transfer_page_url( [ 'es_notice' => $read['problem'] ] );
	}

	$with_mail = es_optimizer_transfer_with_mail();
	$changes   = es_optimizer_transfer_changes( $read['settings'], $with_mail );

	if ( ! es_optimizer_transfer_save( $read['settings'], $with_mail ) ) {
		return es_optimizer_transfer_page_url( [ 'es_notice' => 'import_failed' ] );
	}

	return es_optimizer_transfer_page_url( [ 'es_changed' => count( $changes ) ] );
}

/**
 * Turn the redirect's query arguments into the lines of a notice.
 *
 * @since 2.8.0
 * @return array{lines: array<int, string>, type: string}|null Lines and type, or null when the address has no result.
 */
function es_optimizer_transfer_get_result_lines(): ?array {
	$notice  = es_optimizer_autoload_query_key( 'es_notice' );
	$changed = es_optimizer_autoload_query_int( 'es_changed' ) ?? -1;

	if ( '' === $notice && $changed < 0 ) {
		return null;
	}

	$line = match ( $notice ) {
		/* translators: %s: Number of settings. */
		'' => sprintf( _n( '%s setting was changed.', '%s settings were changed.', $changed, 'enginescript-site-optimizer' ), number_format_i18n( $changed ) ),
		'no_file' => __( 'No file arrived. Choose the file and try again.', 'enginescript-site-optimizer' ),
		'too_large' => __( 'This file is too large for a settings file.', 'enginescript-site-optimizer' ),
		'newer' => __( 'This file comes from a newer version of Site Optimizer. Update the plugin on this site first.', 'enginescript-site-optimizer' ),
		'import_failed' => __( 'The settings could not all be saved. Check the file again to see what is left to change.', 'enginescript-site-optimizer' ),
		default => __( 'This is not a settings file of Site Optimizer, or it is damaged.', 'enginescript-site-optimizer' ),
	};

	return [
		'lines' => [ $line ],
		'type'  => '' === $notice ? 'success' : 'error',
	];
}

/**
 * Get the help text of the tab: what it does, its effect, and its performance.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_transfer_get_help(): array {
	return [
		'summary'     => __( 'Copy the settings of this plugin to another site, or keep a copy of them.', 'enginescript-site-optimizer' ),
		'what'        => __( 'The download holds the settings of the Front End tab, the Admin & Services tab, and the Account Privacy page, and the mail domains that count as normal on the Users tab. It holds nothing that belongs to one site: no results of scans, no options that were switched off, no blocked meta keys, and no blocked users. It names no account, password, or address of this site. The mail domains can name a company or a client, so look at the file before you give it to somebody else.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'The download changes nothing. A file you bring in replaces the settings it holds, and only after you have seen what would change. Settings that are not in the file stay as they are. Each value passes the same checks as in the settings form. To be able to go back, download the settings of this site first.', 'enginescript-site-optimizer' ),
		'performance' => __( 'Visitors do not wait for it. It reads and saves only the settings.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Render the tab: the two forms, or the question before the settings of a file are saved.
 *
 * The settings page checks the capability before it prints any page.
 *
 * @since 2.8.0
 */
function es_optimizer_transfer_render_tab(): void {
	es_optimizer_uploads_render_notice( es_optimizer_transfer_get_result_lines() );
	es_optimizer_render_tab_help( __( 'Export & Import', 'enginescript-site-optimizer' ), es_optimizer_transfer_get_help() );

	$read = es_optimizer_transfer_get_checked_file();

	if ( null !== $read ) {
		es_optimizer_transfer_render_question( $read );

		return;
	}

	es_optimizer_transfer_render_forms();
}

/**
 * Read the file whose settings wait for a confirmation.
 *
 * The form that uploads it posts to this page, which answers with the question.
 *
 * @since 2.8.0
 * @return array{problem: string, settings: array<string, bool|array<int, string>>, skipped: array<string, array<int, string>>, dropped: array<string, int>}|null What was read, or null when the page was reached in another way.
 */
function es_optimizer_transfer_get_checked_file(): ?array {
	if ( ! es_optimizer_transfer_is_submission() ) {
		return null;
	}

	check_admin_referer( 'es_optimizer_transfer' );

	return 'check' === es_optimizer_transfer_posted_action() ? es_optimizer_transfer_read( es_optimizer_transfer_uploaded_text(), es_optimizer_transfer_with_mail() ) : null;
}

/**
 * Print the form that downloads the settings, and the one that checks a file.
 *
 * @since 2.8.0
 */
function es_optimizer_transfer_render_forms(): void {
	?>
	<h3><?php esc_html_e( 'Download the settings', 'enginescript-site-optimizer' ); ?></h3>
	<form method="post" action="<?php echo esc_url( es_optimizer_transfer_page_url() ); ?>">
		<?php wp_nonce_field( 'es_optimizer_transfer' ); ?>
		<input type="hidden" name="es_optimizer_transfer_action" value="export" />
		<p><?php esc_html_e( 'The file is plain text in the JSON format, so you can read it before you use it.', 'enginescript-site-optimizer' ); ?></p>
		<?php submit_button( __( 'Download the settings', 'enginescript-site-optimizer' ), 'secondary', '', false ); ?>
	</form>

	<h3><?php esc_html_e( 'Use the settings from a file', 'enginescript-site-optimizer' ); ?></h3>
	<form method="post" action="<?php echo esc_url( es_optimizer_transfer_page_url() ); ?>" enctype="multipart/form-data">
		<?php wp_nonce_field( 'es_optimizer_transfer' ); ?>
		<input type="hidden" name="es_optimizer_transfer_action" value="check" />
		<p>
			<label for="es-optimizer-settings-file"><?php esc_html_e( 'File that was downloaded here or on another site:', 'enginescript-site-optimizer' ); ?></label><br />
			<input type="file" id="es-optimizer-settings-file" name="es_settings_file" accept=".json,application/json" required />
		</p>
		<p><?php esc_html_e( 'The next page shows what would change, and asks before it saves.', 'enginescript-site-optimizer' ); ?></p>
		<?php submit_button( __( 'Check the file', 'enginescript-site-optimizer' ), 'secondary', '', false ); ?>
	</form>
	<?php
}

/**
 * Print what a file would change, and ask before it is saved.
 *
 * @since 2.8.0
 * @param array{problem: string, settings: array<string, bool|array<int, string>>, skipped: array<string, array<int, string>>, dropped: array<string, int>} $read Settings from es_optimizer_transfer_read().
 */
function es_optimizer_transfer_render_question( array $read ): void {
	$with_mail = es_optimizer_transfer_with_mail();
	$changes   = es_optimizer_transfer_changes( $read['settings'], $with_mail );
	$absent    = count( es_optimizer_transfer_settings( $with_mail ) ) - count( $read['settings'] );

	es_optimizer_render_list_title( __( 'What would change', 'enginescript-site-optimizer' ) );
	echo '<p>' . esc_html( es_optimizer_transfer_describe( count( $changes ), $absent ) ) . '</p>';

	foreach ( es_optimizer_transfer_describe_rest( $read ) as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}

	if ( [] !== $changes ) {
		es_optimizer_transfer_render_changes( $changes );
		echo '<form method="post" action="' . esc_url( es_optimizer_transfer_page_url() ) . '">';
		wp_nonce_field( 'es_optimizer_transfer' );
		echo '<input type="hidden" name="es_optimizer_transfer_action" value="import" />';
		echo '<input type="hidden" name="es_settings" value="' . esc_attr( es_optimizer_transfer_write( $read['settings'] ) ) . '" />';
		echo '<p>';
		submit_button( __( 'Save these settings', 'enginescript-site-optimizer' ), 'primary', '', false );
		echo '</p></form>';
	}

	printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( es_optimizer_transfer_page_url() ), esc_html__( 'Go back without saving', 'enginescript-site-optimizer' ) );
}

/**
 * Say how many settings would change, and how many the file does not have.
 *
 * @since 2.8.0
 * @param int $changes Number of settings that would change.
 * @param int $absent  Number of settings that stay as they are because the file has no usable value for them.
 * @return string Sentences.
 */
function es_optimizer_transfer_describe( int $changes, int $absent ): string {
	$text = 0 === $changes
		? __( 'Nothing would change: this site already has the settings of this file.', 'enginescript-site-optimizer' )
		/* translators: %s: Number of settings. */
		: sprintf( _n( '%s setting would change. Nothing has been saved yet.', '%s settings would change. Nothing has been saved yet.', $changes, 'enginescript-site-optimizer' ), number_format_i18n( $changes ) );

	if ( $absent > 0 ) {
		/* translators: %s: Number of settings. */
		$text .= ' ' . sprintf( _n( '%s setting has no usable value in the file and stays as it is.', '%s settings have no usable value in the file and stay as they are.', $absent, 'enginescript-site-optimizer' ), number_format_i18n( $absent ) );
	}

	return $text;
}

/**
 * Name what is in the file and will not be used.
 *
 * @since 2.8.0
 * @param array{problem: string, settings: array<string, bool|array<int, string>>, skipped: array<string, array<int, string>>, dropped: array<string, int>} $read Settings from es_optimizer_transfer_read().
 * @return array<int, string> Sentences, one per paragraph.
 */
function es_optimizer_transfer_describe_rest( array $read ): array {
	$lines = [];

	foreach ( $read['skipped'] as $reason => $names ) {
		$text = match ( $reason ) {
			/* translators: 1: Number of settings, 2: Names of settings as they stand in the file. */
			'unknown' => _n( '%1$s setting in the file is skipped, because this version of the plugin does not know it: %2$s.', '%1$s settings in the file are skipped, because this version of the plugin does not know them: %2$s.', count( $names ), 'enginescript-site-optimizer' ),
			/* translators: 1: Number of settings, 2: Names of settings as they stand in the file. */
			'elsewhere' => _n( '%1$s setting in the file is skipped, because this site does not have it, or you may not change it: %2$s.', '%1$s settings in the file are skipped, because this site does not have them, or you may not change them: %2$s.', count( $names ), 'enginescript-site-optimizer' ),
			/* translators: 1: Number of settings, 2: Names of settings as they stand in the file. */
			default => _n( '%1$s setting in the file is skipped, because its value cannot be used: %2$s.', '%1$s settings in the file are skipped, because their values cannot be used: %2$s.', count( $names ), 'enginescript-site-optimizer' ),
		};

		$lines[] = sprintf( $text, number_format_i18n( count( $names ) ), implode( ', ', array_slice( $names, 0, 20 ) ) . ( count( $names ) > 20 ? ', …' : '' ) );
	}

	foreach ( $read['dropped'] as $name => $count ) {
		/* translators: 1: Name of a setting, 2: Number of entries. */
		$lines[] = sprintf( _n( '%1$s: %2$s entry is left out, because it is not allowed there or is listed twice.', '%1$s: %2$s entries are left out, because they are not allowed there or are listed twice.', $count, 'enginescript-site-optimizer' ), es_optimizer_transfer_title( $name ), number_format_i18n( $count ) );
	}

	return $lines;
}

/**
 * Get the name of a setting as its form shows it.
 *
 * @since 2.8.0
 * @param string $name Name of the setting in the file.
 * @return string Title.
 */
function es_optimizer_transfer_title( string $name ): string {
	if ( ES_SITE_OPTIMIZER_TRANSFER_MAIL_KEY === $name ) {
		return __( 'Mail domains that count as normal', 'enginescript-site-optimizer' );
	}

	$title = es_optimizer_get_field_title( $name );

	// The title of a shortcut is only the name of the page it opens.
	return in_array( $name, es_optimizer_get_menu_option_keys(), true ) ? es_optimizer_get_settings_sections()['es_optimizer_menu_shortcuts']['title'] . ': ' . $title : $title;
}

/**
 * Write the value of a setting as text, with each domain on a line of its own.
 *
 * @since 2.8.0
 * @param bool|array<int, string> $value Value.
 * @return string Text.
 */
function es_optimizer_transfer_value_text( bool|array $value ): string {
	return match ( $value ) {
		true => __( 'On', 'enginescript-site-optimizer' ),
		false => __( 'Off', 'enginescript-site-optimizer' ),
		[] => __( 'Empty list', 'enginescript-site-optimizer' ),
		default => implode( "\n", $value ),
	};
}

/**
 * Get the columns of the list of changes.
 *
 * @since 2.8.0
 * @return array<string, string> Column headings, keyed by column ID.
 */
function es_optimizer_transfer_columns(): array {
	return [
		'setting'   => __( 'Setting', 'enginescript-site-optimizer' ),
		'value_now' => __( 'Now', 'enginescript-site-optimizer' ),
		'value_new' => __( 'In the file', 'enginescript-site-optimizer' ),
	];
}

/**
 * Print the list of the settings that would change.
 *
 * @since 2.8.0
 * @param array<string, array{now: bool|array<int, string>, new: bool|array<int, string>}> $changes Both values by name.
 */
function es_optimizer_transfer_render_changes( array $changes ): void {
	$columns = es_optimizer_transfer_columns();

	echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';
	es_optimizer_render_list_headings( $columns );
	echo '</tr></thead><tbody>';

	foreach ( $changes as $name => $change ) {
		echo '<tr><td class="column-setting column-primary"><strong>' . esc_html( es_optimizer_transfer_title( $name ) ) . '</strong>';
		es_optimizer_render_row_toggle();
		echo '</td>';
		es_optimizer_render_list_cells(
			$columns,
			[
				'value_now' => es_optimizer_transfer_value_text( $change['now'] ),
				'value_new' => es_optimizer_transfer_value_text( $change['new'] ),
			]
		);
		echo '</tr>';
	}

	echo '</tbody></table>';
}
