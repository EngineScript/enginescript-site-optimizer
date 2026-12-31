<?php
/**
 * Tests for the menu shortcuts: when each link is added, to whose menu, and how the settings list them.
 *
 * @package EngineScript_Site_Optimizer
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The definitions, the conditions, the links in the admin menu, the current item, and the list in the settings.
 */
final class MenuShortcutsTest extends EsOptimizerTestCase {

	/**
	 * An administrator with the menus of a WordPress site that has WooCommerce and a block theme.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['es_optimizer_test']['block_theme']  = true;
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'edit_posts', 'edit_theme_options', 'switch_themes', 'customize', 'activate_plugins', 'upload_plugins', 'update_plugins', 'view_site_health_checks', 'manage_woocommerce', 'edit_others_shop_orders' );
		$GLOBALS['menu']                              = array(
			26 => array( 'Posts', 'edit_posts', 'edit.php' ),
			55 => array( 'WooCommerce', 'edit_others_shop_orders', 'woocommerce' ),
			60 => array( 'Appearance', 'switch_themes', 'themes.php' ),
			65 => array( 'Plugins', 'activate_plugins', 'plugins.php' ),
			75 => array( 'Tools', 'edit_posts', 'tools.php' ),
		);
		$GLOBALS['submenu']                           = array(
			'themes.php' => array( 5 => array( 'Themes', 'switch_themes', 'themes.php' ) ),
		);
	}

	/**
	 * The addresses under each menu after the shortcuts were added.
	 *
	 * @return array<string, array<int, string>> Addresses by menu, as WordPress prints them.
	 */
	private function add_links(): array {
		es_optimizer_add_menu_shortcuts();

		return array_map( static fn ( array $items ): array => array_values( array_column( $items, 2 ) ), $GLOBALS['submenu'] );
	}

	/**
	 * Switch on the given shortcuts, or all of them.
	 *
	 * @param array<int, string>|null $names Option names.
	 * @return void
	 */
	private function switch_on( ?array $names = null ): void {
		$this->store_options( array_fill_keys( $names ?? es_optimizer_get_menu_option_keys(), 1 ) );
	}

	/**
	 * Every option has a shortcut and the other way round, and every condition is a known one.
	 *
	 * @return void
	 */
	public function test_definitions_match_the_options(): void {
		$shortcuts = es_optimizer_get_menu_shortcuts();

		$this->assertSame( es_optimizer_get_menu_option_keys(), array_keys( $shortcuts ) );
		$this->assertCount( 10, $shortcuts );
		$this->assertCount( 10, array_unique( array_column( $shortcuts, 'address' ) ) );
		$this->assertSame( array(), array_diff( array_column( $shortcuts, 'when' ), array( 'always', 'block_theme', 'hidden', 'single_site', 'updates', 'woocommerce' ) ) );
		$this->assertSame(
			array(
				'parent'     => 'plugins.php',
				'menu'       => 'Plugins',
				'title'      => 'Upload Plugin',
				'address'    => 'plugin-install.php?tab=upload',
				'capability' => 'upload_plugins',
				'when'       => 'single_site',
			),
			$shortcuts['menu_upload_plugin']
		);
	}

	/**
	 * The menu stays as it is while no shortcut is switched on, which is how the plugin starts.
	 *
	 * @return void
	 */
	public function test_nothing_is_added_by_default(): void {
		$this->assertSame( array(), es_optimizer_get_chosen_menu_shortcuts() );
		$this->assertSame( array( 'themes.php' => array( 'themes.php' ) ), $this->add_links() );
	}

	/**
	 * With all of them on and every condition met, each link is under its menu, with the capability of its screen.
	 *
	 * @return void
	 */
	public function test_every_link_goes_under_its_menu(): void {
		$GLOBALS['es_optimizer_test']['plugin_updates'] = 2;
		$this->switch_on();

		$this->assertSame(
			array(
				'themes.php'  => array( 'themes.php', 'edit.php?post_type=wp_block', 'edit.php?post_type=wp_navigation', 'site-editor.php?p=/template', 'site-editor.php?p=/pattern&amp;postType=wp_template_part', 'site-editor.php?p=/styles', 'customize.php' ),
				'plugins.php' => array( 'plugin-install.php?tab=upload', 'plugins.php?plugin_status=upgrade' ),
				'tools.php'   => array( 'site-health.php?tab=debug' ),
				'woocommerce' => array( 'admin.php?page=wc-status&amp;tab=logs' ),
			),
			$this->add_links()
		);
		$this->assertSame( array( 'Upload Plugin', 'upload_plugins', 'plugin-install.php?tab=upload', 'Upload Plugin' ), $GLOBALS['submenu']['plugins.php'][0] );
	}

