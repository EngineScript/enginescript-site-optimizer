<?php
/**
 * Turned-off comments: nobody can add one, and the ones that are there no longer show.
 *
 * Nothing is stored or deleted, so that every comment is back when the setting is off again. Support for comments is
 * not taken from the post types for the same reason: WordPress would then save each edited post as closed for comments.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Post types whose comments are something else, and stay: WooCommerce's product reviews, and the private messages of
 * Sensei LMS, whose answers are comments.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_COMMENT_POST_TYPES = [ 'product', 'sensei_message' ];

/**
 * Comment types of the notes that people leave each other in the block editor, which stay.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_NOTE_TYPES = [ 'note', 'reaction' ];

/**
 * Register the hooks of the setting. Each one reads the setting when it runs.
 *
 * The notes of the block editor need no exception in the first two: WordPress takes them whether comments are open or not.
 *
 * @since 2.8.0
 */
function es_optimizer_comments_init(): void {
	add_filter( 'comments_open', 'es_optimizer_comments_filter_open', PHP_INT_MAX, 2 );
	add_filter( 'pings_open', 'es_optimizer_comments_filter_open', PHP_INT_MAX, 2 );

	add_filter( 'get_comments_number', 'es_optimizer_comments_filter_number', PHP_INT_MAX, 2 );
	add_filter( 'comments_template', 'es_optimizer_comments_filter_template', PHP_INT_MAX );
	add_filter( 'widget_display_callback', 'es_optimizer_comments_filter_widget', PHP_INT_MAX, 2 );
	add_filter( 'render_block_core/latest-comments', 'es_optimizer_comments_filter_block', PHP_INT_MAX, 3 );
	add_filter( 'render_block_core/post-comments-count', 'es_optimizer_comments_filter_block', PHP_INT_MAX, 3 );
	add_filter( 'render_block_core/group', 'es_optimizer_comments_filter_group', PHP_INT_MAX, 2 );

	add_filter( 'feed_links_show_comments_feed', 'es_optimizer_comments_filter_feed_link', PHP_INT_MAX );
	add_filter( 'feed_links_extra_show_post_comments_feed', 'es_optimizer_comments_filter_post_feed_link' );
	// After WordPress has corrected the address: with plain permalinks, only the corrected one names a product.
	add_action( 'template_redirect', 'es_optimizer_comments_refuse_feed', 11 );

	add_filter( 'rest_comment_query', 'es_optimizer_comments_filter_rest_list', PHP_INT_MAX );
	add_filter( 'rest_request_before_callbacks', 'es_optimizer_comments_filter_rest_item', PHP_INT_MAX, 3 );

	add_action( 'admin_bar_menu', 'es_optimizer_comments_remove_toolbar_item', PHP_INT_MAX );
}

/**
 * Register the hooks that only the screens of the admin area need.
 *
 * @since 2.8.0
 */
function es_optimizer_comments_init_admin(): void {
	add_action( 'admin_menu', 'es_optimizer_comments_remove_menu', PHP_INT_MAX );
	add_action( 'load-index.php', 'es_optimizer_comments_init_dashboard' );
	add_action( 'add_meta_boxes', 'es_optimizer_comments_remove_meta_box', PHP_INT_MAX );
	add_filter( 'manage_posts_columns', 'es_optimizer_comments_filter_columns', PHP_INT_MAX, 2 );
	add_filter( 'manage_pages_columns', 'es_optimizer_comments_filter_columns', PHP_INT_MAX );
	add_filter( 'manage_media_columns', 'es_optimizer_comments_filter_columns', PHP_INT_MAX );
}

/**
 * Check whether comments are off for a post type, or for the site as a whole.
 *
 * @since 2.8.0
 * @param string $post_type Post type; empty for the site.
 * @return bool Whether they are off.
 */
