<?php
/**
 * WordPress doubles for the page Who Controls This Site, loaded by the unit bootstrap.
 *
 * A test sets 'roles' (rights by role, over the ones below), 'super_admins' (login names), and 'no_edit_link'
 * (user IDs without a link) in $GLOBALS['es_optimizer_test']. They do not establish native behavior; the
 * integration and end-to-end tests run against real WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

$es_optimizer_test_access_doubles = array(
	'wp_roles'            => static function (): WP_Roles {
		return new WP_Roles();
	},
	'get_super_admins'    => static fn (): mixed => $GLOBALS['es_optimizer_test']['super_admins'] ?? array( 'admin' ),
	'get_user_by'         => static function ( string $field, string $value ): WP_User|false {
		foreach ( array_keys( $GLOBALS['es_optimizer_test']['users'] ?? array() ) as $user_id ) {
			$user = get_userdata( $user_id );

			if ( $value === ( 'login' === $field ? $user->user_login : $user->user_email ) ) {
				return $user;
			}
		}

		return false;
	},
	'get_edit_user_link'  => static fn ( int $user_id ): string => in_array( $user_id, $GLOBALS['es_optimizer_test']['no_edit_link'] ?? array(), true ) ? '' : 'https://site.example/wp-admin/user-edit.php?user_id=' . $user_id,
	'translate_user_role' => static fn ( string $name ): string => $GLOBALS['es_optimizer_test']['translations'][ $name ] ?? $name,
);

if ( ! class_exists( 'WP_Roles' ) ) {
	/**
	 * The roles of the site.
	 */
	final class WP_Roles {
		/**
		 * Name and rights by role.
		 *
		 * @var array<string, array{name: string, capabilities: array<string, bool>}>
		 */
		public $roles = array();

		/**
		 * Build the roles of WordPress and WooCommerce, with a few of their rights, and those that a test adds.
		 */
		public function __construct() {
			$rights = array(
				'administrator' => array( 'install_plugins', 'activate_plugins', 'manage_options', 'edit_users', 'list_users', 'read' ),
				'editor'        => array( 'unfiltered_html', 'read' ),
				'author'        => array( 'upload_files', 'read' ),
				'contributor'   => array( 'edit_posts', 'read' ),
				'subscriber'    => array( 'read' ),
				'customer'      => array( 'read' ),
				'shop_manager'  => array( 'list_users', 'edit_theme_options', 'read' ),
			);

			foreach ( array_merge( $rights, $GLOBALS['es_optimizer_test']['roles'] ?? array() ) as $role => $capabilities ) {
				$this->roles[ $role ] = array(
					'name'         => ucfirst( str_replace( '_', ' ', (string) $role ) ),
					'capabilities' => array_is_list( $capabilities ) ? array_fill_keys( $capabilities, true ) : $capabilities,
				);
			}
		}
	}
}

foreach ( $es_optimizer_test_access_doubles as $es_optimizer_test_name => $es_optimizer_test_double ) {
	if ( ! function_exists( $es_optimizer_test_name ) ) {
		$GLOBALS['es_optimizer_test_double_functions'][ $es_optimizer_test_name ] = $es_optimizer_test_double;
		// The name comes from the table above, not from input.
		// nosemgrep: php_eval_rule-eval-use, php.lang.security.eval-use.eval-use, gitlab.phpcs_security_audit.PHPCS_SecurityAudit.BadFunctions.NoEvals.NoEvals
		eval( "function {$es_optimizer_test_name}( ...\$args ) { return \$GLOBALS['es_optimizer_test_double_functions']['{$es_optimizer_test_name}']( ...\$args ); }" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines plain test doubles from the table above.
	}
}
unset( $es_optimizer_test_access_doubles, $es_optimizer_test_name, $es_optimizer_test_double );
