<?php
/**
 * Options that a removed plugin or theme left behind: finding them among the options that load on
 * every page or that the plugin switched off, saving them as an SQL file, and deleting them.
 *
 * Only an option that no installed code has, that nothing registers, and that no recorded page read
 * can be deleted, and only after its value was downloaded.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Transient that keeps the record of the options an administrator downloaded.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_AUTOLOAD_EXPORT_TRANSIENT = 'es_optimizer_autoload_export';

/**
 * Check whether a removed plugin or theme left an option behind.
 *
 * The code search must have read every file and found the name nowhere. An option is not left behind
 * when WordPress or this plugin uses it, when it is a transient, when code has registered it as a
 * setting, when a recorded page read it, or when it starts like an installed plugin or theme.
 *
 * @since 2.8.0
 * @param string                                                                                                            $name    Option name.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 * @param array{found: array<int, string>, searched: bool}|null                                                             $code    Code search result for the option, if any.
 * @return bool Whether it is left behind.
 */
function es_optimizer_autoload_is_leftover( string $name, array $sources, ?array $code ): bool {
	return es_optimizer_leftovers_is_unfound( $code )
		&& ! str_starts_with( $name, 'es_optimizer_' )
		&& ! in_array( $name, es_optimizer_autoload_get_checked_names(), true )
		&& ! isset( es_optimizer_autoload_get_usage()['options'][ $name ] )
		&& ! isset( get_registered_settings()[ $name ] )
		&& 'orphan' === es_optimizer_autoload_guess_source( $name, $sources, $code )['type'];
}

/**
 * Get the options that a removed plugin or theme left behind: autoloaded ones, and ones the plugin switched off.
 *
 * @since 2.8.0
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 * @return array<int, array{name: string, bytes: int, autoload: string}> Option rows, largest first.
 */
function es_optimizer_autoload_get_leftovers( array $sources ): array {
	$names = [];

	foreach ( es_optimizer_autoload_get_code_results( $sources ) as $name => $code ) {
		if ( es_optimizer_autoload_is_leftover( (string) $name, $sources, $code ) ) {
			$names[] = (string) $name;
		}
	}

	return es_optimizer_autoload_get_deletable_rows( $names );
}

/**
 * Read the rows of options that are loaded on every page or that the plugin switched off.
 *
 * @since 2.8.0
 * @param array<int, string> $names Option names.
 * @return array<int, array{name: string, bytes: int, autoload: string}> Rows of those that exist with exactly this name, largest first.
 */
function es_optimizer_autoload_get_deletable_rows( array $names ): array {
	$loading = es_optimizer_autoload_get_loading_flags();
	$log     = es_optimizer_autoload_get_log();
	$stored  = es_optimizer_autoload_get_flags( $names ) ?? [];
	$rows    = [];

	foreach ( $names as $name ) {
		if ( isset( $stored[ $name ] ) && ( isset( $log[ $name ] ) || in_array( $stored[ $name ]['autoload'], $loading, true ) ) ) {
			$rows[] = [ 'name' => $name ] + $stored[ $name ];
		}
	}

	usort( $rows, static fn ( array $first, array $second ): int => [ $second['bytes'], $first['name'] ] <=> [ $first['bytes'], $second['name'] ] );

	return $rows;
}

/**
 * Get the options that the code search has to look for: every one that is loaded on every page or was switched off, and that needs a guess.
 *
 * @since 2.8.0
 * @return array<int, string> Option names, largest value first.
 */
