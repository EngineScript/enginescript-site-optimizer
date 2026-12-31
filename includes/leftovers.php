<?php
/**
 * What the Autoloaded Options and Post Meta pages share to delete what a removed plugin or theme left
 * behind: which names no installed code has, the SQL file that can put the values back, the record of
 * what was downloaded, and the steps that come before a deletion.
 *
 * Nothing is deleted that was not downloaded first. The record holds a digest of each name's values, so
 * a value that changed after the download is not deleted either.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Seconds in which downloaded values can be deleted without a new download.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_LEFTOVERS_SECONDS = 86400;

/**
 * Bytes of values that one read, and one statement of the SQL file, holds at most, unless one value alone is larger.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_LEFTOVERS_BATCH_BYTES = 1048576;

/**
 * Check whether the code search read every file and found a name nowhere.
 *
 * @since 2.8.0
 * @param array{found: array<int, string>, searched: bool}|null $code Code search result for the name, if any.
 * @return bool Whether no installed code has the name.
 */
function es_optimizer_leftovers_is_unfound( ?array $code ): bool {
	return null !== $code && $code['searched'] && [] === $code['found'];
}

/**
 * Get the names that the code search has not looked for yet. It leaves out names of fewer than four characters.
 *
 * @since 2.8.0
 * @param array<int, string>                                                 $names Names.
 * @param array<array-key, array{found: array<int, string>, searched: bool}> $code  Kept code search results.
 * @return array<int, string> Names without a result, in their order.
 */
function es_optimizer_leftovers_get_unsearched( array $names, array $code ): array {
	return array_values( array_filter( $names, static fn ( string $name ): bool => strlen( $name ) >= 4 && ! ( $code[ $name ]['searched'] ?? false ) ) );
}

/**
 * Keep a record of the values that the current administrator downloaded.
 *
 * @since 2.8.0
 * @param string                   $transient Transient to keep it in.
 * @param string                   $scope     What the names belong to, such as a post type.
 * @param array<array-key, string> $digests   Digest of the values by name.
 * @return bool Whether the record was kept.
 */
function es_optimizer_leftovers_save_record( string $transient, string $scope, array $digests ): bool {
	return set_transient(
		$transient,
		[
			'user'    => get_current_user_id(),
			'scope'   => $scope,
			'time'    => time(),
			'digests' => $digests,
		],
		ES_SITE_OPTIMIZER_LEFTOVERS_SECONDS
	);
}

/**
 * Read the record of the values that the current administrator downloaded.
 *
 * @since 2.8.0
 * @param string $transient Transient that keeps it.
 * @param string $scope     What the names belong to, such as a post type.
 * @return array{time: int, digests: array<array-key, string>} Time of the download and digests by name; 0 and none without a record of this administrator for this scope.
 */
function es_optimizer_leftovers_get_record( string $transient, string $scope ): array {
	$kept = get_transient( $transient );

	if ( ! is_array( $kept ) || get_current_user_id() !== ( $kept['user'] ?? 0 ) || ( $kept['scope'] ?? null ) !== $scope || ! is_array( $kept['digests'] ?? null ) ) {
		return [
			'time'    => 0,
			'digests' => [],
		];
	}

	return [
		'time'    => es_optimizer_autoload_to_int( $kept['time'] ?? 0 ),
		'digests' => array_filter( $kept['digests'], is_string( ... ) ),
	];
}

/**
 * Check whether the values of every name were downloaded.
 *
 * @since 2.8.0
 * @param array{time: int, digests: array<array-key, string>} $record Record of the download.
 * @param array<int, string>                                  $names  Names.
 * @return bool Whether they were.
 */
function es_optimizer_leftovers_are_saved( array $record, array $names ): bool {
	return [] === array_filter( $names, static fn ( string $name ): bool => ! isset( $record['digests'][ $name ] ) );
}

/**
 * Write a value for the SQL file.
 *
 * @since 2.8.0
 * @param wpdb            $database WordPress database.
 * @param int|string|null $value    Value.
 * @return string Quoted text, a number, or NULL.
 */
function es_optimizer_leftovers_sql_value( wpdb $database, int|string|null $value ): string {
	if ( is_string( $value ) ) {
		// WordPress puts a placeholder in place of each percent sign, which only its own queries turn back.
		return $database->remove_placeholder_escape( (string) $database->prepare( '%s', $value ) );
	}

	return null === $value ? 'NULL' : (string) $value;
}

