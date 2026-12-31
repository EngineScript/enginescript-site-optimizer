<?php
/**
 * Who Controls This Site: finds the accounts that can change the site.
 *
 * It reads only, and keeps nothing. The stored rights are searched in the database itself, because the user
 * queries of WordPress can be filtered, which is how an account is hidden from the Users screen.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Accounts on a page of the list.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_ACCESS_PER_PAGE = 100;

/**
 * Check whether the current user may see who controls the site.
 *
 * On a network the list has the super administrators, whom the administrators of a site cannot see otherwise.
 *
 * @since 2.8.0
 * @return bool Whether the page is offered.
 */
function es_optimizer_access_available(): bool {
	return current_user_can( 'manage_options' ) && ( is_multisite() ? current_user_can( 'manage_network_users' ) : current_user_can( 'list_users' ) );
}

/**
 * Get the rights that let an account change the site, by what they allow.
 *
 * @since 2.8.0
 * @return array<string, array<int, string>> Capabilities of WordPress by group.
 */
function es_optimizer_access_rights(): array {
	return [
		'code'     => [ 'install_plugins', 'update_plugins', 'edit_plugins', 'delete_plugins', 'install_themes', 'update_themes', 'edit_themes', 'delete_themes', 'edit_files', 'update_core' ],
		'switch'   => [ 'activate_plugins', 'switch_themes' ],
		'settings' => [ 'manage_options' ],
		'accounts' => [ 'create_users', 'promote_users', 'edit_users', 'delete_users', 'remove_users' ],
	];
}

/**
 * Check whether capabilities hold one of the rights that let an account change the site.
 *
 * @since 2.8.0
 * @param mixed $capabilities Capabilities, of a role or an account: whether each one is given, by name.
 * @return bool Whether at least one of the rights is given.
 */
function es_optimizer_access_holds_right( mixed $capabilities ): bool {
	$given = array_filter( es_optimizer_support_to_array( $capabilities ) );

	return [] !== array_intersect_key( $given, array_flip( array_merge( ...array_values( es_optimizer_access_rights() ) ) ) );
}

/**
 * Check whether a role has one of the rights on this site.
 *
 * @since 2.8.0
 * @param string $role Role.
 * @return bool Whether it has.
 */
function es_optimizer_access_role_holds_right( string $role ): bool {
	return es_optimizer_access_holds_right( wp_roles()->roles[ $role ]['capabilities'] ?? [] );
}

/**
 * Search the stored rights of all accounts for the names that matter: the rights, and the roles that have one.
 *
 * WordPress stores the roles and rights of an account as one serialized text. The search may find an account too
 * many, such as one from which a right was taken, but none too few.
 *
 * @since 2.8.0
 * @return array<int, int>|null User IDs, or null when the query failed.
 */
function es_optimizer_access_find_ids(): ?array {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return null;
	}

	$roles    = array_filter( array_map( strval( ... ), array_keys( wp_roles()->roles ) ), es_optimizer_access_role_holds_right( ... ) );
	$names    = array_merge( $roles, ...array_values( es_optimizer_access_rights() ) );
	$patterns = array_map( static fn ( string $name ): string => '%"' . $database->esc_like( $name ) . '"%', $names );
	// PHP also reads a name whose letters are written as codes, such as "\61" for "a". WordPress never stores one.
	$patterns[] = '%' . $database->esc_like( '\\' ) . '%';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A user query can be filtered to hide an account, and the list must show the current state.
	$ids = $database->get_col(
		(string) $database->prepare(
			'SELECT DISTINCT user_id FROM %i WHERE meta_key = %s AND (' . implode( ' OR ', array_fill( 0, count( $patterns ), 'meta_value LIKE %s' ) ) . ')',
			array_merge( [ $database->usermeta, $database->prefix . 'capabilities' ], $patterns )
		)
	);

	return '' === $database->last_error ? array_map( es_optimizer_autoload_to_int( ... ), $ids ) : null;
}

/**
 * Get the super administrators of the network.
 *
 * @since 2.8.0
 * @return array<int, int> User IDs; none on a single site.
 */
function es_optimizer_access_super_ids(): array {
	$ids    = [];
	$logins = is_multisite() ? array_map( es_optimizer_autoload_to_string( ... ), es_optimizer_support_to_array( get_super_admins() ) ) : [];

	foreach ( $logins as $login ) {
		$user = get_user_by( 'login', $login );

		if ( $user instanceof WP_User ) {
			$ids[] = $user->ID;
		}
	}

	return $ids;
}