function es_optimizer_comments_are_off( string $post_type = '' ): bool {
	return ! in_array( $post_type, ES_SITE_OPTIMIZER_COMMENT_POST_TYPES, true ) && es_optimizer_is_option_enabled( 'disable_comments' );
}

/**
 * Check whether comments are off for a post.
 *
 * @since 2.8.0
 * @param mixed $post_id Post ID. Anything else stands for the site, and not for the post that WordPress shows.
 * @return bool Whether they are off.
 */
function es_optimizer_comments_are_off_on( mixed $post_id ): bool {
	$number = is_numeric( $post_id ) ? (int) $post_id : 0;

	return es_optimizer_comments_are_off( $number > 0 ? (string) get_post_type( $number ) : '' );
}

/**
 * Close a post for comments, and for pingbacks and trackbacks.
 *
 * The comment form, the REST API, XML-RPC, and the address for trackbacks all ask this.
 *
 * @since 2.8.0
 * @param mixed $open    Incoming value from WordPress or another plugin.
 * @param mixed $post_id Post ID.
 * @return mixed False when turned off; otherwise the original value.
 */
function es_optimizer_comments_filter_open( mixed $open, mixed $post_id = 0 ): mixed {
	return es_optimizer_comments_are_off_on( $post_id ) ? false : $open;
}

/**
 * Say that a post has no comments, in the form in which WordPress says it: as text.
 *
 * Themes and blocks then leave out the whole part of the page, because the post is closed for comments too.
 *
 * @since 2.8.0
 * @param mixed $number  Incoming value from WordPress or another plugin.
 * @param mixed $post_id Post ID.
 * @return mixed '0' when turned off; otherwise the original value.
 */
function es_optimizer_comments_filter_number( mixed $number, mixed $post_id = 0 ): mixed {
	return es_optimizer_comments_are_off_on( $post_id ) ? '0' : $number;
}

/**
 * Give a theme that asks for the comments in any case an empty template, so that it does not say that they are closed.
 *
 * @since 2.8.0
 * @param mixed $template Path of the template.
 * @return mixed Path of the template.
 */
function es_optimizer_comments_filter_template( mixed $template ): mixed {
	return es_optimizer_comments_are_off_on( get_the_ID() ) ? __DIR__ . '/comments-template.php' : $template;
}

/**
 * Leave out the widget with the latest comments. It stays where it is, and shows again once comments are back.
 *
 * @since 2.8.0
 * @param mixed $instance Settings of the widget.
 * @param mixed $widget   Widget.
 * @return mixed False for this widget when turned off; otherwise the settings.
 */
function es_optimizer_comments_filter_widget( mixed $instance, mixed $widget = null ): mixed {
	return $widget instanceof WP_Widget_Recent_Comments && es_optimizer_comments_are_off() ? false : $instance;
}

/**
 * Leave out a block that would show comments, or their number, although the post is closed and has none.
 *
 * WordPress leaves out its other blocks for comments itself then.
 *
 * @since 2.8.0
 * @param mixed $content  Markup of the block.
 * @param mixed $parsed   Block as it stands in the content.
 * @param mixed $instance Block that is shown, with the post that it belongs to.
 * @return mixed No markup when turned off; otherwise the original markup.
 */
function es_optimizer_comments_filter_block( mixed $content, mixed $parsed = [], mixed $instance = null ): mixed {
	unset( $parsed );

	return es_optimizer_comments_are_off_on( $instance instanceof WP_Block ? ( $instance->context['postId'] ?? 0 ) : 0 ) ? '' : $content;
}

/**
 * Leave out a group that holds a heading and the latest comments only, so that the heading does not stand alone.
 *
 * WordPress puts such a group into the sidebar of every new site.
 *
 * @since 2.8.0
 * @param mixed $content Markup of the group.
 * @param mixed $parsed  Group as it stands in the content.
 * @return mixed No markup for such a group when turned off; otherwise the original markup.
 */
