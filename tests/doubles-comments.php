<?php
/**
 * WordPress doubles for the setting that turns off comments, loaded by the unit bootstrap.
 *
 * A test sets 'the_id', 'comment_feed', 'singular' (the post type of the page that is shown), 'queried_id', and
 * 'comments' (comments by ID) in $GLOBALS['es_optimizer_test'], and reads 'gone' (menus and boxes that were removed).
 * They do not establish native behavior; the integration and end-to-end tests run against real WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

/**
 * A comment.
 */
final class WP_Comment {
	/**
	 * Create a comment.
	 *
	 * @param string $comment_type    Type.
	 * @param string $comment_post_ID Post ID, as text like in WordPress.
	 */
	public function __construct( public string $comment_type = 'comment', public string $comment_post_ID = '0' ) {
	}
}

/**
 * A query for comments.
 */
final class WP_Comment_Query {
	/**
	 * Create a query.
	 *
	 * @param array<string, mixed> $query_vars What it asks for.
	 */
	public function __construct( public array $query_vars = array() ) {
		$this->query_vars += array( 'count' => false, 'type' => '', 'type__in' => '', 'post_type' => '', 'post_id' => 0, 'post__in' => '', 'comment__in' => '', 'number' => '' );
	}
}

/**
 * The widget with the latest comments.
 */
final class WP_Widget_Recent_Comments {
}

/**
 * A block that is shown.
 */
final class WP_Block {
	/**
	 * Create a block.
	 *
	 * @param array<string, mixed> $context What the blocks around it tell it.
	 */
	public function __construct( public array $context = array() ) {
	}
}

/**
 * The toolbar.
 */
final class WP_Admin_Bar {
	/**
	 * Items that were removed.
	 *
	 * @var array<int, string>
	 */
	public array $removed = array();

	/**
	 * Remove an item.
	 *
	 * @param string $id ID.
	 * @return void
	 */
	public function remove_node( string $id ): void {
		$this->removed[] = $id;
	}
}

$es_optimizer_test_comments_doubles = array(
	'get_the_ID'            => static fn (): int|false => $GLOBALS['es_optimizer_test']['the_id'] ?? false,
	'is_comment_feed'       => static fn (): bool => $GLOBALS['es_optimizer_test']['comment_feed'] ?? false,
	'is_singular'           => static function ( string|array $types = '' ): bool {
		$shown = $GLOBALS['es_optimizer_test']['singular'] ?? '';

		return '' !== $shown && ( '' === $types || in_array( $shown, (array) $types, true ) );
	},
	'get_queried_object_id' => static fn (): int => $GLOBALS['es_optimizer_test']['queried_id'] ?? 0,
	'get_comment'           => static fn ( int $comment_id ): ?WP_Comment => $GLOBALS['es_optimizer_test']['comments'][ $comment_id ] ?? null,
	'remove_menu_page'      => static function ( string $slug ): void {
		$GLOBALS['es_optimizer_test']['gone'][] = $slug;
	},
	'remove_meta_box'       => static function ( string $box, string $screen, string $context ): void {
		$GLOBALS['es_optimizer_test']['gone'][] = "$box $screen $context";
	},
);

foreach ( $es_optimizer_test_comments_doubles as $es_optimizer_test_name => $es_optimizer_test_double ) {
	if ( ! function_exists( $es_optimizer_test_name ) ) {
		$GLOBALS['es_optimizer_test_double_functions'][ $es_optimizer_test_name ] = $es_optimizer_test_double;
		// The name comes from the table above, not from input.
		// nosemgrep: php_eval_rule-eval-use, php.lang.security.eval-use.eval-use, gitlab.phpcs_security_audit.PHPCS_SecurityAudit.BadFunctions.NoEvals.NoEvals
		eval( "function {$es_optimizer_test_name}( ...\$args ) { return \$GLOBALS['es_optimizer_test_double_functions']['{$es_optimizer_test_name}']( ...\$args ); }" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines plain test doubles from the table above.
	}
}
unset( $es_optimizer_test_comments_doubles, $es_optimizer_test_name, $es_optimizer_test_double );
