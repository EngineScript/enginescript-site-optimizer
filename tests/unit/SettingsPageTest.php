<?php
/**
 * Tests for the settings page, its registration, and what it prints.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * The menu entry, the Settings API registration, the page, the fields, and the action link.
 */
final class SettingsPageTest extends EsOptimizerTestCase {

	/**
	 * The page is added under Settings for administrators.
	 *
	 * @return void
	 */
	public function test_menu_entry(): void {
		es_optimizer_add_settings_page();

		$this->assertSame(
			array(
				array(
					'page_title' => 'Site Optimizer Settings',
					'menu_title' => 'Site Optimizer',
					'capability' => 'manage_options',
					'menu_slug'  => 'es-optimizer-settings',
					'callback'   => 'es_optimizer_settings_page',
				),
			),
			$GLOBALS['es_optimizer_test']['pages']
		);
	}

	/**
	 * On the plugin's page, WordPress takes the result of an action out of the address, whatever the tool skipped; other arguments stay.
	 *
	 * @return void
	 */
	public function test_results_leave_the_address(): void {
		es_optimizer_add_settings_page();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'load-settings_page_es-optimizer-settings', 'es_optimizer_drop_shown_results' ) );
		$this->assertFalse( es_optimizer_test_hook_priority( 'removable_query_args', 'es_optimizer_filter_removable_args' ), 'Other screens keep their addresses.' );

		es_optimizer_drop_shown_results();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'removable_query_args', 'es_optimizer_filter_removable_args' ) );

		$own  = array( 'es_action', 'es_changed', 'es_check', 'es_checked', 'es_notice', 'es_undone', 'es_values' );
		$_GET = array( 'page' => 'es-optimizer-settings', 'view' => 'blocked', 7 => 'x', 'es_skipped_unlisted' => '2', 'es_search' => 'a', 'not_es_skipped_x' => '1', 'es_skipped_role' => '1' );
		$this->assertSame( array_merge( array( 'settings-updated' ), $own, array( 'es_skipped_unlisted', 'es_skipped_role' ) ), es_optimizer_filter_removable_args( array( 'settings-updated' ) ) );

		$_GET = array();
		$this->assertSame( $own, es_optimizer_filter_removable_args( null ), 'Another plugin may return anything from the filter.' );
	}

	/**
	 * Every result that a tool puts into the address is one that WordPress takes out again.
	 *
	 * @return void
	 */
	public function test_every_result_argument_is_known(): void {
		$removed = es_optimizer_filter_removable_args( array() );
		$keep    = array( 'es_post_type', 'es_find', 'es_file', 'es_confirm', 'es_search', 'es_prefix', 'es_author', 'es_expired', 'es_last_used', 'es_one_time', 'es_never_used', 'es_signal', 'es_min_score' );
		$found   = array();

		foreach ( (array) glob( dirname( __DIR__, 2 ) . '/includes/*.php' ) as $file ) {
			preg_match_all( "/'(es_[a-z_]+)'\s*=>/", (string) file_get_contents( $file ), $names );
			$found = array_merge( $found, $names[1] );
		}

		$found = array_filter( array_unique( $found ), static fn ( string $name ): bool => ! str_starts_with( $name, 'es_optimizer_' ) );
		$this->assertContains( 'es_values', $found );
		$this->assertSame( array(), array_values( array_diff( $found, $removed, $keep ) ), 'An argument that is new belongs either to the results or to the ones that stay.' );
	}

	/**
	 * The page's few style rules go with WordPress's own stylesheet, on this page alone, and apply to nothing outside it.
	 *
	 * @return void
	 */
	public function test_page_styles(): void {
		es_optimizer_add_settings_page();
		$this->assertSame( 10, es_optimizer_test_hook_priority( 'admin_print_styles-settings_page_es-optimizer-settings', 'es_optimizer_add_page_styles' ) );

		es_optimizer_add_page_styles();
		$this->assertCount( 1, $GLOBALS['es_optimizer_test']['styles'] );
		[ $action, $handle, $css ] = $GLOBALS['es_optimizer_test']['styles'][0];
		$this->assertSame( array( 'inline', 'common' ), array( $action, $handle ) );
		$this->assertSame( substr_count( $css, '{' ), substr_count( $css, '}' ) );
		$this->assertStringContainsString( '@media (min-width: 783px) { .settings_page_es-optimizer-settings .wrap th.column-size { box-sizing: border-box; width: 8%; } ', $css );
		$this->assertStringContainsString( ' .settings_page_es-optimizer-settings .wrap th.column-value_new { box-sizing: border-box; width: 32%; } .settings_page_es-optimizer-settings .wrap .search-box { margin-inline-start: 16px; } }' . "\n", $css );
		$this->assertStringContainsString( "\n" . '.settings_page_es-optimizer-settings .wrap td:is(.column-value_now, .column-value_new) { white-space: pre-line; overflow-wrap: anywhere; }' . "\n", $css );
		$this->assertStringContainsString( '.settings_page_es-optimizer-settings .wrap :is(.es-optimizer-help, ', $css );
		$this->assertStringContainsString( ' { max-width: 80ch; }', $css );
		$this->assertStringContainsString( "\n" . '.settings_page_es-optimizer-settings .wrap :is(.es-optimizer-help, .es-optimizer-result) { margin-block: 1em; }' . "\n", $css );
		$this->assertStringContainsString( "\n" . '.settings_page_es-optimizer-settings .wrap td.column-posts { text-align: start; }' . "\n", $css );
		$this->assertStringContainsString( ':is(.es-optimizer-coupons-filter, .es-optimizer-users-filter) select { max-width: calc(100% - 16px); } }', $css );
		$this->assertStringContainsString( '@media (max-width: 782px) { .settings_page_es-optimizer-settings .wrap .button { height: auto; ', $css );

		$this->assertStringContainsString( "\n" . '.settings_page_es-optimizer-settings .wrap :is(.column-file, .column-used, .column-place, .column-image, .column-attached, .column-done, .column-items, .column-who, .column-account, .column-passwords, .column-missing, .es-optimizer-selected, .es-optimizer-support-checks, .es-optimizer-plugins) { overflow-wrap: anywhere; }' . "\n", $css );
		$this->assertStringContainsString( "\n" . '.settings_page_es-optimizer-settings .wrap td.column-primary { min-width: 0; }' . "\n", $css );
		$this->assertStringContainsString( "\n" . '@media (max-width: 782px) { .settings_page_es-optimizer-settings .wrap td.column-primary:first-child ~ td { flex: 0 1 100%; } }' . "\n", $css );
		$this->assertStringContainsString( "\n" . '.settings_page_es-optimizer-settings .wrap .column-passwords ul { margin: 0; }' . "\n", $css );
		$this->assertStringContainsString( "\n" . '.settings_page_es-optimizer-settings .wrap .es-optimizer-result .description { overflow-x: auto; overflow-wrap: break-word; }' . "\n", $css );
		$this->assertStringContainsString( "\n" . '.settings_page_es-optimizer-settings .wrap .es-optimizer-pair { display: inline-block; max-width: 100%; }' . "\n", $css );
		$this->assertStringContainsString( "\n" . '.settings_page_es-optimizer-settings .wrap form:has(+ .description) .button { vertical-align: baseline; }' . "\n", $css );
		$this->assertStringContainsString( ' .settings_page_es-optimizer-settings .wrap .subsubsub li { white-space: normal; } .settings_page_es-optimizer-settings .wrap .es-optimizer-pair { margin-block: 4px; } ', $css );

		// Every rule starts at the page: a brace that opens one follows its selector, which begins with the page's class.
		preg_match_all( '/(?:^|[{}])\s*+([^{}@][^{}]*)\{/', $css, $rules );
		$this->assertGreaterThan( count( es_optimizer_get_column_widths() ), count( $rules[1] ) );

		foreach ( $rules[1] as $selector ) {
			$this->assertStringStartsWith( '.settings_page_es-optimizer-settings .wrap ', $selector );
		}
	}

	/**
	 * The columns of each list leave room for its first one, and each of them has a width.
	 *
	 * @return void
	 */
	public function test_column_widths(): void {
		$widths = es_optimizer_get_column_widths();
		$usage  = array( 'pages' => 1, 'options' => array() );
		$lists  = array(
			es_optimizer_autoload_loaded_columns( $usage ),
			array_fill_keys( array( 'name', 'size', 'previous', 'state', 'time' ), '' ),
			// The confirmations of both deletions.
			array_fill_keys( array( 'name', 'size', 'autoload', 'usage', 'newest' ), '' ),
			array_fill_keys( array( 'key', 'posts', 'size', 'newest', 'mention' ), '' ),
			es_optimizer_meta_columns(),
			es_optimizer_content_columns( 'text' ),
			es_optimizer_content_place_columns(),
			es_optimizer_images_columns(),
			es_optimizer_coupons_columns(),
			es_optimizer_users_columns(),
			es_optimizer_get_menu_shortcut_columns(),
			es_optimizer_uploads_columns(),
			es_optimizer_core_columns(),
			es_optimizer_support_columns(),
			es_optimizer_plugins_columns(),
			es_optimizer_access_columns(),
			es_optimizer_history_columns(),
			es_optimizer_transfer_columns(),
		);
		$used   = array();

		foreach ( $lists as $columns ) {
			$primary = array_key_first( $columns );
			$others  = array_diff( array_keys( $columns ), array( $primary ) );
			$used    = array_merge( $used, $others );
			$this->assertArrayNotHasKey( $primary, $widths );
			$this->assertSame( array(), array_diff( $others, array_keys( $widths ) ), $primary );
			$this->assertLessThanOrEqual( 80, array_sum( array_intersect_key( $widths, array_flip( $others ) ) ), $primary );
		}

		$this->assertSame( array(), array_diff( array_keys( $widths ), $used ), 'Widths of columns that no list has.' );
	}

	/**
	 * A tab opens with its heading and what it is for; the help text is closed until it is wanted.
	 *
	 * @return void
	 */
	public function test_tab_help(): void {
		$help = array(
			'summary'     => 'Short <b>text</b>.',
			'what'        => 'One.',
			'effect'      => 'Two.',
			'performance' => 'Three.',
		);

		$this->assertSame(
			'<h2>A &lt;tab&gt;</h2><p>Short &lt;b&gt;text&lt;/b&gt;.</p>'
			. '<details class="es-optimizer-help"><summary>What it does, its effect on your site, and its performance</summary><div class="description">'
			. '<p><strong>What it does:</strong> One.</p><p><strong>Effect on your site:</strong> Two.</p><p><strong>Performance:</strong> Three.</p>'
			. '</div></details>',
			$this->capture( static fn () => es_optimizer_render_tab_help( 'A <tab>', $help ) )
		);

		foreach ( array( 'es_optimizer_autoload_get_help', 'es_optimizer_meta_get_help', 'es_optimizer_coupons_get_help', 'es_optimizer_users_get_help', 'es_optimizer_get_menu_shortcuts_help', 'es_optimizer_uploads_get_help', 'es_optimizer_core_get_help', 'es_optimizer_access_get_help', 'es_optimizer_support_get_help' ) as $get_help ) {
			$texts = $get_help();
			$this->assertSame( array( 'summary', 'what', 'effect', 'performance' ), array_keys( $texts ) );
			$this->assertLessThan( 150, strlen( $texts['summary'] ), 'The part that is always shown is short.' );
		}
	}

	/**
	 * A translation cannot put markup into the menu, which WordPress prints unescaped (CR-SEC-001).
	 *
	 * @return void
	 */
	public function test_menu_titles_are_escaped_under_a_hostile_translation(): void {
		$GLOBALS['es_optimizer_test']['translations'] = array(
			'Site Optimizer'          => '<img src=x onerror=alert(1)>Menu',
			'Site Optimizer Settings' => '<script>alert(2)</script>Page',
		);
		es_optimizer_add_settings_page();
		$page = $GLOBALS['es_optimizer_test']['pages'][0];

		$this->assertSame( '&lt;img src=x onerror=alert(1)&gt;Menu', $page['menu_title'] );
		$this->assertSame( '&lt;script&gt;alert(2)&lt;/script&gt;Page', $page['page_title'] );
	}

	/**
	 * The option is registered once, with its sanitizer, its defaults, and no REST exposure.
	 *
	 * @return void
	 */
	public function test_setting_registration(): void {
		es_optimizer_init_settings();
		$setting = $GLOBALS['es_optimizer_test']['settings'];

		$this->assertCount( 1, $setting );
		$this->assertSame( 'es_optimizer_settings', $setting[0]['option_group'] );
		$this->assertSame( 'es_optimizer_options', $setting[0]['option_name'] );
		$this->assertSame( 'es_optimizer_validate_options', $setting[0]['args']['sanitize_callback'] );
		$this->assertSame( es_optimizer_get_default_options(), $setting[0]['args']['default'] );
		$this->assertFalse( $setting[0]['args']['show_in_rest'] );
		$this->assertSame( 'array', $setting[0]['args']['type'] );
	}

	/**
	 * The sections of both forms in order, and one field for every option, each in its section and on the form of its tab.
	 *
	 * The menu shortcuts are one list, which their section prints.
	 *
	 * @return void
	 */
	public function test_sections_and_fields_cover_every_option(): void {
		es_optimizer_init_settings();
		$sections = $GLOBALS['es_optimizer_test']['sections'];
		$fields   = $GLOBALS['es_optimizer_test']['fields'];

		$this->assertSame( array( 'es_optimizer_assets', 'es_optimizer_page_head', 'es_optimizer_resource_hints', 'es_optimizer_admin_area', 'es_optimizer_users_list', 'es_optimizer_services', 'es_optimizer_comments', 'es_optimizer_admin_emails', 'es_optimizer_menu_shortcuts', 'es_optimizer_usernames', 'es_optimizer_remote_access' ), array_column( $sections, 'id' ) );
		$this->assertSame( array( 'Scripts and Styles', 'Page Head', 'Resource Hints', 'Admin Area', 'Users List', 'Services', 'Comments', 'Emails to the Administrator', 'Menu Shortcuts', 'Usernames', 'Access From Outside' ), array_column( $sections, 'title' ) );
		$this->assertSame( array( '__return_null', '__return_null', '__return_null', '__return_null', '__return_null', '__return_null', '__return_null', '__return_null', 'es_optimizer_render_menu_shortcuts', '__return_null', '__return_null' ), array_column( $sections, 'callback' ) );
		$pages = array_column( $sections, 'page', 'id' );
		$this->assertSame( array( 'es-optimizer-settings-frontend', 'es-optimizer-settings-frontend', 'es-optimizer-settings-frontend', 'es-optimizer-settings-services', 'es-optimizer-settings-services', 'es-optimizer-settings-services', 'es-optimizer-settings-services', 'es-optimizer-settings-services', 'es-optimizer-settings-services', 'es-optimizer-settings-privacy', 'es-optimizer-settings-privacy' ), array_values( $pages ) );

		$this->assertSame( array_values( array_diff( array_keys( es_optimizer_get_default_options() ), es_optimizer_get_menu_option_keys() ) ), $this->field_options_in_default_order( $fields ), 'Each other option has exactly one field.' );
		$by_section = array();
		foreach ( $fields as $field ) {
			$by_section[ $field['section'] ][] = $field['id'];
			$this->assertSame( $pages[ $field['section'] ], $field['page'], $field['id'] );
			if ( str_ends_with( $field['id'], '_domains' ) ) {
				// A text area's title is its label: a click on it only puts the cursor in the box.
				$this->assertSame( array( 'label_for' => 'es_optimizer_field_' . $field['id'], 'class' => 'es-optimizer-field' ), $field['args'] );
				$this->assertSame( 'es_optimizer_render_textarea_field', $field['callback'] );
				continue;
			}
			// A checkbox's title is plain text, so a click on it cannot toggle the setting.
			$this->assertSame( array( 'option' => $field['id'], 'class' => 'es-optimizer-field' ), $field['args'], $field['id'] );
			$this->assertSame( 'es_optimizer_render_checkbox_field', $field['callback'], $field['id'] );
		}
		$this->assertSame(
			array(
				'es_optimizer_assets'         => array( 'disable_emojis', 'remove_jquery_migrate', 'disable_classic_theme_styles', 'remove_recent_comments_style' ),
				'es_optimizer_page_head'      => array( 'remove_wp_version', 'remove_rsd_link', 'remove_shortlink', 'remove_rest_api_link', 'remove_oembed_links', 'remove_feed_links' ),
				'es_optimizer_resource_hints' => array( 'enable_preconnect', 'preconnect_domains', 'enable_dns_prefetch', 'dns_prefetch_domains' ),
				'es_optimizer_admin_area'     => array( 'heartbeat_control', 'disable_remote_patterns', 'disable_jetpack_ads' ),
				'es_optimizer_users_list'     => array( 'show_user_registered', 'show_user_orders' ),
				'es_optimizer_services'       => array( 'disable_post_via_email', 'disable_ai_features' ),
				'es_optimizer_comments'       => array( 'disable_comments' ),
				'es_optimizer_admin_emails'   => array( 'disable_new_user_emails', 'disable_reset_emails', 'disable_update_emails' ),
				'es_optimizer_usernames'      => array( 'hide_usernames', 'disable_author_pages' ),
				'es_optimizer_remote_access'  => array( 'disable_xmlrpc', 'disable_app_passwords' ),
			),
			$by_section
		);
	}

	/**
	 * The form of each tab knows its own options, and every option is on the form of one tab.
	 *
	 * @return void
	 */
	public function test_options_of_each_tab(): void {
		$frontend = es_optimizer_get_tab_options( 'frontend' );
		$services = es_optimizer_get_tab_options( 'services' );
		$privacy  = es_optimizer_get_tab_options( 'privacy' );

		$this->assertSame( array( 'heartbeat_control', 'disable_remote_patterns', 'disable_jetpack_ads', 'show_user_registered', 'show_user_orders', 'disable_post_via_email', 'disable_ai_features', 'disable_comments', 'disable_new_user_emails', 'disable_reset_emails', 'disable_update_emails', ...es_optimizer_get_menu_option_keys() ), $services );
		$this->assertCount( 14, $frontend );
		$this->assertSame( array( 'hide_usernames', 'disable_author_pages', 'disable_xmlrpc', 'disable_app_passwords' ), $privacy );
		$this->assertEqualsCanonicalizing( array_keys( es_optimizer_get_default_options() ), array( ...$frontend, ...$services, ...$privacy ), 'Each option is on one form.' );

		foreach ( array( '', 'security', 'autoload', 'es_optimizer_assets' ) as $other ) {
			$this->assertSame( array(), es_optimizer_get_tab_options( $other ), $other );
		}
	}

	/**
	 * Section and field titles are escaped when they are registered; WordPress prints them as given.
	 *
	 * @return void
	 */
	public function test_titles_are_escaped_when_registered(): void {
		$GLOBALS['es_optimizer_test']['translations'] = array(
			'Page Head'        => '<b>Header</b>',
			'Remove RSD Link'  => '<i>RSD</i>',
			'DNS Prefetch Domains' => '"DNS" & <u>lists</u>',
		);
		es_optimizer_init_settings();

		$this->assertContains( '&lt;b&gt;Header&lt;/b&gt;', array_column( $GLOBALS['es_optimizer_test']['sections'], 'title' ) );
		$titles = array_column( $GLOBALS['es_optimizer_test']['fields'], 'title', 'id' );
		$this->assertSame( '&lt;i&gt;RSD&lt;/i&gt;', $titles['remove_rsd_link'] );
		$this->assertSame( '&quot;DNS&quot; &amp; &lt;u&gt;lists&lt;/u&gt;', $titles['dns_prefetch_domains'] );
	}

	/**
	 * Without manage_options the page stops before printing anything.
	 *
	 * @return void
	 */
	public function test_page_refuses_a_user_without_the_capability(): void {
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'read' );

		try {
			$output = $this->capture( 'es_optimizer_settings_page' );
			$this->fail( 'The page rendered for a user without manage_options: ' . $output );
		} catch ( Es_Optimizer_Test_Die $stop ) {
			$this->assertSame( 'You do not have sufficient permissions to access this page.', $stop->getMessage() );
		}
	}

	/**
	 * A form posts to options.php with the plugin's group, names its tab, and prints the fields of that tab; the page labels its new-tab link.
	 *
	 * @return void
	 */
	public function test_page_prints_the_form_and_the_footer_link(): void {
		es_optimizer_init_settings();
		$_GET = array( 'tab' => 'frontend' );
		$page = $this->capture( 'es_optimizer_settings_page' );

		$this->assertStringContainsString( '<h1>Site Optimizer Settings</h1>', $page );
		$this->assertStringContainsString( '<form method="post" action="options.php">', $page );
		$this->assertStringContainsString( 'name="option_page" value="es_optimizer_settings"', $page );
		$this->assertStringContainsString( '<input type="hidden" name="es_optimizer_options[tab]" value="frontend" />', $page );
		$this->assertSame( 12, substr_count( $page, 'type="checkbox"' ) );
		$this->assertSame( 2, substr_count( $page, '<textarea ' ) );
		$this->assertStringContainsString( 'value="Save Changes"', $page );
		$this->assertMatchesRegularExpression(
			'#<a href="https://github\.com/EngineScript/EngineScript" target="_blank" rel="noopener noreferrer">\s*Visit the EngineScript GitHub page\s*<span class="screen-reader-text">\s*\(opens in a new tab\)\s*</span>\s*</a>#',
			$page,
			'The link says, inside the link, that it opens a new tab (CR-UI-002).'
		);

		$_GET = array( 'tab' => 'services' );
		$page = $this->capture( 'es_optimizer_settings_page' );
		$this->assertStringContainsString( 'name="option_page" value="es_optimizer_settings"', $page );
		$this->assertSame( 1, substr_count( $page, 'es_optimizer_options[tab]' ) );
		$this->assertStringContainsString( '<input type="hidden" name="es_optimizer_options[tab]" value="services" />', $page );
		$this->assertSame( 22, substr_count( $page, 'type="checkbox"' ), 'Eleven settings, ten menu shortcuts, and the box that ticks all of those.' );
		$this->assertStringNotContainsString( '<textarea ', $page );
		$this->assertStringContainsString( 'value="Save Changes"', $page );
	}

	/**
	 * The tabs in order, each with a link to its first page. Only a tab with more than one page has a second row.
	 *
	 * @return void
	 */
	public function test_tabs_and_their_pages(): void {
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users' );

		$tabs = fn ( string $current ): string => $this->capture( static fn () => es_optimizer_render_settings_tabs( es_optimizer_get_settings_pages(), $current ) );
		$html = $tabs( 'frontend' );

		preg_match_all( '#<a href="([^"]*)" class="nav-tab[^>]*>([^<]*)</a>#', $html, $links, PREG_SET_ORDER );
		$this->assertSame(
			array(
				'Overview'             => 'page=es-optimizer-settings',
				'Front End'            => 'page=es-optimizer-settings&tab=frontend',
				'Admin &amp; Services' => 'page=es-optimizer-settings&tab=services',
				'Database'             => 'page=es-optimizer-settings&tab=autoload',
				'Media'                => 'page=es-optimizer-settings&tab=images',
				'WooCommerce'          => 'page=es-optimizer-settings&tab=coupons',
				'Users'                => 'page=es-optimizer-settings&tab=users',
				'Security'             => 'page=es-optimizer-settings&tab=uploads',
				'Export &amp; Import'  => 'page=es-optimizer-settings&tab=transfer',
			),
			array_map( static fn ( string $url ): string => (string) wp_parse_url( html_entity_decode( $url ), PHP_URL_QUERY ), array_column( $links, 1, 2 ) )
		);
		$this->assertStringContainsString( 'class="nav-tab nav-tab-active" aria-current="page">Front End</a>', $html );
		$this->assertSame( 1, substr_count( $html, 'aria-current' ) );
		$this->assertStringNotContainsString( 'subsubsub', $html );

		$html = $tabs( 'autoload' );
		$this->assertStringContainsString( 'class="nav-tab nav-tab-active" aria-current="page">Database</a>', $html );
		$this->assertStringContainsString( '<nav aria-label="Tools on this tab"><ul class="subsubsub"><li><a href="', $html );
		$this->assertStringContainsString( 'tab=autoload" class="current" aria-current="page">Autoloaded Options</a> |</li>' . "\n" . '<li>', $html, 'The line break is the space after the separator.' );
		$this->assertStringContainsString( 'tab=postmeta">Post Meta</a> |</li>', $html );
		$this->assertStringContainsString( 'tab=content">Shortcodes &amp; Blocks</a></li>' . "\n" . '</ul></nav>', $html );

		$html = $tabs( 'postmeta' );
		$this->assertStringContainsString( 'class="nav-tab nav-tab-active" aria-current="true">Database</a>', $html, 'The tab is the current one, but its link leads to another page.' );
		$this->assertStringContainsString( 'tab=postmeta" class="current" aria-current="page">Post Meta</a> |</li>', $html );
		$this->assertSame( 1, substr_count( $html, 'nav-tab-active' ) );
	}

	/**
	 * The address picks a page by its key; anything else shows the first tab.
	 *
	 * @return void
	 */
	public function test_which_page_is_shown(): void {
		$GLOBALS['es_optimizer_test']['capabilities'] = array( 'manage_options', 'list_users', 'view_site_health_checks' );

		$page = static fn (): string => es_optimizer_get_current_page_key( es_optimizer_get_settings_pages() );
		$_GET = array();
		$this->assertSame( 'overview', $page() );

		foreach ( array( 'overview', 'frontend', 'services', 'autoload', 'postmeta', 'content', 'images', 'missing', 'coupons', 'users', 'uploads', 'corefiles', 'exposed', 'access', 'privacy', 'support' ) as $key ) {
			$_GET = array( 'tab' => $key );
			$this->assertSame( $key, $page() );
		}

		$_GET = array( 'tab' => 'PostMeta' );
		$this->assertSame( 'postmeta', $page(), 'A sanitized key.' );

		foreach ( array( '<script>', 'database', 'settings', array( 'postmeta' ) ) as $other ) {
			$_GET = array( 'tab' => $other );
			$this->assertSame( 'overview', $page() );
		}
	}

	/**
	 * The Security tab shows the uploads scan, the WordPress files, and the exposed files. On a network, a site administrator has only Account Privacy there.
	 *
	 * @return void
	 */
	public function test_security_tab(): void {
		$_GET = array( 'tab' => 'uploads' );
		$page = $this->capture( 'es_optimizer_settings_page' );

		$this->assertStringContainsString( 'class="nav-tab nav-tab-active" aria-current="page">Security</a>', $page );
		$this->assertStringContainsString( '<h2>Uploads Scan</h2><p>Find files in the uploads folder ', $page );
		$this->assertStringContainsString( 'tab=corefiles">WordPress Files</a>', $page );
		$this->assertStringContainsString( 'tab=exposed">Exposed Files</a>', $page );

		$_GET = array( 'tab' => 'corefiles' );
		$this->assertStringContainsString( '<h2>WordPress Files</h2><p>Compare the files of WordPress ', $this->capture( 'es_optimizer_settings_page' ) );

		$_GET = array( 'tab' => 'exposed' );
		$this->assertStringContainsString( '<h2>Exposed Files</h2><p>Find private files, such as backups, ', $this->capture( 'es_optimizer_settings_page' ) );

		$GLOBALS['es_optimizer_test']['multisite'] = true;
		$this->assertArrayNotHasKey( 'uploads', es_optimizer_get_settings_pages() );
		$this->assertArrayNotHasKey( 'corefiles', es_optimizer_get_settings_pages() );
		$this->assertArrayNotHasKey( 'exposed', es_optimizer_get_settings_pages() );
		$this->assertStringContainsString( 'tab=privacy" class="nav-tab">Security</a>', $this->capture( 'es_optimizer_settings_page' ) );
	}

	/**
	 * A hostile translation of any page string prints as text.
	 *
	 * @return void
	 */
	public function test_page_escapes_every_translated_string(): void {
		$payload                                      = '<img src=x onerror=alert(1)>';
		$GLOBALS['es_optimizer_test']['translations'] = array_fill_keys(
			array( 'Site Optimizer Settings', 'Choose what WordPress leaves out of the pages that visitors see, and list the domains for resource hints.', 'Front End', 'Security', 'Site Optimizer sections', 'Save Changes', 'This plugin is part of the EngineScript project.', 'Visit the EngineScript GitHub page', '(opens in a new tab)', 'What it does:', 'Format:', 'Removes one line from each page. No measurable speed change.', 'Disable WordPress Emojis', 'Optional suggestions: copy only the domains your site uses into the field above, one per line. This list starts empty; suggestions are not enabled automatically. Enable the setting and save your list to add hints.' ),
			$payload
		);
		es_optimizer_init_settings();
		$_GET = array( 'tab' => 'frontend' );
		$page = $this->capture( 'es_optimizer_settings_page' );

		$this->assertStringNotContainsString( '<img', $page );
		$this->assertGreaterThanOrEqual( 7, substr_count( $page, '&lt;img src=x onerror=alert(1)&gt;' ) );
	}

	/**
	 * A checkbox reflects the stored flag, read the way WordPress reads booleans.
	 *
	 * @return void
	 */
	public function test_checkbox_reflects_the_stored_flag(): void {
		es_optimizer_init_settings();
		$args = array( 'option' => 'remove_rsd_link' );

		$off = $this->capture( static fn () => es_optimizer_render_checkbox_field( $args ) );
		$this->assertStringContainsString( 'id="es_optimizer_field_remove_rsd_link" type="checkbox" name="es_optimizer_options[remove_rsd_link]" value="1"', $off );
		$this->assertStringNotContainsString( 'checked', $off );

		$this->store_options( array( 'remove_rsd_link' => 1 ) );
		$this->assertStringContainsString( "checked='checked'", $this->capture( static fn () => es_optimizer_render_checkbox_field( $args ) ) );

		$this->store_options( array( 'remove_rsd_link' => 'false' ) );
		$this->assertStringNotContainsString( 'checked', $this->capture( static fn () => es_optimizer_render_checkbox_field( $args ) ), 'A stored "false" is off (CR-SEM-003).' );
	}

	/**
	 * A field whose arguments name no option of the plugin prints nothing.
	 *
	 * @return void
	 */
	public function test_fields_ignore_unknown_arguments(): void {
		foreach ( array( array(), array( 'label_for' => 'other_field' ), array( 'label_for' => 'es_optimizer_field_unknown' ), array( 'option' => 'unknown' ), array( 'option' => array( 'remove_rsd_link' ) ) ) as $args ) {
			$this->assertSame( '', $this->capture( static fn () => es_optimizer_render_checkbox_field( $args ) ) );
			$this->assertSame( '', $this->capture( static fn () => es_optimizer_render_textarea_field( $args ) ) );
		}
		$this->assertSame( '', $this->capture( static fn () => es_optimizer_render_checkbox_field( array( 'option' => 'preconnect_domains' ) ) ), 'A text-area option is not a checkbox.' );
		$this->assertSame( 'remove_rsd_link', es_optimizer_get_option_name_from_field_args( array( 'option' => 'remove_rsd_link' ) ) );
		$this->assertSame( 'remove_rsd_link', es_optimizer_get_option_name_from_field_args( array( 'label_for' => 'es_optimizer_field_remove_rsd_link' ) ) );
		$this->assertSame( '', es_optimizer_get_option_name_from_field_args( array( 'label_for' => 'field_remove_rsd_link' ) ) );
	}

	/**
	 * Only the checkbox toggles a setting: its one label is for screen readers, and the help is plain text tied to it.
	 *
	 * @return void
	 */
	public function test_only_the_checkbox_toggles_a_setting(): void {
		es_optimizer_init_settings();

		// The title row is WordPress's own markup: test_sections_and_fields_cover_every_option checks
		// that checkboxes register no label_for, which is what makes WordPress print the title as text.
		foreach ( array_diff( es_optimizer_get_boolean_option_keys(), es_optimizer_get_menu_option_keys() ) as $option ) {
			$id     = 'es_optimizer_field_' . $option;
			$output = $this->capture( static fn () => es_optimizer_render_checkbox_field( array( 'option' => $option ) ) );

			$this->assertSame( 1, substr_count( $output, '<label' ), $option );
			$this->assertStringContainsString( '<label for="' . $id . '" class="screen-reader-text">' . esc_html( es_optimizer_get_field_title( $option ) ) . '</label>', $output );
			$this->assertStringContainsString( 'aria-describedby="' . $id . '_description"', $output );
			$this->assertMatchesRegularExpression( '#/>\s*<div id="' . $id . '_description" class="description">\s*<p><strong>What it does:</strong> #', $output, 'The help follows the checkbox, outside any label.' );
		}
	}

	/**
	 * Every setting explains what it does, its effect, and its performance, in that order. The menu shortcuts share one text.
	 *
	 * @return void
	 */
	public function test_every_setting_has_three_part_help(): void {
		$help = es_optimizer_get_option_help();

		$expected = array_diff( array_keys( es_optimizer_get_default_options() ), es_optimizer_get_menu_option_keys() );
		$actual   = array_keys( $help );
		sort( $expected );
		sort( $actual );
		$this->assertSame( $expected, $actual, 'One entry per option.' );
		foreach ( $help as $option => $parts ) {
			$this->assertSame( array( 'what', 'effect', 'performance' ), array_keys( $parts ), $option );
			foreach ( $parts as $part => $text ) {
				$this->assertNotSame( '', trim( $text ), "{$option} {$part}" );
			}
		}

		$output = $this->capture( static fn () => es_optimizer_render_option_help( 'disable_emojis' ) );
		$this->assertSame( 3, substr_count( $output, '<p><strong>' ) );
		$this->assertStringContainsString( '<p><strong>Effect on your site:</strong> ', $output );
		$this->assertStringContainsString( '<p><strong>Performance:</strong> ', $output );
		$this->assertSame( '', $this->capture( static fn () => es_optimizer_render_option_help( 'unknown' ) ) );
		$this->assertSame( '', es_optimizer_get_field_title( 'unknown' ) );
	}

	/**
	 * A text area shows the three-part help, then its format rules.
	 *
	 * @return void
	 */
	public function test_textarea_shows_help_then_format(): void {
		es_optimizer_init_settings();
		$output = $this->capture( static fn () => es_optimizer_render_textarea_field( array( 'label_for' => 'es_optimizer_field_dns_prefetch_domains' ) ) );

		$this->assertMatchesRegularExpression( '#<p><strong>What it does:</strong> .*<p><strong>Effect on your site:</strong> .*<p><strong>Performance:</strong> .*<p><strong>Format:</strong> DNS prefetch performs only a DNS lookup#s', $output );
	}

	/**
	 * A stored list is printed as text in the text area, and the description is tied to it.
	 *
	 * @return void
	 */
	public function test_textarea_escapes_the_stored_list(): void {
		es_optimizer_init_settings();
		$this->store_options( array( 'preconnect_domains' => "https://ok.example.org\n</textarea><script>alert(1)</script>" ) );
		$output = $this->capture( static fn () => es_optimizer_render_textarea_field( array( 'label_for' => 'es_optimizer_field_preconnect_domains' ) ) );

		$this->assertStringNotContainsString( '<script>', $output );
		$this->assertStringContainsString( "https://ok.example.org\n&lt;/textarea&gt;&lt;script&gt;alert(1)&lt;/script&gt;</textarea>", $output );
		$this->assertStringContainsString( 'aria-describedby="es_optimizer_field_preconnect_domains_description"', $output );
		$this->assertStringContainsString( '<div id="es_optimizer_field_preconnect_domains_description" class="description">', $output );
	}

	/**
	 * Suggestions are printed below the two lists only, and are never stored.
	 *
	 * @return void
	 */
	public function test_suggestions_are_help_text_only(): void {
		es_optimizer_init_settings();
		$preconnect = $this->capture( static fn () => es_optimizer_render_textarea_field( array( 'label_for' => 'es_optimizer_field_preconnect_domains' ) ) );
		$dns        = $this->capture( static fn () => es_optimizer_render_textarea_field( array( 'label_for' => 'es_optimizer_field_dns_prefetch_domains' ) ) );

		$this->assertStringContainsString( "<pre>https://fonts.googleapis.com\nhttps://fonts.gstatic.com\nhttps://s.w.org\nhttps://wordpress.com\nhttps://cdnjs.cloudflare.com\nhttps://www.googletagmanager.com</pre>", $preconnect );
		$this->assertStringContainsString( '<pre>https://adservice.google.com</pre>', $dns );
		$this->assertStringContainsString( '></textarea>', $preconnect, 'The list itself starts empty.' );
		$this->assertSame( array(), es_optimizer_get_domain_suggestions( 'disable_emojis' ) );
		$this->assertSame( '', es_optimizer_get_options()['preconnect_domains'] );
	}

	/**
	 * A saved list over a limit, or a preconnect entry with a port, is explained under the field.
	 *
	 * @return void
	 */
	public function test_descriptions_explain_saved_lists_that_add_no_hints(): void {
		es_optimizer_init_settings();
		$preconnect = array( 'label_for' => 'es_optimizer_field_preconnect_domains' );
		$dns        = array( 'label_for' => 'es_optimizer_field_dns_prefetch_domains' );

		$this->store_options( array( 'preconnect_domains' => implode( "\n", array_fill( 0, 101, 'https://a.example.org' ) ) ) );
		$this->assertStringContainsString( 'This saved list exceeds a size limit.', $this->capture( static fn () => es_optimizer_render_textarea_field( $preconnect ) ) );

		$this->store_options( array( 'preconnect_domains' => 'https://a.example.org:8443', 'dns_prefetch_domains' => 'https://a.example.org:8443' ) );
		$this->assertStringContainsString( 'Some saved preconnect entries use unsupported ports.', $this->capture( static fn () => es_optimizer_render_textarea_field( $preconnect ) ) );
		$this->assertStringNotContainsString( 'unsupported ports', $this->capture( static fn () => es_optimizer_render_textarea_field( $dns ) ), 'A port is fine for DNS prefetch.' );

		$this->store_options( array( 'preconnect_domains' => 'https://a.example.org' ) );
		$output = $this->capture( static fn () => es_optimizer_render_textarea_field( $preconnect ) );
		$this->assertStringNotContainsString( 'size limit', $output );
		$this->assertStringNotContainsString( 'unsupported ports', $output );
		$this->assertStringContainsString( 'Limits: 32768 bytes per list, 100 nonblank lines, and 512 bytes per nonblank line.', $output );
	}

	/**
	 * A field description that is not text reads as empty.
	 *
	 * @return void
	 */
	public function test_field_description_lookup(): void {
		$this->assertSame( '', es_optimizer_get_field_description( 'disable_emojis' ) );
		$GLOBALS['es_optimizer_field_descriptions'] = array( 'disable_emojis' => array( 'not text' ), 'remove_rsd_link' => 7 );
		$this->assertSame( '', es_optimizer_get_field_description( 'disable_emojis' ) );
		$this->assertSame( '7', es_optimizer_get_field_description( 'remove_rsd_link' ) );
		$GLOBALS['es_optimizer_field_descriptions'] = 'not an array';
		$this->assertSame( '', es_optimizer_get_field_description( 'remove_rsd_link' ) );
	}

	/**
	 * The Plugins screen gets a Settings link first; anything other than a list passes through (CR-SEM-002).
	 *
	 * @return void
	 */
	public function test_settings_link(): void {
		$links = es_optimizer_add_settings_link( array( 'deactivate' => '<a>Deactivate</a>' ) );

		$this->assertSame( array( 0 => '<a href="https://site.example/wp-admin/options-general.php?page=es-optimizer-settings">Settings</a>', 'deactivate' => '<a>Deactivate</a>' ), $links );
		foreach ( array( null, false, 'text', 7 ) as $foreign ) {
			$this->assertSame( $foreign, es_optimizer_add_settings_link( $foreign ) );
		}
		$GLOBALS['es_optimizer_test']['translations'] = array( 'Settings' => '<b>Settings</b>' );
		$this->assertStringContainsString( '>&lt;b&gt;Settings&lt;/b&gt;</a>', es_optimizer_add_settings_link( array() )[0] );
	}

	/**
	 * The option names of the recorded fields, ordered as the defaults are.
	 *
	 * @param array<int, array<string, mixed>> $fields Recorded fields.
	 * @return array<int, string> Option names.
	 */
	private function field_options_in_default_order( array $fields ): array {
		$ids   = array_column( $fields, 'id' );
		$order = array_flip( array_keys( es_optimizer_get_default_options() ) );
		usort( $ids, static fn ( string $a, string $b ): int => ( $order[ $a ] ?? PHP_INT_MAX ) <=> ( $order[ $b ] ?? PHP_INT_MAX ) );
		return $ids;
	}
}
