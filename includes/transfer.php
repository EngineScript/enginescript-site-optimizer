<?php
/**
 * Copying the settings to another site: building the file, reading one, and saving what it holds.
 *
 * The page on Settings > Site Optimizer and the WP-CLI command share this code. Nothing here reads a request.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Most bytes of a settings file. Full domain lists take about half of it.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_TRANSFER_MAX_BYTES = 262144;

/**
 * Number of the file's format. A file with a higher number comes from a later version of the plugin.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_TRANSFER_FORMAT = 1;

/**
 * Name in the file of the mail domains that count as normal, which the plugin keeps in an option of their own.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_TRANSFER_MAIL_KEY = 'normal_mail_domains';

/**
 * Get the lists of domains for resource hints, with the kind of hint that decides what each may hold.
 *
 * @since 2.8.0
 * @return array<string, string> 'preconnect' or 'dns_prefetch' by option key.
 */
function es_optimizer_transfer_hint_lists(): array {
	return [
		'preconnect_domains'   => 'preconnect',
		'dns_prefetch_domains' => 'dns_prefetch',
	];
}

/**
 * Get the settings of this site as the file holds them: true or false, or a list of domains.
 *
 * A domain that is stored but not allowed, and so adds no hint, is left out.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether this site has the mail domains is a fact, not a mode.
 * @param bool $with_mail Whether the mail domains belong to it: only single sites have them.
 * @return array<string, bool|array<int, string>> Settings by name.
 */
function es_optimizer_transfer_settings( bool $with_mail ): array {
	$options  = es_optimizer_get_options();
	$settings = [];

	foreach ( es_optimizer_get_boolean_option_keys() as $name ) {
		$settings[ $name ] = 1 === $options[ $name ];
	}

	foreach ( array_keys( es_optimizer_transfer_hint_lists() ) as $name ) {
		$settings[ $name ] = es_optimizer_get_validated_domains( $name );
	}

	if ( $with_mail ) {
		$settings[ ES_SITE_OPTIMIZER_TRANSFER_MAIL_KEY ] = array_values( array_filter( es_optimizer_users_stored( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ), is_string( ... ) ) );
	}

	return $settings;
}

/**
 * Write settings as the text of a file. It names no site, account, or password.
 *
 * @since 2.8.0
 * @param array<string, bool|array<int, string>> $settings Settings by name.
 * @return string JSON.
 */
function es_optimizer_transfer_write( array $settings ): string {
	$json = wp_json_encode(
		[
			'plugin'   => 'enginescript-site-optimizer',
			'format'   => ES_SITE_OPTIMIZER_TRANSFER_FORMAT,
			'version'  => ES_SITE_OPTIMIZER_VERSION,
			'settings' => $settings,
		],
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
	);

	return es_optimizer_autoload_to_string( $json ) . "\n";
}

/**
 * Read the text of a settings file. Each value passes the same checks as in the settings form.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether this site has the mail domains is a fact, not a mode.
 * @param string $text      Text of the file.
 * @param bool   $with_mail Whether the mail domains belong to this site's settings.
 * @return array{problem: string, settings: array<string, bool|array<int, string>>, skipped: array<string, array<int, string>>, dropped: array<string, int>} Why the file cannot be used: 'no_file', 'too_large', 'no_settings', 'newer', or an empty string; the valid settings by name; the names of the others by reason; and how many entries each list lost.
 */
function es_optimizer_transfer_read( string $text, bool $with_mail ): array {
	$file = es_optimizer_transfer_decode( $text );
	$data = es_optimizer_users_as_array( $file );
	$read = [
		'problem'  => is_string( $file ) ? $file : '',
		'settings' => [],
		'skipped'  => [],
		'dropped'  => [],
	];
	$all  = es_optimizer_transfer_settings( true );
	$here = es_optimizer_transfer_settings( $with_mail );

	foreach ( array_keys( $data ) as $key ) {
		$name   = (string) $key;
		$valid  = es_optimizer_transfer_read_value( $name, $data[ $key ] );
		$reason = match ( true ) {
			! isset( $all[ $name ] ) => 'unknown',
			! isset( $here[ $name ] ) => 'elsewhere',
			null === $valid => 'invalid',
			default => '',
		};

		if ( null === $valid || '' !== $reason ) {
			// The name of an unknown setting is text from the file, so only what a name can have is kept.
			$clean = sanitize_key( substr( $name, 0, 60 ) );

			$read['skipped'][ $reason ][] = '' === $clean ? '?' : $clean;
			continue;
		}

		$read['settings'][ $name ] = $valid;

		$lost = is_array( $valid ) ? count( es_optimizer_users_as_array( $data[ $key ] ) ) - count( $valid ) : 0;

		if ( $lost > 0 ) {
			$read['dropped'][ $name ] = $lost;
		}
	}

	return $read;
}

