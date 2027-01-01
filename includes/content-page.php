<?php
/**
 * The Shortcodes & Blocks page on the Database tab of Settings > Site Optimizer.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the address of the Shortcodes & Blocks page, with the given query arguments.
 *
 * @since 2.8.0
 * @param array<string, int|string> $args Query arguments.
 * @return string Admin URL.
 */
function es_optimizer_content_page_url( array $args = [] ): string {
	return add_query_arg(
		array_merge(
			[
				'page' => 'es-optimizer-settings',
				'tab'  => 'content',
			],
			$args
		),
		admin_url( 'options-general.php' )
	);
}

/**
 * Handle the button that starts or continues a check, then redirect back with its result.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.ExitExpression") A redirect must end the request.
 */
function es_optimizer_content_handle_request(): void {
	$redirect = es_optimizer_content_process_request();

	if ( null !== $redirect ) {
		wp_safe_redirect( $redirect );
		exit;
	}
}

/**
 * Check and run a submitted action of the page. It has no other than the check.
 *
 * @since 2.8.0
 * @return string|null Address to redirect to with the result, or null when nothing was submitted.
 */
function es_optimizer_content_process_request(): ?string {
	$action = es_optimizer_content_read_action();

	if ( null === $action ) {
		return null;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to check the content.', 'enginescript-site-optimizer' ), 403 );
	}

	check_admin_referer( 'es_optimizer_content' );

	return match ( $action ) {
		'scan', 'scan_on' => es_optimizer_content_page_url( [ 'es_notice' => es_optimizer_content_scan( 'scan_on' === $action ) ] ),
		default => es_optimizer_autoload_unknown_action(),
	};
}

/**
 * Read the submitted action, which the caller must check the nonce of.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") The one place that reads the submitted form.
 * @return string|null Action key, or null when no form of this page was posted.
 */
