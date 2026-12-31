<?php
/**
 * Menu shortcuts: links in the admin menu to screens that WordPress and WooCommerce have, but give no menu item.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the shortcuts that can be added to the admin menu.
 *
 * The capability is the one that the screen itself asks for.
 *
 * @since 2.8.0
 * @return array<string, array{parent: string, menu: string, title: string, address: string, capability: string, when: string}> By option name: the menu's file and name, the link's text and address, the capability, and the condition under which the link is shown.
 */
function es_optimizer_get_menu_shortcuts(): array {
	$appearance = __( 'Appearance', 'enginescript-site-optimizer' );
	$plugins    = __( 'Plugins', 'enginescript-site-optimizer' );

	return [
		'menu_patterns'         => es_optimizer_get_menu_shortcut( 'themes.php', $appearance, __( 'All Patterns', 'enginescript-site-optimizer' ), 'edit.php?post_type=wp_block', 'edit_posts', 'always' ),
		'menu_navigation'       => es_optimizer_get_menu_shortcut( 'themes.php', $appearance, __( 'Navigation Menus', 'enginescript-site-optimizer' ), 'edit.php?post_type=wp_navigation', 'edit_theme_options', 'block_theme' ),
		'menu_templates'        => es_optimizer_get_menu_shortcut( 'themes.php', $appearance, __( 'Templates', 'enginescript-site-optimizer' ), 'site-editor.php?p=/template', 'edit_theme_options', 'block_theme' ),
		'menu_template_parts'   => es_optimizer_get_menu_shortcut( 'themes.php', $appearance, __( 'Template Parts', 'enginescript-site-optimizer' ), 'site-editor.php?p=/pattern&postType=wp_template_part', 'edit_theme_options', 'block_theme' ),
		'menu_styles'           => es_optimizer_get_menu_shortcut( 'themes.php', $appearance, __( 'Styles', 'enginescript-site-optimizer' ), 'site-editor.php?p=/styles', 'edit_theme_options', 'block_theme' ),
		'menu_customize'        => es_optimizer_get_menu_shortcut( 'themes.php', $appearance, __( 'Customize', 'enginescript-site-optimizer' ), 'customize.php', 'customize', 'hidden' ),
		'menu_upload_plugin'    => es_optimizer_get_menu_shortcut( 'plugins.php', $plugins, __( 'Upload Plugin', 'enginescript-site-optimizer' ), 'plugin-install.php?tab=upload', 'upload_plugins', 'single_site' ),
		'menu_plugin_updates'   => es_optimizer_get_menu_shortcut( 'plugins.php', $plugins, __( 'Plugin Updates', 'enginescript-site-optimizer' ), 'plugins.php?plugin_status=upgrade', 'update_plugins', 'updates' ),
		'menu_site_health_info' => es_optimizer_get_menu_shortcut( 'tools.php', __( 'Tools', 'enginescript-site-optimizer' ), __( 'Site Health Info', 'enginescript-site-optimizer' ), 'site-health.php?tab=debug', 'view_site_health_checks', 'always' ),
		'menu_wc_logs'          => es_optimizer_get_menu_shortcut( 'woocommerce', 'WooCommerce', __( 'WooCommerce Logs', 'enginescript-site-optimizer' ), 'admin.php?page=wc-status&tab=logs', 'manage_woocommerce', 'woocommerce' ),
	];
}

/**
 * Build the definition of a shortcut.
 *
 * @since 2.8.0
 * @param string $parent_slug File or slug of the menu that the link goes under.
 * @param string $menu        Name of that menu.
 * @param string $title       Text of the link.
 * @param string $address     Address, relative to the admin area.
 * @param string $capability  Capability that the screen asks for.
 * @param string $when        Condition under which the link is shown.
 * @return array{parent: string, menu: string, title: string, address: string, capability: string, when: string} Definition.
 */
function es_optimizer_get_menu_shortcut( string $parent_slug, string $menu, string $title, string $address, string $capability, string $when ): array {
	return [
		'parent'     => $parent_slug,
		'menu'       => $menu,
		'title'      => $title,
		'address'    => $address,
		'capability' => $capability,
		'when'       => $when,
	];
}

