<?php
/**
 * WordPress and WooCommerce doubles for the Used Coupons code, loaded by the unit bootstrap.
 *
 * A test describes coupons in $GLOBALS['es_optimizer_test']['coupons'], keyed by ID:
 * 'type' (default shop_coupon), 'status' (default publish), 'code', 'limit', 'count', 'expires'
 * (a timestamp, or missing for none), and 'meta'
 * (meta key => list of values). get_post(), get_post_status(), get_post_meta(), and the
 * WC_Coupon double all read that one record, and a removal changes it. They do not
 * establish native behavior; the end-to-end tests run against real WooCommerce.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! class_exists( 'WP_Post' ) ) {
	/**
	 * A post as get_post() returns it.
	 */
	final class WP_Post {
		/**
		 * Post ID.
		 *
		 * @var int
		 */
		public $ID;

		/**
		 * Post type.
		 *
		 * @var string
		 */
		public $post_type;

		/**
		 * Post status.
		 *
		 * @var string
		 */
		public $post_status;

		/**
		 * Post title; the code of a coupon.
		 *
		 * @var string
		 */
		public $post_title;

		/**
		 * Post content.
		 *
		 * @var string
		 */
		public $post_content = '';

		/**
		 * Post excerpt.
		 *
		 * @var string
		 */
		public $post_excerpt = '';

		/**
		 * Password, or an empty string for none.
		 *
		 * @var string
		 */
		public $post_password = '';

		/**
		 * MIME type of a file.
		 *
		 * @var string
		 */
		public $post_mime_type = '';

		/**
		 * Date of the post.
		 *
		 * @var string
		 */
		public $post_date = '';

		/**
		 * ID of the post that this one belongs to.
		 *
		 * @var int
		 */
		public $post_parent = 0;

		/**
		 * Build the post.
		 *
		 * @param int    $id     Post ID.
		 * @param string $type   Post type.
		 * @param string $status Post status.
		 * @param string $title  Post title.
		 */
		public function __construct( int $id, string $type, string $status, string $title = '' ) {
			$this->ID          = $id;
			$this->post_type   = $type;
			$this->post_status = $status;
			$this->post_title  = $title;
		}
	}
}

if ( ! class_exists( 'WP_User' ) ) {
	/**
	 * A user as get_userdata() returns it.
	 */
	final class WP_User {
		/**
		 * User ID.
		 *
		 * @var int
		 */
		public $ID;

		/**
		 * Login name.
		 *
		 * @var string
		 */
		public $user_login;

		/**
		 * Email address.
		 *
		 * @var string
		 */
		public $user_email;

		/**
		 * Registration date, GMT.
		 *
		 * @var string
		 */
		public $user_registered;

		/**
		 * Roles and capabilities granted on the site.
		 *
		 * @var array<string, bool>
		 */
		public $caps;

		/**
		 * Roles.
		 *
		 * @var array<int, string>
		 */
		public $roles = array();

		/**
		 * Rights of the roles, with the ones granted to the user alone over them.
		 *
		 * @var array<string, bool>
		 */
		public $allcaps = array();

		/**
		 * Build the user.
		 *
		 * @param string              $login      Login name.
		 * @param int                 $id         User ID.
		 * @param string              $email      Email address.
		 * @param string              $registered Registration date.
		 * @param array<string, bool> $caps       Roles.
		 */
		public function __construct( string $login, int $id = 0, string $email = '', string $registered = '', array $caps = array( 'subscriber' => true ) ) {
			$this->ID              = $id;
			$this->user_login      = $login;
			$this->user_email      = $email;
			$this->user_registered = $registered;
			$this->caps            = $caps;
			$roles                 = wp_roles()->roles;

			foreach ( array_keys( array_intersect_key( $caps, $roles ) ) as $role ) {
				$this->roles[] = $role;
				$this->allcaps = array_merge( $this->allcaps, $roles[ $role ]['capabilities'] );
			}

			$this->allcaps = array_merge( $this->allcaps, $caps );
		}
	}
}

if ( ! class_exists( 'WC_DateTime' ) ) {
	/**
	 * WooCommerce's date object.
	 */
	final class WC_DateTime extends DateTime {
	}
}

if ( ! class_exists( 'WooCommerce' ) ) {
	/**
	 * WooCommerce's main class; the coupon tool is offered while it exists.
	 */
	final class WooCommerce {
	}
}

