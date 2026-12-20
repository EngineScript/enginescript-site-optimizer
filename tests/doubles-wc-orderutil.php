<?php
/**
 * WooCommerce's order storage helper for the unit suite. A test sets
 * $GLOBALS['es_optimizer_test']['hpos'] to true to have orders in WooCommerce's own tables.
 *
 * @package EngineScript_Site_Optimizer
 */

namespace Automattic\WooCommerce\Utilities;

if ( ! class_exists( OrderUtil::class ) ) {
	/**
	 * Answers whether WooCommerce keeps orders in its own tables.
	 */
	final class OrderUtil {
		/**
		 * Whether WooCommerce keeps orders in its own tables (HPOS).
		 *
		 * @return bool HPOS flag.
		 */
		public static function custom_orders_table_usage_is_enabled(): bool {
			return (bool) ( $GLOBALS['es_optimizer_test']['hpos'] ?? false );
		}
	}
}
