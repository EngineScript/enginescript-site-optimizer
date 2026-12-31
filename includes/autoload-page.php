<?php
/**
 * The Autoloaded Options tab of Settings > Site Optimizer, and the uninstall warning on the Plugins screen.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the address of the Autoloaded Options tab, with the given query arguments.
 *
 * @since 2.5.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_autoload_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'autoload',
			],
			$args
		),
		admin_url( 'options-general.php' )
	);
}

/**
 * Handle a submitted change, then redirect back with its result.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect must end the request.
 */
function es_optimizer_autoload_handle_request(): void {
	$redirect = es_optimizer_autoload_process_request();

	if ( null !== $redirect ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Check and apply a submitted change.
 *
 * @since 2.5.0
 * @return string|null Address to redirect to with the result, or null when nothing was submitted or the page has to ask first.
 */
function es_optimizer_autoload_process_request(): ?string {
	if ( ! es_optimizer_autoload_is_submission() ) {
		return null;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to change autoloaded options.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_autoload' );

	$submission = es_optimizer_autoload_read_submission();

	return match ( $submission['action'] ) {
		'switch_off' => es_optimizer_autoload_switch_off_and_check( $submission['names'] ),
		'switch_on' => es_optimizer_autoload_get_result_url( 'switch_on', es_optimizer_autoload_switch_on( $submission['names'] ) ),
		'keep_off' => es_optimizer_autoload_keep_and_check( $submission['names'] ),
		'keep_stop' => es_optimizer_autoload_get_result_url( 'keep_stop', es_optimizer_autoload_set_keep( $submission['names'], false ) ),
		'delete' => es_optimizer_autoload_before_delete( $submission['names'] ),
		'delete_export' => es_optimizer_autoload_before_delete( $submission['names'] ) ?? es_optimizer_autoload_export( $submission['names'] ),
		'delete_confirmed' => es_optimizer_autoload_before_delete( $submission['names'] ) ?? es_optimizer_autoload_delete_and_check( $submission['names'], $submission['saved'] ),
		'record_start' => es_optimizer_autoload_notice_url( es_optimizer_autoload_start_recording( $submission['minutes'] ) ? 'recording_started' : 'recording_failed' ),
		'record_stop' => es_optimizer_autoload_notice_url( es_optimizer_autoload_stop_recording() ? 'recording_stopped' : 'recording_failed' ),
		'record_clear' => es_optimizer_autoload_notice_url( es_optimizer_autoload_clear_usage() ? 'results_cleared' : 'recording_failed' ),
		default => es_optimizer_autoload_unknown_action(),
	};
}

/**
 * Stop a request that names no known action.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.ExitExpression") The request must end if a custom wp_die() handler returns.
 */
function es_optimizer_autoload_unknown_action(): never {
	wp_die( esc_html__( 'Unknown action.', 'enginescript-site-optimizer' ), 400 );

	/**
	 * A custom wp_die() handler may return; the request must still end.
	 *
	 * @psalm-suppress UnevaluatedCode A custom wp_die() handler may return.
	 * @phpstan-ignore deadCode.unreachable (A custom wp_die() handler may return.)
	 */
	exit;
}

/**
 * Switch options off, check that the site still loads, and undo the change if it does not.
 *
 * @since 2.5.0
 * @param mixed $names Requested option names.
 * @return string Address that shows the result.
 */
function es_optimizer_autoload_switch_off_and_check( mixed $names ): string {
	$result = es_optimizer_autoload_switch_off( $names );
	$check  = [] === $result['changed'] ? 'none' : es_optimizer_autoload_check_site();
	$undone = 0;

	if ( 'failed' === $check ) {
		$undone = count( es_optimizer_autoload_switch_on( $result['changed'] )['changed'] );
	}

	return es_optimizer_autoload_get_result_url(
		'switch_off',
		$result,
		[
			'es_check'  => $check,
			'es_undone' => $undone,
		]
	);
}

/**
 * Keep options off from now on. When one had to be switched off again for that, check that the site still loads, and undo it if it does not.
 *
 * @since 2.8.0
 * @param mixed $names Requested option names.
 * @return string Address that shows the result.
 */
function es_optimizer_autoload_keep_and_check( mixed $names ): string {
	$result = es_optimizer_autoload_set_keep( $names, true );
	$check  = [] === $result['again'] ? 'none' : es_optimizer_autoload_check_site();

	return es_optimizer_autoload_get_result_url(
		'keep_off',
		$result,
		[
			'es_check'  => $check,
			'es_undone' => 'failed' === $check ? count( es_optimizer_autoload_switch_on( $result['again'] )['changed'] ) : 0,
		]
	);
}

/**
 * Build the address that shows a notice after a recording action.
 *
 * @since 2.5.0
 * @param string $notice Notice code.
 * @return string Admin URL.
 */
function es_optimizer_autoload_notice_url( string $notice ): string {
	return es_optimizer_autoload_page_url( [ 'es_notice' => $notice ] );
}

/**
 * Check that the home page and the dashboard still load, as a visitor and as the current administrator.
 *
 * WordPress requests both pages from the site itself, as Site Health does. Some
 * hosts block such requests; the result is then "unchecked", and nothing is undone.
 *
 * @since 2.5.0
 * @return string 'ok', 'failed' when a page answers with a server error, or 'unchecked' when a page could not be requested.
 */
function es_optimizer_autoload_check_site(): string {
	return es_optimizer_autoload_check_pages( [ home_url( '/' ) ], [ admin_url() ] );
}

/**
 * Check whether an address is on this site: the same host and port as the home page, over HTTP or HTTPS.
 *
 * @since 2.7.1
 * @param string $url Address.
 * @return bool Whether it is.
 */
function es_optimizer_autoload_is_own_url( string $url ): bool {
	$home  = wp_parse_url( home_url( '/' ) );
	$parts = wp_parse_url( $url );

	if ( ! is_array( $home ) || ! is_array( $parts ) || ! isset( $home['host'], $parts['host'], $parts['scheme'] ) || isset( $parts['user'] ) ) {
		return false;
	}

	return in_array( strtolower( $parts['scheme'] ), [ 'http', 'https' ], true )
		&& strtolower( $home['host'] ) === strtolower( $parts['host'] )
		&& ( $home['port'] ?? 0 ) === ( $parts['port'] ?? 0 );
}

/**
 * Check whether a response is a redirect.
 *
 * @since 2.7.1
 * @param array<array-key, mixed> $response Response of wp_remote_get().
 * @return bool Whether it is.
 */
function es_optimizer_autoload_is_redirect( array $response ): bool {
	return in_array( (int) wp_remote_retrieve_response_code( $response ), [ 301, 302, 303, 307, 308 ], true );
}

/**
 * Get the address on this site that a response redirects to.
 *
 * @since 2.7.1
 * @SuppressWarnings("PHPMD.StaticAccess") WordPress offers this helper only as a static method.
 * @param array<array-key, mixed>|WP_Error $response Response of wp_remote_get().
 * @param string                           $url      Address it answers.
 * @return string Address, or an empty string when the response is no redirect or leads to another site.
 */
function es_optimizer_autoload_own_redirect( array|WP_Error $response, string $url ): string {
	if ( is_wp_error( $response ) || ! es_optimizer_autoload_is_redirect( $response ) ) {
		return '';
	}

	$location = wp_remote_retrieve_header( $response, 'location' );
	$target   = is_string( $location ) && '' !== $location ? WP_Http::make_absolute_url( $location, $url ) : '';

	return es_optimizer_autoload_is_own_url( $target ) ? $target : '';
}

/**
 * Request a page of this site, and follow a few redirects that stay on it.
 *
 * WordPress's own redirects would go wherever a page points, also to an internal address.
 *
 * @since 2.7.1
 * @param string                                                                                                                    $url       Address.
 * @param array{timeout: float, redirection: int, sslverify: bool, headers: array<string, string>, cookies?: array<string, string>} $args      Arguments of wp_remote_get().
 * @param int                                                                                                                       $redirects Redirects to follow at most.
 * @return array<array-key, mixed>|WP_Error The last response.
 */
function es_optimizer_autoload_request_page( string $url, array $args, int $redirects ): array|WP_Error {
	do {
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get -- A request to this site itself, as Site Health makes, not to a remote service.
		$response = wp_remote_get( $url, $args );
		$url      = es_optimizer_autoload_own_redirect( $response, $url );
	} while ( '' !== $url && $redirects-- > 0 );

	return $response;
}

/**
 * Request pages of this site, as a visitor and as the current administrator, and report whether any fails.
 *
 * The login cookies must reach only this site. A request that carries them therefore verifies the
 * site's certificate, unless the https_local_ssl_verify filter turns that off, and follows no
 * redirect: WordPress would send them on to wherever it points. A dashboard that redirects has loaded.
 * Front-end requests follow only redirects that stay on this site. When such a request still ends at a
 * redirect, to another site or in a loop, no page was seen, so nothing can be said about it.
 *
 * @since 2.5.0
 * @param array<int, string> $front  Front-end addresses, requested without cookies and past the page cache.
 * @param array<int, string> $admin  Dashboard addresses, requested with the administrator's login cookies.
 * @return string 'ok', 'failed' when a page answers with a server error, or 'unchecked' when a page could not be requested.
 */
function es_optimizer_autoload_check_pages( array $front, array $admin ): string {
	$base     = [
		// A loaded dashboard can take more than VIP's 3 seconds; this runs once, for an administrator.
		'timeout'     => 15.0, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout
		'redirection' => 0,
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's filter for requests to the site itself.
		'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ),
		'headers'     => [ 'Cache-Control' => 'no-cache' ],
	];
	$requests = [];

	foreach ( $front as $url ) {
		$requests[] = [ add_query_arg( 'es-optimizer-check', (string) time(), $url ), $base, 3 ];
	}

	$signed_in = [
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's filter for requests to the site itself.
		'sslverify' => (bool) apply_filters( 'https_local_ssl_verify', true ),
		'cookies'   => es_optimizer_autoload_auth_cookies(),
	];

	foreach ( $admin as $url ) {
		$requests[] = [ $url, $signed_in + $base, 0 ];
	}

	$status = 'ok';

	foreach ( $requests as [ $url, $args, $redirects ] ) {
		$response = es_optimizer_autoload_request_page( $url, $args, $redirects );

		if ( is_wp_error( $response ) ) {
			$status = 'unchecked';
			continue;
		}

		if ( (int) wp_remote_retrieve_response_code( $response ) >= 500 ) {
			return 'failed';
		}

		if ( $redirects > 0 && es_optimizer_autoload_is_redirect( $response ) ) {
			$status = 'unchecked';
		}
	}

	return $status;
}

/**
 * Get the current administrator's login cookies, to load the dashboard as them.
 *
 * Core sends the same cookies when it checks a file edit from the plugin editor.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only WordPress's own login cookies, sent back to this site.
 * @return array<string, string> Cookie values by name.
 */
function es_optimizer_autoload_auth_cookies(): array {
	$cookies = [];

	foreach ( [ 'LOGGED_IN_COOKIE', 'AUTH_COOKIE', 'SECURE_AUTH_COOKIE' ] as $constant ) {
		$name = es_optimizer_autoload_constant( $constant );

		// phpcs:disable WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- An administrator's request in the dashboard, which no page cache serves.
		if ( '' !== $name && isset( $_COOKIE[ $name ] ) ) {
			$cookies[ $name ] = sanitize_text_field( es_optimizer_autoload_to_string( wp_unslash( $_COOKIE[ $name ] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by sanitize_text_field() once read as text.
		}
		// phpcs:enable
	}

	return $cookies;
}

/**
 * Check whether the request submits a change form.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only the request method and whether the form's action field is present.
 * @return bool Whether a change form was posted.
 */
function es_optimizer_autoload_is_submission(): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detects the form; the caller checks the nonce before reading it.
	return isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_autoload_action'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
}

/**
 * Read the submitted change. Called only after the capability and nonce checks.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the submitted form.
 * @return array{action: string, names: mixed, minutes: int, saved: bool} The action key, the names as submitted, the minutes to record, and whether the administrator has saved the options to delete.
 */
function es_optimizer_autoload_read_submission(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller has checked the nonce.
	$action = isset( $_POST['es_optimizer_autoload_action'] ) && is_string( $_POST['es_optimizer_autoload_action'] ) ? sanitize_key( wp_unslash( $_POST['es_optimizer_autoload_action'] ) ) : '';
	// Option names are compared exactly with stored names in prepared queries; sanitizing would change some names.
	$names   = isset( $_POST['option_names'] ) ? wp_unslash( $_POST['option_names'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- See above; each name is validated as a string of at most 191 bytes.
	$minutes = isset( $_POST['minutes'] ) && is_string( $_POST['minutes'] ) ? absint( $_POST['minutes'] ) : 10;
	$saved   = isset( $_POST['confirm_saved'] ) && '1' === $_POST['confirm_saved'];
	// phpcs:enable

	return [
		'action'  => $action,
		'names'   => $names,
		'minutes' => $minutes,
		'saved'   => $saved,
	];
}

/**
 * Build the address that shows the result of a change.
 *
 * @since 2.5.0
 * @param string                                                                                                                                               $action Action that ran.
 * @param array{changed: array<int, string>, skipped: array<string, int>, again?: array<int, string>, rows?: array<int, mixed>, log?: array<array-key, mixed>} $result Its result.
 * @param array<string, int|string>                                                                                                                            $extra  More query arguments, such as the site check.
 * @return string Admin URL with the counts.
 */
function es_optimizer_autoload_get_result_url( string $action, array $result, array $extra = [] ): string {
	$args = [
		'view'       => match ( $action ) {
			'switch_on', 'keep_off', 'keep_stop' => 'changed',
			'delete' => 'leftover',
			default => 'loaded',
		},
		'es_action'  => $action,
		'es_changed' => count( $result['changed'] ),
	] + $extra;

	foreach ( $result['skipped'] as $reason => $count ) {
		$args[ 'es_skipped_' . $reason ] = $count;
	}

	return es_optimizer_autoload_page_url( $args );
}

/**
 * Get the messages for each reason an option was skipped.
 *
 * @since 2.5.0
 * @param string $reason Reason code.
 * @param int    $count  Number of options.
 * @return string Message, or an empty string for an unknown reason.
 */
function es_optimizer_autoload_get_skip_message( string $reason, int $count ): string {
	$message = match ( $reason ) {
		/* translators: %d: Number of options. */
		'locked' => _n( '%d locked option was left as it is: WordPress or this plugin reads it on every page.', '%d locked options were left as they are: WordPress or this plugin reads them on every page.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'checked_by_code' => _n( '%d option was left as it is: installed code checks whether it is loaded on every page, so switching it off would change what that code does.', '%d options were left as they are: installed code checks whether they are loaded on every page, so switching them off would change what that code does.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'missing' => _n( '%d option no longer exists.', '%d options no longer exist.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'not_autoloaded' => _n( '%d option was already not loaded on every page.', '%d options were already not loaded on every page.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'failed' => _n( '%d option could not be changed; it was left as it was.', '%d options could not be changed; they were left as they were.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of entries. */
		'invalid' => _n( '%d entry was not a valid option name or was over the limit of 100 options per change.', '%d entries were not valid option names or were over the limit of 100 options per change.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'not_logged' => _n( '%d option was not switched off by Site Optimizer, so it was left as it is.', '%d options were not switched off by Site Optimizer, so they were left as they are.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'changed_elsewhere' => _n( '%d option had already been changed or deleted by other code; it was taken off the list without a change.', '%d options had already been changed or deleted by other code; they were taken off the list without a change.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'already_kept' => _n( '%d option was already kept off.', '%d options were already kept off.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'not_kept' => _n( '%d option was not kept off.', '%d options were not kept off.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'not_leftover' => _n( '%d option was not deleted: it has not been searched for in the last day, or something installed uses it.', '%d options were not deleted: they have not been searched for in the last day, or something installed uses them.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'not_saved' => _n( '%d option was not deleted: it was not downloaded first.', '%d options were not deleted: they were not downloaded first.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'changed_since' => _n( '%d option was not deleted: its value has changed since you downloaded it. Download it again.', '%d options were not deleted: their values have changed since you downloaded them. Download them again.', $count, 'enginescript-site-optimizer' ),
		'log_failed' => __( 'The list of changes could not be saved. Reload the page to see the current state.', 'enginescript-site-optimizer' ),
		default => '',
	};

	return str_contains( $message, '%d' ) ? sprintf( $message, $count ) : $message;
}

/**
 * Read the result of the last action from the redirect's query arguments.
 *
 * @since 2.5.0
 * @return array{action: string, changed: int, skipped: array<string, int>, check: string, undone: int, notice: string}|null The result, or null when the page was not reached by a redirect.
 */
function es_optimizer_autoload_read_result(): ?array {
	if ( null === es_optimizer_autoload_query_int( 'es_changed' ) && '' === es_optimizer_autoload_query_key( 'es_notice' ) ) {
		return null;
	}

	$skipped = [];

	foreach ( [ 'locked', 'checked_by_code', 'missing', 'not_autoloaded', 'failed', 'invalid', 'not_logged', 'changed_elsewhere', 'already_kept', 'not_kept', 'not_leftover', 'not_saved', 'changed_since', 'log_failed' ] as $reason ) {
		$skipped[ $reason ] = es_optimizer_autoload_query_int( 'es_skipped_' . $reason ) ?? 0;
	}

	return [
		'action'  => es_optimizer_autoload_query_key( 'es_action' ),
		'changed' => es_optimizer_autoload_query_int( 'es_changed' ) ?? 0,
		'skipped' => array_filter( $skipped ),
		'check'   => es_optimizer_autoload_query_key( 'es_check' ),
		'undone'  => es_optimizer_autoload_query_int( 'es_undone' ) ?? 0,
		'notice'  => es_optimizer_autoload_query_key( 'es_notice' ),
	];
}

/**
 * Read a query argument of the result as a key.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") Display only: the result of an action that was nonce-checked before the redirect.
 * @param string $name Argument name.
 * @return string Lowercase key, or an empty string when absent.
 */
function es_optimizer_autoload_query_key( string $name ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only, see above.
	return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
}

/**
 * Read a query argument of the result as a count.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") Display only: the result of an action that was nonce-checked before the redirect.
 * @param string $name Argument name.
 * @return int|null Non-negative integer, or null when absent.
 */
function es_optimizer_autoload_query_int( string $name ): ?int {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only, see above.
	return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? absint( $_GET[ $name ] ) : null;
}

/**
 * Turn the result of an action into the lines of a notice.
 *
 * @since 2.5.0
 * @param array{action: string, changed: int, skipped: array<string, int>, check: string, undone: int, notice: string} $result Result of the action.
 * @return array{lines: array<int, string>, type: string} Lines, never empty, and the notice type: success, warning, or error.
 */
function es_optimizer_autoload_get_result_lines( array $result ): array {
	if ( '' !== $result['notice'] ) {
		$line = es_optimizer_autoload_get_notice_message( $result['notice'] );

		return [
			'lines' => [ $line ],
			'type'  => 'recording_failed' === $result['notice'] ? 'error' : 'success',
		];
	}

	$changed = $result['changed'];
	$lines   = [];

	if ( $changed > 0 && 'failed' !== $result['check'] ) {
		$lines[] = es_optimizer_autoload_get_changed_message( $result['action'], $changed );
	}

	$check = 'delete' === $result['action'] ? es_optimizer_autoload_get_deleted_check_message( $result['check'], $result['undone'] ) : es_optimizer_autoload_get_check_message( $result['check'], $result['undone'] );

	if ( '' !== $check ) {
		$lines[] = $check;
	}

	foreach ( $result['skipped'] as $reason => $count ) {
		$lines[] = es_optimizer_autoload_get_skip_message( $reason, $count );
	}

	return [
		'lines' => [] === $lines ? [ __( 'Nothing was selected, so nothing was changed.', 'enginescript-site-optimizer' ) ] : $lines,
		'type'  => es_optimizer_autoload_get_result_type( $result, count( $lines ) ),
	];
}

/**
 * Say what an action did with some options.
 *
 * @since 2.8.0
 * @param string $action  Action that ran.
 * @param int    $changed Number of options it changed.
 * @return string Message.
 */
function es_optimizer_autoload_get_changed_message( string $action, int $changed ): string {
	$message = match ( $action ) {
		/* translators: %d: Number of options. */
		'switch_on' => _n( '%d option is loaded on every page again, with the setting it had before.', '%d options are loaded on every page again, with the settings they had before.', $changed, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'keep_off' => _n( '%d option is kept off: when other code lets it load on every page again, it is switched off again within about an hour.', '%d options are kept off: when other code lets one load on every page again, it is switched off again within about an hour.', $changed, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'keep_stop' => _n( '%d option is no longer kept off. Its current setting was not changed.', '%d options are no longer kept off. Their current settings were not changed.', $changed, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'delete' => _n( '%d option was deleted.', '%d options were deleted.', $changed, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		default => _n( '%d option is no longer loaded on every page.', '%d options are no longer loaded on every page.', $changed, 'enginescript-site-optimizer' ),
	};

	return sprintf( $message, $changed );
}

/**
 * Describe the check that runs after options are deleted.
 *
 * @since 2.8.0
 * @param string $check  'ok', 'failed', 'unchecked', 'none', or empty.
 * @param int    $undone Number of options put back after a failed check.
 * @return string Message, or an empty string when there is nothing to say.
 */
function es_optimizer_autoload_get_deleted_check_message( string $check, int $undone ): string {
	return 'failed' === $check
		/* translators: %d: Number of options. */
		? sprintf( _n( 'After the deletion, the home page or the dashboard answered with a server error, so the deletion was undone: %d option is back.', 'After the deletion, the home page or the dashboard answered with a server error, so the deletion was undone: %d options are back.', $undone, 'enginescript-site-optimizer' ), $undone )
		: es_optimizer_autoload_get_check_message( $check, $undone );
}

/**
 * Choose the notice type of a change's result.
 *
 * @since 2.5.0
 * @param array{action: string, changed: int, skipped: array<string, int>, check: string, undone: int, notice: string} $result Result of the change.
 * @param int                                                                                                          $lines  Number of lines before the fallback.
 * @return string success, warning, or error.
 */
function es_optimizer_autoload_get_result_type( array $result, int $lines ): string {
	return match ( true ) {
		'failed' === $result['check'] => 'error',
		0 === $result['changed'] || $lines > 1 => 'warning',
		default => 'success',
	};
}

/**
 * Describe the check that runs after options are switched off.
 *
 * @since 2.5.0
 * @param string $check  'ok', 'failed', 'unchecked', 'none', or empty.
 * @param int    $undone Number of options switched back on after a failed check.
 * @return string Message, or an empty string when there is nothing to say.
 */
function es_optimizer_autoload_get_check_message( string $check, int $undone ): string {
	return match ( $check ) {
		'ok' => __( 'The home page and the dashboard still load.', 'enginescript-site-optimizer' ),
		/* translators: %d: Number of options. */
		'failed' => sprintf( _n( 'After the change, the home page or the dashboard answered with a server error, so the change was undone: %d option is loaded on every page again.', 'After the change, the home page or the dashboard answered with a server error, so the change was undone: %d options are loaded on every page again.', $undone, 'enginescript-site-optimizer' ), $undone ),
		'unchecked' => __( 'The site could not be checked after the change, because it did not answer a request from itself, its certificate could not be verified, or a page only redirected, to another site or in a loop. Open the home page and the dashboard to check them yourself.', 'enginescript-site-optimizer' ),
		default => '',
	};
}

/**
 * Get the message of a recording action.
 *
 * @since 2.5.0
 * @param string $notice Notice code.
 * @return string Message.
 */
function es_optimizer_autoload_get_notice_message( string $notice ): string {
	return match ( $notice ) {
		'recording_started' => __( 'Recording started. Load the pages you want to measure, on the front end and in the dashboard. Pages served from a page cache do not run WordPress, so they are not counted.', 'enginescript-site-optimizer' ),
		'recording_stopped' => __( 'Recording stopped. The results are kept until you clear them or start a new recording.', 'enginescript-site-optimizer' ),
		'results_cleared' => __( 'The recorded results were cleared.', 'enginescript-site-optimizer' ),
		default => __( 'The recording could not be changed. Reload the page to see the current state.', 'enginescript-site-optimizer' ),
	};
}

/**
 * Print the result of the last action, read from the redirect's query arguments.
 *
 * @since 2.5.0
 */
function es_optimizer_autoload_render_result(): void {
	$result = es_optimizer_autoload_read_result();

	if ( null === $result ) {
		return;
	}

	$notice = es_optimizer_autoload_get_result_lines( $result );

	echo '<div class="notice notice-' . esc_attr( $notice['type'] ) . '">';

	foreach ( $notice['lines'] as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}

	echo '</div>';
}

/**
 * Get the help text of the screen: what it does, its effect, and its performance.
 *
 * @since 2.5.0
 * @since 2.7.1 Adds a summary, which is always shown.
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_autoload_get_help(): array {
	return [
		'summary'     => __( 'WordPress loads these options on every page. Stop loading the ones that most pages do not need, and delete what removed plugins left behind.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Lists the options that WordPress loads from the database on every page, largest first, and lets you stop loading the ones you select on every page. For that, only the option\'s autoload setting changes; its value stays in the database, and WordPress still reads it when code asks for it. WordPress does not record which plugin or theme created an option, so the "Probably from" column is an informed guess. To firm it up, search the installed code for the names on a page, or record which options pages actually read and which code reads them. The search also counts a name that code builds from a prefix, and locks an option that code checks against the autoloaded options. The recording starts when Site Optimizer loads, so reads made while plugins earlier in the alphabet load are not counted. The "Left behind" list shows the options that the code search found in nothing installed and that no recorded page read; there you can delete them, after you have downloaded them.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'Code that needs a switched-off option still gets it, so a site rarely breaks; after each change the plugin loads your home page and the dashboard, and undoes the change at once if either answers with a server error. The best candidates are large options that no recorded page reads, or that no installed plugin or theme contains: those were usually left behind by a removed plugin. A plugin can switch an option back on when it saves it, and the second list shows when that has happened; there you can also have an option kept off, which switches it off again within about an hour. Options that WordPress and this plugin need are locked. Deleting an option is permanent: the plugin first makes you download it as an SQL file, which puts it back when you import it into the database, and it undoes the deletion at once when a page then answers with a server error. If a site still breaks, WP-CLI can switch every option on again, even with all plugins skipped: see the plugin\'s FAQ.', 'enginescript-site-optimizer' ),
		'performance' => __( 'Every page loads all of these options in one query, and with a persistent object cache, such as Redis, they are kept together in one cache entry, which a very large total can push past the cache server\'s size limit. A smaller total makes that load faster and lighter on memory. Each option you switch off that a page still needs costs that page one extra small query when no persistent object cache is in use. Recording adds a little work to each page while it runs, and the code search reads many files once, when you ask for it. While an option is kept off, WordPress runs one small check an hour.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Render the Autoloaded Options tab of the settings page.
 *
 * The settings page checks the capability before it prints any tab.
 *
 * @since 2.5.0
 */
function es_optimizer_autoload_render_tab(): void {
	$view      = es_optimizer_autoload_read_view();
	$log       = es_optimizer_autoload_get_log();
	$selection = es_optimizer_autoload_read_selection();

	es_optimizer_autoload_render_result();
	es_optimizer_autoload_render_uninstall_notice( $log );
	es_optimizer_render_tab_help( __( 'Autoloaded Options', 'enginescript-site-optimizer' ), es_optimizer_autoload_get_help() );

	if ( [] !== $selection['rows'] ) {
		es_optimizer_autoload_render_delete_confirmation( $selection );

		return;
	}

	es_optimizer_autoload_render_summary();
	es_optimizer_render_list_title( __( 'Options', 'enginescript-site-optimizer' ) );
	es_optimizer_autoload_render_list( $view, count( $log ) );
}

/**
 * Read the list, page, and search the tab shows.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the view parameters; each is reduced to a known list, a page number, or plain text.
 * @return array{view: string, paged: int, search: string, find: bool} View parameters.
 */
function es_optimizer_autoload_read_view(): array {
	$view = es_optimizer_autoload_query_key( 'view' );

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view parameters.
	return [
		'view'   => in_array( $view, [ 'changed', 'leftover' ], true ) ? $view : 'loaded',
		'paged'  => isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		'search' => isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '',
		'find'   => es_optimizer_autoload_read_find(),
	];
	// phpcs:enable
}

/**
 * Check whether the code search was asked for.
 *
 * The code search reads many files, so it runs only from its own button, which carries a nonce.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads the code search button's nonce.
 * @param string $action Nonce action of the page's code search button.
 * @return bool Whether the request carries a valid code search nonce.
 */
function es_optimizer_autoload_read_find( string $action = 'es_optimizer_autoload_find' ): bool {
	if ( ! isset( $_GET['es_find'] ) || ! is_string( $_GET['es_find'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The value is the nonce, checked below.
		return false;
	}

	return false !== wp_verify_nonce( sanitize_key( wp_unslash( $_GET['es_find'] ) ), $action );
}

/**
 * Say that deleting the plugin restores the switched-off options, while there are any.
 *
 * @since 2.5.0
 * @param array<array-key, array{previous: string, time: int, keep?: true, again?: int}> $log Logged changes.
 */
function es_optimizer_autoload_render_uninstall_notice( array $log ): void {
	if ( [] === $log ) {
		return;
	}
	?>
	<div class="notice notice-info inline">
		<p><?php esc_html_e( 'When you delete Site Optimizer, it first loads every option it switched off on every page again, with the setting each one had before. Deactivating the plugin changes no option, but options are not kept off while it is inactive.', 'enginescript-site-optimizer' ); ?></p>
	</div>
	<?php
}

/**
 * Print the links between the tab's three lists.
 *
 * @since 2.5.0
 * @param string $current   Current list: 'loaded', 'changed', or 'leftover'.
 * @param int    $logged    Number of logged options.
 * @param int    $leftovers Number of options that a removed plugin or theme left behind.
 */
function es_optimizer_autoload_render_views( string $current, int $logged, int $leftovers ): void {
	$views = [
		'loaded'   => [ es_optimizer_autoload_page_url(), __( 'Loaded on every page', 'enginescript-site-optimizer' ) ],
		/* translators: %s: Number of options switched off by the plugin. */
		'changed'  => [ es_optimizer_autoload_page_url( [ 'view' => 'changed' ] ), sprintf( __( 'Switched off by Site Optimizer (%s)', 'enginescript-site-optimizer' ), number_format_i18n( $logged ) ) ],
		/* translators: %s: Number of options or meta keys that a removed plugin or theme left behind. */
		'leftover' => [ es_optimizer_autoload_page_url( [ 'view' => 'leftover' ] ), sprintf( __( 'Left behind (%s)', 'enginescript-site-optimizer' ), number_format_i18n( $leftovers ) ) ],
	];
	$last = array_key_last( $views );

	printf( '<nav aria-label="%s"><ul class="subsubsub">', esc_attr__( 'Autoloaded option lists', 'enginescript-site-optimizer' ) );

	// As in core's list views, the separator sits inside each item, so the list holds list items only.
	foreach ( $views as $key => [ $url, $label ] ) {
		$active = $key === $current;
		printf(
			'<li><a href="%1$s"%2$s>%3$s</a>%4$s</li>',
			esc_url( $url ),
			$active ? ' class="current" aria-current="page"' : '',
			esc_html( $label ),
			$key === $last ? '' : ' |'
		);
	}

	echo '</ul></nav><div class="clear"></div>';
}

/**
 * Print the links between the lists, and the current list.
 *
 * @since 2.5.0
 * @param array{view: string, paged: int, search: string, find: bool} $view   View parameters.
 * @param int                                                         $logged Number of logged options.
 */
function es_optimizer_autoload_render_list( array $view, int $logged ): void {
	$sources = es_optimizer_autoload_get_sources();

	if ( 'leftover' === $view['view'] && $view['find'] ) {
		es_optimizer_autoload_search_next( $sources );
	}

	es_optimizer_autoload_render_views( $view['view'], $logged, count( es_optimizer_autoload_get_leftovers( $sources ) ) );

	match ( $view['view'] ) {
		'changed' => es_optimizer_autoload_render_changed_table(),
		'leftover' => es_optimizer_autoload_render_leftover_table( $view, $sources ),
		default => es_optimizer_autoload_render_loaded_table( $view, $sources ),
	};
}

/**
 * Print the autoloaded total, compared with Site Health's limit.
 *
 * @since 2.5.0
 */
function es_optimizer_autoload_render_summary(): void {
	$summary = es_optimizer_autoload_get_summary();
	$cache   = wp_using_ext_object_cache()
		? __( 'A persistent object cache is in use.', 'enginescript-site-optimizer' )
		: __( 'No persistent object cache is in use.', 'enginescript-site-optimizer' );
	?>
	<p>
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: Number of options, 2: Total size such as "412 KB", 3: Site Health's limit such as "781 KB". */
				_n( '%1$s option is loaded on every page, %2$s in total. WordPress\'s Site Health check warns above %3$s.', '%1$s options are loaded on every page, %2$s in total. WordPress\'s Site Health check warns above %3$s.', $summary['count'], 'enginescript-site-optimizer' ),
				number_format_i18n( $summary['count'] ),
				es_optimizer_autoload_format_bytes( $summary['bytes'] ),
				es_optimizer_autoload_format_bytes( ES_SITE_OPTIMIZER_AUTOLOAD_HEALTH_LIMIT )
			)
		);
		echo ' ' . esc_html( $cache );
		?>
	</p>
	<?php
}

/**
 * Print the opening of a change form: nonce, action, the button above the list, and the table's start.
 *
 * @since 2.5.0
 * @since 2.7.1 The $button parameter.
 * @param string                $action   Action the form submits, or an empty string for the list of switched-off options, whose buttons name their own.
 * @param string                $form_url Address the form posts to.
 * @param array<string, string> $columns  Column headings after the checkbox column, keyed by column ID.
 * @param string                $button   Text of the button above the list, or an empty string for none.
 */
function es_optimizer_autoload_open_form( string $action, string $form_url, array $columns, string $button ): void {
	?>
	<form method="post" action="<?php echo esc_url( $form_url ); /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */ ?>">
		<?php wp_nonce_field( 'es_optimizer_autoload' ); ?>
		<?php
		if ( '' !== $action ) {
			echo '<input type="hidden" name="es_optimizer_autoload_action" value="' . esc_attr( $action ) . '" />';
		}

		if ( '' !== $button ) {
			'' === $action ? es_optimizer_autoload_render_changed_buttons() : es_optimizer_render_top_button( $button );
		}
		?>
		<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title">
			<thead>
				<tr>
					<td class="manage-column column-cb check-column">
						<input id="es-optimizer-select-all" type="checkbox" />
						<label for="es-optimizer-select-all"><span class="screen-reader-text"><?php esc_html_e( 'Select all options on this page', 'enginescript-site-optimizer' ); ?></span></label>
					</td>
					<?php es_optimizer_render_list_headings( $columns ); ?>
				</tr>
			</thead>
			<tbody>
	<?php
}

/**
 * Print the checkbox cell of an option row.
 *
 * @since 2.5.0
 * @param string $name  Option name.
 * @param int    $index Row number, for a unique ID.
 */
function es_optimizer_autoload_render_checkbox_cell( string $name, int $index ): void {
	$field_id = 'es-optimizer-option-' . $index;
	?>
	<th scope="row" class="check-column">
		<input id="<?php echo esc_attr( $field_id ); ?>" type="checkbox" name="option_names[]" value="<?php echo esc_textarea( $name ); /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */ ?>" />
		<label for="<?php echo esc_attr( $field_id ); ?>"><span class="screen-reader-text">
			<?php
			/* translators: %s: Option name. */
			echo esc_textarea( sprintf( __( 'Select %s', 'enginescript-site-optimizer' ), $name ) ); /* nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string, php.lang.security.injection.echoed-request.echoed-request */
			?>
		</span></label>
	</th>
	<?php
}

/**
 * Print the checkbox cell of a row in the main list; a locked option, or one that code checks, gets an empty cell.
 *
 * @since 2.5.0
 * @param string             $name    Option name.
 * @param int                $index   Row number, for a unique ID.
 * @param array<int, string> $checked Options the code search found inside a check of the autoloaded options.
 */
function es_optimizer_autoload_render_switch_off_cell( string $name, int $index, array $checked = [] ): void {
	if ( es_optimizer_autoload_is_locked( $name ) || in_array( $name, $checked, true ) ) {
		// A data cell, not an empty row header, which screen readers would announce as a header without a name.
		echo '<td class="check-column"></td>';

		return;
	}

	es_optimizer_autoload_render_checkbox_cell( $name, $index );
}

/**
 * Print the list of options loaded on every page.
 *
 * @since 2.5.0
 * @param array{view: string, paged: int, search: string, find: bool}                                                       $view    View parameters.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 */
function es_optimizer_autoload_render_loaded_table( array $view, array $sources ): void {
	$paged  = $view['paged'];
	$search = $view['search'];
	$page   = es_optimizer_autoload_get_page( $paged, $search );
	$pages  = max( 1, (int) ceil( $page['total'] / ES_SITE_OPTIMIZER_AUTOLOAD_PER_PAGE ) );
	$usage  = es_optimizer_autoload_get_usage();
	$args   = array_filter(
		[
			'paged' => $paged > 1 ? $paged : '',
			's'     => $search,
		]
	);

	es_optimizer_autoload_render_search_form( $search );
	es_optimizer_autoload_render_recording_panel( $usage );

	if ( $view['find'] ) {
		es_optimizer_autoload_render_code_search( array_column( $page['rows'], 'name' ), $sources );
	}

	es_optimizer_autoload_render_find_form( $paged, $search );
	$code    = es_optimizer_autoload_get_code_results( $sources );
	$checked = es_optimizer_autoload_get_checked_names();
	$columns = es_optimizer_autoload_loaded_columns( $usage );
	$button  = __( 'Stop loading the selected options on every page', 'enginescript-site-optimizer' );
	es_optimizer_autoload_open_form( 'switch_off', es_optimizer_autoload_page_url( $args ), $columns, [] === $page['rows'] ? '' : $button );

	if ( [] === $page['rows'] ) {
		es_optimizer_render_empty_row( $columns, __( 'No autoloaded options match.', 'enginescript-site-optimizer' ) );
	}

	foreach ( $page['rows'] as $index => $row ) {
		es_optimizer_autoload_render_loaded_row( $row, $index, $sources, $code[ $row['name'] ] ?? null, $usage, $checked );
	}

	es_optimizer_autoload_close_form( $button, $paged, $pages, $page['total'], '' !== $search ? [ 's' => $search ] : [] );
}

/**
 * Print the end of a list's form: the button, the page number, and the page links.
 *
 * @since 2.8.0
 * @param string                $button Text of the button.
 * @param int                   $paged  Current page.
 * @param int                   $pages  Number of pages.
 * @param int                   $total  Number of options in the list.
 * @param array<string, string> $base   Query arguments that lead to the list.
 */
function es_optimizer_autoload_close_form( string $button, int $paged, int $pages, int $total, array $base ): void {
	?>
			</tbody>
		</table>
		<p>
			<?php
			submit_button( $button, 'primary', 'submit', false );
			echo ' ';
			echo esc_html(
				sprintf(
					/* translators: 1: Current page number, 2: Number of pages, 3: Number of matching options. */
					__( 'Page %1$s of %2$s (%3$s options).', 'enginescript-site-optimizer' ),
					number_format_i18n( min( $paged, $pages ) ),
					number_format_i18n( $pages ),
					number_format_i18n( $total )
				)
			);
			es_optimizer_autoload_render_page_links( $paged, $pages, $base );
			?>
		</p>
	</form>
	<?php
}

/**
 * Get the columns of the main list, after its checkbox column.
 *
 * @since 2.7.1
 * @param array{pages: int, options: array<array-key, array{pages: int, reader: string}>} $usage Results of the last usage recording; without any, the list has no column for them.
 * @return array<string, string> Column headings, keyed by column ID.
 */
function es_optimizer_autoload_loaded_columns( array $usage ): array {
	$columns = [
		'name'     => __( 'Option', 'enginescript-site-optimizer' ),
		'size'     => __( 'Size', 'enginescript-site-optimizer' ),
		'autoload' => __( 'Autoload setting', 'enginescript-site-optimizer' ),
	];

	if ( $usage['pages'] > 0 ) {
		$columns['usage'] = __( 'Read on', 'enginescript-site-optimizer' );
	}

	$columns['source'] = __( 'Probably from', 'enginescript-site-optimizer' );

	return $columns;
}

/**
 * Print the first cell of an option row: the option's name and a note about it.
 *
 * @since 2.7.1
 * @param string $name Option name.
 * @param string $note Note to show after the name, or an empty string.
 */
function es_optimizer_autoload_render_name_cell( string $name, string $note = '' ): void {
	printf(
		'<td class="column-name column-primary"><code>%1$s</code>%2$s',
		esc_textarea( $name ),
		'' !== $note ? ' <span class="description">' . esc_html( $note ) . '</span>' : ''
	);
	es_optimizer_render_row_toggle();
	echo '</td>';
}

/**
 * Print one row of the main list.
 *
 * @since 2.5.0
 * @param array{name: string, bytes: int, autoload: string}                                                                 $row     Option row.
 * @param int                                                                                                               $index   Row number, for a unique ID.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 * @param array{found: array<int, string>, searched: bool}|null                                                             $code    Code search result for the option, if any.
 * @param array{pages: int, options: array<array-key, array{pages: int, reader: string}>}                                   $usage   Results of the last usage recording.
 * @param array<int, string>                                                                                                $checked Options the code search found inside a check of the autoloaded options.
 */
function es_optimizer_autoload_render_loaded_row( array $row, int $index, array $sources, ?array $code, array $usage, array $checked = [] ): void {
	$read   = $usage['options'][ $row['name'] ] ?? null;
	$reader = null !== $read && 'core' !== $read['reader'] ? $read['reader'] : null;
	$source = es_optimizer_autoload_guess_source( $row['name'], $sources, $code, $reader );
	$note   = match ( true ) {
		es_optimizer_autoload_is_locked( $row['name'] ) => __( '(locked)', 'enginescript-site-optimizer' ),
		in_array( $row['name'], $checked, true ) => __( '(locked: installed code checks whether it is loaded on every page)', 'enginescript-site-optimizer' ),
		default => '',
	};
	$texts = [
		'size'     => es_optimizer_autoload_format_bytes( $row['bytes'] ),
		'autoload' => $row['autoload'],
	];

	if ( $usage['pages'] > 0 ) {
		$texts['usage'] = es_optimizer_autoload_usage_label( $read['pages'] ?? 0, $usage['pages'] );
	}

	$texts['source'] = $source['label'];

	echo '<tr>';
	es_optimizer_autoload_render_switch_off_cell( $row['name'], $index, $checked );
	es_optimizer_autoload_render_name_cell( $row['name'], $note );
	es_optimizer_render_list_cells( es_optimizer_autoload_loaded_columns( $usage ), $texts );
	echo '</tr>';
}

/**
 * Describe how many recorded pages read an option.
 *
 * @since 2.5.0
 * @param int $read  Pages that read the option.
 * @param int $pages Pages recorded.
 * @return string Label.
 */
function es_optimizer_autoload_usage_label( int $read, int $pages ): string {
	if ( 0 === $read ) {
		return __( 'No recorded page', 'enginescript-site-optimizer' );
	}

	/* translators: 1: Pages that read the option, 2: Pages recorded. */
	return sprintf( _n( '%1$s of %2$s recorded page', '%1$s of %2$s recorded pages', $pages, 'enginescript-site-optimizer' ), number_format_i18n( $read ), number_format_i18n( $pages ) );
}

/**
 * Print the option name search.
 *
 * @since 2.5.0
 * @param string $search Current search text.
 */
function es_optimizer_autoload_render_search_form( string $search ): void {
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="search-form">
		<input type="hidden" name="page" value="es-optimizer-settings" />
		<input type="hidden" name="tab" value="autoload" />
		<p class="search-box">
			<label for="es-optimizer-search"><?php esc_html_e( 'Search option names', 'enginescript-site-optimizer' ); ?></label>
			<input type="search" id="es-optimizer-search" name="s" value="<?php echo esc_attr( $search ); ?>" />
			<?php submit_button( __( 'Search', 'enginescript-site-optimizer' ), '', '', false ); ?>
		</p>
	</form>
	<?php
}

/**
 * Print the button that searches the installed code for the options on this page.
 *
 * @since 2.5.0
 * @param int    $paged  Current page.
 * @param string $search Current search text.
 */
function es_optimizer_autoload_render_find_form( int $paged, string $search ): void {
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">
		<input type="hidden" name="page" value="es-optimizer-settings" />
		<input type="hidden" name="tab" value="autoload" />
		<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $paged ); ?>" />
		<input type="hidden" name="s" value="<?php echo esc_attr( $search ); ?>" />
		<input type="hidden" name="es_find" value="<?php echo esc_attr( wp_create_nonce( 'es_optimizer_autoload_find' ) ); ?>" />
		<p>
			<?php submit_button( __( 'Search installed plugins and themes for the options on this page', 'enginescript-site-optimizer' ), 'secondary', '', false ); ?>
			<span class="description"><?php esc_html_e( 'Reads their PHP files to find which one uses each option name, for up to 20 seconds. Results are kept for a day.', 'enginescript-site-optimizer' ); ?></span>
		</p>
	</form>
	<?php
}

/**
 * Run the code search for the options on this page and say how it went.
 *
 * WordPress's own options, transients, and this plugin's options need no search.
 *
 * @since 2.5.0
 * @param array<int, string>                                                                                                $names   Option names on this page.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 */
function es_optimizer_autoload_render_code_search( array $names, array $sources ): void {
	if ( ! es_optimizer_autoload_lock_search() ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Another code search is running. Search again when it has finished; it takes at most 20 seconds.', 'enginescript-site-optimizer' ) . '</p></div>';

		return;
	}

	$names    = array_values( array_filter( $names, static fn ( string $name ): bool => null === es_optimizer_autoload_get_fixed_source( $name ) ) );
	$complete = es_optimizer_autoload_search_and_keep( $names, $sources );
	es_optimizer_autoload_unlock_search();
	$message = $complete
		? __( 'The installed plugins and themes were searched for these names.', 'enginescript-site-optimizer' )
		: __( 'The search stopped after 20 seconds; the names it found are marked. Search again to continue with the rest.', 'enginescript-site-optimizer' );

	printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', $complete ? 'success' : 'warning', esc_html( $message ) );
}

/**
 * Print the usage recording controls and state.
 *
 * @since 2.5.0
 * @param array{pages: int, options: array<array-key, array{pages: int, reader: string}>} $usage Results of the last usage recording.
 */
function es_optimizer_autoload_render_recording_panel( array $usage ): void {
	$until = es_optimizer_autoload_recording_until();

	echo '<div class="es-optimizer-recording">';

	if ( $until > time() ) {
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: Time the recording ends, 2: Pages recorded so far. */
					_n( 'Recording which options pages read until %1$s: %2$s page so far.', 'Recording which options pages read until %1$s: %2$s pages so far.', $usage['pages'], 'enginescript-site-optimizer' ),
					es_optimizer_autoload_format_time( $until ),
					number_format_i18n( $usage['pages'] )
				)
			)
		);
		es_optimizer_autoload_render_action_button( 'record_stop', __( 'Stop recording', 'enginescript-site-optimizer' ) );
		echo '</div>';

		return;
	}

	echo '<p>' . esc_html__( 'Record which options pages read, and which plugin or theme reads each one: while recording, every page you load on the front end or in the dashboard is noted, and a page someone else loads at most once every 5 seconds, at a small cost per page.', 'enginescript-site-optimizer' ) . '</p>';
	es_optimizer_autoload_render_action_button( 'record_start', __( 'Record for 10 minutes', 'enginescript-site-optimizer' ), [ 'minutes' => '10' ] );
	es_optimizer_autoload_render_action_button( 'record_start', __( 'Record for 1 hour', 'enginescript-site-optimizer' ), [ 'minutes' => '60' ] );

	if ( $usage['pages'] > 0 ) {
		es_optimizer_autoload_render_action_button( 'record_clear', __( 'Clear the recorded results', 'enginescript-site-optimizer' ) );
	}

	echo '</div>';
}

/**
 * Print a one-button form that posts an action with the screen's nonce.
 *
 * @since 2.5.0
 * @param string                $action Action key.
 * @param string                $label  Button text.
 * @param array<string, string> $fields More hidden fields.
 */
function es_optimizer_autoload_render_action_button( string $action, string $label, array $fields = [] ): void {
	echo '<form method="post" action="' . esc_url( es_optimizer_autoload_page_url() ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	wp_nonce_field( 'es_optimizer_autoload' );
	echo '<input type="hidden" name="es_optimizer_autoload_action" value="' . esc_attr( $action ) . '" />';

	foreach ( $fields as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
	}

	submit_button( $label, 'secondary', '', false );
	echo '</form>';
}

/**
 * Format a stored size for display.
 *
 * @since 2.5.0
 * @param int $bytes Size in bytes.
 * @return string Size such as "4.2 KB", or "0 B" for an empty value.
 */
function es_optimizer_autoload_format_bytes( int $bytes ): string {
	$formatted = size_format( $bytes, 1 );

	return is_string( $formatted ) ? $formatted : '0 B';
}

/**
 * Format when an option was switched off.
 *
 * @since 2.5.0
 * @param int $time Unix time, or 0 when unknown.
 * @return string Date and time in the site's time zone, or an empty string.
 */
function es_optimizer_autoload_format_time( int $time ): string {
	$formatted = $time > 0 ? wp_date( 'Y-m-d H:i', $time ) : '';

	return is_string( $formatted ) ? $formatted : '';
}

/**
 * Print the previous and next page links.
 *
 * @since 2.5.0
 * @param int                   $paged Current page.
 * @param int                   $pages Number of pages.
 * @param array<string, string> $base  Query arguments that lead to the list.
 */
function es_optimizer_autoload_render_page_links( int $paged, int $pages, array $base ): void {
	if ( $paged > 1 ) {
		printf( ' <a href="%s">%s</a>', esc_url( es_optimizer_autoload_page_url( $base + [ 'paged' => $paged - 1 ] ) ), esc_html__( 'Previous page', 'enginescript-site-optimizer' ) );
	}

	if ( $paged < $pages ) {
		printf( ' <a href="%s">%s</a>', esc_url( es_optimizer_autoload_page_url( $base + [ 'paged' => $paged + 1 ] ) ), esc_html__( 'Next page', 'enginescript-site-optimizer' ) );
	}
}

/**
 * Get the label of a logged option's current state.
 *
 * @since 2.5.0
 * @param string $state State code from es_optimizer_autoload_get_logged_rows().
 * @return string Label.
 */
function es_optimizer_autoload_get_state_label( string $state ): string {
	return match ( $state ) {
		'off' => __( 'Not loaded on every page', 'enginescript-site-optimizer' ),
		'reenabled' => __( 'Loaded on every page again by other code', 'enginescript-site-optimizer' ),
		'deleted' => __( 'Deleted by other code', 'enginescript-site-optimizer' ),
		default => __( 'Setting changed by other code', 'enginescript-site-optimizer' ),
	};
}

/**
 * Print the list of options the plugin switched off.
 *
 * @since 2.5.0
 */
function es_optimizer_autoload_render_changed_table(): void {
	$rows = es_optimizer_autoload_get_logged_rows();

	if ( null === $rows ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The current settings of these options could not be read. Reload the page to try again.', 'enginescript-site-optimizer' ) . '</p></div>';

		return;
	}

	$columns = [
		'name'     => __( 'Option', 'enginescript-site-optimizer' ),
		'size'     => __( 'Size', 'enginescript-site-optimizer' ),
		'previous' => __( 'Setting before', 'enginescript-site-optimizer' ),
		'state'    => __( 'Now', 'enginescript-site-optimizer' ),
		'time'     => __( 'Switched off', 'enginescript-site-optimizer' ),
	];
	echo '<p>' . esc_html__( 'Some plugins switch their options on again when they save them. An option that you keep off is then switched off again within about an hour.', 'enginescript-site-optimizer' ) . '</p>';
	es_optimizer_autoload_open_form( '', es_optimizer_autoload_page_url( [ 'view' => 'changed' ] ), $columns, [] === $rows ? '' : __( 'Load the selected options on every page again', 'enginescript-site-optimizer' ) );

	if ( [] === $rows ) {
		es_optimizer_render_empty_row( $columns, __( 'Site Optimizer has not switched off any option.', 'enginescript-site-optimizer' ) );
	}

	foreach ( $rows as $index => $row ) {
		echo '<tr>';
		es_optimizer_autoload_render_checkbox_cell( $row['name'], $index );
		es_optimizer_autoload_render_name_cell( $row['name'] );
		es_optimizer_render_list_cells(
			$columns,
			[
				'size'     => es_optimizer_autoload_format_bytes( $row['bytes'] ),
				'previous' => $row['previous'],
				'state'    => trim( es_optimizer_autoload_get_state_label( $row['state'] ) . ' ' . es_optimizer_autoload_get_keep_label( $row['keep'], $row['again'] ) ),
				'time'     => es_optimizer_autoload_format_time( $row['time'] ),
			]
		);
		echo '</tr>';
	}
	?>
			</tbody>
		</table>
		<?php es_optimizer_autoload_render_changed_buttons(); ?>
	</form>
	<?php
}

/**
 * Print the buttons that change the selected switched-off options, which stand above and below the list.
 *
 * @since 2.8.0
 */
function es_optimizer_autoload_render_changed_buttons(): void {
	?>
	<p>
		<button type="submit" class="button button-primary" name="es_optimizer_autoload_action" value="switch_on"><?php esc_html_e( 'Load the selected options on every page again', 'enginescript-site-optimizer' ); ?></button>
		<button type="submit" class="button" name="es_optimizer_autoload_action" value="keep_off"><?php esc_html_e( 'Keep the selected options off', 'enginescript-site-optimizer' ); ?></button>
		<button type="submit" class="button" name="es_optimizer_autoload_action" value="keep_stop"><?php esc_html_e( 'Stop keeping the selected options off', 'enginescript-site-optimizer' ); ?></button>
	</p>
	<?php
}

/**
 * Describe whether an option is kept off, and how often that was needed.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") The option's stored state, not a mode.
 * @param bool $keep  Whether the option is kept off.
 * @param int  $again Number of times it was switched off again.
 * @return string Label, or an empty string when it is not kept off.
 */
function es_optimizer_autoload_get_keep_label( bool $keep, int $again ): string {
	if ( ! $keep ) {
		return '';
	}

	return 0 === $again
		? __( '(kept off)', 'enginescript-site-optimizer' )
		/* translators: %s: Number of times. */
		: sprintf( _n( '(kept off; switched off again %s time)', '(kept off; switched off again %s times)', $again, 'enginescript-site-optimizer' ), number_format_i18n( $again ) );
}

/**
 * Warn under the plugin's row on the Plugins screen that deleting it restores the switched-off options.
 *
 * @since 2.5.0
 * @global WP_List_Table|null $wp_list_table The Plugins screen's list table.
 */
function es_optimizer_autoload_plugin_row_notice(): void {
	global $wp_list_table;

	if ( ! es_optimizer_autoload_has_changes_to_restore() || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$columns = $wp_list_table instanceof WP_List_Table ? $wp_list_table->get_column_count() : 4;
	?>
	<tr class="plugin-update-tr active">
		<td colspan="<?php echo esc_attr( (string) $columns ); ?>" class="plugin-update colspanchange">
			<div class="notice inline notice-warning notice-alt">
				<p><?php esc_html_e( 'Site Optimizer has stopped some options from loading on every page. Deleting the plugin loads them on every page again, with the settings they had before. Deactivating it changes no option, but options are not kept off while it is inactive.', 'enginescript-site-optimizer' ); ?></p>
			</div>
		</td>
	</tr>
	<?php
}

/**
 * Check whether deleting the plugin would restore any switched-off option.
 *
 * On a network, plugins are deleted from the network Plugins screen, which reads
 * the network's list of sites with changes.
 *
 * @since 2.5.0
 * @return bool Whether there are logged changes.
 */
function es_optimizer_autoload_has_changes_to_restore(): bool {
	if ( ! is_network_admin() ) {
		return [] !== es_optimizer_autoload_get_log();
	}

	return [] !== es_optimizer_autoload_get_listed_sites();
}
