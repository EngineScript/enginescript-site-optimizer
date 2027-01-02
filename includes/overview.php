<?php
/**
 * The Overview, the first tab of Settings > Site Optimizer: what the tools found, and which ones have no result.
 *
 * It starts no scan. Each tool is asked only for what it has kept, or for what its own page reads each time it opens.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Get the help text of the page: what it does, its effect, and its performance.
 *
 * @since 2.8.0
 * @return array{summary: string, what: string, effect: string, performance: string} Help text.
 */
function es_optimizer_overview_get_help(): array {
	return [
		'summary'     => __( 'See what the tools of this plugin found, and which ones have no result. The settings and the tools are on the other tabs.', 'enginescript-site-optimizer' ),
		'what'        => __( 'Shows the last result of each tool that looks for problems, with a link to its page. It starts no scan: a tool without a result is listed as not checked until you run it on its own page. Most results are kept for a day. Something that needs attention is not always wrong, and the page of the tool says how to judge it. Tools that only show a list are not here.', 'enginescript-site-optimizer' ),
		'effect'      => __( 'None: it only reads, and changes nothing on your site.', 'enginescript-site-optimizer' ),
		'performance' => __( 'Visitors do not wait for it. When you open this page, it reads the kept results, the size of the autoloaded options, and the versions of the server software.', 'enginescript-site-optimizer' ),
	];
}

/**
 * Build a finding.
 *
 * @since 2.8.0
 * @param string $state 'critical', 'recommended', 'unchecked', 'good', or 'other' for a result that is neither good nor bad.
 * @param string $text  What was found.
 * @param int    $time  When the tool looked, or 0 when it was now.
 * @return array{state: string, text: string, time: int} Finding.
 */
function es_optimizer_overview_finding( string $state, string $text, int $time = 0 ): array {
	return [
		'state' => $state,
		'text'  => $text,
		'time'  => $time,
	];
}

/**
 * Write numbers with their names, such as "Changed (1), Missing (2)". What was not found is left out.
 *
 * @since 2.8.0
 * @param array<string, string> $labels Names by key, in the order to show.
 * @param array<string, int>    $counts Numbers by key.
 * @return string Text.
 */
function es_optimizer_overview_list_counts( array $labels, array $counts ): string {
	$parts = [];

	foreach ( $labels as $key => $label ) {
		if ( ( $counts[ $key ] ?? 0 ) > 0 ) {
			/* translators: 1: Heading, such as "Critical issues", 2: Number of results. */
			$parts[] = sprintf( __( '%1$s (%2$s)', 'enginescript-site-optimizer' ), $label, number_format_i18n( $counts[ $key ] ) );
		}
	}

	return implode( ', ', $parts );
}

/**
 * Get the findings of a kept scan. One that is not finished says so, beside what it has found until then.
 *
 * @since 2.8.0
 * @param array{time: int, seconds: float, files: int, folders: int, links: int, unread: int, pending: array<int, array{0: string, 1: string}>, counts: array<string, int>, found: array<array-key, array{path: string, group: string, reason: string, offset: int, size: int, modified: int, changed: int}>} $scan  Scan.
 * @param string                                                                                                                                                                                                                                                                                              $state 'critical', 'recommended', or 'good'.
 * @param array{found: string, paused: string, good: string}                                                                                                                                                                                                                                                  $texts What to say about each.
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_judge_scan( array $scan, string $state, array $texts ): array {
	$findings = 'good' === $state ? [] : [ es_optimizer_overview_finding( $state, $texts['found'], $scan['time'] ) ];

	if ( [] !== $scan['pending'] ) {
		$findings[] = es_optimizer_overview_finding( 'unchecked', $texts['paused'], $scan['time'] );
	} elseif ( [] === $findings ) {
		/* translators: %s: Number of files and folders. */
		$unread     = sprintf( _n( '%s file or folder could not be read.', '%s files or folders could not be read.', $scan['unread'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['unread'] ) );
		$findings[] = es_optimizer_overview_finding( 'good', $texts['good'] . ( $scan['unread'] > 0 ? ' ' . $unread : '' ), $scan['time'] );
	}

	return $findings;
}

