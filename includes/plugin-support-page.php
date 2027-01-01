<?php
/**
 * The list of closed and abandoned plugins on the Software Support page, and its test on the Site Health screen.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the columns of the list.
 *
 * @since 2.8.0
 * @return array<string, string> Column headings, keyed by column ID.
 */
function es_optimizer_plugins_columns(): array {
	return [
		'plugin'   => __( 'Plugin', 'enginescript-site-optimizer' ),
		'standing' => __( 'State', 'enginescript-site-optimizer' ),
		'details'  => __( 'Details', 'enginescript-site-optimizer' ),
		'more'     => __( 'More about it', 'enginescript-site-optimizer' ),
	];
}

/**
 * Say why WordPress.org has closed a plugin.
 *
 * @since 2.8.0
 * @param string $reason Reason, as the directory names it, or an empty string when it gives none.
 * @return string Sentence.
 */
function es_optimizer_plugins_describe_reason( string $reason ): string {
	return match ( $reason ) {
		'security-issue' => __( 'Reason: a security problem.', 'enginescript-site-optimizer' ),
		'author-request' => __( 'Reason: its author asked for it.', 'enginescript-site-optimizer' ),
		'guideline-violation' => __( 'Reason: it broke the rules of the directory.', 'enginescript-site-optimizer' ),
		'licensing-trademark-violation' => __( 'Reason: a problem with its license or its name.', 'enginescript-site-optimizer' ),
		'merged-into-core' => __( 'Reason: WordPress now has this feature itself.', 'enginescript-site-optimizer' ),
		'unused' => __( 'Reason: it was not used.', 'enginescript-site-optimizer' ),
		'' => __( 'WordPress.org has not reviewed it yet, and gives no reason.', 'enginescript-site-optimizer' ),
		default => __( 'WordPress.org gives no reason.', 'enginescript-site-optimizer' ),
	};
}

/**
 * Describe what is known about a listed plugin.
 *
 * @since 2.8.0
 * @param array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string} $plugin Plugin that is closed or had no update for two years.
 * @return string Sentences.
 */
function es_optimizer_plugins_describe( array $plugin ): string {
	$closed = 'closed' === $plugin['state'];
	$lines  = [
		/* translators: %s: Date. */
		'' === $plugin['date'] ? '' : sprintf( $closed ? __( 'Closed on %s.', 'enginescript-site-optimizer' ) : __( 'Last update on %s.', 'enginescript-site-optimizer' ), $plugin['date'] ),
		$closed ? es_optimizer_plugins_describe_reason( $plugin['reason'] ) : '',
		/* translators: %s: Version of WordPress. */
		$closed || '' === $plugin['tested'] ? '' : sprintf( __( 'Tested up to WordPress %s.', 'enginescript-site-optimizer' ), $plugin['tested'] ),
		/* translators: %s: Name of a plugin. */
		'' === $plugin['title'] ? '' : sprintf( __( 'WordPress.org calls it "%s". If yours is another plugin with the same folder name, this does not concern it.', 'enginescript-site-optimizer' ), $plugin['title'] ),
	];

	return implode( ' ', array_filter( $lines, static fn ( string $line ): bool => '' !== $line ) );
}

/**
 * Print the section: the button, and the last result.
 *
 * @since 2.8.0
 * @param array{time: int, plugins: array<array-key, array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string}>}|null $result Result, if any.
 */
