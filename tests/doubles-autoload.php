<?php
/**
 * WordPress doubles for the autoloaded-options and post meta code, loaded by the unit bootstrap.
 *
 * They record what the plugin asks for in $GLOBALS['es_optimizer_test'] and
 * answer from values a test sets there. They do not establish native behavior;
 * the generated WordPress suite covers that.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

foreach ( array( 'MINUTE_IN_SECONDS' => 60, 'DAY_IN_SECONDS' => 86400, 'WP_PLUGIN_DIR' => '/srv/wp/wp-content/plugins', 'WPMU_PLUGIN_DIR' => '/srv/wp/wp-content/mu-plugins', 'WP_CONTENT_DIR' => dirname( ABSPATH ) . '/content' ) as $es_optimizer_test_constant => $es_optimizer_test_value ) {
	if ( ! defined( $es_optimizer_test_constant ) ) {
		define( $es_optimizer_test_constant, $es_optimizer_test_value );
	}
}
unset( $es_optimizer_test_constant, $es_optimizer_test_value );

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal error object, with one message for each code.
	 */
	class WP_Error {
		/**
		 * First message.
		 *
		 * @var string
		 */
		public $message;

		/**
		 * Message and data by code.
		 *
		 * @var array<string, array{string, mixed}>
		 */
		private $errors = array();

		/**
		 * Build the error.
		 *
		 * @param string $code    Error code; none for an object without errors.
		 * @param string $message Message.
		 * @param mixed  $data    Data.
		 */
		public function __construct( string $code = '', string $message = '', mixed $data = '' ) {
			$this->message = $message;

			if ( '' !== $code ) {
				$this->add( $code, $message, $data );
			}
		}

		/**
		 * Add an error.
		 *
		 * @param string $code    Error code.
		 * @param string $message Message.
		 * @param mixed  $data    Data.
		 * @return void
		 */
		public function add( string $code, string $message, mixed $data = '' ): void {
			$this->errors[ $code ] = array( $message, $data );
		}

		/**
		 * Remove an error.
		 *
		 * @param string $code Error code.
		 * @return void
		 */
		public function remove( string $code ): void {
			unset( $this->errors[ $code ] );
		}

		/**
		 * Whether there is an error.
		 *
		 * @return bool Whether there is one.
		 */
		public function has_errors(): bool {
			return array() !== $this->errors;
		}

		/**
		 * Get the codes.
		 *
		 * @return array<int, string> Codes.
		 */
		public function get_error_codes(): array {
			return array_keys( $this->errors );
		}

		/**
		 * Get the first code.
		 *
		 * @return string Code, or an empty string.
		 */
		public function get_error_code(): string {
			return $this->get_error_codes()[0] ?? '';
		}

		/**
		 * Get a message.
		 *
		 * @param string $code Error code; the first one by default.
		 * @return string Message.
		 */
		public function get_error_message( string $code = '' ): string {
			return $this->errors[ '' === $code ? $this->get_error_code() : $code ][0] ?? '';
		}

		/**
		 * Get the data of an error.
		 *
		 * @param string $code Error code; the first one by default.
		 * @return mixed Data.
		 */
		public function get_error_data( string $code = '' ): mixed {
			return $this->errors[ '' === $code ? $this->get_error_code() : $code ][1] ?? null;
		}
	}
}

if ( ! class_exists( 'WP_Http' ) ) {
	/**
	 * The one method of WP_Http that the plugin uses.
	 */
	class WP_Http {
		/**
		 * Turn a redirect target into a full address. WordPress handles more forms.
		 *
		 * @param string $maybe_relative_path Target.
		 * @param string $url                 Address it was found at.
		 * @return string Address.
		 */
		public static function make_absolute_url( string $maybe_relative_path, string $url ): string {
			return str_starts_with( $maybe_relative_path, '/' ) ? (string) preg_replace( '#^(https?://[^/]+).*$#', '$1', $url ) . $maybe_relative_path : $maybe_relative_path;
		}
	}
}