if ( ! class_exists( 'WC_Coupon' ) ) {
	/**
	 * A coupon read from the test record.
	 */
	final class WC_Coupon {
		/**
		 * Coupon ID.
		 *
		 * @var int
		 */
		private $id;

		/**
		 * Read a coupon.
		 *
		 * @param int $id Coupon ID.
		 */
		public function __construct( int $id ) {
			$this->id = $id;
		}

		/**
		 * Usage limit.
		 *
		 * @return int Limit.
		 */
		public function get_usage_limit(): int {
			return (int) ( $GLOBALS['es_optimizer_test']['coupons'][ $this->id ]['limit'] ?? 0 );
		}

		/**
		 * Usage count.
		 *
		 * @return int Count.
		 */
		public function get_usage_count(): int {
			return (int) ( $GLOBALS['es_optimizer_test']['coupons'][ $this->id ]['count'] ?? 0 );
		}

		/**
		 * Expiry date.
		 *
		 * @return WC_DateTime|null Date, or null when the coupon does not expire.
		 */
		public function get_date_expires(): ?WC_DateTime {
			$expires = $GLOBALS['es_optimizer_test']['coupons'][ $this->id ]['expires'] ?? null;

			return null === $expires ? null : new WC_DateTime( '@' . $expires );
		}

		/**
		 * Trash or delete the coupon, unless the test lists it in 'refuse_delete', as WordPress
		 * can refuse while WooCommerce still reports success.
		 *
		 * @param bool $force True to delete permanently.
		 * @return bool Always true, as WooCommerce answers.
		 */
		public function delete( bool $force = false ): bool {
			$GLOBALS['es_optimizer_test']['coupon_deletes'][] = array( $this->id, $force );

			if ( in_array( $this->id, $GLOBALS['es_optimizer_test']['refuse_delete'] ?? array(), true ) ) {
				return true;
			}

			if ( $force ) {
				unset( $GLOBALS['es_optimizer_test']['coupons'][ $this->id ] );
			} else {
				$GLOBALS['es_optimizer_test']['coupons'][ $this->id ]['status'] = 'trash';
			}

			return true;
		}
	}
}

