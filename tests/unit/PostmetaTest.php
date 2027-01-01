<?php
/**
 * Tests for the post meta data layer: post types, locked keys, the scan, ACF
 * fields, who writes a key, the block list and its filter, and the save recording.
 *
 * Real meta writes, real ACF field groups, and the SQL on a real database are
 * covered by the generated WordPress suite and the browser and server tests.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/postmeta.php with the doubles from the bootstrap.
 */
final class PostmetaTest extends EsOptimizerTestCase {

	/**
	 * Start each test with no post meta options, and with the block list and recording autoloaded while stored.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->forget_meta_options();
		$GLOBALS['es_optimizer_test']['alloptions_from'] = array( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION, ES_SITE_OPTIMIZER_META_RECORDING_OPTION );
	}

	/**
	 * Remove the database double and the post meta options after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		$this->forget_meta_options();
		parent::tearDown();
	}

	/**
	 * Delete the post meta options.
	 *
	 * @return void
	 */
	private function forget_meta_options(): void {
		foreach ( array( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION, ES_SITE_OPTIMIZER_META_RECORDING_OPTION, ES_SITE_OPTIMIZER_META_WRITES_OPTION ) as $option ) {
			unset( $GLOBALS['es_optimizer_test_options'][ $option ] );
		}
	}

	/**
	 * Set a database double that answers each query from a callable.
	 *
	 * @param callable|null $results_for Rows for each get_results() query.
	 * @param mixed         $count       Answer of get_var().
	 * @return wpdb The double.
	 */
	private function database( ?callable $results_for = null, mixed $count = 0 ): wpdb {
		$database              = new wpdb();
		$database->posts       = 'wp_posts';
		$database->postmeta    = 'wp_postmeta';
		$database->var         = $count;
		$database->results_for = $results_for ?? static fn (): array => array();
		$GLOBALS['wpdb']       = $database;

		return $database;
	}

	/**
	 * An ACF definition row as the database returns it.
	 *
	 * @param int    $id     Post ID.
	 * @param string $name   Post name: the field key, or a group key.
	 * @param string $title  Label or title.
	 * @param int    $parent Parent ID.
	 * @param string $type   'acf-field' or 'acf-field-group'.
	 * @param string $status Post status.
	 * @return array<string, mixed> Row.
	 */
	private function acf_row( int $id, string $name, string $title, int $parent, string $type = 'acf-field', string $status = 'publish' ): array {
		return array(
			'ID'          => (string) $id,
			'post_name'   => $name,
			'post_title'  => $title,
			'post_parent' => (string) $parent,
			'post_type'   => $type,
			'post_status' => $status,
		);
	}

	/**
	 * Evidence with no sources, ACF fields, writers, or code results.
	 *
	 * @param array<string, mixed> $overrides Parts to set.
	 * @return array{sources: array<int, array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string}>, acf: array<string, array{field: string, label: string, group: string, group_id: int, status: string}>, writers: array<string, string>, code: array<array-key, array{found: array<int, string>, searched: bool}>, rest: array<int, string>} Evidence.
	 */
	private function context( array $overrides = array() ): array {
		return array_merge(
			array(
				'sources' => array(),
				'acf'     => array(),
				'writers' => array(),
				'code'    => array(),
				'rest'    => array(),
			),
			$overrides
		);
	}

	/**
	 * A plugin or theme as es_optimizer_autoload_get_sources() describes it.
	 *
	 * @param string $slug   Folder.
	 * @param string $name   Name.
	 * @param bool   $active Whether it is active.
	 * @param string $type   'plugin' or 'theme'.
	 * @return array{type: string, slug: string, name: string, active: bool, keys: array<int, string>, path: string} Source.
	 */
	private function source( string $slug, string $name, bool $active, string $type = 'plugin' ): array {
		return array(
			'type'   => $type,
			'slug'   => $slug,
			'name'   => $name,
			'active' => $active,
			'keys'   => es_optimizer_autoload_source_keys( $slug, '' ),
			'path'   => '/srv/wp/wp-content/plugins/' . $slug,
		);
	}

	/**
	 * Post types with an admin screen are listed by label, and the shown type falls back to products, then posts, then the first.
	 *
	 * @return void
	 */
	public function test_post_types_and_the_choice_of_one(): void {
		$GLOBALS['es_optimizer_test']['post_types'] = array(
			'post'    => 'Posts',
			'page'    => 'Pages',
			'product' => 'Products',
		);
		$types = es_optimizer_meta_post_types();

		$this->assertSame( array( 'post' => 'Posts', 'page' => 'Pages', 'product' => 'Products' ), $types );
		$this->assertSame( array( array( 'show_ui' => true ), 'objects' ), $GLOBALS['es_optimizer_test']['post_type_query'] );
		$this->assertSame( 'page', es_optimizer_meta_choose_post_type( 'page', $types ) );
		$this->assertSame( 'product', es_optimizer_meta_choose_post_type( 'missing', $types ) );
		$this->assertSame( 'post', es_optimizer_meta_choose_post_type( '', array( 'page' => 'Pages', 'post' => 'Posts' ) ) );
		$this->assertSame( 'page', es_optimizer_meta_choose_post_type( '', array( 'page' => 'Pages' ) ) );
		$this->assertSame( '', es_optimizer_meta_choose_post_type( 'post', array() ) );
		$this->assertSame( array(), es_optimizer_meta_read_post_types( 'not a list' ) );
		$this->assertSame( array( 'book' => 'Books' ), es_optimizer_meta_read_post_types( array( 'junk' => 'x', 'book' => new WP_Post_Type( 'book', 'Books' ) ) ) );
	}

