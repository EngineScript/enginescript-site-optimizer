<?php
/**
 * A database double that runs the plugin's SQL, loaded by the unit bootstrap.
 *
 * The deletions of what removed plugins left behind stand or fall with their queries: which rows they
 * read, compare, and delete. This double runs those queries on an SQLite database in memory, with the
 * few rules of MySQL and WordPress that matter to them. The end-to-end tests cover MySQL itself.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * The options, posts, postmeta, and usermeta tables in memory.
 */
class Es_Optimizer_Test_Sqlite extends wpdb {

	/**
	 * What stands for a percent sign in a prepared query, as WordPress does it.
	 */
	private const PERCENT = '{3b1f7c}';

	/**
	 * Character set of the connection.
	 *
	 * @var string
	 */
	public $charset = 'utf8mb4';

	/**
	 * Text of queries that fail, as after a lost connection.
	 *
	 * @var array<int, string>
	 */
	public $failing = array();

	/**
	 * Runs before each query, when a test sets it: receives the SQL, to act as another request at that moment.
	 *
	 * @var callable|null
	 */
	public $before = null;

	/**
	 * Names of the indexes that the postmeta table has.
	 *
	 * @var array<int, string>
	 */
	public $indexes = array( 'PRIMARY', 'post_id', 'meta_key' );

	/**
	 * Database.
	 *
	 * @var SQLite3
	 */
	private $sqlite;

	/**
	 * Create the tables. MySQL compares names without regard to case.
	 */
	public function __construct() {
		$this->sqlite = new SQLite3( ':memory:' );
		$this->sqlite->enableExceptions( true );
		// MySQL counts bytes with LENGTH(), and escapes with a backslash in LIKE.
		$this->sqlite->createFunction( 'length', static fn ( mixed $value ): ?int => null === $value ? null : strlen( (string) $value ), 1 );
		$this->sqlite->createFunction( 'like', self::like( ... ), 2 );
		$this->sqlite->createFunction( 'get_lock', static fn (): int => 1, 2 );
		$this->sqlite->createFunction( 'release_lock', static fn (): int => 1, 1 );
		$this->sqlite->exec( 'CREATE TABLE wp_options (option_id INTEGER PRIMARY KEY AUTOINCREMENT, option_name TEXT COLLATE NOCASE UNIQUE, option_value TEXT, autoload TEXT)' );
		$this->sqlite->exec( 'CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY AUTOINCREMENT, post_type TEXT, post_status TEXT, post_name TEXT, post_content TEXT, post_excerpt TEXT DEFAULT \'\', post_mime_type TEXT DEFAULT \'\')' );
		$this->sqlite->exec( 'CREATE TABLE wp_postmeta (meta_id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER, meta_key TEXT COLLATE NOCASE, meta_value TEXT)' );
		$this->sqlite->exec( 'CREATE TABLE wp_usermeta (umeta_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, meta_key TEXT COLLATE NOCASE, meta_value TEXT)' );
	}

	/**
	 * Compare as MySQL's LIKE does.
	 *
	 * @param string $pattern Pattern.
	 * @param mixed  $value   Value.
	 * @return int 1 when it matches.
	 */
	private static function like( string $pattern, mixed $value ): int {
		$expression = preg_replace_callback(
			'/\\\\(.)|([%_])|([^\\\\%_]+)/su',
			static fn ( array $part ): string => match ( true ) {
				isset( $part[3] ) => preg_quote( $part[3], '/' ),
				isset( $part[2] ) => '%' === $part[2] ? '.*' : '.',
				default => preg_quote( $part[1], '/' ),
			},
			$pattern
		);

		return preg_match( '/^' . $expression . '$/isu', (string) $value );
	}

	/**
	 * Fill a query's placeholders with quoted values.
	 *
	 * @param string $query   Query with %i, %d and %s placeholders.
	 * @param mixed  ...$args Values.
	 * @return string Query.
	 */
	public function prepare( string $query, mixed ...$args ): string {
		$args = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;

		return (string) preg_replace_callback(
			'/%([isd])/',
			static function ( array $placeholder ) use ( &$args ): string {
				$value = array_shift( $args );

				return match ( $placeholder[1] ) {
					'i' => '`' . str_replace( '`', '``', $value ) . '`',
					'd' => (string) (int) $value,
					default => "'" . str_replace( array( "'", '%' ), array( "''", self::PERCENT ), (string) $value ) . "'",
				};
			},
			$query
		);
	}