if ( ! class_exists( 'Es_Optimizer_Test_Theme' ) ) {
	/**
	 * A theme as wp_get_themes() returns it.
	 */
	class Es_Optimizer_Test_Theme {
		/**
		 * Header values.
		 *
		 * @var array<string, string>
		 */
		private $headers;

		/**
		 * Folder.
		 *
		 * @var string
		 */
		private $folder;

		/**
		 * Build the theme.
		 *
		 * @param array<string, string> $headers Header values.
		 * @param string                $folder  Folder.
		 */
		public function __construct( array $headers, string $folder ) {
			$this->headers = $headers;
			$this->folder  = $folder;
		}

		/**
		 * Get a header value.
		 *
		 * @param string $header Header name.
		 * @return string|false Value.
		 */
		public function get( string $header ): string|false {
			return $this->headers[ $header ] ?? false;
		}

		/**
		 * Get the theme's folder.
		 *
		 * @return string Folder.
		 */
		public function get_stylesheet_directory(): string {
			return $this->folder;
		}
	}
}

if ( ! class_exists( 'WP_Post_Type' ) ) {
	/**
	 * A post type object, as get_post_types() returns it.
	 */
	class WP_Post_Type {
		/**
		 * Post type name.
		 *
		 * @var string
		 */
		public $name;

		/**
		 * Labels.
		 *
		 * @var stdClass
		 */
		public $labels;

		/**
		 * Build the post type.
		 *
		 * @param string $name  Post type name.
		 * @param string $label Plural label.
		 */
		public function __construct( string $name, string $label ) {
			$this->name         = $name;
			$this->labels       = new stdClass();
			$this->labels->name = $label;
		}
	}
}

