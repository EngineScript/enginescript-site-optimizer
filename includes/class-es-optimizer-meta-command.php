<?php
/**
 * WP-CLI commands to list and lift the post meta blocks that Site Optimizer set.
 *
 * The plugin loads this file under WP-CLI. It also works on its own, for a site
 * that a plugin breaks, with every plugin and theme skipped:
 *
 *     wp --skip-plugins --skip-themes \
 *       --require=wp-content/plugins/enginescript-site-optimizer/includes/class-es-optimizer-meta-command.php \
 *       site-optimizer meta unblock --all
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

// PHP declares the class below when it compiles this file, so the guard tests WP-CLI only;
// require_once keeps the plugin and --require from loading the file twice.
if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

/**
 * List and lift the post meta keys Site Optimizer stops from being added to new posts.
 *
 * @since 2.5.0
 * @SuppressWarnings("PHPMD.StaticAccess") WP-CLI's API is static.
 * @SuppressWarnings("PHPMD.CamelCaseNamespace") PHPMD reads the WordPress package name as a namespace.
 * @psalm-api WP-CLI calls it by name.
 */
final class ES_Optimizer_Meta_Command {

	/**
	 * Lists the meta keys Site Optimizer stops from being added to new posts.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp site-optimizer meta list
	 *
	 * @subcommand list
	 * @since 2.5.0
	 * @param array<int, string>    $args       Positional arguments; none.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function list_blocked( array $args, array $assoc_args ): void {
		unset( $args );
		$this->load();
		$items = [];

		foreach ( es_optimizer_meta_get_blocked() as $post_type => $keys ) {
			foreach ( $keys as $key ) {
				$items[] = [
					'post_type' => $post_type,
					'meta_key'  => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A column name in WP-CLI's output, not a query.
				];
			}
		}

		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $items, [ 'post_type', 'meta_key' ] );
	}

	/**
	 * Lets blocked meta keys be added to new posts again.
	 *
	 * Existing meta values were never changed by the block, so nothing else needs restoring.
	 * On a network, run it for each site with --url.
	 *
	 * ## OPTIONS
	 *
	 * [<key>...]
	 * : Meta keys to unblock.
	 *
	 * [--post-type=<post-type>]
	 * : Unblock the keys for this post type only. Without it, the keys are unblocked for every post type.
	 *
	 * [--all]
	 * : Unblock every key.
	 *
	 * ## EXAMPLES
	 *
	 *     wp site-optimizer meta unblock --all
	 *     wp site-optimizer meta unblock old_theme_subtitle _old_theme_subtitle --post-type=product
	 *
	 *     # On a site a plugin breaks, with every plugin and theme skipped:
	 *     wp --skip-plugins --skip-themes --require=wp-content/plugins/enginescript-site-optimizer/includes/class-es-optimizer-meta-command.php site-optimizer meta unblock --all
	 *
	 * @since 2.5.0
	 * @param array<int, string>    $args       Meta keys.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function unblock( array $args, array $assoc_args ): void {
		$this->load();

		if ( [] === $args && ! isset( $assoc_args['all'] ) ) {
			WP_CLI::error( 'Name the keys to unblock, or use --all.' );
		}

		$post_type = $assoc_args['post-type'] ?? '';
		$unblocked = 0;
		$skipped   = [];

		foreach ( isset( $assoc_args['all'] ) ? [ null ] : array_chunk( $args, ES_SITE_OPTIMIZER_AUTOLOAD_MAX_CHANGES ) as $chunk ) {
			$result     = es_optimizer_meta_unblock( $post_type, $chunk );
			$unblocked += count( $result['changed'] );

			foreach ( $result['skipped'] as $reason => $count ) {
				$skipped[ $reason ] = ( $skipped[ $reason ] ?? 0 ) + $count;
			}
		}

		foreach ( $skipped as $reason => $count ) {
			WP_CLI::warning( sprintf( '%d skipped: %s', $count, $this->reason( $reason ) ) );
		}

		if ( isset( $skipped['failed'] ) ) {
			WP_CLI::error( 'The list of blocked keys could not be saved; nothing was unblocked.' );
		}

		WP_CLI::success( sprintf( '%d unblocked.', $unblocked ) );
	}

	/**
	 * Describe a reason a key was skipped.
	 *
	 * @since 2.5.0
	 * @param string $reason Reason code.
	 * @return string Description.
	 */
	private function reason( string $reason ): string {
		return match ( $reason ) {
			'not_blocked' => 'not blocked',
			'failed' => 'the list of blocked keys could not be saved',
			'invalid' => 'not a valid meta key',
			default => $reason,
		};
	}

	/**
	 * Load the block list code, which needs no other plugin file, when the plugin itself is skipped.
	 *
	 * @since 2.5.0
	 */
	private function load(): void {
		require_once __DIR__ . '/history.php';

		if ( ! function_exists( 'es_optimizer_autoload_count_skipped' ) ) {
			require_once __DIR__ . '/autoload.php';
		}

		if ( ! function_exists( 'es_optimizer_meta_unblock' ) ) {
			require_once __DIR__ . '/postmeta.php';
		}
	}
}

WP_CLI::add_command( 'site-optimizer meta', 'ES_Optimizer_Meta_Command' );
