<?php
/**
 * Tests for the Post Meta tab: requests, the block with its site check, the
 * result notices, and the markup of the tab.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * Exercises includes/postmeta-page.php with the doubles from the bootstrap.
 */
final class PostmetaPageTest extends EsOptimizerTestCase {

	/**
	 * Start each test with two post types, no post meta options, and the block list and recording autoloaded while stored.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->forget_meta_options();
		$GLOBALS['es_optimizer_test']['alloptions_from'] = array( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION, ES_SITE_OPTIMIZER_META_RECORDING_OPTION );
		$GLOBALS['es_optimizer_test']['post_types']      = array(
			'post'    => 'Posts',
			'product' => 'Products',
		);
		$GLOBALS['es_optimizer_test']['viewable']        = array( 'post', 'product' );
	}

	/**
	 * Remove request data, the database double, and the post meta options after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $_SERVER['REQUEST_METHOD'] );
		$_POST = array();
		$_GET  = array();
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
	 * Post a Post Meta form.
	 *
	 * @param array<string, mixed> $fields Form fields.
	 * @return void
	 */
	private function post( array $fields ): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $fields;
	}

	/**
	 * Keep a scan of a post type, with ACF fields.
	 *
	 * @param string                                                    $post_type Post type.
	 * @param array<int, array{key: string, posts: int, empty: int, bytes: int}> $keys      Keys.
	 * @param array<string, array<string, mixed>>                       $acf       ACF fields by key.
	 * @param int                                                       $posts     Posts scanned.
	 * @return void
	 */
	private function keep_scan( string $post_type, array $keys, array $acf = array(), int $posts = 10 ): void {
		$GLOBALS['es_optimizer_test']['transients'][ ES_SITE_OPTIMIZER_META_SCAN_TRANSIENT ][ $post_type ] = array(
			'posts'   => $posts,
			'keys'    => $keys,
			'acf'     => $acf,
			'time'    => 1700000000,
			'seconds' => 0.25,
		);
	}

	/**
	 * A scanned key row.
	 *
	 * @param string $key   Key.
	 * @param int    $posts Posts with it.
	 * @return array{key: string, posts: int, empty: int, bytes: int} Row.
	 */
	private function key_row( string $key, int $posts = 5 ): array {
		return array(
			'key'   => $key,
			'posts' => $posts,
			'empty' => 1,
			'bytes' => 2048,
		);
	}

	/**
	 * Parse the query arguments of an address.
	 *
	 * @param string|null $url Address.
	 * @return array<string, string> Arguments.
	 */
	private function query_of( ?string $url ): array {
		parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $args );

		return $args;
	}

	/**
	 * Render the settings page on the Post Meta tab with the given query arguments.
	 *
	 * @param array<string, string> $args Query arguments.
	 * @return string Markup.
	 */
	private function tab( array $args = array() ): string {
		$_GET = array_merge(
			array(
				'page' => 'es-optimizer-settings',
				'tab'  => 'postmeta',
			),
			$args
		);

		return $this->capture( 'es_optimizer_settings_page' );
	}

	/**
	 * The tab's address carries the settings page, the tab, and any further arguments.
	 *
	 * @return void
	 */
	public function test_page_address(): void {
		$this->assertSame( array( 'page' => 'es-optimizer-settings', 'tab' => 'postmeta', 'es_post_type' => 'product' ), $this->query_of( es_optimizer_meta_page_url( array( 'es_post_type' => 'product' ) ) ) );
	}

	/**
	 * Requests need a POST with the form field, the capability, and the nonce; an unknown action stops.
	 *
	 * @return void
	 */
	public function test_request_checks(): void {
		$this->assertNull( es_optimizer_meta_process_request(), 'Not a POST request.' );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertNull( es_optimizer_meta_process_request(), 'Another form.' );

		$this->post( array( 'es_optimizer_meta_action' => 'scan', 'es_post_type' => 'post' ) );
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'read' );
		$this->assertStops( 'You do not have sufficient permissions to change post meta settings.' );

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$GLOBALS['es_optimizer_test']['nonce_ok']     = false;
		$this->assertStops( 'The link you followed has expired.' );
		$this->assertSame( array( 'es_optimizer_meta' ), $GLOBALS['es_optimizer_test']['nonce_checked'] );

		$GLOBALS['es_optimizer_test']['nonce_ok'] = true;
		$this->post( array( 'es_optimizer_meta_action' => '<b>other', 'es_post_type' => 'post' ) );
		$this->assertStops( 'Unknown action.' );
	}

	/**
	 * The scan button scans the posted type and comes back with a notice.
	 *
	 * @return void
	 */
	public function test_scan_action(): void {
		$this->post( array( 'es_optimizer_meta_action' => 'scan', 'es_post_type' => 'Product!' ) );
		$this->assertSame( array( 'page' => 'es-optimizer-settings', 'tab' => 'postmeta', 'es_post_type' => 'product', 'es_notice' => 'scan_failed' ), $this->query_of( es_optimizer_meta_process_request() ), 'No database: the scan fails, and the type is a sanitized key.' );

		$database                = new wpdb();
		$database->var           = '2';
		$database->results       = array();
		$GLOBALS['wpdb']         = $database;
		$this->assertSame( 'scanned', $this->query_of( es_optimizer_meta_process_request() )['es_notice'] );
		$this->assertNotNull( es_optimizer_meta_get_scan( 'product' ) );
	}

	/**
	 * The recording buttons start, stop, and clear, each with its notice.
	 *
	 * @return void
	 */
	public function test_recording_actions(): void {
		foreach ( array( 'record_start' => 'recording_started', 'record_stop' => 'recording_stopped', 'record_clear' => 'results_cleared' ) as $action => $notice ) {
			$this->post( array( 'es_optimizer_meta_action' => $action, 'es_post_type' => 'post' ) );
			$this->assertSame( $notice, $this->query_of( es_optimizer_meta_process_request() )['es_notice'], $action );
		}

		$GLOBALS['es_optimizer_test']['user_id'] = 0;
		$this->post( array( 'es_optimizer_meta_action' => 'record_start', 'es_post_type' => 'post' ) );
		$this->assertSame( 'recording_failed', $this->query_of( es_optimizer_meta_process_request() )['es_notice'] );
	}

	/**
	 * Blocking checks the site afterwards: the home page, the newest post, the dashboard, and the "Add New" screen.
	 *
	 * @return void
	 */
	public function test_block_checks_the_site(): void {
		$GLOBALS['es_optimizer_test']['posts'] = array( 42 );
		$this->post( array( 'es_optimizer_meta_action' => 'block', 'es_post_type' => 'product', 'meta_keys' => array( 'old_key', '_price' ) ) );

		$args = $this->query_of( es_optimizer_meta_process_request() );

		$this->assertSame( array( 'page' => 'es-optimizer-settings', 'tab' => 'postmeta', 'es_post_type' => 'product', 'view' => 'all', 'es_action' => 'block', 'es_changed' => '1', 'es_check' => 'ok', 'es_undone' => '0', 'es_skipped_locked' => '1' ), $args );
		$this->assertSame( array( 'product' => array( 'old_key' ) ), get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) );

		$urls = array_map( static fn ( array $request ): string => $request[0], $GLOBALS['es_optimizer_test']['requests'] );

		$this->assertCount( 4, $urls );
		$this->assertStringStartsWith( 'https://site.example/?es-optimizer-check=', $urls[0] );
		$this->assertStringStartsWith( 'https://site.example/?p=42&es-optimizer-check=', $urls[1] );
		$this->assertSame( 'https://site.example/wp-admin/', $urls[2] );
		$this->assertSame( 'https://site.example/wp-admin/post-new.php?post_type=product', $urls[3] );
		$this->assertArrayNotHasKey( 'cookies', $GLOBALS['es_optimizer_test']['requests'][1][1], 'The front end is loaded as a visitor.' );
		$this->assertArrayHasKey( 'cookies', $GLOBALS['es_optimizer_test']['requests'][3][1], 'The dashboard is loaded as the administrator.' );
		$this->assertSame( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => false ), $GLOBALS['es_optimizer_test']['get_posts'][0] );
	}

	/**
	 * A server error after a block undoes it; an unreachable site keeps it and says so; nothing blocked means no check.
	 *
	 * @return void
	 */
	public function test_block_is_undone_when_a_page_fails(): void {
		$GLOBALS['es_optimizer_test']['http'] = static fn ( string $url ): int => str_contains( $url, 'post-new.php' ) ? 500 : 200;
		$this->post( array( 'es_optimizer_meta_action' => 'block', 'es_post_type' => 'product', 'meta_keys' => array( 'old_key', 'other_key' ) ) );

		$args = $this->query_of( es_optimizer_meta_process_request() );

		$this->assertSame( 'failed', $args['es_check'] );
		$this->assertSame( '2', $args['es_undone'] );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ), 'Undone.' );

		$GLOBALS['es_optimizer_test']['http']     = static fn (): WP_Error => new WP_Error( 'http', 'refused' );
		$GLOBALS['es_optimizer_test']['requests'] = array();
		$this->assertSame( 'unchecked', $this->query_of( es_optimizer_meta_process_request() )['es_check'] );
		$this->assertSame( array( 'product' => array( 'old_key', 'other_key' ) ), get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ), 'Kept when the site cannot be checked.' );

		$GLOBALS['es_optimizer_test']['requests'] = array();
		$this->assertSame( 'none', $this->query_of( es_optimizer_meta_process_request() )['es_check'], 'Already blocked: nothing changed.' );
		$this->assertSame( array(), $GLOBALS['es_optimizer_test']['requests'] );
	}

	/**
	 * Keys that active code writes are held back until confirmed, and ACF fields are blocked with their companions.
	 *
	 * @return void
	 */
	public function test_block_holds_keys_that_active_code_writes(): void {
		$this->keep_scan(
			'product',
			array( $this->key_row( 'subtitle' ), $this->key_row( '_subtitle' ), $this->key_row( 'banner' ) ),
			array(
				'subtitle'  => array( 'field' => 'field_a', 'label' => 'Subtitle', 'group' => 'Old theme', 'group_id' => 5, 'status' => 'active' ),
				'_subtitle' => array( 'field' => 'field_a', 'label' => 'Subtitle', 'group' => 'Old theme', 'group_id' => 5, 'status' => 'active' ),
				'banner'    => array( 'field' => 'field_b', 'label' => 'Banner', 'group' => 'Off', 'group_id' => 6, 'status' => 'inactive' ),
				'_banner'   => array( 'field' => 'field_b', 'label' => 'Banner', 'group' => 'Off', 'group_id' => 6, 'status' => 'inactive' ),
			)
		);
		$this->post( array( 'es_optimizer_meta_action' => 'block', 'es_post_type' => 'product', 'meta_keys' => array( 'subtitle', 'banner' ) ) );

		$args = $this->query_of( es_optimizer_meta_process_request() );

		$this->assertSame( '2', $args['es_changed'], 'The inactive group\'s field and its companion.' );
		$this->assertSame( '2', $args['es_skipped_active_writer'], 'The active group\'s field and its companion.' );
		$this->assertSame( array( 'product' => array( 'banner', '_banner' ) ), get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) );

		$this->post( array( 'es_optimizer_meta_action' => 'block', 'es_post_type' => 'product', 'meta_keys' => array( 'subtitle' ), 'confirm_active' => '1' ) );
		$this->assertSame( '2', $this->query_of( es_optimizer_meta_process_request() )['es_changed'] );
		$this->assertSame( array( 'product' => array( 'banner', '_banner', 'subtitle', '_subtitle' ) ), get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) );

		$this->post( array( 'es_optimizer_meta_action' => 'block', 'es_post_type' => 'product', 'meta_keys' => array( '_price', 'x' ), 'confirm_active' => 'yes' ) );
		$args = $this->query_of( es_optimizer_meta_process_request() );
		$this->assertSame( '1', $args['es_skipped_locked'], 'A locked key is refused by the block itself, not held back.' );
		$this->assertSame( '1', $args['es_changed'], 'Only "1" confirms.' );
	}

	/**
	 * A key registered for the REST API is shown as locked, without a checkbox, and refused even when confirmed.
	 *
	 * @return void
	 */
	public function test_rest_keys_are_locked_on_the_tab(): void {
		$GLOBALS['es_optimizer_test']['registered_meta'] = array( 'product' => array( 'editor_meta' => array( 'show_in_rest' => true ) ) );
		$this->keep_scan( 'product', array( $this->key_row( 'editor_meta' ), $this->key_row( 'free_key' ) ) );

		$page = $this->tab( array( 'es_post_type' => 'product' ) );

		$this->assertStringContainsString( '<td class="column-status" data-colname="Status">Locked: saved through the REST API</td>', $page );
		$this->assertSame( 1, substr_count( $page, 'name="meta_keys[]"' ) );

		$this->post( array( 'es_optimizer_meta_action' => 'block', 'es_post_type' => 'product', 'meta_keys' => array( 'editor_meta' ), 'confirm_active' => '1' ) );
		$args = $this->query_of( es_optimizer_meta_process_request() );

		$this->assertSame( '1', $args['es_skipped_rest'] );
		$this->assertSame( '0', $args['es_changed'] );
		$this->assertStringStartsWith( '1 key was left as it is: active code registers it for the REST API', es_optimizer_meta_get_skip_message( 'rest', 1 ) );

		$_GET = array( 'es_action' => 'block', 'es_changed' => '0', 'es_skipped_rest' => '2' );
		$this->assertStringStartsWith( '2 keys were left as they are', es_optimizer_meta_get_result_lines( (array) es_optimizer_meta_read_result() )['lines'][0] );
	}

	/**
	 * Blocking for a post type that does not exist changes nothing.
	 *
	 * @return void
	 */
	public function test_block_needs_an_existing_post_type(): void {
		$this->post( array( 'es_optimizer_meta_action' => 'block', 'es_post_type' => 'gone', 'meta_keys' => array( 'a' ) ) );

		$this->assertSame( 'unknown_type', $this->query_of( es_optimizer_meta_process_request() )['es_notice'] );
		$this->assertFalse( get_option( ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ) );
	}

	/**
	 * Unblocking returns to the Blocked list with the counts; it needs no site check.
	 *
	 * @return void
	 */
	public function test_unblock_action(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'product' => array( 'a', 'b' ) );
		$this->post( array( 'es_optimizer_meta_action' => 'unblock', 'es_post_type' => 'product', 'meta_keys' => array( 'a', 'zz' ) ) );

		$args = $this->query_of( es_optimizer_meta_process_request() );

		$this->assertSame( array( 'page' => 'es-optimizer-settings', 'tab' => 'postmeta', 'es_post_type' => 'product', 'view' => 'blocked', 'es_action' => 'unblock', 'es_changed' => '1', 'es_skipped_not_blocked' => '1' ), $args );
		$this->assertArrayNotHasKey( 'requests', $GLOBALS['es_optimizer_test'] );
	}

	/**
	 * A key or option name with an HTML entity is shown, and submitted, as it is.
	 *
	 * @return void
	 */
	public function test_names_with_entities_are_submitted_unchanged(): void {
		foreach ( array( 'es_optimizer_meta_render_checkbox_cell', 'es_optimizer_autoload_render_checkbox_cell' ) as $render ) {
			$html = $this->capture( static fn () => $render( '&#95;layout_data', 1, true ) );

			$this->assertStringContainsString( 'value="&amp;#95;layout_data"', $html, $render );
			$this->assertSame( 1, substr_count( strip_tags( $html ), '&amp;#95;layout_data' ), $render . ' names it in the label too.' );
		}
	}

	/**
	 * The site check leaves out the newest post when the type has no public pages or no posts, and "Add New" for media.
	 *
	 * @return void
	 */
	public function test_site_check_pages(): void {
		$GLOBALS['es_optimizer_test']['viewable'] = array();
		es_optimizer_meta_check_site( 'product' );
		$this->assertSame( array( 'https://site.example/wp-admin/', 'https://site.example/wp-admin/post-new.php?post_type=product' ), array_slice( array_column( $GLOBALS['es_optimizer_test']['requests'], 0 ), 1 ) );
		$this->assertArrayNotHasKey( 'get_posts', $GLOBALS['es_optimizer_test'] );

		$GLOBALS['es_optimizer_test']['requests'] = array();
		$GLOBALS['es_optimizer_test']['viewable'] = array( 'attachment' );
		es_optimizer_meta_check_site( 'attachment' );
		$this->assertCount( 2, $GLOBALS['es_optimizer_test']['requests'], 'No posts, and no "Add New" for media.' );

		$GLOBALS['es_optimizer_test']['posts']     = array( 7 );
		$GLOBALS['es_optimizer_test']['requests']  = array();
		$GLOBALS['es_optimizer_test']['permalink'] = 'http://169.254.169.254/latest/';
		es_optimizer_meta_check_site( 'attachment' );
		$this->assertCount( 2, $GLOBALS['es_optimizer_test']['requests'], 'A post address on another site is not requested.' );

		$this->assertSame( 0, es_optimizer_meta_first_id( 'junk' ) );
		$this->assertSame( 0, es_optimizer_meta_first_id( array() ) );
		$this->assertSame( 7, es_optimizer_meta_first_id( array( '7' ) ) );
	}

	/**
	 * Each result reads back from the redirect as notice lines of the right type.
	 *
	 * @return void
	 */
	public function test_result_notices(): void {
		$this->assertNull( es_optimizer_meta_read_result() );
		$this->assertSame( '', $this->capture( 'es_optimizer_meta_render_result' ) );

		$_GET  = array( 'es_action' => 'block', 'es_changed' => '2', 'es_check' => 'ok', 'es_skipped_locked' => '1', 'es_skipped_bogus' => '9' );
		$lines = es_optimizer_meta_get_result_lines( (array) es_optimizer_meta_read_result() );
		$this->assertSame(
			array(
				'2 keys are blocked: they are no longer added to posts that do not have them. Existing values are unchanged.',
				'The home page, the newest post of this type, the dashboard, and the "Add New" screen still load.',
				'1 locked key was left as it is: WordPress or WooCommerce needs it.',
			),
			$lines['lines']
		);
		$this->assertSame( 'warning', $lines['type'] );

		$_GET  = array( 'es_action' => 'block', 'es_changed' => '1', 'es_check' => 'failed', 'es_undone' => '1' );
		$lines = es_optimizer_meta_get_result_lines( (array) es_optimizer_meta_read_result() );
		$this->assertSame( array( 'After the change, a page answered with a server error, so the change was undone: 1 key can be added again.' ), $lines['lines'] );
		$this->assertSame( 'error', $lines['type'] );

		$_GET  = array( 'es_action' => 'unblock', 'es_changed' => '3' );
		$lines = es_optimizer_meta_get_result_lines( (array) es_optimizer_meta_read_result() );
		$this->assertSame( array( '3 keys can be added to new posts again.' ), $lines['lines'] );
		$this->assertSame( 'success', $lines['type'] );

		$_GET = array( 'es_changed' => '0' );
		$this->assertSame( array( 'lines' => array( 'Nothing was selected, so nothing was changed.' ), 'type' => 'warning' ), es_optimizer_meta_get_result_lines( (array) es_optimizer_meta_read_result() ) );

		$_GET   = array( 'es_notice' => 'scanned' );
		$output = $this->capture( 'es_optimizer_meta_render_result' );
		$this->assertStringContainsString( '<div class="notice notice-success"><p>The meta keys were scanned.</p></div>', $output );

		$_GET = array( 'es_notice' => 'unknown_type' );
		$this->assertSame( 'error', es_optimizer_meta_get_result_lines( (array) es_optimizer_meta_read_result() )['type'] );

		$_GET = array( 'es_action' => 'delete', 'es_changed' => '0', 'es_check' => 'none' );
		$this->assertSame( 0, ( (array) es_optimizer_meta_read_result() )['values'] );
		$this->assertSame( '', es_optimizer_meta_get_changed_message( (array) es_optimizer_meta_read_result() ), 'Nothing was deleted, so nothing is said about it.' );

		$_GET = array( 'es_action' => 'block', 'es_changed' => '1', 'es_check' => 'unchecked' );
		$this->assertStringStartsWith( 'The site could not be checked', es_optimizer_meta_get_result_lines( (array) es_optimizer_meta_read_result() )['lines'][1] );
	}

	/**
	 * Every skip reason and notice has its own message.
	 *
	 * @return void
	 */
	public function test_messages(): void {
		$expected = array(
			'already_blocked' => '2 keys were already blocked.',
			'not_blocked'     => '2 keys were not blocked.',
			'over_limit'      => '2 keys were not blocked: at most 500 keys can be blocked for one post type.',
			'failed'          => '2 keys could not be changed, because the list of blocked keys could not be saved.',
			'invalid'         => '2 entries were not valid meta keys or were over the limit of 100 keys per change.',
			'not_leftover'    => '2 keys were not deleted: they have not been searched for in the last day, or something installed uses them.',
			'not_saved'       => '2 keys were not deleted: their values were not downloaded first.',
			'changed_since'   => '2 keys were not deleted: their values have changed since you downloaded them. Download them again.',
			'out_of_time'     => '2 keys could not be checked in the time for one request. Select fewer keys at once.',
			'held_back'       => '2 other keys were not deleted either: the file you downloaded has to hold exactly what is deleted. Select them again to download and delete them.',
			'delete_failed'   => '2 keys could not be deleted, or not completely, because the database refused it. The file you downloaded has all their values, and importing it puts back only the missing ones.',
		);

		foreach ( $expected as $reason => $message ) {
			$this->assertSame( $message, es_optimizer_meta_get_skip_message( $reason, 2 ), $reason );
		}

		$this->assertStringStartsWith( '1 key was not blocked because an active plugin, theme, or ACF field group writes it.', es_optimizer_meta_get_skip_message( 'active_writer', 1 ) );
		$this->assertSame( '', es_optimizer_meta_get_skip_message( 'other', 1 ) );

		foreach ( array( 'scan_failed' => 'The meta keys could not be scanned. Try again.', 'recording_stopped' => 'Recording stopped. The results are kept until you clear them or start a new recording.', 'results_cleared' => 'The recorded results were cleared.', 'recording_failed' => 'The recording could not be changed. Reload the page to see the current state.' ) as $notice => $message ) {
			$this->assertSame( $message, es_optimizer_meta_get_notice_message( $notice ), $notice );
		}

		$this->assertStringStartsWith( 'Recording started.', es_optimizer_meta_get_notice_message( 'recording_started' ) );
		$this->assertSame( '', es_optimizer_meta_get_check_message( 'none', 0 ) );
	}

	/**
	 * Before a scan, the tab offers the scan and the recording, and lists nothing.
	 *
	 * @return void
	 */
	public function test_tab_before_a_scan(): void {
		$page = $this->tab( array( 'es_post_type' => 'product' ) );

		$this->assertStringContainsString( 'tab=postmeta" class="current" aria-current="page">Post Meta</a>', $page );
		$this->assertStringNotContainsString( 'action="options.php"', $page );
		$this->assertStringContainsString( '<p><strong>What it does:</strong> ', $page );
		$this->assertStringContainsString( "<option value=\"product\" selected='selected'>Products (product)</option>", $page );
		$this->assertStringContainsString( 'Products have not been scanned yet.', $page );
		$this->assertStringContainsString( 'name="es_optimizer_meta_action" value="scan"', $page );
		$this->assertStringContainsString( 'name="_wpnonce" value="nonce-es_optimizer_meta"', $page );
		$this->assertStringContainsString( 'value="Record my saves for 15 minutes"', $page );
		$this->assertStringNotContainsString( 'Clear the recorded results', $page );
		$this->assertStringContainsString( 'No meta keys to show. Scan the post type, or record a save.', $page );
		$this->assertStringContainsString( 'All keys (0)', $page );
		$this->assertStringContainsString( 'es_post_type=product&amp;view=blocked">Blocked (0)</a>', $page, 'The other lists are of the same post type.' );
		$this->assertStringContainsString( '<label for="es-optimizer-meta-select-all">', $page );
		$this->assertStringContainsString( 'value="Show this post type"', $page );
		$this->assertStringContainsString( '<h2>Post Meta</h2><p>See which meta keys', $page );
		$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">Meta Keys</h2>', $page );
		$this->assertStringNotContainsString( '-top"', $page, 'An empty list has no button above it.' );
	}

	/**
	 * Large numbers have a separator, as they have in the list.
	 *
	 * @return void
	 */
	public function test_large_numbers_have_a_separator(): void {
		$keys = array_map( fn ( int $index ): array => $this->key_row( 'key_' . $index ), range( 1, 1284 ) );
		$this->keep_scan( 'post', $keys );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'post' => array_column( $keys, 'key' ) );
		$scan = es_optimizer_meta_get_scan( 'post' );
		$this->assertIsArray( $scan );
		$scan['posts'] = 1284302;

		$this->assertStringContainsString( ': 1,284,302 posts with 1,284 different meta keys', $this->capture( static fn () => es_optimizer_meta_render_scan_panel( 'post', 'Posts', $scan ) ) );

		$page = $this->tab( array( 'es_post_type' => 'post' ) );
		$this->assertStringContainsString( 'All keys (1,284)', $page );
		$this->assertStringContainsString( 'Page 1 of 13 (1,284 keys).', $page );
	}

	/**
	 * The list shows each key's share, emptiness, size, owner, recorded save, and status, and escapes every key.
	 *
	 * @return void
	 */
	public function test_tab_lists_the_keys_with_their_evidence(): void {
		$this->keep_scan(
			'product',
			array( $this->key_row( '<script>alert(1)</script>', 8 ), $this->key_row( '_price', 10 ), $this->key_row( 'subtitle', 3 ), $this->key_row( 'blocked_key', 2 ) ),
			array( 'subtitle' => array( 'field' => 'field_a', 'label' => 'Subtitle', 'group' => 'Old theme', 'group_id' => 5, 'status' => 'active' ) )
		);
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'product' => array( 'blocked_key', 'never_scanned' ) );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_WRITES_OPTION ]  = array(
			'7|subtitle' => array( 'post_id' => 7, 'post_type' => 'product', 'key' => 'subtitle', 'writer' => 'plugin:advanced-custom-fields', 'added' => true, 'empty' => true ),
			'7|_price'   => array( 'post_id' => 7, 'post_type' => 'product', 'key' => '_price', 'writer' => 'core', 'added' => false, 'empty' => false ),
			'7|recorded' => array( 'post_id' => 7, 'post_type' => 'product', 'key' => 'recorded', 'writer' => 'plugin:gone', 'added' => true, 'empty' => false ),
			'8|other'    => array( 'post_id' => 8, 'post_type' => 'post', 'key' => 'other', 'writer' => 'core', 'added' => true, 'empty' => false ),
		);

		$page = $this->tab( array( 'es_post_type' => 'product' ) );

		$this->assertStringContainsString( 'Scanned ', $page );
		$this->assertStringContainsString( ': 10 posts with 4 different meta keys, in 0.25 seconds.', $page );
		$this->assertStringNotContainsString( '<script>alert(1)', $page );
		$this->assertStringContainsString( '<code>&lt;script&gt;alert(1)&lt;/script&gt;</code>', $page );
		$this->assertStringContainsString( 'value="&lt;script&gt;alert(1)&lt;/script&gt;"', $page );
		$this->assertStringContainsString( '<td class="column-posts" data-colname="Posts with it">8 (80%)</td><td class="column-empty" data-colname="Empty values">1</td><td class="column-size" data-colname="Size">2.0 KB</td>', $page );
		$this->assert_cells_name_their_columns( $page );
		$this->assertStringContainsString( '<code>_price</code> <span class="description">(hidden)</span>', $page );
		$this->assertStringContainsString( 'WooCommerce (locked)', $page );
		$this->assertStringContainsString( 'Updated by WordPress', $page );
		$this->assertStringContainsString( '<td class="column-status" data-colname="Status">Locked</td>', $page );
		$this->assertStringContainsString( 'ACF field &quot;Subtitle&quot; in the active field group &quot;Old theme&quot;<div><a href="https://site.example/wp-admin/post.php?post=5&amp;action=edit">Edit or deactivate the field group</a></div>', $page );
		$this->assertSame( 1, substr_count( $page, 'Edit or deactivate the field group' ), 'Only a key of a field group links to one.' );
		$this->assertStringContainsString( 'Added by plugin:advanced-custom-fields (empty value)', $page );
		$this->assertStringContainsString( 'Added by plugin:gone', $page );
		$this->assertStringContainsString( '<code>never_scanned</code><button type="button" class="toggle-row"><span class="screen-reader-text">Show more details</span></button></td><td class="column-posts" data-colname="Posts with it">–</td>', $page, 'A blocked key that no post has yet.' );
		$this->assertStringContainsString( '<td class="column-status" data-colname="Status">Blocked on new posts</td>', $page );
		$this->assertStringNotContainsString( '<code>other</code>', $page, 'Another post type\'s writes.' );
		$this->assertSame( 3, substr_count( $page, 'name="meta_keys[]"' ), 'Locked and blocked keys have no checkbox here.' );
		$this->assertSame( 3, substr_count( $page, '<td class="check-column"></td>' ), 'Their empty cells are data cells, not headers without a name.' );
		$this->assertStringNotContainsString( 'class="check-column"></th>', $page );
		$this->assertStringContainsString( 'name="es_optimizer_meta_action" value="block"', $page );
		$this->assertStringContainsString( '<input id="es-optimizer-confirm-active" type="checkbox" name="confirm_active" value="1" />', $page );
		$this->assertStringContainsString( '<label for="es-optimizer-confirm-active">', $page );
		$this->assertStringContainsString( '<input id="es-optimizer-confirm-active-top" type="checkbox" name="confirm_active" value="1" />', $page );
		$this->assertStringContainsString( '<label for="es-optimizer-confirm-active-top">', $page );
		$this->assert_button_above_and_below( 'name="confirm_active"', $page );
		$this->assert_button_above_and_below( 'value="Block the selected keys on new posts"', $page );
		$this->assertStringContainsString( 'All keys (6)', $page );
		$this->assertStringContainsString( 'Written by the recorded saves (3)', $page );
		$this->assertStringContainsString( 'Blocked (2)', $page );
		$this->assertStringContainsString( '<p>The last recording saw writes to 2 posts.</p>', $page );
		$this->assertStringContainsString( 'value="Clear the recorded results"', $page );
		$this->assertStringContainsString( 'Page 1 of 1 (6 keys).', $page );
	}

	/**
	 * The Recorded and Blocked lists filter the rows; the Blocked list offers to unblock, without the confirmation.
	 *
	 * @return void
	 */
	public function test_tab_lists_and_search(): void {
		$this->keep_scan( 'product', array( $this->key_row( 'alpha' ), $this->key_row( 'beta' ), $this->key_row( 'gamma' ) ) );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'product' => array( 'beta' ) );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_WRITES_OPTION ]  = array( '1|gamma' => array( 'post_id' => 1, 'post_type' => 'product', 'key' => 'gamma', 'writer' => 'core', 'added' => true, 'empty' => false ) );

		$blocked = $this->tab( array( 'es_post_type' => 'product', 'view' => 'blocked' ) );
		$this->assertStringContainsString( 'name="es_optimizer_meta_action" value="unblock"', $blocked );
		$this->assertStringContainsString( 'value="beta"', $blocked );
		$this->assertStringNotContainsString( '<code>alpha</code>', $blocked );
		$this->assertStringNotContainsString( 'confirm_active', $blocked );
		$this->assert_button_above_and_below( 'value="Let the selected keys be added to new posts again"', $blocked );
		$this->assertStringContainsString( 'class="current" aria-current="page">Blocked (1)</a> |</li>', $blocked );

		$recorded = $this->tab( array( 'es_post_type' => 'product', 'view' => 'recorded' ) );
		$this->assertStringContainsString( '<code>gamma</code>', $recorded );
		$this->assertStringNotContainsString( '<code>beta</code>', $recorded );

		$search = $this->tab( array( 'es_post_type' => 'product', 's' => 'ALP' ) );
		$this->assertStringContainsString( '<code>alpha</code>', $search );
		$this->assertStringNotContainsString( '<code>gamma</code>', $search );
		$this->assertStringContainsString( 'name="s" value="ALP"', $search );

		$empty = $this->tab( array( 'es_post_type' => 'product', 's' => 'nothing' ) );
		$this->assertStringContainsString( 'class="no-items"', $empty );
		$this->assertStringNotContainsString( 'confirm_active', $empty, 'An empty list has neither the confirmation nor a button.' );
		$this->assertStringNotContainsString( 'Block the selected keys', $empty );
		$this->assertMatchesRegularExpression( '#</table>\s*<p>\s*Page 1 of 1 \(0 keys\)\.\s*</p>\s*</form>#', $empty );
		$this->assertSame( array( 'primary' ), array_values( array_unique( $GLOBALS['es_optimizer_test']['buttons']['Block the selected keys on new posts'] ) ), 'It acts at once.' );

		$this->assertStringContainsString( 'class="current" aria-current="page">All keys (3)</a>', $this->tab( array( 'es_post_type' => 'product', 'view' => '<bad>' ) ) );
	}

	/**
	 * A long list is paged, 100 keys a page, with links that keep the list and search.
	 *
	 * @return void
	 */
	public function test_tab_pages(): void {
		$this->keep_scan( 'post', array_map( fn ( int $index ): array => $this->key_row( sprintf( 'key_%03d', $index ) ), range( 1, 150 ) ) );

		$first = $this->tab( array( 'es_post_type' => 'post' ) );
		$this->assertStringContainsString( 'Page 1 of 2 (150 keys).', $first );
		$this->assertStringContainsString( 'paged=2', $first );
		$this->assertStringContainsString( '<code>key_100</code>', $first );
		$this->assertStringNotContainsString( '<code>key_101</code>', $first );
		$this->assertStringNotContainsString( 'Previous page', $first );

		$second = $this->tab( array( 'es_post_type' => 'post', 'paged' => '9' ) );
		$this->assertStringContainsString( 'Page 2 of 2 (150 keys).', $second, 'A page past the end shows the last.' );
		$this->assertStringContainsString( '<code>key_150</code>', $second );
		$this->assertStringContainsString( 'Previous page', $second );
		$this->assertStringNotContainsString( 'Next page', $second );
	}

	/**
	 * While a recording runs, the panel says whose it is and offers to stop it.
	 *
	 * @return void
	 */
	public function test_recording_panel_while_running(): void {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_RECORDING_OPTION ] = ( time() + 300 ) . '|1';

		$own = $this->tab();
		$this->assertStringContainsString( '<p>Recording the saves you make until ', $own );
		$this->assertStringContainsString( '0 posts written so far. In another browser tab, add a new post and save or publish it, then reload this page.</p>', $own );
		$this->assertStringContainsString( 'value="Stop recording"', $own );

		$GLOBALS['es_optimizer_test']['user_id'] = 2;
		$this->assertStringContainsString( 'Another administrator is recording their saves until ', $this->tab() );
	}

	/**
	 * The code search runs only with its nonce, for the unlocked keys on the page.
	 *
	 * @return void
	 */
	public function test_code_search_needs_its_nonce(): void {
		$this->keep_scan( 'post', array( $this->key_row( 'mystery_key' ), $this->key_row( '_edit_lock' ) ) );

		$this->assertStringNotContainsString( 'were searched', $this->tab( array( 'es_post_type' => 'post', 'es_find' => 'forged' ) ) );
		$this->assertStringContainsString( 'name="es_find" value="nonce-es_optimizer_meta_find"', $this->tab( array( 'es_post_type' => 'post' ) ) );

		$page = $this->tab( array( 'es_post_type' => 'post', 'es_find' => 'nonce-es_optimizer_meta_find' ) );
		$this->assertStringContainsString( 'The installed plugins and themes were searched for these names.', $page );
		$this->assertStringContainsString( 'Not found in any installed plugin or theme', $page, 'The searched key is marked as left behind.' );
		$this->assertSame( array( 'mystery_key' ), array_keys( es_optimizer_autoload_get_code_results( es_optimizer_autoload_get_sources() ) ) );
	}

	/**
	 * No link, form address, or field of the tab is named "post_type": on an admin screen WordPress
	 * reads that argument and would then look for the settings page under the post type, and fail.
	 *
	 * @return void
	 */
	public function test_tab_never_uses_the_post_type_argument(): void {
		$this->keep_scan( 'product', array( $this->key_row( 'alpha' ) ) );
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_META_BLOCKED_OPTION ] = array( 'product' => array( 'alpha' ) );

		foreach ( array( 'all', 'recorded', 'blocked', 'leftover' ) as $view ) {
			$page = $this->tab( array( 'es_post_type' => 'product', 'view' => $view ) );

			$this->assertDoesNotMatchRegularExpression( '/[?&;]post_type=/', $page, $view );
			$this->assertStringNotContainsString( 'name="post_type"', $page, $view );
			$this->assertStringContainsString( 'name="es_post_type"', $page, $view );
		}

		foreach ( array( es_optimizer_meta_notice_url( 'product', 'scanned' ), es_optimizer_meta_result_url( 'block', 'product', array( 'changed' => array(), 'skipped' => array() ) ) ) as $url ) {
			$this->assertDoesNotMatchRegularExpression( '/[?&]post_type=/', $url );
		}
	}

	/**
	 * Without post types with an admin screen, the tab says so.
	 *
	 * @return void
	 */
	public function test_tab_without_post_types(): void {
		$GLOBALS['es_optimizer_test']['post_types'] = array();

		$this->assertStringContainsString( 'No post type has an admin screen.', $this->tab() );
	}

	/**
	 * The share, recorded, and status labels.
	 *
	 * @return void
	 */
	public function test_labels(): void {
		$this->assertSame( '–', es_optimizer_meta_share_label( 0, 10 ) );
		$this->assertSame( '3 (30%)', es_optimizer_meta_share_label( 3, 10 ) );
		$this->assertSame( '3', es_optimizer_meta_share_label( 3, 0 ) );
		$this->assertSame( '–', es_optimizer_meta_recorded_label( null, array() ) );
		$this->assertSame( 'Updated by WordPress', es_optimizer_meta_recorded_label( array( 'writer' => 'core', 'added' => false, 'empty' => false, 'posts' => 1 ), array() ) );
		$this->assertSame( 'Added normally', es_optimizer_meta_status_label( false, false ) );
	}

	/**
	 * Recorded writes are summed per key for one post type.
	 *
	 * @return void
	 */
	public function test_recorded_keys(): void {
		$write = static fn ( int $post, string $key, string $writer, bool $added, bool $empty ): array => array( 'post_id' => $post, 'post_type' => 'product', 'key' => $key, 'writer' => $writer, 'added' => $added, 'empty' => $empty );

		$this->assertSame(
			array( 'a' => array( 'writer' => 'plugin:acf', 'added' => true, 'empty' => false, 'posts' => 2 ) ),
			es_optimizer_meta_recorded_keys( array( $write( 1, 'a', 'core', false, true ), $write( 2, 'a', 'plugin:acf', true, false ) ), 'product' )
		);
	}

	/**
	 * The settings page sends the posts of both database tools to their handlers.
	 *
	 * @return void
	 */
	public function test_settings_page_handlers(): void {
		es_optimizer_add_settings_page();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-settings_page_es-optimizer-settings', 'es_optimizer_meta_handle_request' ) );
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-settings_page_es-optimizer-settings', 'es_optimizer_autoload_handle_request' ) );
	}

	/**
	 * Assert that processing the current request stops with a message.
	 *
	 * @param string $message Expected message.
	 * @return void
	 */
	private function assertStops( string $message ): void {
		try {
			es_optimizer_meta_process_request();
			$this->fail( 'The request was processed: ' . $message );
		} catch ( Es_Optimizer_Test_Die $stop ) {
			$this->assertSame( $message, $stop->getMessage() );
		}
	}
}
