<?php
/**
 * Suspicious users: finds Subscriber and Customer accounts with no content that look like
 * bots, blocks them (which can be undone), and deletes blocked ones. Single sites only.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Option that holds the last scan. Never autoloaded.
 *
 * @since 2.6.0
 */
const ES_SITE_OPTIMIZER_USERS_SCAN_OPTION = 'es_optimizer_users_scan';

/**
 * Option that caches whether a mail domain can receive mail. Never autoloaded.
 *
 * @since 2.6.0
 */
const ES_SITE_OPTIMIZER_USERS_MAIL_OPTION = 'es_optimizer_users_mail';

/**
 * Option that holds the domains the administrator marked as normal. Never autoloaded.
 *
 * @since 2.6.0
 */
const ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION = 'es_optimizer_users_allowed';

/**
 * User meta that marks a blocked user: the time of the block.
 *
 * @since 2.6.0
 */
const ES_SITE_OPTIMIZER_USERS_BLOCKED_META = 'es_optimizer_blocked';

/**
 * User meta that marks a user the administrator confirmed as real.
 *
 * @since 2.6.0
 */
const ES_SITE_OPTIMIZER_USERS_REAL_META = 'es_optimizer_real';

/**
 * Most users one request may change.
 *
 * @since 2.6.0
 */
const ES_SITE_OPTIMIZER_USERS_MAX_IDS = 200;

/**
 * Users whose content is looked up together, just before they are changed.
 *
 * Comments have no index on the user, so each look-up reads that whole table. Larger groups
 * need fewer look-ups; smaller ones leave less time between the look-up and the change.
 *
 * @since 2.7.0
 */
const ES_SITE_OPTIMIZER_USERS_CHECK_SIZE = 50;

/**
 * Most flagged users a scan keeps, highest scores first.
 *
 * @since 2.6.0
 */
const ES_SITE_OPTIMIZER_USERS_MAX_FLAGGED = 20000;

/**
 * Seconds one click may spend on mail-domain checks. A look-up that has started is finished.
 *
 * @since 2.7.1
 */
const ES_SITE_OPTIMIZER_USERS_MAIL_SECONDS = 15;

/**
 * Check whether the Users tab is offered: on single sites only, where logins belong to the site.
 *
 * @since 2.6.0
 * @return bool Whether the tab is offered.
 */
function es_optimizer_users_available(): bool {
	return ! is_multisite();
}

/**
 * Register the hooks that keep blocked users out, on single sites.
 *
 * @since 2.6.0
 */
function es_optimizer_users_init(): void {
	if ( ! es_optimizer_users_available() ) {
		return;
	}

	add_filter( 'authenticate', 'es_optimizer_users_filter_authenticate', 100 );
	add_filter( 'determine_current_user', 'es_optimizer_users_filter_current_user', PHP_INT_MAX );
	add_filter( 'allow_password_reset', 'es_optimizer_users_filter_password_reset', 10, 2 );
	add_filter( 'wp_is_application_passwords_available_for_user', 'es_optimizer_users_filter_app_passwords', 10, 2 );
}

/**
 * Check whether a user is blocked.
 *
 * @since 2.6.0
 * @param int $user_id User ID.
 * @return bool Whether the user is blocked.
 */
function es_optimizer_users_is_blocked( int $user_id ): bool {
	return $user_id > 0 && '' !== es_optimizer_autoload_to_string( get_user_meta( $user_id, ES_SITE_OPTIMIZER_USERS_BLOCKED_META, true ) );
}

/**
 * Refuse a login by a blocked user, after every other check.
 *
 * @since 2.6.0
 * @param mixed $user The result so far: a WP_User, a WP_Error, or null.
 * @return mixed The result, or an error for a blocked user.
 */
function es_optimizer_users_filter_authenticate( mixed $user ): mixed {
	if ( $user instanceof WP_User && es_optimizer_users_is_blocked( $user->ID ) ) {
		return new WP_Error( 'es_optimizer_blocked', esc_html__( 'This account cannot log in.', 'enginescript-site-optimizer' ) );
	}

	return $user;
}

/**
 * Refuse a request by a blocked user, and end the sessions they still have.
 *
 * The authenticate filter runs only when a password is checked. A session that began
 * just as the user was blocked, or one that another plugin started with
 * wp_set_auth_cookie(), is checked here, on every request that identifies a user.
 *
 * @since 2.6.0
 * @param mixed $user_id The user ID found so far, or false.
 * @return mixed False for a blocked user, else the incoming value.
 */
function es_optimizer_users_filter_current_user( mixed $user_id ): mixed {
	// Another plugin's filter may give the ID as text, as the database returns it.
	$found = es_optimizer_autoload_to_int( $user_id );

	if ( ! es_optimizer_users_is_blocked( $found ) ) {
		return $user_id;
	}

	WP_Session_Tokens::get_instance( $found )->destroy_all();

	return false;
}

/**
 * Refuse a password reset for a blocked user.
 *
 * @since 2.6.0
 * @param mixed $allowed Whether the reset is allowed so far.
 * @param mixed $user_id User ID.
 * @return mixed False for a blocked user, else the incoming value.
 */
function es_optimizer_users_filter_password_reset( mixed $allowed, mixed $user_id ): mixed {
	return es_optimizer_users_is_blocked( es_optimizer_autoload_to_int( $user_id ) ) ? false : $allowed;
}

/**
 * Refuse application passwords for a blocked user.
 *
 * @since 2.6.0
 * @param mixed $available Whether they are available so far.
 * @param mixed $user      User.
 * @return mixed False for a blocked user, else the incoming value.
 */
function es_optimizer_users_filter_app_passwords( mixed $available, mixed $user ): mixed {
	return $user instanceof WP_User && es_optimizer_users_is_blocked( $user->ID ) ? false : $available;
}

/**
 * Get the signals, each with its weight.
 *
 * @since 2.6.0
 * @return array<string, int> Weight by signal code.
 */
