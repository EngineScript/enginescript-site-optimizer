<?php
/**
 * The Post Meta page of Settings > Site Optimizer: the meta keys of a post type,
 * who writes them, a save recording, and the block list.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the address of the Post Meta page, with the given query arguments.
 *
 * @since 2.5.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_meta_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'postmeta',
			],
			$args
		),
		admin_url( 'options-general.php' )
	);
}

/**
 * Handle a submitted Post Meta action, then redirect back with its result.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect must end the request.
 */
function es_optimizer_meta_handle_request(): void {
	$redirect = es_optimizer_meta_process_request();

	if ( null !== $redirect ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Check and apply a submitted Post Meta action.
 *
 * @since 2.5.0
 * @return string|null Address to redirect to with the result, or null when nothing was submitted or the page has to ask first.
 */
function es_optimizer_meta_process_request(): ?string {
	if ( ! es_optimizer_meta_is_submission() ) {
		return null;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to change post meta settings.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_meta' );

	$submission = es_optimizer_meta_read_submission();
	$post_type  = $submission['post_type'];

	return match ( $submission['action'] ) {
		'scan' => es_optimizer_meta_notice_url( $post_type, es_optimizer_meta_rescan( $post_type ) ? 'scanned' : 'scan_failed' ),
		'block' => es_optimizer_meta_block_and_check( $submission ),
		'unblock' => es_optimizer_meta_result_url( 'unblock', $post_type, es_optimizer_meta_unblock( $post_type, $submission['keys'] ) ),
		'delete' => es_optimizer_meta_before_delete( $submission ),
		'delete_export' => es_optimizer_meta_before_delete( $submission ) ?? es_optimizer_meta_export( $submission ),
		'delete_confirmed' => es_optimizer_meta_before_delete( $submission ) ?? es_optimizer_meta_delete_and_check( $submission ),
		'record_start' => es_optimizer_meta_notice_url( $post_type, es_optimizer_meta_start_recording() ? 'recording_started' : 'recording_failed' ),
		'record_stop' => es_optimizer_meta_notice_url( $post_type, es_optimizer_meta_stop_recording() ? 'recording_stopped' : 'recording_failed' ),
		'record_clear' => es_optimizer_meta_notice_url( $post_type, es_optimizer_meta_clear_writes() ? 'results_cleared' : 'recording_failed' ),
		default => es_optimizer_autoload_unknown_action(),
	};
}

/**
 * Check whether the request submits a Post Meta form.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only the request method and whether the form's action field is present.
 * @return bool Whether a Post Meta form was posted.
 */
function es_optimizer_meta_is_submission(): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detects the form; the caller checks the nonce before reading it.
	return isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_meta_action'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
}

/**
 * Read the submitted action. Called only after the capability and nonce checks.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the submitted form.
 * @return array{action: string, post_type: string, keys: mixed, confirm: bool, saved: bool} The action key, the post type, the keys as submitted, whether keys that active code writes may be blocked, and whether the administrator has saved the values to delete.
 */
function es_optimizer_meta_read_submission(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller has checked the nonce.
	$action    = isset( $_POST['es_optimizer_meta_action'] ) && is_string( $_POST['es_optimizer_meta_action'] ) ? sanitize_key( wp_unslash( $_POST['es_optimizer_meta_action'] ) ) : '';
	$post_type = isset( $_POST['es_post_type'] ) && is_string( $_POST['es_post_type'] ) ? sanitize_key( wp_unslash( $_POST['es_post_type'] ) ) : '';
	// Meta keys are compared exactly with stored keys; sanitizing would change some keys.
	$keys    = isset( $_POST['meta_keys'] ) ? wp_unslash( $_POST['meta_keys'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- See above; each key is validated as a string of at most 255 bytes.
	$confirm = isset( $_POST['confirm_active'] ) && '1' === $_POST['confirm_active'];
	$saved   = isset( $_POST['confirm_saved'] ) && '1' === $_POST['confirm_saved'];
	// phpcs:enable

	return [
		'action'    => $action,
		'post_type' => $post_type,
		'keys'      => $keys,
		'confirm'   => $confirm,
		'saved'     => $saved,
	];
}

/**
 * Block keys, check that the site still loads, and undo the block if it does not.
 *
 * Keys that active code is known to write are held back unless the administrator
 * confirmed them. Each ACF field is blocked with its "_" companion.
 *
 * @since 2.5.0
 * @param array{action: string, post_type: string, keys: mixed, confirm: bool, saved: bool} $submission Submitted form.
 * @return string Address that shows the result.
 */
function es_optimizer_meta_block_and_check( array $submission ): string {
	$post_type = $submission['post_type'];

	if ( ! post_type_exists( $post_type ) ) {
		return es_optimizer_meta_notice_url( $post_type, 'unknown_type' );
	}

	$held    = [
		'changed' => [],
		'skipped' => [],
	];
	$context = es_optimizer_meta_context( $post_type );
	$keys    = es_optimizer_meta_with_partners( es_optimizer_meta_normalize_keys( $submission['keys'], $held ), $context['acf'] );

	if ( ! $submission['confirm'] ) {
		$keys = es_optimizer_meta_hold_active( $keys, $context, $held );
	}

	$result            = es_optimizer_meta_block( $post_type, $keys );
	$result['skipped'] = array_merge( $held['skipped'], $result['skipped'] );
	$check             = [] === $result['changed'] ? 'none' : es_optimizer_meta_check_site( $post_type );
	$undone            = 'failed' === $check ? count( es_optimizer_meta_unblock( $post_type, $result['changed'] )['changed'] ) : 0;

	return es_optimizer_meta_result_url(
		'block',
		$post_type,
		$result,
		[
			'es_check'  => $check,
			'es_undone' => $undone,
		]
	);
}

/**
 * Take out the keys that active plugins, themes, or ACF field groups are known to write.
 *
 * @since 2.5.0
 * @param array<int, string>                                                                                                                                                                                                                                                                                                                                                           $keys    Keys to block.
 * @param array{sources: array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>, acf: array<string, array{field: string, label: string, group: string, group_id: int, status: string}>, writers: array<string, string>, code: array<array-key, array{found: array<int, string>, searched: bool}>, rest: array<int, string>} $context Evidence for the post type.
 * @param array{changed: array<int, string>, skipped: array<string, int>}                                                                                                                                                                                                                                                                                                              $result  Result, updated with the number held back.
 * @return array<int, string> Keys that no active code is known to write, and locked and REST keys, which the block refuses itself.
 */
function es_optimizer_meta_hold_active( array $keys, array $context, array &$result ): array {
	$kept = [];

	foreach ( $keys as $key ) {
		$refused = es_optimizer_meta_is_locked( $key ) || in_array( $key, $context['rest'], true );

		if ( ! $refused && es_optimizer_meta_describe_key( $key, $context )['active'] ) {
			es_optimizer_autoload_count_skipped( $result, 'active_writer', 1 );
			continue;
		}

		$kept[] = $key;
	}

	return $kept;
}

/**
 * Gather the evidence about who writes the keys of a post type.
 *
 * @since 2.5.0
 * @param string $post_type Post type.
 * @return array{sources: array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>, acf: array<string, array{field: string, label: string, group: string, group_id: int, status: string}>, writers: array<string, string>, code: array<array-key, array{found: array<int, string>, searched: bool}>, rest: array<int, string>} Installed plugins and themes, ACF fields from the kept scan, recorded writers, kept code search results, and the keys registered for the REST API.
 */
function es_optimizer_meta_context( string $post_type ): array {
	$sources = es_optimizer_autoload_get_sources();
	$scan    = es_optimizer_meta_get_scan( $post_type );

	return [
		'sources' => $sources,
		'acf'     => null === $scan ? [] : $scan['acf'],
		'writers' => es_optimizer_meta_writers( es_optimizer_meta_get_writes(), $post_type ),
		'code'    => es_optimizer_autoload_get_code_results( $sources ),
		'rest'    => es_optimizer_meta_rest_keys( $post_type ),
	];
}

/**
 * Check that the site still loads after a block: the home page, the newest post of the type, the dashboard, and the "Add New" screen.
 *
 * @since 2.5.0
 * @param string $post_type Post type.
 * @return string 'ok', 'failed', or 'unchecked', as es_optimizer_autoload_check_pages() returns.
 */
function es_optimizer_meta_check_site( string $post_type ): string {
	$front  = [ home_url( '/' ) ];
	$admin  = [ admin_url() ];
	$newest = is_post_type_viewable( $post_type ) ? es_optimizer_meta_newest_post( $post_type ) : 0;
	$link   = $newest > 0 ? get_permalink( $newest ) : false;

	// Another plugin can let an author point a post's address at another site.
	if ( is_string( $link ) && es_optimizer_autoload_is_own_url( $link ) ) {
		$front[] = $link;
	}

	if ( 'attachment' !== $post_type ) {
		// Opening "Add New" creates an empty draft, as it does for any visitor of that screen; WordPress deletes such drafts after a week.
		$admin[] = admin_url( 'post-new.php?post_type=' . $post_type );
	}

	return es_optimizer_autoload_check_pages( $front, $admin );
}

/**
 * Get the newest published post of a type.
 *
 * @since 2.5.0
 * @param string $post_type Post type.
 * @return int Post ID, or 0 when there is none.
 */
function es_optimizer_meta_newest_post( string $post_type ): int {
	return es_optimizer_meta_first_id(
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts -- suppress_filters is false, which the sniff says makes the call safe.
		get_posts(
			[
				'post_type'        => $post_type,
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'fields'           => 'ids',
				'suppress_filters' => false,
			]
		)
	);
}

/**
 * Read the first ID of a list of post IDs.
 *
 * @since 2.5.0
 * @param mixed $ids List from get_posts().
 * @return int First ID, or 0.
 */
function es_optimizer_meta_first_id( mixed $ids ): int {
	return is_array( $ids ) && isset( $ids[0] ) ? es_optimizer_autoload_to_int( $ids[0] ) : 0;
}

/**
 * Build the address that shows a notice.
 *
 * @since 2.5.0
 * @param string $post_type Post type.
 * @param string $notice    Notice code.
 * @return string Admin URL.
 */
function es_optimizer_meta_notice_url( string $post_type, string $notice ): string {
	return es_optimizer_meta_page_url(
		[
			'es_post_type' => $post_type,
			'es_notice'    => $notice,
		]
	);
}

/**
 * Build the address that shows the result of a block, an unblock, or a deletion.
 *
 * @since 2.5.0
 * @param string                                                                        $action    'block', 'unblock', or 'delete'.
 * @param string                                                                        $post_type Post type.
 * @param array{changed: array<int, string>, skipped: array<string, int>, values?: int} $result    Its result.
 * @param array<string, int|string>                                                     $extra     More query arguments, such as the site check.
 * @return string Admin URL with the counts.
 */
function es_optimizer_meta_result_url( string $action, string $post_type, array $result, array $extra = [] ): string {
	$args = [
		'es_post_type' => $post_type,
		'view'         => match ( $action ) {
			'unblock' => 'blocked',
			'delete' => 'leftover',
			default => 'all',
		},
		'es_action'    => $action,
		'es_changed'   => count( $result['changed'] ),
	] + $extra;

	foreach ( $result['skipped'] as $reason => $count ) {
		$args[ 'es_skipped_' . $reason ] = $count;
	}

	return es_optimizer_meta_page_url( $args );
}

/**
 * Get the message for a reason a key was skipped.
 *
 * @since 2.5.0
 * @param string $reason Reason code.
 * @param int    $count  Number of keys.
 * @return string Message, or an empty string for an unknown reason.
 */
function es_optimizer_meta_get_skip_message( string $reason, int $count ): string {
	$message = match ( $reason ) {
		/* translators: %d: Number of keys. */
		'locked' => _n( '%d locked key was left as it is: WordPress or WooCommerce needs it.', '%d locked keys were left as they are: WordPress or WooCommerce needs them.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'rest' => _n( '%d key was left as it is: active code registers it for the REST API, which refuses to save a post when such a key cannot be written.', '%d keys were left as they are: active code registers them for the REST API, which refuses to save a post when such a key cannot be written.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'already_blocked' => _n( '%d key was already blocked.', '%d keys were already blocked.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'not_blocked' => _n( '%d key was not blocked.', '%d keys were not blocked.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'over_limit' => _n( '%d key was not blocked: at most 500 keys can be blocked for one post type.', '%d keys were not blocked: at most 500 keys can be blocked for one post type.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'active_writer' => _n( '%d key was not blocked because an active plugin, theme, or ACF field group writes it. To block it anyway, select it again and tick the box under the list.', '%d keys were not blocked because active plugins, themes, or ACF field groups write them. To block them anyway, select them again and tick the box under the list.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'failed' => _n( '%d key could not be changed, because the list of blocked keys could not be saved.', '%d keys could not be changed, because the list of blocked keys could not be saved.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'not_leftover' => _n( '%d key was not deleted: it has not been searched for in the last day, or something installed uses it.', '%d keys were not deleted: they have not been searched for in the last day, or something installed uses them.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'not_saved' => _n( '%d key was not deleted: its values were not downloaded first.', '%d keys were not deleted: their values were not downloaded first.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'changed_since' => _n( '%d key was not deleted: its values have changed since you downloaded them. Download them again.', '%d keys were not deleted: their values have changed since you downloaded them. Download them again.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'out_of_time' => _n( '%d key could not be checked in the time for one request. Select fewer keys at once.', '%d keys could not be checked in the time for one request. Select fewer keys at once.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'held_back' => _n( '%d other key was not deleted either: the file you downloaded has to hold exactly what is deleted. Select it again to download and delete it.', '%d other keys were not deleted either: the file you downloaded has to hold exactly what is deleted. Select them again to download and delete them.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'delete_failed' => _n( '%d key could not be deleted, or not completely, because the database refused it. The file you downloaded has all its values, and importing it puts back only the missing ones.', '%d keys could not be deleted, or not completely, because the database refused it. The file you downloaded has all their values, and importing it puts back only the missing ones.', $count, 'enginescript-site-optimizer' ),
		/* translators: %d: Number of entries. */
		'invalid' => _n( '%d entry was not a valid meta key or was over the limit of 100 keys per change.', '%d entries were not valid meta keys or were over the limit of 100 keys per change.', $count, 'enginescript-site-optimizer' ),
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
function es_optimizer_meta_get_notice_message( string $notice ): string {
	return match ( $notice ) {
		'scanned' => __( 'The meta keys were scanned.', 'enginescript-site-optimizer' ),
		'scan_failed' => __( 'The meta keys could not be scanned. Try again.', 'enginescript-site-optimizer' ),
		'unknown_type' => __( 'That post type does not exist, so nothing was changed.', 'enginescript-site-optimizer' ),
		'recording_started' => __( 'Recording started. In another browser tab, add a new post of this type and save or publish it, then reload this page.', 'enginescript-site-optimizer' ),
		'recording_stopped' => __( 'Recording stopped. The results are kept until you clear them or start a new recording.', 'enginescript-site-optimizer' ),
		'results_cleared' => __( 'The recorded results were cleared.', 'enginescript-site-optimizer' ),
		default => __( 'The recording could not be changed. Reload the page to see the current state.', 'enginescript-site-optimizer' ),
	};
}

/**
 * Read the result of the last action from the redirect's query arguments.
 *
 * @since 2.5.0
 * @return array{action: string, changed: int, skipped: array<string, int>, check: string, undone: int, values: int, notice: string}|null The result, or null when the page was not reached by a redirect.
 */
function es_optimizer_meta_read_result(): ?array {
	if ( null === es_optimizer_autoload_query_int( 'es_changed' ) && '' === es_optimizer_autoload_query_key( 'es_notice' ) ) {
		return null;
	}

	$skipped = [];

	foreach ( [ 'locked', 'rest', 'already_blocked', 'not_blocked', 'over_limit', 'active_writer', 'failed', 'not_leftover', 'not_saved', 'changed_since', 'out_of_time', 'delete_failed', 'held_back', 'invalid' ] as $reason ) {
		$skipped[ $reason ] = es_optimizer_autoload_query_int( 'es_skipped_' . $reason ) ?? 0;
	}

	$action = es_optimizer_autoload_query_key( 'es_action' );

	return [
		'action'  => in_array( $action, [ 'unblock', 'delete' ], true ) ? $action : 'block',
		'changed' => es_optimizer_autoload_query_int( 'es_changed' ) ?? 0,
		'skipped' => array_filter( $skipped ),
		'check'   => es_optimizer_autoload_query_key( 'es_check' ),
		'undone'  => es_optimizer_autoload_query_int( 'es_undone' ) ?? 0,
		'values'  => es_optimizer_autoload_query_int( 'es_values' ) ?? 0,
		'notice'  => es_optimizer_autoload_query_key( 'es_notice' ),
	];
}

/**
 * Turn the result of an action into the lines of a notice.
 *
 * @since 2.5.0
 * @param array{action: string, changed: int, skipped: array<string, int>, check: string, undone: int, values: int, notice: string} $result Result of the action.
 * @return array{lines: array<int, string>, type: string} Lines, never empty, and the notice type: success, warning, or error.
 */
function es_optimizer_meta_get_result_lines( array $result ): array {
	if ( '' !== $result['notice'] ) {
		return [
			'lines' => [ es_optimizer_meta_get_notice_message( $result['notice'] ) ],
			'type'  => in_array( $result['notice'], [ 'scanned', 'recording_started', 'recording_stopped', 'results_cleared' ], true ) ? 'success' : 'error',
		];
	}

	// Both messages are full sentences or empty, so array_filter() drops only the empty ones.
	$lines = array_filter(
		[
			es_optimizer_meta_get_changed_message( $result ),
			'delete' === $result['action'] ? es_optimizer_meta_get_deleted_check_message( $result['check'] ) : es_optimizer_meta_get_check_message( $result['check'], $result['undone'] ),
		]
	);

	foreach ( $result['skipped'] as $reason => $count ) {
		$lines[] = es_optimizer_meta_get_skip_message( $reason, $count );
	}

	return [
		'lines' => [] === $lines ? [ __( 'Nothing was selected, so nothing was changed.', 'enginescript-site-optimizer' ) ] : array_values( $lines ),
		'type'  => match ( true ) {
			'failed' === $result['check'] => 'error',
			0 === $result['changed'] || count( $lines ) > 1 => 'warning',
			default => 'success',
		},
	];
}

/**
 * Say how many keys an action blocked, unblocked, or deleted.
 *
 * @since 2.5.0
 * @param array{action: string, changed: int, skipped: array<string, int>, check: string, undone: int, values: int, notice: string} $result Result of the action.
 * @return string Message, or an empty string when nothing changed or the check failed and the change was undone.
 */
function es_optimizer_meta_get_changed_message( array $result ): string {
	$changed = $result['changed'];

	if ( 'delete' === $result['action'] && $changed > 0 ) {
		return sprintf(
			/* translators: 1: Number of keys, 2: Number of values, such as "1,234". */
			_n( '%1$d meta key was deleted from the posts of this type. Values deleted: %2$s.', '%1$d meta keys were deleted from the posts of this type. Values deleted: %2$s.', $changed, 'enginescript-site-optimizer' ),
			$changed,
			number_format_i18n( $result['values'] )
		);
	}

	if ( $changed < 1 || 'failed' === $result['check'] ) {
		return '';
	}

	return sprintf(
		'unblock' === $result['action']
			/* translators: %d: Number of keys. */
			? _n( '%d key can be added to new posts again.', '%d keys can be added to new posts again.', $changed, 'enginescript-site-optimizer' )
			/* translators: %d: Number of keys. */
			: _n( '%d key is blocked: it is no longer added to posts that do not have it. Existing values are unchanged.', '%d keys are blocked: they are no longer added to posts that do not have them. Existing values are unchanged.', $changed, 'enginescript-site-optimizer' ),
		$changed
	);
}

/**
 * Describe the check that runs after keys are blocked.
 *
 * @since 2.5.0
 * @param string $check  'ok', 'failed', 'unchecked', 'none', or empty.
 * @param int    $undone Number of keys unblocked again after a failed check.
 * @return string Message, or an empty string when there is nothing to say.
 */
function es_optimizer_meta_get_check_message( string $check, int $undone ): string {
	return match ( $check ) {
		'ok' => __( 'The home page, the newest post of this type, the dashboard, and the "Add New" screen still load.', 'enginescript-site-optimizer' ),
		/* translators: %d: Number of keys. */
		'failed' => sprintf( _n( 'After the change, a page answered with a server error, so the change was undone: %d key can be added again.', 'After the change, a page answered with a server error, so the change was undone: %d keys can be added again.', $undone, 'enginescript-site-optimizer' ), $undone ),
		'unchecked' => __( 'The site could not be checked after the change, because it did not answer a request from itself, its certificate could not be verified, or a page only redirected, to another site or in a loop. Add a new post of this type and save it to check it yourself.', 'enginescript-site-optimizer' ),
		default => '',
	};
}

/**
 * Describe the check that runs after values are deleted. The plugin does not undo a deletion itself.
 *
 * @since 2.8.0
 * @param string $check 'ok', 'failed', 'unchecked', 'none', or empty.
 * @return string Message, or an empty string when there is nothing to say.
 */
function es_optimizer_meta_get_deleted_check_message( string $check ): string {
	return 'failed' === $check
		? __( 'After the deletion, a page answered with a server error. If it loaded before, import the file you downloaded to put the values back.', 'enginescript-site-optimizer' )
		: es_optimizer_meta_get_check_message( $check, 0 );
}

/**
 * Print the result of the last action, read from the redirect's query arguments.
 *
 * @since 2.5.0
 */
function es_optimizer_meta_render_result(): void {
	$result = es_optimizer_meta_read_result();

	if ( null === $result ) {
		return;
	}

	$notice = es_optimizer_meta_get_result_lines( $result );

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
function es_optimizer_meta_get_help(): array {
	return [
		'summary'     => __( 'See which meta keys the posts of a type carry and what writes them, keep unneeded ones off new posts, and delete what removed plugins left behind.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Lists the meta keys that the posts of a type carry: how many posts have each key, how many of those values are empty, and their total size. For each key it shows who probably writes it: WordPress, WooCommerce, an ACF field group (active or not), a plugin or theme, or nothing installed at all. To see exactly what is written when a post is created, record your next saves, add a new post, and save it: the list then shows each key that save wrote and the code that wrote it. A key that a removed theme or plugin left behind can then be blocked, so that it is no longer added to new posts. The "Left behind" list shows the keys that the code search found in nothing installed; there you can delete their values from the posts of the type, after you have downloaded them.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'Blocking a key only stops it from being added to a post that does not have it yet. Posts that already have the key keep their value, and it can still be updated there. For a key that belongs to an ACF field group, the better fix is to deactivate that field group in ACF, using the link in the list; blocking also blocks the field\'s hidden "_" companion key. Code that expects a blocked key to be saved will not find it on new posts, so keys that active plugins, themes, or ACF field groups write must be confirmed before they are blocked. After each block, the plugin loads the home page, the newest post of the type, the dashboard, and the "Add New" screen, and undoes the block at once if any answers with a server error. Keys that WordPress and WooCommerce need are locked. WP-CLI can lift every block, even with all plugins skipped: see the plugin\'s FAQ. Deleting the plugin deletes the block list. Deleted values come back only from the SQL file that you download first.', 'enginescript-site-optimizer' ),
		'performance' => __( 'Each blocked key is one meta row fewer for every new post, so the postmeta table grows more slowly and posts load a little less data. While any key is blocked, each meta key added to a post costs one quick in-memory check. Scanning reads all the meta of the post type once, when you ask for it, and can take a few seconds on a large site; the result is kept for a day. Recording adds a little work to each meta write you make while it runs, and nothing to anyone else\'s requests. Deleting leftover values makes the postmeta table smaller, and a post with fewer meta rows loads a little faster. Before a deletion, the plugin looks for the selected names in the options, posts, and post meta, which can take up to 10 seconds on a large site.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Render the Post Meta page of the settings screen.
 *
 * The settings page checks the capability before it prints any tab.
 *
 * @since 2.5.0
 */
function es_optimizer_meta_render_tab(): void {
	$types = es_optimizer_meta_post_types();
	$view  = es_optimizer_meta_read_view( $types );

	es_optimizer_meta_render_result();
	es_optimizer_render_tab_help( __( 'Post Meta', 'enginescript-site-optimizer' ), es_optimizer_meta_get_help() );

	if ( [] === $types ) {
		echo '<p>' . esc_html__( 'No post type has an admin screen.', 'enginescript-site-optimizer' ) . '</p>';

		return;
	}

	$selection = es_optimizer_meta_read_selection();

	if ( [] !== $selection['keys'] ) {
		es_optimizer_meta_render_delete_confirmation( $selection, $types[ $selection['post_type'] ] ?? $selection['post_type'] );

		return;
	}

	$label   = $types[ $view['post_type'] ];
	$scan    = es_optimizer_meta_get_scan( $view['post_type'] );
	$writes  = es_optimizer_meta_get_writes();
	$blocked = es_optimizer_meta_get_blocked()[ $view['post_type'] ] ?? [];

	es_optimizer_meta_render_type_form( $types, $view['post_type'] );
	es_optimizer_meta_render_scan_panel( $view['post_type'], $label, $scan );
	es_optimizer_meta_render_recording_panel( $view['post_type'], $writes );

	$rows = es_optimizer_meta_get_rows( $scan, es_optimizer_meta_recorded_keys( $writes, $view['post_type'] ), $blocked );

	es_optimizer_render_list_title( __( 'Meta Keys', 'enginescript-site-optimizer' ) );
	es_optimizer_meta_render_list( $view, $rows, $scan['posts'] ?? 0 );
}

/**
 * Read the post type, list, page, and search the tab shows.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the view parameters; each is reduced to a known value, a page number, or plain text.
 * @param array<string, string> $types Post types from es_optimizer_meta_post_types().
 * @return array{post_type: string, view: string, paged: int, search: string, find: bool} View parameters.
 */
function es_optimizer_meta_read_view( array $types ): array {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view parameters.
	$view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';

	return [
		// Not "post_type": on an admin screen WordPress reads that argument and would look for this page under that post type.
		'post_type' => es_optimizer_meta_choose_post_type( es_optimizer_autoload_query_key( 'es_post_type' ), $types ),
		'view'      => in_array( $view, [ 'recorded', 'blocked', 'leftover' ], true ) ? $view : 'all',
		'paged'     => isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		'search'    => isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '',
		'find'      => es_optimizer_autoload_read_find( 'es_optimizer_meta_find' ),
	];
	// phpcs:enable
}

/**
 * Print the post type selector.
 *
 * @since 2.5.0
 * @param array<string, string> $types   Post types and their labels.
 * @param string                $current Post type shown.
 */
function es_optimizer_meta_render_type_form( array $types, string $current ): void {
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">
		<input type="hidden" name="page" value="es-optimizer-settings" />
		<input type="hidden" name="tab" value="postmeta" />
		<p>
			<label for="es-optimizer-post-type"><?php esc_html_e( 'Post type', 'enginescript-site-optimizer' ); ?></label>
			<select id="es-optimizer-post-type" name="es_post_type">
				<?php foreach ( $types as $name => $label ) : ?>
					<option value="<?php echo esc_attr( $name ); ?>"<?php selected( $name, $current ); ?>><?php echo esc_html( $label . ' (' . $name . ')' ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Show this post type', 'enginescript-site-optimizer' ), 'secondary', '', false ); ?>
		</p>
	</form>
	<?php
}

/**
 * Print when the post type was last scanned, and the scan button.
 *
 * @since 2.5.0
 * @param string                                                                                                                                                                                                                             $post_type Post type.
 * @param string                                                                                                                                                                                                                             $label     Its plural label.
 * @param array{posts: int, keys: array<int, array{key: string, posts: int, empty: int, bytes: int}>, acf: array<string, array{field: string, label: string, group: string, group_id: int, status: string}>, time: int, seconds: float}|null $scan Kept scan, if any.
 */
function es_optimizer_meta_render_scan_panel( string $post_type, string $label, ?array $scan ): void {
	echo '<div class="es-optimizer-scan">';

	if ( null === $scan ) {
		/* translators: %s: Post type label, such as "Products". */
		echo '<p>' . esc_html( sprintf( __( '%s have not been scanned yet. Scanning reads all their meta once, which can take a few seconds on a large site.', 'enginescript-site-optimizer' ), $label ) ) . '</p>';
		/* translators: %s: Post type label, such as "Products". */
		es_optimizer_meta_render_action_button( 'scan', sprintf( __( 'Scan %s', 'enginescript-site-optimizer' ), $label ), $post_type );
		echo '</div>';

		return;
	}

	printf(
		'<p>%s</p>',
		esc_html(
			sprintf(
				/* translators: 1: Date and time, 2: Number of posts, 3: Number of keys, 4: Seconds. */
				__( 'Scanned %1$s: %2$s posts with %3$s different meta keys, in %4$s seconds.', 'enginescript-site-optimizer' ),
				es_optimizer_autoload_format_time( $scan['time'] ),
				number_format_i18n( $scan['posts'] ),
				number_format_i18n( count( $scan['keys'] ) ),
				number_format_i18n( $scan['seconds'], 2 )
			)
		)
	);
	es_optimizer_meta_render_action_button( 'scan', __( 'Scan again', 'enginescript-site-optimizer' ), $post_type );
	echo '</div>';
}

/**
 * Print the save recording controls and state.
 *
 * @since 2.5.0
 * @param string                                                                                                       $post_type Post type shown.
 * @param array<string, array{post_id: int, post_type: string, key: string, writer: string, added: bool, empty: bool}> $writes    Recorded writes.
 */
function es_optimizer_meta_render_recording_panel( string $post_type, array $writes ): void {
	$recording = es_optimizer_meta_read_recording();
	$posts     = count( array_unique( array_column( $writes, 'post_id' ) ) );

	echo '<div class="es-optimizer-recording">';

	if ( $recording['until'] > 0 ) {
		$text = get_current_user_id() === $recording['user']
			/* translators: 1: Time the recording ends, 2: Number of posts written so far. */
			? _n( 'Recording the saves you make until %1$s: %2$s post written so far. In another browser tab, add a new post and save or publish it, then reload this page.', 'Recording the saves you make until %1$s: %2$s posts written so far. In another browser tab, add a new post and save or publish it, then reload this page.', $posts, 'enginescript-site-optimizer' )
			/* translators: 1: Time the recording ends, 2: Number of posts written so far. */
			: _n( 'Another administrator is recording their saves until %1$s: %2$s post written so far.', 'Another administrator is recording their saves until %1$s: %2$s posts written so far.', $posts, 'enginescript-site-optimizer' );

		echo '<p>' . esc_html( sprintf( $text, es_optimizer_autoload_format_time( $recording['until'] ), number_format_i18n( $posts ) ) ) . '</p>';
		es_optimizer_meta_render_action_button( 'record_stop', __( 'Stop recording', 'enginescript-site-optimizer' ), $post_type );
		echo '</div>';

		return;
	}

	echo '<p>' . esc_html__( 'Record which meta keys are written, and by which code, when you create or save a post: while recording, only your own saves are noted, for 15 minutes.', 'enginescript-site-optimizer' ) . '</p>';
	es_optimizer_meta_render_action_button( 'record_start', __( 'Record my saves for 15 minutes', 'enginescript-site-optimizer' ), $post_type );

	if ( [] !== $writes ) {
		/* translators: %s: Number of posts. */
		echo '<p>' . esc_html( sprintf( _n( 'The last recording saw writes to %s post.', 'The last recording saw writes to %s posts.', $posts, 'enginescript-site-optimizer' ), number_format_i18n( $posts ) ) ) . '</p>';
		es_optimizer_meta_render_action_button( 'record_clear', __( 'Clear the recorded results', 'enginescript-site-optimizer' ), $post_type );
	}

	echo '</div>';
}

/**
 * Print a one-button form that posts an action with the tab's nonce.
 *
 * @since 2.5.0
 * @param string $action    Action key.
 * @param string $label     Button text.
 * @param string $post_type Post type shown.
 */
function es_optimizer_meta_render_action_button( string $action, string $label, string $post_type ): void {
	echo '<form method="post" action="' . esc_url( es_optimizer_meta_page_url( [ 'es_post_type' => $post_type ] ) ) . '" style="display:inline-block;margin:0 8px 8px 0">'; /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */
	wp_nonce_field( 'es_optimizer_meta' );
	echo '<input type="hidden" name="es_optimizer_meta_action" value="' . esc_attr( $action ) . '" />';
	echo '<input type="hidden" name="es_post_type" value="' . esc_attr( $post_type ) . '" />';
	submit_button( $label, 'secondary', '', false );
	echo '</form>';
}

/**
 * Summarize the recorded writes of one post type by key.
 *
 * @since 2.5.0
 * @param array<string, array{post_id: int, post_type: string, key: string, writer: string, added: bool, empty: bool}> $writes    Recorded writes.
 * @param string                                                                                                       $post_type Post type.
 * @return array<string, array{writer: string, added: bool, empty: bool, posts: int}> Per key: first plugin or theme writer (else 'core'), whether any write added it, whether every value was empty, and the posts written.
 */
function es_optimizer_meta_recorded_keys( array $writes, string $post_type ): array {
	$keys = [];

	foreach ( $writes as $write ) {
		if ( $write['post_type'] !== $post_type ) {
			continue;
		}

		$entry = $keys[ $write['key'] ] ?? [
			'writer' => 'core',
			'added'  => false,
			'empty'  => true,
			'posts'  => 0,
		];

		$keys[ $write['key'] ] = [
			'writer' => 'core' === $entry['writer'] ? $write['writer'] : $entry['writer'],
			'added'  => $entry['added'] || $write['added'],
			'empty'  => $entry['empty'] && $write['empty'],
			'posts'  => $entry['posts'] + 1,
		];
	}

	return $keys;
}

/**
 * Join the scan, the recorded writes, and the block list into the rows of the list.
 *
 * @since 2.5.0
 * @param array{posts: int, keys: array<int, array{key: string, posts: int, empty: int, bytes: int}>, acf: array<string, array{field: string, label: string, group: string, group_id: int, status: string}>, time: int, seconds: float}|null $scan Kept scan, if any.
 * @param array<string, array{writer: string, added: bool, empty: bool, posts: int}>                                                                                                                                                         $recorded Recorded writes by key.
 * @param array<int, string>                                                                                                                                                                                                                 $blocked  Blocked keys of the post type.
 * @return array<string, array{key: string, posts: int, empty: int, bytes: int, recorded: array{writer: string, added: bool, empty: bool, posts: int}|null, blocked: bool}> Rows by key: scanned keys by number of posts, then keys only recorded or blocked.
 */
function es_optimizer_meta_get_rows( ?array $scan, array $recorded, array $blocked ): array {
	$rows = [];

	foreach ( null === $scan ? [] : $scan['keys'] as $row ) {
		$rows[ $row['key'] ] = $row;
	}

	// PHP stores a numeric key such as "123" as an integer array key, so each key is read back as text.
	foreach ( array_merge( array_keys( $recorded ), $blocked ) as $name ) {
		$key            = es_optimizer_autoload_to_string( $name );
		$rows[ $key ] ??= [
			'key'   => $key,
			'posts' => 0,
			'empty' => 0,
			'bytes' => 0,
		];
	}

	$joined = [];

	foreach ( $rows as $row ) {
		$joined[ $row['key'] ] = $row + [
			'recorded' => $recorded[ $row['key'] ] ?? null,
			'blocked'  => in_array( $row['key'], $blocked, true ),
		];
	}

	return $joined;
}

/**
 * Keep the rows of the current list and search.
 *
 * @since 2.5.0
 * @param array<string, array{key: string, posts: int, empty: int, bytes: int, recorded: array{writer: string, added: bool, empty: bool, posts: int}|null, blocked: bool}> $rows   All rows.
 * @param string                                                                                                                                                           $view      'all', 'recorded', 'blocked', or 'leftover'.
 * @param string                                                                                                                                                           $search    Text the key must contain, or an empty string.
 * @param array<int, string>                                                                                                                                               $leftovers Keys that a removed plugin or theme left behind.
 * @return array<int, array{key: string, posts: int, empty: int, bytes: int, recorded: array{writer: string, added: bool, empty: bool, posts: int}|null, blocked: bool}> Matching rows.
 */
function es_optimizer_meta_filter_rows( array $rows, string $view, string $search, array $leftovers = [] ): array {
	$matching = array_filter(
		$rows,
		static fn ( array $row ): bool => match ( $view ) {
			'recorded' => null !== $row['recorded'],
			'blocked' => $row['blocked'],
			'leftover' => in_array( $row['key'], $leftovers, true ),
			default => true,
		} && ( '' === $search || false !== stripos( $row['key'], $search ) )
	);

	return array_values( $matching );
}

/**
 * Print the links between the tab's four lists.
 *
 * @since 2.5.0
 * @param array{post_type: string, view: string, paged: int, search: string, find: bool}                                                                                   $view View parameters.
 * @param array<string, array{key: string, posts: int, empty: int, bytes: int, recorded: array{writer: string, added: bool, empty: bool, posts: int}|null, blocked: bool}> $rows All rows.
 * @param int                                                                                                                                                              $leftovers Number of keys that a removed plugin or theme left behind.
 */
function es_optimizer_meta_render_views( array $view, array $rows, int $leftovers ): void {
	$counts = [
		'all'      => count( $rows ),
		'recorded' => count( es_optimizer_meta_filter_rows( $rows, 'recorded', '' ) ),
		'blocked'  => count( es_optimizer_meta_filter_rows( $rows, 'blocked', '' ) ),
		'leftover' => $leftovers,
	];
	$labels = [
		/* translators: %s: Number of keys. */
		'all'      => __( 'All keys (%s)', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of keys. */
		'recorded' => __( 'Written by the recorded saves (%s)', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of keys. */
		'blocked'  => __( 'Blocked (%s)', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of options or meta keys that a removed plugin or theme left behind. */
		'leftover' => __( 'Left behind (%s)', 'enginescript-site-optimizer' ),
	];

	$links = [];

	foreach ( $labels as $key => $label ) {
		$address       = es_optimizer_meta_page_url(
			[
				'es_post_type' => $view['post_type'],
				'view'         => $key,
			]
		);
		$links[ $key ] = [ $address, sprintf( $label, number_format_i18n( $counts[ $key ] ) ) ];
	}

	es_optimizer_render_link_row( __( 'Meta key lists', 'enginescript-site-optimizer' ), $links, $view['view'] );
}

/**
 * Print the links between the lists, the search box, the code search, and the list of keys with its form.
 *
 * @since 2.5.0
 * @param array{post_type: string, view: string, paged: int, search: string, find: bool}                                                                                   $view  View parameters.
 * @param array<string, array{key: string, posts: int, empty: int, bytes: int, recorded: array{writer: string, added: bool, empty: bool, posts: int}|null, blocked: bool}> $rows  All rows.
 * @param int                                                                                                                                                              $total Posts of the type, from the scan.
 */
function es_optimizer_meta_render_list( array $view, array $rows, int $total ): void {
	$leftover = 'leftover' === $view['view'];
	$context  = es_optimizer_meta_context( $view['post_type'] );
	$names    = array_values( array_filter( array_column( $rows, 'key' ), static fn ( string $key ): bool => ! es_optimizer_meta_is_locked( $key ) && ! isset( $context['acf'][ $key ] ) ) );

	if ( $leftover && $view['find'] ) {
		es_optimizer_meta_search_code( array_slice( es_optimizer_leftovers_get_unsearched( $names, $context['code'] ), 0, ES_SITE_OPTIMIZER_AUTOLOAD_MAX_CHANGES ), $context );
	}

	$leftovers = es_optimizer_meta_find_leftovers( $names, $view['post_type'], $context );
	$matching  = es_optimizer_meta_filter_rows( $rows, $view['view'], $view['search'], $leftovers );
	$pages     = max( 1, (int) ceil( count( $matching ) / ES_SITE_OPTIMIZER_META_PER_PAGE ) );
	$paged     = min( $view['paged'], $pages );
	$shown     = array_slice( $matching, ( $paged - 1 ) * ES_SITE_OPTIMIZER_META_PER_PAGE, ES_SITE_OPTIMIZER_META_PER_PAGE );

	if ( ! $leftover && $view['find'] ) {
		es_optimizer_meta_search_code( array_values( array_filter( array_column( $shown, 'key' ), static fn ( string $key ): bool => ! es_optimizer_meta_is_locked( $key ) ) ), $context );
		$leftovers = es_optimizer_meta_find_leftovers( $names, $view['post_type'], $context );
	}

	es_optimizer_meta_render_views( $view, $rows, count( $leftovers ) );
	es_optimizer_meta_render_search_form( $view );

	es_optimizer_meta_render_find_form( $view, $paged, count( es_optimizer_leftovers_get_unsearched( $names, $context['code'] ) ) );

	es_optimizer_meta_open_form( $view, $paged, count( $shown ) );

	if ( [] === $shown ) {
		es_optimizer_render_empty_row( es_optimizer_meta_columns(), $leftover ? __( 'No key is known to be left behind. Scan the post type and search the installed code to find out.', 'enginescript-site-optimizer' ) : __( 'No meta keys to show. Scan the post type, or record a save.', 'enginescript-site-optimizer' ) );
	}

	foreach ( $shown as $index => $row ) {
		es_optimizer_meta_render_row( $row, $index, $view['view'], $total, $context );
	}

	es_optimizer_meta_close_form( $view, $paged, $pages, count( $matching ), count( $shown ) );
}

/**
 * Search the installed code for some keys, say how it went, and take over the results.
 *
 * @since 2.8.0
 * @param array<int, string>                                                                                                                                                                                                                                                                                                                                                           $names   Meta keys.
 * @param array{sources: array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>, acf: array<string, array{field: string, label: string, group: string, group_id: int, status: string}>, writers: array<string, string>, code: array<array-key, array{found: array<int, string>, searched: bool}>, rest: array<int, string>} $context Evidence for the post type, updated.
 */
function es_optimizer_meta_search_code( array $names, array &$context ): void {
	es_optimizer_autoload_render_code_search( $names, $context['sources'] );
	$context['code'] = es_optimizer_autoload_get_code_results( $context['sources'] );
}

/**
 * Print the key search.
 *
 * @since 2.5.0
 * @param array{post_type: string, view: string, paged: int, search: string, find: bool} $view View parameters.
 */
function es_optimizer_meta_render_search_form( array $view ): void {
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="search-form">
		<input type="hidden" name="page" value="es-optimizer-settings" />
		<input type="hidden" name="tab" value="postmeta" />
		<input type="hidden" name="es_post_type" value="<?php echo esc_attr( $view['post_type'] ); ?>" />
		<input type="hidden" name="view" value="<?php echo esc_attr( $view['view'] ); ?>" />
		<p class="search-box">
			<label for="es-optimizer-meta-search"><?php esc_html_e( 'Search meta keys', 'enginescript-site-optimizer' ); ?></label>
			<input type="search" id="es-optimizer-meta-search" name="s" value="<?php echo esc_attr( $view['search'] ); ?>" />
			<?php submit_button( __( 'Search', 'enginescript-site-optimizer' ), '', '', false ); ?>
		</p>
	</form>
	<?php
}

/**
 * Get the hidden fields of a form that searches the installed code and shows the same list again.
 *
 * @since 2.8.0
 * @param array{post_type: string, view: string, paged: int, search: string, find: bool} $view  View parameters.
 * @param int                                                                            $paged Page to show.
 * @return array<string, string> Values by field name.
 */
function es_optimizer_meta_find_fields( array $view, int $paged ): array {
	return [
		'page'         => 'es-optimizer-settings',
		'tab'          => 'postmeta',
		'es_post_type' => $view['post_type'],
		'view'         => $view['view'],
		'paged'        => (string) $paged,
		's'            => $view['search'],
		'es_find'      => wp_create_nonce( 'es_optimizer_meta_find' ),
	];
}

/**
 * Print the button that searches the installed code: for the keys on this page, or in the "Left behind" list for the next keys without a result.
 *
 * @since 2.5.0
 * @since 2.8.0 The $unsearched parameter.
 * @param array{post_type: string, view: string, paged: int, search: string, find: bool} $view       View parameters.
 * @param int                                                                            $paged      Current page.
 * @param int                                                                            $unsearched Number of keys not searched for yet.
 */
function es_optimizer_meta_render_find_form( array $view, int $paged, int $unsearched ): void {
	if ( 'leftover' === $view['view'] ) {
		es_optimizer_leftovers_render_find_form( es_optimizer_meta_find_fields( $view, 1 ), $unsearched );

		return;
	}
	?>
	<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">
		<?php foreach ( es_optimizer_meta_find_fields( $view, $paged ) as $name => $value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
		<?php endforeach; ?>
		<p>
			<?php submit_button( __( 'Search installed plugins and themes for the keys on this page', 'enginescript-site-optimizer' ), 'secondary', '', false ); ?>
			<span class="description"><?php esc_html_e( 'Reads their PHP files to find which one uses each key, for up to 20 seconds. Results are kept for a day.', 'enginescript-site-optimizer' ); ?></span>
		</p>
	</form>
	<?php
}

/**
 * Get the columns of the list, after its checkbox column.
 *
 * @since 2.7.1
 * @return array<string, string> Column headings, keyed by column ID.
 */
function es_optimizer_meta_columns(): array {
	return [
		'key'      => __( 'Meta key', 'enginescript-site-optimizer' ),
		'posts'    => __( 'Posts with it', 'enginescript-site-optimizer' ),
		'empty'    => __( 'Empty values', 'enginescript-site-optimizer' ),
		'size'     => __( 'Size', 'enginescript-site-optimizer' ),
		'owner'    => __( 'Probably from', 'enginescript-site-optimizer' ),
		'recorded' => __( 'Recorded save', 'enginescript-site-optimizer' ),
		'status'   => __( 'Status', 'enginescript-site-optimizer' ),
	];
}

/**
 * Print the opening of the list's form: nonce, action, post type, the button above the list, and the table's head.
 *
 * @since 2.5.0
 * @since 2.7.1 The $shown parameter.
 * @param array{post_type: string, view: string, paged: int, search: string, find: bool} $view  View parameters.
 * @param int                                                                            $paged Current page.
 * @param int                                                                            $shown Number of keys on this page; an empty list has no button above it.
 */
function es_optimizer_meta_open_form( array $view, int $paged, int $shown ): void {
	$columns = es_optimizer_meta_columns();
	$args    = array_filter(
		[
			'es_post_type' => $view['post_type'],
			'view'         => $view['view'],
			'paged'        => $paged > 1 ? $paged : '',
			's'            => $view['search'],
		]
	);
	?>
	<form method="post" action="<?php echo esc_url( es_optimizer_meta_page_url( $args ) ); /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */ ?>">
		<?php wp_nonce_field( 'es_optimizer_meta' ); ?>
		<input type="hidden" name="es_optimizer_meta_action" value="<?php echo esc_attr( es_optimizer_meta_list_action( $view['view'] ) ); ?>" />
		<input type="hidden" name="es_post_type" value="<?php echo esc_attr( $view['post_type'] ); ?>" />
		<?php
		if ( $shown > 0 ) {
			es_optimizer_meta_render_confirmation( $view['view'], 'es-optimizer-confirm-active-top' );
			es_optimizer_render_top_button( es_optimizer_meta_button_label( $view['view'] ), es_optimizer_meta_button_type( $view['view'] ) );
		}
		?>
		<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title">
			<thead>
				<tr>
					<td class="manage-column column-cb check-column">
						<input id="es-optimizer-meta-select-all" type="checkbox" />
						<label for="es-optimizer-meta-select-all"><span class="screen-reader-text"><?php esc_html_e( 'Select all keys on this page', 'enginescript-site-optimizer' ); ?></span></label>
					</td>
					<?php es_optimizer_render_list_headings( $columns ); ?>
				</tr>
			</thead>
			<tbody>
	<?php
}

/**
 * Get the action that a list's button submits.
 *
 * @since 2.8.0
 * @param string $current_list Current list: 'all', 'recorded', 'blocked', or 'leftover'.
 * @return string Action.
 */
function es_optimizer_meta_list_action( string $current_list ): string {
	return match ( $current_list ) {
		'blocked' => 'unblock',
		'leftover' => 'delete',
		default => 'block',
	};
}

/**
 * Print the box that confirms blocking keys that active code writes. Only a list that blocks keys needs it.
 *
 * @since 2.7.1
 * @param string $current_list Current list: 'all', 'recorded', 'blocked', or 'leftover'.
 * @param string $field_id     ID of the checkbox, which stands above and below the list.
 */
function es_optimizer_meta_render_confirmation( string $current_list, string $field_id ): void {
	if ( 'block' !== es_optimizer_meta_list_action( $current_list ) ) {
		return;
	}
	?>
	<p>
		<input id="<?php echo esc_attr( $field_id ); ?>" type="checkbox" name="confirm_active" value="1" />
		<label for="<?php echo esc_attr( $field_id ); ?>"><?php esc_html_e( 'Also block selected keys that an active plugin, theme, or ACF field group writes. Saving a new post will then no longer store them, and that code may expect them.', 'enginescript-site-optimizer' ); ?></label>
	</p>
	<?php
}

/**
 * Get the text of the buttons that change the selected keys.
 *
 * @since 2.7.1
 * @param string $current_list Current list: 'all', 'recorded', 'blocked', or 'leftover'.
 * @return string Text.
 */
function es_optimizer_meta_button_label( string $current_list ): string {
	return match ( es_optimizer_meta_list_action( $current_list ) ) {
		'unblock' => __( 'Let the selected keys be added to new posts again', 'enginescript-site-optimizer' ),
		'delete' => __( 'Delete the values of the selected keys', 'enginescript-site-optimizer' ),
		default => __( 'Block the selected keys on new posts', 'enginescript-site-optimizer' ),
	};
}

/**
 * Get the type of the buttons that change the selected keys: plain when they only lead to a confirmation.
 *
 * @since 2.8.0
 * @param string $current_list Current list: 'all', 'recorded', 'blocked', or 'leftover'.
 * @return string Type for submit_button().
 */
function es_optimizer_meta_button_type( string $current_list ): string {
	return 'delete' === es_optimizer_meta_list_action( $current_list ) ? 'secondary' : 'primary';
}

/**
 * Print the end of the list's form: the confirmation, the button, and the page links.
 *
 * @since 2.5.0
 * @since 2.8.0 The $shown parameter.
 * @param array{post_type: string, view: string, paged: int, search: string, find: bool} $view     View parameters.
 * @param int                                                                            $paged    Current page.
 * @param int                                                                            $pages    Number of pages.
 * @param int                                                                            $matching Number of matching keys.
 * @param int                                                                            $shown    Number of keys on this page; an empty list has no button below it.
 */
function es_optimizer_meta_close_form( array $view, int $paged, int $pages, int $matching, int $shown ): void {
	?>
			</tbody>
		</table>
		<?php
		if ( $shown > 0 ) {
			es_optimizer_meta_render_confirmation( $view['view'], 'es-optimizer-confirm-active' );
		}
		?>
		<p>
			<?php
			if ( $shown > 0 ) {
				submit_button( es_optimizer_meta_button_label( $view['view'] ), es_optimizer_meta_button_type( $view['view'] ), 'submit', false );
				echo ' ';
			}

			/* translators: 1: Current page number, 2: Number of pages, 3: Number of matching keys. */
			echo esc_html( sprintf( __( 'Page %1$s of %2$s (%3$s keys).', 'enginescript-site-optimizer' ), number_format_i18n( $paged ), number_format_i18n( $pages ), number_format_i18n( $matching ) ) );
			es_optimizer_meta_render_page_links( $view, $paged, $pages );
			?>
		</p>
	</form>
	<?php
}

/**
 * Print the previous and next page links.
 *
 * @since 2.5.0
 * @param array{post_type: string, view: string, paged: int, search: string, find: bool} $view  View parameters.
 * @param int                                                                            $paged Current page.
 * @param int                                                                            $pages Number of pages.
 */
function es_optimizer_meta_render_page_links( array $view, int $paged, int $pages ): void {
	$base = array_filter(
		[
			'es_post_type' => $view['post_type'],
			'view'         => $view['view'],
			's'            => $view['search'],
		]
	);

	if ( $paged > 1 ) {
		printf( ' <a href="%s">%s</a>', esc_url( es_optimizer_meta_page_url( $base + [ 'paged' => $paged - 1 ] ) ), esc_html__( 'Previous page', 'enginescript-site-optimizer' ) );
	}

	if ( $paged < $pages ) {
		printf( ' <a href="%s">%s</a>', esc_url( es_optimizer_meta_page_url( $base + [ 'paged' => $paged + 1 ] ) ), esc_html__( 'Next page', 'enginescript-site-optimizer' ) );
	}
}

/**
 * Print one row of the list.
 *
 * @since 2.5.0
 * @param array{key: string, posts: int, empty: int, bytes: int, recorded: array{writer: string, added: bool, empty: bool, posts: int}|null, blocked: bool}                                                                                                                                                                                                                            $row     Row.
 * @param int                                                                                                                                                                                                                                                                                                                                                                          $index   Row number, for a unique ID.
 * @param string                                                                                                                                                                                                                                                                                                                                                                       $current_list Current list: 'all', 'recorded', 'blocked', or 'leftover'.
 * @param int                                                                                                                                                                                                                                                                                                                                                                          $total   Posts of the type, from the scan.
 * @param array{sources: array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>, acf: array<string, array{field: string, label: string, group: string, group_id: int, status: string}>, writers: array<string, string>, code: array<array-key, array{found: array<int, string>, searched: bool}>, rest: array<int, string>} $context Evidence for the post type.
 */
function es_optimizer_meta_render_row( array $row, int $index, string $current_list, int $total, array $context ): void {
	$owner  = es_optimizer_meta_describe_key( $row['key'], $context );
	$rest   = in_array( $row['key'], $context['rest'], true );
	$locked = $rest || es_optimizer_meta_is_locked( $row['key'] );
	$status = $rest && ! $row['blocked'] ? __( 'Locked: saved through the REST API', 'enginescript-site-optimizer' ) : es_optimizer_meta_status_label( $row['blocked'], $locked );

	$blocks = 'block' === es_optimizer_meta_list_action( $current_list );

	$columns = es_optimizer_meta_columns();

	echo '<tr>';
	es_optimizer_meta_render_checkbox_cell( $row['key'], $index, ! $blocks || ( ! $locked && ! $row['blocked'] ) );
	printf(
		'<td class="column-key column-primary"><code>%1$s</code>%2$s',
		esc_textarea( $row['key'] ),
		is_protected_meta( $row['key'], 'post' ) ? ' <span class="description">' . esc_html__( '(hidden)', 'enginescript-site-optimizer' ) . '</span>' : ''
	);
	es_optimizer_render_row_toggle();
	echo '</td>';
	es_optimizer_render_list_cells(
		$columns,
		[
			'posts' => es_optimizer_meta_share_label( $row['posts'], $total ),
			'empty' => number_format_i18n( $row['empty'] ),
			'size'  => es_optimizer_autoload_format_bytes( $row['bytes'] ),
		]
	);
	printf(
		'<td class="column-owner" data-colname="%1$s">%2$s%3$s</td>',
		esc_attr( $columns['owner'] ),
		esc_html( $owner['label'] ),
		// On its own line, so the link is not told apart from the text by its color alone.
		$owner['group_id'] > 0 ? '<div><a href="' . esc_url( admin_url( 'post.php?post=' . $owner['group_id'] . '&action=edit' ) ) . '">' . esc_html__( 'Edit or deactivate the field group', 'enginescript-site-optimizer' ) . '</a></div>' : ''
	);
	es_optimizer_render_list_cells(
		$columns,
		[
			'recorded' => es_optimizer_meta_recorded_label( $row['recorded'], $context['sources'] ),
			'status'   => $status,
		]
	);
	echo '</tr>';
}

/**
 * Print the checkbox cell of a row, or an empty cell when the key cannot be selected in this list.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether the row can be selected is decided by the caller from the list and the key's state.
 * @param string $key        Meta key.
 * @param int    $index      Row number, for a unique ID.
 * @param bool   $selectable Whether the key can be selected.
 */
function es_optimizer_meta_render_checkbox_cell( string $key, int $index, bool $selectable ): void {
	if ( ! $selectable ) {
		// A data cell, not an empty row header, which screen readers would announce as a header without a name.
		echo '<td class="check-column"></td>';

		return;
	}

	$field_id = 'es-optimizer-meta-' . $index;
	// esc_attr() and esc_html() leave an entity in the key as it is, and the form would then submit another key.
	?>
	<th scope="row" class="check-column">
		<input id="<?php echo esc_attr( $field_id ); ?>" type="checkbox" name="meta_keys[]" value="<?php echo esc_textarea( $key ); /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */ ?>" />
		<label for="<?php echo esc_attr( $field_id ); ?>"><span class="screen-reader-text">
			<?php
			/* translators: %s: Meta key. */
			echo esc_textarea( sprintf( __( 'Select meta key %s', 'enginescript-site-optimizer' ), $key ) ); /* nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string, php.lang.security.injection.echoed-request.echoed-request */
			?>
		</span></label>
	</th>
	<?php
}

/**
 * Describe how many posts carry a key.
 *
 * @since 2.5.0
 * @param int $posts Posts with the key.
 * @param int $total Posts of the type.
 * @return string Label such as "120 (96%)", or a dash when the key was not scanned.
 */
function es_optimizer_meta_share_label( int $posts, int $total ): string {
	if ( 0 === $posts ) {
		return '–';
	}

	return $total > 0 ? sprintf( '%1$s (%2$s%%)', number_format_i18n( $posts ), number_format_i18n( 100 * $posts / $total ) ) : number_format_i18n( $posts );
}

/**
 * Describe what the recorded saves did with a key.
 *
 * @since 2.5.0
 * @param array{writer: string, added: bool, empty: bool, posts: int}|null                                                  $recorded Recorded writes of the key, if any.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources  Installed plugins and themes.
 * @return string Label, or a dash when no recorded save wrote the key.
 */
function es_optimizer_meta_recorded_label( ?array $recorded, array $sources ): string {
	if ( null === $recorded ) {
		return '–';
	}

	$source = es_optimizer_autoload_source_by_key( $recorded['writer'], $sources );
	$writer = match ( true ) {
		null !== $source => es_optimizer_autoload_source_label( $source ),
		'core' === $recorded['writer'] => __( 'WordPress', 'enginescript-site-optimizer' ),
		default => $recorded['writer'],
	};
	$format = $recorded['added']
		/* translators: %s: Plugin, theme, or "WordPress". */
		? __( 'Added by %s', 'enginescript-site-optimizer' )
		/* translators: %s: Plugin, theme, or "WordPress". */
		: __( 'Updated by %s', 'enginescript-site-optimizer' );
	$label = sprintf( $format, $writer );

	return $recorded['empty'] ? $label . ' ' . __( '(empty value)', 'enginescript-site-optimizer' ) : $label;
}

/**
 * Describe whether a key is blocked or locked.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Two independent states of the key.
 * @param bool $blocked Whether the key is blocked.
 * @param bool $locked  Whether the key is locked.
 * @return string Label.
 */
function es_optimizer_meta_status_label( bool $blocked, bool $locked ): string {
	return match ( true ) {
		$blocked => __( 'Blocked on new posts', 'enginescript-site-optimizer' ),
		$locked => __( 'Locked', 'enginescript-site-optimizer' ),
		default => __( 'Added normally', 'enginescript-site-optimizer' ),
	};
}
