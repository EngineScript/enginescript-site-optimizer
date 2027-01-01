<?php
/**
 * WordPress doubles for the check for left-behind shortcodes and blocks, loaded by the unit bootstrap.
 *
 * A test sets in $GLOBALS['es_optimizer_test']: 'shortcodes' and 'blocks' (the names that WordPress knows),
 * 'template_themes' (theme by template ID), and 'content_posts' (post ID => fields of the post). They do not
 * establish native behavior; the end-to-end tests run against real WordPress.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! class_exists( 'WP_Block_Type_Registry' ) ) {
	/**
	 * The list of the blocks that WordPress knows.
	 */
	final class WP_Block_Type_Registry {
		/**
		 * Get the one list.
		 *
		 * @return self List.
		 */
		public static function get_instance(): self {
			return new self();
		}

		/**
		 * Check whether a block is known.
		 *
		 * @param string $name Block name with its namespace.
		 * @return bool Whether it is.
		 */
		public function is_registered( string $name ): bool {
			return in_array( $name, $GLOBALS['es_optimizer_test']['blocks'] ?? array( 'core/paragraph', 'core/shortcode', 'core/group', 'core/code' ), true );
		}
	}
}

if ( ! function_exists( 'shortcode_exists' ) ) {
	/**
	 * Check whether a shortcode is known.
	 *
	 * @param string $tag Name.
	 * @return bool Whether it is.
	 */
	function shortcode_exists( string $tag ): bool {
		return in_array( $tag, $GLOBALS['es_optimizer_test']['shortcodes'] ?? array( 'gallery', 'caption' ), true );
	}
}

if ( ! function_exists( 'has_term' ) ) {
	/**
	 * Check whether a template belongs to a theme.
	 *
	 * @param string $term     Theme.
	 * @param string $taxonomy Taxonomy.
	 * @param int    $post_id  Post ID.
	 * @return bool Whether it does.
	 */
	function has_term( string $term, string $taxonomy, int $post_id ): bool {
		return 'wp_theme' === $taxonomy && ( $GLOBALS['es_optimizer_test']['template_themes'][ $post_id ] ?? '' ) === $term;
	}
}

if ( ! function_exists( 'is_post_publicly_viewable' ) ) {
	/**
	 * Check whether visitors can open a post.
	 *
	 * @param WP_Post $post Post.
	 * @return bool Whether they can.
	 */
	function is_post_publicly_viewable( WP_Post $post ): bool {
		return 'publish' === $post->post_status && is_post_type_viewable( $post->post_type );
	}
}

if ( ! function_exists( 'get_post_type_object' ) ) {
	/**
	 * Get a post type.
	 *
	 * @param string $name Name.
	 * @return WP_Post_Type|null Post type.
	 */
	function get_post_type_object( string $name ): ?WP_Post_Type {
		$label = $GLOBALS['es_optimizer_test']['post_types'][ $name ] ?? null;

		if ( null === $label ) {
			return null;
		}

		$type                        = new WP_Post_Type( $name, $label );
		$type->labels->singular_name = rtrim( $label, 's' );

		return $type;
	}
}

if ( ! function_exists( 'get_post_status_object' ) ) {
	/**
	 * Get a post status.
	 *
	 * @param string $name Name.
	 * @return object|null Status with its label, or null for an unknown one.
	 */
	function get_post_status_object( string $name ): ?object {
		$labels = array(
			'publish' => 'Published',
			'draft'   => 'Draft',
			'private' => 'Private',
		);

		return isset( $labels[ $name ] ) ? (object) array( 'label' => $labels[ $name ] ) : null;
	}
}

if ( ! function_exists( 'get_edit_post_link' ) ) {
	/**
	 * Get the address of the editor.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $context How it is used.
	 * @return string|null Address, or null for somebody who may not edit it.
	 */
	function get_edit_post_link( int $post_id, string $context = 'display' ): ?string {
		return in_array( $post_id, $GLOBALS['es_optimizer_test']['not_editable'] ?? array(), true ) ? null : admin_url( 'post.php?post=' . $post_id . ( 'raw' === $context ? '&' : '&amp;' ) . 'action=edit' );
	}
}

if ( ! function_exists( 'wp_encode_emoji' ) ) {
	/**
	 * Write emoji as HTML entities.
	 *
	 * @param string $text Text.
	 * @return string Text.
	 */
	function wp_encode_emoji( string $text ): string {
		return mb_encode_numericentity( $text, array( 0x10000, 0x10FFFF, 0, 0xFFFFFF ), 'UTF-8' );
	}
}
