<?php
/**
 * WordPress doubles for the menu shortcuts, loaded by the unit bootstrap.
 *
 * The admin menu is the global arrays that WordPress uses. They do not establish native behavior; the
 * end-to-end tests run against real WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

$es_optimizer_test_menu_doubles = array(
	'has_action'         => static fn ( string $hook ): bool => isset( $GLOBALS['es_optimizer_test']['hooks'][ $hook ] ),
	'wp_is_block_theme'  => static fn (): bool => (bool) ( $GLOBALS['es_optimizer_test']['block_theme'] ?? false ),
	'wp_get_update_data' => static fn (): array => array( 'counts' => array( 'plugins' => $GLOBALS['es_optimizer_test']['plugin_updates'] ?? 0 ) ),
	'add_submenu_page'   => static function ( string $parent_slug, string $page_title, string $menu_title, string $capability, string $menu_slug ): string {
		$GLOBALS['submenu'][ $parent_slug ][] = array( $menu_title, $capability, $menu_slug, $page_title );

		return $menu_slug;
	},
);

foreach ( $es_optimizer_test_menu_doubles as $es_optimizer_test_name => $es_optimizer_test_double ) {
	if ( ! function_exists( $es_optimizer_test_name ) ) {
		$GLOBALS['es_optimizer_test_double_functions'][ $es_optimizer_test_name ] = $es_optimizer_test_double;
		// The name comes from the table above, not from input.
		// nosemgrep: php_eval_rule-eval-use, php.lang.security.eval-use.eval-use, gitlab.phpcs_security_audit.PHPCS_SecurityAudit.BadFunctions.NoEvals.NoEvals
		eval( "function {$es_optimizer_test_name}( ...\$args ) { return \$GLOBALS['es_optimizer_test_double_functions']['{$es_optimizer_test_name}']( ...\$args ); }" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines plain test doubles from the table above.
	}
}
unset( $es_optimizer_test_menu_doubles, $es_optimizer_test_name, $es_optimizer_test_double );

if ( ! function_exists( 'wp_parse_str' ) ) {
	/**
	 * Parse a query string; the result comes back through the second argument, as in WordPress.
	 *
	 * @param string               $input_string Query string.
	 * @param array<string, mixed> $result       Arguments.
	 * @return void
	 */
	function wp_parse_str( string $input_string, ?array &$result ): void {
		parse_str( $input_string, $result );
	}
}
