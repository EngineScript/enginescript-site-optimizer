<?php
/**
 * The Software Support page on the Security tab of Settings > Site Optimizer, and its test on the Site Health screen.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the address of the Software Support page, with the given query arguments.
 *
 * @since 2.8.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_support_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'support',
			],
			$args
		),
		admin_url( 'options-general.php' )
	);
}

/**
 * Run the checks when one of the buttons was pressed, then redirect back with the result.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect must end the request.
 */
function es_optimizer_support_handle_request(): void {
	$redirect = es_optimizer_support_process_request();

	if ( null !== $redirect ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Check a submitted form, and run the checks it asks for.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only the request method and the form's action field.
 * @return string|null Address to redirect to with the result, or null when nothing was submitted.
 */
function es_optimizer_support_process_request(): ?string {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detects the form; the nonce is checked below.
	if ( ! isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_support_action'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		return null;
	}

	if ( ! es_optimizer_support_available() ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to run these checks.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_support' );

	$notice = match ( $_POST['es_optimizer_support_action'] ) {
		'run' => es_optimizer_support_run_checks() ? 'checked' : 'check_failed',
		'plugins' => es_optimizer_plugins_check(),
		default => es_optimizer_autoload_unknown_action(),
	};

	return es_optimizer_support_page_url( [ 'es_notice' => $notice ] );
}

/**
 * Get the help text of the page: what it does, its effect, and its performance.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_support_get_help(): array {
	return [
		'summary'     => __( 'See whether the makers of your server software and of your plugins still look after them.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Compares the versions of PHP, the database, the web server, the object cache server, and the operating system with a list of the dates on which their support ends. Site Health compares the database only with a minimum version, so it accepts releases that get no more fixes. The dates come from endoflife.date, and the list ships with this plugin: update the plugin to get a newer one. One button asks WordPress.org which of your plugins were closed, and when the others had their last update. The other button runs the tests of the Site Health screen, reads the status data of WooCommerce, and shows both results here.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'None: it changes nothing on your site or server. The list of dates is read from this plugin, without asking another server. The check of the plugins sends the names of their folders to WordPress.org, as the update check of WordPress does, but not the address of your site. Some tests of Site Health contact WordPress.org and your own site, as they do on their own screen; tests of other plugins may contact others.', 'enginescript-site-optimizer' ),
		'performance' => __( 'Visitors do not wait for it. The versions are read when you open this page. The checks run only when you press their button. Asking about the plugins takes a few seconds, and the result is kept for 30 days. The tests can take up to half a minute, and their results are kept for a day.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Say what a state means.
 *
 * @since 2.8.0
 * @param string $state State from es_optimizer_support_judge().
 * @return string Text.
 */
function es_optimizer_support_state_label( string $state ): string {
	return match ( $state ) {
		'ended' => __( 'Support has ended', 'enginescript-site-optimizer' ),
		'packaged' => __( 'Its makers no longer support it, but your system may', 'enginescript-site-optimizer' ),
		'soon' => __( 'Support ends soon', 'enginescript-site-optimizer' ),
		'fixes' => __( 'Supported: security fixes', 'enginescript-site-optimizer' ),
		'supported' => __( 'Supported', 'enginescript-site-optimizer' ),
		'new' => __( 'Newer than the list', 'enginescript-site-optimizer' ),
		'hidden' => __( 'Not known: the server does not tell the version', 'enginescript-site-optimizer' ),
		default => __( 'Not on the list', 'enginescript-site-optimizer' ),
	};
}

/**
 * Say until when a version gets changes and fixes.
 *
 * @since 2.8.0
 * @param array{product: string, label: string, version: string, packaged: bool, state: string, active: string, end: string, paid: string} $support Software, with the result of es_optimizer_support_judge().
 * @return string Text; a dash when nothing is known about the version.
 */
function es_optimizer_support_describe_dates( array $support ): string {
	$state = $support['state'];
	$end   = $support['end'];
	$full  = 'supported' === $state && ! in_array( $support['active'], [ '', $end ], true );
	$lines = [
		/* translators: %s: Date. */
		$full ? sprintf( __( 'Full support until %s.', 'enginescript-site-optimizer' ), $support['active'] ) : '',
		match ( true ) {
			/* translators: %s: Date. */
			'' !== $end => sprintf( in_array( $state, [ 'ended', 'packaged' ], true ) ? __( 'Ended on %s.', 'enginescript-site-optimizer' ) : __( 'Security fixes until %s.', 'enginescript-site-optimizer' ), $end ),
			in_array( $state, [ 'supported', 'fixes' ], true ) => __( 'No end date is announced.', 'enginescript-site-optimizer' ),
			default => '',
		},
		/* translators: %s: Date. */
		$support['paid'] > $end ? sprintf( __( 'Paid support until %s.', 'enginescript-site-optimizer' ), $support['paid'] ) : '',
	];
	$lines = array_filter( $lines, static fn ( string $line ): bool => '' !== $line );

	return [] === $lines ? '–' : implode( ' ', $lines );
}

/**
 * Render the Software Support page.
 *
 * The settings page checks the capability before it prints any page.
 *
 * @since 2.8.0
 */
function es_optimizer_support_render_tab(): void {
	es_optimizer_support_render_notice( es_optimizer_autoload_query_key( 'es_notice' ) );
	es_optimizer_render_tab_help( __( 'Software Support', 'enginescript-site-optimizer' ), es_optimizer_support_get_help() );
	es_optimizer_support_render_software( es_optimizer_support_check( time() ) );
	es_optimizer_plugins_render( es_optimizer_plugins_get_result() );
	es_optimizer_support_render_checks( es_optimizer_support_get_checks() );
}

/**
 * Print how the check went that a button has started.
 *
 * @since 2.8.0
 * @param string $notice Notice code from the address, or an empty string.
 */
function es_optimizer_support_render_notice( string $notice ): void {
	if ( '' === $notice ) {
		return;
	}

	printf(
		'<div class="notice notice-%1$s"><p>%2$s</p></div>',
		in_array( $notice, [ 'checked', 'plugins_checked' ], true ) ? 'success' : 'error',
		esc_html(
			match ( $notice ) {
				'checked' => __( 'The checks have run. Their results are below.', 'enginescript-site-optimizer' ),
				'plugins_checked' => __( 'The plugins have been checked. The result is below.', 'enginescript-site-optimizer' ),
				'plugins_unreachable' => __( 'The plugins could not be checked, because WordPress.org did not answer. The last result, if there is one, was kept. Try again later.', 'enginescript-site-optimizer' ),
				default => __( 'The results could not be kept. Try again.', 'enginescript-site-optimizer' ),
			}
		)
	);
}

/**
 * Get the columns of the list of software.
 *
 * @since 2.8.0
 * @return array<string, string> Column headings, keyed by column ID.
 */
function es_optimizer_support_columns(): array {
	return [
		'software' => __( 'Software', 'enginescript-site-optimizer' ),
		'version'  => __( 'Version', 'enginescript-site-optimizer' ),
		'support'  => __( 'Support', 'enginescript-site-optimizer' ),
		'dates'    => __( 'Dates', 'enginescript-site-optimizer' ),
	];
}

/**
 * Print the list of software, and how to read it.
 *
 * @since 2.8.0
 * @param array{checked: string, software: array<string, array{product: string, label: string, version: string, packaged: bool, state: string, active: string, end: string, paid: string}>} $check Result of es_optimizer_support_check().
 */
function es_optimizer_support_render_software( array $check ): void {
	$columns = es_optimizer_support_columns();

	es_optimizer_render_list_title( __( 'Server software', 'enginescript-site-optimizer' ) );
	echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';
	es_optimizer_render_list_headings( $columns );
	echo '</tr></thead><tbody>';

	foreach ( $check['software'] as $software ) {
		echo '<tr><td class="column-software column-primary"><strong>' . esc_html( $software['label'] ) . '</strong>';
		es_optimizer_render_row_toggle();
		echo '</td>';
		es_optimizer_render_list_cells( $columns, [ 'version' => '' === $software['version'] ? '–' : $software['version'] ] );
		$label = es_optimizer_support_state_label( $software['state'] );
		printf(
			'<td class="column-support" data-colname="%1$s">%2$s</td>',
			esc_attr( $columns['support'] ),
			// The software that needs attention stands out.
			in_array( $software['state'], [ 'ended', 'soon' ], true ) ? '<strong>' . esc_html( $label ) . '</strong>' : esc_html( $label )
		);
		es_optimizer_render_list_cells( $columns, [ 'dates' => es_optimizer_support_describe_dates( $software ) ] );
		echo '</tr>';
	}

	echo '</tbody></table><div class="es-optimizer-support-notes">';
	echo '<p>' . esc_html__( 'These are the dates of the makers. Debian, Ubuntu, Red Hat, and similar systems go on fixing the versions in their own packages for as long as the system itself is supported. If your host installed the software from there, the date of the operating system counts. Your host updates this software, unless you run the server yourself.', 'enginescript-site-optimizer' ) . '</p>';
	/* translators: %s: Date. */
	echo '<p>' . esc_html( sprintf( __( 'Date of the list: %s. Source: endoflife.date.', 'enginescript-site-optimizer' ), $check['checked'] ) ) . '</p></div>';
}

/**
 * Get the headings of the results, the serious ones first.
 *
 * @since 2.8.0
 * @return array<string, string> Heading by status.
 */
function es_optimizer_support_result_headings(): array {
	return [
		'critical'    => __( 'Critical issues', 'enginescript-site-optimizer' ),
		'recommended' => __( 'Recommended improvements', 'enginescript-site-optimizer' ),
		'not_run'     => __( 'Not checked', 'enginescript-site-optimizer' ),
		'good'        => __( 'Passed', 'enginescript-site-optimizer' ),
	];
}

/**
 * Print the checks of WordPress and WooCommerce: the button, the links to their own pages, and the last results.
 *
 * @since 2.8.0
 * @param array{time: int, results: array<int, array{source: string, status: string, label: string, text: string}>}|null $checks Results, if any.
 */
function es_optimizer_support_render_checks( ?array $checks ): void {
	echo '<div class="es-optimizer-support-checks"><h2>' . ( class_exists( 'WC_Install' ) ? esc_html__( 'Checks of WordPress and WooCommerce', 'enginescript-site-optimizer' ) : esc_html__( 'Checks of WordPress', 'enginescript-site-optimizer' ) ) . '</h2>';
	echo '<p>' . esc_html(
		null === $checks
			? __( 'The checks have not been run here yet.', 'enginescript-site-optimizer' )
			/* translators: %s: Date and time. */
			: sprintf( __( 'Last run: %s.', 'enginescript-site-optimizer' ), es_optimizer_autoload_format_time( $checks['time'] ) )
	) . '</p>';
	echo '<form method="post" action="' . esc_url( es_optimizer_support_page_url() ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	wp_nonce_field( 'es_optimizer_support' );
	echo '<input type="hidden" name="es_optimizer_support_action" value="run" />';
	submit_button( __( 'Run the checks', 'enginescript-site-optimizer' ), 'secondary', '', false );
	echo '</form><span class="description">' . esc_html__( 'This can take up to half a minute.', 'enginescript-site-optimizer' ) . '</span>';
	es_optimizer_support_render_links();

	foreach ( null === $checks ? [] : es_optimizer_support_result_headings() as $status => $heading ) {
		es_optimizer_support_render_results( $heading, $status, array_filter( $checks['results'] ?? [], static fn ( array $result ): bool => $result['status'] === $status ) );
	}

	echo '</div>';
}

/**
 * Print the links to the pages on which WordPress and WooCommerce show these checks themselves.
 *
 * @since 2.8.0
 */
function es_optimizer_support_render_links(): void {
	$links = [ admin_url( 'site-health.php' ) => __( 'Open Site Health', 'enginescript-site-optimizer' ) ];

	if ( class_exists( 'WC_Install' ) && current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- A capability of WooCommerce.
		$links[ admin_url( 'admin.php?page=wc-status' ) ] = __( 'Open the status page of WooCommerce', 'enginescript-site-optimizer' );
	}

	echo '<p>';

	foreach ( $links as $url => $text ) {
		printf( '<a href="%1$s" style="margin-inline-end:16px">%2$s</a>', esc_url( $url ), esc_html( $text ) );
	}

	echo '</p>';
}

/**
 * Print the results that have the same status. The ones that passed stay closed until they are wanted.
 *
 * @since 2.8.0
 * @param string                                                                         $heading Heading.
 * @param string                                                                         $status  Status.
 * @param array<int, array{source: string, status: string, label: string, text: string}> $results Results with this status.
 */
function es_optimizer_support_render_results( string $heading, string $status, array $results ): void {
	if ( [] === $results ) {
		return;
	}

	/* translators: 1: Heading, such as "Critical issues", 2: Number of results. */
	$heading = sprintf( __( '%1$s (%2$s)', 'enginescript-site-optimizer' ), $heading, number_format_i18n( count( $results ) ) );

	if ( 'good' === $status ) {
		echo '<details class="es-optimizer-result"><summary>' . esc_html( $heading ) . '</summary><ul class="ul-disc">';

		foreach ( $results as $result ) {
			echo '<li>' . esc_html( es_optimizer_support_name_result( $result ) ) . '</li>';
		}

		echo '</ul></details>';

		return;
	}

	echo '<h3>' . esc_html( $heading ) . '</h3>';

	if ( 'not_run' === $status ) {
		echo '<p>' . esc_html__( 'These checks took too long, failed, or run only on their own page.', 'enginescript-site-optimizer' ) . '</p>';
	}

	foreach ( $results as $result ) {
		es_optimizer_support_render_result( $result );
	}
}

/**
 * Name a result together with where the check comes from.
 *
 * @since 2.8.0
 * @param array{source: string, status: string, label: string, text: string} $result Result.
 * @return string Text.
 */
function es_optimizer_support_name_result( array $result ): string {
	return ( 'woocommerce' === $result['source'] ? 'WooCommerce: ' : 'Site Health: ' ) . $result['label'];
}

/**
 * Print a result, with its explanation closed until it is wanted.
 *
 * @since 2.8.0
 * @param array{source: string, status: string, label: string, text: string} $result Result.
 */
function es_optimizer_support_render_result( array $result ): void {
	$name = es_optimizer_support_name_result( $result );

	if ( '' === trim( $result['text'] ) ) {
		echo '<p>' . esc_html( $name ) . '</p>';

		return;
	}

	echo '<details class="es-optimizer-result"><summary>' . esc_html( $name ) . '</summary><div class="description"';

	// A table or a block of code can be too wide and then scrolls in its box, which must be reachable by keyboard.
	if ( 1 === preg_match( '/<(?:pre|table)\b/i', $result['text'] ) ) {
		echo ' tabindex="0" role="group" aria-label="' . esc_attr( $name ) . '"';
	}

	echo '>' . wp_kses_post( $result['text'] ) . '</div></details>';
}

/**
 * Test the server software for WordPress's Site Health screen.
 *
 * Software whose support ended within the last year is an improvement to make; longer ago, it is critical.
 *
 * @since 2.8.0
 * @param int|null $now Time, or null for the current one.
 * @return array{label: string, status: string, badge: array{label: string, color: string}, description: string, actions: string, test: string} Result, as Site Health expects it.
 */
function es_optimizer_support_test_software( ?int $now = null ): array {
	$now ??= time();
	$ended = array_filter( es_optimizer_support_check( $now )['software'], static fn ( array $software ): bool => 'ended' === $software['state'] );
	$old   = gmdate( 'Y-m-d', $now - 31536000 );
	$long  = [] !== array_filter( $ended, static fn ( array $software ): bool => '' !== $software['end'] && $software['end'] < $old );
	$names = array_map( static fn ( array $software ): string => $software['label'] . ' ' . $software['version'], $ended );

	return [
		'label'       => [] === $ended
			? __( 'No server software is known to be without support', 'enginescript-site-optimizer' )
			: __( 'Some server software gets no more security fixes', 'enginescript-site-optimizer' ),
		'status'      => match ( true ) {
			[] === $ended => 'good',
			$long => 'critical',
			default => 'recommended',
		},
		'badge'       => [
			'label' => __( 'Security', 'enginescript-site-optimizer' ),
			'color' => 'blue',
		],
		'description' => '<p>' . esc_html(
			[] === $ended
				? __( 'Site Optimizer compared the versions of the server software that it could read with the dates on which their support ends.', 'enginescript-site-optimizer' )
				/* translators: %s: Names and versions of programs, separated by commas. */
				: sprintf( __( 'The makers of this software have ended its support: %s. Ask your host for a newer version, or update it yourself if you run the server.', 'enginescript-site-optimizer' ), implode( ', ', $names ) )
		) . '</p>',
		'actions'     => sprintf( '<p><a href="%1$s">%2$s</a></p>', esc_url( es_optimizer_support_page_url() ), esc_html__( 'See the dates of the server software', 'enginescript-site-optimizer' ) ),
		'test'        => 'es_optimizer_software',
	];
}

/**
 * Add a link to the Autoloaded Options page where Site Health warns about these options.
 *
 * @since 2.8.0
 * @param mixed $actions Links that Site Health shows under its warning.
 * @return string Links.
 */
function es_optimizer_support_link_autoload( mixed $actions ): string {
	return es_optimizer_autoload_to_string( $actions ) . sprintf(
		'<p><a href="%1$s">%2$s</a></p>',
		esc_url( es_optimizer_autoload_page_url() ),
		esc_html__( 'See which options load on every page, and switch off the ones you do not need', 'enginescript-site-optimizer' )
	);
}
