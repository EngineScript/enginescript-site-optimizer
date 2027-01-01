<?php
/**
 * WooCommerce and Action Scheduler symbols used by static analysis.
 *
 * Only what the Used Coupons and Software Support pages and the list of users call. The plugin checks that WooCommerce is
 * loaded before it uses any of them.
 *
 * @package EngineScript_Site_Optimizer
 */

namespace {

	/**
	 * WooCommerce's date object.
	 */
	class WC_DateTime extends DateTime {
	}

	/**
	 * WooCommerce's main class; its presence tells that WooCommerce is active.
	 */
	final class WooCommerce {
	}

	/**
	 * WooCommerce's installer.
	 */
	class WC_Install {
		/**
		 * Check whether WooCommerce wants to update its data.
		 *
		 * @return bool
		 */
		public static function needs_db_update() {
		}
	}

	/**
	 * Minimal WooCommerce coupon contract used by this plugin.
	 */
	class WC_Coupon {
		/**
		 * Read a coupon.
		 *
		 * @param int|string|WC_Coupon $data Coupon ID, code, or object.
		 */
		public function __construct( $data = '' ) {
		}

		/**
		 * Get the number of uses allowed; 0 means unlimited.
		 *
		 * @param string $context 'view' or 'edit'.
		 * @return int
		 */
		public function get_usage_limit( $context = 'view' ) {
		}

		/**
		 * Get the number of times the coupon was used.
		 *
		 * @param string $context 'view' or 'edit'.
		 * @return int
		 */
		public function get_usage_count( $context = 'view' ) {
		}

		/**
		 * Get the expiry date.
		 *
		 * @param string $context 'view' or 'edit'.
		 * @return WC_DateTime|null
		 */
		public function get_date_expires( $context = 'view' ) {
		}

		/**
		 * Move the coupon to the Trash, or delete it permanently.
		 *
		 * @param bool $force_delete True to delete permanently.
		 * @return bool
		 */
		public function delete( $force_delete = false ) {
		}
	}

	/**
	 * Get the coupon discount types and their labels.
	 *
	 * @return array<string, string>
	 */
	function wc_get_coupon_types() {
	}

	/**
	 * Get the order statuses and their labels.
	 *
	 * @return array<string, string>
	 */
	function wc_get_order_statuses() {
	}

	/**
	 * Get the address of a page of the account area.
	 *
	 * @param string $endpoint Name of the page.
	 * @return string Address.
	 */
	function wc_get_account_endpoint_url( $endpoint ) {
	}

	/**
	 * Format a price in the shop's currency.
	 *
	 * @param float                $price Price.
	 * @param array<string, mixed> $args  Formatting arguments.
	 * @return string HTML.
	 */
	function wc_price( $price, $args = array() ) {
	}

	/**
	 * Schedule an action to run as soon as possible.
	 *
	 * @param string               $hook     Action hook.
	 * @param array<array-key, mixed> $args  Arguments.
	 * @param string               $group    Group.
	 * @param bool                 $unique   Whether only one such pending action may exist.
	 * @param int                  $priority Priority.
	 * @return int Action ID, or 0 when it was not scheduled.
	 */
	function as_enqueue_async_action( $hook, $args = array(), $group = '', $unique = false, $priority = 10 ) {
	}

	/**
	 * Find actions.
	 *
	 * @param array<string, mixed> $args          Conditions, such as hook, status, and per_page.
	 * @param string               $return_format OBJECT, ARRAY_A, or ids.
	 * @return array<array-key, mixed>
	 */
	function as_get_scheduled_actions( $args = array(), $return_format = OBJECT ) {
	}

	/**
	 * Cancel every pending action of a hook.
	 *
	 * @param string                  $hook  Action hook.
	 * @param array<array-key, mixed> $args  Arguments.
	 * @param string                  $group Group.
	 * @return void
	 */
	function as_unschedule_all_actions( $hook, $args = array(), $group = '' ) {
	}
}

namespace Automattic\WooCommerce\Utilities {

	/**
	 * Order storage helpers.
	 */
	final class OrderUtil {
		/**
		 * Whether WooCommerce keeps orders in its own tables (HPOS).
		 *
		 * @return bool
		 */
		public static function custom_orders_table_usage_is_enabled(): bool {
		}
	}
}