function es_optimizer_users_signal_weights(): array {
	return [
		'disposable'         => 4,
		'no_mail'            => 4,
		'abused_tld'         => 3,
		'domain_burst'       => 3,
		'registration_burst' => 3,
		'profile_link'       => 3,
		'uncommon_tld'       => 2,
		'random_address'     => 2,
		'duplicate_address'  => 2,
		'random_name'        => 2,
		'uncommon_provider'  => 1,
	];
}

/**
 * Get the common mail providers: the large free providers and their regional domains.
 *
 * @since 2.6.0
 * @return array<int, string> Domains.
 */
function es_optimizer_users_common_providers(): array {
	return [
		'gmail.com',
		'googlemail.com',
		'yahoo.com',
		'ymail.com',
		'rocketmail.com',
		'yahoo.co.uk',
		'yahoo.fr',
		'yahoo.de',
		'yahoo.ca',
		'yahoo.com.au',
		'yahoo.co.in',
		'yahoo.co.jp',
		'outlook.com',
		'hotmail.com',
		'hotmail.co.uk',
		'hotmail.fr',
		'live.com',
		'msn.com',
		'icloud.com',
		'me.com',
		'mac.com',
		'aol.com',
		'protonmail.com',
		'proton.me',
		'pm.me',
		'zoho.com',
		'fastmail.com',
		'mail.com',
		'gmx.com',
		'gmx.de',
		'gmx.net',
		'web.de',
		't-online.de',
		'mail.ru',
		'yandex.ru',
		'yandex.com',
		'qq.com',
		'163.com',
		'126.com',
		'naver.com',
		'daum.net',
		'comcast.net',
		'att.net',
		'sbcglobal.net',
		'verizon.net',
		'bellsouth.net',
		'btinternet.com',
		'orange.fr',
		'free.fr',
		'libero.it',
	];
}

/**
 * Get the top-level domains that spam abuses most, after the statistics Spamhaus publishes.
 *
 * @since 2.6.0
 * @return array<int, string> Top-level domains, without the dot.
 */
function es_optimizer_users_abused_tlds(): array {
	return [ 'xyz', 'top', 'click', 'icu', 'buzz', 'sbs', 'cfd', 'cyou', 'monster', 'rest', 'bond', 'quest', 'lol', 'mom', 'tk', 'ml', 'ga', 'cf', 'gq' ];
}

/**
 * Get the generic top-level domains that count as common; every two-letter country code does too.
 *
 * @since 2.6.0
 * @return array<int, string> Top-level domains, without the dot.
 */
function es_optimizer_users_common_tlds(): array {
	return [ 'com', 'net', 'org', 'edu', 'gov', 'mil', 'int' ];
}

/**
 * Get the disposable mail domains, from the list that ships with the plugin.
 *
 * The list is disposable-email-domains/disposable-email-domains, dedicated to the public domain (CC0).
 *
 * @since 2.6.0
 * @return array<string, true> Domains as keys.
 */
