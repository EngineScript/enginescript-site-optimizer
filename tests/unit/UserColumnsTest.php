<?php
/**
 * Tests for the columns on WordPress's list of users.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/user-columns.php, whose queries run on a database in memory. Each test uses user IDs of its
 * own, because the numbers of orders are kept for the request.
 */
final class UserColumnsTest extends EsOptimizerTestCase {

	private const BOTH = array(
		'es_optimizer_registered' => 'Registered',
		'es_optimizer_orders'     => 'Orders',
	);

	private const UNKNOWN = '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">Unknown</span>';

	/**
	 * Database.
	 *
	 * @var Es_Optimizer_Test_Sqlite
	 */
	private $database;

	/**
	 * Start with both columns, a person who may edit orders, and a shop without orders.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database  = new Es_Optimizer_Test_Sqlite();
		$GLOBALS['wpdb'] = $this->database;
		$this->database->query( 'CREATE TABLE wp_wc_orders (id INTEGER PRIMARY KEY AUTOINCREMENT, type TEXT, status TEXT, customer_id INTEGER)' );
		$this->database->query( 'CREATE TABLE wp_users (ID INTEGER PRIMARY KEY, user_login TEXT)' );
		$this->store_options( array( 'show_user_registered' => 1, 'show_user_orders' => 1 ) );
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'list_users', 'edit_shop_orders' );
	}

	/**
	 * Leave no list and no database behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wp_list_table'], $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/**
	 * Store an order, in WooCommerce's own tables or as a post.
	 *
	 * @param int    $customer User ID, or 0 for a guest.
	 * @param string $status   Status.
	 * @param string $type     Order type.
	 * @return void
	 */
	private function add_order( int $customer, string $status = 'wc-completed', string $type = 'shop_order' ): void {
		if ( $GLOBALS['es_optimizer_test']['hpos'] ?? false ) {
			$this->database->insert( 'wp_wc_orders', array( 'type' => $type, 'status' => $status, 'customer_id' => (string) $customer ) );

			return;
		}

		$this->database->add_test_meta( $this->database->add_test_post( $type, $status ), '_customer_user', (string) $customer );
	}

	/**
	 * List the users in the order of a click on a heading.
	 *
	 * @param array<string, mixed> $args Arguments of the list.
	 * @return array<int, string|null> Login names.
	 */
	private function listed( array $args ): array {
		$query = new WP_User_Query( es_optimizer_filter_user_list_args( $args ) );
		es_optimizer_order_users_by_orders( $query );

		return $this->database->get_col( 'SELECT user_login ' . $query->query_from . ' WHERE 1=1 ' . $query->query_orderby );
	}

	/**
	 * Nothing is added to the list while both settings are off, and nothing to the list of a whole network.
	 *
	 * @return void
	 */
	public function test_when_the_list_is_changed(): void {
		$GLOBALS['es_optimizer_test']['network_admin'] = true;
		es_optimizer_init_user_columns();
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['hooks'] );

