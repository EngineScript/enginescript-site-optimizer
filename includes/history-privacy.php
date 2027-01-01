<?php
/**
 * Personal data in the history: what WordPress's own tools export and erase when a person asks for it.
 *
 * The history keeps the ID of whoever did something, the IDs of accounts that were blocked or marked, and the
 * usernames of accounts that were deleted.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Add the history to the data that WordPress exports for a person.
 *
 * @since 2.8.0
 * @param mixed $exporters Exporters by ID.
 * @return mixed Exporters by ID.
 */
function es_optimizer_history_add_exporter( mixed $exporters ): mixed {
	if ( is_array( $exporters ) ) {
		$exporters['enginescript-site-optimizer'] = [
			'exporter_friendly_name' => __( 'Site Optimizer history', 'enginescript-site-optimizer' ),
			'callback'               => 'es_optimizer_history_export_person',
		];
	}

	return $exporters;
}

/**
 * Add the history to the data that WordPress erases for a person.
 *
 * @since 2.8.0
 * @param mixed $erasers Erasers by ID.
 * @return mixed Erasers by ID.
 */
function es_optimizer_history_add_eraser( mixed $erasers ): mixed {
	if ( is_array( $erasers ) ) {
		$erasers['enginescript-site-optimizer'] = [
			'eraser_friendly_name' => __( 'Site Optimizer history', 'enginescript-site-optimizer' ),
			'callback'             => 'es_optimizer_history_erase_person',
		];
	}

	return $erasers;
}

/**
 * Take a person out of an entry.
 *
 * @since 2.8.0
 * @param array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int} $entry   Entry.
 * @param int                                                                                                                      $user_id ID of the person's account, or 0 without one.
 * @param string                                                                                                                   $email   Email address. An account can have it as its username.
 * @return array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int} Entry without the person; the same one when the person is not in it.
 */
function es_optimizer_history_without_person( array $entry, int $user_id, string $email ): array {
	$entry['user'] = $entry['user'] === $user_id ? 0 : $entry['user'];

	if ( str_starts_with( $entry['action'], 'users_' ) ) {
		$name           = 'users_delete' === $entry['action'] ? $email : (string) $user_id;
		$entry['names'] = array_filter( $entry['names'], static fn ( string $known ): bool => 0 !== strcasecmp( $known, $name ) );
	}

	return $entry;
}

/**
 * Export the entries about a person, for WordPress's tool.
 *
 * It tells what was done and when, and not who else took part.
 *
 * @since 2.8.0
 * @param string $email Email address of the person.
 * @return array{data: array<int, array{group_id: string, group_label: string, item_id: string, data: array<int, array{name: string, value: string}>}>, done: bool} Entries; all of them at once.
 */
function es_optimizer_history_export_person( string $email ): array {
	$user_id = es_optimizer_history_find_person( $email );
	$data    = [];

	foreach ( es_optimizer_history_get_listed() as $number => $entry ) {
		if ( es_optimizer_history_without_person( $entry, $user_id, $email ) === $entry ) {
			continue;
		}

		$data[] = [
			'group_id'    => 'enginescript-site-optimizer',
			'group_label' => __( 'Site Optimizer history', 'enginescript-site-optimizer' ),
			'item_id'     => 'es-optimizer-history-' . $number,
			'data'        => [
				[
					'name'  => __( 'When', 'enginescript-site-optimizer' ),
					'value' => es_optimizer_autoload_format_time( $entry['time'] ),
				],
				[
					'name'  => __( 'What was done', 'enginescript-site-optimizer' ),
					'value' => es_optimizer_history_describe_action( $entry ),
				],
				[
					'name'  => __( 'Part of this person', 'enginescript-site-optimizer' ),
					'value' => $user_id > 0 && $entry['user'] === $user_id ? __( 'Did it', 'enginescript-site-optimizer' ) : __( 'It was done to their account', 'enginescript-site-optimizer' ),
				],
			],
		];
	}

	return [
		'data' => $data,
		'done' => true,
	];
}

/**
 * Take a person out of the history, for WordPress's tool. The entries stay, without the name.
 *
 * @since 2.8.0
 * @param string $email Email address of the person.
 * @return array{items_removed: int, items_retained: bool, messages: array<int, string>, done: bool} Number of entries changed; all of them at once.
 */
function es_optimizer_history_erase_person( string $email ): array {
	$user_id = es_optimizer_history_find_person( $email );
	$entries = es_optimizer_history_get();
	$erased  = array_map( static fn ( array $entry ): array => es_optimizer_history_without_person( $entry, $user_id, $email ), $entries );
	$changed = count( array_filter( array_keys( $entries ), static fn ( int $key ): bool => $entries[ $key ] !== $erased[ $key ] ) );

	if ( $changed > 0 ) {
		es_optimizer_history_save( $erased );
	}

	return [
		'items_removed'  => $changed,
		'items_retained' => false,
		'messages'       => [],
		'done'           => true,
	];
}

/**
 * Find the account with an email address.
 *
 * @since 2.8.0
 * @param string $email Email address.
 * @return int User ID, or 0 when there is none.
 */
function es_optimizer_history_find_person( string $email ): int {
	$user = get_user_by( 'email', $email );

	return $user instanceof WP_User ? $user->ID : 0;
}
