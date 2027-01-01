<?php
/**
 * Tests for the History page: what each entry says, and who may see which names.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Exercises includes/history-page.php with kept entries and the doubles from the bootstrap.
 */
final class HistoryPageTest extends EsOptimizerTestCase {

	/**
	 * Time of the entries.
	 *
	 * @var int
	 */
	private int $time;

	/**
	 * Give the rights of an administrator, and accounts.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->time                                   = time() - 60;
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users', 'view_site_health_checks' );
		$GLOBALS['es_optimizer_test']['post_types']   = array( 'post' => 'Posts', 'product' => 'Products' );
		$GLOBALS['es_optimizer_test']['uploads']      = sys_get_temp_dir();
		$GLOBALS['es_optimizer_test']['user_id']      = 1;
		$GLOBALS['es_optimizer_test']['users']        = array( 1 => 'me', 3 => '<b>anna</b>', 5 => 'ben' );
	}

	/**
	 * Build an entry.
	 *
	 * @param string               $action Action.
	 * @param array<int, string>   $names  Names.
	 * @param array<string, mixed> $more   Other parts.
	 * @return array{time: int, user: int, way: string, action: string, count: int, names: array<int, string>, scope: string, job: int} Entry.
	 */
	private function entry( string $action, array $names, array $more = array() ): array {
		return $more + array( 'time' => $this->time, 'user' => 1, 'way' => 'page', 'action' => $action, 'count' => count( $names ), 'names' => $names, 'scope' => '', 'job' => 0 );
	}

	/**
	 * Store entries, and return the page.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries, the oldest first.
	 * @return string Page.
	 */
	private function page( array $entries ): string {
		$GLOBALS['es_optimizer_test_options'][ ES_SITE_OPTIMIZER_HISTORY_OPTION ] = $entries;

		return $this->capture( 'es_optimizer_history_render_tab' );
	}

	/**
	 * Without an entry the page says when there will be one, and shows no list.
	 *
	 * @return void
	 */
	public function test_empty_history(): void {
		$html = $this->page( array() );

		$this->assertStringContainsString( '<p>Nothing is recorded yet. An entry is added each time a tool of this plugin deletes, blocks, or switches something, and when its settings change.</p>', $html );
		$this->assertStringContainsString( 'never the deleted contents, so nothing can be restored from it', $html );
		$this->assertStringNotContainsString( '<table', $html );
		$this->assertSame( $html, $this->page( array( $this->entry( 'future_action', array( 'x' ) ) ) ), 'An entry of a later version cannot be named.' );
		$this->assert_elements_are_closed( $html );
	}

	/**
	 * The newest entry is first, with its tool, its names, its time, and who did it; nothing can be changed here.
	 *
	 * @return void
	 */
	public function test_list(): void {
		$html = $this->page(
			array(
				$this->entry( 'settings_on', array( 'hide_usernames' ), array( 'user' => 0, 'way' => 'cli' ) ),
				$this->entry( 'postmeta_block', array( '<i>key</i>', 'other' ), array( 'scope' => 'product', 'user' => 3 ) ),
			)
		);

		$this->assert_elements_are_closed( $html );
		$this->assert_cells_name_their_columns( $html );
		$this->assertSame( 2, substr_count( $html, '<tr><td class="column-done column-primary">' ) );
		$this->assertStringContainsString( '<h2 id="es-optimizer-list-title">What was done with this plugin</h2><table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title">', $html );
		$this->assertStringContainsString(
			'<tr><td class="column-done column-primary"><strong>Blocked 2 meta keys</strong><br />Post type: Products<br /><a href="' . esc_url( es_optimizer_get_settings_pages()['postmeta']['url'] ) . '">Post Meta</a><button type="button" class="toggle-row"><span class="screen-reader-text">Show more details</span></button></td>'
			. '<td class="column-items" data-colname="Names">&lt;i&gt;key&lt;/i&gt;, other</td><td class="column-time" data-colname="When">' . gmdate( 'Y-m-d H:i', $this->time ) . '</td><td class="column-who" data-colname="Who">&lt;b&gt;anna&lt;/b&gt;</td></tr>',
			$html
		);
		$this->assertStringContainsString( '<strong>Switched on 1 setting</strong><button', $html, 'Settings are on several pages, so there is no link.' );
		$this->assertLessThan( strpos( $html, 'Switched on' ), strpos( $html, 'Blocked 2' ) );
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertStringNotContainsString( '<input', $html );
		$this->assertStringNotContainsString( 'Page 1 of', $html );
	}

	/**
	 * A tool that this site or person does not have is named without a link, and a post type that is gone by its key.
	 *
	 * @return void
	 */
	public function test_entry_of_a_tool_that_is_not_there(): void {
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$this->assertArrayNotHasKey( 'users', es_optimizer_get_settings_pages() );
		$html = $this->page( array( $this->entry( 'users_block', array( '1' ) ), $this->entry( 'postmeta_block', array( 'a' ), array( 'scope' => 'old_type' ) ) ) );

		$this->assertStringContainsString( '<strong>Blocked 1 user</strong><button', $html );
		$this->assertStringContainsString( '<br />Post type: old_type<br />', $html );
	}

