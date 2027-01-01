<?php
/**
 * The page Who Controls This Site on the Security tab of Settings > Site Optimizer.
 *
 * It has no form: changes are made on WordPress's own screens, to which it links.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the address of the page.
 *
 * @since 2.8.0
 * @return string Admin URL.
 */
function es_optimizer_access_page_url(): string {
	return add_query_arg(
		[
			'page' => 'es-optimizer-settings',
			'tab'  => 'access',
		],
		admin_url( 'options-general.php' )
	);
}

/**
 * Get the help text of the page: what it does, its effect, and its performance.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_access_get_help(): array {
	return [
		'summary'     => __( 'See every account that can change this site, to find one that should not be able to.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Lists the administrators, and every other account that can change code, switch plugins or themes, change the settings, or manage accounts. It searches the database itself, so it also finds an account whose role looks harmless, or that something hides from the Users screen. It cannot see rights that a plugin gives only while a page loads. Editors are not listed, but they can put scripts in posts, so give that role only to people you trust.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'None: it only shows the accounts. To change one, follow its link to WordPress\'s own screen.', 'enginescript-site-optimizer' ),
		'performance' => __( 'Visitors do not wait for it. The accounts are read when you open this page, and nothing is kept.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Say what an account can do.
 *
 * @since 2.8.0
 * @param array{user: WP_User, super: bool, hidden: bool} $account Account.
 * @return string Text.
 */
function es_optimizer_access_describe_powers( array $account ): string {
	if ( $account['super'] ) {
		return __( 'Everything, on every site of the network', 'enginescript-site-optimizer' );
	}

	$labels = [
		'code'     => __( 'Install, change, and delete code', 'enginescript-site-optimizer' ),
		'switch'   => __( 'Switch plugins or themes', 'enginescript-site-optimizer' ),
		'settings' => __( 'Change the settings', 'enginescript-site-optimizer' ),
		'accounts' => __( 'Manage accounts', 'enginescript-site-optimizer' ),
	];
	$powers = array_intersect_key( $labels, array_flip( es_optimizer_access_get_powers( $account['user'] ) ) );

	return match ( count( $powers ) ) {
		count( $labels ) => __( 'Everything', 'enginescript-site-optimizer' ),
		0 => __( 'Nothing now, because this site switches its rights off', 'enginescript-site-optimizer' ),
		default => implode( '; ', $powers ),
	};
}

/**
 * Name the roles of an account.
 *
 * @since 2.8.0
 * @param array{user: WP_User, super: bool, hidden: bool} $account Account.
 * @return string Names.
 */
function es_optimizer_access_describe_roles( array $account ): string {
	$names = array_map(
		static fn ( string $role ): string => translate_user_role( es_optimizer_autoload_to_string( wp_roles()->roles[ $role ]['name'] ?? $role ) ),
		$account['user']->roles
	);

	if ( $account['super'] ) {
		array_unshift( $names, __( 'Super administrator', 'enginescript-site-optimizer' ) );
	}

	return [] === $names ? __( 'No role', 'enginescript-site-optimizer' ) : implode( ', ', $names );
}

/**
 * Say what is unusual about an account.
 *
 * @since 2.8.0
 * @param string $sign Code from es_optimizer_access_get_signs().
 * @return string Text.
 */
function es_optimizer_access_describe_sign( string $sign ): string {
	return match ( $sign ) {
		'hidden' => __( 'Something hides this account from the Users screen.', 'enginescript-site-optimizer' ),
		'role' => __( 'Its role normally has no such rights.', 'enginescript-site-optimizer' ),
		default => __( 'It has rights of its own, beside its role.', 'enginescript-site-optimizer' ),
	};
}

/**
 * Say when an application password was created and last used.
 *
 * @since 2.8.0
 * @param array{name: string, created: int, last_used: int, last_ip: string} $password Entry from es_optimizer_access_get_app_passwords().
 * @return string Text.
 */