$es_optimizer_test_doubles = array(
	// Sites of the network: a test lists deleted ones in 'deleted_sites'.
	'get_sites'                         => static fn ( array $args = array() ): array => array_values( array_diff( $args['site__in'] ?? array(), $GLOBALS['es_optimizer_test']['deleted_sites'] ?? array() ) ),
	// Autoloaded options and the request type. A test lists option names in 'alloptions_from'
	// to have those options, while stored, appear among the autoloaded ones, as an autoloaded option would.
	'wp_load_alloptions'                => static function ( bool $force = false ): array {
		unset( $force );
		$all = $GLOBALS['es_optimizer_test']['alloptions'] ?? array();

		foreach ( $GLOBALS['es_optimizer_test']['alloptions_from'] ?? array() as $name ) {
			if ( is_array( $GLOBALS['es_optimizer_test_options'] ?? null ) && array_key_exists( $name, $GLOBALS['es_optimizer_test_options'] ) ) {
				$all[ $name ] = $GLOBALS['es_optimizer_test_options'][ $name ];
			}
		}

		return $all;
	},
	// Post types and posts: a test sets 'post_types' (name => label), 'post_type_of' (post ID => type),
	// 'viewable' (names), and 'posts' (the IDs get_posts() answers with).
	'get_post_types'                    => static function ( array $args = array(), string $output = 'names' ): array {
		$GLOBALS['es_optimizer_test']['post_type_query'] = array( $args, $output );
		$types                                           = array();

		foreach ( $GLOBALS['es_optimizer_test']['post_types'] ?? array() as $name => $label ) {
			$types[ $name ] = new WP_Post_Type( $name, $label );
		}

		return 'names' === $output ? array_combine( array_keys( $types ), array_keys( $types ) ) : $types;
	},
	'post_type_exists'                  => static fn ( string $name ): bool => isset( $GLOBALS['es_optimizer_test']['post_types'][ $name ] ),
	'is_post_type_viewable'             => static fn ( string $name ): bool => in_array( $name, $GLOBALS['es_optimizer_test']['viewable'] ?? array(), true ),
	'get_post_type'                     => static fn ( int $post_id = 0 ): string|false => $GLOBALS['es_optimizer_test']['post_type_of'][ $post_id ] ?? false,
	'get_posts'                         => static function ( array $args = array() ): array {
		$GLOBALS['es_optimizer_test']['get_posts'][] = $args;

		// Entries of the Media Library by ID, as doubles-images.php stores them; WordPress leaves out the ones in the trash.
		if ( 'attachment' === ( $args['post_type'] ?? '' ) && isset( $args['post__in'] ) ) {
			$posts = array_filter( array_map( get_post( ... ), $args['post__in'] ) );

			return array_slice( array_values( array_filter( $posts, static fn ( WP_Post $post ): bool => 'attachment' === $post->post_type && 'trash' !== $post->post_status ) ), 0, $args['numberposts'] );
		}

		return $GLOBALS['es_optimizer_test']['posts'] ?? array();
	},
	'get_permalink'                     => static fn ( int $post_id ): string => $GLOBALS['es_optimizer_test']['permalink'] ?? 'https://site.example/?p=' . $post_id,
	// Registered meta: a test sets 'registered_meta' (subtype => key => arguments); '' holds the keys of every subtype.
	'get_registered_meta_keys'          => static fn ( string $object_type, string $object_subtype = '' ): array => $GLOBALS['es_optimizer_test']['registered_meta'][ $object_subtype ] ?? array(),
	'get_registered_settings'           => static fn (): array => $GLOBALS['es_optimizer_test']['registered_settings'] ?? array(),
	'is_protected_meta'                 => static fn ( string $key, string $type = '' ): bool => '' !== $key && '_' === $key[0],
	'get_current_user_id'               => static fn (): int => $GLOBALS['es_optimizer_test']['user_id'] ?? 1,
	'selected'                          => static function ( mixed $selected, mixed $current = true, bool $display = true ): string {
		$result = (string) $selected === (string) $current ? " selected='selected'" : '';
		if ( $display ) {
			echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed attribute.
		}
		return $result;
	},
	'wp_json_encode'                    => static fn ( mixed $value, int $flags = 0 ): string|false => json_encode( $value, $flags ),
	'number_format_i18n'                => static fn ( float|int $number, int $decimals = 0 ): string => number_format( $number, $decimals ),
	'wp_doing_cron'                     => static fn (): bool => (bool) ( $GLOBALS['es_optimizer_test']['cron'] ?? false ),
	// Addresses, nonces, and paths.
	'home_url'                          => static fn ( string $path = '' ): string => ( $GLOBALS['es_optimizer_test']['home'] ?? 'https://site.example' ) . $path,
	'wp_create_nonce'                   => static fn ( string $action ): string => 'nonce-' . $action,
	'wp_verify_nonce'                   => static fn ( string $nonce, string $action ): int|false => 'nonce-' . $action === $nonce ? 1 : false,
	'wp_normalize_path'                 => static fn ( string $path ): string => str_replace( '\\', '/', $path ),
	// Themes and must-use plugins.
	'get_stylesheet'                    => static fn (): string => $GLOBALS['es_optimizer_test']['stylesheet'] ?? 'child',
	'get_template'                      => static fn (): string => $GLOBALS['es_optimizer_test']['template'] ?? 'parent',
	'wp_get_themes'                     => static fn (): array => $GLOBALS['es_optimizer_test']['themes'] ?? array(),
	'get_mu_plugins'                    => static fn (): array => $GLOBALS['es_optimizer_test']['mu_plugins'] ?? array(),
	'get_dropins'                       => static fn (): array => $GLOBALS['es_optimizer_test']['dropins'] ?? array(),
	'get_theme_root'                    => static fn (): string => '/srv/wp/wp-content/themes',
	'wp_get_wp_version'                 => static fn (): string => $GLOBALS['es_optimizer_test']['wp_version'] ?? '7.2',
	// Transients, kept beside the options.
	'get_transient'                     => static fn ( string $name ): mixed => $GLOBALS['es_optimizer_test']['transients'][ $name ] ?? false,
	'set_transient'                     => static function ( string $name, mixed $value, int $expiration = 0 ): bool {
		$GLOBALS['es_optimizer_test']['transients'][ $name ]        = $value;
		$GLOBALS['es_optimizer_test']['transient_seconds'][ $name ] = $expiration;
		return true;
	},
	'delete_transient'                  => static function ( string $name ): bool {
		unset( $GLOBALS['es_optimizer_test']['transients'][ $name ] );
		return true;
	},
	// The object cache and recurring events: a test sets 'next_scheduled' (hook => time).
	'wp_cache_delete_multiple'          => static function ( array $keys, string $group = '' ): array {
		foreach ( $keys as $key ) {
			$GLOBALS['es_optimizer_test']['cache_deleted'][] = "{$group}:{$key}";
		}
		return array_fill_keys( $keys, true );
	},
	'wp_cache_set_posts_last_changed'   => static function (): void {
		$GLOBALS['es_optimizer_test']['posts_changed'] = ( $GLOBALS['es_optimizer_test']['posts_changed'] ?? 0 ) + 1;
	},
	'wp_next_scheduled'                 => static fn ( string $hook ): int|false => $GLOBALS['es_optimizer_test']['next_scheduled'][ $hook ] ?? false,
	'wp_schedule_event'                 => static function ( int $timestamp, string $recurrence, string $hook ): bool {
		$GLOBALS['es_optimizer_test']['scheduled'][]             = array( $recurrence, $hook, $timestamp );
		$GLOBALS['es_optimizer_test']['next_scheduled'][ $hook ] = $timestamp;
		return true;
	},
	// HTTP: a test sets 'http' to a callable that answers each URL with a status code, a redirect target, a whole response, or a WP_Error.
	'wp_remote_get'                     => static function ( string $url, array $args = array() ): array|WP_Error {
		$GLOBALS['es_optimizer_test']['requests'][] = array( $url, $args );
		$answer                                     = is_callable( $GLOBALS['es_optimizer_test']['http'] ?? null ) ? $GLOBALS['es_optimizer_test']['http']( $url ) : 200;

		if ( is_string( $answer ) ) {
			return array( 'response' => array( 'code' => 302 ), 'headers' => array( 'location' => $answer ) );
		}

		return is_int( $answer ) ? array( 'response' => array( 'code' => $answer ) ) : $answer;
	},
	'is_wp_error'                       => static fn ( mixed $thing ): bool => $thing instanceof WP_Error,
	'wp_remote_retrieve_header'         => static fn ( mixed $response, string $header ): string => is_array( $response ) ? $response['headers'][ $header ] ?? '' : '',
	'wp_remote_retrieve_response_code'  => static fn ( mixed $response ): int|string => is_array( $response ) ? $response['response']['code'] : '',
);