function es_optimizer_content_read_action(): ?string {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Only reads which button it was; the caller checks the nonce before it acts.
	if ( ! isset( $_SERVER['REQUEST_METHOD'], $_POST['es_optimizer_content_action'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		return null;
	}

	return is_string( $_POST['es_optimizer_content_action'] ) ? sanitize_key( wp_unslash( $_POST['es_optimizer_content_action'] ) ) : '';
	// phpcs:enable
}

/**
 * Get the lists: their names, and what is on them.
 *
 * @since 2.8.0
 * @return array{text: array{label: string, about: string}, missing: array{label: string, about: string}, saved: array{label: string, about: string}, unsure: array{label: string, about: string}} Lists by key.
 */
function es_optimizer_content_groups(): array {
	return [
		'text'    => [
			'label' => __( 'Shown as text', 'enginescript-site-optimizer' ),
			'about' => __( 'No plugin or theme handles these shortcodes, so visitors see them as plain text. Edit each place and take the shortcode out or replace it, or activate the plugin or theme that had it.', 'enginescript-site-optimizer' ),
		],
		'missing' => [
			'label' => __( 'Missing from the page', 'enginescript-site-optimizer' ),
			'about' => __( 'A plugin or theme drew these blocks when a page was opened. Without it, visitors see nothing in their place, and no message says so. Edit each place and take the block out or replace it, or activate the plugin or theme that had it.', 'enginescript-site-optimizer' ),
		],
		'saved'   => [
			'label' => __( 'Still shown', 'enginescript-site-optimizer' ),
			'about' => __( 'These blocks saved their contents in the page, so visitors still see them, but they can lack styles and functions. This is less urgent. In the editor, such a block says that the site does not support it, and offers to keep its contents as HTML.', 'enginescript-site-optimizer' ),
		],
		'unsure'  => [
			'label' => __( 'Not certain', 'enginescript-site-optimizer' ),
			'about' => __( 'These can be normal text, or something that works for visitors although WordPress does not know it on this page. Open one of the places as a visitor to see it for yourself.', 'enginescript-site-optimizer' ),
		],
	];
}

/**
 * Describe what became of a check, from the redirect's query argument.
 *
 * @since 2.8.0
 * @param string $notice What became of it, or an empty string when the page was not reached by a redirect.
 * @return array{lines: array<int, string>, type: string}|null Lines and type of the notice, or null for none.
 */
function es_optimizer_content_describe_notice( string $notice ): ?array {
	$text = match ( $notice ) {
		'' => '',
		'scanned' => __( 'The check is finished.', 'enginescript-site-optimizer' ),
		'scan_paused' => __( 'The check is not finished: it stopped to keep the request short. Continue it below.', 'enginescript-site-optimizer' ),
		'busy' => __( 'Nothing was checked: another search of the installed code is running. Try again in a minute.', 'enginescript-site-optimizer' ),
		default => __( 'The check could not read the database, or could not keep its result. Try again.', 'enginescript-site-optimizer' ),
	};

	return '' === $text ? null : [
		'lines' => [ $text ],
		'type'  => match ( $notice ) {
			'scanned' => 'success',
			'scan_paused' => 'info',
			'busy' => 'warning',
			default => 'error',
		},
	];
}

/**
 * Get the help text of the page: what it does, its effect, and its performance.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_content_get_help(): array {
	return [
		'summary'     => __( 'Find content that still uses a shortcode or block of a plugin or theme that is gone.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Reads the posts, pages, products, and other content that visitors can open, with their drafts, and the synced patterns, menus, templates, and text widgets. It looks for shortcodes and blocks that WordPress does not know. Some plugins add a shortcode only for visitors, or a block only in the editor, so the code of every installed plugin and theme is searched for each name. For each shortcode, the site also asks itself for one public page, without a login, to see whether its text is there. Not searched: revisions, the trash, comments, descriptions of categories, and custom fields. Page builders often keep their content in custom fields. Code examples and words such as [1] or [...] are left out.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'It never changes your content, and sends nothing to other services. The search link opens Google in a new tab and sends it the name of the shortcode or block; nothing is sent before you click it.', 'enginescript-site-optimizer' ),
		'performance' => __( 'The check runs only when you start it, and visitors do not wait for it. Most sites need a few seconds. After 15 seconds it stops, and a button continues it. The result is kept until the next check, and is not loaded on other pages.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Render the Shortcodes & Blocks page.
 *
 * The settings page checks the capability before it prints any page.
 *
 * @since 2.8.0
 */
function es_optimizer_content_render_tab(): void {
	$scan    = es_optimizer_content_get_scan();
	$sources = es_optimizer_content_get_sources();
	$item    = es_optimizer_autoload_query_key( 'item' );

	es_optimizer_uploads_render_notice( es_optimizer_content_describe_notice( es_optimizer_autoload_query_key( 'es_notice' ) ) );
	es_optimizer_render_tab_help( __( 'Shortcodes & Blocks', 'enginescript-site-optimizer' ), es_optimizer_content_get_help() );

	foreach ( '' === $item ? [] : $scan['names'] ?? [] as $key => $entry ) {
		if ( es_optimizer_content_get_id( $key ) === $item ) {
			es_optimizer_content_render_places( $entry );

			return;
		}
	}

	es_optimizer_content_render_scan_panel( $scan, $sources );

	// Until the code is searched, the lists would name what a plugin still handles.
	if ( null !== $scan && 'done' === $scan['step'] ) {
		es_optimizer_content_render_lists( es_optimizer_content_get_lists( $scan['names'], $sources ), $sources );
	}
}

/**
 * Get the ID that stands for a name in an address.
 *
 * @since 2.8.0
 * @param string $key Key of the name, such as "block:old/form".
 * @return string ID.
 */
function es_optimizer_content_get_id( string $key ): string {
	return substr( hash( 'sha256', $key ), 0, 16 );
}

/**
 * Print what was checked last, and the button that starts a check.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, step: string, after: int, posts: int, unread: int, unsearched: int, is_full: bool, signature: string, names: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>}|null $scan    Last check, if any.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>                                                                                                                                                                                                                   $sources Installed plugins and themes.
 */
function es_optimizer_content_render_scan_panel( ?array $scan, array $sources ): void {
	echo '<div class="es-optimizer-scan">';

	foreach ( null === $scan ? [ __( 'The content of this site has not been checked yet.', 'enginescript-site-optimizer' ) ] : es_optimizer_content_describe_scan( $scan, es_optimizer_content_get_signature( $sources ) === $scan['signature'] ) as $line ) {
		echo '<p>' . esc_html( $line ) . '</p>';
	}

	if ( null !== $scan && 'done' !== $scan['step'] ) {
		es_optimizer_content_render_scan_button( 'scan_on', __( 'Continue the check', 'enginescript-site-optimizer' ) );
	}

	es_optimizer_content_render_scan_button( 'scan', null === $scan ? __( 'Check the content', 'enginescript-site-optimizer' ) : __( 'Check again from the start', 'enginescript-site-optimizer' ) );
	echo '<span class="description">' . esc_html__( 'Each click works for about 15 seconds at most.', 'enginescript-site-optimizer' ) . '</span></div>';
}

/**
 * Describe a check.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") States a fact about the check, not a mode.
 * @param array{time: int, seconds: float, step: string, after: int, posts: int, unread: int, unsearched: int, is_full: bool, signature: string, names: array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>} $scan       Check.
 * @param bool                                                                                                                                                                                                                                                                                                                           $is_current Whether the same plugins and themes are installed and active as then.
 * @return array<int, string> Sentences, one per paragraph.
 */
function es_optimizer_content_describe_scan( array $scan, bool $is_current ): array {
	$lines = [
		sprintf(
			'done' === $scan['step']
				/* translators: 1: Date and time, 2: Number of posts, 3: Seconds. */
				? __( 'Checked %1$s. Posts, pages, and other content read: %2$s. Time: %3$s seconds.', 'enginescript-site-optimizer' )
				/* translators: 1: Date and time, 2: Number of posts, 3: Seconds. */
				: __( 'Not finished yet; stopped %1$s. Posts, pages, and other content read so far: %2$s. Time so far: %3$s seconds. The lists appear when the check is finished.', 'enginescript-site-optimizer' ),
			es_optimizer_autoload_format_time( $scan['time'] ),
			number_format_i18n( $scan['posts'] ),
			number_format_i18n( $scan['seconds'], 2 )
		),
	];

	if ( ! $is_current ) {
		$lines[] = __( 'A plugin or theme was added, removed, activated, or deactivated since then. Check again from the start to see what that changed.', 'enginescript-site-optimizer' );
	}

	if ( $scan['unread'] > 0 ) {
		/* translators: %s: Number of posts. */
		$lines[] = sprintf( _n( '%s post is too large to be read, so it was not checked.', '%s posts are too large to be read, so they were not checked.', $scan['unread'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['unread'] ) );
	}

	if ( $scan['unsearched'] > 0 ) {
		/* translators: %s: Number of plugins and themes. */
		$lines[] = sprintf( _n( 'The code of %s plugin or theme could not be searched in full, so a name on the lists can still belong to it.', 'The code of %s plugins or themes could not be searched in full, so a name on the lists can still belong to them.', $scan['unsearched'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['unsearched'] ) );
	}

	if ( $scan['is_full'] ) {
		/* translators: %s: Number of names. */
		$lines[] = sprintf( __( 'The check keeps %s different names, and there are more. After you have dealt with these, check again for the others.', 'enginescript-site-optimizer' ), number_format_i18n( ES_SITE_OPTIMIZER_CONTENT_MAX_NAMES ) );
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
function es_optimizer_content_render_scan_button( string $action, string $label ): void {
	echo '<form method="post" action="' . esc_url( es_optimizer_content_page_url() ) . '" style="display:inline-block;margin:0 8px 8px 0">';
	wp_nonce_field( 'es_optimizer_content' );
	echo '<input type="hidden" name="es_optimizer_content_action" value="' . esc_attr( $action ) . '" />';
	submit_button( $label, 'secondary', '', false );
	echo '</form>';
}

/**
 * Print the links between the lists, and the list shown.
 *
 * @since 2.8.0
 * @param array<string, array<string, array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string}>> $lists   Entries by list and key.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>                                                                              $sources Installed plugins and themes.
 */
function es_optimizer_content_render_lists( array $lists, array $sources ): void {
	$groups  = es_optimizer_content_groups();
	$counts  = array_map( count( ... ), $lists );
	$view    = es_optimizer_core_read_view( $counts, array_keys( $groups ) );
	$entries = $lists[ $view ] ?? [];
	$links   = [];

	foreach ( $groups as $key => $texts ) {
		$links[ $key ] = [ es_optimizer_content_page_url( [ 'view' => $key ] ), $texts['label'] . ' (' . number_format_i18n( $counts[ $key ] ?? 0 ) . ')' ];
	}

	es_optimizer_render_list_title( __( 'Left-behind shortcodes and blocks', 'enginescript-site-optimizer' ) );
	es_optimizer_render_link_row( __( 'Lists of shortcodes and blocks', 'enginescript-site-optimizer' ), $links, $view );

	if ( [] === $entries ) {
		echo '<p>' . esc_html__( 'Nothing of this kind was found.', 'enginescript-site-optimizer' ) . '</p>';

		return;
	}

	$columns = es_optimizer_content_columns( $view );

	echo '<p>' . esc_html( $groups[ $view ]['about'] ?? '' ) . '</p>';
	echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';
	es_optimizer_render_list_headings( $columns );
	echo '</tr></thead><tbody>';

	foreach ( $entries as $key => $entry ) {
		es_optimizer_content_render_row( $key, $entry, $columns, $sources );
	}

	echo '</tbody></table>';
}

/**
 * Get the column headings of a list. Two of the lists say more about how sure their names are.
 *
 * @since 2.8.0
 * @param string $view List.
 * @return array<string, string> Headings by column ID.
 */
function es_optimizer_content_columns( string $view ): array {
	$extra = match ( $view ) {
		'text' => [ 'tested' => __( 'Test result', 'enginescript-site-optimizer' ) ],
		'unsure' => [ 'tested' => __( 'Reason', 'enginescript-site-optimizer' ) ],
		default => [],
	};

	return [
		'used'     => __( 'Shortcode or block', 'enginescript-site-optimizer' ),
		'provider' => __( 'Code found in', 'enginescript-site-optimizer' ),
	] + $extra + [ 'places' => __( 'Used in', 'enginescript-site-optimizer' ) ];
}

/**
 * Print the row of a name.
 *
 * @since 2.8.0
 * @param string                                                                                                                                                           $key     Key of the name.
 * @param array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string} $entry   Entry of the name.
 * @param array<string, string>                                                                                                                                            $columns Column headings by ID.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>                                                $sources Installed plugins and themes.
 */
function es_optimizer_content_render_row( string $key, array $entry, array $columns, array $sources ): void {
	$name  = es_optimizer_content_show_name( $entry );
	$texts = [
		'provider' => es_optimizer_content_list_providers( $entry['found'], $sources ),
		'tested'   => 'yes' === $entry['seen'] ? __( 'Visitors see its text', 'enginescript-site-optimizer' ) : es_optimizer_content_get_doubt( $entry, $sources ),
	];

	echo '<tr><td class="column-used column-primary"><strong>' . esc_html( $name ) . '</strong><br />';

	if ( '' !== $entry['sample'] && $entry['sample'] !== $name ) {
		echo '<code>' . esc_html( $entry['sample'] ) . '</code><br />';
	}

	es_optimizer_uploads_render_search_link( $name, 'block' === $entry['kind'] ? ' WordPress block' : ' WordPress shortcode' );
	es_optimizer_render_row_toggle();
	echo '</td>';
	es_optimizer_render_list_cells( $columns, array_intersect_key( $texts, $columns ) );

	printf(
		'<td class="column-places" data-colname="%1$s"><a href="%2$s">%3$s<span class="screen-reader-text"> %4$s</span></a><br />%5$s</td></tr>',
		esc_attr( $columns['places'] ?? '' ),
		esc_url( es_optimizer_content_page_url( [ 'item' => es_optimizer_content_get_id( $key ) ] ) ),
		/* translators: %s: Number of posts, pages, and widgets. */
		esc_html( sprintf( _n( '%s place', '%s places', $entry['count'], 'enginescript-site-optimizer' ), number_format_i18n( $entry['count'] ) ) ),
		/* translators: Hidden accessibility text. %s: Shortcode or block. */
		esc_html( sprintf( __( 'with %s', 'enginescript-site-optimizer' ), $name ) ),
		/* translators: %s: Number of posts, pages, and widgets that are published. */
		esc_html( sprintf( __( 'Published: %s', 'enginescript-site-optimizer' ), number_format_i18n( $entry['published'] ) ) )
	);
}

/**
 * Get a name as people know it: a shortcode stands in brackets.
 *
 * @since 2.8.0
 * @param array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string} $entry Entry of the name.
 * @return string Text.
 */
function es_optimizer_content_show_name( array $entry ): string {
	return 'block' === $entry['kind'] ? $entry['name'] : '[' . $entry['name'] . ']';
}

/**
 * Name the plugins and themes whose code has a name: those that register it, or else those that have it in another way.
 *
 * @since 2.8.0
 * @param array<string, int>                                                                                                $found   How sure it is for each plugin or theme, by key.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 * @return string Text.
 */
function es_optimizer_content_list_providers( array $found, array $sources ): string {
	$best  = [] === $found ? 0 : max( $found );
	$names = [];

	foreach ( $sources as $source ) {
		if ( ( $found[ $source['type'] . ':' . $source['slug'] ] ?? -1 ) === $best ) {
			/* translators: %s: Name of a plugin or theme. */
			$names[] = $source['active'] ? $source['name'] : sprintf( __( '%s (not active)', 'enginescript-site-optimizer' ), $source['name'] );
		}
	}

	$names = array_values( array_unique( $names ) );

	if ( [] === $names ) {
		return __( 'No installed plugin or theme', 'enginescript-site-optimizer' );
	}

	return implode( ', ', array_slice( $names, 0, 3 ) ) . ( count( $names ) > 3 ? ', …' : '' );
}

/**
 * Say why it is not certain that a name is left behind.
 *
 * @since 2.8.0
 * @param array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string} $entry   Entry of the name.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>                                                $sources Installed plugins and themes.
 * @return string Text.
 */
function es_optimizer_content_get_doubt( array $entry, array $sources ): string {
	return match ( true ) {
		'no' === $entry['seen'] => __( 'Its text was not on the page that was tested', 'enginescript-site-optimizer' ),
		'word' === $entry['look'] => __( 'A single word in brackets, perhaps normal text', 'enginescript-site-optimizer' ),
		0 === es_optimizer_content_get_level( $entry['found'], es_optimizer_content_get_active( $sources ), true ) => __( 'Not tested: it is on no public page, or the site did not answer', 'enginescript-site-optimizer' ),
		'block' === $entry['kind'] => __( 'Active code has this name, and may add the block only in the editor', 'enginescript-site-optimizer' ),
		default => __( 'Active code has this name, and may add the shortcode only for visitors', 'enginescript-site-optimizer' ),
	};
}

/**
 * Print the places that use a name, with links to edit and to see them.
 *
 * Each place is read again, so the ones that were dealt with since the check are not listed.
 *
 * @since 2.8.0
 * @param array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string} $entry Entry of the name.
 */
function es_optimizer_content_render_places( array $entry ): void {
	$name    = es_optimizer_content_show_name( $entry );
	$places  = array_map( es_optimizer_content_describe_place( ... ), array_filter( $entry['places'], static fn ( string $place ): bool => es_optimizer_content_is_still_there( $entry, $place ) ) );
	$gone    = count( $entry['places'] ) - count( $places );
	$columns = es_optimizer_content_place_columns();

	printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( es_optimizer_content_page_url() ), esc_html__( 'Back to the lists', 'enginescript-site-optimizer' ) );
	/* translators: %s: Shortcode or block. */
	es_optimizer_render_list_title( sprintf( __( 'Places with %s', 'enginescript-site-optimizer' ), $name ) );

	if ( $entry['count'] > count( $entry['places'] ) ) {
		/* translators: 1: Number of places kept, 2: Number of places found. */
		echo '<p>' . esc_html( sprintf( __( 'This list keeps %1$s of the %2$s places found, the published ones first. After you have dealt with these, check again for the others.', 'enginescript-site-optimizer' ), number_format_i18n( count( $entry['places'] ) ), number_format_i18n( $entry['count'] ) ) ) . '</p>';
	}

	if ( $gone > 0 ) {
		/* translators: 1: Number of places, 2: Shortcode or block. */
		echo '<p>' . esc_html( sprintf( _n( '%1$s place does not use %2$s any more, so it is not listed.', '%1$s places do not use %2$s any more, so they are not listed.', $gone, 'enginescript-site-optimizer' ), number_format_i18n( $gone ), $name ) ) . '</p>';
	}

	if ( [] === $places ) {
		return;
	}

	echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';
	es_optimizer_render_list_headings( $columns );
	echo '</tr></thead><tbody>';

	foreach ( $places as $place ) {
		es_optimizer_content_render_place( $place, $columns );
	}

	echo '</tbody></table>';
}

/**
 * Get the column headings of the list of places.
 *
 * @since 2.8.0
 * @return array<string, string> Headings by column ID.
 */
function es_optimizer_content_place_columns(): array {
	return [
		'place'  => __( 'Title', 'enginescript-site-optimizer' ),
		'type'   => __( 'Type', 'enginescript-site-optimizer' ),
		'status' => __( 'Status', 'enginescript-site-optimizer' ),
	];
}

/**
 * Check whether a place still uses a name that WordPress does not know.
 *
 * @since 2.8.0
 * @param array{kind: string, name: string, look: string, sample: string, count: int, published: int, places: array<int, string>, found: array<string, int>, seen: string} $entry Entry of the name.
 * @param string                                                                                                                                                           $place Post ID or widget ID.
 * @return bool Whether it does.
 */
function es_optimizer_content_is_still_there( array $entry, string $place ): bool {
	$post = ctype_digit( $place ) ? get_post( (int) $place ) : null;
	$text = $post instanceof WP_Post && 'trash' !== $post->post_status ? $post->post_content . "\n" . $post->post_excerpt : es_optimizer_content_widget_text( $place );
	$uses = es_optimizer_content_find_names( $text ) ?? [];

	return isset( $uses[ $entry['kind'] . ':' . $entry['name'] ] );
}

/**
 * Describe a place for the list.
 *
 * @since 2.8.0
 * @param string $place Post ID or widget ID.
 * @return array{title: string, type: string, status: string, edit: string, view: string} Texts and addresses; an address is empty when there is none.
 */
function es_optimizer_content_describe_place( string $place ): array {
	$post = ctype_digit( $place ) ? get_post( (int) $place ) : null;

	if ( ! $post instanceof WP_Post ) {
		return [
			'title'  => $place,
			'type'   => __( 'Widget', 'enginescript-site-optimizer' ),
			'status' => __( 'Shown', 'enginescript-site-optimizer' ),
			'edit'   => admin_url( 'widgets.php' ),
			'view'   => '',
		];
	}

	$type   = get_post_type_object( $post->post_type );
	$status = get_post_status_object( $post->post_status );
	$title  = wp_strip_all_tags( $post->post_title );

	return [
		/* translators: %d: Post ID. */
		'title'  => '' !== $title ? $title : sprintf( __( 'Without a title (ID %d)', 'enginescript-site-optimizer' ), $post->ID ),
		'type'   => null === $type ? $post->post_type : es_optimizer_autoload_to_string( $type->labels->singular_name ?? $post->post_type ),
		'status' => null === $status ? $post->post_status : es_optimizer_autoload_to_string( $status->label ),
		'edit'   => es_optimizer_autoload_to_string( get_edit_post_link( $post->ID, 'raw' ) ),
		'view'   => is_post_publicly_viewable( $post ) ? es_optimizer_autoload_to_string( get_permalink( $post->ID ) ) : '',
	];
}

/**
 * Print the row of a place.
 *
 * @since 2.8.0
 * @param array{title: string, type: string, status: string, edit: string, view: string} $place   Place.
 * @param array<string, string>                                                          $columns Column headings by ID.
 */
function es_optimizer_content_render_place( array $place, array $columns ): void {
	$links = [
		[ $place['edit'], __( 'Edit', 'enginescript-site-optimizer' ) ],
		[ $place['view'], __( 'View', 'enginescript-site-optimizer' ) ],
	];
	$texts = [];

	foreach ( $links as [ $url, $text ] ) {
		if ( '' !== $url ) {
			$texts[] = sprintf( '<a href="%1$s">%2$s<span class="screen-reader-text"> %3$s</span></a>', esc_url( $url ), esc_html( $text ), esc_html( $place['title'] ) );
		}
	}

	echo '<tr><td class="column-place column-primary"><strong>' . esc_html( $place['title'] ) . '</strong><br />' . wp_kses_post( implode( ' | ', $texts ) );
	es_optimizer_render_row_toggle();
	echo '</td>';
	es_optimizer_render_list_cells(
		$columns,
		[
			'type'   => $place['type'],
			'status' => $place['status'],
		]
	);
	echo '</tr>';
}