function es_optimizer_plugins_render( ?array $result ): void {
	echo '<div class="es-optimizer-plugins"><h2 id="es-optimizer-plugins-title">' . esc_html__( 'Plugins', 'enginescript-site-optimizer' ) . '</h2>';
	echo '<div class="es-optimizer-support-notes"><p>' . esc_html__( 'WordPress.org closes plugins, for example because of a security problem. A closed plugin goes on working on your site, but gets no more updates, and WordPress does not tell you about it.', 'enginescript-site-optimizer' ) . '</p></div>';
	echo '<p>' . esc_html(
		null === $result
			? __( 'The plugins have not been checked in the last 30 days.', 'enginescript-site-optimizer' )
			/* translators: %s: Date and time. */
			: sprintf( __( 'Last check: %s.', 'enginescript-site-optimizer' ), es_optimizer_autoload_format_time( $result['time'] ) )
	) . '</p>';
	echo '<form method="post" action="' . esc_url( es_optimizer_support_page_url() ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	wp_nonce_field( 'es_optimizer_support' );
	echo '<input type="hidden" name="es_optimizer_support_action" value="plugins" />';
	submit_button( __( 'Check the plugins', 'enginescript-site-optimizer' ), 'secondary', '', false );
	echo '</form><span class="description">' . esc_html__( 'This sends the folder names of your plugins to WordPress.org.', 'enginescript-site-optimizer' ) . '</span>';

	if ( null !== $result ) {
		es_optimizer_plugins_render_result( $result['plugins'] );
	}

	echo '</div>';
}

/**
 * Print the result: the plugins that need attention, the ones without a result, and the others.
 *
 * @since 2.8.0
 * @param array<array-key, array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string}> $plugins Plugins by file.
 */
function es_optimizer_plugins_render_result( array $plugins ): void {
	$listed = es_optimizer_plugins_get_listed( $plugins );
	$new    = es_optimizer_plugins_pick( $plugins, 'new' );

	if ( [] !== $new ) {
		/* translators: %s: Names of plugins, separated by commas. */
		echo '<p><strong>' . esc_html( sprintf( __( 'Added or updated after this check: %s.', 'enginescript-site-optimizer' ), implode( ', ', array_column( $new, 'name' ) ) ) ) . '</strong></p>';
	}

	es_optimizer_plugins_render_list( $listed );
	es_optimizer_plugins_render_names(
		__( 'Cannot be checked', 'enginescript-site-optimizer' ),
		es_optimizer_plugins_pick( $plugins, 'other' ),
		__( 'These plugins are not in the directory of WordPress.org, or get their updates from somewhere else. Paid plugins and plugins that were made for your site are usually not there, so this is not a problem in itself. Ask their makers whether they still look after them.', 'enginescript-site-optimizer' )
	);
	es_optimizer_plugins_render_names( __( 'Updated in the last two years', 'enginescript-site-optimizer' ), es_optimizer_plugins_pick( $plugins, 'current' ) );
}

/**
 * Print the plugins that need attention, and what to do about them, or that there are none.
 *
 * @since 2.8.0
 * @param array<int, array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string}> $listed Plugins.
 */
function es_optimizer_plugins_render_list( array $listed ): void {
	if ( [] === $listed ) {
		echo '<p>' . esc_html__( 'None of the plugins that could be checked is closed, or had no update for two years.', 'enginescript-site-optimizer' ) . '</p>';
		return;
	}

	$columns = es_optimizer_plugins_columns();

	echo '<p>' . esc_html( es_optimizer_plugins_count_listed( $listed ) ) . '</p><table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-plugins-title"><thead><tr>';
	es_optimizer_render_list_headings( $columns );
	echo '</tr></thead><tbody>';

	foreach ( $listed as $plugin ) {
		es_optimizer_plugins_render_row( $columns, $plugin );
	}

	echo '</tbody></table><div class="es-optimizer-support-notes"><p>' . esc_html__( 'If a problem is found in one of these plugins now, probably nobody will fix it. Look for a replacement, or delete the plugin if you do not need it. A plugin that is not active should be deleted too, because its files stay on your server. Two years without an update do not prove a problem: a small plugin can simply be finished. Its page on WordPress.org shows whether its author still answers questions.', 'enginescript-site-optimizer' ) . '</p>';
	printf( '<p><a href="%1$s">%2$s</a></p></div>', esc_url( network_admin_url( 'plugins.php' ) ), esc_html__( 'Open the Plugins page', 'enginescript-site-optimizer' ) );
}

/**
 * Print the row of a plugin.
 *
 * @since 2.8.0
 * @param array<string, string>                                                                                                                        $columns Column headings, keyed by column ID.
 * @param array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string} $plugin  Plugin.
 */
function es_optimizer_plugins_render_row( array $columns, array $plugin ): void {
	/* translators: %s: Version of a plugin. */
	$version = $plugin['active'] ? __( 'Version %s', 'enginescript-site-optimizer' ) : __( 'Version %s, not active on this site', 'enginescript-site-optimizer' );

	echo '<tr><td class="column-plugin column-primary"><strong>' . esc_html( $plugin['name'] ) . '</strong><br />' . esc_html( sprintf( $version, '' === $plugin['version'] ? '–' : $plugin['version'] ) );
	es_optimizer_render_row_toggle();
	printf(
		'</td><td class="column-standing" data-colname="%1$s"><strong>%2$s</strong></td>',
		esc_attr( $columns['standing'] ),
		'closed' === $plugin['state'] ? esc_html__( 'Closed on WordPress.org', 'enginescript-site-optimizer' ) : esc_html__( 'No update for two years', 'enginescript-site-optimizer' )
	);
	es_optimizer_render_list_cells( $columns, [ 'details' => es_optimizer_plugins_describe( $plugin ) ] );
	printf(
		'<td class="column-more" data-colname="%1$s"><a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s<span class="screen-reader-text"> %4$s %5$s</span></a><br />',
		esc_attr( $columns['more'] ),
		esc_url( 'https://wordpress.org/plugins/' . $plugin['slug'] . '/' ),
		esc_html__( 'Page on WordPress.org', 'enginescript-site-optimizer' ),
		esc_html( $plugin['name'] ),
		/* translators: Hidden accessibility text. */
		esc_html__( '(opens in a new tab)', 'enginescript-site-optimizer' )
	);
	es_optimizer_uploads_render_search_link( $plugin['name'], ' WordPress plugin' );
	echo '</td></tr>';
}

/**
 * Print names of plugins in a list that stays closed until it is wanted.
 *
 * @since 2.8.0
 * @param string                                                                                                                                                         $heading Heading.
 * @param array<array-key, array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string}> $plugins Plugins.
 * @param string                                                                                                                                                         $text    Explanation, or an empty string.
 */
function es_optimizer_plugins_render_names( string $heading, array $plugins, string $text = '' ): void {
	if ( [] === $plugins ) {
		return;
	}

	/* translators: 1: Heading, such as "Critical issues", 2: Number of results. */
	echo '<details class="es-optimizer-result"><summary>' . esc_html( sprintf( __( '%1$s (%2$s)', 'enginescript-site-optimizer' ), $heading, number_format_i18n( count( $plugins ) ) ) ) . '</summary>';
	echo '' === $text ? '' : '<p class="description">' . esc_html( $text ) . '</p>';
	echo '<ul class="ul-disc">';

	foreach ( $plugins as $plugin ) {
		echo '<li>' . esc_html( $plugin['name'] ) . '</li>';
	}

	echo '</ul></details>';
}

/**
 * Count the listed plugins in a sentence, such as "Closed on WordPress.org: 1. Without an update for two years: 2."
 *
 * @since 2.8.0
 * @param array<int, array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string}> $listed Plugins that need attention.
 * @return string Sentence.
 */
function es_optimizer_plugins_count_listed( array $listed ): string {
	return sprintf(
		/* translators: 1: Number of closed plugins, 2: Number of plugins without an update for two years. */
		__( 'Closed on WordPress.org: %1$s. Without an update for two years: %2$s.', 'enginescript-site-optimizer' ),
		number_format_i18n( count( es_optimizer_plugins_pick( $listed, 'closed' ) ) ),
		number_format_i18n( count( es_optimizer_plugins_pick( $listed, 'old' ) ) )
	);
}

/**
 * Judge the listed plugins together.
 *
 * @since 2.8.0
 * @param array<int, array{name: string, slug: string, active: bool, version: string, state: string, date: string, reason: string, tested: string, title: string}> $listed Plugins from es_optimizer_plugins_get_listed().
 * @return string 'critical', 'recommended', or 'good'.
 */
function es_optimizer_plugins_judge_listed( array $listed ): string {
	// The most serious one is the first.
	return [] === $listed ? 'good' : es_optimizer_plugins_status( $listed[0] );
}

/**
 * Test for Site Health: show the result of the last check. It asks WordPress.org nothing itself.
 *
 * @since 2.8.0
 * @return array{label: string, status: string, badge: array{label: string, color: string}, description: string, actions: string, test: string} Result, as Site Health expects it.
 */
function es_optimizer_plugins_test(): array {
	$result = es_optimizer_plugins_get_result();
	$listed = es_optimizer_plugins_get_listed( $result['plugins'] ?? [] );
	$time   = es_optimizer_autoload_format_time( $result['time'] ?? 0 );

	return [
		'label'       => [] === $listed
			? __( 'No plugin is known to be closed or abandoned', 'enginescript-site-optimizer' )
			: __( 'Some plugins are closed or abandoned', 'enginescript-site-optimizer' ),
		'status'      => es_optimizer_plugins_judge_listed( $listed ),
		'badge'       => [
			'label' => __( 'Security', 'enginescript-site-optimizer' ),
			'color' => 'blue',
		],
		'description' => '<p>' . esc_html(
			/* translators: %s: Date and time. */
			sprintf( __( 'Site Optimizer last asked WordPress.org about your plugins on %s.', 'enginescript-site-optimizer' ), $time ) . ' ' . es_optimizer_plugins_count_listed( $listed )
		) . '</p>' . ( [] === $listed ? '' : '<p>' . esc_html( implode( ', ', array_column( $listed, 'name' ) ) ) . '</p>' ),
		'actions'     => sprintf( '<p><a href="%1$s">%2$s</a></p>', esc_url( es_optimizer_support_page_url() ), esc_html__( 'See the plugins, or check them again', 'enginescript-site-optimizer' ) ),
		'test'        => 'es_optimizer_plugins',
	];
}