/**
 * Get the settings in the text of a file, not checked yet.
 *
 * @since 2.8.0
 * @param string $text Text of the file.
 * @return array<array-key, mixed>|string Settings by name, or why the file cannot be used.
 */
function es_optimizer_transfer_decode( string $text ): array|string {
	// Some editors put this mark before the text.
	$text = str_starts_with( $text, "\xEF\xBB\xBF" ) ? substr( $text, 3 ) : $text;

	if ( '' === $text || strlen( $text ) > ES_SITE_OPTIMIZER_TRANSFER_MAX_BYTES ) {
		return '' === $text ? 'no_file' : 'too_large';
	}

	$data = es_optimizer_users_as_array( json_decode( $text, true, 8 ) );

	return match ( true ) {
		'enginescript-site-optimizer' !== ( $data['plugin'] ?? '' ) || ! is_int( $data['format'] ?? null ) => 'no_settings',
		$data['format'] > ES_SITE_OPTIMIZER_TRANSFER_FORMAT => 'newer',
		default => is_array( $data['settings'] ?? null ) ? $data['settings'] : 'no_settings',
	};
}

/**
 * Check the value of a setting.
 *
 * @since 2.8.0
 * @param string $name  Name of the setting.
 * @param mixed  $value Value in the file.
 * @return bool|array<int, string>|null The value, a list without the entries that are not allowed, or null when it cannot be used.
 */
function es_optimizer_transfer_read_value( string $name, mixed $value ): bool|array|null {
	if ( is_bool( $value ) ) {
		return in_array( $name, es_optimizer_get_boolean_option_keys(), true ) ? $value : null;
	}

	if ( ! is_array( $value ) || array_filter( $value, is_string( ... ) ) !== $value ) {
		return null;
	}

	$text = implode( "\n", $value );

	if ( ES_SITE_OPTIMIZER_TRANSFER_MAIL_KEY === $name ) {
		return es_optimizer_users_read_domain_list( $text );
	}

	$kind = es_optimizer_transfer_hint_lists()[ $name ] ?? '';

	if ( '' === $kind || '' !== es_optimizer_get_domain_list_budget_error( $text ) ) {
		return null;
	}

	$checked = array_map( static fn ( string $domain ): string => es_optimizer_validate_domain_for_context( $domain, $kind )['domain'], $value );

	return array_values( array_unique( array_filter( $checked, static fn ( string $domain ): bool => '' !== $domain ) ) );
}

/**
 * Get the settings that would change.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether this site has the mail domains is a fact, not a mode.
 * @param array<string, bool|array<int, string>> $settings  Valid settings from a file.
 * @param bool                                   $with_mail Whether the mail domains belong to this site's settings.
 * @return array<string, array{now: bool|array<int, string>, new: bool|array<int, string>}> Both values by name.
 */
function es_optimizer_transfer_changes( array $settings, bool $with_mail ): array {
	$changes = [];

	foreach ( es_optimizer_transfer_settings( $with_mail ) as $name => $now ) {
		if ( isset( $settings[ $name ] ) && $settings[ $name ] !== $now ) {
			$changes[ $name ] = [
				'now' => $now,
				'new' => $settings[ $name ],
			];
		}
	}

	return $changes;
}

/**
 * Save the settings from a file. A setting that the file does not have stays as it is.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.BooleanArgumentFlag") Whether this site has the mail domains is a fact, not a mode.
 * @param array<string, bool|array<int, string>> $settings  Valid settings from a file.
 * @param bool                                   $with_mail Whether the mail domains belong to this site's settings.
 * @return bool Whether this site now has every one of them.
 */
function es_optimizer_transfer_save( array $settings, bool $with_mail ): bool {
	$changes = es_optimizer_transfer_changes( $settings, $with_mail );
	$options = es_optimizer_get_options();

	if ( isset( $changes[ ES_SITE_OPTIMIZER_TRANSFER_MAIL_KEY ] ) ) {
		update_option( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION, $changes[ ES_SITE_OPTIMIZER_TRANSFER_MAIL_KEY ]['new'], false );
		unset( $changes[ ES_SITE_OPTIMIZER_TRANSFER_MAIL_KEY ] );
	}

	foreach ( $changes as $name => $change ) {
		$options[ $name ] = is_array( $change['new'] ) ? implode( "\n", $change['new'] ) : (int) $change['new'];
	}

	if ( [] !== $changes ) {
		update_option( 'es_optimizer_options', $options );
	}

	return [] === es_optimizer_transfer_changes( $settings, $with_mail );
}
