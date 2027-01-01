<?php
/**
 * Keeping autoloaded options off: once an hour, an option that other code has let load on every page
 * again is switched off again, when the administrator asked for that.
 *
 * The check runs from WP-Cron, not when an option is saved. A plugin that switches its option back on
 * with every save can then cause one more write an hour, not one with each of its own.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Hook in the hourly check while an option is kept off, without a database query when none is.
 *
 * @since 2.8.0
 */
function es_optimizer_autoload_init_keep(): void {
	if ( ! isset( wp_load_alloptions()[ ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_OPTION ] ) ) {
		return;
	}

	add_action( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_HOOK, 'es_optimizer_autoload_run_keep' );
	// Scheduling asks other plugins for their schedules, and those may translate the names, which has to wait for init.
	add_action( 'init', 'es_optimizer_autoload_schedule_keep' );
}

/**
 * Schedule the hourly check, unless it is scheduled already.
 *
 * Runs on every request while an option is kept off, so the check also comes back after the plugin
 * was deactivated for a while. WordPress has the schedule in memory, so this costs no query.
 *
 * @since 2.8.0
 */
function es_optimizer_autoload_schedule_keep(): void {
	if ( false === wp_next_scheduled( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_HOOK ) ) {
		wp_schedule_event( time() + 3600, 'hourly', ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_HOOK );
	}
}

/**
 * Stop the hourly check when the plugin is deactivated.
 *
 * After a deactivation for a whole network, the other sites keep the event, which then does nothing.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") WordPress passes this flag to a deactivation callback.
 * @param bool $_network_wide Whether the plugin is deactivated for the whole network.
 */
function es_optimizer_autoload_unschedule_keep( bool $_network_wide = false ): void {
	unset( $_network_wide );
	wp_clear_scheduled_hook( ES_SITE_OPTIMIZER_AUTOLOAD_KEEP_HOOK );
}

/**
 * Run the hourly check.
 *
 * @since 2.8.0
 */
function es_optimizer_autoload_run_keep(): void {
	$kept = array_filter( es_optimizer_autoload_get_log(), static fn ( array $entry ): bool => isset( $entry['keep'] ) );

	es_optimizer_autoload_switch_off_again( array_map( strval( ... ), array_keys( $kept ) ) );
}

/**
 * Switch off the kept options that load on every page again, and count each time in the log.
 *
 * An option that has become locked, or that installed code checks, is left alone.
 *
 * @since 2.8.0
 * @param array<int, string> $names Kept options to look at.
 * @return array<int, string> Options switched off.
 */
function es_optimizer_autoload_switch_off_again( array $names ): array {
	$stored = es_optimizer_autoload_get_flags( $names );

	if ( null === $stored ) {
		return [];
	}

	$result = [
		'changed' => [],
		'skipped' => [],
	];
	$back   = es_optimizer_autoload_get_switch_off_candidates( $names, $stored, $result );

	if ( [] === $back ) {
		return [];
	}

	$switched = array_keys( array_filter( wp_set_option_autoload_values( array_fill_keys( array_keys( $back ), false ) ) ) );

	// An administrator may have changed the log since this request read it.
	wp_cache_delete( ES_SITE_OPTIMIZER_AUTOLOAD_LOG_OPTION, 'options' );
	$log = es_optimizer_autoload_get_log();

	foreach ( $switched as $name ) {
		if ( isset( $log[ $name ]['keep'] ) ) {
			$log[ $name ] = [ 'again' => ( $log[ $name ]['again'] ?? 0 ) + 1 ] + $log[ $name ];
		}
	}

	es_optimizer_autoload_save_log( $log );
	$switched = array_map( strval( ... ), $switched );
	es_optimizer_history_add( 'autoload_again', $switched );

	return $switched;
}

/**
 * Keep logged options off from now on, or stop doing so.
 *
 * An option to keep that loads on every page again is switched off at once.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") The two actions differ only in the value they store.
 * @param mixed $names Requested option names.
 * @param bool  $keep  Whether to keep them off.
 * @return array{changed: array<int, string>, skipped: array<string, int>, again: array<int, string>} Names whose choice was stored, the number skipped for each reason, and the options switched off again.
 */
function es_optimizer_autoload_set_keep( mixed $names, bool $keep ): array {
	$request = es_optimizer_autoload_normalize_names( $names );
	$result  = [
		'changed' => [],
		'skipped' => [],
	];
	$log     = es_optimizer_autoload_get_log();

	es_optimizer_autoload_count_skipped( $result, 'invalid', $request['invalid'] );

	foreach ( $request['names'] as $name ) {
		if ( ! isset( $log[ $name ] ) ) {
			es_optimizer_autoload_count_skipped( $result, 'not_logged', 1 );
			continue;
		}

		if ( isset( $log[ $name ]['keep'] ) === $keep ) {
			es_optimizer_autoload_count_skipped( $result, $keep ? 'already_kept' : 'not_kept', 1 );
			continue;
		}

		$result['changed'][] = $name;

		$entry = $log[ $name ];
		unset( $entry['keep'], $entry['again'] );
		$log[ $name ] = $keep ? $entry + [
			'keep'  => true,
			'again' => 0,
		] : $entry;
	}

	if ( [] !== $result['changed'] && ! es_optimizer_autoload_save_log( $log ) ) {
		es_optimizer_autoload_count_skipped( $result, 'log_failed', 1 );
		$result['changed'] = [];
	}

	es_optimizer_history_add( $keep ? 'autoload_keep_off' : 'autoload_keep_stop', $result['changed'] );

	return $result + [ 'again' => $keep ? es_optimizer_autoload_switch_off_again( $result['changed'] ) : [] ];
}