$es_optimizer_test_coupon_doubles = array(
	'get_post'              => static function ( int $post_id ): ?WP_Post {
		$coupon = $GLOBALS['es_optimizer_test']['coupons'][ $post_id ] ?? null;
		$fields = $GLOBALS['es_optimizer_test']['content_posts'][ $post_id ] ?? null;

		if ( null !== $fields ) {
			$post = new WP_Post( $post_id, 'page', 'publish' );

			foreach ( $fields as $field => $value ) {
				$post->$field = $value;
			}

			return $post;
		}

		return null === $coupon ? null : new WP_Post( $post_id, $coupon['type'] ?? 'shop_coupon', $coupon['status'] ?? 'publish', $coupon['code'] ?? '' );
	},
	'get_post_status'       => static function ( int $post_id ): string|false {
		$coupon = $GLOBALS['es_optimizer_test']['coupons'][ $post_id ] ?? null;

		return null === $coupon ? false : ( $coupon['status'] ?? 'publish' );
	},
	'clean_post_cache'      => static function ( int $post_id ): void {
		$GLOBALS['es_optimizer_test']['cleaned'][] = $post_id;
	},
	'get_post_meta'         => static function ( int $post_id, string $key = '', bool $single = false ): mixed {
		$values = $GLOBALS['es_optimizer_test']['coupons'][ $post_id ]['meta'][ $key ] ?? $GLOBALS['es_optimizer_test']['post_meta'][ $post_id ][ $key ] ?? array();

		return $single ? ( $values[0] ?? '' ) : $values;
	},
	'update_meta_cache'     => static function ( string $type, array $ids ): array {
		$GLOBALS['es_optimizer_test']['meta_cache'][] = array( $type, $ids );

		return array();
	},
	// A test lists the coupon IDs the user may not delete in 'cannot_delete', or, to judge by the user's rights, the rights that the site switches off in 'rights_off'.
	'user_can'              => static function ( int $user_id, string $capability, int $post_id = 0 ): bool {
		$GLOBALS['es_optimizer_test']['user_can'][] = array( $user_id, $capability, $post_id );

		if ( isset( $GLOBALS['es_optimizer_test']['rights_off'] ) ) {
			// WordPress decides by the stored rights, and by what the site switches off.
			return ! empty( get_userdata( $user_id )->allcaps[ $capability ] ) && ! in_array( $capability, $GLOBALS['es_optimizer_test']['rights_off'], true );
		}

		return $user_id > 0 && ! in_array( $post_id, $GLOBALS['es_optimizer_test']['cannot_delete'] ?? array(), true );
	},
	// A test lists users in 'users': a login name, or an array with login, email, registered, and caps.
	'get_userdata'          => static function ( int $user_id ): WP_User|false {
		$GLOBALS['es_optimizer_test']['users_read'][] = $user_id;
		$entry = $GLOBALS['es_optimizer_test']['users'][ $user_id ] ?? null;

		if ( is_array( $entry ) ) {
			return new WP_User( $entry['login'], $user_id, $entry['email'] ?? '', $entry['registered'] ?? '', $entry['caps'] ?? array( 'subscriber' => true ) );
		}

		return null === $entry ? false : new WP_User( $entry, $user_id );
	},
	'wc_get_coupon_types'   => static fn (): array => array(
		'percent'    => 'Percentage discount',
		'fixed_cart' => 'Fixed cart discount',
	),
	// WooCommerce answers with markup, and with the currency's sign as an entity.
	'wc_price'              => static fn ( float $price ): string => '<span class="amount"><bdi><span>&euro;</span>' . number_format( $price, 2 ) . '</bdi></span>',
	// Scheduling: 'as_result' is the action ID Action Scheduler answers with (1 by default). As the real one does,
	// it refuses a unique action while the same one is pending ('as_pending') or running ('as_running').
	'as_enqueue_async_action' => static function ( string $hook, array $args = array(), string $group = '', bool $unique = false ): int {
		if ( $unique && ( ( $GLOBALS['es_optimizer_test']['as_pending'] ?? array() ) || ( $GLOBALS['es_optimizer_test']['as_running'] ?? false ) ) ) {
			return 0;
		}

		$GLOBALS['es_optimizer_test']['scheduled'][] = array( 'as', $hook, $group, $unique );

		return $GLOBALS['es_optimizer_test']['as_result'] ?? 1;
	},
	// 'as_pending' holds the IDs of the pending batches (none by default); a running batch is not pending.
	'as_get_scheduled_actions'  => static fn ( array $args = array(), string $format = 'OBJECT' ): array => 'pending' === ( $args['status'] ?? '' ) && 'ids' === $format ? ( $GLOBALS['es_optimizer_test']['as_pending'] ?? array() ) : array( 'unexpected query' ),
	'as_unschedule_all_actions' => static function ( string $hook ): void {
		$GLOBALS['es_optimizer_test']['unscheduled'][] = array( 'as', $hook );
	},
	'wp_schedule_single_event'  => static function ( int $timestamp, string $hook ): bool {
		$GLOBALS['es_optimizer_test']['scheduled'][] = array( 'cron', $hook, $timestamp );

		return true;
	},
	'wp_clear_scheduled_hook'   => static function ( string $hook ): int {
		$GLOBALS['es_optimizer_test']['unscheduled'][] = array( 'cron', $hook );
		unset( $GLOBALS['es_optimizer_test']['next_scheduled'][ $hook ] );

		return 0;
	},
);

foreach ( $es_optimizer_test_coupon_doubles as $es_optimizer_test_name => $es_optimizer_test_double ) {
	if ( ! function_exists( $es_optimizer_test_name ) ) {
		$GLOBALS['es_optimizer_test_double_functions'][ $es_optimizer_test_name ] = $es_optimizer_test_double;
		// The name comes from the table above, not from input.
		// nosemgrep: php_eval_rule-eval-use, php.lang.security.eval-use.eval-use, gitlab.phpcs_security_audit.PHPCS_SecurityAudit.BadFunctions.NoEvals.NoEvals
		eval( "function {$es_optimizer_test_name}( ...\$args ) { return \$GLOBALS['es_optimizer_test_double_functions']['{$es_optimizer_test_name}']( ...\$args ); }" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines plain test doubles from the table above.
	}
}
unset( $es_optimizer_test_coupon_doubles, $es_optimizer_test_name, $es_optimizer_test_double );
