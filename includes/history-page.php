<?php
/**
 * The History page, beside the Overview: a list of what was done with this plugin. It only reads.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Entries on a page of the list.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_HISTORY_PER_PAGE = 50;

/**
 * Get the address of the page.
 *
 * @since 2.8.0
 * @return string Address.
 */
function es_optimizer_history_page_url(): string {
	return admin_url( 'options-general.php?page=es-optimizer-settings&tab=history' );
}

/**
 * Get the help text of the page: what it does, its effect, and its performance.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_history_get_help(): array {
	return [
		'summary'     => __( 'See what was deleted, blocked, or changed with this plugin, when, and who did it.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Lists what was done on the pages of this plugin, with its WP-CLI commands, and by its scheduled checks. It has names and numbers, never the deleted contents, so nothing can be restored from it. What is done elsewhere in WordPress, or with other plugins, is not here.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'None: this page only reads. The history is deleted when you uninstall the plugin.', 'enginescript-site-optimizer' ),
		'performance' => __( 'Visitors do not wait for it. The newest 500 entries are kept, for a year at most, and they are not loaded on other pages.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Get what each entry says, with the number of items in place of %s.
 *
 * The first part of a key is the key of the tool's page; settings have none.
 *
 * @since 2.8.0
 * @return array<string, array{singular: literal-string, plural: literal-string, context: literal-string|null, domain: literal-string|null, ...}> Texts for one item and for several, by action, as translate_nooped_plural() takes them.
 */
