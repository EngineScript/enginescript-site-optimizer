<?php
/**
 * History: what this plugin has deleted, blocked, switched, or put back, when, and who did it.
 *
 * Each tool adds an entry once its work is done. An entry has names and a number, never a deleted value, and one that
 * cannot be stored changes nothing for the tool.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Option that keeps the history. It is not loaded on other pages.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_HISTORY_OPTION = 'es_optimizer_history';

/**
 * Most entries that are kept, the newest ones.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_HISTORY_MAX_ENTRIES = 500;

/**
 * Seconds for which an entry is kept: a year.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_HISTORY_SECONDS = 31536000;

/**
 * Most names that an entry keeps. The number counts all of them.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_HISTORY_MAX_NAMES = 25;

/**
 * Most characters of a name.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_HISTORY_MAX_LENGTH = 100;

/**
 * Note each change of the plugin's settings, whichever way they are saved.
 *
 * @since 2.8.0
 */
function es_optimizer_history_init(): void {
	// WordPress has a hook of its own for an option that is stored for the first time.
	add_action( 'add_option_es_optimizer_options', 'es_optimizer_history_note_first_save', 10, 2 );
	add_action( 'update_option_es_optimizer_options', 'es_optimizer_history_note_settings', 10, 2 );
	add_action( 'add_option_' . ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION, 'es_optimizer_history_note_first_save', 10, 2 );
	add_action( 'update_option_' . ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION, 'es_optimizer_history_note_mail_domains', 10, 2 );
}

/**
 * Add an entry to the history.
 *
 * @since 2.8.0
 * @param string                                                                  $action What was done: the key of the tool's page and a verb, such as 'uploads_delete'; see es_optimizer_history_actions().
 * @param array<array-key, string>                                                $names  Names of the items. For accounts that still exist, their IDs.
 * @param array{count?: int, user?: int, way?: string, scope?: string, job?: int} $more   Number of items when not all of them are named, who did it and how when it is not this request, the post type, and the start of a job that runs in several parts and has one entry.
 */
function es_optimizer_history_add( string $action, array $names, array $more = [] ): void {
	$way   = es_optimizer_history_get_way();
	$entry = $more + [
		'time'   => time(),
		// WordPress can run a scheduled task in the request of whoever visits the site, who has nothing to do with it.
		'user'   => 'cron' === $way ? 0 : get_current_user_id(),
		'way'    => $way,
		'action' => $action,
		'count'  => count( $names ),
		'names'  => array_map( es_optimizer_history_shorten( ... ), array_slice( array_values( $names ), 0, ES_SITE_OPTIMIZER_HISTORY_MAX_NAMES ) ),
		'scope'  => '',
		'job'    => 0,
	];

	if ( $entry['count'] < 1 ) {
		return;
	}

	// Another request may have added an entry since this one has read the options.
	wp_cache_delete( ES_SITE_OPTIMIZER_HISTORY_OPTION, 'options' );

	$entries   = array_filter( es_optimizer_history_get(), static fn ( array $old ): bool => 0 === $entry['job'] || $old['job'] !== $entry['job'] );
	$entries[] = $entry;

	es_optimizer_history_save( $entries );
}

/**
 * Store the history, without its oldest entries when there are too many.
 *
 * @since 2.8.0
 * @param array<int, array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int}> $entries Entries, the oldest first.
 */
function es_optimizer_history_save( array $entries ): void {
	update_option( ES_SITE_OPTIMIZER_HISTORY_OPTION, array_slice( $entries, -ES_SITE_OPTIMIZER_HISTORY_MAX_ENTRIES ), false );
}

/**
 * Read the history.
 *
 * @since 2.8.0
 * @return array<int, array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int}> Entries of the last year, the oldest first.
 */
function es_optimizer_history_get(): array {
	$entries = array_map( es_optimizer_history_read_entry( ... ), array_filter( es_optimizer_history_to_array( get_option( ES_SITE_OPTIMIZER_HISTORY_OPTION ) ), is_array( ... ) ) );
	$oldest  = time() - ES_SITE_OPTIMIZER_HISTORY_SECONDS;

	return array_values( array_filter( $entries, static fn ( array $entry ): bool => $entry['time'] > $oldest ) );
}