function es_optimizer_comments_filter_group( mixed $content, mixed $parsed = [] ): mixed {
	if ( ! is_array( $parsed ) || ! is_array( $parsed['innerBlocks'] ?? null ) ) {
		return $content;
	}

	return [ 'core/heading', 'core/latest-comments' ] === array_column( $parsed['innerBlocks'], 'blockName' ) && es_optimizer_comments_are_off() ? '' : $content;
}

/**
 * Leave the feed of all comments out of the page head.
 *
 * @since 2.8.0
 * @param mixed $show Incoming value from WordPress or another plugin.
 * @return mixed False when turned off; otherwise the original value.
 */
function es_optimizer_comments_filter_feed_link( mixed $show ): mixed {
	return es_optimizer_comments_are_off() ? false : $show;
}

/**
 * Keep the link to the feed of one post where comments stay. WordPress hands on the answer for the feed of all comments.
 *
 * @since 2.8.0
 * @param mixed $show Incoming value from WordPress or another plugin.
 * @return mixed True for a post whose comments stay when turned off; otherwise the original value.
 */
function es_optimizer_comments_filter_post_feed_link( mixed $show ): mixed {
	return es_optimizer_comments_are_off() && is_singular( ES_SITE_OPTIMIZER_COMMENT_POST_TYPES ) ? true : $show;
}

/**
 * Answer "not found" to a request for a feed of comments.
 *
 * @since 2.8.0
 */
function es_optimizer_comments_refuse_feed(): void {
	if ( is_comment_feed() && es_optimizer_comments_are_off_on( is_singular() ? get_queried_object_id() : 0 ) ) {
		wp_die( esc_html__( 'Comments are turned off on this site.', 'enginescript-site-optimizer' ), '', [ 'response' => 404 ] );
	}
}

/**
 * Give visitors an empty list of comments in the REST API.
 *
 * People who write posts still get it, because the block editor shows comments in its preview. A list of notes has
 * checks of its own.
 *
 * @since 2.8.0
 * @param mixed $query_args Arguments of the comment query.
 * @return mixed Arguments of the comment query.
 */
function es_optimizer_comments_filter_rest_list( mixed $query_args ): mixed {
	if ( ! is_array( $query_args ) || in_array( $query_args['type'] ?? '', ES_SITE_OPTIMIZER_NOTE_TYPES, true ) || current_user_can( 'edit_posts' ) ) {
		return $query_args;
	}

	$posts = is_array( $query_args['post__in'] ?? null ) ? $query_args['post__in'] : [];

	// Without a post, the list is the one of the whole site.
	if ( [] !== array_filter( [] === $posts ? [ 0 ] : $posts, es_optimizer_comments_are_off_on( ... ) ) ) {
		$query_args['comment__in'] = [ 0 ];
	}

	return $query_args;
}

/**
 * Answer a request for one comment in the REST API as if there were none with this ID.
 *
 * @since 2.8.0
 * @param mixed $response The answer so far: null, or an error.
 * @param mixed $handler  Handler of the route.
 * @param mixed $request  Request.
 * @return mixed The answer so far, or an error.
 */
function es_optimizer_comments_filter_rest_item( mixed $response, mixed $handler, mixed $request ): mixed {
	unset( $handler );

	if ( ! $request instanceof WP_REST_Request || 1 !== preg_match( '#^/wp/v2/comments/(\d+)/?$#i', $request->get_route(), $matches ) || ! es_optimizer_comments_are_off() ) {
		return $response;
	}

	$comment = get_comment( (int) $matches[1] );

	if ( ! $comment instanceof WP_Comment || in_array( $comment->comment_type, ES_SITE_OPTIMIZER_NOTE_TYPES, true ) ) {
		return $response;
	}

	if ( ! es_optimizer_comments_are_off_on( $comment->comment_post_ID ) || current_user_can( 'edit_posts' ) ) {
		return $response;
	}

	return new WP_Error( 'rest_comment_invalid_id', __( 'Invalid comment ID.', 'enginescript-site-optimizer' ), [ 'status' => 404 ] );
}