		$GLOBALS['es_optimizer_test']['network_admin'] = false;
		$this->store_options( array() );
		es_optimizer_init_user_columns();
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['hooks'] );

		$this->store_options( array( 'show_user_registered' => 1 ) );
		es_optimizer_init_user_columns();
		$this->assertEquals(
			array(
				'manage_users_columns'          => array( 10 => array( array( 'callback' => 'es_optimizer_add_user_columns', 'args' => 1 ) ) ),
				'manage_users_sortable_columns' => array( 10 => array( array( 'callback' => 'es_optimizer_sort_user_columns', 'args' => 1 ) ) ),
				'manage_users_custom_column'    => array( 10 => array( array( 'callback' => 'es_optimizer_fill_user_column', 'args' => 3 ) ) ),
				'users_list_table_query_args'   => array( 10 => array( array( 'callback' => 'es_optimizer_filter_user_list_args', 'args' => 1 ) ) ),
				'pre_user_query'                => array( 10 => array( array( 'callback' => 'es_optimizer_order_users_by_orders', 'args' => 1 ) ) ),
			),
			$GLOBALS['es_optimizer_test']['hooks']
		);
	}

	/**
	 * Each setting adds its column, and the number of orders is only for people who may edit orders.
	 *
	 * @return void
	 */
	public function test_who_sees_which_column(): void {
		$this->assertSame( self::BOTH, es_optimizer_get_user_columns() );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'list_users', 'manage_options' );
		$this->assertSame( array( 'es_optimizer_registered' => 'Registered' ), es_optimizer_get_user_columns() );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'edit_shop_orders' );
		$this->store_options( array( 'show_user_orders' => 1 ) );
		$this->assertSame( array( 'es_optimizer_orders' => 'Orders' ), es_optimizer_get_user_columns() );
	}

	/**
	 * The columns stand after the others, and the first click on a heading shows the highest values first.
	 *
	 * @return void
	 */
	public function test_columns_and_headings(): void {
		$this->assertSame( array( 'username' => 'Username', 'posts' => 'Posts' ) + self::BOTH, es_optimizer_add_user_columns( array( 'username' => 'Username', 'posts' => 'Posts' ) ) );
		$this->assertSame(
			array(
				'username'                => 'login',
				'es_optimizer_registered' => array( 'registered', true, 'Registered', 'Table ordered by registration date.' ),
				'es_optimizer_orders'     => array( 'es_optimizer_orders', true, 'Orders', 'Table ordered by number of orders.' ),
			),
			es_optimizer_sort_user_columns( array( 'username' => 'login' ) )
		);

		$this->store_options( array( 'show_user_registered' => 1 ) );
		$this->assertSame( array( 'es_optimizer_registered' ), array_keys( es_optimizer_sort_user_columns( array() ) ) );

		// Another plugin's filter can return anything.
		$this->assertNull( es_optimizer_add_user_columns( null ) );
		$this->assertSame( '', es_optimizer_sort_user_columns( '' ) );
		$this->assertFalse( es_optimizer_filter_user_list_args( false ) );
	}

	/**
	 * Sorting by date or orders has a fixed order among equals; every other sorting stays as WordPress has it.
	 *
	 * @return void
	 */
	public function test_arguments_of_the_list(): void {
		$args = array( 'number' => 20, 'role' => 'customer' );

		$this->assertSame( array( 'number' => 20, 'role' => 'customer', 'orderby' => array( 'registered' => 'DESC', 'login' => 'ASC' ), 'order' => 'desc' ), es_optimizer_filter_user_list_args( $args + array( 'orderby' => 'registered', 'order' => 'desc' ) ) );
		$this->assertSame( array( 'registered' => 'ASC', 'login' => 'ASC' ), es_optimizer_filter_user_list_args( array( 'orderby' => 'registered' ) )['orderby'] );
		$this->assertSame(
			array( 'number' => 20, 'role' => 'customer', 'orderby' => 'login', 'order' => 'ASC', 'es_optimizer_orders' => 'DESC', 'cache_results' => false ),
			es_optimizer_filter_user_list_args( $args + array( 'orderby' => 'es_optimizer_orders', 'order' => 'DESC' ) )
		);

		// The address can hold anything.
		foreach ( array( 'asc', '', 'desc; DROP TABLE wp_users', array( 'desc' ) ) as $order ) {
			$this->assertSame( 'ASC', es_optimizer_filter_user_list_args( array( 'orderby' => 'es_optimizer_orders', 'order' => $order ) )['es_optimizer_orders'] );
		}

		foreach ( array( $args, $args + array( 'orderby' => 'email', 'order' => 'desc' ), $args + array( 'orderby' => array( 'registered' ) ), null, (object) array( 'orderby' => 'registered' ) ) as $other ) {
			$this->assertSame( $other, es_optimizer_filter_user_list_args( $other ) );
		}

		$this->store_options( array() );
		foreach ( array( 'registered', 'es_optimizer_orders' ) as $column ) {
			$this->assertSame( array( 'orderby' => $column ), es_optimizer_filter_user_list_args( array( 'orderby' => $column ) ), 'A column that is off sorts nothing.' );
		}
	}

	/**
	 * Both order storages.
	 *
	 * @return array<string, array{0: bool}> Whether WooCommerce keeps orders in its own tables.
	 */
	public static function storages(): array {
		return array(
			'own tables' => array( true ),
			'posts'      => array( false ),
		);
	}

	/**
	 * Accounts without orders are in the list too, and equal numbers follow each other by username.
	 *
	 * @param bool $hpos Whether WooCommerce keeps orders in its own tables.
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_sorting_by_orders( bool $hpos ): void {
		$GLOBALS['es_optimizer_test']['hpos'] = $hpos;
		foreach ( array( 'zoe', 'bea', 'max', 'amy', 'tom' ) as $id => $login ) {
			$this->database->insert( 'wp_users', array( 'ID' => (string) ( $id + 1 ), 'user_login' => $login ) );
		}
		foreach ( array( 1, 1, 1, 2, 4, 0, 0, 0, 0, 99 ) as $customer ) {
			$this->add_order( $customer );
		}

		$this->assertSame( array( 'zoe', 'amy', 'bea', 'max', 'tom' ), $this->listed( array( 'orderby' => 'es_optimizer_orders', 'order' => 'desc' ) ) );
		$this->assertSame( array( 'max', 'tom', 'amy', 'bea', 'zoe' ), $this->listed( array( 'orderby' => 'es_optimizer_orders', 'order' => 'asc' ) ) );

		// Another user query on the same page is left alone.
		$this->assertSame( array( 'amy', 'bea', 'max', 'tom', 'zoe' ), $this->listed( array( 'orderby' => 'login' ) ) );
		$query = new WP_User_Query( array( 'es_optimizer_orders' => 'DESC; DROP TABLE wp_users' ) );
		es_optimizer_order_users_by_orders( $query );
		$this->assertSame( 'FROM wp_users', $query->query_from );

		unset( $GLOBALS['wpdb'] );
		$query = new WP_User_Query( array( 'es_optimizer_orders' => 'DESC' ) );
		es_optimizer_order_users_by_orders( $query );
		$this->assertSame( 'FROM wp_users', $query->query_from );
	}

	/**
	 * The number is that of WooCommerce's list of orders: no refunds, nothing in the Trash, no unfinished checkout.
	 *
	 * @param bool $hpos Whether WooCommerce keeps orders in its own tables.
	 * @return void
	 */
	#[DataProvider( 'storages' )]
	public function test_which_orders_count( bool $hpos ): void {
		$GLOBALS['es_optimizer_test']['hpos'] = $hpos;
		$this->add_order( 11 );
		$this->add_order( 11, 'wc-processing' );
		$this->add_order( 12 );
		$this->add_order( 11, 'wc-checkout-draft' );
		$this->add_order( 11, 'trash' );
		$this->add_order( 11, 'auto-draft' );
		$this->add_order( 11, '' );
		$this->add_order( 11, 'wc-completed', 'shop_order_refund' );
		$this->add_order( 11, 'draft' );
		$this->add_order( 14 );

		$this->assertSame( array( 11 => 2, 12 => 1, 13 => 0 ), es_optimizer_count_user_orders( array( 11, 12, 13 ) ) );
		$query = es_optimizer_get_user_orders_query( $this->database );
		$this->assertSame( array( 11 => '2', 12 => '1', 14 => '1' ), array_column( $this->database->get_results( $this->database->prepare( $query['sql'], $query['args'] ) ), 'total', 'user_id' ), 'Without IDs, every customer.' );

		// Another plugin can add a status, or take all of them away.
		$GLOBALS['es_optimizer_test']['order_statuses']  = array( 'wc-completed', 'shipped', 7 );
		$GLOBALS['es_optimizer_test']['listed_statuses'] = array( 'shipped', '7' );
		$this->add_order( 11, 'shipped' );
		$this->assertSame( array( 11 => 1 ), es_optimizer_count_user_orders( array( 11 ) ) );
		$GLOBALS['es_optimizer_test']['order_statuses'] = array();
		$this->assertSame( array( 11 => 0 ), es_optimizer_count_user_orders( array( 11 ) ) );
	}

	/**
	 * The index is named only where the table has it, and only for orders that are stored as posts.
	 *
	 * @return void
	 */
	public function test_index_of_the_customers(): void {
		$this->assertStringContainsString( ' FROM %i c FORCE INDEX (meta_key) INNER JOIN ', es_optimizer_get_user_orders_query( $this->database )['sql'] );

		$this->database->indexes = array( 'PRIMARY', 'post_id' );
		$this->assertStringContainsString( ' FROM %i c INNER JOIN ', es_optimizer_get_user_orders_query( $this->database )['sql'] );

		$GLOBALS['es_optimizer_test']['hpos'] = true;
		$asked                                = count( $this->database->queries );
		$this->assertStringNotContainsString( 'INDEX', es_optimizer_get_user_orders_query( $this->database )['sql'] );
		$this->assertCount( $asked, $this->database->queries );
	}

	/**
	 * The numbers of a page are read with one query, and a number links to the orders in the storage that is in use.
	 *
	 * @return void
	 */
	public function test_cells_with_orders(): void {
		$GLOBALS['es_optimizer_test']['hpos'] = true;
		$GLOBALS['wp_list_table']             = new WP_List_Table( array( 21 => new WP_User( 'amy', 21 ), 22 => new WP_User( 'bea', 22 ), 23 => new WP_User( 'max', 23 ), 'x' => 'not a user' ) );
		$this->add_order( 21 );
		foreach ( range( 1, 1200 ) as $order ) {
			$this->add_order( 22, 0 === $order % 2 ? 'wc-completed' : 'wc-processing' );
		}
		$this->add_order( 24 );
		$this->database->queries = array();

		$this->assertSame( '<a href="https://site.example/wp-admin/admin.php?page=wc-orders&amp;_customer_user=21"><span aria-hidden="true">1</span><span class="screen-reader-text">1 order of this customer</span></a>', es_optimizer_fill_user_column( '', 'es_optimizer_orders', 21 ) );
		$this->assertSame( '<a href="https://site.example/wp-admin/admin.php?page=wc-orders&amp;_customer_user=22"><span aria-hidden="true">1,200</span><span class="screen-reader-text">1,200 orders of this customer</span></a>', es_optimizer_fill_user_column( '', 'es_optimizer_orders', '22' ) );
		$this->assertSame( '0', es_optimizer_fill_user_column( '', 'es_optimizer_orders', 23 ) );
		$this->assertCount( 1, $this->database->queries );

		// An account that the list does not hold, and the other storage.
		$this->assertStringContainsString( '>1 order of this customer<', es_optimizer_fill_user_column( '', 'es_optimizer_orders', 24 ) );
		$this->assertCount( 2, $this->database->queries );
		$GLOBALS['es_optimizer_test']['hpos'] = false;
		$this->assertStringStartsWith( '<a href="https://site.example/wp-admin/edit.php?post_type=shop_order&amp;_customer_user=21">', es_optimizer_fill_user_column( '', 'es_optimizer_orders', 21 ) );
	}

	/**
	 * A failed query is not shown as no orders, and is not asked again for each account.
	 *
	 * @return void
	 */
	public function test_orders_that_cannot_be_read(): void {
		$GLOBALS['es_optimizer_test']['hpos'] = true;
		$GLOBALS['wp_list_table']             = new WP_List_Table( array( new WP_User( 'amy', 31 ), new WP_User( 'bea', 32 ) ) );
		$this->add_order( 31 );
		$this->database->failing = array( 'COUNT(*)' );
		$this->database->queries = array();

		$this->assertSame( self::UNKNOWN, es_optimizer_fill_user_column( '', 'es_optimizer_orders', 31 ) );
		$this->assertSame( self::UNKNOWN, es_optimizer_fill_user_column( '', 'es_optimizer_orders', 32 ) );
		$this->assertCount( 1, $this->database->queries );

		$this->assertNull( es_optimizer_count_user_orders( array() ) );
		unset( $GLOBALS['wpdb'], $GLOBALS['wp_list_table'] );
		$this->assertNull( es_optimizer_count_user_orders( array( 31 ) ) );
		$this->assertSame( self::UNKNOWN, es_optimizer_fill_user_column( '', 'es_optimizer_orders', 33 ) );
	}

	/**
	 * The date is in the format of the site, and an account without one says so. Other columns are left alone.
	 *
	 * @return void
	 */
	public function test_cells_with_the_date(): void {
		update_option( 'date_format', 'j. M <b>Y</b>' );
		$GLOBALS['es_optimizer_test']['users'] = array(
			41 => array( 'login' => 'amy', 'registered' => '2024-02-29 23:59:59' ),
			42 => array( 'login' => 'bea', 'registered' => '0000-00-00 00:00:00' ),
			43 => array( 'login' => 'max', 'registered' => '' ),
		);

		$this->assertSame( '29. Feb &lt;b&gt;2024&lt;/b&gt;', es_optimizer_fill_user_column( '', 'es_optimizer_registered', 41 ) );
		// The stored date is in UTC, also where another plugin has changed the timezone of PHP.
		$timezone = date_default_timezone_get();
		date_default_timezone_set( 'America/New_York' );
		$cell = es_optimizer_fill_user_column( '', 'es_optimizer_registered', 41 );
		date_default_timezone_set( $timezone );
		$this->assertSame( '29. Feb &lt;b&gt;2024&lt;/b&gt;', $cell );
		foreach ( array( 42, 43, 44, 'x' ) as $user_id ) {
			$this->assertSame( self::UNKNOWN, es_optimizer_fill_user_column( '', 'es_optimizer_registered', $user_id ) );
		}
		delete_option( 'date_format' );

		$this->assertSame( '<i>other</i>', es_optimizer_fill_user_column( '<i>other</i>', 'user_jetpack', 41 ) );
		$this->assertNull( es_optimizer_fill_user_column( null, null, null ) );
	}
}