/**
 * Write one statement of the SQL file.
 *
 * @since 2.8.0
 * @param wpdb                                       $database WordPress database.
 * @param string                                     $insert   'INSERT INTO' or 'INSERT IGNORE INTO'.
 * @param string                                     $table    Table.
 * @param array<int, array<string, int|string|null>> $rows     Rows, at least one, each with the same columns.
 * @return string Statement, one row per line.
 */
function es_optimizer_leftovers_sql_insert( wpdb $database, string $insert, string $table, array $rows ): string {
	$lines = [];

	foreach ( $rows as $row ) {
		$lines[] = '(' . implode( ', ', array_map( static fn ( int|string|null $value ): string => es_optimizer_leftovers_sql_value( $database, $value ), $row ) ) . ')';
	}

	return $insert . ' `' . $table . '` (`' . implode( '`, `', array_keys( $rows[0] ?? [] ) ) . "`) VALUES\n" . implode( ",\n", $lines ) . ";\n";
}

/**
 * Write the start of the SQL file: what it is, how to use it, and the character set of its text.
 *
 * @since 2.8.0
 * @param wpdb   $database WordPress database.
 * @param string $subject  What the file holds, in one line.
 * @param string $note     What importing it does, in one line.
 * @return string Comments and a SET NAMES statement.
 */
function es_optimizer_leftovers_sql_head( wpdb $database, string $subject, string $note ): string {
	$charset = (string) preg_replace( '/[^a-z0-9_]/i', '', es_optimizer_autoload_to_string( $database->charset ) );
	$lines   = [
		'-- EngineScript Site Optimizer: ' . $subject,
		'-- Site: ' . str_replace( [ "\r", "\n" ], ' ', home_url( '/' ) ),
		'-- Saved: ' . gmdate( 'Y-m-d H:i:s' ) . ' UTC',
		'-- To put the values back, import this file into the database of this site, for example with "wp db import".',
		'-- ' . $note,
		'-- With an object cache, such as Redis, clear it afterwards: "wp cache flush".',
		'',
		'SET NAMES ' . ( '' !== $charset ? $charset : 'utf8mb4' ) . ';',
	];

	return implode( "\n", $lines ) . "\n\n";
}

/**
 * Write the last line of the SQL file. A file without it was cut short.
 *
 * @since 2.8.0
 * @param int $count Number of values in the file.
 * @return string Comment.
 */
function es_optimizer_leftovers_sql_end( int $count ): string {
	return "\n-- Complete: {$count} " . ( 1 === $count ? 'value' : 'values' ) . ".\n";
}

/**
 * Send an SQL file as a download, part by part.
 *
 * @since 2.8.0
 * @param string                                                       $file File name.
 * @param Generator<int, string, mixed, array<array-key, string>|null> $sql  Parts of the file; it returns the digests, or null when the values could not be read to the end.
 * @return array<array-key, string>|null Digest of the values by name, or null when the file is not complete.
 */