foreach ( $es_optimizer_test_doubles as $es_optimizer_test_name => $es_optimizer_test_double ) {
	if ( ! function_exists( $es_optimizer_test_name ) ) {
		$GLOBALS['es_optimizer_test_double_functions'][ $es_optimizer_test_name ] = $es_optimizer_test_double;
		// The name comes from the table above, not from input.
		// nosemgrep: php_eval_rule-eval-use, php.lang.security.eval-use.eval-use, gitlab.phpcs_security_audit.PHPCS_SecurityAudit.BadFunctions.NoEvals.NoEvals
		eval( "function {$es_optimizer_test_name}( ...\$args ) { return \$GLOBALS['es_optimizer_test_double_functions']['{$es_optimizer_test_name}']( ...\$args ); }" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines plain test doubles from the table above.
	}
}
unset( $es_optimizer_test_doubles, $es_optimizer_test_name, $es_optimizer_test_double );

if ( ! function_exists( 'wp_autoload_values_to_autoload' ) ) {
	/**
	 * The flags WordPress loads on every request.
	 *
	 * @return array<int, string> Flags.
	 */
	function wp_autoload_values_to_autoload(): array {
		return array( 'yes', 'on', 'auto-on', 'auto' );
	}
}

if ( ! function_exists( 'wp_set_option_autoload_values' ) ) {
	/**
	 * Record a change of autoload flags, and answer from 'autoload_results' (true by default).
	 *
	 * @param array<string, mixed> $options Flags by option name.
	 * @return array<string, bool> Whether each option was changed.
	 */
	function wp_set_option_autoload_values( array $options ): array {
		$GLOBALS['es_optimizer_test']['autoload_set'][] = $options;
		$results                                        = array();

		foreach ( array_keys( $options ) as $name ) {
			$results[ $name ] = $GLOBALS['es_optimizer_test']['autoload_results'][ $name ] ?? true;
		}

		if ( ( $GLOBALS['wpdb'] ?? null ) instanceof Es_Optimizer_Test_Sqlite ) {
			$GLOBALS['wpdb']->set_flags( array_intersect_key( $options, array_filter( $results ) ) );
		}

		return $results;
	}
}

if ( ! function_exists( 'wp_cache_delete' ) ) {
	/**
	 * Record a cache deletion.
	 *
	 * @param string $key   Key.
	 * @param string $group Group.
	 * @return bool True.
	 */
	function wp_cache_delete( string $key, string $group = '' ): bool {
		$GLOBALS['es_optimizer_test']['cache_deleted'][] = "{$group}:{$key}";

		return true;
	}
}

if ( ! function_exists( 'get_site_option' ) ) {
	/**
	 * Read a network option.
	 *
	 * @param string $name    Name.
	 * @param mixed  $default Default.
	 * @return mixed Value.
	 */
	function get_site_option( string $name, mixed $default = false ): mixed {
		return $GLOBALS['es_optimizer_test']['site_options'][ $name ] ?? $default;
	}
}

if ( ! function_exists( 'update_site_option' ) ) {
	/**
	 * Store a network option, unless a test makes it fail.
	 *
	 * @param string $name  Name.
	 * @param mixed  $value Value.
	 * @return bool Whether it was stored.
	 */
	function update_site_option( string $name, mixed $value ): bool {
		if ( ! empty( $GLOBALS['es_optimizer_test']['fail_site_option'] ) ) {
			return false;
		}

		$GLOBALS['es_optimizer_test']['site_options'][ $name ] = $value;

		return true;
	}
}

if ( ! function_exists( 'delete_site_option' ) ) {
	/**
	 * Delete a network option.
	 *
	 * @param string $name Name.
	 * @return bool True.
	 */
	function delete_site_option( string $name ): bool {
		unset( $GLOBALS['es_optimizer_test']['site_options'][ $name ] );
		$GLOBALS['es_optimizer_test']['site_options_deleted'][] = $name;

		return true;
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	/**
	 * Append query arguments to a URL.
	 *
	 * @param array<string, int|string> $args Arguments.
	 * @param string                    $url  URL.
	 * @return string URL.
	 */
	function add_query_arg( array|string $args, string $url, string $third = '' ): string {
		// WordPress also takes a key, a value, and the URL.
		if ( is_string( $args ) ) {
			$args = array( $args => $url );
			$url  = $third;
		}

		return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $args );
	}
}

if ( ! function_exists( 'size_format' ) ) {
	/**
	 * Format a byte count as WordPress does, up to kilobytes.
	 *
	 * @param int $bytes    Bytes.
	 * @param int $decimals Decimals, which WordPress also gives to whole bytes.
	 * @return string|false Text, or false for a negative number.
	 */
	function size_format( int $bytes, int $decimals = 0 ): string|false {
		return match ( true ) {
			$bytes < 0 => false,
			$bytes < 1024 => number_format( $bytes, $decimals ) . ' B',
			default => number_format( $bytes / 1024, $decimals ) . ' KB',
		};
	}
}

if ( ! function_exists( 'wp_using_ext_object_cache' ) ) {
	/**
	 * Whether a persistent object cache is in use.
	 *
	 * @return bool Flag from the test.
	 */
	function wp_using_ext_object_cache(): bool {
		return (bool) ( $GLOBALS['es_optimizer_test']['object_cache'] ?? false );
	}
}

if ( ! function_exists( 'get_plugins' ) ) {
	/**
	 * Installed plugins from the test.
	 *
	 * @return array<string, array<string, string>> Plugin data by file.
	 */
	function get_plugins(): array {
		return $GLOBALS['es_optimizer_test']['plugins'] ?? array();
	}
}

if ( ! function_exists( 'is_plugin_active' ) ) {
	/**
	 * Whether a plugin file is active in the test.
	 *
	 * @param string $file Plugin file.
	 * @return bool Whether it is listed as active.
	 */
	function is_plugin_active( string $file ): bool {
		return in_array( $file, $GLOBALS['es_optimizer_test']['active_plugins'] ?? array(), true );
	}
}

if ( ! function_exists( 'is_network_admin' ) ) {
	/**
	 * Whether the network admin is being shown.
	 *
	 * @return bool Flag from the test.
	 */
	function is_network_admin(): bool {
		return (bool) ( $GLOBALS['es_optimizer_test']['network_admin'] ?? false );
	}
}

if ( ! function_exists( 'wp_date' ) ) {
	/**
	 * Format a timestamp in UTC.
	 *
	 * @param string $format    Format.
	 * @param int    $timestamp Timestamp.
	 * @return string Date.
	 */
	function wp_date( string $format, int $timestamp ): string {
		return gmdate( $format, $timestamp );
	}
}

if ( ! function_exists( 'wp_nonce_field' ) ) {
	/**
	 * Print a nonce field for an action.
	 *
	 * @param string $action Action.
	 * @return void
	 */
	function wp_nonce_field( string $action ): void {
		echo '<input type="hidden" name="_wpnonce" value="nonce-' . esc_attr( $action ) . '" />';
	}
}

if ( ! function_exists( 'check_admin_referer' ) ) {
	/**
	 * Check the nonce; a test sets 'nonce_ok' to false to make it fail as WordPress does.
	 *
	 * @param string $action Action.
	 * @return int 1 when valid.
	 * @throws Es_Optimizer_Test_Die When the test marks the nonce as invalid.
	 */
	function check_admin_referer( string $action ): int {
		$GLOBALS['es_optimizer_test']['nonce_checked'][] = $action;

		if ( false === ( $GLOBALS['es_optimizer_test']['nonce_ok'] ?? true ) ) {
			throw new Es_Optimizer_Test_Die( 'The link you followed has expired.' );
		}

		return 1;
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Lowercase and keep only key characters, as WordPress does.
	 *
	 * @param string $key Key.
	 * @return string Key.
	 */
	function sanitize_key( string $key ): string {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * Non-negative integer.
	 *
	 * @param mixed $value Value.
	 * @return int Integer.
	 */
	function absint( mixed $value ): int {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * Strip tags and line breaks.
	 *
	 * @param string $text Text.
	 * @return string Text.
	 */
	function sanitize_text_field( string $text ): string {
		return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', wp_strip_all_tags( $text ) ) );
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	/**
	 * Return a translated, attribute-escaped string.
	 *
	 * @param string $text   Text.
	 * @param string $domain Text domain.
	 * @return string Escaped text.
	 */
	function esc_attr__( string $text, string $domain = 'default' ): string {
		return esc_attr( __( $text, $domain ) ); // phpcs:ignore WordPress.WP.I18n -- A test double passes the text through.
	}
}

if ( ! function_exists( 'esc_attr_e' ) ) {
	/**
	 * Print a translated, attribute-escaped string.
	 *
	 * @param string $text   Text.
	 * @param string $domain Text domain.
	 * @return void
	 */
	function esc_attr_e( string $text, string $domain = 'default' ): void {
		echo esc_attr( __( $text, $domain ) ); // phpcs:ignore WordPress.WP.I18n -- A test double passes the text through.
	}
}