function es_optimizer_users_disposable_domains(): array {
	/**
	 * The list, read once per request.
	 *
	 * @var array<string, true>|null $domains
	 */
	static $domains = null;

	if ( null === $domains ) {
		$lines   = file( __DIR__ . '/data/disposable-domains.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
		$domains = false === $lines ? [] : array_fill_keys( array_map( static fn ( string $line ): string => strtolower( trim( $line ) ), $lines ), true );
	}

	return $domains;
}

/**
 * Read an option that holds an array, without autoloading it.
 *
 * @since 2.6.0
 * @param string $name Option name.
 * @return array<array-key, mixed> The stored array, or an empty one.
 */
function es_optimizer_users_stored( string $name ): array {
	return es_optimizer_users_as_array( get_option( $name, [] ) );
}

/**
 * Read a value as an array.
 *
 * @since 2.6.0
 * @param mixed $value Value.
 * @return array<array-key, mixed> The array, or an empty one.
 */
function es_optimizer_users_as_array( mixed $value ): array {
	return is_array( $value ) ? $value : [];
}

/**
 * Get the domains the administrator marked as normal, and the site's own domain.
 *
 * @since 2.6.0
 * @return array<int, string> Domains.
 */
function es_optimizer_users_allowed_domains(): array {
	$site = wp_parse_url( home_url(), PHP_URL_HOST );
	$list = array_values( array_filter( es_optimizer_users_stored( ES_SITE_OPTIMIZER_USERS_ALLOWED_OPTION ), is_string( ... ) ) );

	if ( is_string( $site ) && '' !== $site ) {
		$list[] = strtolower( (string) preg_replace( '/^www\./', '', $site ) );
	}

	return array_values( array_unique( $list ) );
}

/**
 * Read the list of normal domains the administrator entered: one per line, at most 200.
 *
 * @since 2.6.0
 * @param string $text Entered text.
 * @return array<int, string> Valid domains, lower case.
 */
function es_optimizer_users_read_domain_list( string $text ): array {
	$domains = [];

	$entries = preg_split( '/[\s,]+/', strtolower( $text ) );

	foreach ( false === $entries ? [] : $entries as $entry ) {
		$domain = ltrim( trim( $entry ), '@' );

		if ( 1 === preg_match( '/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain ) ) {
			$domains[] = $domain;
		}
	}

	return array_slice( array_values( array_unique( $domains ) ), 0, 200 );
}

/**
 * Split an email address into its local part and its lower-case domain.
 *
 * @since 2.6.0
 * @param string $email Email address.
 * @return array{local: string, domain: string} Parts; empty strings for an address without "@".
 */
function es_optimizer_users_email_parts( string $email ): array {
	$at_sign = strrpos( $email, '@' );

	if ( false === $at_sign ) {
		return [
			'local'  => '',
			'domain' => '',
		];
	}

	return [
		'local'  => strtolower( substr( $email, 0, $at_sign ) ),
		'domain' => strtolower( trim( substr( $email, $at_sign + 1 ), " \t." ) ),
	];
}

/**
 * Check whether a domain, or a domain it belongs to, is in a set.
 *
 * @since 2.6.0
 * @param string              $domain Domain.
 * @param array<string, true> $set    Domains as keys.
 * @return bool Whether it or a parent domain is in the set.
 */
function es_optimizer_users_domain_in( string $domain, array $set ): bool {
	$labels = explode( '.', $domain );
	$last   = count( $labels ) - 2;

	for ( $start = 0; $start <= $last; $start++ ) {
		if ( isset( $set[ implode( '.', array_slice( $labels, $start ) ) ] ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Normalize an address to the mailbox it reaches: "+tag" is dropped everywhere, and dots in
 * Gmail addresses, which Gmail ignores.
 *
 * @since 2.6.0
 * @param string $email Email address.
 * @return string Normalized address, or an empty string without a domain.
 */
function es_optimizer_users_mailbox( string $email ): string {
	$parts = es_optimizer_users_email_parts( $email );

	if ( '' === $parts['domain'] ) {
		return '';
	}

	$domain = 'googlemail.com' === $parts['domain'] ? 'gmail.com' : $parts['domain'];
	$local  = explode( '+', $parts['local'] )[0];

	return ( 'gmail.com' === $domain ? str_replace( '.', '', $local ) : $local ) . '@' . $domain;
}

/**
 * Check whether a name or the local part of an address looks machine-made.
 *
 * It does when it is at least 8 characters long and letters and digits switch at least three
 * times (as in "xk7qpl3928"), or six consonants follow each other, or fewer than one letter in
 * eight is a vowel.
 *
 * @since 2.6.0
 * @param string $text Name or local part.
 * @return bool Whether it looks random.
 */
function es_optimizer_users_looks_random( string $text ): bool {
	$plain = (string) preg_replace( '/[^a-z0-9]/', '', strtolower( $text ) );

	if ( strlen( $plain ) < 8 ) {
		return false;
	}

	$switches = preg_match_all( '/[a-z](?=[0-9])|[0-9](?=[a-z])/', $plain );
	$letters  = (string) preg_replace( '/[0-9]/', '', $plain );
	$vowels   = (int) preg_match_all( '/[aeiouy]/', $letters );

	return $switches >= 3
		|| 1 === preg_match( '/[bcdfghjklmnpqrstvwxz]{6}/', $letters )
		|| ( strlen( $letters ) >= 8 && $vowels * 8 < strlen( $letters ) );
}

/**
 * Work out the signals of one user.
 *
 * @since 2.6.0
 * @param array{id: int, login: string, email: string, display: string, url: string, registered: string, has_link: bool}                                                            $user    User.
 * @param array{providers: array<string, true>, disposable: array<string, true>, mail: array<string, bool>, burst_minutes: array<string, true>, burst_domains: array<string, true>} $context Lists and the scan-wide findings.
 * @return array<int, string> Signal codes.
 */
function es_optimizer_users_signals( array $user, array $context ): array {
	$parts   = es_optimizer_users_email_parts( $user['email'] );
	$domain  = $parts['domain'];
	$tld     = substr( (string) strrchr( '.' . $domain, '.' ), 1 );
	$common  = es_optimizer_users_domain_in( $domain, $context['providers'] );
	$abused  = ! $common && in_array( $tld, es_optimizer_users_abused_tlds(), true );
	$signals = [
		'disposable'         => ! $common && es_optimizer_users_domain_in( $domain, $context['disposable'] ),
		'no_mail'            => ! $common && false === ( $context['mail'][ $domain ] ?? true ),
		'abused_tld'         => $abused,
		'uncommon_tld'       => ! $common && ! $abused && 2 !== strlen( $tld ) && ! in_array( $tld, es_optimizer_users_common_tlds(), true ),
		'uncommon_provider'  => ! $common,
		'random_address'     => es_optimizer_users_looks_random( $parts['local'] ),
		'domain_burst'       => ! $common && isset( $context['burst_domains'][ $domain . '|' . substr( $user['registered'], 0, 13 ) ] ),
		'registration_burst' => isset( $context['burst_minutes'][ substr( $user['registered'], 0, 16 ) ] ),
		'profile_link'       => '' !== trim( $user['url'] ) || $user['has_link'],
		'random_name'        => es_optimizer_users_looks_random( $user['login'] ) || es_optimizer_users_looks_random( $user['display'] ),
	];

	return array_keys( array_filter( $signals ) );
}

/**
 * Add up the weights of signals.
 *
 * @since 2.6.0
 * @param array<int, string> $signals Signal codes.
 * @return int Score.
 */
function es_optimizer_users_score( array $signals ): int {
	$weights = es_optimizer_users_signal_weights();

	return array_sum( array_map( static fn ( string $signal ): int => $weights[ $signal ] ?? 0, $signals ) );
}

/**
 * Check whether capabilities give a user only the Subscriber or Customer role.
 *
 * @since 2.6.0
 * @param mixed $capabilities The user's capabilities: the array, or the meta as stored.
 * @return bool Whether every role the user has is Subscriber or Customer, and there is at least one.
 */
function es_optimizer_users_has_listable_role( mixed $capabilities ): bool {
	$roles = is_array( $capabilities ) ? $capabilities : maybe_unserialize( es_optimizer_autoload_to_string( $capabilities ) );

	if ( ! is_array( $roles ) ) {
		return false;
	}

	$granted = array_keys( array_filter( $roles ) );

	return [] !== $granted && [] === array_diff( $granted, [ 'subscriber', 'customer' ] );
}

/**
 * Check whether a table exists.
 *
 * Some database servers store table names in lower case, whatever the case of the prefix.
 *
 * @since 2.6.0
 * @param wpdb   $database WordPress database.
 * @param string $table    Table name.
 * @return bool|null Whether it exists, or null when the query failed.
 */
function es_optimizer_users_table_exists( wpdb $database, string $table ): ?bool {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A schema check.
	$found = $database->get_var( (string) $database->prepare( 'SHOW TABLES LIKE %s', $database->esc_like( $table ) ) );

	return '' === $database->last_error ? 0 === strcasecmp( $table, es_optimizer_autoload_to_string( $found ) ) : null;
}

/**
 * Get the queries that find users with content: posts, comments (Sensei's comment-based progress
 * included), WooCommerce orders in either storage, and Sensei LMS enrolment and progress.
 *
 * Sensei's data is read whether or not Sensei is active, since it outlives the plugin.
 *
 * @since 2.6.0
 * @param wpdb $database WordPress database.
 * Each query selects a user_id column; the expression behind that column narrows it to some
 * users for the check before a change.
 *
 * @return array<int, array{0: literal-string, 1: array<int, string>, 2: literal-string}>|null Queries built from fixed text, their values, and the expression that gives the user ID; null when a table could not be looked up.
 */
function es_optimizer_users_content_queries( wpdb $database ): ?array {
	$queries = [
		[ 'SELECT DISTINCT post_author AS user_id FROM %i WHERE post_author > 0', [ $database->posts ], 'post_author' ],
		[ 'SELECT DISTINCT user_id FROM %i WHERE user_id > 0', [ $database->comments ], 'user_id' ],
		[ 'SELECT DISTINCT CAST(meta_value AS UNSIGNED) AS user_id FROM %i WHERE meta_key = %s AND CAST(meta_value AS UNSIGNED) > 0', [ $database->postmeta, '_customer_user' ], 'CAST(meta_value AS UNSIGNED)' ],
		[ 'SELECT DISTINCT user_id FROM %i WHERE meta_key LIKE %s', [ $database->usermeta, $database->esc_like( 'sensei_course_enrolment_' ) . '%' ], 'user_id' ],
		[ 'SELECT DISTINCT CAST(SUBSTRING(t.slug, 6) AS UNSIGNED) AS user_id FROM %i t INNER JOIN %i tt ON tt.term_id = t.term_id INNER JOIN %i tr ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy = %s AND t.slug LIKE %s', [ $database->terms, $database->term_taxonomy, $database->term_relationships, 'sensei_learner', 'user-%' ], 'CAST(SUBSTRING(t.slug, 6) AS UNSIGNED)' ],
	];
	$orders  = $database->prefix . 'wc_orders';
	$sensei  = $database->prefix . 'sensei_lms_progress';
	$tables  = [
		[ 'SELECT DISTINCT customer_id AS user_id FROM %i WHERE customer_id > 0', [ $orders ], 'customer_id' ],
		[ 'SELECT DISTINCT user_id FROM %i WHERE user_id > 0', [ $sensei ], 'user_id' ],
	];

	foreach ( $tables as $query ) {
		$exists = es_optimizer_users_table_exists( $database, $query[1][0] );

		if ( null === $exists ) {
			return null;
		}

		if ( $exists ) {
			$queries[] = $query;
		}
	}

	return $queries;
}

/**
 * Find every user with content, or those with content among some users.
 *
 * @since 2.6.0
 * @param array<int, int> $ids User IDs to look at; none for every user.
 * @return array<int, true>|null User IDs as keys, or null when a query failed.
 */
function es_optimizer_users_with_content( array $ids = [] ): ?array {
	$database = es_optimizer_autoload_db();

	$queries = null === $database ? null : es_optimizer_users_content_queries( $database );

	if ( null === $database || null === $queries ) {
		return null;
	}

	$users = [];

	foreach ( $queries as [ $query, $args, $column ] ) {
		if ( [] !== $ids ) {
			$query .= ' AND ' . $column . ' IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			$args   = array_merge( $args, $ids );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Prepared here from fixed text; the scan must see the current state.
		$found = $database->get_col( (string) $database->prepare( $query, $args ) );

		if ( '' !== $database->last_error ) {
			return null;
		}

		foreach ( $found as $user_id ) {
			$users[ es_optimizer_autoload_to_int( $user_id ) ] = true;
		}
	}

	unset( $users[0] );

	return $users;
}

/**
 * Find the minutes in which ten or more users registered, and the hours in which five or more
 * registered with one domain.
 *
 * @since 2.6.0
 * @return array{burst_minutes: array<string, true>, burst_domains: array<string, true>} Minutes as "Y-m-d H:i", and "domain|Y-m-d H" keys.
 */
function es_optimizer_users_bursts(): array {
	$database = es_optimizer_autoload_db();
	$bursts   = [
		'burst_minutes' => [],
		'burst_domains' => [],
	];

	if ( null === $database ) {
		return $bursts;
	}

	// An address that WordPress accepts has one "@". INSTR() finds it on SQLite too, which has no SUBSTRING_INDEX().
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read once per scan.
	$minutes = $database->get_col( (string) $database->prepare( 'SELECT SUBSTRING(user_registered, 1, 16) AS minute FROM %i GROUP BY minute HAVING COUNT(*) >= 10', $database->users ) );
	$domains = $database->get_col( (string) $database->prepare( "SELECT CONCAT(LOWER(SUBSTR(user_email, INSTR(user_email, '@') + 1)), '|', SUBSTRING(user_registered, 1, 13)) AS bucket FROM %i GROUP BY bucket HAVING COUNT(*) >= 5", $database->users ) );
	// phpcs:enable

	$bursts['burst_minutes'] = array_fill_keys( array_map( es_optimizer_autoload_to_string( ... ), $minutes ), true );
	$bursts['burst_domains'] = array_fill_keys( array_map( es_optimizer_autoload_to_string( ... ), $domains ), true );

	return $bursts;
}

/**
 * Read one page of users with their capabilities, whether their profile text has a link, and marks.
 *
 * The text itself is not read: WordPress does not limit its length, and a page of long ones can use up PHP's memory.
 *
 * @since 2.6.0
 * @param int $after Highest user ID already read.
 * @param int $limit Users to read.
 * @return array<int, array<array-key, mixed>>|null Rows, or null when the query failed.
 */
function es_optimizer_users_read_page( int $after, int $limit ): ?array {
	$database = es_optimizer_autoload_db();

	if ( null === $database ) {
		return null;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The scan reads users in pages, once, when asked.
	$rows = $database->get_results(
		(string) $database->prepare(
			'SELECT u.ID AS id, u.user_login AS login, u.user_email AS email, u.display_name AS display, u.user_url AS url, u.user_registered AS registered, cap.meta_value AS capabilities, (des.meta_value LIKE %s OR des.meta_value LIKE %s OR des.meta_value LIKE %s) AS has_link, rl.meta_value AS marked_real'
			. ' FROM %i u LEFT JOIN %i cap ON cap.user_id = u.ID AND cap.meta_key = %s LEFT JOIN %i des ON des.user_id = u.ID AND des.meta_key = %s LEFT JOIN %i rl ON rl.user_id = u.ID AND rl.meta_key = %s'
			. ' WHERE u.ID > %d ORDER BY u.ID ASC LIMIT %d',
			'%http://%',
			'%https://%',
			'%www.%',
			$database->users,
			$database->usermeta,
			$database->prefix . 'capabilities',
			$database->usermeta,
			'description',
			$database->usermeta,
			ES_SITE_OPTIMIZER_USERS_REAL_META,
			$after,
			$limit
		),
		'ARRAY_A'
	);

	// A failed query also returns no rows, so the error tells it apart from the end of the list.
	return is_array( $rows ) && '' === $database->last_error ? $rows : null;
}

/**
 * Turn a row of es_optimizer_users_read_page() into a user to check, or null when the user is never listed.
 *
 * @since 2.6.0
 * @param array<array-key, mixed> $row     Row.
 * @param array<int, true>        $content Users with content.
 * @return array{id: int, login: string, email: string, display: string, url: string, registered: string, has_link: bool}|null User, or null.
 */
function es_optimizer_users_read_candidate( array $row, array $content ): ?array {
	$user_id = es_optimizer_autoload_to_int( $row['id'] ?? 0 );

	if ( $user_id < 1 || isset( $content[ $user_id ] ) || null !== ( $row['marked_real'] ?? null ) || ! es_optimizer_users_has_listable_role( $row['capabilities'] ?? '' ) ) {
		return null;
	}

	return [
		'id'         => $user_id,
		'login'      => es_optimizer_autoload_to_string( $row['login'] ?? '' ),
		'email'      => es_optimizer_autoload_to_string( $row['email'] ?? '' ),
		'display'    => es_optimizer_autoload_to_string( $row['display'] ?? '' ),
		'url'        => es_optimizer_autoload_to_string( $row['url'] ?? '' ),
		'registered' => es_optimizer_autoload_to_string( $row['registered'] ?? '' ),
		'has_link'   => 0 !== es_optimizer_autoload_to_int( $row['has_link'] ?? 0 ),
	];
}

/**
 * Build what the signals need from the lists and the whole user table.
 *
 * @since 2.6.0
 * @return array{providers: array<string, true>, disposable: array<string, true>, mail: array<string, bool>, burst_minutes: array<string, true>, burst_domains: array<string, true>} Context.
 */
function es_optimizer_users_context(): array {
	return [
		'providers'  => array_fill_keys( array_merge( es_optimizer_users_common_providers(), es_optimizer_users_allowed_domains() ), true ),
		'disposable' => es_optimizer_users_disposable_domains(),
		'mail'       => es_optimizer_users_mail_results(),
	] + es_optimizer_users_bursts();
}

/**
 * Scan every user and keep the ones that hit at least one signal.
 *
 * Users who are not only Subscribers or Customers, who have content, or whom the administrator
 * marked as real are passed over.
 *
 * @since 2.6.0
 * @return bool Whether the scan finished and was stored.
 */
function es_optimizer_users_scan(): bool {
	$started = microtime( true );
	$content = es_optimizer_users_with_content();

	if ( null === $content ) {
		return false;
	}

	$context   = es_optimizer_users_context();
	$flagged   = [];
	$domains   = [];
	$mailboxes = [];
	$scanned   = 0;
	$after     = 0;

	do {
		$rows = es_optimizer_users_read_page( $after, 2000 );

		if ( null === $rows ) {
			return false;
		}

		$read = count( $rows );

		foreach ( $rows as $row ) {
			$after = max( $after, es_optimizer_autoload_to_int( $row['id'] ?? 0 ) );
			$user  = es_optimizer_users_read_candidate( $row, $content );

			if ( null === $user ) {
				continue;
			}

			++$scanned;
			$mailboxes[ es_optimizer_users_mailbox( $user['email'] ) ][] = $user['id'];
			$flagged[ $user['id'] ]                                      = es_optimizer_users_signals( $user, $context );
			$domains[ $user['id'] ]                                      = es_optimizer_users_email_parts( $user['email'] )['domain'];
		}
	} while ( 2000 === $read );

	return es_optimizer_users_store_scan( es_optimizer_users_add_duplicates( $flagged, $mailboxes ), $domains, $scanned, $started );
}

/**
 * Add the duplicate-address signal to every user whose mailbox another listable user shares.
 *
 * @since 2.6.0
 * @param array<int, array<int, string>> $signals   Signals by user ID.
 * @param array<string, array<int, int>> $mailboxes User IDs by normalized mailbox.
 * @return array<int, array<int, string>> Signals by user ID.
 */
function es_optimizer_users_add_duplicates( array $signals, array $mailboxes ): array {
	foreach ( $mailboxes as $mailbox => $user_ids ) {
		if ( '' === $mailbox || count( $user_ids ) < 2 ) {
			continue;
		}

		foreach ( $user_ids as $user_id ) {
			$signals[ $user_id ][] = 'duplicate_address';
		}
	}

	return $signals;
}

/**
 * Store a scan: the flagged users, highest score first, at most ES_SITE_OPTIMIZER_USERS_MAX_FLAGGED.
 *
 * @since 2.6.0
 * @param array<int, array<int, string>> $signals Signals by user ID.
 * @param array<int, string>             $domains Mail domain by user ID.
 * @param int                            $scanned Users checked.
 * @param float                          $started When the scan started.
 * @return bool Whether it is stored.
 */
function es_optimizer_users_store_scan( array $signals, array $domains, int $scanned, float $started ): bool {
	$users = [];

	foreach ( $signals as $user_id => $codes ) {
		if ( [] !== $codes ) {
			$users[ $user_id ] = [
				'score'   => es_optimizer_users_score( $codes ),
				'signals' => array_values( array_unique( $codes ) ),
				'domain'  => $domains[ $user_id ] ?? '',
			];
		}
	}

	uksort( $users, static fn ( int $first, int $second ): int => [ $users[ $second ]['score'], $second ] <=> [ $users[ $first ]['score'], $first ] );

	$scan = [
		'time'    => time(),
		'seconds' => round( microtime( true ) - $started, 2 ),
		'scanned' => $scanned,
		'users'   => array_slice( $users, 0, ES_SITE_OPTIMIZER_USERS_MAX_FLAGGED, true ),
	];

	return update_option( ES_SITE_OPTIMIZER_USERS_SCAN_OPTION, $scan, false ) || get_option( ES_SITE_OPTIMIZER_USERS_SCAN_OPTION ) === $scan;
}

/**
 * Get the last scan.
 *
 * @since 2.6.0
 * @return array{time: int, seconds: float, scanned: int, users: array<int, array{score: int, signals: array<int, string>, domain: string}>}|null The scan, or null when there is none.
 */
function es_optimizer_users_get_scan(): ?array {
	$scan = get_option( ES_SITE_OPTIMIZER_USERS_SCAN_OPTION, null );

	if ( ! is_array( $scan ) || ! is_array( $scan['users'] ?? null ) ) {
		return null;
	}

	$users = [];

	foreach ( array_filter( array_map( es_optimizer_users_read_entry( ... ), $scan['users'] ) ) as $user_id => $read ) {
		if ( es_optimizer_autoload_to_int( $user_id ) > 0 ) {
			$users[ es_optimizer_autoload_to_int( $user_id ) ] = $read;
		}
	}

	return [
		'time'    => es_optimizer_autoload_to_int( $scan['time'] ?? 0 ),
		'seconds' => is_numeric( $scan['seconds'] ?? null ) ? (float) $scan['seconds'] : 0.0,
		'scanned' => es_optimizer_autoload_to_int( $scan['scanned'] ?? 0 ),
		'users'   => $users,
	];
}

/**
 * Read one stored entry of a scan.
 *
 * @since 2.6.0
 * @param mixed $entry Stored entry.
 * @return array{score: int, signals: array<int, string>, domain: string}|null The entry with its score worked out again, or null when it has no known signal.
 */
function es_optimizer_users_read_entry( mixed $entry ): ?array {
	if ( ! is_array( $entry ) || ! is_array( $entry['signals'] ?? null ) ) {
		return null;
	}

	$known = es_optimizer_users_signal_weights();
	$codes = array_values( array_filter( array_map( es_optimizer_autoload_to_string( ... ), $entry['signals'] ), static fn ( string $code ): bool => isset( $known[ $code ] ) ) );

	return [] === $codes ? null : [
		'score'   => es_optimizer_users_score( $codes ),
		'signals' => $codes,
		'domain'  => es_optimizer_autoload_to_string( $entry['domain'] ?? '' ),
	];
}

/**
 * Remove users from the stored scan, after they were deleted or marked as real.
 *
 * @since 2.6.0
 * @param array<int, int> $user_ids User IDs.
 */
function es_optimizer_users_forget( array $user_ids ): void {
	$scan = get_option( ES_SITE_OPTIMIZER_USERS_SCAN_OPTION, null );

	if ( ! is_array( $scan ) || ! is_array( $scan['users'] ?? null ) || [] === $user_ids ) {
		return;
	}

	$scan['users'] = array_diff_key( $scan['users'], array_flip( $user_ids ) );
	update_option( ES_SITE_OPTIMIZER_USERS_SCAN_OPTION, $scan, false );
}

/**
 * Get the cached results of mail-domain checks that are less than a week old.
 *
 * @since 2.6.0
 * @return array<string, bool> Whether each checked domain can receive mail.
 */
function es_optimizer_users_mail_results(): array {
	$results = [];

	foreach ( array_filter( array_map( es_optimizer_users_read_mail_entry( ... ), es_optimizer_users_stored( ES_SITE_OPTIMIZER_USERS_MAIL_OPTION ) ), is_bool( ... ) ) as $domain => $ok ) {
		$results[ (string) $domain ] = $ok;
	}

	return $results;
}

/**
 * Check whether a cached mail-domain check is less than a week old.
 *
 * @since 2.7.1
 * @param mixed $entry Stored entry.
 * @return bool Whether it is.
 */
function es_optimizer_users_is_fresh_mail_entry( mixed $entry ): bool {
	// A week: 7 * 86400 seconds.
	return es_optimizer_autoload_to_int( es_optimizer_users_as_array( $entry )['time'] ?? 0 ) > time() - 604800;
}

/**
 * Read one cached mail-domain check.
 *
 * @since 2.6.0
 * @param mixed $entry Stored entry.
 * @return bool|null Whether the domain can receive mail, or null when the entry is over a week old or has no answer.
 */
function es_optimizer_users_read_mail_entry( mixed $entry ): ?bool {
	$entry = es_optimizer_users_as_array( $entry );

	return is_bool( $entry['ok'] ?? null ) && es_optimizer_users_is_fresh_mail_entry( $entry ) ? $entry['ok'] : null;
}

/**
 * Check whether domains can receive mail (an MX or an A record), and cache the answers for a week.
 *
 * A name server that does not answer can hold a look-up until the web server ends the request. Each
 * answer is therefore stored before the next look-up starts, and so is the domain about to be looked up,
 * which es_optimizer_users_unchecked_domains() then puts last.
 *
 * @since 2.6.0
 * @param array<int, string>          $domains Domains to check; at most 50 are.
 * @param callable(string): bool|null $lookup  Checks one domain; DNS by default.
 * @param float                       $budget  Seconds after which no further look-up starts; the first always does.
 * @return int Domains checked.
 */
function es_optimizer_users_check_mail_domains( array $domains, ?callable $lookup = null, float $budget = ES_SITE_OPTIMIZER_USERS_MAIL_SECONDS ): int {
	$lookup ??= static fn ( string $domain ): bool => checkdnsrr( $domain . '.', 'MX' ) || checkdnsrr( $domain . '.', 'A' );
	$stored   = array_filter( es_optimizer_users_stored( ES_SITE_OPTIMIZER_USERS_MAIL_OPTION ), es_optimizer_users_is_fresh_mail_entry( ... ) );
	$ends     = microtime( true ) + $budget;
	$checked  = 0;

	foreach ( array_slice( array_values( array_unique( $domains ) ), 0, 50 ) as $domain ) {
		if ( $checked > 0 && microtime( true ) >= $ends ) {
			break;
		}

		$stored[ $domain ] = [ 'time' => time() ];
		update_option( ES_SITE_OPTIMIZER_USERS_MAIL_OPTION, $stored, false );
		$stored[ $domain ] = [
			'ok'   => $lookup( $domain ),
			'time' => time(),
		];
		++$checked;
	}

	update_option( ES_SITE_OPTIMIZER_USERS_MAIL_OPTION, $stored, false );

	return $checked;
}

/**
 * Find the mail domains of flagged users that have no fresh check yet. Those whose last look-up never finished come last.
 *
 * @since 2.6.0
 * @param array<int, array{score: int, signals: array<int, string>, domain: string}> $flagged Flagged users from the scan.
 * @return array<int, string> Domains, without the common providers and the allowed domains.
 */
function es_optimizer_users_unchecked_domains( array $flagged ): array {
	$known     = es_optimizer_users_mail_results();
	$providers = array_fill_keys( array_merge( es_optimizer_users_common_providers(), es_optimizer_users_allowed_domains() ), true );
	$domains   = [];

	foreach ( $flagged as $entry ) {
		$domain = $entry['domain'];

		if ( '' !== $domain && ! isset( $known[ $domain ] ) && ! es_optimizer_users_domain_in( $domain, $providers ) ) {
			$domains[ $domain ] = true;
		}
	}

	$tried = array_filter( es_optimizer_users_stored( ES_SITE_OPTIMIZER_USERS_MAIL_OPTION ), es_optimizer_users_is_fresh_mail_entry( ... ) );

	return array_map( strval( ... ), array_keys( array_diff_key( $domains, $tried ) + array_intersect_key( $domains, $tried ) ) );
}

/**
 * Check, just before it is changed, that a user may still be blocked, marked, or deleted.
 *
 * @since 2.6.0
 * @param int                   $user_id User ID.
 * @param string                $action  'block', 'unblock', 'real', 'unreal', or 'delete'.
 * @param array<int, true>|null $content IDs of users with content as keys, or null when the look-up failed (which counts as content).
 * @return string Empty when the change may go ahead, else the reason: 'not_user', 'current_user', 'role', 'content', 'no_permission', 'not_blocked', or 'blocked'.
 */
function es_optimizer_users_check( int $user_id, string $action, ?array $content ): string {
	$user = get_userdata( $user_id );

	return match ( true ) {
		! $user instanceof WP_User => 'not_user',
		get_current_user_id() === $user_id => 'current_user',
		in_array( $action, [ 'unblock', 'unreal' ], true ) => current_user_can( 'edit_user', $user_id ) ? '' : 'no_permission',
		! es_optimizer_users_has_listable_role( $user->caps ) => 'role',
		'delete' === $action && ! current_user_can( 'delete_user', $user_id ) => 'no_permission',
		'delete' !== $action && ! current_user_can( 'edit_user', $user_id ) => 'no_permission',
		'delete' === $action && ! es_optimizer_users_is_blocked( $user_id ) => 'not_blocked',
		'real' === $action && es_optimizer_users_is_blocked( $user_id ) => 'blocked',
		null === $content || isset( $content[ $user_id ] ) => 'content',
		default => '',
	};
}

/**
 * Block, unblock, mark, unmark, or delete users, each checked again first.
 *
 * Blocking signs the user out everywhere. Deleting goes through wp_delete_user(), so other
 * plugins' hooks run; only blocked users without content are deleted.
 *
 * @since 2.6.0
 * @param string $action 'block', 'unblock', 'real', 'unreal', or 'delete'.
 * @param mixed  $ids    User IDs as submitted.
 * @return array{changed: array<int, int>, skipped: array<string, int>} IDs changed, and the number skipped for each reason.
 */
function es_optimizer_users_apply( string $action, mixed $ids ): array {
	$result = [
		'changed' => [],
		'skipped' => [],
	];
	$names  = [];

	foreach ( array_chunk( es_optimizer_users_normalize_ids( $ids, $result ), ES_SITE_OPTIMIZER_USERS_CHECK_SIZE ) as $group ) {
		// Lifting a mark needs no look-up: it is allowed whatever the user has done since.
		$content = in_array( $action, [ 'unblock', 'unreal' ], true ) ? [] : es_optimizer_users_with_content( $group );

		foreach ( $group as $user_id ) {
			$reason = es_optimizer_users_check( $user_id, $action, $content );
			$name   = es_optimizer_users_name_for_history( $action, $user_id );

			if ( '' === $reason && ! es_optimizer_users_apply_one( $action, $user_id ) ) {
				$reason = 'failed';
			}

			if ( '' !== $reason ) {
				es_optimizer_coupons_count_skipped( $result, $reason, 1 );
				continue;
			}

			$result['changed'][] = $user_id;
			$names[]             = $name;
		}
	}

	es_optimizer_history_add( 'users_' . $action, $names );

	if ( in_array( $action, [ 'delete', 'real' ], true ) ) {
		es_optimizer_users_forget( $result['changed'] );
	}

	return $result;
}

/**
 * Get what the history keeps of an account: its ID, or its username when it is about to be deleted.
 *
 * @since 2.8.0
 * @param string $action  'block', 'unblock', 'real', 'unreal', or 'delete'.
 * @param int    $user_id User ID.
 * @return string ID or username.
 */
function es_optimizer_users_name_for_history( string $action, int $user_id ): string {
	$user = 'delete' === $action ? get_userdata( $user_id ) : false;

	return $user instanceof WP_User ? $user->user_login : (string) $user_id;
}

/**
 * Reduce submitted user IDs to distinct positive integers, at most ES_SITE_OPTIMIZER_USERS_MAX_IDS.
 *
 * @since 2.6.0
 * @param mixed                                                        $ids    User IDs as submitted.
 * @param array{changed: array<int, int>, skipped: array<string, int>} $result Result, updated with the number of invalid entries and entries over the limit.
 * @return array<int, positive-int> User IDs.
 */
function es_optimizer_users_normalize_ids( mixed $ids, array &$result ): array {
	$entries = is_array( $ids ) ? array_values( $ids ) : [];
	$valid   = array_values( array_unique( array_filter( array_map( es_optimizer_coupons_read_id( ... ), $entries ), static fn ( int $user_id ): bool => $user_id > 0 ) ) );
	$kept    = array_slice( $valid, 0, ES_SITE_OPTIMIZER_USERS_MAX_IDS );

	es_optimizer_coupons_count_skipped( $result, 'invalid', count( $entries ) - count( $kept ) );

	return $kept;
}

/**
 * Apply one change to one user, and confirm it took effect.
 *
 * @since 2.6.0
 * @SuppressWarnings("PHPMD.StaticAccess") WordPress offers a user's sessions only through WP_Session_Tokens::get_instance().
 * @param string       $action  'block', 'unblock', 'real', 'unreal', or 'delete'.
 * @param positive-int $user_id User ID.
 * @return bool Whether the change took effect.
 */
function es_optimizer_users_apply_one( string $action, int $user_id ): bool {
	switch ( $action ) {
		case 'block':
			update_user_meta( $user_id, ES_SITE_OPTIMIZER_USERS_BLOCKED_META, (string) time() );
			WP_Session_Tokens::get_instance( $user_id )->destroy_all();

			return es_optimizer_users_is_blocked( $user_id );
		case 'unblock':
			delete_user_meta( $user_id, ES_SITE_OPTIMIZER_USERS_BLOCKED_META );

			return ! es_optimizer_users_is_blocked( $user_id );
		case 'real':
			return false !== update_user_meta( $user_id, ES_SITE_OPTIMIZER_USERS_REAL_META, '1' ) || '1' === get_user_meta( $user_id, ES_SITE_OPTIMIZER_USERS_REAL_META, true );
		case 'unreal':
			return delete_user_meta( $user_id, ES_SITE_OPTIMIZER_USERS_REAL_META );
		default:
			// Every admin screen loads wp_delete_user(); elsewhere nothing is deleted.
			if ( ! function_exists( 'wp_delete_user' ) ) {
				return false;
			}

			wp_delete_user( $user_id );
			clean_user_cache( $user_id );

			return false === get_userdata( $user_id );
	}
}

/**
 * Get the IDs of users who carry a mark.
 *
 * @since 2.6.0
 * @param string $meta_key ES_SITE_OPTIMIZER_USERS_BLOCKED_META or ES_SITE_OPTIMIZER_USERS_REAL_META.
 * @return array<int, int> User IDs, newest first.
 */
function es_optimizer_users_marked( string $meta_key ): array {
	$ids = get_users(
		[
			'meta_key' => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only the plugin's own marks, read when the tab shows them.
			'fields'   => 'ID',
			'orderby'  => 'ID',
			'order'    => 'DESC',
			'number'   => 5000,
		]
	);

	return array_map( es_optimizer_autoload_to_int( ... ), $ids );
}

/**
 * Build the rows of a CSV export: one per user, never starting a cell with a formula character.
 *
 * @since 2.6.0
 * @param array<int, int>                                                            $user_ids User IDs.
 * @param array<int, array{score: int, signals: array<int, string>, domain: string}> $flagged  Flagged users from the scan.
 * @return array<int, array<int, string>> Rows, the first one the header.
 */
function es_optimizer_users_csv_rows( array $user_ids, array $flagged ): array {
	$rows = [ [ 'ID', 'Username', 'Email', 'Registered', 'Score', 'Signals', 'Blocked' ] ];

	foreach ( array_chunk( $user_ids, 500 ) as $group ) {
		// Two queries read all users of the group and their meta, instead of two per user.
		cache_users( $group );

		foreach ( $group as $user_id ) {
			$user = get_userdata( $user_id );

			if ( ! $user instanceof WP_User ) {
				continue;
			}

			$rows[] = array_map(
				es_optimizer_users_csv_cell( ... ),
				[
					(string) $user_id,
					$user->user_login,
					$user->user_email,
					$user->user_registered,
					(string) ( $flagged[ $user_id ]['score'] ?? 0 ),
					implode( ' ', $flagged[ $user_id ]['signals'] ?? [] ),
					es_optimizer_users_is_blocked( $user_id ) ? 'yes' : 'no',
				]
			);
		}
	}

	return $rows;
}

/**
 * Make a CSV cell safe to open in a spreadsheet: a cell that starts with =, +, -, @, or a tab
 * gets a leading apostrophe, so it is read as text, not as a formula.
 *
 * @since 2.6.0
 * @param string $value Cell.
 * @return string Safe cell.
 */
function es_optimizer_users_csv_cell( string $value ): string {
	return 1 === preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
}

/**
 * Check the next mail domains of flagged users, and add the "cannot receive mail" signal to the
 * users whose domain failed.
 *
 * @since 2.6.0
 * @param callable(string): bool|null $lookup Checks one domain; DNS by default.
 * @return int|null Domains checked, or null when there is no scan.
 */
function es_optimizer_users_check_next_domains( ?callable $lookup = null ): ?int {
	$scan = es_optimizer_users_get_scan();

	if ( null === $scan ) {
		return null;
	}

	$checked = es_optimizer_users_check_mail_domains( es_optimizer_users_unchecked_domains( $scan['users'] ), $lookup );
	$mail    = es_optimizer_users_mail_results();

	foreach ( $scan['users'] as $user_id => $entry ) {
		if ( false === ( $mail[ $entry['domain'] ] ?? true ) && ! in_array( 'no_mail', $entry['signals'], true ) ) {
			$entry['signals'][]        = 'no_mail';
			$entry['score']            = es_optimizer_users_score( $entry['signals'] );
			$scan['users'][ $user_id ] = $entry;
		}
	}

	update_option( ES_SITE_OPTIMIZER_USERS_SCAN_OPTION, $scan, false );

	return $checked;
}