/**
 * Find the accounts that WordPress's own user query leaves out, although they exist.
 *
 * @since 2.8.0
 * @param array<int, int> $ids User IDs of accounts that exist, at least one.
 * @return array<int, int> The IDs that are left out.
 */
function es_optimizer_access_find_hidden( array $ids ): array {
	$shown = get_users(
		[
			'include' => $ids,
			'fields'  => 'ID',
			// All accounts of a network, as on its own Users screen.
			'blog_id' => 0,
		]
	);

	return array_diff( $ids, array_map( es_optimizer_autoload_to_int( ... ), $shown ) );
}

/**
 * Get the accounts that can change the site, the newest first.
 *
 * @since 2.8.0
 * @return array<int, array{user: WP_User, super: bool, hidden: bool}>|null Accounts, or null when they could not be read.
 */
function es_optimizer_access_get_accounts(): ?array {
	$found = es_optimizer_access_find_ids();

	if ( null === $found ) {
		return null;
	}

	$super = es_optimizer_access_super_ids();
	$ids   = array_unique( array_merge( $super, $found ) );
	$users = [];
	// Two queries read all accounts and their rights, instead of two for each.
	cache_users( $ids );

	foreach ( $ids as $user_id ) {
		$user = get_userdata( $user_id );

		// Rights can outlive their account, and the search finds some that do not count.
		if ( $user instanceof WP_User && ( in_array( $user_id, $super, true ) || es_optimizer_access_holds_right( $user->allcaps ) ) ) {
			$users[] = $user;
		}
	}

	usort( $users, static fn ( WP_User $one, WP_User $other ): int => [ $other->user_registered, $other->ID ] <=> [ $one->user_registered, $one->ID ] );
	$hidden = [] === $users ? [] : es_optimizer_access_find_hidden( array_map( static fn ( WP_User $user ): int => $user->ID, $users ) );

	return array_map(
		static fn ( WP_User $user ): array => [
			'user'   => $user,
			'super'  => in_array( $user->ID, $super, true ),
			'hidden' => in_array( $user->ID, $hidden, true ),
		],
		$users
	);
}

/**
 * Get what an account can do on this site now.
 *
 * WordPress decides: a network, or a site that blocks changes to its files, switches some rights off.
 *
 * @since 2.8.0
 * @param WP_User $user Account.
 * @return array<int, string> Groups from es_optimizer_access_rights().
 */
function es_optimizer_access_get_powers( WP_User $user ): array {
	return array_keys(
		array_filter(
			es_optimizer_access_rights(),
			static fn ( array $rights ): bool => [] !== array_filter( $rights, static fn ( string $right ): bool => user_can( $user->ID, $right ) ) // phpcs:ignore WordPress.WP.Capabilities.Undetermined -- Capabilities of WordPress, from the list above.
		)
	);
}

/**
 * Get what is unusual about an account.
 *
 * @since 2.8.0
 * @param array{user: WP_User, super: bool, hidden: bool} $account Account.
 * @return array<int, string> Codes: 'hidden' for one that user queries leave out, 'role' for a role of WordPress or WooCommerce that has no such rights by itself, and 'alone' for rights that were given to this account and not to its role.
 */
function es_optimizer_access_get_signs( array $account ): array {
	$harmless = array_intersect( $account['user']->roles, [ 'editor', 'author', 'contributor', 'subscriber', 'customer' ] );
	$signs    = [
		'hidden' => $account['hidden'],
		'role'   => [] !== array_filter( $harmless, es_optimizer_access_role_holds_right( ... ) ),
		'alone'  => es_optimizer_access_holds_right( $account['user']->caps ),
	];

	return array_keys( array_filter( $signs ) );
}

/**
 * Get the application passwords of an account, without the passwords themselves.
 *
 * WordPress's own function for this can write to the database, to complete old entries. This page only reads.
 *
 * @since 2.8.0
 * @param int $user_id User ID.
 * @return array<int, array{name: string, created: int, last_used: int, last_ip: string}> Name, time of creation, time of the last use or 0, and the address it came from.
 */
function es_optimizer_access_get_app_passwords( int $user_id ): array {
	$passwords = array_filter( es_optimizer_support_to_array( get_user_meta( $user_id, '_application_passwords', true ) ), is_array( ... ) );

	return array_map(
		static fn ( array $password ): array => [
			'name'      => es_optimizer_autoload_to_string( $password['name'] ?? '' ),
			'created'   => es_optimizer_autoload_to_int( $password['created'] ?? 0 ),
			'last_used' => es_optimizer_autoload_to_int( $password['last_used'] ?? 0 ),
			'last_ip'   => es_optimizer_autoload_to_string( $password['last_ip'] ?? '' ),
		],
		array_values( $passwords )
	);
}