	/**
	 * WordPress, WooCommerce, and this plugin's keys are locked; anything else may be blocked.
	 *
	 * @return void
	 */
	public function test_locked_keys(): void {
		foreach ( array( '_edit_lock', '_thumbnail_id', 'footnotes', '_wp_page_template', '_wp_old_slug', '_oembed_abc', '_menu_item_type', '_es_optimizer_x' ) as $key ) {
			$this->assertSame( 'core', es_optimizer_meta_known_owner( $key ), $key );
			$this->assertTrue( es_optimizer_meta_is_locked( $key ), $key );
		}

		foreach ( array( '_sku', '_price', 'total_sales', '_stock_status', 'attribute_pa_color', '_cogs_total_value' ) as $key ) {
			$this->assertSame( 'woocommerce', es_optimizer_meta_known_owner( $key ), $key );
		}

		foreach ( array( 'old_theme_subtitle', '_old_theme_subtitle', '_wpx', 'wp_custom', 'sku', '_edit_lockx', 'attribute' ) as $key ) {
			$this->assertNull( es_optimizer_meta_known_owner( $key ), $key );
			$this->assertFalse( es_optimizer_meta_is_locked( $key ), $key );
		}
	}

	/**
	 * The scan counts posts and keys of one type, leaves out unsaved drafts, and keeps numeric keys as text.
	 *
	 * @return void
	 */
	public function test_scan_counts_the_keys_of_a_post_type(): void {
		$database = $this->database(
			static fn (): array => array(
				array( 'meta_key' => 'old_theme_subtitle', 'posts' => '40', 'empty_values' => '12', 'bytes' => '900' ),
				array( 'meta_key' => 123, 'posts' => '2', 'empty_values' => '0', 'bytes' => '6' ),
				'not a row',
				array( 'posts' => '1' ),
			),
			'50'
		);

		$scan = es_optimizer_meta_scan( 'product' );

		$this->assertSame( 50, $scan['posts'] );
		$this->assertSame(
			array(
				array( 'key' => 'old_theme_subtitle', 'posts' => 40, 'empty' => 12, 'bytes' => 900 ),
				array( 'key' => '123', 'posts' => 2, 'empty' => 0, 'bytes' => 6 ),
			),
			$scan['keys']
		);
		$this->assertGreaterThan( 0, $scan['time'] );
		$this->assertStringContainsString( "post_type = product AND p.post_status <> 'auto-draft'", $database->queries[0] );
		$this->assertStringContainsString( 'GROUP BY pm.meta_key ORDER BY posts DESC, pm.meta_key ASC LIMIT 5000', $database->queries[0] );
	}

	/**
	 * A scan that cannot read the database gives nothing.
	 *
	 * @return void
	 */
	public function test_scan_failures(): void {
		$this->assertNull( es_optimizer_meta_scan( 'post' ), 'No database object.' );

		$this->database( static fn (): ?array => null, '3' );
		$this->assertNull( es_optimizer_meta_scan( 'post' ), 'The key query failed.' );

		$this->database( null, null );
		$this->assertNull( es_optimizer_meta_scan( 'post' ), 'The count failed.' );
		$this->assertFalse( es_optimizer_meta_rescan( 'post' ) );
		$this->assertArrayNotHasKey( ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT, $GLOBALS['es_optimizer_test']['transients'] ?? array() );
	}

	/**
	 * A rescan keeps the scan with its ACF fields for each post type, and the kept scan is read back defensively.
	 *
	 * @return void
	 */
	public function test_rescan_keeps_each_post_type(): void {
		$this->assertNull( es_optimizer_meta_get_scan( 'product' ), 'Nothing kept yet.' );

		$this->database(
			static fn ( string $sql ): array => match ( true ) {
				str_contains( $sql, 'MAX(pm.meta_value)' ) => array( array( 'meta_key' => '_subtitle', 'field_key' => 'field_abc123' ) ),
				str_contains( $sql, 'post_name IN' ) => array( array( 'ID' => '7', 'post_name' => 'field_abc123', 'post_title' => 'Subtitle', 'post_parent' => '5', 'post_type' => 'acf-field', 'post_status' => 'publish' ) ),
				str_contains( $sql, 'ID IN' ) => array( array( 'ID' => '5', 'post_name' => 'group_1', 'post_title' => 'Old theme', 'post_parent' => '0', 'post_type' => 'acf-field-group', 'post_status' => 'publish' ) ),
				default => array( array( 'meta_key' => 'subtitle', 'posts' => '3', 'empty_values' => '1', 'bytes' => '30' ) ),
			},
			'3'
		);
		$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT ] = array( 'post' => array( 'keys' => array() ) );

		$this->assertTrue( es_optimizer_meta_rescan( 'product' ) );

		$scan = es_optimizer_meta_get_scan( 'product' );