/**
 * Get what the scan of the uploads folder found.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_find_uploads(): array {
	$scan = es_optimizer_uploads_get_scan();

	if ( null === $scan ) {
		$problem = es_optimizer_uploads_problem_message( es_optimizer_uploads_folder()['problem'] );

		return [ es_optimizer_overview_finding( 'unchecked', '' === $problem ? __( 'The uploads folder was not scanned in the last day.', 'enginescript-site-optimizer' ) : $problem ) ];
	}

	$total = array_sum( $scan['counts'] );
	$state = match ( true ) {
		( $scan['counts']['server'] ?? 0 ) + ( $scan['counts']['hidden'] ?? 0 ) > 0 => 'critical',
		$total > 0 => 'recommended',
		default => 'good',
	};

	return es_optimizer_overview_judge_scan(
		$scan,
		$state,
		[
			/* translators: 1: Number of files, 2: The lists they are on, each with a number. */
			'found'  => sprintf( _n( '%1$s file in the uploads folder needs a look: %2$s.', '%1$s files in the uploads folder need a look: %2$s.', $total, 'enginescript-site-optimizer' ), number_format_i18n( $total ), es_optimizer_overview_list_counts( array_map( static fn ( array $group ): string => $group['label'], es_optimizer_uploads_groups() ), $scan['counts'] ) ),
			'paused' => __( 'The scan of the uploads folder is not finished.', 'enginescript-site-optimizer' ),
			'good'   => __( 'No suspicious file was found in the uploads folder.', 'enginescript-site-optimizer' ),
		]
	);
}

/**
 * Get what the check of the WordPress files found.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_find_core_files(): array {
	$scan = es_optimizer_core_get_scan();

	if ( null === $scan ) {
		return [ es_optimizer_overview_finding( 'unchecked', __( 'The files of this version of WordPress have not been checked yet.', 'enginescript-site-optimizer' ) ) ];
	}

	$wrong = es_optimizer_core_count_wrong( $scan );
	$total = array_sum( $wrong );

	return es_optimizer_overview_judge_scan(
		$scan,
		es_optimizer_core_judge_scan( $scan ),
		[
			/* translators: 1: Number of files, 2: The lists they are on, each with a number. */
			'found'  => sprintf( _n( '%1$s file in the folders of WordPress needs a look: %2$s.', '%1$s files in the folders of WordPress need a look: %2$s.', $total, 'enginescript-site-optimizer' ), number_format_i18n( $total ), es_optimizer_overview_list_counts( array_map( static fn ( array $group ): string => $group['label'], es_optimizer_core_groups() ), $wrong ) ),
			'paused' => __( 'The check of the WordPress files is not finished.', 'enginescript-site-optimizer' ),
			'good'   => __( 'The files of WordPress are the official ones.', 'enginescript-site-optimizer' ),
		]
	);
}

/**
 * Get what the check for exposed files found.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_find_exposed(): array {
	$scan = es_optimizer_exposed_get_scan();

	if ( null === $scan ) {
		return [ es_optimizer_overview_finding( 'unchecked', __( 'This site has not been checked for exposed files yet.', 'enginescript-site-optimizer' ) ) ];
	}

	$wrong = array_diff_key( $scan['counts'], [ 'closed' => 0 ] );
	$total = array_sum( $wrong );

	return es_optimizer_overview_judge_scan(
		$scan,
		es_optimizer_exposed_judge_scan( $scan ),
		[
			/* translators: 1: Number of files, 2: The lists they are on, each with a number. */
			'found'  => sprintf( _n( '%1$s private file in the folders of this site needs a look: %2$s.', '%1$s private files in the folders of this site need a look: %2$s.', $total, 'enginescript-site-optimizer' ), number_format_i18n( $total ), es_optimizer_overview_list_counts( array_map( static fn ( array $group ): string => $group['label'], es_optimizer_exposed_groups() ), $wrong ) ),
			'paused' => __( 'The check for exposed files is not finished.', 'enginescript-site-optimizer' ),
			'good'   => __( 'No private file is known to be public.', 'enginescript-site-optimizer' ),
		]
	);
}

