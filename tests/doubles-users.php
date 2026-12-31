<?php
/**
 * WordPress doubles for the Users tab, loaded by the unit bootstrap.
 *
 * User meta lives in $GLOBALS['es_optimizer_test']['user_meta'][ user ID ][ key ]. They do not
 * establish native behavior; the end-to-end tests run against real WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! class_exists( 'WP_Session_Tokens' ) ) {
	/**
	 * A user's sessions; destroying them is recorded.
	 */
	final class WP_Session_Tokens {
		/**
		 * User ID.
		 *
		 * @var int
		 */
		private $user_id;

		/**
		 * Build the sessions of a user.
		 *
		 * @param int $user_id User ID.
		 */
		private function __construct( int $user_id ) {
			$this->user_id = $user_id;
		}

		/**
		 * Get the sessions of a user.
		 *
		 * @param int $user_id User ID.
		 * @return self Sessions.
		 */
		public static function get_instance( int $user_id ): self {
			return new self( $user_id );
		}

		/**
		 * Destroy every session.
		 *
		 * @return void
		 */
		public function destroy_all(): void {
			$GLOBALS['es_optimizer_test']['sessions_destroyed'][] = $this->user_id;
		}
	}
}

$es_optimizer_test_user_doubles = array(
	'get_user_meta'     => static function ( int $user_id, string $key = '', bool $single = false ): mixed {
		$value = $GLOBALS['es_optimizer_test']['user_meta'][ $user_id ][ $key ] ?? null;

		return null === $value ? ( $single ? '' : array() ) : ( $single ? $value : array( $value ) );
	},
	'update_user_meta'  => static function ( int $user_id, string $key, mixed $value ): bool {
		if ( in_array( $user_id, $GLOBALS['es_optimizer_test']['fail_user_meta'] ?? array(), true ) ) {
			return false;
		}

		$GLOBALS['es_optimizer_test']['user_meta'][ $user_id ][ $key ] = $value;

		return true;
	},
	'delete_user_meta'  => static function ( int $user_id, string $key ): bool {
		$had = isset( $GLOBALS['es_optimizer_test']['user_meta'][ $user_id ][ $key ] );
		unset( $GLOBALS['es_optimizer_test']['user_meta'][ $user_id ][ $key ] );

		return $had;
	},
	'delete_metadata'   => static function ( string $type, int $object_id, string $key, mixed $value = '', bool $all = false ): bool {
		$GLOBALS['es_optimizer_test']['deleted_metadata'][] = array( $type, $key, $all );

		foreach ( array_keys( $GLOBALS['es_optimizer_test']['user_meta'] ?? array() ) as $user_id ) {
			unset( $GLOBALS['es_optimizer_test']['user_meta'][ $user_id ][ $key ] );
		}

		return true;
	},
	// A test lists the users that a filter leaves out in 'hidden_users'. The arguments of the last call are in 'get_users'.
	'get_users'         => static function ( array $args = array() ): array {
		$GLOBALS['es_optimizer_test']['get_users'] = $args;

		if ( isset( $args['include'] ) ) {
			return array_map( strval( ... ), array_values( array_diff( $args['include'], $GLOBALS['es_optimizer_test']['hidden_users'] ?? array() ) ) );
		}

		$ids = array();

		foreach ( $GLOBALS['es_optimizer_test']['user_meta'] ?? array() as $user_id => $meta ) {
			if ( isset( $meta[ $args['meta_key'] ?? '' ] ) ) {
				$ids[] = (string) $user_id;
			}
		}

		rsort( $ids );

		return $ids;
	},
	// Reads the users in one go. A test looks at 'users_cached': the IDs of each call.
	'cache_users'       => static function ( array $user_ids ): void {
		$GLOBALS['es_optimizer_test']['users_cached'][] = $user_ids;
	},
	'clean_user_cache'  => static function ( int $user_id ): void {
		unset( $user_id );
	},
	'wp_delete_user'    => static function ( int $user_id ): bool {
		$GLOBALS['es_optimizer_test']['deleted_users'][] = $user_id;

		if ( ! in_array( $user_id, $GLOBALS['es_optimizer_test']['refuse_user_delete'] ?? array(), true ) ) {
			unset( $GLOBALS['es_optimizer_test']['users'][ $user_id ], $GLOBALS['es_optimizer_test']['user_meta'][ $user_id ] );
		}

		return true;
	},
	// The double of WordPress's own function, for capabilities the tests write; no object is ever created.
	// nosemgrep: php.lang.security.unserialize-use.unserialize-use
	'maybe_unserialize' => static fn ( mixed $value ): mixed => is_string( $value ) && str_starts_with( $value, 'a:' ) ? unserialize( $value, array( 'allowed_classes' => false ) ) : $value, // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- See above.
);

foreach ( $es_optimizer_test_user_doubles as $es_optimizer_test_name => $es_optimizer_test_double ) {
	if ( ! function_exists( $es_optimizer_test_name ) ) {
		$GLOBALS['es_optimizer_test_double_functions'][ $es_optimizer_test_name ] = $es_optimizer_test_double;
		// The name comes from the table above, not from input.
		// nosemgrep: php_eval_rule-eval-use, php.lang.security.eval-use.eval-use, gitlab.phpcs_security_audit.PHPCS_SecurityAudit.BadFunctions.NoEvals.NoEvals
		eval( "function {$es_optimizer_test_name}( ...\$args ) { return \$GLOBALS['es_optimizer_test_double_functions']['{$es_optimizer_test_name}']( ...\$args ); }" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines plain test doubles from the table above.
	}
}
unset( $es_optimizer_test_user_doubles, $es_optimizer_test_name, $es_optimizer_test_double );
