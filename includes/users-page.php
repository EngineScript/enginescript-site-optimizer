<?php
/**
 * The Users tab of Settings > Site Optimizer: accounts that look like bots, on single sites.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the address of the Users tab, with the given query arguments.
 *
 * @since 2.6.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_users_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'users',
			],
			$args
		),
		admin_url( 'options-general.php' )
	);
}

/**
 * Handle a submitted Users action, then redirect back with its result, or send a CSV export.
 *
 * @since 2.6.0
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect and a download must end the request.
 */
function es_optimizer_users_handle_request(): void {
	$redirect = es_optimizer_users_process_request();

	if ( null !== $redirect ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Check and apply a submitted Users action.
 *
 * @since 2.6.0
 * @return string|null Address to redirect to with the result, or null when nothing was submitted.
 */
function es_optimizer_users_process_request(): ?string {
	if ( ! es_optimizer_users_available() || ! es_optimizer_users_is_submission() ) {
		return null;
	}

	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'list_users' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to manage users.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_users' );

	$submission = es_optimizer_users_read_submission();
	$view       = $submission['view'];

	return match ( $submission['action'] ) {
		'scan' => es_optimizer_users_notice_url( $view, es_optimizer_users_scan() ? 'scanned' : 'scan_failed' ),
		'check_mail' => es_optimizer_users_mail_url( $view ),
		'save_domains' => es_optimizer_users_notice_url( $view, es_optimizer_users_save_domains( $submission['domains'] ) ? 'domains_saved' : 'domains_failed' ),
		'export' => es_optimizer_users_export( $submission ),
		'block', 'unblock', 'real', 'unreal', 'delete' => es_optimizer_users_apply_submission( $submission ),
		default => es_optimizer_autoload_unknown_action(),
	};
}

/**
 * Check whether the request submits a Users form.
 *
 * @since 2.6.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only the request method and whether the form's action field is present.
 * @return bool Whether a Users form was posted.
 */
function es_optimizer_users_is_submission(): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detects the form; the caller checks the nonce before reading it.
	return isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_users_action'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
}

/**
 * Read the submitted action. Called only after the capability and nonce checks.
 *
 * @since 2.6.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the submitted form.
 * @return array{action: string, ids: mixed, view: string, confirm: bool, domains: string} The action key, the user IDs as submitted, the list shown, whether deletion was confirmed, and the entered domains.
 */
function es_optimizer_users_read_submission(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller has checked the nonce.
	$view = es_optimizer_users_posted_key( 'es_view' );
	// Each ID is checked to be a string of digits or an integer, so nothing else is read from it.
	$ids     = isset( $_POST['user_ids'] ) ? wp_unslash( $_POST['user_ids'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- See above.
	$domains = isset( $_POST['es_allowed_domains'] ) && is_string( $_POST['es_allowed_domains'] ) ? sanitize_textarea_field( wp_unslash( $_POST['es_allowed_domains'] ) ) : '';
	$confirm = isset( $_POST['es_confirm_delete'] ) && '1' === $_POST['es_confirm_delete'];
	// phpcs:enable

	return [
		'action'  => es_optimizer_users_posted_key( 'es_optimizer_users_action' ),
		'ids'     => $ids,
		'view'    => in_array( $view, [ 'blocked', 'real' ], true ) ? $view : 'flagged',
		'confirm' => $confirm,
		'domains' => $domains,
	];
}

/**
 * Read a posted key field. Called only after the capability and nonce checks.
 *
 * @since 2.6.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads one field of the submitted form.
 * @param string $name Field name.
 * @return string Key, or an empty string when the field is missing.
 */
function es_optimizer_users_posted_key( string $name ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller has checked the nonce.
	return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_key( wp_unslash( $_POST[ $name ] ) ) : '';
}

/**
 * Apply a change to the selected users. Deleting needs the confirmation box.
 *
 * @since 2.6.0
 * @param array{action: string, ids: mixed, view: string, confirm: bool, domains: string} $submission Submitted form.
 * @return string Address that shows the result.
 */
function es_optimizer_users_apply_submission( array $submission ): string {
	if ( 'delete' === $submission['action'] && ! $submission['confirm'] ) {
		return es_optimizer_users_notice_url( $submission['view'], 'confirm_delete' );
	}

	$result = es_optimizer_users_apply( $submission['action'], $submission['ids'] );
	$args   = [
		'view'       => $submission['view'],
		'es_action'  => $submission['action'],
		'es_changed' => count( $result['changed'] ),
	];

	foreach ( $result['skipped'] as $reason => $count ) {
		$args[ 'es_skipped_' . $reason ] = $count;
	}

	return es_optimizer_users_page_url( $args );
}

/**
 * Check the next mail domains and build the address that reports it.
 *
 * @since 2.6.0
 * @param string $view List shown.
 * @return string Admin URL.
 */
function es_optimizer_users_mail_url( string $view ): string {
	$checked = es_optimizer_users_check_next_domains();

	return null === $checked ? es_optimizer_users_notice_url( $view, 'no_scan' ) : es_optimizer_users_page_url(
		[
			'view'       => $view,
			'es_notice'  => 'mail_checked',
			'es_checked' => $checked,
		]
	);
}

/**
 * Save the domains the administrator marked as normal.
 *
 * @since 2.6.0
 * @param string $text Entered text.
 * @return bool Whether the list is stored.
 */
function es_optimizer_users_save_domains( string $text ): bool {
	$domains = es_optimizer_users_read_domain_list( $text );

	return update_option( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION, $domains, false ) || get_option( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ) === $domains;
}

/**
 * Send the selected users, or every user of the list shown, as a CSV download, and end the request.
 *
 * @since 2.6.0
 * @SuppressWarnings("PHPMD.ExitExpression") The download must end the request.
 * @param array{action: string, ids: mixed, view: string, confirm: bool, domains: string} $submission Submitted form.
 */
function es_optimizer_users_export( array $submission ): never {
	$scan    = es_optimizer_users_get_scan();
	$flagged = null === $scan ? [] : $scan['users'];
	$result  = [
		'changed' => [],
		'skipped' => [],
	];
	$ids     = es_optimizer_users_normalize_ids( $submission['ids'], $result );

	if ( [] === $ids ) {
		$ids = array_slice( es_optimizer_users_view_ids( $submission['view'], $flagged ), 0, 5000 );
	}

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="site-optimizer-users-' . gmdate( 'Y-m-d' ) . '.csv"' );

	$output = fopen( 'php://output', 'w' );

	if ( false !== $output ) {
		foreach ( es_optimizer_users_csv_rows( $ids, $flagged ) as $row ) {
			fputcsv( $output, $row, ',', '"', '' ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_fputcsv -- Writes the download to php://output, not to a file.
		}

		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output, not a file.
	}

	exit;
}

/**
 * Get the users of a list.
 *
 * @since 2.6.0
 * @param string                                                                     $view    'flagged', 'blocked', or 'real'.
 * @param array<int, array{score: int, signals: array<int, string>, domain: string}> $flagged Flagged users from the scan.
 * @return array<int, int> User IDs.
 */
function es_optimizer_users_view_ids( string $view, array $flagged ): array {
	return match ( $view ) {
		'blocked' => es_optimizer_users_marked( ES_SITE_OPTIMIZER_USERS_BLOCKED_META ),
		'real' => es_optimizer_users_marked( ES_SITE_OPTIMIZER_USERS_REAL_META ),
		default => array_keys( $flagged ),
	};
}

/**
 * Build the address that shows a notice.
 *
 * @since 2.6.0
 * @param string $view   List shown.
 * @param string $notice Notice code.
 * @return string Admin URL.
 */
function es_optimizer_users_notice_url( string $view, string $notice ): string {
	return es_optimizer_users_page_url(
		[
			'view'      => $view,
			'es_notice' => $notice,
		]
	);
}

/**
 * Get the label of each signal.
 *
 * @since 2.6.0
 * @return array<string, string> Label by signal code.
 */
function es_optimizer_users_signal_labels(): array {
	return [
		'disposable'         => __( 'Disposable mail address', 'enginescript-site-optimizer' ),
		'no_mail'            => __( 'Mail domain cannot receive mail', 'enginescript-site-optimizer' ),
		'abused_tld'         => __( 'Domain ending often used for spam', 'enginescript-site-optimizer' ),
		'domain_burst'       => __( 'Many sign-ups from this domain in one hour', 'enginescript-site-optimizer' ),
		'registration_burst' => __( 'Ten or more sign-ups in the same minute', 'enginescript-site-optimizer' ),
		'profile_link'       => __( 'Website or link in the profile', 'enginescript-site-optimizer' ),
		'uncommon_tld'       => __( 'Uncommon domain ending', 'enginescript-site-optimizer' ),
		'random_address'     => __( 'Random-looking address', 'enginescript-site-optimizer' ),
		'duplicate_address'  => __( 'Same mailbox as another account', 'enginescript-site-optimizer' ),
		'random_name'        => __( 'Random-looking name', 'enginescript-site-optimizer' ),
		'uncommon_provider'  => __( 'Not a common mail provider', 'enginescript-site-optimizer' ),
	];
}

/**
 * Get the message for a reason a user was skipped.
 *
 * @since 2.6.0
 * @param string $reason Reason code.
 * @param int    $count  Number of users.
 * @return string Message, or an empty string for an unknown reason.
 */
function es_optimizer_users_get_skip_message( string $reason, int $count ): string {
	$message = match ( $reason ) {
		/* translators: %d: Number of users. */
		'not_user' => _n( '%d user was skipped: the account no longer exists.', '%d users were skipped: the accounts no longer exist.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of users. */
		'current_user' => _n( '%d user was skipped: that is your own account.', '%d users were skipped: that is your own account.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of users. */
		'role' => _n( '%d user was skipped: only Subscribers and Customers can be changed here.', '%d users were skipped: only Subscribers and Customers can be changed here.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of users. */
		'content' => _n( '%d user was skipped: the account has posts, comments, orders, or course data.', '%d users were skipped: the accounts have posts, comments, orders, or course data.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of users. */
		'no_permission' => _n( '%d user was skipped: your account may not change it.', '%d users were skipped: your account may not change them.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of users. */
		'not_blocked' => _n( '%d user was skipped: only blocked users can be deleted. Block it first.', '%d users were skipped: only blocked users can be deleted. Block them first.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of users. */
		'blocked' => _n( '%d user was skipped: a blocked user cannot be marked as real. Unblock it first.', '%d users were skipped: blocked users cannot be marked as real. Unblock them first.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of users. */
		'failed' => _n( '%d user could not be changed. Try again.', '%d users could not be changed. Try again.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of entries. */
		'invalid' => _n( '%d entry was not a user ID or was over the limit of 200 users per change.', '%d entries were not user IDs or were over the limit of 200 users per change.', $count, 'enginescript-site-optimizer' ),
		default => '',
	};

	return '' === $message ? '' : sprintf( $message, $count );
}

/**
 * Get the message for what an action did.
 *
 * @since 2.6.0
 * @param string $action  'block', 'unblock', 'real', 'unreal', or 'delete'.
 * @param int    $changed Number of users changed.
 * @return string Message.
 */
function es_optimizer_users_get_changed_message( string $action, int $changed ): string {
	$message = match ( $action ) {
		/* translators: %d: Number of users. */
		'block' => _n( '%d user was blocked and signed out. It can no longer log in, reset its password, or use application passwords.', '%d users were blocked and signed out. They can no longer log in, reset their passwords, or use application passwords.', $changed, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of users. */
		'unblock' => _n( '%d user was unblocked.', '%d users were unblocked.', $changed, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of users. */
		'real' => _n( '%d user was marked as real and is left out of future scans.', '%d users were marked as real and are left out of future scans.', $changed, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of users. */
		'unreal' => _n( '%d user is no longer marked as real and will be scanned again.', '%d users are no longer marked as real and will be scanned again.', $changed, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of users. */
		default => _n( '%d user was deleted permanently.', '%d users were deleted permanently.', $changed, 'enginescript-site-optimizer' ),
	};

	return sprintf( $message, $changed );
}

/**
 * Get the message of a notice.
 *
 * @since 2.6.0
 * @param string $notice  Notice code.
 * @param int    $checked Domains checked, for 'mail_checked'.
 * @return string Message.
 */
function es_optimizer_users_get_notice_message( string $notice, int $checked = 0 ): string {
	return match ( $notice ) {
		'scanned' => __( 'The users were scanned.', 'enginescript-site-optimizer' ),
		'scan_failed' => __( 'The users could not be scanned. Try again.', 'enginescript-site-optimizer' ),
		/* translators: %d: Number of mail domains. */
		'mail_checked' => sprintf( _n( '%d mail domain was checked.', '%d mail domains were checked.', $checked, 'enginescript-site-optimizer' ), $checked ),
		'no_scan' => __( 'Scan the users first.', 'enginescript-site-optimizer' ),
		'domains_saved' => __( 'The normal domains were saved. Scan again to apply them.', 'enginescript-site-optimizer' ),
		'domains_failed' => __( 'The normal domains could not be saved. Try again.', 'enginescript-site-optimizer' ),
		default => __( 'Nothing was deleted: tick the box that confirms deleted users cannot be restored.', 'enginescript-site-optimizer' ),
	};
}

/**
 * Turn the redirect's query arguments into the lines of a notice.
 *
 * @since 2.6.0
 * @return array{lines: array<int, string>, type: string}|null Lines and type, or null when the page was not reached by a redirect.
 */
function es_optimizer_users_get_result_lines(): ?array {
	$notice  = es_optimizer_autoload_query_key( 'es_notice' );
	$changed = es_optimizer_autoload_query_int( 'es_changed' );

	if ( '' !== $notice ) {
		return [
			'lines' => [ es_optimizer_users_get_notice_message( $notice, es_optimizer_autoload_query_int( 'es_checked' ) ?? 0 ) ],
			'type'  => in_array( $notice, [ 'scanned', 'mail_checked', 'domains_saved' ], true ) ? 'success' : 'error',
		];
	}

	if ( null === $changed ) {
		return null;
	}

	$lines = array_merge(
		$changed > 0 ? [ es_optimizer_users_get_changed_message( es_optimizer_autoload_query_key( 'es_action' ), $changed ) ] : [],
		es_optimizer_users_get_skip_lines()
	);

	return [
		'lines' => [] === $lines ? [ __( 'Nothing was selected, so nothing was changed.', 'enginescript-site-optimizer' ) ] : $lines,
		'type'  => 0 === $changed || count( $lines ) > 1 ? 'warning' : 'success',
	];
}

/**
 * Read the skipped counts from the redirect's query arguments, as notice lines.
 *
 * @since 2.6.0
 * @return array<int, string> One line per reason with a count.
 */
function es_optimizer_users_get_skip_lines(): array {
	$lines = [];

	foreach ( [ 'not_user', 'current_user', 'role', 'content', 'no_permission', 'not_blocked', 'blocked', 'failed', 'invalid' ] as $reason ) {
		$count = es_optimizer_autoload_query_int( 'es_skipped_' . $reason ) ?? 0;

		if ( $count > 0 ) {
			$lines[] = es_optimizer_users_get_skip_message( $reason, $count );
		}
	}

	return $lines;
}

/**
 * Get the help text of the tab: what it does, its effect, and its performance.
 *
 * @since 2.6.0
 * @since 2.7.1 Adds a summary, which is always shown.
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_users_get_help(): array {
	return [
		'summary'     => __( 'Find accounts that are probably bots, block them, and delete the blocked ones.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Finds accounts that are probably bots. Only Subscribers and Customers are checked, and only those with no posts, comments, WooCommerce orders, or Sensei LMS course enrolment or progress: accounts with content are never listed. Each account gets a score from the signals it shows, such as a disposable or uncommon mail address, a domain ending often used for spam, many sign-ups in the same minute, or a link in the profile, and the list shows which signals each account hit. A single weak signal, such as a work address at an uncommon domain, is normal for real people; look at the signals before you act.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'Blocking an account signs it out and stops it from logging in, resetting its password, or using application passwords; it can be unblocked at any time. Only blocked accounts can be deleted, so every deletion has a step that can be undone before it. Every account is checked again just before it is changed. Deleting an account removes it and its profile data permanently; export the list first if you want a record. "Mark as real" leaves an account out of future scans. Deleting the plugin unblocks every blocked account and removes the marks.', 'enginescript-site-optimizer' ),
		'performance' => __( 'Bot accounts slow nothing down by themselves, but they fill the users tables, newsletters, and member lists, and can be used later for spam. Scanning reads every user once, when you ask, in pages of 2,000, and keeps the result; on a site with 100,000 users it can take some seconds. Checking whether mail domains can receive mail asks DNS about up to 50 domains per click and keeps each answer for a week. A blocked account costs one extra check when it tries to log in.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Render the Users tab of the settings page.
 *
 * The settings page checks the capability before it prints any tab.
 *
 * @since 2.6.0
 */
function es_optimizer_users_render_tab(): void {
	$view    = es_optimizer_users_read_view();
	$scan    = es_optimizer_users_get_scan();
	$blocked = es_optimizer_users_marked( ES_SITE_OPTIMIZER_USERS_BLOCKED_META );
	$real    = es_optimizer_users_marked( ES_SITE_OPTIMIZER_USERS_REAL_META );
	$result  = es_optimizer_users_get_result_lines();

	if ( null !== $result ) {
		echo '<div class="notice notice-' . esc_attr( $result['type'] ) . '">';

		foreach ( $result['lines'] as $line ) {
			echo '<p>' . esc_html( $line ) . '</p>';
		}

		echo '</div>';
	}

	es_optimizer_render_tab_help( __( 'Users', 'enginescript-site-optimizer' ), es_optimizer_users_get_help() );
	es_optimizer_users_render_uninstall_notice( count( $blocked ) );
	es_optimizer_users_render_scan_panel( $view, $scan );
	es_optimizer_users_render_domains_form( $view );
	es_optimizer_render_list_title( __( 'Accounts', 'enginescript-site-optimizer' ) );
	es_optimizer_users_render_views( $view, null === $scan ? 0 : count( $scan['users'] ), count( $blocked ), count( $real ) );
	es_optimizer_users_render_list( $view, null === $scan ? [] : $scan['users'], 'blocked' === $view['view'] ? $blocked : $real );
}

/**
 * Read the list, filter, and page the tab shows.
 *
 * @since 2.6.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the view parameters; each is reduced to a known value or a number.
 * @return array{view: string, signal: string, min_score: int, paged: int} View parameters.
 */
function es_optimizer_users_read_view(): array {
	$view   = es_optimizer_autoload_query_key( 'view' );
	$signal = es_optimizer_autoload_query_key( 'es_signal' );

	return [
		'view'      => in_array( $view, [ 'blocked', 'real' ], true ) ? $view : 'flagged',
		'signal'    => array_key_exists( $signal, es_optimizer_users_signal_weights() ) ? $signal : '',
		'min_score' => min( 20, max( 1, es_optimizer_autoload_query_int( 'es_min_score' ) ?? 1 ) ),
		'paged'     => max( 1, es_optimizer_autoload_query_int( 'paged' ) ?? 1 ),
	];
}

/**
 * Print the warning about uninstalling while users are blocked.
 *
 * @since 2.7.1
 * @param int $blocked Number of blocked users.
 */
function es_optimizer_users_render_uninstall_notice( int $blocked ): void {
	if ( $blocked > 0 ) {
		/* translators: %s: Number of blocked users. */
		echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( _n( '%s user is blocked. Deleting Site Optimizer unblocks it; deactivating it lets it log in while the plugin is inactive.', '%s users are blocked. Deleting Site Optimizer unblocks them; deactivating it lets them log in while the plugin is inactive.', $blocked, 'enginescript-site-optimizer' ), number_format_i18n( $blocked ) ) ) . '</p></div>';
	}
}

/**
 * Print a one-button form that posts an action with the tab's nonce.
 *
 * @since 2.6.0
 * @param string                                                          $action Action key.
 * @param string                                                          $label  Button text.
 * @param array{view: string, signal: string, min_score: int, paged: int} $view   View parameters.
 */
function es_optimizer_users_render_action_button( string $action, string $label, array $view ): void {
	echo '<form method="post" action="' . esc_url( es_optimizer_users_page_url() ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	wp_nonce_field( 'es_optimizer_users' );
	echo '<input type="hidden" name="es_optimizer_users_action" value="' . esc_attr( $action ) . '" />';
	echo '<input type="hidden" name="es_view" value="' . esc_attr( $view['view'] ) . '" />';
	submit_button( $label, 'secondary', '', false );
	echo '</form>';
}

/**
 * Print when the users were last scanned, and the scan and mail-check buttons.
 *
 * @since 2.6.0
 * @param array{view: string, signal: string, min_score: int, paged: int}                                                                        $view View parameters.
 * @param array{time: int, seconds: float, scanned: int, users: array<int, array{score: int, signals: array<int, string>, domain: string}>}|null $scan The last scan.
 */
function es_optimizer_users_render_scan_panel( array $view, ?array $scan ): void {
	echo '<div class="es-optimizer-users-scan">';

	if ( null === $scan ) {
		echo '<p>' . esc_html__( 'The users have not been scanned yet.', 'enginescript-site-optimizer' ) . '</p>';
		es_optimizer_users_render_action_button( 'scan', __( 'Scan users', 'enginescript-site-optimizer' ), $view );
		es_optimizer_users_render_scan_note();
		echo '</div>';

		return;
	}

	$unchecked = count( es_optimizer_users_unchecked_domains( $scan['users'] ) );

	printf(
		'<p>%s</p>',
		esc_html(
			sprintf(
				/* translators: 1: Date and time, 2: Number of users checked, 3: Number flagged, 4: Seconds. */
				__( 'Scanned %1$s: %2$s Subscribers and Customers without content checked, %3$s flagged, in %4$s seconds.', 'enginescript-site-optimizer' ),
				es_optimizer_autoload_format_time( $scan['time'] ),
				number_format_i18n( $scan['scanned'] ),
				number_format_i18n( count( $scan['users'] ) ),
				number_format_i18n( $scan['seconds'], 2 )
			)
		)
	);
	es_optimizer_users_render_action_button( 'scan', __( 'Scan again', 'enginescript-site-optimizer' ), $view );
	es_optimizer_users_render_scan_note();

	if ( $unchecked > 0 ) {
		/* translators: %s: Number of uncommon mail domains not checked yet. */
		echo '<p>' . esc_html( sprintf( _n( 'Optional second step: the scan found %s uncommon mail domain that has not been checked. Checking asks DNS whether it can receive mail, up to 50 domains or about 15 seconds per click, and flags accounts whose domain cannot.', 'Optional second step: the scan found %s uncommon mail domains that have not been checked. Checking asks DNS whether they can receive mail, up to 50 domains or about 15 seconds per click, and flags accounts whose domain cannot.', $unchecked, 'enginescript-site-optimizer' ), number_format_i18n( $unchecked ) ) ) . '</p>';
		es_optimizer_users_render_action_button( 'check_mail', __( 'Check the next uncommon mail domains', 'enginescript-site-optimizer' ), $view );
	}

	echo '</div>';
}

/**
 * Print the note beside the scan button that the scan can take long.
 *
 * @since 2.8.0
 */
function es_optimizer_users_render_scan_note(): void {
	echo '<span class="description">' . esc_html__( 'With very many users this can take a while.', 'enginescript-site-optimizer' ) . '</span>';
}

/**
 * Print the form for domains that count as normal, such as a company's own domain.
 *
 * @since 2.6.0
 * @param array{view: string, signal: string, min_score: int, paged: int} $view View parameters.
 */
function es_optimizer_users_render_domains_form( array $view ): void {
	$domains = array_filter( es_optimizer_users_stored( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ), is_string( ... ) );
	?>
	<form method="post" action="<?php echo esc_url( es_optimizer_users_page_url() ); ?>">
		<?php wp_nonce_field( 'es_optimizer_users' ); ?>
		<input type="hidden" name="es_optimizer_users_action" value="save_domains" />
		<input type="hidden" name="es_view" value="<?php echo esc_attr( $view['view'] ); ?>" />
		<p>
			<label for="es-optimizer-users-domains"><?php esc_html_e( 'Mail domains that count as normal, one per line (for example your company or a client). Your site\'s own domain always does.', 'enginescript-site-optimizer' ); ?></label><br />
			<textarea id="es-optimizer-users-domains" name="es_allowed_domains" rows="3" cols="50"><?php echo esc_textarea( implode( "\n", $domains ) ); ?></textarea>
		</p>
		<?php submit_button( __( 'Save normal domains', 'enginescript-site-optimizer' ), 'secondary', '', false ); ?>
	</form>
	<?php
}

/**
 * Print the links between the tab's three lists.
 *
 * @since 2.6.0
 * @param array{view: string, signal: string, min_score: int, paged: int} $view    View parameters.
 * @param int                                                             $flagged Flagged users.
 * @param int                                                             $blocked Blocked users.
 * @param int                                                             $real    Users marked as real.
 */
function es_optimizer_users_render_views( array $view, int $flagged, int $blocked, int $real ): void {
	$labels = [
		/* translators: %s: Number of users. */
		'flagged' => sprintf( __( 'Flagged (%s)', 'enginescript-site-optimizer' ), number_format_i18n( $flagged ) ),
		/* translators: %s: Number of users. */
		'blocked' => sprintf( __( 'Blocked users (%s)', 'enginescript-site-optimizer' ), number_format_i18n( $blocked ) ),
		/* translators: %s: Number of users. */
		'real'    => sprintf( __( 'Marked as real (%s)', 'enginescript-site-optimizer' ), number_format_i18n( $real ) ),
	];

	$links = [];

	foreach ( $labels as $key => $label ) {
		$links[ $key ] = [ es_optimizer_users_page_url( [ 'view' => $key ] ), $label ];
	}

	es_optimizer_render_link_row( __( 'User lists', 'enginescript-site-optimizer' ), $links, $view['view'] );
}

/**
 * Get the rows of the list shown: flagged users filtered and sorted by score, or the marked users.
 *
 * @since 2.6.0
 * @param array{view: string, signal: string, min_score: int, paged: int}            $view    View parameters.
 * @param array<int, array{score: int, signals: array<int, string>, domain: string}> $flagged Flagged users from the scan.
 * @param array<int, int>                                                            $marked  Blocked or marked users, for those lists.
 * @return array<int, array{id: int, score: int, signals: array<int, string>}> Rows.
 */
function es_optimizer_users_rows( array $view, array $flagged, array $marked ): array {
	if ( 'flagged' !== $view['view'] ) {
		return array_map(
			static fn ( int $user_id ): array => [
				'id'      => $user_id,
				'score'   => $flagged[ $user_id ]['score'] ?? 0,
				'signals' => $flagged[ $user_id ]['signals'] ?? [],
			],
			$marked
		);
	}

	$rows = [];

	foreach ( $flagged as $user_id => $entry ) {
		if ( $entry['score'] >= $view['min_score'] && ( '' === $view['signal'] || in_array( $view['signal'], $entry['signals'], true ) ) ) {
			$rows[] = [
				'id'      => $user_id,
				'score'   => $entry['score'],
				'signals' => $entry['signals'],
			];
		}
	}

	return $rows;
}

/**
 * Get the columns of the list, after its checkbox column.
 *
 * @since 2.7.1
 * @return array<string, string> Column headings, keyed by column ID.
 */
function es_optimizer_users_columns(): array {
	return [
		'username'   => __( 'Username', 'enginescript-site-optimizer' ),
		'email'      => __( 'Email', 'enginescript-site-optimizer' ),
		'registered' => __( 'Registered', 'enginescript-site-optimizer' ),
		'score'      => __( 'Score', 'enginescript-site-optimizer' ),
		'signals'    => __( 'Signals', 'enginescript-site-optimizer' ),
		'status'     => __( 'Status', 'enginescript-site-optimizer' ),
	];
}

/**
 * Print the filter, the list, and its buttons.
 *
 * @since 2.6.0
 * @param array{view: string, signal: string, min_score: int, paged: int}            $view    View parameters.
 * @param array<int, array{score: int, signals: array<int, string>, domain: string}> $flagged Flagged users from the scan.
 * @param array<int, int>                                                            $marked  Blocked or marked users, for those lists.
 */
function es_optimizer_users_render_list( array $view, array $flagged, array $marked ): void {
	$rows  = es_optimizer_users_rows( $view, $flagged, $marked );
	$pages = max( 1, (int) ceil( count( $rows ) / 100 ) );
	$paged = min( $view['paged'], $pages );
	$shown = array_slice( $rows, ( $paged - 1 ) * 100, 100 );

	if ( 'flagged' === $view['view'] ) {
		es_optimizer_users_render_filter_form( $view );
	}

	?>
	<form method="post" action="<?php echo esc_url( es_optimizer_users_page_url( [ 'view' => $view['view'] ] ) ); /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */ ?>">
		<?php wp_nonce_field( 'es_optimizer_users' ); ?>
		<input type="hidden" name="es_view" value="<?php echo esc_attr( $view['view'] ); ?>" />
		<?php
		if ( [] !== $shown ) {
			es_optimizer_users_render_buttons( $view['view'], 'es-optimizer-users-confirm-delete-top' );
		}
		?>
		<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title">
			<thead>
				<tr>
					<td class="manage-column column-cb check-column">
						<input id="es-optimizer-users-select-all" type="checkbox" />
						<label for="es-optimizer-users-select-all"><span class="screen-reader-text"><?php esc_html_e( 'Select all users on this page', 'enginescript-site-optimizer' ); ?></span></label>
					</td>
					<?php es_optimizer_render_list_headings( es_optimizer_users_columns() ); ?>
				</tr>
			</thead>
			<tbody>
				<?php
				if ( [] === $shown ) {
					es_optimizer_render_empty_row( es_optimizer_users_columns(), __( 'No users to show.', 'enginescript-site-optimizer' ) );
				}

				// Two queries read all users on the page and their meta, instead of two per user.
				cache_users( array_column( $shown, 'id' ) );

				foreach ( $shown as $row ) {
					es_optimizer_users_render_row( $row );
				}
				?>
			</tbody>
		</table>
		<?php
		if ( [] !== $shown ) {
			es_optimizer_users_render_buttons( $view['view'], 'es-optimizer-users-confirm-delete' );
		}
		?>
		<p>
			<?php
			/* translators: 1: Current page number, 2: Number of pages, 3: Number of users. */
			echo esc_html( sprintf( __( 'Page %1$s of %2$s (%3$s users).', 'enginescript-site-optimizer' ), number_format_i18n( $paged ), number_format_i18n( $pages ), number_format_i18n( count( $rows ) ) ) );
			es_optimizer_users_render_page_links( $view, $paged, $pages );
			?>
		</p>
	</form>
	<?php
}

/**
 * Print the signal and score filter of the flagged list.
 *
 * @since 2.6.0
 * @param array{view: string, signal: string, min_score: int, paged: int} $view View parameters.
 */
function es_optimizer_users_render_filter_form( array $view ): void {
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="es-optimizer-users-filter">
		<input type="hidden" name="page" value="es-optimizer-settings" />
		<input type="hidden" name="tab" value="users" />
		<p>
			<label for="es-optimizer-users-signal"><?php esc_html_e( 'Signal', 'enginescript-site-optimizer' ); ?></label>
			<select id="es-optimizer-users-signal" name="es_signal">
				<option value=""><?php esc_html_e( 'Any', 'enginescript-site-optimizer' ); ?></option>
				<?php foreach ( es_optimizer_users_signal_labels() as $code => $label ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>"<?php selected( $code, $view['signal'] ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label for="es-optimizer-users-min-score"><?php esc_html_e( 'Score at least', 'enginescript-site-optimizer' ); ?></label>
			<input type="number" id="es-optimizer-users-min-score" name="es_min_score" min="1" max="20" value="<?php echo esc_attr( (string) $view['min_score'] ); ?>" />
			<?php submit_button( __( 'Filter', 'enginescript-site-optimizer' ), 'secondary', '', false ); ?>
		</p>
	</form>
	<?php
}

/**
 * Print one row of the list.
 *
 * @since 2.6.0
 * @param array{id: int, score: int, signals: array<int, string>} $row Row.
 */
function es_optimizer_users_render_row( array $row ): void {
	$user = get_userdata( $row['id'] );

	if ( ! $user instanceof WP_User ) {
		return;
	}

	$labels   = es_optimizer_users_signal_labels();
	$field_id = 'es-optimizer-user-' . $row['id'];
	$signals  = array_map( static fn ( string $code ): string => $labels[ $code ] ?? $code, $row['signals'] );
	$status   = match ( true ) {
		es_optimizer_users_is_blocked( $row['id'] ) => __( 'Blocked', 'enginescript-site-optimizer' ),
		'' !== es_optimizer_autoload_to_string( get_user_meta( $row['id'], ES_SITE_OPTIMIZER_USERS_REAL_META, true ) ) => __( 'Marked as real', 'enginescript-site-optimizer' ),
		default => __( 'Active', 'enginescript-site-optimizer' ),
	};
	?>
	<tr>
		<th scope="row" class="check-column">
			<input id="<?php echo esc_attr( $field_id ); ?>" type="checkbox" name="user_ids[]" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
			<label for="<?php echo esc_attr( $field_id ); ?>"><span class="screen-reader-text">
				<?php
				/* translators: %s: Username. */
				echo esc_html( sprintf( __( 'Select user %s', 'enginescript-site-optimizer' ), $user->user_login ) ); /* nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string */
				?>
			</span></label>
		</th>
		<td class="column-username column-primary"><strong><a class="row-title" href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $row['id'] ) ); ?>"><?php echo esc_html( $user->user_login ); ?></a></strong><?php es_optimizer_render_row_toggle(); ?></td>
		<?php
		es_optimizer_render_list_cells(
			es_optimizer_users_columns(),
			[
				'email'      => $user->user_email,
				'registered' => es_optimizer_users_registered_label( $user->user_registered ),
				'score'      => (string) $row['score'],
				'signals'    => [] === $signals ? '–' : implode( '; ', $signals ),
				'status'     => $status,
			]
		);
		?>
	</tr>
	<?php
}

/**
 * Describe when an account was registered.
 *
 * @since 2.7.1
 * @param string $registered Date and time, which WordPress stores in UTC.
 * @return string Date and time in the site's time zone, or a dash for an account without a date.
 */
function es_optimizer_users_registered_label( string $registered ): string {
	$time = '' === $registered ? 0 : (int) strtotime( $registered . ' UTC' );

	return $time > 0 ? es_optimizer_autoload_format_time( $time ) : '–';
}

/**
 * Print the buttons of a list, which stand above and below it.
 *
 * @since 2.6.0
 * @since 2.7.1 The $confirm_id parameter.
 * @param string $shown      'flagged', 'blocked', or 'real'.
 * @param string $confirm_id ID of the box that confirms a deletion, which the "Blocked users" list has.
 */
function es_optimizer_users_render_buttons( string $shown, string $confirm_id ): void {
	$buttons = match ( $shown ) {
		'blocked' => [
			'unblock' => __( 'Unblock the selected users', 'enginescript-site-optimizer' ),
			'delete'  => __( 'Delete the selected users permanently', 'enginescript-site-optimizer' ),
			'export'  => __( 'Export as CSV (the selected users, or all in this list)', 'enginescript-site-optimizer' ),
		],
		'real' => [
			'unreal' => __( 'Remove the mark from the selected users', 'enginescript-site-optimizer' ),
		],
		default => [
			'block'  => __( 'Block the selected users', 'enginescript-site-optimizer' ),
			'real'   => __( 'Mark the selected users as real', 'enginescript-site-optimizer' ),
			'export' => __( 'Export as CSV (the selected users, or all in this list)', 'enginescript-site-optimizer' ),
		],
	};

	if ( 'blocked' === $shown ) {
		echo '<p><input id="' . esc_attr( $confirm_id ) . '" type="checkbox" name="es_confirm_delete" value="1" /> ';
		echo '<label for="' . esc_attr( $confirm_id ) . '">' . esc_html__( 'I understand that deleted users and their profile data cannot be restored.', 'enginescript-site-optimizer' ) . '</label></p>';
	}

	echo '<p>';

	foreach ( $buttons as $action => $label ) {
		echo '<button type="submit" class="button" name="es_optimizer_users_action" value="' . esc_attr( $action ) . '">' . esc_html( $label ) . '</button> ';
	}

	echo '</p>';
}

/**
 * Print the previous and next page links.
 *
 * @since 2.6.0
 * @param array{view: string, signal: string, min_score: int, paged: int} $view  View parameters.
 * @param int                                                             $paged Current page.
 * @param int                                                             $pages Number of pages.
 */
function es_optimizer_users_render_page_links( array $view, int $paged, int $pages ): void {
	$base = array_filter(
		[
			'view'         => $view['view'],
			'es_signal'    => $view['signal'],
			'es_min_score' => $view['min_score'] > 1 ? $view['min_score'] : 0,
		]
	);

	if ( $paged > 1 ) {
		printf( ' <a href="%s">%s</a>', esc_url( es_optimizer_users_page_url( $base + [ 'paged' => $paged - 1 ] ) ), esc_html__( 'Previous page', 'enginescript-site-optimizer' ) );
	}

	if ( $paged < $pages ) {
		printf( ' <a href="%s">%s</a>', esc_url( es_optimizer_users_page_url( $base + [ 'paged' => $paged + 1 ] ) ), esc_html__( 'Next page', 'enginescript-site-optimizer' ) );
	}
}

/**
 * Print a line under the plugin on the Plugins screen while users are blocked: deleting the plugin unblocks them.
 *
 * @since 2.6.0
 */
function es_optimizer_users_plugin_row_notice(): void {
	global $wp_list_table;

	if ( ! es_optimizer_users_available() || ! current_user_can( 'manage_options' ) || [] === es_optimizer_users_marked( ES_SITE_OPTIMIZER_USERS_BLOCKED_META ) ) {
		return;
	}

	$columns = $wp_list_table instanceof WP_List_Table ? $wp_list_table->get_column_count() : 4;
	?>
	<tr class="plugin-update-tr active">
		<td colspan="<?php echo esc_attr( (string) $columns ); ?>" class="plugin-update colspanchange">
			<div class="notice inline notice-warning notice-alt">
				<p><?php esc_html_e( 'Site Optimizer has blocked some user accounts. Deleting the plugin unblocks them; deactivating it lets them log in while it is inactive.', 'enginescript-site-optimizer' ); ?></p>
			</div>
		</td>
	</tr>
	<?php
}
