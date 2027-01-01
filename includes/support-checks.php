<?php
/**
 * The checks that WordPress's Site Health and WooCommerce's status report have, run together and kept for the page.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Transient that keeps the results.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_SUPPORT_CHECKS_TRANSIENT = 'es_optimizer_support_checks';

/**
 * How long the results are kept: a day.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_SUPPORT_KEEP_SECONDS = 86400;

/**
 * Seconds after which no further check is started. One check can wait several seconds for an answer.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_SUPPORT_CHECK_SECONDS = 20.0;

/**
 * Run the checks of WordPress and of WooCommerce, and keep the results for a day.
 *
 * @since 2.8.0
 * @return bool Whether the results were kept.
 */
function es_optimizer_support_run_checks(): bool {
	$results = array_merge( es_optimizer_support_run_site_health(), es_optimizer_support_run_woocommerce() );

	return set_transient(
		ES_SITE_OPTIMIZER_SUPPORT_CHECKS_TRANSIENT,
		[
			'time'    => time(),
			'results' => $results,
		],
		ES_SITE_OPTIMIZER_SUPPORT_KEEP_SECONDS
	);
}

/**
 * Describe the result of a check.
 *
 * @since 2.8.0
 * @param string $source 'site_health' or 'woocommerce'.
 * @param string $status 'critical', 'recommended', 'good', or 'not_run'.
 * @param string $label  What was found, as text.
 * @param string $text   Explanation, which may have links and paragraphs.
 * @return array{source: string, status: string, label: string, text: string} Result.
 */
function es_optimizer_support_result( string $source, string $status, string $label, string $text = '' ): array {
	return [
		'source' => $source,
		'status' => in_array( $status, [ 'critical', 'recommended', 'good' ], true ) ? $status : 'not_run',
		'label'  => sanitize_text_field( $label ),
		'text'   => wp_kses_post( $text ),
	];
}

/**
 * Run the tests of the Site Health screen, with the ones that other plugins add.
 *
 * WordPress runs them the same way once a week, but keeps only how many passed.
 *
 * @since 2.8.0
 * @param float $seconds Seconds after which no further test is started.
 * @return array<int, array{source: string, status: string, label: string, text: string}> Results.
 */
function es_optimizer_support_run_site_health( float $seconds = ES_SITE_OPTIMIZER_SUPPORT_CHECK_SECONDS ): array {
	$start   = microtime( true );
	$results = [];

	foreach ( es_optimizer_support_site_health_tests() as $test ) {
		$results[] = null === $test['run'] || microtime( true ) >= $start + $seconds
			? es_optimizer_support_result( 'site_health', 'not_run', $test['label'] )
			: es_optimizer_support_run_test( $test['label'], $test['run'] );
	}

	return $results;
}

/**
 * List the tests of the Site Health screen: the quick ones first, then the ones that wait for an answer from a server.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.StaticAccess") WordPress offers its tests only this way.
 * @return array<int, array{label: string, run: Closure|null}> Name and function of each test; no function when only the Site Health screen can run it.
 */
function es_optimizer_support_site_health_tests(): array {
	$health = WP_Site_Health::get_instance();
	$groups = es_optimizer_support_to_arrays( WP_Site_Health::get_tests() );
	$list   = [];

	// The page shows the results of these two tests of the plugin above the others.
	unset( $groups['direct']['es_optimizer_software'], $groups['direct']['es_optimizer_plugins'] );

	foreach ( [
		'direct' => 'test',
		'async'  => 'async_direct_test',
	] as $group => $field ) {
		foreach ( es_optimizer_support_to_arrays( $groups[ $group ] ?? [] ) as $key => $test ) {
			$list[] = [
				'label' => es_optimizer_autoload_to_string( $test['label'] ?? $key ),
				'run'   => es_optimizer_support_find_test( $health, $test[ $field ] ?? null ),
			];
		}
	}

	return $list;
}

/**
 * Find the function that runs a test. Site Health's own tests are given by the ends of the names of its methods.
 *
 * @since 2.8.0
 * @param object|null $health Object of the Site Health screen.
 * @param mixed       $test   End of a method's name, or a function.
 * @return Closure|null Function, or null when there is none.
 */
function es_optimizer_support_find_test( ?object $health, mixed $test ): ?Closure {
	$method = is_string( $test ) ? [ $health, 'get_test_' . $test ] : null;

	return match ( true ) {
		is_callable( $method ) => $method( ... ),
		is_callable( $test ) => $test( ... ),
		default => null,
	};
}