/**
 * Check whether the condition of a shortcut is met, so that its link leads to a screen that works.
 *
 * On a network, plugins are uploaded and updated in the network admin. The Site Editor's screens and the
 * navigation menus belong to block themes. WordPress hides Customize with a block theme, unless other
 * code adds settings to it.
 *
 * @since 2.8.0
 * @param string $when Condition.
 * @return bool Whether the link can be shown.
 */
function es_optimizer_is_menu_condition_met( string $when ): bool {
	return match ( $when ) {
		'always' => true,
		'block_theme' => wp_is_block_theme(),
		'hidden' => wp_is_block_theme() && ! has_action( 'customize_register' ),
		'single_site' => ! is_multisite(),
		'updates' => ! is_multisite() && wp_get_update_data()['counts']['plugins'] > 0,
		'woocommerce' => class_exists( 'WooCommerce', false ),
		default => false,
	};
}

/**
 * Say when a shortcut is shown, and whether that is the case now.
 *
 * @since 2.8.0
 * @param string $when Condition.
 * @return string Text for the settings page.
 */
function es_optimizer_get_menu_condition_label( string $when ): string {
	if ( is_multisite() && in_array( $when, [ 'single_site', 'updates' ], true ) ) {
		return __( 'Not on a network, where the network admin manages plugins', 'enginescript-site-optimizer' );
	}

	$label = match ( $when ) {
		'block_theme' => __( 'With a block theme', 'enginescript-site-optimizer' ),
		'hidden' => __( 'While WordPress hides it, as it does with most block themes', 'enginescript-site-optimizer' ),
		'updates' => __( 'While plugin updates are waiting', 'enginescript-site-optimizer' ),
		'woocommerce' => __( 'While WooCommerce is active', 'enginescript-site-optimizer' ),
		default => __( 'Always', 'enginescript-site-optimizer' ),
	};

	/* translators: %s: When a menu link is shown, such as "With a block theme". */
	return es_optimizer_is_menu_condition_met( $when ) ? $label : sprintf( __( '%s (not the case now)', 'enginescript-site-optimizer' ), $label );
}

/**
 * Add the chosen shortcuts to the admin menu.
 *
 * A link is added only to a menu that the person already has: WordPress would otherwise give, say, an
 * Editor an Appearance menu with this one link.
 *
 * @since 2.8.0
 */
function es_optimizer_add_menu_shortcuts(): void {
	foreach ( es_optimizer_get_chosen_menu_shortcuts() as $shortcut ) {
		// WordPress prints the title and the address as they are given.
		$title   = esc_html( $shortcut['title'] );
		$address = esc_url( $shortcut['address'] );

		// phpcs:disable WordPress.WP.Capabilities.Undetermined -- The capabilities stand in es_optimizer_get_menu_shortcuts().
		if (
			(bool) $address
			&& es_optimizer_can_open_menu( $shortcut['parent'] )
			&& current_user_can( $shortcut['capability'] )
			&& '' === es_optimizer_find_menu_link( $shortcut['parent'], $shortcut['address'] )
			&& es_optimizer_is_menu_condition_met( $shortcut['when'] )
		) {
			add_submenu_page( $shortcut['parent'], $title, $title, $shortcut['capability'], $address );
		}
		// phpcs:enable WordPress.WP.Capabilities.Undetermined
	}
}

/**
 * Get the shortcuts that are switched on in the settings.
 *
 * @since 2.8.0
 * @return array<string, array{parent: string, menu: string, title: string, address: string, capability: string, when: string}> Shortcuts by option name.
 */
function es_optimizer_get_chosen_menu_shortcuts(): array {
	$chosen = array_filter( array_intersect_key( es_optimizer_get_options(), array_flip( es_optimizer_get_menu_option_keys() ) ) );

	return [] === $chosen ? [] : array_intersect_key( es_optimizer_get_menu_shortcuts(), $chosen );
}