function es_optimizer_autoload_get_names_to_search(): array {
	$database = es_optimizer_autoload_db();
	$flags    = es_optimizer_autoload_get_loading_flags();

	if ( null === $database || [] === $flags ) {
		return [];
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A live list; the IN list holds placeholders only.
	$names = $database->get_col(
		(string) $database->prepare(
			'SELECT option_name FROM %i WHERE autoload IN (' . implode( ',', array_fill( 0, count( $flags ), '%s' ) ) . ') ORDER BY LENGTH(option_value) DESC, option_name ASC',
			array_merge( [ $database->options ], $flags )
		)
	);
	// phpcs:enable
	$names = array_merge( array_map( es_optimizer_autoload_to_string( ... ), $names ), array_map( strval( ... ), array_keys( es_optimizer_autoload_get_log() ) ) );

	return array_values( array_filter( array_unique( $names ), static fn ( string $name ): bool => null === es_optimizer_autoload_get_fixed_source( $name ) ) );
}

/**
 * Read an option's row as it is stored.
 *
 * @since 2.8.0
 * @param wpdb   $database WordPress database.
 * @param string $name     Option name.
 * @return array{option_name: string, option_value: string, autoload: string}|null Row, or null when there is none with exactly this name or the read failed.
 */
function es_optimizer_autoload_read_option_row( wpdb $database, string $name ): ?array {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored value, not a cached or filtered one, is saved and deleted.
	$row = $database->get_row( (string) $database->prepare( 'SELECT option_name, option_value, autoload FROM %i WHERE option_name = %s', $database->options, $name ), 'ARRAY_A' );

	if ( ! is_array( $row ) || ( $row['option_name'] ?? '' ) !== $name || ! isset( $row['option_value'], $row['autoload'] ) ) {
		return null;
	}

	return [
		'option_name'  => $name,
		'option_value' => es_optimizer_autoload_to_string( $row['option_value'] ),
		'autoload'     => es_optimizer_autoload_to_string( $row['autoload'] ),
	];
}

/**
 * Write the SQL file with some options.
 *
 * @since 2.8.0
 * @param wpdb               $database WordPress database.
 * @param array<int, string> $names    Option names.
 * @return Generator<int, string, mixed, array<array-key, string>|null> Parts of the file; it returns the digest of each option's value, or null when one could not be read.
 */
function es_optimizer_autoload_export_sql( wpdb $database, array $names ): Generator {
	$digests = [];

	yield es_optimizer_leftovers_sql_head( $database, 'options', 'An option that exists again by then is left as it is.' );

	foreach ( $names as $name ) {
		$row = es_optimizer_autoload_read_option_row( $database, $name );

		if ( null === $row ) {
			yield "\n-- Not complete: an option could not be read.\n";

			return null;
		}

		yield es_optimizer_leftovers_sql_insert( $database, 'INSERT IGNORE INTO', $database->options, [ $row ] );

		$digests[ $name ] = hash( 'sha256', $row['option_value'] );
	}

	yield es_optimizer_leftovers_sql_end( count( $digests ) );

	return $digests;
}

/**
 * Delete options that were left behind and downloaded, and take them off the list of switched-off options.
 *
 * @since 2.8.0
 * @param mixed $names Requested option names.
 * @return array{changed: array<int, string>, skipped: array<string, int>, rows: array<int, array{option_name: string, option_value: string, autoload: string}>, log: array<array-key, array{previous: string, time: int, keep?: true, again?: int}>} Names deleted, the number skipped for each reason, and the deleted rows and log entries, to undo the deletion with.
 */
function es_optimizer_autoload_delete_leftovers( mixed $names ): array {
	$request = es_optimizer_autoload_normalize_names( $names );
	$sources = es_optimizer_autoload_get_sources();
	$results = es_optimizer_autoload_get_code_results( $sources );
	$digests = es_optimizer_leftovers_get_record( ES_SITE_OPTIMIZER_AUTOLOAD_EXPORT_TRANSIENT, 'options' )['digests'];
	$listed  = array_column( es_optimizer_autoload_get_deletable_rows( $request['names'] ), 'name' );
	$result  = [
		'changed' => [],
		'skipped' => [],
	];
	$rows    = [];

	es_optimizer_autoload_count_skipped( $result, 'invalid', $request['invalid'] );

	foreach ( $request['names'] as $name ) {
		$deleted = match ( true ) {
			! in_array( $name, $listed, true ) || ! es_optimizer_autoload_is_leftover( $name, $sources, $results[ $name ] ?? null ) => 'not_leftover',
			! isset( $digests[ $name ] ) => 'not_saved',
			default => es_optimizer_autoload_delete_option( $name, $digests[ $name ] ),
		};

		if ( is_string( $deleted ) ) {
			es_optimizer_autoload_count_skipped( $result, $deleted, 1 );
			continue;
		}

		$result['changed'][] = $name;
		$rows[]              = $deleted;
	}

	es_optimizer_history_add( 'autoload_delete', $result['changed'] );

	return $result + [
		'rows' => $rows,
		'log'  => es_optimizer_autoload_forget_logged( $result['changed'] ),
	];
}

/**
 * Delete one option, when its value is still the downloaded one.
 *
 * @since 2.8.0
 * @param string $name     Option name.
 * @param string $expected Digest of the downloaded value.
 * @return array{option_name: string, option_value: string, autoload: string}|string The deleted row, or the reason why the option was skipped: 'changed_since' or 'failed'.
 */
function es_optimizer_autoload_delete_option( string $name, string $expected ): array|string {
	$database = es_optimizer_autoload_db();
	$row      = null === $database ? null : es_optimizer_autoload_read_option_row( $database, $name );

	if ( null === $row ) {
		return 'failed';
	}

	if ( ! hash_equals( $expected, hash( 'sha256', $row['option_value'] ) ) ) {
		return 'changed_since';
	}

	return delete_option( $name ) ? $row : 'failed';
}

/**
 * Take options off the list of switched-off options.
 *
 * @since 2.8.0
 * @param array<int, string> $names Option names.
 * @return array<array-key, array{previous: string, time: int, keep?: true, again?: int}> The entries they had.
 */
function es_optimizer_autoload_forget_logged( array $names ): array {
	$log     = es_optimizer_autoload_get_log();
	$removed = array_intersect_key( $log, array_flip( $names ) );

	if ( [] !== $removed ) {
		es_optimizer_autoload_save_log( array_diff_key( $log, $removed ) );
	}

	return $removed;
}

/**
 * Put deleted options back exactly as they were stored.
 *
 * @since 2.8.0
 * @param array<int, array{option_name: string, option_value: string, autoload: string}> $rows    Deleted rows.
 * @param array<array-key, array{previous: string, time: int, keep?: true, again?: int}> $entries Their entries in the list of switched-off options.
 * @return int Number of options put back.
 */
function es_optimizer_autoload_undelete( array $rows, array $entries ): int {
	$database = es_optimizer_autoload_db();
	$restored = [];

	if ( null === $database ) {
		return 0;
	}

	foreach ( $rows as $row ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- add_option() would run the value through other code's filters and choose its own flag; the caches are cleared below.
		if ( 1 === $database->insert( $database->options, $row, '%s' ) ) {
			$restored[] = $row['option_name'];
		}

		wp_cache_delete( $row['option_name'], 'options' );
	}

	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );

	if ( [] !== $entries ) {
		es_optimizer_autoload_save_log( es_optimizer_autoload_get_log() + $entries );
	}

	es_optimizer_history_add( 'autoload_undelete', $restored );

	return count( $restored );
}