		$this->assertSame( array( array( 'key' => 'subtitle', 'posts' => 3, 'empty' => 1, 'bytes' => 30 ) ), $scan['keys'] );
		$this->assertSame( 'Old theme', $scan['acf']['subtitle']['group'] );
		$this->assertSame( 'active', $scan['acf']['_subtitle']['status'] );
		$this->assertNotNull( es_optimizer_meta_get_scan( 'post' ), 'Another type\'s scan is kept.' );

		$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT ] = array(
			'product' => array(
				'posts'   => 'x',
				'keys'    => array( array( 'key' => 'a', 'posts' => '1' ), 'junk' ),
				'acf'     => array(
					'a'   => array( 'field' => 'field_a', 'status' => 'odd' ),
					'b'   => 'junk',
					'c'   => array( 'field' => 3 ),
					'123' => array( 'field' => 'field_n', 'label' => 'N', 'group' => 'G', 'group_id' => '9', 'status' => 'inactive' ),
				),
				'seconds' => 'slow',
			),
			'page'    => array( 'keys' => 'junk' ),
			'post'    => 'junk',
		);

		$scan = es_optimizer_meta_get_scan( 'product' );

		$this->assertSame( 0, $scan['posts'] );
		$this->assertSame( array( array( 'key' => 'a', 'posts' => 1, 'empty' => 0, 'bytes' => 0 ) ), $scan['keys'] );
		$this->assertSame( array( 'a', '123' ), array_map( 'strval', array_keys( $scan['acf'] ) ) );
		$this->assertSame( 'missing', $scan['acf']['a']['status'], 'An unknown status reads as missing.' );
		$this->assertSame( array( 'field' => 'field_n', 'label' => 'N', 'group' => 'G', 'group_id' => 9, 'status' => 'inactive' ), $scan['acf']['123'] );
		$this->assertSame( 0.0, $scan['seconds'] );
		$this->assertNull( es_optimizer_meta_get_scan( 'page' ) );
		$this->assertNull( es_optimizer_meta_get_scan( 'post' ) );

		$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT ] = 'junk';
		$this->assertNull( es_optimizer_meta_get_scan( 'product' ) );
	}

	/**
	 * ACF fields map to their groups through nested fields, with active, inactive, and missing groups.
	 *
	 * @return void
	 */
	public function test_acf_fields_map_to_their_groups(): void {
		$posts = array();

		foreach (
			array(
				$this->acf_row( 1, 'group_old', 'Old theme', 0, 'acf-field-group' ),
				$this->acf_row( 2, 'group_off', 'Switched off', 0, 'acf-field-group', 'acf-disabled' ),
				$this->acf_row( 3, 'group_bin', 'Binned', 0, 'acf-field-group', 'trash' ),
				$this->acf_row( 10, 'field_subtitle', 'Subtitle', 1 ),
				$this->acf_row( 11, 'field_repeater', 'Specs', 1 ),
				$this->acf_row( 12, 'field_spec_row', 'Spec', 11 ),
				$this->acf_row( 13, 'field_disabled', 'Banner', 2 ),
				$this->acf_row( 14, 'field_binned', 'Badge', 3 ),
				$this->acf_row( 15, 'field_orphan', 'Lost', 99 ),
				$this->acf_row( 16, 'field_loop_a', 'Loop A', 17 ),
				$this->acf_row( 17, 'field_loop_b', 'Loop B', 16 ),
			) as $row
		) {
			$post                       = es_optimizer_meta_read_acf_post( $row );
			$posts[ '#' . $post['id'] ] = $post;

			if ( 'acf-field' === $post['type'] ) {
				$posts[ $post['name'] ] = $post;
			}
		}

		$fields = es_optimizer_meta_map_acf_fields(
			array(
				'_subtitle'       => 'field_subtitle',
				'_specs_0_spec'   => 'field_spec_row',
				'_banner'         => 'field_disabled',
				'_badge'          => 'field_binned',
				'_lost'           => 'field_orphan',
				'_loop'           => 'field_loop_a',
				'_coded'          => 'field_in_php',
				'__under'         => 'field_subtitle',
			),
			$posts
		);

		$this->assertSame( array( 'field' => 'field_subtitle', 'label' => 'Subtitle', 'group' => 'Old theme', 'group_id' => 1, 'status' => 'active' ), $fields['subtitle'] );
		$this->assertSame( $fields['subtitle'], $fields['_subtitle'], 'The value key and its companion map alike.' );
		$this->assertSame( 'Old theme', $fields['specs_0_spec']['group'], 'A sub-field reaches its group through its parent field.' );
		$this->assertSame( 'Spec', $fields['specs_0_spec']['label'] );
		$this->assertSame( 'inactive', $fields['banner']['status'] );
		$this->assertSame( 'inactive', $fields['badge']['status'], 'A binned group writes nothing.' );
		$this->assertSame( array( 'field' => 'field_orphan', 'label' => 'Lost', 'group' => '', 'group_id' => 0, 'status' => 'missing' ), $fields['lost'] );
		$this->assertSame( 'missing', $fields['loop']['status'], 'A loop of parents ends.' );
		$this->assertSame( array( 'field' => 'field_in_php', 'label' => '', 'group' => '', 'group_id' => 0, 'status' => 'missing' ), $fields['coded'] );
		$this->assertSame( 'Subtitle', $fields['_under']['label'], 'A field whose own name starts with "_".' );
	}

	/**
	 * The ACF lookup reads field keys from the companions, then the definitions and their parents, with placeholders only.
	 *
	 * @return void
	 */
	public function test_acf_lookup_queries(): void {
		$this->assertSame( array(), es_optimizer_meta_acf_fields( 'product' ), 'No database object.' );
		$this->assertSame( array(), es_optimizer_meta_acf_posts( array( 'field_a' ) ) );

		$database = $this->database(
			static fn ( string $sql ): ?array => match ( true ) {
				str_contains( $sql, 'MAX(pm.meta_value)' ) => array(
					array( 'meta_key' => '_subtitle', 'field_key' => 'field_abc123' ),
					array( 'meta_key' => '_bad', 'field_key' => 'field_ab!c' ),
					array( 'meta_key' => '_', 'field_key' => 'field_short' ),
					array( 'meta_key' => '_long', 'field_key' => 'field_' . str_repeat( 'a', 65 ) ),
				),
				str_contains( $sql, 'post_name IN' ) => array( array( 'ID' => '7', 'post_name' => 'field_abc123', 'post_title' => 'Subtitle', 'post_parent' => '5', 'post_type' => 'acf-field', 'post_status' => 'publish' ) ),
				default => null,
			}
		);

		$fields = es_optimizer_meta_acf_fields( 'product' );

		$this->assertSame( array( '_subtitle', 'subtitle' ), array_keys( $fields ), 'Only well-formed field keys count.' );
		$this->assertSame( 'missing', $fields['subtitle']['status'], 'The parent could not be read.' );
		$this->assertStringContainsString( 'pm.meta_key LIKE \\_% AND pm.meta_value LIKE field\\_%', $database->queries[0] );
		$this->assertStringContainsString( "post_type IN ('acf-field', 'acf-field-group') AND post_name IN (field_abc123)", $database->queries[1] );
		$this->assertStringContainsString( 'AND ID IN (5)', $database->queries[2] );
		$this->assertSame( array(), es_optimizer_meta_acf_posts( array() ), 'No field keys, no query.' );
		$this->assertCount( 3, $database->queries );
		$this->assertSame( array(), es_optimizer_meta_acf_rows( $database, 'ID', array() ) );
	}

	/**
	 * Who writes a key: locked owners, ACF field groups, recorded writers, the code search, name prefixes, and nothing.
	 *
	 * @return void
	 */
	public function test_describing_who_writes_a_key(): void {
		$builder = $this->source( 'old-builder', 'Old Builder', false );
		$seo     = $this->source( 'seo-tool', 'SEO Tool', true );
		$theme   = $this->source( 'shop-theme', 'Shop Theme', true, 'theme' );

		$this->assertSame( array( 'type' => 'woocommerce', 'label' => 'WooCommerce (locked)', 'active' => true, 'group_id' => 0 ), es_optimizer_meta_describe_key( '_price', $this->context() ) );
		$this->assertSame( 'WordPress (locked)', es_optimizer_meta_describe_key( '_edit_lock', $this->context() )['label'] );

		$acf = array(
			'subtitle' => array( 'field' => 'field_a', 'label' => 'Subtitle', 'group' => 'Old theme', 'group_id' => 5, 'status' => 'active' ),
			'banner'   => array( 'field' => 'field_b', 'label' => 'Banner', 'group' => 'Off', 'group_id' => 6, 'status' => 'inactive' ),
			'coded'    => array( 'field' => 'field_c', 'label' => '', 'group' => '', 'group_id' => 0, 'status' => 'missing' ),
		);

		$this->assertSame( array( 'type' => 'acf', 'label' => 'ACF field "Subtitle" in the active field group "Old theme"', 'active' => true, 'group_id' => 5 ), es_optimizer_meta_describe_key( 'subtitle', $this->context( array( 'acf' => $acf ) ) ) );
		$this->assertSame( array( 'type' => 'acf', 'label' => 'ACF field "Banner" in the inactive field group "Off"', 'active' => false, 'group_id' => 6 ), es_optimizer_meta_describe_key( 'banner', $this->context( array( 'acf' => $acf ) ) ) );
		$this->assertSame( array( 'type' => 'acf', 'label' => 'ACF field "field_c", defined in code or in a deleted field group', 'active' => true, 'group_id' => 0 ), es_optimizer_meta_describe_key( 'coded', $this->context( array( 'acf' => $acf ) ) ) );

		$sources = array( $builder, $seo, $theme );

		$this->assertSame( array( 'type' => 'plugin', 'label' => 'SEO Tool (active plugin)', 'active' => true, 'group_id' => 0 ), es_optimizer_meta_describe_key( 'odd_name', $this->context( array( 'sources' => $sources, 'writers' => array( 'odd_name' => 'plugin:seo-tool' ) ) ) ), 'A recorded writer wins.' );
		$this->assertSame( 'Shop Theme (active theme)', es_optimizer_meta_describe_key( 'layout', $this->context( array( 'sources' => $sources, 'code' => array( 'layout' => array( 'found' => array( 'theme:shop-theme' ), 'searched' => true ) ) ) ) )['label'], 'Then the code search.' );
		$this->assertSame( array( 'type' => 'plugin', 'label' => 'Old Builder (inactive plugin)', 'active' => false, 'group_id' => 0 ), es_optimizer_meta_describe_key( '_old_builder_layout', $this->context( array( 'sources' => $sources ) ) ), 'Then the name.' );
		$this->assertSame( array( 'type' => 'removed', 'label' => 'Code in plugin:gone, which is no longer installed', 'active' => true, 'group_id' => 0 ), es_optimizer_meta_describe_key( 'mystery', $this->context( array( 'sources' => $sources, 'writers' => array( 'mystery' => 'plugin:gone' ) ) ) ) );
		$this->assertSame( 'orphan', es_optimizer_meta_describe_key( 'mystery', $this->context( array( 'code' => array( 'mystery' => array( 'found' => array(), 'searched' => true ) ) ) ) )['type'] );
		$this->assertFalse( es_optimizer_meta_describe_key( 'mystery', $this->context( array( 'code' => array( 'mystery' => array( 'found' => array(), 'searched' => true ) ) ) ) )['active'] );
		$this->assertSame( array( 'type' => 'unknown', 'label' => 'Unknown, possibly a removed plugin or theme', 'active' => false, 'group_id' => 0 ), es_optimizer_meta_describe_key( 'mystery', $this->context( array( 'writers' => array( 'mystery' => 'core' ) ) ) ) );
	}

	/**
	 * The block list costs no query while it is not stored, and is read back defensively.
	 *
	 * @return void
	 */
	public function test_block_list_is_read_only_while_autoloaded(): void {
		$GLOBALS['es_optimizer_test']['alloptions_from'] = array();
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'post' => array( 'a' ) );

		$this->assertSame( array(), es_optimizer_meta_get_blocked(), 'Not autoloaded, so not read.' );

		$GLOBALS['es_optimizer_test']['alloptions_from'] = array( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array(
			'product' => array( 'old_key', '', 7, str_repeat( 'k', 256 ), str_repeat( 'k', 255 ) ),
			'page'    => array(),
			''        => array( 'x' ),
			3         => array( 'y' ),
			'post'    => 'junk',
		);

		$this->assertSame( array( 'product' => array( 'old_key', str_repeat( 'k', 255 ) ) ), es_optimizer_meta_get_blocked() );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = 'junk';
		$this->assertSame( array(), es_optimizer_meta_get_blocked() );
	}

	/**
	 * Blocking adds valid, unlocked, new keys, autoloads the list, and reports each skip.
	 *
	 * @return void
	 */
	public function test_block_adds_keys_and_reports_skips(): void {
		$result = es_optimizer_meta_block( 'product', array( 'old_key', 'old_key', '_price', '', 9, str_repeat( 'k', 256 ), "it's_%_ok" ) );

		$this->assertSame( array( 'old_key', "it's_%_ok" ), $result['changed'] );
		$this->assertSame( array( 'invalid' => 3, 'locked' => 1 ), $result['skipped'] );
		$this->assertSame( array( 'product' => array( 'old_key', "it's_%_ok" ) ), get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) );
		$this->assertTrue( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ], 'Autoloaded, so the filter needs no query.' );

		$again = es_optimizer_meta_block( 'product', array( 'old_key', 'new_key' ) );

		$this->assertSame( array( 'new_key' ), $again['changed'] );
		$this->assertSame( array( 'already_blocked' => 1 ), $again['skipped'] );
		$this->assertSame( array( 'changed' => array(), 'skipped' => array() ), es_optimizer_meta_block( 'product', 'not a list' ) );
		$this->assertSame( array( array( 'postmeta_block', 2, array( 'old_key', "it's_%_ok" ), 'product' ), array( 'postmeta_block', 1, array( 'new_key' ), 'product' ) ), self::history() );
	}

	/**
	 * Keys registered for the REST API, for every post type or for this one, are refused.
	 *
	 * @return void
	 */
	public function test_keys_registered_for_the_rest_api_are_refused(): void {
		$GLOBALS['es_optimizer_test']['registered_meta'] = array(
			''        => array(
				'shared_rest' => array( 'show_in_rest' => true ),
				'not_rest'    => array( 'show_in_rest' => false ),
				'odd'         => 'junk',
			),
			'product' => array(
				'product_rest' => array( 'show_in_rest' => array( 'schema' => array() ) ),
				'shared_rest'  => array( 'show_in_rest' => true ),
				123            => array( 'show_in_rest' => true ),
			),
		);

		$this->assertSame( array( 'shared_rest', 'product_rest', '123' ), es_optimizer_meta_rest_keys( 'product' ) );
		$this->assertSame( array( 'shared_rest' ), es_optimizer_meta_rest_keys( 'page' ) );
		$this->assertSame( array(), es_optimizer_meta_read_rest_keys( 'junk' ) );

		$result = es_optimizer_meta_block( 'product', array( 'product_rest', 'shared_rest', 'not_rest', '123' ) );

		$this->assertSame( array( 'not_rest' ), $result['changed'] );
		$this->assertSame( array( 'rest' => 3 ), $result['skipped'] );
		$this->assertSame( array( 'product_rest' ), es_optimizer_meta_block( 'page', array( 'product_rest' ) )['changed'], 'Registered for products only.' );
	}

	/**
	 * At most 100 keys change per request and 500 are blocked per post type; a failed save changes nothing.
	 *
	 * @return void
	 */
	public function test_block_limits_and_failure(): void {
		$many   = array_map( static fn ( int $index ): string => 'key_' . $index, range( 1, 105 ) );
		$result = es_optimizer_meta_block( 'product', $many );

		$this->assertCount( 100, $result['changed'] );
		$this->assertSame( array( 'invalid' => 5 ), $result['skipped'] );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'product' => array_map( static fn ( int $index ): string => 'full_' . $index, range( 1, 499 ) ) );
		$full = es_optimizer_meta_block( 'product', array( 'last', 'one_too_many' ) );

		$this->assertSame( array( 'last' ), $full['changed'] );
		$this->assertSame( array( 'over_limit' => 1 ), $full['skipped'] );

		$GLOBALS['es_optimizer_test']['fail_update'] = array( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION );
		$this->assertSame( array( 'changed' => array(), 'skipped' => array( 'failed' => 1 ) ), es_optimizer_meta_block( 'page', array( 'x' ) ) );
	}

	/**
	 * Unblocking lifts named or all keys, for one or every post type, and deletes the list when it is empty.
	 *
	 * @return void
	 */
	public function test_unblock(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array(
			'product' => array( 'a', 'b', 'c' ),
			'page'    => array( 'a' ),
		);

		$this->assertSame( array( 'changed' => array( 'a' ), 'skipped' => array( 'not_blocked' => 1 ) ), es_optimizer_meta_unblock( 'product', array( 'a', 'zz' ) ) );
		$this->assertSame( array( 'product' => array( 'b', 'c' ), 'page' => array( 'a' ) ), get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) );

		$this->assertSame( array( 'b', 'a' ), es_optimizer_meta_unblock( '', array( 'b', 'a' ) )['changed'], 'Every post type.' );
		$this->assertSame( array( 'product' => array( 'c' ) ), get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) );

		$this->assertSame( array( 'changed' => array( 'c' ), 'skipped' => array() ), es_optimizer_meta_unblock( 'product', null ) );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ), 'An empty list is deleted, so it is not autoloaded.' );
		$this->assertSame( array( 'changed' => array(), 'skipped' => array() ), es_optimizer_meta_unblock( '', null ) );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'product' => array( 'a', 'b' ) );
		$GLOBALS['es_optimizer_test']['fail_update'] = array( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION );
		$this->assertSame( array( 'changed' => array(), 'skipped' => array( 'failed' => 1 ) ), es_optimizer_meta_unblock( 'product', array( 'a' ) ) );
		$this->assertSame( array( array( 'postmeta_unblock', 1, array( 'a' ), 'product' ), array( 'postmeta_unblock', 2, array( 'b', 'a' ), '' ), array( 'postmeta_unblock', 1, array( 'c' ), 'product' ) ), self::history(), 'None for the one that failed.' );

		$GLOBALS['es_optimizer_test']['on_delete'] = static function ( string $option ): void {
			$GLOBALS['es_optimizer_test']['fail_delete'] = $option;
		};
		$GLOBALS['es_optimizer_test']['fail_update'] = array();
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'product' => array( 'a' ) );
		$this->assertSame( array( 'a' ), es_optimizer_meta_unblock( 'product', null )['changed'] );
		$this->assertSame( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION, $GLOBALS['es_optimizer_test']['fail_delete'] );
	}

	/**
	 * Saving an empty list fails when the option is still there afterwards.
	 *
	 * @return void
	 */
	public function test_save_blocked_checks_the_result(): void {
		$GLOBALS['es_optimizer_test']['on_delete'] = static function (): void {
			// Another request writes the option back between the delete and the check.
			$GLOBALS['es_optimizer_test']['rewrite'] = true;
		};
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'product' => array( 'a' ) );

		$this->assertTrue( es_optimizer_meta_save_blocked( array( 'product' => array() ) ) );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) );
		$this->assertTrue( es_optimizer_meta_save_blocked( array( 'page' => array( 'x' ) ) ) );
	}

	/**
	 * An ACF value key brings its "_" companion, and a companion its value key.
	 *
	 * @return void
	 */
	public function test_acf_partners_are_blocked_together(): void {
		$field = array( 'field' => 'field_a', 'label' => 'A', 'group' => 'G', 'group_id' => 1, 'status' => 'active' );
		$acf   = array(
			'subtitle'  => $field,
			'_subtitle' => $field,
			'_under'    => $field,
			'__under'   => $field,
		);

		$this->assertSame( array( 'subtitle', '_subtitle' ), es_optimizer_meta_with_partners( array( 'subtitle' ), $acf ) );
		$this->assertSame( array( '_subtitle', 'subtitle' ), es_optimizer_meta_with_partners( array( '_subtitle' ), $acf ) );
		$this->assertSame( array( '_under', '__under' ), es_optimizer_meta_with_partners( array( '_under' ), $acf ) );
		$this->assertSame( array( 'subtitle', '_subtitle', 'plain' ), es_optimizer_meta_with_partners( array( 'subtitle', '_subtitle', 'plain' ), $acf ) );
	}

	/**
	 * Start-up adds the block filter only while keys are blocked, and the recording hooks only while one runs.
	 *
	 * @return void
	 */
	public function test_start_up_hooks_only_what_is_in_use(): void {
		es_optimizer_meta_init();
		$this->assertArrayNotHasKey( 'add_post_metadata', $GLOBALS['es_optimizer_test']['hooks'] );
		$this->assertArrayNotHasKey( 'shutdown', $GLOBALS['es_optimizer_test']['hooks'] );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ]   = array( 'product' => array( 'a' ) );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_RECORDING_OPTION ] = ( time() + 60 ) . '|1';
		es_optimizer_meta_init();

		$this->assertSame( 20, es_optimizer_test_hook_priority( 'add_post_metadata', 'es_optimizer_meta_filter_add' ) );
		$this->assertSame( 3, $GLOBALS['es_optimizer_test']['hooks']['add_post_metadata'][20][0]['args'] );
		$this->assertSame( 1, es_optimizer_test_hook_priority( 'add_post_metadata', 'es_optimizer_meta_record_add' ) );
		$this->assertSame( 1, es_optimizer_test_hook_priority( 'update_post_metadata', 'es_optimizer_meta_record_update' ) );
		$this->assertSame( 4, $GLOBALS['es_optimizer_test']['hooks']['update_post_metadata'][1][0]['args'] );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'shutdown', 'es_optimizer_meta_save_writes' ) );
	}

	/**
	 * The plugin's start-up runs the post meta start-up.
	 *
	 * @return void
	 */
	public function test_plugin_start_up_includes_post_meta(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'product' => array( 'a' ) );

		es_optimizer_init_plugin();

		$this->assertSame( 20, es_optimizer_test_hook_priority( 'add_post_metadata', 'es_optimizer_meta_filter_add' ) );
	}

	/**
	 * The filter refuses only a blocked key on its own post type, and passes on another filter's answer.
	 *
	 * @return void
	 */
	public function test_filter_refuses_only_blocked_keys(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'product' => array( 'old_key', '123' ) );
		$GLOBALS['es_optimizer_test']['post_type_of']                                  = array(
			5 => 'product',
			6 => 'page',
		);

		$this->assertFalse( es_optimizer_meta_filter_add( null, 5, 'old_key' ) );
		$this->assertFalse( es_optimizer_meta_filter_add( null, 5, '123' ) );
		$this->assertNull( es_optimizer_meta_filter_add( null, 5, 'other_key' ) );
		$this->assertNull( es_optimizer_meta_filter_add( null, 6, 'old_key' ), 'Another post type.' );
		$this->assertNull( es_optimizer_meta_filter_add( null, 99, 'old_key' ), 'No such post.' );
		$this->assertSame( 42, es_optimizer_meta_filter_add( 42, 5, 'old_key' ), 'Another filter already answered.' );
		$this->assertTrue( es_optimizer_meta_filter_add( true, 6, 'x' ) );
	}

	/**
	 * A recording starts for the current user only, ends at its time, and keeps its results until cleared.
	 *
	 * @return void
	 */
	public function test_recording_lifecycle(): void {
		$GLOBALS['es_optimizer_test']['user_id'] = 0;
		$this->assertFalse( es_optimizer_meta_start_recording(), 'No logged-in user.' );

		$GLOBALS['es_optimizer_test']['user_id']                                     = 3;
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_WRITES_OPTION ] = array( 'old' );
		$this->assertTrue( es_optimizer_meta_start_recording() );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_META_WRITES_OPTION ), 'A new recording starts empty.' );

		$recording = es_optimizer_meta_read_recording();

		$this->assertSame( 3, $recording['user'] );
		$this->assertEqualsWithDelta( time() + 900, $recording['until'], 2 );
		$this->assertSame( $recording['until'], es_optimizer_meta_recording_until() );

		$this->assertTrue( es_optimizer_meta_stop_recording() );
		$this->assertSame( 0, es_optimizer_meta_recording_until() );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_RECORDING_OPTION ] = ( time() - 1 ) . '|3';
		$this->assertSame( array( 'until' => 0, 'user' => 0 ), es_optimizer_meta_read_recording() );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_META_RECORDING_OPTION ), 'An ended recording is deleted.' );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_RECORDING_OPTION ] = ( time() + 60 ) . '|junk';
		$this->assertSame( 0, es_optimizer_meta_recording_until(), 'A recording without a user is deleted.' );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_WRITES_OPTION ] = array( 'x' );
		$this->assertTrue( es_optimizer_meta_clear_writes() );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_META_WRITES_OPTION ) );
	}

	/**
	 * Only the recording user's writes are noted, once per post and key, and a key counts as added if any write added it.
	 *
	 * @return void
	 */
	public function test_writes_are_recorded_for_the_recording_user(): void {
		$GLOBALS['es_optimizer_test']['post_type_of'] = array(
			9001 => 'product',
			9002 => 'page',
		);

		$this->assertSame( 'passed', es_optimizer_meta_record_add( 'passed', 9001, 'not_recording', 'v' ), 'The filters pass the value on.' );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_RECORDING_OPTION ] = ( time() + 60 ) . '|1';
		$GLOBALS['es_optimizer_test']['user_id']                                       = 2;
		es_optimizer_meta_record_add( null, 9001, 'other_user', 'v' );

		$GLOBALS['es_optimizer_test']['user_id'] = 1;
		$this->assertNull( es_optimizer_meta_record_update( null, 9001, 'subtitle', '' ) );
		es_optimizer_meta_record_add( null, 9001, 'subtitle', '' );
		es_optimizer_meta_record_update( null, 9001, 'price_note', 'x' );
		es_optimizer_meta_record_add( null, 9001, 'empty_list', array() );
		es_optimizer_meta_record_add( null, 9001, 'empty_null', null );
		es_optimizer_meta_record_add( null, 9002, 'subtitle', 'page value' );
		es_optimizer_meta_record_add( null, 9003, 'no_post', 'v' );

		$writes = array_filter( es_optimizer_meta_writes(), static fn ( array $write ): bool => $write['post_id'] > 9000 );

		$this->assertArrayNotHasKey( '9001|not_recording', $writes );
		$this->assertArrayNotHasKey( '9001|other_user', $writes );
		$this->assertSame( array( 'post_id' => 9001, 'post_type' => 'product', 'key' => 'subtitle', 'writer' => 'core', 'added' => true, 'empty' => true ), $writes['9001|subtitle'], 'An update that adds the key counts as added.' );
		$this->assertFalse( $writes['9001|price_note']['added'] );
		$this->assertFalse( $writes['9001|price_note']['empty'] );
		$this->assertTrue( $writes['9001|empty_list']['empty'] );
		$this->assertTrue( $writes['9001|empty_null']['empty'] );
		$this->assertSame( 'page', $writes['9002|subtitle']['post_type'] );
		$this->assertSame( '', $writes['9003|no_post']['post_type'] );
	}

	/**
	 * The request's writes are added to the stored ones at shutdown, never autoloaded, and capped.
	 *
	 * @return void
	 */
	public function test_saved_writes_merge_and_are_capped(): void {
		$stored = array();

		foreach ( range( 1, 1000 ) as $index ) {
			$stored[ $index . '|k' ] = array( 'post_id' => $index, 'post_type' => 'post', 'key' => 'k', 'writer' => 'core', 'added' => false, 'empty' => false );
		}

		$stored['9101|merged'] = array( 'post_id' => 9101, 'post_type' => 'product', 'key' => 'merged', 'writer' => 'core', 'added' => true, 'empty' => false );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_WRITES_OPTION ] = $stored;
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_RECORDING_OPTION ] = ( time() + 60 ) . '|1';
		$GLOBALS['es_optimizer_test']['post_type_of'] = array(
			9100 => 'product',
			9101 => 'product',
		);
		es_optimizer_meta_record_add( null, 9100, 'fresh', 'v' );
		es_optimizer_meta_record_update( null, 9101, 'merged', 'v' );

		es_optimizer_meta_save_writes();
		$writes = es_optimizer_meta_get_writes();

		$this->assertCount( 1000, $writes );
		$this->assertArrayNotHasKey( '1|k', $writes, 'The oldest writes go first.' );
		$this->assertTrue( $writes['9101|merged']['added'], 'Added on an earlier request, updated on this one: still added.' );
		$this->assertArrayHasKey( '9100|fresh', $writes );
		$this->assertFalse( $GLOBALS['es_optimizer_test']['option_autoload'][ ES_SITE_OPTIMIZER_META_WRITES_OPTION ] );
	}

	/**
	 * Stored writes are read back defensively.
	 *
	 * @return void
	 */
	public function test_stored_writes_are_read_defensively(): void {
		$this->assertSame( array(), es_optimizer_meta_get_writes() );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_WRITES_OPTION ] = 'junk';
		$this->assertSame( array(), es_optimizer_meta_get_writes() );

		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_WRITES_OPTION ] = array(
			'1|a' => array( 'key' => 'a', 'post_id' => '1', 'added' => 'yes' ),
			'1|b' => array( 'key' => '' ),
			'1|c' => 'junk',
			5     => array( 'key' => 'n', 'writer' => 'plugin:x', 'added' => true, 'empty' => true, 'post_type' => 'post' ),
		);

		$this->assertSame(
			array(
				'1|a' => array( 'post_id' => 1, 'post_type' => '', 'key' => 'a', 'writer' => 'core', 'added' => false, 'empty' => false ),
				'5'   => array( 'post_id' => 0, 'post_type' => 'post', 'key' => 'n', 'writer' => 'plugin:x', 'added' => true, 'empty' => true ),
			),
			es_optimizer_meta_get_writes()
		);
	}

	/**
	 * For one post type, each key's writer is the first plugin or theme seen, else WordPress.
	 *
	 * @return void
	 */
	public function test_writers_per_post_type(): void {
		$write = static fn ( string $type, string $key, string $writer ): array => array( 'post_id' => 1, 'post_type' => $type, 'key' => $key, 'writer' => $writer, 'added' => true, 'empty' => false );

		$this->assertSame(
			array(
				'a' => 'plugin:acf',
				'b' => 'core',
				'c' => 'theme:old',
			),
			es_optimizer_meta_writers(
				array(
					$write( 'product', 'a', 'core' ),
					$write( 'product', 'a', 'plugin:acf' ),
					$write( 'product', 'b', 'core' ),
					$write( 'product', 'c', 'theme:old' ),
					$write( 'product', 'c', 'plugin:later' ),
					$write( 'page', 'd', 'plugin:other' ),
				),
				'product'
			)
		);
	}
}