/**
 * Check whether the current user has a menu.
 *
 * @since 2.8.0
 * @param string $parent_slug File or slug of the menu.
 * @return bool Whether the menu exists and the user may open it.
 */
function es_optimizer_can_open_menu( string $parent_slug ): bool {
	global $menu;

	foreach ( es_optimizer_read_menu_items( $menu ) as $item ) {
		if ( $item['address'] === $parent_slug ) {
			// phpcs:ignore WordPress.WP.Capabilities.Undetermined -- The capability that the menu was registered with.
			return current_user_can( $item['capability'] );
		}
	}

	return false;
}

/**
 * Read the items of a menu; what is not a menu item, or has no text where WordPress has one, is left out.
 *
 * @since 2.8.0
 * @param mixed $items Items as WordPress and other plugins have them.
 * @return array<int, array{capability: string, address: string}> Capability and address of each item.
 */
function es_optimizer_read_menu_items( mixed $items ): array {
	$read = [];

	foreach ( array_filter( is_array( $items ) ? $items : [], is_array( ... ) ) as $item ) {
		if ( is_string( $item[1] ?? null ) && is_string( $item[2] ?? null ) ) {
			$read[] = [
				'capability' => $item[1],
				'address'    => $item[2],
			];
		}
	}

	return $read;
}

/**
 * Find the link to an address in a menu.
 *
 * @since 2.8.0
 * @param string $parent_slug File or slug of the menu.
 * @param string $address     Address, relative to the admin area.
 * @return string The address as the menu has it, escaped or not, or an empty string without such a link.
 */
function es_optimizer_find_menu_link( string $parent_slug, string $address ): string {
	global $submenu;

	foreach ( es_optimizer_read_menu_items( is_array( $submenu ) ? $submenu[ $parent_slug ] ?? [] : [] ) as $item ) {
		if ( html_entity_decode( $item['address'], ENT_QUOTES ) === $address ) {
			return $item['address'];
		}
	}

	return '';
}

/**
 * Mark a shortcut as the current menu item while its screen is open.
 *
 * WordPress marks an item by the file of the screen, so on a tab of a screen it would mark the item of the
 * screen itself, such as Add Plugin for Upload Plugin. It compares the address with the one in the menu, which
 * another plugin can have added and escaped in its own way.
 *
 * @since 2.8.0
 * @param mixed $submenu_file Address of the current item, as WordPress and other plugins have it.
 * @return mixed Address of the shortcut whose screen is open, or the incoming value.
 */
function es_optimizer_filter_submenu_file( mixed $submenu_file ): mixed {
	foreach ( es_optimizer_get_chosen_menu_shortcuts() as $shortcut ) {
		$link = es_optimizer_is_current_address( $shortcut['address'] ) ? es_optimizer_find_menu_link( $shortcut['parent'], $shortcut['address'] ) : '';

		if ( '' !== $link ) {
			return $link;
		}
	}

	return $submenu_file;
}

/**
 * Check whether an admin address is the one of the current screen.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.Superglobals") Only compares the request with fixed values.
 * @param string $address Address, relative to the admin area.
 * @return bool Whether the file is the same, and the request has every argument of the address.
 */
function es_optimizer_is_current_address( string $address ): bool {
	global $pagenow;

	[ $file, $query ] = explode( '?', $address, 2 ) + [ 1 => '' ];
	$args             = [];
	wp_parse_str( $query, $args );

	foreach ( $args as $name => $value ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Read-only comparison with fixed values.
		if ( ( $_GET[ $name ] ?? null ) !== $value ) {
			return false;
		}
	}

	return $file === $pagenow;
}

/**
 * Get the help text of the shortcuts.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_get_menu_shortcuts_help(): array {
	return [
		'summary'     => __( 'Add links to the admin menu for screens that have none. Tick the box in the heading of the table to choose them all.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Adds the links you tick to the menus of the admin area. Each one opens a screen that WordPress or WooCommerce already has, but that takes several clicks to reach.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'Only the admin menu changes. People see a link only in a menu they already have, and only when they may open its screen. A link that the menu already has is not added again.', 'enginescript-site-optimizer' ),
		'performance' => __( 'No measurable speed change: WordPress builds the menu anyway. No change on the front end.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Get the columns of the list of shortcuts, after the one of its checkboxes.
 *
 * @since 2.8.0
 * @return array<string, string> Column headings, keyed by column ID.
 */