/**
 * Take the Comments menu out of the admin menu. Its address still works, because WooCommerce uses it for its reviews.
 *
 * @since 2.8.0
 */
function es_optimizer_comments_remove_menu(): void {
	if ( es_optimizer_comments_are_off() ) {
		remove_menu_page( 'edit-comments.php' );
	}
}

/**
 * Take the number of comments that wait for approval out of the toolbar.
 *
 * @since 2.8.0
 * @param mixed $toolbar Toolbar.
 */
function es_optimizer_comments_remove_toolbar_item( mixed $toolbar ): void {
	if ( $toolbar instanceof WP_Admin_Bar && es_optimizer_comments_are_off() ) {
		$toolbar->remove_node( 'comments' );
	}
}

/**
 * Leave the comments out of the dashboard.
 *
 * WordPress has no filter for these two places, so the filters for all comments are added on this screen only.
 *
 * @since 2.8.0
 */
function es_optimizer_comments_init_dashboard(): void {
	if ( es_optimizer_comments_are_off() ) {
		add_filter( 'comments_pre_query', 'es_optimizer_comments_filter_dashboard_list', PHP_INT_MAX, 2 );
		add_filter( 'wp_count_comments', 'es_optimizer_comments_filter_dashboard_numbers', PHP_INT_MAX, 2 );
	}
}

/**
 * Leave the latest comments out of the Activity box: it asks for comments of every kind, on every post.
 *
 * Other boxes ask for something definite, such as the product reviews, and get it.
 *
 * @since 2.8.0
 * @param mixed $comments Null, or the comments that another plugin has found.
 * @param mixed $query    Comment query.
 * @return mixed No comments for such a query; otherwise the original value.
 */
function es_optimizer_comments_filter_dashboard_list( mixed $comments, mixed $query = null ): mixed {
	if ( ! $query instanceof WP_Comment_Query ) {
		return $comments;
	}

	$definite = array_intersect_key( $query->query_vars, array_flip( [ 'count', 'type', 'type__in', 'post_type', 'post_id', 'post__in', 'comment__in' ] ) );

	return [] === array_filter( $definite ) ? [] : $comments;
}

/**
 * Leave the numbers of comments out of the At a Glance box, which hides them when there are none.
 *
 * @since 2.8.0
 * @param mixed $numbers Numbers that another plugin has counted.
 * @param mixed $post_id Post ID; 0 for the site.
 * @return mixed Zeros for the site; otherwise the original value.
 */
function es_optimizer_comments_filter_dashboard_numbers( mixed $numbers, mixed $post_id = 0 ): mixed {
	return empty( $post_id ) ? (object) array_fill_keys( [ 'approved', 'moderated', 'spam', 'trash', 'post-trashed', 'total_comments', 'all' ], 0 ) : $numbers;
}

/**
 * Take the box with the comments of a post off the classic edit screen.
 *
 * The Discussion box stays: without it, WordPress would save the post as closed for comments.
 *
 * @since 2.8.0
 * @param mixed $post_type Post type.
 */
function es_optimizer_comments_remove_meta_box( mixed $post_type ): void {
	if ( is_string( $post_type ) && es_optimizer_comments_are_off( $post_type ) ) {
		remove_meta_box( 'commentsdiv', $post_type, 'normal' );
	}
}

/**
 * Take the column with the number of comments out of the lists of posts, pages, and media files.
 *
 * @since 2.8.0
 * @param mixed $columns   Headings by column.
 * @param mixed $post_type Post type; missing in the lists of pages and of media files.
 * @return mixed Headings by column.
 */
function es_optimizer_comments_filter_columns( mixed $columns, mixed $post_type = '' ): mixed {
	if ( is_array( $columns ) && es_optimizer_comments_are_off( is_string( $post_type ) ? $post_type : '' ) ) {
		unset( $columns['comments'] );
	}

	return $columns;
}