/**
 * Decide what follows on the button that deletes the selected options: the page asks first.
 *
 * Nothing is deleted here. The confirmation posts the action 'delete_confirmed'.
 *
 * @since 2.8.0
 * @param mixed $names Submitted names.
 * @return string|null Null to show the confirmation, or the address that says why no option can be deleted.
 */
function es_optimizer_autoload_before_delete( mixed $names ): ?string {
	if ( [] !== es_optimizer_autoload_select_leftovers( $names ) ) {
		return null;
	}

	$request = es_optimizer_autoload_normalize_names( $names );
	$result  = [
		'changed' => [],
		'skipped' => [],
	];
	es_optimizer_autoload_count_skipped( $result, 'invalid', $request['invalid'] );
	es_optimizer_autoload_count_skipped( $result, 'not_leftover', count( $request['names'] ) );

	return es_optimizer_autoload_get_result_url( 'delete', $result );
}

/**
 * Get the submitted options that can be deleted.
 *
 * @since 2.8.0
 * @param mixed $names Submitted names.
 * @return array<int, array{name: string, bytes: int, autoload: string}> Option rows, largest first.
 */
function es_optimizer_autoload_select_leftovers( mixed $names ): array {
	$sources = es_optimizer_autoload_get_sources();
	$results = es_optimizer_autoload_get_code_results( $sources );
	$names   = array_filter( es_optimizer_autoload_normalize_names( $names )['names'], static fn ( string $name ): bool => es_optimizer_autoload_is_leftover( $name, $sources, $results[ $name ] ?? null ) );

	return es_optimizer_autoload_get_deletable_rows( array_values( $names ) );
}