/**
 * Read a stored entry.
 *
 * @since 2.8.0
 * @param array<array-key, mixed> $entry Entry as it is stored.
 * @return array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int} Entry.
 */
function es_optimizer_history_read_entry( array $entry ): array {
	return [
		'time'   => es_optimizer_autoload_to_int( $entry['time'] ?? 0 ),
		'user'   => es_optimizer_autoload_to_int( $entry['user'] ?? 0 ),
		'way'    => es_optimizer_autoload_to_string( $entry['way'] ?? '' ),
		'action' => es_optimizer_autoload_to_string( $entry['action'] ?? '' ),
		'count'  => es_optimizer_autoload_to_int( $entry['count'] ?? 0 ),
		'names'  => array_values( array_filter( es_optimizer_history_to_array( $entry['names'] ?? null ), is_string( ... ) ) ),
		'scope'  => es_optimizer_autoload_to_string( $entry['scope'] ?? '' ),
		'job'    => es_optimizer_autoload_to_int( $entry['job'] ?? 0 ),
	];
}

/**
 * Get an array from a stored value.
 *
 * @since 2.8.0
 * @param mixed $value Value.
 * @return array<array-key, mixed> The value, or an empty array when it is none.
 */
function es_optimizer_history_to_array( mixed $value ): array {
	return is_array( $value ) ? $value : [];
}

/**
 * Find out how this request came about.
 *
 * @since 2.8.0
 * @return string 'cli' for WP-CLI, 'cron' for a scheduled task, or 'page'.
 */
function es_optimizer_history_get_way(): string {
	return match ( true ) {
		'' !== es_optimizer_autoload_constant( 'WP_CLI' ) => 'cli',
		wp_doing_cron() => 'cron',
		default => 'page',
	};
}

/**
 * Shorten a long name in its middle, because names and paths often differ at the end.
 *
 * @since 2.8.0
 * @param string $name Name.
 * @return string Name, at most 100 characters long.
 */
function es_optimizer_history_shorten( string $name ): string {
	$name = wp_check_invalid_utf8( $name, true );
	$half = intdiv( ES_SITE_OPTIMIZER_HISTORY_MAX_LENGTH, 2 );

	return mb_strlen( $name ) > ES_SITE_OPTIMIZER_HISTORY_MAX_LENGTH ? mb_substr( $name, 0, $half ) . '…' . mb_substr( $name, 1 - $half ) : $name;
}

/**
 * Note the settings that differ from the defaults when they are stored for the first time.
 *
 * @since 2.8.0
 * @param mixed $option  Name of the option.
 * @param mixed $current Its value.
 */
function es_optimizer_history_note_first_save( mixed $option, mixed $current ): void {
	$note = ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION === $option ? es_optimizer_history_note_mail_domains( ... ) : es_optimizer_history_note_settings( ... );
	$note( [], $current );
}

/**
 * Note which settings were switched on, switched off, or changed.
 *
 * @since 2.8.0
 * @param mixed $old     Settings before.
 * @param mixed $current Settings now.
 */
function es_optimizer_history_note_settings( mixed $old, mixed $current ): void {
	$defaults = es_optimizer_get_default_options();
	$switches = es_optimizer_get_boolean_option_keys();
	$changed  = array_diff_assoc( es_optimizer_normalize_stored_options( $current, $defaults ), es_optimizer_normalize_stored_options( $old, $defaults ) );
	$switched = array_intersect_key( $changed, array_flip( $switches ) );

	es_optimizer_history_add( 'settings_on', array_keys( array_filter( $switched ) ) );
	es_optimizer_history_add( 'settings_off', array_keys( array_diff_key( $switched, array_filter( $switched ) ) ) );
	es_optimizer_history_add( 'settings_lists', array_keys( array_diff_key( $changed, $switched ) ) );
}

/**
 * Note that the list of mail domains that count as normal was changed.
 *
 * @since 2.8.0
 * @param mixed $old     List before.
 * @param mixed $current List now.
 */
function es_optimizer_history_note_mail_domains( mixed $old, mixed $current ): void {
	// The name of this setting in an exported file.
	es_optimizer_history_add( 'settings_lists', $old === $current ? [] : [ 'normal_mail_domains' ] );
}