function es_optimizer_access_describe_password( array $password ): string {
	$used = match ( true ) {
		0 === $password['last_used'] => __( 'Never used.', 'enginescript-site-optimizer' ),
		/* translators: %s: Date and time. */
		'' === $password['last_ip'] => sprintf( __( 'Last used %s.', 'enginescript-site-optimizer' ), es_optimizer_autoload_format_time( $password['last_used'] ) ),
		/* translators: 1: Date and time, 2: IP address. */
		default => sprintf( __( 'Last used %1$s from %2$s.', 'enginescript-site-optimizer' ), es_optimizer_autoload_format_time( $password['last_used'] ), $password['last_ip'] ),
	};

	/* translators: %s: Date and time. */
	return sprintf( __( 'Created %s.', 'enginescript-site-optimizer' ), es_optimizer_autoload_format_time( $password['created'] ) ) . ' ' . $used;
}

/**
 * Render the page.
 *
 * @since 2.8.0
 */
function es_optimizer_access_render_tab(): void {
	es_optimizer_render_tab_help( __( 'Who Controls This Site', 'enginescript-site-optimizer' ), es_optimizer_access_get_help() );
	$accounts = es_optimizer_access_get_accounts();

	if ( null === $accounts ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The accounts could not be read from the database. Try again.', 'enginescript-site-optimizer' ) . '</p></div>';

		return;
	}

	es_optimizer_access_render_list( $accounts );
	es_optimizer_access_render_notes();
}

/**
 * Get the columns of the list.
 *
 * @since 2.8.0
 * @return array<string, string> Column headings, keyed by column ID.
 */
function es_optimizer_access_columns(): array {
	return [
		'account'    => __( 'Account', 'enginescript-site-optimizer' ),
		'powers'     => __( 'What it can do', 'enginescript-site-optimizer' ),
		'role'       => __( 'Role', 'enginescript-site-optimizer' ),
		'registered' => __( 'Registered', 'enginescript-site-optimizer' ),
		'passwords'  => __( 'Application passwords', 'enginescript-site-optimizer' ),
	];
}

/**
 * Print the list of accounts.
 *
 * @since 2.8.0
 * @param array<int, array{user: WP_User, super: bool, hidden: bool}> $accounts Accounts, the newest first.
 */
function es_optimizer_access_render_list( array $accounts ): void {
	$columns = es_optimizer_access_columns();
	$count   = count( $accounts );
	$pages   = max( 1, (int) ceil( $count / ES_SITE_OPTIMIZER_ACCESS_PER_PAGE ) );
	$paged   = min( max( 1, es_optimizer_autoload_query_int( 'paged' ) ?? 1 ), $pages );

	es_optimizer_render_list_title( __( 'Accounts that can change this site', 'enginescript-site-optimizer' ) );
	/* translators: %s: Number of accounts. */
	echo '<p>' . esc_html( sprintf( _n( '%s account.', '%s accounts, the newest first.', $count, 'enginescript-site-optimizer' ), number_format_i18n( $count ) ) ) . '</p>';
	echo '<table class="wp-list-table widefat fixed striped" aria-labelledby="es-optimizer-list-title"><thead><tr>';
	es_optimizer_render_list_headings( $columns );
	echo '</tr></thead><tbody>';

	if ( [] === $accounts ) {
		es_optimizer_render_empty_row( $columns, __( 'No accounts were found.', 'enginescript-site-optimizer' ) );
	}

	foreach ( array_slice( $accounts, ( $paged - 1 ) * ES_SITE_OPTIMIZER_ACCESS_PER_PAGE, ES_SITE_OPTIMIZER_ACCESS_PER_PAGE ) as $account ) {
		es_optimizer_access_render_row( $columns, $account );
	}

	echo '</tbody></table>';
	es_optimizer_render_page_links( es_optimizer_access_page_url(), $paged, $pages );
}

/**
 * Print the row of an account.
 *
 * @since 2.8.0
 * @param array<string, string>                           $columns Column headings, keyed by column ID.
 * @param array{user: WP_User, super: bool, hidden: bool} $account Account.
 */