	/**
	 * One shortcut can be switched on alone.
	 *
	 * @return void
	 */
	public function test_one_link_alone(): void {
		$this->switch_on( array( 'menu_site_health_info' ) );

		$this->assertSame( array( 'menu_site_health_info' ), array_keys( es_optimizer_get_chosen_menu_shortcuts() ) );
		$this->assertSame( array( 'site-health.php?tab=debug' ), $this->add_links()['tools.php'] );
		$this->assertArrayNotHasKey( 'plugins.php', $GLOBALS['submenu'] );
	}

	/**
	 * Provide each condition with a site that meets it and one that does not.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: bool}>
	 */
	public static function conditionProvider(): array {
		return array(
			'always'                               => array( 'always', array( 'block_theme' => false ), true ),
			'block theme'                          => array( 'block_theme', array(), true ),
			'classic theme'                        => array( 'block_theme', array( 'block_theme' => false ), false ),
			'Customize hidden'                     => array( 'hidden', array(), true ),
			'Customize in use'                     => array( 'hidden', array( 'hooks' => array( 'customize_register' => array( 10 => array() ) ) ), false ),
			'Customize shown with a classic theme' => array( 'hidden', array( 'block_theme' => false ), false ),
			'one site'                             => array( 'single_site', array(), true ),
			'network'                              => array( 'single_site', array( 'multisite' => true ), false ),
			'one update'                           => array( 'updates', array( 'plugin_updates' => 1 ), true ),
			'no update'                            => array( 'updates', array( 'plugin_updates' => 0 ), false ),
			'update on a network'                  => array( 'updates', array( 'plugin_updates' => 1, 'multisite' => true ), false ),
			'WooCommerce'                          => array( 'woocommerce', array(), true ),
			'unknown condition'                    => array( 'other', array(), false ),
		);
	}

	/**
	 * A condition is met or not, depending on the site.
	 *
	 * @param string               $when  Condition.
	 * @param array<string, mixed> $state State of the site.
	 * @param bool                 $met   Whether the condition is met.
	 * @return void
	 */
	#[DataProvider( 'conditionProvider' )]
	public function test_conditions( string $when, array $state, bool $met ): void {
		$GLOBALS['es_optimizer_test'] = array_merge( $GLOBALS['es_optimizer_test'], $state );

		$this->assertSame( $met, es_optimizer_is_menu_condition_met( $when ) );
	}

	/**
	 * A link whose condition is not met stays out of the menu, and the settings say so.
	 *
	 * @return void
	 */
	public function test_links_that_do_not_apply(): void {
		$GLOBALS['es_optimizer_test']['block_theme'] = false;
		$this->switch_on();

		$links = $this->add_links();
		$this->assertSame( array( 'themes.php', 'edit.php?post_type=wp_block' ), $links['themes.php'] );
		$this->assertSame( array( 'plugin-install.php?tab=upload' ), $links['plugins.php'] );
		$this->assertSame( 'With a block theme (not the case now)', es_optimizer_get_menu_condition_label( 'block_theme' ) );
		$this->assertSame( 'While WordPress hides it, as it does with most block themes (not the case now)', es_optimizer_get_menu_condition_label( 'hidden' ) );
		$this->assertSame( 'While plugin updates are waiting (not the case now)', es_optimizer_get_menu_condition_label( 'updates' ) );
	}

	/**
	 * A met condition is named without the remark.
	 *
	 * @return void
	 */
	public function test_labels_of_met_conditions(): void {
		$GLOBALS['es_optimizer_test']['plugin_updates'] = 1;
		$labels = array(
			'always'      => 'Always',
			'single_site' => 'Always',
			'block_theme' => 'With a block theme',
			'hidden'      => 'While WordPress hides it, as it does with most block themes',
			'updates'     => 'While plugin updates are waiting',
			'woocommerce' => 'While WooCommerce is active',
		);

		foreach ( $labels as $when => $label ) {
			$this->assertSame( $label, es_optimizer_get_menu_condition_label( $when ) );
		}
	}