function es_optimizer_get_menu_shortcut_columns(): array {
	return [
		'link'  => __( 'Link', 'enginescript-site-optimizer' ),
		'menu'  => __( 'Menu', 'enginescript-site-optimizer' ),
		'shown' => __( 'Shown', 'enginescript-site-optimizer' ),
	];
}

/**
 * Print the list of shortcuts in the settings form, each with its checkbox.
 *
 * The checkbox in the heading ticks all the others: WordPress's own admin script does that for its lists.
 *
 * @since 2.8.0
 */
function es_optimizer_render_menu_shortcuts(): void {
	$help    = es_optimizer_get_menu_shortcuts_help();
	$columns = es_optimizer_get_menu_shortcut_columns();
	$options = es_optimizer_get_options();
	$all     = count( es_optimizer_get_chosen_menu_shortcuts() ) === count( es_optimizer_get_menu_option_keys() );

	echo '<p>' . esc_html( $help['summary'] ) . '</p>';
	es_optimizer_render_help_details( $help );
	?>
	<table class="wp-list-table widefat fixed striped" aria-label="<?php esc_attr_e( 'Menu shortcuts', 'enginescript-site-optimizer' ); ?>">
		<thead>
			<tr>
				<td class="manage-column column-cb check-column">
					<input id="es-optimizer-select-all" type="checkbox" <?php checked( $all ); ?> />
					<label for="es-optimizer-select-all"><span class="screen-reader-text"><?php esc_html_e( 'Select all menu shortcuts', 'enginescript-site-optimizer' ); ?></span></label>
				</td>
				<?php es_optimizer_render_list_headings( $columns ); ?>
			</tr>
		</thead>
		<tbody>
			<?php
			foreach ( es_optimizer_get_menu_shortcuts() as $option_name => $shortcut ) {
				es_optimizer_render_menu_shortcut_row( $option_name, $shortcut, 1 === $options[ $option_name ], $columns );
			}
			?>
		</tbody>
	</table>
	<?php
}

/**
 * Print the row of a shortcut.
 *
 * @since 2.8.0
 * @param string                                                                                                $option_name Option name.
 * @param array{parent: string, menu: string, title: string, address: string, capability: string, when: string} $shortcut    Definition.
 * @param bool                                                                                                  $chosen      Whether it is switched on.
 * @param array<string, string>                                                                                 $columns     Column headings, keyed by column ID.
 */
function es_optimizer_render_menu_shortcut_row( string $option_name, array $shortcut, bool $chosen, array $columns ): void {
	$field_id = es_optimizer_get_field_id( $option_name );
	?>
	<tr>
		<th scope="row" class="check-column">
			<input id="<?php echo esc_attr( $field_id ); ?>" type="checkbox" name="<?php echo esc_attr( "es_optimizer_options[{$option_name}]" ); ?>" value="1" <?php checked( $chosen ); ?> />
			<label for="<?php echo esc_attr( $field_id ); ?>"><span class="screen-reader-text">
				<?php
				/* translators: %s: Text of a menu link. */
				echo esc_html( sprintf( __( 'Add %s to the menu', 'enginescript-site-optimizer' ), $shortcut['title'] ) );
				?>
			</span></label>
		</th>
		<td class="column-link column-primary"><strong><?php echo esc_html( $shortcut['title'] ); ?></strong><?php es_optimizer_render_row_toggle(); ?></td>
		<?php
		es_optimizer_render_list_cells(
			$columns,
			[
				'menu'  => $shortcut['menu'],
				'shown' => es_optimizer_get_menu_condition_label( $shortcut['when'] ),
			]
		);
		?>
	</tr>
	<?php
}