	/**
	 * Turn the stand-ins for percent signs back.
	 *
	 * @param string $query Query.
	 * @return string Query.
	 */
	public function remove_placeholder_escape( string $query ): string {
		return str_replace( self::PERCENT, '%', $query );
	}

	/**
	 * Run a query.
	 *
	 * @param string $query Query.
	 * @return array<int, array<string, string|null>>|null Rows, as text like WordPress returns them, or null on failure.
	 */
	private function run( string $query ): ?array {
		$query            = $this->remove_placeholder_escape( $query );
		$this->last_error = '';
		$this->queries[]  = $query;

		if ( is_callable( $this->before ) ) {
			( $this->before )( $query );
		}

		foreach ( $this->failing as $part ) {
			if ( str_contains( $query, $part ) ) {
				$this->last_error = 'MySQL server has gone away';

				return null;
			}
		}

		// SQLite has other words for both, and the index itself changes no result.
		if ( 1 === preg_match( "/^SHOW INDEX FROM `wp_postmeta` WHERE Key_name = '(.*)'$/", $query, $index ) ) {
			return in_array( $index[1], $this->indexes, true ) ? array( array( 'Key_name' => $index[1] ) ) : array();
		}

		$result = $this->sqlite->query( str_replace( ' FORCE INDEX (meta_key)', '', $query ) );
		$rows   = array();

		while ( $result->numColumns() > 0 ) {
			$row = $result->fetchArray( SQLITE3_ASSOC );

			if ( false === $row ) {
				break;
			}

			$rows[] = array_map( static fn ( mixed $value ): ?string => null === $value ? null : (string) $value, $row );
		}

		return $rows;
	}

	/**
	 * Run a query that changes rows.
	 *
	 * @param string $query Query.
	 * @return int|false Rows changed, or false on failure.
	 */
	public function query( string $query ): int|false {
		return null === $this->run( $query ) ? false : $this->sqlite->changes();
	}

	/**
	 * Read rows. After a failure WordPress returns none, and sets last_error.
	 *
	 * @param string $query  Query.
	 * @param string $output Output type; only ARRAY_A is used.
	 * @return array<int, array<string, string|null>> Rows.
	 */
	public function get_results( string $query, string $output = 'OBJECT' ): ?array {
		unset( $output );

		return $this->run( $query ) ?? array();
	}

	/**
	 * Read the first row.
	 *
	 * @param string $query  Query.
	 * @param string $output Output type; only ARRAY_A is used.
	 * @return array<string, string|null>|null Row.
	 */
	public function get_row( string $query, string $output = 'OBJECT' ): ?array {
		unset( $output );

		return $this->run( $query )[0] ?? null;
	}

	/**
	 * Read the first value.
	 *
	 * @param string $query Query.
	 * @return string|null Value.
	 */
	public function get_var( string $query = '' ): mixed {
		return array_values( $this->run( $query )[0] ?? array() )[0] ?? null;
	}

	/**
	 * Read the first column.
	 *
	 * @param string $query Query.
	 * @return array<int, string|null> Values.
	 */
	public function get_col( string $query = '' ): array {
		return array_map( static fn ( array $row ): ?string => array_values( $row )[0], $this->run( $query ) ?? array() );
	}

	/**
	 * Insert a row.
	 *
	 * @param string               $table  Table.
	 * @param array<string, mixed> $data   Values by column.
	 * @param mixed                $format Formats, not used: every value is text.
	 * @return int|false Rows inserted, or false on failure.
	 */
	public function insert( string $table, array $data, mixed $format = null ): int|false {
		unset( $format );
		$values = implode( ', ', array_map( fn ( mixed $value ): string => $this->prepare( '%s', $value ), $data ) );

		return $this->query( $this->prepare( 'INSERT INTO %i (' . implode( ', ', array_keys( $data ) ) . ') VALUES (', $table ) . $values . ')' );
	}