/**
 * Name the server software whose support has ended or ends soon.
 *
 * @since 2.8.0
 * @param array<string, array{product: string, label: string, version: string, packaged: bool, state: string, active: string, end: string, paid: string}> $checked Software from es_optimizer_support_check().
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_judge_software( array $checked ): array {
	$names = [
		'ended' => [],
		'soon'  => [],
	];

	foreach ( $checked as $software ) {
		$name = $software['label'] . ' ' . $software['version'];

		$names[ $software['state'] ][] = '' === $software['end'] ? $name : $name . ' (' . $software['end'] . ')';
	}

	$findings = [];

	if ( [] !== $names['ended'] ) {
		/* translators: %s: Names and versions of programs, each with a date, separated by commas. */
		$findings[] = es_optimizer_overview_finding( 'critical', sprintf( __( 'The makers of this server software have ended its support: %s.', 'enginescript-site-optimizer' ), implode( ', ', $names['ended'] ) ) );
	}

	if ( [] !== $names['soon'] ) {
		/* translators: %s: Names and versions of programs, each with a date, separated by commas. */
		$findings[] = es_optimizer_overview_finding( 'recommended', sprintf( __( 'The support of this server software ends soon: %s.', 'enginescript-site-optimizer' ), implode( ', ', $names['soon'] ) ) );
	}

	return [] !== $findings ? $findings : [ es_optimizer_overview_finding( 'good', __( 'No server software is known to be without support, or to lose it soon.', 'enginescript-site-optimizer' ) ) ];
}

/**
 * Get what the tests of Site Health and WooCommerce found when they last ran on the page of this plugin.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_find_checks(): array {
	$checks = es_optimizer_support_get_checks();

	if ( null === $checks ) {
		return [ es_optimizer_overview_finding( 'unchecked', __( 'The health checks have not run in the last day.', 'enginescript-site-optimizer' ) ) ];
	}

	$counts = array_count_values( array_column( $checks['results'], 'status' ) );
	$wrong  = array_intersect_key( es_optimizer_support_result_headings(), array_flip( [ 'critical', 'recommended' ] ) );
	$found  = es_optimizer_overview_list_counts( $wrong, $counts );

	return [
		'' === $found
			? es_optimizer_overview_finding( 'good', __( 'The health checks found no problem.', 'enginescript-site-optimizer' ), $checks['time'] )
			/* translators: %s: Kinds of results, each with a number. */
			: es_optimizer_overview_finding( isset( $counts['critical'] ) ? 'critical' : 'recommended', sprintf( __( 'The health checks found: %s.', 'enginescript-site-optimizer' ), $found ), $checks['time'] ),
	];
}

/**
 * Get what the check of the plugins found.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_find_plugins(): array {
	$result = es_optimizer_plugins_get_result();

	if ( null === $result ) {
		return [ es_optimizer_overview_finding( 'unchecked', __( 'The plugins were not checked in the last 30 days.', 'enginescript-site-optimizer' ) ) ];
	}

	$listed   = es_optimizer_plugins_get_listed( $result['plugins'] );
	$new      = count( es_optimizer_plugins_pick( $result['plugins'], 'new' ) );
	$findings = [
		[] === $listed
			? es_optimizer_overview_finding( 'good', __( 'No plugin is known to be closed or abandoned.', 'enginescript-site-optimizer' ), $result['time'] )
			: es_optimizer_overview_finding( es_optimizer_plugins_judge_listed( $listed ), __( 'Some plugins are closed or abandoned.', 'enginescript-site-optimizer' ) . ' ' . es_optimizer_plugins_count_listed( $listed ), $result['time'] ),
	];

	if ( $new > 0 ) {
		/* translators: %s: Number of plugins. */
		$findings[] = es_optimizer_overview_finding( 'unchecked', sprintf( _n( '%s plugin was added or updated after the last check of the plugins.', '%s plugins were added or updated after the last check of the plugins.', $new, 'enginescript-site-optimizer' ), number_format_i18n( $new ) ), $result['time'] );
	}

	return $findings;
}

/**
 * Get what the scan of the accounts found.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_find_users(): array {
	$scan = es_optimizer_users_get_scan();

	if ( null === $scan ) {
		return [ es_optimizer_overview_finding( 'unchecked', __( 'The users have not been scanned yet.', 'enginescript-site-optimizer' ) ) ];
	}

	$flagged = count( $scan['users'] );

	return [
		0 === $flagged
			? es_optimizer_overview_finding( 'good', __( 'No account looks like a bot.', 'enginescript-site-optimizer' ), $scan['time'] )
			/* translators: %s: Number of accounts. */
			: es_optimizer_overview_finding( 'recommended', sprintf( _n( '%s account has signs of a bot.', '%s accounts have signs of a bot.', $flagged, 'enginescript-site-optimizer' ), number_format_i18n( $flagged ) ), $scan['time'] ),
	];
}

