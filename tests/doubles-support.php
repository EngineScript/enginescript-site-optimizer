<?php
/**
 * WordPress and WooCommerce doubles for the software support check, loaded by the unit bootstrap.
 *
 * A test sets 'site_health_tests' (what WP_Site_Health::get_tests() answers), 'rest_data' and 'rest_error'
 * (the answer of the REST API), and 'wc_outdated' in $GLOBALS['es_optimizer_test']. They do not establish
 * native behavior; the end-to-end tests run against real WordPress and WooCommerce.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! class_exists( 'WP_Site_Health' ) ) {
	/**
	 * The object of the Site Health screen.
	 */
	class WP_Site_Health {
		/**
		 * Get the object.
		 *
		 * @return self Object.
		 */
		public static function get_instance(): self {
			return new self();
		}

		/**
		 * Get the tests that a test set.
		 *
		 * @return mixed Tests by group.
		 */
		public static function get_tests(): mixed {
			return $GLOBALS['es_optimizer_test']['site_health_tests'] ?? array();
		}

		/**
		 * One of the tests that WordPress names by the end of its method's name.
		 *
		 * @return array<string, mixed> Result.
		 */
		public function get_test_sample(): array {
			return array(
				'label'       => 'The sample is fine',
				'status'      => 'good',
				'description' => '<p>Text.</p>',
				'actions'     => '',
				'test'        => 'sample',
			);
		}
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/**
	 * A request to the REST API.
	 */
	class WP_REST_Request {
		/**
		 * Parameters.
		 *
		 * @var array<string, mixed>
		 */
		public array $params = array();

		/**
		 * Create a request.
		 *
		 * @param string $method Method.
		 * @param string $route  Route.
		 */
		public function __construct( public string $method = '', public string $route = '' ) {
		}

		/**
		 * Get the route.
		 *
		 * @return string Route.
		 */
		public function get_route(): string {
			return $this->route;
		}

		/**
		 * Set a parameter.
		 *
		 * @param string $key   Name.
		 * @param mixed  $value Value.
		 * @return void
		 */
		public function set_param( string $key, mixed $value ): void {
			$this->params[ $key ] = $value;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/**
	 * An answer of the REST API.
	 */
	class WP_REST_Response {
		/**
		 * Create an answer.
		 *
		 * @param mixed $data   Data.
		 * @param int   $status HTTP status.
		 */
		public function __construct( private mixed $data = null, private int $status = 200 ) {
		}

		/**
		 * Get the data.
		 *
		 * @return mixed Data.
		 */
		public function get_data(): mixed {
			return $this->data;
		}

		/**
		 * Whether the answer is an error.
		 *
		 * @return bool Whether the status is 400 or more.
		 */
		public function is_error(): bool {
			return $this->status >= 400;
		}
	}
}

if ( ! class_exists( 'WC_Install' ) ) {
	/**
	 * WooCommerce's installer.
	 */
	class WC_Install {
		/**
		 * Whether WooCommerce wants to update its data.
		 *
		 * @return bool Flag from the test.
		 */
		public static function needs_db_update(): bool {
			return (bool) ( $GLOBALS['es_optimizer_test']['wc_outdated'] ?? false );
		}
	}
}

if ( ! function_exists( 'rest_do_request' ) ) {
	/**
	 * Answer a request with the data of the test.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response Answer.
	 */
	function rest_do_request( WP_REST_Request $request ): WP_REST_Response {
		$GLOBALS['es_optimizer_test']['rest_requests'][] = $request;

		return new WP_REST_Response( $GLOBALS['es_optimizer_test']['rest_data'] ?? array(), empty( $GLOBALS['es_optimizer_test']['rest_error'] ) ? 200 : 401 );
	}
}

if ( ! function_exists( 'wp_json_file_decode' ) ) {
	/**
	 * Read a JSON file.
	 *
	 * @param string              $filename Path.
	 * @param array<string, bool> $options  Options.
	 * @return mixed Contents.
	 */
	function wp_json_file_decode( string $filename, array $options = array() ): mixed {
		return json_decode( (string) file_get_contents( $filename ), $options['associative'] ?? false );
	}
}

if ( ! function_exists( 'wp_kses_post' ) ) {
	/**
	 * Keep the markup that a post may have: here, no scripts and no event handlers.
	 *
	 * @param string $text Markup.
	 * @return string Markup.
	 */
	function wp_kses_post( string $text ): string {
		return (string) preg_replace( array( '#</?script[^>]*>#i', '/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i' ), '', $text );
	}
}

if ( ! function_exists( 'get_site_transient' ) ) {
	/**
	 * Get a value that a network keeps for some time.
	 *
	 * @param string $name Name.
	 * @return mixed Value, or false.
	 */
	function get_site_transient( string $name ): mixed {
		return $GLOBALS['es_optimizer_test']['site_transients'][ $name ] ?? false;
	}
}

if ( ! function_exists( 'set_site_transient' ) ) {
	/**
	 * Keep a value for some time. Like WordPress, it says no when the value is the same, or when a test sets 'fail_site_transient'.
	 *
	 * @param string $name       Name.
	 * @param mixed  $value      Value.
	 * @param int    $expiration Seconds.
	 * @return bool Whether it was stored.
	 */
	function set_site_transient( string $name, mixed $value, int $expiration = 0 ): bool {
		if ( ! empty( $GLOBALS['es_optimizer_test']['fail_site_transient'] ) || get_site_transient( $name ) === $value ) {
			return false;
		}

		$GLOBALS['es_optimizer_test']['site_transients'][ $name ]        = $value;
		$GLOBALS['es_optimizer_test']['site_transient_seconds'][ $name ] = $expiration;

		return true;
	}
}

if ( ! function_exists( 'delete_site_transient' ) ) {
	/**
	 * Delete such a value.
	 *
	 * @param string $name Name.
	 * @return bool True.
	 */
	function delete_site_transient( string $name ): bool {
		unset( $GLOBALS['es_optimizer_test']['site_transients'][ $name ] );

		return true;
	}
}