/**
 * Run one test of the Site Health screen.
 *
 * @since 2.8.0
 * @param string  $label Name of the test.
 * @param Closure $test  Test.
 * @return array{source: string, status: string, label: string, text: string} Result.
 */
function es_optimizer_support_run_test( string $label, Closure $test ): array {
	try {
		// The filter is WordPress's own, for the result of each test on its screen.
		$result = es_optimizer_support_to_array( apply_filters( 'site_status_test_result', $test() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress applies it to every test it runs.
	} catch ( Throwable ) {
		// A test of another plugin can fail; the others still run.
		$result = [];
	}

	return es_optimizer_support_result(
		'site_health',
		es_optimizer_autoload_to_string( $result['status'] ?? '' ),
		es_optimizer_autoload_to_string( $result['label'] ?? $label ),
		es_optimizer_autoload_to_string( $result['description'] ?? '' ) . es_optimizer_autoload_to_string( $result['actions'] ?? '' )
	);
}

/**
 * Read the data of WooCommerce's status report, and judge it by the rules that its page has.
 *
 * What Site Health tests too is left out: the extensions and the time zone of PHP, hidden errors, and HTTP requests.
 * Only these fields are asked for: WooCommerce contacts PayPal and WooCommerce.com when it is asked for all of them.
 *
 * @since 2.8.0
 * @SuppressWarnings("PHPMD.StaticAccess") WooCommerce and WordPress offer these only as static methods.
 * @psalm-suppress InvalidArgument The request is of the class that WordPress's function expects; only their descriptions differ.
 * @return array<int, array{source: string, status: string, label: string, text: string}> Results; none without WooCommerce.
 */
function es_optimizer_support_run_woocommerce(): array {
	if ( ! class_exists( 'WC_Install' ) ) {
		return [];
	}

	$request = new WP_REST_Request( 'GET', '/wc/v3/system_status' );
	$request->set_param( '_fields', 'environment.log_directory_writable,environment.wp_memory_limit,database,security,pages' );
	$response = rest_do_request( $request );
	$data     = es_optimizer_support_to_array( $response->get_data() );

	if ( $response->is_error() || [] === $data ) {
		return [ es_optimizer_support_result( 'woocommerce', 'not_run', __( 'The status data of WooCommerce', 'enginescript-site-optimizer' ) ) ];
	}

	$part  = static fn ( string $name ): array => es_optimizer_support_to_array( $data[ $name ] ?? [] );
	$tests = es_optimizer_support_to_arrays( WP_Site_Health::get_tests() )['direct'] ?? [];

	// Newer versions of WooCommerce add these two to Site Health themselves.
	$security = isset( $tests['woocommerce_secure_connection'] ) ? [] : $part( 'security' );
	$database = isset( $tests['woocommerce_database_tables'] ) ? [] : $part( 'database' );

	return array_merge(
		es_optimizer_support_judge_woocommerce_server( $part( 'environment' ), $security ),
		es_optimizer_support_judge_woocommerce_database( $database, WC_Install::needs_db_update() ),
		es_optimizer_support_judge_woocommerce_pages( $part( 'pages' ) )
	);
}

/**
 * Judge what WooCommerce says about the server.
 *
 * A field that is not in the answer, as in another version of WooCommerce, is not judged.
 *
 * @since 2.8.0
 * @param array<array-key, mixed> $environment Fields about the server.
 * @param array<array-key, mixed> $security    Fields about security.
 * @return array<int, array{source: string, status: string, label: string, text: string}> Results.
 */
function es_optimizer_support_judge_woocommerce_server( array $environment, array $security ): array {
	// WooCommerce recommends 64 MB.
	$memory = isset( $environment['wp_memory_limit'] ) ? es_optimizer_autoload_to_int( $environment['wp_memory_limit'] ) >= 67108864 : null;

	return es_optimizer_support_judge_all(
		[
			[ $security['secure_connection'] ?? null, __( 'The store uses HTTPS', 'enginescript-site-optimizer' ), __( 'The store does not use HTTPS', 'enginescript-site-optimizer' ), 'critical' ],
			[ $environment['log_directory_writable'] ?? null, __( 'WooCommerce can write its logs', 'enginescript-site-optimizer' ), __( 'WooCommerce cannot write its logs', 'enginescript-site-optimizer' ), 'recommended' ],
			[ $memory, __( 'PHP may use 64 MB of memory or more', 'enginescript-site-optimizer' ), __( 'PHP may use less than 64 MB of memory, which WooCommerce recommends', 'enginescript-site-optimizer' ), 'recommended' ],
		]
	);
}

/**
 * Turn a list of checks into results.
 *
 * @since 2.8.0
 * @param array<int, array{0: mixed, 1: string, 2: string, 3: string}> $checks For each check: whether it passed, or null when that is not known; what to say when it passed; what to say when it failed; and how serious that is.
 * @return array<int, array{source: string, status: string, label: string, text: string}> Results of the checks that are known.
 */
function es_optimizer_support_judge_all( array $checks ): array {
	$results = [];

	foreach ( $checks as $check ) {
		if ( is_bool( $check[0] ) ) {
			$results[] = es_optimizer_support_result( 'woocommerce', $check[0] ? 'good' : $check[3], $check[0] ? $check[1] : $check[2] );
		}
	}

	return $results;
}

/**
 * Judge what WooCommerce says about its database.
 *
 * @since 2.8.0
 * @param array<array-key, mixed> $database Fields about the database.
 * @param bool                    $outdated Whether WooCommerce wants to update its data.
 * @return array<int, array{source: string, status: string, label: string, text: string}> Results.
 */
function es_optimizer_support_judge_woocommerce_database( array $database, bool $outdated ): array {
	$tables  = es_optimizer_support_to_arrays( $database['database_tables'] ?? [] )['woocommerce'] ?? [];
	$missing = array_keys( $tables, false, true );

	return es_optimizer_support_judge_all(
		[
			[ ! $outdated, __( 'The data of WooCommerce is up to date', 'enginescript-site-optimizer' ), __( 'The data of WooCommerce needs its database update', 'enginescript-site-optimizer' ), 'critical' ],
			[
				[] === $tables ? null : [] === $missing,
				__( 'WooCommerce has all its database tables', 'enginescript-site-optimizer' ),
				/* translators: %s: Names of database tables. */
				sprintf( __( 'WooCommerce lacks these database tables: %s', 'enginescript-site-optimizer' ), implode( ', ', $missing ) ),
				'critical',
			],
		]
	);
}

/**
 * Judge what WooCommerce says about its pages.
 *
 * @since 2.8.0
 * @param array<array-key, mixed> $pages Pages, the shop first.
 * @return array<int, array{source: string, status: string, label: string, text: string}> Results.
 */
function es_optimizer_support_judge_woocommerce_pages( array $pages ): array {
	$checks = [];

	foreach ( array_values( es_optimizer_support_to_arrays( $pages ) ) as $index => $page ) {
		$any   = static fn ( string ...$fields ): bool => in_array( true, array_intersect_key( $page, array_flip( $fields ) ), true );
		$name  = es_optimizer_autoload_to_string( $page['page_name'] ?? '' );
		$needs = $any( 'shortcode_required', 'block_required' );

		// Only the shop and the terms need no shortcode or block, and a store may do without a page for its terms.
		if ( $index > 0 && ! $needs && ! $any( 'page_set' ) ) {
			continue;
		}

		$checks[] = [
			$any( 'page_exists' ) && $any( 'page_visible' ) && ( ! $needs || $any( 'shortcode_present', 'block_present' ) ),
			/* translators: %s: Name of a page of the shop, such as Checkout. */
			sprintf( __( 'The page "%s" is set up', 'enginescript-site-optimizer' ), $name ),
			/* translators: %s: Name of a page of the shop, such as Checkout. */
			sprintf( __( 'The page "%s" is not chosen, not published, or lacks its WooCommerce block or shortcode', 'enginescript-site-optimizer' ), $name ),
			'recommended',
		];
	}

	return es_optimizer_support_judge_all( $checks );
}

/**
 * Read the results that are kept.
 *
 * @since 2.8.0
 * @return array{time: int, results: array<int, array{source: string, status: string, label: string, text: string}>}|null Time and results, or null when none are kept.
 */
function es_optimizer_support_get_checks(): ?array {
	$kept = es_optimizer_support_to_array( get_transient( ES_SITE_OPTIMIZER_SUPPORT_CHECKS_TRANSIENT ) );

	if ( ! is_array( $kept['results'] ?? null ) ) {
		return null;
	}

	$text = static fn ( array $result, string $field ): string => es_optimizer_autoload_to_string( $result[ $field ] ?? '' );

	return [
		'time'    => es_optimizer_autoload_to_int( $kept['time'] ?? 0 ),
		'results' => array_values( array_map( static fn ( array $result ): array => es_optimizer_support_result( $text( $result, 'source' ), $text( $result, 'status' ), $text( $result, 'label' ), $text( $result, 'text' ) ), es_optimizer_support_to_arrays( $kept['results'] ) ) ),
	];
}
