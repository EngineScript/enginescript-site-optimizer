<?php
/**
 * Admin settings page and Settings API registration.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Initialize the plugin settings.
 *
 * @since 1.0.0
 */
function es_optimizer_init_settings(): void {
	register_setting(
		'es_optimizer_settings',
		'es_optimizer_options',
		[
			'sanitize_callback' => 'es_optimizer_validate_options',
			'default'           => es_optimizer_get_default_options(),
			'show_in_rest'      => false,
			'type'              => 'array',
		]
	);

	es_optimizer_register_settings_sections();
}

/**
 * Register all settings sections and fields, each for the form of its tab.
 *
 * @since 2.0.0
 */
function es_optimizer_register_settings_sections(): void {
	$pages = [];

	foreach ( es_optimizer_get_settings_sections() as $section_id => $section ) {
		$pages[ $section_id ] = 'es-optimizer-settings-' . $section['tab'];
		add_settings_section(
			$section_id,
			esc_html( $section['title'] ),
			'es_optimizer_menu_shortcuts' === $section_id ? 'es_optimizer_render_menu_shortcuts' : '__return_null',
			$pages[ $section_id ]
		);
	}

	foreach ( es_optimizer_get_settings_fields() as $field ) {
		$page = $pages[ $field['section'] ] ?? '';

		// The section of the menu shortcuts prints them as one list.
		if ( 'shortcut' === $field['type'] ) {
			continue;
		}

		if ( 'textarea' === $field['type'] ) {
			es_optimizer_register_textarea_field( $page, $field['section'], $field['option'], $field['title'], $field['description'] );
			continue;
		}

		es_optimizer_register_checkbox_field( $page, $field['section'], $field['option'], $field['title'] );
	}
}

/**
 * Get the settings sections, with the tab that shows each one and its heading.
 *
 * @since 2.0.0
 * @since 2.8.0 Returns the tab of each section too.
 * @return array<string, array{tab: string, title: string}> Tab and heading keyed by section ID.
 */
function es_optimizer_get_settings_sections(): array {
	return [
		'es_optimizer_assets'         => [
			'tab'   => 'frontend',
			'title' => __( 'Scripts and Styles', 'enginescript-site-optimizer' ),
		],
		'es_optimizer_page_head'      => [
			'tab'   => 'frontend',
			'title' => __( 'Page Head', 'enginescript-site-optimizer' ),
		],
		'es_optimizer_resource_hints' => [
			'tab'   => 'frontend',
			'title' => __( 'Resource Hints', 'enginescript-site-optimizer' ),
		],
		'es_optimizer_admin_area'     => [
			'tab'   => 'services',
			'title' => __( 'Admin Area', 'enginescript-site-optimizer' ),
		],
		'es_optimizer_users_list'     => [
			'tab'   => 'services',
			'title' => __( 'Users List', 'enginescript-site-optimizer' ),
		],
		'es_optimizer_services'       => [
			'tab'   => 'services',
			'title' => __( 'Services', 'enginescript-site-optimizer' ),
		],
		'es_optimizer_comments'       => [
			'tab'   => 'services',
			'title' => __( 'Comments', 'enginescript-site-optimizer' ),
		],
		'es_optimizer_admin_emails'   => [
			'tab'   => 'services',
			'title' => __( 'Emails to the Administrator', 'enginescript-site-optimizer' ),
		],
		'es_optimizer_menu_shortcuts' => [
			'tab'   => 'services',
			'title' => __( 'Menu Shortcuts', 'enginescript-site-optimizer' ),
		],
		'es_optimizer_usernames'      => [
			'tab'   => 'privacy',
			'title' => __( 'Usernames', 'enginescript-site-optimizer' ),
		],
		'es_optimizer_remote_access'  => [
			'tab'   => 'privacy',
			'title' => __( 'Access From Outside', 'enginescript-site-optimizer' ),
		],
	];
}

/**
 * Get settings field definitions.
 *
 * @since 2.0.0
 * @return array<int, array{type: string, section: string, option: string, title: string, description: string}>
 */
function es_optimizer_get_settings_fields(): array {
	return array_merge(
		es_optimizer_get_asset_settings_fields(),
		es_optimizer_get_page_head_settings_fields(),
		es_optimizer_get_resource_hint_settings_fields(),
		es_optimizer_get_service_settings_fields(),
		es_optimizer_get_menu_shortcut_settings_fields(),
		es_optimizer_get_privacy_settings_fields()
	);
}

/**
 * Get the options that the form of a tab holds.
 *
 * @since 2.8.0
 * @param string $tab Tab key.
 * @return array<int, string> Option names; none for a tab without a form.
 */
function es_optimizer_get_tab_options( string $tab ): array {
	$sections = array_filter( es_optimizer_get_settings_sections(), static fn ( array $section ): bool => $section['tab'] === $tab );
	$fields   = array_filter( es_optimizer_get_settings_fields(), static fn ( array $field ): bool => isset( $sections[ $field['section'] ] ) );

	return array_column( $fields, 'option' );
}

/**
 * Get the field definitions of the scripts and styles that WordPress adds to pages.
 *
 * @since 2.8.0
 * @return array<int, array{type: string, section: string, option: string, title: string, description: string}>
 */