/**
 * Send the selected options as an SQL file, note what was sent, and end the request.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.ExitExpression") The download must end the request.
 * @param mixed $names Submitted names.
 */
function es_optimizer_autoload_export( mixed $names ): never {
	$database = es_optimizer_autoload_db();
	$names    = array_column( es_optimizer_autoload_select_leftovers( $names ), 'name' );

	if ( null !== $database ) {
		$digests = es_optimizer_leftovers_send( 'site-optimizer-options-' . gmdate( 'Y-m-d-His' ) . '.sql', es_optimizer_autoload_export_sql( $database, $names ) );

		if ( null !== $digests ) {
			es_optimizer_leftovers_save_record( ES_SITE_OPTIMIZER_AUTOLOAD_EXPORT_TRANSIENT, 'options', $digests );
		}
	}

	exit;
}

/**
 * Delete the selected options, check that the site still loads, and put them back if it does not.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether the box was ticked is part of the submitted form.
 * @param mixed $names Submitted names.
 * @param bool  $saved Whether the administrator ticked that the file is saved.
 * @return string|null Address that shows the result, or null to ask again, when the box is not ticked or an option was not downloaded.
 */
function es_optimizer_autoload_delete_and_check( mixed $names, bool $saved ): ?string {
	$record = es_optimizer_leftovers_get_record( ES_SITE_OPTIMIZER_AUTOLOAD_EXPORT_TRANSIENT, 'options' );

	if ( ! $saved || ! es_optimizer_leftovers_are_saved( $record, es_optimizer_autoload_normalize_names( $names )['names'] ) ) {
		return null;
	}

	$result = es_optimizer_autoload_delete_leftovers( $names );
	$check  = [] === $result['changed'] ? 'none' : es_optimizer_autoload_check_site();
	$undone = 'failed' === $check ? es_optimizer_autoload_undelete( $result['rows'], $result['log'] ) : 0;

	return es_optimizer_autoload_get_result_url(
		'delete',
		$result,
		[
			'es_check'  => $check,
			'es_undone' => $undone,
		]
	);
}

/**
 * Read the options whose deletion waits for a confirmation.
 *
 * The form that selects them posts to this page, which answers with the confirmation.
 *
 * @since 2.8.0
 * @return array{rows: array<int, array{name: string, bytes: int, autoload: string}>, refused: bool} The options that can be deleted, and whether a deletion was just refused; no options when the page was reached in another way.
 */
function es_optimizer_autoload_read_selection(): array {
	$selection = [
		'rows'    => [],
		'refused' => false,
	];

	if ( ! es_optimizer_autoload_is_submission() ) {
		return $selection;
	}

	check_admin_referer( 'es_optimizer_autoload' );

	$submission = es_optimizer_autoload_read_submission();

	if ( ! in_array( $submission['action'], [ 'delete', 'delete_confirmed' ], true ) ) {
		return $selection;
	}

	return [
		'rows'    => es_optimizer_autoload_select_leftovers( $submission['names'] ),
		'refused' => 'delete_confirmed' === $submission['action'],
	];
}

/**
 * Print the confirmation that comes before the selected options are deleted.
 *
 * @since 2.8.0
 * @param array{rows: array<int, array{name: string, bytes: int, autoload: string}>, refused: bool} $selection Selection, with at least one option.
 */