function es_optimizer_access_render_row( array $columns, array $account ): void {
	$user = $account['user'];

	echo '<tr><td class="column-account column-primary"><strong>';
	es_optimizer_access_render_login( $user );
	echo '</strong>';
	echo get_current_user_id() === $user->ID ? ' ' . esc_html__( '(you)', 'enginescript-site-optimizer' ) : '';
	echo '<br />' . esc_html( $user->user_email );

	foreach ( es_optimizer_access_get_signs( $account ) as $sign ) {
		echo '<br /><strong>' . esc_html( es_optimizer_access_describe_sign( $sign ) ) . '</strong>';
	}

	es_optimizer_render_row_toggle();
	echo '</td>';
	es_optimizer_render_list_cells(
		$columns,
		[
			'powers'     => es_optimizer_access_describe_powers( $account ),
			'role'       => es_optimizer_access_describe_roles( $account ),
			'registered' => es_optimizer_users_registered_label( $user->user_registered ),
		]
	);
	echo '<td class="column-passwords" data-colname="' . esc_attr( $columns['passwords'] ) . '">';
	es_optimizer_access_render_passwords( $user->ID );
	echo '</td></tr>';
}

/**
 * Print the username of an account, with a link to its own screen for whoever may edit it.
 *
 * @since 2.8.0
 * @param WP_User $user Account.
 */
function es_optimizer_access_render_login( WP_User $user ): void {
	$link = get_edit_user_link( $user->ID );

	if ( '' === $link ) {
		echo esc_html( $user->user_login );

		return;
	}

	printf( '<a class="row-title" href="%1$s">%2$s</a>', esc_url( $link ), esc_html( $user->user_login ) );
}

/**
 * Print the application passwords of an account. WordPress shows them to whoever may edit the account.
 *
 * @since 2.8.0
 * @param int $user_id User ID.
 */
function es_optimizer_access_render_passwords( int $user_id ): void {
	if ( ! current_user_can( 'list_app_passwords', $user_id ) ) {
		esc_html_e( 'You may not see them', 'enginescript-site-optimizer' );

		return;
	}

	$passwords = es_optimizer_access_get_app_passwords( $user_id );

	if ( [] === $passwords ) {
		echo '–';

		return;
	}

	echo '<ul>';

	foreach ( $passwords as $password ) {
		echo '<li><strong>' . esc_html( $password['name'] ) . '</strong><br />' . esc_html( es_optimizer_access_describe_password( $password ) ) . '</li>';
	}

	echo '</ul>';
}

/**
 * Print how to read the list, and what to do about an account that nobody knows.
 *
 * @since 2.8.0
 */
function es_optimizer_access_render_notes(): void {
	echo '<div class="es-optimizer-access-notes"><p>' . esc_html__( 'WordPress keeps no history of logins, so this page cannot say when somebody last logged in. The use of an application password is recorded, at most once a day.', 'enginescript-site-optimizer' ) . '</p>';
	echo '<p>' . esc_html__( 'With an application password, an app or another site can act as the account, without its normal password. Open the account to revoke one.', 'enginescript-site-optimizer' ) . '</p>';

	if ( ! wp_is_application_passwords_available() ) {
		echo '<p>' . esc_html__( 'Application passwords are turned off on this site, so none of them can be used now.', 'enginescript-site-optimizer' ) . '</p>';
	}

	echo '<h2>' . esc_html__( 'If you do not know an account', 'enginescript-site-optimizer' ) . '</h2>';
	echo '<p>' . esc_html__( 'Ask the people who work on this site, and your host. If nobody knows it, someone has probably got in. Delete the account on the Users screen, change the passwords of the other accounts in this list, update WordPress, the plugins, and the themes, and check the files with the other tools on this tab.', 'enginescript-site-optimizer' ) . '</p>';
	printf(
		'<p><a href="%1$s">%2$s</a></p></div>',
		esc_url( is_multisite() ? network_admin_url( 'users.php' ) : admin_url( 'users.php' ) ),
		is_multisite() ? esc_html__( 'Open the Users screen of the network', 'enginescript-site-optimizer' ) : esc_html__( 'Open the Users screen', 'enginescript-site-optimizer' )
	);
}
