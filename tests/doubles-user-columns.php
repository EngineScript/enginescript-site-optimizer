<?php
/**
 * WordPress and WooCommerce doubles for the columns on the list of users, loaded by the unit bootstrap.
 *
 * A test sets 'order_statuses' (keys of WooCommerce's statuses) and 'listed_statuses' (statuses that a list shows
 * under "All") in $GLOBALS['es_optimizer_test']. They do not establish native behavior; the integration and
 * end-to-end tests run against real WordPress and WooCommerce.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! class_exists( 'WP_List_Table' ) ) {
	/**
	 * A list of the admin area.
	 */
	class WP_List_Table {
		/**
		 * Entries of the page that is shown.
		 *
		 * @var mixed
		 */
		public $items;

		/**
		 * Build the list.
		 *
		 * @param mixed $items Entries.
		 */
		public function __construct( mixed $items ) {
			$this->items = $items;
		}
	}
}

if ( ! class_exists( 'WP_User_Query' ) ) {
	/**
	 * A user query, as WordPress hands it to pre_user_query.
	 */
	class WP_User_Query {
		/**
		 * FROM clause.
		 *
		 * @var string|null
		 */
		public $query_from = 'FROM wp_users';

		/**
		 * ORDER BY clause.
		 *
		 * @var string|null
		 */
		public $query_orderby = 'ORDER BY user_login ASC';

		/**
		 * Arguments.
		 *
		 * @var array<string, mixed>
		 */
		public $query_vars;

		/**
		 * Build the query.
		 *
		 * @param array<string, mixed> $args Arguments.
		 */
		public function __construct( array $args ) {
			$this->query_vars = $args;
		}

		/**
		 * Get an argument.
		 *
		 * @param string $name Name.
		 * @return mixed Value, or null.
		 */
		public function get( string $name ): mixed {
			return $this->query_vars[ $name ] ?? null;
		}
	}
}

if ( ! function_exists( 'wc_get_order_statuses' ) ) {
	/**
	 * Get WooCommerce's order statuses.
	 *
	 * @return array<array-key, string> Labels by status.
	 */
	function wc_get_order_statuses(): array {
		$statuses = $GLOBALS['es_optimizer_test']['order_statuses'] ?? array( 'wc-processing', 'wc-completed', 'wc-checkout-draft' );

		return array_fill_keys( $statuses, 'Name of the status' );
	}
}

if ( ! function_exists( 'get_post_stati' ) ) {
	/**
	 * Get the statuses that a list shows under "All".
	 *
	 * @param array<string, bool> $args Properties; only show_in_admin_all_list is used.
	 * @return array<string, string> Statuses.
	 */
	function get_post_stati( array $args ): array {
		$statuses = array( 'show_in_admin_all_list' => true ) === $args ? ( $GLOBALS['es_optimizer_test']['listed_statuses'] ?? array( 'publish', 'draft', 'wc-processing', 'wc-completed' ) ) : array();

		return array_combine( $statuses, $statuses );
	}
}