/**
 * Judge the size of the autoloaded options, as Site Health does.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_find_autoload(): array {
	$summary = es_optimizer_autoload_get_summary();

	if ( 0 === $summary['count'] ) {
		return [ es_optimizer_overview_finding( 'unchecked', __( 'The size of the autoloaded options could not be read.', 'enginescript-site-optimizer' ) ) ];
	}

	$large = $summary['bytes'] >= ES_SITE_OPTIMIZER_AUTOLOAD_HEALTH_LIMIT;
	$text  = $large
		/* translators: 1: Size such as "1.2 MB", 2: Site Health's limit such as "781.3 KB". */
		? __( 'The options that load on every page are large: %1$s. Site Health warns from %2$s.', 'enginescript-site-optimizer' )
		/* translators: 1: Size such as "412 KB", 2: Site Health's limit such as "781.3 KB". */
		: __( 'The options that load on every page take %1$s. Site Health warns from %2$s.', 'enginescript-site-optimizer' );

	return [ es_optimizer_overview_finding( $large ? 'recommended' : 'good', sprintf( $text, es_optimizer_autoload_format_bytes( $summary['bytes'] ), es_optimizer_autoload_format_bytes( ES_SITE_OPTIMIZER_AUTOLOAD_HEALTH_LIMIT ) ) ) ];
}

/**
 * Get which post types have a kept scan of their meta. Such a scan shows what is there, and judges nothing.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_find_post_meta(): array {
	$scans = array_intersect_key( es_optimizer_support_to_arrays( es_optimizer_meta_kept_scans() ), es_optimizer_meta_post_types() );
	$types = array_intersect_key( es_optimizer_meta_post_types(), $scans );

	if ( [] === $types ) {
		return [ es_optimizer_overview_finding( 'unchecked', __( 'No post type was scanned in the last day.', 'enginescript-site-optimizer' ) ) ];
	}

	/* translators: %s: Names of post types, such as "Posts, Products". */
	return [ es_optimizer_overview_finding( 'other', sprintf( __( 'The meta of these post types was scanned: %s.', 'enginescript-site-optimizer' ), implode( ', ', $types ) ), max( [ 0, ...array_map( es_optimizer_autoload_to_int( ... ), array_column( $scans, 'time' ) ) ] ) ) ];
}

/**
 * Get the state of the removal of all matching coupons, if there is one.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings; none without such a removal.
 */
function es_optimizer_overview_find_coupons(): array {
	$job = es_optimizer_coupons_get_job();

	if ( null === $job ) {
		return [];
	}

	$running = 'running' === $job['state'];
	$stuck   = $running && $job['failures'] >= ES_SITE_OPTIMIZER_COUPONS_MAX_FAILURES;
	$text    = match ( true ) {
		/* translators: 1: Number of coupons handled, 2: Number of coupons matching at the start. */
		$stuck => __( 'The removal of coupons stopped after %1$s of %2$s, because the database could not be read.', 'enginescript-site-optimizer' ),
		/* translators: 1: Number of coupons handled, 2: Number of coupons matching at the start. */
		$running => __( 'Coupons are being removed: %1$s of %2$s so far.', 'enginescript-site-optimizer' ),
		/* translators: 1: Number of coupons handled, 2: Number of coupons matching at the start. */
		default => __( 'The last removal of coupons is over: %1$s of %2$s were removed.', 'enginescript-site-optimizer' ),
	};

	return [ es_optimizer_overview_finding( $stuck ? 'recommended' : 'other', sprintf( $text, number_format_i18n( $job['done'] ), number_format_i18n( $job['total'] ) ) ) ];
}