	/**
	 * There are 50 entries on a page.
	 *
	 * @return void
	 */
	public function test_pages(): void {
		$entries = array_map( fn ( int $number ): array => $this->entry( 'uploads_delete', array( 'file-' . $number . '.php' ) ), range( 1, 101 ) );
		$shown   = static function ( string $html ): array {
			preg_match_all( '/file-(\d+)\.php/', $html, $found );

			return array( count( $found[1] ), $found[1][0], $found[1][ count( $found[1] ) - 1 ] );
		};

		$html = $this->page( $entries );
		$this->assertSame( array( 50, '101', '52' ), $shown( $html ) );
		$this->assertStringContainsString( 'Page 1 of 3.', $html );
		$this->assertStringContainsString( 'tab=history&#038;paged=2">Next page</a>', str_replace( '&amp;', '&#038;', $html ) );

		foreach ( array( '2' => array( 50, '51', '2' ), '3' => array( 1, '1', '1' ), '99' => array( 1, '1', '1' ), '0' => array( 50, '101', '52' ) ) as $paged => $expected ) {
			$_GET = array( 'paged' => (string) $paged );
			$this->assertSame( $expected, $shown( $this->page( $entries ) ), (string) $paged );
		}

		$this->assertStringNotContainsString( 'Page 1 of', $this->page( array_slice( $entries, 0, 50 ) ) );
	}

	/**
	 * Each action has a text for one and for several, and its tool is a page of the settings screen.
	 *
	 * @return void
	 */
	public function test_every_action_has_its_texts(): void {
		$actions = es_optimizer_history_actions();
		$pages   = array_keys( es_optimizer_get_settings_pages() );
		$texts   = array();

		foreach ( array_keys( $actions ) as $action ) {
			$one     = es_optimizer_history_describe_action( $this->entry( $action, array( 'x' ) ) );
			$several = es_optimizer_history_describe_action( $this->entry( $action, array(), array( 'count' => 1284 ) ) );
			$texts[] = $one;
			$texts[] = $several;

			$this->assertStringContainsString( '1', $one );
			$this->assertStringContainsString( '1,284', $several );
			$this->assertContains( strstr( $action, '_', true ), array_merge( $pages, array( 'settings', 'coupons' ) ), $action );
		}

		$this->assertSame( $texts, array_unique( $texts ) );
	}

	/**
	 * Every action that a tool notes has its texts: an entry without them would not be shown.
	 *
	 * @return void
	 */
	public function test_every_noted_action_is_known(): void {
		$code = '';

		foreach ( (array) glob( dirname( __DIR__, 2 ) . '/includes/*.php' ) as $file ) {
			$code .= (string) file_get_contents( (string) $file );
		}

		preg_match_all( "/'((?:autoload|postmeta|uploads|corefiles|exposed|settings)_(?:switch_off|switch_on|again|keep_off|keep_stop|delete|undelete|block|unblock|on|off|lists))'(?! +=>)/", $code, $found );
		$noted = array_values( array_unique( $found[1] ) );
		$known = array_values( array_filter( array_keys( es_optimizer_history_actions() ), static fn ( string $action ): bool => ! str_starts_with( $action, 'users_' ) && ! str_starts_with( $action, 'coupons_' ) ) );

		$this->assertEqualsCanonicalizing( $known, $noted );
	}

	/**
	 * Entries, and how their names are listed.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>, 2: array<string, mixed>, 3: string}> Action, names, other parts, and text.
	 */
	public static function items(): array {
		return array(
			'one name'                          => array( 'uploads_delete', array( 'a.php' ), array(), 'a.php' ),
			'one more'                          => array( 'uploads_delete', array( 'a.php', 'b.php' ), array( 'count' => 3 ), 'a.php, b.php, and 1 more' ),
			'many more'                         => array( 'uploads_delete', array( 'a.php' ), array( 'count' => 1285 ), 'a.php, and 1,284 more' ),
			'a removal of all'                  => array( 'coupons_trash', array(), array( 'count' => 90, 'job' => 5 ), 'All that matched the filter' ),
			'settings'                          => array( 'settings_on', array( 'hide_usernames', 'gone_setting' ), array(), 'Hide Usernames, gone_setting' ),
			'a shortcut'                        => array( 'settings_on', array( 'menu_patterns' ), array(), 'Menu Shortcuts: All Patterns' ),
			'the list of mail domains'          => array( 'settings_lists', array( 'normal_mail_domains' ), array(), 'Mail domains that count as normal' ),
			'accounts'                          => array( 'users_block', array( '5', '1', '9' ), array(), 'ben, me, Deleted user (ID 9)' ),
			'deleted accounts'                  => array( 'users_delete', array( 'bot', '5' ), array(), 'bot, 5' ),
			'an option with a number as a name' => array( 'autoload_delete', array( '5' ), array(), '5' ),
		);
	}