	/**
	 * On a network, the two links about plugins are left to the network admin.
	 *
	 * @return void
	 */
	public function test_network(): void {
		$GLOBALS['es_optimizer_test']['multisite']      = true;
		$GLOBALS['es_optimizer_test']['plugin_updates'] = 1;
		$this->switch_on();

		$this->assertArrayNotHasKey( 'plugins.php', $this->add_links() );
		foreach ( array( 'single_site', 'updates' ) as $when ) {
			$this->assertSame( 'Not on a network, where the network admin manages plugins', es_optimizer_get_menu_condition_label( $when ) );
		}
		$this->assertSame( 'Always', es_optimizer_get_menu_condition_label( 'always' ) );
		$this->assertSame( 'With a block theme', es_optimizer_get_menu_condition_label( 'block_theme' ) );
	}

	/**
	 * An Editor may open the patterns, but has no Appearance menu, and does not get one for this link.
	 *
	 * @return void
	 */
	public function test_no_menu_appears_for_a_link(): void {
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'edit_posts' );
		$this->switch_on();

		$this->assertSame( array( 'themes.php' => array( 'themes.php' ) ), $this->add_links() );
		$this->assertTrue( es_optimizer_can_open_menu( 'tools.php' ) );
		$this->assertFalse( es_optimizer_can_open_menu( 'themes.php' ), 'Not allowed.' );
		$this->assertFalse( es_optimizer_can_open_menu( 'other.php' ), 'No such menu.' );
	}

	/**
	 * A person who has the menu, but may not open the screen, gets no link to it.
	 *
	 * @return void
	 */
	public function test_link_needs_the_capability_of_its_screen(): void {
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'activate_plugins', 'edit_others_shop_orders' );
		$this->switch_on();

		$this->assertSame( array( 'themes.php' => array( 'themes.php' ) ), $this->add_links() );
	}

	/**
	 * A link that the menu already has is not added again, however its address is escaped; the same address in another menu does not count.
	 *
	 * @return void
	 */
	public function test_no_link_twice(): void {
		$GLOBALS['submenu']['themes.php'][] = array( 'My parts', 'edit_theme_options', 'site-editor.php?p=/pattern&#038;postType=wp_template_part' );
		$GLOBALS['submenu']['themes.php'][] = array( 'My patterns', 'edit_posts', 'edit.php?post_type=wp_block' );
		$GLOBALS['submenu']['edit.php'][]   = array( 'Info', 'edit_posts', 'site-health.php?tab=debug' );
		$this->switch_on( array( 'menu_patterns', 'menu_template_parts', 'menu_site_health_info' ) );

		$links = $this->add_links();
		$this->assertSame( array( 'themes.php', 'site-editor.php?p=/pattern&#038;postType=wp_template_part', 'edit.php?post_type=wp_block' ), $links['themes.php'] );
		$this->assertSame( array( 'site-health.php?tab=debug' ), $links['tools.php'] );
	}

	/**
	 * Another plugin can leave anything in the menu; what is not a menu item is passed over.
	 *
	 * @return void
	 */
	public function test_malformed_menus(): void {
		$GLOBALS['menu']    = array( 'text', array(), array( 'No file', 'edit_posts' ), array( 'Themes', array( 'switch_themes' ), 'themes.php' ), array( 'Tools', 'edit_posts', 'tools.php' ) );
		$GLOBALS['submenu'] = array( 'tools.php' => array( 'text', array(), array( 'Item', 'read', array( 'site-health.php?tab=debug' ) ), array( 'Last', 'read', 'last.php' ) ) );

		$this->assertFalse( es_optimizer_can_open_menu( 'themes.php' ) );
		$this->assertTrue( es_optimizer_can_open_menu( 'tools.php' ) );
		$this->assertSame( '', es_optimizer_find_menu_link( 'tools.php', 'site-health.php?tab=debug' ) );
		$this->assertSame( 'last.php', es_optimizer_find_menu_link( 'tools.php', 'last.php' ) );

		foreach ( array( null, 'text', array( 'tools.php' => 'text' ) ) as $other ) {
			$GLOBALS['menu']    = $other;
			$GLOBALS['submenu'] = $other;
			$this->assertFalse( es_optimizer_can_open_menu( 'tools.php' ) );
			$this->assertSame( '', es_optimizer_find_menu_link( 'tools.php', 'last.php' ) );
		}
	}

	/**
	 * WordPress prints the text of a menu link as it is given, so a translation cannot put markup into it.
	 *
	 * @return void
	 */
	public function test_link_text_is_escaped(): void {
		$GLOBALS['es_optimizer_test']['translations'] = array( 'Site Health Info' => '<img src=x onerror=alert(1)>' );
		$this->switch_on( array( 'menu_site_health_info' ) );
		$this->add_links();

		$this->assertSame( array( '&lt;img src=x onerror=alert(1)&gt;', 'view_site_health_checks', 'site-health.php?tab=debug', '&lt;img src=x onerror=alert(1)&gt;' ), $GLOBALS['submenu']['tools.php'][0] );
	}

	/**
	 * Provide requests, the address each is compared with, and whether that is the screen shown.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string, 3: bool}>
	 */
	public static function addressProvider(): array {
		return array(
			'the screen'              => array( 'site-health.php', array( 'tab' => 'debug' ), 'site-health.php?tab=debug', true ),
			'with more arguments'     => array( 'site-health.php', array( 'tab' => 'debug', 'x' => '1' ), 'site-health.php?tab=debug', true ),
			'another tab'             => array( 'site-health.php', array( 'tab' => 'status' ), 'site-health.php?tab=debug', false ),
			'no tab'                  => array( 'site-health.php', array(), 'site-health.php?tab=debug', false ),
			'a list instead of a tab' => array( 'site-health.php', array( 'tab' => array( 'debug' ) ), 'site-health.php?tab=debug', false ),
			'another file'            => array( 'tools.php', array( 'tab' => 'debug' ), 'site-health.php?tab=debug', false ),
			'both arguments'          => array( 'admin.php', array( 'page' => 'wc-status', 'tab' => 'logs' ), 'admin.php?page=wc-status&tab=logs', true ),
			'only the first one'      => array( 'admin.php', array( 'page' => 'wc-status' ), 'admin.php?page=wc-status&tab=logs', false ),
			'only the last one'       => array( 'admin.php', array( 'tab' => 'logs' ), 'admin.php?page=wc-status&tab=logs', false ),
			'a file alone'            => array( 'customize.php', array( 'x' => '1' ), 'customize.php', true ),
		);
	}

	/**
	 * A shortcut's screen is open when the file and every argument of its address match.
	 *
	 * @param string               $file    File of the screen.
	 * @param array<string, mixed> $query   Arguments of the request.
	 * @param string               $address Address.
	 * @param bool                 $same    Whether it is the same screen.
	 * @return void
	 */
	#[DataProvider( 'addressProvider' )]
	public function test_current_address( string $file, array $query, string $address, bool $same ): void {
		$GLOBALS['pagenow'] = $file;
		$_GET               = $query;

		$this->assertSame( $same, es_optimizer_is_current_address( $address ) );
	}

	/**
	 * The shortcut of the open screen is the current item, if the menu has it; any other value passes through.
	 *
	 * @return void
	 */
	public function test_current_item(): void {
		$GLOBALS['pagenow'] = 'admin.php';
		$_GET               = array( 'page' => 'wc-status', 'tab' => 'logs' );
		$this->assertSame( 'wc-status', es_optimizer_filter_submenu_file( 'wc-status' ), 'Switched off.' );

		$this->switch_on();
		$this->assertSame( 'wc-status', es_optimizer_filter_submenu_file( 'wc-status' ), 'Not in the menu.' );

		$links = $this->add_links();
		$this->assertSame( $links['woocommerce'][0], es_optimizer_filter_submenu_file( 'wc-status' ), 'The address as it is in the menu, which is what WordPress compares.' );

		$_GET = array( 'page' => 'wc-status' );
		foreach ( array( 'wc-status', '', null, array( 'x' ) ) as $value ) {
			$this->assertSame( $value, es_optimizer_filter_submenu_file( $value ) );
		}
	}

	/**
	 * When another plugin already has the link, its item is the current one, however its address is escaped.
	 *
	 * @return void
	 */
	public function test_current_item_of_another_plugin(): void {
		$GLOBALS['pagenow'] = 'admin.php';
		$_GET               = array( 'page' => 'wc-status', 'tab' => 'logs' );
		$this->switch_on( array( 'menu_wc_logs' ) );

		foreach ( array( 'admin.php?page=wc-status&tab=logs', 'admin.php?page=wc-status&amp;tab=logs', 'admin.php?page=wc-status&#038;tab=logs' ) as $address ) {
			$GLOBALS['submenu']['woocommerce'] = array( array( 'Status', 'manage_woocommerce', 'wc-status' ), array( 'My logs', 'manage_woocommerce', $address ) );

			$this->assertSame( array( 'wc-status', $address ), $this->add_links()['woocommerce'], 'The link is not added again.' );
			$this->assertSame( $address, es_optimizer_filter_submenu_file( 'wc-status' ), 'The address as the other plugin wrote it.' );
		}
	}

	/**
	 * The list has a labelled box for each shortcut, ticked when it is on, and says where and when the link is shown.
	 *
	 * @return void
	 */
	public function test_list_in_the_settings(): void {
		$this->switch_on( array( 'menu_styles' ) );
		$html = $this->capture( 'es_optimizer_render_menu_shortcuts' );

		$this->assert_cells_name_their_columns( $html );
		$this->assert_elements_are_closed( $html );
		$this->assertStringStartsWith( '<p>Add links to the admin menu for screens that have none. ', $html );
		$this->assertStringContainsString( '<details class="es-optimizer-help">', $html );
		$this->assertSame( 11, substr_count( $html, 'type="checkbox"' ) );
		$this->assertSame( 1, substr_count( $html, "checked='checked'" ) );
		$this->assertMatchesRegularExpression( "#<input id=\"es_optimizer_field_menu_styles\" type=\"checkbox\" name=\"es_optimizer_options\[menu_styles\]\" value=\"1\"  checked='checked' />\s*<label for=\"es_optimizer_field_menu_styles\"><span class=\"screen-reader-text\">\s*Add Styles to the menu\s*</span></label>#", $html );
		$this->assertStringContainsString( '<td class="column-menu" data-colname="Menu">Plugins</td>', $html );
		$this->assertStringContainsString( '<td class="column-shown" data-colname="Shown">While plugin updates are waiting (not the case now)</td>', $html );

		foreach ( es_optimizer_get_menu_shortcuts() as $name => $shortcut ) {
			$this->assertSame( 1, substr_count( $html, "name=\"es_optimizer_options[{$name}]\"" ) );
			$this->assertSame( 1, substr_count( $html, "<strong>{$shortcut['title']}</strong>" ) );
		}
	}

	/**
	 * The box in the heading has no name, so it is not sent, and is ticked only while every shortcut is on.
	 *
	 * @return void
	 */
	public function test_box_for_all(): void {
		$box  = '<input id="es-optimizer-select-all" type="checkbox" ';
		$html = $this->capture( 'es_optimizer_render_menu_shortcuts' );
		$this->assertStringContainsString( $box . ' />', $html );
		$this->assertStringContainsString( '<label for="es-optimizer-select-all"><span class="screen-reader-text">Select all menu shortcuts</span></label>', $html );
		$this->assertStringNotContainsString( 'checked=', $html );

		$this->switch_on( array_slice( es_optimizer_get_menu_option_keys(), 1 ) );
		$this->assertStringContainsString( $box . ' />', $this->capture( 'es_optimizer_render_menu_shortcuts' ) );

		$this->switch_on();
		$this->assertStringContainsString( $box . " checked='checked' />", $this->capture( 'es_optimizer_render_menu_shortcuts' ) );
	}

	/**
	 * The list prints a hostile translation as text.
	 *
	 * @return void
	 */
	public function test_list_escapes_every_translated_string(): void {
		$GLOBALS['es_optimizer_test']['translations'] = array_fill_keys(
			array( 'Templates', 'Appearance', 'With a block theme', 'Add %s to the menu', 'Link', 'Menu', 'Shown', 'Menu shortcuts', 'Select all menu shortcuts' ),
			'<img src=x onerror=alert(1)>"'
		);
		$html = $this->capture( 'es_optimizer_render_menu_shortcuts' );

		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringContainsString( 'aria-label="&lt;img src=x onerror=alert(1)&gt;&quot;"', $html );
		$this->assertStringContainsString( '<strong>&lt;img src=x onerror=alert(1)&gt;&quot;</strong>', $html );
	}

	/**
	 * The form of Admin & Services saves the ticked shortcuts, and the other form leaves them as they are.
	 *
	 * @return void
	 */
	public function test_shortcuts_are_saved_with_their_form(): void {
		$saved = es_optimizer_validate_options( array( 'tab' => 'services', 'menu_styles' => '1' ) );
		$this->assertSame( 1, $saved['menu_styles'] );
		$this->assertSame( 0, $saved['menu_patterns'] );

		update_option( 'es_optimizer_options', $saved );
		$this->assertSame( 1, es_optimizer_validate_options( array( 'tab' => 'frontend' ) )['menu_styles'] );
		$this->assertSame( 0, es_optimizer_validate_options( array( 'tab' => 'services' ) )['menu_styles'] );
	}
}