/**
 * Get what the check for left-behind shortcodes and blocks found.
 *
 * Blocks that still show their contents, and names that are not certain, do not need attention.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_find_content(): array {
	$scan = es_optimizer_content_get_scan();

	if ( null === $scan ) {
		return [ es_optimizer_overview_finding( 'unchecked', __( 'The content has not been checked for left-behind shortcodes and blocks yet.', 'enginescript-site-optimizer' ) ) ];
	}

	if ( 'done' !== $scan['step'] ) {
		return [ es_optimizer_overview_finding( 'unchecked', __( 'The check for left-behind shortcodes and blocks is not finished.', 'enginescript-site-optimizer' ), $scan['time'] ) ];
	}

	$sources  = es_optimizer_content_get_sources();
	$labels   = array_map( static fn ( array $group ): string => $group['label'], es_optimizer_content_groups() );
	$counts   = array_map( count( ... ), es_optimizer_content_get_lists( $scan['names'], $sources ) );
	$wrong    = $counts['text'] + $counts['missing'];
	$findings = [];

	if ( $wrong > 0 ) {
		/* translators: 1: Number of shortcodes and blocks, 2: The lists they are on, each with a number. */
		$findings[] = es_optimizer_overview_finding( 'recommended', sprintf( _n( '%1$s left-behind shortcode or block needs a look: %2$s.', '%1$s left-behind shortcodes or blocks need a look: %2$s.', $wrong, 'enginescript-site-optimizer' ), number_format_i18n( $wrong ), es_optimizer_overview_list_counts( $labels, array_intersect_key( $counts, array_flip( [ 'text', 'missing' ] ) ) ) ), $scan['time'] );
	}

	if ( es_optimizer_content_get_signature( $sources ) !== $scan['signature'] ) {
		$findings[] = es_optimizer_overview_finding( 'unchecked', __( 'Plugins or themes have changed since the content was checked.', 'enginescript-site-optimizer' ), $scan['time'] );
	} elseif ( [] === $findings ) {
		$findings[] = es_optimizer_overview_finding( 'good', __( 'No left-behind shortcode or block needs attention.', 'enginescript-site-optimizer' ), $scan['time'] );
	}

	return $findings;
}

/**
 * Get what the check for large images found.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_find_images(): array {
	$scan = es_optimizer_images_get_scan();

	if ( null === $scan ) {
		return [ es_optimizer_overview_finding( 'unchecked', __( 'The Media Library has not been checked for large images yet.', 'enginescript-site-optimizer' ) ) ];
	}

	if ( ! $scan['is_done'] ) {
		return [ es_optimizer_overview_finding( 'unchecked', __( 'The check for large images is not finished.', 'enginescript-site-optimizer' ), $scan['time'] ) ];
	}

	if ( 0 === $scan['count'] ) {
		return [ es_optimizer_overview_finding( 'good', __( 'No image is much larger than it should be.', 'enginescript-site-optimizer' ), $scan['time'] ) ];
	}

	/* translators: 1: Number of images, 2: Size such as "4.2 MB". */
	return [ es_optimizer_overview_finding( 'recommended', sprintf( _n( '%1$s image is much larger than it should be. A smaller version could save about %2$s.', '%1$s images are much larger than they should be. Smaller versions could save about %2$s in all.', $scan['count'], 'enginescript-site-optimizer' ), number_format_i18n( $scan['count'] ), es_optimizer_autoload_format_bytes( $scan['saving'] ) ), $scan['time'] ) ];
}

/**
 * Get what the check for missing files found.
 *
 * @since 2.8.0
 * @return array<int, array{state: string, text: string, time: int}> Findings.
 */
function es_optimizer_overview_find_missing(): array {
	$scan = es_optimizer_missing_get_scan();

	return [
		match ( true ) {
			null === $scan => es_optimizer_overview_finding( 'unchecked', __( 'The Media Library has not been checked for missing files yet.', 'enginescript-site-optimizer' ) ),
			! $scan['is_done'] => es_optimizer_overview_finding( 'unchecked', __( 'The check for missing files is not finished.', 'enginescript-site-optimizer' ), $scan['time'] ),
			default => es_optimizer_overview_finding( $scan['files'] + $scan['sizes'] > 0 ? 'recommended' : 'good', es_optimizer_missing_describe_counts( $scan ), $scan['time'] ),
		},
	];
}

/**
 * Ask the tools that this person has on this site, the ones about security first.
 *
 * @since 2.8.0
 * @param array<string, array<string, mixed>> $pages Pages that apply to this site, by page key.
 * @return array<int, array{page: string, state: string, text: string, time: int}> Findings, each with the key of its page.
 */