function es_optimizer_leftovers_send( string $file, Generator $sql ): ?array {
	// Anything that other code printed before does not belong in the file.
	while ( ob_get_level() > 0 ) {
		if ( ! ob_end_clean() ) {
			break;
		}
	}

	nocache_headers();
	header( 'Content-Type: application/sql; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $file . '"' );
	header( 'X-Content-Type-Options: nosniff' );

	foreach ( $sql as $part ) {
		echo $part; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- An SQL file, sent as a download, not as a page; its values are quoted for the database.
		flush();
	}

	// PHP stops the request when the browser has gone away, unless the server is set to ignore that.
	return connection_aborted() ? null : $sql->getReturn();
}

/**
 * Print the search for names that installed code may have, in a list of what is left behind.
 *
 * @since 2.8.0
 * @param array<string, string> $fields     Hidden fields that lead back to the list, with the nonce of the search.
 * @param int                   $unsearched Number of names not searched for yet.
 */
function es_optimizer_leftovers_render_find_form( array $fields, int $unsearched ): void {
	echo '<p>' . esc_html__( 'This list shows the names that the search found in no installed code: not in WordPress, not in a plugin or theme, whether active or not. Names that WordPress, WooCommerce, or this plugin uses are never listed, and neither are names that start like an installed plugin or theme.', 'enginescript-site-optimizer' ) . '</p>';

	if ( $unsearched < 1 ) {
		echo '<p>' . esc_html__( 'Every name has been searched for. The results are kept for a day, or until a plugin or theme is added, removed, or updated.', 'enginescript-site-optimizer' ) . '</p>';

		return;
	}

	echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '">';

	foreach ( $fields as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
	}

	echo '<p>';
	/* translators: %s: Number of names, at most 100. */
	submit_button( sprintf( _n( 'Search installed plugins and themes for the next %s name', 'Search installed plugins and themes for the next %s names', min( $unsearched, ES_SITE_OPTIMIZER_AUTOLOAD_MAX_CHANGES ), 'enginescript-site-optimizer' ), number_format_i18n( min( $unsearched, ES_SITE_OPTIMIZER_AUTOLOAD_MAX_CHANGES ) ) ), 'secondary', '', false );
	echo ' <span class="description">';
	/* translators: %s: Number of names. */
	echo esc_html( sprintf( _n( '%s name has not been searched for yet.', '%s names have not been searched for yet.', $unsearched, 'enginescript-site-optimizer' ), number_format_i18n( $unsearched ) ) );
	echo ' ' . esc_html__( 'Each search reads the PHP files for up to 20 seconds.', 'enginescript-site-optimizer' ) . '</span></p></form>';
}

/**
 * Print the two steps of a deletion: download the values, then delete them.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether the last attempt was refused is a fact to show, not a mode.
 * @param array{url: string, nonce: string, action: string, hidden: array<string, string>, list: string, names: array<int, string>} $form    Address, nonce action, name of the action field, other hidden fields, name of the list field, and the names.
 * @param int                                                                                                                       $saved   Time at which all the values were downloaded, or 0.
 * @param bool                                                                                                                      $refused Whether a deletion was just refused.
 */
function es_optimizer_leftovers_render_steps( array $form, int $saved, bool $refused ): void {
	if ( $refused ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Nothing was deleted. Download the values first, then tick the box and delete them.', 'enginescript-site-optimizer' ) . '</p></div>';
	}

	echo '<p>' . esc_html__( 'The search reads the PHP files of WordPress, the plugins, and the themes. It cannot see a name that only a page builder\'s settings, a script, or another system that reads the database uses.', 'enginescript-site-optimizer' ) . '</p>';
	echo '<h3>' . esc_html__( '1. Download the values', 'enginescript-site-optimizer' ) . '</h3>';
	echo '<p>' . esc_html__( 'The download is an SQL file. Importing it into this site\'s database puts the values back. It can contain private data, so keep it in a safe place.', 'enginescript-site-optimizer' ) . '</p>';

	if ( $saved > 0 ) {
		/* translators: %s: Date and time. */
		echo '<p><strong>' . esc_html( sprintf( __( 'You downloaded these values on %s.', 'enginescript-site-optimizer' ), es_optimizer_autoload_format_time( $saved ) ) ) . '</strong></p>';
	}

	es_optimizer_leftovers_open_form( $form, 'delete_export' );
	submit_button( __( 'Download the values', 'enginescript-site-optimizer' ), 'primary', '', false );
	echo '</form>';
	echo '<h3>' . esc_html__( '2. Delete them', 'enginescript-site-optimizer' ) . '</h3>';
	es_optimizer_leftovers_open_form( $form, 'delete_confirmed' );
	echo '<p><input id="es-optimizer-confirm-saved" type="checkbox" name="confirm_saved" value="1" required /> ';
	echo '<label for="es-optimizer-confirm-saved">' . esc_html__( 'I have saved the downloaded file.', 'enginescript-site-optimizer' ) . '</label></p><p>';
	submit_button( __( 'Delete the values permanently', 'enginescript-site-optimizer' ), 'secondary', '', false );
	printf( ' <a href="%1$s" class="button">%2$s</a></p></form>', esc_url( $form['url'] ), esc_html__( 'Cancel', 'enginescript-site-optimizer' ) );
}

/**
 * Print the opening of a form that posts the selected names with an action.
 *
 * @since 2.8.0
 * @param array{url: string, nonce: string, action: string, hidden: array<string, string>, list: string, names: array<int, string>} $form   Parts of the form, as in es_optimizer_leftovers_render_steps().
 * @param string                                                                                                                    $action Action.
 */
function es_optimizer_leftovers_open_form( array $form, string $action ): void {
	echo '<form method="post" action="' . esc_url( $form['url'] ) . '">'; /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */
	wp_nonce_field( $form['nonce'] );

	foreach ( [ $form['action'] => $action ] + $form['hidden'] as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
	}

	foreach ( $form['names'] as $name ) {
		// esc_attr() leaves an entity in the name as it is, and the form would then submit another name.
		echo '<input type="hidden" name="' . esc_attr( $form['list'] ) . '[]" value="' . esc_textarea( $name ) . '" />'; /* nosemgrep: php.lang.security.injection.echoed-request.echoed-request */
	}
}
