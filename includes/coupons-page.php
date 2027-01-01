<?php
/**
 * The Used Coupons page of Settings > Site Optimizer, shown only when WooCommerce is active.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the address of the Used Coupons page, with the given query arguments.
 *
 * @since 2.5.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_coupons_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'coupons',
			],
			$args
		),
		admin_url( 'options-general.php' )
	);
}

/**
 * Handle a submitted Used Coupons action, then redirect back with its result.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect must end the request.
 */
function es_optimizer_coupons_handle_request(): void {
	$redirect = es_optimizer_coupons_process_request();

	if ( null !== $redirect ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Check and apply a submitted Used Coupons action.
 *
 * @since 2.5.0
 * @return string|null Address to redirect to with the result, or null when nothing was submitted or the page has to ask first.
 */
function es_optimizer_coupons_process_request(): ?string {
	if ( ! es_optimizer_coupons_available() || ! es_optimizer_coupons_is_submission() ) {
		return null;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to remove coupons.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_coupons' );

	$submission = es_optimizer_coupons_read_submission();
	$filter     = $submission['filter'];
	$user_id    = get_current_user_id();

	return match ( $submission['action'] ) {
		'delete' => es_optimizer_coupons_before_delete( $submission ),
		'trash', 'delete_confirmed' => es_optimizer_coupons_remove_selected( $submission, $user_id ),
		'start_trash', 'start_delete' => es_optimizer_coupons_notice_url( $filter, es_optimizer_coupons_start_job( substr( $submission['action'], 6 ), $filter, $user_id ) ),
		'continue' => es_optimizer_coupons_notice_url( $filter, es_optimizer_coupons_batch_notice( es_optimizer_coupons_continue_job() ) ),
		'cancel' => es_optimizer_coupons_notice_url( $filter, es_optimizer_coupons_cancel_job() ? 'job_cancelled' : 'job_not_running' ),
		'dismiss' => es_optimizer_coupons_notice_url( $filter, es_optimizer_coupons_dismiss_job() ? 'job_dismissed' : 'job_running' ),
		default => es_optimizer_autoload_unknown_action(),
	};
}

/**
 * Get the notice for a batch that the administrator ran.
 *
 * @since 2.7.0
 * @param array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int}|null $job The job after the batch, or null when no batch ran.
 * @return string Notice code.
 */
function es_optimizer_coupons_batch_notice( ?array $job ): string {
	return match ( true ) {
		null === $job => 'job_busy',
		$job['failures'] > 0 => 'job_unread',
		default => 'job_advanced',
	};
}

/**
 * Decide what follows on the button that deletes the selected coupons: the page asks first.
 *
 * Nothing is deleted here. The confirmation posts the action 'delete_confirmed'.
 *
 * @since 2.7.1
 * @param array{action: string, ids: mixed, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}} $submission Submitted form.
 * @return string|null Null to show the confirmation, or the address that says that nothing was selected.
 */
function es_optimizer_coupons_before_delete( array $submission ): ?string {
	$result = [
		'changed' => [],
		'skipped' => [],
	];

	return [] === es_optimizer_coupons_normalize_ids( $submission['ids'], $result ) ? es_optimizer_coupons_result_url( 'delete', $submission['filter'], $result ) : null;
}

/**
 * Read the coupons whose permanent deletion waits for a confirmation.
 *
 * The form that selects them posts to this page, which answers with the confirmation.
 *
 * @since 2.7.1
 * @return array<int, int> Coupon IDs, or none when the page was reached in another way.
 */
function es_optimizer_coupons_read_selection(): array {
	if ( ! es_optimizer_coupons_is_submission() ) {
		return [];
	}

	check_admin_referer( 'es_optimizer_coupons' );

	$submission = es_optimizer_coupons_read_submission();
	$result     = [
		'changed' => [],
		'skipped' => [],
	];

	return 'delete' === $submission['action'] ? es_optimizer_coupons_normalize_ids( $submission['ids'], $result ) : [];
}

/**
 * Move the selected coupons to the Trash, or delete them permanently.
 *
 * @since 2.5.0
 * @param array{action: string, ids: mixed, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}} $submission Submitted form, whose action is 'trash' or 'delete_confirmed'.
 * @param int                                                                                                                                                           $user_id    Current user.
 * @return string Address that shows the result.
 */
function es_optimizer_coupons_remove_selected( array $submission, int $user_id ): string {
	$force  = 'delete_confirmed' === $submission['action'];
	$action = $force ? 'delete' : 'trash';
	$codes  = es_optimizer_coupons_read_codes( $submission['ids'] );
	$result = es_optimizer_coupons_remove( $submission['ids'], $force, $user_id );

	es_optimizer_history_add( 'coupons_' . $action, array_intersect_key( $codes, array_flip( $result['changed'] ) ) );

	return es_optimizer_coupons_result_url( $action, $submission['filter'], $result );
}

/**
 * Read the codes of coupons, for the history, while they still exist.
 *
 * @since 2.8.0
 * @param mixed $ids Coupon IDs as submitted.
 * @return array<int, string> Codes by coupon ID.
 */
function es_optimizer_coupons_read_codes( mixed $ids ): array {
	$result = [
		'changed' => [],
		'skipped' => [],
	];
	$codes  = [];

	foreach ( es_optimizer_coupons_normalize_ids( $ids, $result ) as $coupon_id ) {
		$codes[ $coupon_id ] = get_post( $coupon_id )->post_title ?? '';
	}

	return $codes;
}

/**
 * Check whether the request submits a Used Coupons form.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only the request method and whether the form's action field is present.
 * @return bool Whether a Used Coupons form was posted.
 */
function es_optimizer_coupons_is_submission(): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detects the form; the caller checks the nonce before reading it.
	return isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_coupons_action'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
}

/**
 * Read the submitted action. Called only after the capability and nonce checks.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the submitted form.
 * @return array{action: string, ids: mixed, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}} The action key, the coupon IDs as submitted, and the filter the form was shown with.
 */
function es_optimizer_coupons_read_submission(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller has checked the nonce.
	$action = isset( $_POST['es_optimizer_coupons_action'] ) && is_string( $_POST['es_optimizer_coupons_action'] ) ? sanitize_key( wp_unslash( $_POST['es_optimizer_coupons_action'] ) ) : '';
	// Each ID is checked to be a string of digits or an integer, so nothing else is read from it.
	$ids = isset( $_POST['coupon_ids'] ) ? wp_unslash( $_POST['coupon_ids'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- See above.
	// The filter fields are read by name and sanitized one by one in es_optimizer_coupons_read_filter().
	$filter = es_optimizer_coupons_read_filter( wp_unslash( array_intersect_key( $_POST, array_flip( es_optimizer_coupons_filter_names() ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- See above.
	// phpcs:enable

	return [
		'action' => $action,
		'ids'    => $ids,
		'filter' => $filter,
	];
}

/**
 * Get the query arguments that keep a filter in a link.
 *
 * @since 2.5.0
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter Filter.
 * @return array<string, int|string> Query arguments, without empty ones.
 */
function es_optimizer_coupons_filter_args( array $filter ): array {
	return array_filter( es_optimizer_coupons_stored_filter( $filter ), static fn ( int|string $value ): bool => '' !== $value && 0 !== $value );
}

/**
 * Get the names of the filter's fields, in links and forms.
 *
 * @since 2.5.0
 * @return array<int, string> Field names.
 */
function es_optimizer_coupons_filter_names(): array {
	return [ 'es_one_time', 'es_search', 'es_prefix', 'es_author', 'es_expired', 'es_last_used', 'es_never_used' ];
}

/**
 * Build the address that shows a notice.
 *
 * @since 2.5.0
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter Filter to keep.
 * @param string                                                                                                             $notice Notice code.
 * @return string Admin URL.
 */
function es_optimizer_coupons_notice_url( array $filter, string $notice ): string {
	return es_optimizer_coupons_page_url( es_optimizer_coupons_filter_args( $filter ) + [ 'es_notice' => $notice ] );
}

/**
 * Build the address that shows the result of trashing or deleting the selected coupons.
 *
 * @since 2.5.0
 * @param string                                                                                                             $action 'trash' or 'delete'.
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter Filter to keep.
 * @param array{changed: array<int, int>, skipped: array<string, int>}                                                       $result Result.
 * @return string Admin URL with the counts.
 */
function es_optimizer_coupons_result_url( string $action, array $filter, array $result ): string {
	$args = es_optimizer_coupons_filter_args( $filter ) + [
		'es_action'  => $action,
		'es_changed' => count( $result['changed'] ),
	];

	foreach ( $result['skipped'] as $reason => $count ) {
		$args[ 'es_skipped_' . $reason ] = $count;
	}

	return es_optimizer_coupons_page_url( $args );
}

/**
 * Get the reasons a coupon can be skipped.
 *
 * @since 2.5.0
 * @return array<int, string> Reason codes.
 */
function es_optimizer_coupons_skip_reasons(): array {
	return [ 'not_coupon', 'trashed', 'usable', 'no_permission', 'failed', 'invalid' ];
}

/**
 * Get the message for a reason a coupon was skipped.
 *
 * @since 2.5.0
 * @param string $reason Reason code.
 * @param int    $count  Number of coupons.
 * @return string Message, or an empty string for an unknown reason.
 */
function es_optimizer_coupons_get_skip_message( string $reason, int $count ): string {
	$message = match ( $reason ) {
		/* translators: %d: Number of coupons. */
		'not_coupon' => _n( '%d entry was skipped: it is no longer a coupon.', '%d entries were skipped: they are no longer coupons.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of coupons. */
		'trashed' => _n( '%d coupon was skipped: it is already in the Trash.', '%d coupons were skipped: they are already in the Trash.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of coupons. */
		'usable' => _n( '%d coupon was skipped: it can be used again, for example because its usage limit was raised or its expiry date moved.', '%d coupons were skipped: they can be used again, for example because their usage limit was raised or their expiry date moved.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of coupons. */
		'no_permission' => _n( '%d coupon was skipped: your account may not delete it.', '%d coupons were skipped: your account may not delete them.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of coupons. */
		'failed' => _n( '%d coupon could not be removed. Try again, or remove it on the Coupons screen.', '%d coupons could not be removed. Try again, or remove them on the Coupons screen.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of entries. */
		'invalid' => _n( '%d entry was not a coupon ID or was over the limit of 500 coupons per change.', '%d entries were not coupon IDs or were over the limit of 500 coupons per change.', $count, 'enginescript-site-optimizer' ),
		default => '',
	};

	return '' === $message ? '' : sprintf( $message, $count );
}

/**
 * Get the message of a notice.
 *
 * @since 2.5.0
 * @param string $notice Notice code.
 * @return string Message.
 */
function es_optimizer_coupons_get_notice_message( string $notice ): string {
	return match ( $notice ) {
		'job_started' => __( 'Removal of all matching coupons started. It runs in the background in batches of 100; reload this page to see its progress.', 'enginescript-site-optimizer' ),
		'job_advanced' => __( 'One more batch of coupons was handled.', 'enginescript-site-optimizer' ),
		'job_unread' => __( 'The coupons could not be read from the database, so this batch removed nothing. Try again in a moment.', 'enginescript-site-optimizer' ),
		'job_busy' => __( 'A batch is running at this moment, or the removal has ended. Reload the page to see its progress.', 'enginescript-site-optimizer' ),
		'job_cancelled' => __( 'The removal was stopped. Coupons already removed stay removed; those in the Trash can be restored from it.', 'enginescript-site-optimizer' ),
		'job_not_running' => __( 'No removal is running.', 'enginescript-site-optimizer' ),
		'job_dismissed' => __( 'The finished removal was cleared from this page.', 'enginescript-site-optimizer' ),
		'job_running' => __( 'A removal is already running. Wait for it to finish, or stop it first.', 'enginescript-site-optimizer' ),
		'nothing_matches' => __( 'No coupon matches, so nothing was removed.', 'enginescript-site-optimizer' ),
		default => __( 'The removal could not be started. Reload the page and try again.', 'enginescript-site-optimizer' ),
	};
}

/**
 * Read the result of the last action from the redirect's query arguments.
 *
 * @since 2.5.0
 * @return array{action: string, changed: int, skipped: array<string, int>, notice: string}|null The result, or null when the page was not reached by a redirect.
 */
function es_optimizer_coupons_read_result(): ?array {
	if ( null === es_optimizer_autoload_query_int( 'es_changed' ) && '' === es_optimizer_autoload_query_key( 'es_notice' ) ) {
		return null;
	}

	$skipped = [];

	foreach ( es_optimizer_coupons_skip_reasons() as $reason ) {
		$skipped[ $reason ] = es_optimizer_autoload_query_int( 'es_skipped_' . $reason ) ?? 0;
	}

	return [
		'action'  => 'delete' === es_optimizer_autoload_query_key( 'es_action' ) ? 'delete' : 'trash',
		'changed' => es_optimizer_autoload_query_int( 'es_changed' ) ?? 0,
		'skipped' => array_filter( $skipped ),
		'notice'  => es_optimizer_autoload_query_key( 'es_notice' ),
	];
}

/**
 * Turn the result of an action into the lines of a notice.
 *
 * @since 2.5.0
 * @param array{action: string, changed: int, skipped: array<string, int>, notice: string} $result Result of the action.
 * @return array{lines: array<int, string>, type: string} Lines, never empty, and the notice type: success, warning, or error.
 */
function es_optimizer_coupons_get_result_lines( array $result ): array {
	if ( '' !== $result['notice'] ) {
		return [
			'lines' => [ es_optimizer_coupons_get_notice_message( $result['notice'] ) ],
			'type'  => match ( $result['notice'] ) {
				'job_started', 'job_advanced', 'job_cancelled', 'job_dismissed' => 'success',
				'job_failed', 'job_unread' => 'error',
				default => 'warning',
			},
		];
	}

	$changed = $result['changed'];
	$lines   = [];

	if ( $changed > 0 ) {
		$lines[] = sprintf(
			'delete' === $result['action']
				/* translators: %d: Number of coupons. */
				? _n( '%d coupon was deleted permanently.', '%d coupons were deleted permanently.', $changed, 'enginescript-site-optimizer' )
				/* translators: %d: Number of coupons. */
				: _n( '%d coupon was moved to the Trash.', '%d coupons were moved to the Trash.', $changed, 'enginescript-site-optimizer' ),
			$changed
		);
	}

	foreach ( $result['skipped'] as $reason => $count ) {
		$lines[] = es_optimizer_coupons_get_skip_message( $reason, $count );
	}

	return [
		'lines' => [] === $lines ? [ __( 'Nothing was selected, so nothing was removed.', 'enginescript-site-optimizer' ) ] : $lines,
		'type'  => 0 === $changed || count( $lines ) > 1 ? 'warning' : 'success',
	];
}

/**
 * Print the result of the last action, read from the redirect's query arguments.
 *
 * @since 2.5.0
 */
function es_optimizer_coupons_render_result(): void {
	$result = es_optimizer_coupons_read_result();

	if ( null === $result ) {
		return;
	}

	$notice = es_optimizer_coupons_get_result_lines( $result );

	echo '<div class="notice notice-' . esc_attr( $notice['type'] ) . '">';

	foreach ( $notice['lines'] as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}

	echo '</div>';
}

/**
 * Get the help text of the tab: what it does, its effect, and its performance.
 *
 * @since 2.5.0
 * @since 2.7.1 Adds a summary, which is always shown.
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_coupons_get_help(): array {
	return [
		'summary'     => __( 'Find the WooCommerce coupons that can no longer be used, and remove them. Orders are not changed.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Lists the WooCommerce coupons that can no longer be used, whatever created them: the Coupons screen, an import, the REST API, or another plugin. A coupon is listed when its usage count has reached a usage limit above zero, or when its expiry date has passed; the "Why" column says which. The filters narrow the list: coupons limited to one use, codes that contain or start with some text, coupons created by one user, coupons that expired some months ago, coupons never used, and coupons last used some months ago. The last use is the date of the newest order that used the code; WooCommerce does not record it otherwise, so a coupon whose orders were deleted shows "unknown" and is left out of that filter. The selected coupons, or all that match, can be moved to the Trash or deleted permanently.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'Orders are not changed: an order keeps the code and the discount of each coupon it used, so order screens, invoices, and refunds still show them. WooCommerce Analytics keeps counting the orders and discounts of a removed coupon, and lists a permanently deleted one as "(Deleted)". A trashed coupon can be restored from the Trash on the Coupons screen until the Trash is emptied; a permanently deleted coupon cannot. A deleted code can be created again by anyone who manages coupons. Every coupon is checked again just before it is removed, so one that was given a higher limit or a later expiry date since the list was shown is left alone. Removing all matching coupons runs in the background in batches of 100, through WooCommerce\'s Action Scheduler, and includes only coupons that already matched when it started.', 'enginescript-site-optimizer' ),
		'performance' => __( 'Each removed coupon takes its row in the posts table and about a dozen rows in the postmeta table with it, more for coupons used by many customers, so large stores of single-use codes shrink noticeably. Shoppers do not notice the difference. Showing the list runs two database queries over the coupons, which also read the coupon lines of all orders to find the last use of each code; on a store with hundreds of thousands of orders this can take a second or two. Each batch of the background removal takes a few seconds.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Render the Used Coupons page of the settings screen.
 *
 * The settings page checks the capability before it prints any tab.
 *
 * @since 2.5.0
 */
function es_optimizer_coupons_render_tab(): void {
	$view     = es_optimizer_coupons_read_view();
	$job      = es_optimizer_coupons_get_job();
	$selected = es_optimizer_coupons_read_selection();

	es_optimizer_coupons_render_result();
	es_optimizer_render_tab_help( __( 'Used Coupons', 'enginescript-site-optimizer' ), es_optimizer_coupons_get_help() );

	if ( null !== $job ) {
		es_optimizer_coupons_render_job( $job, $view );
	}

	if ( [] !== $selected ) {
		es_optimizer_coupons_render_selection_confirmation( $view, $selected );

		return;
	}

	if ( '' !== $view['confirm'] && ( null === $job || 'running' !== $job['state'] ) ) {
		es_optimizer_coupons_render_confirmation( $view );

		return;
	}

	es_optimizer_render_list_title( __( 'Coupons', 'enginescript-site-optimizer' ) );
	es_optimizer_coupons_render_filter_form( $view );
	es_optimizer_coupons_render_list( $view, null !== $job && 'running' === $job['state'] );
}

/**
 * Read the filter, page, page size, and confirmation the tab shows.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the view parameters; each is reduced to a known value, a number, or plain text.
 * @return array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} View parameters.
 */
function es_optimizer_coupons_read_view(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view parameters.
	$per_page = isset( $_GET['per_page'] ) && is_string( $_GET['per_page'] ) ? absint( $_GET['per_page'] ) : 0;
	$confirm  = es_optimizer_autoload_query_key( 'es_confirm' );
	// The filter fields are read by name and sanitized one by one in es_optimizer_coupons_read_filter().
	$filter = es_optimizer_coupons_read_filter( wp_unslash( array_intersect_key( $_GET, array_flip( es_optimizer_coupons_filter_names() ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- See above.

	return [
		'filter'   => $filter,
		'paged'    => isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		'per_page' => in_array( $per_page, es_optimizer_coupons_page_sizes(), true ) ? $per_page : 50,
		'confirm'  => in_array( $confirm, [ 'trash', 'delete' ], true ) ? $confirm : '',
	];
	// phpcs:enable
}

/**
 * Get the filter of the view, as the queries take it.
 *
 * @since 2.5.0
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view View parameters.
 * @return array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} Filter.
 */
function es_optimizer_coupons_view_filter( array $view ): array {
	return $view['filter'];
}

/**
 * Print the state of the "delete all" job, with its buttons.
 *
 * @since 2.5.0
 * @param array{mode: string, filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, ceiling: int, user: int, total: int, done: int, skipped: int, state: string, started: int, updated: int, failures: int} $job  Job.
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string}                                                                                           $view View parameters.
 */
function es_optimizer_coupons_render_job( array $job, array $view ): void {
	$verb = 'delete' === $job['mode'] ? __( 'deleted permanently', 'enginescript-site-optimizer' ) : __( 'moved to the Trash', 'enginescript-site-optimizer' );
	$text = match ( $job['state'] ) {
		/* translators: 1: Number of coupons handled, 2: Number of coupons matching at the start, 3: "moved to the Trash" or "deleted permanently", 4: Number skipped, 5: Date and time of the last batch. */
		'running' => __( 'Removing all matching coupons: %1$s of %2$s %3$s so far, %4$s skipped. Last batch: %5$s.', 'enginescript-site-optimizer' ),
		/* translators: 1: Number of coupons handled, 2: Number of coupons matching at the start, 3: "moved to the Trash" or "deleted permanently", 4: Number skipped, 5: Date and time of the last batch. */
		'cancelled' => __( 'The removal was stopped: %1$s of %2$s coupons were %3$s, %4$s skipped. Stopped: %5$s.', 'enginescript-site-optimizer' ),
		/* translators: 1: Number of coupons handled, 2: Number of coupons matching at the start, 3: "moved to the Trash" or "deleted permanently", 4: Number skipped, 5: Date and time it finished. */
		default => __( 'The removal finished: %1$s of %2$s coupons were %3$s, %4$s skipped. Finished: %5$s.', 'enginescript-site-optimizer' ),
	};

	echo '<div class="notice notice-info inline es-optimizer-coupons-job"><p>';
	echo esc_html( sprintf( $text, number_format_i18n( $job['done'] ), number_format_i18n( $job['total'] ), $verb, number_format_i18n( $job['skipped'] ), es_optimizer_autoload_format_time( $job['updated'] ) ) );

	if ( 'running' === $job['state'] && $job['failures'] >= ES_SITE_OPTIMIZER_COUPONS_MAX_FAILURES ) {
		echo '</p><p>' . esc_html__( 'The coupons could not be read from the database several times, so no further batch is scheduled. Run the next batch to continue.', 'enginescript-site-optimizer' );
	}

	echo '</p><p>';
	es_optimizer_coupons_render_job_buttons( 'running' === $job['state'], $view );
	echo '</p></div>';
}

/**
 * Print the buttons of the job: run the next batch and stop while it runs, else clear the message.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Which buttons apply depends only on whether the job runs.
 * @param bool                                                                                                                                                                          $running Whether the job is running.
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view    View parameters.
 */
function es_optimizer_coupons_render_job_buttons( bool $running, array $view ): void {
	if ( ! $running ) {
		es_optimizer_coupons_render_action_button( 'dismiss', __( 'Clear this message', 'enginescript-site-optimizer' ), $view );

		return;
	}

	es_optimizer_coupons_render_action_button( 'continue', __( 'Run the next batch now', 'enginescript-site-optimizer' ), $view );
	es_optimizer_coupons_render_action_button( 'cancel', __( 'Stop the removal', 'enginescript-site-optimizer' ), $view );
}

/**
 * Print a one-button form that posts an action with the tab's nonce and the current filter.
 *
 * @since 2.5.0
 * @param string                                                                                                                                                                        $action Action key.
 * @param string                                                                                                                                                                        $label  Button text.
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view   View parameters.
 * @param string                                                                                                                                                                        $type   Button class: 'secondary' or 'primary'.
 * @param array<int, int>                                                                                                                                                               $ids    Coupons that the action is about, when it is about a selection.
 */
function es_optimizer_coupons_render_action_button( string $action, string $label, array $view, string $type = 'secondary', array $ids = [] ): void {
	echo '<form method="post" action="' . esc_url( es_optimizer_coupons_page_url() ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	wp_nonce_field( 'es_optimizer_coupons' );
	es_optimizer_coupons_render_filter_fields( $view );

	foreach ( $ids as $coupon_id ) {
		echo '<input type="hidden" name="coupon_ids[]" value="' . esc_attr( (string) $coupon_id ) . '" />';
	}

	echo '<input type="hidden" name="es_optimizer_coupons_action" value="' . esc_attr( $action ) . '" />';
	submit_button( $label, $type, '', false );
	echo '</form>';
}

/**
 * Print the hidden fields that carry the filter in a posted form.
 *
 * @since 2.5.0
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view View parameters.
 */
function es_optimizer_coupons_render_filter_fields( array $view ): void {
	foreach ( es_optimizer_coupons_filter_args( $view['filter'] ) as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" />';
	}
}

/**
 * Describe a filter in sentences, for the confirmation.
 *
 * @since 2.5.0
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter Filter.
 * @return array<int, string> One sentence per narrowing; none for the whole list.
 */
function es_optimizer_coupons_describe_filter( array $filter ): array {
	$authors = $filter['author'] > 0 ? es_optimizer_coupons_authors() : [];
	$lines   = [
		/* translators: %s: Text. */
		'' !== $filter['search'] ? sprintf( __( 'Only codes that contain "%s".', 'enginescript-site-optimizer' ), $filter['search'] ) : '',
		/* translators: %s: Text. */
		'' !== $filter['prefix'] ? sprintf( __( 'Only codes that start with "%s".', 'enginescript-site-optimizer' ), $filter['prefix'] ) : '',
		/* translators: %s: User login name. */
		$filter['author'] > 0 ? sprintf( __( 'Only coupons created by %s.', 'enginescript-site-optimizer' ), $authors[ $filter['author'] ] ?? '#' . $filter['author'] ) : '',
		$filter['one_time'] ? __( 'Only coupons limited to one use.', 'enginescript-site-optimizer' ) : '',
		$filter['never_used'] ? __( 'Only coupons that were never used.', 'enginescript-site-optimizer' ) : '',
		es_optimizer_coupons_describe_months( $filter ),
	];

	return array_values( array_filter( $lines ) );
}

/**
 * Describe the month filters in one sentence.
 *
 * @since 2.5.0
 * @param array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool} $filter Filter.
 * @return string Sentence, or an empty string.
 */
function es_optimizer_coupons_describe_months( array $filter ): string {
	$expired = match ( true ) {
		0 === $filter['expired'] => __( 'Only expired coupons.', 'enginescript-site-optimizer' ),
		/* translators: %d: Number of months. */
		$filter['expired'] > 0 => sprintf( _n( 'Only coupons that expired more than %d month ago.', 'Only coupons that expired more than %d months ago.', $filter['expired'], 'enginescript-site-optimizer' ), $filter['expired'] ),
		default => '',
	};
	/* translators: %d: Number of months. */
	$used = $filter['last_used'] > 0 ? sprintf( _n( 'Only coupons whose last order is more than %d month old.', 'Only coupons whose last order is more than %d months old.', $filter['last_used'], 'enginescript-site-optimizer' ), $filter['last_used'] ) : '';

	return trim( $expired . ' ' . $used );
}

/**
 * Print the confirmation that comes before every coupon that matches is removed.
 *
 * @since 2.5.0
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view View parameters.
 */
function es_optimizer_coupons_render_confirmation( array $view ): void {
	$filter = es_optimizer_coupons_view_filter( $view );
	$count  = es_optimizer_coupons_count( $filter ) ?? 0;
	$delete = 'delete' === $view['confirm'];

	echo '<h2>' . esc_html( $delete ? __( 'Delete all matching coupons permanently?', 'enginescript-site-optimizer' ) : __( 'Move all matching coupons to the Trash?', 'enginescript-site-optimizer' ) ) . '</h2>';
	/* translators: %s: Number of coupons. */
	echo '<p>' . esc_html( sprintf( _n( '%s coupon that can no longer be used matches.', '%s coupons that can no longer be used match.', $count, 'enginescript-site-optimizer' ), number_format_i18n( $count ) ) ) . '</p>';

	foreach ( es_optimizer_coupons_describe_filter( $filter ) as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}

	echo '<p>' . esc_html( $delete ? __( 'Deleted coupons cannot be restored. Orders keep the codes and discounts they used.', 'enginescript-site-optimizer' ) : __( 'Trashed coupons can be restored from the Trash on the Coupons screen until it is emptied.', 'enginescript-site-optimizer' ) ) . '</p>';
	echo '<p>' . esc_html__( 'The removal runs in the background in batches of 100 and includes only the coupons that match now.', 'enginescript-site-optimizer' ) . '</p>';

	if ( $count > 0 ) {
		es_optimizer_coupons_render_action_button( $delete ? 'start_delete' : 'start_trash', $delete ? __( 'Yes, delete them permanently', 'enginescript-site-optimizer' ) : __( 'Yes, move them to the Trash', 'enginescript-site-optimizer' ), $view, 'primary' );
	}

	printf( '<a href="%1$s" class="button">%2$s</a>', esc_url( es_optimizer_coupons_page_url( es_optimizer_coupons_filter_args( $filter ) ) ), esc_html__( 'Cancel', 'enginescript-site-optimizer' ) );
}

/**
 * Print the confirmation that comes before the selected coupons are deleted permanently.
 *
 * @since 2.7.1
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view View parameters.
 * @param array<int, int>                                                                                                                                                               $ids  Selected coupons, at least one.
 */
function es_optimizer_coupons_render_selection_confirmation( array $view, array $ids ): void {
	$count = count( $ids );
	$more  = $count - ES_SITE_OPTIMIZER_COUPONS_NAMED_IDS;

	/* translators: %d: Number of coupons. */
	echo '<h2>' . esc_html( sprintf( _n( 'Delete the %d selected coupon permanently?', 'Delete the %d selected coupons permanently?', $count, 'enginescript-site-optimizer' ), $count ) ) . '</h2>'; /* nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string */
	echo '<ul class="ul-disc es-optimizer-selected">';

	foreach ( array_slice( $ids, 0, ES_SITE_OPTIMIZER_COUPONS_NAMED_IDS ) as $coupon_id ) {
		echo '<li>' . esc_html( es_optimizer_coupons_code( $coupon_id ) ) . '</li>';
	}

	if ( $more > 0 ) {
		/* translators: %d: Number of coupons. */
		echo '<li>' . esc_html( sprintf( _n( 'and %d more', 'and %d more', $more, 'enginescript-site-optimizer' ), $more ) ) . '</li>';
	}

	echo '</ul>';
	echo '<p>' . esc_html__( 'Deleted coupons cannot be restored. Orders keep the codes and discounts they used.', 'enginescript-site-optimizer' ) . '</p>';
	es_optimizer_coupons_render_action_button( 'delete_confirmed', __( 'Yes, delete them permanently', 'enginescript-site-optimizer' ), $view, 'primary', $ids );
	printf( '<a href="%1$s" class="button">%2$s</a>', esc_url( es_optimizer_coupons_page_url( es_optimizer_coupons_list_args( $view, $view['paged'] ) ) ), esc_html__( 'Cancel', 'enginescript-site-optimizer' ) );
}

/**
 * Get the code of a coupon.
 *
 * @since 2.7.1
 * @param int $coupon_id Coupon ID.
 * @return string Code, or the ID after a number sign for a post that is no longer a coupon.
 */
function es_optimizer_coupons_code( int $coupon_id ): string {
	$post = get_post( $coupon_id );

	return $post instanceof WP_Post && 'shop_coupon' === $post->post_type ? $post->post_title : '#' . $coupon_id;
}

/**
 * Get the query arguments that lead to a page of the list, with its filter and page size.
 *
 * @since 2.7.1
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view  View parameters.
 * @param int                                                                                                                                                                           $paged Page of the list.
 * @return array<string, int|string> Query arguments, without those that have their default value.
 */
function es_optimizer_coupons_list_args( array $view, int $paged ): array {
	return es_optimizer_coupons_filter_args( $view['filter'] ) + array_filter(
		[
			'per_page' => 50 === $view['per_page'] ? 0 : $view['per_page'],
			'paged'    => $paged > 1 ? $paged : 0,
		]
	);
}

/**
 * Get the columns of the list, after its checkbox column.
 *
 * @since 2.7.1
 * @return array<string, string> Column headings, keyed by column ID.
 */
function es_optimizer_coupons_columns(): array {
	return [
		'code'      => __( 'Code', 'enginescript-site-optimizer' ),
		'discount'  => __( 'Discount', 'enginescript-site-optimizer' ),
		'why'       => __( 'Why', 'enginescript-site-optimizer' ),
		'usage'     => __( 'Usage / limit', 'enginescript-site-optimizer' ),
		'used_by'   => __( 'Used by', 'enginescript-site-optimizer' ),
		'last_used' => __( 'Last order', 'enginescript-site-optimizer' ),
		'created'   => __( 'Created', 'enginescript-site-optimizer' ),
		'expires'   => __( 'Expires', 'enginescript-site-optimizer' ),
	];
}

/**
 * Print the filter: one-time coupons only, code search, and rows per page.
 *
 * @since 2.5.0
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view View parameters.
 */
function es_optimizer_coupons_render_filter_form( array $view ): void {
	$filter = $view['filter'];
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="es-optimizer-coupons-filter">
		<input type="hidden" name="page" value="es-optimizer-settings" />
		<input type="hidden" name="tab" value="coupons" />
		<p>
			<span class="es-optimizer-pair">
				<label for="es-optimizer-coupons-search"><?php esc_html_e( 'Code contains', 'enginescript-site-optimizer' ); ?></label>
				<input type="search" id="es-optimizer-coupons-search" name="es_search" value="<?php echo esc_attr( $filter['search'] ); ?>" />
			</span>
			<span class="es-optimizer-pair">
				<label for="es-optimizer-coupons-prefix"><?php esc_html_e( 'Code starts with', 'enginescript-site-optimizer' ); ?></label>
				<input type="text" id="es-optimizer-coupons-prefix" name="es_prefix" value="<?php echo esc_attr( $filter['prefix'] ); ?>" />
			</span>
			<?php es_optimizer_coupons_render_author_select( $filter['author'] ); ?>
		</p>
		<p>
			<?php
			es_optimizer_coupons_render_month_select( 'es_expired', __( 'Expired', 'enginescript-site-optimizer' ), $filter['expired'], true );
			es_optimizer_coupons_render_month_select( 'es_last_used', __( 'Last order', 'enginescript-site-optimizer' ), $filter['last_used'], false );
			?>
		</p>
		<p>
			<span class="es-optimizer-pair">
				<input id="es-optimizer-coupons-one-time" type="checkbox" name="es_one_time" value="1"<?php checked( $filter['one_time'] ); ?> />
				<label for="es-optimizer-coupons-one-time"><?php esc_html_e( 'One-time coupons only', 'enginescript-site-optimizer' ); ?></label>
			</span>
			<span class="es-optimizer-pair">
				<input id="es-optimizer-coupons-never-used" type="checkbox" name="es_never_used" value="1"<?php checked( $filter['never_used'] ); ?> />
				<label for="es-optimizer-coupons-never-used"><?php esc_html_e( 'Never used', 'enginescript-site-optimizer' ); ?></label>
			</span>
		</p>
		<p>
			<span class="es-optimizer-pair">
				<label for="es-optimizer-coupons-per-page"><?php esc_html_e( 'Coupons per page', 'enginescript-site-optimizer' ); ?></label>
				<select id="es-optimizer-coupons-per-page" name="per_page">
					<?php foreach ( es_optimizer_coupons_page_sizes() as $size ) : ?>
						<option value="<?php echo esc_attr( (string) $size ); ?>"<?php selected( $size, $view['per_page'] ); ?>><?php echo esc_html( number_format_i18n( $size ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</span>
			<?php submit_button( __( 'Filter', 'enginescript-site-optimizer' ), 'secondary', '', false ); ?>
		</p>
	</form>
	<?php
}

/**
 * Print the "created by" filter, when coupons have authors.
 *
 * @since 2.5.0
 * @param int $current Selected user ID, or 0 for anyone.
 */
function es_optimizer_coupons_render_author_select( int $current ): void {
	$authors = es_optimizer_coupons_authors();

	if ( [] === $authors ) {
		return;
	}

	echo '<span class="es-optimizer-pair"><label for="es-optimizer-coupons-author">' . esc_html__( 'Created by', 'enginescript-site-optimizer' ) . '</label> ';
	echo '<select id="es-optimizer-coupons-author" name="es_author"><option value="0">' . esc_html__( 'Anyone', 'enginescript-site-optimizer' ) . '</option>';

	foreach ( $authors as $author_id => $login ) {
		echo '<option value="' . esc_attr( (string) $author_id ) . '"' . selected( $author_id, $current, false ) . '>' . esc_html( $login ) . '</option>'; /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */
	}

	echo '</select></span>';
}

/**
 * Print a filter that picks a number of months.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Only the expiry filter has an "at any time" choice.
 * @param string $name    Field name: es_expired or es_last_used.
 * @param string $label   Label.
 * @param int    $current Selected months; 0 for "at any time" when $any, -1 or 0 for no filter.
 * @param bool   $any     Whether to offer "at any time".
 */
function es_optimizer_coupons_render_month_select( string $name, string $label, int $current, bool $any ): void {
	$field_id = 'es-optimizer-coupons-' . str_replace( '_', '-', substr( $name, 3 ) );
	$choices  = [ '' => __( 'Any time, or not', 'enginescript-site-optimizer' ) ];

	if ( $any ) {
		$choices['any'] = __( 'At any time', 'enginescript-site-optimizer' );
	}

	foreach ( es_optimizer_coupons_month_choices() as $months ) {
		/* translators: %d: Number of months. */
		$choices[ (string) $months ] = sprintf( _n( 'More than %d month ago', 'More than %d months ago', $months, 'enginescript-site-optimizer' ), $months );
	}

	$selected = match ( true ) {
		$any && 0 === $current => 'any',
		$current > 0 => (string) $current,
		default => '',
	};

	echo '<span class="es-optimizer-pair"><label for="' . esc_attr( $field_id ) . '">' . esc_html( $label ) . '</label> ';
	echo '<select id="' . esc_attr( $field_id ) . '" name="' . esc_attr( $name ) . '">';

	foreach ( $choices as $value => $text ) {
		echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $value, $selected, false ) . '>' . esc_html( $text ) . '</option>';
	}

	echo '</select></span> ';
}

/**
 * Print the list of coupons that can no longer be used, with its form and buttons.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") While a removal runs, the buttons that start another are left out.
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view    View parameters.
 * @param bool                                                                                                                                                                          $running Whether a "delete all" job is running.
 */
function es_optimizer_coupons_render_list( array $view, bool $running ): void {
	$filter = es_optimizer_coupons_view_filter( $view );
	$total  = es_optimizer_coupons_count( $filter );
	$pages  = max( 1, (int) ceil( ( $total ?? 0 ) / $view['per_page'] ) );
	$paged  = min( $view['paged'], $pages );
	$rows   = null === $total ? null : es_optimizer_coupons_find( $filter, $view['per_page'], ( $paged - 1 ) * $view['per_page'] );

	if ( null === $rows ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The coupons could not be read from the database. Reload the page to try again.', 'enginescript-site-optimizer' ) . '</p></div>';

		return;
	}

	if ( $total > 0 && ! $running ) {
		es_optimizer_coupons_render_all_links( $view, $total );
	}

	es_optimizer_coupons_open_form( $view, $paged, count( $rows ) );
	es_optimizer_coupons_render_rows( $rows );
	es_optimizer_coupons_close_form( $view, $paged, $pages, (int) $total, count( $rows ) );
}

/**
 * Print the links to the confirmation of removing every matching coupon.
 *
 * @since 2.5.0
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view  View parameters.
 * @param int                                                                                                                                                                           $total Number of matching coupons.
 */
function es_optimizer_coupons_render_all_links( array $view, int $total ): void {
	$args = es_optimizer_coupons_filter_args( es_optimizer_coupons_view_filter( $view ) );

	echo '<p>';
	/* translators: %s: Number of coupons. */
	printf( '<a href="%1$s" class="button">%2$s</a> ', esc_url( es_optimizer_coupons_page_url( $args + [ 'es_confirm' => 'trash' ] ) ), esc_html( sprintf( _n( 'Move the %s matching coupon to the Trash…', 'Move all %s matching coupons to the Trash…', $total, 'enginescript-site-optimizer' ), number_format_i18n( $total ) ) ) );
	/* translators: %s: Number of coupons. */
	printf( '<a href="%1$s" class="button">%2$s</a>', esc_url( es_optimizer_coupons_page_url( $args + [ 'es_confirm' => 'delete' ] ) ), esc_html( sprintf( _n( 'Delete the %s matching coupon permanently…', 'Delete all %s matching coupons permanently…', $total, 'enginescript-site-optimizer' ), number_format_i18n( $total ) ) ) ); /* nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string */
	echo '</p>';
}

/**
 * Print the opening of the list's form, the buttons above the list, and the table's head.
 *
 * @since 2.5.0
 * @since 2.7.1 The $shown parameter.
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view  View parameters.
 * @param int                                                                                                                                                                           $paged Current page.
 * @param int                                                                                                                                                                           $shown Number of coupons on this page; an empty list has no buttons above it.
 */
function es_optimizer_coupons_open_form( array $view, int $paged, int $shown ): void {
	$columns = es_optimizer_coupons_columns();
	$args    = es_optimizer_coupons_list_args( $view, $paged );
	?>
	<form method="post" action="<?php echo esc_url( es_optimizer_coupons_page_url( $args ) ); /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */ ?>">
		<?php
		wp_nonce_field( 'es_optimizer_coupons' );
		es_optimizer_coupons_render_filter_fields( $view );

		if ( $shown > 0 ) {
			es_optimizer_coupons_render_buttons();
		}
		?>
		<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title">
			<thead>
				<tr>
					<td class="manage-column column-cb check-column">
						<input id="es-optimizer-coupons-select-all" type="checkbox" />
						<label for="es-optimizer-coupons-select-all"><span class="screen-reader-text"><?php esc_html_e( 'Select all coupons on this page', 'enginescript-site-optimizer' ); ?></span></label>
					</td>
					<?php es_optimizer_render_list_headings( $columns ); ?>
				</tr>
			</thead>
			<tbody>
	<?php
}

/**
 * Print the rows of the list.
 *
 * @since 2.5.0
 * @param array<int, array{id: int, code: string, status: string, date: string, limit: int, count: int, expires: int, last_used: string}> $rows Coupons on this page.
 */
function es_optimizer_coupons_render_rows( array $rows ): void {
	if ( [] === $rows ) {
		es_optimizer_render_empty_row( es_optimizer_coupons_columns(), __( 'No coupon matches: every coupon can still be used, or the filter leaves none.', 'enginescript-site-optimizer' ) );

		return;
	}

	// One query reads the meta of every coupon on the page, instead of one per coupon.
	update_meta_cache( 'post', array_column( $rows, 'id' ) );
	$types = function_exists( 'wc_get_coupon_types' ) ? wc_get_coupon_types() : [];

	foreach ( $rows as $row ) {
		es_optimizer_coupons_render_row( $row, $types );
	}
}

/**
 * Print one row of the list.
 *
 * @since 2.5.0
 * @param array{id: int, code: string, status: string, date: string, limit: int, count: int, expires: int, last_used: string} $row   Coupon.
 * @param array<array-key, mixed>                                                                                             $types Discount type labels from WooCommerce.
 */
function es_optimizer_coupons_render_row( array $row, array $types ): void {
	$field_id = 'es-optimizer-coupon-' . $row['id'];
	$type     = es_optimizer_autoload_to_string( get_post_meta( $row['id'], 'discount_type', true ) );
	$amount   = es_optimizer_autoload_to_string( get_post_meta( $row['id'], 'coupon_amount', true ) );
	?>
	<tr>
		<th scope="row" class="check-column">
			<input id="<?php echo esc_attr( $field_id ); ?>" type="checkbox" name="coupon_ids[]" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
			<label for="<?php echo esc_attr( $field_id ); ?>"><span class="screen-reader-text">
				<?php
				/* translators: %s: Coupon code. */
				echo esc_html( sprintf( __( 'Select coupon %s', 'enginescript-site-optimizer' ), $row['code'] ) ); /* nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string */
				?>
			</span></label>
		</th>
		<td class="column-code column-primary"><strong><a class="row-title" href="<?php echo esc_url( admin_url( 'post.php?post=' . $row['id'] . '&action=edit' ) ); ?>"><?php echo esc_html( $row['code'] ); ?></a></strong><?php echo 'publish' === $row['status'] ? '' : ' <span class="description">(' . esc_html( $row['status'] ) . ')</span>'; /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */ ?><?php es_optimizer_render_row_toggle(); ?></td>
		<?php
		es_optimizer_render_list_cells(
			es_optimizer_coupons_columns(),
			[
				'discount'  => es_optimizer_autoload_to_string( $types[ $type ] ?? $type ) . ': ' . es_optimizer_coupons_amount_label( $type, $amount ),
				'why'       => es_optimizer_coupons_why_label( $row ),
				'usage'     => number_format_i18n( $row['count'] ) . ' / ' . ( $row['limit'] > 0 ? number_format_i18n( $row['limit'] ) : '∞' ),
				'used_by'   => es_optimizer_coupons_used_by_label( get_post_meta( $row['id'], '_used_by', false ) ),
				'last_used' => es_optimizer_coupons_last_used_label( $row ),
				'created'   => es_optimizer_coupons_created_label( $row['date'] ),
				'expires'   => $row['expires'] > 0 ? es_optimizer_autoload_format_time( $row['expires'] ) : '–',
			]
		);
		?>
	</tr>
	<?php
}

/**
 * Describe a coupon's amount with its unit: a percent sign, or the shop's currency.
 *
 * @since 2.7.1
 * @param string $type   Discount type.
 * @param string $amount Stored amount.
 * @return string Amount, without a unit when another plugin's type does not tell which one it is.
 */
function es_optimizer_coupons_amount_label( string $type, string $amount ): string {
	return match ( true ) {
		! is_numeric( $amount ) => $amount,
		str_contains( $type, 'percent' ) => $amount . '%',
		// WooCommerce answers with markup and entities, and the cell is escaped as text.
		in_array( $type, [ 'fixed_cart', 'fixed_product' ], true ) && function_exists( 'wc_price' ) => html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount ) ), ENT_QUOTES, 'UTF-8' ),
		default => $amount,
	};
}

/**
 * Describe when a coupon was created.
 *
 * @since 2.7.1
 * @param string $date Date of the coupon's post, which WordPress stores in the site's time zone.
 * @return string Date and time, or a dash for a post without a date.
 */
function es_optimizer_coupons_created_label( string $date ): string {
	$time = '' === $date ? 0 : (int) strtotime( $date . ' UTC' );

	// It is formatted in the time zone it was read in, so that it stays as it is stored.
	return $time > 0 ? gmdate( 'Y-m-d H:i', $time ) : '–';
}

/**
 * Say why a coupon can no longer be used.
 *
 * @since 2.5.0
 * @param array{id: int, code: string, status: string, date: string, limit: int, count: int, expires: int, last_used: string} $row Coupon.
 * @return string Label.
 */
function es_optimizer_coupons_why_label( array $row ): string {
	$used_up = $row['limit'] > 0 && $row['count'] >= $row['limit'];
	$expired = $row['expires'] > 0 && $row['expires'] < time();

	return match ( true ) {
		$used_up && $expired => __( 'Limit reached, expired', 'enginescript-site-optimizer' ),
		$expired => __( 'Expired', 'enginescript-site-optimizer' ),
		default => __( 'Limit reached', 'enginescript-site-optimizer' ),
	};
}

/**
 * Describe a coupon's last use: the date of the newest order that used it.
 *
 * @since 2.5.0
 * @param array{id: int, code: string, status: string, date: string, limit: int, count: int, expires: int, last_used: string} $row Coupon.
 * @return string Date, "Never" for an unused coupon, or "Unknown" when no order is left to date a use.
 */
function es_optimizer_coupons_last_used_label( array $row ): string {
	$time = '' === $row['last_used'] ? false : strtotime( $row['last_used'] . ' UTC' );

	return match ( true ) {
		false !== $time => es_optimizer_autoload_format_time( $time ),
		0 === $row['count'] => __( 'Never', 'enginescript-site-optimizer' ),
		default => __( 'Unknown', 'enginescript-site-optimizer' ),
	};
}

/**
 * Describe who used a coupon, from its "_used_by" entries: user IDs or email addresses.
 *
 * @since 2.5.0
 * @param mixed $entries Values of the coupon's "_used_by" meta.
 * @return string Up to three users or addresses, and how many more, or a dash.
 */
function es_optimizer_coupons_used_by_label( mixed $entries ): string {
	$users = is_array( $entries ) ? array_unique( array_map( es_optimizer_autoload_to_string( ... ), $entries ) ) : [];
	$users = array_filter( $users, static fn ( string $entry ): bool => '' !== $entry );

	if ( [] === $users ) {
		return '–';
	}

	$names = [];

	// Only the users shown are looked up: a popular coupon can have thousands.
	foreach ( array_slice( $users, 0, 3 ) as $entry ) {
		$user    = ctype_digit( $entry ) ? get_userdata( (int) $entry ) : false;
		$names[] = $user instanceof WP_User ? $user->user_login : $entry;
	}

	$shown = implode( ', ', $names );
	$more  = count( $users ) - 3;

	/* translators: 1: Up to three users or email addresses, 2: Number of others. */
	return $more > 0 ? sprintf( _n( '%1$s and %2$s other', '%1$s and %2$s others', $more, 'enginescript-site-optimizer' ), $shown, number_format_i18n( $more ) ) : $shown;
}

/**
 * Print the buttons that remove the selected coupons, which stand above and below the list.
 *
 * @since 2.7.1
 */
function es_optimizer_coupons_render_buttons(): void {
	?>
	<p>
		<button type="submit" class="button" name="es_optimizer_coupons_action" value="trash"><?php esc_html_e( 'Move the selected coupons to the Trash', 'enginescript-site-optimizer' ); ?></button>
		<button type="submit" class="button" name="es_optimizer_coupons_action" value="delete"><?php esc_html_e( 'Delete the selected coupons permanently', 'enginescript-site-optimizer' ); ?></button>
	</p>
	<?php
}

/**
 * Print the end of the list's form: the buttons and the page links.
 *
 * @since 2.5.0
 * @since 2.8.0 The $shown parameter.
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view  View parameters.
 * @param int                                                                                                                                                                           $paged Current page.
 * @param int                                                                                                                                                                           $pages Number of pages.
 * @param int                                                                                                                                                                           $total Number of matching coupons.
 * @param int                                                                                                                                                                           $shown Number of coupons on this page; an empty list has no buttons below it.
 */
function es_optimizer_coupons_close_form( array $view, int $paged, int $pages, int $total, int $shown ): void {
	?>
			</tbody>
		</table>
		<?php
		if ( $shown > 0 ) {
			es_optimizer_coupons_render_buttons();
		}
		?>
		<p>
			<?php
			/* translators: 1: Current page number, 2: Number of pages, 3: Number of matching coupons. */
			echo esc_html( sprintf( __( 'Page %1$s of %2$s (%3$s coupons).', 'enginescript-site-optimizer' ), number_format_i18n( $paged ), number_format_i18n( $pages ), number_format_i18n( $total ) ) );
			es_optimizer_coupons_render_page_links( $view, $paged, $pages );
			?>
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_status=trash&post_type=shop_coupon' ) ); ?>"><?php esc_html_e( 'Open the coupon Trash', 'enginescript-site-optimizer' ); ?></a>
		</p>
	</form>
	<?php
}

/**
 * Print the previous and next page links.
 *
 * @since 2.5.0
 * @param array{filter: array{one_time: bool, search: string, prefix: string, author: int, expired: int, last_used: int, never_used: bool}, paged: int, per_page: int, confirm: string} $view  View parameters.
 * @param int                                                                                                                                                                           $paged Current page.
 * @param int                                                                                                                                                                           $pages Number of pages.
 */
function es_optimizer_coupons_render_page_links( array $view, int $paged, int $pages ): void {
	$base = es_optimizer_coupons_filter_args( es_optimizer_coupons_view_filter( $view ) ) + [ 'per_page' => $view['per_page'] ];

	if ( $paged > 1 ) {
		printf( ' <a href="%s">%s</a>', esc_url( es_optimizer_coupons_page_url( $base + [ 'paged' => $paged - 1 ] ) ), esc_html__( 'Previous page', 'enginescript-site-optimizer' ) );
	}

	if ( $paged < $pages ) {
		printf( ' <a href="%s">%s</a>', esc_url( es_optimizer_coupons_page_url( $base + [ 'paged' => $paged + 1 ] ) ), esc_html__( 'Next page', 'enginescript-site-optimizer' ) );
	}

	echo ' ';
}