function es_optimizer_history_actions(): array {
	return [
		/* translators: %s: Number of options. */
		'autoload_switch_off' => _n_noop( 'Stopped %s option from loading on every page', 'Stopped %s options from loading on every page', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of options. */
		'autoload_switch_on'  => _n_noop( 'Let %s option load on every page again', 'Let %s options load on every page again', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of options. */
		'autoload_again'      => _n_noop( 'Switched off %s option again that other code had let load on every page', 'Switched off %s options again that other code had let load on every page', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of options. */
		'autoload_keep_off'   => _n_noop( 'Chose to keep %s option off', 'Chose to keep %s options off', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of options. */
		'autoload_keep_stop'  => _n_noop( 'Chose to no longer keep %s option off', 'Chose to no longer keep %s options off', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of options. */
		'autoload_delete'     => _n_noop( 'Deleted %s left-behind option', 'Deleted %s left-behind options', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of options. */
		'autoload_undelete'   => _n_noop( 'Put back %s deleted option, because the site answered with an error without it', 'Put back %s deleted options, because the site answered with an error without them', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of meta keys. */
		'postmeta_block'      => _n_noop( 'Blocked %s meta key', 'Blocked %s meta keys', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of meta keys. */
		'postmeta_unblock'    => _n_noop( 'Unblocked %s meta key', 'Unblocked %s meta keys', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of meta keys. */
		'postmeta_delete'     => _n_noop( 'Deleted %s left-behind meta key and its values', 'Deleted %s left-behind meta keys and their values', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of files. */
		'uploads_delete'      => _n_noop( 'Deleted %s file from the uploads folder', 'Deleted %s files from the uploads folder', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of files. */
		'corefiles_delete'    => _n_noop( 'Deleted %s file that is not part of WordPress', 'Deleted %s files that are not part of WordPress', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of files. */
		'exposed_delete'      => _n_noop( 'Deleted %s private file', 'Deleted %s private files', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of coupons. */
		'coupons_trash'       => _n_noop( 'Moved %s coupon to the Trash', 'Moved %s coupons to the Trash', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of coupons. */
		'coupons_delete'      => _n_noop( 'Deleted %s coupon', 'Deleted %s coupons', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of users. */
		'users_block'         => _n_noop( 'Blocked %s user', 'Blocked %s users', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of users. */
		'users_unblock'       => _n_noop( 'Unblocked %s user', 'Unblocked %s users', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of users. */
		'users_real'          => _n_noop( 'Marked %s user as real', 'Marked %s users as real', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of users. */
		'users_unreal'        => _n_noop( 'Removed the mark as real from %s user', 'Removed the mark as real from %s users', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of users. */
		'users_delete'        => _n_noop( 'Deleted %s user', 'Deleted %s users', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of settings. */
		'settings_on'         => _n_noop( 'Switched on %s setting', 'Switched on %s settings', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of settings. */
		'settings_off'        => _n_noop( 'Switched off %s setting', 'Switched off %s settings', 'enginescript-site-optimizer' ),
		/* translators: %s: Number of lists. */
		'settings_lists'      => _n_noop( 'Changed %s list of domains', 'Changed %s lists of domains', 'enginescript-site-optimizer' ),
	];
}

/**
 * Get the entries that this version of the plugin can name.
 *
 * @since 2.8.0
 * @return array<int, array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int}> Entries, the newest first.
 */
function es_optimizer_history_get_listed(): array {
	$actions = es_optimizer_history_actions();

	return array_filter( array_reverse( es_optimizer_history_get() ), static fn ( array $entry ): bool => isset( $actions[ $entry['action'] ] ) );
}

/**
 * Render the History page.
 *
 * The settings page checks the capability before it prints any page.
 *
 * @since 2.8.0
 */
function es_optimizer_history_render_tab(): void {
	$entries = es_optimizer_history_get_listed();

	es_optimizer_render_tab_help( __( 'History', 'enginescript-site-optimizer' ), es_optimizer_history_get_help() );

	if ( [] === $entries ) {
		echo '<p>' . esc_html__( 'Nothing is recorded yet. An entry is added each time a tool of this plugin deletes, blocks, or switches something, and when its settings change.', 'enginescript-site-optimizer' ) . '</p>';

		return;
	}

	$columns = es_optimizer_history_columns();
	$tools   = es_optimizer_get_settings_pages();
	$pages   = (int) ceil( count( $entries ) / ES_SITE_OPTIMIZER_HISTORY_PER_PAGE );
	$paged   = min( max( 1, es_optimizer_autoload_query_int( 'paged' ) ?? 1 ), $pages );
	$shown   = array_slice( $entries, ( $paged - 1 ) * ES_SITE_OPTIMIZER_HISTORY_PER_PAGE, ES_SITE_OPTIMIZER_HISTORY_PER_PAGE );

	// Reads all the accounts of this page of the list with one query.
	cache_users( es_optimizer_history_collect_users( $shown ) );
	es_optimizer_render_list_title( __( 'What was done with this plugin', 'enginescript-site-optimizer' ) );
	echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';
	es_optimizer_render_list_headings( $columns );
	echo '</tr></thead><tbody>';

	foreach ( $shown as $entry ) {
		es_optimizer_history_render_row( $columns, $entry, $tools[ (string) strstr( $entry['action'], '_', true ) ] ?? null );
	}

	echo '</tbody></table>';
	es_optimizer_render_page_links( es_optimizer_history_page_url(), $paged, $pages );
}

/**
 * Get the column headings of the list.
 *
 * @since 2.8.0
 * @return array<string, string> Headings by column ID.
 */
function es_optimizer_history_columns(): array {
	return [
		'done'  => __( 'What was done', 'enginescript-site-optimizer' ),
		'items' => __( 'Names', 'enginescript-site-optimizer' ),
		'time'  => __( 'When', 'enginescript-site-optimizer' ),
		'who'   => __( 'Who', 'enginescript-site-optimizer' ),
	];
}

/**
 * Print the row of an entry.
 *
 * @since 2.8.0
 * @param array<string, string>                                                                                                    $columns Column headings by ID.
 * @param array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int} $entry   Entry.
 * @param array{tab: string, label: string, url: string, render: Closure(): void}|null                                             $tool    Page of the tool, or null for settings, and for a tool that this site or person does not have.
 */
function es_optimizer_history_render_row( array $columns, array $entry, ?array $tool ): void {
	echo '<tr><td class="column-done column-primary"><strong>' . esc_html( es_optimizer_history_describe_action( $entry ) ) . '</strong>';

	if ( '' !== $entry['scope'] ) {
		/* translators: %s: Name of a post type, such as "Products". */
		echo '<br />' . esc_html( sprintf( __( 'Post type: %s', 'enginescript-site-optimizer' ), es_optimizer_meta_post_types()[ $entry['scope'] ] ?? $entry['scope'] ) );
	}

	if ( null !== $tool ) {
		printf( '<br /><a href="%1$s">%2$s</a>', esc_url( $tool['url'] ), esc_html( $tool['label'] ) );
	}

	es_optimizer_render_row_toggle();
	echo '</td>';
	es_optimizer_render_list_cells(
		$columns,
		[
			'items' => es_optimizer_history_describe_items( $entry ),
			'time'  => es_optimizer_autoload_format_time( $entry['time'] ),
			'who'   => es_optimizer_history_describe_who( $entry ),
		]
	);
	echo '</tr>';
}

/**
 * Say what an entry is about, with the number of items.
 *
 * @since 2.8.0
 * @param array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int} $entry Entry with an action that is known.
 * @return string Text.
 */
function es_optimizer_history_describe_action( array $entry ): string {
	return sprintf( translate_nooped_plural( es_optimizer_history_actions()[ $entry['action'] ], $entry['count'], 'enginescript-site-optimizer' ), number_format_i18n( $entry['count'] ) );
}

/**
 * List the names of the items.
 *
 * @since 2.8.0
 * @param array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int} $entry Entry.
 * @return string Names, and how many more there were.
 */
function es_optimizer_history_describe_items( array $entry ): string {
	$names = match ( true ) {
		! es_optimizer_history_may_see_names( $entry['action'] ) => [],
		str_starts_with( $entry['action'], 'users_' ) && 'users_delete' !== $entry['action'] => array_map( static fn ( string $user_id ): string => es_optimizer_history_name_user( (int) $user_id ), $entry['names'] ),
		str_starts_with( $entry['action'], 'settings_' ) => array_map( es_optimizer_history_name_setting( ... ), $entry['names'] ),
		default => $entry['names'],
	};
	$more = $entry['count'] - count( $names );
	$list = implode( ', ', $names );

	if ( $more < 1 ) {
		return $list;
	}

	if ( [] === $names ) {
		return 0 === $entry['job'] ? __( 'Names are not shown', 'enginescript-site-optimizer' ) : __( 'All that matched the filter', 'enginescript-site-optimizer' );
	}

	/* translators: 1: Names, separated by commas, 2: Number of further ones. */
	return sprintf( _n( '%1$s, and %2$s more', '%1$s, and %2$s more', $more, 'enginescript-site-optimizer' ), $list, number_format_i18n( $more ) );
}

/**
 * Check whether this person may see the names of the items.
 *
 * On a network the tools for files are for network administrators, and so are the names of the files they have deleted.
 *
 * @since 2.8.0
 * @param string $action Action.
 * @return bool Whether the names may be shown.
 */
function es_optimizer_history_may_see_names( string $action ): bool {
	return match ( $action ) {
		'uploads_delete', 'corefiles_delete', 'exposed_delete' => es_optimizer_uploads_available(),
		'users_delete' => current_user_can( 'list_users' ),
		default => true,
	};
}

/**
 * Say who did it, and how.
 *
 * @since 2.8.0
 * @param array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int} $entry Entry.
 * @return string Text.
 */
function es_optimizer_history_describe_who( array $entry ): string {
	if ( $entry['user'] < 1 ) {
		return match ( $entry['way'] ) {
			'cli' => __( 'WP-CLI', 'enginescript-site-optimizer' ),
			'cron' => __( 'A scheduled check', 'enginescript-site-optimizer' ),
			default => __( 'Unknown', 'enginescript-site-optimizer' ),
		};
	}

	$name = es_optimizer_history_name_user( $entry['user'] );

	return match ( $entry['way'] ) {
		/* translators: %s: Username. */
		'cli' => sprintf( __( '%s, with WP-CLI', 'enginescript-site-optimizer' ), $name ),
		/* translators: %s: Username. */
		'background' => sprintf( __( '%s, in the background', 'enginescript-site-optimizer' ), $name ),
		default => $name,
	};
}

/**
 * Get the username of an account, for whoever may see it.
 *
 * @since 2.8.0
 * @param int $user_id User ID.
 * @return string Username, or the ID of an account that is gone, or that this person may not see.
 */
function es_optimizer_history_name_user( int $user_id ): string {
	$user = get_userdata( $user_id );

	return match ( true ) {
		/* translators: %d: User ID. */
		! $user instanceof WP_User => sprintf( __( 'Deleted user (ID %d)', 'enginescript-site-optimizer' ), $user_id ),
		get_current_user_id() === $user_id, current_user_can( 'list_users' ) => $user->user_login,
		/* translators: %d: User ID. */
		default => sprintf( __( 'User with the ID %d', 'enginescript-site-optimizer' ), $user_id ),
	};
}

/**
 * Get the title of a setting.
 *
 * @since 2.8.0
 * @param string $name Name of the setting in an exported file.
 * @return string Title, or the name of a setting that this version does not have.
 */
function es_optimizer_history_name_setting( string $name ): string {
	$title = es_optimizer_transfer_title( $name );

	return '' === $title ? $name : $title;
}

/**
 * Collect the accounts that some entries show.
 *
 * @since 2.8.0
 * @param array<int, array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int}> $entries Entries.
 * @return array<int, int> User IDs, each once.
 */
function es_optimizer_history_collect_users( array $entries ): array {
	$ids = array_column( $entries, 'user' );

	foreach ( $entries as $entry ) {
		if ( str_starts_with( $entry['action'], 'users_' ) && 'users_delete' !== $entry['action'] ) {
			array_push( $ids, ...array_map( intval( ... ), $entry['names'] ) );
		}
	}

	return array_values( array_unique( array_filter( $ids ) ) );
}