function es_optimizer_autoload_render_delete_confirmation( array $selection ): void {
	$names    = array_column( $selection['rows'], 'name' );
	$record   = es_optimizer_leftovers_get_record( ES_SITE_OPTIMIZER_AUTOLOAD_EXPORT_TRANSIENT, 'options' );
	$database = es_optimizer_autoload_db();
	$pages    = es_optimizer_autoload_get_usage()['pages'];
	$columns  = [
		'name'     => __( 'Option', 'enginescript-site-optimizer' ),
		'size'     => __( 'Size', 'enginescript-site-optimizer' ),
		'autoload' => __( 'Autoload setting', 'enginescript-site-optimizer' ),
		'usage'    => __( 'Read on', 'enginescript-site-optimizer' ),
		'newest'   => __( 'Value', 'enginescript-site-optimizer' ),
	];

	/* translators: %s: Number of options. */
	es_optimizer_render_list_title( sprintf( _n( 'Delete %s option?', 'Delete %s options?', count( $names ), 'enginescript-site-optimizer' ), number_format_i18n( count( $names ) ) ) );
	echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';
	es_optimizer_render_list_headings( $columns );
	echo '</tr></thead><tbody>';

	foreach ( $selection['rows'] as $row ) {
		$stored = null === $database ? null : es_optimizer_autoload_read_option_row( $database, $row['name'] );

		echo '<tr>';
		es_optimizer_autoload_render_name_cell( $row['name'] );
		es_optimizer_render_list_cells(
			$columns,
			[
				'size'     => es_optimizer_autoload_format_bytes( $row['bytes'] ),
				'autoload' => $row['autoload'],
				'usage'    => $pages > 0 ? es_optimizer_autoload_usage_label( 0, $pages ) : __( 'Not recorded', 'enginescript-site-optimizer' ),
				'newest'   => mb_substr( $stored['option_value'] ?? '', 0, 100 ),
			]
		);
		echo '</tr>';
	}

	echo '</tbody></table>';
	es_optimizer_leftovers_render_steps(
		[
			'url'    => es_optimizer_autoload_page_url( [ 'view' => 'leftover' ] ),
			'nonce'  => 'es_optimizer_autoload',
			'action' => 'es_optimizer_autoload_action',
			'hidden' => [],
			'list'   => 'option_names',
			'names'  => $names,
		],
		es_optimizer_leftovers_are_saved( $record, $names ) ? $record['time'] : 0,
		$selection['refused']
	);
}

/**
 * Print the list of options that a removed plugin or theme left behind.
 *
 * @since 2.8.0
 * @param array{view: string, paged: int, search: string, find: bool}                                                       $view    View parameters.
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 */
function es_optimizer_autoload_render_leftover_table( array $view, array $sources ): void {
	$rows    = es_optimizer_autoload_get_leftovers( $sources );
	$pages   = max( 1, (int) ceil( count( $rows ) / ES_SITE_OPTIMIZER_AUTOLOAD_PER_PAGE ) );
	$paged   = min( $view['paged'], $pages );
	$shown   = array_slice( $rows, ( $paged - 1 ) * ES_SITE_OPTIMIZER_AUTOLOAD_PER_PAGE, ES_SITE_OPTIMIZER_AUTOLOAD_PER_PAGE );
	$code    = es_optimizer_autoload_get_code_results( $sources );
	$usage   = es_optimizer_autoload_get_usage();
	$columns = es_optimizer_autoload_loaded_columns( $usage );
	$button  = [] === $shown ? '' : __( 'Delete the selected options', 'enginescript-site-optimizer' );

	es_optimizer_leftovers_render_find_form(
		[
			'page'    => 'es-optimizer-settings',
			'tab'     => 'autoload',
			'view'    => 'leftover',
			'es_find' => wp_create_nonce( 'es_optimizer_autoload_find' ),
		],
		count( es_optimizer_leftovers_get_unsearched( es_optimizer_autoload_get_names_to_search(), $code ) )
	);
	es_optimizer_autoload_open_form( 'delete', es_optimizer_autoload_page_url( [ 'view' => 'leftover' ] ), $columns, $button );

	if ( [] === $shown ) {
		es_optimizer_render_empty_row( $columns, __( 'No option is known to be left behind. Search the installed code to find out.', 'enginescript-site-optimizer' ) );
	}

	foreach ( $shown as $index => $row ) {
		es_optimizer_autoload_render_loaded_row( $row, $index, $sources, $code[ $row['name'] ] ?? null, $usage );
	}

	es_optimizer_autoload_close_form( $button, $paged, $pages, count( $rows ), [ 'view' => 'leftover' ], 'secondary' );
}

/**
 * Search the installed code for the next options of the "Left behind" list that have no result yet.
 *
 * @since 2.8.0
 * @param array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}> $sources Installed plugins and themes.
 */
function es_optimizer_autoload_search_next( array $sources ): void {
	$names = es_optimizer_leftovers_get_unsearched( es_optimizer_autoload_get_names_to_search(), es_optimizer_autoload_get_code_results( $sources ) );

	es_optimizer_autoload_render_code_search( array_slice( $names, 0, ES_SITE_OPTIMIZER_AUTOLOAD_MAX_CHANGES ), $sources );
}