function es_optimizer_overview_get_findings( array $pages ): array {
	$tools    = [
		'corefiles' => [ es_optimizer_overview_find_core_files( ... ) ],
		'uploads'   => [ es_optimizer_overview_find_uploads( ... ) ],
		'exposed'   => [ es_optimizer_overview_find_exposed( ... ) ],
		'support'   => [ static fn (): array => es_optimizer_overview_judge_software( es_optimizer_support_check( time() )['software'] ), es_optimizer_overview_find_plugins( ... ), es_optimizer_overview_find_checks( ... ) ],
		'users'     => [ es_optimizer_overview_find_users( ... ) ],
		'autoload'  => [ es_optimizer_overview_find_autoload( ... ) ],
		'postmeta'  => [ es_optimizer_overview_find_post_meta( ... ) ],
		'content'   => [ es_optimizer_overview_find_content( ... ) ],
		'images'    => [ es_optimizer_overview_find_images( ... ) ],
		'missing'   => [ es_optimizer_overview_find_missing( ... ) ],
		'coupons'   => [ es_optimizer_overview_find_coupons( ... ) ],
	];
	$findings = [];

	foreach ( array_intersect_key( $tools, $pages ) as $page => $finders ) {
		foreach ( array_merge( ...array_map( static fn ( Closure $find ): array => $find(), $finders ) ) as $finding ) {
			$findings[] = [ 'page' => $page ] + $finding;
		}
	}

	return $findings;
}

/**
 * Get the groups of the page: their headings, and the states of the findings in them, the serious ones first.
 *
 * @since 2.8.0
 * @return array<int, array{heading: string, states: array<int, string>}> Groups.
 */
function es_optimizer_overview_groups(): array {
	return [
		[
			'heading' => __( 'Needs attention', 'enginescript-site-optimizer' ),
			'states'  => [ 'critical', 'recommended' ],
		],
		[
			'heading' => __( 'Not checked', 'enginescript-site-optimizer' ),
			'states'  => [ 'unchecked' ],
		],
		[
			'heading' => __( 'No problems found', 'enginescript-site-optimizer' ),
			'states'  => [ 'good' ],
		],
		[
			'heading' => __( 'Other results', 'enginescript-site-optimizer' ),
			'states'  => [ 'other' ],
		],
	];
}

/**
 * Render the Overview.
 *
 * The settings page checks the capability before it prints any page.
 *
 * @since 2.8.0
 */
function es_optimizer_overview_render_tab(): void {
	$pages    = es_optimizer_get_settings_pages();
	$findings = es_optimizer_overview_get_findings( $pages );

	es_optimizer_render_tab_help( __( 'Overview', 'enginescript-site-optimizer' ), es_optimizer_overview_get_help() );

	if ( [] === array_intersect( [ 'critical', 'recommended' ], array_column( $findings, 'state' ) ) ) {
		echo '<p>' . esc_html__( 'The tools that have a result found nothing that needs attention.', 'enginescript-site-optimizer' ) . '</p>';
	}

	foreach ( es_optimizer_overview_groups() as $group ) {
		$found = [];

		foreach ( $group['states'] as $state ) {
			array_push( $found, ...array_filter( $findings, static fn ( array $finding ): bool => $finding['state'] === $state ) );
		}

		if ( [] === $found ) {
			continue;
		}

		/* translators: 1: Heading, such as "Critical issues", 2: Number of results. */
		echo '<h3>' . esc_html( sprintf( __( '%1$s (%2$s)', 'enginescript-site-optimizer' ), $group['heading'], number_format_i18n( count( $found ) ) ) ) . '</h3><ul class="ul-disc es-optimizer-overview">';

		foreach ( $found as $finding ) {
			es_optimizer_overview_render_finding( $finding, $pages[ $finding['page'] ]['url'], $pages[ $finding['page'] ]['label'] );
		}

		echo '</ul>';
	}
}

/**
 * Print a finding below the link to its tool.
 *
 * @since 2.8.0
 * @param array{page: string, state: string, text: string, time: int} $finding Finding.
 * @param string                                                      $url     Address of the tool.
 * @param string                                                      $label   Name of the tool.
 */
function es_optimizer_overview_render_finding( array $finding, string $url, string $label ): void {
	/* translators: %s: Date and time. */
	$checked = $finding['time'] > 0 ? ' ' . sprintf( __( 'Checked %s.', 'enginescript-site-optimizer' ), es_optimizer_autoload_format_time( $finding['time'] ) ) : '';

	printf( '<li><a href="%1$s"><strong>%2$s</strong></a><br>%3$s</li>', esc_url( $url ), esc_html( $label ), esc_html( $finding['text'] . $checked ) );
}