	/**
	 * The names are listed, with how many more there were.
	 *
	 * @param string               $action   Action.
	 * @param array<int, string>   $names    Names.
	 * @param array<string, mixed> $more     Other parts.
	 * @param string               $expected Text.
	 * @return void
	 */
	#[DataProvider( 'items' )]
	public function test_items( string $action, array $names, array $more, string $expected ): void {
		$this->assertSame( $expected, es_optimizer_history_describe_items( $this->entry( $action, $names, $more ) ) );
	}

	/**
	 * Whoever may not see the list of users sees no names of other accounts here either.
	 *
	 * @return void
	 */
	public function test_names_of_accounts_need_the_right(): void {
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );

		$this->assertSame( 'Names are not shown', es_optimizer_history_describe_items( $this->entry( 'users_delete', array( 'bot' ) ) ) );
		$this->assertSame( 'User with the ID 5, me', es_optimizer_history_describe_items( $this->entry( 'users_block', array( '5', '1' ) ) ) );
		$this->assertSame( 'User with the ID 5', es_optimizer_history_describe_who( $this->entry( 'uploads_delete', array( 'a' ), array( 'user' => 5 ) ) ) );
		$this->assertSame( 'me', es_optimizer_history_describe_who( $this->entry( 'uploads_delete', array( 'a' ) ) ) );
	}

	/**
	 * On a network, a site's administrator sees that files were deleted, and not which ones: the tools for files are not theirs.
	 *
	 * @return void
	 */
	public function test_names_of_files_on_a_network(): void {
		$GLOBALS['es_optimizer_test']['multisite'] = true;

		foreach ( array( 'uploads_delete', 'corefiles_delete', 'exposed_delete' ) as $action ) {
			$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users' );
			$this->assertSame( 'Names are not shown', es_optimizer_history_describe_items( $this->entry( $action, array( '/srv/.env' ) ) ), $action );

			$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'manage_network_options' );
			$this->assertSame( '/srv/.env', es_optimizer_history_describe_items( $this->entry( $action, array( '/srv/.env' ) ) ), $action );
		}

		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options' );
		$this->assertSame( 'old_key', es_optimizer_history_describe_items( $this->entry( 'postmeta_delete', array( 'old_key' ) ) ) );
		$this->assertStringNotContainsString( '.env', $this->page( array( $this->entry( 'exposed_delete', array( '/srv/.env' ) ) ) ) );
	}

	/**
	 * People and ways, and how they are named.
	 *
	 * @return array<string, array{0: int, 1: string, 2: string}> User ID, way, and text.
	 */
	public static function people(): array {
		return array(
			'a person'                       => array( 5, 'page', 'ben' ),
			'a deleted person'               => array( 9, 'page', 'Deleted user (ID 9)' ),
			'nobody'                         => array( 0, 'page', 'Unknown' ),
			'a command'                      => array( 0, 'cli', 'WP-CLI' ),
			'a command for a person'         => array( 5, 'cli', 'ben, with WP-CLI' ),
			'the hourly check'               => array( 0, 'cron', 'A scheduled check' ),
			'a removal that ben has started' => array( 5, 'background', 'ben, in the background' ),
			'a removal of an erased person'  => array( 0, 'background', 'Unknown' ),
			'a way of a later version'       => array( 5, 'future', 'ben' ),
		);
	}

	/**
	 * Who did it is named, and how when it was not on a page.
	 *
	 * @param int    $user     User ID.
	 * @param string $way      Way.
	 * @param string $expected Text.
	 * @return void
	 */
	#[DataProvider( 'people' )]
	public function test_who( int $user, string $way, string $expected ): void {
		$this->assertSame( $expected, es_optimizer_history_describe_who( $this->entry( 'uploads_delete', array( 'a' ), array( 'user' => $user, 'way' => $way ) ) ) );
	}

	/**
	 * The accounts that a page shows are read at once, and a number that is no account is not among them.
	 *
	 * @return void
	 */
	public function test_accounts_are_read_at_once(): void {
		$this->page(
			array(
				$this->entry( 'users_block', array( '5', '3' ) ),
				$this->entry( 'users_delete', array( '44' ), array( 'user' => 5 ) ),
				$this->entry( 'autoload_delete', array( '45' ), array( 'user' => 0 ) ),
			)
		);

		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['users_cached'] );
		$this->assertEqualsCanonicalizing( array( 1, 3, 5 ), $GLOBALS['es_optimizer_test']['users_cached'][0] );
	}

	/**
	 * The page stands beside the Overview, for everyone who may see the settings.
	 *
	 * @return void
	 */
	public function test_page_of_the_settings_screen(): void {
		$pages = es_optimizer_get_settings_pages();

		$this->assertSame( array( 'overview', 'history' ), array_slice( array_keys( $pages ), 0, 2 ) );
		$this->assertSame( 'overview', $pages['history']['tab'] );
		$this->assertSame( 'History', $pages['history']['label'] );
		$this->assertSame( es_optimizer_history_page_url(), $pages['history']['url'] );
		$this->assertSame( $this->page( array() ), $this->capture( $pages['history']['render'] ) );
	}
}