function es_optimizer_get_asset_settings_fields(): array {
	$section = 'es_optimizer_assets';

	return [
		es_optimizer_get_checkbox_field_definition( $section, 'disable_emojis', __( 'Disable WordPress Emojis', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( $section, 'remove_jquery_migrate', __( 'Remove jQuery Migrate', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( $section, 'disable_classic_theme_styles', __( 'Disable Classic Theme Styles', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( $section, 'remove_recent_comments_style', __( 'Remove Recent Comments Style', 'enginescript-site-optimizer' ) ),
	];
}

/**
 * Get the field definitions of the tags and links in the page head.
 *
 * @since 2.8.0
 * @return array<int, array{type: string, section: string, option: string, title: string, description: string}>
 */
function es_optimizer_get_page_head_settings_fields(): array {
	$section = 'es_optimizer_page_head';

	return [
		es_optimizer_get_checkbox_field_definition( $section, 'remove_wp_version', __( 'Remove WordPress Version', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( $section, 'remove_rsd_link', __( 'Remove RSD Link', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( $section, 'remove_shortlink', __( 'Remove Shortlink', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( $section, 'remove_rest_api_link', __( 'Remove REST API Link', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( $section, 'remove_oembed_links', __( 'Remove oEmbed Discovery Links', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( $section, 'remove_feed_links', __( 'Remove Feed Links', 'enginescript-site-optimizer' ) ),
	];
}

/**
 * Get the field definitions of the resource hints.
 *
 * @since 2.8.0
 * @return array<int, array{type: string, section: string, option: string, title: string, description: string}>
 */
function es_optimizer_get_resource_hint_settings_fields(): array {
	$section = 'es_optimizer_resource_hints';

	return [
		es_optimizer_get_checkbox_field_definition( $section, 'enable_preconnect', __( 'Enable Preconnect', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_textarea_field_definition(
			$section,
			'preconnect_domains',
			__( 'Preconnect Domains', 'enginescript-site-optimizer' ),
			__( 'Use preconnect for domains that host critical resources. Enter one HTTPS domain per line, with no port or port 443 only. Do not include file paths, query parameters, fragments, or credentials. Invalid lines are removed on save; an all-invalid list is cleared. Domain checks do not verify DNS destinations.', 'enginescript-site-optimizer' ) . ' ' . es_optimizer_get_domain_list_limits_description()
		),
		es_optimizer_get_checkbox_field_definition( $section, 'enable_dns_prefetch', __( 'Enable DNS Prefetch', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_textarea_field_definition(
			$section,
			'dns_prefetch_domains',
			__( 'DNS Prefetch Domains', 'enginescript-site-optimizer' ),
			__( 'DNS prefetch performs only a DNS lookup of the domain name; ports do not affect the hint. Enter one HTTPS domain per line without file paths, query parameters, fragments, or credentials. Invalid lines are removed on save; an all-invalid list is cleared. Domain checks do not verify DNS destinations.', 'enginescript-site-optimizer' ) . ' ' . es_optimizer_get_domain_list_limits_description()
		),
	];
}

/**
 * Get the field definitions of the admin area, of the list of users, of the services that WordPress runs, of comments, and of its emails.
 *
 * @since 2.8.0
 * @return array<int, array{type: string, section: string, option: string, title: string, description: string}>
 */
function es_optimizer_get_service_settings_fields(): array {
	return [
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_admin_area', 'heartbeat_control', __( 'Limit Heartbeat', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_admin_area', 'disable_remote_patterns', __( 'Disable Pattern Directory Patterns', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_admin_area', 'disable_jetpack_ads', __( 'Disable Jetpack Promotions', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_users_list', 'show_user_registered', __( 'Show Registration Date', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_users_list', 'show_user_orders', __( 'Show Number of Orders', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_services', 'disable_post_via_email', __( 'Disable Post via Email', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_services', 'disable_ai_features', __( 'Disable WordPress AI Support', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_comments', 'disable_comments', __( 'Turn Off Comments', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_admin_emails', 'disable_new_user_emails', __( 'Disable New Account Emails', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_admin_emails', 'disable_reset_emails', __( 'Disable Password Change Emails', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_admin_emails', 'disable_update_emails', __( 'Disable Successful Update Emails', 'enginescript-site-optimizer' ) ),
	];
}

/**
 * Get the field definitions of the menu shortcuts.
 *
 * @since 2.8.0
 * @return array<int, array{type: string, section: string, option: string, title: string, description: string}>
 */
function es_optimizer_get_menu_shortcut_settings_fields(): array {
	$fields = [];

	foreach ( es_optimizer_get_menu_shortcuts() as $option_name => $shortcut ) {
		$fields[] = es_optimizer_get_field_definition( 'shortcut', 'es_optimizer_menu_shortcuts', $option_name, $shortcut['title'], '' );
	}

	return $fields;
}

/**
 * Get the field definitions of the account privacy settings.
 *
 * @since 2.8.0
 * @return array<int, array{type: string, section: string, option: string, title: string, description: string}>
 */
function es_optimizer_get_privacy_settings_fields(): array {
	return [
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_usernames', 'hide_usernames', __( 'Hide Usernames', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_usernames', 'disable_author_pages', __( 'Disable Author Pages', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_remote_access', 'disable_xmlrpc', __( 'Disable XML-RPC', 'enginescript-site-optimizer' ) ),
		es_optimizer_get_checkbox_field_definition( 'es_optimizer_remote_access', 'disable_app_passwords', __( 'Disable Application Passwords', 'enginescript-site-optimizer' ) ),
	];
}

/**
 * Describe the finite domain-list policy shared by both textarea controls.
 *
 * @since 2.2.0
 * @return string Localized plain-text instructions.
 */
function es_optimizer_get_domain_list_limits_description(): string {
	return sprintf(
		/* translators: 1: Maximum bytes per domain list, 2: Maximum nonblank lines, 3: Maximum bytes per nonblank line. */
		__( 'Limits: %1$d bytes per list, %2$d nonblank lines, and %3$d bytes per nonblank line. Duplicate and invalid lines count toward the limit. Oversize submissions keep your previous list.', 'enginescript-site-optimizer' ),
		ES_SITE_OPTIMIZER_MAX_DOMAIN_LIST_BYTES,
		ES_SITE_OPTIMIZER_MAX_DOMAIN_LINES,
		ES_SITE_OPTIMIZER_MAX_DOMAIN_LINE_BYTES
	);
}

/**
 * Get optional domain suggestions for display in settings help only.
 *
 * @since 2.3.0
 * @param string $option_name Domain-list option name.
 * @return array<int, string> Suggested domains, never used as saved defaults.
 */
function es_optimizer_get_domain_suggestions( string $option_name ): array {
	return match ( $option_name ) {
		'preconnect_domains' => [
			'https://fonts.googleapis.com',
			'https://fonts.gstatic.com',
			'https://s.w.org', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Selectable help text only; no remote asset is loaded.
			'https://wordpress.com',
			'https://cdnjs.cloudflare.com', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Selectable help text only; no remote asset is loaded.
			'https://www.googletagmanager.com',
		],
		'dns_prefetch_domains' => [ 'https://adservice.google.com' ],
		default => [],
	};
}

/**
 * Get the title of a settings field.
 *
 * @since 2.4.0
 * @param string $option_name Option name.
 * @return string Field title, or an empty string for an unknown option.
 */
function es_optimizer_get_field_title( string $option_name ): string {
	foreach ( es_optimizer_get_settings_fields() as $field ) {
		if ( $field['option'] === $option_name ) {
			return $field['title'];
		}
	}

	return '';
}

/**
 * Get the help text shown under each setting.
 *
 * Every setting explains what it does, its effect on the site, and its
 * performance gain or cost, so that the person changing it can decide well.
 *
 * @since 2.4.0
 * @return array<string, array{what: string, effect: string, performance: string}> Help text keyed by option name.
 */
function es_optimizer_get_option_help(): array {
	return [
		'disable_emojis'               => [
			'what'        => __( 'Stops WordPress from adding its emoji detection script and emoji styles to every page, the admin area, and embedded posts, and from replacing emoji in feeds and emails with images from WordPress.org.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Emoji still appear, drawn by the visitor\'s own device, which every current browser and operating system supports. On very old systems without emoji fonts, some emoji may show as empty boxes. Emoji in feeds and emails stay as characters instead of images.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Removes a small inline script and its styles from every page, and the check that script runs in the browser: a small gain for visitors. No change on the server.', 'enginescript-site-optimizer' ),
		],
		'remove_jquery_migrate'        => [
			'what'        => __( 'Stops loading jQuery Migrate on the front end when a theme or plugin loads jQuery. jQuery Migrate restores functions that newer jQuery versions removed. The admin area is not changed.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Front-end code written for old jQuery versions can stop working, which shows as broken sliders, menus, or forms and as errors in the browser console. Check the interactive parts of the site after turning this on. Pages that do not load jQuery are not affected.', 'enginescript-site-optimizer' ),
			'performance' => __( 'One script file fewer to download and run on every page that loads jQuery: a small gain for visitors. No change on the server.', 'enginescript-site-optimizer' ),
		],
		'disable_classic_theme_styles' => [
			'what'        => __( 'Removes the small classic-theme stylesheet that WordPress adds on the front end for themes without a theme.json file. It gives the Button and File blocks their default look. Block themes never load it, so on them this setting changes nothing. The editor is not changed.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Buttons and File blocks in your content may lose their default spacing and colors if the theme does not style them itself. A stylesheet that another plugin loads on top of this one will not load either.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Removes a few lines of CSS, usually printed inline in the page head, on classic themes: a very small gain for visitors. No change on the server.', 'enginescript-site-optimizer' ),
		],
		'heartbeat_control'            => [
			'what'        => __( 'Limits the Heartbeat, a script that keeps a page in touch with the server through regular background requests. On the front end it stops the script from loading; WordPress loads it there only when a theme or plugin asks for it. On admin screens it sends a request every 120 seconds instead of every 60. The post editor, the site editor, and the Customizer keep the usual timing.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Front-end features that rely on the Heartbeat, such as live chat, live notifications, or front-end editing in some plugins, stop updating, and their scripts may not load. In the admin area, dashboard widgets that refresh through the Heartbeat update half as often, and the notice that your login has expired can appear up to two minutes later. Post locking and autosave in the editors are not changed.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Each Heartbeat request loads WordPress in full on the server and is never served from a page cache. Halving them on admin screens, and removing them from the front end, saves server work, which adds up when several people keep the admin area open. Visitors see no difference in page speed.', 'enginescript-site-optimizer' ),
		],
		'disable_remote_patterns'      => [
			'what'        => __( 'Stops the block editor from loading patterns from the WordPress.org Pattern Directory: the general and featured patterns, and the directory patterns a theme asks for. Patterns that come with your theme, your plugins, or WordPress itself, and the patterns you create, stay available.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'The pattern inserter shows far fewer ready-made patterns, because most of the patterns it offers come from the directory. Patterns already used in your content are not changed.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Saves the requests the server makes to WordPress.org when the editor loads patterns, and the stored copies of their results, which are refreshed about every hour. The editor\'s pattern list can open faster. No change on the front end.', 'enginescript-site-optimizer' ),
		],
		'remove_wp_version'            => [
			'what'        => __( 'Removes the generator tag that names your WordPress version from the page head and from your RSS, Atom, and other feeds. Version numbers on script and stylesheet addresses, and export files, are left as they are.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Hides the version from casual inspection and from scanners that read the tag. It is not real protection, because the version can be worked out in other ways; keeping WordPress up to date matters far more. Nothing on the site looks different.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Removes one line from each page and feed. No measurable speed change.', 'enginescript-site-optimizer' ),
		],
		'remove_rsd_link'              => [
			'what'        => __( 'Removes the Really Simple Discovery (RSD) link from the page head. Old desktop blogging programs used it to find the site\'s XML-RPC address.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'A blogging program that relies on this link may need the XML-RPC address entered by hand. XML-RPC itself keeps working; only the link is removed. Most sites notice no difference.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Removes one line from each page. No measurable speed change.', 'enginescript-site-optimizer' ),
		],
		'remove_shortlink'             => [
			'what'        => __( 'Removes the shortlink, the short ?p=123 address of a post, from the page head and from the Link header that WordPress sends with each page.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Shortlinks still work when someone uses them; they are only no longer advertised. A tool that reads the shortlink from the page uses the full address instead.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Removes one line from each page and one response header. No measurable speed change.', 'enginescript-site-optimizer' ),
		],
		'remove_recent_comments_style' => [
			'what'        => __( 'Stops WordPress from printing a small inline style for the classic Recent Comments widget. WordPress prints it only on classic themes that support widgets.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'The widget\'s links may look slightly different if your theme relied on that style. Block themes and the Latest Comments block are not affected.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Removes a few bytes of CSS from pages that show the widget. No measurable speed change.', 'enginescript-site-optimizer' ),
		],
		'remove_rest_api_link'         => [
			'what'        => __( 'Removes the link to the site\'s REST API address from the page head and from the Link header that WordPress sends with each page.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'The REST API keeps working: the block editor, mobile apps, and plugins that use it are not affected. Only the advertised address is removed, which a few tools and services use to find the API on their own.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Removes one line from each page and one response header. No measurable speed change.', 'enginescript-site-optimizer' ),
		],
		'remove_oembed_links'          => [
			'what'        => __( 'Removes the oEmbed discovery links from the page head of posts and pages. Other sites read them to show one of your posts as an embedded card when someone pastes its link.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'A link to one of your posts pasted into another WordPress site, or into some apps and services, shows as a plain link instead of a card. Embedding videos, posts, and other content from other sites in your own posts keeps working.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Removes two lines from each post and page. No measurable speed change.', 'enginescript-site-optimizer' ),
		],
		'remove_feed_links'            => [
			'what'        => __( 'Removes the links to the site\'s RSS feeds, for posts, comments, and categories, tags, or authors, from the page head.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'The feeds keep working at their usual addresses, but browsers and feed readers can no longer find them from a page, so someone who subscribes by entering the site\'s address may need the feed\'s address instead. Leave this off if people follow the site in a feed reader.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Removes a few lines from each page. No measurable speed change.', 'enginescript-site-optimizer' ),
		],
		'disable_ai_features'          => [
			'what'        => __( 'Tells WordPress that AI features are not supported on this site. WordPress then does not register its built-in AI provider connectors, and refuses AI provider connectors from plugins.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'AI features that rely on WordPress\'s AI support are unavailable, including those in plugins that check for it. Connectors that are not AI providers, such as Akismet, are not affected. Setting the WP_AI_SUPPORT constant to false in wp-config.php has the same effect.', 'enginescript-site-optimizer' ),
			'performance' => __( 'No measurable speed change. WordPress only skips registering its AI provider connectors on each request.', 'enginescript-site-optimizer' ),
		],
		'disable_jetpack_ads'          => [
			'what'        => __( 'Turns off Jetpack\'s promotional notices, its Just-in-Time upgrade messages, and its Blaze prompts to advertise your posts. It does nothing unless Jetpack is installed.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Jetpack keeps working; you no longer see its upgrade and advertising prompts in the admin area. Visitors see no difference.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Jetpack skips loading and showing these messages, which saves a little work and some requests in the admin area. No change on the front end.', 'enginescript-site-optimizer' ),
		],
		'disable_post_via_email'       => [
			'what'        => __( 'Turns off publishing by email: the mail server settings disappear from Settings > Writing and can no longer be saved, and the wp-mail.php address that collects the mail refuses requests.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Nobody can publish posts by sending email to the configured mailbox. Existing posts are not affected. Leave this off if you post by email.', 'enginescript-site-optimizer' ),
			'performance' => __( 'No speed change. It closes a rarely used way into the site.', 'enginescript-site-optimizer' ),
		],
		'enable_preconnect'            => [
			'what'        => __( 'Adds a preconnect hint to the page head for each domain in the Preconnect Domains list, so the browser opens a connection to those servers before it needs them. Front-end pages only; the admin area and the login page are skipped.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Files from those domains, such as web fonts, can start downloading sooner. A listed domain that the page does not use wastes a connection.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Can save one or more network round trips the first time each listed domain is used, which helps most on slow or distant connections. Each hint costs the browser a connection, so list only the few domains that serve files a page needs early. No measurable cost on the server.', 'enginescript-site-optimizer' ),
		],
		'preconnect_domains'           => [
			'what'        => __( 'The domains that get a preconnect hint while Enable Preconnect is on.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Only the domains entered here get hints. The suggestions below are examples and are never added on their own.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Two or three domains are usually enough. More hints compete for the browser\'s connections and can slow down the files that matter most.', 'enginescript-site-optimizer' ),
		],
		'enable_dns_prefetch'          => [
			'what'        => __( 'Adds a DNS prefetch hint to the page head for each domain in the DNS Prefetch Domains list, so the browser looks up those domain names before it needs them. Front-end pages only; the admin area and the login page are skipped.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Requests to those domains start slightly sooner. Unlike preconnect, no connection is opened, so it suits domains that are used later or only on some pages.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Saves the name lookup, often a few tens of milliseconds, the first time each listed domain is used. It costs the browser very little, even for a domain that ends up unused. No measurable cost on the server.', 'enginescript-site-optimizer' ),
		],
		'dns_prefetch_domains'         => [
			'what'        => __( 'The domains that get a DNS prefetch hint while Enable DNS Prefetch is on.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Only the domains entered here get hints. The suggestion below is an example and is never added on its own.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Lookups are cheap, so a longer list does little harm, but each entry only helps if pages request files from that domain.', 'enginescript-site-optimizer' ),
		],
	] + es_optimizer_get_users_list_option_help() + es_optimizer_get_comments_option_help() + es_optimizer_get_emails_option_help() + es_optimizer_get_privacy_option_help();
}

/**
 * Get the help text of the columns on the list of users.
 *
 * @since 2.8.0
 * @return array<string, array{what: string, effect: string, performance: string}> Help text keyed by option name.
 */
function es_optimizer_get_users_list_option_help(): array {
	return [
		'show_user_registered' => [
			'what'        => __( 'Adds a Registered column to Users > All Users with the date on which each account was made. A click on the heading sorts the list by it, the newest accounts first.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Everybody who can open the list of users sees the column, and can hide it there under Screen Options. Visitors see no difference.', 'enginescript-site-optimizer' ),
			'performance' => __( 'WordPress has read the date already, so showing it costs nothing. No change on the front end.', 'enginescript-site-optimizer' ),
		],
		'show_user_orders'     => [
			'what'        => __( 'Adds an Orders column to Users > All Users with the number of WooCommerce orders of each customer. The number links to these orders. A click on the heading sorts the list by it, the most orders first. It does nothing unless WooCommerce is active.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Only people who can edit orders see the column, and can hide it there under Screen Options. It counts the orders that the Orders screen lists for a customer, whatever their status. Orders in the Trash, checkouts that were never finished, and orders placed without an account are not counted. Visitors see no difference.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Each page of the list asks the database one more question. With WooCommerce\'s own order tables that is hardly noticeable. Where orders are still stored as posts, a shop with hundreds of thousands of orders can wait a moment longer for the list, and a second or more when it is sorted by orders. No change on the front end.', 'enginescript-site-optimizer' ),
		],
	];
}

/**
 * Get the help text of the setting that turns off comments.
 *
 * @since 2.8.0
 * @return array<string, array{what: string, effect: string, performance: string}> Help text keyed by option name.
 */
function es_optimizer_get_comments_option_help(): array {
	return [
		'disable_comments' => [
			'what'        => __( 'Turns off comments on the whole site. Nobody can add a comment, a pingback, or a trackback. The comment form, the comments that are already there, and the comment feeds no longer show. In the admin area, the Comments menu, its counter in the toolbar, and the comments on the dashboard are gone.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Nothing is deleted: when you turn this setting off, all comments are back. Product reviews and order notes of WooCommerce, private messages of Sensei LMS, and notes in the block editor keep working. Another plugin that uses comments for something else, such as support tickets, can stop working. If your site has a page cache, clear it after you save. To keep the old comments and only close new posts for comments, use Settings > Discussion instead.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Pages that had many comments get smaller and load faster. Other pages do not change.', 'enginescript-site-optimizer' ),
		],
	];
}

/**
 * Get the help text of the emails to the administrator.
 *
 * @since 2.8.0
 * @return array<string, array{what: string, effect: string, performance: string}> Help text keyed by option name.
 */
function es_optimizer_get_emails_option_help(): array {
	return [
		'disable_new_user_emails' => [
			'what'        => __( 'Stops the email that WordPress sends to the administration email address each time somebody registers, or an account is added on the Users screen.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'New users still get their own email. You no longer hear about new accounts; Users > All Users lists them. WooCommerce does not send this email when a customer registers, so nothing changes there. On a network, the emails about sign-ups have their own setting on the Network Settings screen.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Visitors see no difference. The site sends one fewer email for each new account.', 'enginescript-site-optimizer' ),
		],
		'disable_reset_emails'    => [
			'what'        => __( 'Stops the email that the administration email address gets each time somebody sets a new password with the lost-password form. WooCommerce sends it for customers too, so a shop can get many.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'The lost-password form works as before, and sends the person the link. You lose one sign that somebody else may have taken over an account: a new password that its owner did not ask for.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Visitors see no difference. The site sends one fewer email for each new password.', 'enginescript-site-optimizer' ),
		],
		'disable_update_emails'   => [
			'what'        => __( 'Stops the emails that say that an automatic update of WordPress, of plugins, or of themes went well.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Automatic updates go on as before, and WordPress still sends its emails about updates that failed. When one of several plugins fails, that email also names the plugins that went well. On a network the main site sends these emails, so only the setting of that site counts.', 'enginescript-site-optimizer' ),
			'performance' => __( 'No change for visitors. Automatic updates run in the background.', 'enginescript-site-optimizer' ),
		],
	];
}

/**
 * Get the help text of the account privacy settings.
 *
 * @since 2.8.0
 * @return array<string, array{what: string, effect: string, performance: string}> Help text keyed by option name.
 */
function es_optimizer_get_privacy_option_help(): array {
	return [
		'hide_usernames'        => [
			'what'        => __( 'Closes the places where WordPress tells visitors the usernames of this site: the list of users in the REST API, addresses such as ?author=1, the sitemap of authors, the author of an embedded post, and the code around comments. The login and lost-password forms, WooCommerce\'s too, no longer say whether an account exists.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Programs that collect usernames find none in these places. A name can still be read where your theme links an author, and a registration form still has to say that a name is taken. A display name that is the same as the username stays visible; change it in the profile. Apps and other sites that read author names through the REST API no longer get them. Nothing changes for people who write posts. With plain permalinks, ?author=1 is the author page itself and stays open.', 'enginescript-site-optimizer' ),
			'performance' => __( 'No measurable speed change.', 'enginescript-site-optimizer' ),
		],
		'disable_author_pages'  => [
			'what'        => __( 'Turns off the pages and feeds that list the posts of one author. They answer "not found", also for you, and the sitemap leaves them out.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Useful for a shop or a company site, where nobody needs these pages. On a blog, readers lose the page with all posts by an author, and an author\'s name that your theme links leads to a "not found" page.', 'enginescript-site-optimizer' ),
			'performance' => __( 'No measurable speed change.', 'enginescript-site-optimizer' ),
		],
		'disable_xmlrpc'        => [
			'what'        => __( 'Turns off XML-RPC, an old way for programs to log in, publish, and send pingbacks. Requests to xmlrpc.php are refused, and pages no longer name that address.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Closes an address that is often used to guess passwords and to send pingback spam. The Jetpack plugin, mobile apps, and some publishing programs can need XML-RPC and then stop working. Other sites can no longer send you pingbacks. The REST API is not affected.', 'enginescript-site-optimizer' ),
			'performance' => __( 'Visitors see no difference. WordPress still starts for each refused request; only a rule in the web server saves that work too.', 'enginescript-site-optimizer' ),
		],
		'disable_app_passwords' => [
			'what'        => __( 'Turns off application passwords, with which an app or another site can act as an account without its normal password. Nobody can create or use one. Stored ones are kept, and work again when you turn this setting off.', 'enginescript-site-optimizer' ),
			'effect'      => __( 'Apps and services that connect with an application password stop working, for example the WordPress mobile app. The page Who Controls This Site shows which ones exist and when they were last used. WooCommerce\'s REST API keys are separate and keep working.', 'enginescript-site-optimizer' ),
			'performance' => __( 'No speed change. It closes a way into the site.', 'enginescript-site-optimizer' ),
		],
	];
}

/**
 * Print the three-part help text of a setting.
 *
 * @since 2.4.0
 * @param string $option_name Option name.
 */
function es_optimizer_render_option_help( string $option_name ): void {
	$help = es_optimizer_get_option_help()[ $option_name ] ?? null;

	if ( null === $help ) {
		return;
	}

	$labels = [
		'what'        => __( 'What it does:', 'enginescript-site-optimizer' ),
		'effect'      => __( 'Effect on your site:', 'enginescript-site-optimizer' ),
		'performance' => __( 'Performance:', 'enginescript-site-optimizer' ),
	];

	foreach ( $labels as $part => $label ) {
		printf( '<p><strong>%1$s</strong> %2$s</p>', esc_html( $label ), esc_html( $help[ $part ] ) );
	}
}

/**
 * Build a checkbox settings field definition.
 *
 * A checkbox has no one-line description: its help text comes from
 * es_optimizer_get_option_help().
 *
 * @since 2.0.0
 * @since 2.4.0 The description parameter was removed.
 * @param string $section     Settings section ID.
 * @param string $option_name Option name.
 * @param string $title       Field title.
 * @return array{type: string, section: string, option: string, title: string, description: string}
 */
function es_optimizer_get_checkbox_field_definition( string $section, string $option_name, string $title ): array {
	return es_optimizer_get_field_definition( 'checkbox', $section, $option_name, $title, '' );
}

/**
 * Build a textarea settings field definition.
 *
 * @since 2.0.0
 * @param string $section     Settings section ID.
 * @param string $option_name Option name.
 * @param string $title       Field title.
 * @param string $description Field description.
 * @return array{type: string, section: string, option: string, title: string, description: string}
 */
function es_optimizer_get_textarea_field_definition( string $section, string $option_name, string $title, string $description ): array {
	return es_optimizer_get_field_definition( 'textarea', $section, $option_name, $title, $description );
}

/**
 * Build a settings field definition.
 *
 * @since 2.0.0
 * @param string $type        Field type.
 * @param string $section     Settings section ID.
 * @param string $option_name Option name.
 * @param string $title       Field title.
 * @param string $description Field description.
 * @return array{type: string, section: string, option: string, title: string, description: string}
 */
function es_optimizer_get_field_definition( string $type, string $section, string $option_name, string $title, string $description ): array {
	return [
		'type'        => $type,
		'section'     => $section,
		'option'      => $option_name,
		'title'       => $title,
		'description' => $description,
	];
}

/**
 * Store a settings field description for render callbacks.
 *
 * @since 2.0.0
 * @param string $option_name Option name.
 * @param string $description Field description.
 */
function es_optimizer_register_field_description( string $option_name, string $description ): void {
	global $es_optimizer_field_descriptions;

	if ( ! isset( $es_optimizer_field_descriptions ) || ! is_array( $es_optimizer_field_descriptions ) ) {
		$es_optimizer_field_descriptions = [];
	}

	$es_optimizer_field_descriptions[ $option_name ] = $description;
}

/**
 * Get a settings field description for render callbacks.
 *
 * @since 2.0.0
 * @param string $option_name Option name.
 * @return string Field description.
 */
function es_optimizer_get_field_description( string $option_name ): string {
	global $es_optimizer_field_descriptions;

	if ( ! isset( $es_optimizer_field_descriptions ) || ! is_array( $es_optimizer_field_descriptions ) ) {
		return '';
	}

	if ( ! isset( $es_optimizer_field_descriptions[ $option_name ] ) || ! is_scalar( $es_optimizer_field_descriptions[ $option_name ] ) ) {
		return '';
	}

	return (string) $es_optimizer_field_descriptions[ $option_name ];
}

/**
 * Build a field ID for a settings option.
 *
 * @since 2.0.0
 * @param string $option_name Option name.
 * @return string Field ID.
 */
function es_optimizer_get_field_id( string $option_name ): string {
	return "es_optimizer_field_{$option_name}";
}

/**
 * Get an option name from Settings API field arguments.
 *
 * Checkbox fields name their option directly; text areas carry it in the
 * field ID that WordPress uses for their label.
 *
 * @since 2.0.0
 * @since 2.4.0 Reads the `option` argument first.
 * @param array{option?: mixed, label_for?: string, class?: string} $args Field arguments.
 * @return string Option name.
 */
function es_optimizer_get_option_name_from_field_args( array $args ): string {
	if ( isset( $args['option'] ) && is_string( $args['option'] ) ) {
		return $args['option'];
	}

	$field_id = $args['label_for'] ?? '';
	$prefix   = 'es_optimizer_field_';

	if ( str_starts_with( $field_id, $prefix ) ) {
		return substr( $field_id, strlen( $prefix ) );
	}

	return '';
}

/**
 * Register a checkbox settings field.
 *
 * The field is registered without `label_for`, so WordPress prints its title
 * as plain text rather than as a label. A click on the title or the help text
 * then cannot toggle the setting; only the checkbox itself does.
 *
 * @since 2.0.0
 * @since 2.4.0 The description parameter was removed; the title is no longer a label.
 * @param string $page        Settings page slug.
 * @param string $section     Settings section ID.
 * @param string $option_name Option name.
 * @param string $title       Field title.
 */
function es_optimizer_register_checkbox_field( string $page, string $section, string $option_name, string $title ): void {
	add_settings_field(
		$option_name,
		esc_html( $title ),
		'es_optimizer_render_checkbox_field',
		$page,
		$section,
		[
			'option' => $option_name,
			'class'  => 'es-optimizer-field',
		]
	);
}

/**
 * Register a textarea settings field.
 *
 * @since 2.0.0
 * @param string $page        Settings page slug.
 * @param string $section     Settings section ID.
 * @param string $option_name Option name.
 * @param string $title       Field title.
 * @param string $description Field description.
 */
function es_optimizer_register_textarea_field( string $page, string $section, string $option_name, string $title, string $description ): void {
	es_optimizer_register_field_description( $option_name, $description );

	add_settings_field(
		$option_name,
		esc_html( $title ),
		'es_optimizer_render_textarea_field',
		$page,
		$section,
		[
			'label_for' => es_optimizer_get_field_id( $option_name ),
			'class'     => 'es-optimizer-field',
		]
	);
}

/**
 * Add settings page to the admin menu.
 *
 * @since 1.0.0
 */
function es_optimizer_add_settings_page(): void {
	$hook = add_options_page(
		esc_html__( 'Site Optimizer Settings', 'enginescript-site-optimizer' ),
		esc_html__( 'Site Optimizer', 'enginescript-site-optimizer' ),
		'manage_options',
		'es-optimizer-settings',
		'es_optimizer_settings_page'
	);

	// The pages of the tools post their forms back to this screen.
	if ( is_string( $hook ) && '' !== $hook ) {
		add_action( "load-{$hook}", 'es_optimizer_autoload_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_meta_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_content_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_images_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_missing_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_coupons_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_users_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_uploads_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_core_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_exposed_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_support_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_transfer_handle_request' );
		add_action( "load-{$hook}", 'es_optimizer_drop_shown_results' );
		add_action( "admin_print_styles-{$hook}", 'es_optimizer_add_page_styles' );
	}
}

/**
 * Have WordPress take the result of an action out of the address bar once the page shows it.
 *
 * Without this, reloading the page would show the result again.
 *
 * @since 2.8.0
 */
function es_optimizer_drop_shown_results(): void {
	add_filter( 'removable_query_args', 'es_optimizer_filter_removable_args' );
}

/**
 * Add the arguments that carry a result to the ones that WordPress takes out of the address.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only the names of the arguments: the reasons for skipping something differ from tool to tool.
 * @param mixed $args Names of arguments.
 * @return array<array-key, mixed> Names of arguments.
 */
function es_optimizer_filter_removable_args( mixed $args ): array {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads names only, and changes nothing.
	$skipped = array_filter( array_keys( $_GET ), static fn ( int|string $name ): bool => str_starts_with( (string) $name, 'es_skipped_' ) );

	return array_merge( is_array( $args ) ? $args : [], [ 'es_action', 'es_changed', 'es_check', 'es_checked', 'es_notice', 'es_undone', 'es_values' ], $skipped );
}

/**
 * Get the widths of the lists' columns on a wide screen, in percent.
 *
 * WordPress makes the columns of such a list equally wide. A list's first column has no width here and
 * takes what the others leave.
 *
 * @since 2.7.1
 * @return array<string, int> Widths, keyed by column ID.
 */
function es_optimizer_get_column_widths(): array {
	return [
		// Autoloaded Options; "size" and "usage" are in other lists too.
		'size'       => 8,
		'usage'      => 10,
		'autoload'   => 12,
		'source'     => 28,
		'previous'   => 12,
		'state'      => 26,
		'time'       => 13,
		// The confirmations of both deletions.
		'newest'     => 30,
		'mention'    => 24,
		// Post Meta.
		'posts'      => 9,
		'empty'      => 8,
		'owner'      => 18,
		'recorded'   => 14,
		'status'     => 12,
		// Shortcodes & Blocks; "status" is in Post Meta too.
		'provider'   => 25,
		'tested'     => 25,
		'places'     => 14,
		'type'       => 18,
		// Large Images; "reason" is in Uploads Scan too.
		'dimensions' => 12,
		'filesize'   => 10,
		'saving'     => 17,
		'attached'   => 15,
		// Used Coupons.
		'discount'   => 14,
		'why'        => 10,
		'used_by'    => 15,
		'last_used'  => 11,
		'created'    => 10,
		'expires'    => 10,
		// Users.
		'email'      => 22,
		'registered' => 13,
		'score'      => 8,
		'signals'    => 25,
		// Menu shortcuts.
		'menu'       => 20,
		'shown'      => 45,
		// Uploads Scan, WordPress Files, and Exposed Files.
		'reason'     => 20,
		'uploaded'   => 13,
		'modified'   => 11,
		'changed'    => 11,
		// Software Support.
		'version'    => 15,
		'support'    => 25,
		'dates'      => 35,
		// The list of plugins on the same page.
		'standing'   => 20,
		'details'    => 35,
		'more'       => 20,
		// Who Controls This Site; "registered" is in the list of users too.
		'powers'     => 20,
		'role'       => 15,
		'passwords'  => 28,
		// History; "time" is in Autoloaded Options too.
		'items'      => 35,
		'who'        => 17,
		// Export & Import.
		'value_now'  => 32,
		'value_new'  => 32,
	];
}

/**
 * Fit the lists, fields, and texts of the settings page to the screen.
 *
 * The plugin has no style sheet of its own: these few rules go with WordPress's, on this page alone.
 *
 * @since 2.7.1
 */
function es_optimizer_add_page_styles(): void {
	$page   = '.settings_page_es-optimizer-settings .wrap ';
	$widths = '';

	foreach ( es_optimizer_get_column_widths() as $id => $width ) {
		$widths .= " {$page}th.column-{$id} { box-sizing: border-box; width: {$width}%; }";
	}

	wp_add_inline_style(
		'common',
		implode(
			"\n",
			[
				// Lines of text that the eye can follow back.
				"{$page}:is(.es-optimizer-help, .es-optimizer-recording p, .es-optimizer-scan p, .es-optimizer-users-scan p, .es-optimizer-support-notes p, .es-optimizer-access-notes p, .es-optimizer-overview, .es-optimizer-result .description) { max-width: 80ch; }",
				"{$page}:is(.es-optimizer-help, .es-optimizer-result) { margin-block: 1em; }",
				"{$page}:is(.es-optimizer-help, .es-optimizer-result) summary { cursor: pointer; }",
				// Names, codes, and the contents of files can have long parts without a space.
				"{$page}:is(.column-file, .column-used, .column-place, .column-image, .column-attached, .column-done, .column-items, .column-who, .column-account, .column-passwords, .column-missing, .es-optimizer-selected, .es-optimizer-support-checks, .es-optimizer-plugins) { overflow-wrap: anywhere; }",
				"{$page}.column-image img { float: inline-start; width: 60px; height: auto; margin-inline-end: 10px; }",
				// On a narrow screen WordPress makes each row a flex box, whose first cell would stay as wide as its longest word.
				"{$page}td.column-primary { min-width: 0; }",
				// There it gives the other cells a line of their own from the third on, as if every list had checkboxes.
				"@media (max-width: 782px) { {$page}td.column-primary:first-child ~ td { flex: 0 1 100%; } }",
				"{$page}.column-passwords ul { margin: 0; }",
				// Each domain of a list has a line of its own.
				"{$page}td:is(.column-value_now, .column-value_new) { white-space: pre-line; overflow-wrap: anywhere; }",
				// Its name is too long for the narrow screen, where WordPress would cut it off.
				"@media (max-width: 782px) { {$page}td.column-passwords { min-height: 48px; } {$page}.wp-list-table tr:not(.inline-edit-row):not(.no-items) td.column-passwords::before { white-space: normal; } }",
				// In a table, breaking anywhere would leave columns of single letters. A wide one scrolls in its own box.
				"{$page}.es-optimizer-result .description { overflow-x: auto; overflow-wrap: break-word; }",
				"{$page}.es-optimizer-preview { max-height: 60vh; overflow: auto; padding: 12px; border: 1px solid #c3c4c7; background: #fff; white-space: pre-wrap; overflow-wrap: anywhere; }",
				// In a filter, each label stands nearer to its own field than to the one before it.
				"{$page}:is(.es-optimizer-coupons-filter, .es-optimizer-users-filter) :is(select, [type=\"search\"], [type=\"text\"], [type=\"number\"], [type=\"checkbox\"] + label) { margin-inline-end: 16px; }",
				"{$page}.es-optimizer-pair { display: inline-block; max-width: 100%; }",
				// WordPress lines up a button with the text beside it only in a paragraph.
				"{$page}form:has(+ .description) .button { vertical-align: baseline; }",
				"@media (min-width: 783px) {{$widths} {$page}.search-box { margin-inline-start: 16px; } }",
				// WordPress centers a column of this name, but not its heading.
				"{$page}td.column-posts { text-align: start; }",
				// WordPress keeps a button's text and a list link on one line, and a select or textarea as wide as its
				// content. The select of a filter leaves room for its margin.
				"@media (max-width: 782px) { {$page}.button { height: auto; padding-block: 8px; line-height: 1.5; white-space: normal; } {$page}.subsubsub li { white-space: normal; } {$page}.es-optimizer-pair { margin-block: 4px; } {$page}:is(select, textarea) { max-width: 100%; } {$page}:is(.es-optimizer-coupons-filter, .es-optimizer-users-filter) select { max-width: calc(100% - 16px); } }",
			]
		)
	);
}

/**
 * Print the opening of a tab: its heading, what it is for, and the help text, closed until it is wanted.
 *
 * @since 2.7.1
 * @param string                                                                    $title Heading.
 * @param array{summary: string, what: string, effect: string, performance: string} $help  Help text.
 */
function es_optimizer_render_tab_help( string $title, array $help ): void {
	printf( '<h2>%1$s</h2><p>%2$s</p>', esc_html( $title ), esc_html( $help['summary'] ) );
	es_optimizer_render_help_details( $help );
}

/**
 * Print the three-part help text of a tool, closed until it is wanted.
 *
 * @since 2.8.0
 * @param array{summary: string, what: string, effect: string, performance: string} $help Help text.
 */
function es_optimizer_render_help_details( array $help ): void {
	$labels = [
		'what'        => __( 'What it does:', 'enginescript-site-optimizer' ),
		'effect'      => __( 'Effect on your site:', 'enginescript-site-optimizer' ),
		'performance' => __( 'Performance:', 'enginescript-site-optimizer' ),
	];

	echo '<details class="es-optimizer-help"><summary>' . esc_html__( 'What it does, its effect on your site, and its performance', 'enginescript-site-optimizer' ) . '</summary><div class="description">';

	foreach ( $labels as $part => $label ) {
		printf( '<p><strong>%1$s</strong> %2$s</p>', esc_html( $label ), esc_html( $help[ $part ] ) );
	}

	echo '</div></details>';
}

/**
 * Print the heading of a tab's list, which also names the list's table.
 *
 * @since 2.7.1
 * @param string $title Heading.
 */
function es_optimizer_render_list_title( string $title ): void {
	printf( '<h2 id="es-optimizer-list-title">%s</h2>', esc_html( $title ) );
}

/**
 * Print the button above a list that repeats the one below it, as WordPress's own lists do.
 *
 * @since 2.7.1
 * @since 2.8.0 The $type parameter.
 * @param string $label Text of the button.
 * @param string $type  'primary', or 'secondary' for a button that only leads to a confirmation.
 */
function es_optimizer_render_top_button( string $label, string $type = 'primary' ): void {
	echo '<p>';
	submit_button( $label, $type, 'submit', false, [ 'id' => 'es-optimizer-submit-top' ] );
	echo '</p>';
}

/**
 * Print the column headings of a list, after the one of its checkbox column.
 *
 * On a narrow screen WordPress shows only the first column, the primary one; the button from
 * es_optimizer_render_row_toggle() opens the others below it.
 *
 * @since 2.7.1
 * @param array<string, string> $columns Column headings, keyed by column ID.
 */
function es_optimizer_render_list_headings( array $columns ): void {
	$primary = array_key_first( $columns );

	foreach ( $columns as $id => $heading ) {
		printf( '<th scope="col" class="manage-column column-%1$s%2$s">%3$s</th>', esc_attr( $id ), $id === $primary ? ' column-primary' : '', esc_html( $heading ) );
	}
}

/**
 * Print cells of a list row, each with the name of its column, which WordPress shows beside it on a narrow screen.
 *
 * @since 2.7.1
 * @param array<string, string> $columns Column headings, keyed by column ID.
 * @param array<string, string> $texts   Text of each cell, keyed by column ID.
 */
function es_optimizer_render_list_cells( array $columns, array $texts ): void {
	foreach ( $texts as $id => $text ) {
		printf( '<td class="column-%1$s" data-colname="%2$s">%3$s</td>', esc_attr( $id ), esc_attr( $columns[ $id ] ?? '' ), esc_html( $text ) );
	}
}

/**
 * Print the button at the end of a row's first cell that opens its other cells on a narrow screen.
 *
 * WordPress's own admin script handles it, and its style sheet hides it on a wide screen.
 *
 * @since 2.7.1
 */
function es_optimizer_render_row_toggle(): void {
	echo '<button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'enginescript-site-optimizer' ) . '</span></button>';
}

/**
 * Print the row that stands in an empty list.
 *
 * @since 2.7.1
 * @param array<string, string> $columns Column headings, keyed by column ID, without the checkbox column.
 * @param string                $text    What to say.
 */
function es_optimizer_render_empty_row( array $columns, string $text ): void {
	printf( '<tr class="no-items"><td class="colspanchange" colspan="%1$d">%2$s</td></tr>', count( $columns ) + 1, esc_html( $text ) );
}

/**
 * Get the pages of the settings screen that apply to this site: the Overview, the forms with settings, and the tools.
 *
 * The address names the page, not its tab, so a tool that moves to another tab keeps its address.
 *
 * @since 2.8.0
 * @return array<string, array{tab: string, label: string, url: string, render: Closure(): void}> Tab, label, address, and the function that prints the page, by page key.
 */
function es_optimizer_get_settings_pages(): array {
	$address = admin_url( 'options-general.php?page=es-optimizer-settings' );
	$pages   = [
		'overview' => [
			'tab'    => 'overview',
			'label'  => __( 'Overview', 'enginescript-site-optimizer' ),
			'url'    => $address,
			'render' => es_optimizer_overview_render_tab( ... ),
		],
		'history'  => [
			'tab'    => 'overview',
			'label'  => __( 'History', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_history_page_url(),
			'render' => es_optimizer_history_render_tab( ... ),
		],
		'frontend' => [
			'tab'    => 'frontend',
			'label'  => __( 'Front End', 'enginescript-site-optimizer' ),
			'url'    => $address . '&tab=frontend',
			'render' => es_optimizer_render_frontend_page( ... ),
		],
		'services' => [
			'tab'    => 'services',
			'label'  => __( 'Admin & Services', 'enginescript-site-optimizer' ),
			'url'    => $address . '&tab=services',
			'render' => es_optimizer_render_services_page( ... ),
		],
		'autoload' => [
			'tab'    => 'database',
			'label'  => __( 'Autoloaded Options', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_autoload_page_url(),
			'render' => es_optimizer_autoload_render_tab( ... ),
		],
		'postmeta' => [
			'tab'    => 'database',
			'label'  => __( 'Post Meta', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_meta_page_url(),
			'render' => es_optimizer_meta_render_tab( ... ),
		],
		'content'  => [
			'tab'    => 'database',
			'label'  => __( 'Shortcodes & Blocks', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_content_page_url(),
			'render' => es_optimizer_content_render_tab( ... ),
		],
		'images'   => [
			'tab'    => 'media',
			'label'  => __( 'Large Images', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_images_page_url(),
			'render' => es_optimizer_images_render_tab( ... ),
		],
		'missing'  => [
			'tab'    => 'media',
			'label'  => __( 'Missing Files', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_missing_page_url(),
			'render' => es_optimizer_missing_render_tab( ... ),
		],
	];

	if ( es_optimizer_coupons_available() ) {
		$pages['coupons'] = [
			'tab'    => 'woocommerce',
			'label'  => __( 'Used Coupons', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_coupons_page_url(),
			'render' => es_optimizer_coupons_render_tab( ... ),
		];
	}

	// The page shows names and email addresses, as the Users screen does.
	if ( es_optimizer_users_available() && current_user_can( 'list_users' ) ) {
		$pages['users'] = [
			'tab'    => 'users',
			'label'  => __( 'Users', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_users_page_url(),
			'render' => es_optimizer_users_render_tab( ... ),
		];
	}

	$pages += es_optimizer_get_security_pages();

	$pages['transfer'] = [
		'tab'    => 'transfer',
		'label'  => __( 'Export & Import', 'enginescript-site-optimizer' ),
		'url'    => es_optimizer_transfer_page_url(),
		'render' => es_optimizer_transfer_render_tab( ... ),
	];

	return $pages;
}

/**
 * Get the pages of the Security tab that apply to this site.
 *
 * @since 2.8.0
 * @return array<string, array{tab: string, label: string, url: string, render: Closure(): void}> Tab, label, address, and the function that prints the page, by page key.
 */
function es_optimizer_get_security_pages(): array {
	$pages = [];

	if ( es_optimizer_uploads_available() ) {
		$pages['uploads']   = [
			'tab'    => 'security',
			'label'  => __( 'Uploads Scan', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_uploads_page_url(),
			'render' => es_optimizer_uploads_render_tab( ... ),
		];
		$pages['corefiles'] = [
			'tab'    => 'security',
			'label'  => __( 'WordPress Files', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_core_page_url(),
			'render' => es_optimizer_core_render_tab( ... ),
		];
		$pages['exposed']   = [
			'tab'    => 'security',
			'label'  => __( 'Exposed Files', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_exposed_page_url(),
			'render' => es_optimizer_exposed_render_tab( ... ),
		];
	}

	if ( es_optimizer_access_available() ) {
		$pages['access'] = [
			'tab'    => 'security',
			'label'  => __( 'Who Controls This Site', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_access_page_url(),
			'render' => es_optimizer_access_render_tab( ... ),
		];
	}

	$pages['privacy'] = [
		'tab'    => 'security',
		'label'  => __( 'Account Privacy', 'enginescript-site-optimizer' ),
		'url'    => admin_url( 'options-general.php?page=es-optimizer-settings&tab=privacy' ),
		'render' => es_optimizer_render_privacy_page( ... ),
	];

	if ( es_optimizer_support_available() ) {
		$pages['support'] = [
			'tab'    => 'security',
			'label'  => __( 'Software Support', 'enginescript-site-optimizer' ),
			'url'    => es_optimizer_support_page_url(),
			'render' => es_optimizer_support_render_tab( ... ),
		];
	}

	return $pages;
}

/**
 * Get the page of the settings screen that is shown.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Reads only which page to show, reduced to one of the known values.
 * @param array<string, array<string, mixed>> $pages Pages that apply to this site, by page key.
 * @return string Page key; 'overview' for any other value.
 */
function es_optimizer_get_current_page_key( array $pages ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only choice of page.
	$page = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

	return isset( $pages[ $page ] ) ? $page : 'overview';
}

/**
 * Print the tabs of the settings screen, and below them the pages of the current tab when it has more than one.
 *
 * A tab leads to its first page. A tab without a page on this site is not shown.
 *
 * @since 2.5.0
 * @since 2.8.0 Takes the pages, and prints the second row of links.
 * @param array<string, array{tab: string, label: string, url: string, render: Closure(): void}> $pages   Pages that apply to this site, by page key.
 * @param string                                                                                 $current Key of the page shown.
 */
function es_optimizer_render_settings_tabs( array $pages, string $current ): void {
	$tabs   = [
		'overview'    => __( 'Overview', 'enginescript-site-optimizer' ),
		'frontend'    => __( 'Front End', 'enginescript-site-optimizer' ),
		'services'    => __( 'Admin & Services', 'enginescript-site-optimizer' ),
		'database'    => __( 'Database', 'enginescript-site-optimizer' ),
		'media'       => __( 'Media', 'enginescript-site-optimizer' ),
		'woocommerce' => 'WooCommerce',
		'users'       => __( 'Users', 'enginescript-site-optimizer' ),
		'security'    => __( 'Security', 'enginescript-site-optimizer' ),
		'transfer'    => __( 'Export & Import', 'enginescript-site-optimizer' ),
	];
	$beside = [];

	printf( '<nav class="nav-tab-wrapper" aria-label="%s">', esc_attr__( 'Site Optimizer sections', 'enginescript-site-optimizer' ) );

	foreach ( $tabs as $tab => $label ) {
		$on_tab = array_filter( $pages, static fn ( array $page ): bool => $page['tab'] === $tab );
		$first  = array_key_first( $on_tab );

		if ( null === $first ) {
			continue;
		}

		$active = isset( $on_tab[ $current ] );
		$beside = $active ? $on_tab : $beside;
		printf(
			'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
			esc_url( $on_tab[ $first ]['url'] ),
			$active ? ' nav-tab-active' : '',
			// On another page of the tab, the tab is the current one of the row, but its link leads elsewhere.
			$active ? ' aria-current="' . ( $first === $current ? 'page' : 'true' ) . '"' : '',
			esc_html( $label )
		);
	}

	echo '</nav>';

	if ( count( $beside ) > 1 ) {
		es_optimizer_render_link_row( __( 'Tools on this tab', 'enginescript-site-optimizer' ), array_map( static fn ( array $page ): array => [ $page['url'], $page['label'] ], $beside ), $current );
	}
}

/**
 * Print a row of links, such as the ones between the lists of a tool.
 *
 * @since 2.8.0
 * @param string                                     $name    Name of the row for screen readers.
 * @param array<string, array{0: string, 1: string}> $links   Address and text by key.
 * @param string                                     $current Key of the current link.
 */
function es_optimizer_render_link_row( string $name, array $links, string $current ): void {
	$last = array_key_last( $links );

	printf( '<nav aria-label="%s"><ul class="subsubsub">', esc_attr( $name ) );

	// As in core's list views, the separator sits inside each item, so the list holds list items only, and the line
	// break between two items is the space after it.
	foreach ( $links as $key => [ $url, $text ] ) {
		printf(
			'<li><a href="%1$s"%2$s>%3$s</a>%4$s</li>' . "\n",
			esc_url( $url ),
			$key === $current ? ' class="current" aria-current="page"' : '',
			esc_html( $text ),
			$key === $last ? '' : ' |'
		);
	}

	echo '</ul></nav><div class="clear"></div>';
}

/**
 * Print the previous and next page links of a list.
 *
 * @since 2.8.0
 * @param string $url   Address of the list, without a page number.
 * @param int    $paged Current page.
 * @param int    $pages Number of pages.
 */
function es_optimizer_render_page_links( string $url, int $paged, int $pages ): void {
	if ( $pages < 2 ) {
		return;
	}

	/* translators: 1: Current page number, 2: Number of pages. */
	echo '<p>' . esc_html( sprintf( __( 'Page %1$s of %2$s.', 'enginescript-site-optimizer' ), number_format_i18n( $paged ), number_format_i18n( $pages ) ) );

	if ( $paged > 1 ) {
		printf( ' <a href="%s">%s</a>', esc_url( add_query_arg( [ 'paged' => $paged - 1 ], $url ) ), esc_html__( 'Previous page', 'enginescript-site-optimizer' ) );
	}

	if ( $paged < $pages ) {
		printf( ' <a href="%s">%s</a>', esc_url( add_query_arg( [ 'paged' => $paged + 1 ], $url ) ), esc_html__( 'Next page', 'enginescript-site-optimizer' ) );
	}

	echo '</p>';
}

/**
 * Render the settings page.
 *
 * @since 1.0.0
 */
function es_optimizer_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'enginescript-site-optimizer' ) );
	}

	$pages   = es_optimizer_get_settings_pages();
	$current = es_optimizer_get_current_page_key( $pages );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Site Optimizer Settings', 'enginescript-site-optimizer' ); ?></h1>
		<?php
		es_optimizer_render_settings_tabs( $pages, $current );
		$pages[ $current ]['render']();
		?>

		<hr>
		<p>
			<?php esc_html_e( 'This plugin is part of the EngineScript project.', 'enginescript-site-optimizer' ); ?>
			<a href="https://github.com/EngineScript/EngineScript" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Visit the EngineScript GitHub page', 'enginescript-site-optimizer' ); ?>
				<span class="screen-reader-text">
					<?php
					/* translators: Hidden accessibility text. */
					esc_html_e( '(opens in a new tab)', 'enginescript-site-optimizer' );
					?>
				</span>
			</a>
		</p>
	</div>
	<?php
}

/**
 * Print the settings of what WordPress adds to the pages that visitors see.
 *
 * @since 2.8.0
 */
function es_optimizer_render_frontend_page(): void {
	es_optimizer_render_settings_form( 'frontend', __( 'Choose what WordPress leaves out of the pages that visitors see, and list the domains for resource hints.', 'enginescript-site-optimizer' ) );
}

/**
 * Print the settings of the admin area, and of the services that WordPress runs and the emails that it sends.
 *
 * @since 2.8.0
 */
function es_optimizer_render_services_page(): void {
	es_optimizer_render_settings_form( 'services', __( 'Choose which background requests, prompts, services, and emails of WordPress to limit or turn off, and which columns and links to add to the admin area.', 'enginescript-site-optimizer' ) );
}

/**
 * Print the account privacy settings.
 *
 * @since 2.8.0
 */
function es_optimizer_render_privacy_page(): void {
	echo '<h2>' . esc_html__( 'Account Privacy', 'enginescript-site-optimizer' ) . '</h2>';
	es_optimizer_render_settings_form( 'privacy', __( 'Choose what visitors can learn about the accounts of this site, and which ways to log in from outside stay open.', 'enginescript-site-optimizer' ) );
}

/**
 * Print the settings form of a tab.
 *
 * The form names its tab, so that saving it does not switch off the settings of another tab: a browser
 * leaves out a checkbox that is not ticked, just like one that is not on the page.
 *
 * @since 2.5.0
 * @since 2.8.0 Each tab has its own form.
 * @param string $tab     Tab key.
 * @param string $summary What the settings are for.
 */
function es_optimizer_render_settings_form( string $tab, string $summary ): void {
	?>
	<p><?php echo esc_html( $summary ); ?></p>
	<form method="post" action="options.php">
		<input type="hidden" name="es_optimizer_options[tab]" value="<?php echo esc_attr( $tab ); ?>" />
		<?php
		settings_fields( 'es_optimizer_settings' );
		do_settings_sections( 'es-optimizer-settings-' . $tab );
		submit_button( __( 'Save Changes', 'enginescript-site-optimizer' ) );
		?>
	</form>
	<?php
}

/**
 * Render a checkbox option field.
 *
 * Only the checkbox toggles the setting. Its label is for screen readers only
 * and takes no space on screen; the help text below is plain text, tied to the
 * checkbox as its description.
 *
 * @since 1.0.0
 * @since 2.4.0 Prints the three-part help text, and no visible label.
 * @param array{option?: mixed, label_for?: string, class?: string} $args Field arguments.
 */
function es_optimizer_render_checkbox_field( array $args ): void {
	$options     = es_optimizer_get_options();
	$option_name = es_optimizer_get_option_name_from_field_args( $args );

	if ( ! in_array( $option_name, es_optimizer_get_boolean_option_keys(), true ) ) {
		return;
	}

	$field_id       = es_optimizer_get_field_id( $option_name );
	$description_id = $field_id . '_description';
	?>
	<label for="<?php echo esc_attr( $field_id ); ?>" class="screen-reader-text"><?php echo esc_html( es_optimizer_get_field_title( $option_name ) ); ?></label>
	<input id="<?php echo esc_attr( $field_id ); ?>" type="checkbox" name="<?php echo esc_attr( "es_optimizer_options[{$option_name}]" ); ?>" value="1" aria-describedby="<?php echo esc_attr( $description_id ); ?>" <?php checked( 1, (int) ( $options[ $option_name ] ?? 0 ) ); ?> />
	<div id="<?php echo esc_attr( $description_id ); ?>" class="description">
		<?php es_optimizer_render_option_help( $option_name ); ?>
	</div>
	<?php
}

/**
 * Render a textarea option field.
 *
 * @since 1.0.0
 * @param array{label_for?: string, class?: string} $args Field arguments.
 */
function es_optimizer_render_textarea_field( array $args ): void {
	$options     = es_optimizer_get_options();
	$option_name = es_optimizer_get_option_name_from_field_args( $args );

	if ( ! array_key_exists( $option_name, es_optimizer_get_default_options() ) ) {
		return;
	}

	$field_id       = es_optimizer_get_field_id( $option_name );
	$description_id = $field_id . '_description';
	$description    = es_optimizer_get_field_description( $option_name );
	$textarea_value = (string) ( $options[ $option_name ] ?? '' );
	$budget_error   = es_optimizer_get_domain_list_budget_error( $textarea_value );
	$suggestions    = es_optimizer_get_domain_suggestions( $option_name );

	if ( '' !== $budget_error ) {
		$description .= ' ' . $budget_error . ' ' . __( 'This saved list exceeds a size limit. It remains displayed here but adds no resource hints until you shorten and save it.', 'enginescript-site-optimizer' );
	} elseif ( 'preconnect_domains' === $option_name && es_optimizer_has_unsupported_preconnect_domains( $textarea_value ) ) {
		$description .= ' ' . __( 'Some saved preconnect entries use unsupported ports. They remain displayed here but are skipped in page hints. Saving removes invalid entries; if none are valid, the list is cleared.', 'enginescript-site-optimizer' );
	}
	?>
	<textarea id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( "es_optimizer_options[{$option_name}]" ); ?>" aria-describedby="<?php echo esc_attr( $description_id ); ?>" rows="5" cols="50" class="large-text code"><?php echo esc_textarea( $textarea_value ); ?></textarea>
	<div id="<?php echo esc_attr( $description_id ); ?>" class="description">
		<?php es_optimizer_render_option_help( $option_name ); ?>
		<p><strong><?php esc_html_e( 'Format:', 'enginescript-site-optimizer' ); ?></strong> <?php echo esc_html( $description ); ?></p>
		<?php if ( [] !== $suggestions ) : ?>
			<p><?php esc_html_e( 'Optional suggestions: copy only the domains your site uses into the field above, one per line. This list starts empty; suggestions are not enabled automatically. Enable the setting and save your list to add hints.', 'enginescript-site-optimizer' ); ?></p>
			<pre><?php echo esc_html( implode( "\n", $suggestions ) ); ?></pre>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Add settings link to plugins page.
 *
 * @since 1.0.0
 * @param mixed $links Plugin action links; another filter callback may pass a non-array.
 * @return mixed Links with the settings link first, or the incoming value when it is not an array.
 */
function es_optimizer_add_settings_link( mixed $links ): mixed {
	if ( ! is_array( $links ) ) {
		return $links;
	}

	$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=es-optimizer-settings' ) ) . '">' . esc_html__( 'Settings', 'enginescript-site-optimizer' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
