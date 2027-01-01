<?php
/**
 * WordPress doubles for the Account Privacy settings, loaded by the unit bootstrap.
 *
 * A redirect throws Es_Optimizer_Test_Redirect with its address, so that a test can see it. A test sets
 * 'app_passwords_off' in $GLOBALS['es_optimizer_test']. They do not establish native behavior; the
 * integration and end-to-end tests run against real WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * The wp_safe_redirect() stand-in throws this instead of sending a header.
 */
final class Es_Optimizer_Test_Redirect extends RuntimeException {
}

$es_optimizer_test_privacy_doubles = array(
	'wp_safe_redirect'                    => static function ( string $location ): never {
		throw new Es_Optimizer_Test_Redirect( $location );
	},
	'status_header'                       => static function ( int $code ): void {
		$GLOBALS['es_optimizer_test']['status'] = $code;
	},
	'get_bloginfo'                        => static fn ( string $show ): string => 'name' === $show ? 'Test site' : '',
	'get_home_url'                        => static fn (): string => 'https://site.example',
	'rest_authorization_required_code'    => static fn (): int => 0 === get_current_user_id() ? 401 : 403,
	'wp_is_application_passwords_available' => static fn (): bool => ! ( $GLOBALS['es_optimizer_test']['app_passwords_off'] ?? false ),
	'wc_get_account_endpoint_url'         => static fn ( string $endpoint ): string => 'https://site.example/my-account/' . $endpoint . '/',
);

foreach ( $es_optimizer_test_privacy_doubles as $es_optimizer_test_name => $es_optimizer_test_double ) {
	if ( ! function_exists( $es_optimizer_test_name ) ) {
		$GLOBALS['es_optimizer_test_double_functions'][ $es_optimizer_test_name ] = $es_optimizer_test_double;
		// The name comes from the table above, not from input.
		// nosemgrep: php_eval_rule-eval-use, php.lang.security.eval-use.eval-use, gitlab.phpcs_security_audit.PHPCS_SecurityAudit.BadFunctions.NoEvals.NoEvals
		eval( "function {$es_optimizer_test_name}( ...\$args ) { return \$GLOBALS['es_optimizer_test_double_functions']['{$es_optimizer_test_name}']( ...\$args ); }" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines plain test doubles from the table above.
	}
}
unset( $es_optimizer_test_privacy_doubles, $es_optimizer_test_name, $es_optimizer_test_double );
