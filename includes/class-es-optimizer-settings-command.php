<?php
/**
 * WP-CLI commands to copy the settings of Site Optimizer to another site.
 *
 * @package EngineScript_Site_Optimizer
 */

// Loaded by WP-CLI, possibly before WordPress defines ABSPATH (as with --require); never by a web request.
/**
 * Psalm carries this guard over from the autoload command file, which has the same one.
 *
 * @psalm-suppress ParadoxicalCondition
 */
defined( 'WP_CLI' ) || defined( 'ABSPATH' ) || exit;

// PHP declares the class below when it compiles this file, so the guard tests WP-CLI only.
if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

/**
 * Copy the settings of Site Optimizer to another site.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.StaticAccess") WP-CLI's API is static.
 * @SuppressWarnings("PHPMD.CamelCaseNamespace") PHPMD reads the WordPress package name as a namespace.
 * @psalm-api WP-CLI calls it by name.
 */
final class ES_Optimizer_Settings_Command {

	/**
	 * Prints the settings as a JSON file.
	 *
	 * The file holds settings only: no scan results, accounts, passwords, or address of the site.
	 * On a network, each site has settings of its own; name the site with --url.
	 *
	 * ## EXAMPLES
	 *
	 *     wp site-optimizer settings export > site-optimizer-settings.json
	 *
	 * @since 2.8.0
	 */
	public function export(): void {
		$this->load();
		WP_CLI::log( rtrim( es_optimizer_transfer_write( es_optimizer_transfer_settings( es_optimizer_users_available() ) ) ) );
	}

	/**
	 * Saves the settings from a file, after it has shown what would change.
	 *
	 * Settings that are not in the file stay as they are. Each value passes the same checks as in the settings form.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path of the file, or - to read it from standard input.
	 *
	 * [--dry-run]
	 * : Show what would change, and save nothing.
	 *
	 * [--yes]
	 * : Save without asking. Needed when the file comes from standard input.
	 *
	 * ## EXAMPLES
	 *
	 *     wp site-optimizer settings import site-optimizer-settings.json --dry-run
	 *     wp site-optimizer settings import site-optimizer-settings.json --yes
	 *
	 * @since 2.8.0
	 * @param array<int, string>    $args       Path of the file.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function import( array $args, array $assoc_args ): void {
		$this->load();

		$with_mail = es_optimizer_users_available();
		$read      = es_optimizer_transfer_read( $this->read_file( $args[0] ?? '' ), $with_mail );

		if ( '' !== $read['problem'] ) {
			WP_CLI::error( $this->problem( $read['problem'] ) );
		}

		foreach ( $read['skipped'] as $reason => $names ) {
			WP_CLI::warning( sprintf( '%d skipped, %s: %s', count( $names ), $this->reason( $reason ), implode( ', ', $names ) ) );
		}

		foreach ( $read['dropped'] as $name => $count ) {
			WP_CLI::warning( sprintf( '%s: %d entries left out, not allowed there or listed twice', $name, $count ) );
		}

		$changes = es_optimizer_transfer_changes( $read['settings'], $with_mail );

		if ( [] === $changes ) {
			WP_CLI::success( 'Nothing to change: this site already has these settings.' );

			return;
		}

		$this->show( $changes );

		if ( isset( $assoc_args['dry-run'] ) ) {
			WP_CLI::success( sprintf( '%d would change. Nothing was saved.', count( $changes ) ) );

			return;
		}

		WP_CLI::confirm( 'Save these settings?', $assoc_args );

		if ( ! es_optimizer_transfer_save( $read['settings'], $with_mail ) ) {
			WP_CLI::error( 'The settings could not all be saved. Run the command again to see what is left to change.' );
		}

		WP_CLI::success( sprintf( '%d changed.', count( $changes ) ) );
	}

	/**
	 * Show both values of each setting that would change.
	 *
	 * @since 2.8.0
	 * @param array<string, array{now: bool|array<int, string>, new: bool|array<int, string>}> $changes Both values by name.
	 */
	private function show( array $changes ): void {
		$items = [];

		foreach ( $changes as $name => $change ) {
			$items[] = [
				'setting' => $name,
				'now'     => $this->text( $change['now'] ),
				'new'     => $this->text( $change['new'] ),
			];
		}

		WP_CLI\Utils\format_items( 'table', $items, [ 'setting', 'now', 'new' ] );
	}

	/**
	 * Write the value of a setting as text.
	 *
	 * @since 2.8.0
	 * @param bool|array<int, string> $value Value.
	 * @return string Text.
	 */
	private function text( bool|array $value ): string {
		return match ( $value ) {
			true => 'on',
			false => 'off',
			default => implode( ' ', $value ),
		};
	}

	/**
	 * Read the file.
	 *
	 * @since 2.8.0
	 * @param string $path Path, or "-" for standard input.
	 * @return string Text of the file, not checked yet; empty when it cannot be read.
	 */
	private function read_file( string $path ): string {
		if ( '-' !== $path && ! is_file( $path ) ) {
			return '';
		}

		return (string) file_get_contents( '-' === $path ? 'php://stdin' : $path, false, null, 0, ES_SITE_OPTIMIZER_TRANSFER_MAX_BYTES + 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsRemoteFile -- A local file that the command names, or its standard input.
	}

	/**
	 * Describe why a file cannot be used.
	 *
	 * @since 2.8.0
	 * @param string $problem Problem code.
	 * @return string Description.
	 */
	private function problem( string $problem ): string {
		return match ( $problem ) {
			'no_file' => 'The file is empty or cannot be read.',
			'too_large' => 'The file is too large for a settings file.',
			'newer' => 'The file comes from a newer version of Site Optimizer. Update the plugin on this site first.',
			default => 'This is not a settings file of Site Optimizer, or it is damaged.',
		};
	}

	/**
	 * Describe a reason a setting was skipped.
	 *
	 * @since 2.8.0
	 * @param string $reason Reason code.
	 * @return string Description.
	 */
	private function reason( string $reason ): string {
		return match ( $reason ) {
			'unknown' => 'not known to this version of the plugin',
			'elsewhere' => 'not a setting of this site',
			default => 'the value cannot be used',
		};
	}

	/**
	 * Load the code that reads and writes settings files, which no web request but the settings page needs.
	 *
	 * @since 2.8.0
	 */
	private function load(): void {
		require_once __DIR__ . '/transfer.php';
	}
}

WP_CLI::add_command( 'site-optimizer settings', 'ES_Optimizer_Settings_Command' );