	/**
	 * Import an SQL file that the plugin made for MySQL.
	 *
	 * @param string $file Content of the file.
	 * @return void
	 */
	public function import( string $file ): void {
		// SQLite has no SET NAMES, and its own words for INSERT IGNORE.
		$this->sqlite->exec( str_replace( array( "SET NAMES utf8mb4;\n", 'INSERT IGNORE' ), array( '', 'INSERT OR IGNORE' ), $file ) );
	}

	/**
	 * Store an option, in the table and for get_option().
	 *
	 * @param string $name     Name.
	 * @param string $value    Value as it is stored.
	 * @param string $autoload Flag.
	 * @return void
	 */
	public function add_test_option( string $name, string $value, string $autoload = 'on' ): void {
		$this->insert( 'wp_options', array( 'option_name' => $name, 'option_value' => $value, 'autoload' => $autoload ) );
		$GLOBALS['es_optimizer_test_options'][ $name ] = $value;
	}

	/**
	 * Store a post.
	 *
	 * @param string $type    Post type.
	 * @param string $status  Status.
	 * @param string $content Content.
	 * @param string $name    Slug.
	 * @return int Post ID.
	 */
	public function add_test_post( string $type = 'product', string $status = 'publish', string $content = '', string $name = '' ): int {
		$this->insert( 'wp_posts', array( 'post_type' => $type, 'post_status' => $status, 'post_content' => $content, 'post_name' => $name ) );

		return $this->sqlite->lastInsertRowID();
	}

	/**
	 * Store a meta value.
	 *
	 * @param int         $post_id Post ID.
	 * @param string      $key     Meta key.
	 * @param string|null $value   Value.
	 * @return int Meta ID.
	 */
	public function add_test_meta( int $post_id, string $key, ?string $value ): int {
		$this->query( $this->prepare( 'INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES (%d, %s, ', $post_id, $key ) . ( null === $value ? 'NULL' : $this->prepare( '%s', $value ) ) . ')' );

		return $this->sqlite->lastInsertRowID();
	}

	/**
	 * Store a user, in the usermeta table and for get_userdata().
	 *
	 * @param int                 $user_id    User ID.
	 * @param string              $login      Login name.
	 * @param array<string, bool> $caps       Roles and rights.
	 * @param string              $registered Registration date.
	 * @return void
	 */
	public function add_test_user( int $user_id, string $login, array $caps, string $registered = '2026-01-01 00:00:00' ): void {
		$this->insert( 'wp_usermeta', array( 'user_id' => (string) $user_id, 'meta_key' => 'wp_capabilities', 'meta_value' => serialize( $caps ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- As WordPress stores it.
		$GLOBALS['es_optimizer_test']['users'][ $user_id ] = array( 'login' => $login, 'email' => $login . '@site.example', 'registered' => $registered, 'caps' => $caps );
	}

	/**
	 * List the stored meta as "post|key|value" lines, in the order in which it was stored.
	 *
	 * @return array<int, string> Lines.
	 */
	public function meta_lines(): array {
		return $this->get_col( "SELECT post_id || '|' || meta_key || '|' || COALESCE(meta_value, 'NULL') FROM wp_postmeta ORDER BY meta_id" );
	}

	/**
	 * List the stored options as "name|value|flag" lines, by name.
	 *
	 * @return array<int, string> Lines.
	 */
	public function option_lines(): array {
		return $this->get_col( "SELECT option_name || '|' || option_value || '|' || autoload FROM wp_options ORDER BY option_name" );
	}

	/**
	 * Delete an option's row, for delete_option().
	 *
	 * @param string $name Name.
	 * @return void
	 */
	public function forget_option( string $name ): void {
		$this->query( $this->prepare( 'DELETE FROM wp_options WHERE option_name = %s', $name ) );
	}

	/**
	 * Store autoload flags, for wp_set_option_autoload_values().
	 *
	 * @param array<array-key, bool> $flags Whether each option is autoloaded.
	 * @return void
	 */
	public function set_flags( array $flags ): void {
		foreach ( $flags as $name => $flag ) {
			$this->query( $this->prepare( 'UPDATE wp_options SET autoload = %s WHERE option_name = %s', $flag ? 'on' : 'off', (string) $name ) );
		}
	}
}
